<?php

/**
 * Team hierarchy: influence tiers, pseudo-personalities, cliques, morale snapshot (MVP).
 */
class TeamHierarchyService {

	public static function getLeadThreshold() {
		$v = (int) getConfig('team_hierarchy_lead_threshold');
		return ($v >= 50 && $v <= 99) ? $v : 80;
	}

	public static function getVeryThreshold() {
		$v = (int) getConfig('team_hierarchy_very_threshold');
		return ($v >= 40 && $v < self::getLeadThreshold()) ? $v : 65;
	}

	public static function getInfluentialThreshold() {
		$v = (int) getConfig('team_hierarchy_inf_threshold');
		return ($v >= 20 && $v < self::getVeryThreshold()) ? $v : 40;
	}

	public static function getMaxLeaders() {
		$v = (int) getConfig('team_hierarchy_max_leaders');
		return ($v >= 2 && $v <= 6) ? $v : 4;
	}

	private static function normAgeScore($age) {
		$age = (int) $age;
		$age = max(16, min(40, $age));
		return (int) round((($age - 16) / 24.0) * 100);
	}

	private static function normPlayScore($matches, $maxMatches) {
		$maxMatches = max(1, (int) $maxMatches);
		$m = max(0, (int) $matches);
		return (int) round(min(100.0, ($m / $maxMatches) * 100.0));
	}

	private static function contractStabilityScore($contractMatchesLeft) {
		$c = (int) $contractMatchesLeft;
		if ($c >= 24) {
			return 100;
		}
		if ($c >= 12) {
			return 75;
		}
		if ($c >= 6) {
			return 55;
		}
		return 35;
	}

	public static function computeInfluenceScore(array $player, $maxSeasonMatches) {
		$str = (int) (isset($player['strength']) ? $player['strength'] : 0);
		$str = max(0, min(100, $str));
		$play = self::normPlayScore(isset($player['st_matches']) ? $player['st_matches'] : 0, $maxSeasonMatches);
		$ageN = self::normAgeScore(isset($player['age']) ? $player['age'] : 26);
		$con = self::contractStabilityScore(isset($player['contract_matches']) ? $player['contract_matches'] : 0);
		return (int) round($str * 0.4 + $play * 0.3 + $ageN * 0.2 + $con * 0.1);
	}

	public static function personalityTraitIndex($playerId) {
		return abs((int) crc32('th-trait|' . (int) $playerId)) % 8;
	}

	public static function ageCliqueKey($age) {
		$age = (int) $age;
		if ($age <= 22) {
			return 'young';
		}
		if ($age >= 33) {
			return 'veteran';
		}
		return 'experienced';
	}

	public static function moodClass($satisfaction) {
		$s = (int) $satisfaction;
		if ($s >= 70) {
			return 'good';
		}
		if ($s >= 50) {
			return 'mid';
		}
		return 'bad';
	}

	/**
	 * Verbleibende Vertragsspiele → Loyalitäts-Clique (Sidebar).
	 */
	public static function loyaltyCliqueKey($contractMatchesLeft) {
		$c = (int) $contractMatchesLeft;
		if ($c >= 18) {
			return 'secure';
		}
		if ($c >= 7) {
			return 'normal';
		}
		return 'insecure';
	}

	private static function medianInt(array $values) {
		$values = array_values(array_filter(array_map('intval', $values)));
		sort($values);
		$n = count($values);
		if ($n < 1) {
			return 0;
		}
		return (int) $values[(int) floor(($n - 1) / 2)];
	}

	/**
	 * Saison-Einsätze relativ zum Kader → Rollen-Clique.
	 */
	public static function usageCliqueKey($seasonMatches, $medianSeasonMatches) {
		$sm = max(0, (int) $seasonMatches);
		$med = max(0, (int) $medianSeasonMatches);
		$thresh = max(5, $med);
		if ($sm >= $thresh) {
			return 'regular';
		}
		if ($sm >= 2) {
			return 'rotation';
		}
		return 'peripheral';
	}

	/**
	 * Kapitäns-Moral mit Kader-Zufriedenheit und Hierarchie-Konflikten mischen (Simulation).
	 */
	public static function blendSimulationTeamMorale(WebSoccer $websoccer, DbConnection $db, $teamId, SimulationTeam $team) {
		if ($team->isNationalTeam || $teamId < 1) {
			return;
		}
		if (!class_exists('PlayersDataService') || !class_exists('TeamsDataService')) {
			return;
		}
		$players = PlayersDataService::getPlayersOfTeamById($websoccer, $db, $teamId);
		if (!count($players)) {
			return;
		}
		$captainId = TeamsDataService::getTeamCaptainIdOfTeam($websoccer, $db, $teamId);
		$h = self::buildHierarchy($websoccer, $db, $players, $captainId, '', '');
		$avgSat = (float) $h['hierarchy_avg_morale'];
		$captainMorale = (int) $team->morale;
		$base = ($captainMorale > 0) ? $captainMorale : (int) round($avgSat);
		$blended = (int) round($base * 0.55 + $avgSat * 0.45);
		$badAlerts = 0;
		foreach ($h['hierarchy_alerts'] as $a) {
			if (isset($a['severity']) && $a['severity'] === 'bad') {
				$badAlerts++;
			}
		}
		if ($badAlerts > 0) {
			$blended -= min(14, 7 + $badAlerts * 3);
		}
		if ($avgSat >= 68 && $badAlerts === 0) {
			$blended += 4;
		}
		if (class_exists('TeamEffectsDataService') && TeamEffectsDataService::isEnabled()) {
			try {
				TeamEffectsDataService::ensureSchema($db);
				$moraleFx = TeamEffectsDataService::getActiveMoraleBonusPct($db, (int) $teamId);
				if ($moraleFx != 0.0) {
					$blended += (int) round($moraleFx);
				}
			} catch (Throwable $e) {
				// fail open
			}
		}
		if (class_exists('DressingRoomService') && DressingRoomService::isEnabled()) {
			try {
				$blended += DressingRoomService::getMoraleBonus($db, (int) $teamId);
			} catch (Throwable $e) {
				// fail open
			}
		}
		$team->morale = min(100, max(0, $blended));
	}

	/**
	 * @param DbConnection|array $dbOrPlayers DB (new signature) or players map (legacy callers)
	 * @param array|int|string $playersOrCaptain
	 * @return array template-ready structure
	 */
	public static function buildHierarchy(WebSoccer $websoccer, $dbOrPlayers, $playersOrCaptain = array(), $captainOrManager = 0, $managerOrTeam = '', $teamName = '') {
		$db = null;
		if ($dbOrPlayers instanceof DbConnection) {
			$db = $dbOrPlayers;
			$playersById = is_array($playersOrCaptain) ? $playersOrCaptain : array();
			$captainId = (int) $captainOrManager;
			$managerName = (string) $managerOrTeam;
			$teamName = (string) $teamName;
		} else {
			$playersById = is_array($dbOrPlayers) ? $dbOrPlayers : array();
			$captainId = (int) $playersOrCaptain;
			$managerName = (string) $captainOrManager;
			$teamName = (string) $managerOrTeam;
		}

		$captainId = (int) $captainId;
		$players = array_values($playersById);
		$teamId = 0;
		if (count($players)) {
			$teamId = (int) ($players[0]['team_id'] ?? 0);
		}
		$maxM = 1;
		foreach ($players as $p) {
			$maxM = max($maxM, (int) (isset($p['st_matches']) ? $p['st_matches'] : 0));
		}

		$leadT = self::getLeadThreshold();
		$veryT = self::getVeryThreshold();
		$infT = self::getInfluentialThreshold();
		$maxLeaders = self::getMaxLeaders();

		$enriched = array();
		$sumSat = 0;
		foreach ($players as $p) {
			$pid = (int) $p['id'];
			$inf = self::computeInfluenceScore($p, $maxM);
			$sat = (int) (isset($p['strength_satisfaction']) ? $p['strength_satisfaction'] : 50);
			$sumSat += $sat;
			$cm = (int) (isset($p['contract_matches']) ? $p['contract_matches'] : 0);
			$enriched[] = array_merge($p, array(
				'h_influence' => $inf,
				'h_personality_idx' => self::personalityTraitIndex($pid),
				'h_age_clique' => self::ageCliqueKey(isset($p['age']) ? $p['age'] : 26),
				'h_loyalty_key' => self::loyaltyCliqueKey($cm),
				'h_mood' => self::moodClass($sat),
				'h_is_captain' => ($pid === $captainId),
			));
		}

		$medianSeason = self::medianInt(array_map(function ($row) {
			return (int) (isset($row['st_matches']) ? $row['st_matches'] : 0);
		}, $enriched));
		foreach ($enriched as $i => $row) {
			$sm = (int) (isset($row['st_matches']) ? $row['st_matches'] : 0);
			$enriched[$i]['h_usage_key'] = self::usageCliqueKey($sm, $medianSeason);
		}

		usort($enriched, function ($a, $b) {
			$ia = (int) $a['h_influence'];
			$ib = (int) $b['h_influence'];
			if ($ia === $ib) {
				return (int) $b['strength'] - (int) $a['strength'];
			}
			return $ib - $ia;
		});

		$leadership = array();
		$leadIds = array();
		if ($captainId > 0) {
			foreach ($enriched as $row) {
				if ((int) $row['id'] === $captainId) {
					$leadership[] = $row;
					$leadIds[$captainId] = true;
					break;
				}
			}
		}
		foreach ($enriched as $row) {
			if (count($leadership) >= $maxLeaders) {
				break;
			}
			$pid = (int) $row['id'];
			if (isset($leadIds[$pid])) {
				continue;
			}
			if ((int) $row['h_influence'] >= $leadT) {
				$leadership[] = $row;
				$leadIds[$pid] = true;
			}
		}
		if (!count($leadership) && count($enriched)) {
			$top = $enriched[0];
			$leadership[] = $top;
			$leadIds[(int) $top['id']] = true;
		}

		$very = array();
		$inf = array();
		$rest = array();
		foreach ($enriched as $row) {
			$pid = (int) $row['id'];
			if (isset($leadIds[$pid])) {
				continue;
			}
			$hi = (int) $row['h_influence'];
			if ($hi >= $veryT) {
				$very[] = $row;
			} elseif ($hi >= $infT) {
				$inf[] = $row;
			} else {
				$rest[] = $row;
			}
		}

		$avgSat = count($enriched) ? round($sumSat / count($enriched), 1) : 0.0;

		$byAge = array();
		$byPersonality = array();
		$byLoyalty = array();
		$byUsage = array();
		foreach ($enriched as $row) {
			$ak = isset($row['h_age_clique']) ? (string) $row['h_age_clique'] : 'experienced';
			if (!isset($byAge[$ak])) {
				$byAge[$ak] = array('key' => $ak, 'players' => array());
			}
			$byAge[$ak]['players'][] = $row;

			$pi = (int) (isset($row['h_personality_idx']) ? $row['h_personality_idx'] : 0);
			if (!isset($byPersonality[$pi])) {
				$byPersonality[$pi] = array('trait_idx' => $pi, 'players' => array());
			}
			$byPersonality[$pi]['players'][] = $row;

			$lk = isset($row['h_loyalty_key']) ? (string) $row['h_loyalty_key'] : 'normal';
			if (!isset($byLoyalty[$lk])) {
				$byLoyalty[$lk] = array('key' => $lk, 'players' => array());
			}
			$byLoyalty[$lk]['players'][] = $row;

			$uk = isset($row['h_usage_key']) ? (string) $row['h_usage_key'] : 'rotation';
			if (!isset($byUsage[$uk])) {
				$byUsage[$uk] = array('key' => $uk, 'players' => array());
			}
			$byUsage[$uk]['players'][] = $row;
		}

		$dressingRoom = array('enabled' => false);
		if ($db && $teamId > 0 && class_exists('DressingRoomService')) {
			try {
				$dressingRoom = DressingRoomService::computeForTeam($db, $teamId);
			} catch (Throwable $e) {
				// fail open
			}
		}

		$alerts = array();
		if (count($enriched) && $avgSat < 55) {
			$alerts[] = array('key' => 'team_morale_low', 'severity' => 'warn');
		}
		if (!empty($dressingRoom['has_warning'])) {
			$alerts[] = array('key' => 'dressing_room_low', 'severity' => 'warn');
		}
		$leaderUnhappyId = 0;
		foreach ($leadership as $row) {
			if ((int) $row['strength_satisfaction'] < 48) {
				$leaderUnhappyId = (int) $row['id'];
				$alerts[] = array(
					'key' => 'leader_unhappy',
					'severity' => 'bad',
					'player' => trim($row['firstname'] . ' ' . $row['lastname'])
				);
				break;
			}
		}
		if ($captainId > 0 && $leaderUnhappyId !== $captainId) {
			foreach ($enriched as $row) {
				if ((int) $row['id'] === $captainId && (int) $row['strength_satisfaction'] < 50) {
					$alerts[] = array(
						'key' => 'captain_unhappy',
						'severity' => 'bad',
						'player' => trim($row['firstname'] . ' ' . $row['lastname'])
					);
					break;
				}
			}
		}

		$boss = null;
		foreach ($enriched as $row) {
			if ($boss === null || (int) $row['h_influence'] > (int) $boss['h_influence']) {
				$boss = $row;
			}
		}
		$hiddenBoss = ($boss && $captainId > 0 && (int) $boss['id'] !== $captainId) ? $boss : null;

		$ageList = array_values($byAge);
		$ageOrder = array('young' => 0, 'experienced' => 1, 'veteran' => 2);
		usort($ageList, function ($a, $b) use ($ageOrder) {
			$ka = isset($a['key']) ? $a['key'] : '';
			$kb = isset($b['key']) ? $b['key'] : '';
			return ($ageOrder[$ka] ?? 9) <=> ($ageOrder[$kb] ?? 9);
		});

		$personalityList = array_values($byPersonality);
		usort($personalityList, function ($a, $b) {
			return count($b['players']) <=> count($a['players']);
		});

		$loyaltyList = array_values($byLoyalty);
		$loyaltyOrder = array('secure' => 0, 'normal' => 1, 'insecure' => 2);
		usort($loyaltyList, function ($a, $b) use ($loyaltyOrder) {
			$ka = isset($a['key']) ? $a['key'] : '';
			$kb = isset($b['key']) ? $b['key'] : '';
			return ($loyaltyOrder[$ka] ?? 9) <=> ($loyaltyOrder[$kb] ?? 9);
		});

		$usageList = array_values($byUsage);
		$usageOrder = array('regular' => 0, 'rotation' => 1, 'peripheral' => 2);
		usort($usageList, function ($a, $b) use ($usageOrder) {
			$ka = isset($a['key']) ? $a['key'] : '';
			$kb = isset($b['key']) ? $b['key'] : '';
			return ($usageOrder[$ka] ?? 9) <=> ($usageOrder[$kb] ?? 9);
		});

		return array(
			'hierarchy_manager_name' => (string) $managerName,
			'hierarchy_team_name' => (string) $teamName,
			'hierarchy_avg_morale' => $avgSat,
			'hierarchy_tier_leadership' => $leadership,
			'hierarchy_tier_very' => $very,
			'hierarchy_tier_influential' => $inf,
			'hierarchy_tier_other' => $rest,
			'hierarchy_groups_personality' => $personalityList,
			'hierarchy_groups_loyalty' => $loyaltyList,
			'hierarchy_groups_usage' => $usageList,
			'hierarchy_groups_age' => $ageList,
			'hierarchy_alerts' => $alerts,
			'hierarchy_hidden_boss' => $hiddenBoss,
			'hierarchy_thresholds' => array('lead' => $leadT, 'very' => $veryT, 'inf' => $infT, 'max_leaders' => $maxLeaders),
			'hierarchy_dressing_room' => $dressingRoom,
		);
	}
}
