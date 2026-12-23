<?php

class ResolveScoutingReportController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		if (!getConfig("youth_enabled") || !getConfig("youth_scouting_enabled")) {
			return NULL;
		}

		$user = $this->_websoccer->getUser();
		$clubId = (int) $user->getClubId($this->_websoccer, $this->_db);
		if ($clubId < 1) {
			throw new Exception(getMessage("error_action_required_team"));
		}

		$missionId = (int) ($parameters['missionid'] ?? 0);
		$decision = strtolower(trim((string) ($parameters['decision'] ?? 'reject')));
		$candidateId = (int) ($parameters['candidateid'] ?? 0);
		if (!in_array($decision, array('sign','sign_academy','sign_youth','reject_candidate', 'reject', 'continue'), true)) {
			$decision = 'reject';
		}

		if ($decision === 'continue') {
			$readyMission = YouthScoutingMissionService::getReadyReport($this->_db, $clubId);
			if (!$readyMission || (int) $readyMission['id'] !== $missionId) {
				throw new Exception(getMessage("youthteam_scouting_report_err_notfound"));
			}
			$scout = YouthPlayersDataService::getScoutById($this->_websoccer, $this->_db, $this->_i18n, (int) $readyMission['scout_id']);
			$team = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, $clubId);
			$duration = YouthScoutingMissionService::normalizeDuration($readyMission['duration_key'] ?? 'medium');
			$profiles = YouthScoutingMissionService::durationProfiles();
			$fee = (int) $scout["fee"] * max(0,(int)($profiles[$duration]['days']??0));
			if ($team["team_budget"] < $fee) {
				throw new Exception(getMessage("youthteam_scouting_err_notenoughbudget"));
			}

			YouthScoutingMissionService::resolveReportDecision(
				$this->_websoccer,
				$this->_db,
				$clubId,
				$missionId,
				'continue',
				0
			);
			BankAccountDataService::debitAmount($this->_websoccer, $this->_db, $clubId, $fee, "youthteam_scouting_fee_subject", $scout["name"]);
			$newMission = YouthScoutingMissionService::createMission($this->_websoccer, $this->_db, $clubId, $scout, (string) $readyMission['country'], $duration, (string)($readyMission['position_group']??'random'), (string)($readyMission['search_focus']??'talent'));
			$now = getNowAsTimestamp();
			$this->_db->queryUpdate(array("scouting_last_execution" => $now), "verein", "id = %d", $clubId);
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
				getMessage("youthteam_scouting_mission_started"),
				getMessage("youthteam_scouting_mission_started_details", getFormattedDatetime((int) $newMission["due_at"]))));
		} else {
			$result = YouthScoutingMissionService::resolveReportDecision(
				$this->_websoccer,
				$this->_db,
				$clubId,
				$missionId,
				$decision,
				$candidateId
			);
			if (in_array($decision,array('sign','sign_academy','sign_youth'),true)) {
			$successMessage = ($decision === 'sign_academy')
				? 'Talent wurde verpflichtet und der Jugendakademie hinzugefügt.'
				: getMessage("youthteam_scouting_report_sign_success");
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
				$successMessage, ""));
			$signed = isset($result['signed_candidate']) && is_array($result['signed_candidate']) ? $result['signed_candidate'] : null;
			if ($signed && (string) ($signed['archetype'] ?? '') === 'wundertalent') {
				$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_INFO,
					getMessage("youthteam_scouting_mega_fund"), ""));
			}
			} else {
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_INFO,
				getMessage("youthteam_scouting_report_reject_success"), ""));
			}
		}

		return "youth-scouting";
	}
}

?>
