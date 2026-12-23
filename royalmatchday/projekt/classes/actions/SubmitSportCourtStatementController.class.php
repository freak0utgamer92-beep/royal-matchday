<?php

class SubmitSportCourtStatementController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		$user = $this->_websoccer->getUser();
		$userId = (int) $user->id;
		$teamId = (int) $user->getClubId($this->_websoccer, $this->_db);
		if ($teamId < 1) {
			throw new Exception(getMessage('feature_requires_team'));
		}
		$caseId = (int) ($parameters['case_id'] ?? 0);
		$statement = trim((string) ($parameters['statement'] ?? ''));
		$caseRes = $this->_db->querySelect('*', SportCourtDataService::T_CASE, 'id = %d', $caseId, 1);
		$case = $caseRes->fetch_array();
		$caseRes->free();
		if (!$case) {
			throw new Exception(getMessage('sportcourt_err_case_not_found'));
		}
		$isAccused = ((int) ($case['accused_user_id'] ?? 0) === $userId) || ((int) ($case['accused_team_id'] ?? 0) === $teamId);
		if (!$isAccused) {
			throw new Exception(getMessage('sportcourt_err_not_allowed'));
		}
		SportCourtDataService::addStatement($this->_db, $caseId, $userId, $teamId, $statement);
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage('sportcourt_statement_submit_success'), ''));
		return null;
	}
}

?>
