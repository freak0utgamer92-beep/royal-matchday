(function ($) {
	'use strict';

	function normalizePosition(value) {
		var aliases = { LA: 'LS', RA: 'RS', ST: 'MS', TW: 'T', ZOM: 'OM', ZDM: 'DM' };
		value = String(value || '').toUpperCase();
		return aliases[value] || value;
	}

	function positionsEquivalent(first, second) {
		first = normalizePosition(first);
		second = normalizePosition(second);
		if (!first || !second) { return false; }
		if (first === second) { return true; }
		return (['LM', 'LS'].indexOf(first) !== -1 && ['LM', 'LS'].indexOf(second) !== -1)
			|| (['RM', 'RS'].indexOf(first) !== -1 && ['RM', 'RS'].indexOf(second) !== -1);
	}

	function safeJson(node) {
		try {
			return JSON.parse(node ? node.textContent : '[]') || [];
		} catch (ignore) {
			return [];
		}
	}

	function initLiveControl() {
		var form = document.getElementById('matchLiveForm');
		if (!form) {
			return;
		}

		var presets = safeJson(document.getElementById('mlcFormationData'));
		var presetMap = {};
		presets.forEach(function (preset) { presetMap[preset.id] = preset; });
		var currentPreset = String(form.getAttribute('data-current-preset') || 'f442');
		var currentLabel = String(form.getAttribute('data-current-label') || 'Formation');
		var formationSelect = document.getElementById('mlcNewFormation');
		var formationInput = document.getElementById('mlcFormationPreset');
		var pollUrl = form.getAttribute('data-poll-url') || '';
		var pollBusy = false;
		var previewPlayers = Array.prototype.slice.call(form.querySelectorAll('[data-preview-slot]'));
		var originalValues = {};
		var swapSource = null;
		var dragSource = null;
		var playerDataAttributes = [
			'data-player-name', 'data-player-number', 'data-main', 'data-second', 'data-third',
			'data-original-pos', 'data-fitness', 'data-strength', 'data-effective-strength', 'data-has-yellow'
		];

		Array.prototype.slice.call(form.querySelectorAll('select[name], input[name]')).forEach(function (control) {
			if (control.name && control.type !== 'hidden') {
				originalValues[control.name] = control.value;
			}
		});

		function readPlayerState(card) {
			var state = { attributes: {} };
			playerDataAttributes.forEach(function (name) { state.attributes[name] = card.getAttribute(name) || ''; });
			var playerInput = card.querySelector('input[name^="player"]:not([name$="_pos"])');
			state.playerId = playerInput ? playerInput.value : '';
			return state;
		}

		function renderPlayerState(card, state) {
			playerDataAttributes.forEach(function (name) { card.setAttribute(name, state.attributes[name] || ''); });
			var playerInput = card.querySelector('input[name^="player"]:not([name$="_pos"])');
			if (playerInput) { playerInput.value = state.playerId || ''; }
			var number = card.querySelector('[data-player-number]');
			var name = card.querySelector('[data-player-name-label]');
			var strength = card.querySelector('[data-player-strength-label]');
			var fitness = card.querySelector('[data-player-fitness-label]');
			if (number) { number.textContent = state.attributes['data-player-number'] || ''; }
			if (name) { name.textContent = state.attributes['data-player-name'] || 'Spieler'; }
			if (strength) {
                var value = parseFloat(state.attributes['data-effective-strength'] || state.attributes['data-strength']);
                strength.textContent = Number.isFinite(value) ? value.toLocaleString('de-DE',{minimumFractionDigits:1,maximumFractionDigits:1}) : '–';
            }
			if (fitness) { fitness.textContent = state.attributes['data-fitness'] || '100'; }
			var yellow = card.querySelector('.mlc-yellow');
			if (state.attributes['data-has-yellow'] === '1' && !yellow) {
				yellow = document.createElement('i');
				yellow.className = 'mlc-yellow';
				card.appendChild(yellow);
			} else if (state.attributes['data-has-yellow'] !== '1' && yellow) {
				yellow.remove();
			}
			var secondary = [state.attributes['data-second'], state.attributes['data-third']].filter(Boolean).join('/');
			card.title = 'HP ' + (state.attributes['data-main'] || '–') + (secondary ? ' · NP ' + secondary : '');
			var swapButton = card.querySelector('[data-swap-player]');
			if (swapButton) {
				swapButton.setAttribute('aria-label', 'Position von ' + (state.attributes['data-player-name'] || 'Spieler') + ' mit einem anderen Spieler tauschen');
			}
		}

		var originalPlayerStates = previewPlayers.map(function (card) { return readPlayerState(card); });
		var originalSlotLayouts = previewPlayers.map(function (card) {
			var positionInput = card.querySelector('[data-position-input]');
			return { left: card.style.left, top: card.style.top, position: positionInput ? positionInput.value : '' };
		});

		function restoreOriginalSlotLayouts() {
			previewPlayers.forEach(function (card, index) {
				var layout = originalSlotLayouts[index];
				if (!layout) { return; }
				card.style.left = layout.left;
				card.style.top = layout.top;
				var positionInput = card.querySelector('[data-position-input]');
				if (positionInput) { positionInput.value = layout.position; }
			});
		}

		function clearSwapSource() {
			previewPlayers.forEach(function (card) { card.classList.remove('is-swap-source'); });
			swapSource = null;
		}

		function selectPlayerForSwap(card) {
			if (!card) { return; }
			if (!swapSource) {
				swapSource = card;
				card.classList.add('is-swap-source');
				return;
			}
			if (swapSource === card) {
				clearSwapSource();
				return;
			}
			var firstState = readPlayerState(swapSource);
			var secondState = readPlayerState(card);
			renderPlayerState(swapSource, secondState);
			renderPlayerState(card, firstState);
			clearSwapSource();
			updateFormation(false);
		}

		function swapPlayerStates(firstCard, secondCard) {
			if (!firstCard || !secondCard || firstCard === secondCard) { return; }
			var firstState = readPlayerState(firstCard);
			var secondState = readPlayerState(secondCard);
			renderPlayerState(firstCard, secondState);
			renderPlayerState(secondCard, firstState);
			clearSwapSource();
			updateFormation(false);
		}

		function optionText(select) {
			return select && select.selectedIndex >= 0 ? select.options[select.selectedIndex].text : '';
		}

		function suitability(player, position) {
			position = normalizePosition(position);
			var main = normalizePosition(player.getAttribute('data-main'));
			var second = normalizePosition(player.getAttribute('data-second'));
			var third = normalizePosition(player.getAttribute('data-third'));
			if (positionsEquivalent(position, main)) {
				return { key: 'main', label: 'Hauptposition', detail: 'Optimale Anpassung' };
			}
			if (position && (positionsEquivalent(position, second) || positionsEquivalent(position, third))) {
				return { key: 'secondary', label: 'Nebenposition', detail: 'Geringe Anpassung' };
			}
			return { key: 'wrong', label: 'Nicht optimal', detail: 'Positionsmalus möglich' };
		}

		function statePosition(state, attribute) {
			return normalizePosition((state.attributes || {})[attribute] || '');
		}

		function assignmentScore(state, position) {
			position = normalizePosition(position);
			var main = statePosition(state, 'data-main');
			var second = statePosition(state, 'data-second');
			var third = statePosition(state, 'data-third');
			var strength = parseFloat((state.attributes || {})['data-effective-strength'] || (state.attributes || {})['data-strength']) || 0;
			if (positionsEquivalent(position, main)) { return 1000000 + strength; }
			if (position && (positionsEquivalent(position, second) || positionsEquivalent(position, third))) { return 10000 + strength; }
			return strength;
		}

		function autoAssignPlayers(preset) {
			var slots = (preset.slots || []).slice(0, previewPlayers.length);
			var states = previewPlayers.map(readPlayerState);
			if (slots.length !== states.length || states.length > 20) { return; }

			var layers = [{ 0: { score: 0, path: [] } }];
			slots.forEach(function (slot, slotIndex) {
				var current = layers[slotIndex];
				var next = {};
				Object.keys(current).forEach(function (maskKey) {
					var mask = parseInt(maskKey, 10);
					states.forEach(function (state, playerIndex) {
						var bit = 1 << playerIndex;
						if (mask & bit) { return; }
						var nextMask = mask | bit;
						var candidate = {
							score: current[maskKey].score + assignmentScore(state, slot.code),
							path: current[maskKey].path.concat(playerIndex)
						};
						if (!next[nextMask] || candidate.score > next[nextMask].score) { next[nextMask] = candidate; }
					});
				});
				layers.push(next);
			});

			var fullMask = (1 << states.length) - 1;
			var best = layers[slots.length][fullMask];
			if (!best) { return; }
			slots.forEach(function (slot, index) {
				var card = form.querySelector('[data-preview-slot="' + slot.slot + '"]');
				if (card && states[best.path[index]]) { renderPlayerState(card, states[best.path[index]]); }
			});
		}

		function updateFormation(autoAssign) {
			var presetId = formationSelect ? formationSelect.value : currentPreset;
			var preset = presetMap[presetId] || presetMap[currentPreset];
			if (!preset) {
				return;
			}
			// Merely opening the page must never turn the current lineup into the
			// selected preset. The right pitch mirrors the current eleven until the
			// manager actually changes the dropdown or swaps players.
			var formationChanged = String(presetId) !== String(currentPreset);
			formationInput.value = formationChanged ? preset.id : currentPreset;
			var label = form.querySelector('[data-new-formation-label]');
			// The field is the one visible live pitch, not a second comparison view.
			// It therefore keeps naming the active formation until a different preset
			// is explicitly selected.
			if (label) { label.textContent = formationChanged ? preset.label : currentLabel; }
			if (autoAssign && formationChanged) { autoAssignPlayers(preset); }

			var changes = [];
			var counts = { main: 0, secondary: 0, wrong: 0 };
			var slots = formationChanged ? (preset.slots || []) : previewPlayers.map(function (player, index) {
				var positionInput = player.querySelector('[data-position-input]');
				return { slot: player.getAttribute('data-preview-slot') || String(index), code: positionInput ? positionInput.value : player.getAttribute('data-original-pos') };
			});
			slots.forEach(function (slot) {
				var player = form.querySelector('[data-preview-slot="' + slot.slot + '"]');
				if (!player) { return; }
				if (formationChanged) {
					player.style.left = slot.x + '%';
					player.style.top = slot.y + '%';
				}
				var position = normalizePosition(slot.code);
				var posInput = player.querySelector('[data-position-input]');
				var posLabel = player.querySelector('[data-preview-pos]');
				if (posInput) { posInput.value = position; }
				if (posLabel) { posLabel.textContent = position; }
				var fit = suitability(player, position);
				counts[fit.key] += 1;
				player.classList.remove('is-main', 'is-secondary', 'is-wrong');
				player.classList.add('is-' + fit.key);
				var oldPosition = normalizePosition(player.getAttribute('data-original-pos'));
				if (oldPosition !== position) {
					changes.push({
						name: player.getAttribute('data-player-name') || 'Spieler',
						oldPosition: oldPosition,
						newPosition: position,
						fit: fit
					});
				}
			});

			['main', 'secondary', 'wrong'].forEach(function (key) {
				var count = form.querySelector('[data-' + key + '-count]');
				if (count) { count.textContent = counts[key]; }
			});
			var countLabel = form.querySelector('[data-position-count]');
			if (countLabel) { countLabel.textContent = changes.length; }
			var list = form.querySelector('[data-position-list]');
			if (list) {
				if (!changes.length) {
					list.innerHTML = '<p class="mlc-empty">Noch keine Änderung geplant.</p>';
				} else {
					list.innerHTML = changes.map(function (change) {
						return '<article class="is-' + change.fit.key + '"><strong>' + escapeHtml(change.name) + '</strong>'
							+ '<span>' + escapeHtml(change.oldPosition) + ' → ' + escapeHtml(change.newPosition) + '</span>'
							+ '<small>' + escapeHtml(change.fit.label) + ' · ' + escapeHtml(change.fit.detail) + '</small></article>';
					}).join('');
				}
			}
			updatePlanSummary();
		}

		function escapeHtml(value) {
			return String(value == null ? '' : value).replace(/[&<>'"]/g, function (char) {
				return { '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;' }[char];
			});
		}

		function visibleSubRows() {
			return Array.prototype.slice.call(form.querySelectorAll('[data-sub-row]:not(.is-executed)'));
		}

		function refreshSubRow(row) {
			var outSelect = row.querySelector('select[name$="_out"]');
			var inSelect = row.querySelector('select[name$="_in"]');
			var status = row.querySelector('.mlc-sub-status');
			var hasBoth = outSelect && inSelect && outSelect.value && inSelect.value;
			row.classList.toggle('is-planned', !!hasBoth);
			if (status) { status.textContent = hasBoth ? 'Geplant' : 'Offen'; }
			if (hasBoth) {
				var minute = row.querySelector('input[name$="_minute"]');
				if (minute && !minute.value) { minute.value = form.getAttribute('data-next-minute') || ''; }
			}
		}

		function ensureSubRows(amount) {
			var rows = visibleSubRows();
			var visibleCount = rows.filter(function (row) { return !row.classList.contains('is-hidden'); }).length;
			rows.forEach(function (row) {
				if (visibleCount < amount && row.classList.contains('is-hidden')) {
					row.classList.remove('is-hidden');
					visibleCount += 1;
				}
			});
		}

		function clearSubRow(row) {
			row.querySelectorAll('select').forEach(function (select) { select.selectedIndex = 0; });
			var minute = row.querySelector('input[name$="_minute"]');
			if (minute) { minute.value = ''; }
			refreshSubRow(row);
			if (parseInt(row.getAttribute('data-sub-row'), 10) > 2) { row.classList.add('is-hidden'); }
			updatePlanSummary();
		}

		function changedTactics() {
			var changes = [];
			Array.prototype.slice.call(form.querySelectorAll('.mlc-tactic-row select')).forEach(function (select) {
				var current = String(select.getAttribute('data-current'));
				if (String(select.value) !== current) {
					var label = select.closest('.mlc-tactic-row').querySelector(':scope > span');
					var oldLabel = select.getAttribute('data-current-label') || current;
					changes.push((label ? label.textContent : 'Taktik') + ': ' + oldLabel + ' → ' + optionText(select));
				}
			});
			var offensive = form.querySelector('input[name="offensive"]');
			if (offensive && String(offensive.value) !== String(offensive.getAttribute('data-current'))) {
				changes.push('Offensivität: ' + offensive.getAttribute('data-current') + '% → ' + offensive.value + '%');
			}
			return changes;
		}

		function plannedSubs() {
			var changes = [];
			visibleSubRows().forEach(function (row) {
				var outSelect = row.querySelector('select[name$="_out"]');
				var inSelect = row.querySelector('select[name$="_in"]');
				if (outSelect && inSelect && outSelect.value && inSelect.value) {
					changes.push(optionText(outSelect).split(' · ')[0] + ' → ' + optionText(inSelect).split(' · ')[0]);
				}
			});
			return changes;
		}

		function updatePlanSummary() {
			var summary = form.querySelector('[data-plan-summary]');
			if (!summary) { return; }
			var rows = [];
			var selectedPreset = formationSelect ? formationSelect.value : currentPreset;
			if (selectedPreset !== currentPreset) {
				rows.push(['Formation', currentLabel + ' → ' + ((presetMap[selectedPreset] || {}).label || selectedPreset)]);
			}
			var positionCount = parseInt((form.querySelector('[data-position-count]') || {}).textContent || '0', 10);
			if (positionCount) { rows.push(['Positionen', positionCount + ' Änderung' + (positionCount === 1 ? '' : 'en')]); }
			var tactics = changedTactics();
			if (tactics.length) { rows.push(['Taktik', tactics.join('<br>')]); }
			var subs = plannedSubs();
			if (subs.length) { rows.push(['Wechsel', subs.length + ' geplant<br>' + subs.map(escapeHtml).join('<br>')]); }
			if (!rows.length) {
				summary.innerHTML = '<p class="mlc-empty">Noch keine Abweichung vom aktuellen Matchplan.</p>';
				return;
			}
			summary.innerHTML = rows.map(function (row) {
				return '<div class="mlc-plan-item"><strong>' + escapeHtml(row[0]) + '</strong><span>' + row[1] + '</span></div>';
			}).join('');
		}

		function setIfAvailable(name, value) {
			var select = form.querySelector('[name="' + name + '"]');
			if (!select) { return; }
			var exists = Array.prototype.some.call(select.options, function (option) { return String(option.value) === String(value); });
			if (exists) { select.value = value; }
		}

		function setValue(name, value) {
			var control = form.querySelector('[name="' + name + '"]');
			if (!control) { return; }
			if (control.tagName === 'SELECT') {
				setIfAvailable(name, value);
			} else {
				control.value = value;
			}
		}

		function resetAll() {
			Object.keys(originalValues).forEach(function (name) {
				var control = form.elements[name];
				if (control && typeof control.value !== 'undefined') { control.value = originalValues[name]; }
			});
			if (formationSelect) { formationSelect.value = currentPreset; }
			previewPlayers.forEach(function (card, index) {
				if (originalPlayerStates[index]) { renderPlayerState(card, originalPlayerStates[index]); }
			});
			restoreOriginalSlotLayouts();
			clearSwapSource();
			visibleSubRows().forEach(function (row) {
				var no = parseInt(row.getAttribute('data-sub-row'), 10);
				var hasPlan = row.querySelector('select[name$="_out"]').value || row.querySelector('select[name$="_in"]').value;
				row.classList.toggle('is-hidden', no > 2 && !hasPlan);
				refreshSubRow(row);
			});
			refreshTactics();
			updateFormation(false);
		}

		function refreshTactics() {
			var offensive = form.querySelector('input[name="offensive"]');
			var output = form.querySelector('output[for="offensive"]');
			if (offensive && output) { output.textContent = offensive.value + '%'; }
			syncLegacyTacticFlags();
			Array.prototype.slice.call(form.querySelectorAll('.mlc-tactic-row select')).forEach(function (select) {
				select.closest('.mlc-tactic-row').classList.toggle('is-changed', String(select.value) !== String(select.getAttribute('data-current')));
			});
			updatePlanSummary();
		}

		function syncLegacyTacticFlags() {
			var mid = form.querySelector('[name="tactic_mid"]');
			var att = form.querySelector('[name="tactic_att"]');
			var longpasses = form.querySelector('input[name="longpasses"]');
			var counterattacks = form.querySelector('input[name="counterattacks"]');
			if (longpasses && mid) {
				longpasses.value = String(mid.value) === 'long_balls' ? '1' : '0';
			}
			if (counterattacks && att) {
				counterattacks.value = String(att.value) === 'counter' ? '1' : '0';
			}
		}

		// A formation only changes the eleven's tactical slots. Never reshuffle
		// the manager's players automatically; swaps remain an explicit action.
		if (formationSelect) { formationSelect.addEventListener('change', function () { clearSwapSource(); updateFormation(false); }); }
		// Der visuelle Picker arbeitet mit dem sichtbaren Select. Vor jedem
		// Absenden die eindeutige Preset-ID nochmals in das POST-Feld spiegeln.
		// Das ist insbesondere für breite/enge Varianten mit gleichem Setup nötig.
		form.addEventListener('submit', function () {
			if (formationSelect && formationInput && formationSelect.value) {
				formationInput.value = formationSelect.value;
			}
		});
		previewPlayers.forEach(function (card) {
			card.addEventListener('dragstart', function (event) {
				dragSource = card;
				clearSwapSource();
				card.classList.add('is-dragging');
				if (event.dataTransfer) {
					event.dataTransfer.effectAllowed = 'move';
					event.dataTransfer.setData('text/plain', card.getAttribute('data-preview-slot') || '');
				}
			});
			card.addEventListener('dragover', function (event) {
				if (dragSource && dragSource !== card) {
					event.preventDefault();
					card.classList.add('is-drag-over');
				}
			});
			card.addEventListener('dragleave', function () { card.classList.remove('is-drag-over'); });
			card.addEventListener('drop', function (event) {
				event.preventDefault();
				card.classList.remove('is-drag-over');
				if (dragSource && dragSource !== card) { swapPlayerStates(dragSource, card); }
			});
			card.addEventListener('dragend', function () {
				previewPlayers.forEach(function (node) { node.classList.remove('is-dragging', 'is-drag-over'); });
				dragSource = null;
			});
		});
		form.addEventListener('input', function (event) {
			if (event.target.matches('.mlc-tactic-row select, input[name="offensive"]')) { refreshTactics(); }
			if (event.target.closest('[data-sub-row]')) { refreshSubRow(event.target.closest('[data-sub-row]')); updatePlanSummary(); }
		});
		form.addEventListener('change', function (event) {
			if (event.target.matches('.mlc-tactic-row select, input[name="offensive"]')) { refreshTactics(); }
			if (event.target.closest('[data-sub-row]')) { refreshSubRow(event.target.closest('[data-sub-row]')); updatePlanSummary(); }
		});
		form.addEventListener('click', function (event) {
			var addButton = event.target.closest('[data-add-sub]');
			var countButton = event.target.closest('[data-sub-count]');
			var clearButton = event.target.closest('.mlc-clear-sub');
			var resetFormation = event.target.closest('[data-reset-formation]');
			var recommendation = event.target.closest('.mlc-recommendation');
			var quick = event.target.closest('[data-quick-action]');
			var swapButton = event.target.closest('[data-swap-player]');
			if (swapButton) {
				event.preventDefault();
				selectPlayerForSwap(swapButton.closest('[data-preview-slot]'));
			}
			if (addButton) {
				var currentlyVisible = visibleSubRows().filter(function (row) { return !row.classList.contains('is-hidden'); }).length;
				ensureSubRows(currentlyVisible + 1);
			}
			if (countButton) { ensureSubRows(parseInt(countButton.getAttribute('data-sub-count'), 10) || 1); }
			if (clearButton) { clearSubRow(clearButton.closest('[data-sub-row]')); }
			if (resetFormation) {
				if (formationSelect) { formationSelect.value = currentPreset; }
				previewPlayers.forEach(function (card, index) {
					if (originalPlayerStates[index]) { renderPlayerState(card, originalPlayerStates[index]); }
				});
				restoreOriginalSlotLayouts();
				updateFormation(false);
			}
			if (recommendation) {
				var available = visibleSubRows().filter(function (row) {
					return !row.querySelector('select[name$="_out"]').value && !row.querySelector('select[name$="_in"]').value;
				});
				if (!available.length) {
					var currentRows = visibleSubRows().filter(function (row) { return !row.classList.contains('is-hidden'); }).length;
					ensureSubRows(currentRows + 1);
				}
				var free = visibleSubRows().filter(function (row) {
					return !row.querySelector('select[name$="_out"]').value && !row.querySelector('select[name$="_in"]').value;
				})[0];
				if (free) {
					free.classList.remove('is-hidden');
					free.querySelector('select[name$="_out"]').value = recommendation.getAttribute('data-out-id') || '';
					free.querySelector('select[name$="_in"]').value = recommendation.getAttribute('data-in-id') || '';
					refreshSubRow(free);
					free.scrollIntoView({ behavior: 'smooth', block: 'center' });
					updatePlanSummary();
				}
			}
			if (quick) {
				var action = quick.getAttribute('data-quick-action');
				if (action === 'reset') {
					resetAll();
				} else if (action === 'defend') {
					setIfAvailable('tactic_def', 'deep_line');
					setValue('tempo', 'calm');
					setValue('buildup_risk', 'safe');
					setValue('defensive_width', 'narrow');
					setIfAvailable('press_def', '1');
					var defensiveOffense = form.querySelector('input[name="offensive"]');
					if (defensiveOffense) { defensiveOffense.value = Math.max(20, parseInt(defensiveOffense.value, 10) - 20); }
					updateFormation(false); refreshTactics();
				} else if (action === 'control') {
					setValue('tempo', 'calm');
					setValue('buildup_risk', 'safe');
					var controlOffense = form.querySelector('input[name="offensive"]');
					if (controlOffense) { controlOffense.value = Math.max(35, parseInt(controlOffense.value, 10) - 10); }
					refreshTactics();
				} else if (action === 'counter') {
					setIfAvailable('tactic_att', 'counter');
					setIfAvailable('tactic_mid', 'long_balls');
					setValue('tempo', 'high');
					setValue('buildup_risk', 'risky');
					var counterOffense = form.querySelector('input[name="offensive"]');
					if (counterOffense) { counterOffense.value = Math.max(50, parseInt(counterOffense.value, 10)); }
					refreshTactics();
				} else if (action === 'attack') {
					setValue('tempo', 'high');
					setValue('buildup_risk', 'risky');
					setIfAvailable('press_att', '2');
					var attackOffense = form.querySelector('input[name="offensive"]');
					if (attackOffense) { attackOffense.value = Math.min(88, parseInt(attackOffense.value, 10) + 15); }
					refreshTactics();
				} else if (action === 'all-in') {
					setValue('tempo', 'high');
					setValue('buildup_risk', 'risky');
					setValue('attacking_width', 'wide');
					setIfAvailable('press_att', '2');
					setIfAvailable('press_mid', '2');
					var allInOffense = form.querySelector('input[name="offensive"]');
					if (allInOffense) { allInOffense.value = 92; }
					refreshTactics();
				}
			}
		});

		form.addEventListener('submit', function (event) {
			syncLegacyTacticFlags();
			var outgoing = {};
			var incoming = {};
			var invalid = '';
			plannedSubs();
			visibleSubRows().forEach(function (row) {
				var outId = row.querySelector('select[name$="_out"]').value;
				var inId = row.querySelector('select[name$="_in"]').value;
				if ((outId && !inId) || (!outId && inId)) { invalid = 'Bitte bei jedem Wechsel Spieler raus und Spieler rein auswählen.'; }
				if (outId && inId && outId === inId) { invalid = 'Ein Spieler kann nicht gegen sich selbst ausgewechselt werden.'; }
				if (outId && outgoing[outId]) { invalid = 'Ein Spieler kann nur einmal ausgewechselt werden.'; }
				if (inId && incoming[inId]) { invalid = 'Ein Ersatzspieler kann nur einmal eingewechselt werden.'; }
				if (outId) { outgoing[outId] = true; }
				if (inId) { incoming[inId] = true; }
			});
			if (invalid) { event.preventDefault(); window.alert(invalid); }
		});

		var halftime = form.querySelector('[data-halftime-seconds]');
		if (halftime) {
			var remaining = parseInt(halftime.textContent, 10) || 0;
			window.setInterval(function () {
				remaining = Math.max(0, remaining - 1);
				halftime.textContent = remaining;
			}, 1000);
		}

		function refreshLiveFragments() {
			if (!pollUrl || pollBusy || document.hidden) { return; }
			pollBusy = true;
			window.fetch(pollUrl, {
				credentials: 'same-origin',
				headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-Live-Match-Fragment': '1' }
			}).then(function (response) {
				if (!response.ok) { throw new Error('Live status unavailable'); }
				return response.text();
			}).then(function (html) {
				var parsed = new window.DOMParser().parseFromString(html, 'text/html');
				var sourceForm = parsed.querySelector('#matchLiveForm');
				if (!sourceForm) { return; }
				var sourceMinute = parseInt(sourceForm.getAttribute('data-current-minute'), 10) || 0;
				var currentMinute = parseInt(form.getAttribute('data-current-minute'), 10) || 0;
				if (sourceMinute < currentMinute) { return; }
				form.setAttribute('data-current-minute', String(sourceMinute));
				form.setAttribute('data-next-minute', sourceForm.getAttribute('data-next-minute') || String(sourceMinute + 1));
				['header', 'coach', 'events'].forEach(function (name) {
					var source = sourceForm.querySelector('[data-live-fragment="' + name + '"]');
					var target = form.querySelector('[data-live-fragment="' + name + '"]');
					if (source && target) { target.innerHTML = source.innerHTML; }
				});
			}).catch(function () {
				// Der nächste Poll versucht es erneut; Formulareingaben bleiben unangetastet.
			}).then(function () { pollBusy = false; });
		}

		visibleSubRows().forEach(refreshSubRow);
		refreshTactics();
		updateFormation(false);
		if (pollUrl && window.fetch && window.DOMParser) {
			window.setInterval(refreshLiveFragments, 2000);
		}
	}

	$(initLiveControl);
})(jQuery);
