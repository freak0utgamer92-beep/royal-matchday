(() => {
  'use strict';
  const menu = document.querySelector('.stadium-community');
  if (menu) {
    document.addEventListener('click', event => {
      if (menu.open && !menu.contains(event.target)) menu.open = false;
    });
    menu.addEventListener('keydown', event => {
      if (event.key === 'Escape' && menu.open) {
        event.preventDefault();
        menu.open = false;
        menu.querySelector('summary').focus();
      }
    });
  }

  const editor = document.querySelector('[data-stadium-customize]');
  if (!editor) return;
  const dashboard = document.querySelector('.hd3-dashboard');
  const options = editor.querySelector('[data-stadium-widget-options]');
  const key = 'konzept-fm-dashboard-' + dashboard.dataset.managerId;
  const groups = Array.from(dashboard.querySelectorAll('.hd3-center,.hd3-right'), column => ({
    widgets: Array.from(column.querySelectorAll(':scope > [data-stadium-widget]')),
    column
  }));
  let saved;
  try { saved = JSON.parse(localStorage.getItem(key)); } catch (error) { /* Storage can be disabled. */ }

  function apply(preferences) {
    for (const {widgets, column} of groups) {
      const order = Array.isArray(preferences?.order) ? preferences.order : [];
      const hidden = Array.isArray(preferences?.hidden) ? preferences.hidden : [];
      const byName = name => widgets.find(widget => widget.dataset.stadiumWidget === name);
      const sorted = [...new Set([...order.map(byName).filter(Boolean), ...widgets])];
      for (const widget of sorted) {
        widget.hidden = hidden.includes(widget.dataset.stadiumWidget);
        column.append(widget);
      }
    }
  }

  function save() {
    const order = [];
    const hidden = [];
    for (const {column} of groups) {
      for (const widget of column.querySelectorAll(':scope > [data-stadium-widget]')) {
        const name = widget.dataset.stadiumWidget;
        order.push(name);
        if (widget.hidden) hidden.push(name);
      }
    }
    try { localStorage.setItem(key, JSON.stringify({order, hidden})); } catch (error) { /* Apply for this visit. */ }
  }

  function showOptions() {
    options.replaceChildren();
    for (const {column} of groups) {
      const widgets = Array.from(column.querySelectorAll(':scope > [data-stadium-widget]'));
      widgets.forEach((widget, index) => {
        const name = widget.dataset.stadiumWidget;
        const row = document.createElement('div');
        const label = document.createElement('label');
        const check = document.createElement('input');
        check.type = 'checkbox';
        check.checked = !widget.hidden;
        check.onchange = () => { widget.hidden = !check.checked; save(); };
        label.append(check, ' ' + name);
        row.append(label);
        for (const direction of [-1, 1]) {
          const neighbor = widgets[index + direction];
          const move = document.createElement('button');
          move.type = 'button';
          move.textContent = direction === -1 ? '↑' : '↓';
          move.setAttribute('aria-label', name + (direction === -1 ? ' nach oben' : ' nach unten'));
          move.disabled = !neighbor;
          move.onclick = () => {
            if (direction === -1) neighbor.before(widget);
            else neighbor.after(widget);
            save();
            showOptions();
            const buttons = [...options.querySelectorAll('button')];
            const replacement = buttons.find(button => button.getAttribute('aria-label') === move.getAttribute('aria-label'));
            (replacement?.disabled ? replacement.parentElement.querySelector('input') : replacement)?.focus();
          };
          row.append(move);
        }
        options.append(row);
      });
    }
  }
  apply(saved);
  showOptions();
  editor.querySelector('[data-stadium-reset]').onclick = () => { apply(null); save(); showOptions(); };
})();
