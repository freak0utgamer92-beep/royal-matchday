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

$columns = "*";
$whereCondition = "id = %d";
$result = $db->querySelect($columns, $dbTable, $whereCondition, $id, 1);
$row = $result->fetch_array();
if (!$row) {
	throw new Exception("Invalid URL - Item does not exist.");
}
$result->free();

?>
<?php
$entityMedia=AdminCenterWorkspace::recordMedia($entity);
$entityImage=$entityMedia?AdminCenterWorkspace::recordMediaUrl($entityMedia,$row[$entityMedia[0]]??''):'';
$entityName=$row['name']??$row['titel']??$row['title']??$row['nick']??getMessage('manage_edit_title');
if($entity==='player'||$entity==='youthplayer') $entityName=trim(($row['vorname']??'').' '.($row['nachname']??''));
$entityLeague='';
if ($entity==='club' && !empty($row['liga_id'])) {
 $leagueResult=$db->querySelect('name','liga','id = %d',(int)$row['liga_id'],1);
 $entityLeague=(string)($leagueResult->fetch_assoc()['name']??'');
 $leagueResult->free();
}
?>
<section class="ac-settings-card ac-object-heading">
 <?php if($entityImage!==''): ?><img src="<?=acEsc($entityImage)?>" alt="">
 <?php elseif($entityMedia): ?><span class="ac-club-fallback"><?=acIcon($entityMedia[2])?></span><?php endif; ?>
 <div><h1 data-admin-record-title><?=acEsc($entityName)?></h1>
 <p><?=$entityLeague!==''?acEsc($entityLeague).' · ':''?>Datensatz-ID <?= (int)$row['id'] ?></p>
 <?php if ($entity==='users' && !empty($admin['r_admin'])): ?>
     <p><a href="#teamcenter-rollen">Ränge und TeamCenter-Rollen</a> ·
     <a href="?site=rmd-admin-notes&amp;target=user&amp;target_id=<?=(int)$row['id']?>">Admin-Notizen</a></p>
 <?php endif; ?>
 <?php if (!empty($admin['r_admin']) && in_array($entity,['club','player','league','season'],true)): ?>
     <p><a href="?site=rmd-admin-notes&amp;target=<?=acEsc($entity)?>&amp;target_id=<?=(int)$row['id']?>">Admin-Notizen</a></p>
 <?php endif; ?>
 <?php if (!empty($admin['r_admin']) && in_array($entity,['player','youthplayer','club'],true)): ?>
     <p><a href="?site=player-data-engine&amp;view=<?=$entity==='club'?'clubs&amp;club=':'pool&amp;scope='.acEsc($entity).'&amp;player='?><?=(int)$row['id']?>">Datenquellen &amp; Import</a></p>
 <?php endif; ?>
 <?php if($entity==='club' && isset($row['status'])): ?>
 <span class="ac-status<?=!empty($row['status'])?' is-active':''?>"><?=acIcon(!empty($row['status'])?'check':'info')?> <?=!empty($row['status'])?'Aktiver Verein':'Gesperrter Verein'?></span>
 <?php endif; ?></div>
</section>
<?php if (!empty($admin['r_admin']) && empty($admin['r_demo']) && in_array($entity,['player','youthplayer'],true)): ?>
<?php
$generation=AttributeGenerationService::metadata($row);
$development=json_decode((string)($row[GamePlayerDevelopmentService::STATE]??''),true)?:[];
$reference=$development['fm_reference']??[];
?>
<details class="ac-settings-card">
    <summary>Attributherkunft und Generierung</summary>
    <p>FMInside-Ausgangsstärke <?=acEsc($reference['strength']??$row['fminside_rating']??'—')?>
        · RMD-Stärke <?=acEsc($row['w_staerke']??$row['strength']??'—')?>
        · FMInside-Potenzial <?=acEsc($reference['potential_max']??$row['fminside_potential']??'—')?>
        · RMD-Potenzial <?=acEsc($row['potenzial']??'—')?></p>
    <?php if (!empty($generation['generated_at'])): ?>
        <p>Version <?=acEsc($generation['version'])?> · <?=acEsc($generation['role_label'])?> · <?=acEsc(date('d.m.Y H:i',$generation['generated_at']))?></p>
    <?php endif; ?>
    <?php if (!empty($development['attribute_generation_issue'])): $issue=$development['attribute_generation_issue']; ?>
      <p class="alert alert-warning">Attributkonflikt im letzten Import · Zielstärke <?= (int)$issue['target'] ?> · berechnet <?= (int)$issue['score'] ?></p>
    <?php endif; ?>
    <?php if (!empty($generation['origins'])): ?>
        <ul><?php foreach ($generation['origins'] as $field=>$origin): ?>
            <li><?=acEsc(str_starts_with($field,'ga_')?PlayerGlobalAttributeService::getAttributeLabelDe(substr($field,3)):$field)?>
                · <?=acEsc($row[$field]??'—')?> · <?=acEsc($origin)?><?=in_array($field,$generation['locks']??[],true)?' · gesperrt':''?></li>
        <?php endforeach; ?></ul>
    <?php endif; ?>
    <p><a href="?site=teamsgenerator&amp;ag_club=<?=(int)($row[$entity==='youthplayer'?'team_id':'verein_id']??0)?>#tg-tab-attributes">Verein im Attributgenerator öffnen</a></p>
</details>
<?php endif; ?>
<?php if ($entity==='club' && !empty($row['id']) && empty($admin['r_demo']) && ClubProtectionService::ready($db)):
    $protectionClubId=(int)$row['id'];
    require __DIR__.'/../includes/club-protection-summary.php';
endif ?>
<form action="<?php echo $_SERVER['PHP_SELF']; ?>#item<?php echo $row["id"]; ?>" method="post" class="form-horizontal ac-entity-form" data-admin-tabbed-form="<?php echo escapeOutput($entity); ?>"<?php
	if ($enableFileUpload) echo " enctype=\"multipart/form-data\"";
?>>
	<input type="hidden" name="show" value="<?php echo $show; ?>">
	<input type="hidden" name="entity" value="<?php echo $entity; ?>">
	<input type="hidden" name="action" value="save">
	<input type="hidden" name="admincenter_csrf" value="<?=acEsc($acCsrf)?>">
	<input type="hidden" name="id" value="<?php echo $id; ?>">
	<input type="hidden" name="site" value="<?php echo $site; ?>">
	<?php
	if (isset($_REQUEST["page"])) {
	?>
	<input type="hidden" name="page" value="<?php echo escapeOutput($_REQUEST["page"]); ?>">
	<?php
	}
	?>
	<fieldset>
    <legend><?php echo getMessage("manage_edit_title"); ?></legend>
    <?php $cupRewardId=0;
    if ($entity==='cup' && RmdCompetitionRewards::ready($db)) {
        $cupRewardId=(int)(RmdSpotlightService::query($db,"SELECT id FROM competition_config
            WHERE competition_type='national_cup' AND display_name=? AND competitioncore_rules IS NOT NULL LIMIT 1",[$row['name']])[0]['id']??0);
    }
    if ($cupRewardId): ?>
        <p><a href="?site=competition-management&amp;view=prizes&amp;reward_config=<?= $cupRewardId ?>">Teilnahme-, Runden- und Siegerprämien verwalten</a></p>
    <?php endif ?>
    <?php if ($entity==='league' && empty($row['is_reserve'])):
        $profile=CompetitionCoreConfiguration::startLeague($row);
        $clubs=(int)(RmdSpotlightService::query($db,"SELECT COUNT(*) AS teams FROM verein WHERE liga_id=? AND status=1
            AND nationalteam<>'1' AND is_reserve=0",[(int)$id])[0]['teams']??0);
        $mode=LeagueVisibilityService::normalizeMode($row['visibility_mode']??null);
        $target=(int)($row['target_clubs']??$profile['clubs']??0);
        $full=LeagueVisibilityService::normalizeSimulationDepth($row['simulation_depth']??null)==='full';
    ?>
        <div class="ac-settings-card">
            <h2>Ligabetrieb</h2>
            <p><?= $clubs ?> aktive Profivereine<?= $target?' · '.$target.' Plätze in der Startstruktur':'' ?>.
                <?= $mode==='active'?'Vereinsvergabe geöffnet.':($mode==='background'?'Ligaspiele sind ausschließlich intern einsehbar.':'Ligabetrieb deaktiviert.') ?>
                <?= $profile && $profile['closed']?'Geschlossenes Ligasystem mit 0 Aufsteigern und 0 Absteigern.':'' ?></p>
            <?php if ($mode==='background' && $full): ?><p>Diese Liga läuft mit der regulären Match-Engine. Spielereignisse, Statistiken und Zuschauerabrechnung werden vollständig verarbeitet.</p><?php endif ?>
            <?php if (!empty($admin['r_admin']) && empty($admin['r_demo']) && RmdCompetitionTimes::ready($db)):
                $kickoff=RmdSpotlightService::query($db,'SELECT rmd_kickoff_time FROM liga WHERE id=?',[(int)$id])[0]['rmd_kickoff_time']??null; ?>
                <p>Standard-Spielzeit <?= $kickoff?escapeOutput($kickoff).' Uhr (Europe/Berlin)':'noch offen' ?>.
                    <a href="?site=rmd-standard-times#standard-times-league-<?= (int)$id ?>">Standard-Spielzeit bearbeiten</a></p>
            <?php endif ?>
        </div>
    <?php endif ?>
	<div class="ac-entity-field-grid">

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
		$pg = isset($row["position"]) ? $row["position"] : "Mittelfeld";
		$pm = isset($row["position_main"]) ? $row["position_main"] : "";
		if (isset($_REQUEST["position"]) && strlen(trim((string) $_REQUEST["position"]))) {
			$pg = $_REQUEST["position"];
		}
		if (array_key_exists("position_main", $_REQUEST)) {
			$pm = $_REQUEST["position_main"];
		}
		$playerPaLabelList = PlayerAttributeDefinitionService::getAdminFormLabelsForMain($pm, $pg);
	}
	foreach ($formFields as $fieldId => $fieldInfo) {
        if ($cupRewardId && in_array($fieldId,['winner_award','second_award','perround_award'],true)) continue;
		if (isset($entity) && $entity === 'sponsor' && isset($sponsorSections[$fieldId])) {
			echo '<h4 class="mt-4 mb-3 border-bottom pb-2">' . escapeOutput($sponsorSections[$fieldId]) . '</h4>';
		}
		$fieldValue = ($action == "save" && isset($_POST[$fieldId])) ? $_POST[$fieldId] : $row[$fieldId];
		$labelOv = $entity==='club' && $fieldId==='user_id'?'Zugewiesener Manager':null;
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
	<?php include __DIR__ . '/manage-league-halloffame-icons.inc.php'; ?>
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
if ($entity === 'users' && !empty($admin['r_admin'])) {
    include __DIR__.'/rmd-team-roles.php';
}
}
?>
