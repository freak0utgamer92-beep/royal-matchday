(() => {
  'use strict';
  const host=document.getElementById('community-forum'); if(!host)return;
  const root=host.dataset.root||''; let csrf='',data=null,current={view:'home'},opened=false,busy=false,lastFocus=null;
  const icons={comments:'💬',group:'⚽',trophy:'🏆',wrench:'🛠',bullhorn:'📢',lightbulb:'💡',shield:'🛡',exchange:'🔄',sitemap:'📋',child:'🧒',globe:'🌍','question-sign':'❓','warning-sign':'⚠️',briefcase:'💼'};
  const reactions={like:'👍',heart:'❤️',laugh:'😂',fire:'🔥',helpful:'💡'};
  const el=(tag,cls,text)=>{const n=document.createElement(tag);if(cls)n.className=cls;if(text!==undefined)n.textContent=text;return n;};
  const button=(text,cls,fn)=>{const n=el('button',cls,text);n.type='button';n.onclick=fn;return n;};
  const fmt=ts=>ts?new Date(+ts*1000).toLocaleString('de-DE',{dateStyle:'short',timeStyle:'short'}):'—';
  const api=async(action,values={})=>{let url=root+'/community-forum.php',options={credentials:'same-origin'};if(action==='state')url+='?'+new URLSearchParams(values);else{options.method='POST';if(values instanceof FormData){values.set('action',action);values.set('csrf',csrf);options.body=values;}else options.body=new URLSearchParams({action,csrf,...values});}const response=await fetch(url,options);const body=await response.json();if(body.csrf)csrf=body.csrf;if(!response.ok||body.error)throw Error(body.error||'Forum nicht verfügbar.');return body;};
  const uploadWithProgress=(values,progress)=>new Promise((resolve,reject)=>{values.set('action','upload');values.set('csrf',csrf);const xhr=new XMLHttpRequest();xhr.open('POST',root+'/community-forum.php');xhr.withCredentials=true;xhr.upload.onprogress=e=>{if(e.lengthComputable)progress(Math.round(e.loaded/e.total*100));};xhr.onerror=()=>reject(Error('Upload-Verbindung unterbrochen.'));xhr.onload=()=>{try{const body=JSON.parse(xhr.responseText);if(body.csrf)csrf=body.csrf;if(xhr.status<200||xhr.status>=300||body.error)throw Error(body.error||'Upload fehlgeschlagen.');resolve(body);}catch(e){reject(e);}};xhr.send(values);});

  const launcher=el('div','forum-launcher ftg-topbar-tool');const launch=button('','forum-launch-button',open);launch.title='Forum öffnen';launch.setAttribute('aria-label','Forum öffnen');launch.innerHTML='<i class="icon-comments" aria-hidden="true"></i><span>Forum</span>';const badge=el('b','forum-badge');badge.hidden=true;launch.append(badge);launcher.append(launch);(document.getElementById('ftgTopbarTools')||host).append(launcher);
  const overlay=el('div','forum-overlay');overlay.hidden=true;const dialog=el('section','forum-dialog');dialog.setAttribute('role','dialog');dialog.setAttribute('aria-modal','true');dialog.setAttribute('aria-label','FTG Forum');overlay.append(dialog);host.append(overlay);
  const head=el('header','forum-head');const identity=el('div','forum-identity');identity.innerHTML='<span class="forum-identity-icon">💬</span><span><b>ROYAL MATCHDAY COMMUNITY</b><small>Community&nbsp; › &nbsp;Forum</small></span>';const headSearch=el('form','forum-head-search'),headSearchInput=el('input');headSearchInput.type='search';headSearchInput.placeholder='Thema oder Beitrag suchen …';headSearchInput.maxLength=80;headSearch.append(headSearchInput,button('⌕','forum-head-search-button'));headSearch.onsubmit=e=>{e.preventDefault();navigate('search',0,{q:headSearchInput.value});};const windowActions=el('div','forum-window-actions');windowActions.append(button('−','forum-window',minimize),button('□','forum-window',()=>dialog.classList.toggle('is-max')),button('×','forum-window',close));head.append(identity,headSearch,windowActions);dialog.append(head);
  const notice=el('div','forum-notice');notice.hidden=true;dialog.append(notice);
  const shell=el('div','forum-shell'),side=el('aside','forum-side'),main=el('main','forum-main');shell.append(side,main);dialog.append(shell);
  const search=el('form','forum-search'),searchInput=el('input');searchInput.type='search';searchInput.placeholder='Forum durchsuchen …';searchInput.maxLength=80;search.append(searchInput,button('Suchen','forum-primary'));search.onsubmit=e=>{e.preventDefault();navigate('search',0,{q:searchInput.value});};
  const nav=el('nav','forum-nav');side.append(el('strong','forum-brand','COMMUNITY'),search,nav);
  function drawNav(){nav.replaceChildren();nav.append(button('🏛  Forenübersicht','',()=>navigate('home')),button('●  Ungelesene Themen'+(data?.unread?'  '+data.unread:''),'',()=>navigate('unread')),button('◷  Neueste Beiträge','',()=>navigate('recent')),button('★  Abonnierte Themen','',()=>navigate('subscriptions')),button('👥  Mitglieder','',()=>navigate('members')));if(data?.admin)nav.append(button('🛡  Moderation'+(data.open_reports?'  '+data.open_reports:''),'',()=>navigate('moderation')));nav.append(button('✓  Alles als gelesen markieren','',async()=>{await act('mark-all-read');navigate('home');}));}
  windowActions.children[0].setAttribute('aria-label','Forum minimieren');
  windowActions.children[1].setAttribute('aria-label','Forum maximieren');
  windowActions.children[2].setAttribute('aria-label','Forum schließen');
  windowActions.children[2].classList.add('forum-close');
  for(const control of windowActions.children)control.title=control.getAttribute('aria-label');
  let drag=null,dragX=0,dragY=0;
  head.addEventListener('pointerdown',e=>{if(e.button!==0||innerWidth<768||dialog.classList.contains('is-max')||e.target.closest('button,input,select,form'))return;const box=dialog.getBoundingClientRect();drag={x:e.clientX,y:e.clientY,left:box.left,top:box.top,width:box.width,height:box.height,baseX:dragX,baseY:dragY};head.setPointerCapture(e.pointerId);e.preventDefault();});
  head.addEventListener('pointermove',e=>{if(!drag)return;dragX=drag.baseX+Math.max(-drag.left,Math.min(innerWidth-drag.left-drag.width,e.clientX-drag.x));dragY=drag.baseY+Math.max(-drag.top,Math.min(innerHeight-drag.top-drag.height,e.clientY-drag.y));dialog.style.transform='translate('+dragX+'px,'+dragY+'px)';});
  head.addEventListener('pointerup',()=>drag=null);head.addEventListener('pointercancel',()=>drag=null);
  windowActions.children[1].addEventListener('click',()=>{dragX=dragY=0;dialog.style.transform='';});window.addEventListener('resize',()=>{dragX=dragY=0;dialog.style.transform='';});
  let savedScroll=0;
  function open(){lastFocus=document.activeElement;opened=true;overlay.hidden=false;dialog.classList.remove('is-mini');document.body.classList.add('forum-open');if(data){if(!main.childElementCount){drawNav();render();}main.scrollTop=savedScroll;}else load();windowActions.children[2].focus();}
  function minimize(){savedScroll=main.scrollTop;opened=false;overlay.hidden=true;document.body.classList.remove('forum-open');lastFocus?.focus();}
  function close(){savedScroll=main.scrollTop;opened=false;overlay.hidden=true;dialog.classList.remove('is-mini');document.body.classList.remove('forum-open');lastFocus?.focus();}
  overlay.addEventListener('click',e=>{if(e.target===overlay)close();});document.addEventListener('keydown',e=>{if(opened&&e.key==='Escape')close();});
  const scrollPositions=new Map(),boardLayouts=new Map();
  async function navigate(view,id=0,extra={}){if(busy)return;scrollPositions.set(JSON.stringify(current),main.scrollTop);current={view,...(id?{id}:{}),...extra};await load();}
  async function load(){if(busy)return;busy=true;main.classList.add('loading');try{data=await api('state',current);notice.hidden=true;updateForumChrome();drawNav();render();main.scrollTop=scrollPositions.get(JSON.stringify(current))||0;if(data.target_post_id)requestAnimationFrame(()=>document.getElementById('forum-post-'+data.target_post_id)?.scrollIntoView({block:'start'}));badge.textContent=data.unread>99?'99+':data.unread;badge.hidden=!data.unread;}catch(e){notice.textContent=e.message;notice.hidden=false;}finally{busy=false;main.classList.remove('loading');}}
  function updateForumChrome(){const boardView=data.view==='board',threadView=data.view==='thread';dialog.classList.toggle('forum-board-dialog',boardView);overlay.classList.toggle('forum-category-backdrop',boardView);dialog.classList.toggle('forum-thread-dialog',threadView);identity.querySelector('b').textContent=boardView||threadView?'COMMUNITY FORUM':'ROYAL MATCHDAY COMMUNITY';identity.querySelector('small').textContent=boardView?['Forum',data.board?.category_title,data.board?.title].filter(Boolean).join(' › '):'Community › Forum';}
  async function act(action,values={}){try{notice.hidden=true;return await api(action,values);}catch(e){notice.textContent=e.message;notice.hidden=false;throw e;}}
  const crumb=(...items)=>{const bar=el('div','forum-crumb');bar.append(button('Forum','',()=>navigate('home')));items.filter(Boolean).forEach(item=>bar.append(el('span','','›'),typeof item==='string'?el('strong','',item):item));return bar;};
  function empty(text){return el('div','forum-empty',text);}
  function render(){main.replaceChildren();const hub=['home','unread','recent','subscriptions','members'].includes(data.view);shell.classList.toggle('forum-home-shell',hub);dialog.classList.toggle('forum-home-dialog',hub);if(data.view==='home')return renderHome();if(data.view==='members')return renderMembers();if(['unread','recent','subscriptions'].includes(data.view))return renderThreadList(data.title||'Themen',data.threads||[],data.view);if(data.view==='board')return renderBoard();if(data.view==='thread')return renderThread();if(data.view==='search')return renderSearch();if(data.view==='moderation')return renderModeration();return renderThreadList(data.title||'Themen',data.threads||[],data.view);}
  function relative(ts){if(!ts)return '—';const seconds=Math.max(1,Math.floor(Date.now()/1000-ts));if(seconds<60)return'gerade eben';if(seconds<3600)return'vor '+Math.floor(seconds/60)+' Min.';if(seconds<86400)return'vor '+Math.floor(seconds/3600)+' Std.';return'vor '+Math.floor(seconds/86400)+' Tagen';}
  function renderHubHeader(active='home'){
    const community=data.community||data.summary||{};
    const hero=el('section','forum-hero forum-community-hero');const heroCopy=el('div','forum-hero-copy');
    const masthead=el('div','forum-banner-title');masthead.append(el('span','forum-banner-icon','●'),el('div','forum-banner-name','COMMUNITY FORUM'));masthead.lastChild.append(el('small','','Forum › Übersicht'));
    heroCopy.append(masthead,el('h1','','Willkommen im Royal Matchday Forum!'),el('p','','Der Treffpunkt unserer Manager! Diskutiere über Taktik, Transfers, Ligen, Entwicklung, Events und alles rund um Royal Matchday.'));
    const metrics=el('div','forum-hero-metrics');[['💬',community.threads||0,'Themen'],['📄',community.posts||0,'Beiträge'],['👥',community.members||community.member_count||0,'Mitglieder'],['●',community.online_count||0,'Gerade online']].forEach(([icon,value,label])=>{const metric=el('span','forum-hero-metric');metric.append(el('i','',icon),el('b','',Number(value).toLocaleString('de-DE')),el('small','',label));metrics.append(metric);});heroCopy.append(metrics);hero.append(heroCopy);main.append(hero);
    const globalNav=el('nav','forum-global-nav');[['home','⌂  Forenübersicht'],['unread','✉  Ungelesene Beiträge'],['recent','▤  Neue Beiträge'],['subscriptions','♟  Abonnements'],['members','♟  Mitglieder']].forEach(([view,label])=>globalNav.append(button(label,view===active?'active':'',()=>navigate(view))));const firstBoard=data.categories?.flatMap(c=>c.boards||[])[0];if(firstBoard)globalNav.append(button('＋ Neues Thema','forum-primary forum-global-new',()=>navigate('board',firstBoard.id)));main.append(globalNav);
  }
  function renderHome(){
    const community=data.community||{},firstBoard=data.categories?.flatMap(c=>c.boards||[])[0];
    renderHubHeader('home');
    const layout=el('div','forum-home-layout'),structure=el('div','forum-home-structure'),communitySide=el('aside','forum-community-side');
    structure.append(...Array.from(main.children));
    (data.categories||[]).forEach(category=>{
      const box=el('section','forum-category'),categoryHead=el('header','forum-category-head'),categoryTitle=el('div');
      categoryTitle.append(el('h3','',category.title));
      if(category.description)categoryTitle.append(el('p','',category.description));
      const sums=(category.boards||[]).reduce((a,b)=>[a[0]+(+b.thread_count||0),a[1]+(+b.post_count||0)],[0,0]);
      categoryHead.append(categoryTitle,el('strong','',sums[0].toLocaleString('de-DE')+' Themen · '+sums[1].toLocaleString('de-DE')+' Beiträge'));
      box.append(categoryHead);
      category.boards.filter(board=>!Number(board.parent_id)).forEach(board=>{
        const isCompetition=Array.isArray(board.competition_children);
        const row=el(isCompetition?'article':'button','forum-board'+(+board.unread_count?' unread':''));
        if(!isCompetition){row.type='button';row.onclick=()=>navigate('board',board.id);}
        row.append(board.competition_logo?competitionLogo(board.competition_logo):el('span','forum-board-icon',icons[board.icon]||'💬'));
        const copy=el('span','forum-board-copy');
        if(isCompetition){
          copy.append(button(board.title,'forum-competition-name',()=>navigate('board',board.id)));
          const links=el('span','forum-competition-links');
          board.competition_children.forEach(child=>{
            const link=button(child.title,'forum-competition-link'+(+child.unread_count?' unread':''),()=>navigate('board',child.id));
            if(+child.unread_count)link.setAttribute('aria-label',child.title+' · ungelesene Themen');
            links.append(link);
          });
          copy.append(links);
        }else copy.append(el('strong','',board.title),el('small','',board.description));
        const stats=el('span','forum-board-stats');
        stats.append(el('b','',Number(board.thread_count).toLocaleString('de-DE')),el('small','','Themen'),el('b','',Number(board.post_count).toLocaleString('de-DE')),el('small','','Beiträge'));
        const last=el('span','forum-board-last');
        last.append(isCompetition&&board.last_thread_id
          ?button(board.last_title,'forum-competition-latest',()=>navigate('thread',board.last_thread_id,{target:'last'}))
          :el('strong','',board.last_title||'Noch kein Thema'),el('small','',relative(+board.last_post_at)));
        row.append(copy,stats,last,isCompetition?button('›','forum-board-arrow',()=>navigate('board',board.id)):el('span','forum-board-arrow','›'));
        if(isCompetition)row.lastChild.setAttribute('aria-label',board.title+' öffnen');
        box.append(row);
      });
      structure.append(box);
    });
    structure.querySelectorAll('.forum-category-head').forEach((categoryHead,index)=>{
      const category=data.categories[index],heading=categoryHead.querySelector('h3');
      heading.textContent=category.title;
      categoryHead.prepend(el('span','forum-category-symbol',icons[category.icon]||'💬'));
    });
    const boards=(data.categories||[]).flatMap(c=>(c.boards||[]).filter(board=>!Number(board.parent_id)));
    structure.querySelectorAll('.forum-board').forEach((row,index)=>{
      const board=boards[index],last=row.querySelector('.forum-board-last');
      if(board.last_thread_id){
        last.classList.add('has-author');
        last.prepend(crest(board.last_author_picture));
        last.querySelector('small').textContent=[board.last_author_name?'von '+board.last_author_name:'',relative(+board.last_post_at)].filter(Boolean).join(' · ');
      }
    });
    const statsBox=el('section','forum-community-card forum-statistics');statsBox.append(el('h3','','▥  FORUM-STATISTIKEN'));const statGrid=el('div','forum-stat-grid');[['💬',community.threads||0,'Themen'],['▤',community.posts||0,'Beiträge'],['♟',community.members||0,'Mitglieder'],['●',community.online_count||0,'Online']].forEach(([icon,value,label])=>{const stat=el('div','forum-stat');stat.append(el('i','',icon),el('b','',Number(value).toLocaleString('de-DE')),el('small','',label));statGrid.append(stat);});statsBox.append(statGrid);communitySide.append(statsBox);
    const onlineBox=el('section','forum-community-card');onlineBox.append(el('h3','','♟  GERADE ONLINE ('+(community.online_count||0)+')'));const onlineFaces=el('div','forum-online-faces');const visibleOnline=(community.online||[]).slice(0,6);visibleOnline.forEach(user=>onlineFaces.append(crest(user.club_picture)));if((community.online||[]).length>visibleOnline.length)onlineFaces.append(el('span','forum-online-more','+'+((community.online||[]).length-visibleOnline.length)));onlineBox.append(onlineFaces);communitySide.append(onlineBox);
    const latest=el('section','forum-community-card');const latestTitle=el('h3','','▤  Neueste Beiträge');latestTitle.append(button('Alle anzeigen →','forum-card-link',()=>navigate('recent')));latest.append(latestTitle);(data.trending||[]).slice(0,5).forEach(t=>{const item=button('','forum-side-topic',()=>navigate('thread',t.id));item.append(crest(t.club_picture),el('span','',t.title),el('small','',(t.last_author_name||t.author_name||'Manager')+' · '+relative(+t.last_post_at)),el('span','forum-side-replies','♧ '+Number(t.reply_count||0).toLocaleString('de-DE')));latest.append(item);});if(!(data.trending||[]).length)latest.append(empty('Noch keine Beiträge.'));communitySide.append(latest);
    const top=el('section','forum-community-card');top.append(el('h3','','TOP AUTOREN (DIESE WOCHE)'));(community.top_authors||[]).forEach((author,index)=>{const item=el('div','forum-top-author');item.append(el('b','',String(index+1)+'.'),crest(author.club_picture),el('span','',author.author_name),el('small','',author.post_count+' Beiträge'));top.append(item);});communitySide.append(top);layout.append(structure,communitySide);main.append(layout);
  }
  function threadTable(threads){if(!threads.length)return empty('Hier gibt es noch keine Themen.');const list=el('div','forum-threads');threads.forEach(t=>{const row=el('button','forum-thread'+(+t.unread?' unread':''));row.type='button';row.onclick=()=>navigate('thread',t.id);const flags=el('span','forum-thread-icon',t.is_pinned==1?'📌':t.is_solved==1?'✅':t.status==='locked'?'🔒':'💬');const copy=el('span','forum-thread-copy');copy.append(el('strong','',t.title),el('small','',(t.author_name||'Manager')+' · '+(t.club_name||'ohne Verein')));const meta=el('span','forum-thread-meta');meta.append(el('b','',t.reply_count+' Antworten'),el('small','',(t.last_author_name||t.author_name)+' · '+fmt(t.last_post_at)));row.append(flags,copy,meta);list.append(row);});return list;}
  function renderThreadList(label,threads,active){renderHubHeader(active);const content=el('section','forum-hub-content');content.append(el('div','forum-titlebar',label),threadTable(threads));main.append(content);}
  function renderMembers(){renderHubHeader('members');const content=el('section','forum-hub-content');content.append(el('div','forum-titlebar','Mitglieder'));const grid=el('div','forum-members');if(!(data.members||[]).length)grid.append(empty('Noch keine Mitglieder gefunden.'));(data.members||[]).forEach(member=>{const card=el('article','forum-member-card');card.append(crest(member.club_picture));const copy=el('div','forum-member-copy');copy.append(el('strong','',member.author_name),el('span','',member.club_name||'Ohne Verein'),el('small','',Number(member.thread_count||0).toLocaleString('de-DE')+' Themen · '+Number(member.post_count||0).toLocaleString('de-DE')+' Beiträge'),el('small','',(+member.lastonline>=Math.floor(Date.now()/1000)-900)?'● Gerade online':'Zuletzt online: '+fmt(member.lastonline)));card.append(copy);grid.append(card);});content.append(grid);main.append(content);}
  function competitionLogo(path){
    const logo=el('img','forum-board-icon forum-competition-logo');
    logo.src=/^https?:\/\//i.test(path)?path:root+'/'+path;
    logo.alt='';
    return logo;
  }
  function renderCompetition(board){
    const page=el('section','forum-category-page forum-competition-page');
    const header=el('header','forum-category-hero'),title=el('h1','forum-category-hero__title',board.title);
    if(board.competition_logo)header.append(competitionLogo(board.competition_logo));
    header.append(title);
    page.append(crumb(board.category_title,board.title),header);
    const list=el('section','forum-category');
    list.setAttribute('aria-label','Unterforen');
    for(const child of data.children||[]){
      const row=button('','forum-board forum-competition-child',()=>navigate('board',child.id));
      row.append(el('strong','forum-board-copy',child.title),el('span','forum-board-arrow','›'));
      list.append(row);
    }
    page.append(list);
    main.append(page);
  }
  function renderBoard(){
    const board=data.board,cfg={banner:true,breadcrumbs:true,subscribe:true,filters:true,sorting:true,view_switch:true,description:true,author:true,replies:true,views:true,last_post:true,pagination:true,layout:'list',accent:'#C8102E',...(data.category_config||{})};
    dialog.classList.add('forum-board-dialog');
    if(board.competition_root)return renderCompetition(board);
    const page=el('section','forum-category-page');
    const accent=/^#[0-9a-f]{6}$/i.test(cfg.accent)?cfg.accent:'#C8102E';
    page.style.setProperty('--category-accent',accent);
    const go=(changes={})=>navigate('board',board.id,{filter:data.filter||'all',sort:data.sort||'activity',per_page:data.per_page||20,page_no:1,...changes});
    const create=()=>editor('Neues Thema',async values=>{const result=await act('create-thread',{board_id:board.id,...values});await navigate('thread',result.thread_id);});
    if(cfg.banner){
      const hero=el('header','forum-category-hero'),icon=el('span','forum-category-hero__icon',icons[cfg.icon||board.icon]||'📣'),copy=el('div','forum-category-hero__copy');
      copy.append(el('h1','forum-category-hero__title',board.title),el('p','forum-category-hero__description',board.description||'Diskussionen und Neuigkeiten aus der Royal Matchday Community.'));
      if(board.competition_logo){icon.replaceChildren(competitionLogo(board.competition_logo));}hero.append(icon,copy,el('span','forum-category-hero__watermark',icons[cfg.icon||board.icon]||'📣'));
      if((cfg.icon||board.icon)==='bullhorn'){
        const megaphone='<svg viewBox="0 0 48 48" aria-hidden="true"><path d="M6 18h10L38 8v32L16 30H6zM13 30l4 12h7l-4-10M43 17v14" fill="none" stroke="currentColor" stroke-width="3" stroke-linejoin="round" stroke-linecap="round"/></svg>';
        icon.innerHTML=megaphone;hero.lastChild.innerHTML=megaphone;
      }
      if(cfg.banner_image && /^(img|uploads)\/[a-zA-Z0-9_./-]+\.(png|jpe?g|webp)$/i.test(cfg.banner_image)&&!cfg.banner_image.includes('..'))hero.style.setProperty('--category-image','url("'+root+'/'+cfg.banner_image+'")');
      page.append(hero);
    }
    if(data.children?.length){const list=el('section','forum-category');list.append(el('h3','forum-section-title','Unterforen'));data.children.forEach(child=>{const row=button('','forum-board',()=>navigate('board',child.id));if(child.competition_logo){row.append(competitionLogo(child.competition_logo));}else row.append(el('span','forum-board-icon','›'));const copy=el('span','forum-board-copy');copy.append(el('strong','',child.title),el('small','',child.description||''));row.append(copy,el('span','forum-board-arrow','›'));list.append(row);});page.append(list);}
    const actions=el('div','forum-category-actions'),path=el('nav','forum-category-breadcrumbs');
    path.setAttribute('aria-label','Forenpfad');
    const parent=board.competition_parent;
    const up=()=>parent?navigate('board',parent.id):navigate('home');
    path.append(button('← Zurück','forum-category-back',up));
    if(cfg.breadcrumbs){
      path.append(button('Forum','',()=>navigate('home')),el('span','','›'),button(board.category_title||'Community','',()=>navigate('home')),el('span','','›'));
      if(parent)path.append(button(parent.title,'',up),el('span','','›'));
      path.append(el('strong','',board.title));
    }
    const commands=el('div','forum-category-commands');
    if(cfg.subscribe){const subscription=button(board.subscribed?'✓ Forum abonniert':'♧ Forum abonnieren','forum-category-subscribe',async()=>{await act('subscribe-board',{board_id:board.id,enabled:board.subscribed?0:1});await load();});subscription.disabled=!board.subscription_available;subscription.title=board.subscription_available?'Neue Diskussionen in deinen Abonnements verfolgen':'Zuerst Migration 202611050001 im AdminCenter ausführen';commands.append(subscription);}
    if(board.can_create)commands.append(button('＋ Neues Thema','forum-primary',create));
    actions.append(path,commands);page.append(actions);
    const content=el('div','forum-category-content'),toolbar=el('div','forum-category-toolbar'),filters=el('nav','forum-topic-filters');
    filters.setAttribute('aria-label','Themenfilter');
    if(cfg.filters)[['all','Alle Themen','total'],['unread','♧ Ungelesene','unread'],['pinned','♟ Angepinnt','pinned'],['closed','✓ Geschlossen','closed']].forEach(([key,label,countKey])=>{
      const filter=button(label,'forum-topic-filter'+((data.filter||'all')===key?' active':''),()=>go({filter:key}));
      filter.setAttribute('aria-pressed',String((data.filter||'all')===key));filter.append(el('b','',String(Number(data.counts?.[countKey]||0))));filters.append(filter);
    });
    const options=el('div','forum-topic-options');
    if(cfg.sorting){const label=el('label','forum-topic-sort','Sortieren nach: '),select=el('select');select.setAttribute('aria-label','Themen sortieren');[['activity','Letzte Aktivität'],['newest','Neueste zuerst'],['oldest','Älteste zuerst'],['replies','Meiste Antworten'],['views','Meiste Aufrufe'],['title','Titel A–Z']].forEach(([value,text])=>{const option=el('option','',text);option.value=value;option.selected=(data.sort||'activity')===value;select.append(option);});select.onchange=()=>go({sort:select.value});label.append(select);options.append(label);}
    const layout=boardLayouts.get(board.id)||cfg.layout||'list';
    const list=el('div','forum-topic-list'+(layout==='tiles'?' is-tiles':''));
    if(cfg.view_switch){const toggle=el('div','forum-topic-layout');[['list','☷','Listenansicht'],['tiles','⊞','Kachelansicht']].forEach(([key,symbol,label])=>{const control=button(symbol,key===layout?'active':'',()=>{boardLayouts.set(board.id,key);renderBoardOnly();});control.setAttribute('aria-label',label);control.setAttribute('aria-pressed',String(key===layout));toggle.append(control);});options.append(toggle);}
    toolbar.append(filters,options);if(cfg.filters||cfg.sorting||cfg.view_switch)content.append(toolbar);
    const compact=window.innerWidth<1200,columns=['40px','minmax(160px,1fr)'];if(cfg.author&&!compact)columns.push('var(--topic-author-width,170px)');if(cfg.replies)columns.push('66px');if(cfg.views&&!compact)columns.push('76px');if(cfg.last_post)columns.push('var(--topic-last-width,180px)');columns.push('22px');list.style.setProperty('--topic-columns',columns.join(' '));
    (data.threads||[]).forEach(topic=>{
      const row=el('article','forum-topic-row'+(+topic.unread?' forum-topic-row--unread':'')+(+topic.is_pinned?' forum-topic-row--pinned':'')+(topic.status==='locked'?' forum-topic-row--closed':''));
      const open=()=>navigate('thread',topic.id,+topic.unread?{target:'unread'}:{});
      const status=button(+topic.is_pinned?'♟':topic.status==='locked'?'▣':'●','forum-topic-status',open);status.setAttribute('aria-label',+topic.is_pinned?'Angepinnt':topic.status==='locked'?'Geschlossen':+topic.unread?'Ungelesen':'Thema öffnen');
      const title=el('div','forum-topic-title-cell'),heading=el('div','forum-topic-heading');
      if(+topic.is_pinned)heading.append(el('span','forum-topic-badge','Angepinnt'));
      if(topic.status==='locked')heading.append(el('span','forum-topic-badge is-closed','Geschlossen'));
      heading.append(button(topic.title,'forum-topic-title',open));title.append(heading);
      if(cfg.description&&topic.description)title.append(el('p','forum-topic-description',topic.description));
      title.append(el('small','forum-topic-mobile-meta',[cfg.author?(topic.author_name||'Manager'):'',cfg.replies?Number(topic.reply_count||0)+' Antworten':'',cfg.last_post?relative(+topic.last_post_at):''].filter(Boolean).join(' · ')));
      row.append(status,title);
      if(cfg.author){const author=el('div','forum-topic-author'),copy=el('div');copy.append(el('strong','',topic.author_name||'Manager'));const role=el('small','forum-topic-role',topic.author_role||'Manager');if(/^#[0-9a-f]{6}$/i.test(topic.author_role_color||''))role.style.color=topic.author_role_color;copy.append(role);author.append(crest(topic.club_picture),copy);row.append(author);}
      if(cfg.replies){const replies=el('span','forum-topic-replies','♧ '+Number(topic.reply_count||0).toLocaleString('de-DE'));replies.title='Antworten';row.append(replies);}
      if(cfg.views){const views=el('span','forum-topic-views','◉ '+Number(topic.views||0).toLocaleString('de-DE'));views.title='Aufrufe';row.append(views);}
      if(cfg.last_post){const last=button('','forum-topic-last-post',()=>navigate('thread',topic.id,{target:'last'})),copy=el('span');copy.append(el('strong','',topic.last_author_name||topic.author_name||'Manager'),el('small','',fmt(topic.last_post_at)));last.append(crest(topic.last_club_picture),copy);last.title='Zum letzten Beitrag';row.append(last);}
      const arrow=button('›','forum-topic-open',open);arrow.setAttribute('aria-label','Thema öffnen: '+topic.title);row.append(arrow);list.append(row);
    });
    if(!(data.threads||[]).length)list.append(empty('Keine Themen für diesen Filter vorhanden.'));
    content.append(list);
    if(cfg.pagination){const pagination=el('footer','forum-topic-pagination'),size=el('label','','Themen pro Seite: '),select=el('select');select.setAttribute('aria-label','Themen pro Seite');[10,20,30,50].forEach(value=>{const option=el('option','',String(value));option.value=value;option.selected=value===(data.per_page||20);select.append(option);});select.onchange=()=>go({per_page:select.value});size.append(select);
      const pages=el('nav','forum-topic-pages'),count=data.pages||1,active=data.page_no||1;pages.setAttribute('aria-label','Themenseiten');
      const add=(n,label)=>{const control=button(label||String(n),n===active&&!label?'active':'',()=>go({page_no:n}));if(n===active&&!label)control.setAttribute('aria-current','page');pages.append(control);};add(Math.max(1,active-1),'«');for(let n=Math.max(1,active-2);n<=Math.min(count,active+2);n++)add(n);add(Math.min(count,active+1),'»');
      const total=Number(data.total||0),from=total?(active-1)*(data.per_page||20)+1:0,to=total?Math.min(total,from+(data.threads||[]).length-1):0;
      pagination.append(size,pages,el('span','',from+' – '+to+' von '+total.toLocaleString('de-DE')+' Themen'));content.append(pagination);
    }
    page.append(content);main.append(page);
  }
  function renderBoardOnly(){const scroll=main.scrollTop;main.replaceChildren();renderBoard();main.scrollTop=scroll;}
  let boardResize;
  window.addEventListener('resize',()=>{clearTimeout(boardResize);boardResize=setTimeout(()=>{if(opened&&data?.view==='board')renderBoardOnly();},120);});
  async function refreshThreadView(){delete current.target;delete current.post_id;scrollPositions.set(JSON.stringify(current),main.scrollTop);await load();}
  function crest(picture){const c=el('span','forum-crest');if(picture){const img=el('img');img.src=root+'/uploads/club/'+encodeURIComponent(picture);img.alt='';img.onerror=()=>c.replaceChildren('⚽');c.append(img);}else c.textContent='⚽';return c;}
  function renderThread(){if(window.KonzeptForumThread)return window.KonzeptForumThread.render({main,dialog,data,root,navigate,act,api,upload:uploadWithProgress,refresh:refreshThreadView});notice.textContent='Die Themenansicht wurde nicht geladen. Bitte die Seite neu laden.';notice.hidden=false;}
  function editor(label,onSubmit){const shade=el('div','forum-modal-shade'),modal=el('section','forum-modal fe-new-topic-modal');if(window.KonzeptForumEditor){const component=window.KonzeptForumEditor.mount({api,act,upload:uploadWithProgress,root,uid:data.uid,kind:'new',boardId:data?.board?.id||0,onSubmit:async values=>{await onSubmit(values);shade.remove();}});modal.append(component.element,button('Abbrechen','',()=>shade.remove()));}else modal.append(el('p','','Editor nicht geladen. Bitte die Seite neu laden.'));shade.append(modal);dialog.append(shade);}
  function report(post){const reason=prompt('Grund: insult, spam, advertising, rules oder other','rules');if(reason===null)return;const detail=prompt('Kurze Begründung','')||'';act('report',{post_id:post.id,reason,detail}).then(()=>{notice.textContent='Meldung wurde an die Moderation gesendet.';notice.hidden=false;});}
  function renderSearch(){main.append(crumb('Suche'),el('div','forum-titlebar','Suchergebnisse für „'+(data.query||'')+'“'),threadTable(data.threads||[]));if(data.posts?.length){main.append(el('h3','forum-section-title','Treffer in Beiträgen'));data.posts.forEach(p=>{const r=button('','forum-search-result',()=>navigate('thread',p.thread_id));r.append(el('strong','',p.title),el('span','',String(p.body).slice(0,220)),el('small','',p.author_name+' · '+fmt(p.created_at)));main.append(r);});}}
  function renderModeration(){main.append(crumb('Moderation'),el('div','forum-titlebar','Offene Meldungen'));if(!data.reports?.length)main.append(empty('Keine offenen Meldungen.'));(data.reports||[]).forEach(r=>{const card=el('article','forum-report');card.append(el('strong','',r.title),el('p','',r.body),el('small','','Von '+r.author_name+' · gemeldet durch '+r.reporter_name+' · '+r.reason),button('Thema öffnen','',()=>navigate('thread',r.thread_id)),button('Erledigt','forum-primary',async()=>{await act('moderate',{mode:'resolve-report',report_id:r.id,post_id:r.post_id,thread_id:r.thread_id});load();}),button('Ignorieren','',async()=>{await act('moderate',{mode:'dismiss-report',report_id:r.id,post_id:r.post_id,thread_id:r.thread_id});load();}));main.append(card);});}
  const forumNavigationObserver=new MutationObserver(()=>{document.querySelectorAll('.forum-crumb').forEach(bar=>{if(bar.querySelector('.forum-back'))return;const back=button('← Zurück','forum-back',()=>{if(data?.view==='thread'&&data?.thread?.board_id)navigate('board',data.thread.board_id);else navigate('home');});bar.prepend(back);});if(data?.view==='thread')document.querySelectorAll('.forum-post').forEach(article=>{if(article.querySelector('.forum-poll'))return;const post=(data.posts||[]).find(p=>article.id==='forum-post-'+p.id);if(!post?.poll)return;const poll=el('section','forum-poll');poll.append(el('strong','',post.poll.question));(post.poll.options||[]).forEach(option=>{const row=el('label','forum-poll-option');const input=el('input');input.type='radio';input.name='poll-'+post.poll.id;row.append(input,el('span','',option.label));poll.append(row);});poll.append(button('Abstimmen','forum-primary',async()=>{const chosen=[...poll.querySelectorAll('input:checked')].map(x=>x.value);if(chosen.length)await act('vote-poll',{poll_id:post.poll.id,option_ids:chosen});}));article.querySelector('.forum-markup')?.after(poll);});});forumNavigationObserver.observe(main,{childList:true,subtree:true});
  setInterval(()=>{if(!document.hidden&&!opened)api('state',{view:'home'}).then(d=>{csrf=d.csrf||csrf;badge.textContent=d.unread>99?'99+':d.unread;badge.hidden=!d.unread;}).catch(()=>{});},30000);
  api('state',{view:'home'}).then(d=>{if(!opened)data=d;csrf=d.csrf||csrf;badge.textContent=d.unread>99?'99+':d.unread;badge.hidden=!d.unread;}).catch(()=>{});

  function showDashboardTarget(target) {
    const id = Number(target);
    const post=Number(new URLSearchParams(location.hash.slice(1)).get('forum-post'));
    current = Number.isSafeInteger(id) && id > 0 ? {view:'thread',id,...(Number.isSafeInteger(post)&&post>0?{post_id:post}:{})} : {view:'home'};
    data=null;main.replaceChildren();
    open();
  }

  document.addEventListener('click', event => {
    const trigger = event.target.closest('[data-dashboard-forum]');
    if (!trigger || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    showDashboardTarget(trigger.dataset.dashboardForum);
  });

  const linkedTopic = new URLSearchParams(location.hash.slice(1)).get('forum-topic');
  if (linkedTopic) showDashboardTarget(linkedTopic);
  window.addEventListener('hashchange',()=>{const id=new URLSearchParams(location.hash.slice(1)).get('forum-topic');if(id)showDashboardTarget(id);});

  const dashboard = document.querySelector('[data-stadium-forum]');
  if (dashboard) {
    const output = dashboard.querySelector('[data-stadium-threads]');
    const tabs = dashboard.querySelectorAll('[data-stadium-view]');
    const dates = new Intl.RelativeTimeFormat('de', {numeric:'auto'});
    const number = new Intl.NumberFormat('de-DE');
    let view = 'recent';
    let feed;

    function drawDashboard() {
      if (!feed) return;
      const rows = feed[view];
      if (!rows.length) {
        output.replaceChildren(el('p', 'hd3-empty', 'Noch keine sichtbaren Themen.'));
        return;
      }
      const list = el('ul', 'stadium-threads');
      for (const topic of rows) {
        const entry = el('li');
        const link = el('a', Number(topic.unread) ? 'is-unread' : '');
        link.href = '#forum-topic=' + topic.id;
        link.dataset.dashboardForum = topic.id;

        const icon = el('i', 'icon-comment stadium-thread-icon');
        icon.setAttribute('aria-hidden', 'true');
        const copy = el('span', 'stadium-thread-copy');
        const author = view === 'new' ? topic.author_name : topic.last_author_name;
        copy.append(el('strong', '', topic.title), el('small', '', [topic.board_title, author].filter(Boolean).join(' · ')));
        const count = el('span', 'stadium-thread-replies');
        const replyIcon = el('i', 'icon-comment-alt');
        replyIcon.setAttribute('aria-hidden', 'true');
        count.append(replyIcon, ' ' + number.format(topic.reply_count));
        count.setAttribute('aria-label', number.format(topic.reply_count) + ' Antworten');
        const stamp = Number(view === 'new' ? topic.created_at : topic.last_post_at) * 1000;
        const minutes = Math.max(0, Math.floor((Date.now() - stamp) / 60000));
        const date = el('time', '', minutes < 60 ? dates.format(-minutes, 'minute') :
          minutes < 1440 ? dates.format(-Math.floor(minutes / 60), 'hour') : dates.format(-Math.floor(minutes / 1440), 'day'));
        date.dateTime = new Date(stamp).toISOString();
        date.title = fmt(stamp / 1000);
        link.append(icon, copy, count, date);
        entry.append(link);
        list.append(entry);
      }
      output.replaceChildren(list);
    }

    for (const tab of tabs) tab.addEventListener('click', () => {
      view = tab.dataset.stadiumView;
      for (const other of tabs) other.setAttribute('aria-pressed', String(tab === other));
      drawDashboard();
    });

    async function refreshDashboard() {
      try {
        feed = await api('state', {view:'dashboard'});
        const activeTopic = document.activeElement?.dataset.dashboardForum;
        if (!activeTopic || !output.contains(document.activeElement)) drawDashboard();
        for (const metric of document.querySelectorAll('[data-stadium-stat]')) {
          metric.textContent = number.format(feed.summary[metric.dataset.stadiumStat]);
        }
      } catch (error) {
        if (!feed) output.replaceChildren(el('p', 'hd3-empty', 'Das Forum ist derzeit nicht verfügbar.'));
      }
    }

    refreshDashboard();
    setInterval(() => { if (!document.hidden) refreshDashboard(); }, 60000);
  }
})();
