<?php
/******************************************************
 * Admin: Gebotsübersicht für Spieler-Auktionen.
 ******************************************************/

class PlayerAuctionBidAuditService {

	/**
	 * @param array<string,mixed> $filters player_name, auction_id, team_name, date_from, date_to
	 * @return array{rows:array<int,array<string,mixed>>,total:int}
	 */
	public static function searchBids(DbConnection $db, array $filters = array(), $limit = 500) {
		$limit = max(10, min(2000, (int) $limit));
		$where = array('1=1');
		$params = array();

		$playerName = trim((string) ($filters['player_name'] ?? ''));
		if ($playerName !== '') {
			$like = '%' . $playerName . '%';
			$where[] = "(P.kunstname LIKE '%s' OR CONCAT(P.vorname, ' ', P.nachname) LIKE '%s' OR P.nachname LIKE '%s' OR P.vorname LIKE '%s')";
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$auctionId = (int) ($filters['auction_id'] ?? 0);
		if ($auctionId > 0) {
			$where[] = 'B.auction_id = %d';
			$params[] = $auctionId;
		}

		$teamName = trim((string) ($filters['team_name'] ?? ''));
		if ($teamName !== '') {
			$where[] = "V.name LIKE '%s'";
			$params[] = '%' . $teamName . '%';
		}

		$teamId = (int) ($filters['team_id'] ?? 0);
		if ($teamId > 0) {
			$where[] = 'B.team_id = %d';
			$params[] = $teamId;
		}

		$dateFrom = trim((string) ($filters['date_from'] ?? ''));
		if ($dateFrom !== '') {
			$ts = self::parseDateInputToTimestamp($dateFrom, false);
			if ($ts > 0) {
				$where[] = 'B.created_ts >= %d';
				$params[] = $ts;
			}
		}

		$dateTo = trim((string) ($filters['date_to'] ?? ''));
		if ($dateTo !== '') {
			$ts = self::parseDateInputToTimestamp($dateTo, true);
			if ($ts > 0) {
				$where[] = 'B.created_ts <= %d';
				$params[] = $ts;
			}
		}

		$whereSql = implode(' AND ', $where);
		$from = 'player_auction_bid AS B'
			. ' INNER JOIN player_auction AS A ON A.id = B.auction_id'
			. ' INNER JOIN spieler AS P ON P.id = A.player_id'
			. ' LEFT JOIN verein AS V ON V.id = B.team_id'
			. ' LEFT JOIN user AS U ON U.id = B.user_id'
			. ' LEFT JOIN verein AS W ON W.id = A.winner_team_id';

		$countRes = $db->querySelect('COUNT(*) AS hits', $from, $whereSql, $params, 1);
		$countRow = $countRes ? $countRes->fetch_array() : null;
		if ($countRes) {
			$countRes->free();
		}
		$total = (int) ($countRow['hits'] ?? 0);

		$wherePart = vsprintf($whereSql, $db->prepareParameters($params));
		$sql = 'SELECT B.id AS bid_id, B.created_ts, B.amount, B.auction_id, B.team_id, B.user_id,'
			. ' IFNULL(V.name, \'\') AS team_name, IFNULL(U.nick, \'\') AS user_nick,'
			. ' P.id AS player_id, P.vorname, P.nachname, P.kunstname,'
			. ' A.status AS auction_status, A.start_ts, A.end_ts, A.min_bid, A.max_bid,'
			. ' A.winner_team_id, A.winner_amount, IFNULL(W.name, \'\') AS winner_team_name'
			. ' FROM ' . $from
			. ' WHERE ' . $wherePart
			. ' ORDER BY B.created_ts DESC, B.id DESC'
			. ' LIMIT ' . (int) $limit;
		$res = $db->executeQuery($sql);
		$rows = array();
		if ($res) {
			while ($row = $res->fetch_array()) {
				$rows[] = self::enrichBidRow($row);
			}
			$res->free();
		}

		return array('rows' => $rows, 'total' => $total);
	}

	/**
	 * Gebote einer Auktion chronologisch (ältestes zuerst) inkl. Erhöhung zum Vorherigen.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function getBidsForAuctionChronological(DbConnection $db, $auctionId, $limit = 500) {
		return self::searchBids($db, array('auction_id' => (int) $auctionId), $limit)['rows'];
	}

	/**
	 * @param array<string,mixed> $row
	 * @return array<string,mixed>
	 */
	private static function enrichBidRow(array $row) {
		$row['player_name'] = self::formatPlayerName($row);
		$row['amount_int'] = (int) ($row['amount'] ?? 0);
		return $row;
	}

	/**
	 * @param array<string,mixed> $row
	 */
	public static function formatPlayerName(array $row) {
		$kn = trim((string) ($row['kunstname'] ?? ''));
		if ($kn !== '') {
			return $kn;
		}
		return trim((string) ($row['vorname'] ?? '') . ' ' . (string) ($row['nachname'] ?? ''));
	}

	/**
	 * @param string $input d.m.Y or Y-m-d
	 * @param bool $endOfDay
	 */
	public static function parseDateInputToTimestamp($input, $endOfDay = false) {
		$input = trim((string) $input);
		if ($input === '') {
			return 0;
		}
		if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $input, $m)) {
			$h = $endOfDay ? 23 : 0;
			$i = $endOfDay ? 59 : 0;
			$s = $endOfDay ? 59 : 0;
			return mktime($h, $i, $s, (int) $m[2], (int) $m[1], (int) $m[3]);
		}
		$ts = strtotime($input . ($endOfDay ? ' 23:59:59' : ' 00:00:00'));
		return $ts ? (int) $ts : 0;
	}

	/**
	 * @param array<int,array<string,mixed>> $rows
	 */
	public static function addBidIncrements(array $rows) {
		$byAuction = array();
		foreach ($rows as $idx => $row) {
			$aid = (int) ($row['auction_id'] ?? 0);
			if (!isset($byAuction[$aid])) {
				$byAuction[$aid] = array();
			}
			$byAuction[$aid][] = $idx;
		}
		foreach ($byAuction as $indices) {
			usort($indices, function($a, $b) use ($rows) {
				$ta = (int) ($rows[$a]['created_ts'] ?? 0);
				$tb = (int) ($rows[$b]['created_ts'] ?? 0);
				if ($ta === $tb) {
					return (int) ($rows[$a]['bid_id'] ?? 0) - (int) ($rows[$b]['bid_id'] ?? 0);
				}
				return $ta - $tb;
			});
			$prev = 0;
			foreach ($indices as $idx) {
				$amt = (int) ($rows[$idx]['amount_int'] ?? 0);
				$rows[$idx]['prev_amount'] = $prev;
				$rows[$idx]['increment'] = ($prev > 0) ? max(0, $amt - $prev) : $amt;
				if ($amt > $prev) {
					$prev = $amt;
				}
			}
		}
		return $rows;
	}
}
