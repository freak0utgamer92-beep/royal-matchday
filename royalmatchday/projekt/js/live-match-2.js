(function ($) {
	'use strict';

	var states = {};
	var pollInFlight = false;
	var DURATIONS = {
		default: 2800,
		phase: 4800,
		chance: 5000,
		goal: 9000,
		card: 4200,
		sub: 6000,
		sub_preparation: 5200,
		tactic: 6500,
		injury: 7500,
		var: 10500,
		shootout: 8500
	};

	function page() {
		return document.querySelector('.mc-page[data-live-match2="1"]');
	}

	function number(value) {
		var parsed = parseInt(value, 10);
		return isNaN(parsed) ? 0 : parsed;
	}

	function stateFor(root) {
		var matchId = root.getAttribute('data-match-id') || '0';
		if (!states[matchId]) {
			states[matchId] = {
				matchId: matchId,
				queue: [],
				queued: {},
				seen: {},
				running: false,
				clock: 0,
				clockLabel: '',
				score: '',
				halftimeDone: false,
				extraStarted: false,
				extraBreakDone: false,
				kickoffShown: false,
				varReviewed: {},
				period: '',
				subPopupGroups: {},
				halftimeUntil: 0,
				halfTimeTimer: null,
				finalRefreshDone: false
			};
			try {
				var saved = JSON.parse(sessionStorage.getItem('lm2srv16_' + matchId) || '{}');
				states[matchId].seen = saved.seen || {};
				states[matchId].clock = number(saved.clock);
				states[matchId].clockLabel = saved.clockLabel || '';
				states[matchId].score = saved.score || '';
				states[matchId].halftimeDone = !!saved.halftimeDone;
				states[matchId].extraStarted = !!saved.extraStarted;
				states[matchId].extraBreakDone = !!saved.extraBreakDone;
				states[matchId].kickoffShown = !!saved.kickoffShown;
				states[matchId].varReviewed = saved.varReviewed || {};
				states[matchId].period = saved.period || '';
				states[matchId].subPopupGroups = saved.subPopupGroups || {};
				states[matchId].halftimeUntil = number(saved.halftimeUntil);
				states[matchId].finalRefreshDone = !!saved.finalRefreshDone;
			} catch (ignore) {
			}
		}
		return states[matchId];
	}

	function save(state) {
		try {
			sessionStorage.setItem('lm2srv16_' + state.matchId, JSON.stringify({
				seen: state.seen,
				clock: state.clock,
				clockLabel: state.clockLabel,
				score: state.score,
				halftimeDone: state.halftimeDone,
				extraStarted: state.extraStarted,
				extraBreakDone: state.extraBreakDone,
				kickoffShown: state.kickoffShown,
				varReviewed: state.varReviewed,
				period: state.period,
				subPopupGroups: state.subPopupGroups,
				halftimeUntil: state.halftimeUntil,
				finalRefreshDone: state.finalRefreshDone
			}));
		} catch (ignore) {
		}
	}

	function activeKey(matchId) {
		return 'lm2_active_' + matchId;
	}

	function eventId(node) {
		return String(node.getAttribute('data-report-id') || node.getAttribute('data-event-id') || node.id || '');
	}

	function eventMinute(node) {
		return number(node.getAttribute('data-minute'));
	}

	function eventKind(node) {
		if (node.getAttribute('data-is-var') === '1') {
			return 'var';
		}
		return node.getAttribute('data-kind') || 'default';
	}

	function timelineStorageKey(root) {
		return 'stadium_experience_v1_timeline_' + (root.getAttribute('data-match-id') || '0');
	}

	function saveTimelineHistory(root) {
		var timeline = root && root.querySelector('#mcTimeline');
		if (!timeline) return;
		try { sessionStorage.setItem(timelineStorageKey(root), timeline.innerHTML); } catch (ignore) {}
	}

	function restoreTimelineHistory(root) {
		var timeline = root && root.querySelector('#mcTimeline');
		if (!timeline || timeline.getAttribute('data-history-restored') === '1') return;
		timeline.setAttribute('data-history-restored', '1');
		try {
			var stored = sessionStorage.getItem(timelineStorageKey(root));
			if (!stored) return;
			var holder = document.createElement('div');
			holder.innerHTML = stored;
			var known = {};
			Array.prototype.forEach.call(timeline.querySelectorAll('.mc-tl-item[data-report-id]'), function (node) { known[eventId(node)] = true; });
			var serverMinute = number(root.getAttribute('data-server-minute'));
			Array.prototype.forEach.call(holder.querySelectorAll('.mc-tl-item[data-report-id]'), function (node) {
				var id = eventId(node);
				if (id && !known[id] && eventMinute(node) <= serverMinute) {
					timeline.appendChild(node.cloneNode(true));
					known[id] = true;
				}
			});
		} catch (ignore) {}
	}

	function firstHalfBoundary(root) {
		return 45 + Math.max(0, number(root.getAttribute('data-first-half-added')));
	}

	function serverPastHalftime(root) {
		var serverMinute = number(root.getAttribute('data-server-minute'));
		if (root.getAttribute('data-match-finished') === '1') {
			return true;
		}
		return serverMinute > (firstHalfBoundary(root) + 1);
	}

	function halftimeActive(state) {
		return !!(state && state.halftimeUntil && state.halftimeUntil > Date.now());
	}

	function dismissHalftime(root, state) {
		var overlay = root ? root.querySelector('#lm2Halftime') : null;
		if (overlay) overlay.classList.remove('is-visible');
		window.clearInterval(state.halfTimeTimer);
		state.halftimeDone = true;
		state.halftimeUntil = 0;
		save(state);
	}

	function hasPendingFirstHalfEvent(state) {
		for (var i = 0; i < state.queue.length; i++) {
			var node = currentNode(state.queue[i]);
			var period = node ? node.getAttribute('data-match-period') : '';
			if (period === 'first' || period === 'first_added') {
				return true;
			}
		}
		return false;
	}

	function shouldPauseAtHalftimeBoundary(root, state) {
		if (!root || !state || state.halftimeDone || halftimeActive(state)) return false;
		// Ein gespeicherter Browser-Zustand darf nicht dazu führen, dass die
		// Halbzeit erst in der zweiten Hälfte erneut abgespielt wird.
		if (serverPastHalftime(root)) {
			state.halftimeDone = true;
			state.halftimeUntil = 0;
			return false;
		}
		if (root.getAttribute('data-match-finished') === '1') return false;
		if (number(root.getAttribute('data-server-minute')) < firstHalfBoundary(root)) return false;
		if (hasPendingFirstHalfEvent(state)) return false;
		return state.period === '' || state.period === 'first' || state.period === 'first_added';
	}

	function eventDuration(node) {
		var kind = eventKind(node);
		var action = (node.getAttribute('data-action') || '').toLowerCase();
		var root = page();
		if (root) {
			if (node.getAttribute('data-is-glt') === '1') return number(root.getAttribute('data-duration-glt')) || 7000;
			if (kind === 'var') return 6000;
			if (action.indexOf('nachspielzeit_') === 0) return number(root.getAttribute('data-duration-stoppage')) || 5000;
			if (kind === 'goal') return number(root.getAttribute('data-duration-goal')) || 9000;
			if (kind === 'card') return number(root.getAttribute('data-duration-card')) || 5000;
			if (kind === 'injury') return number(root.getAttribute('data-duration-injury')) || 8000;
			if (kind === 'sub' || kind === 'sub_preparation') return number(root.getAttribute('data-duration-sub')) || 6000;
			if (action === 'formation_geaendert') return number(root.getAttribute('data-duration-formation')) || 7000;
			if (kind === 'tactic') return number(root.getAttribute('data-duration-tactic')) || 7000;
		}
		if (kind === 'card' && (action.indexOf('rot') !== -1 || action.indexOf('gelb_rot') !== -1)) {
			return 6500;
		}
		return DURATIONS[kind] || DURATIONS.default;
	}

	function initializeBaseline(root, state, nodes) {
		if (Object.keys(state.seen).length || !nodes.length) {
			return;
		}
		var serverMinute = number(root.getAttribute('data-server-minute'));
		var baseline = serverMinute;
		state.score = '0:0';
		var chronological = nodes.slice().sort(function (a, b) {
			return (eventMinute(a) - eventMinute(b))
				|| (number(a.getAttribute('data-report-id')) - number(b.getAttribute('data-report-id')));
		});
		chronological.forEach(function (node) {
			if (eventMinute(node) <= baseline) {
				state.seen[eventId(node)] = true;
				state.clock = Math.max(state.clock, eventMinute(node));
				state.clockLabel = nodeClockLabel(node);
				if (node.getAttribute('data-is-goal') === '1' && node.getAttribute('data-score')) {
					state.score = node.getAttribute('data-score');
				}
			}
		});
		var latest = chronological.filter(function (node) {
			return eventMinute(node) <= baseline;
		}).pop();
		var latestPeriod = latest ? latest.getAttribute('data-match-period') : '';
		state.halftimeDone = latestPeriod !== '' && latestPeriod !== 'first' && latestPeriod !== 'first_added';
		state.period = latestPeriod || state.period;
		state.extraStarted = state.extraStarted
			|| (root.getAttribute('data-has-extra-time') === '1' && latestPeriod.indexOf('extra_') === 0);
		state.clock = serverMinute;
		state.clockLabel = clockLabel(serverMinute, root);
		save(state);
	}

	function collect(root, state) {
		var nodes = Array.prototype.slice.call(root.querySelectorAll('#mcTimeline .mc-tl-item[data-report-id]'));
		initializeBaseline(root, state, nodes);
		nodes.sort(function (a, b) {
			var minuteDiff = eventMinute(a) - eventMinute(b);
			return minuteDiff || number(a.getAttribute('data-report-id')) - number(b.getAttribute('data-report-id'));
		});
		var serverFinished = root.getAttribute('data-match-finished') === '1';
		// A completed match is an archive, never a delayed live replay. This also
		// covers returning to the page after leaving it in minute 73: all events
		// through the final whistle are visible immediately and no popups run.
		if (serverFinished) {
			nodes.forEach(function (node) {
				var id = eventId(node);
				if (id) state.seen[id] = true;
				node.classList.remove('lm2-pending', 'lm2-revealed');
			});
			state.queue = [];
			state.queued = {};
			state.halftimeDone = true;
			state.halftimeUntil = 0;
			state.clock = number(root.getAttribute('data-server-minute'));
			state.clockLabel = root.getAttribute('data-server-minute-label') || clockLabel(state.clock, root);
			return;
		}
		var unseen = nodes.filter(function (node) {
			return eventId(node) && !state.seen[eventId(node)];
		});
		// Die Server-Queue ist die einzige Zeitachse. Wenn ein inaktiver Browser-Tab
		// mehrere bereits freigegebene Meldungen auf einmal nachlädt, wird nur die
		// neueste Meldung animiert. Ältere Meldungen bleiben im Ticker sichtbar,
		// dürfen die Uhr und den Spielstand aber nicht erneut minutenlang aufhalten.
		var crossesHalftime = unseen.some(function (node) {
			var period = node.getAttribute('data-match-period') || '';
			return period !== '' && period !== 'first' && period !== 'first_added';
		}) && (state.period === 'first' || state.period === 'first_added' || unseen.some(function (node) {
			var period = node.getAttribute('data-match-period') || '';
			return period === 'first' || period === 'first_added';
		}));
		if (unseen.length > 1 && !serverFinished && !crossesHalftime && !halftimeActive(state)) {
			unseen.slice(0, -1).forEach(function (node) {
				var id = eventId(node);
				state.seen[id] = true;
				delete state.queued[id];
				node.classList.remove('lm2-pending');
			});
		}
		nodes.forEach(function (node) {
			var id = eventId(node);
			if (!id) {
				return;
			}
			if (state.seen[id]) {
				node.classList.remove('lm2-pending');
				return;
			}
			node.classList.add('lm2-pending');
			if (!state.queued[id]) {
				state.queued[id] = true;
				state.queue.push({ id: id, minute: eventMinute(node) });
			}
		});
		state.queue.sort(function (a, b) {
			return (a.minute - b.minute) || (number(a.id) - number(b.id));
		});
	}

	function currentNode(item) {
		var all = document.querySelectorAll('#mcTimeline .mc-tl-item[data-report-id]');
		for (var i = 0; i < all.length; i++) {
			if (eventId(all[i]) === item.id) {
				return all[i];
			}
		}
		return null;
	}

	function clockLabel(minute, root) {
		root = root || page();
		var firstAdded = root ? number(root.getAttribute('data-first-half-added')) : 0;
		var regularBoundary = root ? number(root.getAttribute('data-regular-boundary')) : 90;
		var hasExtraTime = root && root.getAttribute('data-has-extra-time') === '1';
		var firstEnd = 45 + firstAdded;
		if (minute > 45 && minute <= firstEnd) return '45+' + (minute - 45) + "'";
		if (!hasExtraTime || minute <= regularBoundary) {
			var displayMinute = minute > firstEnd ? minute - firstAdded : minute;
			if (displayMinute > 90) return '90+' + (displayMinute - 90) + "'";
			return displayMinute + "'";
		}
		var extraMinute = 90 + Math.max(1, minute - regularBoundary);
		return extraMinute + "'";
	}

	function nodeClockLabel(node) {
		var label = node ? node.getAttribute('data-minute-label') : '';
		return label ? label + "'" : clockLabel(node ? eventMinute(node) : 0, page());
	}

	function setClock(root, minute) {
		var clock = root.querySelector('.mc-hero-result__time');
		if (clock) {
			clock.textContent = clockLabel(minute, root);
		}
	}

	function setClockText(root, label) {
		var clock = root.querySelector('.mc-hero-result__time');
		if (clock && label) clock.textContent = /^\d+(?:\+\d+)?$/.test(String(label)) ? label + "'" : label;
	}

	function applyScore(root, scoreValue) {
		if (!scoreValue) {
			return;
		}
		var score = (scoreValue || '').match(/(\d+)\s*:\s*(\d+)/);
		var scoreNodes = root.querySelectorAll('.mc-hero-result__score > span');
		if (score && scoreNodes.length >= 2) {
			scoreNodes[0].textContent = score[1];
			scoreNodes[1].textContent = score[2];
		}
	}

	function updateScore(root, state, node) {
		if (node.getAttribute('data-is-goal') !== '1') {
			return;
		}
		state.score = node.getAttribute('data-score') || state.score;
		applyScore(root, state.score);
	}

	function popupPriority(node) {
		return node.getAttribute('data-presentation') === 'special' ? 'a' : '';
	}

	function showPopup(root, state, node) {
		var key = node.getAttribute('data-special-event') || '';
		var popup = root.querySelector('#lm2Popup');
		if (!popup || !key || !popupPriority(node)
			|| ['goal','yellow','red','second_yellow','injury','penalty','var','goal_line'].indexOf(key) === -1) return;
		if (popup.parentNode) popup.parentNode.classList.add('has-stadium-event');
		popup.className = 'lm2-popup lm2-popup--a lm2-popup--' + key + ' bp-live-event is-visible';
		popup.replaceChildren();
		function textNode(tag, className, value, parent) {
			if (!value) return null;
			var element = document.createElement(tag);
			element.className = className;
			element.textContent = value;
			(parent || popup).appendChild(element);
			return element;
		}
		function portrait(className, url, fallback) {
			var holder = document.createElement('div');
			holder.className = className;
			popup.appendChild(holder);
			textNode('span', 'bp-live-event__placeholder', fallback, holder);
			if (!url) return;
			var image = document.createElement('img');
			image.alt = '';
			image.onload = function () { holder.firstChild.hidden = true; };
			image.onerror = function () { image.remove(); holder.firstChild.hidden = false; };
			image.src = url;
			holder.appendChild(image);
		}
		portrait('bp-live-event__club', node.getAttribute('data-team-logo'), '⚽');
		var center = document.createElement('div');
		center.className = 'bp-live-event__center';
		popup.appendChild(center);
		var symbols = {goal:'⚽', yellow:'🟨', red:'🟥', second_yellow:'🟨🟥', injury:'✚', penalty:'⚽', var:'▣', goal_line:'◉'};
		textNode('span', 'bp-live-event__symbol', symbols[key], center);
		textNode('strong', 'bp-live-event__label', node.getAttribute('data-event-label'), center);
		textNode('b', 'bp-live-event__decision', node.getAttribute('data-event-decision'), center);
		if (node.getAttribute('data-is-goal') === '1') {
			textNode('b', 'bp-live-event__score', node.getAttribute('data-score'), center);
		}
		textNode('strong', 'bp-live-event__player-name', node.getAttribute('data-player'), center);
		textNode('span', 'bp-live-event__team', node.getAttribute('data-team'), center);
		textNode('span', 'bp-live-event__minute', nodeClockLabel(node), center);
		if (node.getAttribute('data-is-goal') === '1') {
			var assist = node.getAttribute('data-assist');
			if (assist) textNode('span', 'bp-live-event__assist', 'Vorlage: ' + assist, center);
		}
		portrait('bp-live-event__player', node.getAttribute('data-player-picture'), '●');
		textNode('p', 'bp-live-event__commentary', node.getAttribute('data-summary'));
		window.clearTimeout(popup._lm2Timer);
		popup._lm2Timer = window.setTimeout(function () {
			popup.classList.remove('is-visible');
			if (popup.parentNode) popup.parentNode.classList.remove('has-stadium-event');
		}, Math.max(3500, Math.min(9000, eventDuration(node) - 300)));
	}

	function showSystemPopup(root, title, heading, visual, logo) {
		var popup = root.querySelector('#lm2Popup');
		if (!popup) return;
		if (popup.parentNode) popup.parentNode.classList.remove('has-stadium-event');
		popup.className = 'lm2-popup lm2-popup--a lm2-popup--system lm2-popup--'
			+ (visual || 'default') + (logo ? ' lm2-popup--has-logo' : '') + ' is-visible';
		popup.innerHTML = '';
		var eyebrow = document.createElement('span');
		eyebrow.className = 'lm2-popup__eyebrow';
		eyebrow.textContent = title;
		popup.appendChild(eyebrow);
		if (logo) {
			var img = document.createElement('img');
			img.className = 'lm2-popup__logo';
			img.src = logo;
			img.alt = '';
			popup.appendChild(img);
		}
		var textNode = document.createElement('strong');
		textNode.className = 'lm2-popup__title';
		textNode.textContent = heading;
		popup.appendChild(textNode);
		window.clearTimeout(popup._lm2Timer);
		popup._lm2Timer = window.setTimeout(function () {
			popup.classList.remove('is-visible');
		}, 5500);
	}

	function startHalftime(root, state, resume) {
		if (serverPastHalftime(root)) {
			dismissHalftime(root, state);
			resume();
			return;
		}
		var status = root.querySelector('[data-se-status]');
		if (status) status.textContent = 'HALBZEIT';
		var overlay = root.querySelector('#lm2Halftime');
		if (!overlay) {
			state.halftimeDone = true;
			state.halftimeUntil = 0;
			resume();
			return;
		}
		state.halftimeDone = true;
		if (!state.halftimeUntil || state.halftimeUntil <= Date.now()) {
			state.halftimeUntil = Date.now() + (number(root.getAttribute('data-halftime-seconds')) || 60) * 1000;
		}
		save(state);
		overlay.classList.add('is-visible');
		var counter = overlay.querySelector('[data-halftime-countdown]');
		var finish = function () {
			window.clearInterval(state.halfTimeTimer);
			state.halftimeUntil = 0;
			save(state);
			overlay.classList.remove('is-visible');
			resume();
		};
		var update = function () {
			var seconds = Math.max(0, Math.ceil((state.halftimeUntil - Date.now()) / 1000));
			if (counter) counter.textContent = seconds;
			if (seconds <= 0) finish();
		};
		window.clearInterval(state.halfTimeTimer);
		update();
		state.halfTimeTimer = window.setInterval(function () {
			update();
		}, 1000);
	}

	function finishPresentation(root, state) {
		root.classList.remove('lm2-playing');
		if (root._lm2FinalHeroHtml) {
			var hero = root.querySelector('.mc-hero');
			if (hero) hero.innerHTML = root._lm2FinalHeroHtml;
			root._lm2FinalHeroHtml = '';
		}
		try {
			sessionStorage.removeItem(activeKey(state.matchId));
		} catch (ignore) {
		}
		var finalLabel = root.getAttribute('data-server-minute-label') || state.clockLabel;
		if (finalLabel) setClockText(root, finalLabel);
	}

	function run(root, state) {
		if (state.running) {
			return;
		}
		if (!state.queue.length) {
			if (shouldPauseAtHalftimeBoundary(root, state)) {
				state.running = true;
				startHalftime(root, state, function () {
					state.running = false;
					init();
				});
				return;
			}
			if (root.getAttribute('data-match-finished') === '1') {
				finishPresentation(root, state);
			} else {
				if (root._lm2ServerScore) applyScore(root, root._lm2ServerScore);
				var latestLabel = root.getAttribute('data-server-minute-label');
				if (latestLabel) setClockText(root, latestLabel);
				var status = root.querySelector('[data-se-status]');
				if (status && root._lm2ServerStatus && !halftimeActive(state)) status.textContent = root._lm2ServerStatus;
			}
			return;
		}
		var next = state.queue[0];
		var nextNode = currentNode(next);
		var nextPeriod = nextNode ? nextNode.getAttribute('data-match-period') : '';
		if (!state.halftimeDone
				&& (state.period === 'first' || state.period === 'first_added')
				&& nextPeriod !== ''
				&& nextPeriod !== 'first'
				&& nextPeriod !== 'first_added') {
			state.running = true;
			startHalftime(root, state, function () {
				state.running = false;
				init();
			});
			return;
		}
		if (nextPeriod !== '' && nextPeriod !== 'first' && nextPeriod !== 'first_added') {
			state.halftimeDone = true;
		}
		if (nextNode && nextNode.dataset.eventStage === 'review' && nextNode.dataset.isVar === '1' && popupAllowed(root, nextNode) && !state.varReviewed[next.id]) {
			state.varReviewed[next.id] = true;
			state.running = true;
			showSystemPopup(root, 'VAR-ÜBERPRÜFUNG', 'Die Szene wird vom Video-Assistenten geprüft.', 'var-review', nextNode.getAttribute('data-team-logo') || '');
			save(state);
			var reviewMs = Math.max(7000, Math.round((number(root.getAttribute('data-duration-var')) || 12000) * 0.7));
			window.setTimeout(function () {
				state.running = false;
				run(root, state);
			}, reviewMs);
			return;
		}
		if (!state.extraStarted
				&& root.getAttribute('data-has-extra-time') === '1'
				&& nextPeriod.indexOf('extra_') === 0) {
			state.extraStarted = true;
			state.running = true;
			showSystemPopup(root, 'VERLÄNGERUNG', 'Noch 30 Minuten bis zur Entscheidung', 'extra-time');
			save(state);
			window.setTimeout(function () {
				state.running = false;
				init();
			}, 6000);
			return;
		}
		if (!state.extraBreakDone
				&& (state.period === 'extra_first' || state.period === 'extra_first_added')
				&& nextPeriod === 'extra_second') {
			state.extraBreakDone = true;
			state.running = true;
			showSystemPopup(root, 'SEITENWECHSEL', 'Die zweite Hälfte der Verlängerung beginnt', 'extra-time');
			save(state);
			window.setTimeout(function () {
				state.running = false;
				init();
			}, 25000);
			return;
		}
		state.queue.shift();
		delete state.queued[next.id];
		var node = currentNode(next);
		if (!node) {
			run(root, state);
			return;
		}
		state.running = true;
		state.period = node.getAttribute('data-match-period') || state.period;
		state.seen[next.id] = true;
		node.classList.remove('lm2-pending');
		node.classList.add('lm2-revealed');
		updateScore(root, state, node);
		setClockText(root, nodeClockLabel(node));
		var status = root.querySelector('[data-se-status]');
		if (status && node.dataset.seBoundary === 'half_time') status.textContent = 'HALBZEIT';
		if (status && node.dataset.seBoundary === 'second_half') status.textContent = 'LIVE';
		if (window.MatchStadiumExperience) window.MatchStadiumExperience.reveal(root, node);
		if (popupAllowed(root, node)) {
			showPopup(root, state, node);
		}
		if (window.BlueprintLive2D && typeof window.BlueprintLive2D.presentTickerEvent === 'function') {
			window.BlueprintLive2D.presentTickerEvent(root.getAttribute('data-match-id'), node);
		}
		save(state);
		window.setTimeout(function () {
			node.classList.remove('lm2-revealed');
			state.running = false;
			init();
		}, eventDuration(node));
	}

	function init() {
		var root = page();
		if (!root) {
			return;
		}
		var state = stateFor(root);
		root.classList.add('lm2-playing');
		// Die Server-Minute ist maßgeblich. Sobald die zweite Hälfte läuft, wird
		// ein eventuell im sessionStorage verbliebener Halbzeit-Countdown verworfen.
		if (serverPastHalftime(root)) {
			dismissHalftime(root, state);
			if (state.period === '' || state.period === 'first' || state.period === 'first_added') {
				state.period = 'second';
			}
		}
		restoreTimelineHistory(root);
		saveTimelineHistory(root);
		// Abgelaufene, clientseitig gespeicherte Pausen dürfen nach Navigation oder
		// Wiederaufnahme eines Tabs nicht erneut abgespielt werden.
		if (state.halftimeUntil && state.halftimeUntil <= Date.now()) {
			state.halftimeUntil = 0;
		}
		collect(root, state);
		var serverMinute = number(root.getAttribute('data-server-minute'));
		state.clock = serverMinute;
		state.clockLabel = root.getAttribute('data-server-minute-label') || clockLabel(serverMinute, root);
		setClockText(root, state.clockLabel);
		if (!state.kickoffShown && state.clock <= 3 && root.getAttribute('data-match-finished') !== '1') {
			state.kickoffShown = true;
			state.running = true;
			showSystemPopup(root, 'ANPFIFF', (root.getAttribute('data-home-name') || 'Heimteam') + ' gegen ' + (root.getAttribute('data-guest-name') || 'Auswärtsteam'), 'kickoff');
			save(state);
			window.setTimeout(function () { state.running = false; init(); }, 3500);
			configurePolling(root);
			return;
		}
		if (!state.running && !state.queue.length) {
			if (serverMinute > state.clock) {
				state.clock = serverMinute;
				state.clockLabel = clockLabel(serverMinute, root);
			}
			if (state.clockLabel) setClockText(root, state.clockLabel);
			else setClock(root, serverMinute);
		}
		save(state);
		run(root, state);
		configurePolling(root);
	}

	function popupAllowed(root, node) {
		if (root.getAttribute('data-live-popups') === '0' || node.getAttribute('data-presentation') !== 'special') return false;
		if (serverPastHalftime(root) && eventMinute(node) <= firstHalfBoundary(root)) return false;
		var key = node.getAttribute('data-special-event') || '';
		var setting = {goal:'goal', yellow:'card', red:'card', second_yellow:'card', injury:'injury', penalty:'goal', var:'var', goal_line:'glt'}[key];
		return !!setting && root.getAttribute('data-popup-' + setting) !== '0';
	}

	function configurePolling(root) {
		if (window._liveMatchPresenterPoll) return;
		var delay = Math.max(1000, number(root.getAttribute('data-live-poll-ms')) || 2000);
		window._liveMatchPresenterPoll = window.setInterval(function () {
			var current = page();
			if (!current || document.hidden) return;
			if (current.getAttribute('data-match-finished') === '1') {
				var finishedState = stateFor(current);
				if (!finishedState.finalRefreshDone && !pollInFlight) {
					finishedState.finalRefreshDone = true;
					save(finishedState);
					quietRefresh(current, true);
					return;
				}
				if (current.querySelector('#flow.active [data-conference-live="1"]')) {
					if (!current._stadiumConferencePollAt || Date.now() - current._stadiumConferencePollAt >= 8000) {
						current._stadiumConferencePollAt = Date.now();
						quietRefresh(current, false);
					}
				}
				return;
			}
			var toggle = document.getElementById('mcAutoRefresh');
			if (toggle && !toggle.checked) return;
			quietRefresh(current, false);
		}, delay);
	}

	function timelineHtml(root) {
		var timeline = root ? root.querySelector('#mcTimeline') : null;
		if (!timeline) return '';
		var clean = timeline.cloneNode(true);
		clean.querySelectorAll('.mc-tl-item').forEach(function (item) {
			item.classList.remove('is-hidden', 'lm2-pending', 'lm2-revealed');
			if (!item.getAttribute('class')?.trim()) item.removeAttribute('class');
			item.removeAttribute('tabindex');
		});
		return clean.innerHTML;
	}

	function syncClockFromServer(root) {
		var state = stateFor(root);
		// Never overwrite a currently revealed event. Its score and clock belong to
		// the presentation queue until the reader has had time to see the message.
		if (state.running || state.queue.length) return;
		state.clock = number(root.getAttribute('data-server-minute'));
		state.clockLabel = root.getAttribute('data-server-minute-label') || clockLabel(state.clock, root);
		setClockText(root, state.clockLabel);
		save(state);
	}

	function quietRefresh(root, forceFinal) {
		if (pollInFlight || !window.fetch || !window.DOMParser) return;
		pollInFlight = true;
		var controller = window.AbortController ? new window.AbortController() : null;
		var timeout = controller ? window.setTimeout(function () { controller.abort(); }, 12000) : null;
		var url = window.location.pathname + window.location.search;
		var headers = {'X-Live-Match-Poll': '1'};
		if (root.querySelector('#se-player-dialog[open]')) headers['X-Match-Player-Analysis'] = '1';
		window.fetch(url, {
			signal: controller ? controller.signal : undefined,
			credentials: 'same-origin',
			cache: 'no-store',
			headers: headers
		}).then(function (response) {
			if (!response.ok) throw new Error('Live-Match-Abfrage fehlgeschlagen.');
			return response.text();
		}).then(function (html) {
			var source = new window.DOMParser().parseFromString(html, 'text/html');
			var sourceRoot = source.querySelector('.mc-page[data-live-match2="1"]');
			var currentRoot = page();
			if (!sourceRoot || !currentRoot || sourceRoot.dataset.matchId !== currentRoot.dataset.matchId) return;
			// An older checkpoint/replica response must not rewind clock, counters
			// or the publication window already shown in this browser.
			if (number(sourceRoot.getAttribute('data-server-minute')) < number(currentRoot.getAttribute('data-server-minute'))) return;
			var latestTimeline = timelineHtml(sourceRoot);
			var previousTimeline = currentRoot._lm2SourceTimeline;
			var timelineChanged = latestTimeline !== (previousTimeline === undefined ? timelineHtml(currentRoot) : previousTimeline);
			currentRoot._lm2SourceTimeline = latestTimeline;

			['data-match-finished', 'data-server-minute', 'data-server-minute-label', 'data-first-half-added', 'data-regular-boundary', 'data-has-extra-time'].forEach(function (name) {
				currentRoot.setAttribute(name, sourceRoot.getAttribute(name) || '0');
			});
			// Auch bei einem Poll ohne neue Tickerzeile muss eine eventuell noch
			// sichtbare, überholte Halbzeitpause sofort verschwinden.
			if (serverPastHalftime(currentRoot)) {
				dismissHalftime(currentRoot, stateFor(currentRoot));
			}
			var sourceFinished = sourceRoot.getAttribute('data-match-finished') === '1';
			var firstFinish = sourceFinished && !currentRoot._lm2ReceivedFinalHero;
			var currentState = stateFor(currentRoot);
			if (firstFinish) {
				var finalHero = sourceRoot.querySelector('.mc-hero');
				currentRoot._lm2FinalHeroHtml = finalHero ? finalHero.innerHTML : '';
				currentRoot._lm2ReceivedFinalHero = true;
			} else if (!sourceFinished && !currentState.running && !currentState.queue.length && !timelineChanged) {
				replaceFromSource(sourceRoot, '.mc-hero-result');
			}

			if (!sourceFinished) {
				var sourceScore = sourceRoot.querySelector('.mc-hero-result__score');
				var sourceNumbers = sourceScore ? sourceScore.querySelectorAll(':scope > span') : [];
				currentRoot._lm2ServerScore = sourceNumbers.length === 2 ? sourceNumbers[0].textContent + ':' + sourceNumbers[1].textContent : '';
				currentRoot._lm2ServerStatus = sourceRoot.querySelector('[data-se-status]')?.textContent || '';
			}
			if (timelineChanged || firstFinish) {
				replaceTimelineFromSource(sourceRoot);
				replaceFromSource(sourceRoot, '#mcFilterEmpty');
			}
			if (window.MatchStadiumExperience) window.MatchStadiumExperience.refresh(currentRoot, sourceRoot);
			if (timelineChanged || firstFinish) {
				replaceFromSource(sourceRoot, '#analysis');
				replaceFromSource(sourceRoot, '#players-list');
				replaceFromSource(sourceRoot, '.se-player-stats');
				if (!currentState.halftimeDone) replaceFromSource(sourceRoot, '#lm2Halftime');

				var activeFilter = currentRoot.querySelector('.mc-filter.is-active');
				if (activeFilter) activeFilter.click();
				init();
			} else if (!sourceFinished) {
				syncClockFromServer(currentRoot);
			}

			var conferenceBefore = currentRoot.querySelector('[data-conference-root]');
			var conferenceAfter = sourceRoot.querySelector('[data-conference-root]');
			if (conferenceBefore && conferenceAfter) {
				conferenceBefore.setAttribute('data-conference-live', conferenceAfter.getAttribute('data-conference-live') || '0');
				var conferenceMarkup = conferenceAfter.innerHTML;
				if (conferenceBefore._lm2SourceMarkup !== conferenceMarkup) {
					conferenceBefore._lm2SourceMarkup = conferenceMarkup;
					conferenceBefore.innerHTML = conferenceMarkup;
					conferenceBefore.removeAttribute('data-conference-ready');
					document.dispatchEvent(new CustomEvent('conference:refresh'));
				}
			}

		}).catch(function () {
			if (forceFinal) stateFor(root).finalRefreshDone = false;
			// A temporary network error must not interrupt or dim the match page.
		}).then(function () {
			if (timeout !== null) window.clearTimeout(timeout);
			pollInFlight = false;
		});
	}

	function replaceFromSource(source, selector) {
		var oldNode = document.querySelector(selector);
		var newNode = source.querySelector(selector);
		if (!oldNode || !newNode || oldNode.innerHTML === newNode.innerHTML) return false;
		oldNode.innerHTML = newNode.innerHTML;
		return true;
	}

	// The polling endpoint may return only its newest event window. Keep entries
	// already received in the reader's timeline instead of silently deleting them.
	function replaceTimelineFromSource(source) {
		var oldTimeline = document.querySelector('#mcTimeline');
		var newTimeline = source.querySelector('#mcTimeline');
		if (!oldTimeline || !newTimeline) return false;
		var known = {};
		Array.prototype.forEach.call(newTimeline.querySelectorAll('.mc-tl-item[data-report-id]'), function (node) {
			var id = eventId(node);
			if (id && known[id]) node.remove();
			else known[id] = true;
		});
		Array.prototype.forEach.call(oldTimeline.querySelectorAll('.mc-tl-item[data-report-id]'), function (node) {
			var id = eventId(node);
			if (id && !known[id]) {
				newTimeline.appendChild(node.cloneNode(true));
				known[id] = true;
			}
		});
		if (oldTimeline.innerHTML === newTimeline.innerHTML) return false;
		var reader = oldTimeline.closest('#reportarea');
		var top = reader ? reader.scrollTop : 0;
		var height = reader ? reader.scrollHeight : 0;
		oldTimeline.innerHTML = newTimeline.innerHTML;
		if (reader && !reader.classList.contains('is-ascending')) reader.scrollTop = top <= 12 ? 0 : top + Math.max(0, reader.scrollHeight - height);
		saveTimelineHistory(page());
		return true;
	}

	window.LiveMatch2 = { init: init, refresh: function () {
		var root = page();
		if (root) quietRefresh(root, false);
	} };
	$(init);
	$(document).ajaxComplete(function () {
		window.setTimeout(init, 0);
	});
})(jQuery);
