(() => {
    for (const form of document.querySelectorAll('[data-schedule-form]')) {
        const common = form.querySelector('[data-schedule-date]');
        const controls = Array.from(form.querySelectorAll('[data-schedule-field]'));
        if (!common || !controls.length) continue;
        const provenance = document.createElement('input');
        provenance.type = 'hidden';
        provenance.name = 'scheduler_inherited';
        form.append(provenance);
        const states = new Map(controls.map(input => [input, {
            inherited: new Set(input.dataset.parts.split(',').filter(Boolean)),
            date: input.dataset.effectiveDate,
            time: input.dataset.effectiveTime,
        }]));
        function parts(input) {
            switch (input.dataset.scheduleField) {
                case 'date': return ['date'];
                case 'time': return ['time'];
                default: return ['date', 'time'];
            }
        }
        function read(input) {
            switch (input.dataset.scheduleField) {
                case 'date': return {date: input.value};
                case 'time': return {time: input.value};
                default: {
                    const [date = '', time = ''] = input.value.split('T');
                    return {date, time};
                }
            }
        }
        function active(input) {
            const toggle = input.closest('tr')?.querySelector('[data-schedule-active]');
            return !toggle || toggle.checked;
        }
        function sync() {
            provenance.value = JSON.stringify(Object.fromEntries(controls.map(input =>
                [input.name, Array.from(states.get(input).inherited)])));
        }
        let filling = false;
        function update(input, fill) {
            const state = states.get(input);
            if (fill) {
                if (state.inherited.has('date')) state.date = common.value;
                if (state.inherited.has('time')) state.time = input.dataset.standardTime;
                const old = input.value;
                const mode = input.dataset.scheduleField;
                input.value = mode === 'date' ? state.date : mode === 'time' ? state.time
                    : state.date && state.time ? state.date + 'T' + state.time : '';
                if (input.value !== old) {
                    filling = true;
                    input.dispatchEvent(new Event('input',{bubbles:true}));
                    filling = false;
                }
            }
            const label = input.nextElementSibling;
            if (parts(input).includes('time') && !input.dataset.standardTime) {
                label.textContent = state.time ? 'Individuell · Standard fehlt' : 'Standard fehlt · Uhrzeit eintragen';
            } else if (state.inherited.size === parts(input).length) {
                label.textContent = input.dataset.scheduleField === 'date' ? 'Gemeinsamer Saisonstart' : 'Standard';
            } else {
                label.textContent = state.inherited.size ? 'Teilweise individuell' : 'Individuell';
            }
        }
        function load(reset = false) {
            for (const input of controls) {
                if (!active(input)) continue;
                if (reset) states.get(input).inherited = new Set(parts(input));
                update(input,true);
            }
            sync();
        }
        function track(input) {
            const state = states.get(input);
            for (const [part,value] of Object.entries(read(input))) {
                if (value === state[part]) continue;
                state[part] = value;
                if (value) state.inherited.delete(part);
                else state.inherited.add(part);
            }
            update(input,false);
            sync();
            provenance.dispatchEvent(new Event('input',{bubbles:true}));
        }
        for (const input of controls) {
            input.addEventListener('change',() => track(input));
            input.addEventListener('input',() => { if (!filling && input.value) track(input); });
        }
        common.addEventListener('change',() => {
            load();
            provenance.dispatchEvent(new Event('input',{bubbles:true}));
        });
        form.addEventListener('change',event => {
            if (event.target.matches('[data-schedule-active]')) load();
        });
        form.querySelector('[data-schedule-apply]')?.addEventListener('click',() => load());
        form.querySelector('[data-schedule-reset]')?.addEventListener('click',() => {
            load(true);
            provenance.dispatchEvent(new Event('input',{bubbles:true}));
        });
        form.addEventListener('submit',sync);
        form.addEventListener('rmd-schedule-restore',event => {
            for (const input of controls) {
                const restored = event.detail[input.name] ?? [];
                const state = states.get(input);
                Object.assign(state,read(input));
                state.inherited = new Set(restored.length || input.value ? restored : parts(input));
            }
            load();
        });
        load();
    }
})();
