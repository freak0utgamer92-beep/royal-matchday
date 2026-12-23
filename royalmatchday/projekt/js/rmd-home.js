(() => {
  'use strict';
  const dashboard = document.querySelector('.hd3-dashboard');
  if (!dashboard) return;
  const root = dashboard.dataset.root;
  const manager = Number(dashboard.dataset.managerId);
  const preferences = document.querySelector('[data-rmd-customize]');
  let csrf = '';
  async function request(payload) {
    const options = {credentials: 'same-origin', cache: 'no-store'};
    if (payload) {
      options.method = 'POST';
      options.body = new URLSearchParams({...payload, csrf});
    }
    const response = await fetch(root + '/rmd-dashboard.php', options);
    const data = await response.json();
    if (!response.ok) throw new Error(data.error);
    if (data.csrf) csrf = data.csrf;
    return data;
  }

  if (preferences) {
    const names = {
      calendar: 'Kalender', hero: 'Titelnews', next: 'Nächstes Spiel', last: 'Letztes Spiel',
      quick: 'Schnellzugriff', score: 'FMscore', chat: 'Community-Chat', social: 'Social Feed',
      forum: 'Forum', news: 'News aus der Spielwelt', stats: 'Community-Statistik'
    };
    const options = preferences.querySelector('[data-rmd-widget-options]');
    const status = preferences.querySelector('[data-rmd-preference-status]');
    const reset = preferences.querySelector('[data-rmd-reset]');
    const controls = new Map();
    let saved = JSON.parse(dashboard.dataset.hiddenWidgets || '[]');
    function apply(hidden) {
      for (const [id, checkbox] of controls) {
        checkbox.checked = !hidden.includes(id);
        dashboard.querySelectorAll('[data-rmd-widget="' + id + '"]').forEach(widget => {
          widget.hidden = !checkbox.checked;
        });
      }
      status.textContent = (controls.size - hidden.length) + ' von ' + controls.size + ' Bereichen aktiviert';
    }
    function busy(value) {
      reset.disabled = value;
      controls.forEach(input => { input.disabled = value; });
    }
    async function save(hidden) {
      busy(true);
      try {
        saved = (await request({hidden: JSON.stringify(hidden)})).hidden;
        apply(saved);
        return true;
      } catch (error) {
        apply(saved);
        status.textContent = error.message || 'Speichern fehlgeschlagen.';
        return false;
      } finally {
        busy(false);
      }
    }
    for (const [id, name] of Object.entries(names)) {
      const input = document.createElement('input');
      input.type = 'checkbox';
      controls.set(id, input);
      const label = document.createElement('label');
      label.append(input, name);
      options.append(label);
    }
    options.onchange = () => save([...controls].filter(([, input]) => !input.checked).map(([id]) => id));
    reset.onclick = () => save([]);
    apply(saved);
    busy(true);
    request().then(async data => {
      if (data.hidden !== null) {
        saved = data.hidden;
        apply(saved);
        return;
      }
      let legacy;
      try { legacy = JSON.parse(localStorage.getItem('konzept-fm-dashboard-' + manager)); } catch {}
      const mapping = {'Forum':'forum','Community-Statistik':'stats','Social Feed':'social','Neuigkeiten und Liga-News':'news'};
      const migrated = Array.isArray(legacy?.hidden) ? legacy.hidden.map(name => mapping[name]).filter(Boolean) : [];
      if (migrated.length) await save(migrated);
    }).catch(error => { status.textContent = error.message || 'Einstellungen konnten nicht geladen werden.'; })
      .finally(() => busy(!csrf));
  }

  const slot = dashboard.querySelector('[data-rmd-spotlight-slot]');
  let stopSpotlight = () => {};
  function initSpotlight() {
    const spotlight = slot?.querySelector('[data-rmd-spotlights]');
    if (!spotlight) return () => {};
    const slides = [...spotlight.querySelectorAll('[data-rmd-spotlight]')];
    const buttons = [...spotlight.querySelectorAll('[data-rmd-spotlight-index]')];
    let active = 0;
    const clockOffset = Number(spotlight.dataset.serverNow) - Date.now() / 1000;
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    function refresh() {
      const now = Math.floor(Date.now() / 1000 + clockOffset);
      const visible = slides.map((slide, index) => {
        const expiry = Number(slide.dataset.expiry);
        const eligible = !slide.dataset.dismissed && (!expiry || expiry > now);
        if (buttons[index]) buttons[index].hidden = !eligible;
        const countdown = slide.querySelector('[data-rmd-countdown]');
        if (countdown) {
          const minutes = Math.max(0, Math.ceil((Number(countdown.dataset.rmdCountdown) - now) / 60));
          countdown.textContent = Math.floor(minutes / 60) + ' Std. ' + (minutes % 60) + ' Min.';
        }
        return eligible ? index : -1;
      }).filter(index => index >= 0);
      spotlight.hidden = !visible.length;
      if (!visible.includes(active)) active = visible[0];
      slides.forEach((slide, index) => { slide.hidden = index !== active; });
      buttons.forEach((button, index) => { button.setAttribute('aria-pressed', String(index === active)); });
      const nav = spotlight.querySelector('nav');
      if (nav) nav.hidden = visible.length < 2;
      return visible;
    }
    buttons.forEach((button, index) => { button.onclick = () => { active = index; refresh(); }; });
    spotlight.addEventListener('click', async event => {
      const button = event.target.closest('[data-rmd-dismiss]');
      if (!button) return;
      button.disabled = true;
      try {
        if (!csrf) await request();
        await request({action: 'dismiss', id: button.dataset.rmdDismiss});
        button.closest('article').dataset.dismissed = '1';
        refresh();
        pollSpotlight();
      } catch (error) {
        button.disabled = false;
        button.textContent = 'Erneut versuchen';
        button.title = error.message;
      }
    });
    refresh();
    const rotate = setInterval(() => {
      const visible = refresh();
      if (visible.length < 2 || document.hidden || reducedMotion.matches || spotlight.matches(':hover, :focus-within') || slides[active].dataset.urgent === '1') return;
      active = visible[(visible.indexOf(active) + 1) % visible.length];
      refresh();
    }, 15000);
    return () => clearInterval(rotate);
  }
  let spotlightLoading = false;
  async function pollSpotlight() {
    if (!slot || !manager || document.hidden || spotlightLoading || slot.matches(':focus-within')) return;
    spotlightLoading = true;
    try {
      const response = await fetch(root+'/rmd-dashboard.php?'+new URLSearchParams({action:'spotlight',version:slot.dataset.version}),{credentials:'same-origin',cache:'no-store'});
      if (!response.ok) return;
      const data = await response.json();
      if (!data.changed || slot.matches(':focus-within')) return;
      stopSpotlight();
      slot.innerHTML = data.html || '';
      slot.dataset.version = data.version;
      stopSpotlight = initSpotlight();
    } catch {
      // Continue showing the valid server-rendered content until the next poll.
    } finally { spotlightLoading = false; }
  }
  stopSpotlight = initSpotlight();
  if (manager && slot) setInterval(pollSpotlight,45000);

  const news = dashboard.querySelector('[data-rmd-news]');
  news?.addEventListener('click', event => {
    const tab = event.target.closest('[data-news-tab]');
    if (!tab) return;
    const category = tab.dataset.newsTab;
    let displayed = 0;
    news.querySelectorAll('[data-news-tab]').forEach(button => { button.setAttribute('aria-pressed', String(button === tab)); });
    news.querySelectorAll('[data-news-category]').forEach(row => {
      row.hidden = !((category === 'all' || row.dataset.newsCategory === category) && displayed++ < 4);
    });
    news.querySelector('[data-news-empty]').hidden = displayed > 0;
  });

  const score = dashboard.querySelector('[data-rmd-score]');
  if (!manager || !score) return;
  const results = score.querySelector('[data-score-results]');
  const draws = score.querySelector('[data-score-draws]');
  const formatTime = new Intl.DateTimeFormat('de-DE', {hour: '2-digit', minute: '2-digit'});
  const tabs = score.querySelectorAll('[data-score-tab]');
  const todayGroup = score.querySelector('[data-score-today-tabs]');
  if (!todayGroup) return;
  const todayTabs = todayGroup.querySelectorAll('[data-score-today-tab]');
  const rotation = score.querySelector('[data-score-rotation]');
  const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
  const formatDate = new Intl.DateTimeFormat('de-DE', {day: '2-digit', month: '2-digit'});
  const empty = {
    live: 'Derzeit läuft kein Spiel.',
    'today-upcoming': 'Heute stehen keine weiteren Spiele an.',
    'today-results': 'Heute gibt es noch keine Ergebnisse.',
    tomorrow: 'Morgen sind keine Spiele angesetzt.'
  };
  const todayViews = [...todayTabs].map(tab => tab.dataset.scoreTodayTab);
  const views = [...tabs].flatMap(tab => tab.dataset.scoreTab === 'today' ? todayViews : [tab.dataset.scoreTab]);
  let todayView = todayViews[0];
  let selected = todayView;
  let lists;
  let paused = reducedMotion.matches;
  let rotationTimer;
  let sequence = 0;
  let timer;
  let source;
  let scoreVersion = '';
  const node = (tag, value, className) => {
    const element = document.createElement(tag);
    if (value) element.textContent = value;
    if (className) element.className = className;
    return element;
  };
  function team(name, picture) {
    const row = node('span', '', 'rmd-score-team');
    if (picture) {
      const img = node('img');
      img.src = root + '/uploads/club/' + encodeURIComponent(picture);
      img.alt = '';
      img.loading = 'lazy';
      row.append(img);
    }
    row.append(node('span', name));
    return row;
  }
  function draw(match) {
    const live = match.status === 'live';
    const youth = String(match.id).startsWith('y');
    const link = node('a', '', 'rmd-score-result');
    const url = new URL(youth ? score.dataset.youthUrl : score.dataset.matchUrl, location.href);
    url.searchParams.set('id', String(match.id).replace(/^y/, ''));
    link.href = url;
    const title = node('small', '', 'rmd-score-meta');
    const competition = match.competition;
    if (competition.logo) {
      const img = node('img');
      img.src = root + '/uploads/' + (competition.kind === 'cup' ? 'cup' : 'league') + '/' + encodeURIComponent(competition.logo);
      img.alt = '';
      img.loading = 'lazy';
      title.append(img);
    }
    const kickoff = new Date(match.timestamp * 1000);
    const label = live ? match.minute + '′ Live' : (match.status === 'finished' ? 'Beendet' : 'Anstoß');
    title.append(node('span', competition.name));
    const fixture = node('span', '', 'rmd-score-fixture');
    const result = match.home_goals == null || match.away_goals == null ? '–' : match.home_goals + ' : ' + match.away_goals;
    fixture.append(team(match.home_name, match.home_picture), node('strong', result), team(match.away_name, match.away_picture));
    const status = node('b', label, 'rmd-score-status' + (live ? ' is-live' : ''));
    if (!live) {
      const date = node('time', formatDate.format(kickoff) + ' · ' + formatTime.format(kickoff));
      date.dateTime = kickoff.toISOString();
      status.append(date);
    }
    link.append(title, fixture, status);
    return link;
  }
  function render() {
    const isToday = todayViews.includes(selected);
    if (isToday) todayView = selected;
    tabs.forEach(tab => tab.setAttribute('aria-pressed', String(tab.dataset.scoreTab === (isToday ? 'today' : selected))));
    todayGroup.hidden = !isToday;
    todayTabs.forEach(tab => tab.setAttribute('aria-pressed', String(tab.dataset.scoreTodayTab === todayView)));
    if (!lists) return;
    const focusedMatch = results.contains(document.activeElement) && document.activeElement.href;
    const matches = lists[selected];
    results.replaceChildren(...(matches.length ? matches.map(draw) : [node('p',empty[selected],'hd3-empty rmd-score-empty')]));
    if (focusedMatch) [...results.querySelectorAll('a')].find(link => link.href === focusedMatch)?.focus({preventScroll:true});
  }
  function availableViews() {
    return views.filter(view => lists?.[view].length);
  }
  function scheduleRotation() {
    clearInterval(rotationTimer);
    const available = availableViews();
    rotation.hidden = available.length < 2;
    rotation.textContent = paused ? 'Automatik fortsetzen' : 'Automatik pausieren';
    if (paused || rotation.hidden) return;
    rotationTimer = setInterval(() => {
      if (score.hidden || document.hidden || score.matches(':hover') || score.contains(document.activeElement)) return;
      selected = available[(available.indexOf(selected) + 1) % available.length];
      render();
    }, 15000);
  }
  async function load() {
    clearTimeout(timer);
    if (score.hidden || document.hidden) { timer = setTimeout(load, 60000); return; }
    const id = ++sequence;
    source?.abort();
    source = new AbortController();
    try {
      const data = await fetch(root + '/fmpad.php?' + new URLSearchParams({action:'dashboard-score', tab:'day-tabs', version:scoreVersion}), {
        credentials: 'same-origin', signal: source.signal
      }).then(response => response.json());
      if (id !== sequence) return;
      if (!data.ok) throw new Error(data.error);
      const liveCount = dashboard.querySelector('[data-rmd-live-count]');
      if (liveCount) liveCount.textContent = data.live_count;
      scoreVersion = data.version;
      if (data.lists) {
        const firstLoad = !lists;
        const previousAvailability = availableViews().join(',');
        const previous = lists?.[selected];
        lists = data.lists;
        if (firstLoad && !manualSelection) {
          const available = availableViews();
          todayView = todayViews.find(view => available.includes(view)) || todayView;
          selected = available[0] || todayView;
        }
        if (firstLoad || JSON.stringify(previous) !== JSON.stringify(lists[selected])) render();
        if (firstLoad || previousAvailability !== availableViews().join(',')) scheduleRotation();
        draws.replaceChildren(...(data.draws||[]).map(show=>{
          const a = node('a',(show.status==='live'?'fmTV Live':'fmTV · '+formatTime.format(show.scheduled_at*1000))+' · '+show.competition+' · '+show.round_name,'rmd-fmtv');
          const link = new URL(score.dataset.fmtvUrl,location.href);
          link.searchParams.set('fmtv',show.id);
          a.href = link;
          a.dataset.fmtvShow = show.id;
          return a;
        }));
      }
    } catch (error) {
      if (error.name === 'AbortError' || id !== sequence) return;
      scoreVersion = '';
      if (!lists) results.replaceChildren(node('p', error.message || 'FMscore ist derzeit nicht verfügbar.', 'hd3-empty'));
    }
    if (id === sequence) timer = setTimeout(load, 30000);
  }
  let manualSelection = false;
  function selectView(view) {
    manualSelection = true;
    selected = view;
    render();
    scheduleRotation();
  }
  tabs.forEach(tab => {
    tab.onclick = () => selectView(tab.dataset.scoreTab === 'today' ? todayView : tab.dataset.scoreTab);
  });
  todayTabs.forEach(tab => {
    tab.onclick = () => selectView(tab.dataset.scoreTodayTab);
  });
  rotation.onclick = () => {
    paused = !paused;
    scheduleRotation();
  };
  reducedMotion.addEventListener('change', event => {
    paused = event.matches;
    scheduleRotation();
  });
  document.addEventListener('visibilitychange', () => { if (!document.hidden) load(); });
  new MutationObserver(() => { if (!score.hidden) load(); }).observe(score, {attributes:true,attributeFilter:['hidden']});
  load();
})();
