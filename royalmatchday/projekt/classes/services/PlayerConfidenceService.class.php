<?php
/**
 * Selbstvertrauen: separates mentales Attribut (0–100), nicht trainierbar.
 * Simulation nutzt effektiven Wert inkl. temporärer/permanenter Event-Modifikatoren (Cap ±15).
 */
class PlayerConfidenceService {

	const TABLE = 'spieler';

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		static $done = FALSE;
		if ($done) {
			return;
		}
		$done = TRUE;
		try {
			$r = $db->executeQuery('SHOW COLUMNS FROM `' . self::TABLE . "` LIKE 'w_selbstvertrauen'");
			if (!$r || !$r->fetch_array()) {
				$db->executeQuery('ALTER TABLE `' . self::TABLE . '` ADD COLUMN `w_selbstvertrauen` tinyint(3) NOT NULL DEFAULT 50');
			}
			if ($r) {
				$r->free();
			}
		} catch (Exception $e) {
			// ignore
		}
		try {
			$r = $db->executeQuery('SHOW COLUMNS FROM `' . self::TABLE . "` LIKE 'selbstvertrauen_effects'");
			if (!$r || !$r->fetch_array()) {
				$db->executeQuery('ALTER TABLE `' . self::TABLE . '` ADD COLUMN `selbstvertrauen_effects` text NULL');
			}
			if ($r) {
				$r->free();
			}
		} catch (Exception $e) {
		}
		try {
			$r = $db->executeQuery('SHOW COLUMNS FROM `' . self::TABLE . "` LIKE 'selbstvertrauen_bad_streak'");
			if (!$r || !$r->fetch_array()) {
				$db->executeQuery('ALTER TABLE `' . self::TABLE . '` ADD COLUMN `selbstvertrauen_bad_streak` tinyint(3) NOT NULL DEFAULT 0');
			}
			if ($r) {
				$r->free();
			}
		} catch (Exception $e) {
		}
	}

	public static function isEnabled() {
		return (int) getConfig('sim_confidence_enabled') === 1;
	}

	public static function decodeEffects($json) {
		if (!is_string($json) || !strlen($json)) {
			return array();
		}
		$d = json_decode($json, TRUE);
		return is_array($d) ? $d : array();
	}

	public static function encodeEffects(array $effects) {
		if (!count($effects)) {
			return '';
		}
		return json_encode(array_values($effects), JSON_UNESCAPED_UNICODE);
	}

	/**
	 * Summe der aktiven Event-Stärken, auf ±eventCap begrenzt.
	 */
	public static function cappedEventStrengthSum(array $effects) {
		$cap = max(1, (int) getConfig('sim_confidence_event_cap'));
		$sum = 0;
		foreach ($effects as $e) {
			if (!is_array($e)) {
				continue;
			}
			$v = isset($e['s']) ? (int) $e['s'] : 0;
			$sum += $v;
		}
		if ($sum > $cap) {
			return $cap;
		}
		if ($sum < -$cap) {
			return -$cap;
		}
		return $sum;
	}

	/**
	 * Effektiver Wert 0–100 für Tier / Anzeige-Balken (Basis + Event-Summe).
	 */
	public static function effectiveValue($base, array $effects) {
		$base = (int) $base;
		if ($base < 1) {
			$base = 50;
		}
		$adj = self::cappedEventStrengthSum($effects);
		return max(0, min(100, $base + $adj));
	}

	public static function attachToSimulationPlayer(SimulationPlayer $player, $base, $effectsJson) {
		if (!self::isEnabled()) {
			$player->confidenceEffective = 50;
			return;
		}
		$player->confidenceEffective = min(100,self::effectiveValue($base,self::decodeEffects($effectsJson)) + (int)$player->team->trainingMatchConfidence);
	}

	/**
	 * Wahrscheinlichkeits-Anpassung in Prozentpunkten (-10 … +10 skalierbar).
	 */
	public static function probabilityModifierPercent($effectiveConfidence) {
		if (!self::isEnabled()) {
			return 0;
		}
		$scale = max(0, (int) getConfig('sim_confidence_scale_pct'));
		if ($scale === 0) {
			return 0;
		}
		$e = (int) $effectiveConfidence;
		$t1 = (int) getConfig('sim_confidence_tier1_max');
		$t2 = (int) getConfig('sim_confidence_tier2_max');
		$t3 = (int) getConfig('sim_confidence_tier3_max');
		$t4 = (int) getConfig('sim_confidence_tier4_max');
		$m1 = (int) getConfig('sim_confidence_mult_tier1');
		$m2 = (int) getConfig('sim_confidence_mult_tier2');
		$m3 = (int) getConfig('sim_confidence_mult_tier3');
		$m4 = (int) getConfig('sim_confidence_mult_tier4');
		$m5 = (int) getConfig('sim_confidence_mult_tier5');
		$raw = 0;
		if ($e <= $t1) {
			$raw = $m1;
		} elseif ($e <= $t2) {
			$raw = $m2;
		} elseif ($e <= $t3) {
			$raw = $m3;
		} elseif ($e <= $t4) {
			$raw = $m4;
		} else {
			$raw = $m5;
		}
		return (int) round($raw * $scale / 100);
	}

	public static function crisisPassFailExtra(SimulationPlayer $player) {
		if (!self::isEnabled()) {
			return 0;
		}
		$th = (int) getConfig('sim_confidence_crisis_threshold');
		if ($player->confidenceEffective < $th) {
			return -(int) getConfig('sim_confidence_crisis_pass_penalty');
		}
		return 0;
	}

	public static function hotStreakPassBonus(SimulationPlayer $player) {
		if (!self::isEnabled()) {
			return 0;
		}
		$th = (int) getConfig('sim_confidence_hot_threshold');
		if ($player->confidenceEffective > $th) {
			return (int) getConfig('sim_confidence_hot_pass_bonus');
		}
		return 0;
	}

	/**
	 * Nach Spiel: Effekte ticken (Perm decay, Temp Spiele--), dann Match-Delta auf w_selbstvertrauen.
	 * @return array<string,string> DB-Spalten für queryUpdate oder leer
	 */
	public static function computeAfterMatchColumns(DbConnection $db, SimulationPlayer $player, $isTeamWinner, $isTie, array $playerinfo, $teamIdForAnalyst) {
		if (!self::isEnabled()) {
			return array();
		}
		$base = isset($playerinfo['w_selbstvertrauen']) ? (int) $playerinfo['w_selbstvertrauen'] : 50;
		if ($base < 1) {
			$base = 50;
		}
		$effects = self::decodeEffects(isset($playerinfo['selbstvertrauen_effects']) ? $playerinfo['selbstvertrauen_effects'] : '');
		$decay = max(0, (int) getConfig('sim_confidence_perm_decay'));
		$newEffects = array();
		foreach ($effects as $e) {
			if (!is_array($e) || !isset($e['s'])) {
				continue;
			}
			$s = (int) $e['s'];
			if (!empty($e['perm'])) {
				if ($s > 0) {
					$s = max(0, $s - $decay);
				} elseif ($s < 0) {
					$s = min(0, $s + $decay);
				}
				if ($s !== 0) {
					$e['s'] = $s;
					$newEffects[] = $e;
				}
			} else {
				$g = isset($e['g']) ? (int) $e['g'] : 0;
				$g--;
				if ($g > 0) {
					$e['g'] = $g;
					$newEffects[] = $e;
				}
			}
		}

		$delta = 0;
		$goals = (int) $player->getGoals();
		$assists = (int) $player->getAssists();
		if ($goals > 0) {
			$delta += $goals * (int) getConfig('sim_confidence_delta_goal');
		}
		if ($assists > 0) {
			$delta += $assists * (int) getConfig('sim_confidence_delta_assist');
		}
		$mark = (float) $player->getMark();
		$gGood = (float) getConfig('sim_confidence_grade_good_max');
		$gBad = (float) getConfig('sim_confidence_grade_bad_min');
		if ($mark <= $gGood) {
			$delta += (int) getConfig('sim_confidence_delta_grade_good');
		}
		if ($mark >= $gBad) {
			$delta += (int) getConfig('sim_confidence_delta_grade_bad');
		}
		$won = (int) $player->getWonTackles();
		$lost = (int) $player->getLostTackles();
		$tw = (int) getConfig('sim_confidence_duels_won_threshold');
		$tl = (int) getConfig('sim_confidence_duels_lost_threshold');
		if ($won >= $tw) {
			$delta += (int) getConfig('sim_confidence_delta_duels_won');
		}
		if ($lost >= $tl) {
			$delta += (int) getConfig('sim_confidence_delta_duels_lost');
		}
		$ps = (int) $player->getPassesSuccessed();
		$pf = (int) $player->getPassesFailed();
		$tot = $ps + $pf;
		if ($tot >= 5) {
			$failPct = (int) round(100 * $pf / $tot);
			if ($failPct >= (int) getConfig('sim_confidence_pass_fail_ratio_pct')) {
				$delta += (int) getConfig('sim_confidence_delta_failpass');
			}
		}
		$pm = (int) $player->penaltyMissesThisMatch;
		if ($pm > 0) {
			$delta += $pm * (int) getConfig('sim_confidence_delta_pen_miss');
		}
		if (!$isTie) {
			if ($isTeamWinner) {
				$delta += (int) getConfig('sim_confidence_delta_win');
			} else {
				$delta += (int) getConfig('sim_confidence_delta_loss');
			}
		}
		$prevStreak = isset($playerinfo['selbstvertrauen_bad_streak']) ? (int) $playerinfo['selbstvertrauen_bad_streak'] : 0;
		if ($mark >= $gBad) {
			if ($prevStreak >= 2) {
				$delta += (int) getConfig('sim_confidence_delta_bad_streak');
			}
			$newStreak = $prevStreak + 1;
		} else {
			$newStreak = 0;
		}

		$negScale = 1.0;
		if ($teamIdForAnalyst > 0 && class_exists('StaffsDataService')) {
			try {
				if ((int) StaffsDataService::getConfigOrDefaultInt('staff_enabled', 1) === 1) {
					$t = StaffsDataService::getActiveStaffByPosition($db, $teamIdForAnalyst, StaffsDataService::POS_ANALYST);
					if ($t) {
						$red = max(0, min(100, (int) getConfig('sim_confidence_analyst_neg_reduce_pct')));
						$negScale = 1.0 - ($red / 100.0);
					}
				}
			} catch (Exception $e) {
			}
		}
		if ($delta < 0) {
			$delta = (int) round($delta * $negScale);
		}

		$maxCh = max(1, (int) getConfig('sim_confidence_max_delta_match'));
		$delta = max(-$maxCh, min($maxCh, $delta));
		$newBase = max(1, min(100, $base + $delta));

		$effJson = self::encodeEffects($newEffects);
		return array(
			'w_selbstvertrauen' => (string) $newBase,
			'selbstvertrauen_effects' => $effJson,
			'selbstvertrauen_bad_streak' => (string) $newStreak,
		);
	}

	public static function applyBenchBonus(DbConnection $db, $playerId) {
		if (!self::isEnabled()) {
			return;
		}
		self::ensureSchema($db);
		$r = $db->querySelect('w_selbstvertrauen,selbstvertrauen_effects', self::TABLE, 'id = %d', (int) $playerId, 1);
		$row = $r->fetch_array();
		$r->free();
		if (!$row) {
			return;
		}
		$b = (int) $row['w_selbstvertrauen'];
		if ($b < 1) {
			$b = 50;
		}
		$bonus = (int) getConfig('sim_confidence_bank_bonus');
		$b = max(1, min(100, $b + $bonus));
		$db->queryUpdate(array('w_selbstvertrauen' => (string) $b), self::TABLE, 'id = %d', (int) $playerId);
	}

	public static function applyInjuryReturnDip(DbConnection $db, $playerId, $oldInjured, $newInjured) {
		if (!self::isEnabled()) {
			return;
		}
		if ($oldInjured <= 0 || $newInjured > 0) {
			return;
		}
		self::ensureSchema($db);
		$d = (int) getConfig('sim_confidence_injury_return_dip');
		if ($d === 0) {
			return;
		}
		$r = $db->querySelect('w_selbstvertrauen', self::TABLE, 'id = %d', (int) $playerId, 1);
		$row = $r->fetch_array();
		$r->free();
		if (!$row) {
			return;
		}
		$b = max(1, min(100, (int) $row['w_selbstvertrauen'] - abs($d)));
		$db->queryUpdate(array('w_selbstvertrauen' => (string) $b), self::TABLE, 'id = %d', (int) $playerId);
	}

	/**
	 * Event-Effekt hinzufügen. $permanent: langsamer Abbau pro Spiel um sim_confidence_perm_decay.
	 */
	public static function addEffect(DbConnection $db, $playerId, $labelKey, $strength, $tempGames, $permanent = FALSE) {
		if (!self::isEnabled()) {
			return;
		}
		self::ensureSchema($db);
		$r = $db->querySelect('selbstvertrauen_effects', self::TABLE, 'id = %d', (int) $playerId, 1);
		$row = $r->fetch_array();
		$r->free();
		$effects = self::decodeEffects($row ? $row['selbstvertrauen_effects'] : '');
		$cap = max(1, (int) getConfig('sim_confidence_event_cap'));
		$sum = 0;
		foreach ($effects as $ex) {
			if (is_array($ex) && isset($ex['s'])) {
				$sum += (int) $ex['s'];
			}
		}
		$st = (int) $strength;
		if ($sum + $st > $cap) {
			$st = $cap - $sum;
		}
		if ($sum + $st < -$cap) {
			$st = -$cap - $sum;
		}
		if ($st === 0) {
			return;
		}
		$effects[] = array(
			'k' => (string) $labelKey,
			's' => $st,
			'perm' => $permanent ? 1 : 0,
			'g' => $permanent ? 0 : max(1, (int) $tempGames),
		);
		$db->queryUpdate(array('selbstvertrauen_effects' => self::encodeEffects($effects)), self::TABLE, 'id = %d', (int) $playerId);
	}

	public static function effectRowsForProfile($effectsJson, $i18n) {
		$out = array();
		foreach (self::decodeEffects($effectsJson) as $e) {
			if (!is_array($e) || !isset($e['k'])) {
				continue;
			}
			$key = 'player_confidence_effect_' . preg_replace('/[^a-z0-9_]/i', '_', (string) $e['k']);
			$label = $i18n->hasMessage($key) ? $i18n->getMessage($key) : (string) $e['k'];
			$s = isset($e['s']) ? (int) $e['s'] : 0;
			$out[] = array('label' => $label, 'value' => $s, 'perm' => !empty($e['perm']), 'games' => isset($e['g']) ? (int) $e['g'] : 0);
		}
		return $out;
	}

	/**
	 * Mittlere Stärke (w_staerke) eines Vereinskaders.
	 *
	 * @return float
	 */
	public static function averageSquadStrengthForTeam(DbConnection $db, $teamId) {
		$r = $db->querySelect('AVG(w_staerke) AS a', 'spieler', 'verein_id = %d AND status = \'1\'', (int) $teamId, 1);
		$row = $r->fetch_array();
		$r->free();
		if (!$row || $row['a'] === null) {
			return 0.0;
		}
		return (float) $row['a'];
	}

	/**
	 * Mittlere Stärke aller Profis einer Liga (Vergleich Auf-/Abstieg).
	 *
	 * @return float
	 */
	public static function averageStrengthAcrossLeague(DbConnection $db, $leagueId) {
		$r = $db->querySelect(
			'AVG(P.w_staerke) AS a',
			'spieler AS P INNER JOIN verein AS V ON V.id = P.verein_id',
			'V.liga_id = %d AND P.status = \'1\'',
			(int) $leagueId,
			1
		);
		$row = $r->fetch_array();
		$r->free();
		if (!$row || $row['a'] === null) {
			return 0.0;
		}
		return (float) $row['a'];
	}

	/**
	 * Nach Vereinswechsel: Kadermittel alt vs. neu (nach DB-Update).
	 */
	public static function onTransferBetweenClubs(DbConnection $db, $playerId, $fromTeamId, $toTeamId, $isLoan = FALSE) {
		if (!self::isEnabled()) {
			return;
		}
		if ($fromTeamId < 1 || $toTeamId < 1 || (int) $fromTeamId === (int) $toTeamId) {
			return;
		}
		if ($isLoan && (int) getConfig('sim_confidence_transfer_apply_loan') !== 1) {
			return;
		}
		self::ensureSchema($db);
		$margin = (float) getConfig('sim_confidence_transfer_strength_margin');
		$oldAvg = self::averageSquadStrengthForTeam($db, (int) $fromTeamId);
		$newAvg = self::averageSquadStrengthForTeam($db, (int) $toTeamId);
		if ($oldAvg <= 0.0 || $newAvg <= 0.0) {
			return;
		}
		$diff = $newAvg - $oldAvg;
		if (abs($diff) < $margin) {
			return;
		}
		$games = max(1, (int) getConfig('sim_confidence_evt_transfer_games'));
		if ($diff > 0) {
			self::addEffect($db, (int) $playerId, 'transfer_up', (int) getConfig('sim_confidence_evt_transfer_up'), $games, FALSE);
		} else {
			self::addEffect($db, (int) $playerId, 'transfer_down', (int) getConfig('sim_confidence_evt_transfer_down'), $games, FALSE);
		}
	}

	/**
	 * Liga-Saisonende: Auf- oder Abstieg anhand mittlerer Ligastärke.
	 */
	public static function onLeagueRelocationForTeamPlayers(DbConnection $db, $teamId, $fromLeagueId, $toLeagueId) {
		if (!self::isEnabled() || (int) $fromLeagueId === (int) $toLeagueId) {
			return;
		}
		self::ensureSchema($db);
		$avgFrom = self::averageStrengthAcrossLeague($db, (int) $fromLeagueId);
		$avgTo = self::averageStrengthAcrossLeague($db, (int) $toLeagueId);
		$gap = (float) getConfig('sim_confidence_league_move_min_gap');
		if ($avgFrom <= 0.0 && $avgTo <= 0.0) {
			return;
		}
		$diff = $avgTo - $avgFrom;
		if (abs($diff) < $gap) {
			return;
		}
		$promoStr = (int) getConfig('sim_confidence_evt_promotion');
		$relStr = (int) getConfig('sim_confidence_evt_relegation');
		$res = $db->querySelect('id', 'spieler', 'verein_id = %d AND status = \'1\'', (int) $teamId);
		if ($diff > 0) {
			while ($row = $res->fetch_array()) {
				self::addEffect($db, (int) $row['id'], 'promotion', $promoStr, 0, TRUE);
			}
		} else {
			while ($row = $res->fetch_array()) {
				self::addEffect($db, (int) $row['id'], 'relegation', $relStr, 0, TRUE);
			}
		}
		$res->free();
	}

	/**
	 * Wenn nach diesem Ligaspiel alle Spiele des Spieltags der Saison berechnet sind: Elf des Spieltags.
	 */
	public static function maybeAwardTeamOfDayAfterLeagueMatch(DbConnection $db, $matchId) {
		if (!self::isEnabled() || (int) getConfig('sim_confidence_team_of_day_enabled') !== 1) {
			return;
		}
		if (!class_exists('TeamOfTheDayModel')) {
			return;
		}
		self::ensureSchema($db);
		$m = $db->querySelect(
			'M.spieltyp AS typ, M.saison_id AS sid, M.spieltag AS spielt',
			'spiel AS M',
			'M.id = %d',
			(int) $matchId,
			1
		);
		$matchRow = $m->fetch_array();
		$m->free();
		if (!$matchRow || $matchRow['typ'] !== 'Ligaspiel' || (int) $matchRow['sid'] < 1 || (int) $matchRow['spielt'] < 1) {
			return;
		}
		$open = $db->querySelect(
			'COUNT(*) AS c',
			'spiel',
			'saison_id = %d AND spieltag = %d AND spieltyp = \'Ligaspiel\' AND berechnet != \'1\'',
			array((int) $matchRow['sid'], (int) $matchRow['spielt']),
			1
		);
		$openRow = $open->fetch_array();
		$open->free();
		if ((int) ($openRow['c'] ?? 0) > 0) {
			return;
		}
		$s = $db->querySelect('liga_id', 'saison', 'id = %d', (int) $matchRow['sid'], 1);
		$seasonRow = $s->fetch_array();
		$s->free();
		if (!$seasonRow) {
			return;
		}
		$leagueId = (int) $seasonRow['liga_id'];
		$ids = TeamOfTheDayModel::getEliteSquadPlayerIdsForMatchday($db, $leagueId, (int) $matchRow['spielt'], (int) $matchRow['sid']);
		$str = (int) getConfig('sim_confidence_evt_award');
		$games = max(1, (int) getConfig('sim_confidence_evt_award_games'));
		foreach ($ids as $pid) {
			self::addEffect($db, $pid, 'team_of_day', $str, $games, FALSE);
		}
	}

	private static function configIntSafe($key, $default) {
		try {
			$v = getConfig($key);
			if ($v === null || $v === '') {
				return $default;
			}
			return (int) $v;
		} catch (Exception $e) {
			return $default;
		}
	}

	/** Untergrenze „rot“ / niedrig (Anzeige und Taktik-Empfehlungen). */
	public static function getDisplayRedBelow() {
		$v = self::configIntSafe('sim_confidence_display_red_below', 40);
		return max(1, min(98, $v));
	}

	/** Obergrenze „grün“ / sehr hoch (Anzeige &amp; Taktik-Empfehlungen). */
	public static function getDisplayGreenAbove() {
		$v = self::configIntSafe('sim_confidence_display_green_above', 85);
		return max(2, min(100, $v));
	}

	/**
	 * Empfehlungen zur Aufstellung nach Selbstvertrauen (nur mit Taktikanalyst und/oder Co-Trainer).
	 *
	 * @param I18n $i18n
	 * @return array<string,mixed>|null
	 */
	public static function getTacticStaffRecommendations(DbConnection $db, $teamId, $i18n) {
		if (!self::isEnabled()) {
			return null;
		}
		self::ensureSchema($db);
		if (!class_exists('StaffsDataService')) {
			return null;
		}
		StaffsDataService::ensureSchema($db);
		$analyst = StaffsDataService::getActiveStaffByPosition($db, (int) $teamId, StaffsDataService::POS_ANALYST);
		$coTrainer = StaffsDataService::getActiveStaffByPosition($db, (int) $teamId, StaffsDataService::POS_CO_TRAINER);
		if (!$analyst && !$coTrainer) {
			return null;
		}
		$redBelow = self::getDisplayRedBelow();
		$greenAbove = self::getDisplayGreenAbove();
		if ($greenAbove <= $redBelow) {
			$greenAbove = $redBelow + 1;
		}
		$hasAnalyst = (bool) $analyst;
		$hasCo = (bool) $coTrainer;
		$useDetailText = $hasAnalyst;
		$skillFactor = 0;
		if ($analyst) {
			$skillFactor = max($skillFactor, (int) $analyst['strength']);
		}
		if ($coTrainer) {
			$skillFactor = max($skillFactor, (int) round((int) $coTrainer['strength'] * 0.85));
		}
		$maxTotal = max(4, min(22, (int) round(4 + $skillFactor / 8)));

		$res = $db->querySelect(
			'id, vorname, nachname, kunstname, w_selbstvertrauen, selbstvertrauen_effects',
			self::TABLE,
			'verein_id = %d AND status = \'1\'',
			(int) $teamId
		);
		$lowCandidates = array();
		$highCandidates = array();
		while ($row = $res->fetch_array()) {
			$base = isset($row['w_selbstvertrauen']) ? (int) $row['w_selbstvertrauen'] : 50;
			if ($base < 1) {
				$base = 50;
			}
			$eff = self::effectiveValue($base, self::decodeEffects(isset($row['selbstvertrauen_effects']) ? $row['selbstvertrauen_effects'] : ''));
			$name = strlen($row['kunstname']) ? $row['kunstname'] : trim($row['vorname'] . ' ' . $row['nachname']);
			if ($eff < $redBelow) {
				$lowCandidates[] = array('name' => $name, 'effective' => $eff);
			} elseif ($eff > $greenAbove) {
				$highCandidates[] = array('name' => $name, 'effective' => $eff);
			}
		}
		$res->free();

		usort($lowCandidates, function ($a, $b) {
			return $a['effective'] - $b['effective'];
		});
		usort($highCandidates, function ($a, $b) {
			return $b['effective'] - $a['effective'];
		});

		$lines = array();
		$n = 0;
		foreach ($lowCandidates as $c) {
			if ($n >= $maxTotal) {
				break;
			}
			$key = $useDetailText ? 'formation_confidence_line_low_detail' : 'formation_confidence_line_low_basic';
			$lines[] = $i18n->getMessage($key, array($c['name'], (int) $c['effective']));
			$n++;
		}
		foreach ($highCandidates as $c) {
			if ($n >= $maxTotal) {
				break;
			}
			$key = $useDetailText ? 'formation_confidence_line_high_detail' : 'formation_confidence_line_high_basic';
			$lines[] = $i18n->getMessage($key, array($c['name'], (int) $c['effective']));
			$n++;
		}

		if (!count($lines)) {
			return null;
		}

		$introKey = 'formation_confidence_rec_intro_both';
		if ($hasAnalyst && !$hasCo) {
			$introKey = 'formation_confidence_rec_intro_analyst';
		} elseif (!$hasAnalyst && $hasCo) {
			$introKey = 'formation_confidence_rec_intro_co';
		}

		return array(
			'intro' => $i18n->getMessage($introKey),
			'lines' => $lines,
			'has_analyst' => $hasAnalyst,
			'has_co_trainer' => $hasCo,
		);
	}
}
