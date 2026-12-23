/* global jQuery */
(function ($) {
	'use strict';
	var T_TEXT = 'text';
	var T_TEAM = 'team_row';
	var T_MATCH = 'match_highlight';
	var T_LIST = 'list';
	var T_DIV = 'divider';

	function readJsonScript(id, defVal) {
		var el = document.getElementById(id);
		if (!el || el.textContent === undefined || el.textContent === null) return defVal;
		var raw = String(el.textContent).replace(/^\s+|\s+$/g, '');
		if (!raw.length) return defVal;
		try { return JSON.parse(raw); } catch (e) { return defVal; }
	}

	function parseMatchday(raw) {
		var s = (raw === undefined || raw === null) ? '' : String(raw);
		var m = s.match(/(\d{1,3})/);
		if (!m) return 0;
		var n = parseInt(m[1], 10);
		return (!n || n < 1) ? 0 : n;
	}

	function category() {
		var el = document.querySelector('select[name="category"]');
		return el ? String(el.value || '') : '';
	}

	function matchday() {
		var el = document.querySelector('input[name="matchday_phase"]');
		return el ? parseMatchday(el.value) : 0;
	}

	function matchOptionsHtml(matches) {
		var cat = category();
		var md = matchday();
		var h = '<option value="0">—</option>';
		for (var i = 0; i < matches.length; i++) {
			var m = matches[i] || {};
			var simulated = String(m.berechnet) === '1';
			if (cat === 'spieltag_vorschau' && simulated) continue;
			if (cat === 'spieltag_bericht' && !simulated) continue;
			var mday = parseInt(m.matchday || 0, 10) || 0;
			if (md > 0 && mday !== md) continue;
			var label = (mday > 0 ? ('ST ' + mday + ': ') : '') + (m.home_name || '') + ' vs ' + (m.guest_name || '');
			if (simulated) label += ' (' + (m.home_goals || 0) + ':' + (m.guest_goals || 0) + ')';
			h += '<option value="' + (m.match_id || 0) + '">' + $('<div>').text(label).html() + '</option>';
		}
		return h;
	}

	function transformOne($block, matches) {
		if (!$block || !$block.length) return;
		if (String($block.attr('data-type') || '') !== 'match_highlight') return;

		var current = 0;
		var $existingNew = $block.find('select.ln-match-id');
		if ($existingNew.length) {
			current = parseInt($existingNew.val(), 10) || 0;
		}

		var html = ''
			+ '<label>Spiel</label>'
			+ '<select class="ln-match-id span12">' + matchOptionsHtml(matches) + '</select>';

		$block.find('.ln-home-id,.ln-away-id,.ln-match-score,.ln-match-note').remove();
		$block.find('label').first().nextAll().remove();
		$block.find('.ln-remove-block').before(html);

		var $sel = $block.find('select.ln-match-id');
		if (current > 0) $sel.val(String(current));
	}

	function transformAll(matches) {
		$('#ln-blocks .ln-block-item').each(function () { transformOne($(this), matches); });
	}

	$(function () {
		var matches = readJsonScript('ln-json-matches', []);
		if (!matches || !matches.length) matches = [];

		function refreshAll() {
			transformAll(matches);
			$('#ln-blocks .ln-block-item[data-type="match_highlight"]').each(function () {
				var $b = $(this);
				var cur = parseInt($b.find('select.ln-match-id').val(), 10) || 0;
				$b.find('select.ln-match-id').html(matchOptionsHtml(matches));
				if (cur > 0) $b.find('select.ln-match-id').val(String(cur));
			});
		}

		refreshAll();

		$(document).on('change keyup input', 'select[name="category"], input[name="matchday_phase"]', refreshAll);

		function addMatchBlock() {
			var html = ''
				+ '<div class="ln-block-item well well-small" data-type="' + T_MATCH + '">'
				+ '<div class="ln-block-handle" style="cursor:move;margin-bottom:8px;color:#7a0f0f;"><i class="icon-resize-vertical"></i> '
				+ '<span class="ln-block-label">Spiel</span></div>'
				+ '<label>Spiel</label>'
				+ '<select class="ln-match-id span12">' + matchOptionsHtml(matches) + '</select>'
				+ '<button type="button" class="btn btn-mini btn-danger ln-remove-block pull-right">Entfernen</button>'
				+ '<div class="clearfix"></div></div>';
			$('#ln-blocks').append(html);
			refreshAll();
		}

		$('#ln-add-match').off('click').on('click', function (e) {
			e.preventDefault();
			e.stopImmediatePropagation();
			addMatchBlock();
		});

		function serializeBlocksForce() {
			var out = [];
			$('#ln-blocks .ln-block-item').each(function () {
				var $b = $(this);
				var t = String($b.attr('data-type') || '');
				if (t === T_TEXT) {
					out.push({ type: t, content: { body: $b.find('.ln-text-body').val() || '' } });
				} else if (t === T_TEAM) {
					out.push({
						type: t,
						content: {
							club_id: parseInt($b.find('.ln-team-id').val(), 10) || 0,
							text: $b.find('.ln-team-text').val() || ''
						}
					});
				} else if (t === T_MATCH) {
					out.push({
						type: t,
						content: { spiel_id: parseInt($b.find('.ln-match-id').val(), 10) || 0 }
					});
				} else if (t === T_LIST) {
					var raw = $b.find('.ln-list-items').val() || '';
					out.push({ type: t, content: { items: String(raw).split(/\r?\n/) } });
				} else if (t === T_DIV) {
					out.push({ type: t, content: {} });
				}
			});
			$('#blocks_json').val(JSON.stringify(out));
		}

		$('form.ln-news-form').off('submit').on('submit', function () {
			serializeBlocksForce();
		});
		$('#ln-blocks').on('change keyup input', 'input,select,textarea', serializeBlocksForce);

		var obsTarget = document.getElementById('ln-blocks');
		if (obsTarget && window.MutationObserver) {
			var mo = new MutationObserver(function () { refreshAll(); });
			mo.observe(obsTarget, { childList: true, subtree: true });
		}
		// Fallback gegen spät nachladende Legacy-Renderer.
		setInterval(refreshAll, 400);
		setInterval(serializeBlocksForce, 600);
	});
}(jQuery));

