(function () {
    'use strict';
    function node(tag,text,className) {
        const item=document.createElement(tag);
        if(text!==undefined)item.textContent=text;
        if(className)item.className=className;
        return item;
    }
    document.addEventListener('DOMContentLoaded',function () {
        const root=document.querySelector('[data-tv2]');
        if(!root)return;
        const form=root.closest('form');
        const shell=root.closest('#ftgLineup');
        const studio=!!shell;
        const presentation=JSON.parse(root.querySelector('[data-tv2-presentation]')?.textContent||'{}');
        if(studio){root.classList.add('tv2-studio');root.hidden=shell.dataset.view!=='taktik';}
        const iconPaths=['M3 3h18v18H3z M12 3v18 M3 8h4v8H3 M21 8h-4v8h4 M9 12a3 3 0 1 0 6 0a3 3 0 1 0-6 0','M3 6h18 M3 12h18 M3 18h18 M7 3v6 M16 9v6 M10 15v6','M8 10a3 3 0 1 0 0-6a3 3 0 1 0 0 6 M16 10a3 3 0 1 0 0-6a3 3 0 1 0 0 6 M2 21v-4a5 5 0 0 1 10 0v4 M12 14a5 5 0 0 1 10 3v4','M12 11a4 4 0 1 0 0-8a4 4 0 1 0 0 8 M4 22v-3a8 8 0 0 1 16 0v3','M3 5h18v16H3z M3 10h18 M7 2v6 M17 2v6','M3 21h18 M5 17v-5h3v5 M11 17V8h3v9 M17 17V3h3v14'];
        root.querySelectorAll('.tv2-navigation i').forEach((icon,index)=>{icon.innerHTML='<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="'+iconPaths[index]+'" /></svg>';});
        let teamGroup='Grundausrichtung',selectedPlan=0;
        const context=()=>document.querySelector('link[href*="/css/tactics-v2.css"]')?.href.split('/css/')[0]||'';
        const imageUrl=(folder,file)=>context()+'/uploads/'+folder+'/'+encodeURIComponent(file);
        const teamLabel=key=>catalog.team[key].values[doc.team[key]];
        const conditionLabel=key=>({any:'Immer',leading:'Bei Führung',trailing:'Bei Rückstand',draw:'Bei Unentschieden',own_red:'Eigene rote Karte',opponent_red:'Gegnerische rote Karte'})[key]||key;
        const planLabel=plan=>conditionLabel(plan.condition)+' · ab Minute '+plan.minute;
        function action(text,run,cls){const b=node('button',text,cls);b.type='button';b.addEventListener('click',run);return b;}
        const payload=JSON.parse(root.querySelector('[data-tv2-payload]').textContent);
        const catalog=payload.catalog;
        const doc=payload.document;
        doc.slots={...doc.slots};
        for(const plan of doc.plans) {plan.changes={...plan.changes};plan.duties={...plan.duties};}
        const people=payload.players;
        let selectedSlot='1';
        let currentTab='lineup';
        let slotSignature='';
        const enabled=root.querySelector('[data-tv2-enabled]');
        const name=root.querySelector('[data-tv2-name]');
        enabled.checked=doc.enabled;name.value=doc.name;
        const field=(key)=>form.querySelector('[name="'+key+'"]');
        const position=(slot)=>((field('player'+slot+'_pos')?.value||'').split('.')[0]).replace(/^LA$/,'LS').replace(/^RA$/,'RS');
        const rolesFor=(pos)=>Object.fromEntries(Object.entries(catalog.roles).filter(([,role])=>role.positions.includes(pos)));
        const instructionsFor=(pos)=>Object.fromEntries(Object.entries(catalog.instructions).filter(([,item])=>
            (!item.positions||item.positions.includes(pos))&&!(item.exclude||[]).includes(pos)));
        const player=(slot)=>people[doc.slots[slot]?.player_id]||{};
        const label=(slot)=>[player(slot).name||'Unbesetzter Platz',doc.slots[slot]?.position||''].filter(Boolean).join(' · ');
        function select(values,value,change) {
            const input=node('select');
            for(const [key,title] of Object.entries(values)) {
                const option=node('option',title);option.value=key;input.append(option);
            }
            input.value=value;
            input.addEventListener('change',()=>change(input.value));
            return input;
        }
        function control(title,input) {
            const wrapper=node('label',undefined,'tv2-control');
            wrapper.append(node('span',title),input);
            return wrapper;
        }
        const layout=node('div',undefined,'tv2-layout');
        const pitchHost=node('aside',undefined,'tv2-pitch');pitchHost.hidden=true;
        const panels=node('div',undefined,'tv2-settings');
        root.querySelectorAll('[role="tabpanel"]').forEach(panel=>panels.append(panel));
        layout.append(pitchHost,panels);root.querySelector('.tv2-navigation').after(layout);
        const formationHost=node('div',undefined,'tv2-formation-host');
        if(studio){pitchHost.append(node('h3','Formation & Aufstellung'),formationHost);if(/^#[0-9a-f]{6}$/i.test(presentation.color||''))root.style.setProperty('--tv2-shirt-color',presentation.color);}
        let formationOrigin=null,legacyOrigin=null;
        function moveWithOrigin(item,host,origin){if(item&&item.parentElement!==host){origin=document.createComment('tactics-ui-origin');item.before(origin);host.append(item);}return origin;}
        function restore(item,origin){if(item&&origin){origin.replaceWith(item);}return null;}
        if(studio)shell.addEventListener('ftg:main-tab',event=>{root.hidden=event.detail.key!=='taktik';synchronizeWorkspace();});
        let pitchOrigin=null;
        function annotatePitch() {
            document.querySelectorAll('#pitch .cm-pcard,#mlcPreviewPitch .mlc-pitch-player').forEach(card=>{
                let badge=card.querySelector('.tv2-pitch-role');
                const item=Object.values(doc.slots).find(slot=>slot.player_id===Number(card.dataset.playerid||(card.dataset.previewSlot?field('player'+card.dataset.previewSlot)?.value:0)));
                if((!enabled.checked&&!studio)||!item){if(badge)badge.remove();return;}
                if(!badge){badge=node('small',undefined,'tv2-pitch-role');card.append(badge);}
                badge.textContent=catalog.roles[item.role].label+' · '+catalog.duties[item.duty];badge.title=badge.textContent;
                if(studio){
                    const person=people[item.player_id]||{};
                    let shirt=card.querySelector('.tv2-shirt'),name=card.querySelector('.tv2-pitch-name');
                    if(!shirt){shirt=node('span',undefined,'tv2-shirt');shirt.setAttribute('aria-hidden','true');card.append(shirt);}
                    if(!name){name=node('span',undefined,'tv2-pitch-name');card.append(name);}
                    const number=presentation.numbers?.[item.player_id];shirt.textContent=number||item.position;
                    name.textContent=person.name||'Spieler';name.title=name.textContent;
                    card.closest('.position')?.classList.toggle('tv2-selected-player',String(item.player_id)===String(doc.slots[selectedSlot]?.player_id));
                    card.classList.toggle('tv2-goalkeeper',item.position==='T');
                }
            });
        }
        function synchronizeWorkspace() {
            form.classList.toggle('tv2-modern-active',enabled.checked);
            const split=(studio?shell.dataset.view==='taktik':enabled.checked&&['team','roles','players'].includes(currentTab))&&!!document.querySelector('.cm-pitch-wrap,.mlc-pitch-column');
            if(studio){
                const formation=shell.querySelector('.cm-formation-select-inline');
                if(split)formationOrigin=moveWithOrigin(formation,formationHost,formationOrigin);else formationOrigin=restore(formation,formationOrigin);
                const legacy=shell.querySelector('.ftg-tactics-card'),legacyHost=root.querySelector('[data-tv2-legacy-host]');
                const showLegacy=split&&!enabled.checked;root.querySelector('[data-tv2-legacy]').hidden=!showLegacy;
                if(showLegacy)legacyOrigin=moveWithOrigin(legacy,legacyHost,legacyOrigin);else legacyOrigin=restore(legacy,legacyOrigin);
                root.classList.toggle('tv2-inactive',!enabled.checked);
            }
            layout.classList.toggle('is-split',split);pitchHost.hidden=!split;
            const pitch=document.querySelector('.cm-pitch-wrap,.mlc-pitch-column');
            if(split&&pitch&&pitch.parentElement!==pitchHost) {
                pitchOrigin=document.createComment('tactics-pitch-origin');pitch.before(pitchOrigin);pitchHost.append(pitch);
            } else if(!split&&pitchOrigin&&pitch) {pitchOrigin.replaceWith(pitch);pitchOrigin=null;}
            annotatePitch();
            if(window.FTGStadium)requestAnimationFrame(()=>window.FTGStadium.layoutPitch());
        }
        function serialize() {
            doc.enabled=enabled.checked;doc.name=name.value;synchronizeWorkspace();
            const json=JSON.stringify(doc);
            const stored=root.querySelector('[data-tv2-value]');
            stored.value=json;
            stored.dispatchEvent(new Event('change',{bubbles:true}));
            document.querySelectorAll('[data-tv2-setup-value]').forEach(input=>input.value=json);
            const status=root.querySelector('[data-tv2-status]');
            status.textContent=doc.enabled?'Rollen, Anweisungen und Matchpläne werden in der Simulation verwendet.':'Aktiviere die erweiterten Anweisungen, um sie für diese Aufstellung zu verwenden.';
            form.dispatchEvent(new CustomEvent('tactics-v2:changed',{bubbles:true}));renderSummary();
            if(studio){root.querySelectorAll('.tv2-plan-list button').forEach((b,i)=>{const plan=doc.plans[i];if(plan)b.textContent=(i+1)+'. '+planLabel(plan)+' · Priorität '+plan.priority;});root.querySelectorAll('.tv2-plan-editor>h3').forEach((h,i)=>{if(doc.plans[i])h.textContent=planLabel(doc.plans[i]);});}
        }
        function prunePlans() {
            for(const plan of doc.plans)for(const slot of Object.keys(plan.duties||{})) {
                const assignment=doc.slots[slot];
                if(!assignment||!catalog.roles[assignment.role].duties.includes(plan.duties[slot])){delete plan.duties[slot];const note=root.querySelector('[data-tv2-plan-note]');if(note)note.hidden=false;}
            }
        }
        function reconcile() {
            let changed=false;
            for(let n=1;n<=11;n++) {
                const id=Number(field('player'+n)?.value||0),pos=position(n);
                const roles=rolesFor(pos);
                if(!Object.keys(roles).length){if(doc.slots[n]){delete doc.slots[n];changed=true;}continue;}
                const old=doc.slots[n];
                let role=old?.role;
                if(!roles[role])role=({T:'keeper',IV:'centre_back',LV:'fullback',RV:'fullback',DM:'holding_midfielder',ZM:'central_midfielder',LM:'winger',RM:'winger',OM:'number_ten',LS:'winger',RS:'winger',MS:'complete_forward'})[pos]||Object.keys(roles)[0];
                const allowed=catalog.roles[role].duties;
                const fallback=['T','IV','DM'].includes(pos)?'defend':'support';
                const duty=allowed.includes(old?.duty)?old.duty:(allowed.includes(fallback)?fallback:allowed[0]);
                const samePlayer=old?.player_id===id&&old?.position===pos;
                const instructions=samePlayer?{...old.instructions}:{};
                for(const key of Object.keys(instructions))if(!instructionsFor(pos)[key])delete instructions[key];
                const assignment={player_id:id,position:pos,role,duty,instructions};
                if(JSON.stringify(assignment)!==JSON.stringify(old)){doc.slots[n]=assignment;changed=true;}
            }
            if(changed){prunePlans();renderRoles();renderPlayerOptions();renderInstructions();renderAnalysis();serialize();}
        }
        function renderTeam() {
            const host=root.querySelector('[data-tv2-team]');host.replaceChildren();
            if(studio){
                host.append(node('h3','Mannschaftstaktik'));
                const nav=node('nav',undefined,'tv2-team-nav');nav.setAttribute('aria-label','Mannschaftstaktikbereiche');
                const grid=node('div',undefined,'tv2-fields');
                const overview=['mentality','tempo','passing','buildup_risk','attacking_width','attack_focus'];
                const show=group=>{teamGroup=group;nav.querySelectorAll('button').forEach(b=>{b.classList.toggle('is-active',b.textContent===group);b.setAttribute('aria-pressed',String(b.textContent===group));});grid.querySelectorAll('[data-team-control]').forEach(w=>w.hidden=group==='Grundausrichtung'?!overview.includes(w.dataset.teamControl):catalog.team[w.dataset.teamControl].group!==group);};
                ['Grundausrichtung','Spielaufbau','Angriff','Defensive','Umschalten'].forEach(group=>nav.append(action(group,()=>show(group))));
                host.append(nav,grid);
                for(const [key,item] of Object.entries(catalog.team)){
                    const input=select(item.values,doc.team[key],value=>{doc.team[key]=value;serialize();renderAnalysis();renderFocus();});input.dataset.tv2TeamKey=key;
                    const wrapper=control(item.label,input);wrapper.dataset.teamControl=key;grid.append(wrapper);
                }
                const focus=node('div',undefined,'tv2-focus');focus.dataset.tv2Focus='';host.append(focus);renderFocus();show(teamGroup);return;
            }
            const groups={};
            for(const [key,item] of Object.entries(catalog.team)) {
                if(!groups[item.group]) {const section=node('section',undefined,'tv2-card');section.append(node('h3',item.group));const grid=node('div',undefined,'tv2-fields');section.append(grid);host.append(section);groups[item.group]=grid;}
                const input=select(item.values,doc.team[key],value=>{doc.team[key]=value;serialize();renderAnalysis();});input.dataset.tv2TeamKey=key;groups[item.group].append(control(item.label,input));
            }
        }
        function renderFocus(){
            const host=root.querySelector('[data-tv2-focus]');if(!host)return;host.replaceChildren(node('strong','Angriffsfokus · '+teamLabel('attack_focus')));
            const pitch=node('div',undefined,'tv2-focus-pitch');pitch.setAttribute('aria-label','Konfigurierter Angriffsfokus: '+teamLabel('attack_focus'));
            ['left','half_left','center','half_right','right'].forEach((key,i)=>{const zone=node('span',['Links','Halblinks','Zentrum','Halbrechts','Rechts'][i]);zone.classList.toggle('is-active',doc.team.attack_focus==='balanced'||doc.team.attack_focus===key);pitch.append(zone);});
            host.append(pitch,node('small','Schematische Konfiguration · keine Spielstatistik'));
        }
        function playerHeading(slot){
            const person=player(slot),assignment=doc.slots[slot];const header=node('div',undefined,'tv2-player-heading');
            if(person.picture){const image=node('img');image.alt='';image.src=imageUrl('player',person.picture);image.addEventListener('error',()=>image.hidden=true);header.append(image);}
            else header.append(node('span','♟','tv2-person-placeholder'));
            const text=node('div');text.append(node('strong',person.name||'Unbesetzter Platz'),node('span',assignment.position));
            if(presentation.name)text.append(node('small',presentation.name));
            if(presentation.numbers?.[assignment.player_id])text.append(node('small','#'+presentation.numbers[assignment.player_id]));header.append(text);
            if(presentation.logo){const crest=node('img',undefined,'tv2-player-club');crest.src=imageUrl('club',presentation.logo);crest.alt=presentation.name||'Verein';crest.addEventListener('error',()=>crest.hidden=true);header.append(crest);}return header;
        }
        function roleEditor(host,slot){
            const assignment=doc.slots[slot];if(!assignment)return;
            const role=select(Object.fromEntries(Object.entries(rolesFor(assignment.position)).map(([k,r])=>[k,r.label])),assignment.role,value=>{assignment.role=value;const duties=catalog.roles[value].duties;if(!duties.includes(assignment.duty))assignment.duty=duties[0];prunePlans();renderRoles();renderInstructions();renderAnalysis();serialize();});role.dataset.tv2Role=slot;
            const duty=select(Object.fromEntries(catalog.roles[assignment.role].duties.map(k=>[k,catalog.duties[k]])),assignment.duty,value=>{assignment.duty=value;renderRoles();renderInstructions();renderAnalysis();serialize();});duty.dataset.tv2Duty=slot;
            const grid=node('div',undefined,'tv2-fields tv2-role-controls');grid.append(control('Positionsrolle',role),control('Aufgabenstufe',duty));host.append(grid);
        }
        function roleDescription(host,assignment){
            const intent=catalog.roles[assignment.role].intent;
            const groups=[['Typische Laufwege',{wide:'Hält die Breite.',inside:'Rückt nach innen.',run:'Sucht häufiger Vorwärtsläufe.',roam:'Nutzt mehr Positionsfreiheit.',forward:'Beteiligt sich weiter vorne.'}],['Offensivverhalten',{passing:'Bietet Verbindungen im Passspiel.',direct:'Sucht direktere Zuspiele.',dribble:'Versucht häufiger Dribblings.',cross:'Sucht häufiger Flanken.',shoot:'Sucht häufiger Abschlüsse.'}],['Defensivverhalten',{hold:'Sichert häufiger seine Grundposition.',press:'Beteiligt sich stärker am Pressing.',tackle:'Sucht häufiger Zweikämpfe.'}]];
            const description=node('div',undefined,'tv2-role-description');
            groups.forEach(([title,keys])=>{const lines=Object.entries(keys).filter(([key])=>(intent[key]||0)>0).map(([,text])=>text);if(intent.forward<0&&title==='Typische Laufwege')lines.push('Bleibt in einer tieferen Grundposition.');if(lines.length)description.append(node('h4',title),node('p',lines.join(' ')));});
            description.append(node('small','Die Rolle gibt diese Grundtendenzen vor. Aufgabe und individuelle Anweisungen passen sie an.'));
            host.append(description);
        }
        function renderRoles() {
            const host=root.querySelector('[data-tv2-roles]');host.replaceChildren();
            if(studio){host.append(node('h3','Positionsrolle – ausgewählter Spieler'));const selector=select(Object.fromEntries(Object.keys(doc.slots).map(slot=>[slot,label(slot)])),selectedSlot,value=>{selectedSlot=value;renderRoles();renderPlayerOptions();renderInstructions();annotatePitch();});host.append(control('Spieler auswählen',selector));if(doc.slots[selectedSlot]){host.append(playerHeading(selectedSlot));roleEditor(host,selectedSlot);roleDescription(host,doc.slots[selectedSlot]);appendPlayerSummary(host,selectedSlot);}return;}
            for(const [slot,assignment] of Object.entries(doc.slots)) {
                const row=node('div',undefined,'tv2-role-row');
                row.append(node('strong',label(slot)));
                const role=select(Object.fromEntries(Object.entries(rolesFor(assignment.position)).map(([key,item])=>[key,item.label])),assignment.role,value=>{
                    assignment.role=value;
                    const duties=catalog.roles[value].duties;
                    if(!duties.includes(assignment.duty))assignment.duty=duties[0];
                    prunePlans();renderRoles();renderInstructions();renderAnalysis();serialize();
                });
                role.setAttribute('aria-label','Rolle für '+label(slot));
                const duty=select(Object.fromEntries(catalog.roles[assignment.role].duties.map(key=>[key,catalog.duties[key]])),assignment.duty,value=>{
                    assignment.duty=value;renderAnalysis();serialize();
                });
                duty.setAttribute('aria-label','Aufgabe für '+label(slot));
                const edit=node('button','Anweisungen');edit.type='button';
                edit.addEventListener('click',()=>{selectedSlot=slot;renderPlayerOptions();renderInstructions();tab('players');});
                row.append(role,duty,edit);host.append(row);
            }
            if(!host.children.length)host.append(node('p','Bitte zuerst Spielerpositionen in der Aufstellung auswählen.'));
        }
        function renderPlayerOptions() {
            const input=root.querySelector('[data-tv2-player]');
            input.replaceChildren();
            for(const slot of Object.keys(doc.slots)){const option=node('option',label(slot));option.value=slot;input.append(option);}
            if(!doc.slots[selectedSlot])selectedSlot=Object.keys(doc.slots)[0]||'';
            input.value=selectedSlot;
        }
        function renderInstructions() {
            const host=root.querySelector('[data-tv2-instructions]');host.replaceChildren();
            const assignment=doc.slots[selectedSlot];
            if(!assignment){host.append(node('p','Für diesen Platz ist keine Position ausgewählt.'));return;}
            const person=player(selectedSlot);
            if(studio){host.append(playerHeading(selectedSlot));roleEditor(host,selectedSlot);}
            const header=node('div',undefined,'tv2-player-heading');
            if(person.picture) {
                const image=node('img');image.alt='';
                const context=document.querySelector('link[href*="/css/tactics-v2.css"]')?.href.split('/css/')[0]||'';
                image.src=context+'/uploads/player/'+encodeURIComponent(person.picture);
                image.addEventListener('error',()=>image.hidden=true);header.append(image);
            }
            header.append(node('h3',label(selectedSlot)),node('span',catalog.roles[assignment.role].label+' · '+catalog.duties[assignment.duty]));
            if(!studio)host.append(header);host.append(node('p','Die Eignung beschreibt die erfassten Attribute. Den Aktionserfolg berechnet die Match-Engine mit Spielerqualität, Frische, Gegner und Spielsituation.','tv2-aptitude'));
            const grid=node('div',undefined,'tv2-fields');
            for(const [key,item] of Object.entries(instructionsFor(assignment.position))) {
                const input=select({'':'Rollenstandard',...item.values},assignment.instructions[key]||'',value=>{
                    if(value)assignment.instructions[key]=value;else delete assignment.instructions[key];serialize();renderAnalysis();renderInstructions();root.querySelector('[data-tv2-instruction="'+key+'"]')?.focus({preventScroll:true});
                });
                input.dataset.tv2Instruction=key;
                const wrapper=control(item.label,input);
                const aptitude=person.abilities?.[key];
                const description=node('small',aptitude?'Eignung · '+aptitude.label:'Eignung · Attribute nicht erfasst','tv2-aptitude');
                if(aptitude?.attributes) {
                    const entries=Object.entries(aptitude.attributes);
                    const label=key=>payload.attribute_labels?.[key]||key.replaceAll('_',' ');
                    description.title=entries.map(([name,value])=>label(name)+' '+value).join(' · ');
                    const strengths=entries.filter(([,value])=>value>=75).sort((a,b)=>b[1]-a[1]).slice(0,2);
                    const risks=entries.filter(([,value])=>value<55).sort((a,b)=>a[1]-b[1]).slice(0,2);
                    if(strengths.length)description.append(node('span','Stärken: '+strengths.map(([key])=>label(key)).join(', '),'tv2-attribute-note'));
                    if(risks.length)description.append(node('span','Risiken: '+risks.map(([key])=>label(key)).join(', '),'tv2-attribute-note'));
                }
                wrapper.append(description);
                if(studio){const issues=conflicts().filter(w=>w.slot===selectedSlot);if(issues.length&&['runs','positioning','pressing','passing'].includes(key)){const issue=issues.find(w=>key==='runs'?/Vorstöße|Laufwege|Laufziele/.test(w.text):key==='positioning'?/Einrücken|Laufziele/.test(w.text):key==='pressing'?/Pressing/.test(w.text):/Pässe/.test(w.text));if(issue)wrapper.append(node('small',issue.text,'tv2-inline-warning'));}}
                grid.append(wrapper);
            }
            host.append(grid);
            const warnings=conflicts().filter(item=>item.slot===selectedSlot);
            if(warnings.length){const list=node('ul',undefined,'tv2-warnings');for(const warning of warnings)list.append(node('li',warning.text));host.append(list);}
            if(studio)appendPlayerSummary(host,selectedSlot);
        }
        function appendPlayerSummary(host,slot){
            const assignment=doc.slots[slot],person=player(slot),section=node('section',undefined,'tv2-player-summary');section.append(node('h4','Spielerprofil im aktuellen System'),node('p',catalog.roles[assignment.role].label+' · '+catalog.duties[assignment.duty]));
            const list=node('ul');Object.entries(assignment.instructions).forEach(([key,value])=>list.append(node('li',catalog.instructions[key].label+': '+catalog.instructions[key].values[value])));if(!list.children.length)list.append(node('li','Individuelle Anweisungen: Rollenstandard'));section.append(list);
            const attributes=new Map();Object.values(person.abilities||{}).forEach(a=>Object.entries(a?.attributes||{}).forEach(([k,v])=>attributes.set(k,v)));
            const strengths=Array.from(attributes).filter(([,v])=>v>=75),risks=Array.from(attributes).filter(([,v])=>v<55);const text=items=>items.slice(0,3).map(([k,v])=>(payload.attribute_labels?.[k]||k)+' ('+v+')').join(', ');
            if(strengths.length)section.append(node('p','Stärken: '+text(strengths),'tv2-positive'));if(risks.length)section.append(node('p','Kritische Attribute: '+text(risks),'tv2-inline-warning'));if(!attributes.size)section.append(node('p','Für eine Eignung sind keine passenden Attribute erfasst.'));host.append(section);
        }
        function renderSummary(){
            const host=root.querySelector('[data-tv2-summary]');if(!studio||!host)return;host.replaceChildren();
            const plans=node('section',undefined,'tv2-card');plans.append(node('h3','Matchpläne ('+doc.plans.length+'/8)'));
            if(!doc.plans.length)plans.append(node('p','Noch keine situationsabhängigen Änderungen vorbereitet.'));
            doc.plans.slice(0,3).forEach((plan,i)=>plans.append(action((i+1)+'  '+planLabel(plan)+' · P'+plan.priority,()=>{selectedPlan=i;tab('plans');},'tv2-plan-short')));
            if(doc.plans.length>3)plans.append(action('Alle '+doc.plans.length+' Matchpläne anzeigen',()=>tab('plans')));
            const add=action('+ Matchplan hinzufügen',()=>{tab('plans');root.querySelector('[data-tv2-add-plan]').click();});add.disabled=doc.plans.length>=8;plans.append(add);
            const analysis=node('section',undefined,'tv2-card');analysis.append(node('h3','Taktikanalyse · Konfiguration'));
            const warnings=conflicts();analysis.append(node('p',warnings.length?warnings[0].text:'Kein definierter Widerspruch in den gewählten Einstellungen.',warnings.length?'tv2-inline-warning':'tv2-positive'));analysis.append(node('p','Rollen, Breite und Absicherung wirken gemeinsam. Keine Ergebnisprognose.'),action('Analyse öffnen',()=>tab('analysis')));
            const effects=node('section',undefined,'tv2-card');effects.append(node('h3','Gewählte Spielidee'));
            for(const [title,key] of [['Angriff','attack_focus'],['Spieltempo','tempo'],['Pressing','press_intensity'],['Absicherung','defensive_line']]){const row=node('div',undefined,'tv2-config-effect');row.append(node('span',title),node('strong',teamLabel(key)));effects.append(row);}effects.append(node('small','Konfiguration deiner Mannschaft.'));
            host.append(plans,analysis,effects);
        }
        function conflicts() {
            const warnings=[];
            const add=(text,slot)=>warnings.push({text,slot});
            let attackingBacks=0;
            for(const [slot,item] of Object.entries(doc.slots)) {
                const role=catalog.roles[item.role];
                if(['LV','RV'].includes(item.position)&&item.duty==='attack')attackingBacks++;
                if(item.role==='defensive_fullback'&&['more','depth'].includes(item.instructions.runs))add(label(slot)+': Häufige Vorstöße widersprechen der defensiven Grundrolle.',slot);
                if(['inverted_winger','inverted_fullback','inside_forward'].includes(item.role)&&item.instructions.positioning==='wide')add(label(slot)+': Breit bleiben begrenzt das Einrücken der Rolle.',slot);
                if(item.instructions.runs==='depth'&&item.instructions.positioning==='hold')add(label(slot)+': Tiefenläufe und Position halten geben unterschiedliche Laufziele vor.',slot);
                if(item.instructions.runs==='hold'&&item.duty==='attack')add(label(slot)+': Position halten begrenzt die offensiven Laufwege.',slot);
                const fitness=Number(player(slot).fitness);
                if(player(slot).fitness!==null&&fitness>0&&fitness<55&&(doc.team.press_intensity==='high'||doc.team.press_intensity==='very_high'||item.instructions.pressing==='high'))add(label(slot)+': Geringe Frische erhöht das Risiko bei intensivem Pressing.',slot);
                if((role.intent.direct||0)>0&&item.instructions.passing==='safe')add(label(slot)+': Sichere Pässe begrenzen die vertikale Ausrichtung der Rolle.',slot);
            }
            if(attackingBacks>=2)add('Beide Außenverteidiger greifen an. Bei Ballverlusten können die Außenbahnen offen bleiben.');
            if(['high','very_high'].includes(doc.team.press_height)&&['deep','very_deep'].includes(doc.team.defensive_line))add('Hohes Pressing und eine tiefe Abwehrlinie vergrößern die Abstände zwischen den Mannschaftsteilen.');
            if(doc.team.offside_trap==='on'&&['deep','very_deep'].includes(doc.team.defensive_line))add('Eine tiefe Abwehrlinie lässt der Abseitsfalle wenig Raumgewinn. Entscheidend sind die tatsächlichen Spielerpositionen bei der Passabgabe.');
            if(doc.team.tempo==='high'&&doc.team.buildup_risk==='risky')add('Hohes Tempo und riskanter Aufbau erhöhen die Zahl schwieriger Ballaktionen.');
            return warnings;
        }
        function renderAnalysis() {
            const host=root.querySelector('[data-tv2-analysis]');host.replaceChildren();
            if(studio){
                host.append(node('h3','Taktikanalyse'));
                const grid=node('div',undefined,'tv2-analysis-grid');
                const card=(title,lines)=>{const c=node('section',undefined,'tv2-card');c.append(node('h4',title));lines.forEach(t=>c.append(node('p',t)));grid.append(c);};
                const duties={defend:0,support:0,attack:0};Object.values(doc.slots).filter(a=>a.player_id).forEach(a=>duties[a.duty]++);
                card('Offensivstruktur',['Angriffsfokus: '+teamLabel('attack_focus'),'Breite: '+teamLabel('attacking_width'),'Spielaufbau: '+teamLabel('buildup_route'),duties.attack+' Angreifen · '+duties.support+' Unterstützen']);
                card('Defensivstruktur',['Pressinghöhe: '+teamLabel('press_height'),'Intensität: '+teamLabel('press_intensity'),'Defensivlinie: '+teamLabel('defensive_line'),duties.defend+' Verteidigen · nach Ballverlust: '+teamLabel('after_loss')]);
                const issues=conflicts().map(w=>w.text);const assignments=Object.values(doc.slots);
                for(const [wing,back,side] of [['LS','LV','Links'],['RS','RV','Rechts']])if(assignments.some(a=>a.position===wing&&['inverted_winger','inside_forward'].includes(a.role))&&assignments.some(a=>a.position===back&&a.duty==='attack'))issues.unshift(side+': Einrückender Flügel und offensiver Außenverteidiger besetzen unterschiedliche Anspielräume.');
                card('Taktische Wechselwirkungen',issues.length?issues:['Kein definierter Widerspruch erkannt. Spielerqualität und Spielsituation bleiben entscheidend.']);host.append(grid);
                host.append(node('p','Die Mannschaft spielt '+teamLabel('mentality').toLowerCase()+' mit '+teamLabel('passing').toLowerCase()+'. Angriffsfokus: '+teamLabel('attack_focus')+'. Nach Ballgewinn: '+teamLabel('after_gain')+'. Nach Ballverlust: '+teamLabel('after_loss')+'.','tv2-analysis-summary'),node('small','Beschreibt deine Spielidee. Spielerqualität, Gegner und Spielsituation bestimmen den Spielverlauf.'));return;
            }
            const structure=node('section',undefined,'tv2-card');structure.append(node('h3','Struktur und Absicherung'));
            const duties={defend:0,support:0,attack:0};
            for(const item of Object.values(doc.slots))if(item.player_id)duties[item.duty]++;
            const text=Object.entries(duties).map(([key,count])=>count+' × '+catalog.duties[key]).join(' · ');
            structure.append(node('p',text));
            structure.append(node('p','Angriffsfokus · '+catalog.team.attack_focus.values[doc.team.attack_focus]+' / Breite · '+catalog.team.attacking_width.values[doc.team.attacking_width]));
            structure.append(node('p','Pressing · '+catalog.team.press_height.values[doc.team.press_height]+' / '+catalog.team.press_intensity.values[doc.team.press_intensity]));
            host.append(structure);
            const warnings=conflicts();
            const section=node('section',undefined,'tv2-card');
            section.append(node('h3','Wechselwirkungen und Risiken'));
            const list=node('ul');
            for(const warning of warnings)list.append(node('li',warning.text));
            if(!warnings.length)list.append(node('li','Für die gewählten Kombinationen wurde kein definierter Widerspruch erkannt.'));
            if(['left','right'].includes(doc.team.overlap))list.append(node('li','Hinterlaufen schafft eine zusätzliche Außenoption. Der vorstoßende Spieler fehlt bei einem Ballverlust zunächst in seiner Grundposition.'));
            section.append(list);host.append(section);
            const links=[];const assignments=Object.values(doc.slots);
            for(const [wing,back,side] of [['LS','LV','left'],['RS','RV','right']]) {
                const inward=assignments.some(item=>item.position===wing&&(item.role==='inverted_winger'||item.instructions.positioning==='inside'));
                const runner=assignments.some(item=>item.position===back&&(item.duty==='attack'||['both',side].includes(doc.team.overlap)));
                if(inward&&runner)links.push((side==='left'?'Links':'Rechts')+': Einrücken am Flügel und Hinterlaufen schaffen unterschiedliche Anspielräume. Bei Ballverlust muss die Außenbahn abgesichert werden.');
            }
            if(assignments.some(item=>item.role==='deep_playmaker')&&assignments.some(item=>item.instructions.runs==='depth'||item.role==='advanced_forward'))links.push('Tiefer Spielmacher und Tiefenläufe verbinden eine bevorzugte Aufbaustation mit Vorwärtsoptionen. Die Passausführung bleibt von Spielerqualität und Gegenspielern abhängig.');
            if(links.length){const card=node('section',undefined,'tv2-card');card.append(node('h3','Rollenabstimmung'));const items=node('ul');links.forEach(text=>items.append(node('li',text)));card.append(items);host.append(card);}

        }
        function renderPlans() {
            const host=root.querySelector('[data-tv2-plans]');host.replaceChildren();
            if(studio){
                selectedPlan=Math.min(selectedPlan,Math.max(0,doc.plans.length-1));
                const nav=node('nav',undefined,'tv2-plan-list');nav.setAttribute('aria-label','Vorbereitete Matchpläne');
                doc.plans.forEach((plan,i)=>{const b=action((i+1)+'. '+planLabel(plan)+' · Priorität '+plan.priority,()=>{selectedPlan=i;renderPlans();});b.classList.toggle('is-active',selectedPlan===i);b.setAttribute('aria-pressed',String(selectedPlan===i));nav.append(b);});
                if(!doc.plans.length)nav.append(node('p','Noch kein Plan angelegt.'));host.append(nav);
                const add=root.querySelector('[data-tv2-add-plan]');add.disabled=doc.plans.length>=8;add.textContent=doc.plans.length>=8?'Alle acht Matchplanplätze belegt':'+ Matchplan hinzufügen ('+doc.plans.length+'/8)';
            }
            doc.plans.forEach((plan,index)=>{
                const section=node('section',undefined,'tv2-card tv2-plan-editor');
                if(studio){section.hidden=index!==selectedPlan;section.append(node('h3',planLabel(plan)),node('small','Der Plan wird nach Bedingung und Startminute bezeichnet und bei passender Spielsituation berücksichtigt.'));}
                const top=node('div',undefined,'tv2-plan-top');
                const minute=node('input');minute.type='number';minute.min='0';minute.max='120';minute.value=plan.minute;
                minute.addEventListener('change',()=>{plan.minute=Number(minute.value);serialize();});
                const priority=node('input');priority.type='number';priority.min='0';priority.max='99';priority.value=plan.priority;
                priority.addEventListener('change',()=>{plan.priority=Number(priority.value);serialize();});
                const condition=select({any:'Immer',leading:'Bei Führung',trailing:'Bei Rückstand',draw:'Bei Unentschieden',own_red:'Eigene rote Karte',opponent_red:'Gegnerische rote Karte'},plan.condition,value=>{plan.condition=value;serialize();});
                const remove=node('button','Plan entfernen');remove.type='button';
                remove.addEventListener('click',()=>{doc.plans.splice(index,1);selectedPlan=Math.max(0,Math.min(selectedPlan,doc.plans.length-1));renderPlans();serialize();});
                top.append(control('Ab Minute',minute),control('Bedingung',condition),control('Priorität',priority),remove);
                section.append(top);
                const changes=node('div',undefined,'tv2-fields');
                for(const [key,item] of Object.entries(catalog.team)) {
                    const values={'':'Keine Änderung',...item.values};
                    const input=select(values,plan.changes[key]||'',value=>{
                        if(value)plan.changes[key]=value;else delete plan.changes[key];serialize();
                    });
                    changes.append(control(item.label,input));
                }
                const details=node('details');details.append(node('summary','Mannschaftsanweisungen ändern'),changes);
                section.append(details);
                const roleDetails=node('details');roleDetails.append(node('summary','Aufgaben der Positionen ändern'));
                const roleChanges=node('div',undefined,'tv2-fields');
                for(const [slot,item] of Object.entries(doc.slots)) {
                    const values={'':'Keine Änderung',...Object.fromEntries(catalog.roles[item.role].duties.map(key=>[key,catalog.duties[key]]))};
                    const input=select(values,plan.duties?.[slot]||'',value=>{
                        plan.duties=plan.duties||{};if(value)plan.duties[slot]=value;else delete plan.duties[slot];serialize();
                    });
                    roleChanges.append(control(label(slot),input));
                }
                roleDetails.append(roleChanges);section.append(roleDetails);host.append(section);
            });
            root.querySelector('[data-tv2-add-plan]').disabled=doc.plans.length>=8;
        }
        function tab(key) {
            currentTab=key;layout.classList.toggle('is-overview',studio&&key==='lineup');root.dataset.tv2View=key;
            root.querySelectorAll('[data-tv2-tab]').forEach(button=>{
                const active=button.dataset.tv2Tab===key;
                button.setAttribute('aria-selected',String(active));button.tabIndex=active?0:-1;
                root.querySelector('#'+button.getAttribute('aria-controls')).hidden=!(active||(studio&&key==='lineup'&&['team','players'].includes(button.dataset.tv2Tab)));
            });
            // Keep the existing draggable lineup and its standard-situation controls intact.
            if(!studio)form.querySelectorAll('.ftg-workspace, :scope > .cm-page-pane').forEach(item=>{
                item.classList.toggle('tv2-workspace-hidden',key!=='lineup');
            });
            synchronizeWorkspace();
            if(key==='roles')renderRoles();
            if(key==='players'||(studio&&key==='lineup')){renderPlayerOptions();renderInstructions();}
            if(key==='plans')renderPlans();
            if(key==='analysis')renderAnalysis();if(studio)renderSummary();
        }
        enabled.addEventListener('change',serialize);
        name.addEventListener('input',serialize);
        root.querySelector('[data-tv2-player]').addEventListener('change',event=>{selectedSlot=event.target.value;renderInstructions();renderRoles();annotatePitch();});
        root.addEventListener('click',event=>{
            const button=event.target.closest('button');
            if(button?.dataset.tv2Tab){tab(button.dataset.tv2Tab);}
            if(button?.hasAttribute('data-tv2-add-plan')&&doc.plans.length<8) {
                doc.plans.push({minute:70,condition:'trailing',priority:50,changes:{mentality:'attacking'},duties:{}});selectedPlan=doc.plans.length-1;
                renderPlans();serialize();
            }
        });
        root.addEventListener('keydown',event=>{
            const buttons=Array.from(root.querySelectorAll('[data-tv2-tab]'));
            const i=buttons.indexOf(event.target);
            if(i<0||!['ArrowLeft','ArrowRight','Home','End'].includes(event.key))return;
            event.preventDefault();
            const next=event.key==='Home'?0:event.key==='End'?buttons.length-1:(i+(event.key==='ArrowLeft'?-1:1)+buttons.length)%buttons.length;
            buttons[next].click();buttons[next].focus();
        });
        function adopt(value) {
            const loaded=JSON.parse(value);
            Object.assign(doc,loaded);doc.slots={...loaded.slots};
            for(const plan of doc.plans){plan.changes={...plan.changes};plan.duties={...plan.duties};}
            enabled.checked=doc.enabled;name.value=doc.name;
            reconcile();root.querySelector('[data-tv2-team]').replaceChildren();renderTeam();renderRoles();renderPlayerOptions();renderInstructions();renderPlans();renderAnalysis();serialize();
        }
        form.addEventListener('submit',event=>{
            reconcile();serialize();
            const empty=doc.plans.findIndex(plan=>!Object.keys(plan.changes||{}).length&&!Object.keys(plan.duties||{}).length);
            if(empty>=0){event.preventDefault();tab('plans');const note=root.querySelector('[data-tv2-plan-note]');if(note){note.hidden=false;note.textContent='Matchplan '+(empty+1)+' benötigt mindestens eine Änderung. Deine bisherigen Eingaben bleiben erhalten.';}root.querySelector('[data-tv2-plans] input')?.focus();}
        },true);
        setInterval(()=>{
            if(document.hidden)return;
            const external=root.querySelector('[data-tv2-value]').value;
            if(external&&external!==JSON.stringify(doc))adopt(external);
            const signature=Array.from({length:11},(_,i)=>[field('player'+(i+1))?.value,position(i+1)]).flat().join('|');
            if(signature!==slotSignature){slotSignature=signature;reconcile();if(currentTab==='plans')renderPlans();}
            annotatePitch();
        },750);
        reconcile();renderTeam();renderRoles();renderPlayerOptions();renderInstructions();renderAnalysis();renderPlans();serialize();if(studio){root.querySelector('#tv2-panel-players').prepend(node('h3','Positionsrolle & Spieleranweisungen'));tab('lineup');window.FTGStadium?.settleTactics();}
        if(window.FTGLineup) {
            const paste=window.FTGLineup.paste;
            window.FTGLineup.paste=function(fields) {
                paste(fields);
                const saved=fields.find(item=>item.name==='tactics_v2');
                if(saved) {
                    adopt(saved.value);
                }
            };
        }
        window.TacticsV2Workspace={open(key){if(studio)window.FTGStadium.tab('taktik');tab(key);},selectPlayer(id){
            const slot=Object.keys(doc.slots).find(key=>doc.slots[key].player_id===Number(id));
            if(slot){selectedSlot=slot;renderPlayerOptions();renderInstructions();renderRoles();if(!studio||currentTab!=='lineup')tab('players');annotatePitch();}
        }};
        if(studio)document.addEventListener('keydown',event=>{const marker=event.target.closest('#pitch .position');if(shell.dataset.view!=='taktik'||!marker||!['Enter',' '].includes(event.key)||event.target.closest('a,button,input,select'))return;const id=Number(marker.dataset.playerid||marker.querySelector('[data-playerid]')?.dataset.playerid||0);if(id){event.preventDefault();event.stopImmediatePropagation();window.TacticsV2Workspace.selectPlayer(id);}},true);
        document.addEventListener('click',event=>{
            const legacy=event.target.closest('[data-cm-config-tab="taktik"],.ftg-pitch-toolbar button');
            if(!studio&&enabled.checked&&legacy&&(legacy.dataset.cmConfigTab==='taktik'||legacy.textContent.includes('Taktik einstellen'))) {
                event.preventDefault();event.stopImmediatePropagation();tab('team');root.scrollIntoView({block:'nearest'});return;
            }
            const marker=event.target.closest('#pitch .position,#mlcPreviewPitch .mlc-pitch-player');
            if(event.target.closest('[data-swap-player]'))return;
            if(!marker||(!studio&&!enabled.checked)||(studio&&shell.dataset.view!=='taktik')||event.target.closest('a,button,input,select'))return;
            const slot=marker.dataset.playerno||marker.dataset.playerNo||marker.dataset.previewSlot;
            const id=Number(marker.dataset.playerid||marker.querySelector('[data-playerid]')?.dataset.playerid||(slot?field('player'+slot)?.value:0)||0);
            if(id){event.preventDefault();event.stopImmediatePropagation();window.TacticsV2Workspace.selectPlayer(id);}
        },true);
    });
}());
