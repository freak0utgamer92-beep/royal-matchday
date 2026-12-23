#!/usr/bin/env python3
"""Build a reviewable, non-publishing 2.5D asset production queue from 4f approvals."""
import json
from pathlib import Path
from datetime import datetime, timezone

ROOT = Path(__file__).resolve().parent
OUT = ROOT / 'output'

def read_json(path):
    with path.open('r', encoding='utf-8-sig') as fh:
        return json.load(fh)

def main():
    OUT.mkdir(exist_ok=True)
    manifest_path = OUT / 'architecture-manifest-4f.json'
    decisions_path = OUT / 'reference-decisions-4f.json'
    if not manifest_path.is_file() or not decisions_path.is_file():
        missing = [str(p) for p in (manifest_path, decisions_path) if not p.is_file()]
        raise SystemExit('Fehlende Eingabedatei(en): ' + ', '.join(missing))
    manifest, decisions = read_json(manifest_path), read_json(decisions_path)
    if manifest.get('schema') != 'blueprint-fm.architecture-manifest.v1':
        raise SystemExit('Unerwartetes Manifest-Schema')
    if decisions.get('schema') != 'blueprint-fm.reference-decisions.v1':
        raise SystemExit('Unerwartetes Entscheidungs-Schema')
    dmap = {}
    for item in decisions.get('items', []):
        oid = item.get('object_id')
        if not oid or oid in dmap:
            raise SystemExit('Leere oder doppelte Objekt-ID in Entscheidungen')
        dmap[oid] = item
    mmap = {x['object_id']: x for x in manifest.get('items', [])}
    if set(dmap) != set(mmap):
        raise SystemExit('Objekt-IDs stimmen nicht überein: ' + str(sorted(set(dmap) ^ set(mmap))))
    tasks = []
    for oid, entry in mmap.items():
        decision = dmap[oid]['decision']
        if decision != 'accepted_reference':
            continue
        photo = ROOT / entry['reference_file']
        tasks.append({
            'object_id': oid,
            'name': entry['name'],
            'reference_file': entry['reference_file'],
            'reference_present_locally': photo.is_file(),
            'source_url': entry.get('source_url'),
            'license': entry.get('license'),
            'license_url': entry.get('license_url'),
            'asset_status': 'brief_ready_not_generated',
            'review_required': True,
            'brief': {
                'goal': 'Originalgetreues 2.5D/isometrisches Architektur-Asset für Blueprint FM',
                'reference_scope': 'Foto ist eine visuelle Referenz, kein Nachweis aller Gebäudeseiten',
                'requirements': [
                    'Gebäudeform, Fassadenmaterial, Dachform und Proportionen aus verifizierten Referenzen ableiten',
                    'Keine erfundenen Originaldetails oder generischen Glasfassaden als gesicherte Architektur ausgeben',
                    'Transparenter Hintergrund, konsistente Kamera und Maßstab für Spielszene',
                    'OSM-Grundriss und Ausrichtung erst beim späteren Szenen-Mapping verbindlich abgleichen',
                    'Quellen-/Lizenzhinweise dokumentieren; vor Veröffentlichung Rechte und nötige Attribution prüfen',
                    'Tag/Nacht-Varianten optional erst nach Freigabe des Grundassets'
                ],
                'missing_evidence': [
                    'Geprüfte Mehrseitenansichten und Dachansicht',
                    'Geprüfte Gebäudehöhe, Orientierung und Maße',
                    'Geprüfter Szenen-Grundriss/Asset-Anker'
                ],
                'approval_gates': ['asset_rendered', 'architecture_reviewed', 'geometry_aligned', 'admin_approved']
            }
        })
    result = {
        'schema': 'blueprint-fm.asset-production-queue.v1',
        'generated_at': datetime.now(timezone.utc).isoformat(),
        'status': 'production_briefs_only',
        'architecture_verified': False,
        'publish_allowed': False,
        'accepted_reference_count': len(tasks),
        'tasks': tasks
    }
    target = OUT / 'asset-production-queue-4g.json'
    target.write_text(json.dumps(result, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
    print('Schritt 4g erfolgreich: ' + str(len(tasks)) + ' Produktionsaufträge vorbereitet.')
    print('Ergebnis: ' + str(target))
    print('Keine Grafiken erzeugt, keine Datenbank/Website verändert, keine Veröffentlichung.')
    for task in tasks:
        if not task['reference_present_locally']:
            print('Hinweis: Referenz lokal nicht gefunden: ' + task['reference_file'])

if __name__ == '__main__':
    main()
