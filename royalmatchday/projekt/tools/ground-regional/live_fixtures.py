"""Fetch/extract reproducible OSM fixtures for tests/club-ground-regional.php."""
import argparse
import json
from math import cos, radians
from pathlib import Path
from types import SimpleNamespace

from worker import Worker

CASES = [
    ('oberbayern', 'stadium', ['Allianz Arena'], 'FC Bayern München'),
    ('oberbayern', 'club', ['Säbener Straße', 'Trainingsgelände des FC Bayern München'], 'FC Bayern München'),
    ('oberbayern', 'youth', ['FC Bayern Campus'], 'FC Bayern München'),
    ('greater-manchester', 'stadium', ['Old Trafford'], 'Manchester United'),
    ('greater-manchester', 'club', ['Carrington Training Complex', 'Trafford Training Centre'], 'Manchester United'),
    ('madrid', 'stadium', ['Santiago Bernabéu', 'Bernabéu'], 'Real Madrid'),
    ('madrid', 'club', ['Ciudad Real Madrid', 'Ciudad Deportiva Real Madrid'], 'Real Madrid'),
    ('andorra', 'stadium', ['Estadi Nacional'], 'FC Andorra'),
    ('bolton', 'stadium', ['Toughsheet Community Stadium'], 'Bolton Wanderers'),
    ('bolton', 'club', ['Bolton Wanderers training centre'], 'Bolton Wanderers'),
]


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--cache', type=Path, required=True)
    parser.add_argument('--output', type=Path, required=True)
    parser.add_argument('--prepared-dir', type=Path, help='Optionaler Ordner mit <region>.osm.pbf')
    args = parser.parse_args()
    args.output.mkdir(parents=True, exist_ok=True)
    worker = Worker(SimpleNamespace(cache=args.cache, region_map=None, refresh_hours=168, max_download_mib=4096))
    for name, role, aliases, club in CASES:
        region = worker.select_region('locate', {'city': 'Bolton', 'country': 'GB'}) if name == 'bolton' else name
        if args.prepared_dir:
            file = args.prepared_dir / f'{region}.osm.pbf'
            version = str(file.stat().st_mtime_ns)
        else:
            file, _, _, version = worker.dataset(region)
        candidates = worker.venues(file, version, {'role': role, 'aliases': aliases, 'club_name': club})
        if not candidates:
            raise RuntimeError(f'Kein OSM-Treffer für {region} / {role}')
        lat, lon = candidates[0]['latitude'], candidates[0]['longitude']
        dy, dx = 300 / 111320, 300 / (111320 * cos(radians(lat)))
        bounds = [round(value, 7) for value in (lat-dy, lon-dx, lat+dy, lon+dx)]
        items = list(worker.extract(file, bounds))
        fixture = {'candidates': candidates, 'bounds': bounds, 'osm': {'elements': items}}
        (args.output / f'{name}-{role}.json').write_text(json.dumps(fixture), encoding='utf8')
        print(f"{region} / {role} · {candidates[0]['source_url']} · {len(items)} Geometrien", flush=True)


if __name__ == '__main__':
    main()
