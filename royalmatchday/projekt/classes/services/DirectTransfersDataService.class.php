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
 * Data service for processing direct transfers. Direct transfers are player transfers which are agreed outside of the
 * official transfer market.
 */
class DirectTransfersDataService {

	const EXCHANGE_MAX_PAIRS = 5;

	private static $_offerContractColumnsEnsured = false;

	/**
	 * Darf der Spielerverein eingehende Direktangebote erhalten?
	 * User-Vereine (user_id > 0) und Computer-Vereine (user_id = 0) — unabhängig vom KI-Transfer-Modul.
	 */
	public static function sellerClubAcceptsIncomingOffers(DbConnection $db, $clubId) {
		$clubId = (int) $clubId;
		if ($clubId < 1) {
			return false;
		}
		if (class_exists('LeagueVisibilityService')) {
			LeagueVisibilityService::ensureSchema($db);
		}
		$r = $db->querySelect(
			'V.user_id, V.status, V.nationalteam, V.is_reserve, V.liga_id AS league_id, L.visibility_mode AS league_visibility_mode',
			'verein AS V LEFT JOIN liga AS L ON L.id = V.liga_id',
			'V.id = %d',
			$clubId,
			1
		);
		$row = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		if (!$row) {
			return false;
		}
		$status = $row['status'] ?? '0';
		if ((string) $status !== '1' && (int) $status !== 1) {
			return false;
		}
		if (!empty($row['nationalteam']) && (string) $row['nationalteam'] === '1') {
			return false;
		}
		if (!empty($row['is_reserve']) && (int) $row['is_reserve'] === 1) {
			return false;
		}
		if (class_exists('LeagueVisibilityService') && !LeagueVisibilityService::allowsPublicTransfers($db, (int) ($row['league_id'] ?? 0))) {
			return false;
		}
		return true;
	}

	/**
	 * Verkäufer-Verein für ein Angebot (effective_team_id mit Fallback team_id).
	 *
	 * @param array<string,mixed> $player
	 * @return int 0 wenn kein annehmbarer Verein
	 */
	public static function resolveSellerClubIdForIncomingOffer(DbConnection $db, array $player) {
		$candidates = array();
		if (isset($player['effective_team_id'])) {
			$candidates[] = (int) $player['effective_team_id'];
		}
		if (isset($player['team_id'])) {
			$candidates[] = (int) $player['team_id'];
		}
		$seen = array();
		foreach ($candidates as $clubId) {
			if ($clubId < 1 || isset($seen[$clubId])) {
				continue;
			}
			$seen[$clubId] = true;
			if (self::sellerClubAcceptsIncomingOffers($db, $clubId)) {
				return $clubId;
			}
		}
		return 0;
	}

	/**
	 * @param array<string,mixed> $row transfer_offer row or offer list row with offer_player1/2 + optional exchange_payload
	 * @return array{out:array<int,int>,in:array<int,int>}
	 */
	public static function exchangeIdsFromOfferRow(array $row) {
		$out = array();
		$in = array();
		$raw = isset($row['exchange_payload']) ? trim((string) $row['exchange_payload']) : '';
		if ($raw !== '') {
			$j = json_decode($raw, true);
			if (is_array($j)) {
				if (!empty($j['out']) && is_array($j['out'])) {
					foreach ($j['out'] as $x) {
						$x = (int) $x;
						if ($x > 0) {
							$out[] = $x;
						}
					}
				}
				if (!empty($j['in']) && is_array($j['in'])) {
					foreach ($j['in'] as $x) {
						$x = (int) $x;
						if ($x > 0) {
							$in[] = $x;
						}
					}
				}
			}
		}
		if (!count($out) && !count($in)) {
			$p1 = isset($row['offer_player1']) ? (int) $row['offer_player1'] : 0;
			$p2 = isset($row['offer_player2']) ? (int) $row['offer_player2'] : 0;
			if ($p1 > 0) {
				$out[] = $p1;
			}
			if ($p2 > 0) {
				$out[] = $p2;
			}
		}
		$out = self::_uniqueIdsCap($out);
		$in = self::_uniqueIdsCap($in);
		return array('out' => $out, 'in' => $in);
	}

	/**
	 * @param array<int,int> $ids
	 * @return array<int,int>
	 */
	private static function _uniqueIdsCap(array $ids) {
		$seen = array();
		$out = array();
		foreach ($ids as $id) {
			$id = (int) $id;
			if ($id < 1 || isset($seen[$id])) {
				continue;
			}
			$seen[$id] = true;
			$out[] = $id;
			if (count($out) >= self::EXCHANGE_MAX_PAIRS) {
				break;
			}
		}
		return $out;
	}

	/**
	 * @param array<int,int> $out
	 * @param array<int,int> $in
	 */
	public static function exchangePayloadJson(array $out, array $in) {
		$out = self::_uniqueIdsCap($out);
		$in = self::_uniqueIdsCap($in);
		return json_encode(array('out' => $out, 'in' => $in), JSON_UNESCAPED_UNICODE);
	}

	/**
	 * @param array<int,int> $playerIds
	 * @return array<int,string>
	 */
	public static function resolvePlayerDisplayNames(WebSoccer $websoccer, DbConnection $db, array $playerIds) {
		$names = array();
		foreach ($playerIds as $pid) {
			$pid = (int) $pid;
			if ($pid < 1 || !class_exists('PlayersDataService')) {
				continue;
			}
			$p = PlayersDataService::getPlayerById($websoccer, $db, $pid);
			if (!is_array($p)) {
				continue;
			}
			if (class_exists('TransfermarketDataService')) {
				$names[] = TransfermarketDataService::resolveTransferPlayerDisplayName($p);
			} else {
				$names[] = (strlen((string) ($p['player_pseudonym'] ?? '')))
					? (string) $p['player_pseudonym']
					: trim((string) ($p['player_firstname'] ?? '') . ' ' . (string) ($p['player_lastname'] ?? ''));
			}
		}
		return $names;
	}

	/**
	 * Prüft, ob ein Spieler bereits als Tauschspieler in einem offenen Angebot desselben Senders vorkommt (inkl. JSON-Payload).
	 */
	public static function isPlayerInOpenSenderExchange(DbConnection $db, $senderUserId, $playerId, $senderClubId = 0) {
		$senderUserId = (int) $senderUserId;
		$playerId = (int) $playerId;
		$senderClubId = (int) $senderClubId;
		if ($senderUserId < 1 || $playerId < 1) {
			return false;
		}
		$where = 'rejected_date = 0 AND sender_user_id = %d';
		$params = array($senderUserId);
		if ($senderClubId > 0) {
			$where .= ' AND sender_club_id = %d';
			$params[] = $senderClubId;
		}
		$res = $db->querySelect(
			'offer_player1, offer_player2, exchange_payload',
			'transfer_offer',
			$where,
			$params,
			500
		);
		while ($row = $res->fetch_array()) {
			if ((int) ($row['offer_player1'] ?? 0) === $playerId || (int) ($row['offer_player2'] ?? 0) === $playerId) {
				$res->free();
				return true;
			}
			$b = self::exchangeIdsFromOfferRow($row);
			foreach ($b['out'] as $x) {
				if ((int) $x === $playerId) {
					$res->free();
					return true;
				}
			}
			foreach ($b['in'] as $x) {
				if ((int) $x === $playerId) {
					$res->free();
					return true;
				}
			}
		}
		$res->free();
		return false;
	}

	/**
	 * Löst offene Direktangebote eines Users, die nicht mehr zum aktuell ausgewählten Verein gehören.
	 * Das verhindert alte Locks nach Vereinswechseln, ohne historische Angebote hart zu löschen.
	 */
	public static function expireOpenOffersForUserOutsideClub(DbConnection $db, $userId, $activeClubId) {
		$userId = (int) $userId;
		$activeClubId = (int) $activeClubId;
		if ($userId < 1 || $activeClubId < 1) {
			return;
		}
		$db->queryUpdate(
			array(
				'rejected_date' => (string) getNowAsTimestamp(),
				'rejected_allow_alternative' => '1',
			),
			'transfer_offer',
			'rejected_date = 0 AND sender_user_id = %d AND sender_club_id <> %d',
			array($userId, $activeClubId)
		);
	}

	/** Schließt zeitlich abgelaufene Angebote, damit sie keine neue Anfrage sperren. */
	public static function expireTimedOutOffers(DbConnection $db, $userId = 0) {
		$now = getNowAsTimestamp();
		$where = "rejected_date = 0 AND admin_approval_pending = 0 AND expires_at > 0 AND expires_at < %d";
		$params = array($now);
		if ((int)$userId > 0) { $where .= " AND sender_user_id = %d"; $params[] = (int)$userId; }
		$db->queryUpdate(array(
			'rejected_date' => (string)$now,
			'rejected_allow_alternative' => '1',
			'club_status' => 'expired',
			'rejection_code' => 'expired',
			'rejected_message' => 'Die Angebotsfrist ist abgelaufen. Ein neues Angebot ist möglich.'
		), 'transfer_offer', $where, $params);
	}

	private static function ensureOfferContractColumns(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$_offerContractColumnsEnsured) {
			return;
		}
		$columnsToAdd = array(
			"exchange_payload" => "ALTER TABLE `transfer_offer` ADD COLUMN `exchange_payload` TEXT NULL AFTER `offer_player2`",
			"contract_matches" => "ALTER TABLE `transfer_offer` ADD COLUMN `contract_matches` smallint(5) NOT NULL DEFAULT 2 AFTER `exchange_payload`",
			"contract_salary" => "ALTER TABLE `transfer_offer` ADD COLUMN `contract_salary` int(10) NOT NULL DEFAULT 0 AFTER `contract_matches`",
			"contract_goal_bonus" => "ALTER TABLE `transfer_offer` ADD COLUMN `contract_goal_bonus` int(10) NOT NULL DEFAULT 0 AFTER `contract_salary`",
			"contract_appearance_bonus" => "ALTER TABLE `transfer_offer` ADD COLUMN `contract_appearance_bonus` int(10) NOT NULL DEFAULT 0 AFTER `contract_goal_bonus`",
			"contract_assist_bonus" => "ALTER TABLE `transfer_offer` ADD COLUMN `contract_assist_bonus` int(10) NOT NULL DEFAULT 0 AFTER `contract_appearance_bonus`",
			"contract_title_bonus" => "ALTER TABLE `transfer_offer` ADD COLUMN `contract_title_bonus` int(10) NOT NULL DEFAULT 0 AFTER `contract_assist_bonus`",
			"contract_clean_sheet_bonus" => "ALTER TABLE `transfer_offer` ADD COLUMN `contract_clean_sheet_bonus` int(10) NOT NULL DEFAULT 0 AFTER `contract_title_bonus`",
			"contract_release_clause" => "ALTER TABLE `transfer_offer` ADD COLUMN `contract_release_clause` int(10) NOT NULL DEFAULT 0 AFTER `contract_clean_sheet_bonus`",
			"loan_salary_share_pct" => "ALTER TABLE `transfer_offer` ADD COLUMN `loan_salary_share_pct` tinyint(3) NOT NULL DEFAULT 0 AFTER `loan_fee`",
			"loan_min_play_pct" => "ALTER TABLE `transfer_offer` ADD COLUMN `loan_min_play_pct` tinyint(3) NOT NULL DEFAULT 0 AFTER `loan_salary_share_pct`",
			"loan_buy_option_installment_seasons" => "ALTER TABLE `transfer_offer` ADD COLUMN `loan_buy_option_installment_seasons` tinyint(3) NOT NULL DEFAULT 1 AFTER `loan_buy_option_price`",
			"loan_buy_obligation_installment_seasons" => "ALTER TABLE `transfer_offer` ADD COLUMN `loan_buy_obligation_installment_seasons` tinyint(3) NOT NULL DEFAULT 1 AFTER `loan_buy_obligation_price`",
			"installment_seasons" => "ALTER TABLE `transfer_offer` ADD COLUMN `installment_seasons` tinyint(3) NOT NULL DEFAULT 1 AFTER `loan_buy_obligation_installment_seasons`",
		);
		foreach ($columnsToAdd as $column => $alterSql) {
			$res = @$db->connection->query("SHOW COLUMNS FROM `transfer_offer` LIKE '" . $column . "'");
			$exists = ($res && $res->num_rows > 0);
			if ($res) {
				$res->free();
			}
			if (!$exists) {
				@$db->connection->query($alterSql);
			}
		}
		self::$_offerContractColumnsEnsured = true;
	}

	/**
	 * Creates a new direct transfer offer and notifications.
	 *
	 * @param WebSoccer $websoccer Application context
	 * @param DbConnection $db DB connection.
	 * @param int $playerId ID of player to transfer.
	 * @param int $senderUserId ID of user who made the offer.
	 * @param int $senderClubId ID of user's team.
	 * @param int $receiverUserId ID of player's manager.
	 * @param int $receiverClubId ID of player's team.
	 * @param int $offerAmount amount to offer.
	 * @param string $offerMessage optional message from user.
	 * @param int $offerPlayerId1 optional ID of an exchange player.
	 * @param int $offerPlayerId2 another optional ID of an exchange player.
	 */
	public static function createTransferOffer(WebSoccer $websoccer, DbConnection $db, $playerId,
			$senderUserId, $senderClubId, $receiverUserId, $receiverClubId,
			$offerAmount, $offerMessage, $offerPlayerId1 = null, $offerPlayerId2 = null, $advancedData = null) {
		self::ensureOfferContractColumns($db);
		if (class_exists('PlayerBankSaleService')) PlayerBankSaleService::assertRebuyAllowed($db, (int)$senderClubId, (int)$playerId);
		PlayerLoanTransferGuardService::assertTransferable($db, (int) $playerId);
		if ((int) $offerPlayerId1 > 0) PlayerLoanTransferGuardService::assertTransferable($db, (int) $offerPlayerId1);
		if ((int) $offerPlayerId2 > 0) PlayerLoanTransferGuardService::assertTransferable($db, (int) $offerPlayerId2);

		if (!is_array($advancedData)) {
			$advancedData = array();
		}
		if (class_exists('LeagueVisibilityService')) {
			if (LeagueVisibilityService::isHiddenPlayer($db, (int) $playerId)
				|| LeagueVisibilityService::isHiddenClub($db, (int) $senderClubId)
				|| LeagueVisibilityService::isHiddenClub($db, (int) $receiverClubId)
				|| ((int) $offerPlayerId1 > 0 && LeagueVisibilityService::isHiddenPlayer($db, (int) $offerPlayerId1))
				|| ((int) $offerPlayerId2 > 0 && LeagueVisibilityService::isHiddenPlayer($db, (int) $offerPlayerId2))
			) {
				throw new Exception('Transfers mit Hintergrundligen sind nicht möglich.');
			}
		}
		$columns = array(
				"player_id" => $playerId,
				"sender_user_id" => $senderUserId,
				"sender_club_id" => $senderClubId,
				"receiver_club_id" => $receiverClubId,
				"submitted_date" => getNowAsTimestamp(),
				"offer_amount" => $offerAmount,
				"offer_message" => $offerMessage,
				"offer_player1" => $offerPlayerId1,
				"offer_player2" => $offerPlayerId2,
				"contract_matches" => isset($advancedData["contract_matches"]) ? (int) $advancedData["contract_matches"] : (int) getConfig("transferoffers_contract_matches"),
				"contract_salary" => isset($advancedData["contract_salary"]) ? (int) $advancedData["contract_salary"] : 0,
				"contract_goal_bonus" => isset($advancedData["contract_goal_bonus"]) ? (int) $advancedData["contract_goal_bonus"] : 0,
				"contract_appearance_bonus" => isset($advancedData["contract_appearance_bonus"]) ? (int) $advancedData["contract_appearance_bonus"] : 0,
				"contract_assist_bonus" => isset($advancedData["contract_assist_bonus"]) ? (int) $advancedData["contract_assist_bonus"] : 0,
				"contract_title_bonus" => isset($advancedData["contract_title_bonus"]) ? (int) $advancedData["contract_title_bonus"] : 0,
				"contract_clean_sheet_bonus" => isset($advancedData["contract_clean_sheet_bonus"]) ? (int) $advancedData["contract_clean_sheet_bonus"] : 0,
				"contract_release_clause" => isset($advancedData["contract_release_clause"]) ? (int) $advancedData["contract_release_clause"] : 0,
				"weiterverkauf_bonus_pct" => isset($advancedData["resale_bonus_pct"]) ? (int) $advancedData["resale_bonus_pct"] : 0,
				"leistungsbonus_typ" => isset($advancedData["performance_metric"]) && class_exists('AdvancedTransferDataService')
					? AdvancedTransferDataService::normalizePerformanceMetric($advancedData["performance_metric"])
					: (isset($advancedData["performance_metric"]) ? $advancedData["performance_metric"] : ''),
				"leistungsbonus_schwelle" => isset($advancedData["performance_target"]) ? (int) $advancedData["performance_target"] : 0,
				"leistungsbonus_betrag" => isset($advancedData["performance_bonus_amount"]) ? (int) $advancedData["performance_bonus_amount"] : 0,
				"loan_enabled" => (isset($advancedData["loan_enabled"]) && (string) $advancedData["loan_enabled"] === "1") ? "1" : "0",
				"loan_seasons" => isset($advancedData["loan_seasons"]) ? (int) $advancedData["loan_seasons"] : 0,
				"loan_fee" => isset($advancedData["loan_fee"]) ? (int) $advancedData["loan_fee"] : 0,
				"loan_salary_share_pct" => isset($advancedData["loan_salary_share_pct"]) ? (int) $advancedData["loan_salary_share_pct"] : 0,
				"loan_min_play_pct" => isset($advancedData["loan_min_play_pct"]) ? (int) $advancedData["loan_min_play_pct"] : 0,
				"loan_buy_option_price" => isset($advancedData["loan_buy_option_price"]) ? (int) $advancedData["loan_buy_option_price"] : 0,
				"loan_buy_option_installment_seasons" => isset($advancedData["loan_buy_option_installment_seasons"]) ? max(1, min(5, (int) $advancedData["loan_buy_option_installment_seasons"])) : 1,
				"loan_buy_obligation" => (isset($advancedData["loan_buy_obligation"]) && (string) $advancedData["loan_buy_obligation"] === "1") ? "1" : "0",
				"loan_buy_obligation_price" => isset($advancedData["loan_buy_obligation_price"]) ? (int) $advancedData["loan_buy_obligation_price"] : 0,
				"loan_buy_obligation_installment_seasons" => isset($advancedData["loan_buy_obligation_installment_seasons"]) ? max(1, min(5, (int) $advancedData["loan_buy_obligation_installment_seasons"])) : 1,
				"installment_seasons" => isset($advancedData["installment_seasons"]) ? max(1, min(5, (int) $advancedData["installment_seasons"])) : 1,
				"club_status" => "reviewing",
				"player_status" => "pending",
				"admin_status" => "not_required",
				"current_phase" => TransferNegotiationService::PHASE_CLUB,
				// KI-Vereine werden durch einen periodischen Job verarbeitet. Dafür
				// darf das Angebot nicht schon nach einem verpassten Lauf verschwinden.
				"expires_at" => getNowAsTimestamp() + (((int) $receiverUserId > 0) ? 24 : 72) * 3600,
				"club_terms_json" => "{}",
				"player_contract_terms_json" => "{}"
				);

		$exOut = (isset($advancedData['exchange_out_ids']) && is_array($advancedData['exchange_out_ids'])) ? $advancedData['exchange_out_ids'] : array();
		$exIn = (isset($advancedData['exchange_in_ids']) && is_array($advancedData['exchange_in_ids'])) ? $advancedData['exchange_in_ids'] : array();
		$exOut = self::_uniqueIdsCap(array_map('intval', $exOut));
		$exIn = self::_uniqueIdsCap(array_map('intval', $exIn));
		if (count($exOut) || count($exIn)) {
			$columns['exchange_payload'] = self::exchangePayloadJson($exOut, $exIn);
			if (isset($exOut[0])) {
				$columns['offer_player1'] = (int) $exOut[0];
			}
			if (isset($exOut[1])) {
				$columns['offer_player2'] = (int) $exOut[1];
			}
		}

		if (class_exists('AdvancedTransferDataService')
				&& (int) $receiverClubId > 0
				&& $columns['loan_enabled'] === '1'
				&& !AdvancedTransferDataService::bidShouldExecuteAsLoan($columns, (int) $offerAmount, (int) $receiverClubId)) {
			$columns['loan_enabled'] = '0';
			$columns['loan_seasons'] = 0;
			$columns['loan_fee'] = 0;
			$columns['loan_salary_share_pct'] = 0;
			$columns['loan_min_play_pct'] = 0;
			$columns['loan_buy_option_price'] = 0;
			$columns['loan_buy_option_installment_seasons'] = 1;
			$columns['loan_buy_obligation'] = '0';
			$columns['loan_buy_obligation_price'] = 0;
			$columns['loan_buy_obligation_installment_seasons'] = 1;
		}

		$db->queryInsert($columns,"transfer_offer");
		$offerId = (int) $db->getLastInsertedId();
		if ($offerId > 0 && class_exists('TransferNegotiationService')) {
			TransferNegotiationService::initializeOffer($websoccer, $db, $offerId);
		}
		if (class_exists('SocialFeedDataService')) {
				try {
				$isLoanOffer = class_exists('AdvancedTransferDataService')
					&& AdvancedTransferDataService::bidShouldExecuteAsLoan($columns, (int) $offerAmount, (int) $receiverClubId);
				$eventType = ($isLoanOffer ? 'loan_offer'
					: (((int) $offerAmount < 1) ? 'free_contract_offer' : 'transfer_offer'));
				SocialFeedDataService::queueRealTransferEvent(
					$websoccer,
					$db,
					$eventType,
					$offerId,
					(int) $playerId,
					(int) $receiverClubId,
					(int) $senderClubId
				);
			} catch (Exception $e) {
				// fail open
			}
		}

		$senderTeam = TeamsDataService::getTeamSummaryById($websoccer, $db, $senderClubId);
		$senderClubLabel = (is_array($senderTeam) && isset($senderTeam['team_name']) && strlen((string) $senderTeam['team_name']))
			? (string) $senderTeam['team_name'] : '';
		if ($senderClubLabel === '') {
			$senderUser = UsersDataService::getUserById($websoccer, $db, $senderUserId);
			$senderClubLabel = isset($senderUser['nick']) ? (string) $senderUser['nick'] : '';
		}

		// Den aktuellen Vereinsmanager noch einmal direkt am Zielverein auflösen.
		// Damit erreicht die Benachrichtigung auch bei Leihen, Reserveteams oder
		// älteren Player-Resultsets zuverlässig den tatsächlich zuständigen User.
		$notificationReceiverUserId = (int) $receiverUserId;
		if ((int) $receiverClubId > 0) {
			$receiverResult = $db->querySelect('user_id', 'verein', 'id = %d', (int) $receiverClubId, 1);
			$receiverClub = $receiverResult ? $receiverResult->fetch_array() : null;
			if ($receiverResult) {
				$receiverResult->free();
			}
			if ($receiverClub && (int) ($receiverClub['user_id'] ?? 0) > 0) {
				$notificationReceiverUserId = (int) $receiverClub['user_id'];
			}
		}
		if ($notificationReceiverUserId > 0) {
			NotificationsDataService::createNotification($websoccer, $db, $notificationReceiverUserId, 'transferoffer_notification_offerreceived',
				array('senderclub' => $senderClubLabel,'offerid'=>$offerId), 'transferoffer', 'transferoffers', 'tab=incoming&offer_id=' . $offerId, $receiverClubId);
		}
		return $offerId;
	}

	/**
	 * Executes a transfer according to direct transfer offer. Deletes all offers for this player on success.
	 *
	 * @param WebSoccer $websoccer application context.
	 * @param DbConnection $db DB connection.
	 * @param unknown $offerId id of direct transfer offer.
	 */
	public static function executeTransferFromOffer(WebSoccer $websoccer, DbConnection $db, $offerId) {
		self::ensureOfferContractColumns($db);

		// offer data
		$result = $db->querySelect("*","transfer_offer", "id = %d", $offerId);
		$offer = $result->fetch_array();
		$result->free();

		if (!$offer) {
			throw new Exception('Transferabschluss nicht möglich: Angebot #' . (int) $offerId . ' wurde nicht gefunden.');
		}
		if ((int) ($offer['rejected_date'] ?? 0) > 0
				|| (string) ($offer['club_status'] ?? '') !== 'accepted'
				|| (string) ($offer['player_status'] ?? '') !== 'accepted') {
			throw new BusinessRuleException('Verein und Spieler müssen dem gültigen Angebot zugestimmt haben.');
		}
		PlayerLoanTransferGuardService::assertTransferable($db, (int) $offer['player_id']);

		// Transfersperre wegen Minus/Finanzordnung: nur KÄUFE blockieren (sender = Käufer).
		if (class_exists('FederationFinanceOrderService')) {
			$senderClubId = (int) $offer["sender_club_id"];
			if (FederationFinanceOrderService::isInsolvencyAdminActive($db, $senderClubId)) {
				throw new Exception('Transferabschluss nicht möglich: Insolvenzverwaltung beim Käufer aktiv.');
			}
		}
		if (class_exists('FederationFFPService')) {
			$senderClubId = (int) $offer["sender_club_id"];
			if (FederationFFPService::isTransferBlocked($db, $senderClubId)) {
				throw new Exception('Transferabschluss nicht möglich: Financial-Fairplay-Sperre beim Käufer aktiv.');
			}
		}
		if (class_exists('SportCourtDataService')) {
			$senderClubId = (int) $offer["sender_club_id"];
			// Only buyer-side block should prevent execution.
			if (SportCourtDataService::isTransferBlocked($db, $senderClubId)) {
				throw new Exception('Transferabschluss nicht möglich: Sportgericht-Sperre beim Käufer aktiv.');
			}
		}

		$currentTeam = TeamsDataService::getTeamSummaryById($websoccer, $db, $offer["receiver_club_id"]);
		$targetTeam = TeamsDataService::getTeamSummaryById($websoccer, $db, $offer["sender_club_id"]);
		if (!is_array($currentTeam) || !is_array($targetTeam)) {
			throw new Exception('Transferabschluss nicht möglich: Käufer- oder Verkäuferverein wurde nicht gefunden.');
		}
		if (!isset($currentTeam["team_name"]) || !isset($targetTeam["team_name"]) || !array_key_exists("user_id", $targetTeam)) {
			throw new Exception('Transferabschluss nicht möglich: Vereinsdaten unvollständig (Teamname oder Käufer-User fehlt).');
		}
		$currentTeam["user_id"] = isset($currentTeam["user_id"]) ? (int) $currentTeam["user_id"] : 0;
		$targetTeam["user_id"] = (int) $targetTeam["user_id"];
		if ($targetTeam["user_id"] < 1 && (int) ($offer["sender_user_id"] ?? 0) > 0) {
			$targetTeam["user_id"] = (int) $offer["sender_user_id"];
		}
		// Build a request-local fallback before the player is moved. Persistence
		// and economic effects happen only after the transfer transaction commits.
		// An outdated opcode/class cache therefore cannot roll back the transfer.
		if (!class_exists('TransferHypeService', true) && defined('BASE_FOLDER')) {
			$hypeServiceFile = BASE_FOLDER . '/classes/services/TransferHypeService.class.php';
			if (is_file($hypeServiceFile)) { require_once $hypeServiceFile; }
		}
		$presentationPlayer = PlayersDataService::getPlayerById($websoccer, $db, (int) $offer['player_id']);
		if (!is_array($presentationPlayer) || self::resolveSellerClubIdForIncomingOffer($db, $presentationPlayer) !== (int) $offer['receiver_club_id']) {
			throw new BusinessRuleException('Der Spieler steht beim anbietenden Verein nicht mehr zur Verfügung.');
		}
		$presentationPayload = (class_exists('TransferHypeService', false) && is_array($presentationPlayer))
			? TransferHypeService::buildPayload($offer, $presentationPlayer, $currentTeam, $targetTeam)
			: null;

		$isLoan = class_exists('AdvancedTransferDataService')
			? AdvancedTransferDataService::bidShouldExecuteAsLoan($offer, (int) ($offer['offer_amount'] ?? 0), (int) ($offer['receiver_club_id'] ?? 0))
			: (isset($offer['loan_enabled']) && (string) $offer['loan_enabled'] === '1');

		$bundle = self::exchangeIdsFromOfferRow($offer);
		$sourceByPlayer = array((int) $offer['player_id'] => (int) $presentationPlayer['team_id']);
		foreach (array('out'=>'sender_club_id', 'in'=>'receiver_club_id') as $direction => $clubField) {
			foreach ($bundle[$direction] as $exchangeId) {
				if (isset($sourceByPlayer[$exchangeId])) {
					throw new BusinessRuleException('Ein Tauschspieler kann nur einmal Bestandteil des Angebots sein.');
				}
				$exchange = PlayersDataService::getPlayerById($websoccer, $db, $exchangeId);
				if (!is_array($exchange) || self::resolveSellerClubIdForIncomingOffer($db, $exchange) !== (int) $offer[$clubField]) {
					throw new BusinessRuleException('Ein Tauschspieler steht beim beteiligten Verein nicht mehr zur Verfügung.');
				}
				PlayerLoanTransferGuardService::assertTransferable($db, $exchangeId);
				$sourceByPlayer[$exchangeId] = (int) $exchange['team_id'];
			}
		}

		$outNames = self::resolvePlayerDisplayNames($websoccer, $db, $bundle['out']);
		$inNames = self::resolvePlayerDisplayNames($websoccer, $db, $bundle['in']);
		$offer['__forum_exchange_lines'] = array();
		if (count($outNames)) {
			$offer['__forum_exchange_lines'][] = 'Tausch aus Käufermannschaft: ' . implode(', ', $outNames);
		}
		if (count($inNames)) {
			$offer['__forum_exchange_lines'][] = 'Tausch aus Verkäufermannschaft: ' . implode(', ', $inNames);
		}

		AdvancedTransferDataService::ensureTransferInstallmentLogSchema($db);
		if ($isLoan) {
			AdvancedTransferDataService::prepareSeasonLoanSchema($db);
		} elseif ((int) ($offer['installment_seasons'] ?? 1) > 1) {
			AdvancedTransferDataService::prepareInstallmentSchema($db);
		}
		$installmentPlanId = 0;
		$completionEvents = array();
		$completionEventIds = array();
		TransferCompletionService::begin($db);
		try {
		// Lock every involved player in ID order before moving or booking.
		$playerIds = implode(',', array_keys($sourceByPlayer));
		$playerLock = $db->querySelect('id, verein_id, status', 'spieler', "id IN ($playerIds) ORDER BY id FOR UPDATE");
		$lockedPlayers = array();
		while ($row = $playerLock->fetch_assoc()) {
			if ((int) $row['status'] === 1) {
				$lockedPlayers[(int) $row['id']] = (int) $row['verein_id'];
			}
		}
		$playerLock->free();
		$offerLock = $db->querySelect('*', 'transfer_offer', 'id = %d FOR UPDATE', (int) $offerId);
		$lockedOffer = $offerLock->fetch_array();
		$offerLock->free();
		$originalOffer = $offer;
		unset($originalOffer['__forum_exchange_lines']);
		if ($lockedPlayers != $sourceByPlayer || $lockedOffer !== $originalOffer) {
			throw new BusinessRuleException('Spieler oder Angebot haben sich geändert. Bitte öffne die Transferzentrale erneut.');
		}
		// Check current cash while holding both club rows in a consistent order.
		$clubs = $db->querySelect('id, finanz_budget, user_id', 'verein', 'id IN (%d,%d) ORDER BY id FOR UPDATE',
			array((int) $offer['sender_club_id'], (int) $offer['receiver_club_id']));
		$availableBudget = null;
		$activeBuyerUser = 0;
		while ($row = $clubs->fetch_assoc()) {
			if ((int) $row['id'] === (int) $offer['sender_club_id']) {
				$availableBudget = (int) $row['finanz_budget'];
				$activeBuyerUser = (int) $row['user_id'];
			}
		}
		$clubs->free();
		if ($activeBuyerUser !== (int) $offer['sender_user_id']) {
			throw new BusinessRuleException('Die Vereinsführung des Käufers hat sich geändert. Das Angebot muss neu eingereicht werden.');
		}
		$due = $isLoan ? (int) ($offer['loan_fee'] ?? 0)
			: AdvancedTransferDataService::firstInstallmentAmount($offer['offer_amount'], $offer['installment_seasons'] ?? 1);
		if ($availableBudget === null || ($due > 0 && $availableBudget < $due)) {
			throw new BusinessRuleException('Das aktuelle Transferbudget reicht für die bei Abschluss fällige Zahlung nicht aus.');
		}
		// move player (and create transfer log)
		$primaryCompletionEvent = self::_transferPlayer($websoccer, $db, $offer["player_id"], $offer["sender_club_id"], $offer["sender_user_id"],
				$currentTeam["user_id"], $offer["receiver_club_id"], $offer["offer_amount"], $offer["offer_player1"], $offer["offer_player2"], $offer, true);
		$completionEvents[] = $primaryCompletionEvent;

		if (!$isLoan) {
			$installments = isset($offer['installment_seasons']) ? max(1, min(5, (int) $offer['installment_seasons'])) : 1;
			if ($installments <= 1) {
				// credit amount
				BankAccountDataService::creditAmount($websoccer, $db, $offer["receiver_club_id"], $offer["offer_amount"], "directtransfer_subject",
					$targetTeam["team_name"], (int) $offer["player_id"], 0, true);
				// debit amount
				BankAccountDataService::debitAmount($websoccer, $db, $offer["sender_club_id"], $offer["offer_amount"], "directtransfer_subject",
					$currentTeam["team_name"], (int) $offer["player_id"], 0, true);
			} else {
				AdvancedTransferDataService::createInstallmentPlan($websoccer, $db, (int) $offer["player_id"], (int) $offer["receiver_club_id"],
					(int) $offer["sender_club_id"], (int) $offer["offer_amount"], $installments, true);
				$installmentPlanId = (int) $db->getLastInsertedId();
			}
		}

		// move exchange players (buyer -> seller)
		foreach ($bundle['out'] as $exOutId) {
			$exOutId = (int) $exOutId;
			if ($exOutId < 1) {
				continue;
			}
			$sourceResult = $db->querySelect('verein_id', 'spieler', 'id = %d', $exOutId, 1);
			$sourceRow = $sourceResult ? $sourceResult->fetch_array() : null;
			if ($sourceResult) $sourceResult->free();
			$sourceClubId = $sourceRow ? (int) $sourceRow['verein_id'] : (int) $offer['sender_club_id'];
			$completionEvents[] = self::_transferPlayer($websoccer, $db, $exOutId, $offer["receiver_club_id"], $currentTeam["user_id"],
					$targetTeam["user_id"], $sourceClubId, 0, $offer["player_id"]);
		}

		// move requested players from seller to buyer
		foreach ($bundle['in'] as $exInId) {
			$exInId = (int) $exInId;
			if ($exInId < 1) {
				continue;
			}
			$sourceResult = $db->querySelect('verein_id', 'spieler', 'id = %d', $exInId, 1);
			$sourceRow = $sourceResult ? $sourceResult->fetch_array() : null;
			if ($sourceResult) $sourceResult->free();
			$sourceClubId = $sourceRow ? (int) $sourceRow['verein_id'] : (int) $offer['receiver_club_id'];
			$completionEvents[] = self::_transferPlayer($websoccer, $db, $exInId, $offer["sender_club_id"], $targetTeam["user_id"],
					$currentTeam["user_id"], $sourceClubId, 0, $offer["player_id"]);
		}
		foreach ($completionEvents as $completionEvent) {
			if (is_array($completionEvent)) {
				$completionEventIds[] = TransferCompletionService::storeRequired($db, $completionEvent);
			}
		}

		require_once __DIR__ . '/TransferSigningDataService.class.php';
		$transferId = (int) ($primaryCompletionEvent['transfer_id'] ?? 0);
		$signing = TransferSigningDataService::snapshot($db, $offer, $currentTeam, $targetTeam, $transferId, $isLoan, $presentationPlayer);
		$signing['installment_plan_id'] = $installmentPlanId;
		TransferNegotiationService::archivePlayerOffers($db, (int) $offer['player_id'], (int) $offerId,
			$transferId, $presentationPlayer, $signing);

		// delete offer and other offers for this player
		$db->queryDelete("transfer_offer", "player_id = %d", $offer["player_id"]);
		TransferCompletionService::commit($db);
		} catch (Throwable $e) {
			TransferCompletionService::rollback($db);
			throw $e;
		}
		// The core transfer is committed at this point. Store a session fallback
		// first, then persist/apply the hype. Presentation failures are diagnosed
		// but can no longer undo a valid player transfer.
		if (is_array($presentationPayload)) {
			if (!empty($completionEvents[0]['transfer_id'])) {
				$offer['__transfer_id'] = (int) $completionEvents[0]['transfer_id'];
				$presentationPayload['transfer_id'] = (int) $completionEvents[0]['transfer_id'];
			}
			if (!isset($_SESSION['transfer_completion_presentations']) || !is_array($_SESSION['transfer_completion_presentations'])) {
				$_SESSION['transfer_completion_presentations'] = array();
			}
			$_SESSION['transfer_completion_presentations'][(int) $offerId] = $presentationPayload;
			try {
				$storedPresentation = TransferHypeService::createForCompletedTransfer($websoccer, $db, $offer, $presentationPlayer, $currentTeam, $targetTeam);
				if (is_array($storedPresentation)) {
					$_SESSION['transfer_completion_presentations'][(int) $offerId] = $storedPresentation;
				}
			} catch (Throwable $presentationError) {
				try {
					if (class_exists('ErrorHandlingService')) {
						ErrorHandlingService::capture($db, $presentationError, array('component'=>'transfer','operation'=>'completion_presentation','offer_id'=>(int)$offerId));
					}
				} catch (Throwable $ignored) {}
			}
		}
		foreach ($completionEventIds as $index => $completionEventId) {
			try {
				TransferCompletionService::dispatchAfterCommit(
					$websoccer,
					$db,
					$completionEventId,
					isset($completionEvents[$index]) ? $completionEvents[$index] : array()
				);
			} catch (Throwable $dispatchError) {
				self::_captureCompletedTransferFollowUpError($db, $dispatchError, 'completion_event_dispatch', $offerId);
			}
		}

		// get player name for notification
		$player = PlayersDataService::getPlayerById($websoccer, $db, $offer["player_id"]);
		if (is_array($player) && !empty($player["player_pseudonym"])) {
			$playerName = $player["player_pseudonym"];
		} elseif (is_array($player)) {
			$playerName = trim((string)($player["player_firstname"] ?? '') . " " . (string)($player["player_lastname"] ?? ''));
		} else {
			$playerName = 'Spieler #' . (int)$offer["player_id"];
		}

		// User-facing notifications remain part of the request flow. All
		// optional projections are handled by transfer.completed.v1.
		try {
			$completedTarget = 'offer_id=' . (int) $offerId;
			if ((int) $currentTeam["user_id"] > 0) {
				NotificationsDataService::createNotification($websoccer, $db, $currentTeam["user_id"], "transferoffer_notification_executed",
					array("playername" => $playerName,'offerid'=>(int) $offerId), 'transferoffer', 'transfer-negotiation', $completedTarget, $currentTeam["team_id"]);
			}
			NotificationsDataService::createNotification($websoccer, $db, $offer["sender_user_id"], "transferoffer_notification_executed",
				array("playername" => $playerName,'offerid'=>(int) $offerId), 'transferoffer', 'transfer-negotiation', $completedTarget, $targetTeam['team_id']);
		} catch (Throwable $notificationError) {
			self::_captureCompletedTransferFollowUpError($db, $notificationError, 'completion_notification', $offerId);
		}

		return true;
	}

	private static function _captureCompletedTransferFollowUpError(DbConnection $db, Throwable $error, $operation, $offerId) {
		try {
			if (class_exists('ErrorHandlingService')) {
				ErrorHandlingService::capture($db, $error, array(
					'component' => 'transfer',
					'operation' => (string) $operation,
					'offer_id' => (int) $offerId
				));
			}
		} catch (Throwable $ignored) {}
	}

	private static function _transferPlayer(WebSoccer $websoccer, DbConnection $db, $playerId,
			$targetClubId, $targetUserId, $currentUserId, $currentClubId, $amount,
			$exchangePlayer1 = 0, 			$exchangePlayer2 = 0, $offer = null, $deferCompletionEvent = false) {
		$isLoan = FALSE;
		if (is_array($offer) && class_exists('AdvancedTransferDataService')) {
			$isLoan = AdvancedTransferDataService::bidShouldExecuteAsLoan($offer, (int) $amount, (int) $currentClubId);
		} elseif (is_array($offer)) {
			$isLoan = (isset($offer['loan_enabled']) && (string) $offer['loan_enabled'] === '1');
		}
		$youthSolidarityAmount = 0;
		$contractMatches = (is_array($offer) && isset($offer['contract_matches']) && (int) $offer['contract_matches'] > 0)
			? (int) $offer['contract_matches'] : (int) getConfig("transferoffers_contract_matches");

		// If reserve phase1 schema is not applied yet, ensure the timestamp column exists.
		if (class_exists('ReserveTeamsDataService')) {
			try {
				ReserveTeamsDataService::ensureSchema($db);
			} catch (Exception $e) {
				// fail open
			}
		}

		$playerCols = array("verein_id" => $targetClubId,
				"vertrag_spiele" => $contractMatches,
				"last_team_change_date" => getNowAsTimestamp(),
				// The completed transfer consumes the market listing immediately.
				"transfermarkt" => 0,
				"transfer_start" => 0,
				"transfer_ende" => 0);
		$keepsParentContract = $isLoan;
		if ($keepsParentContract) {
			unset($playerCols['vertrag_spiele']);
		}
		if (is_array($offer) && !$keepsParentContract) {
			$playerCols["vertrag_gehalt"] = isset($offer["contract_salary"]) ? (int) $offer["contract_salary"] : 0;
			$playerCols["vertrag_torpraemie"] = isset($offer["contract_goal_bonus"]) ? (int) $offer["contract_goal_bonus"] : 0;
			$playerCols["vertrag_einsatzpraemie"] = isset($offer["contract_appearance_bonus"]) ? (int) $offer["contract_appearance_bonus"] : 0;
			$playerCols["vertrag_vorlagenpraemie"] = isset($offer["contract_assist_bonus"]) ? (int) $offer["contract_assist_bonus"] : 0;
			$playerCols["vertrag_titelpraemie"] = isset($offer["contract_title_bonus"]) ? (int) $offer["contract_title_bonus"] : 0;
			$playerCols["vertrag_zu_null_praemie"] = isset($offer["contract_clean_sheet_bonus"]) ? (int) $offer["contract_clean_sheet_bonus"] : 0;
			$playerCols["vertrag_ausstiegsklausel"] = isset($offer["contract_release_clause"]) ? (int) $offer["contract_release_clause"] : 0;
		}
		if ($isLoan) {
			$playerCols["lending_owner_id"] = $currentClubId;
		} else {
			// Clear lending_owner_id for direct transfers to prevent stale lending info
			$playerCols["lending_owner_id"] = 0;
		}
		$db->queryUpdate($playerCols,
				"spieler", "id = %d", $playerId);
		if (!$isLoan && class_exists('PlayerTransferLockService')) {
			PlayerTransferLockService::applyAfterPermanentTransfer($db, (int) $playerId);
		}
		if (class_exists('SquadNumberService')) {
			try { SquadNumberService::transferProfessionalPlayer($db, (int)$playerId, (int)$currentClubId, (int)$targetClubId); } catch (Throwable $e) { /* numbering must never abort a valid transfer */ }
		}

		if (class_exists('PlayerConfidenceService') && $currentClubId > 0 && $targetClubId > 0) {
			PlayerConfidenceService::onTransferBetweenClubs($db, (int) $playerId, (int) $currentClubId, (int) $targetClubId, $isLoan);
		}

		if (is_array($offer)) {
			if (!$isLoan) {
				AdvancedTransferDataService::applyResaleBonusIfAny($websoccer, $db, (int) $playerId, (int) $amount, (int) $currentClubId);
				$youthSolidarityAmount = YouthSolidarityDataService::applyFirstTransferCompensation($websoccer, $db, (int) $playerId, (int) $currentClubId, (int) $amount);
				if (class_exists('FanclubReactionsService')) {
					FanclubReactionsService::triggerStarSale($websoccer, $db, (int) $currentClubId, (int) $playerId, (int) $amount);
				}
				if (!class_exists('VeteranImpactService')) {
					$vi = dirname(__FILE__) . '/VeteranImpactService.class.php';
					if (file_exists($vi)) {
						require_once($vi);
					}
				}
				if (class_exists('VeteranImpactService')) {
					try {
						$leftName = '';
						if (class_exists('PlayersDataService')) {
							$pLeft = PlayersDataService::getPlayerById($websoccer, $db, (int) $playerId);
							if (is_array($pLeft) && class_exists('TransfermarketDataService')) {
								$leftName = TransfermarketDataService::resolveTransferPlayerDisplayName($pLeft);
							}
						}
						VeteranImpactService::onPlayerLeftClub(
							$websoccer,
							$db,
							(int) $playerId,
							(int) $currentClubId,
							(int) $amount,
							$leftName,
							(int) $targetClubId,
							0
						);
					} catch (Throwable $e) {
						// fail open
					}
				}
			}
			if (!$keepsParentContract) {
				AdvancedTransferDataService::storeClausesForNewContract($websoccer, $db, (int) $playerId, (int) $currentClubId, array(
					'release_clause' => isset($offer['contract_release_clause']) ? (int) $offer['contract_release_clause'] : 0,
					'resale_bonus_pct' => isset($offer['weiterverkauf_bonus_pct']) ? (int) $offer['weiterverkauf_bonus_pct'] : 0,
					'performance_metric' => isset($offer['leistungsbonus_typ']) ? $offer['leistungsbonus_typ'] : '',
					'performance_target' => isset($offer['leistungsbonus_schwelle']) ? (int) $offer['leistungsbonus_schwelle'] : 0,
					'performance_bonus_amount' => isset($offer['leistungsbonus_betrag']) ? (int) $offer['leistungsbonus_betrag'] : 0,
				));
			}
			if ($isLoan) {
				AdvancedTransferDataService::createLoanContract($websoccer, $db, (int) $playerId, (int) $currentClubId, (int) $targetClubId, array(
					'loan_seasons' => isset($offer['loan_seasons']) ? (int) $offer['loan_seasons'] : 1,
					'loan_fee' => isset($offer['loan_fee']) ? (int) $offer['loan_fee'] : 0,
					'loan_salary_share_pct' => isset($offer['loan_salary_share_pct']) ? (int) $offer['loan_salary_share_pct'] : 0,
					'loan_min_play_pct' => isset($offer['loan_min_play_pct']) ? (int) $offer['loan_min_play_pct'] : 0,
					'loan_buy_option_price' => isset($offer['loan_buy_option_price']) ? (int) $offer['loan_buy_option_price'] : 0,
					'loan_buy_option_installment_seasons' => isset($offer['loan_buy_option_installment_seasons']) ? (int) $offer['loan_buy_option_installment_seasons'] : 1,
					'loan_buy_obligation' => isset($offer['loan_buy_obligation']) ? $offer['loan_buy_obligation'] : '0',
					'loan_buy_obligation_price' => isset($offer['loan_buy_obligation_price']) ? (int) $offer['loan_buy_obligation_price'] : 0,
					'loan_buy_obligation_installment_seasons' => isset($offer['loan_buy_obligation_installment_seasons']) ? (int) $offer['loan_buy_obligation_installment_seasons'] : 1,
					'purchase_contract' => array_intersect_key($offer, array_flip(array(
						'contract_matches','contract_salary','contract_goal_bonus','contract_appearance_bonus','contract_assist_bonus',
						'contract_title_bonus','contract_clean_sheet_bonus','contract_release_clause',
						'weiterverkauf_bonus_pct','leistungsbonus_typ','leistungsbonus_schwelle','leistungsbonus_betrag',
					))),
				), $deferCompletionEvent);
			}
		}

		// create log
		if (class_exists('AdvancedTransferDataService')) {
			AdvancedTransferDataService::ensureTransferInstallmentLogSchema($db);
		}
		$installmentSeasons = (is_array($offer) && isset($offer['installment_seasons'])) ? max(1, min(5, (int) $offer['installment_seasons'])) : 1;
		$installmentAmountPerSeason = 0;
		$installmentResidual = 0;
		if (!$isLoan && $installmentSeasons > 1 && $amount > 0) {
			$installmentAmountPerSeason = (int) floor($amount / $installmentSeasons);
			$installmentResidual = (int) ($amount - ($installmentAmountPerSeason * $installmentSeasons));
		}
		$loanFee = 0;
		$buyOpt = 0;
		$buyOb = '0';
		$buyObPrice = 0;
		if ($isLoan && is_array($offer)) {
			$loanFee = isset($offer['loan_fee']) ? (int) $offer['loan_fee'] : 0;
			$buyOpt = isset($offer['loan_buy_option_price']) ? (int) $offer['loan_buy_option_price'] : 0;
			$buyOb = (isset($offer['loan_buy_obligation']) && (string) $offer['loan_buy_obligation'] === '1') ? '1' : '0';
			$buyObPrice = isset($offer['loan_buy_obligation_price']) ? (int) $offer['loan_buy_obligation_price'] : 0;
		}
		$sellerUserIdForDb = self::_validTransferUserIdOrDefault($db, $currentUserId);
		$buyerUserIdForDb = self::_validTransferUserIdOrDefault($db, $targetUserId);
		$transferColumns = array(
				"bid_id" => 0,
				"datum" => getNowAsTimestamp(),
				"spieler_id" => $playerId,
				"seller_user_id" => $sellerUserIdForDb,
				"seller_club_id" => $currentClubId,
				"buyer_user_id" => $buyerUserIdForDb,
				"buyer_club_id" => $targetClubId,
				"directtransfer_amount" => $amount,
				"installment_seasons" => $installmentSeasons,
				"installment_amount_per_season" => $installmentAmountPerSeason,
				"installment_residual_amount" => $installmentResidual,
				"directtransfer_player1" => $exchangePlayer1,
				"directtransfer_player2" => $exchangePlayer2,
				"directtransfer_is_loan" => $isLoan ? '1' : '0',
				"directtransfer_loan_fee" => $loanFee,
				"directtransfer_loan_buy_option_price" => $buyOpt,
				"directtransfer_loan_buy_obligation" => $buyOb,
				"directtransfer_loan_buy_obligation_price" => $buyObPrice,
				"transfer_youth_solidarity_amount" => (int) $youthSolidarityAmount,
				);
		self::_insertTransferRow($db, $transferColumns);
		$transferId = (int) $db->getLastInsertedId();
		$playerName = TransferCompletionService::playerDisplayName($websoccer, $db, (int) $playerId);
		$exchangeNames = array();
		if (is_array($offer) && !empty($offer['__forum_exchange_lines']) && is_array($offer['__forum_exchange_lines'])) {
			foreach ($offer['__forum_exchange_lines'] as $line) {
				$line = trim((string) $line);
				if ($line !== '') $exchangeNames[] = $line;
			}
		} else {
			foreach (array($exchangePlayer1, $exchangePlayer2) as $exchangeReferenceId) {
				if ((int) $exchangeReferenceId < 1 || !class_exists('PlayersDataService')) continue;
				$exchangeReference = PlayersDataService::getPlayerById($websoccer, $db, (int) $exchangeReferenceId);
				if (is_array($exchangeReference) && class_exists('TransfermarketDataService')) {
					$exchangeNames[] = TransfermarketDataService::resolveTransferPlayerDisplayName($exchangeReference);
				}
			}
		}
		$primaryTransfer = is_array($offer);
		$completionEvent = array(
			'transfer_id' => $transferId,
			'player_id' => (int) $playerId,
			'player_name' => $playerName,
			'seller_user_id' => (int) $currentUserId,
			'seller_club_id' => (int) $currentClubId,
			'buyer_user_id' => (int) $targetUserId,
			'buyer_club_id' => (int) $targetClubId,
			'amount' => (int) $amount,
			'is_loan' => $isLoan,
			'source' => $primaryTransfer ? 'direct_offer' : 'direct_exchange',
			'source_id' => $primaryTransfer ? (int) (isset($offer['id']) ? $offer['id'] : 0) : 0,
			'offer_id' => $primaryTransfer ? (int) (isset($offer['id']) ? $offer['id'] : 0) : 0,
			'publish_news' => $primaryTransfer,
			'award_users' => $primaryTransfer,
			'mark_social_accepted' => $primaryTransfer,
			'publish_social_post' => $primaryTransfer,
			// Bei einem Spielertausch erzeugt nur der Haupttransfer einen Forumsthread.
			// Die bewegten Tauschspieler sind Bestandteile derselben Transaktion.
			'publish_external_forum' => $primaryTransfer,
			'loan_fee' => (int) $loanFee,
			'loan_buy_option_price' => (int) $buyOpt,
			'loan_buy_obligation' => (string) $buyOb,
			'loan_buy_obligation_price' => (int) $buyObPrice,
			'loan_seasons' => $primaryTransfer && isset($offer['loan_seasons']) ? (int) $offer['loan_seasons'] : 0,
			'loan_salary_share_pct' => $primaryTransfer && isset($offer['loan_salary_share_pct']) ? (int) $offer['loan_salary_share_pct'] : 0,
			'loan_min_play_pct' => $primaryTransfer && isset($offer['loan_min_play_pct']) ? (int) $offer['loan_min_play_pct'] : 0,
			'contract_release_clause' => $primaryTransfer && isset($offer['contract_release_clause']) ? (int) $offer['contract_release_clause'] : 0,
			'resale_bonus_pct' => $primaryTransfer && isset($offer['weiterverkauf_bonus_pct']) ? (int) $offer['weiterverkauf_bonus_pct'] : 0,
			'performance_metric' => $primaryTransfer && isset($offer['leistungsbonus_typ']) ? (string) $offer['leistungsbonus_typ'] : '',
			'performance_target' => $primaryTransfer && isset($offer['leistungsbonus_schwelle']) ? (int) $offer['leistungsbonus_schwelle'] : 0,
			'performance_bonus_amount' => $primaryTransfer && isset($offer['leistungsbonus_betrag']) ? (int) $offer['leistungsbonus_betrag'] : 0,
			'installment_seasons' => $installmentSeasons,
			'exchange_player_names' => $exchangeNames
		);
		return $completionEvent;
	}

	private static function _validTransferUserIdOrDefault(DbConnection $db, $userId) {
		$userId = (int) $userId;
		if ($userId < 1) {
			return null;
		}
		$q = @$db->connection->query("SELECT id FROM `user` WHERE id=" . $userId . " LIMIT 1");
		$row = $q ? $q->fetch_array() : null;
		if ($q) {
			$q->free();
		}
		return $row ? $userId : null;
	}

	private static function _insertTransferRow(DbConnection $db, array $columns) {
		$parts = array();
		foreach ($columns as $name => $value) {
			$column = '`' . str_replace('`', '``', (string) $name) . '`';
			if ($value === null) {
				$sqlValue = 'NULL';
			} else {
				$strValue = (string) $value;
				$sqlValue = strlen($strValue) ? "'" . $db->connection->real_escape_string($strValue) . "'" : 'DEFAULT';
			}
			$parts[] = $column . '=' . $sqlValue;
		}
		$db->executeQuery('INSERT `transfer` SET ' . implode(', ', $parts));
	}

	/**
	 * Exchange leg of a youth direct transfer: moves a professional player between clubs (same as in executeTransferFromOffer).
	 *
	 * @param int $referencePlayerId main player id for transfer log (use 0 when the main transfer is a youth player).
	 */
	public static function moveExchangePlayerForYouthOffer(WebSoccer $websoccer, DbConnection $db, $exchangePlayerId,
			$targetClubId, $targetUserId, $currentUserId, $currentClubId, $referencePlayerId = 0) {
		TransferCompletionService::begin($db);
		try {
			$payload = self::_transferPlayer($websoccer, $db, $exchangePlayerId, $targetClubId, $targetUserId, $currentUserId, $currentClubId, 0, $referencePlayerId);
			$eventId = TransferCompletionService::storeRequired($db, $payload);
			TransferCompletionService::commit($db);
		} catch (Throwable $e) {
			TransferCompletionService::rollback($db);
			throw $e;
		}
		TransferCompletionService::dispatchAfterCommit($websoccer, $db, $eventId, $payload);
	}

	/**
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB Connection.
	 * @param int $clubId ID of club which received offers
	 * @return int number of received offers.
	 */
	public static function countReceivedOffers(WebSoccer $websoccer, DbConnection $db, $clubId) {

		$columns = "COUNT(*) AS hits";

		$fromTable = "transfer_offer";

		$whereCondition = "receiver_club_id = %d AND (rejected_date = 0 OR admin_approval_pending = '1')";

		$result = $db->querySelect($columns, $fromTable, $whereCondition, $clubId);
		$players = $result->fetch_array();
		$result->free();

		if (isset($players["hits"])) {
			return $players["hits"];
		}

		return 0;
	}

	/**
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @param int $startIndex start index (pagination)
	 * @param int $entries_per_page number of rows per page (pagination)
	 * @param int $clubId ID of club
	 * @return array received offers
	 */
	public static function getReceivedOffers(WebSoccer $websoccer, DbConnection $db, $startIndex, $entries_per_page, $clubId) {
		$whereCondition = "O.receiver_club_id = %d AND (O.rejected_date = 0 OR O.admin_approval_pending = '1')";
		$parameters = array($clubId);

		return self::_queryOffers($websoccer, $db, $startIndex, $entries_per_page, $whereCondition, $parameters);
	}

	/**
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB Connection.
	 * @param int $clubId ID of club which sent offers
	 * @param int $userId ID of user which sent offers
	 * @return int nmuber of sent offers.
	 */
	public static function countSentOffers(WebSoccer $websoccer, DbConnection $db, $clubId, $userId) {

		$columns = "COUNT(*) AS hits";

		$fromTable = "transfer_offer";

		$whereCondition = "sender_club_id = %d AND sender_user_id = %d";

		$result = $db->querySelect($columns, $fromTable, $whereCondition, array($clubId, $userId));
		$players = $result->fetch_array();
		$result->free();

		if (isset($players["hits"])) {
			return $players["hits"];
		}

		return 0;
	}

	/**
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @param int $startIndex start index (pagination)
	 * @param int $entries_per_page number of rows per page (pagination)
	 * @param int $clubId ID of club which sent offers
	 * @param int $userId ID of user which sent offers
	 * @return array sent offers
	 */
	public static function getSentOffers(WebSoccer $websoccer, DbConnection $db, $startIndex, $entries_per_page, $clubId, $userId) {
		$whereCondition = "O.sender_club_id = %d AND O.sender_user_id = %d";
		$parameters = array($clubId, $userId);

		return self::_queryOffers($websoccer, $db, $startIndex, $entries_per_page, $whereCondition, $parameters);
	}

	/**
	 * Vollständiger Posteingang für die Transferzentrale. Anders als die alten
	 * Listen enthält er auch abgelehnte und bereits in der Vertragsphase
	 * befindliche Angebote beider Richtungen.
	 */
	public static function getTransferCenterOffers(WebSoccer $websoccer, DbConnection $db, $clubId, $userId, $limit = 200) {
		$whereCondition = "(O.receiver_club_id = %d OR (O.sender_club_id = %d AND O.sender_user_id = %d))";
		return self::_queryOffers(
			$websoccer,
			$db,
			0,
			max(1, min(500, (int) $limit)),
			$whereCondition,
			array((int) $clubId, (int) $clubId, (int) $userId)
		);
	}

	private static function _queryOffers(WebSoccer $websoccer, DbConnection $db, $startIndex, $entries_per_page, $whereCondition, $parameters) {
		self::ensureOfferContractColumns($db);
		$columns = array(
				"O.id" => "offer_id",
				"O.submitted_date" => "offer_submitted_date",
				"O.club_status" => "club_status",
				"O.player_status" => "player_status",
				"O.admin_status" => "admin_status",
				"O.admin_approval_pending" => "admin_approval_pending",
				"O.current_phase" => "current_phase",
				"O.expires_at" => "expires_at",
				"O.club_accepted_at" => "club_accepted_at",
				"O.player_accepted_at" => "player_accepted_at",
				"O.completed_at" => "completed_at",
				"O.rejection_code" => "rejection_code",
				"O.player_response_text" => "player_response_text",
				"O.offer_amount" => "offer_amount",
				"O.offer_message" => "offer_message",
				"O.contract_matches" => "contract_matches",
				"O.contract_salary" => "contract_salary",
				"O.contract_goal_bonus" => "contract_goal_bonus",
				"O.contract_appearance_bonus" => "contract_appearance_bonus",
				"O.contract_assist_bonus" => "contract_assist_bonus",
				"O.contract_title_bonus" => "contract_title_bonus",
				"O.contract_clean_sheet_bonus" => "contract_clean_sheet_bonus",
				"O.contract_release_clause" => "contract_release_clause",
				"O.weiterverkauf_bonus_pct" => "resale_bonus_pct",
				"O.leistungsbonus_typ" => "performance_metric",
				"O.leistungsbonus_schwelle" => "performance_target",
				"O.leistungsbonus_betrag" => "performance_bonus_amount",
				"O.loan_enabled" => "loan_enabled",
				"O.loan_seasons" => "loan_seasons",
				"O.loan_fee" => "loan_fee",
				"O.loan_salary_share_pct" => "loan_salary_share_pct",
				"O.loan_min_play_pct" => "loan_min_play_pct",
				"O.loan_buy_option_price" => "loan_buy_option_price",
				"O.loan_buy_option_installment_seasons" => "loan_buy_option_installment_seasons",
				"O.loan_buy_obligation" => "loan_buy_obligation",
				"O.loan_buy_obligation_price" => "loan_buy_obligation_price",
				"O.loan_buy_obligation_installment_seasons" => "loan_buy_obligation_installment_seasons",
				"O.installment_seasons" => "installment_seasons",
				"O.rejected_date" => "offer_rejected_date",
				"O.rejected_message" => "offer_rejected_message",
				"O.rejected_allow_alternative" => "offer_rejected_allow_alternative",
				"O.admin_approval_pending" => "offer_admin_approval_pending",
				"O.offer_player1" => "offer_player1",
				"O.offer_player2" => "offer_player2",
				"P.id" => "player_id",
				"P.vorname" => "player_firstname",
				"P.nachname" => "player_lastname",
				"P.kunstname" => "player_pseudonym",
				"P.picture" => "player_picture",
				"P.nation" => "player_nationality",
				"P.vertrag_gehalt" => "player_salary",
				"P.marktwert" => "player_marketvalue",
				"P.w_staerke" => "player_strength",
				"P.w_technik" => "player_strength_technique",
				"P.w_kondition" => "player_strength_stamina",
				"P.w_frische" => "player_strength_freshness",
				"P.w_zufriedenheit" => "player_strength_satisfaction",
				"P.vertrag_ausstiegsklausel" => "player_contract_release_clause",
				"P.position_main" => "player_position_main",
				"SU.id" => "sender_user_id",
				"SU.nick" => "sender_user_name",
				"SC.id" => "sender_club_id",
				"SC.name" => "sender_club_name",
				"SC.bild" => "sender_club_picture",
				"RU.id" => "receiver_user_id",
				"RU.nick" => "receiver_user_name",
				"RC.id" => "receiver_club_id",
				"RC.name" => "receiver_club_name",
				"RC.bild" => "receiver_club_picture",
				"EP1.id" => "explayer1_id",
				"EP1.vorname" => "explayer1_firstname",
				"EP1.nachname" => "explayer1_lastname",
				"EP1.kunstname" => "explayer1_pseudonym",
				"EP2.id" => "explayer2_id",
				"EP2.vorname" => "explayer2_firstname",
				"EP2.nachname" => "explayer2_lastname",
				"EP2.kunstname" => "explayer2_pseudonym",
				"O.exchange_payload" => "exchange_payload"
		);
		if (getConfig('players_aging') == 'birthday') {
			$columns['TIMESTAMPDIFF(YEAR,P.geburtstag,CURDATE())'] = 'player_age';
		} else {
			$columns['P.age'] = 'player_age';
		}

		$fromTable = "transfer_offer AS O";
		$fromTable .= " INNER JOIN spieler AS P ON P.id = O.player_id";
		$fromTable .= " INNER JOIN user AS SU ON SU.id = O.sender_user_id";
		$fromTable .= " INNER JOIN verein AS SC ON SC.id = O.sender_club_id";
		$fromTable .= " INNER JOIN verein AS RC ON RC.id = O.receiver_club_id";
		// receiver can be a computer-managed club (user_id = 0 / NULL)
		$fromTable .= " LEFT JOIN user AS RU ON RU.id = RC.user_id";
		$fromTable .= " LEFT JOIN spieler AS EP1 ON EP1.id = O.offer_player1";
		$fromTable .= " LEFT JOIN spieler AS EP2 ON EP2.id = O.offer_player2";

		$whereCondition .= " ORDER BY O.submitted_date DESC";

		$limit = $startIndex .",". $entries_per_page;

		$offers = array();
		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters, $limit);
		while ($offer = $result->fetch_array()) {
			$offer['loan_enabled'] = (isset($offer['loan_enabled']) && (string) $offer['loan_enabled'] === '1') ? '1' : '0';
			if (isset($offer['loan_buy_obligation'])) {
				$offer['loan_buy_obligation'] = ((string) $offer['loan_buy_obligation'] === '1') ? '1' : '0';
			}
			$offer["player_marketvalue"] = PlayersDataService::getMarketValue($websoccer, $offer);
			self::hydrateExchangeListsForOfferView($websoccer, $db, $offer);
			$offers[] = $offer;
		}
		$result->free();

		return $offers;
	}

	/**
	 * @param array<string,mixed> $offer
	 */
	/**
	 * Adds both directions of a player swap to an offer view. The stored payload
	 * is the single source of truth, so sender and receiver see the same deal.
	 */
	public static function hydrateExchangeListsForOfferView(WebSoccer $websoccer, DbConnection $db, array &$offer) {
		$bundle = self::exchangeIdsFromOfferRow($offer);
		$buyers = array();
		foreach ($bundle['out'] as $pid) {
			$pid = (int) $pid;
			if ($pid < 1) {
				continue;
			}
			$p = PlayersDataService::getPlayerById($websoccer, $db, $pid);
			if (!is_array($p)) {
				continue;
			}
			$buyers[] = array(
				'id' => $pid,
				'firstname' => (string) ($p['player_firstname'] ?? ''),
				'lastname' => (string) ($p['player_lastname'] ?? ''),
				'pseudonym' => (string) ($p['player_pseudonym'] ?? ''),
			);
		}
		$sellers = array();
		foreach ($bundle['in'] as $pid) {
			$pid = (int) $pid;
			if ($pid < 1) {
				continue;
			}
			$p = PlayersDataService::getPlayerById($websoccer, $db, $pid);
			if (!is_array($p)) {
				continue;
			}
			$sellers[] = array(
				'id' => $pid,
				'firstname' => (string) ($p['player_firstname'] ?? ''),
				'lastname' => (string) ($p['player_lastname'] ?? ''),
				'pseudonym' => (string) ($p['player_pseudonym'] ?? ''),
			);
		}
		$offer['exchange_buyers_list'] = $buyers;
		$offer['exchange_sellers_list'] = $sellers;
	}

}
?>
