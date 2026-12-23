<?php

require_once(__DIR__ . '/../services/ScoutingWatchlistDataService.class.php');

class AddScoutingWatchlistController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		if (!getConfig("transfermarket_enabled")) {
			return NULL;
		}

		$clubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		if ($clubId < 1) {
			throw new Exception(getMessage("feature_requires_team"));
		}

		$playerId = (int) $parameters['id'];
		$player = PlayersDataService::getPlayerById($this->_websoccer, $this->_db, $playerId);
        PlayerProfilePolicyService::assertAction($this->_websoccer,$this->_db,$player,'watch');
		if (!isset($player['player_id'])) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}

		ScoutingWatchlistDataService::addPlayer($this->_db, $clubId, $playerId);
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage("scouting_watchlist_add_success"), ""));

		return "scouting-watchlist";
	}
}

?>
