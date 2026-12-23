"""Real CLI safety regression; no model/network calls and no pretend architecture assets."""
import base64,json,os,subprocess,sys,tempfile
from pathlib import Path
worker=Path(__file__).resolve().parents[1]/'tools/ground-assets/worker.py'
with tempfile.TemporaryDirectory(prefix='ground-production-boundary-') as temp:
 root=Path(temp);refs=root/'refs';refs.mkdir()
 # A file bearing an OSM ID must not acquire a reference assignment by its name.
 (refs/'way_1.png').write_bytes(b'not an architecture image')
 plan={'schema':'blueprint-fm.asset-requests.v1','target':'CLUB-INDEPENDENT TEST', 'requests':[{'object_id':'way_1','source_id':'way/1','name':'Filename is not evidence','tier':'club_candidate','job_key':'test','features':{},'individual_references':[]}]}
 source=root/'plan.json';source.write_text(json.dumps(plan),encoding='utf8')
 output=root/'output';command=[sys.executable,str(worker),'--input',str(source),'--references',str(refs),'--output',str(output),'--generate']
 env=dict(os.environ);env.pop('OPENAI_API_KEY',None)
 result=subprocess.run(command,capture_output=True,text=True,env=env);assert result.returncode==0,result.stderr
 manifest=output/'asset-manifest.json';row=json.loads(manifest.read_text(encoding='utf8'))['assets'][0]
 assert row['status']=='reference_missing' and row['asset_file'] is None
 assert row['visual_analysis']['status']=='not_performed'
 saved=manifest.read_bytes();assert subprocess.run(command,capture_output=True,env=env).returncode==0;assert manifest.read_bytes()==saved
 plan['requests'][0].update(reference_assignment_verified=True,individual_references=[{'asset_id':4,'scope':'individual_building'}],analysis_ready=False)
 (refs/'asset_4.jpeg').write_bytes(b'LOCAL TEST ONLY; NEVER SENT TO A SERVICE')
 source.write_text(json.dumps(plan),encoding='utf8');result=subprocess.run(command,capture_output=True,text=True,env=env);assert result.returncode==0,result.stderr
 row=json.loads(manifest.read_text(encoding='utf8'))['assets'][0]
 assert row['status']=='analysis_missing' and row['asset_file'] is None
 assert not list(output.glob('*.png'))
 print('PASS filename cannot assign reference; missing analysis blocks generation; no paid call; identical work reused; 0 generated PNG files')
