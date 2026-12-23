/**
 * Adds a light backing only to club logos that are mostly very dark (e.g. black crests on dark UI).
 * Colorful / bright badges stay unchanged. Re-runs after AJAX block refresh.
 */
(function ($) {
	function sampleIsMostlyDark(img, callback) {
		if (!img || !img.naturalWidth) {
			callback(false);
			return;
		}
		function go() {
			try {
				var nw = img.naturalWidth;
				var nh = img.naturalHeight;
				var w = Math.min(48, nw);
				var h = Math.min(48, nh);
				var canvas = document.createElement("canvas");
				canvas.width = w;
				canvas.height = h;
				var ctx = canvas.getContext("2d");
				ctx.drawImage(img, 0, 0, w, h);
				var data = ctx.getImageData(0, 0, w, h).data;
				var opaque = 0;
				var dark = 0;
				var sumL = 0;
				var i;
				for (i = 0; i < data.length; i += 4) {
					var a = data[i + 3];
					if (a < 18) {
						continue;
					}
					opaque++;
					var r = data[i];
					var g = data[i + 1];
					var b = data[i + 2];
					var L = r * 0.299 + g * 0.587 + b * 0.114;
					sumL += L;
					if (L < 40) {
						dark++;
					}
				}
				if (opaque < 30) {
					callback(false);
					return;
				}
				var darkRatio = dark / opaque;
				var meanL = sumL / opaque;
				// Strongly dark badges only; colorful crests stay without backing.
				var needs = darkRatio >= 0.58 && meanL < 58;
				callback(needs);
			} catch (e) {
				callback(false);
			}
		}
		if (img.complete) {
			go();
		} else {
			img.addEventListener("load", go, { once: true });
			img.addEventListener(
				"error",
				function () {
					callback(false);
				},
				{ once: true }
			);
		}
	}

	function run(root) {
		var scope = root && root.querySelectorAll ? root : document;
		var imgs = scope.querySelectorAll("img.ws-clublogo-darkcheck");
		Array.prototype.forEach.call(imgs, function (img) {
			if (img.getAttribute("data-ws-darkcheck") === "1") {
				return;
			}
			img.setAttribute("data-ws-darkcheck", "1");
			sampleIsMostlyDark(img, function (needs) {
				if (needs) {
					img.classList.add("ws-clublogo-needs-litebg");
				}
			});
		});
	}

	$(function () {
		run(document);
	});
	$(document).on("ws:blockRendered", function (ev) {
		var t = ev.target;
		run(t && t.nodeType ? t : document);
	});
})(jQuery);
