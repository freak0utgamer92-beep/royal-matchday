(() => {
  'use strict';
  const dialog = document.getElementById('rmdHeaderSearch');
  if (!dialog) return;
  const trigger = document.getElementById('wstHeaderSearch');
  const input = dialog.querySelector('input');
  const results = dialog.querySelector('[role=listbox]');
  const status = dialog.querySelector('[data-rmd-search-status]');
  const historyKey = 'rmd-search-' + dialog.dataset.user;
  const labels = {player:'Spieler',team:'Vereine',competition:'Wettbewerbe',manager:'Manager',staff:'Mitarbeiter',stadium:'Stadien',page:'Spielbereiche'};
  const icons = {player:'user',team:'shield',competition:'trophy',manager:'group',staff:'briefcase',stadium:'building',page:'link'};
  let index = -1;
  let pending;
  let timer;
  let generation = 0;
  let pageNumber = 1;
  const paging = dialog.querySelector('.rmd-search-paging');
  const previous = paging.querySelector('[data-rmd-search-prev]');
  const next = paging.querySelector('[data-rmd-search-next]');
  previous.onclick = () => search(pageNumber-1);
  next.onclick = () => search(pageNumber+1);

  function history() {
    try { return JSON.parse(localStorage.getItem(historyKey)) || []; } catch { return []; }
  }
  function remember(item) {
    try { localStorage.setItem(historyKey, JSON.stringify([item, ...history().filter(row => row.url !== item.url)].slice(0,6))); } catch {}
  }
  function render(items, recent, more = false) {
    results.replaceChildren();
    paging.hidden = recent || (!more && pageNumber===1);
    previous.disabled = pageNumber === 1;
    next.disabled = !more;
    index = -1;
    input.removeAttribute('aria-activedescendant');
    input.setAttribute('aria-expanded', String(items.length > 0));
    status.textContent = recent ? (items.length ? 'Zuletzt geöffnet' : 'Gib mindestens zwei Zeichen ein.') : (items.length ? items.length + ' Suchergebnisse' : 'Keine passenden Treffer.');
    const groups = new Map();
    let resultId = 0;
    for (const item of items) {
      const url = new URL(item.url,location.href);
      if (url.origin !== location.origin || !Object.hasOwn(labels,item.type)) continue;
      const key = recent ? 'recent' : item.type;
      if (!groups.has(key)) {
        const group = document.createElement('div');
        group.setAttribute('role','group');
        if (!recent) {
          const heading = document.createElement('h3');
          heading.textContent = labels[key];
          heading.id = 'rmd-search-group-' + key;
          group.setAttribute('aria-labelledby',heading.id);
          group.append(heading);
        }
        results.append(group);
        groups.set(key,group);
      }
      const link = document.createElement('a');
      link.href = url;
      link.id = 'rmd-search-result-' + resultId++;
      link.role = 'option';
      link.tabIndex = -1;
      link.setAttribute('aria-selected','false');
      link.addEventListener('click', () => remember(item));
      const icon = document.createElement('i');
      icon.className = 'icon-' + icons[item.type];
      icon.setAttribute('aria-hidden','true');
      let imageUrl = null;
      if (item.image) {
        const path = new URL(item.image,location.href);
        if (path.origin === location.origin) imageUrl = path;
      }
      if (imageUrl) {
        const img = document.createElement('img');
        img.alt = '';
        img.src = imageUrl;
        img.onerror = () => img.replaceWith(icon);
        link.append(img);
      } else {
        link.append(icon);
      }
      const copy = document.createElement('span');
      const title = document.createElement('strong');
      title.textContent = item.label;
      copy.append(title);
      if (item.meta || item.status) {
        const meta = document.createElement('small');
        meta.textContent = [item.meta, item.status].filter(Boolean).join(' · ');
        copy.append(meta);
      }
      link.append(copy);
      groups.get(key).append(link);
    }
  }

  function search(page = 1) {
    pageNumber = page;
    const current = ++generation;
    clearTimeout(timer);
    pending?.abort();
    const query = input.value.trim();
    if ([...query].length < 2) {
      render(history(), true);
      return;
    }
    results.replaceChildren();
    input.removeAttribute('aria-activedescendant');
    input.setAttribute('aria-expanded','false');
    status.textContent = 'Suche läuft …';
    paging.hidden = true;
    timer = setTimeout(async () => {
      pending = new AbortController();
      try {
        const response = await fetch(dialog.dataset.root + '/global-search-ajax.php?' + new URLSearchParams({query,scope:'header',p:page}), {
          credentials:'same-origin', cache:'no-store', signal:pending.signal
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.error);
        if (current === generation && dialog.open) render(data.items, false, data.more);
      } catch (error) {
        if (current === generation && error.name !== 'AbortError') status.textContent = 'Suche derzeit nicht verfügbar. Bitte erneut versuchen.';
      }
    }, 250);
  }
  function open() {
    if (!dialog.open) dialog.showModal();
    input.focus();
    input.select();
    search();
  }
  trigger?.addEventListener('click', open);
  dialog.querySelector('[data-rmd-search-close]').onclick = () => dialog.close();
  dialog.addEventListener('close', () => {
    ++generation;
    clearTimeout(timer);
    pending?.abort();
    trigger?.focus();
  });
  input.addEventListener('input', () => search());
  input.addEventListener('keydown', event => {
    if (event.key === 'Escape') {
      event.preventDefault();
      event.stopPropagation();
      dialog.close();
      return;
    }
    const links = [...results.querySelectorAll('[role=option]')];
    if (!links.length) return;
    if (event.key === 'Enter') {
      event.preventDefault();
      links[Math.max(0,index)].click();
      return;
    }
    if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
    event.preventDefault();
    index = event.key === 'ArrowDown' ? (index + 1) % links.length : (index <= 0 ? links.length - 1 : index - 1);
    links.forEach((link, at) => link.setAttribute('aria-selected', String(at === index)));
    input.setAttribute('aria-activedescendant', links[index].id);
    links[index].scrollIntoView({block:'nearest'});
  });
  document.addEventListener('keydown', event => {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
      event.preventDefault();
      open();
    }
  });
})();
