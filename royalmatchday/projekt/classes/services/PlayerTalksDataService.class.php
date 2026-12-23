<?php
class PlayerTalksDataService {

	const T_TALK = 'player_talk';
	const T_TALK_MESSAGE = 'player_talk_message';

	/** @var bool */
	private static $_schemaEnsured = false;

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (class_exists('DatabaseMigrationService')
				&& DatabaseMigrationService::shouldSkipLegacyRuntimeSchema($db)) return;
		if (self::$_schemaEnsured) return;
		self::$_schemaEnsured = true;

		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_TALK . "` (
				`id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
				`team_id` INT(10) UNSIGNED NOT NULL,
				`player_id` INT(10) UNSIGNED NOT NULL,
				`talk_type` ENUM('more_playtime') NOT NULL,
				`score` TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
				`escalation_level` TINYINT(2) UNSIGNED NOT NULL DEFAULT 0,
				`is_leader` TINYINT(1) NOT NULL DEFAULT 0,
				`status` ENUM('open','resolved') NOT NULL DEFAULT 'open',
				`decision` ENUM('promise','wait','deny') DEFAULT NULL,
				`public_channel` VARCHAR(16) NOT NULL DEFAULT '',
				`public_created_at` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`created_at` INT(10) UNSIGNED NOT NULL,
				`resolved_at` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `idx_team_status` (`team_id`,`status`),
				KEY `idx_team_created` (`team_id`,`created_at`),
				KEY `idx_player` (`player_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);

		// upgrades
		$res = @$db->connection->query("SHOW COLUMNS FROM `" . self::T_TALK . "` LIKE 'public_channel'");
		if ($res && !$res->num_rows) {
			@$db->connection->query("ALTER TABLE `" . self::T_TALK . "` ADD COLUMN `public_channel` VARCHAR(16) NOT NULL DEFAULT '' AFTER `decision`");
		}
		if ($res) @$res->free();
		$res2 = @$db->connection->query("SHOW COLUMNS FROM `" . self::T_TALK . "` LIKE 'public_created_at'");
		if ($res2 && !$res2->num_rows) {
			@$db->connection->query("ALTER TABLE `" . self::T_TALK . "` ADD COLUMN `public_created_at` INT(10) UNSIGNED NOT NULL DEFAULT 0 AFTER `public_channel`");
		}
		if ($res2) @$res2->free();

		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_TALK_MESSAGE . "` (
				`talk_id` INT(10) UNSIGNED NOT NULL,
				`message_id` INT(10) UNSIGNED NOT NULL,
				PRIMARY KEY (`talk_id`),
				UNIQUE KEY `uniq_message` (`message_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
	}

	public static function isEnabled() {
		return ((int) getConfig('player_talks_enabled', 1) === 1);
	}

	public static function maxPerWeekPerClub() {
		return max(1, min(3, (int) getConfig('player_talks_max_per_week', 1)));
	}

	public static function publicEnabled() {
		return ((int) getConfig('player_talks_public_enabled', 1) === 1);
	}

	public static function publicMaxPerWeekGlobal() {
		return max(0, min(20, (int) getConfig('player_talks_public_max_per_week', 3)));
	}

	private static function publicMaxPerWeekByChannel($channel) {
		$channel = (string) $channel;
		if ($channel === 'social') return max(0, min(20, (int) getConfig('player_talks_public_max_per_week_social', 2)));
		if ($channel === 'newsmagazine') return max(0, min(20, (int) getConfig('player_talks_public_max_per_week_newsmagazine', 1)));
		if ($channel === 'interview') return max(0, min(20, (int) getConfig('player_talks_public_max_per_week_interview', 1)));
		return 0;
	}

	private static function channelWeight($channel) {
		$channel = (string) $channel;
		if ($channel === 'social') return max(0, (int) getConfig('player_talks_public_weight_social', 60));
		if ($channel === 'newsmagazine') return max(0, (int) getConfig('player_talks_public_weight_newsmagazine', 25));
		if ($channel === 'interview') return max(0, (int) getConfig('player_talks_public_weight_interview', 15));
		return 0;
	}

	private static function channelEnabled($channel) {
		$channel = (string) $channel;
		if ($channel === 'social') return true;
		if ($channel === 'newsmagazine') return ((int) getConfig('player_talks_public_newsmagazine_enabled', 1) === 1);
		if ($channel === 'interview') return ((int) getConfig('player_talks_public_interview_enabled', 1) === 1);
		return false;
	}

	private static function leakPct($isLeader, $decision) {
		$isLeader = (int) $isLeader === 1;
		$decision = (string) $decision;
		if ($decision === 'promise') return 0;
		if ($isLeader) {
			return ($decision === 'deny')
				? (int) getConfig('player_talks_leak_pct_leader_deny', 35)
				: (int) getConfig('player_talks_leak_pct_leader_wait', 20);
		}
		return ($decision === 'deny')
			? (int) getConfig('player_talks_leak_pct_normal_deny', 12)
			: (int) getConfig('player_talks_leak_pct_normal_wait', 6);
	}

	public static function weekSeconds() {
		return 7 * 86400;
	}

	public static function clampSat($v) {
		$v = (int) $v;
		return max(1, min(99, $v));
	}

	/** @return array<string,mixed>|null */
	public static function getOpenTalkOfTeam(DbConnection $db, $teamId) {
		self::ensureSchema($db);
		$r = $db->querySelect('*', self::T_TALK, "team_id = %d AND status = 'open' ORDER BY created_at DESC,id DESC", (int) $teamId, 1);
		$row = $r->fetch_array();
		$r->free();
		return $row ? $row : null;
	}

	public static function countTalksOfTeamWithinSeconds(DbConnection $db, $teamId, $seconds) {
		self::ensureSchema($db);
		$seconds = max(60, (int) $seconds);
		$from = getNowAsTimestamp() - $seconds;
		$r = $db->querySelect('COUNT(*) AS hits', self::T_TALK, 'team_id = %d AND created_at >= %d', array((int) $teamId, (int) $from), 1);
		$row = $r->fetch_array();
		$r->free();
		return (int) ($row['hits'] ?? 0);
	}

	/** @return array<string,mixed> */
	public static function getTalkByMessageId(DbConnection $db, $messageId) {
		self::ensureSchema($db);
		$messageId = (int) $messageId;
		if ($messageId < 1) return array();
		$from = self::T_TALK_MESSAGE . ' AS M INNER JOIN ' . self::T_TALK . ' AS T ON T.id = M.talk_id';
		$r = $db->querySelect('T.*', $from, 'M.message_id = %d', $messageId, 1);
		$row = $r->fetch_array();
		$r->free();
		return $row ? $row : array();
	}

	/**
	 * Entry point: called after league match completes.
	 * Creates max 1 talk per 7 days per club and only if no open talk exists.
	 */
	public static function maybeCreateWeeklyTalkForTeam(WebSoccer $websoccer, DbConnection $db, $teamId) {
		self::ensureSchema($db);
		if (!self::isEnabled()) return;
		$teamId = (int) $teamId;
		if ($teamId < 1) return;

		if (self::getOpenTalkOfTeam($db, $teamId)) return;
		if (self::countTalksOfTeamWithinSeconds($db, $teamId, self::weekSeconds()) >= self::maxPerWeekPerClub()) return;

		if (!class_exists('PlayersDataService') || !class_exists('TeamsDataService')) return;
		$players = PlayersDataService::getPlayersOfTeamById($websoccer, $db, $teamId);
		if (!count($players)) return;

		$candidate = self::pickMorePlaytimeCandidate($websoccer, $db, $teamId, $players);
		if (!$candidate) return;

		self::createMorePlaytimeTalk($websoccer, $db, $teamId, $candidate, $players);
	}

	/** @return array<string,mixed>|null */
	private static function pickMorePlaytimeCandidate(WebSoccer $websoccer, DbConnection $db, $teamId, array $playersById) {
		$players = array_values($playersById);
		if (!count($players)) return null;

		// compute team strength avg
		$sumStr = 0;
		$n = 0;
		$maxMatches = 1;
		foreach ($players as $p) {
			$sumStr += (int) ($p['strength'] ?? 0);
			$n++;
			$maxMatches = max($maxMatches, (int) ($p['st_matches'] ?? 0));
		}
		$avgStr = ($n > 0) ? ($sumStr / $n) : 50;

		// pick someone with low usage but high strength vs team
		$best = null;
		$bestScore = 0;
		foreach ($players as $p) {
			$pid = (int) ($p['id'] ?? 0);
			if ($pid < 1) continue;
			$used = (int) ($p['st_matches'] ?? 0);
			$usePct = ($maxMatches > 0) ? (($used / $maxMatches) * 100.0) : 0.0;
			if ($usePct >= 35.0) continue; // not "wenig Einsätze"

			$str = (int) ($p['strength'] ?? 0);
			$sat = (int) ($p['strength_satisfaction'] ?? 50);

			// dissatisfaction score (simplified MVP): playtime weight + strength mismatch
			$playComponent = (100.0 - $usePct) * 0.4; // low use => higher
			$gap = max(0.0, ($str - $avgStr));
			$gapComponent = min(30.0, $gap) * 0.3;
			$satComponent = (50.0 - min(99.0, max(1.0, $sat))) * 0.2;
			$score = (int) round($playComponent + $gapComponent + $satComponent);
			if ($score >= 35 && $score > $bestScore) {
				$bestScore = $score;
				$best = $p;
			}
		}
		return $best;
	}

	private static function createMorePlaytimeTalk(WebSoccer $websoccer, DbConnection $db, $teamId, array $player, array $playersById) {
		$teamId = (int) $teamId;
		$pid = (int) ($player['id'] ?? 0);
		if ($pid < 1) return;

		$isLeader = 0;
		if (class_exists('TeamHierarchyService') && class_exists('TeamsDataService')) {
			try {
				$captainId = TeamsDataService::getTeamCaptainIdOfTeam($websoccer, $db, $teamId);
				$h = TeamHierarchyService::buildHierarchy($websoccer, $db, $playersById, $captainId, '', '');
				foreach (array('hierarchy_tier_leadership', 'hierarchy_tier_very', 'hierarchy_tier_influential') as $k) {
					if (empty($h[$k]) || !is_array($h[$k])) continue;
					foreach ($h[$k] as $row) {
						if ((int) ($row['id'] ?? 0) === $pid) {
							$isLeader = 1;
							break 2;
						}
					}
				}
			} catch (\Throwable $e) {
			}
		}

		$playerName = self::formatPlayerName($player);
		$subject = getMessage('player_talk_msg_subject_more_playtime', $playerName);
		$content = getMessage('player_talk_msg_body_more_playtime', $playerName);
		$senderName = getMessage('player_talk_sender_advisor', $playerName);

		$now = $websoccer->getNowAsTimestamp();

		// insert talk
		$score = 60; // MVP constant severity (real score in next iteration)
		$db->queryInsert(array(
			'team_id' => (string) $teamId,
			'player_id' => (string) $pid,
			'talk_type' => 'more_playtime',
			'score' => (string) $score,
			'escalation_level' => '0',
			'is_leader' => (string) $isLeader,
			'status' => 'open',
			'created_at' => (string) $now,
		), self::T_TALK);
		$talkId = (int) $db->getLastInsertedId();

		// insert message into inbox only (system sender)
		$briefe = array(
			'empfaenger_id' => (string) (int) $websoccer->getUser()->id,
			'absender_id' => null,
			'absender_name' => $senderName,
			'datum' => (string) $now,
			'betreff' => $subject,
			'nachricht' => MessagesDataService::buildStructuredMessageContent($content, array(
				'category' => 'players', 'priority' => 'critical', 'action_required' => true,
				'context' => array('title' => 'Spieler', 'name' => $senderName, 'subtitle' => 'Persönliches Gespräch')
			)),
			'gelesen' => '0',
			'typ' => 'eingang',
		);
		MessagesDataService::mergeBriefeVereinId($db, $briefe, $teamId);
		$db->queryInsert($briefe, 'briefe');
		$messageId = (int) $db->getLastInsertedId();

		$db->queryInsert(array(
			'talk_id' => (string) $talkId,
			'message_id' => (string) $messageId,
		), self::T_TALK_MESSAGE);
	}

	private static function formatPlayerName(array $p) {
		$pn = trim((string) ($p['pseudonym'] ?? ''));
		if (strlen($pn)) return $pn;
		$fn = trim((string) ($p['firstname'] ?? ''));
		$ln = trim((string) ($p['lastname'] ?? ''));
		$name = trim($fn . ' ' . $ln);
		return strlen($name) ? $name : 'Spieler';
	}

	public static function applyDecision(WebSoccer $websoccer, DbConnection $db, $talkId, $teamId, $decision) {
		self::ensureSchema($db);
		$talkId = (int) $talkId;
		$teamId = (int) $teamId;
		$decision = (string) $decision;
		if ($talkId < 1 || $teamId < 1) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}
		$r = $db->querySelect('*', self::T_TALK, 'id = %d AND team_id = %d', array($talkId, $teamId), 1);
		$t = $r->fetch_array();
		$r->free();
		if (!$t || (string) ($t['status'] ?? '') !== 'open') {
			throw new Exception(getMessage('player_talk_err_not_open'));
		}

		$pid = (int) ($t['player_id'] ?? 0);
		if ($pid < 1) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}

		$now = $websoccer->getNowAsTimestamp();

		// effects on player
		$pr = $db->querySelect('w_zufriedenheit,w_selbstvertrauen', 'spieler', 'id = %d', $pid, 1);
		$p = $pr->fetch_array();
		$pr->free();
		$curSat = (int) ($p['w_zufriedenheit'] ?? 50);
		$curConf = (int) ($p['w_selbstvertrauen'] ?? 50);

		$dSat = 0;
		$dConf = 0;
		if ($decision === 'promise') {
			$dSat = 6;
			$dConf = 3;
		} elseif ($decision === 'wait') {
			$dSat = -2;
			$dConf = -1;
		} else { // deny
			$decision = 'deny';
			$dSat = -6;
			$dConf = -3;
		}

		$newSat = self::clampSat($curSat + $dSat);
		$newConf = self::clampSat($curConf + $dConf);
		$db->queryUpdate(array('w_zufriedenheit' => (string) $newSat, 'w_selbstvertrauen' => (string) $newConf), 'spieler', 'id = %d', $pid);

		// leader negative -> light squad ripple
		$isLeader = ((int) ($t['is_leader'] ?? 0) === 1);
		if ($isLeader && $decision !== 'promise') {
			$delta = ($decision === 'deny') ? -5 : -2;
			$db->connection->query(
				'UPDATE spieler SET w_zufriedenheit = GREATEST(1, LEAST(99, COALESCE(w_zufriedenheit,50) + (' . (int) $delta . '))) WHERE verein_id = ' . (int) $teamId . ' AND status = 1'
			);
		}

		$db->queryUpdate(array(
			'status' => 'resolved',
			'decision' => $decision,
			'resolved_at' => (string) $now,
		), self::T_TALK, 'id = %d', $talkId);

		// Optional: make only some talks public (unique), mostly for leaders & negative outcomes.
		self::maybePublishPublicCoverage($websoccer, $db, $t, $decision);
	}

	private static function maybePublishPublicCoverage(WebSoccer $websoccer, DbConnection $db, array $talkRow, $decision) {
		if (!self::publicEnabled()) return;
		$pub = trim((string) ($talkRow['public_channel'] ?? ''));
		if (strlen($pub)) return; // already public

		$maxGlobal = self::publicMaxPerWeekGlobal();
		if ($maxGlobal < 1) return;
		$globalCount = self::countPublicWithinSeconds($db, '', self::weekSeconds());
		if ($globalCount >= $maxGlobal) return;

		$pct = self::leakPct((int) ($talkRow['is_leader'] ?? 0), (string) $decision);
		$pct = max(0, min(100, (int) $pct));
		if ($pct < 1) return;
		if (mt_rand(1, 100) > $pct) return;

		// choose exactly ONE channel
		$candidates = array();
		foreach (array('social', 'newsmagazine', 'interview') as $ch) {
			if (!self::channelEnabled($ch)) continue;
			$maxCh = self::publicMaxPerWeekByChannel($ch);
			if ($maxCh < 1) continue;
			$cnt = self::countPublicWithinSeconds($db, $ch, self::weekSeconds());
			if ($cnt >= $maxCh) continue;
			$w = self::channelWeight($ch);
			if ($w > 0) $candidates[$ch] = $w;
		}
		if (!count($candidates)) return;

		$channel = self::pickWeightedKey($candidates);
		if (!$channel) return;

		$teamId = (int) ($talkRow['team_id'] ?? 0);
		$playerId = (int) ($talkRow['player_id'] ?? 0);
		if ($teamId < 1 || $playerId < 1) return;

		// names
		$tr = $db->querySelect('name', 'verein', 'id = %d', $teamId, 1);
		$trow = $tr->fetch_array();
		$tr->free();
		$clubName = (string) ($trow['name'] ?? '');
		$pr = $db->querySelect('vorname,nachname,kunstname', 'spieler', 'id = %d', $playerId, 1);
		$prow = $pr->fetch_array();
		$pr->free();
		$playerName = $prow ? trim((string) ($prow['kunstname'] ?: (($prow['vorname'] ?? '') . ' ' . ($prow['nachname'] ?? '')))) : 'Spieler';

		if ($channel === 'social') {
			if (!class_exists('SocialFeedDataService')) return;
			// pick journalist
			$jr = $db->querySelect('id', SocialFeedDataService::T_JOURNALIST, 'enabled = 1 ORDER BY activity DESC, credibility DESC', null, 1);
			$j = $jr ? $jr->fetch_array() : null;
			if ($jr) $jr->free();
			$jid = $j ? (int) ($j['id'] ?? 0) : 0;
			if ($jid < 1) return;

			$tpl = array(
				'🚨 Unruhe bei {ma1}: {sp1} fordert mehr Spielzeit.',
				'Gerüchte um {sp1}: Beim {ma1} soll es Unzufriedenheit wegen Einsatzzeiten geben.',
				'Kabinenfunk: {sp1} ist beim {ma1} nicht glücklich mit seiner Rolle.',
			);
			if ((int) ($talkRow['is_leader'] ?? 0) === 1) {
				$tpl[] = '🔥 Führungsspieler {sp1} soll intern Druck machen – Unruhe beim {ma1}.';
			}
			$text = strtr($tpl[array_rand($tpl)], array('{ma1}' => $clubName, '{sp1}' => $playerName));
			$postId = SocialFeedDataService::createRumorPost(
				$db,
				$teamId,
				$jid,
				'player_talk',
				$playerId,
				0,
				$text,
				mt_rand(55, 85),
				$websoccer->getNowAsTimestamp(),
				((int) ($talkRow['is_leader'] ?? 0) === 1) ? 'insider' : 'normal'
			);
			if ($postId > 0) {
				self::markPublic($db, (int) ($talkRow['id'] ?? 0), 'social', $websoccer->getNowAsTimestamp());
			}
			return;
		}

		// newsmagazine/interview: create ONE article in the current matchday issue.
		if (!class_exists('NewsmagazineService') || !class_exists('MatchesDataService')) return;
		NewsmagazineService::ensureSchema($db);
		$leagueId = self::leagueIdOfTeam($db, $teamId);
		$seasonId = self::currentSeasonIdOfLeague($db, $leagueId);
		$matchday = (int) MatchesDataService::getMatchdayNumberOfTeam($websoccer, $db, $teamId);
		if ($leagueId < 1 || $seasonId < 1 || $matchday < 1) return;

		$ir = $db->querySelect(
			'id',
			'newsmagazine_issue',
			'liga_id = %d AND saison_id = %d AND spieltag = %d ORDER BY id DESC',
			array((int) $leagueId, (int) $seasonId, (int) $matchday),
			1
		);
		$issue = $ir ? $ir->fetch_array() : null;
		if ($ir) $ir->free();
		$issueId = $issue ? (int) ($issue['id'] ?? 0) : 0;
		if ($issueId < 1) return;

		$isLeader = ((int) ($talkRow['is_leader'] ?? 0) === 1);
		if ($channel === 'newsmagazine') {
			$title = ($isLeader ? 'Unruhe in der Kabine: ' : 'Unzufriedenheit: ') . $playerName;
			$bodyTpl = array(
				'Beim {ma1} gibt es Anzeichen von Unzufriedenheit: {sp1} soll intern mehr Spielzeit eingefordert haben. Ob der Trainer reagiert, bleibt abzuwarten.',
				'{sp1} fühlt sich beim {ma1} bereit für mehr Verantwortung. Hinter den Kulissen soll es bereits ein Gespräch gegeben haben.',
			);
			if ($isLeader) {
				$bodyTpl[] = 'Ausgerechnet ein Führungsspieler sorgt für Gesprächsstoff: {sp1} ist beim {ma1} unzufrieden mit seiner Rolle – das könnte Folgen für die Kabine haben.';
			}
			$body = strtr($bodyTpl[array_rand($bodyTpl)], array('{ma1}' => $clubName, '{sp1}' => $playerName));
			$db->queryInsert(array(
				'issue_id' => (string) $issueId,
				'category_key' => 'rumor',
				'title' => $title,
				'body' => $body,
				'sort_order' => '95',
				'source_kind' => 'auto'
			), 'newsmagazine_article');
			self::markPublic($db, (int) ($talkRow['id'] ?? 0), 'newsmagazine', $websoccer->getNowAsTimestamp());
			return;
		}

		if ($channel === 'interview') {
			$title = '🎤 ' . $playerName . ': „Ich will mehr Verantwortung“';
			$quoteTpl = array(
				'„Ich respektiere Entscheidungen, aber ich will mehr Minuten auf dem Platz. Ich fühle mich bereit.“',
				'„Ich arbeite hart und will das auch zeigen dürfen. Ich brauche mehr Vertrauen.“',
			);
			if ($isLeader) {
				$quoteTpl[] = '„Ich bin niemand, der stänkert – aber als Führungsspieler erwarte ich Verantwortung auf dem Platz.“';
			}
			$quote = $quoteTpl[array_rand($quoteTpl)];
			$ctx = 'Im Umfeld des ' . $clubName . ' sorgt die Personalie ' . $playerName . ' für Gesprächsstoff.';
			$body = $quote . "\n\n" . $ctx;
			$db->queryInsert(array(
				'issue_id' => (string) $issueId,
				'category_key' => 'interview',
				'title' => $title,
				'body' => $body,
				'sort_order' => '96',
				'source_kind' => 'auto'
			), 'newsmagazine_article');
			self::markPublic($db, (int) ($talkRow['id'] ?? 0), 'interview', $websoccer->getNowAsTimestamp());
			return;
		}
	}

	private static function markPublic(DbConnection $db, $talkId, $channel, $ts) {
		$talkId = (int) $talkId;
		if ($talkId < 1) return;
		$db->queryUpdate(array('public_channel' => (string) $channel, 'public_created_at' => (string) (int) $ts), self::T_TALK, 'id = %d', $talkId);
	}

	private static function countPublicWithinSeconds(DbConnection $db, $channel, $seconds) {
		$seconds = max(60, (int) $seconds);
		$from = getNowAsTimestamp() - $seconds;
		$where = 'public_created_at >= %d';
		$params = array((int) $from);
		$ch = trim((string) $channel);
		if (strlen($ch)) {
			$where .= " AND public_channel = '%s'";
			$params[] = $ch;
		}
		$r = $db->querySelect('COUNT(*) AS c', self::T_TALK, $where, $params, 1);
		$row = $r->fetch_array();
		$r->free();
		return (int) ($row['c'] ?? 0);
	}

	private static function pickWeightedKey(array $weights) {
		$total = 0;
		foreach ($weights as $w) $total += max(0, (int) $w);
		if ($total < 1) return null;
		$roll = mt_rand(1, $total);
		$acc = 0;
		foreach ($weights as $k => $w) {
			$acc += max(0, (int) $w);
			if ($roll <= $acc) return (string) $k;
		}
		return (string) array_key_first($weights);
	}

	private static function leagueIdOfTeam(DbConnection $db, $teamId) {
		$r = $db->querySelect('liga_id', 'verein', 'id = %d', (int) $teamId, 1);
		$row = $r->fetch_array();
		$r->free();
		return (int) ($row['liga_id'] ?? 0);
	}

	private static function currentSeasonIdOfLeague(DbConnection $db, $leagueId) {
		$leagueId = (int) $leagueId;
		if ($leagueId < 1) return 0;
		$r = $db->querySelect('id', 'saison', 'liga_id = %d AND beendet = \'0\'', $leagueId, 1);
		$row = $r->fetch_array();
		$r->free();
		return (int) ($row['id'] ?? 0);
	}
}
