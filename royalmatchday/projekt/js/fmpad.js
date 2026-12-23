(() => {
 'use strict';
 const launcher=document.getElementById('managerphone');if(!launcher)return;
 const root=launcher.dataset.root||'',n=(tag,cls='',text)=>{const e=document.createElement(tag);e.className=cls;if(text!==undefined)e.textContent=text;return e;};
 const button=(text,fn,cls='',label=text)=>{const e=n('button',cls,text);e.type='button';e.onclick=fn;e.setAttribute('aria-label',label);return e;};
 const paths={tv:['M3 7h18v14H3z','M7 2l5 5 5-5'],news:['M4 3h16v18H4z','M8 7h8M8 11h8M8 15h3M8 18h8'],trophy:['M7 3h10v5a5 5 0 0 1-10 0V3Z','M7 5H3v3a4 4 0 0 0 5 4m9-7h4v3a4 4 0 0 1-5 4M12 13v7m-5 1h10'],ball:['M12 2 3 8v9l9 5 9-5V8L12 2Z','m12 7-5 4 2 6h6l2-6-5-4ZM12 2v5M3 8l4 3m14-3-4 3M3 17h6m6 0h6m-9 5v-5'],chart:['M4 21V12h3v9m4 0V7h3v14m4 0V2h3v19'],calendar:['M3 5h18v16H3V5ZM3 10h18M7 2v6m10-6v6M7 14h2m4 0h2m2 0h1M7 18h2m4 0h2'],transfer:['M3 7h18l-5-5m5 5-5 5M21 17H3l5-5m-5 5 5 5'],social:['M3 4h15v11H8l-5 4V4Z','M10 18h7l4 3V8'],chat:['M21 11a9 9 0 0 1-9 9H5l-3 2v-9a9 9 0 1 1 19-2Z'],users:['M9 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8M2 21v-2a6 6 0 0 1 12 0v2','M17 4a4 4 0 0 1 0 8m1 3a5 5 0 0 1 4 5v1'],note:['M4 3h16v18H4z','M8 7h8M8 11h8M8 15h8M8 19h4'],check:['M4 3h16v18H4z','m7 8 2 2 3-4m-5 9 2 2 3-4m2-5h3m-3 8h3'],mail:['M2 4h20v16H2V4Z','m2 0 10 9 10-9'],image:['M3 3h18v18H3z','m3 17 6-6 4 4 3-3 5 5M16 7h.1'],medal:['m5 2 7 9 7-9M12 9a6 6 0 1 0 0 12 6 6 0 0 0 0-12Z','m12 4-2 4 4 0-2-4Z'],clock:['M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20Z','M12 6v7l5 3'],star:['m12 2 3 7 8 1-6 5 2 8-7-4-7 4 2-8-6-5 8-1 3-7Z'],bell:['M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4'],settings:['M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8Z','m9 2 6 0 1 4 4 1 2 5-3 3-1 5-5 2-3-3-5-1-2-5 3-3 1-5 5-2Z'],info:['M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20Z','M12 11v7m0-12v1']};
 // The artwork follows the four rows of the supplied fmPad tile sheet.
 const tileArt=[
  'news','score','fmtv','competitions','tables',
  'calendar','transfers','social','chat','forum',
  'notes','tasks','mail','media','statistics',
  'awards','history','favorites','notifications','settings',
 ];
 function icon(key){const svg=document.createElementNS('http://www.w3.org/2000/svg','svg');for(const[k,v]of Object.entries({viewBox:'0 0 24 24',fill:'none',stroke:'currentColor','stroke-width':'1.8','stroke-linecap':'round','stroke-linejoin':'round','aria-hidden':'true'}))svg.setAttribute(k,v);for(const d of paths[key]||paths.info){const p=document.createElementNS(svg.namespaceURI,'path');p.setAttribute('d',d);svg.append(p);}return svg;}
 function safeImage(src){try{const u=new URL(src,location.href);return ['http:','https:'].includes(u.protocol)?u.href:'';}catch{return '';}}
 function image(src,name='',cls='fp-logo'){const e=n('img',cls);e.alt=name;e.loading='lazy';e.src=safeImage(src);e.onerror=()=>{const f=n('span','fp-logo',name.slice(0,2).toUpperCase()||'◆');f.setAttribute('aria-label',name);e.replaceWith(f);};return e;}
 const clubLogo=(file,name)=>image(root+'/uploads/club/'+encodeURIComponent(file||''),name);
 const currency=v=>new Intl.NumberFormat('de-DE',{style:'currency',currency:'EUR',maximumFractionDigits:0}).format(Number(v||0));
 const date=ts=>new Date(Number(ts)*1000).toLocaleString('de-DE',{dateStyle:'medium',timeStyle:'short'});
 function localDay(d=new Date()){return d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0');}
 const countries={Deutschland:'DE',Germany:'DE',England:'GB',Spanien:'ES',Spain:'ES',Frankreich:'FR',France:'FR',Italien:'IT',Italy:'IT',Portugal:'PT',Niederlande:'NL',Netherlands:'NL',Österreich:'AT',Austria:'AT',Schweiz:'CH',Schottland:'GB',Türkei:'TR',Belgien:'BE',Dänemark:'DK',Polen:'PL',Schweden:'SE',Norwegen:'NO',Griechenland:'GR',Brasilien:'BR',Argentinien:'AR',USA:'US',International:'EU'};
 function competitionLabel(c){const e=n('span','fp-team'),code=countries[c.country]||(/^[A-Z]{2}$/.test(c.country||'')?c.country:'');e.append(code?image(root+'/img/fmpad-flags/'+code.toLowerCase()+'.svg',c.country,'fp-flag'):n('span','fp-flag','🌐'));if(c.logo)e.append(image(root+'/uploads/'+(c.kind==='league'?'league/':'competitionlogo/')+encodeURIComponent(c.logo),c.name));else e.append(icon('trophy'));e.append(n('span','',c.name));return e;}
 let csrf='',boot=null,opened=false,current={app:'home'},stack=[],page=0,lastFocus,seq=0,refreshTimer,toastTimer;
 const overlay=n('div','fmpad-overlay');overlay.hidden=true;const pad=n('section');pad.id='fmpad';pad.role='dialog';pad.setAttribute('aria-modal','true');pad.setAttribute('aria-label','fmPad');
 const display=n('div','fp-display'),status=n('header','fp-status'),clock=n('time'),day=n('span','fp-date-label'),brand=n('div','fp-brand');brand.append(image(root+'/img/royal-matchday-logo.png','Royal Matchday','fp-brand-logo'),n('span','','│ fmPad'));status.append(clock,day,brand,n('span','fp-battery','◉ 100 % ▰'),button('×',close,'fp-close','fmPad schließen'));
 const body=n('main','fp-body'),bottom=n('footer','fp-bottom'),toast=n('div','fp-notice');toast.hidden=true;bottom.append(button('‹',back,'','Zurück'),button('',()=>openApp('home'), 'fp-home-button','fmPad Startbildschirm'),button('▦',()=>openApp('home'),'','Alle Apps'));display.append(status,body,bottom,toast);pad.append(display);overlay.append(pad);document.body.append(overlay);
 (document.getElementById('ftgTopbarTools')||launcher.parentElement)?.append(launcher);launcher.querySelector('button').onclick=open;
 function tick(){const d=new Date();clock.textContent=d.toLocaleTimeString('de-DE',{hour:'2-digit',minute:'2-digit'});day.textContent=d.toLocaleDateString('de-DE',{weekday:'short',day:'2-digit',month:'short',year:'numeric'});}tick();setInterval(tick,30000);
 function notice(t){toast.textContent=t;toast.hidden=false;clearTimeout(toastTimer);toastTimer=setTimeout(()=>toast.hidden=true,5500);}
 async function api(action,p={},write=false){const url=root+'/fmpad.php',o={credentials:'same-origin'};if(write){o.method='POST';o.body=new URLSearchParams({action,csrf,...p});}const r=await fetch(url+(write?'':'?'+new URLSearchParams({action,...p})),o),d=await r.json();if(d.csrf)csrf=d.csrf;if(!r.ok||d.error)throw Error(d.error||'fmPad nicht verfügbar.');return d;}
 async function change(action,p,after){try{const d=await api(action,p,true);if(after)await after(d);return d;}catch(e){notice(e.message);return null;}}
 async function open(){lastFocus=document.activeElement;opened=true;overlay.hidden=false;document.body.classList.add('fmpad-open');pad.querySelector('.fp-close').focus();if(!boot||current.app==='home')await bootstrap();else render();schedule();}
 function close(){opened=false;overlay.hidden=true;document.body.classList.remove('fmpad-open');clearTimeout(refreshTimer);body.querySelector('.fp-transfer-frame')?.remove();lastFocus?.focus();}
 async function bootstrap(){body.replaceChildren(n('p','fp-empty','fmPad wird geladen …'));try{boot=await api('bootstrap');applyWallpaper();await render();}catch(e){body.replaceChildren(n('p','fp-empty',e.message),button('Erneut versuchen',bootstrap));}}
 function applyWallpaper(){display.className='fp-display fp-wallpaper-'+(boot.preferences.wallpaper||'stadium');}
 function back(){current=stack.pop()||{app:'home'};render();}
 function openApp(app,p={}){if(app!=='home'){const a=boot?.apps.find(a=>a.app_id===app);if(!a){notice('Diese App ist nicht freigegeben.');return;}if(Number(a.maintenance)){notice('Diese App wird gewartet.');return;}}stack.push({...current,scroll:body.scrollTop});current={app,...p};render();}
 function appShell(title){const wrap=n('section','fp-appview'),bar=n('header','fp-appbar'),content=n('div','fp-appcontent');bar.append(button('‹ Zurück',back),n('h2','',title),button('⌂',()=>openApp('home'),'','Startbildschirm'));wrap.append(bar,content);body.replaceChildren(wrap);return content;}
 const empty=(container,text='Noch keine Daten vorhanden.')=>container.append(n('p','fp-empty',text));
 function row(title,detail='',fn){const e=n('article','fp-row'),c=n('div');c.append(n('b','',title),n('p','',detail));e.append(c);if(fn){e.append(button('›',fn,'','Öffnen'));}return e;}
 function team(name,file){const e=n('span','fp-team');e.append(clubLogo(file,name),n('span','',name));return e;}
 function starred(kind,target){return boot?.favorites.some(f=>f.kind===kind&&String(f.target)===String(target));}
 function star(kind,target){const e=button(starred(kind,target)?'★':'☆',async()=>{const remove=starred(kind,target);const ok=await change('favorite',{kind,target,remove:remove?'1':'',notify:'1'});if(ok){boot.favorites=boot.favorites.filter(f=>!(f.kind===kind&&String(f.target)===String(target)));if(!remove)boot.favorites.push({kind,target,notify:1});e.textContent=remove?'☆':'★';}},'fp-star','Favorit umschalten');return e;}
 function widget(key,title,kind,fn){const required={next:'score',news:'news',live:'score',transfers:'transfers',notifications:'notifications'}[key];if(required&&!boot.apps.some(a=>a.app_id===required&&!Number(a.maintenance)))return null;if(!boot.config.widgets.includes(key)||boot.preferences.hidden_widgets.includes(key))return null;const e=n('section','fp-widget'),h=n('h3'),c=n('div','fp-widget-content');h.append(icon(kind),document.createTextNode(title));e.append(h,c);fn(c,e);return e;}
 function home(){const grid=n('div','fp-home'),left=n('div','fp-widget-column'),apps=n('div','fp-library'),right=n('div','fp-widget-column');grid.append(left,apps,right);body.replaceChildren(grid);
  if (boot.apps.some(app => app.app_id === 'transfers' && !Number(app.maintenance))) {
   const rooms = n('section','fp-widget fp-negotiations-home');
   const title = n('h3');
   title.append(icon('transfer'),document.createTextNode('Transferverhandlungen'));
   const list = n('div','fp-widget-content');
   for (const offer of boot.negotiations || []) list.append(negotiationCard(offer, true));
   if (!list.children.length) empty(list,'Keine laufenden Verhandlungen.');
   rooms.append(title,list,button('Transferübersicht öffnen →',()=>openApp('transfers'),'fp-link'));
   grid.prepend(rooms);
  }
  const next=widget('next','Nächstes Spiel','calendar',c=>{const m=boot.next;if(!m){empty(c,'Kein kommendes Spiel angesetzt.');return;}c.append(n('p','',m.competition.name));const vs=n('div','fp-vs');vs.append(team(m.home_name,m.home_picture),n('b','','VS'),team(m.away_name,m.away_picture));c.append(vs,n('p','',date(m.timestamp)));c.onclick=()=>openApp('score',{match:m.id});});if(next)left.append(next);
  const news=widget('news','Top News','news',(c,w)=>{boot.news.forEach(a=>{const e=n('article');e.append(n('p','',a.title),n('small','',date(a.timestamp)));e.onclick=()=>openApp('news',{article:a.id});c.append(e);});if(!boot.news.length)empty(c,'Noch keine veröffentlichten Nachrichten.');w.append(button('Alle Nachrichten →',()=>openApp('news'),'fp-link'));});if(news)left.append(news);
  const live=widget('live','Live-Ticker','ball',(c,w)=>{boot.matches.forEach(m=>{const e=n('article');e.append(team(m.home_name,m.home_picture),n('b','',m.home_goals===null?new Date(m.timestamp*1000).toLocaleTimeString('de-DE',{hour:'2-digit',minute:'2-digit'}):m.home_goals+' : '+m.away_goals),team(m.away_name,m.away_picture));e.onclick=()=>openApp('score',{match:m.id});c.append(e);});if(!boot.matches.length)empty(c,'Heute keine Spiele.');w.append(button('Alle Spiele & Ergebnisse →',()=>openApp('score'),'fp-link'));});if(live)right.append(live);
   right.append(button('Football World →',()=>{
    stack.push({...current,scroll:body.scrollTop});
    current={app:'football-world'};
    render();
  },'fp-link'));
  const transfers=widget('transfers','Transfer-Ticker','transfer',(c,w)=>{boot.transfers.forEach(t=>{const e=n('article');e.append(n('b','',t.kunstname||[t.vorname,t.nachname].join(' ')),n('p','',(t.seller||'Vereinslos')+' → '+t.buyer),n('small','',currency(t.amount)+' · Bestätigt'));c.append(e);});if(!boot.transfers.length)empty(c,'Keine bestätigten Transfers.');w.append(button('Alle Transfers →',()=>openApp('transfers'),'fp-link'));});if(transfers)right.append(transfers);
  const hints=widget('notifications','Meine Hinweise','bell',(c,w)=>{boot.notifications.slice(0,3).forEach(a=>c.append(row(a.message||'Mitteilung',date(a.eventdate),()=>notification(a))));if(!boot.notifications.length)empty(c,'Keine neuen Mitteilungen.');if(boot.tasks.counts.badge)c.append(row(boot.tasks.counts.badge+' fällige Aufgaben','',()=>openApp('tasks')));w.append(button('Mitteilungen öffnen →',()=>openApp('notifications'),'fp-link'));});if(hints)right.append(hints);
  if (boot.staff_activity?.length) {
   const staff=n('section','fp-widget');
   const content=n('div','fp-widget-content');
   staff.append(n('h3','','Mitarbeiterberichte'),content);
   for (const report of boot.staff_activity) {
    const item=n('article');
    item.append(n('strong','',report.event),n('p','',report.detail),n('small','',date(report.event_at)));
    content.append(item);
   }
   const link=n('a','fp-link','Mitarbeiterzentrale öffnen →');
   link.href=root+'/?page=mitarbeiter#staff-activities';
   staff.append(link);
   right.append(staff);
  }
  const order=boot.preferences.order||[];const list=[...boot.apps].sort((a,b)=>(Number(a.page)-Number(b.page))||((order.includes(a.app_id)?order.indexOf(a.app_id):99)-(order.includes(b.app_id)?order.indexOf(b.app_id):99))||Number(a.sort_order)-Number(b.sort_order));const pages=[...new Set([0,...list.map(a=>Number(a.page))])];if(!pages.includes(page))page=0;
  for(const app of list.filter(app=>Number(app.page)===page)){
   const tile=button('',()=>{ if (app.app_id==='youth-international' && !Number(app.maintenance)) { window.location.assign('index.php?page=youth-international'); return; } openApp(app.app_id); },'fp-app',app.name);
   const face=n('span','fp-app-icon');
   const artwork=tileArt.indexOf(app.app_id);
   face.style.setProperty('--app-color',app.color);
   if(app.icon.includes('/')){
    face.append(image(root+'/'+app.icon,app.name));
   }else if(artwork>=0){
    face.classList.add('fp-app-tile-art');
    face.style.setProperty('--fp-tile-x',25*(artwork%5)+'%');
    face.style.setProperty('--fp-tile-y',100*Math.floor(artwork/5)/3+'%');
   }else{
    face.append(icon(app.icon));
   }
   tile.append(face,n('span','fp-app-name',app.name));

   if(app.app_id==='fmtv'&&boot.fmtv_live)face.append(n('b','fp-badge fmtv-live-mark','LIVE'));
   const unread=app.app_id==='mail' ? Number(boot.mail_unread)
    : app.app_id==='notifications' ? boot.notifications.filter(item=>!Number(item.seen)).length : app.app_id==='transfers' ? Number(boot.transfer_attention || 0) : 0;
   if(unread){
    face.append(n('b','fp-badge',unread));
    tile.setAttribute('aria-description',unread+' ungelesen');
   }

   if(boot.config.personalize){
    tile.draggable=true;
    tile.ondragstart=event=>event.dataTransfer.setData('text/plain',app.app_id);
    tile.ondragover=event=>event.preventDefault();
    tile.ondrop=event=>{
     event.preventDefault();
     const id=event.dataTransfer.getData('text/plain');
     const order=list.map(item=>item.app_id);
     if(!order.includes(id)||id===app.app_id)return;
     order.splice(order.indexOf(id),1);
     order.splice(order.indexOf(app.app_id),0,id);
     boot.preferences.order=order;
     change('preferences',{payload:JSON.stringify(boot.preferences)},home);
    };
   }
   apps.append(tile);
  }
  const dots=n('nav','fp-page-dots');for(const p of pages)dots.append(button('',()=>{page=p;home();},p===page?'is-active':'','Startbildschirm Seite '+(p+1)));apps.append(dots);
 }
 function competitions(container,list,fn){const side=n('aside','fp-competitions');side.append(n('b','','Meine Wettbewerbe'));for(const c of list.filter(c=>starred('competition',c.key)))side.append(compButton(c,fn));side.append(n('h3','','Alle Wettbewerbe'));const groups=Object.groupBy?Object.groupBy(list,c=>c.country||'International'):list.reduce((a,c)=>((a[c.country||'International']??=[]).push(c),a),{});for(const[country,items]of Object.entries(groups)){const d=n('details');d.open=true;d.append(n('summary','',country));for(const c of items)d.append(compButton(c,fn));side.append(d);}container.append(side);}
 function compButton(c,fn){const e=button('',()=>fn(c),'fp-competition-button',c.name);e.append(competitionLabel(c));return e;}
 function matchRow(m){const e=n('article','fp-match'),time=n('small',m.status==='live'?'fp-live':'',m.status==='live'?m.minute+"′":m.status==='finished'?'Ende':new Date(m.timestamp*1000).toLocaleTimeString('de-DE',{hour:'2-digit',minute:'2-digit'})),teams=n('div','fp-teams'),score=n('div','fp-score');teams.append(team(m.home_name,m.home_picture),team(m.away_name,m.away_picture));score.append(n('span','',m.home_goals??'–'),n('span','',m.away_goals??'–'));e.append(time,teams,score,star('match',m.id));e.onclick=ev=>{if(!ev.target.closest('button'))openApp('score',{match:m.id});};e.tabIndex=0;e.onkeydown=ev=>{if(ev.key==='Enter'&&ev.target===e)openApp('score',{match:m.id});};return e;}
 async function scoreScreen(c,p){if(p.match)return matchScreen(c,p);const day=p.date||localDay();const tabs=n('nav','fp-tabs');for(const[id,label]of [['all','Alle Spiele'],['live','Live'],['favorites','Favoriten'],['leagues','Ligen']])tabs.append(button(label,()=>{current={app:'score',date:day,tab:id};render();},(p.tab||'all')===id?'is-active':''));c.append(tabs);const dates=n('div','fp-date'),d0=new Date(day+'T12:00:00');for(let i=-2;i<=2;i++){const d=new Date(d0);d.setDate(d.getDate()+i);const e=button('',()=>{current={...current,date:localDay(d)};render();},i===0?'is-active':'');e.append(n('b','',d.toLocaleDateString('de-DE',{weekday:'short'})),n('small','',d.toLocaleDateString('de-DE',{day:'2-digit',month:'2-digit'})));dates.append(e);}const input=n('input');input.type='date';input.value=day;input.setAttribute('aria-label','Spieldatum');input.onchange=()=>{current={...current,date:input.value};render();};dates.append(input);c.append(dates);
 const d=await api('score',{date:day,tab:p.tab||'all',competition:p.competition||''});if(!c.isConnected)return;const layout=n('div','fp-score-layout'),games=n('div');competitions(layout,d.competitions,x=>{current={...current,competition:x.key,tab:'all'};render();});layout.append(games);c.append(layout);if(p.tab==='leagues'){for(const x of d.competitions){const r=row(x.name,x.country,()=>openApp(x.kind==='league'?'tables':'score',x.kind==='league'?{competition:x.key}:{competition:x.key,date:day}));r.prepend(competitionLabel(x));r.append(star('competition',x.key));games.append(r);}return;}const groups={};for(const m of d.matches)(groups[m.competition.key]??=[]).push(m);for(const ms of Object.values(groups)){const g=n('section','fp-group'),h=n('header','fp-group-head');h.append(competitionLabel(ms[0].competition),star('competition',ms[0].competition.key));g.append(h,...ms.map(matchRow));games.append(g);}if(!d.matches.length)empty(games,'Keine Spiele für diese Auswahl.');}
 async function matchScreen(c,p){const d=await api('match',{id:p.match});if(!c.isConnected)return;const m=d.match,hero=n('section','fp-headscore'),middle=n('div');middle.append(n('small',m.status==='live'?'fp-live':'',m.status==='live'?'LIVE · '+m.minute+"′":m.status==='finished'?'Beendet':date(m.timestamp)),n('strong','',m.home_goals===null?'– : –':m.home_goals+' : '+m.away_goals),star('match',m.id));hero.append(team(m.home_name,m.home_picture),middle,team(m.away_name,m.away_picture));c.append(competitionLabel(m.competition),hero,n('p','',date(m.timestamp)+(d.stadium?' · '+d.stadium:'')));const f=n('div','fp-toolbar');f.append(button('☆ '+m.home_name,()=>change('favorite',{kind:'club',target:m.home_id})),button('☆ '+m.away_name,()=>change('favorite',{kind:'club',target:m.away_id})));c.append(f);const tabs=n('nav','fp-tabs'),view=p.view||'ticker';for(const[id,label]of [['ticker','Ticker'],['stats','Statistik'],['lineups','Aufstellung'],['report','Bericht']])tabs.append(button(label,()=>{current={...current,view:id};render();},view===id?'is-active':''));c.append(tabs);
 if(view==='stats'){const unique=new Set();for(const r of d.statistics){if(unique.has(r.label))continue;unique.add(r.label);const box=n('div','fp-stat'),head=n('div','fp-stat-label'),bar=n('div','fp-stat-bar'),value=n('i');head.append(n('b','',r.homeText),n('span','',r.label),n('b','',r.guestText));value.style.width=Math.max(0,Math.min(100,Number(r.homeBar)))+'%';bar.append(value);box.append(head,bar);c.append(box);}if(!unique.size)empty(c,'Noch keine freigegebenen Statistiken.');}
 else if(view==='lineups'){const side=button('Mannschaft wechseln',()=>{current={...current,side:p.side==='away'?'home':'away'};render();});c.append(side);const list=d.lineups[p.side||'home'];if(!list){empty(c,'Aufstellungen werden erst mit Spielbeginn veröffentlicht.');return;}c.append(n('h3','',list.formation||'Spielaufstellung'));const pitch=n('div','fp-pitch'),starters=list.players.filter(x=>x.slot);starters.forEach((x,i)=>{const pos=n('div','fp-player'),slot=x.slot;const coords=[Number(x.x??50),Number(x.y??50)];pos.style.left=coords[0]+'%';pos.style.top=coords[1]+'%';pos.append(n('b','',x.number||x.position),n('span','',x.name));pitch.append(pos);});c.append(pitch);for(const x of list.players)c.append(row(x.name,(x.slot?'Startelf · Position '+x.position:'Ersatzbank · '+x.position)+(x.goals!==null?' · Tore '+x.goals+' · Vorlagen '+x.assists:'')+(x.grade?' · Note '+x.grade:'')));}
 else {if(!d.events.length)empty(c,'Noch keine freigegebenen Spielereignisse.');for(const e of d.events){const r=row(e.text);r.prepend(n('b','fp-live',e.minute+"′"));c.append(r);}}}
 async function tables(c,p){const list=(await api('competitions',{app:'tables'})).competitions.filter(x=>x.kind==='league');if(!list.length){empty(c,'Keine sichtbaren Ligen.');return;}const selected=p.competition||list[0].key,tools=n('div','fp-toolbar');tools.append(select(list.map(x=>[x.key,x.name]),selected,v=>{current={app:'tables',competition:v};render();},'Wettbewerb'),select([['','Gesamt'],['home','Heimtabelle'],['guest','Auswärtstabelle']],p.type||'',v=>{current={...current,competition:selected,type:v};render();},'Tabellenart'));c.append(tools);const d=await api('table',{competition:selected,type:p.type||'',season:p.season||''});if(!c.isConnected)return;c.append(competitionLabel(d.competition));if(d.seasons?.length)tools.append(select([['','Aktuelle Saison'],...d.seasons.map(x=>[x.id,x.name])],p.season||'',v=>{current={...current,competition:selected,season:v};render();},'Saison'));if(!d.teams.length){empty(c,d.notice||'Keine Tabellendaten.');return;}const wrap=n('div','fp-table-wrap'),table=n('table'),head=n('tr');for(const h of ['#','Verein','Sp.','S','U','N','Tore','Diff.','Pkt.','Form'])head.append(n('th','',h));const thead=n('thead'),tbody=n('tbody');thead.append(head);d.teams.forEach((r,i)=>{const tr=n('tr');if(r.zone_color){tr.style.borderLeft='3px solid '+r.zone_color;tr.title=r.zone||'';}tr.append(n('td','',i+1));const name=n('td');name.append(team(r.name,r.picture));tr.append(name);for(const v of [r.matches,r.wins,r.draws,r.defeats,r.goals+':'+r.goals_received,r.goals_diff,r.score])tr.append(n('td','',v));tr.append(n('td','',(r.form||[]).join(' ')));tbody.append(tr);});table.append(thead,tbody);wrap.append(table);c.append(wrap);}
 function select(options,value,onchange,label){const s=n('select');s.setAttribute('aria-label',label);for(const[v,t]of options){const o=n('option','',t);o.value=v;s.append(o);}s.value=value;s.onchange=()=>onchange(s.value);return s;}
 function field(form,label,value='',type='text',name=''){const l=n('label','',label),e=n(type==='textarea'?'textarea':'input');if(type!=='textarea')e.type=type;e.value=value;e.name=name||label;l.append(e);form.append(l);return e;}
 async function notes(c){const d=await api('notes');if(!c.isConnected)return;const tools=n('div','fp-toolbar'),search=n('input');search.placeholder='Notizen suchen …';tools.append(button('+ Neue Notiz',()=>editNote(c), 'fp-primary'),search);c.append(tools);const list=n('div');c.append(list);const draw=()=>{list.replaceChildren();for(const a of d.notes.filter(a=>(a.title+' '+a.content).toLowerCase().includes(search.value.toLowerCase()))){const r=row((a.is_pinned?'📌 ':'')+a.title,a.content),actions=n('div','fp-actions');actions.append(button('Bearbeiten',()=>editNote(c,a)),button(a.is_pinned?'Lösen':'Anheften',()=>change('pin-note',{id:a.id,pinned:a.is_pinned?'':'1'},render)),button('Löschen',()=>{if(confirm('Notiz in den Papierkorb verschieben?'))change('delete-item',{id:a.id,type:'note'},render);}));r.append(actions);list.append(r);}if(!list.children.length)empty(list,'Keine Notizen gefunden.');};search.oninput=draw;draw();try{const draft=JSON.parse(localStorage.getItem('fmpad-note-'+boot.user_id)||'null');if(draft)editNote(c,draft);}catch{}}
 function editNote(c,a={}){const f=n('form','fp-form'),title=field(f,'Titel',a.title||''),text=field(f,'Notiz',a.content||'','textarea');title.required=true;title.maxLength=160;text.maxLength=5000;const category=select(['transfer','squad','tactics','youth','finance','other'].map(x=>[x,{transfer:'Transfer',squad:'Kader',tactics:'Taktik',youth:'Jugend',finance:'Finanzen',other:'Sonstiges'}[x]]),a.category||'other',()=>{},'Kategorie');f.append(category);const save=button('Speichern',()=>{},'fp-primary');save.type='submit';f.append(save,button('Abbrechen',()=>f.remove()));f.oninput=()=>{try{localStorage.setItem('fmpad-note-'+boot.user_id,JSON.stringify({...a,title:title.value,content:text.value,category:category.value}));}catch{}};f.onsubmit=async e=>{e.preventDefault();await change('save-note',{id:a.id||0,title:title.value,content:text.value,category:category.value,is_pinned:a.is_pinned?'1':''},()=>{localStorage.removeItem('fmpad-note-'+boot.user_id);render();});};c.prepend(f);title.focus();}
 async function tasks(c){const d=await api('tasks',{view:current.filter||'all'});if(!c.isConnected)return;const tools=n('div','fp-toolbar');tools.append(button('+ Neue Aufgabe',()=>editTask(c),'fp-primary'),select([['all','Alle'],['open','Offen'],['done','Erledigt']],current.filter||'all',v=>{current={app:'tasks',filter:v};render();},'Aufgabenfilter'));c.append(tools);for(const t of d.tasks){const r=row(t.title,(t.description||'')+(t.due_at?' · '+date(t.due_at):'')+' · '+t.priority),check=button(t.status==='done'?'✓':'○',()=>change('toggle-task',{id:t.id,done:t.status==='done'?'':'1'},render));r.prepend(check);r.append(button('Bearbeiten',()=>editTask(c,t)),button('×',()=>{if(confirm('Aufgabe löschen?'))change('delete-item',{id:t.id,type:'task'},render);},'','Aufgabe löschen'));c.append(r);}if(!d.tasks.length)empty(c,'Keine Aufgaben in dieser Ansicht.');}
 function editTask(c,t={}){const f=n('form','fp-form'),title=field(f,'Titel',t.title||''),desc=field(f,'Beschreibung',t.description||'','textarea'),due=field(f,'Fällig am',t.due_at?localDay(new Date(t.due_at*1000)):'','date'),priority=select([['low','Niedrig'],['normal','Normal'],['high','Hoch'],['urgent','Dringend']],t.priority||'normal',()=>{},'Priorität');title.required=true;f.append(priority);const save=button('Speichern',()=>{},'fp-primary');save.type='submit';f.append(save,button('Abbrechen',()=>f.remove()));f.onsubmit=e=>{e.preventDefault();change('save-task',{id:t.id||0,title:title.value,description:desc.value,priority:priority.value,category:t.category||'other',due_mode:due.value?'custom':'none',due_date:due.value},render);};c.prepend(f);title.focus();}
 async function calendar(c,p){const day=p.date||localDay(),tools=n('div','fp-toolbar'),input=n('input');input.type='date';input.value=day;input.onchange=()=>{current={app:'calendar',date:input.value};render();};tools.append(input,button('+ Termin',()=>{const f=n('form','fp-form'),t=field(f,'Titel'),at=field(f,'Beginn',day+'T12:00','datetime-local'),desc=field(f,'Beschreibung','','textarea'),remind=field(f,'15 Minuten vorher erinnern','','checkbox'),save=button('Speichern',()=>{},'fp-primary');t.required=true;save.type='submit';f.append(save,button('Abbrechen',()=>f.remove()));f.onsubmit=e=>{e.preventDefault();change('save-event',{title:t.value,start:at.value,description:desc.value,remind:remind.checked?'1':''},render);};c.prepend(f);},'fp-primary'));c.append(tools);const d=await api('calendar',{date:day});if(!c.isConnected)return;for(const e of d.events){const r=row(e.title,date(e.start_at)+' · '+e.description);r.append(button('×',()=>change('delete-event',{id:e.id},render),'','Termin löschen'));c.append(r);}for(const e of d.draws||[])c.append(row(e.competition+' · '+e.round_name,date(e.scheduled_at)+' · fmTV',()=>openApp('fmtv',{show:e.id})));for(const m of d.matches)c.append(matchRow(m));if(!d.events.length&&!d.matches.length&&!d.draws?.length)empty(c,'Keine Termine im kommenden Monat.');}
 async function news(c,p,media=false){if(p.article){const a=(await api('article',{id:p.article,app:media?'media':'news'})).article;if(!c.isConnected)return;c.append(n('h1','',a.title),n('small','',date(a.timestamp)),star('article',a.id));if(a.image)c.append(image(a.image,a.title,'fp-article-image'));c.append(n('p','fp-prose',a.body||a.summary));return;}const d=await api(media?'media':'news');if(!c.isConnected)return;const search=n('input'),list=n('div',media?'fp-gallery':'');search.placeholder='Nachrichten durchsuchen …';c.append(search,list);const draw=()=>{list.replaceChildren();for(const a of d.articles.filter(a=>(a.title+' '+a.summary).toLowerCase().includes(search.value.toLowerCase()))){const r=row(a.title,a.summary||date(a.timestamp),()=>openApp(media?'media':'news',{article:a.id}));if(media&&a.image)r.prepend(image(a.image,a.title,'fp-media-image'));list.append(r);}if(!list.children.length)empty(list,'Keine veröffentlichten Inhalte.');};search.oninput=draw;draw();}
 function negotiationCard(offer, compact = false) {
  const card = n('article','fp-negotiation');
  const title = n('div','fp-negotiation-title');
  title.append(n('strong','',offer.player));
  if (offer.action_required) title.append(n('small','fp-negotiation-alert','Handlung erforderlich'));
  const conditions = [currency(offer.amount)];
  if (offer.loan) conditions.push('Leihgebühr');
  else if (offer.installments) conditions.push(offer.installments + (offer.installments === 1 ? ' Rate' : ' Raten'));
  card.append(title,n('p','',offer.partner + ' · ' + offer.status),n('b','',conditions.join(' · ')));
  if (offer.expires_at) card.append(n('small','','Gültig bis ' + date(offer.expires_at)));
  if (offer.last_message) card.append(n('p',compact ? 'fp-negotiation-message is-compact' : 'fp-negotiation-message',offer.last_message));
  const link = button('Verhandlungsraum öffnen →',()=>openApp('transfers',{room:offer.id}),'fp-negotiation-link');
  card.append(link);
  return card;
 }
 async function transfers(c,p) {
  await window.RmdFmPadTransfers.mount(c,p,{
   root,api,change,currency,date,empty,boot,
   open:(state,replace=false)=>{if(replace){current={app:'transfers',...state};render();}else openApp('transfers',state);},
   mail:()=>openApp('mail',{filter:'transfers'})
  });
 }
 async function social(c){const f=n('form','fp-form'),text=field(f,'Neuer Social-Beitrag','','textarea'),send=button('Veröffentlichen',()=>{},'fp-primary');send.type='submit';f.append(send);f.onsubmit=e=>{e.preventDefault();change('social-post',{text:text.value},render);};c.append(f);const d=await api('social');if(!c.isConnected)return;for(const a of d.posts){const r=row(a.verein_name||a.club_name||a.author_name||'Community',a.text||a.content||a.message||''),actions=n('div','fp-actions');actions.append(button('♥ '+(a.like_count??a.likes_count??a.likes??0),()=>change('social-like',{id:a.id},render)),button('Kommentare',async()=>{try{const data=await api('comments',{id:a.id});for(const x of data.comments)r.append(row(x.user_nick||x.nick||x.user_name||'Manager',x.text||x.content||''));const input=n('input');input.placeholder='Kommentar schreiben …';r.append(input,button('Senden',()=>change('social-comment',{id:a.id,text:input.value},render)));}catch(e){notice(e.message);}}));r.append(actions);c.append(r);}if(!d.posts.length)empty(c,'Noch keine Social-Beiträge.');}
 async function mail(c,p){
  if(p.letter){
   const {message:m}=await api('letter',{id:p.letter});
   if(!c.isConnected)return;
   const full=n('a','fp-link','In der Nachrichtenzentrale öffnen');
   full.href=root+'/?page=messages&'+(m.brief_typ==='ausgang'?'tab=outbox&omid=':'mid=')+Number(m.message_id);
   const heading=n('h1','',m.subject);
   if(m.inbox_avatar_file) heading.prepend(image(root+'/uploads/'+m.inbox_avatar_folder+'/'+encodeURIComponent(m.inbox_avatar_file),'','fp-mail-crest'));
   c.append(full,heading,n('small','',(m.sender_name||'System')+' · '+date(m.date)),n('p','fp-prose',m.content));
   const data=m.inbox_structured||{};
   const facts=Array.isArray(data.facts)?[...data.facts]:[];
   if(data.player_change){
    const value=data.player_change;
    facts.push({label:value.label,value:value.before+' % → '+value.after+' %'});
   }
   if(data.finance_card) facts.push({label:'Bereits verbucht',value:currency(data.finance_card.amount)});
   if(data.building_card) facts.push({label:data.building_card.name,value:'Fertiggestellt'});
   if(data.stadium_offers?.length) facts.push({label:'Stadionangebote zum Versandzeitpunkt',value:String(data.stadium_offers.length)});
   else if(data.stadium_announced_count) facts.push({label:'Damals gemeldete Stadionangebote',value:String(data.stadium_announced_count)});
   if(facts.length){
    const details=n('dl','fp-mail-facts');
    for(const fact of facts) details.append(n('dt','',fact.label),n('dd','',fact.value));
    c.append(details);
   }
   if(Number(m.sender_id)){
    c.append(button('Antworten',()=>{
     const form=n('form','fp-form'),text=field(form,'Antwort','','textarea'),send=button('Antwort senden',()=>{},'fp-primary');
     text.maxLength=1024;
     send.type='submit';
     form.append(send,button('Abbrechen',()=>form.remove()));
     form.onsubmit=e=>{e.preventDefault();change('mail-reply',{id:m.message_id,text:text.value},()=>{form.remove();notice('Antwort gesendet.');});};
     c.append(form);text.focus();
    }));
   }
   if(m.mail_folder!=='trash')c.append(button('In den Papierkorb',()=>change('mail-delete',{id:m.message_id},()=>openApp('mail'))));
   if(!Number(m.seen)&&m.brief_typ==='eingang')await change('mail-read',{id:m.message_id},data=>{boot.mail_unread=data.unread;});
   return;
  }
  const offset=Number(p.offset||0),d=await api('mail',{offset,filter:p.filter||'all'});
  if(!c.isConnected)return;
  boot.mail_unread=d.unread;
  const tools=n('div','fp-toolbar');
  tools.append(select([['all','Posteingang'],['unread','Ungelesen'],['action','Offene Entscheidungen'],['transfers','Transfers'],['archive','Archiv'],['starred','Markiert'],['trash','Papierkorb']],p.filter||'all',v=>{current={app:'mail',filter:v};render();},'Postfachfilter'),
   button('‹ Neuere',()=>{current={...current,offset:Math.max(0,offset-30)};render();}),
   button('Ältere ›',()=>{current={...current,offset:offset+30};render();}));
  tools.children[1].disabled=!offset;
  tools.children[2].disabled=d.messages.length<30;
  c.append(tools);
  for(const m of d.messages){
   const letter=row((Number(m.seen)?'':'● ')+m.subject,(m.sender_name||'System')+' · '+date(m.date)+(Number(m.inbox_action_required)?' · Entscheidung erforderlich':''),()=>openApp('mail',{letter:m.message_id}));
   if(m.inbox_avatar_file)letter.firstElementChild.prepend(image(root+'/uploads/'+m.inbox_avatar_folder+'/'+encodeURIComponent(m.inbox_avatar_file),'','fp-mail-crest'));
   c.append(letter);
  }
  if(!d.messages.length)empty(c,'Dein Posteingang ist leer.');
 }
 function notification(a){if(Number(a.id)>0)change('notification-read',{id:a.id});if(a.target==='calendar'){openApp('calendar');return;}const value=a.target||a.link||a.url||'',hash=String(value);const fmtv=hash.match(/[?&]fmtv=(\d+)/);const mail=hash.match(/^messages\?mid=(\d+)$/);if(mail&&boot.apps.some(app=>app.app_id==='mail'))openApp('mail',{letter:mail[1]});else if(fmtv)openApp('fmtv',{show:fmtv[1]});else if(hash.includes('chat-channel'))openApp('chat',{hash:hash.slice(hash.indexOf('#'))});else if(hash.includes('forum'))openApp('forum',{hash:hash.includes('#')?hash.slice(hash.indexOf('#')):''});else notice(a.message||'Mitteilung');}
 async function notifications(c){const d=await api('notifications');if(!c.isConnected)return;for(const a of d.notifications)c.append(row((Number(a.seen)?'':'● ')+(a.message||'Mitteilung'),date(a.eventdate),()=>notification(a)));if(!d.notifications.length)empty(c,'Keine Mitteilungen.');}
 async function favorites(c){const d=await api('favorites');if(!c.isConnected)return;for(const f of d.favorites){const a=f.item,kind=f.kind,r=row(a.title||a.name||(a.home_name+' – '+a.away_name),kind==='match'?date(a.timestamp):kind==='club'?'Verein':kind==='article'?'Nachricht':'Wettbewerb',()=>{if(kind==='match')openApp('score',{match:a.id});else if(kind==='article')openApp('news',{article:a.id});else if(kind==='competition')openApp(a.kind==='league'?'tables':'score',{competition:a.key});else openApp('score',{tab:'favorites'});});r.append(star(kind,f.target));if(kind==='match'){const l=n('label'),cb=n('input');cb.type='checkbox';cb.checked=!!Number(f.notify);cb.onchange=()=>change('favorite',{kind,target:f.target,notify:cb.checked?'1':''});l.append(cb,document.createTextNode('Spielhinweise im fmPad'));r.append(l);}c.append(r);}if(!d.favorites.length)empty(c,'Markiere Spiele, Vereine oder Wettbewerbe mit dem Stern.');}
 function settings(c){c.append(n('h2','','Dein fmPad'));const wallpaper=select([['stadium','Stadion'],['night','Stadion bei Nacht'],['plain','Navy']],boot.preferences.wallpaper,v=>{boot.preferences.wallpaper=v;change('preferences',{payload:JSON.stringify(boot.preferences)},applyWallpaper);},'Hintergrundbild');c.append(wallpaper);if(boot.config.personalize){c.append(n('p','','Apps lassen sich auf dem Startbildschirm per Ziehen sortieren. Sichtbare Widgets:'));for(const[key,label]of [['next','Nächstes Spiel'],['news','Top News'],['live','Live-Ticker'],['transfers','Transfer-Ticker'],['notifications','Meine Hinweise']]){if(!boot.config.widgets.includes(key))continue;const l=n('label'),check=n('input');check.type='checkbox';check.checked=!boot.preferences.hidden_widgets.includes(key);check.onchange=()=>{boot.preferences.hidden_widgets=boot.preferences.hidden_widgets.filter(x=>x!==key);if(!check.checked)boot.preferences.hidden_widgets.push(key);change('preferences',{payload:JSON.stringify(boot.preferences)});};l.append(check,document.createTextNode(label));c.append(l);}}c.append(n('p','','Alle Inhalte stammen aus der virtuellen Welt von Royal Matchday. Aktualisierung: '+boot.config.interval+' Sekunden.'));}
 async function history(c){const d=await api('history');if(!c.isConnected)return;const visible=new Set(d.competitions.map(x=>x.key));for(const s of d.seasons.filter(s=>visible.has('league:'+s.liga_id)))c.append(row(s.name,s.league,()=>openApp('tables',{competition:'league:'+s.liga_id,season:s.id})));if(!c.children.length)empty(c,'Noch keine historischen Saisons verfügbar.');}
 async function statistics(c,p){const exchange=n('a','fp-link','Vereinsbörse öffnen →');exchange.href=root+'/?page=stockmarket&stock_tab=market';c.append(exchange);const list=(await api('competitions',{app:'statistics'})).competitions.filter(x=>x.kind==='league');if(!list.length){empty(c,'Keine Wettbewerbe.');return;}const key=p.competition||list[0].key;c.append(select(list.map(x=>[x.key,x.name]),key,v=>{current={app:'statistics',competition:v};render();},'Wettbewerb'));const d=await api('statistics',{competition:key});if(!c.isConnected)return;for(const a of d.players){const r=row(a.kunstname||[a.vorname,a.nachname].join(' '),a.club+' · '+a.goals+' Tore · '+a.assists+' Vorlagen');r.prepend(clubLogo(a.picture,a.club));c.append(r);}if(!d.players.length)empty(c,'Noch keine Spielerstatistiken.');}
 async function awards(c){const d=await api('awards');if(!c.isConnected)return;for(const a of d.awards)c.append(row(a.title||a.name,a.description||('Meisterschaften: '+a.championships)));if(!d.awards.length)empty(c,'Noch keine erfassten Auszeichnungen.');}
 async function embed(c,p){const wrap=c.parentElement;wrap.classList.add('fp-embedded');const frame=n('iframe');frame.title=p.app==='chat'?'Community Chat':'Community Forum';frame.src=root+'/fmpad-community.php?app='+p.app+(p.hash||'');frame.setAttribute('allow','clipboard-write');c.replaceWith(frame);}
 async function footballWorld(c) {
  const data=await api('football-world');
  if(!c.isConnected)return;
  const rank=new Intl.NumberFormat('de-DE',{minimumFractionDigits:2,maximumFractionDigits:2});
  const link=(label,query)=>{
   const a=n('a','fp-link',label);
   a.href=root+'/?page=today-in-ftg&'+new URLSearchParams(query);
   return a;
  };
  if(data.season)c.append(n('p','',data.season));
  c.append(n('h3','','World Live'));
  for(const entry of data.events)c.append(row(entry.title,entry.label+' · '+date(entry.time)));
  if(!data.events.length)empty(c,'Keine veröffentlichten Ereignisse.');
  c.append(link('Alle Ereignisse →',{section:'live'}),n('h3','','Führende Ligen'));
  for(const entry of data.leagues)c.append(row(entry.league_name,rank.format(entry.score)));
  if(!data.leagues.length)empty(c,'Keine Ligawertungen.');
  c.append(link('World Rankings →',{section:'rankings',mode:'leagues'}),n('h3','','Führende Nationen'));
  for(const entry of data.nations)c.append(link(entry.name+(entry.score===null?'':' · '+rank.format(entry.score)),{section:'nations',nation:entry.code}));
  c.append(link('Global Markets →',{section:'markets'}),link('World History →',{section:'history'}));
 }
 async function render(){if(!boot)return;const token=++seq;body.scrollTop=0;body.classList.toggle('fp-tv-watch',current.app==='fmtv'&&Boolean(current.show));body.classList.toggle('fp-tv-test',current.app==='fmtv'&&['studio','award-studio'].includes(current.tab));if(current.app==='home'){home();return;}const p={...current},a=p.app==='football-world'?{name:'Football World'}:boot.apps.find(x=>x.app_id===p.app);if(!a){current={app:'home'};home();return;}const c=appShell(a.name),loading=n('p','fp-empty','Wird geladen …');c.append(loading);try{const fn={'football-world':footballWorld,fmtv:(c,p)=>window.Fmtv.mount(c,p,api,root,openApp,back),score:scoreScreen,tables,notes,tasks,calendar,news,transfers,social,mail,notifications,favorites,settings,history,statistics,awards,chat:embed,forum:embed,media:(c,p)=>news(c,p,true),competitions:async(c)=>{const d=await api('competitions');if(c.isConnected)competitions(c,d.competitions,x=>openApp(x.kind==='league'?'tables':'score',{competition:x.key}));},help:c=>c.append(n('h2','','Willkommen auf deinem fmPad'),n('p','fp-prose','FMscore zeigt echte Spiele, Ergebnisse und freigegebene Live-Ereignisse. Markiere Spiele und Wettbewerbe mit ☆.\nNotizen und Aufgaben aus dem bisherigen Handy bleiben erhalten. Apps öffnen innerhalb des Tablets.\nÜber die untere Leiste gelangst du zurück oder zum Startbildschirm. Escape schließt das fmPad.'))}[p.app];await fn(c,p);loading.remove();if(token===seq&&p.scroll)body.scrollTop=p.scroll;}catch(e){loading.textContent=e.message;}}
 const watched=new Map();async function watch(){const d=await api('watch');for(const m of d.matches||[]){const key=m.status+':'+m.home_goals+':'+m.away_goals,old=watched.get(m.id);if(old&&old!==key)notice(m.home_name+' '+(m.home_goals??'–')+' : '+(m.away_goals??'–')+' '+m.away_name+' · '+(m.status==='finished'?'Beendet':m.status==='live'?'Live':'Anstehend'));watched.set(m.id,key);}}
 function schedule(){clearTimeout(refreshTimer);if(!opened||!boot)return;refreshTimer=setTimeout(async()=>{try{await watch();if(current.app==='score'&&!current.match){const scroll=body.scrollTop;await render();body.scrollTop=scroll;}else if(current.app==='score'&&current.match){const scroll=body.scrollTop;await render();body.scrollTop=scroll;}else if(current.app==='home'){boot=await api('bootstrap');home();}}catch(e){notice(e.message);}schedule();},Math.max(5,Number(boot.config.interval||15))*1000);}
 document.addEventListener('keydown',e=>{if(!opened)return;if(e.key==='Escape'){if(document.fullscreenElement)return;const tv=pad.querySelector('.fmtv-watch.is-tv .fmtv-full');if(tv){tv.click();return;}close();}if(e.key==='Tab'){const focus=[...pad.querySelectorAll('button,a[href],input,select,textarea,iframe,summary')].filter(e=>e.offsetParent&&!e.disabled),first=focus[0],last=focus.at(-1);if(e.shiftKey&&document.activeElement===first){e.preventDefault();last?.focus();}else if(!e.shiftKey&&document.activeElement===last){e.preventDefault();first?.focus();}}});
 const pageParams=new URLSearchParams(location.search);
 const showFromURL=pageParams.get('fmtv');
 async function scoreLink(){await open();if(boot)openApp('score');}
 if(pageParams.has('fmscore'))scoreLink();
 if(pageParams.has('fmpad-calendar'))openCalendarFromLink();
 async function openCalendarFromLink(){await open();if(boot)openApp('calendar');}
 document.addEventListener('click',event=>{
  if(event.target.closest('[data-fmscore-open]')&&!event.ctrlKey&&!event.metaKey){event.preventDefault();scoreLink();}
 });
 async function deepLink(id,chapter=''){await open();if(boot)openApp('fmtv',id?{show:id,chapter}:{});}
 if(pageParams.has('fmpad-tv')&&!showFromURL)deepLink('');
 if(showFromURL&&/^\d+$/.test(showFromURL))deepLink(showFromURL,pageParams.get('fmtv_award')||'');
 document.addEventListener('click',event=>{
  const link=event.target.closest('[data-fmtv-show]');
  if(link&&(!event.ctrlKey&&!event.metaKey)){event.preventDefault();deepLink(link.dataset.fmtvShow,link.dataset.fmtvAward||'');}
 });
 window.addEventListener('message',e=>{if(e.origin===location.origin&&e.source===pad.querySelector('iframe')?.contentWindow&&e.data?.type==='fmpad-close')close();});
})();
