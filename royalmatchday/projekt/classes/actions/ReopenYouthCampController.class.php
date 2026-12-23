<?php
class ReopenYouthCampController implements IActionController {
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
			throw new Exception(getMessage("feature_requires_team"));
		}
		YouthCampDataService::ensureSchema($this->_db);

		$teamCampId = (int) ($parameters['teamcampid'] ?? 0);
		$camp = YouthCampDataService::getTeamCampById($this->_db, $teamCampId);
		if (!$camp || (int) $camp['team_id'] !== (int) $teamId) {
			throw new Exception(getMessage("youthcamp_err_not_owner"));
		}
		if (($camp['status'] ?? '') === 'building') {
			throw new Exception(getMessage("youthcamp_err_reopen_building"));
		}
		$this->_db->queryUpdate(
			array(
				'status' => 'active',
				'last_cost_ts' => getNowAsTimestamp(),
				'last_generation_ts' => getNowAsTimestamp()
			),
			'youthcamp_team',
			'id = %d',
			$teamCampId
		);

		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage("youthcamp_reopen_success"), ""));
		return "youth-camp";
	}
}

?>
