<?php

class TransferRoomCreateSuggestionController implements IActionController {
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		$user = $this->_websoccer->getUser();
		$clubId = (int) $user->getClubId($this->_websoccer, $this->_db);
		if ($clubId < 1) throw new Exception(getMessage('feature_requires_team'));
		$moneyKeys = array('offer_amount','contract_salary','contract_goal_bonus','contract_appearance_bonus',
			'contract_assist_bonus','contract_clean_sheet_bonus','contract_title_bonus','contract_release_clause',
			'performance_bonus_amount','loan_fee','loan_buy_option_price','loan_buy_obligation_price');
		foreach ($moneyKeys as $key) {
			$parameters[$key] = StringUtil::digitsOnlyInt((string) ($parameters[$key] ?? '0'));
		}
		AiTransferRoomService::createManagerSuggestion(
			$this->_db, (int) $parameters['request_id'], $clubId, (int) $user->id,
			(int) $parameters['player_id'], $parameters
		);
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, 'TransferRoom',
			'Der verbindliche Vorschlag wurde mit allen Konditionen übermittelt.'));
		return 'transferroom';
	}
}

?>
