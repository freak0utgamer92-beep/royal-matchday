(function () {
	'use strict';

	var POLL_MS = 20000;
	var leadingState = {};
	var outbidSeen = {};
	var bidState = {};
	var liveBidQueue = [];
	var liveBidShowing = false;

	function pad(n) {
		return n < 10 ? '0' + n : String(n);
	}

	function formatCountdown(secs) {
		secs = Math.max(0, Math.floor(secs));
		var d = Math.floor(secs / 86400);
		var h = Math.floor(secs / 3600);
		var m = Math.floor((secs % 3600) / 60);
		var s = secs % 60;
		if (d > 0) {
			h = Math.floor((secs % 86400) / 3600);
			return pad(d) + 'T ' + pad(h) + ':' + pad(m) + ':' + pad(s);
		}
		return pad(h) + ':' + pad(m) + ':' + pad(s);
	}

	function urgencyClass(secs, scheduled) {
		if (scheduled) {
			return 'normal';
		}
		if (secs < 60) {
			return 'critical';
		}
		if (secs < 600) {
			return 'urgent';
		}
		if (secs < 3600) {
			return 'warn';
		}
		if (secs < 86400) {
			return 'gold';
		}
		return 'normal';
	}

	function formatAmount(amount, currency) {
		return String(amount).replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ' ' + currency;
	}

	function getTimeOffset() {
		var list = document.getElementById('paCardList');
		if (!list) {
			return 0;
		}
		return parseInt(list.getAttribute('data-pa-time-offset'), 10) || 0;
	}

	function getGameNow() {
		return Math.floor(Date.now() / 1000) + getTimeOffset();
	}

	function tickCountdowns() {
		var now = getGameNow();
		var nodes = document.querySelectorAll('[data-pa-countdown]');
		for (var i = 0; i < nodes.length; i++) {
			var el = nodes[i];
			var target = parseInt(el.getAttribute('data-pa-countdown'), 10) || 0;
			var scheduled = el.getAttribute('data-pa-scheduled') === '1';
			var secs = Math.max(0, target - now);
			var timeEl = el.querySelector('.pa-card__countdown-time');
			if (timeEl) {
				timeEl.textContent = formatCountdown(secs);
			}
			el.className = el.className.replace(/pa-countdown--\w+/g, '').trim();
			el.classList.add('pa-countdown--' + urgencyClass(secs, scheduled));
		}
		var nextEl = document.getElementById('paNextStartCd');
		var nextWrap = document.querySelector('[data-pa-next-start]');
		if (nextEl && nextWrap) {
			var ts = parseInt(nextWrap.getAttribute('data-pa-next-start'), 10) || 0;
			var left = Math.max(0, ts - now);
			nextEl.textContent = formatCountdown(left);
		}
	}

	function initWatchlist() {
		var key = 'pa_watchlist';
		var list = [];
		try {
			list = JSON.parse(localStorage.getItem(key) || '[]');
		} catch (e) {
			list = [];
		}
		var buttons = document.querySelectorAll('[data-pa-watch]');
		for (var i = 0; i < buttons.length; i++) {
			(function (btn) {
				var id = String(btn.getAttribute('data-pa-watch'));
				if (list.indexOf(id) >= 0) {
					btn.classList.add('is-watched');
					btn.textContent = '★';
				}
				btn.addEventListener('click', function () {
					var idx = list.indexOf(id);
					if (idx >= 0) {
						list.splice(idx, 1);
						btn.classList.remove('is-watched');
						btn.textContent = '☆';
					} else {
						list.push(id);
						btn.classList.add('is-watched');
						btn.textContent = '★';
					}
					try {
						localStorage.setItem(key, JSON.stringify(list));
					} catch (e2) {}
				});
			})(buttons[i]);
		}
	}

	function initLeadingState() {
		var cards = document.querySelectorAll('[data-auction-id]');
		for (var i = 0; i < cards.length; i++) {
			var id = cards[i].getAttribute('data-auction-id');
			leadingState[id] = cards[i].classList.contains('pa-card--leading');
			bidState[id] = parseInt(cards[i].getAttribute('data-pa-current-high'), 10) || 0;
		}
	}

	function queueLiveBid(playerName, oldAmount, newAmount, currency) {
		liveBidQueue.push({ playerName: playerName, oldAmount: oldAmount, newAmount: newAmount, currency: currency });
		showNextLiveBid();
	}

	function showNextLiveBid() {
		var toast = document.getElementById('paLiveBidToast');
		if (liveBidShowing || !toast || !liveBidQueue.length) {
			return;
		}
		liveBidShowing = true;
		var item = liveBidQueue.shift();
		var name = toast.querySelector('strong');
		var amount = toast.querySelector('em');
		if (name) {
			name.textContent = item.playerName || 'Spieler-Auktion';
		}
		if (amount) {
			amount.textContent = formatAmount(item.newAmount, item.currency);
		}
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

	function animateCardBid(card, oldAmount, newAmount, currency) {
		card.classList.remove('pa-card--new-bid');
		void card.offsetWidth;
		card.classList.add('pa-card--new-bid');
		var change = card.querySelector('.pa-card__bid-change');
		if (change) {
			change.textContent = (oldAmount > 0 ? formatAmount(oldAmount, currency) + '  →  ' : '') + formatAmount(newAmount, currency);
			change.hidden = false;
		}
		window.setTimeout(function () {
			card.classList.remove('pa-card--new-bid');
			if (change) { change.hidden = true; }
		}, 6500);
	}

	function collectAuctionIds() {
		var ids = [];
		var cards = document.querySelectorAll('[data-auction-id]');
		for (var i = 0; i < cards.length; i++) {
			var id = parseInt(cards[i].getAttribute('data-auction-id'), 10);
			if (id > 0) {
				ids.push(id);
			}
		}
		return ids;
	}

	function updateCardFromPoll(item, currency) {
		var card = document.querySelector('[data-auction-id="' + item.id + '"]');
		if (!card) {
			return;
		}
		var wasLeading = !!leadingState[item.id];
		var isLeading = !!item.user_is_leading;
		var hasBid = !!item.user_has_bid;
		var previousHigh = bidState[item.id] || 0;
		var currentHigh = parseInt(item.high_amount, 10) || 0;

		card.classList.toggle('pa-card--leading', isLeading);
		card.classList.toggle('pa-card--outbid', hasBid && !isLeading);
		var ownStatus = card.querySelector('.pa-card__own-bid span');
		if (ownStatus && hasBid) {
			ownStatus.textContent = isLeading ? 'Du führst' : 'Überboten';
		}
		var cta = card.querySelector('.pa-card__cta');
		if (cta && hasBid) {
			cta.textContent = isLeading ? 'Zur Auktion' : 'Erneut bieten';
		}

		var amtEl = card.querySelector('.pa-card__bid-amount');
		if (amtEl && item.high_amount > 0) {
			amtEl.textContent = formatAmount(item.high_amount, currency);
		}
		var countEl = card.querySelector('.pa-card__bid-count');
		if (countEl && item.bid_count !== undefined) {
			countEl.textContent = String(item.bid_count);
		}

		if (currentHigh > previousHigh) {
			animateCardBid(card, previousHigh, currentHigh, currency);
			queueLiveBid(item.player_name || card.getAttribute('data-pa-player-name'), previousHigh, currentHigh, currency);
		}
		bidState[item.id] = currentHigh;
		card.setAttribute('data-pa-current-high', String(currentHigh));

		var cd = item.countdown || {};
		var cdEl = card.querySelector('[data-pa-countdown]');
		if (cdEl && cd.target_ts) {
			cdEl.setAttribute('data-pa-countdown', String(cd.target_ts));
			cdEl.setAttribute('data-pa-scheduled', cd.scheduled ? '1' : '0');
		}

		if (wasLeading && hasBid && !isLeading && !outbidSeen[item.id]) {
			outbidSeen[item.id] = true;
			showOutbidToast();
			tryNotifyBrowser();
		}
		if (isLeading) {
			delete outbidSeen[item.id];
		}
		leadingState[item.id] = isLeading;
	}

	function showOutbidToast() {
		var toast = document.getElementById('paOutbidToast');
		var list = document.getElementById('paCardList');
		if (!toast || !list) {
			return;
		}
		var msg = list.getAttribute('data-pa-outbid-msg') || 'Du wurdest überboten';
		toast.textContent = msg;
		toast.hidden = false;
		toast.classList.add('is-visible');
		window.setTimeout(function () {
			toast.classList.remove('is-visible');
			window.setTimeout(function () {
				toast.hidden = true;
			}, 400);
		}, 6000);
	}

	function tryNotifyBrowser() {
		if (!('Notification' in window) || Notification.permission !== 'granted') {
			return;
		}
		var list = document.getElementById('paCardList');
		var msg = list ? (list.getAttribute('data-pa-outbid-msg') || 'Du wurdest überboten') : 'Du wurdest überboten';
		try {
			new Notification(msg);
		} catch (e) {}
	}

	function updateFeed(feed) {
		var ul = document.getElementById('paLiveFeed');
		if (!ul || !feed || !feed.length) {
			return;
		}
		var ctx = document.body.getAttribute('data-context-root') || '';
		ul.innerHTML = '';
		for (var i = 0; i < feed.length; i++) {
			var item = feed[i];
			var li = document.createElement('li');
			li.className = 'pa-feed-list__item';
			if (item.team_logo) {
				var img = document.createElement('img');
				img.className = 'pa-feed-list__logo';
				img.src = ctx + '/uploads/club/' + item.team_logo;
				img.alt = '';
				li.appendChild(img);
			}
			var span = document.createElement('span');
			span.className = 'pa-feed-list__text';
			span.textContent = item.text || '';
			li.appendChild(span);
			ul.appendChild(li);
		}
	}

	function updateStats(stats) {
		if (!stats) {
			return;
		}
		var keys = ['active', 'ending_today', 'my_bids', 'won'];
		for (var k = 0; k < keys.length; k++) {
			var el = document.querySelector('[data-pa-stat="' + keys[k] + '"]');
			if (el && stats[keys[k]] !== undefined) {
				el.textContent = String(stats[keys[k]]);
			}
		}
		var nextWrap = document.querySelector('[data-pa-next-start]');
		if (nextWrap && stats.next_start_ts) {
			nextWrap.setAttribute('data-pa-next-start', String(stats.next_start_ts));
		}
	}

	function poll() {
		var list = document.getElementById('paCardList');
		if (!list) {
			return;
		}
		var url = list.getAttribute('data-pa-poll-url');
		if (!url) {
			return;
		}
		var ids = collectAuctionIds();
		var qs = ids.length ? '&auction_ids=' + encodeURIComponent(ids.join(',')) : '';
		var xhr = new XMLHttpRequest();
		xhr.open('GET', url + qs, true);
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
			if (!data || !data.ok) {
				return;
			}
			if (data.time_offset !== undefined) {
				list.setAttribute('data-pa-time-offset', String(parseInt(data.time_offset, 10) || 0));
			}
			var currency = list.getAttribute('data-pa-currency') || '€';
			if (data.auctions) {
				for (var i = 0; i < data.auctions.length; i++) {
					updateCardFromPoll(data.auctions[i], currency);
				}
			}
			updateFeed(data.feed);
			updateStats(data.stats);
			tickCountdowns();
		};
		xhr.send();
	}

	function openBidHistory(auctionId) {
		var list = document.getElementById('paCardList');
		var modal = document.getElementById('paBidHistoryModal');
		var body = document.getElementById('paBidHistoryBody');
		if (!list || !modal || !body) {
			return;
		}
		var url = list.getAttribute('data-pa-history-url');
		if (!url) {
			return;
		}
		modal.hidden = false;
		modal.setAttribute('aria-hidden', 'false');
		body.innerHTML = '<p class="muted">…</p>';

		var xhr = new XMLHttpRequest();
		xhr.open('GET', url + '&auction_id=' + encodeURIComponent(String(auctionId)), true);
		xhr.onreadystatechange = function () {
			if (xhr.readyState !== 4) {
				return;
			}
			var data;
			try {
				data = JSON.parse(xhr.responseText);
			} catch (e) {
				body.innerHTML = '<p class="text-error">Error</p>';
				return;
			}
			if (!data || !data.ok) {
				body.innerHTML = '<p class="muted">' + (data && data.error ? data.error : '') + '</p>';
				return;
			}
			var title = document.getElementById('paBidHistoryTitle');
			if (title && data.player_name) {
				title.textContent = data.player_name;
			}
			if (!data.bids || !data.bids.length) {
				body.innerHTML = '<p class="muted">' + (data.empty_label || '') + '</p>';
				return;
			}
			var ctx = document.body.getAttribute('data-context-root') || '';
			var html = '<ul class="pa-bid-history">';
			for (var i = 0; i < data.bids.length; i++) {
				var b = data.bids[i];
				html += '<li class="pa-bid-history__row' + (b.is_you ? ' pa-bid-history__row--you' : '') + '">';
				if (b.team_logo) {
					html += '<img class="pa-bid-history__logo" src="' + ctx + '/uploads/club/' + b.team_logo + '" alt="" />';
				}
				html += '<span class="pa-bid-history__team">' + (b.team_name || '') + '</span>';
				html += '<span class="pa-bid-history__amt">' + (b.amount_label || '') + '</span>';
				html += '<span class="pa-bid-history__date">' + (b.date_label || '') + '</span>';
				if (b.is_leading) {
					html += '<span class="pa-badge pa-badge--ok">★</span>';
				}
				html += '</li>';
			}
			html += '</ul>';
			body.innerHTML = html;
		};
		xhr.send();
	}

	function closeModal() {
		var modal = document.getElementById('paBidHistoryModal');
		if (modal) {
			modal.hidden = true;
			modal.setAttribute('aria-hidden', 'true');
		}
	}

	function initBidHistory() {
		document.addEventListener('click', function (ev) {
			var t = ev.target;
			if (t && t.getAttribute && t.getAttribute('data-pa-bid-history')) {
				ev.preventDefault();
				openBidHistory(parseInt(t.getAttribute('data-pa-bid-history'), 10));
				return;
			}
			if (t && t.closest && t.closest('[data-pa-modal-close]')) {
				closeModal();
			}
		});
	}

	function initPoll() {
		if ('Notification' in window && Notification.permission === 'default') {
			try {
				Notification.requestPermission();
			} catch (e) {}
		}
		window.setInterval(poll, POLL_MS);
		window.setTimeout(poll, 4000);
	}

	tickCountdowns();
	setInterval(tickCountdowns, 1000);
	initWatchlist();
	initLeadingState();
	initBidHistory();
	initPoll();
})();
