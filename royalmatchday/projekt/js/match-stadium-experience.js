(function () {
	'use strict';

	const chartObservers = new WeakMap();

	function press(group, name, value) {
		group.querySelectorAll('button[' + name + ']').forEach(function (button) {
			button.setAttribute('aria-pressed', String(button.getAttribute(name) === value));
		});
	}

	function team(group, selected) {
		press(group, 'data-se-team', selected);
		group.querySelectorAll('[data-se-team-panel]').forEach(function (panel) {
			panel.hidden = panel.dataset.seTeamPanel !== selected;
		});
	}

	function lineup(view, mode) {
		if (!view.querySelector('[data-se-lineup-stage="' + mode + '"]')) mode = 'current';
		press(view, 'data-se-lineup-mode', mode);
		view.querySelectorAll('[data-se-lineup-stage]').forEach(function (stage) {
			stage.hidden = stage.dataset.seLineupStage !== mode;
		});
	}

	function filterHighlights(gallery, filter) {
		press(gallery, 'data-se-highlight-filter', filter);
		let visible = 0;
		gallery.querySelectorAll('[data-se-highlight]').forEach(function (entry) {
			entry.hidden = filter !== 'all' && !entry.dataset.seHighlight.split(' ').includes(filter);
			if (!entry.hidden) visible++;
		});
		gallery.querySelector('[data-se-highlight-empty]').hidden = visible !== 0;
	}

	function readerControls(root) {
		const reader = root.querySelector('#reportarea');
		const latest = root.querySelector('[data-se-latest]');
		if (!reader || !latest) return;
		latest.hidden = reader.classList.contains('is-ascending')
			? reader.scrollHeight - reader.clientHeight - reader.scrollTop < 40
			: reader.scrollTop < 40;
	}

	function order(root, button, ascending) {
		const reader = root.querySelector('#reportarea');
		reader.classList.toggle('is-ascending', ascending);
		button.setAttribute('aria-pressed', String(ascending));
		button.title = ascending ? 'Neueste zuerst anzeigen' : 'Älteste zuerst anzeigen';
		reader.scrollTop = 0;
		readerControls(root);
	}

	function drawMomentum(canvas) {
		const width = canvas.clientWidth;
		const height = canvas.clientHeight;
		if (!width || !height) return;
		const density = Math.min(devicePixelRatio || 1, 2);
		const values = canvas.dataset.seMomentum.split(',').map(Number);
		const mid = height * 0.59;
		canvas.width = Math.round(width * density);
		canvas.height = Math.round(height * density);
		const context = canvas.getContext('2d');
		context.scale(density, density);
		context.strokeStyle = '#91a6bf';
		context.lineWidth = 1;
		context.beginPath();
		context.moveTo(0, mid);
		context.lineTo(width, mid);
		context.stroke();

		function plot(sign, stroke, fill, space) {
			const points = values.map(function (value, index) {
				const next = values[index + 1] || 0;
				const prev = values[index - 1] || 0;
				const pressure = (prev + value * 2 + next) / 4;
				return [width * (index + 0.5) / values.length, mid - sign * Math.max(0, sign * pressure) * space];
			});
			points.unshift([0, mid]);
			points.push([width, mid]);
			context.beginPath();
			context.moveTo(...points[0]);
			for (let i = 1; i < points.length - 1; i++) {
				context.quadraticCurveTo(...points[i], (points[i][0] + points[i + 1][0]) / 2, (points[i][1] + points[i + 1][1]) / 2);
			}
			context.lineTo(width, mid);
			context.strokeStyle = stroke;
			context.stroke();
			context.closePath();
			const gradient = context.createLinearGradient(0, mid, 0, mid - sign * space);
			gradient.addColorStop(0, fill + '55');
			gradient.addColorStop(1, fill + 'e0');
			context.fillStyle = gradient;
			context.fill();
		}

		plot(-1, '#96aac3', '#8da2bc', height * 0.38);
		plot(1, '#c8102e', '#dc1845', height * 0.51);
	}

	function updateChart(oldSection, newSection) {
		if (oldSection.innerHTML !== newSection.innerHTML) {
			const previousCanvas = oldSection.querySelector('canvas');
			if (chartObservers.has(previousCanvas)) chartObservers.get(previousCanvas).disconnect();
			oldSection.replaceChildren(...newSection.childNodes);
		}
		const canvas = oldSection.querySelector('canvas');
		if (!canvas || chartObservers.has(canvas)) return;
		drawMomentum(canvas);
		if (typeof ResizeObserver !== 'undefined') {
			const observer = new ResizeObserver(function () { drawMomentum(canvas); });
			observer.observe(canvas);
			chartObservers.set(canvas, observer);
		}
	}

	function findPlayer(root, playerId, region, stage) {
		const matches = Array.from(root.querySelectorAll('[data-se-player="' + CSS.escape(playerId) + '"]'));
		const shown = matches.filter(trigger => trigger.getClientRects().length);
		return shown.find(trigger => trigger.closest('.se-compact-lineups, #se-full-lineups') === region
			&& trigger.closest('[data-se-lineup-stage]')?.dataset.seLineupStage === stage)
			|| shown[0] || matches[0];
	}

	function openPlayer(root, dialog, trigger, opener) {
		dialog._player = {
			id: trigger.dataset.sePlayer,
			region: trigger.closest('.se-compact-lineups, #se-full-lineups'),
			stage: trigger.closest('[data-se-lineup-stage]')?.dataset.seLineupStage,
			opener
		};
		window.MatchPlayerAnalysis.open(root, dialog, trigger);
	}

	function updateControls(root) {
		const active = root.querySelector('.mc-filter.is-active');
		const highlights = root.querySelector('[data-se-only-highlights]');
		if (highlights && active) highlights.checked = active.dataset.filter === 'highlight';
		readerControls(root);
	}

	function updateStats(current, source) {
		const currentRows = Array.from(current.querySelectorAll('[data-se-stat]'));
		const sourceRows = Array.from(source.querySelectorAll('[data-se-stat]'));
		if (currentRows.length !== sourceRows.length || currentRows.some((row, index) => row.dataset.seStat !== sourceRows[index].dataset.seStat)) {
			current.replaceChildren(...source.cloneNode(true).childNodes);
			return;
		}
		currentRows.forEach(function (row, index) {
			const update = sourceRows[index];
			const values = row.querySelectorAll('b');
			const fresh = update.querySelectorAll('b');
			values.forEach(function (value, side) {
				if (value.textContent !== fresh[side].textContent) value.textContent = fresh[side].textContent;
			});
			const bar = row.querySelector('.se-stat-bar');
			const newBar = update.querySelector('.se-stat-bar');
			const share = newBar.style.getPropertyValue('--share');
			if (bar.style.getPropertyValue('--share') !== share) bar.style.setProperty('--share', share);
			bar.classList.toggle('is-empty', newBar.classList.contains('is-empty'));
		});
	}

	function refresh(root, source) {
		const selectors = ['.se-match-info', '.se-ticker-options', '[data-se-lineups]', '#se-full-lineups',
			'.se-compact-stats', '.se-detailed-stats', '.se-momentum', '.se-highlight-preview', '#se-highlight-gallery',
			'[data-se-red-cards="home"]', '[data-se-red-cards="guest"]'];
		selectors.forEach(function (selector) {
			const current = root.querySelector(selector);
			const replacement = source.querySelector(selector);
			if (!current || !replacement) return;
			if (selector === '.se-momentum') {
				updateChart(current, replacement);
				return;
			}
			if (selector === '.se-compact-stats' || selector === '.se-detailed-stats') {
				updateStats(current, replacement);
				return;
			}
			if (selector.includes('data-se-red-cards')) {
				current.hidden = replacement.hidden;
				current.setAttribute('aria-label', replacement.getAttribute('aria-label'));
			}
			if (current._stadiumMarkup === replacement.innerHTML) return;
			if (current.innerHTML === replacement.innerHTML) {
				current._stadiumMarkup = replacement.innerHTML;
				return;
			}
			const ascending = !!current.querySelector('[data-se-order][aria-pressed="true"]');
			const selectedTeam = current.querySelector('[data-se-team][aria-pressed="true"]')?.dataset.seTeam;
			const modes = Array.from(current.querySelectorAll('[data-se-lineup-view]'), function (view) {
				return view.querySelector('[data-se-lineup-mode][aria-pressed="true"]')?.dataset.seLineupMode || 'current';
			});
			const filter = current.querySelector('[data-se-highlight-filter][aria-pressed="true"]')?.dataset.seHighlightFilter;
			const highlight = !!current.querySelector('[data-se-only-highlights]:checked');
			const auto = current.querySelector('#mcAutoRefresh')?.checked;
			const focusName = document.activeElement?.outerHTML;
			current._stadiumMarkup = replacement.innerHTML;
			current.replaceChildren(...replacement.childNodes);
			if (selectedTeam) team(current, selectedTeam);
			current.querySelectorAll('[data-se-lineup-view]').forEach(function (view, index) { lineup(view, modes[index] || 'current'); });
			if (filter) filterHighlights(current, filter);
			if (selector === '.se-ticker-options') {
				const toggle = current.querySelector('#mcAutoRefresh');
				if (toggle && auto !== undefined) toggle.checked = auto;
				if (highlight) current.querySelector('.mc-filter[data-filter="highlight"]').classList.add('is-active');
				if (highlight) current.querySelector('.mc-filter[data-filter="all"]').classList.remove('is-active');
				if (ascending) {
					const sorting = current.querySelector('[data-se-order]');
					if (sorting) order(root, sorting, true);
				}
			}
			if (focusName && document.activeElement === document.body) {
				Array.from(current.querySelectorAll('button, a, input')).find(node => node.outerHTML === focusName)?.focus({preventScroll: true});
			}
		});
		window.MatchPlayerAnalysis?.accept(root, source, root.dataset.matchId, source.dataset.serverMinute);
		if (root.querySelector('#mcTimeline [data-report-id]')) root.querySelector('[data-se-no-events]')?.remove();
		updateControls(root);
	}

	function reveal(root, node) {
		const result = root.querySelector('.se-result');
		if (!result || node.dataset.isGoal !== '1') return;
		const scorer = result.querySelector('[data-se-scorer]');
		if (!scorer) return;
		window.clearTimeout(root._stadiumGoalTimer);
		result.classList.remove('is-goal');
		void result.offsetWidth;
		result.classList.add('is-goal');
		scorer.textContent = [node.dataset.player, node.dataset.minuteLabel ? node.dataset.minuteLabel + "'" : ''].filter(Boolean).join(' · ');
		scorer.hidden = !scorer.textContent;
		root._stadiumGoalTimer = window.setTimeout(function () {
			result.classList.remove('is-goal');
			scorer.hidden = true;
		}, 3400);
	}

	function jumpToTicker(root, id, dialog) {
		const target = root.querySelector('#evt-' + CSS.escape(id));
		if (!target) return;
		if (dialog._player) dialog._player.skipRestore = true;
		dialog.close();
		root.querySelector('.mc-tabs a[href="#live"]').click();
		root.querySelector('.mc-filter[data-filter="all"]').click();
		updateControls(root);
		target.scrollIntoView({block: 'nearest', behavior: 'instant'});
		target.setAttribute('tabindex', '-1');
		requestAnimationFrame(() => target.focus({preventScroll: true}));
	}

	function init(root) {
        const tabKey = 'rmd.match-tab.' + root.dataset.matchId;
        const tabs = Array.from(root.querySelectorAll('#reportTab a[data-toggle="tab"]'));
        const params = new URLSearchParams(location.search);
        if (window.jQuery?.fn.tab && !params.has('tab')) {
            try {
                const selected = location.hash || localStorage.getItem(tabKey);
                const link = tabs.find(tab => tab.getAttribute('href') === selected);
                if (link) window.jQuery(link).tab('show');
            } catch (_) {
                // The match stays usable when storage is disabled.
            }
        }
        if (window.jQuery) {
            window.jQuery(tabs).on('shown', function () {
                try { localStorage.setItem(tabKey, this.getAttribute('href')); } catch (_) {}
            });
        }
		const playerDialog = root.querySelector('#se-player-dialog');
		if (playerDialog) window.MatchPlayerAnalysis?.init(root, playerDialog, jumpToTicker);
        const requestedPlayer = new URLSearchParams(window.location.search).get('analysis_player');
        if (/^[1-9][0-9]*$/.test(requestedPlayer || '') && playerDialog && window.MatchPlayerAnalysis
            && typeof playerDialog.showModal === 'function') {
            requestAnimationFrame(() => {
                const trigger = findPlayer(root, requestedPlayer);
                if (trigger && !playerDialog.open) openPlayer(root, playerDialog, trigger, trigger);
            });
        }
		playerDialog?.addEventListener('close', function () {
			if (!playerDialog._player || playerDialog._player.skipRestore) return;
			const {id, region, stage, opener} = playerDialog._player;
			const nextFocus = opener.isConnected ? opener : findPlayer(root, id, region, stage);
			(nextFocus || root.querySelector('.mc-tabs li.active a'))?.focus({preventScroll: true});
		});
		const reader = root.querySelector('#reportarea');
		const chart = root.querySelector('.se-momentum');
		if (chart) updateChart(chart, chart);
		if (reader) reader.addEventListener('scroll', function () { readerControls(root); }, {passive: true});

		root.addEventListener('change', function (event) {
			if (event.target.matches('[data-se-only-highlights]')) {
				const filter = event.target.checked ? 'highlight' : 'all';
				root.querySelector('.mc-filter[data-filter="' + filter + '"]').click();
				readerControls(root);
			}
		});
		root.addEventListener('click', function (event) {
			const control = event.target.closest('button, a');
			if (!control || !root.contains(control)) return;
			if (window.MatchPlayerAnalysis && playerDialog && typeof playerDialog.showModal === 'function' && control.matches('[data-se-player]')) {
				event.preventDefault();
				openPlayer(root, playerDialog, control, control);
			} else if (window.MatchPlayerAnalysis && playerDialog && typeof playerDialog.showModal === 'function' && control.matches('#players-list .match-pitch-detail-row__player > a')) {
				const zoom = control.closest('.match-pitch-detail-row').querySelector('.match-pitch-node__stats');
				if (!zoom) return;
				const trigger = findPlayer(root, String(zoom.dataset.playerId));
				if (trigger) {
					event.preventDefault();
					openPlayer(root, playerDialog, trigger, control);
				} else if (root.querySelector('#playerstatistics' + CSS.escape(String(zoom.dataset.playerId)))) {
					event.preventDefault();
					zoom.click();
				}
			} else if (control.matches('[data-se-team]')) {
				team(control.closest('[data-se-lineups]'), control.dataset.seTeam);
			} else if (control.matches('[data-se-lineup-mode]')) {
				lineup(control.closest('[data-se-lineup-view]'), control.dataset.seLineupMode);
			} else if (control.matches('[data-se-open-lineups]')) {
				root.querySelector('.mc-tabs a[href="#players"]').click();
				root.querySelector('#players-list')?.scrollIntoView({block: 'nearest'});
			} else if (control.matches('[data-se-order]')) {
				order(root, control, control.getAttribute('aria-pressed') !== 'true');
			} else if (control.matches('[data-se-latest]')) {
				reader.scrollTo({
					top: reader.classList.contains('is-ascending') ? reader.scrollHeight : 0,
					behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth'
				});
			} else if (control.matches('[data-se-highlight-filter]')) {
				filterHighlights(control.closest('.se-highlight-gallery'), control.dataset.seHighlightFilter);
			} else if (control.matches('[data-se-scene-open]')) {
				const dialog = root.querySelector('#se-highlight-scene');
				dialog.querySelector('h2').textContent = control.dataset.sceneTitle;
				dialog.querySelector('[data-se-scene-text]').textContent = control.dataset.sceneText || 'Für diese Szene liegt kein weiterer Kommentar vor.';
				const link = dialog.querySelector('[data-se-scene-link]');
				link.dataset.sceneEvent = control.dataset.sceneEvent;
				link.hidden = !root.querySelector('#evt-' + CSS.escape(control.dataset.sceneEvent));
				dialog.showModal();
			} else if (control.matches('[data-se-scene-link]')) {
				event.preventDefault();
				jumpToTicker(root, control.dataset.sceneEvent, control.closest('dialog'));
			}
		});
		// Match center restores the saved ticker filter during DOM ready.
		requestAnimationFrame(function () { updateControls(root); });
	}

	window.MatchStadiumExperience = {refresh, reveal};
	document.addEventListener('DOMContentLoaded', function () {
		const root = document.querySelector('.mc-stadium');
		if (root) init(root);
	});
}());
