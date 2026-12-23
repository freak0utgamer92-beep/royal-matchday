(function(){'use strict';
const NS='http://www.w3.org/2000/svg',clamp=(n,a,b)=>Math.max(a,Math.min(b,n));
const svg=(tag,attrs={})=>{const e=document.createElementNS(NS,tag);Object.entries(attrs).forEach(([k,v])=>e.setAttribute(k,String(v)));return e;};
function toWorld(p,t,o={x:0,y:0}){const a=(t.rotation||0)*Math.PI/180,c=Math.cos(a),s=Math.sin(a),x=(p.x-o.x)*t.scale,y=(p.y-o.y)*t.scale;return{x:t.x+x*c-y*s,y:t.y+x*s+y*c};}
function toLocal(p,t,o={x:0,y:0}){const a=-(t.rotation||0)*Math.PI/180,c=Math.cos(a),s=Math.sin(a),x=p.x-t.x,y=p.y-t.y;return{x:o.x+(x*c-y*s)/t.scale,y:o.y+(x*s+y*c)/t.scale};}
function layout(document,regions){
 const maxW=Math.max(...regions.map(r=>r.views[0].viewport.width)),maxH=Math.max(...regions.map(r=>r.views[0].viewport.height));
 return new Map(document.regions.map((r,i)=>[r.id,r.placement.configured?{...r.placement}:{...r.placement,x:100+i*(maxW+200),y:150,scale:1,rotation:0,staged:true}]));
}
function mount(viewport,payload,options={}){
 viewport._worldRenderer?.destroy();viewport.replaceChildren();viewport.classList.add('gw-viewport');viewport.dataset.mode='pan';
 let doc=payload.document,positions=layout(doc,payload.regions),camera={...doc.camera},frame,gesture=null,pinch=null,selected='',mode='pan',draftPoints=[],cursorClient=null,suppressClick=false,destroyed=false;
 let recognition=null,living=null,cameraAnimation=0;
 const pointers=new Map();
 const photographic=options.photographic===true;viewport.dataset.photographic=String(photographic);
 const sourceApis=[],world=document.createElement('div'),regionsLayer=document.createElement('div'),links=svg('svg'),guides=svg('svg'),regionNodes=new Map();let layerSignature='';
 world.className='gw-world';regionsLayer.className='gw-regions';world.append(regionsLayer,links,guides);viewport.append(world);
 for(const layer of [links,guides]){layer.classList.add('gw-vector');layer.setAttribute('viewBox',`0 0 ${doc.canvas.width} ${doc.canvas.height}`);layer.style.pointerEvents='none';}
 links.dataset.worldConnections='';guides.dataset.worldDrawing='';
 const fakeScene={canvas:doc.canvas,artwork_map:{enabled:true}},notes=document.createElement('div');notes.className='gw-map-notice';notes.textContent=payload.published?'Fiktive Vereinswelt · ausdrücklich veröffentlichte Karte':'Fiktive Vereinswelt · unveröffentlichter Admin-Entwurf';viewport.append(notes);
 let visual=null;function visualImage(id){const base=payload.visual?.images.find(v=>v.region_id===id),assigned=doc.composition?.regions.find(v=>v.region_id===id);return base?{...base,...assigned}:null;}
 function applyCamera(notify=false){frame=window.ClubGroundCamera.apply(viewport,world,fakeScene,camera);camera={center_x:frame.center_x,center_y:frame.center_y,zoom:camera.zoom};visual?.update();recognition?.update(doc);living?.draw();renderDraft();if(notify)options.onCamera?.({...camera});}
 function cancelCameraAnimation(){cancelAnimationFrame(cameraAnimation);cameraAnimation=0;viewport.dataset.cameraAnimating='false';}
 function focusCamera(next,notify){cancelCameraAnimation();if(!notify||matchMedia('(prefers-reduced-motion:reduce)').matches){camera=next;applyCamera(notify);return;}const start={...camera},began=performance.now();viewport.dataset.cameraAnimating='true';function step(t){if(destroyed)return;const u=clamp((t-began)/240,0,1),k=u*u*(3-2*u);camera=Object.fromEntries(['center_x','center_y','zoom'].map(key=>[key,start[key]+(next[key]-start[key])*k]));applyCamera(u===1);if(u<1)cameraAnimation=requestAnimationFrame(step);else{cameraAnimation=0;viewport.dataset.cameraAnimating='false';}}cameraAnimation=requestAnimationFrame(step);}
 function point(e){const rect=viewport.getBoundingClientRect();return{x:(e.clientX-rect.left-frame.x)/frame.scale,y:(e.clientY-rect.top-frame.y)/frame.scale};}
 function masterActive(){return photographic&&!!doc.composition?.master;}
 function frameFor(id){return masterActive()?regionNodes.get(id).b:payload.regions.find(r=>r.id===id).views[0].viewport;}
 function endpoint(e){return toWorld(e,positions.get(e.region_id),frameFor(e.region_id));}
 function renderConnections(){
  links.replaceChildren();if(masterActive()){const m=doc.composition.master;if(options.editor&&options.connectionsVisible!==false&&m.analysis)for(const p of m.analysis.paths){const points=p.points.map(q=>`${m.rect.x+q.x*m.rect.width},${m.rect.y+q.y*m.rect.height}`).join(' ');for(const [stroke,width] of [['#10283c',7],['#4bf0dc',3]]){const line=svg('polyline',{points,fill:'none',stroke,'stroke-width':width,'vector-effect':'non-scaling-stroke','stroke-linecap':'round','stroke-linejoin':'round','stroke-dasharray':m.analysis.review.confirmed?'':'6 4'});line.dataset.analysisRoute=p.id;links.append(line);}}return;}if(options.connectionsVisible===false||(photographic&&!options.editor))return;
  for(const c of doc.connections){
   // An uncalibrated OSM check view must not pretend to align with artwork anchors.
   if([c.from,c.to].some(e=>doc.regions.find(r=>r.id===e.region_id)?.placement.layers?.geography&&payload.regions.find(r=>r.id===e.region_id)?.views[0].mode==='artwork'))continue;
   const pts=[endpoint(c.from),...c.points,endpoint(c.to)],line=svg('polyline',{points:pts.map(p=>`${p.x},${p.y}`).join(' '),fill:'none',stroke:c.type==='road'?'#8f8269':'#cfb76d','stroke-width':c.width,'stroke-linejoin':'round','stroke-linecap':'round',tabindex:0,role:'button','aria-label':c.name});
   line.dataset.connectionId=c.id;line.dataset.worldGeometry='connection';line.style.pointerEvents='stroke';const t=svg('title');t.textContent=c.name+' · fiktiver, ungeprüfter Entwurf';line.append(t);line.addEventListener('click',e=>{e.stopPropagation();if(!suppressClick&&!mode.startsWith('draw'))options.onConnection?.(c);});line.addEventListener('keydown',e=>{if(e.key==='Enter'&&!mode.startsWith('draw')){e.preventDefault();options.onConnection?.(c);}});links.append(line);
  }
 }
 function item(region,view,type,value){if(suppressClick||mode.startsWith('draw'))return;options.onItem?.({region_id:region.id,source_id:view.source_id,revision_id:view.revision_id,type,item:value,meta:region.meta,canonical_site_id:region.canonical_site_id});}

 function renderMasterRegions(){
  const m=doc.composition.master,descriptor=payload.visual.master,k=m.rect.width/descriptor.image.width;viewport.dataset.master='true';const background=visual.image(regionsLayer,{...descriptor,...m,mask:{top:0,right:0,bottom:0,left:0,polygon:[]},tone:{brightness:1,contrast:1,saturation:1}});background.dataset.worldMasterImage='';background.style.zIndex='0';if(doc.regions.every(r=>r.placement.layers?.background===false))background.style.display='none';
  for(const r of payload.regions){const config=m.regions.find(c=>c.region_id===r.id),f=config.frame,flags=doc.regions.find(c=>c.id===r.id).placement.layers||{},visible=doc.regions.find(c=>c.id===r.id).placement.visible,b={x:0,y:0,width:f.width,height:f.height},view=r.views[0];positions.set(r.id,{x:m.rect.x+f.x*k,y:m.rect.y+f.y*k,scale:k,rotation:0,z:10,visible});
   const node=document.createElement('section');node.className='gw-region gw-master-region';node.dataset.regionId=r.id;node.style.cssText='width:'+f.width+'px;height:'+f.height+'px';node.setAttribute('aria-label',r.name);const label=document.createElement('div');label.className='gw-region-label';node.append(label);const overlay=svg('svg',{viewBox:'0 0 '+f.width+' '+f.height});overlay.classList.add('gw-vector','gw-items');overlay.style.pointerEvents='none';node.append(overlay);regionsLayer.append(node);regionNodes.set(r.id,{node,b,view});
   const pts=points=>points.map(p=>p.x*f.width+','+p.y*f.height).join(' '),area=svg('polygon',{points:pts(config.boundary),fill:'transparent',stroke:options.editor&&flags.boundaries!==false?'#d8bb76':'none','stroke-width':2,'stroke-dasharray':'8 5',tabindex:0,role:'button','aria-label':r.name+' · Bereichsinformation'});area.dataset.masterArea=r.id;area.dataset.worldGeometry='area';const areaTitle=svg('title');areaTitle.textContent=r.name+' · Bereichsgrenze des Weltentwurfs, keine temporäre Zeichnung';area.append(areaTitle);area.dataset.boundary=String(flags.boundaries!==false);area.style.pointerEvents=flags.hotspots===false?'none':'all';const areaClick=e=>{if(e)e.stopPropagation();if(!suppressClick&&!mode.startsWith('draw')){options.onSelect?.(r.id);options.onArea?.(r.id);}};area.addEventListener('click',areaClick);area.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();areaClick(e);}});overlay.append(area);
   for(const h of m.markers.filter(h=>h.region_id===r.id&&h.points.length)){if(h.type==='slot'?flags.slots===false:flags.hotspots===false||flags.objects===false)continue;const source=r.views.find(v=>v.source_id===h.source_id),target=source?.scene[h.type==='hotspot'?'artwork_map':h.type==='object'?'objects':'slots'];const value=h.type==='hotspot'?target?.hotspots?.find(o=>o.id===h.target_id):target?.find(o=>o.id===h.target_id);if(!value)continue;const slot=h.type==='slot',shape=svg('polygon',{points:pts(h.points),fill:slot?'#d9aa3618':'transparent',stroke:slot?'#b48620':options.editor?'#d8bb76':'transparent','stroke-width':2,'stroke-dasharray':slot?'6 4':'','tabindex':0,role:'button','aria-label':h.name+(h.review.confirmed?'':' · Kalibrierung ungeprüft')});shape.dataset.masterMarker=h.id;shape.dataset.worldGeometry=h.type==='slot'?'slot':'hotspot';if(slot)shape.dataset.worldSlot=h.target_id;if(h.type==='hotspot')shape.dataset.hotspot=h.target_id;shape.style.pointerEvents=slot?'stroke':'all';const title=svg('title');title.textContent=(slot?'Bauplatz-Kalibrierung: ':'Informations-Hotspot: ')+h.name+' · Weltentwurf'+(h.review.confirmed?'':' · Bildzuordnung noch nicht bestätigt');shape.append(title);const activate=e=>{e.stopPropagation();if(suppressClick||mode.startsWith('draw'))return;options.onItem?.({region_id:r.id,source_id:source.source_id,revision_id:source.revision_id,type:h.type,item:value,meta:r.meta,canonical_site_id:r.canonical_site_id,calibration:h.review});};shape.addEventListener('click',activate);shape.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();activate(e);}});overlay.append(shape);}
  }applyPositions();
 }
 function renderRegions(){
  layerSignature=JSON.stringify([doc.regions.map(r=>r.placement.layers||{}),doc.composition]);
  visual?.destroy();visual=photographic?window.ClubGroundWorldVisual.mount(viewport,{url:options.visualAssetUrl,responsive:payload.visual?.responsive_available,onError:options.onError}):null;
  sourceApis.splice(0).forEach(a=>a.destroy());regionsLayer.replaceChildren();regionNodes.clear();viewport.dataset.master=String(masterActive());if(masterActive()){renderMasterRegions();return;}
  for(const r of payload.regions){
   const region=doc.regions.find(x=>x.id===r.id),t=positions.get(r.id),flags=region.placement.layers||{},alternative=(!photographic||options.editor)&&flags.geography&&r.views.find(v=>v.mode==='geography'),view=alternative||r.views[0],b=view.viewport,photo=photographic&&!alternative?visualImage(r.id):null,missing=photographic&&!alternative&&!photo;
   const node=document.createElement('section');node.className='gw-region';node.dataset.regionId=r.id;node.style.cssText=`width:${b.width}px;height:${b.height}px;z-index:${Math.round(t.z||0)};display:${t.visible?'block':'none'}`;node.setAttribute('aria-label',r.name);node.tabIndex=0;
   const label=document.createElement('div');label.className='gw-region-label';label.textContent=r.name+(t.staged?' · Arbeitsanordnung, unbestätigt':'')+(alternative&&r.views[0].mode==='artwork'?' · OSM-Prüfebene, nicht PNG-kalibriert':'');node.append(label);
   const clip=document.createElement('div');clip.className='gw-region-clip';const local=document.createElement('div');local.className='gw-local';local.style.cssText=`width:${view.scene.canvas.width}px;height:${view.scene.canvas.height}px;left:${-b.x}px;top:${-b.y}px`;clip.append(local);node.append(clip);regionsLayer.append(node);regionNodes.set(r.id,{node,b,view});
   if(!photographic||alternative||view.mode==='artwork'){
    const api=window.ClubGroundRenderer.worldMount(local,view.scene,options.assetUrl,{adminPreview:true,editor:false,artworkEdit:false,motion:false,showSlots:false,light:'day',deferWorldBackground:photographic&&!alternative,onGroundObject:o=>item(r,view,'object',o),onHotspot:h=>item(r,view,'hotspot',h),onBackgroundError:()=>options.onError?.('Hintergrund von '+r.name+' konnte nicht geladen werden.')});sourceApis.push(api);
   }
   node.classList.toggle('gw-asset-missing',missing);if(missing&&options.editor){const m=document.createElement('p');m.className='gw-missing-label';m.textContent=r.name+' · realistische Grafik fehlt';clip.append(m);}if(missing&&!options.editor)node.style.pointerEvents='none';
   if(photo){const image=visual.image(local,photo);image.style.zIndex='0';const art=local.querySelector('svg');if(art)art.style.zIndex='1';if(flags.background===false)image.style.display='none';}
   // Pure drawing layers, with no local camera or animation controls.
   if(view.mode==='artwork'){
    local.querySelector('[data-map-background]')?.setAttribute('visibility',flags.background===false?'hidden':'visible');
    if(!options.editor)local.querySelectorAll('[data-hotspot]').forEach(el=>{const h=view.scene.artwork_map.hotspots.find(x=>x.id===el.dataset.hotspot);if(!h?.reviewed)el.style.pointerEvents='none';});
    if(flags.hotspots===false)local.querySelectorAll('[data-hotspot]').forEach(el=>el.style.display='none');
   }
   local.querySelectorAll('.ground-slot,.ground-geo-attribution,[data-map-notice]').forEach(el=>el.hidden=true);
   if(flags.objects===false)local.querySelectorAll('.ground-object').forEach(el=>el.style.display='none');
   const overlay=svg('svg',{viewBox:`0 0 ${view.scene.canvas.width} ${view.scene.canvas.height}`});overlay.classList.add('gw-vector','gw-items');overlay.style.pointerEvents='none';local.append(overlay);
   if(photo?.mask.polygon.length){const polygon='polygon('+photo.mask.polygon.map(p=>`${(photo.rect.x+p.x*photo.rect.width)/view.scene.canvas.width*100}% ${(photo.rect.y+p.y*photo.rect.height)/view.scene.canvas.height*100}%`).join(',')+')';overlay.style.clipPath=polygon;const art=local.querySelector('svg');if(art)art.style.clipPath=polygon;}
   if(flags.objects!==false&&!missing&&(!photo||view.mode==='artwork'||photo.alignment.confirmed))for(const o of view.scene.objects.filter(o=>o.visible!==false&&(o.geo?.category==='building'||o.kind==='building'||o.asset_id))){
    const rect=svg('rect',{x:o.x-(o.anchor_x||0)*o.width,y:o.y-(o.anchor_y||0)*o.height,width:o.width,height:o.height,fill:'transparent',stroke:'transparent',transform:`rotate(${o.rotation||0} ${o.x} ${o.y})`,tabindex:0,role:'button','aria-label':o.name});rect.dataset.worldObject=o.id;rect.style.pointerEvents='all';rect.addEventListener('click',e=>{e.stopPropagation();item(r,view,'object',o);});rect.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();item(r,view,'object',o);}});overlay.append(rect);
   }
   if(flags.slots!==false)for(const slot of view.scene.slots){
    const rect=svg('rect',{x:slot.x,y:slot.y,width:slot.width,height:slot.height,transform:`rotate(${slot.rotation||0} ${slot.x+slot.width/2} ${slot.y+slot.height/2})`,fill:slot.reviewed&&slot.released?'#42aa5b26':'#d9aa3626',stroke:slot.reviewed&&slot.released?'#25873c':'#b48620','stroke-width':2,'stroke-dasharray':'8 5',tabindex:0,role:'button','aria-label':slot.name+(slot.reviewed&&slot.released?'':' · gesperrt')});rect.dataset.worldSlot=slot.id;rect.style.pointerEvents='all';rect.addEventListener('click',e=>{e.stopPropagation();item(r,view,'slot',slot);});rect.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();item(r,view,'slot',slot);}});overlay.append(rect);
   }
   if(photo&&flags.hotspots!==false)for(const h of doc.composition?.hotspots?.filter(h=>h.region_id===r.id)||[]){const source=r.views.find(v=>v.source_id===h.source_id),target=source?.scene[h.type==='object'?'objects':'slots']?.find(o=>o.id===h.target_id);if(!target)continue;const polygon=svg('polygon',{points:h.points.map(p=>p.x+','+p.y).join(' '),fill:'transparent',stroke:options.editor?'#e9bf53':'transparent','stroke-width':2,tabindex:0,role:'button','aria-label':h.name});polygon.dataset.worldPhotoHotspot=h.id;polygon.style.pointerEvents='all';polygon.addEventListener('click',e=>{e.stopPropagation();item(r,source,h.type,target);});polygon.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();item(r,source,h.type,target);}});overlay.append(polygon);}
   node.classList.toggle('gw-no-boundary',flags.boundaries===false||!options.editor);node.addEventListener('click',()=>{if(!suppressClick&&!mode.startsWith('draw'))options.onSelect?.(r.id);});node.addEventListener('keydown',e=>{if(e.target===node&&e.key==='Enter')options.onSelect?.(r.id);});
  }
  if(visual)for(const descriptor of payload.visual?.images.filter(v=>!v.region_id)||[]){const data={...descriptor,...doc.composition?.elements.find(v=>v.id===descriptor.id)};if(!data.visible)continue;const wrapper=document.createElement('div');wrapper.className='gw-visual-piece';wrapper.dataset.visualId=data.id;wrapper.style.cssText=`position:absolute;left:${data.rect.x}px;top:${data.rect.y}px;width:${data.rect.width}px;height:${data.rect.height}px;transform:rotate(${data.rotation}deg);transform-origin:0 0;z-index:${Math.round(data.z)};opacity:${data.opacity}`;wrapper.tabIndex=0;wrapper.setAttribute('role','button');wrapper.setAttribute('aria-label',data.name);regionsLayer.append(wrapper);visual.image(wrapper,{...data,rect:{...data.rect,x:0,y:0}});wrapper.addEventListener('click',e=>{e.stopPropagation();if(!suppressClick&&!mode.startsWith('draw'))options.onVisualSelect?.(data.id);});}
  applyPositions();
 }
 function applyPositions(){for(const[id,{node,view}]of regionNodes){const t=positions.get(id),r=payload.regions.find(r=>r.id===id);node.style.display=t.visible?'block':'none';node.style.zIndex=String(Math.round(t.z||0));node.style.transform=`translate(${t.x}px,${t.y}px) rotate(${t.rotation||0}deg) scale(${t.scale})`;node.classList.toggle('gw-selected',selected===id);node.querySelector('.gw-region-label').textContent=r.name+(t.staged?' · Arbeitsanordnung, unbestätigt':'')+(view.mode==='geography'&&r.views[0].mode==='artwork'?' · OSM-Prüfebene, nicht PNG-kalibriert':'');}renderConnections();}
 function fit(id,notify=false){
  if(masterActive()){const m=doc.composition.master,f=m.regions.find(r=>r.region_id===id)?.frame,p=id?positions.get(id):null,rect=p?{x:p.x,y:p.y,width:f.width*p.scale,height:f.height*p.scale}:m.rect,base=Math.min(viewport.clientWidth/doc.canvas.width,viewport.clientHeight/doc.canvas.height);const next={center_x:(rect.x+rect.width/2)/doc.canvas.width,center_y:(rect.y+rect.height/2)/doc.canvas.height,zoom:clamp(Math.min(viewport.clientWidth/(rect.width+20),viewport.clientHeight/(rect.height+20))/base,1,6)};focusCamera(next,notify);return;}

  const corners=[];for(const[id0,{b}]of regionNodes){const t=positions.get(id0);if(!t.visible||(id&&id!==id0))continue;const bounds=photographic&&!doc.regions.find(r=>r.id===id0)?.placement.layers?.geography?(visualImage(id0)?.rect||b):b;for(const p of[{x:bounds.x,y:bounds.y},{x:bounds.x+bounds.width,y:bounds.y},{x:bounds.x+bounds.width,y:bounds.y+bounds.height},{x:bounds.x,y:bounds.y+bounds.height}])corners.push(toWorld(p,t,b));}
  if(!id&&photographic)for(const v of doc.composition?.elements||[])if(v.visible)for(const p of[{x:0,y:0},{x:v.rect.width,y:0},{x:v.rect.width,y:v.rect.height},{x:0,y:v.rect.height}])corners.push(toWorld(p,{x:v.rect.x,y:v.rect.y,scale:1,rotation:v.rotation}));
  if(!corners.length)return;const xs=corners.map(p=>p.x),ys=corners.map(p=>p.y),x=Math.min(...xs),y=Math.min(...ys),w=Math.max(1,Math.max(...xs)-x),h=Math.max(1,Math.max(...ys)-y),base=Math.min(viewport.clientWidth/doc.canvas.width,viewport.clientHeight/doc.canvas.height);
  const next={center_x:clamp((x+w/2)/doc.canvas.width,0,1),center_y:clamp((y+h/2)/doc.canvas.height,0,1),zoom:clamp(Math.min(viewport.clientWidth/(w+180),viewport.clientHeight/(h+180))/base,1,6)};focusCamera(next,notify);
 }
 // Draft coordinates stay in world units; visual sizes are CSS screen pixels.
 function renderDraft(){
  guides.replaceChildren();if(!draftPoints.length||!frame)return;
  const u=1/frame.scale,polygon=['draw-master-boundary','draw-hotspot','draw-mask'].includes(mode);
  const title=svg('title');title.textContent='Temporäre Zeichnung · nummerierte Punkte zum Verschieben ziehen';guides.append(title);
  const pts=draftPoints.map(p=>p.x+','+p.y).join(' ');
  if(polygon&&draftPoints.length>=3)guides.append(svg('polygon',{points:pts,fill:'#00e5ef','fill-opacity':.22,'data-draft-fill':''}));
  function line(points,preview=false){
   for(const [color,width]of[['#081a2c',7],['#00e5ef',3]]){
    const n=svg('polyline',{points,fill:'none',stroke:color,'stroke-width':width*u,'stroke-linecap':'round','stroke-linejoin':'round'});
    if(preview){n.setAttribute('stroke-dasharray',8*u+' '+6*u);n.dataset.draftPreview='';}guides.append(n);
   }
  }
  if(polygon&&draftPoints.length>=3)line(pts+' '+draftPoints[0].x+','+draftPoints[0].y);else line(pts);
  if(cursorClient&&!gesture?.draftPoint){const q=point(cursorClient),p=draftPoints.at(-1);line(p.x+','+p.y+' '+q.x+','+q.y,true);}
  draftPoints.forEach((p,i)=>{
   const n=svg('circle',{cx:p.x,cy:p.y,r:7*u,fill:'#102b40',stroke:'#fff','stroke-width':2*u,'data-draft-point':i});
   n.style.pointerEvents='all';n.style.cursor='move';guides.append(n);
   const label=svg('text',{x:p.x+12*u,y:p.y-12*u,fill:'#fff',stroke:'#081a2c','stroke-width':3*u,'paint-order':'stroke','font-size':13*u,'font-family':'system-ui, sans-serif','font-weight':700,'data-draft-label':i});label.textContent=String(i+1);guides.append(label);
  });
 }
 function restoreDraftGesture(){if(gesture?.draftPoint){draftPoints[gesture.draftPoint.index]={...gesture.draftPoint.original};renderDraft();}}
 function leave(){cursorClient=null;renderDraft();}
 function down(e){cancelCameraAnimation();
  if(e.button!==0&&e.pointerType!=='touch')return;if(e.target.closest('a'))return;
  if(e.pointerType==='touch'){
   pointers.set(e.pointerId,{x:e.clientX,y:e.clientY});
   if(pointers.size===2){restoreDraftGesture();restoreVisualGesture();if(gesture?.region){positions.set(gesture.region,gesture.placement);applyPositions();}const[a,b]=[...pointers.values()];pinch={distance:Math.max(1,Math.hypot(a.x-b.x,a.y-b.y)),zoom:camera.zoom,anchor:point({clientX:(a.x+b.x)/2,clientY:(a.y+b.y)/2})};gesture=null;suppressClick=true;for(const id of pointers.keys())viewport.setPointerCapture(id);return;}
  }
  const draftNode=e.target.closest('[data-draft-point]');const draftIndex=draftNode?Number(draftNode.dataset.draftPoint):-1;
  const r=e.target.closest('[data-region-id]')?.dataset.regionId,start=point(e),vid=e.target.closest('[data-visual-id]')?.dataset.visualId,v=doc.composition?.elements.find(v=>v.id===vid);gesture={id:e.pointerId,clientX:e.clientX,clientY:e.clientY,start,draftPoint:mode.startsWith('draw')&&draftIndex>=0?{index:draftIndex,original:{...draftPoints[draftIndex]}}:null,camera:{...camera},region:mode==='move'&&options.editor?r:null,visual:mode==='move'&&options.editor&&v?{id:vid,x:v.rect.x,y:v.rect.y}:null,placement:r?{...positions.get(r)}:null,moved:false};
 }
 function move(e){
  if(mode.startsWith('draw')){cursorClient={clientX:e.clientX,clientY:e.clientY};if(!gesture)renderDraft();}
  if(e.pointerType==='touch'&&pointers.has(e.pointerId))pointers.set(e.pointerId,{x:e.clientX,y:e.clientY});
  if(pinch&&pointers.size===2){const[a,b]=[...pointers.values()],rect=viewport.getBoundingClientRect(),z=clamp(pinch.zoom*Math.hypot(a.x-b.x,a.y-b.y)/pinch.distance,1,6),scale=Math.min(viewport.clientWidth/doc.canvas.width,viewport.clientHeight/doc.canvas.height)*z;camera={zoom:z,center_x:clamp((pinch.anchor.x-((a.x+b.x)/2-rect.left-viewport.clientWidth/2)/scale)/doc.canvas.width,0,1),center_y:clamp((pinch.anchor.y-((a.y+b.y)/2-rect.top-viewport.clientHeight/2)/scale)/doc.canvas.height,0,1)};applyCamera();return;}
  if(!gesture||gesture.id!==e.pointerId)return;const g=gesture,dx=e.clientX-g.clientX,dy=e.clientY-g.clientY;if(Math.hypot(dx,dy)>5)g.moved=true;if(!g.moved)return;
  if(!viewport.hasPointerCapture(e.pointerId))viewport.setPointerCapture(e.pointerId);
  if(g.draftPoint){const p=point(e);draftPoints[g.draftPoint.index]={x:clamp(p.x,0,doc.canvas.width),y:clamp(p.y,0,doc.canvas.height)};renderDraft();}
  else if(g.visual){const n=regionsLayer.querySelector('[data-visual-id="'+g.visual.id+'"]');n.style.left=clamp(g.visual.x+dx/frame.scale,0,doc.canvas.width)+'px';n.style.top=clamp(g.visual.y+dy/frame.scale,0,doc.canvas.height)+'px';}
  else if(g.region){const bounds=masterActive()?{x:doc.composition.master.rect.x,y:doc.composition.master.rect.y,maxX:doc.composition.master.rect.x+doc.composition.master.rect.width-regionNodes.get(g.region).b.width*g.placement.scale,maxY:doc.composition.master.rect.y+doc.composition.master.rect.height-regionNodes.get(g.region).b.height*g.placement.scale}:{x:0,y:0,maxX:doc.canvas.width,maxY:doc.canvas.height};const t={...g.placement,configured:true,x:clamp(g.placement.x+dx/frame.scale,bounds.x,bounds.maxX),y:clamp(g.placement.y+dy/frame.scale,bounds.y,bounds.maxY)};delete t.staged;positions.set(g.region,t);applyPositions();}
  else if(!mode.startsWith('draw')){camera={...g.camera,center_x:clamp(g.camera.center_x-dx/frame.scale/doc.canvas.width,0,1),center_y:clamp(g.camera.center_y-dy/frame.scale/doc.canvas.height,0,1)};applyCamera();}
 }
 function up(e){
  pointers.delete(e.pointerId);if(pinch){pinch=null;gesture=null;options.onCamera?.({...camera});setTimeout(()=>{suppressClick=false;},0);return;}
  if(!gesture||gesture.id!==e.pointerId)return;const g=gesture;gesture=null;suppressClick=g.moved;if(g.moved){if(g.draftPoint){renderDraft();options.onDrawPoint?.(draftPoints.length);}else if(g.visual){const n=regionsLayer.querySelector('[data-visual-id="'+g.visual.id+'"]');options.onVisualPlacement?.(g.visual.id,{x:parseFloat(n.style.left),y:parseFloat(n.style.top)});}else if(g.region)options.onPlacement?.(g.region,{...positions.get(g.region)});else if(!mode.startsWith('draw'))options.onCamera?.({...camera});}
  else if(mode.startsWith('draw')&&!g.draftPoint){const p=point(e);if(p.x>=0&&p.y>=0&&p.x<=doc.canvas.width&&p.y<=doc.canvas.height){draftPoints.push(p);renderDraft();options.onDrawPoint?.(draftPoints.length);}}
  setTimeout(()=>{suppressClick=false;},0);
 }
 function wheel(e){cancelCameraAnimation();e.preventDefault();const p=point(e),rect=viewport.getBoundingClientRect(),z=clamp(camera.zoom*Math.exp(-e.deltaY*.0015),1,6),base=Math.min(viewport.clientWidth/doc.canvas.width,viewport.clientHeight/doc.canvas.height),scale=base*z;camera={zoom:z,center_x:clamp((p.x-(e.clientX-rect.left-viewport.clientWidth/2)/scale)/doc.canvas.width,0,1),center_y:clamp((p.y-(e.clientY-rect.top-viewport.clientHeight/2)/scale)/doc.canvas.height,0,1)};applyCamera(true);}
 function restoreVisualGesture(){if(gesture?.visual){const n=regionsLayer.querySelector('[data-visual-id="'+gesture.visual.id+'"]');if(n){n.style.left=gesture.visual.x+'px';n.style.top=gesture.visual.y+'px';}}}
 function abortGesture(){restoreDraftGesture();restoreVisualGesture();if(gesture?.region&&gesture.placement&&regionNodes.has(gesture.region)){positions.set(gesture.region,gesture.placement);applyPositions();}const ids=new Set([...pointers.keys(),...(gesture?[gesture.id]:[])]);for(const id of ids)if(viewport.hasPointerCapture(id))viewport.releasePointerCapture(id);gesture=null;pinch=null;pointers.clear();suppressClick=false;}
 function cancel(){abortGesture();}

 viewport.addEventListener('pointerleave',leave);viewport.addEventListener('pointerdown',down);viewport.addEventListener('pointermove',move);viewport.addEventListener('pointerup',up);viewport.addEventListener('pointercancel',cancel);viewport.addEventListener('wheel',wheel,{passive:false});
 const resize=new ResizeObserver(()=>{if(!destroyed&&viewport.clientWidth>0&&viewport.clientHeight>0)applyCamera();});resize.observe(viewport);
 const api={
  select(id){selected=id;applyPositions();},fit,zoom(factor){cancelCameraAnimation();camera.zoom=clamp(camera.zoom*factor,1,6);applyCamera(true);},
  setMode(next){abortGesture();const allowed=['pan','move','draw-road','draw-footpath','draw-mask','draw-hotspot','draw-master-boundary'];mode=options.editor&&allowed.includes(next)?next:'pan';if((masterActive()&&['draw-road','draw-footpath','draw-mask'].includes(mode))||(!masterActive()&&mode==='draw-master-boundary'))mode='pan';viewport.dataset.mode=mode;draftPoints=[];cursorClient=null;renderDraft();return mode;},
  setPlacement(id,p){positions.set(id,{...p});applyPositions();},position(id){return {...positions.get(id)};},
  toWorld:(id,p)=>toWorld(p,positions.get(id),frameFor(id)),toLocal:(id,p)=>toLocal(p,positions.get(id),frameFor(id)),
  drawing(){return draftPoints.map(p=>({...p}));},undoPoint(){draftPoints.pop();renderDraft();},
  setLayers(id,layers){doc.regions.find(r=>r.id===id).placement.layers={...layers};renderRegions();},
  update(document){cancelCameraAnimation();doc=document;positions=layout(doc,payload.regions);fakeScene.canvas=doc.canvas;for(const layer of[links,guides])layer.setAttribute('viewBox',`0 0 ${doc.canvas.width} ${doc.canvas.height}`);if(masterActive()||layerSignature!==JSON.stringify([doc.regions.map(r=>r.placement.layers||{}),doc.composition]))renderRegions();else applyPositions();applyCamera();},
  livingUpdate(){if(living){const data=ClubGroundWorldLiving.derive({...payload,document:doc});living.update(data.settings,data);}},recognitionUpdate(){recognition?.update(doc);},recognitionSelect(id){recognition?.select(id);},
  getCamera:()=>({...camera}),
  destroy(){cancelCameraAnimation();abortGesture();living?.destroy();recognition?.destroy();draftPoints=[];destroyed=true;visual?.destroy();sourceApis.forEach(a=>a.destroy());resize.disconnect();viewport.removeEventListener('pointerleave',leave);viewport.removeEventListener('pointerdown',down);viewport.removeEventListener('pointermove',move);viewport.removeEventListener('pointerup',up);viewport.removeEventListener('pointercancel',cancel);viewport.removeEventListener('wheel',wheel);viewport._worldRenderer=null;}
 };viewport._worldRenderer=api;renderRegions();applyCamera();if(window.ClubGroundWorldRecognition&&masterActive())recognition=window.ClubGroundWorldRecognition.overlay(viewport,doc,options,p=>({x:frame.x+p.x*frame.scale,y:frame.y+p.y*frame.scale}),point);if(window.ClubGroundWorldLiving&&masterActive())living=window.ClubGroundWorldLiving.mount(viewport,window.ClubGroundWorldLiving.derive(payload),p=>({x:frame.x+(doc.composition.master.rect.x+p.x*doc.composition.master.rect.width)*frame.scale,y:frame.y+(doc.composition.master.rect.y+p.y*doc.composition.master.rect.height)*frame.scale}),{timezone:payload.regions[0]?.meta?.timezone,onStatus:options.onLivingStatus,construction:payload.economy?.construction,now:payload.economy?.now});if(doc.regions.some(r=>!r.placement.configured))fit();return api;
}
window.ClubGroundWorldRenderer=Object.freeze({mount,toWorld,toLocal,layout});
})();
