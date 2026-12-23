<?php
/******************************************************

  This file is part of OpenWebSoccer-Sim.

  OpenWebSoccer-Sim is free software: you can redistribute it
  and/or modify it under the terms of the
  GNU Lesser General Public License
  as published by the Free Software Foundation, either version 3 of
  the License, or any later version.

  OpenWebSoccer-Sim is distributed in the hope that it will be
  useful, but WITHOUT ANY WARRANTY; without even the implied
  warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
  See the GNU Lesser General Public License for more details.

  You should have received a copy of the GNU Lesser General Public
  License along with OpenWebSoccer-Sim.
  If not, see <http://www.gnu.org/licenses/>.

******************************************************/

/**
 * Cancels user's own direct transfer.
 *
 * @author Ingo Hofmann
 */
class DirectTransferRejectController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		TransferNegotiationService::assertRoomPost();

		// check if feature is enabled
		if (!getConfig("transferoffers_enabled")) {
			return;
		}

		$clubId = $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);


		// get offer information
		$result = $this->_db->querySelect("*","transfer_offer",
				"id = %d AND (receiver_club_id = %d OR (sender_club_id = %d AND COALESCE(player_status,'pending') <> 'accepted' AND COALESCE(current_phase,'club_offer') <> 'completion'))",
				array($parameters["id"], $clubId, $clubId));
		$offer = $result->fetch_array();
		$result->free();

		if (!$offer) {
			throw new Exception(getMessage("transferoffers_offer_cancellation_notfound"));
		}
		$isBuyerRejectingCounter = (int)($offer['sender_club_id'] ?? 0) === (int)$clubId;

		$allowAlternative = !empty($parameters["request_alternative"]);
		if (!$isBuyerRejectingCounter && $allowAlternative && class_exists('TransferNegotiationService')) {
			TransferNegotiationService::requestImprovedClubOffer(
				$this->_websoccer,
				$this->_db,
				(int) $offer['id'],
				(int) $this->_websoccer->getUser()->id,
				'manager',
				'club_needs_improvement',
				trim((string) $parameters['comment']) !== '' ? (string) $parameters['comment'] : 'Wir können das Angebot in dieser Form noch nicht annehmen.'
			);
		} else {
			$comment = trim((string) $parameters['comment']);
			TransferNegotiationService::closeClubOffer($this->_db, (int) $offer['id'], (int) $clubId,
				(int) $this->_websoccer->getUser()->id, $comment !== '' ? $comment : 'Das Angebot wurde beendet.',
				$_POST['club_revision'] ?? null, $_POST['player_revision'] ?? null);
		}

		$senderClubId = (int) ($offer['sender_club_id'] ?? 0);
		if ($senderClubId > 0) {
			$senderCheck = $this->_db->querySelect('user_id', 'verein', 'id = %d', $senderClubId, 1);
			$senderTeam = $senderCheck ? $senderCheck->fetch_array() : null;
			if ($senderCheck) {
				$senderCheck->free();
			}
			if ($senderTeam && (int) ($senderTeam['user_id'] ?? 0) < 1) {
				if (!class_exists('AiTransferSchemaService')) {
					$schemaPath = dirname(__FILE__) . '/../services/AiTransferSchemaService.class.php';
					if (is_file($schemaPath)) {
						require_once $schemaPath;
					}
				}
				if (class_exists('AiTransferSchemaService')) {
					AiTransferSchemaService::ensureSchema($this->_db);
				}
				@$this->_db->queryInsert(array(
					'club_id' => (string) $senderClubId,
					'player_id' => (string) (int) ($offer['player_id'] ?? 0),
					'action' => 'direct_user_reject',
					'detail' => 'userclub=' . (int) $clubId . ';offer=' . (int) $offer['id'],
					'amount' => (string) (int) ($offer['offer_amount'] ?? 0),
					'created_at' => (string) getNowAsTimestamp(),
				), 'ai_transfer_activity');
			}
		}

		// get player name for notification
		$player = PlayersDataService::getPlayerById($this->_websoccer, $this->_db, $offer["player_id"]);
		if ($player["player_pseudonym"]) {
			$playerName = $player["player_pseudonym"];
		} else {
			$playerName = $player["player_firstname"] . " " . $player["player_lastname"];
		}

		$receiverTeam = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, $offer['receiver_club_id']);
		$receiverClubLabel = (is_array($receiverTeam) && isset($receiverTeam['team_name']) && strlen((string) $receiverTeam['team_name']))
			? (string) $receiverTeam['team_name'] : (string) $this->_websoccer->getUser()->username;

		// create notification (ablehnender Verein)
		$notifyUserId = $isBuyerRejectingCounter ? (int)($offer['receiver_user_id'] ?? 0) : (int)$offer["sender_user_id"];
		if ($notifyUserId > 0) NotificationsDataService::createNotification($this->_websoccer, $this->_db, $notifyUserId, "transferoffer_notification_rejected",
			array("playername" => $playerName, "receiverclub" => $receiverClubLabel,'offerid'=>(int) $offer['id']), "transferoffer", "transferoffers", "tab=sent&offer_id=" . (int) $offer['id']);

		// show success message
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
				getMessage("transferoffers_offer_reject_success"),""));

		if (class_exists('ManagerActivityService')) {
			ManagerActivityService::record($this->_websoccer, $this->_db, (int) $this->_websoccer->getUser()->id, 'transfer_decline', array(
				'offer_id' => (int) $offer['id'],
			));
		}

		if (class_exists('SocialFeedDataService')) {
			try {
				SocialFeedDataService::publishTransferOfferEnded($this->_websoccer, $this->_db, (int) $offer['id'], 'club');
			} catch (Exception $e) {
				// optional
			}
		}

		return null;
	}

}

?>
