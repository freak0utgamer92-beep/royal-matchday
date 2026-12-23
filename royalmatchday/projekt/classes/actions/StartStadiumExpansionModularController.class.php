<?php
/******************************************************

  This file is part of OpenWebSoccer-Sim.

******************************************************/

/**
 * Start a season-based modular stadium expansion (loan + per-stand construction).
 */
class StartStadiumExpansionModularController implements IActionController {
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
		$teamId = $user->getClubId($this->_websoccer, $this->_db);
		if ($teamId < 1) {
			return null;
		}

		$tribune = isset($parameters['tribune']) ? $parameters['tribune'] : '';
		$projectSize = isset($parameters['project_size']) ? $parameters['project_size'] : '';
		$builderId = isset($parameters['builder_id']) ? (int) $parameters['builder_id'] : 0;

		StadiumExpansionDataService::startProject($this->_websoccer, $this->_db, $teamId, $builderId, $tribune, $projectSize);

		ActionLogDataService::createOrUpdateActionLog($this->_websoccer, $this->_db, $user->id, 'start-stadium-expansion-modular');

		return 'stadium';
	}
}
