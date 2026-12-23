for (const dropdown of document.querySelectorAll('.rmd-navbar-mail')) {
  const preview = dropdown.querySelector('.rmd-mail-preview');
  if (!preview) continue;
  const results = preview.querySelector('.rmd-mail-preview-list');
  const buttons = [...preview.querySelectorAll('[data-mail-preview-filter]')];
  let filter = 'unread';
  let request;

  async function loadPreview() {
    request?.abort();
    const active = new AbortController();
    request = active;
    results.setAttribute('aria-busy', 'true');
    results.textContent = 'Nachrichten werden geladen …';
    const url = new URL(preview.dataset.source, location.href);
    url.searchParams.set('block', 'message-navbar-preview');
    url.searchParams.set('contentonly', '1');
    url.searchParams.set('mailfilter', filter);
    try {
      const response = await fetch(url, {signal:active.signal, cache:'no-store'});
      if (!response.ok) throw new Error('Vorschau nicht verfügbar');
      const html = new DOMParser().parseFromString(await response.text(), 'text/html');
      const list = html.querySelector('[data-mail-preview-results]');
      if (!list) throw new Error('Vorschau nicht verfügbar');
      if (request === active) {
        results.replaceChildren(list);
        preview.querySelector('.rmd-mail-preview-title').textContent = 'Nachrichten · ' + list.dataset.unread + ' ungelesen';
      }
    } catch (error) {
      if (request === active && error.name !== 'AbortError') results.textContent = 'Vorschau vorübergehend nicht verfügbar.';
    } finally {
      if (request === active) results.removeAttribute('aria-busy');
    }
  }
  dropdown.addEventListener('toggle', () => {
    if (dropdown.open) loadPreview();
    else request?.abort();
  });
  for (const button of buttons) button.addEventListener('click', () => {
    filter = button.dataset.mailPreviewFilter;
    for (const item of buttons) item.setAttribute('aria-pressed', String(item === button));
    loadPreview();
  });
  document.addEventListener('pointerdown', event => {
    if (dropdown.open && !dropdown.contains(event.target)) dropdown.open = false;
  });
  dropdown.addEventListener('keydown', event => {
    if (event.key !== 'Escape' || !dropdown.open) return;
    dropdown.open = false;
    dropdown.querySelector('summary').focus();
  });
}
