/* Native dark discussion view. Content is stored as restricted BBCode, never editor HTML. */
(() => {
  'use strict';
  const symbols={like:'👍',heart:'❤️',laugh:'😂',fire:'🔥',helpful:'💡'};
  const el=(tag,cls,text)=>{const n=document.createElement(tag);if(cls)n.className=cls;if(text!==undefined)n.textContent=text;return n;};
  const button=(text,cls,fn)=>{const n=el('button',cls,text);n.type='button';if(fn)n.onclick=fn;return n;};
  const escape=value=>String(value??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const safeUrl=value=>/^(https?:\/\/|\/(?!\/)|\?|#)/i.test(String(value||'').trim())?String(value).trim():'';
  function markup(value){
    if(window.KonzeptForumBBCode)return window.KonzeptForumBBCode.html(value);
    let text=escape(value);
    for(const [tag,html] of [['b','strong'],['i','em'],['u','u'],['s','s'],['h2','h2'],['h3','h3']])text=text.replace(new RegExp('\\['+tag+'\\]([\\s\\S]*?)\\[/'+tag+'\\]','gi'),'<'+html+'>$1</'+html+'>');
    text=text.replace(/\[quote(?:=([^\]]*))?\]([\s\S]*?)\[\/quote\]/gi,'<blockquote><b>$1</b><div>$2</div></blockquote>')
      .replace(/\[code\]([\s\S]*?)\[\/code\]/gi,'<pre>$1</pre>')
      .replace(/\[url=([^\]]+)\]([\s\S]*?)\[\/url\]/gi,(_,url,label)=>safeUrl(url)?'<a href="'+escape(safeUrl(url))+'" target="_blank" rel="noopener noreferrer">'+label+'</a>':label)
      .replace(/\[list(=1)?\]([\s\S]*?)\[\/list\]/gi,(_,ordered,body)=>'<'+(ordered?'ol':'ul')+'>'+body.split('[*]').filter(x=>x.trim()).map(x=>'<li>'+x+'</li>').join('')+'</'+(ordered?'ol':'ul')+'>')
      .replace(/\[spoiler\]([\s\S]*?)\[\/spoiler\]/gi,'<details><summary>Spoiler</summary>$1</details>')
      .replace(/\r?\n/g,'<br>');
    return text;
  }
  function serialize(node){
    if(node.nodeType===Node.TEXT_NODE)return node.textContent;
    if(node.nodeType!==Node.ELEMENT_NODE)return '';
    const inner=Array.from(node.childNodes).map(serialize).join(''),tag=node.tagName.toLowerCase();
    const pair={strong:'b',b:'b',em:'i',i:'i',u:'u',s:'s',strike:'s',h2:'h2',h3:'h3',blockquote:'quote',pre:'code'};
    if(pair[tag])return '['+pair[tag]+']'+inner+'[/'+pair[tag]+']';
    if(tag==='a'){const url=safeUrl(node.getAttribute('href'));return url?'[url='+url.replace(/\]/g,'%5D')+']'+inner+'[/url]':inner;}
    if(tag==='ul'||tag==='ol')return '[list'+(tag==='ol'?'=1':'')+']'+inner+'[/list]\n';
    if(tag==='li')return '[*]'+inner+'\n';
    if(tag==='br')return '\n';
    if(tag==='div'||tag==='p')return inner+'\n';
    if(['script','style','iframe','object'].includes(tag))return '';
    return inner;
  }
  function render(ctx){
    const {main,dialog,data,root,navigate,act,api,refresh}=ctx,t=data.thread;
    const cfg={banner:true,author:true,crest:true,role:true,online:true,since:true,post_count:true,numbers:true,reactions:true,quote:true,report:true,quick_reply:true,pagination:true,stadium:true,uploads:true,links:true,mentions:true,drafts:true,max_length:20000,enabled_reactions:Object.keys(symbols),...(data.thread_config||{})};
    const date=stamp=>stamp?new Date(+stamp*1000).toLocaleString('de-DE',{dateStyle:'short',timeStyle:'short'}):'—';
    const count=v=>Number(v||0).toLocaleString('de-DE');
    const moderator=!!t.can_moderate,canReply=!!t.can_reply;
    const page=el('section','forum-thread-page'+(!cfg.stadium?' without-stadium':''));
    const go=(extra={})=>navigate('thread',t.id,{per_page:data.per_page||15,...extra});
    const profile=(id,kind='user')=>root+'/?page='+kind+'&id='+Number(id||0);
    const avatar=(picture)=>{const a=el('span','ft-avatar');if(picture){const img=el('img');img.src=root+'/uploads/club/'+encodeURIComponent(picture);img.alt='';img.onerror=()=>a.replaceChildren(el('span','','◉'));a.append(img);}else a.append(el('span','','◉'));return a;};
    const modal=(title)=>{const shade=el('div','ft-modal-shade'),box=el('section','ft-modal');box.setAttribute('role','dialog');box.setAttribute('aria-label',title);const top=el('header');top.append(el('h3','',title),button('×','ft-modal-close',()=>shade.remove()));box.append(top);shade.append(box);dialog.append(shade);shade.onclick=e=>{if(e.target===shade)shade.remove();};return {box,close:()=>shade.remove()};};
    const tell=message=>{const m=modal('Community Forum');m.box.append(el('p','',message));};
    const run=fn=>async()=>{try{await fn();}catch(e){tell(e.message);}};
    const postLink=post=>{const url=new URL(location.href);url.search='?page=home';url.hash='forum-topic='+t.id+'&forum-post='+post.id;return url.href;};
    async function copyPost(post){const value=postLink(post);try{await navigator.clipboard.writeText(value);tell('Beitragslink kopiert.');}catch(e){const m=modal('Beitragslink'),input=el('input');input.value=value;input.readOnly=true;m.box.append(input);input.focus();input.select();}}
    const crumbs=el('nav','ft-breadcrumbs');crumbs.setAttribute('aria-label','Forenpfad');
    crumbs.append(button('← Zurück','ft-back',()=>navigate('board',t.board_id)),button('Forum','',()=>navigate('home')),el('span','','›'),button(t.category_title||'Community','',()=>navigate('home')),el('span','','›'),button(t.board_title||'Unterforum','',()=>navigate('board',t.board_id)),el('span','','›'),el('strong','',t.title));
    page.append(crumbs);
    const actions=el('div','ft-topic-actions');
    actions.append(button(t.subscribed?'★ Abonniert':'☆ Abonnieren','',run(async()=>{await act('subscribe',{thread_id:t.id,enabled:t.subscribed?0:1});await refresh();})));
    if(moderator){
      for(const [label,mode] of [[+t.is_pinned?'Entpinnen':'♟ Anheften',+t.is_pinned?'unpin':'pin'],[t.status==='locked'?'Öffnen':'▣ Schließen',t.status==='locked'?'unlock':'lock']])actions.append(button(label,'',run(async()=>{await act('moderate',{mode,thread_id:t.id});await refresh();})));
      if(cfg.solved)actions.append(button(+t.is_solved?'Ungelöst':'✓ Gelöst','',run(async()=>{await act('moderate',{mode:+t.is_solved?'unsolve':'solve',thread_id:t.id});await refresh();})));
      actions.append(button('•••','ft-topic-more',()=>moderationDialog()));
    }
    function moderationDialog(){
      const m=modal('Themenmoderation'),input=el('input');input.type='number';input.min='1';input.placeholder='ID des Ziel-Forums oder Ziel-Themas';const reason=el('textarea');reason.placeholder='Begründung für das Protokoll';
      m.box.append(el('p','','Zum Verschieben ist die Forum-ID, zum Zusammenführen die Ziel-Themen-ID erforderlich. Für beide Bereiche müssen Moderationsrechte vorliegen.'),input,reason,
        button('Thema verschieben','ft-primary',run(async()=>{await act('moderate',{mode:'move-thread',thread_id:t.id,board_id:input.value,reason:reason.value});m.close();await refresh();})),
        button('Mit Ziel-Thema zusammenführen','',run(async()=>{if(!confirm('Beiträge in das Ziel-Thema verschieben und dieses Thema dorthin weiterleiten?'))return;const result=await act('moderate',{mode:'merge-thread',thread_id:t.id,target_thread_id:input.value,reason:reason.value});m.close();await navigate('thread',result.thread_id);})));
    }
    if(cfg.banner){
      const hero=el('header','forum-thread-hero'),icon=el('span','ft-hero-icon','●'),copy=el('div','ft-hero-copy'),meta=el('div','ft-thread-meta');
      meta.append(el('span','',t.author_name||'Manager'),el('span','','◷ '+date(t.created_at)),el('span','','♧ '+count(t.reply_count)+' Antworten'),el('span','','◉ '+count(t.views)+' Aufrufe'));
      const states=el('div','ft-thread-status');
      [[t.status==='locked','Geschlossen','muted'],[+t.is_pinned,'Angepinnt','red'],[+t.is_solved,'Gelöst','green']].forEach(([on,label,color])=>{if(on)states.append(el('span',color,label));});
      if(t.status==='open')states.append(el('span','green','Offen'));
      copy.append(el('h1','',t.title),meta,states);hero.append(icon,copy,actions);page.append(hero);
    }else page.append(el('h1','ft-simple-title',t.title),actions);
    function pagination(bottom=false){
      const bar=el('nav','ft-thread-pagination'+(bottom?' is-bottom':''));bar.setAttribute('aria-label',bottom?'Beitragsseiten unten':'Beitragsseiten oben');
      const jump=el('div','ft-thread-jumps');jump.append(button('Erster ungelesener Beitrag','',()=>go({target:'unread'})),button('Letzter Beitrag','',()=>go({target:'last'})));
      if(moderator)jump.append(button(data.include_deleted?'Gelöschte ausblenden':'Gelöschte Beiträge','',()=>go({include_deleted:data.include_deleted?0:1})));
      const controls=el('div','ft-page-controls'),active=data.page_no||1,pages=data.pages||1;
      const add=(n,label)=>{const b=button(label||String(n),!label&&n===active?'active':'',()=>go({page_no:n,include_deleted:data.include_deleted?1:0}));if(!label&&n===active)b.setAttribute('aria-current','page');controls.append(b);};
      add(Math.max(1,active-1),'‹');for(let n=Math.max(1,active-2);n<=Math.min(pages,active+2);n++)add(n);add(Math.min(pages,active+1),'›');
      const select=el('select');select.setAttribute('aria-label',bottom?'Beiträge pro Seite unten':'Beiträge pro Seite');[10,15,20,30,50].forEach(n=>{const o=el('option','',String(n));o.value=n;o.selected=n===(data.per_page||15);select.append(o);});select.onchange=()=>go({per_page:select.value});controls.prepend(el('span','','Seite '+active+' / '+pages),select);
      bar.append(jump,controls);return bar;
    }
    if(cfg.pagination)page.append(pagination());
    let replyEditor;
    function replyTo(post,quote=false){
      if(!replyEditor){tell('In diesem Thema sind keine Antworten möglich.');return;}
      if(quote){const selection=window.getSelection(),selected=selection?.toString();const source=selected&&document.getElementById('forum-post-'+post.id)?.contains(selection.anchorNode)?selected:post.body;replyEditor.insertQuote(post.author_name||'Manager',source,post.id,t.id);}
      replyEditor.replyId=post.id;replyEditor.focus();
    }
    const posts=el('div','ft-post-list');
    (data.posts||[]).forEach(post=>{
      const article=el('article','forum-post ft-post'+(!cfg.author?' without-author':'')+(+post.deleted_at?' is-deleted':''));article.id='forum-post-'+post.id;
      const author=el('aside','forum-post__author');
      if(cfg.crest)author.append(avatar(post.club_picture));
      const name=el('a','ft-author-name',post.author_name||'Manager');name.href=profile(post.user_id);name.target='_blank';name.rel='noopener';author.append(name);
      if(cfg.role){const role=el('span','ft-author-role',post.author_role||'Manager');if(/^#[0-9a-f]{6}$/i.test(post.author_role_color||''))role.style.setProperty('--role-color',post.author_role_color);author.append(role);}
      if(post.club_name){const club=el('a','ft-author-club',post.club_name);club.href=profile(post.club_id,'club');club.target='_blank';club.rel='noopener';author.append(club);}
      if(cfg.online&&post.online)author.append(el('span','ft-online','● Online'));
      if(cfg.post_count)author.append(el('small','ft-author-count','♧ '+count(post.author_posts)+' Beiträge'));
      if(cfg.since)author.append(el('small','ft-author-since','▦ Mitglied seit '+(post.author_since?new Date(+post.author_since*1000).toLocaleDateString('de-DE'):'—')));
      if(cfg.author)article.append(author);
      const content=el('div','forum-post__content'),header=el('header','ft-post-meta');header.append(el('time','',date(post.created_at)));
      if(cfg.numbers){const link=button('#'+(post.number||post.id),'ft-post-number',()=>copyPost(post));link.title='Beitragslink kopieren';header.append(link);}
      const body=el('div','forum-post__body');body.innerHTML=post.rmd_report_html|| (window.KonzeptForumBBCode?window.KonzeptForumBBCode.html(post.body,{root,mentions:post.mention_users||{},attachments:post.attachments||[],smileys:data.smileys||[],convert_smileys:post.convert_smileys!==false}):markup(post.body));
      if(post.signature)body.append(el('aside','fe-signature',post.signature));
      content.append(header);if(+post.deleted_at)content.append(el('p','ft-deleted-label','Ausgeblendeter Beitrag – nur für Moderatoren sichtbar.'));
      content.append(body);
      if(post.poll){
        const poll=el('section','forum-poll ft-poll');poll.append(el('strong','',post.poll.question));
        (post.poll.options||[]).forEach(option=>{const label=el('label'),input=el('input');input.type=+post.poll.allow_multiple?'checkbox':'radio';input.name='poll-'+post.poll.id;input.value=option.id;input.checked=(post.poll.own_votes||[]).map(Number).includes(Number(option.id));input.disabled=!!post.poll.closed||(!+post.poll.allow_change&&!!post.poll.own_votes?.length);label.append(input,el('span','',option.label+(post.poll.show_results?' · '+Number(option.votes||0)+' Stimmen':'')));poll.append(label);});
        if(!post.poll.closed&&(+post.poll.allow_change||!post.poll.own_votes?.length))poll.append(button('Abstimmen','',run(async()=>{const selected=Array.from(poll.querySelectorAll('input:checked')).map(n=>n.value);if(!selected.length){tell('Bitte eine Antwort auswählen.');return;}await act('vote-poll',{poll_id:post.poll.id,option_ids:selected});await refresh();})));
        else poll.append(el('small','',post.poll.closed?'Umfrage beendet.':'Deine Stimme wurde gespeichert.'));
        if(post.poll.public_results&&post.poll.voters?.length)poll.append(el('small','',post.poll.voters.map(u=>u.nick+' → '+(post.poll.options.find(o=>+o.id===+u.option_id)?.label||'')).join(', ')));
        if(post.poll.can_close&&!post.poll.closed)poll.append(button('Umfrage schließen','',run(async()=>{await act('close-poll',{poll_id:post.poll.id});await refresh();})));
        content.append(poll);
      }
      if(post.attachments?.length){const gallery=el('div','ft-post-attachments');post.attachments.forEach(file=>{if(new RegExp('\\[attach=(?:"|\x27)?'+Number(file.id)+'(?:"|\x27)?(?:\\s|\\])','i').test(post.body))return;const link=el('a');link.href=root+(file.url||'/community-forum-file.php?id='+Number(file.id));link.target='_blank';link.rel='noopener';if((file.mime||file.mime_type||'image/').startsWith('image/')){const img=el('img');img.src=root+(file.thumbnail||file.url||'/community-forum-file.php?id='+Number(file.id));img.alt=file.name||file.original_name||'Anhang';img.loading='lazy';link.append(img);}else link.textContent='📎 '+(file.name||file.original_name||'Datei');gallery.append(link);});content.append(gallery);}
      const toolbar=el('footer','forum-post__actions'),reactionBar=el('div','ft-reactions'),postActions=el('div','ft-post-buttons');
      if(cfg.reactions&&!+post.deleted_at){
        for(const key of cfg.enabled_reactions||[]){const existing=(post.reactions||[]).find(r=>r.reaction===key),r=button(symbols[key]+(existing?' '+count(existing.amount):''),'ft-reaction'+(+existing?.selected?' selected':''),run(async()=>{await act('react',{post_id:post.id,reaction:key,remove:+existing?.selected?1:0});await refresh();}));r.setAttribute('aria-label','Reaktion '+key);r.setAttribute('aria-pressed',String(!!+existing?.selected));reactionBar.append(r);}
      }
      if(canReply&&!+post.deleted_at){if(cfg.quote)postActions.append(button('❞ Zitieren','',()=>replyTo(post,true)));postActions.append(button('↶ Antworten','',()=>replyTo(post)));}
      if(cfg.report&&!+post.deleted_at)postActions.append(button('⚠ Melden','',()=>reportPost(post)));
      const more=el('details','ft-more'),summary=el('summary','','•••'),menu=el('div','ft-more-menu');summary.setAttribute('aria-label','Weitere Beitragsaktionen');more.append(summary);
      menu.append(button('Beitragslink kopieren','',()=>copyPost(post)));
      if(cfg.reactions)menu.append(button('Reagierende Manager','',run(async()=>{const result=await api('state',{view:'reaction-users',post_id:post.id}),m=modal('Reaktionen');if(!result.users?.length)m.box.append(el('p','','Noch keine Reaktionen.'));for(const user of result.users||[])m.box.append(el('p','',(symbols[user.reaction]||'')+' '+user.nick));})));
      if(post.can_edit&&!+post.deleted_at)menu.append(button('Bearbeiten','',()=>editPost(post)));
      if(post.can_delete&&!+post.deleted_at)menu.append(button('Ausblenden / Löschen','',run(async()=>{if(!confirm('Beitrag ausblenden? Der Inhalt bleibt zur Wiederherstellung erhalten.'))return;await act('delete-post',{post_id:post.id});await refresh();})));
      if(moderator){if(+post.deleted_at)menu.append(button('Wiederherstellen','',run(async()=>{await act('moderate',{mode:'restore-post',post_id:post.id,thread_id:t.id});await refresh();})));menu.append(button('Verwarnen','',()=>warn(post)));}
      more.append(menu);postActions.append(more);toolbar.append(reactionBar,postActions);content.append(toolbar);article.append(content);posts.append(article);
    });
    if(!(data.posts||[]).length)posts.append(el('p','ft-empty','Keine sichtbaren Beiträge auf dieser Seite.'));
    page.append(posts);
    if(cfg.pagination&&(data.pages||1)>1)page.append(pagination(true));
    function editPost(post){
      if(window.KonzeptForumEditor){const m=modal('Beitrag bearbeiten');m.box.classList.add('fe-edit-modal');const editor=window.KonzeptForumEditor.mount({api,act,upload:ctx.upload,root,uid:data.uid,kind:'edit',boardId:t.board_id,threadId:t.id,postId:post.id,body:post.body,onSubmit:async values=>{await act('edit-post',{post_id:post.id,...values});m.close();await refresh();}});m.box.append(editor.element);return;}
      const m=modal('Beitrag bearbeiten'),input=el('textarea');input.value=post.body;input.maxLength=cfg.max_length;input.rows=10;
      m.box.append(input,button('Änderungen speichern','ft-primary',run(async()=>{await act('edit-post',{post_id:post.id,body:input.value});m.close();await refresh();})));input.focus();
    }
    function reportPost(post){
      const m=modal('Beitrag melden'),reason=el('select'),detail=el('textarea');
      [['rules','Regelverstoß'],['insult','Beleidigung'],['spam','Spam'],['advertising','Werbung'],['other','Sonstiges']].forEach(([key,label])=>{const option=el('option','',label);option.value=key;reason.append(option);});
      detail.placeholder='Optionaler Kommentar';detail.maxLength=500;m.box.append(reason,detail,button('Meldung senden','ft-primary',run(async()=>{await act('report',{post_id:post.id,reason:reason.value,detail:detail.value});m.close();tell('Die Meldung wurde an die Moderation gesendet.');})));
    }
    function warn(post){const m=modal('Manager verwarnen'),reason=el('textarea');reason.placeholder='Begründung (erforderlich)';reason.maxLength=500;m.box.append(reason,button('Verwarnung protokollieren','ft-primary',run(async()=>{await act('moderate',{mode:'warn',thread_id:t.id,post_id:post.id,reason:reason.value});m.close();tell('Verwarnung gespeichert.');})));}
    if(canReply&&cfg.quick_reply){replyEditor=makeEditor();page.append(replyEditor.element);}else page.append(el('p','ft-empty',canReply?'Die Schnellantwort ist deaktiviert.':'Dieses Thema ist geschlossen oder du besitzt keine Antwortberechtigung.'));
    main.append(page);
    function makeEditor(){return window.KonzeptForumEditor.mount({api,act,upload:ctx.upload,root,uid:data.uid,kind:'reply',boardId:t.board_id,threadId:t.id,onSubmit:async values=>{const result=await act('reply',{thread_id:t.id,...values});await go({post_id:result.post_id,target:'last'});}});}
  }
  window.KonzeptForumThread={render,markup,serialize};
})();
