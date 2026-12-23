#!/usr/bin/env python3
"""Blueprint FM: conservative club-ground classification proposal. No publication or DB writes."""
import argparse, json, pathlib, re, sys

TOP_CLUBS = {'fc bayern münchen', 'fc bayern munchen', 'real madrid', 'manchester united'}
KNOWN_OBJECTS = {
 'auto_stadium_osm_relation_18413487_0': ('Allianz Arena', 'stadium'),
 'auto_stadium_osm_way_937020587_0': ('Allianz Arena Gästeparkhaus', 'parking'),
 'auto_stadium_osm_relation_7115752_0': ('Parkhaus der Allianz-Arena', 'parking'),
}
MAX_LEVEL=6

def classify(name):
 n=re.sub(r'\s+', ' ', name.lower()).strip()
 if any(s in n for s in ('gästeparkhaus', 'parkhaus', 'parkplatz', 'parking')): return 'parking'
 if any(s in n for s in ('stadion', 'arena', 'stadium', 'bernabéu', 'old trafford')): return 'stadium'
 if any(s in n for s in ('training', 'leistungszentrum', 'academy', 'akademie')): return 'training'
 if 'fanshop' in n or 'store' in n: return 'fanshop'
 if 'verwaltung' in n or 'geschäftsstelle' in n: return 'administration'
 return 'unknown'

def main():
 p=argparse.ArgumentParser(description='Prepare reviewable, non-published club ground classifications')
 p.add_argument('--markers', required=True, help='Admin test marker JSON')
 p.add_argument('--queue', help='Existing asset production queue JSON')
 p.add_argument('--club', default='FC Bayern München')
 p.add_argument('--output', default='output/ground-classification-5a.json')
 a=p.parse_args()
 markers=json.loads(pathlib.Path(a.markers).read_text(encoding='utf-8-sig'))
 if markers.get('schema')!='blueprint-fm.photo-markers.v1': p.error('Unbekanntes Markierungsschema')
 queue=[]
 if a.queue:
  data=json.loads(pathlib.Path(a.queue).read_text(encoding='utf-8-sig'))
  queue=data.get('tasks', [])
  if not isinstance(queue,list): p.error('Ungültige Asset-Auftragsliste')
 by_id={str(t['object_id']):t for t in queue if isinstance(t,dict) and t.get('object_id')}
 items={}
 for obj_id, (name,kind) in KNOWN_OBJECTS.items():
  items[obj_id]={'object_id':obj_id,'name':name,'proposed_facility':kind,'classification_basis':'known_object_id','confidence':'high_for_identity_only','level_proposal':MAX_LEVEL if kind=='stadium' and a.club.lower() in TOP_CLUBS else None,'level_basis':'configured_top_club_stadium_rule' if kind=='stadium' and a.club.lower() in TOP_CLUBS else 'requires_admin_or_game_data','architecture_verified':False,'georeferenced':False,'publish_allowed':False,'admin_approval_required':True,'test_markers':[],'warnings':[]}
 for oid,t in by_id.items():
  if oid not in items:
   name=str(t.get('name') or 'Unbenanntes Gebäude')
   kind=classify(name)
   items[oid]={'object_id':oid,'name':name,'proposed_facility':kind,'classification_basis':'name_heuristic','confidence':'medium' if kind!='unknown' else 'low','level_proposal':MAX_LEVEL if kind=='stadium' and a.club.lower() in TOP_CLUBS else None,'level_basis':'configured_top_club_stadium_rule' if kind=='stadium' and a.club.lower() in TOP_CLUBS else 'requires_admin_or_game_data','architecture_verified':False,'georeferenced':False,'publish_allowed':False,'admin_approval_required':True,'test_markers':[],'warnings':[]}
 for m in markers.get('markers',[]):
  if not isinstance(m,dict):continue
  oid=str(m.get('photoId',''))
  if oid not in items:
   items[oid]={'object_id':oid,'name':'Unbekanntes Fotoobjekt','proposed_facility':'unknown','classification_basis':'unmatched_photo_id','confidence':'low','level_proposal':None,'level_basis':'requires_admin_or_game_data','architecture_verified':False,'georeferenced':False,'publish_allowed':False,'admin_approval_required':True,'test_markers':[],'warnings':['Keine gesicherte OSM-Objektzuordnung']}
  entry=items[oid]
  entry['test_markers'].append({'facility_selected':m.get('facility'), 'level_selected':m.get('level'),'x':m.get('x'),'y':m.get('y'),'use_for_levels':False,'use_for_geolocation':False})
  if m.get('facility') and classify(str(m['facility'])) != entry['proposed_facility']:
   entry['warnings'].append('Testmarkierung weicht vom erkannten Objekttyp ab; nicht automatisch übernehmen')
 output={'schema':'blueprint-fm.ground-classification-proposal.v1','club':a.club,'status':'admin_review_draft','rules':{'top_club_stadium_max_level':MAX_LEVEL,'level_is_gameplay_not_architecture':True,'manual_test_levels_ignored':True,'no_automatic_publish':True},'items':list(items.values()),'counts':{'objects':len(items),'marked_photos':sum(bool(v['test_markers']) for v in items.values()),'warnings':sum(len(v['warnings']) for v in items.values())}}
 path=pathlib.Path(a.output);path.parent.mkdir(parents=True,exist_ok=True);path.write_text(json.dumps(output,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
 print('Vorschläge:',output['counts']['objects'],'| Testfotos:',output['counts']['marked_photos'],'| Hinweise:',output['counts']['warnings'])
 print('Ausgabe:',path)

if __name__=='__main__':main()
