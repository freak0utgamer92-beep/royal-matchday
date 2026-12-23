/* Player performance dialog for the office. The server owns all aggregations. */
(function () {
  'use strict';
  const tabs = [
    ['overview','Übersicht','home'], ['contract','Vertrag','file-text'], ['stats','Leistungen','signal'],
    ['competitions','Wettbewerbe','trophy'], ['positions','Positionsstatistik','screenshot'], ['history','Entwicklung','bar-chart']
  ];
  const squads = {pro:'Profis',reserve:'Reserve',youth:'Jugend',unknown:'Ohne Mannschaftszuordnung'};
  const positions = {T:'Torwart',TW:'Torwart',GK:'Torwart',LV:'Linker Verteidiger',IV:'Innenverteidigung',RV:'Rechter Verteidiger',
    DM:'Defensives Mittelfeld',ZDM:'Defensives Mittelfeld',ZM:'Zentrales Mittelfeld',OM:'Offensives Mittelfeld',
    LM:'Linkes Mittelfeld',RM:'Rechtes Mittelfeld',LS:'Linker Flügel',RS:'Rechter Flügel',MS:'Mittelstürmer',ST:'Sturm'};
  const number = new Intl.NumberFormat('de-DE',{maximumFractionDigits:0});
  const decimal = new Intl.NumberFormat('de-DE',{minimumFractionDigits:1,maximumFractionDigits:1});
  const available = value => value !== undefined && value !== null && value !== '';
  const count = value => available(value) ? number.format(value) : '–';
  const grade = value => available(value) ? decimal.format(value) : '–';
  const percent = value => available(value) ? decimal.format(value)+' %' : '–';
  const sum = (a,b) => available(a)&&available(b) ? Number(a)+Number(b) : null;
  const ratio = (a,b) => available(a)&&available(b)&&Number(b)>0 ? 100*Number(a)/Number(b) : null;
  const positionName = code => Object.hasOwn(positions,code)?positions[code]:code||'Ohne gespeicherte Position';
  const shortDate = value => Number(value)>0?new Date(Number(value)*1000).toLocaleDateString('de-DE'):'–';
  const sorted = entries => entries.sort((a,b)=>String(a[1]).localeCompare(String(b[1]),'de'));
  const fieldRules = {
    T:['Torwart','Defensive','Passspiel','Offensive'], DEF:['Defensive','Passspiel','Offensive','Torwart']
  };

  function groups(r) {
    const against = sum(r.goals_conceded_inside_box,r.goals_conceded_outside_box);
    return {
      Allgemein:[['Einsätze',count(r.matches)],['Startelf',count(r.starts)],['Einwechslungen',count(available(r.starts)?Number(r.matches)-Number(r.starts):null)],
        ['Spielminuten',count(r.minutes)],['Tore',count(r.goals)],['Vorlagen',count(r.assists)],['Gelbe Karten',count(r.yellow)],
        ['Gelb-Rote Karten',count(r.yellow_red)],['Rote Karten',count(r.red)],['Ø Note',grade(r.grade_avg)],['Benotete Einsätze',count(r.rated)]],
      Offensive:[['Abschlüsse',count(r.shoots)],['Schüsse aufs Tor',count(r.shots_on_target)],['Schussgenauigkeit',percent(ratio(r.shots_on_target,r.shoots))],
        ['Tore je Abschluss',percent(ratio(r.goals,r.shoots))],['Erfolgreiche Dribblings',count(r.dribbles_won)],['Dribblingquote',percent(ratio(r.dribbles_won,r.dribbles_attempted))],['Kreierte Chancen',count(r.chances_created)]],
      Passspiel:[['Passversuche',count(sum(r.passes_successed,r.passes_failed))],['Erfolgreiche Pässe',count(r.passes_successed)],['Passquote',percent(r.pass_quote)],
        ['Schlüsselpässe',count(r.key_passes)],['Progressive Pässe',count(r.progressive_passes)],['Flanken',count(r.crosses)],['Erfolgreiche Flanken',count(r.crosses_successed)],['Ballkontakte',count(r.ballcontacts)]],
      Defensive:[['Gewonnene Zweikämpfe',count(r.wontackles)],['Zweikampfquote',percent(r.tackle_quote)],['Balleroberungen',count(r.recoveries)],
        ['Abgefangene Bälle',count(r.interceptions)],['Geblockte Schüsse',count(r.blocked_shots)],['Klärungen',count(r.clearances)],['Fouls',count(r.fouls_committed)]],
      Torwart:[['Paraden',count(r.saves)],['Gegentore',count(against)],['Paradenquote',percent(ratio(r.saves,sum(r.saves,against)))],
        ['Zu-null-Spiele',count(r.clean_sheets)],['Gehaltene Elfmeter',count(r.penalties_saved)]]
    };
  }

  function groupOrder(position) {
    if (/^(T|TW|GK|Torwart)$/i.test(position)) return fieldRules.T;
    if (/^(IV|LV|RV|DM|ZDM|Abwehr)/i.test(position)) return fieldRules.DEF;
    if (/^(ZM|OM|Mittelfeld)/i.test(position)) return ['Passspiel','Offensive','Defensive','Torwart'];
    return ['Offensive','Passspiel','Defensive','Torwart'];
  }

  class PlayerMetrics {
    constructor(workspace,ui,player,initial,opener) {
      this.workspace=workspace;
      Object.assign(this,ui);
      this.player=player;
      this.opener=opener;
      this.tab='overview';
      this.filters={season:initial.season||'',comp:initial.comp||'',team:player.team,period:'all',from:'',to:''};
      this.position=null;
      this.historyMetric='matches';
      this.historyScope='';
      this.seasonCompare=[];
      this.dialog=this.e('dialog','ow-pm');
      this.dialog.setAttribute('data-no-profile-links','');
      this.dialog.setAttribute('aria-labelledby','ow-pm-title');
      this.header=this.e('header','ow-pm-hero');
      this.nav=this.e('nav','ow-pm-tabs');
      this.nav.setAttribute('role','tablist');
      this.nav.setAttribute('aria-label','Spieler-Kennzahlen');
      this.tabButtons=new Map(tabs.map(([key,label,icon])=>{
        const button=this.button('',()=>this.showTab(key),'ow-pm-tab');
        button.id='ow-pm-tab-'+key;
        button.setAttribute('role','tab');
        button.setAttribute('aria-controls','ow-pm-panel');
        this.add(button,this.icon(icon),this.e('span','',label));
        this.nav.append(button);
        return [key,button];
      }));
      this.nav.addEventListener('keydown',event=>{
        const keys=[...this.tabButtons.keys()];
        const index=keys.findIndex(key=>this.tabButtons.get(key)===event.target);
        if(index<0||!['ArrowLeft','ArrowRight','Home','End'].includes(event.key))return;
        event.preventDefault();
        const next=event.key==='Home'?0:event.key==='End'?keys.length-1:(index+(event.key==='ArrowLeft'?-1:1)+keys.length)%keys.length;
        this.showTab(keys[next]);
        this.tabButtons.get(keys[next]).focus();
      });
      this.filterBar=this.e('div','ow-pm-filters');
      this.scroll=this.e('div','ow-pm-scroll');
      this.status=this.e('div','ow-pm-status');
      this.status.setAttribute('role','status');
      this.panel=this.e('div','ow-pm-panel');
      this.panel.id='ow-pm-panel';
      this.panel.setAttribute('role','tabpanel');
      this.panel.tabIndex=0;
      this.add(this.dialog,this.header,this.nav,this.filterBar,this.add(this.scroll,this.status,this.panel));
      this.dialog.addEventListener('close',()=>{
        this.request?.abort();
        this.chartObserver?.disconnect();
        document.body.classList.remove('ow-pm-open');
        this.dialog.remove();
        this.workspace.playerModal=null;
        const target=this.opener?.isConnected?this.opener:this.workspace.root.querySelector('[data-ow-player="'+player.team+'-'+player.id+'"]');
        target?.focus({preventScroll:true});
        if(window.scrollY!==this.previousScroll)window.scrollTo(0,this.previousScroll);
      },{once:true});
      this.dialog.addEventListener('click',event=>{
        if(event.target!==this.dialog)return;
        const rect=this.dialog.getBoundingClientRect();
        if(event.clientX<rect.left||event.clientX>rect.right||event.clientY<rect.top||event.clientY>rect.bottom)this.dialog.close();
      });
      this.drawHeader();
      this.showTab('overview');
      this.previousScroll=window.scrollY;
      document.body.classList.add('ow-pm-open');
      workspace.root.append(this.dialog);
      this.dialog.showModal();
      this.header.querySelector('button').focus();
      this.load();
    }

    drawHeader() {
      const p=this.player;
      const crest=this.badge(p.club_logo,p.club,'shield');
      const position=[p.position,available(p.age)?p.age+' Jahre':'',squads[p.team]].filter(Boolean).join(' · ');
      const meta=this.add(this.e('div','ow-pm-identity'),this.e('h2','',p.name),
        this.add(this.e('p',''),this.icon('user'),this.e('span','',position),p.nation?this.add(this.e('span','ow-pm-nation'),this.image(p.flag),this.e('span','',p.nation)):null),
        this.add(this.e('p',''),crest,this.e('span','',p.club)));
      meta.firstElementChild.id='ow-pm-title';
      const end=this.add(this.e('div','ow-pm-term'),this.icon('calendar'),
        this.add(this.e('div'),this.e('small','','Vertragsende'),this.e('b','',p.end_label||'–')),
        this.add(this.e('div'),this.e('small','','Restlaufzeit'),this.e('b','ow-pm-priority-'+p.priority,p.remaining||'–')));
      const closer=this.button('×',()=>this.dialog.close(),'ow-pm-close');
      closer.setAttribute('aria-label','Spieler-Kennzahlen schließen');
      const closeFocused=this.header.contains(document.activeElement);
      this.header.replaceChildren(
        this.add(this.e('div','ow-pm-picture'),p.number?this.e('span','ow-pm-number',p.number):null,this.workspace.playerPortrait(p)),
        meta,end,closer);
      if(closeFocused&&this.dialog.open)closer.focus();
    }

    async load() {
      this.request?.abort();
      const request=new AbortController();
      this.request=request;
      this.status.textContent='Leistungsdaten werden geladen …';
      this.panel.hidden=true;
      const timeout=setTimeout(()=>request.abort('timeout'),15000);
      try {
        const url=new URL(this.workspace.data.office_url,location.href);
        url.searchParams.set('office_player',this.player.id);
        url.searchParams.set('office_player_team',this.player.team);
        for(const [key,value] of Object.entries(this.filters)){
          if(value!=='')url.searchParams.set('stats_'+(key==='comp'?'competition':key),value);
        }
        const response=await fetch(url,{credentials:'same-origin',cache:'no-store',headers:{'X-Office-Player':'1','Accept':'application/json'},signal:request.signal});
        if(!response.ok)throw Error('Office player request failed');
        const data=await response.json();
        if(this.request!==request||!this.dialog.open)return;
        if(!data.player||!data.totals)throw Error('Office player response incomplete');
        this.data=data;
        this.player=data.player;
        this.filters={...data.filters};
        this.drawHeader();
        this.drawFilters();
        this.status.textContent='';
        this.panel.hidden=false;
        this.render();
      } catch(error) {
        if(this.request!==request||!this.dialog.open)return;
        this.status.replaceChildren(this.e('p','','Die Spieler-Kennzahlen konnten nicht geladen werden.'),
          this.button('Erneut laden',()=>this.load(),'ow-button primary'));
      } finally {clearTimeout(timeout);}
    }

    showTab(key) {
      this.tab=key;
      for(const [id,button] of this.tabButtons){
        button.setAttribute('aria-selected',String(id===key));
        button.tabIndex=id===key?0:-1;
      }
      this.panel.setAttribute('aria-labelledby','ow-pm-tab-'+key);
      this.scroll.scrollTop=0;
      if(this.data)this.render();
    }

    field(name,options,value,change) {
      const select=this.e('select');
      select.dataset.pmField=name;
      select.setAttribute('aria-label',name);
      for(const [key,label] of options){
        const option=this.e('option','',label);
        option.value=key;
        select.append(option);
      }
      select.value=String(value);
      select.addEventListener('change',()=>change(select.value));
      return this.add(this.e('label'),this.e('span','',name),select);
    }

    drawFilters() {
      const focus=document.activeElement?.dataset.pmField;
      const {seasons,competition_options:options,tiers,teams}=this.data;
      const f=this.filters;
      const set=(key,value)=>{this.filters[key]=value;this.load();};
      const teamsOptions=[['all','Alle Mannschaften'],...tiers.map(t=>[t,squads[t]||t])];
      for(const [key,team] of Object.entries(teams))teamsOptions.push([key,team.name+' · '+(squads[team.tier]||team.tier)]);
      if(!teamsOptions.some(([key])=>key===f.team))teamsOptions.push([f.team,squads[f.team]||'Aktueller Kader']);
      const seasonOptions=[['all','Karriere'],...Object.entries(seasons).sort((a,b)=>Number(b[0])-Number(a[0]))];
      const periodOptions=[['all',f.season==='all'?'Gesamte Karriere':'Gesamte Saison'],['last5','Letzte 5 Einsätze'],['last10','Letzte 10 Einsätze'],['custom','Datumsbereich']];
      const compOptions=[['','Alle inkl. Freundschaft'],...(options.F&&Object.keys(options).length>1?[['@official','Nur Pflichtspiele']]:[]),...sorted(Object.entries(options))];
      if(f.comp==='@official'&&!compOptions.some(([key])=>key===f.comp))compOptions.splice(1,0,['@official','Nur Pflichtspiele']);
      this.filterBar.replaceChildren(
        this.field('Saison',seasonOptions,f.season,value=>set('season',value)),
        this.field('Wettbewerb',compOptions,f.comp,value=>set('comp',value)),
        this.field('Zeitraum',periodOptions,f.period,value=>{
          f.period=value;
          if(value==='custom')this.drawFilters();else this.load();
        }),
        this.field('Mannschaft',teamsOptions,f.team,value=>set('team',value)));
      if(f.period==='custom'){
        const form=this.e('form','ow-pm-dates');
        const from=this.e('input'),to=this.e('input');
        from.type=to.type='date';from.value=f.from;to.value=f.to;
        from.setAttribute('aria-label','Von');
        to.setAttribute('aria-label','Bis');
        from.addEventListener('change',()=>{to.min=from.value;});
        to.addEventListener('change',()=>{from.max=to.value;});
        to.min=from.value;from.max=to.value;
        const submit=this.e('button','ow-button','Anwenden');
        submit.type='submit';
        form.addEventListener('submit',event=>{
          event.preventDefault();
          f.from=from.value;f.to=to.value;
          this.load();
        });
        this.filterBar.append(this.add(form,this.add(this.e('label'),this.e('span','','Von'),from),
          this.add(this.e('label'),this.e('span','','Bis'),to),submit));
      }
      if(focus)Array.from(this.filterBar.querySelectorAll('select')).find(select=>select.dataset.pmField===focus)?.focus({preventScroll:true});
    }

    card(title,body,icon='signal') {
      return this.add(this.e('section','ow-pm-card'),this.add(this.e('h3'),this.icon(icon),this.e('span','',title)),this.add(this.e('div','ow-pm-card-body'),body));
    }

    list(values) {
      const dl=this.e('dl','ow-pm-list');
      for(const [name,value] of values)this.add(dl,this.e('dt','',name),this.e('dd','',value??'–'));
      return dl;
    }

    badge(path,name,icon='trophy') {
      const badge=this.add(this.e('span','ow-pm-logo'),this.icon(icon),this.image(path));
      if(name)badge.title=name;
      badge.setAttribute('aria-hidden','true');
      return badge;
    }

    grid(...nodes) {return this.add(this.e('div','ow-pm-grid'),nodes);}
    label(value) {return this.data.seasons[value] || 'Karriere';}

    render() {
      this.chartObserver?.disconnect();
      this.chartObserver=null;
      const view={overview:()=>this.overview(),contract:()=>this.contract(),stats:()=>this.stats(),
        competitions:()=>this.competitions(),positions:()=>this.positionView(),history:()=>this.history()};
      this.panel.replaceChildren(view[this.tab]());
    }

    overview() {
      const r=this.data.totals;
      const top=this.add(this.e('div','ow-pm-kpis'),[
        ['Einsätze',count(r.matches),'shirt'],['Tore',count(r.goals),'goal'],['Vorlagen',count(r.assists),'assist'],
        ['Gelbe Karten',count(r.yellow),'yellow'],['Rote Karten',count(r.red),'red'],['Ø Note',grade(r.grade_avg),'star']
      ].map(([label,value,kind])=>{
        const mark=this.e('span','ow-pm-kpi-icon '+kind,{shirt:'👕',goal:'⚽',assist:'🎯',yellow:'',red:'',star:'★'}[kind]);
        mark.setAttribute('aria-hidden','true');
        return this.add(this.e('div','ow-pm-kpi'),mark,this.add(this.e('div'),this.e('span','',label),this.e('strong','',value)));
      }));
      if(!Number(r.matches))return this.add(this.e('div'),top,this.empty('Für diese Auswahl sind keine Einsätze gespeichert.'));
      const keys=groups(r);
      const summary=[...keys.Allgemein.slice(1,4),['Zweikampfquote',percent(r.tackle_quote)],['Passquote',percent(r.pass_quote)],
        ['Balleroberungen',count(r.recoveries)],['Abgefangene Bälle',count(r.interceptions)]];
      const secondary=this.grid(this.card('Leistungen nach Wettbewerb',this.competitionTable(true),'trophy'),
        this.card('Positionsstatistik',this.positionSummary(),'screenshot'));
      secondary.classList.add('ow-pm-overview-secondary');
      return this.add(this.e('div'),top,this.grid(this.trend(5),
        this.card('Statistik · '+this.label(this.filters.season),this.list(summary),'list-alt')),secondary);
    }

    trend(limit) {
      const rows=this.data.recent.slice(0,limit).reverse();
      const data=limit===5?this.data.last5:this.data.last10;
      const baseline=this.data.baseline;
      const delta=available(data?.grade_avg)&&available(baseline?.grade_avg)?Number(baseline.grade_avg)-Number(data.grade_avg):null;
      const enough=Number(data?.rated)>=3&&Number(baseline?.rated)>Number(data?.rated);
      const form=!enough?'Noch nicht bewertbar':delta>=.15?'Aufsteigende Form':delta<=-.15?'Nachlassende Form':'Konstante Form';
      const context=this.label(this.filters.season);
      const chart=this.add(this.e('div','ow-pm-chart-wrap'),this.lineChart(rows),
        this.add(this.e('div','ow-pm-form'),this.list([
          [context+' · Ø',grade(baseline?.grade_avg)],['Ø letzte '+limit+' benotete Einsätze',grade(data?.grade_avg)],
          ['Notenpunkte',delta===null?'–':delta.toLocaleString('de-DE',{signDisplay:'exceptZero',minimumFractionDigits:1,maximumFractionDigits:2})]
        ]),this.e('b','ow-pm-form-status '+(enough?(delta<=-.15?'negative':'positive'):''),form)));
      const cards=this.add(this.e('div','ow-pm-games'),rows.map(m=>this.match(m)));
      return this.card('Leistungsentwicklung · letzte '+limit+' Einsätze',this.add(this.e('div'),chart,rows.length?cards:this.empty('Keine Einsätze im gewählten Zeitraum.')),'bar-chart');
    }

    lineChart(rows) {
      if(!rows.some(m=>available(m.grade)))return this.empty('Für diese Einsätze sind keine Noten gespeichert.');
      const host=this.e('div','ow-pm-chart');
      const canvas=this.e('canvas');
      canvas.setAttribute('role','img');
      canvas.setAttribute('aria-label','Noten von alt nach neu · '+rows.map(m=>grade(m.grade)).join(' · ')+' · kleinere Noten sind besser');
      host.append(canvas);
      const draw=()=>{
        const width=host.clientWidth,height=host.clientHeight;
        if(!width||!height)return;
        const scale=Math.min(window.devicePixelRatio||1,2);
        canvas.width=width*scale; canvas.height=height*scale;
        const ctx=canvas.getContext('2d');
        if(!ctx)return;
        ctx.scale(scale,scale);
        ctx.font='11px Inter, system-ui';
        const y=g=>18+(Number(g)-1)*(height-40)/5;
        const x=i=>27+(width-49)*(i+.5)/rows.length;
        for(let g=1;g<=6;g++){
          ctx.strokeStyle='#cbd9e9';ctx.fillStyle='#506989';
          ctx.fillText(g,5,y(g)+4);ctx.beginPath();ctx.moveTo(25,y(g));ctx.lineTo(width-10,y(g));ctx.stroke();
        }
        const chunks=[];
        let points=[];
        rows.forEach((item,i)=>{
          if(available(item.grade))points.push([x(i),y(item.grade),item.grade]);
          else if(points.length){chunks.push(points);points=[];}
          ctx.fillStyle='#506989';ctx.textAlign='center';ctx.fillText(String(i+1),x(i),height-5);ctx.textAlign='start';
        });
        if(points.length)chunks.push(points);
        for(const part of chunks){
          if(part.length>1){
            const gradient=ctx.createLinearGradient(0,18,0,height-22);
            gradient.addColorStop(0,'#e2466370');gradient.addColorStop(1,'#e2466300');
            ctx.beginPath();part.forEach(([px,py],i)=>i?ctx.lineTo(px,py):ctx.moveTo(px,py));
            ctx.lineTo(part.at(-1)[0],height-22);ctx.lineTo(part[0][0],height-22);ctx.closePath();ctx.fillStyle=gradient;ctx.fill();
            ctx.beginPath();part.forEach(([px,py],i)=>i?ctx.lineTo(px,py):ctx.moveTo(px,py));
            ctx.strokeStyle='#c8102e';ctx.lineWidth=2;ctx.stroke();
          }
          for(const [px,py,g] of part){
            ctx.beginPath();ctx.arc(px,py,4,0,Math.PI*2);ctx.fillStyle='#c8102e';ctx.fill();
            if(rows.length<=5||width>=410){ctx.fillStyle='#172b4d';ctx.textAlign='center';ctx.fillText(grade(g),px,py-7);}
          }
        }
      };
      requestAnimationFrame(draw);
      if(typeof ResizeObserver!=='undefined'){
        this.chartObserver=new ResizeObserver(draw);
        this.chartObserver.observe(host);
      }
      return host;
    }

    match(m) {
      const home=m.home_name||'Heim',guest=m.guest_name||'Auswärts';
      const title=[m.date,m.comp_label,home+' – '+guest,m.team_name].filter(Boolean).join(' · ');
      const link=this.link('',m.url,'ow-pm-game');
      link.title=title;
      link.setAttribute('aria-label',title+' · '+count(m.minutes)+' Minuten · Note '+grade(m.grade));
      const score=available(m.home_goals)&&available(m.guest_goals)?m.home_goals+' : '+m.guest_goals:'–';
      return this.add(link,this.add(this.e('div','ow-pm-game-comp'),this.badge(m.competition_logo,m.comp_label),this.e('span','',m.comp_label)),
        this.add(this.e('div','ow-pm-score'),this.badge(m.home_picture,home,'shield'),this.e('strong','',score),this.badge(m.guest_picture,guest,'shield')),
        this.e('small','',[m.date,Number(m.team_id)===Number(m.home_id)?'Heim':'Auswärts'].filter(Boolean).join(' · ')),
        this.e('small','',count(m.minutes)+'′ · Note '+grade(m.grade)),
        this.e('small','',count(m.goals)+' T · '+count(m.assists)+' V'));
    }

    contract() {
      const p=this.player,r=this.data.totals;
      const terms=p.has_contract?[
        ['Vertragsbeginn',p.contract_start],['Vertragsende',p.end_label],['Restlaufzeit',p.remaining],
        ['Gehalt',this.workspace.money(p.salary)],['Ausstiegsklausel',this.workspace.money(p.clause)]
      ]:[];
      if(p.loan!==null&&p.loan!==undefined)terms.push(['Leihstatus',p.loan?'Ausgeliehen'+(available(p.loan_seasons)?' · '+p.loan_seasons+' Saison(en)':''):'Keine laufende Leihe']);
      const actions=this.add(this.e('div','ow-pm-actions'),this.link('Spielerprofil',p.url,'ow-button'),
        p.negotiate_url?this.link('Vertrag bearbeiten',p.negotiate_url,'ow-button primary'):null);
      return this.grid(this.card('Vertrag',this.add(this.e('div'),p.has_contract?null:this.empty('Für diesen Spieler ist kein Vertrag hinterlegt.'),
        terms.length?this.list(terms):null,actions),'file-text'),this.card('Vertrag und Leistung',this.list([
        ['Marktwert',this.workspace.money(p.market)],['Einsätze',count(r.matches)],['Spielminuten',count(r.minutes)],['Ø Note',grade(r.grade_avg)]
      ])),p.has_contract?this.card('Prämien',Object.keys(p.bonus||{}).length?this.list(Object.entries(p.bonus).map(([k,v])=>[k,this.workspace.money(v)])):this.empty('Keine Prämieninformationen verfügbar.'),'trophy'):null);
    }

    stats() {
      const r=this.data.totals,sections=groups(r);
      if(!Number(r.matches))return this.empty('Für diese Auswahl sind keine Einsätze gespeichert.');
      return this.grid(...['Allgemein',...groupOrder(this.player.position)].map(name=>this.card(name,this.list(sections[name]))));
    }

    competitionTable(compact=false) {
      const r=this.data.totals;
      const rowData=(stats)=>[count(stats.matches),count(stats.goals),count(stats.assists),...(compact?[]:[count(stats.minutes)]),grade(stats.grade_avg)];
      const rows=this.data.competitions.filter(c=>c.stats).map(c=>{
        const btn=this.button('',()=>{
          this.filters.comp=c.key;this.showTab('competitions');this.load();
        },'ow-pm-row-link');
        this.add(btn,this.badge(c.logo,c.name),this.e('span','',c.name));
        return [btn,...rowData(c.stats)];
      });
      if(!rows.length)return this.empty('Keine Wettbewerbswerte im gewählten Zeitraum.');
      rows.push({own:true,cells:[this.e('b','','Gesamt'),...rowData(r)]});
      return this.table(['Wettbewerb','Sp.','Tore','Vorl.',...(compact?[]:['Min.']),'Ø Note'],rows);
    }

    competitions() {
      const rows=this.data.competitions.filter(c=>c.stats);
      const rated=rows.filter(c=>available(c.stats.grade_avg)).sort((a,b)=>Number(a.stats.grade_avg)-Number(b.stats.grade_avg));
      const summary=rated.length?this.add(this.e('div'),this.bars(rated.map(c=>[c.name,c.stats.grade_avg]),'grade_avg'),
        this.list([['Beste Ø Note',rated[0].name],['Schwächste Ø Note',rated.at(-1).name],
          ['Gesamt',grade(this.data.totals.grade_avg)],['Benotete Einsätze',count(this.data.totals.rated)]]),
        rated.some(c=>Number(c.stats.rated)<3)?this.e('p','ow-pm-note','Weniger als drei benotete Einsätze in mindestens einem Wettbewerb.'):null):this.empty('Keine benoteten Einsätze.');
      return this.grid(this.card('Wettbewerbsvergleich',this.competitionTable(),'trophy'),
        this.card('Durchschnittsnoten',summary,'star'),
        this.filters.comp&&this.filters.comp!=='@official'?this.card('Positionswerte im Wettbewerb',this.positionSummary(),'screenshot'):null);
    }

    positionRows() {
      return Object.entries(this.data.positions).filter(([code])=>code).sort((a,b)=>Number(b[1].matches)-Number(a[1].matches)||Number(b[1].minutes)-Number(a[1].minutes));
    }

    positionSummary() {
      const rows=this.positionRows();
      if(!rows.length)return this.empty('Für diese Einsätze ist keine Position gespeichert.');
      const [primary,stat]=rows[0];
      const details=groups(stat)[groupOrder(primary)[0]].filter(([,value])=>value!=='–').slice(0,6);
      const pitch=this.e('div','ow-pm-pitch');
      pitch.setAttribute('aria-label','Spielpositionen und Anzahl der Einsätze');
      const lanes=[['LS','MS','ST','RS'],['OM'],['LM','ZM','RM'],['DM','ZDM'],['LV','IV','RV'],['T','TW','GK']];
      for(const lane of lanes){
        const line=this.e('div','ow-pm-pitch-line');
        for(const [code,r] of rows.filter(([code])=>lane.includes(code))){
          const label=this.e('span','',code+' '+count(r.matches));
          label.title=positionName(code)+' · '+count(r.matches)+' Einsätze';
          line.append(label);
        }
        pitch.append(line);
      }
      const note=rows.filter(([code])=>!lanes.flat().includes(code)).map(([code,r])=>positionName(code)+' · '+count(r.matches));
      if(note.length)pitch.append(this.e('small','',note.join(' · ')));
      return this.add(this.e('div','ow-pm-pos-summary'),pitch,this.add(this.e('div'),this.e('b','',positionName(primary)),
        this.list([['Einsätze',count(stat.matches)],...details])));
    }

    positionView() {
      const entries=this.positionRows();
      const unknown=this.data.positions[''];
      const rows=[...entries,...(unknown?[['',unknown]]:[])].map(([code,r])=>{
        const title=positionName(code);
        const action=code?this.button(title,()=>{this.position=code;this.render();},'ow-pm-row-link'):title;
        return [action,count(r.matches),count(r.minutes),grade(r.grade_avg)];
      });
      const selection=entries.find(([code])=>code===this.position)||entries[0];
      const details=selection?this.list([...(groups(selection[1]).Allgemein.slice(0,4)),...groups(selection[1])[groupOrder(selection[0])[0]]]):this.empty('Keine Positionswerte für diese Auswahl.');
      const evolution=selection?Object.entries(this.data.history_positions).filter(([id])=>id.endsWith(':'+selection[0])).map(([id,r])=>[this.label(id.split(':')[0]),count(r.matches),count(r.minutes),grade(r.grade_avg)]):[];
      return this.grid(this.card('Gespeicherte Einsatzpositionen',this.add(this.e('div'),rows.length?this.table(['Position','Sp.','Min.','Ø Note'],rows):this.empty('Keine Einsätze für diese Auswahl.'),
        this.e('p','ow-pm-note','Pro Einsatz gilt die gespeicherte Spielposition. Die Spielminuten werden ihr vollständig zugeordnet.')),'screenshot'),
        this.card('Einsatzpositionen',this.positionSummary(),'map-marker'),this.card(selection?positionName(selection[0]):'Positionswerte',details),
        evolution.length?this.card('Saisonverlauf · '+positionName(selection[0]),this.table(['Saison','Sp.','Min.','Ø Note'],evolution),'bar-chart'):null);
    }

    bars(rows,metric) {
      const list=this.e('div','ow-pm-bars');
      const ceiling=Math.max(1,...rows.filter(([,v])=>available(v)).map(([,v])=>Number(v)));
      for(const [label,value] of rows){
        const bar=this.e('div','ow-pm-bar');
        const fill=this.e('i');
        const share=!available(value)?0:metric==='grade_avg'?(7-Number(value))/6:Number(value)/ceiling;
        fill.style.width=Math.min(100,Math.max(0,share*100))+'%';
        list.append(this.add(this.e('div','ow-pm-bar-row'),this.e('span','',label),this.add(bar,fill),
          this.e('strong','',metric==='grade_avg'?grade(value):count(value))));
      }
      return list;
    }

    history() {
      const data=this.data;
      const availableSeasons=Object.entries(data.history).sort((a,b)=>Number(a[0])-Number(b[0]));
      if(!availableSeasons.length)return this.empty('Keine gespeicherten Saisonwerte für diese Auswahl.');
      const metricOptions=[['matches','Einsätze'],['goals','Tore'],['assists','Vorlagen'],['minutes','Minuten'],['grade_avg','Ø Note']];
      const scopeOptions=[['','Alle Positionen und Wettbewerbe'],...data.competitions.map(c=>['c:'+c.key,c.name]),
        ...Array.from(new Set(Object.keys(data.history_positions).map(key=>key.split(':')[1]).filter(Boolean))).map(code=>['p:'+code,positionName(code)])];
      const historyScope=scopeOptions.some(([key])=>key===this.historyScope)?this.historyScope:'';
      const dataset=historyScope.startsWith('c:')?data.history_competitions:historyScope.startsWith('p:')?data.history_positions:null;
      const value=(id,row)=>dataset?dataset[id+':'+historyScope.slice(2)]?.[this.historyMetric]:row[this.historyMetric];
      const chart=this.add(this.e('div'),
        this.add(this.e('div','ow-pm-local-filters'),
          this.field('Kennzahl',metricOptions,this.historyMetric,v=>{this.historyMetric=v;this.render();}),
          this.field('Verlauf für',scopeOptions,historyScope,v=>{this.historyScope=v;this.render();})),
        this.bars(availableSeasons.map(([id,r])=>[this.label(id),value(id,r)]),this.historyMetric),
        this.e('p','ow-pm-note','Saisonübergreifend · Zeitraumfilter gelten je Saison.'));
      const statsRow=(id,r)=>[this.label(id),count(r.matches),count(r.goals),count(r.assists),count(r.minutes),grade(r.grade_avg)];
      const headers=['Saison','Sp.','Tore','Vorl.','Min.','Ø Note'];
      const options=availableSeasons.map(([id])=>[id,this.label(id)]);
      const recent=availableSeasons.at(-1)[0],other=availableSeasons.at(-2)?.[0]||recent;
      const first=String(this.seasonCompare[0]??recent),second=String(this.seasonCompare[1]??other);
      const a=data.history[first]?first:recent,b=data.history[second]?second:other;
      const compare=this.add(this.e('div'),options.length>1?this.add(this.e('div','ow-pm-local-filters'),
        this.field('Erste Saison',options,a,value=>{this.seasonCompare[0]=value;this.render();}),
        this.field('Zweite Saison',options,b,value=>{this.seasonCompare[1]=value;this.render();})):this.e('p','ow-pm-note','Für diese Auswahl ist nur eine Saison gespeichert.'),
        this.table(headers,[statsRow(a,data.history[a]),...(b!==a?[statsRow(b,data.history[b])]:[])]));
      const clubs=Object.entries(data.history_clubs).map(([code,r])=>[
        data.teams[code]?.name||'Ohne Vereinszuordnung',squads[data.teams[code]?.tier]||'–',
        shortDate(r.first_ts),shortDate(r.last_ts),count(r.matches),count(r.minutes),grade(r.grade_avg)]);
      const form=[['Letzte 5 Einsätze',data.last5_matches],['Letzte 10 Einsätze',data.last10_matches]].map(([label,r])=>[
        label,count(r?.matches),count(r?.goals),count(r?.assists),count(r?.minutes),grade(r?.grade_avg)]);
      return this.grid(this.card('Saisonentwicklung',chart,'bar-chart'),
        this.card('Saisonvergleich',compare,'exchange'),
        this.card('Saisonhistorie',this.table(headers,availableSeasons.map(([id,r])=>statsRow(id,r))),'calendar'),
        this.card('Formvergleich',this.table(['Zeitraum','Sp.','Tore','Vorl.','Min.','Ø Note'],form),'star'),
        this.trend(10),clubs.length?this.card('Einsätze nach Verein und Mannschaft',this.table(['Verein','Mannschaft','Erster Einsatz','Letzter Einsatz','Sp.','Min.','Ø Note'],clubs),'group'):null);
    }
  }

  window.OfficePlayerMetrics=PlayerMetrics;
})();
