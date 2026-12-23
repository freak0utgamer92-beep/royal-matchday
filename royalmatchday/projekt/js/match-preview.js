(() => {
    'use strict';
    const page = document.querySelector('[data-matchday]');
    if (!page) return;

    document.body.classList.add('rmd-matchday-active');
    const tabs = Array.from(page.querySelectorAll('[data-preview-tab]'));
    const panels = Array.from(page.querySelectorAll('[role="tabpanel"]'));
    const legacy = { 'mpv-match':'overview', 'mpv-form':'form', 'mpv-comparison':'comparison',
        'mpv-tactics':'tactics', 'mpv-h2h':'h2h', 'mpv-players':'players' };

    function showTab(name) {
        const active = tabs.find(tab => tab.dataset.previewTab === name) || tabs[0];
        tabs.forEach(tab => {
            tab.setAttribute('aria-selected', String(tab === active));
            tab.tabIndex = tab === active ? 0 : -1;
        });
        panels.forEach(panel => { panel.hidden = panel.id !== active.getAttribute('aria-controls'); });
    }

    function getTab() {
        const url = new URL(location.href);
        return url.searchParams.get('preview') || legacy[url.hash.slice(1)] || 'overview';
    }

    function navigate(name) {
        const url = new URL(location.href);
        url.hash = '';
        if (name === 'overview') url.searchParams.delete('preview');
        else url.searchParams.set('preview', name);
        if (url.href !== location.href) history.pushState(null, '', url.href);
        showTab(name);
    }

    if (history.pushState) {
        page.addEventListener('click', event => {
            const link = event.target.closest('[data-preview-tab], [data-preview-link]');
            if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            navigate(link.dataset.previewTab || link.dataset.previewLink);
        });
        window.addEventListener('popstate', () => showTab(getTab()));
    }
    tabs.forEach((tab, i) => tab.addEventListener('keydown', event => {
        const next = { ArrowRight:(i+1)%tabs.length, ArrowLeft:(i+tabs.length-1)%tabs.length, Home:0, End:tabs.length-1 }[event.key];
        if (next === undefined) return;
        event.preventDefault();
        navigate(tabs[next].dataset.previewTab);
        tabs[next].focus({preventScroll:true});
    }));
    showTab(getTab());

    const period = page.querySelector('[data-form-period]');
    const scope = page.querySelector('[data-form-scope]');
    const forms = Array.from(page.querySelectorAll('[data-form-view]'));
    const metric = page.querySelector('[data-form-metric]');
    const descriptions = {
        points: '3 = Sieg, 1 = Remis, 0 = Niederlage. Auch für die Formwertung von Freundschaftsspielen.',
        goals: 'Erzielte Tore pro Begegnung.',
        against: 'Gegentore pro Begegnung.',
        grade: 'Notenskala 1 bis 6. Ein Strich kennzeichnet Spiele ohne erfasste Noten.',
        total: 'Aufsummierte Formpunkte in den angezeigten Begegnungen.'
    };

    function filterForm() {
        const active = forms.find(form => form.dataset.formView === scope.value + '-' + period.value);
        forms.forEach(form => { form.hidden = form !== active; });
        if (!active) return;

        const field = metric.value;
        const series = Array.from(active.querySelectorAll('[data-chart]'), chart => {
            let total = 0;
            return Array.from(chart.children, bar => {
                total += Number(bar.dataset.points);
                const value = field === 'total' ? total : bar.dataset[field] === '' ? null : Number(bar.dataset[field]);
                return {bar, value};
            });
        }).flat();
        const scale = field === 'points' ? 3 : field === 'grade' ? 6 : Math.max(1,...series.map(point => point.value));
        const label = metric.selectedOptions[0].textContent;
        const formatter = new Intl.NumberFormat('de-DE',{maximumFractionDigits:2});
        active.querySelector('[data-chart-heading]').textContent = label;
        const caption = active.querySelector('[data-chart-caption]');
        if (caption) caption.textContent = 'Chronologisch von links, bis zu 40 Spiele. ' + descriptions[field];
        series.forEach(({bar,value}) => {
            const formatted = value === null ? '—' : formatter.format(value);
            bar.textContent = formatted;
            bar.title = bar.dataset.plotDate + ' · ' + label + ' ' + formatted;
            bar.style.setProperty('--level',value === null ? 0 : value/scale);
            bar.classList.toggle('rmd-md-no-value',value === null);
        });
    }
    [period, scope, metric].forEach(control => control.addEventListener('change', filterForm));
    filterForm();

    const archive = page.querySelector('[data-h2h]');
    if (archive) {
        const rows = Array.from(archive.querySelectorAll('[data-history-row]'));
        const filters = Array.from(archive.querySelectorAll('[data-history-filter]'));
        const previous = archive.querySelector('[data-history-prev]');
        const next = archive.querySelector('[data-history-next]');
        let offset = 0;
        function filterHistory() {
            const visible = rows.filter(row => filters.every(filter => !filter.value || row.dataset[filter.dataset.historyFilter] === filter.value));
            const shown = new Set(visible.slice(offset,offset+12));
            rows.forEach(row => {row.hidden = !shown.has(row);});
            previous.disabled = offset === 0;
            next.disabled = offset+12 >= visible.length;
            archive.querySelector('[data-history-empty]').hidden = visible.length > 0;
            archive.querySelector('[data-history-info]').textContent = visible.length ?
                (offset+1) + '–' + Math.min(offset+12,visible.length) + ' von ' + visible.length : '';
        }
        filters.forEach(filter => filter.addEventListener('change', () => {offset=0;filterHistory();}));
        previous.addEventListener('click', () => {offset-=12;filterHistory();});
        next.addEventListener('click', () => {offset+=12;filterHistory();});
        filterHistory();
    }

    const countdown = page.querySelector('[data-countdown]');
    const kickoff = Date.parse(page.dataset.kickoff);
    if (!countdown || !Number.isFinite(kickoff)) return;
    let lastCheck = 0;
    async function tick() {
        const remaining = Math.max(0,Math.floor((kickoff-Date.now())/1000));
        const values = [Math.floor(remaining/86400),Math.floor(remaining/3600)%24,Math.floor(remaining/60)%60,remaining%60];
        countdown.textContent = remaining ? 'Anpfiff in ' + values.map((value,i) => value+' '+['Tage','Std.','Min.','Sek.'][i]).join(' · ')
            : 'Anstoß in Kürze';
        if (remaining || document.hidden || Date.now()-lastCheck<10000 || !window.fetch) return;
        lastCheck = Date.now();
        try {
            const response = await fetch(location.href,{credentials:'same-origin',cache:'no-store',headers:{'X-Live-Match-Poll':'1'}});
            if (!response.ok) return;
            const source = new DOMParser().parseFromString(await response.text(),'text/html');
            if (!source.querySelector('[data-matchday]') && source.querySelector('.mc-page,[data-live-match2]')) location.reload();
        } catch {
            // The current preview remains available during a temporary request failure.
        }
    }
    tick();
    window.setInterval(tick,1000);
})();

