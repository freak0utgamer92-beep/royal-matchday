<?php
/******************************************************
 * Spielerprofil: Verletzungshistorie (Timeline, Statistik, Körperzonen).
 ******************************************************/

class PlayerInjuryProfileService {

	const DAYS_PER_MATCH = 3;

	/**
	 * @param WebSoccer $websoccer
	 * @param DbConnection $db
	 * @param int $playerId
	 * @param array<int,array<string,mixed>> $history
	 * @param array<string,mixed> $player
	 * @return array<string,mixed>
	 */
	public static function buildProfilePayload(WebSoccer $websoccer, DbConnection $db, $playerId, array $history, array $player) {
		$playerId = (int) $playerId;
		$active = null;
		if (class_exists('InjuriesDataService')) {
			$active = InjuriesDataService::getProInjuryDetailsForList($db, $playerId);
		}

		$timeline = self::buildTimeline($websoccer, $history);
		$injuryState = self::resolveInjuryState($db, $playerId, $player, $active, $timeline, 'spieler');
		$summary = self::buildSummary($timeline, $player, $active, $injuryState);
		$stats = self::buildStats($timeline);
		$bodyZones = self::buildBodyZones($timeline, $injuryState);
		$health = self::buildHealthStatus($player, $summary, $active, $injuryState);

		return array(
			'has_items' => count($timeline) > 0,
			'timeline' => $timeline,
			'summary' => $summary,
			'stats' => $stats,
			'body_zones' => $bodyZones,
			'health' => $health,
			'active_injury' => $active,
			'injury_state' => $injuryState,
		);
	}

	/**
	 * @param array<int,array<string,mixed>> $history from InjuriesDataService::getHistoryByYouthPlayer
	 * @param array<string,mixed> $player mapped youth profile player (YouthPlayerProfileAdapter)
	 */
	public static function buildYouthProfilePayload(WebSoccer $websoccer, DbConnection $db, $youthPlayerId, array $history, array $player) {
		$youthPlayerId = (int) $youthPlayerId;
		$active = null;
		if (class_exists('InjuriesDataService')) {
			$active = InjuriesDataService::getYouthInjuryDetailsForList($db, $youthPlayerId);
		}

		$timeline = self::buildTimeline($websoccer, $history);
		$injuryState = self::resolveInjuryState($db, $youthPlayerId, $player, $active, $timeline, 'youthplayer');
		$summary = self::buildSummary($timeline, $player, $active, $injuryState);
		$stats = self::buildStats($timeline);
		$bodyZones = self::buildBodyZones($timeline, $injuryState);
		$health = self::buildHealthStatus($player, $summary, $active, $injuryState);

		return array(
			'has_items' => count($timeline) > 0,
			'timeline' => $timeline,
			'summary' => $summary,
			'stats' => $stats,
			'body_zones' => $bodyZones,
			'health' => $health,
			'active_injury' => $active,
			'injury_state' => $injuryState,
		);
	}

	/**
	 * Aktuellen Verletzungsstatus aus DB, aktiver Verletzung und laufender Historie ableiten.
	 *
	 * @return array<string,mixed>
	 */
	public static function resolveInjuryState(DbConnection $db, $playerId, array $player, $active, array $timeline, $scope = 'spieler') {
		$remaining = self::_playerInjuredMatches($player);
		$duration = 0;
		$injuryName = '';
		$bodyZone = '';

		if ($db && $playerId > 0) {
			$table = ($scope === 'youthplayer') ? 'youthplayer' : 'spieler';
			$where = ($scope === 'youthplayer') ? 'id = %d' : 'id = %d AND status = 1';
			$res = $db->querySelect('verletzt', $table, $where, $playerId, 1);
			$row = $res ? $res->fetch_array() : null;
			if ($res) {
				$res->free();
			}
			if ($row) {
				$remaining = max($remaining, (int) ($row['verletzt'] ?? 0));
			}
		}

		if ($active && (int) ($active['remaining_matches'] ?? 0) > 0) {
			$remaining = max($remaining, (int) $active['remaining_matches']);
			$duration = max($duration, (int) ($active['duration_matches'] ?? 0));
			$injuryName = (string) ($active['injury_name'] ?? '');
		}

		$now = function_exists('getNowAsTimestamp') ? (int) getNowAsTimestamp() : time();
		if (count($timeline)) {
			$latest = $timeline[0];
			$startTs = (int) ($latest['sort_ts'] ?? 0);
			$returnTs = (int) ($latest['return_ts'] ?? 0);
			if ($returnTs < 1 && $startTs > 0) {
				$returnTs = $startTs + (int) ($latest['days_out'] ?? 0) * 86400;
			}
			if ($startTs > 0 && $returnTs > $now) {
				$remaining = max($remaining, (int) ($latest['duration_matches'] ?? 1));
				$duration = max($duration, (int) ($latest['duration_matches'] ?? 1));
				if ($injuryName === '') {
					$injuryName = (string) ($latest['injury_name'] ?? '');
				}
				$bodyZone = (string) ($latest['body_zone'] ?? '');
			}
		}

		$isInjured = $remaining > 0;
		if ($duration < 1 && $isInjured) {
			$duration = max(1, $remaining);
		}

		$recoveryPct = 0;
		if ($isInjured && $duration > 0) {
			$recoveryPct = max(0, min(100, (int) round((1.0 - ($remaining / $duration)) * 100.0)));
		}

		return array(
			'is_injured' => $isInjured,
			'remaining_matches' => $remaining,
			'duration_matches' => $duration,
			'recovery_pct' => $recoveryPct,
			'injury_name' => $injuryName,
			'body_zone' => $bodyZone,
		);
	}

	private static function _playerInjuredMatches(array $player) {
		if (isset($player['player_matches_injured'])) {
			return max(0, (int) $player['player_matches_injured']);
		}
		if (isset($player['matches_injured'])) {
			return max(0, (int) $player['matches_injured']);
		}
		if (isset($player['verletzt'])) {
			return max(0, (int) $player['verletzt']);
		}
		return 0;
	}

	/**
	 * @param array<int,array<string,mixed>> $history
	 * @return array<int,array<string,mixed>>
	 */
	public static function buildTimeline(WebSoccer $websoccer, array $history) {
		$events = array();
		foreach ($history as $row) {
			$events[] = self::_eventFromRow($websoccer, $row);
		}
		usort($events, function ($a, $b) {
			return (int) ($b['sort_ts'] ?? 0) - (int) ($a['sort_ts'] ?? 0);
		});
		return $events;
	}

	/**
	 * @param array<int,array<string,mixed>> $timeline
	 * @return array<string,mixed>
	 */
	public static function buildSummary(array $timeline, array $player, $active, array $injuryState = array()) {
		$count = count($timeline);
		$missedMatches = 0;
		$totalDays = 0;
		$maxDays = 0;
		$maxInjury = '';

		foreach ($timeline as $ev) {
			$m = (int) ($ev['duration_matches'] ?? 0);
			$d = (int) ($ev['days_out'] ?? 0);
			$missedMatches += $m;
			$totalDays += $d;
			if ($d > $maxDays) {
				$maxDays = $d;
				$maxInjury = (string) ($ev['injury_name'] ?? '');
			}
		}

		$isInjured = !empty($injuryState['is_injured']);
		$recoveryPct = (int) ($injuryState['recovery_pct'] ?? 0);
		$statusKey = 'fit';
		$statusLabel = 'Fit';
		$statusClass = 'is-fit';
		if ($isInjured) {
			if ($recoveryPct >= 65) {
				$statusKey = 'rehab';
				$statusLabel = 'Im Aufbautraining';
				$statusClass = 'is-rehab';
			} else {
				$statusKey = 'injured';
				$statusLabel = 'Verletzt';
				$statusClass = 'is-injured';
			}
		}

		$proneness = self::_pronenessLevel($count, $timeline, $isInjured);
		$seasonSpan = self::_seasonSpanYears($timeline);
		$riskPct = min(99, max(5, (int) round(($count * 8) / max(1, $seasonSpan) + ($missedMatches / max(1, max(1, $count))) * 1.5)));
		if ($isInjured) {
			$riskPct = min(99, max($riskPct, 55 + (int) round((100 - $recoveryPct) * 0.35)));
		}

		return array(
			'status_key' => $statusKey,
			'status_label' => $statusLabel,
			'status_class' => $statusClass,
			'injury_count' => $count,
			'missed_matches' => $missedMatches,
			'total_days' => $totalDays,
			'total_days_label' => $totalDays . ' Tage',
			'max_days' => $maxDays,
			'max_injury_label' => $maxInjury,
			'proneness' => $proneness['level'],
			'proneness_label' => $proneness['label'],
			'proneness_class' => $proneness['class'],
			'risk_pct' => $riskPct,
		);
	}

	/**
	 * @param array<int,array<string,mixed>> $timeline
	 * @return array<string,mixed>
	 */
	public static function buildStats(array $timeline) {
		$byCategory = array();
		$byZone = array();
		$bySeason = array();
		$totalDays = 0;

		foreach ($timeline as $ev) {
			$cat = (string) ($ev['category'] ?? 'Sonstige');
			$zone = (string) ($ev['body_zone'] ?? 'sonstige');
			$season = (string) ($ev['season_label'] ?? '');
			$days = (int) ($ev['days_out'] ?? 0);
			$totalDays += $days;

			if (!isset($byCategory[$cat])) {
				$byCategory[$cat] = array('count' => 0, 'days' => 0);
			}
			$byCategory[$cat]['count']++;
			$byCategory[$cat]['days'] += $days;

			if (!isset($byZone[$zone])) {
				$byZone[$zone] = array('label' => (string) ($ev['body_zone_label'] ?? $zone), 'days' => 0);
			}
			$byZone[$zone]['days'] += $days;

			if ($season !== '') {
				if (!isset($bySeason[$season])) {
					$bySeason[$season] = 0;
				}
				$bySeason[$season]++;
			}
		}

		$totalEvents = count($timeline);
		$topCategory = array('name' => '—', 'count' => 0, 'pct' => 0);
		foreach ($byCategory as $name => $data) {
			if ($data['count'] > $topCategory['count']) {
				$topCategory = array(
					'name' => $name,
					'count' => $data['count'],
					'pct' => $totalEvents > 0 ? (int) round(($data['count'] * 100) / $totalEvents) : 0,
				);
			}
		}

		$topZone = array('label' => '—', 'days' => 0, 'pct' => 0);
		foreach ($byZone as $data) {
			if ($data['days'] > $topZone['days']) {
				$topZone = array(
					'label' => $data['label'],
					'days' => $data['days'],
					'pct' => $totalDays > 0 ? (int) round(($data['days'] * 100) / $totalDays) : 0,
				);
			}
		}

		$avgDays = count($timeline) > 0 ? round($totalDays / count($timeline), 1) : 0.0;

		krsort($bySeason);
		$seasonChart = array();
		$maxBar = 1;
		foreach ($bySeason as $label => $cnt) {
			if ($cnt > $maxBar) {
				$maxBar = $cnt;
			}
		}
		$i = 0;
		foreach ($bySeason as $label => $cnt) {
			if ($i >= 8) {
				break;
			}
			$seasonChart[] = array(
				'label' => $label,
				'count' => $cnt,
				'pct' => (int) round(($cnt / $maxBar) * 100),
			);
			$i++;
		}
		$seasonChart = array_reverse($seasonChart);

		return array(
			'top_category' => $topCategory,
			'top_zone' => $topZone,
			'avg_days' => $avgDays,
			'avg_days_label' => number_format($avgDays, 1, ',', '.') . ' Tage',
			'season_chart' => $seasonChart,
		);
	}

	/**
	 * @param array<int,array<string,mixed>> $timeline
	 * @return array<string,mixed>
	 */
	public static function buildBodyZones(array $timeline, array $injuryState = array()) {
		$zones = self::_zoneDefinitions();
		$hits = array();
		foreach (array_keys($zones) as $key) {
			$hits[$key] = 0;
		}
		foreach ($timeline as $ev) {
			$key = (string) ($ev['body_zone'] ?? 'sonstige');
			if (!isset($hits[$key])) {
				$hits[$key] = 0;
			}
			$hits[$key] += max(1, (int) ($ev['duration_matches'] ?? 1));
		}

		$maxHit = max(1, max($hits));
		$items = array();
		foreach ($zones as $key => $def) {
			$hit = (int) ($hits[$key] ?? 0);
			$level = 'none';
			if ($hit > 0) {
				$ratio = $hit / $maxHit;
				if ($ratio >= 0.65) {
					$level = 'high';
				} elseif ($ratio >= 0.35) {
					$level = 'mid';
				} else {
					$level = 'low';
				}
			}
			$items[] = array(
				'key' => $key,
				'label' => $def['label'],
				'level' => $level,
				'hits' => $hit,
				'css' => $def['css'],
			);
		}

		$assessment = 'Normal belastbar';
		$assessmentClass = 'is-good';
		if (!empty($injuryState['is_injured'])) {
			$assessment = 'Aktuell verletzt – Belastung reduzieren';
			$assessmentClass = 'is-warn';
			$activeZone = (string) ($injuryState['body_zone'] ?? '');
			if ($activeZone !== '' && isset($hits[$activeZone])) {
				foreach ($items as &$item) {
					if ($item['key'] === $activeZone) {
						$item['level'] = 'high';
					}
				}
				unset($item);
			}
		} elseif ($maxHit >= 20) {
			$assessment = 'Verletzungsanfällig';
			$assessmentClass = 'is-warn';
		} elseif ($maxHit >= 10) {
			$assessment = 'Erhöhte Belastung beachten';
			$assessmentClass = 'is-mid';
		} elseif (count($timeline) === 0) {
			$assessment = 'Keine Vorerkrankungen';
			$assessmentClass = 'is-good';
		}

		return array(
			'zones' => $items,
			'assessment' => $assessment,
			'assessment_class' => $assessmentClass,
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function buildHealthStatus(array $player, array $summary, $active, array $injuryState = array()) {
		$freshness = (int) (isset($player['player_strength_freshness']) ? $player['player_strength_freshness'] : 50);
		$satisfaction = (int) (isset($player['player_strength_satisfaction']) ? $player['player_strength_satisfaction'] : 50);
		$isInjured = !empty($injuryState['is_injured']);
		$recoveryPct = (int) ($injuryState['recovery_pct'] ?? 0);

		$fitnessIndex = max(0, min(100, (int) round(($freshness * 0.7) + ($satisfaction * 0.3))));
		$loadPct = max(0, min(100, $freshness));

		if ($isInjured) {
			$loadPct = max(0, min(100, $recoveryPct));
			$fitnessCap = max(12, min(72, (int) round($freshness * ($recoveryPct / 100.0))));
			$fitnessIndex = min($fitnessIndex, $fitnessCap);
		}

		$conditionLabel = 'Gut';
		$conditionClass = 'is-good';
		if ($isInjured) {
			if ($summary['status_key'] === 'rehab') {
				$conditionLabel = 'Aufbau';
				$conditionClass = 'is-mid';
			} else {
				$conditionLabel = 'Verletzt';
				$conditionClass = 'is-warn';
			}
		} elseif ($summary['status_key'] === 'injured') {
			$conditionLabel = 'Eingeschränkt';
			$conditionClass = 'is-warn';
		} elseif ($freshness < 40) {
			$conditionLabel = 'Müde';
			$conditionClass = 'is-mid';
		}

		$robustLabel = 'Robust';
		if ($isInjured) {
			$robustLabel = 'Derzeit nicht belastbar';
		} elseif ($summary['proneness'] === 'high') {
			$robustLabel = 'Verletzungsanfällig';
		} elseif ($summary['proneness'] === 'mid') {
			$robustLabel = 'Normal belastbar';
		}

		return array(
			'condition_label' => $conditionLabel,
			'condition_class' => $conditionClass,
			'load_pct' => $loadPct,
			'fitness_index' => $fitnessIndex,
			'robust_label' => $robustLabel,
			'freshness' => $freshness,
		);
	}

	private static function _eventFromRow(WebSoccer $websoccer, array $row) {
		$ts = (int) ($row['created_at'] ?? 0);
		$name = (string) ($row['injury_name'] ?? 'Verletzung');
		$category = (string) ($row['category'] ?? 'Sonstige');
		$source = (string) ($row['source'] ?? '');
		$matches = max(1, (int) ($row['duration_matches'] ?? 1));
		$days = $matches * self::DAYS_PER_MATCH;
		$zone = self::resolveBodyZone($name, $category);
		$severity = self::resolveSeverity($matches, $category);

		$returnTs = $ts > 0 ? $ts + ($days * 86400) : 0;

		return array(
			'id' => (int) ($row['id'] ?? 0),
			'sort_ts' => $ts,
			'return_ts' => $returnTs,
			'date_label' => $ts > 0 ? $websoccer->getFormattedDate($ts) : '—',
			'season_label' => self::seasonLabelFromTs($ts),
			'injury_name' => $name,
			'category' => $category,
			'source' => $source,
			'source_label' => self::sourceLabel($source),
			'duration_matches' => $matches,
			'days_out' => $days,
			'days_out_label' => $days . ' Tage',
			'missed_label' => $matches . ' ' . ($matches === 1 ? 'Spieltag' : 'Spieltage'),
			'treatment_label' => self::treatmentLabel($category),
			'return_label' => $returnTs > 0 ? $websoccer->getFormattedDate($returnTs) : '—',
			'body_zone' => $zone['key'],
			'body_zone_label' => $zone['label'],
			'body_icon' => $zone['icon'],
			'severity' => $severity['key'],
			'severity_label' => $severity['label'],
			'severity_class' => $severity['class'],
		);
	}

	public static function seasonLabelFromTs($ts) {
		$ts = (int) $ts;
		if ($ts < 1) {
			return '';
		}
		$y = (int) date('Y', $ts);
		$m = (int) date('n', $ts);
		if ($m >= 7) {
			return 'Saison ' . $y . '/' . substr((string) ($y + 1), 2);
		}
		return 'Saison ' . ($y - 1) . '/' . substr((string) $y, 2);
	}

	public static function sourceLabel($source) {
		$source = (string) $source;
		if ($source === 'training') {
			return 'Training';
		}
		if ($source === 'match') {
			return 'Im Spiel';
		}
		if ($source === 'random') {
			return 'Zufallsereignis';
		}
		if ($source === 'legacy') {
			return 'Vorbestand';
		}
		return $source !== '' ? $source : '—';
	}

	public static function treatmentLabel($category) {
		$cat = mb_strtolower((string) $category, 'UTF-8');
		if (strpos($cat, 'knochen') !== false) {
			return 'Reha / Immobilisation';
		}
		if (strpos($cat, 'band') !== false || strpos($cat, 'kreuz') !== false) {
			return 'Bandage + Reha';
		}
		if (strpos($cat, 'muskel') !== false) {
			return 'Physiotherapie';
		}
		return 'Medizinische Behandlung';
	}

	public static function resolveSeverity($matches, $category) {
		$matches = (int) $matches;
		$cat = mb_strtolower((string) $category, 'UTF-8');
		if ($matches >= 15 || strpos($cat, 'knochen') !== false && $matches >= 10) {
			return array('key' => 'severe', 'label' => 'Schwer', 'class' => 'is-severe');
		}
		if ($matches >= 5) {
			return array('key' => 'mid', 'label' => 'Mittel', 'class' => 'is-mid');
		}
		return array('key' => 'light', 'label' => 'Leicht', 'class' => 'is-light');
	}

	public static function resolveBodyZone($injuryName, $category) {
		$text = mb_strtolower($injuryName . ' ' . $category, 'UTF-8');
		$rules = array(
			'knie' => array('knie', 'kreuzband', 'menisk', 'patella', 'knorpel'),
			'oberschenkel' => array('oberschenkel', 'adduktor', 'leiste', 'hüftbeuger', 'muskelfaser', 'muskelbündel', 'muskelzerr', 'muskelver'),
			'wade' => array('wade', 'achilles', 'waden'),
			'sprunggelenk' => array('sprunggelenk', 'knöchel', 'fuß', 'mittelfuß', 'zeh'),
			'arm' => array('arm', 'hand', 'ellenbogen', 'schulter', 'schlüsselbein'),
			'ruecken' => array('rücken', 'ruecken', 'wirbel'),
			'kopf' => array('kopf', 'gehirn', 'nasen', 'kiefer', 'auge'),
			'brust' => array('rippe', 'brust', 'sternum'),
		);
		foreach ($rules as $key => $words) {
			foreach ($words as $w) {
				if (strpos($text, $w) !== false) {
					$def = self::_zoneDefinitions();
					return array(
						'key' => $key,
						'label' => $def[$key]['label'],
						'icon' => $def[$key]['icon'],
					);
				}
			}
		}
		if (strpos($text, 'muskel') !== false) {
			return array('key' => 'oberschenkel', 'label' => 'Muskulatur', 'icon' => 'icon-resize-vertical');
		}
		return array('key' => 'sonstige', 'label' => 'Sonstige', 'icon' => 'icon-medkit');
	}

	private static function _zoneDefinitions() {
		return array(
			'kopf' => array('label' => 'Kopf', 'icon' => 'icon-user', 'css' => 'zone-head'),
			'arm' => array('label' => 'Arm / Schulter', 'icon' => 'icon-hand-right', 'css' => 'zone-arm'),
			'ruecken' => array('label' => 'Rücken', 'icon' => 'icon-align-justify', 'css' => 'zone-back'),
			'brust' => array('label' => 'Brust / Rippen', 'icon' => 'icon-heart', 'css' => 'zone-chest'),
			'oberschenkel' => array('label' => 'Oberschenkel', 'icon' => 'icon-resize-vertical', 'css' => 'zone-thigh'),
			'knie' => array('label' => 'Knie', 'icon' => 'icon-circle', 'css' => 'zone-knee'),
			'wade' => array('label' => 'Wade', 'icon' => 'icon-minus', 'css' => 'zone-calf'),
			'sprunggelenk' => array('label' => 'Sprunggelenk / Fuß', 'icon' => 'icon-arrow-down', 'css' => 'zone-ankle'),
			'sonstige' => array('label' => 'Sonstige', 'icon' => 'icon-medkit', 'css' => 'zone-other'),
		);
	}

	private static function _pronenessLevel($count, array $timeline, $currentlyInjured = false) {
		if ($currentlyInjured) {
			return array('level' => 'mid', 'label' => 'Erhöht (aktuell verletzt)', 'class' => 'is-mid');
		}
		$years = max(1, self::_seasonSpanYears($timeline));
		$perYear = $count / $years;
		if ($perYear >= 3.5 || $count >= 15) {
			return array('level' => 'high', 'label' => 'Hoch', 'class' => 'is-high');
		}
		if ($perYear >= 1.8 || $count >= 8) {
			return array('level' => 'mid', 'label' => 'Mittel', 'class' => 'is-mid');
		}
		return array('level' => 'low', 'label' => 'Niedrig', 'class' => 'is-low');
	}

	private static function _seasonSpanYears(array $timeline) {
		if (!count($timeline)) {
			return 1;
		}
		$min = PHP_INT_MAX;
		$max = 0;
		foreach ($timeline as $ev) {
			$ts = (int) ($ev['sort_ts'] ?? 0);
			if ($ts < 1) {
				continue;
			}
			if ($ts < $min) {
				$min = $ts;
			}
			if ($ts > $max) {
				$max = $ts;
			}
		}
		if ($max <= $min) {
			return 1;
		}
		return max(1, (int) ceil(($max - $min) / (365 * 86400)));
	}
}
