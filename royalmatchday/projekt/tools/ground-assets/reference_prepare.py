#!/usr/bin/env python3
"""Rank Commons candidates and optionally download review references; never auto-verify architecture."""
import argparse, hashlib, json, re, urllib.parse, urllib.request
from pathlib import Path

LICENSES=('CC BY 4.0','CC BY-SA 4.0','CC BY 3.0','CC BY-SA 3.0','CC BY-SA 2.5','CC0','Public domain')
NEGATIVE=('iglesia','kirche','church','cathedral','basilica','kapelle','chapel','interior','innenraum')
UA='BlueprintFM-GroundAssetResearch/0.2 (Commons source attribution; local review)'

def tokens(s):
    return set(re.findall(r'[a-z0-9äöüß]+',str(s).lower().replace('arena.','arena')))-{'der','die','das','und','the','von','file','jpg','jpeg','png','münchen','allianz'}

def rank(name, candidate):
    title=str(candidate.get('title') or '')
    lower=title.lower()
    target=tokens(name)
    found=tokens(title)
    overlap=len(target & found)/max(1,len(target))
    score=round(overlap*70)
    if any(x in lower for x in NEGATIVE):score-=90
    if 'parkhaus' in name.lower() and not ('parkhaus' in lower or 'parking' in lower):score-=35
    if 'parkhaus' not in name.lower() and ('parkhaus' in lower or 'parking' in lower):score-=30
    if (candidate.get('width') or 0)>=1200 and (candidate.get('height') or 0)>=700:score+=10
    license_name=str(candidate.get('license') or '').strip()
    permitted=license_name in LICENSES and bool(candidate.get('description_page'))
    if permitted:score+=10
    else:score-=50
    return score, permitted

def download(url, path, max_bytes):
    parsed=urllib.parse.urlparse(url)
    if parsed.scheme!='https' or parsed.hostname!='upload.wikimedia.org':
        raise ValueError('Nur HTTPS-Dateien von upload.wikimedia.org erlaubt')
    req=urllib.request.Request(url,headers={'User-Agent':UA})
    with urllib.request.urlopen(req,timeout=45) as response:
        final=urllib.parse.urlparse(response.geturl())
        if final.scheme!='https' or final.hostname!='upload.wikimedia.org':
            raise ValueError('Unerlaubte Weiterleitung')
        mime=response.headers.get_content_type()
        if mime not in ('image/jpeg','image/png','image/webp'):
            raise ValueError('Kein unterstützter Bildtyp: '+mime)
        content=response.read(max_bytes+1)
        if len(content)>max_bytes:raise ValueError('Bild größer als Downloadlimit')
    path.write_bytes(content)
    return hashlib.sha256(content).hexdigest()

def main():
    p=argparse.ArgumentParser(description='Commons-Referenzen für Adminprüfung vorbereiten')
    p.add_argument('--input',type=Path,default=Path('reference-candidates.json'))
    p.add_argument('--output',type=Path,default=Path('reference-review.json'))
    p.add_argument('--references',type=Path,default=Path('references'))
    p.add_argument('--download',action='store_true',help='Beste geeignete Kandidaten herunterladen')
    p.add_argument('--min-score',type=int,default=65)
    p.add_argument('--max-mb',type=int,default=20)
    args=p.parse_args()
    payload=json.loads(args.input.read_text(encoding='utf-8-sig'))
    if payload.get('schema')!='blueprint-fm.reference-candidates.v1':p.error('Unbekanntes Kandidatenformat')
    rows=[]
    for item in payload.get('items',[]):
        name=str(item.get('name') or '')
        ranked=[]
        for candidate in item.get('candidates',[]):
            score,permitted=rank(name,candidate)
            ranked.append({**candidate,'match_score':score,'license_metadata_supported':permitted})
        ranked.sort(key=lambda x:x['match_score'],reverse=True)
        best=next((c for c in ranked if c['match_score']>=args.min_score and c['license_metadata_supported']),None)
        row={'object_id':item.get('object_id'),'name':name,'status':'candidate_for_review' if best else 'manual_reference_needed',
             'recommended':best,'alternatives':ranked,'reference_file':None,'architecture_verified':False,'admin_review_required':True}
        if best and args.download:
            try:
                args.references.mkdir(parents=True,exist_ok=True)
                oid=re.sub(r'[^a-zA-Z0-9_-]','_',str(item.get('object_id') or 'unknown'))[:90]
                ext=Path(urllib.parse.urlparse(best['image_url']).path).suffix.lower()
                if ext not in ('.jpg','.jpeg','.png','.webp'):raise ValueError('Unbekannte Dateiendung')
                path=args.references/(oid+ext)
                digest=download(best['image_url'],path,args.max_mb*1024*1024)
                row.update(status='downloaded_pending_review',reference_file=str(path),sha256=digest)
            except Exception as exc:
                row.update(status='download_error',error=str(exc)[:250])
        rows.append(row)
    out={'schema':'blueprint-fm.reference-review.v1','source':'Wikimedia Commons',
         'note':'Automatisches Ranking ist keine Motiv-, Eigentums- oder Lizenzprüfung. Bildrechte und Architektur vor Nutzung prüfen. CC BY-SA kann ShareAlike-Pflichten auslösen.',
         'items':rows}
    args.output.parent.mkdir(parents=True,exist_ok=True)
    args.output.write_text(json.dumps(out,ensure_ascii=False,indent=2),encoding='utf-8')
    print('Objekte:',len(rows),'| Kandidaten:',sum(x['recommended'] is not None for x in rows),'| Heruntergeladen:',sum(x['status']=='downloaded_pending_review' for x in rows))
    print('Prüfdatei:',args.output)
if __name__=='__main__':main()
