// Local isolated HTTP/auth/export and actual version-comparison function regression.
const fs=require('fs'),path=require('path'),http=require('http'),assert=require('assert/strict'),{spawn,execFileSync}=require('child_process');
const root=path.resolve(__dirname,'..'),out=process.env.GROUND_INVENTORY_OUTPUT,php=process.env.GROUND_PHP,db=process.env.GROUND30_TEST_DB;
if(!out||!php||!/^ground30_[a-z_]+$/.test(db||''))throw Error('Isolated fixture environment required.');
const {chromium}=require(process.env.GROUND_PLAYWRIGHT||'playwright');
const harness=path.join(out,'http');fs.mkdirSync(harness+'/admin',{recursive:true});
fs.copyFileSync(root+'/admin/club-ground-inventory.php',harness+'/admin/club-ground-inventory.php');
fs.writeFileSync(harness+'/admin/adminglobal.inc.php',`<?php if(session_status()!==PHP_SESSION_ACTIVE)session_start();$root=getenv('GROUND_MAP_ROOT');spl_autoload_register(function($name)use($root){$file=$root.'/classes/services/'.$name.'.class.php';if(is_file($file))require_once $file;});$db=new stdClass;$db->connection=new mysqli('127.0.0.1','root','','${db}',33189);$db->connection->set_charset('utf8mb4');$role=$_GET['role']??'admin';$admin=['r_admin'=>$role==='admin','r_demo'=>$role==='demo'];`);
const source=fs.readFileSync(root+'/js/club-ground-editor.js','utf8'),comparison=source.split(/\r?\n/).find(s=>s.startsWith('function showRevision('));
const handlers=source.slice(source.indexOf('// Inventory reads stored server data'),source.indexOf('function siteList(){'));
const draft=JSON.parse(fs.readFileSync(out+'/draft-scene.json')),response=JSON.parse(fs.readFileSync(out+'/snapshot-response.json'));
const markup=`<!doctype html><html lang="de"><meta charset="utf-8"><title>Lokaler Versionsvergleich – Regressionstest</title><style>body{font:16px system-ui;background:#edf3ff;color:#15233d;padding:2rem}button{padding:.8rem}dialog{width:75%;border:1px solid #b5c9e5;border-radius:1rem;padding:2rem}pre{white-space:pre-wrap}#geInventoryReport{max-height:20rem;overflow:auto}</style><h1>Lokale Prüfung des bestehenden Versionsvergleichs</h1><select id="geTeam"><option value="1">Testverein</option></select><button id="geInventoryCompare">Gespeicherten Bestand vergleichen</button><button id="geInventoryBackup">Vollständigen Standortbestand herunterladen</button><p id="geInventoryStatus"></p><pre id="geInventoryReport"></pre><dialog id="geVersionDialog"><h2 id="geVersionTitle"></h2><div id="geVersionCanvas"></div><pre id="geVersionDiff"></pre></dialog><script>const $=id=>document.getElementById(id);let scene=${JSON.stringify(draft)},versionRenderer;const ClubGroundCamera={defaults:()=>({})};function architectureProfile(){return {}}function mountCameraView(){return {renderer:null,world:null}}function installRevisionRegions(){}${comparison}\n${handlers}\nwindow.testCompare=(r,s)=>{scene=s;showRevision(r)};</script></html>`;
fs.writeFileSync(harness+'/index.html','Ready');fs.writeFileSync(harness+'/admin/test.html',markup);
(async()=>{
 const port=await new Promise(resolve=>{const server=http.createServer().listen(0,'127.0.0.1',()=>{const p=server.address().port;server.close(()=>resolve(p));});});
 const child=spawn(php,['-n','-d','extension_dir='+path.dirname(php)+'/ext','-d','extension=mysqli','-d','extension=mbstring','-S','127.0.0.1:'+port,'-t',harness],{env:{...process.env,GROUND_MAP_ROOT:root},windowsHide:true});
 let browser,logs='';child.stderr.on('data',d=>logs+=d);const url='http://127.0.0.1:'+port,checks=[],errors=[];
 try{
  for(let attempt=0;attempt<80;attempt++){try{if((await fetch(url+'/index.html')).ok)break;}catch{}await new Promise(r=>setTimeout(r,50));}
  browser=await chromium.launch({headless:true,executablePath:'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe'});
  const page=await browser.newPage({viewport:{width:1280,height:900}});page.on('pageerror',e=>errors.push(e.message));await page.goto(url+'/admin/test.html');
  for(const role of ['demo','none']){const r=await page.request.get(url+'/admin/club-ground-inventory.php?mode=backup&team_id=1&role='+role);assert.equal(r.status(),403);assert(!await r.text().then(s=>s.includes('base64')));}
  checks.push('HTTP export denies demo and unauthenticated roles');
  assert.equal((await page.request.post(url+'/admin/club-ground-inventory.php?team_id=1')).status(),405);
  assert.equal((await page.request.get(url+'/admin/club-ground-inventory.php?team_id=0')).status(),400);
  checks.push('Invalid method and team rejected');
  await page.locator('#geInventoryCompare').click();await page.waitForFunction(()=>document.querySelector('#geInventoryStatus').textContent.startsWith('Lesender Vergleich abgeschlossen'));
  assert.match(await page.locator('#geInventoryReport').innerText(),/site_5[\s\S]*Abweichende Abschnitte: references/);checks.push('UI renders exact stored draft-vs-publication report');
  await page.evaluate(({r,s})=>window.testCompare(r,s),{r:response,s:draft});assert(await page.locator('#geVersionDialog').isVisible());assert.match(await page.locator('#geVersionDiff').innerText(),/Referenzzuordnungen/);
  await page.screenshot({path:out+'/snapshot-compare-local.png'});await page.evaluate(()=>document.getElementById('geVersionDialog').close());
  checks.push('Actual showRevision accepts API scene without nonexistent current field');
  await page.evaluate(({r})=>window.testCompare(r,r.scene),{r:response});assert.equal(await page.locator('#geVersionDiff').innerText(),'Keine Unterschiede zum aktuellen Entwurf.');await page.evaluate(()=>document.getElementById('geVersionDialog').close());
  checks.push('Unchanged snapshot displays no differences');
  const pending=page.waitForEvent('download');await page.locator('#geInventoryBackup').click();const download=await pending;const saved=out+'/http-backup.ndjson';await download.saveAs(saved);
  const verified=JSON.parse(execFileSync(php,['-n',root+'/tools/verify-club-ground-inventory.php',saved],{encoding:'utf8',windowsHide:true}));assert.equal(verified.integrity,'passed');assert.equal(verified.revisions,114);checks.push('Browser downloads full streamed backup; offline checks pass');
  assert.deepEqual(errors,[]);fs.writeFileSync(out+'/browser-checks.json',JSON.stringify({passed:checks.length,checks,js_errors:errors,renderer_stubbed:true,strato_new_code_tested:false},null,2));console.log('PASS '+checks.length+' HTTP/browser checks');
 }finally{if(browser)await browser.close();child.kill();fs.writeFileSync(out+'/http.log',logs);}
})().catch(error=>{console.error(error);process.exitCode=1;});
