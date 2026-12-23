<?php
if (empty($admin['r_admin']) && empty($admin['r_spiele'])) { throw new Exception($i18n->getMessage('error_access_denied')); }

$fields = array(
	'intcomp_start_season_seq' => array('label'=>'Internationale Wettbewerbe ab Saison-Nr.','type'=>'number','default'=>2),
	'intcomp_league_phase_matchdays' => array('label'=>'Gewünschte Ligaphasen-Spieltage (automatisch angepasst)','type'=>'number','default'=>8),
	'intcomp_avoid_same_league' => array('label'=>'Gleiche Liga in Ligaphase vermeiden','type'=>'boolean','default'=>1),
	'intcomp_ko_two_legs' => array('label'=>'KO-Runden mit Hin- und Rückspiel (außer Finale)','type'=>'boolean','default'=>1),
	'intcomp_cl_pool_income' => array('label'=>'CL Saisonpool-Einnahme (UEFA)','type'=>'number','default'=>500000000),
	'intcomp_el_pool_income' => array('label'=>'EL Saisonpool-Einnahme (UEFA)','type'=>'number','default'=>200000000),
	'intcomp_ecl_pool_income' => array('label'=>'Conference-League Saisonpool-Einnahme (UEFA)','type'=>'number','default'=>120000000),
	'intcomp_fifa_global_income' => array('label'=>'FIFA globale Saisoneinnahme','type'=>'number','default'=>1000000000),
	'intcomp_uefa_to_fifa_percent' => array('label'=>'Anteil UEFA an FIFA (%)','type'=>'number','default'=>7)
);
$notice = '';
if (isset($_POST['save_intcomp_settings']) && empty($admin['r_demo'])) {
	$new = array();
	foreach ($fields as $key=>$field) {
		$new[$key] = $field['type']==='boolean' ? (isset($_POST[$key]) ? 1 : 0) : max(0,(int)($_POST[$key] ?? $field['default']));
	}
	global $conf;
	ConfigFileWriter::getInstance($conf)->saveSettings($new);
	foreach($new as $k=>$v) $conf[$k]=$v;
	$notice='Einstellungen gespeichert.';
}

echo '<h1>Internationale Wettbewerbe – Einstellungen</h1>';
if (RmdCompetitionRewards::ready($db)) echo '<p><a href="?site=competition-management&amp;view=prizes&amp;type=International">Internationale Preisgelder und Prämien verwalten</a></p>';
echo '<p>Die feste Startplatzverteilung steht unter <a href="?site=competition-management&amp;view=qualification">Internationale Qualifikation</a>.</p>';
if ($notice !== '') echo '<div class="alert alert-success"><strong>'.escapeOutput($notice).'</strong></div>';
echo '<form method="post" class="form-horizontal"><fieldset><legend>Saisonstart, Turnierformat und Finanzpools</legend>';
foreach($fields as $key=>$field){$value=getConfig($key,$field['default']); echo '<div class="control-group"><label class="control-label" for="'.$key.'">'.escapeOutput($field['label']).'</label><div class="controls">'; if($field['type']==='boolean'){echo '<label class="checkbox"><input type="checkbox" id="'.$key.'" name="'.$key.'" value="1" '.((int)$value===1?'checked="checked"':'').'></label>';}else{echo '<input class="form-control" type="number" min="0" id="'.$key.'" name="'.$key.'" value="'.(int)$value.'">';} echo '</div></div>';}
echo '<div class="form-actions"><button class="btn btn-primary" type="submit" name="save_intcomp_settings" value="1">Speichern</button></div></fieldset></form>';
