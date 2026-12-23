<?php
/******************************************************
 * Transfermarkt: Live-Feed „Neueste Transfers“ — Filter, Anreicherung, Pagination.
 ******************************************************/

class TransfermarketFeedService {

	const PER_PAGE = 25;
	const VIEW_LATEST = 'latest';
	const VIEW_RUMORS = 'rumors';
	const VIEW_RECORDS = 'records';

	/**
	 * @param WebSoccer $websoccer
	 * @return string latest|rumors|records
	 */
	public static function parseFeedViewFromRequest(WebSoccer $websoccer) {
		$view = trim((string) $websoccer->getRequestParameter('tf_view'));
		if ($view === self::VIEW_RUMORS || $view === self::VIEW_RECORDS) {
			return $view;
		}
		return self::VIEW_LATEST;
	}

	/**
	 * @param WebSoccer $websoccer
	 * @return array<string,mixed>
	 */
	public static function parseFeedFiltersFromRequest(WebSoccer $websoccer) {
		$country = trim((string) $websoccer->getRequestParameter('tf_country'));
		$leagueId = (int) $websoccer->getRequestParameter('tf_league');
		$clubId = (int) $websoccer->getRequestParameter('tf_club');
		$advancedOpen = trim((string) $websoccer->getRequestParameter('tf_adv')) === '1';

		$filters = array(
			'country' => $country,
			'league_id' => $leagueId > 0 ? $leagueId : 0,
			'club_id' => $clubId > 0 ? $clubId : 0,
			'advanced_open' => $advancedOpen,
		);
		$keyword = trim((string) $websoccer->getRequestParameter('f_keyword'));
		if ($keyword !== '') {
			$filters['keyword'] = substr($keyword, 0, 80);
		}
		$seasonCycleId = (int) $websoccer->getRequestParameter('tf_season');
		if ($seasonCycleId > 0) {
			$filters['season_cycle_id'] = $seasonCycleId;
		}
		$sort = trim((string) $websoccer->getRequestParameter('sort'));
		if (in_array($sort, array('new_desc', 'name_asc', 'marketvalue_desc', 'marketvalue_asc', 'strength_desc', 'age_asc'), true)) {
			$filters['sort'] = $sort;
		}

		$minS = PlayerRatingService::parsePublic($websoccer->getRequestParameter('tf_min_strength'));
		$maxS = PlayerRatingService::parsePublic($websoccer->getRequestParameter('tf_max_strength'));
		if ($minS > 0) {
			$filters['min_strength'] = $minS;
		}
		if ($maxS > 0) {
			$filters['max_strength'] = $maxS;
		}
		$minA = self::_intParam($websoccer, 'tf_min_age', 16, 50);
		$maxA = self::_intParam($websoccer, 'tf_max_age', 16, 50);
		if ($minA > 0) {
			$filters['min_age'] = $minA;
		}
		if ($maxA > 0) {
			$filters['max_age'] = $maxA;
		}
		$minMv = self::_intParam($websoccer, 'tf_min_marketvalue', 0, 2000000000);
		$maxMv = self::_intParam($websoccer, 'tf_max_marketvalue', 0, 2000000000);
		if ($maxMv < 1) {
			$maxMv = self::_intParam($websoccer, 'f_max_marketvalue', 0, 2000000000);
		}
		if ($minMv > 0) {
			$filters['min_marketvalue'] = $minMv;
		}
		if ($maxMv > 0) {
			$filters['max_marketvalue'] = $maxMv;
		}
		$quickMinStrength = PlayerRatingService::parsePublic($websoccer->getRequestParameter('f_min_strength'));
		$quickMaxAge = self::_intParam($websoccer, 'f_max_age', 16, 50);
		$quickMaxSalary = self::_intParam($websoccer, 'f_max_salary', 0, 2000000000);
		if ($quickMinStrength > 0) {
			$filters['min_strength'] = $quickMinStrength;
		}
		if ($quickMaxAge > 0) {
			$filters['max_age'] = $quickMaxAge;
		}
		if ($quickMaxSalary > 0) {
			$filters['max_salary'] = $quickMaxSalary;
		}

		$loanOnly = trim((string) $websoccer->getRequestParameter('tf_loan_only'));
		if ($loanOnly === '1') {
			$filters['loan_only'] = true;
		}
		$purchaseOnly = trim((string) $websoccer->getRequestParameter('tf_purchase_only'));
		if ($purchaseOnly === '1') {
			$filters['purchase_only'] = true;
		}

		return $filters;
	}

	/** @return array{options:array<int,array<string,mixed>>,selected_id:int} */
	public static function getSeasonArchive(DbConnection $db, array &$filters) {
		$options = array();
		$result = @$db->connection->query("SELECT id,name,start_date,planned_end_date,status FROM season_cycle WHERE start_date>0 ORDER BY start_date DESC,id DESC");
		if ($result) {
			while ($row = $result->fetch_assoc()) {
				$options[] = array(
					'id' => (int) $row['id'],
					'name' => trim((string) $row['name']) !== '' ? (string) $row['name'] : ('Saison ' . (int) $row['id']),
					'start_date' => (int) $row['start_date'],
					'end_date' => (int) $row['planned_end_date'],
					'status' => (string) $row['status'],
				);
			}
			$result->free();
		}
		$selectedId = isset($filters['season_cycle_id']) ? (int) $filters['season_cycle_id'] : 0;
		$selected = null;
		foreach ($options as $option) {
			if ($selectedId > 0 && (int) $option['id'] === $selectedId) {
				$selected = $option;
				break;
			}
			if ($selectedId < 1 && $selected === null && $option['status'] === 'active') {
				$selected = $option;
			}
		}
		if ($selected === null && count($options)) {
			$selected = $options[0];
		}
		if ($selected !== null) {
			$selectedId = (int) $selected['id'];
			$filters['season_cycle_id'] = $selectedId;
			$filters['season_start'] = (int) $selected['start_date'];
			$filters['season_end'] = (int) $selected['end_date'];
			foreach ($options as $option) {
				if ((int) $option['start_date'] > (int) $selected['start_date']) {
					$nextBoundary = (int) $option['start_date'] - 1;
					if ((int) $filters['season_end'] < 1 || $nextBoundary < (int) $filters['season_end']) {
						$filters['season_end'] = $nextBoundary;
					}
				}
			}
			$oldestStart = count($options) ? min(array_column($options, 'start_date')) : 0;
			if ((int) $selected['start_date'] === (int) $oldestStart) { $filters['season_start'] = 0; }
		}
		return array('options' => $options, 'selected_id' => $selectedId);
	}

	/**
	 * @param DbConnection $db
	 * @param array<string,mixed> $filters
	 * @return array<string,mixed>
	 */
	public static function getFilterUiOptions(DbConnection $db, array $filters) {
		$countries = array();
		if (class_exists('FanForumService')) {
			$countries = FanForumService::getBrowseCountries($db);
		}
		$leagues = array();
		$country = isset($filters['country']) ? trim((string) $filters['country']) : '';
		if (strlen($country) && class_exists('FanForumService')) {
			$leagues = FanForumService::getBrowseLeagues($db, $country);
		}
		$clubs = array();
		$leagueId = isset($filters['league_id']) ? (int) $filters['league_id'] : 0;
		if ($leagueId > 0 && class_exists('FanForumService')) {
			$clubs = FanForumService::getBrowseClubs($db, $leagueId);
		}
		return array(
			'countries' => $countries,
			'leagues' => $leagues,
			'clubs' => $clubs,
		);
	}

	/**
	 * @param DbConnection $db
	 * @param array<string,mixed> $filters
	 * @return int
	 */
	public static function countFeedTransfers(DbConnection $db, array $filters) {
		list($whereSql, $params) = self::_buildWhere($filters);
		$fromTable = self::_fromTableSql();
		$row = $db->querySelect('COUNT(T.id) AS cnt', $fromTable, $whereSql, $params, 1);
		$cnt = 0;
		if ($row && ($r = $row->fetch_array())) {
			$cnt = (int) $r['cnt'];
		}
		if ($row) {
			$row->free();
		}
		return $cnt;
	}

	/**
	 * @param WebSoccer $websoccer
	 * @param DbConnection $db
	 * @param array<string,mixed> $filters
	 * @param int $startIndex
	 * @param int $limit
	 * @return array<int,array<string,mixed>>
	 */
	public static function getFeedTransfers(WebSoccer $websoccer, DbConnection $db, array $filters, $startIndex, $limit) {
		list($whereSql, $params) = self::_buildWhere($filters);
		$whereSql .= ' ORDER BY ' . self::_orderSql($filters, false);
		$startIndex = max(0, (int) $startIndex);
		$limit = max(1, min(100, (int) $limit));

		$transfers = TransfermarketDataService::getCompletedTransfersForFeed(
			$websoccer,
			$db,
			$whereSql,
			$params,
			$startIndex,
			$limit
		);
		foreach ($transfers as $i => $t) {
			$transfers[$i] = self::enrichTransferRow($t);
		}
		return $transfers;
	}

	/**
	 * @param DbConnection $db
	 * @param array<string,mixed> $filters
	 * @return int
	 */
	public static function countRecordTransfers(DbConnection $db, array $filters) {
		list($whereSql, $params) = self::_buildRecordWhere($filters);
		$fromTable = self::_fromTableSql();
		$row = $db->querySelect('COUNT(T.id) AS cnt', $fromTable, $whereSql, $params, 1);
		$cnt = 0;
		if ($row && ($r = $row->fetch_array())) {
			$cnt = (int) $r['cnt'];
		}
		if ($row) {
			$row->free();
		}
		return $cnt;
	}

	/**
	 * @param WebSoccer $websoccer
	 * @param DbConnection $db
	 * @param array<string,mixed> $filters
	 * @param int $startIndex
	 * @param int $limit
	 * @return array<int,array<string,mixed>>
	 */
	public static function getRecordTransfers(WebSoccer $websoccer, DbConnection $db, array $filters, $startIndex, $limit) {
		list($whereSql, $params) = self::_buildRecordWhere($filters);
		$whereSql .= ' ORDER BY T.directtransfer_amount DESC, T.datum DESC';
		$startIndex = max(0, (int) $startIndex);
		$limit = max(1, min(100, (int) $limit));

		$transfers = TransfermarketDataService::getCompletedTransfersForFeed(
			$websoccer,
			$db,
			$whereSql,
			$params,
			$startIndex,
			$limit
		);
		foreach ($transfers as $i => $t) {
			$transfers[$i] = self::enrichTransferRow($t);
		}
		return $transfers;
	}

	/**
	 * @param array<string,mixed> $transfer
	 * @return array<string,mixed>
	 */
	public static function enrichTransferRow(array $transfer) {
		$nation = isset($transfer['player_nationality']) ? (string) $transfer['player_nationality'] : '';
		if (class_exists('PlayersDataService')) {
			$transfer['player_nationality_flag'] = PlayersDataService::getFlagFilename($nation);
		} else {
			$transfer['player_nationality_flag'] = $nation;
		}
		$transfer['player_display_name'] = self::_playerDisplayName($transfer);
		$transfer['is_loan'] = !empty($transfer['directtransfer_is_loan']) && (string) $transfer['directtransfer_is_loan'] !== '0';
		$transfer['is_auction'] = false;
		$transfer['fee_display'] = self::_feeDisplayAmount($transfer);
		if ($transfer['is_loan']) {
			$transfer['transfer_type'] = 'loan';
			$transfer['transfer_type_label'] = 'Leihe';
		} elseif ((int) $transfer['fee_display'] < 1) {
			$transfer['transfer_type'] = 'free';
			$transfer['transfer_type_label'] = 'Ablösefrei';
		} else {
			$transfer['transfer_type'] = 'buy';
			$transfer['transfer_type_label'] = 'Kauf';
		}
		$payloadJson = json_encode(self::_buildDetailPayload($transfer), JSON_UNESCAPED_UNICODE);
		$transfer['detail_json'] = $payloadJson;
		$transfer['detail_b64'] = base64_encode($payloadJson);
		return $transfer;
	}

	/**
	 * @param array<string,mixed> $transfer
	 * @return array<string,mixed>
	 */
	private static function _buildDetailPayload(array $transfer) {
		$ex1 = '';
		if (!empty($transfer['exchangeplayer1_id'])) {
			$ex1 = self::_exchangePlayerName($transfer, 1);
		}
		$ex2 = '';
		if (!empty($transfer['exchangeplayer2_id'])) {
			$ex2 = self::_exchangePlayerName($transfer, 2);
		}
		return array(
			'transfer_id' => (int) ($transfer['transfer_id'] ?? 0),
			'player_id' => (int) ($transfer['player_id'] ?? 0),
			'player_name' => self::_playerDisplayName($transfer),
			'player_strength' => (int) ($transfer['player_strength'] ?? 0),
			'player_age' => (int) ($transfer['player_age'] ?? 0),
			'player_position' => (string) ($transfer['player_position_main'] ?? $transfer['player_position'] ?? ''),
			'player_marketvalue' => (int) ($transfer['player_marketvalue'] ?? 0),
			'from_name' => (string) ($transfer['from_name'] ?? ''),
			'from_id' => (int) ($transfer['from_id'] ?? 0),
			'to_name' => (string) ($transfer['to_name'] ?? ''),
			'to_id' => (int) ($transfer['to_id'] ?? 0),
			'is_loan' => !empty($transfer['is_loan']),
			'is_youth' => !empty($transfer['transfer_youth_promotion']),
			'fee_display' => self::_feeDisplayAmount($transfer),
			'directtransfer_amount' => (int) ($transfer['directtransfer_amount'] ?? 0),
			'installment_seasons' => (int) ($transfer['installment_seasons'] ?? 1),
			'installment_amount_per_season' => (int) ($transfer['installment_amount_per_season'] ?? 0),
			'installment_residual_amount' => (int) ($transfer['installment_residual_amount'] ?? 0),
			'loan_fee' => (int) ($transfer['directtransfer_loan_fee'] ?? 0),
			'loan_buy_option' => (int) ($transfer['directtransfer_loan_buy_option_price'] ?? 0),
			'loan_buy_obligation' => !empty($transfer['directtransfer_loan_buy_obligation']),
			'loan_buy_obligation_price' => (int) ($transfer['directtransfer_loan_buy_obligation_price'] ?? 0),
			'youth_solidarity' => (int) ($transfer['transfer_youth_solidarity_amount'] ?? 0),
			'exchange1' => $ex1,
			'exchange2' => $ex2,
		);
	}

	/**
	 * @param array<string,mixed> $transfer
	 * @param int $n 1|2
	 * @return string
	 */
	private static function _exchangePlayerName(array $transfer, $n) {
		$pseudo = trim((string) ($transfer['exchangeplayer' . $n . '_pseudonym'] ?? ''));
		if (strlen($pseudo)) {
			return $pseudo;
		}
		return trim((string) ($transfer['exchangeplayer' . $n . '_firstname'] ?? '') . ' ' . (string) ($transfer['exchangeplayer' . $n . '_lastname'] ?? ''));
	}

	/**
	 * @param array<string,mixed> $filters
	 * @return array{0:string,1:array}
	 */
	private static function _buildWhere(array $filters) {
		$parts = array(
			'1=1',
			'COALESCE(T.reversed_at,0)=0',
			"COALESCE(BUYER_L.visibility_mode,'active') = 'active'",
			"(SELLER.id IS NULL OR COALESCE(SELLER_L.visibility_mode,'active') = 'active')",
			"(T.transfer_youth_promotion IS NULL OR T.transfer_youth_promotion = '')",
			'(SELLER.id IS NULL OR SELLER.id <> BUYER.id)',
			'(SELLER.id IS NULL OR COALESCE(SELLER.parent_club_id,SELLER.id) <> COALESCE(BUYER.parent_club_id,BUYER.id))',
		);
		$params = array();

		if (!empty($filters['transfer_id'])) {
			$parts[] = 'T.id = %d';
			$params[] = (int)$filters['transfer_id'];
		}
		$country = isset($filters['country']) ? trim((string) $filters['country']) : '';
		if (strlen($country)) {
			$parts[] = '(SELLER_L.land = \'%s\' OR BUYER_L.land = \'%s\')';
			$params[] = $country;
			$params[] = $country;
		}
		$leagueId = isset($filters['league_id']) ? (int) $filters['league_id'] : 0;
		if ($leagueId > 0) {
			$parts[] = '(SELLER.liga_id = %d OR BUYER.liga_id = %d)';
			$params[] = $leagueId;
			$params[] = $leagueId;
		}
		$clubId = isset($filters['club_id']) ? (int) $filters['club_id'] : 0;
		if ($clubId > 0) {
			$parts[] = '(SELLER.id = %d OR BUYER.id = %d)';
			$params[] = $clubId;
			$params[] = $clubId;
		}
		if (!empty($filters['keyword'])) {
			$parts[] = "(P.vorname LIKE '%%%s%%' OR P.nachname LIKE '%%%s%%' OR P.kunstname LIKE '%%%s%%' OR P.nation LIKE '%%%s%%' OR SELLER.name LIKE '%%%s%%' OR BUYER.name LIKE '%%%s%%' OR SELLER_L.land LIKE '%%%s%%' OR BUYER_L.land LIKE '%%%s%%')";
			for ($i = 0; $i < 8; $i++) {
				$params[] = (string) $filters['keyword'];
			}
		}
		if (!empty($filters['season_start'])) {
			$parts[] = 'T.datum >= %d';
			$params[] = (int) $filters['season_start'];
		}
		if (!empty($filters['season_end'])) {
			$parts[] = 'T.datum <= %d';
			$params[] = (int) $filters['season_end'];
		}
		if (!empty($filters['loan_only'])) {
			$parts[] = '(T.directtransfer_is_loan = \'1\' OR T.directtransfer_is_loan = 1)';
		}
		if (!empty($filters['purchase_only'])) {
			$parts[] = '(T.directtransfer_is_loan IS NULL OR T.directtransfer_is_loan = \'0\' OR T.directtransfer_is_loan = 0)';
		}
		if (isset($filters['min_strength'])) {
			$parts[] = 'P.w_staerke >= %f';
			$params[] = PlayerRatingService::filterBoundary($filters['min_strength'],false);
		}
		if (isset($filters['max_strength'])) {
			$parts[] = 'P.w_staerke < %f';
			$params[] = PlayerRatingService::filterBoundary($filters['max_strength'],true);
		}
		$ageCol = self::_ageSqlColumn('P');
		if (isset($filters['min_age'])) {
			$parts[] = $ageCol . ' >= %d';
			$params[] = (int) $filters['min_age'];
		}
		if (isset($filters['max_age'])) {
			$parts[] = $ageCol . ' <= %d';
			$params[] = (int) $filters['max_age'];
		}
		if (isset($filters['min_marketvalue'])) {
			$parts[] = 'P.marktwert >= %d';
			$params[] = (int) $filters['min_marketvalue'];
		}
		if (isset($filters['max_marketvalue'])) {
			$parts[] = 'P.marktwert <= %d';
			$params[] = (int) $filters['max_marketvalue'];
		}
		if (isset($filters['max_salary'])) {
			$parts[] = 'P.vertrag_gehalt <= %d';
			$params[] = (int) $filters['max_salary'];
		}

		return array(implode(' AND ', $parts), $params);
	}

	/**
	 * @param array<string,mixed> $filters
	 * @return array{0:string,1:array}
	 */
	private static function _buildRecordWhere(array $filters) {
		list($whereSql, $params) = self::_buildWhere($filters);
		$parts = array($whereSql);
		$parts[] = '(T.transfer_youth_promotion IS NULL OR T.transfer_youth_promotion = \'\')';
		$parts[] = '(T.directtransfer_is_loan IS NULL OR T.directtransfer_is_loan = \'0\' OR T.directtransfer_is_loan = 0)';
		$parts[] = 'T.directtransfer_amount > 0';
		return array(implode(' AND ', $parts), $params);
	}

	/**
	 * @param string $alias
	 * @return string
	 */
	private static function _ageSqlColumn($alias) {
		if (getConfig('players_aging') == 'birthday') {
			return 'TIMESTAMPDIFF(YEAR,' . $alias . '.geburtstag,CURDATE())';
		}
		return $alias . '.age';
	}

	/**
	 * @return string
	 */
	private static function _fromTableSql() {
		return 'transfer AS T'
			. ' INNER JOIN spieler AS P ON P.id = T.spieler_id'
			. ' INNER JOIN verein AS BUYER ON BUYER.id = T.buyer_club_id'
			. ' LEFT JOIN verein AS SELLER ON SELLER.id = T.seller_club_id'
			. ' LEFT JOIN liga AS BUYER_L ON BUYER_L.id = BUYER.liga_id'
			. ' LEFT JOIN liga AS SELLER_L ON SELLER_L.id = SELLER.liga_id';
	}

	private static function _orderSql(array $filters, $records) {
		if ($records) {
			return 'T.directtransfer_amount DESC, T.datum DESC';
		}
		switch ((string) ($filters['sort'] ?? 'new_desc')) {
			case 'name_asc': return 'P.nachname ASC, P.vorname ASC, T.datum DESC';
			case 'marketvalue_desc': return 'P.marktwert DESC, T.datum DESC';
			case 'marketvalue_asc': return 'P.marktwert ASC, T.datum DESC';
			case 'strength_desc': return 'P.w_staerke DESC, T.datum DESC, T.id DESC';
			case 'age_asc': return self::_ageSqlColumn('P') . ' ASC, T.datum DESC';
			default: return 'T.datum DESC, T.id DESC';
		}
	}

	/**
	 * @param WebSoccer $websoccer
	 * @param string $name
	 * @param int $min
	 * @param int $max
	 * @return int
	 */
	private static function _intParam(WebSoccer $websoccer, $name, $min, $max) {
		$raw = $websoccer->getRequestParameter($name);
		if ($raw === null || $raw === '') {
			return 0;
		}
		$digits = preg_replace('/\D+/', '', (string) $raw);
		if ($digits === '') {
			return 0;
		}
		$v = (int) $digits;
		if ($v < $min) {
			$v = $min;
		}
		if ($max > 0 && $v > $max) {
			$v = $max;
		}
		return $v;
	}

	/**
	 * @param array<string,mixed> $transfer
	 * @return string
	 */
	private static function _playerDisplayName(array $transfer) {
		$pseudo = isset($transfer['player_pseudonym']) ? trim((string) $transfer['player_pseudonym']) : '';
		if (strlen($pseudo)) {
			return $pseudo;
		}
		return trim((string) ($transfer['player_firstname'] ?? '') . ' ' . (string) ($transfer['player_lastname'] ?? ''));
	}

	/**
	 * @param array<string,mixed> $transfer
	 * @return int
	 */
	private static function _feeDisplayAmount(array $transfer) {
		if (!empty($transfer['transfer_youth_promotion'])) {
			return 0;
		}
		$isLoan = !empty($transfer['directtransfer_is_loan']) && (string) $transfer['directtransfer_is_loan'] !== '0';
		if ($isLoan) {
			return isset($transfer['directtransfer_loan_fee']) ? (int) $transfer['directtransfer_loan_fee'] : 0;
		}
		$amt = isset($transfer['directtransfer_amount']) ? (int) $transfer['directtransfer_amount'] : 0;
		if ($amt > 0) {
			return $amt;
		}
		return isset($transfer['amount']) ? (int) $transfer['amount'] : 0;
	}
}
