(function () {
	'use strict';

	var supported = {
		player: true,
		youthplayer: true,
		club: true,
		player_auction: true,
		auction_player_create: true
	};

	var labels = {
		base: 'Stammdaten', manager: 'Manager & Liga', media: 'Medien & Farben', finance: 'Finanzen & Stadion',
		attributes: 'Attribute', contract: 'Vertrag & Transfer', development: 'Entwicklung', stats: 'Statistik',
		languages: 'Sprachen', auction: 'Auktion', presentation: 'Darstellung', other: 'Sonstiges',
		core: 'Kernwerte', position: 'Positionswerte', tempo: 'Tempo', dribbling: 'Technik & Dribbling',
		offensive: 'Offensive', defensive: 'Defensive', passing: 'Passspiel', physical: 'Physis',
		goalkeeper: 'Torwart', playstyles: 'Spielstile'
	};

	var gaGroups = {
		tempo: ['antritt','schnelligkeit','beschleunigung','reaktionsgeschwindigkeit','tempowechsel'],
		dribbling: ['dribbling','technik','ballkontrolle','ballannahme','beweglichkeit','eins_gegen_eins_offensiv','pressingresistenz'],
		offensive: ['abschluss','schusskraft','kopfballspiel','positionierung','kaltschnaeuzigkeit','abschluss_distanz','abschluss_unter_druck','chancenverwertung','offensivlaufwege','elfmeter'],
		defensive: ['zweikampf','tackling','stellungsspiel','antizipation','defensivverhalten','konzentration','balleroberung','abfangverhalten','defensives_stellungsspiel','defensivlaufwege'],
		passing: ['passspiel_kurz','passspiel_lang','passgenauigkeit','uebersicht','steilpaesse','kreativitaet','spielintelligenz','entscheidungsverhalten','ballverteilung','flankenpraezision'],
		physical: ['ausdauer','robustheit','sprungkraft','koerperbalance','belastbarkeit'],
		goalkeeper: ['strafraumbeherrschung','elfmeter_halten','kommunikation','abschlaege']
	};

	function starts(name, prefix) { return name.indexOf(prefix) === 0; }
	function inList(name, list) { return list.indexOf(name) !== -1; }

	function attributeGroup(name) {
		if (name === 'playstyles' || starts(name, 'ps_')) return 'playstyles';
		if (/^pa_[1-8]$/.test(name)) return 'position';
		if (starts(name, 'ga_')) {
			var key = name.substring(3);
			for (var group in gaGroups) {
				if (Object.prototype.hasOwnProperty.call(gaGroups, group) && inList(key, gaGroups[group])) return group;
			}
		}
		return 'core';
	}

	function playerTab(name) {
		if (name === 'playstyles' || starts(name, 'pa_') || starts(name, 'ga_') || inList(name, ['w_staerke','w_technik','w_kondition','strength'])) return 'attributes';
		if (starts(name, 'vertrag_') || starts(name, 'transfer_') || starts(name, 'lending_') || name === 'transfermarkt' || name === 'unsellable') return 'contract';
		if (starts(name, 'sa_') || starts(name, 'st_')) return 'stats';
		if (starts(name, 'language_')) return 'languages';
		if (starts(name, 'potenzial') || starts(name, 'talent') || starts(name, 'fminside_') || inList(name, ['marktwert','form_rating','development_rate','pro_readiness','strength_last_change'])) return 'development';
		if (inList(name, ['history','status'])) return 'other';
		return 'base';
	}

	function clubTab(name) {
		if (inList(name, ['liga_id','user_id','user_id_actual','interimmanager','captain_id'])) return 'manager';
		if (inList(name, ['bild','trikot','color_primary','color_secondary','colors_raw','fminside_club_url'])) return 'media';
		if (inList(name, ['stadion_id','sponsor_id','sponsor_spiele','finanz_budget','min_target_rank']) || starts(name, 'preis_') || starts(name, 'last_')) return 'finance';
		if (starts(name, 'st_') || starts(name, 'sa_') || name === 'meisterschaften') return 'stats';
		if (inList(name, ['history','status'])) return 'other';
		return 'base';
	}

	function auctionTab(entity, name) {
		if (entity === 'auction_player_create') {
			if (name === 'playstyles' || starts(name, 'pa_') || starts(name, 'ga_') || inList(name, ['w_frische','w_zufriedenheit','w_selbstvertrauen'])) return 'attributes';
			if (starts(name, 'vertrag_')) return 'contract';
			if (starts(name, 'language_')) return 'languages';
			if (starts(name, 'auction_') || starts(name, 'reveal_') || starts(name, 'start_ts') || starts(name, 'end_ts') || starts(name, 'contract_') || inList(name, ['hold_hours','min_bid','max_bid','is_highlight','show_in_studio'])) return 'auction';
			return 'base';
		}
		if (starts(name, 'contract_')) return 'contract';
		if (inList(name, ['picture','is_highlight','show_in_studio'])) return 'presentation';
		if (name === 'player_id') return 'base';
		return 'auction';
	}

	function tabFor(entity, name) {
		if (entity === 'club') return clubTab(name);
		if (entity === 'player' || entity === 'youthplayer') return playerTab(name);
		return auctionTab(entity, name);
	}

	function tabOrder(entity) {
		if (entity === 'club') return ['base','manager','media','finance','stats','other'];
		if (entity === 'player' || entity === 'youthplayer') return ['base','attributes','contract','development','stats','languages','other'];
		if (entity === 'auction_player_create') return ['base','attributes','contract','languages','auction'];
		return ['base','auction','contract','presentation'];
	}

	function closestFieldWrapper(field, form) {
		var node = field;
		while (node && node.parentNode && node.parentNode !== form) {
			if (node.hasAttribute && node.hasAttribute('data-admin-field')) return node;
			var cls = typeof node.className === 'string' ? node.className : '';
			if (/(^|\s)mb-2(\s|$)/.test(cls) || /(^|\s)col-(?:md-)?\d+/.test(cls)) return node;
			node = node.parentNode;
		}
		return null;
	}

	function fieldName(wrapper) {
		if (wrapper.getAttribute('data-admin-field')) return wrapper.getAttribute('data-admin-field');
		var field = wrapper.querySelector('input:not([type="hidden"]), select, textarea');
		return field && field.name ? field.name : '';
	}

	function button(text, target, sub) {
		var el = document.createElement('button');
		el.type = 'button';
		el.className = sub ? 'admin-form-subtab' : 'admin-form-tab';
		el.setAttribute('data-target', target);
		el.textContent = text;
		return el;
	}

	function activate(bar, panes, target, storageKey) {
		var buttons = bar.querySelectorAll('button');
		for (var i = 0; i < buttons.length; i++) {
            var active = buttons[i].getAttribute('data-target') === target;
            buttons[i].classList.toggle('is-active', active);
            buttons[i].setAttribute('aria-selected',String(active));
            buttons[i].tabIndex = active ? 0 : -1;
        }
		for (var j = 0; j < panes.length; j++) panes[j].classList.toggle('is-active', panes[j].getAttribute('data-pane') === target);
		try { window.sessionStorage.setItem(storageKey, target); } catch (ignore) {}
	}

	function wireTabs(bar, panes, storageKey, fallback) {
		bar.setAttribute('role','tablist');
		bar.setAttribute('aria-label','Verwaltungsbereich');
		Array.from(bar.querySelectorAll('button[data-target]')).forEach(function(tab,index){
			var panel=panes[index], id=storageKey+'-'+index+'-'+Math.random().toString(36).slice(2);
			tab.id=id; panel.id=id+'-panel';
			tab.setAttribute('role','tab');tab.setAttribute('aria-controls',panel.id);
			panel.setAttribute('role','tabpanel');panel.setAttribute('aria-labelledby',id);
		});
		bar.addEventListener('click', function (event) {
			var tab=event.target.closest('button[data-target]');
			if (tab) activate(bar, panes, tab.dataset.target, storageKey);
		});
		bar.addEventListener('keydown', function(event) {
			var tabs=Array.from(bar.querySelectorAll('button[data-target]')), index=tabs.indexOf(event.target);
			if(index<0 || !['ArrowLeft','ArrowRight','Home','End'].includes(event.key))return;
			event.preventDefault();
			var next=event.key==='Home'?0:event.key==='End'?tabs.length-1:
				(index+(event.key==='ArrowRight'?1:-1)+tabs.length)%tabs.length;
			tabs[next].click();
			tabs[next].focus();
		});
		var selected = fallback;
		try { selected = window.sessionStorage.getItem(storageKey) || fallback; } catch (ignore) {}
		var exists = bar.querySelector('[data-target="' + selected + '"]');
		activate(bar, panes, exists ? selected : fallback, storageKey);
	}

	function setupAttributeTabs(pane, wrappers, entity) {
		var bar = document.createElement('div');
		bar.className = 'admin-form-subtabbar';
		var holder = document.createElement('div');
		var order = ['core','position','tempo','dribbling','offensive','defensive','passing','physical','goalkeeper','playstyles'];
		var panes = [];
		var buckets = {};
		for (var i = 0; i < order.length; i++) buckets[order[i]] = [];
		for (var w = 0; w < wrappers.length; w++) buckets[attributeGroup(fieldName(wrappers[w]))].push(wrappers[w]);
		for (var o = 0; o < order.length; o++) {
			var key = order[o];
			if (!buckets[key].length) continue;
			bar.appendChild(button(labels[key], key, true));
			var subPane = document.createElement('div');
			subPane.className = 'admin-form-subpane admin-form-field-grid';
			subPane.setAttribute('data-pane', key);
			for (var n = 0; n < buckets[key].length; n++) subPane.appendChild(buckets[key][n]);
			holder.appendChild(subPane);
			panes.push(subPane);
		}
		pane.appendChild(bar);
		pane.appendChild(holder);
		if (panes.length) wireTabs(bar, panes, 'ftg-admin-subtab-' + entity, panes[0].getAttribute('data-pane'));
	}

	function normalizeGoalkeeperField(form) {
		var penalty = form.querySelector('[name="ga_elfmeter_halten"]');
		if (!penalty) return;
		var wrapper = closestFieldWrapper(penalty, form);
		var position = form.querySelector('[name="position_main"]');
		var group = form.querySelector('[name="position"]');
		function apply() {
			var isKeeper = (position && position.value === 'T') || ((!position || !position.value) && group && group.value === 'Torwart');
			if (!isKeeper) penalty.value = '1';
			if (wrapper) wrapper.style.display = isKeeper ? '' : 'none';
		}
		if (position) position.addEventListener('change', apply);
		if (group) group.addEventListener('change', apply);
		form.addEventListener('submit', apply);
		apply();
	}

	function setup(form) {
		var entity = form.getAttribute('data-admin-tabbed-form');
		if (!supported[entity] || form.getAttribute('data-admin-tabs-ready') === '1') return;
		form.setAttribute('data-admin-tabs-ready', '1');

		var wrappers = [];
		var seen = [];
		var marked = form.querySelectorAll('[data-admin-field]');
		for (var m = 0; m < marked.length; m++) {
			if (marked[m].id === 'admin-player-playstyles-block' || !marked[m].closest('#admin-player-playstyles-block')) {
				if (seen.indexOf(marked[m]) < 0) { wrappers.push(marked[m]); seen.push(marked[m]); }
			}
		}
		if (entity === 'auction_player_create') {
			var fields = form.querySelectorAll('input:not([type="hidden"]), select, textarea');
			for (var f = 0; f < fields.length; f++) {
				if (fields[f].closest('#admin-player-playstyles-block')) continue;
				var wrap = closestFieldWrapper(fields[f], form);
				if (wrap && seen.indexOf(wrap) < 0) { wrappers.push(wrap); seen.push(wrap); }
			}
		}
		if (!wrappers.length) return;

		var shell = document.createElement('section');
		shell.className = 'admin-tabbed-form-shell';
		var bar = document.createElement('div');
		bar.className = 'admin-form-tabbar';
		var content = document.createElement('div');
		shell.appendChild(bar);
		shell.appendChild(content);

		var firstFieldset = form.querySelector('fieldset');
		form.insertBefore(shell, firstFieldset || form.querySelector('.form-actions'));
		var order = tabOrder(entity);
		var buckets = {};
		for (var i = 0; i < order.length; i++) buckets[order[i]] = [];
		for (var j = 0; j < wrappers.length; j++) {
			var name = fieldName(wrappers[j]);
			var tab = tabFor(entity, name);
			if (!buckets[tab]) buckets[tab] = [];
			buckets[tab].push(wrappers[j]);
		}

		var panes = [];
		for (var k = 0; k < order.length; k++) {
			var tabKey = order[k];
			if (!buckets[tabKey] || !buckets[tabKey].length) continue;
			var tabButton = button(labels[tabKey], tabKey, false);
			var count = document.createElement('span');
			count.className = 'admin-form-tab-count';
			count.textContent = buckets[tabKey].length;
			tabButton.appendChild(count);
			bar.appendChild(tabButton);
			var pane = document.createElement('div');
			pane.className = 'admin-form-tabpane';
			pane.setAttribute('data-pane', tabKey);
			if(entity==='club'){
				var heading=document.createElement('h2');
				heading.textContent=labels[tabKey];
				pane.appendChild(heading);
			}
			if (tabKey === 'attributes') {
				setupAttributeTabs(pane, buckets[tabKey], entity);
			} else {
				var grid = document.createElement('div');
				grid.className = 'admin-form-field-grid';
				for (var q = 0; q < buckets[tabKey].length; q++) grid.appendChild(buckets[tabKey][q]);
				pane.appendChild(grid);
			}
			content.appendChild(pane);
			panes.push(pane);
		}

		var oldFieldsets = form.querySelectorAll(':scope > fieldset');
		for (var x = 0; x < oldFieldsets.length; x++) oldFieldsets[x].remove();
		wireTabs(bar, panes, 'ftg-admin-tab-' + entity, panes[0].getAttribute('data-pane'));
		form.addEventListener('invalid',function(event){
			if(form.dataset.adminInvalid)return;
			form.dataset.adminInvalid='1';
			var leaf=event.target.closest('.admin-form-tabpane');
			if(leaf && !leaf.classList.contains('is-active'))bar.querySelector('[data-target="'+leaf.dataset.pane+'"]').click();
			var sub=event.target.closest('.admin-form-subpane');
			if(sub && !sub.classList.contains('is-active'))leaf.querySelector('.admin-form-subtab[data-target="'+sub.dataset.pane+'"]').click();
			setTimeout(function(){delete form.dataset.adminInvalid;},0);
		},true);
		normalizeGoalkeeperField(form);
	}

	document.addEventListener('DOMContentLoaded', function () {
		var forms = document.querySelectorAll('form[data-admin-tabbed-form]');
		for (var i = 0; i < forms.length; i++) setup(forms[i]);
	});
})();
