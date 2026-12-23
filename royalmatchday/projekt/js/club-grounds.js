(function(){'use strict';const root=document.getElementById('clubGround');if(!root)return;const card=root.querySelector('.cg-map-card'),viewport=root.querySelector('.cg-viewport'),world=root.querySelector('.cg-world');let published=null,sceneRenderer=null;const payload=document.getElementById('cgPublishedScene');if(payload&&!document.getElementById('cgMasterWorldData')){published=JSON.parse(payload.textContent);sceneRenderer=window.ClubGroundRenderer.mount(root.querySelector('.cg-published-world'),published.scene,id=>'club-ground-asset.php?id='+id,{...published.runtime,buildings:published.buildings,spatialHost:viewport,startSpatial:true,onGroundObject:describeObject});}root.classList.toggle('cg-artwork',!!published?.scene.artwork_map?.enabled);root.classList.toggle('cg-artwork-no-effects',!!published?.scene.artwork_map?.enabled&&!published.scene.artwork_map.layers.effects);const cameraActive=!!published?.scene.camera?.enabled;if(cameraActive){viewport.classList.add('cg-camera-active');viewport.style.setProperty('--cg-camera-aspect',published.scene.camera.aspect||16/9);}let selected=null;const pins=[...root.querySelectorAll('[data-slot]')];function select(key,pan){selected=key;pins.forEach(p=>p.setAttribute('aria-pressed',String(p.dataset.slot===key)));root.querySelectorAll('[data-detail]').forEach(d=>d.hidden=d.dataset.detail!==key);const selectBox=root.querySelector('[data-building-select]');if(selectBox)selectBox.value=key;if(pan&&world){const pin=pins.find(p=>p.dataset.slot===key);if(pin){x=viewport.clientWidth/2-parseFloat(pin.style.left)/100*w*scale;y=viewport.clientHeight/2-parseFloat(pin.style.top)/100*h*scale;paint();}}}pins.forEach(p=>p.addEventListener('click',()=>{if(!suppressClick)select(p.dataset.slot,false);}));let x=0,y=0,scale=1,w=0,h=0,suppressClick=false;let resizeObserver,regionRole="",flatBase=1;
function describeObject(object){if(suppressClick)return;
 const info=root.querySelector('[data-ground-object]');
 if(!info)return;
 const facility=Object.values(published.scene.generator?.facilities||{}).find(item=>item.object_id===object.id);
 const slot=published.scene.slots.find(item=>item.id===object.slot_id);
 const key=facility?.slot_key||(slot?(slot.slot_key||'custom_'+slot.id):null);
 if(key)select(key,false);
 else root.querySelectorAll('[data-detail]').forEach(detail=>detail.hidden=true);
 if(object.hotspot){const h=object.hotspot;if(h.slot_key&&pins.some(p=>p.dataset.slot===h.slot_key))select(h.slot_key,false);info.textContent=h.name+(h.info?' · '+h.info:'');info.hidden=false;const dialog=root.querySelector('[data-ground-info-dialog]');if(dialog){root.querySelector('[data-ground-info-title]').textContent=h.name;root.querySelector('[data-ground-info-body]').textContent=[h.info,published.scene.meta.name?'Standort: '+published.scene.meta.name:'',published.scene.meta.city?'Ort: '+published.scene.meta.city:'',published.scene.meta.timezone?'Zeitzone: '+published.scene.meta.timezone:''].filter(Boolean).join('\n');if(!dialog.open)dialog.showModal();}return;}const tags=object.geo?.tags||{},functions={stadium:'Stadion',pitch:'Spielfeld',sports_centre:'Sportanlage',office:'Bürogebäude',commercial:'Gewerbegebäude',residential:'Wohngebäude',school:'Schulgebäude',industrial:'Industriegebäude'};
 const use=facility?({STADIUM:'Stadion',TRAINING_CENTER:'Trainingszentrum',YOUTH_CENTER:'Nachwuchszentrum'})[facility.slot_key]:
  functions[tags.leisure]||functions[tags.building]||'Gebäude';
 info.textContent=(tags.name||object.name)+' · '+use+' · '+(object.original_architecture?'geprüfte Originalgrafik':'schematische OSM-Darstellung');
 info.hidden=false;
}
function groundRegions(){
 const controls=root.querySelector('[data-ground-regions]');
 if(!controls||!sceneRenderer)return;
 const scene=published.scene;
 if(scene.artwork_map?.enabled)return;const sources=(scene.generator?.sources||[]).filter(source=>scene.objects.some(o=>o.geo&&o.id.startsWith('auto_'+source.role+'_')));
 if(sources.length<2)return;
 for(const source of [{role:'',name:'Gesamtansicht'},...sources]){
  const b=document.createElement('button');
  b.type='button';b.className='cg-button';b.dataset.region=source.role;b.textContent=source.name;
  b.setAttribute('aria-pressed',String(!source.role));
  b.addEventListener('click',()=>{
   for(const other of controls.querySelectorAll('button'))other.setAttribute('aria-pressed',String(other===b));
   regionRole=source.role;sceneRenderer.focusRegion?.(source.role);resetFlat();
   const info=root.querySelector('[data-ground-object]');if(info)info.hidden=true;
  });
  controls.append(b);
 }
 controls.hidden=false;
}
groundRegions();
let resetFlat=()=>{};
if(viewport&&world){const chooser=document.createElement('select');chooser.dataset.buildingSelect='';chooser.setAttribute('aria-label','Gebäude auswählen');pins.forEach(p=>{const o=document.createElement('option');o.value=p.dataset.slot;o.textContent=p.querySelector('b').textContent;chooser.append(o);});const label=document.createElement('label');label.className='cg-building-chooser';label.append(chooser);card.append(label);chooser.addEventListener('change',()=>select(chooser.value,true));
const clamp=(n,min,max)=>Math.max(min,Math.min(max,n));window.addEventListener('pagehide',()=>{clearInterval(clockTimer);resizeObserver?.disconnect();});
function reset(){
 if(!published?.scene.artwork_map?.enabled&&published?.scene.geo&&(regionRole||!cameraActive)){
  const scene=ClubGroundRenderer.geographicScene(published.scene);
  const objects=scene.objects.filter(o=>o.geo?.shapes?.length&&(!regionRole||o.id.startsWith('auto_'+regionRole+'_')));
  const bounds=[Infinity,Infinity,-Infinity,-Infinity];
  for(const o of objects)for(const ring of ClubGround3D.footprint(o))for(const p of ring){
   bounds[0]=Math.min(bounds[0],p.x);bounds[1]=Math.min(bounds[1],p.y);
   bounds[2]=Math.max(bounds[2],p.x);bounds[3]=Math.max(bounds[3],p.y);
  }
  if(objects.length){
   w=scene.canvas.width;h=scene.canvas.height;
   flatBase=Math.min(viewport.clientWidth*.92/Math.max(1,bounds[2]-bounds[0]),viewport.clientHeight*.9/Math.max(1,bounds[3]-bounds[1]));
   scale=flatBase;x=viewport.clientWidth/2-(bounds[0]+bounds[2])*scale/2;y=viewport.clientHeight/2-(bounds[1]+bounds[3])*scale/2;
   world.style.width=w+'px';world.style.height=h+'px';paint();return;
  }
 }
 if(published?.scene.artwork_map?.enabled){if(cameraActive){const p=ClubGroundCamera.layout(published.scene,viewport.clientWidth,viewport.clientHeight);w=p.w;h=p.h;flatBase=p.base;scale=p.scale;x=p.x;y=p.y;world.style.width=w+'px';world.style.height=h+'px';paint();return;}w=published.scene.canvas.width;h=published.scene.canvas.height;flatBase=Math.min(viewport.clientWidth/w,viewport.clientHeight/h);scale=flatBase;x=(viewport.clientWidth-w*scale)/2;y=(viewport.clientHeight-h*scale)/2;world.style.width=w+'px';world.style.height=h+'px';paint();return;}if(cameraActive){const p=ClubGroundCamera.layout(published.scene,viewport.clientWidth,viewport.clientHeight);w=p.w;h=p.h;scale=p.scale;x=p.x;y=p.y;world.style.width=w+'px';world.style.height=h+'px';paint();return;}w=Math.max(1100,viewport.clientWidth);h=Math.max(viewport.clientHeight,w/(published?published.scene.canvas.width/published.scene.canvas.height:2.5));world.style.width=w+'px';world.style.height=h+'px';scale=1;x=(viewport.clientWidth-w)/2;y=(viewport.clientHeight-h)/2;paint();}
resetFlat=reset;
function zoom(value,cx=viewport.clientWidth/2,cy=viewport.clientHeight/2){const base=published?.scene.artwork_map?.enabled?flatBase:published?.scene.geo&&(regionRole||!cameraActive)?flatBase:cameraActive?Math.max(viewport.clientWidth/w,viewport.clientHeight/h):1,next=clamp(value,base,Math.max(3.5,base*6)),ratio=next/scale;x=cx-(cx-x)*ratio;y=cy-(cy-y)*ratio;scale=next;paint();}
// Pointer positions are used only to move the camera. Building coordinates are never edited or submitted.
const pointers=new Map();let last=null,pinchDistance=0,pinchStart=1,moved=false;viewport.addEventListener('pointerdown',e=>{if(e.target.closest('button'))return;pointers.set(e.pointerId,{x:e.clientX,y:e.clientY});if(!e.target.closest('[data-hotspot]'))viewport.setPointerCapture(e.pointerId);last={x:e.clientX,y:e.clientY};moved=false;viewport.classList.add('is-dragging');if(pointers.size===2){const a=[...pointers.values()];pinchDistance=Math.hypot(a[0].x-a[1].x,a[0].y-a[1].y);pinchStart=scale;}});
viewport.addEventListener('pointermove',e=>{if(!pointers.has(e.pointerId))return;pointers.set(e.pointerId,{x:e.clientX,y:e.clientY});if(!viewport.hasPointerCapture(e.pointerId)&&last&&Math.hypot(e.clientX-last.x,e.clientY-last.y)>2)viewport.setPointerCapture(e.pointerId);if(pointers.size===2){const a=[...pointers.values()],r=viewport.getBoundingClientRect();if(pinchDistance>0)zoom(pinchStart*Math.hypot(a[0].x-a[1].x,a[0].y-a[1].y)/pinchDistance,(a[0].x+a[1].x)/2-r.left,(a[0].y+a[1].y)/2-r.top);moved=true;}else if(last){const dx=e.clientX-last.x,dy=e.clientY-last.y;if(Math.abs(dx)+Math.abs(dy)>2)moved=true;x+=dx;y+=dy;paint();}last={x:e.clientX,y:e.clientY};});
function end(e){pointers.delete(e.pointerId);last=pointers.size?[...pointers.values()][0]:null;pinchDistance=0;viewport.classList.remove('is-dragging');suppressClick=moved;setTimeout(()=>suppressClick=false,0);}viewport.addEventListener('pointerup',end);viewport.addEventListener('pointercancel',end);
viewport.addEventListener('wheel',e=>{if(!e.ctrlKey&&!e.metaKey)return;e.preventDefault();const r=viewport.getBoundingClientRect();zoom(scale*(e.deltaY<0?1.15:1/1.15),e.clientX-r.left,e.clientY-r.top);},{passive:false});viewport.addEventListener('keydown',e=>{if(e.target!==viewport)return;let handled=true;if(e.key==='+'||e.key==='=')zoom(scale*1.2);else if(e.key==='-')zoom(scale/1.2);else if(e.key==='ArrowLeft')x+=50;else if(e.key==='ArrowRight')x-=50;else if(e.key==='ArrowUp')y+=50;else if(e.key==='ArrowDown')y-=50;else if(e.key==='Home')reset();else handled=false;if(handled){e.preventDefault();paint();}});
root.querySelectorAll('[data-map]').forEach(button=>button.addEventListener('click',()=>{const action=button.dataset.map;if(action==='in'){if(sceneRenderer?.zoomSpatial)sceneRenderer.zoomSpatial(1.25);else zoom(scale*1.25);}if(action==='out'){if(sceneRenderer?.zoomSpatial)sceneRenderer.zoomSpatial(.8);else zoom(scale/1.25);}if(action==='reset'){sceneRenderer?.focusRegion?.(root.querySelector('[data-ground-regions] [aria-pressed=true]')?.dataset.region||'');reset();}if(action==='fullscreen'){if(document.fullscreenElement)document.exitFullscreen?.();else card.requestFullscreen?.().catch(()=>{});}}));
resizeObserver=new ResizeObserver(reset);resizeObserver.observe(viewport);reset();select(pins.find(p=>p.dataset.slot==='STADIUM')?.dataset.slot||pins[0]?.dataset.slot,false);
root.querySelector('select[data-light]').addEventListener('change',e=>{card.dataset.light=e.target.value;sceneRenderer?.update({light:e.target.value==='original'?published.runtime.light:e.target.value});});root.querySelector('select[data-weather]').addEventListener('change',e=>{card.dataset.weather=e.target.value;sceneRenderer?.update({weather:e.target.value});});const matchday=root.querySelector('input[data-matchday]');if(matchday){matchday.checked=!!published.runtime.matchday;matchday.addEventListener('change',()=>{card.dataset.matchday=String(matchday.checked);sceneRenderer?.update({matchday:matchday.checked});});}const pause=root.querySelector('[data-animation-pause]'),intensity=root.querySelector('[data-activity-intensity]');if(pause)pause.addEventListener('change',()=>sceneRenderer?.update({paused:pause.checked}));if(intensity){intensity.value=published.scene.artwork_map?.matchday_intensity??1;intensity.addEventListener('input',()=>sceneRenderer?.update({intensity:Number(intensity.value)}));}const motion=root.querySelector('[data-motion]');motion.checked=!matchMedia('(prefers-reduced-motion:reduce)').matches;card.classList.toggle('no-motion',!motion.checked);motion.addEventListener('change',()=>{card.classList.toggle('no-motion',!motion.checked);sceneRenderer?.update({motion:motion.checked});});document.addEventListener('visibilitychange',()=>card.classList.toggle('cg-paused',document.hidden));const visibility=new IntersectionObserver(entries=>card.classList.toggle('cg-paused',!entries[0].isIntersecting));visibility.observe(card);
}
function paint(){if(!world)return;const minX=Math.min(0,viewport.clientWidth-w*scale),minY=Math.min(0,viewport.clientHeight-h*scale);x=Math.max(minX,Math.min(Math.max(0,(viewport.clientWidth-w*scale)/2),x));y=Math.max(minY,Math.min(Math.max(0,(viewport.clientHeight-h*scale)/2),y));world.style.transform=`translate(${x}px,${y}px) scale(${scale})`;}
root.querySelectorAll('[data-confirm]').forEach(a=>a.addEventListener('click',e=>{if(!window.confirm(a.dataset.confirm))e.preventDefault();}));const clock=root.querySelector('[data-local-clock]'),started=Date.now(),serverNow=Number(root.dataset.now)*1000;function tick(){if(document.hidden||!clock)return;try{clock.textContent=new Intl.DateTimeFormat('de-DE',{timeZone:root.dataset.timezone,hour:'2-digit',minute:'2-digit'}).format(new Date(serverNow+Date.now()-started))+' Uhr';}catch(e){}}const clockTimer=setInterval(tick,30000);tick();})();
