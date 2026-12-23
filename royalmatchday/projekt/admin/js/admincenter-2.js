(function(){'use strict';
const context=document.getElementById('ac-context');if(!context)return;const ctx=JSON.parse(context.textContent),prefs=ctx.preferences||{},modules=ctx.modules||[],body=document.body;let saveTimer,toastTimer;
const $=(s,r=document)=>r.querySelector(s),all=(s,r=document)=>[...r.querySelectorAll(s)];
const toast=text=>{const el=$('#ac-toast');el.textContent=text;el.hidden=false;clearTimeout(toastTimer);toastTimer=setTimeout(()=>el.hidden=true,4000);};
async function post(action,data){const form=new URLSearchParams({...data,csrf:ctx.csrf});const r=await fetch('index.php?ac_action='+action,{method:'POST',credentials:'same-origin',body:form});const payload=await r.json();if(!r.ok||payload.error)throw Error(payload.error||'Speichern fehlgeschlagen.');return payload;}
let pendingPreferences={},preferenceRequest=Promise.resolve();
window.acSavePreference=changes=>{
 Object.assign(prefs,changes);
 Object.assign(pendingPreferences,changes);
 clearTimeout(saveTimer);
 saveTimer=setTimeout(()=>{
  const payload=JSON.stringify(pendingPreferences);
  pendingPreferences={};
  preferenceRequest=preferenceRequest.then(()=>post('preferences',{payload})).catch(error=>toast(error.message));
 },350);
};

const sidebar=$('#ac-sidebar'),menuButton=$('#ac-mobile-menu'),mobileLayout=matchMedia('(max-width: 900px)');
const scrollKey='rmd-admin-sidebar-'+body.dataset.adminId;
function saveSidebarScroll(){
 try{sessionStorage.setItem(scrollKey,String(sidebar.scrollTop));}catch(error){}
}
function restoreSidebarScroll(){
 try{sidebar.scrollTop=Number(sessionStorage.getItem(scrollKey)||0);}catch(error){}
}
function mobile(open,{focus=true}={}){
 body.classList.toggle('ac-mobile-open',open);
 menuButton.setAttribute('aria-expanded',String(open));
 menuButton.setAttribute('aria-label',open?'Navigation schließen':'Navigation öffnen');
 $('#ac-scrim').hidden=!open;
 $('#ac-main').inert=open;
 if(open){
  restoreSidebarScroll();
  const current=$('.ac-nav-main li.is-active a,.ac-nav-main .ac-nav-area-link[aria-current="page"]',sidebar);
  if(current){
   const view=sidebar.getBoundingClientRect(),link=current.getBoundingClientRect();
   const visibleTop=view.top+$('#ac-close-menu').closest('.ac-mobile-nav-head').offsetHeight+10;
   if(link.top<visibleTop)sidebar.scrollTop-=visibleTop-link.top;
   if(link.bottom>view.bottom-12)sidebar.scrollTop+=link.bottom-view.bottom+12;
  }
  if(focus)$('#ac-close-menu').focus({preventScroll:true});
 }else if(focus&&mobileLayout.matches){
  menuButton.focus({preventScroll:true});
 }
}
menuButton.addEventListener('click',()=>mobile(!body.classList.contains('ac-mobile-open')));
$('#ac-scrim').addEventListener('click',()=>mobile(false));
$('#ac-close-menu').addEventListener('click',()=>mobile(false));
mobileLayout.addEventListener('change',()=>mobile(false,{focus:false}));
sidebar.addEventListener('scroll',saveSidebarScroll,{passive:true});
sidebar.addEventListener('click',event=>{
 if(event.target.closest('a')&&!event.metaKey&&!event.ctrlKey&&!event.shiftKey&&!event.altKey){
  saveSidebarScroll();
  if(body.classList.contains('ac-mobile-open'))mobile(false,{focus:false});
 }
});
restoreSidebarScroll();
body.classList.toggle('ac-collapsed',!!prefs.collapsed);
$('#ac-collapse-menu').addEventListener('click',()=>{
 body.classList.toggle('ac-collapsed');
 window.acSavePreference({collapsed:body.classList.contains('ac-collapsed')});
});
// The shared details name supplies exclusivity in current browsers. This listener covers older browsers.
for(const group of all('.ac-nav-main,.ac-nav-section',sidebar)){
 group.addEventListener('toggle',()=>{
  if(!group.open)return;
  for(const sibling of group.parentElement.children){
   if(sibling!==group&&sibling.matches('details')&&sibling.getAttribute('name')===group.getAttribute('name')){
    sibling.open=false;
   }
  }
 });
 group.querySelector('summary').addEventListener('click',()=>{
  if(body.classList.contains('ac-collapsed')&&!mobileLayout.matches){
   body.classList.remove('ac-collapsed');
   window.acSavePreference({collapsed:false});
  }
 });
}
function favoriteUI(){for(const btn of all('[data-favorite]')){const on=ctx.favorites.includes(btn.dataset.favorite);btn.classList.toggle('is-on',on);btn.setAttribute('aria-pressed',String(on));}const list=$('#ac-favorites-list');list.replaceChildren();for(const key of ctx.favorites){const p=modules.find(x=>x.key===key);if(!p)continue;const li=document.createElement('li');li.className='ac-nav-item';const a=document.createElement('a');a.href=p.url;a.textContent=p.title;li.append(a);const btn=document.createElement('button');btn.type='button';btn.className='ac-star is-on';btn.textContent='★';btn.dataset.favorite=key;btn.title='Aus Favoriten entfernen';li.append(btn);list.append(li);}$('.ac-empty-favorites').hidden=ctx.favorites.length>0;const dashboardFavorites=$('#ac-dashboard-favorites');if(dashboardFavorites){dashboardFavorites.replaceChildren(...[...list.children].map(child=>child.cloneNode(true)));$('#ac-dashboard-favorites-empty').hidden=ctx.favorites.length>0;}}
document.addEventListener('click',async e=>{const btn=e.target.closest('[data-favorite]');if(!btn)return;btn.disabled=true;try{const out=await post('favorite',{key:btn.dataset.favorite});ctx.favorites=out.favorites;favoriteUI();toast('Favoriten aktualisiert.');}catch(err){toast(err.message);}finally{btn.disabled=false;}});
const search=$('#ac-search'),results=$('#ac-search-results');let searchLinks=[];const normalize=s=>String(s||'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase().replace(/ß/g,'ss');
function searchResult(){const term=normalize(search.value).trim(),words=term.split(/\s+/);results.replaceChildren();searchLinks=[];if(!term){results.hidden=true;search.setAttribute('aria-expanded','false');return;}
const items=modules.filter(p=>words.every(w=>normalize([p.title,p.description,p.section,p.id,p.areaTitle,p.hubTitle,p.tabTitle,...(p.keywords||[])].join(' ')).includes(w))).slice(0,12);const settings=(ctx.settings||[]).filter(p=>words.every(w=>normalize(p.title+' '+p.description+' '+p.id+' '+p.category).includes(w))).slice(0,12);
const areas=(ctx.areas||[]).filter(p=>words.every(w=>normalize([p.title,p.description,p.areaTitle].join(' ')).includes(w)));
for(const [title,rows,isSetting] of [['Verwaltungsbereiche',areas,false],['Verwaltungsseiten',items,false],['Einstellungen',settings,true]]){if(!rows.length)continue;const h=document.createElement('h3');h.textContent=title;results.append(h);for(const p of rows){const a=document.createElement('a');a.href=isSetting?'index.php?site=all_settings&ac_setting='+encodeURIComponent(p.id):p.url;a.textContent=p.tabTitle||p.title;const sub=document.createElement('small');sub.textContent=isSetting?'Einstellung · '+p.category:[...new Set([p.areaTitle,p.section,p.hubTitle].filter(Boolean))].join(' · ');a.append(sub);results.append(a);}}
if(!areas.length&&!items.length&&!settings.length){const p=document.createElement('p');p.dataset.searchEmpty='';p.textContent='Keine freigegebenen Ergebnisse gefunden.';results.append(p);}results.hidden=false;search.setAttribute('aria-expanded','true');searchLinks=all('a',results);}
let recordTimer,recordAbort;
search.addEventListener('input',()=>{
 clearTimeout(recordTimer);
 recordAbort?.abort();
 const term=search.value.trim();
 if(term.length<3)return;
 recordTimer=setTimeout(async()=>{
  recordAbort=new AbortController();
  try {
   const response=await fetch('index.php?ac_records='+encodeURIComponent(term),{signal:recordAbort.signal,credentials:'same-origin'});
   if(!response.ok)return;
   const rows=await response.json();
   if(!rows.length||search.value.trim()!==term||results.hidden)return;
   results.querySelector('[data-search-empty]')?.remove();
   const title=document.createElement('h3');
   title.textContent='Datensätze';
   results.append(title);
   for(const row of rows){
    const link=document.createElement('a');
    link.href=row.url;
    link.textContent=row.title;
    const meta=document.createElement('small');
    meta.textContent=row.area+' · '+row.type;
    link.append(meta);
    results.append(link);
   }
   searchLinks=all('a',results);
  } catch (error) {}
 },250);
});
search?.addEventListener('input',searchResult);search?.addEventListener('focus',()=>{if(search.value)searchResult();});search?.addEventListener('keydown',e=>{if(e.key==='ArrowDown'){e.preventDefault();searchLinks[0]?.focus();}if(e.key==='Enter'&&searchLinks[0])location.href=searchLinks[0].href;});results?.addEventListener('keydown',e=>{const i=searchLinks.indexOf(document.activeElement);if(e.key==='ArrowDown'||e.key==='ArrowUp'){e.preventDefault();searchLinks[(i+(e.key==='ArrowDown'?1:-1)+searchLinks.length)%searchLinks.length]?.focus();}});
const searchDialog=$('#ac-search-dialog'),searchBox=$('#ac-search-box'),searchButton=$('#ac-mobile-search');
const searchAnchor=document.createComment('Adminsuche');
searchBox.before(searchAnchor);
function openSearch(){
 if(!mobileLayout.matches){
  search.focus();
  search.select();
  return;
 }
 mobile(false,{focus:false});
 if(!searchDialog.open){
  $('#ac-dialog-search-slot').append(searchBox);
  searchDialog.showModal();
 }
 search.focus();
 search.select();
}
searchButton.addEventListener('click',openSearch);
$('#ac-close-search').addEventListener('click',()=>searchDialog.close());
searchDialog.addEventListener('click',event=>{if(event.target===searchDialog)searchDialog.close();});
searchDialog.addEventListener('close',()=>{
 searchAnchor.after(searchBox);
 if(mobileLayout.matches)searchButton.focus({preventScroll:true});
});
mobileLayout.addEventListener('change',()=>{
 if(searchDialog.open&&!mobileLayout.matches)searchDialog.close();
});
document.addEventListener('keydown',event=>{
 if((event.ctrlKey||event.metaKey)&&event.key.toLowerCase()==='k'){
  event.preventDefault();
  openSearch();
 }
 if(event.key!=='Escape')return;
 if(searchDialog.open){
  event.preventDefault();
  searchDialog.close();
  return;
 }
 results.hidden=true;
 search.setAttribute('aria-expanded','false');
 if(body.classList.contains('ac-mobile-open'))mobile(false);
 all('.ac-profile[open]').forEach(el=>el.open=false);
});
document.addEventListener('click',event=>{
 if(!event.target.closest('.ac-global-search,#ac-mobile-search,#ac-search-dialog')){
  results.hidden=true;
  search.setAttribute('aria-expanded','false');
 }
});
// Per-administrator dashboard layout. Counts remain server-side and permission scoped.
const searchForm=$('form[name="frmSearch"]');
if(searchForm){
 const viewKey='filter:'+searchForm.elements.entity.value;
 const filterInputs=[...searchForm.elements].filter(field=>field.name&&field.type!=='hidden'&&field.type!=='submit'&&field.name!=='sf_club_search');
 const actions=document.createElement('div');
 actions.className='ac-saved-filters';
 const save=document.createElement('button'),restore=document.createElement('button');
 save.type=restore.type='button';
 save.className=restore.className='btn btn-outline-light';
 save.textContent='Filter merken';
 restore.textContent='Gemerkten Filter anwenden';
 restore.disabled=!(prefs.tableViews||{})[viewKey];
 save.addEventListener('click',()=>{
  const filters=Object.fromEntries(filterInputs.map(field=>[field.name,field.value]));
  window.acSavePreference({tableViews:{...(prefs.tableViews||{}),[viewKey]:filters}});
  restore.disabled=false;
  toast('Filteransicht gespeichert.');
 });
 restore.addEventListener('click',()=>{
  const filters=prefs.tableViews[viewKey];
  searchForm.dispatchEvent(new Event('rmd:restore-filter-options'));
  for(const field of filterInputs)if(Object.hasOwn(filters,field.name))field.value=filters[field.name];
  searchForm.requestSubmit();
 });
 actions.append(save,restore);
 if(searchForm.elements.sf_nation){
  const profileKey='named:'+viewKey;
  const profiles=new Map(Object.entries((prefs.tableViews||{})[profileKey]||{}));
  const names=document.createElement('select'),newName=document.createElement('input');
  const saveNamed=document.createElement('button'),useNamed=document.createElement('button');
  names.setAttribute('aria-label','Gespeichertes Filterprofil');
  newName.setAttribute('aria-label','Name des Filterprofils');
  newName.placeholder='Name des Filterprofils';
  newName.maxLength=50;
  saveNamed.type=useNamed.type='button';
  saveNamed.className=useNamed.className='btn btn-outline-light';
  saveNamed.textContent='Profil speichern';
  useNamed.textContent='Profil anwenden';
  const refreshProfiles=()=>{
   names.replaceChildren(new Option('Filterprofil wählen',''),...[...profiles.keys()].sort().map(name=>new Option(name,name)));
   useNamed.disabled=!profiles.size;
  };
  refreshProfiles();
  saveNamed.addEventListener('click',()=>{
   const name=newName.value.trim();
   if(!name || (!profiles.has(name)&&profiles.size>=12))return;
   profiles.set(name,Object.fromEntries(filterInputs.map(field=>[field.name,field.value])));
   window.acSavePreference({tableViews:{...(prefs.tableViews||{}),[profileKey]:Object.fromEntries(profiles)}});
   refreshProfiles();
   names.value=name;
   toast('Filterprofil gespeichert.');
  });
  useNamed.addEventListener('click',()=>{
   if(!profiles.has(names.value))return;
   const filters=profiles.get(names.value);
   searchForm.dispatchEvent(new Event('rmd:restore-filter-options'));
   for(const field of filterInputs) field.value=filters[field.name]??'';
   searchForm.requestSubmit();
  });
  actions.append(newName,saveNamed,names,useNamed);
 }
 (searchForm.querySelector('.ac-filter-advanced')||searchForm).append(actions);
}
const recordTitle=$('[data-admin-record-title]');
const breadcrumb=$('.ac-page-path');
if(recordTitle&&breadcrumb){
 const current=breadcrumb.querySelector('[aria-current="page"]');
 const url=new URL(location.href);
 const overview=new URLSearchParams({site:'manage',entity:url.searchParams.get('entity')||ctx.current.split('|')[1]||''});
 const link=document.createElement('a');
 link.href='index.php?'+overview.toString();
 link.textContent=current.textContent;
 current.replaceWith(link);
 const separator=document.createElement('span');
 separator.setAttribute('aria-hidden','true');
 separator.textContent='›';
 const record=document.createElement('span');
 record.setAttribute('aria-current','page');
 record.textContent=recordTitle.textContent;
 breadcrumb.append(separator,record);
}
const navigationForm=$('#ac-navigation-form');
if(navigationForm){
 const {module_key:module,module_category:categorySelect,module_section:sectionSelect,module_menu:menuBox}=navigationForm.elements;
 const sections=[...sectionSelect.options].map(option=>option.cloneNode(true));
 function syncSections(selected){
  sectionSelect.replaceChildren(...sections.filter(option=>option.dataset.area===categorySelect.value).map(option=>option.cloneNode(true)));
  if(selected)sectionSelect.value=selected;
 }
 const sync=()=>{
  const {category,section,fixed,required,description,icon,order,menu}=module.selectedOptions[0].dataset;
  categorySelect.value=category;
  syncSections(section);
  categorySelect.disabled=sectionSelect.disabled=fixed==='1';
  navigationForm.elements.module_description.value=description;
  navigationForm.elements.module_icon.value=icon;
  navigationForm.elements.module_order.value=order;
  menuBox.checked=menu==='1';
  menuBox.disabled=required==='1';
 };
 module.addEventListener('change',sync);
 categorySelect.addEventListener('change',()=>syncSections());
 sync();
}
const grid=$('#ac-dashboard-grid');if(grid){const dashboard=$('#ac-dashboard'),blocks=all('[data-dashboard]',grid),keys=blocks.map(el=>el.dataset.dashboard),labels={quick:'Schnellzugriff',notices:'Hinweise',system:'Systeminformationen',activity:'Aktivitäten',tasks:'Aufgaben',agenda:'Heute im Manager',jobs:'System & Jobs'};const order=Array.isArray(prefs.dashboard)?prefs.dashboard:keys;for(const key of [...order,...keys.filter(k=>!order.includes(k))]){const el=blocks.find(x=>x.dataset.dashboard===key);if(el)grid.append(el);}const visible=Array.isArray(prefs.widgets)?[...prefs.widgets,...keys.filter(key=>!order.includes(key))]:keys;let moving;
function limitRows(){for(const el of blocks){const rows=all('.ac-activity-row,.ac-task-row',el);rows.forEach((row,i)=>row.hidden=i>=Number(prefs.entryLimit||5));}}
for(const el of blocks){el.hidden=!visible.includes(el.dataset.dashboard);el.addEventListener('dragstart',e=>{if(!dashboard.classList.contains('is-customizing')){e.preventDefault();return;}moving=el;e.dataTransfer.effectAllowed='move';});el.addEventListener('dragover',e=>{if(!moving||el===moving)return;e.preventDefault();const r=el.getBoundingClientRect();grid.insertBefore(moving,e.clientY<r.y+r.height/2?el:el.nextSibling);});el.addEventListener('dragend',()=>{moving=null;window.acSavePreference({dashboard:all('[data-dashboard]',grid).map(x=>x.dataset.dashboard)});});}
for(const key of keys){const label=document.createElement('label'),box=document.createElement('input');box.type='checkbox';box.checked=visible.includes(key);box.addEventListener('change',()=>{blocks.find(el=>el.dataset.dashboard===key).hidden=!box.checked;window.acSavePreference({widgets:keys.filter(k=>!blocks.find(el=>el.dataset.dashboard===k).hidden)});});label.append(box,document.createTextNode(labels[key]));$('#ac-widget-choices').append(label);}
$('#ac-layout-toggle').addEventListener('click',()=>{dashboard.classList.toggle('is-customizing');$('#ac-layout-controls').hidden=!dashboard.classList.contains('is-customizing');blocks.forEach(el=>el.draggable=dashboard.classList.contains('is-customizing'));});$('#ac-entry-limit').value=String(prefs.entryLimit||5);$('#ac-entry-limit').addEventListener('change',e=>{window.acSavePreference({entryLimit:Number(e.target.value)});limitRows();});$('#ac-dashboard-refresh').value=String(prefs.refresh||0);$('#ac-dashboard-refresh').addEventListener('change',e=>{window.acSavePreference({refresh:Number(e.target.value)});startRefresh();});
let refreshTimer, refreshing = false;
async function refreshControl() {
 if (refreshing) return;
 refreshing = true;
 try {
  const response = await fetch('index.php?ac_control_status=1', {headers: {'Accept': 'application/json'}});
  if (!response.ok) return;
  const status = await response.json();
  for (const element of all('[data-control-value]', dashboard)) {
   const value = status[element.dataset.controlValue];
   if (value !== undefined) element.textContent = typeof value === 'number' ? value.toLocaleString('de-DE') : (value ?? '—');
  }
 } catch {
  // Keep the last successfully loaded values when the request fails.
 } finally {
  refreshing = false;
 }
}
function startRefresh() {
 clearInterval(refreshTimer);
 const seconds = Number(prefs.refresh || 0);
 if (seconds >= 60) refreshTimer = setInterval(() => {
  if (!document.hidden && !dashboard.classList.contains('is-customizing')) refreshControl();
 }, seconds * 1000);
}
$('#ac-control-refresh-now')?.addEventListener('click', refreshControl);
startRefresh();limitRows();$('#ac-layout-reset').addEventListener('click',()=>{keys.forEach(k=>{const el=blocks.find(x=>x.dataset.dashboard===k);el.hidden=false;grid.append(el);});all('input[type=checkbox]',$('#ac-widget-choices')).forEach(x=>x.checked=true);window.acSavePreference({dashboard:keys,widgets:keys,entryLimit:5,refresh:0});$('#ac-entry-limit').value='5';$('#ac-dashboard-refresh').value='0';limitRows();startRefresh();toast('Standardlayout wiederhergestellt.');});}
// Keep wide specialist tables inside the work area, including tables without column tools.
for (const table of all('.ac-native-content table')) {
 if(table.matches('[data-ac-custom-table]')||table.closest('.ac-table-scroll,.table-responsive,td'))continue;
 const wrapper=document.createElement('div');
 wrapper.className='ac-table-scroll';
 wrapper.tabIndex=0;
 wrapper.setAttribute('aria-label','Tabelle');
 table.before(wrapper);
 wrapper.append(table);
}
const recordMobile=matchMedia('(max-width: 768px)');
// Non-destructive view controls for existing tables. Native server search/sort/paging remain in use.
for(const [index,table] of all('.ac-native-content table').entries()){
 if(table.matches('[data-ac-custom-table]')||table.closest('.ac-dashboard,.settings-hub,.ac-competition-picker')||!table.querySelector('th')||table.querySelector('table')||table.rows.length<2)continue;
 const headers=[...table.rows[0].cells];if(headers.length<3||headers.some(c=>c.colSpan>1))continue;
 const key=table.dataset.acTableKey||location.pathname+location.search.replace(/&page=\d+/,'')+'#table'+index,stored=(prefs.tableViews||{})[key]||{},labels=headers.map(c=>c.textContent.trim()),defaultOrder=headers.map((_,i)=>i);let order=Array.isArray(stored.order)&&stored.order.length===headers.length?stored.order:defaultOrder;let hidden=Array.isArray(stored.hidden)?stored.hidden:[];
 let wrap=table.parentElement;if(!wrap.matches('.ac-table-scroll,.table-responsive')){wrap=document.createElement('div');wrap.className='ac-table-scroll';table.before(wrap);wrap.append(table);}const tools=document.createElement('div');tools.className='ac-table-tools';wrap.before(tools);const details=document.createElement('details'),summary=document.createElement('summary'),panel=document.createElement('div');summary.textContent='Spalten & Reihenfolge';details.append(summary,panel);tools.append(details);const reset=document.createElement('button');reset.type='button';reset.textContent='Ansicht zurücksetzen';tools.append(reset);const exportButton=document.createElement('button');exportButton.type='button';exportButton.textContent='CSV dieser Seite';tools.append(exportButton);const note=document.createElement('span');note.className='ac-table-view-note';note.textContent='Suche, Sortierung und Seitenwechsel über die vorhandenen Tabellenfunktionen.';tools.append(note);
 const mobileRecordTable=table.classList.contains('ac-record-table');
 if(mobileRecordTable){
  const view=document.createElement('button');view.type='button';view.className='ac-mobile-table-toggle';
  view.textContent='Tabelle anzeigen';view.setAttribute('aria-pressed','false');
  view.addEventListener('click',()=>{
   const full=table.classList.toggle('ac-record-full');
   view.setAttribute('aria-pressed',String(full));
   view.textContent=full?'Liste anzeigen':'Tabelle anzeigen';
   render();
  });
  tools.append(view);
  if(table.querySelector('[data-ac-sort]')){
   const sort=document.createElement('details'),caption=document.createElement('summary'),options=document.createElement('div');
   sort.className='ac-mobile-table-toggle';caption.textContent='Sortieren';
   for(const link of all('[data-ac-sort]',table))options.append(link.cloneNode(true));
   sort.append(caption,options);tools.append(sort);
  }
  recordMobile.addEventListener('change',()=>render());
 }
 const compact=document.createElement('button');compact.type='button';compact.textContent='Kompakt';
 let compactMode=Boolean(stored.compact);
 function applyDensity(){table.classList.toggle('ac-table-compact',compactMode);compact.setAttribute('aria-pressed',String(compactMode));}
 compact.addEventListener('click',()=>{compactMode=!compactMode;applyDensity();save();});
 tools.append(compact);applyDensity();
 if(mobileRecordTable){
  const more=document.createElement('details'),label=document.createElement('summary');
  more.className='ac-mobile-table-toggle';label.textContent='Tabellenoptionen';more.append(label);
  const actions=[details,reset,exportButton,compact];
  const arrange=()=>{
   if(recordMobile.matches){more.append(...actions);tools.append(more);}
   else{more.remove();tools.prepend(...actions);}
  };
  recordMobile.addEventListener('change',arrange);
  note.remove();
  arrange();
 }
 const cells=[...table.rows].map(row=>[...row.cells]);function save(){const views=prefs.tableViews||{};views[key]={hidden,order,compact:compactMode};window.acSavePreference({tableViews:views});}
 function render(){panel.replaceChildren();for(const i of order){const label=document.createElement('label'),box=document.createElement('input');box.type='checkbox';box.checked=!hidden.includes(i);box.addEventListener('change',()=>{hidden=box.checked?hidden.filter(v=>v!==i):[...hidden,i];render();save();});label.append(box,document.createTextNode(labels[i]||'Auswahl'));const up=document.createElement('button');up.type='button';up.className='ac-column-move';up.textContent='↑';up.title='Spalte nach links';up.addEventListener('click',()=>{const pos=order.indexOf(i);if(pos>0)[order[pos-1],order[pos]]=[order[pos],order[pos-1]];render();save();});label.append(up);panel.append(label);}for(let r=0;r<cells.length;r++){if(cells[r].length!==headers.length)continue;for(const i of order){const cell=cells[r][i];cell.hidden=hidden.includes(i)&&!(mobileRecordTable&&recordMobile.matches&&!table.classList.contains('ac-record-full'));table.rows[r].append(cell);}}}render();reset.addEventListener('click',()=>{order=[...defaultOrder];hidden=[];render();save();});
 exportButton.addEventListener('click',()=>{const csv=[...table.rows].filter(row=>!row.hidden).map(row=>[...row.cells].filter(c=>!c.hidden).map(c=>{const data=c.cloneNode(true);data.querySelectorAll('[data-ac-mobile-only]').forEach(node=>node.remove());let t=data.textContent.trim().replace(/\s+/g,' ');if(/^[=+\-@\t\r]/.test(t))t="'"+t;return '"'+t.replaceAll('"','""')+'"';}).join(';')).join('\r\n');const url=URL.createObjectURL(new Blob(['\ufeff'+csv],{type:'text/csv;charset=utf-8'})),a=document.createElement('a');a.href=url;a.download='verwaltung-seite.csv';a.click();setTimeout(()=>URL.revokeObjectURL(url),500);});
}
for(const input of all('[data-catalog-filter]'))input.addEventListener('input',()=>{const term=normalize(input.value);for(const card of all('.ac-catalog-item'))card.hidden=!normalize(card.textContent).includes(term);});
// The existing forms own saving; changing sections must not discard entered values.
const editedForms=new Set();
window.addEventListener('beforeunload',event=>{
 if(editedForms.size){event.preventDefault();event.returnValue='';}
});
for(const form of all('.ac-native-content form')){
 if(form.method.toLowerCase()!=='post'||form.name==='frmMain'||form.id==='settingsHubForm'||form.hasAttribute('data-ac-confirmation-form')||form.closest('.ac-dashboard')||!form.querySelector('input:not([type=hidden]),select,textarea'))continue;
 const bar=document.createElement('div');
 bar.className='ac-dirtybar';bar.hidden=true;
 const label=document.createElement('span');label.textContent='Ungespeicherte Änderungen';
 const discard=document.createElement('button');discard.type='button';discard.className='btn btn-secondary';discard.textContent='Änderungen verwerfen';
 const go=document.createElement('button');go.type='button';go.className='btn btn-primary';go.textContent='Zur Speicheraktion';
 discard.addEventListener('click',()=>{form.reset();editedForms.delete(form);bar.hidden=true;});
 go.addEventListener('click',()=>{
  const submit=form.querySelector('button:not([type]),button[type=submit],input[type=submit]');
  submit?.scrollIntoView({block:'center'});submit?.focus();
 });
 const mark=()=>{editedForms.add(form);bar.hidden=false;};
 bar.append(label,discard,go);form.append(bar);
 form.addEventListener('input',mark);form.addEventListener('change',mark);
 form.addEventListener('submit',event=>{if(!event.defaultPrevented){editedForms.delete(form);bar.hidden=true;}});
}
})();
