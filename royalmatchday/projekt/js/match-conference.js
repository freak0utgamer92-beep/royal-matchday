(function () {
	'use strict';

	var PAGE_SIZE = 35;

	function storageGet(key, fallback) {
		try {
			var value = window.localStorage.getItem(key);
			return value === null ? fallback : JSON.parse(value);
		} catch (error) {
			return fallback;
		}
	}

	function storageSet(key, value) {
		try {
			window.localStorage.setItem(key, JSON.stringify(value));
		} catch (error) {
			// The conference remains fully usable when local storage is unavailable.
		}
	}

	function checkedValues(nodes) {
		return Array.prototype.filter.call(nodes, function (node) { return node.checked; })
			.map(function (node) { return String(node.value); });
	}

	function initConference(root) {
		if (!root || root.getAttribute('data-conference-ready') === '1') {
			return;
		}
		root.setAttribute('data-conference-ready', '1');

		var competitionKey = root.getAttribute('data-conference-key') || 'all';
		var key = 'ftg.conference.global.v2';
		var events = root.querySelectorAll('[data-conference-event]');
		var eventOrder = Array.prototype.slice.call(events);
		var feed = root.querySelector('.mc-conference__feed');
		var games = root.querySelectorAll('[data-conference-game]');
		var matchInputs = root.querySelectorAll('[data-conference-match]');
		var kindInputs = root.querySelectorAll('[data-conference-kind]');
		var modeButtons = root.querySelectorAll('[data-conference-mode]');
		var filterSelect = root.querySelector('[data-conference-filter]');
		var competitionSelect = root.querySelector('[data-conference-competition]');
		var moreButton = root.querySelector('[data-conference-more]');
		var emptyState = root.querySelector('[data-conference-empty]');
		var selectionCount = root.querySelector('[data-conference-selection-count]');
		var saved = storageGet(key, {});
		var mode = saved.mode === 'mine' ? 'mine' : 'all';
		var filter = ['important', 'all', 'goals', 'custom'].indexOf(saved.filter) >= 0 ? saved.filter : 'important';
		var selectedCompetition = saved.competition || competitionKey;
		if (competitionSelect && !competitionSelect.querySelector('option[value="' + selectedCompetition + '"]')) {
			selectedCompetition = competitionKey;
		}
		var visibleLimit = PAGE_SIZE;

		if (Array.isArray(saved.matches)) {
			Array.prototype.forEach.call(matchInputs, function (input) {
				input.checked = saved.matches.indexOf(String(input.value)) >= 0;
			});
		}
		if (Array.isArray(saved.kinds)) {
			Array.prototype.forEach.call(kindInputs, function (input) {
				input.checked = saved.kinds.indexOf(String(input.value)) >= 0;
			});
		}

		function persist() {
			storageSet(key, {
				mode: mode,
				filter: filter,
				competition: selectedCompetition,
				matches: checkedValues(matchInputs),
				kinds: checkedValues(kindInputs)
			});
		}

		function matchesFilter(eventNode, selectedMatches, selectedKinds) {
			if (mode === 'all' && eventNode.getAttribute('data-competition-key') !== selectedCompetition) {
				return false;
			}
			if (mode === 'mine' && selectedMatches.indexOf(eventNode.getAttribute('data-match-id')) < 0) {
				return false;
			}

			var kind = eventNode.getAttribute('data-kind') || 'routine';
			if (filter === 'important') {
				return eventNode.getAttribute('data-important') === '1';
			}
			if (filter === 'goals') {
				return kind === 'goal';
			}
			if (filter === 'custom') {
				return selectedKinds.indexOf(kind) >= 0;
			}
			return true;
		}

		function balancedMineOrder(matching, selectedMatches) {
			var buckets = {};
			var order = [];
			selectedMatches.forEach(function (matchId) {
				buckets[matchId] = [];
				order.push(matchId);
			});
			matching.forEach(function (eventNode) {
				var matchId = eventNode.getAttribute('data-match-id');
				if (!buckets[matchId]) {
					buckets[matchId] = [];
					order.push(matchId);
				}
				buckets[matchId].push(eventNode);
			});

			var balanced = [];
			var added = true;
			while (added) {
				added = false;
				order.forEach(function (matchId) {
					if (buckets[matchId] && buckets[matchId].length) {
						balanced.push(buckets[matchId].shift());
						added = true;
					}
				});
			}
			return balanced;
		}

		function reorderFeed(primaryOrder) {
			if (!feed) {
				return;
			}
			var seen = [];
			var completeOrder = primaryOrder.concat(eventOrder.filter(function (eventNode) {
				return primaryOrder.indexOf(eventNode) < 0;
			}));
			var anchor = emptyState || moreButton;
			completeOrder.forEach(function (eventNode) {
				if (seen.indexOf(eventNode) >= 0) {
					return;
				}
				seen.push(eventNode);
				feed.insertBefore(eventNode, anchor);
			});
		}

		function render() {
			var selectedMatches = checkedValues(matchInputs);
			var selectedKinds = checkedValues(kindInputs);
			var matching = [];

			eventOrder.forEach(function (eventNode) {
				var show = matchesFilter(eventNode, selectedMatches, selectedKinds);
				if (show) {
					matching.push(eventNode);
				}
				eventNode.hidden = true;
			});
			if (mode === 'mine' && selectedMatches.length > 1) {
				matching = balancedMineOrder(matching, selectedMatches);
				reorderFeed(matching);
			} else {
				reorderFeed(eventOrder);
			}

			matching.slice(0, visibleLimit).forEach(function (eventNode) {
				eventNode.hidden = false;
			});

			Array.prototype.forEach.call(modeButtons, function (button) {
				button.classList.toggle('is-active', button.getAttribute('data-conference-mode') === mode);
			});
			if (filterSelect) {
				filterSelect.value = filter;
			}
			if (competitionSelect) {
				competitionSelect.value = selectedCompetition;
			}
			Array.prototype.forEach.call(games, function (gameNode) {
				var showGame = mode === 'mine'
					? selectedMatches.indexOf(gameNode.getAttribute('data-match-id')) >= 0
					: gameNode.getAttribute('data-competition-key') === selectedCompetition;
				gameNode.hidden = !showGame;
			});
			if (selectionCount) {
				selectionCount.textContent = '(' + selectedMatches.length + ')';
			}
			if (emptyState) {
				emptyState.hidden = matching.length > 0;
			}
			if (moreButton) {
				moreButton.hidden = matching.length <= visibleLimit;
			}
			persist();
		}

		Array.prototype.forEach.call(modeButtons, function (button) {
			button.addEventListener('click', function () {
				mode = button.getAttribute('data-conference-mode') === 'mine' ? 'mine' : 'all';
				visibleLimit = PAGE_SIZE;
				render();
			});
		});

		if (filterSelect) {
			filterSelect.addEventListener('change', function () {
				filter = filterSelect.value;
				visibleLimit = PAGE_SIZE;
				if (filter === 'custom') {
					var customPanel = root.querySelector('[data-conference-panel="filters"]');
					if (customPanel) {
						customPanel.hidden = false;
					}
				}
				render();
			});
		}
		if (competitionSelect) {
			competitionSelect.addEventListener('change', function () {
				selectedCompetition = competitionSelect.value || competitionKey;
				visibleLimit = PAGE_SIZE;
				render();
			});
		}

		Array.prototype.forEach.call(matchInputs, function (input) {
			input.addEventListener('change', function () {
				visibleLimit = PAGE_SIZE;
				render();
			});
		});
		Array.prototype.forEach.call(kindInputs, function (input) {
			input.addEventListener('change', function () {
				filter = 'custom';
				visibleLimit = PAGE_SIZE;
				render();
			});
		});

		Array.prototype.forEach.call(root.querySelectorAll('[data-conference-panel-toggle]'), function (button) {
			button.addEventListener('click', function () {
				var targetName = button.getAttribute('data-conference-panel-toggle');
				var target = root.querySelector('[data-conference-panel="' + targetName + '"]');
				if (target) {
					target.hidden = !target.hidden;
				}
			});
		});

		var selectAll = root.querySelector('[data-conference-select-all]');
		var selectNone = root.querySelector('[data-conference-select-none]');
		if (selectAll) {
			selectAll.addEventListener('click', function () {
				Array.prototype.forEach.call(matchInputs, function (input) { input.checked = true; });
				render();
			});
		}
		if (selectNone) {
			selectNone.addEventListener('click', function () {
				Array.prototype.forEach.call(matchInputs, function (input) { input.checked = false; });
				render();
			});
		}

		if (moreButton) {
			moreButton.addEventListener('click', function () {
				visibleLimit += PAGE_SIZE;
				render();
			});
		}

		render();
	}

	function initAll() {
		Array.prototype.forEach.call(document.querySelectorAll('[data-conference-root]'), initConference);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initAll);
	} else {
		initAll();
	}

	if (window.jQuery) {
		window.jQuery(document).on('ajaxComplete', initAll);
	}
	document.addEventListener('conference:refresh', initAll);
}());
