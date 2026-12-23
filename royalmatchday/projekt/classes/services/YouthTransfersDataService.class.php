<?php

/**
 * Jugend-Transfers: Angebotslog (16+) und abgeschlossene Wechsel (Historie).
 */
class YouthTransfersDataService {
	private static $_schemaEnsured = false;
	private static $_offerColumnsEnsured = false;

	private static function ensureYouthOfferExchangeColumns(DbConnection $db) {
		if (self::$_offerColumnsEnsured) {
			return;
		}
		$columns = array(
			'offer_player1' => "ALTER TABLE `youth_transfer_offer` ADD COLUMN `offer_player1` int(10) NOT NULL DEFAULT 0 AFTER `offer_message`",
			'offer_player2' => "ALTER TABLE `youth_transfer_offer` ADD COLUMN `offer_player2` int(10) NOT NULL DEFAULT 0 AFTER `offer_player1`",
		);
		foreach ($columns as $col => $sql) {
			$res = @$db->connection->query("SHOW COLUMNS FROM `youth_transfer_offer` LIKE '" . $col . "'");
			$exists = ($res && $res->num_rows > 0);
			if ($res) {
				$res->free();
			}
			if (!$exists) {
				@$db->connection->query($sql);
			}
		}
		self::$_offerColumnsEnsured = true;
	}

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$_schemaEnsured) {
			return;
		}
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `youth_transfer` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`youthplayer_id` int(10) NOT NULL,
				`seller_club_id` int(10) NOT NULL,
				`buyer_club_id` int(10) NOT NULL,
				`amount` int(10) NOT NULL DEFAULT 0,
				`transfer_date` int(11) NOT NULL,
				`source` varchar(16) NOT NULL DEFAULT 'instant',
				`contract_json` text,
				PRIMARY KEY (`id`),
				KEY `youth_transfer_player` (`youthplayer_id`),
				KEY `youth_transfer_date` (`transfer_date`),
				CONSTRAINT `youth_transfer_youthplayer_fk` FOREIGN KEY (`youthplayer_id`) REFERENCES `youthplayer` (`id`) ON DELETE CASCADE,
				CONSTRAINT `youth_transfer_seller_fk` FOREIGN KEY (`seller_club_id`) REFERENCES `verein` (`id`) ON DELETE CASCADE,
				CONSTRAINT `youth_transfer_buyer_fk` FOREIGN KEY (`buyer_club_id`) REFERENCES `verein` (`id`) ON DELETE CASCADE
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `youth_transfer_offer` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`youthplayer_id` int(10) NOT NULL,
				`sender_user_id` int(10) DEFAULT NULL,
				`sender_club_id` int(10) DEFAULT NULL,
				`receiver_club_id` int(10) DEFAULT NULL,
				`submitted_date` int(11) DEFAULT NULL,
				`offer_amount` int(10) DEFAULT NULL,
				`offer_message` varchar(255) DEFAULT NULL,
				`advanced_json` mediumtext,
				`rejected_date` int(11) DEFAULT 0,
				`rejected_message` varchar(255) DEFAULT NULL,
				`rejected_allow_alternative` enum('1','0') DEFAULT '0',
				`admin_approval_pending` enum('1','0') DEFAULT '0',
				PRIMARY KEY (`id`),
				KEY `youth_transfer_offer_youth` (`youthplayer_id`),
				KEY `youth_transfer_offer_recv` (`receiver_club_id`),
				CONSTRAINT `youth_transfer_offer_youth_fk` FOREIGN KEY (`youthplayer_id`) REFERENCES `youthplayer` (`id`) ON DELETE CASCADE
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		self::$_schemaEnsured = true;
		if (class_exists('YouthAdvancedTransferDataService')) {
			YouthAdvancedTransferDataService::ensureSchema($db);
		}
	}

	/**
	 * Sofortkauf oder abgeschlossenes Angebot protokollieren.
	 *
	 * @param string $source 'instant'|'offer'
	 */
	public static function logCompletedTransfer(DbConnection $db, $youthplayerId, $sellerClubId, $buyerClubId, $amount, $source = 'instant', $contractData = null) {
		self::ensureSchema($db);
		$youthplayerId = (int) $youthplayerId;
		$sellerClubId = (int) $sellerClubId;
		$buyerClubId = (int) $buyerClubId;
		$amount = (int) $amount;
		if ($youthplayerId < 1 || $sellerClubId < 1 || $buyerClubId < 1) {
			return;
		}
		$json = '';
		if (is_array($contractData)) {
			$json = json_encode($contractData);
		}
		$db->queryInsert(array(
			'youthplayer_id' => (string) $youthplayerId,
			'seller_club_id' => (string) $sellerClubId,
			'buyer_club_id' => (string) $buyerClubId,
			'amount' => (string) $amount,
			'transfer_date' => (string) getNowAsTimestamp(),
			'source' => (string) $source,
			'contract_json' => $json,
		), 'youth_transfer');
	}

	/**
	 * @return array list of rows with club names for display
	 */
	public static function getTransfersForYouthPlayer(WebSoccer $websoccer, DbConnection $db, $youthplayerId, $limit = 50) {
		self::ensureSchema($db);
		$youthplayerId = (int) $youthplayerId;
		if ($youthplayerId < 1) {
			return array();
		}
		$from = '`youth_transfer` AS T
			INNER JOIN `verein` AS SF ON SF.id = T.seller_club_id
			INNER JOIN `verein` AS BF ON BF.id = T.buyer_club_id';
		$columns = array(
			'T.transfer_date' => 'transfer_date',
			'T.amount' => 'amount',
			'T.source' => 'source',
			'SF.name' => 'from_name',
			'SF.id' => 'from_id',
			'BF.name' => 'to_name',
			'BF.id' => 'to_id',
		);
		$rows = array();
		$result = $db->querySelect($columns, $from, 'T.youthplayer_id = %d ORDER BY T.transfer_date DESC, T.id DESC', $youthplayerId, (string) max(1, (int) $limit));
		while ($r = $result->fetch_array()) {
			$r['from_name'] = YouthPlayersDataService::appendYouthTeamLabel($r['from_name']);
			$r['to_name'] = YouthPlayersDataService::appendYouthTeamLabel($r['to_name']);
			$rows[] = $r;
		}
		$result->free();
		return $rows;
	}

	public static function getYouthContractOfferMinAge(WebSoccer $websoccer) {
		$a = (int) getConfig('youth_contract_offer_min_age');
		if ($a < 14 || $a > 19) {
			$a = 16;
		}
		return $a;
	}

	/**
	 * Darf der Verkäufer-Verein ein Transferangebot annehmen/erhalten?
	 */
	public static function sellerClubCanReceiveTransferOffer(DbConnection $db, $clubId, $websoccer = null) {
		return DirectTransfersDataService::sellerClubAcceptsIncomingOffers($db, $clubId);
	}

	public static function createYouthTransferOffer(WebSoccer $websoccer, DbConnection $db, $youthplayerId,
			$senderUserId, $senderClubId, $receiverUserId, $receiverClubId,
			$offerAmount, $offerMessage, $advancedData, $offerPlayerId1 = 0, $offerPlayerId2 = 0) {
		self::ensureSchema($db);
		self::ensureYouthOfferExchangeColumns($db);
		if (!is_array($advancedData)) {
			$advancedData = array();
		}
		$advancedData['offer_player1'] = (int) $offerPlayerId1;
		$advancedData['offer_player2'] = (int) $offerPlayerId2;
		if (class_exists('AdvancedTransferDataService')
				&& (int) $receiverClubId > 0
				&& isset($advancedData['loan_enabled']) && (string) $advancedData['loan_enabled'] === '1'
				&& !AdvancedTransferDataService::bidShouldExecuteAsLoan($advancedData, (int) $offerAmount, (int) $receiverClubId)) {
			$advancedData['loan_enabled'] = '0';
			$advancedData['loan_seasons'] = 0;
			$advancedData['loan_fee'] = 0;
			$advancedData['loan_salary_share_pct'] = 0;
			$advancedData['loan_min_play_pct'] = 0;
			$advancedData['loan_buy_option_price'] = 0;
			$advancedData['loan_buy_option_installment_seasons'] = 1;
			$advancedData['loan_buy_obligation'] = '0';
			$advancedData['loan_buy_obligation_price'] = 0;
			$advancedData['loan_buy_obligation_installment_seasons'] = 1;
		}
		$columns = array(
			'youthplayer_id' => (string) (int) $youthplayerId,
			'sender_user_id' => (string) (int) $senderUserId,
			'sender_club_id' => (string) (int) $senderClubId,
			'receiver_club_id' => (string) (int) $receiverClubId,
			'submitted_date' => (string) getNowAsTimestamp(),
			'offer_amount' => (string) (int) $offerAmount,
			'offer_message' => (string) $offerMessage,
			'offer_player1' => (string) (int) $offerPlayerId1,
			'offer_player2' => (string) (int) $offerPlayerId2,
			'advanced_json' => json_encode($advancedData),
			'rejected_date' => '0',
			'admin_approval_pending' => '0',
		);
		$db->queryInsert($columns, 'youth_transfer_offer');

		if (class_exists('NotificationsDataService') && (int) $receiverUserId > 0) {
			$senderTeam = TeamsDataService::getTeamSummaryById($websoccer, $db, $senderClubId);
			$senderClubLabel = (is_array($senderTeam) && isset($senderTeam['team_name']) && strlen((string) $senderTeam['team_name']))
				? (string) $senderTeam['team_name'] : '';
			if ($senderClubLabel === '') {
				$sender = UsersDataService::getUserById($websoccer, $db, $senderUserId);
				$senderClubLabel = isset($sender['nick']) ? (string) $sender['nick'] : '';
			}
			NotificationsDataService::createNotification($websoccer, $db, $receiverUserId, 'transferoffer_notification_offerreceived',
				array('senderclub' => $senderClubLabel), 'transferoffer', 'youth-transferoffers', null, $receiverClubId);
		}
	}

	public static function executeYouthTransferFromOffer(WebSoccer $websoccer, DbConnection $db, $offerId) {
		self::ensureSchema($db);
		if (class_exists('YouthAdvancedTransferDataService')) {
			YouthAdvancedTransferDataService::ensureSchema($db);
		}
		$offerId = (int) $offerId;
		$result = $db->querySelect('*', 'youth_transfer_offer', 'id = %d AND rejected_date = 0', $offerId);
		$offer = $result->fetch_array();
		$result->free();
		if (!$offer) {
			return;
		}
		$adv = array();
		if (isset($offer['advanced_json']) && strlen((string) $offer['advanced_json'])) {
			$decoded = json_decode((string) $offer['advanced_json'], true);
			if (is_array($decoded)) {
				$adv = $decoded;
			}
		}
		$offerLike = class_exists('YouthAdvancedTransferDataService')
			? YouthAdvancedTransferDataService::offerLikeFromAdvancedJson($adv)
			: array('loan_enabled' => '0', 'installment_seasons' => 1);

		$youthplayerId = (int) $offer['youthplayer_id'];
		$i18n = I18n::getInstance(getConfig('supported_languages'));
		$player = YouthPlayersDataService::getYouthPlayerById($websoccer, $db, $i18n, $youthplayerId);
		if ((int) $player['team_id'] !== (int) $offer['receiver_club_id']) {
			throw new Exception(getMessage('transferoffer_err_unsellable'));
		}

		$buyerClubId = (int) $offer['sender_club_id'];
		$sellerClubId = (int) $offer['receiver_club_id'];
		$fee = (int) $offer['offer_amount'];

		$currentTeam = TeamsDataService::getTeamSummaryById($websoccer, $db, $sellerClubId);
		$targetTeam = TeamsDataService::getTeamSummaryById($websoccer, $db, $buyerClubId);

		$isLoan = class_exists('AdvancedTransferDataService')
			&& AdvancedTransferDataService::bidShouldExecuteAsLoan($offerLike, $fee, $sellerClubId);
		if (!$isLoan) {
			$team = TeamsDataService::getTeamSummaryById($websoccer, $db, $buyerClubId);
			if ($team['team_budget'] < $fee) {
				throw new Exception(getMessage('youthteam_buy_err_notenoughbudget'));
			}
		}

		$ex1 = isset($offer['offer_player1']) ? (int) $offer['offer_player1'] : (isset($adv['offer_player1']) ? (int) $adv['offer_player1'] : 0);
		$ex2 = isset($offer['offer_player2']) ? (int) $offer['offer_player2'] : (isset($adv['offer_player2']) ? (int) $adv['offer_player2'] : 0);

		self::_transferYouthPlayer($websoccer, $db, $youthplayerId, $buyerClubId, $targetTeam['user_id'],
			$currentTeam['user_id'], $sellerClubId, $fee, $ex1, $ex2, $offerLike);

		if (!$isLoan) {
			$installments = isset($offerLike['installment_seasons']) ? max(1, min(5, (int) $offerLike['installment_seasons'])) : 1;
			if ($installments <= 1) {
				BankAccountDataService::creditAmount($websoccer, $db, $sellerClubId, $fee, 'directtransfer_subject',
					$targetTeam['team_name'], 0, $youthplayerId);
				BankAccountDataService::debitAmount($websoccer, $db, $buyerClubId, $fee, 'directtransfer_subject',
					$currentTeam['team_name'], 0, $youthplayerId);
			} elseif (class_exists('YouthAdvancedTransferDataService')) {
				YouthAdvancedTransferDataService::createYouthInstallmentPlan($websoccer, $db, $youthplayerId, $sellerClubId,
					$buyerClubId, $fee, $installments);
			}
		}

		if ($ex1 > 0 && class_exists('DirectTransfersDataService')) {
			DirectTransfersDataService::moveExchangePlayerForYouthOffer($websoccer, $db, $ex1,
				$sellerClubId, (int) $currentTeam['user_id'], (int) $targetTeam['user_id'], $buyerClubId, 0);
		}
		if ($ex2 > 0 && class_exists('DirectTransfersDataService')) {
			DirectTransfersDataService::moveExchangePlayerForYouthOffer($websoccer, $db, $ex2,
				$sellerClubId, (int) $currentTeam['user_id'], (int) $targetTeam['user_id'], $buyerClubId, 0);
		}

		$db->queryDelete('youth_transfer_offer', 'youthplayer_id = %d', $youthplayerId);

		self::logCompletedTransfer($db, $youthplayerId, $sellerClubId, $buyerClubId, $fee, 'offer', array_merge($adv, $offerLike));

		$playerLabel = $player['firstname'] . ' ' . $player['lastname'];
		if (class_exists('NotificationsDataService')) {
			NotificationsDataService::createNotification($websoccer, $db, $currentTeam['user_id'], 'transferoffer_notification_executed',
				array('playername' => $playerLabel), 'transferoffer', 'youthplayer', 'id=' . $youthplayerId, $sellerClubId);
			NotificationsDataService::createNotification($websoccer, $db, (int) $offer['sender_user_id'], 'transferoffer_notification_executed',
				array('playername' => $playerLabel), 'transferoffer', 'youthplayer', 'id=' . $youthplayerId, $buyerClubId);
		}
		if (class_exists('TransfermarketDataService')) {
			TransfermarketDataService::awardUserForTrades($websoccer, $db, $currentTeam['user_id']);
			TransfermarketDataService::awardUserForTrades($websoccer, $db, (int) $offer['sender_user_id']);
		}
	}

	/**
	 * Ausstiegsklausel sofort zahlen (wie TriggerReleaseClauseController / Profis).
	 *
	 * @param array $contractParams contract_salary, contract_goal_bonus, … wie Profi-Modal
	 */
	public static function executeYouthReleaseClause(WebSoccer $websoccer, DbConnection $db, I18n $i18n, $youthplayerId, $buyerClubId, array $contractParams) {
		self::ensureSchema($db);
		if (class_exists('YouthAdvancedTransferDataService')) {
			YouthAdvancedTransferDataService::ensureSchema($db);
		}
		$youthplayerId = (int) $youthplayerId;
		$buyerClubId = (int) $buyerClubId;
		$player = YouthPlayersDataService::getYouthPlayerById($websoccer, $db, $i18n, $youthplayerId);
		$minAge = self::getYouthContractOfferMinAge($websoccer);
		if ((int) $player['age'] < $minAge) {
			throw new Exception(getMessage('youth_transferoffer_err_age'));
		}
		if ((int) $player['transfer_fee'] < 1) {
			throw new Exception(getMessage('transferoffer_err_unsellable'));
		}
		if (isset($player['lending_owner_id']) && (int) $player['lending_owner_id'] > 0) {
			throw new Exception(getMessage('transfer_release_clause_err_borrowed'));
		}
		$sellerClubId = (int) $player['team_id'];
		if ($sellerClubId < 1 || $sellerClubId === $buyerClubId) {
			throw new Exception(getMessage('transfer_bid_on_own_player'));
		}
		$mapped = YouthPlayersDataService::mapYouthToDirectOfferPlayerArray($player);
		$releaseClause = (int) $mapped['player_contract_release_clause'];
		if ($releaseClause < 1) {
			throw new Exception(getMessage('transfer_release_clause_err_not_defined'));
		}

		$sellerTeam = TeamsDataService::getTeamSummaryById($websoccer, $db, $sellerClubId);
		$buyerTeam = TeamsDataService::getTeamSummaryById($websoccer, $db, $buyerClubId);
		if (!$sellerTeam || !$buyerTeam) {
			throw new Exception(getMessage('error_page_not_found'));
		}

		$offeredMatches = isset($contractParams['contract_matches']) ? (int) $contractParams['contract_matches'] : (int) getConfig('transferoffers_contract_matches');
		if ($offeredMatches < 1 || $offeredMatches > 6) {
			throw new Exception(getMessage('validationerror_number_between', array('1', '6')));
		}

		$offerLike = array(
			'loan_enabled' => '0',
			'contract_matches' => $offeredMatches,
			'contract_salary' => isset($contractParams['contract_salary']) ? (int) $contractParams['contract_salary'] : (int) $mapped['player_contract_salary'],
			'contract_goal_bonus' => isset($contractParams['contract_goal_bonus']) ? (int) $contractParams['contract_goal_bonus'] : (int) $mapped['player_contract_goalbonus'],
			'contract_appearance_bonus' => isset($contractParams['contract_appearance_bonus']) ? (int) $contractParams['contract_appearance_bonus'] : 0,
			'contract_assist_bonus' => isset($contractParams['contract_assist_bonus']) ? (int) $contractParams['contract_assist_bonus'] : 0,
			'contract_title_bonus' => isset($contractParams['contract_title_bonus']) ? (int) $contractParams['contract_title_bonus'] : 0,
			'contract_clean_sheet_bonus' => isset($contractParams['contract_clean_sheet_bonus']) ? (int) $contractParams['contract_clean_sheet_bonus'] : 0,
			'contract_release_clause' => isset($contractParams['contract_release_clause']) ? (int) $contractParams['contract_release_clause'] : (int) $mapped['player_contract_release_clause'],
			'weiterverkauf_bonus_pct' => 0,
			'leistungsbonus_typ' => '',
			'leistungsbonus_schwelle' => 0,
			'leistungsbonus_betrag' => 0,
		);

		if (class_exists('YouthAdvancedTransferDataService')) {
			YouthAdvancedTransferDataService::applyYouthResaleBonusIfAny($websoccer, $db, $youthplayerId, $releaseClause, $sellerClubId);
		}

		BankAccountDataService::debitAmount($websoccer, $db, $buyerClubId, $releaseClause,
			'transfer_transaction_subject_fee', isset($sellerTeam['team_name']) ? $sellerTeam['team_name'] : getConfig('projectname'), 0, $youthplayerId);
		BankAccountDataService::creditAmount($websoccer, $db, $sellerClubId, $releaseClause,
			'transfer_transaction_subject_fee', isset($buyerTeam['team_name']) ? $buyerTeam['team_name'] : getConfig('projectname'), 0, $youthplayerId);

		self::_transferYouthPlayer($websoccer, $db, $youthplayerId, $buyerClubId, (int) $buyerTeam['user_id'],
			(int) $sellerTeam['user_id'], $sellerClubId, $releaseClause, 0, 0, $offerLike);

		$db->queryDelete('youth_transfer_offer', 'youthplayer_id = %d', $youthplayerId);

		self::logCompletedTransfer($db, $youthplayerId, $sellerClubId, $buyerClubId, $releaseClause, 'release_clause', $offerLike);

		$playerLabel = $player['firstname'] . ' ' . $player['lastname'];
		if (class_exists('NotificationsDataService')) {
			NotificationsDataService::createNotification($websoccer, $db, (int) $sellerTeam['user_id'], 'transferoffer_notification_executed',
				array('playername' => $playerLabel), 'transferoffer', 'youthplayer', 'id=' . $youthplayerId, $sellerClubId);
			NotificationsDataService::createNotification($websoccer, $db, (int) $buyerTeam['user_id'], 'transferoffer_notification_executed',
				array('playername' => $playerLabel), 'transferoffer', 'youthplayer', 'id=' . $youthplayerId, $buyerClubId);
		}
		if (class_exists('TransfermarketDataService')) {
			TransfermarketDataService::awardUserForTrades($websoccer, $db, (int) $sellerTeam['user_id']);
			TransfermarketDataService::awardUserForTrades($websoccer, $db, (int) $buyerTeam['user_id']);
		}
	}

	/**
	 * Jugendspieler bewegen inkl. Vertrags-/Leihdaten (analog DirectTransfersDataService::_transferPlayer).
	 */
	private static function _transferYouthPlayer(WebSoccer $websoccer, DbConnection $db, $youthplayerId,
			$targetClubId, $targetUserId, $currentUserId, $currentClubId, $amount,
			$exchangePlayer1 = 0, $exchangePlayer2 = 0, $offer = null) {
		if (class_exists('YouthAdvancedTransferDataService')) {
			YouthAdvancedTransferDataService::ensureSchema($db);
		}
		YouthPlayersDataService::ensureSchema($db);
		$youthplayerId = (int) $youthplayerId;
		$isLoan = FALSE;
		if (is_array($offer) && class_exists('AdvancedTransferDataService')) {
			$isLoan = AdvancedTransferDataService::bidShouldExecuteAsLoan($offer, (int) $amount, (int) $currentClubId);
		} elseif (is_array($offer)) {
			$isLoan = (isset($offer['loan_enabled']) && (string) $offer['loan_enabled'] === '1');
		}
		$contractMatches = (is_array($offer) && isset($offer['contract_matches']) && (int) $offer['contract_matches'] > 0)
			? (int) $offer['contract_matches'] : (int) getConfig('transferoffers_contract_matches');

		$state = array('contract_matches' => $contractMatches);
		if (is_array($offer)) {
			$state['contract_salary'] = isset($offer['contract_salary']) ? (int) $offer['contract_salary'] : 0;
			$state['contract_goal_bonus'] = isset($offer['contract_goal_bonus']) ? (int) $offer['contract_goal_bonus'] : 0;
			$state['contract_appearance_bonus'] = isset($offer['contract_appearance_bonus']) ? (int) $offer['contract_appearance_bonus'] : 0;
			$state['contract_assist_bonus'] = isset($offer['contract_assist_bonus']) ? (int) $offer['contract_assist_bonus'] : 0;
			$state['contract_title_bonus'] = isset($offer['contract_title_bonus']) ? (int) $offer['contract_title_bonus'] : 0;
			$state['contract_clean_sheet_bonus'] = isset($offer['contract_clean_sheet_bonus']) ? (int) $offer['contract_clean_sheet_bonus'] : 0;
			$state['contract_release_clause'] = isset($offer['contract_release_clause']) ? (int) $offer['contract_release_clause'] : 0;
			$state['loan_enabled'] = $isLoan ? '1' : '0';
			$state['signed_ts'] = getNowAsTimestamp();
		}

		$cols = array(
			'team_id' => (string) $targetClubId,
			'transfer_fee' => '0',
		);
		if (self::_youthHasColumn($db, 'lending_owner_id')) {
			$cols['lending_owner_id'] = $isLoan ? (string) $currentClubId : '0';
		}
		if (class_exists('YouthAdvancedTransferDataService') && self::_youthHasColumn($db, 'youth_contract_state')) {
			$cols['youth_contract_state'] = json_encode($state);
		}
		$db->queryUpdate($cols, 'youthplayer', 'id = %d', $youthplayerId);

		if (is_array($offer) && class_exists('YouthAdvancedTransferDataService')) {
			YouthAdvancedTransferDataService::applyYouthResaleBonusIfAny($websoccer, $db, $youthplayerId, (int) $amount, (int) $currentClubId);
			YouthAdvancedTransferDataService::storeYouthClausesForNewContract($websoccer, $db, $youthplayerId, (int) $currentClubId, array(
				'release_clause' => isset($offer['contract_release_clause']) ? (int) $offer['contract_release_clause'] : 0,
				'resale_bonus_pct' => isset($offer['weiterverkauf_bonus_pct']) ? (int) $offer['weiterverkauf_bonus_pct'] : 0,
				'performance_metric' => isset($offer['leistungsbonus_typ']) ? $offer['leistungsbonus_typ'] : '',
				'performance_target' => isset($offer['leistungsbonus_schwelle']) ? (int) $offer['leistungsbonus_schwelle'] : 0,
				'performance_bonus_amount' => isset($offer['leistungsbonus_betrag']) ? (int) $offer['leistungsbonus_betrag'] : 0,
			));
			if ($isLoan) {
				YouthAdvancedTransferDataService::createYouthLoanContract($websoccer, $db, $youthplayerId, (int) $currentClubId, (int) $targetClubId, array(
					'loan_seasons' => isset($offer['loan_seasons']) ? (int) $offer['loan_seasons'] : 1,
					'loan_fee' => isset($offer['loan_fee']) ? (int) $offer['loan_fee'] : 0,
					'loan_salary_share_pct' => isset($offer['loan_salary_share_pct']) ? (int) $offer['loan_salary_share_pct'] : 0,
					'loan_min_play_pct' => isset($offer['loan_min_play_pct']) ? (int) $offer['loan_min_play_pct'] : 0,
					'loan_buy_option_price' => isset($offer['loan_buy_option_price']) ? (int) $offer['loan_buy_option_price'] : 0,
					'loan_buy_option_installment_seasons' => isset($offer['loan_buy_option_installment_seasons']) ? (int) $offer['loan_buy_option_installment_seasons'] : 1,
					'loan_buy_obligation' => isset($offer['loan_buy_obligation']) ? $offer['loan_buy_obligation'] : '0',
					'loan_buy_obligation_price' => isset($offer['loan_buy_obligation_price']) ? (int) $offer['loan_buy_obligation_price'] : 0,
					'loan_buy_obligation_installment_seasons' => isset($offer['loan_buy_obligation_installment_seasons']) ? (int) $offer['loan_buy_obligation_installment_seasons'] : 1,
				));
			}
		}
	}

	private static function _youthHasColumn(DbConnection $db, $column) {
		$res = @$db->connection->query("SHOW COLUMNS FROM `youthplayer` LIKE '" . $column . "'");
		if (!$res) {
			return false;
		}
		$ok = $res->num_rows > 0;
		$res->free();
		return $ok;
	}

	public static function countReceivedYouthOffers(WebSoccer $websoccer, DbConnection $db, $clubId) {
		self::ensureSchema($db);
		$clubId = (int) $clubId;
		$result = $db->querySelect('COUNT(*) AS hits', 'youth_transfer_offer',
			'receiver_club_id = %d AND rejected_date = 0 AND admin_approval_pending = \'0\'', $clubId);
		$row = $result->fetch_array();
		$result->free();
		return $row && isset($row['hits']) ? (int) $row['hits'] : 0;
	}

	public static function getReceivedYouthOffers(WebSoccer $websoccer, DbConnection $db, $clubId) {
		self::ensureSchema($db);
		$clubId = (int) $clubId;
		$from = '`youth_transfer_offer` AS O
			INNER JOIN `youthplayer` AS Y ON Y.id = O.youthplayer_id
			INNER JOIN `verein` AS SC ON SC.id = O.sender_club_id';
		$columns = array(
			'O.id' => 'offer_id',
			'O.offer_amount' => 'offer_amount',
			'O.submitted_date' => 'submitted_date',
			'O.offer_message' => 'offer_message',
			'Y.id' => 'youthplayer_id',
			'Y.firstname' => 'firstname',
			'Y.lastname' => 'lastname',
			'SC.name' => 'sender_club_name',
		);
		$list = array();
		$result = $db->querySelect($columns, $from,
			'O.receiver_club_id = %d AND O.rejected_date = 0 AND O.admin_approval_pending = \'0\' ORDER BY O.submitted_date DESC',
			$clubId);
		while ($r = $result->fetch_array()) {
			$list[] = $r;
		}
		$result->free();
		return $list;
	}
}
