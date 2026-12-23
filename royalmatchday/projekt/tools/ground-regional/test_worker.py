"""Offline format and geometry regression tests. Run with python -m unittest test_worker."""
import json
from pathlib import Path
import tempfile
from types import SimpleNamespace
import unittest

from worker import Worker


class RegionalFormats(unittest.TestCase):
    def setUp(self):
        self.scratch = tempfile.TemporaryDirectory()
        self.addCleanup(self.scratch.cleanup)
        self.path = Path(self.scratch.name)
        self.worker = Worker(SimpleNamespace(cache=self.path, region_map=None, refresh_hours=168))
        self.bounds = [47.999, 10.999, 48.002, 11.002]

    def test_xml(self):
        source = self.path / 'sample.osm'
        source.write_text(
            '<osm version="0.6" generator="test"><node id="1" lat="48" lon="11"/>'
            '<node id="2" lat="48.0002" lon="11.0002"/><node id="3" lat="48.0003" lon="11"/>'
            '<node id="4" lat="49" lon="12"><tag k="natural" v="tree"/></node>'
            '<way id="50"><nd ref="1"/><nd ref="2"/><nd ref="3"/><nd ref="1"/>'
            '<tag k="building" v="yes"/></way></osm>', encoding='utf8')
        items = list(self.worker.extract(source, self.bounds))
        self.assertEqual([item['id'] for item in items], [50])
        self.assertEqual(items[0]['geometry'][0], items[0]['geometry'][-1])

    def test_geojson(self):
        source = self.path / 'sample.geojson'
        features = [
            {'type': 'Feature', 'properties': {'osm_type': 'way', 'osm_id': 2, 'highway': 'footway'},
             'geometry': {'type': 'LineString', 'coordinates': [[11, 48], [11.001, 48.001]]}},
            {'type': 'Feature', 'properties': {'osm_type': 'node', 'osm_id': 3, 'natural': 'tree'},
             'geometry': {'type': 'Point', 'coordinates': [12, 49]}}]
        source.write_text(json.dumps({'type': 'FeatureCollection', 'features': features}), encoding='utf8')
        self.assertEqual([item['id'] for item in self.worker.extract(source, self.bounds)], [2])

    def test_empty_is_valid(self):
        source = self.path / 'empty.geojson'
        source.write_text('{"type":"FeatureCollection","features":[]}', encoding='utf8')
        self.assertEqual(list(self.worker.extract(source, self.bounds)), [])


if __name__ == '__main__':
    unittest.main()
