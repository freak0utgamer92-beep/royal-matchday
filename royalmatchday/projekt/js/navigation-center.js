(function(){
    'use strict';
    const make=(tag,text)=>{const el=document.createElement(tag);if(text!=null)el.textContent=text;return el;};
    const sidebar=document.querySelector('.wst-left-sidebar.nc-placement');
    const burger=document.getElementById('wstBurger');
    const search=document.getElementById('wstNavSearch');
    if(sidebar&&burger){
        const close=()=>{
            sidebar.classList.remove('wst-open');document.body.classList.remove('wst-nav-open');burger.setAttribute('aria-expanded','false');
        };
        burger.setAttribute('aria-controls','wstNavList');burger.setAttribute('aria-expanded','false');
        burger.addEventListener('click',event=>{
            event.preventDefault();const open=sidebar.classList.toggle('wst-open');
            burger.setAttribute('aria-expanded',String(open));document.body.classList.toggle('wst-nav-open',open);
            if(open)search?.focus({preventScroll:true});
        });
        for(const id of ['wstNavBackdrop','wstNavCollapse'])document.getElementById(id)?.addEventListener('click',close);
        const mobile=window.matchMedia('(max-width:760px)');
        const tablet=window.matchMedia('(max-width:1100px)');
        const lists=sidebar.querySelectorAll('.nc-list');
        const noResults=document.getElementById('wstNavNoResults');
        const clear=document.getElementById('wstNavSearchClear');
        function filter(){
            const value=(search?.value||'').trim().toLocaleLowerCase();
            const walk=(list,inherited=false)=>{
                let matches=0;
                for(const row of list.children){
                    const own=inherited||!value||(row.dataset.ncLabel||'').toLocaleLowerCase().includes(value);
                    const details=row.querySelector(':scope > details');
                    const child=details?.querySelector(':scope > ul');
                    const count=child?walk(child,own):0;
                    row.hidden=!own&&!count;
                    if(!row.hidden)matches++;
                    if(details){
                        if(value&&!row.hidden){
                            if(!details.hasAttribute('data-nc-before-search'))details.dataset.ncBeforeSearch=String(details.open);
                            details.open=true;
                        }else if(!value&&details.hasAttribute('data-nc-before-search')){
                            details.open=details.dataset.ncBeforeSearch==='true';delete details.dataset.ncBeforeSearch;
                        }
                    }
                }
                return matches;
            };
            const counts=Array.from(lists,element=>walk(element));
            if(noResults)noResults.style.display=counts[lists.length===1||!mobile.matches?0:1]?'none':'block';
            if(clear)clear.style.visibility=value?'visible':'hidden';
        }
        search?.addEventListener('input',filter);
        clear?.addEventListener('click',()=>{search.value='';filter();search.focus();});
        const resized=()=>{if(getComputedStyle(burger).display==='none')close();filter();};
        mobile.addEventListener('change',resized);tablet.addEventListener('change',resized);
        document.addEventListener('keydown',event=>{if(event.key==='Escape'&&sidebar.classList.contains('wst-open')){close();burger.focus();}});
        filter();
    }
    const top=document.querySelector('.nc-top');
    if(top){
        const lists = Array.from(top.querySelectorAll(':scope > .nc-list'));
        const overflowMenus = lists.map(list => {
            const items = Array.from(list.children);
            const row = document.createElement('li');
            row.className = 'nc-item nc-overflow';
            const details = document.createElement('details');
            const summary = document.createElement('summary');
            summary.textContent = 'Weitere';
            const panel = document.createElement('ul');
            panel.className = 'nc-children';
            details.append(summary, panel);
            row.append(details);
            list.append(row);
            return { list, items, row, panel, details };
        });
        function fitTopMenu() {
            for (const { list, items, row, panel, details } of overflowMenus) {
                if (!list.clientWidth) continue;
                const focused = document.activeElement;
                for (const item of items) list.insertBefore(item, row);
                row.hidden = true;
                if (list.scrollWidth > list.clientWidth) {
                    row.hidden = false;
                    for (let i = items.length - 1; i >= 0 && list.scrollWidth > list.clientWidth; i--) {
                        panel.prepend(items[i]);
                    }
                } else details.open = false;
                if (focused && list.contains(focused) && focused !== document.activeElement) {
                    if (panel.contains(focused)) details.open = true;
                    focused.focus({preventScroll:true});
                }
            }
        }
        if (typeof ResizeObserver !== 'undefined') {
            const observer = new ResizeObserver(fitTopMenu);
            observer.observe(top);
        }
        window.addEventListener('resize', fitTopMenu);
        if (document.fonts) document.fonts.ready.then(fitTopMenu);
        fitTopMenu();
        document.addEventListener('click',event=>{
            if(!top.contains(event.target))top.querySelectorAll('details[open]').forEach(details=>{details.open=false;});
        });
        top.addEventListener('toggle',event=>{
            const details=event.target;
            if(!details.open)return;
            const row=details.parentElement;
            for(const sibling of row.parentElement.children){
                if(sibling!==row){const dropdown=sibling.querySelector(':scope > details');if(dropdown)dropdown.open=false;}
            }
            const panel=details.querySelector(':scope > ul');
            if(panel){
                details.classList.remove('nc-align-right');
                if(panel.getBoundingClientRect().right>window.innerWidth)details.classList.add('nc-align-right');
            }
        },true);
        top.addEventListener('keydown',event=>{
            if(event.key!=='Escape')return;
            const dropdown=event.target.closest('details[open]');
            if(dropdown){dropdown.open=false;dropdown.querySelector('summary')?.focus();}
        });
    }

    const admin=document.querySelector('[data-nc-admin]');
    if(!admin)return;

    const source=JSON.parse(admin.querySelector('[data-nc-catalogue]').textContent);
    const {items,settings}=source;
    const form=admin.querySelector('[data-nc-form]');
    const query=admin.querySelector('[data-nc-search]');
    const order=admin.querySelector('[data-nc-order]');
    const list=admin.querySelector('[data-nc-items]');
    const detail=admin.querySelector('[data-nc-fields]');
    const status=admin.querySelector('[data-nc-status]');
    const publish=form.querySelector('[value=save_and_publish]');
    const readonly=admin.dataset.readonly==='1';
    const roles={guest:'Gäste',user:'Manager',admin:'Administratoren'};
    const editable=['label','icon','url','parent','active','roles','left','top','mobile','topRoot','leftOrder','topOrder'];
    const comparable=item=>JSON.stringify(editable.map(key=>item[key]));
    const draft=()=>Object.values(items).filter(item=>!source.live[item.id]||comparable(item)!==comparable(source.live[item.id]));
    const sorted=()=>Object.values(items).sort((a,b)=>a[order.value]-b[order.value]||a.label.localeCompare(b.label,'de'));
    const parentOf=item=>items[item.parent]?item.parent:'';
    let selected=Object.hasOwn(items,source.selection)?source.selection:null;
    let expanded=null;
    let dragged=null;
    let dirty=false;
    let parentChoices=[];

    function changed(){
        dirty=true;
        status.textContent='Ungespeicherte Änderungen';
        if(publish)publish.disabled=false;
    }
    function lineage(id){
        const parents=new Set();
        for(let item=items[id];item&&!parents.has(item.id);item=items[parentOf(item)]){
            parents.add(item.id);
        }
        return parents;
    }
    function icon(item,fallback){
        const node=make('span',item.icon||fallback);
        node.className='nc-admin-icon';
        if(/^icon-[a-z0-9-]+$/i.test(item.icon)){
            node.replaceChildren(make('i'));
            node.firstChild.className=item.icon;
        }
        node.setAttribute('aria-hidden','true');
        return node;
    }
    function sortable(row,item){
        if(readonly||query.value.trim())return;
        row.draggable=true;
        row.addEventListener('dragstart',event=>{
            if(event.target.closest('input,select,button'))return;
            dragged=item.id;
            event.dataTransfer.setData('text/plain',item.id);
            event.dataTransfer.effectAllowed='move';
        });
        const sameGroup=()=>dragged&&dragged!==item.id&&parentOf(items[dragged])===parentOf(item);
        row.addEventListener('dragover',event=>{
            if(sameGroup())event.preventDefault();
        });
        row.addEventListener('drop',event=>{
            if(!sameGroup())return;
            event.preventDefault();
            const siblings=sorted().filter(node=>node.id!==dragged&&parentOf(node)===parentOf(item));
            const bounds=row.getBoundingClientRect();
            const after=event.clientY>bounds.top+bounds.height/2;
            siblings.splice(siblings.indexOf(item)+Number(after),0,items[dragged]);
            siblings.forEach((node,index)=>{node[order.value]=(index+1)*10;});
            dragged=null;
            changed();
            render();
        });
        row.addEventListener('dragend',()=>{dragged=null;});
    }
    function field(parent,label,control){
        const wrap=make('label');
        wrap.className='nc-admin-field';
        wrap.append(make('span',label),control);
        parent.append(wrap);
    }
    function input(item,key,type='text'){
        const node=make('input');
        node.type=type;
        node.value=item[key];
        node.readOnly=readonly;
        if(type==='number'){
            node.step='.01';
            node.min='-999999';
            node.max='999999';
            node.required=true;
        }else{
            node.maxLength=key==='icon'?32:255;
        }
        if(key==='label')node.required=true;
        if(key==='url')node.placeholder=item.kind==='page'?'Standardroute: '+item.id:'# für eine Kategorie';
        node.addEventListener('input',()=>{
            item[key]=type==='number'&&Number.isFinite(node.valueAsNumber)?node.valueAsNumber:node.value;
            changed();
        });
        return node;
    }
    function check(parent,label,value,update){
        const node=make('input');
        node.type='checkbox';
        node.checked=value;
        node.disabled=readonly;
        node.addEventListener('change',()=>{
            update(node.checked);
            changed();
        });
        const wrap=make('label');
        wrap.className='nc-check';
        wrap.append(node,make('span',label));
        parent.append(wrap);
    }
    function parentSelect(item){
        const select=make('select');
        select.disabled=readonly;
        const append=(value,label)=>{
            const option=make('option',label);
            option.value=value;
            select.append(option);
        };
        append('','Hauptpunkt');
        for(const choice of parentChoices){
            if(!choice.path.has(item.id))append(choice.id,choice.label);
        }
        if(item.parent&&!items[item.parent])append(item.parent,'Bisheriger Hauptpunkt: '+item.parent);
        select.value=item.parent;
        select.addEventListener('change',()=>{
            item.parent=select.value;
            changed();
            render();
        });
        return select;
    }
    function placement(parent,item){
        const box=make('div');
        box.className='nc-admin-options';
        const visibility=make('fieldset');
        visibility.append(make('legend','Anzeige in der Navigation'));
        for(const [key,label] of [['left','Links'],['top','Oben'],['mobile','Mobil']]){
            check(visibility,label,item[key],value=>{item[key]=value;});
        }
        if(item.id==='office'&&item.parent==='nav_club'){
            check(visibility,'Büro direkt im Header',item.topRoot,value=>{item.topRoot=value;});
        }
        const audience=make('fieldset');
        audience.append(make('legend','Sichtbar für'));
        for(const [key,label] of Object.entries(roles)){
            check(audience,label,item.roles.includes(key),value=>{
                const chosen=new Set(item.roles);
                if(value)chosen.add(key);
                else chosen.delete(key);
                item.roles=Object.keys(roles).filter(role=>chosen.has(role));
            });
        }
        audience.append(make('small','Ohne Auswahl gelten die bestehenden Seitenrechte.'));
        box.append(visibility,audience);
        const weights=make('div');
        weights.className='nc-admin-inputs';
        field(weights,'Reihenfolge links',input(item,'leftOrder','number'));
        field(weights,'Reihenfolge oben',input(item,'topOrder','number'));
        box.append(weights);
        parent.append(box);
    }
    function render(){
        const filter=query.value.trim().toLocaleLowerCase();
        const catalogue=sorted();
        parentChoices=catalogue.map(item=>{
            const path=lineage(item.id);
            return {id:item.id,path,label:Array.from(path).reverse().map(id=>items[id].label).join(' › ')};
        });
        const roots=catalogue.filter(item=>!parentOf(item));
        const matches=item=>(item.label+' '+item.id+' '+item.url).toLocaleLowerCase().includes(filter);
        const branches=roots.map(root=>({
            root,
            children:parentChoices.filter(choice=>choice.id!==root.id&&choice.path.has(root.id)).map(choice=>items[choice.id])
        })).filter(branch=>!filter||matches(branch.root)||branch.children.some(matches));
        if(!branches.some(branch=>branch.root.id===selected))selected=branches[0]?.root.id??null;

        list.replaceChildren();
        detail.replaceChildren();
        for(const {root,children} of branches){
            const row=make('li');
            const open=make('button');
            open.type='button';
            open.className='nc-admin-select';
            if(root.id===selected)open.setAttribute('aria-current','true');
            const count=make('span',children.length);
            count.className='nc-admin-count';
            const grip=make('span','☰');
            grip.className='nc-admin-grip';
            grip.setAttribute('aria-hidden','true');
            open.append(grip,icon(root,'•'),make('span',root.label),count);
            open.addEventListener('click',()=>{
                selected=root.id;
                expanded=null;
                render();
                list.querySelector('[aria-current]')?.focus();
            });
            sortable(row,root);
            row.append(open);
            list.append(row);
        }

        const branch=branches.find(({root})=>root.id===selected);
        if(!branch){
            detail.append(make('p','Keine Menüpunkte gefunden.'));
            return;
        }
        const {root,children}=branch;
        const title=make('h2');
        title.append(icon(root,'•'),document.createTextNode(root.label));
        detail.append(title,make('p','Hauptpunkt · '+children.length+' Unterpunkte'));
        const basics=make('div');
        basics.className='nc-admin-inputs nc-admin-root';
        const rootLabel=input(root,'label');
        rootLabel.addEventListener('input',()=>{
            title.lastChild.nodeValue=rootLabel.value;
            list.querySelector('[aria-current]')?.children[2].replaceChildren(rootLabel.value);
        });
        field(basics,'Bezeichnung',rootLabel);
        field(basics,'Icon',input(root,'icon'));
        field(basics,'URL oder Route',input(root,'url'));
        field(basics,'Übergeordneter Menüpunkt',parentSelect(root));
        check(basics,'Aktiv',root.active,value=>{root.active=value;});
        detail.append(basics);
        placement(detail,root);

        const childHeader=make('div');
        childHeader.className='nc-admin-subhead';
        childHeader.append(make('h3','Unterpunkte'));
        if(!readonly)childHeader.append(addButton('Unterpunkt anlegen',root.id));
        detail.append(childHeader);

        const visibleChildren=filter&&!matches(root)?children.filter(matches):children;
        const byParent=new Map();
        for(const item of children){
            const siblings=byParent.get(item.parent)||[];
            siblings.push(item);
            byParent.set(item.parent,siblings);
        }
        function rowFor(item,depth){
            const row=make('article');
            const line=make('div');
            line.className='nc-admin-child';
            line.style.setProperty('--nc-depth',Math.min(depth,4));
            const grip=make('span','☰');
            grip.className='nc-admin-grip';
            grip.setAttribute('aria-hidden','true');
            const label=input(item,'label');
            label.setAttribute('aria-label','Bezeichnung · '+item.label);
            const parent=parentSelect(item);
            parent.setAttribute('aria-label','Übergeordneter Menüpunkt · '+item.label);
            line.append(grip,icon(item,'•'),label,parent);
            check(line,'Aktiv',item.active,value=>{item.active=value;});

            const gear=make('button','⚙');
            gear.type='button';
            gear.className='nc-admin-gear';
            gear.setAttribute('aria-label','Einstellungen · '+item.label);
            gear.setAttribute('aria-expanded','false');
            line.append(gear);
            sortable(line,item);
            row.append(line);

            const extras=make('div');
            extras.className='nc-admin-child-settings';
            extras.hidden=true;
            function show(open){
                extras.hidden=!open;
                gear.setAttribute('aria-expanded',String(open));
                if(!open||extras.children.length)return;
                const fields=make('div');
                fields.className='nc-admin-inputs';
                field(fields,'Icon',input(item,'icon'));
                field(fields,'URL oder Route',input(item,'url'));
                if(!item.available)fields.append(make('small','Route derzeit nicht in der Projektkonfiguration.'));
                extras.append(fields);
                placement(extras,item);
            }
            gear.addEventListener('click',()=>{
                const open=extras.hidden;
                expanded=open?item.id:null;
                show(open);
            });
            if(expanded===item.id)show(true);
            row.append(extras);
            if(!filter){
                for(const sub of byParent.get(item.id)||[])row.append(rowFor(sub,depth+1));
            }
            return row;
        }
        for(const item of filter?visibleChildren:byParent.get(root.id)||[])detail.append(rowFor(item,0));
        if(!visibleChildren.length)detail.append(make('p','Keine Unterpunkte vorhanden.'));
    }
    function add(parent){
        const id='custom_nc_'+Array.from(crypto.getRandomValues(new Uint8Array(12)),n=>n.toString(16).padStart(2,'0')).join('');
        items[id]={id,kind:'custom',label:'Neuer Menüpunkt',icon:'',url:'#',parent,active:true,left:true,top:false,mobile:true,topRoot:false,leftOrder:9999,topOrder:9999,roles:[],available:true};
        query.value='';
        if(parent)expanded=id;
        else selected=id;
        changed();
        render();
        if(parent)detail.querySelector('[aria-expanded="true"]')?.closest('.nc-admin-child').querySelector('input')?.select();
        else detail.querySelector('input')?.select();
    }
    function addButton(label,parent){
        const button=make('button',label);
        button.type='button';
        button.className='btn';
        button.addEventListener('click',()=>add(parent));
        return button;
    }

    const settingsEl=admin.querySelector('[data-nc-settings]');
    for(const [name,label] of [['desktop','Desktop'],['tablet','Tablet'],['mobile','Smartphone']]){
        for(const [side,placement] of [['left','Links'],['top','Oben']]){
            const key=side+'_'+name;
            check(settingsEl,label+' · '+placement,settings[key],value=>{settings[key]=value;});
        }
    }
    query.addEventListener('input',render);
    order.addEventListener('change',render);
    const addRoot=admin.querySelector('[data-nc-add]');
    addRoot?.addEventListener('click',()=>add(''));
    form.addEventListener('submit',event=>{
        const operation=event.submitter?.value;
        if(operation==='restore'&&!window.confirm('Vorherige veröffentlichte Navigation wiederherstellen? Ein aktueller Entwurf wird verworfen.')){
            event.preventDefault();
            return;
        }
        if(operation==='draft'||operation==='save_and_publish'){
            const invalid=Array.from(detail.querySelectorAll('input')).find(node=>!node.closest('[hidden]')&&!node.checkValidity());
            if(invalid){
                event.preventDefault();
                invalid.reportValidity();
                return;
            }
            form.elements.nav_payload.value=JSON.stringify({items:draft(),settings});
        }
        form.elements.nav_selection.value=selected||'';
        dirty=false;
    });
    window.addEventListener('beforeunload',event=>{
        if(dirty){
            event.preventDefault();
            event.returnValue='';
        }
    });
    render();
})();

