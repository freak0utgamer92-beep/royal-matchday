#!/usr/bin/env python3
"""Create an auditable asset preparation manifest from the existing reference review.
No photo is approved or represented as a finished architectural asset.
"""
import argparse, hashlib, json, re
from pathlib import Path


def main():
    parser = argparse.ArgumentParser(description='Blueprint FM 4d – references and licensing preflight')
    parser.add_argument('--review', type=Path, default=Path('reference-review-4d-vorschlag.json'))
    parser.add_argument('--output', type=Path, default=Path('output/asset-preflight.json'))
    args = parser.parse_args()
    data = json.loads(args.review.read_text(encoding='utf-8-sig'))
    if data.get('schema') != 'blueprint-fm.reference-review.v1':
        parser.error('Unbekanntes Prüfdateiformat')
    rows = []
    for item in data.get('items', []):
        oid = str(item.get('object_id') or '')
        if not re.fullmatch(r'[a-zA-Z0-9_-]{1,90}', oid):
            continue
        original = item.get('reference_file') or ''
        filename = Path(original.replace('\\', '/')).name
        ref = Path('references') / filename
        expected = item.get('sha256')
        exists = ref.is_file()
        actual = hashlib.sha256(ref.read_bytes()).hexdigest() if exists else None
        candidate = item.get('recommended') or {}
        verified = bool(item.get('architecture_verified'))
        rows.append({
            'object_id': oid, 'name': item.get('name'),
            'reference_file': ref.as_posix() if exists else None,
            'reference_integrity': 'ok' if exists and expected and actual == expected else ('missing' if not exists else 'changed_or_unverified'),
            'source_url': candidate.get('description_page'), 'license': candidate.get('license'),
            'license_url': candidate.get('license_url'),
            'reference_title': candidate.get('title'),
            'architecture_verified': verified,
            'admin_review_required': not verified,
            'status': ('ready_for_asset_generation' if verified and exists and actual == expected else
                       'reference_review_required' if exists and actual == expected else 'reference_missing_or_changed'),
            'note': item.get('recommendation_note', '')
        })
    result = {'schema': 'blueprint-fm.asset-preflight.v1', 'status': 'not_published',
              'note': 'Reference photos are not architecture assets; licenses and likeness must be checked before publication.',
              'items': rows}
    args.output.parent.mkdir(parents=True, exist_ok=True)
    args.output.write_text(json.dumps(result, ensure_ascii=False, indent=2), encoding='utf-8')
    print('Geprüft:', len(rows))
    for row in rows:
        print('-', row['name'], '|', row['status'], '|', row['reference_integrity'])
    print('Ergebnis:', args.output)


if __name__ == '__main__':
    main()
