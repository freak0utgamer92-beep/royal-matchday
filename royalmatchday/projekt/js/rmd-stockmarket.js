(() => {
    'use strict';
    const root = document.querySelector('[data-stockmarket]');
    if (!root) return;

    const numeric = new Intl.NumberFormat('de-DE', {maximumFractionDigits: 2});
    const dates = new Intl.DateTimeFormat('de-DE', {day:'2-digit', month:'2-digit', timeZone:'Europe/Berlin'});
    const stamp = new Intl.DateTimeFormat('de-DE', {dateStyle:'medium', timeStyle:'short', timeZone:'Europe/Berlin'});
    const svgNS = 'http://www.w3.org/2000/svg';

    function svg(tag, attributes = {}, content) {
        const node = document.createElementNS(svgNS, tag);
        Object.entries(attributes).forEach(([name, value]) => node.setAttribute(name, value));
        if (content !== undefined) node.textContent = content;
        return node;
    }

    const data = root.querySelector('[data-stock-chart]');
    if (data) {
        const {points, ranges, currency} = JSON.parse(data.textContent);
        const plot = root.querySelector('[data-stock-plot]');
        const controls = Array.from(root.querySelectorAll('[data-stock-range]'));

        function draw(key) {
            controls.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.stockRange === key)));
            const filtered = points.filter(point => point.ts >= ranges[key].from);
            if (!filtered.length) {
                const empty = document.createElement('p');
                empty.className = 'sm-empty';
                empty.textContent = points.length ? 'Für diesen Zeitraum liegen keine Kursdaten vor.' : 'Noch keine Kurshistorie vorhanden.';
                plot.replaceChildren(empty);
                return;
            }

            const width = Math.max(280, Math.min(1200, Math.round(plot.getBoundingClientRect().width || 760)));
            const left = 73, right = width - 18, top = 14, bottom = 220;
            const prices = filtered.map(point => point.price);
            const low = Math.min(...prices), high = Math.max(...prices);
            const padding = Math.max((high - low) * .1, high * .005, 1);
            const min = Math.max(0, low - padding), max = high + padding;
            const first = filtered[0].ts, last = filtered.at(-1).ts;
            const x = t => first === last ? (left + right) / 2 : left + (t - first) / (last - first) * (right - left);
            const y = p => bottom - (p - min) / (max - min) * (bottom - top);
            const graph = svg('svg', {viewBox:`0 0 ${width} 248`, role:'group', tabindex:0, 'aria-label':'Kursdiagramm, mit den Pfeiltasten durch die Kurse blättern'});
            graph.append(svg('title', {}, 'Aktienkurs im gewählten Zeitraum'));

            for (let i = 0; i <= 4; i++) {
                const level = bottom - (bottom - top) * i / 4;
                graph.append(svg('line', {x1:left, x2:right, y1:level, y2:level, class:'sm-guide'}),
                    svg('text', {x:left - 7, y:level + 4, 'text-anchor':'end'}, numeric.format(min + (max - min) * i / 4)));
            }
            const tickCount = Math.min(filtered.length - 1, Math.max(1, Math.floor((right - left) / 92)));
            for (let i = 0; i <= tickCount; i++) {
                const t = tickCount ? first + (last - first) * i / tickCount : first;
                graph.append(svg('text', {x:x(t), y:241, 'text-anchor':'middle'}, dates.format(t * 1000)));
            }
            const path = filtered.map(point => `${x(point.ts)},${y(point.price)}`).join(' ');
            if (filtered.length > 1) {
                graph.append(svg('polygon', {class:'sm-chart-area', points:`${x(first)},${bottom} ${path} ${x(last)},${bottom}`}),
                    svg('polyline', {class:'sm-chart-price', points:path}));
            }
            for (const point of filtered) {
                if (!['auto_match','recompute'].includes(point.type)) {
                    const marker = svg('circle', {cx:x(point.ts), cy:y(point.price), r:3.5, class:'sm-chart-dot'});
                    marker.append(svg('title', {}, point.event));
                    graph.append(marker);
                }
            }

            const cursor = svg('line', {y1:top, y2:bottom, class:'sm-chart-cursor'});
            const dot = svg('circle', {r:5, class:'sm-chart-dot'});
            const tip = document.createElement('p');
            tip.className = 'sm-tooltip';
            tip.setAttribute('aria-live', 'polite');
            let selected = filtered.length - 1;
            function choose(index) {
                selected = Math.min(filtered.length - 1, Math.max(0, index));
                const point = filtered[selected], px = x(point.ts);
                cursor.setAttribute('x1', px);
                cursor.setAttribute('x2', px);
                dot.setAttribute('cx', px);
                dot.setAttribute('cy', y(point.price));
                const delta = point.change === null ? '' : ` · ${point.change > 0 ? '+' : ''}${numeric.format(point.change)} %`;
                tip.textContent = `${stamp.format(point.ts * 1000)} · ${numeric.format(point.price)} ${currency}${delta} · ${point.event}`;
            }
            graph.append(cursor, dot);
            graph.addEventListener('pointermove', event => {
                const rect = graph.getBoundingClientRect();
                const px = (event.clientX - rect.left) * width / rect.width;
                const target = first + (px - left) / (right - left) * (last - first);
                let lo = 0, hi = filtered.length - 1;
                while (lo < hi) {
                    const middle = Math.floor((lo + hi) / 2);
                    if (filtered[middle].ts < target) lo = middle + 1;
                    else hi = middle;
                }
                choose(lo > 0 && target - filtered[lo - 1].ts < filtered[lo].ts - target ? lo - 1 : lo);
            });
            graph.addEventListener('keydown', event => {
                if (!['ArrowLeft','ArrowRight','Home','End'].includes(event.key)) return;
                event.preventDefault();
                choose(event.key === 'Home' ? 0 : event.key === 'End' ? filtered.length - 1 : selected + (event.key === 'ArrowLeft' ? -1 : 1));
            });
            plot.replaceChildren(graph, tip);
            choose(selected);
        }
        let range = 'month', measured;
        controls.forEach(button => button.addEventListener('click', () => draw(range = button.dataset.stockRange)));
        new ResizeObserver(entries => {
            const width = Math.round(entries[0].contentRect.width);
            if (measured !== width) {
                measured = width;
                draw(range);
            }
        }).observe(plot);
        draw(range);
        controls.forEach(button => button.disabled = false);
    }

    const market = root.querySelector('[data-market]');
    if (market) {
        const body = market.querySelector('[data-market-rows]');
        const rows = Array.from(body.rows);
        const filters = Array.from(market.querySelectorAll('[data-market-filter]'));
        const sort = market.querySelector('[data-market-sort]');
        const select = market.querySelector('[data-market-rank-select]');
        const lists = Array.from(market.querySelectorAll('[data-market-rank]'));
        const toggle = market.querySelector('[data-market-full]');
        let full = false;
        function update() {
            const available = rows.filter(row => filters.every(filter => {
                const value = filter.value.trim();
                if (!value) return true;
                const key = filter.dataset.marketFilter;
                if (key === 'search') return row.dataset.name.includes(value.toLocaleLowerCase('de-DE'));
                if (key === 'valuation') return row.dataset.valuationGroup === value;
                return row.dataset[key] === value;
            }));
            const ids = new Set(available.map(row => row.dataset.marketClub));
            rows.forEach(row => row.hidden = !ids.has(row.dataset.marketClub));
            const metric = sort.value;
            available.sort((a,b) => {
                const value = row => row.dataset[metric] === '' ? -Infinity : Number(row.dataset[metric]);
                return value(b) - value(a) || a.dataset.name.localeCompare(b.dataset.name, 'de-DE');
            }).forEach((row,index) => {
                row.querySelector('[data-market-position]').textContent = index + 1;
                body.append(row);
            });
            const eligible = available.filter(row => Number(row.dataset.capBaseline) > 0);
            const base = eligible.reduce((sum,row) => sum + Number(row.dataset.capBaseline), 0);
            const current = eligible.reduce((sum,row) => sum + Number(row.dataset.cap), 0);
            const change = base ? (current / base - 1) * 100 : null;
            const index = market.querySelector('[data-market-index]');
            index.textContent = change === null ? '–' : (change > 0 ? '+' : '') + numeric.format(change) + ' %';
            index.className = change > 0 ? 'sm-up' : change < 0 ? 'sm-down' : 'sm-muted';
            const league = market.querySelector('[data-market-filter=league]');
            const country = market.querySelector('[data-market-filter=country]');
            market.querySelector('[data-index-label]').textContent = league.value ? 'Ligaindex · ' + league.selectedOptions[0].text
                : country.value ? 'Börsenindex · ' + country.value : 'RMD Börsenindex';
            market.querySelector('[data-index-coverage]').textContent = '· 24 Std. · ' + eligible.length + ' von ' +
                available.length + ' Vereinen mit gültigem Vergleichskurs in der Auswahl';
            market.querySelector('[data-market-empty]').hidden = available.length > 0;
            let count = 0;
            for (const list of lists) {
                list.hidden = list.dataset.marketRank !== select.value;
                if (list.hidden) continue;
                for (const item of list.children) {
                    const matched = ids.has(item.dataset.rankedClub);
                    if (matched) count++;
                    item.hidden = !matched || (!full && count > 5);
                }
            }
            market.querySelector('[data-ranked-empty]').hidden = count > 0;
            toggle.hidden = count <= 5;
            toggle.textContent = full ? 'Kompakte Rangliste anzeigen' : 'Vollständige Rangliste anzeigen';
        }
        [...filters,sort,select].forEach(field => field.addEventListener('input', update));
        toggle.addEventListener('click', () => {full = !full; update();});
        update();
    }

    const history = root.querySelector('[data-stock-history]');
    if (history) {
        const [type, from, to] = history.querySelectorAll('[data-history-filter]');
        const rows = Array.from(history.querySelectorAll('[data-history-type]'));
        function filter() {
            let count = 0;
            for (const row of rows) {
                const date = row.dataset.historyDate;
                row.hidden = Boolean((type.value && type.value !== row.dataset.historyType) ||
                    (from.value && date < from.value) || (to.value && date > to.value));
                if (!row.hidden) count++;
            }
            history.querySelector('[data-history-empty]').hidden = count > 0;
        }
        [type,from,to].forEach(field => field.addEventListener('input', filter));
        filter();
    }

    const slider = root.querySelector('[data-stock-slider]');
    if (slider) slider.addEventListener('input', () => {
        root.querySelector('[data-stock-slider-value]').textContent = numeric.format(Number(slider.value)) + ' %';
    });
    function fallback(logo) {
        logo.hidden = true;
        logo.nextElementSibling.hidden = false;
    }
    root.querySelectorAll('[data-stock-logo]').forEach(logo => {
        logo.addEventListener('error', () => fallback(logo));
        if (logo.complete && !logo.naturalWidth) fallback(logo);
    });
})();
