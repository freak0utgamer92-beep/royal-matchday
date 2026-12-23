(() => {
    const form = document.querySelector('.tg-pv[data-tg-club-selection]');
    if (!form) return;
    const tabs = Array.from(form.querySelectorAll('[role=tab]'));
    const rosters = Array.from(form.querySelectorAll('[data-tg-roster]')).map(panel => ({
        panel, rows: Array.from(panel.querySelectorAll('[data-tg-player]')),
        search: panel.querySelector('[data-tg-search]'), filter: panel.querySelector('[data-tg-filter]'),
        empty: panel.querySelector('[data-tg-empty]'), count: panel.querySelector('[data-tg-result-count]')
    }));
    const boxes = Array.from(form.querySelectorAll('[data-tg-choice]'));
    const normalize = value => value.toLocaleLowerCase('de').normalize('NFD').replace(/\p{M}/gu, '');
    const mobile = window.matchMedia('(max-width: 700px)');
    const mobileHidden = ['position', 'age', 'nation', 'fm', 'fmp', 'rmdp'];
    const collator = new Intl.Collator('de', { numeric: true, sensitivity: 'base' });
    const output = form.querySelector('[data-tg-selection-count]');
    const confirm = form.querySelector('[data-tg-modal=confirm]');
    let submitApproved = false;
    let pendingSubmitter = null;

    function selectTab(selected, focus = false) {
        tabs.forEach(tab => {
            tab.setAttribute('aria-selected', String(tab === selected));
            tab.tabIndex = tab === selected ? 0 : -1;
            document.getElementById(tab.getAttribute('aria-controls')).hidden = tab !== selected;
        });
        if (focus) selected.focus();
    }

    function updateRow(row) {
        const identity = row.querySelector('[data-tg-choice=identity]');
        const confirmed = Boolean(identity?.checked);
        row.dataset.hasFm = String(confirmed && row.hasAttribute('data-tg-fm-rated'));
        row.dataset.needsReview = String(row.hasAttribute('data-tg-problem') || Boolean(identity && !confirmed));
        const variant = row.querySelector('[data-tg-rating=current]') ? 'current' : (confirmed && row.querySelector('[data-tg-rating=fm]') ? 'fm' : 'fallback');
        row.querySelectorAll('[data-tg-rating]').forEach(node => { node.hidden = node.dataset.tgRating !== variant; });
        row.querySelectorAll('[data-tg-positions]').forEach(node => {
            node.hidden = node.dataset.tgPositions !== (confirmed && row.querySelector('[data-tg-rating=fm]') ? 'fm' : 'fallback');
        });
        row.querySelectorAll('[data-tg-fm-only]').forEach(node => { node.hidden = !confirmed; });
        row.querySelectorAll('[data-tg-no-fm]').forEach(node => { node.hidden = confirmed; });
    }

    function visibleRows(roster) {
        const query = normalize(roster.search.value.trim());
        const filter = roster.filter.value;
        let count = 0;
        roster.rows.forEach(row => {
            const { tgName, tgTm, tgFm, tgMarket, tgStatus, hasFm } = row.dataset;
            const searchMatches = normalize(tgName).includes(query) || tgTm.includes(query) || tgFm.includes(query);
            const filterMatches = {
                all: true, ready: tgStatus === 'ready', existing: tgStatus === 'existing',
                fm: hasFm === 'true', fallback: tgStatus === 'ready' && hasFm !== 'true',
                zero: tgMarket === '0', review: row.dataset.needsReview === 'true',
                skipped: tgStatus !== 'ready' && tgStatus !== 'existing'
            };
            row.hidden = !(searchMatches && filterMatches[filter]);
            if (!row.hidden) count++;
        });
        roster.empty.hidden = count > 0;
        roster.count.textContent = count + ' von ' + roster.rows.length + ' Spielern';
    }

    function cellValue(row, key) {
        const cell = row.querySelector('[data-tg-cell="' + key + '"]');
        if (cell.dataset.tgValue !== undefined) return cell.dataset.tgValue;
        return cell.querySelector('[data-tg-value]:not([hidden])')?.dataset.tgValue ?? '';
    }

    function sortRows(roster) {
        if (!roster.sort) return;
        const { key, numeric, direction } = roster.sort;
        const ordered = [...roster.rows].sort((a, b) => {
            const left = cellValue(a, key);
            const right = cellValue(b, key);
            if (left === '' || right === '') return Number(left === '') - Number(right === '');
            return direction * (numeric ? Number(left) - Number(right) : collator.compare(left, right));
        });
        let next = roster.empty;
        ordered.reverse().forEach(row => {
            if (row.nextElementSibling !== next) next.before(row);
            next = row;
        });
    }

    function refresh() {
        const totals = new Set();
        const summary = [];
        let identities = 0;
        rosters.forEach(roster => {
            const selected = new Set();
            const metrics = { recognized: roster.rows.length, ready: 0, fm: 0, fallback: 0, skipped: 0 };
            roster.rows.forEach(row => {
                updateRow(row);
                const isSelected = row.querySelector('[data-tg-choice=roster]')?.checked;
                const isReady = row.dataset.tgStatus === 'ready';
                if (isReady) {
                    metrics.ready++;
                    if (row.dataset.hasFm === 'true') metrics.fm++;
                    else metrics.fallback++;
                }
                if (!row.querySelector('[data-tg-choice=roster]')) metrics.skipped++;
                if (!isSelected) return;
                selected.add(row.dataset.tgTm);
                totals.add(row.dataset.tgTm);
                if (row.dataset.hasFm === 'true') identities++;
            });
            const issueCount = roster.rows.filter(row => row.dataset.needsReview === 'true').length;
            const tab = document.getElementById(roster.panel.getAttribute('aria-labelledby'));
            const warning = tab.querySelector('[data-tg-tab-warning]');
            warning.hidden = issueCount === 0;
            warning.title = issueCount + (issueCount === 1 ? ' Spieler mit Prüfhinweis' : ' Spieler mit Prüfhinweisen');
            warning.querySelector('[data-tg-tab-warning-text]').textContent = warning.title;
            if (roster.panel.dataset.tgRoster === 'first') {
                Object.entries(metrics).forEach(([key, value]) => {
                    form.querySelector('[data-tg-metric="' + key + '"]').textContent = value;
                });
            }
            const team = { first: 'Profis', youth: 'Jugendspieler', reserve: 'Reservespieler' }[roster.panel.dataset.tgRoster];
            summary.push(selected.size + ' ' + team + ' ausgewählt');
            visibleRows(roster);
            sortRows(roster);
        });
        output.textContent = [...summary, totals.size + ' insgesamt'].join(' · ');
        form.querySelector('[data-tg-confirm-count]').textContent = output.textContent;
        form.querySelector('[data-tg-confirm-identities]').textContent = identities + ' ausgewählte Spieler mit bestätigter FMInside-Identität';
    }

    function updateColumns(roster, useDefaults = false) {
        const options = Array.from(roster.panel.querySelectorAll('[data-tg-column]'));
        options.forEach(option => {
            if (useDefaults) option.checked = !(mobile.matches && mobileHidden.includes(option.dataset.tgColumn));
            roster.panel.querySelectorAll('[data-tg-cell="' + option.dataset.tgColumn + '"]').forEach(cell => { cell.hidden = !option.checked; });
        });
        const count = roster.panel.querySelectorAll('thead th:not([hidden])').length;
        roster.panel.querySelectorAll('[colspan]').forEach(cell => { cell.colSpan = count; });
    }

    function applyColumnOrder(roster, order) {
        const headers = roster.panel.querySelector('thead tr');
        order.forEach(key => headers.append(headers.querySelector('[data-tg-cell="' + key + '"]')));
        roster.rows.forEach(row => {
            const cells = row.querySelector('.tg-pv-player');
            order.forEach(key => cells.append(cells.querySelector('[data-tg-cell="' + key + '"]')));
        });
    }

    function downloadCsv(roster) {
        const headings = Array.from(roster.panel.querySelectorAll('thead th[data-tg-cell]:not([hidden])'))
            .filter(cell => !['take', 'details'].includes(cell.dataset.tgCell));
        const values = Array.from(roster.panel.querySelectorAll('[data-tg-player]:not([hidden])')).map(row =>
            headings.map(heading => {
                const key = heading.dataset.tgCell;
                const cell = row.querySelector('.tg-pv-player [data-tg-cell="' + key + '"]');
                if (key === 'nation') return cellValue(row, key);
                if (key === 'market') return cellValue(row, key);
                return cell.innerText.trim().replace(/\s*\n\s*/g, ' · ');
            }));
        const escape = value => {
            const safe = /^[=+@\t\r-]/.test(value.trim()) ? "'" + value : value;
            return '"' + safe.replaceAll('"', '""') + '"';
        };
        const csv = [[...headings.map(cell => cell.innerText.replace(/↕/g, '').trim())], ...values]
            .map(row => row.map(escape).join(';')).join('\r\n');
        const url = URL.createObjectURL(new Blob(['\uFEFF', csv], { type: 'text/csv;charset=utf-8' }));
        const link = document.createElement('a');
        link.href = url;
        link.download = 'vereinsimport-' + roster.panel.dataset.tgRoster + '.csv';
        link.click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    }

    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => selectTab(tab));
        tab.addEventListener('keydown', event => {
            const next = { ArrowRight: (index + 1) % tabs.length, ArrowLeft: (index + tabs.length - 1) % tabs.length,
                Home: 0, End: tabs.length - 1 }[event.key];
            if (next === undefined) return;
            event.preventDefault();
            selectTab(tabs[next], true);
        });
    });
    rosters.forEach(roster => {
        roster.defaultOrder = Array.from(roster.panel.querySelectorAll('thead [data-tg-cell]'), cell => cell.dataset.tgCell);
        updateColumns(roster, true);
        roster.search.addEventListener('input', () => visibleRows(roster));
        roster.filter.addEventListener('change', () => visibleRows(roster));
        roster.panel.addEventListener('change', event => {
            if (event.target.matches('[data-tg-column]')) {
                roster.customColumns = true;
                updateColumns(roster);
            }
            if (event.target.matches('[data-tg-density]')) roster.panel.dataset.density = event.target.value;
        });
        roster.panel.addEventListener('click', event => {
            const button = event.target.closest('button');
            if (!button) return;
            if (button.hasAttribute('data-tg-columns-reset')) {
                roster.customColumns = false;
                applyColumnOrder(roster, roster.defaultOrder);
                updateColumns(roster, true);
            }
            if (button.hasAttribute('data-tg-move')) {
                const order = Array.from(roster.panel.querySelectorAll('thead [data-tg-cell]'), cell => cell.dataset.tgCell);
                const index = order.indexOf(button.dataset.tgMove);
                const next = index + Number(button.dataset.direction);
                if (next > 1 && next < order.length - 1) {
                    [order[index], order[next]] = [order[next], order[index]];
                    applyColumnOrder(roster, order);
                }
            }
            if (button.hasAttribute('data-tg-export')) downloadCsv(roster);
            if (button.hasAttribute('data-tg-expand')) {
                const detail = document.getElementById(button.getAttribute('aria-controls'));
                detail.hidden = !detail.hidden;
                button.setAttribute('aria-expanded', String(!detail.hidden));
            }
            if (button.hasAttribute('data-tg-sort')) {
                const key = button.dataset.tgSort;
                const numeric = button.hasAttribute('data-tg-numeric');
                const direction = roster.sort?.key === key ? -roster.sort.direction : (numeric ? -1 : 1);
                roster.sort = { key, numeric, direction };
                roster.panel.querySelector('th[aria-sort]')?.removeAttribute('aria-sort');
                button.closest('th').setAttribute('aria-sort', direction > 0 ? 'ascending' : 'descending');
                sortRows(roster);
            }
        });
    });
    mobile.addEventListener('change', () => rosters.forEach(roster => {
        if (!roster.customColumns) updateColumns(roster, true);
    }));
    form.addEventListener('change', event => {
        if (event.target.matches('[data-tg-choice]')) refresh();
    });
    form.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button) return;
        if (button.hasAttribute('data-tg-dialog')) form.querySelector('[data-tg-modal=cancel]').showModal();
        if (button.hasAttribute('data-tg-close')) button.closest('dialog').close();
        if (button.hasAttribute('data-tg-final')) {
            submitApproved = true;
            confirm.close();
            form.requestSubmit(pendingSubmitter ?? undefined);
        }
        if (!button.hasAttribute('data-tg-bulk')) return;
        const { tgGroup: group, tgBulk: action } = button.dataset;
        boxes.forEach(box => {
            if (group !== 'all' && box.dataset.tgSquad !== group) return;
            const identity = box.dataset.tgChoice === 'identity';
            if (action === 'reset') box.checked = box.defaultChecked;
            if (!identity && (action === 'clear' || action === 'select')) box.checked = action === 'select';
            if (identity && action === 'unconfirm') box.checked = false;
            if (identity && action === 'confirm') box.checked = true;
        });
        refresh();
    });
    form.addEventListener('submit', event => {
        if (submitApproved) {
            submitApproved = false;
            return;
        }
        event.preventDefault();
        pendingSubmitter = event.submitter;
        const positionsOnly = pendingSubmitter?.name === 'tm_positions_only';
        refresh();
        form.querySelector('[data-tg-confirm-title]').textContent = positionsOnly
            ? 'Nebenpositionen im Bestand aktualisieren' : 'Vereinsimport bestätigen';
        if (positionsOnly) {
            form.querySelector('[data-tg-confirm-count]').textContent =
                'Es werden nur belegte Nebenpositionen ausgewählter Bestandsspieler dieses Vereins ergänzt.';
            form.querySelector('[data-tg-confirm-identities]').textContent = '';
        }
        confirm.querySelector('[data-tg-final]').textContent = positionsOnly ? 'Positionen aktualisieren' : 'Jetzt importieren';
        confirm.showModal();
    });

    refresh();
})();
