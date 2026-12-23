(function(){'use strict';
const brandCanvas=document.getElementById('cps-brand-signature');
if(brandCanvas){
    const storage=document.getElementById('cps-brand-strokes');
    let strokes=[];try{strokes=JSON.parse(storage.value||'[]');}catch(e){}
    const ctx=brandCanvas.getContext('2d');let active=null;
    function drawBrand(){ctx.clearRect(0,0,brandCanvas.width,brandCanvas.height);ctx.strokeStyle='#172b4d';ctx.lineWidth=2;ctx.lineCap='round';for(const line of strokes){if(!line.length)continue;ctx.beginPath();for(const [i,p] of line.entries()){const x=p[0]*brandCanvas.width,y=p[1]*brandCanvas.height;i?ctx.lineTo(x,y):ctx.moveTo(x,y);}ctx.stroke();}storage.value=JSON.stringify(strokes);}
    function brandPoint(e){const r=brandCanvas.getBoundingClientRect();return [Math.max(0,Math.min(1,(e.clientX-r.left)/r.width)),Math.max(0,Math.min(1,(e.clientY-r.top)/r.height))];}
    brandCanvas.onpointerdown=e=>{if(strokes.length>=30)return;e.preventDefault();active=[brandPoint(e)];strokes.push(active);brandCanvas.setPointerCapture(e.pointerId);drawBrand();};
    brandCanvas.onpointermove=e=>{if(active&&active.length<500){active.push(brandPoint(e));drawBrand();}};
    brandCanvas.onpointerup=brandCanvas.onpointercancel=()=>{active=null;drawBrand();};
    document.getElementById('cps-brand-clear').onclick=()=>{strokes=[];drawBrand();};drawBrand();
}
const config=document.getElementById('cps-data'),form=document.getElementById('cps-editor');if(!config||!form)return;
const data=JSON.parse(config.textContent),canvas=document.getElementById('cps-canvas'),panel=document.getElementById('cps-properties'),outline=document.getElementById('cps-outline'),state=document.getElementById('cps-save-state');let doc=data.document,selected=null,undo=[],redo=[],dirty=false,saving=false,timer=null,preview=new URLSearchParams(location.search).get("preview")==="1",mutation=0;
const $=id=>document.getElementById(id),copy=v=>JSON.parse(JSON.stringify(v)),node=(tag,text,cls)=>{const e=document.createElement(tag);if(text!==undefined)e.textContent=text;if(cls)e.className=cls;return e;},id=()=>Math.random().toString(36).slice(2)+Date.now().toString(36);
const labels={blog:'Vereinsblog',homepage:'Vereinshomepage',press:'Pressemitteilung',magazine:'Vereinsmagazin',story:'Präsentation',announcement:'Announcement',matchday:'Stadionmagazin',interview:'Interview'};

const typeLabels = {
    heading:'Überschrift', text:'Text', image:'Bild', gallery:'Galerie', quote:'Zitat',
    question:'Frage / Antwort', callout:'Infobox', list:'Liste', table:'Tabelle', divider:'Trenner',
    space:'Abstand', button:'Link', video:'Video', signature:'Unterschrift', pagebreak:'Seite / Folie',
    match:'Spiel', player:'Spieler', club:'Verein', competition:'Wettbewerb', manager:'Manager',
    transfer:'Transfer', shape:'Form',
};

const eventSpec = data.events?.[doc.story_event] || null;
function fillEvent(block,item) {
    if (!eventSpec || block.id !== 'event-object') return;
    const event = doc.story_event;
    const isMatch = block.type === 'match';
    const title = isMatch ? item.name : eventSpec[0] + ' – ' + item.name;
    const selectedFacts = isMatch
        ? [item.position,item.date_label,event==='report' && item.score!=='–'?item.score:'']
        : [item.position,item.date_label];
    if (!doc.title.trim()) doc.title = title;
    if (!doc.subtitle.trim()) doc.subtitle = selectedFacts.filter(Boolean).join(' · ');
    const intro = doc.blocks.find(section => section.id==='event-intro');
    if (!intro || intro.text || intro.html) return;
    if (event === 'report' && item.score !== '–') {
        intro.text = item.home + ' – ' + item.away + ' endete ' + item.score + '.';
    } else if (event === 'preview' && item.date_label) {
        intro.text = 'Die Begegnung ' + item.name + ' ist für den ' + item.date_label + ' angesetzt.';
    } else if (event === 'renewal' && item.date_label) {
        intro.text = item.name + ' hat am ' + item.date_label + ' bei ' + data.clubName + ' verlängert.';
    } else if (block.type === 'transfer' && item.date_label) {
        intro.text = item.name + ' · ' + item.position + ' · ' + item.date_label;
    }
}

let designMode = false;
const graphicActive = () => doc.graphic && (designMode || preview);
const simpleEditing = () => !designMode && !preview;
const simpleButton = (label, action, className) => {
    const button = node('button', label, className);
    button.type = 'button';
    button.onclick = event => { event.stopPropagation(); action(event); };
    return button;
};

function setMode() {
    designMode = !designMode;
    form.classList.toggle('cps-simple', !designMode);
    const button = form.querySelector('[data-cps=mode]');
    button.setAttribute('aria-pressed', String(designMode));
    button.textContent = designMode ? 'Einfacher Editor' : 'Designstudio';
    render();
}

const settingsDialog = $('cps-settings-dialog');
const blockDialog = $('cps-block-dialog');
const settingsPanel = $('cps-settings-slot').firstElementChild;
for (const button of form.querySelectorAll('[data-close-editor-dialog]')) {
    button.onclick = () => button.closest('dialog').close();
}
settingsDialog.onclose = () => {
    settingsPanel.open = false;
    $('cps-settings-slot').append(settingsPanel);
};
blockDialog.onclose = () => { delete blockDialog.dataset.cover; $('cps-block-slot').append(panel); };

function openSettings() {
    $('cps-settings-mount').append(settingsPanel);
    settingsPanel.open = true;
    settingsDialog.showModal();
}

function editBlock(block) {
    selected = block.id;
    showProperties();
    $('cps-block-mount').append(panel);
    blockDialog.showModal();
}

function moveBlock(blockId, index) {
    const from = doc.blocks.findIndex(block => block.id === blockId);
    if (from < 0 || from === index || index < 0 || index >= doc.blocks.length) return;
    mutate(() => {
        const [block] = doc.blocks.splice(from, 1);
        doc.blocks.splice(index, 0, block);
        selected = blockId;
    });
}

function insertGap(index) {
    const gap = node('div', undefined, 'cps-insert-gap');
    const choices = node('div', undefined, 'cps-insert-choices');
    choices.hidden = true;
    const toggle = simpleButton('+', () => {
        const open = choices.hidden;
        for (const other of canvas.querySelectorAll('.cps-insert-choices')) {
            other.hidden = true;
            other.previousElementSibling.setAttribute('aria-expanded', 'false');
        }
        choices.hidden = !open;
        toggle.setAttribute('aria-expanded', String(open));
        if (open) choices.querySelector('button').focus();
    });
    toggle.setAttribute('aria-label', 'Inhalt hier einfügen');
    toggle.setAttribute('aria-expanded', 'false');
    for (const [type,label] of Object.entries(typeLabels)) {
        if (type !== 'shape') choices.append(simpleButton(label, () => add(type,index,true)));
    }
    gap.append(toggle,choices);
    gap.ondragover = event => {
        if (event.dataTransfer.types.includes('application/cps-block') || event.dataTransfer.types.includes('Files')) {
            event.preventDefault();
            event.dataTransfer.dropEffect = event.dataTransfer.types.includes('application/cps-block') ? 'move' : 'copy';
            gap.classList.add('cps-drop-active');
        }
    };
    gap.ondragleave = () => gap.classList.remove('cps-drop-active');
    gap.ondrop = event => {
        event.preventDefault();
        event.stopPropagation();
        gap.classList.remove('cps-drop-active');
        const block = event.dataTransfer.getData('application/cps-block');
        if (block) {
            const from = doc.blocks.findIndex(item => item.id === block);
            moveBlock(block,index - Number(from < index));
        } else if (event.dataTransfer.files.length) {
            insertFiles(event.dataTransfer.files,index);
        }
    };
    return gap;
}

function inlineTools(block) {
    const toolbar = node('div', undefined, 'cps-inline-tools');
    const at = () => doc.blocks.indexOf(block);
    const handle = simpleButton('Ziehen', () => {});
    handle.draggable = true;
    handle.ondragstart = event => {
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('application/cps-block',block.id);
    };
    handle.ondragend = () => canvas.querySelectorAll('.cps-drop-active').forEach(gap=>gap.classList.remove('cps-drop-active'));
    const up = simpleButton('↑', () => moveBlock(block.id,at()-1));
    const down = simpleButton('↓', () => moveBlock(block.id,at()+1));
    up.setAttribute('aria-label','Nach oben verschieben');
    down.setAttribute('aria-label','Nach unten verschieben');
    up.disabled = at() === 0;
    down.disabled = at() === doc.blocks.length-1;
    const edit = simpleButton('Bearbeiten', () => editBlock(block));
    const duplicate = simpleButton('Duplizieren', () => mutate(() => {
        const cloned = {...copy(block),id:id()};
        doc.blocks.splice(at()+1,0,cloned);
        selected = cloned.id;
    }));
    const remove = simpleButton('Löschen', () => mutate(() => {
        doc.blocks.splice(at(),1);
        selected = null;
    }));
    toolbar.append(edit,handle,up,down,duplicate,remove);
    if (['image','gallery','signature'].includes(block.type)) {
        toolbar.prepend(simpleButton(block.type === 'gallery' ? 'Bilder hinzufügen' : 'Bild auswählen', () => chooseMedia(block)));
    }
    return toolbar;
}

const mediaDialog = $('cps-media-dialog');
const mediaInput = $('cps-media-input');
const mediaStatus = $('cps-media-status');
let mediaTarget = null;
let uploading = false;
const mediaAccept = ['image/jpeg','image/png','image/webp'];


function framedImage(url, frame={}) {
    const img = image(url);
    img.dataset.ratio = frame.ratio || 'original';
    img.style.setProperty('--cps-frame-x',(frame.x ?? 50)+'%');
    img.style.setProperty('--cps-frame-y',(frame.y ?? 50)+'%');
    return img;
}

function coverFigure(cover) {
    const frame = doc.cover_frame || {};
    const figure = node('figure',undefined,'cps-cover-figure');
    figure.dataset.align = frame.align || 'center';
    figure.style.width = (frame.width || 100)+'%';
    const img = framedImage(cover.url,frame);
    img.className = 'cps-doc-cover';
    figure.append(img);
    if (frame.caption) figure.append(node('figcaption',frame.caption));
    if (simpleEditing()) figure.append(simpleButton('Titelbild bearbeiten',() => {
        blockDialog.dataset.cover = 'true';
        panel.replaceChildren();
        panel.append(simpleButton('Bild austauschen',() => {blockDialog.close();chooseMedia({type:'cover'});}));
        panel.append(simpleButton('Titelbild entfernen',() => {blockDialog.close();mutate(() => {doc.cover=0;delete doc.cover_media;coverOptions();});}));
        addImageControls(panel,doc.cover_frame || {},value=>doc.cover_frame=value,true);
        $('cps-block-mount').append(panel);
        blockDialog.showModal();
    }));
    return figure;
}

function addImageControls(container, frame, update, cover) {
    const specs = [
        ['ratio','Zuschnitt',[['original','Original'],['wide','16:9'],['landscape','4:3'],['square','Quadratisch'],['portrait','Hochformat']]],
        ['x','Bildausschnitt horizontal',null,50], ['y','Bildausschnitt vertikal',null,50],
    ];
    if (cover) specs.push(['width','Breite in Prozent',null,100],
        ['align','Ausrichtung',[['left','Links'],['center','Zentriert'],['right','Rechts']]],
        ['caption','Bildunterschrift',null,'']);
    for (const [key,label,options,fallback] of specs) {
        const input = node(options?'select':'input');
        if (options) for (const [value,name] of options) {
            const option = node('option',name);
            option.value = value;
            input.append(option);
        }
        if (typeof fallback === 'number') {
            input.type = 'range';
            input.min = key==='width'?20:0;
            input.max = 100;
        }
        input.value = frame[key] ?? fallback ?? options[0][0];
        input.onchange = () => mutate(() => {
            frame = {...frame,[key]:typeof fallback==='number'?Number(input.value):input.value};
            update(frame);
        });
        const field = node('label',label);
        field.append(input);
        container.append(field);
    }
}

function chooseMedia(target) {
    mediaTarget = target;
    mediaInput.multiple = target.type === 'gallery';
    mediaInput.value = '';
    mediaStatus.textContent = '';
    $('cps-media-title').textContent = target.type === 'cover' ? 'Titelbild auswählen'
        : target.type === 'signature' ? 'Unterschriftsbild auswählen'
        : target.type === 'gallery' ? 'Galeriebilder hinzufügen' : 'Bild auswählen';
    const list = $('cps-local-media');
    list.replaceChildren();
    for (const item of data.media) {
        const button = simpleButton(item.name, () => {
            applyMedia(target,[Number(item.id)]);
            if (target.type !== 'gallery') mediaDialog.close();
            else mediaStatus.textContent = 'Bild zur Galerie hinzugefügt.';
        });
        button.prepend(image(item.url));
        list.append(button);
    }
    if (!data.media.length) list.append(node('p','Keine Bilder in der Medienbibliothek.'));
    mediaDialog.showModal();
}

function applyMedia(target, ids) {
    mutate(() => {
        if (target.type === 'cover') {
            doc.cover = ids[0];
            delete doc.cover_media;
        } else if (target.type === 'gallery_item' && doc.blocks.includes(target.block)) {
            target.block.media_ids[target.index] = ids[0];
        } else if (doc.blocks.includes(target)) {
            target.asset = '';
            if (target.type === 'signature') {
                target.signature_media = ids[0];
                target.signature_style = 'uploaded';
                delete target.signature_image;
            } else if (target.type === 'gallery') {
                target.media_ids = [...new Set([...(target.media_ids || []).map(Number), ...ids])].slice(0,10);
            } else {
                target.media_id = ids[0];
                target.media = [];
            }
        }
        coverOptions();
    });
}

async function uploadMedia(files, target) {
    if (uploading || !target) return;
    const capacity = target.type === 'gallery' ? 10 - (target.media_ids || []).length : 1;
    const images = [...files];
    if (!images.length || images.length > capacity || images.some(file => !mediaAccept.includes(file.type))) {
        mediaStatus.textContent = capacity < 1 ? 'Die Galerie enthält bereits zehn Bilder.'
            : 'Bitte bis zu ' + capacity + ' JPG-, PNG- oder WebP-Dateien auswählen.';
        return;
    }
    uploading = true;
    mediaStatus.textContent = 'Bilder werden hochgeladen …';
    const uploaded = [];
    let failure = '';
    try {
        for (const file of images) {
            const payload = new FormData();
            for (const [key,value] of Object.entries({ajax:'1',operation:'upload',team:data.club,csrf:data.token})) {
                payload.set(key,value);
            }
            payload.set('media',file);
            const response = await fetch(form.action,{method:'POST',body:payload});
            const result = await response.json();
            if (!result.ok) throw Error(result.error);
            data.media = result.media;
            uploaded.push(Number(result.id));
        }
    } catch (error) {
        failure = error.message || 'Die Anfrage konnte nicht abgeschlossen werden.';
    } finally {
        uploading = false;
    }
    if (uploaded.length) applyMedia(target,uploaded);
    if (failure) mediaStatus.textContent = (uploaded.length ? uploaded.length + ' Bilder eingefügt. ' : '') + failure;
    else if (mediaDialog.open) mediaDialog.close();
}

function insertFiles(files,index) {
    const block = add(files.length > 1 ? 'gallery' : 'image',index);
    chooseMedia(block);
    uploadMedia(files,block);
}

$('cps-choose-files').onclick = () => mediaInput.click();
mediaInput.onchange = () => uploadMedia(mediaInput.files,mediaTarget);
$('cps-dropzone').ondragover = event => event.preventDefault();
$('cps-dropzone').ondrop = event => {
    event.preventDefault();
    uploadMedia(event.dataTransfer.files,mediaTarget);
};
mediaDialog.oncancel = event => { if (uploading) event.preventDefault(); };
mediaDialog.querySelector('[data-close-editor-dialog]').onclick = () => { if (!uploading) mediaDialog.close(); };
$('cps-clipboard-image').onclick = async () => {
    try {
        const files = [];
        for (const item of await navigator.clipboard.read()) {
            const type = item.types.find(mime => mediaAccept.includes(mime));
            if (type) files.push(new File([await item.getType(type)],'Zwischenablage.' + type.split('/')[1],{type}));
        }
        if (!files.length) throw Error();
        uploadMedia(files,mediaTarget);
    } catch {
        mediaStatus.textContent = 'Drücke Strg+V oder ⌘V, um das kopierte Bild einzufügen.';
    }
};
document.addEventListener('paste', event => {
    if (preview || (form.querySelector('dialog[open]') && !mediaDialog.open)) return;
    const files = [...(event.clipboardData?.files || [])].filter(file => mediaAccept.includes(file.type));
    if (!files.length || (!mediaDialog.open && !canvas.contains(event.target))) return;
    event.preventDefault();
    event.stopPropagation();
    if (mediaDialog.open) uploadMedia(files,mediaTarget);
    else {
        const block = getBlock();
        if (block && ['image','gallery','signature'].includes(block.type)) {
            chooseMedia(block);
            uploadMedia(files,block);
        } else {
            const index = block ? doc.blocks.indexOf(block)+1 : doc.blocks.length;
            insertFiles(files,index);
        }
    }
},true);

function history(){undo.push(copy(doc));if(undo.length>40)undo.shift();redo=[];}
function editableSaveMode(){return data.status==='scheduled'?'schedule':'draft';}
function change(){dirty=true;mutation++;state.textContent='Ungespeicherte Änderungen';clearTimeout(timer);if(data.status!=='published')timer=setTimeout(()=>save(editableSaveMode(),true),1800);words();}
function mutate(fn){history();fn();render();change();}
function getBlock(){return doc.blocks.find(b=>b.id===selected);}
function safeHTML(html){const t=document.createElement('template');t.innerHTML=String(html||'');for(const el of t.content.querySelectorAll('*')){if(!['P','DIV','SPAN','BR','B','STRONG','I','EM','U','S','STRIKE','DEL','UL','OL','LI','BLOCKQUOTE','H1','H2','H3','H4','H5','H6','TABLE','TBODY','THEAD','TR','TD','TH','HR','SUP','SUB','A'].includes(el.tagName)){el.remove();continue;}for(const a of [...el.attributes])if(a.name!=='style'||!/^(?:(?:text-align|font-weight|font-style|text-decoration|color|font-size):[ #\w.,%-]+;?\s*)+$/i.test(a.value))el.removeAttribute(a.name);}return t.innerHTML;}
function image(url){const img=node('img');if(url&&(/^(?:https?:\/\/|\/)/i).test(url))img.src=url;img.alt='';return img;}
function media(mid){return data.media.find(x=>Number(x.id)===Number(mid));}
function paintSignature(c,strokes){const ctx=c.getContext('2d');ctx.clearRect(0,0,c.width,c.height);ctx.strokeStyle='#132b52';ctx.lineWidth=2;ctx.lineCap='round';ctx.lineJoin='round';for(const line of strokes||[]){if(line.length<2)continue;ctx.beginPath();ctx.moveTo(line[0][0]*c.width,line[0][1]*c.height);for(const p of line.slice(1))ctx.lineTo(p[0]*c.width,p[1]*c.height);ctx.stroke();}}
function signature(b){const wrap=node('div',undefined,'cps-signature');if(b.signature_style&&b.signature_style!=='drawn'){const name=b.signer||data.manager;const mark=b.signature_style==='uploaded'?media(b.signature_media):null;if(mark)wrap.append(image(mark.url));else wrap.append(node('div',name,'cps-signature-mark '+b.signature_style));wrap.append(node('strong',name),node('div',(b.signer_role||'Manager')+' · '+data.clubName));if(b.signature_logo&&data.logo)wrap.append(image(data.logo));return wrap;}const c=node('canvas');c.width=460;c.height=200;paintSignature(c,b.strokes);wrap.append(c,node('strong',b.signer||data.manager),node('div',(b.signer_role||'Manager')+' · '+data.clubName));if(b.signature_logo&&data.logo)wrap.append(image(data.logo));if(!preview&&!(doc.graphic&&b.layout&&b.layout.locked)){let line=null;const point=e=>{const r=c.getBoundingClientRect();return [Math.max(0,Math.min(1,(e.clientX-r.left)/r.width)),Math.max(0,Math.min(1,(e.clientY-r.top)/r.height))];};c.addEventListener('pointerdown',e=>{e.preventDefault();history();line=[point(e)];c.setPointerCapture(e.pointerId);});c.addEventListener('pointermove',e=>{if(!line)return;line.push(point(e));paintSignature(c,[...(b.strokes||[]),line]);});const end=()=>{if(!line)return;b.strokes=[...(b.strokes||[]),line];line=null;change();};c.addEventListener('pointerup',end);c.addEventListener('pointercancel',end);}return wrap;}
function editable(b,tag='div',rich=false){const e=node(tag);if(rich)e.innerHTML=safeHTML(b.html||b.text||'');else e.textContent=b.text||'';if(!preview&&!(doc.graphic&&b.layout&&b.layout.locked)){e.contentEditable='true';e.spellcheck=true;e.addEventListener('focus',()=>{selected=b.id;canvas.querySelectorAll('.selected').forEach(x=>x.classList.remove('selected'));showProperties();e.closest('.cps-doc-block').classList.add('selected');});e.addEventListener('beforeinput',()=>{if(!e.dataset.history){history();e.dataset.history='1';}});e.addEventListener('blur',()=>delete e.dataset.history);e.addEventListener('input',()=>{if(rich)b.html=safeHTML(e.innerHTML);else b.text=e.textContent;change();});e.addEventListener('paste',ev=>{ev.preventDefault();document.execCommand('insertText',false,ev.clipboardData.getData('text/plain'));});}return e;}
const graphicFormats=['magazine','story','announcement','matchday'];let selectedItems=new Set(),snap=true,grid=true;
const clamp=(v,min,max)=>Math.max(min,Math.min(max,Number(v)||0));
function layout(b,index=0){return b.layout||(b.layout={x:5+(index%2)*48,y:5+Math.floor(index/2)%4*23,w:44,h:21,angle:0,z:index+1,opacity:100,bg:'#ffffff',bg2:'#ffffff',fill:'none',border:0,borderColor:'#172B4D',radius:0,fit:'cover',cropX:50,cropY:50,shadow:false,locked:false,group:''});}
function graphicStyle(el,l){Object.assign(el.style,{left:l.x+'%',top:l.y+'%',width:l.w+'%',height:l.h+'%',zIndex:l.z,transform:'rotate('+l.angle+'deg)',opacity:l.opacity/100,background:l.fill==='gradient'?'linear-gradient(135deg,'+l.bg+','+l.bg2+')':l.fill==='solid'?l.bg:'transparent',border:l.border+'px solid '+l.borderColor,borderRadius:l.radius+'%',boxShadow:l.shadow?'0 8px 18px #0004':'none','--cps-fit':l.fit});el.style.setProperty('--cps-fit',l.fit);el.style.setProperty('--cps-crop',l.cropX+'% '+l.cropY+'%');}
function pageBlocks(b){let page=[];for(const x of doc.blocks){if(x.type==='pagebreak'){if(page.includes(b))return page;page=[];}else page.push(x);}return page;}
function graphicSelection(b){const page=pageBlocks(b);const group=layout(b).group;return page.filter(x=>selectedItems.has(x.id)||x.id===b.id||(group&&layout(x).group===group));}
function pointerGraphic(e,b,el,resize){if(preview||layout(b).locked)return;e.preventDefault();e.stopPropagation();selected=b.id;if(!selectedItems.has(b.id))selectedItems=new Set([b.id]);const items=resize?[b]:graphicSelection(b).filter(x=>!layout(x).locked);history();const rect=el.parentElement.getBoundingClientRect(),initial=items.map(x=>[x,copy(layout(x))]),x0=e.clientX,y0=e.clientY;const handle=e.currentTarget;handle.setPointerCapture(e.pointerId);const align=v=>snap?Math.round(v/2)*2:v;
 const move=ev=>{let dx=(ev.clientX-x0)/rect.width*100,dy=(ev.clientY-y0)/rect.height*100;if(!resize){dx=clamp(dx,Math.max(...initial.map(([,l])=>-l.x)),Math.min(...initial.map(([,l])=>100-l.x-l.w)));dy=clamp(dy,Math.max(...initial.map(([,l])=>-l.y)),Math.min(...initial.map(([,l])=>100-l.y-l.h)));}for(const [x,old] of initial){const l=layout(x);if(resize){l.w=clamp(align(old.w+dx),5,100-l.x);l.h=clamp(align(old.h+dy),5,100-l.y);}else{l.x=clamp(align(old.x+dx),0,100-l.w);l.y=clamp(align(old.y+dy),0,100-l.h);}const target=[...canvas.querySelectorAll('[data-block]')].find(v=>v.dataset.block===x.id);if(target)graphicStyle(target,l);}};
 const end=()=>{handle.removeEventListener('pointermove',move);handle.removeEventListener('pointerup',end);handle.removeEventListener('pointercancel',end);render();change();};handle.addEventListener('pointermove',move);handle.addEventListener('pointerup',end);handle.addEventListener('pointercancel',end);
}
function graphicPage(){const page=node('div',undefined,'cps-doc-page'+(graphicActive()?' cps-graphic-page'+(grid&&!preview?' cps-grid':''):''));return page;}
function graphicControls(b){const l=layout(b);panel.append(node('h4','Position & Ebene'));for(const [key,label,min,max] of [['x','X (%)',0,100],['y','Y (%)',0,100],['w','Breite (%)',5,100],['h','Höhe (%)',5,100],['angle','Drehung',-180,180],['z','Ebene',0,500],['opacity','Deckkraft (%)',10,100],['border','Rahmen (px)',0,12],['radius','Rundung / Maske (%)',0,50],['cropX','Bildzuschnitt X (%)',0,100],['cropY','Bildzuschnitt Y (%)',0,100]])input(label,l[key],v=>{l[key]=clamp(v,min,max);l.x=clamp(l.x,0,100-l.w);l.y=clamp(l.y,0,100-l.h);l.w=clamp(l.w,5,100-l.x);l.h=clamp(l.h,5,100-l.y);},'number');select('Fläche',[['none','Transparent'],['solid','Farbe'],['gradient','Farbverlauf']],l.fill,v=>l.fill=v);input('Hintergrund',l.bg,v=>l.bg=v,'color');input('Verlaufsfarbe',l.bg2,v=>l.bg2=v,'color');input('Rahmenfarbe',l.borderColor,v=>l.borderColor=v,'color');select('Bildanpassung',[['cover','Zuschneiden'],['contain','Ganzes Bild']],l.fit,v=>l.fit=v);for(const [key,label] of [['shadow','Schatten'],['locked','Element sperren']]){const e=node('input');e.type='checkbox';e.checked=!!l[key];if(key==='locked')e.dataset.unlock='1';e.onchange=()=>mutate(()=>l[key]=e.checked);field(label,e);}
 const actions=[['Nach vorne',()=>l.z=Math.min(500,Math.max(...pageBlocks(b).map(x=>layout(x).z))+1)],['Nach hinten',()=>l.z=Math.max(0,Math.min(...pageBlocks(b).map(x=>layout(x).z))-1)],['Gruppieren',()=>{const group=id();graphicSelection(b).filter(x=>!layout(x).locked).forEach(x=>layout(x).group=group);}],['Gruppierung lösen',()=>graphicSelection(b).forEach(x=>layout(x).group='')],['Links ausrichten',()=>{const list=graphicSelection(b).filter(x=>!layout(x).locked);const x=Math.min(...list.map(v=>layout(v).x));list.forEach(v=>layout(v).x=x);}],['Oben ausrichten',()=>{const list=graphicSelection(b).filter(x=>!layout(x).locked);const y=Math.min(...list.map(v=>layout(v).y));list.forEach(v=>layout(v).y=y);}],['Horizontal verteilen',()=>{const list=graphicSelection(b).filter(x=>!layout(x).locked).sort((a,b)=>layout(a).x-layout(b).x);if(list.length<3)return;const start=layout(list[0]).x,end=layout(list.at(-1)).x;list.forEach((v,i)=>layout(v).x=clamp(start+(end-start)*i/(list.length-1),0,100-layout(v).w));}]];for(const [label,fn] of actions){const btn=node('button',label);btn.type='button';btn.disabled=l.locked;btn.onclick=()=>mutate(fn);panel.append(btn);}panel.append(node('small','Umschalt-Klick wählt mehrere Elemente.'));
}
function makeBlock(b){const el=node('div',undefined,'cps-doc-block'+(selected===b.id?' selected':''));el.dataset.block=b.id;el.style.textAlign=b.align||'left';if(b.width)el.style.width=b.width+'%';if(b.rotation)el.style.transform='rotate('+b.rotation+'deg)';const t=b.type;if(graphicActive()&&t!=='pagebreak'){el.classList.add('cps-graphic-element');el.style.setProperty('--cps-font-scale',(b.size||18)/8+'cqw');graphicStyle(el,layout(b));if(selectedItems.has(b.id))el.classList.add('multi-selected');}
 if(t==='text'||t==='callout'||t==='question'||t==='quote'){const e=editable(b,t==='quote'?'blockquote':'div',true);if(b.size)e.style.fontSize=b.size+'px';el.append(e);if(t==='quote'||t==='question')el.append(node('small',b.attribution||''));}
 else if(t==='heading'){const e=editable(b,'h2');e.style.fontSize=(b.size||24)+'px';el.append(e);}
 else if(t==='list'||t==='table'){if(!preview&&!(doc.graphic&&b.layout&&b.layout.locked)){const e=node('textarea');e.value=b.text||'';e.placeholder=t==='list'?'Ein Punkt je Zeile':'Spalten mit | trennen';e.oninput=()=>{b.text=e.value;change();};el.append(e);}else if(t==='list'){const list=node('ul');for(const item of (b.text||'').split('\n'))list.append(node('li',item));el.append(list);}else{const table=node('table',undefined,'cps-table');for(const line of (b.text||'').split('\n')){const tr=node('tr');for(const cell of line.split('|'))tr.append(node('td',cell));table.append(tr);}el.append(table);}}
 else if(t==='image'||t==='gallery'){const ids=t==='image'?[b.media_id]:b.media_ids||[];const gallery=node('div',undefined,t==='gallery'?'cps-doc-gallery':'');for(const [index,mid] of ids.entries()){const m=media(mid)||(b.media||[]).find(x=>Number(x.id)===Number(mid));if(m){const picture=framedImage(m.url,b.image_frame);if(t==='gallery'&&simpleEditing()){const figure=node('figure');figure.append(picture,simpleButton('Bild austauschen',()=>chooseMedia({type:'gallery_item',block:b,index}),'cps-gallery-replace'));gallery.append(figure);}else gallery.append(picture);}}if(!gallery.childNodes.length&&b.asset==='stadium'&&data.stadiumAsset)gallery.append(framedImage(data.stadiumAsset.url,b.image_frame));if(!gallery.childNodes.length)gallery.append(node('p','Bild aus der Medienbibliothek auswählen'));el.append(gallery);if(b.caption || simpleEditing()){const caption=node('small',b.caption||'','cps-inline-caption');if(simpleEditing()){caption.contentEditable='plaintext-only';caption.dataset.placeholder='Bildunterschrift';caption.oninput=()=>{b.caption=caption.textContent;change();};}el.append(caption);}}
 else if(['match','player','club','competition','manager','transfer'].includes(t)){let s=b.snapshot;if(!s){if(t==='match'){const m=data.matches.find(x=>Number(x.match_id)===Number(b.ref));if(m)s={home:m.home_name,away:m.guest_name,score:Number(m.berechnet)===1?m.home_goals+':'+m.guest_goals:'–',date:m.match_date};}else if(t==='player'){const p=data.players.find(x=>Number(x.id)===Number(b.ref));if(p)s={name:p.name,position:p.position,picture:p.picture};}else if(t==='club'&&!b.ref)s={name:data.clubName,logo:data.logo};}const fact=node('div',undefined,'cps-doc-fact cps-object-'+(b.variant||'compact'));if(s){if(s.logo||s.picture)fact.append(image(s.logo||s.picture));fact.append(node('strong',s.home?s.home+' '+s.score+' '+s.away:s.name),node('span',s.position||''));}else fact.append(node('p','Spielweltobjekt auswählen'));el.append(fact);}
 else if(t==='shape')el.append(node('div',undefined,'cps-shape'));else if(t==='signature')el.append(signature(b));else if(t==='divider')el.append(node('hr'));else if(t==='space')el.style.height='38px';else if(t==='pagebreak')el.append(node('div',b.text||'Neue Seite / Folie','cps-pagebreak'));else if(t==='button')el.append(node('span',b.text||'Link','cps-primary'));else if(t==='video')el.append(node('p',b.url||'Video-Adresse eingeben'));
if(!preview&&objectTypes.includes(t)&&!(doc.graphic&&b.layout?.locked)){const choose=node('button','Objekt auswählen','cps-inline-picker');choose.type='button';choose.onclick=event=>{event.stopPropagation();openObjectPicker(b);};el.append(choose);} if(simpleEditing()&&!(doc.graphic&&b.layout?.locked)){
    el.append(inlineTools(b));
    if(['image','gallery','signature'].includes(t)){
        el.ondragover=event=>{if(event.dataTransfer.types.includes('Files'))event.preventDefault();};
        el.ondrop=event=>{if(event.dataTransfer.files.length){event.preventDefault();event.stopPropagation();chooseMedia(b);uploadMedia(event.dataTransfer.files,b);}};
    }
} if(!preview){el.addEventListener('click',ev=>{if(graphicActive()&&ev.shiftKey){if(selectedItems.size===0&&selected)selectedItems.add(selected);if(selectedItems.has(b.id))selectedItems.delete(b.id);else selectedItems.add(b.id);selected=b.id;render();return;}selectedItems=new Set([b.id]);selected=b.id;canvas.querySelectorAll('.selected').forEach(x=>x.classList.remove('selected'));el.classList.add('selected');pickerSlot.closest('aside').scrollTop=0;showProperties();});const del=node('button','×','cps-delete');del.type='button';del.onclick=e=>{e.stopPropagation();mutate(()=>{doc.blocks=doc.blocks.filter(x=>x.id!==b.id);selected=null;});};el.append(del);if(graphicActive()&&t!=='pagebreak'&&!layout(b).locked){for(const [cls,legend,isResize] of [['cps-move','✥',false],['cps-resize','◢',true]]){const handle=node('button',legend,cls);handle.type='button';handle.title=isResize?'Größe ändern':'Element verschieben';handle.onpointerdown=e=>pointerGraphic(e,b,el,isResize);el.append(handle);}}if(graphicActive()&&layout(b).locked){del.disabled=true;el.classList.add('cps-locked');}}return el;}
function render(){const graphics=graphicFormats.includes(doc.format);for(const e of document.querySelectorAll("[data-graphic]"))e.hidden=!graphics;for(const e of document.querySelectorAll("[data-graphic-only]"))e.hidden=!doc.graphic;const toggle=document.querySelector("[data-cps=graphic]");if(toggle)toggle.textContent=doc.graphic?"Blocklayout":"Grafikeditor";canvas.className='cps-document cps-format-'+doc.format+' cps-layout-'+(doc.design_layout||'standard')+(canvas.classList.contains('viewport-mobile')?' viewport-mobile':canvas.classList.contains('viewport-tablet')?' viewport-tablet':'');canvas.style.setProperty('--article-primary',doc.brand.primary);canvas.style.setProperty('--article-secondary',doc.brand.secondary);canvas.style.setProperty('--article-accent',doc.brand.accent);canvas.style.fontFamily=doc.brand.font+',Arial,sans-serif';canvas.replaceChildren();const head=node('header',undefined,'cps-doc-head');if(data.logo)head.append(image(data.logo));const brand=node('div');brand.append(node('b',data.clubName),node('small',labels[doc.format]||'Vereinsnews'));head.append(brand);canvas.append(head);const cover=media(doc.cover)||doc.cover_media;if(cover&&doc.format==='homepage')canvas.append(coverFigure(cover));const title=node('h1',doc.title||'Beitragstitel');title.id='cps-preview-title';if(!preview){title.setAttribute('role','textbox');title.setAttribute('aria-label','Beitragstitel');title.dataset.placeholder='Beitragstitel';if(!doc.title)title.textContent='';title.contentEditable='plaintext-only';title.oninput=()=>{doc.title=title.textContent;$('cps-title').value=doc.title;change();};}const subtitle=node('p',doc.subtitle,'cps-doc-subtitle');if(!preview){subtitle.contentEditable='plaintext-only';subtitle.dataset.placeholder='Teaser hinzufügen';subtitle.setAttribute('aria-label','Teaser');subtitle.oninput=()=>{doc.subtitle=subtitle.textContent;$('cps-subtitle').value=doc.subtitle;change();};}canvas.append(title,subtitle);if(cover&&doc.format!=='homepage')canvas.append(coverFigure(cover));if(simpleEditing())canvas.append(simpleButton(cover?'Titelbild austauschen':'Titelbild hinzufügen',()=>chooseMedia({type:'cover'}),'cps-cover-action'));let page=graphicPage();canvas.append(page);for(const [index,b] of doc.blocks.entries()){if(simpleEditing())page.append(insertGap(index));if(b.type==='pagebreak'){if(!preview&&!simpleEditing())canvas.append(makeBlock(b));page=graphicPage();canvas.append(page);}else page.append(makeBlock(b));}if(simpleEditing())page.append(insertGap(doc.blocks.length));if(doc.brand.footer)canvas.append(node('footer',doc.brand.footer,'cps-doc-footer'));renderOutline();renderPageStrip();showProperties();words();}
function documentPages(){
    const pages=[{marker:null,blocks:[]}];
    for(const block of doc.blocks){if(block.type==='pagebreak')pages.push({marker:block,blocks:[]});else pages.at(-1).blocks.push(block);}
    return pages;
}
function replacePages(pages){
    doc.blocks=[];
    pages.forEach((page,index)=>{
        if(index){const marker=page.marker||{id:id(),type:'pagebreak',text:''};doc.blocks.push(marker);}
        doc.blocks.push(...page.blocks);
    });
    selected=null;
}
function renderPageStrip(){
    const strip=$('cps-page-strip');if(!strip)return;strip.replaceChildren();
    if(!['homepage','magazine','story','matchday','announcement'].includes(doc.format)&&!doc.graphic)return;
    const pages=documentPages(), elements=[...canvas.querySelectorAll('.cps-doc-page')];
    pages.forEach((page,index)=>{
        const card=node('div',undefined,'cps-page-thumb');
        const open=node('button');open.type='button';open.title='Seite '+(index+1)+' anzeigen';
        const thumbnail=node('div',undefined,'cps-page-mini');
        if(elements[index]){
            const clone=elements[index].cloneNode(true);
            for(const x of clone.querySelectorAll('button,[contenteditable],[id]')){if(x.tagName==='BUTTON')x.remove();else{x.removeAttribute('contenteditable');x.removeAttribute('id');}}
            thumbnail.append(clone);
        }
        open.append(thumbnail,node('span',String(index+1)+' · '+(page.marker?.text||'Seite')));
        open.onclick=()=>elements[index]?.scrollIntoView({block:'center',behavior:'smooth'});
        const actions=node('div',undefined,'cps-page-actions');
        for(const [label,delta] of [['←',-1],['→',1]]){
            const move=node('button',label);move.type='button';move.title='Seite verschieben';
            move.setAttribute('aria-label',delta<0?'Seite nach links verschieben':'Seite nach rechts verschieben');
            move.disabled=index+delta<0||index+delta>=pages.length;
            move.onclick=()=>mutate(()=>{[pages[index],pages[index+delta]]=[pages[index+delta],pages[index]];replacePages(pages);});actions.append(move);
        }
        const duplicate=node('button','Duplizieren');duplicate.type='button';
        duplicate.onclick=()=>mutate(()=>{const clone=copy(page);clone.marker={id:id(),type:'pagebreak',text:page.marker?.text||''};for(const b of clone.blocks)b.id=id();pages.splice(index+1,0,clone);replacePages(pages);});actions.append(duplicate);
        const remove=node('button','×');remove.type='button';remove.disabled=pages.length===1;
        remove.title='Seite löschen';remove.setAttribute('aria-label',remove.title);remove.onclick=()=>{if(confirm('Seite mit allen Elementen löschen?'))mutate(()=>{pages.splice(index,1);replacePages(pages);});};actions.append(remove);
        card.append(open,actions);strip.append(card);
    });
    const addPage=node('button','+ Seite hinzufügen');addPage.type='button';addPage.onclick=()=>mutate(()=>{doc.blocks.push({id:id(),type:'pagebreak',text:''});});strip.append(addPage);
}
function renderOutline(){outline.replaceChildren();doc.blocks.forEach((b,index)=>{const row=node('div',undefined,'cps-outline-item'),button=node('button',(index+1)+'. '+(typeLabels[b.type]||'Inhalt')),up=node('button','↑'),down=node('button','↓'),dup=node('button','+'),del=node('button','×');del.title='Block löschen';del.onclick=()=>mutate(()=>{doc.blocks.splice(index,1);if(selected===b.id)selected=null;});for(const x of [button,up,down,dup,del])x.type='button';button.onclick=()=>{selected=b.id;render();};up.onclick=()=>{if(index>0)mutate(()=>{[doc.blocks[index-1],doc.blocks[index]]=[doc.blocks[index],doc.blocks[index-1]];});};down.onclick=()=>{if(index+1<doc.blocks.length)mutate(()=>{[doc.blocks[index+1],doc.blocks[index]]=[doc.blocks[index],doc.blocks[index+1]];});};dup.onclick=()=>mutate(()=>{const clone=copy(b);clone.id=id();doc.blocks.splice(index+1,0,clone);selected=clone.id;});row.draggable=!(doc.graphic&&b.layout&&b.layout.locked);if(!row.draggable){up.disabled=true;down.disabled=true;}row.ondragstart=e=>e.dataTransfer.setData('application/cps-block',b.id);row.ondragover=e=>e.preventDefault();row.ondrop=e=>{e.preventDefault();const from=doc.blocks.findIndex(x=>x.id===e.dataTransfer.getData('application/cps-block'));if(from>=0)mutate(()=>{const [m]=doc.blocks.splice(from,1);doc.blocks.splice(index,0,m);});};row.classList.toggle("selected",selected===b.id);row.append(button,up,down,dup,del);outline.append(row);});}
function field(label,element){const l=node('label',label);l.append(element);panel.append(l);}function input(label,value,onchange,type='text'){const e=node('input');e.type=type;e.value=value??'';e.onchange=()=>mutate(()=>onchange(e.value));field(label,e);}function select(label,values,value,onchange){const e=node('select');for(const [v,t] of values){const o=node('option',t);o.value=v;e.append(o);}e.value=value||'';e.onchange=()=>mutate(()=>onchange(e.value));field(label,e);}

const objectTypes = ['player', 'club', 'match', 'competition', 'manager', 'transfer'];
const pickerPreferences = new Map();
const picker = document.getElementById('cps-object-picker');
const pickerSlot = document.getElementById('cps-object-slot');
const objectDialog = document.getElementById('cps-object-dialog');
objectDialog.querySelector('button').onclick = closeObjectPicker;
objectDialog.addEventListener('close', () => pickerSlot.append(picker));

let stopPickerSearch = () => {};

function closeObjectPicker() {
    pickerSlot.append(picker);
    objectDialog.close();
}

function openObjectPicker(block) {
    selected = block.id;
    selectedItems = new Set([block.id]);
    render();
    objectDialog.querySelector('.cps-dialog-picker').append(picker);
    objectDialog.showModal();
    picker.querySelector('input[type=search]')?.focus();
}

function renderObjectPicker(block) {
    stopPickerSearch();
    picker.replaceChildren();
    picker.hidden = !block || preview || !objectTypes.includes(block.type);
    if (picker.hidden) return;
    if (!pickerPreferences.has(block.id)) pickerPreferences.set(block.id, {
        scope: 'club', query: '', team: block.source === 'youth' ? 'youth' : '',
        status: block.id==='event-object' ? eventSpec?.[3] || '' : '',
        source: ['loan', 'loan_end', 'cup', 'youth_league'].includes(block.source) ? block.source : '',
    });
    const filters = pickerPreferences.get(block.id);
    const heading = node('h3', {
        player: 'Spieler auswählen', club: 'Verein auswählen', match: 'Spiel auswählen',
        competition: 'Wettbewerb auswählen', manager: 'Manager auswählen', transfer: 'Transfer auswählen',
    }[block.type]);
    const scopes = node('div', undefined, 'cps-picker-scopes');
    const choices = [['club', 'Mein Verein'], ['world', 'Spielwelt']];
    if (data.canSearchAll) choices.push(['admin', 'Gesamte Spielwelt']);
    if (block.id==='event-object') choices.splice(1);
    const search = node('input');
    search.type = 'search';
    search.setAttribute('aria-label', heading.textContent);
    search.placeholder = 'Suchen …';
    search.value = filters.query;
    const details = node('details', undefined, 'cps-picker-filters');
    details.open = Boolean(filters.filtersOpen);
    details.ontoggle = () => filters.filtersOpen = details.open;
    details.append(node('summary', 'Filter'));
    const controls = node('div', undefined, 'cps-picker-fields');
    details.append(controls);
    const results = node('div', undefined, 'cps-object-results');
    results.setAttribute('aria-live', 'polite');
    let pending;
    let request;
    stopPickerSearch = () => {
        clearTimeout(pending);
        request?.abort();
    };

    function filter(key, label, options, placeholder) {
        const input = node(options ? 'select' : 'input');
        if (options) {
            for (const [value, text] of options) {
                const option = node('option', text);
                option.value = value;
                input.append(option);
            }
        } else {
            input.placeholder = placeholder;
            input.maxLength = 100;
        }
        input.value = filters[key] || '';
        input.onchange = () => {
            filters[key] = input.value;
            if (key === 'status' && block.type === 'transfer') filters.source = '';
            load();
        };
        const field = node('label', label);
        field.append(input);
        controls.append(field);
    }

    async function load() {
        request?.abort();
        request = new AbortController();
        const signal = request.signal;
        results.replaceChildren(node('p', 'Suche läuft …'));
        const payload = new FormData();
        const {filtersOpen, ...params} = filters;
        for (const [key, value] of Object.entries({
            ajax: '1', team: data.club, csrf: data.token, operation: 'object_search',
            type: block.type, selection_team: params.team, ...Object.fromEntries(
                Object.entries(params).filter(([key]) => key !== 'team')
            ),
        })) payload.set(key, value);
        try {
            const response = await fetch(form.action, {method: 'POST', body: payload, signal});
            const data = await response.json();
            if (!data.ok) throw Error(data.error);
            results.replaceChildren();
            for (const item of data.items) {
                const row = node('div', undefined, 'cps-picker-row');
                const choose = node('button');
                choose.type = 'button';
                choose.setAttribute('aria-pressed', Number(block.ref) === Number(item.id)
                    && (block.source || '') === (item.source || ''));
                if (item.picture || item.logo) choose.append(image(item.picture || item.logo));
                const caption = node('span');
                caption.append(node('strong', item.name), node('small',
                    [item.position, item.squad_label, item.date_label, item.world_status].filter(Boolean).join(' · ')
                ));
                choose.append(caption);
                choose.onclick = () => {
                    if (objectDialog.open) closeObjectPicker();
                    mutate(() => {
                        block.ref = Number(item.id);
                        block.source = item.source || '';
                        block.snapshot = item;
                        fillEvent(block,item);
                        syncInputs();
                    });
                };
                row.append(choose);
                if (item.profile_url) {
                    const link = node('a', 'Profil ↗');
                    link.href = item.profile_url;
                    link.target = '_blank';
                    link.rel = 'noopener';
                    row.append(link);
                }
                results.append(row);
            }
            if (!results.childElementCount) results.append(node('p', 'Keine Treffer.'));
        } catch (error) {
            if (!signal.aborted) results.replaceChildren(node('p', 'Suche konnte nicht geladen werden.'));
        }
    }

    for (const [value, label] of choices) {
        const button = node('button', label);
        button.type = 'button';
        button.value = value;
        button.setAttribute('aria-pressed', filters.scope === value);
        button.onclick = () => {
            filters.scope = value;
            if (value !== 'admin' && filters.source === 'archive') filters.source = '';
            renderObjectPicker(block);
            picker.querySelector('.cps-picker-scopes button[aria-pressed=true]')?.focus();
        };
        scopes.append(button);
    }
    const teams = [['', 'Alle Mannschaften'], ['first', 'Profis'], ['reserve', 'Reserve'], ['youth', 'Jugend']];
    if ((block.type === 'player' || block.type === 'match') && !(block.id==='event-object' && doc.story_event==='renewal')) filter('team', 'Mannschaft', teams);
    if (block.type === 'player') {
        filter('position', 'Position', [['', 'Alle Positionen'],
            ...['T','LV','IV','RV','LM','DM','ZM','OM','RM','LS','MS','RS'].map(pos => [pos, pos])]);
        if (!(block.id==='event-object' && doc.story_event==='renewal')) filter('status', 'Spielerstatus', [['', 'Alle'], ['new', 'Neuzugänge'], ['departed', 'Abgänge'],
            ['loan_in', 'Leihspieler'], ['loan_out', 'Verliehene Spieler']]);
    }
    if (block.type === 'match') {
        if (block.id !== 'event-object') filter('status', 'Zeitraum', [['', 'Alle Spiele'], ['past', 'Vergangene Spiele'], ['finished','Abgeschlossene Spiele'], ['upcoming', 'Kommende Spiele']]);
        filter('venue', 'Spielort', [['', 'Alle'], ['home', 'Heimspiel'], ['away', 'Auswärtsspiel']]);
        filter('competition', 'Wettbewerb', null, 'Name');
        filter('season', 'Saison', null, 'Saisonname');
    }
    if (block.type === 'competition') {
        const types = [['', 'Alle Wettbewerbe'], ['league', 'Ligen'], ['cup', 'Pokalwettbewerbe'], ['youth_league', 'Jugendligen']];
        if (filters.scope === 'admin' && data.canSearchAll) types.push(['archive', 'Internationales Archiv']);
        filter('source', 'Wettbewerbstyp', types);
    }
    if (block.type === 'transfer') {
        const transferKinds=[['loan_in','Leihzugänge'],['loan_out','Leihabgänge']];
        if (block.id !== 'event-object' || doc.story_event==='loan') filter('status','Transferart',block.id==='event-object'
            ? transferKinds : [['','Abgeschlossene Transfers'],['incoming','Neuzugänge'],['outgoing','Abgänge'],...transferKinds,['loan_end','Leihenden']]);
        filter('season', 'Saison ab Juli', null, 'Startjahr');
    }
    search.oninput = () => {
        filters.query = search.value;
        request?.abort();
        clearTimeout(pending);
        pending = setTimeout(load, 220);
    };
    picker.append(heading, scopes, search);
    if (controls.childElementCount) picker.append(details);
    picker.append(results);
    load();
}

function showProperties(){if(blockDialog.open&&blockDialog.dataset.cover)return;panel.replaceChildren();const b=getBlock();renderObjectPicker(b);if(!b){panel.append(node('p','Wähle einen Inhaltsblock.'));return;}panel.append(node('strong',typeLabels[b.type]||'Inhalt'));if(graphicActive()&&b.type!=='pagebreak')graphicControls(b);select('Ausrichtung',[['left','Links'],['center','Zentriert'],['right','Rechts'],['justify','Blocksatz']],b.align||'left',v=>b.align=v);input('Schriftgröße',b.size||18,v=>b.size=Math.max(12,Math.min(72,Number(v))),'number');if(!graphicActive()){input('Breite (%)',b.width||100,v=>b.width=Math.max(20,Math.min(100,Number(v))),'number');input('Drehung (Grad)',b.rotation||0,v=>b.rotation=Math.max(-15,Math.min(15,Number(v))),'number');}if(b.type==='image')select('Bild',[['0','Auswählen'],['stadium','Stadionmotiv'],...data.media.map(m=>[m.id,m.name])],b.asset==='stadium'?'stadium':b.media_id,v=>{b.asset=v==='stadium'?'stadium':'';b.media_id=v==='stadium'?0:Number(v);});if(['image','gallery'].includes(b.type))addImageControls(panel,b.image_frame||{},frame=>b.image_frame=frame,false);if(b.type==='gallery'){const choose=node('select');choose.multiple=true;for(const m of data.media){const o=node('option',m.name);o.value=m.id;o.selected=(b.media_ids||[]).map(Number).includes(Number(m.id));choose.append(o);}choose.onchange=()=>mutate(()=>{b.asset='';b.media_ids=[...choose.selectedOptions].map(x=>Number(x.value));});field('Bilder',choose);}if(['image','gallery'].includes(b.type))input('Bildunterschrift',b.caption,v=>b.caption=v);if(objectTypes.includes(b.type))select('Darstellung',[['compact','Kompaktkarte'],['portrait','Porträt'],['detail','Detailkarte']],b.variant||'compact',v=>b.variant=v);if(['quote','question'].includes(b.type))input('Person / Frage',b.attribution,v=>b.attribution=v);if(['button','video'].includes(b.type)){input('URL',b.url,v=>b.url=v);if(b.type==='button')input('Beschriftung',b.text,v=>b.text=v);}if(b.type==='pagebreak')input('Seitentitel',b.text||'',v=>b.text=v);if(b.type==='signature'){panel.append(simpleButton('Unterschriftsbild hochladen',()=>{if(blockDialog.open)blockDialog.close();chooseMedia(b);}));select('Unterschrift',[['drawn','Selbst zeichnen'],['classic','Klassisch'],['handwritten','Handschriftlich'],['modern','Modern'],['official','Offiziell'],['uploaded','Bild aus Bibliothek']],b.signature_style||'drawn',v=>b.signature_style=v);input('Unterzeichner',b.signer||data.manager,v=>b.signer=v);input('Funktion',b.signer_role||'Manager',v=>b.signer_role=v);if(b.signature_style==='uploaded')select('Unterschriftenbild',[['0','Auswählen'],...data.media.map(m=>[m.id,m.name])],b.signature_media,v=>b.signature_media=Number(v));const logo=node('input');logo.type='checkbox';logo.checked=!!b.signature_logo;logo.onchange=()=>mutate(()=>b.signature_logo=logo.checked);field('Vereinswappen anzeigen',logo);const clear=node('button','Unterschrift löschen');clear.type='button';clear.onclick=()=>mutate(()=>b.strokes=[]);panel.append(clear);}if(graphicActive()&&b.layout&&b.layout.locked)for(const e of panel.querySelectorAll('input,select,textarea,button'))if(!e.dataset.unlock)e.disabled=true;}
function add(type,index=null,open=false){let added;mutate(()=>{const b={id:id(),type,text:'',size:type==='heading'?28:18,width:100,align:'left'};if(type==='signature'){const defaults=data.signatureDefaults||doc.brand;b.signature_style=defaults.signature_style||'drawn';b.signer=defaults.signer||data.manager;b.signer_role=defaults.signer_role||'Manager';b.signature_media=defaults.signature_media||0;b.strokes=copy(defaults.signature_strokes||[]);b.signature_logo=!!defaults.signature_logo;}if(doc.graphic&&type!=='pagebreak'){const last=doc.blocks.at(-1);const l=layout(b,last&&last.type!=='pagebreak'?pageBlocks(last).length:0);if(type==='shape'){l.fill='solid';l.bg=doc.brand.primary;}}if(type==='shape'&&!doc.graphic)return;const at=doc.blocks.findIndex(x=>x.id===selected);doc.blocks.splice(index??(at<0?doc.blocks.length:at+1),0,b);added=b;selected=b.id;selectedItems=new Set([b.id]);});if(added){if(objectTypes.includes(type)&&(open||matchMedia('(max-width: 1050px)').matches))openObjectPicker(added);else if(open&&['image','gallery'].includes(type))chooseMedia(added);else if(open)canvas.querySelector('[data-block="'+added.id+'"] [contenteditable], [data-block="'+added.id+'"] textarea')?.focus();}return added;}
for(const btn of document.querySelectorAll('[data-add]')){btn.onclick=()=>add(btn.dataset.add);btn.ondragstart=e=>e.dataTransfer.setData('application/cps-type',btn.dataset.add);}canvas.ondragover=e=>e.preventDefault();canvas.ondrop=e=>{e.preventDefault();const type=e.dataTransfer.getData('application/cps-type');if(type)add(type);else if(e.dataTransfer.files.length&&!preview)insertFiles(e.dataTransfer.files,doc.blocks.length);};
function coverOptions(){const el=$('cps-cover');el.replaceChildren(node('option','Kein Titelbild'));el.firstChild.value=0;const mini=$('cps-media-mini');mini.replaceChildren();for(const m of data.media){const o=node('option',m.name);o.value=m.id;el.append(o);const button=node('button');button.type='button';button.title=m.name;button.append(image(m.url));button.onclick=()=>{mutate(()=>{const b={id:id(),type:'image',media_id:Number(m.id),width:100};if(doc.graphic){const last=doc.blocks.at(-1);const l=layout(b,last&&last.type!=='pagebreak'?pageBlocks(last).length:0);}const at=doc.blocks.findIndex(x=>x.id===selected);doc.blocks.splice(at<0?doc.blocks.length:at+1,0,b);selected=b.id;selectedItems=new Set([b.id]);});};mini.append(button);}el.value=doc.cover||0;}
const zoom=document.getElementById('cps-zoom');if(zoom)zoom.onchange=()=>{canvas.style.zoom=zoom.value;};const mapping={'cps-title':'title','cps-subtitle':'subtitle','cps-category':'category','cps-tags':'tags','cps-cover':'cover','cps-teaser':'teaser'};for(const [key,fieldName] of Object.entries(mapping))$(key).addEventListener('change',()=>mutate(()=>doc[fieldName]=key==='cps-cover'?Number($(key).value):$(key).value));for(const key of ['primary','secondary','accent','font'])$('cps-'+key).onchange=()=>mutate(()=>doc.brand[key]=$('cps-'+key).value);
function syncInputs(){for(const [key,fieldName] of Object.entries(mapping))$(key).value=doc[fieldName]|| (fieldName==='cover'?0:'');for(const key of ['primary','secondary','accent','font'])$('cps-'+key).value=doc.brand[key];}
function words(){const text=[doc.title,doc.subtitle,...doc.blocks.map(b=>b.text||b.html?.replace(/<[^>]+>/g,' ')||'')].join(' ').trim();const n=text?text.split(/\s+/).length:0;$('cps-word-count').textContent=n+' Wörter · '+Math.max(1,Math.ceil(n/220))+' Min.';}
async function save(mode,auto=false){if(saving){if(auto){timer=setTimeout(()=>save(mode,true),800);return;}state.textContent='Speicherung läuft. Bitte erneut versuchen.';return;}if(auto&&!dirty)return;saving=true;const snapshot=mutation;state.textContent='Wird gespeichert …';const payload=new FormData(form);payload.set('ajax','1');payload.set('operation',mode);payload.set('document',JSON.stringify(doc));payload.set('newsid',data.id);payload.set('revision',data.revision);try{const response=await fetch(form.action,{method:'POST',body:payload});const result=JSON.parse(await response.text());if(!result.ok)throw Error(result.error||'Speichern fehlgeschlagen');data.id=result.id;data.revision=result.revision;data.status=result.status;form.elements.newsid.value=result.id;form.elements.revision.value=result.revision;if(snapshot===mutation)dirty=false;state.textContent=dirty?'Ungespeicherte Änderungen':({draft:'Entwurf gespeichert',scheduled:'Veröffentlichung geplant',published:'Veröffentlicht'}[result.status]||'Gespeichert');if(result.error)state.textContent+=' · '+result.error;const u=new URL(location.href);u.searchParams.set('view','editor');u.searchParams.set('newsid',result.id);u.searchParams.delete('action');window.history.replaceState(null,'',u);if(mode!=='draft'){$('cps-publish-dialog').hidden=true;if(mode==='publish')location.href=location.pathname+'?page=club-news-details&id='+result.id;}}catch(e){state.textContent='Speicherfehler: '+e.message;$('cps-dialog-error').textContent=e.message;}finally{saving=false;}}
$('cps-upload').onchange=async e=>{const f=e.target.files[0];if(!f)return;const payload=new FormData();payload.set('ajax','1');payload.set('operation','upload');payload.set('team',data.club);payload.set('csrf',data.token);payload.set('media',f);try{const r=await fetch(form.action,{method:'POST',body:payload});const result=JSON.parse(await r.text());if(!result.ok)throw Error(result.error);data.media=result.media;coverOptions();add('image');const b=getBlock();b.media_id=result.id;render();change();}catch(e){state.textContent='Uploadfehler: '+e.message;}};
for(const btn of document.querySelectorAll('[data-command]')){btn.addEventListener('mousedown',e=>e.preventDefault());btn.onclick=()=>{if(!preview)document.execCommand(btn.dataset.command,false,null);};}
for(const btn of document.querySelectorAll('[data-cps]'))btn.onclick=()=>{const a=btn.dataset.cps;if(a==='graphic'){if(doc.graphic&&doc.blocks.some(b=>b.type==='shape')){state.textContent='Dieses Layout enthält frei positionierte Formen.';return;}mutate(()=>{doc.graphic=!doc.graphic;if(doc.graphic){let index=0;for(const b of doc.blocks){if(b.type==='pagebreak')index=0;else layout(b,index++);}}});}else if(a==='mode')setMode();else if(a==='settings')openSettings();else if(a==='grid'){grid=!grid;render();}else if(a==='snap'){snap=!snap;btn.setAttribute('aria-pressed',String(snap));}else if(a==='undo'&&undo.length){redo.push(copy(doc));doc=undo.pop();syncInputs();render();change();}else if(a==='redo'&&redo.length){undo.push(copy(doc));doc=redo.pop();syncInputs();render();change();}else if(a==='save')save(data.status==='published'?'publish':editableSaveMode());else if(a==='preview'){preview=!preview;document.querySelector('.cps-shell').classList.toggle('cps-preview',preview);render();}else if(a==='wide')document.querySelector('.cps-shell').classList.toggle('cps-wide');else if(['desktop','tablet','mobile'].includes(a)){canvas.classList.remove('viewport-tablet','viewport-mobile');if(a!=='desktop')canvas.classList.add('viewport-'+a);}else if(a==='publish'){$('cps-dialog-error').textContent='';$('cps-publish-dialog').hidden=false;}else if(a==='close-dialog')$('cps-publish-dialog').hidden=true;else if(a==='confirm'){for(const channel of ['club','royal','social'])doc.channels[channel]=$('cps-channel-'+channel).checked;doc.teaser=$('cps-teaser').value;save($('cps-publish-mode').value);}};
window.addEventListener('beforeunload',e=>{if(dirty){e.preventDefault();e.returnValue='';}});form.addEventListener('submit',e=>e.preventDefault());$('cps-publish-mode').onchange=event=>{form.querySelector('[data-cps=confirm]').textContent=({publish:'Jetzt veröffentlichen',schedule:'Veröffentlichung planen',draft:'Entwurf speichern'})[event.target.value];};$('cps-publish-mode').onchange({target:$('cps-publish-mode')});coverOptions();syncInputs();document.querySelector(".cps-shell").classList.toggle("cps-preview",preview);render();
if (!data.id && eventSpec?.[2] && !preview) openObjectPicker(doc.blocks.find(block=>block.id==='event-object'));
})();
