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
 if (window.ftgFormationInitialized) return;
 window.ftgFormationInitialized = true;
 var ftgShell = document.getElementById('ftgLineup');
 var ftgBatch = false;
 var ftgPending = null;
 var ftgUiReady = false;
	var setPieceSelectIds = ["corner_left_player", "corner_right_player", "freekick_left_player", "freekick_right_player", "penalty_player"];
	var addPlayerToSetPieceSelections = function(playerId, playerEl) {
		var playerName = (playerEl.data("pname") || "").toString();
		var scoreFor = function(selectId) {
			if (selectId === "corner_left_player" || selectId === "corner_right_player") {
				return cmNum(playerEl.data("standard-corner"), 0);
			}
			if (selectId === "penalty_player") {
				return cmNum(playerEl.data("standard-penalty"), 0);
			}
			return cmNum(playerEl.data("standard-freekick"), 0);
		};
		for (var si = 0; si < setPieceSelectIds.length; si++) {
			var sid = setPieceSelectIds[si];
			var sel = $("#" + sid);
			if (sel.length && sel.find("option[value=\"" + playerId + "\"]").length === 0) {
				sel.append($("<option/>", {
					value: playerId,
					text: playerName + " (" + scoreFor(sid) + ")"
				}));
			}
		}
	};
	var removePlayerFromSetPieceSelections = function(playerId) {
		for (var si = 0; si < setPieceSelectIds.length; si++) {
			var sid = setPieceSelectIds[si];
			var sel = $("#" + sid);
			if (!sel.length) continue;
			if (String(sel.val()) === String(playerId)) {
				sel.val("");
			}
			sel.find("option[value=\"" + playerId + "\"]").remove();
		}
	};

	var CSS_CONFIG = {
		PITCH_POSITION: "position",
		PITCH_POSITION_LABEL: "positionLabel",
		PITCH_FREE_POSITION: "freePosition",
		PITCH_PLAYER_NAME: "positionPlayer",
		PITCH_PLAYER_REMOVE_LINK: "positionPlayerRemove",
		PITCH_PLAYER_STRENGTHBAR: "playerinfoStrength",
		PITCH_POS_STATE_PRIMARY: "positionStatePrimary",
		PITCH_POS_STATE_SECONDARY: "positionStateSecondary",
		PITCH_POS_STATE_WRONG: "positionStateWrong",
		ACTIONLINK_REMOVE: "playerRemoveLink",
		ACTIONLINK_ADD_TO_PITCH: "playerAddToPitchLink",
		ACTIONLINK_ADD_TO_PITCH_ITEM: "playerAddToPitchLinkItem",
		ACTIONLINK_ADD_TO_BENCH: "playerAddToBenchLink",
		PLAYER_ON_PITCH: "playerIsOnPitch",
		PLAYER_INFO: "playerinfo",
		PLAYER_DRAGGABLE: "playerDraggable",
		PLAYER_ON_BENCH: "playerIsOnBench",
		BENCH_POSITION: "benchposition",
		BENCH_PLAYER_REMOVE_LINK: "benchPlayerRemove",
		BENCH_PLAYER_SUB_LINK: "benchPlayerSubAdd",
		BENCH_ACTIVE_SUBSTITUTION: "benchActiveSubstitution"
	};

	// ---------- Champions Manager: Modern formation helpers ----------
	var CM = {
		selectedOutPlayerId: 0,
		tab: 'squad'
	};

	var cmNum = function(v, fallback) {
		var n = parseInt(v, 10);
		if (isNaN(n)) return (typeof fallback === 'undefined' ? 0 : fallback);
		return n;
	};
    var cmStrengthNumber = function(value, fallback) {
        var number = parseFloat(value);
        return Number.isFinite(number) ? number : (fallback || 0);
    };
    var cmStrengthFormatter = new Intl.NumberFormat('de-DE',{minimumFractionDigits:1,maximumFractionDigits:1});
    var cmStrengthLabel = function(value) {
        return value > 0 ? cmStrengthFormatter.format(value) : '–';
    };
	var cmClassForAttr = function(v) {
		v = cmNum(v, 0);
		if (v >= 80) return "is-excellent";
		if (v >= 60) return "is-good";
		return "is-low";
	};
	var cmDisplayName = function(pEl) {
		var raw = (pEl.data("pname") || "").toString().trim();
		if (!raw.length) return raw;
		// Single-token artist names should stay untouched.
		if (raw.indexOf(" ") === -1) return raw;
		var parts = raw.split(/\s+/).filter(function(x){ return x && x.length; });
		if ((!ftgShell && raw.length <= 16) || parts.length < 2) {
			return raw;
		}
		return parts[0].slice(0, 1).toUpperCase() + ". " + parts[parts.length - 1];
	};
	var cmFullName = function(pEl) {
		return (pEl.data("pname") || "").toString().trim();
	};
	var cmLaRaPresetMap = { f4213: 1, f4213_2: 1, f303112: 1, f313012: 1, f312112: 1 };
	var cmIsLaRaPreset = function() {
		var preset = ($(".js-formation-preset").val() || "").toString();
		return !!cmLaRaPresetMap[preset];
	};
	var cmFormatSlot = function(slot) {
		var s = (slot || "").toString();
		if (!s.length) return "-";
		s = s.replace(".leftPos", " L")
			.replace(".rightPos", " R")
			.replace(".leftWing", " L")
			.replace(".rightWing", " R")
			.replace(".centre", " M")
			.replace(".center", " M")
			.replace(".middle", " M")
			.replace(".leftOuterPos", " LA")
			.replace(".rightOuterPos", " RA")
			.replace(".innerPos", " Z");
	if (cmIsLaRaPreset()) {
		s = s.replace(/^LS\b/, "LA").replace(/^RS\b/, "RA");
	}
		return s;
	};
	var cmFormatNp = function(pEl) {
		var sec = (pEl.data("secondposition") || "").toString();
		var third = (pEl.data("thirdposition") || "").toString();
		if (!sec.length) sec = (pEl.find(".secondposition").text() || "").toString();
		if (!third.length) third = (pEl.find(".thirdposition").text() || "").toString();
	if (cmIsLaRaPreset()) {
		sec = sec.replace(/^LS\b/, "LA").replace(/^RS\b/, "RA");
		third = third.replace(/^LS\b/, "LA").replace(/^RS\b/, "RA");
	}
		sec = cmFormatSlot(sec);
		third = cmFormatSlot(third);
		var arr = [];
		if (sec && sec !== "-") arr.push(sec);
		if (third && third !== "-") arr.push(third);
		return arr.length ? arr.join("/") : "–";
	};
var cmPosOrder = function(pos) {
	var p = (pos || "").toString();
	var base = p.split(".")[0];
	// formatted slots can look like "IV L" / "ZM R" -> normalize to first token
	base = base.split(" ")[0];
	var map = {
		"T": 10, "LV": 20, "IV": 30, "RV": 40,
		"DM": 50, "LM": 60, "ZM": 70, "RM": 80,
		"OM": 90, "LS": 100, "MS": 110, "RS": 120,
		"Bank": 900
	};
	return map[base] || map[p] || 999;
};
var cmGroupForPos = function(pos) {
	var p = (pos || "").toString();
	var base = p.split(".")[0].split(" ")[0];
	if (base === "T") return "goalkeeper";
	if (base === "LV" || base === "IV" || base === "RV") return "defense";
	if (base === "DM" || base === "LM" || base === "ZM" || base === "RM" || base === "OM") return "midfield";
	if (base === "LS" || base === "MS" || base === "RS") return "striker";
	return "other";
};
var cmGetProfileUrl = function(pEl) {
	var href = pEl.find("a[href*=\"page=player\"],a[href*=\"/player\"],a[href*=\"player&id=\"],a[href*=\"page=youthplayer\"],a[href*=\"youthplayer&id=\"]").first().attr("href");
	return href || "";
};
var cmApplyPositionFilter = function() {
	var filter = ($("#cmPositionFilter").val() || "all").toString();
	var search = ($("#cmSquadSearch").val() || "").toString().toLowerCase();
	$("#cmSquadTableBody tr.cm-row-main").each(function() {
		var g = ($(this).attr("data-group") || "").toString();
		var pid = ($(this).attr("data-playerid") || "").toString();
		var section = ($(this).attr("data-section") || "").toString();
		var name = $(this).find(".cm-name").text().toLowerCase();
		var pos = $(this).find(".cm-pos").text().toLowerCase();
		var np = $(this).find(".cm-np").text().toLowerCase();
		var hideByFilter = false;
		if (filter === "starter") {
			hideByFilter = section !== "starter";
		} else if (filter === "bench") {
			// Empty bench slots belong to the bench filter as well: they can be clicked to fill them.
			hideByFilter = section !== "bench" && section !== "bench_empty";
		} else if (filter !== "all") {
			hideByFilter = g !== filter;
		}
		var hideBySearch = search.length > 0 && (name + " " + pos + " " + np).indexOf(search) === -1;
		var hidden = hideByFilter || hideBySearch;
		$(this).toggleClass("cm-filter-hidden", hidden);
		if (pid && pid !== "0") {
			$("#cmSquadTableBody tr.cm-row-attrs[data-playerid=\"" + pid + "\"]").toggleClass("cm-filter-hidden", hidden);
		}
	});
};
var cmRefreshTopStats = function() {
	var starterCount = 0;
	var strengthSum = 0;
	var formSum = 0;
	var fitPoints = 0;
	var wrongPosCount = 0;
	var offSum = 0, defSum = 0, pasSum = 0, temSum = 0;
	$("." + CSS_CONFIG.PITCH_POSITION).each(function() {
		var pid = cmNum($(this).data("playerid"), 0);
		if (pid > 0) {
			starterCount++;
			var p = cmGetPlayer(pid);
			if (p) {
				strengthSum += cmEffectiveStrengthForSlot(p, $(this));
				var parsedForm = cmParseFormRating(p.data("formrating"));
				var fr = 50;
				if (parsedForm) {
					if (parsedForm.scale === "curve") {
						fr = Math.round((parsedForm.value + 1) * 50);
					} else {
						fr = parsedForm.value;
					}
				}
				formSum += fr;
				offSum += cmNum(p.data("off"), 0);
				defSum += cmNum(p.data("def"), 0);
				pasSum += cmNum(p.data("pas"), 0);
				temSum += cmNum(p.data("tem"), 0);
			}
			if ($(this).hasClass(CSS_CONFIG.PITCH_POS_STATE_PRIMARY)) {
				fitPoints += 2;
			} else if ($(this).hasClass(CSS_CONFIG.PITCH_POS_STATE_SECONDARY)) {
				fitPoints += 1;
			} else if ($(this).hasClass(CSS_CONFIG.PITCH_POS_STATE_WRONG)) {
				// Explicit chemistry malus for clearly wrong roles.
				fitPoints -= 1;
				wrongPosCount++;
			}
		}
	});
	if (!starterCount) {
		$("#cmTeamStrength").text("–");
		$("#cmTeamChemistry").text("–");
		$("#cmTeamForm").text("–");
		$("#cmTeamOff").text("–");
		$("#cmTeamDef").text("–");
		$("#cmTeamPas").text("–");
		$("#cmTeamTem").text("–");
		return;
	}
	var avgStrength = strengthSum / starterCount;
	var chemistry = Math.round((fitPoints / (starterCount * 2)) * 100);
	if (chemistry < 0) chemistry = 0;
	if (chemistry > 100) chemistry = 100;
	var formAvg = Math.round(formSum / starterCount);
	var avgOff = Math.round(offSum / starterCount);
	var avgDef = Math.round(defSum / starterCount);
	var avgPas = Math.round(pasSum / starterCount);
	var avgTem = Math.round(temSum / starterCount);
	var formTxt = "Normal";
	if (formAvg >= 62) formTxt = "Steigend";
	else if (formAvg <= 42) formTxt = "Schwächelt";
	$("#cmTeamStrength").text(cmStrengthLabel(avgStrength));
	$("#cmTeamChemistry").text(chemistry + "%");
	$("#cmTeamForm").text(formTxt);
	$("#cmTeamOff").text(avgOff);
	$("#cmTeamDef").text(avgDef);
	$("#cmTeamPas").text(avgPas);
	$("#cmTeamTem").text(avgTem);
};
	var cmParseFormRating = function(formRating) {
		var v = parseFloat(formRating);
		if (isNaN(v)) return null;
		// Legacy UI scale 0..100 vs internal DB scale -1..+1
		if (v > 1.5 || v < -1.5) {
			return { scale: "legacy", value: v };
		}
		return { scale: "curve", value: v };
	};
	var cmFormatTrend = function(formRating) {
		var parsed = cmParseFormRating(formRating);
		if (!parsed) return { text: "–", cls: "", title: "" };
		if (parsed.scale === "legacy") {
			var d = Math.round((parsed.value - 50) / 12);
			if (d > 6) d = 6;
			if (d < -6) d = -6;
			if (d > 0) return { text: "+" + d, cls: "pos", title: "" };
			if (d < 0) return { text: "" + d, cls: "neg", title: "" };
			return { text: "0", cls: "", title: "" };
		}
		var v = parsed.value;
		var text = (v > 0 ? "+" : "") + v.toFixed(1);
		if (Math.abs(v) < 0.05) {
			text = "0.0";
		}
		var cls = "";
		if (v > 0.05) cls = "pos";
		else if (v < -0.05) cls = "neg";
		return { text: text, cls: cls, title: "Formkurve " + text + " (-1 … +1)" };
	};
	var cmFormatTrendLabel = function(trend) {
		if (!trend || !trend.text || trend.text === "–") {
			return "Stabil";
		}
		if (trend.text === "0" || trend.text === "0.0" || trend.text === "+0.0" || trend.text === "-0.0") {
			return "Stabil";
		}
		return trend.text;
	};
	var cmGetPlayer = function(playerId) {
		var el = $("#playerinfo" + playerId);
		if (!el.length) return null;
		return el;
	};

// Effective strength depends on assigned position (HP/NP/wrong).
var cmEffectiveStrengthForSlot = function(playerEl, slotEl) {
	if (!playerEl || !slotEl || !slotEl.length) {
		return cmStrengthNumber(playerEl ? playerEl.data("strength") : 0, 0);
	}
	// `data-position` is only the broad group (e.g. "Mittelfeld").  The
	// strength matrix requires the actual fine position of the slot (e.g. ZM).
	return cmStrengthForPosition(playerEl, slotEl.data("mainposition"));
};


	var cmNormalizePosCode = function(pos) {
		pos = (pos || "").toString().trim().toUpperCase();
		pos=pos.split('.')[0];
        var aliases={TW:'T',GK:'T',GOALY:'T',GOALIE:'T',LA:'LS',LF:'LS',LW:'LS',RA:'RS',RF:'RS',RW:'RS',ST:'MS',CF:'MS'};
        return aliases[pos]||pos;
	};
	var cmPositionsEquivalent = function(first, second) {
		first = cmNormalizePosCode(first);
		second = cmNormalizePosCode(second);
		if (!first || !second) return false;
		if (first === second) return true;
		return ($.inArray(first, ["LM", "LS"]) !== -1 && $.inArray(second, ["LM", "LS"]) !== -1)
			|| ($.inArray(first, ["RM", "RS"]) !== -1 && $.inArray(second, ["RM", "RS"]) !== -1);
	};
	// Same automatic A/B/C position matrix as the match engine.
	var cmPositionReduction = function(main, second, third, target) {
		main=cmNormalizePosCode(main); second=cmNormalizePosCode(second); third=cmNormalizePosCode(third); target=cmNormalizePosCode(target);
		if(!target || !main || cmPositionsEquivalent(main,target)) return 0;
		var registered=cmPositionsEquivalent(second,target)||cmPositionsEquivalent(third,target);
		var pair=[main,target].sort().join(":");
		if(registered){if($.inArray(pair,["DM:ZM","LM:LV","RM:RV","LM:LS","RM:RS","LS:MS","MS:RS"])!==-1)return 2;if($.inArray(pair,["DM:IV","DM:RV","DM:LV","IV:LV","IV:RV","OM:ZM","LM:ZM","RM:ZM"])!==-1)return 5;return 8;}
		var groups={T:"gk",LV:"def",IV:"def",RV:"def",DM:"mid",LM:"mid",ZM:"mid",OM:"mid",RM:"mid",LS:"att",MS:"att",RS:"att"},a=groups[main]||"",b=groups[target]||"";
		if(a&&a===b)return 15;if((a==="def"&&b==="mid")||(a==="mid"&&b==="def")||(a==="mid"&&b==="att")||(a==="att"&&b==="mid"))return 20;return 25;
	};
	var cmStrengthForPosition = function(playerEl, target) {
		var strength=cmStrengthNumber(playerEl.data("strength"), 0), reduction=cmPositionReduction(playerEl.data("mainposition"),playerEl.data("secondposition"),playerEl.data("thirdposition"),target);
        var ratings=playerEl.data("positionStrengths");
        var normalized=cmNormalizePosCode(target);
        return ratings && Number.isFinite(ratings[normalized]) ? ratings[normalized] : strength*(1-reduction/100);
	};
	var cmEquivalentWingCode = function(pos) {
		pos = cmNormalizePosCode(pos);
		if (pos === "LM") return "LS";
		if (pos === "LS") return "LM";
		if (pos === "RM") return "RS";
		if (pos === "RS") return "RM";
		return "";
	};

	var cmPlayerHasPosCode = function(playerEl, code) {
		if (!playerEl || !playerEl.length) return false;
		code = cmNormalizePosCode(code);
		var keys = ["mainposition", "secondposition", "thirdposition"];
		for (var i = 0; i < keys.length; i++) {
			if (cmPositionsEquivalent(playerEl.data(keys[i]), code)) return true;
		}
		return false;
	};

	var cmIsDefensivePositionProfile = function(playerEl) {
		if (!playerEl || !playerEl.length) return false;
		var defensive = { LV: true, IV: true, RV: true, DM: true, ZM: true };
		return !!defensive[cmNormalizePosCode(playerEl.data("mainposition"))];
	};

	var cmResolvePositionAdjustDir = function(playerId, wing, slotCode) {
		var p = cmGetPlayer(playerId);
		if (!p) return "";
		var left = wing === "left";
		var mainRaw = (p.data("mainposition") || "").toString().toUpperCase();
		var main = cmNormalizePosCode(p.data("mainposition"));
		var slot = cmNormalizePosCode(slotCode || "");
		if (left) {
			if (main === "LV") return "lv_to_lm";
			if (mainRaw === "LA" || main === "LS") return "la_to_lm";
			if (main === "LM") return (slot === "LS") ? "lm_to_la" : "lm_to_lv";
			if (cmPlayerHasPosCode(p, "LV")) return "lv_to_lm";
			if (cmPlayerHasPosCode(p, "LM")) return "lm_to_lv";
		} else {
			if (main === "RV") return "rv_to_rm";
			if (mainRaw === "RA" || main === "RS") return "ra_to_rm";
			if (main === "RM") return (slot === "RS") ? "rm_to_ra" : "rm_to_rv";
			if (cmPlayerHasPosCode(p, "RV")) return "rv_to_rm";
			if (cmPlayerHasPosCode(p, "RM")) return "rm_to_rv";
		}
		return "";
	};

	var cmGetPositionAdjustUrl = function(playerId, dir) {
		if (!window.cmPositionAdjustUrlPattern || !playerId || !dir) return "";
		return window.cmPositionAdjustUrlPattern
			.replace("__ID__", String(playerId))
			.replace("__DIR__", String(dir));
	};

	var cmPositionAdjustLabel = function(dir) {
		var labels = {
			lv_to_lm: "LV zu LM",
			lm_to_lv: "LM zu LV",
			la_to_lm: "LA zu LM",
			lm_to_la: "LM zu LA",
			rv_to_rm: "RV zu RM",
			rm_to_rv: "RM zu RV",
			ra_to_rm: "RA zu RM",
			rm_to_ra: "RM zu RA"
		};
		return labels[dir] || "Position anpassen";
	};

	var cmFindPitchSlotForCode = function(code, preferOccupied) {
		var codes = [code];
		if (code === "LS") codes = ["LS", "LA"];
		if (code === "RS") codes = ["RS", "RA"];
		if (code === "LA") codes = ["LA", "LS"];
		if (code === "RA") codes = ["RA", "RS"];
		var $fallback = $();
		for (var i = 0; i < codes.length; i++) {
			var $candidates = $(".position." + codes[i]);
			if (!$candidates.length) continue;
			if (!preferOccupied) return $candidates.first();
			$candidates.each(function() {
				if (cmNum($(this).data("playerid"), 0) > 0) {
					$fallback = $(this);
					return false;
				}
			});
			if ($fallback.length) return $fallback;
			if (!$fallback.length) $fallback = $candidates.first();
		}
		return $fallback;
	};

	var cmSwapWingPair = function(side) {
		var wingCode = (side === "left") ? "LS" : "RS";
		var midCode = (side === "left") ? "LM" : "RM";
		var $wing = cmFindPitchSlotForCode(wingCode, true);
		var $mid = cmFindPitchSlotForCode(midCode, true);
		if (!$wing.length) $wing = cmFindPitchSlotForCode(wingCode, false);
		if (!$mid.length) $mid = cmFindPitchSlotForCode(midCode, false);
		if (!$wing.length || !$mid.length) return false;
		var pidW = cmNum($wing.data("playerid"), 0);
		var pidM = cmNum($mid.data("playerid"), 0);
		if (pidW < 1 && pidM < 1) return false;
		if (pidW > 0) removePlayerFromPitch(pidW);
		if (pidM > 0) removePlayerFromPitch(pidM);
		var ok = true;
		if (pidM > 0) ok = addPlayerToPitch(pidM, wingCode) && ok;
		if (pidW > 0) ok = addPlayerToPitch(pidW, midCode) && ok;
		cmSyncHiddenFieldsFromPitch();
		cmBuildSquadRows();
		return ok;
	};

var cmSlotByPlayerId = function(playerId) {
	var pid = cmNum(playerId, 0);
	if (pid < 1) return null;
	var $slot = $("." + CSS_CONFIG.PITCH_POSITION).filter(function() {
		return (cmNum($(this).data("playerid"), 0) === pid);
	}).first();
	return $slot.length ? $slot : null;
};

	var cmRenderPitchCard = function(targetPosition, player) {
		try {
			targetPosition.find(".cm-pcard").remove();
		var strength = cmEffectiveStrengthForSlot(player, targetPosition);
			var off = cmNum(player.data("off"), 0);
			var def = cmNum(player.data("def"), 0);
			var pas = cmNum(player.data("pas"), 0);
			var tem = cmNum(player.data("tem"), 0);
			var mainPos = cmFormatSlot((player.data("mainposition") || "").toString());
			var secondPos = cmFormatSlot((player.data("secondposition") || "").toString());
		var preset = ($(".js-formation-preset").val() || "").toString();
		var assignedCode=cmNormalizePosCode(targetPosition.data('mainposition'));
        var posText = assignedCode==='T'?'TW':assignedCode;
			
		if (cmIsLaRaPreset()) {
			posText = posText.replace(/^LS\b/, "LA").replace(/^RS\b/, "RA");
		}

			var fresh = cmNum(player.data("freshness"), 0);
			var trend = cmFormatTrend(player.data("formrating"));
			var pic = (player.data("picture") || "").toString();

			var photoHtml = "";
			if (pic && pic.length) {
				photoHtml = "<div class=\"cm-pcard-photo\" style=\"width:26px;height:26px;border-radius:6px;overflow:hidden;border:1px solid rgba(255,216,106,.35);flex:0 0 auto;\">"
					+ "<img src=\"" + pic + "\" style=\"width:100%;height:100%;object-fit:cover;display:block;\"/>"
					+ "</div>";
			}

			var dispName = cmDisplayName(player);
			var cardHtml = ""
				+ "<div class=\"cm-pcard\" data-playerid=\"" + player.data("playerid") + "\">"
				+ "<div class=\"cm-pcard-top\">"
				+ "<div style=\"display:flex;align-items:center;gap:8px;min-width:0;\">"
				+ photoHtml
				+ "<div style=\"min-width:0;\">"
				+ "<div class=\"cm-pcard-name\" title=\"" + cmEscHtml(player.data("pname") || "") + "\">" + cmEscHtml(dispName) + "</div>"
				+ "<div class=\"cm-pcard-pos\">" + cmEscHtml(posText)
				+ (trend.text !== "0" ? (" <span class=\"cm-formtrend " + trend.cls + "\">" + trend.text + "</span>") : "")
				+ "</div>"
				+ "</div>"
				+ "</div>"
				+ "<div class=\"cm-pcard-score\">"
				+ "<div class=\"cm-pcard-strength\">" + cmStrengthLabel(strength) + "</div>"
				+ "</div>"
				+ "</div>"
				+ "<div class=\"cm-pcard-attrs\">"
				+ "<span class=\"cm-attr " + cmClassForAttr(off) + "\">OFF <b>" + off + "</b></span>"
				+ "<span class=\"cm-attr " + cmClassForAttr(def) + "\">DEF <b>" + def + "</b></span>"
				+ "<span class=\"cm-attr " + cmClassForAttr(pas) + "\">PAS <b>" + pas + "</b></span>"
				+ "<span class=\"cm-attr " + cmClassForAttr(tem) + "\">TEM <b>" + tem + "</b></span>"
				+ "</div>"
				+ "<div class=\"cm-pcard-footer\">"
				+ "<div class=\"cm-pcard-freshline\">"
				+ "<span class=\"cm-fresh-label\">Frische</span>"
				+ "<span class=\"cm-freshbar\"><span style=\"width:" + fresh + "%\"></span></span>"
				+ "<span class=\"cm-fresh-value\">" + fresh + "%</span>"
				+ "</div>"
				+ "<a href=\"#\" class=\"cm-slot-switch\" title=\"Spieler für diese Position wählen\">&#9662;</a>"
				+ "</div>"
				+ "</div>";

			targetPosition.append(cardHtml);
		} catch (e) {
			// keep classic UI if anything fails
		}
	};

	var cmBuildSquadRows = function() {
		var $body = $("#cmSquadTableBody");
		if (!$body.length) return;

		var rows = [];
		var addRow = function(playerId, posLabel, section, sortKey, benchNo) {
			var p = cmGetPlayer(playerId);
			if (!p) return;

			var strength = cmStrengthNumber(p.data("strength"), 0);
			var slot = cmSlotByPlayerId(playerId);
			if (slot) {
				strength = cmEffectiveStrengthForSlot(p, slot);
			}
			var off = cmNum(p.data("off"), 0);
			var def = cmNum(p.data("def"), 0);
			var pas = cmNum(p.data("pas"), 0);
			var tem = cmNum(p.data("tem"), 0);
			var fresh = cmNum(p.data("freshness"), 0);
			var stamina = cmNum(p.data("stamina"), 0);
			var trend = cmFormatTrend(p.data("formrating"));
			var name = ftgShell ? cmFullName(p) : cmDisplayName(p);
			var ownMainPos = (p.data("mainposition") || "").toString();
			var mainPosRaw = cmNormalizePosBase(ownMainPos);
			var profileUrl = cmGetProfileUrl(p);
			var inj = cmNum(p.data("matchesInjured"), 0);
			var blk = cmNum(p.data("matchesBlocked"), 0);

			rows.push({
				section: section,
				sortKey: sortKey || "",
				pos: cmFormatSlot(posLabel || ownMainPos),
				np: cmFormatNp(p),
				group: cmGroupForPos(ownMainPos || posLabel),
				name: name,
				playerId: playerId,
				profileUrl: profileUrl,
				strength: strength,
				trend: trend,
				fresh: fresh,
				stamina: stamina,
				off: off,
				def: def,
				pas: pas,
				tem: tem,
				inj: inj,
				blk: blk,
				mainPosRaw: mainPosRaw,
				benchNo: cmNum(benchNo, 0)
			});
		};

		// Full squad list from existing DOM (hidden accordion). This matches the mockup (start XI + bank + rest).
		var allIds = {};
		$(".playerinfo").each(function() {
			var pid = cmNum($(this).data("playerid"), 0);
			if (pid > 0) allIds[pid] = true;
		});
		var starters = {};
		$("." + CSS_CONFIG.PITCH_POSITION).each(function() {
			var pid = cmNum($(this).data("playerid"), 0);
			if (pid > 0) {
				var slot = ($(this).attr("data-mainposition") || $(this).data("mainposition") || "").toString();
				starters[pid] = slot;
			}
		});
		var bench = {};
		var benchSlotByPid = {};
		$("." + CSS_CONFIG.BENCH_POSITION).each(function(idx) {
			var pid = cmNum($(this).data("playerid"), 0);
			if (pid > 0) {
				bench[pid] = true;
				benchSlotByPid[pid] = idx + 1;
			}
		});

		Object.keys(allIds).forEach(function(pidStr) {
			var pid = cmNum(pidStr, 0);
			var p = cmGetPlayer(pid);
			if (!p) return;
			var mainPos = (p.data("mainposition") || "").toString();
			var secPos = (p.data("secondposition") || "").toString();
			var posLabel = mainPos;
			if (secPos && secPos.length) posLabel = posLabel + "/" + secPos;

			if (starters[pid]) {
				addRow(pid, starters[pid], "starter", "0_" + starters[pid], 0);
			} else if (bench[pid]) {
				addRow(pid, "Bank", "bench", "1_bank", benchSlotByPid[pid] || 0);
			} else {
				addRow(pid, posLabel, "squad", "2_" + mainPos, 0);
			}
		});

		var benchUsedSlotNos = {};
		for (var bpid in bench) {
			if (!bench.hasOwnProperty(bpid)) continue;
			var bn = benchSlotByPid[bpid];
			if (bn > 0) benchUsedSlotNos[bn] = true;
		}
		for (var bi = 1; bi <= 9; bi++) {
			if (!benchUsedSlotNos[bi]) {
				rows.push({
					section: "bench_empty",
					sortKey: "1e_" + bi,
					benchNo: bi,
					pos: "—",
					np: "",
					group: "other",
					name: "",
					displayHint: "Freier Bankplatz " + bi + " · Klicken zum Besetzen",
					playerId: 0,
					profileUrl: "",
					strength: 0,
					trend: { cls: "", text: "–" },
					fresh: 0,
					off: 0,
					def: 0,
					pas: 0,
					tem: 0,
					inj: 0,
					blk: 0,
					mainPosRaw: ""
				});
			}
		}

		if (!rows.length) {
			$body.html("<tr><td colspan=\"8\" class=\"cm-muted\">Noch keine Spieler gesetzt.</td></tr>");
			return;
		}

		rows.sort(function(a, b) {
			var ra = cmSectionRank(a.section);
			var rb = cmSectionRank(b.section);
			if (ra !== rb) return ra - rb;
			if (a.section === "bench" && b.section === "bench") {
				var oa = cmPosOrder(a.mainPosRaw);
				var ob = cmPosOrder(b.mainPosRaw);
				if (oa !== ob) return oa - ob;
				if (b.strength !== a.strength) return b.strength - a.strength;
				return (a.name || "").localeCompare(b.name || "");
			}
			if (a.section === "bench_empty" && b.section === "bench_empty") {
				return a.benchNo - b.benchNo;
			}
			if (a.section === "starter" && b.section === "starter") {
				var ordA = cmPosOrder(a.pos);
				var ordB = cmPosOrder(b.pos);
				if (ordA !== ordB) return ordA - ordB;
				return b.strength - a.strength;
			}
			if (a.section === "squad" && b.section === "squad") {
				var sqa = cmPosOrder(a.pos);
				var sqb = cmPosOrder(b.pos);
				if (sqa !== sqb) return sqa - sqb;
				return b.strength - a.strength;
			}
			return 0;
		});

		// Render
		var html = "";
		for (var i = 0; i < rows.length; i++) {
			var r = rows[i];
			var actions = "";
			var actionToggleLabel = "Aktion";
			if (r.section === "bench_empty") {
				actions = "";
				html += "<tr class=\"cm-row cm-row-main cm-row-bench-empty\" data-playerid=\"0\" data-section=\"bench_empty\" data-benchno=\"" + r.benchNo + "\" data-group=\"other\">"
					+ "<td colspan=\"8\" class=\"cm-bench-empty-cell\">"
					+ "<span class=\"cm-bench-empty-hint\">" + r.displayHint + "</span>"
					+ "</td></tr>";
				continue;
			}
			if (r.section === "starter") {
				var slotBase = cmNormalizePosBase(r.pos);
				if (slotBase === "LA" || slotBase === "LS" || slotBase === "LV" || slotBase === "LM") {
					var leftAdjustDir = cmResolvePositionAdjustDir(r.playerId, "left", r.pos);
					var leftAdjustLabel = cmPositionAdjustLabel(leftAdjustDir);
					actionToggleLabel = leftAdjustLabel;
					actions += "<a href=\"#\" class=\"cm-action-btn\" data-action=\"wingswap\" data-wing=\"left\" data-adjustdir=\"" + leftAdjustDir + "\" data-playerid=\"" + r.playerId + "\" title=\"Position anpassen\">"
						+ leftAdjustLabel + "</a>";
				} else if (slotBase === "RA" || slotBase === "RS" || slotBase === "RV" || slotBase === "RM") {
					var rightAdjustDir = cmResolvePositionAdjustDir(r.playerId, "right", r.pos);
					var rightAdjustLabel = cmPositionAdjustLabel(rightAdjustDir);
					actionToggleLabel = rightAdjustLabel;
					actions += "<a href=\"#\" class=\"cm-action-btn\" data-action=\"wingswap\" data-wing=\"right\" data-adjustdir=\"" + rightAdjustDir + "\" data-playerid=\"" + r.playerId + "\" title=\"Position anpassen\">"
						+ rightAdjustLabel + "</a>";
				}
				actions += "<a href=\"#\" class=\"cm-action-btn\" data-action=\"remove\" data-playerid=\"" + r.playerId + "\">Entfernen</a>";
			} else if (r.section === "bench") {
				actionToggleLabel = "Bank";
				actions += "<a href=\"#\" class=\"cm-action-btn cm-bench-picker\" data-benchno=\"" + r.benchNo + "\" data-currentpid=\"" + r.playerId + "\" title=\"Spieler wählen (nach Stärke)\">Bankspieler wechseln</a>";
				actions += "<a href=\"#\" class=\"cm-action-btn\" data-action=\"lineupmenu\" data-playerid=\"" + r.playerId + "\">Aufstellen</a>";
				actions += "<a href=\"#\" class=\"cm-action-btn\" data-action=\"remove\" data-playerid=\"" + r.playerId + "\">Entfernen</a>";
			} else {
				actionToggleLabel = "Aufstellen";
				actions += "<a href=\"#\" class=\"cm-action-btn\" data-action=\"lineupmenu\" data-playerid=\"" + r.playerId + "\">Aufstellen</a>";
				actions += "<a href=\"#\" class=\"cm-action-btn\" data-action=\"bench\" data-playerid=\"" + r.playerId + "\">Bank</a>";
			}
			if (r.profileUrl) {
				actions += "<a href=\"" + r.profileUrl + "\" target=\"_blank\" class=\"cm-action-btn\" title=\"Spielerprofil\">Profil</a>";
			}
			actions = "<button type=\"button\" class=\"cm-row-action-toggle\" aria-expanded=\"false\" title=\"Aktionen anzeigen\"><span class=\"cm-action-label\">" + actionToggleLabel + "</span><span class=\"cm-action-caret\">▾</span></button>"
				+ "<div class=\"cm-row-action-menu\">" + actions + "</div>";

			var st = window.cmSquadStatusTexts || {};
			var escAttr = function(s) {
				return String(s || "").replace(/&/g, "&amp;").replace(/"/g, "&quot;").replace(/</g, "&lt;");
			};
			var nameHtml = "<strong>" + cmEscHtml(r.name) + "</strong>";
			if (r.inj > 0 || r.blk > 0) {
				nameHtml += "<span class=\"cm-squad-status\">";
				if (r.inj > 0) {
					nameHtml += "<span class=\"cm-squad-badge cm-squad-badge--inj\" title=\"" + escAttr(st.injured || "") + " (" + r.inj + ")\"><i class=\"icon-medkit\"></i>" + r.inj + "</span>";
				}
				if (r.blk > 0) {
					nameHtml += "<span class=\"cm-squad-badge cm-squad-badge--ban\" title=\"" + escAttr(st.blocked || "") + " (" + r.blk + ")\"><i class=\"icon-ban-circle\"></i>" + r.blk + "</span>";
				}
				nameHtml += "</span>";
			}
			var mainRowClass = "cm-row cm-row-main";
			if (r.inj > 0 || r.blk > 0) {
				mainRowClass += " cm-row-unavailable";
			}

			html += "<tr class=\"" + mainRowClass + "\" data-playerid=\"" + r.playerId + "\" data-section=\"" + r.section + "\" data-group=\"" + r.group + "\" data-benchno=\"" + (r.benchNo || 0) + "\">"
				+ "<td class=\"cm-pos\">" + r.pos + "</td>"
				+ "<td class=\"cm-name\">" + nameHtml + "</td>"
				+ "<td class=\"cm-strength\"><span class=\"cm-num\">" + cmStrengthLabel(r.strength) + "</span></td>"
				+ "<td class=\"cm-np\">" + r.np + "</td>"
				+ "<td class=\"cm-fresh\"><span class=\"cm-fresh-label\">Frische</span><span class=\"cm-freshbar\"><span style=\"width:" + r.fresh + "%\"></span></span><span class=\"cm-fresh-value\">" + r.fresh + "%</span></td>"
				+ "<td class=\"cm-stamina\"><span class=\"cm-stamina-label\">Kondition</span><span class=\"cm-staminabar\"><span style=\"width:" + r.stamina + "%\"></span></span><span class=\"cm-stamina-value\">" + r.stamina + "%</span></td>"
				+ "<td class=\"cm-form\"><span class=\"cm-formtrend " + (r.trend.cls || "") + "\"" + (r.trend.title ? " title=\"" + r.trend.title.replace(/"/g, "&quot;") + "\"" : "") + ">" + cmFormatTrendLabel(r.trend) + "</span></td>"
				+ "<td class=\"cm-actions\"><div class=\"cm-actions-wrap\">" + actions + "</div></td>"
				+ "</tr>";
		}
		$body.html(html);
		$("#cmSquadTableBody tr.cm-row-main").each(function() {
			var pid = $(this).attr("data-playerid");
			var $attrs = $("#cmSquadTableBody tr.cm-row-attrs[data-playerid=\"" + pid + "\"]");
			var group = $attrs.length ? ($attrs.attr("data-group") || "other") : ($(this).attr("data-group") || "other");
			$(this).attr("data-group", group);
		});

		// Make rows draggable like the original list (Drag & Drop onto pitch/bench).
		try {
			$("#cmSquadTableBody tr.cm-row-main:not(.cm-row-bench-empty), #cmSquadTableBody tr.cm-row-attrs").draggable({
				revert: "invalid",
				helper: "clone",
				appendTo: "body",
				zIndex: 9999,
				cancel: "a,button,input,select,textarea,label,.cm-actions-wrap,.cm-action-btn",
				distance: 8,
				start: function() {
					$(this).addClass("cm-dragging");
				},
				stop: function() {
					$(this).removeClass("cm-dragging");
				}
			});
			$("#cmSquadTableBody tr.cm-row-main, #cmSquadTableBody tr.cm-row-attrs").each(function() {
				$(this).data("playerid", cmNum($(this).attr("data-playerid"), 0));
			});
		} catch (e) {}
		cmApplyPositionFilter();
	};

	var cmBuildPlayerOptionList = function(kind, selectedId) {
		selectedId = cmNum(selectedId, 0);
		var html = "<option value=\"\">– wählen –</option>";
		var seen = {};
		var addOption = function(playerId, prefix) {
			playerId = cmNum(playerId, 0);
			if (playerId < 1 || seen[playerId]) return;
			seen[playerId] = true;
			var p = cmGetPlayer(playerId);
			if (!p) {
                html += '<option value="'+playerId+'"'+(playerId===selectedId?' selected':'')+'>Nicht verfügbar · Spieler #'+playerId+'</option>';
                return;
            }
			var name = (p.data("pname") || ("#" + playerId)).toString();
			var pos = cmFormatSlot(p.data("mainposition") || "");
			var strength = cmStrengthNumber(p.data("strength"), 0);
			html += "<option value=\"" + playerId + "\"" + (playerId === selectedId ? " selected" : "") + ">"
				+ cmEscHtml((prefix ? prefix + " · " : "") + pos + " · " + name + " (" + cmStrengthLabel(strength) + ")")
				+ "</option>";
		};

		if (kind === "out") {
			for (var slot = 1; slot <= 11; slot++) {
				addOption($("#player" + slot).val(), "Startelf");
			}
		} else {
			for (var benchNo = 1; benchNo <= 9; benchNo++) {
				addOption($("#bench" + benchNo).val(), "Bank " + benchNo);
			}
		}
for(var planned=1;planned<=5;planned++)addOption($('#sub'+planned+(kind==='out'?'_in':'_out')).val(),'Geplant');
        if(selectedId&&!seen[selectedId])addOption(selectedId,'Prüfen');
		return html;
	};

	var cmBuildSubConditionOptions = function(selected) {
		selected = (selected || "").toString();
		var options = [
			{ value: "", label: "Immer" },
			{ value: "Tie", label: "Bei Remis" },
			{ value: "Leading", label: "Bei Führung" },
			{ value: "Deficit", label: "Bei Rückstand" }
		];
		var html = "";
		for (var i = 0; i < options.length; i++) {
			html += "<option value=\"" + options[i].value + "\"" + (options[i].value === selected ? " selected" : "") + ">" + options[i].label + "</option>";
		}
		return html;
	};

	var cmBuildSubPositionOptions = function(selected) {
		selected = (selected || "").toString();
		var options = ["", "T", "IV", "LV", "RV", "DM", "ZM", "LM", "RM", "OM", "LS", "MS", "RS"];
		var html = "";
		for (var i = 0; i < options.length; i++) {
			var value = options[i];
			var label = value || "Position behalten";
			html += "<option value=\"" + value + "\"" + (value === selected ? " selected" : "") + ">" + label + "</option>";
		}
		return html;
	};

	var cmRenderPlannedSubs = function() {
		var $box = $("#cmPlannedSubs");
		if (!$box.length) return;

		var items = cmCollectPlannedSubs();
		var itemBySubNo = {};
		for (var i = 0; i < items.length; i++) {
			itemBySubNo[items[i].subNo] = items[i];
		}

		var ftgEditing = $box.find('.cm-sub-slot.is-editing').map(function(){return $(this).attr('data-subno');}).get();
        var html = "<div class=\"cm-sub-slots\">";
		for (var subNo = 1; subNo <= 5; subNo++) {
			var outId = cmNum($("#sub" + subNo + "_out").val(), 0);
			var inId = cmNum($("#sub" + subNo + "_in").val(), 0);
			var minute = cmNum($("#sub" + subNo + "_minute").val(), 0);
			var condition = ($("#sub" + subNo + "_condition").val() || "").toString();
			var position = ($("#sub" + subNo + "_position").val() || "").toString();
			var isComplete = outId > 0 && inId > 0 && minute > 0;
			var issue = itemBySubNo[subNo] ? itemBySubNo[subNo].issue : "";
			html += "<article class=\"cm-sub-slot" + (isComplete ? " is-complete" : " is-empty") + (issue ? " has-issue" : "") + "\" data-subno=\"" + subNo + "\">"
				+ "<header><strong>Wechsel " + subNo + "</strong><a href=\"#\" class=\"cm-remove-sub\" data-subno=\"" + subNo + "\">Leeren</a></header>"
				+ "<div class=\"cm-sub-slot-grid\">"
				+ "<label><span>Minute</span><input type=\"number\" min=\"2\" max=\"90\" step=\"1\" class=\"cm-sub-field\" data-subno=\"" + subNo + "\" data-field=\"minute\" value=\"" + (minute > 0 ? minute : "") + "\" placeholder=\"60\"></label>"
				+ "<label><span>Auswechseln</span><select class=\"cm-sub-field\" data-subno=\"" + subNo + "\" data-field=\"out\">" + cmBuildPlayerOptionList("out", outId) + "</select></label>"
				+ "<label><span>Einwechseln</span><select class=\"cm-sub-field\" data-subno=\"" + subNo + "\" data-field=\"in\">" + cmBuildPlayerOptionList("in", inId) + "</select></label>"
				+ "<label><span>Bedingung</span><select class=\"cm-sub-field\" data-subno=\"" + subNo + "\" data-field=\"condition\">" + cmBuildSubConditionOptions(condition) + "</select></label>"
				+ "<label><span>Position</span><select class=\"cm-sub-field\" data-subno=\"" + subNo + "\" data-field=\"position\">" + cmBuildSubPositionOptions(position) + "</select></label>"
				+ "</div>"
				+ (issue ? "<div class=\"cm-sub-issue\">" + cmEscHtml(issue) + "</div>" : "")
				+ "</article>";
		}
		html += "</div>";
		$box.html(html);
        if (ftgShell) {
          ftgEditing.forEach(function(n){$box.find('.cm-sub-slot[data-subno="'+n+'"]').addClass('is-editing');});
          if(ftgUiReady && !ftgBatch)window.FTGStadium.refresh();
        }
	};

	var cmRefreshAll = function() {
 if (ftgBatch) return;
		cmBuildSquadRows();
		cmRenderPlannedSubs();
	cmRefreshTopStats();
 if (ftgUiReady && window.FTGStadium) window.FTGStadium.refresh();
	};

	// Phase 2 (mobile): tap a row to reveal the attributes row
	var cmWireMobileRowExpand = function() {
		$(document).off("click.cmMobileRowExpand").on("click.cmMobileRowExpand", "#cmSquadTableBody tr.cm-row-main", function(e) {
			if ($(this).hasClass("cm-row-bench-empty")) return;
			// Ignore taps on actionable elements
			if ($(e.target).closest("a,button,input,select,label").length) return;
			if (window.matchMedia && !window.matchMedia("(max-width: 520px)").matches) return;
			$(this).toggleClass("is-open");
		});
	};

	var cmCandidatePositions = function(p) {
		var out = [];
		var add = function(v) {
			v = (v || "").toString().trim();
			if (!v.length) return;
			// normalize "IV.leftPos" -> "IV" for menu, user choice is about role not side
			var base = cmNormalizePosCode(v);
			if (out.indexOf(base) === -1) out.push(base);
			// Wide midfielders and wide attackers can always cover each other,
			// even when the counterpart is not stored as a secondary position.
			var equivalent = cmEquivalentWingCode(base);
			if (equivalent && out.indexOf(equivalent) === -1) out.push(equivalent);
		};
		add(p.data("mainposition"));
		add(p.data("secondposition"));
		add(p.data("thirdposition"));
		return out;
	};

	var cmHasFreeSlotFor = function(pos) {
		pos = cmNormalizePosCode(pos);
		if (!pos.length) return false;
		// any slot that contains this base class and is free
		if ($(".position." + pos + "." + CSS_CONFIG.PITCH_FREE_POSITION).length > 0) return true;
		var equivalent = cmEquivalentWingCode(pos);
		return !!equivalent && $(".position." + equivalent + "." + CSS_CONFIG.PITCH_FREE_POSITION).length > 0;
	};

	var cmAutoPickBestPos = function(p) {
		var cand = cmCandidatePositions(p);
		for (var i = 0; i < cand.length; i++) {
			if (cmHasFreeSlotFor(cand[i])) return cand[i];
		}
		// fallback to main position even if occupied (will replace)
		return cand.length ? cand[0] : ((p.data("mainposition") || "ZM").toString() || "ZM");
	};

	var cmClosePosMenu = function() {
		$(".cm-posmenu").remove();
		$(".cm-slotmenu").remove();
		$(".cm-benchmenu").remove();
	};

	var cmEscHtml = function(s) {
		return String(s || "")
			.replace(/&/g, "&amp;")
			.replace(/</g, "&lt;")
			.replace(/>/g, "&gt;")
			.replace(/"/g, "&quot;");
	};

	/** Kader-Spieler: weder Feld noch Bank (wie addPlayerToBench ohne Sonderfälle). */
	var cmCollectBenchPickCandidates = function() {
		var list = [];
		$("." + CSS_CONFIG.PLAYER_INFO + "." + CSS_CONFIG.PLAYER_DRAGGABLE).each(function() {
			var $p = $(this);
			var pid = cmNum($p.data("playerid"), 0);
			if (pid < 1) return;
			if ($p.hasClass(CSS_CONFIG.PLAYER_ON_BENCH) || $p.hasClass(CSS_CONFIG.PLAYER_ON_PITCH)) return;
			var st = cmStrengthNumber($p.data("strength"), 0);
			list.push({
				playerId: pid,
				name: cmDisplayName($p),
				mainPos: ($p.data("mainposition") || "").toString().split(".")[0],
				secondPos: ($p.data("secondposition") || "").toString().split(".")[0],
				thirdPos: ($p.data("thirdposition") || "").toString().split(".")[0],
				strength: st
			});
		});
		list.sort(function(a, b) {
			if (b.strength !== a.strength) return b.strength - a.strength;
			return (a.name || "").localeCompare(b.name || "");
		});
		return list;
	};

	var cmOpenBenchSlotMenu = function(anchorEl, benchNo, replacePlayerId) {
		cmClosePosMenu();
		benchNo = cmNum(benchNo, 0);
		if (benchNo < 1 || benchNo > 9) return;
		replacePlayerId = cmNum(replacePlayerId, 0);
		var candidates = cmCollectBenchPickCandidates();
		var html = "<div class=\"cm-posmenu cm-benchmenu\" data-benchno=\"" + benchNo + "\" data-replacepid=\"" + replacePlayerId + "\">"
			+ "<div class=\"cm-posmenu-title\">Bank · Platz " + benchNo + " · nach Stärke</div>";
		if (!candidates.length) {
			html += "<div class=\"cm-posmenu-note\">Keine verfügbaren Spieler</div>";
		} else {
			for (var i = 0; i < candidates.length; i++) {
				var c = candidates[i];
				var secondary = [c.secondPos, c.thirdPos].filter(function(pos) {
					return pos && pos !== c.mainPos;
				}).join("/");
				var details = "Haupt: " + (c.mainPos || "–")
					+ " · Neben: " + (secondary || "–")
					+ " · Stärke " + c.strength;
				html += "<a href=\"#\" class=\"cm-posmenu-item cm-benchmenu-item\" data-playerid=\"" + c.playerId + "\">"
					+ cmEscHtml(c.name) + " <span class=\"cm-posmenu-note\">(" + cmEscHtml(details) + ")</span></a>";
			}
		}
		html += "</div>";
		var $a = $(anchorEl);
		var off = $a.offset() || { left: 0, top: 0 };
		var $m = $(html).appendTo("body");

		$m.css({ left: Math.max(8,Math.min(off.left,$(window).width()-$m.outerWidth()-12)), top: off.top + $a.outerHeight() + 6, zIndex: 10050 });
	};

	var cmSectionRank = function(section) {
		if (section === "starter") return 0;
		if (section === "bench") return 1;
		if (section === "bench_empty") return 2;
		return 3;
	};

	var cmOpenPosMenu = function(anchorEl, playerId) {
		cmClosePosMenu();
		var p = cmGetPlayer(playerId);
		if (!p) return;
		var cand = cmCandidatePositions(p);
		if (!cand.length) {
			addPlayerToPitch(playerId, "ZM");
			return;
		}

		var best = cmAutoPickBestPos(p);
		var html = "<div class=\"cm-posmenu\" data-playerid=\"" + playerId + "\">"
			+ "<div class=\"cm-posmenu-title\">Position wählen</div>"
			+ "<a href=\"#\" class=\"cm-posmenu-item\" data-pos=\"" + best + "\"><b>Beste</b>: " + best + "</a>";
		for (var i = 0; i < cand.length; i++) {
			var pos = cand[i];
			var note = (pos === (p.data("mainposition") || "").toString()) ? "Haupt" : "Neben";
			var free = cmHasFreeSlotFor(pos) ? "<span class=\"cm-posmenu-tag cm-ok\">frei</span>" : "<span class=\"cm-posmenu-tag\">belegt</span>";
			html += "<a href=\"#\" class=\"cm-posmenu-item\" data-pos=\"" + pos + "\">" + pos + " <span class=\"cm-posmenu-note\">" + note + "</span> " + free + "</a>";
		}
		html += "</div>";

		var $a = $(anchorEl);
		var off = $a.offset() || { left: 0, top: 0 };
		var $m = $(html).appendTo("body");
		$m.css({ left: Math.max(8,Math.min(off.left,$(window).width()-$m.outerWidth()-12)), top: off.top + $a.outerHeight() + 6 });
	};

	var cmNormalizePosBase = function(pos) {
		var p = (pos || "").toString();
		if (!p.length) return "";
		return p.split(".")[0].split(" ")[0];
	};

	/**
	 * Find pitch cells for a stored short code (e.g. ZM, IV) or full slot (ZM.leftPos).
	 * DB columns are varchar(4), so saves often lose ".leftPos" — match by data-mainposition base.
	 */
	var cmPitchSlotsByCode = function(targetPos, freeOnly) {
		var tp = (targetPos || "").toString();
		if (!tp.length) return $();
		var base = cmNormalizePosBase(tp);
		var sel = "#pitch ." + CSS_CONFIG.PITCH_POSITION;
		if (freeOnly) {
			sel += "." + CSS_CONFIG.PITCH_FREE_POSITION;
		}
		var $all = $(sel);
		var $exact = $all.filter(function() {
			return ($(this).attr("data-mainposition") || $(this).data("mainposition") || "").toString() === tp;
		});
		if ($exact.length) return $exact;
		var $byClass = $all.filter(function() {
			return $(this).hasClass(tp);
		});
		if ($byClass.length) return $byClass;
		if (base.length) {
			var $byBase = $all.filter(function() {
				var mp = ($(this).attr("data-mainposition") || $(this).data("mainposition") || "").toString();
				return cmNormalizePosBase(mp) === base;
			});
			if ($byBase.length) return $byBase;
		}
		return $();
	};

	var cmResolvePitchSlot = function(targetPos, wantFree) {
		var tp = (targetPos || "").toString();
		if (!tp.length) {
			return { $el: $(), effectivePos: "" };
		}
		var $slot = cmPitchSlotsByCode(tp, wantFree).first();
		var effectivePos = tp;
		if (!$slot.length && (tp === "LM" || tp === "RM")) {
			$slot = cmPitchSlotsByCode("ZM", wantFree).first();
		} else if (!$slot.length && tp === "LA") {
			$slot = cmPitchSlotsByCode("LS", wantFree).first();
		} else if (!$slot.length && tp === "RA") {
			$slot = cmPitchSlotsByCode("RS", wantFree).first();
		}
		if ($slot.length) {
			effectivePos = ($slot.attr("data-mainposition") || $slot.data("mainposition") || tp).toString();
		}
		return { $el: $slot, effectivePos: effectivePos };
	};

	/** Kurzcode für playerN_pos (spieler1..11 = DOM-Reihenfolge auf #pitch). */
	var cmShortPosForHiddenField = function(mainOrShortPos) {
		var base = cmNormalizePosBase(mainOrShortPos);
		if (base === "LA") return "LS";
		if (base === "RA") return "RS";
		return base;
	};

	var cmSlotNoForPitchElement = function($slotEl) {
		if (!$slotEl || !$slotEl.length) return 0;
		var idx = $("." + CSS_CONFIG.PITCH_POSITION).index($slotEl);
		return idx >= 0 ? idx + 1 : 0;
	};

	var cmClearPlayerFromHiddenFields = function(playerId) {
		var pid = cmNum(playerId, 0);
		if (pid < 1) return;
		$(".playerField").each(function() {
			if (cmNum($(this).val(), 0) === pid) {
				$(this).val("");
				$(this).next().val("");
			}
		});
	};

	var cmAssignPlayerHiddenField = function(slotNo, playerId, posCode) {
		slotNo = cmNum(slotNo, 0);
		var pid = cmNum(playerId, 0);
		if (slotNo < 1 || slotNo > 11 || pid < 1) return;
		cmClearPlayerFromHiddenFields(pid);
		var $field = $("#player" + slotNo);
		if (!$field.length) return;
		$field.val(pid);
		$field.next().val(cmShortPosForHiddenField(posCode));
	};

	/** spieler1..11 an die sichtbare Raster-Reihenfolge (#pitch .position) koppeln. */
	var cmSyncHiddenFieldsFromPitch = function() {
		for (var n = 1; n <= 11; n++) {
			$("#player" + n).val("");
			$("#player" + n + "_pos").val("");
		}
		var slotNo = 0;
		var seenPlayerIds = {};
		$("#pitch ." + CSS_CONFIG.PITCH_POSITION).each(function() {
			slotNo++;
			var pid = cmNum($(this).data("playerid"), 0);
			if (pid < 1 || slotNo > 11 || seenPlayerIds[pid]) return;
			seenPlayerIds[pid] = true;
			var mp = ($(this).attr("data-mainposition") || $(this).data("mainposition") || "").toString();
			cmAssignPlayerHiddenField(slotNo, pid, mp);
		});
	};

	var cmPlayerCanPlaySlot = function(playerEl, slotCode, broadPos) {
		if (!playerEl || !playerEl.length) return false;
		var slotBase = cmNormalizePosBase(slotCode);
		if (!slotBase.length) {
			return ((playerEl.data("position") || "").toString() === (broadPos || "").toString());
		}
		var posList = [
			(playerEl.data("mainposition") || "").toString(),
			(playerEl.data("secondposition") || "").toString(),
			(playerEl.data("thirdposition") || "").toString()
		];
		for (var i = 0; i < posList.length; i++) {
			if (cmPositionsEquivalent(posList[i], slotBase)) return true;
		}
		return false;
	};

	var cmCandidateStrengthForSlot = function(playerEl, slotCode) {
		var slotBase = cmNormalizePosCode(slotCode);
		var mainBase = cmNormalizePosCode(playerEl.data("mainposition"));
		if (mainBase && cmPositionsEquivalent(mainBase, slotBase)) {
			return cmStrengthNumber(playerEl.data("strength"), 0);
		}
		return cmStrengthNumber(playerEl.data("strengthsecondary"), cmStrengthNumber(playerEl.data("strength"), 0));
	};

	var cmAssignPlayerToSlot = function(playerId, slotEl) {
		var $slot = $(slotEl);
		if (!$slot.length) return false;
		var targetPos = (($slot.attr("data-mainposition") || $slot.data("mainposition") || "").toString());
		var oldPid = cmNum($slot.data("playerid"), 0);
		var incomingBenchNo = 0;
		var incoming = cmGetPlayer(playerId);
		if (incoming && incoming.hasClass(CSS_CONFIG.PLAYER_ON_BENCH)) {
			var benchPos = $("." + CSS_CONFIG.BENCH_POSITION).filter(function() {
				return cmNum($(this).data("playerid"), 0) === cmNum(playerId, 0);
			}).first();
			if (benchPos.length) incomingBenchNo = benchPos.index() + 1;
		}
		var moved = addPlayerToPitch(playerId, targetPos);
		if (!moved) return false;
		if (incomingBenchNo > 0 && oldPid > 0 && oldPid !== cmNum(playerId, 0)) {
			var added = addPlayerToBench(oldPid, true, incomingBenchNo);
			if (!added) addPlayerToBench(oldPid, true);
		}
		return true;
	};

	var ftgSlotSort = "hp";
 var cmOpenSlotMenu = function(anchorEl, slotEl) {
		cmClosePosMenu();
		var $slot = $(slotEl);
		if (!$slot.length) return;
		var slotPos = (($slot.attr("data-mainposition") || $slot.data("mainposition") || "").toString());
		var broadPos = (($slot.data("position") || "").toString());
		var slotIdx = $("." + CSS_CONFIG.PITCH_POSITION).index($slot);
		if (slotIdx < 0) return;
		var candidates = [];
		$("." + CSS_CONFIG.PLAYER_INFO + "." + CSS_CONFIG.PLAYER_DRAGGABLE).each(function() {
			var $p = $(this);
			var pid = cmNum($p.data("playerid"), 0);
			if (!pid) return;
			if (!cmPlayerCanPlaySlot($p, slotPos, broadPos)) return;
			var mainPos = ($p.data("mainposition") || "").toString();
			candidates.push({
				playerId: pid,
				name: cmDisplayName($p),
				mainPos: mainPos,
				isMainPosition: cmPositionsEquivalent(mainPos, cmNormalizePosBase(slotPos)),
				isBench: $p.hasClass(CSS_CONFIG.PLAYER_ON_BENCH),
				isPitch: $p.hasClass(CSS_CONFIG.PLAYER_ON_PITCH),
				strength: cmCandidateStrengthForSlot($p, slotPos)
			});
		});
		candidates.sort(function(a, b) {
			if (a.strength !== b.strength) return b.strength - a.strength;
			return a.name.localeCompare(b.name);
		});
		var mainCandidates = [];
		var secondaryCandidates = [];
		for (var candidateIndex = 0; candidateIndex < candidates.length; candidateIndex++) {
			if (candidates[candidateIndex].isMainPosition) mainCandidates.push(candidates[candidateIndex]);
			else secondaryCandidates.push(candidates[candidateIndex]);
		}
		var html = "<div class=\"cm-posmenu cm-slotmenu\" data-slotidx=\"" + slotIdx + "\">"
			+ "<div class=\"cm-posmenu-title\">Spieler für " + (slotPos || broadPos || "Position") + "</div>";
		if (!candidates.length) {
			html += "<div class=\"cm-posmenu-note\">Keine passenden Spieler</div>";
		} else {
			var renderCandidateSection = function(title, sectionClass, list) {
				if (!list.length) return "";
				var sectionHtml = "<div class=\"cm-slotmenu-section " + sectionClass + "\">"
					+ "<div class=\"cm-slotmenu-section-title\">" + title + "</div>";
				for (var i = 0; i < list.length; i++) {
					var c = list[i];
					var state = c.isPitch ? "Starter" : (c.isBench ? "Bank" : "Kader");
					var stateClass = c.isPitch ? "starter" : (c.isBench ? "bench" : "squad");
					sectionHtml += "<a href=\"#\" class=\"cm-posmenu-item cm-slotmenu-item\" data-playerid=\"" + c.playerId + "\" data-slotidx=\"" + slotIdx + "\">"
						+ "<span class=\"cm-slotmenu-player\">" + cmEscHtml(c.name) + " <b>(" + cmStrengthLabel(c.strength) + ")</b></span>"
						+ "<span class=\"cm-slotmenu-meta\">"
						+ "<span class=\"cm-posmenu-note\">" + cmEscHtml(c.mainPos) + "</span>"
						+ "<span class=\"cm-slotmenu-state cm-slotmenu-state-" + stateClass + "\">" + state + "</span>"
						+ "</span></a>";
				}
				return sectionHtml + "</div>";
			};
			if(ftgSlotSort==='strength')html += renderCandidateSection('Nach Stärke','cm-slotmenu-strength',candidates);
            else if(ftgSlotSort==='np'){html += renderCandidateSection('NP · Nebenposition','cm-slotmenu-secondary',secondaryCandidates);html += renderCandidateSection('HP · Hauptposition','cm-slotmenu-main',mainCandidates);}
            else {html += renderCandidateSection('HP · Hauptposition','cm-slotmenu-main',mainCandidates);html += renderCandidateSection('NP · Nebenposition','cm-slotmenu-secondary',secondaryCandidates);}
		}
		html += "</div>";
		var $a = $(anchorEl);
		var off = $a.offset() || { left: 0, top: 0 };
		var $m = $(html).appendTo("body");
        if(ftgShell && $m.hasClass('cm-slotmenu')) {
          var sorter=$('<select>',{'class':'cm-slot-sort','aria-label':'Geeignete Spieler sortieren'}).append('<option value="hp">HP zuerst</option><option value="np">NP zuerst</option><option value="strength">Nach Stärke</option>').val(ftgSlotSort);
          $m.find('.cm-posmenu-title').after(sorter);
          sorter.on('change',function(){ftgSlotSort=this.value;cmOpenSlotMenu(anchorEl,slotEl);});
        }
		$m.css({ left: Math.max(8,Math.min(off.left,$(window).width()-$m.outerWidth()-12)), top: off.top + $a.outerHeight() + 6 });
	};
	
	// mark position labels as unselectable in order to prevent ugly effects on double click
	$("." + CSS_CONFIG.PITCH_POSITION_LABEL).disableSelection();

	/**
	 * add specified player to specified target position.
	 */
	var addPlayerToPitch = function(playerId, targetPos) {
 // Reject unavailable players before touching either existing assignment.
 var incomingCheck = cmGetPlayer(playerId);
 if (!incomingCheck || cmNum(incomingCheck.data('matchesblocked'),0)>0) return false;
		var player = $("#playerinfo" + playerId);
		if (player.length == 0) {
			return false;
		}

		var resolvedFree = cmResolvePitchSlot(targetPos, true);
		var targetPosition = resolvedFree.$el;
		var effectivePos = resolvedFree.effectivePos || targetPos;
		var playerToSwap = 0;

		// is position already occupied?
		if (targetPosition.length == 0) {
			var resolvedAny = cmResolvePitchSlot(targetPos, false);
			targetPosition = resolvedAny.$el;
			if (targetPosition.length) {
				effectivePos = resolvedAny.effectivePos || effectivePos;
			}
			if (targetPosition.length == 0) {
				return false;
			}
			playerToSwap = targetPosition.data("playerid");
		}
		
	// if player is on bench and moved to pitch, remove from bench first
		if (player.hasClass(CSS_CONFIG.PLAYER_ON_BENCH)) {
		removePlayerFromBench(playerId);
		}

		var wasOnPitch = player.hasClass(CSS_CONFIG.PLAYER_ON_PITCH);
		var sourcePos = null;
		if (wasOnPitch) {
			sourcePos = $("." + CSS_CONFIG.PITCH_POSITION).filter(function() {
				return (parseInt($(this).data("playerid"), 10) === parseInt(playerId, 10));
			}).data("mainposition");
		}

		// hard dedupe guard: if this player is somehow already on pitch (possibly multiple slots),
		// remove all previous placements first.
		if ($("." + CSS_CONFIG.PITCH_POSITION).filter(function() {
			return (parseInt($(this).data("playerid"), 10) === parseInt(playerId, 10));
		}).length) {
			removePlayerFromPitch(playerId);
		}

		// If dragging a starter onto another occupied starter slot, perform a true swap.
		if (playerToSwap > 0 && playerToSwap != playerId && wasOnPitch) {
			removePlayerFromPitch(playerToSwap);
			removePlayerFromPitch(playerId);
			var moved = addPlayerToPitch(playerId, targetPos);
			if (!moved) {
				// rollback best effort
				addPlayerToPitch(playerId, sourcePos);
				addPlayerToPitch(playerToSwap, targetPos);
				return false;
			}
			if (sourcePos) {
				addPlayerToPitch(playerToSwap, sourcePos);
			}
			return true;
		}
		
	// remove existing occupant at target position
	if (playerToSwap > 0 && playerToSwap != playerId) {
		removePlayerFromPitch(playerToSwap);
	}

		// do not add if blocked or injured
		if (player.data("matchesblocked") > 0) {
			return false;
		}
		
		// check position state
		var playerStrength = player.data("strength");
		if (player.data("mainposition") && cmPositionsEquivalent(player.data("mainposition"), effectivePos)
				|| !player.data("mainposition") && targetPosition.data("position") == player.data("position")) {
			targetPosition.addClass(CSS_CONFIG.PITCH_POS_STATE_PRIMARY);
		} else if (cmPositionsEquivalent(player.data("secondposition"), effectivePos)
			|| cmPositionsEquivalent(player.data("thirdposition"), effectivePos)
			|| (!player.data("mainposition") && targetPosition.data("position") == player.data("position"))) {
			targetPosition.addClass(CSS_CONFIG.PITCH_POS_STATE_SECONDARY);
			playerStrength = cmStrengthForPosition(player, effectivePos);
		} else {
			targetPosition.addClass(CSS_CONFIG.PITCH_POS_STATE_WRONG);
			playerStrength = cmStrengthForPosition(player, effectivePos);
		}
		
		// add ID
		targetPosition.data("playerid", playerId);
		
		// add strength bar
		if (typeof playerStrength !== "undefined") {
			var progress_status = "danger";
			if (playerStrength > 80) {
				progress_status = "success";
			} else if (playerStrength > 50) {
				progress_status = "info";
			} else if (playerStrength > 30) {
				progress_status = "warning";
			}
			targetPosition.append("<div class=\"progress progress-" + progress_status + " " + CSS_CONFIG.PITCH_PLAYER_STRENGTHBAR + "\"><div class=\"bar\" style=\"width: " + playerStrength + "%\">" 
				+ cmStrengthLabel(playerStrength) + "%</div></div>");
		}
		
		// add picture
		if (player.data("picture")) {
			targetPosition.append("<div class=\"formationPlayerPicture\"><img src=\"" + player.data("picture") + "\"/></div>");
			targetPosition.find(".positionLabel").hide();
		} else {
			targetPosition.addClass("jersey");
		}
		
		// add name div (legacy). Modern UI hides it via CSS.
		targetPosition.append("<div class=\"" + CSS_CONFIG.PITCH_PLAYER_NAME + "\">" + player.data("pname") + "</div>");
		
		// add remove icon
		targetPosition.append("<a class=\"" + CSS_CONFIG.PITCH_PLAYER_REMOVE_LINK + "\" href=\"#\"><i class=\"icon-remove darkIcon\"></i></a>");
		
		// mark as on pitch
		player.addClass(CSS_CONFIG.PLAYER_ON_PITCH);
		
		// hide and show action links
		player.find("." + CSS_CONFIG.ACTIONLINK_REMOVE).css("display", "inline-block");
		player.find("." + CSS_CONFIG.ACTIONLINK_ADD_TO_PITCH).hide();
		player.find("." + CSS_CONFIG.ACTIONLINK_ADD_TO_BENCH).hide();
		
		targetPosition.removeClass(CSS_CONFIG.PITCH_FREE_POSITION);
		
		// Hidden playerN / playerN_pos: Slot-Index = DOM-Reihenfolge (MS vor LS/RS bei 4-2-1-3)
		var slotNo = cmSlotNoForPitchElement(targetPosition);
		if (slotNo > 0) {
			cmAssignPlayerHiddenField(slotNo, playerId, effectivePos);
		} else {
			var playerField = $(".playerField[value=" + playerId + "]");
			if (!playerField.length) {
				playerField = $(".playerField[value='']:first");
				playerField.val(playerId);
			}
			playerField.next().val(cmShortPosForHiddenField(effectivePos));
		}
		if (typeof window.refreshTacticAnalysis === "function") {
			window.refreshTacticAnalysis();
		}
		
		// add to selection for substitutions
		$(".playersOutSelection").append("<option value=\"" + playerId + "\">" + player.data("pname") + "</option>");
		
		// add to set piece player selections
		addPlayerToSetPieceSelections(playerId, player);
		
		// make draggable in order to move to new position
		targetPosition.draggable({ 
			revert: "invalid", 
			helper: "clone" 
		});

		// Modern pitch card overlay
		cmRenderPitchCard(targetPosition, player);
		cmRefreshAll();
		
		return true;
	};
	
	/**
	 * Remove specified player from pitch
	 */
	var removePlayerFromPitch = function(playerId) {
		playerId = parseInt(playerId, 10);
		if (isNaN(playerId) || playerId < 1) {
			return;
		}
		var positionDiv = $("." + CSS_CONFIG.PITCH_POSITION).filter(function() { return (parseInt($(this).data("playerid"), 10) === playerId); });
		
		positionDiv.removeData("playerid");
		positionDiv.find("." + CSS_CONFIG.PITCH_PLAYER_REMOVE_LINK).remove();
		positionDiv.find("." + CSS_CONFIG.PITCH_PLAYER_NAME ).remove();
		positionDiv.find(".cm-pcard").remove();
		positionDiv.find("." + CSS_CONFIG.PITCH_PLAYER_STRENGTHBAR ).remove();
		
		positionDiv.removeClass(CSS_CONFIG.PITCH_POS_STATE_PRIMARY)
			.removeClass(CSS_CONFIG.PITCH_POS_STATE_SECONDARY)
			.removeClass(CSS_CONFIG.PITCH_POS_STATE_WRONG);
		
		positionDiv.addClass(CSS_CONFIG.PITCH_FREE_POSITION);
		
		var player = $("#playerinfo" + playerId);
		player.removeClass(CSS_CONFIG.PLAYER_ON_PITCH);
		player.find("." + CSS_CONFIG.ACTIONLINK_REMOVE).hide();
		player.find("." + CSS_CONFIG.ACTIONLINK_ADD_TO_PITCH).show();
		player.find("." + CSS_CONFIG.ACTIONLINK_ADD_TO_BENCH).show();
		
		// remove picture
		if (player.data("picture")) {
			positionDiv.find(".formationPlayerPicture").remove();
			positionDiv.find(".positionLabel").show();
		} else {
			positionDiv.removeClass("jersey");
		}
		
		// remove selected player from selection for substitutions
		$(".playersOutSelection >option[value=\"" + playerId + "\"]").remove();
		
		// remove from set piece player selections
		removePlayerFromSetPieceSelections(playerId);
		
		cmClearPlayerFromHiddenFields(playerId);
		if (typeof window.refreshTacticAnalysis === "function") {
			window.refreshTacticAnalysis();
		}
		cmRefreshAll();
	};
	
	/**
	 * Adds specified player to bench, if bench is not full.
	 * @returns false if not added (because player is invalid or already set), true if added.
	 */
	var addPlayerToBench = function(playerId, forceAdd, targetBenchNo) {
		var player = $("#playerinfo" + playerId);
		var targetPosition = null;
		if (targetBenchNo && targetBenchNo > 0) {
			targetPosition = $("." + CSS_CONFIG.BENCH_POSITION).eq(targetBenchNo - 1);
			if (targetPosition.length && !targetPosition.hasClass(CSS_CONFIG.PITCH_FREE_POSITION)) {
				targetPosition = null;
			}
		}
		if (!targetPosition || !targetPosition.length) {
			targetPosition = $("." + CSS_CONFIG.BENCH_POSITION + "." + CSS_CONFIG.PITCH_FREE_POSITION + ":first");
		}
		if (player.length == 0 || targetPosition.length == 0) {
			return false;
		}
		
		// do not add if already on pitch or bench
		if (player.hasClass(CSS_CONFIG.PLAYER_ON_PITCH) || player.hasClass(CSS_CONFIG.PLAYER_ON_BENCH)) {
			return false;
		}
		
		// do not add if blocked or injured
		if (!forceAdd && player.data("matchesblocked") > 0) {
			return false;
		}
		
		// mark as on pitch
		player.addClass(CSS_CONFIG.PLAYER_ON_BENCH);
		
		targetPosition.data("playerid", playerId);
		
		// create player info at bench
		var playerInfoCell = targetPosition.find(" >.benchPlayerInfo");
		playerInfoCell.find(" >.benchPlaceholder").hide();
		
		var playerName = (player.data("pname") || "").toString();
		var mp = (player.data("mainposition") || "").toString();
		var sp = (player.data("secondposition") || "").toString();
		var tp = (player.data("thirdposition") || "").toString();
		var posParts = [];
		if (mp.length) posParts.push(mp);
		if (sp.length) posParts.push(sp);
		if (tp.length) posParts.push(tp);
		var strength = cmStrengthNumber(player.data("strength"), 0);
		var freshness = cmNum(player.data("freshness"), 0);
		var formTrend = cmFormatTrend(player.data("formrating"));
		var formLabel = cmFormatTrendLabel(formTrend);
		var formBadgeClass = formTrend.cls ? " " + formTrend.cls : "";

		var off = cmNum(player.data("off"), 0);
		var def = cmNum(player.data("def"), 0);
		var pas = cmNum(player.data("pas"), 0);
		var tem = cmNum(player.data("tem"), 0);
		var metersHtml = "<div class=\"cm-bench-meter-row\">"
			+ "<span class=\"cm-bench-meter\"><b>Frische</b><i><em style=\"width:" + freshness + "%\"></em></i><strong>" + freshness + "%</strong></span>"
			+ "<span class=\"cm-bench-form-badge" + formBadgeClass + "\"><b>Form</b><strong>" + cmEscHtml(formLabel) + "</strong></span>"
			+ "</div>";
		var attrsHtml = "<div class=\"benchAttrRow\">"
			+ "<span>OFF <strong class=\"cm-attr " + cmClassForAttr(off) + "\">" + off + "</strong></span>"
			+ "<span>DEF <strong class=\"cm-attr " + cmClassForAttr(def) + "\">" + def + "</strong></span>"
			+ "<span>PAS <strong class=\"cm-attr " + cmClassForAttr(pas) + "\">" + pas + "</strong></span>"
			+ "<span>TEM <strong class=\"cm-attr " + cmClassForAttr(tem) + "\">" + tem + "</strong></span>"
			+ "</div>";

		playerInfoCell.append(
			"<span class=\"benchPlayer cm-bench-player-card\">"
				+ "<span class=\"cm-bench-card-top\">"
					+ "<span class=\"cm-bench-pos\">" + cmEscHtml(mp || "—") + "</span>"
					+ "<span class=\"cm-bench-name\" title=\"" + cmEscHtml(playerName) + "\">" + cmEscHtml(playerName) + "</span>"
					+ "<span class=\"cm-bench-strength\">" + cmStrengthLabel(strength) + "</span>"
				+ "</span>"
				+ "<span class=\"cm-bench-card-meta\">Idealposition: " + cmEscHtml(posParts.length ? posParts.join(" / ") : "—") + "</span>"
				+ metersHtml
			+ "</span>"
			+ attrsHtml
		);
		
		// hide and show action links
		player.find("." + CSS_CONFIG.ACTIONLINK_REMOVE).css("display", "inline-block");
		player.find("." + CSS_CONFIG.ACTIONLINK_ADD_TO_PITCH).hide();
		player.find("." + CSS_CONFIG.ACTIONLINK_ADD_TO_BENCH).hide();
		
		targetPosition.find("." + CSS_CONFIG.BENCH_PLAYER_REMOVE_LINK).show();
		
		if ($("." + CSS_CONFIG.BENCH_ACTIVE_SUBSTITUTION).length < 3) {
			targetPosition.find("." + CSS_CONFIG.BENCH_PLAYER_SUB_LINK).show();
		}
		
		targetPosition.removeClass(CSS_CONFIG.PITCH_FREE_POSITION);
		
		// add to hidden input field
		var playerIndex = targetPosition.index() + 1;
		$("#bench" + playerIndex).val(playerId);
		cmRefreshAll();
		
		return true;
	};
	
	/**
	 * Remove specified player from bench
	 */
	var removePlayerFromBench = function(playerId) {
		playerId = parseInt(playerId, 10);
		if (isNaN(playerId) || playerId < 1) {
			return;
		}
		var positionDiv = $("." + CSS_CONFIG.BENCH_POSITION).filter(function() { return (parseInt($(this).data("playerid"), 10) === playerId); });
		
		removeSubstitution(positionDiv);
		
		positionDiv.removeData("playerid");
		
		positionDiv.addClass(CSS_CONFIG.PITCH_FREE_POSITION);
		
		positionDiv.find(".benchPlayer, .benchAttrRow, .cm-bench-meter-row, .cm-bench-card-meta").remove();
		positionDiv.find(".benchPlaceholder").show();
		
		var player = $("#playerinfo" + playerId);
		player.removeClass(CSS_CONFIG.PLAYER_ON_BENCH);
		player.find("." + CSS_CONFIG.ACTIONLINK_REMOVE).hide();
		player.find("." + CSS_CONFIG.ACTIONLINK_ADD_TO_PITCH).show();
		player.find("." + CSS_CONFIG.ACTIONLINK_ADD_TO_BENCH).show();
		
		positionDiv.find("." + CSS_CONFIG.BENCH_PLAYER_REMOVE_LINK).hide();
		positionDiv.find("." + CSS_CONFIG.BENCH_PLAYER_SUB_LINK).hide();
		
		// remove from hidden input field
		var playerIndex = positionDiv.index() + 1;
		$("#bench" + playerIndex).val("");
		cmRefreshAll();
	};
	
	var findFreeSubSlot = function() {
		for (var s = 1; s <= 5; s++) {
			var outV = cmNum($("#sub" + s + "_out").val(), 0);
			var inV = cmNum($("#sub" + s + "_in").val(), 0);
			if (!outV && !inV) {
				return s;
			}
		}
		return 0;
	};

	var cmCollectPlannedSubs = function() {
		var items = [];
		for (var subNo = 1; subNo <= 5; subNo++) {
			var outId = cmNum($("#sub" + subNo + "_out").val(), 0);
			var inId = cmNum($("#sub" + subNo + "_in").val(), 0);
			var minute = cmNum($("#sub" + subNo + "_minute").val(), 0);
			if (outId > 0 && inId > 0 && minute > 0) {
				var outP = cmGetPlayer(outId);
				var inP = cmGetPlayer(inId);
				items.push({
					subNo: subNo,
					minute: minute,
					outId: outId,
					inId: inId,
					outName: outP ? outP.data("pname") : ("#" + outId),
					inName: inP ? inP.data("pname") : ("#" + inId),
					condition: ($("#sub" + subNo + "_condition").val() || "").toString(),
					issue: ""
				});
			}
		}
		items.sort(function(a, b) {
			if (a.minute !== b.minute) {
				return a.minute - b.minute;
			}
			return a.subNo - b.subNo;
		});

		var onPitch = {};
		for (var slot = 1; slot <= 11; slot++) {
			var starterId = cmNum($("#player" + slot).val(), 0);
			if (starterId > 0) {
				onPitch[starterId] = true;
			}
		}
		for (var i = 0; i < items.length; i++) {
			var it = items[i];
			if (onPitch[it.inId]) {
				it.issue = it.inName + " würde erneut eingewechselt.";
			} else if (!onPitch[it.outId]) {
				it.issue = it.outName + " steht in Minute " + it.minute + " nicht auf dem Platz.";
			} else {
				delete onPitch[it.outId];
				onPitch[it.inId] = true;
			}
		}
		return items;
	};

	var cmPlayerAlreadyPlannedSubIn = function(playerInId, exceptSubNo) {
		playerInId = cmNum(playerInId, 0);
		if (playerInId < 1) {
			return false;
		}
		for (var s = 1; s <= 5; s++) {
			if (exceptSubNo && s === exceptSubNo) {
				continue;
			}
			var inV = cmNum($("#sub" + s + "_in").val(), 0);
			if (inV === playerInId) {
				return true;
			}
		}
		return false;
	};

	var setPlannedSubstitutionHidden = function(subNo, playerInId, playerOutId, minute, condition, position) {
		$("#sub" + subNo + "_out").val(playerOutId);
		$("#sub" + subNo + "_in").val(playerInId);
		$("#sub" + subNo + "_minute").val(minute);
		$("#sub" + subNo + "_condition").val(condition || "");
		$("#sub" + subNo + "_position").val(position || "");
	};

	var applySubstitutionBenchUi = function(playerInId, playerOutId, minute, condition, position) {
		var playerIn = $("#playerinfo" + playerInId);
		var playerOut = $("#playerinfo" + playerOutId);
		if (!playerIn.length || !playerOut.length) {
			return false;
		}
		if (!playerIn.hasClass(CSS_CONFIG.PLAYER_ON_BENCH) || !playerOut.hasClass(CSS_CONFIG.PLAYER_ON_PITCH)) {
			return false;
		}

		var benchPosition = $("." + CSS_CONFIG.BENCH_POSITION).filter(function() {
			return (parseInt($(this).data("playerid"), 10) === parseInt(playerInId, 10));
		});
		if (!benchPosition.length) {
			return false;
		}

		benchPosition.find(".benchPlayerSubInfoMinute").text(minute);
		var outPlayerInfo = benchPosition.find(".benchPlayerSubInfoPlayer");
		outPlayerInfo.text(playerOut.data("pname"));
		outPlayerInfo.data("playerid", playerOutId);

		benchPosition.find(".benchPlayerSubInfoConditionTie").hide();
		benchPosition.find(".benchPlayerSubInfoConditionLeading").hide();
		benchPosition.find(".benchPlayerSubInfoConditionDeficit").hide();
		benchPosition.find(".benchPlayerSubInfoPosition").hide();

		benchPosition.find(".benchPlayerSubInfo").show();
		benchPosition.find(".benchPlayerSubAdd").hide();

		if (condition) {
			benchPosition.find(".benchPlayerSubInfoCondition" + condition).show();
		}
		if (position) {
			var positionInfoElement = benchPosition.find(".benchPlayerSubInfoPosition");
			positionInfoElement.show();
			positionInfoElement.find(".subPositionLabel").text(benchPosition.find("option[value=" + position + "]").text());
		}

		$(".playersOutSelection >option[value=\"" + playerOutId + "\"]").remove();
		benchPosition.addClass(CSS_CONFIG.BENCH_ACTIVE_SUBSTITUTION);

		var benchNo = benchPosition.index() + 1;
		benchPosition.find("input[id^=\"sub_minute\"]").val(minute);
		benchPosition.find(".playersOutSelection").val(String(playerOutId));
		benchPosition.find("select[id^=\"sub_condition\"]").val(condition || "");
		benchPosition.find("select[id^=\"sub_position\"]").val(position || "");

		return true;
	};

	var countPlannedSubstitutions = function() {
		var count = 0;
		for (var s = 1; s <= 5; s++) {
			var outV = cmNum($("#sub" + s + "_out").val(), 0);
			var inV = cmNum($("#sub" + s + "_in").val(), 0);
			var minute = cmNum($("#sub" + s + "_minute").val(), 0);
			if (outV > 0 && inV > 0 && minute > 0) {
				count++;
			}
		}
		return count;
	};

	var refreshSubstitutionControlsVisibility = function() {
		if (countPlannedSubstitutions() >= 5) {
			$("." + CSS_CONFIG.BENCH_PLAYER_SUB_LINK).hide();
		} else if ($("." + CSS_CONFIG.BENCH_ACTIVE_SUBSTITUTION).length < 3) {
			$("." + CSS_CONFIG.BENCH_POSITION + ":not(." + CSS_CONFIG.BENCH_ACTIVE_SUBSTITUTION + ",." + CSS_CONFIG.PITCH_FREE_POSITION + ") ." + CSS_CONFIG.BENCH_PLAYER_SUB_LINK).show();
		}
	};

	/**
	 * Restore a saved substitution without wiping hidden fields when bench UI cannot be built.
	 */
	var restorePlannedSubstitution = function(subNo, playerInId, playerOutId, minute, condition, position) {
		playerInId = parseInt(playerInId, 10);
		playerOutId = parseInt(playerOutId, 10);
		minute = parseInt(minute, 10);
		if (isNaN(subNo) || subNo < 1 || subNo > 5 || playerInId < 1 || playerOutId < 1 || minute < 1 || minute > 90) {
			return false;
		}

		setPlannedSubstitutionHidden(subNo, playerInId, playerOutId, minute, condition, position);

		var playerIn = $("#playerinfo" + playerInId);
		var playerOut = $("#playerinfo" + playerOutId);
		if (!playerIn.length || !playerOut.length) {
			return true;
		}

		if (cmNum(playerIn.data('matchesblocked'),0)>0) return true;
		if (!playerIn.hasClass(CSS_CONFIG.PLAYER_ON_BENCH) && !playerIn.hasClass(CSS_CONFIG.PLAYER_ON_PITCH)) {
			addPlayerToBench(playerInId, true);
		}

		if (playerOut.hasClass(CSS_CONFIG.PLAYER_ON_PITCH)) {
			applySubstitutionBenchUi(playerInId, playerOutId, minute, condition, position);
		}

		refreshSubstitutionControlsVisibility();
		return true;
	};

	/**
	 * Add substitution. Saves it to hidden input fields and enables details display.
	 */
	var addSubstitution = function(playerInId, playerOutId, minute, condition, position, fixedSubNo) {
		if (!playerInId || !playerOutId || !minute || minute < 1 || minute > 90) {
			return false;
		}

		var playerIn = $("#playerinfo" + playerInId);
		var playerOut = $("#playerinfo" + playerOutId);

		if (playerIn.length == 0 || playerOut.length == 0) {
			return false;
		}

		if (!playerIn.hasClass(CSS_CONFIG.PLAYER_ON_BENCH) || !playerOut.hasClass(CSS_CONFIG.PLAYER_ON_PITCH)) {
			return false;
		}

		if (cmPlayerAlreadyPlannedSubIn(playerInId, fixedSubNo || 0)) {
			alert(playerIn.data("pname") + " ist bereits für eine Einwechslung eingeplant.");
			return false;
		}

		if (countPlannedSubstitutions() >= 5 && !fixedSubNo) {
			return false;
		}

		var subNo = fixedSubNo || findFreeSubSlot();
		if (!subNo) {
			return false;
		}

		setPlannedSubstitutionHidden(subNo, playerInId, playerOutId, minute, condition, position);
		applySubstitutionBenchUi(playerInId, playerOutId, minute, condition, position);
		refreshSubstitutionControlsVisibility();
		cmRefreshAll();
		return true;
	};
	
	// remove player link on pitch handler
	$(document).on("click", "." + CSS_CONFIG.PITCH_PLAYER_REMOVE_LINK, function(event){
		event.preventDefault();
		
		var positionDiv = $(this).parent();
		removePlayerFromPitch(positionDiv.data("playerid"));
	});
	
	// remove player link handler (link in players selection list)
	$("." + CSS_CONFIG.ACTIONLINK_REMOVE).click(function(event) {
		event.preventDefault();
		
		var player = $(this).closest("." + CSS_CONFIG.PLAYER_INFO);
		if (player.hasClass(CSS_CONFIG.PLAYER_ON_PITCH)) {
			removePlayerFromPitch(player.data("playerid"));
		} else {
			removePlayerFromBench(player.data("playerid"));
		}
		
	});
	
	// enable player removal by double click
	$("." + CSS_CONFIG.PITCH_POSITION).dblclick(function(event) {

		removePlayerFromPitch($(this).data("playerid"));
	});
	
	// add player link handler
	$("." + CSS_CONFIG.ACTIONLINK_ADD_TO_PITCH_ITEM).click(function(event) {
		event.preventDefault();
		
		var player = $(this).closest("." + CSS_CONFIG.PLAYER_INFO);
		addPlayerToPitch(player.data("playerid"), $(this).data("target"));
	});
	
	// enable dragging
	$("." + CSS_CONFIG.PLAYER_DRAGGABLE).draggable({ 
		revert: "invalid", 
		helper: "clone",
		// Prevent accidental drags when clicking action links/buttons inside player rows.
		cancel: "a,button,input,select,textarea,label",
		distance: 8
	});
	
	// enable dropping on pitch
	$("." + CSS_CONFIG.PITCH_POSITION).droppable({ 
		hoverClass: "playerDropHover",
		drop: function(event, ui) {
			ftgDrop(ui.draggable.data("playerid"), this);
		}
	});
	
	// enable dropping on bench
	$("." + CSS_CONFIG.BENCH_POSITION).droppable({ 
		hoverClass: "playerDropHover",
		drop: function(event, ui) {
			addPlayerToBench(ui.draggable.data("playerid"));
		}
	});

	// jQuery UI 1.10 only listens for mouse events. Use Pointer Events for
	// reliable pitch-to-pitch dragging in Firefox/Android and other touch UIs.
	var cmInstallTouchPitchDrag = function() {
		var $pitch = $("#pitch");
		if (!$pitch.length || !window.PointerEvent || $pitch.data("cmTouchDragInstalled")) return;
		$pitch.data("cmTouchDragInstalled", true);

		var state = null;
		var nearestSlot = function(clientX, clientY) {
			var pitchRect = $pitch[0].getBoundingClientRect();
			if (clientX < pitchRect.left || clientX > pitchRect.right
					|| clientY < pitchRect.top || clientY > pitchRect.bottom) return $();
			var best = null;
			var bestDistance = Infinity;
			$pitch.find("." + CSS_CONFIG.PITCH_POSITION + ":visible").each(function() {
				var rect = this.getBoundingClientRect();
				var dx = clientX - (rect.left + rect.width / 2);
				var dy = clientY - (rect.top + rect.height / 2);
				var distance = dx * dx + dy * dy;
				if (distance < bestDistance) {
					bestDistance = distance;
					best = this;
				}
			});
			return best ? $(best) : $();
		};

		$pitch.on("pointerdown.cmTouchPitchDrag", "." + CSS_CONFIG.PITCH_POSITION, function(event) {
			var original = event.originalEvent || event;
			if (original.pointerType === "mouse" || original.button > 0) return;
			if ($(original.target).closest("a,button,input,select,.cm-slot-switch,.positionPlayerRemove").length) return;
			var playerId = cmNum($(this).data("playerid"), 0);
			if (playerId < 1) return;
			state = {
				pointerId: original.pointerId,
				playerId: playerId,
				startX: original.clientX,
				startY: original.clientY,
				active: false,
				source: this,
				helper: null,
				target: $()
			};
		});

		$(document).on("pointermove.cmTouchPitchDrag", function(event) {
			if (!state) return;
			var original = event.originalEvent || event;
			if (original.pointerId !== state.pointerId) return;
			var dx = original.clientX - state.startX;
			var dy = original.clientY - state.startY;
			if (!state.active && Math.sqrt(dx * dx + dy * dy) < 9) return;
			if (!state.active) {
				state.active = true;
				state.helper = $(state.source).find(".cm-pcard").first().clone();
				if (!state.helper.length) state.helper = $(state.source).clone().empty().append("<span>Spieler</span>");
				state.helper.addClass("cm-touch-drag-helper").appendTo("body");
				$(state.source).addClass("cm-touch-drag-source");
			}
			event.preventDefault();
			state.helper.css({ left: original.clientX + 10, top: original.clientY + 10 });
			var $target = nearestSlot(original.clientX, original.clientY);
			if (!state.target.is($target)) {
				state.target.removeClass("cm-touch-drop-target");
				state.target = $target;
				state.target.addClass("cm-touch-drop-target");
			}
		});

		$(document).on("pointerup.cmTouchPitchDrag pointercancel.cmTouchPitchDrag", function(event) {
			if (!state) return;
			var original = event.originalEvent || event;
			if (original.pointerId !== state.pointerId) return;
			var finished = state;
			state = null;
			if (!finished.active) return;
			event.preventDefault();
			finished.target.removeClass("cm-touch-drop-target");
			$(finished.source).removeClass("cm-touch-drag-source");
			if (finished.helper) finished.helper.remove();
			CM.suppressPitchClick = true;
			if (finished.target.length && !finished.target.is(finished.source)) {
				ftgDrop(finished.playerId, finished.target);
			}
			window.setTimeout(function() { CM.suppressPitchClick = false; }, 350);
		});
	};
	if (!ftgShell || ftgShell.dataset.drag !== "0") cmInstallTouchPitchDrag();
	
	var positionIsOccupied = function(testPosition) {
		return cmPitchSlotsByCode(testPosition, true).length === 0;
	};

	var findFallbackPositionForPlayer = function(playerId) {
		var player = $("#playerinfo" + playerId);
		if (player.length === 0) {
			return null;
		}

		var candidates = [];
		var pushCandidate = function(pos) {
			if (!pos) return;
			if ($.inArray(pos, candidates) === -1) {
				candidates.push(pos);
			}
		};
		var pushWithEquivalent = function(pos) {
			pushCandidate(pos);
			pushCandidate(cmEquivalentWingCode(pos));
		};
		pushWithEquivalent(player.data("mainposition"));
		pushWithEquivalent(player.data("secondposition"));
		pushWithEquivalent(player.data("thirdposition"));

		for (var i = 0; i < candidates.length; i++) {
			var testPos = candidates[i];
			if (!positionIsOccupied(testPos)) {
				return testPos;
			}
		}

		// Last fallback: any free pitch slot in player's broad line.
		var broadPos = player.data("position");
		if (broadPos) {
			var posDiv = $(".position." + CSS_CONFIG.PITCH_FREE_POSITION + "[data-position=" + broadPos + "]:first");
			if (posDiv.length) {
				return posDiv.data("mainposition");
			}
		}
		return null;
	};
	
	// Enable double clicking on a player. Wide midfielders/attackers also receive
	// their equivalent wing slot as an automatic option.
	$("." + CSS_CONFIG.PLAYER_DRAGGABLE).dblclick(function(event) { 
		var position = findFallbackPositionForPlayer($(this).data("playerid"));
		if (!position) return;
		addPlayerToPitch($(this).data("playerid"), position);
	});
	
	// add player to bench link handler
	$("." + CSS_CONFIG.ACTIONLINK_ADD_TO_BENCH).click(function(event) {
		event.preventDefault();
		
		var player = $(this).closest("." + CSS_CONFIG.PLAYER_INFO);
		addPlayerToBench(player.data("playerid"));
	});
	
	// remove player link on pitch handler
	$(document).on("click", "." + CSS_CONFIG.BENCH_PLAYER_REMOVE_LINK, function(event){
		event.preventDefault();
		
		var positionDiv = $(this).closest("." + CSS_CONFIG.BENCH_POSITION);
		removePlayerFromBench(positionDiv.data("playerid"));
	});

	var cmCloseSubModal = function(modal) {
		var $modal = $(modal);
		if (!$modal.length) return;
		$modal.removeClass("cm-sub-modal-open in").hide().attr("aria-hidden", "true");
		$(".cm-sub-modal-backdrop").remove();
		if (!$(".modal.in:visible, .modal.cm-sub-modal-open:visible").length) {
			$("body").removeClass("modal-open");
		}
	};

	var cmOpenSubModal = function(link) {
		var $link = $(link);
		var $position = $link.closest("." + CSS_CONFIG.BENCH_POSITION);
		var href = ($link.attr("href") || "").toString();
		var $modal = href ? $(href) : $();
		if (!$position.length || !$modal.length) return false;

		var benchNo = $("." + CSS_CONFIG.BENCH_POSITION).index($position) + 1;
		$modal.attr("data-benchno", benchNo);
		$(".modal.cm-sub-modal-open").not($modal).each(function() {
			cmCloseSubModal(this);
		});
		if (!$modal.parent().is("body")) {
			$modal.appendTo("body");
		}

		$(".cm-sub-modal-backdrop").remove();
		$("body").addClass("modal-open").append("<div class=\"modal-backdrop fade in cm-sub-modal-backdrop\"></div>");
		$modal.addClass("cm-sub-modal-open in").show().attr("aria-hidden", "false");
		setTimeout(function() {
			$modal.find("input, select, textarea, button, a").filter(":visible:enabled").first().focus();
		}, 0);
		return true;
	};

	$("." + CSS_CONFIG.BENCH_PLAYER_SUB_LINK).removeAttr("data-toggle");
	$(document).on("click", "." + CSS_CONFIG.BENCH_PLAYER_SUB_LINK, function(event) {
		event.preventDefault();
		event.stopImmediatePropagation();
		cmOpenSubModal(this);
	});

	$(document).on("click", ".cm-sub-modal-backdrop, .modal.cm-sub-modal-open .close, .modal.cm-sub-modal-open .btn[data-dismiss=\"modal\"]:not(.saveSubstitutionBtn)", function(event) {
		event.preventDefault();
		cmCloseSubModal($(".modal.cm-sub-modal-open").first());
	});

	$(document).on("keydown", function(event) {
		if (event.which === 27) {
			cmCloseSubModal($(".modal.cm-sub-modal-open").first());
		}
	});
	
	// save substitution handler
	$(document).on("click", ".saveSubstitutionBtn", function(event) {
		event.preventDefault();

		var $modal = $(this).closest(".modal");
		var benchNo = cmNum($modal.attr("data-benchno"), 0);
		var positionElement = benchNo > 0 ? $("." + CSS_CONFIG.BENCH_POSITION).eq(benchNo - 1) : $(this).closest("." + CSS_CONFIG.BENCH_POSITION);
		if (!positionElement.length) return;

		var sourceElement = $modal.length ? $modal : positionElement;
		var playerInId = positionElement.data("playerid");
		var minute = sourceElement.find("input[id^=\"sub_minute\"]").val();
		var playerOutId = sourceElement.find(".playersOutSelection").val();
		var condition = sourceElement.find("select[id^=\"sub_condition\"]").val();
		var position = sourceElement.find("select[id^=\"sub_position\"]").val();
		
		addSubstitution(playerInId, playerOutId, minute, condition, position);
		cmCloseSubModal($modal);
	});
	
	// remove substitution handler
	$(".removeSubstitutionBtn").click(function(event) {
		event.preventDefault();
		
		var positionElement = $(this).closest("." + CSS_CONFIG.BENCH_POSITION);
		removeSubstitution(positionElement);

	});
	
	/**
	 * Cancels the specified substitution.
	 */
	var removeSubstitution = function(positionElement) {
		// add player back to substitution selection
		var playerOutId = positionElement.find(".benchPlayerSubInfoPlayer").data("playerid");
		var playerOut = $("#playerinfo" + playerOutId);
		$(".playersOutSelection").append("<option value=\"" + playerOutId + "\">" + playerOut.data("pname") + "</option>");
		
		positionElement.find(".benchPlayerSubInfo").hide();
		
		positionElement.find(".benchPlayerSubInfoConditionTie").hide();
		positionElement.find(".benchPlayerSubInfoConditionLeading").hide();
		positionElement.find(".benchPlayerSubInfoConditionDeficit").hide();
		
		positionElement.removeClass(CSS_CONFIG.BENCH_ACTIVE_SUBSTITUTION);
		
		// display add buttons which have been hided before
		$("." + CSS_CONFIG.BENCH_POSITION + ":not(." + CSS_CONFIG.BENCH_ACTIVE_SUBSTITUTION + ",." + CSS_CONFIG.PITCH_FREE_POSITION + ") .benchPlayerSubAdd").show();
	
		// remove from hidden input fields
		var subNo = $(".subsInputOutPlayer[value=\"" + playerOutId + "\"]").data("subno");
		if (subNo > 0) {
			$("#sub" + subNo + "_out").val("");
			$("#sub" + subNo + "_in").val("");
			$("#sub" + subNo + "_minute").val("");
			$("#sub" + subNo + "_condition").val("");
			$("#sub" + subNo + "_position").val("");
		}
		cmRefreshAll();
		
	};
	
	// clear all
	$(".clearAllBtn").click(function(event) {
		event.preventDefault();
		
		$("." + CSS_CONFIG.PITCH_POSITION).each(function(index, element) {
			var pid = parseInt($(this).data("playerid"), 10);
			if (!isNaN(pid) && pid > 0) {
				removePlayerFromPitch(pid);
			}
		});
		
		$("." + CSS_CONFIG.BENCH_POSITION).each(function(index, element) {
			var pid = parseInt($(this).data("playerid"), 10);
			if (!isNaN(pid) && pid > 0) {
				removePlayerFromBench(pid);
			}
		});
	});
	
	// submit setup form with pre-filled positions
	$(".formationSetupSubmit").click(function(event) {
		event.preventDefault();
		
		$("#preselect").val($(this).data("preselect"));
		
		$(this).closest("form").submit();
	});
	
	var cmPlayerAlreadyOnPitch = function(playerId) {
		var pid = parseInt(playerId, 10);
		if (isNaN(pid) || pid < 1) {
			return false;
		}
		return $("." + CSS_CONFIG.PITCH_POSITION).filter(function() {
			return parseInt($(this).data("playerid"), 10) === pid;
		}).length > 0;
	};

	var cmPlaceOnFirstFreePitchSlot = function(playerId) {
		var free = $("." + CSS_CONFIG.PITCH_FREE_POSITION + ":first");
		if (!free.length) {
			return false;
		}
		var slotPos = free.data("mainposition");
		return addPlayerToPitch(playerId, slotPos);
	};

	// Restore starters: player1..11 = DOM slot order (saved via cmSyncHiddenFieldsFromPitch on submit).
	var ftgMissing = (window.ftgLoadedWarnings || []).slice();
 for(var fm=1;fm<=11;fm++){var fi=$('#player'+fm).val();if(fi>0&&(!cmGetPlayer(fi)||cmNum(cmGetPlayer(fi).data('matchesblocked'),0)>0))ftgMissing.push('Startelfplatz '+fm+' (Spieler #'+fi+') ist nicht verfügbar.');}
 for(var fb=1;fb<=9;fb++){var fi=$('#bench'+fb).val();if(fi>0&&(!cmGetPlayer(fi)||cmNum(cmGetPlayer(fi).data('matchesblocked'),0)>0))ftgMissing.push('Bankplatz '+fb+' (Spieler #'+fi+') ist nicht verfügbar.');}
 
 if (ftgShell) {
   // Old saves used a different DOM order. Always honor the stored fine position.
   var ftgSavedStarters=[];
   for(var restore=1;restore<=11;restore++)ftgSavedStarters.push({id:cmNum($('#player'+restore).val(),0),position:$('#player'+restore+'_pos').val(),index:restore-1});
   var restoreSeen={},restorePool=[];
   ftgSavedStarters.forEach(function(saved){
     var p=cmGetPlayer(saved.id);if(!saved.id||restoreSeen[saved.id]||!p||cmNum(p.data('matchesblocked'),0)>0)return;
     restoreSeen[saved.id]=true;
     var old=saved.position||($('#pitch .position').eq(saved.index).data('mainposition')||'');
     restorePool.push({id:saved.id,old:cmNormalizePosCode(old),main:p.data('mainposition'),second:p.data('secondposition'),third:p.data('thirdposition')});
   });
   var restoreSlots=ftgSlots(),restoreMatch=window.FTGAssignment.solve(restorePool,restoreSlots,cmPositionsEquivalent,ftgShell.dataset.auto!=='0',true);
   ftgBatch=true;
   restoreSlots.forEach(function(slot,i){
     var id=restoreMatch.ids[i];if(!id)return;
     if(addPlayerToPitch(id,slot.code)){
       var old=restorePool.filter(function(p){return p.id===id;})[0].old;
       if(old!==cmNormalizePosCode(slot.code))ftgShell.dataset.draft='1';
     }
   });
   restoreMatch.unassigned.forEach(function(id){var p=cmGetPlayer(id);ftgMissing.push(cmDisplayName(p)+': Weder die gespeicherte Position noch eine passende Haupt- oder Nebenposition ist frei. Bitte über die Spielerliste zuordnen.');});
   ftgBatch=false;
 } else {
var loadSlotNo = 0;
	$("#pitch ." + CSS_CONFIG.PITCH_POSITION).each(function() {
		loadSlotNo++;
		if (loadSlotNo > 11) {
			return;
		}
		var preSelectedPlayer = $("#player" + loadSlotNo).val();
		if (!(preSelectedPlayer > 0) || cmPlayerAlreadyOnPitch(preSelectedPlayer)) {
			return;
		}
		var slotPos = ($(this).attr("data-mainposition") || $(this).data("mainposition") || "").toString();
		var requestedPos = $("#player" + loadSlotNo + "_pos").val();
		var playerAdded = addPlayerToPitch(preSelectedPlayer, slotPos || requestedPos);
		if (!playerAdded && requestedPos) {
			playerAdded = addPlayerToPitch(preSelectedPlayer, requestedPos);
		}
		if (!playerAdded) {
			var fallbackPos = findFallbackPositionForPlayer(preSelectedPlayer);
			if (fallbackPos) {
				playerAdded = addPlayerToPitch(preSelectedPlayer, fallbackPos);
			}
		}
		if (!playerAdded) {
			playerAdded = cmPlaceOnFirstFreePitchSlot(preSelectedPlayer);
		}
		if (!playerAdded) {
			addPlayerToBench(preSelectedPlayer, true);
		}
	});
	// Sichtbare Leer-Slots mit verbleibenden Hidden-Startern füllen
	for (var recoverIdx = 1; recoverIdx <= 11; recoverIdx++) {
		var recoverPid = $("#player" + recoverIdx).val();
		if (recoverPid > 0 && !cmPlayerAlreadyOnPitch(recoverPid)) {
			if (!cmPlaceOnFirstFreePitchSlot(recoverPid)) {
				addPlayerToBench(recoverPid, true);
			}
		}
	}
	
 }
cmSyncHiddenFieldsFromPitch();
	if (typeof window.refreshTacticAnalysis === "function") {
		window.refreshTacticAnalysis();
	}
	for (var benchIndex = 1; benchIndex <= 9; benchIndex++) {
		var preSelectedPlayer = $("#bench" + benchIndex).val();
		if (preSelectedPlayer > 0) {
			var benchPlayerAdded = addPlayerToBench(preSelectedPlayer, true, benchIndex);
			if (!benchPlayerAdded) {
				// Keep stored value if preload cannot resolve player in UI list.
				// This prevents silent data loss when loading older formations.
			}
		}
	}
	
	// add pre-saved substitutions (never wipe hidden fields on UI restore failure)
	for (var subNo = 1; subNo <= 5; subNo++) {
		var playerOutId = $("#sub" + subNo + "_out").val();
		var playerInId = $("#sub" + subNo + "_in").val();
		var minute = $("#sub" + subNo + "_minute").val();
		var condition = $("#sub" + subNo + "_condition").val();
		var position = $("#sub" + subNo + "_position").val();
		if (playerOutId > 0 && playerInId > 0 && minute > 0) {
			restorePlannedSubstitution(subNo, playerInId, playerOutId, minute, condition, position);
		}
	}
	cmRenderPlannedSubs();
	
	// pre-selected set piece players (use attr: jQuery .data() casts "0" / empty oddly)
	for (var psi = 0; psi < setPieceSelectIds.length; psi++) {
		var sid = setPieceSelectIds[psi];
		var preSelected = $("#" + sid).attr("data-preselect");
		if (typeof preSelected !== "undefined" && preSelected !== null && preSelected !== "") {
			$("#" + sid).val(String(preSelected));
		}
	}
	$("#penalty_player").on("change", function () {
		var val = $(this).val();
		if ($("#freekickplayer").length) {
			$("#freekickplayer").val(val);
		}
	});

	// ---------- Modern interactions ----------
	$(document).on("change", "#cmPositionFilter", function() {
		cmApplyPositionFilter();
	});
	$(document).on("input", "#cmSquadSearch", function() {
		cmApplyPositionFilter();
	});

	function cmSetImportant(node, property, value) {
		if (node && node.style) {
			node.style.setProperty(property, value, "important");
		}
	}

	function cmForceBlueActionButtons() {
 if (ftgShell) return;
		var $buttons = $(".cm-top-match-form .btn, .cm-formation-strip .btn");
		$buttons.addClass("btn-primary");
		$buttons.each(function() {
			cmSetImportant(this, "color", "#fff");
			cmSetImportant(this, "border-color", "#4f7cff");
			cmSetImportant(this, "background-color", "#244bc4");
			cmSetImportant(this, "background-image", "linear-gradient(180deg, #4168e9 0%, #173aa4 100%)");
			cmSetImportant(this, "box-shadow", "0 8px 20px rgba(18, 61, 180, .24)");
			cmSetImportant(this, "text-shadow", "none");
		});
	}

	function cmForceConfigPaneLayout(key) {
		var $pane = $(".cm-config-pane[data-cm-config-pane=\"" + key + "\"]").first();
		if (!$pane.length) return;

		var pane = $pane.get(0);
		cmSetImportant(pane, "display", key === "spielinfos" ? "flex" : "block");
		cmSetImportant(pane, "position", "relative");
		cmSetImportant(pane, "left", "auto");
		cmSetImportant(pane, "right", "auto");
		cmSetImportant(pane, "top", "auto");
		cmSetImportant(pane, "bottom", "auto");
		cmSetImportant(pane, "transform", "none");
		cmSetImportant(pane, "visibility", "visible");
		cmSetImportant(pane, "opacity", "1");
		cmSetImportant(pane, "height", "auto");
		cmSetImportant(pane, "overflow", "visible");
		cmSetImportant(pane, "box-sizing", "border-box");

		if (key === "taktik" || key === "standards") {
			cmSetImportant(pane, "width", "min(1120px, calc(100% - 40px))");
			cmSetImportant(pane, "max-width", "1120px");
			cmSetImportant(pane, "margin", "0 auto");

			$pane.find(".form-horizontal").each(function() {
				cmSetImportant(this, "display", "block");
				cmSetImportant(this, "position", "relative");
				cmSetImportant(this, "width", "100%");
				cmSetImportant(this, "height", "auto");
				cmSetImportant(this, "visibility", "visible");
				cmSetImportant(this, "opacity", "1");
				cmSetImportant(this, "transform", "none");
			});

			$pane.find(".control-group").each(function() {
				cmSetImportant(this, "display", "flex");
				cmSetImportant(this, "flex-direction", "column");
				cmSetImportant(this, "gap", "8px");
				cmSetImportant(this, "align-items", "center");
				cmSetImportant(this, "justify-content", "center");
				cmSetImportant(this, "position", "relative");
				cmSetImportant(this, "width", "100%");
				cmSetImportant(this, "max-width", "430px");
				cmSetImportant(this, "height", "auto");
				cmSetImportant(this, "min-height", "48px");
				cmSetImportant(this, "margin", "0 auto 22px");
				cmSetImportant(this, "visibility", "visible");
				cmSetImportant(this, "opacity", "1");
				cmSetImportant(this, "transform", "none");
			});

			$pane.find(".control-label").each(function() {
				cmSetImportant(this, "display", "block");
				cmSetImportant(this, "position", "static");
				cmSetImportant(this, "float", "none");
				cmSetImportant(this, "width", "auto");
				cmSetImportant(this, "margin", "0");
				cmSetImportant(this, "text-align", "center");
				cmSetImportant(this, "visibility", "visible");
				cmSetImportant(this, "opacity", "1");
			});

			$pane.find(".controls").each(function() {
				cmSetImportant(this, "display", "block");
				cmSetImportant(this, "position", "static");
				cmSetImportant(this, "float", "none");
				cmSetImportant(this, "width", "100%");
				cmSetImportant(this, "margin", "0");
				cmSetImportant(this, "text-align", "center");
				cmSetImportant(this, "visibility", "visible");
				cmSetImportant(this, "opacity", "1");
			});
		}
	}

	function cmResetConfigPaneLayout(activeKey) {
		$(".cm-config-pane").each(function() {
			var paneKey = ($(this).attr("data-cm-config-pane") || "").toString();
			if (paneKey !== activeKey) {
				cmSetImportant(this, "display", "none");
				this.style.removeProperty("visibility");
				this.style.removeProperty("opacity");
			}
		});
		$(".cm-page-pane").each(function() {
			var paneKey = ($(this).attr("data-cm-page-pane") || "").toString();
			cmSetImportant(this, "display", activeKey === "aufstellung" && paneKey === "aufstellung" ? "block" : "none");
		});
	}

	function cmMountSpielinfos() {
		var $host = $(".cm-spielinfos-host").first();
		var $widgets = $(".cm-lineup-widgets").first();
		if ($host.length && $widgets.length && !$widgets.parent().is($host)) {
			$widgets.appendTo($host);
		}
		if ($host.length) {
			cmSetImportant($host.get(0), "display", "flex");
			cmSetImportant($host.get(0), "justify-content", "center");
			cmSetImportant($host.get(0), "align-items", "flex-start");
			cmSetImportant($host.get(0), "width", "100%");
			cmSetImportant($host.get(0), "margin", "0 auto");
		}
		if ($widgets.length) {
			cmSetImportant($widgets.get(0), "display", "grid");
			cmSetImportant($widgets.get(0), "grid-template-columns", "repeat(3, minmax(260px, 1fr))");
			cmSetImportant($widgets.get(0), "gap", "18px");
			cmSetImportant($widgets.get(0), "width", "min(1380px, 100%)");
			cmSetImportant($widgets.get(0), "max-width", "1380px");
			cmSetImportant($widgets.get(0), "margin", "0 auto");
			cmSetImportant($widgets.get(0), "position", "static");
			cmSetImportant($widgets.get(0), "transform", "none");
		}
	}

	cmMountSpielinfos();
	cmForceBlueActionButtons();

	$(document).on("click", ".cm-config-tab", function(e) {
		e.preventDefault();
		e.stopPropagation();
		var key = ($(this).attr("data-cm-config-tab") || "").toString();
		if (!key) return false;
 if (ftgShell && window.FTGStadium) {window.FTGStadium.tab(key);return false;}
		$(".cm-config-tabs").toggleClass("is-spielinfos", key === "spielinfos");
		$(".cm-config-tab").removeClass("is-active");
		$(this).addClass("is-active");
		$(".cm-config-pane").removeClass("is-active");
		$(".cm-page-pane").removeClass("is-active");
		cmResetConfigPaneLayout(key);
		if (key === "aufstellung") {
			$(".cm-page-pane[data-cm-page-pane=\"aufstellung\"]").addClass("is-active");
		} else {
			$(".cm-config-pane[data-cm-config-pane=\"" + key + "\"]").addClass("is-active");
		}
		if (key === "spielinfos") cmMountSpielinfos();
		if (key !== "aufstellung") {
			cmForceConfigPaneLayout(key);
			window.setTimeout(function() {
				if (key === "spielinfos") cmMountSpielinfos();
				cmForceConfigPaneLayout(key);
			}, 0);
		}
		return false;
	});

	// Select "player out" by clicking on pitch card/position
	$(document).on("click", "." + CSS_CONFIG.PITCH_POSITION, function(e) {
		if (CM.suppressPitchClick) {
			e.preventDefault();
			e.stopImmediatePropagation();
			return false;
		}
		e.stopPropagation();
		var pid = cmNum($(this).data("playerid"), 0);
		if (pid > 0) {
			CM.selectedOutPlayerId = pid;
			$("." + CSS_CONFIG.PITCH_POSITION).css("outline", "");
			$(this).css("outline", "2px solid rgba(255,216,106,.65)");
			cmClosePosMenu();
		} else {
			cmOpenSlotMenu(this, this);
		}
	});

	$(document).on("click", ".cm-slot-switch", function(e) {
		e.preventDefault();
		e.stopPropagation();
		var $slot = $(this).closest("." + CSS_CONFIG.PITCH_POSITION);
		if ($slot.length) cmOpenSlotMenu(this, $slot);
	});

	// Click a bench player in squad table to auto-create a planned substitution (default minute 60)
	$(document).on("click", "#cmSquadTableBody tr.cm-row-main[data-section=\"bench\"], #cmSquadTableBody tr.cm-row-attrs[data-section=\"bench\"]", function(e) {
		if (!CM.selectedOutPlayerId) return;
		e.preventDefault();
		var inId = cmNum($(this).data("playerid"), 0);
		if (!inId) return;

		// find next free sub slot
		var nextSlot = 0;
		for (var s = 1; s <= 5; s++) {
			var outV = cmNum($("#sub" + s + "_out").val(), 0);
			var inV = cmNum($("#sub" + s + "_in").val(), 0);
			if (!outV && !inV) { nextSlot = s; break; }
		}
		if (!nextSlot) return;

		restorePlannedSubstitution(nextSlot, inId, CM.selectedOutPlayerId, 60, "", "");
		CM.selectedOutPlayerId = 0;
	});

	$(document).on("click", ".cm-action-btn[data-action]", function(e) {
		e.preventDefault();
		var action = ($(this).attr("data-action") || "").toString();
		if (action === "wingswap") {
			cmClosePosMenu();
			var wing = ($(this).attr("data-wing") || "").toString();
			var wingPlayerId = cmNum($(this).attr("data-playerid"), 0);
			if (!wingPlayerId) {
				wingPlayerId = cmNum($(this).closest("tr").attr("data-playerid"), 0);
			}
			var adjustDir = ($(this).attr("data-adjustdir") || "").toString();
			if (!adjustDir) adjustDir = wingPlayerId ? cmResolvePositionAdjustDir(wingPlayerId, wing) : "";
			var adjustUrl = adjustDir ? cmGetPositionAdjustUrl(wingPlayerId, adjustDir) : "";
			if (adjustUrl) {
				window.location.href = adjustUrl;
				return;
			}
			cmSwapWingPair(wing);
			return;
		}
		var playerId = cmNum($(this).attr("data-playerid"), 0);
		if (!playerId) return;
		if (action === "lineupmenu") {
			cmOpenPosMenu(this, playerId);
		} else if (action === "bench") {
			cmClosePosMenu();
			var addedToBench = addPlayerToBench(playerId);
			if (!addedToBench) {
				var benchPlayer = cmGetPlayer(playerId);
				if (benchPlayer && benchPlayer.hasClass(CSS_CONFIG.PLAYER_ON_PITCH)) {
					removePlayerFromPitch(playerId);
					addedToBench = addPlayerToBench(playerId, true);
				}
			}
			if (addedToBench) {
				cmSyncHiddenFieldsFromBench();
				cmBuildSquadRows();
				cmRenderPlannedSubs();
			}
		} else if (action === "remove") {
			cmClosePosMenu();
			var p2 = cmGetPlayer(playerId);
			if (!p2) return;
			if (p2.hasClass(CSS_CONFIG.PLAYER_ON_PITCH)) removePlayerFromPitch(playerId);
			else if (p2.hasClass(CSS_CONFIG.PLAYER_ON_BENCH)) removePlayerFromBench(playerId);
		}
	});

	// Position selection menu actions
	$(document).on("click", ".cm-posmenu-item", function(e) {
		if ($(this).hasClass("cm-slotmenu-item")) return;
		e.preventDefault();
		var $m = $(this).closest(".cm-posmenu");
		var pid = cmNum($m.attr("data-playerid"), 0);
		var pos = ($(this).attr("data-pos") || "").toString();
		cmClosePosMenu();
		if (pid && pos) addPlayerToPitch(pid, pos);
	});
	$(document).on("click", ".cm-slotmenu-item", function(e) {
		e.preventDefault();
		var pid = cmNum($(this).attr("data-playerid"), 0);
		var slotIdx = cmNum($(this).attr("data-slotidx"), -1);
		cmClosePosMenu();
		if (pid > 0 && slotIdx >= 0) {
			var $slot = $("." + CSS_CONFIG.PITCH_POSITION).eq(slotIdx);
			if ($slot.length) cmAssignPlayerToSlot(pid, $slot);
		}
	});
	$(document).on("click", "tr.cm-row-bench-empty", function(e) {
		if ($(e.target).closest("a").length) return;
		var bn = cmNum($(this).attr("data-benchno"), 0);
		cmOpenBenchSlotMenu(this, bn, 0);
	});

	$(document).on("click", ".cm-bench-picker", function(e) {
		e.preventDefault();
		e.stopPropagation();
		var bn = cmNum($(this).attr("data-benchno"), 0);
		var cur = cmNum($(this).attr("data-currentpid"), 0);
		cmOpenBenchSlotMenu(this, bn, cur);
	});

	$(document).on("click", ".cm-row-action-toggle", function(e) {
		e.preventDefault();
		e.stopPropagation();
		var $wrap = $(this).closest(".cm-actions-wrap");
		$(".cm-actions-wrap").not($wrap).removeClass("is-open")
			.find(".cm-row-action-toggle").attr("aria-expanded", "false");
		$wrap.toggleClass("is-open");
		$(this).attr("aria-expanded", $wrap.hasClass("is-open") ? "true" : "false");
	});

	$(document).on("click", ".cm-row-action-menu .cm-action-btn", function() {
		$(this).closest(".cm-actions-wrap").removeClass("is-open")
			.find(".cm-row-action-toggle").attr("aria-expanded", "false");
	});

	$(document).on("click", ".cm-benchmenu-item", function(e) {
		e.preventDefault();
		var $m = $(this).closest(".cm-benchmenu");
		var benchNo = cmNum($m.attr("data-benchno"), 0);
		var replacePid = cmNum($m.attr("data-replacepid"), 0);
		var newPid = cmNum($(this).attr("data-playerid"), 0);
		cmClosePosMenu();
		if (benchNo < 1 || newPid < 1) return;
		if (replacePid > 0 && replacePid === newPid) return;
		if (replacePid > 0) {
			removePlayerFromBench(replacePid);
		}
		addPlayerToBench(newPid, false, benchNo);
	});

	$(document).on("click", "." + CSS_CONFIG.BENCH_POSITION + "." + CSS_CONFIG.PITCH_FREE_POSITION + " .benchPlayerInfo", function(e) {
		if ($(e.target).closest("a").length) return;
		var $tr = $(this).closest("." + CSS_CONFIG.BENCH_POSITION);
		if (cmNum($tr.data("playerid"), 0) > 0) return;
		var bn = $("." + CSS_CONFIG.BENCH_POSITION).index($tr) + 1;
		cmOpenBenchSlotMenu(this, bn, 0);
	});

	$(document).on("click", "." + CSS_CONFIG.BENCH_POSITION + " .cm-bench-slot-picker", function(e) {
		e.preventDefault();
		e.stopPropagation();
		var $tr = $(this).closest("." + CSS_CONFIG.BENCH_POSITION);
		var bn = $("." + CSS_CONFIG.BENCH_POSITION).index($tr) + 1;
		var cur = cmNum($tr.data("playerid"), 0);
		cmOpenBenchSlotMenu(this, bn, cur);
	});

	$(document).on("click", function(e) {
		if ($(e.target).closest(".cm-posmenu, .cm-slotmenu, .cm-benchmenu, .cm-row-action-menu, .cm-row-action-toggle, .cm-action-btn[data-action=\"lineupmenu\"], .cm-slot-switch, .cm-bench-picker, .cm-bench-slot-picker, tr.cm-row-bench-empty").length) return;
		cmClosePosMenu();
		$(".cm-actions-wrap").removeClass("is-open")
			.find(".cm-row-action-toggle").attr("aria-expanded", "false");
	});

	// Remove planned sub from modern list
	$(document).on("click", ".cm-remove-sub", function(e) {
		e.preventDefault();
		var subNo = cmNum($(this).data("subno"), 0);
		if (!subNo) return;
		var inId = cmNum($("#sub" + subNo + "_in").val(), 0);
		if (inId > 0) {
			var benchPosition = $("." + CSS_CONFIG.BENCH_POSITION).filter(function() {
				return (parseInt($(this).data("playerid"), 10) === inId);
			});
			if (benchPosition.length && benchPosition.hasClass(CSS_CONFIG.BENCH_ACTIVE_SUBSTITUTION)) {
				removeSubstitution(benchPosition);
				return;
			}
		}
		$("#sub" + subNo + "_out").val("");
		$("#sub" + subNo + "_in").val("");
		$("#sub" + subNo + "_minute").val("");
		$("#sub" + subNo + "_condition").val("");
		$("#sub" + subNo + "_position").val("");
		refreshSubstitutionControlsVisibility();
		cmRenderPlannedSubs();
	});

	$(document).on("change", ".cm-sub-field", function() {
		var subNo = cmNum($(this).attr("data-subno"), 0);
		if (subNo < 1 || subNo > 5) return;
		var field = ($(this).attr("data-field") || "").toString();
		var value = ($(this).val() || "").toString();

		if (field === "out") $("#sub" + subNo + "_out").val(value);
		else if (field === "in") $("#sub" + subNo + "_in").val(value);
		else if (field === "minute") $("#sub" + subNo + "_minute").val(value);
		else if (field === "condition") $("#sub" + subNo + "_condition").val(value);
		else if (field === "position") $("#sub" + subNo + "_position").val(value);

		var outId = cmNum($("#sub" + subNo + "_out").val(), 0);
		var inId = cmNum($("#sub" + subNo + "_in").val(), 0);
		var minute = cmNum($("#sub" + subNo + "_minute").val(), 0);
		var condition = ($("#sub" + subNo + "_condition").val() || "").toString();
		var position = ($("#sub" + subNo + "_position").val() || "").toString();
		if (outId > 0 && inId > 0 && minute > 0) {
			applySubstitutionBenchUi(inId, outId, minute, condition, position);
		}
		refreshSubstitutionControlsVisibility();
		cmRenderPlannedSubs();
	});

	var cmSyncHiddenFieldsFromBench = function() {
		for (var n = 1; n <= 9; n++) {
			$("#bench" + n).val("");
		}
		$("." + CSS_CONFIG.BENCH_POSITION).each(function(idx) {
			var pid = cmNum($(this).data("playerid"), 0);
			if (pid > 0) {
				$("#bench" + (idx + 1)).val(pid);
			}
		});
	};

	$("#formationForm").on("submit", function(event) {
		if ($("#pitch ." + CSS_CONFIG.PITCH_POSITION).length) {
			cmSyncHiddenFieldsFromPitch();
		}
		cmSyncHiddenFieldsFromBench();
 if (ftgShell) {
   var issues = ftgValidate();
   if (issues.length) {event.preventDefault(); window.FTGStadium.notice(issues.join(' '),true);}
 }
	});

 // FTG 2.0 adapter: assignments still go through the existing lineup functions.
 function ftgSlots() {
   return $('#pitch .position').map(function(){return {code:$(this).data('mainposition'),group:$(this).data('position'),id:cmNum($(this).data('playerid'),0)};}).get();
 }
 function ftgFields() {return $('#formationForm').serializeArray();}
 function ftgRestoreFields(fields) {
   fields.forEach(function(f){$('#formationForm [name]').filter(function(){return this.name===f.name;}).val(f.value);});
 }
 function ftgBuildSlots(slots) {
   $('#pitch .position').remove();
   slots.forEach(function(s){
     $('<div/>',{'class':'position freePosition '+s.code.split('.').join(' '),'data-mainposition':s.code,'data-position':s.group,tabindex:0,role:'button','aria-label':'Spieler für '+cmFormatSlot(s.code)+' wählen'}).append($('<div/>',{'class':'positionLabel',text:cmFormatSlot(s.code)})).appendTo('#pitch');
   });
   $('#pitch .position').droppable({disabled:ftgShell.dataset.drag==='0',hoverClass:'playerDropHover',drop:function(e,ui){ftgDrop(ui.draggable.data('playerid'),this);}});
   window.FTGStadium.layoutPitch();
 }
 function ftgDrop(id,slot) {
   if(!ftgShell) return cmAssignPlayerToSlot(id,slot);
   if(ftgShell.dataset.drag==='0')return false;
   var old=cmNum($(slot).data('playerid'),0);
   if(old>0&&old!==cmNum(id,0)) {
     window.FTGStadium.choose('Position bereits belegt','Wie möchtest du '+cmDisplayName(cmGetPlayer(id))+' einsetzen?',[
       ['Tauschen',function(){cmAssignPlayerToSlot(id,slot);}],
       ['Ersetzen',function(){removePlayerFromPitch(old);cmAssignPlayerToSlot(id,slot);}],
       ['Abbrechen',function(){}]
     ]);return false;
   }
   return cmAssignPlayerToSlot(id,slot);
 }
 
 function ftgDropBench(id,slot){
   if(!ftgShell||ftgShell.dataset.drag==='0')return;
   var p=cmGetPlayer(id);if(!p||cmNum(p.data('matchesblocked'),0)>0)return;
   var target=$(slot),old=cmNum(target.data('playerid'),0),targetNo=$('.benchposition').index(target)+1;
   if(old===cmNum(id,0))return;
   function apply(swap){
     var fields=ftgFields(),source=ftgSlots().filter(function(s){return s.id===cmNum(id,0);})[0],sourceBench=$('.benchposition').filter(function(){return cmNum($(this).data('playerid'),0)===cmNum(id,0);}),sourceNo=sourceBench.length?$('.benchposition').index(sourceBench)+1:0;
     ftgBatch=true;
     if(old)removePlayerFromBench(old);
     if(source)removePlayerFromPitch(id);else if(sourceNo)removePlayerFromBench(id);
     addPlayerToBench(id,false,targetNo);
     if(swap&&old){if(source)addPlayerToPitch(old,source.code);else if(sourceNo)addPlayerToBench(old,false,sourceNo);}
     ftgRestoreFields(fields.filter(function(f){return /^sub[1-5]_/.test(f.name);}));
     ftgBatch=false;cmSyncHiddenFieldsFromPitch();cmSyncHiddenFieldsFromBench();cmRefreshAll();
   }
   if(old)window.FTGStadium.choose('Bankplatz bereits belegt','Spieler tauschen oder den bisherigen Bankspieler aus der Auswahl nehmen?',[['Tauschen',function(){apply(true);}],['Ersetzen',function(){apply(false);}],['Abbrechen',function(){}]]);
   else apply(false);
 }

 function ftgValidate() {
   var issues=[],seen={},slots=ftgSlots();
   if(ftgPending)issues.push('Bitte den Formationswechsel zuerst übernehmen oder verwerfen.');
   if(slots.length!==11||slots.some(function(s){return !s.id;}))issues.push('Bitte alle elf Positionen besetzen.');
   slots.forEach(function(s){if(s.id){if(seen[s.id])issues.push('Ein Spieler ist mehrfach aufgestellt.');seen[s.id]=true;var p=cmGetPlayer(s.id);if(!p||cmNum(p.data('matchesblocked'),0)>0)issues.push('Ein aufgestellter Spieler ist nicht verfügbar.');}});
   for(var b=1;b<=9;b++){var id=cmNum($('#bench'+b).val(),0);if(id){if(seen[id])issues.push('Startelf und Ersatzbank enthalten einen Spieler mehrfach.');seen[id]=true;var bp=cmGetPlayer(id);if(!bp||cmNum(bp.data('matchesblocked'),0)>0)issues.push('Ein Bankspieler ist nicht verfügbar.');}}
   for(var n=1;n<=5;n++){
     var vals=['out','in','minute'].map(function(k){return cmNum($('#sub'+n+'_'+k).val(),0);});
     if(vals.some(Boolean)&&(!vals.every(Boolean)||vals[2]>90))issues.push('Wechsel '+n+' ist unvollständig oder hat eine ungültige Minute.');
     if(vals[1]){var entrant=cmGetPlayer(vals[1]);if(entrant&&!entrant.hasClass(CSS_CONFIG.PLAYER_ON_BENCH)&&!entrant.hasClass(CSS_CONFIG.PLAYER_ON_PITCH))issues.push('Wechsel '+n+': Der Einwechselspieler gehört nicht zur Ersatzbank.');}
     if(vals[0]&&vals[1]&&(!cmGetPlayer(vals[0])||!cmGetPlayer(vals[1])))issues.push('Wechsel '+n+' enthält einen nicht verfügbaren Spieler.');
   }
   cmCollectPlannedSubs().forEach(function(s){if(s.issue)issues.push('Wechsel '+s.subNo+': '+s.issue);});
   return issues;
 }
 function ftgApply(slots,fields) {
   ftgBatch=true;
   ftgSlots().forEach(function(s){if(s.id)removePlayerFromPitch(s.id);});
   ftgBuildSlots(slots);
   slots.forEach(function(s){if(s.id)addPlayerToPitch(s.id,s.code);});
   $('.benchposition').each(function(){var id=cmNum($(this).data('playerid'),0);if(id)removePlayerFromBench(id);});
   fields.filter(function(f){return /^bench[1-9]$/.test(f.name)&&cmNum(f.value,0)>0;}).forEach(function(f){addPlayerToBench(cmNum(f.value,0),true,Number(f.name.slice(5)));});
   // Removing starters updates the legacy controls; retain the complete tactical plan.
   ftgRestoreFields(fields);
   $('[data-ftg-sync]').each(function(){var src=$('#'+$(this).data('ftg-sync'));$(this).val(src.val());});
   $('#ftg-offensive-value').text($('#offensive').val()+' %');
   cmSyncHiddenFieldsFromPitch();
   ftgBatch=false;
   cmRefreshAll();
 }
 if(ftgShell && window.FTGStadium) {
   window.FTGLineup={
     validate:ftgValidate,
     sync:function(){cmSyncHiddenFieldsFromPitch();cmSyncHiddenFieldsFromBench();},
     assign:function(id,code){return cmAssignPlayerToSlot(id,cmResolvePitchSlot(code,false).$el);},
     slotMenu:cmOpenSlotMenu,
     refresh:cmRefreshAll,
     preview:function(option){
       if(!option||!option.value)return;
       if(ftgPending){window.FTGStadium.notice('Bitte zuerst die aktuelle Formationsvorschau abschließen.',true);$('#formationPresetSelect').val(ftgPending.option.value);return;}
       var before={slots:ftgSlots(),fields:ftgFields(),preset:$('.js-formation-preset').last().val(),setup:$('.js-formation-setup').last().val()};
       if(option.value===before.preset)return;
       var codes=(option.getAttribute('data-slots')||'').split(',').filter(Boolean);
       if(codes.length!==11){$('#formationPresetSelect').val(before.preset);window.FTGStadium.notice('Diese Formation enthält keine vollständigen Positionsdaten.',true);return;}
       var counts={},occ={};codes.forEach(function(c){c=cmNormalizePosCode(c);counts[c]=(counts[c]||0)+1;});
       var next=codes.map(function(c){c=cmNormalizePosCode(c);var i=occ[c]||0;occ[c]=i+1;var suffix=counts[c]===1?'':counts[c]===2?['leftPos','rightPos'][i]:counts[c]===3?['leftWing','centre','rightWing'][i]:['leftOuterPos','leftPos','rightPos','rightOuterPos','innerPos','extraPos'][i];return {code:c+(suffix?'.'+suffix:''),group:c==='T'?'goaly':['LV','IV','RV'].indexOf(c)>=0?'defense':['LS','MS','RS'].indexOf(c)>=0?'striker':'midfield',id:0};});
       var pool=before.slots.filter(function(s){return s.id>0;}).map(function(s){var p=cmGetPlayer(s.id);return {id:s.id,old:s.code,main:p.data('mainposition'),second:p.data('secondposition'),third:p.data('thirdposition'),strength:cmNum(p.data('strength'),0),blocked:cmNum(p.data('matchesblocked'),0)>0};});
       var result=window.FTGAssignment.solve(pool,next,cmPositionsEquivalent,ftgShell.dataset.auto!=='0');
       next.forEach(function(s,i){s.id=result.ids[i]||0;});
       $('.js-formation-setup').val(option.getAttribute('data-setup'));$('.js-formation-preset').val(option.value);
       var fields=ftgFields();ftgPending={before:before,option:option,result:result,next:next};
       ftgApply(next,fields);
       window.FTGStadium.preview(ftgPending);
     },
     confirm:function(){if(!ftgPending)return;ftgPending=null;window.FTGStadium.endPreview();cmRefreshAll();},
     cancel:function(){if(!ftgPending)return;var before=ftgPending.before;ftgPending=null;ftgApply(before.slots,before.fields);$('.js-formation-setup').val(before.setup);$('.js-formation-preset').val(before.preset);$('#formationPresetSelect').val(before.preset);window.FTGStadium.endPreview();},
     copy:function(){return ftgFields();},
     paste:function(fields){
       // Copy only tactics and standards: normal templates and live slots stay independent.
       fields.filter(function(f){return /^(tactic_|press_|offensive$|tempo$|buildup_risk$|defensive_width$|attacking_width$|attack_focus$|management_|corner_|freekick_|penalty_player$)/.test(f.name);}).forEach(function(f){$('#formationForm [name]').filter(function(){return this.name===f.name;}).val(f.value).trigger('change');});
       $('[data-ftg-sync]').each(function(){var source=$('#'+$(this).data('ftg-sync'));$(this).val(source.val()).trigger('input');});
     }
   };
   $('#formationSetupForm').on('submit.ftg',function(e){
     if(!$('#preselect').val()){e.preventDefault();window.FTGLineup.preview($('#formationPresetSelect option:selected')[0]);return;}
     var setupForm=$(this);setupForm.find('.ftg-carry').remove();
     ftgFields().filter(function(f){return !/^(action|page|id|matchid|nationalteam|reserve|setup|formation_preset|player\d+(_pos)?)$/.test(f.name);}).forEach(function(f){$('<input>',{type:'hidden',name:f.name,value:f.value,'class':'ftg-carry'}).appendTo(setupForm);});
     window.FTGStadium.navigation();
   });
   window.FTGStadium.mount(ftgShell);
   $('.benchposition').droppable('option','drop',function(e,ui){ftgDropBench(ui.draggable.data('playerid'),this);});
   if(ftgShell.dataset.drag==='0'){$('.playerDraggable').draggable('disable');$('.position,.benchposition').droppable('disable');$('#cmSquadTableBody .ui-draggable').draggable('disable');}
   $(document).on('keydown.ftg','#pitch .position',function(e){if(e.key==='Enter'||e.key===' '){e.preventDefault();cmOpenSlotMenu(this,this);}});
   // Initialization has finished; subsequent DOM or form changes are user edits.
   setTimeout(function(){ftgUiReady=true;window.FTGStadium.ready();if(ftgMissing.length)window.FTGStadium.notice(ftgMissing.join(' '),true);},40);
 }

	// Initial render once everything is preloaded
	setTimeout(function() {
		try {
			// Re-render pitch cards for already placed players
			$("." + CSS_CONFIG.PITCH_POSITION).each(function() {
				var pid = cmNum($(this).data("playerid"), 0);
				if (pid > 0) {
					var p = cmGetPlayer(pid);
					if (p) cmRenderPitchCard($(this), p);
				}
			});
			cmRefreshAll();
			cmWireMobileRowExpand();
			cmForceBlueActionButtons();
		} catch (e) {}
	}, 10);

	setTimeout(cmForceBlueActionButtons, 250);
	
});
