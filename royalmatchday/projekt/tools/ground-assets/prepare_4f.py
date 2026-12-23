#!/usr/bin/env python3
"""Generate an offline visual reference review and an unapproved asset production manifest."""
import argparse
import hashlib
import html
import json
from pathlib import Path
from urllib.parse import quote


def sha(path):
    h=hashlib.sha256()
    with path.open('rb') as f:
        for b in iter(lambda:f.read(1024*1024),b''): h.update(b)
    return h.hexdigest()


def main():
    p=argparse.ArgumentParser()
    p.add_argument('--preflight',type=Path,default=Path('output/asset-preflight-4e.json'))
    p.add_argument('--out',type=Path,default=Path('output'))
    a=p.parse_args()
    source=json.loads(a.preflight.read_text(encoding='utf-8-sig'))
    if source.get('schema')!='blueprint-fm.asset-preflight.v1':p.error('Unbekanntes Preflight-Format')
    a.out.mkdir(parents=True,exist_ok=True)
    manifest=[]; cards=[]
    for item in source['items']:
        oid=item['object_id']; rel=Path(item['reference_file'])
        # Paths are controlled by the local export, never permit traversal.
        if rel.is_absolute() or '..' in rel.parts or rel.parts[0]!='references':
            p.error('Ungültiger Referenzpfad: '+str(rel))
        target=Path.cwd()/rel
        intact=target.is_file() and target.suffix.lower() in ('.jpg','.jpeg','.png','.webp')
        digest=sha(target) if intact else None
        status='ready_for_visual_review' if intact else 'missing_reference'
        manifest.append({'object_id':oid,'name':item['name'],'reference_file':rel.as_posix(),
          'sha256':digest,'reference_status':status,'architecture_verified':False,
          'asset_status':'not_generated','asset_file':None,'admin_review_required':True,
          'license':item.get('license'),'license_url':item.get('license_url'),
          'source_url':item.get('source_url'),
          'production_notes':'Foto ist nur Referenz; originalgetreues 2.5D-Asset separat erzeugen und prüfen.'})
        pic=('<img loading="lazy" src="../'+quote(rel.as_posix(),safe='/')+'" alt="Referenzfoto">' if intact else '<div class="missing">Bild fehlt</div>')
        cards.append(f'''<article class="card"><div class="photo">{pic}</div><div class="details"><h2>{html.escape(item['name'])}</h2>
        <p class="muted">{html.escape(oid)}</p><p><strong>Referenz:</strong> {html.escape(status)} · <strong>Asset:</strong> noch nicht erstellt</p>
        <p><a href="{html.escape(item.get('source_url') or '#',quote=True)}" target="_blank" rel="noopener">Bildquelle prüfen</a> · {html.escape(item.get('license') or 'Lizenz unbekannt')}</p>
        <label>Motivprüfung <select data-id="{html.escape(oid,quote=True)}"><option value="pending">Noch nicht geprüft</option><option value="accepted_reference">Motiv passt als Referenz</option><option value="rejected_reference">Falsches Motiv</option></select></label>
        <label>Kommentar <textarea data-note="{html.escape(oid,quote=True)}" placeholder="Was ist zu korrigieren?"></textarea></label></div></article>''')
    manifest_path=a.out/'architecture-manifest-4f.json'
    manifest_path.write_text(json.dumps({'schema':'blueprint-fm.architecture-manifest.v1','status':'not_published',
      'note':'Keine Architekturbestätigung und keine generierten 2.5D-Assets. Entscheidungen nur manuell.',
      'items':manifest},ensure_ascii=False,indent=2),encoding='utf-8')
    page='''<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Blueprint FM · Architekturprüfung 4f</title>
<style>body{font:14px Inter,Segoe UI,Arial,sans-serif;background:#edf3fa;color:#172b4d;margin:0}header{background:#0b1730;color:white;padding:22px max(20px,calc((100vw - 1150px)/2))}h1{margin:0 0 8px;font-size:24px}main{max-width:1150px;margin:24px auto;padding:0 18px}.card{background:white;border:1px solid #d9e3f0;border-radius:12px;margin:18px 0;display:grid;grid-template-columns:minmax(260px,1fr) 1fr;overflow:hidden}.photo{background:#e4ebf4;min-height:230px;display:flex;align-items:center;justify-content:center}.photo img{width:100%;height:100%;max-height:380px;object-fit:contain}.details{padding:20px}h2{margin:0 0 8px}.muted{color:#71829c;overflow-wrap:anywhere}label{display:block;margin-top:16px;font-weight:600}select,textarea{display:block;width:100%;box-sizing:border-box;margin-top:6px;padding:10px;border:1px solid #c7d5e7;border-radius:8px;font:inherit}textarea{min-height:65px}button{background:#c8102e;color:white;border:0;border-radius:9px;padding:13px 18px;font-weight:bold;cursor:pointer}.note{background:white;padding:16px;border-radius:10px;border:1px solid #d9e3f0}a{color:#2869d8}@media(max-width:700px){.card{grid-template-columns:1fr}}</style>
<header><h1>Blueprint FM · Architekturprüfung 4f</h1>Lokale Referenzprüfung · keine automatische Veröffentlichung</header><main><div class="note">Prüfe die Fotos direkt hier. <strong>„Motiv passt“ bestätigt nur das Referenzbild, nicht die fertige Architektur.</strong> Nach der Prüfung unten JSON herunterladen. Keine Daten werden ins Internet übertragen.</div>
''' + ''.join(cards) + '''<button id="export">Prüfentscheidungen als JSON herunterladen</button><p class="muted">Die Originaldateien und bestehenden Generatorversionen werden nicht verändert.</p></main>
<script>document.getElementById('export').addEventListener('click',()=>{const items=[...document.querySelectorAll('select[data-id]')].map(s=>({object_id:s.dataset.id,decision:s.value,note:document.querySelector('textarea[data-note="'+s.dataset.id+'"]').value}));const payload={schema:'blueprint-fm.reference-decisions.v1',architecture_verified:false,items};const blob=new Blob([JSON.stringify(payload,null,2)],{type:'application/json'});const url=URL.createObjectURL(blob);const a=document.createElement('a');a.href=url;a.download='reference-decisions-4f.json';a.click();setTimeout(()=>URL.revokeObjectURL(url),1000)});</script></html>'''
    html_path=a.out/'architecture-review-4f.html';html_path.write_text(page,encoding='utf-8')
    print('Referenzen:',len(manifest),'| Vorhanden:',sum(x['sha256'] is not None for x in manifest))
    print('Prüfseite:',html_path,'\nAsset-Auftragsliste:',manifest_path)

if __name__=='__main__':main()
