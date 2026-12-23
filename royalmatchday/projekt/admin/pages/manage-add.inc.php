<?php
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

if (!$showOverview) {
?>
<form action="<?php echo $_SERVER['PHP_SELF']; ?>" method="post" class="form-horizontal ac-entity-form" data-admin-tabbed-form="<?php echo escapeOutput($entity); ?>"<?php
	if ($enableFileUpload) echo " enctype=\"multipart/form-data\"";
?>>
	<input type="hidden" name="show" value="<?php echo $show; ?>">
	<input type="hidden" name="entity" value="<?php echo $entity; ?>">
	<input type="hidden" name="action" value="save">
	<input type="hidden" name="admincenter_csrf" value="<?=acEsc($acCsrf)?>">
	<input type="hidden" name="site" value="<?php echo $site; ?>">

	<fieldset>
    <legend><?= getMessage("manage_add_title") ?></legend>
    <?php if ($entity==='club'): ?><p>Anfangsbudget für neue Profivereine <?= number_format(RmdClubInitialization::budget(),0,',','.') ?> €.</p><?php endif ?>
	<div class="ac-entity-field-grid">

	<?php if (isset($entity) && $entity === 'youthplayer') { ?>
	<div class="alert alert-info mb-3"><?php echo getMessage('youthplayer_tm_create_add_hint'); ?></div>
	<?php } ?>

	<?php
	$playerPaLabelList = null;
	$sponsorSections = array(
		'name' => 'Stammdaten',
		'max_teams' => 'Verfügbarkeit',
		'base_amount' => 'Garantierte Zahlungen',
		'b_sieg' => 'Matchboni',
		'b_meisterschaft' => 'Saisonboni',
		'min_contract_seasons' => 'Vertragsrahmen',
		'negotiation_profile' => 'Verhandlungsprofil'
	);
	if (isset($entity) && ($entity === "player" || $entity === "youthplayer") && class_exists("PlayerAttributeDefinitionService")) {
		$pg = isset($_REQUEST["position"]) ? $_REQUEST["position"] : "Mittelfeld";
		$pm = isset($_REQUEST["position_main"]) ? $_REQUEST["position_main"] : "";
		$playerPaLabelList = PlayerAttributeDefinitionService::getAdminFormLabelsForMain($pm, $pg);
	}
	foreach ($formFields as $fieldId => $fieldInfo) {
		if (isset($entity) && $entity === 'sponsor' && isset($sponsorSections[$fieldId])) {
			echo '<h4 class="mt-4 mb-3 border-bottom pb-2">' . escapeOutput($sponsorSections[$fieldId]) . '</h4>';
		}
		$fieldValue = null;
		if (isset($_REQUEST[$fieldId])) {
			$fieldValue = $_REQUEST[$fieldId];

			// use default value only if no data has been submitted, since page could be re-rendered after a validation error
		} else if (!count($_POST) && strlen($fieldInfo["default"])) {
			$fieldValue = $fieldInfo["default"];
		}
		$labelOv = null;
		if ($playerPaLabelList !== null && preg_match("/^pa_([1-8])$/", $fieldId, $pmch)) {
			$idx = (int) $pmch[1] - 1;
			if (isset($playerPaLabelList[$idx])) {
				$labelOv = $playerPaLabelList[$idx];
			}
		}
		echo FormBuilder::createFormGroup($i18n, $fieldId, $fieldInfo, $fieldValue, $labelPrefix, $labelOv);
	}
	?>
	</div>
	</fieldset>
	<?php include __DIR__ . '/manage-player-playstyles-fields.inc.php'; ?>
	<?php if (isset($entity) && $entity === 'youthplayer') { include __DIR__ . '/manage-youthplayer-global-attrs.inc.php'; } ?>
	<div class="form-actions ac-form-actions">
		<input type="submit" class="btn btn-primary" accesskey="s" title="Alt + s" value="<?php echo getMessage("button_save"); ?>">
		<a class="btn btn-secondary" href="?site=<?php echo $site; ?>&entity=<?php echo $entity; ?>"><?php echo getMessage("button_cancel"); ?></a>
	</div>

<?php
if (isset($entity) && ($entity === "player" || $entity === "youthplayer") && class_exists("PlayerAttributeDefinitionService")) {
	$paMapJson = json_encode(PlayerAttributeDefinitionService::getAdminFormLabelsMapForJson(), JSON_UNESCAPED_UNICODE);
	$paDefJson = PlayerAttributeDefinitionService::getDefaultMainPositionJsonForAdmin();
?>
<script>
(function(){
	var MAP = <?php echo $paMapJson; ?>;
	var DEF = <?php echo $paDefJson; ?>;
	var GROUP_ALLOWED = {
		'Torwart': ['T'],
		'Abwehr': ['LV', 'IV', 'RV'],
		'Mittelfeld': ['LM', 'RM', 'DM', 'OM', 'ZM'],
		'Sturm': ['LS', 'RS', 'MS']
	};
	function effectiveMain() {
		var pmEl = document.querySelector('select[name="position_main"]');
		var pgEl = document.querySelector('select[name="position"]');
		var m = (pmEl && pmEl.value) ? String(pmEl.value).replace(/^\s+|\s+$/g, '') : '';
		var g = (pgEl && pgEl.value) ? String(pgEl.value).replace(/^\s+|\s+$/g, '') : '';
		if (m && g && GROUP_ALLOWED[g] && GROUP_ALLOWED[g].indexOf(m) < 0) {
			m = '';
		}
		if (!m && g && DEF && typeof DEF === 'object' && DEF[g]) {
			m = DEF[g];
		}
		return (m && MAP[m]) ? m : 'ZM';
	}
	function applyPaLabels() {
		var m = effectiveMain();
		var labels = MAP[m] || MAP['ZM'];
		for (var i = 1; i <= 8; i++) {
			var lb = document.querySelector('label[for="pa_' + i + '"]');
			if (lb && labels[i - 1]) {
				lb.textContent = labels[i - 1];
			}
		}
		if (typeof window._owsAdminRefillPlaystyles === 'function') {
			window._owsAdminRefillPlaystyles();
		}
	}
	document.addEventListener('DOMContentLoaded', function() {
		var pmEl = document.querySelector('select[name="position_main"]');
		var pgEl = document.querySelector('select[name="position"]');
		if (pmEl) {
			pmEl.addEventListener('change', applyPaLabels);
		}
		if (pgEl) {
			pgEl.addEventListener('change', applyPaLabels);
		}
		applyPaLabels();
	});
})();
</script>
<?php } ?>

</form>
<?php
}
?>
