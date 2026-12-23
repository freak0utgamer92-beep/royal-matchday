(function () {
  'use strict';

  function ready(callback) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', callback);
    } else {
      callback();
    }
  }

  ready(function () {
    var root = document.querySelector('.smv2');
    if (!root) return;

    var cardsContainer = root.querySelector('#smv2-cards');
    var cards = Array.prototype.slice.call(root.querySelectorAll('.smv2-card'));
    var countNode = root.querySelector('#smv2-result-count');
    var emptyNode = root.querySelector('#smv2-filter-empty');
    var pagesNode = root.querySelector('#smv2-pages');
    var pageSummary = root.querySelector('#smv2-page-summary');
    var currency = root.getAttribute('data-currency') || '€';
    var pageSize = 10;
    var currentPage = 1;
    var activeGroup = '';
    var activeCard = null;
    var controls = {
      search: root.querySelector('#smv2-search'),
      position: root.querySelector('#smv2-position'),
      area: root.querySelector('#smv2-area'),
      nationality: root.querySelector('#smv2-nationality'),
      contract: root.querySelector('#smv2-contract'),
      specialization: root.querySelector('#smv2-specialization'),
      salary: root.querySelector('#smv2-salary'),
      sort: root.querySelector('#smv2-sort')
    };

    var favorites = loadFavorites();

    function loadFavorites() {
      try {
        var stored = JSON.parse(window.localStorage.getItem('ftg_staff_market_favorites') || '[]');
        return Array.isArray(stored) ? stored.map(String) : [];
      } catch (error) {
        return [];
      }
    }

    function saveFavorites() {
      try {
        window.localStorage.setItem('ftg_staff_market_favorites', JSON.stringify(favorites));
      } catch (error) {
        // The market remains usable when browser storage is unavailable.
      }
    }

    function formatMoney(value) {
      return new Intl.NumberFormat('de-DE', { maximumFractionDigits: 0 }).format(Number(value) || 0) + ' ' + currency;
    }

    function normal(value) {
      return String(value || '').toLocaleLowerCase('de-DE').trim();
    }

    function matches(card) {
      var data = card.dataset;
      var query = normal(controls.search.value);
      var haystack = normal([data.name, data.nationality, data.positionLabel, data.specialization, data.personality, data.region].join(' '));
      var selectedContract = controls.contract.value;
      var contractMatches = !selectedContract || (selectedContract === '3' ? Number(data.contract) >= 3 : data.contract === selectedContract);

      return (!activeGroup || data.group === activeGroup) &&
        (!controls.area.value || data.group === controls.area.value) &&
        (!controls.position.value || data.position === controls.position.value) &&
        (!controls.nationality.value || data.nationality === controls.nationality.value) &&
        (!controls.specialization.value || data.specialization === controls.specialization.value) &&
        (!controls.salary.value || Number(data.salary) <= Number(controls.salary.value)) &&
        contractMatches && (!query || haystack.indexOf(query) !== -1);
    }

    function compareCards(a, b) {
      switch (controls.sort.value) {
        case 'experience': return Number(b.dataset.experience) - Number(a.dataset.experience);
        case 'salary-asc': return Number(a.dataset.salary) - Number(b.dataset.salary);
        case 'salary-desc': return Number(b.dataset.salary) - Number(a.dataset.salary);
        case 'name': return a.dataset.name.localeCompare(b.dataset.name, 'de');
        default: return Number(b.dataset.strength) - Number(a.dataset.strength);
      }
    }

    function applyFilters(resetPage) {
      if (resetPage) currentPage = 1;
      var filtered = cards.filter(matches).sort(compareCards);
      filtered.forEach(function (card) { cardsContainer.appendChild(card); });
      cards.filter(function (card) { return filtered.indexOf(card) === -1; }).forEach(function (card) { cardsContainer.appendChild(card); });

      var pageCount = Math.max(1, Math.ceil(filtered.length / pageSize));
      currentPage = Math.min(currentPage, pageCount);
      cards.forEach(function (card) { card.hidden = true; });
      filtered.slice((currentPage - 1) * pageSize, currentPage * pageSize).forEach(function (card) { card.hidden = false; });

      countNode.textContent = filtered.length;
      emptyNode.hidden = filtered.length !== 0;
      pageSummary.textContent = filtered.length ? filtered.length + ' Mitarbeiter · ' + pageSize + ' pro Seite' : 'Keine Ergebnisse';
      renderPagination(pageCount, filtered.length);

      if (filtered.length && (!activeCard || filtered.indexOf(activeCard) === -1)) selectCard(filtered[0]);
      if (!filtered.length) clearDetails();
    }

    function renderPagination(pageCount, resultCount) {
      pagesNode.textContent = '';
      if (resultCount <= pageSize) return;
      addPageButton('‹', Math.max(1, currentPage - 1), currentPage === 1);
      for (var page = 1; page <= pageCount; page += 1) {
        if (pageCount > 7 && page > 2 && page < pageCount - 1 && Math.abs(page - currentPage) > 1) {
          if (!pagesNode.querySelector('[data-gap="' + (page < currentPage ? 'before' : 'after') + '"]')) {
            var gap = document.createElement('span');
            gap.textContent = '…';
            gap.dataset.gap = page < currentPage ? 'before' : 'after';
            pagesNode.appendChild(gap);
          }
          continue;
        }
        addPageButton(String(page), page, false, page === currentPage);
      }
      addPageButton('›', Math.min(pageCount, currentPage + 1), currentPage === pageCount);
    }

    function addPageButton(label, page, disabled, active) {
      var button = document.createElement('button');
      button.type = 'button';
      button.className = 'smv2-page-btn' + (active ? ' is-active' : '');
      button.textContent = label;
      button.disabled = disabled;
      button.addEventListener('click', function () {
        currentPage = page;
        applyFilters(false);
        cardsContainer.scrollIntoView({ behavior: 'smooth', block: 'start' });
      });
      pagesNode.appendChild(button);
    }

    function selectCard(card) {
      if (!card) return;
      activeCard = card;
      cards.forEach(function (item) { item.classList.toggle('is-selected', item === card); });
      var data = card.dataset;
      var portrait = root.querySelector('#smv2-detail-portrait');
      portrait.className = 'smv2-portrait smv2-portrait--' + data.portrait;
      root.querySelector('#smv2-detail-role').textContent = data.positionLabel;
      root.querySelector('#smv2-detail-role').className = 'smv2-role smv2-role--' + data.group;
      root.querySelector('#smv2-detail-name').textContent = data.name;
      root.querySelector('#smv2-detail-nationality').textContent = data.nationality + ' · ' + data.region;
      root.querySelector('#smv2-detail-meta').textContent = 'Alter: ' + data.age + ' · Vertrag: ' + data.contract + (data.contract === '1' ? ' Saison' : ' Saisons') + ' · ' + data.personality;
	  root.querySelector('#smv2-detail-specialty').textContent = data.specialization;
      root.querySelector('#smv2-detail-rating').innerHTML = renderStars(Number(data.strength)) + '<b>' + data.strength + '</b>';
      root.querySelector('#smv2-detail-salary').textContent = formatMoney(data.salary);

      var attributesNode = root.querySelector('#smv2-detail-attributes');
      attributesNode.textContent = '';
      Array.prototype.slice.call(card.querySelectorAll('.smv2-attribute')).forEach(function (attribute) {
        var row = document.createElement('div');
        var label = document.createElement('span');
        var track = document.createElement('div');
        var fill = document.createElement('i');
        var value = document.createElement('b');
        row.className = 'smv2-attribute';
        label.textContent = attribute.dataset.label;
        fill.style.width = attribute.dataset.value + '%';
        value.textContent = attribute.dataset.value;
        track.appendChild(fill);
        row.appendChild(label);
        row.appendChild(track);
        row.appendChild(value);
        attributesNode.appendChild(row);
      });

      var hire = root.querySelector('#smv2-detail-hire');
      var blocked = root.querySelector('#smv2-detail-blocked');
      if (data.hireUrl) {
        hire.href = data.hireUrl;
        hire.classList.remove('is-disabled');
        hire.removeAttribute('aria-disabled');
        blocked.hidden = true;
      } else {
        hire.removeAttribute('href');
        hire.classList.add('is-disabled');
        hire.setAttribute('aria-disabled', 'true');
        blocked.textContent = data.blockedReason || 'Dieser Mitarbeiter kann aktuell nicht verpflichtet werden.';
        blocked.hidden = false;
      }
      updateFavoriteButtons();
    }

    function renderStars(rating) {
      var filled = Math.max(1, Math.min(5, Math.ceil(rating / 20)));
      var html = '';
      for (var star = 1; star <= 5; star += 1) html += '<span' + (star > filled ? ' style="color:#456078"' : '') + '>★</span>';
      return html;
    }

    function clearDetails() {
      activeCard = null;
      root.querySelector('#smv2-detail-name').textContent = 'Keine Auswahl';
      root.querySelector('#smv2-detail-meta').textContent = 'Passe die Filter an.';
	  root.querySelector('#smv2-detail-specialty').textContent = '–';
      root.querySelector('#smv2-detail-attributes').textContent = '';
      root.querySelector('#smv2-detail-hire').classList.add('is-disabled');
    }

    function toggleFavorite(id) {
      id = String(id);
      var index = favorites.indexOf(id);
      if (index === -1) favorites.push(id); else favorites.splice(index, 1);
      saveFavorites();
      updateFavoriteButtons();
    }

    function updateFavoriteButtons() {
      cards.forEach(function (card) {
        var favorite = favorites.indexOf(String(card.dataset.staffId)) !== -1;
        var button = card.querySelector('.smv2-favorite');
        button.classList.toggle('is-active', favorite);
        button.querySelector('i').className = favorite ? 'icon-star' : 'icon-star-empty';
      });
      var detailButton = root.querySelector('#smv2-detail-favorite');
      var selectedFavorite = activeCard && favorites.indexOf(String(activeCard.dataset.staffId)) !== -1;
      detailButton.classList.toggle('is-active', Boolean(selectedFavorite));
      detailButton.querySelector('i').className = selectedFavorite ? 'icon-star' : 'icon-star-empty';
      detailButton.lastChild.nodeValue = selectedFavorite ? ' Von der Merkliste entfernen' : ' Auf die Merkliste';
    }

    cards.forEach(function (card) {
      card.addEventListener('click', function (event) {
        if (event.target.closest('.smv2-favorite')) return;
        selectCard(card);
      });
      card.addEventListener('keydown', function (event) {
        if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); selectCard(card); }
      });
      card.querySelector('.smv2-favorite').addEventListener('click', function (event) {
        event.stopPropagation();
        toggleFavorite(card.dataset.staffId);
      });
    });

    root.querySelectorAll('[data-group-filter]').forEach(function (button) {
      button.addEventListener('click', function () {
        activeGroup = button.dataset.groupFilter;
        root.querySelectorAll('[data-group-filter]').forEach(function (item) { item.classList.toggle('is-active', item === button); });
        controls.area.value = activeGroup;
        applyFilters(true);
      });
    });

    Object.keys(controls).forEach(function (name) {
      var control = controls[name];
      control.addEventListener(name === 'search' ? 'input' : 'change', function () {
        if (name === 'area') {
          activeGroup = control.value;
          root.querySelectorAll('[data-group-filter]').forEach(function (button) { button.classList.toggle('is-active', button.dataset.groupFilter === activeGroup); });
        }
        applyFilters(true);
      });
    });

    root.querySelectorAll('[data-view]').forEach(function (button) {
      button.addEventListener('click', function () {
        var listView = button.dataset.view === 'list';
        cardsContainer.classList.toggle('is-list-view', listView);
        root.querySelectorAll('[data-view]').forEach(function (item) { item.classList.toggle('is-active', item === button); });
      });
    });

    root.querySelector('#smv2-reset').addEventListener('click', function () {
      Object.keys(controls).forEach(function (name) { controls[name].value = name === 'sort' ? 'rating' : ''; });
      activeGroup = '';
      root.querySelectorAll('[data-group-filter]').forEach(function (button) { button.classList.toggle('is-active', button.dataset.groupFilter === ''); });
      applyFilters(true);
    });

    root.querySelector('#smv2-detail-favorite').addEventListener('click', function () {
      if (activeCard) toggleFavorite(activeCard.dataset.staffId);
    });

    root.querySelectorAll('[data-select-staff]').forEach(function (row) {
      row.addEventListener('click', function () {
        var card = cards.filter(function (item) { return item.dataset.staffId === row.dataset.selectStaff; })[0];
        if (card) selectCard(card);
      });
    });

    updateFavoriteButtons();
    applyFilters(true);
  });
}());
