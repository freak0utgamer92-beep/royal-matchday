/******************************************************

  This file is part of OpenWebSoccer-Sim.

  OpenWebSoccer-Sim is free software: you can redistribute it 
  and/or modify it under the terms of the 
  GNU Lesser General Public License 
  as published by the Free Software Foundation, either version 3 of
  the License, or any later version.

  OpenWebSoccer-Sim is distributed in the hope that it will be
  useful, but WITHOUT ANY WARRANTY; without even the implied
  warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. 
  See the GNU Lesser General Public License for more details.

  You should have received a copy of the GNU Lesser General Public 
  License along with OpenWebSoccer-Sim.  
  If not, see <http://www.gnu.org/licenses/>.

******************************************************/
$(function() {
	
	var WSCONFIG = {
			AJAX_URL: "ajax.php"
	};
	
	/**
	 * percent value setting sliders
	 */
	$(".slider").each(function(i, component) {
		$(component).slider().on('slideStop', function(ev){
			$("input.slider").attr('value', ev.value);
		});
	});
	
	/**
	 * Initializations of general components.
	 */
	var initComponents = function() {
		$(".wstooltip").tooltip();
		$(".wspopover").popover();
		initAutoComplete();
	};
	
	/**
	 * autocomplete AJAX support
	 */
	var initAutoComplete = function() {
		$(".autocomplete").typeahead({
			minLength: 2,
			
			source: function(query, process) {
		        return $.ajax({
		            url: WSCONFIG.AJAX_URL,
		            type: 'get',
		            data: {contentonly: 1, block: $(this)[0].$element.data("ajaxblock"), query: query},
		            dataType: 'json',
		            success: function(json) {
		                return typeof json.options == 'undefined' ? false : process(json.options);
		            }
		        });
		    }
		});
	};
	
	/**
	 * AJAXified forms
	 */
	$(document).on("click", ".ajaxSubmit", function(e) {
		e.preventDefault();
		
		var form = $(this).closest("form");
		form.submit(function() {
			  return false;
		});
		
		ajaxHandler(form.serialize(), $(this).data("ajaxtarget"), $(this).data("ajaxblock"), $(this).data("messagetarget"), form, $(this).data("ignoreemptymessages"));
	});
	
	/**
	 * AJAXified links
	 */
	$(document).on("click", ".ajaxLink", function(e) {
		e.preventDefault();
		
		var targetId = $(this).data("ajaxtarget");
		if (targetId === "offerFormBlock") {
			try {
				var $offerModalOpen = $("#offerModal");
				if ($offerModalOpen.length && typeof $offerModalOpen.modal === "function") {
					$offerModalOpen.modal("show");
				}
			} catch (errOfferModal) {}
		}
		if (!$(this).data("ajaxloaded") || $(this).data("ajaxdisabledcache")) {
			ajaxHandler($(this).data("ajaxquerystr"), targetId, $(this).data("ajaxblock"), $(this).data("messagetarget"), 
					$("#" + targetId).closest("div"), $(this).data("ignoreemptymessages"));
			
			// cache only if area is not updated by any other link (never cache compose preload: query differs each time)
			if (targetId !== "sendmsgbody" && $("a[data-ajaxtarget='" + targetId + "']").length < 2) {
				$(this).data("ajaxloaded", "1");
			}
			
		}
	});
	
	var ajaxHandler = function(queryString, targetId, blockId, messagesTargetId, blockedElement, ignoreemptymessages, suppressBlocking) {
		if (!blockId) {
			blockId = "";
		}
		if (!queryString) {
			queryString = "";
		}
		// allow pausing auto-refresh for specific blocks (e.g. while typing)
		if (targetId && $("#" + targetId).data("refreshpaused")) {
			return;
		}
		// Hard guard: never refresh home shoutbox block while "show all" modal is open.
		// Otherwise the whole block gets replaced and the modal disappears.
		if (targetId === "homeShoutboxBlock") {
			if ($("#homeShoutboxAllModal.in").length || $("#homeShoutboxAllModal:visible").length) {
				return;
			}
		}
		var requestUrl = WSCONFIG.AJAX_URL + "?block=" + blockId + (queryString.length ? "&" + queryString : "");
		var preserveDraft = function($target) {
			var out = { items: [], active: null };
			try {
				var activeEl = document.activeElement;
				if (activeEl && $target && $target.length && $.contains($target[0], activeEl)) {
					out.active = {
						name: activeEl.getAttribute ? (activeEl.getAttribute('name') || '') : '',
						id: activeEl.id || '',
						start: (typeof activeEl.selectionStart === 'number') ? activeEl.selectionStart : null,
						end: (typeof activeEl.selectionEnd === 'number') ? activeEl.selectionEnd : null
					};
				}
			} catch (e) {}
			var $preserve = $target.find('[data-preserveonrefresh="true"]');
			// Fallback for cached templates: preserve msgtext inputs even without marker.
			if (!$preserve.length && (targetId === "homeShoutboxBlock" || targetId === "shoutbox_block")) {
				$preserve = $target.find('input[name="msgtext"], textarea[name="msgtext"]');
			}
			$preserve.each(function(idx, el) {
				var $el = $(el);
				var key = ($el.attr('name') || '') + '|' + ($el.attr('id') || '') + '|' + idx;
				out.items.push({
					key: key,
					name: $el.attr('name') || '',
					id: $el.attr('id') || '',
					index: idx,
					value: $el.val()
				});
			});
			return out;
		};
		var restoreDraft = function($target, snap) {
			if (!snap || !snap.items || !$target || !$target.length) return;
			for (var i = 0; i < snap.items.length; i++) {
				var it = snap.items[i];
				var $cand = null;
				if (it.id) {
					$cand = $target.find('#' + it.id);
				}
				if ((!$cand || !$cand.length) && it.name) {
					$cand = $target.find('[name="' + it.name.replace(/"/g, '\\"') + '"]');
					if ($cand.length > 1) {
						$cand = $cand.eq(it.index);
					}
				}
				if ($cand && $cand.length) {
					$cand.val(it.value);
				}
			}
			if (snap.active) {
				var $active = null;
				if (snap.active.id) $active = $target.find('#' + snap.active.id);
				if ((!$active || !$active.length) && snap.active.name) $active = $target.find('[name="' + snap.active.name.replace(/"/g, '\\"') + '"]');
				if ($active && $active.length) {
					try {
						$active.focus();
						var el = $active.get(0);
						if (el && typeof el.setSelectionRange === 'function' && snap.active.start !== null && snap.active.end !== null) {
							el.setSelectionRange(snap.active.start, snap.active.end);
						}
					} catch (e) {}
				}
			}
		};
		var ajaxLoader = $("#ajaxLoaderPage");
		$.ajax({
				url: requestUrl,
				dataType: "json",
				beforeSend: function() {
					if (!suppressBlocking) {
						ajaxLoader.show();
					}
					if (!suppressBlocking && blockedElement && blockedElement.length && typeof blockedElement.block === "function") {
						blockedElement.block({ message: null });
					}
				}
			})
			.done(function(data) {
				var target = $("#" + targetId);
				var content = (data && typeof data.content !== "undefined") ? String(data.content) : "";
				var keepOnEmpty = target.data("keeponemptycontent");
				if (content.trim().length || !keepOnEmpty) {
					// Preserve draft input text for blocks that auto-refresh (e.g. shoutbox).
					var skipPreserve = (queryString.indexOf('action=send-shoutbox-msg') >= 0) || (queryString.indexOf('action=home-shoutbox-post') >= 0);
					var snap = (!skipPreserve) ? preserveDraft(target) : null;
					if (targetId === "homeShoutboxBlock") {
						var list = target.find(".home-shoutbox-list").first();
						var atBottom = true;
						if (list.length) {
							var el = list.get(0);
							atBottom = (el.scrollTop + el.clientHeight) >= (el.scrollHeight - 8);
						}
						target.data("wasatbottom", atBottom);
						target.data("forcescrollbottom", skipPreserve);
					}
					target.html(content);
					if (snap) {
						restoreDraft(target, snap);
					}
				}
				target.trigger("ws:blockRendered");
				// Match page etc.: Bootstrap tabs reset to first pane after AJAX; restore from URL hash.
				if (targetId === "pagecontent") {
					try {
						var h = window.location.hash;
						if (h && h.length > 1) {
							var $tabLink = target.find('a[data-toggle="tab"][href="' + h + '"]');
							if ($tabLink.length && typeof $tabLink.tab === "function") {
								$tabLink.tab("show");
							}
						}
					} catch (e) {}
				}

				// Reply / compose: ajaxLink uses preventDefault(), so Bootstrap never opens the modal — show it after preload.
				if (targetId === "sendmsgbody") {
					try {
						var $composeModal = $("#composeMessage");
						if ($composeModal.length && typeof $composeModal.modal === "function") {
							$composeModal.modal("show");
						}
					} catch (e) {}
				}
				// Direkttransfer / Jugend-Kaufangebot: Modal nach AJAX-Formular laden öffnen.
				if (targetId === "offerFormBlock") {
					try {
						var $offerModal = $("#offerModal");
						if ($offerModal.length && typeof $offerModal.modal === "function") {
							$offerModal.modal("show");
						}
					} catch (e) {}
				}
				
				var serverMsgs = (data && typeof data.messages !== "undefined" && data.messages !== null) ? String(data.messages) : "";
				if (serverMsgs.trim().length) {
					var msgTargetId = (messagesTargetId) ? messagesTargetId : "messages";
					$("#" + msgTargetId).html(serverMsgs);
				}
				
			})
			.fail(function(jqXHR, textStatus) {
				var target = $("#" + targetId);
				if (target.length) {
					var status = (jqXHR && jqXHR.status) ? jqXHR.status : 0;
					var info = "AJAX block load failed";
					if (blockId) {
						info += " (" + blockId + ")";
					}
					info += " - " + textStatus;
					if (status) {
						info += " [HTTP " + status + "]";
					}
					var details = "";
					if (jqXHR && jqXHR.responseText) {
						// Limit output to keep UI readable (some hosts dump full HTML error pages)
						var rt = String(jqXHR.responseText);
						details = rt.substring(0, 2000);
					}
					target.html(
						'<div class="alert alert-error"><strong>' + info + '</strong>' +
						(details ? ('<div style="margin-top:6px;white-space:pre-wrap;opacity:.9;font-size:12px;">' +
							$('<div/>').text(details).html() +
						'</div>') : '') +
						'</div>'
					);
				}
			})
			.always(function() { 
				if (!suppressBlocking && blockedElement && blockedElement.length && typeof blockedElement.unblock === "function") {
					blockedElement.unblock();
				}
				if (!suppressBlocking) {
					ajaxLoader.hide();
				}
			});
	};

	/**
	 * Öffentlicher Einstieg für AJAX-Blöcke (z. B. Spielplan Liga-Spieltag-Dropdown ohne versteckten Link).
	 */
	window.__wsAjaxBlock = function(queryString, targetId, blockId) {
		if (!blockId) {
			blockId = "";
		}
		if (!queryString) {
			queryString = "";
		}
		var blocked = $("#" + targetId).closest("div");
		return ajaxHandler(queryString, targetId, blockId, null, blocked, undefined);
	};

	$(document).on("change", "#schedMdJump", function() {
		if (!$("#scheduleHubRoot").length || typeof window.__wsAjaxBlock !== "function") {
			return;
		}
		var sf = $(this).attr("data-sched-filter") || "all";
		var smd = parseInt($(this).val(), 10) || 0;
		var qs = "page=myschedule";
		if (sf && sf !== "all") {
			qs += "&sf=" + encodeURIComponent(sf);
		}
		if (smd > 0) {
			qs += "&smd=" + String(smd);
		}
		window.__wsAjaxBlock(qs, "scheduleHubRoot", "myschedule-hub");
	});

	$(document).on("click", ".js-transferoffer-accept-rc", function(e) {
		e.preventDefault();
		var offerId = $(this).data("offer-id");
		var $cb = $("#ackRc" + offerId);
		if ($cb.length && !$cb.is(":checked")) {
			var msg = ($(this).attr("data-msg-missing")) ? String($(this).attr("data-msg-missing")) : "";
			if (msg.length) {
				alert(msg);
			}
			return;
		}
		var qs = "page=transfer-negotiation&offer_id=" + encodeURIComponent(String(offerId));
		try {
			$("#acceptRcModal" + offerId).modal("hide");
		} catch (err) {
		}
		if (typeof window.__wsAjaxBlock === "function") {
			window.__wsAjaxBlock(qs, "pagecontent", "");
		}
	});
	
	// Deep-Link #players / #statistic: Tab anzeigen (ohne nur ajaxLink — Tabs können servergerendert sein)
	$(document).ready(function() {
		var hash = location.hash.replace('#', '');
		if (hash.length > 0) {
			var $tab = $('a[data-toggle="tab"][href="#' + hash + '"]');
			if ($tab.length && $.fn.tab) {
				$tab.tab('show');
			} else {
				$("a.ajaxLink[href$='#" + hash + "']").click();
			}
		}
	});
	
	// enable browser history for tab panes
	$('a[data-toggle="tab"]').on('shown', function (e) {
		  window.location.hash = e.target.hash;
	});
	
	// enable client side "active" marker of nav items
	$(document).on('click', '.clientsideNavItem', function (e) {
		$(this).parent().find("> .active").removeClass("active");
        $(this).addClass("active");
	});
	
	/**
	 * Init Countdown
	 */
	$(".countdown").each(function(i, component) {
		$(component).countdown($(component).data("date"), function(event) {
			var $this = $(this);
			switch (event.type) {
				case "seconds":
				case "minutes":
				case "hours":
				case "days":
				case "daysLeft":
					$this.find('#' + event.type).html(event.value);
					break;
				case "finished":
					$this.hide();
					break;
			}
		});
	});
	
	/**
	 * init notifications popup
	 */
	$("#notificationsLink").popover({ 
	    html: true, 
	    placement: "bottom",
	    trigger: "click",
	    content: function() {
	    	var contentHtml = $("#notificationspopupwrapper").html();
	    	$("#notificationspopupwrapper").remove();
	    	return contentHtml;
	    }
	});
	
	var triggerAjaxLinksOnLoad = function() {
		$(".triggerClickOnLoad:not(.clicked)").trigger("click");
		$(".triggerClickOnLoad").addClass("clicked");
	};

	// Bootstrap modal backdrop can get orphaned after async block swaps.
	// If no modal is visible, enforce cleanup so page is not permanently grayed out.
	var cleanupStaleModalBackdrop = function() {
		var hasOpenModal = $(".modal.in:visible").length > 0;
		if (!hasOpenModal) {
			$(".modal-backdrop").remove();
			$("body").removeClass("modal-open").css("padding-right", "");
		}
	};
	
	var triggerAjaxLoadOfBlocks = function() {
		$(".ajaxLoadedBlock").each(function() {
			var queryStr = $(this).data("ajaxquerystr");
			var elementId = $(this).attr("id");
			var blockId = $(this).data("ajaxblock");
			var messagesTarget = $(this).data("messagetarget");
			var elementToBlock = $(this);
			var ignoreEmptyMessages = $(this).data("ignoreemptymessages");
			var refreshPeriod = $(this).data("refreshperiod");

			ajaxHandler(queryStr, elementId, blockId, messagesTarget,
					elementToBlock, ignoreEmptyMessages, false);

			if (refreshPeriod) {
				setInterval(function () {
					ajaxHandler(queryStr, elementId, blockId, messagesTarget,
							elementToBlock, ignoreEmptyMessages, true);
				}, refreshPeriod * 1000);
			}

		});

	};
	
	// init components which can be re-rendered on AJX calls
	$(document).ready(function() {
		initComponents();
		triggerAjaxLinksOnLoad();
		triggerAjaxLoadOfBlocks();
		cleanupStaleModalBackdrop();
		// Start match auto-refresh countdown immediately on first page load.
		blockMatchRefreshButton();
		
	});
	$(document).ajaxComplete(function() {
		initComponents();
		blockMatchRefreshButton();
		triggerAjaxLinksOnLoad();
		cleanupStaleModalBackdrop();
	});

	// Run cleanup after explicit modal close interactions.
	$(document).on("click", "[data-dismiss='modal'], .modal .close", function() {
		setTimeout(cleanupStaleModalBackdrop, 50);
	});

	// Safety net in case host/caching serves stale partial scripts.
	setInterval(cleanupStaleModalBackdrop, 2000);
	
	/**
	 * Block AJAX refresh button at match reports
	 */
	var refreshCountdownStarted = false;
	var blockMatchRefreshButton = function() {
		$("#matchReportRefresh").each(function() {
			var timeToBlock = $(this).data("blockseconds");

			if (!refreshCountdownStarted) {
				$(this).each(function() {
					$(this).attr('disabled', 'disabled');
					var disabledElem = $(this);
					var countdownElement = disabledElem.children(".timerCount");
					var interval = setInterval(function() {
						refreshCountdownStarted = true;
						countdownElement.text( '(' + --timeToBlock + ')' );
						if (timeToBlock === 0) {
							disabledElem.removeAttr('disabled');
							countdownElement.text('');
							refreshCountdownStarted = false;
							clearInterval(interval);

							// automatic refresh
							$("#matchReportRefresh").trigger("click");
						}
					}, 1000);
				});
			}

		});
	};
	
});
