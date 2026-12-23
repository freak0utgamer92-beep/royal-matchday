#!/usr/bin/env python3
"""Optional Wikimedia Commons discovery. Results are candidates, not verified photos."""
import argparse, json, re, time, urllib.parse, urllib.request
from pathlib import Path

API='https://commons.wikimedia.org/w/api.php'
USER_AGENT='BlueprintFM-GroundAssetResearch/0.1 (human-reviewed reference discovery)'

def query_commons(name, limit=5):
    params={'action':'query','generator':'search','gsrsearch':'filetype:bitmap '+name,
            'gsrnamespace':'6','gsrlimit':str(limit),'prop':'imageinfo',
            'iiprop':'url|extmetadata|size','format':'json'}
    req=urllib.request.Request(API+'?'+urllib.parse.urlencode(params),headers={'User-Agent':USER_AGENT})
    with urllib.request.urlopen(req,timeout=25) as response:
        payload=json.load(response)
    results=[]
    for page in (payload.get('query',{}).get('pages',{}) or {}).values():
        info=(page.get('imageinfo') or [{}])[0]
        ext=info.get('extmetadata') or {}
        def plain(field):
            return re.sub(r'<[^>]*>','',str((ext.get(field) or {}).get('value') or ''))[:500]
        results.append({'title':page.get('title'),'description_page':info.get('descriptionurl'),
                        'image_url':info.get('url'),'width':info.get('width'),
                        'height':info.get('height'),'license':plain('LicenseShortName'),
                        'license_url':plain('LicenseUrl'),'artist':plain('Artist'),
                        'attribution':plain('AttributionRequired'),
                        'status':'unverified_candidate','selected':False})
    return sorted(results,key=lambda c:c.get('title') or '')

def main():
    p=argparse.ArgumentParser(description='Wikimedia Commons reference candidates for Blueprint FM')
    p.add_argument('--input',type=Path,required=True)
    p.add_argument('--output',type=Path,default=Path('reference-candidates.json'))
    p.add_argument('--max-per-object',type=int,default=5)
    p.add_argument('--delay',type=float,default=1.0)
    a=p.parse_args()
    if not 1<=a.max_per_object<=10: p.error('--max-per-object muss 1 bis 10 sein')
    payload=json.loads(a.input.read_text(encoding='utf-8-sig'))
    if payload.get('schema')!='blueprint-fm.asset-requests.v1':p.error('Unbekanntes Exportformat')
    candidates=[]
    for item in payload.get('requests',[]):
        if item.get('tier') not in ('club_candidate','sports_candidate'):continue
        name=str(item.get('name') or '').strip()
        if len(name)<5 or name.lower().startswith(('gebäude','building')):continue
        row={'object_id':str(item.get('object_id') or ''),'name':name,'candidates':[]}
        try:row['candidates']=query_commons(name,a.max_per_object)
        except Exception as exc:row['error']=str(exc)[:300]
        candidates.append(row)
        time.sleep(max(0,min(a.delay,5)))
    output={'schema':'blueprint-fm.reference-candidates.v1','source':'Wikimedia Commons',
            'note':'Suchtreffer sind unbestätigt. Bildrechte, Motiv und Architektur vor Nutzung prüfen.',
            'items':candidates}
    a.output.parent.mkdir(parents=True,exist_ok=True)
    a.output.write_text(json.dumps(output,ensure_ascii=False,indent=2),encoding='utf-8')
    print(f'{len(candidates)} Gebäude recherchiert; Kandidatenliste: {a.output}')
if __name__=='__main__':main()
