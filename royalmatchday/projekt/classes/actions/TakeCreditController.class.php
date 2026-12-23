<?php
class TakeCreditController implements IActionController {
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
		$teamId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		if ($teamId < 1) {
			throw new Exception(getMessage("feature_requires_team"));
		}
		$bankId = (int) ($parameters['bank_id'] ?? 0);
		$amount = (int) ($parameters['amount'] ?? 0);
		$duration = (int) ($parameters['duration_seasons'] ?? 1);
		if ($bankId < 1 || $amount < 1) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}

		if (!class_exists('CreditDataService')) {
			require_once dirname(__FILE__) . '/../services/CreditDataService.class.php';
		}
		$confirmedRate = $_POST['quoted_interest'] ?? '';
		if (!is_string($confirmedRate) || !preg_match('/^\d{1,3}(?:\.\d{1,2})?$/D', $confirmedRate)) {
			throw new RuntimeException('Bitte bestätige das aktuelle Bankangebot.');
		}
		CreditDataService::takeCredit($this->_websoccer, $this->_db, $teamId, $bankId, $amount, $duration, $confirmedRate);
		SocialFeedDataService::setFlash('success', $this->_i18n->getMessage('credit_take_subject'), '');
		return 'finances';
	}
}

