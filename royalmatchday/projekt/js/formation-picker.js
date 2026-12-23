/* Shared visual formation browser for pre-match setup and live intervention. */
(function () {
	'use strict';
	var source = null, pendingValue = '', favorites = {};
	function esc(v) { var d = document.createElement('div'); d.textContent = String(v || ''); return d.innerHTML; }
	function words(option) {
		var raw = option.textContent.trim(), parts = raw.split(' – '), title = parts[0] || raw, variant = '';
		var titleMatch = title.match(/^(.*?)\s*\(([^)]+)\)\s*$/);
		if (titleMatch) { title = titleMatch[1]; variant = titleMatch[2]; }
		return { id: option.value, setup: option.getAttribute('data-setup') || '', slots: option.getAttribute('data-slots') || '', title: title, variant: variant, structure: option.getAttribute('data-structure') || parts.slice(1).join(' – ') || 'Positionsvariante', raw: raw };
	}
	function category(item) {
		var d = parseInt((item.setup || item.title).charAt(0), 10);
		if (d === 3 || d === 5) return 'threefive';
		if (/4-2-4|3-4-3|3-3-4|3-1-2-1-3|3-1-3-3/.test(item.title)) return 'attack';
		if (/5-4-1|5-3-2|5-1-3-1|4-5-1|4-1-4-1/.test(item.title)) return 'defend';
		return d === 4 ? 'four' : 'all';
	}
	function legacyDots(setup) {
		var p = String(setup || '').split('-').map(function (v) { return parseInt(v, 10) || 0; });
		var rows = [p[4] + p[5], p[3], p[2], p[1], p[0], 1], out = '';
		rows.forEach(function (count, row) {
			for (var i = 0; i < count; i++) out += '<i style="left:' + (50 + (i - (count - 1) / 2) * Math.min(25, 68 / Math.max(1, count - 1))) + '%;top:' + (9 + row * 16) + '%"></i>';
		});
		return out;
	}
	function dots(item) {
		var codes = String(item.slots || '').split(',').filter(Boolean);
		if (!codes.length) return legacyDots(item.setup);
		var grouped = { T: [], IV: [], DM: [], ZM: [], OM: [], MS: [] }, out = '';
		codes.forEach(function (raw) {
			var code = raw.trim().toUpperCase();
			if (code === 'T') grouped.T.push({ x: 50, y: 91, cls: 'fp-pos-gk' });
			else if (code === 'LV') grouped.IV.push({ x: 10, y: 76, cls: 'fp-pos-def' });
			else if (code === 'RV') grouped.IV.push({ x: 90, y: 76, cls: 'fp-pos-def' });
			else if (code === 'IV') grouped.IV.push({ y: 76, cls: 'fp-pos-def' });
			else if (code === 'DM' || code === 'ZDM') grouped.DM.push({ y: 62, cls: 'fp-pos-mid' });
			else if (code === 'LM') grouped.ZM.push({ x: 15, y: 48, cls: 'fp-pos-mid' });
			else if (code === 'RM') grouped.ZM.push({ x: 85, y: 48, cls: 'fp-pos-mid' });
			else if (code === 'ZM') grouped.ZM.push({ y: 48, cls: 'fp-pos-mid' });
			else if (code === 'OM' || code === 'ZOM') grouped.OM.push({ y: 33, cls: 'fp-pos-mid' });
			else if (code === 'LS' || code === 'LA') grouped.MS.push({ x: 20, y: 16, cls: 'fp-pos-att' });
			else if (code === 'RS' || code === 'RA') grouped.MS.push({ x: 80, y: 16, cls: 'fp-pos-att' });
			else grouped.MS.push({ y: 16, cls: 'fp-pos-att' });
		});
		function distribute(items, min, max) {
			var missing = items.filter(function (v) { return typeof v.x !== 'number'; });
			if (!missing.length) return;
			var fixed = items.filter(function (v) { return typeof v.x === 'number'; }).map(function (v) { return v.x; });
			if (!fixed.length) { missing.forEach(function (v, i) { v.x = missing.length === 1 ? 50 : min + ((max - min) * i / (missing.length - 1)); }); return; }
			var hasWideMid = fixed.indexOf(15) > -1 && fixed.indexOf(85) > -1;
			var hasFullBacks = fixed.indexOf(10) > -1 && fixed.indexOf(90) > -1;
			var innerMin = hasFullBacks ? 30 : min, innerMax = hasFullBacks ? 70 : max;
			if (hasWideMid) { innerMin = 35; innerMax = 65; }
			missing.forEach(function (v, i) { v.x = missing.length === 1 ? 50 : innerMin + ((innerMax - innerMin) * i / (missing.length - 1)); });
		}
		distribute(grouped.IV, 25, 75); distribute(grouped.DM, 38, 62); distribute(grouped.ZM, 32, 68); distribute(grouped.OM, 38, 62); distribute(grouped.MS, 30, 70);
		Object.keys(grouped).forEach(function (key) { grouped[key].forEach(function (p) { out += '<i class="' + p.cls + '" style="left:' + p.x + '%;top:' + p.y + '%"></i>'; }); });
		return out;
	}
	function allItems() { return Array.prototype.slice.call(source.options).filter(function (o) { return o.value; }).map(words); }
	function modal() { return document.getElementById('ftgFormationPickerModal'); }
	function draw() {
		var root = modal(), query = (root.querySelector('[data-fp-search]').value || '').toLowerCase(), cat = root.getAttribute('data-category') || 'favorites';
		var headings = { favorites: '★ Meine Favoriten', four: '♜ 4er-Kette', threefive: '♟ 3er-/5er-Kette', attack: '⚔ Offensiv', defend: '⬟ Defensiv', all: 'Alle Formationen' };
		var list = allItems().filter(function (item) {
			var matches = !query || (item.raw + ' ' + item.structure).toLowerCase().indexOf(query) !== -1;
			return matches && (cat === 'all' || (cat === 'favorites' ? favorites[item.id] : category(item) === cat));
		});
		if (cat === 'favorites' && !list.length) list = allItems().slice(0, 4);
		root.querySelector('[data-fp-heading]').textContent = headings[cat] || headings.all;
		root.querySelectorAll('[data-fp-category]').forEach(function (button) { button.classList.toggle('is-active', button.getAttribute('data-fp-category') === cat); });
		root.querySelector('[data-fp-grid]').innerHTML = list.map(function (item) {
			var selected = item.id === pendingValue ? ' is-selected' : '', star = favorites[item.id] ? '★' : '☆';
			var description = item.variant ? item.variant + ' · ' + item.structure : item.structure;
			return '<button type="button" class="ftg-fp-card' + selected + '" data-fp-id="' + esc(item.id) + '"><span class="ftg-fp-star" data-fp-star="' + esc(item.id) + '">' + star + '</span><span class="ftg-fp-pitch">' + dots(item) + '</span><strong>' + esc(item.title) + '</strong><em>' + esc(description) + '</em></button>';
		}).join('') || '<p class="ftg-fp-empty">Keine Formation gefunden.</p>';
		root.querySelector('[data-fp-count]').textContent = list.length + ' Formationen';
		root.querySelectorAll('[data-fp-id]').forEach(function (card) { card.addEventListener('click', function (e) {
			if (e.target.closest('[data-fp-star]')) { var id = e.target.getAttribute('data-fp-star'); favorites[id] = !favorites[id]; localStorage.setItem('ftgFormationFavorites', JSON.stringify(favorites)); draw(); return; }
			pendingValue = card.getAttribute('data-fp-id'); draw();
		}); });
	}
	function openPicker() { if (!source) return; pendingValue = source.value; var root = modal(); root.hidden = false; document.body.classList.add('ftg-fp-open'); root.querySelector('[data-fp-search]').focus(); draw(); }
	function closePicker() { var root = modal(); if (root) root.hidden = true; document.body.classList.remove('ftg-fp-open'); }
	function updateCompact() {
		if (!source) return; var item = words(source.options[source.selectedIndex]);
		document.querySelectorAll('[data-formation-picker-label]').forEach(function (el) { el.textContent = item.title; });
		document.querySelectorAll('[data-formation-picker-structure]').forEach(function (el) { el.textContent = item.structure; });
	}
	function install() {
		source = document.getElementById('formationPresetSelect') || document.getElementById('mlcNewFormation'); if (!source) return;
		try { favorites = JSON.parse(localStorage.getItem('ftgFormationFavorites') || '{}') || {}; } catch (ignore) {}
		var root = document.createElement('div'); root.id = 'ftgFormationPickerModal'; root.className = 'ftg-fp-modal'; root.hidden = true;
		root.innerHTML = '<div class="ftg-fp-dialog" role="dialog" aria-modal="true" aria-label="Formation auswählen"><header><div><h2>Formation auswählen</h2><p>Wähle ein System, das zu deinem Team und deiner Spielweise passt.</p></div><button type="button" data-fp-close aria-label="Schließen">×</button></header><nav><button data-fp-category="favorites">★ Meine Favoriten</button><button data-fp-category="four">♜ 4er-Kette</button><button data-fp-category="threefive">♟ 3er-/5er-Kette</button><button data-fp-category="attack">⚔ Offensiv</button><button data-fp-category="defend">⬟ Defensiv</button><button data-fp-category="all">Alle Formationen</button></nav><div class="ftg-fp-search"><i>⌕</i><input data-fp-search placeholder="Formation suchen … (z. B. 4-3, 2 ST, ZOM, 3 IV …)"><span data-fp-count></span></div><div class="ftg-fp-legend"><span class="fp-pos-gk">TW</span><span class="fp-pos-def">Abwehr</span><span class="fp-pos-mid">Mittelfeld</span><span class="fp-pos-att">Angriff</span></div><h3 data-fp-heading></h3><section data-fp-grid></section><footer><button type="button" data-fp-close>Abbrechen</button><button type="button" class="btn btn-primary" data-fp-apply>✓ Formation übernehmen</button></footer></div>';
		var header = root.querySelector('header');
		if (header) {
			var close = header.querySelector('[data-fp-close]');
			var action = document.createElement('button');
			action.type = 'button'; action.className = 'btn btn-primary ftg-fp-header-apply'; action.setAttribute('data-fp-apply', ''); action.textContent = '✓ Übernehmen';
			header.insertBefore(action, close || null);
		}
		document.body.appendChild(root);
		document.querySelectorAll('[data-formation-picker-open]').forEach(function (b) { b.addEventListener('click', openPicker); });
		source.addEventListener('change', updateCompact); updateCompact();
		root.querySelectorAll('[data-fp-close]').forEach(function (b) { b.addEventListener('click', closePicker); });
		root.querySelectorAll('[data-fp-category]').forEach(function (b) { b.addEventListener('click', function () { root.setAttribute('data-category', b.getAttribute('data-fp-category')); draw(); }); });
		root.querySelector('[data-fp-search]').addEventListener('input', draw);
		root.querySelectorAll('[data-fp-apply]').forEach(function (button) { button.addEventListener('click', function () { if (!pendingValue) return; source.value = pendingValue; source.dispatchEvent(new Event('change', { bubbles: true })); updateCompact(); closePicker(); }); });
		root.addEventListener('click', function (e) { if (e.target === root) closePicker(); });
		document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !root.hidden) closePicker(); });
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', install); else install();
})();
