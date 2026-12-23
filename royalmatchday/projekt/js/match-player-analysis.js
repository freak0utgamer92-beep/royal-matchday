(function () {
	'use strict';

	const players = new WeakMap();
	const number = new Intl.NumberFormat('de-DE', {maximumFractionDigits: 2});
	const mark = new Intl.NumberFormat('de-DE', {minimumFractionDigits: 1, maximumFractionDigits: 1});
	const positions = {T:'Torwart', LV:'Linksverteidiger', IV:'Innenverteidiger', RV:'Rechtsverteidiger',
		DM:'Defensives Mittelfeld', LM:'Linkes Mittelfeld', ZM:'Zentrales Mittelfeld', RM:'Rechtes Mittelfeld',
		OM:'Offensives Mittelfeld', LS:'Linker Flügel', MS:'Mittelstürmer', RS:'Rechter Flügel'};
	const basics = {minutes:'Einsatzzeit', number:'Rückennummer', goals:'Tore', assists:'Vorlagen', yellow:'Gelbe Karten',
		red:'Rote Karten', position:'Position',status:'Einsatzstatus',formation:'Formation'};
	const performance = {passes:'Pässe versucht', passes_ok:'Pässe angekommen', pass_pct:'Passquote',
		key_passes:'Schlüsselpässe', long_passes:'Lange Pässe', long_ok:'Lange Pässe angekommen',
		duels:'Zweikämpfe', duels_won:'Zweikämpfe gewonnen', interceptions:'Abgefangene Bälle', recoveries:'Balleroberungen',
		fouls:'Fouls', fouls_suffered:'Foul erlitten', clearances:'Klärungen', blocks:'Blocks', losses:'Ballverluste',
		shots:'Schüsse', on_target:'Schüsse aufs Tor', big_chances:'Großchancen mit Abschluss', big_missed:'Großchancen vergeben',
		dribbles:'Erfolgreiche Dribblings', crosses:'Flanken', crosses_ok:'Angekommene Flanken', offsides:'Abseits',
		saves:'Paraden', conceded:'Gegentore', penalties_saved:'Gehaltene Elfmeter', catches:'Fangaktionen',
		parries:'Abwehraktionen des Torwarts', sprint_duels:'Laufduelle gewonnen'};
	const units = {minutes:' Min.', pass_pct:' %', stamina:' %', freshness:' %'};
	const icons = {minutes:'icon-time', position:'icon-group', shots:'icon-futbol', goals:'icon-futbol',
		passes:'icon-screenshot', passes_ok:'icon-screenshot', pass_pct:'icon-bar-chart', yellow:'mpa-yellow', red:'mpa-red'};

	function element(tag, text, className) {
		const node = document.createElement(tag);
		if (text !== undefined) node.textContent = text;
		if (className) node.className = className;
		return node;
	}

	function value(key, metric) {
		if (metric === undefined || metric === null || metric === '') return '–';
		if (typeof metric !== 'number') return metric;
		return (key === 'grade' ? mark : number).format(metric) + (units[key] || '');
	}

	function note(host, text) {
		host.replaceChildren(element('p', text, 'mpa-note'));
	}

	function rows(host, labels, stats, options = {}) {
		const content = [];
		const rowsWithValues = Object.keys(labels).filter(key => stats[key] !== undefined && stats[key] !== null && stats[key] !== '');
		const previous = options.previous || {};
		for (const key of rowsWithValues) {
			const term = element('dt');
			const icon = element('i', '', icons[key] || 'icon-signal');
			icon.setAttribute('aria-hidden', 'true');
			term.append(icon, document.createTextNode(labels[key]));
			const count = element('dd', value(key, stats[key]));
			if (previous[key] !== undefined && previous[key] !== stats[key]) count.classList.add('mpa-changed');
			const row = element('div', undefined, 'mpa-row');
			row.append(term, count);
			const fraction = barFraction(key,stats);
			if (options.bars && fraction !== null) {
				const bar = element('span', undefined, 'mpa-bar' + (options.green ? ' mpa-bar--green' : ''));
				bar.setAttribute('aria-hidden', 'true');
				bar.title = units[key] === ' %' ? 'Skala 0 bis 100 Prozent' : 'Erfasster Erfolgsanteil';
				bar.style.setProperty('--fill', Math.max(0, Math.min(100, 100 * fraction)) + '%');
				row.append(bar);
			}
			content.push(row);
		}
		host.replaceChildren(...content);
		if (!content.length) note(host, options.empty || 'Für diesen Spieler sind hier keine Werte erfasst.');
	}

	function definitions(host, labels, stats, options) {
		const list = element('dl');
		rows(list, labels, stats, options);
		host.replaceChildren(list);
	}

	function setImage(image, url) {
		if (image.getAttribute('src') === url && !image.hidden) return;
		image.hidden = !url;
		if (url) image.src = url;
		else image.removeAttribute('src');
	}

	function ratingClass(grade) {
		if (!grade) return '';
		if (grade <= 1.5) return 'mpa-rated-high';
		if (grade <= 2.5) return 'mpa-rated-good';
		if (grade <= 3.5) return 'mpa-rated-medium';
		if (grade <= 4.5) return 'mpa-rated-low';
		return 'mpa-rated-poor';
	}

	function detailFromTrigger(trigger) {
		const p = trigger.dataset;
		const old = JSON.parse(p.playerStats || '{}');
		const map = {'Spielminuten':'minutes','Tore':'goals','Vorlagen':'assists','Gelbe Karten':'yellow','Rote Karten':'red',
			'Schüsse':'shots','Angekommene Pässe':'passes_ok','Gewonnene Zweikämpfe':'duels_won'};
		const stats = {};
		for (const label of Object.keys(map)) if (old[label] !== undefined) stats[map[label]] = old[label];
		return {id:p.sePlayer,name:p.playerName,position:p.playerPosition,number:Number(p.playerNumber) || 0,
			grade:Number((p.playerGrade || '').replace(',','.')) || null,profile:trigger.getAttribute('href'),status:p.playerStatus,stats};
	}

	function mergePlayer(state) {
		const remote = state.payload?.players[state.current.id];
		if (!remote) return state.current;
		return {...state.current, ...remote, position:state.current.position || remote.position,
			stats:remote.stats || {}};
	}

	function actionList(host, actions, empty) {
		if (!actions.length) {
			note(host, empty);
			return;
		}
		const list = element('ol', undefined, 'mpa-events');
		for (const action of actions) {
			const li = element('li');
			li.classList.toggle('is-highlight',!!action.important);
			const node = element(action.target ? 'button' : 'div', undefined, 'mpa-event');
			if (action.target) { node.type = 'button'; node.dataset.mpaEvent = action.target; }
			const icon = element('i', '', ['duels','defense'].includes(action.category) ? 'icon-flag' :
				(action.category === 'cards' ? (['red_card','second_yellow_card'].includes(action.type) ? 'mpa-red' : 'mpa-yellow') : 'icon-signal'));
			icon.setAttribute('aria-hidden', 'true');
			const body = element('span');
			body.append(element('b', action.title));
			if (action.text && action.text !== action.title) body.append(element('small', action.text));
			node.append(icon, element('time', action.clock + (action.shootout || !/^[0-9]+(?:\+[0-9]+)?$/.test(action.clock) ? '' : "'")), body);
			li.append(node);
			list.append(li);
		}
		host.replaceChildren(list);
	}

	function pitch(host, cells, passes, compact, selectedPass) {
		const canvas = element('canvas', undefined, 'mpa-pitch');
		canvas.width = 728;
		canvas.height = 304;
		canvas.setAttribute('role', 'img');
		canvas.setAttribute('aria-label', passes ? 'Passkarte aus Simulationszellen' : 'Aktivitätskarte aus erfassten Spielzügen');
		host.replaceChildren(canvas);
		const c = canvas.getContext('2d');
		const {width:w,height:h} = canvas;
		c.fillStyle = '#267045'; c.fillRect(0, 0, w, h);
		for (let i=0; i<10;i+=2) {
			c.fillStyle = '#ffffff13'; c.fillRect(i*w/10, 0, w/10, h);
		}
		c.strokeStyle = '#e9f8e5'; c.lineWidth = 2;
		c.strokeRect(11, 11, w-22, h-22); c.strokeRect(11, h*.24, w*.15, h*.52);
		c.strokeRect(w-11-w*.15, h*.24, w*.15, h*.52);
		c.strokeRect(11, h*.38, w*.055, h*.24); c.strokeRect(w-11-w*.055, h*.38, w*.055, h*.24);
		c.beginPath(); c.moveTo(w/2, 11); c.lineTo(w/2, h-11); c.stroke();
		c.beginPath(); c.arc(w/2,h/2,h*.14,0,2*Math.PI); c.stroke();
		const xy = ([x,y]) => [31+x*(w-62)/12,27+y*(h-54)/4];
		if (cells) {
			const max = Math.max(...Object.values(cells));
			for (const [cell, count] of Object.entries(cells)) {
				const [x,y] = xy(cell.split(':').map(Number));
				const g = c.createRadialGradient(x,y,3,x,y,36);
				g.addColorStop(0, 'rgba(255,217,61,' + (.18 + .75*count/max) + ')');
				g.addColorStop(1, 'rgba(255,142,25,0)');
				c.fillStyle = g; c.fillRect(x-36,y-36,72,72);
			}
		}
		const orderedPasses = selectedPass ? (passes || []).filter(pass => String(pass.id) !== selectedPass)
            .concat((passes || []).filter(pass => String(pass.id) === selectedPass)) : (passes || []);
        for (const pass of orderedPasses) {
			const [x,y] = xy(pass.from), [tx,ty] = xy(pass.to);
			const selected = String(pass.id) === String(selectedPass);
			c.globalAlpha = selectedPass && !selected ? .2 : .85;
			const color = pass.key ? '#76cbff' : pass.ok ? '#83ffd4' : '#ff8c9c';
			c.strokeStyle = color; c.fillStyle = color; c.lineWidth = selected ? 4 : 2;
			c.setLineDash(pass.ok ? [] : [7,5]);
			c.beginPath(); c.moveTo(x,y); c.lineTo(tx,ty); c.stroke();
			c.setLineDash([]);
			c.beginPath(); c.arc(x,y,3.5,0,2*Math.PI); c.fill();
			const angle = Math.atan2(ty-y,tx-x);
			c.beginPath(); c.moveTo(tx,ty);
			c.lineTo(tx-9*Math.cos(angle-.48),ty-9*Math.sin(angle-.48));
			c.lineTo(tx-9*Math.cos(angle+.48),ty-9*Math.sin(angle+.48)); c.closePath(); c.fill();
		}
		c.globalAlpha = 1;
		if (!compact) {
			host.append(element('p', passes ? passes.length + ' erfasste Passwege · Grün angekommen · Rot Fehlpass · Blau Schlüsselpass'
				: 'Hellere Zellen stehen für mehr erfasste Aktionen.', 'mpa-note'));
		}
	}

	const metricGroups = [
		{key:'offense', title:'Offensive', keys:['shots','on_target','goals','assists','big_chances','big_missed','dribbles','crosses','crosses_ok','offsides']},
		{key:'passes', title:'Passspiel', keys:['passes','passes_ok','pass_pct','key_passes','long_passes','long_ok','losses']},
		{key:'defense', title:'Defensive', keys:['duels','duels_won','interceptions','recoveries','fouls','fouls_suffered','clearances','blocks','sprint_duels']},
		{key:'keeper', title:'Torhüter', keys:['saves','conceded','penalties_saved','catches','parries']}
	];
	const metricLabels = {...basics, ...performance, grade:'Spielbewertung', stamina:'Kondition', freshness:'Frische'};

	function numeric(value) {
		return value !== null && value !== undefined && value !== '' && Number.isFinite(Number(value)) ? Number(value) : null;
	}

	function participation(player) {
		if (player.participation) return player.participation;
		const minutes = numeric(player.stats?.minutes);
		if (minutes !== null) return minutes > 0 ? 'used' : 'not_used';
		return player.status === 'Ersatzbank' ? 'not_used' : 'unknown';
	}

	function rating(player) {
		const grade = numeric(player.grade);
		return participation(player) !== 'not_used' && grade >= 1 && grade <= 6 ? Math.round(grade*10)/10 : null;
	}

	function photo(player) {
		const frame = element('span', undefined, 'mpa-player-photo');
		frame.append(element('span', player.name.trim().split(/\s+/).slice(0,2).map(word => word[0]).join('')));
		if (player.portrait) {
			const img = element('img'); img.src = player.portrait; img.alt = '';
			frame.append(img);
		}
		return frame;
	}

	function barFraction(key, stats) {
		const amount = numeric(stats[key]);
		if (amount === null) return null;
		if (units[key] === ' %') return amount / 100;
		const denominator = {passes_ok:'passes', duels_won:'duels', on_target:'shots', long_ok:'long_passes', crosses_ok:'crosses'}[key];
		const total = numeric(stats[denominator]);
		return denominator && total > 0 ? amount / total : null;
	}

	function performanceCards(host, player, previous) {
		host.replaceChildren();
		const s = player.stats;
		for (const group of metricGroups) {
			if (group.key === 'keeper' && !['T','Torwart'].includes(player.position)) continue;
			if (!group.keys.some(key => numeric(s[key]) !== null)) continue;
			const section = element('section', undefined, 'mpa-stat-group');
			section.append(element('h4',group.title));
			const list = element('dl');
			rows(list,Object.fromEntries(group.keys.map(key => [key,metricLabels[key]])),s,{bars:true,previous});
			section.append(list);
			host.append(section);
		}
		if (!host.children.length) note(host,'Für diesen Spieler sind keine Leistungswerte erfasst.');
		else host.append(element('p','Balken zeigen Erfolgsanteile. Nicht erfasste Statistiken werden ausgeblendet.','mpa-note'));
	}

	function inTime(item, filter, latest) {
		if (filter === 'all') return true;
		if (numeric(item.minute) === null) return false;
		if (filter === 'recent') return item.minute > Math.max(0,latest-15) && item.minute <= latest;
		const period = item.period || '';
		return filter === 'extra' ? period.startsWith('extra') : period.startsWith(filter);
	}

	function heatCells(player, filter, latest) {
		if (!Array.isArray(player.heat_samples)) return filter === 'all' ? player.cells : null;
		const cells = {};
		for (const sample of player.heat_samples) {
			if (!inTime(sample,filter,latest)) continue;
			const key = sample.cell.join(':');
			cells[key] = (cells[key] || 0) + 1;
		}
		return Object.keys(cells).length ? cells : null;
	}

	function closePicker(dialog, state, focus) {
		state.pickerOpen = false;
		dialog.querySelector('[data-mpa-picker-panel]').hidden = true;
		dialog.querySelector('[data-mpa-picker-toggle]').setAttribute('aria-expanded','false');
		const search = dialog.querySelector('[data-mpa-player-search]');
		search.setAttribute('aria-expanded','false');
		search.removeAttribute('aria-activedescendant');
		if (focus) dialog.querySelector('[data-mpa-picker-toggle]').focus();
	}

	function sizePicker(dialog) {
		const panel = dialog.querySelector('[data-mpa-picker-panel]');
		if (panel.hidden) return;
		const reader = dialog.querySelector('.mpa-reader');
		const toggle = dialog.querySelector('[data-mpa-picker-toggle]');
		if (reader.getBoundingClientRect().bottom-toggle.getBoundingClientRect().bottom < 200) {
			reader.scrollTop += Math.max(0,toggle.getBoundingClientRect().top-reader.getBoundingClientRect().top-8);
		}
		const room = reader.getBoundingClientRect().bottom-toggle.getBoundingClientRect().bottom-10;
		panel.style.maxHeight = Math.max(0,Math.min(360,room))+'px';
	}

	function pickerCandidates(state, player) {
		const rank = {used:0,unknown:1,not_used:2};
		return Object.values(state.payload?.players || {}).filter(p => String(p.id) !== String(player.id))
			.sort((a,b) => rank[participation(a)]-rank[participation(b)]
				|| (numeric(b.stats?.minutes) ?? -1)-(numeric(a.stats?.minutes) ?? -1)
				|| a.name.localeCompare(b.name,'de'));
	}

	function renderPicker(dialog, state, player, candidates) {
		const toggle = dialog.querySelector('[data-mpa-picker-toggle]');
		toggle.disabled = !candidates.length;
		const chosen = candidates.find(p => String(p.id) === state.opponent);
		dialog.querySelector('[data-mpa-choice]').textContent = chosen ? chosen.name+' ('+chosen.team+')' : 'Spieler wählen';
		const fold = value => value.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLocaleLowerCase('de');
		const options = candidates.filter(p => (state.pickerTeam === 'all' || p.side === state.pickerTeam)
			&& fold(p.name).includes(fold(state.pickerQuery)));
		state.pickerOptions = options.map(p => String(p.id));
		if (!state.pickerOptions.includes(state.pickerActive)) state.pickerActive = state.pickerOptions.includes(state.opponent) ? state.opponent : state.pickerOptions[0];
		const list = dialog.querySelector('[data-mpa-player-options]');
		const oldScroll = list.scrollTop;
		const children = [];
		let previousGroup = '';
		for (const p of options) {
			const group = participation(p);
			if (group !== previousGroup) {
				const heading = element('div',{used:'Eingesetzt',unknown:'Einsatzzeit offen',not_used:'Ohne Einsatz'}[group],'mpa-option-group');
				heading.setAttribute('role','presentation'); children.push(heading); previousGroup = group;
			}
			const option = element('button',undefined,'mpa-player-option');
			option.type = 'button'; option.tabIndex = -1; option.id = 'mpa-option-'+p.id;
			option.setAttribute('role','option'); option.setAttribute('aria-selected',String(String(p.id) === state.opponent));
			option.dataset.mpaOpponentId = p.id;
			option.classList.toggle('is-active',String(p.id) === state.pickerActive);
			const details = element('span',undefined,'mpa-option-details');
			details.append(element('strong',p.name),element('small',[p.team,positions[p.position] || p.position].filter(Boolean).join(' · ')));
			const minutes = numeric(p.stats?.minutes);
			const status = group === 'not_used' ? 'Ohne Einsatz' : minutes === null ? 'Einsatzzeit nicht erfasst' : value('minutes',minutes);
			details.append(element('small',status));
			const grade = rating(p);
			const badge = element('b',grade === null ? '–' : value('grade',grade),'mpa-option-grade '+ratingClass(grade));
			badge.title = grade === null ? 'Keine Spielbewertung' : 'Spielnote · 1 beste, 6 schlechteste';
			option.append(photo(p),details,badge);
			children.push(option);
		}
		list.replaceChildren(...children); list.scrollTop = oldScroll;
		dialog.querySelector('[data-mpa-picker-empty]').hidden = options.length > 0;
		const search = dialog.querySelector('[data-mpa-player-search]');
		if (state.pickerActive) search.setAttribute('aria-activedescendant','mpa-option-'+state.pickerActive);
		else search.removeAttribute('aria-activedescendant');
	}

	function compare(dialog, state, player) {
		const host = dialog.querySelector('[data-mpa-compare]');
		const candidates = pickerCandidates(state,player);
		if (!candidates.some(p => String(p.id) === state.opponent)) state.opponent = String(candidates[0]?.id || '');
		renderPicker(dialog,state,player,candidates);
		const other = candidates.find(p => String(p.id) === state.opponent);
		if (!other) { note(host,'Kein weiterer Spieler dieser Begegnung verfügbar.'); return; }
		const board = element('div',undefined,'mpa-card mpa-comparison');
		const names = element('div',undefined,'mpa-comparison-names');
		for (const [index,p] of [player,other].entries()) {
			if (index) names.append(element('span','VS','mpa-versus'));
			const side = element('div',undefined,'mpa-compare-player');
			const identity = element('span',undefined,'mpa-compare-identity');
			identity.append(element('strong',p.name),element('span',p.team),
				element('small',[p.number ? '#'+p.number : '',positions[p.position] || p.position].filter(Boolean).join(' · ')));
			if (participation(p) === 'not_used') identity.append(element('small','Ohne Einsatz','mpa-unused'));
			side.append(photo(p),identity); names.append(side);
		}
		board.append(names);
		let keys = ['grade','minutes','goals','assists','passes','pass_pct','shots','on_target','duels_won','recoveries','losses','fouls'];
		if (state.compareFilter === 'fitness') keys = ['stamina','freshness'];
		else if (state.compareFilter !== 'all') keys = metricGroups.find(group => group.key === state.compareFilter).keys;
		const metrics = p => ({...p.stats,...p.fitness,grade:rating(p)});
		const [left,right] = [metrics(player),metrics(other)];
		for (const key of keys) {
			const [a,b] = [numeric(left[key]),numeric(right[key])];
			if (state.compareFilter !== 'all' && a === null && b === null) continue;
			const lower = ['grade','losses','fouls','conceded','yellow','red'].includes(key);
			let best = '';
            if (a !== null && b !== null && a !== b) {
                const leftIsBetter = lower ? a < b : a > b;
                best = leftIsBetter ? 'left' : 'right';
            }
			const line = element('div',undefined,'mpa-compare-line');
			const max = units[key] === ' %' ? 100 : Math.max(a ?? 0,b ?? 0,1);
			const sideValue = (amount,side) => {
				const container = element('div',undefined,'mpa-compare-value mpa-compare-value--'+side);
				const count = element('b',value(key,amount),best === side ? 'mpa-better' : '');
				if (key === 'grade' && amount !== null) count.classList.add('mpa-grade-chip',ratingClass(amount));
				if (amount === null) count.title = 'Nicht erfasst';
				const track = element('span',undefined,'mpa-compare-bar');
				track.setAttribute('aria-hidden','true');
				track.classList.toggle('is-missing',amount === null);
				const fraction = key === 'grade' ? (6-amount)/5 : amount/max;
				if (amount !== null) track.style.setProperty('--fill',Math.max(0,Math.min(100,100*fraction))+'%');
				track.title = key === 'grade' ? 'Skala 1 bis 6 · kleinere Note ist besser' : 'Gemeinsame Skala von 0 bis '+number.format(max);
				container.append(count,track);
				return container;
			};
			const label = element('span',undefined,'mpa-compare-label');
			const icon = element('i','',icons[key] || 'icon-signal'); icon.setAttribute('aria-hidden','true');
			label.append(icon,document.createTextNode(metricLabels[key]));
			line.append(sideValue(a,'left'),label,sideValue(b,'right')); board.append(line);
		}
		if (board.children.length === 1) board.append(element('p','Für diesen Vergleichsbereich sind keine Werte erfasst.','mpa-note'));
		board.append(element('p','– = nicht erfasst · Notenskala 1–6, kleinere Werte sind besser.','mpa-note'));
		host.replaceChildren(board);
		if (state.pickerOpen) sizePicker(dialog);
	}

	function showTab(dialog, tab) {
		for (const button of dialog.querySelectorAll('[data-mpa-tab]')) {
			const selected = button.dataset.mpaTab === tab;
			button.setAttribute('aria-selected', String(selected));
			button.tabIndex = selected ? 0 : -1;
			dialog.querySelector('#' + button.getAttribute('aria-controls')).hidden = !selected;
		}
	}

	function paint(dialog, state) {
		const player = mergePlayer(state);
		player.grade = rating(player);
		dialog.classList.toggle('is-comparing',state.tab === 'compare');
		const s = player.stats;
		const statVersion = JSON.stringify(s);
		if (state.statPlayer !== player.id || statVersion !== state.statVersion) {
			state.previous = state.statPlayer === player.id ? state.lastStats : {};
			state.lastStats = s; state.statPlayer = player.id; state.statVersion = statVersion;
		}
		const position = positions[player.position] || player.position;
		const content = selector => dialog.querySelector(selector);
		content('h2').textContent = player.name;
		content('[data-mpa-team]').textContent = player.team || player.status || '';
		content('[data-mpa-position]').textContent = position || '';
		content('[data-mpa-avatar]').textContent = player.name.split(' ').slice(0,2).map(word => word[0]).join('');
		setImage(content('[data-mpa-portrait]'),player.portrait || '');
		setImage(content('[data-mpa-crest]'),player.crest || '');
		const shirt = content('[data-mpa-number]');
		shirt.hidden = !player.number; shirt.textContent = player.number || '';
		const grade = content('[data-mpa-rating]');
		grade.className = ratingClass(player.grade);
		grade.textContent = value('grade',player.grade);
		grade.setAttribute('aria-label', player.grade ? 'Note ' + grade.textContent + ' auf der Skala 1 bis 6' : 'Keine Bewertung');
		grade.title = player.grade ? '1 ist die beste Note · 6 ist die schlechteste Note' : 'Noch keine Spielbewertung verfügbar';
		content('[data-mpa-grade-label]').textContent = player.grade && !state.payload?.finished ? 'Live-Spielbewertung' : 'Spielbewertung';
		const delta = content('[data-mpa-change]');
		delta.hidden = !player.grade_change;
		delta.textContent = player.grade_change > 0 ? '↑ ' + number.format(player.grade_change) : '↓ ' + number.format(Math.abs(player.grade_change || 0));
		delta.classList.toggle('mpa-positive',player.grade_change > 0);
		delta.title = player.grade_change > 0 ? 'Note verbessert' : 'Note verschlechtert';
		const update = content('[data-mpa-update]');
		update.hidden = !player.stats_minute || state.tab !== 'stats';
		update.textContent = player.stats_minute ? 'Letzter Zwischenstand für Einsatzzeit, Note und Fitness · ' + (player.stats_clock || player.stats_minute) + "'" : '';
		content('[data-mpa-profile]').setAttribute('href', player.profile);
		const index = state.order.findIndex(p => String(p.id) === String(state.current.id));
		content('[data-mpa-step="-1"]').disabled = index <= 0;
		content('[data-mpa-step="1"]').disabled = index < 0 || index >= state.order.length-1;
		showTab(dialog, state.tab);
		const actions = (player.actions || []).slice().sort((a,b) => Number(a.minute || 0)-Number(b.minute || 0) || Number(a.order || 0)-Number(b.order || 0));
		const cells = player.cells && Object.keys(player.cells).length ? player.cells : null;
		switch (state.tab) {
		case 'stats': {
			rows(content('[data-mpa-basics]'),basics,{...s,number:player.number || 'Nicht erfasst',position:position || 'Nicht erfasst',
				minutes:s.minutes ?? 'Nicht erfasst',status:player.status,formation:player.formation}, {previous:state.previous});
			performanceCards(content('[data-mpa-performance]'),player,state.previous);
			definitions(content('[data-mpa-fitness]'),{stamina:'Kondition',freshness:'Frische'},player.fitness || {}, {bars:true,green:true});
			actionList(content('[data-mpa-highlights]'),actions.filter(a => a.important).slice(-3),'Keine Highlights erfasst.');
			const balance = content('[data-mpa-balance]');
			const map = element('div');
			if (cells) pitch(map,cells,null,true);
			else note(map,'Keine erfassten Aktionspositionen.');
			const list = element('dl');
			rows(list,{contacts:'Ballkontakte',actions:'Erfasste Aktionen'}, {...s,actions:actions.length || null});
			balance.replaceChildren(map,list);
			break;
		}
		case 'actions':
			actionList(content('[data-mpa-actions]'),actions.filter(a => state.actionFilter === 'all' || (state.actionFilter === 'highlights' ? a.important : a.category === state.actionFilter)),
				'Keine erfassten Aktionen für diesen Filter.');
			break;

		case 'heat': {
			const selectedCells = heatCells(player,state.heatTime,state.minute);
			const host = content('[data-mpa-heat]');
			if (selectedCells && Object.keys(selectedCells).length) {
				pitch(host,selectedCells,null,false);
				const legend = element('div',undefined,'mpa-heat-legend');
				legend.append(element('span','Wenige Aktionen'),element('i'),element('span','Viele Aktionen'));
				host.append(legend);
			} else note(host,'Für diesen Zeitraum sind keine Aktionspositionen erfasst.');
			break;
		}
		case 'passes': {
			const host = content('[data-mpa-passes]');
			const all = player.passes || [];
			const filtered = all.filter(pass => inTime(pass,state.passTime,state.minute)
				&& (state.passFilter === 'all' || (state.passFilter === 'failed' ? !pass.ok : pass[state.passFilter])));
			if (!filtered.some(pass => String(pass.id) === state.selectedPass)) state.selectedPass = '';
			if (filtered.length) {
				pitch(host,null,filtered,false,state.selectedPass);
				const list = element('div',undefined,'mpa-pass-paths');
				const reset = element('button','Alle Passwege', 'mpa-pass-choice');
				reset.type = 'button'; reset.dataset.mpaSelectPass = ''; reset.setAttribute('aria-pressed',String(!state.selectedPass)); list.append(reset);
				for (const pass of filtered) {
					const title = (pass.clock || 'Pass') + (pass.clock ? "' · " : ' · ')
						+ (pass.key ? 'Schlüsselpass' : pass.ok ? 'Angekommen' : 'Fehlpass');
					const button = element('button',title,'mpa-pass-choice');
					button.type = 'button'; button.dataset.mpaSelectPass = pass.id;
					button.setAttribute('aria-pressed',String(String(pass.id) === state.selectedPass)); list.append(button);
				}
				host.append(list);
			} else note(host,'Für diese Auswahl liegen keine Passwege mit Start- und Zielzelle vor.');
			const total = numeric(s.passes);
			host.append(element('p',(total === null ? 'Gesamtzahl der Pässe nicht erfasst.' : value('passes',total)+' Pässe insgesamt.')
				+' '+all.length+' Passwege mit erfassten Start- und Zielpunkten, '+filtered.length+' in dieser Auswahl.','mpa-note'));
			break;
		}
		case 'compare':
			compare(dialog,state,player);
			break;
		}
	}

	function accept(root, source, matchId, minute) {
		const dialog = root.querySelector('#se-player-dialog');
		const state = players.get(dialog);
		const node = source?.querySelector('[data-match-player-analysis]');
		if (!state || !node || state.raw === node.textContent || Number(minute) < state.minute) return;
		const payload = JSON.parse(node.textContent);
		if (String(payload.match_id) !== String(matchId)) return;
		state.raw = node.textContent; state.payload = payload; state.minute = Number(minute);
		dialog.querySelector('[data-mpa-message]').hidden = true;
		if (dialog.open) {
			const reader = dialog.querySelector('.mpa-reader');
			const scrollTop = reader.scrollTop;
			paint(dialog,state);
			reader.scrollTop = scrollTop;
		}
	}

	function open(root, dialog, trigger) {
		const order = [];
		const region = trigger.closest('.se-compact-lineups, #se-full-lineups');
		for (const node of (region || root).querySelectorAll('[data-se-player]')) {
			if (!node.getClientRects().length || order.some(item => String(item.id) === node.dataset.sePlayer)) continue;
			order.push(detailFromTrigger(node));
		}
		const current = detailFromTrigger(trigger);
		if (!order.some(item => item.id === current.id)) order.push(current);
		const previous = players.get(dialog);
		const state = {current,order,tab:'stats', actionFilter:'all',passFilter:'all',opponent:'',compareFilter:'all',heatTime:'all',passTime:'all',selectedPass:'',pickerTeam:'all',pickerQuery:'',pickerOpen:false,
			payload:previous?.payload, raw:previous?.raw,minute:previous?.minute ?? 0};
		players.set(dialog,state);
		closePicker(dialog,state,false);
		dialog.querySelector('[data-mpa-player-search]').value = '';
		paint(dialog,state);
		dialog.showModal();
		dialog.querySelector('.mpa-reader').scrollTop = 0;
		dialog.querySelectorAll('[data-mpa-action-filter], [data-mpa-pass-filter], [data-mpa-compare-filter], [data-mpa-team-filter], [data-mpa-heat-time], [data-mpa-pass-time]').forEach(button => button.setAttribute('aria-pressed',
			String((button.dataset.mpaActionFilter || button.dataset.mpaPassFilter || button.dataset.mpaCompareFilter || button.dataset.mpaTeamFilter || button.dataset.mpaHeatTime || button.dataset.mpaPassTime) === 'all')));
		const status = dialog.querySelector('[data-mpa-message]');
		status.textContent = 'Spielerdaten werden geladen …';
		status.hidden = !!state.payload;
		const controller = new AbortController();
		const timeout = setTimeout(() => controller.abort(),12000);
		fetch(location.pathname + location.search, {credentials:'same-origin',cache:'no-store',signal:controller.signal,
			headers:{'X-Live-Match-Poll':'1','X-Match-Player-Analysis':'1'}}).then(response => {
			if (!response.ok) throw Error('Analyse konnte nicht geladen werden');
			return response.text();
		}).then(html => {
			const updated = new DOMParser().parseFromString(html,'text/html').querySelector('.mc-stadium');
			if (!updated?.querySelector('[data-match-player-analysis]')) throw Error('Keine Analysedaten');
			accept(root,updated,root.dataset.matchId,updated.dataset.serverMinute);
		}).catch(() => {
			if (players.get(dialog) !== state || state.payload || !dialog.open) return;
			status.textContent = 'Detaillierte Analysedaten sind momentan nicht verfügbar.';
			status.hidden = false;
		}).finally(() => clearTimeout(timeout));
	}

	function init(root, dialog, jump) {
		const buttons = Array.from(dialog.querySelectorAll('[data-mpa-tab]'));
		dialog.addEventListener('error', event => { if (event.target.matches('img')) event.target.hidden = true; }, true);
		dialog.addEventListener('keydown', event => {
			const state = players.get(dialog);
			if (state?.pickerOpen && event.key === 'Escape') {
				event.preventDefault(); event.stopPropagation(); closePicker(dialog,state,true); return;
			}
			if (state?.pickerOpen && event.target.matches('[data-mpa-player-search]')) {
				if (['ArrowDown','ArrowUp'].includes(event.key)) {
					event.preventDefault();
					const options = state.pickerOptions || [];
					if (!options.length) return;
					const current = options.indexOf(state.pickerActive);
					const next = (current + (event.key === 'ArrowDown' ? 1 : -1) + options.length) % options.length;
					state.pickerActive = options[next];
					dialog.querySelectorAll('[data-mpa-opponent-id]').forEach(option => option.classList.toggle('is-active',option.dataset.mpaOpponentId === state.pickerActive));
					event.target.setAttribute('aria-activedescendant','mpa-option-'+state.pickerActive);
					dialog.querySelector('#mpa-option-'+CSS.escape(state.pickerActive))?.scrollIntoView({block:'nearest'});
					return;
				}
				if (event.key === 'Enter') {
					event.preventDefault();
					if (state.pickerActive) {
						state.opponent = state.pickerActive; closePicker(dialog,state,true); paint(dialog,state);
					}
					return;
				}
			}
			const index = buttons.indexOf(event.target);
			if (index < 0 || !['ArrowLeft','ArrowRight','Home','End'].includes(event.key)) return;
			event.preventDefault();
			const next = {Home:0,End:buttons.length-1,ArrowLeft:(index+buttons.length-1)%buttons.length,ArrowRight:(index+1)%buttons.length}[event.key];
			buttons[next].click();
			buttons[next].focus();
		});

		dialog.addEventListener('pointerover',event => {
			const state = players.get(dialog);
			const option = event.target.closest('[data-mpa-opponent-id]');
			if (!state?.pickerOpen || !option) return;
			state.pickerActive = option.dataset.mpaOpponentId;
			dialog.querySelectorAll('[data-mpa-opponent-id]').forEach(item => item.classList.toggle('is-active',item===option));
			dialog.querySelector('[data-mpa-player-search]').setAttribute('aria-activedescendant',option.id);
		});
		dialog.addEventListener('input',event => {
			const state = players.get(dialog);
			if (!state || !event.target.matches('[data-mpa-player-search]')) return;
			state.pickerQuery = event.target.value;
			renderPicker(dialog,state,mergePlayer(state),pickerCandidates(state,mergePlayer(state)));
		});
		document.addEventListener('click',event => {
			const state = players.get(dialog);
			if (event.isTrusted && state?.pickerOpen && !event.target.closest('.mpa-picker')) closePicker(dialog,state,false);
		});
		window.addEventListener('resize',() => { if (dialog.open) sizePicker(dialog); });

		dialog.addEventListener('click', event => {
			const button = event.target.closest('button');
			const state = players.get(dialog);
			if (!state || !button) return;
			if (button.matches('[data-mpa-picker-toggle]')) {
				if (state.pickerOpen) { closePicker(dialog,state,true); return; }
				state.pickerOpen = true;
				dialog.querySelector('[data-mpa-picker-panel]').hidden = false;
				button.setAttribute('aria-expanded','true');
				const search = dialog.querySelector('[data-mpa-player-search]');
				search.setAttribute('aria-expanded','true');
				renderPicker(dialog,state,mergePlayer(state),pickerCandidates(state,mergePlayer(state)));
				sizePicker(dialog); search.focus({preventScroll:true}); return;
			} else if (button.dataset.mpaOpponentId) {
				state.opponent = button.dataset.mpaOpponentId; closePicker(dialog,state,true);
			} else if (button.dataset.mpaTeamFilter) {
				state.pickerTeam = button.dataset.mpaTeamFilter;
				button.closest('.mpa-filters').querySelectorAll('button').forEach(item => item.setAttribute('aria-pressed',String(item===button)));
				renderPicker(dialog,state,mergePlayer(state),pickerCandidates(state,mergePlayer(state))); return;
			} else if (button.dataset.mpaTab) {
				closePicker(dialog,state,false);
				state.tab = button.dataset.mpaTab;
				dialog.querySelector('.mpa-reader').scrollTop = 0;
			} else if (button.dataset.mpaStep) {
				closePicker(dialog,state,false);
				const index = state.order.findIndex(p => String(p.id) === String(state.current.id));
				state.current = state.order[index+Number(button.dataset.mpaStep)] || state.current;
			} else if (button.dataset.mpaEvent) {
				jump(root,button.dataset.mpaEvent,dialog);
				return;

			} else if (button.hasAttribute('data-mpa-select-pass')) {
				state.selectedPass = button.dataset.mpaSelectPass;
			} else {
				const filters = {mpaActionFilter:'actionFilter',mpaPassFilter:'passFilter',mpaCompareFilter:'compareFilter',mpaHeatTime:'heatTime',mpaPassTime:'passTime'};
				const entry = Object.entries(filters).find(([attribute]) => button.dataset[attribute]);
				if (!entry) return;
				state[entry[1]] = button.dataset[entry[0]];
				button.closest('.mpa-filters').querySelectorAll('button').forEach(item => item.setAttribute('aria-pressed',String(item===button)));
			}
			paint(dialog,state);
		});
	}

	window.MatchPlayerAnalysis = {accept,open,init};
}());

