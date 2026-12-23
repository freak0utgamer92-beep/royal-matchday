(() => {
    const content = document.getElementById('rmd-attribute-content');
    if (!content) return;
    const panel = content.closest('[data-teamsgenerator-panel]');
    let active = false;

    const picker = content.querySelector('#ag-club-select');
    if (picker) {
        const renderClub = () => {
            const option = picker.selectedOptions[0];
            const logo = content.querySelector('[data-ag-logo]');
            logo.hidden = !option.dataset.logo;
            if (option.dataset.logo) logo.src = option.dataset.logo;
            else logo.removeAttribute('src');
            for (const count of content.querySelectorAll('[data-ag-count]')) {
                count.textContent = option.dataset[count.dataset.agCount] ?? '–';
            }
        };
        picker.addEventListener('change', renderClub);
        renderClub();
    }

    async function next() {
        const form = content.querySelector('[data-ag-auto]');
        if (!form || panel.hidden || active) return;
        active = true;
        if (content.dataset.agUrl && !new URLSearchParams(location.search).has('ag_run')) {
            history.replaceState(null, '', content.dataset.agUrl);
        }
        const button = form.querySelector('button');
        button.disabled = true;
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'X-RMD-Attribute-Progress': '1' },
                body: new URLSearchParams(new FormData(form)),
            });
            if (!response.ok) throw new Error();
            const fragment = new DOMParser().parseFromString(await response.text(), 'text/html')
                .getElementById('rmd-attribute-content');
            if (!fragment) throw new Error();
            content.replaceChildren(...fragment.childNodes);
            if (content.querySelector('[data-ag-auto]')) window.setTimeout(next, 550);
        } catch {
            button.disabled = false;
            const warning = document.createElement('p');
            warning.className = 'alert alert-warning';
            warning.setAttribute('role', 'alert');
            warning.textContent = 'Die Verbindung wurde unterbrochen. Der gespeicherte Lauf kann fortgesetzt werden.';
            form.prepend(warning);
            delete form.dataset.agAuto;
        } finally {
            active = false;
        }
    }

    new MutationObserver(() => {
        if (!panel.hidden) window.setTimeout(next, 0);
    }).observe(panel, { attributes: true, attributeFilter: ['hidden'] });
    window.setTimeout(next, 550);
})();
