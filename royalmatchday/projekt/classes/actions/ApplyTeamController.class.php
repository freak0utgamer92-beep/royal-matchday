<?php

/**
 * Speichert eine Bewerbung für einen freien Verein.
 */
class ApplyTeamController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		if (!class_exists('ClubTakeoverApplicationService')) {
			$svc = __DIR__ . '/../services/ClubTakeoverApplicationService.class.php';
			if (is_file($svc)) {
				require_once $svc;
			}
		}
		if (!class_exists('ClubTakeoverApplicationService')) {
			throw new Exception('Bewerbungssystem ist nicht verfügbar.');
		}
		$user = $this->_websoccer->getUser();
		if (!$user || !(int) $user->id) {
			throw new Exception('Bitte melde dich an, um eine Bewerbung einzureichen.');
		}
		$teamId = (int) ($parameters['teamId'] ?? 0);
		$motivation = trim((string) ($parameters['motivation'] ?? ''));
		$activity = trim((string) ($parameters['activity'] ?? ''));
		if (strlen($motivation) < 20) {
			throw new Exception('Bitte schreibe eine kurze Begründung mit mindestens 20 Zeichen.');
		}
		ClubTakeoverApplicationService::createApplication($this->_db, $teamId, (int) $user->id, $motivation, $activity);
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, 'Bewerbung eingereicht', 'Deine Bewerbung wurde gespeichert und wird vom Admin geprüft.'));
        $public = new PublicWebsiteService($this->_db,$this->_websoccer);
        if ($public->tableExists('public_site_claims')) $public->execute('DELETE FROM public_site_claims WHERE user_id=? AND club_id=?',[(int) $user->id,$teamId]);
		return 'freeclubs';
	}
}

?>
