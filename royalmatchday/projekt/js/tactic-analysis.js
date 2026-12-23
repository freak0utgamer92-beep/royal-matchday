/*
 * Live tactical analysis for formation screen.
 * Generates clear strengths/weaknesses from setup, tactics and selected players.
 */
(function() {
	function toInt(v, fallback) {
		var n = parseInt(v, 10);
		return isNaN(n) ? (fallback || 0) : n;
	}

	function clamp(v, min, max) {
		return Math.max(min, Math.min(max, v));
	}

	function getSetupParts() {
		var setupEl = document.querySelector('.js-formation-setup');
		var setupStr = setupEl ? (setupEl.value || '') : '';
		var p = setupStr.split('-');
		while (p.length < 6) {
			p.push('0');
		}
		return {
			defense: toInt(p[0], 4),
			dm: toInt(p[1], 0),
			midfield: toInt(p[2], 3),
			om: toInt(p[3], 0),
			striker: toInt(p[4], 2),
			outside: toInt(p[5], 0)
		};
	}

	function backThreeSupport(setup) {
		if (setup.defense !== 3) {
			return 0;
		}
		if (setup.midfield >= 5) {
			return 1.15;
		}
		if (setup.midfield >= 4) {
			return 0.95;
		}
		if (setup.dm >= 1 && setup.midfield >= 2) {
			return 0.85;
		}
		if (setup.dm >= 1) {
			return 0.75;
		}
		if (setup.midfield >= 3) {
			return 0.65;
		}
		return 0.45;
	}

	function effectiveDefenseLine(setup) {
		if (setup.defense !== 3) {
			return setup.defense;
		}
		return setup.defense + backThreeSupport(setup);
	}

	function getLineSelectValue(id, fallback) {
		var el = document.getElementById(id);
		return el ? (el.value || fallback) : fallback;
	}

	function getPlayerFactors() {
		var total = 0;
		var strengthSum = 0;
		var fitScore = 0;

		for (var i = 1; i <= 11; i++) {
			var pidEl = document.getElementById('player' + i);
			var posEl = document.getElementById('player' + i + '_pos');
			if (!pidEl || !posEl || !pidEl.value) {
				continue;
			}
			var playerDiv = document.getElementById('playerinfo' + pidEl.value);
			if (!playerDiv) {
				continue;
			}

			total++;
			var str = toInt(playerDiv.getAttribute('data-strength'), 55);
			strengthSum += str;

			var assigned = (posEl.value || '').split('.')[0];
			var mainPos = (playerDiv.getAttribute('data-mainposition') || '').split('.')[0];
			var secondPos = (playerDiv.getAttribute('data-secondposition') || '').split('.')[0];
			var thirdPos = (playerDiv.getAttribute('data-thirdposition') || '').split('.')[0];

			if (assigned && mainPos && assigned === mainPos) {
				fitScore += 1.0;
			} else if (assigned && secondPos && assigned === secondPos) {
				fitScore += 0.65;
			} else if (assigned && thirdPos && assigned === thirdPos) {
				fitScore += 0.65;
			} else {
				fitScore += 0.25;
			}
		}

		if (!total) {
			return { avgStrength: 55, fitRatio: 0.5, selected: 0 };
		}
		return {
			avgStrength: strengthSum / total,
			fitRatio: fitScore / total,
			selected: total
		};
	}

	function uniquePush(arr, value, max) {
		if (arr.indexOf(value) === -1 && arr.length < max) {
			arr.push(value);
		}
	}

	function renderList(listEl, items, prefixSign) {
		if (!listEl) return;
		var html = '';
		for (var i = 0; i < items.length; i++) {
			var sign = prefixSign === '+' ? '<span style="color:#2a8f2a;">+ </span>' : '<span style="color:#c0392b;">- </span>';
			html += '<li>' + sign + items[i] + '</li>';
		}
		listEl.innerHTML = html;
	}

	function renderProfile(values) {
		var map = {
			offense: ['tacticProfileOffense', 'tacticProfileOffenseValue'],
			defense: ['tacticProfileDefense', 'tacticProfileDefenseValue'],
			control: ['tacticProfileControl', 'tacticProfileControlValue'],
			wings: ['tacticProfileWings', 'tacticProfileWingsValue'],
			pressing: ['tacticProfilePressing', 'tacticProfilePressingValue'],
			risk: ['tacticProfileRisk', 'tacticProfileRiskValue']
		};
		Object.keys(map).forEach(function(key) {
			var value = clamp(Math.round(values[key]), 1, 10);
			var bar = document.getElementById(map[key][0]);
			var label = document.getElementById(map[key][1]);
			if (bar) bar.style.width = (value * 10) + '%';
			if (label) label.textContent = value + '/10';
		});
	}

	function renderEffect(id, direction) {
		var el = document.getElementById(id);
		if (!el) return;
		el.className = direction > 0 ? 'up' : (direction < 0 ? 'down' : 'neutral');
		el.textContent = direction > 0 ? '↑' : (direction < 0 ? '↓' : '—');
	}

	function renderEffects(options, values) {
		var passing = 0;
		var vertical = 0;
		var crosses = 0;
		var central = 0;
		var restDefense = 0;
		var counterRisk = 0;
		var duels = 0;
		var stamina = 0;
		var focus = options.attackFocus || 'balanced';
		if (options.tempo === 'calm') passing++; 
		if (options.tempo === 'high') { vertical++; counterRisk++; stamina++; }
		if (options.buildupRisk === 'safe') { passing++; vertical--; }
		if (options.buildupRisk === 'risky') { vertical++; passing--; counterRisk++; }
		if (options.attackingWidth === 'wide' || options.tacticAtt === 'wings') crosses++;
		if (options.attackingWidth === 'narrow' || options.tacticAtt === 'center') central++;
		if (options.defensiveWidth === 'narrow') { central++; counterRisk++; }
		if (options.defensiveWidth === 'wide') restDefense++;
		if (options.tacticDef === 'deep_line') { restDefense++; vertical--; }
		if (options.tacticDef === 'high_line') { vertical++; restDefense--; counterRisk++; }
		if (options.leadManagement === 'protect') { restDefense++; vertical--; }
		if (options.trailing70 === 'all_in' || options.trailing85 === 'all_in') { restDefense--; counterRisk++; stamina++; }
		if (values.pressing >= 7) { duels++; stamina++; }
		if (values.pressing <= 4) duels--;
		renderEffect('tacticEffectPassing', passing);
		renderEffect('tacticEffectVertical', vertical);
		renderEffect('tacticEffectCrosses', crosses);
		renderEffect('tacticEffectCentral', central);
		renderEffect('tacticEffectRestDefense', restDefense);
		/* More counter risk is a negative effect even though its score rises. */
		renderEffect('tacticEffectCounterRisk', counterRisk ? -1 : 0);
		renderEffect('tacticEffectDuels', duels);
		/* Higher demand is visually red. */
		renderEffect('tacticEffectStamina', stamina ? -1 : 0);
		var focusEl = document.getElementById('tacticEffectFocus');
		var leftEl = document.getElementById('tacticEffectLeftLoad');
		var rightEl = document.getElementById('tacticEffectRightLoad');
		if (focusEl) { focusEl.textContent = ({ balanced: 'Ausgewogen', left: 'Links', center: 'Zentrum', right: 'Rechts' })[focus] || 'Ausgewogen'; focusEl.className = 'neutral'; }
		if (leftEl) { leftEl.textContent = focus === 'left' ? '↑' : (focus === 'right' || focus === 'center' ? '↓' : '—'); leftEl.className = focus === 'left' ? 'up' : (focus === 'balanced' ? 'neutral' : 'down'); }
		if (rightEl) { rightEl.textContent = focus === 'right' ? '↑' : (focus === 'left' || focus === 'center' ? '↓' : '—'); rightEl.className = focus === 'right' ? 'up' : (focus === 'balanced' ? 'neutral' : 'down'); }
	}

	function calculateAnalysis() {
		var t = window.tacticAnalysisTexts || {};
		var setup = getSetupParts();
		var offensive = toInt(document.getElementById('offensive') ? document.getElementById('offensive').value : 40, 40);
		var tacticDef = getLineSelectValue('tactic_def', 'deep_line');
		var tacticMid = getLineSelectValue('tactic_mid', 'short_passing');
		var tacticAtt = getLineSelectValue('tactic_att', 'wings');
		var pressDef = toInt(getLineSelectValue('press_def', '1'), 1);
		var pressMid = toInt(getLineSelectValue('press_mid', '1'), 1);
		var pressAtt = toInt(getLineSelectValue('press_att', '1'), 1);
		var pressAvg = (pressDef + pressMid + pressAtt) / 3.0;
		var tempo = getLineSelectValue('tempo', 'normal');
		var buildupRisk = getLineSelectValue('buildup_risk', 'balanced');
		var defensiveWidth = getLineSelectValue('defensive_width', 'normal');
		var attackingWidth = getLineSelectValue('attacking_width', 'normal');
		var attackFocus = getLineSelectValue('attack_focus', 'balanced');
		var leadManagement = getLineSelectValue('management_lead', 'planned');
		var trailing70 = getLineSelectValue('management_trailing_70', 'planned');
		var trailing85 = getLineSelectValue('management_trailing_85', 'planned');
		var p = getPlayerFactors();

		var defLine = effectiveDefenseLine(setup);
		var btSupport = backThreeSupport(setup);
		var offense = 2.5 + setup.striker * 1.4 + setup.outside * 1.2 + setup.om * 0.6 + (offensive - 40) / 14;
		var defense = 2.5 + defLine * 1.1 + setup.dm * 0.9 - setup.striker * 0.25 - setup.outside * 0.25 - (offensive - 40) / 20;
		if (btSupport >= 0.95) {
			defense += 0.35;
		} else if (btSupport >= 0.75) {
			defense += 0.2;
		}
		var control = 2.0 + (setup.dm + setup.midfield + setup.om) * 0.95;
		var wings = 2.0 + ((setup.midfield >= 2) ? 2.0 : 0.5) + setup.outside * 1.4;
		var pressing = 2.0 + pressAvg * 2.2;
		/* Start risk before applying structural settings. This keeps every live
		 * modifier (tempo, risk, width and focus) part of the displayed profile. */
		var risk = 5 + (offense - 6) * 0.55 + (pressing - 6) * 0.45
			+ (tacticDef === 'high_line' ? 0.8 : 0) - (defense - 6) * 0.55;

		if (tacticMid === 'short_passing' || tacticMid === 'center_play') control += 1.2;
		if (tacticMid === 'overload') control += 0.8;
		if (tacticMid === 'wing_play' || tacticMid === 'wide_play') wings += 1.4;
		if (tacticMid === 'long_balls') control -= 0.8;
		if (tacticAtt === 'wings') wings += 1.1;
		if (tacticAtt === 'center') control += 0.8;
		if (tacticAtt === 'long_shots') offense -= 0.4;
		if (tacticDef === 'high_line') {
			pressing += 0.8;
			defense -= 0.2;
		}
		if (tacticDef === 'deep_line') {
			defense += 0.8;
			pressing -= 0.6;
		}
		if (tempo === 'calm') { control += 0.8; offense -= 0.25; risk -= 0.35; }
		if (tempo === 'high') { offense += 0.45; pressing += 0.35; risk += 0.85; }
		if (buildupRisk === 'safe') { control += 0.45; risk -= 0.75; offense -= 0.25; }
		if (buildupRisk === 'risky') { offense += 0.55; risk += 1.05; control -= 0.15; }
		if (defensiveWidth === 'narrow') { defense += 0.4; wings -= 0.5; }
		if (defensiveWidth === 'wide') { wings += 0.35; control -= 0.35; }
		if (attackingWidth === 'narrow') { control += 0.45; wings -= 0.8; }
		if (attackingWidth === 'wide') { wings += 0.9; control -= 0.25; risk += 0.25; }
		if (attackFocus === 'left' || attackFocus === 'right') { risk += 0.2; }
		if (attackFocus === 'center') { control += 0.2; wings -= 0.2; }
		if (leadManagement === 'control') { control += 0.35; risk -= 0.3; }
		if (leadManagement === 'protect') { defense += 0.35; offense -= 0.4; risk -= 0.25; }
		if (trailing70 === 'attack') { offense += 0.25; risk += 0.35; }
		if (trailing70 === 'all_in') { offense += 0.45; risk += 0.7; }
		if (trailing85 === 'attack') { offense += 0.25; risk += 0.35; }
		if (trailing85 === 'all_in') { offense += 0.45; wings += 0.25; risk += 0.8; }

		offense += (p.avgStrength - 60) / 18 + (p.fitRatio - 0.7) * 1.4;
		defense += (p.avgStrength - 60) / 22 + (p.fitRatio - 0.7) * 1.6;
		control += (p.avgStrength - 60) / 20 + (p.fitRatio - 0.7) * 1.8;
		wings += (p.fitRatio - 0.7) * 1.2;
		pressing += (p.avgStrength - 60) / 25;

		offense = clamp(offense, 1, 10);
		defense = clamp(defense, 1, 10);
		control = clamp(control, 1, 10);
		wings = clamp(wings, 1, 10);
		pressing = clamp(pressing, 1, 10);

		risk -= (p.fitRatio - 0.7) * 1.0;
		risk = clamp(risk, 1, 10);

		var strengths = [];
		var weaknesses = [];

		if (control >= 7) uniquePush(strengths, t.sStrongCenter || 'Starkes Zentrum', 5);
		if (control <= 4) uniquePush(weaknesses, t.wCenter || 'Schwaches Zentrum', 5);
		if (wings >= 7) uniquePush(strengths, t.sWings || 'Gefaehrliche Fluegelangriffe', 5);
		if (wings <= 4) uniquePush(weaknesses, t.wWingDef || 'Schwache Fluegelstruktur', 5);
		if (defense >= 7) uniquePush(strengths, t.sDefStructure || 'Gute Defensivstruktur', 5);
		if (setup.defense === 3 && btSupport >= 0.85) {
			uniquePush(strengths, t.sBackThree || 'Dreierkette mit Fluegel-/Sechserstuetze', 5);
		}
		if (defense <= 4) uniquePush(weaknesses, t.wDefWeak || 'Defensive anfaellig', 5);
		if (setup.defense === 3 && btSupport < 0.65) {
			uniquePush(weaknesses, t.wBackThreeOpen || 'Dreierkette ohne ausreichende Breite', 5);
		}
		if (offense >= 7) uniquePush(strengths, t.sGoalThreat || 'Hohe Torgefahr', 5);
		if (offense <= 4) uniquePush(weaknesses, t.wChances || 'Geringe Torchancen', 5);
		if (pressing >= 7) uniquePush(strengths, t.sPressing || 'Effektives Pressing', 5);
		if (pressing <= 4) uniquePush(weaknesses, t.wPressing || 'Schwaches Pressing', 5);
		if (risk >= 7) uniquePush(weaknesses, t.wCounter || 'Anfaellig fuer Konter', 5);
		if (risk <= 3) uniquePush(strengths, t.sCoverage || 'Gute Absicherung', 5);
		if (tempo === 'high') uniquePush(weaknesses, 'Konditionsintensiv und fehleranfälliger', 5);
		if (buildupRisk === 'risky') uniquePush(weaknesses, 'Gefährliche Ballverluste im Aufbau möglich', 5);
		if (attackingWidth === 'wide') uniquePush(weaknesses, 'Größere Abstände im Zentrum', 5);
		if (attackingWidth === 'narrow') uniquePush(weaknesses, 'Außenbahnen weniger natürlich besetzt', 5);
		if (attackFocus !== 'balanced') uniquePush(weaknesses, 'Angriffe werden berechenbarer und die Gegenseite weniger eingebunden', 5);
		if (defensiveWidth === 'narrow') uniquePush(weaknesses, 'Außenräume können geöffnet werden', 5);
		if (defensiveWidth === 'wide') uniquePush(weaknesses, 'Zentrale Zwischenräume werden größer', 5);
		if (leadManagement === 'protect') uniquePush(weaknesses, 'Zu frühes Absichern kann Druck einladen', 5);
		if (trailing70 === 'all_in' || trailing85 === 'all_in') uniquePush(weaknesses, 'Schwächere Restverteidigung bei Ballverlust', 5);

		if (offense >= 7 && defense <= 4) {
			uniquePush(strengths, t.sOffenseStrong || 'Offensivstark', 5);
			uniquePush(weaknesses, t.wDefWeak || 'Sehr anfaellig defensiv', 5);
		}
		if (control >= 7 && wings <= 4) {
			uniquePush(strengths, t.sStrongCenter || 'Starkes Zentrum', 5);
			uniquePush(weaknesses, t.wPredictable || 'Spiel zu berechenbar', 5);
		}

		if (p.fitRatio < 0.55) {
			uniquePush(weaknesses, t.wCreativity || 'Wenig Kreativitaet im Spielaufbau', 5);
		}
		if (p.selected < 11) {
			uniquePush(weaknesses, t.wChances || 'Geringe Torchancen', 5);
		}
		if (control >= 6.5 && tacticMid === 'short_passing') {
			uniquePush(strengths, t.sBallPossession || 'Hoher Ballbesitz', 5);
		}

		if (!strengths.length) uniquePush(strengths, t.defaultS || 'Solide Grundordnung', 5);
		if (!weaknesses.length) uniquePush(weaknesses, 'Wenig klare Spezialisierung – Gegner kann sich anpassen', 5);

		renderList(document.getElementById('tacticStrengths'), strengths, '+');
		renderList(document.getElementById('tacticWeaknesses'), weaknesses, '-');
		renderProfile({ offense: offense, defense: defense, control: control, wings: wings, pressing: pressing, risk: risk });
		renderEffects({
			tempo: tempo, buildupRisk: buildupRisk, defensiveWidth: defensiveWidth, attackingWidth: attackingWidth, attackFocus: attackFocus,
			tacticAtt: tacticAtt, tacticDef: tacticDef, leadManagement: leadManagement,
			trailing70: trailing70, trailing85: trailing85
		}, { pressing: pressing });
		var summary = document.getElementById('tacticStyleSummary');
		if (summary) {
			var tempoText = tempo === 'calm' ? 'geduldig' : (tempo === 'high' ? 'sehr schnell' : 'ausgewogen');
			var widthText = attackingWidth === 'wide' ? 'über die Flügel' : (attackingWidth === 'narrow' ? 'durch das Zentrum' : 'über beide Räume');
			var focusText = ({left:' bevorzugt über die linke Seite und versucht dort Überzahlsituationen zu erzeugen', right:' bevorzugt über die rechte Seite und versucht dort Überzahlsituationen zu erzeugen', center:' bevorzugt durch zentrale Zonen', balanced:''})[attackFocus] || '';
			summary.textContent = 'Voraussichtliche Spielweise: Das Team agiert ' + tempoText + ', baut ' + (buildupRisk === 'safe' ? 'sicher' : (buildupRisk === 'risky' ? 'risikoreich' : 'ausgewogen')) + ' auf und sucht Angriffe vor allem ' + widthText + focusText + '.';
		}
	}

	window.refreshTacticAnalysis = calculateAnalysis;

	/* The mockup workspace deliberately uses its own compact controls. The
	 * original form fields stay in the DOM (and remain the single source used by
	 * the save action); this adapter mirrors each dashboard control to that
	 * original field and emits its normal events for analysis and validation. */
	function initialiseDashboardControls() {
		var dashboardFields = document.querySelectorAll('[data-ftg-sync]');
		for (var i = 0; i < dashboardFields.length; i++) {
			(function(dashboard) {
				var sourceId = dashboard.getAttribute('data-ftg-sync');
				var source = document.getElementById(sourceId);
				if (!source) return;
				if (dashboard.tagName === 'SELECT') {
					dashboard.innerHTML = source.innerHTML;
				}
				dashboard.value = source.value;
				var valueLabel = document.getElementById('ftg-offensive-value');
				if (sourceId === 'offensive' && valueLabel) valueLabel.textContent = source.value + ' %';
				dashboard.addEventListener('input', function() {
					source.value = dashboard.value;
					if (sourceId === 'offensive' && valueLabel) valueLabel.textContent = dashboard.value + ' %';
					source.dispatchEvent(new Event('input', { bubbles: true }));
				});
				dashboard.addEventListener('change', function() {
					source.value = dashboard.value;
					source.dispatchEvent(new Event('change', { bubbles: true }));
				});
			})(dashboardFields[i]);
		}
		var popup;
		var helpTexts = {
			'Defensivverhalten': 'Bestimmt Höhe und Absicherung deiner Defensivlinie.',
			'Mittelfeldverhalten': 'Bestimmt, wie dein Mittelfeld Räume verbindet und Angriffe vorbereitet.',
			'Angriffsverhalten': 'Bestimmt die bevorzugten Angriffswege im letzten Drittel.',
			'Spieltempo': 'Ruhig bedeutet geduldiger Aufbau; hoch bedeutet mehr Vertikalität, Fehler und Konditionsbedarf.',
			'Aufbaurisiko': 'Sicher reduziert gefährliche Ballverluste. Risikoreich versucht häufiger, Linien zu überspielen.',
			'Defensive Breite': 'Eng schützt das Zentrum, breit schützt die Flügel. Beides öffnet jeweils andere Räume.',
			'Angriffsbreite': 'Eng verdichtet Kombinationen im Zentrum; breit erzeugt mehr Flügelaktionen und Flanken.',
			'Angriffsfokus': 'Legt die räumliche Priorität fest. Er erzeugt mehr Situationen auf der gewählten Seite, aber keinen Spieler- oder Torbonus.',
			'Pressing Abwehr': 'Legt fest, wie aktiv deine Abwehrreihe Druck ausübt.',
			'Pressing Mittelfeld': 'Legt fest, wie aggressiv dein Mittelfeld den Ball zurückerobert.',
			'Pressing Angriff': 'Legt fest, wie früh deine vorderste Linie den gegnerischen Aufbau stört.',
			'Spielmanagement': 'Die Mannschaft reagiert ab dem gewählten Zeitpunkt strukturell auf Führung oder Rückstand.'
		};
		document.querySelectorAll('.ftg-info').forEach(function(button) {
			button.addEventListener('click', function(event) {
				event.preventDefault();
				if (popup) popup.remove();
				popup = document.createElement('div');
				popup.className = 'ftg-help-popover';
				var title = button.getAttribute('title') || '';
				popup.textContent = helpTexts[title] || 'Diese Einstellung beeinflusst die Spielstruktur deiner Mannschaft.';
				document.body.appendChild(popup);
				var rect = button.getBoundingClientRect();
				popup.style.top = (rect.bottom + window.scrollY + 7) + 'px';
				popup.style.left = Math.max(10, rect.left + window.scrollX - 180) + 'px';
				window.setTimeout(function() { if (popup) { popup.remove(); popup = null; } }, 5000);
			});
		});
	}

	function bindEvents() {
		['offensive', 'tactic_def', 'tactic_mid', 'tactic_att', 'press_def', 'press_mid', 'press_att', 'tempo', 'buildup_risk', 'defensive_width', 'attacking_width', 'attack_focus', 'management_lead', 'management_trailing_70', 'management_trailing_85'].forEach(function(id) {
			var el = document.getElementById(id);
			if (!el) return;
			el.addEventListener('change', calculateAnalysis);
			el.addEventListener('input', calculateAnalysis);
		});

		for (var i = 1; i <= 11; i++) {
			var pid = document.getElementById('player' + i);
			var ppos = document.getElementById('player' + i + '_pos');
			if (pid) pid.addEventListener('change', calculateAnalysis);
			if (ppos) ppos.addEventListener('change', calculateAnalysis);
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', function() {
			initialiseDashboardControls();
			bindEvents();
			calculateAnalysis();
		});
	} else {
		initialiseDashboardControls();
		bindEvents();
		calculateAnalysis();
	}
})();
