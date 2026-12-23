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
class MyYouthTeamModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return getConfig("youth_enabled");
	}

	public function getTemplateParameters() {

		$teamId = $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		$reserveLinks = array('reserve_club_id' => 0, 'current_is_reserve' => 0);
		if ($teamId > 0) {
			$reserveLinks = ReserveTeamsDataService::getLinkedClubsByClubId($this->_db, $teamId);
		}
		$youthPathway = YouthPathwayService::getClubPathway($this->_db, $teamId);
		$youthDevelopmentPolicy = method_exists('YouthPathwayService', 'getDevelopmentPolicy')
			? YouthPathwayService::getDevelopmentPolicy()
			: array(
				'matches_per_week' => max(0, (int) getConfig('youth_academy_matches_per_week', 1)),
				'trainer_weight' => max(0, (int) getConfig('youth_academy_weight_trainer', 10)),
				'training_weight' => max(0, (int) getConfig('youth_academy_weight_training', 15)),
				'match_weight' => max(0, (int) getConfig('youth_academy_weight_match', 10)),
				'random_weight' => max(0, (int) getConfig('youth_academy_weight_random', 5)),
				'minimum_u19_age' => max(14, (int) getConfig('youth_academy_min_age_youth', 15)),
				'u19_readiness' => max(0, (int) getConfig('youth_academy_readiness_youth', 60)),
			);
		$youthTransferPolicy = class_exists('YouthTransferPolicyService')
			&& method_exists('YouthTransferPolicyService', 'getSummary')
			? YouthTransferPolicyService::getSummary($this->_websoccer)
			: array(
				'contract_offer_min_age' => (int) getConfig('youth_transfer_contract_offer_min_age', 16),
				'training_compensation_percent' => 0,
				'supports_loans' => false,
				'supports_installments' => false,
				'supports_contract_clauses' => false,
			);

		SquadRosterViewHelper::ensureYouthPositionAdjustColumns($this->_db);
		$currentSeasonId = SquadRosterViewHelper::getCurrentSeasonId($this->_db);

		$players = array();
		if ($teamId > 0) {
			$players = YouthPlayersDataService::getYouthPlayersOfTeam($this->_websoccer, $this->_db, $teamId);
			$players = PlayerNationalityService::attach($this->_db,$players,'youthplayer');
			foreach ($players as $idx => &$pl) {
				YouthPlayersDataService::normalizeYouthPlayerRowForSquadUi($this->_db, $pl);
			}
			unset($pl);
			if (count($players)) {
				$players = SquadRosterViewHelper::enrichYouthPlayersWithAdjust(
					$this->_db, $players, $teamId, $currentSeasonId);
			}
		}

		$playersAll = array_values(PlayerDevelopmentPipelineService::rosterDevelopment($this->_db,$players,true));
		$hub = YouthSquadHubService::build($this->_db, $playersAll, $youthPathway);
		$playersAll = $hub['players'];
		$filtered = $this->applyYouthHubFilters($playersAll);
		$this->sortYouthHubPlayers($filtered);
		$filteredCount = count($filtered);
		$perPage = 20;
		$page = max(1, (int) $this->_websoccer->getRequestParameter('ypage'));
		$pageCount = max(1, (int) ceil($filteredCount / $perPage));
		$page = min($page, $pageCount);
		$filtered = array_slice($filtered, ($page - 1) * $perPage, $perPage);
		$playersOut = SquadRosterViewHelper::enrichForCards($filtered, $this->_db);
		$playersOut = SquadRosterViewHelper::enrichWithPositionAdjustOptions($playersOut);

		return array(
			'players' => $playersOut,
			'players_total' => count($playersAll),
			'players_filtered_count' => $filteredCount,
			'youth_hub' => $hub,
			'youth_filters' => $this->getYouthHubFilters(),
			'youth_pagination' => array('page' => $page, 'pages' => $pageCount, 'per_page' => $perPage),
			'youth_filter_query' => $this->buildYouthFilterQuery(),
			'captain_id' => 0,
			'reserve_club_id' => isset($reserveLinks['reserve_club_id']) ? (int) $reserveLinks['reserve_club_id'] : 0,
			'has_reserve' => !empty($youthPathway['has_reserve']),
			'youth_pathway' => $youthPathway,
			'youth_development_policy' => $youthDevelopmentPolicy,
			'youth_transfer_policy' => $youthTransferPolicy,
			'current_is_reserve' => 0,
			'position_adjust_current_season_id' => $currentSeasonId,
			'squad_page' => 'youth-team',
			'squad_profile_page' => 'youthplayer',
			'squad_ajax_page' => 'youth-team',
			'squad_is_youth' => true,
			'suppress_global_sidebar' => true,
		);
	}

	private function getYouthHubFilters() {
		return array(
			'q' => trim((string) $this->_websoccer->getRequestParameter('yq')),
			'position' => strtoupper(trim((string) $this->_websoccer->getRequestParameter('ypos'))),
			'age' => (int) $this->_websoccer->getRequestParameter('yage'),
			'potential' => (int) $this->_websoccer->getRequestParameter('ypotential'),
			'recommendation' => trim((string) $this->_websoccer->getRequestParameter('yrec')),
			'sort' => trim((string) $this->_websoccer->getRequestParameter('ysort')) ?: 'strength_desc',
		);
	}

	private function applyYouthHubFilters(array $players) {
		$f = $this->getYouthHubFilters();
		return array_values(array_filter($players, function ($player) use ($f) {
			$name = strtolower(trim((string) ($player['firstname'] ?? '') . ' ' . (string) ($player['lastname'] ?? '')));
			if ($f['q'] !== '' && strpos($name, strtolower($f['q'])) === false) return false;
			$main = strtoupper(trim((string) ($player['position_main'] ?? '')));
			if ($f['position'] !== '') {
				$map = array('TW' => array('T', 'TW'), 'AV' => array('LV', 'RV'), 'ST' => array('LS', 'MS', 'RS', 'ST'));
				$allowed = isset($map[$f['position']]) ? $map[$f['position']] : array($f['position']);
				if (!in_array($main, $allowed, true)) return false;
			}
			if ($f['age'] > 0 && (int) ($player['age'] ?? 0) !== $f['age']) return false;
			if ($f['potential'] > 0 && (int) ($player['youth_potential_stars'] ?? 0) !== $f['potential']) return false;
			if ($f['recommendation'] !== '' && (string) ($player['youth_recommendation_key'] ?? '') !== $f['recommendation']) return false;
			return true;
		}));
	}

	private function sortYouthHubPlayers(array &$players) {
		$sort = $this->getYouthHubFilters()['sort'];
		usort($players, function ($a, $b) use ($sort) {
			if ($sort === 'age_asc') $result = (int) ($a['age'] ?? 0) <=> (int) ($b['age'] ?? 0);
			elseif ($sort === 'potential_desc') $result = (int) ($b['youth_potential'] ?? 0) <=> (int) ($a['youth_potential'] ?? 0);
			elseif ($sort === 'development_desc') $result = (int) ($b['youth_development_score'] ?? 0) <=> (int) ($a['youth_development_score'] ?? 0);
			else $result = (float) ($b['strength'] ?? 0) <=> (float) ($a['strength'] ?? 0);
			if ($result !== 0) return $result;
			return strcasecmp((string) ($a['lastname'] ?? ''), (string) ($b['lastname'] ?? ''));
		});
	}

	private function buildYouthFilterQuery() {
		$f = $this->getYouthHubFilters();
		$parts = array();
		$names = array('q' => 'yq', 'position' => 'ypos', 'age' => 'yage', 'potential' => 'ypotential', 'recommendation' => 'yrec', 'sort' => 'ysort');
		foreach ($names as $key => $name) {
			if ((string) $f[$key] !== '') $parts[] = $name . '=' . rawurlencode((string) $f[$key]);
		}
		return implode('&', $parts);
	}

}

?>
