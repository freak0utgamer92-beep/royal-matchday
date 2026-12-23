<?php
/**
 * „Gegneranalyse“: mit aktivem Taktikanalyst; ein Scout erhöht die Genauigkeit.
 */
class MatchOpponentScoutingAnalysisService {

	const MODE_PREVIEW = 'preview';
	const MODE_FORMATION = 'formation';
	const MODE_LIVE_HALFTIME = 'live_halftime';

	/**
	 * @param array $match Keys u. a. match_id, match_home_id, match_guest_id, match_minutes, match_simulated, match_season_id, match_cup_name
	 * @param array $options mode, opponent_name (optional)
	 * @return array|null
	 */
	public static function buildForUserMatch(I18n $i18n, WebSoccer $websoccer, DbConnection $db, array $match, array $options = array()) {
		if (!class_exists('StaffsDataService')) {
			return NULL;
		}
		if (!StaffsDataService::getConfigOrDefaultInt('staff_enabled', 1)) {
			return NULL;
		}

		self::_ensureMatchContext($db, $match);

		$matchId = (int) (isset($match['match_id']) ? $match['match_id'] : 0);
		$homeId = (int) (isset($match['match_home_id']) ? $match['match_home_id'] : 0);
		$guestId = (int) (isset($match['match_guest_id']) ? $match['match_guest_id'] : 0);
		if ($matchId < 1 || $homeId < 1 || $guestId < 1) {
			return NULL;
		}

		$clubId = (int) $websoccer->getUser()->getClubId($websoccer, $db);
		if ($clubId < 1) {
			return NULL;
		}

		$myTeam = 0;
		$oppId = 0;
		if ($clubId === $homeId) {
			$myTeam = $homeId;
			$oppId = $guestId;
		} elseif ($clubId === $guestId) {
			$myTeam = $guestId;
			$oppId = $homeId;
		} else {
			return NULL;
		}

		$scout = StaffsDataService::getActiveStaffByPosition($db, $myTeam, StaffsDataService::POS_SCOUT);
		$analyst = StaffsDataService::getActiveStaffByPosition($db, $myTeam, StaffsDataService::POS_ANALYST);
		if (!$analyst) {
			return NULL;
		}

		$mode = isset($options['mode']) ? (string) $options['mode'] : self::MODE_PREVIEW;
		$minutes = isset($match['match_minutes']) ? (int) $match['match_minutes'] : 0;
		$simulated = isset($match['match_simulated']) ? (string) $match['match_simulated'] : '0';

		if ($simulated === '1') {
			return NULL;
		}

		if ($mode === self::MODE_LIVE_HALFTIME) {
			// Vor der Pause bleibt die Vorab-Analyse sichtbar; ab Minute 45 wird sie
			// mit den tatsächlichen Matchdaten aktualisiert.
		} else {
			if ($minutes > 0) {
				return NULL;
			}
		}

		$scoutStr = $scout ? (int) $scout['strength'] : 0;
		$analystStr = (int) $analyst['strength'];

		if ($mode === self::MODE_LIVE_HALFTIME && $minutes >= 45) {
			$truth = self::_truthFromLiveSpielRow($db, $matchId, $oppId, $homeId);
		} else {
			$cutoff = min((int)getNowAsTimestamp(),(int)($match['match_date'] ?? 0) ?: (int)getNowAsTimestamp());
			$truth = self::getHistoricalOpponentTactics($db,(int)$oppId,$cutoff,(int)$matchId);
			if (!$truth) return null;
		}

		$seedBase = $matchId * 1103515245 + $myTeam * 65599;
		$seed = $seedBase + ($mode === self::MODE_LIVE_HALFTIME ? 917_523 : 0) + crc32($truth['setup'] . '|' . $truth['source']);

		$accuracy = (int) round(($scout ? 40 : 34) + $scoutStr * 0.21 + $analystStr * 0.27);
		$accuracy += (self::_seedMod($seed, 'acc') % 11) - 5;
		$accuracy=(int)round($accuracy*(1+CampusCenterEffects::rated($db,$myTeam,'analysis',0.10)));
        $accuracy = max(34, min(94, $accuracy));

		$formRoll = self::_seedMod($seed, 'form') % 100;
		$tacRoll = self::_seedMod($seed, 'tac') % 100;
		$prsRoll = self::_seedMod($seed, 'prs') % 100;

		$formThreshold = $accuracy;
		$tacThreshold = $accuracy - 2;
		$prsThreshold = $accuracy - 4;

		$shown = $truth;
		if ($formRoll >= $formThreshold) {
			$shown = self::_mutateFormationTruth($shown, $seed + 11);
		}
		if ($tacRoll >= $tacThreshold) {
			$shown = self::_mutateTacticsTruth($shown, $seed + 29);
		}
		if ($prsRoll >= $prsThreshold) {
			$shown = self::_mutatePressingTruth($shown, $seed + 41);
		}

		$formationWrong = ($formRoll >= $formThreshold);
		$uncertainFormation = $formationWrong || $truth['source'] !== 'saved';

		$oppName = isset($options['opponent_name']) ? (string) $options['opponent_name'] : '';
		if (!strlen($oppName)) {
			$oppName = ($oppId === $homeId)
				? (isset($match['match_home_name']) ? (string) $match['match_home_name'] : '')
				: (isset($match['match_guest_name']) ? (string) $match['match_guest_name'] : '');
		}
		if (!strlen($oppName) && $oppId > 0) {
			$nr = $db->querySelect(array('name' => 'name'), 'verein', 'id = %d', $oppId, 1);
			$nrow = $nr->fetch_array();
			$nr->free();
			if ($nrow && isset($nrow['name'])) {
				$oppName = (string) $nrow['name'];
			}
		}

		$preset = $shown['preset'];
		$formationLabel = self::_formationLabel($i18n, $preset, $shown['setup']);
		if ($uncertainFormation) {
			$formationLabel .= $i18n->getMessage('matchpreview_oppo_uncertain_suffix');
		}

		$recoKey = self::_pickRecommendationKey($truth);
		$recommendation = $i18n->getMessage($recoKey);

		return array(
			'accuracy' => $accuracy,
			'opponent_name' => $oppName,
			'mode' => $mode,
			'formation_label' => $formationLabel,
			'formation_uncertain' => $uncertainFormation,
			'def_tactic' => $i18n->getMessage('formation_tactic_def_' . $shown['tactic_def']),
			'mid_tactic' => $i18n->getMessage('formation_tactic_mid_' . $shown['tactic_mid']),
			'att_tactic' => $i18n->getMessage('formation_tactic_att_' . $shown['tactic_att']),
			'press_def' => $i18n->getMessage('formation_press_' . (int) $shown['press_def']),
			'press_mid' => $i18n->getMessage('formation_press_' . (int) $shown['press_mid']),
			'press_att' => $i18n->getMessage('formation_press_' . (int) $shown['press_att']),
			'recommendation' => $recommendation,
			'disclaimer' => $i18n->getMessage('matchpreview_oppo_disclaimer'),
			'halftime_note' => ($mode === self::MODE_LIVE_HALFTIME && $minutes >= 45) ? $i18n->getMessage('matchpreview_oppo_halftime_note') : '',
		);
	}

	private static function _seedMod($seed, $salt) {
		$h = md5((string) $seed . '|' . (string) $salt);
		return hexdec(substr($h, 0, 7));
	}

	private static function _ensureMatchContext(DbConnection $db, array &$match) {
		$mid = (int) (isset($match['match_id']) ? $match['match_id'] : 0);
		if ($mid < 1) {
			return;
		}
		if (!empty($match['match_home_id']) && !empty($match['match_guest_id'])) {
			return;
		}
		$res = $db->querySelect(
			'home_verein, gast_verein, saison_id, pokalname, minutes, berechnet',
			'spiel',
			'id = %d',
			$mid,
			1
		);
		$row = $res->fetch_array();
		$res->free();
		if (!$row) {
			return;
		}
		$match['match_home_id'] = (int) $row['home_verein'];
		$match['match_guest_id'] = (int) $row['gast_verein'];
		if (!isset($match['match_season_id'])) {
			$match['match_season_id'] = (int) $row['saison_id'];
		}
		if (!isset($match['match_cup_name'])) {
			$match['match_cup_name'] = isset($row['pokalname']) ? (string) $row['pokalname'] : '';
		}
		if (!isset($match['match_minutes'])) {
			$match['match_minutes'] = (int) $row['minutes'];
		}
		if (!isset($match['match_simulated'])) {
			$match['match_simulated'] = (string) $row['berechnet'];
		}
	}

	private static function _defaultTruth() {
		return array(
			'setup' => '4-0-4-0-2-0',
			'preset' => 'f442',
			'tactic_def' => 'deep_line',
			'tactic_mid' => 'short_passing',
			'tactic_att' => 'wings',
			'press_def' => 1,
			'press_mid' => 1,
			'press_att' => 1,
			'source' => 'default',
		);
	}

	private static function _presetFromSetup($setup) {
		$setup = (string) $setup;
		foreach (TacticalSystemService::getPresetSetups() as $pid => $s) {
			if ($s === $setup) {
				return $pid;
			}
		}
		return 'f442';
	}

	/** Published match history only. Future submitted lineups are outside this source. */
	public static function getHistoricalOpponentTactics(DbConnection $db, int $team, int $cutoff, int $matchId): ?array {
		$row = RmdSpotlightService::query($db,"SELECT M.* FROM spiel M
			JOIN verein H ON H.id=M.home_verein JOIN liga LH ON LH.id=H.liga_id
			JOIN verein G ON G.id=M.gast_verein JOIN liga LG ON LG.id=G.liga_id
			WHERE M.berechnet='1' AND M.id<>? AND M.datum BETWEEN 1 AND ?
			AND (M.home_verein=? OR M.gast_verein=?)
			AND ".LeagueVisibilityService::publicLeagueWhere('LH')." AND ".LeagueVisibilityService::publicLeagueWhere('LG')."
			AND (M.liga_id IS NULL OR M.liga_id=0 OR EXISTS (SELECT 1 FROM liga L
				WHERE L.id=M.liga_id AND ".LeagueVisibilityService::publicLeagueWhere('L')."))
			AND ((M.home_verein=? AND TRIM(COALESCE(M.home_setup,''))<>'') OR
			     (M.gast_verein=? AND TRIM(COALESCE(M.gast_setup,''))<>''))
			ORDER BY M.datum DESC,M.id DESC LIMIT 1",[$matchId,$cutoff,$team,$team,$team,$team])[0] ?? null;
		if (!$row) return null;
		$side = (int)$row['home_verein']===$team ? 'home' : 'gast';
		return ['setup'=>(string)$row[$side.'_setup'],'preset'=>(string)($row[$side.'_formation_preset'] ?? ''),
			'tactic_def'=>$row[$side.'_tactic_def'],'tactic_mid'=>$row[$side.'_tactic_mid'],'tactic_att'=>$row[$side.'_tactic_att'],
			'press_def'=>$row[$side.'_press_def'] ?? null,'press_mid'=>$row[$side.'_press_mid'] ?? null,'press_att'=>$row[$side.'_press_att'] ?? null,
			'source'=>'historical','date'=>(int)$row['datum']];
	}

	private static function _truthFromLiveSpielRow(DbConnection $db, $matchId, $oppId, $homeId) {
		$out = self::_defaultTruth();
		$res = $db->querySelect(
			'home_verein, gast_verein, home_setup, gast_setup, home_tactic_def, gast_tactic_def, home_tactic_mid, gast_tactic_mid, '
			. 'home_tactic_att, gast_tactic_att, home_press_def, gast_press_def, home_press_mid, gast_press_mid, home_press_att, gast_press_att',
			'spiel',
			'id = %d',
			(int) $matchId,
			1
		);
		$row = $res->fetch_array();
		$res->free();
		if (!$row) {
			return $out;
		}
		$h = (int) $row['home_verein'];
		$isHome = ((int) $oppId === $h);
		$prefix = $isHome ? 'home' : 'gast';
		$s = $prefix . '_setup';
		if (!strlen((string) (isset($row[$s]) ? $row[$s] : ''))) {
			$out['source'] = 'live_incomplete';
			return $out;
		}
		$out['setup'] = (string) $row[$s];
		$out['tactic_def'] = TacticalSystemService::normalizeDefTactic($row[$prefix . '_tactic_def']);
		$out['tactic_mid'] = TacticalSystemService::normalizeMidTactic($row[$prefix . '_tactic_mid']);
		$out['tactic_att'] = TacticalSystemService::normalizeAttTactic($row[$prefix . '_tactic_att']);
		$out['press_def'] = TacticalSystemService::normalizePressing($row[$prefix . '_press_def']);
		$out['press_mid'] = TacticalSystemService::normalizePressing($row[$prefix . '_press_mid']);
		$out['press_att'] = TacticalSystemService::normalizePressing($row[$prefix . '_press_att']);
		$out['preset'] = self::_presetFromSetup($out['setup']);
		$out['source'] = 'live_match';
		return $out;
	}

	private static function _mutateFormationTruth(array $truth, $seed) {
		$ids = TacticalSystemService::getPresetIds();
		$cur = isset($truth['preset']) ? $truth['preset'] : 'f442';
		$n = count($ids);
		if ($n < 2) {
			return $truth;
		}
		$idx = self::_seedMod($seed, 'pi') % $n;
		if ($ids[$idx] === $cur) {
			$idx = ($idx + 1 + (self::_seedMod($seed, 'pi2') % ($n - 1))) % $n;
		}
		$newId = $ids[$idx];
		$truth['preset'] = $newId;
		$truth['setup'] = TacticalSystemService::setupForPreset($newId);
		return $truth;
	}

	private static function _mutateTacticsTruth(array $truth, $seed) {
		$truth['tactic_def'] = self::_otherKey(TacticalSystemService::getDefTacticKeys(), $truth['tactic_def'], $seed, 'd');
		$truth['tactic_mid'] = self::_otherKey(TacticalSystemService::getMidTacticKeys(), $truth['tactic_mid'], $seed, 'm');
		$truth['tactic_att'] = self::_otherKey(TacticalSystemService::getAttTacticKeys(), $truth['tactic_att'], $seed, 'a');
		return $truth;
	}

	private static function _mutatePressingTruth(array $truth, $seed) {
		$truth['press_def'] = self::_otherPress($truth['press_def'], $seed, 'pd');
		$truth['press_mid'] = self::_otherPress($truth['press_mid'], $seed, 'pm');
		$truth['press_att'] = self::_otherPress($truth['press_att'], $seed, 'pa');
		return $truth;
	}

	private static function _otherKey(array $keys, $current, $seed, $salt) {
		$current = (string) $current;
		$opts = array_values(array_filter($keys, function ($k) use ($current) {
			return (string) $k !== $current;
		}));
		if (!count($opts)) {
			return $current;
		}
		return $opts[self::_seedMod($seed, $salt) % count($opts)];
	}

	private static function _otherPress($current, $seed, $salt) {
		$current = (int) $current;
		$opts = array_diff(array(0, 1, 2), array($current));
		$arr = array_values($opts);
		return $arr[self::_seedMod($seed, $salt) % count($arr)];
	}

	private static function _formationLabel(I18n $i18n, $preset, $setup) {
		$preset = (string) $preset;
		$key = 'formation_preset_' . $preset . '_label';
		if ($i18n->hasMessage($key)) {
			return $i18n->getMessage($key);
		}
		return (string) $setup;
	}

	private static function _pickRecommendationKey(array $t) {
		$pm = (int) $t['press_mid'];
		$pa = (int) $t['press_att'];
		$pd = (int) $t['press_def'];

		if ($pm >= 2 || $pa >= 2) {
			return 'matchpreview_oppo_reco_compact_counter';
		}
		if ((isset($t['tactic_mid']) && $t['tactic_mid'] === 'wing_play') || (isset($t['tactic_att']) && $t['tactic_att'] === 'wings')) {
			return 'matchpreview_oppo_reco_narrow_center';
		}
		if ((isset($t['tactic_mid']) && $t['tactic_mid'] === 'center_play') || (isset($t['tactic_att']) && $t['tactic_att'] === 'center')) {
			return 'matchpreview_oppo_reco_use_wings';
		}
		if (isset($t['tactic_def']) && $t['tactic_def'] === 'high_line') {
			return 'matchpreview_oppo_reco_behind_line';
		}
		if ($pd <= 0 && $pm <= 0) {
			return 'matchpreview_oppo_reco_control_tempo';
		}
		return 'matchpreview_oppo_reco_generic';
	}
}

?>
