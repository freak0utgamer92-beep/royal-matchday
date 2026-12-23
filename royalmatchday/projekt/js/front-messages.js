(function () {
	'use strict';

	function enhanceMessages() {
		var container = document.getElementById('messages');
		if (!container) {
			return;
		}

		var alerts = container.querySelectorAll('.alert');
		container.classList.toggle('ws-front-messages--visible', alerts.length > 0);
		container.setAttribute('aria-live', 'polite');

		for (var i = 0; i < alerts.length; i++) {
			var alert = alerts[i];
			if (alert.querySelector('.ws-front-message__close')) {
				continue;
			}
			var close = document.createElement('button');
			close.type = 'button';
			close.className = 'ws-front-message__close';
			close.setAttribute('aria-label', 'Meldung schliessen');
			close.setAttribute('title', 'Meldung schliessen');
			close.textContent = '\u00d7';
			close.addEventListener('click', function () {
				var item = this.parentNode;
				if (item && item.parentNode) {
					item.parentNode.removeChild(item);
				}
				enhanceMessages();
			});
			alert.appendChild(close);
		}
	}

	function init() {
		enhanceMessages();
		var container = document.getElementById('messages');
		if (container && window.MutationObserver) {
			new MutationObserver(enhanceMessages).observe(container, { childList: true, subtree: true });
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
