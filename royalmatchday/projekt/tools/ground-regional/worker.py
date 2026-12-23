#!/usr/bin/env python3
"""Regional OSM worker. Only bounded OSM geometry and venue candidates go to PHP."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import sqlite3
import tempfile
import time
from zipfile import ZipFile
import unicodedata
from urllib.error import HTTPError
from urllib.request import Request, build_opener, HTTPRedirectHandler
from urllib.parse import urlsplit

import osmium
from shapely.geometry import box, shape, LineString, MultiPolygon, Point, Polygon

INDEX = 'https://download.geofabrik.de/index-v1.json'
CITIES_DATA = 'https://download.geonames.org/export/dump/cities500.zip'
ATTRIBUTION = 'https://www.openstreetmap.org/copyright'
COUNTRIES = {'deutschland': 'DE', 'germany': 'DE', 'england': 'GB', 'united kingdom': 'GB',
             'grossbritannien': 'GB', 'espana': 'ES', 'spanien': 'ES', 'spain': 'ES',
             'osterreich': 'AT', 'schweiz': 'CH', 'frankreich': 'FR', 'italien': 'IT',
             'niederlande': 'NL', 'belgien': 'BE', 'portugal': 'PT', 'andorra': 'AD'}
CITIES = {('DE', 'munchen'): 'oberbayern', ('DE', 'munich'): 'oberbayern',
          ('GB', 'manchester'): 'greater-manchester', ('ES', 'madrid'): 'madrid',
          ('AD', 'andorra la vella'): 'andorra'}
TAGS = {'name', 'building', 'building:levels', 'height', 'roof:shape', 'roof:material',
        'building:material', 'highway', 'waterway', 'railway', 'landuse', 'leisure',
        'sport', 'amenity', 'natural', 'width'}
KEYS = ('building', 'highway', 'waterway', 'railway', 'landuse', 'leisure', 'amenity', 'natural')
MAX_BODY = 6 * 1024 * 1024


class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


class GeofabrikRedirect(HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        target = urlsplit(newurl)
        if target.scheme != 'https' or target.netloc != 'download.geofabrik.de':
            return None
        return super().redirect_request(req, fp, code, msg, headers, newurl)


def normalize(value):
    value = unicodedata.normalize('NFKD', str(value).casefold())
    return ' '.join(re.findall(r'[^\W_]+', ''.join(c for c in value if not unicodedata.combining(c))))


def envelope(bounds):
    south, west, north, east = bounds
    return box(west, south, east, north)


def atomic_json(path, value):
    temp = path.with_suffix('.tmp')
    temp.write_text(json.dumps(value, ensure_ascii=False), encoding='utf-8')
    temp.replace(path)


def relevant(tags):
    return (any(k in tags for k in ('building', 'highway', 'waterway', 'railway', 'landuse'))
            or tags.get('leisure') in ('park', 'pitch', 'stadium', 'sports_centre')
            or tags.get('amenity') == 'parking'
            or tags.get('natural') in ('water', 'wood', 'grassland', 'scrub', 'tree'))


def bounds_match(points, bounds):
    south, west, north, east = bounds
    return (min(point[0] for point in points) <= east and max(point[0] for point in points) >= west
            and min(point[1] for point in points) <= north and max(point[1] for point in points) >= south)


def area_geometry(area, bounds=None):
    polygons = []
    rings = [(outer, [(node.lon, node.lat) for node in outer]) for outer in area.outer_rings()]
    if bounds is not None and not any(points and bounds_match(points, bounds) for _, points in rings):
        return MultiPolygon()
    for outer, points in rings:
        if len(set(points)) < 3:
            continue
        holes = [[(node.lon, node.lat) for node in inner] for inner in area.inner_rings(outer)]
        polygons.append(Polygon(points, [hole for hole in holes if len(set(hole)) >= 3]))
    return MultiPolygon(polygons)


def geo_element(kind, osm_id, tags, geometry):
    """Translate WGS84 geometries to the existing OSM/Overpass import format."""
    tags = {k: str(v)[:160] for k, v in tags.items() if k in TAGS}
    element = {'type': kind, 'id': osm_id, 'tags': tags}

    def points(coords):
        if len(coords) > 5000:
            raise ValueError(f'OSM-Objekt {kind}/{osm_id} hat mehr als 5000 Stützpunkte')
        return [{'lat': round(y, 7), 'lon': round(x, 7)} for x, y, *_ in coords]

    if geometry.geom_type == 'Point' and kind == 'node' and tags.get('natural') == 'tree':
        return element | points(geometry.coords)[0]
    if geometry.geom_type == 'LineString' and kind == 'way':
        return element | {'geometry': points(geometry.coords)}
    if geometry.geom_type == 'Polygon' and kind == 'way' and not geometry.interiors:
        return element | {'geometry': points(geometry.exterior.coords)}
    if geometry.geom_type in ('Polygon', 'MultiPolygon') and kind == 'relation':
        polygons = geometry.geoms if geometry.geom_type == 'MultiPolygon' else [geometry]
        members = []
        for polygon in polygons:
            for role, ring in [('outer', polygon.exterior), *[('inner', ring) for ring in polygon.interiors]]:
                members.append({'type': 'way', 'ref': 0, 'role': role, 'geometry': points(ring.coords)})
        tags['type'] = 'multipolygon'
        return element | {'members': members}
    raise ValueError(f'Geometrietyp für OSM-Objekt {kind}/{osm_id} wird nicht unterstützt')


class Worker:
    def __init__(self, args):
        self.args = args
        self.cache = Path(args.cache).resolve()
        self.cache.mkdir(parents=True, exist_ok=True)
        self.opener = build_opener(NoRedirect())
        self.download_opener = build_opener(GeofabrikRedirect())
        self.catalog = None
        self.catalog_checked = 0
        self.mapping = json.loads(Path(args.region_map).read_text(encoding='utf-8')) if args.region_map else {}

    def api(self, action, **payload):
        data = json.dumps({'action': action, **payload}, ensure_ascii=False, allow_nan=False).encode()
        if len(data) > MAX_BODY:
            raise ValueError('Regionalpaket überschreitet 6 MB')
        request = Request(self.args.endpoint, data, {'Content-Type': 'application/json',
                          'X-Blueprint-Worker': os.environ['BLUEPRINT_GROUND_WORKER_SECRET']})
        try:
            with self.opener.open(request, timeout=120) as response:
                return json.load(response)
        except HTTPError as error:
            # Distinguish webserver/WAF rejection from application authentication.
            content_type = error.headers.get('Content-Type', 'unbekannt')
            server = error.headers.get('Server', 'unbekannt')
            try:
                body = error.read(2048).decode('utf-8', errors='replace')
            except OSError:
                body = ''
            # Do not print credentials, even if an error page echoes request data.
            secret = os.environ.get('BLUEPRINT_GROUND_WORKER_SECRET', '')
            if secret:
                body = body.replace(secret, '[VERDECKT]')
            body = re.sub(r'<[^>]*>', ' ', body)
            body = ' '.join(body.split())[:600]
            raise RuntimeError(
                f'Worker-API {action}: HTTP {error.code} {error.reason}; '
                f'Content-Type: {content_type}; Server: {server}; '
                f'Antwort: {body or "(leer)"}'
            ) from None

    def download(self, url, file, maximum):
        osm_source = urlsplit(url).scheme == 'https' and urlsplit(url).netloc == 'download.geofabrik.de'
        if not osm_source and url != CITIES_DATA:
            raise ValueError('Unbekannte Quelle für Regionaldaten')
        opener = self.download_opener if osm_source else self.opener
        state = file.with_suffix(file.suffix + '.json')
        metadata = json.loads(state.read_text(encoding='utf-8')) if state.exists() else {}
        if file.is_file() and time.time() - file.stat().st_mtime < self.args.refresh_hours * 3600:
            return metadata
        headers = {'User-Agent': 'Blueprint-FM regional OSM importer/3.1'}
        if file.exists() and metadata.get('last_modified'):
            headers['If-Modified-Since'] = metadata['last_modified']
        try:
            response = opener.open(Request(url, headers=headers), timeout=90)
        except HTTPError as error:
            if error.code == 304 and file.exists():
                os.utime(file, None)
                return metadata
            raise
        temp = file.with_suffix(file.suffix + '.download')
        try:
            with response, temp.open('wb') as output:
                size = int(response.headers.get('Content-Length', 0))
                if size > maximum:
                    raise ValueError(f'Regionaldatei überschreitet {maximum} Byte')
                if size and shutil.disk_usage(self.cache).free < size:
                    raise ValueError('Zu wenig freier Platz für den Regionalextrakt')
                total = 0
                for chunk in iter(lambda: response.read(1024 * 1024), b''):
                    total += len(chunk)
                    if total > maximum:
                        raise ValueError('Download überschreitet die konfigurierte Dateigröße')
                    output.write(chunk)
                if not total or size and total != size:
                    raise ValueError('Unvollständiger Regionaldownload')
                metadata = {'last_modified': response.headers.get('Last-Modified', ''),
                            'version': str(time.time_ns())}
            if file.name.endswith('.pbf'):
                with temp.open('rb') as stream:
                    size = int.from_bytes(stream.read(4), 'big')
                    if not 0 < size < 65536 or not stream.read(size).startswith(b'\x0a\x09OSMHeader'):
                        raise ValueError('Datei beginnt nicht mit einem OSM-PBF-Header')
            temp.replace(file)
            atomic_json(state, metadata)
            return metadata
        finally:
            temp.unlink(missing_ok=True)

    def regions(self):
        if self.catalog is None or time.time() - self.catalog_checked > 3600:
            path = self.cache / 'index.json'
            try:
                self.download(INDEX, path, 12 * 1024 * 1024)
            except (OSError, ValueError):
                if not path.exists():
                    raise
            catalog = json.loads(path.read_text(encoding='utf-8'))
            self.catalog = {}
            self.catalog_checked = time.time()
            for feature in catalog['features']:
                properties = feature['properties']
                if feature['geometry'] and properties.get('urls', {}).get('pbf'):
                    self.catalog[properties['id']] = (properties, shape(feature['geometry']))
        return self.catalog

    def city_points(self, city, country):
        path = self.cache / 'cities500.zip'
        self.download(CITIES_DATA, path, 32 * 1024**2)
        with ZipFile(path) as data:
            with data.open('cities500.txt') as places:
                for line in places:
                    fields = line.decode('utf8').rstrip('\n').split('\t')
                    if fields[8] == country and (city in (normalize(fields[1]), normalize(fields[2]))
                                                  or any(city == normalize(name) for name in fields[3].split(','))):
                        yield Point(float(fields[5]), float(fields[4]))

    def select_region(self, kind, request):
        if kind == 'window':
            area = envelope(request['bounds'])
            prepared = [(envelope(item['bounds']).area, region)
                        for region, item in self.mapping.get('files', {}).items()
                        if envelope(item['bounds']).covers(area) and Path(item['path']).is_file()]
            if prepared:
                return min(prepared)[1]
            regions = self.regions()
            # Include room for ways and relation members near the requested boundary.
            covering = [(polygon.area, region) for region, (_, polygon) in regions.items()
                        if polygon.covers(area.buffer(.0001))]
            if covering:
                return min(covering)[1]
            raise ValueError('Kein Geofabrik-Extrakt deckt den Ausschnitt vollständig ab')
        city, country = normalize(request.get('city', '')), normalize(request.get('country', ''))
        code = COUNTRIES.get(country, country.upper() if len(country) == 2 else '')
        places = self.mapping.get('places', {})
        explicit = places.get(f'{country}/{city}') or places.get(f'{code.lower()}/{city}') or places.get(country)
        known = CITIES.get((code, city))
        if explicit or known:
            return explicit or known
        regions = self.regions()
        if city and code:
            try:
                points = list(self.city_points(city, code))
            except (OSError, ValueError) as error:
                print(f'GeoNames-Ortsindex nicht verfügbar: {error}', flush=True)
                points = []
            if points and all(point.distance(points[0]) < .04 for point in points):
                covering = [(polygon.area, region) for region, (_, polygon) in regions.items()
                            if polygon.covers(points[0].buffer(.03))]
                if covering:
                    return min(covering)[1]
        matches = [(polygon.area, region) for region, (p, polygon) in regions.items()
                   if (code and code in p.get('iso3166-1:alpha2', [])) or country in (normalize(region), normalize(p['name']))]
        if matches:
            return min(matches)[1]
        raise ValueError('Vereinsland fehlt oder ist nicht zugeordnet. ISO-Ländercode oder Regionszuordnung hinterlegen.')

    def dataset(self, region):
        if region in self.mapping.get('files', {}):
            item = self.mapping['files'][region]
            file = Path(item['path']).resolve(strict=True)
            return file, ATTRIBUTION, item.get('data_at', ''), str(file.stat().st_mtime_ns)
        properties, _ = self.regions()[region]
        url = properties['urls']['pbf']
        file = self.cache / (hashlib.sha256(url.encode()).hexdigest()[:24] + '.osm.pbf')
        try:
            metadata = self.download(url, file, self.args.max_download_mib * 1024**2)
        except (OSError, ValueError) as error:
            if not file.exists():
                raise
            print(f'{region}: vorhandener Extrakt bleibt verfügbar ({error})', flush=True)
            metadata = {}
        return file, url, metadata.get('last_modified', ''), metadata.get('version', str(file.stat().st_mtime_ns))

    def extract(self, file, bounds):
        extent = envelope(bounds)
        if file.suffix.lower() in ('.geojson', '.json'):
            if file.stat().st_size > 64 * 1024**2:
                raise ValueError('Vorbereitetes GeoJSON maximal 64 MiB')
            features = json.loads(file.read_text(encoding='utf-8'))['features']
            for feature in features:
                tags = feature['properties']
                if not relevant(tags):
                    continue
                geometry = shape(feature['geometry'])
                if extent.intersects(geometry):
                    yield geo_element(tags['osm_type'], int(tags['osm_id']), tags, geometry)
            return
        with tempfile.TemporaryDirectory(dir=self.cache) as temp:
            index = str(Path(temp) / 'nodes.idx')
            processor = osmium.FileProcessor(str(file)).with_locations('flex_mem' if os.name == 'nt' else 'sparse_file_array,' + index)
            try:
                processor.with_areas(osmium.filter.KeyFilter(*KEYS)).with_filter(osmium.filter.KeyFilter(*KEYS))
                for item in processor:
                    tags = dict(item.tags)
                    if not relevant(tags):
                        continue
                    if item.is_node():
                        if tags.get('natural') != 'tree':
                            continue
                        point = (item.location.lon, item.location.lat)
                        if not bounds_match([point], bounds):
                            continue
                        kind, osm_id, geometry = 'node', item.id, Point(*point)
                    elif item.is_way():
                        linear = ('highway' in tags or 'railway' in tags or ('waterway' in tags and tags['waterway'] != 'riverbank'))
                        if not linear or len(item.nodes) < 2:
                            continue
                        points = [(node.lon, node.lat) for node in item.nodes if node.location.valid()]
                        if len(points) != len(item.nodes) or not bounds_match(points, bounds):
                            continue  # Unresolved objects at the outer regional boundary.
                        kind, osm_id, geometry = 'way', item.id, LineString(points)
                    elif item.is_area():
                        if item.from_way() and ('highway' in tags or 'railway' in tags or ('waterway' in tags and tags['waterway'] != 'riverbank')):
                            continue
                        kind, osm_id = ('way' if item.from_way() else 'relation'), item.orig_id()
                        geometry = area_geometry(item, bounds)
                        if kind == 'way' and len(geometry.geoms) == 1:
                            geometry = geometry.geoms[0]
                    else:
                        continue
                    if not geometry.is_empty and extent.intersects(geometry):
                        yield geo_element(kind, osm_id, tags, geometry)

            finally:
                del processor
    def venues(self, file, version, request):
        if file.suffix.lower() in ('.geojson', '.json'):
            return []
        fingerprint = hashlib.sha256(f'{file}|{version}'.encode()).hexdigest()[:24]
        index = self.cache / f'venues-v3-{fingerprint}.sqlite'
        if not index.exists():
            temp = index.with_suffix('.tmp')
            temp.unlink(missing_ok=True)
            database = sqlite3.connect(temp)
            try:
                database.execute('CREATE TABLE venues(name, operator, kind, osm_type, osm_id, lat, lon)')
                with tempfile.TemporaryDirectory(dir=self.cache) as scratch:
                    storage = 'sparse_file_array,' + str(Path(scratch) / 'nodes.idx')
                    processor = osmium.FileProcessor(str(file)).with_locations('flex_mem' if os.name == 'nt' else storage)
                    try:
                        processor.with_areas(osmium.filter.KeyFilter('leisure','office','club','sport'))
                        processor.with_filter(osmium.filter.KeyFilter('leisure','office','club','sport'))
                        for item in processor:
                            tags = item.tags
                            name = tags.get('name') or tags.get('name:en') or tags.get('operator')
                            if not name:
                                continue
                            kind = tags.get('leisure', '')
                            if 'office' in tags or tags.get('club') == 'sport':
                                kind = 'office'
                            if kind not in ('stadium','sports_centre','pitch','office','sports_hall'):
                                continue
                            if item.is_node():
                                osm_type, location = 'node', item.location
                            elif item.is_area() and not item.from_way():
                                geometry = area_geometry(item)
                                if geometry.is_empty:
                                    continue
                                lon, lat = geometry.representative_point().coords[0]
                                database.execute('INSERT INTO venues VALUES(?,?,?,?,?,?,?)',
                                                 (name,tags.get('operator',''),kind,'relation',item.orig_id(),lat,lon))
                                continue
                            elif item.is_way() and len(item.nodes):
                                osm_type = 'way'
                                locations = [node.location for node in item.nodes if node.location.valid()]
                                if not locations:
                                    continue
                                lon = (min(x.lon for x in locations)+max(x.lon for x in locations))/2
                                lat = (min(x.lat for x in locations)+max(x.lat for x in locations))/2
                                database.execute('INSERT INTO venues VALUES(?,?,?,?,?,?,?)',(name,tags.get('operator',''),kind,osm_type,item.id,lat,lon))
                                continue
                            else:
                                continue
                            if location.valid():
                                database.execute('INSERT INTO venues VALUES(?,?,?,?,?,?,?)',(name,tags.get('operator',''),kind,osm_type,item.id,location.lat,location.lon))
                    finally:
                        del processor
                database.commit()
            finally:
                database.close()
            temp.replace(index)
        aliases = [normalize(alias) for alias in request.get('aliases', [])]
        club = normalize(request.get('club_name', ''))
        role = request.get('role')
        allowed = {'stadium': ('stadium','pitch'), 'office': ('office',),
                   'club': ('sports_centre','sports_hall','pitch'),
                   'youth': ('sports_centre','sports_hall','pitch')}[role]
        ranked = []
        with sqlite3.connect(index) as database:
            for name, operator, kind, osm_type, osm_id, lat, lon in database.execute('SELECT * FROM venues'):
                if kind not in allowed:
                    continue
                label = normalize(name)
                association = club and club in normalize(f'{name} {operator}')
                score = 100 if label in aliases else 80 if any(a and a in label for a in aliases) else 0
                if association:
                    score += 40
                if score and role == 'stadium' and kind == 'stadium':
                    score += 20
                if not score or role == 'stadium' and kind == 'pitch' and label not in aliases:
                    continue
                candidate = {'name': name, 'operator': operator, 'osm_type': kind, 'latitude': lat,
                             'longitude': lon, 'source_url': f'https://www.openstreetmap.org/{osm_type}/{osm_id}'}
                ranked.append((score, candidate))
        ranked.sort(key=lambda x: (-x[0], x[1]['source_url']))
        return [candidate for _, candidate in ranked[:12]]

    def process(self, task):
        kind, request = task['kind'], task['input']
        region = self.select_region(kind, request)
        file, source, timestamp, version = self.dataset(region)
        if kind == 'locate':
            return {'candidates': self.venues(file, version, request)}
        if kind != 'window':
            raise ValueError('Unbekannter Regionalauftrag')
        local = self.mapping.get('files', {}).get(region)
        if local and not envelope(local['bounds']).covers(envelope(request['bounds'])):
            raise ValueError('Vorbereiteter Extrakt deckt den Ausschnitt nicht ab')
        elements = []
        for element in self.extract(file, request['bounds']):
            elements.append(element)
            if len(elements) > 12000:
                raise ValueError('Ausschnitt enthält mehr als 12000 OSM-Elemente')
        return {'osm': {'elements': elements}, 'source_url': source, 'data_at': timestamp}

    def refresh(self):
        if (self.cache / 'cities500.zip').exists():
            self.download(CITIES_DATA, self.cache / 'cities500.zip', 32 * 1024**2)
        for region, (properties, _) in self.regions().items():
            url = properties['urls']['pbf']
            path = self.cache / (hashlib.sha256(url.encode()).hexdigest()[:24] + '.osm.pbf')
            if path.exists():
                self.dataset(region)

    def run(self):
        while True:
            try:
                task = self.api('claim')['task']
            except (OSError, ValueError, RuntimeError) as error:
                if self.args.once:
                    raise
                print(f'Worker-Endpunkt: {error}', flush=True)
                time.sleep(30)
                continue
            if task:
                identity = {k: task[k] for k in ('task_key', 'lease')}
                try:
                    self.api('complete', **identity, result=self.process(task))
                    print(f"{task['kind']} {task['task_key'][:12]} abgeschlossen", flush=True)
                except Exception as error:
                    message = str(error)[:500]
                    if isinstance(error, HTTPError):
                        message += ' ' + error.read(1024).decode('utf-8', errors='replace')[:400]
                    try:
                        self.api('fail', **identity, error=message[:500])
                    except (OSError, ValueError, RuntimeError) as upload_error:
                        print(f'Fehlerstatus konnte nicht übertragen werden: {upload_error}', flush=True)
                    print(f"{task['kind']} {task['task_key'][:12]}: {message}", flush=True)
                    if self.args.once:
                        raise SystemExit(1)
            if self.args.once:
                return
            if not task:
                time.sleep(15)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--config', help='Lokale JSON-Konfiguration (Standard: worker-config.json neben worker.py)')
    parser.add_argument('--endpoint', help='Worker-API-URL (überschreibt lokale Konfiguration)')
    parser.add_argument('--cache', help='Cache-Verzeichnis (überschreibt lokale Konfiguration)')
    parser.add_argument('--region-map', help='JSON-Zuordnungen für Orte und vorbereitete Extrakte')
    parser.add_argument('--max-download-mib', type=int, default=4096)
    parser.add_argument('--refresh-hours', type=int, default=168)
    parser.add_argument('--once', action='store_true')
    parser.add_argument('--check', action='store_true', help='Worker-Anmeldung und Datenbankzugang prüfen')
    parser.add_argument('--retry-failed', action='store_true', help='Fehlgeschlagene Regionalaufträge erneut freigeben')
    parser.add_argument('--refresh', action='store_true', help='Vorhandene regionale Downloads aktualisieren')
    args = parser.parse_args()
    config_path = Path(args.config).expanduser().resolve() if args.config else Path(__file__).resolve().with_name('worker-config.json')
    settings = {}
    if config_path.exists():
        try:
            settings = json.loads(config_path.read_text(encoding='utf-8-sig'))
            if not isinstance(settings, dict):
                raise ValueError('JSON-Objekt erwartet')
        except (OSError, ValueError) as error:
            parser.error(f'Lokale Worker-Konfiguration ungültig: {error}')
    elif args.config:
        parser.error(f'Konfigurationsdatei nicht gefunden: {config_path}')

    args.endpoint = args.endpoint or settings.get('endpoint')
    args.cache = args.cache or settings.get('cache') or str(Path(__file__).resolve().with_name('cache'))
    args.region_map = args.region_map or settings.get('region_map')
    if not args.endpoint:
        parser.error('Worker-Endpunkt fehlt (--endpoint oder worker-config.json)')
    if not isinstance(args.endpoint, str) or not isinstance(args.cache, str):
        parser.error('endpoint und cache müssen Zeichenketten sein')
    if args.region_map and not Path(args.region_map).is_absolute():
        args.region_map = str(config_path.parent / args.region_map)

    # Die Windows-Umgebungsvariable hat Vorrang. Niemals Zugangsdaten aus einer URL lesen.
    secret = os.environ.get('BLUEPRINT_GROUND_WORKER_SECRET') or settings.get('worker_secret', '')
    if not isinstance(secret, str) or len(secret) < 32:
        parser.error('Worker-Schlüssel fehlt: worker_secret in worker-config.json oder BLUEPRINT_GROUND_WORKER_SECRET setzen')
    os.environ['BLUEPRINT_GROUND_WORKER_SECRET'] = secret
    url = urlsplit(args.endpoint)
    if url.scheme != 'https' and not (url.scheme == 'http' and url.hostname in ('127.0.0.1','::1')):
        parser.error('HTTPS-Endpunkt erforderlich, HTTP nur auf Loopback')
    if url.username or url.password:
        parser.error('Zugangsdaten aus der URL entfernen')
    worker = Worker(args)
    if args.check:
        print(json.dumps(worker.api('check'), ensure_ascii=False))
    elif args.retry_failed:
        print(worker.api('retry_failed')['requeued'])
    elif args.refresh:
        worker.refresh()
    else:
        worker.run()


if __name__ == '__main__':
    main()
