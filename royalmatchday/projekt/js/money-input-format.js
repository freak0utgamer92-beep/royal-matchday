(() => {
    'use strict';

    const selector = 'input[type="number"], input.cm-money-input, input[data-number-format]';
    const native = Object.getOwnPropertyDescriptors(HTMLInputElement.prototype);
    const editors = new WeakMap();

    function group(value) {
        const parts = String(value).match(/^(-?)(\d*)(?:\.(\d*))?$/);
        if (!parts) return String(value);
        const [, sign, integer, fraction] = parts;
        const grouped = integer.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        return sign + grouped + (fraction === undefined ? '' : ',' + fraction);
    }

    function ungroup(value) {
        return value.replace(/[.\s]/g, '');
    }

    function enhance(source) {
        if (editors.has(source) || source.classList.contains('number-editor') || source.hasAttribute('data-number-format-off')) return;
        const isNumber = source.type === 'number';
        if (isNumber && source.max !== '' && Number(source.max) < 1000 &&
            source.min !== '' && Number(source.min) > -1000 && Math.abs(source.valueAsNumber || 0) < 1000) return;

        // The original control keeps its name, numeric API and browser validation.
        // Only the visible editor contains separators, so native and AJAX forms submit the same raw values.
        const editor = document.createElement('input');
        editor.type = 'text';
        editor.className = source.className;
        editor.classList.add('number-editor');
        const originalTabIndex = source.getAttribute('tabindex');
        const decimal = () => isNumber && (source.step === 'any' ||
            [source.step, source.min, source.max, source.defaultValue].some(value => value && !Number.isInteger(Number(value))));
        const minus = () => source.dataset.numberFormat === 'signed' || (isNumber && (source.min === '' || Number(source.min) < 0));
        const german = document.documentElement.lang !== 'en';
        const wrongNumber = german ? 'Bitte gib eine gültige Zahl ein.' : 'Enter a valid number.';

        for (const name of ['placeholder', 'title', 'autocomplete', 'aria-label', 'aria-labelledby', 'aria-describedby', 'size', 'style']) {
            const value = source.getAttribute(name);
            if (value !== null) editor.setAttribute(name, value);
        }
        if (!editor.hasAttribute('aria-label') && !editor.hasAttribute('aria-labelledby') && source.labels?.length) {
            editor.setAttribute('aria-label', Array.from(source.labels, label => label.textContent.trim()).filter(Boolean).join(' '));
        }

        const raw = value => isNumber ? value : ungroup(value);
        function updateState() {
            editor.inputMode = decimal() ? 'decimal' : 'numeric';
            editor.readOnly = source.readOnly;
            editor.disabled = source.disabled;
            if (originalTabIndex !== null) editor.setAttribute('tabindex', originalTabIndex);
            editor.setAttribute('aria-required', String(source.required));
        }

        let rejectedPaste = null;
        function refresh() {
            rejectedPaste = null;
            const current = native.value.get.call(source);
            const canonical = raw(current);
            if (canonical !== current) native.value.set.call(source, canonical);
            editor.value = group(canonical);
            editor.setCustomValidity('');
        }

        const properties = isNumber ? ['value', 'valueAsNumber'] : ['value'];
        for (const property of properties) {
            Object.defineProperty(source, property, {
                configurable: true,
                get() { return native[property].get.call(this); },
                set(value) {
                    native[property].set.call(this, property === 'value' ? raw(String(value ?? '')) : value);
                    refresh();
                }
            });
        }

        let relaying = false;
        function relay(event) {
            relaying = true;
            try {
                source.dispatchEvent(new Event(event.type, {bubbles: true, composed: true}));
            } finally {
                relaying = false;
            }
        }
        function refreshFromSource() {
            if (!relaying) refresh();
        }

        function commit(event) {
            const position = editor.selectionStart;
            const value = editor.value;
            let edited = ungroup(value);
            let badGrouping = event?.type === 'change' && value === rejectedPaste;
            if (event?.type === 'input') rejectedPaste = null;
            if (event?.inputType === 'insertFromPaste' && value.includes('.')) {
                const pasted = value.replace(/\s/g, '');
                const groupedDots = /^-?\d{1,3}(?:\.\d{3})+(?:,\d+)?$/.test(pasted);
                if (!groupedDots && decimal() && /^-?\d+\.\d+$/.test(pasted)) {
                    edited = pasted.replace('.', ',');
                } else if (!groupedDots) {
                    badGrouping = true;
                    rejectedPaste = value;
                }
            }
            const sign = minus() ? '-?' : '';
            const digits = decimal() ? '(?:[0-9]+(?:,[0-9]*)?|,[0-9]+)' : '[0-9]+';
            const valid = !badGrouping && (edited === '' || new RegExp('^' + sign + digits + '$').test(edited));
            const canonical = edited.replace(',', '.').replace(/^(-?)\./, (_match, sign) => sign + '0.').replace(/\.$/, '');
            native.value.set.call(source, valid ? canonical : '');
            editor.setCustomValidity(valid ? '' : wrongNumber);

            if (valid && position !== null) {
                const formatted = group(edited.replace(',', '.'));
                if (formatted !== value) {
                    const characters = ungroup(value.slice(0, position)).length;
                    let next = 0;
                    let retained = 0;
                    while (retained < characters && next < formatted.length) {
                        if (formatted[next++] !== '.') retained++;
                    }
                    editor.value = formatted;
                    editor.setSelectionRange(next, next);
                }
            }
            if (event) relay(event);
        }

        editor.addEventListener('beforeinput', event => {
            const position = editor.selectionStart;
            if (position !== editor.selectionEnd || position === null) return;
            const backward = event.inputType === 'deleteContentBackward';
            const forward = event.inputType === 'deleteContentForward';
            if (backward && editor.value[position - 1] === '.') {
                editor.setSelectionRange(Math.max(0, position - 2), position);
            } else if (forward && editor.value[position] === '.') {
                editor.setSelectionRange(position, position + 2);
            }
        });
        editor.addEventListener('input', event => {
            event.stopPropagation();
            if (!event.isComposing) commit(event);
        });
        editor.addEventListener('compositionend', () => commit(new Event('input')));
        editor.addEventListener('change', event => {
            event.stopPropagation();
            commit(event);
        });
        editor.addEventListener('keydown', event => {
            if (!isNumber || source.readOnly || !['ArrowUp', 'ArrowDown'].includes(event.key) || source.step === 'any') return;
            event.preventDefault();
            if (event.key === 'ArrowUp') source.stepUp();
            else source.stepDown();
            refresh();
            relay(new Event('input'));
            relay(new Event('change'));
        });
        source.addEventListener('focus', () => editor.focus());
        source.addEventListener('input', refreshFromSource);
        source.addEventListener('change', refreshFromSource);
        source.addEventListener('invalid', event => {
            event.preventDefault();
            if (document.activeElement?.classList.contains('number-editor') && !document.activeElement.validity.valid) {
                document.activeElement.reportValidity();
                return;
            }
            editor.focus();
            editor.setCustomValidity(source.validationMessage || wrongNumber);
            editor.reportValidity();
        });

        source.form?.addEventListener('reset', () => setTimeout(refresh, 0));
        editors.set(source, {editor, updateState, refresh});
        source.after(editor);
        source.classList.add('number-editor-source');
        source.setAttribute('aria-hidden', 'true');
        source.tabIndex = -1;
        updateState();
        refresh();
    }

    function init(root = document) {
        if (root.matches?.(selector)) enhance(root);
        root.querySelectorAll?.(selector).forEach(enhance);
    }

    function start() {
        init();
        new MutationObserver(records => {
            for (const record of records) {
                if (record.type === 'attributes') {
                    const state = editors.get(record.target);
                    if (state) {
                        state.updateState();
                        if (record.attributeName === 'value') state.refresh();
                    } else init(record.target);
                    continue;
                }
                for (const item of record.addedNodes) if (item.nodeType === 1) init(item);
            }
        }).observe(document.body, {
            childList: true, subtree: true, attributes: true,
            attributeFilter: ['type', 'readonly', 'disabled', 'step', 'min', 'max', 'required', 'value']
        });
    }

    window.initCmMoneyInputs = init;
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, {once: true});
    else start();
})();

