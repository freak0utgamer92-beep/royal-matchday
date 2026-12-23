<?php
require_once __DIR__ . "/services/TrainingPhysicalService.class.php";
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

/**
 * Helper functions for setting formations for the match simulation.
 *
 * @author Ingo Hofmann
 */
class SimulationFormationHelper {

	/**
	 * Generates a new formation for the specified team, which will be directly stored both in the database and in the internal model.
	 *
	 * It is a 4-4-2 formation. It always selects the freshest players of the team.
	 *
	 * @param WebSoccer $websoccer request context.
	 * @param DbConnection $db database connection.
	 * @param SimulationTeam $team Team that needs a new formation.
	 * @param int $matchId match id.
	 */
	public static function generateNewFormationForTeam(WebSoccer $websoccer, DbConnection $db, SimulationTeam $team, $matchId) {

		// get all players (prefer the freshest players)
		$columns['id'] = 'id';
		$columns['position'] = 'position';
		$columns['position_main'] = 'mainPosition';
		$columns['position_second'] = 'secondPosition';
		$columns['position_third'] = 'thirdPosition';
		$columns['vorname'] = 'firstName';
		$columns['nachname'] = 'lastName';
		$columns['kunstname'] = 'pseudonym';
		$columns['w_staerke'] = 'strength';
		$columns['w_technik'] = 'technique';
		$columns['w_kondition'] = 'stamina';
		$columns['w_frische'] = 'freshness';
		$columns['w_zufriedenheit'] = 'satisfaction';
		$columns['w_selbstvertrauen'] = 'confidenceBase';
		$columns['selbstvertrauen_effects'] = 'confidenceEffects';
		for ($pi = 1; $pi <= 8; $pi++) {
			$columns['pa_' . $pi] = 'paSlot' . $pi;
		}
		for ($psi = 1; $psi <= 3; $psi++) {
			$columns['ps_' . $psi] = 'playstyleSlot' . $psi;
		}

		if (getConfig('players_aging') == 'birthday') {
			$ageColumn = 'TIMESTAMPDIFF(YEAR,geburtstag,FROM_UNIXTIME('.(int)getNowAsTimestamp().'))';
		} else {
			$ageColumn = 'age';
		}
		$columns[$ageColumn] = 'age';

		if (TrainingPhysicalService::ready($db)) {
			foreach (PlayerGlobalAttributeService::getAllAttributeKeys() as $key) {
				$column = PlayerGlobalAttributeService::getDbColumnForKey($key);
				$columns[$column] = $column;
			}
		}

		// get players from usual team
		if (!$team->isNationalTeam) {
			$fromTable = 'spieler';
			$whereCondition = 'verein_id = %d AND verletzt = 0 AND gesperrt = 0 AND status = 1'
				. TrainingPhysicalService::exclusion($db, false, TrainingPhysicalService::matchTime($db, false, (int) $matchId), 'spieler.id') . ' ORDER BY w_frische DESC';
			$parameters = $team->id;
			$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters);
		} else {
			// national team: take best players of nation
			$columnsStr = '';

			$firstColumn = TRUE;
			foreach($columns as $dbName => $aliasName) {
				if (!$firstColumn) {
					$columnsStr = $columnsStr .', ';
				} else {
					$firstColumn = FALSE;
				}

				$columnsStr = $columnsStr . $dbName. ' AS '. $aliasName;
			}

			$nation = $db->connection->escape_string($team->name);
			$availability = TrainingPhysicalService::exclusion($db, false, TrainingPhysicalService::matchTime($db, false, (int) $matchId), 'spieler.id');
			$queryStr = '(SELECT ' . $columnsStr . ' FROM spieler WHERE nation = \''. $nation . '\' AND position = \'Torwart\'' . $availability . ' ORDER BY w_staerke DESC, w_frische DESC LIMIT 1)';
			$queryStr .= ' UNION ALL (SELECT ' . $columnsStr . ' FROM spieler WHERE nation = \''. $nation . '\' AND position = \'Abwehr\'' . $availability . ' ORDER BY w_staerke DESC, w_frische DESC LIMIT 4)';
			$queryStr .= ' UNION ALL (SELECT ' . $columnsStr . ' FROM spieler WHERE nation = \''. $nation . '\' AND position = \'Mittelfeld\'' . $availability . ' ORDER BY w_staerke DESC, w_frische DESC LIMIT 4)';
			$queryStr .= ' UNION ALL (SELECT ' . $columnsStr . ' FROM spieler WHERE nation = \''. $nation . '\' AND position = \'Sturm\'' . $availability . ' ORDER BY w_staerke DESC, w_frische DESC LIMIT 2)';
			$result = $db->executeQuery($queryStr);
		}

		$candidates = array();
		while ($playerinfo = $result->fetch_array()) {
			$mainPos = isset($playerinfo['mainPosition']) ? (string) $playerinfo['mainPosition'] : '';
			if (class_exists('PlayerAttributeDefinitionService')) {
				$mainPos = PlayerAttributeDefinitionService::normalizeMainPosition($mainPos);
			}
			if (!strlen($mainPos) && class_exists('PlayerAttributeDefinitionService')) {
				$mainPos = PlayerAttributeDefinitionService::defaultMainPositionFromGroup(isset($playerinfo['position']) ? $playerinfo['position'] : 'Mittelfeld');
			}
			$playerinfo['mainPosition'] = $mainPos;
			$candidates[] = $playerinfo;
		}
		$result->free();
		if (!count($candidates)) {
			$team->setup = TacticalSystemService::setupForPreset('f442');
			return;
		}

		$presetId = self::choosePresetForCandidates($candidates);
		$aiProfile = TacticalSystemService::suggestAiProfile($presetId, $candidates);
		$team->tacticDef = $aiProfile['def'];
		$team->tacticMid = $aiProfile['mid'];
		$team->tacticAtt = $aiProfile['att'];
		$team->pressDef = (int) $aiProfile['press_def'];
		$team->pressMid = (int) $aiProfile['press_mid'];
		$team->pressAtt = (int) $aiProfile['press_att'];
		$legacy = TacticalSystemService::deriveLegacyFlags($team->tacticMid, $team->tacticAtt);
		$team->longPasses = ($legacy['longpasses'] === '1');
		$team->counterattacks = ($legacy['counterattacks'] === '1');
		$team->offensive = TacticalSystemService::suggestOffensive($team->tacticDef, $team->tacticMid, $team->tacticAtt);
		$slotCodes = TacticalSystemService::getSlotPositionCodesForPreset($presetId);
		$usedIds = array();

		foreach ($slotCodes as $slotCode) {
			$pick = self::pickBestCandidateForSlot($candidates, $slotCode, $usedIds, $db, (int) $team->id);
			if ($pick === null) {
				continue;
			}
			$usedIds[(int) $pick['id']] = TRUE;
			$position = self::coarsePositionFromMain($slotCode);
			$player = new SimulationPlayer(
				$pick['id'],
				$team,
				$position,
				$slotCode,
				isset($pick['secondPosition']) ? $pick['secondPosition'] : '',
				isset($pick['thirdPosition']) ? $pick['thirdPosition'] : '',
				3.0,
				$pick['age'],
                PlayerRatingService::matchStrength($pick,(float)$pick['strength'],$slotCode,
                    $pick['mainPosition'],$pick['secondPosition']??'',$pick['thirdPosition']??''),
				$pick['technique'],
				$pick['stamina'],
				$pick['freshness'],
				$pick['satisfaction']
			);
			if(!empty($pick['emergency_goalkeeper']))$player->pendingGoalkeeperDesignation=array('position_before'=>$pick['mainPosition'],'reason'=>'field_player_in_starting_goal');
			MatchSimulationExecutor::attachPaSlots($player, $pick);
			if (isset($pick['ga_schnelligkeit'])) MatchSimulationExecutor::attachGlobalAttributes($player, $pick);
			MatchSimulationExecutor::attachPlaystyles($player, $pick);
			MatchSimulationExecutor::attachPlayerConfidenceFromRow($db, $player, $pick);
			$pseudonym = (string) ($pick['pseudonym'] ?? '');
			$player->name = strlen($pseudonym) ? $pseudonym : ($pick['firstName'] . ' ' . $pick['lastName']);
			$team->positionsAndPlayers[$player->position][] = $player;
			SimulationStateHelper::createSimulationRecord($websoccer, $db, $matchId, $player);
		}

		// Bench: strongest/freshest remaining players.
		usort($candidates, function ($a, $b) {
			$sa = ((int) ($a['strength'] ?? 0) * 2) + (int) ($a['freshness'] ?? 0);
			$sb = ((int) ($b['strength'] ?? 0) * 2) + (int) ($b['freshness'] ?? 0);
			return $sb - $sa;
		});
		foreach ($candidates as $playerinfo) {
			if (count($team->playersOnBench) >= 9) {
				break;
			}
			if (isset($usedIds[(int) $playerinfo['id']])) {
				continue;
			}
			$main = isset($playerinfo['mainPosition']) ? $playerinfo['mainPosition'] : 'ZM';
			$position = self::coarsePositionFromMain($main);
			$player = new SimulationPlayer(
				$playerinfo['id'],
				$team,
				$position,
				$main,
				isset($playerinfo['secondPosition']) ? $playerinfo['secondPosition'] : '',
				isset($playerinfo['thirdPosition']) ? $playerinfo['thirdPosition'] : '',
				3.0,
				$playerinfo['age'],
				$playerinfo['strength'],
				$playerinfo['technique'],
				$playerinfo['stamina'],
				$playerinfo['freshness'],
				$playerinfo['satisfaction']
			);
			MatchSimulationExecutor::attachPaSlots($player, $playerinfo);
			if (isset($playerinfo['ga_schnelligkeit'])) MatchSimulationExecutor::attachGlobalAttributes($player, $playerinfo);
			MatchSimulationExecutor::attachPlaystyles($player, $playerinfo);
			MatchSimulationExecutor::attachPlayerConfidenceFromRow($db, $player, $playerinfo);
			$pseudonym = (string) ($playerinfo['pseudonym'] ?? '');
			$player->name = strlen($pseudonym) ? $pseudonym : ($playerinfo['firstName'] . ' ' . $playerinfo['lastName']);
			$team->playersOnBench[$player->id] = $player;
			SimulationStateHelper::createSimulationRecord($websoccer, $db, $matchId, $player, TRUE);
		}

		$team->formationPreset = $presetId;
		$team->setup = TacticalSystemService::setupForPreset($presetId);
	}

	private static function choosePresetForCandidates(array $candidates) {
		$counts = array('T' => 0, 'LV' => 0, 'IV' => 0, 'RV' => 0, 'DM' => 0, 'LM' => 0, 'ZM' => 0, 'RM' => 0, 'OM' => 0, 'LS' => 0, 'MS' => 0, 'RS' => 0);
		foreach ($candidates as $p) {
			$m = isset($p['mainPosition']) ? (string) $p['mainPosition'] : '';
			if (isset($counts[$m])) {
				$counts[$m]++;
			}
		}
		// Automatische Teams dürfen den vorhandenen Kader breit nutzen. Reine
		// Schlussphasen-/Extremformationen (z. B. 3-3-4 oder 4-2-4) sind bewusst
		// nicht Teil einer normalen Startaufstellung.
		$presetPool = array(
			'f442','f433','f433_2','f433_3','f352','f4231','f4231_2','f4231_3',
			'f532','f343','f41311','f4321','f3412','f361','f451','f541','f523',
			'f4213','f4213_2','f4123om','f4222','f442_2','f3142','f4411','f4312',
			'f41212_wide','f41212_narrow','f31312','f31321','f31321w','f31510',
			'f304122','f313012','f312112','f4141w','f5131'
		);
		$weights = array();
		foreach ($presetPool as $pid) {
			$slots = TacticalSystemService::getSlotPositionCodesForPreset($pid);
			$need = array_count_values($slots);
			$score = 1.0;
			foreach ($need as $slot => $n) {
				$avail = isset($counts[$slot]) ? $counts[$slot] : 0;
				if ($avail < $n) {
					$score -= (($n - $avail) * 0.4);
				} else {
					$score += min(2.0, ($avail - $n) * 0.08);
				}
			}
			$ratings = TacticalSystemService::getFormationRatingsByPreset($pid);
			$score -= max(0, (int) $ratings['risk'] - 7) * 0.25;
			$weights[$pid] = max(0.1, $score);
		}
		$total = array_sum($weights);
		if ($total <= 0) {
			return 'f442';
		}
		$roll = SimulationHelper::getMagicNumber(1, 10000) / 10000.0 * $total;
		$acc = 0.0;
		foreach ($weights as $pid => $w) {
			$acc += $w;
			if ($roll <= $acc) {
				return $pid;
			}
		}
		return 'f442';
	}

	private static function pickBestCandidateForSlot(array $candidates, $slotCode, array $usedIds, ?DbConnection $db = null, $teamId = 0) {
		$best = null;
		$bestScore = -999999;
		foreach ($candidates as $p) {
			$pid = (int) ($p['id'] ?? 0);
			if ($pid < 1 || isset($usedIds[$pid])) {
				continue;
			}
			$m = isset($p['mainPosition']) ? (string) $p['mainPosition'] : '';
			// A spare keeper is never a fallback outfielder (nor vice versa).
			$isKeeper = $m === 'T' || ($p['position'] ?? '') === 'Torwart';
			if (($slotCode === 'T') !== $isKeeper) continue;
			$score = ((int) ($p['strength'] ?? 0) * 2) + (int) ($p['freshness'] ?? 0);
			$score += self::slotCompatibilityScore($slotCode, $m);
			if ($db && $teamId > 0 && class_exists('DressingRoomService')) {
				$score = DressingRoomService::formationScoreAdjustment($db, $teamId, $pid, $score);
			}
			if ($score > $bestScore) {
				$bestScore = $score;
				$best = $p;
			}
		}
		if($best===null && $slotCode==='T') {
			// With no selectable keeper, designate an outfielder explicitly.
			// The strategy publishes this lineup decision before the kickoff.
			foreach($candidates as $p) {
				$pid=(int)($p['id']??0);if($pid<1 || isset($usedIds[$pid]))continue;
				$score=(int)($p['strength']??0)*2+(int)($p['freshness']??0);
				if($score>$bestScore){$bestScore=$score;$best=$p;$best['emergency_goalkeeper']=true;}
			}
		}
		return $best;
	}

	private static function slotCompatibilityScore($slotCode, $main) {
		$slot = (string) $slotCode;
		$m = (string) $main;
		if (SimulationHelper::arePositionsEquivalent($slot, $m)) {
			return 220;
		}
		$sameLine = (
			(in_array($slot, array('LV', 'IV', 'RV'), true) && in_array($m, array('LV', 'IV', 'RV'), true)) ||
			(in_array($slot, array('DM', 'LM', 'ZM', 'RM', 'OM'), true) && in_array($m, array('DM', 'LM', 'ZM', 'RM', 'OM'), true)) ||
			(in_array($slot, array('LS', 'MS', 'RS'), true) && in_array($m, array('LS', 'MS', 'RS'), true))
		);
		if ($sameLine) {
			return 120;
		}
		if ($slot === 'MS' && in_array($m, array('OM', 'RS', 'LS'), true)) {
			return 80;
		}
		if ($slot === 'OM' && in_array($m, array('ZM', 'DM', 'MS'), true)) {
			return 70;
		}
		if (($slot === 'LM' || $slot === 'RM') && in_array($m, array('OM', 'ZM', 'RS', 'LS'), true)) {
			return 65;
		}
		if (($slot === 'LV' || $slot === 'RV') && in_array($m, array('LM', 'RM', 'DM', 'IV'), true)) {
			return 60;
		}
		return -40;
	}

	/**
	 * Convert fine main position (T/LV/…/MS/RS) to coarse simulation bucket.
	 *
	 * @param string $main
	 * @return string
	 */
	private static function coarsePositionFromMain($main) {
		$m = (string) $main;
		if ($m === 'T') {
			return PLAYER_POSITION_GOALY;
		}
		if ($m === 'LV' || $m === 'IV' || $m === 'RV') {
			return PLAYER_POSITION_DEFENCE;
		}
		if ($m === 'LS' || $m === 'MS' || $m === 'RS') {
			return PLAYER_POSITION_STRIKER;
		}
		return PLAYER_POSITION_MIDFIELD;
	}

}
?>
