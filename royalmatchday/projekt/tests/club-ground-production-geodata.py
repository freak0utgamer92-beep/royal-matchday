import importlib.util,json,types,time,argparse
from pathlib import Path
from shapely.geometry import shape,box
parser=argparse.ArgumentParser(description='Local acceptance evidence; no network downloads or production DB writes')
parser.add_argument('--pbf',type=Path,required=True)
parser.add_argument('--output',type=Path,required=True)
args=parser.parse_args()
root=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location('regional',root/'tools/ground-regional/worker.py')
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
out=args.output.resolve();out.mkdir(exist_ok=True,parents=True)
w=m.Worker(types.SimpleNamespace(cache=str(out/'regional-cache'),region_map=None))
pbf=args.pbf.resolve()
t=time.monotonic()
small=w.venues(pbf,str(pbf.stat().st_mtime_ns),{'aliases':['SV Heimstetten','Sportpark Heimstetten'],'club_name':'SV Heimstetten','role':'club'})
print('Small club candidates:',json.dumps(small,ensure_ascii=False),flush=True)
sites=[('allianz','FC Bayern München','Allianz Arena',48.2187901,11.6236227),('saebener','FC Bayern München','Säbener Straße',48.1019444,11.5727778),('campus','FC Bayern München','FC Bayern Campus',48.2131871,11.5921871)]
if small:
 c=small[0];sites.append(('heimstetten','SV Heimstetten',c['name'],c['latitude'],c['longitude']))
targets=[]
for key,club,name,lat,lon in sites:
 bounds=[lat-.0045,lon-.006,lat+.0045,lon+.006]
 targets.append({'key':key,'club':club,'name':name,'latitude':lat,'longitude':lon,'bounds':bounds,'elements':[],'data_origin':'Existing Oberbayern Geofabrik PBF; no new API request'})
bounds=[min(s['bounds'][0] for s in targets),min(s['bounds'][1] for s in targets),max(s['bounds'][2] for s in targets),max(s['bounds'][3] for s in targets)]
for e in w.extract(pbf,bounds):
 # Test extraction delegates to the real worker. Exact clipping/projection remains in PHP.
 points=[]
 if e.get('geometry'):points=e['geometry']
 elif e.get('members'):points=[p for member in e['members'] for p in member.get('geometry',[])]
 elif 'lat' in e:points=[{'lat':e['lat'],'lon':e['lon']}]
 if not points:continue
 ys=[p['lat'] for p in points];xs=[p['lon'] for p in points]
 for s in targets:
  south,west,north,east=s['bounds']
  if max(ys)>=south and min(ys)<=north and max(xs)>=west and min(xs)<=east:s['elements'].append(e)
for s in targets:
 (out/(s['key']+'-osm.json')).write_text(json.dumps(s,ensure_ascii=False),encoding='utf8')
 print(s['key'],len(s['elements']),'actual OSM elements',flush=True)
(out/'extraction.json').write_text(json.dumps({'seconds':time.monotonic()-t,'sites':[{k:v for k,v in s.items() if k!='elements'} for s in targets]},ensure_ascii=False,indent=2),encoding='utf8')
