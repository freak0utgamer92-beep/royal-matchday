(() => {
  'use strict';
  const labels = {
    countdown:'Countdown', intro:'Gala-Eröffnung', carpet:'Kamerafahrt', category:'Kategorienvorstellung',
    trophy:'Bewertungskriterien', nominees:'Nominierungen', candidates:'Kandidatenpräsentation',
    ranking:'Ranglistenenthüllung', finalists:'Finalrunde', suspense:'Die Entscheidung', award:'Gewinnerenthüllung',
    analysis:'Saisonbilanz', jury:'Abstimmungsergebnis', reactions:'Medienreaktionen', credits:'Abspann', closing:'Abschlusssequenz', finish:'Sendungsende'
  };
  const teamAwards = new Set(['liga_meister','liga_beste_offensive','liga_beste_defensive','liga_ueberraschung_v2','liga_aufsteiger_v3','klub_des_jahres']);
  const trainerAwards = new Set(['coach_season','cruyff_trainer_v2']);
  const goalAwards = new Set(['puskas','liga_tor_v3']);
  const number = new Intl.NumberFormat('de-DE',{maximumFractionDigits:2});
  const pageSize = kind => kind==='finalists'?3:kind==='nominees'?5:4;
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  const clamp = (x,lo=0,hi=1) => Math.min(hi,Math.max(lo,x));
  const ease = x => { x=clamp(x); return x*x*(3-2*x); };
  function el(tag,cls='',text){
    const node=document.createElement(tag);
    node.className=cls;
    if(text!=null)node.textContent=text;
    return node;
  }
  function image(src,cls){
    const img=el('img',cls);
    img.alt='';
    img.decoding='async';
    img.addEventListener('error',()=>img.remove(),{once:true});
    img.src=src;
    return img;
  }
  function personSources(root,person,team){
    const crest=file(root,'club',person.crest);
    const photo=team?crest:file(root,trainerAwards.has(person.code)?'users':'player',person.picture);
    const custom=!team&&/^[0-9a-f]{48}$/.test(person.award_portrait||'')
      ?root+'/award-portrait.php?photo='+person.award_portrait:'';
    return {custom,photo,crest};
  }
  function personImage(root,person,team=false){
    const box=el('div','cer-person-image');
    if(team)box.dataset.kind='crest';
    const {custom,photo,crest}=personSources(root,person,team);
    const fallback=()=>{if(crest)box.append(image(crest,'cer-person-crest-only'));};
    function attach(src,onError){
      if(!src){onError();return;}
      const portrait=image(src,'');
      portrait.addEventListener('error',onError,{once:true});
      portrait.addEventListener('load',()=>box.classList.add('has-portrait'),{once:true});
      box.append(portrait);
    }
    if(custom)attach(custom,()=>attach(photo,fallback));
    else attach(photo,fallback);
    if(!team){
      const initials=String(person.name||'').trim().split(/\s+/).slice(0,2).map(s=>s[0]).join('');
      box.prepend(el('span','cer-initials',initials));
    }
    return box;
  }
  function file(root,folder,name){
    return typeof name==='string'&&name&&!/[\\/]/.test(name)?root+'/uploads/'+folder+'/'+encodeURIComponent(name):'';
  }
  function local(root,name){
    return typeof name==='string'&&/^(?:media|uploads|img)\/[a-z0-9._%/-]+$/i.test(name)&&!name.split('/').includes('..')?root+'/'+name:'';
  }
  function stats(person,points,position=person.position||''){
    const note=person.grade>0?person.grade:null;
    const keeper=['TW','T','GK'].includes(position)||person.code==='yashin'||person.code==='liga_bester_torwart';
    const defender=['IV','LV','RV','DM','ZDM'].includes(position);
    const contribution=keeper?[[person.saves,'Paraden'],[person.clean_sheets,'Zu null']]
      :defender?[[person.tackles,'Gew. Zweikämpfe'],[person.interceptions,'Balleroberungen'],[person.assists,'Vorlagen']]
      :[[person.goals,'Tore'],[person.assists,'Vorlagen']];
    return [[points,'Wahlpunkte'],...contribution,[note,'Ø Note'],[person.minutes,'Minuten'],[person.games,'Spiele']]
      .filter(([value])=>value!=null&&value!=='').slice(0,4);
  }
  const nationKey=name=>name.trim().toLowerCase().normalize('NFD').replace(/\p{Diacritic}/gu,'').replace(/[^a-z0-9]/g,'');
  const playerFlags=new Set((
    'ad af al am ar at au az ba be bf bg bo br ca cd ch ci cl cm cn co cr cu cz de dk ec ee eg es fi fo fr '+
    'gb-eng gb-nir gb-sct gb-wls ge gh gi gr hr hu id ie il in iq ir is it jm jo jp kp kr kz li lk lt lu lv ma '+
    'md me mk ml mt mx ng nl no nz pa pl pt py qa ro rs ru sa se sk sm sn th tn tr ua us uy uz ve za'
  ).split(' '));
  let regions;
  function countryCode(nation){
    const key=nationKey(nation);
    const aliases={england:'gb-eng',eng:'gb-eng',schottland:'gb-sct',scotland:'gb-sct',sco:'gb-sct',wales:'gb-wls',
      nordirland:'gb-nir',northernireland:'gb-nir',kosovo:'xk',turkei:'tr',bosnienherzegowina:'ba',
      elfenbeinkuste:'ci',cotedivoire:'ci',sudkorea:'kr',usa:'us',tschechischerepublik:'cz',
      holland:'nl',kapverde:'cv',demokratischerepublikkongo:'cd',kongodr:'cd',drkongo:'cd',
      aegypten:'eg',daenemark:'dk',oesterreich:'at',rumaenien:'ro',tuerkei:'tr',moldawien:'md',
      gbeng:'gb-eng',gbsct:'gb-sct',gbwls:'gb-wls',gbnir:'gb-nir'};
    if(aliases[key])return aliases[key];
    regions??=new Map();
    if(!regions.size){
      const names=['de','en'].map(lang=>new Intl.DisplayNames(lang,{type:'region',fallback:'none'}));
      for(const a of 'ABCDEFGHIJKLMNOPQRSTUVWXYZ')for(const b of 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'){
        const code=a+b;
        for(const ns of names){const name=ns.of(code);if(name)regions.set(nationKey(name),code.toLowerCase());}
      }
    }
    return regions.get(key)||(/^[A-Z]{2}$/.test(nation)?key:'');
  }
  function identity(root,person,club=true){
    const box=el('div','cer-identity');
    if(club&&person.club&&person.club!==person.name){
      const row=el('div','cer-identity-row cer-identity-club');
      const crest=file(root,'club',person.crest);
      if(crest)row.append(image(crest,'cer-identity-icon'));
      row.append(el('span','',person.club));
      row.title=person.club;
      box.append(row);
    }
    if(typeof person.nation==='string'&&person.nation.trim()){
      const row=el('div','cer-identity-row cer-identity-nation');
      const code=countryCode(person.nation);
      if(code){
        const ns='http://www.w3.org/2000/svg';
        const flag=document.createElementNS(ns,'svg'), use=document.createElementNS(ns,'use');
        flag.setAttribute('class','cer-identity-icon cer-flag');
        flag.setAttribute('aria-hidden','true');
        flag.setAttribute('viewBox','0 0 4 3');
        const atlas=playerFlags.has(code)?'player-flags.svg?v=2.4':'flags.svg?v=7.5.0';
        use.setAttribute('href',root+'/media/fmtv/ceremony-2/'+atlas+'#flag-'+code);
        flag.append(use);
        row.append(flag);
      }
      row.append(el('span','',person.nation));
      row.title=person.nation;
      box.append(row);
    }
    return box;
  }
  function seasonLabel(season){
    if(!season)return '';
    return /saison/i.test(season)?season:'Saison '+season;
  }
  function create(scene,graphics,root,options){
    const {golden,leagueBrand,season,studio}=options;
    const edition=seasonLabel(season);
    const room=el('div','cer-room');
    const atmosphere=el('canvas','cer-atmosphere');
    atmosphere.setAttribute('aria-hidden','true');
    const ctx=atmosphere.getContext('2d',{alpha:true});
    const screen=el('div','cer-led');
    const composition=el('div','cer-scene');
    const plinth=el('div','cer-trophy');
    composition.append(screen);
    if(golden)composition.append(plinth);
    const crown=()=>image(root+'/img/royal-matchday-logo.png','cer-crown');
    const studioLogo=()=>{
      const crest=local(root,leagueBrand?.logos?.[0]);
      return crest?image(crest,'cer-league-mark'):golden?crown():null;
    };
    const media=root+'/media/fmtv/ceremony-2/';
    const shot=el('div','cer-shot');
    shot.dataset.angle='wide';
    const poster='url("'+media+(golden?'golden':'league')+'-wide.webp")';
    shot.style.backgroundImage=poster;
    shot.style.setProperty('--cer-wide-poster',poster);
    shot.append(el('div','cer-side-wall cer-side-wall-left'),el('div','cer-side-wall cer-side-wall-right'));
    room.append(shot);
    graphics.replaceChildren(composition,atmosphere);
    scene.prepend(room);
    scene.classList.add('cer-broadcast');
    scene.dataset.production=golden?'golden':'league';
    scene.style.setProperty('--cer-accent',golden?'#deb679':options.accent||'#ea3545');
    let current=null, visuals=[], lineup=null, remaining=null, preview=null, suspense=null, titleFit=null, lastFx=-1;
    const warmed=new Map();
    let manualPause=false, heldTime=0, quality='auto', confetti=false, renderedKind='';
    const seed=i=>{const f=Math.sin(i*84.172+7.13)*29743.736;return f-Math.floor(f);};

    function title(kicker,text,sub='',logo=false){
      const heading=el('div','cer-title');
      const mark=logo?studioLogo():null;
      if(mark)heading.append(mark);
      if(kicker)heading.append(el('div','cer-kicker',kicker));
      heading.append(el('h3','',text));
      if(sub)heading.append(el('p','',sub));
      screen.append(heading);
      return heading;
    }

    function motion(node,keyframes,start,duration){
      if(reduced.matches||!node.animate)return;
      const animation=node.animate(keyframes,{duration:duration*1000,fill:'both',easing:'cubic-bezier(.18,.75,.22,1)'});
      animation.pause();
      visuals.push({animation,start});
    }

    function trophySource(award){
      if(!award.code)return '';
      if(!golden&&award.code==='liga_meister'&&leagueBrand?.trophy)return local(root,leagueBrand.trophy);
      return local(root,award.artwork)||local(root,'media/fmtv/awards/trophies/'+award.code+'.webp');
    }

    function warm(src){
      if(!src||warmed.has(src)||navigator.connection?.saveData)return;
      const img=new Image();
      img.src=src;
      warmed.set(src,img);
      if(warmed.size>48)warmed.delete(warmed.keys().next().value);
      img.decode().catch(()=>warmed.delete(src));
    }

    function warmPage(event,page=0){
      const award=event?.payload;
      if(!award)return;
      warm(trophySource(award));
      const people=award.ranking||award.nominees||[];
      const size=pageSize(event.kind);
      for(const entry of people.slice(page*size,(page+1)*size)){
        const {custom,photo}=personSources(root,{...entry,code:award.code},teamAwards.has(award.code));
        warm(custom||photo);
      }
    }

    function goldenIntro(){
      const frame=el('div','cer-golden-intro');
      const logo=image(media+'golden-intro.webp','');
      logo.alt='Royal Matchday – The Golden Night Football Awards';
      frame.append(logo);
      screen.append(frame);
      return frame;
    }

    function showTrophyPreview(awards,length){
      const heading=el('header','cer-board-title');
      heading.append(el('h3','','Die Trophäen des Abends'));
      const cards=el('ol','cer-trophy-preview');
      const pageSize=6;
      const pages=Math.ceil(awards.length/pageSize);
      if(pages>1)heading.append(el('span','cer-trophy-preview-page',''));
      const nodes=awards.map((award,index)=>{
        const card=el('li','cer-trophy-preview-card');
        card.dataset.order=String(index+1).padStart(2,'0');
        const source=trophySource(award);
        if(source)card.append(image(source,''));
        card.append(el('strong','',award.title));
        return card;
      });
      screen.append(heading,cards);
      preview={cards,nodes,pageSize,pages,interval:length/pages,page:-1,
        pageLabel:heading.querySelector('.cer-trophy-preview-page')};
    }

    function goldenTrophy(award,kind){
      const source=trophySource(award);
      const bundled='media/fmtv/awards/trophies/'+award.code+'.webp';
      const visible=Boolean(source&&!['countdown','intro','carpet','closing','credits','finish'].includes(kind));
      if(visible&&plinth.dataset.artwork!==source){
        plinth.dataset.artwork=source;
        const model=image(local(root,bundled),'cer-trophy-model');
        if(source!==local(root,bundled))model.addEventListener('error',()=>{
          if(plinth.dataset.artwork===source)plinth.append(image(source,'cer-trophy-model'));
        },{once:true});
        plinth.replaceChildren(el('div','cer-trophy-halo'),model);
      }
      plinth.hidden=!visible;
      scene.dataset.dais=visible?'true':'false';
    }

    function leagueTrophy(award,layout){
      const source=trophySource(award);
      if(!source)return;
      const panel=el('div','cer-league-trophy');
      panel.append(image(source,''));
      layout.append(panel);
      layout.classList.add('has-league-trophy');
    }

    function board(kind,award,page,onPage,sceneTime,pageTime,autoPage){
      const ranking=kind==='ranking'||kind==='jury';
      const pool=(ranking?award.ranking:award.nominees)||[];
      const per=pageSize(kind);
      const total=Math.max(1,Math.ceil(pool.length/per));
      const at=clamp(page,0,total-1);
      const heading=el('header','cer-board-title');
      heading.append(el('div','cer-kicker',labels[kind]),el('h3','',award.title));
      screen.append(heading);
      const panel=el(ranking?'ol':'div',ranking?'cer-ranking':'cer-candidates');
      panel.dataset.count=String(Math.min(per,pool.length-at*per));
      panel.style.setProperty('--cer-columns',Math.max(1,Math.min(per,pool.length-at*per)));
      for(const [index,entry] of pool.slice(at*per,(at+1)*per).entries()){
        const candidate={...entry,code:award.code};
        const item=el(ranking?'li':'article',ranking?'cer-rank-row':'cer-candidate');
        const team=teamAwards.has(award.code);
        if(ranking)item.append(el('b','cer-place',entry.rank??at*per+index+1));
        item.append(personImage(root,candidate,team));
        const caption=el('div',ranking?'cer-rank-caption':'cer-candidate-name');
        const name=el('strong','cer-entry-name',candidate.name);
        name.title=candidate.name;
        caption.append(name,identity(root,candidate,!team));
        item.append(caption);
        if(ranking){
          item.append(el('span','cer-rank-points',candidate.points!=null?number.format(candidate.points)+' Punkte':''));
        }else{
          const data=stats(candidate,null).slice(0,2).map(([v,k])=>number.format(v)+' '+k).join(' · ');
          caption.append(el('span','cer-candidate-values',data));
        }
        panel.append(item);
        if(autoPage&&!manualPause)motion(item,[{transform:'translateY(4%)'},{transform:'none'}],
          Math.min(at*pageTime,sceneTime)+index*.035,.32);
      }
      screen.append(panel);
      if(studio&&total>1){
        const nav=el('nav','cer-page');
        nav.setAttribute('aria-label',ranking?'Rangfolge':'Nominierungen');
        for(const [delta,text] of [[-1,'‹'],[1,'›']]){
          const button=el('button','',text);
          button.type='button';
          button.disabled=at+delta<0||at+delta>=total;
          button.setAttribute('aria-label',delta<0?'Vorherige Seite':'Nächste Seite');
          button.addEventListener('click',()=>onPage(at+delta));
          nav.append(button);
        }
        nav.insertBefore(el('span','',(at+1)+' / '+total),nav.lastChild);
        heading.append(nav);
      }
      if(!golden)leagueTrophy(award,heading);
    }

    function criteriaBoard(award){
      const rules=award.criteria;
      const panel=el('section','cer-criteria');
      panel.append(el('div','cer-kicker',rules.demo?'Bewertungskriterien · Testlauf':'Bewertungskriterien'),el('h3','',award.title));
      const summary=el('div','cer-criteria-summary',rules.summary);
      if(rules.description)summary.append(el('span','',rules.description));
      const thresholds=[];
      if(rules.min_minutes)thresholds.push('Mindestens '+number.format(rules.min_minutes)+' Einsatzminuten');
      if(rules.max_age)thresholds.push('Höchstens '+rules.max_age+' Jahre');
      if(thresholds.length)summary.append(el('span','',thresholds.join(' · ')));
      panel.append(summary);
      if(rules.weights?.length){
        const weights=el('ul','cer-criteria-weights');
        for(const criterion of rules.weights){
          const item=el('li','');
          item.append(el('span','',criterion.label),el('strong','',criterion.weight+' %'));
          weights.append(item);
        }
        panel.append(weights);
      }
      if(!golden)leagueTrophy(award,panel);
      screen.append(panel);
    }

    function showWinner(kind,award){
      const person={...award.profile,name:award.winner,code:award.code};
      const club=teamAwards.has(award.code)||award.subject==='club';
      const trainer=trainerAwards.has(award.code)||award.subject==='trainer';
      const goal=goalAwards.has(award.code);
      const layout=el('section','cer-winner');
      layout.dataset.subject=club?'club':trainer?'trainer':goal?'goal':'player';
      if(trainer&&person.club&&person.name.endsWith(' ('+person.club+')'))person.name=person.name.slice(0,-person.club.length-3);
      const portrait=personImage(root,person,club);
      const info=el('div','cer-winner-info');
      const subtitle=award.code==='liga_meister'?(award.championship_label||'Meister der Saison'):award.title;
      const winnerName=el('h3','fmtv-award-winner-name',person.name);
      info.append(el('div','cer-kicker',subtitle),winnerName);
      const context=identity(root,person,!club);
      if(context.childElementCount)info.append(context);
      if(edition)info.append(el('p','cer-winner-season',edition));
      const values=el('div','cer-stats');
      for(const [i,[value,label]] of stats(person,award.points).entries()){
        const cell=el('div','cer-stat');
        cell.append(el('strong','',number.format(value)),el('small','',label));
        values.append(cell);
        motion(cell,[{opacity:0,transform:'scaleX(.25)'},{opacity:1,transform:'none'}],(kind==='award'?3.4:.3)+i*.25,.55);
      }
      if(award.method&&award.method!=='sport'&&award.total!=null){
        const cell=el('div','cer-stat');
        cell.append(el('strong','',number.format(award.total/100)+' %'),el('small','','Wertung'));
        values.append(cell);
      }
      if(values.childElementCount)info.append(values);
      if(person.stat)info.append(el('p','cer-evidence',person.stat));
      const goalEvent=award.goal;
      if(goal&&goalEvent?.minute!=null){
        info.append(el('p','cer-goal-clock',[goalEvent.minute+'′',goalEvent.opponent,goalEvent.competition].filter(Boolean).join(' · ')));
        const marker=el('div','cer-goal-marker');
        marker.setAttribute('aria-hidden','true');
        marker.style.setProperty('--shot-minute',clamp(goalEvent.minute,0,Math.max(90,goalEvent.minute))/Math.max(90,goalEvent.minute)*100+'%');
        marker.append(el('i'),el('b'));
        info.append(marker);
        if(Number.isInteger(goalEvent.match_id)&&goalEvent.match_id>0){
          const link=el('a','cer-report','Zum Spielbericht');
          link.href=root+'/index.php?page=match&id='+goalEvent.match_id;
          info.append(link);
        }
        motion(marker,[{opacity:0,transform:'scaleX(.12)'},{opacity:1,transform:'scaleX(1)'}],1.2,.95);
      }
      layout.append(portrait,info);
      if(!golden)leagueTrophy(award,layout);
      screen.append(layout);
      if(club){
        function fit(){
          winnerName.style.removeProperty('--cer-winner-fit');
          const expected=parseFloat(getComputedStyle(winnerName).fontSize);
          const width=winnerName.clientWidth;
          if(width&&winnerName.scrollWidth>width){
            winnerName.style.setProperty('--cer-winner-fit',expected*(width-1)/winnerName.scrollWidth+'px');
          }
        }
        fit();
        titleFit=new ResizeObserver(fit);
        titleFit.observe(info);
      }
      if(kind==='award'){
        const arrival=club?'scale(.4) translateY(18%)':trainer?'translateX(-27%) scale(.88)':'translateX(-13%) scale(1.13)';
        motion(portrait,[{opacity:0,transform:arrival,filter:'brightness(2)'},{opacity:1,transform:'none',filter:'brightness(1)'}],0,.95);
        motion(info,[{opacity:0,clipPath:'inset(0 100% 0 0)'},{opacity:1,clipPath:'inset(0)'}],.15,.85);
      }
    }

    function showLineup(award,length){
      const lines=award.lineup;
      const slots=lines.flatMap((line,row)=>line.map((slot,i)=>({...slot,row,idx:i,count:line.length})));
      const entryOrder=slots.filter(slot=>slot.player).sort((a,b)=>b.row-a.row||a.idx-b.idx);
      const pitch=el('div','cer-pitch');
      pitch.append(el('div','cer-field'),el('div','cer-field-half'),el('div','cer-field-circle'),el('div','cer-box cer-box-top'),el('div','cer-box cer-box-bottom'));
      const stage=el('div','cer-xi');
      const heading=el('header','cer-xi-title');
      heading.append(el('div','cer-kicker',award.formation||''),el('h3','',award.title));
      if(!golden)leagueTrophy(award,heading);
      const bench=el('details','cer-bench');
      if(award.bench?.length){
        bench.append(el('summary','','Ersatzbank'));
        const list=el('ul');
        for(const player of award.bench)list.append(el('li','',player.position+' · '+player.name));
        bench.append(list);
        bench.hidden=true;
      }
      const nodes=entryOrder.map(slot=>{
        const node=el('div','cer-slot');
        const x=(slot.idx+1)*100/(slot.count+1);
        const y=13+slot.row*74/Math.max(1,lines.length-1);
        node.style.left=x+'%';
        node.style.top=y+'%';
        node.append(personImage(root,slot.player),el('b','',slot.position),el('strong','',slot.player.name));
        node.hidden=true;
        pitch.append(node);
        return node;
      });
      const feature=el('article','cer-xi-feature');
      stage.append(heading,pitch,feature);
      if(award.bench?.length)stage.append(bench);
      screen.append(stage);
      const lead=clamp(length*.08,1.3,2.4);
      const closing=clamp(length*.12,1.7,4.2);
      const pace=Math.max(.2,(length-lead-closing)/Math.max(1,entryOrder.length));
      lineup={entryOrder,nodes,feature,bench,lead,pace,active:-2,pitch,stage};
      motion(pitch,[{transform:'perspective(1050px) rotateX(38deg) translateY(17%) scale(.85)'},{transform:'perspective(1050px) rotateX(13deg)'}],0,lead);
    }

    function advanceLineup(t){
      if(!lineup)return;
      const {entryOrder,nodes,feature,bench,lead,pace,pitch,stage}=lineup;
      const index=reduced.matches?entryOrder.length:Math.floor((t-lead)/pace);
      if(index!==lineup.active){
        lineup.active=index;
        feature.replaceChildren();
        const slot=entryOrder[index];
        feature.hidden=!slot;
        bench.hidden=index<entryOrder.length;
        stage.classList.toggle('is-complete',index>=entryOrder.length);
        if(slot){
          const player=slot.player;
          feature.append(personImage(root,player),el('div','cer-kicker',slot.position),el('h4','',player.name));
          feature.append(identity(root,player));
          const values=stats(player,null,slot.position).slice(0,3).map(([v,k])=>number.format(v)+' '+k);
          if(values.length)feature.append(el('p','cer-values',values.join(' · ')));
        }
        nodes.forEach((node,i)=>{node.hidden=i>index||i===index;node.style.transform='';node.style.opacity='';});
      }
      const node=nodes[index];
      const fraction=clamp((t-lead-index*pace)/pace);
      if(node&&fraction>.59){
        node.hidden=false;
        const lift=1-ease((fraction-.59)/.41);
        node.style.opacity=String(1-lift*.75);
        node.style.transform='translate(-50%, '+(-50+27*lift)+'%) scale('+(1-.24*lift)+')';
        feature.style.opacity=String(1-ease((fraction-.59)/.3));
      }else feature.style.opacity='1';
      pitch.classList.toggle('is-complete',index>=entryOrder.length);
    }

    function lights(kind,t){
      if(!ctx||lastFx>=0&&Math.abs(t-lastFx)<(quality==='low'?1/12:1/30))return;
      lastFx=t;
      const w=quality==='low'?420:800,h=Math.round(w*9/16);
      if(atmosphere.width!==w){atmosphere.width=w;atmosphere.height=h;}
      ctx.clearRect(0,0,w,h);
      if(reduced.matches)return;
      const blackout=kind==='suspense'?ease((t-2)/2.8):0;
      const lightsOn=kind==='intro'?ease((t-.05)/3.2):1;
      const color=golden?'255,199,112':'143,201,255';
      ctx.globalCompositeOperation='screen';
      for(let i=0;i<6;i++){
        const level=(kind==='intro'?ease((t-i*.43)/2.05):lightsOn)*(1-.82*blackout);
        const x=w*(.12+i*.152), y=h*(.04+seed(i)*.08);
        const target=w*(.14+i*.142+Math.sin(t*.57+i*1.7)*.21);
        const cone=ctx.createLinearGradient(x,y,target,h*.79);
        cone.addColorStop(0,'rgba('+color+','+level*.24+')');
        cone.addColorStop(.21,'rgba('+color+','+level*.10+')');
        cone.addColorStop(1,'rgba('+color+',0)');
        ctx.fillStyle=cone;
        ctx.beginPath();ctx.moveTo(x-2,y);ctx.lineTo(x+2,y);ctx.lineTo(target+w*.092,h*.78);ctx.lineTo(target-w*.092,h*.78);ctx.fill();
        const mirror=ctx.createRadialGradient(target,h*.85,0,target,h*.85,w*.09);
        mirror.addColorStop(0,'rgba('+color+','+level*.14+')');mirror.addColorStop(1,'transparent');
        ctx.save();ctx.translate(0,h*.85);ctx.scale(1,.15);ctx.translate(0,-h*.85);
        ctx.fillStyle=mirror;ctx.fillRect(target-w*.1,h*.65,w*.2,h*.4);ctx.restore();
      }
      if(blackout>0){ctx.globalCompositeOperation='source-over';ctx.fillStyle='rgba(0,0,0,'+blackout*.5+')';ctx.fillRect(0,0,w,h);}
      const count=confetti?(current?.payload.code==='ballon_dor'?178:100):32;
      for(let i=0;i<count;i++){
        const s=seed(i+100);
        const y=((s+(t*(confetti?.13:.027))*(.4+seed(i+320)))%1)*h;
        const x=(seed(i+200)*w+Math.sin(t*1.2+i)*w*.034);
        ctx.save();ctx.translate(x,y);ctx.rotate(i+t*(.4+2*s));
        ctx.globalAlpha=(confetti?.75*(1-.65*ease((t-8)/5)):.25)*(.3+.7*lightsOn);
        ctx.fillStyle=golden||i%4?'#fbd58b':'#e3524f';
        ctx.fillRect(0,0,(confetti?2.3:.9)*(1+s),1+s*2);
        ctx.restore();
      }
      ctx.globalCompositeOperation='source-over';
    }

    function render(event,context){
      const kind=event?.kind||'intro';
      const award=event?.payload||{};
      current=event;
      renderedKind=kind;
      heldTime=context.elapsed;
      confetti=kind==='award'&&Boolean(award.winner)&&context.revealed;
      lineup=null;
      remaining=null;
      preview=null;
      suspense=null;
      titleFit?.disconnect();
      titleFit=null;
      lastFx=-1;
      scene.dataset.sequence=kind;
      scene.dataset.hero=award.code==='ballon_dor'?'ballon':'';
      scene.dataset.shot='';
      for(const {animation} of visuals)animation.cancel();
      visuals=[];
      screen.replaceChildren();
      if(golden)goldenTrophy(award,kind);
      if(context.nextEvent)warmPage(context.nextEvent);
      if(context.scheduled||kind==='countdown'){
        const heading=golden?screen:title('',context.title,context.scheduled,true);
        if(golden)goldenIntro();
        const clock=golden?el('div','cer-golden-clock cer-countdown'):heading;
        if(golden){
          if(context.scheduled)clock.append(el('small','',context.scheduled));
          heading.append(clock);
        }
        remaining=el('time',golden?'':'cer-countdown');
        remaining.dataset.end=String(context.scheduled?context.startsIn:context.length);
        clock.append(remaining);
      }else if(kind==='trophy'&&award.criteria){
        criteriaBoard(award);
      }else if(!golden&&award.code==='liga_meister'&&['category','trophy'].includes(kind)){
        const heading=title('',award.title,edition,true);
        leagueTrophy(award,heading);
      }else if(golden&&kind==='intro'){
        goldenIntro();
      }else if(golden&&kind==='carpet'){
        if(context.trophies?.length)showTrophyPreview(context.trophies,context.length);
        else goldenIntro();
      }else if(['intro','carpet','category','closing','finish','credits'].includes(kind)){
        const showName=golden?'The Golden Night':leagueBrand?.name?leagueBrand.name+' Awards':context.title;
        const label=kind==='category'?award.title:showName;
        const kicker=['finish','closing'].includes(kind)?'Gala-Abschluss'
          :kind==='credits'?'Eine Produktion von fmTV':kind==='carpet'?'Die Preisverleihung beginnt'
          :golden?'Royal Matchday':kind==='category'?(leagueBrand?.name||''):'';
        const heading=title(kicker,label,season,kind!=='category');
        if(!golden&&kind==='category')leagueTrophy(award,heading);
        if(kind!=='carpet')motion(heading,[{opacity:0,transform:'translateY(5%) scale(.91)'},{opacity:1,transform:'none'}],kind==='intro'?2:.15,1.35);
      }else if(kind==='suspense'&&award.code==='ballon_dor'){
        suspense={
          heading:title('','Die Entscheidung ist gefallen …').querySelector('h3'),
          length:Math.max(1,award.duration||4),
          step:-1,
          lines:['Die Entscheidung ist gefallen …','Der Ballon-d’Or-Gewinner',edition?'der '+edition+' ist …':'ist …'],
        };
      }else if(kind==='trophy'||kind==='suspense'){
        const heading=title(kind==='suspense'?'Die Entscheidung fällt …':golden?'':leagueBrand?.name||'',award.title);
        if(!golden)leagueTrophy(award,heading);
        if(kind==='suspense')motion(heading,[{opacity:1},{opacity:.3}],1.9,1.45);
      }else if(['nominees','candidates','finalists','ranking','jury'].includes(kind)){
        warmPage(event,context.page+1);
        board(kind,award,context.page,context.onPage,context.elapsed,context.pageTime,context.autoPage);
      }else if(award.lineup?.length){
        showLineup(award,context.length);
      }else if(['award','analysis','player','trainer','club','goal','statistics'].includes(kind)){
        if(context.revealed&&award.winner)showWinner(kind,award);
        else{
          const heading=title(award.title,award.winner?'Die Entscheidung fällt …':award.empty_reason||'Kein Ergebnis verfügbar');
          if(!golden)leagueTrophy(award,heading);
        }
      }else title(award.title||context.title,award.text||labels[kind]||'',season);
    }
    return {
      render,
      tick(t){
        if(!manualPause)heldTime=t;
        t=heldTime;
        const now=reduced.matches?100:t;
        if(remaining){
          const seconds=Math.max(0,Math.ceil(Number(remaining.dataset.end)-t));
          const clock=Math.floor(seconds/60)+':'+String(seconds%60).padStart(2,'0');
          if(remaining.textContent!==clock)remaining.textContent=clock;
        }
        if(suspense){
          const step=Math.min(2,Math.floor(t*3/suspense.length));
          if(step!==suspense.step){
            suspense.step=step;
            suspense.heading.textContent=suspense.lines[step];
          }
        }
        if(preview){
          const page=Math.min(preview.pages-1,Math.floor(t/preview.interval));
          if(page!==preview.page){
            preview.page=page;
            const start=page*preview.pageSize;
            preview.cards.start=start+1;
            preview.cards.replaceChildren(...preview.nodes.slice(start,start+preview.pageSize));
            if(preview.pageLabel)preview.pageLabel.textContent=(page+1)+' / '+preview.pages;
          }
        }
        for(const {animation,start} of visuals)animation.currentTime=(now-start)*1000;
        advanceLineup(t);
        lights(renderedKind,t);
      },
      motionPaused(value){manualPause=value;},
      quality(value){
        quality=value;
        scene.dataset.quality=value;
        lastFx=-1;
      },
      close(){titleFit?.disconnect();warmed.clear();}
    };
  }
  function mobileDetails(panel,event,page,revealed,onPage){
    const kind=event?.kind;
    const award=event?.payload||{};
    const ranking=['ranking','jury'].includes(kind);
    const candidates=['nominees','candidates','finalists'].includes(kind);
    const pool=ranking?award.ranking:candidates?award.nominees:null;
    const criteria=kind==='trophy'&&award.criteria;
    const winner=revealed&&['award','analysis','player','trainer','club','goal','statistics'].includes(kind)&&award.winner;
    const size=pageSize(kind);
    const pages=Math.max(1,Math.ceil((pool?.length||0)/size));
    const at=clamp(page||0,0,pages-1);
    const key=[event?.seq,at,Boolean(winner)].join(':');
    if(panel.dataset.key===key)return;
    panel.dataset.key=key;
    panel.hidden=!(pool?.length||criteria||winner);
    if(panel.hidden)return;
    const label=criteria?'Bewertungskriterien':ranking?'Rangliste':candidates?'Nominierte':'Ergebnis';
    const focusedPage=panel.contains(document.activeElement)?document.activeElement.dataset.mobilePage:null;
    panel.replaceChildren(el('summary','',award.title+' · '+label+(pages>1?' ('+(at+1)+'/'+pages+')':'')));
    if(pool?.length){
      const list=el(ranking?'ol':'ul');
      for(const [index,entry] of pool.slice(at*size,(at+1)*size).entries()){
        const item=el('li');
        if(ranking)item.value=entry.rank??(at*size+index+1);
        item.append(el('strong','',entry.name));
        const values=[entry.club,ranking&&entry.points!=null?number.format(entry.points)+' Punkte':''].filter(Boolean);
        if(values.length)item.append(el('span','',values.join(' · ')));
        list.append(item);
      }
      panel.append(list);
      if(pages>1){
        const nav=el('nav','cer-mobile-pagination');
        nav.setAttribute('aria-label','Seiten der aktuellen Award-Szene');
        for(const [delta,text] of [[-1,'Zurückblättern'],[1,'Weiterblättern']]){
          const control=el('button','',text);
          control.type='button';
          control.dataset.mobilePage=String(delta);
          control.disabled=at+delta<0||at+delta>=pages;
          control.addEventListener('click',()=>onPage(at+delta));
          nav.append(control);
        }
        panel.append(nav);
        if(focusedPage) (Array.from(nav.children).find(button=>button.dataset.mobilePage===focusedPage&&!button.disabled)
          ||panel.querySelector('summary')).focus({preventScroll:true});
      }
    }else if(criteria){
      panel.append(el('p','',criteria.summary));
      if(criteria.description)panel.append(el('p','',criteria.description));
      if(criteria.weights?.length){
        const list=el('ul');
        for(const row of criteria.weights)list.append(el('li','',row.label+' · '+row.weight+' %'));
        panel.append(list);
      }
    }else if(winner){
      panel.append(el('p','',award.winner));
    }
  }

  window.FmtvCeremony={create,labels,pageSize,mobileDetails};
})();
