'use strict';

document.querySelectorAll('[data-review-selection]').forEach(function (form) {
    form.querySelectorAll('[data-select-quality]').forEach(function (button) {
        button.addEventListener('click', function () {
            const mode = button.dataset.selectQuality;
            form.querySelectorAll('input[name="cases[]"]:not(:disabled)').forEach(function (checkbox) {
                checkbox.checked = mode === 'high' ? checkbox.dataset.quality === 'high'
                    : mode === 'clean' && checkbox.dataset.clean === '1';
            });
        });
    });
});

document.querySelectorAll('[data-review-confirm]').forEach(function (section) {
    const boxes = Array.from(section.querySelectorAll('input[name="exclude[]"]'));
    function update() {
        const included = boxes.filter((box) => !box.checked);
        const totals = {eligible: included.length, excluded: Number(section.dataset.total) - included.length};
        for (const field of ['strength', 'attributes', 'potential']) {
            totals[field] = included.reduce((sum, box) => sum + Number(box.dataset[field]), 0);
        }
        for (const [field, value] of Object.entries(totals)) {
            section.querySelector('[data-remaining="' + field + '"]').value = value;
        }
    }
    boxes.forEach((box) => box.addEventListener('change', update));
});
