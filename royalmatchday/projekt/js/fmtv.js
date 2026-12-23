(() => {
  'use strict';
  const element=(tag,cls='',text='')=>{
    const node=document.createElement(tag);
    node.className=cls;
    if(text)node.textContent=text;
    return node;
  };
  const button=(text,handler,cls='')=>{
    const node=element('button',cls,text);
    node.type='button';
    node.addEventListener('click',handler);
    return node;
  };
  const asDate=seconds=>new Date(Number(seconds)*1000).toLocaleString('de-DE',{dateStyle:'full',timeStyle:'short'});
  const clock=value=>{
    const seconds=Math.max(0,Math.floor(value));
    return String(Math.floor(seconds/60)).padStart(2,'0')+':'+String(seconds%60).padStart(2,'0');
  };
  function status(show){
    if(show.mode==='public')return 'TESTSENDUNG';
    if(show.mode==='private')return 'PRIVATER TEST';
    if(show.status==='live')return 'LIVE';
    if(show.status==='finished')return 'RE-LIVE';
    return 'DEMNÄCHST';
  }
  function title(show){return show.competition+' · '+show.round_name;}
  function badge(show){return element('span','fmtv-badge'+(show.status==='live'?' is-live':''),status(show));}
  function team(club,root){
    const node=element('span','fmtv-team');
    const initials=club?.name?.split(/\s+/).map(word=>word[0]).join('').slice(0,3)||'–';
    const fallback=element('span','fmtv-crest-placeholder',/^Testverein \d+$/.test(club?.name)?club.name.split(' ').pop():initials);
    fallback.setAttribute('aria-hidden','true');
    if(club?.crest){
      const img=element('img');
      img.src=root+'/uploads/club/'+encodeURIComponent(club.crest);
      img.alt='';
      img.loading='lazy';
      img.addEventListener('error',()=>img.replaceWith(fallback));
      node.append(img);
    }else if(club)node.append(fallback);
    node.append(element('strong','',club?.name||'Noch offen'));
    return node;
  }
  const isGala=show=>['awards','ceremony'].includes(show.format);
  function hero(show,select,root,gala){
    const node=element('section','fmtv-hero'+(gala?' fmtv-hero-gala':''));
    const copy=element('div','fmtv-hero-copy');
    const kicker=element('div','fmtv-kicker',gala?'GALAS':'WETTBEWERBE');
    if(gala&&show&&!show.competition.includes('Golden Night'))node.classList.add('fmtv-hero-league');
    if(show)kicker.append(badge(show));
    copy.append(kicker);
    copy.append(element('h3','',gala?'Preisverleihungen':'Auslosungen'));
    if(show){
      copy.append(element('p','',title(show)),element('small','',asDate(show.scheduled_at)),
        button(show.status==='live'?'Live ansehen':show.status==='finished'?'Aufzeichnung ansehen':'Sendung öffnen',()=>select(show.id),'fmtv-primary'));
    }else copy.append(element('p','',gala?'Golden Night und League Awards':'Derzeit ist keine Auslosung angekündigt.'));
    if(gala){
      const link=element('a','fmtv-hero-archive','Zur Award-Zentrale');
      link.href=root.replace(/\/$/,'')+'/index.php?page=halloffame';
      copy.append(link);
    }
    node.append(copy);
    return node;
  }
  function row(show,select){
    const node=button('',()=>select(show.id),'fmtv-row');
    const copy=element('span');
    copy.append(element('strong','',title(show)),element('small','',asDate(show.scheduled_at)));
    node.append(copy,badge(show),element('span','fmtv-arrow','›'));
    return node;
  }
  function choice(values,selected){
    const select=element('select');
    for(const [value,label] of values){
      const option=element('option','',label);
      option.value=value;
      option.selected=String(value)===String(selected);
      select.append(option);
    }
    return select;
  }
  function labeled(text,input){
    const label=element('label');
    label.append(element('span','',text),input);
    return label;
  }
  function alert(node,text){
    const error=element('p','fmtv-error',text);
    error.role='alert';
    node.prepend(error);
  }
  async function testStudio(host,api,select,canPublic,root){
    const data=await api('fmtv-test-options');
    if(!host.isConnected)return;
    const box=element('section','fmtv-test');
    box.append(element('h3','','Testauslosung erstellen'),element('p','','Testsendungen verwenden einen eigenen Spielstand und erscheinen getrennt vom offiziellen Re-Live.'));
    const form=element('form','fmtv-form');
    const competition=choice(Object.keys(data.competitions).map(name=>[name,name]),'Nationaler Testpokal');
    const phase=choice(data.rounds.map(name=>[name,name]),'Achtelfinale');
    const speed=choice([[.5,'0,5×'],[1,'1×'],[2,'2×'],[4,'4×']],1);
    const visibility=choice(canPublic?[['private','Privater Animationstest'],['public','Öffentliche Testsendung']]:[['private','Privater Animationstest']],'private');
    const media=choice([['video','Video'],['gif','GIF']], 'video');
    const voice=element('input'),music=element('input'),effects=element('input'),realClubs=element('input');
    realClubs.type='checkbox';
    const realLabel=labeled('Echte Vereine automatisch wählen',realClubs);
    for(const input of [voice,music,effects]){input.type='checkbox';input.checked=true;}
    const mediaOptions=element('div','fmtv-test-media');
    mediaOptions.append(labeled('Animationsverfahren',media),labeled('Sprachmoderation',voice),
      labeled('Musik',music),labeled('Soundeffekte',effects),realLabel);
    const drawSize=choice([[0,'Laut Wettbewerbsphase'],...[2,4,8,16,32,64,128].map(n=>[n,n+' Vereine'])],0);
    const sizeField=labeled('Lostopfgröße im nationalen Test',drawSize);
    const clubs=element('input');
    clubs.placeholder='Leer für Testvereine';
    clubs.maxLength=1280;
    const sync=()=>{
      const code=data.competitions[competition.value];
      const national=code==='cup';
      sizeField.hidden=!national;
      if(!national)drawSize.value='0';
      for(const option of phase.options){
        option.disabled=code==='sc'?option.value!=='Finale':national&&['Ligaphase','Play-offs'].includes(option.value);
      }
      if(phase.selectedOptions[0]?.disabled)phase.value=code==='sc'?'Finale':'Achtelfinale';
      realLabel.hidden=phase.value==='Ligaphase';
      if(realLabel.hidden)realClubs.checked=false;
    };
    competition.addEventListener('change',sync);
    phase.addEventListener('change',sync);
    const submit=button('Testauslosung starten',()=>{},'fmtv-primary');
    submit.type='submit';
    form.append(labeled('Wettbewerb',competition),labeled('Wettbewerbsphase',phase),
      labeled('Animationsgeschwindigkeit',speed),labeled('Sichtbarkeit',visibility),
      labeled('Vereins-IDs in Lostopf-Reihenfolge',clubs));
    if(data.media)form.append(sizeField,mediaOptions);
    form.append(submit);
    form.addEventListener('submit',async event=>{
      event.preventDefault();
      submit.disabled=true;
      form.querySelector('.fmtv-error')?.remove();
      try{
        const response=await api('fmtv-test-create',{competition:competition.value,round:phase.value,
          visibility:visibility.value,clubs:clubs.value,size:drawSize.value,media:media.value,voice:voice.checked?'1':'0',
          music:music.checked?'1':'0',effects:effects.checked?'1':'0',real_clubs:realClubs.checked?'1':'0'},true);
        select(response.show,Number(speed.value));
      }catch(error){alert(form,error.message);}
      finally{submit.disabled=false;}
    });
    box.append(form);
    host.append(box);
    if(data.media)previewStudio(box,media,speed,voice,music,effects,root,api,competition,phase);
    sync();
  }
  let studioPackRequest;
  const slipTurnTime=.42;
  const studioLiveDelay=3.2;
  const reducedMotion=window.matchMedia('(prefers-reduced-motion: reduce)');
  let awardStudioDraft;
  async function awardStudio(host,api,root,launch){
    const draft=launch?awardStudioDraft:null;
    host.replaceChildren(element('p','','Award-Teststudio wird geladen …'));
    const options=await api({});
    if(!host.isConnected)return;
    const form=element('form','fmtv-test fmtv-award-studio-form');
    const cards=element('div','fmtv-award-studio-cards');
    const events=[['league','RMD League Awards'],['global','RMD – The Golden Night']];
    let preparing=false;
    const scope=choice(events,draft?.scope||'league');
    for(const [key,label] of events){
      const cover=element('button','fmtv-award-studio-cover');
      cover.type='button';
      cover.dataset.scope=key;
      const art=element('img','');
      art.src=root+'/media/fmtv/awards/'+(key==='global'?'golden':'league')+'-cover.webp';
      art.alt='';
      cover.append(art,element('strong','',label));
      cover.addEventListener('click',()=>{scope.value=key;configure();});
      cards.append(cover);
    }
    const source=choice(Object.entries(options.sources),draft?.source||'roster');
    const cycle=choice([],0);
    const country=choice([], '');
    const league=choice([],0);
    league.setAttribute('aria-label','Liga');
    const award=choice([], '');
    const speed=choice([[1,'1×'],[2,'2×'],[5,'5×'],[10,'10×']],draft?.speed||1);
    const roster=element('fieldset','fmtv-award-roster');
    const rosterOptions=element('details','fmtv-award-roster-options');
    rosterOptions.open=Boolean(draft?.manualRoster);
    rosterOptions.append(element('summary','','Teilnehmer gezielt auswählen'),roster);
    const rosterHelp=element('p','fmtv-award-roster-info');
    const clubs=new Map(draft?.clubs||[]);
    const players=new Map(draft?.players||[]);
    const club=choice([['','Alle Vereine'],...(options.clubs||[]).map(row=>[row.id,row.name])],draft?.rosterClub||'');
    club.setAttribute('aria-label','Verein');
    const search=element('input');
    search.type='search';
    search.placeholder='Spielername eingeben';
    const player=choice([['','Spieler auswählen']],'');
    player.setAttribute('aria-label','Spieler');
    const clubList=element('div','fmtv-award-picks');
    const playerList=element('div','fmtv-award-picks');
    const feedback=element('p','');
    feedback.setAttribute('role','status');
    let searchRequest=0,searchTimer,rosterLeague;
    const addClub=button('Verein hinzufügen',()=>{
      if(!club.value||clubs.size>=30)return;
      clubs.set(club.value,club.selectedOptions[0].textContent);
      updatePicks();
    });
    const addPlayer=button('Spieler hinzufügen',()=>{
      if(!player.value||players.size>=30)return;
      players.set(player.value,player.selectedOptions[0].textContent);
      updatePicks();
    });
    function updatePicks(){
      for(const [list,picks] of [[clubList,clubs],[playerList,players]]){
        list.replaceChildren(...[...picks].map(([id,name])=>{
          const remove=button(name+' ×',()=>{picks.delete(id);updatePicks();});
          remove.setAttribute('aria-label',name+' entfernen');
          return remove;
        }));
      }
      addClub.disabled=!club.value||clubs.size>=30;
      addPlayer.disabled=!player.value||players.size>=30;
      rosterHelp.textContent=rosterOptions.open&&(clubs.size||players.size)
        ? `${players.size} Spieler und ${clubs.size} Vereine für diesen Test ausgewählt.`
        : 'Beim Start lädt das Studio automatisch Spieler und Vereine aus deiner Spielwelt.';
    }
    function searchRoster(){
      clearTimeout(searchTimer);
      const request=++searchRequest;
      player.replaceChildren(new Option('Spieler auswählen',''));
      updatePicks();
      if(!club.value&&search.value.trim().length<2){
        feedback.textContent='Wähle einen Verein oder gib mindestens zwei Buchstaben ein.';
        return;
      }
      feedback.textContent='Spieler werden gesucht …';
      searchTimer=setTimeout(async()=>{
        try{
          const data=await api({roster_search:'1',club:club.value,league:scope.value==='league'?league.value:0,q:search.value});
          if(request!==searchRequest||!roster.isConnected)return;
          player.append(...data.players.map(row=>new Option(row.name+(row.club?' · '+row.club:''),row.id)));
          feedback.textContent=data.players.length===0?'Keine Spieler gefunden.':
            data.players.length===50?'50 Treffer. Präzisiere die Suche, um weitere Spieler zu finden.':'';
        }catch(error){if(request===searchRequest)feedback.textContent=error.message;}
      },200);
    }
    club.addEventListener('change',searchRoster);
    search.addEventListener('input',searchRoster);
    player.addEventListener('change',updatePicks);
    const clubGroup=element('div','fmtv-award-pick-group');
    clubGroup.append(labeled('Verein',club),addClub,clubList);
    const playerGroup=element('div','fmtv-award-pick-group');
    playerGroup.append(labeled('Spieler suchen',search),labeled('Spieler',player),addPlayer,playerList);
    roster.append(element('p','','Die Auswahl bestimmt die Besetzung der Testgala. Der Meistertitel richtet sich nach der Ligatabelle.'),clubGroup,playerGroup,feedback);
    const cycleField=labeled('Saison',cycle);
    const leagueField=labeled('Liga',league);
    const countryField=labeled('Land',country);
    const status=element('p','fmtv-status');
    status.setAttribute('role','status');
    const start=element('button','fmtv-primary','Testübertragung starten');
    start.type='submit';
    const setChoices=(field,values,selected)=>{
      field.replaceChildren(...choice(values,selected).children);
      if(values.some(([value])=>String(value)===selected))field.value=selected;
    };
    function configure(initial=false){
      const seasons=options.seasons.filter(row=>source.value!=='current'||row.status==='active');
      const selectedCycle=initial?draft?.cycle:cycle.value;
      const defaultCycle=source.value==='roster'?'0':String(seasons.find(row=>row.status==='active')?.id||'');
      setChoices(cycle,[...(source.value==='fiction'?[[0,'Testsaison']]:source.value==='roster'?[[0,'Aktuelle oder letzte Saison der Liga']]:[]),...seasons.map(row=>[row.id,row.name])],selectedCycle||defaultCycle);
      let leagues=options.leagues.filter(row=>Number(cycle.value)===0||Number(row.cycle)===Number(cycle.value));
      leagues=[...new Map(leagues.map(row=>[row.id,row])).values()];
      setChoices(country,[['','Alle Länder'],...[...new Set(leagues.map(row=>row.land).filter(Boolean))].map(land=>[land,land])],initial?draft?.country:country.value);
      setChoices(league,[...(source.value==='fiction'?[[0,'Testliga']]:[]),...leagues.filter(row=>!country.value||row.land===country.value).map(row=>[row.id,row.name])],initial?draft?.league:league.value);
      setChoices(award,[['','Vollständige Preisverleihung'],...Object.entries(options.catalogue[scope.value]).map(([code,item])=>[code,item.label])],initial?draft?.award:award.value);
      const pickLeague=scope.value==='league';
      cycleField.hidden=source.value==='roster'&&!pickLeague;
      leagueField.hidden=countryField.hidden=!pickLeague;
      rosterHelp.hidden=rosterOptions.hidden=source.value!=='roster';
      if(source.value==='roster'){
        const leagueKey=pickLeague?league.value:'';
        if(rosterLeague!==undefined&&rosterLeague!==leagueKey){clubs.clear();players.clear();}
        rosterLeague=leagueKey;
        const eligible=(options.clubs||[]).filter(row=>!leagueKey||String(row.league)===leagueKey);
        setChoices(club,[['','Alle Vereine'],...eligible.map(row=>[row.id,row.name])],club.value);
        if(rosterOptions.open)searchRoster();
        else updatePicks();
      }
      start.disabled=preparing||(pickLeague&&source.value!=='fiction'&&!league.value)
        ||(['current','history'].includes(source.value)&&!cycle.value);
      for(const cover of cards.children)cover.setAttribute('aria-pressed',String(cover.dataset.scope===scope.value));
    }
    form.append(element('h2','','fmTV | Award-Teststudio'),element('p','','Privater Admin-Testlauf'),cards,
      labeled('Veranstaltung',scope),labeled('Datenquelle',source),cycleField,countryField,leagueField,
      labeled('Testumfang',award),labeled('Wiedergabegeschwindigkeit',speed),rosterHelp,start,status,rosterOptions);
    if(launch){
      const preview=element('a','btn','Award-Testseiten öffnen ↗');
      preview.href=root.replace(/\/$/,'')+'/?page=awards-center&award_preview=1';
      preview.target='_blank';
      preview.rel='noopener';
      form.insertBefore(preview,cards);
    }
    const screen=element('div','fmtv fmtv-watch fmtv-award-inline');
    const back=()=>{screen.replaceChildren();screen.hidden=true;form.hidden=false;start.focus();};
    screen.hidden=true;
    host.replaceChildren(form,screen);
    for(const field of [scope,source,cycle,country,league])field.addEventListener('change',()=>configure());
    rosterOptions.addEventListener('toggle',()=>{
      if(rosterOptions.open&&source.value==='roster')searchRoster();
      else updatePicks();
    });
    configure(Boolean(draft));
    form.addEventListener('submit',async event=>{
      event.preventDefault();
      if(preparing)return;
      preparing=true;
      start.disabled=true;
      status.textContent='Die Szenen werden vorbereitet …';
      try{
        const settings={scope:scope.value,source:source.value,cycle:cycle.value,league:league.value,award:award.value,
          clubs:rosterOptions.open?[...clubs.keys()].join(','):'',players:rosterOptions.open?[...players.keys()].join(','):''};
        if(scope.value==='global'&&source.value==='roster'){settings.cycle='0';settings.league='0';}
        const data=await api(settings);
        if(!host.isConnected)return;
        if(launch){
          awardStudioDraft={...settings,cycle:cycle.value,league:league.value,country:country.value,
            rosterClub:club.value,speed:speed.value,manualRoster:rosterOptions.open,clubs:[...clubs],players:[...players]};
          launch(data,Number(speed.value));
          return;
        }
        form.hidden=true;
        screen.hidden=false;
        await watch(screen,'award-studio',async()=>data,root,Number(speed.value),back);
        status.textContent='';
      }catch(error){back();status.textContent=error.message;}
      finally{preparing=false;configure();}
    });
  }

  function smoothStep(progress){return progress*progress*(3-2*progress);}
  function usesPaper(profile){return !['wall','ball'].includes(profile?.reveal);}
  let studioFilterId=0;
  function artworkImage(className,paths,root,onMissing){
    const image=element('img',className);
    image.alt='';
    let index=0;
    const next=()=>{
      const path=paths[index++];
      if(path)image.src=/^(\/|https:\/\/)/.test(path)?path:root+'/'+path;
      else onMissing(image);
    };
    image.addEventListener('error',next);
    next();
    return image;
  }
  function ballFilter(color){
    const svg=(name,attributes)=>{
      const node=document.createElementNS('http://www.w3.org/2000/svg',name);
      for(const [key,value] of Object.entries(attributes))node.setAttribute(key,value);
      return node;
    };
    const id='fmtv-ball-tint-'+ ++studioFilterId;
    const definitions=svg('svg',{width:0,height:0,'aria-hidden':'true',class:'fmtv-pack-filter'});
    const filter=svg('filter',{id,'color-interpolation-filters':'sRGB'});
    const grayscale=svg('feColorMatrix',{type:'saturate',values:0});
    const tint=svg('feComponentTransfer',{});
    for(const [i,channel] of [...'RGB'].entries()){
      const base=parseInt(color.slice(1+i*2,3+i*2),16)/255;
      tint.append(svg('feFunc'+channel,{type:'table',tableValues:[
        base*.15,base*.29,base*.54,base*.83,base+(1-base)*.38,
      ].join(' ')}));
    }
    filter.append(grayscale,tint);
    definitions.append(filter);
    return {definitions,id};
  }
  function loadStudioPack(root){
    studioPackRequest??=fetch(root+'/media/fmtv/pack-v1/manifest.json?v=20261127-v214').then(response=>{
      if(!response.ok)throw Error('Studiopaket nicht verfügbar');
      return response.json();
    }).catch(()=>null);
    return studioPackRequest;
  }
  function studioRoom(scene,root,graphics){
    const room=element('div','fmtv-room');
    const copy=element('div','fmtv-room-copy');
    const name=element('strong');
    const round=element('small');
    copy.append(name,round);
    const trophy=element('img','fmtv-room-trophy');
    trophy.alt='';
    trophy.hidden=true;
    trophy.addEventListener('error',()=>trophy.hidden=true);
    room.append(trophy,copy);
    scene.prepend(room);
    function set(show,art){
      name.textContent=show.competition;
      round.textContent=show.round_name;
      trophy.hidden=!art;
      if(art)trophy.src=artUrl(art);
      else trophy.removeAttribute('src');
    }
    const packRoom=element('div','fmtv-pack-room');
    const packCanvas=element('div','fmtv-pack-canvas');
    packRoom.append(packCanvas);
    scene.insertBefore(packRoom,room.nextSibling);
    let activePack=null,ballCount=-1,packSelection=0,banner,roundName,paper,paperFace,opening;
    const balls=element('div','fmtv-pack-balls');
    let studioLogo=null,moderator=null,moderatorDefaults;
    function setStudioLayout(layout){
      if(moderator){
        const {x,y}=layout?.moderator||moderatorDefaults;
        moderator.style.left=x/16+'%';
        moderator.style.top=y/9+'%';
      }
      const original=activePack?.studio.position_logo;
      if(!studioLogo||!original)return;
      const {x,y,scale=100}=layout||original;
      studioLogo.style.left=x/16+'%';
      studioLogo.style.setProperty('--pack-logo-top',y/9+'%');
      studioLogo.style.setProperty('--pack-logo-width',original.max[0]*scale/1600+'%');
      studioLogo.style.setProperty('--pack-logo-height',original.max[1]*scale/900+'%');
      studioLogo.classList.toggle('is-lit',Boolean(original.beleuchtet));
    }
    function artUrl(path){return path.startsWith('/')||path.startsWith('https://')?path:root+'/'+path;}
    function setMatch(pair){
      if(!activePack)return;
      banner.toggleAttribute('data-match',Boolean(pair));
      if(pair)banner.replaceChildren(team(pair.home,root),element('span','','–'),team(pair.away,root));
      else banner.textContent=roundName;
    }
    function layer(path,kind,position){
      const image=element('img','fmtv-pack-layer fmtv-pack-'+kind);
      if(kind==='studio')image.fetchPriority='high';
      image.src=root+'/media/fmtv/pack-v1/'+path;
      image.alt='';
      if(position){
        image.style.left=position.x/16+'%';
        image.style.top=position.y/9+'%';
        image.style.width=position.max[0]/16+'%';
        image.style.height=position.max[1]/9+'%';
      }
      return image;
    }
    function setPaper(clip,club,turn=0,zoomTime=0){
      if(!activePack||!paper)return;
      paper.hidden=clip==='none';
      const motion=clip==='club'?1:turn;
      const zoom=clip==='club'?(reducedMotion.matches?1:smoothStep(Math.min(1,zoomTime/.46))):0;
      paper.style.setProperty('--paper-scale',String(1+.65*zoom));
      paper.style.setProperty('--paper-turn',(-180*motion)+'deg');
      opening.style.setProperty('--capsule-fade',String(1-motion));
      if(clip==='club'&&club){
        const key=JSON.stringify([club.id,club.name,club.crest]);
        if(paperFace.dataset.club!==key){
          paperFace.replaceChildren(team(club,root));
          paperFace.dataset.club=key;
        }
      }else if(paperFace.firstChild){
        paperFace.replaceChildren();
        delete paperFace.dataset.club;
      }
    }
    async function usePack(id,show,logos,layout){
      const request=++packSelection;
      activePack=null;
      ballCount=-1;
      delete scene.dataset.pack;
      scene.append(graphics);
      if(!id)return;
      const manifest=await loadStudioPack(root);
      const studio=manifest?.competitions.find(entry=>entry.id===id);
      if(!studio||request!==packSelection)return;
      const background=layer(studio.assets.studio,'studio');
      let timeout;
      try{
        await Promise.race([background.decode(),new Promise(resolve=>timeout=setTimeout(resolve,8000))]);
      }catch(error){
        background.hidden=true;
      }finally{clearTimeout(timeout);}
      if(request!==packSelection)return;
      activePack={studio,shared:manifest.shared};
      const {shared}=activePack;
      const upper=element('div','fmtv-pack-upper');
      upper.append(layer(shared['fmtv-logo'],'brand'));
      if(show.mode==='official')upper.append(layer(shared['live-badge'],'live'));
      upper.append(element('span','',show.competition));
      roundName=show.round_name;
      banner=element('div','fmtv-pack-banner',roundName);
      const marks=[...new Set([studio.sendelogo,...(logos||[])].filter(path=>path&&!path.includes('/competition-trophies/')))];
      studioLogo=marks.length?artworkImage('fmtv-pack-layer fmtv-pack-logo',marks,root,image=>image.remove()):null;
      moderatorDefaults=manifest.anordnung_vorschau.moderator;
      moderator=layer(shared.moderator,'moderator',moderatorDefaults);
      setStudioLayout(layout);
      opening=element('div','fmtv-pack-opening');
      opening.append(layer(shared['ball-bottom'],'bottom'),layer(shared['ball-top'],'lid'));
      paper=null;
      if(show.format!=='league'&&usesPaper(show)){
        paper=element('div','fmtv-slip fmtv-pack-paper');
        paperFace=element('div','fmtv-pack-paper-front');
        const back=element('div','fmtv-pack-paper-back');
        back.setAttribute('aria-hidden','true');
        paper.append(back,paperFace);
        paper.style.setProperty('--paper-texture','url("'+root+'/media/fmtv/pack-v1/'+shared['paper-back']+'")');
      }
      const tint=ballFilter(studio.akzentfarbe);
      packCanvas.style.setProperty('--pack-accent',studio.akzentfarbe);
      packCanvas.style.setProperty('--pack-ball-filter','url(#'+tint.id+')');
      upper.style.backgroundImage='url("'+root+'/media/fmtv/pack-v1/'+shared.kopfzeile+'")';
      banner.style.backgroundImage='url("'+root+'/media/fmtv/pack-v1/'+shared.bauchbinde+'")';
      packCanvas.replaceChildren(background,...(studioLogo?[studioLogo]:[]),
        layer(studio.assets.trophy,'trophy',studio.position_trophaee),
        moderator,
        layer(shared.desk,'desk',manifest.anordnung_vorschau.desk),balls,
        layer(shared.bowl,'bowl',manifest.anordnung_vorschau.bowl),
        layer(shared['ball-closed'],'drawn-ball'),opening,upper,banner,tint.definitions);
      if(paper)packCanvas.append(paper);
      if(show.format!=='league')packCanvas.append(graphics);
      scene.dataset.pack=id;
    }
    function profileForShot(profile,clip,remaining,time=0){
      if(activePack&&profile?.pack===activePack.studio.id){
        delete scene.dataset.studio;
        scene.classList.remove('fmtv-room-wide');
        scene.dataset.packShot=clip;
        if(clip==='draw'||clip==='open'){
          const motion=reducedMotion.matches?1:smoothStep(Math.min(1,time/(clip==='draw'?.55:.36)));
          packCanvas.style.setProperty('--pack-motion',String(motion));
        }
        scene.dataset.presenter=String(profile.presenter!==false);
        const selected=clip==='draw'||clip==='open';
        const count=Math.min(7,Math.max(0,(remaining??7)-Number(selected)));
        if(count!==ballCount){
          ballCount=count;
          balls.replaceChildren(...Array.from({length:count},(_,index)=>{
            const ball=layer(activePack.shared['ball-closed'],'ball');
            ball.style.setProperty('--ball-index',index);
            const front=index>=4;
            const rowCount=front?count-4:Math.min(4,count);
            const column=index%4-(rowCount-1)/2;
            ball.style.left=(33.5+column*21)+'%';
            ball.style.top=(front?14:0)+'%';
            return ball;
          }));
        }

        return {...profile,presenter:false};
      }
      delete scene.dataset.packShot;
      const themed=['gold','blue','orange','green'].includes(profile?.theme)&&profile.studio;
      if(themed)scene.dataset.studio=profile.theme;
      else delete scene.dataset.studio;
      const wide=themed&&['intro','finish','pair'].includes(clip);
      scene.classList.toggle('fmtv-room-wide',Boolean(wide));
      return wide?{...profile,presenter:false}:profile;
    }
    return {set,usePack,profileForShot,setMatch,setPaper,setStudioLayout,moderatorDefaults:()=>moderatorDefaults,canvas:packCanvas,accent:()=>activePack?.studio.akzentfarbe,hasPaper:()=>Boolean(activePack&&paper),composed:()=>Boolean(activePack)};
  }
  function previewStudio(box,format,speed,voice,music,effects,root,api,competition,phase){
    const details=element('details','fmtv-preview');
    details.append(element('summary','','Studio und einzelne Sequenzen ansehen'));
    const controls=element('div','fmtv-controls');
    const media=window.FmtvMedia;
    const clip=choice(Object.entries(media.labels),'intro');
    const reveal=choice([['combined','Kugel und Papierzettel'],['paper','Papierzettel'],['ball','Kugel'],['wall','Studiowand']],'combined');
    const name=element('input');
    name.type='text';
    name.value='Royal Matchday Testverein';
    name.maxLength=80;
    name.setAttribute('aria-label','Name des Testvereins');
    const clubs=choice([['','Eingegebenen Namen verwenden']],'');
    let matching=[],searchTimer;
    const repeat=element('input');
    repeat.type='checkbox';
    const scene=element('div','fmtv-scene');
    const graphics=element('div','fmtv-graphics');
    scene.append(graphics);
    const player=media.player(scene,root),audio=media.audio();
    const room=studioRoom(scene,root,graphics);
    let studio={presenter:false},selection=0;
    let position=0,last=0,playing=false,request=0,announce=null;
    function view(){
      const selected=matching.find(club=>String(club.id)===clubs.value)||{name:name.value||'Testverein'};
      const payload={club:selected,side:'home',home:selected,away:{name:'Gastverein'}};
      return {kind:['mix','draw','open'].includes(clip.value)?'ball':clip.value,payload};
    }
    function options(){return {...studio,version:2,format:format.value,gif:true,reveal:reveal.value};}
    function playShot(){
      const paperReveal=room.hasPaper()&&usesPaper(options());
      const turning=paperReveal&&clip.value==='club'&&playing&&!reducedMotion.matches&&position<slipTurnTime;
      const shot=turning?'open':clip.value;
      if(room.hasPaper())room.setPaper(paperReveal?shot:'none',shot==='club'?view().payload.club:null,
        turning?smoothStep(position/slipTurnTime):Number(shot==='club'),playing||position?Math.max(0,position-slipTurnTime):.46);
      const motionTime=turning?1:position;
      player.show(shot,room.profileForShot(options(),shot,undefined,motionTime),position,playing,Number(speed.value));
    }
    function draw(){
      const event=view();
      scene.dataset.shot=event.kind;
      drawScene(graphics,root,event,options(),clip.value,room.composed(),room.hasPaper()&&usesPaper(options()));
      room.setMatch(event.kind==='pair'?event.payload:null);
      playShot();
    }
    function frame(now){
      if(!details.isConnected){audio.close();player.stop();return;}
      if(!details.open)return;
      position+=(now-last)/1000*Number(speed.value);
      last=now;
      if(position>=media.duration[clip.value]){
        if(repeat.checked)position=0;
        else{position=media.duration[clip.value];playing=false;play.textContent='Abspielen';}
      }
      playShot();
      if(announce&&position>=slipTurnTime){announce();announce=null;}
      if(playing)request=requestAnimationFrame(frame);
    }
    const play=button('Abspielen',()=>{
      playing=!playing;
      play.textContent=playing?'Pause':'Abspielen';
      if(!playing){cancelAnimationFrame(request);announce=null;audio.silence();draw();return;}
      if(position>=media.duration[clip.value])position=0;
      last=performance.now();
      audio.unlock();
      const event=view();
      const speak=()=>audio.event(event,media.narration(event,{competition:'Testpokal',round_name:'Teststudio'},0,'live'),
        {voice:voice.checked,music:music.checked,effects:effects.checked},Number(speed.value));
      playShot();
      if(room.hasPaper()&&usesPaper(options())&&clip.value==='club'&&!reducedMotion.matches&&position<slipTurnTime)announce=speak;
      else speak();
      request=requestAnimationFrame(frame);
    });
    function reset(){
      cancelAnimationFrame(request);
      playing=false;position=0;announce=null;
      play.textContent='Abspielen';
      audio.silence();
      if(details.open)draw();
      else player.show('',null,0,false,1);
    }
    for(const input of [clip,format,reveal,name,clubs])input.addEventListener('change',reset);
    name.addEventListener('input',()=>{
      const q=name.value.trim();
      clearTimeout(searchTimer);
      clubs.replaceChildren(...choice([['','Eingegebenen Namen verwenden']],'').children);
      matching=[];
      if(q.length<2)return;
      searchTimer=setTimeout(async()=>{
        try{
          const result=await api('fmtv-test-options',{q});
          if(q!==name.value.trim()||!details.isConnected)return;
          matching=result.clubs||[];
          for(const club of matching){
            const option=element('option','',club.name);
            option.value=club.id;
            clubs.append(option);
          }
        }catch(error){/* Der eingegebene Text bleibt für die Vorschau verfügbar. */}
      },250);
    });
    async function loadStudio(){
      const token=++selection;
      if(!details.open){reset();return;}
      const show={competition:competition.value,round_name:phase.value};
      room.set(show,'');
      room.usePack(null,show);
      studio={presenter:false};
      reset();
      try{
        const result=await api('fmtv-test-options',{competition:show.competition,round:show.round_name});
        if(token!==selection||!details.isConnected)return;
        studio=result.profile||{};
        room.set(show,result.trophy||result.logo);
        await room.usePack(studio.pack,{...show,format:result.format},result.logos||(result.logo?[result.logo]:[]),result.logo_layout);
        if(token===selection)reset();
      }catch(error){if(token===selection&&details.isConnected)reset();}
    }
    details.addEventListener('toggle',loadStudio);
    competition.addEventListener('change',loadStudio);
    phase.addEventListener('change',loadStudio);
    controls.append(labeled('Sequenz',clip),labeled('Enthüllung',reveal),labeled('Verein suchen',name),labeled('Clubwappen wählen',clubs),labeled('Wiederholen',repeat),play);
    details.append(controls,scene);
    box.append(details);
  }
  function pane(title, kind){
    const node=element('section','fmtv-pane fmtv-'+kind);
    const heading=element('h4','',title);
    const list=element('div','fmtv-pane-list');
    list.tabIndex=0;
    list.setAttribute('aria-label',title);
    node.append(heading,list);
    return {node,heading,list};
  }
  function fillList(list,fragment){
    const scroll=list.scrollTop;
    list.replaceChildren(fragment);
    list.scrollTop=scroll;
  }
  function drawParticipants(pane,participants,drawn,current,expected,number,root){
    const fragment=document.createDocumentFragment(),groups=new Map();
    for(const club of participants){
      const pot=Number(club.pot)||0;
      if(!groups.has(pot))groups.set(pot,[]);
      groups.get(pot).push(club);
    }
    pane.heading.textContent='Teilnehmer ('+number(expected)+')';
    if(!groups.size)fragment.append(element('p','fmtv-pane-empty','Teilnehmer folgen vor der Ziehung.'));
    for(const [pot,clubs] of [...groups].sort(([a],[b])=>a-b)){
      const label=element('h5','fmtv-pot-title',pot?'Lostopf '+pot:'Lostopf');
      label.append(element('small','',number(clubs.filter(c=>drawn.has(Number(c.id))).length)+' / '+number(clubs.length)));
      fragment.append(label);
      for(const club of clubs){
        const id=Number(club.id),active=current===id,done=drawn.has(id);
        const row=element('div','fmtv-pot-club'+(done?' is-drawn':'')+(active?' is-current':''));
        row.append(team(club,root),element('span','fmtv-pot-icon',active?'▸':done?'✓':'•'));
        row.lastChild.setAttribute('aria-label',active?'Gerade gezogen':done?'Ausgelost':'Im Lostopf');
        if(active)row.setAttribute('aria-current','true');
        fragment.append(row);
      }
    }
    fillList(pane.list,fragment);
  }
  function opponents(payload,root){
    const columns=element('div','fmtv-opponents');
    for(const [key,label] of [['home','Heim'],['away','Auswärts']]){
      const block=element('section');
      block.append(element('h4','',label));
      for(const club of [...payload[key]].sort((a,b)=>Number(a.pot)-Number(b.pot))){
        const line=element('div','fmtv-opponent');
        if(club.pot)line.append(element('small','','Topf '+club.pot));
        line.append(team(club,root));
        block.append(line);
      }
      columns.append(block);
    }
    return columns;
  }
  function renderResults(pane,results,total,league,root,partial){
    for(let i=pane.list.children.length;i<total;i++){
      const row=element('article','fmtv-duel');
      row.append(element('small','',(league?'Verein ':'Duell ')+(i+1)),element('p','','Noch offen'));
      pane.list.append(row);
    }
    while(pane.list.children.length>total)pane.list.lastChild.remove();
    [...pane.list.children].forEach((row,i)=>{
      const event=results[i]||(i===results.length?partial:null);
      row.classList.toggle('is-in-progress',Boolean(event&&event===partial));
      const key=event?String(event.seq):'';
      if(row.dataset.event===key)return;
      row.dataset.event=key;
      const label=element('small','',(league?'Verein ':'Duell ')+(i+1));
      if(!event){row.replaceChildren(label,element('p','','Noch offen'));return;}
      if(league){
        const details=element('details','fmtv-duel-details');
        const summary=element('summary');
        summary.append(team(event.payload.club,root));
        details.append(summary,opponents(event.payload,root));
        row.replaceChildren(label,details);
        return;
      }
      row.replaceChildren(label);
      for(const [side,name] of [['home','Heim'],['away','Auswärts']]){
        const line=element('div','fmtv-duel-team');
        line.append(team(event.payload[side],root),element('small','',name));
        row.append(line);
      }
    });
  }
  function ceremonyPhoto(root,data){
    const files=[['player',data.picture],['club',data.crest]];
    const selected=files.find(([,file])=>typeof file==='string'&&file&&!/[\\/]/.test(file));
    if(!selected)return null;
    const [folder,file]=selected;
    const img=element('img','fmtv-ceremony-photo');
    img.src=root+'/uploads/'+folder+'/'+encodeURIComponent(file);
    img.alt='';
    img.addEventListener('error',()=>{
      if(folder==='player'&&typeof data.crest==='string'&&data.crest&&!/[\\/]/.test(data.crest)){
        img.addEventListener('error',()=>img.remove(),{once:true});
        img.src=root+'/uploads/club/'+encodeURIComponent(data.crest);
      }else img.remove();
    },{once:true});
    return img;
  }

  function galaTrophy(root,award){
    const code=award.code||'';
    const named=/^[a-z0-9_]+$/.test(code);
    const paths=[award.artwork,named?'media/fmtv/awards/trophies/'+code+'.webp':'',named?'img/hof_awards/'+code+'.webp':''].filter(Boolean);
    if(!paths.length)return null;
    return artworkImage('fmtv-gala-trophy',paths,root,image=>image.remove());
  }

  function galaPerson(root,person,cls){
    const figure=element('span',cls);
    const portrait=ceremonyPhoto(root,person);
    figure.append(element('span','fmtv-gala-initials',person.name?.trim().split(/\s+/).slice(0,2).map(s=>s[0]).join('')||''));
    if(portrait)figure.append(portrait);
    return figure;
  }

  function galaPager(label,previous,next){
    const bar=element('nav','fmtv-gala-pager');
    bar.setAttribute('aria-label',label);
    const prev=button('‹',previous);
    prev.setAttribute('aria-label',label+' zurück');
    const status=element('span');
    const following=button('›',next);
    following.setAttribute('aria-label',label+' weiter');
    bar.append(prev,status,following);
    return {bar,update(page,total){
      bar.hidden=total<2;
      status.textContent=(page+1)+' / '+total;
      prev.disabled=page===0;
      following.disabled=page>=total-1;
    }};
  }

  function paginateGalaPane(pane,label,capacity){
    let items=[],index=0,perPage=1;
    const pager=galaPager(label,()=>render(index-1),()=>render(index+1));
    pane.list.removeAttribute('tabindex');
    pane.node.append(pager.bar);
    function render(page){
      const total=Math.max(1,Math.ceil(items.length/perPage));
      index=Math.max(0,Math.min(total-1,page));
      pane.list.replaceChildren(...items.slice(index*perPage,(index+1)*perPage));
      pager.update(index,total);
    }
    const observer=new ResizeObserver(([entry])=>{
      if(!pane.node.isConnected){observer.disconnect();return;}
      if(!entry.contentRect.height)return;
      const available=capacity(entry.contentRect.height);
      if(available!==perPage){
        const first=index*perPage;
        perPage=available;
        render(Math.floor(first/perPage));
      }
    });
    observer.observe(pane.list);
    render(0);
    return (nextItems,focus)=>{
      items=nextItems;
      render(focus>=0?Math.floor(focus/perPage):index);
    };
  }

  function galaDirection(scene,graphics,root,leagueBrand){
    const lighting=element('div','fmtv-gala-lighting');
    lighting.setAttribute('aria-hidden','true');
    const trophy=element('div','fmtv-gala-display');
    trophy.setAttribute('aria-hidden','true');
    graphics.append(lighting,trophy);
    const motion=window.matchMedia('(prefers-reduced-motion: reduce)');
    let layer, outgoing, transitions=[], started=0, position=0, previous=0;
    let awardKey='', trophyPose=[70,48,1], origin=trophyPose, destination=trophyPose, trophyAt=0;
    let sceneKind='', scoreFlash=-Infinity;
    const clamp=value=>Math.max(0,Math.min(1,value));

    function animate(node,frames,duration,delay=0){
      const effect=node.animate(frames,{duration,delay,fill:'both',easing:'cubic-bezier(.22,.67,.28,1)'});
      effect.pause();
      transitions.push(effect);
    }

    function tick(time){
      previous=position;
      position=time;
      const active=!motion.matches;
      const elapsed=Math.max(0,time-started)*1000;
      for(const effect of transitions)effect.currentTime=elapsed;
      if(elapsed>=1250&&outgoing){outgoing.remove();outgoing=null;}
      const mix=active?smoothStep(clamp((time-trophyAt)/1.05)):1;
      trophyPose=destination.map((value,i)=>origin[i]+(value-origin[i])*mix);
      trophy.style.setProperty('--gala-trophy-x',trophyPose[0]+'%');
      trophy.style.setProperty('--gala-trophy-y',trophyPose[1]+'%');
      trophy.style.setProperty('--gala-trophy-scale',trophyPose[2]);
      if(!active)return;
      const light=Math.sin(time*.67);
      const flash=time>=scoreFlash?Math.max(0,1-(time-scoreFlash)/.95)**2:0;
      scene.style.setProperty('--gala-camera',1.035+Math.sin(time*.21)*.027);
      lighting.style.setProperty('--gala-light-angle',light*17+'deg');
      lighting.style.setProperty('--gala-sweep-x',Math.sin(time*.44)*22+'%');
      lighting.style.setProperty('--gala-shimmer',.58+light*.18);
      lighting.style.setProperty('--gala-flash',Math.min(1,flash));
    }

    function render(event,title,elapsed,revealed,page,changePage,running){
      const award=event?.payload||{};
      const kind=event?.kind||'intro';
      const key=award.code||award.artwork||'';
      const impact=kind==='award'&&revealed&&award.winner;
      const moving=!motion.matches&&running;
      const continuous=moving&&Boolean(layer)&&Math.abs(position-previous)<.5;
      if(key!==awardKey){
        awardKey=key;
        const art=galaTrophy(root,award);
        trophy.replaceChildren(...(art?[art]:[]));
      }
      trophy.hidden=!trophy.firstChild||kind==='finish'||Boolean(award.lineup?.length);
      const nextPose=kind==='trophy'?[70,48,1]:impact||kind==='analysis'?[74,44,.81]:[85,48,.65];
      if(nextPose.some((value,i)=>value!==destination[i])){
        origin=continuous?trophyPose:nextPose;
        destination=nextPose;
        trophyAt=position;
      }
      if(kind==='carpet'&&continuous&&sceneKind==='intro'){
        sceneKind=kind;
        return;
      }
      if(kind==='award'&&!revealed&&continuous&&sceneKind==='finalists'&&key===layer.dataset.award){
        return;
      }

      if(outgoing)outgoing.remove();
      for(const effect of transitions)effect.cancel();
      transitions=[];
      outgoing=continuous?layer:null;
      if(outgoing){
        outgoing.inert=true;
        outgoing.setAttribute('aria-hidden','true');
        outgoing.classList.add('is-outgoing');
        if(impact){
          const finalists=outgoing.querySelectorAll('.fmtv-gala-entry');
          for(const card of finalists){
            const selected=card.querySelector('.fmtv-gala-entry-name strong')?.textContent===award.winner;
            card.classList.toggle('is-chosen',selected);
            animate(card,[{opacity:1,transform:'scale(1)'},{opacity:selected ? .9 : 0,transform:selected?'scale(1.13)':'scale(.92)'}],460);
          }
        }
        animate(outgoing,[{opacity:1},{opacity:0}],impact?880:560);
      }else if(layer)layer.remove();

      layer=element('div','fmtv-gala-layer');
      layer.dataset.award=key;
      layer.dataset.scene=kind;
      sceneKind=kind;
      drawGala(layer,root,event,title,elapsed,revealed,page,changePage);
      if(leagueBrand?.logos?.length&&(['intro','carpet'].includes(kind)||(kind==='trophy'&&award.code==='liga_meister'))){
        const heading=layer.querySelector('.fmtv-gala-title');
        if(heading)heading.prepend(artworkImage('fmtv-gala-emblem',leagueBrand.logos,root,image=>image.remove()));
      }
      graphics.append(layer);
      started=position;
      if(impact)scoreFlash=moving?position:-Infinity;
      else if(!continuous)scoreFlash=-Infinity;
      if(moving){
        animate(layer,[{opacity:continuous?0:.18},{opacity:1}],impact?760:520,impact&&continuous?110:0);
        const title=layer.querySelector('.fmtv-gala-winner-title,.fmtv-gala-title,.fmtv-gala-board-head');
        const photo=layer.querySelector('.fmtv-gala-winner-portrait');
        if(title)animate(title,[{opacity:0,transform:'translateY(12px)'},{opacity:1,transform:'translateY(0)'}],680,impact?370:90);
        if(photo)animate(photo,[{opacity:0,transform:'scale(.88)'},{opacity:1,transform:'scale(1)'}],800,impact?130:20);
        for(const [index,card] of [...layer.querySelectorAll('.fmtv-gala-entry')].entries()){
          animate(card,[{opacity:0,transform:'translateY(12px)'},{opacity:1,transform:'translateY(0)'}],480,125+index*105);
        }
      }
      tick(position);
    }
    return {tick,render};
  }

  function drawGala(host,root,event,title,seconds,progress,overridePage,changePage){
    const kind=event?.kind||'intro';
    const award=event?.payload||{};
    const label=award.title||title.replace(/^RMD\s*[–-]\s*/,'').replace(/^RMD\s+/,'');
    if(['intro','carpet','finish','trophy'].includes(kind)){
      const panel=element('div','fmtv-gala-title');
      panel.append(element('p','',kind==='trophy'?title:'Royal Matchday'),
        element('h3','',label));
      if(kind==='finish')panel.append(element('span','fmtv-gala-signoff','Gala-Abschluss'));
      host.append(panel);
      return;
    }
    if(['nominees','candidates','finalists','ranking','jury'].includes(kind)){
      const ranking=kind==='ranking'||kind==='jury';
      const entries=(ranking?award.ranking:award.nominees)||[];
      const featured=kind==='finalists'||kind==='candidates';
      const size=featured?3:4;
      const total=Math.max(1,Math.ceil(entries.length/size));
      const page=Math.min(total-1,Math.max(0,overridePage??Math.floor(seconds/4)));
      const panel=element('section','fmtv-gala-board'+(featured?' is-featured':''));
      const head=element('header','fmtv-gala-board-head');
      const titles=element('div');
      titles.append(element('p','',{nominees:'Nominierungen',candidates:'Auf der Bühne',finalists:'Finalrunde',ranking:'Rangliste',jury:'Jurywertung'}[kind]),element('h3','',label));
      head.append(titles);
      panel.append(head);
      const list=element('ol','fmtv-gala-board-grid');
      list.start=page*size+1;
      for(const [index,candidate] of entries.slice(page*size,(page+1)*size).entries()){
        const item=element('li','fmtv-gala-entry');
        const text=element('span','fmtv-gala-entry-name');
        text.append(element('strong','',candidate.name),element('small','',candidate.club||''));
        if(ranking)item.append(element('b','fmtv-gala-place',String(page*size+index+1)));
        item.append(galaPerson(root,candidate,'fmtv-gala-headshot'),text);
        if(candidate.points!=null&&ranking)item.append(element('strong','fmtv-gala-points',candidate.points+' Pkt.'));
        if(kind==='jury'&&candidate.places?.length)item.append(element('small','fmtv-gala-votes',candidate.places.slice(0,3).join(' / ')));
        list.append(item);
      }
      if(!entries.length)panel.append(element('p','','Keine Nominierungen verfügbar'));
      else panel.append(list);
      const pager=galaPager(ranking?'Rangliste':'Nominierungen',()=>changePage(page-1),()=>changePage(page+1));
      pager.update(page,total);
      if(kind==='jury'&&entries.some(candidate=>candidate.places?.length))panel.append(element('small','fmtv-gala-jury-caption','Erst-, Zweit- und Drittstimmen'));
      panel.append(pager.bar);
      host.append(panel);
      return;
    }
    if(kind==='reactions'){
      const panel=element('div','fmtv-gala-title');
      panel.append(element('h3','',label),element('p','',award.text));
      host.append(panel);
      return;
    }
    if(award.lineup?.length){
      const panel=element('section','fmtv-gala-lineup');
      const heading=element('header');
      heading.append(element('h3','',label));
      if(award.formation)heading.append(element('small','',award.formation));
      const pitch=element('div','fmtv-gala-pitch');
      for(const line of award.lineup){
        const row=element('div','fmtv-lineup-row');
        for(const slot of line){
          const data=slot.player||{name:'Unbesetzt'};
          const player=element('div','fmtv-lineup-slot');
          const picture=galaPerson(root,data,'fmtv-gala-headshot');
          if(data.crest&&data.picture){
            const crest=ceremonyPhoto(root,{crest:data.crest});
            if(crest){crest.classList.add('fmtv-lineup-crest');picture.append(crest);}
          }
          player.append(element('small','',slot.position),picture,element('strong','',data.name));
          if(data.minutes!=null)player.append(element('small','fmtv-lineup-minutes',data.minutes+' Min.'));
          row.append(player);
        }
        pitch.append(row);
      }
      panel.append(heading,pitch);
      if(award.bench?.length){
        const bench=element('details','fmtv-gala-bench');
        const list=element('ul');
        for(const player of award.bench){
          list.append(element('li','',player.position+' · '+player.name));
        }
        bench.append(element('summary','','Ersatzbank · '+award.bench.length),list);
        panel.append(bench);
      }
      host.append(panel);
      return;
    }
    if(!award.winner||!progress){
      const panel=element('div','fmtv-gala-title');
      panel.append(element('h3','',label),element('p','',award.winner?'Die Entscheidung fällt …':award.empty_reason||'Kein Ergebnis verfügbar'));
      host.append(panel);
      return;
    }
    const panel=element('section','fmtv-gala-winner');
    const winner={...(award.profile||{}),name:award.winner};
    const portrait=galaPerson(root,winner,'fmtv-gala-winner-portrait');
    const headline=element('div','fmtv-gala-winner-title');
    headline.append(element('p','',award.code==='liga_meister'?(award.championship_label||'Meister · Abschlusstabelle')
        :kind==='analysis'?'Gewinneranalyse':award.award_studio?'Testgewinner':'Ausgezeichnet'),
      element('h3','fmtv-award-winner-name',award.winner),element('span','',award.title));
    if(winner.club&&winner.club!==winner.name){
      const club=element('span','fmtv-gala-winner-club',winner.club);
      const crest=ceremonyPhoto(root,{crest:winner.crest});
      if(crest)club.prepend(crest);
      headline.append(club);
    }
    const stats=element('div','fmtv-gala-winner-stats');
    for(const [value,name] of [[award.points,'Punkte'],[winner.goals,'Tore'],[winner.assists,'Vorlagen'],[winner.minutes,'Minuten']]){
      if(value!=null)stats.append(element('span','',value+' '+name));
    }
    if(award.method&&award.method!=='sport'){
      const percent=new Intl.NumberFormat('de-DE',{maximumFractionDigits:1,style:'percent'});
      if(award.method==='community')stats.append(element('span','','Community · '+percent.format(award.manager_share/100)));
      else stats.append(element('span','','Gesamt '+percent.format(award.total/100)),element('span','','Manager '+percent.format(award.manager_share/100)),element('span','','Jury '+percent.format(award.jury_share/100)));
    }
    if(winner.stat)stats.append(element('span','',winner.stat));
    if(stats.childElementCount)headline.append(stats);
    panel.append(portrait,headline);
    host.append(panel);
  }

  function drawScene(host,root,last,profile,clip,composed,paperReveal){
    host.replaceChildren();
    host.dataset.shot=last?.kind||'intro';
    if(clip==='open'&&!composed){
      const paper=element('div','fmtv-paper-back');
      paper.setAttribute('aria-hidden','true');
      host.append(paper);
    }else if(last?.kind==='team'){
      const panel=element('div','fmtv-league-reveal');
      panel.append(team(last.payload.club,root),opponents(last.payload,root));
      host.append(panel);
    }else if(last?.kind==='club'&&!paperReveal){
      const slip=element('div','fmtv-slip');
      if(profile?.version===2)slip.dataset.reveal=profile.reveal;
      const capsule=element('div','fmtv-capsule');
      capsule.setAttribute('aria-hidden','true');
      if(!profile||profile.reveal==='combined'||profile.reveal==='ball')slip.append(capsule);
      slip.append(team(last.payload.club,root));
      host.append(slip);
    }else if(last?.kind==='pair'&&profile?.version===2&&!composed){
      const versus=element('div','fmtv-televised-pair');
      versus.append(team(last.payload.home,root),element('b','','VS'),team(last.payload.away,root));
      host.append(versus);
    }
  }
  async function watch(host,id,api,root,initialSpeed,back,chapter){
    let base=await api('fmtv-state',{id});
    if(!host.isConnected)return;
    if(base.show.format==='world-review'){
      const summary=base.events.find(event=>event.kind==='world_summary')?.payload;
      if(!summary)throw new Error('Der Saisonrückblick ist nicht verfügbar.');
      const panel=element('section','fmtv-program');
      panel.append(button('‹ Programm',back),element('h2','',title(base.show)));
      const stats=element('dl','fmtv-world-review-stats');
      const number=new Intl.NumberFormat('de-DE');
      for(const [label,key] of [['Pflichtspiele','matches'],['Vereine','clubs'],['Transfers','transfers'],['Archivierte Ligawertungen','rated_leagues']]){
        const metric=element('div');
        metric.append(element('dt','',label),element('dd','',number.format(summary[key])));
        stats.append(metric);
      }
      const history=element('a','fmtv-primary','Zur Saisonchronik');
      history.href=root+'/?'+new URLSearchParams({page:'today-in-ftg',section:'history',cycle:summary.cycle_id});
      panel.append(stats,history);
      if(Number(summary.article_id)>0){
        const article=element('a','fmtv-primary','Zum Medienbericht');
        article.href=root+'/?'+new URLSearchParams({page:'media-center',section:'articles',article:summary.article_id});
        panel.append(document.createTextNode(' '),article);
      }
      host.replaceChildren(panel);
      return;
    }
    let timeline=base.events;
    const studioTrophies=base.award_studio?timeline.filter(event=>event.kind==='award').map(event=>event.payload):[];
    let lastFrame='';
    let initialized=performance.now();
    const firstServerTime=Number(base.now);
    let position=base.show.status==='finished'&&!Number(base.show.replay)&&base.show.mode!=='private'
      ?Number(base.show.ends_at)-Number(base.show.airing_at):0;
    if (chapter && base.show.status==='finished' && Number(base.show.replay)) {
      const match=timeline.find(event=>event.kind==='award' && event.payload?.code===chapter);
      if (match) position=Number(match.offset_s)||0;
    }
    let clipEnd=null;
    let playing=base.show.status==='finished'&&(Number(base.show.replay)||base.show.mode==='private');
    let liveSession=base.show.status!=='finished';
    let speed=initialSpeed;
    const soundtrack=window.FmtvMedia.audio();
    const soundChoice={voice:false,music:false,effects:false};
    let currentNarration='';
    let lastTick=performance.now();
    const number=new Intl.NumberFormat('de-DE').format;
    const league=base.show.format==='league';
    const gala=['awards','ceremony'].includes(base.show.format);
    const golden=base.show.format==='ceremony'&&base.show.competition.includes('Golden Night');
    host.classList.toggle('fmtv-golden-night',golden);
    host.classList.toggle('fmtv-ceremony',gala);
    host.classList.toggle('fmtv-award-watch',gala);
    const header=element('header','fmtv-draw-header');
    const backButton=button('‹',back,'fmtv-back');
    backButton.setAttribute('aria-label','Zurück');
    const brand=element('span','fmtv-brand','fm');
    brand.append(element('em','','TV'));
    const logo=element('span','fmtv-comp-logo');
    const cupIcon=element('span','','🏆');
    cupIcon.setAttribute('aria-hidden','true');
    let studioLogos=base.logos||(base.logo?[base.logo]:[]);
    if(studioLogos.length)logo.append(artworkImage('',studioLogos,root,image=>image.replaceWith(cupIcon)));
    else logo.append(cupIcon);
    const name=element('div','fmtv-draw-name');
    name.append(element('h3','',base.show.competition),element('p','',base.show.round_name));
    const stateBadge=badge(base.show);
    const full=button('TV-Vollbild',toggleView,'fmtv-full');
    full.setAttribute('aria-pressed','false');
    header.append(backButton,brand);
    const leagueBrand=base.league_brand;
    if(gala&&leagueBrand?.logos?.length){
      const badge=artworkImage('fmtv-gala-league-logo',leagueBrand.logos,root,image=>image.remove());
      badge.alt=leagueBrand.name;
      header.append(badge);
    }else if(!gala)header.append(logo);
    header.append(name,stateBadge,full);

    const workspace=element('div','fmtv-workspace');
    workspace.dataset.panel=gala&&!base.award_studio?'results':'participants';
    const stage=element('section','fmtv-stage');
    stage.setAttribute('aria-label',gala?base.show.competition:'Live-Auslosungsstudio');
    const scene=element('div','fmtv-scene');
    const graphics=element('div','fmtv-graphics');
    scene.append(graphics);
    const film=window.FmtvMedia.player(scene,root,{ceremony:gala});
    const production=gala&&window.FmtvCeremony;
    const mobileDetails=production?element('details','cer-mobile-details'):null;
    const direction=production?production.create(scene,graphics,root,{
      golden,leagueBrand,studio:Boolean(base.award_studio),season:base.show.season_name||(base.award_studio?'':base.show.round_name.split(' · ')[0]),accent:leagueBrand?.accent
    }):gala?galaDirection(scene,graphics,root,leagueBrand):null;
    const room=studioRoom(scene,root,graphics);
    room.set(base.show,base.trophy||base.logo);
    let studioId=gala?null:base.media?.pack;
    if(studioId){
      const loading=element('p','fmtv-status','Studio wird geladen …');
      loading.setAttribute('role','status');
      host.append(loading);
      await room.usePack(studioId,{...base.show,reveal:base.media?.reveal},studioLogos,base.logo_layout);
      loading.remove();
    }
    if(!host.isConnected)return;
    lastTick=performance.now();
    const sceneCue=element('p','fmtv-status');
    sceneCue.setAttribute('aria-live','polite');
    const match=element('div','fmtv-match');
    match.hidden=true;
    if(base.award_studio){
      const onAir=element('div','fmtv-stage-ribbon');
      onAir.append(element('strong','','fmTV'),element('span','',base.show.competition));
      stage.append(onAir);
    }
    stage.append(scene,sceneCue,match);
    const participants=pane(base.award_studio?'Programm':'Teilnehmer','participants');
    const awardProgramme=base.award_studio?timeline.filter(event=>['intro','category','finish'].includes(event.kind)):[];
    const programme=element('div','cer-program-status');
    const onNow=element('span'), onNext=element('span');
    const runningOrder=element('details','cer-award-programme');
    const chapters=element('ol');
    runningOrder.append(element('summary','','Programmübersicht'),chapters);
    let chapterListKey='';
    if(production)programme.append(onNow,onNext);
    if(production&&!base.award_studio)programme.append(runningOrder);
    const awardChapters=awardProgramme.map(event=>{
      const control=button('',()=>seekAwardScene(event.seq),'fmtv-award-chapter');
      control.append(element('small','',clock(event.offset_s)),element('span','',event.payload.title||event.scene));
      return control;
    });
    if(base.award_studio){
      participants.list.classList.add('fmtv-gala-programme');
      participants.list.append(...awardChapters);
    }
    const latestDraw=element('div','fmtv-latest-draw');
    latestDraw.hidden=true;
    participants.node.insertBefore(latestDraw,participants.list);
    const remaining=element('p','fmtv-remaining');
    if(!gala)participants.node.append(remaining);
    const resultsPane=pane(gala?'Enthüllte Awards':league?'Gegner pro Verein':'Begegnungen','draw-results');
    const renderAwardResults=gala?paginateGalaPane(resultsPane,'Enthüllte Awards',height=>height>=390?4:height>=205?2:1):null;
    const mobileTabs=element('div','fmtv-panel-tabs');
    function selectPanel(key){
      workspace.dataset.panel=key;
      for(const item of mobileTabs.children)item.setAttribute('aria-pressed',String(item.dataset.panel===key));
    }
    const programTabs=base.award_studio?[['participants','Programm'],['results','Ergebnisse']]:
      gala?[['results','Enthüllte Awards']]:[['participants','Teilnehmer'],['results',league?'Gegner':'Begegnungen']];
    for(const [key,label] of programTabs){
      const tab=button(label,()=>selectPanel(key));
      tab.dataset.panel=key;
      tab.setAttribute('aria-pressed',String(key===workspace.dataset.panel));
      mobileTabs.append(tab);
    }
    if(!gala||base.award_studio)workspace.append(participants.node);
    workspace.append(stage,mobileTabs,resultsPane.node);
    workspace.classList.toggle('fmtv-award-gala',gala&&!base.award_studio);
    const footer=element('div','fmtv-footer');
    const controls=element('div','fmtv-controls fmtv-replay-controls');
    const showControl=element('div','fmtv-controls fmtv-show-controls');
    const soundStatus=element('p','fmtv-sound-status');
    soundStatus.role='status';
    soundStatus.hidden=true;
    const soundErrors=new Map();
    function setSoundError(key,message){
      if(message)soundErrors.set(key,message);
      else soundErrors.delete(key);
      soundStatus.textContent=[...new Set(soundErrors.values())].join(' ');
      soundStatus.hidden=!soundStatus.textContent;
    }
    const cue=element('span','fmtv-time');
    const viewers=element('span','fmtv-viewers');
    const count=element('span','fmtv-count');
    const progress=element('progress','fmtv-progress');
    progress.setAttribute('aria-label','Fortschritt der Auslosung');
    const progressRow=element('div','fmtv-progress-row');
    progressRow.append(count,progress,cue,viewers);
    const message=element('p','fmtv-error');
    message.role='alert';
    message.hidden=true;
    function showMessage(text){message.textContent=text;message.hidden=!text;}
    function setTv(active){
      host.classList.toggle('is-tv',active);
      full.textContent=active?'Studioansicht':'TV-Vollbild';
      full.setAttribute('aria-pressed',String(active));
    }
    function toggleView(){
      if(production){
        runningOrder.open=false;
        if(studioTools)studioTools.open=false;
        if(document.fullscreenElement===host){document.exitFullscreen().catch(()=>{});return;}
        if(host.classList.contains('cer-faux-full')){host.classList.remove('cer-faux-full');setTv(false);return;}
        host.classList.remove('cer-cinema');
        setTv(true);
        const fallback=()=>host.classList.add('cer-faux-full');
        if(!host.requestFullscreen){fallback();return;}
        host.requestFullscreen().then(()=>{
          if(matchMedia('(pointer:coarse)').matches)screen.orientation?.lock?.('landscape')?.catch(()=>{});
          host.addEventListener('fullscreenchange',()=>{
            if(document.fullscreenElement!==host){screen.orientation?.unlock?.();setTv(false);}
          },{once:true});
        }).catch(fallback);
        return;
      }
      if(host.classList.contains('is-tv')){
        setTv(false);
        if(document.fullscreenElement===host)document.exitFullscreen().catch(()=>{});
        return;
      }
      setTv(true);
      if(host.requestFullscreen)host.requestFullscreen().then(()=>{
        host.addEventListener('fullscreenchange',()=>{
          if(document.fullscreenElement!==host)setTv(false);
        },{once:true});
      }).catch(()=>{});
    }
    const scrub=element('input');
    scrub.type='range';
    scrub.min=0;
    scrub.step=.1;
    scrub.setAttribute('aria-label','Position der Wiedergabe');
    const toggle=button('Pause',()=>{liveSession=false;playing=!playing;if(!playing)soundtrack.silence();toggle.textContent=playing?'Pause':'Fortsetzen';update();});
    const restart=button('Von vorn',()=>{clipEnd=null;position=0;liveSession=false;playing=true;toggle.textContent='Pause';update();});
    const final=button('Alle Ergebnisse',()=>{clipEnd=null;position=duration();playing=false;toggle.textContent='Fortsetzen';update();});
    const jump=button('Zum eigenen Verein',()=>{
      const event=timeline.find(e=>e.kind==='team'&&Number(e.payload.club.id)===Number(base.club)
        ||e.kind==='pair'&&[e.payload.home.id,e.payload.away.id].map(Number).includes(Number(base.club)));
      if(event){position=Number(event.offset_s);update();}
    });
    const speedSelect=choice(base.award_studio?[[1,'1×'],[2,'2×'],[5,'5×'],[10,'10×']]:[[.5,'0,5×'],[1,'1×'],[1.5,'1,5×'],[2,'2×'],[4,'4×']],speed);
    speedSelect.setAttribute('aria-label','Wiedergabegeschwindigkeit');
    speedSelect.addEventListener('change',()=>speed=Number(speedSelect.value));
    scrub.addEventListener('input',()=>{clipEnd=null;position=Number(scrub.value);update();});
    controls.append(toggle,restart,scrub);
    if(!production||base.award_studio)controls.append(speedSelect,jump,final);
    const viewerControls=element('div','cer-view-controls');
    let mute;
    const music=production&&base.sound?window.FmtvMedia.ceremonyMusic(root,golden,()=>{
      soundChoice.music=false;
      soundChoice.effects=false;
      paintMusicButton();
      setSoundError('music','Musik konnte nicht geladen oder gestartet werden.');
    }):null;
    const applause=music?window.FmtvMedia.ceremonyApplause(root,()=>{
      setSoundError('applause','Der Applaus konnte nicht geladen oder gestartet werden.');
    }):null;
    function paintMusicButton(){
      if(!mute)return;
      mute.textContent=soundChoice.music?'Musik stummschalten':'Musik einschalten';
      mute.setAttribute('aria-pressed',String(soundChoice.music));
    }
    if(production){
      const cinema=button('Kinomodus',()=>{
        const enabled=host.classList.toggle('cer-cinema');
        if(enabled){runningOrder.open=false;if(studioTools)studioTools.open=false;}
        cinema.setAttribute('aria-pressed',String(enabled));
      });
      cinema.setAttribute('aria-pressed','false');
      const volume=element('input');
      volume.type='range';volume.min=0;volume.max=100;volume.value=65;
      volume.setAttribute('aria-label','Lautstärke');
      const adjustVolume=()=>{
        const level=Number(volume.value)/100;
        soundtrack.volume(level);
        music?.volume(level);
        applause?.volume(level);
      };
      adjustVolume();
      volume.addEventListener('input',adjustVolume);
      mute=button('Musik einschalten',()=>{
        soundChoice.music=!soundChoice.music;
        soundChoice.effects=soundChoice.music;
        setSoundError('music','');
        setSoundError('applause','');
        if(soundChoice.music){soundtrack.unlock();applause?.prepare();}
        else soundtrack.silence();
        paintMusicButton();
        update();
      });
      paintMusicButton();
      mute.hidden=!base.sound;
      volume.hidden=!base.sound;
      const quality=choice([['auto','Automatisch'],['low','Datensparend']],'auto');
      quality.setAttribute('aria-label','Bildqualität');
      quality.addEventListener('change',()=>direction.quality(quality.value));
      if(navigator.connection?.saveData){quality.value='low';direction.quality('low');}
      viewerControls.append(cinema,mute,volume,quality);
      if(base.award_studio){
        const motion=button('Animationen pausieren',()=>{
          const paused=motion.getAttribute('aria-pressed')!=='true';
          motion.setAttribute('aria-pressed',String(paused));
          motion.textContent=paused?'Animationen fortsetzen':'Animationen pausieren';
          direction.motionPaused(paused);
          update();
        });
        const mobilePreview=button('Handy-Vorschau',()=>{
          const enabled=host.classList.toggle('cer-preview-mobile');
          mobilePreview.setAttribute('aria-pressed',String(enabled));
        });
        mobilePreview.setAttribute('aria-pressed','false');
        viewerControls.append(motion,mobilePreview);
      }
    }
    function seekAwardScene(index,single=false){
        index=Math.max(0,Math.min(timeline.length-1,Number(index)));
        position=Number(timeline[index].offset_s);
        clipEnd=single?Number(timeline[index+1]?.offset_s??duration()):null;
        lastFrame='';
        lastTick=performance.now();
        playing=true;
        toggle.textContent='Pause';
        update();
    }
    let scenePicker;
    if(base.award_studio){
      scenePicker=choice(timeline.map(event=>[event.seq,(event.payload.title?event.payload.title+' · ':'')+event.scene]),0);
      scenePicker.setAttribute('aria-label','Direkt zur Szene');
      scenePicker.addEventListener('change',()=>seekAwardScene(scenePicker.value));
      showControl.append(labeled('Szenenauswahl',scenePicker),
        button('Szene wiederholen',()=>seekAwardScene(scenePicker.value,true)),
        button('Szene überspringen',()=>seekAwardScene(Number(scenePicker.value)+1)));
    }
    for(const [key,label,available] of [
      ['voice','Moderation',gala?base.sound:base.media?.voice],['music','Musik',gala?base.sound:base.media?.music],
      ['effects','Effekte',base.sound&&base.media?.effects!==false]
    ]){
      if(!available||(production&&(!base.award_studio||key!=='voice')))continue;
      const soundState=element('span','fmtv-sound-state','aus');
      soundState.setAttribute('aria-hidden','true');
      let change=0;
      const soundButton=button(label,async()=>{
        const request=++change;
        const enabled=!soundChoice[key];
        soundChoice[key]=enabled;
        soundButton.setAttribute('aria-pressed',String(enabled));
        soundState.textContent=enabled?'an':'aus';
        setSoundError(key,'');
        if(!enabled){soundtrack.stop(key);return;}
        let started=false;
        try{started=await soundtrack.sample(key,currentNarration,liveSession?1:speed);}catch{}
        if(started||request!==change||!soundButton.isConnected)return;
        soundtrack.stop(key);
        soundChoice[key]=false;
        soundButton.setAttribute('aria-pressed','false');
        soundState.textContent='aus';
        setSoundError(key,key==='voice'?'Die Moderation braucht eine lokale deutsche Stimme im Browser.':
          'Der Browser konnte die Tonausgabe nicht starten.');
      });
      soundButton.setAttribute('aria-pressed','false');
      soundButton.setAttribute('aria-label',label);
      soundButton.append(soundState);
      showControl.append(soundButton);
    }
    let simulateOffline=false;
    if(base.can_cancel&&base.show.mode==='public'&&base.show.status!=='finished'){
      const simulation=button('Verbindung trennen',()=>{
        simulateOffline=!simulateOffline;
        simulation.textContent=simulateOffline?'Verbindung wiederherstellen':'Verbindung trennen';
        showMessage(simulateOffline?'Verbindungstest läuft. Die Sendung läuft für andere Zuschauer weiter.':'');
        if(!simulateOffline)nextPoll=0;
      });
      showControl.append(simulation);
    }
    if(base.can_cancel)showControl.append(button('Testsendung beenden',async()=>{
      try{await api('fmtv-test-cancel',{id},true);back();}
      catch(error){showMessage(error.message);}
    }));
    let reminder;
    if((base.show.mode==='official'||base.show.format==='ceremony')&&base.show.status==='scheduled'){
      reminder=choice([[0,'Keine Erinnerung'],[5,'5 Minuten vorher'],[15,'15 Minuten vorher']],base.reminder);
      reminder.setAttribute('aria-label','Erinnerung');
      reminder.addEventListener('change',async()=>{
        try{await api('fmtv-reminder',{id,minutes:reminder.value},true);}
        catch(error){showMessage(error.message);}
      });
      showControl.append(reminder);
    }
    const studioTools=production&&base.award_studio?element('details','cer-studio-tools'):null;
    if(studioTools){
      studioTools.append(element('summary','','Szenensteuerung'),showControl);
    }
    footer.append(progressRow,programme,viewerControls,studioTools||showControl,soundStatus,controls,message);
    if(mobileDetails){
      mobileDetails.hidden=true;
      programme.before(mobileDetails);
    }
    if(production){
      let chromeTimer;
      const showChrome=()=>{
        delete host.dataset.chrome;
        clearTimeout(chromeTimer);
        chromeTimer=setTimeout(()=>{if(host.isConnected)host.dataset.chrome='quiet';},3200);
      };
      host.addEventListener('pointermove',showChrome);
      host.addEventListener('pointerdown',showChrome);
      host.addEventListener('focusin',showChrome);
    }
    host.append(header,workspace,footer);
    if(!playing)toggle.textContent='Fortsetzen';
    let lastRoster='',lastResults='',lastChapter=-2,galaPage=null,galaPageScene=null;
    let applauseScene=null, previousPosition=0;
    function duration(){return Number(base.show.ends_at||0)-Number(base.show.airing_at||0);}
    function update(){
      const now=Number(base.now)+(performance.now()-initialized)/1000;
      const {show}=base;
      const replay=show.status==='finished'&&(Number(show.replay)||show.mode==='private');
      controls.hidden=!replay;
      if(reminder)reminder.hidden=show.status!=='scheduled'||now>=Number(show.scheduled_at);
      if(liveSession)position=Math.max(position,now-Number(show.airing_at||now)-(room.hasPaper()?studioLiveDelay:0));
      position=Math.min(Math.max(0,duration()),position);
      const turnTime=room.hasPaper()&&!reducedMotion.matches?slipTurnTime:0;
      const currentEvent=timeline.findLast(event=>Number(event.offset_s)<=position);
      const turning=currentEvent?.kind==='club'&&position<Number(currentEvent.offset_s)+turnTime;
      const shown=timeline.filter(event=>Number(event.offset_s)+(event.kind==='club'?turnTime:0)<=position);
      const last=shown.at(-1);
      const sceneElapsed=Math.max(0,position-Number(last?.offset_s||0));
      if(galaPageScene!==last?.seq){galaPage=null;galaPageScene=last?.seq;}
      const revealReady=Boolean(production)||!last?.payload.winner||last.kind!=='award'||last.payload.lineup?.length
        ||reducedMotion.matches||(!base.award_studio&&show.status==='live')||sceneElapsed>=1.15;
      if(scenePicker&&last)scenePicker.value=String(last.seq);
      const scheduled=show.status==='scheduled'||Number(show.airing_at||0)>now;
      cue.textContent=scheduled?(now>Number(show.scheduled_at)?'Studio wartet':'Beginn in '+clock(Number(show.scheduled_at)-now)):
        show.status==='finished'?clock(position)+' / '+clock(duration()):clock(position)+' · Live';
      viewers.textContent=!scheduled&&show.status==='live'?number(base.viewers)+' schauen zu':'';
      stateBadge.textContent=base.award_studio?'TESTMODUS':scheduled&&show.mode==='official'?'PROGRAMM':status(show);
      stateBadge.classList.toggle('is-live',show.status==='live'&&!scheduled);
      const total=league?(Number(show.participant_count)||base.participants.length):Number(show.expected);
      const rosterTotal=Number(show.participant_count)||base.participants.length||total*2;
      const results=shown.filter(e=>e.kind===(gala?'award':league?'team':'pair')&&(e!==last||revealReady));
      progress.max=production?Math.max(1,duration()):Math.max(1,total);
      progress.value=production?position:results.length;
      if(production){
        progress.setAttribute('aria-label','Wiedergabefortschritt');
        const schedule=(base.programme?.length?base.programme:timeline)
          .filter(event=>['category','trophy'].includes(event.kind)&&event.payload.title)
          .filter((event,index,list)=>index===0||list[index-1].payload.title!==event.payload.title);
        const key=JSON.stringify([replay,schedule]);
        if(!base.award_studio&&chapterListKey!==key){
          chapterListKey=key;
          runningOrder.hidden=!schedule.length;
          chapters.replaceChildren(...schedule.map(chapter=>{
            const item=element('li');
            if(replay){
              const index=timeline.findIndex(event=>Number(event.offset_s)===Number(chapter.offset_s)&&event.kind===chapter.kind);
              if(index>=0)item.append(button(chapter.payload.title,()=>{runningOrder.open=false;seekAwardScene(index);}));
              else item.textContent=chapter.payload.title;
            }else item.textContent=chapter.payload.title;
            return item;
          }));
        }
        const next=schedule.find(event=>Number(event.offset_s)>position&&event.payload.title!==last?.payload.title);
        const currentLabel=production.labels[last?.kind]||last?.scene||'Gala-Eröffnung';
        const nowLabel=scheduled?'Beginn · '+asDate(show.scheduled_at):'Aktuell · '+[last?.payload.title,currentLabel].filter(Boolean).join(' – ');
        const nextLabel=next?'Als Nächstes · '+next.payload.title:'';
        if(onNow.textContent!==nowLabel)onNow.textContent=nowLabel;
        if(onNext.textContent!==nextLabel)onNext.textContent=nextLabel;
      }
      count.textContent=(gala?'Awards':league?'Vereine':'Begegnungen')+' '+number(results.length)+' / '+number(total);
      scrub.max=Math.max(1,duration());
      if(document.activeElement!==scrub)scrub.value=position;
      scrub.disabled=!replay;
      const lastResult=results.at(-1);
      const revealEvents=shown.filter(e=>e.kind===(league?'team':'club'));
      const pending=league?[]:revealEvents.filter(e=>!lastResult||Number(e.seq)>Number(lastResult.seq));
      const partial=pending.length?{seq:'club-'+pending.at(-1).seq,payload:{}}:null;
      for(const event of pending)partial.payload[event.payload.side]=event.payload.club;
      const resultKey=[total,lastResult?.seq,partial?.seq].join(':');
      if(lastResults!==resultKey){
        lastResults=resultKey;
        if(gala){
          const revealedAwards=new Map(results.map(event=>[event.payload.code,event]));
          const display=base.award_studio?timeline.filter(event=>event.kind==='award').map(event=>
            revealedAwards.get(event.payload.code)||{payload:{title:event.payload.title}}):results;
          renderAwardResults(display.map(event=>{
            const award=event.payload;
            const row=element('article','fmtv-duel');
            const link=element(base.award_studio?'span':'a','',award.winner||(award.lineup?.length?'Aufstellung':'Ergebnis'));
            if(award.event_id)link.href=root.replace(/\/$/,'')+'/index.php?page=halloffame&ceremony='+Number(award.event_id)+'&award='+encodeURIComponent(award.code)+'#award-ergebnis';
            else if(!base.award_studio)link.href=root.replace(/\/$/,'')+'/index.php?page=awards-center&id='+Number(award.ballot_id);
            const result=element('p');
            result.append(event.seq===undefined&&base.award_studio?'Noch offen':link);
            row.append(element('strong','',award.title),result);
            if(show.status==='finished'&&(!base.award_studio||event.seq!==undefined))row.append(button('Clip ansehen',()=>{
              if(base.award_studio){seekAwardScene(event.seq,true);return;}
              const segment=timeline.filter(scene=>scene.payload?.title===award.title&&Number(scene.offset_s)<=Number(event.offset_s));
              const next=timeline.find(scene=>Number(scene.offset_s)>Number(event.offset_s)&&scene.kind!=='analysis');
              position=Number(segment[0]?.offset_s??event.offset_s);
              clipEnd=Math.min(duration(),Number(next?.offset_s??duration()));
              playing=true;
              toggle.textContent='Pause';
              lastTick=performance.now();
              update();
            }));
            return row;
          }),lastResult?display.indexOf(lastResult):-1);
        }else renderResults(resultsPane,results,total,league,root,partial);
        if(partial&&resultsPane.list.clientHeight){
          const row=resultsPane.list.children[results.length]?.getBoundingClientRect();
          const list=resultsPane.list.getBoundingClientRect();
          if(row&&row.bottom>list.bottom)resultsPane.list.scrollTop+=row.bottom-list.bottom;
        }
      }
      const current=last?.kind==='team'||last?.kind==='club'?Number(last.payload.club.id):0;
      const revealed=shown.filter(e=>league?e.kind==='team':e.kind==='club'||e.kind==='pair');
      const rosterKey=JSON.stringify([base.participants,rosterTotal,revealed.at(-1)?.seq,current]);
      if(!gala&&lastRoster!==rosterKey){
        lastRoster=rosterKey;
        const drawn=new Set(revealed.flatMap(e=>e.kind==='pair'?[Number(e.payload.home.id),Number(e.payload.away.id)]:[Number(e.payload.club.id)]));
        drawParticipants(participants,base.participants,drawn,current,rosterTotal,number,root);
        remaining.textContent=number(Math.max(0,rosterTotal-drawn.size))+' noch im Lostopf';
        const latest=revealEvents.at(-1)?.payload.club;
        latestDraw.hidden=!latest;
        if(latest)latestDraw.replaceChildren(element('small','','Zuletzt gezogen'),team(latest,root));
      }
      const profile=base.media&&show.mode!=='official'?{...base.media,studio:1}:base.media;
      host.dataset.theme=profile?.theme||'royal';
      const shot=turning?{clip:'open',time:1}:window.FmtvMedia.cue(last,position,Number(show.spacing)||28);
      if(room.hasPaper()&&shot.clip==='open'){
        const progress=turning?(position-Number(currentEvent.offset_s))/turnTime:0;
        room.setPaper('open',null,smoothStep(progress));
      }else if(room.hasPaper()&&shot.clip==='club'){
        room.setPaper('club',last.payload.club,1,Math.max(0,shot.time-turnTime));
      }
      const moving=!scheduled&&(liveSession||playing);
      music?.sync(moving&&soundChoice.music);
      if(production){
        direction.tick(scheduled?Math.max(0,now-firstServerTime):sceneElapsed);
        const winnerVisible=['award','analysis','player','trainer','club','goal','statistics'].includes(last?.kind)
          &&revealReady&&last.payload.winner&&!last.payload.lineup?.length;
        const winner=winnerVisible?(last.payload.code||last.payload.title):null;
        if(winner!==applauseScene||(winner&&position<previousPosition-.15))applause?.rewind();
        applauseScene=winner;
        previousPosition=position;
        applause?.sync(Boolean(moving&&soundChoice.effects&&winner));
      }
      else if(direction)direction.tick(position);
      else {
        const filmProfile=room.profileForShot(profile,shot.clip,rosterTotal-revealed.reduce((count,event)=>count+Number(event.kind!=='pair'),0),shot.time);
        film.show(shot.clip,filmProfile,shot.time,!scheduled&&(liveSession||playing),liveSession?1:speed);
      }
      if(!gala&&!room.composed()&&!scheduled&&(liveSession||playing))
        film.warm(({intro:'mix',mix:'draw','mix-alt':'draw',draw:'open',open:'club',club:'pair',pair:'mix'})[shot.clip],profile);
      scene.dataset.shot=last?.kind||'intro';
      const eventKey=[last?.seq,show.status,scheduled].join(':');
      scene.dataset.airing=String(!scheduled&&show.status==='live');
      const board=gala&&['nominees','candidates','finalists','ranking','jury'].includes(last?.kind);
      const boardEntries=last?.payload.ranking||last?.payload.nominees||[];
      const pages=Math.max(1,Math.ceil(boardEntries.length/(production?production.pageSize(last?.kind):4)));
      const pageTime=production&&last?.payload.page_duration?Math.min(4,last.payload.page_duration/pages):4;
      const stagePage=board?Math.min(pages-1,galaPage??Math.floor(sceneElapsed/pageTime)):0;
      const frame=[eventKey,shot.clip,studioId,revealReady,stagePage].join(':');
      if(frame===lastFrame)return;
      const newEvent=!lastFrame.startsWith(eventKey+':'+shot.clip+':'+studioId+':'+revealReady+':');
      const activeChapter=awardProgramme.findLastIndex(event=>Number(event.offset_s)<=position);
      if(base.award_studio&&lastChapter!==activeChapter){
        lastChapter=activeChapter;
        awardChapters.forEach((chapter,index)=>chapter.setAttribute('aria-current',index===activeChapter?'step':'false'));
        const chapter=awardChapters[activeChapter];
        if(chapter&&participants.list.clientHeight){
          const viewport=participants.list.getBoundingClientRect();
          const row=chapter.getBoundingClientRect();
          if(row.bottom>viewport.bottom)participants.list.scrollTop+=row.bottom-viewport.bottom;
          else if(row.top<viewport.top)participants.list.scrollTop-=viewport.top-row.top;
        }
      }
      lastFrame=frame;
      stage.style.setProperty('--fmtv-pack-accent',room.accent()||'');
      if(gala){
        const artEvent=last?.payload.title&&!last.payload.code?timeline.find(event=>event.payload.title===last.payload.title&&event.payload.code):null;
        let event=artEvent?{...last,payload:{code:artEvent.payload.code,artwork:artEvent.payload.artwork,...last.payload}}:last;
        if(event&&leagueBrand?.trophy&&event.payload.code==='liga_meister'){
          event={...event,payload:{...event.payload,artwork:leagueBrand.trophy}};
        }
        if(production){
          const next=timeline.find(candidate=>Number(candidate.offset_s)>Number(last?.offset_s??-1));
          const end=Number(next?.offset_s??(duration()>0?duration():Number(last?.offset_s||0)+30));
          const available=Math.max(1,end-Number(last?.offset_s||0));
          const length=last?.payload.lineup?.length
            ?Math.min(last.payload.duration||42,next?available:42):available;
          const onPage=page=>{galaPage=page;update();};
          production.mobileDetails(mobileDetails,event,stagePage,revealReady,onPage);
          direction.render(event,{title:show.competition,length,elapsed:sceneElapsed,page:stagePage,pageTime,
            nextEvent:next,autoPage:moving&&galaPage===null,
            trophies:base.award_studio?studioTrophies:(base.trophy_preview||[]),
            scheduled:scheduled?asDate(show.scheduled_at):'',startsIn:scheduled?Number(show.scheduled_at)-firstServerTime:0,revealed:revealReady,onPage});
          direction.tick(scheduled?Math.max(0,now-firstServerTime):sceneElapsed);
        }else direction.render(event,show.competition,sceneElapsed,revealReady,galaPage,page=>{galaPage=page;update();},moving);
      }else drawScene(graphics,root,last,profile,shot.clip,room.composed(),room.hasPaper());
      if(shot.clip!=='open'&&shot.clip!=='club')room.setPaper(shot.clip);
      if(last?.kind==='finish')selectPanel('results');
      const narration=gala
        ? (last?.kind==='award'
          ? last.payload.title+'. '+(revealReady?(last.payload.winner||'Die Auszeichnung wird vorgestellt.'):'Die Entscheidung fällt …')
          : last?.kind==='finish'?'Die Preisverleihung ist beendet.'
          : last?.payload.title?(last.scene||'Preisverleihung')+'. '+last.payload.title+'.'
          : 'Willkommen bei '+show.competition+'.')
        : window.FmtvMedia.narration(last,show,rosterTotal,scheduled?'scheduled':show.status);
      currentNarration=narration;
      const cues={intro:'Die Auslosung beginnt',ball:'Die nächste Kugel wird gezogen …',club:'Verein gezogen',
        pair:'Begegnung bestätigt',team:'Gegner ausgelost',finish:'Auslosung beendet'};
      sceneCue.classList.toggle('cer-sr-only',Boolean(production));
      sceneCue.textContent=base.award_studio?(last?.scene||'Testübertragung'):scheduled?asDate(show.scheduled_at):shot.clip==='open'?'Gleich wird der Zettel umgedreht …':profile?.voice&&narration?narration:cues[last?.kind]||(gala?narration:'Auslosungsstudio');
      const confirmed=!gala&&!league&&(partial||lastResult)?.payload;
      room.setMatch(confirmed);
      match.hidden=!confirmed||room.composed();
      if(!match.hidden)match.replaceChildren(team(confirmed.home,root),element('span','','–'),team(confirmed.away,root));
      if(newEvent&&last&&revealReady&&!scheduled&&(liveSession||playing)&&(production?sceneElapsed<(liveSession?4:2):shot.time<2)){
        const speak=()=>soundtrack.event(last,narration,soundChoice,liveSession?1:speed,production?{golden}:null);
        if(last.kind==='club')requestAnimationFrame(()=>requestAnimationFrame(()=>{
          if(lastFrame===frame&&active()&&(liveSession||playing))speak();
        }));
        else speak();
      }
      jump.hidden=!Number(base.club)||!timeline.some(e=>e.kind==='team'&&Number(e.payload.club.id)===Number(base.club)
        ||e.kind==='pair'&&[e.payload.home.id,e.payload.away.id].map(Number).includes(Number(base.club)));
    }
    update();
    let inFlight=false;
    let nextPoll=0;
    const active=()=>host.isConnected&&!host.closest('.fmpad-overlay')?.hidden&&host.contains(stage);
    function render(now){
      if(!active())return;
      if(playing&&!liveSession){
        position+=Math.min(.4,(now-lastTick)/1000)*speed;
        if(clipEnd!==null&&position>=clipEnd){
          position=Math.max(0,clipEnd-.05);
          clipEnd=null;
          playing=false;
          toggle.textContent='Fortsetzen';
        }else if(position>=duration()){playing=false;toggle.textContent='Fortsetzen';}
        update();
      }else if(liveSession)update();
      lastTick=now;
      requestAnimationFrame(render);
    }
    async function step(){
      if(!active()){film.stop();direction?.close?.();music?.close();applause?.close();soundtrack.close();return;}
      const now=performance.now();
      if(!simulateOffline&&base.show.status!=='finished'&&now>=nextPoll&&!inFlight){
        inFlight=true;
        nextPoll=now+(base.show.status==='live'?2600:5200);
        try{
          const updateState=await api('fmtv-state',{id,after:timeline.at(-1)?.seq??-1});
          timeline=timeline.concat(updateState.events);
          if(liveSession&&updateState.show.status==='finished'){
            liveSession=false;
            position=Number(updateState.show.ends_at)-Number(updateState.show.airing_at);
            playing=false;
            toggle.textContent='Fortsetzen';
          }
          base=updateState;
          if(base.logos?.length||base.logo)studioLogos=base.logos||[base.logo];
          if(!gala&&studioId!==base.media?.pack){
            studioId=base.media?.pack;
            await room.usePack(studioId,{...base.show,reveal:base.media?.reveal},studioLogos,base.logo_layout);
          }
          if(message.dataset.network){showMessage('');delete message.dataset.network;}
          initialized=performance.now();
          if(!liveSession&&!playing&&active())update();
        }catch(error){
          nextPoll=now+6000;
          message.dataset.network='1';
          showMessage('Verbindung unterbrochen. Die Sendung läuft weiter.');
        }finally{inFlight=false;}
      }
      if(active())setTimeout(step,200);
      else{film.stop();direction?.close?.();music?.close();applause?.close();soundtrack.close();}
    }
    setTimeout(step,200);
    requestAnimationFrame(render);
  }

  function initLogoEditor(form){
    const catalog=JSON.parse(form.dataset.studios);
    const root=new URL('../',document.baseURI).pathname.replace(/\/$/,'');
    const field=name=>form.elements.namedItem(name);
    const studioSelect=field('studio_id');
    const save=field('save_logo_layout'),reset=field('reset_logo_layout');
    const preview=form.querySelector('[data-editor-preview]');
    const status=form.querySelector('[data-editor-status]');
    const scene=element('div','fmtv-scene');
    const graphics=element('div','fmtv-graphics');
    scene.append(graphics);
    preview.append(scene);
    const room=studioRoom(scene,root,graphics);
    const outline=element('div','fmtv-editor-outline');
    const drag=element('button','fmtv-editor-drag');
    drag.type='button';
    drag.setAttribute('aria-label','Logo verschieben');
    const resize=element('button','fmtv-editor-resize');
    resize.type='button';
    resize.setAttribute('aria-label','Logo-Größe ändern');
    outline.append(drag,resize);

    let defaults,layout,gesture,selection=0,target='logo';
    const targets=[...form.querySelectorAll('[data-editor-target]')];
    function apply(next){
      const scale=Math.max(35,Math.min(250,Math.round(next.scale)));
      const [width,height]=defaults.max.map(size=>size*scale/100);
      const [x,y]=[[next.x,width,1600],[next.y,height,900]].map(([value,size,limit])=>{
        const edge=Math.ceil(size/2);
        return Math.max(edge,Math.min(limit-edge,Math.round(value)));
      });
      const host=room.moderatorDefaults();
      const [modWidth,modHeight]=host.max;
      const edge=Math.ceil(modWidth/2);
      const moderator={
        x:Math.max(edge,Math.min(1600-edge,Math.round(next.moderator?.x??host.x))),
        y:Math.max(modHeight,Math.min(900,Math.round(next.moderator?.y??host.y))),
      };
      layout={x,y,scale,moderator};
      for(const key of ['x','y','scale'])field(key).value=layout[key];
      for(const key of ['x','y'])field('moderator['+key+']').value=moderator[key];
      room.setStudioLayout(layout);
      const box=target==='logo'?[x,y,width,height]:[moderator.x,moderator.y-modHeight/2,modWidth,modHeight];
      Object.assign(outline.style,{left:box[0]/16+'%',top:box[1]/9+'%',width:box[2]/16+'%',height:box[3]/9+'%'});
    }
    for(const control of targets){
      control.addEventListener('click',()=>{
        target=control.dataset.editorTarget;
        gesture=null;
        for(const button of targets){
          const selected=button===control;
          button.classList.toggle('btn-primary',selected);
          button.setAttribute('aria-pressed',String(selected));
        }
        for(const fields of form.querySelectorAll('[data-editor-fields]'))fields.hidden=fields.dataset.editorFields!==target;
        drag.setAttribute('aria-label',target==='logo'?'Logo verschieben':'Moderator verschieben');
        resize.hidden=target!=='logo';
        if(layout&&!save.disabled)apply(layout);
      });
    }
    async function load(){
      const request=++selection;
      const id=studioSelect.value;
      const entry=catalog[id];
      defaults=entry.position;
      gesture=null;
      save.disabled=reset.disabled=true;
      outline.remove();
      status.textContent='Studio wird geladen …';
      const show={competition:entry.name,round_name:'Achtelfinale',mode:'private',format:'knockout'};
      room.set(show,'');
      const initial=entry.saved||{x:defaults.x,y:defaults.y,scale:100};
      await room.usePack(id,show,[],initial);
      if(request!==selection)return;
      if(!room.composed()||!room.canvas.querySelector('.fmtv-pack-logo')){
        status.textContent='Die Studio-Vorschau konnte nicht geladen werden.';
        return;
      }
      room.profileForShot({pack:id},'intro');
      room.canvas.append(outline);
      apply(initial);
      save.disabled=reset.disabled=false;
      status.textContent='';
    }
    studioSelect.addEventListener('change',load);
    form.addEventListener('reset',()=>queueMicrotask(load));
    for(const key of ['x','y','scale']){
      field(key).addEventListener('change',()=>{
        if(!save.disabled&&field(key).validity.valid)apply({...layout,[key]:Number(field(key).value)});
      });
    }
    for(const key of ['x','y']){
      const input=field('moderator['+key+']');
      input.addEventListener('change',()=>{
        if(!save.disabled&&input.validity.valid)apply({...layout,moderator:{...layout.moderator,[key]:Number(input.value)}});
      });
    }
    function move(next,dx,dy){
      if(target==='moderator')return {...next,moderator:{x:next.moderator.x+dx,y:next.moderator.y+dy}};
      return {...next,x:next.x+dx,y:next.y+dy};
    }
    for(const handle of [drag,resize]){
      handle.addEventListener('pointerdown',event=>{
        if(!layout||!event.isPrimary||event.button!==0)return;
        event.preventDefault();
        const {width,height}=room.canvas.getBoundingClientRect();
        gesture={id:event.pointerId,startX:event.clientX,startY:event.clientY,width,height,layout};
        handle.setPointerCapture(event.pointerId);
      });
      handle.addEventListener('pointermove',event=>{
        if(!gesture||gesture.id!==event.pointerId)return;
        const dx=(event.clientX-gesture.startX)*1600/gesture.width;
        const dy=(event.clientY-gesture.startY)*900/gesture.height;
        if(handle===resize){
          const [w,h]=defaults.max;
          apply({...gesture.layout,scale:gesture.layout.scale+200*(dx*w+dy*h)/(w*w+h*h)});
        }else apply(move(gesture.layout,dx,dy));
        if(!gesture.changed){
          gesture.changed=true;
          form.dispatchEvent(new Event('input',{bubbles:true}));
        }
      });
      handle.addEventListener('lostpointercapture',()=>{gesture=null;});
      handle.addEventListener('keydown',event=>{
        const delta={ArrowLeft:[-1,0],ArrowRight:[1,0],ArrowUp:[0,-1],ArrowDown:[0,1]}[event.key];
        if(!layout||!delta)return;
        event.preventDefault();
        const step=event.shiftKey?10:1;
        if(handle===resize)apply({...layout,scale:layout.scale+(delta[0]+delta[1])*step});
        else apply(move(layout,delta[0]*step,delta[1]*step));
        form.dispatchEvent(new Event('input',{bubbles:true}));
      });
    }
    load();
  }

  const logoEditor=document.querySelector('[data-fmtv-logo-editor]');
  if(logoEditor)initLogoEditor(logoEditor);

  document.addEventListener('DOMContentLoaded',()=>{
    for(const host of document.querySelectorAll('[data-award-studio]')){
      const root=new URL('../',location.href).pathname.replace(/\/$/,'');
      awardStudio(host,async params=>{
        const url=new URL(location.href);
        url.searchParams.set('site','fmtv');
        url.searchParams.set('award_studio','1');
        const response=await fetch(url,{method:'POST',body:new URLSearchParams({...params,csrf:host.dataset.csrf})});
        const data=await response.json();
        if(!response.ok)throw new Error(data.error||'Das Teststudio ist nicht verfügbar.');
        return data;
      },root).catch(error=>{host.replaceChildren(element('p','fmtv-status',error.message));});
    }
  });

  window.Fmtv={
    async mount(container,params,api,root,openApp,back){
      if(params.show||params.awardPreview){
        const studio=element('div','fmtv fmtv-watch');
        container.append(studio);
        const stateApi=params.awardPreview?async()=>params.awardPreview:api;
        try{await watch(studio,params.show,stateApi,root,params.speed||1,back,params.chapter);}
        catch(error){studio.remove();throw error;}
        return;
      }
      const program=await api('fmtv-program');
      if(!container.isConnected)return;
      const shell=element('div','fmtv');
      const heading=element('header','fmtv-top');
      const brand=element('span','fmtv-brand','fm');
      brand.append(element('em','','TV'));
      heading.append(brand,element('span','','Royal Matchday'));
      const navigation=element('nav','fmtv-tabs');
      navigation.setAttribute('aria-label','fmTV-Navigation');
      const main=element('div','fmtv-content');
      shell.append(heading,navigation,main);
      container.append(shell);
      const select=(id,speed=1)=>openApp('fmtv',{show:id,speed});
      const tabs=[['overview','Übersicht'],['live','Live'],['program','Programm'],['replay','Re-Live']];
      if(program.studio)tabs.push(['studio','Teststudio']);
      if(program.award_studio)tabs.push(['award-studio','Award-Teststudio']);
      const active=params.tab||(params.show?'live':'overview');
      for(const [key,label] of tabs){
        const tab=button(label,()=>openApp('fmtv',{tab:key}));
        if(key===active)tab.setAttribute('aria-current','page');
        navigation.append(tab);
      }
      if(active==='award-studio'&&program.award_studio){
        await awardStudio(main,data=>api('fmtv-award-studio',data),root,
          (awardPreview,speed)=>openApp('fmtv',{show:'award-studio',awardPreview,speed}));
        return;
      }
      if(active==='studio'&&program.studio){await testStudio(main,api,select,program.can_public,root);return;}
      const all=program.shows.filter(show=>show.mode!=='private');
      const live=all.filter(show=>show.status==='live');
      const upcoming=all.filter(show=>show.status==='scheduled').sort((a,b)=>a.scheduled_at-b.scheduled_at);
      const replay=all.filter(show=>show.status==='finished'&&Number(show.replay));
      if(active==='overview'){
        const highlights=element('div','fmtv-overview-highlights');
        const available=[...live,...upcoming,...replay].filter(show=>show.mode==='official');
        highlights.append(hero(available.find(isGala),select,root,true),
          hero(available.find(show=>!isGala(show)&&show.format!=='world-review'),select,root,false));
        main.append(highlights);
        const latestReview=replay.find(show=>show.format==='world-review');
        if(latestReview){
          const world=element('section','fmtv-program');
          world.append(element('h3','','Football World'),row(latestReview,select));
          main.append(world);
        }
      }
      if(active==='overview'&&program.forecast?.ranking?.length){
        const forecast=program.forecast;
        const panel=element('section','fmtv-program fmtv-award-forecast');
        panel.append(element('h3','','Ballon d’Or – Power Ranking'),element('p','',forecast.season+' · Redaktionelle Leistungsprognose'));
        const list=element('ol');
        const number=new Intl.NumberFormat('de-DE',{maximumFractionDigits:1});
        for(const entry of forecast.ranking)list.append(element('li','',entry.name+' · '+entry.club+' · '+number.format(entry.score)));
        const link=element('a','','Zur Award-Zentrale');
        link.href=root.replace(/\/$/,'')+'/index.php?page=halloffame';
        panel.append(list,link);
        main.append(panel);
      }
      const menu=element('section','fmtv-program');
      const selected=active==='live'?live:active==='replay'?replay:upcoming;
      const headingText=active==='live'?'Gerade live':active==='replay'?'Offizielle Sendungen im Re-Live':'Demnächst auf fmTV';
      menu.append(element('h3','',headingText));
      const visible=active==='replay'?selected.filter(show=>show.mode==='official'||['awards','ceremony'].includes(show.format)):selected;
      for(const show of visible)menu.append(row(show,select));
      if(!visible.length)menu.append(element('p','','Derzeit ist hier keine Sendung verfügbar.'));
      if(active==='replay'){
        const tests=program.shows.filter(show=>show.mode!=='official'&&!['awards','ceremony'].includes(show.format)&&show.status==='finished'&&Number(show.replay));
        if(tests.length){
          menu.append(element('h3','','Aufzeichnungen aus dem Teststudio'));
          for(const show of tests)menu.append(row(show,select));
        }
      }
      main.append(menu);
    }
  };
})();
