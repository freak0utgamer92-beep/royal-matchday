<?php

class YouthDirectTransferRejectController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		if (!getConfig('youth_enabled') || !getConfig('transferoffers_enabled')) {
			return null;
		}
		$clubId = $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		YouthTransfersDataService::ensureSchema($this->_db);
		$offerId = (int) $parameters['id'];
		$result = $this->_db->querySelect('*', 'youth_transfer_offer', 'id = %d AND rejected_date = 0', $offerId);
		$offer = $result->fetch_array();
		$result->free();
		if (!$offer || (int) $offer['receiver_club_id'] !== (int) $clubId) {
			throw new Exception(getMessage('transferoffers_offer_cancellation_notfound'));
		}

		$allowAlt = isset($parameters['allow_alternative']) && (string) $parameters['allow_alternative'] === '1';
		$this->_db->queryUpdate(array(
			'rejected_date' => (string) getNowAsTimestamp(),
			'rejected_message' => isset($parameters['comment']) ? (string) $parameters['comment'] : '',
			'rejected_allow_alternative' => $allowAlt ? '1' : '0',
		), 'youth_transfer_offer', 'id = %d', $offerId);

		$youth = YouthPlayersDataService::getYouthPlayerById($this->_websoccer, $this->_db, $this->_i18n, (int) $offer['youthplayer_id']);
		$playerName = $youth['firstname'] . ' ' . $youth['lastname'];

		if (class_exists('NotificationsDataService')) {
			$receiverTeam = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, (int) $offer['receiver_club_id']);
			$receiverClubLabel = (is_array($receiverTeam) && isset($receiverTeam['team_name']) && strlen((string) $receiverTeam['team_name']))
				? (string) $receiverTeam['team_name'] : (string) $this->_websoccer->getUser()->username;
			NotificationsDataService::createNotification($this->_websoccer, $this->_db, (int) $offer['sender_user_id'], 'transferoffer_notification_rejected',
				array('playername' => $playerName, 'receiverclub' => $receiverClubLabel), 'transferoffer', 'youth-transferoffers', 'tab=sent');
		}

		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
			getMessage('transferoffers_offer_reject_success'), ''));

		return null;
	}
}
