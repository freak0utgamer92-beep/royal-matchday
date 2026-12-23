<?php
/******************************************************
 * Nach abgeschlossenem Spiel: Schiri-Note speichern, Saisonwerte aktualisieren.
 ******************************************************/

class RefereeMatchSimulatorObserver implements ISimulatorObserver {

	private $_websoccer;
	private $_db;

	public function __construct(WebSoccer $websoccer, DbConnection $db) {
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function onSubstitution(SimulationMatch $match, SimulationSubstitution $substitution) {
	}

	public function onBeforeMatchStarts(SimulationMatch $match) {
	}

	public function onMatchCompleted(SimulationMatch $match) {
		if (class_exists('RefereeDataService')) {
			RefereeDataService::onMatchCompleted($this->_db, $match);
		}
	}
}
