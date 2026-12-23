<?php
echo '<h1>Managerwelt: Aktivität &amp; Legacy</h1>';

if (!$admin['r_admin'] && !$admin['r_demo']) {
	echo '<p>' . escapeOutput(getMessage('error_access_denied')) . '</p>';
	return;
}

if (class_exists('ManagerActivityService')) {
	ManagerActivityService::ensureSchema($db);
}
if (class_exists('ManagerLegacyService')) {
	ManagerLegacyService::ensureSchema($db);
}
if (class_exists('ManagerSeasonAwardService')) {
	ManagerSeasonAwardService::ensureSchema($db);
}
if (class_exists('ManagerReferralService')) {
	ManagerReferralService::ensureSchema($db);
}
if (class_exists('ManagerMainClubService')) {
	ManagerMainClubService::ensureSchema($db);
}
if (class_exists('ManagerDailyBonusService')) {
	ManagerDailyBonusService::ensureSchema($db);
}
if (class_exists('ManagerMissionService')) {
	ManagerMissionService::ensureSchema($db);
	ManagerMissionService::ensureDefaultMissions($db);
}
if (class_exists('ManagerLoyaltyService')) {
	ManagerLoyaltyService::ensureSchema($db);
}

$flash = '';

$keys = array(
	'manager_activity_enabled',
	'manager_activity_api_key',
	'manager_activity_bronze_points',
	'manager_activity_silver_points',
	'manager_activity_gold_points',
	'manager_activity_weekly_min_categories',
	'manager_activity_bronze_reward',
	'manager_activity_silver_reward',
	'manager_activity_gold_reward',
	'manager_legacy_cache_seconds',
	'manager_legacy_highscore_factor',
	'manager_legacy_activity_factor',
	'manager_legacy_points_league_title',
	'manager_legacy_points_cup_title',
	'manager_legacy_points_cl_title',
	'manager_legacy_mult_weak_below',
	'manager_legacy_mult_mid_below',
	'manager_legacy_mult_strong_below',
	'manager_legacy_mult_weak',
	'manager_legacy_mult_mid',
	'manager_legacy_mult_strong',
	'manager_legacy_mult_top',
	'manager_legacy_rank_youth',
	'manager_legacy_rank_pro',
	'manager_legacy_rank_elite',
	'manager_legacy_rank_world',
	'manager_legacy_rank_legend',
	'manager_legacy_rank_hof',
	'manager_season_award_enabled',
	'manager_season_award_min_matches_winrate',
	'manager_season_award_legacy_most_active',
	'manager_season_award_legacy_champion',
	'manager_season_award_legacy_best_win_rate',
	'manager_referral_enabled',
	'manager_referral_qualify_min_activity',
	'manager_referral_qualify_requires_club',
	'manager_referral_reward_referrer_premium',
	'manager_referral_reward_referred_premium',
	'manager_referral_reward_referrer_activity',
	'manager_main_club_enabled',
	'manager_main_club_max_changes_per_season',
	'manager_daily_bonus_enabled',
	'manager_daily_bonus_amount',
	'manager_daily_bonus_week_streak',
	'manager_daily_bonus_week_amount',
	'manager_daily_bonus_month_enabled',
	'manager_daily_bonus_month_days',
	'manager_daily_bonus_month_amount',
	'manager_daily_bonus_month_legacy',
	'manager_missions_enabled',
	'manager_loyalty_enabled',
	'manager_loyalty_tier_pro_seasons',
	'manager_loyalty_tier_legend_seasons',
	'manager_loyalty_tier_immortal_seasons',
	'manager_loyalty_mult_pro',
	'manager_loyalty_mult_legend',
	'manager_loyalty_mult_immortal',
);

if (isset($_POST['action']) && $_POST['action'] === 'save_mission' && class_exists('ManagerMissionService')) {
	if ($admin['r_demo']) {
		$flash = createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		$missionId = isset($_POST['mission_id']) ? (int) $_POST['mission_id'] : 0;
		ManagerMissionService::updateDefinitionFromAdmin($db, $missionId, array(
			'enabled' => isset($_POST['mission_enabled']) ? 1 : 0,
			'target_value' => isset($_POST['mission_target']) ? (int) $_POST['mission_target'] : 1,
			'reward_money' => isset($_POST['mission_money']) ? (int) $_POST['mission_money'] : 0,
			'reward_legacy' => isset($_POST['mission_legacy']) ? (int) $_POST['mission_legacy'] : 0,
			'sort_order' => isset($_POST['mission_sort']) ? (int) $_POST['mission_sort'] : 0,
		));
		$flash = createSuccessMessage(getMessage('alert_save_success'), 'Mission gespeichert.', true);
	}
}

if (isset($_POST['action']) && $_POST['action'] === 'save_settings') {
	if ($admin['r_demo']) {
		$flash = createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		global $conf;
		$new = array();
		foreach ($keys as $key) {
			if ($key === 'manager_activity_enabled' || $key === 'manager_season_award_enabled'
				|| $key === 'manager_referral_enabled' || $key === 'manager_referral_qualify_requires_club'
				|| $key === 'manager_main_club_enabled' || $key === 'manager_daily_bonus_enabled'
				|| $key === 'manager_daily_bonus_month_enabled' || $key === 'manager_missions_enabled'
				|| $key === 'manager_loyalty_enabled') {
				$new[$key] = isset($_POST[$key]) ? '1' : '0';
				continue;
			}
			if (isset($_POST[$key])) {
				$new[$key] = trim((string) $_POST[$key]);
			}
		}
		ConfigFileWriter::getInstance($conf)->saveSettings($new);
		foreach ($new as $k => $v) {
			$conf[$k] = $v;
		}
		$flash = createSuccessMessage(getMessage('alert_save_success'), 'Einstellungen gespeichert.', true);
	}
}

if (isset($_POST['action']) && $_POST['action'] === 'run_payout') {
	if ($admin['r_demo']) {
		$flash = createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} elseif (class_exists('ManagerActivityService')) {
		$weekKey = isset($_POST['week_key']) ? trim((string) $_POST['week_key']) : '';
		$result = ManagerActivityService::processWeeklyPayouts($website, $db, strlen($weekKey) ? $weekKey : null);
		$flash = createSuccessMessage(
			getMessage('alert_save_success'),
			'Auszahlung KW ' . escapeOutput($result['week_key']) . ': ' . (int) $result['paid'] . ' bezahlt, ' . (int) $result['skipped'] . ' übersprungen.',
			true
		);
	}
}

if (isset($_POST['action']) && $_POST['action'] === 'recompute_legacy') {
	if ($admin['r_demo']) {
		$flash = createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} elseif (class_exists('ManagerLegacyService')) {
		$batchLimit = isset($_POST['legacy_batch_limit']) ? (int) $_POST['legacy_batch_limit'] : 500;
		$result = ManagerLegacyService::recomputeAllActiveManagers($website, $db, $batchLimit);
		$flash = createSuccessMessage(
			getMessage('alert_save_success'),
			'Legacy neu berechnet: ' . (int) $result['processed'] . ' Manager, ' . (int) $result['errors'] . ' Fehler.',
			true
		);
	}
}

if (isset($_POST['action']) && $_POST['action'] === 'recompute_season_awards') {
	if ($admin['r_demo']) {
		$flash = createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} elseif (class_exists('ManagerSeasonAwardService')) {
		$sid = isset($_POST['award_season_id']) ? (int) $_POST['award_season_id'] : 0;
		if ($sid > 0 && ManagerSeasonAwardService::recomputeForSeason($website, $db, $sid)) {
			$flash = createSuccessMessage(getMessage('alert_save_success'), 'Saison-Awards für Saison #' . $sid . ' neu berechnet.', true);
		} else {
			$flash = createErrorMessage(getMessage('subpage_error_alertbox_title'), 'Saison ungültig oder nicht gefunden.', true);
		}
	}
}

if (isset($_POST['action']) && $_POST['action'] === 'test_forum_ingest') {
	if ($admin['r_demo']) {
		$flash = createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} elseif (class_exists('ManagerActivityService') && ManagerActivityService::isEnabled()) {
		$testUser = trim((string) ($_POST['ingest_username'] ?? ''));
		$testType = trim((string) ($_POST['ingest_type'] ?? 'forum_reply'));
		if ($testUser === '') {
			$flash = createErrorMessage(getMessage('subpage_error_alertbox_title'), 'Bitte einen Manager-Nick angeben.', true);
		} else {
			$ok = ManagerActivityService::recordByUsername($website, $db, $testUser, $testType, array(
				'post_id' => (int) ($_POST['ingest_post_id'] ?? 0),
				'text_length' => (int) ($_POST['ingest_text_length'] ?? 0),
			));
			$flash = $ok
				? createSuccessMessage(getMessage('alert_save_success'), 'Forum-Event für „' . escapeOutput($testUser) . '“ verbucht (oder Tageslimit erreicht).', true)
				: createErrorMessage(getMessage('subpage_error_alertbox_title'), 'Event nicht verbucht (User unbekannt oder deaktiviert).', true);
		}
	}
}

function ma_cfg($key, $default = '') {
	return isset($GLOBALS['conf'][$key]) ? (string) $GLOBALS['conf'][$key] : (string) $default;
}

echo $flash;
?>

<form method="post" class="form-horizontal">
	<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
	<input type="hidden" name="action" value="save_settings" />

	<div class="control-group">
		<div class="controls">
			<label class="checkbox">
				<input type="checkbox" name="manager_activity_enabled" value="1"<?php echo ma_cfg('manager_activity_enabled', '1') === '1' ? ' checked' : ''; ?> />
				<strong>Aktivitätssystem aktiv</strong>
			</label>
		</div>
	</div>

	<div class="control-group">
		<label class="control-label" for="manager_activity_api_key"><strong>API-Key (Forum-Ingest)</strong></label>
		<div class="controls">
			<input type="text" class="input-xxlarge" id="manager_activity_api_key" name="manager_activity_api_key" value="<?php echo escapeOutput(ma_cfg('manager_activity_api_key')); ?>" />
			<p class="help-block">Für <code>manager-activity-ingest.php</code> oder Action <code>manager-activity-ingest</code> (Header <code>X-Api-Key</code>).</p>
		</div>
	</div>

	<h3>Schwellen (Aktivitätspunkte / Woche)</h3>
	<div class="control-group">
		<label class="control-label">Bronze / Silber / Gold</label>
		<div class="controls">
			<input type="number" name="manager_activity_bronze_points" value="<?php echo (int) ma_cfg('manager_activity_bronze_points', 5); ?>" class="input-mini" min="1" />
			<input type="number" name="manager_activity_silver_points" value="<?php echo (int) ma_cfg('manager_activity_silver_points', 15); ?>" class="input-mini" min="1" />
			<input type="number" name="manager_activity_gold_points" value="<?php echo (int) ma_cfg('manager_activity_gold_points', 25); ?>" class="input-mini" min="1" />
		</div>
	</div>

	<div class="control-group">
		<label class="control-label" for="manager_activity_weekly_min_categories">Min. Bereiche für Silber/Gold</label>
		<div class="controls">
			<input type="number" id="manager_activity_weekly_min_categories" name="manager_activity_weekly_min_categories" value="<?php echo (int) ma_cfg('manager_activity_weekly_min_categories', 3); ?>" class="input-mini" min="1" max="4" />
		</div>
	</div>

	<h3>Wochenbelohnung (Vereinskonto)</h3>
	<div class="control-group">
		<label class="control-label">Bronze / Silber / Gold (€)</label>
		<div class="controls">
			<input type="number" name="manager_activity_bronze_reward" value="<?php echo (int) ma_cfg('manager_activity_bronze_reward', 100000); ?>" class="input-small" min="0" step="1000" />
			<input type="number" name="manager_activity_silver_reward" value="<?php echo (int) ma_cfg('manager_activity_silver_reward', 250000); ?>" class="input-small" min="0" step="1000" />
			<input type="number" name="manager_activity_gold_reward" value="<?php echo (int) ma_cfg('manager_activity_gold_reward', 500000); ?>" class="input-small" min="0" step="1000" />
		</div>
	</div>

	<div class="form-actions">
		<button type="submit" class="btn btn-primary">Speichern</button>
	</div>
</form>

<hr />

<h3>Manuelle Auszahlung</h3>
<form method="post" class="form-inline">
	<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
	<input type="hidden" name="action" value="run_payout" />
	<label>Kalenderwoche (z.&nbsp;B. <?php echo escapeOutput(class_exists('ManagerActivityService') ? ManagerActivityService::getWeekKey(time() - 7 * 86400) : ''); ?>)</label>
	<input type="text" name="week_key" class="input-small" placeholder="2026-W19" />
	<button type="submit" class="btn">Auszahlung starten</button>
</form>
<p class="help-block">Gutschriften laufen über <code>BankAccountDataService::creditAmount()</code> (sichtbar in Finanzen). Job: <code>ManagerActivityWeeklyPayoutJob</code>.</p>

<hr />

<h2>Legacy &amp; Weltrangliste</h2>
<form method="post" class="form-horizontal">
	<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
	<input type="hidden" name="action" value="save_settings" />

	<div class="control-group">
		<label class="control-label" for="manager_legacy_cache_seconds">Cache (Sekunden)</label>
		<div class="controls">
			<input type="number" id="manager_legacy_cache_seconds" name="manager_legacy_cache_seconds" value="<?php echo (int) ma_cfg('manager_legacy_cache_seconds', 3600); ?>" class="input-small" min="300" />
		</div>
	</div>

	<div class="control-group">
		<label class="control-label">Faktoren Highscore / Aktivität</label>
		<div class="controls">
			<input type="text" name="manager_legacy_highscore_factor" value="<?php echo escapeOutput(ma_cfg('manager_legacy_highscore_factor', '0.5')); ?>" class="input-mini" />
			<input type="text" name="manager_legacy_activity_factor" value="<?php echo escapeOutput(ma_cfg('manager_legacy_activity_factor', '1.0')); ?>" class="input-mini" />
		</div>
	</div>

	<div class="control-group">
		<label class="control-label">Titel-Punkte (Liga / Pokal / CL)</label>
		<div class="controls">
			<input type="number" name="manager_legacy_points_league_title" value="<?php echo (int) ma_cfg('manager_legacy_points_league_title', 120); ?>" class="input-small" min="0" />
			<input type="number" name="manager_legacy_points_cup_title" value="<?php echo (int) ma_cfg('manager_legacy_points_cup_title', 200); ?>" class="input-small" min="0" />
			<input type="number" name="manager_legacy_points_cl_title" value="<?php echo (int) ma_cfg('manager_legacy_points_cl_title', 350); ?>" class="input-small" min="0" />
		</div>
	</div>

	<div class="control-group">
		<label class="control-label">Stärke-Multiplikatoren (Schwelle / Faktor)</label>
		<div class="controls">
			<p class="help-block">Schwach &lt; <input type="number" name="manager_legacy_mult_weak_below" value="<?php echo (int) ma_cfg('manager_legacy_mult_weak_below', 45); ?>" class="input-mini" min="0" max="100" /> → ×
			<input type="text" name="manager_legacy_mult_weak" value="<?php echo escapeOutput(ma_cfg('manager_legacy_mult_weak', '3.0')); ?>" class="input-mini" /></p>
			<p class="help-block">Mittel &lt; <input type="number" name="manager_legacy_mult_mid_below" value="<?php echo (int) ma_cfg('manager_legacy_mult_mid_below', 60); ?>" class="input-mini" min="0" max="100" /> → ×
			<input type="text" name="manager_legacy_mult_mid" value="<?php echo escapeOutput(ma_cfg('manager_legacy_mult_mid', '2.0')); ?>" class="input-mini" /></p>
			<p class="help-block">Stark &lt; <input type="number" name="manager_legacy_mult_strong_below" value="<?php echo (int) ma_cfg('manager_legacy_mult_strong_below', 75); ?>" class="input-mini" min="0" max="100" /> → ×
			<input type="text" name="manager_legacy_mult_strong" value="<?php echo escapeOutput(ma_cfg('manager_legacy_mult_strong', '1.5')); ?>" class="input-mini" /> · Top: ×
			<input type="text" name="manager_legacy_mult_top" value="<?php echo escapeOutput(ma_cfg('manager_legacy_mult_top', '1.0')); ?>" class="input-mini" /></p>
		</div>
	</div>

	<div class="control-group">
		<label class="control-label">Rang-Schwellen (Legacy-Punkte)</label>
		<div class="controls">
			<table class="table table-condensed" style="width:auto;">
				<tr><td>Nachwuchs</td><td><input type="number" name="manager_legacy_rank_youth" value="<?php echo (int) ma_cfg('manager_legacy_rank_youth', 500); ?>" class="input-small" min="0" /></td></tr>
				<tr><td>Profi</td><td><input type="number" name="manager_legacy_rank_pro" value="<?php echo (int) ma_cfg('manager_legacy_rank_pro', 2000); ?>" class="input-small" min="0" /></td></tr>
				<tr><td>Elite</td><td><input type="number" name="manager_legacy_rank_elite" value="<?php echo (int) ma_cfg('manager_legacy_rank_elite', 5000); ?>" class="input-small" min="0" /></td></tr>
				<tr><td>Weltklasse</td><td><input type="number" name="manager_legacy_rank_world" value="<?php echo (int) ma_cfg('manager_legacy_rank_world', 10000); ?>" class="input-small" min="0" /></td></tr>
				<tr><td>Vereinslegende</td><td><input type="number" name="manager_legacy_rank_legend" value="<?php echo (int) ma_cfg('manager_legacy_rank_legend', 15000); ?>" class="input-small" min="0" /></td></tr>
				<tr><td>Hall of Fame</td><td><input type="number" name="manager_legacy_rank_hof" value="<?php echo (int) ma_cfg('manager_legacy_rank_hof', 25000); ?>" class="input-small" min="0" /></td></tr>
			</table>
		</div>
	</div>

	<div class="form-actions">
		<button type="submit" class="btn btn-primary">Legacy-Einstellungen speichern</button>
	</div>
</form>

<h3>Legacy-Cache neu berechnen</h3>
<form method="post" class="form-inline">
	<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
	<input type="hidden" name="action" value="recompute_legacy" />
	<label>Max. Manager pro Lauf</label>
	<input type="number" name="legacy_batch_limit" class="input-small" value="500" min="1" max="5000" />
	<button type="submit" class="btn">Neu berechnen</button>
</form>
<p class="help-block">Füllt die Weltrangliste (<code>manager_legacy</code>). Spieler-Seite: <code>index.php?page=managerworld</code> (eigener Menüpunkt „Managerwelt“).</p>

<hr />

<h2>Saison-Awards</h2>
<form method="post" class="form-horizontal">
	<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
	<input type="hidden" name="action" value="save_settings" />

	<div class="control-group">
		<div class="controls">
			<label class="checkbox">
				<input type="checkbox" name="manager_season_award_enabled" value="1"<?php echo ma_cfg('manager_season_award_enabled', '1') === '1' ? ' checked' : ''; ?> />
				<strong>Saison-Awards aktiv</strong> (beim Liga-Saisonabschluss)
			</label>
		</div>
	</div>

	<div class="control-group">
		<label class="control-label">Legacy-Bonus (LP)</label>
		<div class="controls">
			Aktivität <input type="number" name="manager_season_award_legacy_most_active" value="<?php echo (int) ma_cfg('manager_season_award_legacy_most_active', 10); ?>" class="input-mini" min="0" />
			Meister <input type="number" name="manager_season_award_legacy_champion" value="<?php echo (int) ma_cfg('manager_season_award_legacy_champion', 25); ?>" class="input-mini" min="0" />
			Siegquote <input type="number" name="manager_season_award_legacy_best_win_rate" value="<?php echo (int) ma_cfg('manager_season_award_legacy_best_win_rate', 15); ?>" class="input-mini" min="0" />
		</div>
	</div>

	<div class="control-group">
		<label class="control-label" for="manager_season_award_min_matches_winrate">Min. Spiele (Siegquote)</label>
		<div class="controls">
			<input type="number" id="manager_season_award_min_matches_winrate" name="manager_season_award_min_matches_winrate" value="<?php echo (int) ma_cfg('manager_season_award_min_matches_winrate', 8); ?>" class="input-mini" min="3" />
		</div>
	</div>

	<div class="form-actions">
		<button type="submit" class="btn btn-primary">Award-Einstellungen speichern</button>
	</div>
</form>

<h3>Awards für Saison neu berechnen</h3>
<form method="post" class="form-inline">
	<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
	<input type="hidden" name="action" value="recompute_season_awards" />
	<label>Saison-ID</label>
	<input type="number" name="award_season_id" class="input-small" min="1" placeholder="z.&nbsp;B. 12" />
	<button type="submit" class="btn">Berechnen</button>
</form>
<p class="help-block">Normalerweise automatisch bei <em>Saisons beenden</em>. Für bereits abgeschlossene Saisons hier nachziehen.</p>

<hr />

<h2>Hauptverein, Tagesbonus &amp; Missionen</h2>
<form method="post" class="form-horizontal">
	<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
	<input type="hidden" name="action" value="save_settings" />

	<div class="control-group">
		<div class="controls">
			<label class="checkbox">
				<input type="checkbox" name="manager_main_club_enabled" value="1"<?php echo ma_cfg('manager_main_club_enabled', '1') === '1' ? ' checked' : ''; ?> />
				<strong>Legacy-Hauptverein (Pflicht für Rangliste)</strong>
			</label>
			<span class="help-inline">Wechsel/Saison:</span>
			<input type="number" name="manager_main_club_max_changes_per_season" value="<?php echo (int) ma_cfg('manager_main_club_max_changes_per_season', 1); ?>" class="input-mini" min="0" max="5" />
		</div>
	</div>

	<div class="control-group">
		<div class="controls">
			<label class="checkbox">
				<input type="checkbox" name="manager_daily_bonus_enabled" value="1"<?php echo ma_cfg('manager_daily_bonus_enabled', '1') === '1' ? ' checked' : ''; ?> />
				<strong>Täglicher Login-Bonus</strong>
			</label>
			Tagesbetrag <input type="number" name="manager_daily_bonus_amount" value="<?php echo (int) ma_cfg('manager_daily_bonus_amount', 25000); ?>" class="input-small" min="0" step="1000" />
			Serie <input type="number" name="manager_daily_bonus_week_streak" value="<?php echo (int) ma_cfg('manager_daily_bonus_week_streak', 7); ?>" class="input-mini" min="2" />
			Wochenbonus <input type="number" name="manager_daily_bonus_week_amount" value="<?php echo (int) ma_cfg('manager_daily_bonus_week_amount', 100000); ?>" class="input-small" min="0" step="1000" />
		</div>
	</div>

	<div class="control-group">
		<div class="controls">
			<label class="checkbox">
				<input type="checkbox" name="manager_daily_bonus_month_enabled" value="1"<?php echo ma_cfg('manager_daily_bonus_month_enabled', '1') === '1' ? ' checked' : ''; ?> />
				<strong>Monatsbonus</strong>
			</label>
			Tage <input type="number" name="manager_daily_bonus_month_days" value="<?php echo (int) ma_cfg('manager_daily_bonus_month_days', 30); ?>" class="input-mini" min="1" max="31" />
			Betrag <input type="number" name="manager_daily_bonus_month_amount" value="<?php echo (int) ma_cfg('manager_daily_bonus_month_amount', 500000); ?>" class="input-small" min="0" step="1000" />
			LP <input type="number" name="manager_daily_bonus_month_legacy" value="<?php echo (int) ma_cfg('manager_daily_bonus_month_legacy', 25); ?>" class="input-mini" min="0" />
		</div>
	</div>

	<div class="control-group">
		<div class="controls">
			<label class="checkbox">
				<input type="checkbox" name="manager_missions_enabled" value="1"<?php echo ma_cfg('manager_missions_enabled', '1') === '1' ? ' checked' : ''; ?> />
				<strong>Missionen aktiv</strong> (Tab <code>mw_tab=missions</code>, Standard-Missionen werden automatisch angelegt)
			</label>
		</div>
	</div>

	<div class="control-group">
		<div class="controls">
			<label class="checkbox">
				<input type="checkbox" name="manager_loyalty_enabled" value="1"<?php echo ma_cfg('manager_loyalty_enabled', '1') === '1' ? ' checked' : ''; ?> />
				<strong>Treue-Bonus</strong> (Legacy-Multiplikator für Titelpunkte am Hauptverein)
			</label>
			<span class="help-inline">Pro ab Saisons</span>
			<input type="number" name="manager_loyalty_tier_pro_seasons" value="<?php echo (int) ma_cfg('manager_loyalty_tier_pro_seasons', 3); ?>" class="input-mini" min="1" />
			<span class="help-inline">×</span>
			<input type="text" name="manager_loyalty_mult_pro" value="<?php echo escapeOutput(ma_cfg('manager_loyalty_mult_pro', '1.10')); ?>" class="input-mini" />
			<span class="help-inline">Legende ab</span>
			<input type="number" name="manager_loyalty_tier_legend_seasons" value="<?php echo (int) ma_cfg('manager_loyalty_tier_legend_seasons', 5); ?>" class="input-mini" min="2" />
			<span class="help-inline">×</span>
			<input type="text" name="manager_loyalty_mult_legend" value="<?php echo escapeOutput(ma_cfg('manager_loyalty_mult_legend', '1.15')); ?>" class="input-mini" />
			<span class="help-inline">Unsterblich ab</span>
			<input type="number" name="manager_loyalty_tier_immortal_seasons" value="<?php echo (int) ma_cfg('manager_loyalty_tier_immortal_seasons', 10); ?>" class="input-mini" min="3" />
			<span class="help-inline">×</span>
			<input type="text" name="manager_loyalty_mult_immortal" value="<?php echo escapeOutput(ma_cfg('manager_loyalty_mult_immortal', '1.25')); ?>" class="input-mini" />
		</div>
	</div>

	<div class="form-actions">
		<button type="submit" class="btn btn-primary">Speichern</button>
	</div>
</form>

<?php if (class_exists('ManagerMissionService')): ?>
<hr />
<h2>Missionen bearbeiten</h2>
<p class="help-block">Neue Standard-Missionen erscheinen nach Seitenaufruf automatisch. Ziele nach Vereinsstärke (small/mid/strong/top), Typ (Aktivität/Entwicklung/Leistung) und Stufe (Bronze/Silber/Gold). Belohnungen und Ziele hier anpassen oder deaktivieren.</p>
<table class="table table-striped table-condensed">
	<thead>
		<tr>
			<th>Key</th>
			<th>Typ</th>
			<th>Stufe</th>
			<th>Verein</th>
			<th>Aktiv</th>
			<th>Ziel</th>
			<th>€</th>
			<th>LP</th>
			<th>Sort</th>
			<th></th>
		</tr>
	</thead>
	<tbody>
	<?php foreach (ManagerMissionService::getDefinitionsForAdmin($db) as $m): ?>
		<tr>
			<form method="post">
				<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
				<input type="hidden" name="action" value="save_mission" />
				<input type="hidden" name="mission_id" value="<?php echo (int) ($m['id'] ?? 0); ?>" />
				<td><code><?php echo escapeOutput($m['mission_key'] ?? ''); ?></code></td>
				<td><?php echo escapeOutput($m['goal_type'] ?? $m['category'] ?? ''); ?></td>
				<td><?php echo escapeOutput($m['tier'] ?? ''); ?></td>
				<td><?php echo escapeOutput($m['club_tier'] ?? 'all'); ?></td>
				<td><input type="checkbox" name="mission_enabled" value="1"<?php echo (int) ($m['enabled'] ?? 0) === 1 ? ' checked' : ''; ?> /></td>
				<td><input type="number" name="mission_target" value="<?php echo (int) ($m['target_value'] ?? 1); ?>" class="input-mini" min="1" /></td>
				<td><input type="number" name="mission_money" value="<?php echo (int) ($m['reward_money'] ?? 0); ?>" class="input-small" min="0" step="1000" /></td>
				<td><input type="number" name="mission_legacy" value="<?php echo (int) ($m['reward_legacy'] ?? 0); ?>" class="input-mini" min="0" /></td>
				<td><input type="number" name="mission_sort" value="<?php echo (int) ($m['sort_order'] ?? 0); ?>" class="input-mini" /></td>
				<td><button type="submit" class="btn btn-mini">OK</button></td>
			</form>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
<?php endif; ?>

<hr />

<h2>Empfehlungsprogramm</h2>
<form method="post" class="form-horizontal">
	<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
	<input type="hidden" name="action" value="save_settings" />

	<div class="control-group">
		<div class="controls">
			<label class="checkbox">
				<input type="checkbox" name="manager_referral_enabled" value="1"<?php echo ma_cfg('manager_referral_enabled', '1') === '1' ? ' checked' : ''; ?> />
				<strong>Empfehlungsprogramm aktiv</strong>
			</label>
		</div>
	</div>

	<div class="control-group">
		<label class="control-label">Qualifikation</label>
		<div class="controls">
			<label class="checkbox">
				<input type="checkbox" name="manager_referral_qualify_requires_club" value="1"<?php echo ma_cfg('manager_referral_qualify_requires_club', '1') === '1' ? ' checked' : ''; ?> />
				Verein übernommen
			</label>
			<span class="help-inline">Min. Aktivitätspunkte:</span>
			<input type="number" name="manager_referral_qualify_min_activity" value="<?php echo (int) ma_cfg('manager_referral_qualify_min_activity', 3); ?>" class="input-mini" min="1" />
		</div>
	</div>

	<div class="control-group">
		<label class="control-label">Belohnungen</label>
		<div class="controls">
			Premium Einlader <input type="number" name="manager_referral_reward_referrer_premium" value="<?php echo (int) ma_cfg('manager_referral_reward_referrer_premium', 5); ?>" class="input-mini" min="0" />
			Premium Eingeladener <input type="number" name="manager_referral_reward_referred_premium" value="<?php echo (int) ma_cfg('manager_referral_reward_referred_premium', 3); ?>" class="input-mini" min="0" />
			Aktivität Einlader <input type="number" name="manager_referral_reward_referrer_activity" value="<?php echo (int) ma_cfg('manager_referral_reward_referrer_activity', 5); ?>" class="input-mini" min="0" />
			<p class="help-block">Premium nur wenn <code>premium_enabled</code>. Tab: <code>index.php?page=managerworld&amp;mw_tab=referral</code></p>
		</div>
	</div>

	<div class="form-actions">
		<button type="submit" class="btn btn-primary">Referral-Einstellungen speichern</button>
	</div>
</form>

<hr />

<h2>Forum-Ingest (WoltLab)</h2>
<form method="post" class="form-horizontal">
	<input type="hidden" name="site" value="<?php echo escapeOutput($site); ?>" />
	<input type="hidden" name="action" value="test_forum_ingest" />

	<div class="control-group">
		<label class="control-label" for="ingest_username">Manager-Nick</label>
		<div class="controls">
			<input type="text" id="ingest_username" name="ingest_username" class="input-medium" required />
		</div>
	</div>
	<div class="control-group">
		<label class="control-label" for="ingest_type">Typ</label>
		<div class="controls">
			<select id="ingest_type" name="ingest_type">
				<option value="forum_thread">forum_thread</option>
				<option value="forum_reply" selected>forum_reply</option>
				<option value="forum_reaction">forum_reaction</option>
			</select>
			Post-ID <input type="number" name="ingest_post_id" class="input-mini" min="0" value="1" />
		</div>
	</div>
	<div class="form-actions">
		<button type="submit" class="btn">Test-Event verbuchen</button>
	</div>
</form>
<p class="help-block">
	Endpoint: <code><?php
	$ingestBase = isset($GLOBALS['conf']['homepage']) ? rtrim((string) $GLOBALS['conf']['homepage'], '/') : '';
	echo escapeOutput($ingestBase . '/manager-activity-ingest.php');
	?></code>
	oder Action <code>manager-activity-ingest</code>. Header <code>X-Api-Key</code>.
	Batch: JSON <code>{"events":[{"username":"…","type":"forum_reply","post_id":1},…]}</code>.
	Siehe <code>woltlab-squad-bridge/README-activity-ingest.md</code>.
</p>
