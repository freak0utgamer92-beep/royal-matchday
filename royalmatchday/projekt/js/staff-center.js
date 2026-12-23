(() => {
    const center = document.querySelector('.staff-center');
    if (!center) return;
    const filterDrawer = center.querySelector('.sc-filter-drawer');
    if (filterDrawer && window.matchMedia('(max-width: 640px)').matches) filterDrawer.open = false;
    const money = new Intl.NumberFormat('de-DE', {style: 'currency', currency: 'EUR', maximumFractionDigits: 0});
    const find = key => center.querySelector('[data-sc-' + key + ']');
    const value = key => find(key)?.value || '';
    const normalized = text => text.toLocaleLowerCase('de-DE').normalize('NFD').replace(/\p{Diacritic}/gu, '');
    const market = find('market');
    const entries = Array.from(center.querySelectorAll('[data-sc-entry]'));
    const filter = () => {
        const term = normalized(value('search').trim());
        const country = normalized(value('country').trim());
        const dept = value('dept');
        const role = value('role');
        const quality = Number(value('quality'));
        const maxSalary = value('salary') === '' ? Infinity : Number(value('salary'));
        const watched = find('watch')?.checked;
        let count = 0;
        for (const entry of entries) {
            const d = entry.dataset;
            entry.hidden = !normalized(d.label).includes(term) || (market && (
                (dept && d.dept !== dept) || (role && d.role !== role) ||
                Number(d.quality) < quality || Number(d.salary) > maxSalary ||
                (country && !normalized(d.country).includes(country)) || (watched && d.watch !== '1')
            ));
            if (!entry.hidden) count++;
        }
        if (market) {
            const sort = value('sort');
            entries.sort((a,b) => {
                if (sort === 'salary') return Number(a.dataset.salary) - Number(b.dataset.salary);
                if (sort === 'age') return Number(a.dataset.age) - Number(b.dataset.age);
                return Number(b.dataset.quality) - Number(a.dataset.quality);
            });
            for (const entry of entries) market.append(entry);
            find('count').textContent = count + (count === 1 ? ' verfügbarer Mitarbeiter' : ' verfügbare Mitarbeiter');
        }
    };
    for (const key of ['search','dept','role','quality','salary','country','watch','sort']) {
        find(key)?.addEventListener('input', filter);
    }
    filter();
    const comparison = find('comparison');
    if (comparison) {
        const checkboxes = Array.from(center.querySelectorAll('[data-sc-compare]'));
        const panel = find('comparison-content');
        const compare = () => {
            const selected = checkboxes.filter(box => box.checked);
            comparison.hidden = selected.length === 0;
            panel.replaceChildren();
            for (const box of checkboxes) box.disabled = !box.checked && selected.length >= 3;
            for (const box of selected) {
                const profile = box.closest('[data-sc-entry]').querySelector('[data-sc-compare-profile]');
                if (profile) panel.append(profile.content.cloneNode(true));
            }
        };
        for (const box of checkboxes) box.addEventListener('change', compare);
        compare();
    }
    for (const form of center.querySelectorAll('[data-sc-offer]')) {
        const calculate = () => {
            const salary = Number(form.elements.salary.value);
            const fee = form.elements.fee;
            if (fee) fee.max = salary;
            form.querySelector('[data-sc-total]').textContent = money.format(salary * (Number(form.elements.seasons.value) + Number(form.elements.expected_remaining?.value || 0)) + Number(fee?.value || 0));
        };
        form.addEventListener('input', calculate);
        calculate();
    }
    const economics = find('economics');
    if (economics) {
        const input = field => Number(economics.querySelector('[data-field="' + field + '"]').value);
        const output = (name, amount) => {
            const node = economics.querySelector('[data-output="' + name + '"]');
            node.textContent = money.format(amount);
            node.classList.toggle('sc-positive', amount > 0);
            node.classList.toggle('sc-negative', amount < 0);
        };
        const calculate = () => {
            const extra = Math.max(0, input('revenue')) * Math.max(0, Math.min(12, input('bonus'))) / 100;
            const margin = extra * Math.max(0, Math.min(100, input('margin'))) / 100;
            output('extra', extra);
            output('margin', margin);
            output('net', margin - Math.max(0, input('salary')));
        };
        economics.addEventListener('input', calculate);
        calculate();
    }
})();

