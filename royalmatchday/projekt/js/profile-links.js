(function () {
	'use strict';

	var script = document.currentScript;
	var source = script ? String(script.getAttribute('src') || '') : '';
	var contextRoot = source.replace(/\/js\/profile-links\.js(?:\?.*)?$/, '').replace(/\/+$/, '');
	var endpoint = (contextRoot || '') + '/global-search-ajax.php';
	var cache = Object.create(null);
	var inFlight = Object.create(null);
	var observerTimer = null;
	var pendingRoots = new Set();
	var excluded = 'a,button,input,select,textarea,script,style,noscript,template,[contenteditable="true"],[data-no-profile-links]';

	function key(value) {
		return String(value || '').replace(/\s+/g, ' ').trim().toLocaleUpperCase('de-DE');
	}

	function isCandidate(node) {
		if (!node || !node.parentElement) return false;
		var parent = node.parentElement;
		if (parent.closest(excluded)) return false;
		var value = String(node.nodeValue || '').replace(/\s+/g, ' ').trim();
		if (value.length < 2 || value.length > 120 || value.split(' ').length > 8) return false;
		return /[A-Za-z\u00c0-\u024f]/.test(value);
	}

	function addLink(node, item) {
		if (!node.parentNode || !isCandidate(node)) return;
		var raw = String(node.nodeValue || '');
		var label = raw.replace(/\s+/g, ' ').trim();
		if (key(label) !== key(item.query)) return;
		var leading = (raw.match(/^\s*/) || [''])[0];
		var trailing = (raw.match(/\s*$/) || [''])[0];
		var fragment = document.createDocumentFragment();
		if (leading) fragment.appendChild(document.createTextNode(leading));
		var link = document.createElement('a');
		link.className = 'ws-profile-link ws-profile-link--' + item.type;
		link.href = item.url;
		link.textContent = label;
		link.title = item.type === 'team' ? 'Vereinsprofil öffnen' : 'Spielerprofil öffnen';
		fragment.appendChild(link);
		if (trailing) fragment.appendChild(document.createTextNode(trailing));
		node.parentNode.replaceChild(fragment, node);
	}

	function postBatch(labels, nodesByKey) {
		var body = 'labels=' + encodeURIComponent(JSON.stringify(labels));
		for (var i = 0; i < labels.length; i++) inFlight[key(labels[i])] = nodesByKey[key(labels[i])];

		function finish(payload) {
			var found = Object.create(null);
			var matches = payload && Array.isArray(payload.matches) ? payload.matches : [];
			for (var i = 0; i < matches.length; i++) found[key(matches[i].query)] = matches[i];
			for (var j = 0; j < labels.length; j++) {
				var labelKey = key(labels[j]);
				cache[labelKey] = found[labelKey] || null;
				var nodes = inFlight[labelKey];
				delete inFlight[labelKey];
				if (!found[labelKey]) continue;
				for (var n = 0; n < nodes.length; n++) addLink(nodes[n], found[labelKey]);
			}
		}

		function fail() {
			for (var i = 0; i < labels.length; i++) delete inFlight[key(labels[i])];
		}

		if (typeof window.fetch === 'function') {
			window.fetch(endpoint, {
				method: 'POST', credentials: 'same-origin',
				headers: {'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8', 'Accept': 'application/json'},
				body: body
			}).then(function (response) {
				if (!response.ok) throw new Error('Profile lookup failed');
				return response.json();
			}).then(finish).catch(fail);
			return;
		}

		var xhr = new XMLHttpRequest();
		xhr.open('POST', endpoint, true);
		xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');
		xhr.onreadystatechange = function () {
			if (xhr.readyState !== 4) return;
			if (xhr.status < 200 || xhr.status >= 300) { fail(); return; }
			try { finish(JSON.parse(xhr.responseText)); } catch (e) { fail(); }
		};
		xhr.send(body);
	}

	function scan(roots) {
		var nodesByKey = Object.create(null);
		var labels = [];
		function collect(node) {
			if (!isCandidate(node)) return;
			var label = String(node.nodeValue || '').replace(/\s+/g, ' ').trim();
			var labelKey = key(label);
			if (Object.prototype.hasOwnProperty.call(cache, labelKey)) {
				if (cache[labelKey]) addLink(node, cache[labelKey]);
				return;
			}
			if (inFlight[labelKey]) {
				inFlight[labelKey].push(node);
				return;
			}
			if (!nodesByKey[labelKey]) { nodesByKey[labelKey] = []; labels.push(label); }
			nodesByKey[labelKey].push(node);
		}
		roots.forEach(function (root) {
			if (!root.isConnected) return;
			if (root.nodeType === Node.TEXT_NODE) { collect(root); return; }
			if (root.nodeType !== Node.ELEMENT_NODE || root.closest(excluded)) return;
			var walker = document.createTreeWalker(root, NodeFilter.SHOW_ELEMENT | NodeFilter.SHOW_TEXT, {
				acceptNode: function (node) {
					if (node.nodeType === Node.TEXT_NODE) return NodeFilter.FILTER_ACCEPT;
					return node.matches(excluded) ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_SKIP;
				}
			});
			var node, seen = [];
			while ((node = walker.nextNode())) seen.push(node);
			seen.forEach(collect);
		});
		for (var offset = 0; offset < labels.length; offset += 200) {
			postBatch(labels.slice(offset, offset + 200), nodesByKey);
		}
	}

	function init() {
		var content = document.getElementById('pagecontent');
		var root = content && content.closest
			? (content.closest('.ws-sidebar-layout') || content.closest('.row') || content)
			: document.body;
		if (!root) return;
		var style = document.createElement('style');
		style.textContent = 'a.ws-profile-link{color:inherit!important;text-decoration:none!important;border-bottom:1px dotted currentColor;cursor:pointer}a.ws-profile-link:hover{border-bottom-style:solid;text-decoration:none!important}';
		document.head.appendChild(style);
		scan([root]);
		if (typeof MutationObserver === 'function') {
			new MutationObserver(function (records) {
				records.forEach(function (record) {
					record.addedNodes.forEach(function (node) { pendingRoots.add(node); });
				});
				if (observerTimer !== null || pendingRoots.size === 0) return;
				observerTimer = window.setTimeout(function () {
					observerTimer = null;
					var roots = pendingRoots;
					pendingRoots = new Set();
					scan(Array.from(roots).filter(function (node) {
						for (var parent = node.parentNode; parent && parent !== root; parent = parent.parentNode) {
							if (roots.has(parent)) return false;
						}
						return true;
					}));
				}, 80);
			}).observe(root, {childList: true, subtree: true});
		}
	}

	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
	else init();
})();
