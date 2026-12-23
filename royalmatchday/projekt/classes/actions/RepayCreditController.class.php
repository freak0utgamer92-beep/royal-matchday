<?php
class RepayCreditController implements IActionController {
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
		if (!class_exists('CreditDataService')) {
			require_once dirname(__FILE__) . '/../services/CreditDataService.class.php';
		}
		CreditDataService::repayFull($this->_websoccer, $this->_db, $teamId);
		SocialFeedDataService::setFlash('success', $this->_i18n->getMessage('credit_repay_subject'), '');
		return 'finances';
	}
}

