<?php

require_once(__DIR__ . '/../services/ScoutingScoutDataService.class.php');

class BookScoutingScoutCourseController implements IActionController {
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		$clubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		if ($clubId < 1) {
			throw new Exception(getMessage("feature_requires_team"));
		}

		$clubScoutId = (int) ($parameters['id'] ?? 0);
		$course = (string) ($parameters['course'] ?? '');
		$result = ScoutingScoutDataService::bookDevelopmentCourse($this->_db, $clubId, $clubScoutId, $course);
		if ($result) {
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage("scouting_scout_course_success", $result['label']), ""));
		} else {
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_WARNING, getMessage("scouting_scout_course_error"), ""));
		}
		return NULL;
	}
}

?>
