<?php
/******************************************************
 * Liveticker: Wetter zum Anpfiff.
 ******************************************************/

class WeatherMatchSimulatorObserver implements ISimulatorObserver {

	private $_websoccer;
	private $_db;

	public function __construct(WebSoccer $websoccer, DbConnection $db) {
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function onSubstitution(SimulationMatch $match, SimulationSubstitution $substitution) {
	}

	public function onMatchCompleted(SimulationMatch $match) {
	}

	public function onBeforeMatchStarts(SimulationMatch $match) {
		if (class_exists('MatchWeatherService')) {
			MatchWeatherService::announceKickoffWeather($this->_db, $match);
		}
	}
}
