'use strict';

document.querySelectorAll('[data-award-ballot]').forEach((page) => {
    const countdown = page.querySelector('[data-award-countdown]');
    if (countdown) {
        const digits = countdown.querySelectorAll('[data-countdown-value]');
        const update = () => {
            const minutes = Math.max(0, Math.ceil((Number(countdown.dataset.awardCountdown) * 1000 - Date.now()) / 60000));
            [Math.floor(minutes / 1440), Math.floor(minutes % 1440 / 60), minutes % 60].forEach((value, index) => {
                digits[index].textContent = String(value).padStart(2, '0');
            });
        };
        update();
        window.setInterval(update, 15000);
    }

    const form = page.querySelector('[data-award-form]');
    const dialog = form?.querySelector('[data-award-review]');
    if (!dialog || typeof dialog.showModal !== 'function') return;

    const cards = new Map(Array.from(page.querySelectorAll('[data-award-candidate]'), (card) => [
        card.dataset.awardCandidate,
        { name: card.dataset.name, button: card.querySelector('[data-choose-award]') }
    ]));
    const slots = Array.from(form.querySelectorAll('[data-rank-slot]'), (slot) => ({
        input: slot.querySelector('input'),
        name: slot.querySelector('[data-slot-name]'),
        actions: slot.querySelector('.rmd-ballot-slot-actions'),
        up: slot.querySelector('[data-move="-1"]'),
        down: slot.querySelector('[data-move="1"]'),
        remove: slot.querySelector('[data-remove]')
    }));
    const saved = slots.map((slot) => slot.input.value).filter((id) => cards.get(id)?.button);
    const choices = [...saved];
    const review = form.querySelector('[data-review-award]');
    const reset = form.querySelector('[data-reset-award]');
    const feedback = form.querySelector('[data-ballot-feedback]');

    function update(message = '') {
        const changed = choices.join(',') !== saved.join(',');
        slots.forEach((slot, index) => {
            const id = choices[index];
            slot.input.value = id || '';
            slot.name.textContent = cards.get(id)?.name || 'Noch nicht ausgewählt';
            slot.actions.hidden = !id;
            slot.up.disabled = index === 0;
            slot.down.disabled = index >= choices.length - 1;
        });
        cards.forEach(({ name, button }, id) => {
            if (!button) return;
            const index = choices.indexOf(id);
            const selected = index !== -1;
            const points = selected ? slots[index].input.dataset.points : '';
            const label = selected ? `Platz ${index + 1} · ${points} Pkt.` : 'Auswählen';
            button.textContent = label;
            button.setAttribute('aria-label', selected ? `${name}, ${label}, Auswahl entfernen` : `${name} auswählen`);
            button.setAttribute('aria-pressed', String(selected));
            button.disabled = false;
        });
        review.disabled = choices.length !== slots.length || (saved.length > 0 && !changed);
        reset.disabled = !changed;
        feedback.textContent = message;
    }

    cards.forEach(({ name, button }, id) => {
        button?.addEventListener('click', () => {
            const index = choices.indexOf(id);
            if (index >= 0) {
                choices.splice(index, 1);
                update(`${name} entfernt.`);
            } else if (choices.length < slots.length) {
                choices.push(id);
                update(`${name} auf Platz ${choices.length} gewählt.`);
            } else {
                feedback.textContent = 'Der Stimmzettel ist voll. Entferne zuerst eine Auswahl.';
                page.querySelector('#award-stimmzettel').focus();
            }
        });
    });

    slots.forEach((slot, index) => {
        [[slot.up, -1], [slot.down, 1]].forEach(([button, delta]) => {
            button.addEventListener('click', () => {
                const next = index + delta;
                const id = choices[index];
                [choices[index], choices[next]] = [choices[next], id];
                update(`${cards.get(id).name} auf Platz ${next + 1} verschoben.`);
                const nextButton = delta < 0 ? slots[next].up : slots[next].down;
                (nextButton.disabled ? slots[next].remove : nextButton).focus();
            });
        });
        slot.remove.addEventListener('click', () => {
            const [id] = choices.splice(index, 1);
            update(`${cards.get(id).name} entfernt.`);
            cards.get(id).button.focus();
        });
    });

    reset.addEventListener('click', () => {
        choices.splice(0, choices.length, ...saved);
        update('Auswahl zurückgesetzt.');
        page.querySelector('#award-stimmzettel').focus();
    });
    review.addEventListener('click', () => {
        const list = dialog.querySelector('[data-review-list]');
        list.replaceChildren(...choices.map((id, index) => {
            const entry = document.createElement('li');
            entry.textContent = `${cards.get(id).name} · ${slots[index].input.dataset.points} Pkt.`;
            return entry;
        }));
        dialog.showModal();
    });
    dialog.querySelector('[data-back-award]').addEventListener('click', () => dialog.close());
    form.addEventListener('submit', (event) => {
        if (!dialog.open || review.disabled || event.submitter !== dialog.querySelector('[data-submit-award]')) {
            event.preventDefault();
        }
    });
    update();
});
