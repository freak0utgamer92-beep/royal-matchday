/* FTG Stadium Experience. Presentation adapter; the existing formation controller owns saves. */
(function(){
 'use strict';
 var shell,form,baseline='',initialized=false,submitted=false,copied=null,loadFailed=false,sort={key:'',direction:1};
 function q(s){return shell.querySelector(s);}
 function esc(v){var n=document.createElement('span');n.textContent=String(v||'');return n.innerHTML;}
 function node(tag,cls,html){var n=document.createElement(tag);n.className=cls||'';if(html)n.innerHTML=html;return n;}
 function move(selector,parent){var n=q(selector);if(n)parent.appendChild(n);return n;}
 function positionCode(value){var code=String(value||'').trim().toUpperCase().split('.')[0];return ({TW:'T',GK:'T',GOALY:'T',GOALIE:'T',LA:'LS',LF:'LS',LW:'LS',RA:'RS',RF:'RS',RW:'RS',ST:'MS',CF:'MS'})[code]||code;}
 function positionBadge(value){var code=positionCode(value),group=code==='T'?'goalkeeper':['LV','IV','RV'].indexOf(code)>=0?'defense':['LS','MS','RS'].indexOf(code)>=0?'attack':'midfield';return '<span class="ftg-position-badge ftg-pos-'+group+'">'+esc(code==='T'?'TW':code)+'</span>';}
 function benchPlayerName(player,id){
   var raw=String(player.attr('data-pname')||player.data('pname')||'').trim();
   if(!raw){var row=q('#cmSquadTableBody tr[data-playerid="'+id+'"] .cm-name');raw=row?row.textContent.trim():'';}
   return raw||('Spieler #'+id);
 }
 function fingerprint(){return JSON.stringify(jQuery(form).serializeArray());}
 function button(text,fn,cls){var b=node('button',cls||'btn',esc(text));b.type='button';b.addEventListener('click',fn);return b;}
 function dragHelper(){var source=jQuery(this),id=source.data('playerid'),person=jQuery('#playerinfo'+id);return jQuery('<div>',{'class':'ftg-drag-helper'}).text(person.data('pname')||'Spieler').css({width:source.outerWidth(),height:source.outerHeight(),boxSizing:'border-box',display:'flex',alignItems:'center',justifyContent:'center',overflow:'hidden',padding:8,font:'700 12px FTGFormationInter,Inter,system-ui,sans-serif'});}
 function notice(message,error){var n=q('#ftgLineupNotice');n.hidden=!message;n.classList.toggle('is-error',!!error);n.textContent=message;}
 function dirty(){if(!initialized)return;var changed=fingerprint()!==baseline;var n=q('#ftgSaveStatus');n.textContent=submitted?'Speichern läuft …':loadFailed?'Speichern fehlgeschlagen – bitte Eingaben prüfen':changed?'Ungespeicherte Änderungen':'Alle Änderungen gespeichert';n.classList.toggle('is-dirty',changed);n.dataset.state=submitted?'saving':loadFailed?'error':changed?'dirty':'saved';}
 var initialTacticsSettled=false;
 function settleTactics(){if(initialTacticsSettled)return;initialTacticsSettled=true;if(initialized&&shell.dataset.loadedTemplate!=='1'&&shell.dataset.draft!=='1')baseline=fingerprint();dirty();}
 function layoutPitch(){
   var pitch=q('#pitch');if(!pitch)return;
   var rows={};
   var preset=jQuery('.js-formation-preset').last().val();
   pitch.querySelectorAll('.position').forEach(function(n){var c=n.dataset.mainposition.split('.')[0],row=c==='T'?5:['LV','IV','RV'].indexOf(c)>=0?4:c==='DM'?3:['LM','ZM','RM'].indexOf(c)>=0?2:c==='OM'?1:0;if(['f4231_2','f4231_3','f5131'].indexOf(preset)>=0&&(c==='LM'||c==='RM'))row=1;(rows[row]||(rows[row]=[])).push(n);});
   pitch.style.minWidth=Object.values(rows).some(function(list){return list.length>=5;})?'620px':'0';
   var outfieldBands=Object.keys(rows).map(Number).filter(function(k){return k<4;}).sort(function(a,b){return a-b;});
   Object.keys(rows).forEach(function(k){
     var list=rows[k],count=list.length,order={LV:0,IV:1,RV:2,LM:0,ZM:1,RM:2,LS:0,MS:1,RS:2};
     list.sort(function(a,b){return (order[a.dataset.mainposition.split('.')[0]]||0)-(order[b.dataset.mainposition.split('.')[0]]||0);});
     var width=Math.min(128/Math.max(1,pitch.clientWidth)*100,88/count),edge=Math.max(12,width/2+1);
     var y=Number(k)===5?90:Number(k)===4?74:10+outfieldBands.indexOf(Number(k))*64/outfieldBands.length;
     list.forEach(function(n,i){var x=count===1?50:edge+((100-2*edge)*i/(count-1));n.style.setProperty('left',x+'%','important');n.style.setProperty('top',y+'%','important');n.style.setProperty('bottom','auto','important');n.style.setProperty('width','min(128px,'+(88/count)+'%)','important');});
   });
 }
 function tab(key){
   shell.dataset.view=key;
   shell.querySelectorAll('.cm-config-tab').forEach(function(n){n.classList.toggle('is-active',n.dataset.cmConfigTab===key);n.setAttribute('aria-selected',n.dataset.cmConfigTab===key?'true':'false');});
   shell.querySelectorAll('.cm-config-pane').forEach(function(n){var active=n.dataset.cmConfigPane===key&&key!=='taktik';n.classList.toggle('is-active',active);n.style.setProperty('display',active?'block':'none','important');});
   var workspace=q('.cm-page-pane');workspace.style.setProperty('display',key==='aufstellung'||key==='taktik'?'block':'none','important');
   var modern=q('[data-tv2]');
   if(modern){modern.hidden=key!=='taktik';workspace.style.setProperty('display',key==='aufstellung'?'block':'none','important');}
   else if(key==='taktik')q('.ftg-tactics-card').scrollIntoView({block:'nearest'});
   shell.dispatchEvent(new CustomEvent('ftg:main-tab',{detail:{key:key}}));
   requestAnimationFrame(layoutPitch);
 }
 function mount(root){
   shell=root;form=q('#formationForm');if(!form)return;loadFailed=shell.dataset.saveError==='1';
   shell.dataset.view='aufstellung';
   var match=move('.cm-nextmatch-card',q('#ftgMatchHeader'));
   var chooser=q('.cm-top-match-form');if(chooser){var selection=node('details','ftg-match-selection','<summary>Begegnung auswählen</summary>');q('#ftgMatchHeader').appendChild(selection);selection.appendChild(chooser);chooser.classList.add('ftg-match-chooser');}
   var tabs=q('.cm-config-tabbar');q('.ftg-lineup-header').appendChild(tabs);tabs.setAttribute('role','tablist');
   tabs.querySelectorAll('button').forEach(function(n){n.setAttribute('role','tab');});
   tabs.addEventListener('keydown',function(e){var list=Array.from(tabs.querySelectorAll('.cm-config-tab')),index=list.indexOf(e.target);if(index<0||['ArrowLeft','ArrowRight','Home','End'].indexOf(e.key)<0)return;e.preventDefault();var next=e.key==='Home'?0:e.key==='End'?list.length-1:(index+(e.key==='ArrowLeft'?-1:1)+list.length)%list.length;list[next].click();list[next].focus();});
   var actions=move('.cm-config-actions',q('.ftg-lineup-header'));actions.classList.add('ftg-save-options');
   // Keep controls in the original form even when the fixed header is outside it.
   actions.querySelectorAll('button,input,select').forEach(function(n){n.setAttribute('form','formationForm');});
   var topActions=node('div','ftg-header-actions');tabs.appendChild(topActions);
   var load=q('a[href="#templatesModal"]');if(load){load.classList.remove('btn-primary');load.textContent='Vorlage laden';topActions.appendChild(load);}
   topActions.appendChild(button('Als Vorlage speichern',function(){actions.hidden=!actions.hidden;if(!actions.hidden){var name=q('#formation-template-name');if(name)name.focus();}}));
   var save=actions.querySelector('button[type="submit"]');if(save){var b=button('Aufstellung speichern',function(){form.requestSubmit(save);},'btn btn-primary');topActions.appendChild(b);}
   var reset=actions.querySelector('a.btn');if(reset){reset.textContent='Alles zurücksetzen';topActions.appendChild(reset);}
   actions.querySelectorAll('a.btn').forEach(function(link){topActions.appendChild(link);});
   var status=node('span','ftg-save-status','<span id="ftgSaveStatus" role="status">Aufstellung geladen</span>');q('.ftg-lineup-header').appendChild(status);
   actions.hidden=true;
   var pane=q('.cm-page-pane'),grid=node('div','ftg-workspace'),left=node('aside','ftg-roster-column'),center=node('main','ftg-pitch-column'),right=node('aside','ftg-tactics-column');
   grid.append(left,center,right);pane.prepend(grid);
   var formationCard=node('section','ftg-card ftg-formation-card','<h2>♧ &nbsp; Formation</h2>');left.appendChild(formationCard);
   var setup=q('#formationSetupForm');
   move('.cm-formation-select-inline',formationCard).prepend(node('label','ftg-select-label','System wählen'));
   setup.hidden=true;
   var select=q('#formationPresetSelect');select.setAttribute('aria-label','Formation auswählen');
   var allowed=(shell.dataset.formations||'').split(',').map(function(v){return v.trim();}).filter(Boolean);
   if(allowed.length)Array.from(select.options).forEach(function(o){if(o.value&&allowed.indexOf(o.value)<0&&!o.selected)o.remove();});
   var squad=move('.cm-squad-panel',left);squad.querySelector('.cm-panel-title').textContent='♟ Kader';
   var counter=node('span','ftg-count',String(q('#playersSelection')?q('#playersSelection').querySelectorAll('.playerinfo').length:shell.querySelectorAll('.playerinfo').length));squad.querySelector('.cm-panel-header').appendChild(counter);
   var toolbar=node('div','ftg-pitch-toolbar');center.appendChild(toolbar);
   toolbar.appendChild(button('⇄ Formationen',function(){var opener=q('[data-formation-picker-open]');if(opener)opener.click();}));
   toolbar.appendChild(button('♟ Teamwerte',function(){var stats=q('.cm-formation-topbar');stats.hidden=!stats.hidden;}));
   toolbar.appendChild(button('Taktik einstellen',function(){tab('taktik');}));
   move('.cm-formation-topbar',center).hidden=true;
   move('.cm-pitch-wrap',center);q('#pitch').prepend(node('div','ftg-pitch-lines'));move('.cm-bench-panel',center);
   var tactics=node('section','ftg-card ftg-tactics-card','<h2>⚑ &nbsp; Taktik-Einstellungen</h2>');right.appendChild(tactics);
   var dashboard=move('.ftg-tactics-dashboard-left',tactics);
   if(dashboard){
     var subnav=node('div','ftg-tactic-tabs');dashboard.before(subnav);
     var groups=[['Grundausrichtung',['offensive','tactic_def','tactic_mid','tactic_att']],['Spielweise',['tempo','buildup_risk','attacking_width','attack_focus']],['Pressing',['press_def','press_mid','press_att','defensive_width']],['Anweisungen',['management_lead','management_trailing_70','management_trailing_85']]];
     var rows=Array.from(dashboard.querySelectorAll('.ftg-dashboard-row'));
     groups.forEach(function(g,i){var body=node('div','ftg-tactic-group');body.hidden=i!==0;body.dataset.group=i;tactics.appendChild(body);g[1].forEach(function(id){var row=rows.find(function(r){return r.querySelector('[data-ftg-sync="'+id+'"]');});if(row){body.appendChild(row);if(!row.querySelector('.ftg-info'))row.appendChild(button('i',function(){notice('Offensiv spielen: Verändert die vorhandene offensive Ausrichtung (1–100).');},'ftg-info'));}});var b=button(g[0],function(){subnav.querySelectorAll('button').forEach(function(n){n.classList.remove('is-active');});b.classList.add('is-active');tactics.querySelectorAll('.ftg-tactic-group').forEach(function(n){n.hidden=n.dataset.group!==String(i);});});b.classList.toggle('is-active',i===0);subnav.appendChild(b);});
     dashboard.remove();
   }else{
     var tacticalPane=q('[data-cm-config-pane="taktik"]');
     var controls=node('div','ftg-youth-tactics');
     if(tacticalPane)controls.append(...tacticalPane.childNodes);
     tactics.appendChild(controls);
   }
   move('.cm-panel-subs',right);
   var subs=q('.cm-panel-subs .cm-panel-body');subs.appendChild(node('div','ftg-sub-add-host'));
   var quick=node('section','ftg-card ftg-quick','<h2>ϟ &nbsp; Schnellaktionen</h2>');right.appendChild(quick);
   quick.appendChild(button('Taktik kopieren',function(){copied=window.FTGLineup.copy();notice('Taktik kopiert. Du kannst sie in dieser Sitzung wieder laden.');}));
   quick.appendChild(button('Taktik laden',function(){if(copied){window.FTGLineup.paste(copied);dirty();notice('Kopierte Taktik geladen.');}else notice('Bitte zuerst eine Taktik kopieren.',true);}));
   quick.appendChild(button(q('#formation-template-name')?'Als Vorlage speichern':'Speicheroptionen',function(){actions.hidden=false;var name=q('#formation-template-name');if(name)name.focus();}));
   var clear=move('.clearAllBtn',quick);if(clear)clear.textContent='Spielfeld leeren';
   var auto=node('details','ftg-autofill','<summary>Weitere Aufstellungsaktionen</summary>');if(clear)auto.appendChild(clear);
   setup.querySelectorAll('.formationSetupSubmit').forEach(function(a){auto.appendChild(button(a.textContent.trim(),function(){a.click();}));});quick.appendChild(auto);
   var widgets=q('.cm-lineup-widgets'),host=q('.cm-spielinfos-host');if(widgets&&host)host.appendChild(widgets);
   // Old structural containers are now empty; preserve hidden sources, modals and fields.
   q('.cm-next-match-grid').classList.add('ftg-legacy-matchinfo');
   var trainer=q('#trainer_control_toggle');if(trainer)formationCard.appendChild(trainer.closest('div'));
   // A named draft is optional; live slots remain visible in their own settings group.
   var live=actions.querySelector('[name="live_intervention_slot"]');if(live){live.setAttribute('aria-label','Separater Live-Eingriff-Speicherplatz');}
   var validation=node('section','ftg-card ftg-validation','<h2>Aufstellung prüfen</h2><ul></ul>');right.appendChild(validation);
   var headingLabels=['HP','Spieler','ST','NP','FR','KO','Form',''];
   q('.cm-squad-table').querySelectorAll('th').forEach(function(th,i){th.title=th.textContent;th.textContent=headingLabels[i];});
   q('.cm-squad-table').querySelectorAll('th').forEach(function(th,i){var keys=['pos','name','strength','np','fresh','stamina','form',''];if(!keys[i])return;th.tabIndex=0;th.setAttribute('role','button');th.title='Sortieren';var sortFn=function(){sort={key:keys[i],direction:sort.key===keys[i]?-sort.direction:(['strength','fresh','stamina','form'].indexOf(keys[i])>=0?-1:1)};q('.cm-squad-table').querySelectorAll('th').forEach(function(n){n.removeAttribute('aria-sort');});th.setAttribute('aria-sort',sort.direction===1?'ascending':'descending');refresh();};th.addEventListener('click',sortFn);th.addEventListener('keydown',function(e){if(e.key==='Enter'||e.key===' '){e.preventDefault();sortFn();}});});
   function editStatus(e){if(e.target.matches('input:not([type="hidden"]),select,textarea'))loadFailed=false;dirty();}
   form.addEventListener('input',editStatus);form.addEventListener('change',editStatus);
   // Observe the final result after the existing capture/jQuery/form validators.
   form.addEventListener('submit',function(e){queueMicrotask(function(){submitted=!e.defaultPrevented;loadFailed=!submitted;var status=q('#ftgSaveStatus');status.dataset.state=submitted?'saving':'error';status.textContent=submitted?'Speichern läuft …':'Speichern fehlgeschlagen – bitte Eingaben prüfen';});},true);
   window.addEventListener('pageshow',function(e){if(e.persisted){submitted=false;dirty();}});
   mountSupportingTabs();
   window.addEventListener('beforeunload',function(e){if(!submitted&&initialized&&fingerprint()!==baseline){e.preventDefault();e.returnValue='';}});
   new MutationObserver(function(){dirty();}).observe(q('#pitch'),{childList:true,subtree:true});
   window.addEventListener('resize',layoutPitch);
   if(window.ResizeObserver)new ResizeObserver(layoutPitch).observe(q('.ftg-pitch-column'));
   layoutPitch();tab('aufstellung');
 }
 function mountSupportingTabs(){
   var standard=q('[data-cm-config-pane="standards"]');
   if(standard){
     standard.classList.add('ftg-standards-studio');
     var title=standard.querySelector('h4');if(title)title.textContent='Standardsituationen';
     var nav=node('nav','ftg-standard-navigation');nav.setAttribute('aria-label','Standardsituationen');
     var summary=node('aside','ftg-standard-summary','<h2>Zugewiesene Schützen</h2><div></div>');
     var groups=[['Ecken',['corner_left_player','corner_right_player','corner_attack','corner_defend']],['Freistöße',['freekick_left_player','freekick_right_player']],['Elfmeter',['penalty_player']]];
     var panels=[];
     groups.forEach(function(group,index){
       var card=node('section','ftg-standard-card','<h3>'+esc(group[0])+'</h3>');card.dataset.standardGroup=index;card.hidden=index!==0;
       group[1].forEach(function(id){var field=q('#'+id);if(field)card.appendChild(field.closest('.control-group'));});
       var b=button(group[0],function(){panels.forEach(function(p,i){p.hidden=i!==index;});nav.querySelectorAll('button').forEach(function(n,i){n.classList.toggle('is-active',i===index);n.setAttribute('aria-pressed',String(i===index));});});b.classList.toggle('is-active',index===0);b.setAttribute('aria-pressed',String(index===0));nav.appendChild(b);panels.push(card);
     });
     // Existing controls are moved, never copied or renamed.
     var grid=node('div','ftg-standard-grid');grid.appendChild(nav);var center=node('div','ftg-standard-editor');panels.forEach(function(p){center.appendChild(p);});grid.append(center,summary);standard.appendChild(grid);
     standard.querySelectorAll('.form-horizontal').forEach(function(n){if(!n.querySelector('input,select'))n.hidden=true;});
     Array.from(standard.children).filter(function(n){return n.tagName==='H4'&&n!==title||n.tagName==='P';}).forEach(function(n){if(n.tagName==='H4')n.hidden=true;});
     var update=function(){var body=summary.querySelector('div');body.replaceChildren();['corner_left_player','corner_right_player','freekick_left_player','freekick_right_player','penalty_player'].forEach(function(id){var field=q('#'+id);if(!field)return;var row=node('p','');var label=q('label[for="'+id+'"]');row.appendChild(node('span','',esc(label?label.textContent:id)));var value=document.createElement('strong');value.textContent=field.value?field.options[field.selectedIndex]?.textContent||'Nicht zugewiesen':'Nicht zugewiesen';row.appendChild(value);body.appendChild(row);});};standard.addEventListener('change',update);
     // Observe option population only, not the summary built by this function.
     var observer=new MutationObserver(update);standard.querySelectorAll('select').forEach(function(n){observer.observe(n,{childList:true});});update();
   }
   var info=q('[data-cm-config-pane="spielinfos"]');
   if(info){info.classList.add('ftg-gameinfo-studio');var card=node('section','ftg-gameinfo-match','<h2>Nächstes Spiel</h2>');var original=q('#ftgMatchHeader .cm-nextmatch-card');if(original){var copy=original.cloneNode(true);copy.querySelectorAll('[id]').forEach(function(n){n.removeAttribute('id');});card.appendChild(copy);}info.prepend(card);
     var readiness=node('section','ftg-gameinfo-match ftg-readiness','<h2>Spielvorbereitung</h2><div></div>');info.appendChild(readiness);
     var advice=node('section','ftg-gameinfo-match ftg-preparation-advice','<h2>Taktische Hinweise</h2><p>Prüfe Rollen, individuelle Anweisungen und die Absicherung deiner gewählten Formation in der Taktikanalyse.</p>');advice.appendChild(button('Taktikanalyse öffnen',function(){if(window.TacticsV2Workspace)window.TacticsV2Workspace.open('analysis');else tab('taktik');}));info.appendChild(advice);
   }
 }
 function refresh(){
   if(!shell)return;
   window.FTGLineup.sync();layoutPitch();
   var issues=window.FTGLineup.validate(),list=q('.ftg-validation ul');list.replaceChildren();
   issues.forEach(function(v){list.appendChild(node('li','',esc(v)));});
   if(!issues.length)list.appendChild(node('li','is-valid','✓ Aufstellung vollständig'));
   var readiness=q('.ftg-readiness>div');if(readiness){readiness.replaceChildren();var unavailable=shell.querySelectorAll('.playerinfo.playerBlocked').length;readiness.appendChild(node('p','',esc(shell.querySelectorAll('.playerinfo').length)+' Kaderspieler · '+unavailable+' zum gewählten Anstoß nicht verfügbar'));var validation=node('ul','');(issues.length?issues:['Aufstellung vollständig']).forEach(function(message){validation.appendChild(node('li','',esc(message)));});readiness.appendChild(validation);}
   q('#pitch').querySelectorAll('.cm-pcard').forEach(function(card){var p=jQuery('#playerinfo'+card.dataset.playerid),photo=card.querySelector('.cm-pcard-photo');if(!photo){photo=node('div','cm-pcard-photo ftg-avatar','♟');card.querySelector('.cm-pcard-top>div').prepend(photo);}if(!card.querySelector('.ftg-extra'))card.appendChild(node('div','ftg-extra','KO '+esc(p.data('stamina'))+' · Form '+esc(p.data('formrating'))));});
   // Bench cards keep legacy menus and substitution controls.
   jQuery(shell).find('.benchposition').each(function(){var n=jQuery(this);if(n.data('playerid')&&shell.dataset.drag!=='0')n.draggable({helper:dragHelper,appendTo:'body',revert:'invalid',distance:8,cancel:'a,button,input,select',disabled:false});else if(n.hasClass('ui-draggable'))n.draggable('disable');});
   jQuery(shell).find('#pitch .position.ui-draggable').draggable('option','helper',dragHelper);
   shell.querySelectorAll('.benchposition').forEach(function(n,index){
     var id=jQuery(n).data('playerid'),old=n.querySelector('.ftg-bench-summary');if(old)old.remove();
     n.removeAttribute('aria-label');
     if(!id)return;
     var p=jQuery('#playerinfo'+id),pic=p.data('picture'),fullName=benchPlayerName(p,id);
     var summary=node('div','ftg-bench-summary',(pic?'<img alt="" src="'+esc(pic)+'">':'<span class="ftg-avatar">♟</span>')+'<b>'+positionBadge(p.data('mainposition'))+'</b><strong>'+esc(p.data('strength'))+'</strong><small>Frische '+esc(p.data('freshness'))+'%</small>');
     // A dedicated text node avoids legacy span/name rules and cached jQuery name values.
     var name=node('div','ftg-bank-player-name');name.textContent=fullName;name.title=fullName;
     name.style.setProperty('display','block','important');name.style.setProperty('visibility','visible','important');name.style.setProperty('opacity','1','important');name.style.setProperty('color','#ffffff','important');name.style.setProperty('-webkit-text-fill-color','#ffffff','important');
     summary.appendChild(name);n.prepend(summary);n.setAttribute('aria-label','Bankplatz '+(index+1)+': '+fullName);
   });
   if(shell.dataset.drag==='0')jQuery(shell).find('.ui-draggable,.ui-droppable').each(function(){var n=jQuery(this);if(n.hasClass('ui-draggable'))n.draggable('disable');if(n.hasClass('ui-droppable'))n.droppable('disable');});
   if(shell.dataset.warnings!=='0'){
     var wrong=q('#pitch').querySelectorAll('.positionStateWrong').length;
     if(wrong)list.appendChild(node('li','','Hinweis: '+wrong+' Spieler auf ungewohnten Positionen. Die angezeigte Stärke berücksichtigt den vorhandenen Positionsabzug.'));
   }
   var body=q('#cmSquadTableBody');
   if(body){
     Array.from(body.querySelectorAll('.cm-row-main')).forEach(function(row){var p=jQuery('#playerinfo'+row.dataset.playerid),name=row.querySelector('.cm-name');var pos=row.querySelector('.cm-pos');if(pos){pos.innerHTML=positionBadge(p.data('mainposition'));pos.title='Hauptposition: '+p.data('mainposition');}
       var np=row.querySelector('.cm-np');if(np){var codes=[p.data('secondposition'),p.data('thirdposition')].map(positionCode).filter(function(code,index,list){return code&&list.indexOf(code)===index;});np.innerHTML=codes.length?codes.map(function(code){return '<span class="ftg-np-badge">'+esc(code==='T'?'TW':code)+'</span>';}).join(' '):'–';np.title='Nebenpositionen: '+(codes.join(' / ')||'keine');}
       if(name&&!name.querySelector('img')){var pic=p.data('picture');if(pic){var img=document.createElement('img');img.src=pic;img.alt='';name.prepend(img);}}
       var leaveUntil=p.attr('data-training-leave-until');
       if(name&&leaveUntil&&!name.querySelector('.ftg-training-leave')){
         name.appendChild(node('small','ftg-training-leave','Regenerationsfreistellung bis '+esc(leaveUntil)));
       }
       var label=name&&name.querySelector('strong');
       if(label&&shell.dataset.profileUrl&&/^\d+$/.test(row.dataset.playerid)&&Number(row.dataset.playerid)>0&&!label.querySelector('a')){
         var link=document.createElement('a');
         link.href=shell.dataset.profileUrl.replace('__ID__',row.dataset.playerid);
         link.className='ftg-roster-profile';
         link.textContent=label.textContent;
         label.replaceChildren(link);
       }
     });
     if(sort.key){var rows=Array.from(body.querySelectorAll('tr.cm-row-main'));rows.sort(function(a,b){var x=a.querySelector('.cm-'+sort.key),y=b.querySelector('.cm-'+sort.key),av=x?x.textContent.trim():'',bv=y?y.textContent.trim():'';return sort.direction*(isNaN(parseFloat(av))?av.localeCompare(bv):parseFloat(av)-parseFloat(bv));});rows.forEach(function(r){body.appendChild(r);});}
     if(shell.dataset.drag!=='0')jQuery(body).find('tr[data-playerid]').not('.ui-draggable').draggable({helper:dragHelper,appendTo:'body',revert:'invalid',distance:8,cancel:'a,button,input,select',start:function(){jQuery(this).data('playerid',Number(this.dataset.playerid));}});
   }
   // Planned changes: compact list, expand existing form fields for editing.
   var subs=q('#cmPlannedSubs');if(subs){subs.querySelectorAll('.ftg-sub-edit,.ftg-sub-copy,.ftg-sub-summary,.ftg-add-sub,.ftg-sub-position-issue').forEach(function(n){n.remove();});subs.querySelectorAll('.cm-sub-slot').forEach(function(n){var complete=n.classList.contains('is-complete'),h=n.querySelector('header'),number=n.dataset.subno;
     if(complete){var minute=n.querySelector('[data-field="minute"]'),out=n.querySelector('[data-field="out"]'),inside=n.querySelector('[data-field="in"]'),condition=n.querySelector('[data-field="condition"]'),position=n.querySelector('[data-field="position"]');var summary=node('p','ftg-sub-summary',esc(minute.value)+"′ · "+esc(out.options[out.selectedIndex].text)+' → '+esc(inside.options[inside.selectedIndex].text)+'<small>'+esc(condition.options[condition.selectedIndex].text)+' · '+esc(position.options[position.selectedIndex].text)+'</small>');h.after(summary);}
     h.appendChild(button('✎',function(){n.classList.toggle('is-editing');},'ftg-sub-edit'));
     var instruction=n.querySelector('[data-field="position"]').value;
     if(complete&&instruction&&!Array.from(q('#pitch').querySelectorAll('.position')).some(function(slot){return slot.dataset.mainposition.split('.')[0]===instruction;})){
       n.classList.add('has-issue');n.appendChild(node('p','cm-sub-issue ftg-sub-position-issue','Positionsanweisung '+esc(instruction)+' kommt im aktuellen System nicht vor. Bitte prüfen.'));
     }
     h.appendChild(button('Kopieren',function(){var empty=Array.from(subs.querySelectorAll('.cm-sub-slot.is-empty')).find(function(v){return v!==n;});if(!empty){notice('Alle fünf Wechselblöcke sind belegt.',true);return;}['out','in','minute','condition','position'].forEach(function(k){q('#sub'+empty.dataset.subno+'_'+k).value=q('#sub'+number+'_'+k).value;});window.FTGLineup.refresh();notice('Wechsel kopiert. Bitte Spieler und Minute anpassen.');},'ftg-sub-copy'));
   });subs.appendChild(button('+ Wechsel hinzufügen',function(){var n=subs.querySelector('.cm-sub-slot.is-empty:not(.is-editing)');if(n){n.classList.add('is-editing');n.querySelector('input').focus();}else notice('Alle fünf Wechselblöcke sind geöffnet oder belegt.',true);},'btn ftg-add-sub'));}
   dirty();
 }
 function preview(pending){
   var old=q('.ftg-formation-preview');if(old)old.remove();
   var box=node('section','ftg-card ftg-formation-preview','<h2>Formationsvorschau</h2><p>'+esc(pending.option.textContent.split(' – ')[0])+': '+(pending.result.ambiguous?'Mehrere gleichwertige Zuordnungen. Wähle die Spieler über die Pfeile auf dem Spielfeld und bestätige deine Auswahl.':'Die geeigneten Spieler wurden übernommen.')+'</p>');
   if(pending.result.unassigned.length)box.appendChild(node('p','is-error','Nicht automatisch zugeordnet: '+pending.result.unassigned.map(function(id){return esc(jQuery('#playerinfo'+id).data('pname'));}).join(', ')+'. Diese Spieler bleiben im Kader verfügbar.'));
   box.appendChild(button('Formation übernehmen',function(){window.FTGLineup.confirm();},'btn btn-primary'));
   box.appendChild(button('Vorherigen Zustand wiederherstellen',function(){window.FTGLineup.cancel();}));q('.ftg-pitch-column').prepend(box);
   refresh();
 }
 function endPreview(){var n=q('.ftg-formation-preview');if(n)n.remove();notice('Formation aktualisiert. Geplante Wechsel wurden beibehalten und erneut geprüft.');refresh();}
 function choose(title,message,choices){
   var d=document.createElement('dialog');d.className='ftg-choice';d.innerHTML='<h2>'+esc(title)+'</h2><p>'+esc(message)+'</p>';choices.forEach(function(c){d.appendChild(button(c[0],function(){d.close();d.remove();c[1]();refresh();}));});document.body.appendChild(d);d.addEventListener('cancel',function(){d.remove();});d.showModal();
 }
 window.FTGStadium={mount:mount,tab:tab,refresh:refresh,notice:notice,layoutPitch:layoutPitch,preview:preview,endPreview:endPreview,choose:choose,navigation:function(){submitted=true;},settleTactics:settleTactics,ready:function(){refresh();baseline=(shell.dataset.loadedTemplate==='1'||shell.dataset.draft==='1')?'':fingerprint();initialized=true;dirty();shell.dataset.stadiumReady='';layoutPitch();}};
})();
