(function () {
	'use strict';
	var root = document.querySelector('.gg');
	if (!root) return;
	var topics = [];
	document.querySelectorAll('[data-guide-search]').forEach(function (a) {
		topics.push({text: a.getAttribute('data-guide-search'), title: a.textContent.trim(), url: a.href});
	});
	function bindSearch(input) {
		input.addEventListener('input', function () {
			var q = input.value.trim().toLowerCase();
			var box = input.closest('.gg-panel,.gg-hero').querySelector('.gg-search-results');
			if (q.length < 2) {
				box.classList.remove('show');
				box.innerHTML = '';
				return;
			}
			var hits = topics.filter(function (topic) { return topic.text.indexOf(q) > -1; }).slice(0, 8);
			box.innerHTML = hits.map(function (topic) {
				return '<a href="' + topic.url + '"><b>' + topic.title + '</b><small>Kapitel öffnen</small></a>';
			}).join('') || '<a>Kein passendes Thema gefunden.</a>';
			box.classList.add('show');
		});
	}
	document.querySelectorAll('.gg-search').forEach(bindSearch);
	var form = document.querySelector('.gg-hero-search');
	if (form) form.addEventListener('submit', function (event) {
		event.preventDefault();
		var first = form.parentNode.querySelector('.gg-search-results a[href]');
		if (first) location.href = first.href;
	});
	var favorite = document.querySelector('[data-guide-favorite]');
	if (favorite) {
		var key = 'ftgGuideFav';
		var favorites = [];
		try { favorites = JSON.parse(localStorage.getItem(key) || '[]'); } catch (ignore) {}
		var id = favorite.dataset.guideFavorite;
		function paint() { favorite.textContent = favorites.indexOf(id) > -1 ? '★ FAVORIT' : '☆ ALS FAVORIT MARKIEREN'; }
		paint();
		favorite.addEventListener('click', function () {
			var index = favorites.indexOf(id);
			if (index > -1) favorites.splice(index, 1); else favorites.push(id);
			localStorage.setItem(key, JSON.stringify(favorites));
			paint();
		});
	}
})();
