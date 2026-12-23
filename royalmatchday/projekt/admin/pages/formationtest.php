<?php
/**
 * Formation Test – Überprüfung aller Formationen
 * Zugriff: Admin → ?site=formationtest
 */
if (!defined('PLAYER_POSITION_GOALY')) define('PLAYER_POSITION_GOALY', 'Torwart');
if (!defined('PLAYER_POSITION_DEFENCE')) define('PLAYER_POSITION_DEFENCE', 'Abwehr');
if (!defined('PLAYER_POSITION_MIDFIELD')) define('PLAYER_POSITION_MIDFIELD', 'Mittelfeld');
if (!defined('PLAYER_POSITION_STRIKER')) define('PLAYER_POSITION_STRIKER', 'Sturm');

if (!$show) {
	$presets = TacticalSystemService::getPresetSetups();

	// 1. Validierung
	$errors = array();
	foreach ($presets as $id => $setup) {
		$p = explode('-', $setup);
		$sum = (int)@$p[0] + (int)@$p[1] + (int)@$p[2] + (int)@$p[3] + (int)@$p[4] + (int)@$p[5];
		if ($sum != 10) {
			$errors[] = "$id: $setup ⇒ Summe $sum (erwartet 10)";
		}
	}

	function mockTeam($setup, $presetId = '') {
		$t = new SimulationTeam(1, 50);
		$t->setup = $setup;
		$t->formationPreset = $presetId;
		$t->tacticDef = 'deep_line';
		$t->pressDef = $t->pressMid = $t->pressAtt = 1;
		return $t;
	}

	$matchups = array(
		array('f424', 'f451', '4-2-4 vs 4-5-1 (offenes Mittelfeld)'),
		array('f433_3', 'f541', '4-3-3(3) offensiv vs 5-4-1 defensiv'),
		array('f442_2', 'f424', '4-4-2(2) defensiv vs 4-2-4 offensiv'),
		array('f451', 'f334', '4-5-1 defensiv vs 3-3-4 riskant'),
		array('f433', 'f433_2', '4-3-3 vs 4-3-3(2) DM-Variante'),
		array('f352', 'f442', '3-5-2 vs 4-4-2 (Dreierkette)'),
		array('f343', 'f433', '3-4-3 vs 4-3-3 (Dreierkette)'),
	);
?>
<h1>Formation Test</h1>
<p class="muted">Überprüfung aller Formationen: Validität, Ratings, Mittelfeld-Matchup.</p>

<h3>1. Validierung</h3>
<?php if (empty($errors)): ?>
<p class="text-success">✓ Alle <?php echo count($presets); ?> Formationen gültig (10 Feldspieler)</p>
<?php else: ?>
<ul class="text-danger"><?php foreach ($errors as $e): ?><li><?php echo escapeOutput($e); ?></li><?php endforeach; ?></ul>
<?php endif; ?>

<h3>2. Mittelfeld-Stärke (DM+ZM+OM) pro Formation</h3>
<table class="table table-bordered table-condensed" style="width: auto;">
<thead><tr><th>MF</th><th>Formationen</th></tr></thead>
<tbody>
<?php
	$byMid = array();
	foreach ($presets as $id => $setup) {
		$mid = TacticalSystemService::midfieldCount($setup);
		$byMid[$mid][] = $id;
	}
	ksort($byMid);
	foreach ($byMid as $count => $ids) {
		echo "<tr><td>$count</td><td>" . escapeOutput(implode(', ', $ids)) . "</td></tr>";
	}
?>
</tbody></table>

<h3>3. Formation Ratings (Off/Def/Con/Risk) + effektive Abwehrkette</h3>
<table class="table table-bordered table-striped table-condensed" style="width: auto;">
<thead><tr><th>Preset</th><th>Setup</th><th>Def-Load</th><th>Off</th><th>Def</th><th>Con</th><th>Risk</th></tr></thead>
<tbody>
<?php foreach ($presets as $id => $setup):
	$r = TacticalSystemService::getFormationRatingsByPreset($id);
	$defLoad = round(TacticalSystemService::defensiveLoad($setup), 2);
	$bt = TacticalSystemService::backThreeStructuralSupport($setup);
	$defLoadNote = ($bt > 0) ? ' <small>(+' . round($bt, 2) . ' 3er)</small>' : '';
	echo "<tr><td>" . escapeOutput($id) . "</td><td><small>" . escapeOutput($setup) . "</small></td>";
	echo "<td>{$defLoad}{$defLoadNote}</td>";
	echo "<td>{$r['offense']}</td><td>{$r['defense']}</td><td>{$r['control']}</td><td>{$r['risk']}</td></tr>";
endforeach; ?>
</tbody></table>

<h3>4. Schlüssel-Matchups</h3>
<table class="table table-bordered table-condensed">
<thead><tr><th>Matchup</th><th>Modifier A</th><th>Modifier B</th><th>MF-Delta A</th><th>Tackle-Bonus B</th><th>Pass-Fail A</th></tr></thead>
<tbody>
<?php foreach ($matchups as $m):
	$tA = mockTeam(TacticalSystemService::setupForPreset($m[0]), $m[0]);
	$tB = mockTeam(TacticalSystemService::setupForPreset($m[1]), $m[1]);
	$modA = TacticalSystemService::formationMatchupModifier($tA, $tB);
	$modB = TacticalSystemService::formationMatchupModifier($tB, $tA);
	$deltaA = TacticalSystemService::midfieldMatchupDelta($tA, $tB);
	$tackleBonus = TacticalSystemService::getMidfieldTackleProbBonus($tA, $tB);
	$passFailA = TacticalSystemService::getMidfieldPassFailBonus($tA, $tB);
	echo "<tr>";
	echo "<td>" . escapeOutput($m[2]) . "</td>";
	echo "<td>" . round($modA, 1) . "</td><td>" . round($modB, 1) . "</td>";
	echo "<td>{$deltaA}</td><td>{$tackleBonus}%</td><td>{$passFailA}%</td>";
	echo "</tr>";
endforeach; ?>
</tbody></table>

<h3>5. Doppelte Setups</h3>
<?php
	$bySetup = array();
	foreach ($presets as $id => $setup) {
		$bySetup[$setup][] = $id;
	}
	$dupes = array_filter($bySetup, function($v) { return count($v) > 1; });
	if (empty($dupes)) {
		echo "<p class=\"text-success\">✓ Keine doppelten Setups</p>";
	} else {
		echo "<ul>";
		foreach ($dupes as $setup => $ids) {
			echo "<li><code>" . escapeOutput($setup) . "</code> von: " . escapeOutput(implode(', ', $ids)) . " (Unterschied nur per Preset-ID)</li>";
		}
		echo "</ul>";
	}
?>

<p class="mt-3"><a href="?site=home" class="btn">← Zurück</a></p>
<?php } ?>
