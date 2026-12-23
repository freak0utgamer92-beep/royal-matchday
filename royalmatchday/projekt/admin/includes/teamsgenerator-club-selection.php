<script>
(() => {
    const form = document.querySelector('[data-tg-club-selection]');
    if (!form) return;
    const boxes = Array.from(form.querySelectorAll('[data-tg-choice]'));
    const output = form.querySelector('[data-tg-selection-count]');

    function updateSummary() {
        const players = new Set(boxes.filter(box => box.dataset.tgChoice === 'roster' && box.checked)
            .map(box => box.name.match(/\[(\d+)\]$/)[1]));
        const identities = boxes.filter(box => box.dataset.tgChoice === 'identity' && box.checked);
        output.textContent = players.size + ' Spieler ausgewählt · ' + identities.length + ' Identitäten bestätigt';
        boxes.forEach(box => {
            if (box.dataset.tgChoice !== 'identity') return;
            const row = box.closest('tr');
            const manual = row?.querySelector('[data-tg-manual-confirmed]');
            if (manual) manual.hidden = !box.checked;
            row?.querySelectorAll('[data-tg-rating]:not([data-tg-rating="current"])').forEach(rating => {
                rating.hidden = (rating.dataset.tgRating === 'fm') !== box.checked;
            });
        });
    }

    form.addEventListener('change', updateSummary);
    form.addEventListener('click', event => {
        const button = event.target.closest('[data-tg-bulk]');
        if (!button) return;
        const {tgGroup: group, tgBulk: action} = button.dataset;
        boxes.forEach(box => {
            if (group !== 'all' && box.dataset.tgSquad !== group) return;
            const identity = box.dataset.tgChoice === 'identity';
            if (!identity && (action === 'clear' || action === 'select')) box.checked = action === 'select';
            if (identity && action === 'unconfirm') box.checked = false;
            if (identity && action === 'confirm' && box.hasAttribute('data-tg-trusted')) box.checked = true;
        });
        updateSummary();
    });
    updateSummary();
})();
</script>
