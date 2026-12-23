<?php

class SportCourtDataService {
	const T_CASE = 'sport_court_case';
	const T_STATEMENT = 'sport_court_statement';
	const T_DECISION = 'sport_court_decision';
	const T_TRANSFER_BLOCK = 'sport_court_transfer_block';
	const T_MANAGER_BAN = 'sport_court_manager_ban';
	const T_JUDGMENT_TEMPLATE = 'sport_court_judgment_template';

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_CASE . "` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`federation_id` int(10) NOT NULL DEFAULT 0,
				`league_id` int(10) NOT NULL DEFAULT 0,
				`complainant_user_id` int(10) NOT NULL DEFAULT 0,
				`complainant_team_id` int(10) NOT NULL DEFAULT 0,
				`accused_user_id` int(10) NOT NULL DEFAULT 0,
				`accused_team_id` int(10) NOT NULL DEFAULT 0,
				`subject` varchar(180) NOT NULL DEFAULT '',
				`description` text NOT NULL,
				`evidence` text,
				`incident_ts` int(11) NOT NULL DEFAULT 0,
				`filed_ts` int(11) NOT NULL DEFAULT 0,
				`response_deadline_ts` int(11) NOT NULL DEFAULT 0,
				`expected_decision_ts` int(11) NOT NULL DEFAULT 0,
				`status` varchar(30) NOT NULL DEFAULT 'eingegangen',
				`is_valid` tinyint(1) NOT NULL DEFAULT 1,
				`invalid_reason` varchar(255) NOT NULL DEFAULT '',
				PRIMARY KEY (`id`),
				KEY `idx_sc_complainant` (`complainant_user_id`,`filed_ts`),
				KEY `idx_sc_accused` (`accused_user_id`,`filed_ts`),
				KEY `idx_sc_status` (`status`,`filed_ts`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);

		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_STATEMENT . "` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`case_id` int(10) NOT NULL DEFAULT 0,
				`author_user_id` int(10) NOT NULL DEFAULT 0,
				`author_team_id` int(10) NOT NULL DEFAULT 0,
				`statement` text NOT NULL,
				`created_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `idx_sc_stmt_case` (`case_id`,`created_at`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);

		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_DECISION . "` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`case_id` int(10) NOT NULL DEFAULT 0,
				`admin_user_id` int(10) NOT NULL DEFAULT 0,
				`decision_text` text NOT NULL,
				`sanction_warning` tinyint(1) NOT NULL DEFAULT 0,
				`sanction_fine_eur` int(11) NOT NULL DEFAULT 0,
				`sanction_points` int(10) NOT NULL DEFAULT 0,
				`sanction_transfer_block_days` int(10) NOT NULL DEFAULT 0,
				`sanction_manager_ban_days` int(10) NOT NULL DEFAULT 0,
				`sanction_competition_exclusion` tinyint(1) NOT NULL DEFAULT 0,
				`sanction_player_remove_id` int(10) NOT NULL DEFAULT 0,
				`sanction_transfer_annul_offer_id` int(10) NOT NULL DEFAULT 0,
				`sanction_transfer_annul_transfer_ids` varchar(255) NOT NULL DEFAULT '',
				`created_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `idx_sc_dec_case` (`case_id`,`created_at`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);

		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_TRANSFER_BLOCK . "` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`team_id` int(10) NOT NULL DEFAULT 0,
				`case_id` int(10) NOT NULL DEFAULT 0,
				`active` tinyint(1) NOT NULL DEFAULT 1,
				`until_ts` int(11) NOT NULL DEFAULT 0,
				`created_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `idx_sc_tb_team` (`team_id`,`active`,`until_ts`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_MANAGER_BAN . "` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`user_id` int(10) NOT NULL DEFAULT 0,
				`case_id` int(10) NOT NULL DEFAULT 0,
				`active` tinyint(1) NOT NULL DEFAULT 1,
				`until_ts` int(11) NOT NULL DEFAULT 0,
				`created_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `idx_sc_mb_user` (`user_id`,`active`,`until_ts`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_JUDGMENT_TEMPLATE . "` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`title` varchar(180) NOT NULL DEFAULT '',
				`body` text NOT NULL,
				`locale` varchar(5) NOT NULL DEFAULT 'de',
				`active` tinyint(1) NOT NULL DEFAULT 1,
				`created_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		@self::addColumnIfMissing($db, self::T_DECISION, 'sanction_manager_ban_days', "int(10) NOT NULL DEFAULT 0");
		@self::addColumnIfMissing($db, self::T_DECISION, 'sanction_competition_exclusion', "tinyint(1) NOT NULL DEFAULT 0");
		@self::addColumnIfMissing($db, self::T_DECISION, 'sanction_player_remove_id', "int(10) NOT NULL DEFAULT 0");
		@self::addColumnIfMissing($db, self::T_DECISION, 'sanction_transfer_annul_offer_id', "int(10) NOT NULL DEFAULT 0");
		@self::addColumnIfMissing($db, self::T_DECISION, 'sanction_transfer_annul_transfer_ids', "varchar(255) NOT NULL DEFAULT ''");
		@self::addColumnIfMissing($db, self::T_CASE, 'season_cycle_id', "int(10) unsigned NOT NULL DEFAULT 0 AFTER `id`");
		@self::addIndexIfMissing($db, self::T_CASE, 'idx_sc_season', '`season_cycle_id`,`filed_ts`');
	}

	public static function validateComplaintInput($subject, $description, $incidentTs) {
		$subject = trim((string) $subject);
		$description = trim((string) $description);
		$incidentTs = (int) $incidentTs;
		if (strlen($subject) < 1) {
			throw new Exception(getMessage('sportcourt_err_subject_required'));
		}
		if (strlen($description) < 10) {
			throw new Exception(getMessage('sportcourt_err_unclear'));
		}
		if ($incidentTs < 1 || $incidentTs > getNowAsTimestamp()) {
			throw new Exception(getMessage('sportcourt_err_invalid_incident_date'));
		}
		if (($incidentTs + (7 * 86400)) < getNowAsTimestamp()) {
			throw new Exception(getMessage('sportcourt_err_deadline'));
		}
	}

	public static function countComplaintsByUserInLastDays(DbConnection $db, $userId, $days) {
		self::ensureSchema($db);
		$since = getNowAsTimestamp() - (max(1, (int) $days) * 86400);
		$r = $db->querySelect('COUNT(*) AS c', self::T_CASE, 'complainant_user_id = %d AND filed_ts >= %d', array((int) $userId, (int) $since), 1);
		$row = $r->fetch_array();
		$r->free();
		return (int) ($row['c'] ?? 0);
	}

	public static function createComplaint(WebSoccer $websoccer, DbConnection $db, array $payload) {
		self::ensureSchema($db);
		$now = getNowAsTimestamp();
		$data = array(
			'federation_id' => (string) (int) ($payload['federation_id'] ?? 0),
			'league_id' => (string) (int) ($payload['league_id'] ?? 0),
			'complainant_user_id' => (string) (int) ($payload['complainant_user_id'] ?? 0),
			'complainant_team_id' => (string) (int) ($payload['complainant_team_id'] ?? 0),
			'accused_user_id' => (string) (int) ($payload['accused_user_id'] ?? 0),
			'accused_team_id' => (string) (int) ($payload['accused_team_id'] ?? 0),
			'subject' => substr((string) ($payload['subject'] ?? ''), 0, 180),
			'description' => (string) ($payload['description'] ?? ''),
			'evidence' => (string) ($payload['evidence'] ?? ''),
			'incident_ts' => (string) (int) ($payload['incident_ts'] ?? 0),
			'filed_ts' => (string) $now,
			'response_deadline_ts' => (string) ($now + (7 * 86400)),
			'expected_decision_ts' => (string) ($now + (14 * 86400)),
			'status' => 'eingegangen',
			'is_valid' => '1',
			'invalid_reason' => ''
		);
		if (self::hasCaseSeasonColumn($db)) {
			$data = array('season_cycle_id' => (string) (int) ($payload['season_cycle_id'] ?? self::getCurrentSeasonCycleId($db))) + $data;
		}
		$db->queryInsert($data, self::T_CASE);
		return (int) $db->getLastInsertedId();
	}

	public static function hasCaseSeasonColumn(DbConnection $db) {
		if (!self::tableExists($db, self::T_CASE)) {
			return false;
		}
		$check = @$db->connection->query("SHOW COLUMNS FROM `" . $db->connection->real_escape_string(self::T_CASE) . "` LIKE 'season_cycle_id'");
		$exists = ($check && $check->num_rows > 0);
		if ($check) {
			$check->free();
		}
		return $exists;
	}

	public static function getCurrentSeasonCycleId(DbConnection $db) {
		if (!self::tableExists($db, 'season_cycle')) {
			return 0;
		}
		$r = @$db->connection->query("SELECT `id` FROM `season_cycle` WHERE `status` = 'active' ORDER BY `id` DESC LIMIT 1");
		if ($r) {
			$row = $r->fetch_array();
			$r->free();
			if ($row && (int) ($row['id'] ?? 0) > 0) {
				return (int) $row['id'];
			}
		}
		$r = @$db->connection->query("SELECT `id` FROM `season_cycle` ORDER BY `id` DESC LIMIT 1");
		if ($r) {
			$row = $r->fetch_array();
			$r->free();
			if ($row && (int) ($row['id'] ?? 0) > 0) {
				return (int) $row['id'];
			}
		}
		return 0;
	}

	public static function getComplaintsByComplainant(DbConnection $db, $userId) {
		self::ensureSchema($db);
		$rows = array();
		$from = self::T_CASE . ' AS C LEFT JOIN verein AS T ON T.id = C.accused_team_id';
		$r = $db->querySelect('C.*,T.name AS accused_team_name', $from, 'C.complainant_user_id = %d ORDER BY C.id DESC', (int) $userId);
		while ($row = $r->fetch_array()) $rows[] = $row;
		$r->free();
		return $rows;
	}

	public static function getComplaintsAgainstUserOrTeam(DbConnection $db, $userId, $teamId) {
		self::ensureSchema($db);
		$rows = array();
		$from = self::T_CASE . ' AS C LEFT JOIN verein AS T ON T.id = C.complainant_team_id';
		$r = $db->querySelect('C.*,T.name AS complainant_team_name', $from,
			'(C.accused_user_id = %d OR C.accused_team_id = %d) ORDER BY C.id DESC',
			array((int) $userId, (int) $teamId));
		while ($row = $r->fetch_array()) $rows[] = $row;
		$r->free();
		return $rows;
	}

	public static function getDecisionCasesForUser(DbConnection $db, $userId, $teamId) {
		self::ensureSchema($db);
		$rows = array();
		$r = $db->querySelect('*', self::T_CASE,
			'(complainant_user_id = %d OR accused_user_id = %d OR complainant_team_id = %d OR accused_team_id = %d) AND (status = \'entscheidung\' OR status = \'abgelehnt\') ORDER BY id DESC',
			array((int) $userId, (int) $userId, (int) $teamId, (int) $teamId));
		while ($row = $r->fetch_array()) $rows[] = $row;
		$r->free();
		return $rows;
	}

	public static function addStatement(DbConnection $db, $caseId, $authorUserId, $authorTeamId, $statement) {
		self::ensureSchema($db);
		$caseId = (int) $caseId;
		$statement = trim((string) $statement);
		if ($caseId < 1 || strlen($statement) < 10) {
			throw new Exception(getMessage('sportcourt_err_unclear'));
		}
		$db->queryInsert(array(
			'case_id' => (string) $caseId,
			'author_user_id' => (string) (int) $authorUserId,
			'author_team_id' => (string) (int) $authorTeamId,
			'statement' => $statement,
			'created_at' => (string) getNowAsTimestamp()
		), self::T_STATEMENT);
		$db->queryUpdate(array('status' => 'stellungnahme'), self::T_CASE, 'id = %d', $caseId);
	}

	public static function getStatementsByCaseId(DbConnection $db, $caseId) {
		self::ensureSchema($db);
		$rows = array();
		$from = self::T_STATEMENT . ' AS S LEFT JOIN verein AS T ON T.id = S.author_team_id';
		$r = $db->querySelect('S.*,T.name AS author_team_name', $from, 'S.case_id = %d ORDER BY S.id ASC', (int) $caseId);
		while ($row = $r->fetch_array()) $rows[] = $row;
		$r->free();
		return $rows;
	}

	public static function getDecisionsByCaseId(DbConnection $db, $caseId) {
		self::ensureSchema($db);
		$rows = array();
		$r = $db->querySelect('*', self::T_DECISION, 'case_id = %d ORDER BY id DESC', (int) $caseId);
		while ($row = $r->fetch_array()) $rows[] = $row;
		$r->free();
		return $rows;
	}

	public static function getPublicJudgments(DbConnection $db, array $filter = array(), $limit = 200) {
		self::ensureSchema($db);
		$where = array("C.status = 'entscheidung'");
		if (!empty($filter['team_id'])) {
			$tid = (int) $filter['team_id'];
			$where[] = '(C.accused_team_id = ' . $tid . ' OR C.complainant_team_id = ' . $tid . ')';
		}
		if (!empty($filter['federation_id'])) {
			$where[] = 'C.federation_id = ' . (int) $filter['federation_id'];
		}
		$sql = "SELECT C.id AS case_id,C.subject,C.description,C.filed_ts,C.accused_team_id,C.complainant_team_id,
			T.name AS accused_team_name,TC.name AS complainant_team_name,
			C.federation_id,F.name AS federation_name,D.decision_text,D.created_at,
			D.sanction_warning,D.sanction_fine_eur,D.sanction_points,D.sanction_transfer_block_days,
			D.sanction_manager_ban_days,D.sanction_competition_exclusion,D.sanction_player_remove_id,D.sanction_transfer_annul_offer_id,D.sanction_transfer_annul_transfer_ids
			FROM `" . self::T_CASE . "` AS C
			INNER JOIN `" . self::T_DECISION . "` AS D ON D.case_id = C.id
			LEFT JOIN `verein` AS T ON T.id = C.accused_team_id
			LEFT JOIN `verein` AS TC ON TC.id = C.complainant_team_id
			LEFT JOIN `federation` AS F ON F.id = C.federation_id
			WHERE " . implode(' AND ', $where) . "
			ORDER BY D.id DESC
			LIMIT " . (int) max(1, min(500, (int) $limit));
		$rows = array();
		$res = $db->connection->query($sql);
		if ($res) {
			while ($row = $res->fetch_assoc()) $rows[] = $row;
			$res->free();
		}
		return $rows;
	}

	public static function applyDecisionAndSanctions(WebSoccer $websoccer, DbConnection $db, array $decision) {
		self::ensureSchema($db);
		$caseId = (int) ($decision['case_id'] ?? 0);
		$caseRes = $db->querySelect('*', self::T_CASE, 'id = %d', $caseId, 1);
		$case = $caseRes->fetch_array();
		$caseRes->free();
		if (!$case) {
			throw new Exception(getMessage('sportcourt_err_case_not_found'));
		}
		$text = trim((string) ($decision['decision_text'] ?? ''));
		if (strlen($text) < 10) {
			throw new Exception(getMessage('sportcourt_err_decision_reason_required'));
		}
		$warning = !empty($decision['sanction_warning']) ? 1 : 0;
		$fine = max(0, (int) ($decision['sanction_fine_eur'] ?? 0));
		$points = max(0, (int) ($decision['sanction_points'] ?? 0));
		$blockDays = max(0, (int) ($decision['sanction_transfer_block_days'] ?? 0));
		$managerBanDays = max(0, (int) ($decision['sanction_manager_ban_days'] ?? 0));
		$competitionExclusion = !empty($decision['sanction_competition_exclusion']) ? 1 : 0;
		$playerRemoveId = max(0, (int) ($decision['sanction_player_remove_id'] ?? 0));
		$transferAnnulOfferId = max(0, (int) ($decision['sanction_transfer_annul_offer_id'] ?? 0));
		$rawOfferIds = isset($decision['sanction_transfer_annul_offer_ids']) ? $decision['sanction_transfer_annul_offer_ids'] : array();
		if (!is_array($rawOfferIds)) {
			$rawOfferIds = array();
		}
		$transferAnnulOfferIds = self::normalizeIntIdList($rawOfferIds);
		if ($transferAnnulOfferId > 0 && !in_array($transferAnnulOfferId, $transferAnnulOfferIds, true)) {
			$transferAnnulOfferIds[] = $transferAnnulOfferId;
		}
		$rawTransferIds = isset($decision['sanction_transfer_annul_transfer_ids']) ? $decision['sanction_transfer_annul_transfer_ids'] : array();
		if (!is_array($rawTransferIds)) {
			$rawTransferIds = array();
		}
		$transferAnnulTransferIds = self::normalizeIntIdList($rawTransferIds);
		$db->queryInsert(array(
			'case_id' => (string) $caseId,
			'admin_user_id' => (string) (int) ($decision['admin_user_id'] ?? 0),
			'decision_text' => $text,
			'sanction_warning' => (string) $warning,
			'sanction_fine_eur' => (string) $fine,
			'sanction_points' => (string) $points,
			'sanction_transfer_block_days' => (string) $blockDays,
			'sanction_manager_ban_days' => (string) $managerBanDays,
			'sanction_competition_exclusion' => (string) $competitionExclusion,
			'sanction_player_remove_id' => (string) $playerRemoveId,
			'sanction_transfer_annul_offer_id' => (string) $transferAnnulOfferId,
			'sanction_transfer_annul_transfer_ids' => implode(',', $transferAnnulTransferIds),
			'created_at' => (string) getNowAsTimestamp()
		), self::T_DECISION);
		$db->queryUpdate(array('status' => 'entscheidung'), self::T_CASE, 'id = %d', $caseId);

		$accusedTeamId = (int) ($case['accused_team_id'] ?? 0);
		$leagueId = (int) ($case['league_id'] ?? 0);
		$federationId = (int) ($case['federation_id'] ?? 0);
		$accusedTeamName = '';
		if ($accusedTeamId > 0) {
			$tr = $db->querySelect('name', 'verein', 'id = %d', $accusedTeamId, 1);
			$trow = $tr->fetch_array();
			$tr->free();
			$accusedTeamName = (string) ($trow['name'] ?? '');
		}
		$federationName = 'Verband';
		if ($federationId > 0) {
			$fr = $db->querySelect('name', 'federation', 'id = %d', $federationId, 1);
			$frow = $fr->fetch_array();
			$fr->free();
			if ($frow) $federationName = (string) ($frow['name'] ?? $federationName);
		}
		$complainantTeamId = (int) ($case['complainant_team_id'] ?? 0);
		$complainantTeamName = self::resolveClubName($db, $complainantTeamId);
		if ($fine > 0 && $accusedTeamId > 0) {
			BankAccountDataService::debitAmount($websoccer, $db, $accusedTeamId, $fine, 'sportcourt_fine_subject', getConfig('projectname'));
			if (class_exists('FederationDataService') && $federationId > 0) {
				FederationDataService::emitAssociationMessage($db, array('league_id' => $leagueId, 'club_id' => $accusedTeamId, 'scope' => 'national'),
					'sportgericht_fine', 'de', array('ma1' => $accusedTeamName, 'betrag' => (string) $fine, 'liga' => ''), 'sportgericht');
				$fineClubCtx = '';
				if (strlen($complainantTeamName) && strlen($accusedTeamName)) {
					$fineClubCtx = $complainantTeamName . ' vs ' . $accusedTeamName . ': ';
				} elseif (strlen($accusedTeamName)) {
					$fineClubCtx = $accusedTeamName . ': ';
				}
				FederationDataService::addSocialEvent(
					$db,
					$federationId,
					'sportcourt_fine',
					'Sportgericht: Geldstrafe',
					$fineClubCtx . 'Geldstrafe ' . number_format((int) $fine, 0, ',', '.') . ' EUR.'
				);
				FederationDataService::distributeIncomeWithSink(
					$websoccer,
					$db,
					$federationId,
					$leagueId,
					$accusedTeamId,
					$fine,
					'income_fine',
					'Sportgericht-Geldstrafe (Beschwerdesystem)',
					array()
				);
			}
		}
		if ($points > 0 && $accusedTeamId > 0) {
			$rp = $db->querySelect('sa_punkte', 'verein', 'id = %d', $accusedTeamId, 1);
			$rowP = $rp->fetch_array();
			$rp->free();
			$current = $rowP ? (int) ($rowP['sa_punkte'] ?? 0) : 0;
			$db->queryUpdate(array('sa_punkte' => (string) ($current - $points)), 'verein', 'id = %d', $accusedTeamId);
			if (class_exists('FederationDataService') && $federationId > 0) {
				FederationDataService::emitAssociationMessage($db, array('league_id' => $leagueId, 'club_id' => $accusedTeamId, 'scope' => 'national'),
					'sportgericht_points', 'de', array('ma1' => $accusedTeamName, 'punkte' => $points, 'liga' => ''), 'sportgericht');
			}
		}
		if ($blockDays > 0 && $accusedTeamId > 0) {
			$until = getNowAsTimestamp() + ($blockDays * 86400);
			$db->queryInsert(array(
				'team_id' => (string) $accusedTeamId,
				'case_id' => (string) $caseId,
				'active' => '1',
				'until_ts' => (string) $until,
				'created_at' => (string) getNowAsTimestamp()
			), self::T_TRANSFER_BLOCK);
		}
		if ($managerBanDays > 0 && (int) ($case['accused_user_id'] ?? 0) > 0) {
			$db->queryInsert(array(
				'user_id' => (string) (int) $case['accused_user_id'],
				'case_id' => (string) $caseId,
				'active' => '1',
				'until_ts' => (string) (getNowAsTimestamp() + ($managerBanDays * 86400)),
				'created_at' => (string) getNowAsTimestamp()
			), self::T_MANAGER_BAN);
		}
		if ($competitionExclusion === 1 && $accusedTeamId > 0 && self::tableExists($db, 'federation_international_block')) {
			$db->queryInsert(array(
				'team_id' => (string) $accusedTeamId,
				'source_season_id' => '0',
				'source_league_id' => (string) $leagueId,
				'created_at' => (string) getNowAsTimestamp(),
				'consumed' => '0'
			), 'federation_international_block');
		}
		if ($playerRemoveId > 0 && $accusedTeamId > 0) {
			$pr = $db->querySelect('id,verein_id,status', 'spieler', 'id = %d', $playerRemoveId, 1);
			$p = $pr->fetch_array();
			$pr->free();
			if ($p && (int) ($p['verein_id'] ?? 0) === $accusedTeamId && (int) ($p['status'] ?? 0) === 1) {
				$db->queryUpdate(array('verein_id' => '0', 'status' => '0'), 'spieler', 'id = %d', $playerRemoveId);
			}
		}
		if (count($transferAnnulOfferIds) > 0 && self::tableExists($db, 'transfer_offer')) {
			foreach ($transferAnnulOfferIds as $offerId) {
				$db->queryUpdate(array('rejected_date' => (string) getNowAsTimestamp()), 'transfer_offer', 'id = %d', (int) $offerId);
				if (class_exists('SocialFeedDataService')) {
					try {
						SocialFeedDataService::publishTransferOfferEnded($websoccer, $db, (int) $offerId, 'club');
					} catch (Exception $e) {
						// fail open
					}
				}
			}
		}
		if (count($transferAnnulTransferIds) > 0 && self::tableExists($db, 'transfer')) {
			foreach ($transferAnnulTransferIds as $transferId) {
				self::annulCompletedTransfer($websoccer, $db, (int) $transferId);
			}
		}

		self::sendDecisionInbox($db, $case, $text, $fine, $points, $blockDays, $warning, $federationName, $managerBanDays, $competitionExclusion, $playerRemoveId, $transferAnnulOfferId, $transferAnnulTransferIds);
		if (class_exists('FederationDataService') && self::resolveFederationIdForSportCourtCase($db, $case) > 0) {
			$parts = array();
			if ($warning) {
				$parts[] = 'Verwarnung';
			}
			if ($fine > 0) {
				$parts[] = 'Geldstrafe ' . (int) $fine . ' EUR';
			}
			if ($points > 0) {
				$parts[] = 'Punkteabzug ' . (int) $points;
			}
			if ($blockDays > 0) {
				$parts[] = 'Transfersperre ' . (int) $blockDays . ' Tage';
			}
			if ($managerBanDays > 0) {
				$parts[] = 'Managersperre ' . (int) $managerBanDays . ' Tage';
			}
			if ($competitionExclusion === 1) {
				$parts[] = 'Wettbewerbsausschluss';
			}
			if ($playerRemoveId > 0) {
				$parts[] = 'Spielerentzug (ID ' . (int) $playerRemoveId . ')';
			}
			if ($transferAnnulOfferId > 0) {
				$parts[] = 'Transferannullierung (Angebot ' . (int) $transferAnnulOfferId . ')';
			}
			if (count($transferAnnulTransferIds) > 0) {
				$parts[] = 'Transfer-Rueckabwicklung (' . count($transferAnnulTransferIds) . ')';
			}
			$summary = count($parts) ? implode(', ', $parts) : 'ohne Strafe';
			self::pushFederationSocialForCase($db, $caseId, array('sanctions_line' => $summary));
		}
	}

	/**
	 * Admin: Postfach-Nachricht als „Sportgericht“ an Beschwerdeführer und/oder Beschuldigten (internes Briefe-System).
	 *
	 * @param string $recipient one of complainant, accused, both
	 * @throws Exception
	 */
	public static function sendAdminCourtMessage(DbConnection $db, $caseId, $recipient, $betreff, $nachricht) {
		self::ensureSchema($db);
		$caseId = (int) $caseId;
		$recipient = strtolower(trim((string) $recipient));
		if (!in_array($recipient, array('complainant', 'accused', 'both'), true)) {
			throw new Exception('invalid recipient');
		}
		$caseRes = $db->querySelect('*', self::T_CASE, 'id = %d', $caseId, 1);
		$case = $caseRes->fetch_array();
		$caseRes->free();
		if (!$case) {
			throw new Exception(getMessage('sportcourt_err_case_not_found'));
		}
		$betreff = substr(trim((string) $betreff), 0, 50);
		$nachricht = trim((string) $nachricht);
		if (strlen($betreff) < 1 || strlen($nachricht) < 1) {
			throw new Exception(getMessage('sportcourt_admin_msg_err_empty'));
		}
		$uids = array();
		$compl = (int) ($case['complainant_user_id'] ?? 0);
		$acc = (int) ($case['accused_user_id'] ?? 0);
		if ($recipient === 'complainant' || $recipient === 'both') {
			if ($compl > 0) {
				$uids[$compl] = true;
			}
		}
		if ($recipient === 'accused' || $recipient === 'both') {
			if ($acc > 0) {
				$uids[$acc] = true;
			}
		}
		if (empty($uids)) {
			throw new Exception(getMessage('sportcourt_admin_msg_err_recipient'));
		}
		$now = getNowAsTimestamp();
		$senderLabel = getMessage('sportcourt_sender_name');
		foreach (array_keys($uids) as $uid) {
			$uid = (int) $uid;
			$vid = 0;
			if ($uid === $compl) {
				$vid = (int) ($case['complainant_team_id'] ?? 0);
			} elseif ($uid === $acc) {
				$vid = (int) ($case['accused_team_id'] ?? 0);
			}
			$ins = array(
				'empfaenger_id' => (string) $uid,
				'absender_id' => '',
				'absender_name' => $senderLabel,
				'datum' => (string) $now,
				'betreff' => $betreff,
				'nachricht' => MessagesDataService::buildStructuredMessageContent($nachricht, array('category' => 'sportcourt', 'priority' => 'critical', 'action_required' => true)),
				'typ' => 'eingang',
			);
			MessagesDataService::mergeBriefeVereinId($db, $ins, $vid);
			$db->queryInsert($ins, 'briefe');
		}
	}

	private static function sendDecisionInbox(DbConnection $db, array $case, $reason, $fine, $points, $blockDays, $warning, $federationName, $managerBanDays, $competitionExclusion, $playerRemoveId, $transferAnnulOfferId, array $transferAnnulTransferIds = array()) {
		$caseId = (int) ($case['id'] ?? 0);
		$complUid = (int) ($case['complainant_user_id'] ?? 0);
		$accUid = (int) ($case['accused_user_id'] ?? 0);
		$lines = array();
		$lines[] = $federationName . ': Das Sportgericht hat entschieden (Fall #' . $caseId . ').';
		$lines[] = 'Begruendung: ' . (string) $reason;
		$lines[] = '';
		$lines[] = 'Massnahmen:';
		if ($warning) $lines[] = '- Verwarnung';
		if ($fine > 0) $lines[] = '- Geldstrafe: ' . (int) $fine . ' EUR';
		if ($points > 0) $lines[] = '- Punkteabzug: ' . (int) $points;
		if ($blockDays > 0) $lines[] = '- Transfersperre: ' . (int) $blockDays . ' Tage';
		if ($managerBanDays > 0) $lines[] = '- Managersperre: ' . (int) $managerBanDays . ' Tage';
		if ((int) $competitionExclusion === 1) $lines[] = '- Wettbewerbsausschluss';
		if ((int) $playerRemoveId > 0) $lines[] = '- Spielerentzug (ID ' . (int) $playerRemoveId . ')';
		if ((int) $transferAnnulOfferId > 0) $lines[] = '- Transferannullierung (Angebot ' . (int) $transferAnnulOfferId . ')';
		if (count($transferAnnulTransferIds) > 0) $lines[] = '- Rueckabgewickelte Transfers: ' . implode(', ', array_map('intval', $transferAnnulTransferIds));
		$msg = MessagesDataService::buildStructuredMessageContent(implode("\n", $lines), array(
			'category' => 'sportcourt', 'priority' => 'critical', 'action_required' => true,
			'context' => array('title' => 'Sportgericht', 'name' => $federationName, 'subtitle' => 'Fall #' . $caseId),
			'facts' => array(array('label' => 'Geldstrafe', 'value' => (string) (int) $fine . ' €'), array('label' => 'Punkteabzug', 'value' => (string) (int) $points), array('label' => 'Transfersperre', 'value' => (string) (int) $blockDays . ' Tage'))
		));
		$now = getNowAsTimestamp();
		$subject = $federationName . ': Entscheidung zu Fall #' . $caseId;
		$senderLabel = getMessage('sportcourt_sender_name');
		foreach (array($complUid, $accUid) as $uid) {
			if ((int) $uid < 1) continue;
			$uid = (int) $uid;
			$vid = ($uid === (int) $complUid) ? (int) ($case['complainant_team_id'] ?? 0) : (int) ($case['accused_team_id'] ?? 0);
			$ins = array(
				'empfaenger_id' => (string) $uid,
				'absender_id' => '',
				'absender_name' => $senderLabel,
				'datum' => (string) $now,
				'betreff' => substr($subject, 0, 50),
				'nachricht' => $msg,
				'typ' => 'eingang'
			);
			MessagesDataService::mergeBriefeVereinId($db, $ins, $vid);
			$db->queryInsert($ins, 'briefe');
		}
	}

	public static function isTransferBlocked(DbConnection $db, $teamId) {
		self::ensureSchema($db);
		$teamId = (int) $teamId;
		if ($teamId < 1) return false;
		$now = getNowAsTimestamp();
		@$db->connection->query("UPDATE `" . self::T_TRANSFER_BLOCK . "` SET active = 0 WHERE active = 1 AND until_ts > 0 AND until_ts < " . (int) $now);
		$r = $db->querySelect('id', self::T_TRANSFER_BLOCK, 'team_id = %d AND active = 1 AND (until_ts = 0 OR until_ts >= %d)', array($teamId, $now), 1);
		$row = $r->fetch_array();
		$r->free();
		return (bool) $row;
	}

	public static function isManagerBanned(DbConnection $db, $userId) {
		self::ensureSchema($db);
		$userId = (int) $userId;
		if ($userId < 1) return false;
		$now = getNowAsTimestamp();
		@$db->connection->query("UPDATE `" . self::T_MANAGER_BAN . "` SET active = 0 WHERE active = 1 AND until_ts > 0 AND until_ts < " . (int) $now);
		$r = $db->querySelect('id', self::T_MANAGER_BAN, 'user_id = %d AND active = 1 AND (until_ts = 0 OR until_ts >= %d)', array($userId, $now), 1);
		$row = $r->fetch_array();
		$r->free();
		return (bool) $row;
	}

	public static function setCaseStatus(DbConnection $db, $caseId, $status) {
		self::ensureSchema($db);
		$allowed = array('eingegangen', 'in_pruefung', 'stellungnahme', 'entscheidung', 'abgelehnt');
		$status = strtolower(trim((string) $status));
		if (!in_array($status, $allowed, true)) {
			throw new Exception('invalid status');
		}
		$db->queryUpdate(array('status' => $status), self::T_CASE, 'id = %d', (int) $caseId);
	}

	/**
	 * Admin: Betreff und Sachverhalt (Beschreibung) eines Falls nachträglich anpassen.
	 *
	 * @throws Exception
	 */
	public static function updateCaseNarrative(DbConnection $db, $caseId, $subject, $description) {
		self::ensureSchema($db);
		$caseId = (int) $caseId;
		if ($caseId < 1) {
			throw new Exception(getMessage('sportcourt_err_case_not_found'));
		}
		$subject = substr(trim((string) $subject), 0, 180);
		$description = trim((string) $description);
		if (strlen($subject) < 1) {
			throw new Exception(getMessage('sportcourt_err_subject_required'));
		}
		if (strlen($description) < 1) {
			throw new Exception(getMessage('sportcourt_admin_description_required'));
		}
		$db->queryUpdate(array(
			'subject' => $subject,
			'description' => $description,
		), self::T_CASE, 'id = %d', $caseId);
	}

	/**
	 * Verbands-Social-Feed: Sportgericht mit beteiligten Vereinen, Vortrag (Beschreibung) und Urteilstext.
	 *
	 * @param array $options Reserviert (z. B. sanctions_line von applyDecision); aktuell ungenutzt.
	 */
	public static function pushFederationSocialForCase(DbConnection $db, $caseId, array $options = array()) {
		self::ensureSchema($db);
		if (!class_exists('FederationDataService')) {
			return;
		}
		$caseId = (int) $caseId;
		if ($caseId < 1) {
			return;
		}
		$cr = $db->querySelect('*', self::T_CASE, 'id = %d', $caseId, 1);
		$case = $cr->fetch_array();
		$cr->free();
		if (!$case) {
			return;
		}
		$federationId = self::resolveFederationIdForSportCourtCase($db, $case);
		if ($federationId < 1) {
			return;
		}
		$complName = self::resolveClubName($db, (int) ($case['complainant_team_id'] ?? 0));
		$accName = self::resolveClubName($db, (int) ($case['accused_team_id'] ?? 0));
		$decs = self::getDecisionsByCaseId($db, $caseId);
		$hasDecision = !empty($decs[0]['decision_text']) && strlen(trim((string) $decs[0]['decision_text']));
		$hasDesc = strlen(trim((string) ($case['description'] ?? ''))) > 0;
		if (!$hasDesc && !$hasDecision && strlen($accName) < 1 && strlen($complName) < 1) {
			return;
		}
		$frn = $db->querySelect('name', 'federation', 'id = %d', $federationId, 1);
		$frow = $frn->fetch_array();
		$frn->free();
		$fedName = trim((string) ($frow['name'] ?? ''));
		if ($fedName === '') {
			$fedName = 'Verband';
		}
		$targetClub = strlen($accName) ? $accName : $complName;
		if (strlen($targetClub)) {
			$announce = 'Offiziell: Der ' . $fedName . ' hat ein Urteil gegen Verein ' . $targetClub . ' gesprochen.';
		} else {
			$announce = 'Offiziell: Der ' . $fedName . ' hat ein Urteil im Sportgerichtsverfahren (Fall #' . $caseId . ') gesprochen.';
		}
		$evCtx = self::resolveCaseEventLogContext($db, $case);
		FederationDataService::logFederationEvent($db, array(
			'federation_id' => $federationId,
			'category' => 'sportgericht',
			'message_text' => $announce,
			'template_key' => 'sportgericht_decision',
			'league_id' => ((int) ($evCtx['league_id'] ?? 0) > 0) ? (int) $evCtx['league_id'] : null,
			'club_id' => ((int) ($evCtx['club_id'] ?? 0) > 0) ? (int) $evCtx['club_id'] : null,
			'country_code' => strlen((string) ($evCtx['country_code'] ?? '')) ? (string) $evCtx['country_code'] : null,
			'match_id' => null,
		));
		FederationDataService::addSocialEvent($db, $federationId, 'sportcourt_decision',
			'Sportgericht: Entscheidung',
			$announce);
	}

	/**
	 * Veröffentlicht Falltext + Urteil als neuen Foren-Thread (WoltLab-API, siehe WoltLabForumBridgeService).
	 *
	 * @param int $boardIdOverride >0 nutzt diese Board-ID; sonst woltlab_forum_board_id_sportcourt, sonst woltlab_forum_board_id
	 * @return array{ok:bool,error?:string,url?:string,threadId?:int,httpCode?:int}
	 */
	public static function publishCaseToWoltLabForum(DbConnection $db, $caseId, $boardIdOverride = 0) {
		self::ensureSchema($db);
		$caseId = (int) $caseId;
		if ($caseId < 1) {
			return array('ok' => false, 'error' => getMessage('sportcourt_err_case_not_found'));
		}
		if (!class_exists('WoltLabForumBridgeService')) {
			return array('ok' => false, 'error' => 'WoltLabForumBridgeService');
		}
		$boardId = (int) $boardIdOverride;
		if ($boardId < 1) {
			$boardId = (int) getConfig('woltlab_forum_board_id_sportcourt', 0);
		}
		if ($boardId < 1) {
			$boardId = (int) getConfig('woltlab_forum_board_id', 0);
		}
		if ($boardId < 1) {
			return array('ok' => false, 'error' => getMessage('sportcourt_admin_forum_no_board'));
		}
		$cr = $db->querySelect('*', self::T_CASE, 'id = %d', $caseId, 1);
		$case = $cr->fetch_array();
		$cr->free();
		if (!$case) {
			return array('ok' => false, 'error' => getMessage('sportcourt_err_case_not_found'));
		}
		$federationName = '';
		$fid = self::resolveFederationIdForSportCourtCase($db, $case);
		if ($fid > 0) {
			$fr = $db->querySelect('name', 'federation', 'id = %d', $fid, 1);
			$frow = $fr->fetch_array();
			$fr->free();
			$federationName = (string) ($frow['name'] ?? '');
		}
		$complName = self::resolveClubName($db, (int) ($case['complainant_team_id'] ?? 0));
		$accName = self::resolveClubName($db, (int) ($case['accused_team_id'] ?? 0));
		$subject = trim((string) ($case['subject'] ?? ''));
		$description = trim((string) ($case['description'] ?? ''));
		$decs = self::getDecisionsByCaseId($db, $caseId);
		$decisionText = '';
		if (!empty($decs[0]['decision_text'])) {
			$decisionText = trim((string) $decs[0]['decision_text']);
		}
		$h = function ($s) {
			return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
		};
		$title = '[Sportgericht] Fall #' . $caseId;
		if (strlen($subject)) {
			$title .= ': ' . $subject;
		}
		if (strlen($title) > 140) {
			$title = rtrim(substr($title, 0, 137)) . '...';
		}
		$parts = array();
		$parts[] = '<strong>' . $h(self::woltLabForumFieldCaption('federation-announcements_col_federation')) . ':</strong> ' . $h(strlen($federationName) ? $federationName : '–');
		$parts[] = '<strong>' . $h(self::woltLabForumFieldCaption('sportcourt_judgment_row_complainant')) . ':</strong> ' . $h(strlen($complName) ? $complName : '–');
		$parts[] = '<strong>' . $h(self::woltLabForumFieldCaption('sportcourt_judgment_row_accused')) . ':</strong> ' . $h(strlen($accName) ? $accName : '–');
		$parts[] = '<strong>' . $h(self::woltLabForumFieldCaption('sportcourt_col_status')) . ':</strong> ' . $h((string) ($case['status'] ?? ''));
		$parts[] = '<br />';
		if (strlen($description)) {
			$parts[] = '<strong>' . $h(self::woltLabForumFieldCaption('sportcourt_judgment_case_body')) . '</strong><br />' . nl2br($h(self::truncatePlainText($description, 12000)));
			$parts[] = '<br />';
		}
		if (strlen($decisionText)) {
			$parts[] = '<strong>' . $h(self::woltLabForumFieldCaption('sportcourt_judgment_decision_text')) . '</strong><br />' . nl2br($h(self::truncatePlainText($decisionText, 12000)));
		}
		if (strlen($description) < 1 && strlen($decisionText) < 1) {
			return array('ok' => false, 'error' => getMessage('sportcourt_admin_forum_empty_body'));
		}
		$message = implode('<br />', $parts);
		return WoltLabForumBridgeService::publishSquadThread(array(
			'boardId' => $boardId,
			'title' => $title,
			'message' => $message,
		));
	}

	private static function resolveClubName(DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return '';
		}
		$tr = $db->querySelect('name', 'verein', 'id = %d', $teamId, 1);
		$trow = $tr->fetch_array();
		$tr->free();
		return (string) ($trow['name'] ?? '');
	}

	/**
	 * Verbands-ID für Feed/Forum: zuerst Fall, sonst Liga des beschuldigten bzw. beschwerdeführenden Vereins.
	 */
	private static function resolveFederationIdForSportCourtCase(DbConnection $db, array $case) {
		$fid = (int) ($case['federation_id'] ?? 0);
		if ($fid > 0) {
			return $fid;
		}
		$leagueId = (int) ($case['league_id'] ?? 0);
		if ($leagueId < 1) {
			$tid = (int) ($case['accused_team_id'] ?? 0);
			if ($tid < 1) {
				$tid = (int) ($case['complainant_team_id'] ?? 0);
			}
			if ($tid > 0) {
				$lr = $db->querySelect('liga_id', 'verein', 'id = %d', $tid, 1);
				$lrow = $lr->fetch_array();
				$lr->free();
				$leagueId = (int) ($lrow['liga_id'] ?? 0);
			}
		}
		if ($leagueId > 0) {
			$fr = $db->querySelect('federation_id', 'liga', 'id = %d', $leagueId, 1);
			$frow = $fr->fetch_array();
			$fr->free();
			$fid = (int) ($frow['federation_id'] ?? 0);
		}
		return $fid;
	}

	/**
	 * Kontext für federation_event_log (Verbandsmeldungen + Social-Feed-Einblendung).
	 *
	 * @return array{league_id:int,club_id:int,country_code:string}
	 */
	private static function resolveCaseEventLogContext(DbConnection $db, array $case) {
		$clubId = (int) ($case['accused_team_id'] ?? 0);
		$leagueId = (int) ($case['league_id'] ?? 0);
		if ($leagueId < 1 && $clubId > 0) {
			$lr = $db->querySelect('liga_id', 'verein', 'id = %d', $clubId, 1);
			$lrow = $lr->fetch_array();
			$lr->free();
			$leagueId = (int) ($lrow['liga_id'] ?? 0);
		}
		$country = '';
		if ($leagueId > 0) {
			$gr = $db->querySelect('land', 'liga', 'id = %d', $leagueId, 1);
			$grow = $gr->fetch_array();
			$gr->free();
			$land = strtoupper(trim((string) ($grow['land'] ?? '')));
			if (strlen($land) >= 2 && strlen($land) <= 3 && preg_match('/^[A-Z]+$/', $land)) {
				$country = $land;
			}
		}
		return array('league_id' => $leagueId, 'club_id' => $clubId, 'country_code' => $country);
	}

	/**
	 * Admin/CLI lädt oft nur adminmessages — Frontend-Keys fehlen dann in $msg (???key??? im Forum).
	 */
	private static function woltLabForumFieldCaption($messageKey) {
		$messageKey = (string) $messageKey;
		if (function_exists('hasMessage') && hasMessage($messageKey)) {
			return getMessage($messageKey);
		}
		$lang = 'de';
		if (function_exists('getCurrentLanguage')) {
			$lang = strtolower((string) getCurrentLanguage());
		}
		$map = array(
			'federation-announcements_col_federation' => array('de' => 'Verband', 'en' => 'Federation'),
			'sportcourt_judgment_row_complainant' => array('de' => 'Beschwerdeführer (Verein)', 'en' => 'Complainant (club)'),
			'sportcourt_judgment_row_accused' => array('de' => 'Beschuldigter (Verein)', 'en' => 'Accused (club)'),
			'sportcourt_col_status' => array('de' => 'Status', 'en' => 'Status'),
			'sportcourt_judgment_case_body' => array('de' => 'Sachverhalt', 'en' => 'Case summary'),
			'sportcourt_judgment_decision_text' => array('de' => 'Urteil / Begründung', 'en' => 'Decision / reasoning'),
		);
		if (!isset($map[$messageKey])) {
			return $messageKey;
		}
		$branch = ($lang === 'en') ? 'en' : 'de';
		return $map[$messageKey][$branch];
	}

	private static function truncatePlainText($text, $maxLen) {
		$text = trim((string) $text);
		$maxLen = (int) $maxLen;
		if ($maxLen < 8 || strlen($text) <= $maxLen) {
			return $text;
		}
		return rtrim(substr($text, 0, $maxLen - 3)) . '...';
	}

	private static function normalizeIntIdList($value) {
		$ids = array();
		if (!is_array($value)) {
			$raw = trim((string) $value);
			$value = strlen($raw) ? explode(',', $raw) : array();
		}
		foreach ($value as $item) {
			$id = (int) $item;
			if ($id > 0) {
				$ids[$id] = true;
			}
		}
		return array_keys($ids);
	}

	private static function annulCompletedTransfer(WebSoccer $websoccer, DbConnection $db, $transferId) {
		$transferId = (int) $transferId;
		if ($transferId < 1) {
			return;
		}
		$tr = $db->querySelect('*', 'transfer', 'id = %d', $transferId, 1);
		$t = $tr->fetch_array();
		$tr->free();
		if (!$t) {
			return;
		}

		$playerId = (int) ($t['spieler_id'] ?? 0);
		$sellerClubId = (int) ($t['seller_club_id'] ?? 0);
		$buyerClubId = (int) ($t['buyer_club_id'] ?? 0);
		$isLoan = ((string) ($t['directtransfer_is_loan'] ?? '0') === '1');
		$installments = max(1, (int) ($t['installment_seasons'] ?? 1));
		$now = getNowAsTimestamp();

		if ($playerId > 0 && $sellerClubId > 0 && $buyerClubId > 0) {
			$pr = $db->querySelect('id,verein_id,status', 'spieler', 'id = %d', $playerId, 1);
			$p = $pr->fetch_array();
			$pr->free();
			if ($p && (int) ($p['status'] ?? 0) === 1 && (int) ($p['verein_id'] ?? 0) === $buyerClubId) {
				$db->queryUpdate(array('verein_id' => (string) $sellerClubId, 'last_team_change_date' => (string) $now), 'spieler', 'id = %d', $playerId);
			}
		}

		foreach (array((int) ($t['directtransfer_player1'] ?? 0), (int) ($t['directtransfer_player2'] ?? 0)) as $exchangePlayerId) {
			if ($exchangePlayerId < 1 || $sellerClubId < 1 || $buyerClubId < 1) {
				continue;
			}
			$er = $db->querySelect('id,verein_id,status', 'spieler', 'id = %d', $exchangePlayerId, 1);
			$ep = $er->fetch_array();
			$er->free();
			if ($ep && (int) ($ep['status'] ?? 0) === 1 && (int) ($ep['verein_id'] ?? 0) === $sellerClubId) {
				$db->queryUpdate(array('verein_id' => (string) $buyerClubId, 'last_team_change_date' => (string) $now), 'spieler', 'id = %d', $exchangePlayerId);
			}
		}

		$amount = (int) ($t['directtransfer_amount'] ?? 0);
		if (!$isLoan && $amount > 0 && $sellerClubId > 0 && $buyerClubId > 0 && $installments <= 1) {
			$sellerName = '';
			$buyerName = '';
			$sr = $db->querySelect('name', 'verein', 'id = %d', $sellerClubId, 1);
			$srow = $sr->fetch_array();
			$sr->free();
			if ($srow) $sellerName = (string) ($srow['name'] ?? '');
			$br = $db->querySelect('name', 'verein', 'id = %d', $buyerClubId, 1);
			$brow = $br->fetch_array();
			$br->free();
			if ($brow) $buyerName = (string) ($brow['name'] ?? '');
			BankAccountDataService::debitAmount($websoccer, $db, $sellerClubId, $amount, 'sportcourt_transfer_annul_subject', strlen($buyerName) ? $buyerName : getConfig('projectname'), $playerId);
			BankAccountDataService::creditAmount($websoccer, $db, $buyerClubId, $amount, 'sportcourt_transfer_annul_subject', strlen($sellerName) ? $sellerName : getConfig('projectname'), $playerId);
		}

		if ($installments > 1 && class_exists('AdvancedTransferDataService')) {
			AdvancedTransferDataService::ensureTransferInstallmentLogSchema($db);
			@$db->connection->query(
				"UPDATE `transfer_installment_plan`
				 SET `status` = 'cancelled'
				 WHERE `status` = 'active'
				   AND `player_id` = " . (int) $playerId . "
				   AND `seller_club_id` = " . (int) $sellerClubId . "
				   AND `buyer_club_id` = " . (int) $buyerClubId
			);
		}
	}

	private static function tableExists(DbConnection $db, $table) {
		$res = $db->connection->query("SHOW TABLES LIKE '" . $db->connection->real_escape_string((string) $table) . "'");
		$ok = ($res && $res->num_rows > 0);
		if ($res) $res->free();
		return $ok;
	}

	private static function addColumnIfMissing(DbConnection $db, $table, $column, $ddl) {
		$check = $db->connection->query("SHOW COLUMNS FROM `" . $db->connection->real_escape_string((string) $table) . "` LIKE '" . $db->connection->real_escape_string((string) $column) . "'");
		$exists = ($check && $check->num_rows > 0);
		if ($check) $check->free();
		if (!$exists) {
			$db->connection->query("ALTER TABLE `" . $db->connection->real_escape_string((string) $table) . "` ADD `" . $db->connection->real_escape_string((string) $column) . "` " . $ddl);
		}
	}

	private static function addIndexIfMissing(DbConnection $db, $table, $index, $columns) {
		$check = $db->connection->query("SHOW INDEX FROM `" . $db->connection->real_escape_string((string) $table) . "` WHERE Key_name = '" . $db->connection->real_escape_string((string) $index) . "'");
		$exists = ($check && $check->num_rows > 0);
		if ($check) $check->free();
		if (!$exists) {
			$db->connection->query("ALTER TABLE `" . $db->connection->real_escape_string((string) $table) . "` ADD KEY `" . $db->connection->real_escape_string((string) $index) . "` (" . $columns . ")");
		}
	}
}

?>
