<?php
/** Tabbed administration for Youth Academy 2.0. */
if (empty($admin) || (empty($admin['r_admin']) && empty($admin['r_demo']))) {
	throw new Exception(getMessage('error_access_denied'));
}

$tabs = array(
	'general' => array('label' => 'Allgemein', 'fields' => array(
		'youth_dev_enabled' => array('Jugendentwicklung aktivieren', 'bool', 1),
		'youth_dev_match_cap' => array('Max. Entwicklungsfortschritt pro Spiel', 'number', 3, 0, 100),
		'youth_dev_season_cap' => array('Max. Entwicklungsfortschritt pro Saison', 'number', 8, 0, 100),
		'youth_dev_min_minutes_for_gain' => array('Mindestminuten für Entwicklung', 'number', 15, 0, 90),
		'youth_dev_no_play_penalty' => array('Malus ohne Einsatz', 'number', -1, -20, 0),
		'youth_dev_softcap_from_strength' => array('Softcap ab Stärke', 'number', 70, 1, 100),
		'youth_dev_softcap_factor_pct' => array('Softcap-Faktor (%)', 'number', 70, 0, 100),
		'youth_academy_weight_talent' => array('Gewichtung Talent (%)', 'number', 20, 0, 100),
		'youth_academy_weight_potential' => array('Gewichtung Potential (%)', 'number', 20, 0, 100),
		'youth_academy_weight_performance' => array('Gewichtung Spielleistung (%)', 'number', 15, 0, 100),
		'youth_academy_weight_training' => array('Gewichtung Trainingsfortschritt (%)', 'number', 15, 0, 100),
		'youth_academy_weight_match' => array('Gewichtung Akademiespiele (%)', 'number', 10, 0, 100),
		'youth_academy_weight_random' => array('Gewichtung Zufall (%)', 'number', 5, 0, 100),
		'youth_academy_weight_trainer' => array('Gewichtung Trainerqualität (%)', 'number', 10, 0, 100),
		'youth_academy_weight_director' => array('Gewichtung Jugendleiter (%)', 'number', 5, 0, 100)
	)),
	'talent' => array('label' => 'Talent', 'fields' => array(
		'youth_academy_talent_enabled' => array('Talent-System aktivieren', 'bool', 1),
		'youth_academy_talent_1_pct' => array('Talent 1 Wahrscheinlichkeit (%)', 'number', 20, 0, 100),
		'youth_academy_talent_2_pct' => array('Talent 2 Wahrscheinlichkeit (%)', 'number', 35, 0, 100),
		'youth_academy_talent_3_pct' => array('Talent 3 Wahrscheinlichkeit (%)', 'number', 29, 0, 100),
		'youth_academy_talent_4_pct' => array('Talent 4 Wahrscheinlichkeit (%)', 'number', 12, 0, 100),
		'youth_academy_talent_5_pct' => array('Talent 5 Wahrscheinlichkeit (%)', 'number', 4, 0, 100),
		'youth_academy_wonderkid_pct' => array('Wunderkind-Chance (%)', 'number', 1, 0, 100),
		'youth_academy_wonderkid_boost' => array('Maximaler Potential-Boost', 'number', 10, 0, 30),
		'youth_academy_jump_pct' => array('Chance Entwicklungssprung (%)', 'number', 5, 0, 100),
		'youth_academy_stagnation_pct' => array('Chance Entwicklungsstagnation (%)', 'number', 10, 0, 100),
		'youth_academy_decline_pct' => array('Chance Entwicklungseinbruch (%)', 'number', 3, 0, 100)
	)),
	'potential' => array('label' => 'Potential', 'fields' => array(
		'youth_academy_potential_enabled' => array('Potential-System aktivieren', 'bool', 1),
		'youth_academy_potential_min' => array('Minimales Potential', 'number', 45, 1, 100),
		'youth_academy_potential_max' => array('Maximales Potential', 'number', 95, 1, 100),
		'youth_academy_potential_loss' => array('Potentialverlust möglich', 'bool', 1),
		'youth_academy_potential_gain' => array('Potentialgewinn möglich', 'bool', 1),
		'youth_academy_potential_change_season' => array('Potentialänderung pro Saison', 'number', 2, 0, 20),
		'youth_academy_potential_loss_max' => array('Maximaler Potentialverlust', 'number', 5, 0, 30),
		'youth_academy_potential_gain_max' => array('Maximaler Potentialgewinn', 'number', 3, 0, 30)
	)),
	'academy' => array('label' => 'Jugendakademie', 'fields' => array(
		'youth_academy_enabled' => array('Jugendakademie aktivieren', 'bool', 1),
		'youth_camp_enabled' => array('Scoutingstandorte aktivieren', 'bool', 1),
		'youth_academy_max_level' => array('Maximale Akademiestufe', 'number', 3, 1, 3),
		'youth_academy_max_locations' => array('Maximale Scoutingstandorte', 'number', 5, 1, 20),
		'youth_academy_capacity_level1' => array('Akademieplätze Stufe 1', 'number', 14, 1, 100),
		'youth_academy_capacity_level2' => array('Akademieplätze Stufe 2', 'number', 20, 1, 100),
		'youth_academy_capacity_level3' => array('Akademieplätze Stufe 3', 'number', 26, 1, 100),
		'youth_academy_player_daily_cost' => array('Unterhalt pro Akademiespieler / Tag', 'number', 1500, 0, 10000000),
		'youth_academy_level2_cost' => array('Ausbaukosten Stufe 2', 'number', 3000000, 0, 999999999),
		'youth_academy_level3_cost' => array('Ausbaukosten Stufe 3', 'number', 8000000, 0, 999999999),
		'youth_camp_build_days' => array('Bauzeit neuer Standort (Tage)', 'number', 14, 0, 365),
		'youth_camp_generate_days' => array('Scoutingintervall (Tage)', 'number', 7, 1, 365),
		'youth_camp_offer_days' => array('Talent-Angebotsdauer (Tage)', 'number', 28, 1, 365),
		'youth_academy_observation_slots' => array('Maximale Beobachtungsliste', 'number', 5, 0, 100)
	)),
	'scouting' => array('label' => 'Scouting', 'fields' => array(
		'youth_scouting_enabled' => array('Scouting aktivieren', 'bool', 1),
		'youth_academy_scout_max_orders' => array('Maximale Suchaufträge', 'number', 3, 1, 20),
		'youth_scouting_days_short' => array('Suchdauer Kurz (Tage)', 'number', 3, 0, 30),
		'youth_scouting_days_medium' => array('Suchdauer Normal (Tage)', 'number', 7, 0, 45),
		'youth_scouting_days_long' => array('Suchdauer Lang (Tage)', 'number', 14, 0, 60),
		'youth_scouting_days_intensive' => array('Suchdauer Intensiv (Tage)', 'number', 21, 0, 90),
		'youth_academy_scout_cost' => array('Suchkosten', 'number', 250000, 0, 999999999),
		'youth_academy_scout_random' => array('Zufallssuche erlauben', 'bool', 1),
		'youth_academy_scout_goalkeeper' => array('Torwartsuche erlauben', 'bool', 1),
		'youth_academy_scout_defense' => array('Abwehrsuche erlauben', 'bool', 1),
		'youth_academy_scout_midfield' => array('Mittelfeldsuche erlauben', 'bool', 1),
		'youth_academy_scout_attack' => array('Sturmsuche erlauben', 'bool', 1),
		'youth_scouting_region_bonus_pct' => array('Standortbonus (%)', 'number', 6, 0, 100),
		'youth_academy_scout_quality_bonus' => array('Scoutqualitätsbonus (%)', 'number', 15, 0, 100)
	)),
	'matches' => array('label' => 'Akademiespiele', 'fields' => array(
		'youth_academy_matches_enabled' => array('Akademiespiele aktivieren', 'bool', 1),
		'youth_academy_matches_per_week' => array('Spiele pro Woche', 'number', 1, 0, 7),
		'youth_academy_match_min_players' => array('Mindestspieler', 'number', 7, 1, 26),
		'youth_academy_match_ai_fill' => array('Fehlende Spieler durch KI ergänzen', 'bool', 1),
		'youth_academy_match_development_bonus' => array('Entwicklungsbonus (%)', 'number', 15, 0, 100),
		'youth_academy_match_experience_bonus' => array('Erfahrungsbonus (%)', 'number', 10, 0, 100),
		'youth_academy_match_form_bonus' => array('Formbonus (%)', 'number', 5, 0, 100),
		'youth_academy_match_home_bonus' => array('Heimbonus (%)', 'number', 2, 0, 100),
		'youth_academy_match_away_bonus' => array('Auswärtsbonus (%)', 'number', 2, 0, 100)
	)),
	'development' => array('label' => 'Entwicklung', 'fields' => array(
		'youth_academy_progress_enabled' => array('Trainingsfortschritt aktivieren', 'bool', 1),
		'youth_academy_progress_base' => array('Grundfortschritt pro Zyklus', 'number', 1, 0, 100),
		'youth_academy_progress_max' => array('Maximaler Fortschritt pro Zyklus', 'number', 8, 0, 100),
		'youth_academy_progress_age_bonus' => array('Altersbonus (%)', 'number', 20, 0, 100),
		'youth_academy_progress_talent_bonus' => array('Talentbonus (%)', 'number', 25, 0, 100),
		'youth_academy_progress_potential_bonus' => array('Potentialbonus (%)', 'number', 15, 0, 100),
		'youth_academy_progress_trainer_bonus' => array('Trainerbonus (%)', 'number', 20, 0, 100),
		'youth_academy_progress_match_bonus' => array('Akademiespielbonus (%)', 'number', 15, 0, 100),
		'youth_academy_progress_training_bonus' => array('Trainingsbonus (%)', 'number', 10, 0, 100),
		'youth_academy_progress_no_training' => array('Malus ohne Training (%)', 'number', 5, 0, 100),
		'youth_academy_trainer_influence' => array('Einfluss Jugendtrainer (%)', 'number', 100, 0, 200),
		'youth_academy_trainer_position_bonus' => array('Trainerbonus Positionsausbildung (%)', 'number', 20, 0, 100),
		'youth_academy_trainer_assessment' => array('Trainer Potentialeinschätzung (%)', 'number', 15, 0, 100),
		'youth_academy_director_influence' => array('Einfluss Jugendleiter (%)', 'number', 100, 0, 200),
		'youth_academy_director_scout_bonus' => array('Jugendleiter Scoutqualität (%)', 'number', 20, 0, 100),
		'youth_academy_director_interval_bonus' => array('Jugendleiter Scoutingintervall (%)', 'number', 10, 0, 100)
	)),
	'positions' => array('label' => 'Positionsausbildung', 'fields' => array(
		'youth_academy_position_enabled' => array('Positionsausbildung aktivieren', 'bool', 1),
		'youth_academy_position_max_active' => array('Maximale gleichzeitige Ausbildungen', 'number', 5, 1, 100),
		'youth_academy_position_base_days' => array('Grunddauer (Tage)', 'number', 180, 1, 1000),
		'youth_academy_position_talent_bonus' => array('Talentbonus (%)', 'number', 20, 0, 100),
		'youth_academy_position_trainer_bonus' => array('Trainerbonus (%)', 'number', 20, 0, 100),
		'youth_academy_position_director_bonus' => array('Jugendleiterbonus (%)', 'number', 5, 0, 100),
		'youth_academy_position_abort_loss' => array('Fortschrittsverlust bei Wechsel (%)', 'number', 25, 0, 100),
		'youth_academy_position_max_secondary' => array('Maximale Nebenpositionen', 'number', 2, 0, 5),
		'youth_academy_position_unrealistic' => array('Ungeeignete Positionswechsel erlauben', 'bool', 0)
	)),
	'transitions' => array('label' => 'Übergänge', 'fields' => array(
		'youth_academy_min_age_youth' => array('Mindestalter Jugend', 'number', 15, 14, 21),
		'youth_academy_min_age_reserve' => array('Mindestalter Reserve', 'number', 17, 14, 23),
		'youth_academy_season_check' => array('Automatische Saisonprüfung', 'bool', 1),
		'youth_academy_auto_recommend' => array('Automatische Empfehlung', 'bool', 1),
		'youth_academy_readiness_youth' => array('Reifegrad für Jugend', 'number', 60, 0, 100),
		'youth_academy_readiness_reserve' => array('Reifegrad für Reserve', 'number', 80, 0, 100),
		'youth_academy_auto_transition' => array('Automatischer Saisonwechsel', 'bool', 0),
		'youth_academy_max_age' => array('Maximales Akademiealter', 'number', 18, 15, 23),
		'youth_academy_max_seasons' => array('Maximale Akademiedauer (Saisons)', 'number', 3, 1, 10)
	)),
	'attributes' => array('label' => 'Stärkesystem', 'fields' => array(
		'youth_academy_attributes_enabled' => array('Attributentwicklung aktivieren', 'bool', 1),
		'youth_academy_attribute_max_rise' => array('Maximaler Attributanstieg pro Zyklus', 'number', 1, 0, 10),
		'youth_academy_attribute_offense_weight' => array('Gewichtung Offensive (%)', 'number', 20, 0, 100),
		'youth_academy_attribute_defense_weight' => array('Gewichtung Defensive (%)', 'number', 20, 0, 100),
		'youth_academy_attribute_mental_weight' => array('Gewichtung Mental (%)', 'number', 20, 0, 100),
		'youth_academy_attribute_athletic_weight' => array('Gewichtung Athletik (%)', 'number', 20, 0, 100),
		'youth_academy_attribute_goalkeeper_weight' => array('Gewichtung Torwart (%)', 'number', 20, 0, 100),
		'youth_academy_attribute_position_influence' => array('Positionseinfluss (%)', 'number', 100, 0, 200),
		'youth_academy_attribute_out_of_position' => array('Positionsfremd-Malus (%)', 'number', 25, 0, 100)
	))
);

function yaAdminValue($id, $field, $conf) {
	return array_key_exists($id, $conf) ? $conf[$id] : $field[2];
}

$errors = array();
$saved = false;
if (!empty($_POST['ya_save'])) {
	if (!empty($admin['r_demo'])) {
		$errors[] = getMessage('validationerror_no_changes_as_demo');
	} else {
		$values = array();
		foreach ($tabs as $tab) foreach ($tab['fields'] as $id => $field) {
			if ($field[1] === 'bool') $values[$id] = isset($_POST[$id]) ? '1' : '0';
			else {
				$value = isset($_POST[$id]) ? (int) $_POST[$id] : (int) $field[2];
				if (isset($field[3]) && $value < $field[3]) $errors[] = $field[0] . ': Mindestwert ' . $field[3];
				if (isset($field[4]) && $value > $field[4]) $errors[] = $field[0] . ': Höchstwert ' . $field[4];
				$values[$id] = (string) $value;
			}
		}
		$talentSum = 0; for ($i = 1; $i <= 5; $i++) $talentSum += (int) $values['youth_academy_talent_' . $i . '_pct'];
		if ($talentSum !== 100) $errors[] = 'Die Talent-Wahrscheinlichkeiten müssen zusammen genau 100 % ergeben (aktuell ' . $talentSum . ' %).';
		if ((int) $values['youth_academy_potential_min'] > (int) $values['youth_academy_potential_max']) $errors[] = 'Minimales Potential darf nicht über dem maximalen Potential liegen.';
		if (!((int) $values['youth_academy_capacity_level1'] <= (int) $values['youth_academy_capacity_level2'] && (int) $values['youth_academy_capacity_level2'] <= (int) $values['youth_academy_capacity_level3'])) $errors[] = 'Akademiekapazitäten müssen von Stufe 1 bis 3 gleich bleiben oder steigen.';
		if ((int) $values['youth_academy_readiness_youth'] > (int) $values['youth_academy_readiness_reserve']) $errors[] = 'Der Reserve-Reifegrad darf nicht unter dem Jugend-Reifegrad liegen.';
		if (!count($errors)) {
			ConfigFileWriter::getInstance($conf)->saveSettings($values);
			foreach ($values as $id => $value) $conf[$id] = $value;
			if (function_exists('opcache_invalidate')) @opcache_invalidate(GLOBAL_CONFIG_FILE, true);
			$saved = true;
		}
	}
}

echo '<h1>Jugendakademie 2.0 – Einstellungen</h1>';
echo '<p class="lead">Zentrale Steuerung von Talent, Potential, Akademie, Scouting und Entwicklung. Alte Technik-/Kondition-/Frische-Felder werden hier nicht mehr verwendet.</p>';
if ($saved) echo '<div class="alert alert-success"><strong>Gespeichert.</strong> Die neuen Werte gelten sofort; laufende Scoutaufträge werden beim nächsten Seitenaufruf auf die konfigurierte Dauer aktualisiert.</div>';
foreach ($errors as $error) echo '<div class="alert alert-danger">' . escapeOutput($error) . '</div>';
?>
<style>
.ya-admin-tabs{display:flex;flex-wrap:wrap;gap:5px;border-bottom:1px solid #ccd5df;margin:18px 0}.ya-admin-tabs button{border:1px solid #ccd5df;border-bottom:0;background:#eef3f8;padding:10px 14px;font-weight:600}.ya-admin-tabs button.active{background:#2452a4;color:#fff}.ya-admin-pane{display:none}.ya-admin-pane.active{display:block}.ya-admin-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px 24px}.ya-admin-field{background:#f7f9fc;border:1px solid #d8e0e8;border-radius:5px;padding:12px}.ya-admin-field label{display:block;font-weight:600;margin-bottom:6px}.ya-admin-field input[type=number]{width:100%}.ya-admin-switch{display:flex;align-items:center;gap:9px}.ya-admin-switch label{margin:0}@media(max-width:900px){.ya-admin-grid{grid-template-columns:1fr}}
</style>
<form method="post" action="?site=youth-academy-admin" id="ya-admin-form">
<input type="hidden" name="ya_save" value="1">
<div class="ya-admin-tabs">
<?php $first = true; foreach ($tabs as $tabId => $tab): ?>
<button type="button" class="<?php echo $first ? 'active' : ''; ?>" data-ya-admin-tab="<?php echo escapeOutput($tabId); ?>"><?php echo escapeOutput($tab['label']); ?></button>
<?php $first = false; endforeach; ?>
</div>
<?php $first = true; foreach ($tabs as $tabId => $tab): ?>
<section class="ya-admin-pane <?php echo $first ? 'active' : ''; ?>" data-ya-admin-pane="<?php echo escapeOutput($tabId); ?>">
<h2><?php echo escapeOutput($tab['label']); ?></h2><div class="ya-admin-grid">
<?php foreach ($tab['fields'] as $id => $field): $value = yaAdminValue($id, $field, $conf); ?>
<div class="ya-admin-field">
<?php if ($field[1] === 'bool'): ?><div class="ya-admin-switch"><input type="checkbox" id="<?php echo $id; ?>" name="<?php echo $id; ?>" value="1" <?php echo ((int) $value) ? 'checked' : ''; ?>><label for="<?php echo $id; ?>"><?php echo escapeOutput($field[0]); ?></label></div>
<?php else: ?><label for="<?php echo $id; ?>"><?php echo escapeOutput($field[0]); ?></label><input type="number" id="<?php echo $id; ?>" name="<?php echo $id; ?>" value="<?php echo (int) $value; ?>"<?php if (isset($field[3])) echo ' min="' . (int) $field[3] . '"'; ?><?php if (isset($field[4])) echo ' max="' . (int) $field[4] . '"'; ?>><?php endif; ?>
</div>
<?php endforeach; ?></div></section>
<?php $first = false; endforeach; ?>
<div class="form-actions" style="margin-top:18px"><button class="btn btn-primary" type="submit">Einstellungen speichern</button></div>
</form>
<script>
(function(){var buttons=document.querySelectorAll('[data-ya-admin-tab]'),panes=document.querySelectorAll('[data-ya-admin-pane]');function openTab(id){for(var i=0;i<buttons.length;i++)buttons[i].classList.toggle('active',buttons[i].getAttribute('data-ya-admin-tab')===id);for(var j=0;j<panes.length;j++)panes[j].classList.toggle('active',panes[j].getAttribute('data-ya-admin-pane')===id);try{sessionStorage.setItem('yaAdminTab',id)}catch(e){}}for(var i=0;i<buttons.length;i++)buttons[i].onclick=function(){openTab(this.getAttribute('data-ya-admin-tab'))};try{var saved=sessionStorage.getItem('yaAdminTab');if(saved)openTab(saved)}catch(e){}})();
</script>
