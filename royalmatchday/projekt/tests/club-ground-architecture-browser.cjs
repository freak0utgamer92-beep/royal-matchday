// Browser integration of the production renderer. Magenta fixture = NOT architecture.
const fs=require('node:fs'),http=require('node:http'),path=require('node:path'),assert=require('node:assert/strict');
const {chromium}=require(process.env.GROUND_PLAYWRIGHT||'playwright');
const out=process.env.GROUND_ARCH_OUTPUT;
const fixture=JSON.parse(fs.readFileSync(path.join(out,'browser.json'),'utf8'));
const renderer=fs.readFileSync(path.join(__dirname,'../js/club-ground-scene-renderer.js'));
const server=http.createServer((req,res)=>{
 if(req.url==='/renderer.js'){res.setHeader('Content-Type','application/javascript');res.end(renderer);return;}
 if(req.url==='/fixture'){res.setHeader('Content-Type','application/json');res.end(JSON.stringify(fixture));return;}
 res.end('<!doctype html><meta charset="utf-8"><title>Schnittstellentest – keine Originalarchitektur</title><h1>Transporttest: Magenta ist KEINE Architektur</h1><div id="view" style="position:relative;width:1200px;height:700px"></div><script src="/renderer.js"></script>');
});
(async()=>{
 await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));
 const browser=await chromium.launch({executablePath:process.env.GROUND_BROWSER,headless:true});
 try{
  const page=await browser.newPage({viewport:{width:1240,height:850}});
  await page.goto('http://127.0.0.1:'+server.address().port);
  const result=await page.evaluate(async()=>{
   const f=await(await fetch('/fixture')).json(),original=JSON.stringify(f.scene);
   const admin=ClubGroundRenderer.geographicScene(f.scene,{editor:true}).objects.find(o=>o.id===f.target);
   const manager=ClubGroundRenderer.geographicScene(f.scene).objects.find(o=>o.id===f.target);
   const r=ClubGroundRenderer.mount(document.getElementById('view'),f.scene,()=> 'data:image/png;base64,'+f.png,{editor:true,motion:false});
   const img=document.querySelector('#view img');await img.decode();
   return {adminAsset:admin.asset_id,managerAsset:manager.asset_id,original:admin.original_architecture,unmutated:original===JSON.stringify(f.scene),imageWidth:img.naturalWidth,title:img.parentElement.title};
  });
  assert.equal(result.adminAsset,fixture.asset_id);console.log('PASS admin preview receives pending generated PNG');
  assert.equal(result.managerAsset,0);assert.equal(result.original,false);console.log('PASS manager still receives schematic geometry; no authenticity granted');
  assert.equal(result.unmutated,true);assert.equal(result.imageWidth,80);console.log('PASS actual browser decodes PNG without mutating scene');
  assert.match(result.title,/ungeprüft/);console.log('PASS pending image is explicitly labelled unverified');
  await page.screenshot({path:path.join(out,'admin-transport-test.png'),fullPage:true});
 }finally{await browser.close();server.close();}
})().catch(e=>{console.error(e);server.close();process.exitCode=1;});
