/* Managerbüro: existing game data and the existing fmPad persistence API. */
(function(){
  'use strict';
  if(window.OfficeWorkspace)return;
  const roots=new WeakMap(),teams=['pro','reserve','youth'],views=['overview','planning','teams','contracts','agenda','reports','notes','reminders'];
  const labels={pro:'Profis',reserve:'Reserve',youth:'Jugend',all:'Alle'},icons={overview:'home',planning:'calendar',teams:'group',contracts:'file-text',agenda:'list-alt',reports:'bar-chart',notes:'edit',reminders:'briefcase'};
  const viewNames={overview:'Übersicht',planning:'Spielplanung',teams:'Mannschaften',contracts:'Verträge',agenda:'Manager-Agenda',reports:'Berichte & Analysen',notes:'Notizen',reminders:'Wiedervorlagen'};
  const number=n=>n===null||n===undefined?'–':new Intl.NumberFormat('de-DE',{maximumFractionDigits:0}).format(n);
  const dateTime=new Intl.DateTimeFormat('de-DE',{day:'2-digit',month:'2-digit',year:'numeric',hour:'2-digit',minute:'2-digit'});
  const shortTime=new Intl.DateTimeFormat('de-DE',{hour:'2-digit',minute:'2-digit'});
  function e(tag,cls,text){const n=document.createElement(tag);if(cls)n.className=cls;if(text!==undefined)n.textContent=text;return n;}
  function add(parent,...nodes){nodes.flat().filter(Boolean).forEach(n=>parent.append(n));return parent;}
  function icon(name){const n=e('i','icon-'+name);n.setAttribute('aria-hidden','true');return n;}
  function button(text,fn,cls){const n=e('button',cls||'ow-button',text);n.type='button';n.addEventListener('click',fn);return n;}
  function link(text,href,cls){const n=e('a',cls||'',text);try{const u=new URL(href,location.href);if(!['http:','https:'].includes(u.protocol))return e('span',cls||'',text);n.href=u.href;}catch(_){return e('span',cls||'',text);}return n;}
  function image(path,cls){if(!path)return null;try{const u=new URL(path,location.href);if(!['http:','https:'].includes(u.protocol)||u.origin!==location.origin)return null;const n=e('img',cls);n.src=u.href;n.alt='';n.loading='lazy';n.addEventListener('error',()=>{n.hidden=true;});return n;}catch(_){return null;}}
  function notice(text,kind){return e('p','ow-notice '+(kind||''),text);}
  function empty(text){return e('p','ow-empty',text);}
  function table(headers,rows){const t=e('table'),head=e('thead'),tr=e('tr');headers.forEach(x=>tr.append(e('th','',x)));head.append(tr);t.append(head);const body=e('tbody');rows.forEach(row=>{const r=e('tr');if(row.own)r.className='own';(row.cells||row).forEach((x,i)=>{const td=e('td',i?'':'');if(x instanceof Node)td.append(x);else td.textContent=x??'–';r.append(td);});body.append(r);});t.append(body);return add(e('div','ow-table-wrap'),t);}
  function select(label,options,value,fn){const l=e('label','',label),s=e('select');options.forEach(([v,t])=>{const o=e('option','',t);o.value=v;s.append(o);});s.value=value;s.addEventListener('change',()=>fn(s.value));l.append(s);return l;}
  function store(key,value){try{if(value===undefined)return JSON.parse(sessionStorage.getItem(key)||'null');sessionStorage.setItem(key,JSON.stringify(value));}catch(_){return null;}}
  class Workspace {
    constructor(root){this.root=root;this.data=JSON.parse(root.querySelector('[data-office-payload]').textContent);this.key='office2:'+this.data.user_id+':'+this.data.club.id;this.state=Object.assign({view:'overview',nextTeam:'pro',lastTeam:'pro',teamTeam:'pro',contractTeam:'all',weekTeam:'all',taskStatus:'open',teamPanel:'table',planningTeam:'pro',planningPanel:'next',reportTeam:'pro',contractSort:'end'},store(this.key)||{});
      const requested=new URL(location.href).searchParams.get('office_view');if(views.includes(requested))this.state.view=requested;if(!views.includes(this.state.view))this.state.view='overview';['nextTeam','lastTeam','teamTeam'].forEach(k=>{if(!teams.includes(this.state[k]))this.state[k]='pro';});['contractTeam','weekTeam'].forEach(k=>{if(!['all',...teams].includes(this.state[k]))this.state[k]='all';});
      this.draft=null;this.dirty=false;this.busy=false;this.csrf='';this.loadedAt=Date.now();this.message='';this.messageKind='';this.timer=null;this.render();this.schedule();this.ensureData();
      this.onVisible=()=>{if(document.visibilityState==='visible'&&Date.now()-this.loadedAt>60000&&!this.dirty&&!this.playerModal)this.refresh();};document.addEventListener('visibilitychange',this.onVisible);window.addEventListener('focus',this.onVisible);window.addEventListener('beforeunload',event=>{if(this.dirty){event.preventDefault();event.returnValue='';}});
    }
    set(values){Object.assign(this.state,values);store(this.key,this.state);const u=new URL(location.href);u.searchParams.set('office_view',this.state.view);history.replaceState(null,'',u);this.render();this.ensureData();}
    ensureData(){
      const view=this.state.view;
      if(['planning','reports','contracts'].includes(view)&&this.data.mode!==view&&this.attemptedView!==view){
        this.attemptedView=view;this.refresh(location.href,true);
      }else if(!['planning','reports','contracts'].includes(view))this.attemptedView='';
    }
    tabs(group,all=false){const box=e('div','ow-tabs');box.setAttribute('role','tablist');box.setAttribute('aria-label',group==='nextTeam'?'Mannschaft nächstes Spiel':group==='lastTeam'?'Mannschaft letztes Spiel':'Mannschaftsauswahl');(all?['all',...teams]:teams).forEach(key=>{const b=button(labels[key],()=>this.set({[group]:key}),this.state[group]===key?'active':'');b.dataset.owGroup=group;b.dataset.owTeam=key;b.setAttribute('role','tab');b.setAttribute('aria-selected',String(this.state[group]===key));b.tabIndex=this.state[group]===key?0:-1;b.addEventListener('keydown',event=>{if(!['ArrowLeft','ArrowRight','Home','End'].includes(event.key))return;const buttons=Array.from(box.children),i=buttons.indexOf(b),next=event.key==='Home'?0:event.key==='End'?buttons.length-1:(i+(event.key==='ArrowLeft'?-1:1)+buttons.length)%buttons.length;event.preventDefault();const k=buttons[next].dataset.owTeam;this.set({[group]:k});this.root.querySelector('[data-ow-group="'+group+'"][data-ow-team="'+k+'"]').focus();});box.append(b);});return box;}
    card(title,body,span=12,headAction=null,ico=''){const section=e('section','ow-card ow-span-'+span),header=e('header','ow-card-head'),h=e('h2');add(h,ico?icon(ico):null,document.createTextNode(title));add(header,h,headAction);return add(section,header,add(e('div','ow-card-body'),body));}
    money(n){const currency=this.data.currency;return n===null||n===undefined?'Nicht verfügbar':number(n)+' '+(!currency||currency==='EUR'?'€':currency);}
    status(text,kind=''){this.message=text;this.messageKind=kind;const n=this.root.querySelector('[data-ow-status]');if(n){n.textContent=text;n.className='ow-main-status '+(kind==='error'?'ow-notice error':'');}}
    render(){if(!this.root.isConnected)return;const d=this.data,screen=this.root.querySelector('[data-office-screen]');screen.replaceChildren();
      const hero=e('header','ow-hero');hero.style.backgroundImage='linear-gradient(90deg,#0b1730ba,#0b173095),url('+JSON.stringify(d.club.header||d.context+'/img/assets/stadium/asset_stadium_default_large_night.webp')+')';const heading=e('div');add(heading,e('h1','','Mein Managerbüro'),e('p','ow-club-subtitle','Dein täglicher Arbeitsplatz'));const club=e('div','ow-hero-club');add(club,image(d.club.picture),add(e('div'),e('strong','ow-club-name',d.club.name),e('small','ow-club-subtitle',[d.club.country,d.club.league,d.club.rank?d.club.rank+'. Platz':''].filter(Boolean).join(' · '))));const meta=add(e('div','ow-hero-meta'),e('strong','',d.club.date),e('span','',d.club.season?'Saison '+d.club.season:''));add(hero,heading,club,meta);screen.append(hero);
      const layout=e('div','ow-layout'),aside=e('aside','ow-side');const clubCard=e('section','ow-club'),title=add(e('div','ow-club-title'),image(d.club.picture),add(e('div'),e('strong','ow-club-name',d.club.name),e('small','ow-club-subtitle',[d.club.league,d.club.rank?d.club.rank+'. Platz':''].filter(Boolean).join(' · '))));const dl=e('dl');[['Vereinswert',this.money(d.club.value)],['Budget',this.money(d.club.budget)],['Fans',d.club.fans===null?'Nicht erfasst':number(d.club.fans)]].forEach(([k,v])=>dl.append(add(e('div'),e('dt','',k),e('dd','',v))));add(clubCard,title,dl);aside.append(clubCard);
      const nav=e('nav','ow-nav');nav.setAttribute('aria-label','Büro-Navigation');views.forEach(v=>{const b=button('',()=>this.set({view:v}),this.state.view===v?'active':'');b.dataset.owView=v;add(b,icon(icons[v]),document.createTextNode(viewNames[v]));if(v==='agenda'&&d.agenda.length)b.append(e('span','ow-count',d.agenda.length));if(v==='contracts'){const count=d.contracts.filter(x=>['critical','high'].includes(x.priority)).length;if(count)b.append(e('span','ow-count',count));}if(this.state.view===v)b.setAttribute('aria-current','page');nav.append(b);});aside.append(nav);
      const main=e('main','ow-main'),status=e('div','ow-main-status',this.message);status.dataset.owStatus='';status.setAttribute('role','status');main.append(status);if(this.messageKind==='error')status.className='ow-notice error';if(this.failedAt)status.append(button('Erneut versuchen',()=>this.refresh(this.failedTarget||location.href,true)));d.warnings.forEach(w=>main.append(notice(w)));const grid=e('div','ow-grid');main.append(grid);add(layout,aside,main);screen.append(layout);
      switch(this.state.view){case 'overview':this.overview(grid);break;case 'planning':this.planning(grid);break;case 'teams':grid.append(this.teamCard(12));break;case 'contracts':grid.append(this.contractCard(true));break;case 'agenda':this.agendaView(grid);break;case 'reports':this.reports(grid);break;case 'notes':this.notes(grid);break;case 'reminders':this.reminders(grid);break;}
    }
    matchCard(last){const key=this.state[last?'lastTeam':'nextTeam'],tier=this.data.tiers[key],m=tier[last?'last':'next'][0],body=e('div','ow-match-content');if(!tier.exists)body.append(empty(key==='reserve'?'Für diesen Verein ist keine Reservemannschaft vorhanden.':'Die Jugendmannschaft ist nicht verfügbar.'));else if(tier.error)body.append(notice('Die Spieldaten konnten nicht geladen werden. Bitte erneut versuchen.','error'));else if(!m){
        const waiting=add(e('div','ow-match-empty'),icon('calendar'),e('strong','',last?'Noch kein abgeschlossenes Spiel':'Kein Spiel angesetzt'),
          e('small','',last?'Das letzte Ergebnis erscheint hier nach dem Spiel.':'Für diese Mannschaft steht noch keine weitere Begegnung fest.'));
        if(this.data.club.header)waiting.style.backgroundImage='linear-gradient(90deg,#0b1730dc,#0b1730b5),url('+JSON.stringify(this.data.club.header)+')';
        body.append(waiting,add(e('div','ow-actions'),link('Spielplan öffnen →',tier.schedule_url,'ow-button')));
      }else{
        body.append(this.ticket(m,last));const actions=e('div','ow-actions');if(last){add(actions,link('Spielbericht →',m.url,'ow-button primary'),m.analysis_url?link('Taktische Analyse',m.analysis_url,'ow-button'):null,link('Statistik',m.stats_url,'ow-button'));if(m.highlights_url)actions.append(link('Highlights',m.highlights_url,'ow-button'));}
        else{add(actions,m.status==='Live'?link('Zum Liveticker →',m.url,'ow-button primary'):button('Spielvorbereitung',()=>this.openAvailability(key),'ow-button primary'),link('Aufstellung & Taktik',tier.formation_url,'ow-button'),link('Spielplan',tier.schedule_url,'ow-button'),link('Gegner',m.opponent_url,'ow-button'),m.ticketing_url?link('Ticketing',m.ticketing_url,'ow-button'):null);const lineup=tier.lineup;if(lineup)body.append(e('div','ow-result-detail',lineup.text+(lineup.automatic?'':' · '+lineup.starters+' Startspieler')));}
        body.append(actions);
      }
      const card=this.card(last?'Letztes Spiel':'Nächstes Spiel',body,6,this.tabs(last?'lastTeam':'nextTeam'),'calendar');card.dataset.owMatchCard=last?'last':'next';return card;
    }
    crest(name,path,showName=false){
      const box=e('span','ow-crest');box.title=name||'';box.setAttribute('aria-label',name||'');
      const img=image(path),caption=e('strong','ow-crest-name',name||'');
      if(img){img.alt=name||'';caption.hidden=!showName;img.addEventListener('error',()=>{caption.hidden=false;});}
      return add(box,img,caption);
    }
    fixtureTeams(m,last,showNames=false){
      return add(e('div','ow-ticket-teams'),this.crest(m.home,m.home_picture,showNames),
        e('strong','ow-fixture-score',last?m.score.home+' : '+m.score.guest:'VS'),this.crest(m.guest,m.guest_picture,showNames));
    }
    ticket(m,last){
      const ticket=e('div','ow-ticket'),main=e('div','ow-ticket-main');
      main.style.backgroundImage='linear-gradient(135deg,#0b1730e8,#0b173077 48%,#0b1730e8),url('+JSON.stringify(m.background)+')';
      main.style.backgroundPosition='center,'+(m.focus_x??50)+'% '+(m.focus_y??50)+'%';
      add(main,add(e('div','ow-ticket-competition'),image(m.competition_logo),e('span','',[m.competition,m.round].filter(Boolean).join(' · '))),
        add(e('div','ow-ticket-central'),this.fixtureTeams(m,last),m.stadium?e('div','ow-ticket-stadium',m.stadium):null),
        add(e('div','ow-ticket-bottom'),e('span','',m.date),e('span','',m.time+' Uhr'),e('span','',m.venue)));
      const stub=add(e('div','ow-ticket-stub'),e('div','ow-barcode'),e('span','ow-status '+(m.outcome||''),last?this.outcome(m):m.status),e('small','','#'+m.id),e('small','','Keine Einlassfunktion'));
      const wrap=add(e('div'),add(ticket,main,stub));
      const details=[];
      if(last&&m.score.regular)details.push('90 Min. '+m.score.regular.home+':'+m.score.regular.guest);
      if(last&&m.score.extra)details.push('n. V. '+m.score.extra.home+':'+m.score.extra.guest);
      if(last&&m.score.penalties)details.push('n. E. '+m.score.penalties.home+':'+m.score.penalties.guest);
      if(details.length)wrap.append(e('p','ow-result-detail',details.join(' · ')));
      return wrap;
    }
    outcome(m){return ({win:'Sieg',draw:'Unentschieden',loss:'Niederlage'})[m.outcome]||m.status;}
    segments(key,values,changes={}){
      const box=e('div','ow-tabs ow-segments');
      for(const [value,label] of values){
        const active=this.state[key]===value;
        const item=button(label,()=>this.set({[key]:value,...changes}),active?'active':'');
        item.setAttribute('aria-pressed',String(active));box.append(item);
      }
      return box;
    }
    openAvailability(key){this.set({view:'overview',nextTeam:key});this.root.querySelector('[data-ow-availability]')?.scrollIntoView({block:'center',behavior:'smooth'});}
    availabilityCard(){const tier=this.data.tiers[this.state.nextTeam],a=tier.availability,box=e('div');if(!tier.exists)box.append(empty('Mannschaft nicht verfügbar.'));else if(!a)box.append(notice('Verfügbarkeitsdaten konnten nicht geladen werden.','error'));else{
        const kpis=e('div','ow-kpis');[['Verfügbar',a.available,'✓',''],['Verletzt',a.injured,'+','injury'],['Gesperrt',a.blocked,'!','block']].forEach(([label,value,symbol,cls])=>kpis.append(add(e('div','ow-kpi'),e('i','ow-indicator '+cls,symbol),add(e('div'),e('b','',number(value)),e('span','',label)))));box.append(kpis);
        if(!a.for_match)box.append(e('p','ow-muted','Kein nächstes Spiel: wettbewerbsbezogene Sperren und Verfügbarkeit werden noch nicht bewertet.'));
        const rows=a.rows.map(p=>[link(p.name+(p.position?' · '+p.position:''),p.url),p.reasons.map(r=>r.text+' · '+r.duration).join('; ')]);
        const headings=['Spieler','Ausfallgrund / verbleibend'];
        if(rows.length)box.append(table(headings,rows.slice(0,3)));
        else box.append(empty(a.for_match?'Keine bekannten Ausfälle für dieses Spiel.':'Keine aktuell bekannten Verletzungen.'));
        if(rows.length>3)box.append(add(e('details','ow-activity-more'),e('summary','',number(rows.length-3)+' weitere Ausfälle'),table(headings,rows.slice(3))));
        box.append(add(e('div','ow-actions'),link('Kader öffnen',tier.squad_url,'ow-button'),link('Aufstellung öffnen',tier.formation_url,'ow-button')));
      }
      const c=this.card('Kaderverfügbarkeit · '+tier.label,box,4,null,'medkit');c.dataset.owAvailability='';return c;
    }
    grade(value){return Number(value)>0?Number(value).toLocaleString('de-DE',{minimumFractionDigits:1,maximumFractionDigits:2}):'–';}
    metrics(values){
      return add(e('div','ow-metrics'),...values.map(([label,value])=>add(e('div'),e('strong','',value??'–'),add(e('small'),({Gelb:'🟨','Gelb-Rot':'🟨🟥',Rot:'🟥'})[label]?this.statIcon(label,({Gelb:'🟨','Gelb-Rot':'🟨🟥',Rot:'🟥'})[label]):null,document.createTextNode(label)))));
    }
    playerPortrait(player){
      // Same initials fallback as the squad cards, including when an uploaded portrait has disappeared.
      const initials=String(player.name||'').trim().split(/\s+/).filter(Boolean).slice(0,2).map(word=>Array.from(word)[0]).join('').toUpperCase();
      const photo=image(player.picture),fallback=e('span','ow-portrait-fallback',initials);
      if(photo){fallback.hidden=true;photo.addEventListener('error',()=>{fallback.hidden=false;});}
      const wrap=add(e('span','ow-contract-portrait'),photo,fallback);
      wrap.setAttribute('aria-hidden','true');
      return wrap;
    }
    contractIdentity(player){
      const profile=link('',player.url,'ow-contract-player');profile.setAttribute('aria-label',player.name);
      return add(profile,this.playerPortrait(player),add(e('span'),e('strong','',player.name),
        e('small','ow-contract-player-meta',[player.position,player.age!=null?player.age+' Jahre':''].filter(Boolean).join(' · '))));
    }
    contractBadge(player){
      const level=player.priority==='critical'?'critical':player.priority==='high'?'high':'neutral';
      const badge=e('span','ow-contract-badge '+level,player.remaining);
      badge.title=level==='critical'?'Vertrag endet bald oder ist abgelaufen':level==='high'?'Verlängerung zeitnah prüfen':'Vertragslaufzeit';
      return badge;
    }
    contractKpis(tiers,players,performance){
      const sizes=tiers.map(t=>t.roster_size),salaries=tiers.filter(t=>t.roster_size>0).map(t=>t.season_salary);
      let sum=0,count=0;
      for(const player of players){
        const stat=performance(player),rated=Number(stat?.rated),grade=Number(stat?.grade_avg);
        if(rated>0&&grade>0){sum+=rated*grade;count+=rated;}
      }
      const urgent=players.filter(p=>p.priority==='critical'||p.priority==='high').length;
      const known=tiers.length&&sizes.every(n=>n!=null);
      const values=[['Spieler im Kader',known?sizes.reduce((a,b)=>a+Number(b),0):null],['Bald auslaufende Verträge',known?urgent:null]];
      if(known&&salaries.length&&salaries.every(n=>n!=null))values.push(['Saison-Grundgehälter',this.money(salaries.reduce((a,b)=>a+Number(b),0))]);
      if(count)values.push(['Kader-Ø · '+count+' benotete Einsätze',this.grade(sum/count)]);
      return this.metrics(values);
    }
    statIcon(label,char){
      const badge=e('span','ow-stat-icon',char);
      badge.title=label;badge.setAttribute('aria-hidden','true');return badge;
    }
    contractTable(rows,lookup,selection){
      const headings=[
        ['Spieler','','player'],['Position','','position'],['Alter','age','age'],
        ['Einsätze','matches','stat','👕'],['Tore','goals','stat','⚽'],['Vorlagen','assists','stat','🎯'],['Ø Note','grade_avg','grade','★'],
        ['Vertragsende','end','end'],['Restlaufzeit','remaining','remaining']
      ];
      if(this.state.contractFinance)headings.push(['Marktwert','market','finance'],['Gehalt','salary','finance']);
      headings.push(['Aktion','','actions']);
      const grid=e('table','ow-contract-table'),head=e('thead'),heading=e('tr'),body=e('tbody');
      headings.forEach(([name,key,cls,symbol])=>{
        const th=e('th','ow-col-'+cls);th.scope='col';
        const active=this.state.contractSort===key,ascending=this.state.contractDirection!=='desc';
        if(key&&active)th.setAttribute('aria-sort',ascending?'ascending':'descending');
        const sort=button('',()=>this.set({contractSort:key,contractDirection:active&&ascending?'desc':'asc'}),'ow-contract-sort');
        add(key?sort:th,symbol?this.statIcon(name,symbol):null,e('span','',name),key&&active?e('span','ow-sort-arrow',ascending?'↑':'↓'):null);
        if(key)th.append(sort);
        heading.append(th);
      });
      add(grid,add(head,heading),body);
      rows.forEach(player=>{
        const v=lookup(player),row=e('tr','ow-contract-row');
        const openDetails=event=>this.showPlayer(player,selection,event.currentTarget);
        const toggle=button('Kennzahlen',openDetails,'ow-button ow-stat-toggle');
        toggle.dataset.owPlayer=player.team+'-'+player.id;
        toggle.setAttribute('aria-haspopup','dialog');
        toggle.setAttribute('aria-label','Kennzahlen für '+player.name);
        const open=value=>{
          const control=button(String(value??'–'),openDetails,'ow-stat-open');
          control.setAttribute('aria-haspopup','dialog');
          control.title='Leistungsdetails für '+player.name;
          return control;
        };

        const cells=[this.contractIdentity(player),player.position,player.age,open(v?.matches),open(v?.goals),open(v?.assists),open(this.grade(v?.grade_avg)),player.end_label,this.contractBadge(player)];
        if(this.state.contractFinance)cells.push(this.money(player.market),this.money(player.salary));
        cells.push(add(e('div','ow-contract-actions'),toggle,player.negotiate_url?link('Vertrag',player.negotiate_url,'ow-button'):null));
        cells.forEach((cell,index)=>{
          const td=e('td','ow-col-'+headings[index][2]);td.dataset.label=headings[index][0];
          if(cell instanceof Node)td.append(cell);else td.textContent=cell??'–';
          row.append(td);
        });
        body.append(row);
      });
      return add(e('div','ow-table-wrap ow-contract-wrap'),grid);
    }
    contractCard(full=false){
      const box=e('div'),filter=this.state.contractTeam;
      let rows=this.data.contracts.filter(c=>filter==='all'||c.team===filter);
      if(!full){
        const teamFilter=select('Mannschaft',[['all','Alle'],...teams.map(t=>[t,labels[t]])],filter,v=>this.set({contractTeam:v}));
        teamFilter.classList.add('ow-contract-compact-filter');
        box.append(teamFilter);
        if(rows.length)box.append(table(['Spieler','Vertragsende','Restlaufzeit'],rows.slice(0,3).map(c=>[this.contractIdentity(c),c.end_label,this.contractBadge(c)])));
        else box.append(empty('Keine auswertbaren Vertragslaufzeiten.'));
        return this.card('Auslaufende Verträge',box,4,button('Alle Verträge →',()=>this.set({view:'contracts'}),'ow-head-link'),'file-text');
      }
      const roster=rows;
      const selectedTiers=Object.values(this.data.tiers).filter(t=>t.exists&&(filter==='all'||t.key===filter));
      const stats=rows.flatMap(c=>c.performance||[]);
      const seasonRows=[...selectedTiers.filter(t=>t.season_id>0&&t.season).map(t=>({season_id:t.season_id,season_label:t.season})),...stats];
      const seasons=this.options(seasonRows.map(x=>({...x,season_label:x.season_label||(Number(x.season_id)?'Saison '+x.season_id:'Ohne Saisonzuordnung')})),'season_id','season_label').sort((a,b)=>Number(b[0])-Number(a[0]));
      const defaultSeason=selectedTiers.find(t=>t.season_id>0)?.season_id;
      const preferred=seasons.some(([v])=>v===String(defaultSeason))?String(defaultSeason):(seasons[0]?.[0]||'');
      const season=seasons.some(([v])=>v===this.state.contractSeason)?this.state.contractSeason:preferred;
      const competitions=this.options(stats.filter(x=>String(x.season_id)===season),'comp_key','comp_label');
      const comp=competitions.some(([v])=>v===this.state.contractComp)?this.state.contractComp:'';
      const positions=this.options(rows,'position');
      const position=positions.some(([v])=>v===this.state.contractPosition)?this.state.contractPosition:'';
      const sortOptions=[['end','Vertragsende'],['remaining','Restlaufzeit'],['age','Alter'],['matches','Einsätze'],['goals','Tore'],['assists','Vorlagen'],['grade_avg','Durchschnittsnote'],['market','Marktwert'],['salary','Gehalt']];
      const filters=add(e('div','ow-filter-row ow-filters'),select('Saison',seasons.length?seasons:[['','Ohne Saisonstatistik']],season,v=>this.set({contractSeason:v,contractComp:''})),
        select('Wettbewerb',[['','Gesamt · inklusive Freundschaftsspiele'],...competitions],comp,v=>this.set({contractComp:v})),
        select('Position',[['','Alle'],...positions],position,v=>this.set({contractPosition:v})),
        select('Laufzeit',[['','Alle'],['due','Kritisch oder dringend'],['season','Saisonverträge'],['date','Mit Enddatum']],this.state.contractDuration||'',v=>this.set({contractDuration:v})),
        select('Sortierung',sortOptions,this.state.contractSort,v=>this.set({contractSort:v,contractDirection:['end','remaining','age','grade_avg'].includes(v)?'asc':'desc'})),
        button(this.state.contractFinance?'Finanzen ausblenden':'Finanzen einblenden',()=>this.set({contractFinance:!this.state.contractFinance})));

      const duration=this.state.contractDuration;
      rows=rows.filter(c=>(!position||c.position===position)&&(!duration||(duration==='date'?c.end!=null:duration==='season'?c.seasons!=null:['critical','high'].includes(c.priority))));
      const data=c=>(c.performance||[]).find(p=>String(p.season_id)===season&&p.comp_key===comp);
      const squadTabs=this.tabs('contractTeam',true);
      squadTabs.classList.add('ow-contract-teams');
      squadTabs.setAttribute('aria-label','Verträge nach Mannschaft');
      box.append(squadTabs,this.contractKpis(selectedTiers,roster,data),filters);
      if(this.data.mode!=='contracts')box.append(notice('Vertragsdaten sind verfügbar. Leistungswerte werden nachgeladen.'));
      else if(!stats.length)box.append(notice('Für diese Mannschaft sind keine Saisonstatistiken verfügbar.'));
      const key=this.state.contractSort,dir=this.state.contractDirection==='desc'?-1:1;
      const val=c=>key==='end'?c.end??c.seasons:key==='remaining'?c.days??c.seasons:key in c?c[key]:data(c)?.[key];
      rows.sort((a,b)=>{
        if(['end','remaining'].includes(key)&&((a.days==null)!==(b.days==null)))return a.days==null?1:-1;
        const x=val(a),y=val(b);
        return x==null?(y==null?0:1):y==null?-1:dir*(Number(x)-Number(y));
      });
      if(rows.length)box.append(this.contractTable(rows,data,{season,comp}));
      else box.append(empty(!selectedTiers.length&&filter==='reserve'?'Für diesen Verein ist keine Reserve verfügbar.':
        !selectedTiers.length&&filter==='youth'?'Für diesen Verein ist keine Jugend verfügbar.':'Keine Spieler für diese Auswahl.'));
      box.append(e('p','ow-muted','Saisonlaufzeiten entsprechen dem Vertrag im Spiel. Leistungswerte umfassen die gespeicherten Einsätze des Spielers, auch bei früheren Vereinen.'));
      return this.card('Verträge & Spielerleistungen',box,12,null,'file-text');
    }
    showPlayer(player,selection,opener){
      if(this.playerModal||!window.OfficePlayerMetrics)return;
      this.playerModal=new window.OfficePlayerMetrics(this,{e,add,icon,button,link,image,empty,table},player,selection,opener);
    }

    agendaItem(task){const row=e('li','ow-item'),text=add(e('div'),e('strong','',task.title),e('small','',task.description));add(row,e('i','ow-priority '+task.priority),text);if(task.due)text.append(e('small','','Fällig '+new Date(task.due*1000).toLocaleDateString('de-DE')));if(task.url)row.append(link('›',task.url,'ow-open'));else row.append(button('›',()=>task.target==='availability'?this.openAvailability(task.team):this.set({view:task.target||'agenda'}),'ow-open'));return row;}
    agendaCard(){
      const tasks=this.data.agenda, body=e('div');
      const cutoff=new Date(this.data.now*1000);
      cutoff.setDate(cutoff.getDate()+6);
      cutoff.setHours(23,59,59,999);
      const counts=[
        ['Dringende Aufgaben',tasks.filter(t=>t.priority==='critical'||t.due&&t.due<=this.data.now).length,'exclamation-sign'],
        ['Anstehende Fristen',tasks.filter(t=>t.due>this.data.now&&t.due*1000<=cutoff).length,'calendar'],
        ['Wiedervorlagen',tasks.filter(t=>t.task_id).length,'bookmark'],
        ['Offene Entscheidungen',this.data.mailbox?.counts.action??null,'check'],
      ];
      const approvals=this.data.dashboard?.approvalCount||0;
      if(!tasks.length&&!approvals) body.append(add(e('div','ow-agenda-empty'),icon('ok-sign'),e('strong','','Alles erledigt!'),e('small','','Aktuell sind keine offenen Aufgaben erfasst.')));
      body.append(add(e('ul','ow-summary-counts'),...counts.map(([label,value,symbol])=>
        add(e('li'),icon(symbol),e('span','',label),e('strong','',number(value))))));
      if(tasks.length)body.append(add(e('ul','ow-list ow-agenda-preview'),...tasks.slice(0,3).map(t=>this.agendaItem(t))));
      if(approvals)body.append(button(number(approvals)+' Mitarbeitervorschläge prüfen →',()=>this.set({view:'agenda',taskStatus:'open'}),'ow-button'));
      return this.card('Manager-Agenda',body,5,button('Alle Aufgaben →',()=>this.set({view:'agenda',taskStatus:'open'}),'ow-head-link'),'list-alt');
    }
    standings(tier){
      if(!tier.standings.length)return empty(tier.table_notice||'Keine aktuelle Tabelle verfügbar.');
      return table(['#','Verein','Sp.','S','U','N','Tore','Gegentore','Diff.','Pkt.'],
        tier.standings.map(r=>({own:r.own,cells:[r.rank,add(e('span','ow-person'),image(r.picture),e('span','',r.name)),
          r.played,r.wins,r.draws,r.losses,r.goals,r.against,(r.difference>0?'+':'')+r.difference,r.points]})));
    }
    matchRow(m,last,compact=false,featured=false){
      const info=add(e('div','ow-match-date'),e('strong','',m.weekday+' · '+m.date),e('small','',m.time+' Uhr'));
      const competition=add(e('div','ow-match-comp'),image(m.competition_logo),add(e('div'),e('strong','',m.competition),
        e('small','',[m.round,m.venue].filter(Boolean).join(' · ')),e('small','',last?m.status+' · '+this.outcome(m):m.status)));
      const actions=add(e('div','ow-actions'),link(last?'Spielbericht':m.status==='Live'?'Liveticker':'Öffnen',m.url,'ow-button primary'));
      if(!last&&m.formation_url)actions.append(link('Vorbereiten',m.formation_url,'ow-button'));
      if(last&&m.analysis_url)actions.append(link('Analyse',m.analysis_url,'ow-button'));
      if(last&&!compact){
        actions.append(link('Statistik',m.stats_url,'ow-button'));
        if(m.highlights_url)actions.append(link('Highlights',m.highlights_url,'ow-button'));
      }
      return add(e('article','ow-match-row'+(compact?' compact':'')+(featured?' featured':'')),info,this.fixtureTeams(m,last,!compact),competition,actions);
    }
    teamCard(span){
      const tier=this.data.tiers[this.state.teamTeam],body=e('div');
      if(!tier.exists)body.append(empty('Diese Mannschaft ist nicht verfügbar.'));
      else{
        const form=e('div','ow-form-results');
        (tier.form||[]).forEach(result=>form.append(e('span','ow-status '+result,({win:'S',draw:'U',loss:'N'})[result])));
        add(body,add(e('div','ow-team-head'),this.crest(tier.label,this.data.club.picture),
          add(e('div'),e('h3','',this.data.club.name+' · '+tier.label),
            e('p','ow-muted',[tier.league,tier.rank?'Platz '+tier.rank:'',tier.roster_size==null?'':tier.roster_size+' Spieler'].filter(Boolean).join(' · '))),
          form.childElementCount?add(e('div'),e('small','','Letzte Ligaspiele'),form):null),
          this.segments('teamPanel',[['table','Tabelle'],['last','Ergebnisse'],['next','Spielplan']]));
        const panel=this.state.teamPanel;
        if(panel==='table')body.append(this.standings(tier));
        else {
          const matches=tier[panel].slice(0,5);
          matches.forEach(m=>body.append(this.matchRow(m,panel==='last',true)));
          if(!matches.length)body.append(empty('Keine Begegnungen in dieser Ansicht.'));
        }
        body.append(add(e('div','ow-actions'),link('Kader öffnen',tier.squad_url,'ow-button'),link('Aufstellung öffnen',tier.formation_url,'ow-button'),link('Spielplan öffnen',tier.schedule_url,'ow-button'),tier.table_url?link('Tabelle öffnen',tier.table_url,'ow-button'):null));
      }
      return this.card('Mannschaften',body,span,this.tabs('teamTeam'),'group');
    }
    weekCard(span=5,full=false){const body=e('div'),controls=e('div','ow-filter-row');controls.append(this.tabs('weekTeam',true));const nav=e('div','ow-week-links');[['‹',this.data.week_prev_url],['Heute',this.data.today_url],['›',this.data.week_next_url]].forEach(([text,url])=>nav.append(button(text,()=>this.refresh(url,true))));controls.append(nav);body.append(controls);const grid=e('div','ow-week-grid');
      this.data.week.forEach(day=>{const col=add(e('section','ow-day'+(day.today?' today':'')),e('strong','',day.weekday),e('strong','',day.date)),events=day.events.filter(x=>this.state.weekTeam==='all'||x.team==='all'||x.team===this.state.weekTeam);if(!events.length)col.append(e('p','ow-muted','Keine gespeicherten Termine'));events.forEach((event,i)=>{const item=event.url?link('',event.url,'ow-day-event '+event.type):e('div','ow-day-event '+event.type);item.title=[event.title,event.meta,event.result||event.time].filter(Boolean).join(' · ');add(item,event.picture?image(event.picture):icon({match:'futbol',training:'user',rest:'bed',personal:'calendar'}[event.type]||'calendar'),e('b','',event.title),e('small','',event.meta),e('b','',event.result||event.time));if(!full&&i>=2){let details=col.querySelector('details');if(!details){details=add(e('details'),e('summary','',String(events.length-2)+' weitere Termine'));col.append(details);}details.append(item);}else col.append(item);});grid.append(col);});if(!this.data.week.length)body.append(notice('Wochenplanung konnte nicht geladen werden.','error'));else body.append(grid);body.append(e('p','ow-muted','Training und Ruhetage erscheinen nur aus gespeicherten Plänen. Ein freier Kalendertag ist kein automatisch angesetzter Ruhetag.'));
      return this.card('Wochenplanung · '+(this.state.weekTeam==='all'?'Alle Mannschaften':labels[this.state.weekTeam]),body,span,full?null:button('Kalender öffnen →',()=>this.set({view:'planning'}),'ow-head-link'),'calendar');
    }
    overview(grid){
      grid.classList.add('ow-overview-grid');
      grid.append(add(e('div','ow-fixture-pair ow-span-12'),this.matchCard(false),this.matchCard(true)),this.mailboxCard(),this.agendaCard(),
        this.availabilityCard(),this.contractCard(),this.campusCard(),this.clubMetrics(),this.compactWeek(),this.activityCard());
      this.templateCard(grid,'draws','Pokalauslosungen','trophy');
      this.templateCard(grid,'reports','Mitarbeiterberichte','file-text');
    }
    templateCard(grid,key,title,symbol){
      const template=this.root.querySelector('[data-office-'+key+']');
      if(template)grid.append(this.card(title,template.content.cloneNode(true),12,null,symbol));
    }
    eventRow(event,showPreview=true){
      const row=event.url?link('',event.url,'ow-event-row'):e('div','ow-event-row');
      const today=new Date(this.data.now*1000),date=new Date(event.event_at*1000);
      const sameDay=today.toDateString()===date.toDateString();
      const categoryIcons={sponsors:'briefcase',campus:'building',stadium:'building',medical:'medkit',finance:'money',
        fanshop:'shopping-cart',match:'trophy',training:'calendar',staff:'user',contracts:'file-text',managers:'group'};
      const symbol=event.icon||categoryIcons[event.category]||'envelope';
      const description=[event.name,showPreview?event.detail:''].filter(Boolean).join(' · ');
      return add(row,add(e('span','ow-event-icon'),icon(symbol)),
        add(e('span','ow-event-copy'),e('strong','',event.label),description?e('small','',description):null),
        event.event_at?e('time','',sameDay?shortTime.format(date):date.toLocaleDateString('de-DE')):null,
        event.url?icon('angle-right'):null);
    }
    mailboxCard(){
      const inbox=this.data.mailbox,body=e('div');
      if(inbox){
        const counts=e('div','ow-overview-stats');
        for(const [key,label,symbol] of [['unread','Ungelesen','envelope'],['action','Offen','check'],['important','Wichtig','exclamation-sign']]){
          counts.append(add(link('',inbox.filters[key],'ow-overview-stat'),icon(symbol),
            e('strong','',number(inbox.counts[key])),e('small','',label)));
        }
        body.append(counts);
        if(inbox.recent.length)inbox.recent.forEach(event=>{const row=this.eventRow(event);row.classList.add('ow-mailbox-letter');body.append(row);});
        else body.append(empty('Dein Posteingang ist leer.'));
      }
      const card=this.card('Nachrichten & Entscheidungen',body,7,inbox?link('Zur Nachrichtenzentrale →',inbox.url):null,'envelope');
      card.classList.add('ow-mailbox');
      return card;
    }
    progress(label,value){
      const progress=e('progress');progress.max=100;progress.value=value;progress.setAttribute('aria-label',label);
      return add(e('div','ow-progress'),add(e('div'),e('span','',label),e('strong','',number(value)+' %')),progress);
    }
    financeTrend(values){
      const min=Math.min(...values),range=Math.max(...values)-min;
      return add(e('div','ow-finance-trend'),add(e('div','ow-trend-bars'),...values.map((value,index)=>{
        const bar=e('span');bar.style.height=(range?20+80*(value-min)/range:50)+'%';
        bar.title=(index===0?'Beginn des Zeitraums':index===values.length-1?'Summe im Zeitraum':'Nach Buchungstag')+' · '+this.money(value);
        return bar;
      })),e('small','ow-muted','Kumulierte Buchungen · 30 Tage'));
    }
    campusCard(){
      const campus=this.data.dashboard?.metrics?.campus,project=campus?.project,body=e('div');
      if(project){
        const date=new Date(project.end*1000).toLocaleDateString('de-DE');
        body.append(add(e('div','ow-project'),image(campus.image),add(e('div'),e('strong','',project.label),
          e('small','', (project.waiting?'In Warteschlange · ':'Fertigstellung · ')+date),this.progress('Baufortschritt',project.progress))));
      } else body.append(empty(campus?.value==='0'?'Keine laufenden Bauprojekte.':'Keine Projektdetails verfügbar.'));
      const card=this.card('Vereinsentwicklung',body,4,campus?link('Zum Vereinsgelände →',campus.url):null,'building');
      card.classList.add('ow-campus-panel');
      return card;
    }
    clubMetrics(){
      const dashboard=this.data.dashboard, body=e('div');
      const metrics=e('div','ow-club-metrics');
      for(const [key,metric] of Object.entries(dashboard?.metrics||{})){
        const tile=add(e('section','ow-metric ow-metric-'+key),add(e('h3'),icon(metric.icon),e('span','',metric.title)),
          e('strong','ow-metric-value',metric.value??'–'),e('small','ow-metric-label',metric.label));
        if(metric.facts?.length)tile.append(add(e('ul','ow-metric-facts'),...metric.facts.map(fact=>e('li','',fact))));
        if(metric.trend?.length)tile.append(this.financeTrend(metric.trend));
        if(metric.image) add(tile,image(metric.image,'ow-metric-image'));
        if(metric.progress!=null)tile.append(this.progress(key==='fans'?'Fanstimmung':'Baufortschritt',metric.progress));
        tile.append(link(metric.action+' →',metric.url,'ow-metric-link'));
        metrics.append(tile);
      }
      if(metrics.childElementCount)body.append(metrics);
      else body.append(empty('Vereinskennzahlen sind derzeit nicht verfügbar.'));
      const related=(dashboard?.optionalLinks||[]).map(([title,detail,url])=>link(title+' · '+detail+' →',url,'ow-button'));
      if(related.length)body.append(add(e('div','ow-actions'),related));
      return this.card('Vereinskennzahlen',body,12,null,'bar-chart');
    }
    compactWeek(){
      const body=e('div','ow-compact-week'),days=this.data.week_today??this.data.week;
      for(const day of days){
        const cell=add(e('div','ow-day'+(day.today?' today':'')),e('strong','',day.weekday),e('strong','',day.date));
        const events=day.events.filter(event=>event.sort>=this.data.now||(['training','rest'].includes(event.type)&&!event.time));
        for(const event of events.slice(0,1)){
          const item=event.url?link('',event.url,'ow-day-event'):e('div','ow-day-event');
          const symbol={match:'futbol',personal:'calendar',training:'user',rest:'bed',deadline:'bell',campus:'building'}[event.type]||'calendar';
          item.title=[event.title,event.meta,event.time].filter(Boolean).join(' · ');
          cell.append(add(item,event.picture?image(event.picture):icon(symbol),e('b','',event.title)));
        }
        if(!events.length)cell.append(e('small','ow-muted','Keine Termine'));
        if(events.length>1)cell.append(button('+'+(events.length-1)+' weitere',()=>this.openPlanning(),'ow-week-more'));
        body.append(cell);
      }
      return this.card('Deine nächsten 7 Tage',days.length?body:empty('Kalenderdaten sind derzeit nicht verfügbar.'),
        6,button('Kalender öffnen →',()=>this.openPlanning(),'ow-head-link'),'calendar');
    }
    openPlanning(){
      this.set({view:'planning',weekTeam:'all'});
      this.root.querySelector('.ow-planning-calendar')?.scrollIntoView({block:'start'});
    }
    activityCard(){
      const dashboard=this.data.dashboard,last=dashboard?.last,body=e('div');
      if(last){
        const recent=dashboard.recent, delta=Number(recent.fans);
        body.append(add(e('div','ow-overview-stats ow-visit-stats'),...[
          ['Spiele',number(recent.played),'trophy'],['Fanentwicklung',(delta===0?'±':delta>0?'+':'')+number(delta),'group'],
          ['Einnahmen',this.money(recent.cash.income),'arrow-down'],['Ausgaben',this.money(Math.abs(recent.cash.expenses)),'arrow-up'],
        ].map(([label,value,symbol])=>add(e('div','ow-overview-stat'),icon(symbol),e('strong','',value),e('small','',label)))));
        body.append(e('h3','ow-activity-heading','Aktivitäten in deinem Verein'));
        recent.events.slice(0,3).forEach(event=>body.append(this.eventRow(event)));
        if(recent.events.length>3)body.append(add(e('details','ow-activity-more'),e('summary','','Weitere Vereinsaktivitäten'),
          recent.events.slice(3).map(event=>this.eventRow(event))));
        if(!recent.events.length)body.append(empty('Seit deinem letzten Besuch sind keine Aktivitäten erfasst.'));
        if(recent.events.length&&recent.inboxUrl)body.append(link('Nachrichten seit dem letzten Besuch →',recent.inboxUrl,'ow-activity-link'));
      }else body.append(empty('Dein Tätigkeitsbericht steht nach dem nächsten Besuch zur Verfügung.'));
      return this.card('Seit deinem letzten Besuch',body,6,last?e('time','ow-visit-date',dateTime.format(last*1000)):null,'time');
    }
    options(rows,key,label=key){
      return [...new Map(rows.map(r=>[String(r[key]??''),r[label]||String(r[key]??'')])).entries()].filter(([value])=>value!=='');
    }
    matchFilters(prefix,rows,last){
      const variants=[['competition','Wettbewerb',this.options(rows,'competition')],['venue','Spielort',this.options(rows,'venue')],
        ['season_id','Saison',this.options(rows.map(m=>({...m,season_label:m.season_label||'Ohne Saisonzuordnung'})),'season_id','season_label')],
        ['period','Zeitraum',[['30','± 30 Tage'],['90','± 90 Tage'],['365','± 1 Jahr']]]];
      if(last&&prefix==='report')variants.push(['outcome','Ergebnis',[['win','Sieg'],['draw','Unentschieden'],['loss','Niederlage']]]);
      const controls=e('div','ow-filter-row ow-filters');
      for(const [key,label,choices] of variants){
        const state=prefix+key,val=this.state[state]||'';
        controls.append(select(label,[['','Alle'],...choices],choices.some(([v])=>v===val)?val:'',v=>this.set({[state]:v,[prefix+'Page']:0})));
        if(val&&choices.some(([v])=>v===val))rows=rows.filter(m=>key==='period'?Math.abs(m.timestamp-this.data.now)<=Number(val)*86400:String(m[key])===val);
      }
      return {controls,rows};
    }
    matchList(grid,report){
      const prefix=report?'report':'plan',team=report?'reportTeam':'planningTeam',tier=this.data.tiers[this.state[team]];
      const last=report||this.state.planningPanel==='last',body=e('div');
      if(!report)body.append(this.segments('planningPanel',[['next','Kommende Spiele'],['last','Ergebnisse']],{planPage:0}));
      if(!tier.exists)body.append(empty('Diese Mannschaft ist nicht verfügbar.'));
      else{
        const source=tier[last?'last':'next'],filtered=this.matchFilters(prefix,source,last);
        body.append(filtered.controls);
        if(report&&filtered.rows.length){
          const totals={win:0,draw:0,loss:0,goals:0,against:0};
          for(const m of filtered.rows){
            if(m.outcome in totals)totals[m.outcome]++;
            const home=m.venue==='Heimspiel';totals.goals+=home?m.score.home:m.score.guest;totals.against+=home?m.score.guest:m.score.home;
          }
          body.append(this.metrics([['Spiele in dieser Auswahl',filtered.rows.length],['Siege',totals.win],['Remis',totals.draw],['Niederlagen',totals.loss],['Tore',totals.goals],['Gegentore',totals.against]]));
        }
        if(!filtered.rows.length)body.append(empty('Keine Begegnungen für diese Auswahl.'));
        const pageKey=prefix+'Page',page=Math.min(Number(this.state[pageKey]||0),Math.max(0,Math.ceil(filtered.rows.length/12)-1));
        filtered.rows.slice(page*12,page*12+12).forEach(m=>body.append(this.matchRow(m,last,false,!last&&m.id===source[0]?.id)));
        if(filtered.rows.length>12){
          const nav=e('div','ow-actions');
          if(page)nav.append(button('Zurück',()=>this.set({[pageKey]:page-1})));
          nav.append(e('span','','Seite '+(page+1)+' / '+Math.ceil(filtered.rows.length/12)));
          if((page+1)*12<filtered.rows.length)nav.append(button('Weiter',()=>this.set({[pageKey]:page+1})));
          body.append(nav);
        }
        if(source.length>=250)body.append(e('p','ow-muted','Diese Ansicht enthält bis zu 250 Begegnungen. Weitere Spiele findest du im vollständigen Spielplan.'));
        body.append(link('Vollständigen Spielplan öffnen',tier.schedule_url,'ow-button ow-archive'));
      }
      grid.append(this.card(report?'Berichte & Analysen':'Spielplanung',body,12,this.tabs(team),'calendar'));
    }
    planning(grid){this.matchList(grid,false);const week=this.weekCard(12,true);week.classList.add('ow-planning-calendar');grid.append(week);}
    agendaGroups(body){
      const today=new Date(this.data.now*1000),end=new Date(today);
      today.setHours(23,59,59,999);end.setDate(end.getDate()+(7-end.getDay())%7);end.setHours(23,59,59,999);
      const groups=[['Sofort erledigen',[]],['Diese Woche',[]],['Später',[]]];
      for(const task of this.data.agenda){
        const due=task.due?task.due*1000:null;
        const index=(due&&due<=today.getTime())||task.priority==='critical'?0:(due?due<=end.getTime():task.priority==='high')?1:2;
        groups[index][1].push(task);
      }
      for(const [label,tasks] of groups)if(tasks.length)body.append(add(e('section','ow-agenda-group'),e('h3','',label),add(e('ul','ow-list'),...tasks.map(t=>this.agendaItem(t)))));
    }
    agendaView(grid){const body=e('div'),controls=e('div','ow-filter-row');controls.append(select('Ansicht',[['open','Offene Aufgaben'],['done','Erledigte persönliche Aufgaben'],['all','Alle Aufgaben']],this.state.taskStatus,v=>this.set({taskStatus:v})),button('Wiedervorlage anlegen',()=>this.editTask()));body.append(controls);if(this.state.taskStatus==='done'||this.state.taskStatus==='all'){const done=this.data.personal.tasks.filter(t=>t.status==='done');if(this.state.taskStatus==='all'){this.agendaGroups(body);}done.forEach(t=>body.append(this.taskItem(t)));if(!done.length)body.append(empty('Keine erledigten persönlichen Aufgaben.'));}else{this.agendaGroups(body);if(!this.data.agenda.length)body.append(empty('Keine offenen Aufgaben.'));}body.append(e('p','ow-muted','Automatische Hinweise folgen dem aktuellen Spielzustand und verschwinden nach Behebung. Erledigte persönliche Aufgaben bleiben im fmPad und hier erhalten.'));grid.append(this.card('Manager-Agenda',body));if(this.state.taskStatus!=='done')this.templateCard(grid,'approvals','Mitarbeitervorschläge','check');}
    reports(grid){this.matchList(grid,true);}
    editNote(note=null){if(this.dirty){this.message='Bitte den aktuellen Entwurf zuerst speichern oder verwerfen.';this.set({view:this.draft.kind==='note'?'notes':'reminders'});return;}this.draft=Object.assign({kind:'note',id:0,title:'',content:'',category:'other',is_pinned:false},note||{}, {kind:'note'});this.dirty=false;this.set({view:'notes'});}
    editTask(task=null){if(this.dirty){this.message='Bitte den aktuellen Entwurf zuerst speichern oder verwerfen.';this.set({view:this.draft.kind==='note'?'notes':'reminders'});return;}this.draft=Object.assign({kind:'task',id:0,title:'',description:'',priority:'normal',category:'other',due_mode:'custom',due_date:new Date(this.data.now*1000).toLocaleDateString('sv-SE')},task||{}, {kind:'task'});this.dirty=false;this.set({view:'reminders'});}
    draftForm(kind){const d=this.draft;if(!d||d.kind!==kind)return null;const form=e('form','ow-form');form.dataset.owForm=kind;form.append(e('h3','',d.id?'Bearbeiten':kind==='note'?'Neue Notiz':'Neue Wiedervorlage'));const field=(label,name,type='text')=>{const l=e('label','',label),n=e(type==='textarea'?'textarea':'input');n.name=name;if(type!=='textarea')n.type=type;if(type==='checkbox')n.checked=!!d[name];else n.value=d[name]??'';n.maxLength=name==='title'?160:kind==='note'?5000:1000;if(name==='title')n.required=true;l.append(n);return l;};add(form,field('Titel','title'),field(kind==='note'?'Notiz':'Beschreibung',kind==='note'?'content':'description','textarea'));
      if(kind==='note')form.append(field('Anheften','is_pinned','checkbox'));else{const fields=e('div','ow-form-grid');add(fields,field('Wiedervorlagedatum','due_date','date'),select('Priorität',[['urgent','Kritisch'],['high','Hoch'],['normal','Normal'],['low','Information']],d.priority,v=>{d.priority=v;this.dirty=true;}));form.append(fields);const date=form.querySelector('[name=due_date]');date.required=true;}
      const actions=e('div','ow-actions'),save=e('button','ow-button primary','Speichern');save.type='submit';save.dataset.owSave='';add(actions,save,button('Verwerfen',()=>{this.draft=null;this.dirty=false;this.render();}));form.append(actions);
      form.addEventListener('input',event=>{if(event.target.name){d[event.target.name]=event.target.type==='checkbox'?event.target.checked:event.target.value;this.dirty=true;}});
      form.addEventListener('submit',event=>{event.preventDefault();if(!form.reportValidity())return;const p={...d};delete p.kind;if(kind==='task'){p.due_mode='custom';if(!p.due_date){this.status('Bitte ein gültiges Wiedervorlagedatum wählen.','error');return;}}if(kind==='note')p.is_pinned=p.is_pinned?'1':'';this.mutate(kind==='note'?'save-note':'save-task',p,true);});return form;
    }
    notes(grid){const p=this.data.personal,body=e('div');if(!p.notes_available){body.append(notice('Die gemeinsame fmPad-Notizfunktion ist derzeit nicht verfügbar oder nicht freigegeben.'));grid.append(this.card('Persönliche Notizen',body));return;}body.append(button('Notiz erstellen',()=>this.editNote(),'ow-button primary'),this.draftForm('note')||e('span'));const cards=e('div','ow-note-grid');p.notes.forEach(note=>{const n=e('article','ow-note'+(note.is_pinned?' pinned':''));add(n,e('h3','',note.title),e('div','ow-note-content',note.content));const actions=e('div','ow-actions');add(actions,button('Bearbeiten',()=>this.editNote(note)),button(note.is_pinned?'Lösen':'Anheften',()=>this.mutate('pin-note',{id:note.id,pinned:note.is_pinned?'':'1'})),button('Wiedervorlage',()=>this.editTask({title:note.title,description:note.content})),button('Löschen',()=>this.mutate('delete-item',{id:note.id,type:'note'})));n.append(actions);cards.append(n);});body.append(cards);if(!p.notes.length)body.append(empty('Noch keine persönlichen Notizen.'));body.append(e('p','ow-muted','Notizen und Wiedervorlagen verwenden dieselben Datensätze wie dein fmPad.'));grid.append(this.card('Persönliche Notizen',body));}
    taskItem(t){const box=e('article','ow-note'+(t.status==='done'?' ow-task-done':''));add(box,e('h3','',t.title),e('div','ow-description',t.description),e('p','ow-muted',t.due_at?new Date(t.due_at*1000).toLocaleDateString('de-DE')+(t.status==='open'&&t.due_at<this.data.now?' · Überfällig':''):'Ohne Termin'));const actions=e('div','ow-actions');add(actions,button(t.status==='done'?'Wieder öffnen':'Erledigt',()=>this.mutate('toggle-task',{id:t.id,done:t.status==='done'?'':'1'})),button('Bearbeiten',()=>this.editTask(t)),button('Löschen',()=>this.mutate('delete-item',{id:t.id,type:'task'})));box.append(actions);return box;}
    reminders(grid){const p=this.data.personal,body=e('div');if(!p.tasks_available){body.append(notice('Die gemeinsame fmPad-Aufgabenfunktion ist derzeit nicht verfügbar oder nicht freigegeben.'));grid.append(this.card('Wiedervorlagen',body));return;}body.append(add(e('div','ow-filter-row'),button('Wiedervorlage erstellen',()=>this.editTask(),'ow-button primary'),select('Status',[['open','Offen'],['done','Erledigt'],['all','Alle']],this.state.taskStatus,v=>this.set({taskStatus:v}))),this.draftForm('task')||e('span'));const tasks=p.tasks.filter(t=>this.state.taskStatus==='all'||t.status===this.state.taskStatus),cards=e('div','ow-note-grid');tasks.forEach(t=>cards.append(this.taskItem(t)));body.append(cards);if(!tasks.length)body.append(empty('Keine Wiedervorlagen in dieser Auswahl.'));grid.append(this.card('Wiedervorlagen · persönliche Aufgaben',body));}
    async mutate(action,p,clearDraft=false){if(this.busy)return;this.busy=true;this.root.querySelectorAll('[data-ow-save]').forEach(b=>b.disabled=true);this.status('Wird gespeichert …');try{const api=this.data.personal.api;const task=action.includes('task')||p.type==='task';if(!this.csrf){const response=await fetch(api+'?action='+(task?'tasks':'notes'),{credentials:'same-origin',cache:'no-store'});const d=await response.json();if(!response.ok||!d.csrf)throw Error(d.error||'Sitzung abgelaufen.');this.csrf=d.csrf;}const response=await fetch(api,{method:'POST',credentials:'same-origin',body:new URLSearchParams({action,csrf:this.csrf,...p})}),data=await response.json();if(!response.ok||data.error||!data.ok)throw Error(data.error||'Speichern fehlgeschlagen.');if(clearDraft){this.draft=null;this.dirty=false;}else if(action==='delete-item'&&this.draft?.id===Number(p.id)){this.draft=null;this.dirty=false;}this.message='Gespeichert.';this.messageKind='';await this.refresh(location.href,true);}catch(error){this.status(error.message||'Speichern fehlgeschlagen.','error');}finally{this.busy=false;this.root.querySelectorAll('[data-ow-save]').forEach(b=>b.disabled=false);}}
    async refresh(url=location.href,force=false){
      if(this.playerModal&&!force)return;
      if(this.refreshing){if(force)this.pendingRefresh=url;return;}
      if(!force&&this.dirty)return;
      this.refreshing=true;
      const controller=new AbortController();
      const timeout=setTimeout(()=>controller.abort(),20000);
      try{
        const target=new URL(url,location.href);
        const endpoint=new URL(this.data.office_url||this.data.today_url,location.href);
        if(target.origin!==location.origin||endpoint.origin!==location.origin)throw Error('Ungültige Büro-Adresse.');
        for(const key of ['office_week','office_player','office_player_team']){
          const value=target.searchParams.get(key);
          if(value!=null)endpoint.searchParams.set(key,value);
        }
        endpoint.searchParams.set('office_view',this.state.view);
        const response=await fetch(endpoint,{credentials:'same-origin',cache:'no-store',headers:{'X-Office-Refresh':'1',Accept:'application/json'},signal:controller.signal});
        const json=response.headers.get('Content-Type')?.includes('application/json');
        if(!response.ok){
          const issue=json?await response.json().catch(()=>null):null;
          throw Error('HTTP '+response.status+(issue?.reference?' · Referenz '+issue.reference:''));
        }
        let data;
        if(json)data=await response.json();
        else{
          const documentFragment=new DOMParser().parseFromString(await response.text(),'text/html');
          const payload=documentFragment.querySelector('[data-office-payload]');
          if(!payload)throw Error('Die Antwort enthält keine Bürodaten. Möglicherweise ist die Anmeldung abgelaufen.');
          data=JSON.parse(payload.textContent);
        }
        if(data.user_id!==this.data.user_id||data.club?.id!==this.data.club.id)throw Error('Aktiver Verein oder Manager hat gewechselt.');
        if(this.failedAt&&this.messageKind==='error')this.status('');
        this.failedAt=0;this.data=data;this.loadedAt=Date.now();
        endpoint.searchParams.set('office_view',this.state.view);
        history.replaceState(null,'',endpoint);
        this.render();
      }catch(error){
        this.failedAt=Date.now();this.failedTarget=url;
        console.warn('Managerbüro: Aktualisierung fehlgeschlagen.',error.name==='AbortError'?'Zeitlimit beim Datenabruf (20 s).':error.message);
        this.status('Bürodaten konnten nicht aktualisiert werden. Die angezeigten Daten können veraltet sein.','error');
        this.root.querySelector('[data-ow-status]')?.append(button('Erneut versuchen',()=>this.refresh(this.failedTarget||location.href,true)));
      }finally{
        clearTimeout(timeout);this.refreshing=false;this.schedule();
        const pending=this.pendingRefresh;this.pendingRefresh=null;
        if(pending)this.refresh(pending,true);else if(!this.failedAt)this.ensureData();
      }
    }
    schedule(){clearTimeout(this.timer);if(!this.root.isConnected||this.failedAt)return;const next=teams.map(k=>this.data.tiers[k].next[0]).filter(Boolean),live=next.some(m=>m.status==='Live');if(live){this.timer=setTimeout(()=>{if(document.visibilityState==='visible')this.refresh();},60000);return;}const delta=next.map(m=>m.timestamp*1000-this.data.now*1000-(Date.now()-this.loadedAt)).filter(n=>n>0&&n<=900000);if(delta.length)this.timer=setTimeout(()=>this.refresh(),Math.min(...delta)+1500);}
  }
  function scan(){document.querySelectorAll('[data-office-workspace]').forEach(root=>{if(!roots.has(root)&&root.querySelector('[data-office-payload]')){try{roots.set(root,new Workspace(root));}catch(error){root.querySelector('[data-office-screen]').replaceChildren(notice('Das Managerbüro konnte nicht dargestellt werden. Bitte erneut laden.','error'));console.error('Managerbüro:',error);}}});}
  window.OfficeWorkspace={refresh:scan};if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',scan);else scan();
})();
