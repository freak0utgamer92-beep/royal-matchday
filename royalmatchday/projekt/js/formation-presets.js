/******************************************************
 * Formation presets: Dropdown wählt Vorlage, Setup-Form wird per POST
 * abgeschickt (ohne save-formation), Seite lädt mit neuem Spielfeld neu.
 ******************************************************/
$(function () {

	var $presetSelect = $("#formationPresetSelect");
	if (!$presetSelect.length) {
		return;
	}

	var applyFromSelectedOption = function () {
		var $opt = $presetSelect.find("option:selected");
		var presetId = $presetSelect.val() || "";
		var setupStr = $opt.attr("data-setup") || "";
		$(".js-formation-setup").val(setupStr);
		$(".js-formation-preset").val(presetId);
	};

	/**
	 * Gleiches Verhalten wie der Button „Aufstellung“: inneres Setup-Formular
	 * (ohne action=save-formation) per POST absenden.
	 */
	var submitFormationSetupRefresh = function () {
		var setupForm = document.getElementById("formationSetupForm");
		if (!setupForm) {
			return;
		}
		setupForm.submit();
	};

	$presetSelect.on("change", function () {
		if (window.FTGLineup) { window.FTGLineup.preview(this.options[this.selectedIndex]); return; } applyFromSelectedOption();
		submitFormationSetupRefresh();
	});

});
