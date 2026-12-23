<?php

/**
 * Removes a player's open transfer clauses from the finances overview (status inactive).
 * Intended use: after all agreed payments/bonuses for that player are settled.
 */
class FinanceDismissPlayerClausesController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		FinanceSeasonViewService::requireFinancePost();
		$teamId = $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		if ($teamId === null || (int) $teamId < 1) {
			throw new Exception(getMessage('feature_requires_team'));
		}

		$direction = isset($parameters['clause_direction']) ? strtolower(trim((string) $parameters['clause_direction'])) : '';
		if (!in_array($direction, array('incoming', 'outgoing'), true)) {
			throw new Exception(getMessage('error_page_not_found'));
		}

		$isYouth = !empty($parameters['youth']) && (string) $parameters['youth'] === '1';
		$playerParam = isset($parameters['player_id']) ? (int) $parameters['player_id'] : 0;
		if ($playerParam < 1) {
			throw new Exception(getMessage('error_page_not_found'));
		}

		$linkedClubIds = $this->getLinkedClubIds((int) $teamId);
		if (!count($linkedClubIds)) {
			throw new Exception(getMessage('feature_requires_team'));
		}

		$n = AdvancedTransferDataService::dismissActiveClausesForPlayerInFinanceOverview(
			$this->_websoccer,
			$this->_db,
			$playerParam,
			$isYouth,
			$linkedClubIds,
			$direction
		);

		if ($n < 1) {
			throw new Exception(getMessage('finances_clause_dismiss_none'));
		}

		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
			getMessage('finances_clause_dismiss_success_title'),
			getMessage('finances_clause_dismiss_success_message', array($n))));

		return 'finances';
	}

	private function getLinkedClubIds($teamId) {
		$clubIds = array((int) $teamId);
		if (class_exists('ReserveTeamsDataService')) {
			try {
				ReserveTeamsDataService::ensureSchema($this->_db);
				$linked = ReserveTeamsDataService::getLinkedClubsByClubId($this->_db, (int) $teamId);
				$proId = (int) ($linked['professional_club_id'] ?? 0);
				$resId = (int) ($linked['reserve_club_id'] ?? 0);
				if ($proId > 0) {
					$clubIds[] = $proId;
				}
				if ($resId > 0) {
					$clubIds[] = $resId;
				}
			} catch (Exception $e) {
				// ignore
			}
		}
		return array_values(array_unique(array_filter(array_map('intval', $clubIds), function ($id) {
			return $id > 0;
		})));
	}
}
