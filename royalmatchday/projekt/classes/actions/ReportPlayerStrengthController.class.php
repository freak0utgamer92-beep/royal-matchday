<?php

require_once(__DIR__ . '/../services/PlayerStrengthReportService.class.php');

class ReportPlayerStrengthController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		$report = PlayerStrengthReportService::createReport(
			$this->_websoccer,
			$this->_db,
			(int) ($parameters['player_id'] ?? 0),
			(int) ($parameters['club_id'] ?? 0)
		);
		$this->_websoccer->addFrontMessage(new FrontMessage(
			MESSAGE_TYPE_SUCCESS,
			'Stärke gemeldet',
			$report['player_name'] . ' wurde zur Prüfung an das Admin-Team gemeldet.'
		));
		$returnPage = strtolower(trim((string) ($parameters['return_page'] ?? 'team')));
		if (!in_array($returnPage, array('team', 'myteam', 'reserve-squad'), true)) $returnPage = 'team';
		// Action responses are page IDs, not URLs. Keep the club context in the
		// current request when returning to a club profile.
		$_REQUEST['id'] = (int) ($parameters['club_id'] ?? 0);
		$_GET['id'] = $_REQUEST['id'];
		return $returnPage;
	}
}

?>
