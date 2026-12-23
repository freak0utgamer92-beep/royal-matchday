/**
 * Vereinsprofil: Tab per URL-Hash (#players, #statistic, …) beim Laden und Wechsel merken.
 */
(function () {
	'use strict';

	var tabMap = {
		general: '#general',
		statistic: '#statistic',
		results: '#results',
		players: '#players',
		reserveplayers: '#reserveplayers',
		youthplayers: '#youthplayers',
		victories: '#victories',
		chronicle: '#chronicle',
		museum: '#museum',
		clubnews: '#clubnews'
	};

	function hashToTab() {
		var h = (window.location.hash || '').replace(/^#/, '');
		return h && tabMap[h] ? h : '';
	}

	function activateTab(key) {
		if (!key || !tabMap[key]) {
			return;
		}
		var $tab = $('#teamTab a[data-thub-tab="' + key + '"]');
		if ($tab.length) {
			$tab.tab('show');
		}
	}

	function syncHashFromTab($link) {
		var key = $link.attr('data-thub-tab');
		if (!key) {
			return;
		}
		var next = '#' + key;
		if (window.location.hash !== next) {
			if (window.history && window.history.replaceState) {
				window.history.replaceState(null, '', next);
			} else {
				window.location.hash = next;
			}
		}
	}

	$(function () {
		var initial = hashToTab();
		if (initial) {
			activateTab(initial);
		}

		$('#teamTab a[data-toggle="tab"]').on('shown', function (e) {
			syncHashFromTab($(e.target));
		});

		$('[data-thub-jump]').on('click', function (e) {
			var key = $(this).attr('data-thub-jump');
			if (!key || !tabMap[key]) {
				return;
			}
			e.preventDefault();
			activateTab(key);
			syncHashFromTab($('#teamTab a[data-thub-tab="' + key + '"]'));
			window.scrollTo({ top: 0, behavior: 'smooth' });
		});
	});
})();
