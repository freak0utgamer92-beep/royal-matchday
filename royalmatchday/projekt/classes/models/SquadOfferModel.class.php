<?php
/******************************************************
 *
 *  This file is part of OpenWebSoccer-Sim.
 *
 *  OpenWebSoccer-Sim is free software: you can redistribute it
 *  and/or modify it under the terms of the
 *  GNU Lesser General Public License
 *  as published by the Free Software Foundation, either version 3 of
 *  the License, or any later version.
 *
 *  OpenWebSoccer-Sim is distributed in the hope that it will be
 *  useful, but WITHOUT ANY WARRANTY; without even the implied
 *  warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *  See the GNU Lesser General Public License for more details.
 *
 *  You should have received a copy of the GNU Lesser General Public License
 *  along with OpenWebSoccer-Sim.
 *  If not, see <http://www.gnu.org/licenses/>.
 *
 ******************************************************/

class SquadOfferModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return true;
	}

	private static function resolvePositionGroup(array $player, $sourceGroup = '') {
		$positions = array(
			strtoupper(trim((string) ($player['position_main'] ?? ''))),
			strtoupper(trim((string) ($player['position'] ?? ''))),
			strtoupper(trim((string) $sourceGroup))
		);
		foreach ($positions as $position) {
			// Covers the historic values T/TW/GK, the converted value goaly and German variants such as Torhüter.
			if (in_array($position, array('T', 'TW', 'GK', 'GOALY', 'GOALKEEPER'), true) || strpos($position, 'TOR') === 0) return 'goalkeeper';
		}
		if (array_intersect($positions, array('LV', 'IV', 'RV', 'LIB', 'DEFENSE', 'DEFENCE', 'ABWEHR'))) return 'defence';
		if (array_intersect($positions, array('DM', 'ZM', 'LM', 'OM', 'RM', 'MIDFIELD', 'MITTELFELD'))) return 'midfield';
		return 'attack';
	}

	public function getTemplateParameters() {
		SquadForumDataService::ensureSchema($this->_db);

		$user = $this->_websoccer->getUser();
		$clubId = $user->getClubId($this->_websoccer, $this->_db);

		$club = TeamsDataService::getTeamById($this->_websoccer, $this->_db, $clubId);

		$playersByPos = PlayersDataService::getPlayersOfTeamByPosition($this->_websoccer, $this->_db, $clubId);
		$players = array();
		foreach ($playersByPos as $pos => $list) {
			foreach ($list as $p) {
				$p['position_group'] = self::resolvePositionGroup($p, $pos);
				$p['position_group_label'] = array('goalkeeper' => 'TORHÜTER', 'defence' => 'ABWEHR', 'midfield' => 'MITTELFELD', 'attack' => 'STURM')[$p['position_group']];
				$players[] = $p;
			}
		}

		$offerTypes = SquadForumDataService::getOfferTypes($this->_db, $clubId);
		$offerTerms = SquadForumDataService::getOfferTerms($this->_db, $clubId);
		$threadInfo = SquadForumDataService::getTeamThreadInfo($this->_db, $clubId);
		$summary = array('total' => count($players), 'sale' => 0, 'loan' => 0, 'both' => 0, 'swap' => 0, 'unsellable' => 0, 'offered' => 0);
		$groupCounts = array('goalkeeper' => 0, 'defence' => 0, 'midfield' => 0, 'attack' => 0);
		foreach ($players as $player) {
			$pid = (int) ($player['id'] ?? 0);
			$type = isset($offerTypes[$pid]) ? (int) $offerTypes[$pid] : SquadForumDataService::OFFER_ALL;
			if ($type === SquadForumDataService::OFFER_SALE_ONLY) $summary['sale']++;
			elseif ($type === SquadForumDataService::OFFER_LOAN_ONLY) $summary['loan']++;
			elseif ($type === SquadForumDataService::OFFER_UNSELLABLE) $summary['unsellable']++;
			elseif ($type === SquadForumDataService::OFFER_SWAP_ONLY) $summary['swap']++;
			else $summary['both']++;
			if ($type !== SquadForumDataService::OFFER_UNSELLABLE) $summary['offered']++;
			$key = (string) ($player['position_group'] ?? 'attack');
			if (isset($groupCounts[$key])) $groupCounts[$key]++;
		}
		$forumConfigured = class_exists('WoltLabForumBridgeService') && WoltLabForumBridgeService::isConfigured();
		$forumBaseUrl = class_exists('WoltLabForumBridgeService')
			? WoltLabForumBridgeService::getForumBaseUrl()
			: rtrim((string) getConfig('woltlab_forum_base_url', ''), '/');
		$forumBoardId = (int) getConfig('woltlab_forum_board_id', 0);
		if ($forumBoardId <= 0 || $forumBoardId === 11) $forumBoardId = 12;
		$threadId = (int) ($threadInfo['thread_id'] ?? 0);
		$threadUrl = ($threadId > 0 && $forumBaseUrl !== '') ? $forumBaseUrl . '/thread/' . $threadId . '/' : '';

		return array(
			'club' => $club,
			'players' => $players,
			'offerTypes' => $offerTypes,
			'offerTerms' => $offerTerms,
			'threadInfo' => $threadInfo,
			'squadOfferSummary' => $summary,
			'squadOfferGroupCounts' => $groupCounts,
			'defaults' => array(
				'overwrite' => true,
				'sort_positions' => true,
				'show_marketvalue' => true,
				'show_attributes' => true,
				'show_strength' => true,
				'show_age' => true,
				'show_contract' => true,
				'show_picture' => true
			),
			'forumConfig' => array(
				'baseUrl' => $forumBaseUrl,
				'boardId' => $forumBoardId,
				'configured' => $forumConfigured,
				'threadUrl' => $threadUrl
			)
		);
	}
}

?>

