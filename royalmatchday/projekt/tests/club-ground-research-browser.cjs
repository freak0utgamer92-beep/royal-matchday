// Production PHP-rendered editor + production scripts, using saved real research responses.
// This checks the browser UI; authenticated STRATO HTTP routing is not simulated as a live test.
const fs=require('node:fs'),http=require('node:http'),path=require('node:path'),assert=require('node:assert/strict');
const {chromium}=require(process.env.GROUND_PLAYWRIGHT||'playwright');
const output=process.env.GROUND_RESEARCH_OUTPUT,root=path.resolve(__dirname,'..');
const actual=JSON.parse(fs.readFileSync(path.join(output,'research-browser.json'),'utf8'));
const server=http.createServer(async(req,res)=>{
 const url=new URL(req.url,'http://localhost');
 if(url.pathname==='/admin/club-ground-api.php'){
  let body='';for await(const c of req)body+=c;const q=JSON.parse(body);let data;
  if(q.op==='research_status')data=actual;
  else if(q.op==='bootstrap')data={teams:[{id:1,name:'FC Bayern München'}],sites:{current:[],historical:[]},catalog:[],generator:{message:'Testkontext',max_job_cents:0}};
  else if(q.op==='auto_latest')data=null;
  else {res.writeHead(400,{'Content-Type':'application/json'});res.end(JSON.stringify({ok:false,error:'Read-only browser test: '+q.op}));return;}
  res.setHeader('Content-Type','application/json');res.end(JSON.stringify({ok:true,data}));return;
 }
 if(url.pathname==='/admin/index.php'){res.setHeader('Content-Type','text/html; charset=utf-8');res.end(fs.readFileSync(path.join(output,'editor.html')));return;}
 const file=path.resolve(root,'.'+url.pathname);
 if(!file.startsWith(root+path.sep)||!fs.existsSync(file)){res.writeHead(404);res.end();return;}
 res.setHeader('Content-Type',file.endsWith('.js')?'application/javascript':'text/css');res.end(fs.readFileSync(file));
});
(async()=>{
 await new Promise(r=>server.listen(0,'127.0.0.1',r));const browser=await chromium.launch({headless:true,executablePath:process.env.GROUND_BROWSER});
 try{
  const page=await browser.newPage({viewport:{width:1600,height:1000}}),errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.goto('http://127.0.0.1:'+server.address().port+'/admin/index.php');
  await page.waitForFunction(()=>document.querySelector('#geTeam').value==='1');
  await page.locator('[data-open="research"]').click();await page.waitForFunction(()=>document.querySelector('#geResearchRefs').children.length>1);
  assert.equal(await page.locator('#geResearchRefs article').count(),actual.references.length);
  console.log('PASS production editor displays all 44 actual saved reference records');
  await page.locator('#geResearchSiteFilter').selectOption('club');
  assert.equal(await page.locator('#geResearchRefs article').count(),12);
  await page.locator('#geResearchRefFilter').selectOption('building_proposal');
  assert.equal(await page.locator('#geResearchRefs article').count(),2);
  assert.match(await page.locator('#geResearchRefs').innerText(),/FCB_HQ|FCB-Gebäude/);
  assert(await page.locator('#geResearchRefs img').count()>0,'actual thumbnail URLs accepted');
  const assigned=await page.locator('#geResearchRefs select').first().inputValue();assert.equal(assigned,'way_32771232');
  assert.equal(await page.locator('#geResearchRefs input[type=checkbox]:checked').count(),0);
  console.log('PASS HQ photos, exact OSM-building proposals and unchecked rights review shown');
  await page.locator('#geResearchBuildingSearch').fill('way_32771232');
  assert.equal(await page.locator('#geResearchBuildings details').count(),1);
  await page.locator('#geResearchBuildings summary').click();assert.match(await page.locator('#geResearchBuildings').innerText(),/nicht visuell bestätigt|unbekannt/);
  console.log('PASS per-building source facts and unknown architecture fields visible');
  await page.locator('#geResearch').screenshot({path:path.join(output,'research-editor.png')});
  assert.deepEqual(errors,[]);console.log('PASS existing editor and research script run without browser JavaScript errors');
 }finally{await browser.close();server.close();}
})().catch(e=>{console.error(e);server.close();process.exitCode=1;});
