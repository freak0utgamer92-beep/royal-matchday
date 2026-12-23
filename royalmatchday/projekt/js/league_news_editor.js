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
	var T_TEAM = 'team_row';
	var T_MATCH = 'match_highlight';
	var T_LIST = 'list';
	var T_DIV = 'divider';

	function selectedCategory() {
		var el = document.querySelector('select[name="category"]');
		return el ? String(el.value || '') : '';
	}

	function selectedLeagueId() {
		var el = document.querySelector('select[name="liga_id"]');
		if (el) {
			var v = parseInt(el.value || 0, 10) || 0;
			if (v > 0) return v;
		}
		var hidden = document.querySelector('input[name="liga_id"]');
		return hidden ? (parseInt(hidden.value || 0, 10) || 0) : 0;
	}

	function isPreviewCategory(cat) {
		return cat === 'spieltag_vorschau';
	}

	function isReportCategory(cat) {
		return cat === 'spieltag_bericht';
	}

	function parseMatchdayPhaseToInt(raw) {
		var s = (raw === undefined || raw === null) ? '' : String(raw);
		var m = s.match(/(\d{1,3})/);
		if (!m) return 0;
		var n = parseInt(m[1], 10);
		if (!n || n < 1) return 0;
		return n;
	}

	function currentMatchdayFilter() {
        var picker=document.getElementById('ln-pick-day');
        if (picker && picker.value) return picker.value;
		var el = document.querySelector('input[name=\"matchday_phase\"]');
		if (!el) return 0;
		return parseMatchdayPhaseToInt(el.value);
	}

	function clubOptionsHtml() {
		var h = '<option value="0">—</option>';
		if (!window.LN_CLUBS || !LN_CLUBS.length) {
			return h;
		}
		var ligaId = selectedLeagueId();
		for (var i = 0; i < LN_CLUBS.length; i++) {
			var c = LN_CLUBS[i];
			var clubLigaId = parseInt(c.liga_id || 0, 10) || 0;
			if (ligaId > 0 && clubLigaId > 0 && clubLigaId !== ligaId) {
				continue;
			}
			h += '<option value="' + c.id + '">' + $('<div>').text(c.name).html() + '</option>';
		}
		return h;
	}

	function matchOptionsHtml(matchday) {
		var md = matchday ? String(matchday) : '';
		var h = '<option value="0">—</option>';
		if (!window.LN_MATCHES || !LN_MATCHES.length) {
			return h;
		}
		for (var i = 0; i < LN_MATCHES.length; i++) {
			var m = LN_MATCHES[i];
			var isSimulated = String(m.berechnet) === '1';
			var mday = parseInt(m.matchday || 0, 10) || 0;
			if (md && String(m.round_key || mday) !== md) {
				continue;
			}
			var label = '';
			if (mday > 0) {
				label += (m.round_label || (mday + '. Spieltag')) + ' · ';
			}
			label += (m.home_name || '') + ' vs ' + (m.guest_name || '');
			if (isSimulated) {
				label += ' (' + (m.home_goals || 0) + ':' + (m.guest_goals || 0) + ')';
			}
			h += '<option value="' + m.match_id + '">' + $('<div>').text(label).html() + '</option>';
		}
		return h;
	}

	function blockShell(type, innerHtml) {
		return (
			'<div class="ln-block-item" data-type="' + type + '">' +
			'<div class="ln-block-head"><div class="ln-block-handle"><i class="icon-resize-vertical"></i> ' +
			'<span class="ln-block-label"></span></div><div class="ln-block-actions">' +
			'<button type="button" class="ln-block-action ln-duplicate-block"><i class="icon-copy"></i> Duplizieren</button>' +
			'<button type="button" class="ln-block-action ln-remove-block"><i class="icon-trash"></i> ' + (window.LN_MSG_REMOVE || 'Entfernen') + '</button>' +
			'</div></div><div class="ln-block-body">' + innerHtml + '</div></div>'
		);
	}

	function renderText(content) {
		content = content || {};
		var body = content.body || '';
		return blockShell(T_TEXT,
			'<label>Text eingeben</label>' +
			'<textarea class="ln-text-body" rows="6" placeholder="Schreibe hier deinen Text...">' + $('<div>').text(body).html() + '</textarea>' +
			'<div class="ln-char-count">' + String(body).length + ' Zeichen</div>');
	}

	function renderTeamRow(content) {
		content = content || {};
		var cid = content.club_id || 0;
		var txt = content.text || '';
		var sel = clubOptionsHtml();
		var html = blockShell(T_TEAM,
			'<label>' + (window.LN_LBL_TEAM_ROW || 'Verein + Text') + '</label>' +
			'<select class="ln-team-id span12">' + sel + '</select>' +
			'<textarea class="span12 ln-team-text" rows="2" placeholder="">' + $('<div>').text(txt).html() + '</textarea>');
		var $h = $(html);
		$h.find('select').val(String(cid));
		return $h;
	}

	function renderMatch(content) {
		content = content || {};
		var sid = parseInt(content.spiel_id || 0, 10) || 0;
		var md = currentMatchdayFilter();
		var sel = matchOptionsHtml(md);
		var html = blockShell(T_MATCH,
			'<label>' + (window.LN_LBL_MATCH || 'Spiel') + '</label>' +
			'<select aria-label="Begegnung" class="ln-match-id span12">' + sel + '</select>' +
			'<label>Überschrift der Begegnung<input class="ln-match-heading span12" maxlength="240" value="' + escapeHtml(content.heading || '').replace(/"/g, '&quot;') + '"></label>' +
            '<div class="ln-match-format" aria-label="Textformatierung"><button type="button" data-ln-mark="**"><b>Fett</b></button><button type="button" data-ln-mark="_"><i>Kursiv</i></button><button type="button" data-ln-mark="## ">Überschrift</button><button type="button" data-ln-mark="- ">Liste</button></div>' +
			'<label>Individueller Bericht<textarea class="ln-match-text span12" rows="7">' + escapeHtml(content.text || '') + '</textarea></label>');
		var $h = $(html);
		$h.find('.ln-match-id').val(String(sid));
        var fixture=window.LN_MATCHES && LN_MATCHES.find(function(item){return Number(item.match_id)===sid;});
        if (fixture) $h.find('.ln-block-label').text(fixture.home_name+' – '+fixture.guest_name);
		return $h;
	}

	function renderList(content) {
		content = content || {};
		var items = content.items || [];
		var body = items.join('\n');
		return blockShell(T_LIST,
			'<label>' + (window.LN_LBL_LIST || 'Liste') + ' - ein Eintrag je Zeile</label>' +
			'<textarea class="ln-list-items" rows="5" placeholder="Ersten Listenpunkt eingeben...">' + $('<div>').text(body).html() + '</textarea>');
	}

	function renderDivider() {
		return blockShell(T_DIV, '<hr class="ln-divider-preview" />');
	}

	function blockContent($block) {
		var type = $block.data('type');
		if (type === T_TEXT) return { body: $block.find('.ln-text-body').val() || '' };
		if (type === T_TEAM) return { club_id: parseInt($block.find('.ln-team-id').val(), 10) || 0, text: $block.find('.ln-team-text').val() || '' };
		if (type === T_MATCH) return { spiel_id: parseInt($block.find('.ln-match-id').val(), 10) || 0, heading: $block.find('.ln-match-heading').val() || '', text: $block.find('.ln-match-text').val() || '' };
		if (type === T_LIST) return { items: ($block.find('.ln-list-items').val() || '').split(/\r?\n/) };
		return {};
	}

	function updateCategoryUi() {
		var $select = $('select[name="category"]');
		var category = String($select.val() || '');
		var label = $select.find('option:selected').text();
		$('#ln-category-badge, #ln-preview-category').attr('data-category', category).text(label);
        var matchday = isPreviewCategory(category) || isReportCategory(category);
        $('#ln-preview-report').toggle(matchday);
        $('#ln-preview-article').toggle(!matchday);
		var cover = document.getElementById('ln-editor-cover');
		if (!cover) return;
		var customCover = cover.getAttribute('data-custom-cover');
		if (customCover) {
			cover.setAttribute('src', customCover);
			return;
		}
		var src = cover.getAttribute('data-default-cover');
		if (category === T_TEXT) src = cover.getAttribute('data-default-cover');
		else if (category === 'spieltag_vorschau') src = cover.getAttribute('data-preview-cover');
		else if (category === 'spieltag_bericht') src = cover.getAttribute('data-report-cover');
		else if (category === 'saison_analyse' || category === 'transfer_analyse') src = cover.getAttribute('data-table-cover');
		else if (category === 'sonder') src = cover.getAttribute('data-cup-cover');
		cover.setAttribute('src', src || cover.getAttribute('data-default-cover'));
	}

	function escapeHtml(value) {
		return $('<div>').text(value === undefined || value === null ? '' : String(value)).html();
	}

	function renderPreview() {
		var blocks = [];
		$('#ln-blocks .ln-block-item').each(function () {
			var $block = $(this);
			var type = $block.data('type');
			var content = blockContent($block);
			if (type === T_TEXT && content.body) blocks.push('<div class="ln-preview-block">' + escapeHtml(content.body).replace(/\n/g, '<br>') + '</div>');
			else if (type === T_TEAM) {
				var club = $block.find('.ln-team-id option:selected').text();
				blocks.push('<div class="ln-preview-block"><strong>' + escapeHtml(club) + '</strong>' + (content.text ? '<br>' + escapeHtml(content.text).replace(/\n/g, '<br>') : '') + '</div>');
			} else if (type === T_MATCH) {
				var match = $block.find('.ln-match-id option:selected').text();
				blocks.push('<section class="ln-preview-block"><div>' + escapeHtml(match) + '</div><h3>' + escapeHtml(content.heading) + '</h3><div>' + escapeHtml(content.text).replace(/\n/g, '<br>') + '</div></section>');
			} else if (type === T_LIST) {
				var items = $.grep(content.items, function (item) { return $.trim(item).length > 0; });
				if (items.length) blocks.push('<div class="ln-preview-block"><ul><li>' + $.map(items, escapeHtml).join('</li><li>') + '</li></ul></div>');
			} else if (type === T_DIV) blocks.push('<hr class="ln-preview-divider">');
		});
		$('#ln-preview-title').text($('#ln-news-title').val() || 'Beitrag ohne Titel');
		$('#ln-preview-meta').text([$('#ln-news-league option:selected').text(), $('#ln-news-phase').val()].filter(function (v) { return $.trim(v || '').length; }).join(' - '));
		$('#ln-preview-body').html(blocks.length ? blocks.join('') : '<p class="ln-empty-preview">Noch kein Inhalt vorhanden.</p>');
		updateCategoryUi();
		$('#ln-preview-cover').attr('src', $('#ln-editor-cover').attr('src') || '').attr('alt', $('#ln-news-title').val() || 'Titelbild');
		$('#ln-preview-overlay').show().attr('aria-hidden', 'false');
	}

	function setLabel($el) {
		var t = $el.data('type');
		var map = {};
		map[T_TEXT] = window.LN_LBL_TEXT || 'Text';
		map[T_TEAM] = window.LN_LBL_TEAM_ROW || 'Verein';
		map[T_MATCH] = window.LN_LBL_MATCH || 'Spiel';
		map[T_LIST] = window.LN_LBL_LIST || 'Liste';
		map[T_DIV] = window.LN_LBL_DIV || 'Trenner';
		if (t!==T_MATCH || !$el.find('.ln-block-label').text()) $el.find('.ln-block-label').text(map[t] || t);
	}

	function serializeBlocks() {
		var out = [];
        var intro=$('#ln-news-intro').val();
        if (intro && intro.trim()) out.push({type:T_TEXT,content:{body:intro}});
		$('#ln-blocks .ln-block-item').each(function () {
			var $b = $(this);
			var t = $b.data('type');
			if (t === T_TEXT) {
				out.push({ type: t, content: { body: $b.find('.ln-text-body').val() } });
			} else if (t === T_TEAM) {
				out.push({ type: t, content: { club_id: parseInt($b.find('.ln-team-id').val(), 10), text: $b.find('.ln-team-text').val() } });
			} else if (t === T_MATCH) {
				out.push({
					type: t,
					content: blockContent($b)
				});
			} else if (t === T_LIST) {
				var lines = $b.find('.ln-list-items').val().split(/\r?\n/);
				out.push({ type: t, content: { items: lines } });
			} else if (t === T_DIV) {
				out.push({ type: t, content: {} });
			}
		});
		$('#blocks_json').val(JSON.stringify(out));
	}

	function bindSortable() {
		if ($.fn.sortable) {
			$('#ln-blocks').sortable({
				handle: '.ln-block-handle',
				axis: 'y',
				update: serializeBlocks
			});
		}
	}

	function addBlock(type, content) {
		var $el;
		if (type === T_TEXT) {
			$el = $(renderText(content));
		} else if (type === T_TEAM) {
			$el = renderTeamRow(content);
		} else if (type === T_MATCH) {
			$el = renderMatch(content);
		} else if (type === T_LIST) {
			$el = $(renderList(content));
		} else if (type === T_DIV) {
			$el = $(renderDivider());
		} else {
			return;
		}
		if (!$el || !$el.jquery) {
			$el = $($el);
		}
		setLabel($el);
		$('#ln-blocks').append($el);
	}

	$(function () {
		var ui = readJsonScript('ln-json-ui', {});
		window.LN_MSG_REMOVE = ui.remove || window.LN_MSG_REMOVE || 'Entfernen';
		window.LN_LBL_TEXT = ui.text || window.LN_LBL_TEXT || 'Text';
		window.LN_LBL_TEAM_ROW = ui.team_row || window.LN_LBL_TEAM_ROW || '';
		window.LN_LBL_MATCH = ui.match || window.LN_LBL_MATCH || '';
		window.LN_LBL_LIST = ui.list || window.LN_LBL_LIST || '';
		window.LN_LBL_DIV = ui.div || window.LN_LBL_DIV || '';
		window.LN_CLUBS = readJsonScript('ln-json-clubs', []);
		window.LN_MATCHES = readJsonScript('ln-json-matches', []);
		window.LN_INITIAL_BLOCKS = readJsonScript('ln-json-blocks', []);
		var initial = window.LN_INITIAL_BLOCKS;
		if (initial && initial.length) {
            if (initial[0].type===T_TEXT) {
                $('#ln-news-intro').val(initial[0].content.body || '');
                initial=initial.slice(1);
            }
			for (var i = 0; i < initial.length; i++) {
				var row = initial[i];
				addBlock(row.type, row.content);
			}
		}
		bindSortable();

		$('#ln-add-text').on('click', function () { addBlock(T_TEXT, { body: '' }); serializeBlocks(); });
		$('#ln-add-team').on('click', function () { addBlock(T_TEAM, {}); serializeBlocks(); });
		$('#ln-add-match').on('click', function () { addBlock(T_MATCH, { spiel_id: 0 }); serializeBlocks(); });
		$('#ln-add-list').on('click', function () { addBlock(T_LIST, { items: [] }); serializeBlocks(); });
		$('#ln-add-div').on('click', function () { addBlock(T_DIV, {}); serializeBlocks(); });

		$('#ln-blocks').on('click', '.ln-remove-block', function () {
			$(this).closest('.ln-block-item').remove();
			serializeBlocks();
		});
		$('#ln-blocks').on('click', '.ln-duplicate-block', function () {
			var $source = $(this).closest('.ln-block-item');
			var type = $source.data('type');
			var $before = $source.next();
			addBlock(type, blockContent($source));
			var $copy = $('#ln-blocks .ln-block-item').last();
			if ($before.length) $copy.insertBefore($before);
			serializeBlocks();
		});
        $('#ln-add-round').on('click', function () {
            var day = currentMatchdayFilter();
            if (!day) { $('#ln-round-feedback').text('Bitte zuerst den Spieltag eingeben.'); return; }
            var existing = {};
            $('#ln-blocks .ln-match-id').each(function () { existing[this.value] = true; });
            var count = 0;
            var options = $(matchOptionsHtml(day));
            options.each(function () {
                var id = Number(this.value);
                if (!id || existing[id]) return;
                var match = LN_MATCHES.find(function(item) { return Number(item.match_id) === id; });
                var copy = match ? (isReportCategory(selectedCategory()) ? match.review_copy : match.preview_copy) : {};
                $('#ln-blocks').append(renderMatch($.extend({spiel_id:id},copy)));
                existing[id] = true;
                count++;
            });
            $('#ln-round-feedback').text(count ? count + ' Begegnungen ergänzt.' : 'Keine weiteren Begegnungen für diese Auswahl.');
            serializeBlocks();
        });
        const refreshMatchPicker = function () {
            $('#ln-direct-match').html(matchOptionsHtml(currentMatchdayFilter()));
        };
        $('#ln-pick-day').on('change',function () {
            $('#ln-news-phase').val(this.options[this.selectedIndex].text).trigger('change');
            refreshMatchPicker();
        });
        $('#ln-news-category,#ln-news-phase').on('change',refreshMatchPicker);
        refreshMatchPicker();
        $('#ln-direct-match').on('change',function () {
            if (Number(this.value)>0) $('#ln-open-match').trigger('click');
        });
        $('#ln-open-match').on('click',function () {
            const id=Number($('#ln-direct-match').val());
            const fixture=LN_MATCHES.find(item=>Number(item.match_id)===id);
            if (!fixture) {
                $('#ln-round-feedback').text('Bitte eine Begegnung wählen.');
                return;
            }
            let block=$('#ln-blocks .ln-match-id').filter(function () { return Number(this.value)===id; }).closest('.ln-block-item');
            if (!block.length) {
                const copy=isReportCategory(selectedCategory())?fixture.review_copy:fixture.preview_copy;
                block=renderMatch($.extend({spiel_id:id},copy));
                $('#ln-blocks').append(block);
                serializeBlocks();
            }
            $('#ln-blocks .ln-block-item[data-type="'+T_MATCH+'"] .ln-block-body').hide();
            block.find('.ln-block-body').show();
            block[0].scrollIntoView({block:'start'});
            block.find('.ln-match-heading').trigger('focus');
        });
        $('#ln-blocks').on('click','.ln-block-item[data-type="'+T_MATCH+'"] .ln-block-handle',function(){
            $(this).closest('.ln-block-item').find('.ln-block-body').toggle();
        });
        $('#ln-blocks').on('click','[data-ln-mark]',function () {
            const mark=this.dataset.lnMark;
            const field=$(this).closest('.ln-block-body').find('.ln-match-text')[0];
            const start=field.selectionStart;
            const end=field.selectionEnd;
            const selection=field.value.slice(start,end);
            field.setRangeText(mark.endsWith(' ')?'\n'+mark+selection+'\n':mark+selection+mark,start,end,'end');
            field.focus();
            serializeBlocks();
        });
		$('#ln-blocks').on('change keyup', 'input,select,textarea', serializeBlocks);
		$('#ln-blocks').on('input keyup', '.ln-text-body', function () {
			$(this).siblings('.ln-char-count').text(String($(this).val() || '').length + ' Zeichen');
		});
		$('#ln-news-title').on('input keyup', function () {
			$('#ln-title-count').text(String($(this).val() || '').length + ' / 255');
		}).trigger('input');
		$('#ln-hero-file').on('change', function () {
			var file = this.files && this.files[0];
			if (!file) return;
			if (file.size > 5242880) {
				window.alert('Das Titelbild darf maximal 5 MB groß sein.');
				this.value = '';
				return;
			}
			if ($.inArray(file.type, ['image/jpeg', 'image/png', 'image/webp']) < 0) {
				window.alert('Erlaubt sind JPG, PNG und WEBP.');
				this.value = '';
				return;
			}
			var input = this;
			var reader = new FileReader();
			reader.onload = function (event) {
				$('#ln-editor-cover').attr('src', event.target.result).attr('data-custom-cover', event.target.result);
				$('#ln-remove-hero-value').val('0');
			};
			reader.onerror = function () { input.value = ''; };
			reader.readAsDataURL(file);
		});
		$('#ln-remove-hero, #ln-default-hero').on('click', function () {
			$('#ln-hero-file').val('');
			$('#ln-editor-cover').attr('data-custom-cover', '');
			$('#ln-remove-hero-value').val('1');
			updateCategoryUi();
		});
		$('#ln-preview-article').on('click', renderPreview);
        $('#ln-preview-report').on('click',function(event){
            event.preventDefault();
            if (!$('#ln-blocks .ln-match-id').filter(function(){return Number(this.value)>0;}).length) $('#ln-add-round').trigger('click');
            serializeBlocks();
            if (!$('#ln-blocks .ln-match-id').filter(function(){return Number(this.value)>0;}).length) {
                $('#ln-round-feedback').text('Bitte zuerst einen Spieltag oder eine K.-o.-Runde mit Begegnungen auswählen.');
                return;
            }
            const form=this.form;
            const data=new FormData(form);
            data.set('ln_save_mode','preview');
            if (!data.get('title')) data.set('title',$('#ln-pick-day option:selected').text());
            const button=this;
            button.disabled=true;
            $('#ln-inline-preview').text('Berichtsvorschau wird geladen …');
            fetch(form.action || window.location.href,{method:'POST',body:data}).then(response=>response.text()).then(html=>{
                const parsed=new DOMParser().parseFromString(html,'text/html');
                const report=parsed.querySelector('.rmd-matchday-report');
                if (!report) throw new Error('Vorschau konnte nicht geladen werden. Bitte Auswahl prüfen.');
                document.getElementById('ln-inline-preview').replaceChildren(report);
            }).catch(error=>$('#ln-inline-preview').text(error.message)).finally(()=>button.disabled=false);
        });
		$('.ln-preview-close, #ln-preview-overlay').on('click', function (event) {
			if (event.target !== this) return;
			$('#ln-preview-overlay').hide().attr('aria-hidden', 'true');
		});
		$(document).on('keyup', function (event) {
			if (event.keyCode === 27) $('#ln-preview-overlay').hide().attr('aria-hidden', 'true');
		});

		// Matchday filter: matchday_phase steuert Match-Options in allen Match-Blöcken.
		$(document).on('change keyup input', 'input[name=\"matchday_phase\"]', function () {
			var md = currentMatchdayFilter();
			$('#ln-blocks .ln-block-item[data-type=\"' + T_MATCH + '\"]').each(function () {
				var $b = $(this);
				var $sel = $b.find('.ln-match-id');
				if (!$sel.length) return;
				var cur = $sel.val();
				$sel.html(matchOptionsHtml(md));
				if (cur) {
					$sel.val(cur);
				}
			});
		});
		$(document).on('change', 'select[name="category"]', function () {
			var md = currentMatchdayFilter();
			$('#ln-blocks .ln-block-item[data-type="' + T_MATCH + '"]').each(function () {
				var $b = $(this);
				var $sel = $b.find('.ln-match-id');
				if (!$sel.length) return;
				var cur = $sel.val();
				$sel.html(matchOptionsHtml(md));
				if (cur) $sel.val(cur);
			});
			serializeBlocks();
			updateCategoryUi();
		});
		$(document).on('change', 'select[name="liga_id"]', function () {
			$('#ln-blocks .ln-block-item[data-type="' + T_TEAM + '"]').each(function () {
				var $b = $(this);
				var $sel = $b.find('.ln-team-id');
				if (!$sel.length) return;
				var cur = $sel.val();
				$sel.html(clubOptionsHtml());
				if (cur) $sel.val(cur);
			});
			serializeBlocks();
		});

		$('form.ln-news-form').on('submit', function () {
			serializeBlocks();
		});
		serializeBlocks();
		updateCategoryUi();
	});
}(jQuery));
