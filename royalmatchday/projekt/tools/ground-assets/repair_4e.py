#!/usr/bin/env python3
"""Repair missing/changed Commons reference files without approving their architectural accuracy."""
import argparse
import hashlib
import json
import os
import re
import tempfile
from pathlib import Path
from urllib.parse import urlparse

from reference_prepare import download, LICENSES


def digest(path):
    h = hashlib.sha256()
    with path.open('rb') as stream:
        for chunk in iter(lambda: stream.read(1024 * 1024), b''):
            h.update(chunk)
    return h.hexdigest()


def main():
    parser = argparse.ArgumentParser(description='Blueprint FM 4e: Commons-Referenzen reparieren')
    parser.add_argument('--review', type=Path, default=Path('reference-review-4d-vorschlag.json'))
    parser.add_argument('--references', type=Path, default=Path('references'))
    parser.add_argument('--report', type=Path, default=Path('output/reference-repair-4e.json'))
    parser.add_argument('--max-mb', type=int, default=20)
    args = parser.parse_args()
    if not 1 <= args.max_mb <= 30:
        parser.error('max-mb muss zwischen 1 und 30 liegen')
    payload = json.loads(args.review.read_text(encoding='utf-8-sig'))
    if payload.get('schema') != 'blueprint-fm.reference-review.v1' or not isinstance(payload.get('items'), list):
        parser.error('Ungültiges Referenzprüfungsformat')
    args.references.mkdir(parents=True, exist_ok=True)
    results = []
    for item in payload['items']:
        oid = str(item.get('object_id') or '')
        if not re.fullmatch(r'[A-Za-z0-9_-]{1,90}', oid):
            results.append({'object_id': oid[:90], 'status': 'invalid_object_id'})
            continue
        candidate = item.get('recommended') or {}
        url = str(candidate.get('image_url') or '')
        license_name = str(candidate.get('license') or '')
        description = str(candidate.get('description_page') or '')
        parsed = urlparse(url)
        if (parsed.scheme != 'https' or parsed.hostname != 'upload.wikimedia.org'
                or license_name not in LICENSES or not description.startswith('https://commons.wikimedia.org/wiki/File:')):
            results.append({'object_id': oid, 'status': 'source_or_license_unsupported'})
            continue
        extension = Path(parsed.path).suffix.lower()
        if extension not in ('.jpg', '.jpeg', '.png', '.webp'):
            results.append({'object_id': oid, 'status': 'unsupported_extension'})
            continue
        dest = args.references / (oid + extension)
        expected = item.get('sha256')
        if dest.exists() and expected and digest(dest) == expected:
            results.append({'object_id': oid, 'status': 'reused_verified', 'reference_file': dest.as_posix()})
            continue
        # Preserve the old photograph, but download the newly selected candidate to a distinct file.
        if dest.exists():
            dest = args.references / (oid + '_4e' + extension)
            if dest.exists():
                results.append({'object_id': oid, 'status': 'existing_replacement_requires_review', 'reference_file': dest.as_posix()})
                continue
        fd, temp_name = tempfile.mkstemp(prefix='reference_4e_', suffix=extension, dir=args.references)
        os.close(fd)
        temp = Path(temp_name)
        try:
            new_hash = download(url, temp, args.max_mb * 1024 * 1024)
            # A missing file with an old checksum must still match it.
            if expected and new_hash != expected:
                results.append({'object_id': oid, 'status': 'download_checksum_changed'})
                continue
            os.replace(temp, dest)
            item['reference_file'] = dest.as_posix()
            item['sha256'] = new_hash
            item['status'] = 'downloaded_pending_review'
            item['architecture_verified'] = False
            item['admin_review_required'] = True
            results.append({'object_id': oid, 'status': 'downloaded_pending_review', 'reference_file': dest.as_posix(), 'sha256': new_hash})
        except Exception as exc:
            results.append({'object_id': oid, 'status': 'download_failed', 'error': str(exc)[:220]})
        finally:
            temp.unlink(missing_ok=True)
    # Keep original review intact. Write a new review that preflight can consume.
    review_out = args.report.parent / 'reference-review-4e.json'
    args.report.parent.mkdir(parents=True, exist_ok=True)
    review_out.write_text(json.dumps(payload, ensure_ascii=False, indent=2), encoding='utf-8')
    args.report.write_text(json.dumps({'schema': 'blueprint-fm.reference-repair.v1',
                                      'architecture_verified': False,
                                      'review_file': review_out.as_posix(), 'items': results},
                                     ensure_ascii=False, indent=2), encoding='utf-8')
    for row in results:
        print(row['object_id'], '|', row['status'])
    print('Prüfbericht:', args.report)
    print('Aktualisierte Arbeitskopie:', review_out)
    return 0


if __name__ == '__main__':
    raise SystemExit(main())
