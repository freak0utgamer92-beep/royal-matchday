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
 * Provides players of own team.
 */
class MyTeamModel implements IModel {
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
		
		$teamId = $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		$activeTab = strtolower(trim((string) $this->_websoccer->getRequestParameter('tab')));
		$numberScope = strtolower(trim((string) $this->_websoccer->getRequestParameter('scope')));
		if (!in_array($numberScope, array('pro', 'reserve', 'youth'), true)) $numberScope = 'pro';
		$numberData = null;
		if ($activeTab === 'numbers' && $teamId > 0 && class_exists('SquadNumberService')) {
			$numberData = SquadNumberService::getManagementPayload(
				$this->_websoccer, $this->_db, $teamId, $numberScope,
				(int) $this->_websoccer->getRequestParameter('selected')
			);
		}
		$captain_id = TeamsDataService::getTeamCaptainIdOfTeam($this->_websoccer, $this->_db, $teamId);
		SquadRosterViewHelper::ensurePositionAdjustColumns($this->_db);
		$currentSeasonId = SquadRosterViewHelper::getCurrentSeasonId($this->_db);
		
		$players = array();
		$outgoingLoans = array();
		$reserveLinks = array('reserve_club_id' => 0, 'current_is_reserve' => 0);
		if ($teamId > 0) {
			$reserveLinks = ReserveTeamsDataService::getLinkedClubsByClubId($this->_db, $teamId);
			$players = PlayersDataService::getPlayersOfTeamById($this->_websoccer, $this->_db, $teamId);
			if (count($players)) {
				$players = SquadRosterViewHelper::enrichProfessionalPlayersWithLoanAndAdjust(
					$this->_db, $players, $teamId, $currentSeasonId);
				if (class_exists('SquadUsageRoleService')) {
					$players = SquadUsageRoleService::enrichPlayers($this->_db, $teamId, $players);
				}
			}
			$outgoingLoans = SquadRosterViewHelper::getOutgoingLoans($this->_db, $teamId);
		}

		$playersAll = array_values(PlayerDevelopmentPipelineService::rosterDevelopment($this->_db,$players));
		$pres = SquadRosterViewHelper::computeKpiAndSidebar($playersAll);
		$line = trim((string) $this->_websoccer->getRequestParameter('line'));
		$linePool = $this->filterByLine($playersAll, $line);
		list($filtered, $pmFilter) = SquadRosterViewHelper::applyPmAndSearchFilters($this->_websoccer, $linePool);
		$this->sortPlayers($filtered, trim((string) $this->_websoccer->getRequestParameter('sort')));
		$playersOut = SquadRosterViewHelper::enrichForCards($filtered, $this->_db);
		$vqFilter = strtolower((string) $this->_websoccer->getRequestParameter('vq'));
		if (strlen($vqFilter) && in_array($vqFilter, array('legend', 'star', 'talent'), true)) {
			$playersOut = array_values(array_filter($playersOut, function ($p) use ($vqFilter) {
				return ((string) ($p['veteran_tier'] ?? '')) === $vqFilter;
			}));
		}
		$playersOut = SquadRosterViewHelper::enrichWithPositionAdjustOptions($playersOut);
		$extra = $this->buildRosterMeta($playersAll);
		$pres['squad_kpi']['sum_market_value'] = $extra['sum_market_value'];
		$pres['squad_kpi']['squad_limit'] = max(50, count($playersAll));
		$pres['squad_kpi']['injured_count'] = (int) ($pres['squad_sidebar']['injured_count'] ?? 0);
		$pres['squad_kpi']['contracts_expiring'] = $extra['contracts']['expiring'];
		$pres['squad_kpi']['players_without_appearance'] = $extra['players_without_appearance'];

		$veteranUi = SquadRosterViewHelper::buildVeteranUiPayload(
			$this->_db,
			(int) ($reserveLinks['professional_club_id'] ?? $teamId),
			(int) ($reserveLinks['reserve_club_id'] ?? 0)
		);

		return array(
			'suppress_global_sidebar' => true,
			'players' => $playersOut,
			'outgoing_loans' => $outgoingLoans,
			'players_total' => $pres['players_total'],
			'players_filtered_count' => count($playersOut),
			'squad_kpi' => $pres['squad_kpi'],
			'squad_sidebar' => $pres['squad_sidebar'],
			'filter_pm' => $pmFilter,
			'filter_sq' => $this->_websoccer->getRequestParameter('sq'),
			"captain_id" => $captain_id,
			"reserve_club_id" => isset($reserveLinks['reserve_club_id']) ? (int) $reserveLinks['reserve_club_id'] : 0,
			"current_is_reserve" => isset($reserveLinks['current_is_reserve']) ? (int) $reserveLinks['current_is_reserve'] : 0,
			"position_adjust_current_season_id" => $currentSeasonId,
			'squad_page' => 'myteam',
			'squad_profile_page' => 'player',
			'squad_ajax_page' => 'myteam',
			// The action menu uses this explicit club ID for the strength-report
			// endpoint. It keeps the report limited to the manager's own squad.
			'squad_strength_report_club_id' => $teamId,
			'squad_is_youth' => false,
			'veteranUi' => $veteranUi,
			'filter_vq' => (string) $this->_websoccer->getRequestParameter('vq'),
			'squad_line' => $line,
			'squad_can_manage' => true,
			'squad_role_stats' => $extra['roles'],
			'squad_contract_stats' => $extra['contracts'],
			'squad_nationalities' => $extra['nationalities'],
			'squad_filter_values' => array(
				'nationality' => trim((string) $this->_websoccer->getRequestParameter('nationality')),
				'contract' => trim((string) $this->_websoccer->getRequestParameter('contract')),
				'strength_band' => trim((string) $this->_websoccer->getRequestParameter('strength_band')),
				'role' => trim((string) $this->_websoccer->getRequestParameter('role')),
				'sort' => trim((string) $this->_websoccer->getRequestParameter('sort')),
				'sq' => trim((string) $this->_websoccer->getRequestParameter('sq')),
			),
			'squad_active_tab' => $activeTab === 'numbers' ? 'numbers' : 'players',
			'squad_number_data' => $numberData,
		);
	}

	private function filterByLine(array $players, $line) {
		$groups = array(
			'goaly' => array('T', 'TW'),
			'defense' => array('LV', 'IV', 'RV'),
			'midfield' => array('DM', 'ZM', 'LM', 'OM', 'RM'),
			'striker' => array('LS', 'MS', 'ST', 'RS'),
		);
		if (!isset($groups[$line])) return $players;
		return array_values(array_filter($players, function ($player) use ($groups, $line) {
			return in_array(strtoupper((string) ($player['position_main'] ?? '')), $groups[$line], true)
				|| ($line === 'goaly' && (string) ($player['position'] ?? '') === 'goaly');
		}));
	}

	private function sortPlayers(array &$players, $sort) {
		$order = array('T'=>1,'TW'=>1,'LV'=>2,'IV'=>3,'RV'=>4,'DM'=>5,'ZM'=>6,'LM'=>7,'OM'=>8,'RM'=>9,'LS'=>10,'MS'=>11,'ST'=>11,'RS'=>12);
		usort($players, function ($a, $b) use ($sort, $order) {
			if ($sort === 'strength') return (float) ($b['strength'] ?? 0) <=> (float) ($a['strength'] ?? 0);
			if ($sort === 'age') return (int) ($a['age'] ?? 0) <=> (int) ($b['age'] ?? 0);
			if ($sort === 'marketvalue') return (int) ($b['marketvalue'] ?? 0) <=> (int) ($a['marketvalue'] ?? 0);
			if ($sort === 'contract') return (int) ($a['contract_matches'] ?? 0) <=> (int) ($b['contract_matches'] ?? 0);
			if ($sort === 'role') {
				$r = array('starter'=>1,'rotation'=>2,'squad'=>3,'none'=>4,'provisional'=>5);
				return ($r[$a['squad_usage_role'] ?? 'provisional'] ?? 9) <=> ($r[$b['squad_usage_role'] ?? 'provisional'] ?? 9);
			}
			$cmp = ($order[strtoupper((string) ($a['position_main'] ?? ''))] ?? 99) <=> ($order[strtoupper((string) ($b['position_main'] ?? ''))] ?? 99);
			return $cmp !== 0 ? $cmp : ((float) ($b['strength'] ?? 0) <=> (float) ($a['strength'] ?? 0));
		});
	}

	private function buildRosterMeta(array $players) {
		$roles = array('starter'=>0,'rotation'=>0,'squad'=>0,'none'=>0,'provisional'=>0);
		$contracts = array('long'=>0,'two'=>0,'one'=>0,'expiring'=>0);
		$nations = array(); $sumMv = 0; $without = 0;
		foreach ($players as $player) {
			$role = (string) ($player['squad_usage_role'] ?? 'provisional');
			if (!isset($roles[$role])) $role = 'provisional';
			$roles[$role]++;
			if ((int) ($player['squad_usage_starts'] ?? 0) + (int) ($player['squad_usage_subs'] ?? 0) === 0) $without++;
			$seasons = max(0, (int) ($player['contract_matches'] ?? 0));
			if ($seasons <= 0) $contracts['expiring']++; elseif ($seasons === 1) $contracts['one']++; elseif ($seasons === 2) $contracts['two']++; else $contracts['long']++;
			$sumMv += (int) ($player['marketvalue'] ?? $player['player_marketvalue'] ?? $player['marktwert'] ?? 0);
			$nation = trim((string) ($player['player_nationality'] ?? $player['nation'] ?? ''));
			if ($nation !== '') $nations[$nation] = $nation;
		}
		ksort($nations, SORT_NATURAL | SORT_FLAG_CASE);
		return array('roles'=>$roles,'contracts'=>$contracts,'nationalities'=>array_values($nations),'sum_market_value'=>$sumMv,'players_without_appearance'=>$without);
	}
	
}

?>
