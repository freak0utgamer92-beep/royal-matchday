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

/**
 * @author Ingo Hofmann
 */
class MatchStatisticsModel implements IModel {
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

		$matchId = (int) $this->_websoccer->getRequestParameter("id");
		if ($matchId < 1 || !LeagueVisibilityService::canUserSeeFixture($this->_db,$matchId,$this->_websoccer)) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}

		if (class_exists('SimulationStateHelper')) {
			SimulationStateHelper::ensureMatchAggregateSchema($this->_db);
		}

		$match = MatchesDataService::getMatchById($this->_websoccer, $this->_db, $matchId);
		if (class_exists('LiveMatchPresentationService')) {
			$match = LiveMatchPresentationService::applyToMatchRecord($this->_db, $match);
		}
		if (!empty($match['match_live_presentation']) && empty($match['match_simulated'])) {
			$messages=MatchesDataService::getMatchReportMessages($this->_websoccer,$this->_db,$this->_i18n,$matchId);
			$center=MatchCenterDataService::buildForMatch($this->_websoccer,$this->_db,$this->_i18n,$match,$matchId,$messages);
			$q=$center['quick_stats'];$rows=array();
			$rows[]=$this->buildPercentShareRow('Ballbesitz',$q['possession_home'],$q['possession_guest'],0,'Top-Statistiken');
			foreach(array('shots'=>'Schüsse','shots_on_target'=>'Torschüsse','chances'=>'Großchancen','corners'=>'Ecken','cards'=>'Karten',
				'duels'=>'Zweikämpfe gewonnen','fouls'=>'Fouls','saves'=>'Paraden','blocks'=>'Blocks','offsides'=>'Abseits') as $key=>$label)
				$rows[]=$this->buildAbsoluteRow($label,(int)($q[$key.'_home']??0),(int)($q[$key.'_guest']??0),'Top-Statistiken');
			$rows[]=$this->buildPercentShareRow('Erfolgreiche Pässe',(int)($q['pass_completed_home']??0),(int)($q['pass_completed_guest']??0),0,'Pässe');
			return array('match'=>$match,'homeStatistics'=>array(),'guestStatistics'=>array(),'statisticsRows'=>$rows,'matchStatisticsAggregateIncomplete'=>false);
		}

		// get team aggregate statistics from simulation state
		$columns["SUM(shoots)"] = "shoots";
		$columns["SUM(ballcontacts)"] = "ballcontacts";
		$columns["SUM(wontackles)"] = "wontackles";
		$columns["SUM(COALESCE(losttackles,0))"] = "losttackles";
		$columns["SUM(passes_successed)"] = "passes_successed";
		$columns["SUM(passes_failed)"] = "passes_failed";
		$columns["SUM(tore)"] = "goals";
		$columns["SUM(karte_gelb)"] = "yellowCards";
		$columns["SUM(karte_rot)"] = "redCards";
		$columns["SUM(COALESCE(interceptions,0))"] = "interceptions";
		$columns["SUM(COALESCE(fouls_committed,0))"] = "foulsCommitted";
		$columns["SUM(COALESCE(fouls_suffered,0))"] = "foulsSuffered";
		$columns["SUM(COALESCE(saves,0))"] = "saves";
		$columns["SUM(COALESCE(shots_on_target,0))"] = "shotsOnTargetRaw";
		$columns["SUM(COALESCE(big_chances_missed,0))"] = "bigChancesMissed";
		$columns["SUM(COALESCE(goals_inside_box,0))"] = "goalsInsideBox";
		$columns["SUM(COALESCE(goals_outside_box,0))"] = "goalsOutsideBox";
		$columns["SUM(COALESCE(blocked_shots,0))"] = "blockedShots";
		$columns["SUM(COALESCE(goalkeeper_catches,0))"] = "goalkeeperCatches";
		$columns["SUM(COALESCE(goalkeeper_parries,0))"] = "goalkeeperParries";
		$columns["SUM(COALESCE(errors_leading_to_shots,0))"] = "errorsLeadingToShots";
		$columns["SUM(COALESCE(errors_leading_to_goals,0))"] = "errorsLeadingToGoals";

		$fromTable = "spiel_berechnung";
		$whereCondition = "spiel_id = %d AND team_id = %d";

		// home team
		$parameters = array($matchId, $match["match_home_id"]);
		$result = $this->_db->querySelect($columns, $fromTable, $whereCondition, $parameters);
		$homeStatistics = $result->fetch_array();
		$result->free();

		// guest team
		$parameters = array($matchId, $match["match_guest_id"]);
		$result = $this->_db->querySelect($columns, $fromTable, $whereCondition, $parameters);
		$guestStatistics = $result->fetch_array();
		$result->free();

		$homeStatistics = $this->normalizeStatsRow($homeStatistics);
		$guestStatistics = $this->normalizeStatsRow($guestStatistics);
		// Tore sind in der Live-Ansicht exakt an den Presenter gebunden. Ein bis
		// wenige Minuten voraus rechnender Engine-Zustand darf hier kein späteres
		// Tor vor der Tickerfreigabe verraten.
		$homeStatistics['goals'] = (int) ($match['match_goals_home'] ?? $homeStatistics['goals']);
		$guestStatistics['goals'] = (int) ($match['match_goals_guest'] ?? $guestStatistics['goals']);

		$scoreSum = (int) ($match['match_goals_home'] ?? 0) + (int) ($match['match_goals_guest'] ?? 0);
		$sumShoots = (int) $homeStatistics['shoots'] + (int) $guestStatistics['shoots'];
		$sumBall = (int) $homeStatistics['ballcontacts'] + (int) $guestStatistics['ballcontacts'];
		// Result exists but per-player aggregates empty/missing (same UI for all match types; data issue, not a different view).
		$matchStatisticsAggregateIncomplete = ($scoreSum > 0 && ($sumShoots === 0 || $sumBall === 0));

		$homeFkSim = isset($match['match_home_freekicks']) ? (int) $match['match_home_freekicks'] : 0;
		$guestFkSim = isset($match['match_guest_freekicks']) ? (int) $match['match_guest_freekicks'] : 0;
		$homeCornersSim = isset($match['match_home_corners']) ? (int) $match['match_home_corners'] : 0;
		$guestCornersSim = isset($match['match_guest_corners']) ? (int) $match['match_guest_corners'] : 0;

		$homeFreeKicks = max((int) $homeStatistics['foulsSuffered'], $this->countReportEvents($matchId, TRUE, 'Freistoss%'), $homeFkSim);
		$guestFreeKicks = max((int) $guestStatistics['foulsSuffered'], $this->countReportEvents($matchId, FALSE, 'Freistoss%'), $guestFkSim);
		$homeCorners = max($this->countReportEvents($matchId, TRUE, 'Ecke%'), $homeCornersSim);
		$guestCorners = max($this->countReportEvents($matchId, FALSE, 'Ecke%'), $guestCornersSim);
		$homePenalties = $this->countReportEvents($matchId, TRUE, 'Elfmeter%');
		$guestPenalties = $this->countReportEvents($matchId, FALSE, 'Elfmeter%');

		// Konsistenz: "Torschüsse" = Tore + Paraden.
		// Paraden kommen aus saves (Observer-Logik), Tore aus den Team-/Spielerzählungen.
		$homeShotsOnTarget = max(0,
			min(
				(int) $homeStatistics['shoots'],
				(int) $homeStatistics['goals'] + (int) $homeStatistics['saves']
			)
		);
		$guestShotsOnTarget = max(0,
			min(
				(int) $guestStatistics['shoots'],
				(int) $guestStatistics['goals'] + (int) $guestStatistics['saves']
			)
		);

		$homeBigChances = max(0, (int) $homeStatistics['bigChancesMissed'] + (int) $homeStatistics['goalsInsideBox']);
		$guestBigChances = max(0, (int) $guestStatistics['bigChancesMissed'] + (int) $guestStatistics['goalsInsideBox']);
		$homeXgLite = $this->estimateTeamXgLite($homeStatistics, $homeShotsOnTarget, $homePenalties, $homeBigChances);
		$guestXgLite = $this->estimateTeamXgLite($guestStatistics, $guestShotsOnTarget, $guestPenalties, $guestBigChances);
		$homeXgotLite = $this->estimateTeamXgotLite($homeStatistics, $homeShotsOnTarget);
		$guestXgotLite = $this->estimateTeamXgotLite($guestStatistics, $guestShotsOnTarget);

		$rows = array(
			$this->buildDecimalRow('Expected Goals (xG) lite', $homeXgLite, $guestXgLite, 2, 'Top-Statistiken'),
			$this->buildPercentShareRow('Ballbesitz', $homeStatistics['ballcontacts'], $guestStatistics['ballcontacts'], 0, 'Top-Statistiken'),
			$this->buildAbsoluteRow('Schüsse', $homeStatistics['shoots'], $guestStatistics['shoots'], 'Top-Statistiken'),
			$this->buildAbsoluteRow('Torschüsse', $homeShotsOnTarget, $guestShotsOnTarget, 'Top-Statistiken'),
			$this->buildAbsoluteRow('Großchancen', $homeBigChances, $guestBigChances, 'Top-Statistiken'),
			$this->buildAbsoluteRow('Ecken', $homeCorners, $guestCorners, 'Top-Statistiken'),
			$this->buildPercentRatioRow('Passgenauigkeit', $homeStatistics['passes_successed'], $homeStatistics['passes_failed'], $guestStatistics['passes_successed'], $guestStatistics['passes_failed'], 0, 'Top-Statistiken'),

			$this->buildDecimalRow('Expected Goals (xG) lite', $homeXgLite, $guestXgLite, 2, 'Schüsse'),
			$this->buildDecimalRow('Expected Goals on Target (xGOT) lite', $homeXgotLite, $guestXgotLite, 2, 'Schüsse'),
			$this->buildAbsoluteRow('Schüsse', $homeStatistics['shoots'], $guestStatistics['shoots'], 'Schüsse'),
			$this->buildAbsoluteRow('Torschüsse', $homeShotsOnTarget, $guestShotsOnTarget, 'Schüsse'),
			$this->buildAbsoluteRow('Geblockte Schüsse', $homeStatistics['blockedShots'], $guestStatistics['blockedShots'], 'Schüsse'),
			$this->buildPercentRatioRow('Schussgenauigkeit', $homeShotsOnTarget, max(0, $homeStatistics['shoots'] - $homeShotsOnTarget), $guestShotsOnTarget, max(0, $guestStatistics['shoots'] - $guestShotsOnTarget), 0, 'Schüsse'),

			$this->buildAbsoluteRow('Großchancen', $homeBigChances, $guestBigChances, 'Angriff'),
			$this->buildAbsoluteRow('Tore', $homeStatistics['goals'], $guestStatistics['goals'], 'Angriff'),
			$this->buildAbsoluteRow('Ecken', $homeCorners, $guestCorners, 'Angriff'),
			$this->buildAbsoluteRow('Freistöße', $homeFreeKicks, $guestFreeKicks, 'Angriff'),
			$this->buildAbsoluteRow('Elfmeter', $homePenalties, $guestPenalties, 'Angriff'),

			$this->buildPercentRatioRow('Passgenauigkeit', $homeStatistics['passes_successed'], $homeStatistics['passes_failed'], $guestStatistics['passes_successed'], $guestStatistics['passes_failed'], 0, 'Pässe'),
			$this->buildAbsoluteRow('Pässe (angekommen)', $homeStatistics['passes_successed'], $guestStatistics['passes_successed'], 'Pässe'),
			$this->buildAbsoluteRow('Pässe (fehlgeschlagen)', $homeStatistics['passes_failed'], $guestStatistics['passes_failed'], 'Pässe'),

			$this->buildPercentRatioRow('Zweikämpfe', $homeStatistics['wontackles'], $homeStatistics['losttackles'], $guestStatistics['wontackles'], $guestStatistics['losttackles'], 0, 'Verteidigung'),
			$this->buildAbsoluteRow('Abgefangene Bälle', $homeStatistics['interceptions'], $guestStatistics['interceptions'], 'Verteidigung'),
			$this->buildAbsoluteRow('Fouls', $homeStatistics['foulsCommitted'], $guestStatistics['foulsCommitted'], 'Verteidigung'),
			$this->buildAbsoluteRow('Fehler zu Schüssen', $homeStatistics['errorsLeadingToShots'], $guestStatistics['errorsLeadingToShots'], 'Verteidigung'),
			$this->buildAbsoluteRow('Fehler zu Toren', $homeStatistics['errorsLeadingToGoals'], $guestStatistics['errorsLeadingToGoals'], 'Verteidigung'),
			$this->buildAbsoluteRow('Gelbe Karten', $homeStatistics['yellowCards'], $guestStatistics['yellowCards'], 'Verteidigung'),
			$this->buildAbsoluteRow('Rote Karten', $homeStatistics['redCards'], $guestStatistics['redCards'], 'Verteidigung'),

			$this->buildAbsoluteRow('Paraden', $homeStatistics['saves'], $guestStatistics['saves'], 'Torhüter'),
			$this->buildAbsoluteRow('Gefangene Bälle', $homeStatistics['goalkeeperCatches'], $guestStatistics['goalkeeperCatches'], 'Torhüter'),
			$this->buildAbsoluteRow('Parierte Bälle', $homeStatistics['goalkeeperParries'], $guestStatistics['goalkeeperParries'], 'Torhüter')
		);

		return array(
			"match" => $match,
			"homeStatistics" => $homeStatistics,
			"guestStatistics" => $guestStatistics,
			"statisticsRows" => $rows,
			"matchStatisticsAggregateIncomplete" => $matchStatisticsAggregateIncomplete
		);
	}

	private function normalizeStatsRow($row) {
		$keys = array(
			'shoots', 'ballcontacts', 'wontackles', 'losttackles', 'passes_successed', 'passes_failed',
			'goals', 'yellowCards', 'redCards', 'interceptions', 'foulsCommitted', 'foulsSuffered', 'saves',
			'shotsOnTargetRaw', 'bigChancesMissed', 'goalsInsideBox', 'goalsOutsideBox', 'blockedShots',
			'goalkeeperCatches', 'goalkeeperParries', 'errorsLeadingToShots', 'errorsLeadingToGoals'
		);
		foreach ($keys as $k) {
			$row[$k] = isset($row[$k]) ? (int) $row[$k] : 0;
		}
		return $row;
	}

	/**
	 * Wenn keine Ticker-Zeilen „Torschuss_daneben“: teamabhängige Schätzung (vermeidet identische 35 %-Fallbacks).
	 *
	 * @param int $matchId
	 * @param int $teamId
	 * @param int $shoots
	 * @return int
	 */
	private function estimateOffTargetFallback($matchId, $teamId, $shoots) {
		if ($shoots < 2) {
			return 0;
		}
		$spread = (int) (($matchId * 47 + $teamId * 23) % 13);
		$pct = (290 + $spread) / 1000.0;
		$off = (int) max(1, round($shoots * $pct));
		return min($shoots - 1, max(1, $off));
	}

	private function countReportEvents($matchId, $isHomeActive, $typePattern) {
		$where = 'R.match_id = %d AND R.active_home = %d AND T.aktion LIKE \'%s\'';
		$parameters = array($matchId, $isHomeActive ? 1 : 0, $typePattern);
		if (class_exists('LiveMatchPresentationService')
				&& LiveMatchPresentationService::isEnabled()
				&& LiveMatchPresentationService::schemaAvailable($this->_db)) {
			$where .= ' AND R.live_visible_at > 0 AND R.live_visible_at <= %d';
			$parameters[] = (int) $this->_websoccer->getNowAsTimestamp();
		}
		$result = $this->_db->querySelect(
			'COUNT(*) AS c',
			'matchreport AS R INNER JOIN spiel_text AS T ON T.id = R.message_id',
			$where,
			$parameters,
			1
		);
		$row = $result->fetch_array();
		$result->free();
		return $row ? (int) $row['c'] : 0;
	}

	private function buildAbsoluteRow($label, $homeValue, $guestValue, $section = 'Top-Statistiken') {
		$homeValue = (int) $homeValue;
		$guestValue = (int) $guestValue;
		list($homeBar, $guestBar) = $this->computeWeightedBars($homeValue, $guestValue);
		return array(
			'section' => $section,
			'label' => $label,
			'homeValue' => $homeValue,
			'guestValue' => $guestValue,
			'homeText' => (string) $homeValue,
			'guestText' => (string) $guestValue,
			'homeBar' => $homeBar,
			'guestBar' => $guestBar
		);
	}

	private function buildPercentShareRow($label, $homeBase, $guestBase, $decimals = 0, $section = 'Top-Statistiken') {
		$homeBase = (int) $homeBase;
		$guestBase = (int) $guestBase;
		if ($homeBase === 0 && $guestBase === 0) {
			return $this->buildPercentRow($label, 50.0, 50.0, $decimals, $section);
		}
		$total = max(1, $homeBase + $guestBase);
		$homePercent = round(($homeBase * 100.0) / $total, $decimals);
		$guestPercent = round(100.0 - $homePercent, $decimals);
		return $this->buildPercentRow($label, $homePercent, $guestPercent, $decimals, $section);
	}

	private function buildPercentRatioRow($label, $homeSuccess, $homeFail, $guestSuccess, $guestFail, $decimals = 0, $section = 'Top-Statistiken') {
		$homeSuccess = (int) $homeSuccess;
		$homeFail = (int) $homeFail;
		$guestSuccess = (int) $guestSuccess;
		$guestFail = (int) $guestFail;
		$homeTotal = max(1, $homeSuccess + $homeFail);
		$guestTotal = max(1, $guestSuccess + $guestFail);
		$homePercent = round(($homeSuccess * 100.0) / $homeTotal, $decimals);
		$guestPercent = round(($guestSuccess * 100.0) / $guestTotal, $decimals);
		$homePercent = max(0.0, min(100.0, $homePercent));
		$guestPercent = max(0.0, min(100.0, $guestPercent));
		return $this->buildPercentRow($label, $homePercent, $guestPercent, $decimals, $section);
	}

	private function buildPercentRow($label, $homePercent, $guestPercent, $decimals = 0, $section = 'Top-Statistiken') {
		$homePercent = max(0.0, min(100.0, (float) $homePercent));
		$guestPercent = max(0.0, min(100.0, (float) $guestPercent));
		if ($decimals >= 1) {
			$homeText = number_format($homePercent, $decimals, ',', '') . '%';
			$guestText = number_format($guestPercent, $decimals, ',', '') . '%';
		} else {
			$hi = (int) round($homePercent);
			$gi = (int) round($guestPercent);
			$homeText = $hi . '%';
			$guestText = $gi . '%';
			$homePercent = (float) $hi;
			$guestPercent = (float) $gi;
		}
		list($homeBar, $guestBar) = $this->computeWeightedBars($homePercent, $guestPercent);
		return array(
			'section' => $section,
			'label' => $label,
			'homeValue' => $homePercent,
			'guestValue' => $guestPercent,
			'homeText' => $homeText,
			'guestText' => $guestText,
			'homeBar' => $homeBar,
			'guestBar' => $guestBar
		);
	}

	private function buildDecimalRow($label, $homeValue, $guestValue, $decimals = 2, $section = 'Top-Statistiken') {
		$homeValue = max(0.0, (float) $homeValue);
		$guestValue = max(0.0, (float) $guestValue);
		list($homeBar, $guestBar) = $this->computeWeightedBars($homeValue, $guestValue);
		return array(
			'section' => $section,
			'label' => $label,
			'homeValue' => $homeValue,
			'guestValue' => $guestValue,
			'homeText' => number_format($homeValue, $decimals, '.', ''),
			'guestText' => number_format($guestValue, $decimals, '.', ''),
			'homeBar' => $homeBar,
			'guestBar' => $guestBar
		);
	}

	private function computeWeightedBars($homeValue, $guestValue) {
		$home = max(0.0, (float) $homeValue);
		$guest = max(0.0, (float) $guestValue);
		$total = $home + $guest;
		if ($total <= 0.0) {
			return array(50, 50);
		}
		$homeBar = (int) round(($home / $total) * 100);
		$homeBar = max(0, min(100, $homeBar));
		$guestBar = 100 - $homeBar;
		return array($homeBar, $guestBar);
	}

	private function estimateTeamXgLite($stats, $shotsOnTarget, $penalties, $bigChances) {
		$shots = max(0, (int) $stats['shoots']);
		if ($shots < 1) {
			return 0.0;
		}
		$insideEstimate = (int) round($shots * 0.56 + max(0, (int) $bigChances) * 0.6);
		$insideEstimate = min($shots, max(0, $insideEstimate));
		$outsideEstimate = max(0, $shots - $insideEstimate);
		$xg = ($insideEstimate * 0.12) + ($outsideEstimate * 0.035);
		$xg += max(0, (int) $penalties) * 0.76;
		$xg += max(0, (int) $bigChances) * 0.07;
		$xg += max(0, (int) $shotsOnTarget) * 0.015;
		return round($xg, 2);
	}

	private function estimateTeamXgotLite($stats, $shotsOnTarget) {
		$goals = max(0, (int) $stats['goals']);
		$onTarget = max(0, (int) $shotsOnTarget);
		if ($onTarget < 1 && $goals < 1) {
			return 0.0;
		}
		$xgot = ($onTarget * 0.24) + ($goals * 0.18);
		return round($xgot, 2);
	}

}

?>
