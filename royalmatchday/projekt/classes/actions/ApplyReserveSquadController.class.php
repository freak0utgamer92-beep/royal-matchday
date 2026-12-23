<?php
if (!class_exists('ReserveSquadApplicationService')) require_once __DIR__ . '/../services/ReserveSquadApplicationService.class.php';
class ApplyReserveSquadController implements IActionController {
	private $_websoccer; private $_db;
	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) { $this->_websoccer = $websoccer; $this->_db = $db; }
	public function executeAction($parameters) {
		$user = $this->_websoccer->getUser();
		$clubId = $user ? (int) $user->getClubId($this->_websoccer, $this->_db) : 0;
		if ($clubId < 1) throw new RuntimeException('Bitte wähle zuerst einen Verein.');
		$links = ReserveTeamsDataService::getLinkedClubsByClubId($this->_db, $clubId);
		$reserveId = (int) ($links['reserve_club_id'] ?? 0);
		if ($reserveId > 0) {
			$players = PlayersDataService::getPlayersOfTeamById($this->_websoccer, $this->_db, $reserveId);
			if (count($players) > 0) return 'reserve-squad';
		}
		ReserveSquadApplicationService::create($this->_db, $clubId, (int) $user->id);
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, 'Reservekader angemeldet', 'Die Anmeldung liegt nun im AdminCenter zur Freigabe vor.'));
		return 'reserve-squad';
	}
}
