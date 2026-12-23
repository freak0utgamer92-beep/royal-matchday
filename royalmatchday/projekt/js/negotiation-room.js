function addMessageDocumentLink(bubble,message) {
    const labels = {
        club_offer_submitted:'Transferangebot',club_offer_resubmitted:'Transferangebot',club_countered:'Gegenangebot',
        player_contract_submitted:'Vertragsangebot',club_accepted:'Vereinszusage',player_accepted:'Spielerzusage',
        player_accepted_user_transfer:'Spielerzusage',cancelled:'Rückzug',club_rejected:'Ablehnung'
    };
    if (labels[message.key]) {
        const label = document.createElement('span');
        label.className = 'ce-message-type';
        label.textContent = labels[message.key];
        bubble.querySelector('.tn-meta').after(label);
    }
    if (Number(message.revision) > 0) {
        const link = document.createElement('a');
        link.href = '#tn-version-' + Number(message.revision);
        link.dataset.tnOpen = 'documents';
        link.textContent = 'Dokument · Version ' + Number(message.revision);
        bubble.append(link);
    }
}

document.querySelectorAll('[data-nc-print]').forEach(button => {
    button.addEventListener('click', () => {
        const version = button.closest('.tn-document');
        document.body.classList.add('tn-print-document');
        version.classList.add('tn-print-selection');
        try {
            window.print();
        } finally {
            version.classList.remove('tn-print-selection');
            document.body.classList.remove('tn-print-document');
        }
    });
});

(() => {
    const room = document.querySelector('[data-tn-room]');
    if (!room) return;
    const tabs = [...room.querySelectorAll('[data-tn-tab]')];
    const panels = [...room.querySelectorAll('[data-tn-panel]')];
    function activate(name) {
        for (const tab of tabs) {
            const selected = tab.dataset.tnTab === name;
            tab.setAttribute('aria-selected', String(selected));
            tab.tabIndex = selected ? 0 : -1;
        }
        for (const panel of panels) panel.hidden = panel.dataset.tnPanel !== name;
    }
    const nav = room.querySelector('[data-tn-tabs]');
    const mobileChat = nav.querySelector('.tn-mobile-chat-tab');
    const tablist = document.createElement('div');
    tablist.className = 'tn-tablist';
    tablist.setAttribute('role', 'tablist');
    tablist.setAttribute('aria-label', 'Angebotsbereiche');
    nav.prepend(tablist);
    for (const [index, tab] of tabs.entries()) {
        tablist.append(tab);
        tab.id = 'tn-tab-' + tab.dataset.tnTab;
        tab.setAttribute('role', 'tab');
        tab.setAttribute('aria-controls', panels[index].id);
        panels[index].setAttribute('role', 'tabpanel');
        panels[index].setAttribute('aria-labelledby', tab.id);
        tab.addEventListener('click', event => {
            event.preventDefault();
            activate(tab.dataset.tnTab);
        });
        tab.addEventListener('keydown', event => {
            const next = { ArrowRight: (index + 1) % tabs.length, ArrowLeft: (index + tabs.length - 1) % tabs.length, Home: 0, End: tabs.length - 1 }[event.key];
            if (next === undefined) return;
            event.preventDefault();
            activate(tabs[next].dataset.tnTab);
            tabs[next].focus();
        });
    }
    mobileChat.addEventListener('click', event => {
        event.preventDefault();
        const chat = room.querySelector('#tn-chat');
        chat.focus({ preventScroll: true });
        room.querySelector('#tn-room-chat').scrollIntoView();
    });
    const documentHash = location.hash.startsWith('#tn-version-') || location.hash.includes('tn-documents');
    activate(documentHash ? 'documents' : 'editor');
    if (location.hash.startsWith('#tn-version-')) {
        const version = document.getElementById(location.hash.slice(1));
        if (version) version.open = true;
    }
    room.addEventListener('click', event => {
        const link = event.target.closest('[data-tn-open]');
        if (!link || link.tagName !== 'A') return;
        activate(link.dataset.tnOpen);
        const id = link.getAttribute('href');
        const target = id?.startsWith('#tn-version-') ? document.getElementById(id.slice(1)) : null;
        if (target) target.open = true;
        if (!target && id?.startsWith('#tn-version-')) {
            event.preventDefault();
            const refresh = room.querySelector('[data-nc-refresh]');
            if (refresh) location.href = refresh.href + id;
        }
    });
    const editor = room.querySelector('[data-nc-editor]');
    const completionButton = room.querySelector('.tn-complete button');
    const editorAction = editor?.querySelector('[type=submit]') || completionButton;
    if (editorAction) {
        const footerButton = room.querySelector('[data-tn-submit-editor]');
        footerButton.textContent = completionButton ? 'Zur Abschlussprüfung' : editorAction.textContent.trim();
        footerButton.hidden = false;
        footerButton.addEventListener('click', () => {
            activate('editor');
            if (completionButton) {
                completionButton.focus();
                return;
            }
            editor.requestSubmit(editorAction);
        });
    }

    const chat = room.querySelector('#tn-chat');
    chat.scrollTop = chat.scrollHeight;
    room.addEventListener('submit', event => {
        const action = event.target.elements?.namedItem('action')?.value;
        const confirmations = {
            'directtransfer-accept': 'Vereinsangebot verbindlich annehmen?',
            'directtransfer-accept-counter': 'Dieses Gegenangebot als Gesamtpaket verbindlich annehmen?',
            'directtransfer-reject': 'Dieses Angebot ablehnen oder zurückziehen?',
            'directtransfer-contract-offer': 'Vertragsangebot verbindlich übermitteln?'
        };
        if (event.defaultPrevented || !confirmations[action] || event.target.getAttribute('onsubmit')) return;
        if (!confirm(confirmations[action])) event.preventDefault();
    });
    const preview = room.querySelector('[data-tn-preview]');
    if (!editor) return;
    preview.hidden = false;
    const terms = preview.querySelector('[data-tn-draft-fields]');
    const costs = preview.querySelector('[data-tn-costs]');
    const plan = preview.querySelector('[data-tn-payment-plan]');
    const money = new Intl.NumberFormat('de-DE', { maximumFractionDigits: 0 });
    const format = value => money.format(value) + ' ' + room.dataset.currency;
    const field = name => editor.elements.namedItem(name);
    function number(name) {
        const result = Number((field(name)?.value || '').replace(/[.\s]/g, ''));
        return Number.isSafeInteger(result) && result >= 0 ? result : 0;
    }
    function row(list, label, value) {
        const heading = document.createElement('dt');
        const cell = document.createElement('dd');
        heading.textContent = label;
        cell.textContent = value;
        list.append(heading, cell);
    }
    function render() {
        terms.replaceChildren();
        costs.replaceChildren();
        plan.replaceChildren();
        const available = (name, label, formatter = format) => {
            if (field(name)) row(terms, label, formatter(number(name)));
        };
        const seasons = value => value + (value === 1 ? ' Saison' : ' Saisons');
        if (field('contract_salary')) {
            available('contract_matches', 'Vertragsdauer', seasons);
            for (const [name, label] of Object.entries({
                salary: 'Saisongehalt', goal_bonus: 'Torprämie', appearance_bonus: 'Einsatzprämie',
                assist_bonus: 'Vorlagenprämie', title_bonus: 'Titelprämie', clean_sheet_bonus: 'Zu-null-Prämie', release_clause: 'Ausstiegsklausel'
            })) available('contract_' + name, label);
            const salary = number('contract_salary');
            const length = number('contract_matches');
            row(costs, 'Garantiertes Grundgehalt', format(salary * length));
            if (room.dataset.salarySum !== undefined) {
                const reserve = 2 * (Number(room.dataset.salarySum) + salary);
                row(costs, 'Erforderliche Budgetdeckung', format(reserve));
                if (room.dataset.budget !== undefined && reserve > Number(room.dataset.budget)) {
                    row(costs, 'Fehlende Deckung laut Gehaltsprüfung', format(reserve - Number(room.dataset.budget)));
                }
            }
            for (let season = 1; season <= Math.min(6,length); season++) {
                const item = document.createElement('p');
                item.textContent = 'Vertragssaison ' + season + ' · ' + format(salary);
                plan.append(item);
            }
            for (const cell of room.querySelectorAll('[data-ce-compare]')) {
                const key = cell.dataset.ceCompare;
                const current = number('contract_' + key);
                const previous = Number(cell.dataset.previous);
                cell.textContent = key === 'matches' ? seasons(current) : format(current);
                cell.classList.toggle('ce-increase',cell.dataset.previous !== undefined && current > previous);
                cell.classList.toggle('ce-decrease',cell.dataset.previous !== undefined && current < previous);
            }
            return;
        }
        if (field('loan_fee')) {
            available('loan_seasons', 'Leihdauer', seasons);
            available('loan_fee', 'Leihgebühr');
            available('loan_salary_share_pct', 'Gehaltsbeteiligung', value => value + ' %');
            available('loan_min_play_pct', 'Mindesteinsatzquote', value => value + ' %');
            available('loan_buy_option_price', 'Kaufoption');
            if (number('loan_buy_option_price')) available('loan_buy_option_installment_seasons','Raten der Kaufoption',String);
            row(costs, 'Garantierte Leihgebühr', format(number('loan_fee')));
            if (field('loan_buy_obligation')?.checked) {
                available('loan_buy_obligation_price', 'Kaufpflicht');
                available('loan_buy_obligation_installment_seasons','Raten der Kaufpflicht',String);
            }
            return;
        }
        available('amount', 'Garantierte Ablösesumme');
        available('installment_seasons', 'Saisonraten', String);
        available('resale_bonus_pct', 'Weiterverkaufsbeteiligung', value => value + ' %');
        const metric = field('performance_metric');
        const bonus = metric?.value && number('performance_target') > 0 ? number('performance_bonus_amount') : 0;
        if (bonus) {
            row(terms, 'Leistungsbonus', format(bonus));
            row(terms, 'Bonusbedingung', number('performance_target') + ' ' + metric.selectedOptions[0].textContent);
        }
        for (const [direction,label] of [['out','Tauschspieler des aufnehmenden Vereins'],['in','Tauschspieler des abgebenden Vereins']]) {
            const names = [1,2,3,4,5].map(index => field('exchange_' + direction + '_' + index)).filter(select => Number(select?.value) > 0);
            if (names.length) row(terms,label,names.map(select => select.selectedOptions[0].textContent).join(', '));
        }
        const amount = number('amount');
        row(costs, 'Garantierte Ablöse', format(amount));
        if (bonus) {
            row(costs, 'Bedingter Leistungsbonus', format(bonus));
            row(costs, 'Ablöse inkl. bedingtem Bonus', format(amount + bonus));
        }
        if (field('resale_bonus_pct')) row(costs, 'Weiterverkaufsbeteiligung', number('resale_bonus_pct') + ' %');
        const count = number('installment_seasons');
        if (count < 1 || count > 5) return;
        const regular = Math.floor(amount / count);
        const firstPayment = amount - (count - 1) * regular;
        if (count > 1) row(terms, 'Erste Rate bei Abschluss', format(firstPayment));
        if (room.dataset.budget !== undefined) {
            const budget = Number(room.dataset.budget);
            row(costs, 'Aktuelles Transferbudget', format(budget));
            if (firstPayment > budget) row(costs, 'Erste Rate über dem Budget', format(firstPayment - budget));
        }
        for (let index = 0; index < count; index++) {
            const payment = index === 0 ? amount - (count - 1) * regular : regular;
            const line = document.createElement('div');
            const name = document.createElement('span');
            const bar = document.createElement('progress');
            const value = document.createElement('strong');
            line.className = 'tn-payment-line';
            name.textContent = index === 0 ? 'Bei Abschluss' : 'Folgesaison ' + index;
            bar.max = Math.max(amount, 1);
            bar.value = payment;
            bar.setAttribute('aria-hidden', 'true');
            value.textContent = format(payment);
            line.append(name, bar, value);
            plan.append(line);
        }
    }
    const financePanel = room.querySelector('[data-tn-finance-panel]');
    const financeCopy = financePanel.querySelector('[data-tn-finance-copy]');
    financePanel.hidden = false;
    const financeEmpty = room.querySelector('[data-tn-finance-empty]');
    if (financeEmpty) financeEmpty.hidden = true;
    function updatePreview() {
        render();
        const copy = preview.querySelector('[data-tn-draft-finance]').cloneNode(true);
        copy.querySelector('h3').remove();
        financeCopy.replaceChildren(copy);
    }
    editor.addEventListener('input', updatePreview);
    editor.addEventListener('change', updatePreview);
    updatePreview();
})();

(() => {
    const room = document.querySelector('.nc-room-live');
    if (!room) return;
    const chat = document.querySelector('#tn-chat');
    const presence = room.querySelector('[data-nc-presence]');
    const feedback = room.querySelector('[data-nc-feedback]');
    const refresh = room.querySelector('[data-nc-refresh]');
    const composer = room.querySelector('[data-nc-message]');
    const note = room.closest('[data-tn-room]').querySelector('#nc-note');
    const save = room.closest('[data-tn-room]').querySelector('[data-nc-save]');
    const restore = room.closest('[data-tn-room]').querySelector('[data-nc-restore]');
    const editor = document.querySelector('[data-nc-editor]');
    const draftFields = /^(amount|installment_seasons|resale_bonus_pct|performance_.+|exchange_.+|clear_exchange|comment|loan_.+|contract_.+)$/;
    const senderLabels = { system: 'System', club_ai: 'KI-Vereinsvertretung', player: 'Spieler', advisor: 'Spielerberater', admin: 'Administration' };
    const jump = room.querySelector('[data-ce-unread]');
    jump?.addEventListener('click', () => { chat.scrollTop = chat.scrollHeight; jump.hidden = true; });
    let cursor = Math.max(0, ...Array.from(chat.querySelectorAll('[data-message-id]'), row => Number(row.dataset.messageId) || 0));
    let delay = 7000;
    let timer;
    let polling = false;
    let stopped = false;
    let initialized = false;
    let savedDraft;
    let pendingMessage;

    function announce(text) {
        feedback.hidden = !text;
        feedback.textContent = text;
    }

    async function request(action, fields = {}) {
        const response = await fetch(room.dataset.endpoint, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
            body: new URLSearchParams({ action, offer_id: room.dataset.offer, csrf: room.dataset.csrf, after: String(cursor), ...fields }),
            signal: AbortSignal.timeout ? AbortSignal.timeout(12000) : undefined
        });
        const data = await response.json();
        if (!response.ok) {
            if (response.status === 403 || response.status === 404) {
                stopped = true;
                refresh.hidden = false;
                if (composer) composer.querySelector('button').disabled = true;
                save.disabled = true;
            }
            throw new Error(data.error);
        }
        showState(data);
        return data;
    }

    function showState(data) {
        if (presence) presence.textContent = data.partner_present ? 'Gegenseite ist im Raum' : 'Gegenseite ist derzeit nicht im Raum';
        if (!initialized) {
            if (!note.value) note.value = data.note;
            savedDraft = data.draft;
            restore.disabled = !editor || !savedDraft || !Object.keys(savedDraft).length;
            initialized = true;
        }
        if (String(data.revision) !== room.dataset.revision
            || (data.player_revision != null && String(data.player_revision) !== room.dataset.playerRevision) || data.phase !== room.dataset.phase
                || data.status !== room.dataset.status || data.player_status !== room.dataset.playerStatus
                || data.admin_status !== room.dataset.adminStatus || data.closed) {
            refresh.hidden = false;
            const phases = ['club_offer','player_contract','completion'];
            if (room.closest('[data-tn-pad]') && phases.indexOf(data.phase) > phases.indexOf(room.dataset.phase) && !editor && !data.closed) {
                window.location.replace(refresh.href);
                return;
            }
        }
        if (data.closed) if (composer) composer.querySelector('button').disabled = true;

        const oldBottom = chat.scrollHeight - chat.scrollTop - chat.clientHeight < 60;
        let added = false;
        for (const message of data.messages) {
            if (message.id <= cursor) continue;
            const entry = document.createElement('article');
            entry.className = 'tn-message';
            entry.dataset.messageId = String(message.id);
            const avatar = document.createElement('span');
            avatar.className = 'tn-avatar';
            avatar.textContent = message.sender === 'manager' ? 'M' : '•';
            avatar.setAttribute('aria-hidden', 'true');
            const bubble = document.createElement('div');
            bubble.className = 'tn-bubble';
            const meta = document.createElement('div');
            meta.className = 'tn-meta';
            const name = document.createElement('span');
            name.textContent = message.name || senderLabels[message.sender] || 'Manager';
            const time = document.createElement('small');
            time.textContent = message.date;
            meta.append(name, time);
            const copy = document.createElement('div');
            copy.className = 'tn-text';
            copy.textContent = message.text;
            bubble.append(meta, copy);
            addMessageDocumentLink(bubble,message);
            entry.append(avatar, bubble);
            chat.append(entry);
            added = true;
            cursor = message.id;
        }
        if (oldBottom) chat.scrollTop = chat.scrollHeight;
        else if (added && jump) jump.hidden = false;
    }

    async function poll() {
        clearTimeout(timer);
        if (document.hidden || polling || stopped) return;
        polling = true;
        try {
            const data = await request('poll');
            delay = data.messages.length === 100 ? 1000 : 7000;
        } catch (error) {
            if (presence) presence.textContent = 'Verbindung unterbrochen';
            delay = Math.min(delay * 2, 60000);
            if (stopped) announce(error.message);
        } finally {
            polling = false;
            if (!stopped && !document.hidden) timer = setTimeout(poll, delay);
        }
    }

    composer?.addEventListener('submit', async event => {
        event.preventDefault();
        const fields = new FormData(composer);
        const message = String(fields.get('message')).trim();
        if (!message) return;
        if (!pendingMessage || pendingMessage.message !== message) {
            const bytes = crypto.getRandomValues(new Uint8Array(16));
            const nonce = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
            pendingMessage = { message, nonce };
        }
        const button = composer.querySelector('button');
        button.disabled = true;
        try {
            const sent = pendingMessage;
            await request('send', sent);
            if (String(composer.elements.message.value).trim() === sent.message) composer.reset();
            pendingMessage = null;
            announce('Nachricht gesendet.');
        } catch (error) {
            announce(error.message || 'Die Nachricht konnte nicht gesendet werden.');
        } finally {
            button.disabled = stopped;
        }
    });

    save.addEventListener('click', async () => {
        save.disabled = true;
        const draft = {};
        if (editor) {
            for (const field of editor.elements) {
                if (!draftFields.test(field.name) || field.disabled) continue;
                draft[field.name] = field.type === 'checkbox' ? (field.checked ? '1' : '0') : field.value;
            }
        }
        try {
            const fields = { note: note.value, draft: JSON.stringify(draft) };
            const response = await request('save', fields);
            savedDraft = response.draft;
            restore.disabled = !editor || !savedDraft || !Object.keys(savedDraft).length;
            announce('Privat gespeichert.');
        } catch (error) {
            announce(error.message || 'Der Entwurf konnte nicht gespeichert werden.');
        } finally {
            save.disabled = stopped;
        }
    });

    restore.addEventListener('click', () => {
        if (!editor || !savedDraft) return;
        for (const [name, value] of Object.entries(savedDraft)) {
            const field = editor.elements.namedItem(name);
            if (!field || !draftFields.test(name)) continue;
            if (field.type === 'checkbox') field.checked = value === '1';
            else field.value = value;
            field.dispatchEvent(new Event('input', { bubbles: true }));
        }
        announce('Entwurf in das Angebotsformular übernommen.');
        editor.scrollIntoView({ block: 'center' });
    });

    document.addEventListener('visibilitychange', poll);
    window.addEventListener('online', poll);
    poll();
})();

(() => {
    const room = document.querySelector('[data-tn-room]');
    if (!room) return;
    const editor = room.querySelector('[data-nc-editor]');
    const chat = room.querySelector('#tn-chat');
    const history = room.querySelector('[data-tn-history]');
    if (history) history.addEventListener('click', async () => {
        history.disabled = true;
        const label = history.textContent;
        try {
            const response = await fetch(history.dataset.url, {
                method: 'POST', credentials: 'same-origin',
                body: new URLSearchParams({action:'history',offer_id:history.dataset.offer,csrf:history.dataset.csrf,before:history.dataset.before})
            });
            const data = await response.json();
            if (!response.ok) throw new Error(data.error);
            const oldHeight = chat.scrollHeight;
            const fragment = document.createDocumentFragment();
            for (const message of data.messages) {
                const entry = document.createElement('article');
                entry.className = 'tn-message';
                entry.dataset.messageId = String(message.id);
                const bubble = document.createElement('div');
                bubble.className = 'tn-bubble';
                const meta = document.createElement('div');
                meta.className = 'tn-meta';
                const name = document.createElement('span');
                name.textContent = message.name || ({system:'System',player:'Spieler',advisor:'Spielerberatung',admin:'Administration',club_ai:'Vereinsvertretung'}[message.sender] || 'Manager');
                const time = document.createElement('small');
                time.textContent = message.date;
                meta.append(name,time);
                const text = document.createElement('div');
                text.className = 'tn-text';
                text.textContent = message.text;
                bubble.append(meta,text);
                addMessageDocumentLink(bubble,message);
                entry.append(bubble);
                fragment.append(entry);
            }
            chat.prepend(fragment);
            chat.scrollTop += chat.scrollHeight - oldHeight;
            history.hidden = !data.more;
            if (data.messages.length) history.dataset.before = data.messages[0].id;
        } catch {
            history.textContent = 'Nachrichten erneut laden';
        } finally {
            history.disabled = false;
            if (history.hidden) {
                chat.focus();
                history.textContent = label;
            }
        }
    });
    const footerActions = room.querySelector('.tn-room-actions > .tn-actions');
    const mobile = matchMedia('(max-width: 560px)');
    if (footerActions) {
        const marker = document.createComment('Footer actions');
        const menu = document.createElement('details');
        menu.className = 'tn-pad-action-menu';
        const label = document.createElement('summary');
        label.textContent = 'Weitere Aktionen';
        menu.append(label);
        footerActions.before(marker);
        function adaptActions() {
            if (mobile.matches) {
                marker.after(menu);
                menu.append(footerActions);
            } else {
                marker.after(footerActions);
                menu.remove();
            }
        }
        mobile.addEventListener('change',adaptActions);
        adaptActions();
    }

    for (const control of room.querySelectorAll('[data-tn-expand]')) {
        const panel = document.getElementById(control.dataset.tnExpand);
        const dialog = document.createElement('dialog');
        dialog.className = 'ce-dialog tn-wrap tn-workspace';
        dialog.setAttribute('aria-label',control.textContent);
        const close = document.createElement('button');
        close.type = 'button';
        close.textContent = 'Schließen';
        dialog.append(close);
        document.body.append(dialog);
        let marker;
        close.addEventListener('click', () => dialog.close());
        dialog.addEventListener('close', () => {
            marker.replaceWith(panel);
            control.hidden = false;
            control.focus();
        });
        control.addEventListener('click', () => {
            marker = document.createComment('Panel position');
            panel.before(marker);
            control.hidden = true;
            dialog.append(panel);
            dialog.showModal();
        });
    }

    if (!editor) return;
    const draftKey = [
        'rmd-fmpad-draft',room.dataset.user,room.dataset.club,room.dataset.player,room.dataset.offer,
        room.dataset.mode,room.dataset.phase,room.dataset.clubRevision,room.dataset.playerRevision
    ].join(':');
    const types = /^(amount|installment_seasons|resale_bonus_pct|performance_(metric|target|bonus_amount)|loan_(fee|seasons|min_play_pct|salary_share_pct|buy_option_price|buy_option_installment_seasons|buy_obligation|buy_obligation_price|buy_obligation_installment_seasons)|contract_(matches|salary|goal_bonus|appearance_bonus|assist_bonus|title_bonus|clean_sheet_bonus|release_clause))$/;
    const draftFields = /^(exchange_(in|out)_[1-5]|clear_exchange|comment)$/;
    const templateKey = 'rmd-transfer-templates:' + Number(room.dataset.user);
    const type = room.dataset.phase === 'player_contract' ? 'contract' : room.dataset.mode;
    function fields(includePrivate) {
        const result = {};
        for (const field of editor.elements) {
            if (field.type === 'hidden' || field.disabled || !(types.test(field.name) || (includePrivate && draftFields.test(field.name)))) continue;
            result[field.name] = field.type === 'checkbox' ? (field.checked ? '1' : '0') : field.value;
        }
        return result;
    }
    function apply(values) {
        for (const [name,value] of Object.entries(values || {})) {
            const field = editor.elements.namedItem(name);
            if (!field || field.type === 'hidden' || !(types.test(name) || draftFields.test(name))) continue;
            if (field.type === 'checkbox') field.checked = value === '1';
            else if (field.tagName !== 'SELECT' || Array.from(field.options).some(option => option.value === value)) field.value = value;
        }
        editor.dispatchEvent(new Event('input',{bubbles:true}));
    }
    function persist() { try { sessionStorage.setItem(draftKey,JSON.stringify(fields(true))); } catch {} }
    const serverFields = fields(true);
    try { apply(JSON.parse(sessionStorage.getItem(draftKey) || 'null')); } catch {}
    editor.addEventListener('input',persist);
    editor.addEventListener('change',persist);
    editor.addEventListener('submit',persist);

    const saveDraft = room.querySelector('[data-ce-save]');
    const shared = room.querySelector('[data-nc-save]');
    if (saveDraft && shared) {
        saveDraft.hidden = false;
        saveDraft.addEventListener('click',() => {
            persist();
            shared.click();
            room.querySelector('[data-nc-feedback]')?.scrollIntoView({block:'nearest'});
        });
    }
    const counter = room.querySelector('[data-ce-counter]');
    if (counter) {
        const original = serverFields;
        counter.addEventListener('click',() => {
            if (JSON.stringify(fields(true)) !== JSON.stringify(original)
                && !confirm('Entwurf durch die Konditionen des Gegenangebots ersetzen?')) return;
            apply(original);
            counter.textContent = 'Gegenangebot im Entwurf';
            editor.scrollIntoView({block:'nearest'});
        });
    }
    for (const input of editor.querySelectorAll('input.cm-money-input, input[name="contract_matches"]')) {
        const isMoney = input.classList.contains('cm-money-input');
        const bounds = isMoney ? [input.required ? 1 : 0,2147483647] : [1,6];
        const interval = isMoney ? (input.name.includes('bonus') ? 10000 : 100000) : 1;
        const stepper = document.createElement('div');
        stepper.className = 'ce-stepper';
        input.before(stepper);
        function adjust(delta) {
            const control = document.createElement('button');
            control.type = 'button';
            control.textContent = delta < 0 ? '−' : '+';
            const label = input.labels?.[0]?.textContent || input.closest('.tn-field')?.querySelector('label')?.textContent || 'Betrag';
            control.setAttribute('aria-label',label.trim() + (delta < 0 ? ' senken' : ' erhöhen'));
            control.addEventListener('click',() => {
                const number = Number(input.value.replace(/[.\s]/g,'')) || 0;
                input.value = String(Math.min(bounds[1],Math.max(bounds[0],number + delta)));
                input.dispatchEvent(new Event('input',{bubbles:true}));
                input.dispatchEvent(new Event('change',{bubbles:true}));
            });
            return control;
        }
        stepper.append(adjust(-interval),input,adjust(interval));
        if (isMoney) {
            function validate() {
                const value = input.value.trim().replace(/\u00a0/g,' ');
                const valid = value === '' || /^(?:[0-9]+|[0-9]{1,3}(?:[. ][0-9]{3})+)$/.test(value);
                const number = Number(value.replace(/[. ]/g,''));
                const message = valid && (!value || (number >= bounds[0] && number <= bounds[1])) ? '' : 'Bitte einen gültigen ganzen Betrag eingeben.';
                input.setCustomValidity(message);
                input.setAttribute('aria-invalid',String(Boolean(message)));
            }
            input.addEventListener('input',validate);
            input.addEventListener('blur',() => {
                validate();
                if (input.value && input.validity.valid) input.value = new Intl.NumberFormat('de-DE').format(Number(input.value.replace(/[.\s]/g,'')));
            });
            validate();
        }
    }

    if (!room.hasAttribute('data-tn-pad')) return;
    const row = document.createElement('div');
    row.className = 'tn-pad-templates';
    const name = document.createElement('input');
    name.type = 'text';
    name.maxLength = 60;
    name.placeholder = 'Vorlagenname';
    name.setAttribute('aria-label','Vorlagenname');
    const save = document.createElement('button');
    save.type = 'button';
    save.textContent = 'Als Vorlage speichern';
    const pick = document.createElement('select');
    pick.setAttribute('aria-label','Angebotsvorlage anwenden');
    const feedback = document.createElement('span');
    feedback.setAttribute('role','status');
    row.append(name,save,pick,feedback);
    editor.before(row);
    let templates = [];
    function hydrate() {
        try { templates = JSON.parse(localStorage.getItem(templateKey) || '[]'); } catch { templates = []; }
        if (!Array.isArray(templates)) templates = [];
        pick.replaceChildren(new Option('Vorlage anwenden',''));
        templates.forEach((template,index) => {
            if (template.type === type) pick.add(new Option(template.name,String(index)));
        });
        pick.hidden = pick.options.length < 2;
    }
    hydrate();
    pick.addEventListener('change',() => {
        if (pick.value === '') return;
        apply(templates[Number(pick.value)].fields);
        feedback.textContent = 'Vorlage übernommen.';
        pick.selectedIndex = 0;
    });
    save.addEventListener('click',async () => {
        const title = name.value.trim();
        if (!title) {
            name.focus();
            return;
        }
        save.disabled = true;
        try {
            const url = new URL('fmpad.php',location.href);
            const root = document.querySelector('[data-tn-pad]').dataset.padEndpoint;
            const endpoint = new URL(root || url,location.href);
            endpoint.searchParams.set('action','transfer-preferences');
            const response = await fetch(endpoint,{credentials:'same-origin'});
            const state = await response.json();
            if (!response.ok || !state.csrf) throw new Error(state.error);
            const terms = Object.fromEntries(Object.entries(fields(false)).map(([key,value])=>[key,value.replace(/\s/g,' ')]));
            const list = [...(state.templates || []).filter(template=>template.type !== type || template.name !== title),{name:title,type,fields:terms}];
            const saved = await fetch(root || url,{
                method:'POST',credentials:'same-origin',
                body:new URLSearchParams({action:'transfer-templates',csrf:state.csrf,templates:JSON.stringify(list)})
            });
            const data = await saved.json();
            if (!saved.ok) throw new Error(data.error);
            localStorage.setItem(templateKey,JSON.stringify(data.templates || []));
            hydrate();
            feedback.textContent = 'Vorlage gespeichert.';
            name.value = '';
        } catch (error) {
            feedback.textContent = error.message || 'Vorlage konnte nicht gespeichert werden.';
        } finally {
            save.disabled = false;
        }
    });

    if (type !== 'contract') return;
    const groups = [
        ['Grundvertrag', /^contract_(matches|salary)$/],
        ['Prämien', /^contract_.*_bonus$/],
        ['Klauseln', /^contract_release_clause$/]
    ];
    const tabs = document.createElement('div');
    tabs.className = 'tn-pad-contract-tabs';
    tabs.setAttribute('aria-label','Vertragsfelder');
    const controls = [];
    for (const [label, pattern] of groups) {
        const rows = [...editor.querySelectorAll('.tn-field')].filter(row => pattern.test(row.querySelector('[name]')?.name || ''));
        if (!rows.length) continue;
        const tab = document.createElement('button');
        tab.type = 'button';
        tab.textContent = label;
        tabs.append(tab);
        controls.push({ tab, rows });
        tab.addEventListener('click',() => activateGroup(tab));
    }
    function activateGroup(active) {
        for (const {tab,rows} of controls) {
            const selected = tab === active;
            tab.setAttribute('aria-pressed',String(selected));
            rows.forEach(row=>row.hidden=!selected);
        }
    }
    if (controls.length > 1) {
        editor.prepend(tabs);
        activateGroup(controls[0].tab);
        editor.addEventListener('invalid', event => {
            const group = controls.find(({rows}) => rows.some(row=>row.contains(event.target)));
            if (group) activateGroup(group.tab);
        },true);
    }
})();
