<?php

class SubmitSportCourtComplaintController implements IActionController {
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
		$subject = trim((string) ($parameters['subject'] ?? ''));
		$description = trim((string) ($parameters['description'] ?? ''));
		$incidentDate = trim((string) ($parameters['incident_date'] ?? ''));
		$incidentTs = strtotime($incidentDate . ' 12:00:00');
		$accusedTeamId = (int) ($parameters['accused_team_id'] ?? 0);
		$evidence = '';
		if ($accusedTeamId < 1 || $accusedTeamId === $teamId) {
			throw new Exception(getMessage('sportcourt_err_accused_required'));
		}
		$weeklyCount = SportCourtDataService::countComplaintsByUserInLastDays($this->_db, $userId, 7);
		if ($weeklyCount >= 5) {
			throw new Exception(getMessage('sportcourt_err_weekly_limit'));
		}
		SportCourtDataService::validateComplaintInput($subject, $description, (int) $incidentTs);

		$accused = $this->_db->querySelect('COALESCE(user_id_actual,user_id) AS uid, liga_id, name', 'verein', 'id = %d', $accusedTeamId, 1);
		$ar = $accused->fetch_array();
		$accused->free();
		if (!$ar) {
			throw new Exception(getMessage('sportcourt_err_accused_required'));
		}
		$leagueId = (int) ($ar['liga_id'] ?? 0);
		$federationId = 0;
		if (class_exists('FederationDataService')) {
			FederationDataService::bootstrap($this->_db);
			$assoc = FederationDataService::getResponsibleAssociation($this->_db, array('league_id' => $leagueId, 'scope' => 'national'));
			$federationId = (int) ($assoc['primary']['id'] ?? 0);
		}
		$federationName = 'Verband';
		if ($federationId > 0) {
			$fr = $this->_db->querySelect('name', 'federation', 'id = %d', $federationId, 1);
			$frow = $fr->fetch_array();
			$fr->free();
			if ($frow) $federationName = (string) ($frow['name'] ?? $federationName);
		}
		$evidence = $this->handleEvidenceUpload();
		$caseId = SportCourtDataService::createComplaint($this->_websoccer, $this->_db, array(
			'season_cycle_id' => SportCourtDataService::getCurrentSeasonCycleId($this->_db),
			'federation_id' => $federationId,
			'league_id' => $leagueId,
			'complainant_user_id' => $userId,
			'complainant_team_id' => $teamId,
			'accused_user_id' => (int) ($ar['uid'] ?? 0),
			'accused_team_id' => $accusedTeamId,
			'subject' => $subject,
			'description' => $description,
			'evidence' => $evidence,
			'incident_ts' => (int) $incidentTs
		));

		$accusedUserId = (int) ($ar['uid'] ?? 0);
		if ($accusedUserId > 0) {
			$msg = array(
				'empfaenger_id' => (string) $accusedUserId,
				'absender_id' => '',
				'datum' => (string) getNowAsTimestamp(),
				'betreff' => $federationName . ': ' . getMessage('sportcourt_inbox_subject'),
				'nachricht' => $federationName . "\n" . getMessage('sportcourt_inbox_body', array($subject, (string) $caseId)),
				'typ' => 'eingang'
			);
			MessagesDataService::mergeBriefeVereinId($this->_db, $msg, $accusedTeamId);
			$this->_db->queryInsert($msg, 'briefe');
		}
		if (class_exists('FederationDataService') && $federationId > 0) {
			FederationDataService::addSocialEvent(
				$this->_db,
				$federationId,
				'sportcourt_complaint',
				'Sportgericht: Beschwerde eingegangen',
				'Fall #' . $caseId . ': Neue Beschwerde gegen ' . (string) ($ar['name'] ?? 'Verein') . '.'
			);
			FederationDataService::emitAssociationMessage(
				$this->_db,
				array('league_id' => $leagueId, 'club_id' => $accusedTeamId, 'scope' => 'national'),
				'investigation',
				'de',
				array('ma1' => (string) ($ar['name'] ?? ''), 'liga' => ''),
				'social'
			);
		}

		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage('sportcourt_submit_success', array((string) $caseId)), ''));
		return null;
	}

	private function handleEvidenceUpload() {
		if (!isset($_FILES['evidence_file']) || !isset($_FILES['evidence_file']['tmp_name']) || !strlen((string) $_FILES['evidence_file']['tmp_name'])) {
			return '';
		}
		$tmp = (string) $_FILES['evidence_file']['tmp_name'];
		$name = (string) ($_FILES['evidence_file']['name'] ?? '');
		$ext = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
		$allowed = array('jpg', 'jpeg', 'png', 'webp', 'pdf');
		if (!in_array($ext, $allowed, true)) {
			throw new Exception(getMessage('sportcourt_err_evidence_type'));
		}
		$targetDir = __DIR__ . '/../../uploads/sportcourt_evidence';
		if (!is_dir($targetDir)) {
			@mkdir($targetDir, 0777, true);
		}
		if (!is_writable($targetDir)) {
			throw new Exception(getMessage('sportcourt_err_evidence_upload'));
		}
		$fileName = 'evidence_' . time() . '_' . mt_rand(1000, 9999) . '.' . $ext;
		$targetPath = $targetDir . '/' . $fileName;
		if (!@move_uploaded_file($tmp, $targetPath)) {
			throw new Exception(getMessage('sportcourt_err_evidence_upload'));
		}
		return 'uploads/sportcourt_evidence/' . $fileName;
	}
}

?>
