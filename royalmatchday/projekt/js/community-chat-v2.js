(() => {
 'use strict';
 const host=document.getElementById('community-chat');if(!host)return;
 const root=host.dataset.root||'',quick=document.getElementById('community-quick'),emoji={like:'👍',heart:'❤️',laugh:'😂',fire:'🔥',hundred:'💯',clap:'👏',wow:'😮',sad:'😢',football:'⚽',trophy:'🏆',eyes:'👀'};
 const n=(tag,cls='',text)=>{const e=document.createElement(tag);e.className=cls;if(text!==undefined)e.textContent=text;return e;};
 const b=(text,label,fn,cls='')=>{const e=n('button',cls,text);e.type='button';e.title=label;e.setAttribute('aria-label',label);e.onclick=fn;return e;};
 const store={get(k,f){try{return JSON.parse(localStorage.getItem('kfm-chat-'+k))??f;}catch{return f;}},set(k,v){try{localStorage.setItem('kfm-chat-'+k,JSON.stringify(v));}catch{}}};
 function glyph(el,name){const paths={chat:['M21 11.5a8.5 8.5 0 0 1-8.5 8.5H5l-3 2v-7.5A8.5 8.5 0 0 1 10.5 6H16a5 5 0 0 1 5 5.5Z'],bell:['M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9','M10 21h4'],pin:['m8 3 8 0-1 6 4 4H5l4-4-1-6','M12 13v9'],users:['M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2','M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8','M17 4a4 4 0 0 1 0 8','M22 21v-2a4 4 0 0 0-3-3.87'],image:['M3 3h18v18H3z','m3 17 6-6 4 4 3-3 5 5','M16 7h.01'],file:['m21 11-8 8a5 5 0 0 1-7-7L16 2a3 3 0 0 1 4 4L10 16a1 1 0 0 1-2-2l9-9'],search:['M10.5 18a7.5 7.5 0 1 0 0-15 7.5 7.5 0 0 0 0 15','m16 16 6 6'],send:['m22 2-7 20-4-9-9-4 20-7Z','M22 2 11 13']};const svg=document.createElementNS('http://www.w3.org/2000/svg','svg');svg.setAttribute('viewBox','0 0 24 24');svg.setAttribute('aria-hidden','true');svg.setAttribute('fill','none');svg.setAttribute('stroke','currentColor');svg.setAttribute('stroke-width','1.7');svg.setAttribute('stroke-linecap','round');svg.setAttribute('stroke-linejoin','round');svg.style.width='1em';svg.style.height='1em';for(const d of paths[name]||paths.chat){const p=document.createElementNS(svg.namespaceURI,'path');p.setAttribute('d',d);svg.append(p);}el.replaceChildren(svg);}
 let channel=store.get('channel','chat'),data=null,csrf='',opened=false,loading=false,view='channel',query='',history=[],editId=0,replyId=0,files=[],mentions=[],lastFocus,reading=false,signature='',switching=true,mentionTimer;
 let prefs={sound:false,highlight:true,compact:false,avatars:true,links:true,autoscroll:true,mention_notify:true,collapsed:[]};
 async function api(action,values={},file,retry=true){let url=root+'/community-chat.php',opts={credentials:'same-origin'};if(action==='state')url+='?'+new URLSearchParams({channel,view,q:query,...values});else{opts.method='POST';opts.body=file?new FormData():new URLSearchParams();for(const[k,v]of Object.entries({action,csrf,channel,...values}))opts.body.append(k,v);if(file)opts.body.append('file',file);}const r=await fetch(url,opts),d=await r.json();if(d.csrf)csrf=d.csrf;if(r.status===403&&retry&&action!=='state'&&d.csrf)return api(action,values,file,false);if(!r.ok||d.error)throw Error(d.error||'Chat nicht verfügbar.');return d;}
 const launcher=n('div','community-launcher ftg-topbar-tool'),launch=b('☏','Community Chat öffnen',open),badge=n('b','community-badge');badge.hidden=true;launch.append(badge);launcher.append(launch,n('span','','Chat'));(document.getElementById('ftgTopbarTools')||host).append(launcher);launcher.onclick=e=>{if(!e.target.closest('button'))open();};
 const overlay=n('div','community-overlay');overlay.hidden=true;const dialog=n('section','community-dialog cc2');dialog.role='dialog';dialog.setAttribute('aria-modal','true');dialog.setAttribute('aria-label','Community Chat');overlay.append(dialog);host.append(overlay);
 const header=n('header','community-header'),brand=n('div','cc-brand'),brandCopy=n('div');brandCopy.append(n('b','','ROYAL MATCHDAY'),n('small','','COMMUNITY CHAT'));brand.append(n('span','cc-brand-icon','☏'),brandCopy);
 const search=n('form','cc-search'),searchInput=n('input');searchInput.placeholder='Nach Nachricht, Benutzer oder Kanal suchen …';searchInput.setAttribute('aria-label','Chat durchsuchen');const searchButton=b('⌕','Suche starten',()=>{});searchButton.type='submit';search.append(searchInput,searchButton);search.onsubmit=e=>{e.preventDefault();query=searchInput.value.trim();if(query)go('search');};
 const closeButton=b('×','Chat schließen',close,'cc-close');header.append(brand,search,b('−','Chat minimieren',close),b('□','Chat maximieren',()=>{dialog.classList.toggle('is-max');saveWindow();}),closeButton);dialog.append(header);
 const notice=n('p','community-notice');notice.role='status';notice.hidden=true;dialog.append(notice);const grid=n('div','community-grid'),left=n('aside','community-left'),middle=n('main','community-main'),right=n('aside','community-members');grid.append(left,middle,right);dialog.append(grid);
 const sideHead=n('div','cc-side-head'),sideCopy=n('div');sideCopy.append(n('b','','Community Chat'),n('small','','Austausch, Support und mehr'));sideHead.append(n('span','cc-side-icon','☏'),sideCopy,n('i','cc-status'),b('×','Kanäle schließen',()=>togglePanel('none'),'cc-channels-close'));left.append(sideHead);
 const personal=n('nav','cc-personal');for(const[v,s,label]of[['overview','⌂','Übersicht'],['unread','✉','Ungelesene Nachrichten'],['mentions','@','Erwähnungen'],['bookmarks','♧','Lesezeichen'],['settings','⚙','Chat-Einstellungen']]){const el=b('',label,()=>v==='settings'?settings():go(v));el.dataset.view=v;el.append(n('span','cc-nav-icon',s),n('span','',label));if(v==='unread'){const count=n('b','cc-unread-count');count.hidden=true;el.append(count);}personal.append(el);}left.append(personal);
 const channelHeading=n('div','cc-channel-heading');channelHeading.append(n('b','','Kanäle'));const adminLink=n('a','','+');adminLink.href=root+'/admin/index.php?site=community-chat-admin&tab=channels';adminLink.target='_blank';adminLink.rel='noopener';adminLink.title='Kanalverwaltung im AdminCenter';adminLink.hidden=true;channelHeading.append(adminLink);const tabs=n('nav','cc-channels');left.append(channelHeading,tabs);
 const channelHead=n('header','cc-channel-head'),channelIcon=n('span','cc-channel-icon','#'),channelCopy=n('div','cc-channel-copy'),title=n('h3'),description=n('small');channelCopy.append(title,description);channelHead.append(b('☰','Kanäle anzeigen',()=>togglePanel('channels'),'cc-mobile-nav'),channelIcon,channelCopy,b('♧','Kanal beobachten',()=>act('watch',{enabled:data?.watched?0:1})),b('⚑','Angeheftete Nachrichten',()=>go(view==='pins'?'channel':'pins')),b('♟','Mitglieder anzeigen',()=>togglePanel('members')),b('•••','Kanalaktionen',channelMenu));middle.append(channelHead);
 const messages=n('div','community-messages');messages.setAttribute('aria-label','Chat-Nachrichten');messages.setAttribute('role','log');middle.append(messages);const newButton=b('↓ Neue Nachrichten','Zu neuen Nachrichten springen',()=>{messages.scrollTop=messages.scrollHeight;newButton.hidden=true;markRead();},'cc-new');newButton.hidden=true;middle.append(newButton);
 const replyBar=n('div','cc-replybar');replyBar.hidden=true;middle.append(replyBar);const uploadList=n('div','cc-upload-list');uploadList.hidden=true;middle.append(uploadList);
 const compose=n('form','community-compose'),input=n('textarea');input.rows=1;input.disabled=true;input.maxLength=2000;input.placeholder='Nachricht schreiben …';input.setAttribute('aria-label','Nachricht schreiben');const uploadButton=b('▧','Bild hochladen',()=>chooseFile('image/*')),attachButton=b('♧','Datei anhängen',()=>chooseFile()),send=b('➤','Nachricht senden',()=>{});send.type='submit';const picker=n('div','community-picker');picker.hidden=true;compose.append(b('+','Anhänge und Werkzeuge',toolMenu),input,b('Aa','Formatierung',formatMenu),b('☺','Emoji auswählen',emojiMenu),uploadButton,attachButton,send,picker);middle.append(compose);
 const fileInput=n('input');fileInput.type='file';fileInput.multiple=true;fileInput.hidden=true;host.append(fileInput);fileInput.onchange=()=>{uploadFiles([...fileInput.files]);fileInput.value='';};
 function notify(text){notice.textContent=text;notice.hidden=!text;}
 function chooseFile(accept){fileInput.accept=accept||'.png,.jpg,.jpeg,.gif,.webp,.pdf,.txt';fileInput.click();}
 function setPicker(items,mention=false){picker.replaceChildren(...items);picker.hidden=false;picker.dataset.mentions=mention?'1':'0';}
 function insert(text){input.setRangeText(text,input.selectionStart,input.selectionEnd,'end');input.focus();picker.hidden=true;saveDraft();}
 function emojiMenu(){setPicker(['😀','😁','😂','😊','😉','😍','😎','😢','😮','😡','👍','👎','❤️','🔥','💯','👏','👀','⚽','🥅','🏆','🥇','🎉','🙌','💡','🚩','🟨','🟥','🤝'].map(s=>b(s,s,()=>insert(s))));}
 function formatMenu(){setPicker([n('small','','Enter sendet · Umschalt+Enter erzeugt einen Zeilenumbruch.'),...Object.entries({'Fett':'**','Kursiv':'*','Code':'`'}).map(([label,mark])=>b(label,label,()=>insert(mark+(input.value.slice(input.selectionStart,input.selectionEnd)||'Text')+mark))),b('@ Erwähnung','Manager erwähnen',()=>insert('@'))]);}
 function toolMenu(){setPicker([b('Bild hochladen','Bild hochladen',()=>chooseFile('image/*')),b('Datei anhängen','Datei anhängen',()=>chooseFile()),b('Formatierung','Formatierung',formatMenu),b('Umfrage','Umfrage erstellen',pollDialog)]);}
 async function uploadFiles(selected){if(!data?.can_upload){notify('Uploads sind in diesem Kanal nicht erlaubt.');return;}for(const file of selected){if(files.length>=Number(data.config.max_files||10)){notify('Maximale Zahl von Anhängen erreicht.');break;}notify('Datei wird hochgeladen: '+file.name);try{const r=await uploadFile(file);files.push(r.attachment);drawFiles();notify('');}catch(e){notify(e.message);}}}
 function uploadFile(file){return new Promise((resolve,reject)=>{const payload=new FormData();for(const[k,v]of Object.entries({action:'upload',csrf,channel}))payload.append(k,v);payload.append('file',file);const xhr=new XMLHttpRequest();xhr.open('POST',root+'/community-chat.php');xhr.withCredentials=true;xhr.upload.onprogress=e=>{if(e.lengthComputable)notify(file.name+' · '+Math.round(e.loaded/e.total*100)+' %');};xhr.onerror=()=>reject(Error('Upload-Verbindung unterbrochen.'));xhr.onload=async()=>{try{const d=JSON.parse(xhr.responseText);if(d.csrf)csrf=d.csrf;if(xhr.status===403&&d.csrf){resolve(await api('upload',{},file,false));return;}if(xhr.status<200||xhr.status>=300||d.error)throw Error(d.error||'Upload fehlgeschlagen.');resolve(d);}catch(e){reject(e);}};xhr.send(payload);});}
 function drawFiles(){uploadList.replaceChildren();uploadList.hidden=!files.length;for(const f of files)uploadList.append(b('♧ '+f.original_name+' ×','Anhang entfernen',async()=>{try{await api('remove-attachment',{id:f.id});files=files.filter(x=>x.id!==f.id);drawFiles();}catch(e){notify(e.message);}}));}
 input.addEventListener('paste',e=>{if(e.clipboardData.files.length){e.preventDefault();uploadFiles([...e.clipboardData.files]);}});for(const target of[input,messages]){target.addEventListener('dragover',e=>e.preventDefault());target.addEventListener('drop',e=>{e.preventDefault();uploadFiles([...e.dataTransfer.files]);});}
 input.onkeydown=e=>{if(e.key==='Escape'){picker.hidden=true;return;}if(e.key==='Enter'&&!e.shiftKey&&!e.isComposing){e.preventDefault();if(!picker.hidden&&picker.dataset.mentions==='1')picker.querySelector('button')?.click();else compose.requestSubmit();}};
 let mentionSequence=0;input.oninput=()=>{saveDraft();input.style.height='auto';input.style.height=Math.min(120,input.scrollHeight)+'px';clearTimeout(mentionTimer);const m=input.value.slice(0,input.selectionStart).match(/(?:^|\s)@([\p{L}\p{N}_-]{1,50})$/u),seq=++mentionSequence;if(!m||!data?.can_mention){picker.hidden=true;return;}mentionTimer=setTimeout(async()=>{try{const r=await api('mentions',{q:m[1]});if(seq!==mentionSequence)return;setPicker(r.users.map(u=>b('@'+u.name,'Manager '+u.name+' erwähnen',()=>{const end=input.selectionStart;input.setRangeText('@'+u.name+' ',end-m[1].length-1,end,'end');mentions.push(Number(u.id));picker.hidden=true;input.focus();saveDraft();})),true);if(!r.users.length)picker.hidden=true;}catch(e){notify(e.message);}},200);};
 compose.onsubmit=async e=>{e.preventDefault();if(!input.value.trim()&&!files.length)return;send.disabled=true;try{await api(editId?'edit':'post',{id:editId,text:input.value,reply_to:replyId,attachments:JSON.stringify(files.map(f=>f.id)),mentions:JSON.stringify(mentions)});input.value='';store.set('draft-'+data.uid+'-'+channel,null);cancelReply();files=[];mentions=[];drawFiles();signature='';notify('');await refresh();messages.scrollTop=messages.scrollHeight;}catch(e){notify(e.message);}finally{send.disabled=false;}};
 function saveDraft(){if(data&&!editId)store.set('draft-'+data.uid+'-'+channel,{text:input.value,mentions});}
 function restoreDraft(){const d=store.get('draft-'+data.uid+'-'+channel,null);input.value=d?.text||'';mentions=d?.mentions||[];}
 function cancelReply(){editId=replyId=0;replyBar.hidden=true;input.value='';send.textContent='➤';}
 function reply(m,quote=false){go('channel',m.channel,false);replyId=Number(m.id);editId=0;replyBar.replaceChildren(n('span','','Antwort auf '+m.user_name),b('×','Antwort abbrechen',cancelReply));replyBar.hidden=false;if(quote)input.value='> '+m.user_name+': '+m.message.replace(/\n/g,'\n> ')+'\n\n';input.focus();}
 function edit(m){go('channel',m.channel,false);editId=m.id;replyId=0;input.value=m.message;mentions=(m.mentions||[]).map(x=>Number(x.id));replyBar.replaceChildren(n('span','','Nachricht bearbeiten'),b('×','Bearbeitung abbrechen',()=>{cancelReply();restoreDraft();}));replyBar.hidden=false;send.textContent='✓';input.focus();}
 async function act(action,values){try{await api(action,values);signature='';await refresh();return true;}catch(e){notify(e.message);return false;}}
 function crest(picture){const el=n('span','community-crest');if(picture){const img=n('img');img.src=root+'/uploads/club/'+encodeURIComponent(picture);img.alt='Vereinswappen';img.onerror=()=>{el.textContent='♟';};el.append(img);}else el.textContent='♟';return el;}
 function profile(p){const shade=n('div','cc-modal'),card=n('section','cc-profile');card.append(b('×','Profilkarte schließen',()=>shade.remove()),crest(p.picture||p.club_picture),n('h3','',p.name||p.user_name),n('p','',p.club||p.club_name||'Vereinslos'),n('p','',p.role||'Manager'));const status=data.online.find(x=>Number(x.id)===Number(p.id||p.user_id));card.append(n('p','cc-profile-status',status?(status.away?'● Abwesend':'● Online'):'● Offline'));const a=n('a','','Managerprofil öffnen');a.href=root+'/?page=user&id='+(p.id||p.user_id);card.append(a,b('@ Erwähnen','Manager erwähnen',()=>{insert('@'+(p.name||p.user_name)+' ');mentions.push(Number(p.id||p.user_id));shade.remove();}),b('Manager blockieren','Manager blockieren',async()=>{await act('ignore',{id:p.id||p.user_id});shade.remove();}));shade.append(card);dialog.append(shade);}
 function formatted(text,mentionList=[]){const out=n('div','cc-text'),pattern=/(https?:\/\/[^\s<>]+|\*\*[^*\n]+\*\*|\*[^*\n]+\*|`[^`\n]+`|@[\p{L}\p{N}_-]+)/gu;let offset=0;for(const m of matchingTokens(text,pattern,mentionList)){out.append(document.createTextNode(text.slice(offset,m.index)));const s=m[0];let el;if(s.startsWith('http')&&prefs.links){el=n('a','',s);el.href=s;el.target='_blank';el.rel='noopener noreferrer';}else if(s.startsWith('**'))el=n('strong','',s.slice(2,-2));else if(s.startsWith('*'))el=n('em','',s.slice(1,-1));else if(s.startsWith('`'))el=n('code','',s.slice(1,-1));else{const user=mentionList.find(x=>('@'+(x.original_name||x.nick)).toLocaleLowerCase()===s.toLocaleLowerCase()||('@'+x.nick).toLocaleLowerCase()===s.toLocaleLowerCase());el=n(user?'a':'span',s.startsWith('@')?'cc-mention':'',s);if(user){el.href=root+'/?page=user&id='+user.id;el.textContent='@'+user.nick;}}out.append(el);offset=m.index+s.length;}out.append(document.createTextNode(text.slice(offset)));return out;}
 function matchingTokens(text,pattern,users){const aliases=users.map(u=>'@'+(u.original_name||u.nick)).filter(s=>s.length>1&&text.includes(s)).slice(0,20).sort((a,b)=>b.length-a.length);if(!aliases.length)return text.matchAll(pattern);const escaped=aliases.map(s=>s.replace(/[.*+?^${}()|[\]\\]/g,'\\$&'));return text.matchAll(new RegExp(escaped.join('|')+'|'+pattern.source,'gu'));}
 async function copy(text){try{await navigator.clipboard.writeText(text);notify('Kopiert.');}catch{notify('Kopieren nicht verfügbar.');}}
 function messageMenu(m){const menu=n('details','community-message-menu');menu.append(n('summary','','•••'));const add=(text,fn)=>menu.append(b(text,text,()=>{menu.open=false;fn();}));add('Antworten',()=>reply(m));add('Zitieren',()=>reply(m,true));add('Nachricht kopieren',()=>copy(m.message));add('Nachrichtenlink kopieren',()=>copy(location.origin+location.pathname+'?page=home#chat-channel='+encodeURIComponent(m.channel)+'&chat-message='+m.id));add(m.bookmarked?'Lesezeichen entfernen':'Lesezeichen setzen',()=>act('bookmark',{id:m.id,remove:m.bookmarked?1:0}));if(m.can_edit)add('Bearbeiten',()=>edit(m));if(m.can_delete)add('Löschen',()=>{if(confirm('Diese Nachricht ausblenden?'))act('delete',{id:m.id});});add('Melden',()=>{const reason=prompt('Warum möchtest du diese Nachricht melden?');if(reason)act('report',{id:m.id,reason});});if(m.can_moderate){add(m.pinned?'Pin entfernen':'Anheften',()=>act('pin',{id:m.id,remove:m.pinned?1:0}));add('Verschieben',()=>{const destination=prompt('Zielkanal-Slug');if(destination)act('move',{id:m.id,destination});});for(const[action,label]of[['warn','Verwarnen'],['mute','Stummschalten']])add(label,()=>{const reason=prompt('Begründung');if(reason)act(action,{id:m.user_id,reason,duration:3600});});}return menu;}
 function reportTask(m){
  const t=m.report_task,row=n('article','community-message cc-report-task');row.id='chat-message-'+m.id;
  const card=n('div','cc-report-card'),head=n('header','cc-report-head'),intro=n('div');
  if(t.logo){const img=n('img');img.src=t.logo;img.alt=t.competition;img.loading='lazy';head.append(img);}
  intro.append(n('strong','','RMD | Wettbewerbsservice'),n('small','','Intern · Ligaleitung · Systemnachricht'));head.append(intro,n('span','cc-report-system','System'));card.append(head);
  card.append(n('p','cc-report-mention','@'+(t.editor||'Ligaleitung')),n('h3','',(t.kind==='review'?'Nachbericht':'Vorbericht')+' – '+t.competition+' | '+t.round.replace('md:','')+'. Spieltag'));
  const status=t.complete?(t.origin==='automated'?'Automatisch veröffentlicht':(t.publisher?t.publisher+' hat den Bericht veröffentlicht.':'Manuell veröffentlicht')):t.news?'Forumveröffentlichung ausstehend':t.decision==='auto'?'Automatische Erstellung beauftragt':t.draft?'Vom Ligaleiter übernommen':t.error?'Veröffentlichung ausstehend':'Möchtest du den Bericht selbst erstellen oder soll das System übernehmen?';card.append(n('p','',status));
  if(t.error&&!t.complete)card.append(n('p','cc-report-error',t.error));
  const dates=n('div','cc-report-dates'),format=value=>new Date(Number(value)*1000).toLocaleString('de-DE',{dateStyle:'medium',timeStyle:'short'});
  for(const [label,value]of[[t.kind==='review'?'Spieltag beendet':'Erster Anstoß',t.event_at],['Veröffentlichungsfrist',t.deadline]]){const col=n('div');col.append(n('small','',label),n('strong','',format(value)));dates.append(col);}card.append(dates);
  if(!t.news){const meter=n('div','cc-report-meter'),left=n('strong','',''),bar=n('progress');bar.max=t.kind==='review'?43200:86400;const tick=()=>{const seconds=Math.max(0,Number(t.deadline)-Date.now()/1000);left.textContent=Math.floor(seconds/3600)+':'+String(Math.floor(seconds%3600/60)).padStart(2,'0')+' Std.';bar.value=Math.min(bar.max,seconds);};tick();meter.append(n('span','','Verbleibende Bearbeitungszeit'),left,bar);card.append(meter);const timer=setInterval(()=>{if(!row.isConnected)clearInterval(timer);else tick();},1000);}
  const actions=n('div','cc-report-actions');
  const perform=async decision=>{if(decision==='auto'&&t.draft&&!confirm('Der vorhandene Entwurf bleibt gespeichert. Bericht an die automatische Redaktion übergeben?'))return;for(const btn of actions.querySelectorAll('button'))btn.disabled=true;try{const result=await api('report-task',{id:m.id,decision});if(result.url){location.href=result.url;return;}signature='';await refresh();}catch(e){notify(e.message);}finally{for(const btn of actions.querySelectorAll('button'))btn.disabled=false;}};
  if(t.can_act&&t.decision!=='auto'){
   actions.append(b(t.draft?'Bericht bearbeiten':'Bericht selbst erstellen','Bericht bearbeiten',()=>perform('manual'),'cc-report-primary'),b(t.draft?'An das System übergeben':'Automatisch erstellen lassen','Automatisch erstellen lassen',()=>perform('auto')),b('Bericht öffnen','Bericht öffnen',()=>perform('open')));
  }
  if(t.news){const a=n('a','','Im Websoccer ansehen');a.href=root+'/?page=league-news-details&id='+Number(t.news);actions.append(a);}
  if(t.thread){const a=n('a','','Im Forum ansehen');a.href=root+'/?page=home#forum-topic='+Number(t.thread);actions.append(a);}card.append(actions);
  if(!t.news)card.append(n('small','cc-report-note','Bei ausbleibender Veröffentlichung übernimmt das System nach Ablauf der Frist.'));row.append(card);return row;
 }
 function renderMessage(m){if(m.report_task)return reportTask(m);const row=n('article','community-message');row.id='chat-message-'+m.id;if(prefs.highlight&&(m.mentions||[]).some(x=>Number(x.id)===Number(data.uid)))row.classList.add('mention');const avatar=b('','Profil von '+m.user_name,()=>profile({...m,id:m.user_id}),'cc-avatar');avatar.append(crest(m.club_picture));const body=n('div','community-body'),head=n('header'),author=b(m.user_name,'Profil von '+m.user_name,()=>profile({...m,id:m.user_id}),'cc-author'),role=n('span','cc-role',m.role||'Manager');role.style.setProperty('--role-color',m.role_color||'#1466C3');head.append(author,role,n('time','',new Date(Number(m.created_at)*1000).toLocaleString('de-DE',{day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit'})));if(m.updated_at>0)head.append(n('small','','Bearbeitet'));if(view!=='channel')head.append(b('#'+(data.channels.find(c=>c.slug===m.channel)?.name||m.channel),'Kanal öffnen',()=>go('channel',m.channel)));body.append(head);if(Number(m.reply_to)>0)body.append(b('↪ Antwort auf #'+m.reply_to,'Zur beantworteten Nachricht',()=>jump(m.channel,m.reply_to),'cc-reference'));body.append(formatted(m.message,m.mentions));forumCards(body,m.message);for(const f of m.attachments||[]){const a=n('a','cc-file');a.href=root+'/community-chat-file.php?id='+f.id;a.target='_blank';a.rel='noopener';if(f.mime_type.startsWith('image/')){const img=n('img');img.src=a.href;img.alt=f.original_name;img.loading='lazy';a.append(img);}else a.textContent='♧ '+f.original_name+' · '+Math.ceil(f.file_size/1024)+' KB';body.append(a);}if(m.poll)body.append(renderPoll(m.poll));
  const actions=n('div','community-reactions');if(m.can_react){for(const r of m.reactions||[]){const el=b((emoji[r.reaction]||r.reaction)+' '+r.count,'Reaktion '+r.reaction,()=>act('react',{id:m.id,reaction:r.reaction,remove:Number(r.selected)?1:0}));el.classList.toggle('selected',!!Number(r.selected));actions.append(el);}actions.append(b('☺+','Reaktion hinzufügen',()=>setPicker(Object.entries(emoji).filter(([key])=>!data.config.enabled_reactions||data.config.enabled_reactions.includes(key)).map(([key,s])=>b(s,s,()=>{act('react',{id:m.id,reaction:key,remove:(m.reactions||[]).some(r=>r.reaction===key&&Number(r.selected))?1:0});picker.hidden=true;})))));}actions.append(b('↪','Auf Nachricht antworten',()=>reply(m),'cc-reply-action'),messageMenu(m));body.append(actions);row.append(avatar,body);return row;}
 const forumPreviewCache=new Map();
 function forumCards(parent,text){if(!prefs.links)return;const seen=new Set();for(const token of text.match(/https?:\/\/[^\s<>]+/g)||[]){let url,id;try{url=new URL(token);if(url.origin!==location.origin)continue;id=Number(new URLSearchParams(url.hash.slice(1)).get('forum-topic')||url.searchParams.get('thread_id'));}catch{continue;}if(!id||seen.has(id)||seen.size>=3)continue;seen.add(id);const card=n('button','cc-forum-card');card.type='button';card.hidden=true;card.onclick=()=>{close();location.hash='forum-topic='+id;};parent.append(card);if(!forumPreviewCache.has(id))forumPreviewCache.set(id,fetch(root+'/community-forum.php?view=preview&id='+id,{credentials:'same-origin'}).then(r=>r.ok?r.json():null).catch(()=>null));forumPreviewCache.get(id).then(info=>{if(!info||info.error)return;card.replaceChildren(n('b','','☏ '+info.title),n('small','',info.board_title+' · '+info.reply_count+' Antworten'));card.hidden=false;});}}
 function drawChannels(){tabs.replaceChildren();const groups=new Map();for(const c of data.channels){if(!groups.has(c.category_id))groups.set(c.category_id,[]);groups.get(c.category_id).push(c);}for(const[id,rows]of groups){const group=n('section','cc-category'),count=rows.reduce((sum,c)=>sum+Number(data.counts.find(x=>x.channel===c.slug)?.count||0),0),collapsed=prefs.collapsed.includes(Number(id));const h=b((collapsed?'›':'⌄')+' '+(rows[0].category_icon||'')+' '+rows[0].category_name+(count?' · '+count:''),'Kategorie '+rows[0].category_name,async()=>{prefs.collapsed=collapsed?prefs.collapsed.filter(x=>x!==Number(id)):[...prefs.collapsed,Number(id)];drawChannels();await savePrefs();},'cc-category-title');h.setAttribute('aria-expanded',String(!collapsed));if(rows[0].category_color&&rows[0].category_color!=='#1466C3')h.style.setProperty('color',rows[0].category_color,'important');group.append(h);if(!collapsed)for(const c of rows){const el=b('',c.name,()=>go('channel',c.slug),'cc-channel');el.append(n('span','cc-nav-icon',c.icon||'#'),n('span','',c.name));if(c.icon==='☏')glyph(el.querySelector('.cc-nav-icon'),'chat');const amount=Number(data.counts.find(x=>x.channel===c.slug)?.count||0);if(amount)el.append(n('b','cc-count',amount>99?'99+':String(amount)));el.style.setProperty('--channel-color',c.color||'#1466C3');el.classList.toggle('active',c.slug===channel&&view==='channel');group.append(el);}tabs.append(group);}}
 function drawMembers(){right.replaceChildren();const head=n('header','cc-members-head');head.append(n('i','cc-status'),n('b','','Online ('+data.online.length+')'),b('×','Mitgliederliste schließen',()=>togglePanel('none'),'cc-panel-close'));right.append(head);let group;for(const p of data.online){if(group!==p.role){group=p.role;const h=n('h4','cc-role-heading',p.role+' — '+data.online.filter(x=>x.role===p.role).length);h.style.setProperty('color',p.role_color,'important');right.append(h);}const el=b('','Profil von '+p.name,()=>profile(p),'cc-member'),text=n('span');text.append(n('b','',p.name),n('small','',p.club||p.role));el.append(crest(p.picture),n('i','cc-status'+(p.away?' away':'')),text);right.append(el);}if(!data.online.length)right.append(n('p','community-empty','Aktuell keine aktiven Manager.'));right.append(b('♟ Alle Mitglieder anzeigen','Alle Mitglieder anzeigen',memberSearch,'cc-all-members'));}
 function render(){drawChannels();drawMembers();adminLink.hidden=!data.admin;const watchButton=channelHead.querySelector('[aria-label="Kanal beobachten"]');watchButton.classList.toggle('selected',!!data.watched);watchButton.setAttribute('aria-pressed',String(!!data.watched));const c=data.channels.find(c=>c.slug===channel);title.textContent=view==='channel'?(c?.name||channel):({overview:'Übersicht',unread:'Ungelesene Nachrichten',mentions:'Erwähnungen',bookmarks:'Lesezeichen',search:'Suchergebnisse',pins:'Angeheftete Nachrichten'}[view]||'Community Chat');description.textContent=view==='channel'?(c?.description||''):view==='search'?'Suche: '+query:'Nachrichten aus deinen freigegebenen Kanälen';if((c?.icon||'')==='☏')glyph(channelIcon,'chat');else channelIcon.textContent=c?.icon||'#';input.placeholder='Nachricht an #'+(c?.name||channel)+' schreiben …';input.maxLength=Number(data.config.max_length||2000);const canWrite=data.can_write&&!data.locks.some(x=>x.channel===channel&&Number(x.locked));compose.hidden=view!=='channel'||!canWrite;uploadButton.hidden=attachButton.hidden=!data.can_upload;input.disabled=!canWrite;dialog.classList.toggle('cc-compact',prefs.compact);dialog.classList.toggle('cc-no-avatars',!prefs.avatars);for(const el of personal.children)el.classList.toggle('active',el.dataset.view===view);const total=data.counts.reduce((sum,x)=>sum+Number(x.count),0);badge.textContent=total>99?'99+':String(total);badge.hidden=!total;const counter=personal.querySelector('.cc-unread-count');counter.textContent=total;counter.hidden=!total;
  const rows=[...new Map([...history,...data.messages].map(m=>[m.id,m])).values()].sort((a,b)=>Number(a.id)-Number(b.id)),sig=JSON.stringify({rows,view,live:data.live,compact:prefs.compact,avatars:prefs.avatars,links:prefs.links});if(sig!==signature){const atBottom=messages.scrollHeight-messages.scrollTop-messages.clientHeight<75,y=messages.scrollTop;messages.replaceChildren();if(rows.length>=Number(data.config.history)||history.length)messages.append(b('↑ Ältere Nachrichten','Ältere Nachrichten laden',async()=>{try{const old=await api('state',{before:rows[0].id}),height=messages.scrollHeight;history=[...old.messages,...rows];signature='';render();messages.scrollTop=messages.scrollHeight-height;}catch(e){notify(e.message);}},'cc-older'));if(channel==='live'&&view==='channel')drawLive();else rows.forEach(m=>{if(view==='channel'&&Number(data.first_unread_id)===Number(m.id))messages.append(n('div','cc-unread-divider','Neue Nachrichten'));messages.append(renderMessage(m));});if(!messages.children.length)messages.append(n('p','community-empty','Hier sind noch keine Nachrichten vorhanden.'));if(switching||(atBottom&&prefs.autoscroll)){messages.scrollTop=messages.scrollHeight;newButton.hidden=true;}else{messages.scrollTop=y;newButton.hidden=false;}signature=sig;}switching=false;if(opened)markRead();}
 function drawLive(){for(const event of data.live||[]){const el=n('article','cc-live-event'),link=n('a','','Öffnen →');link.href=event.url;el.append(n('small','',new Date(event.time*1000).toLocaleString('de-DE')),n('b','',event.title),n('p','',event.detail),link);messages.append(el);}}
 async function markRead(){if(reading||!opened||document.hidden||view!=='channel'||messages.scrollHeight-messages.scrollTop-messages.clientHeight>75)return;const last=data?.messages.at(-1);if(!last||!data.counts.some(x=>x.channel===channel&&Number(x.count)))return;reading=true;try{await api('read',{id:last.id});data.counts=data.counts.filter(x=>x.channel!==channel);drawChannels();}catch(e){notify(e.message);}finally{reading=false;}}
 messages.onscroll=()=>{if(messages.scrollHeight-messages.scrollTop-messages.clientHeight<75){newButton.hidden=true;markRead();}};
 async function refresh(){if(loading||document.hidden)return;loading=true;const requested=channel+'|'+view+'|'+query;try{const d=await api('state');if(requested===channel+'|'+view+'|'+query){const oldLast=data?.messages.at(-1)?.id;if(d.channel&&d.channel!==channel){channel=d.channel;store.set('channel',channel);}data=d;prefs={...prefs,...d.preferences};notify(Number(d.muted_until)>Date.now()/1000?'Dein Chat-Zugang ist derzeit stummgeschaltet.':'');if(switching&&!editId&&!replyId)restoreDraft();render();if(prefs.sound&&opened&&oldLast&&d.messages.at(-1)?.id!==oldLast)beep();}}catch(e){notify(e.message);if(e.message==='Dieser Kanal ist nicht verfügbar.'){channel='';view='channel';switching=true;}}finally{loading=false;if(requested!==channel+'|'+view+'|'+query)refresh();}}
 function beep(){try{const audio=new AudioContext(),osc=audio.createOscillator(),gain=audio.createGain();gain.gain.value=.025;osc.connect(gain).connect(audio.destination);osc.frequency.value=660;osc.start();osc.stop(audio.currentTime+.1);osc.onended=()=>audio.close();}catch{}}
 function go(next,slug=channel,clear=true){saveDraft();channel=slug;view=next;store.set('channel',channel);history=[];signature='';switching=true;dialog.classList.remove('cc-show-channels','cc-show-members');if(clear){cancelReply();files=[];drawFiles();}refresh();}
 async function jump(slug,id){go('channel',slug);try{const d=await api('state',{message_id:id,view:'channel'});data=d;history=d.messages;signature='';render();requestAnimationFrame(()=>{const el=messages.querySelector('#chat-message-'+Number(id));el?.scrollIntoView({block:'center'});el?.classList.add('cc-highlight');});}catch(e){notify(e.message);}}
 function togglePanel(type){dialog.classList.toggle('cc-show-channels',type==='channels'&&!dialog.classList.contains('cc-show-channels'));dialog.classList.toggle('cc-show-members',type==='members'&&!dialog.classList.contains('cc-show-members'));}
 async function savePrefs(){try{await api('preferences',{payload:JSON.stringify(prefs)});}catch(e){notify(e.message);}}
 function memberSearch(){const shade=n('div','cc-modal'),card=n('section','cc-settings'),field=n('input'),list=n('div');field.placeholder='Manager suchen …';field.setAttribute('aria-label','Mitglied suchen');card.append(n('h3','','Mitglieder'),b('×','Mitgliedersuche schließen',()=>shade.remove()),field,list);shade.append(card);dialog.append(shade);let seq=0;const update=async()=>{const request=++seq;try{const result=await api('members',{q:field.value});if(request!==seq)return;list.replaceChildren(...result.users.map(u=>b(u.name,'Profil von '+u.name,()=>profile(u))));if(!result.users.length)list.textContent='Keine passenden Manager.';}catch(e){notify(e.message);}};field.oninput=()=>{clearTimeout(mentionTimer);mentionTimer=setTimeout(update,200);};update();field.focus();}
 function settings(){if(!data)return;const shade=n('div','cc-modal'),card=n('section','cc-settings');card.append(n('h3','','Chat-Einstellungen'),b('×','Einstellungen schließen',()=>shade.remove()));for(const[k,label]of Object.entries({sound:'Benachrichtigungstöne',highlight:'Erwähnungen hervorheben',compact:'Kompakte Nachrichtenansicht',avatars:'Avatare anzeigen',links:'Links anzeigen',autoscroll:'Automatisch zu neuen Nachrichten scrollen',mention_notify:'Benachrichtigung bei Erwähnungen',reply_notify:'Benachrichtigung bei Antworten'})){const labelEl=n('label'),check=n('input');check.type='checkbox';check.checked=!!prefs[k];check.onchange=async()=>{prefs[k]=check.checked;await savePrefs();signature='';render();};labelEl.append(check,document.createTextNode(label));card.append(labelEl);}shade.append(card);dialog.append(shade);}
 function channelMenu(){setPicker([b('Link zum Kanal kopieren','Kanallink kopieren',()=>copy(location.origin+location.pathname+'?page=home#chat-channel='+encodeURIComponent(channel))),b('Pins anzeigen','Pins anzeigen',()=>go('pins')),...(data?.first_unread_id?[b('Zum ersten ungelesenen Beitrag','Zum ersten ungelesenen Beitrag',()=>jump(channel,data.first_unread_id))]:[]),b('Chat durchsuchen','Chat durchsuchen',()=>{const value=prompt('Suche (z. B. von:GOATiola kanal:transfer mit:bild nach:2026-11-01)');if(value){query=value;go('search');}}),...(data?.channels.find(c=>c.slug===channel)?.can_moderate?[b('Kanal sperren / öffnen','Kanalstatus ändern',()=>act('lock',{locked:data.locks.some(x=>x.channel===channel&&Number(x.locked))?0:1}))]:[])]);}
 async function pollDialog(){if(data?.config.polls===false){notify('Umfragen sind hier deaktiviert.');return;}const question=prompt('Frage für die Umfrage');if(!question)return;const options=prompt('Antwortmöglichkeiten – eine pro Zeile');if(options)await act('poll-create',{question,options});}
 function renderPoll(poll){const el=n('section','cc-poll');el.append(n('b','',poll.question));for(const option of poll.options)el.append(b(option.label+' · '+option.count+(Number(option.selected)?' ✓':''),'Abstimmen: '+option.label,()=>act('poll-vote',{id:poll.message_id,option_id:option.id})));return el;}
 function saveWindow(){if(!opened)return;if(dialog.classList.contains('is-max')){store.set('window',{...store.get('window',{}),max:true});return;}const r=dialog.getBoundingClientRect();store.set('window',{width:r.width,height:r.height,max:dialog.classList.contains('is-max'),left:dialog.style.left,top:dialog.style.top});}
 function open(){lastFocus=document.activeElement;opened=true;overlay.hidden=false;document.body.classList.add('community-open');const saved=store.get('window',{});if(innerWidth>767){if(saved.width)dialog.style.width=Math.min(innerWidth-24,Math.max(650,saved.width))+'px';if(saved.height)dialog.style.height=Math.min(innerHeight-24,Math.max(400,saved.height))+'px';dialog.classList.toggle('is-max',!!saved.max);if(saved.left){dialog.style.position='fixed';dialog.style.left=Math.max(0,Math.min(innerWidth-dialog.offsetWidth,parseFloat(saved.left)))+'px';dialog.style.top=Math.max(0,Math.min(innerHeight-dialog.offsetHeight,parseFloat(saved.top)||0))+'px';}}closeButton.focus();refresh();}
 function close(){saveDraft();saveWindow();opened=false;overlay.hidden=true;document.body.classList.remove('community-open');lastFocus?.focus();}
 let drag;header.onpointerdown=e=>{if(innerWidth<768||dialog.classList.contains('is-max')||e.target.closest('button,input,form'))return;const r=dialog.getBoundingClientRect();drag={x:e.clientX,y:e.clientY,left:r.left,top:r.top};header.setPointerCapture(e.pointerId);};header.onpointermove=e=>{if(!drag)return;dialog.style.position='fixed';dialog.style.left=Math.max(0,Math.min(innerWidth-dialog.offsetWidth,drag.left+e.clientX-drag.x))+'px';dialog.style.top=Math.max(0,Math.min(innerHeight-dialog.offsetHeight,drag.top+e.clientY-drag.y))+'px';};header.onpointerup=()=>{drag=null;saveWindow();};
 document.addEventListener('keydown',e=>{if(!opened)return;if(e.key==='Escape'){const modal=dialog.querySelector('.cc-modal');if(modal)modal.remove();else if(!picker.hidden)picker.hidden=true;else close();}if(e.key==='Tab'){const all=[...dialog.querySelectorAll('button,input,textarea,select,a[href],summary')].filter(el=>el.offsetParent&&!el.disabled),first=all[0],last=all.at(-1);if(e.shiftKey&&document.activeElement===first){e.preventDefault();last.focus();}else if(!e.shiftKey&&document.activeElement===last){e.preventDefault();first.focus();}}});document.addEventListener('click',e=>{if(!compose.contains(e.target))picker.hidden=true;});
 function checkHash(){const p=new URLSearchParams(location.hash.slice(1));if(p.has('chat-channel')){channel=p.get('chat-channel');view='channel';open();if(p.has('chat-message'))jump(channel,Number(p.get('chat-message')));}}window.addEventListener('hashchange',checkHash);document.addEventListener('visibilitychange',()=>{if(!document.hidden)refresh();});window.addEventListener('resize',()=>{if(innerWidth<=767){dialog.style.left='';dialog.style.top='';dialog.style.width='';dialog.style.height='';}});
 if (quick) {
  const tabs = n('nav','rmd-chat-tabs');
  tabs.setAttribute('aria-label','Chatkanäle');
  const rows = n('div','community-messages');
  rows.tabIndex = 0;
  rows.setAttribute('aria-label','Chatnachrichten');
  const online = document.querySelector('[data-rmd-chat-online]');
  const status = n('p','hd3-empty');
  status.role = 'status';
  status.hidden = true;
  const form = n('form','community-compose');
  const input = n('input');
  input.placeholder = 'Nachricht schreiben …';
  input.setAttribute('aria-label','Nachricht schreiben');
  const sendMessage = b('','Nachricht senden',()=>{});
  glyph(sendMessage,'send');
  sendMessage.type = 'submit';
  form.hidden = true;
  form.append(input,sendMessage);
  const openFull = b('Vollständigen Community-Chat öffnen →','Vollständigen Community-Chat öffnen',()=>{
   go('channel',quickChannel);
   open();
  },'rmd-chat-open');
  const unread = b('','Zu neuen Nachrichten springen',()=>scrollBottom(),'rmd-chat-unread');
  unread.hidden = true;
  quick.append(tabs,rows,unread,status,form,openFull);

  const dayFormat = new Intl.DateTimeFormat('de-DE',{weekday:'long',day:'numeric',month:'long'});
  const timeFormat = new Intl.DateTimeFormat('de-DE',{hour:'2-digit',minute:'2-digit'});
  let quickChannel = '', generation = 0, displayed = [], incoming = 0, reading = false, exhausted = false, timer, syncing = false, sending = false, channelSignature = '';
  function scrollBottom() {
   rows.scrollTop = rows.scrollHeight;
   unread.hidden = true;
   incoming = 0;
  }
  const atBottom = () => rows.scrollHeight - rows.scrollTop - rows.clientHeight <= 36;
  function row(message) {
   const container = n('div','rmd-chat-message');
   container.dataset.messageId = message.id;
   let picture = crest(message.club_picture);
   if (!message.club_picture && /^[\p{L}\p{N} ._-]+\.(png|jpe?g|webp|gif|avif)$/iu.test(message.user_picture || '')) {
    const image = n('img','cc-crest');
    image.src = root+'/uploads/users/'+encodeURIComponent(message.user_picture);
    image.alt = '';
    image.onerror = () => image.replaceWith(crest(''));
    picture = image;
   }
   const copy = n('div');
   const time = n('time','',timeFormat.format(message.created_at * 1000));
   time.dateTime = new Date(message.created_at * 1000).toISOString();
   copy.append(n('b','',message.user_name),' · ',time,n('p','',message.message));
   container.append(picture,copy);
   return container;
  }
  function appendMessages(container, messages, previous) {
   let lastDay = previous ? dayFormat.format(previous.created_at * 1000) : '';
   messages.forEach(message => {
    const day = dayFormat.format(message.created_at * 1000);
    if (day !== lastDay) container.append(n('small','rmd-chat-date',day));
    container.append(row(message));
    lastDay = day;
   });
  }
  function choose(slug) {
   if (slug === quickChannel) return;
   quickChannel = slug;
   ++generation;
   displayed = [];
   incoming = 0;
   exhausted = false;
   channelSignature = '';
   rows.replaceChildren();
   unread.hidden = true;
   form.hidden = true;
   refreshQuick(true);
  }
  function drawTabs(channels) {
   const signature = JSON.stringify(channels.map(c=>[c.slug,c.name]))+quickChannel;
   if (signature === channelSignature) return;
   channelSignature = signature;
   const inline = channels.length > 5 ? channels.slice(0,4) : channels;
   const children = inline.map(c=>{
    const tab = b(c.name,c.name,()=>choose(c.slug));
    tab.setAttribute('aria-pressed',String(quickChannel === c.slug));
    return tab;
   });
   if (channels.length > inline.length) {
    const select = n('select');
    select.setAttribute('aria-label','Weitere Chatkanäle');
    const label = n('option','','Weitere Kanäle');
    label.value = '';
    select.append(label);
    channels.slice(inline.length).forEach(c=>{
     const option = n('option','',c.name);
     option.value = c.slug;
     option.selected = quickChannel === c.slug;
     select.append(option);
    });
    select.onchange = ()=>{if(select.value)choose(select.value);};
    children.push(select);
   }
   tabs.replaceChildren(...children);
  }
  async function refreshQuick(initial = false, forceBottom = false) {
   if (!initial && syncing) return;
   clearTimeout(timer);
   if (!initial && !forceBottom && (document.hidden || quick.closest('[hidden]'))) {
    timer = setTimeout(refreshQuick,45000);
    return;
   }
   const current = ++generation;
   syncing = true;
   const since = displayed.at(-1)?.id;
   try {
    const known = displayed.slice(-100).map(message => message.id).join(',');
    const state = await api('state',{channel:quickChannel,view:'channel',q:'',compact:'1',known,...(since?{after:since}:{})});
    if (current !== generation) return;
    const follow = forceBottom || atBottom();
    quickChannel = state.channel;
    drawTabs(state.channels);
    online.textContent = state.online_count + ' online';
    input.maxLength = Number(state.config.max_length || 2000);
    form.hidden = !state.can_write;
    status.hidden = true;
    if (state.live?.length) {
     rows.replaceChildren(...state.live.map(event=>{
      const item = n('p','hd3-empty');
      const anchor = n('a','',event.title+' →');
      anchor.href = event.url;
      item.append(anchor);
      return item;
     }));
     return;
    }
    if (!since) {
     displayed = state.messages;
     rows.replaceChildren();
     appendMessages(rows,displayed);
     if (!displayed.length) rows.append(n('p','hd3-empty','In diesem Kanal gibt es noch keine Nachrichten.'));
     scrollBottom();
    } else {
     const confirmed = new Map(state.confirmed.map(message=>[String(message.id),message.message]));
     const tracked = new Set(known.split(','));
     const previousY = rows.scrollTop;
     let changed = false;
     displayed = displayed.filter(message=>{
      const id = String(message.id);
      if (!tracked.has(id)) return true;
      if (!confirmed.has(id)) { changed = true; return false; }
      const edited = confirmed.get(id);
      if (message.message !== edited) { message.message = edited; changed = true; }
      return true;
     });
     if (changed) {
      rows.replaceChildren();
      appendMessages(rows,displayed);
      if (!follow) rows.scrollTop = previousY;
     }
     const latest = state.messages.filter(m=>Number(m.id)>Number(since));
     appendMessages(rows,latest,displayed.at(-1));
     displayed.push(...latest);
     if (follow) scrollBottom();
     else if (latest.length) {
      incoming += latest.length;
      unread.textContent = incoming === 1 ? '1 neue Nachricht ↓' : incoming + ' neue Nachrichten ↓';
      unread.hidden = false;
     }
    }
   } catch (error) {
    if (current !== generation) return;
    status.textContent = error.message;
    status.hidden = false;
   } finally {
    if (current === generation) {
     syncing = false;
     timer = setTimeout(refreshQuick,document.hidden ? 45000 : 6000);
    }
   }
  }
  rows.onscroll = async () => {
   if (atBottom()) { unread.hidden = true; incoming = 0; }
   if (rows.scrollTop > 18 || reading || exhausted || !displayed.length) return;
   const activeChannel = quickChannel;
   const first = displayed[0].id;
   reading = true;
   try {
    const earlier = await api('state',{channel:activeChannel,view:'channel',q:'',compact:'1',before:first});
    if (activeChannel !== quickChannel || displayed[0]?.id !== first) return;
    if (!earlier.messages.length) { exhausted = true; return; }
    const beforeHeight = rows.scrollHeight;
    const previousY = rows.scrollTop;
    displayed = [...earlier.messages,...displayed];
    rows.replaceChildren();
    appendMessages(rows,displayed);
    rows.scrollTop = previousY + rows.scrollHeight - beforeHeight;
   } catch (error) {
    status.hidden = false;
    status.textContent = error.message;
   } finally { reading = false; }
  };
  form.onsubmit = async event => {
   event.preventDefault();
   const message = input.value.trim();
   if (!message || sending) return;
   const activeChannel = quickChannel;
   sending = true;
   sendMessage.disabled = true;
   try {
    await api('post',{channel:activeChannel,text:message});
    if (quickChannel === activeChannel) {
     input.value = '';
     await refreshQuick(true,true);
    }
   } catch(error) {
    status.textContent = error.message;
    status.hidden = false;
   } finally { sending = false; sendMessage.disabled = false; }
  };
  document.addEventListener('visibilitychange',()=>{if(!document.hidden)refreshQuick();});
  refreshQuick(true);
 }

 glyph(brand.querySelector('.cc-brand-icon'),'chat');glyph(sideHead.querySelector('.cc-side-icon'),'chat');glyph(searchButton,'search');glyph(uploadButton,'image');glyph(attachButton,'file');glyph(send,'send');for(const [label,key]of [['Kanal beobachten','bell'],['Angeheftete Nachrichten','pin'],['Mitglieder anzeigen','users']])glyph(channelHead.querySelector('[aria-label='+JSON.stringify(label)+']'),key);setInterval(()=>{if(opened&&!document.hidden)refresh();},5000);setInterval(()=>{if(!opened&&!document.hidden)refresh();},60000);refresh();checkHash();
})();
