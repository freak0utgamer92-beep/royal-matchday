(function () {
  'use strict';

  function ready(callback) {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', callback);
    else callback();
  }

  ready(function () {
    var root = document.querySelector('.smr');
    if (!root) return;

    var cards = Array.prototype.slice.call(root.querySelectorAll('.smr-card'));
    var activeCard = null;
    var activeGroup = '';
    var controls = {
      position: root.querySelector('#smr-position'),
      area: root.querySelector('#smr-area'),
      nationality: root.querySelector('#smr-nationality'),
      contract: root.querySelector('#smr-contract'),
      specialization: root.querySelector('#smr-specialization'),
      search: root.querySelector('#smr-search')
    };
    var countNode = root.querySelector('#smr-count');
    var emptyNode = root.querySelector('#smr-empty');
    var currency = root.getAttribute('data-currency') || '€';
    var marked = loadMarked();

    function normal(value) { return String(value || '').toLocaleLowerCase('de-DE').trim(); }
    function money(value) { return new Intl.NumberFormat('de-DE', { maximumFractionDigits: 0 }).format(Number(value) || 0) + ' ' + currency; }
    function loadMarked() {
      try { var value = JSON.parse(localStorage.getItem('ftg_staff_roster_marked') || '[]'); return Array.isArray(value) ? value.map(String) : []; }
      catch (error) { return []; }
    }
    function saveMarked() { try { localStorage.setItem('ftg_staff_roster_marked', JSON.stringify(marked)); } catch (error) {} }

    function matches(card) {
      var data = card.dataset;
      var requestedContract = controls.contract.value;
      var contractMatches = !requestedContract || (requestedContract === '3' ? Number(data.contract) >= 3 : data.contract === requestedContract);
      var search = normal(controls.search.value);
      var haystack = normal([data.name, data.nationality, data.positionLabel, data.specialization, data.personality, data.region].join(' '));
      return (!activeGroup || data.group === activeGroup) &&
        (!controls.area.value || data.group === controls.area.value) &&
        (!controls.position.value || data.position === controls.position.value) &&
        (!controls.nationality.value || data.nationality === controls.nationality.value) &&
        (!controls.specialization.value || data.specialization === controls.specialization.value) &&
        contractMatches && (!search || haystack.indexOf(search) !== -1);
    }

    function filter() {
      var visible = cards.filter(matches);
      cards.forEach(function (card) { card.hidden = visible.indexOf(card) === -1; });
      countNode.textContent = visible.length;
      emptyNode.hidden = visible.length !== 0;
      if (visible.length && (!activeCard || activeCard.hidden)) select(visible[0]);
      if (!visible.length) clearDetail();
    }

    function select(card) {
      if (!card) return;
      activeCard = card;
      cards.forEach(function (item) { item.classList.toggle('is-selected', item === card); });
      var data = card.dataset;
      var portrait = root.querySelector('#smr-detail-portrait');
      portrait.className = 'smr-detail-portrait smv2-portrait--' + data.portrait;
      root.querySelector('#smr-detail-name').textContent = data.name;
      root.querySelector('#smr-detail-role').textContent = data.positionLabel;
      root.querySelector('#smr-detail-role').className = 'smr-role smr-role--' + data.group;
      root.querySelector('#smr-detail-nationality').textContent = data.nationality + ' · ' + data.region;
      root.querySelector('#smr-detail-meta').textContent = 'Alter: ' + data.age + ' Jahre · ' + data.personality;
      root.querySelector('#smr-detail-strength').textContent = data.strength;
      root.querySelector('#smr-detail-experience').textContent = data.experience;
      root.querySelector('#smr-detail-tactics').textContent = data.tactics;
      root.querySelector('#smr-detail-quality').textContent = data.quality;
      root.querySelector('#smr-detail-specialty').textContent = data.specialization;
      root.querySelector('#smr-detail-contract').textContent = 'Noch ' + data.contract + (data.contract === '1' ? ' Saison' : ' Saisons');
      root.querySelector('#smr-detail-salary').textContent = money(data.salary);

      var effects = root.querySelector('#smr-detail-effects');
      effects.textContent = '';
      var sourceEffects = Array.prototype.slice.call(card.querySelectorAll('.smr-effect-source li'));
      if (!sourceEffects.length) {
        var fallback = document.createElement('li');
        fallback.textContent = 'Für diese Rolle ist noch keine gesonderte Wirkung hinterlegt.';
        effects.appendChild(fallback);
      } else {
        sourceEffects.forEach(function (source) { var item = document.createElement('li'); item.textContent = source.textContent; effects.appendChild(item); });
      }

      var fire = root.querySelector('#smr-fire');
      var note = root.querySelector('#smr-fire-note');
      if (data.dismissDisabled === '1') {
        fire.classList.add('is-disabled');
		fire.disabled = true;
        fire.setAttribute('aria-disabled', 'true');
        note.textContent = 'Diese Position wurde in der laufenden Saison bereits gekündigt.';
      } else {
        fire.classList.remove('is-disabled');
		fire.disabled = false;
        fire.removeAttribute('aria-disabled');
		note.textContent = 'Abfindung bei Kündigung: ' + money(data.dismissCompensation) + '.';
      }
      updateMarked();
    }

    function clearDetail() {
      activeCard = null;
      root.querySelector('#smr-detail-name').textContent = 'Keine Auswahl';
      root.querySelector('#smr-detail-meta').textContent = 'Passe die Filter an.';
      root.querySelector('#smr-detail-effects').innerHTML = '<li>Keine Mitarbeiter in dieser Auswahl.</li>';
      root.querySelector('#smr-fire').classList.add('is-disabled');
	  root.querySelector('#smr-fire').disabled = true;
    }

    function updateMarked() {
      cards.forEach(function (card) {
        var isMarked = marked.indexOf(String(card.dataset.staffId)) !== -1;
        var button = card.querySelector('.smr-favorite');
        button.classList.toggle('is-active', isMarked);
        button.querySelector('i').className = isMarked ? 'icon-star' : 'icon-star-empty';
      });
    }

    cards.forEach(function (card) {
      card.addEventListener('click', function (event) { if (!event.target.closest('.smr-favorite')) select(card); });
      card.addEventListener('keydown', function (event) { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); select(card); } });
      card.querySelector('.smr-details').addEventListener('click', function (event) { event.stopPropagation(); select(card); root.querySelector('.smr-detail').scrollIntoView({ behavior: 'smooth', block: 'nearest' }); });
      card.querySelector('.smr-favorite').addEventListener('click', function (event) {
        event.stopPropagation();
        var id = String(card.dataset.staffId);
        var index = marked.indexOf(id);
        if (index === -1) marked.push(id); else marked.splice(index, 1);
        saveMarked(); updateMarked();
      });
    });

    Array.prototype.slice.call(root.querySelectorAll('[data-roster-group]')).forEach(function (button) {
      button.addEventListener('click', function () {
        activeGroup = button.getAttribute('data-roster-group') || '';
        root.querySelectorAll('[data-roster-group]').forEach(function (item) { item.classList.toggle('is-active', item === button); });
        controls.area.value = activeGroup;
        filter();
      });
    });
    Object.keys(controls).forEach(function (key) { controls[key].addEventListener(key === 'search' ? 'input' : 'change', filter); });
    root.querySelector('#smr-reset').addEventListener('click', function () {
      Object.keys(controls).forEach(function (key) { controls[key].value = ''; });
      activeGroup = '';
      root.querySelectorAll('[data-roster-group]').forEach(function (button, index) { button.classList.toggle('is-active', index === 0); });
      filter();
    });

	root.querySelector('#smr-fire').addEventListener('click', function () {
	  if (!activeCard || activeCard.dataset.dismissDisabled === '1') return;
	  var data = activeCard.dataset;
	  var question = data.name + ' wirklich kündigen?\n\nAbfindung: ' + money(data.dismissCompensation) + '\nDanach gilt eine Einstellungssperre von 24 Stunden.';
	  if (!window.confirm(question)) return;
	  root.querySelector('#smr-fire-position').value = data.position;
	  root.querySelector('#smr-fire-form').submit();
	});

    updateMarked();
    filter();
    var requested = new URLSearchParams(location.search).get('staff');
    if (requested) {
      var target = cards.find(function (card) { return card.dataset.staffId === requested; });
      if (target && !target.hidden) select(target);
    }
  });
})();
