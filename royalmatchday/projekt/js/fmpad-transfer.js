(() => {
    'use strict';

    async function mount(container, state, ui) {
        const { root, api, change, open, currency, date, empty, boot } = ui;
        const el = (tag, cls, text) => {
            const node = document.createElement(tag);
            if (cls) node.className = cls;
            if (text !== undefined) node.textContent = text;
            return node;
        };
        const button = (label, action, cls) => {
            const node = el('button', cls, label);
            node.type = 'button';
            node.addEventListener('click', action);
            return node;
        };
        const picture = (folder, filename, cls) => {
            if (!filename) return el('span', cls + ' fp-transfer-placeholder', '–');
            const image = el('img', cls);
            image.alt = '';
            image.src = root + '/uploads/' + folder + '/' + encodeURIComponent(filename);
            image.addEventListener('error', () => image.replaceWith(picture(folder, '', cls)), { once: true });
            return image;
        };
        const heading = label => el('h3', 'fp-transfer-heading', label);
        const accountKey = 'rmd-transfer-templates:' + Number(boot.user_id);
        const roomTypes = { buy: 'Festtransfer', loan: 'Leihe', contract: 'Spielervertrag' };

        if (state.room || state.player) {
            container.parentElement.classList.add('fp-transfer-room-app');
            const frame = el('iframe', 'fp-transfer-frame');
            frame.title = 'Transferverhandlungsraum im fmPad';
            const params = new URLSearchParams({ page: 'transfer-negotiation', fmpad_room: '1' });
            if (state.room) params.set('offer_id', Number(state.room));
            else {
                params.set('id', Number(state.player));
                params.set('offer_mode', state.mode === 'loan' ? 'loan' : 'buy');
            }
            if (state.completed && state.room) params.set('completed', '1');
            frame.src = root + '/?' + params;
            container.append(frame);
            frame.addEventListener('load', () => {
                if (!frame.isConnected) return;
                const doc = frame.contentDocument;
                if (doc?.querySelector('.tn-pad')) return;
                const error = el('div', 'fp-transfer-card');
                error.append(el('p', '', 'Der Verhandlungsraum konnte im fmPad nicht geöffnet werden.'));
                const link = el('a', 'fp-transfer-link', 'Verhandlung auf der Webseite öffnen ↗');
                params.delete('fmpad_room');
                link.href = root + '/?' + params;
                error.append(link);
                frame.replaceWith(error);
            });
            return;
        }

        const data = await api('transfers');
        if (!container.isConnected) return;
        const active = data.negotiations || [];
        const archive = data.archive || [];
        let preferences = data.preferences || { templates: [], watch: [], watched_players: [] };
        function syncTemplates() {
            try { localStorage.setItem(accountKey, JSON.stringify(preferences.templates || [])); } catch {}
        }
        syncTemplates();

        const app = el('div','fp-transfer-center');
        const hero = el('header','fp-transfer-hero');
        hero.append(heading('Transferverhandlungen'));
        if (data.can_negotiate) hero.append(button('+ Neue Anfrage', () => open({ view: 'new' }), 'fp-transfer-primary'));
        app.append(hero);
        const counts = [
            ['all','Aktive Gespräche',active.length],
            ['action','Antwort erforderlich',active.filter(room => room.action_required).length],
            ['contract','Vertragsphase',active.filter(room => room.phase === 'player_contract').length],
            ['ready','Abschlussbereit',active.filter(room => room.ready).length]
        ];
        const view = state.view || 'overview';
        let filter = view === 'contracts' ? 'contract' : (state.filter || 'all');
        const tabbar = el('nav','fp-transfer-tabs');
        tabbar.setAttribute('aria-label','Bereiche der Transfer-App');
        const content = el('section','fp-transfer-content');
        const views = [
            ['overview','Übersicht'],['negotiations','Verhandlungen (' + active.length + ')'],
            ['history','Transfers'],['archive','Transferarchiv'],['contracts','Vertragsangebote'],
            ['templates','Vorlagen'],['watch','Beobachtungsliste']
        ];
        for (const [id,label] of views) {
            const tab = button(label, () => open({ view: id }), id === view ? 'is-active' : '');
            if (id === view) tab.setAttribute('aria-current','page');
            tabbar.append(tab);
        }
        if (boot.apps.some(app => app.app_id === 'mail' && !Number(app.maintenance))) {
            tabbar.append(button('Mitteilungen (' + (boot.transfer_mail_unread || 0) + ')', ui.mail));
        }
        app.append(tabbar,content);
        container.append(app);

        const openPlayer = (id, mode = 'buy') => open({ player: Number(id), mode });
        function negotiationCard(room) {
            const card = button('', () => open({ room: room.id }), 'fp-transfer-card fp-transfer-row');
            const identity = el('div','fp-transfer-identity');
            const name = el('div');
            const position = el('small');
            if (room.flag) {
                const flag = el('img','fp-transfer-flag');
                flag.src = room.flag;
                flag.alt = '';
                flag.addEventListener('error',() => flag.remove(),{ once:true });
                position.append(flag,document.createTextNode(' '));
            }
            position.append(document.createTextNode([room.position,room.age ? room.age + ' Jahre' : ''].filter(Boolean).join(' · ')));
            name.append(el('strong','',room.player),position);
            identity.append(picture('player',room.picture,'fp-transfer-portrait'),name);
            const teams = el('div','fp-transfer-teams');
            teams.append(picture('club',room.seller_picture,'fp-transfer-crest'),el('span','','→'),picture('club',room.buyer_picture,'fp-transfer-crest'));
            const matchup = el('div','fp-transfer-matchup');
            matchup.append(teams,el('small','',[room.seller,room.buyer].filter(Boolean).join(' → ')));
            const status = el('div','fp-transfer-resolution');
            status.append(el('strong',room.ready ? 'is-success' : room.action_required ? 'is-action' : room.waiting ? 'is-waiting' : 'is-info',room.status));
            if (room.unread) status.append(el('small','is-info',room.unread + ' ungelesen'));
            const detail = el('div','fp-transfer-amount');
            const value = room.phase === 'player_contract' && room.contract_seasons ? room.contract_seasons + ' Saisons' : currency(room.amount);
            detail.append(el('strong','',value),el('small','',date(room.updated_at || room.expires_at)));
            if (room.expires_at) {
                const remaining = Math.max(0,room.expires_at - (Number(boot.time) || Date.now()/1000));
                detail.append(el('small','',remaining >= 3600 ? 'Noch ' + Math.ceil(remaining/3600) + ' Std. · ' + date(room.expires_at) : 'Frist · ' + date(room.expires_at)));
            }
            card.append(identity,matchup,status,detail);
            return card;
        }
        function searchBox(label, onInput) {
            const input = el('input','fp-transfer-search');
            input.type = 'search';
            input.placeholder = label;
            input.setAttribute('aria-label', label);
            input.addEventListener('input', () => onInput(input.value.trim().toLocaleLowerCase('de')));
            return input;
        }
        if (['overview','negotiations','contracts'].includes(view)) {
            const metrics = el('div','fp-transfer-metrics');
            const filters = el('div','fp-transfer-filter');
            const list = el('div','fp-transfer-list');
            list.setAttribute('aria-live','polite');
            function refresh() {
                for (const control of app.querySelectorAll('[data-transfer-filter]')) {
                    const selected = control.dataset.transferFilter === filter;
                    control.classList.toggle('is-active',selected);
                    control.setAttribute('aria-pressed',String(selected));
                }
                list.replaceChildren();
                const match = {
                    all: () => true, incoming: r => r.direction === 'incoming', outgoing: r => r.direction === 'outgoing',
                    action: r => r.action_required, contract: r => r.phase === 'player_contract', ready: r => r.ready
                };
                for (const room of active.filter(match[filter] || match.all)) list.append(negotiationCard(room));
                if (!list.children.length) empty(list,'Keine laufenden Verhandlungen für diese Auswahl.');
            }
            function choose(id) { filter = id; refresh(); }
            for (const [id,label,count] of counts) {
                const tab = button('', () => choose(id), 'fp-transfer-metric');
                tab.dataset.transferFilter = id;
                tab.append(el('strong','',String(count)),el('span','',label));
                metrics.append(tab);
            }
            for (const [id,label] of [['all','Alle'],['incoming','Eingehend'],['outgoing','Ausgehend'],['contract','Verträge']]) {
                const tab = button(label, () => choose(id));
                tab.dataset.transferFilter = id;
                filters.append(tab);
            }
            filters.append(button('Archiv', () => open({view:'archive'})));
            content.append(metrics,filters,list);
            refresh();
            return;
        }
        if (view === 'archive' || view === 'history') {
            const isArchive = view === 'archive';
            const records = isArchive ? archive : data.transfers;
            const list = el('div','fp-transfer-list');
            const actions = el('div','fp-transfer-filter');
            let query = '';
            const seasons = el('select','fp-transfer-search');
            seasons.setAttribute('aria-label','Saison');
            const all = el('option','','Alle Saisons');
            all.value = '';
            seasons.append(all);
            for (const name of new Set(records.map(room => room.season).filter(Boolean))) seasons.append(el('option','',name));
            function draw() {
                list.replaceChildren();
                for (const record of records) {
                    const name = isArchive ? record.player : (record.kunstname || [record.vorname,record.nachname].join(' '));
                    if (![name,record.seller,record.buyer].join(' ').toLocaleLowerCase('de').includes(query)) continue;
                    if (seasons.value && record.season !== seasons.value) continue;
                    const label = isArchive ? ({completed:'Abgeschlossen',rejected:'Abgelehnt',superseded:'Ersetzt',cancelled:'Zurückgezogen',expired:'Abgelaufen'}[record.status] || record.status) : (Number(record.loan) ? 'Leihe' : 'Bestätigt');
                    const action = isArchive ? () => open({ room: record.offer_id }) : () => {
                        window.location.href = root + '/?page=player&id=' + Number(record.player_id);
                    };
                    const entry = button('',action,'fp-transfer-card fp-transfer-history');
                    entry.append(el('strong','',name),el('span','',record.seller + ' → ' + record.buyer),
                        el('small','',[currency(record.amount),record.season,date(record.archived_at || record.timestamp)].filter(Boolean).join(' · ')),el('b',record.status === 'rejected' ? 'is-action' : 'is-success',label));
                    list.append(entry);
                }
                if (!list.children.length) empty(list,isArchive ? 'Keine passenden Verhandlungen im Archiv.' : 'Keine passenden bestätigten Transfers.');
            }
            actions.append(searchBox('Spieler oder Verein suchen …', value => { query = value; draw(); }));
            if (seasons.options.length > 1) actions.append(seasons);
            seasons.addEventListener('change',draw);
            content.append(heading(isArchive ? 'Verhandlungsarchiv' : 'Abgeschlossene Transfers'),actions,list);
            draw();
            return;
        }
        if (view === 'templates') {
            content.append(heading('Angebotsvorlagen'));
            if (!preferences.templates?.length) empty(content,'Speichere Konditionen im geöffneten Verhandlungsraum als Vorlage.');
            for (const [index, template] of (preferences.templates || []).entries()) {
                const card = el('article','fp-transfer-card fp-transfer-history');
                card.append(el('strong','',template.name),el('span','',roomTypes[template.type]), button('Entfernen',async () => {
                    const templates = preferences.templates.filter((_,key) => key !== index);
                    const next = await change('transfer-templates',{templates:JSON.stringify(templates)});
                    if (!next) return;
                    preferences = next;
                    syncTemplates();
                    open({view:'templates'},true);
                }));
                content.append(card);
            }
            return;
        }
        if (view === 'watch') {
            content.append(heading('Beobachtungsliste'));
            if (!(preferences.watched_players || []).length) empty(content,'Spieler lassen sich über „Neue Anfrage“ auf die Beobachtungsliste setzen.');
            for (const player of preferences.watched_players || []) {
                const card = el('article','fp-transfer-card fp-transfer-history');
                card.append(el('strong','',player.name),el('span','',player.club || 'Vereinslos'),
                    button('Anfrage vorbereiten',() => openPlayer(player.id),'fp-transfer-primary'),
                    button('Entfernen',async () => {
                        const next = await change('transfer-watch',{player:player.id,remove:1});
                        if (next) open({view:'watch'},true);
                    }));
                content.append(card);
            }
            return;
        }
        if (view === 'new') {
            content.append(heading('Spieler für eine Anfrage suchen'));
            const list = el('div','fp-transfer-list');
            const form = el('form','fp-transfer-filter');
            const input = searchBox('Spielername eingeben …', () => {});
            input.required = true;
            input.minLength = 2;
            const submit = el('button','fp-transfer-primary','Suchen');
            submit.type = 'submit';
            form.append(input,submit);
            let request = 0;
            form.addEventListener('submit',async event => {
                event.preventDefault();
                const current = ++request;
                list.replaceChildren(el('p','','Spieler werden gesucht …'));
                try {
                    const found = await api('transfer-players',{q:input.value.trim()});
                    if (current !== request || !list.isConnected) return;
                    list.replaceChildren();
                    for (const player of found.players) {
                        const url = new URL(player.url,window.location.href);
                        const id = Number(url.searchParams.get('id'));
                        if (!id) continue;
                        const card = el('article','fp-transfer-card fp-transfer-history');
                        card.append(el('strong','',player.label),el('span','',player.meta),
                            button('Anfrage vorbereiten',() => openPlayer(id),'fp-transfer-primary'),
                            button((preferences.watch || []).includes(id) ? 'Beobachtet' : 'Beobachten',async event => {
                                const remove = (preferences.watch || []).includes(id);
                                const control = event.currentTarget;
                                control.disabled = true;
                                const next = await change('transfer-watch',{player:id,remove:remove ? 1 : ''});
                                if (next) {
                                    preferences = next;
                                    control.textContent = remove ? 'Beobachten' : 'Beobachtet';
                                }
                                control.disabled = false;
                            }));
                        list.append(card);
                    }
                    if (!list.children.length) empty(list,'Keine passenden Spieler gefunden.');
                } catch (error) {
                    if (current === request) list.replaceChildren(el('p','',error.message));
                }
            });
            content.append(form,list);
        }
    }

    window.RmdFmPadTransfers = { mount };
})();
