/******************************************************
 * Stadium diagram: main grand top, opposite bottom,
 * north left, south right, VIP center; guest zone tint
 ******************************************************/
$(function() {
	function dataAttr(el, name) {
		if (!el || !el.getAttribute) {
			return '';
		}
		var v = el.getAttribute('data-' + name);
		return v === null || v === undefined ? '' : String(v);
	}

	var stadiumGraph = {
		CONFIG: {
			W: 600,
			H: 375,
			PAD: 36,
			TOP_H: 64,
			BOT_H: 64,
			SIDE_W: 52,
			VIP_W: 100,
			VIP_H: 28,
			COLOR_MAX: '#e8e8e8',
			COLOR_PITCH: '#2e7d32',
			COLOR_PITCH_LINE: 'rgba(255,255,255,0.85)',
			COLOR_GUEST_HI: 'rgba(200, 80, 80, 0.4)',
			IMG_SEAT: 'img/seat.png',
			IMG_STANDING: 'img/standing.png',
			IMG_VIP: 'img/seat_vip.png'
		},

		drawStadium: function(elementId) {
			var canvas = document.getElementById(elementId);
			if (!canvas || !canvas.getContext) {
				return;
			}
			var ctx = canvas.getContext('2d');
			var c = this.CONFIG;
			var w = c.W, h = c.H;
			ctx.clearRect(0, 0, w, h);
			ctx.fillStyle = c.COLOR_MAX;
			ctx.fillRect(0, 0, w, h);

			var pctG = parseFloat(dataAttr(canvas, 'pct-grand')) || 0;
			var pctO = parseFloat(dataAttr(canvas, 'pct-opposite')) || 0;
			var pctN = parseFloat(dataAttr(canvas, 'pct-north')) || 0;
			var pctS = parseFloat(dataAttr(canvas, 'pct-south')) || 0;
			var pctV = parseFloat(dataAttr(canvas, 'pct-vip')) || 0;
			var guestZone = dataAttr(canvas, 'guest-zone') || 'opposite';

			var grandStands = parseInt(dataAttr(canvas, 'grand-stands'), 10) || 0;
			var grandSeats = parseInt(dataAttr(canvas, 'grand-seats'), 10) || 0;
			var grandSum = grandStands + grandSeats;
			var shareStands = grandSum > 0 ? grandStands / grandSum : 0;

			var topY = c.PAD;
			var botY = h - c.PAD - c.BOT_H;
			var innerX = c.SIDE_W + 12;
			var innerW = w	- 2 * c.SIDE_W - 24;
			var sideInnerH = botY - topY - c.TOP_H;
			var midX = w / 2;

			var loadFill = function(src, x, y, rw, rh, fillPct, done) {
				fillPct = Math.min(100, Math.max(0, fillPct));
				var rwFill = rw * fillPct / 100;
				if (rwFill < 1) {
					if (done) {
						done();
					}
					return;
				}
				var im = new Image();
				im.onload = function() {
					ctx.fillStyle = ctx.createPattern(im, 'repeat');
					ctx.fillRect(x, y, rwFill, rh);
					if (done) {
						done();
					}
				};
				im.onerror = function() {
					ctx.fillStyle = '#6b8fc7';
					ctx.fillRect(x, y, rwFill, rh);
					if (done) {
						done();
					}
				};
				im.src = src;
			};

			var pending = 6;
			var afterAll = function() {
				pending--;
				if (pending > 0) {
					return;
				}
				ctx.strokeStyle = '#444';
				ctx.lineWidth = 1.5;
				ctx.strokeRect(innerX, topY, innerW, c.TOP_H);
				ctx.strokeRect(innerX, botY, innerW, c.BOT_H);
				ctx.strokeRect(8, topY + c.TOP_H, c.SIDE_W, sideInnerH);
				ctx.strokeRect(w - 8 - c.SIDE_W, topY + c.TOP_H, c.SIDE_W, sideInnerH);

				ctx.save();
				ctx.fillStyle = c.COLOR_GUEST_HI;
				if (guestZone === 'north') {
					ctx.fillRect(8, topY + c.TOP_H, c.SIDE_W, sideInnerH);
				} else if (guestZone === 'south') {
					ctx.fillRect(w - 8 - c.SIDE_W, topY + c.TOP_H, c.SIDE_W, sideInnerH);
				} else {
					var ow = innerW * Math.min(100, Math.max(0, pctO)) / 100;
					ctx.fillRect(innerX, botY, Math.max(ow, 0), c.BOT_H);
				}
				ctx.restore();

				ctx.fillStyle = '#111';
				ctx.font = '11px Arial';
				var lg = dataAttr(canvas, 'label-grand') || '';
				var lo = dataAttr(canvas, 'label-opposite') || '';
				var ln = dataAttr(canvas, 'label-north') || '';
				var ls = dataAttr(canvas, 'label-south') || '';
				var lv = dataAttr(canvas, 'label-vip') || '';

				// Keep the original label geometry for a stable, readable diagram.
				ctx.textAlign = 'left';
				ctx.textBaseline = 'alphabetic';
				ctx.fillText(lg, innerX + 4, topY + 14);
				ctx.fillText(lo, innerX + 4, botY + 14);

				var northH = sideInnerH * Math.min(100, Math.max(0, pctN)) / 100;
				var southH = sideInnerH * Math.min(100, Math.max(0, pctS)) / 100;
				var ny = topY + c.TOP_H + (sideInnerH - northH) / 2;
				var sy = topY + c.TOP_H + (sideInnerH - southH) / 2;
				ctx.fillText(ln, 10, ny + Math.max(northH / 2, 8));
				ctx.fillText(ls, w - c.SIDE_W - 2, sy + Math.max(southH / 2, 8));

				var vipW = c.VIP_W * Math.min(100, Math.max(0, pctV)) / 100;
				var vx = midX - Math.max(vipW, 4) / 2;
				var vy = topY + c.TOP_H + sideInnerH / 2 - c.VIP_H / 2;
				ctx.fillText(lv, vx + 2, vy + c.VIP_H - 4);
			};

			var pctGClamped = Math.min(100, Math.max(0, pctG));
			var pctGrandStands = Math.min(100, Math.max(0, pctGClamped * shareStands));
			var pctGrandSeats = Math.min(100, Math.max(0, pctGClamped - pctGrandStands));
			var standsWidth = innerW * pctGrandStands / 100;

			// main grand: draw standing and seats parts separately
			loadFill(c.IMG_STANDING, innerX, topY, innerW, c.TOP_H, pctGrandStands, afterAll);
			loadFill(c.IMG_SEAT, innerX + standsWidth, topY, innerW, c.TOP_H, pctGrandSeats, afterAll);

			// Gegentribüne = Stehplätze
			loadFill(c.IMG_STANDING, innerX, botY, innerW, c.BOT_H, pctO, afterAll);

			var northH = sideInnerH * Math.min(100, Math.max(0, pctN)) / 100;
			var southH = sideInnerH * Math.min(100, Math.max(0, pctS)) / 100;
			var ny = topY + c.TOP_H + (sideInnerH - northH) / 2;
			var sy = topY + c.TOP_H + (sideInnerH - southH) / 2;
			// Nord-/Südkurve = Sitzplätze
			loadFill(c.IMG_SEAT, 8, ny, c.SIDE_W, northH, 100, afterAll);
			loadFill(c.IMG_SEAT, w - 8 - c.SIDE_W, sy, c.SIDE_W, southH, 100, afterAll);

			var vipW = c.VIP_W * Math.min(100, Math.max(0, pctV)) / 100;
			var vx = midX - Math.max(vipW, 4) / 2;
			var vy = topY + c.TOP_H + sideInnerH / 2 - c.VIP_H / 2;
			loadFill(c.IMG_VIP, vx, vy, c.VIP_W, c.VIP_H, Math.min(100, Math.max(0, pctV)), afterAll);
		}
	};

	stadiumGraph.drawStadium('stadium');

	$('#contentArea').css('min-width', 670);
	$(window).resize(function() {
		$('#contentArea').css('min-width', 670);
	});
});
