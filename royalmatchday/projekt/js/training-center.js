(() => {
    'use strict';
    const initial = document.querySelector('.tc-root');
    if (!initial) return;
    const number = new Intl.NumberFormat('de-DE', {maximumFractionDigits: 1});
    const date = new Intl.DateTimeFormat('de-DE', {day:'2-digit', month:'2-digit', year:'numeric', timeZone:initial.dataset.timezone || 'Europe/Berlin'});
    const risk = ['Niedrig', 'Normal', 'Erhöht', 'Hoch', 'Kritisch'];
    const percent = value => value == null ? '–' : number.format(value) + ' %';
    const node = (tag, text) => {
        const el = document.createElement(tag);
        el.textContent = text;
        return el;
    };
    function loadPicture(img) {
        const update = () => img.classList.toggle('tc-image-loaded', img.complete && img.naturalWidth > 0);
        img.addEventListener('load', update);
        img.addEventListener('error', update);
        update();
    }
    function portrait(holder, url) {
        holder.querySelector('img')?.remove();
        if (!url) return;
        const image = document.createElement('img');
        image.alt = '';
        image.src = url;
        holder.append(image);
        loadPicture(image);
    }

    function bindSlotEditor(root) {
        const editor = root.querySelector('[data-training-editor]');
        if (!editor) return;
        const form = editor.querySelector('form');
        const fields = form.elements;
        const cards = Array.from(editor.querySelectorAll('[data-training-kind]'));
        const categories = Array.from(editor.querySelectorAll('[data-training-category]'));
        const config = editor.querySelector('[data-slot-config]');
        const submit = editor.querySelector('[data-slot-save]');
        const preview = editor.querySelector('[data-training-preview]');
        let allowed = {};
        let baseAllowed = {};
        let targets = [];
        const targetField = editor.querySelector('[data-slot-match]');
        const fixture = editor.querySelector('[data-slot-fixture]');
        let selected;
        let category;
        function showCategory(key) {
            category = key;
            for (const card of cards) card.hidden = !allowed[card.dataset.trainingKind] || card.dataset.category !== key;
            for (const button of categories) {
                button.hidden = !cards.some(card => Boolean(allowed[card.dataset.trainingKind]) && card.dataset.category === button.dataset.trainingCategory);
                button.setAttribute('aria-pressed', String(button.dataset.trainingCategory === key));
            }
        }
        function updatePreview() {
            const data = selected.dataset;
            const load = Number(data.load) * Number(fields.intensity.value);
            const summary = [
                'Frische ' + (Number(data.freshness) < 0 ? 'tendenziell sinkend' : Number(data.freshness) > 0 ? 'voraussichtlich steigend' : 'ohne direkten Effekt'),
                Number(data.fitness) && Number(fields.slot.value) === 1 && Number(fields.intensity.value) >= 2 ? 'Konditionsreiz für ausreichend frische Spieler' : null,
                data.effect === 'prep' ? 'Wirkung für das zugeordnete Spiel' : data.effect === 'tactical' ? 'Arbeit an der taktischen Vertrautheit' : null,
                (load >= 12 ? 'Hohe' : load >= 5 ? 'Mittlere' : load ? 'Geringe' : 'Keine') + ' Belastung',
                load >= 6 ? 'Zusätzliche Belastung bei geringer Frische beachten' : null
            ];
            preview.textContent = summary.filter(Boolean).join(' · ');
        }
        function choose(card, level) {
            selected = card;
            config.hidden = !card;
            submit.disabled = !card;
            fields.kind.value = card?.dataset.trainingKind || '';
            for (const item of cards) item.setAttribute('aria-pressed', String(item === card));
            fixture.hidden = !card || card.dataset.effect !== 'prep' || !fixture.textContent;
            if (!card) return;
            editor.querySelector('[data-selection-name]').textContent = card.querySelector('strong').textContent.trim();
            const max = allowed[fields.kind.value];
            for (const option of fields.intensity.options) option.disabled = Number(option.value) > max;
            fields.intensity.value = String(Math.min(max, Number(level || fields.intensity.value || 1)));
            updatePreview();
        }
        targetField.addEventListener('change', () => {
            fields.match_id.value = targetField.value;
            fixture.textContent = 'Zielspiel · '+targetField.selectedOptions[0].textContent;
            const target = targets.find(item => String(item.id) === targetField.value);
            if (!target) return;
            allowed = {...baseAllowed};
            for (const card of cards) if (card.dataset.effect === 'prep') delete allowed[card.dataset.trainingKind];
            Object.assign(allowed,target.limits);
            showCategory(category);
            if (selected?.dataset.effect === 'prep') choose(allowed[selected.dataset.trainingKind] ? selected : null);
        });
        for (const button of categories) button.addEventListener('click', () => {
            showCategory(button.dataset.trainingCategory);
            if (selected?.dataset.category !== category) choose(null);
        });
        for (const card of cards) card.addEventListener('click', () => choose(card));
        const prepSlots = root.querySelector('#tc-prep-slots');
        const prepCards = Array.from(root.querySelectorAll('[data-prep-kind]'));
        let preparationKind;
        for (const prepCard of prepCards) prepCard.addEventListener('click', () => {
            preparationKind = prepCard.dataset.prepKind;
            for (const card of prepCards) card.setAttribute('aria-pressed', String(card === prepCard));
            for (const button of prepSlots.querySelectorAll('.tc-slot')) {
                button.hidden = !JSON.parse(button.dataset.allowed)[preparationKind]
                    || (button.dataset.existing === '1' && button.dataset.kind !== preparationKind);
            }
            const caption = prepSlots.querySelector('[data-prep-caption]');
            caption.textContent = prepCard.closest('article').querySelector('h3').textContent.trim() + ' · Termin auswählen';
            prepSlots.hidden = false;
            caption.focus();
        });
        for (const button of root.querySelectorAll('.tc-slot')) button.addEventListener('click', () => {
            form.reset();
            const slot = button.dataset;
            allowed = baseAllowed = JSON.parse(slot.allowed);
            targets = JSON.parse(slot.targets || '[]');
            targetField.replaceChildren();
            for (const target of targets) {
                const option = node('option',target.label);
                option.value = String(target.id);
                targetField.append(option);
            }
            editor.querySelector('[data-slot-target]').hidden = targets.length<2;
            if (targets.some(target => String(target.id) === slot.matchId)) targetField.value = slot.matchId;
            if (slot.prepOnly === '1') {
                for (const card of cards) if (card.dataset.effect !== 'prep') delete allowed[card.dataset.trainingKind];
            }
            fields.slot.value = slot.slot;
            fields.training_date.value = slot.date;
            fields.match_id.value = targetField.value || slot.matchId;
            const targetLabel = targetField.selectedOptions[0]?.textContent || slot.prepFixture;
            fixture.textContent = targetLabel ? 'Zielspiel · '+targetLabel : '';
            fields.locked.checked = slot.locked === '1';
            editor.querySelector('#tc-slot-title').textContent = slot.existing === '1' ? 'Trainingseinheit bearbeiten' : 'Trainingseinheit planen';
            editor.querySelector('[data-slot-caption]').textContent = slot.caption;
            editor.querySelector('[data-slot-remove]').hidden = slot.existing !== '1';
            editor.querySelector('[data-save-error]').hidden = true;
            const wanted = slot.prepOnly === '1' ? preparationKind : slot.kind;
            const active = cards.find(card => card.dataset.trainingKind === wanted && allowed[wanted]);
            showCategory(active?.dataset.category || cards.find(card => allowed[card.dataset.trainingKind])?.dataset.category);
            choose(active, slot.level);
            editor.showModal();
        });
        fields.intensity.addEventListener('change', updatePreview);
    }

    function bindIndividualEditor(root) {
        const editor = root.querySelector('[data-individual-editor]');
        if (!editor) return;
        const profiles = JSON.parse(root.querySelector('[data-training-profiles]').textContent);
        const form = editor.querySelector('form');
        const fields = form.elements;
        const attribute = editor.querySelector('[data-individual-forecast]');
        const meta = editor.querySelector('[data-individual-meta]');
        const stats = editor.querySelector('[data-individual-stats]');
        const current = editor.querySelector('[data-individual-current]');
        const progress = editor.querySelector('[data-individual-progress]');
        const workload = editor.querySelector('[data-individual-workload]');
        const history = editor.querySelector('[data-individual-history]');
        const formats = {active:'Aktiv', completed:'Abgeschlossen', cancelled:'Beendet'};
        const goals = Object.fromEntries(Array.from(fields.training_type.options, option => [option.value,option.textContent]));
        const matches = JSON.parse(root.querySelector('[data-training-matches]').textContent);
        const development = editor.querySelector('[data-person-development]');
        const physical = editor.querySelector('[data-person-physical]');
        const mode = editor.querySelector('[data-person-mode-select]');
        const operation = form.querySelector('input[name=training_op]');
        const submit = editor.querySelector('[data-individual-submit]');
        const cancel = editor.querySelector('[data-individual-cancel]');
        const bookPanel = editor.querySelector('[data-person-bookings]');
        const kinds = {recovery:'Leichte Regeneration', leave:'Vollständige Regenerationsfreistellung', fitness:'Kondition'};
        let player;
        function forecast() {
            if (!player) return;
            const goal = player.goals[fields.training_type.value];
            if (!goal) {
                attribute.textContent = 'Für diesen Spieler ist in dieser Kategorie kein Trainingsziel verfügbar.';
                return;
            }
            const freshnessLoss = {light:1,normal:1,hard:2}[fields.intensity.value];
            const days = player.individual ? player.individual.days_total-player.individual.days_processed : fields.duration.value;
            attribute.textContent = goal.label + ' · ' + days + ' Einheiten verbleiben. Eine absolvierte Einheit kostet '
                + freshnessLoss + ' Punkt(e) Frische und erhöht die Belastung. Der Schwerpunkt kann im Spiel bis 48 Stunden nach der Einheit wirken.';
        }
        function updatePhysical(resetConfirmation = false) {
            if (!physical || physical.hidden || !player) return;
            const kind = fields.fitness_kind.value;
            const start = fields.start_date.value;
            const days = Number(fields.fitness_days.value);
            const warning = editor.querySelector('[data-physical-warning]');
            const conflict = editor.querySelector('[data-person-conflict]');
            const checked = editor.querySelector('[data-confirm-fitness]');
            if (resetConfirmation) checked.checked = false;
            const valid = Boolean(start && fields.start_date.validity.valid && Number.isInteger(days) && days >= 1 && days <= 14);
            const until = valid ? new Date(start + 'T12:00:00Z') : null;
            if (until) until.setUTCDate(until.getUTCDate() + days);
            const end = until?.toISOString().slice(0,10);
            const affected = valid ? matches.filter(match => match.date >= start && match.date < end) : [];
            const confirm = affected.length > 0 && kind === 'leave';
            const nominated = confirm && affected.some(match => match.nominations?.includes(Number(player.id)));
            fields.confirm_matches.value = confirm && checked.checked ? affected.map(match => Number(match.id)).sort((a,b) => a-b).join(',') : '';
            warning.hidden = affected.length === 0;
            editor.querySelector('[data-overlap-confirm]').hidden = !confirm || nominated;
            editor.querySelector('[data-overlap-title]').textContent = confirm
                ? 'Für diese Begegnungen steht der Spieler während der Regenerationsfreistellung nicht zur Verfügung.'
                : 'Für diese Begegnungen bleibt der Spieler grundsätzlich einsetzbar. Die persönliche Einheit pausiert am Spieltag.';
            const list = editor.querySelector('[data-overlap-matches]');
            list.replaceChildren();
            for (const match of affected) {
                const row = document.createElement('li');
                const home = document.createElement('span');
                const away = document.createElement('span');
                home.className = away.className = 'tc-image tc-image-club';
                portrait(home,match.home_logo);
                portrait(away,match.away_logo);
                row.append(home,away,node('span',match.time + ' Uhr · ' + match.home_name + ' – ' + match.away_name + ' · ' + match.competition
                    + (match.nominations?.includes(Number(player.id)) ? ' · Spieler nominiert' : '')));
                list.append(row);
            }
            const expected = kind === 'fitness'
                ? 'Bis zu +1 Kondition und −2 Frische pro wirksamer Einheit. Erfordert ausreichende Frische und gesundheitliche Verfügbarkeit. Bei 98 % Kondition oder mehr pausiert die Einheit.'
                : 'Bis zu +2 Frische pro wirksamem Tag. Laufende Verletzungen werden regulär behandelt.';
            const availability = kind === 'leave' ? ' Während des gesamten Zeitraums vom Mannschaftstraining und von Spielen freigestellt.'
                : ' Intensive Mannschaftseinheiten werden ausgesetzt. Die Maßnahme erzeugt keine zusätzliche Spielsperre.';
            const lastDay = until && new Date(until.getTime()-86400000);
            editor.querySelector('[data-physical-forecast]').textContent = (lastDay ? 'Bis einschließlich '+date.format(lastDay)+'. ' : '') + expected + availability;
            const kickoffRange = valid ? [new Date(start+'T00:00:00').getTime()/1000,new Date(end+'T00:00:00').getTime()/1000] : [];
            let reason = '';
            if (nominated) reason = 'Der Spieler steht bereits in einer Aufstellung. Entferne ihn zuerst aus Startelf, Bank und geplanten Wechseln.';
            else if (valid && player.bookings.some(period => period.start_at < kickoffRange[1] && period.end_at > kickoffRange[0])) reason = 'Für diesen Zeitraum wurde bereits eine persönliche Maßnahme geplant.';
            else if (valid && player.individual && player.individual.date_start < kickoffRange[1] && player.individual.date_end > kickoffRange[0]) reason = 'Das geplante oder aktive Einzeltraining überschneidet sich mit dieser Maßnahme. Beende es oder wähle einen anderen Zeitraum.';
            else if (kind === 'fitness' && (player.injured || player.freshness < 65)) reason = 'Konditionstraining erfordert einen unverletzten Spieler mit mindestens 65 % Frische.';
            conflict.textContent = reason;
            conflict.hidden = !reason;
            submit.disabled = !valid || Boolean(reason) || (confirm && !checked.checked);
        }
        function showMode(value) {
            const isPhysical = value === 'physical' && Boolean(physical && player);
            development.hidden = development.disabled = isPhysical;
            if (physical) physical.hidden = physical.disabled = !isPhysical;
            editor.querySelector('[data-person-forecast-card]').hidden = isPhysical;
            editor.querySelector('[data-individual-record]').hidden = isPhysical || !player;
            if (physical) editor.querySelector('[data-physical-history]').hidden = !isPhysical || !player?.physicalHistory.length;
            const training = player?.individual;
            operation.value = isPhysical ? 'personal_fitness' : training ? 'individual_intensity' : 'individual_start';
            submit.textContent = isPhysical ? 'Maßnahme speichern' : training ? 'Intensität speichern' : 'Einzeltraining planen';
            submit.disabled = !isPhysical && !fields.training_type.value;
            cancel.hidden = isPhysical || !training;
            if (isPhysical) updatePhysical(true);
            else forecast();
        }
        function open(ids, requestedMode = 'development') {
            form.reset();
            player = ids.length === 1 ? profiles[ids[0]] : null;
            const training = player?.individual;
            fields.player_ids.value = ids.join(',');
            fields.training_id.value = training?.id || '';
            fields.player_id.value = player?.id || '';
            const goalSelect = fields.training_type;
            for (const option of goalSelect.options) {
                option.disabled = ids.some(id => !profiles[id]?.goals[option.value]);
                option.hidden = option.disabled;
            }
            for (const group of goalSelect.querySelectorAll('optgroup')) group.hidden = !Array.from(group.children).some(option => !option.disabled);
            goalSelect.value = Array.from(goalSelect.options).find(option => !option.disabled)?.value || '';
            goalSelect.disabled = Boolean(training);
            fields.duration.disabled = Boolean(training);
            fields.development_start.disabled = Boolean(training);
            if (training) {
                fields.training_type.value = training.training_type;
                fields.intensity.value = training.intensity;
                fields.duration.value = training.days_total;
            }
            mode.value = requestedMode;
            editor.querySelector('[data-person-modes]').hidden = !(player && physical);
            if (physical) {
                editor.querySelector('[data-confirm-fitness]').checked = false;
                const list = editor.querySelector('[data-person-booking-list]');
                list.replaceChildren();
                bookPanel.hidden = !player?.bookings.length;
                const historyList = editor.querySelector('[data-physical-history-list]');
                historyList.replaceChildren();
                for (const entry of player?.physicalHistory || []) {
                    const effect = entry.reason ? 'Pausiert ('+entry.reason+')'
                        : 'Frische '+number.format(entry.freshness_delta)+' · Kondition '+number.format(entry.fitness_delta);
                    historyList.append(node('li',date.format(new Date(entry.training_date+'T12:00:00Z'))+' · '+kinds[entry.kind]+' · '+effect));
                }
                for (const period of player?.bookings || []) {
                    const row = document.createElement('div');
                    row.className = 'tc-inline';
                    const button = node('button','Maßnahme beenden');
                    button.type = 'submit';
                    button.name = 'training_op';
                    button.value = 'personal_cancel';
                    button.formNoValidate = true;
                    button.addEventListener('click', () => { fields.fitness_id.value = period.id; });
                    row.append(node('span',kinds[period.kind] + ' · ' + period.start_label + ' – ' + period.end_label),button);
                    list.append(row);
                }
            }
            editor.querySelector('[data-save-error]').hidden = true;
            editor.querySelector('[data-individual-name]').textContent = player?.name || ids.length + ' ausgewählte Spieler';
            meta.textContent = player ? [player.position, player.age && player.age+' Jahre', player.nation, player.club, player.squad].filter(Boolean).join(' · ')
                : 'Trainingsziel, Intensität und Dauer für die Auswahl festlegen.';
            portrait(editor.querySelector('.tc-image-player'), player?.picture);
            portrait(editor.querySelector('.tc-image-club'), player?.logo);
            stats.hidden = !player;
            stats.replaceChildren();
            editor.querySelector('[data-individual-detail]').hidden = !player;
            editor.querySelector('[data-individual-record]').hidden = !player;
            progress.hidden = !training;
            if (training) {
                progress.max = Number(training.days_total);
                progress.value = Number(training.days_processed);
                current.textContent = 'Aktiv seit ' + date.format(Number(training.date_start)*1000) + ' · '
                    + training.days_processed + ' von ' + training.days_total + ' Trainingstagen';
            } else current.textContent = '';
            const hard = fields.intensity.querySelector('option[value=hard]');
            const restricted = ids.some(id => Number(profiles[id]?.risk) >= 2);
            if (hard) hard.disabled = restricted;
            if (!player) {
                current.textContent = restricted ? 'Die Auswahl enthält belastete Spieler. Intensives Training ist deshalb gesperrt.' : '';
            } else {
                const restrictions = player.suspensions;
                const availability = [player.injured ? 'Verletzt · '+player.injured+' Spiel(e)' : null,
                    Number(restrictions.gesperrt)>0 ? 'Sperre · '+restrictions.gesperrt+' Spiel(e)' : null,
                    Number(restrictions.gesperrt_cups)>0 ? 'Pokalsperre · '+restrictions.gesperrt_cups+' Spiel(e)' : null, player.personal?.kind === 'leave'
                    ? 'Freigestellt bis ' + date.format((Number(player.personal.end_at)-1)*1000) : null].filter(Boolean);
                const labels = [['Frische',percent(player.freshness)],['Kondition',percent(player.fitness)],['Belastung',risk[player.risk]],
                    ['Verfügbarkeit',availability.join(' · ') || 'Keine trainingsbedingte Einschränkung']];
                for (const [label,value] of labels) {
                    const item = document.createElement('div');
                    item.append(node('strong',value),node('span',label));
                    stats.append(item);
                }
                workload.textContent = 'Letzte sieben Tage · ' + player.minutes + ' Einsatzminuten · '
                    + (Number(player.load)-Number(player.individual_load)) + ' Punkte Mannschaftstraining · ' + player.individual_load
                    + ' Punkte Einzeltraining. ' + (player.injured || player.risk >= 2 || player.freshness < 55 ? 'Regeneration empfohlen.' : 'Reguläres Training möglich.')
                    + (player.squad !== 'Jugend' ? ' Zufriedenheit: ' + percent(player.w_zufriedenheit) + '.' : '');
                history.replaceChildren();
                if (player.history.length) {
                    const list = document.createElement('ul');
                    for (const entry of player.history) {
                        const delta=entry.change_points == null || Number(entry.change_points) === 0 ? '' : ' · '+(entry.change_points>0?'+':'')+number.format(entry.change_points)+' Punkte';
                        list.append(node('li',date.format(Number(entry.date_start)*1000)+' · '+(goals[entry.training_type]||entry.training_type)
                            +' · '+(formats[entry.status]||entry.status)+' · '+entry.days_processed+' Tage'+delta));
                    }
                    history.append(list);
                } else history.append(node('p','Für diesen Spieler gibt es noch keine Trainingshistorie.'));
            }
            showMode(requestedMode);
            editor.showModal();
        }
        mode.addEventListener('change', () => showMode(mode.value));
        if (physical) {
            for (const name of ['fitness_kind','start_date','fitness_days']) fields[name].addEventListener('input',() => updatePhysical(true));
            editor.querySelector('[data-confirm-fitness]').addEventListener('change',() => updatePhysical());
        }
        for (const button of root.querySelectorAll('[data-individual-edit]')) {
            button.addEventListener('click', () => open([button.dataset.individualEdit],button.dataset.personMode));
        }
        const choices = Array.from(root.querySelectorAll('[data-individual-select]'));
        const group = root.querySelector('[data-individual-group]');
        const selected = () => choices.filter(choice => choice.checked).map(choice => choice.value);
        if (group) {
            for (const choice of choices) choice.addEventListener('change', () => { group.disabled = !selected().length; });
            group.addEventListener('click', () => open(selected()));
        }
        fields.training_type.addEventListener('change', forecast);
        fields.duration.addEventListener('input', forecast);
        fields.intensity.addEventListener('change', forecast);
    }

    function bind(root) {
        for (const img of root.querySelectorAll('.tc-image img')) loadPicture(img);
        bindSlotEditor(root);
        bindIndividualEditor(root);
        for (const button of root.querySelectorAll('[data-close-dialog]')) button.addEventListener('click', () => button.closest('dialog').close());
        const filters = Array.from(root.querySelectorAll('[data-player-filter]'));
        const rows = Array.from(root.querySelectorAll('[data-player-row]'));
        const filterRows = () => {
            for (const row of rows) row.hidden = filters.some(item => item.value && row.dataset[item.dataset.playerFilter] !== item.value);
        };
        for (const filter of filters) filter.addEventListener('change', filterRows);

        for (const form of root.querySelectorAll('[data-training-save]')) form.addEventListener('submit', async event => {
            event.preventDefault();
            const submit = event.submitter;
            if (!submit || submit.disabled || form.dataset.saving) return;
            form.dataset.saving='1';
            form.setAttribute('aria-busy','true');
            const payload = new FormData(form, submit);
            const message = form.querySelector('[data-save-error]');
            submit.disabled = true;
            message.hidden = true;
            const slot = payload.get('slot'), day = payload.get('training_date');
            const individual = form.closest('[data-individual-editor]');
            try {
                const response = await fetch(form.getAttribute('action') || location.href, {method:'POST', body:payload, credentials:'same-origin'});
                const body=await response.text();
                const document = new DOMParser().parseFromString(body,'text/html');
                const replacement=document.querySelector('.tc-root');
                const error=document.querySelector('.tc-notices .alert-error, .tc-notices .alert-danger');
                if (!response.ok || !replacement || error) {
                    throw new Error(error?.textContent.trim() || 'Die Änderung konnte nicht gespeichert werden. Bitte prüfe den gewählten Termin oder lade die Seite neu.');
                }
                form.closest('dialog')?.close();
                root.replaceWith(replacement);
                bind(replacement);
                for (const filter of filters) {
                    const newFilter = replacement.querySelector('[data-player-filter="'+filter.dataset.playerFilter+'"]');
                    if (newFilter) {
                        newFilter.value = filter.value;
                        newFilter.dispatchEvent(new Event('change'));
                    }
                }
                const target = Array.from(replacement.querySelectorAll(individual ? '[data-individual-edit]' : '.tc-slot, [data-prep-kind]'))
                    .find(button => individual ? button.dataset.individualEdit === payload.get('player_ids') : (!button.closest('[hidden]') && ((button.dataset.slot === slot && button.dataset.date === day) || button.dataset.prepKind === payload.get('kind'))));
                (target || replacement.querySelector('.tc-tabs a[aria-current]'))?.focus({preventScroll:true});
            } catch (error) {
                message.textContent = error.message;
                message.hidden = false;
            } finally {
                delete form.dataset.saving;
                form.removeAttribute('aria-busy');
                submit.disabled = false;
            }
        });

        bindTrend(root);
    }

    function bindTrend(root) {
        const trend = root.querySelector('[data-training-trend]');
        if (!trend) return;
        const data = JSON.parse(trend.textContent);
        const canvas = trend.parentElement.querySelector('canvas');
        const table = trend.parentElement.querySelector('[data-trend-values]');
        const format = new Intl.NumberFormat('de-DE', {maximumFractionDigits: 1});
        for (const week of data) {
            const row = table.insertRow();
            for (const value of ['KW ' + String(week.week).slice(-2), week.freshness, week.fitness]) {
                row.insertCell().textContent = value === null ? '–' : isNaN(Number(value)) ? value : format.format(Number(value)) + ' %';
            }
        }
        function draw() {
            const ctx = canvas.getContext('2d');
            const width = canvas.clientWidth;
            const height = canvas.clientHeight;
            if (!width || !height) return;
            const scale = window.devicePixelRatio || 1;
            canvas.width = width * scale;
            canvas.height = height * scale;
            ctx.scale(scale, scale);
            const left = 46, right = width - 23, top = 14, bottom = height - 27;
            const minValue = Math.min(75, ...data.flatMap(week => [week.freshness, week.fitness]).filter(value => value !== null).map(Number));
            const minimum = Math.floor(minValue / 5) * 5;
            const y = value => top + (100 - value) * (bottom - top) / (100 - minimum);
            const x = i => data.length === 1 ? (left + right) / 2 : left + (right - left) * i / (data.length - 1);
            ctx.font = '12px Inter, sans-serif';
            ctx.fillStyle = '#283e61';
            ctx.strokeStyle = '#ceddef';
            for (let i = 0; i <= 5; i++) {
                const value = 100 - i * (100 - minimum) / 5;
                ctx.beginPath();
                ctx.moveTo(left, y(value));
                ctx.lineTo(right, y(value));
                ctx.stroke();
                ctx.fillText(Math.round(value) + ' %', 1, y(value) + 4);
            }
            ctx.textAlign = 'center';
            data.forEach((week, i) => ctx.fillText('KW ' + String(week.week).slice(-2), x(i), height - 7));
            for (const [key, color] of [['freshness', '#159a59'], ['fitness', '#2869d8']]) {
                ctx.strokeStyle = color;
                ctx.fillStyle = color;
                ctx.lineWidth = 2.5;
                ctx.beginPath();
                let continuation = false;
                data.forEach((week, i) => {
                    if (week[key] === null) { continuation = false; return; }
                    if (continuation) ctx.lineTo(x(i), y(Number(week[key])));
                    else ctx.moveTo(x(i), y(Number(week[key])));
                    continuation = true;
                });
                ctx.stroke();
                data.forEach((week, i) => {
                    if (week[key] === null) return;
                    ctx.beginPath();
                    ctx.arc(x(i), y(Number(week[key])), 4, 0, Math.PI * 2);
                    ctx.fill();
                });
            }
        }
        if (typeof ResizeObserver === 'function') new ResizeObserver(draw).observe(canvas);
        draw();
    }
    bind(initial);
})();

