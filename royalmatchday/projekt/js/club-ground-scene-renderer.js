(function(){'use strict';const NS='http://www.w3.org/2000/svg';
function isOriginal(object){
 if(object.original_architecture!==undefined)return object.original_architecture===true;
 const a=object.architecture;
 return !!(object.asset_id&&a?.tracked&&a.admin_confirmed&&a.checks?.placement==='match'&&a.reference_ids?.length&&!a.uncertainty_note&&
  Object.values(a.checks).every(check=>check==='match'||check==='not_applicable')&&
  a.comparison?.confirmed&&Number(a.comparison.asset_id)===Number(object.asset_id));
}
function geographicScene(scene,options={}){if(scene.artwork_map?.enabled)return scene;
 const isBackdrop=o=>o.id==='photo_site_background'||(o.kind==='image'&&!o.geo&&o.layer==='background');
 const photo=scene.objects.some(isBackdrop);
 if(!scene.geo&&!scene.objects.some(o=>o.geo)&&!scene.objects.some(o=>o.id==='photo_site_background'))return scene;
 return {...scene,
  layers:scene.layers.map(layer=>photo&&['terrain','environment','buildings'].includes(layer.id)?{...layer,visible:true}:layer),
  objects:scene.objects.filter(o=>!isBackdrop(o)).map(o=>{
   if(o.geo?.category!=='building')return o;
   const original=isOriginal(o);
   return {...o,original_architecture:original,asset_id:(original||((options.editor===true||options.adminPreview===true)&&o.architecture?.report_source==='provider'&&o.architecture?.tracked))?o.asset_id:0,appearance:{},variants:[]};
  })
 };
}
function mount(root,scene,assetUrl,options={}){if(scene.artwork_map?.enabled)return window.ClubGroundArtwork.mount(root,scene,assetUrl,options);scene=geographicScene(scene,options);root._groundRenderer?.destroy();root.replaceChildren();root.classList.add('ground-scene');if(getComputedStyle(root).position==='static')root.style.position='relative';root.style.isolation='isolate';const w=scene.canvas.width,h=scene.canvas.height,layers=new Map(),nodes=[],actors=[];let frame=0,visible=true,destroyed=false;const state={light:'day',season:'neutral',weather:'clear',matchday:false,motion:!matchMedia('(prefers-reduced-motion:reduce)').matches,...options};
const img=(id)=>{const i=new Image();i.src=assetUrl(id);i.alt='';i.draggable=false;i.style.cssText='width:100%;height:100%;object-fit:contain;pointer-events:none;';return i;};
[...scene.layers].sort((a,b)=>a.z-b.z).forEach(layer=>{const div=document.createElement('div');div.className='ground-layer';div.dataset.layer=layer.id;div.style.cssText=`position:absolute;inset:0;z-index:${layer.z+1000};pointer-events:none;display:${layer.visible?'block':'none'}`;root.append(div);layers.set(layer.id,div);});const slotById=new Map(scene.slots.map(s=>[s.id,s]));
scene.objects.forEach(o=>{const parent=layers.get(o.layer);if(!parent)return;let node=document.createElement('div');node.className='ground-object';node.dataset.entity='object';node.dataset.id=o.id;node.title=o.name;node.style.cssText=`position:absolute;left:${o.x/w*100}%;top:${o.y/h*100}%;width:${o.width/w*100}%;height:${o.height/h*100}%;transform:translate(${-o.anchor_x*100}% ,${-o.anchor_y*100}%) rotate(${o.rotation}deg);transform-origin:${o.anchor_x*100}% ${o.anchor_y*100}%;opacity:${o.opacity};pointer-events:${state.editor?'auto':'none'};`;
if(o.geo?.shapes?.length){
const flat=o.geo.shapes.flat(),xs=flat.map(p=>p.x),ys=flat.map(p=>p.y),minX=Math.min(...xs),minY=Math.min(...ys),gw=Math.max(1,Math.max(...xs)-minX),gh=Math.max(1,Math.max(...ys)-minY);
const svg=document.createElementNS(NS,'svg');svg.setAttribute('viewBox',`${minX} ${minY} ${gw} ${gh}`);svg.setAttribute('preserveAspectRatio','none');svg.style.cssText='position:absolute;inset:0;width:100%;height:100%;pointer-events:none;overflow:visible';
const category=o.geo.category||'',isBuilding=category==='building',isPitch=category==='pitch'||category==='sports_pitch',isWater=category==='water';
// Ground presentation layer: these are procedural details, not claims of original architecture.
const makeSvg=(tag,attributes)=>{const el=document.createElementNS(NS,tag);Object.entries(attributes).forEach(([key,value])=>el.setAttribute(key,String(value)));return el;};
const pitchPaint=(shape)=>{
 const x=shape.map(p=>p.x),y=shape.map(p=>p.y),left=Math.min(...x),top=Math.min(...y),pw=Math.max(...x)-left,ph=Math.max(...y)-top;
 // Mark only sufficiently large, roughly rectangular sports pitches; avoid painting odd polygons.
 if(pw<12||ph<12||shape.length<4||shape.length>12)return;
 const ratio=Math.max(pw,ph)/Math.max(1,Math.min(pw,ph));if(ratio<1.25||ratio>2.7)return;
 const horizontal=pw>ph,cx=left+pw/2,cy=top+ph/2;
 const group=makeSvg('g',{'fill':'none','stroke':'#f7fff2','stroke-width':Math.max(.35,Math.min(pw,ph)*.014),'opacity':'.88'});
 const inset=Math.min(pw,ph)*.07;
 group.append(makeSvg('rect',{x:left+inset,y:top+inset,width:pw-2*inset,height:ph-2*inset}));
 if(horizontal){
  group.append(makeSvg('line',{x1:cx,y1:top+inset,x2:cx,y2:top+ph-inset}));
  for(const side of [0,1]){const edge=side?left+pw-inset:left+inset;group.append(makeSvg('rect',{x:side?edge-pw*.16:edge,y:cy-ph*.22,width:pw*.16,height:ph*.44}));}
 }else{
  group.append(makeSvg('line',{x1:left+inset,y1:cy,x2:left+pw-inset,y2:cy}));
  for(const side of [0,1]){const edge=side?top+ph-inset:top+inset;group.append(makeSvg('rect',{x:cx-pw*.22,y:side?edge-ph*.16:edge,width:pw*.44,height:ph*.16}));}
 }
 group.append(makeSvg('circle',{cx,cy,r:Math.min(pw,ph)*.11}));
 // Keep all painted markings inside the actual footprint, even for skewed OSM polygons.
 const clipId='ground-pitch-'+Math.random().toString(36).slice(2);
 const defs=makeSvg('defs',{}),clip=makeSvg('clipPath',{id:clipId});
 clip.append(makeSvg('polygon',{points:shape.map(p=>p.x+','+p.y).join(' ')}));defs.append(clip);
 group.setAttribute('clip-path',`url(#${clipId})`);svg.append(defs,group);
};
const boundsWidth=Math.max(1,gw),boundsHeight=Math.max(1,gh);const roofDepth=Math.max(1.2,Math.min(5.5,Math.min(boundsWidth,boundsHeight)*0.075));
for(const [i,shape] of o.geo.shapes.entries()){
 const path=document.createElementNS(NS,'path'),rings=[shape,...(i===0?o.geo.screen_holes||[]:[])];
 path.setAttribute('d',rings.map(r=>'M'+r.map(p=>p.x+','+p.y).join(' L')+' Z').join(' '));
 path.setAttribute('fill',o.color||'#c6d4d0');path.setAttribute('fill-rule','evenodd');
 if(isBuilding&&!o.asset_id){
  // Schematic 2.5D extrusion of the OSM footprint; height and roof are NOT real-world architecture.
  const outline=path.getAttribute('d');
  const wall=document.createElementNS(NS,'path');wall.setAttribute('d',outline);wall.setAttribute('fill','#8b96a6');wall.setAttribute('fill-rule','evenodd');
  wall.setAttribute('transform',`translate(${roofDepth*.65} ${roofDepth})`);
  wall.setAttribute('stroke','#657184');wall.setAttribute('stroke-width','.6');wall.style.pointerEvents='none';svg.append(wall);
  path.setAttribute('fill','#b7bdc5');path.setAttribute('stroke','#f1f3f5');path.setAttribute('stroke-width','.85');
  path.style.filter='drop-shadow(1px 1px 1px rgba(17,34,55,.24))';
  node.title=(o.name||'Gebäude')+' – schematische 2,5D-Darstellung; Originalarchitektur fehlt';
 }else if(isPitch){path.setAttribute('stroke','#e8f4e8');path.setAttribute('stroke-width','1.5');}
 else if(isWater){path.setAttribute('stroke','#6caec7');path.setAttribute('stroke-width','.8');}
 path.style.pointerEvents=state.editor?'visiblePainted':'none';svg.append(path);if(isPitch&&!o.asset_id)pitchPaint(shape);
}
node.style.pointerEvents='none';node.append(svg);
}else if(o.points?.length){const svg=document.createElementNS(NS,'svg');svg.setAttribute('viewBox',`0 0 ${w} ${h}`);svg.setAttribute('preserveAspectRatio','none');svg.style.cssText='position:absolute;inset:0;width:100%;height:100%;';const polygon=document.createElementNS(NS,'polygon');polygon.setAttribute('points',o.points.map(p=>`${p.x},${p.y}`).join(' '));polygon.setAttribute('fill',o.color);svg.style.pointerEvents='none';polygon.style.pointerEvents=state.editor?'visiblePainted':'none';node.style.pointerEvents='none';svg.append(polygon);node.replaceChildren(svg);node.style.left='0';node.style.top='0';node.style.width='100%';node.style.height='100%';node.style.transform='none';}else if(!o.asset_id){node.style.background=o.color;if(o.kind==='vegetation')node.style.borderRadius='45%';}parent.append(node);if((state.editor||state.adminPreview)&&o.asset_id&&!isOriginal(o))node.title=(o.name||'Gebäude')+' – generierte Grafik; Originaltreue ungeprüft';nodes.push({node,o,fallback:[...node.childNodes].map(n=>n.cloneNode(true))});});
const overlay=document.createElement('div');overlay.className='ground-overlay';overlay.style.cssText='position:absolute;inset:0;z-index:3000;pointer-events:none';root.append(overlay);scene.slots.forEach(s=>{const div=document.createElement('div');div.className='ground-slot';div.dataset.entity='slot';div.dataset.id=s.id;div.title=s.name;div.style.cssText=`position:absolute;left:${s.x/w*100}%;top:${s.y/h*100}%;width:${s.width/w*100}%;height:${s.height/h*100}%;border:2px dashed ${s.released?'#159a59':'#d98221'};background:${s.released?'#159a5922':'#d9822122'};transform:rotate(${s.rotation}deg);pointer-events:${state.editor?'auto':'none'};`;const name=document.createElement('span');name.textContent=s.name;name.style.cssText='font:11px Arial;background:#fff;color:#172b4d;padding:2px 4px;position:absolute;top:0;left:0;white-space:nowrap;';div.append(name);overlay.append(div);if(state.editor){const e=document.createElement('div');e.className='ground-expansion';e.dataset.forSlot=s.id;e.style.cssText=`position:absolute;left:${s.expansion.x/w*100}%;top:${s.expansion.y/h*100}%;width:${s.expansion.width/w*100}%;height:${s.expansion.height/h*100}%;border:1px dotted #7650b8;pointer-events:none;`;overlay.append(e);}});
const routeLayer=document.createElement('div');routeLayer.style.cssText='position:absolute;inset:0;z-index:2500;pointer-events:none';root.append(routeLayer);scene.routes.forEach(r=>{if(state.editor){const svg=document.createElementNS(NS,'svg');svg.dataset.entity='route';svg.dataset.id=r.id;svg.setAttribute('viewBox',`0 0 ${w} ${h}`);svg.setAttribute('preserveAspectRatio','none');svg.style.cssText='position:absolute;inset:0;width:100%;height:100%;pointer-events:none';const line=document.createElementNS(NS,'polyline');line.setAttribute('points',r.points.map(p=>`${p.x},${p.y}`).join(' '));line.setAttribute('fill','none');line.setAttribute('stroke','#2869d8');line.setAttribute('stroke-width','4');line.style.pointerEvents='stroke';svg.append(line);routeLayer.append(svg);}
const actor=document.createElement('div');actor.className='ground-actor';actor.style.cssText=`position:absolute;width:${r.type==='vehicle'?18:7}px;height:${r.type==='vehicle'?9:7}px;border-radius:3px;background:${r.type==='vehicle'?'#c8102e':'#172b4d'};transform:translate(-50%,-50%);`;if(r.asset_id){actor.style.width='28px';actor.style.height='28px';actor.style.background='transparent';actor.append(img(r.asset_id));}routeLayer.append(actor);const lengths=[];let total=0;for(let i=1;i<r.points.length;i++){total+=Math.hypot(r.points[i].x-r.points[i-1].x,r.points[i].y-r.points[i-1].y);lengths.push(total);}actors.push({actor,r,lengths,total});});
const hasActors=()=>actors.some(a=>!a.actor.hidden);function update(next={}){Object.assign(state,next);root.dataset.light=state.light;root.dataset.weather=state.weather;root.dataset.season=state.season;overlay.style.display=state.showSlots?'block':'none';nodes.forEach(({node,o,fallback})=>{const show=o.visible&&(o.condition==='always'||o.condition===state.light||o.condition===state.season||o.condition===state.weather);node.style.display=show?'block':'none';let id=o.appearance?.[state.light]||o.appearance?.[state.season]||o.asset_id;const slot=slotById.get(o.slot_id),b=slot?(state.buildings?.[slot.id]??state.buildings?.[slot.slot_key]):null;const level=state.levelOverride??b?.level??0;const phase=state.phaseOverride??(b?.under_construction?(b.progress<25?'site':b.progress<65?'shell':'finishing'):(b?'built':'empty'));const variants=(o.variants||[]).filter(v=>v.phase===phase&&v.level<=level).sort((a,b)=>b.level-a.level);const existing=o.geo?.category==='building'||o.fixed_architecture||['existing','upgrade'].includes(o.architecture?.origin);if(!existing){if(variants.length)id=variants[0].asset_id;else if(slot&&phase!=='built')id=0;if(slot&&phase==='empty'&&!id)node.style.display='none';}if(!id&&node.dataset.asset!=='0'){node.replaceChildren(...fallback.map(n=>n.cloneNode(true)));node.style.background=slot&&phase!=='built'?'#d9822133':(o.points?.length||o.geo?'transparent':o.color);node.style.border=slot&&phase!=='built'?'1px dashed #d98221':'';node.dataset.asset='0';}if(id&&node.dataset.asset!==String(id)){const graphic=img(id);graphic.style.objectFit=o.layer==='background'?'cover':'contain';node.replaceChildren(graphic);node.style.pointerEvents=state.editor?'auto':'none';node.style.background='transparent';node.style.border='';node.dataset.asset=String(id);}let mask=node.querySelector('.ground-light-mask');if(o.appearance?.light&&state.light==='night'){if(!mask){mask=img(o.appearance.light);mask.className='ground-light-mask';mask.style.cssText+='position:absolute;inset:0;mix-blend-mode:screen;pointer-events:none;';node.append(mask);}}else if(mask)mask.remove();});actors.forEach(({actor,r})=>{actor.hidden=!r.enabled||(r.matchday_only&&!state.matchday);if(!state.motion&&r.points.length){actor.style.left=r.points[0].x/w*100+'%';actor.style.top=r.points[0].y/h*100+'%';}});if(state.motion&&hasActors()&&!frame&&!destroyed)frame=requestAnimationFrame(animate);}
function animate(t){frame=0;if(destroyed)return;if(visible&&!document.hidden&&state.motion){actors.forEach(({actor,r,lengths,total})=>{if(actor.hidden||total<=0)return;const d=((t/1000)%r.duration)/r.duration*total;let i=lengths.findIndex(n=>n>=d);if(i<0)i=lengths.length-1;const before=i?lengths[i-1]:0,a=r.points[i],b=r.points[i+1],f=(d-before)/Math.max(1,lengths[i]-before);actor.style.left=(a.x+(b.x-a.x)*f)/w*100+'%';actor.style.top=(a.y+(b.y-a.y)*f)/h*100+'%';if(r.type==='vehicle')actor.style.transform='translate(-50%,-50%) rotate('+Math.atan2(b.y-a.y,b.x-a.x)*180/Math.PI+'deg)';});}if(state.motion&&hasActors()&&visible&&!document.hidden)frame=requestAnimationFrame(animate);}
if(scene.geo){const attribution=document.createElement('a');attribution.textContent='© OpenStreetMap contributors · ODbL';attribution.href='https://www.openstreetmap.org/copyright';attribution.target='_blank';attribution.rel='noopener';attribution.className='ground-geo-attribution';attribution.style.cssText='position:absolute;bottom:5px;right:5px;z-index:5000;background:#fffffff0;color:#172b4d;padding:4px 7px;border-radius:4px;font:12px Arial;pointer-events:auto;';root.append(attribution);}
const photo=scene.objects.some(o=>o.id==='photo_site_background'&&o.visible);if(scene.generator||scene.geo||photo){const label=document.createElement('div');const hasGeometry=scene.objects.some(o=>o.geo);label.textContent=photo?'Fotovorschau · ungeoreferenziertes Bild':hasGeometry?'OSM-Geodaten · Gebäude ohne Originalgrafik als 2,5D-Ersatzgeometrie':'Keine Geländedaten vorhanden – Standort und Import ergänzen. Kein fertiges Gelände.';label.style.cssText='position:absolute;top:8px;left:8px;max-width:85%;z-index:5001;background:#ffffffed;color:#172b4d;padding:8px;border-radius:6px;font:13px Arial;pointer-events:none';root.append(label);}const observer=new IntersectionObserver(es=>{visible=es[0].isIntersecting;if(!visible){cancelAnimationFrame(frame);frame=0;}if(visible&&state.motion&&hasActors()&&!frame)frame=requestAnimationFrame(animate);});observer.observe(root);function visibility(){if(document.hidden){cancelAnimationFrame(frame);frame=0;}else if(state.motion&&hasActors()&&!frame)frame=requestAnimationFrame(animate);}document.addEventListener('visibilitychange',visibility);const api={update,destroy(){destroyed=true;cancelAnimationFrame(frame);observer.disconnect();document.removeEventListener('visibilitychange',visibility);}};root._groundRenderer=api;update();if(!options.worldContext&&scene.objects.some(o=>o.geo?.shapes?.length))window.ClubGround3D?.attach(root,scene,options,assetUrl);return api;}
// A world owns its camera; prevent the optional source-level 3D viewport from taking over.
const worldMount=(root,scene,assetUrl,options={})=>mount(root,scene,assetUrl,{...options,worldContext:true,motion:false});
window.ClubGroundRenderer={mount,worldMount,geographicScene,isOriginal};})();


/* Blueprint FM: opt-in geographic 3D preview. No third-party dependency.
   Geometry is schematic OSM extrusion, not authentic club architecture. */
(function(){'use strict';
const surfaces={
 vegetation:['#a7b394',0],landuse:['#d4cdbf',0],training:['#c5d0b3',1],
 pitch:['#6a9f6b',2],water:['#7fb9d0',2],parking:['#a5abb1',2],
 road:['#dfd9ce',3],rail:['#777f88',3],building:['#c5b9aa',4]
};
function footprint(object){
 const rings=[...object.geo.shapes,...(object.geo.screen_holes||[])];
 const points=object.geo.shapes.flat(),xs=points.map(p=>+p.x),ys=points.map(p=>+p.y);
 const left=Math.min(...xs),top=Math.min(...ys);
 const w=Math.max(.001,Math.max(...xs)-left),h=Math.max(.001,Math.max(...ys)-top);
 const radians=(+object.rotation||0)*Math.PI/180,cos=Math.cos(radians),sin=Math.sin(radians);
 return rings.map(ring=>ring.map(p=>{
  const x=((p.x-left)/w-(+object.anchor_x||0))*object.width;
  const y=((p.y-top)/h-(+object.anchor_y||0))*object.height;
  return {x:+object.x+x*cos-y*sin,y:+object.y+x*sin+y*cos};
 }));
}
function inside(point,ring){
 let contained=false;
 for(let i=0,j=ring.length-1;i<ring.length;j=i++){
  const a=ring[i],b=ring[j];
  if((a.y>point.y)!==(b.y>point.y)&&point.x<(b.x-a.x)*(point.y-a.y)/(b.y-a.y)+a.x)contained=!contained;
 }
 return contained;
}
function projection(points,yaw,tilt,width,height,zoom){
 const cos=Math.cos(yaw),sin=Math.sin(yaw),ct=Math.cos(tilt),st=Math.sin(tilt);
 const rotate=(p,z)=>{const y=p.x*sin+p.y*cos;return {x:p.x*cos-p.y*sin,y:y*ct-z*st,depth:y*st+z*ct};};
 let left=Infinity,right=-Infinity,top=Infinity,bottom=-Infinity;
 for(const [point,z] of points){
  const p=rotate(point,z);
  left=Math.min(left,p.x);right=Math.max(right,p.x);
  top=Math.min(top,p.y);bottom=Math.max(bottom,p.y);
 }
 const scale=Math.min(width*.89/Math.max(1,right-left),height*.86/Math.max(1,bottom-top))*zoom;
 return (point,z)=>{const p=rotate(point,z);return {x:width/2+(p.x-(left+right)/2)*scale,y:height/2+(p.y-(top+bottom)/2)*scale,depth:p.depth};};
}
function attach(root,scene,options,assetUrl){
 const layers=new Map(scene.layers.map(layer=>[layer.id,layer.visible]));
 const geo=scene.objects.filter(o=>o.geo?.shapes?.length&&o.visible!==false&&layers.get(o.layer)!==false);
 if(!geo.length)return;
 const host=options.spatialHost||(root.classList.contains('ge-camera-world')?root.parentElement:root);
 const btn=document.createElement('button');btn.type='button';btn.textContent='Räumliche OSM-Ansicht';btn.title='Feste 2D-Vogelperspektive aus OSM-Daten';
 btn.style.cssText='position:absolute;z-index:8000;top:46px;right:9px;padding:9px 12px;border:1px solid #bed0e5;border-radius:8px;background:#fff;color:#172b4d;font:600 13px Arial;cursor:pointer;pointer-events:auto';
 host.append(btn);
 let overlay=null,resize=null,region='',redraw=null,focused=null;
 root._groundRenderer.focusRegion=role=>{region=role||'';redraw?.();};
 root._groundRenderer.focusObject=id=>{focused=id;redraw?.();};
 btn.addEventListener('click',()=>{
  if(overlay){close();return;}
  overlay=document.createElement('div');overlay.style.cssText='position:absolute;inset:0;z-index:7900;background:#dceaf5;pointer-events:auto;overflow:hidden';
  const canvas=document.createElement('canvas');canvas.style.cssText='display:block;width:100%;height:100%;cursor:grab;touch-action:none';overlay.append(canvas);
  const note=document.createElement('div');note.textContent='OSM-Ersatzgeometrien · schematische Höhen · Ziehen zum Verschieben, Mausrad zum Zoomen';note.style.cssText='position:absolute;left:8px;bottom:8px;max-width:80%;font:12px Arial;color:#172b4d;background:#ffffffe8;padding:7px;border-radius:6px';overlay.append(note);
  host.append(overlay);btn.textContent='Räumliche Ansicht schließen';btn.style.zIndex='8100';
  const ctx=canvas.getContext('2d');if(!ctx){close();return;}
  const polys=[],graphics=new Map(),objects=new Map(geo.map(object=>[object.id,object]));
  for(const o of geo){
   const category=o.geo.tags?.leisure==='pitch'?'pitch':o.geo.category;
   const [color,order]=surfaces[category]||['#c8c9be',0];
   const hasSprite=category==='building'&&o.asset_id&&(o.original_architecture||((options.editor||options.adminPreview)&&o.architecture?.tracked&&o.architecture?.report_source==='provider'));const height=category==='building'&&!hasSprite?Math.min(32,Math.max(5,Math.min(o.width,o.height)*.3)):0;
   const rings=footprint(o),holes=rings.slice(o.geo.shapes.length);
   for(const pts of rings.slice(0,o.geo.shapes.length))polys.push({pts,holes:holes.filter(hole=>inside(hole[0],pts)),height,color,order,id:o.id});
   if(hasSprite){
    const image=new Image();
    image.onload=()=>draw();
    graphics.set(o.id,image);
    image.src=assetUrl(o.asset_id);
   }
  }
  const yaw=-.25,tilt=.68;let zoom=1,panX=0,panY=0,drag=null,hitFaces=[];
  function draw(){if(!overlay)return;const rect=canvas.getBoundingClientRect(),dpr=Math.min(devicePixelRatio||1,2),cw=Math.max(1,rect.width),ch=Math.max(1,rect.height);
   if(canvas.width!==Math.round(cw*dpr)||canvas.height!==Math.round(ch*dpr)){canvas.width=Math.round(cw*dpr);canvas.height=Math.round(ch*dpr);}
   ctx.setTransform(dpr,0,0,dpr,0,0);ctx.clearRect(0,0,cw,ch);ctx.fillStyle='#e2eef5';ctx.fillRect(0,0,cw,ch);
   const faces=[],selected=region?polys.filter(poly=>poly.id.startsWith('auto_'+region+'_')):polys;
   const visible=selected.length?selected:polys,bounds=[];
   for(const poly of visible)for(const p of poly.pts){bounds.push([p,0]);if(poly.height)bounds.push([p,poly.height]);}
   const fixedProjection=projection(bounds,yaw,tilt,cw,ch,zoom);
   const project=(point,z)=>{const p=fixedProjection(point,z);return {...p,x:p.x+panX,y:p.y+panY};};
   for(const poly of visible){const {pts,height,color,order,holes}=poly;
    const top=pts.map(p=>project(p,height)),bottom=pts.map(p=>project(p,0));
    faces.push({points:top,holes:holes.map(hole=>hole.map(p=>project(p,height))),depth:top.reduce((a,p)=>a+p.depth,0)/top.length,color,order,id:poly.id,roof:true});
    if(height>1)for(let i=0;i<pts.length;i++){const j=(i+1)%pts.length;
     faces.push({points:[bottom[i],bottom[j],top[j],top[i]],depth:(bottom[i].depth+bottom[j].depth+top[i].depth+top[j].depth)/4,color:'#9a9085',order,id:poly.id});
    }
   }
   faces.sort((a,b)=>a.order-b.order||a.depth-b.depth);
   hitFaces=faces.filter(face=>face.order===4||objects.get(face.id).geo.tags?.leisure==='pitch').reverse();
   const renderedImages=new Set();
   for(const f of faces){
    ctx.beginPath();
    for(const ring of [f.points,...(f.holes||[])]){ring.forEach((p,i)=>i?ctx.lineTo(p.x,p.y):ctx.moveTo(p.x,p.y));ctx.closePath();}
    const sprite=graphics.get(f.id);const spriteLoaded=sprite?.naturalWidth>0;if(!spriteLoaded){ctx.fillStyle=f.color;ctx.fill('evenodd');}
    if(f.id===focused||!spriteLoaded&&(f.order===2||f.order===4)){ctx.strokeStyle=f.id===focused?'#c8102e':'#34495e55';ctx.lineWidth=f.id===focused?2:.7;ctx.stroke();}
    if(f.roof&&objects.get(f.id).geo.tags?.leisure==='pitch'){
     const ring=f.points;
     const corners=ring.length===5?ring.slice(0,4):ring;
     if(corners.length===4){
      const [a,b,c,d]=corners,mid=(u,v)=>[(u.x+v.x)/2,(u.y+v.y)/2];
      const wide=Math.hypot(a.x-b.x,a.y-b.y)>Math.hypot(a.x-d.x,a.y-d.y);
      const from=wide?mid(a,b):mid(a,d),to=wide?mid(c,d):mid(b,c);
      ctx.strokeStyle='#ecf5de';ctx.lineWidth=.8;
      ctx.beginPath();ctx.moveTo(...from);ctx.lineTo(...to);ctx.stroke();
     }
    }
    const image=graphics.get(f.id);
    if(f.roof&&image?.naturalWidth&&!renderedImages.has(f.id)){
     const left=Math.min(...f.points.map(p=>p.x)),right=Math.max(...f.points.map(p=>p.x)),bottom=Math.max(...f.points.map(p=>p.y));
     const width=Math.max(2,right-left),height=width*image.naturalHeight/image.naturalWidth;
     ctx.drawImage(image,left,bottom-height,width,height);
     renderedImages.add(f.id);
    }
   }
  }
  const observer=new ResizeObserver(draw);observer.observe(overlay);resize=observer;
  redraw=()=>{zoom=1;panX=0;panY=0;draw();};
  overlay.dataset.groundSpatial='1';
  canvas.addEventListener('pointerdown',e=>{e.stopPropagation();drag={x:e.clientX,y:e.clientY,moved:false};canvas.setPointerCapture(e.pointerId);});
  canvas.addEventListener('pointermove',e=>{
   if(!drag)return;
   e.stopPropagation();
   const dx=e.clientX-drag.x,dy=e.clientY-drag.y;
   if(!drag.moved&&Math.hypot(dx,dy)<4)return;
   panX+=dx;panY+=dy;drag={x:e.clientX,y:e.clientY,moved:true};draw();
  });
  canvas.addEventListener('pointerup',e=>{
   e.stopPropagation();
   if(drag&&!drag.moved&&options.onGroundObject){
    const rect=canvas.getBoundingClientRect(),p={x:e.clientX-rect.left,y:e.clientY-rect.top};
    const hit=hitFaces.find(face=>inside(p,face.points)&&!(face.holes||[]).some(hole=>inside(p,hole)));
    if(hit){focused=hit.id;options.onGroundObject(objects.get(hit.id));draw();}
   }
   drag=null;
  });
  canvas.addEventListener('pointercancel',()=>drag=null);
  root._groundRenderer.zoomSpatial=factor=>{zoom=Math.max(.3,Math.min(7,zoom*factor));draw();};
  canvas.addEventListener('wheel',e=>{e.preventDefault();e.stopPropagation();root._groundRenderer.zoomSpatial(Math.exp(-e.deltaY*.001));},{passive:false});draw();
 });
 function close(){if(resize){resize.disconnect();resize=null;}overlay?.remove();overlay=null;redraw=null;root._groundRenderer.zoomSpatial=null;btn.textContent='Räumliche OSM-Ansicht';btn.style.zIndex='8000';}
 const oldDestroy=root._groundRenderer?.destroy;
 if(oldDestroy)root._groundRenderer.destroy=function(){close();btn.remove();oldDestroy.call(this);};
 if(options.startSpatial)btn.click();
}
window.ClubGround3D={attach,footprint,projection};})();
