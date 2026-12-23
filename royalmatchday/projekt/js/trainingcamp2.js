(function () {
  function init() {
    var app = document.getElementById('tc2App');
    if (!app) return;
    var cards = [].slice.call(app.querySelectorAll('.tc2-card'));
    var page = 1, perPage = 8;
    var continent = document.getElementById('tc2Continent');
    var focus = document.getElementById('tc2Focus');
    var cost = document.getElementById('tc2Cost');
    var search = document.getElementById('tc2Search');
    var pager = document.getElementById('tc2Pagination');

    function filtered() {
      var q = (search.value || '').toLowerCase();
      return cards.filter(function (card) {
        return (continent.value === 'all' || card.dataset.continent === continent.value) &&
          (focus.value === 'all' || card.dataset.focus === focus.value) &&
          (cost.value === 'all' || parseInt(card.dataset.cost, 10) <= parseInt(cost.value, 10)) &&
          (!q || (card.dataset.name + ' ' + card.dataset.country + ' ' + card.dataset.focusLabel).toLowerCase().indexOf(q) >= 0);
      });
    }

    function render() {
      var list = filtered(), pages = Math.max(1, Math.ceil(list.length / perPage));
      page = Math.min(page, pages);
      cards.forEach(function (card) { card.style.display = 'none'; });
      list.slice((page - 1) * perPage, page * perPage).forEach(function (card) { card.style.display = ''; });
      pager.innerHTML = '';
      for (var i = 1; i <= pages; i++) {
        var button = document.createElement('button');
        button.textContent = i;
        button.className = i === page ? 'is-active' : '';
        button.dataset.page = i;
        button.onclick = function () { page = parseInt(this.dataset.page, 10); render(); };
        pager.appendChild(button);
      }
    }

    function stars(value) {
      var count = Math.max(1, Math.min(5, Math.round(parseFloat(value) || 4)));
      return '★★★★★'.slice(0, count) + '☆☆☆☆☆'.slice(0, 5 - count);
    }

    function updateProgress(card) {
      var host = document.getElementById('tc2ProgressList');
      if (!host) return;
      var attrs = (card.dataset.attrs || '').split('|').filter(Boolean);
      host.innerHTML = '';
      attrs.forEach(function (label) {
        var row = document.createElement('p');
        row.textContent = label;
        host.appendChild(row);
      });
    }

    function select(card) {
      cards.forEach(function (item) { item.classList.remove('is-selected'); });
      card.classList.add('is-selected');
      document.getElementById('tc2DetailImage').src = card.dataset.image;
      var detailFlag = document.getElementById('tc2DetailFlag');
      detailFlag.className = 'tc2-flag tc2-flag--' + (card.dataset.flagCode || 'world');
      detailFlag.setAttribute('aria-label', 'Flagge ' + card.dataset.country);
      document.getElementById('tc2DetailName').textContent = card.dataset.name;
      document.getElementById('tc2DetailCountry').textContent = card.dataset.country.toUpperCase();
      document.getElementById('tc2DetailFocus').textContent = card.dataset.focusLabel;
      document.getElementById('tc2DetailCost').textContent = parseInt(card.dataset.cost, 10).toLocaleString('de-DE');
      document.getElementById('tc2InfraTraining').textContent = stars(card.dataset.training);
      document.getElementById('tc2InfraHotel').textContent = stars(card.dataset.hotel);
      document.getElementById('tc2InfraFood').textContent = stars(card.dataset.food);
      document.getElementById('tc2InfraMedical').textContent = stars(card.dataset.medical);
      document.getElementById('tc2InfraTotal').textContent = stars(card.dataset.rating);
      document.getElementById('tc2SelectButton').href = card.dataset.url;
      updateProgress(card);
    }

    cards.forEach(function (card) {
      card.onclick = function () { select(card); };
      card.onkeydown = function (event) {
        if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); select(card); }
      };
    });
    [continent, focus, cost, search].forEach(function (element) {
      element.addEventListener(element === search ? 'input' : 'change', function () { page = 1; render(); });
    });
    app.querySelectorAll('[data-scroll-target]').forEach(function (button) {
      button.onclick = function () {
        var target = document.getElementById(this.dataset.scrollTarget);
        if (target) target.scrollIntoView({ behavior: 'smooth' });
      };
    });
    render();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
