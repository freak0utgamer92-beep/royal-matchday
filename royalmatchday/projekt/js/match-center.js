(function ($) {
	'use strict';

	var TAB_MAP = {
		report: 'live',
		live: 'live',
		overview: 'flow',
		flow: 'flow',
		analysis: 'analysis',
		players: 'players',
		statistic: 'statistic',
		highlights: 'highlights'
	};
	var VALID_TABS = { live: true, flow: true, analysis: true, players: true, statistic: true, highlights: true };


	function getMatchIdFromUrl() {
		var m = window.location.search.match(/(?:^|[?&])id=(\d+)/);
		return m ? m[1] : '';
	}

	function matchId() {
		return getMatchIdFromUrl() || 'unknown';
	}

	function storageTabKey() {
		var id = getMatchIdFromUrl();
		return id ? 'mc_match_tab_' + id : 'mc_match_tab';
	}

	function normalizeTab(tab) {
		tab = String(tab || '').replace('#', '').toLowerCase();
		if (TAB_MAP[tab]) {
			tab = TAB_MAP[tab];
		}
		return VALID_TABS[tab] ? tab : '';
	}

	function getPreferredTab() {
		var fromHash = normalizeTab((window.location.hash || '').replace('#', ''));
		if (fromHash) {
			return fromHash;
		}
		try {
			return normalizeTab(localStorage.getItem(storageTabKey()));
		} catch (e) {
			return '';
		}
	}

	function getActiveMcTab() {
		var $active = $('.mc-tabs li.active a[data-toggle="tab"]');
		if ($active.length) {
			var href = $active.attr('href') || '';
			if (href.indexOf('#') === 0) {
				return normalizeTab(href.slice(1));
			}
		}
		return getPreferredTab();
	}

	function persistTab(tab) {
		tab = normalizeTab(tab);
		if (!tab) {
			return;
		}
		try {
			localStorage.setItem(storageTabKey(), tab);
		} catch (e) {
		}
		if (window.history && typeof window.history.replaceState === 'function') {
			window.history.replaceState(null, '', window.location.pathname + window.location.search + '#' + tab);
		} else {
			window.location.hash = tab;
		}
	}

	function activateTab(tab) {
		tab = normalizeTab(tab);
		if (!tab) {
			return;
		}
		var $tab = $('.mc-tabs a[href="#' + tab + '"]');
		if ($tab.length && $.fn.tab) {
			$tab.tab('show');
		}
	}

	function activatePreferredTab() {
		var tab = getPreferredTab();
		if (tab) {
			activateTab(tab);
		}
	}

	function updateRefreshQueryString() {
		var $refresh = $('#matchReportRefresh');
		if (!$refresh.length) {
			return;
		}
		var base = $refresh.attr('data-ajaxquerystr-base');
		if (!base) {
			base = String($refresh.data('ajaxquerystr') || $refresh.attr('data-ajaxquerystr') || '');
			$refresh.attr('data-ajaxquerystr-base', base);
		}
		var tab = getActiveMcTab() || getPreferredTab();
		var qs = base.replace(/&tab=[^&]*/g, '');
		if (tab) {
			qs += '&tab=' + encodeURIComponent(tab);
		}
		$refresh.data('ajaxquerystr', qs);
		$refresh.attr('data-ajaxquerystr', qs);
	}

	function forceReportOpen() {
		var $report = $('#reportarea');
		if (!$report.length) {
			return;
		}
		$report
			.removeClass('collapse collapsed hide')
			.addClass('in')
			.attr('aria-hidden', 'false')
			.css({ display: 'block', height: 'auto', maxHeight: 'none', overflow: 'visible', visibility: 'visible' })
			.show();
		$report.closest('details').prop('open', true);
		$report.find('details').prop('open', true);
		$report.find('details > summary').hide();
		$('[data-target="#reportarea"], [href="#reportarea"][data-toggle="collapse"]')
			.removeAttr('data-toggle')
			.removeAttr('data-target')
			.attr('aria-expanded', 'true')
			.hide();
	}

	function initFilters() {
		if (document.documentElement.getAttribute('data-mc-native-filter') === '1') {
			return;
		}
		document.documentElement.setAttribute('data-mc-native-filter', '1');
		document.addEventListener('click', function (event) {
			var node = event.target;
			while (node && node !== document && (!node.classList || !node.classList.contains('mc-filter'))) {
				node = node.parentNode;
			}
			if (!node || node === document || !node.classList || !node.classList.contains('mc-filter')) {
				return;
			}
			event.preventDefault();
			applyTimelineFilter(node.getAttribute('data-filter') || 'all');
		}, true);
	}

	function initAutoLive() {
		var $toggle = $('#mcAutoRefresh');
		if (!$toggle.length) {
			return;
		}
		var storageKey = 'mc_auto_refresh';
		var enabled = true;
		try {
			enabled = localStorage.getItem(storageKey) !== '0';
		} catch (e) {
		}
		$toggle.prop('checked', enabled);
		updateRefreshQueryString();
		// Polling and live DOM updates are owned exclusively by LiveMatch2.
	}



	function initMatchCenterPage() {
		if (!$('.mc-page').length) {
			return;
		}
		activatePreferredTab();
		updateRefreshQueryString();
		initAutoLive();
		forceReportOpen();
		var storedFilter = 'all';
		try {
			storedFilter = localStorage.getItem(filterStorageKey()) || 'all';
		} catch (e) {
		}
		applyTimelineFilter(storedFilter);
		initAnalysisView();
	}

	function analysisViewStorageKey() {
		return 'mc_analysis_view_' + matchId();
	}

	function setAnalysisView(view) {
		if (['rooms', 'pressing', 'routes'].indexOf(view) === -1) {
			view = 'rooms';
		}
		$('.mc-analysis-view-tab').each(function () {
			var active = $(this).attr('data-analysis-view') === view;
			$(this).toggleClass('is-active', active).attr('aria-selected', active ? 'true' : 'false');
		});
		$('.mc-ta-view-panel').each(function () {
			var active = $(this).attr('data-analysis-panel') === view;
			$(this).toggleClass('is-active', active).prop('hidden', !active);
		});
		try {
			localStorage.setItem(analysisViewStorageKey(), view);
		} catch (e) {
		}
	}

	function initAnalysisView() {
		if (!$('[data-match-analysis]').length) {
			return;
		}
		var view = 'rooms';
		try {
			view = localStorage.getItem(analysisViewStorageKey()) || view;
		} catch (e) {
		}
		setAnalysisView(view);
	}

	function filterStorageKey() {
		return 'mc_filter_' + matchId();
	}

	function applyTimelineFilter(filter) {
		var groups = {
			highlight: ['goal', 'card', 'sub', 'injury', 'treatment', 'medical', 'chance', 'penalty', 'standard', 'var'],
			goal: ['goal'],
			card: ['card'],
			sub: ['sub'],
			injury: ['injury', 'treatment', 'medical'],
			medical: ['injury', 'treatment', 'medical'],
			chance: ['chance', 'penalty', 'standard'],
			offside: ['offside'],
			phase: ['phase'],
			glt: ['goal', 'chance'],
			var: ['var']
		};
		filter = filter || 'all';
		if (['all', 'highlight', 'goal', 'card', 'sub', 'injury', 'medical', 'chance', 'offside', 'phase', 'glt', 'var'].indexOf(filter) === -1) {
			filter = 'all';
		}
		var visible = 0;
		$('.mc-filter').removeClass('is-active')
			.filter('[data-filter="' + filter + '"]').addClass('is-active');
		var $items = $('#mcTimeline .mc-tl-item');
		if (!$items.length) {
			$items = $('.mc-page .mc-tl-item');
		}
		$items.each(function () {
			var $item = $(this);
			var kind = $item.attr('data-filter-kind') || $item.attr('data-kind') || 'default';
			var allowed = groups[filter] || [filter];
			var isGoal = $item.attr('data-is-goal') === '1'
				|| kind === 'goal';
			var isCard = kind === 'card';
			var isSub = kind === 'sub';
			var isVar = $item.attr('data-is-var') === '1';
			var isGlt = $item.attr('data-is-glt') === '1';
			var isHighlight = $item.attr('data-is-highlight') === '1';
			var show = filter === 'all'
				|| (filter === 'goal' ? isGoal
					: (filter === 'card' ? isCard
						: (filter === 'sub' ? isSub
							: (filter === 'var' ? isVar
								: (filter === 'glt' ? isGlt
									: (filter === 'highlight' ? isHighlight : allowed.indexOf(kind) !== -1))))));
			$(this).toggleClass('is-hidden', !show);
			if (show) {
				visible++;
			}
		});
		$('#mcFilterEmpty').toggleClass('is-hidden', visible > 0 || filter === 'all');
		try {
			localStorage.setItem(filterStorageKey(), filter);
		} catch (e) {
		}
	}

	$(document).on('click', '.mc-filter', function (e) {
		e.preventDefault();
		applyTimelineFilter($(this).data('filter') || 'all');
	});

	$(document).on('click', '.mc-analysis-view-tab', function () {
		setAnalysisView($(this).attr('data-analysis-view') || 'rooms');
	});

	$(document).on('change', '#mcAutoRefresh', function () {
		try {
			localStorage.setItem('mc_auto_refresh', $(this).is(':checked') ? '1' : '0');
		} catch (e) {
		}
		if ($(this).is(':checked') && window.LiveMatch2) window.LiveMatch2.refresh();
	});

	$(document).on('click', '[data-mc-tab]', function (e) {
		var tab = normalizeTab($(this).data('mc-tab'));
		if (!tab) {
			return;
		}
		e.preventDefault();
		persistTab(tab);
		activateTab(tab);
		updateRefreshQueryString();
	});

	$(document).on('click', '.mc-tabs a[data-toggle="tab"]', function () {
		var href = $(this).attr('href') || '';
		if (href.indexOf('#') !== 0 || href.length < 2) {
			return;
		}
		var tab = normalizeTab(href.slice(1));
		if (tab) {
			persistTab(tab);
			updateRefreshQueryString();
		}
	});

	$(document).on('shown shown.bs.tab', '.mc-tabs a[data-toggle="tab"]', function (e) {
		var href = $(e.target).attr('href') || '';
		if (href.indexOf('#') === 0 && href.length > 1) {
			var tab = normalizeTab(href.slice(1));
			if (tab) {
				persistTab(tab);
				updateRefreshQueryString();
			}
		}
	});

	$(document).on('click', '#matchReportRefresh', function () {
		updateRefreshQueryString();
	});

	$(document).on('click', '.mc-recent-event', function (e) {
		var id = parseInt($(this).attr('data-mc-event'), 10) || 0;
		if (!id) {
			return;
		}
		var $event = $('#evt-' + id);
		if (!$event.length) {
			return;
		}
		e.preventDefault();
		activateTab('live');
		persistTab('live');
		window.setTimeout(function () {
			$('html, body').animate({ scrollTop: Math.max(0, $event.offset().top - 150) }, 250);
			$event.addClass('is-focused');
			window.setTimeout(function () {
				$event.removeClass('is-focused');
			}, 1800);
		}, 80);
	});

	$(function () {
		initFilters();
		initMatchCenterPage();
		$(window).on('hashchange', function () {
			var tab = getPreferredTab();
			if (tab) {
				activateTab(tab);
			}
		});
	});

	$(document).ajaxComplete(function () {
		initMatchCenterPage();
		forceReportOpen();
	});

	$(document).on('visibilitychange', function () {
		if (!document.hidden) {
			if (window.LiveMatch2) window.LiveMatch2.refresh();
		}
	});
})(jQuery);
