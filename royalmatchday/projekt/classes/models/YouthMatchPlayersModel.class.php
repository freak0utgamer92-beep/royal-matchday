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

/**
 * Spielerliste Jugendspiel (gleiche Datenstruktur wie MatchPlayersModel).
 */
class YouthMatchPlayersModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return TRUE;
	}

	public function getTemplateParameters() {

		$matchId = (int) $this->_websoccer->getRequestParameter('id');
		if ($matchId < 1) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}

		$match = YouthMatchesDataService::getYouthMatchForDetailsView($this->_websoccer, $this->_db, $this->_i18n, $matchId);

		if (!empty($match['match_simulated']) && class_exists('MatchAwardsService')) {
			MatchAwardsService::ensureYouthMatchMotmSchema($this->_db);
			if ((int) ($match['match_motm_player_id'] ?? 0) < 1) {
				$newPid = (int) MatchAwardsService::assignMotmForYouthMatch($this->_db, $matchId);
				if ($newPid > 0) {
					$match['match_motm_player_id'] = $newPid;
				}
			}
		}

		$home_players = YouthMatchesDataService::getYouthMatchReportPlayerRecords($this->_websoccer, $this->_db,
				$matchId, $match['match_home_id']);
		$guest_players = YouthMatchesDataService::getYouthMatchReportPlayerRecords($this->_websoccer, $this->_db,
				$matchId, $match['match_guest_id']);
		$home_bench_players = YouthMatchesDataService::getYouthMatchReportBenchPlayerRecords($this->_websoccer, $this->_db,
				$matchId, $match['match_home_id']);
		$guest_bench_players = YouthMatchesDataService::getYouthMatchReportBenchPlayerRecords($this->_websoccer, $this->_db,
				$matchId, $match['match_guest_id']);

		$home_players = self::dedupePlayersById($home_players);
		$guest_players = self::dedupePlayersById($guest_players);
		$home_bench_players = self::dedupePlayersById($home_bench_players);
		$guest_bench_players = self::dedupePlayersById($guest_bench_players);

		$home_all_for_pitch = self::dedupePlayersById(array_merge($home_players, $home_bench_players));
		$guest_all_for_pitch = self::dedupePlayersById(array_merge($guest_players, $guest_bench_players));

		$home_bench_players = self::removePlayersWithIds($home_bench_players, self::extractPlayerIds($home_players));
		$guest_bench_players = self::removePlayersWithIds($guest_bench_players, self::extractPlayerIds($guest_players));

		$matchMinutes = isset($match['match_minutes']) ? (int) $match['match_minutes'] : 0;
		if (!empty($match['match_simulated']) && $matchMinutes > 0) {
			list($home_players, $home_bench_players) = self::splitLineupAndSubstitutes($home_players, $home_bench_players, $matchMinutes);
			list($guest_players, $guest_bench_players) = self::splitLineupAndSubstitutes($guest_players, $guest_bench_players, $matchMinutes);
			$home_bench_players = self::removePlayersWithIds($home_bench_players, self::extractPlayerIds($home_players));
			$guest_bench_players = self::removePlayersWithIds($guest_bench_players, self::extractPlayerIds($guest_players));
			$home_bench_players = self::sortBenchPlayersByPosition($home_bench_players);
			$guest_bench_players = self::sortBenchPlayersByPosition($guest_bench_players);
		}

		$home_substitution_timeline = array();
		$guest_substitution_timeline = array();
		if (!empty($match['match_simulated'])) {
			$home_substitution_timeline = self::buildYouthSubstitutionTimeline($this->_db, $match, 'home');
			$guest_substitution_timeline = self::buildYouthSubstitutionTimeline($this->_db, $match, 'guest');
			if (!class_exists('MatchPitchReportService', false)) {
				require_once dirname(__FILE__) . '/../services/MatchPitchReportService.class.php';
			}
			$home_substitution_timeline = MatchPitchReportService::sanitizeExecutedSubstitutionTimeline($home_substitution_timeline);
			$guest_substitution_timeline = MatchPitchReportService::sanitizeExecutedSubstitutionTimeline($guest_substitution_timeline);
			$home_substitution_timeline = MatchPitchReportService::attachPlayersToSubstitutionTimeline($home_substitution_timeline, $home_all_for_pitch);
			$guest_substitution_timeline = MatchPitchReportService::attachPlayersToSubstitutionTimeline($guest_substitution_timeline, $guest_all_for_pitch);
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
			$homeSetupFb = isset($match['home_setup']) ? (string) $match['home_setup'] : (isset($match['match_home_setup']) ? (string) $match['match_home_setup'] : '');
			$guestSetupFb = isset($match['guest_setup']) ? (string) $match['guest_setup'] : (isset($match['match_guest_setup']) ? (string) $match['match_guest_setup'] : '');
			$homeFormPitch = YouthMatchesDataService::getYouthMatchPitchFormationForTeam($this->_db, $matchId, (int) $match['match_home_id']);
			$guestFormPitch = YouthMatchesDataService::getYouthMatchPitchFormationForTeam($this->_db, $matchId, (int) $match['match_guest_id']);
			if (isset($match['match_home_id']) && (int) $match['match_home_id'] > 0) {
				$homeFormPitch = MatchPitchReportService::enrichFormationPresetFromClubFallback(
					$this->_websoccer, $this->_db, $homeFormPitch, (int) $match['match_home_id'], $homeSetupFb
				);
			}
			if (isset($match['match_guest_id']) && (int) $match['match_guest_id'] > 0) {
				$guestFormPitch = MatchPitchReportService::enrichFormationPresetFromClubFallback(
					$this->_websoccer, $this->_db, $guestFormPitch, (int) $match['match_guest_id'], $guestSetupFb
				);
			}
			$homePresetRaw = isset($match['home_formation_preset']) ? (string) $match['home_formation_preset'] : (isset($match['match_home_formation_preset']) ? (string) $match['match_home_formation_preset'] : '');
			$guestPresetRaw = isset($match['guest_formation_preset']) ? (string) $match['guest_formation_preset'] : (isset($match['match_guest_formation_preset']) ? (string) $match['match_guest_formation_preset'] : '');
			$homeOrdered = MatchPitchReportService::orderLineupFromFormationTable($homeFormPitch, $home_all_for_pitch, true);
			$guestOrdered = MatchPitchReportService::orderLineupFromFormationTable($guestFormPitch, $guest_all_for_pitch, true);
			if (count($homeOrdered) < 1 && count($home_players)) {
				$homePresetFb = MatchPitchReportService::resolvePresetForYouthMatch($homePresetRaw, $homeSetupFb);
				$homeOrdered = array_values($home_players);
				$homeFormPitch = MatchPitchReportService::buildFormationSnapshotFromOrderedLineup($homeOrdered, $homePresetFb);
				$homeFormPitch = MatchPitchReportService::fillMissingSlotPositionsFromPreset($homeFormPitch, $homePresetFb);
			}
			if (count($guestOrdered) < 1 && count($guest_players)) {
				$guestPresetFb = MatchPitchReportService::resolvePresetForYouthMatch($guestPresetRaw, $guestSetupFb);
				$guestOrdered = array_values($guest_players);
				$guestFormPitch = MatchPitchReportService::buildFormationSnapshotFromOrderedLineup($guestOrdered, $guestPresetFb);
				$guestFormPitch = MatchPitchReportService::fillMissingSlotPositionsFromPreset($guestFormPitch, $guestPresetFb);
			}
			MatchPitchReportService::enrichPlayersWithSubstitutionTimeline($homeOrdered, $home_substitution_timeline);
			MatchPitchReportService::enrichPlayersWithSubstitutionTimeline($guestOrdered, $guest_substitution_timeline);
			$homeBenchOrdered = MatchPitchReportService::orderBenchFromFormationTable($homeFormPitch, $home_all_for_pitch);
			$guestBenchOrdered = MatchPitchReportService::orderBenchFromFormationTable($guestFormPitch, $guest_all_for_pitch);
			$home_pitch_bench_players = MatchPitchReportService::filterBenchPlayersNotSubstitutedIn(
				$homeBenchOrdered, $home_substitution_timeline
			);
			$guest_pitch_bench_players = MatchPitchReportService::filterBenchPlayersNotSubstitutedIn(
				$guestBenchOrdered, $guest_substitution_timeline
			);
			MatchPitchReportService::enrichPlayersWithSubstitutionTimeline($home_players, $home_substitution_timeline);
			MatchPitchReportService::enrichPlayersWithSubstitutionTimeline($guest_players, $guest_substitution_timeline);
			$homePreset = MatchPitchReportService::resolvePresetForYouthMatch($homePresetRaw, $homeSetupFb);
			$guestPreset = MatchPitchReportService::resolvePresetForYouthMatch($guestPresetRaw, $guestSetupFb);
			if (strlen($homePreset) && !strlen(MatchPitchReportService::extractPresetFromFormation($homeFormPitch))) {
				$homeFormPitch['formation_preset'] = $homePreset;
			}
			if (strlen($guestPreset) && !strlen(MatchPitchReportService::extractPresetFromFormation($guestFormPitch))) {
				$guestFormPitch['formation_preset'] = $guestPreset;
			}
			$homeFormPitch = MatchPitchReportService::injectSlotPositionsFromOrderedLineup($homeFormPitch, $homeOrdered, $homePreset);
			$guestFormPitch = MatchPitchReportService::injectSlotPositionsFromOrderedLineup($guestFormPitch, $guestOrdered, $guestPreset);
			$home_pitch_nodes = MatchPitchReportService::buildSlotNodesForMatchReport($homeOrdered, 'home', $homePreset, $homeFormPitch);
			$guest_pitch_nodes = MatchPitchReportService::buildSlotNodesForMatchReport($guestOrdered, 'guest', $guestPreset, $guestFormPitch);
			$homeFormationLabel = MatchPitchReportService::formationDisplayLabelFromLineup($homeOrdered, $homePreset, $homeFormPitch);
			$guestFormationLabel = MatchPitchReportService::formationDisplayLabelFromLineup($guestOrdered, $guestPreset, $guestFormPitch);
		} catch (Throwable $e) {
		}
		$all_players_stats_blocks = self::dedupePlayersById(array_merge(
			$home_players,
			$home_bench_players,
			$guest_players,
			$guest_bench_players,
			$home_pitch_bench_players,
			$guest_pitch_bench_players
		));

		return array(
			'match' => $match,
			'home_players' => $home_players,
			'guest_players' => $guest_players,
			'home_bench_players' => $home_bench_players,
			'guest_bench_players' => $guest_bench_players,
			'home_substitution_timeline' => $home_substitution_timeline,
			'guest_substitution_timeline' => $guest_substitution_timeline,
			'home_pitch_nodes' => $home_pitch_nodes,
			'guest_pitch_nodes' => $guest_pitch_nodes,
			'home_pitch_bench_players' => $home_pitch_bench_players,
			'guest_pitch_bench_players' => $guest_pitch_bench_players,
			'all_players_stats_blocks' => $all_players_stats_blocks,
			'home_formation_label' => $homeFormationLabel,
			'guest_formation_label' => $guestFormationLabel
		);
	}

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

	private static function benchPositionSortKey(array $player, array $order) {
		$pm = isset($player['position_main']) ? trim((string) $player['position_main']) : '';
		if (strlen($pm) && isset($order[$pm])) {
			return $order[$pm];
		}
		$pos = isset($player['position']) ? (string) $player['position'] : '';
		return '99_' . $pos;
	}

	private static function buildYouthSubstitutionTimeline($db, array $match, $side) {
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
		$names = YouthMatchesDataService::getYouthPlayerDisplayNamesByIds($db, $ids);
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

}

?>
