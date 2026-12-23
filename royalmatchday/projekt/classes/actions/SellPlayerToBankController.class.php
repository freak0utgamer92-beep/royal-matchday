<?php
require_once(__DIR__ . '/../services/PlayerBankSaleV2Service.class.php');

class SellPlayerToBankController implements IActionController {
	private $_websoccer; private $_db;
	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) { $this->_websoccer=$websoccer; $this->_db=$db; }
	public function executeAction($parameters) {
		if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') throw new Exception('Bankverkäufe sind ausschließlich per POST möglich.');
		$submittedToken=(string)($_POST['bank_csrf_token'] ?? '');
		$sessionToken=(string)($_SESSION['player_bank_csrf'] ?? '');
		if ($sessionToken==='' || $submittedToken==='' || !hash_equals($sessionToken,$submittedToken)) throw new Exception('Die Sicherheitsbestätigung ist abgelaufen. Bitte lade die Transferbank neu.');
		unset($_SESSION['player_bank_csrf']);
		$clubId=(int)$this->_websoccer->getUser()->getClubId($this->_websoccer,$this->_db);
		if ($clubId<1) throw new Exception('Du verwaltest aktuell keinen Verein.');
		$result=PlayerBankSaleV2Service::sell($this->_websoccer,$this->_db,$clubId,(int)$parameters['id']);
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,'Bankverkauf abgeschlossen',$result['name'].' wurde vertragslos. Die Auszahlung wurde sofort verbucht.'));
		return 'player-bank';
	}
}

