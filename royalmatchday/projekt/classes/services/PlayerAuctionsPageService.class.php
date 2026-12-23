<?php
/**
 * Spieler-Auktionen: Übersichtsseite (Karten-UI, Filter, Statistiken, Feed).
 */
class PlayerAuctionsPageService {

	const TAB_RUNNING = 'running';
	const TAB_MY_BIDS = 'mybids';
	const TAB_POPULAR = 'popular';
	const TAB_ENDING = 'ending';
	const TAB_TOP = 'top';
	const TAB_WON = 'won';

	/**
	 * @param WebSoccer $websoccer
	 * @param DbConnection $db
	 * @param I18n $i18n
	 * @return array<string,mixed>
	 */
	public static function buildPageData(WebSoccer $websoccer, DbConnection $db, I18n $i18n) {
		PlayerAuctionDataService::activateScheduledAuctions($websoccer, $db);

		$teamId = (int) $websoccer->getUser()->getClubId($websoccer, $db);
		$userId = (int) $websoccer->getUser()->id;
		$now = (int) getNowAsTimestamp();
		$tab = self::_parseTab($websoccer);
		$filters = self::_parseFilters($websoccer);
		$sort = self::_parseSort($websoccer);

		$raw = self::_loadAuctionRows($db, $now);
		$bidCounts = self::_loadBidCounts($db, $raw);
		$myAuctionIds = self::_loadMyAuctionIds($db, $userId);

		$enriched = array();
		foreach ($raw as $row) {
			$enriched[] = self::_enrichAuction($websoccer, $db, $row, $teamId, $userId, $bidCounts, isset($myAuctionIds[(int) $row['id']]));
		}

		$stats = self::_buildStats($enriched, $myAuctionIds, $userId, $teamId, $now);
		$highlight = self::_pickHighlight($enriched, $now);
		$stageAuctions = self::_pickStageAuctions($enriched, $now);
		$filtered = self::_applyTabFilter($enriched, $tab, $userId, $teamId, $now);
		$filtered = self::_applyFieldFilters($filtered, $filters);
		$filtered = self::_sortAuctions($filtered, $sort, $tab, $now);

		$pageSize = 10;
		$totalItems = count($filtered);
		$totalPages = max(1, (int) ceil($totalItems / $pageSize));
		$page = max(1, (int) $websoccer->getRequestParameter('pa_page'));
		$page = min($page, $totalPages);
		$filtered = array_slice($filtered, ($page - 1) * $pageSize, $pageSize);

		$myBidAuctions = array();
		foreach ($enriched as $a) {
			if (!empty($a['user_has_bid'])) {
				$myBidAuctions[] = $a;
			}
		}
		usort($myBidAuctions, function ($a, $b) {
			return ((int) ($b['end_ts'] ?? 0)) <=> ((int) ($a['end_ts'] ?? 0));
		});

		return array(
			'pa_tab' => $tab,
			'pa_filters' => $filters,
			'pa_sort' => $sort,
			'pa_stats' => $stats,
			'pa_highlight' => $highlight,
			'pa_stage_auctions' => $stageAuctions,
			'pa_auctions' => $filtered,
			'pa_pagination' => array(
				'page' => $page,
				'pages' => $totalPages,
				'total' => $totalItems,
				'per_page' => $pageSize,
			),
			'pa_my_bids' => array_slice($myBidAuctions, 0, 6),
			'pa_filter_options' => self::_buildFilterOptions($db, $enriched),
			'pa_live_feed' => self::buildLiveFeed($db, $i18n, 14),
			'filter' => isset($filters['legacy']) ? $filters['legacy'] : '',
		);
	}

	/**
	 * @param DbConnection $db
	 * @param I18n $i18n
	 * @param int $limit
	 * @return array<int,array<string,mixed>>
	 */
	public static function buildLiveFeed(DbConnection $db, I18n $i18n, $limit = 12) {
		$limit = max(1, min(30, (int) $limit));
		$sql = 'SELECT B.amount, B.created_ts, B.auction_id, B.team_id,'
			. ' P.vorname AS player_fn, P.nachname AS player_ln, P.kunstname AS player_kn,'
			. ' IFNULL(V.name, \'\') AS team_name, IFNULL(V.bild, \'\') AS team_logo,'
			. ' A.end_ts, A.status'
			. ' FROM player_auction_bid AS B'
			. ' INNER JOIN player_auction AS A ON A.id = B.auction_id'
			. ' INNER JOIN spieler AS P ON P.id = A.player_id'
			. ' LEFT JOIN verein AS V ON V.id = B.team_id'
			. ' ORDER BY B.id DESC'
			. ' LIMIT ' . $limit;
		$res = $db->executeQuery($sql);
		$items = array();
		$now = (int) getNowAsTimestamp();
		while ($row = $res->fetch_array()) {
			$name = trim((string) ($row['player_kn'] ?? ''));
			if ($name === '') {
				$name = trim((string) ($row['player_fn'] ?? '') . ' ' . (string) ($row['player_ln'] ?? ''));
			}
			$team = trim((string) ($row['team_name'] ?? ''));
			$amount = (int) ($row['amount'] ?? 0);
			$endTs = (int) ($row['end_ts'] ?? 0);
			$secs = $endTs > $now ? ($endTs - $now) : 0;
			$text = $i18n->getMessage('player_auction_feed_new_bid', array($name, number_format($amount, 0, ',', ' '), $team));
			if ($secs > 0 && $secs <= 300 && in_array((string) ($row['status'] ?? ''), array('active', 'paused'), true)) {
				$text = $i18n->getMessage('player_auction_feed_ending_soon', array($name, max(1, (int) ceil($secs / 60))));
			}
			$items[] = array(
				'text' => $text,
				'team_logo' => (string) ($row['team_logo'] ?? ''),
				'auction_id' => (int) ($row['auction_id'] ?? 0),
				'ts' => (int) ($row['created_ts'] ?? 0),
			);
		}
		$res->free();
		return $items;
	}

	/**
	 * @param DbConnection $db
	 * @param int $now
	 * @return array<int,array<string,mixed>>
	 */
	private static function _loadAuctionRows(DbConnection $db, $now) {
		$ageCol = (getConfig('players_aging') == 'birthday')
			? 'TIMESTAMPDIFF(YEAR,P.geburtstag,CURDATE())'
			: 'P.age';
		$psCols = self::_spielerPlaystyleSelectSql($db);
		$auctionPictureSql = PlayerAuctionDataService::hasPictureColumn($db) ? 'A.picture' : "''";
		$sql = 'SELECT A.*, ' . $auctionPictureSql . ' AS auction_picture,'
			. ' P.vorname AS player_fn, P.nachname AS player_ln, P.kunstname AS player_kn, P.id AS player_pk,'
			. ' P.w_staerke, P.w_technik, P.w_frische, P.w_kondition, P.w_zufriedenheit,'
			. ' P.position, P.position_main, P.position_second, P.position_third,'
			. ' P.marktwert, P.picture, P.nation, P.verein_id, P.status AS player_status,'
			. $psCols
			. ' ' . $ageCol . ' AS player_age,'
			. ' IFNULL(V.name, \'\') AS seller_team_name, IFNULL(V.bild, \'\') AS seller_team_logo,'
			. ' IFNULL(L.id, 0) AS league_id, IFNULL(L.name, \'\') AS league_name'
			. ' FROM player_auction AS A'
			. ' INNER JOIN spieler AS P ON P.id = A.player_id'
			. ' LEFT JOIN verein AS V ON V.id = P.verein_id'
			. ' LEFT JOIN liga AS L ON L.id = V.liga_id'
			. ' WHERE A.status IN (\'active\',\'scheduled\',\'paused\',\'processed\')'
			. ' AND P.status IN (\'1\', \'2\', \'0\')'
			. ' AND ('
			. '(A.status IN (\'active\', \'paused\') AND A.end_ts > ' . (int) $now . ')'
			. ' OR (A.status = \'scheduled\' AND A.end_ts > ' . (int) $now . ')'
			. ' OR (A.status = \'processed\' AND A.processed_ts > ' . (int) ($now - 86400 * 14) . ')'
			. ')'
			. ' ORDER BY A.end_ts ASC, A.id ASC';
		$res = $db->executeQuery($sql);
		$rows = array();
		while ($row = $res->fetch_array()) {
			$rows[] = $row;
		}
		$res->free();
		return $rows;
	}

	/**
	 * @param array<int,array<string,mixed>> $rows
	 * @return array<int,int>
	 */
	private static function _loadBidCounts(DbConnection $db, array $rows) {
		$ids = array();
		foreach ($rows as $row) {
			$ids[] = (int) ($row['id'] ?? 0);
		}
		$ids = array_values(array_filter(array_unique($ids)));
		if (!count($ids)) {
			return array();
		}
		$sql = 'SELECT auction_id, COUNT(*) AS c FROM player_auction_bid WHERE auction_id IN (' . implode(',', $ids) . ') GROUP BY auction_id';
		$res = $db->executeQuery($sql);
		$map = array();
		while ($row = $res->fetch_array()) {
			$map[(int) ($row['auction_id'] ?? 0)] = (int) ($row['c'] ?? 0);
		}
		$res->free();
		return $map;
	}

	/**
	 * @return array<int,bool>
	 */
	private static function _loadMyAuctionIds(DbConnection $db, $userId) {
		$map = array();
		if ($userId < 1) {
			return $map;
		}
		$res = $db->querySelect('DISTINCT auction_id', 'player_auction_bid', 'user_id = %d', $userId);
		while ($row = $res->fetch_array()) {
			$map[(int) ($row['auction_id'] ?? 0)] = true;
		}
		$res->free();
		return $map;
	}

	/**
	 * @param array<string,mixed> $row
	 * @param array<int,int> $bidCounts
	 */
	private static function _enrichAuction(WebSoccer $websoccer, DbConnection $db, array $row, $teamId, $userId, array $bidCounts, $userHasBid) {
		$aid = (int) ($row['id'] ?? 0);
		$row['high_amount'] = PlayerAuctionDataService::getCurrentHighAmount($websoccer, $db, $aid);
		$row['bid_count'] = isset($bidCounts[$aid]) ? (int) $bidCounts[$aid] : 0;
		$lead = PlayerAuctionDataService::getLeadingBidderTeamDisplay($websoccer, $db, $row);
		$row['leading_team_id'] = (int) $lead['team_id'];
		$row['leading_team_name'] = (string) $lead['team_name'];
		$row['leading_team_logo'] = '';
		if ($row['leading_team_id'] > 0) {
			$t = TeamsDataService::getTeamSummaryById($websoccer, $db, $row['leading_team_id']);
			$row['leading_team_logo'] = isset($t['team_picture']) ? (string) $t['team_picture'] : '';
		}
		$row['user_is_leading'] = ($row['leading_team_id'] > 0 && $row['leading_team_id'] === $teamId);
		$row['user_has_bid'] = (bool) $userHasBid;
		$row['auction_type'] = PlayerAuctionDataService::getAuctionType($row);
		$row['undercover_visibility'] = PlayerAuctionDataService::getUndercoverVisibility($row);
		$row['player_display_name'] = self::_playerDisplayName($row);
		$endTs = (int) ($row['end_ts'] ?? 0);
		$startTs = (int) ($row['start_ts'] ?? 0);
		$row['end_ts_formatted'] = $endTs > 0 ? $websoccer->getFormattedDatetime($endTs) : '';
		$row['start_ts_formatted'] = $startTs > 0 ? $websoccer->getFormattedDatetime($startTs) : '';
		$row['countdown'] = self::_countdownMeta($row, (int) getNowAsTimestamp());
		$row['is_top_player'] = ((int) ($row['w_staerke'] ?? 0)) >= 75;
		$row['playstyle_labels'] = self::_playstyleLabels($row);
		$row['card_player'] = self::_buildCardPlayer($row);
		$visibility = $row['undercover_visibility'];
		if (!empty($visibility['is_undercover'])) {
			$row['card_player']['strength_range'] = max(1, (int) $row['card_player']['strength'] - 3) . '–' . min(99, (int) $row['card_player']['strength'] + 3);
			$row['card_player']['age_range'] = max(16, (int) $row['card_player']['age'] - 2) . '–' . ((int) $row['card_player']['age'] + 2);
			if (empty($visibility['player'])) {
				$row['player_display_name'] = 'Undercover-Spieler';
				$row['card_player']['picture'] = '';
				$row['card_player']['firstname'] = '?';
				$row['card_player']['lastname'] = '?';
				$row['playstyle_labels'] = array();
			}
			if (empty($visibility['nation'])) {
				$row['card_player']['nationality'] = '?';
				$row['card_player']['player_nationality_filename'] = '';
			}
			if (empty($visibility['club'])) {
				$row['card_player']['team_id'] = 0;
				$row['card_player']['team_name'] = 'Verein verdeckt';
				$row['card_player']['team_logo'] = '';
			}
			if (empty($visibility['strength'])) {
				$row['card_player']['strength_hidden'] = true;
				$row['card_player']['strength'] = 0;
				$row['card_player']['marketvalue'] = 0;
				$row['card_player']['card_stats'] = array();
				$row['is_top_player'] = false;
			}
		}
		if ($userHasBid) {
			$mb = $db->querySelect('amount', 'player_auction_bid', 'auction_id = %d AND user_id = %d ORDER BY id DESC', array($aid, $userId), 1);
			$mr = $mb->fetch_array();
			$mb->free();
			$row['my_last_amount'] = isset($mr['amount']) ? (int) $mr['amount'] : 0;
		} else {
			$row['my_last_amount'] = 0;
		}
		return $row;
	}

	/**
	 * @param array<string,mixed> $row
	 */
	private static function _playerDisplayName(array $row) {
		$kn = trim((string) ($row['player_kn'] ?? ''));
		if ($kn !== '') {
			return $kn;
		}
		return trim((string) ($row['player_fn'] ?? '') . ' ' . (string) ($row['player_ln'] ?? ''));
	}

	/**
	 * @param array<string,mixed> $row
	 * @return array<string,mixed>
	 */
	private static function _buildCardPlayer(array $row) {
		$player = array(
			'id' => (int) ($row['player_pk'] ?? 0),
			'firstname' => (string) ($row['player_fn'] ?? ''),
			'lastname' => (string) ($row['player_ln'] ?? ''),
			'pseudonym' => (string) ($row['player_kn'] ?? ''),
			'picture' => trim((string) ($row['auction_picture'] ?? '')) !== '' ? (string) $row['auction_picture'] : (string) ($row['picture'] ?? ''),
			'picture_folder' => trim((string) ($row['auction_picture'] ?? '')) !== '' ? 'player_auction' : 'player',
			'strength' => (int) ($row['w_staerke'] ?? 0),
			'strength_technique' => (int) ($row['w_technik'] ?? 0),
			'strength_freshness' => (int) ($row['w_frische'] ?? 0),
			'strength_stamina' => (int) ($row['w_kondition'] ?? 0),
			'strength_satisfaction' => (int) ($row['w_zufriedenheit'] ?? 0),
			'position' => (string) ($row['position'] ?? ''),
			'position_main' => (string) ($row['position_main'] ?? ''),
			'position_second' => (string) ($row['position_second'] ?? ''),
			'position_third' => (string) ($row['position_third'] ?? ''),
			'marketvalue' => (int) ($row['marktwert'] ?? 0),
			'age' => (int) ($row['player_age'] ?? 0),
			'nationality' => (string) ($row['nation'] ?? ''),
			'team_id' => (int) ($row['verein_id'] ?? 0),
			'team_name' => (string) ($row['seller_team_name'] ?? ''),
			'team_logo' => (string) ($row['seller_team_logo'] ?? ''),
		);
		if (class_exists('TransfermarketPresentationService')) {
			$player['card_stats'] = TransfermarketPresentationService::computeCardStats($player);
			$player['card_tier'] = TransfermarketPresentationService::computeQualityTier($player);
		}
		if (class_exists('PlayersDataService')) {
			$player['player_nationality_filename'] = PlayersDataService::getFlagFilename($player['nationality']);
		} else {
			$player['player_nationality_filename'] = '';
		}
		return $player;
	}

	/**
	 * @param array<string,mixed> $row
	 * @return array<int,string>
	 */
	private static function _playstyleLabels(array $row) {
		if (!class_exists('PlayerPlayingStyleService') || !PlayerPlayingStyleService::isEnabled()) {
			return array();
		}
		$ids = PlayerPlayingStyleService::fromDbRow($row);
		return PlayerPlayingStyleService::labelsForIds($ids);
	}

	/**
	 * @param array<string,mixed> $row auction row (status, start_ts, end_ts)
	 * @param int|null $now
	 * @return array<string,mixed>
	 */
	public static function buildCountdownMeta(array $row, $now = null) {
		if ($now === null) {
			$now = (int) getNowAsTimestamp();
		}
		return self::_countdownMeta($row, (int) $now);
	}

	/**
	 * @param array<string,mixed> $row
	 * @return array<string,mixed>
	 */
	private static function _countdownMeta(array $row, $now) {
		$status = (string) ($row['status'] ?? '');
		$target = (int) ($row['end_ts'] ?? 0);
		$scheduled = false;
		if ($status === 'scheduled') {
			$target = (int) ($row['start_ts'] ?? 0);
			$scheduled = true;
		}
		$secs = max(0, $target - $now);
		$h = (int) floor($secs / 3600);
		$m = (int) floor(($secs % 3600) / 60);
		$s = (int) ($secs % 60);
		$urgency = 'normal';
		if (!$scheduled && $status === 'active') {
			if ($secs < 60) {
				$urgency = 'critical';
			} elseif ($secs < 600) {
				$urgency = 'urgent';
			} elseif ($secs < 3600) {
				$urgency = 'warn';
			} elseif ($secs < 86400) {
				$urgency = 'gold';
			}
		}
		return array(
			'seconds' => $secs,
			'hours' => $h,
			'minutes' => $m,
			'secs' => $s,
			'label' => sprintf('%02d:%02d:%02d', $h, $m, $s),
			'urgency' => $urgency,
			'scheduled' => $scheduled,
			'target_ts' => $target,
			'end_ts' => (int) ($row['end_ts'] ?? 0),
		);
	}

	/**
	 * @param array<int,array<string,mixed>> $auctions
	 * @param array<int,bool> $myAuctionIds
	 */
	private static function _buildStats(array $auctions, array $myAuctionIds, $userId, $teamId, $now) {
		$dayStart = (int) strtotime(date('Y-m-d 00:00:00', $now));
		$dayEnd = (int) strtotime(date('Y-m-d 23:59:59', $now));
		$active = 0;
		$endingToday = 0;
		$won = 0;
		$nextStart = 0;
		foreach ($auctions as $a) {
			$st = (string) ($a['status'] ?? '');
			if (in_array($st, array('active', 'paused'), true) && (int) ($a['end_ts'] ?? 0) > $now) {
				$active++;
				$ets = (int) ($a['end_ts'] ?? 0);
				if ($ets >= $dayStart && $ets <= $dayEnd) {
					$endingToday++;
				}
			}
			if ($st === 'scheduled') {
				$sts = (int) ($a['start_ts'] ?? 0);
				if ($sts > $now && ($nextStart < 1 || $sts < $nextStart)) {
					$nextStart = $sts;
				}
			}
			if ($st === 'processed' && (int) ($a['winner_user_id'] ?? 0) === $userId && (int) ($a['winner_team_id'] ?? 0) === $teamId) {
				$won++;
			}
		}
		return array(
			'active' => $active,
			'ending_today' => $endingToday,
			'my_bids' => count($myAuctionIds),
			'won' => $won,
			'next_start_ts' => $nextStart,
			'next_start_seconds' => $nextStart > $now ? ($nextStart - $now) : 0,
		);
	}

	/**
	 * @param array<int,array<string,mixed>> $auctions
	 */
	private static function _pickHighlight(array $auctions, $now) {
		$candidates = array();
		foreach ($auctions as $a) {
			if (!in_array((string) ($a['status'] ?? ''), array('active', 'paused', 'scheduled'), true)) {
				continue;
			}
			if ((string) ($a['status'] ?? '') !== 'scheduled' && (int) ($a['end_ts'] ?? 0) <= $now) {
				continue;
			}
			$candidates[] = $a;
		}
		if (!count($candidates)) {
			return null;
		}
		usort($candidates, function ($a, $b) {
			$featuredA = !empty($a['is_highlight']) ? 1 : 0;
			$featuredB = !empty($b['is_highlight']) ? 1 : 0;
			if ($featuredA !== $featuredB) {
				return $featuredB <=> $featuredA;
			}
			$ha = (int) ($a['high_amount'] ?? 0);
			$hb = (int) ($b['high_amount'] ?? 0);
			if ($ha !== $hb) {
				return $hb <=> $ha;
			}
			return ((int) ($a['end_ts'] ?? 0)) <=> ((int) ($b['end_ts'] ?? 0));
		});
		return $candidates[0];
	}

	/**
	 * Selects up to three real auctions for the live studio presentation.
	 */
	private static function _pickStageAuctions(array $auctions, $now) {
		$candidates = array();
		foreach ($auctions as $auction) {
			$status = (string) ($auction['status'] ?? '');
			if (!in_array($status, array('active', 'paused', 'scheduled'), true)) {
				continue;
			}
			if ($status !== 'scheduled' && (int) ($auction['end_ts'] ?? 0) <= $now) {
				continue;
			}
			if (!isset($auction['show_in_studio']) || (int) $auction['show_in_studio'] === 1) {
				$candidates[] = $auction;
			}
		}
		if (!count($candidates)) {
			foreach ($auctions as $auction) {
				$status = (string) ($auction['status'] ?? '');
				if (in_array($status, array('active', 'paused', 'scheduled'), true)) {
					$candidates[] = $auction;
				}
			}
		}
		usort($candidates, function ($a, $b) use ($now) {
			$scoreA = ((int) ($a['bid_count'] ?? 0) * 1000000)
				+ ((int) ($a['w_staerke'] ?? 0) * 10000)
				+ max(0, 86400 - max(0, (int) ($a['end_ts'] ?? 0) - $now));
			$scoreB = ((int) ($b['bid_count'] ?? 0) * 1000000)
				+ ((int) ($b['w_staerke'] ?? 0) * 10000)
				+ max(0, 86400 - max(0, (int) ($b['end_ts'] ?? 0) - $now));
			return $scoreB <=> $scoreA;
		});
		return array_slice($candidates, 0, 3);
	}

	private static function _parseTab(WebSoccer $websoccer) {
		$tab = strtolower(trim((string) $websoccer->getRequestParameter('tab')));
		$allowed = array(self::TAB_RUNNING, self::TAB_MY_BIDS, self::TAB_POPULAR, self::TAB_ENDING, self::TAB_TOP, self::TAB_WON);
		if (!in_array($tab, $allowed, true)) {
			$legacy = trim((string) $websoccer->getRequestParameter('filter'));
			if ($legacy === 'ending_soon') {
				return self::TAB_ENDING;
			}
			return self::TAB_RUNNING;
		}
		return $tab;
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function _parseFilters(WebSoccer $websoccer) {
		$legacy = trim((string) $websoccer->getRequestParameter('filter'));
		return array(
			'legacy' => $legacy,
			'position' => trim((string) $websoccer->getRequestParameter('pa_position')),
			'position_main' => trim((string) $websoccer->getRequestParameter('pa_position_main')),
			'min_strength' => self::_intParam($websoccer, 'pa_min_strength', 1, 100),
			'max_strength' => self::_intParam($websoccer, 'pa_max_strength', 1, 100),
			'min_age' => self::_intParam($websoccer, 'pa_min_age', 16, 50),
			'max_age' => self::_intParam($websoccer, 'pa_max_age', 16, 50),
			'min_marketvalue' => self::_intParam($websoccer, 'pa_min_marketvalue', 0, 2000000000),
			'max_marketvalue' => self::_intParam($websoccer, 'pa_max_marketvalue', 0, 2000000000),
			'league_id' => self::_intParam($websoccer, 'pa_league', 0, 100000),
			'nation' => trim((string) $websoccer->getRequestParameter('pa_nation')),
			'playstyle' => trim((string) $websoccer->getRequestParameter('pa_playstyle')),
		);
	}

	private static function _parseSort(WebSoccer $websoccer) {
		$sort = trim((string) $websoccer->getRequestParameter('pa_sort'));
		$allowed = array('end_asc', 'end_desc', 'bid_high', 'bid_low', 'strength', 'new', 'popular');
		return in_array($sort, $allowed, true) ? $sort : 'end_asc';
	}

	private static function _intParam(WebSoccer $websoccer, $key, $min, $max) {
		$raw = $websoccer->getRequestParameter($key);
		if ($raw === null || $raw === '') {
			return 0;
		}
		$v = (int) $raw;
		if ($v < $min) {
			return 0;
		}
		return min($max, $v);
	}

	/**
	 * @param array<int,array<string,mixed>> $auctions
	 */
	private static function _applyTabFilter(array $auctions, $tab, $userId, $teamId, $now) {
		$out = array();
		foreach ($auctions as $a) {
			$st = (string) ($a['status'] ?? '');
			$include = false;
			switch ($tab) {
				case self::TAB_MY_BIDS:
					$include = !empty($a['user_has_bid']);
					break;
				case self::TAB_WON:
					$include = ($st === 'processed' && (int) ($a['winner_user_id'] ?? 0) === $userId && (int) ($a['winner_team_id'] ?? 0) === $teamId);
					break;
				case self::TAB_ENDING:
					$include = in_array($st, array('active', 'paused'), true) && (int) ($a['end_ts'] ?? 0) > $now;
					break;
				case self::TAB_TOP:
					$include = in_array($st, array('active', 'paused', 'scheduled'), true);
					break;
				case self::TAB_POPULAR:
					$include = in_array($st, array('active', 'paused', 'scheduled'), true) && (int) ($a['bid_count'] ?? 0) > 0;
					break;
				case self::TAB_RUNNING:
				default:
					if (!in_array($st, array('active', 'paused', 'scheduled'), true)) {
						$include = false;
						break;
					}
					if ((int) ($a['end_ts'] ?? 0) <= $now) {
						$include = false;
						break;
					}
					$include = true;
					break;
			}
			if ($include) {
				$out[] = $a;
			}
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $filters
	 * @param array<int,array<string,mixed>> $auctions
	 */
	private static function _applyFieldFilters(array $auctions, array $filters) {
		$posMap = array(
			'goaly' => 'Torwart',
			'defense' => 'Abwehr',
			'midfield' => 'Mittelfeld',
			'striker' => 'Sturm',
		);
		$out = array();
		foreach ($auctions as $a) {
			if ($filters['position'] !== '' && isset($posMap[$filters['position']])) {
				if ((string) ($a['position'] ?? '') !== $posMap[$filters['position']]) {
					continue;
				}
			}
			if ($filters['position_main'] !== '' && (string) ($a['position_main'] ?? '') !== $filters['position_main']) {
				continue;
			}
			$str = (int) ($a['w_staerke'] ?? 0);
			if ($filters['min_strength'] > 0 && $str < $filters['min_strength']) {
				continue;
			}
			if ($filters['max_strength'] > 0 && $str > $filters['max_strength']) {
				continue;
			}
			$age = (int) ($a['player_age'] ?? 0);
			if ($filters['min_age'] > 0 && $age < $filters['min_age']) {
				continue;
			}
			if ($filters['max_age'] > 0 && $age > $filters['max_age']) {
				continue;
			}
			$mv = (int) ($a['marktwert'] ?? 0);
			if ($filters['min_marketvalue'] > 0 && $mv < $filters['min_marketvalue']) {
				continue;
			}
			if ($filters['max_marketvalue'] > 0 && $mv > $filters['max_marketvalue']) {
				continue;
			}
			if ($filters['league_id'] > 0 && (int) ($a['league_id'] ?? 0) !== $filters['league_id']) {
				continue;
			}
			if ($filters['nation'] !== '' && (string) ($a['nation'] ?? '') !== $filters['nation']) {
				continue;
			}
			if ($filters['playstyle'] !== '' && class_exists('PlayerPlayingStyleService')) {
				$ids = PlayerPlayingStyleService::fromDbRow($a);
				if (!in_array($filters['playstyle'], $ids, true)) {
					continue;
				}
			}
			$out[] = $a;
		}
		return $out;
	}

	/**
	 * @param array<int,array<string,mixed>> $auctions
	 */
	private static function _sortAuctions(array $auctions, $sort, $tab, $now) {
		usort($auctions, function ($a, $b) use ($sort, $tab) {
			if ($tab === self::TAB_POPULAR || $sort === 'popular') {
				$ca = (int) ($a['bid_count'] ?? 0);
				$cb = (int) ($b['bid_count'] ?? 0);
				if ($ca !== $cb) {
					return $cb <=> $ca;
				}
			}
			if ($tab === self::TAB_TOP || $sort === 'strength') {
				$sa = (int) ($a['w_staerke'] ?? 0);
				$sb = (int) ($b['w_staerke'] ?? 0);
				if ($sa !== $sb) {
					return $sb <=> $sa;
				}
			}
			switch ($sort) {
				case 'bid_high':
					return ((int) ($b['high_amount'] ?? 0)) <=> ((int) ($a['high_amount'] ?? 0));
				case 'bid_low':
					return ((int) ($a['high_amount'] ?? 0)) <=> ((int) ($b['high_amount'] ?? 0));
				case 'new':
					return ((int) ($b['start_ts'] ?? 0)) <=> ((int) ($a['start_ts'] ?? 0));
				case 'end_desc':
					return ((int) ($b['end_ts'] ?? 0)) <=> ((int) ($a['end_ts'] ?? 0));
				case 'end_asc':
				default:
					return ((int) ($a['end_ts'] ?? 0)) <=> ((int) ($b['end_ts'] ?? 0));
			}
		});
		return $auctions;
	}

	/**
	 * @param array<int,array<string,mixed>> $auctions
	 */
	private static function _buildFilterOptions(DbConnection $db, array $auctions) {
		$leagues = array();
		$nations = array();
		foreach ($auctions as $a) {
			$lid = (int) ($a['league_id'] ?? 0);
			$lname = trim((string) ($a['league_name'] ?? ''));
			if ($lid > 0 && $lname !== '') {
				$leagues[$lid] = $lname;
			}
			$n = trim((string) ($a['nation'] ?? ''));
			if ($n !== '') {
				$nations[$n] = $n;
			}
		}
		asort($leagues);
		asort($nations);
		$playstyles = array();
		if (class_exists('PlayerPlaystyleCatalog') && class_exists('PlayerPlayingStyleService') && PlayerPlayingStyleService::isEnabled()) {
			$seenPs = array();
			foreach (array('T', 'IV', 'ZM', 'MS') as $posSample) {
				foreach (PlayerPlaystyleCatalog::getAllowedIds($posSample) as $id) {
					if (!isset($seenPs[$id])) {
						$seenPs[$id] = PlayerPlaystyleCatalog::getLabel($id);
					}
				}
			}
			$playstyles = $seenPs;
		}
		return array(
			'leagues' => $leagues,
			'nations' => $nations,
			'playstyles' => $playstyles,
		);
	}

	/**
	 * Spielstil-Spalten nur selektieren, wenn in der DB vorhanden (ältere Installationen).
	 */
	private static function _spielerPlaystyleSelectSql(DbConnection $db) {
		static $cached = null;
		if ($cached !== null) {
			return $cached;
		}
		$cached = '';
		try {
			$res = $db->executeQuery("SHOW COLUMNS FROM `spieler` LIKE 'ps_1'");
			if ($res->fetch_array()) {
				$cached = ' IFNULL(P.ps_1, \'\') AS ps_1, IFNULL(P.ps_2, \'\') AS ps_2, IFNULL(P.ps_3, \'\') AS ps_3,';
			}
			$res->free();
		} catch (Exception $e) {
			$cached = '';
		}
		return $cached;
	}

	/**
	 * AJAX-Poll: Countdowns, Gebote, Feed, Statistiken.
	 *
	 * @param array<int,int> $auctionIds
	 * @return array<string,mixed>
	 */
	public static function buildPollPayload(WebSoccer $websoccer, DbConnection $db, I18n $i18n, array $auctionIds) {
		PlayerAuctionDataService::activateScheduledAuctions($websoccer, $db);

		$teamId = (int) $websoccer->getUser()->getClubId($websoccer, $db);
		$userId = (int) $websoccer->getUser()->id;
		$now = (int) getNowAsTimestamp();

		$auctionIds = array_values(array_unique(array_filter(array_map('intval', $auctionIds))));
		$rows = count($auctionIds) > 0
			? self::_loadAuctionRowsByIds($db, $auctionIds, $now)
			: array();

		$bidCounts = self::_loadBidCounts($db, $rows);
		$myAuctionIds = self::_loadMyAuctionIds($db, $userId);

		$auctionsOut = array();
		foreach ($rows as $row) {
			$aid = (int) ($row['id'] ?? 0);
			$a = self::_enrichAuction($websoccer, $db, $row, $teamId, $userId, $bidCounts, isset($myAuctionIds[$aid]));
			$cd = $a['countdown'] ?? array();
			$bidRange = PlayerAuctionDataService::getBidAmountRange($row, (int) ($a['high_amount'] ?? 0));
			$auctionsOut[] = array(
				'id' => $aid,
				'player_name' => (string) ($a['player_display_name'] ?? ''),
				'high_amount' => (int) ($a['high_amount'] ?? 0),
				'bid_min' => (int) $bidRange['min'],
				'bid_max' => (int) $bidRange['max'],
				'bid_count' => (int) ($a['bid_count'] ?? 0),
				'leading_team_id' => (int) ($a['leading_team_id'] ?? 0),
				'leading_team_name' => (string) ($a['leading_team_name'] ?? ''),
				'leading_team_logo' => (string) ($a['leading_team_logo'] ?? ''),
				'user_is_leading' => !empty($a['user_is_leading']),
				'user_has_bid' => !empty($a['user_has_bid']),
				'end_ts' => (int) ($a['end_ts'] ?? 0),
				'end_ts_formatted' => (string) ($a['end_ts_formatted'] ?? ''),
				'countdown' => array(
					'target_ts' => (int) ($cd['target_ts'] ?? 0),
					'scheduled' => !empty($cd['scheduled']),
					'urgency' => (string) ($cd['urgency'] ?? 'gold'),
				),
			);
		}

		$allRows = self::_loadAuctionRows($db, $now);
		$stats = self::_buildStats($allRows, $myAuctionIds, $userId, $teamId, $now);

		return array(
			'ok' => true,
			'now' => $now,
			'time_offset' => (int) getConfig('time_offset'),
			'stats' => $stats,
			'feed' => self::buildLiveFeed($db, $i18n, 14),
			'auctions' => $auctionsOut,
		);
	}

	/**
	 * Gebotshistorie für Popup.
	 *
	 * @return array<string,mixed>
	 */
	public static function buildBidHistoryPayload(WebSoccer $websoccer, DbConnection $db, I18n $i18n, $auctionId) {
		$auctionId = (int) $auctionId;
		if ($auctionId < 1) {
			return array('ok' => false, 'error' => 'invalid');
		}

		$res = $db->querySelect(
			'A.*, P.vorname AS player_fn, P.nachname AS player_ln, P.kunstname AS player_kn',
			'player_auction AS A INNER JOIN spieler AS P ON P.id = A.player_id',
			'A.id = %d',
			$auctionId,
			1
		);
		$row = $res->fetch_array();
		$res->free();
		if (!$row) {
			return array('ok' => false, 'error' => 'not_found');
		}

		$playerName = trim((string) ($row['player_kn'] ?? ''));
		if ($playerName === '') {
			$playerName = trim((string) ($row['player_fn'] ?? '') . ' ' . (string) ($row['player_ln'] ?? ''));
		}

		$userId = (int) $websoccer->getUser()->id;
		$currency = (string) getConfig('game_currency');
		$leading = PlayerAuctionDataService::getLeadingBidderTeamDisplay($websoccer, $db, $row);
		$leadingTeamId = (int) ($leading['team_id'] ?? 0);

		$sql = 'SELECT B.amount, B.created_ts, B.team_id, B.user_id,'
			. ' IFNULL(V.name, \'\') AS team_name, IFNULL(V.bild, \'\') AS team_logo,'
			. ' IFNULL(U.nick, \'\') AS manager_name'
			. ' FROM player_auction_bid AS B'
			. ' LEFT JOIN verein AS V ON V.id = B.team_id'
			. ' LEFT JOIN user AS U ON U.id = B.user_id'
			. ' WHERE B.auction_id = ' . (int) $auctionId
			. ' ORDER BY B.id DESC'
			. ' LIMIT 40';
		$bRes = $db->executeQuery($sql);
		$bids = array();
		while ($b = $bRes->fetch_array()) {
			$amt = (int) ($b['amount'] ?? 0);
			$bids[] = array(
				'amount' => $amt,
				'amount_label' => number_format($amt, 0, ',', ' ') . ' ' . $currency,
				'team_name' => (string) ($b['team_name'] ?? ''),
				'manager_name' => self::_isUndercoverAuction($row) ? ('Manager #' . (int) ($b['user_id'] ?? 0)) : (string) ($b['manager_name'] ?? ''),
				'team_logo' => (string) ($b['team_logo'] ?? ''),
				'created_ts' => (int) ($b['created_ts'] ?? 0),
				'date_label' => $websoccer->getFormattedDatetime((int) ($b['created_ts'] ?? 0)),
				'is_you' => ((int) ($b['user_id'] ?? 0)) === $userId,
				'is_leading' => ((int) ($b['team_id'] ?? 0)) === $leadingTeamId && $leadingTeamId > 0,
			);
		}
		$bRes->free();

		return array(
			'ok' => true,
			'player_name' => $playerName,
			'bids' => $bids,
			'empty_label' => $i18n->getMessage('player_auction_bid_history_empty'),
		);
	}

	private static function _isUndercoverAuction(array $auction) {
		return PlayerAuctionDataService::getAuctionType($auction) === 'undercover';
	}

	/**
	 * @param array<int,int> $ids
	 * @return array<int,array<string,mixed>>
	 */
	private static function _loadAuctionRowsByIds(DbConnection $db, array $ids, $now) {
		$ids = array_values(array_filter(array_map('intval', $ids)));
		if (!count($ids)) {
			return array();
		}
		$ageCol = (getConfig('players_aging') == 'birthday')
			? 'TIMESTAMPDIFF(YEAR,P.geburtstag,CURDATE())'
			: 'P.age';
		$psCols = self::_spielerPlaystyleSelectSql($db);
		$auctionPictureSql = PlayerAuctionDataService::hasPictureColumn($db) ? 'A.picture' : "''";
		$sql = 'SELECT A.*, ' . $auctionPictureSql . ' AS auction_picture,'
			. ' P.vorname AS player_fn, P.nachname AS player_ln, P.kunstname AS player_kn, P.id AS player_pk,'
			. ' P.w_staerke, P.w_technik, P.w_frische, P.w_kondition, P.w_zufriedenheit,'
			. ' P.position, P.position_main, P.position_second, P.position_third,'
			. ' P.marktwert, P.picture, P.nation, P.verein_id, P.status AS player_status,'
			. $psCols
			. ' ' . $ageCol . ' AS player_age,'
			. ' IFNULL(V.name, \'\') AS seller_team_name, IFNULL(V.bild, \'\') AS seller_team_logo,'
			. ' IFNULL(L.id, 0) AS league_id, IFNULL(L.name, \'\') AS league_name'
			. ' FROM player_auction AS A'
			. ' INNER JOIN spieler AS P ON P.id = A.player_id'
			. ' LEFT JOIN verein AS V ON V.id = P.verein_id'
			. ' LEFT JOIN liga AS L ON L.id = V.liga_id'
			. ' WHERE A.id IN (' . implode(',', $ids) . ')'
			. ' AND P.status IN (\'1\', \'2\', \'0\')';
		$res = $db->executeQuery($sql);
		$rows = array();
		while ($row = $res->fetch_array()) {
			$rows[] = $row;
		}
		$res->free();
		return $rows;
	}
}
