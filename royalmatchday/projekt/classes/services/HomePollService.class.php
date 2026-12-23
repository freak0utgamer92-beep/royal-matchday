<?php

class HomePollService {
	const T_POLL = 'home_poll';
	const T_OPTION = 'home_poll_option';
	const T_VOTE = 'home_poll_vote';
	const T_COMMENT = 'home_poll_comment';

	private static $_schemaEnsured = false;

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$_schemaEnsured) {
			return;
		}
		self::$_schemaEnsured = true;

		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_POLL . "` (
				`id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
				`question` VARCHAR(255) NOT NULL,
				`description` TEXT NULL,
				`is_active` TINYINT(1) NOT NULL DEFAULT 0,
				`created_at` INT(10) UNSIGNED NOT NULL,
				`updated_at` INT(10) UNSIGNED NOT NULL,
				PRIMARY KEY (`id`),
				KEY `idx_active` (`is_active`),
				KEY `idx_created` (`created_at`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);

		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_OPTION . "` (
				`id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
				`poll_id` INT(10) UNSIGNED NOT NULL,
				`option_text` VARCHAR(255) NOT NULL,
				`sort_order` INT(10) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `idx_poll` (`poll_id`),
				KEY `idx_poll_sort` (`poll_id`,`sort_order`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);

		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_VOTE . "` (
				`id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
				`poll_id` INT(10) UNSIGNED NOT NULL,
				`option_id` INT(10) UNSIGNED NOT NULL,
				`user_id` INT(10) UNSIGNED NOT NULL,
				`created_at` INT(10) UNSIGNED NOT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uniq_poll_user` (`poll_id`,`user_id`),
				KEY `idx_poll` (`poll_id`),
				KEY `idx_option` (`option_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);

		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_COMMENT . "` (
				`id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
				`poll_id` INT(10) UNSIGNED NOT NULL,
				`user_id` INT(10) UNSIGNED NOT NULL,
				`comment` TEXT NOT NULL,
				`created_at` INT(10) UNSIGNED NOT NULL,
				`updated_at` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`edited_flag` TINYINT(1) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `idx_poll` (`poll_id`),
				KEY `idx_created` (`created_at`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);

		self::ensureColumn($db, self::T_POLL, 'start_at', 'INT(10) UNSIGNED NULL');
		self::ensureColumn($db, self::T_POLL, 'end_at', 'INT(10) UNSIGNED NULL');
		self::ensureColumn($db, self::T_COMMENT, 'updated_at', "INT(10) UNSIGNED NOT NULL DEFAULT 0");
		self::ensureColumn($db, self::T_COMMENT, 'edited_flag', "TINYINT(1) NOT NULL DEFAULT 0");
	}

	private static function ensureColumn(DbConnection $db, $table, $column, $definitionSql) {
		$table = (string) $table;
		$column = (string) $column;
		$exists = false;
		try {
			$check = $db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $db->connection->real_escape_string($column) . "'");
			$exists = $check && method_exists($check, 'num_rows') ? ((int) $check->num_rows > 0) : false;
			if ($check && method_exists($check, 'free')) {
				$check->free();
			}
		} catch (Exception $e) {
			// Ignore check errors and attempt ALTER below.
		}
		if ($exists) {
			return;
		}
		try {
			$db->connection->query("ALTER TABLE `" . $table . "` ADD COLUMN `" . $column . "` " . $definitionSql);
		} catch (Exception $e) {
			$message = strtolower((string) $e->getMessage());
			if (strpos($message, 'duplicate column') !== false || strpos($message, '1060') !== false) {
				return;
			}
			throw $e;
		}
	}

	public static function getActivePoll(DbConnection $db, $userId = 0) {
		self::ensureSchema($db);
		$now = (int) getNowAsTimestamp();
		$r = $db->querySelect('*', self::T_POLL, 'is_active = 1 AND (start_at IS NULL OR start_at = 0 OR start_at <= %d) AND (end_at IS NULL OR end_at = 0 OR end_at >= %d) ORDER BY id DESC', array($now, $now), 1);
		$poll = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		if (!$poll) {
			return null;
		}
		return self::getPollById($db, (int) $poll['id'], (int) $userId);
	}

	public static function getActivePolls(DbConnection $db, $userId = 0, $limit = 3) {
		self::ensureSchema($db);
		$now = (int) getNowAsTimestamp();
		$limit = max(1, min(10, (int) $limit));
		$r = $db->querySelect('*', self::T_POLL, 'is_active = 1 AND (start_at IS NULL OR start_at = 0 OR start_at <= %d) AND (end_at IS NULL OR end_at = 0 OR end_at >= %d) ORDER BY id DESC', array($now, $now), $limit);
		$out = array();
		while ($row = $r->fetch_array()) {
			$p = self::getPollById($db, (int) ($row['id'] ?? 0), (int) $userId);
			if ($p) {
				$out[] = $p;
			}
		}
		$r->free();
		return $out;
	}

	public static function getPollById(DbConnection $db, $pollId, $userId = 0) {
		self::ensureSchema($db);
		$pollId = (int) $pollId;
		if ($pollId < 1) {
			return null;
		}
		$r = $db->querySelect('*', self::T_POLL, 'id = %d', $pollId, 1);
		$poll = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		if (!$poll) {
			return null;
		}

		$options = array();
		$or = $db->querySelect('id,poll_id,option_text,sort_order', self::T_OPTION, 'poll_id = %d ORDER BY sort_order ASC, id ASC', $pollId);
		while ($row = $or->fetch_array()) {
			$options[] = array(
				'id' => (int) ($row['id'] ?? 0),
				'text' => (string) ($row['option_text'] ?? ''),
				'sort_order' => (int) ($row['sort_order'] ?? 0),
				'votes' => 0,
				'percent' => 0
			);
		}
		$or->free();

		$voteMap = array();
		$vr = $db->querySelect('option_id, COUNT(*) AS votes', self::T_VOTE, 'poll_id = %d GROUP BY option_id', $pollId);
		$totalVotes = 0;
		while ($row = $vr->fetch_array()) {
			$oid = (int) ($row['option_id'] ?? 0);
			$votes = (int) ($row['votes'] ?? 0);
			$voteMap[$oid] = $votes;
			$totalVotes += $votes;
		}
		$vr->free();

		foreach ($options as &$opt) {
			$v = isset($voteMap[$opt['id']]) ? (int) $voteMap[$opt['id']] : 0;
			$opt['votes'] = $v;
			$opt['percent'] = ($totalVotes > 0) ? (int) round(($v * 100) / $totalVotes) : 0;
		}
		unset($opt);

		$userVoteOptionId = 0;
		if ((int) $userId > 0) {
			$ur = $db->querySelect('option_id', self::T_VOTE, 'poll_id = %d AND user_id = %d', array($pollId, (int) $userId), 1);
			$uv = $ur ? $ur->fetch_array() : null;
			if ($ur) {
				$ur->free();
			}
			$userVoteOptionId = (int) ($uv['option_id'] ?? 0);
		}

		$poll['options'] = $options;
		$poll['total_votes'] = $totalVotes;
		$poll['user_vote_option_id'] = $userVoteOptionId;
		return $poll;
	}

	public static function getPollComments(DbConnection $db, $pollId, $limit = 30, $offset = 0) {
		self::ensureSchema($db);
		$pollId = (int) $pollId;
		if ($pollId < 1) {
			return array();
		}
		$limit = max(1, min(200, (int) $limit));
		$offset = max(0, (int) $offset);
		$from = self::T_COMMENT . ' AS C LEFT JOIN user AS U ON U.id = C.user_id';
		$cols = array(
			'C.id' => 'id',
			'C.user_id' => 'user_id',
			'C.comment' => 'comment',
			'C.created_at' => 'created_at',
			'C.updated_at' => 'updated_at',
			'C.edited_flag' => 'edited_flag',
			'U.nick' => 'user_name'
		);
		$r = $db->querySelect($cols, $from, 'C.poll_id = %d ORDER BY C.id DESC', $pollId, $offset . ',' . $limit);
		$out = array();
		while ($row = $r->fetch_array()) {
			$out[] = $row;
		}
		$r->free();
		return $out;
	}

	public static function addComment(DbConnection $db, $pollId, $userId, $comment) {
		self::ensureSchema($db);
		$pollId = (int) $pollId;
		$userId = (int) $userId;
		$comment = trim((string) $comment);
		if ($pollId < 1 || $userId < 1) {
			throw new Exception('Ungültige Umfrage oder Benutzer.');
		}
		if (strlen($comment) < 2) {
			throw new Exception('Kommentar ist zu kurz.');
		}
		if (strlen($comment) > 1000) {
			throw new Exception('Kommentar ist zu lang.');
		}
		$db->queryInsert(array(
			'poll_id' => (string) $pollId,
			'user_id' => (string) $userId,
			'comment' => $comment,
			'created_at' => (string) (int) getNowAsTimestamp(),
			'updated_at' => '0',
			'edited_flag' => '0'
		), self::T_COMMENT);
	}

	public static function updateOwnComment(DbConnection $db, $commentId, $pollId, $userId, $comment) {
		self::ensureSchema($db);
		$commentId = (int) $commentId;
		$pollId = (int) $pollId;
		$userId = (int) $userId;
		$comment = trim((string) $comment);
		if ($commentId < 1 || $pollId < 1 || $userId < 1) {
			throw new Exception('Ungültiger Kommentar.');
		}
		if (strlen($comment) < 2 || strlen($comment) > 1000) {
			throw new Exception('Kommentarlänge ungültig.');
		}
		$r = $db->querySelect('id', self::T_COMMENT, 'id = %d AND poll_id = %d AND user_id = %d', array($commentId, $pollId, $userId), 1);
		$ok = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		if (!$ok) {
			throw new Exception('Kommentar nicht gefunden oder keine Berechtigung.');
		}
		$db->queryUpdate(array(
			'comment' => $comment,
			'updated_at' => (string) (int) getNowAsTimestamp(),
			'edited_flag' => '1'
		), self::T_COMMENT, 'id = %d', $commentId);
	}

	public static function deleteComment(DbConnection $db, $commentId) {
		self::ensureSchema($db);
		$commentId = (int) $commentId;
		if ($commentId > 0) {
			$db->queryDelete(self::T_COMMENT, 'id = %d', $commentId);
		}
	}

	public static function castVote(DbConnection $db, $pollId, $optionId, $userId) {
		self::ensureSchema($db);
		$pollId = (int) $pollId;
		$optionId = (int) $optionId;
		$userId = (int) $userId;
		if ($pollId < 1 || $optionId < 1 || $userId < 1) {
			throw new Exception('Ungültige Abstimmung.');
		}

		$or = $db->querySelect('id', self::T_OPTION, 'id = %d AND poll_id = %d', array($optionId, $pollId), 1);
		$ok = $or ? $or->fetch_array() : null;
		if ($or) {
			$or->free();
		}
		if (!$ok) {
			throw new Exception('Antwortoption nicht gefunden.');
		}

		$vr = $db->querySelect('id', self::T_VOTE, 'poll_id = %d AND user_id = %d', array($pollId, $userId), 1);
		$existing = $vr ? $vr->fetch_array() : null;
		if ($vr) {
			$vr->free();
		}
		if ($existing) {
			throw new Exception('Du hast bereits abgestimmt.');
		} else {
			$db->queryInsert(array(
				'poll_id' => (string) $pollId,
				'option_id' => (string) $optionId,
				'user_id' => (string) $userId,
				'created_at' => (string) (int) getNowAsTimestamp()
			), self::T_VOTE);
		}
	}

	public static function createPoll(DbConnection $db, $question, $description, array $options, $isActive, $startAt = 0, $endAt = 0) {
		self::ensureSchema($db);
		$question = trim((string) $question);
		$description = trim((string) $description);
		$cleanOptions = self::normalizeOptions($options);
		if ($question === '') {
			throw new Exception('Bitte eine Frage angeben.');
		}
		if (count($cleanOptions) < 2) {
			throw new Exception('Mindestens zwei Antwortoptionen sind erforderlich.');
		}
		$now = (int) getNowAsTimestamp();
		$db->queryInsert(array(
			'question' => $question,
			'description' => $description,
			'is_active' => ((int) $isActive === 1) ? '1' : '0',
			'start_at' => ((int) $startAt > 0) ? (string) ((int) $startAt) : '0',
			'end_at' => ((int) $endAt > 0) ? (string) ((int) $endAt) : '0',
			'created_at' => (string) $now,
			'updated_at' => (string) $now
		), self::T_POLL);
		$pollId = (int) $db->getLastInsertedId();
		self::replacePollOptions($db, $pollId, $cleanOptions);
		if ((int) $isActive === 1) {
			$db->queryUpdate(array('is_active' => '1'), self::T_POLL, 'id = %d', $pollId);
		}
		return $pollId;
	}

	public static function updatePoll(DbConnection $db, $pollId, $question, $description, array $options, $isActive, $startAt = 0, $endAt = 0) {
		self::ensureSchema($db);
		$pollId = (int) $pollId;
		$question = trim((string) $question);
		$description = trim((string) $description);
		$cleanOptions = self::normalizeOptions($options);
		if ($pollId < 1) {
			throw new Exception('Ungültige Umfrage-ID.');
		}
		if ($question === '') {
			throw new Exception('Bitte eine Frage angeben.');
		}
		if (count($cleanOptions) < 2) {
			throw new Exception('Mindestens zwei Antwortoptionen sind erforderlich.');
		}
		$db->queryUpdate(array(
			'question' => $question,
			'description' => $description,
			'is_active' => ((int) $isActive === 1) ? '1' : '0',
			'start_at' => ((int) $startAt > 0) ? (string) ((int) $startAt) : '0',
			'end_at' => ((int) $endAt > 0) ? (string) ((int) $endAt) : '0',
			'updated_at' => (string) (int) getNowAsTimestamp()
		), self::T_POLL, 'id = %d', $pollId);
		self::replacePollOptions($db, $pollId, $cleanOptions);
		if ((int) $isActive === 1) {
			$db->queryUpdate(array('is_active' => '1'), self::T_POLL, 'id = %d', $pollId);
		}
	}

	public static function deletePoll(DbConnection $db, $pollId) {
		self::ensureSchema($db);
		$pollId = (int) $pollId;
		if ($pollId < 1) {
			return;
		}
		$db->queryDelete(self::T_COMMENT, 'poll_id = %d', $pollId);
		$db->queryDelete(self::T_VOTE, 'poll_id = %d', $pollId);
		$db->queryDelete(self::T_OPTION, 'poll_id = %d', $pollId);
		$db->queryDelete(self::T_POLL, 'id = %d', $pollId);
	}

	public static function getPollsForAdmin(DbConnection $db) {
		self::ensureSchema($db);
		$sql = 'P.id, P.question, P.is_active, P.start_at, P.end_at, P.created_at, P.updated_at';
		$from = self::T_POLL . ' AS P';
		$r = $db->querySelect($sql, $from, '1=1 ORDER BY P.id DESC');
		$out = array();
		while ($row = $r->fetch_array()) {
			$pollId = (int) ($row['id'] ?? 0);
			$votes = 0;
			$comments = 0;
			if ($pollId > 0) {
				$vr = $db->querySelect('COUNT(*) AS hits', self::T_VOTE, 'poll_id = %d', $pollId, 1);
				$vrow = $vr ? $vr->fetch_array() : null;
				if ($vr) {
					$vr->free();
				}
				$votes = (int) ($vrow['hits'] ?? 0);

				$cr = $db->querySelect('COUNT(*) AS hits', self::T_COMMENT, 'poll_id = %d', $pollId, 1);
				$crow = $cr ? $cr->fetch_array() : null;
				if ($cr) {
					$cr->free();
				}
				$comments = (int) ($crow['hits'] ?? 0);
			}
			$row['vote_count'] = $votes;
			$row['comment_count'] = $comments;
			$out[] = $row;
		}
		$r->free();
		return $out;
	}

	public static function setActivePoll(DbConnection $db, $pollId) {
		self::ensureSchema($db);
		$pollId = (int) $pollId;
		$db->queryUpdate(array('is_active' => '0'), self::T_POLL, 'is_active = 1', array());
		if ($pollId > 0) {
			$db->queryUpdate(array('is_active' => '1'), self::T_POLL, 'id = %d', $pollId);
		}
	}

	public static function countPollComments(DbConnection $db, $pollId) {
		self::ensureSchema($db);
		$pollId = (int) $pollId;
		$r = $db->querySelect('COUNT(*) AS hits', self::T_COMMENT, 'poll_id = %d', $pollId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		return (int) ($row['hits'] ?? 0);
	}

	private static function replacePollOptions(DbConnection $db, $pollId, array $options) {
		$pollId = (int) $pollId;
		$db->queryDelete(self::T_OPTION, 'poll_id = %d', $pollId);
		$sort = 1;
		foreach ($options as $opt) {
			$db->queryInsert(array(
				'poll_id' => (string) $pollId,
				'option_text' => (string) $opt,
				'sort_order' => (string) $sort
			), self::T_OPTION);
			$sort++;
		}
	}

	private static function normalizeOptions(array $options) {
		$out = array();
		foreach ($options as $opt) {
			$t = trim((string) $opt);
			if ($t !== '') {
				$out[] = $t;
			}
		}
		return array_values(array_unique($out));
	}
}

?>
