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
 * Teamstatistik Jugendspiel (Aggregation aus youthmatch_player, Ticker youth_matchreport).
 */
class YouthMatchStatisticsModel implements IModel {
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

		YouthMatchesDataService::ensureYouthMatchPlayerExtendedStatsSchema($this->_db);
		YouthMatchesDataService::ensureYouthMatchReportTable($this->_db);

		$match = YouthMatchesDataService::getYouthMatchForDetailsView($this->_websoccer, $this->_db, $this->_i18n, $matchId);

		$columns['SUM(shoots)'] = 'shoots';
		$columns['SUM(ballcontacts)'] = 'ballcontacts';
		$columns['SUM(wontackles)'] = 'wontackles';
		$columns['SUM(COALESCE(losttackles,0))'] = 'losttackles';
		$columns['SUM(passes_successed)'] = 'passes_successed';
		$columns['SUM(passes_failed)'] = 'passes_failed';
		$columns['SUM(goals)'] = 'goals';
		$columns['SUM(card_yellow)'] = 'yellowCards';
		$columns['SUM(card_red)'] = 'redCards';
		$columns['SUM(COALESCE(interceptions,0))'] = 'interceptions';
		$columns['SUM(COALESCE(fouls_committed,0))'] = 'foulsCommitted';
		$columns['SUM(COALESCE(fouls_suffered,0))'] = 'foulsSuffered';
		$columns['SUM(COALESCE(saves,0))'] = 'saves';

		$fromTable = 'youthmatch_player';
		$whereCondition = 'match_id = %d AND team_id = %d';

		$parameters = array($matchId, $match['match_home_id']);
		$result = $this->_db->querySelect($columns, $fromTable, $whereCondition, $parameters);
		$homeStatistics = $result->fetch_array();
		$result->free();

		$parameters = array($matchId, $match['match_guest_id']);
		$result = $this->_db->querySelect($columns, $fromTable, $whereCondition, $parameters);
		$guestStatistics = $result->fetch_array();
		$result->free();

		$homeStatistics = $this->normalizeStatsRow($homeStatistics);
		$guestStatistics = $this->normalizeStatsRow($guestStatistics);

		$homeFkSim = 0;
		$guestFkSim = 0;
		$homeCornersSim = 0;
		$guestCornersSim = 0;

		$homeFreeKicks = max((int) $homeStatistics['foulsSuffered'], $this->countYouthReportEvents($matchId, TRUE, 'Freistoss%'), $homeFkSim);
		$guestFreeKicks = max((int) $guestStatistics['foulsSuffered'], $this->countYouthReportEvents($matchId, FALSE, 'Freistoss%'), $guestFkSim);
		$homeCorners = max($this->countYouthReportEvents($matchId, TRUE, 'Ecke%'), $homeCornersSim);
		$guestCorners = max($this->countYouthReportEvents($matchId, FALSE, 'Ecke%'), $guestCornersSim);
		$homePenalties = $this->countYouthReportEvents($matchId, TRUE, 'Elfmeter%');
		$guestPenalties = $this->countYouthReportEvents($matchId, FALSE, 'Elfmeter%');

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

		$rows = array(
			$this->buildAbsoluteRow('Schüsse', $homeStatistics['shoots'], $guestStatistics['shoots'], 'Top-Statistiken'),
			$this->buildAbsoluteRow('Torschüsse', $homeShotsOnTarget, $guestShotsOnTarget, 'Top-Statistiken'),
			$this->buildAbsoluteRow('Tore', $homeStatistics['goals'], $guestStatistics['goals'], 'Top-Statistiken'),
			$this->buildPercentShareRow('Ballbesitz', $homeStatistics['ballcontacts'], $guestStatistics['ballcontacts'], 0, 'Top-Statistiken'),
			$this->buildPercentRatioRow('Passgenauigkeit', $homeStatistics['passes_successed'], $homeStatistics['passes_failed'], $guestStatistics['passes_successed'], $guestStatistics['passes_failed'], 0, 'Top-Statistiken'),
			$this->buildAbsoluteRow('Ecken', $homeCorners, $guestCorners, 'Top-Statistiken'),

			$this->buildAbsoluteRow('Schüsse', $homeStatistics['shoots'], $guestStatistics['shoots'], 'Schüsse'),
			$this->buildAbsoluteRow('Torschüsse', $homeShotsOnTarget, $guestShotsOnTarget, 'Schüsse'),
			$this->buildPercentRatioRow('Schussgenauigkeit', $homeShotsOnTarget, max(0, $homeStatistics['shoots'] - $homeShotsOnTarget), $guestShotsOnTarget, max(0, $guestStatistics['shoots'] - $guestShotsOnTarget), 0, 'Schüsse'),

			$this->buildAbsoluteRow('Tore', $homeStatistics['goals'], $guestStatistics['goals'], 'Angriff'),
			$this->buildAbsoluteRow('Freistöße', $homeFreeKicks, $guestFreeKicks, 'Angriff'),
			$this->buildAbsoluteRow('Elfmeter', $homePenalties, $guestPenalties, 'Angriff'),

			$this->buildPercentRatioRow('Passgenauigkeit', $homeStatistics['passes_successed'], $homeStatistics['passes_failed'], $guestStatistics['passes_successed'], $guestStatistics['passes_failed'], 0, 'Pässe'),

			$this->buildPercentRatioRow('Zweikämpfe', $homeStatistics['wontackles'], $homeStatistics['losttackles'], $guestStatistics['wontackles'], $guestStatistics['losttackles'], 0, 'Verteidigung'),
			$this->buildAbsoluteRow('Abgefangene Bälle', $homeStatistics['interceptions'], $guestStatistics['interceptions'], 'Verteidigung'),
			$this->buildAbsoluteRow('Fouls', $homeStatistics['foulsCommitted'], $guestStatistics['foulsCommitted'], 'Verteidigung'),
			$this->buildAbsoluteRow('Gelbe Karten', $homeStatistics['yellowCards'], $guestStatistics['yellowCards'], 'Verteidigung'),
			$this->buildAbsoluteRow('Rote Karten', $homeStatistics['redCards'], $guestStatistics['redCards'], 'Verteidigung'),

			$this->buildAbsoluteRow('Paraden', $homeStatistics['saves'], $guestStatistics['saves'], 'Torhüter')
		);

		return array(
			'match' => $match,
			'homeStatistics' => $homeStatistics,
			'guestStatistics' => $guestStatistics,
			'statisticsRows' => $rows
		);
	}

	private function normalizeStatsRow($row) {
		$keys = array(
			'shoots', 'ballcontacts', 'wontackles', 'losttackles', 'passes_successed', 'passes_failed',
			'goals', 'yellowCards', 'redCards', 'interceptions', 'foulsCommitted', 'foulsSuffered', 'saves'
		);
		foreach ($keys as $k) {
			$row[$k] = isset($row[$k]) ? (int) $row[$k] : 0;
		}
		return $row;
	}

	private function countYouthReportEvents($matchId, $isHomeActive, $typePattern) {
		$result = $this->_db->querySelect(
			'COUNT(*) AS c',
			'youth_matchreport AS R INNER JOIN spiel_text AS T ON T.id = R.message_id',
			'R.match_id = %d AND R.active_home = %d AND T.aktion LIKE \'%s\'',
			array($matchId, $isHomeActive ? 1 : 0, $typePattern),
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

}

?>
