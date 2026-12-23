(function () {
	'use strict';

	var MIN_LEN = 2;
	var DEBOUNCE_MS = 280;

	function escHtml(s) {
		return String(s || '')
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function buildAjaxUrl(root, blockId, query) {
		var base = String(root || '').replace(/\/+$/, '');
		if (base.length && base.charAt(0) !== '/') {
			base = '/' + base;
		}
		// Dedicated endpoint — works without regenerated module block cache.
		var path = (base.length ? base + '/' : '/') + 'global-search-ajax.php';
		return path + '?query=' + encodeURIComponent(query);
	}

	function parseItems(payload) {
		if (!payload) return [];
		if (typeof payload === 'string') {
			try {
				payload = JSON.parse(payload);
			} catch (e) {
				return [];
			}
		}
		if (payload.items && Array.isArray(payload.items)) {
			return payload.items;
		}
		return [];
	}

	function init() {
		var root = document.getElementById('cfmGlobalSearch');
		if (!root) return;

		var input = document.getElementById('cfmGlobalSearchInput');
		var list = document.getElementById('cfmGlobalSearchResults');
		if (!input || !list) return;

		var contextRoot = root.getAttribute('data-context-root') || '';
		var blockId = input.getAttribute('data-ajaxblock') || 'global-search-ajax';
		var timer = null;
		var lastQuery = '';
		var activeIdx = -1;

		function hideResults() {
			list.hidden = true;
			list.innerHTML = '';
			input.setAttribute('aria-expanded', 'false');
			activeIdx = -1;
		}

		function typeLabel(type) {
			if (type === 'team') {
				return root.getAttribute('data-type-team') || 'Verein';
			}
			return root.getAttribute('data-type-player') || 'Spieler';
		}

		function renderItems(items) {
			if (!items || !items.length) {
				list.innerHTML = '<li class="cfm-global-search__empty" role="presentation">' + escHtml(root.getAttribute('data-empty') || 'Keine Treffer') + '</li>';
				list.hidden = false;
				input.setAttribute('aria-expanded', 'true');
				return;
			}

			var html = '';
			for (var i = 0; i < items.length; i++) {
				var it = items[i];
				html += '<li class="cfm-global-search__item" role="option">'
					+ '<a class="cfm-global-search__link" href="' + escHtml(it.url) + '">'
					+ '<span class="cfm-global-search__type">' + escHtml(typeLabel(it.type)) + '</span>'
					+ '<span class="cfm-global-search__name">' + escHtml(it.label) + '</span>';
				if (it.meta && String(it.meta).length) {
					html += '<span class="cfm-global-search__meta">' + escHtml(it.meta) + '</span>';
				}
				html += '</a></li>';
			}
			list.innerHTML = html;
			list.hidden = false;
			input.setAttribute('aria-expanded', 'true');
			activeIdx = -1;
		}

		function fetchResults(q) {
			var url = buildAjaxUrl(contextRoot, blockId, q);

			if (typeof window.jQuery !== 'undefined') {
				window.jQuery.ajax({
					url: url,
					type: 'GET',
					dataType: 'text',
					cache: false,
					success: function (text) {
						if (lastQuery !== q) return;
						var items = [];
						try {
							items = parseItems(JSON.parse(String(text || '{}')));
						} catch (e) {
							items = [];
						}
						renderItems(items);
					},
					error: function () {
						if (lastQuery === q) hideResults();
					}
				});
				return;
			}

			if (typeof window.fetch === 'function') {
				window.fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
					.then(function (r) { return r.text(); })
					.then(function (text) {
						if (lastQuery !== q) return;
						renderItems(parseItems(JSON.parse(String(text || '{}'))));
					})
					.catch(function () {
						if (lastQuery === q) hideResults();
					});
				return;
			}

			var xhr = new XMLHttpRequest();
			xhr.open('GET', url, true);
			xhr.onreadystatechange = function () {
				if (xhr.readyState !== 4) return;
				if (lastQuery !== q) return;
				if (xhr.status < 200 || xhr.status >= 300) {
					hideResults();
					return;
				}
				try {
					renderItems(parseItems(JSON.parse(xhr.responseText)));
				} catch (e) {
					hideResults();
				}
			};
			xhr.send();
		}

		function onInput() {
			var q = (input.value || '').trim();
			if (q.length < MIN_LEN) {
				lastQuery = '';
				hideResults();
				return;
			}
			lastQuery = q;
			if (timer) window.clearTimeout(timer);
			timer = window.setTimeout(function () {
				fetchResults(q);
			}, DEBOUNCE_MS);
		}

		input.addEventListener('input', onInput);
		input.addEventListener('focus', onInput);

		input.addEventListener('keydown', function (e) {
			var links = list.querySelectorAll('.cfm-global-search__link');
			if (!links.length || list.hidden) return;

			if (e.key === 'ArrowDown') {
				e.preventDefault();
				activeIdx = Math.min(activeIdx + 1, links.length - 1);
			} else if (e.key === 'ArrowUp') {
				e.preventDefault();
				activeIdx = Math.max(activeIdx - 1, 0);
			} else if (e.key === 'Enter' && activeIdx >= 0) {
				e.preventDefault();
				window.location.href = links[activeIdx].href;
				return;
			} else if (e.key === 'Escape') {
				hideResults();
				return;
			} else {
				return;
			}

			for (var i = 0; i < links.length; i++) {
				links[i].parentNode.classList.toggle('is-active', i === activeIdx);
			}
		});

		document.addEventListener('click', function (e) {
			if (!root.contains(e.target)) {
				hideResults();
			}
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
