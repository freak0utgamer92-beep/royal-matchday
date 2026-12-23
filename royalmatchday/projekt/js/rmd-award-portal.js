'use strict';

document.querySelectorAll('[data-award-deadline]').forEach((label) => {
    const target = Number(label.dataset.awardDeadline) * 1000;
    const update = () => {
        const minutes = Math.max(0, Math.ceil((target - Date.now()) / 60000));
        const hours = Math.floor(minutes / 60);
        label.textContent = minutes ? `Noch ${Math.floor(hours / 24)} T. ${hours % 24} Std. ${minutes % 60} Min.` : 'Termin erreicht';
    };
    update();
    window.setInterval(update, 15000);
});

document.querySelectorAll('[data-jury-filter]').forEach((panel) => {
    const country = panel.querySelector('[data-jury-country]');
    const search = panel.querySelector('[data-jury-search]');
    if (!country || !search) return;
    const nominee = panel.querySelector('[data-jury-nominee]');
    const type = panel.querySelector('[data-jury-type]');
    const count = panel.querySelector('[data-jury-count]');
    const playerSummary = panel.querySelector('[data-jury-player]');
    const ballots = Array.from(panel.querySelectorAll('[data-jury-ballot]'));
    const sheet = panel.querySelector('[data-jury-sheet]');
    const current = sheet.querySelector('[data-jury-current]');
    const pager = panel.querySelector('[data-jury-pagination]');
    const pageLabel = pager.querySelector('[data-jury-page]');
    const previous = pager.querySelector('[data-jury-step="-1"]');
    const next = pager.querySelector('[data-jury-step="1"]');
    const pageSize = 10;
    let page = 1;
    let selected;
    function select(card) {
        selected?.querySelector('summary').removeAttribute('aria-current');
        selected = card;
        current.replaceChildren();
        if (!card) {
            current.textContent = 'Zu diesen Filtern gibt es keine Stimmzettel.';
            return;
        }
        const summary = card.querySelector('summary');
        summary.setAttribute('aria-current', 'true');
        const heading = document.createElement('h4');
        heading.textContent = summary.querySelector('strong').textContent;
        current.append(heading, summary.querySelector('small').cloneNode(true),
            card.querySelector('[data-jury-paper]').cloneNode(true));
    }
    ballots.forEach((card) => card.querySelector('summary').addEventListener('click', (event) => {
        event.preventDefault();
        select(card);
    }));
    sheet.hidden = false;
    panel.classList.add('is-jury-enhanced');
    const matches = () => {
        const needle = search.value.toLocaleLowerCase().trim();
        const matching = [];
        let points = 0, first = 0;
        ballots.forEach((card) => {
            const local = !country.value || card.dataset.country === country.value;
            const selection = nominee?.value || '';
            const votes = [...card.querySelectorAll('[data-jury-vote]')];
            const vote = selection ? votes.find((item) => item.dataset.juryVote === selection) : null;
            const matchesNominee = !selection || !!vote;
            votes.forEach((item) => item.classList.toggle('is-jury-match', item === vote));
            const matchesType = !type?.value || card.dataset.type === type.value;
            card.hidden = !local || !matchesNominee || !matchesType || !card.dataset.search.toLocaleLowerCase().includes(needle);
            if (!card.hidden) {
                matching.push(card);
                if (vote) {
                    points += Number(vote.dataset.juryPoints);
                    first += Number(vote.dataset.juryRank) === 1 ? 1 : 0;
                }
            }
        });
        playerSummary.hidden = !nominee?.value;
        playerSummary.textContent = nominee?.value ? `${nominee.value} · ${points} Punkte · ${first}× auf Platz 1` : '';
        const pages = Math.max(1, Math.ceil(matching.length / pageSize));
        page = Math.min(page, pages);
        const shown = new Set(matching.slice((page - 1) * pageSize, page * pageSize));
        ballots.forEach((card) => { card.hidden = !shown.has(card); });
        select(shown.has(selected) ? selected : shown.values().next().value);
        pager.hidden = pages === 1;
        pageLabel.textContent = `Seite ${page} von ${pages}`;
        previous.disabled = page === 1;
        next.disabled = page === pages;
        count.textContent = `${matching.length} Stimmzettel`;
    };
    const filter = () => { page = 1; matches(); };
    country.addEventListener('change', filter);
    search.addEventListener('input', filter);
    nominee?.addEventListener('input', filter);
    type?.addEventListener('change', filter);
    pager.addEventListener('click', (event) => {
        if (!event.target.dataset.juryStep) return;
        page += Number(event.target.dataset.juryStep);
        matches();
    });
    matches();
});

document.querySelectorAll('[data-event-filters]').forEach((panel) => {
    const programme = panel.closest('[aria-label="Award-Galas"]');
    const selects = Array.from(panel.querySelectorAll('[data-event-select]'));
    const cards = Array.from(programme.querySelectorAll('[data-event-card]'));
    const empty = programme.querySelector('[data-event-empty]');
    panel.addEventListener('change', () => {
        cards.forEach((card) => {
            card.hidden = selects.some((filter) => filter.value && card.dataset[filter.dataset.eventSelect] !== filter.value);
        });
        empty.hidden = cards.some((card) => !card.hidden);
    });
});

document.querySelectorAll('[data-nomination-editions]').forEach((form) => {
    const fields = [...form.querySelectorAll('[data-nomination-scope]')];
    fields.forEach((field, index) => field.addEventListener('change', () => {
        fields.slice(index + 1).forEach((item) => { item.value = ''; });
        const edition = form.elements.namedItem('edition');
        if (edition) edition.disabled = true;
        form.requestSubmit();
    }));
});

document.querySelectorAll('[data-vote-filters]').forEach((form) => {
    const fields = ['season_id', 'country', 'league_id', 'category'];
    fields.forEach((name, index) => form.elements.namedItem(name)?.addEventListener('change', () => {
        fields.slice(index + 1).forEach((item) => { form.elements.namedItem(item).value = ''; });
        form.requestSubmit();
    }));
});

document.querySelectorAll('[data-nomination-view]').forEach((view) => {
    const cards = [...view.querySelectorAll('[data-nominee]')];
    if (!cards.length) return;
    const search = view.querySelector('[data-nominee-search]');
    const filters = [...view.querySelectorAll('[data-nominee-filter]')];
    const layout = view.querySelector('[data-nominee-layout]');
    const comparison = view.querySelector('[data-nominee-comparison]');
    const count = view.querySelector('[data-nominee-count]');
    const list = view.querySelector('[data-nominee-list]');
    const empty = view.querySelector('[data-nominee-empty]');
    const pagination = view.querySelector('[data-nominee-pagination]');
    const pageStatus = pagination.querySelector('[data-nominee-page]');
    const previous = pagination.querySelector('[data-nominee-step="-1"]');
    const next = pagination.querySelector('[data-nominee-step="1"]');
    const pageSize = 12;
    let page = 1;
    const labels = new Map(cards.map((card) => [card,
        new Map([...card.querySelectorAll('[data-nominee-stat]')].map((stat) => [stat.dataset.nomineeStat, stat.textContent]))
    ]));
    function compare() {
        const chosen = cards.filter((card) => card.querySelector('[data-nominee-compare]').checked);
        for (const card of cards) {
            const box = card.querySelector('[data-nominee-compare]');
            box.disabled = chosen.length >= 4 && !box.checked;
        }
        comparison.hidden = chosen.length < 2;
        if (comparison.hidden) return;
        function row(items, head) {
            const tr = document.createElement('tr');
            items.forEach((value, index) => {
                const cell = document.createElement(head || !index ? 'th' : 'td');
                if (head || !index) cell.scope = head ? 'col' : 'row';
                cell.textContent = value;
                tr.append(cell);
            });
            return tr;
        }
        const metrics = new Set(chosen.flatMap((card) => [...labels.get(card).keys()]));
        comparison.querySelector('thead').replaceChildren(row(['Leistung', ...chosen.map((card) => card.dataset.name)], true));
        comparison.querySelector('tbody').replaceChildren(...Array.from(metrics, (label) =>
            row([label, ...chosen.map((card) => labels.get(card).get(label) || '–')], false)));
    }
    function apply() {
        const needle = search.value.toLocaleLowerCase().trim();
        const matches = cards.filter((card) => card.dataset.name.toLocaleLowerCase().includes(needle)
            && !filters.some((filter) => filter.value && card.dataset[filter.dataset.nomineeFilter] !== filter.value));
        const visible = matches.length;
        const pages = Math.max(1, Math.ceil(visible / pageSize));
        page = Math.min(page, pages);
        const first = (page - 1) * pageSize;
        const current = new Set(matches.slice(first, first + pageSize));
        cards.forEach((card) => { card.hidden = !current.has(card); });
        pagination.hidden = pages === 1;
        pageStatus.textContent = `Seite ${page} von ${pages}`;
        previous.disabled = page === 1;
        next.disabled = page === pages;
        count.textContent = `${visible} Nominierte`;
        empty.hidden = visible > 0;
        compare();
    }
    view.addEventListener('change', (event) => {
        if (event.target === layout) list.classList.toggle('is-list', layout.value === 'list');
        else if (filters.includes(event.target)) { page = 1; apply(); }
        else compare();
    });
    pagination.addEventListener('click', (event) => {
        if (!event.target.dataset.nomineeStep) return;
        page += Number(event.target.dataset.nomineeStep);
        apply();
    });
    search.addEventListener('input', () => { page = 1; apply(); });
    apply();
});

document.querySelectorAll('[data-results-filters]').forEach((form) => {
    const filters = [...form.querySelectorAll('[data-results-filter]')];
    const editions = form.elements.namedItem('ceremony');
    const submit = form.querySelector('button[type="submit"]');
    form.addEventListener('change', (event) => {
        if (!filters.includes(event.target)) return;
        const matching = [...editions.options].filter((option) => {
            option.hidden = filters.some((filter) => filter.value && option.dataset[filter.dataset.resultsFilter] !== filter.value);
            option.disabled = option.hidden;
            return !option.hidden;
        });
        if (editions.selectedOptions[0]?.hidden) editions.selectedIndex = -1;
        if (!editions.value && matching.length) editions.value = matching[0].value;
        submit.disabled = !matching.length;
    });
});

document.querySelectorAll('[data-lineup-filter]').forEach((panel) => {
    const filters = [...panel.querySelectorAll('[data-lineup-select]')];
    const rows = [...panel.querySelectorAll('[data-lineup-entry]')];
    const empty = panel.querySelector('[data-lineup-empty]');
    panel.addEventListener('change', () => {
        rows.forEach((row) => {
            row.hidden = filters.some((filter) => filter.value && row.dataset[filter.dataset.lineupSelect] !== filter.value);
        });
        empty.hidden = rows.some((row) => !row.hidden);
    });
});

document.querySelectorAll('[data-award-ranking]').forEach((table) => {
    const rows = [...table.querySelectorAll('[data-ranking-row]')];
    const search = table.querySelector('[data-ranking-search]');
    const size = table.querySelector('[data-ranking-size]');
    const pager = table.querySelector('[data-ranking-pages]');
    const status = table.querySelector('[data-ranking-status]');
    const selection = table.querySelector('[data-ranking-selection]');
    const tools = table.querySelector('[data-ranking-tools]');
    const pagination = table.querySelector('[data-ranking-pagination]');
    let page = 1;
    let selected;

    function select(row) {
        if (selected === row) return;
        selected?.querySelector('[data-ranking-select]').setAttribute('aria-pressed', 'false');
        selected = row;
        selection.replaceChildren();
        if (!row) return;
        row.querySelector('[data-ranking-select]').setAttribute('aria-pressed', 'true');
        selection.append(row.querySelector('[data-ranking-person]').content.cloneNode(true));
    }

    function update(focusPage) {
        const word = search.value.toLocaleLowerCase().trim();
        const matches = rows.filter((row) => row.dataset.rankingSearchText.toLocaleLowerCase().includes(word));
        const count = Number(size.value);
        const total = Math.max(1, Math.ceil(matches.length / count));
        page = Math.min(page, total);
        const start = (page - 1) * count;
        const shown = new Set(matches.slice(start, start + count));
        rows.forEach((row) => { row.hidden = !shown.has(row); });
        if (!shown.has(selected)) select(matches[start]);
        status.textContent = matches.length ? `${start + 1}–${Math.min(start + count, matches.length)} von ${matches.length}` : 'Keine Treffer';
        pager.replaceChildren();
        const button = (label, target, description) => {
            const control = document.createElement('button');
            control.type = 'button';
            control.textContent = label;
            control.setAttribute('aria-label', description);
            if (target < 1 || target > total) control.disabled = true;
            if (label === String(page)) control.setAttribute('aria-current', 'page');
            control.addEventListener('click', () => { page = target; update(true); });
            return control;
        };
        if (total > 1) {
            pager.append(button('‹', page - 1, 'Vorherige Seite'));
            for (let i = 1; i <= total; i++) pager.append(button(String(i), i, `Seite ${i}`));
            pager.append(button('›', page + 1, 'Nächste Seite'));
        }
        if (focusPage) pager.querySelector('[aria-current="page"]')?.focus();
    }
    rows.forEach((row) => row.querySelector('[data-ranking-select]').addEventListener('click', () => select(row)));
    search.addEventListener('input', () => { page = 1; update(); });
    size.addEventListener('change', () => { page = 1; update(); });
    tools.hidden = false;
    pagination.hidden = false;
    update();
});

document.querySelectorAll('[data-award-menu]').forEach((menu) => {
    const mobile = window.matchMedia('(max-width: 899px)');
    const sync = () => { menu.open = !mobile.matches; };
    mobile.addEventListener('change', sync);
    sync();
});

document.querySelectorAll('[data-award-pitch]').forEach((pitch) => {
    const detail = pitch.querySelector('[data-pitch-detail]');
    const content = pitch.querySelector('[data-pitch-selection]');
    let selected;
    pitch.addEventListener('click', (event) => {
        const player = event.target.closest('[data-pitch-player]');
        if (!player) return;
        selected?.setAttribute('aria-pressed', 'false');
        player.setAttribute('aria-pressed', 'true');
        selected = player;
        content.replaceChildren(player.nextElementSibling.content.cloneNode(true));
        detail.hidden = false;
    });
});
