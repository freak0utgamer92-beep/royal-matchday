(function () {
	'use strict';

	var POLL_MS = 10000;
	var liveBidQueue = [];
	var liveBidShowing = false;

	function pad(n) {
		return n < 10 ? '0' + n : String(n);
	}

	function formatAmount(n, currency) {
		return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ' ' + currency;
	}

	function escapeHtml(value) {
		return String(value || '').replace(/[&<>"']/g, function (character) {
			return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'}[character];
		});
	}

	function digitsOnly(s) {
		return String(s || '').replace(/\D/g, '');
	}

	function formatThousandsSpaces(digits) {
		if (!digits) {
			return '';
		}
		return digits.replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
	}

	function parseMoneyInput(el) {
		return parseInt(digitsOnly(el && el.value), 10) || 0;
	}

	function setMoneyInput(el, amount) {
		if (!el) {
			return;
		}
		var d = String(Math.max(0, parseInt(amount, 10) || 0));
		el.value = d ? formatThousandsSpaces(d) : '';
	}

	function getPage() {
		return document.querySelector('.pad-page');
	}

	function getTimeOffset() {
		var page = getPage();
		if (!page) {
			return 0;
		}
		return parseInt(page.getAttribute('data-pa-time-offset'), 10) || 0;
	}

	function getGameNow() {
		return Math.floor(Date.now() / 1000) + getTimeOffset();
	}

	function queueLiveBid(playerName, oldAmount, newAmount, currency) {
		liveBidQueue.push({ playerName: playerName, oldAmount: oldAmount, newAmount: newAmount, currency: currency });
		showNextLiveBid();
	}

	function showNextLiveBid() {
		var toast = document.getElementById('padLiveBidToast');
		if (liveBidShowing || !toast || !liveBidQueue.length) {
			return;
		}
		liveBidShowing = true;
		var item = liveBidQueue.shift();
		var name = toast.querySelector('strong');
		var amount = toast.querySelector('em');
		if (name) { name.textContent = item.playerName || 'Spieler-Auktion'; }
		if (amount) { amount.textContent = formatAmount(item.newAmount, item.currency); }
		toast.hidden = false;
		window.setTimeout(function () { toast.classList.add('is-visible'); }, 20);
		window.setTimeout(function () {
			toast.classList.remove('is-visible');
			window.setTimeout(function () {
				toast.hidden = true;
				liveBidShowing = false;
				showNextLiveBid();
			}, 300);
		}, 6000);
	}

	function animateLiveBid(oldAmount, newAmount, currency) {
		var panel = document.querySelector('.pad-live-card');
		var change = document.getElementById('padLiveBidChange');
		if (panel) {
			panel.classList.remove('pad-live-card--new-bid');
			void panel.offsetWidth;
			panel.classList.add('pad-live-card--new-bid');
		}
		if (change) {
			change.innerHTML = (oldAmount > 0 ? '<span>' + escapeHtml(formatAmount(oldAmount, currency)) + '</span><i>↓ neues Gebot</i>' : '<i>Erstes Gebot</i>') + '<strong>' + escapeHtml(formatAmount(newAmount, currency)) + '</strong>';
			change.hidden = false;
		}
		window.setTimeout(function () {
			if (panel) { panel.classList.remove('pad-live-card--new-bid'); }
			if (change) { change.hidden = true; }
		}, 6500);
	}

	function tickDetailCountdown() {
		var el = document.getElementById('padCountdown');
		if (!el) {
			return;
		}
		var target = parseInt(el.getAttribute('data-pa-countdown'), 10) || 0;
		var scheduled = el.getAttribute('data-pa-scheduled') === '1';
		var now = getGameNow();
		var secs = Math.max(0, target - now);
		var days = Math.floor(secs / 86400);
		var rem = secs % 86400;
		var h = Math.floor(rem / 3600);
		var m = Math.floor((rem % 3600) / 60);
		var s = rem % 60;

		var dEl = el.querySelector('[data-pad-cd="days"]');
		var hEl = el.querySelector('[data-pad-cd="hours"]');
		var mEl = el.querySelector('[data-pad-cd="minutes"]');
		var sEl = el.querySelector('[data-pad-cd="seconds"]');
		if (dEl) {
			dEl.textContent = String(days);
		}
		if (hEl) {
			hEl.textContent = pad(h);
		}
		if (mEl) {
			mEl.textContent = pad(m);
		}
		if (sEl) {
			sEl.textContent = pad(s);
		}

		el.className = el.className.replace(/pad-countdown--\w+/g, '').trim();
		el.classList.add('pad-countdown');
		if (scheduled) {
			el.classList.add('pad-countdown--gold');
		} else if (secs < 3600) {
			el.classList.add('pad-countdown--urgent');
		} else if (secs < 10800) {
			el.classList.add('pad-countdown--warn');
		} else {
			el.classList.add('pad-countdown--gold');
		}
	}

	function renderHistory(bids, ctx) {
		var ul = document.getElementById('padHistoryList');
		if (!ul || !bids) {
			return;
		}
		if (!bids.length) {
			ul.innerHTML = '<li class="pad-history-empty"><i class="icon-legal"></i><strong>Noch keine Gebote abgegeben.</strong><span>Sei der Erste, der ein Gebot abgibt.</span></li>';
			return;
		}
		var html = '';
		for (var i = 0; i < bids.length; i++) {
			var b = bids[i];
			html += '<li class="pad-history-row' + (i === 0 ? ' pad-history-row--new' : '') + (b.is_you ? ' pad-history-row--you' : '') + '">';
			html += '<span class="pad-history-row__time">' + escapeHtml(b.date_label) + '</span>';
			html += '<span class="pad-history-row__team">';
			if (b.team_logo) { html += '<img src="' + escapeHtml(ctx) + '/uploads/club/' + escapeHtml(b.team_logo) + '" alt="" />'; }
			if (b.manager_name) { html += '<b>' + escapeHtml(b.manager_name) + '</b>'; }
			if (b.manager_name && b.team_name) { html += '<em>·</em>'; }
			html += escapeHtml(b.team_name) + '</span>';
			html += '<strong class="pad-history-row__amt">' + escapeHtml(b.amount_label) + '</strong>';
			html += '</li>';
		}
		ul.innerHTML = html;
	}

	function refreshHistory() {
		var page = getPage();
		if (!page) {
			return;
		}
		var url = page.getAttribute('data-pad-history-url');
		var aid = page.getAttribute('data-pad-auction-id');
		if (!url || !aid) {
			return;
		}
		var xhr = new XMLHttpRequest();
		xhr.open('GET', url + '&auction_id=' + encodeURIComponent(aid), true);
		xhr.onreadystatechange = function () {
			if (xhr.readyState !== 4 || xhr.status < 200 || xhr.status >= 300) {
				return;
			}
			var data;
			try {
				data = JSON.parse(xhr.responseText);
			} catch (e) {
				return;
			}
			if (data && data.ok && data.bids) {
				var ctx = document.body.getAttribute('data-context-root') || '';
				renderHistory(data.bids, ctx);
			}
		};
		xhr.send();
	}

	var wasLeading = false;

	function poll() {
		var page = getPage();
		if (!page) {
			return;
		}
		var url = page.getAttribute('data-pad-poll-url');
		var aid = page.getAttribute('data-pad-auction-id');
		var currency = page.getAttribute('data-pad-currency') || '€';
		if (!url || !aid) {
			return;
		}
		var xhr = new XMLHttpRequest();
		xhr.open('GET', url + '&auction_ids=' + encodeURIComponent(aid), true);
		xhr.onreadystatechange = function () {
			if (xhr.readyState !== 4 || xhr.status < 200 || xhr.status >= 300) {
				return;
			}
			var data;
			try {
				data = JSON.parse(xhr.responseText);
			} catch (e) {
				return;
			}
			if (!data || !data.ok || !data.auctions || !data.auctions.length) {
				return;
			}
			if (data.time_offset !== undefined) {
				page.setAttribute('data-pa-time-offset', String(parseInt(data.time_offset, 10) || 0));
			}
			var a = data.auctions[0];
			var previousHigh = parseInt(page.getAttribute('data-pad-current-high'), 10) || 0;
			var currentHigh = parseInt(a.high_amount, 10) || 0;
			var highEl = document.getElementById('padHighAmount');
			var bidHigh = document.getElementById('padBidHigh');
			var bidRangeEl = document.getElementById('padBidRange');
			var bidForm = document.getElementById('padBidForm');
			var bidCount = document.getElementById('padBidCount');
			var leaderRow = document.getElementById('padLeaderRow');
			var submitButton = document.querySelector('.pad-bid-submit');
			if (a.high_amount > 0) {
				var lbl = formatAmount(a.high_amount, currency);
				if (highEl) {
					highEl.textContent = lbl;
				}
				if (bidHigh) {
					bidHigh.textContent = lbl;
				}
			}
			if (a.bid_min > 0 && a.bid_max > 0) {
				var rangeLbl = formatAmount(a.bid_min, currency).replace(' ' + currency, '') + ' – ' + formatAmount(a.bid_max, currency);
				if (bidRangeEl) {
					bidRangeEl.textContent = rangeLbl;
				}
				if (bidForm) {
					bidForm.setAttribute('data-pad-min', String(a.bid_min));
					bidForm.setAttribute('data-pad-max', String(a.bid_max));
				}
			}
			if (currentHigh > previousHigh) {
				animateLiveBid(previousHigh, currentHigh, currency);
				queueLiveBid(a.player_name || page.getAttribute('data-pad-player-name'), previousHigh, currentHigh, currency);
			}
			page.setAttribute('data-pad-current-high', String(currentHigh));
			if (bidCount && a.bid_count !== undefined) {
				bidCount.textContent = String(a.bid_count) + ' Gebote';
			}
			if (leaderRow) {
				var leaderHtml = '';
				var contextRoot = document.body.getAttribute('data-context-root') || '';
				if (a.leading_team_name) {
					if (a.leading_team_logo) { leaderHtml += '<img src="' + escapeHtml(contextRoot) + '/uploads/club/' + escapeHtml(a.leading_team_logo) + '" alt="" />'; }
					leaderHtml += '<span>' + escapeHtml(a.leading_team_name) + '</span>';
					if (a.user_is_leading) { leaderHtml += '<b>Sie führen</b>'; }
					else if (a.user_has_bid) { leaderHtml += '<b class="is-outbid">Sie wurden überboten</b>'; }
				}
				leaderRow.innerHTML = leaderHtml;
			}
			if (submitButton && a.user_has_bid) {
				submitButton.textContent = 'Gebot erhöhen';
			}
			var cd = a.countdown;
			if (cd && cd.target_ts) {
				var cdEl = document.getElementById('padCountdown');
				if (cdEl) {
					cdEl.setAttribute('data-pa-countdown', String(cd.target_ts));
					cdEl.setAttribute('data-pa-scheduled', cd.scheduled ? '1' : '0');
				}
			}
			if (wasLeading && a.user_has_bid && !a.user_is_leading) {
				var toast = document.getElementById('padOutbidToast');
				var msg = page.getAttribute('data-pad-outbid-msg') || '';
				if (toast && msg) {
					toast.textContent = msg;
					toast.hidden = false;
					toast.classList.add('is-visible');
					window.setTimeout(function () {
						toast.classList.remove('is-visible');
						toast.hidden = true;
					}, 6000);
				}
			}
			wasLeading = !!a.user_is_leading;
			tickDetailCountdown();
			refreshHistory();
		};
		xhr.send();
	}

	function initQuickBids() {
		var form = document.getElementById('padBidForm');
		var input = document.getElementById('padAmount');
		if (!form || !input) {
			return;
		}
		var budget = parseInt(form.getAttribute('data-pad-budget'), 10) || 0;
		var warn = document.getElementById('padBudgetWarn');
		var error = document.getElementById('padBidError');

		function clearError() {
			input.classList.remove('is-invalid');
			if (error) {
				error.hidden = true;
				error.textContent = '';
			}
		}

		function showError(message) {
			input.classList.add('is-invalid');
			if (error) {
				error.textContent = message;
				error.hidden = false;
			}
			input.focus();
		}

		function getBounds() {
			var min = parseInt(form.getAttribute('data-pad-min'), 10) || 0;
			var max = parseInt(form.getAttribute('data-pad-max'), 10) || 999999999999;
			if (budget > 0 && budget < max) {
				max = budget;
			}
			return { min: min, max: max };
		}

		function clampVal(v) {
			var b = getBounds();
			v = Math.max(b.min, v);
			v = Math.min(b.max, v);
			return v;
		}

		function checkBudget() {
			if (!warn) {
				return;
			}
			var b = getBounds();
			var v = parseMoneyInput(input);
			warn.hidden = !(budget > 0 && (v > budget || b.min > budget));
		}

		var presets = form.querySelectorAll('[data-pad-preset]');
		for (var i = 0; i < presets.length; i++) {
			presets[i].addEventListener('click', function () {
				var b = getBounds();
				var preset = this.getAttribute('data-pad-preset');
				setMoneyInput(input, preset === 'max' ? b.max : b.min);
				clearError();
				checkBudget();
			});
		}
		input.addEventListener('input', function () {
			clearError();
			checkBudget();
		});
		checkBudget();

		form.addEventListener('submit', function (ev) {
			var b = getBounds();
			var v = parseMoneyInput(input);
			if (v < b.min || v > b.max) {
				ev.preventDefault();
				setMoneyInput(input, clampVal(v));
				showError('Bitte geben Sie ein Gebot zwischen ' + formatThousandsSpaces(String(b.min)) + ' und ' + formatThousandsSpaces(String(b.max)) + ' ein.');
				return;
			}
			if (budget > 0 && v > budget) {
				ev.preventDefault();
				checkBudget();
				showError('Ihr verfügbares Transferbudget reicht für dieses Gebot nicht aus.');
				return;
			}
			if (!window.confirm(form.getAttribute('data-pad-confirm') || 'Gebot abgeben?')) {
				ev.preventDefault();
				return;
			}

			// Die Action-Validierung akzeptiert nur Ziffern, nicht die sichtbaren Tausenderabstände.
			input.value = String(v);
		});
	}

	function initAttrCategoryPicker() {
		var select = document.getElementById('padAttrCategory');
		if (!select) {
			return;
		}
		var panels = document.querySelectorAll('[data-pad-attr-panel]');
		function showPanel(id) {
			for (var i = 0; i < panels.length; i++) {
				panels[i].classList.toggle('is-active', panels[i].id === id);
			}
		}
		select.addEventListener('change', function () {
			showPanel(select.value);
		});
		showPanel(select.value);
	}

	function initWatch() {
		var btn = document.querySelector('[data-pad-watch]');
		if (!btn) {
			return;
		}
		var key = 'pa_watchlist';
		var id = String(btn.getAttribute('data-pad-watch'));
		var list = [];
		try {
			list = JSON.parse(localStorage.getItem(key) || '[]');
		} catch (e) {}
		function renderWatchState() {
			var watched = list.indexOf(id) >= 0;
			btn.classList.toggle('is-watched', watched);
			btn.innerHTML = '<i class="' + (watched ? 'icon-star' : 'icon-star-empty') + '"></i> ' + (watched ? 'Beobachtet' : 'Beobachten');
		}
		renderWatchState();
		btn.addEventListener('click', function () {
			var idx = list.indexOf(id);
			if (idx >= 0) {
				list.splice(idx, 1);
			} else {
				list.push(id);
			}
			renderWatchState();
			try {
				localStorage.setItem(key, JSON.stringify(list));
			} catch (e2) {}
		});
	}

	function init() {
		var page = getPage();
		if (!page) {
			return;
		}
		var leaderBadge = document.querySelector('.pad-live-card__leader b:not(.is-outbid)');
		wasLeading = !!leaderBadge;

		var form = document.getElementById('padBidForm');
		if (form) {
			form.setAttribute('data-pad-confirm', form.getAttribute('data-pad-confirm') || '');
		}

		tickDetailCountdown();
		setInterval(tickDetailCountdown, 1000);

		initQuickBids();
		initAttrCategoryPicker();
		initWatch();
		if (window.initCmMoneyInputs) {
			window.initCmMoneyInputs(document.getElementById('padBidForm') || document);
		}

		var refreshBtn = document.getElementById('padHistoryRefresh');
		if (refreshBtn) {
			refreshBtn.addEventListener('click', refreshHistory);
		}

		window.setInterval(poll, POLL_MS);
		window.setTimeout(poll, 5000);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
