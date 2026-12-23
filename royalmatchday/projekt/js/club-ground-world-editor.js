(function(){'use strict';

function formNumber(value){if(typeof value==='number'&&Number.isFinite(value))return value;const text=String(value).trim();if(!/^[+-]?(?:\d+(?:[.,]\d*)?|[.,]\d+)$/.test(text))throw Error('Ungültige Zahl im Eingabefeld: Dezimalpunkt oder ein Dezimalkomma verwenden; keine Tausendertrennzeichen.');const n=Number(text.replace(',','.'));if(!Number.isFinite(n))throw Error('Zahlenwert muss endlich sein.');return n;}



const $=id=>document.getElementById(id),root=$('groundEditor'),dialog=$('gwDialog');if(!root||!dialog)return;

const clone=x=>JSON.parse(JSON.stringify(x)),labels={background:'Tageshintergrund',geography:'OSM-Prüfebene statt PNG (nicht kalibriert)',objects:'Gebäude und Geometrien',slots:'Bauplätze (Sperren beibehalten)',hotspots:'Gebäude-Hotspots',boundaries:'Bereichsgrenzen'};

let team=0,world=null,doc=null,saved=null,payload=null,renderer=null,preview=null,selected='',mode='pan',dirty=false,busy=false,uncertain=false,editingConnection=null,requestSerial=0;

let recognitionEditor=null;

let masterEditMarker='';

let visualAssets=[],visualKey='',photoMode=true,bundle=null,editingPhotoHotspot=null;

const bundleTools=document.createElement('section');bundleTools.innerHTML='<h3>Vorbereitetes Bildpaket</h3><p id="gwBundleInfo" class="gw-help"></p><button type="button" id="gwBundleImport">Vier Arbeitsbilder importieren / wiederverwenden</button><button type="button" id="gwBundlePrepare">Grafischen Arbeitsstand 3.0 vorbereiten</button><h3>Vergleichsvorlagen</h3><div id="gwReferences"></div>';$('gwVisualReport').after(bundleTools);

const cropLabel=document.createElement('label');cropLabel.textContent='Nicht destruktiver Originalausschnitt (JSON, leer = ganzes Bild)';const cropInput=document.createElement('textarea');cropInput.id='gwVCrop';cropInput.rows=2;cropLabel.append(cropInput);$('gwVPolygon').parentElement.after(cropLabel);

const hotTools=document.createElement('section');hotTools.innerHTML='<h3>Bild-Hotspots auf bestehende Objekte</h3><p class="gw-help">Nur manuelle Bildmarkierung. Keine neuen Gebäude oder Bauflächen; keine Rechtefreigabe.</p><select id="gwHotTarget"></select><label>Name<input id="gwHotName" maxlength="160"></label><button type="button" id="gwHotDraw">Bild-Hotspot zeichnen</button><button type="button" id="gwHotTake">Punkte als Bild-Hotspot übernehmen</button><div id="gwPhotoHotspots"></div>';$('gwDetails').after(hotTools);

const referenceDialog=document.createElement('dialog');referenceDialog.id='gwReferenceDialog';referenceDialog.className='gw-dialog gw-reference';referenceDialog.innerHTML='<header class="gw-head"><h2>Private Vergleichsvorlage · keine Kartenebene</h2><button type="button" aria-label="Vergleich schließen">×</button></header><img alt="Administrative Kompositions- oder Architekturvorlage"><p>Arbeitsmaterial, keine Veröffentlichungs- oder Architekturfreigabe.</p>';document.body.append(referenceDialog);referenceDialog.querySelector('button').onclick=()=>referenceDialog.close();





const masterTools=document.createElement('section');masterTools.id='gwMasterTools';masterTools.innerHTML='<h3>Gesamtgrafik · Masterkarte 5.0</h3><p class="gw-help">Ein Hintergrund, getrennte Quellidentitäten. Neue Bildkalibrierung; alte Geometrien bleiben erhalten.</p><button type="button" id="gwMasterImport">ComfyUI-Gesamtgrafik importieren</button><label>Vorhandenes Bild auswählen<select id="gwMasterAsset"></select></label><button type="button" id="gwMasterPrepare">Gesamtgrafik privat verwenden</button><p id="gwMasterState" class="gw-help"></p><details id="gwMasterRights"><summary>Bildrechte der Gesamtgrafik</summary><textarea id="gwMasterRightsNote" placeholder="Grundlage der Nutzungsrechte"></textarea><label><input type="checkbox" id="gwMasterRightsConfirmed"> Nutzungsrechte ausdrücklich bestätigt</label><button type="button" id="gwMasterRightsApply">Rechtevermerk übernehmen</button></details>';$('gwVisualReport').after(masterTools);

const masterInspector=document.createElement('section');masterInspector.id='gwMasterInspector';masterInspector.hidden=true;masterInspector.innerHTML='<h3>Bereich auf Gesamtgrafik kalibrieren</h3><p class="gw-help">Koordinaten in Originalbild-Pixeln. Rahmen verändert ausschließlich die neuen Klickflächen.</p><div class="gw-master-frame"><label>X<input id="gwMFrameX" type="number" step="0.1"></label><label>Y<input id="gwMFrameY" type="number" step="0.1"></label><label>Breite<input id="gwMFrameWidth" type="number" step="0.1"></label><label>Höhe<input id="gwMFrameHeight" type="number" step="0.1"></label></div><textarea id="gwMRegionNote" placeholder="Begründung der Bereichskalibrierung"></textarea><label><input type="checkbox" id="gwMRegionConfirmed"> Bereich manuell geprüft</label><button type="button" id="gwMFrameApply">Kalibrierungsrahmen übernehmen</button><button type="button" id="gwMBoundaryDraw">Bereichsgrenze zeichnen</button><button type="button" id="gwMBoundaryTake">Bereichsgrenze übernehmen</button><h3>Zuordnung bearbeiten</h3><p id="gwMMarkerState" class="gw-help">Vorhandenes Quellelement auswählen und auf dem Bild markieren.</p><textarea id="gwMMarkerNote" placeholder="Begründung der Gebäude-/Bauplatzzuordnung"></textarea><label><input type="checkbox" id="gwMMarkerConfirmed"> Bildzuordnung manuell geprüft</label><button type="button" id="gwMMarkerApply">Zuordnungsprüfung übernehmen</button><div id="gwMasterMarkers"></div><h3>Bestehende Bauplätze · Quellsperren gelten</h3><div id="gwMasterSlots"></div>';$('gwDetails').after(masterInspector);

const masterOpen=document.createElement('button');masterOpen.id='gwMasterOpen';masterOpen.type='button';masterOpen.textContent='Gesamtgrafik & Kalibrierung';dialog.querySelector('.gw-actions').append(masterOpen);masterOpen.onclick=()=>{masterTools.scrollIntoView({block:'start'});$('gwMasterAsset').focus({preventScroll:true});};

function hasMaster(){return photoMode&&!!doc?.composition?.master;}

function masterFrame(id=selected){return doc.composition.master.regions.find(r=>r.region_id===id);}

function clearMasterRegion(id){const m=doc.composition.master;const r=m.regions.find(r=>r.region_id===id);r.review.confirmed=false;r.review.signature='';for(const h of m.markers.filter(h=>h.region_id===id)){h.review.confirmed=false;h.review.signature='';}}

function areaDetails(id,target){const r=payload.regions.find(r=>r.id===id),binding=doc.facility_bindings.find(b=>b.region_id===id),cal=doc.composition.master.regions.find(c=>c.region_id===id);target.replaceChildren();for(const line of[r.name,'Bestehender Standort: site_'+r.canonical_site_id,binding?'Bestehende Funktion: '+binding.key:'Bereichsinformation ohne neue Anlagenfunktion',r.views.map(v=>v.source_id+' / Revision #'+v.revision_id+' · '+v.scene.objects.length+' vorhandene Objekte').join(' · '),cal.review.confirmed?'Bereichskalibrierung manuell bestätigt.':'Bereichskalibrierung ist ein ungeprüfter Vorschlag. Einzelgebäude separat zuordnen.','Private Vorschau; keine Bau- oder Investitionsaktion.']){const p=document.createElement('p');p.textContent=line;target.append(p);}}

function masterItem(h){const r=payload.regions.find(r=>r.id===h.region_id),v=r.views.find(v=>v.source_id===h.source_id),items=h.type==='hotspot'?v.scene.artwork_map.hotspots:v.scene[h.type==='object'?'objects':'slots'];return{region_id:r.id,source_id:v.source_id,revision_id:v.revision_id,type:h.type,item:items.find(i=>i.id===h.target_id),meta:r.meta,canonical_site_id:r.canonical_site_id,calibration:h.review};}

function chooseMasterMarker(h){masterEditMarker=h.id;$('gwHotTarget').value=JSON.stringify({source_id:h.source_id,type:h.type,target_id:h.target_id});$('gwHotName').value=h.name;$('gwMMarkerNote').value=h.review.note;$('gwMMarkerConfirmed').checked=h.review.confirmed;$('gwMMarkerState').textContent=h.name+' · '+(h.points.length?(h.review.confirmed?'Bildkalibrierung bestätigt':'Bildkalibrierung ungeprüft'):'Keine Position behauptet. Auf Karte zeichnen.')+' · Quelle bleibt unverändert.';details(masterItem(h),$('gwDetails'));}

function refreshMasterInspector(){const active=hasMaster();masterInspector.hidden=!active;for(const id of ['gwStage','gwRoad','gwFootpath','gwFinish','gwConnectionApply','gwNewConnection','gwFrom','gwTo','gwConnectionName','gwConnectionWidth'])if($(id))$(id).disabled=active;for(const id of ['gwRoad','gwFootpath'])$(id).title=active?'Alte Verbindungskoordinaten sind auf dieser Gesamtgrafik noch nicht kalibriert.':'';for(const id of ['gwX','gwY','gwScale','gwRotation','gwZ'])$(id).parentElement.hidden=active;$('gwApply').hidden=active;$('gwPhotoHotspots').hidden=active;if(active)$('gwMMarkerState').before(hotTools);else $('gwDetails').after(hotTools);for(const id of['gwX','gwY','gwScale','gwRotation','gwZ','gwApply'])$(id).disabled=active||busy||!doc;for(const id of['gwVisualForm','gwVisualElements','gwVisualNew'])$(id).hidden=active;if(!active)return;const r=masterFrame();for(const k of['x','y','width','height'])$('gwMFrame'+k[0].toUpperCase()+k.slice(1)).value=r.frame[k];$('gwMRegionNote').value=r.review.note;$('gwMRegionConfirmed').checked=r.review.confirmed;for(const [id,slot]of[['gwMasterMarkers',false],['gwMasterSlots',true]]){const box=$(id);box.replaceChildren();for(const h of doc.composition.master.markers.filter(h=>h.region_id===selected&&(h.type==='slot')===slot)){const row=document.createElement('div'),b=document.createElement('button'),remove=document.createElement('button');b.type=remove.type='button';b.textContent=h.name+' · '+(!h.points.length?'Position offen':h.review.confirmed?'kalibriert':'Zuordnung ungeprüft');b.dataset.masterCatalog=h.id;if(slot)b.dataset.masterSlot=h.target_id;b.onclick=()=>chooseMasterMarker(h);remove.textContent='Position zurücksetzen';remove.onclick=()=>run(async()=>{const c=clone(doc),v=c.composition.master.markers.find(v=>v.id===h.id);v.points=[];v.review.confirmed=false;v.review.signature='';await adoptComposition(c);});row.append(b,remove);box.append(row);}}const h=doc.composition.master.markers.find(h=>h.id===masterEditMarker&&h.region_id===selected);if(h)chooseMasterMarker(h);else{$('gwMMarkerConfirmed').checked=false;$('gwMMarkerState').textContent='Vorhandenes Quellelement wählen oder eine Zuordnung aus der Liste bearbeiten.';}}

function masterReport(){const old=$('gwMasterAsset').value;$('gwMasterAsset').replaceChildren(new Option('Importierte ComfyUI-Gesamtgrafik verwenden','0'));for(const a of visualAssets)$('gwMasterAsset').append(new Option(a.name+' · #'+a.id,a.id));$('gwMasterAsset').value=doc?.composition?.master?.asset_id||old||'0';const m=doc?.composition?.master;$('gwMasterState').textContent=m?'Gesamtbild aktiv · '+payload.visual.master.image.width+' × '+payload.visual.master.image.height+' Originalpixel · '+m.markers.filter(h=>h.type==='slot'&&!h.points.length).length+' Bauplatzpositionen offen. Alte Verbindungen sind gespeichert, auf diesem Bild noch nicht kalibriert. Keine Veröffentlichung.':'Vorhandene Welt bleibt erhalten; neues Bild und Kalibrierung zunächst nur lokal vorbereiten.';$('gwMasterRights').hidden=!m;if(m){$('gwMasterRightsNote').value=m.rights.note;$('gwMasterRightsConfirmed').checked=m.rights.confirmed;}if(m)$('gwBundlePrepare').disabled=true;}

// Only floating-point roundoff at a frame edge may be clamped. Never move source geometry.

function masterDrawingPoints(r){return renderer.drawing().map((p,i)=>{const q=renderer.toLocal(selected,p),v={x:q.x/r.frame.width,y:q.y/r.frame.height},epsilon=1e-9;if(!Number.isFinite(v.x)||!Number.isFinite(v.y)||v.x < -epsilon||v.x > 1+epsilon||v.y < -epsilon||v.y > 1+epsilon)throw Error('Zeichenpunkt '+(i+1)+' liegt außerhalb des Kalibrierungsrahmens (lokal X: '+q.x.toFixed(1)+', Y: '+q.y.toFixed(1)+'; erlaubt: 0–'+r.frame.width+' / 0–'+r.frame.height+'). Punkt in den Rahmen ziehen oder Zeichnen abbrechen und den Rahmen erweitern. Die temporären Punkte bleiben erhalten.');return{x:Math.max(0,Math.min(1,v.x)),y:Math.max(0,Math.min(1,v.y))};});}

async function takeMasterMarker(){if(mode.startsWith('draw')&&mode!=='draw-hotspot')throw Error('Die aktive Zeichnung gehört zu einem anderen Werkzeug. Zuerst übernehmen oder abbrechen.');const target=JSON.parse($('gwHotTarget').value||'null');if(!target)throw Error('Vorhandenes Quellelement auswählen.');const c=clone(doc),m=c.composition.master,r=m.regions.find(r=>r.region_id===selected),existing=m.markers.find(h=>h.id===masterEditMarker)||m.markers.find(h=>h.region_id===selected&&h.source_id===target.source_id&&h.type===target.type&&h.target_id===target.target_id);let points=existing?.points||[];if(renderer.drawing().length){if(renderer.drawing().length<3)throw Error('Mindestens drei Punkte setzen.');points=masterDrawingPoints(r);}if(!points.length)throw Error('Keine Bildposition vorhanden. Mindestens drei Punkte auf dem Bild zeichnen.');const id=existing?.id||'master_'+crypto.randomUUID().replaceAll('-',''),h={id,name:$('gwHotName').value.trim()||$('gwHotTarget').selectedOptions[0].textContent,region_id:selected,...target,points,review:{confirmed:false,signature:'',note:$('gwMMarkerNote').value}};m.markers=m.markers.filter(v=>v.id!==id);m.markers.push(h);let result=await api('compose',{document:c});if($('gwMMarkerConfirmed').checked){const v=result.document.composition.master.markers.find(v=>v.id===id);v.review.confirmed=true;v.review.signature=result.visual.master_signatures.markers[id];result=await api('compose',{document:result.document});}masterEditMarker=id;doc=clone(result.document);payload=result;mount();setMode('pan');mutated();message('Neue Bildkalibrierung lokal übernommen. Quellrechte und Bauplatzsperren bleiben bestehen; separat speichern.');}

$('gwMasterImport').onclick=()=>run(async()=>{if(dirty)throw Error('Lokale Änderungen zuerst speichern oder wiederherstellen.');if(!confirm('Neue ComfyUI-Gesamtgrafik unverändert als privates Asset importieren? Vorhandene Bilder und Weltrevisionen bleiben erhalten.'))return;const r=await api('master_import',{version:Number(world.edit_version)});visualAssets=await api('visual_assets');masterReport();$('gwMasterAsset').value=r.asset_id;message('Masterbild #'+r.asset_id+(r.created?' neu importiert.':' anhand SHA-256 wiederverwendet.')+' Welt noch unverändert. Nun privat verwenden.');});

$('gwMasterPrepare').onclick=()=>run(async()=>{if(dirty)throw Error('Lokale Änderungen zuerst speichern oder wiederherstellen.');const id=formNumber($('gwMasterAsset').value);if(doc.composition?.master&&id===doc.composition.master.asset_id){message('Dieses Gesamtbild ist bereits aktiv. Vorhandene Kalibrierung wird nicht zurückgesetzt.');return;}if(!confirm('Gesamtbild und neue ungeprüfte Bildkalibrierung lokal vorbereiten? Alte Quellen und Einzelbilder bleiben erhalten. Für nicht erkennbare Bauplätze wird keine Position erfunden. Keine Veröffentlichung.'))return;const result=await api('master_prepare',{version:Number(world.edit_version),asset_id:id});doc=clone(result.document);payload=result;masterEditMarker='';photoMode=true;$('gwPhotoMode').checked=true;mount();renderer.fit(undefined,true);mutated();message('Gesamtgrafik privat vorbereitet. Drei Anlagen anklickbar; offene Bauplatz-/Gebäudezuordnungen im Kalibrierungskatalog prüfen. Separat speichern.');});

$('gwMFrameApply').onclick=()=>run(async()=>{if(mode.startsWith('draw')&&renderer?.drawing().length)throw Error('Temporäre Zeichnung zuerst übernehmen oder abbrechen, danach den Rahmen ändern.');const c=clone(doc),r=c.composition.master.regions.find(r=>r.region_id===selected);const oldFrame=JSON.stringify(r.frame);r.frame=Object.fromEntries(['x','y','width','height'].map(k=>[k,formNumber($('gwMFrame'+k[0].toUpperCase()+k.slice(1)).value)]));r.review={confirmed:false,signature:'',note:$('gwMRegionNote').value};if(JSON.stringify(r.frame)!==oldFrame)for(const h of c.composition.master.markers.filter(h=>h.region_id===selected)){h.review.confirmed=false;h.review.signature='';}c.regions.find(r=>r.id===selected).placement.visible=$('gwVisible').checked;let result=await api('compose',{document:c});if($('gwMRegionConfirmed').checked){const v=result.document.composition.master.regions.find(r=>r.region_id===selected);v.review.confirmed=true;v.review.signature=result.visual.master_signatures.regions[selected];result=await api('compose',{document:result.document});}doc=clone(result.document);payload=result;mount();mutated();});

$('gwMBoundaryDraw').onclick=()=>setMode('draw-master-boundary');$('gwMBoundaryTake').onclick=()=>run(async()=>{if(mode!=='draw-master-boundary')throw Error('Zuerst „Bereichsgrenze zeichnen“ aktivieren.');const c=clone(doc),r=c.composition.master.regions.find(r=>r.region_id===selected);if(renderer.drawing().length<3)throw Error('Mindestens drei Grenzpunkte setzen.');r.boundary=masterDrawingPoints(r);r.review.confirmed=false;r.review.signature='';await adoptComposition(c);setMode('pan');});

$('gwMMarkerApply').onclick=()=>run(takeMasterMarker);

for(const id of ['gwMFrameX','gwMFrameY','gwMFrameWidth','gwMFrameHeight'])$(id).addEventListener('input',()=>{$('gwMRegionConfirmed').checked=false;$('gwMMarkerConfirmed').checked=false;});for(const id of ['gwHotName','gwHotTarget','gwMMarkerNote'])$(id).addEventListener('input',()=>{$('gwMMarkerConfirmed').checked=false;});$('gwMRegionNote').addEventListener('input',()=>{$('gwMRegionConfirmed').checked=false;});$('gwMasterRightsNote').addEventListener('input',()=>{$('gwMasterRightsConfirmed').checked=false;});

$('gwMasterRightsApply').onclick=()=>run(async()=>{const c=clone(doc),want=$('gwMasterRightsConfirmed').checked;c.composition.master.rights={confirmed:false,signature:'',note:$('gwMasterRightsNote').value};let r=await api('compose',{document:c});if(want){r.document.composition.master.rights.confirmed=true;r.document.composition.master.rights.signature=r.visual.master_signatures.rights;r=await api('compose',{document:r.document});}doc=clone(r.document);payload=r;mount();mutated();});

const visualUrl=(v,w)=>`club-ground-world-api.php?op=visual_asset&team_id=${team}&id=${v.asset_id}&sha=${v.sha256}&w=${w}`;

function message(text,error=false){$('gwStatus').textContent=text;$('gwStatus').dataset.error=String(error);}

let releaseReport=null;

const releaseCheckButton=document.createElement('button');releaseCheckButton.type='button';releaseCheckButton.textContent='Veröffentlichung prüfen';const releaseButton=document.createElement('button');releaseButton.type='button';releaseButton.textContent='Gespeicherte Welt ausdrücklich veröffentlichen';releaseButton.disabled=true;dialog.querySelector('.gw-actions').append(releaseCheckButton,releaseButton);

releaseCheckButton.onclick=()=>run(async()=>{if(dirty)throw Error('Änderungen zuerst als Weltentwurf speichern.');releaseReport=await api('publication_report');releaseButton.disabled=!releaseReport.publish_available;message([releaseReport.publish_available?'Technische Bedingungen erfüllt. Veröffentlichung erfordert ausdrückliche Gesamtfreigabe.':'Veröffentlichung gesperrt.',...releaseReport.errors,...releaseReport.warnings].join(' '),!releaseReport.publish_available);});

releaseButton.onclick=()=>run(async()=>{if(dirty||!releaseReport?.publish_available)throw Error('Gespeicherten Stand zuerst prüfen.');const approval=prompt('Fachliche Gesamtfreigabe: Architektur, Quellen, Bildrechte, Bildzuordnungen und vorhandene Bauplatzsperren wurden geprüft. Bitte einen nachvollziehbaren Vermerk mit mindestens 20 Zeichen eintragen.');if(approval===null)return;if(!confirm('Diese gespeicherte Weltrevision für Manager veröffentlichen? Keine Bauplatzsperre wird dadurch aufgehoben.'))return;await api('publish_world',{version:Number(world.edit_version),approval});releaseReport=null;releaseButton.disabled=true;await load();message('Welt ausdrücklich veröffentlicht. Bestehende Bau- und Wirtschaftsprüfungen bleiben wirksam.');});

const unpublishButton=document.createElement('button');unpublishButton.type='button';unpublishButton.textContent='Masterwelt zurückziehen · Standort-Fallback';dialog.querySelector('.gw-actions').append(unpublishButton);unpublishButton.onclick=()=>run(async()=>{if(!world?.published_revision_id)throw Error('Keine Masterwelt veröffentlicht.');if(!confirm('Nur die Masterwelt-Veröffentlichung zurückziehen? Alle Revisionen, Quellen, Investitionen und veröffentlichten Standortkarten bleiben erhalten.'))return;await api('unpublish_world',{version:Number(world.edit_version)});await load();message('Masterwelt zurückgezogen. Bestehende veröffentlichte Standortkarten bleiben aktiv.');});

const analysisPanel=document.createElement('section');analysisPanel.id='gwAutoAnalysis';analysisPanel.innerHTML='<h3>Automatische Bereichs- und Wegeanalyse</h3><pre data-analysis-report></pre><button type="button" data-analysis-review>Geprüfte Bildvorschläge ausdrücklich übernehmen</button><button type="button" data-analysis-revoke>Analysefreigabe zurücknehmen</button><button type="button" data-analysis-remove>Analyse aus privatem Entwurf entfernen · Rückfall</button>';$('gwVisualReport').before(analysisPanel);

function analysisReport(){const a=doc?.composition?.master?.analysis;analysisPanel.hidden=!a;if(!a)return;analysisPanel.querySelector('[data-analysis-report]').textContent=[a.regions.filter(r=>r.status!=='unresolved').length+' / '+a.regions.length+' Bereiche lokalisiert',a.bindings.length+' Zuordnungsvorschläge · '+a.unmatched.length+' ungeklärte Quellelemente',a.paths.length+' automatisch aus Bildmasken abgeleitete Wege; private Vorschau ist keine Freigabe',...a.unmatched.slice(0,20).map(u=>u.binding.target_id+': '+u.reason),a.review.confirmed?'Bildanalyse ausdrücklich bestätigt':'Architektur, reale Identitäten und Wege ungeprüft'].join('\n');}

analysisPanel.querySelector('[data-analysis-review]').onclick=()=>run(async()=>{if(!doc?.composition?.master?.analysis)throw Error('Keine Bildanalyse vorhanden.');const note=prompt('Nur nach Sichtprüfung übernehmen: Bildregionen, tatsächliche Objektidentitäten, gesperrte Bauplätze und Straßen-/Fußwegrouten geprüft. Ungeklärte Elemente bleiben offen. Prüfvermerk (mindestens 20 Zeichen):');if(note===null)return;if(note.trim().length<20)throw Error('Nachvollziehbaren Prüfvermerk mit mindestens 20 Zeichen angeben.');if(!confirm('Geprüfte Bildzuordnungen und Routen im privaten Entwurf bestätigen? Keine Veröffentlichung und keine Bauplatz-/Bildrechtefreigabe.'))return;let c=clone(doc),m=c.composition.master;m.analysis.review={confirmed:false,signature:'',note:note.trim()};for(const r of m.regions)r.review={confirmed:false,signature:'',note:note.trim()};for(const h of m.markers)if(h.points.length)h.review={confirmed:false,signature:'',note:note.trim()};let v=await api('compose',{document:c});c=clone(v.document);m=c.composition.master;for(const d of m.recognition?.items||[])if(d.binding)d.status='accepted';m.analysis.review.confirmed=true;m.analysis.review.signature=v.visual.master_signatures.analysis;for(const r of m.regions){r.review.confirmed=true;r.review.signature=v.visual.master_signatures.regions[r.region_id];}for(const h of m.markers)if(h.points.length){h.review.confirmed=true;h.review.signature=v.visual.master_signatures.markers[h.id];}v=await api('compose',{document:c});doc=clone(v.document);payload=v;mount();mutated();message('Geprüfte Bildvorschläge im privaten Entwurf übernommen. Ungeklärte Objekte und Quell-Bauplatzsperren bleiben offen. Separat speichern.');});

analysisPanel.querySelector('[data-analysis-revoke]').onclick=()=>run(async()=>{const c=clone(doc);c.composition.master.analysis.review.confirmed=false;c.composition.master.analysis.review.signature='';const v=await api('compose',{document:c});doc=clone(v.document);payload=v;mount();mutated();message('Analysefreigabe zurückgenommen. Originalquellen unverändert.');});

analysisPanel.querySelector('[data-analysis-remove]').onclick=()=>run(async()=>{if(world?.published_revision_id)throw Error('Masterveröffentlichung zuerst ausdrücklich zurückziehen.');if(!confirm('Rückfall vorbereiten: Nur die automatische Analyse aus dem privaten Entwurf entfernen? Originalquellen, Markierungen und historische Weltrevisionen bleiben erhalten. Danach ausdrücklich speichern.'))return;const c=clone(doc);delete c.composition.master.analysis;for(const d of c.composition.master.recognition?.items||[])delete d.source_model;if(c.composition.master.generation)delete c.composition.master.generation.model_id;const v=await api('compose',{document:c});doc=clone(v.document);payload=v;mount();mutated();message('Kompatiblen privaten Rückfallstand vorbereitet. Jetzt ausdrücklich speichern; keine Veröffentlichung. Frühere Analyserevisionen bleiben erhalten.');});

function controls(){analysisReport();$('gwTitle').textContent=world?.published_revision_id?'Masterkarte · Weltentwurf mit veröffentlichter Revision':'Masterkarte · unveröffentlichter Weltentwurf';for(const id of['gwCheck','gwSave','gwRestore','gwPreview','gwStage','gwApply','gwBounds','gwMasterOpen'])$(id).disabled=busy||!doc||(id==='gwSave'&&uncertain);if(hasMaster()){$('gwApply').disabled=true;$('gwStage').disabled=true;}syncDrawingControls();unpublishButton.disabled=busy||!world?.published_revision_id;releaseCheckButton.disabled=busy||!doc;releaseButton.disabled=busy||!doc||dirty||!releaseReport?.publish_available;dialog.querySelector('.gw-layout').inert=busy||!doc;dialog.querySelector('[data-gw-close="gwDialog"]').disabled=busy;$('gwReload').disabled=busy;$('gwIdentity').textContent=world?`Verein ${team} · Welt #${world.id} · Bearbeitungsversion ${world.edit_version} · ${world.published_revision_id?'veröffentlicht #'+world.published_revision_id:'nicht veröffentlicht'}${dirty?' · ungespeicherte Änderungen':''}`:'Keine Masterkarte geladen';}

async function api(op,extra={}){

 const controller=new AbortController(),timer=setTimeout(()=>controller.abort(),30000);

 try{

 const response=await fetch('club-ground-world-api.php',{method:'POST',signal:controller.signal,credentials:'same-origin',cache:'no-store',headers:{'Content-Type':'application/json'},body:JSON.stringify({op,team_id:team,csrf:root.dataset.csrf,...extra})});

 const raw=await response.text();let data;try{data=JSON.parse(raw);}catch{throw Error('Keine JSON-Antwort. Sitzung, PHP-Fehler und Upload der Dateien prüfen (HTTP '+response.status+').');}

 if(!response.ok||!data.ok){const error=Error((data.error||'Serverfehler')+' (HTTP '+response.status+')');error.status=response.status;throw error;}return data.data;

 }catch(e){if(e.name==='AbortError')throw Error('Serverantwort nach 30 Sekunden ausgeblieben.');if(e instanceof TypeError)throw Error('Netzwerkverbindung fehlgeschlagen.');throw e;}finally{clearTimeout(timer);}

}

async function run(action){if(busy)return;busy=true;controls();try{await action();}catch(e){message(e.message,true);}finally{busy=false;controls();}}

function mutated(){releaseReport=null;releaseButton.disabled=true;dirty=true;controls();message('Ungespeicherter Weltentwurf. Quellen und Freigaben bleiben unverändert.');}

function syncDrawingControls(){const n=renderer?.drawing().length||0,blocked=busy||!doc,drawing=mode.startsWith('draw');$('gwPointUndo').disabled=blocked||!drawing||n===0;$('gwFinish').disabled=blocked||hasMaster()||!['draw-road','draw-footpath'].includes(mode)||n<2;$('gwMBoundaryTake').disabled=blocked||!hasMaster()||mode!=='draw-master-boundary'||n<3;$('gwHotTake').disabled=blocked||mode!=='draw-hotspot'||n<3;$('gwVMaskTake').disabled=blocked||hasMaster()||mode!=='draw-mask'||n<3;$('gwMMarkerApply').disabled=blocked||(drawing&&mode!=='draw-hotspot');}

function updateDrawingUi(){const n=renderer?.drawing().length||0;const text=mode==='draw-master-boundary'?'Bereichsgrenze: '+n+' temporäre Punkte. Mindestens drei Punkte setzen, dann „Bereichsgrenze übernehmen“.':mode==='draw-hotspot'?'Gebäude-Hotspot: '+n+' temporäre Punkte. Mindestens drei Punkte setzen, dann „Punkte als Bild-Hotspot übernehmen“.':mode==='draw-mask'?'Bildmaske: '+n+' temporäre Punkte. Mindestens drei Punkte setzen, dann „Maskenpunkte übernehmen“.':mode.startsWith('draw')?'Verbindung: '+n+' temporäre Punkte. Start-/Zielbereich beachten, danach „Verbindung abschließen“.':mode==='move'?'Kalibrierungsbereich oder Übergangsbild ziehen. Quelldaten bleiben erhalten.':'Karte ziehen oder zoomen. Goldene Konturen gehören zum Weltentwurf; türkise Punkte sind temporäre Zeichnungen.';$('gwInstruction').textContent=text;document.querySelectorAll('[data-gw-mode]').forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.gwMode===mode)));syncDrawingControls();}

function setMode(value){const allowed=['pan','move','draw-road','draw-footpath','draw-master-boundary','draw-hotspot','draw-mask'];if(!allowed.includes(value)||(hasMaster()&&['draw-road','draw-footpath','draw-mask'].includes(value))||(!hasMaster()&&value==='draw-master-boundary'))value='pan';if(!['draw-road','draw-footpath'].includes(value))editingConnection=null;mode=renderer?.setMode(value)||value;updateDrawingUi();}



function layerFlags(){const r=doc.regions.find(r=>r.id===selected);return {background:true,geography:false,objects:true,slots:true,hotspots:true,boundaries:true,...r.placement.layers};}

function select(id){if(!doc)return;if(selected!==id){editingPhotoHotspot=null;masterEditMarker='';if(mode.startsWith('draw'))setMode('pan');}selected=id;renderer?.select(id);const r=doc.regions.find(r=>r.id===id),p=renderer.position(id);$('gwSelected').textContent=r.name;$('gwProperties').hidden=false;for(const[k,suffix]of Object.entries({x:'X',y:'Y',scale:'Scale',rotation:'Rotation',z:'Z'}))$('gw'+suffix).value=String(p[k]??0);$('gwVisible').checked=p.visible;$('gwRegions').querySelectorAll('button').forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.region===id)));

 $('gwLayers').replaceChildren();const flags=layerFlags();for(const[k,text]of Object.entries(labels)){const label=document.createElement('label'),input=document.createElement('input');input.type='checkbox';input.checked=flags[k];input.dataset.worldLayer=k;input.addEventListener('change',()=>{const next=layerFlags();next[k]=input.checked;if(hasMaster()&&k==='background'){for(const area of doc.regions)area.placement.layers={...area.placement.layers,background:input.checked};}else r.placement.layers=next;renderer.update(doc);renderer.select(selected);mutated();});label.append(input,document.createTextNode(' '+text));$('gwLayers').append(label);}

 $('gwSources').replaceChildren();for(const s of r.sources){const li=document.createElement('li');li.textContent=`${s.id}: site_${s.site_id} / #${s.revision_id} · ${s.selection.objects.length} Objekte · ${s.selection.slots.length} Bauplätze · Hash geprüft`;$('gwSources').append(li);}

 if(payload?.visual)selectVisual('region/'+id,false);photoTargets();refreshMasterInspector();syncDrawingControls();

}

function details(value,target){

 const {item:i,region_id:rid,type,source_id,revision_id,meta,canonical_site_id}=value;

 const binding=doc.facility_bindings.find(b=>b.region_id===rid&&[b.primary,...b.aliases].some(a=>a.source_id===source_id&&a.type===type&&a.id===i.id));

 const lines=[i.name||i.id,`Bereich: ${doc.regions.find(r=>r.id===rid).name} · kanonisch site_${canonical_site_id}`,`Unveränderte Quelle: ${source_id} / Revision #${revision_id}`,`Objekt-ID: ${i.id}`,binding?`Bestehende Funktion: ${binding.key} (keine neue Anlage)`:'Keine bestätigte Anlagenfunktion; nur Information.'];

 if(meta?.city)lines.push('Stadt: '+meta.city);if(Number.isFinite(meta?.latitude)&&Number.isFinite(meta?.longitude))lines.push(`Realer Standort: ${meta.latitude}, ${meta.longitude}`);

 if(type==='slot')lines.push(i.reviewed&&i.released?'Quellbauplatz geprüft und freigegeben. Diese private Vorschau führt keine Bauaktion aus.':'GESPERRT: Quellbauplatz ist nicht geprüft oder nicht freigegeben. Keine Bauaktion möglich.');

 else lines.push(i.reviewed?'Prüfstatus aus der Quellrevision erhalten.':'Motiv/Objekt ungeprüft; keine automatische Freigabe.');

 if(value.calibration&&i.kind==='training')lines.push('Dieser Quellbezug bezeichnet eine Anlage/Trainingsfläche, keine bestätigte Einzelgebäudeidentität.');if(value.calibration&&!value.calibration.confirmed)lines.push('ACHTUNG: Bildzuordnung ungeprüft. Kein Nachweis der Gebäudeidentität oder Bauplatzfreigabe.');target.replaceChildren();for(const text of lines){const p=document.createElement('p');p.textContent=text;target.append(p);}

}

function showWarnings(validation){$('gwWarnings').replaceChildren();const warnings=validation.warnings||[];for(const text of warnings){const li=document.createElement('li');li.textContent=text;$('gwWarnings').append(li);}}

function showConnection(c){editingConnection=c.id;$('gwConnectionName').value=c.name;$('gwConnectionWidth').value=c.width;$('gwFrom').value=c.from.region_id;$('gwTo').value=c.to.region_id;message(c.name+': Anschlüsse bleiben lokal am jeweiligen Bereich verankert. Eigenschaften übernehmen oder Route neu zeichnen.');}

function connectionList(){

 $('gwConnections').replaceChildren();for(const c of doc.connections){const row=document.createElement('div'),choose=document.createElement('button'),remove=document.createElement('button');choose.type=remove.type='button';choose.textContent=c.name;choose.dataset.worldConnection=c.id;choose.addEventListener('click',()=>showConnection(c));remove.textContent='Löschen';remove.setAttribute('aria-label',c.name+' löschen');remove.addEventListener('click',()=>{doc.connections=doc.connections.filter(n=>n.id!==c.id);editingConnection=null;renderer.update(doc);connectionList();mutated();});row.append(choose,remove);$('gwConnections').append(row);}

}

function alignDraggedDetection(d,working=doc,repaint=true){if(!d.binding)return;const m=working.composition.master,r=m.regions.find(r=>r.region_id===d.binding.region_id),size=payload.visual.master.image,old={...r.frame},absolute=d.points.map(p=>({x:p.x*size.width,y:p.y*size.height})),xs=absolute.map(p=>p.x),ys=absolute.map(p=>p.y),x=Math.min(old.x,...xs),y=Math.min(old.y,...ys),right=Math.max(old.x+old.width,...xs),bottom=Math.max(old.y+old.height,...ys),next={x,y,width:right-x,height:bottom-y};const convert=p=>({x:(old.x+p.x*old.width-next.x)/next.width,y:(old.y+p.y*old.height-next.y)/next.height});if(JSON.stringify(next)!==JSON.stringify(old)){r.boundary=r.boundary.map(convert);for(const h of m.markers.filter(h=>h.region_id===r.region_id)){h.points=h.points.map(convert);h.review.confirmed=false;h.review.signature='';}r.frame=next;r.review.confirmed=false;r.review.signature='';}const points=absolute.map(p=>({x:(p.x-r.frame.x)/r.frame.width,y:(p.y-r.frame.y)/r.frame.height}));for(const h of m.markers)if(h.region_id===d.binding.region_id&&h.source_id===d.binding.source_id&&h.type===d.binding.type&&h.target_id===d.binding.target_id){h.points=points;h.review.confirmed=false;h.review.signature='';}if(m.analysis){m.analysis.review.confirmed=false;m.analysis.review.signature='';for(const b of m.analysis.bindings)if(b.detection_id===d.id)b.points=d.points.map(p=>({...p}));}if(repaint)renderer?.update(working);}

function ensureRecognitionEditor(){if(recognitionEditor||!window.ClubGroundWorldRecognition)return;const host=document.createElement('section');host.id='gwRecognition';$('gwVisualReport').before(host);recognitionEditor=window.ClubGroundWorldRecognition.editor(host,{data:()=>({doc,payload,world,team}),api,run,message,align:(candidate,d)=>alignDraggedDetection(d,candidate,false),pan:()=>setMode('pan'),imageUrl:m=>visualUrl(m,0),select:id=>renderer?.recognitionSelect(id),details:d=>{const b=d.binding;if(!b){$('gwDetails').textContent='Erkennungsvorschlag ohne bestätigte Gebäudeidentität. Kein neuer Bauplatz und keine neue Anlage.';return;}const r=payload.regions.find(r=>r.id===b.region_id),v=r?.views.find(v=>v.source_id===b.source_id),o=(b.type==='hotspot'?v?.scene.artwork_map?.hotspots:v?.scene[b.type==='slot'?'slots':'objects'])?.find(o=>o.id===b.target_id);if(o)details({region_id:r.id,source_id:v.source_id,revision_id:v.revision_id,canonical_site_id:r.canonical_site_id,meta:r.meta,type:b.type,item:o,calibration:{confirmed:d.status==='accepted'}},$('gwDetails'));},update:()=>renderer?.recognitionUpdate(),adopt:async result=>{doc=clone(result.document);payload=result;mount();mutated();}});}

let livingTools=null;

function livingControls(){if(!livingTools){livingTools=document.createElement('details');livingTools.innerHTML='<summary>Living World · private Simulation</summary><p class="gw-help">Licht-/Wettersimulation; kein Nachweis eines freigegebenen Nachtbildes. Fahrzeuge und Training nur auf geprüfter Geometrie.</p>';for(const [key,label,values]of[['time','Tageszeit',['auto','morning','noon','evening','sunset','dusk','night']],['weather','Wetter',['auto','sun','cloud','rain','storm','snow','fog']],['quality','Grafikstufe',['high','medium','low']]]){const l=document.createElement('label'),input=document.createElement('select');input.dataset.living=key;l.textContent=label;for(const v of values)input.append(new Option(v,v));l.append(input);livingTools.append(l);}for(const [key,text]of[['paused','Animationen pausieren'],['matchday','Spieltagsvorschau']]){const l=document.createElement('label'),input=document.createElement('input');input.type='checkbox';input.dataset.living=key;l.append(input,document.createTextNode(text));livingTools.append(l);}const intensity=document.createElement('input');intensity.type='range';intensity.min=0;intensity.max=2;intensity.step=.1;intensity.dataset.living='intensity';livingTools.append(document.createTextNode('Intensität'),intensity);const note=document.createElement('p');note.id='gwLivingNotice';note.className='gw-help';livingTools.append(note);$('gwWarnings').before(livingTools);livingTools.onchange=()=>{if(!hasMaster())return;const v={};for(const input of livingTools.querySelectorAll('[data-living]'))v[input.dataset.living]=input.type==='checkbox'?input.checked:input.type==='range'?Number(input.value):input.value;doc.composition.master.living=v;renderer.livingUpdate();mutated();};}livingTools.hidden=!hasMaster();const v={time:'noon',weather:'sun',quality:'medium',paused:true,matchday:false,intensity:1,...doc?.composition?.master?.living};for(const input of livingTools.querySelectorAll('[data-living]')){if(input.type==='checkbox')input.checked=v[input.dataset.living];else input.value=v[input.dataset.living];}}

function mount(){

 if(mode.startsWith('draw')){mode='pan';editingConnection=null;}

 payload.document=doc;livingControls();

 renderer=window.ClubGroundWorldRenderer.mount($('gwViewport'),payload,{editor:true,photographic:photoMode,visualAssetUrl:visualUrl,assetUrl:id=>'club-ground-api.php?op=asset&id='+Number(id),onLivingStatus:text=>{if($('gwLivingNotice'))$('gwLivingNotice').textContent=text;},recognitionVisible:()=>recognitionEditor?.visible()!==false,onRecognitionSelect:d=>recognitionEditor?.choose(d.id),onRecognitionBeforeChange:()=>recognitionEditor?.capture(),onRecognitionChange:d=>{alignDraggedDetection(d);mutated();recognitionEditor?.refresh();},onArea:id=>areaDetails(id,$('gwDetails')),onVisualSelect:id=>selectVisual('element/'+id,true),onVisualPlacement:(id,p)=>{const v=doc.composition.elements.find(v=>v.id===id);Object.assign(v.rect,p);v.alignment.confirmed=false;v.alignment.signature='';mutated();selectVisual('element/'+id,false);},onSelect:select,onItem:v=>{select(v.region_id);details(v,$('gwDetails'));},onPlacement:(id,p)=>{if(hasMaster()){const m=doc.composition.master,k=m.rect.width/payload.visual.master.image.width,r=masterFrame(id);r.frame.x=(p.x-m.rect.x)/k;r.frame.y=(p.y-m.rect.y)/k;clearMasterRegion(id);}else doc.regions.find(r=>r.id===id).placement=p;mutated();select(id);},onCamera:c=>{doc.camera=c;mutated();},onConnection:showConnection,onDrawPoint:()=>updateDrawingUi(),onError:text=>message(text,true)});

 ensureRecognitionEditor();recognitionEditor?.refresh();

 $('gwRegions').replaceChildren();for(const r of doc.regions){const button=document.createElement('button');button.type='button';button.textContent=r.name;button.dataset.region=r.id;button.addEventListener('click',()=>select(r.id));$('gwRegions').append(button);}

 for(const id of['gwFrom','gwTo']){$(id).replaceChildren();for(const r of doc.regions){const option=new Option(r.name,r.id);$(id).append(option);}}if(doc.regions[1])$('gwTo').value=doc.regions[1].id;

 $('gwWidth').value=doc.canvas.width;$('gwHeight').value=doc.canvas.height;connectionList();showWarnings(payload.validation);visualReport();bundleReport();masterReport();setMode(mode);select(doc.regions.some(r=>r.id===selected)?selected:doc.regions[0].id);

}

async function load(){

 setMode('pan');

 const serial=++requestSerial;renderer?.destroy();renderer=null;world=null;doc=null;saved=null;payload=null;dirty=false;uncertain=false;$('gwViewport').replaceChildren();for(const id of['gwRegions','gwConnections','gwWarnings','gwSources'])$(id).replaceChildren();$('gwSelected').textContent='Bereich auswählen';$('gwDetails').textContent='Kein Element ausgewählt.';$('gwProperties').hidden=true;controls();message('Gespeicherte Welt und unveränderte Quellen werden geprüft …');const data=await api('read');if(serial!==requestSerial)return;

 if(!data)throw Error('Für diesen Verein besteht noch keine Masterkarte. Hier wird keine Welt und kein Standort automatisch angelegt.');

 const composed=await api('compose');if(serial!==requestSerial)return;

 // A concurrent save between the two reads must not mix a new layout with an old version token.

 if(JSON.stringify(composed.document)!==JSON.stringify(data.document))throw Error('Welt wurde während des Ladens verändert. Erneut laden.');

 visualAssets=await api('visual_assets');bundle=await api('bundle_manifest');world=data;doc=clone(data.document);saved=clone(doc);payload=composed;dirty=false;uncertain=false;editingConnection=null;mount();controls();message('Weltentwurf geladen. '+(world.published_revision_id?'Veröffentlichte Revision #'+world.published_revision_id+' bleibt aktiv.':'Nicht veröffentlicht.'));

}

async function open(){

 if(window.ClubGroundSourceEditorPending?.()){const text='Im Standort-Editor sind noch Änderungen, Uploads oder Speicheraktionen offen. Bitte dort zuerst bewusst speichern oder verwerfen, dann die Masterkarte öffnen.';const box=$('geMessage');if(box){box.hidden=false;box.textContent=text;box.classList.add('is-error');}else{dialog.showModal();message(text,true);}return;}

 const next=Number($('geTeam')?.value);if(!next){message('Zuerst einen Verein auswählen.',true);dialog.showModal();return;}

 if(team!==next&&dirty&&!confirm('Ungespeicherte Weltänderungen verwerfen und den anderen Verein laden?'))return;

 const reload=team!==next||!doc;team=next;dialog.showModal();if(reload)await run(load);

}

$('geWorldOpen')?.addEventListener('click',()=>{open().catch(e=>message(e.message,true));});

$('gwCheck').addEventListener('click',()=>run(async()=>{const result=await api('compose',{document:doc});payload=result;showWarnings(result.validation);visualReport();masterReport();message('Integrität und Weltgeometrie geprüft. '+result.validation.warnings.length+' offene Hinweise. Keine Veröffentlichung freigegeben.');}));

$('gwSave').addEventListener('click',()=>run(async()=>{

 if(mode.startsWith('draw')&&renderer?.drawing().length)throw Error('Temporäre Zeichnung zuerst übernehmen oder abbrechen. Nicht übernommene Punkte werden nicht gespeichert.');

 if(uncertain)throw Error('Speicherstatus unklar. Zuerst den Serverstand neu laden.');

 const result=await api('compose',{document:doc});showWarnings(result.validation);message('Prüfung bestanden; Weltentwurf wird gespeichert …');

 let response;try{response=await api('layout_save',{version:Number(world.edit_version),document:doc});}catch(e){if(!e.status||e.status>=500){uncertain=true;e.message+=' Speicherstatus unklar: vor weiterem Speichern den Serverstand laden.';}else if(e.status===409){uncertain=true;e.message='Versionskonflikt: Lokale Änderungen bleiben erhalten. Serverstand ausdrücklich neu laden. '+e.message;}throw e;}

 world.edit_version=response.edit_version;saved=clone(response.validation.document);doc=clone(saved);payload=result;payload.document=doc;payload.validation=response.validation;dirty=false;mount();message('Weltentwurf gespeichert · Version '+world.edit_version+(response.saved_revision_id?' · Weltrevision #'+response.saved_revision_id:' · keine neue Revision nötig')+(world.published_revision_id?'. Bestehende Veröffentlichung bleibt unverändert.':'. Nicht veröffentlicht.'));

}));

$('gwRestore').addEventListener('click',()=>{if(!saved)return;if(dirty&&!confirm('Ungespeicherte Weltänderungen verwerfen? Quellen bleiben erhalten.'))return;run(async()=>{const result=await api('compose',{document:saved});doc=clone(saved);payload=result;dirty=false;editingConnection=null;mount();controls();message('Letzten geladenen/gespeicherten Weltstand lokal wiederhergestellt. Keine Serveränderung.');});});

$('gwReload').addEventListener('click',()=>{if(dirty&&!confirm('Lokale Weltänderungen verwerfen und aktuellen Serverstand laden?'))return;run(load);});

$('gwApply').addEventListener('click',()=>{if(!doc||!selected)return;if(hasMaster()){message('Bildbereich über den Kalibrierungsrahmen bearbeiten. Alte Quellplatzierung bleibt erhalten.');return;}const p={...doc.regions.find(r=>r.id===selected).placement,configured:true,x:formNumber($('gwX').value),y:formNumber($('gwY').value),scale:formNumber($('gwScale').value),rotation:formNumber($('gwRotation').value),z:formNumber($('gwZ').value),visible:$('gwVisible').checked};if(![p.x,p.y,p.scale,p.rotation,p.z].every(Number.isFinite)||p.x<0||p.x>doc.canvas.width||p.y<0||p.y>doc.canvas.height||p.scale<.05||p.scale>16||Math.abs(p.rotation)>180||Math.abs(p.z)>1000){message('Ungültige Position, Drehung oder Skalierung.',true);return;}doc.regions.find(r=>r.id===selected).placement=p;renderer.update(doc);renderer.select(selected);mutated();});

$('gwStage').addEventListener('click',()=>{for(const r of doc.regions){if(r.placement.configured)continue;const p=renderer.position(r.id);delete p.staged;r.placement={...p,configured:true};}renderer.update(doc);select(selected);mutated();});

$('gwBounds').addEventListener('click',()=>{const width=formNumber($('gwWidth').value),height=formNumber($('gwHeight').value);if(!Number.isFinite(width)||!Number.isFinite(height)||width<512||height<256||width>65536||height>65536){message('Ungültige Weltgrenzen.',true);return;}doc.canvas={width,height};payload.document=doc;mount();mutated();});

for(const[id,m]of[['gwPan','pan'],['gwMove','move'],['gwRoad','draw-road'],['gwFootpath','draw-footpath']])$(id).addEventListener('click',()=>setMode(m));

$('gwPointUndo').addEventListener('click',()=>{renderer?.undoPoint();updateDrawingUi();});

$('gwCancelDrawing').addEventListener('click',()=>{const n=renderer?.drawing().length||0;setMode('pan');message((n?'Zeichnen abgebrochen: '+n+' temporäre Punkte entfernt.':'Zeichnen beendet: keine temporären Punkte mehr aktiv.')+' Übernommene Bereichsgrenzen, Hotspots und Bauplätze bleiben unverändert. Zum Ausblenden die Ebenenschalter verwenden.');});

$('gwFinish').addEventListener('click',()=>{if(hasMaster()){message('Vorhandene Verbindungen bleiben gespeichert. Neue Bildrouten benötigen eine eigene geprüfte Kalibrierung.',true);return;}

 if(!['draw-road','draw-footpath'].includes(mode)){message('Zuerst Straße oder Fußweg zeichnen wählen; Masken separat übernehmen.',true);return;}const points=renderer.drawing(),from=$('gwFrom').value,to=$('gwTo').value,width=formNumber($('gwConnectionWidth').value),name=$('gwConnectionName').value.trim();if(points.length<2||from===to||!name||!Number.isFinite(width)||width<2||width>120){message('Mindestens zwei Punkte, zwei unterschiedliche Bereiche, Name und gültige Breite erforderlich.',true);return;}

 const anchors=[['from',from,points[0]],['to',to,points.at(-1)]],ends={};for(const[key,id,p]of anchors){const local=renderer.toLocal(id,p),b=payload.regions.find(r=>r.id===id).views[0].viewport;if(local.x<b.x||local.y<b.y||local.x>b.x+b.width||local.y>b.y+b.height){message('Start- und Endpunkt müssen in den ausgewählten Bereichen auf deren primärer Kartenfläche liegen.',true);return;}ends[key]={region_id:id,...local};}

 const connection={id:editingConnection||'link_'+crypto.randomUUID().replaceAll('-',''),name,type:mode==='draw-road'?'road':'footpath',width,...ends,points:points.slice(1,-1),reviewed:false};const index=doc.connections.findIndex(c=>c.id===connection.id);if(index<0)doc.connections.push(connection);else doc.connections[index]=connection;editingConnection=null;renderer.update(doc);connectionList();setMode('pan');mutated();

});

const connectionApply=document.createElement('button');connectionApply.type='button';connectionApply.id='gwConnectionApply';connectionApply.textContent='Verbindungseigenschaften übernehmen';$('gwFinish').after(connectionApply);connectionApply.addEventListener('click',()=>{const c=doc?.connections.find(c=>c.id===editingConnection),name=$('gwConnectionName').value.trim(),width=formNumber($('gwConnectionWidth').value);if(!c||!name||width<2||width>120||!Number.isFinite(width)){message('Zuerst eine vorhandene Verbindung auswählen und gültige Eigenschaften eingeben.',true);return;}c.name=name;c.width=width;renderer.update(doc);connectionList();mutated();});

const newConnection=document.createElement('button');newConnection.type='button';newConnection.id='gwNewConnection';newConnection.textContent='Neue Verbindung';$('gwRoad').before(newConnection);newConnection.addEventListener('click',()=>{editingConnection=null;$('gwConnectionName').value='Neue Verbindung';setMode('pan');message('Neue Verbindung: Start- und Zielbereich wählen, dann Straße oder Fußweg zeichnen.');});

for(const[id,action]of[['gwZoomOut',()=>renderer?.zoom(.8)],['gwZoomIn',()=>renderer?.zoom(1.25)],['gwFit',()=>renderer?.fit(undefined,true)],['gwFocus',()=>renderer?.fit(selected,true)]])$(id).addEventListener('click',action);

$('gwPreview').addEventListener('click',()=>run(async()=>{const data=await api('compose',{document:doc});$('gwVisualPreviewReport').textContent=visualSummary(data.visual);$('gwPreviewDialog').showModal();preview=window.ClubGroundWorldRenderer.mount($('gwPreviewViewport'),data,{editor:false,photographic:true,visualAssetUrl:visualUrl,assetUrl:id=>'club-ground-api.php?op=asset&id='+Number(id),onArea:id=>areaDetails(id,$('gwPreviewDetails')),onItem:v=>details(v,$('gwPreviewDetails')),onError:text=>{$('gwPreviewDetails').textContent=text;}});preview.fit();}));

$('gwPreviewFit').addEventListener('click',()=>preview?.fit());$('gwPreviewOut').addEventListener('click',()=>preview?.zoom(.8));$('gwPreviewIn').addEventListener('click',()=>preview?.zoom(1.25));$('gwPreviewDialog').addEventListener('close',()=>{preview?.destroy();preview=null;});

document.querySelectorAll('[data-gw-close]').forEach(b=>b.addEventListener('click',()=>$(b.dataset.gwClose).close()));

function visualSummary(v){if(!v)return 'Bildkomposition noch nicht geprüft.';if(v.master)return 'Private Gesamtgrafik · '+v.master.image.width+' × '+v.master.image.height+' · '+v.master.markers.filter(h=>h.type==='slot'&&!h.points.length).length+' Bauplatzpositionen offen · '+v.issues.length+' offene Kalibrierungs-/Freigabehinweise.';return 'Private Bildkomposition · '+(v.missing_assets.length?v.missing_assets.map(m=>m.name+': Grafik fehlt').join(' · '):'Alle Bereichsbilder vorhanden; visuelle Gesamtabnahme ausstehend')+' · '+v.issues.length+' offene Prüfungen. Keine fertige Managerwelt.';}

function visualReport(){const box=$('gwVisualReport');box.replaceChildren();const p=document.createElement('p');p.textContent=visualSummary(payload.visual);box.append(p);const checks=document.createElement('details'),checkTitle=document.createElement('summary');checkTitle.textContent='Alle offenen Bild- und Freigabeprüfungen anzeigen';checks.append(checkTitle);for(const text of payload.visual?.issues||[]){const line=document.createElement('p');line.textContent=text;checks.append(line);}box.append(checks);$('gwVisualElements').replaceChildren();for(const r of doc.regions){const b=document.createElement('button');b.type='button';b.textContent=r.name+' · Bild / Maske';b.addEventListener('click',()=>selectVisual('region/'+r.id,true));$('gwVisualElements').append(b);}const landscape=document.createElement('details'),summary=document.createElement('summary');summary.textContent='Landschaftsausschnitte einzeln bearbeiten';landscape.append(summary);for(const v of doc.composition?.elements||[]){const b=document.createElement('button');b.type='button';b.textContent=v.name;b.addEventListener('click',()=>selectVisual('element/'+v.id,true));(v.id.startsWith('bayern20_wood_')?landscape:$('gwVisualElements')).append(b);}if(landscape.children.length>1)$('gwVisualElements').append(landscape);}

function currentVisual(){const[type,id]=visualKey.split('/');return(type==='region'?doc.composition?.regions.find(v=>v.region_id===id):doc.composition?.elements.find(v=>v.id===id))||payload.visual?.images.find(v=>type==='region'?v.region_id===id:v.id===id);}

function selectVisual(key,expand){visualKey=key;const[type,id]=key.split('/'),v=currentVisual(),region=doc.regions.find(r=>r.id===id),inherited=type==='region'&&payload.regions.find(r=>r.id===id).views[0].mode==='artwork';$('gwVisualTitle').textContent=type==='region'?region.name:'Übergang / Landschaft';$('gwVisualForm').open=expand||$('gwVisualForm').open;$('gwVAsset').replaceChildren(new Option('Bild auswählen',''));for(const a of visualAssets)$('gwVAsset').append(new Option(a.name+' · #'+a.id,a.id));$('gwVAsset').value=v?.asset_id||'';$('gwVAsset').disabled=inherited;$('gwVFile').disabled=inherited;$('gwVUpload').disabled=inherited;$('gwVRole').value=type==='region'?'region':v?.role||'transition';$('gwVRole').disabled=type==='region';$('gwVWorldOnly').hidden=type==='region';$('gwVName').value=v?.name||region?.name||'Neuer Übergang';

 const rect=v?.rect||{x:200,y:200,width:500,height:300};for(const k of['x','y','width','height']){$('gwV'+k[0].toUpperCase()+k.slice(1)).value=rect[k];$('gwV'+k[0].toUpperCase()+k.slice(1)).disabled=inherited;}

 for(const k of['rotation','z','opacity'])$('gwV'+k[0].toUpperCase()+k.slice(1)).value=v?.[k]??(k==='z'?-10:k==='opacity'?1:0);$('gwVVisible').checked=v?.visible??true;

 for(const k of['top','right','bottom','left'])$('gwV'+k[0].toUpperCase()+k.slice(1)).value=(v?.mask[k]||0)*100;$('gwVPolygon').value=JSON.stringify(v?.mask.polygon||[]);$('gwVCrop').value=v?.crop?JSON.stringify(v.crop):'';$('gwVCrop').disabled=inherited;

 for(const k of['brightness','contrast','saturation'])$('gwV'+k[0].toUpperCase()+k.slice(1)).value=v?.tone[k]??1;

 $('gwVRightsNote').value=v?.rights.note||'';$('gwVRights').checked=v?.rights.confirmed||false;$('gwVAlignmentNote').value=v?.alignment.note||'';$('gwVAlignment').checked=v?.alignment.confirmed||false;

 const locked=payload.visual?.images.find(n=>n.asset_id===formNumber($('gwVAsset').value))?.rights_locked;$('gwVRights').disabled=!!locked;$('gwVRightsLock').textContent=locked?'Quellenrechte sind gesperrt und werden hier nicht umgangen.':'';

 const b=type==='region'?payload.regions.find(r=>r.id===id).views[0].viewport:null;$('gwVFrame').textContent=inherited?'Originale Standort-PNG und Bildrechteck sind fest gebunden. Nur nicht destruktive Masken/Farbparameter sind editierbar.':b?`Lokaler Bereichsrahmen: x ${b.x.toFixed(1)}, y ${b.y.toFixed(1)}, ${b.width.toFixed(1)} × ${b.height.toFixed(1)}. Bildzuordnung ist ohne manuelle Prüfung unbestätigt.`:'Weltkoordinaten; Bildvorlage mit passender Perspektive und Lichtwirkung erforderlich.';

}

function formRect(){return Object.fromEntries(['x','y','width','height'].map(k=>[k,formNumber($('gwV'+k[0].toUpperCase()+k.slice(1)).value)]));}

function clearVisualProofs(rights=false){$('gwVAlignment').checked=false;if(rights)$('gwVRights').checked=false;}

function visualFit(){$('gwVCrop').value='';const a=visualAssets.find(a=>Number(a.id)===formNumber($('gwVAsset').value));if(!a)return;const[type,id]=visualKey.split('/'),b=type==='region'?payload.regions.find(r=>r.id===id).views[0].viewport:{x:200,y:200,width:1000,height:1000},s=Math.min(b.width/a.width,b.height/a.height,1);$('gwVX').value=b.x;$('gwVY').value=b.y;$('gwVWidth').value=a.width*s;$('gwVHeight').value=a.height*s;clearVisualProofs(true);const locked=payload.visual.images.some(v=>v.sha256===a.sha256&&v.rights_locked);$('gwVRights').disabled=locked;$('gwVRightsLock').textContent=locked?'Rechte dieser Quellen-PNG bleiben gesperrt.':'';}

$('gwPhotoMode').addEventListener('change',()=>{setMode('pan');photoMode=$('gwPhotoMode').checked;mount();message(photoMode?'Bildkomposition: Fehlende Assets bleiben ausdrücklich offen.':'Technische Prüfansicht: OSM ist kein fertiger visueller Ersatz.');});

$('gwVisualNew').addEventListener('click',()=>{selectVisual('element/image_'+crypto.randomUUID().replaceAll('-',''),true);});$('gwVAsset').addEventListener('change',visualFit);

for(const field of $('gwVisualForm').querySelectorAll('input,textarea,select'))if(!['gwVRights','gwVAlignment'].includes(field.id))field.addEventListener('input',()=>clearVisualProofs(['gwVAsset','gwVRightsNote','gwVFile'].includes(field.id)));

$('gwVWidth').addEventListener('change',()=>{const a=visualAssets.find(a=>Number(a.id)===formNumber($('gwVAsset').value));if(a){try{const c=$('gwVCrop').value.trim()?JSON.parse($('gwVCrop').value):a;$('gwVHeight').value=formNumber($('gwVWidth').value)*c.height/c.width;}catch{}};});$('gwVHeight').addEventListener('change',()=>{const a=visualAssets.find(a=>Number(a.id)===formNumber($('gwVAsset').value));if(a){try{const c=$('gwVCrop').value.trim()?JSON.parse($('gwVCrop').value):a;$('gwVWidth').value=formNumber($('gwVHeight').value)*c.width/c.height;}catch{}};});

$('gwVApply').addEventListener('click',()=>run(async()=>{

 const key=visualKey,[type,id]=key.split('/'),asset=visualAssets.find(a=>Number(a.id)===formNumber($('gwVAsset').value));if(!asset)throw Error('Ein vorhandenes oder neu hochgeladenes Bild auswählen.');

 const wantedRights=$('gwVRights').checked,wantedAlignment=$('gwVAlignment').checked,rect=formRect(),mask={polygon:JSON.parse($('gwVPolygon').value)};for(const k of['top','right','bottom','left'])mask[k]=formNumber($('gwV'+k[0].toUpperCase()+k.slice(1)).value)/100;const tone=Object.fromEntries(['brightness','contrast','saturation'].map(k=>[k,formNumber($('gwV'+k[0].toUpperCase()+k.slice(1)).value)]));

 const v={asset_id:Number(asset.id),sha256:asset.sha256,rect,mask,tone,rights:{confirmed:false,signature:'',note:$('gwVRightsNote').value},alignment:{confirmed:false,signature:'',note:$('gwVAlignmentNote').value}};

 if($('gwVCrop').value.trim())v.crop=JSON.parse($('gwVCrop').value);if(type==='region')v.region_id=id;else Object.assign(v,{id,name:$('gwVName').value,role:$('gwVRole').value,rotation:formNumber($('gwVRotation').value),z:formNumber($('gwVZ').value),opacity:formNumber($('gwVOpacity').value),visible:$('gwVVisible').checked});

 const candidate=clone(doc);candidate.composition??={regions:[],elements:[]};const list=type==='region'?'regions':'elements';candidate.composition[list]=candidate.composition[list].filter(n=>type==='region'?n.region_id!==id:n.id!==id);candidate.composition[list].push(v);

 let result=await api('compose',{document:candidate});if(wantedRights||wantedAlignment){const signatures=result.visual.expected_signatures[key],normalized=result.document.composition[list].find(n=>type==='region'?n.region_id===id:n.id===id);if(wantedRights){normalized.rights.confirmed=true;normalized.rights.signature=signatures.rights;}if(wantedAlignment){normalized.alignment.confirmed=true;normalized.alignment.signature=signatures.alignment;}result=await api('compose',{document:result.document});}

 doc=clone(result.document);payload=result;mount();selectVisual(key,true);mutated();message('Bildkomposition lokal übernommen. Fehlende Assets/Freigaben bleiben offen. Weltentwurf separat speichern.');

}));

$('gwVRemove').addEventListener('click',()=>run(async()=>{const[type,id]=visualKey.split('/'),candidate=clone(doc);if(candidate.composition){const list=type==='region'?'regions':'elements';candidate.composition[list]=candidate.composition[list].filter(v=>type==='region'?v.region_id!==id:v.id!==id);}const result=await api('compose',{document:candidate});doc=clone(result.document);payload=result;mount();mutated();}));

$('gwVUpload').addEventListener('click',()=>run(async()=>{const file=$('gwVFile').files[0];if(!file||file.size>Math.min(8388608,Number(root.dataset.uploadLimit)||8388608))throw Error('PNG bis zum PHP-Uploadlimit, höchstens 8 MB, auswählen.');const form=new FormData();form.set('op','upload');form.set('csrf',root.dataset.csrf);form.set('site_id',String(doc.regions[0].canonical_site_id));form.set('kind','image');form.set('name',file.name);form.set('image',file);const response=await fetch('club-ground-api.php',{method:'POST',credentials:'same-origin',body:form});let data;try{data=await response.json();}catch{throw Error('Upload ohne gültige Antwort: PHP-Uploadlimits, Sitzung und Serverprotokoll prüfen. Nicht blind wiederholen.');}if(!response.ok||!data.ok)throw Error(data.error||'Bildimport fehlgeschlagen');visualAssets=await api('visual_assets');const key=visualKey;selectVisual(key,true);$('gwVAsset').value=String(data.data.asset_id);visualFit();message('Neues, ungeprüftes Bildasset #'+data.data.asset_id+' angelegt. Keine Quelle überschrieben; noch nicht der Welt zugeordnet.');}));

$('gwVMaskDraw').addEventListener('click',()=>{if(!currentVisual()){message('Bild zuerst in der Komposition übernehmen.',true);return;}setMode('draw-mask');});

$('gwVMaskTake').addEventListener('click',()=>{try{if(mode!=='draw-mask')throw Error('Zuerst die Bildmaske zeichnen.');const v=currentVisual(),points=renderer.drawing();if(!v||points.length<3)throw Error('Mindestens drei Maskenpunkte auf dem übernommenen Bild setzen.');const[type,id]=visualKey.split('/'),polygon=points.map(p=>{const q=type==='region'?renderer.toLocal(id,p):window.ClubGroundWorldRenderer.toLocal(p,{x:v.rect.x,y:v.rect.y,scale:1,rotation:v.rotation});const x=(q.x-(type==='region'?v.rect.x:0))/v.rect.width,y=(q.y-(type==='region'?v.rect.y:0))/v.rect.height;if(x<0||x>1||y<0||y>1)throw Error('Maskenpunkte müssen innerhalb des Bildrechtecks liegen.');return{x,y};});$('gwVPolygon').value=JSON.stringify(polygon);clearVisualProofs();setMode('pan');message('Maskenpunkte erfasst. Mit „Bildkomposition übernehmen“ anwenden.');}catch(e){message(e.message,true);}});



function bundleReport(){const available=bundle?.id==='bayern-master20';$('gwBundleImport').disabled=$('gwBundlePrepare').disabled=!available;$('gwBundleInfo').textContent=available?'Bestehende Welt bearbeiten. Campus oben links, Arena oben rechts, Training unten. Vorhandene Assets verwenden; kompakte Überlappung ohne Waldkacheln. Straßenanschlüsse/Perspektive bleiben ungeprüft.':'Kein vorbereitetes Bildpaket für diesen Verein.';$('gwReferences').replaceChildren();for(const r of doc.composition?.references||[]){const b=document.createElement('button');b.type='button';b.textContent=r.name;b.onclick=()=>{referenceDialog.querySelector('img').src=visualUrl(r,1024);referenceDialog.showModal();};$('gwReferences').append(b);}}

$('gwBundleImport').onclick=()=>run(async()=>{if(dirty)throw Error('Lokale Änderungen zuerst speichern oder bewusst wiederherstellen.');if(!confirm('Vier Originalbilder als private Arbeitsassets importieren? Gleiche vorhandene Bildhashes werden wiederverwendet. Keine Weltrevision und keine Veröffentlichung.'))return;const result=await api('bundle_import',{version:Number(world.edit_version)});visualAssets=await api('visual_assets');message(result.created+' Bilder neu, '+result.reused+' wiederverwendet. Welt unverändert. Nun Anordnung vorbereiten.');});

$('gwBundlePrepare').onclick=()=>run(async()=>{if(dirty)throw Error('Lokale Änderungen zuerst speichern oder bewusst wiederherstellen.');const result=await api('bundle_prepare',{version:Number(world.edit_version)});if(!confirm('3.0 als UNGESPEICHERTEN grafischen Arbeitsstand ansehen? Die drei Bereiche werden kompakter angeordnet und Farben/Masken angepasst. Alte automatische Waldkacheln und die lose Straßenzeile werden ausgeblendet, nicht gelöscht. Die PNG-Dateien bleiben unverändert. Straßenanschlüsse sind noch nicht fertig. Keine Veröffentlichung oder Rechtebestätigung.'))return;doc=clone(result.document);payload=result;photoMode=true;$('gwPhotoMode').checked=true;editingPhotoHotspot=null;mount();renderer.fit();mutated();message('Grafischer Arbeitsstand 3.0 lokal vorbereitet: keine wiederholten Waldkacheln. Perspektiven und Straßenanschlüsse weiterhin offen. Unveröffentlicht; separat speichern.');});

function photoTargets(){if(!doc||!selected)return;const region=payload.regions.find(r=>r.id===selected);$('gwHotTarget').replaceChildren();for(const view of region.views)for(const type of (hasMaster()?['object','slot','hotspot']:['object','slot']))for(const o of (type==='hotspot'?(view.scene.artwork_map?.hotspots||[]):view.scene[type==='object'?'objects':'slots'])){if(type==='object'&&!hasMaster()&&o.kind!=='building'&&o.geo?.category!=='building')continue;const value={source_id:view.source_id,type,target_id:o.id};$('gwHotTarget').append(new Option((type==='slot'?'Bauplatz: ':'Objekt: ')+(o.name||o.id)+' · '+view.source_id,JSON.stringify(value)));}$('gwPhotoHotspots').replaceChildren();for(const h of doc.composition?.hotspots?.filter(h=>h.region_id===selected)||[]){const row=document.createElement('div'),edit=document.createElement('button'),remove=document.createElement('button');edit.type=remove.type='button';edit.textContent=h.name;edit.onclick=()=>{editingPhotoHotspot=h.id;$('gwHotName').value=h.name;$('gwHotTarget').value=JSON.stringify({source_id:h.source_id,type:h.type,target_id:h.target_id});message('Markierung ausgewählt. Zum Ändern neu zeichnen; Quelle bleibt unverändert.');};remove.textContent='Entfernen';remove.onclick=()=>run(async()=>{const c=clone(doc);c.composition.hotspots=c.composition.hotspots.filter(v=>v.id!==h.id);await adoptComposition(c);});row.append(edit,remove);$('gwPhotoHotspots').append(row);}}

async function adoptComposition(candidate){const result=await api('compose',{document:candidate});doc=clone(result.document);payload=result;mount();mutated();}

$('gwHotDraw').onclick=()=>{if(hasMaster()){if(!$('gwHotTarget').value){message('Vorhandenes Quellelement auswählen.',true);return;}$('gwMMarkerConfirmed').checked=false;setMode('draw-hotspot');return;}if(!payload.visual.images.some(v=>v.region_id===selected)){message('Bereich benötigt zuerst eine Bildzuordnung.',true);return;}if(!$('gwHotTarget').value){message('Ein vorhandenes Quellobjekt auswählen.',true);return;}setMode('draw-hotspot');};

$('gwHotTake').onclick=()=>run(async()=>{if(mode!=='draw-hotspot')throw Error('Zuerst „Bild-Hotspot zeichnen“ aktivieren.');if(hasMaster())return takeMasterMarker();const target=JSON.parse($('gwHotTarget').value||'null'),points=renderer.drawing().map(p=>renderer.toLocal(selected,p));if(!target||points.length<3)throw Error('Quellobjekt auswählen und mindestens drei Bildpunkte setzen.');const image=payload.visual.images.find(v=>v.region_id===selected),signature=payload.visual.expected_signatures['region/'+selected].image_binding;if(!image||!signature)throw Error('Bildbindung fehlt.');const h={id:editingPhotoHotspot||'photo_'+crypto.randomUUID().replaceAll('-',''),name:$('gwHotName').value.trim()||$('gwHotTarget').selectedOptions[0].textContent,region_id:selected,...target,points,image_signature:signature};const c=clone(doc);c.composition??={regions:[],elements:[]};c.composition.hotspots=(c.composition.hotspots||[]).filter(v=>v.id!==h.id);c.composition.hotspots.push(h);await adoptComposition(c);editingPhotoHotspot=null;setMode('pan');});



document.addEventListener('keydown',e=>{if((dialog.open||$('gwPreviewDialog').open)&&(e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='s'){e.preventDefault();e.stopImmediatePropagation();if(referenceDialog.open)return;if(!$('gwPreviewDialog').open&&!$('gwSave').disabled)$('gwSave').click();}});

for(const [id,value]of [['gwMBoundaryDraw','draw-master-boundary'],['gwHotDraw','draw-hotspot'],['gwVMaskDraw','draw-mask']]){$(id).dataset.gwMode=value;$(id).setAttribute('aria-pressed','false');}

dialog.addEventListener('close',()=>setMode('pan'));

dialog.addEventListener('cancel',e=>{if(busy)e.preventDefault();});

if(window.ClubGroundWorldGenerator)window.ClubGroundWorldGenerator.mount({dialog,entry:$('geWorldOpen'),open,reload:()=>run(load),data:()=>({doc,payload,world,team}),api,imageUrl:v=>visualUrl(v,0),adopt:async result=>{doc=clone(result.document);payload=result;photoMode=true;$('gwPhotoMode').checked=true;mount();mutated();}});

window.addEventListener('beforeunload',e=>{if(dirty){e.preventDefault();e.returnValue='';}});controls();dialog.dataset.worldReady='1';

})();

