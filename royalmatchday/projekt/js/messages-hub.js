(() => {
  'use strict';
  const mailbox = () => document.querySelector('[data-mailbox]');
  const scrollPane = () => mailbox()?.querySelector('[data-mail-scroll]');
  const root = mailbox();
  if (!root) return;
  const draftKey = 'royal-matchday-mail-draft:' + root.dataset.user;
  const compose = document.getElementById('composeMessage');
  const narrow = matchMedia('(max-width: 760px)');
  let pending;
  const draftFields = ['nick','subject','msgcontent','reply_to','reference'];
  const draftUrl = root.dataset.mailDraftUrl;
  let serverDraft = JSON.parse(root.dataset.mailDraftState || '{}');
  let draftTimer;
  let pendingDraft;
  let draftConflict = false;
  let draftChain = Promise.resolve();

  function syncDraft(fields, clear = false) {
    if (!draftUrl) return;
    draftChain = draftChain.then(async () => {
      if (draftConflict) return;
      const body = new URLSearchParams({...fields,operation:'draft',revision:String(serverDraft.revision || 0)});
      body.set('mailbox_csrf', root.dataset.mailReadToken);
      if (clear) body.set('clear','1');
      const response = await fetch(draftUrl,{method:'POST',body,keepalive:true});
      if (!response.ok) throw new Error('Entwurf konnte nicht gespeichert werden.');
      const state = await response.json();
      serverDraft = state;
      if (!state.saved) { draftConflict = true; throw new Error('Der Entwurf wurde in einem anderen Fenster geändert. Bitte öffne den Entwurf erneut.'); }
      try { localStorage.removeItem(draftKey); } catch {}
      updateDraftLink();
      const status = compose.querySelector('[data-draft-status]');
      status.textContent = clear ? '' : 'Entwurf gespeichert.';
      status.hidden = clear;
    }).catch(error => {
      const status = compose.querySelector('[data-draft-status]');
      status.textContent = error.message;
      status.hidden = false;
    });
  }

  function feedback(text) {
    const status = mailbox()?.querySelector('[data-mail-feedback]');
    if (!status) return;
    status.textContent = text;
    status.hidden = !text;
  }

  async function navigate(href, {push = true, keepScroll = false, quiet = false} = {}) {
    const url = new URL(href, location.href);
    if (url.origin !== location.origin) return;
    pending?.abort();
    const request = new AbortController();
    pending = request;
    const old = mailbox();
    const scroll = keepScroll ? scrollPane()?.scrollTop : 0;
    if (!quiet) old.setAttribute('aria-busy', 'true');
    try {
      const headers = {};
      if (url.searchParams.has('mid') && old.dataset.mailReadToken) headers['X-Mailbox-Read'] = old.dataset.mailReadToken;
      const response = await fetch(url, {signal: request.signal, credentials: 'same-origin', headers});
      if (!response.ok) throw new Error('Das Postfach ist vorübergehend nicht erreichbar.');
      const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
      const next = doc.querySelector('[data-mailbox]');
      if (!next) {
        if (!quiet) location.assign(url);
        return;
      }
      if (request !== pending) return;
      const selected = old.querySelector('a[data-mail-id].selected')?.dataset.mailId;
      if (quiet && old.dataset.mobileDetail === '1' && selected !== next.querySelector('a[data-mail-id].selected')?.dataset.mailId) return;
      if (quiet && (compose && !compose.hidden || old.querySelector('.clubmail-message-check:checked') || old.contains(document.activeElement))) return;
      next.classList.toggle('folders-collapsed',old.classList.contains('folders-collapsed'));
      if (next.classList.contains('folders-collapsed')) next.querySelector('[data-mail-collapse]')?.setAttribute('aria-expanded','false');
      old.replaceWith(next);
      if (push && url.href !== location.href) history.pushState({mailbox:true}, '', url);
      if (scrollPane()) scrollPane().scrollTop = scroll;
      const badgeHost = document.querySelector('[data-ajaxblock=message-navbar-badge]');
      const unread = next.querySelector('.clubmail-hero__stats b')?.textContent;
      if (badgeHost && unread !== undefined) {
        const badge = document.createElement('span');
        badge.className = 'wst-home-icon__badge';
        badge.textContent = unread;
        badgeHost.replaceChildren(...(Number(unread) > 0 ? [badge] : []));
      }
      restoreCategoryGroups();
      updateNavigation(); updateDraftLink();
      if (!quiet && narrow.matches && next.dataset.mobileDetail === '1') next.querySelector('[data-mail-back]')?.focus();
    } catch (error) {
      if (error.name !== 'AbortError' && !quiet) feedback('Das Postfach konnte nicht aktualisiert werden.');
    } finally {
      if (request === pending) {
        pending = null;
        mailbox()?.removeAttribute('aria-busy');
      }
    }
  }

  function updateNavigation() {
    const links = [...mailbox().querySelectorAll('[data-mail-id]')];
    const position = links.findIndex(link => link.classList.contains('selected'));
    for (const button of mailbox().querySelectorAll('[data-mail-step]')) {
      button.disabled = position < 0 || !links[position + Number(button.dataset.mailStep)];
    }
  }

  function selection() {
    const form = mailbox().querySelector('[data-mail-bulk]');
    if (!form) return;
    const checks = [...mailbox().querySelectorAll('.clubmail-message-check')];
    const checked = checks.filter(check => check.checked).map(check => check.value);
    const selectAll = form.querySelector('[data-mail-select-all]');
    form.elements.ids.value = checked.join(',');
    selectAll.checked = checked.length > 0 && checked.length === checks.length;
    selectAll.indeterminate = checked.length > 0 && checked.length < checks.length;
    for (const button of form.querySelectorAll('[data-mail-needs-selection]')) button.disabled = !checked.length;
  }

  function updateDraftLink() {
    const link = mailbox()?.querySelector('[data-mail-draft]');
    try { if (link) link.hidden = !serverDraft.fields && !localStorage.getItem(draftKey); } catch {}
  }

  function paintReference(form) {
    const kind = form.querySelector('[data-mail-reference-kind]');
    if (!kind) return;
    const [type,id] = (form.elements.reference.value || ':').split(':');
    kind.value = type;
    form.querySelector('[data-mail-reference-id]').value = id;
  }

  function localDraft(restore) {
    const form = compose?.querySelector('form');
    if (!form) return;
    const names = draftFields;
    try {
      if (restore) {
        const local = JSON.parse(localStorage.getItem(draftKey) || 'null');
        const draft = draftConflict ? (serverDraft.fields || {}) : (local || serverDraft.fields || {});
        draftConflict = false;
        for (const name of names) if (form.elements[name]) form.elements[name].value = draft[name] || '';
        paintReference(form);
      } else {
        const draft = Object.fromEntries(names.map(name => [name, form.elements[name]?.value || '']));
        if (names.some(name => draft[name])) localStorage.setItem(draftKey, JSON.stringify(draft));
        else localStorage.removeItem(draftKey);
        updateDraftLink();
        clearTimeout(draftTimer);
        if (draftUrl) {
          pendingDraft = draft;
          draftTimer = setTimeout(flushDraft,350);
        }
      }
    } catch {}
  }

  function flushDraft() {
    clearTimeout(draftTimer);
    if (!pendingDraft) return;
    const fields = pendingDraft;
    pendingDraft = null;
    syncDraft(fields);
  }

  document.addEventListener('click', event => {
    const trigger = event.target.closest('.clubmail-compose-trigger');
    if (trigger && compose) {
      event.preventDefault();
      compose.hidden = false;
      if (trigger.hasAttribute('data-mail-draft')) {
        localDraft(true);
      } else {
        const params = new URLSearchParams(trigger.dataset.mailComposeQuery || '');
        for (const key of draftFields) {
          const field = compose.querySelector('form').elements[key];
          if (field) field.value = params.get(key) || '';
        }
        paintReference(compose.querySelector('form'));
      }
      compose.querySelector('#modalmessages').textContent = '';
      compose.querySelector('[data-mail-preview-area]').hidden = true;
      compose.scrollIntoView({block:'nearest'});
      compose.querySelector('input[name=nick]')?.focus({preventScroll:true});
      return;
    }
    const formatting = event.target.closest('[data-mail-format]');
    if (formatting && compose) {
      const input = compose.querySelector('[name=msgcontent]');
      const {selectionStart:start,selectionEnd:end} = input;
      const token = formatting.dataset.mailFormat;
      const value = input.value.slice(start,end);
      const replacement = token === '- ' ? (start > 0 && input.value[start-1] !== '\n' ? '\n' : '') + token + value.replaceAll('\n','\n- ')
        : token === '🙂' ? token : token + value + token;
      if (input.value.length + replacement.length - value.length <= 1024) {
        input.setRangeText(replacement,start,end,'end');
        input.dispatchEvent(new Event('input',{bubbles:true}));
      }
      input.focus();
      return;
    }
    if (event.target.closest('[data-mail-preview]') && compose) {
      const preview = compose.querySelector('[data-mail-preview-area]');
      const fields = compose.querySelector('form').elements;
      preview.textContent = [fields.subject.value,fields.msgcontent.value].join('\n\n');
      preview.hidden = !preview.hidden;
      return;
    }
    if (event.target.closest('[data-clubmail-compose-close]')) {
      flushDraft();
      compose.hidden = true;
      return;
    }
    const box = mailbox();
    if (!box?.contains(event.target)) return;
    const link = event.target.closest('a[data-mail-nav], .clubmail-list__items .pagination a');
    if (link && !event.ctrlKey && !event.altKey && !event.metaKey && !event.shiftKey && event.button === 0) {
      event.preventDefault();
      navigate(link.href, {keepScroll:Boolean(link.dataset.mailId)});
      return;
    }
    const collapse = event.target.closest('[data-mail-collapse]');
    if (collapse) {
      const hidden = box.classList.toggle('folders-collapsed');
      collapse.setAttribute('aria-expanded',String(!hidden));
      collapse.setAttribute('aria-label',hidden?'Ordnernavigation anzeigen':'Ordnernavigation einklappen');
    }
    const folders = event.target.closest('[data-mail-folders]');
    if (folders) {
      const open = box.classList.toggle('folders-open');
      folders.setAttribute('aria-expanded', String(open));
    }
    if (event.target.closest('[data-mail-back]')) {
      box.dataset.mobileDetail = '0';
      const url = new URL(location.href);
      url.searchParams.delete('mid');
      url.searchParams.delete('omid');
      history.replaceState({mailbox:true}, '', url);
      box.querySelector('a[data-mail-id].selected')?.focus({preventScroll:true});
    }
    if (event.target.closest('[data-mail-refresh]')) navigate(location.href, {push:false, keepScroll:true});
    const step = event.target.closest('[data-mail-step]');
    if (step) {
      const list = [...box.querySelectorAll('[data-mail-id]')];
      const index = list.findIndex(item => item.classList.contains('selected'));
      if (index >= 0 && list[index + Number(step.dataset.mailStep)]) {
        navigate(list[index + Number(step.dataset.mailStep)].href, {keepScroll:true});
      }
    }
  });

  document.addEventListener('input', event => {
    if (!compose?.contains(event.target)) return;
    if (event.target.matches('[data-mail-reference-kind], [data-mail-reference-id]')) {
      const form = event.target.form;
      const kind = form.querySelector('[data-mail-reference-kind]').value;
      const id = form.querySelector('[data-mail-reference-id]').value;
      form.elements.reference.value = kind && id ? kind + ':' + id : '';
    }
    localDraft(false);
  });

  document.addEventListener('change', event => {
    const control = event.target;
    if (control.matches('[data-mail-select-all]')) {
      for (const check of mailbox().querySelectorAll('.clubmail-message-check')) check.checked = control.checked;
      selection();
    }
    if (control.matches('.clubmail-message-check')) selection();
    if (control.matches('[data-mail-sort]')) {
      const url = new URL(location.href);
      for (const key of ['pageno','mid','omid']) url.searchParams.delete(key);
      url.searchParams.set('sort', control.value);
      navigate(url);
    }
  });

  document.addEventListener('submit', async event => {
    const form = event.target;
    if (form.matches('[data-mail-compose]')) {
      event.preventDefault();
      if (form.dataset.sending) return;
      form.dataset.sending = '1';
      const note = compose.querySelector('#modalmessages');
      const submit = form.querySelector('button[type=submit]');
      submit.disabled = true;
      try {
        const response = await fetch(form.action,{method:'POST',body:new FormData(form),credentials:'same-origin'});
        if (!response.ok) throw new Error('Die Nachricht konnte nicht gesendet werden.');
        const doc = new DOMParser().parseFromString(await response.text(),'text/html');
        const alert = doc.querySelector('#messages .alert');
        if (!alert) throw new Error('Die Nachricht konnte nicht gesendet werden.');
        note.textContent = alert.textContent.trim();
        if (alert.classList.contains('alert-success')) {
          for (const key of draftFields) {
            if (form.elements[key]) form.elements[key].value = '';
          }
          paintReference(form);
          clearTimeout(draftTimer);
          pendingDraft = null;
          try { localStorage.removeItem(draftKey); } catch {}
          syncDraft({},true);
          updateDraftLink();
          navigate(location.href,{push:false,keepScroll:true});
        }
      } catch (error) {
        note.textContent = error.message;
      } finally {
        submit.disabled = false;
        delete form.dataset.sending;
      }
      return;
    }
    if (form.matches('[data-mail-search]')) {
      event.preventDefault();
      const url = new URL(form.action, location.href);
      const params = new URLSearchParams(new FormData(form));
      for (const [key,value] of [...params]) if (!value) params.delete(key);
      url.search = params;
      navigate(url);
      return;
    }
    if (!form.matches('[data-mail-bulk], [data-mail-single], [data-mail-preferences], [data-mail-moderation]')) return;
    event.preventDefault();
    const operation = event.submitter?.value;
    if (!operation || form.dataset.sending) return;
    const data = new FormData(form);
    data.set('operation', operation);
    if (!['read-all','preferences'].includes(operation) && !data.get('ids')) return;
    form.dataset.sending = '1';
    try {
      const response = await fetch(form.action, {method:'POST', body:data, credentials:'same-origin'});
      if (!response.ok) throw new Error('Postfachaktion fehlgeschlagen');
      const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
      if (!doc.querySelector('[data-mailbox]') || doc.querySelector('#messages .alert-error, #messages .alert-danger')) {
        throw new Error('Postfachaktion fehlgeschlagen');
      }
      const url = new URL(location.href);
      if (['unread', 'trash', 'archive', 'restore'].includes(operation)) {
        url.searchParams.delete('mid');
        url.searchParams.delete('omid');
      }
      await navigate(url, {keepScroll:true});
      if (operation === 'preferences') feedback('Nachrichteneinstellungen gespeichert.');
      if (operation === 'report') feedback('Nachricht zur Prüfung gemeldet.');
      if (operation === 'block') feedback('Absender blockiert.');
    } catch {
      feedback('Die Postfachaktion konnte nicht ausgeführt werden.');
    } finally {
      delete form.dataset.sending;
    }
  });

  if (compose) {
    const params = new URLSearchParams(location.search);
    if (params.get('nick')) {
      compose.querySelector('form').elements.nick.value = params.get('nick');
      compose.hidden = false;
    }
  }
  if (location.search.includes('mid=') && root.querySelector('[data-mail-unread]')) {
    navigate(location.href,{push:false,keepScroll:true,quiet:true});
  }
  addEventListener('popstate', () => navigate(location.href, {push:false}));
  function restoreCategoryGroups() {
    for (const group of mailbox()?.querySelectorAll('[data-mail-category-group]') || []) {
      const key = 'rmd-mail-category:' + root.dataset.user + ':' + group.dataset.mailCategoryGroup;
      try {
        if (!group.hasAttribute('data-mail-category-active')) group.open = localStorage.getItem(key) === '1';
        group.addEventListener('toggle', () => localStorage.setItem(key, group.open ? '1' : '0'));
      } catch {}
    }
  }

  restoreCategoryGroups();
  updateNavigation(); updateDraftLink();
  setInterval(() => {
    if (!document.hidden && !pending && mailbox() && !mailbox().contains(document.activeElement)) {
      navigate(location.href, {push:false, keepScroll:true, quiet:true});
    }
  }, 90000);
})();

