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
 * Data service for transfer market actions
 */
class TransfermarketDataService {
	private static $_bidLoanColumnsEnsured = false;
	private static $_zeroSalaryContractsRepaired = false;

	/**
	 * A player must never join a professional squad without a salary. This
	 * mirrors the importer salary scale and also gives old, incomplete player
	 * records a safe minimum contract value.
	 */
	public static function minimumContractSalaryForPlayer(array $player) {
		$strength = max(1, (int) ($player['player_strength'] ?? $player['w_staerke'] ?? 1));
		$marketValue = max(0, (int) ($player['player_marketvalue'] ?? $player['marktwert'] ?? 0));
		return max(1000, (int) round($strength * $strength * 12), (int) round($marketValue * 0.0035));
	}

	/**
	 * Repairs legacy contracts that were created with a missing bid salary.
	 * It is intentionally idempotent and is run from the regular transfer job.
	 */
	public static function repairZeroSalaryContracts(DbConnection $db, $limit = 10000) {
		if (self::$_zeroSalaryContractsRepaired) {
			return 0;
		}
		self::$_zeroSalaryContractsRepaired = true;
		$repaired = 0;
		$result = $db->querySelect(
			'id,w_staerke,marktwert',
			'spieler',
			"status = '1' AND verein_id > 0 AND vertrag_gehalt <= 0",
			array(),
			max(1, min(10000, (int) $limit))
		);
		while ($result && ($player = $result->fetch_array())) {
			$db->queryUpdate(
				array('vertrag_gehalt' => (string) self::minimumContractSalaryForPlayer($player)),
				'spieler',
				'id = %d',
				(int) $player['id']
			);
			$repaired++;
		}
		if ($result) {
			$result->free();
		}
		return $repaired;
	}

	private static function ensureBidLoanColumns(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$_bidLoanColumnsEnsured) {
			return;
		}
		$columnsToAdd = array(
			'loan_salary_share_pct' => "ALTER TABLE `transfer_angebot` ADD COLUMN `loan_salary_share_pct` tinyint(3) NOT NULL DEFAULT 0 AFTER `loan_fee`",
			'loan_min_play_pct' => "ALTER TABLE `transfer_angebot` ADD COLUMN `loan_min_play_pct` tinyint(3) NOT NULL DEFAULT 0 AFTER `loan_salary_share_pct`",
			'loan_buy_option_installment_seasons' => "ALTER TABLE `transfer_angebot` ADD COLUMN `loan_buy_option_installment_seasons` tinyint(3) NOT NULL DEFAULT 1 AFTER `loan_buy_option_price`",
			'loan_buy_obligation_installment_seasons' => "ALTER TABLE `transfer_angebot` ADD COLUMN `loan_buy_obligation_installment_seasons` tinyint(3) NOT NULL DEFAULT 1 AFTER `loan_buy_obligation_price`",
			'installment_seasons' => "ALTER TABLE `transfer_angebot` ADD COLUMN `installment_seasons` tinyint(3) NOT NULL DEFAULT 1 AFTER `loan_buy_obligation_installment_seasons`",
		);
		foreach ($columnsToAdd as $column => $alterSql) {
			$res = @$db->connection->query("SHOW COLUMNS FROM `transfer_angebot` LIKE '" . $column . "'");
			$exists = ($res && $res->num_rows > 0);
			if ($res) {
				$res->free();
			}
			if (!$exists) {
				@$db->connection->query($alterSql);
			}
		}
		self::$_bidLoanColumnsEnsured = true;
	}

	public static function getHighestBidForPlayer(WebSoccer $websoccer, DbConnection $db, $playerId, $transferStart, $transferEnd) {
		self::ensureBidLoanColumns($db);
		$columns['B.id'] = 'bid_id';
		$columns['B.abloese'] = 'amount';
		$columns['B.handgeld'] = 'hand_money';
		$columns['B.vertrag_spiele'] = 'contract_matches';
		$columns['B.vertrag_gehalt'] = 'contract_salary';
		$columns['B.vertrag_torpraemie'] = 'contract_goalbonus';
		$columns['B.vertrag_einsatzpraemie'] = 'contract_appearance_bonus';
		$columns['B.vertrag_vorlagenpraemie'] = 'contract_assist_bonus';
		$columns['B.vertrag_zu_null_praemie'] = 'contract_clean_sheet_bonus';
		$columns['B.vertrag_titelpraemie'] = 'contract_title_bonus';
		$columns['B.vertrag_ausstiegsklausel'] = 'contract_release_clause';
		$columns['B.weiterverkauf_bonus_pct'] = 'resale_bonus_pct';
		$columns['B.leistungsbonus_typ'] = 'performance_metric';
		$columns['B.leistungsbonus_schwelle'] = 'performance_target';
		$columns['B.leistungsbonus_betrag'] = 'performance_bonus_amount';
		$columns['B.loan_enabled'] = 'loan_enabled';
		$columns['B.loan_seasons'] = 'loan_seasons';
		$columns['B.loan_fee'] = 'loan_fee';
		$columns['B.loan_salary_share_pct'] = 'loan_salary_share_pct';
		$columns['B.loan_min_play_pct'] = 'loan_min_play_pct';
		$columns['B.loan_buy_option_price'] = 'loan_buy_option_price';
		$columns['B.loan_buy_option_installment_seasons'] = 'loan_buy_option_installment_seasons';
		$columns['B.loan_buy_obligation'] = 'loan_buy_obligation';
		$columns['B.loan_buy_obligation_price'] = 'loan_buy_obligation_price';
		$columns['B.loan_buy_obligation_installment_seasons'] = 'loan_buy_obligation_installment_seasons';
		$columns['B.installment_seasons'] = 'installment_seasons';
		$columns['B.datum'] = 'date';

		$columns['C.id'] = 'team_id';
		$columns['C.name'] = 'team_name';

		$columns['U.id'] = 'user_id';
		$columns['U.nick'] = 'user_name';

		$fromTable = 'transfer_angebot AS B';
		$fromTable .= ' INNER JOIN verein AS C ON C.id = B.verein_id';
		$fromTable .= ' INNER JOIN user AS U ON U.id = B.user_id';

		if ((int) $transferEnd > 0 && (int) $transferStart > 0) {
			$whereCondition = 'B.spieler_id = %d AND B.datum >= %d AND B.datum <= %d ORDER BY B.datum DESC';
			$parameters = array($playerId, $transferStart, $transferEnd);
		} else {
			// Free agents usually have no auction window; still show best contract offer.
			$whereCondition = 'B.spieler_id = %d ORDER BY B.datum DESC';
			$parameters = array($playerId);
		}

		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters, 1);
		$bid = $result->fetch_array();
		$result->free();

		return $bid;
	}

	public static function getBidsForPlayer(WebSoccer $websoccer, DbConnection $db, $playerId) {
		self::ensureBidLoanColumns($db);
		$columns = array(
			'B.id' => 'bid_id',
			'B.spieler_id' => 'player_id',
			'B.user_id' => 'user_id',
			'B.verein_id' => 'team_id',
			'B.abloese' => 'amount',
			'B.handgeld' => 'hand_money',
			'B.vertrag_spiele' => 'contract_matches',
			'B.vertrag_gehalt' => 'contract_salary',
			'B.vertrag_torpraemie' => 'contract_goalbonus',
			'B.vertrag_einsatzpraemie' => 'contract_appearance_bonus',
			'B.vertrag_vorlagenpraemie' => 'contract_assist_bonus',
			'B.vertrag_zu_null_praemie' => 'contract_clean_sheet_bonus',
			'B.vertrag_titelpraemie' => 'contract_title_bonus',
			'B.vertrag_ausstiegsklausel' => 'contract_release_clause',
			'B.weiterverkauf_bonus_pct' => 'resale_bonus_pct',
			'B.leistungsbonus_typ' => 'performance_metric',
			'B.leistungsbonus_schwelle' => 'performance_target',
			'B.leistungsbonus_betrag' => 'performance_bonus_amount',
			'B.loan_enabled' => 'loan_enabled',
			'B.loan_seasons' => 'loan_seasons',
			'B.loan_fee' => 'loan_fee',
			'B.loan_salary_share_pct' => 'loan_salary_share_pct',
			'B.loan_min_play_pct' => 'loan_min_play_pct',
			'B.loan_buy_option_price' => 'loan_buy_option_price',
			'B.loan_buy_option_installment_seasons' => 'loan_buy_option_installment_seasons',
			'B.loan_buy_obligation' => 'loan_buy_obligation',
			'B.loan_buy_obligation_price' => 'loan_buy_obligation_price',
			'B.loan_buy_obligation_installment_seasons' => 'loan_buy_obligation_installment_seasons',
			'B.installment_seasons' => 'installment_seasons',
			'B.datum' => 'date',
			'B.ishighest' => 'ishighest',
			'U.nick' => 'user_name',
			'C.name' => 'team_name'
		);
		$result = $db->querySelect(
			$columns,
			'transfer_angebot AS B INNER JOIN user AS U ON U.id = B.user_id INNER JOIN verein AS C ON C.id = B.verein_id',
			'B.spieler_id = %d ORDER BY B.abloese DESC, B.datum DESC',
			(int) $playerId,
			200
		);
		$bids = array();
		while ($bid = $result->fetch_array()) $bids[] = $bid;
		$result->free();
		return $bids;
	}

	/**
	 * @param int[] $playerIds
	 * @return array<int,int> playerId => number of bids (offers) submitted
	 */
	public static function getBidCountsForPlayers(WebSoccer $websoccer, DbConnection $db, array $playerIds) {
		$ids = array_values(array_unique(array_filter(array_map('intval', $playerIds))));
		if (!count($ids)) {
			return array();
		}
		self::ensureBidLoanColumns($db);
		$inList = implode(',', $ids);
		$columns = array(
			'B.spieler_id' => 'player_id',
			'COUNT(*)' => 'bid_count',
		);
		$result = $db->querySelect(
			$columns,
			'transfer_angebot AS B',
			'B.spieler_id IN (' . $inList . ') GROUP BY B.spieler_id',
			array()
		);
		$map = array();
		while ($row = $result->fetch_array()) {
			$map[(int) $row['player_id']] = (int) $row['bid_count'];
		}
		$result->free();
		return $map;
	}

	public static function acceptBid(WebSoccer $websoccer, DbConnection $db, $playerId, $bidId, $sellerUserId) {
		$player = PlayersDataService::getPlayerById($websoccer, $db, (int) $playerId);
		if (!$player || (int) ($player['player_id'] ?? 0) < 1) throw new Exception(getMessage('transfer_bid_player_not_on_list'));
		if (class_exists('LeagueVisibilityService') && LeagueVisibilityService::isHiddenPlayer($db, (int) $playerId)) throw new Exception(getMessage('transfer_bid_player_not_on_list'));
		if ((int) ($player['team_user_id'] ?? 0) !== (int) $sellerUserId) throw new Exception(getMessage('transfer_bid_on_own_player'));
		$bids = self::getBidsForPlayer($websoccer, $db, (int) $playerId);
		$selected = null;
		foreach ($bids as $b) {
			if ((int) ($b['bid_id'] ?? 0) === (int) $bidId) { $selected = $b; break; }
		}
		if (!$selected) throw new Exception(getMessage('transfer_bids_nobids'));
		if (class_exists('LeagueVisibilityService') && LeagueVisibilityService::isHiddenClub($db, (int) ($selected['team_id'] ?? 0))) throw new Exception(getMessage('transfer_bids_nobids'));
		self::transferPlayer($websoccer, $db, $player, $selected);
	}

	public static function rejectBid(WebSoccer $websoccer, DbConnection $db, $playerId, $bidId, $sellerUserId) {
		$player = PlayersDataService::getPlayerById($websoccer, $db, (int) $playerId);
		if (!$player || (int) ($player['player_id'] ?? 0) < 1) throw new Exception(getMessage('transfer_bid_player_not_on_list'));
		if (class_exists('LeagueVisibilityService') && LeagueVisibilityService::isHiddenPlayer($db, (int) $playerId)) throw new Exception(getMessage('transfer_bid_player_not_on_list'));
		if ((int) ($player['team_user_id'] ?? 0) !== (int) $sellerUserId) throw new Exception(getMessage('transfer_bid_on_own_player'));
		$r = $db->querySelect('id,user_id', 'transfer_angebot', 'id = %d AND spieler_id = %d', array((int) $bidId, (int) $playerId), 1);
		$bid = $r->fetch_array();
		$r->free();
		if (!$bid) throw new Exception(getMessage('transfer_bids_nobids'));
		$db->queryDelete('transfer_angebot', 'id = %d', (int) $bidId);
		$playerName = (strlen((string) ($player['player_pseudonym'] ?? ''))) ? $player['player_pseudonym'] : ($player['player_firstname'] . ' ' . $player['player_lastname']);
		NotificationsDataService::createNotification($websoccer, $db, (int) $bid['user_id'], 'transfer_bid_notification_rejected', array('player' => $playerName), 'transfermarket', 'transfer-bid', 'id=' . (int) $playerId);
	}

	public static function getCurrentBidsOfTeam(WebSoccer $websoccer, DbConnection $db, $teamId) {
		self::ensureBidLoanColumns($db);
		$columns['B.abloese'] = 'amount';
		$columns['B.handgeld'] = 'hand_money';
		$columns['B.vertrag_spiele'] = 'contract_matches';
		$columns['B.vertrag_gehalt'] = 'contract_salary';
		$columns['B.vertrag_torpraemie'] = 'contract_goalbonus';
		$columns['B.vertrag_einsatzpraemie'] = 'contract_appearance_bonus';
		$columns['B.vertrag_vorlagenpraemie'] = 'contract_assist_bonus';
		$columns['B.vertrag_zu_null_praemie'] = 'contract_clean_sheet_bonus';
		$columns['B.vertrag_titelpraemie'] = 'contract_title_bonus';
		$columns['B.vertrag_ausstiegsklausel'] = 'contract_release_clause';
		$columns['B.weiterverkauf_bonus_pct'] = 'resale_bonus_pct';
		$columns['B.leistungsbonus_typ'] = 'performance_metric';
		$columns['B.leistungsbonus_schwelle'] = 'performance_target';
		$columns['B.leistungsbonus_betrag'] = 'performance_bonus_amount';
		$columns['B.loan_enabled'] = 'loan_enabled';
		$columns['B.loan_seasons'] = 'loan_seasons';
		$columns['B.loan_fee'] = 'loan_fee';
		$columns['B.loan_salary_share_pct'] = 'loan_salary_share_pct';
		$columns['B.loan_min_play_pct'] = 'loan_min_play_pct';
		$columns['B.loan_buy_option_price'] = 'loan_buy_option_price';
		$columns['B.loan_buy_option_installment_seasons'] = 'loan_buy_option_installment_seasons';
		$columns['B.loan_buy_obligation'] = 'loan_buy_obligation';
		$columns['B.loan_buy_obligation_price'] = 'loan_buy_obligation_price';
		$columns['B.loan_buy_obligation_installment_seasons'] = 'loan_buy_obligation_installment_seasons';
		$columns['B.installment_seasons'] = 'installment_seasons';
		$columns['B.datum'] = 'date';
		$columns['B.ishighest'] = 'ishighest';

		$columns['P.id'] = 'player_id';
		$columns['P.vorname'] = 'player_firstname';
		$columns['P.nachname'] = 'player_lastname';
		$columns['P.kunstname'] = 'player_pseudonym';
		$columns['P.transfer_ende'] = 'auction_end';

		$fromTable = 'transfer_angebot AS B';
		$fromTable .= ' INNER JOIN verein AS C ON C.id = B.verein_id';
		$fromTable .= ' INNER JOIN spieler AS P ON P.id = B.spieler_id';

		$whereCondition = 'C.id = %d AND P.transfer_ende >= %d ORDER BY B.datum DESC, P.transfer_ende ASC';
		$parameters = array($teamId,getNowAsTimestamp());

		$bids = array();
		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters, 20);
		while ($bid = $result->fetch_array()) {
			if (!isset($bids[$bid['player_id']])) {
				$bids[$bid['player_id']] = $bid;
			}
		}
		$result->free();

		return $bids;
	}

	public static function getLatestBidOfUser(WebSoccer $websoccer, DbConnection $db, $userId) {
		self::ensureBidLoanColumns($db);
		$columns['B.abloese'] = 'amount';
		$columns['B.handgeld'] = 'hand_money';
		$columns['B.vertrag_spiele'] = 'contract_matches';
		$columns['B.vertrag_gehalt'] = 'contract_salary';
		$columns['B.vertrag_torpraemie'] = 'contract_goalbonus';
		$columns['B.vertrag_einsatzpraemie'] = 'contract_appearance_bonus';
		$columns['B.vertrag_vorlagenpraemie'] = 'contract_assist_bonus';
		$columns['B.vertrag_zu_null_praemie'] = 'contract_clean_sheet_bonus';
		$columns['B.vertrag_titelpraemie'] = 'contract_title_bonus';
		$columns['B.vertrag_ausstiegsklausel'] = 'contract_release_clause';
		$columns['B.weiterverkauf_bonus_pct'] = 'resale_bonus_pct';
		$columns['B.leistungsbonus_typ'] = 'performance_metric';
		$columns['B.leistungsbonus_schwelle'] = 'performance_target';
		$columns['B.leistungsbonus_betrag'] = 'performance_bonus_amount';
		$columns['B.loan_enabled'] = 'loan_enabled';
		$columns['B.loan_seasons'] = 'loan_seasons';
		$columns['B.loan_fee'] = 'loan_fee';
		$columns['B.loan_salary_share_pct'] = 'loan_salary_share_pct';
		$columns['B.loan_min_play_pct'] = 'loan_min_play_pct';
		$columns['B.loan_buy_option_price'] = 'loan_buy_option_price';
		$columns['B.loan_buy_option_installment_seasons'] = 'loan_buy_option_installment_seasons';
		$columns['B.loan_buy_obligation'] = 'loan_buy_obligation';
		$columns['B.loan_buy_obligation_price'] = 'loan_buy_obligation_price';
		$columns['B.loan_buy_obligation_installment_seasons'] = 'loan_buy_obligation_installment_seasons';
		$columns['B.installment_seasons'] = 'installment_seasons';
		$columns['B.datum'] = 'date';

		$columns['P.id'] = 'player_id';
		$columns['P.vorname'] = 'player_firstname';
		$columns['P.nachname'] = 'player_lastname';
		$columns['P.transfer_ende'] = 'auction_end';

		$fromTable = 'transfer_angebot AS B';
		$fromTable .= ' INNER JOIN spieler AS P ON P.id = B.spieler_id';

		$whereCondition = 'B.user_id = %d ORDER BY B.datum DESC';
		$parameters = $userId;

		$bids = array();
		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters, 1);
		$bid = $result->fetch_array();
		$result->free();

		return $bid;
	}

	public static function getCompletedTransfersOfUser(WebSoccer $websoccer, DbConnection $db, $userId) {

		$whereCondition = 'T.buyer_user_id = %d OR T.seller_user_id = %d ORDER BY T.datum DESC';
		$parameters = array($userId, $userId);

		return self::getCompletedTransfers($websoccer, $db, $whereCondition, $parameters);
	}

	public static function getCompletedTransfersOfTeam(WebSoccer $websoccer, DbConnection $db, $teamId) {

		$whereCondition = 'SELLER.id = %d OR BUYER.id = %d ORDER BY T.datum DESC';
		$parameters = array($teamId, $teamId);

		return self::getCompletedTransfers($websoccer, $db, $whereCondition, $parameters);
	}

	/**
	 * @param bool $excludeLoanStarts If true, omits transfer log rows for loan agreements (directtransfer_is_loan=1).
	 *        Those belong in Leih-Historie until a permanent purchase is logged (Kaufoption / Kaufpflicht).
	 */
	public static function getCompletedTransfersOfPlayer(WebSoccer $websoccer, DbConnection $db, $playerId, $excludeLoanStarts = false) {

		$loanFilter = '';
		if ($excludeLoanStarts) {
			$loanFilter = ' AND (T.directtransfer_is_loan IS NULL OR T.directtransfer_is_loan = \'0\' OR T.directtransfer_is_loan = 0) ';
		}
		$whereCondition = 'T.spieler_id = %d' . $loanFilter . ' ORDER BY T.datum DESC';
		$parameters = array($playerId);

		return self::getCompletedTransfers($websoccer, $db, $whereCondition, $parameters);
	}

	public static function getLastCompletedTransfers(WebSoccer $websoccer, DbConnection $db) {
		$whereCondition = '1=1 ORDER BY T.datum DESC';

		return self::getCompletedTransfers($websoccer, $db, $whereCondition, array());
	}

	/**
	 * Neueste Transfers (Feed): erweiterte Spalten, Pagination, externes WHERE (ohne ORDER BY).
	 *
	 * @param WebSoccer $websoccer
	 * @param DbConnection $db
	 * @param string $whereCondition inkl. ORDER BY
	 * @param array $parameters
	 * @param int $startIndex
	 * @param int $limit
	 * @return array
	 */
	public static function getCompletedTransfersForFeed(WebSoccer $websoccer, DbConnection $db, $whereCondition, $parameters, $startIndex = 0, $limit = 25) {
		if (class_exists('AdvancedTransferDataService')) {
			AdvancedTransferDataService::ensureTransferInstallmentLogSchema($db);
		}
		if (class_exists('YouthSolidarityDataService')) {
			YouthSolidarityDataService::ensureTransferSchema($db);
		}
		$transfers = array();

		$columns['T.id'] = 'transfer_id';
		$columns['T.datum'] = 'transfer_date';
		$columns['P.id'] = 'player_id';
		$columns['P.vorname'] = 'player_firstname';
		$columns['P.nachname'] = 'player_lastname';
		$columns['P.kunstname'] = 'player_pseudonym';
		$columns['P.picture'] = 'player_picture';
		$columns['P.position_main'] = 'player_position_main';
		$columns['P.position'] = 'player_position';
		$columns['P.nation'] = 'player_nationality';
		$columns['P.w_staerke'] = 'player_strength';
		$columns['P.marktwert'] = 'player_marketvalue';
		if (getConfig('players_aging') == 'birthday') {
			$columns['TIMESTAMPDIFF(YEAR,P.geburtstag,CURDATE())'] = 'player_age';
		} else {
			$columns['P.age'] = 'player_age';
		}

		$columns['SELLER.id'] = 'from_id';
		$columns['SELLER.name'] = 'from_name';
		$columns['SELLER.bild'] = 'from_picture';
		$columns['SELLER_L.name'] = 'from_league_name';
		$columns['SELLER_L.land'] = 'from_league_land';

		$columns['BUYER.id'] = 'to_id';
		$columns['BUYER.name'] = 'to_name';
		$columns['BUYER.bild'] = 'to_picture';
		$columns['BUYER_L.name'] = 'to_league_name';
		$columns['BUYER_L.land'] = 'to_league_land';

		$columns['T.directtransfer_amount'] = 'directtransfer_amount';
		$columns['T.installment_seasons'] = 'installment_seasons';
		$columns['T.installment_amount_per_season'] = 'installment_amount_per_season';
		$columns['T.installment_residual_amount'] = 'installment_residual_amount';
		$columns['T.transfer_youth_promotion'] = 'transfer_youth_promotion';
		$columns['T.transfer_youth_solidarity_amount'] = 'transfer_youth_solidarity_amount';
		$columns['T.directtransfer_is_loan'] = 'directtransfer_is_loan';
		$columns['T.directtransfer_loan_fee'] = 'directtransfer_loan_fee';
		$columns['T.directtransfer_loan_buy_option_price'] = 'directtransfer_loan_buy_option_price';
		$columns['T.directtransfer_loan_buy_obligation'] = 'directtransfer_loan_buy_obligation';
		$columns['T.directtransfer_loan_buy_obligation_price'] = 'directtransfer_loan_buy_obligation_price';

		$columns['EP1.id'] = 'exchangeplayer1_id';
		$columns['EP1.kunstname'] = 'exchangeplayer1_pseudonym';
		$columns['EP1.vorname'] = 'exchangeplayer1_firstname';
		$columns['EP1.nachname'] = 'exchangeplayer1_lastname';
		$columns['EP2.id'] = 'exchangeplayer2_id';
		$columns['EP2.kunstname'] = 'exchangeplayer2_pseudonym';
		$columns['EP2.vorname'] = 'exchangeplayer2_firstname';
		$columns['EP2.nachname'] = 'exchangeplayer2_lastname';

		$fromTable = 'transfer AS T';
		$fromTable .= ' INNER JOIN spieler AS P ON P.id = T.spieler_id';
		$fromTable .= ' INNER JOIN verein AS BUYER ON BUYER.id = T.buyer_club_id';
		$fromTable .= ' LEFT JOIN verein AS SELLER ON SELLER.id = T.seller_club_id';
		$fromTable .= ' LEFT JOIN liga AS BUYER_L ON BUYER_L.id = BUYER.liga_id';
		$fromTable .= ' LEFT JOIN liga AS SELLER_L ON SELLER_L.id = SELLER.liga_id';
		$fromTable .= ' LEFT JOIN spieler AS EP1 ON EP1.id = T.directtransfer_player1';
		$fromTable .= ' LEFT JOIN spieler AS EP2 ON EP2.id = T.directtransfer_player2';

		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters, $limit, $startIndex);
		while ($transfer = $result->fetch_array()) {
			$transfer['hand_money'] = 0;
			$transfer['amount'] = $transfer['directtransfer_amount'];
			if (!isset($transfer['installment_seasons']) || (int) $transfer['installment_seasons'] < 1) {
				$transfer['installment_seasons'] = 1;
			}
			if (!isset($transfer['directtransfer_is_loan'])) {
				$transfer['directtransfer_is_loan'] = '0';
			}
			$transfer['directtransfer_loan_fee'] = isset($transfer['directtransfer_loan_fee']) ? (int) $transfer['directtransfer_loan_fee'] : 0;
			$transfers[] = $transfer;
		}
		$result->free();

		return $transfers;
	}

	private static function getCompletedTransfers(WebSoccer $websoccer, DbConnection $db, $whereCondition, $parameters) {
		if (class_exists('AdvancedTransferDataService')) {
			AdvancedTransferDataService::ensureTransferInstallmentLogSchema($db);
		}
		if (class_exists('YouthSolidarityDataService')) {
			YouthSolidarityDataService::ensureTransferSchema($db);
		}
		$transfers = array();

		$columns['T.datum'] = 'transfer_date';

		$columns['P.id'] = 'player_id';
		$columns['P.vorname'] = 'player_firstname';
		$columns['P.nachname'] = 'player_lastname';

		$columns['SELLER.id'] = 'from_id';
		$columns['SELLER.name'] = 'from_name';

		$columns['BUYER.id'] = 'to_id';
		$columns['BUYER.name'] = 'to_name';

		$columns['T.directtransfer_amount'] = 'directtransfer_amount';
		$columns['T.installment_seasons'] = 'installment_seasons';
		$columns['T.installment_amount_per_season'] = 'installment_amount_per_season';
		$columns['T.installment_residual_amount'] = 'installment_residual_amount';
		$columns['T.transfer_youth_promotion'] = 'transfer_youth_promotion';
		$columns['T.transfer_youth_solidarity_amount'] = 'transfer_youth_solidarity_amount';
		$columns['T.directtransfer_is_loan'] = 'directtransfer_is_loan';
		$columns['T.directtransfer_loan_fee'] = 'directtransfer_loan_fee';
		$columns['T.directtransfer_loan_buy_option_price'] = 'directtransfer_loan_buy_option_price';
		$columns['T.directtransfer_loan_buy_obligation'] = 'directtransfer_loan_buy_obligation';
		$columns['T.directtransfer_loan_buy_obligation_price'] = 'directtransfer_loan_buy_obligation_price';

		$columns['EP1.id'] = 'exchangeplayer1_id';
		$columns['EP1.kunstname'] = 'exchangeplayer1_pseudonym';
		$columns['EP1.vorname'] = 'exchangeplayer1_firstname';
		$columns['EP1.nachname'] = 'exchangeplayer1_lastname';

		$columns['EP2.id'] = 'exchangeplayer2_id';
		$columns['EP2.kunstname'] = 'exchangeplayer2_pseudonym';
		$columns['EP2.vorname'] = 'exchangeplayer2_firstname';
		$columns['EP2.nachname'] = 'exchangeplayer2_lastname';

		$fromTable = 'transfer AS T';
		$fromTable .= ' INNER JOIN spieler AS P ON P.id = T.spieler_id';
		$fromTable .= ' INNER JOIN verein AS BUYER ON BUYER.id = T.buyer_club_id';
		$fromTable .= ' LEFT JOIN verein AS SELLER ON SELLER.id = T.seller_club_id';
		$fromTable .= ' LEFT JOIN spieler AS EP1 ON EP1.id = T.directtransfer_player1';
		$fromTable .= ' LEFT JOIN spieler AS EP2 ON EP2.id = T.directtransfer_player2';


		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters, 20);
		while ($transfer = $result->fetch_array()) {
			// provide column for handmoney due to backwards compatibility
			$transfer['hand_money'] = 0;
			$transfer['amount'] = $transfer['directtransfer_amount'];
			if (!isset($transfer['installment_seasons']) || (int) $transfer['installment_seasons'] < 1) {
				$transfer['installment_seasons'] = 1;
			}
			if (!isset($transfer['directtransfer_is_loan'])) {
				$transfer['directtransfer_is_loan'] = '0';
			}
			$transfer['directtransfer_loan_fee'] = isset($transfer['directtransfer_loan_fee']) ? (int) $transfer['directtransfer_loan_fee'] : 0;
			$transfer['directtransfer_loan_buy_option_price'] = isset($transfer['directtransfer_loan_buy_option_price']) ? (int) $transfer['directtransfer_loan_buy_option_price'] : 0;
			$transfer['directtransfer_loan_buy_obligation'] = isset($transfer['directtransfer_loan_buy_obligation']) ? (string) $transfer['directtransfer_loan_buy_obligation'] : '0';
			$transfer['directtransfer_loan_buy_obligation_price'] = isset($transfer['directtransfer_loan_buy_obligation_price'])
				? (int) $transfer['directtransfer_loan_buy_obligation_price'] : 0;
			$transfers[] = $transfer;
		}
		$result->free();

		return $transfers;
	}

	public static function movePlayersWithoutTeamToTransfermarket(WebSoccer $websoccer, DbConnection $db) {

		$fromTable = 'spieler';

		// Only clubless players: contracts at managed clubs are season-based and may reach 0 without
		// auto-release; NPC / managerless clubs keep their squad (see season-complete contract rules).
		$whereCondition = 'status = 1 AND (verein_id = 0 OR verein_id IS NULL) AND transfermarkt != \'1\'';

		$result = $db->querySelect('id', $fromTable, $whereCondition);
		while ($player = $result->fetch_array()) {
			if (class_exists('PlayerAuctionDataService') && PlayerAuctionDataService::isEnabled()) {
				$openAuction = PlayerAuctionDataService::getActiveAuctionForPlayer($websoccer, $db, (int) $player['id']);
				if ($openAuction) {
					continue;
				}
			}
			$transferStart = getNowAsTimestamp();
			$freeDays = max(1, (int) getConfig('transfermarket_freeagent_duration_days', (int) getConfig('transfermarket_duration_days')));
			$columns = array(
				'unsellable' => 0,
				'lending_fee' => 0,
				'lending_owner_id' => 0,
				'lending_matches' => 0,
				'transfermarkt' => '1',
				'transfer_start' => $transferStart,
				'transfer_ende' => $transferStart + 24 * 3600 * $freeDays,
				'transfer_mindestgebot' => 0,
				'verein_id' => '',
			);

			$db->queryUpdate($columns, $fromTable, 'id = %d', $player['id']);
		}

		$result->free();
	}

	/**
	 * Players at a club with expired contract (vertrag_spiele &lt; 1): if the club has a human manager,
	 * move to transfer list with min. bid 0 (free transfer pool). If the club has no manager, keep the
	 * squad and extend the contract by one season (NPC / vacant team).
	 * Does not apply to players currently out on loan (lending_owner_id &gt; 0).
	 */
	public static function releaseExpiredContractsFromManagedClubs(WebSoccer $websoccer, DbConnection $db) {

		$whereCondition = 'status = 1 AND vertrag_spiele < 1 AND verein_id > 0'
			. ' AND (lending_owner_id IS NULL OR lending_owner_id = 0)';

		$calendar=RmdCalendarContractService::installed($db);
		$columnsSel = array('id' => 'id', 'verein_id' => 'verein_id');
		$result = $db->querySelect($columnsSel, 'spieler', $whereCondition);
		while ($player = $result->fetch_array()) {
			$team = TeamsDataService::getTeamSummaryById($websoccer, $db, $player['verein_id']);
            if (LeagueVisibilityService::clubUnderProtection($db,(int)$player['verein_id'])) continue;
			$managed = isset($team['user_id']) && (int) $team['user_id'] > 0;

			if ($managed) {
				if (!empty($team['user_id'])) {
					UserInactivityDataService::increaseContractExtensionField($websoccer, $db, $team['user_id']);
				}
				$transferStart = getNowAsTimestamp();
				$freeDays = max(1, (int) getConfig('transfermarket_freeagent_duration_days', (int) getConfig('transfermarket_duration_days')));
				$upd = array(
					'unsellable' => 0,
					'lending_fee' => 0,
					'lending_owner_id' => 0,
					'lending_matches' => 0,
					'transfermarkt' => '1',
					'transfer_start' => $transferStart,
					'transfer_ende' => $transferStart + 24 * 3600 * $freeDays,
					'transfer_mindestgebot' => 0,
					'verein_id' => '',
				);
				if (class_exists('PlayersDataService')) {
					PlayersDataService::ensureLendingSeasonAckColumn($db);
					$upd['lending_season_ack'] = '0';
				}
				if ($calendar) $upd['rmd_contract_until']=null;
				$db->queryUpdate($upd, 'spieler', 'id = %d', $player['id']);
			} else {
				$db->queryUpdate(($calendar?['rmd_contract_until'=>null]:[])+array(
					'transfermarkt' => '0',
					'transfer_start' => '0',
					'transfer_ende' => '0',
					'vertrag_spiele' => '1',
					'verein_id' => $player['verein_id'],
				), 'spieler', 'id = %d', $player['id']);
			}
		}
		$result->free();
	}

	public static function executeOpenTransfers(WebSoccer $websoccer, DbConnection $db) {
		self::ensureBidLoanColumns($db);
		self::repairZeroSalaryContracts($db);

		// get ended auctions
		$columns['P.id'] = 'player_id';
		$columns['P.transfer_start'] = 'transfer_start';
		$columns['P.transfer_ende'] = 'transfer_end';
		$columns['P.vorname'] = 'first_name';
		$columns['P.nachname'] = 'last_name';
		$columns['P.kunstname'] = 'pseudonym';
		$columns['P.w_staerke'] = 'player_strength';
		$columns['P.marktwert'] = 'player_marketvalue';

		$columns['C.id'] = 'team_id';
		$columns['C.name'] = 'team_name';
		$columns['C.user_id'] = 'team_user_id';

		$fromTable = 'spieler AS P';
		$fromTable .= ' LEFT JOIN verein AS C ON C.id = P.verein_id';
		$fromTable .= ' LEFT JOIN liga AS L ON L.id = C.liga_id';

		$whereCondition = "P.transfermarkt = '1' AND P.status = '1' AND P.transfer_ende < %d AND COALESCE(P.lending_owner_id,0)=0"
			. " AND NOT EXISTS (SELECT 1 FROM player_loan_contract PLC WHERE PLC.player_id=P.id AND PLC.status='active')"
			. " AND (P.verein_id IS NULL OR P.verein_id = 0 OR (COALESCE(L.visibility_mode,'active') <> 'disabled' AND COALESCE(L.public_transfer_access,1) = 1))";
		$parameters = getNowAsTimestamp();

		// only handle 50 per time
		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters, 50);
		while ($player = $result->fetch_array()) {
			if (PlayerLoanTransferGuardService::isActivelyLoaned($db, (int) $player['player_id'])) {
				@$db->connection->query("UPDATE spieler SET transfermarkt='0',transfer_start=0,transfer_ende=0 WHERE id=" . (int) $player['player_id']);
				continue;
			}

			$bid = self::getHighestBidForPlayer($websoccer, $db, $player['player_id'], $player['transfer_start'], $player['transfer_end']);
			if (!isset($bid['bid_id'])) {
				self::extendDuration($websoccer, $db, $player['player_id']);
			} else {
				// Transfersperre wegen Minus/Finanzordnung: nur KÄUFE blockieren.
				// Der Verkäufer darf verkaufen (sonst kommt er nie aus dem Minus).
				$buyerTeamId = (int) ($bid['team_id'] ?? 0);
				if (class_exists('FederationFinanceOrderService')
					&& ($buyerTeamId > 0 && FederationFinanceOrderService::isInsolvencyAdminActive($db, $buyerTeamId))
				) {
					self::extendDuration($websoccer, $db, $player['player_id']);
					continue;
				}
				if (class_exists('FederationFFPService')
					&& ($buyerTeamId > 0 && FederationFFPService::isTransferBlocked($db, $buyerTeamId))
				) {
					self::extendDuration($websoccer, $db, $player['player_id']);
					continue;
				}
				if (class_exists('SportCourtDataService')
					&& ($buyerTeamId > 0 && SportCourtDataService::isTransferBlocked($db, $buyerTeamId))
				) {
					self::extendDuration($websoccer, $db, $player['player_id']);
					continue;
				}
				self::transferPlayer($websoccer, $db, $player, $bid);
			}
		}
		$result->free();


	}

	public static function getTransactionsBetweenUsers(WebSoccer $websoccer, DbConnection $db, $user1, $user2) {
		$columns = 'COUNT(*) AS number';
		$fromTable = 'transfer';
		$whereCondition = 'datum >= %d AND (seller_user_id = %d AND buyer_user_id = %d OR seller_user_id = %d AND buyer_user_id = %d)';

		$parameters = array(getNowAsTimestamp() - 30 * 3600 * 24, $user1, $user2, $user2, $user1);

		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters);
		$transactions = $result->fetch_array();
		$result->free();

		if (isset($transactions['number'])) {
			return $transactions['number'];
		}

		return 0;
	}

	public static function awardUserForTrades(WebSoccer $websoccer, DbConnection $db, $userId) {

		// count transactions of users
		$result = $db->querySelect('COUNT(*) AS hits','transfer',
				'buyer_user_id = %d OR seller_user_id = %d', array($userId, $userId));
		$transactions = $result->fetch_array();
		$result->free();

		if (!$transactions || !$transactions['hits']) {
			return;
		}

		BadgesDataService::awardBadgeIfApplicable($websoccer, $db, $userId, 'x_trades', $transactions['hits']);
	}

	private static function extendDuration($websoccer, $db, $playerId) {
		$fromTable = 'spieler';

		$columns['transfer_ende'] = getNowAsTimestamp() + 24 * 3600 * getConfig('transfermarket_duration_days');

		$whereCondition = 'id = %d';

		$db->queryUpdate($columns, $fromTable, $whereCondition, $playerId);
	}

	/**
	 * Anzeigename für Forum/Notifications: akzeptiert sowohl {@see PlayersDataService::getPlayerById}
	 * (player_pseudonym, …) als auch Rohzeilen aus executeOpenTransfers (pseudonym, first_name, …).
	 *
	 * @param array<string,mixed> $player
	 * @return string
	 */
	public static function resolveTransferPlayerDisplayName(array $player) {
		$pseudo = '';
		$first = '';
		$last = '';
		if (isset($player['player_pseudonym']) || isset($player['player_firstname'])) {
			$pseudo = trim((string) ($player['player_pseudonym'] ?? ''));
			$first = trim((string) ($player['player_firstname'] ?? ''));
			$last = trim((string) ($player['player_lastname'] ?? ''));
		} else {
			$pseudo = trim((string) ($player['pseudonym'] ?? ''));
			$first = trim((string) ($player['first_name'] ?? ''));
			$last = trim((string) ($player['last_name'] ?? ''));
		}
		$name = (strlen($pseudo) > 0) ? $pseudo : trim($first . ' ' . $last);
		$pid = (int) ($player['player_id'] ?? $player['id'] ?? 0);
		if ($name === '' && $pid > 0) {
			return 'Spieler #' . $pid;
		}
		return $name !== '' ? $name : 'Spieler';
	}

	private static function transferPlayer(WebSoccer $websoccer, DbConnection $db, $player, $bid) {

		$playerName = self::resolveTransferPlayerDisplayName($player);

		$chainSnapshot = null;
		$sellerClubIdForChain = (int) ($player['team_id'] ?? 0);
		$buyerClubIdForChain = (int) ($bid['team_id'] ?? 0);

		$isLoan = class_exists('AdvancedTransferDataService')
			? AdvancedTransferDataService::bidShouldExecuteAsLoan($bid, (int) ($bid['amount'] ?? 0), (int) ($player['team_id'] ?? 0))
			: (isset($bid['loan_enabled']) && (string) $bid['loan_enabled'] === '1');
		if (!$isLoan && $sellerClubIdForChain > 0 && $buyerClubIdForChain > 0 && $sellerClubIdForChain !== $buyerClubIdForChain) {
			$pidChain = (int) ($player['player_id'] ?? 0);
			if ($pidChain > 0) {
				$cr = $db->querySelect(
					'id,verein_id,marktwert,w_staerke,age,position_main',
					'spieler',
					'id = %d AND verein_id = %d',
					array($pidChain, $sellerClubIdForChain),
					1
				);
				$chainSnapshot = $cr ? $cr->fetch_array() : null;
				if ($cr) {
					$cr->free();
				}
			}
		}
		$youthSolidarityAmount = 0;
		$completionEventId = 0;
		$completionPayload = array();
		TransferCompletionService::begin($db);
		try {

		// resale bonus of previous contract applies now
		if ((int) $player['team_id'] > 0 && isset($bid['amount'])) {
			AdvancedTransferDataService::applyResaleBonusIfAny($websoccer, $db, (int) $player['player_id'], (int) $bid['amount'], (int) $player['team_id']);
			if (!$isLoan) {
				$youthSolidarityAmount = YouthSolidarityDataService::applyFirstTransferCompensation($websoccer, $db, (int) $player['player_id'], (int) $player['team_id'], (int) $bid['amount']);
				if (class_exists('FanclubReactionsService')) {
					FanclubReactionsService::triggerStarSale($websoccer, $db, (int) $player['team_id'], (int) $player['player_id'], (int) $bid['amount']);
				}
				if (!class_exists('VeteranImpactService')) {
					$vi = dirname(__FILE__) . '/VeteranImpactService.class.php';
					if (file_exists($vi)) {
						require_once($vi);
					}
				}
				if (class_exists('VeteranImpactService')) {
					try {
						VeteranImpactService::onPlayerLeftClub(
							$websoccer,
							$db,
							(int) $player['player_id'],
							(int) $player['team_id'],
							(int) $bid['amount'],
							$playerName,
							(int) $bid['team_id'],
							0
						);
					} catch (Throwable $e) {
						// fail open
					}
				}
			}
		}

		// transfer without fee
		if ($player['team_id'] < 1) {
			// debit hand money
			if ($bid['hand_money'] > 0) {
				BankAccountDataService::debitAmount($websoccer, $db, $bid['team_id'],
					$bid['hand_money'],
					'transfer_transaction_subject_handmoney',
					$playerName);
			}

		// debit / credit fee
		} else {
			if (!$isLoan) {
				$installments = isset($bid['installment_seasons']) ? max(1, min(5, (int) $bid['installment_seasons'])) : 1;
				if ($installments <= 1) {
					BankAccountDataService::debitAmount($websoccer, $db, $bid['team_id'],
						$bid['amount'],
						'transfer_transaction_subject_fee',
						$player['team_name'], (int) $player['player_id']);

					BankAccountDataService::creditAmount($websoccer, $db, $player['team_id'],
						$bid['amount'],
						'transfer_transaction_subject_fee',
						$bid['team_name'], (int) $player['player_id']);
				} else {
					AdvancedTransferDataService::createInstallmentPlan($websoccer, $db, (int) $player['player_id'], (int) $player['team_id'],
						(int) $bid['team_id'], (int) $bid['amount'], $installments);
				}
			}
		}

		$fromTable = 'spieler';

		// move and update player
		$columns['transfermarkt'] = 0;
		$columns['transfer_start'] = 0;
		$columns['transfer_ende'] = 0;
		$columns['verein_id'] = $bid['team_id'];

		$columns['vertrag_spiele'] = $bid['contract_matches'];
		$columns['vertrag_gehalt'] = max((int) ($bid['contract_salary'] ?? 0), self::minimumContractSalaryForPlayer($player));
		$columns['vertrag_torpraemie'] = $bid['contract_goalbonus'];
		$columns['vertrag_einsatzpraemie'] = isset($bid['contract_appearance_bonus']) ? $bid['contract_appearance_bonus'] : 0;
		$columns['vertrag_vorlagenpraemie'] = isset($bid['contract_assist_bonus']) ? $bid['contract_assist_bonus'] : 0;
		$columns['vertrag_zu_null_praemie'] = isset($bid['contract_clean_sheet_bonus']) ? $bid['contract_clean_sheet_bonus'] : 0;
		$columns['vertrag_titelpraemie'] = isset($bid['contract_title_bonus']) ? $bid['contract_title_bonus'] : 0;
		$columns['vertrag_ausstiegsklausel'] = isset($bid['contract_release_clause']) ? $bid['contract_release_clause'] : 0;
		if ($isLoan) {
			$columns['lending_owner_id'] = $player['team_id'];
			$columns['lending_fee'] = 0;
			if (class_exists('PlayersDataService')) {
				PlayersDataService::ensureLendingSeasonAckColumn($db);
				$columns['lending_season_ack'] = '0';
			}
		} else {
			// Clear lending_owner_id for direct transfers to prevent stale lending info
			$columns['lending_owner_id'] = 0;
		}

		$whereCondition = 'id = %d';
		$db->queryUpdate($columns, $fromTable, $whereCondition, $player['player_id']);
		if (!$isLoan && class_exists('PlayerTransferLockService')) {
			PlayerTransferLockService::applyAfterPermanentTransfer($db, (int) $player['player_id']);
		}

		if (class_exists('PlayerConfidenceService') && (int) $player['team_id'] > 0 && (int) $bid['team_id'] > 0) {
			PlayerConfidenceService::onTransferBetweenClubs($db, (int) $player['player_id'], (int) $player['team_id'], (int) $bid['team_id'], $isLoan);
		}

		// create/refresh active clauses of this player's new contract
		AdvancedTransferDataService::storeClausesForNewContract($websoccer, $db, (int) $player['player_id'], (int) $player['team_id'], array(
			'release_clause' => isset($bid['contract_release_clause']) ? (int) $bid['contract_release_clause'] : 0,
			'resale_bonus_pct' => isset($bid['resale_bonus_pct']) ? (int) $bid['resale_bonus_pct'] : 0,
			'performance_metric' => isset($bid['performance_metric']) ? $bid['performance_metric'] : '',
			'performance_target' => isset($bid['performance_target']) ? (int) $bid['performance_target'] : 0,
			'performance_bonus_amount' => isset($bid['performance_bonus_amount']) ? (int) $bid['performance_bonus_amount'] : 0,
		));
		if ($isLoan && (int) $player['team_id'] > 0) {
			AdvancedTransferDataService::createLoanContract($websoccer, $db, (int) $player['player_id'], (int) $player['team_id'], (int) $bid['team_id'], array(
				'loan_seasons' => isset($bid['loan_seasons']) ? (int) $bid['loan_seasons'] : 1,
				'loan_fee' => isset($bid['loan_fee']) ? (int) $bid['loan_fee'] : 0,
				'loan_salary_share_pct' => isset($bid['loan_salary_share_pct']) ? (int) $bid['loan_salary_share_pct'] : 0,
				'loan_min_play_pct' => isset($bid['loan_min_play_pct']) ? (int) $bid['loan_min_play_pct'] : 0,
				'loan_buy_option_price' => isset($bid['loan_buy_option_price']) ? (int) $bid['loan_buy_option_price'] : 0,
				'loan_buy_option_installment_seasons' => isset($bid['loan_buy_option_installment_seasons']) ? (int) $bid['loan_buy_option_installment_seasons'] : 1,
				'loan_buy_obligation' => isset($bid['loan_buy_obligation']) ? $bid['loan_buy_obligation'] : '0',
				'loan_buy_obligation_price' => isset($bid['loan_buy_obligation_price']) ? (int) $bid['loan_buy_obligation_price'] : 0,
				'loan_buy_obligation_installment_seasons' => isset($bid['loan_buy_obligation_installment_seasons']) ? (int) $bid['loan_buy_obligation_installment_seasons'] : 1,
			));
		}

		// create transfer log
		if (class_exists('AdvancedTransferDataService')) {
			AdvancedTransferDataService::ensureTransferInstallmentLogSchema($db);
		}
		$installmentSeasons = isset($bid['installment_seasons']) ? max(1, min(5, (int) $bid['installment_seasons'])) : 1;
		$installmentAmountPerSeason = 0;
		$installmentResidual = 0;
		if (!$isLoan && $installmentSeasons > 1 && (int) $bid['amount'] > 0) {
			$installmentAmountPerSeason = (int) floor(((int) $bid['amount']) / $installmentSeasons);
			$installmentResidual = (int) ((int) $bid['amount'] - ($installmentAmountPerSeason * $installmentSeasons));
		}
		$loanFee = 0;
		$buyOpt = 0;
		$buyOb = '0';
		$buyObPrice = 0;
		if ($isLoan) {
			$loanFee = isset($bid['loan_fee']) ? (int) $bid['loan_fee'] : 0;
			$buyOpt = isset($bid['loan_buy_option_price']) ? (int) $bid['loan_buy_option_price'] : 0;
			$buyOb = (isset($bid['loan_buy_obligation']) && (string) $bid['loan_buy_obligation'] === '1') ? '1' : '0';
			$buyObPrice = isset($bid['loan_buy_obligation_price']) ? (int) $bid['loan_buy_obligation_price'] : 0;
		}
		$logcolumns['spieler_id'] = $player['player_id'];
		$logcolumns['seller_user_id'] = $player['team_user_id'];
		$logcolumns['seller_club_id'] = $player['team_id'];
		$logcolumns['buyer_user_id'] = $bid['user_id'];
		$logcolumns['buyer_club_id'] = $bid['team_id'];
		$logcolumns['datum'] = getNowAsTimestamp();
		$logcolumns['directtransfer_amount'] = $bid['amount'];
		$logcolumns['installment_seasons'] = $installmentSeasons;
		$logcolumns['installment_amount_per_season'] = $installmentAmountPerSeason;
		$logcolumns['installment_residual_amount'] = $installmentResidual;
		$logcolumns['transfer_youth_solidarity_amount'] = (int) $youthSolidarityAmount;
		$logcolumns['directtransfer_is_loan'] = $isLoan ? '1' : '0';
		$logcolumns['directtransfer_loan_fee'] = $loanFee;
		$logcolumns['directtransfer_loan_buy_option_price'] = $buyOpt;
		$logcolumns['directtransfer_loan_buy_obligation'] = $buyOb;
		$logcolumns['directtransfer_loan_buy_obligation_price'] = $buyObPrice;

		$logTable = 'transfer';

		$db->queryInsert($logcolumns, $logTable);
		$transferId = (int) $db->getLastInsertedId();

		// notify user
		NotificationsDataService::createNotification($websoccer, $db, $bid['user_id'],
			'transfer_bid_notification_transfered', array('player' => $playerName), 'transfermarket', 'player', 'id=' . $player['player_id']);

		// delete old bids
		$db->queryDelete('transfer_angebot', 'spieler_id = %d', $player['player_id']);
		$completionPayload = array(
			'transfer_id' => $transferId,
			'player_id' => (int) $player['player_id'],
			'player_name' => $playerName,
			'seller_user_id' => (int) $player['team_user_id'],
			'seller_club_id' => (int) $player['team_id'],
			'buyer_user_id' => (int) $bid['user_id'],
			'buyer_club_id' => (int) $bid['team_id'],
			'amount' => isset($bid['amount']) ? (int) $bid['amount'] : 0,
			'is_loan' => $isLoan,
			'source' => 'transfer_market',
			'seller_team_name' => (string) (isset($player['team_name']) ? $player['team_name'] : ''),
			'buyer_team_name' => (string) (isset($bid['team_name']) ? $bid['team_name'] : ''),
			'publish_news' => true,
			'award_users' => true,
			'mark_social_accepted' => false,
			'publish_external_forum' => true,
			'loan_fee' => isset($bid['loan_fee']) ? (int) $bid['loan_fee'] : 0,
			'loan_buy_option_price' => isset($bid['loan_buy_option_price']) ? (int) $bid['loan_buy_option_price'] : 0,
			'loan_buy_obligation' => isset($bid['loan_buy_obligation']) ? (string) $bid['loan_buy_obligation'] : '0',
			'loan_buy_obligation_price' => isset($bid['loan_buy_obligation_price']) ? (int) $bid['loan_buy_obligation_price'] : 0,
			'loan_seasons' => isset($bid['loan_seasons']) ? (int) $bid['loan_seasons'] : 0,
			'loan_salary_share_pct' => isset($bid['loan_salary_share_pct']) ? (int) $bid['loan_salary_share_pct'] : 0,
			'loan_min_play_pct' => isset($bid['loan_min_play_pct']) ? (int) $bid['loan_min_play_pct'] : 0,
			'contract_release_clause' => isset($bid['contract_release_clause']) ? (int) $bid['contract_release_clause'] : 0,
			'resale_bonus_pct' => isset($bid['resale_bonus_pct']) ? (int) $bid['resale_bonus_pct'] : 0,
			'performance_metric' => isset($bid['performance_metric']) ? (string) $bid['performance_metric'] : '',
			'performance_target' => isset($bid['performance_target']) ? (int) $bid['performance_target'] : 0,
			'performance_bonus_amount' => isset($bid['performance_bonus_amount']) ? (int) $bid['performance_bonus_amount'] : 0,
			'installment_seasons' => isset($bid['installment_seasons']) ? max(1, min(5, (int) $bid['installment_seasons'])) : 1
		);
		$completionEventId = TransferCompletionService::storeRequired($db, $completionPayload);
		TransferCompletionService::commit($db);
		} catch (Throwable $e) {
			TransferCompletionService::rollback($db);
			throw $e;
		}
		TransferCompletionService::dispatchAfterCommit($websoccer, $db, $completionEventId, $completionPayload);

		if ($chainSnapshot && class_exists('AiTransferIntegrationService')) {
			try {
				AiTransferIntegrationService::onTransfermarketSaleCompleted(
					$websoccer,
					$db,
					$sellerClubIdForChain,
					$buyerClubIdForChain,
					(int) ($player['player_id'] ?? 0),
					$chainSnapshot
				);
			} catch (Throwable $e) {
				// fail open
			}
		}
	}

}
?>
