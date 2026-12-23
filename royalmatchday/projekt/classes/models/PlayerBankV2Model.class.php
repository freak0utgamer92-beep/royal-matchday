<?php
require_once(__DIR__ . '/../services/PlayerBankSaleService.class.php');

/** Versioniertes Bankmodell, damit ein persistenter PHP-OPcache alte Verkaufslogik nicht festhält. */
class PlayerBankV2Model implements IModel {
	private $_db;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db) > 0;
	}

	public function getTemplateParameters() {
		$clubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		$financeId = class_exists('ReserveTeamsDataService')
			? ReserveTeamsDataService::getFinanceClubIdForUser($this->_db, $clubId)
			: $clubId;
		$ready = PlayerBankSaleService::schemaAvailable($this->_db);
		$players = $ready
			? PlayerBankSaleService::getEligiblePlayers($this->_websoccer, $this->_db, $clubId)
			: array();
		$groups = array('professionals' => array(), 'reserve' => array(), 'youth' => array());
		foreach ($players as $player) {
			$groups[!empty($player['is_reserve']) ? 'reserve' : 'professionals'][] = $player;
		}

		return array(
			'bank_schema_ready' => $ready,
			'bank_players' => $players,
			'bank_player_groups' => $groups,
			'bank_history' => $ready ? PlayerBankSaleService::getHistory($this->_db, $financeId) : array(),
			'bank_rebuy_days' => PlayerBankSaleService::REBUY_DAYS,
			'bank_backend_version' => '2.1'
		);
	}
}
