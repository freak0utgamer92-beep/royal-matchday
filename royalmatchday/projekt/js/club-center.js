(() => {
    const center = document.querySelector('[data-club-center]');
    if (!center) return;

    const legacy = new Map([
        ['general', 'general'], ['statistic', 'statistic'], ['results', 'results'],
        ['players', 'players'], ['playerslist', 'players'], ['resultslist', 'results'],
        ['reserveplayers', 'reserveplayers'], ['reserveplayerslist', 'reserveplayers'],
        ['youthplayers', 'youthplayers'], ['youthplayerslist', 'youthplayers'],
        ['victories', 'victories'], ['chronicle', 'chronicle'], ['clubnews', 'clubnews'],
        ['clubnewslist', 'clubnews'], ['club-stadium', 'stadium'],
    ]);
    const followLegacyLink = () => {
        const tab = legacy.get(location.hash.slice(1));
        if (!tab || tab === center.dataset.tab) return;
        const url = new URL(location.href);
        url.hash = '';
        url.searchParams.set('clubtab', tab);
        location.replace(url);
    };
    followLegacyLink();
    window.addEventListener('hashchange', followLegacyLink);

    const nav = center.querySelector('.rcc-nav');
    const activeTab = nav.querySelector('.is-active');
    if (activeTab && nav.scrollWidth > nav.clientWidth) {
        nav.scrollLeft += activeTab.getBoundingClientRect().left - nav.getBoundingClientRect().left;
    }
    const managerTable = center.querySelector('[data-manager-table]');
    if (managerTable) {
        const headers = [...managerTable.tHead.querySelectorAll('[data-manager-sort]')];
        const rows = [...managerTable.tBodies[0].rows];
        const navigation = center.querySelector('[data-manager-pagination]');
        let page = 0;
        const last = Math.ceil(rows.length / 12) - 1;
        const paginate = () => {
            if (!navigation) return;
            rows.forEach((row,index) => { row.hidden = Math.floor(index / 12) !== page; });
            navigation.querySelector('span').textContent = 'Seite ' + (page + 1) + ' von ' + (last + 1);
            navigation.querySelector('[data-step="-1"]').disabled = page === 0;
            navigation.querySelector('[data-step="1"]').disabled = page === last;
        };
        navigation?.addEventListener('click', event => {
            const step = event.target.closest('[data-step]');
            if (!step || step.disabled) return;
            page += Number(step.dataset.step);
            paginate();
        });
        paginate();
        for (const button of headers) button.addEventListener('click', () => {
            const header = button.closest('th');
            const descending = header.getAttribute('aria-sort') === 'ascending';
            for (const other of headers) other.closest('th').removeAttribute('aria-sort');
            header.setAttribute('aria-sort', descending ? 'descending' : 'ascending');
            const index = Number(button.dataset.managerSort);
            rows.sort((a,b) => {
                const first = a.cells[index].dataset.value;
                const second = b.cells[index].dataset.value;
                if (first === '' || second === '') return Number(first === '') - Number(second === '');
                const delta = index === 0 ? first.localeCompare(second,'de') : Number(first)-Number(second);
                return descending ? -delta : delta;
            });
            managerTable.tBodies[0].append(...rows);
            page = 0;
            paginate();
        });
    }

    const museum = center.querySelector('[data-museum-content]');
    if (museum) {
        let pending;
        const isMuseum = url => url.origin === location.origin && url.searchParams.get('page') === 'team'
            && url.searchParams.get('id') === new URL(location.href).searchParams.get('id')
            && url.searchParams.get('clubtab') === 'museum';
        async function loadMuseum(url, push) {
            pending?.abort();
            const request = new AbortController();
            pending = request;
            museum.setAttribute('aria-busy', 'true');
            try {
                const response = await fetch(url, {signal: request.signal});
                const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                const content = page.querySelector('[data-museum-content]');
                if (!response.ok || !content) throw new Error('Museum');
                museum.replaceChildren(...content.childNodes);
                if (push) history.pushState(null, '', url);
                const anchor = url.hash && document.getElementById(url.hash.slice(1));
                if (anchor) {
                    anchor.setAttribute('tabindex','-1');
                    anchor.focus({preventScroll:true});
                    anchor.scrollIntoView();
                }
            } catch (error) {
                if (error.name !== 'AbortError') location.assign(url);
            } finally {
                if (pending === request) museum.removeAttribute('aria-busy');
            }
        }
        museum.addEventListener('click', event => {
            const link = event.target.closest('a[href]');
            if (!link || link.getAttribute('href').startsWith('#') || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            const url = new URL(link.href);
            if (!isMuseum(url)) return;
            event.preventDefault();
            loadMuseum(url, true);
        });
        addEventListener('popstate', () => {
            const url = new URL(location.href);
            if (isMuseum(url)) loadMuseum(url, false);
        });
    }

    const roster = center.querySelector('[data-roster]');
    const body = roster?.querySelector('tbody');
    if (!body) return;

    const rows = [...body.rows];
    const search = roster.querySelector('[data-player-search]');
    const position = roster.querySelector('[data-position]');
    const ageFilter = roster.querySelector('[data-age]');
    const empty = roster.querySelector('[data-no-players]');
    const normalize = value => value.toLocaleLowerCase('de')
        .normalize('NFD').replace(/\p{Diacritic}/gu, '').replaceAll('ß', 'ss');
    function filterRows() {
        const query = normalize(search.value.trim());
        let visible = 0;
        for (const row of rows) {
            const name = row.querySelector('[data-field="name"]').textContent;
            const nation = row.querySelector('[data-field="nation"]').dataset.value;
            const age = Number(row.querySelector('[data-field="age"]').dataset.value);
            const group = age <= 0 ? '' : (age <= 20 ? 'young' : (age <= 29 ? 'middle' : 'senior'));
            row.hidden = (position.value && row.dataset.line !== position.value)
                || (ageFilter.value && ageFilter.value !== group)
                || !normalize(name + ' ' + nation).includes(query);
            if (!row.hidden) visible++;
        }
        empty.hidden = visible > 0;
    }
    search.addEventListener('input', filterRows);
    position.addEventListener('change', filterRows);
    ageFilter.addEventListener('change', filterRows);
    roster.querySelector('[data-roster-view]').addEventListener('change', event => {
        roster.classList.toggle('is-cards', event.target.value === 'cards');
    });
    const sorters = roster.querySelectorAll('[data-sort]');
    const collator = new Intl.Collator('de', {numeric: true, sensitivity: 'base'});
    for (const button of sorters) {
        button.addEventListener('click', () => {
            const header = button.closest('th');
            const desc = header.getAttribute('aria-sort') === 'ascending';
            for (const sorter of sorters) sorter.closest('th').removeAttribute('aria-sort');
            header.setAttribute('aria-sort', desc ? 'descending' : 'ascending');
            const key = button.dataset.sort;
            const cell = row => row.querySelector('[data-field="' + key + '"]');
            const value = row => {
                const element = cell(row);
                return element.dataset.value ?? element.textContent.trim();
            };
            const numeric = ['number', 'age', 'strength', 'value', 'form'].includes(key);
            rows.sort((a, b) => {
                const first = value(a);
                const second = value(b);
                if (first === '' || second === '') return Number(first === '') - Number(second === '');
                const delta = numeric ? Number(first) - Number(second) : collator.compare(first, second);
                return desc ? -delta : delta;
            });
            body.append(...rows);
        });
    }
})();
