(() => {
    const number = new Intl.NumberFormat('de-DE');
    const collator = new Intl.Collator('de', { numeric: true, sensitivity: 'base' });
    const pageSize = 15;

    for (const table of document.querySelectorAll('.cc-center .cc-table')) {
        const body = table.tBodies[0];
        const rows = [...body.rows];
        if (rows.length < 2) continue;
        let page = 0;
        let sortedColumn = -1;
        let ascending = true;
        const buttons = [];
        const footer = document.createElement('div');
        footer.className = 'cc-table-footer';
        const status = document.createElement('span');
        status.setAttribute('aria-live', 'polite');
        const previous = document.createElement('button');
        const next = document.createElement('button');

        function renderPage() {
            const start = page * pageSize;
            for (const [index, row] of rows.entries()) {
                body.append(row);
                row.hidden = index < start || index >= start + pageSize;
            }
            previous.disabled = page === 0;
            next.disabled = start + pageSize >= rows.length;
            status.textContent = number.format(start + 1) + '–' + number.format(Math.min(start + pageSize, rows.length))
                + ' von ' + number.format(rows.length);
        }

        for (const [index, header] of [...table.tHead.rows[0].cells].entries()) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'cc-sort';
            button.textContent = header.textContent;
            button.setAttribute('aria-label', button.textContent + ' sortieren');
            header.replaceChildren(button);
            buttons.push(header);
            button.addEventListener('click', () => {
                ascending = sortedColumn !== index || !ascending;
                sortedColumn = index;
                for (const column of buttons) column.removeAttribute('aria-sort');
                header.setAttribute('aria-sort', ascending ? 'ascending' : 'descending');
                const key = row => row.cells[index].textContent.trim();
                const readNumber = value => /^[−-]?\d[\d.]*([,]\d+)?[\s\u00a0]*(€|%)?$/.test(value)
                    ? Number(value.replace(/[.\s€%]/g, '').replace(',', '.').replace('−', '-')) : null;
                rows.sort((a, b) => {
                    const left = readNumber(key(a)), right = readNumber(key(b));
                    const compared = left !== null && right !== null ? left - right : collator.compare(key(a), key(b));
                    return ascending ? compared : -compared;
                });
                page = 0;
                renderPage();
            });
        }

        if (rows.length > pageSize) {
            for (const [button, label, offset] of [[previous, 'Zurück', -1], [next, 'Weiter', 1]]) {
                button.type = 'button';
                button.className = 'cc-button cc-secondary';
                button.textContent = label;
                button.addEventListener('click', () => {
                    page += offset;
                    renderPage();
                });
            }
            footer.append(status, previous, next);
            table.parentElement.after(footer);
        }
        renderPage();
    }
})();

