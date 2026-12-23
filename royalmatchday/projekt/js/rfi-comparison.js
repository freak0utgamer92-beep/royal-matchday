'use strict';

for (const form of document.querySelectorAll('[data-rfi-compare]')) {
    const choices = [...form.querySelectorAll('input[type="checkbox"][name="players[]"]')];
    const status = form.querySelector('[data-rfi-selection]');
    const submit = form.querySelector('button[type="submit"]');
    const sync = () => {
        const used = choices.filter(choice => choice.checked).length;
        status.textContent = used + ' von 4 ausgewählt';
        submit.disabled = used < 2;
        for (const choice of choices) choice.disabled = used >= 4 && !choice.checked;
    };
    form.addEventListener('change', sync);
    sync();
}
