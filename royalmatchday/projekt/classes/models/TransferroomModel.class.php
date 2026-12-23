<?php

class TransferroomModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return (int) getConfig('transferroom_enabled') === 1;
	}

	public function getTemplateParameters() {
		$clubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		if ($clubId < 1) throw new Exception(getMessage('feature_requires_team'));
		$team = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, $clubId);
		$currency = trim((string) getConfig('game_currency'));
		if ($currency === '') $currency = '€';
		$money = function($amount) use ($currency) {
			return number_format((float) $amount, 0, ',', '.') . ' ' . $currency;
		};
		$openRequests = AiTransferRoomService::listOpenRequests($this->_db, $clubId, 10);
		$ownRequests = AiTransferRoomService::listOwnRequests($this->_db, $clubId, 10);
		$requestIds = array();
		foreach (array_merge($openRequests, $ownRequests) as $request) {
			if (!empty($request['id'])) {
				$requestIds[] = (int) $request['id'];
			}
		}
		$marketParams = array(
			'transferplayers' => array(),
			'loanplayers' => array(),
			'freeplayers' => array(),
			'playerscount' => 0,
			'paginator' => null,
			'transfermarket_listoptions' => array(),
			'transfermarket_playstyles' => array()
		);
		$requestTab = trim((string) $this->_websoccer->getRequestParameter('tab'));
		$requestMarketType = trim((string) $this->_websoccer->getRequestParameter('type'));
		$needsPlayerMarket = !($requestTab === 'market' && in_array($requestMarketType, array('latest', 'auction', 'mybids', 'mytransfers', 'youth'), true));
		if ($needsPlayerMarket) {
			try {
				$marketModel = new TransfermarketOverviewModel($this->_db, $this->_i18n, $this->_websoccer);
				$marketParams = $marketModel->getTemplateParameters();
			} catch (Exception $e) {
				// The TransferRoom itself remains usable when the classic market is unavailable.
			}
		}
		$marketStats = array(
			'new_today' => 0,
			'total_value' => 0,
			'popular_position' => '-',
			'auctions_today' => 0,
			'countries' => 0
		);
		$positionCounts = array();
		$countries = array();
		foreach (array_merge($marketParams['transferplayers'], $marketParams['loanplayers'], $marketParams['freeplayers']) as $marketPlayer) {
			$marketStats['total_value'] += (int) ($marketPlayer['marketvalue'] ?? 0);
			$positionKey = (string) ($marketPlayer['position_main'] ?? $marketPlayer['position'] ?? '');
			if ($positionKey !== '') {
				$positionCounts[$positionKey] = ($positionCounts[$positionKey] ?? 0) + 1;
			}
			$countryKey = (string) ($marketPlayer['nationality'] ?? '');
			if ($countryKey !== '') {
				$countries[$countryKey] = true;
			}
		}
		if (!empty($positionCounts)) {
			arsort($positionCounts);
			$marketStats['popular_position'] = (string) key($positionCounts);
		}
		$marketStats['countries'] = count($countries);
		$marketStats['total_value_formatted'] = MarketValuePresentationService::format($marketStats['total_value'], $currency);

		return array_merge($marketParams, array(
			'tr_open_requests' => $openRequests,
			'tr_own_requests' => $ownRequests,
			'tr_request_suggestions' => AiTransferRoomService::listRequestSuggestionDetails($this->_db, $requestIds),
			'tr_offered_players' => AiTransferRoomService::listIncomingSuggestions($this->_db, $clubId, 10),
			'tr_my_suggestions' => AiTransferRoomService::listOwnSuggestions($this->_db, $clubId, 10),
			'tr_feed' => AiTransferRoomService::listFeed($this->_db, 10),
			'tr_suggestion_candidates' => AiTransferRoomService::listSuggestionCandidates($this->_db, $clubId),
			'tr_match_breakdown' => AiTransferRoomService::getMatchingAnalysis($this->_db, $clubId),
			'tr_budget' => $money((int) ($team['team_budget'] ?? 0)),
			'tr_salary_budget' => $money((int) ($team['team_budget_salary'] ?? $team['salary_budget'] ?? 0)),
			'tr_market_stats' => $marketStats
		));
	}
}

?>
