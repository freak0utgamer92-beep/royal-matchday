<?php

class HomeShoutboxModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;
	private $_channel = 'chat';

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		HomeShoutboxService::ensureSchema($this->_db);
		$this->_channel = HomeShoutboxService::normalizeChannel($this->_websoccer->getRequestParameter('hs_channel'));
		return TRUE;
	}

	public function getTemplateParameters() {
		$messages = array();
		if ((int)$this->_websoccer->getUser()->id > 0) {
			try { $state=(new CommunityChatService($this->_db,$this->_websoccer))->state(array('channel'=>$this->_channel)); $messages=$state['messages']; }
			catch (InvalidArgumentException $e) { /* No public fallback for a restricted channel. */ }
			catch (Throwable $e) { error_log('Community chat widget unavailable: '.$e->getMessage()); }
		}
		$onlineCount = UsersDataService::countOnlineClubs($this->_websoccer, $this->_db);
		$onlineClubs = UsersDataService::getOnlineClubs($this->_websoccer, $this->_db, 80);
		return array(
			'hs_channel' => $this->_channel,
			'hs_messages' => $messages,
			'hs_online_count' => $onlineCount,
			'hs_online_clubs' => $onlineClubs,
		);
	}
}

?>
