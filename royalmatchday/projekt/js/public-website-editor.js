(() => {
    const modules = document.querySelector('#pw-admin-modules');
    if (modules) {
        let moving;
        modules.addEventListener('dragstart', (event) => {
            if (!event.target.matches('[data-module]')) return;
            moving = event.target;
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', 'module');
        });
        modules.addEventListener('dragover', (event) => {
            if (moving && event.target.closest('[data-module]')) event.preventDefault();
        });
        modules.addEventListener('drop', (event) => {
            const target = event.target.closest('[data-module]');
            if (!moving || !target || moving === target) return;
            event.preventDefault();
            const rect = target.getBoundingClientRect();
            if (event.clientY > rect.top + rect.height / 2) target.after(moving);
            else target.before(moving);
            modules.querySelectorAll('input[name^="value[order]"]').forEach((input,index) => { input.value = index + 1; });
        });
        modules.addEventListener('dragend', () => { moving = null; });
    }
    document.querySelectorAll('[data-media-drop]').forEach((zone) => {
        zone.addEventListener('dragover', (event) => event.preventDefault());
        zone.addEventListener('drop', (event) => {
            event.preventDefault();
            zone.querySelector('input[type=file]').files = event.dataTransfer.files;
        });
    });
    document.querySelectorAll('[data-preview-size]').forEach((button) => {
        button.addEventListener('click', () => { document.getElementById('pw-article-preview').style.width = button.dataset.previewSize; });
    });

    const form = document.querySelector('[data-public-editor]');
    if (!form) return;
    const editor = form.querySelector('#pw-editor');
    const body = form.querySelector('[data-editor-body]');
    const status = form.querySelector('[data-editor-status]');
    if (!editor.isContentEditable) return;

    const {title, slug, slug_auto: slugAuto} = form.elements;
    const slugFromTitle = () => title.value.trim().toLowerCase()
        .replace(/[äöüß]/g, (character) => ({ä:'ae',ö:'oe',ü:'ue',ß:'ss'})[character])
        .normalize('NFD').replace(/\p{M}/gu,'').replace(/[^a-z0-9]+/g,'-')
        .replace(/^-|-$/g,'').slice(0,150).replace(/-$/,'') || (title.value.trim() ? 'beitrag' : '');
    const syncSlug = () => {
        if (slugAuto.value === '1') slug.value = slugFromTitle();
    };
    title.addEventListener('input',syncSlug);
    slug.addEventListener('input',() => { slugAuto.value = slug.value.trim() ? '0' : '1'; });
    if (!slug.value) syncSlug();

    const sizeControls = form.querySelector('[data-image-size]');
    const widthButtons = Array.from(sizeControls.querySelectorAll('[data-width]'));
    let selectedImage = null;
    const selectImage = (image) => {
        selectedImage?.removeAttribute('data-image-selected');
        selectedImage = image;
        sizeControls.hidden = !image;
        if (!image) return;
        image.setAttribute('data-image-selected','');
        const width = image.dataset.pwWidth || (image.style.width ? image.style.width.replace('%','') : '100');
        widthButtons.forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.width === width)));
    };
    editor.addEventListener('click',(event) => selectImage(event.target.closest('img')));
    editor.addEventListener('input',() => {
        if (selectedImage && !editor.contains(selectedImage)) selectImage(null);
    });
    document.addEventListener('keydown',(event) => {
        if (event.key === 'Escape' && selectedImage) selectImage(null);
    });
    sizeControls.querySelector('[data-close-size]').addEventListener('click',() => selectImage(null));
    widthButtons.forEach((button) => {
        button.addEventListener('click',() => {
            if (!selectedImage || !editor.contains(selectedImage)) return;
            selectedImage.dataset.pwWidth = button.dataset.width;
            selectedImage.style.width = button.dataset.width + '%';
            selectedImage.style.height = 'auto';
            selectedImage.removeAttribute('width');
            selectImage(selectedImage);
            editor.dispatchEvent(new Event('input',{bubbles:true}));
        });
    });

    const safeLink = (text) => {
        if (!text || /[\u0000-\u0020\u007f\\]/.test(text)) return '';
        try {
            if (/^https?:\/\//i.test(text)) return new URL(text).href;
            if (/^(?!\/\/)[a-z0-9_/?-][^:]*$/i.test(text)) return text;
        } catch {
            return '';
        }
        return '';
    };

    const imageNode = (src, alt) => {
        if (!/^(img\/[a-z0-9_/-]+\.(webp|png|jpe?g)|\?page=public-media&id=[1-9][0-9]*)$/i.test(src)) return null;
        const image = document.createElement('img');
        image.dataset.publicSrc = src;
        image.src = src.startsWith('?') ? '?site=public-website&preview_image=' + new URLSearchParams(src).get('id')
            : form.dataset.imageRoot + src;
        image.alt = alt;
        image.style.maxWidth = '100%';
        return image;
    };

    const videoNode = (value) => {
        if (!value) return null;
        try {
            const url = new URL(value);
            let src = '';
            const id = url.hostname === 'youtu.be' ? url.pathname.slice(1)
                : url.hostname === 'www.youtube.com' || url.hostname === 'youtube.com' ? url.searchParams.get('v') : '';
            if (id && /^[a-z0-9_-]{11}$/i.test(id)) src = 'https://www.youtube-nocookie.com/embed/' + id;
            if (url.hostname === 'vimeo.com' && /^\/[0-9]{1,14}$/.test(url.pathname)) src = 'https://player.vimeo.com/video' + url.pathname;
            if (!src) return null;
            const frame = document.createElement('iframe');
            frame.src = src;
            frame.title = 'Video zum Beitrag';
            return frame;
        } catch {
            return null;
        }
    };

    const chartNode = (value) => {
        const list = document.createElement('ul');
        list.className = 'pw-databars';
        value.split('\n').slice(0,12).forEach((line) => {
            const part = /^(.*):\s*(\d{1,3})\s*%?$/.exec(line);
            if (!part || Number(part[2]) > 100) return;
            const item = document.createElement('li');
            const bar = document.createElement('progress');
            bar.max = 100;
            bar.value = Number(part[2]);
            item.append(part[1].trim() + ' – ' + part[2] + ' % ',bar);
            list.append(item);
        });
        return list.childElementCount ? list : null;
    };

    let savedSelection;
    const rememberSelection = () => {
        const selection = window.getSelection();
        if (selection.rangeCount && editor.contains(selection.getRangeAt(0).commonAncestorContainer)) {
            savedSelection = selection.getRangeAt(0).cloneRange();
        }
        return savedSelection?.cloneRange();
    };
    document.addEventListener('selectionchange',rememberSelection);
    const restoreSelection = (range) => {
        editor.focus({preventScroll:true});
        const selection = window.getSelection();
        if (!range || !editor.contains(range.commonAncestorContainer)) {
            range = document.createRange();
            range.selectNodeContents(editor);
            range.collapse(false);
        }
        selection.removeAllRanges();
        selection.addRange(range);
    };
    const insertNode = (node) => {
        if (node) document.execCommand('insertHTML',false,node.outerHTML + '<p><br></p>');
    };
    form.querySelectorAll('[data-format]').forEach((button) => {
        button.addEventListener('mousedown', (event) => event.preventDefault());
        button.addEventListener('click', () => {
            restoreSelection(rememberSelection());
            const command = button.dataset.format;
            if (command === 'heading' || command === 'heading3' || command === 'quote') {
                const tags = {heading:'h2',heading3:'h3',quote:'blockquote'};
                document.execCommand('formatBlock', false, tags[command]);
            } else if (command === 'link') {
                const href = safeLink(prompt('Linkadresse'));
                if (href) document.execCommand('createLink', false, href);
            } else if (command === 'video') {
                const node = videoNode(prompt('Öffentlicher YouTube- oder Vimeo-Link'));
                if (node) insertNode(node);
                else status.textContent = 'Bitte einen gültigen YouTube- oder Vimeo-Link verwenden.';
            } else if (command === 'image') {
                const src = prompt('Bildadresse aus der Medienbibliothek');
                if (src) insertNode(imageNode(src,prompt('Alternativtext zum Bild') || ''));
            } else if (command === 'gallery') {
                const paths = prompt('Bis zu acht Bildadressen, mit Komma getrennt');
                if (!paths) return;
                const gallery = document.createElement('figure');
                gallery.className = 'pw-article-gallery';
                paths.split(',').slice(0,8).forEach((path) => {
                    const image = imageNode(path.trim(),'');
                    if (image) gallery.append(image);
                });
                if (gallery.childElementCount) insertNode(gallery);
            } else if (command === 'chart') {
                const data = prompt('Werte im Format Bezeichnung: 42. Mit Komma trennen.');
                if (data) insertNode(chartNode(data.replaceAll(',','\n')));
            } else if (command === 'info') {
                const info = document.createElement('aside');
                info.className = 'pw-infobox';
                info.textContent = prompt('Text für den Infobereich') || '';
                if (info.textContent) insertNode(info);
            } else if (command === 'table') {
                document.execCommand('insertHTML', false, '<table><tbody><tr><th>Spalte 1</th><th>Spalte 2</th></tr><tr><td>Text</td><td>Text</td></tr></tbody></table><p><br></p>');
            } else {
                if (command.startsWith('justify')) document.execCommand('styleWithCSS',false,true);
                document.execCommand(command, false, null);
                if (command.startsWith('justify')) document.execCommand('styleWithCSS',false,false);
            }
        });
    });
    const editorRequest = async (action,key,value) => {
        const data = new FormData();
        data.set(key,value);
        data.set('public_website_token',form.elements.public_website_token.value);
        const response = await fetch('?site=public-website&' + action + '=1',{method:'POST',body:data});
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || 'Die Anfrage konnte nicht abgeschlossen werden.');
        return result;
    };
    const uploadImage = (file) => editorRequest('editor_upload','image',file);

    const uploadLocations = new Map();
    let pendingUploads = 0;
    form.querySelectorAll('[data-pick-upload]').forEach((button) => {
        const kind = button.dataset.pickUpload;
        const picker = form.querySelector('[data-editor-upload="'+kind+'"]');
        button.addEventListener('mousedown',event => event.preventDefault());
        button.addEventListener('click',() => {
            uploadLocations.set(kind,rememberSelection());
            picker.click();
        });
        picker.addEventListener('change',async () => {
            const files = Array.from(picker.files);
            picker.value = '';
            if (!files.length) return;
            if (kind === 'gallery' && files.length > 8) {
                status.textContent = 'Bitte höchstens acht Bilder pro Galerie auswählen.';
                return;
            }
            const range = uploadLocations.get(kind) ?? rememberSelection();
            uploadLocations.delete(kind);
            button.disabled = true;
            pendingUploads++;
            status.textContent = 'Upload läuft …';
            try {
                if (kind === 'video') {
                    const result = await editorRequest('editor_upload','video',files[0]);
                    const video = document.createElement('video');
                    video.className = 'pw-article-video';
                    video.controls = true;
                    video.playsInline = true;
                    video.preload = 'metadata';
                    video.dataset.publicSrc = result.path;
                    video.src = '?site=public-website&preview_video='+result.id;
                    restoreSelection(range);
                    insertNode(video);
                    status.textContent = 'Video eingefügt.';
                } else if (kind === 'gallery') {
                    const gallery = document.createElement('figure');
                    gallery.className = 'pw-article-gallery';
                    const errors = [];
                    for (const [index,file] of files.entries()) {
                        status.textContent = 'Galerie: Bild '+(index+1)+' von '+files.length+' wird hochgeladen …';
                        try {
                            const result = await uploadImage(file);
                            gallery.append(imageNode(result.path,''));
                        } catch (error) {
                            errors.push(file.name + ' – ' + error.message);
                        }
                    }
                    if (gallery.childElementCount) {
                        restoreSelection(range);
                        insertNode(gallery);
                    }
                    status.textContent = errors.length ? errors.join(' · ') : 'Galerie eingefügt.';
                } else {
                    const result = await uploadImage(files[0]);
                    if (kind === 'cover') form.elements.cover.value = result.path;
                    else {
                        const alt = prompt('Alternativtext zum Bild') || '';
                        restoreSelection(range);
                        insertNode(imageNode(result.path,alt));
                    }
                    status.textContent = kind==='cover' ? 'Titelbild ausgewählt.' : 'Bild eingefügt.';
                }
                debounce();
            } catch (error) {
                status.textContent = error.message;
            } finally {
                pendingUploads--;
                button.disabled = false;
            }
        });
    });

    const plainText = (event,text) => {
        event.preventDefault();
        if (text) document.execCommand('insertText',false,text);
    };
    const clipboardImage = async (source) => {
        const match = /^data:image\/(png|jpeg|webp);base64,/i.exec(source);
        if (!match || source.length > 7_000_000) return null;
        const blob = await (await fetch(source)).blob();
        return new File([blob],'zwischenablage.'+match[1].toLowerCase(),{type:blob.type});
    };

    const normalizeCopiedImage = (image) => {
        const source = image.getAttribute('src') || '';
        if (!source || /^(?:data|blob|file):/i.test(source)) return source;
        try {
            const target = new URL(source,location.origin);
            const root = new URL(form.dataset.imageRoot,location.origin);
            if (target.origin===root.origin && target.pathname.startsWith(root.pathname)) {
                if (target.searchParams.get('page')==='public-media' && /^[1-9][0-9]*$/.test(target.searchParams.get('id'))) {
                    image.setAttribute('src','?page=public-media&id='+target.searchParams.get('id'));
                } else if (/^img\/[a-z0-9_/-]+\.(webp|png|jpe?g)$/i.test(target.pathname.slice(root.pathname.length))) {
                    image.setAttribute('src',target.pathname.slice(root.pathname.length));
                }
            }
        } catch {
            // The server validates image sources before returning the HTML.
        }
        return source;
    };

    const clipboardStyleProperties = [
        'text-align','font-weight','font-style','font-size','text-decoration','text-decoration-line','color','white-space',
    ];
    const clipboardInheritingTags = new Set(['div','p','span']);
    const clipboardIgnoredTags = new Set(['script','style','svg','math','object','template','noscript']);
    const compactClipboardStyles = (root,inherited = {}) => {
        for (const element of Array.from(root.children)) {
            const tag = element.localName;
            if (clipboardIgnoredTags.has(tag)) {
                element.remove();
                continue;
            }
            const inherits = clipboardInheritingTags.has(tag);
            const styles = element.style;
            const effective = {...inherited};
            const retained = [];
            for (const property of clipboardStyleProperties) {
                const value = styles.getPropertyValue(property);
                if (!value) continue;
                const canInherit = inherits
                    && property!=='text-decoration' && property!=='text-decoration-line';
                if (!canInherit || inherited[property]!==value) retained.push(property+':'+value);
                effective[property] = value;
            }
            if (tag==='img' && styles.width) retained.push('width:'+styles.width);
            if (retained.length) element.setAttribute('style',retained.join(';'));
            else element.removeAttribute('style');
            // Semantic elements can override inherited styles without an inline declaration.
            compactClipboardStyles(element,inherits ? effective : {});
        }
    };

    const prepareClipboard = async (html,text,files) => {
        const fragment = document.createElement('template');
        fragment.innerHTML = html;
        if (!html && text) {
            for (const line of text.split(/\r?\n/)) {
                const paragraph = document.createElement('p');
                paragraph.textContent = line;
                fragment.content.append(paragraph);
            }
        }
        compactClipboardStyles(fragment.content);
        const images = Array.from(fragment.content.querySelectorAll('img'));
        for (const image of images) {
            const source = normalizeCopiedImage(image);
            if (source && !/^(?:data|blob|file):/i.test(source)) continue;
            try {
                const file = await clipboardImage(source) || files.shift();
                if (!file) continue;
                const {path} = await uploadImage(file);
                image.setAttribute('src',path);
            } catch {
                // Keep processing the text and any other clipboard images.
            }
        }
        if (!images.length) {
            for (const file of files) {
                const image = document.createElement('img');
                try {
                    const {path} = await uploadImage(file);
                    image.setAttribute('src',path);
                    fragment.content.append(image);
                } catch {
                    // Keep processing the rest of the clipboard.
                }
            }
        }
        return {html:fragment.innerHTML,expectedImages:images.length || files.length};
    };

    let pasteQueue = Promise.resolve();
    let pendingPastes = 0;
    let lastPasteRange = null;
    let lastPasteCaret = null;
    editor.addEventListener('paste',(event) => {
        const clipboard = event.clipboardData;
        if (!clipboard) return;
        const html = clipboard.getData('text/html');
        const text = clipboard.getData('text/plain');
        const files = Array.from(clipboard.files).filter((item) => /^image\/(?:png|jpeg|webp)$/.test(item.type));
        const selection = window.getSelection();
        if (!selection.rangeCount || !editor.contains(selection.getRangeAt(0).commonAncestorContainer)) return;
        event.preventDefault();
        const target = selection.getRangeAt(0).cloneRange();
        const followsPendingPaste = pendingPastes>0;
        pendingPastes++;
        status.textContent = 'Inhalt wird eingefügt …';
        pasteQueue = pasteQueue.then(async () => {
            const range = followsPendingPaste && lastPasteRange && lastPasteCaret
                && target.compareBoundaryPoints(Range.START_TO_START,lastPasteRange)===0
                && target.compareBoundaryPoints(Range.END_TO_END,lastPasteRange)===0 ? lastPasteCaret : target;
            const insert = (command,value) => {
                if (!value || !editor.contains(range.commonAncestorContainer)) return;
                editor.focus();
                selection.removeAllRanges();
                selection.addRange(range);
                document.execCommand(command,false,value);
                lastPasteRange = target;
                lastPasteCaret = selection.rangeCount ? selection.getRangeAt(0).cloneRange() : null;
            };
            try {
                if (!html && !files.length) {
                    insert('insertText',text);
                    status.textContent = '';
                    return;
                }
                const prepared = await prepareClipboard(html,text,files);
                const result = await editorRequest('editor_paste','html',prepared.html);
                const sanitized = document.createElement('template');
                sanitized.innerHTML = result.html;
                if (result.html) insert('insertHTML',result.html);
                else if (text) insert('insertText',text);
                if (sanitized.content.querySelectorAll('img').length<prepared.expectedImages) {
                    status.textContent = 'Ein oder mehrere Bilder konnten nicht eingefügt werden. Du kannst sie über die Medienbibliothek hochladen.';
                } else status.textContent = result.html || text ? '' : 'Die Zwischenablage enthält keinen einfügbaren Inhalt.';
            } catch (error) {
                if (text) {
                    insert('insertText',text);
                    status.textContent = 'Text eingefügt. Formatierungen und Bilder konnten nicht übernommen werden.';
                } else status.textContent = error.message;
            }
        }).catch(() => {
            status.textContent = 'Einfügen fehlgeschlagen. Bitte erneut versuchen.';
        }).finally(() => {
            pendingPastes--;
            if (!pendingPastes) {
                lastPasteRange = null;
                lastPasteCaret = null;
            }
        });
    });
    editor.addEventListener('drop',(event)=>plainText(event,event.dataTransfer?.getData('text/plain')));

    const draftKey = 'public-editor-' + document.body.dataset.adminId + '-' + new URL(form.action).searchParams.get('edit');
    const fields = ['title','slug','slug_auto','author','summary','cover','forum_url','category','visibility','publish_at'];
    const serialize = () => {
        const copy = editor.cloneNode(true);
        copy.querySelectorAll('img[data-image-selected]').forEach((image) => image.removeAttribute('data-image-selected'));
        copy.querySelectorAll('img[data-public-src],video[data-public-src]').forEach((image)=>{
            image.setAttribute('src',image.dataset.publicSrc);
            delete image.dataset.publicSrc;
        });
        return copy.innerHTML;
    };
    const requestDraft = async (data) => {
        const params = new URLSearchParams(data);
        params.set('public_website_token',form.elements.public_website_token.value);
        params.set('id',form.elements.id.value);
        params.set('published_at_edit',form.elements.published_at_edit.value);
        const response = await fetch('?site=public-website&editor_autosave=1',{method:'POST',body:params});
        if (!response.ok) return null;
        return response.json();
    };
    const restoreFields = (previous) => {
        const author = form.elements.author;
        if (previous.author && !Array.from(author.options).some((option) => option.value === previous.author)) {
            author.add(new Option(previous.author,previous.author));
        }
        fields.forEach((key) => { form.elements[key].value = previous[key] ?? ''; });
        if (!previous.slug_auto && !previous.slug) slugAuto.value = '1';
        selectImage(null);
    };
    requestDraft({operation:'read'}).then((previous)=>{
        if (!previous) return;
        const restore = document.createElement('button');
        restore.type = 'button';
        restore.className = 'btn';
        restore.textContent = 'Autosicherung wiederherstellen';
        status.after(restore);
        restore.addEventListener('click',()=>{
            restoreFields(previous);
            form.elements.featured.checked = previous.featured === '1';
            editor.innerHTML = previous.body || '';
            restore.remove();
        });
    }).catch(()=>{});
    let pending;
    const debounce = () => {
        clearTimeout(pending);
        pending = setTimeout(() => {
            try {
                const data = Object.fromEntries(fields.map((key)=>[key,form.elements[key].value]));
                data.body = editor.innerText;
                sessionStorage.setItem(draftKey,JSON.stringify(data));
                requestDraft({...data,body:serialize(),featured:form.elements.featured.checked?'1':'0'}).catch(()=>{});
            } catch {
                // The editor still supports manual saving when browser storage is unavailable.
            }
        },750);
    };
    try {
        const previous = JSON.parse(sessionStorage.getItem(draftKey) || 'null');
        if (previous) {
            const restore = document.createElement('button');
            restore.type = 'button';
            restore.className = 'btn';
            restore.textContent = 'Lokale Sicherung wiederherstellen';
            status.after(restore);
            restore.addEventListener('click',()=>{
                restoreFields(previous);
                editor.innerText = previous.body || '';
                restore.remove();
            });
        }
    } catch {
        // Ignore malformed or inaccessible browser storage.
    }
    form.addEventListener('input',debounce);
    form.addEventListener('submit',(event)=>{
        if (pendingPastes || pendingUploads) {
            event.preventDefault();
            status.textContent = 'Der Upload oder Einfügevorgang läuft noch. Bitte danach speichern.';
            return;
        }
        clearTimeout(pending);
        body.value = serialize();
        if (event.submitter?.value!=='preview') {
            try { sessionStorage.removeItem(draftKey); } catch {}
        }
    });
})();
