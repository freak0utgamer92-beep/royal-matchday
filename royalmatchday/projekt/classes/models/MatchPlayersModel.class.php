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

if (!class_exists('MatchPitchReportService', false)) {
	require_once dirname(__FILE__) . '/../services/MatchPitchReportService.class.php';
}
if (!class_exists('MatchPlayerStatsConsistencyService', false)) {
	require_once dirname(__FILE__) . '/../services/MatchPlayerStatsConsistencyService.class.php';
}

/**
 * Provides players and their statistics of a match.
 */
class MatchPlayersModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	/**
	 * (non-PHPdoc)
	 * @see IModel::renderView()
	 */
	public function renderView() {
		return TRUE;
	}

	/**
	 * (non-PHPdoc)
	 * @see IModel::getTemplateParameters()
	 */
	public function getTemplateParameters() {

		$matchId = (int) $this->_websoccer->getRequestParameter("id");
		if ($matchId < 1 || !LeagueVisibilityService::canUserSeeFixture($this->_db,$matchId,$this->_websoccer)) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}

		$match = MatchesDataService::getMatchById($this->_websoccer, $this->_db, $matchId, FALSE, TRUE);
		if (!empty($match["match_simulated"])) {
			MatchPlayerStatsConsistencyService::syncMatch($this->_db, $matchId);
		}

		$home_players = MatchesDataService::getMatchReportPlayerRecords($this->_websoccer, $this->_db,
				$matchId, $match["match_home_id"]);
		$guest_players = MatchesDataService::getMatchReportPlayerRecords($this->_websoccer, $this->_db,
				$matchId, $match["match_guest_id"]);
		$home_bench_players = MatchesDataService::getMatchReportBenchPlayerRecords($this->_websoccer, $this->_db,
				$matchId, $match["match_home_id"]);
		$guest_bench_players = MatchesDataService::getMatchReportBenchPlayerRecords($this->_websoccer, $this->_db,
				$matchId, $match["match_guest_id"]);

		$home_players = self::dedupePlayersById($home_players);
		$guest_players = self::dedupePlayersById($guest_players);
		$home_bench_players = self::dedupePlayersById($home_bench_players);
		$guest_bench_players = self::dedupePlayersById($guest_bench_players);
		self::sanitizeMatchReportPlayerStats($home_players);
		self::sanitizeMatchReportPlayerStats($guest_players);
		self::sanitizeMatchReportPlayerStats($home_bench_players);
		self::sanitizeMatchReportPlayerStats($guest_bench_players);

		$home_all_for_pitch = self::dedupePlayersById(array_merge($home_players, $home_bench_players));
		$guest_all_for_pitch = self::dedupePlayersById(array_merge($guest_players, $guest_bench_players));

		$home_bench_players = self::removePlayersWithIds($home_bench_players, self::extractPlayerIds($home_players));
		$guest_bench_players = self::removePlayersWithIds($guest_bench_players, self::extractPlayerIds($guest_players));

		$matchMinutes = isset($match["match_minutes"]) ? (int) $match["match_minutes"] : 0;
		if (!empty($match["match_simulated"]) && $matchMinutes > 0) {
			list($home_players, $home_bench_players) = self::splitLineupAndSubstitutes($home_players, $home_bench_players, $matchMinutes);
			list($guest_players, $guest_bench_players) = self::splitLineupAndSubstitutes($guest_players, $guest_bench_players, $matchMinutes);
			$home_bench_players = self::removePlayersWithIds($home_bench_players, self::extractPlayerIds($home_players));
			$guest_bench_players = self::removePlayersWithIds($guest_bench_players, self::extractPlayerIds($guest_players));
			$home_bench_players = self::sortBenchPlayersByPosition($home_bench_players);
			$guest_bench_players = self::sortBenchPlayersByPosition($guest_bench_players);
		}

		$home_substitution_timeline = array();
		$guest_substitution_timeline = array();
		if (!empty($match["match_simulated"])) {
			$home_substitution_timeline = self::buildSubstitutionTimeline($this->_db, $match, 'home');
			$guest_substitution_timeline = self::buildSubstitutionTimeline($this->_db, $match, 'guest');
			if (!class_exists('MatchPitchReportService', false)) {
				require_once dirname(__FILE__) . '/../services/MatchPitchReportService.class.php';
			}
			$home_substitution_timeline = MatchPitchReportService::sanitizeExecutedSubstitutionTimeline($home_substitution_timeline);
			$guest_substitution_timeline = MatchPitchReportService::sanitizeExecutedSubstitutionTimeline($guest_substitution_timeline);
			$home_substitution_timeline = MatchPitchReportService::attachPlayersToSubstitutionTimeline($home_substitution_timeline, $home_all_for_pitch);
			$guest_substitution_timeline = MatchPitchReportService::attachPlayersToSubstitutionTimeline($guest_substitution_timeline, $guest_all_for_pitch);
		}

		// check if any player is member of team of the day
		$teamOfTheDaySeasonId = (int) ($match["match_season_id"] ?? 0);
		$teamOfTheDayMatchday = (int) ($match["match_matchday"] ?? 0);
		if (!empty($match["match_simulated"]) && $teamOfTheDaySeasonId > 0 && $teamOfTheDayMatchday > 0) {
			$topPlayerIds = array();
			$result = null;
			try {
				$sql = 'SELECT player_id FROM teamoftheday WHERE season_id = '
					. $teamOfTheDaySeasonId . ' AND matchday = ' . $teamOfTheDayMatchday;
				$result = $this->_db->connection->query($sql);
				while ($result && ($topmember = $result->fetch_assoc())) {
					$topPlayerIds[] = (int) $topmember["player_id"];
				}
			} catch (Throwable $e) {
				// Eine optionale Team-des-Spieltags-Markierung darf die Aufstellung nicht blockieren.
			} finally {
				if ($result) {
					$result->free();
				}
			}

			if (count($topPlayerIds)) {
				self::markTeamOfTheDay($home_players, $home_bench_players, $topPlayerIds);
				self::markTeamOfTheDay($guest_players, $guest_bench_players, $topPlayerIds);
			}
		}

		$home_pitch_nodes = array();
		$guest_pitch_nodes = array();
		$home_pitch_bench_players = array();
		$guest_pitch_bench_players = array();
		$homeFormationLabel = '';
		$guestFormationLabel = '';
		try {
			if (!class_exists('MatchPitchReportService', false)) {
				require_once dirname(__FILE__) . '/../services/MatchPitchReportService.class.php';
			}
			$homeFormation = MatchesDataService::getMatchFormationRow($this->_db, $matchId, $match['match_home_id']);
			$guestFormation = MatchesDataService::getMatchFormationRow($this->_db, $matchId, $match['match_guest_id']);
			$homeSetupFb = isset($match['match_home_setup']) ? (string) $match['match_home_setup'] : '';
			$guestSetupFb = isset($match['match_guest_setup']) ? (string) $match['match_guest_setup'] : '';
			$homeFormation = MatchPitchReportService::enrichFormationPresetFromClubFallback(
				$this->_websoccer, $this->_db, $homeFormation, (int) $match['match_home_id'], $homeSetupFb
			);
			$guestFormation = MatchPitchReportService::enrichFormationPresetFromClubFallback(
				$this->_websoccer, $this->_db, $guestFormation, (int) $match['match_guest_id'], $guestSetupFb
			);
			$homePresetOrder = MatchPitchReportService::resolvePresetForProSide($homeFormation, $homeSetupFb);
			$guestPresetOrder = MatchPitchReportService::resolvePresetForProSide($guestFormation, $guestSetupFb);
			$homeOrdered = MatchPitchReportService::orderLineupByFormationSlots($homeFormation, $home_all_for_pitch);
			$guestOrdered = MatchPitchReportService::orderLineupByFormationSlots($guestFormation, $guest_all_for_pitch);
			$homeOrdered = self::supplementOrderedLineupFromStarters($homeOrdered, $home_players);
			$guestOrdered = self::supplementOrderedLineupFromStarters($guestOrdered, $guest_players);
			if (count($homeOrdered) < 1 && count($home_players)) {
				$homeOrdered = MatchPitchReportService::orderLineupFromFormationTable($homeFormation, $home_all_for_pitch, true, $homePresetOrder);
			}
			if (count($guestOrdered) < 1 && count($guest_players)) {
				$guestOrdered = MatchPitchReportService::orderLineupFromFormationTable($guestFormation, $guest_all_for_pitch, true, $guestPresetOrder);
			}
			if (count($homeOrdered) < 1 && count($home_players)) {
				$homePresetFb = MatchPitchReportService::resolvePresetForProSide($homeFormation, $homeSetupFb);
				$homeOrdered = array_values($home_players);
				$homeFormation = MatchPitchReportService::buildFormationSnapshotFromOrderedLineup($homeOrdered, $homePresetFb);
				$homeFormation = MatchPitchReportService::fillMissingSlotPositionsFromPreset($homeFormation, $homePresetFb);
			}
			if (count($guestOrdered) < 1 && count($guest_players)) {
				$guestPresetFb = MatchPitchReportService::resolvePresetForProSide($guestFormation, $guestSetupFb);
				$guestOrdered = array_values($guest_players);
				$guestFormation = MatchPitchReportService::buildFormationSnapshotFromOrderedLineup($guestOrdered, $guestPresetFb);
				$guestFormation = MatchPitchReportService::fillMissingSlotPositionsFromPreset($guestFormation, $guestPresetFb);
			}
			MatchPitchReportService::enrichPlayersWithSubstitutionTimeline($homeOrdered, $home_substitution_timeline);
			MatchPitchReportService::enrichPlayersWithSubstitutionTimeline($guestOrdered, $guest_substitution_timeline);
			$homeBenchOrdered = MatchPitchReportService::orderBenchFromFormationTable($homeFormation, $home_all_for_pitch);
			$guestBenchOrdered = MatchPitchReportService::orderBenchFromFormationTable($guestFormation, $guest_all_for_pitch);
			$home_pitch_bench_players = MatchPitchReportService::filterBenchPlayersNotSubstitutedIn(
				$homeBenchOrdered, $home_substitution_timeline
			);
			$guest_pitch_bench_players = MatchPitchReportService::filterBenchPlayersNotSubstitutedIn(
				$guestBenchOrdered, $guest_substitution_timeline
			);
			MatchPitchReportService::enrichPlayersWithSubstitutionTimeline($home_players, $home_substitution_timeline);
			MatchPitchReportService::enrichPlayersWithSubstitutionTimeline($guest_players, $guest_substitution_timeline);
			// Eingewechselte Spieler stehen in der Detailansicht auf der Bank. Auch
			// diese Zeilen brauchen deshalb Minute und ausgewechselten Gegenpart.
			MatchPitchReportService::enrichPlayersWithSubstitutionTimeline($home_bench_players, $home_substitution_timeline);
			MatchPitchReportService::enrichPlayersWithSubstitutionTimeline($guest_bench_players, $guest_substitution_timeline);
			if (MatchPitchReportService::needsPitchFormationSnapshot($homeFormation)) {
				$homeFormation = MatchPitchReportService::buildFormationSnapshotFromOrderedLineup(
					$homeOrdered,
					MatchPitchReportService::resolvePresetForProSide($homeFormation, $homeSetupFb)
				);
			}
			if (MatchPitchReportService::needsPitchFormationSnapshot($guestFormation)) {
				$guestFormation = MatchPitchReportService::buildFormationSnapshotFromOrderedLineup(
					$guestOrdered,
					MatchPitchReportService::resolvePresetForProSide($guestFormation, $guestSetupFb)
				);
			}
			$homePreset = MatchPitchReportService::resolvePresetForProSide($homeFormation, $homeSetupFb);
			$guestPreset = MatchPitchReportService::resolvePresetForProSide($guestFormation, $guestSetupFb);
			if (strlen($homePreset)) {
				$homeFormation['formation_preset'] = $homePreset;
			}
			if (strlen($guestPreset)) {
				$guestFormation['formation_preset'] = $guestPreset;
			}
			$homeFormation = MatchPitchReportService::injectSlotPositionsFromOrderedLineup($homeFormation, $homeOrdered, $homePreset);
			$guestFormation = MatchPitchReportService::injectSlotPositionsFromOrderedLineup($guestFormation, $guestOrdered, $guestPreset);
			$home_pitch_nodes = MatchPitchReportService::buildSlotNodesForMatchReport($homeOrdered, 'home', $homePreset, $homeFormation);
			$guest_pitch_nodes = MatchPitchReportService::buildSlotNodesForMatchReport($guestOrdered, 'guest', $guestPreset, $guestFormation);
			$homeFormationLabel = MatchPitchReportService::formationDisplayLabelFromLineup($homeOrdered, $homePreset, $homeFormation);
			$guestFormationLabel = MatchPitchReportService::formationDisplayLabelFromLineup($guestOrdered, $guestPreset, $guestFormation);
		} catch (Throwable $e) {
			// Pitch-Layout ist optional; Spielerlisten bleiben erhalten.
		}
		$all_players_stats_blocks = self::dedupePlayersById(array_merge(
			$home_players,
			$home_bench_players,
			$guest_players,
			$guest_bench_players,
			$home_pitch_bench_players,
			$guest_pitch_bench_players
		));
		foreach (array_merge($home_pitch_nodes, $guest_pitch_nodes) as $node) {
			if (!isset($node['player']) || !is_array($node['player'])) {
				continue;
			}
			$all_players_stats_blocks = self::dedupePlayersById(array_merge(
				$all_players_stats_blocks,
				array($node['player'])
			));
		}
		$minimumGradeMinutes = (int) getConfig('sim_played_min_minutes');
		$homeLineupSummary = self::buildLineupSummary($home_players, $minimumGradeMinutes);
		$guestLineupSummary = self::buildLineupSummary($guest_players, $minimumGradeMinutes);

		return array(
			"match" => $match,
			"home_players" => $home_players,
			"guest_players" => $guest_players,
			"home_bench_players" => $home_bench_players,
			"guest_bench_players" => $guest_bench_players,
			"home_substitution_timeline" => $home_substitution_timeline,
			"guest_substitution_timeline" => $guest_substitution_timeline,
			"home_pitch_nodes" => $home_pitch_nodes,
			"guest_pitch_nodes" => $guest_pitch_nodes,
			"home_pitch_bench_players" => $home_pitch_bench_players,
			"guest_pitch_bench_players" => $guest_pitch_bench_players,
			"all_players_stats_blocks" => $all_players_stats_blocks,
			"home_lineup_summary" => $homeLineupSummary,
			"guest_lineup_summary" => $guestLineupSummary,
			"home_formation_label" => $homeFormationLabel,
			"guest_formation_label" => $guestFormationLabel
		);
	}

	private static function buildLineupSummary(array $players, $minimumGradeMinutes) {
		$ageSum = 0.0;
		$strengthSum = 0.0;
		$gradeSum = 0.0;
		$gradeCount = 0;
		$best = null;
		$worst = null;
		$count = count($players);
		foreach ($players as $player) {
			$ageSum += (float) ($player['age'] ?? 0);
			$strengthSum += (float) ($player['strength'] ?? 0);
			$minutes = (int) ($player['minutesPlayed'] ?? 0);
			$grade = (float) ($player['grade'] ?? 0);
			if ($grade <= 0 || ($minimumGradeMinutes > 0 && $minutes > 0 && $minutes < $minimumGradeMinutes)) {
				continue;
			}
			$gradeSum += $grade;
			$gradeCount++;
			if ($best === null || $grade < (float) $best['grade']) {
				$best = $player;
			}
			if ($worst === null || $grade > (float) $worst['grade']) {
				$worst = $player;
			}
		}
		return array(
			'average_age' => $count > 0 ? $ageSum / $count : 0,
			'average_strength' => $count > 0 ? $strengthSum / $count : 0,
			'average_grade' => $gradeCount > 0 ? $gradeSum / $gradeCount : 0,
			'best' => $best,
			'worst' => $worst
		);
	}

	/**
	 * Startelf oben: nur Spieler, die nicht als Einwechselspieler ins Spiel kamen.
	 * Eingewechselte Spieler unter Ersatzbank (mit ↑), zusammen mit der Bank.
	 *
	 * @param array $fieldPlayers Spieler mit feld != Ersatzbank
	 * @param array $benchPlayers Spieler Ersatzbank
	 * @param int $matchMinutes
	 * @return array
	 */
	private static function splitLineupAndSubstitutes(array $fieldPlayers, array $benchPlayers, $matchMinutes) {
		$mm = (int) $matchMinutes;
		if ($mm < 1) {
			$mm = 90;
		}
		$lineup = array();
		$subbedIn = array();
		foreach ($fieldPlayers as $p) {
			$ps = isset($p['playstatus']) ? $p['playstatus'] : '';
			$mp = isset($p['minutesPlayed']) ? (int) $p['minutesPlayed'] : 0;
			$isSubIn = ($ps !== 'Ersatzbank' && $ps !== 'Ausgewechselt' && $mp > 0 && $mp < $mm);
			if ($isSubIn) {
				$p['isSubstituteIn'] = true;
				$p['substituteInMinute'] = $mm - $mp + 1;
				$subbedIn[] = $p;
			} else {
				$lineup[] = $p;
			}
		}
		$merged = self::dedupePlayersById(array_merge($subbedIn, $benchPlayers));
		return array($lineup, $merged);
	}

	/**
	 * @param array<int,array<string,mixed>> $players
	 */
	private static function sanitizeMatchReportPlayerStats(array &$players) {
		if (!class_exists('MatchPitchReportService', false)) {
			require_once dirname(__FILE__) . '/../services/MatchPitchReportService.class.php';
		}
		foreach ($players as &$p) {
			$min = (int) ($p['minutesPlayed'] ?? 0);
			$p['run_distance_m'] = MatchPitchReportService::sanitizeRunDistanceMeters(
				$p['run_distance_m'] ?? 0,
				$min
			);
		}
		unset($p);
	}

	private static function dedupePlayersById(array $players) {
		$uniq = array();
		foreach ($players as $player) {
			$id = isset($player['id']) ? (int) $player['id'] : 0;
			if ($id < 1) {
				continue;
			}
			if (isset($uniq[$id])) {
				$uniq[$id] = self::mergePlayerRowForStats($uniq[$id], $player);
			} else {
				$uniq[$id] = $player;
			}
		}
		return array_values($uniq);
	}

	/**
	 * @param array<string,mixed> $base
	 * @param array<string,mixed> $extra
	 * @return array<string,mixed>
	 */
	/**
	 * Fehlende Startelf-Spieler anhängen (ohne falsche Slot-Zuordnung per Minuten).
	 *
	 * @param array<int,array<string,mixed>> $ordered
	 * @param array<int,array<string,mixed>> $starters
	 * @return array<int,array<string,mixed>>
	 */
	private static function supplementOrderedLineupFromStarters(array $ordered, array $starters) {
		if (count($ordered) >= 11 || count($starters) < 1) {
			return $ordered;
		}
		$seen = array();
		foreach ($ordered as $p) {
			$id = isset($p['id']) ? (int) $p['id'] : 0;
			if ($id > 0) {
				$seen[$id] = true;
			}
		}
		foreach ($starters as $p) {
			$id = isset($p['id']) ? (int) $p['id'] : 0;
			if ($id < 1 || isset($seen[$id])) {
				continue;
			}
			$ordered[] = $p;
			$seen[$id] = true;
			if (count($ordered) >= 11) {
				break;
			}
		}
		return $ordered;
	}

	private static function mergePlayerRowForStats(array $base, array $extra) {
		foreach ($extra as $key => $value) {
			if (!array_key_exists($key, $base) || $base[$key] === '' || $base[$key] === null) {
				$base[$key] = $value;
				continue;
			}
			if (is_numeric($value) && (float) $value > 0 && (!is_numeric($base[$key]) || (float) $base[$key] < 1)) {
				$base[$key] = $value;
			}
		}
		return $base;
	}

	private static function extractPlayerIds(array $players) {
		$ids = array();
		foreach ($players as $player) {
			if (isset($player['id'])) {
				$ids[] = (int) $player['id'];
			}
		}
		return array_values(array_unique($ids));
	}

	private static function removePlayersWithIds(array $players, array $removeIds) {
		$removeMap = array_fill_keys($removeIds, true);
		$out = array();
		foreach ($players as $player) {
			$id = isset($player['id']) ? (int) $player['id'] : 0;
			if ($id < 1 || isset($removeMap[$id])) {
				continue;
			}
			$out[] = $player;
		}
		return $out;
	}

	/**
	 * Ersatzbank: gleiche Reihenfolge wie in der Formation (Hauptposition T, LV, …).
	 *
	 * @param array $players
	 * @return array
	 */
	private static function sortBenchPlayersByPosition(array $players) {
		if (!count($players)) {
			return $players;
		}
		$order = array(
			'T' => '01', 'LV' => '02', 'IV' => '03', 'RV' => '04', 'DM' => '05',
			'LM' => '06', 'ZM' => '07', 'RM' => '08', 'OM' => '09', 'LS' => '10', 'MS' => '11', 'RS' => '12'
		);
		usort($players, function ($a, $b) use ($order) {
			$ka = self::benchPositionSortKey($a, $order);
			$kb = self::benchPositionSortKey($b, $order);
			$c = strcmp($ka, $kb);
			if ($c !== 0) {
				return $c;
			}
			return (int) $a['id'] - (int) $b['id'];
		});
		return $players;
	}

	/**
	 * @param array $order
	 * @return string
	 */
	private static function benchPositionSortKey(array $player, array $order) {
		$pm = isset($player['position_main']) ? trim((string) $player['position_main']) : '';
		if (strlen($pm) && isset($order[$pm])) {
			return $order[$pm];
		}
		$pos = isset($player['position']) ? (string) $player['position'] : '';
		return '99_' . $pos;
	}

	/**
	 * Wechsel aus spiel (home_w* / gast_w*) nach Minute sortiert, mit Namen.
	 *
	 * @param DbConnection $db
	 * @param array $match getMatchById
	 * @param string $side home|guest
	 * @return array
	 */
	private static function buildSubstitutionTimeline($db, array $match, $side) {
		$prefix = ($side === 'guest') ? 'match_guest' : 'match_home';
		$raw = array();
		for ($i = 1; $i <= 5; $i++) {
			$outKey = $prefix . '_sub' . $i . '_out';
			$inKey = $prefix . '_sub' . $i . '_in';
			$minKey = $prefix . '_sub' . $i . '_minute';
			$outId = isset($match[$outKey]) ? (int) $match[$outKey] : 0;
			$inId = isset($match[$inKey]) ? (int) $match[$inKey] : 0;
			if ($outId < 1 || $inId < 1) {
				continue;
			}
			$m = isset($match[$minKey]) ? (int) $match[$minKey] : 0;
			if ($m < 1 || $m > 125) {
				continue;
			}
			$raw[] = array('minute' => $m, 'out_id' => $outId, 'in_id' => $inId);
		}
		usort($raw, function ($a, $b) {
			if ($a['minute'] !== $b['minute']) {
				return $a['minute'] - $b['minute'];
			}
			return $a['out_id'] - $b['out_id'];
		});
		$ids = array();
		foreach ($raw as $row) {
			$ids[] = $row['out_id'];
			$ids[] = $row['in_id'];
		}
		$names = MatchesDataService::getPlayerDisplayNamesByIds($db, $ids);
		$out = array();
		foreach ($raw as $row) {
			$oid = $row['out_id'];
			$iid = $row['in_id'];
			$out[] = array(
				'minute' => $row['minute'],
				'out_id' => $oid,
				'in_id' => $iid,
				'out_name' => isset($names[$oid]) ? $names[$oid] : ('#' . $oid),
				'in_name' => isset($names[$iid]) ? $names[$iid] : ('#' . $iid)
			);
		}
		return $out;
	}

	/**
	 * @param array $topPlayerIds
	 */
	private static function markTeamOfTheDay(array &$lineupPlayers, array &$benchPlayers, array $topPlayerIds) {
		foreach ($lineupPlayers as $i => $row) {
			if (in_array($row['id'], $topPlayerIds)) {
				$lineupPlayers[$i]['is_best_player_of_day'] = TRUE;
			}
		}
		foreach ($benchPlayers as $i => $row) {
			if (in_array($row['id'], $topPlayerIds)) {
				$benchPlayers[$i]['is_best_player_of_day'] = TRUE;
			}
		}
	}

}

?>
