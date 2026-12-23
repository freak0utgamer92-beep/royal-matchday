/* global jQuery */
(function ($) {
	'use strict';

	function readJsonScript(id, defVal) {
		var el = document.getElementById(id);
		if (!el || el.textContent === undefined || el.textContent === null) {
			return defVal;
		}
		var raw = String(el.textContent).replace(/^\s+|\s+$/g, '');
		if (!raw.length) {
			return defVal;
		}
		try {
			return JSON.parse(raw);
		} catch (err) {
			return defVal;
		}
	}

	var T_TEXT = 'text';
	var T_IMAGE = 'image';
	var T_QUOTE = 'quote';
	var T_LIST = 'list';
	var T_DIV = 'divider';
	var T_LOGO = 'club_logo';
	var T_MATCH = 'match';

	function selectedCategory() {
		var el = document.querySelector('select[name="category"]');
		return el ? String(el.value || '') : '';
	}

	function isPreviewCategory(cat) {
		return cat === 'spiel_vorschau';
	}

	function isReportCategory(cat) {
		return cat === 'spielbericht';
	}

	function matchOptionsHtml() {
		var h = '<option value="0">—</option>';
		if (!window.CN_MATCHES || !CN_MATCHES.length) {
			return h;
		}
		var cat = selectedCategory();
		for (var i = 0; i < CN_MATCHES.length; i++) {
			var m = CN_MATCHES[i];
			var isSimulated = String(m.berechnet) === '1';
			if (isPreviewCategory(cat) && isSimulated) {
				continue;
			}
			if (isReportCategory(cat) && !isSimulated) {
				continue;
			}
			var md = parseInt(m.matchday || 0, 10) || 0;
			var label = '';
			if (md > 0) {
				label += 'ST ' + md + ': ';
			}
			label += m.home_name + ' vs ' + m.guest_name;
			if (isSimulated && m.home_goals !== undefined && m.guest_goals !== undefined) {
				label += ' (' + m.home_goals + ':' + m.guest_goals + ')';
			}
			h += '<option value="' + m.match_id + '">' + $('<div>').text(label).html() + '</option>';
		}
		return h;
	}

	function blockShell(type, innerHtml) {
		return (
			'<div class="cn-block-item well well-small clearfix" data-type="' + type + '">' +
			'<div class="cn-block-handle" style="cursor:move;margin-bottom:8px;color:#7a0f0f;"><i class="icon-resize-vertical"></i> ' +
			'<span class="cn-block-label"></span></div>' + innerHtml +
			'<button type="button" class="btn btn-mini btn-danger cn-remove-block">' + (window.CN_MSG_REMOVE || 'Entfernen') + '</button>' +
			'</div>'
		);
	}

	function renderText(content) {
		content = content || {};
		var body = content.body || '';
		return blockShell(T_TEXT,
			'<label>' + (window.CN_LBL_TEXT || 'Text') + '</label>' +
			'<textarea class="input-block-level cn-text-body" rows="5">' + $('<div>').text(body).html() + '</textarea>');
	}

	function renderImage(content, ctxRoot) {
		content = content || {};
		var cap = content.caption || '';
		var file = content.file || '';
		var preview = '';
		if (file.length && ctxRoot) {
			preview = '<div class="cn-img-preview"><img src="' +
				ctxRoot + '/uploads/club_news/' + $('<div>').text(file).html() +
				'" alt="" style="max-height:120px;border-radius:4px;" /></div>';
		}
		return blockShell(T_IMAGE,
			preview +
			'<label>' + (window.CN_LBL_IMAGE || 'Bild') + '</label>' +
			'<input type="file" class="input-block-level cn-image-file" name="cn_images[]" accept="image/jpeg,image/png" />' +
			'<input type="hidden" class="cn-img-existing" value="' + $('<div>').text(file).html() + '" />' +
			'<label>' + (window.CN_LBL_CAPTION || '') + '</label>' +
			'<input type="text" class="input-block-level cn-img-caption" maxlength="500" value="' + $('<div>').text(cap).html() + '" />');
	}

	function renderQuote(content) {
		content = content || {};
		var body = content.body || '';
		var attr = content.attribution || '';
		return blockShell(T_QUOTE,
			'<label>' + (window.CN_LBL_QUOTE || 'Zitat') + '</label>' +
			'<textarea class="input-block-level cn-quote-body" rows="3">' + $('<div>').text(body).html() + '</textarea>' +
			'<label>' + (window.CN_LBL_ATTR || '') + '</label>' +
			'<input type="text" class="input-block-level cn-quote-attr" maxlength="200" value="' + $('<div>').text(attr).html() + '" />');
	}

	function renderList(content) {
		content = content || {};
		var items = content.items || [];
		var body = items.join('\n');
		return blockShell(T_LIST,
			'<label>' + (window.CN_LBL_LIST || 'Liste') + '</label>' +
			'<textarea class="input-block-level cn-list-items" rows="4">' + $('<div>').text(body).html() + '</textarea>');
	}

	function renderDivider() {
		return blockShell(T_DIV, '<p class="muted">' + (window.CN_LBL_DIV || '') + '</p><hr style="border-color:#d4af37;" />');
	}

	function renderLogo() {
		return blockShell(T_LOGO, '<p class="muted">' + (window.CN_LBL_LOGO || '') + '</p>');
	}

	function renderMatch(content) {
		content = content || {};
		var sid = content.spiel_id || 0;
		var sel = matchOptionsHtml();
		var html = blockShell(T_MATCH,
			'<label>' + (window.CN_LBL_MATCH || 'Spiel') + '</label>' +
			'<select class="input-block-level cn-match-id">' + sel + '</select>');
		var $h = $(html);
		$h.find('select').val(String(sid));
		return $h;
	}

	function setLabel($el) {
		var t = $el.data('type');
		var map = {};
		map[T_TEXT] = window.CN_LBL_TEXT || 'Text';
		map[T_IMAGE] = window.CN_LBL_IMAGE || 'Bild';
		map[T_QUOTE] = window.CN_LBL_QUOTE || 'Zitat';
		map[T_LIST] = window.CN_LBL_LIST || 'Liste';
		map[T_DIV] = window.CN_LBL_DIV || 'Trenner';
		map[T_LOGO] = window.CN_LBL_LOGO || 'Logo';
		map[T_MATCH] = window.CN_LBL_MATCH || 'Spiel';
		$el.find('.cn-block-label').text(map[t] || t);
	}

	function serializeBlocks() {
		var out = [];
		$('#cn-blocks .cn-block-item').each(function () {
			var $b = $(this);
			var t = $b.data('type');
			if (t === T_TEXT) {
				out.push({ type: t, content: { body: $b.find('.cn-text-body').val() } });
			} else if (t === T_IMAGE) {
				out.push({
					type: t,
					content: {
						caption: $b.find('.cn-img-caption').val(),
						file: $b.find('.cn-img-existing').val() || '',
					},
				});
			} else if (t === T_QUOTE) {
				out.push({
					type: t,
					content: {
						body: $b.find('.cn-quote-body').val(),
						attribution: $b.find('.cn-quote-attr').val(),
					},
				});
			} else if (t === T_LIST) {
				var lines = $b.find('.cn-list-items').val().split(/\r?\n/);
				out.push({ type: t, content: { items: lines } });
			} else if (t === T_DIV) {
				out.push({ type: t, content: {} });
			} else if (t === T_LOGO) {
				out.push({ type: t, content: {} });
			} else if (t === T_MATCH) {
				out.push({
					type: t,
					content: { spiel_id: parseInt($b.find('.cn-match-id').val(), 10) },
				});
			}
		});
		$('#blocks_json').val(JSON.stringify(out));
	}

	function bindSortable() {
		if ($.fn.sortable) {
			$('#cn-blocks').sortable({
				handle: '.cn-block-handle',
				axis: 'y',
				update: serializeBlocks,
			});
		}
	}

	function addBlock(type, content, ctxRoot) {
		var $el;
		if (type === T_TEXT) {
			$el = $(renderText(content));
		} else if (type === T_IMAGE) {
			$el = $(renderImage(content, ctxRoot));
		} else if (type === T_QUOTE) {
			$el = $(renderQuote(content));
		} else if (type === T_LIST) {
			$el = $(renderList(content));
		} else if (type === T_DIV) {
			$el = $(renderDivider());
		} else if (type === T_LOGO) {
			$el = $(renderLogo());
		} else if (type === T_MATCH) {
			$el = renderMatch(content);
		} else {
			return;
		}
		if (!$el || !$el.jquery) {
			$el = $($el);
		}
		setLabel($el);
		$('#cn-blocks').append($el);
	}

	$(function () {
		var ui = readJsonScript('cn-json-ui', {});
		window.CN_MSG_REMOVE = ui.remove || window.CN_MSG_REMOVE;
		window.CN_LBL_TEXT = ui.text;
		window.CN_LBL_IMAGE = ui.image;
		window.CN_LBL_QUOTE = ui.quote;
		window.CN_LBL_LIST = ui.list;
		window.CN_LBL_DIV = ui.div;
		window.CN_LBL_LOGO = ui.club_logo;
		window.CN_LBL_MATCH = ui.match;
		window.CN_LBL_CAPTION = ui.caption;
		window.CN_LBL_ATTR = ui.attribution;

		window.CN_MATCHES = readJsonScript('cn-json-matches', []);
		var ctxRoot = readJsonScript('cn-json-ctx', '');
		if (typeof ctxRoot === 'string') {
			window.CN_CTX = ctxRoot;
		}
		var initial = readJsonScript('cn-json-blocks', []);
		if (initial && initial.length) {
			for (var i = 0; i < initial.length; i++) {
				var row = initial[i];
				addBlock(row.type, row.content, ctxRoot);
			}
		} else {
			addBlock(T_TEXT, { body: '' }, ctxRoot);
		}
		bindSortable();

		$('#cn-add-text').on('click', function () { addBlock(T_TEXT, { body: '' }, ctxRoot); serializeBlocks(); });
		$('#cn-add-image').on('click', function () { addBlock(T_IMAGE, {}, ctxRoot); serializeBlocks(); });
		$('#cn-add-quote').on('click', function () { addBlock(T_QUOTE, {}, ctxRoot); serializeBlocks(); });
		$('#cn-add-list').on('click', function () { addBlock(T_LIST, { items: [] }, ctxRoot); serializeBlocks(); });
		$('#cn-add-div').on('click', function () { addBlock(T_DIV, {}, ctxRoot); serializeBlocks(); });
		$('#cn-add-logo').on('click', function () { addBlock(T_LOGO, {}, ctxRoot); serializeBlocks(); });
		$('#cn-add-match').on('click', function () { addBlock(T_MATCH, {}, ctxRoot); serializeBlocks(); });

		$('#cn-blocks').on('click', '.cn-remove-block', function () {
			$(this).closest('.cn-block-item').remove();
			serializeBlocks();
		});
		$('#cn-blocks').on('change keyup input paste', 'input,select,textarea', serializeBlocks);
		$(document).on('change', 'select[name="category"]', function () {
			$('#cn-blocks .cn-block-item[data-type="' + T_MATCH + '"]').each(function () {
				var $sel = $(this).find('.cn-match-id');
				if (!$sel.length) return;
				var cur = $sel.val();
				$sel.html(matchOptionsHtml());
				if (cur) $sel.val(cur);
			});
			serializeBlocks();
		});

		$('form.cn-news-form').on('submit', function () {
			serializeBlocks();
		});
		serializeBlocks();
	});
}(jQuery));
