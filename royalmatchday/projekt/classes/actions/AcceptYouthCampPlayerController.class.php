<?php
class AcceptYouthCampPlayerController implements IActionController {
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
		$teamId = $user->getClubId($this->_websoccer, $this->_db);
		if ($teamId < 1) {
			throw new Exception(getMessage("feature_requires_team"));
		}
		YouthCampDataService::ensureSchema($this->_db);
		YouthPlayersDataService::ensureSchema($this->_db);

		$offerId = (int) ($parameters['offerid'] ?? 0);
		$offer = YouthCampDataService::getOfferById($this->_db, $offerId);
		if (!$offer || (int) $offer['team_id'] !== (int) $teamId) {
			throw new Exception(getMessage("youthcamp_err_not_owner"));
		}
		if (($offer['status'] ?? '') !== 'open') {
			throw new Exception(getMessage("youthcamp_err_offer_invalid"));
		}
		if ((int) ($offer['expires_ts'] ?? 0) <= getNowAsTimestamp()) {
			$this->_db->queryDelete('youthcamp_offer', 'id = %d', $offerId);
			throw new Exception(getMessage("youthcamp_err_offer_expired"));
		}

		$profile = array(
			'firstname' => (string) ($offer['firstname'] ?? ''),
			'lastname' => (string) ($offer['lastname'] ?? ''),
			'age' => (int) ($offer['age'] ?? 16),
			'position' => (string) ($offer['position'] ?? 'Mittelfeld'),
			'nation' => (string) ($offer['nation'] ?? ''),
			'groesse' => (int) ($offer['groesse'] ?? 180),
			'starker_fuss' => (string) ($offer['starker_fuss'] ?? 'rechts'),
			'strength' => (float) ($offer['strength'] ?? 10),
			'talent' => max(1, (int) ($offer['talent'] ?? 1)),
			'potenzial' => max((float) ($offer['strength'] ?? 10), (float) ($offer['potential'] ?? 60)),
		);
		$playerId = YouthPlayersDataService::createGeneratedYouthPlayer($this->_websoccer, $this->_db, $teamId, $profile);
		if ($playerId > 0 && class_exists('LanguagesDataService')) {
			try {
				$p = YouthPlayersDataService::getYouthPlayerById($this->_websoccer, $this->_db, $this->_i18n, $playerId);
				LanguagesDataService::ensureYouthPlayerLanguagesInitialized($this->_websoccer, $this->_db, $p);
			} catch (Exception $e) {
				// keep flow stable
			}
		}

		$this->_db->queryDelete('youthcamp_offer', 'id = %d', $offerId);
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage("youthcamp_accept_success"), ""));
		return (($parameters['returnpage'] ?? '') === 'youth-academy') ? 'youth-academy' : 'youth-camp';
	}
}

?>
