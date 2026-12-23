<?php

/**
 * Unified player and club search for the sidebar quick search (max. 5 hits).
 */
class GlobalSearchService {

	const MAX_RESULTS = 5;

	private static $_vereinHasKurz = null;

	public static function search(WebSoccer $websoccer, DbConnection $db, $query, $limit = self::MAX_RESULTS) {
		$q = trim((string) $query);
		if (strlen($q) < 2) {
			return array();
		}

		$limit = max(1, min(self::MAX_RESULTS, (int) $limit));
		$qUpper = self::_toUpper($q);

		$teams = self::_searchTeams($websoccer, $db, $qUpper, 8);
		$players = self::_searchPlayers($websoccer, $db, $qUpper, 12);

		$scored = array();
		foreach ($teams as $row) {
			$scored[] = self::_scoreItem('team', $row, $qUpper, $websoccer);
		}
		foreach ($players as $row) {
			$scored[] = self::_scoreItem('player', $row, $qUpper, $websoccer);
		}

		usort($scored, function ($a, $b) {
			if ($a['score'] === $b['score']) {
				return strcmp($a['label'], $b['label']);
			}
			return ($a['score'] > $b['score']) ? -1 : 1;
		});

		$out = array();
		foreach (array_slice($scored, 0, $limit) as $item) {
			unset($item['score']);
			$out[] = $item;
		}
		return $out;
	}

	/**
	 * Resolves exact player/club labels in one request for the site-wide profile linker.
	 * Ambiguous labels are deliberately omitted so a name never points to the wrong profile.
	 *
	 * @param array<int,string> $labels
	 * @return array<int,array<string,mixed>>
	 */
	public static function resolveExactLabels(WebSoccer $websoccer, DbConnection $db, array $labels, $limit = 200) {
		$limit = max(1, min(300, (int) $limit));
		$inputByKey = array();
		foreach ($labels as $label) {
			$label = preg_replace('/\s+/u', ' ', trim((string) $label));
			if (!is_string($label) || strlen($label) < 2 || strlen($label) > 120) continue;
			$key = self::_toUpper($label);
			if ($key === '' || isset($inputByKey[$key])) continue;
			$inputByKey[$key] = $label;
			if (count($inputByKey) >= $limit) break;
		}
		if (!count($inputByKey)) return array();

		$quoted = array();
		foreach (array_keys($inputByKey) as $key) {
			$quoted[] = "'" . $db->connection->real_escape_string($key) . "'";
		}
		$in = implode(',', $quoted);
		$matches = array();
		$ambiguous = array();

		$teamVisibilitySql = " AND " . LeagueVisibilityService::searchLeagueWhere($websoccer);
		$teamSql = "SELECT V.id, V.name FROM verein AS V LEFT JOIN liga AS L ON L.id = V.liga_id WHERE UPPER(V.name) IN (" . $in . ")" . $teamVisibilitySql;
		$teamResult = @$db->connection->query($teamSql);
		if ($teamResult) {
			while ($row = $teamResult->fetch_assoc()) {
				$key = self::_toUpper((string) ($row['name'] ?? ''));
				self::_addExactMatch($matches, $ambiguous, $key, array(
					'type' => 'team', 'id' => (int) $row['id'], 'label' => (string) $row['name'],
					'url' => $websoccer->getInternalUrl('team', 'id=' . (int) $row['id']),
				));
			}
			$teamResult->free();
		}

		$playerVisibilitySql = " AND " . LeagueVisibilityService::searchLeagueWhere($websoccer);
		$playerSql = "SELECT P.id, P.vorname, P.nachname, P.kunstname FROM spieler AS P"
			. " LEFT JOIN verein AS V ON V.id = P.verein_id LEFT JOIN liga AS L ON L.id = V.liga_id"
			. " WHERE (UPPER(TRIM(CONCAT(P.vorname, ' ', P.nachname))) IN (" . $in . ")"
			. " OR UPPER(IFNULL(P.kunstname, '')) IN (" . $in . "))" . $playerVisibilitySql;
		$playerResult = @$db->connection->query($playerSql);
		if ($playerResult) {
			while ($row = $playerResult->fetch_assoc()) {
				$fullName = trim((string) ($row['vorname'] ?? '') . ' ' . (string) ($row['nachname'] ?? ''));
				$pseudonym = trim((string) ($row['kunstname'] ?? ''));
				$labelsToMatch = array($fullName);
				if ($pseudonym !== '') $labelsToMatch[] = $pseudonym;
				foreach ($labelsToMatch as $playerLabel) {
					$key = self::_toUpper($playerLabel);
					if (!isset($inputByKey[$key])) continue;
					self::_addExactMatch($matches, $ambiguous, $key, array(
						'type' => 'player', 'id' => (int) $row['id'], 'label' => $playerLabel,
						'url' => $websoccer->getInternalUrl('player', 'id=' . (int) $row['id']),
					));
				}
			}
			$playerResult->free();
		}

		$out = array();
		foreach ($matches as $key => $item) {
			if (isset($ambiguous[$key]) || !isset($inputByKey[$key])) continue;
			$item['query'] = $inputByKey[$key];
			$out[] = $item;
		}
		return $out;
	}

	private static function _addExactMatch(array &$matches, array &$ambiguous, $key, array $item) {
		if ($key === '' || isset($ambiguous[$key])) return;
		if (!isset($matches[$key])) {
			$matches[$key] = $item;
			return;
		}
		if ((string) $matches[$key]['type'] === (string) $item['type']
				&& (int) $matches[$key]['id'] === (int) $item['id']) return;
		unset($matches[$key]);
		$ambiguous[$key] = true;
	}

	private static function _searchTeams(WebSoccer $websoccer, DbConnection $db, $qUpper, $fetchLimit) {
		$fetchLimit = max(1, min(15, (int) $fetchLimit));
		$tokens = self::_tokenize($qUpper);
		if (!count($tokens)) {
			return array();
		}

		$clubFilter = (LeagueVisibilityService::isAdminUser($websoccer) ? '1=1' : "(COALESCE(V.nationalteam, '0') <> '1' AND COALESCE(V.nationalteam, 0) <> 1)")
			. " AND " . LeagueVisibilityService::searchLeagueWhere($websoccer);
		$columns = array('V.name');
		if (self::_vereinHasKurzColumn($db)) {
			$columns[] = "IFNULL(V.kurz, '')";
		}
		$tokenWhere = self::_buildTokenWhere($db, $columns, $tokens);
		if ($tokenWhere === '') {
			return array();
		}

		$escFull = $db->connection->real_escape_string('%' . $qUpper . '%');
		$sql = "SELECT V.id, V.name" . (self::_vereinHasKurzColumn($db) ? ", V.kurz" : ", '' AS kurz")
			. " FROM verein AS V LEFT JOIN liga AS L ON L.id = V.liga_id"
			. " WHERE " . $clubFilter . " AND " . $tokenWhere
			. " ORDER BY CASE WHEN UPPER(V.name) LIKE '" . $escFull . "' THEN 0"
			. " WHEN UPPER(V.name) LIKE '" . $db->connection->real_escape_string($tokens[0] . '%') . "' THEN 1 ELSE 2 END, V.name ASC"
			. " LIMIT " . $fetchLimit;

		$result = $db->connection->query($sql);
		if (!$result) {
			return array();
		}
		$rows = array();
		while ($row = $result->fetch_array()) {
			$rows[] = $row;
		}
		$result->free();
		return $rows;
	}

	private static function _searchPlayers(WebSoccer $websoccer, DbConnection $db, $qUpper, $fetchLimit) {
		$fetchLimit = max(1, min(20, (int) $fetchLimit));
		$tokens = self::_tokenize($qUpper);
		if (!count($tokens)) {
			return array();
		}

		$columns = array(
			'P.vorname',
			'P.nachname',
			"IFNULL(P.kunstname, '')",
			"CONCAT(P.vorname, ' ', P.nachname)",
		);
		$tokenWhere = self::_buildTokenWhere($db, $columns, $tokens);
		if ($tokenWhere === '') {
			return array();
		}

		$escFull = $db->connection->real_escape_string('%' . $qUpper . '%');
        $leagueVisibilityFilter = LeagueVisibilityService::isAdminUser($websoccer)
            ? '' : ' AND '.LeagueVisibilityService::publicPlayerLeagueWhere();
		$sql = "SELECT P.id, P.vorname, P.nachname, P.kunstname, V.name AS team_name"
			. " FROM spieler AS P LEFT JOIN verein AS V ON V.id = P.verein_id LEFT JOIN liga AS L ON L.id = V.liga_id"
			. " WHERE " . (LeagueVisibilityService::isAdminUser($websoccer) ? '1=1' : 'P.status=1') . $leagueVisibilityFilter
			. " AND " . $tokenWhere
			. " ORDER BY CASE WHEN UPPER(CONCAT(P.vorname, ' ', P.nachname)) LIKE '" . $escFull . "' THEN 0"
			. " WHEN UPPER(P.nachname) LIKE '" . $db->connection->real_escape_string($tokens[0] . '%') . "' THEN 1 ELSE 2 END,"
			. " P.nachname ASC, P.vorname ASC LIMIT " . $fetchLimit;

		$result = $db->connection->query($sql);
		if (!$result) {
			return array();
		}
		$rows = array();
		while ($row = $result->fetch_array()) {
			$rows[] = $row;
		}
		$result->free();
		return $rows;
	}

	/**
	 * @return array<int,string>
	 */
	private static function _tokenize($qUpper) {
		$parts = preg_split('/\s+/u', trim((string) $qUpper), -1, PREG_SPLIT_NO_EMPTY);
		if (!is_array($parts)) {
			return array();
		}
		$out = array();
		foreach ($parts as $part) {
			$part = trim((string) $part);
			if (strlen($part) >= 1) {
				$out[] = $part;
			}
		}
		return $out;
	}

	/**
	 * Each token must match at least one column (e.g. "fc" + "b" → FC Bayern).
	 *
	 * @param array<int,string> $columns SQL column expressions
	 * @param array<int,string> $tokens
	 */
	private static function _buildTokenWhere(DbConnection $db, array $columns, array $tokens) {
		$clauses = array();
		foreach ($tokens as $token) {
			$esc = $db->connection->real_escape_string('%' . $token . '%');
			$or = array();
			foreach ($columns as $col) {
				$or[] = 'UPPER(' . $col . ") LIKE '" . $esc . "'";
			}
			if (count($or)) {
				$clauses[] = '(' . implode(' OR ', $or) . ')';
			}
		}
		return implode(' AND ', $clauses);
	}

	private static function _vereinHasKurzColumn(DbConnection $db) {
		if (self::$_vereinHasKurz !== null) {
			return self::$_vereinHasKurz;
		}
		self::$_vereinHasKurz = false;
		$res = @$db->connection->query("SHOW COLUMNS FROM `verein` LIKE 'kurz'");
		if ($res && $res->num_rows > 0) {
			self::$_vereinHasKurz = true;
		}
		if ($res) {
			$res->free();
		}
		return self::$_vereinHasKurz;
	}


	private static function _toUpper($value) {
		$value = trim((string) $value);
		if (function_exists('mb_strtoupper')) {
			return mb_strtoupper($value, 'UTF-8');
		}
		return strtoupper($value);
	}

	private static function _playerLabel(array $row) {
		$pseudo = trim((string) ($row['kunstname'] ?? ''));
		if (strlen($pseudo)) {
			return $pseudo;
		}
		return trim((string) ($row['vorname'] ?? '') . ' ' . (string) ($row['nachname'] ?? ''));
	}

	private static function _scoreItem($type, array $row, $qUpper, WebSoccer $websoccer) {
		if ($type === 'team') {
			$label = trim((string) ($row['name'] ?? ''));
			$meta = trim((string) ($row['kurz'] ?? ''));
			$url = $websoccer->getInternalUrl('team', 'id=' . (int) $row['id']);
			$score = self::_matchScore($label, $qUpper);
			if (strlen($meta)) {
				$score = max($score, self::_matchScore($meta, $qUpper) - 5);
			}
		} else {
			$label = self::_playerLabel($row);
			$meta = trim((string) ($row['team_name'] ?? ''));
			$url = $websoccer->getInternalUrl('player', 'id=' . (int) $row['id']);
			$score = self::_matchScore($label, $qUpper);
			$score = max($score, self::_matchScore((string) ($row['nachname'] ?? ''), $qUpper));
			$score = max($score, self::_matchScore((string) ($row['vorname'] ?? ''), $qUpper));
			if (strlen($meta)) {
				$score = max($score, self::_matchScore($meta, $qUpper) - 8);
			}
		}

		return array(
			'type' => $type,
			'id' => (int) $row['id'],
			'label' => $label,
			'meta' => $meta,
			'url' => $url,
			'score' => $score,
		);
	}

	private static function _matchScore($haystack, $qUpper) {
		$h = self::_toUpper(trim((string) $haystack));
		if (!strlen($h) || !strlen($qUpper)) {
			return 0;
		}
		if ($h === $qUpper) {
			return 100;
		}
		if (strpos($h, $qUpper) === 0) {
			return 85;
		}
		if (strpos($h, $qUpper) !== false) {
			return 55;
		}
		$tokens = self::_tokenize($qUpper);
		if (count($tokens) > 1) {
			$all = true;
			foreach ($tokens as $token) {
				if (strpos($h, $token) === false) {
					$all = false;
					break;
				}
			}
			if ($all) {
				return 50;
			}
		}
		return 0;
	}
}
