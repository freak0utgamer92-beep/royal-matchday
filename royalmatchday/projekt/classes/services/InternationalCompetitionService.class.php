<?php

class InternationalCompetitionService {
	const T_QUAL = 'international_competition_qualification';
	const T_PAYOUT = 'international_competition_payout_log';
	const T_UEFA_DIST = 'international_competition_uefa_distribution_log';
	const T_ARCHIVE = 'international_competition_archive';
	const T_SEASON_POOL_LOG = 'international_competition_season_pool_log';
	const T_TV_CONTRACT = 'international_competition_tv_contract';
	const T_TV_PAYOUT = 'international_competition_tv_payout_log';
	const T_LEAGUE_RULE = 'league_international_qualification_rule';
	const T_RUNTIME_REPAIR = 'international_competition_runtime_repair';
	const LEGACY_DYNAMIC_FORMAT_REPAIR_KEY = 'dynamic-format-20260831';

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_QUAL . "` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`season_id` int(10) NOT NULL DEFAULT 0,
				`season_name` varchar(32) NOT NULL DEFAULT '',
				`league_id` int(10) NOT NULL DEFAULT 0,
				`team_id` int(10) NOT NULL DEFAULT 0,
				`rank_pos` int(10) NOT NULL DEFAULT 0,
				`competition` varchar(16) NOT NULL DEFAULT '',
				`created_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uniq_qual` (`season_id`,`team_id`,`competition`),
				KEY `idx_qual_season_comp` (`season_id`,`competition`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_PAYOUT . "` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`season_id` int(10) NOT NULL DEFAULT 0,
				`competition_name` varchar(64) NOT NULL DEFAULT '',
				`round_name` varchar(64) NOT NULL DEFAULT '',
				`team_id` int(10) NOT NULL DEFAULT 0,
				`amount` int(11) NOT NULL DEFAULT 0,
				`created_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uniq_payout` (`season_id`,`competition_name`,`round_name`,`team_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_UEFA_DIST . "` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`season_id` int(10) NOT NULL DEFAULT 0,
				`federation_id` int(10) NOT NULL DEFAULT 0,
				`amount_total` int(11) NOT NULL DEFAULT 0,
				`team_count` int(10) NOT NULL DEFAULT 0,
				`amount_per_team` int(11) NOT NULL DEFAULT 0,
				`created_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uniq_dist` (`season_id`,`federation_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_ARCHIVE . "` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`season_id` int(10) NOT NULL DEFAULT 0,
				`season_name` varchar(32) NOT NULL DEFAULT '',
				`competition_code` varchar(16) NOT NULL DEFAULT '',
				`competition_name` varchar(64) NOT NULL DEFAULT '',
				`winner_team_id` int(10) NOT NULL DEFAULT 0,
				`finalist_team_id` int(10) NOT NULL DEFAULT 0,
				`top_scorer_player_id` int(10) NOT NULL DEFAULT 0,
				`top_scorer_goals` int(10) NOT NULL DEFAULT 0,
				`top_assist_player_id` int(10) NOT NULL DEFAULT 0,
				`top_assist_assists` int(10) NOT NULL DEFAULT 0,
				`best_player_id` int(10) NOT NULL DEFAULT 0,
				`created_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uniq_arch` (`season_id`,`competition_code`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_SEASON_POOL_LOG . "` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`season_id` int(10) NOT NULL DEFAULT 0,
				`pool_key` varchar(32) NOT NULL DEFAULT '',
				`federation_id` int(10) NOT NULL DEFAULT 0,
				`amount` bigint(20) NOT NULL DEFAULT 0,
				`created_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uniq_pool` (`season_id`,`pool_key`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_TV_CONTRACT . "` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`competition_code` varchar(8) NOT NULL DEFAULT '',
				`competition_name` varchar(64) NOT NULL DEFAULT '',
				`tv_partner` varchar(120) NOT NULL DEFAULT '',
				`start_season_seq` int(10) NOT NULL DEFAULT 0,
				`end_season_seq` int(10) NOT NULL DEFAULT 0,
				`duration_seasons` smallint(5) NOT NULL DEFAULT 3,
				`annual_value` bigint(20) NOT NULL DEFAULT 0,
				`club_share_pct` smallint(5) NOT NULL DEFAULT 70,
				`federation_share_pct` smallint(5) NOT NULL DEFAULT 20,
				`fifa_share_pct` smallint(5) NOT NULL DEFAULT 10,
				`created_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `idx_int_tv_contract` (`competition_code`,`start_season_seq`,`end_season_seq`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_TV_PAYOUT . "` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`season_id` int(10) NOT NULL DEFAULT 0,
				`competition_code` varchar(8) NOT NULL DEFAULT '',
				`contract_id` int(10) NOT NULL DEFAULT 0,
				`team_id` int(10) NOT NULL DEFAULT 0,
				`country_code` varchar(8) NOT NULL DEFAULT '',
				`equal_amount` int(11) NOT NULL DEFAULT 0,
				`performance_amount` int(11) NOT NULL DEFAULT 0,
				`marketpool_amount` int(11) NOT NULL DEFAULT 0,
				`total_amount` int(11) NOT NULL DEFAULT 0,
				`created_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uniq_int_tv_payout` (`season_id`,`competition_code`,`contract_id`,`team_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_LEAGUE_RULE . "` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`league_id` int(10) NOT NULL DEFAULT 0,
				`rank_from` tinyint(3) unsigned NOT NULL DEFAULT 1,
				`rank_to` tinyint(3) unsigned NOT NULL DEFAULT 1,
				`competition_code` varchar(16) NOT NULL DEFAULT '',
				`active` tinyint(1) NOT NULL DEFAULT 1,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uniq_league_qualification_rule` (`league_id`,`rank_from`,`rank_to`,`competition_code`),
				KEY `idx_league_qualification_lookup` (`league_id`,`active`,`rank_from`,`rank_to`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_RUNTIME_REPAIR . "` (
				`repair_key` varchar(64) NOT NULL,
				`season_ids` varchar(255) NOT NULL DEFAULT '',
				`league_matches_before` int(10) unsigned NOT NULL DEFAULT 0,
				`league_matches_after` int(10) unsigned NOT NULL DEFAULT 0,
				`executed_at` int(10) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY (`repair_key`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
		);
	}

	private static function canonicalSeasonId(DbConnection $db, $seasonId) {
		$seasonId = (int) $seasonId;
		if ($seasonId < 1) {
			return 0;
		}
		$hasCycle = self::columnExists($db, 'saison', 'season_cycle_id');
		$res = $db->querySelect($hasCycle ? 'name,season_cycle_id' : 'name', 'saison', 'id = %d', $seasonId, 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		$cycleId = (int) ($row['season_cycle_id'] ?? 0);
		if ($hasCycle && $cycleId > 0) {
			$canonical = $db->querySelect('S.id', 'saison AS S INNER JOIN liga AS L ON L.id=S.liga_id', 'S.season_cycle_id=%d AND (L.is_reserve IS NULL OR L.is_reserve=0) ORDER BY S.id ASC', $cycleId, 1);
			$canonicalRow = $canonical ? $canonical->fetch_array() : null;
			if ($canonical) $canonical->free();
			return $canonicalRow ? (int) ($canonicalRow['id'] ?? $seasonId) : $seasonId;
		}
		$seasonName = trim((string) ($row['name'] ?? ''));
		if ($seasonName === '') {
			return $seasonId;
		}
		$canonical = $db->querySelect(
			'S.id',
			'saison AS S INNER JOIN liga AS L ON L.id = S.liga_id',
			"S.name = '%s' AND (L.is_reserve IS NULL OR L.is_reserve = 0) ORDER BY S.id ASC",
			$seasonName,
			1
		);
		$canonicalRow = $canonical ? $canonical->fetch_array() : null;
		if ($canonical) {
			$canonical->free();
		}
		return $canonicalRow ? (int) ($canonicalRow['id'] ?? $seasonId) : $seasonId;
	}

	private static function mergeQualificationRowsIntoCanonicalSeason(DbConnection $db, $seasonId) {
		$seasonId = self::canonicalSeasonId($db, (int) $seasonId);
		if ($seasonId < 1) {
			return 0;
		}
        if (self::tableExists($db,'rmd_season_competition_step')) {
            $prepared=$db->querySelect('reference_id','rmd_season_competition_step',
                "stage='qualification' AND reference_id=%d",$seasonId,1);
            $exists=$prepared->fetch_assoc();
            $prepared->free();
            if ($exists) return $seasonId;
        }
		$res = $db->querySelect('name', 'saison', 'id = %d', $seasonId, 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		$seasonName = trim((string) ($row['name'] ?? ''));
		if ($seasonName === '') {
			return $seasonId;
		}
		// Bei einem neuen Master-Zyklus stammen die Teilnehmer aus der zuletzt
		// beendeten Qualifikation. Der frühere Namensvergleich funktionierte nur,
		// solange jede Spielzeit wieder "2026" hieß; Saison 1 -> Saison 2 braucht
		// eine echte Übernahme auf die neue kanonische Saison-ID.
		$countResult = @$db->connection->query("SELECT COUNT(*) AS hits FROM `" . self::T_QUAL . "` WHERE season_id=" . $seasonId);
		$countRow = $countResult ? $countResult->fetch_assoc() : null;
		if ($countResult) $countResult->free();
		if ((int) ($countRow['hits'] ?? 0) > 0) return $seasonId;
		$sourceResult = @$db->connection->query("SELECT season_id FROM `" . self::T_QUAL . "` WHERE season_id<>" . $seasonId . " GROUP BY season_id ORDER BY MAX(created_at) DESC,season_id DESC LIMIT 1");
		$sourceRow = $sourceResult ? $sourceResult->fetch_assoc() : null;
		if ($sourceResult) $sourceResult->free();
		$sourceSeasonId = (int) ($sourceRow['season_id'] ?? 0);
		if ($sourceSeasonId < 1) return $seasonId;
		$nameEscaped = $db->connection->real_escape_string($seasonName);
		$sql = "INSERT IGNORE INTO `" . self::T_QUAL . "`"
			. " (`season_id`,`season_name`,`league_id`,`team_id`,`rank_pos`,`competition`,`created_at`)"
			. " SELECT " . $seasonId . ",`season_name`,`league_id`,`team_id`,`rank_pos`,`competition`,`created_at`"
			. " FROM `" . self::T_QUAL . "` WHERE `season_id`=" . $sourceSeasonId;
		@$db->connection->query($sql);
		@$db->connection->query("UPDATE `" . self::T_QUAL . "` SET season_name='" . $nameEscaped . "' WHERE season_id=" . $seasonId);
		return $seasonId;
	}

	public static function processAutomation(WebSoccer $websoccer, DbConnection $db, $seasonId, array $options = array()) {
		if (!getConfig('intcomp_enabled', 1) || !self::rolloverAllowsAutomation($db,(int)$seasonId,$options)) return;
		self::ensureSchema($db);
		$seasonId = self::mergeQualificationRowsIntoCanonicalSeason($db, (int) $seasonId);
		$seasonSeq = self::seasonSeqBySeasonId($db, (int) $seasonId);
		$startSeq = max(1, (int) getConfig('intcomp_start_season_seq', 2));
		if ($seasonSeq > 0 && $seasonSeq < $startSeq) {
			return;
		}
		if (empty($options['rmd_planning']) || !self::usesCoreQualification($db,(int)$seasonId)) {
			self::processInternationalTvRights($websoccer, $db, (int) $seasonId);
		}
		$only = isset($options['competition']) ? trim((string) $options['competition']) : '';
		if ($only !== 'el' && $only !== 'ecl') {
			self::tryGenerateLeaguePhase($db, (int) $seasonId, 'cl', $options);
			self::tryAdvanceCompetition($websoccer, $db, (int) $seasonId, self::cupName('cl'), $options);
			self::updateArchiveIfFinalDone($db, (int) $seasonId, 'cl');
		}
		if ($only !== 'cl' && $only !== 'ecl') {
			self::tryGenerateLeaguePhase($db, (int) $seasonId, 'el', $options);
			self::tryAdvanceCompetition($websoccer, $db, (int) $seasonId, self::cupName('el'), $options);
			self::updateArchiveIfFinalDone($db, (int) $seasonId, 'el');
		}
		if ((self::usesCoreQualification($db, (int)$seasonId) || (int)getConfig('intcomp_ecl_enabled',0) === 1) && $only !== 'cl' && $only !== 'el') {
			self::tryGenerateLeaguePhase($db, (int) $seasonId, 'ecl', $options);
			self::tryAdvanceCompetition($websoccer, $db, (int) $seasonId, self::cupName('ecl'), $options);
			self::updateArchiveIfFinalDone($db, (int) $seasonId, 'ecl');
		}
		if (!self::usesCoreQualification($db,(int)$seasonId)) {
			self::tryGenerateSuperCup($db, (int) $seasonId, $options);
		}
		self::updateArchiveIfFinalDone($db, (int) $seasonId, 'sc');
	}

	public static function processAutomationForCurrentSeason(WebSoccer $websoccer, DbConnection $db) {
		$r = $db->querySelect('id', 'saison', "beendet = '0' ORDER BY id DESC", array(), 1);
		$row = $r->fetch_array();
		$r->free();
		$seasonId = (int) ($row['id'] ?? 0);
		if ($seasonId > 0) {
			self::processAutomation($websoccer, $db, $seasonId);
		}
	}

	public static function completedLeagueMatchCount(DbConnection $db) {
		$result = @$db->connection->query(
			"SELECT COUNT(*) AS total FROM `spiel` M INNER JOIN `liga` L ON L.id=M.liga_id "
			. "WHERE M.`spieltyp`='Ligaspiel' AND M.`berechnet`='1' "
			. "AND (L.is_reserve IS NULL OR L.is_reserve=0) AND COALESCE(L.visibility_mode,'active')='active'"
		);
		$row = $result ? $result->fetch_assoc() : null;
		if ($result) $result->free();
		return (int) ($row['total'] ?? 0);
	}

	/**
	 * Repairs the already running 2026-08 installation once, after the next
	 * simulation job has actually completed at least one league match.
	 */
	public static function processOneTimeLegacyRepairAfterLeagueProgress(WebSoccer $websoccer, DbConnection $db, $leagueMatchesBefore) {
		$before = max(0, (int) $leagueMatchesBefore);
		$after = self::completedLeagueMatchCount($db);
		if ($after <= $before) return false;

		self::ensureSchema($db);
		$key = $db->connection->real_escape_string(self::LEGACY_DYNAMIC_FORMAT_REPAIR_KEY);
		$existing = @$db->connection->query("SELECT `repair_key` FROM `" . self::T_RUNTIME_REPAIR . "` WHERE `repair_key`='" . $key . "' LIMIT 1");
		if (!$existing) {
			throw new RuntimeException('Schema für die einmalige Wettbewerbsreparatur fehlt. Bitte zuerst Datenbank-Migration 202608310003 ausführen.');
		}
		$alreadyDone = $existing && $existing->num_rows > 0;
		if ($existing) $existing->free();
		if ($alreadyDone) return false;

		$seasonIds = array();
		$result = $db->querySelect(
			'S.id',
			'saison AS S INNER JOIN liga AS L ON L.id = S.liga_id',
			"S.beendet = '0' AND (L.is_reserve IS NULL OR L.is_reserve = 0) ORDER BY S.id ASC"
		);
		while ($row = $result->fetch_array()) {
			$canonicalId = self::canonicalSeasonId($db, (int) ($row['id'] ?? 0));
			if ($canonicalId > 0) $seasonIds[$canonicalId] = $canonicalId;
		}
		$result->free();
		if (!count($seasonIds)) return false;

		foreach ($seasonIds as $seasonId) {
			self::processAutomation($websoccer, $db, (int) $seasonId);
		}

		$seasonList = $db->connection->real_escape_string(implode(',', array_values($seasonIds)));
		$sql = "INSERT IGNORE INTO `" . self::T_RUNTIME_REPAIR . "` "
			. "(`repair_key`,`season_ids`,`league_matches_before`,`league_matches_after`,`executed_at`) VALUES "
			. "('" . $key . "','" . $seasonList . "'," . $before . "," . $after . "," . time() . ")";
		if (!@$db->connection->query($sql)) {
			throw new RuntimeException('Einmalige Wettbewerbsreparatur konnte nicht protokolliert werden: ' . $db->connection->error);
		}
		return true;
	}

	public static function generateForSeason(WebSoccer $websoccer, DbConnection $db, $seasonId, array $options = array()) {
        if (!getConfig('intcomp_enabled',1) || !self::rolloverAllowsAutomation($db,(int)$seasonId,$options)) return;
		self::ensureSchema($db);
		$seasonId = self::mergeQualificationRowsIntoCanonicalSeason($db, (int) $seasonId);
		$seasonSeq = self::seasonSeqBySeasonId($db, (int) $seasonId);
		$startSeq = max(1, (int) getConfig('intcomp_start_season_seq', 2));
		if ($seasonSeq > 0 && $seasonSeq < $startSeq) {
			return;
		}
		if (self::fixedQualificationEnabled($db) && !self::usesCoreQualification($db, (int)$seasonId)) {
			throw new DomainException('Die internationale Spielplanerstellung benötigt die Startliste aus dem Saisonwechsel.');
		}
		if (self::usesCoreQualification($db,(int)$seasonId)) {
			self::processAutomation($websoccer, $db, (int)$seasonId, $options);
			self::injectSeasonPools($websoccer, $db, (int)$seasonId, $options);
			self::processInternationalTvRights($websoccer, $db, (int)$seasonId);
			return;
		}
		self::injectSeasonPools($websoccer, $db, (int) $seasonId, $options);
		self::processInternationalTvRights($websoccer, $db, (int) $seasonId);
		self::processAutomation($websoccer, $db, (int) $seasonId, $options);
		self::distributeUefaFundToParticipantsOnGenerate($websoccer, $db, (int) $seasonId);
	}

    private static function usesCoreQualification(DbConnection $db,int $season): bool {
        if (!self::tableExists($db,'rmd_season_competition_step')) return false;
        require_once __DIR__.'/RmdSpotlightService.class.php';
        return (bool)RmdSpotlightService::query($db,"SELECT 1 FROM rmd_season_competition_step
            WHERE stage='core_qualification' AND reference_id=? LIMIT 1",[$season]);
    }

    private static function rolloverAllowsAutomation(DbConnection $db,int $season, array $options): bool {
        if (!self::tableExists($db,'rmd_season_execution_options')) return true;
        require_once __DIR__.'/RmdSpotlightService.class.php';
        $plan=RmdSpotlightService::query($db,"SELECT E.finished_at,O.international FROM saison S
            JOIN rmd_season_execution E ON E.successor_cycle=S.season_cycle_id
            JOIN rmd_season_execution_options O ON O.cycle_id=E.cycle_id WHERE S.id=?",[$season])[0]??null;
        return !$plan || ($plan['international'] && ($plan['finished_at'] || !empty($options['rmd_planning'])));
    }

    public static function seedSuccessorQualification(DbConnection $db, int $previousCycle, int $successorSeason): void
    {
        require_once __DIR__.'/RmdSpotlightService.class.php';
        require_once __DIR__.'/CompetitionCoreQualification.class.php';
        $query = static fn($sql,$args)=>RmdSpotlightService::query($db,$sql,$args);
        $season = $query('SELECT S.name,C.start_date FROM saison S JOIN season_cycle C ON C.id=S.season_cycle_id WHERE S.id=?',
            [$successorSeason])[0] ?? null;
        if (!$season) throw new DomainException('Die internationale Qualifikation benötigt eine gültige Folgesaison.');
        if (self::seasonSeqBySeasonId($db,$successorSeason) < max(2,(int)getConfig('intcomp_start_season_seq',2))) return;
        if (!self::fixedQualificationEnabled($db)) {
            throw new DomainException('Die integrierte Migration für die feste internationale Qualifikation fehlt.');
        }
        if (!(int)getConfig('intcomp_enabled',1)) {
            throw new DomainException('Der internationale Spielbetrieb muss für diese Saison aktiviert sein.');
        }

        $plan = CompetitionCoreQualification::preview($db,$previousCycle);
        $issues = $plan['issues'];
        $expected = array_fill_keys(['cl','el','ecl','youth'], CompetitionCoreQualification::FIELD_SIZE);
        if ($issues || array_map('count',$plan['entries']) !== $expected) {
            throw new DomainException('Internationale Startliste unvollständig. '.implode(' ', array_slice($issues,0,6))
                .' Alle Befunde stehen im Competition Center unter Internationale Qualifikation.');
        }
        if ($plan['entries']['youth'] && count($plan['entries']['youth'])!==36) {
            throw new DomainException('Die UEFA Youth League benötigt 36 bestätigte Jugendmannschaften.');
        }
        if ($query("SELECT id FROM spiel WHERE saison_id=? AND spieltyp='Pokalspiel' AND pokalname IN (?,?,?) LIMIT 1",
            [$successorSeason,self::cupName('cl'),self::cupName('el'),self::cupName('ecl')])) {
            throw new DomainException('Die internationale Startliste ist nach der Spielplanerstellung gesperrt.');
        }

        if (self::tableExists($db,'fmtv_show') && $query("SELECT id FROM fmtv_show WHERE season_id=? AND mode='official'
            AND status<>'cancelled' AND competition IN (?,?,?) LIMIT 1",
            [$successorSeason,self::cupName('cl'),self::cupName('el'),self::cupName('ecl')])) {
            throw new DomainException('Die internationale Startliste ist nach der Vorbereitung einer offiziellen Auslosung gesperrt.');
        }

        $query("DELETE FROM ".self::T_QUAL." WHERE season_id=? AND competition IN ('cl','el','ecl','youth')",[$successorSeason]);
        $created = time();
        foreach ($plan['entries'] as $code=>$clubs) {
            foreach ($clubs as $club) {
                $query('INSERT INTO '.self::T_QUAL.' (season_id,season_name,league_id,team_id,rank_pos,competition,created_at)
                    VALUES (?,?,?,?,?,?,?)',[$successorSeason,$season['name'],$club['liga_id'],$club['team_id'],$club['position'],$code,$created]);
            }
        }
        require_once __DIR__.'/YouthInternationalCompetition.class.php';
        if (YouthInternationalCompetition::installed($db)) {
            YouthInternationalCompetition::register($db,$successorSeason,(int)$season['start_date'],$plan['entries']['youth']);
        }
        $query("INSERT INTO rmd_season_competition_step (cycle_id,stage,reference_id,completed_at)
            VALUES (?,'core_qualification',?,?) ON DUPLICATE KEY UPDATE completed_at=completed_at",
            [$previousCycle,$successorSeason,$created]);
    }

    public static function fixedQualificationEnabled(DbConnection $db): bool
    {
        return class_exists('DatabaseMigrationService') && DatabaseMigrationService::isMigrationApplied($db,'202612100005');
    }

	private static function processInternationalTvRights(WebSoccer $websoccer, DbConnection $db, $seasonId) {
		$seasonId = (int) $seasonId;
		if ($seasonId < 1 || !class_exists('FederationDataService')) return;
		self::ensureSchema($db);
		$seasonSeq = self::seasonSeqBySeasonId($db, $seasonId);
		if ($seasonSeq < 1) return;

		self::ensureIntlTvContractAndPayout($websoccer, $db, $seasonId, $seasonSeq, 'cl');
		self::ensureIntlTvContractAndPayout($websoccer, $db, $seasonId, $seasonSeq, 'el');
		if (self::usesCoreQualification($db, $seasonId) || (int)getConfig('intcomp_ecl_enabled',0) === 1) {
			self::ensureIntlTvContractAndPayout($websoccer, $db, $seasonId, $seasonSeq, 'ecl');
		}
		self::ensureIntlTvContractAndPayout($websoccer, $db, $seasonId, $seasonSeq, 'sc');
	}

	private static function ensureIntlTvContractAndPayout(WebSoccer $websoccer, DbConnection $db, $seasonId, $seasonSeq, $competitionCode) {
		$participants = self::getCompetitionParticipantsForSeason($db, $seasonId, $competitionCode);
		if (!count($participants)) return;

		// Idempotency: never payout twice per season + competition.
		// This prevents double-credits when automation runs multiple times or contracts get recreated.
		$chkPayout = $db->querySelect(
			'id',
			self::T_TV_PAYOUT,
			"season_id = %d AND competition_code = '%s'",
			array((int) $seasonId, (string) $competitionCode),
			1
		);
		$existsPayout = $chkPayout ? $chkPayout->fetch_array() : null;
		if ($chkPayout) $chkPayout->free();
		if ($existsPayout) return;

		$contract = self::getActiveIntlTvContract($db, $competitionCode, $seasonSeq);
		if (!$contract) {
			$contract = self::createIntlTvContract($db, $seasonId, $seasonSeq, $competitionCode, $participants);
		}
		if (!$contract) return;
		self::payoutIntlTvContract($websoccer, $db, $seasonId, $competitionCode, $participants, $contract);
	}

	private static function getCompetitionParticipantsForSeason(DbConnection $db, $seasonId, $competitionCode) {
		$seasonId = (int) $seasonId;
		$code = trim((string) $competitionCode);
		$out = array();
		if ($code === 'sc') {
			$name = (string) getConfig('intcomp_supercup_name', 'Super Cup');
			// Important: do NOT embed LIMIT into the whereCondition string when querySelect also receives $limit.
			// Otherwise MySQL ends up with "... LIMIT 1 LIMIT 1" and breaks "Saisons beenden".
			$r = $db->querySelect('home_verein,gast_verein', 'spiel', "saison_id = %d AND pokalname = '%s'", array($seasonId, $name), 1);
			$row = $r->fetch_array();
			$r->free();
			if ($row) {
				$ids = array((int) ($row['home_verein'] ?? 0), (int) ($row['gast_verein'] ?? 0));
				foreach ($ids as $id) if ($id > 0) $out[$id] = array('team_id' => $id, 'rank_pos' => 1);
			}
		} else {
			$r = $db->querySelect('team_id,rank_pos', self::T_QUAL, "season_id = %d AND competition = '%s'", array($seasonId, $code), 200);
			while ($row = $r->fetch_array()) {
				$tid = (int) ($row['team_id'] ?? 0);
				if ($tid > 0) $out[$tid] = array('team_id' => $tid, 'rank_pos' => (int) ($row['rank_pos'] ?? 99));
			}
			$r->free();
		}
		foreach ($out as $tid => $row) {
			$v = $db->querySelect('liga_id', 'verein', 'id = %d', $tid, 1);
			$vr = $v->fetch_array();
			$v->free();
			$lid = (int) ($vr['liga_id'] ?? 0);
			$l = $db->querySelect('country_code', 'liga', 'id = %d', $lid, 1);
			$lr = $l->fetch_array();
			$l->free();
			$out[$tid]['country_code'] = strtoupper((string) ($lr['country_code'] ?? ''));
		}
		return array_values($out);
	}

    public static function reserveYouthSeasonBudget(DbConnection $db,int $season): void {
        require_once __DIR__.'/YouthInternationalAwards.class.php';
        if (!YouthInternationalCompetition::installed($db)) return;
        $data=new CompetitionCenterData($db);
        if (!$data->rows('SELECT player_id FROM youth_international_roster WHERE season_id=? LIMIT 1',[$season])) return;
        $rules=$data->templates()['international_club']['youth']['rules']??null;
        if (!$rules) throw new DomainException('Die Youth-League-Preisgeldvorlage fehlt.');
        $seq=self::seasonSeqBySeasonId($db,$season);
        $contract=self::getActiveIntlTvContract($db,'youth',$seq);
        if (!$contract) {
            $winner=self::runIntlAuction((int)$rules['tv'],'youth');
            $duration=(int)$rules['tv_seasons']['default'];
            $db->queryInsert(['competition_code'=>'youth','competition_name'=>YouthInternationalCompetition::NAME,
                'tv_partner'=>$winner['partner'],'start_season_seq'=>$seq,'end_season_seq'=>$seq+$duration-1,
                'duration_seasons'=>$duration,'annual_value'=>max((int)$rules['tv'],(int)$winner['bid']),
                'club_share_pct'=>(int)$rules['prize_share'],
                'federation_share_pct'=>(int)$rules['solidarity_share']+(int)$rules['uefa_share'],
                'fifa_share_pct'=>(int)$rules['fifa_share'],'created_at'=>time()],self::T_TV_CONTRACT);
            $contract=self::getActiveIntlTvContract($db,'youth',$seq);
        }
        if (!$contract) throw new DomainException('Für die Youth League fehlt der wirksame TV-Vertrag.');
        YouthInternationalAwards::freeze($db,$season,(int)$contract['id'],$rules,
            intdiv((int)$contract['annual_value']*(int)$contract['club_share_pct'],100));
    }

	private static function getActiveIntlTvContract(DbConnection $db, $competitionCode, $seasonSeq) {
		$r = @$db->connection->query(
			"SELECT * FROM `" . self::T_TV_CONTRACT . "` WHERE competition_code = '" . $db->connection->real_escape_string((string) $competitionCode)
			. "' AND start_season_seq <= " . (int) $seasonSeq . " AND end_season_seq >= " . (int) $seasonSeq . " ORDER BY id DESC LIMIT 1"
		);
		$row = $r ? $r->fetch_assoc() : null;
		if ($r) $r->free();
		return $row ? $row : null;
	}

	private static function createIntlTvContract(DbConnection $db, $seasonId, $seasonSeq, $competitionCode, array $participants) {
		$name = ($competitionCode === 'sc') ? (string) getConfig('intcomp_supercup_name', 'Super Cup') : self::cupName($competitionCode);
		$duration = 3;
		$attractiveness = self::computeCompetitionAttractiveness($db, $participants);
		$base = 0;
		if ($competitionCode === 'cl') $base = (int) round(400000000 * $attractiveness);
		elseif ($competitionCode === 'el') $base = (int) round(200000000 * $attractiveness);
		elseif ($competitionCode === 'ecl') $base = (int) round(120000000 * $attractiveness);
		else $base = (int) round(50000000 * $attractiveness);
		$winner = self::runIntlAuction($base, $competitionCode);

		$clubPct = ($competitionCode === 'el') ? 75 : (($competitionCode === 'ecl') ? 78 : 70);
		$fedPct = ($competitionCode === 'el') ? 25 : (($competitionCode === 'ecl') ? 22 : 20);
		$fifaPct = ($competitionCode === 'el') ? 0 : (($competitionCode === 'ecl') ? 0 : 10);

		$db->queryInsert(array(
			'competition_code' => (string) $competitionCode,
			'competition_name' => substr($name, 0, 64),
			'tv_partner' => substr((string) ($winner['partner'] ?? 'GlobalSports Network'), 0, 120),
			'start_season_seq' => (string) (int) $seasonSeq,
			'end_season_seq' => (string) ((int) $seasonSeq + $duration - 1),
			'duration_seasons' => (string) $duration,
			'annual_value' => (string) (int) ($winner['bid'] ?? $base),
			'club_share_pct' => (string) $clubPct,
			'federation_share_pct' => (string) $fedPct,
			'fifa_share_pct' => (string) $fifaPct,
			'created_at' => (string) getNowAsTimestamp()
		), self::T_TV_CONTRACT);
		$id = (int) $db->getLastInsertedId();
		$r = $db->querySelect('*', self::T_TV_CONTRACT, 'id = %d', $id, 1);
		$row = $r->fetch_array();
		$r->free();
		if ($row && class_exists('FederationDataService')) {
			$fid = self::resolveHostFederationId($db);
			if ($fid > 0) {
				FederationDataService::addSocialEvent(
					$db,
					$fid,
					'intcomp_tv_contract',
					'TV-Deal: ' . $name,
					'Neuer globaler TV-Deal für ' . $name . ': ' . (string) ($row['tv_partner'] ?? 'TV-Partner')
						. ' (' . number_format((int) ($row['annual_value'] ?? 0), 0, ',', '.') . ' EUR p.a.).'
				);
			}
		}
		return $row;
	}

	private static function runIntlAuction($baseValue, $competitionCode) {
		$baseValue = max(10000000, (int) $baseValue);
		$partners = array('PrimeFootball', 'GlobalSports Network', 'WorldSports+', 'EliteSports TV', 'SportStream24', 'Infinity Sports');
		$interest = array(
			'cl' => array('PrimeFootball' => 1.18, 'GlobalSports Network' => 1.12, 'WorldSports+' => 1.10, 'EliteSports TV' => 1.05, 'SportStream24' => 1.04, 'Infinity Sports' => 1.02),
			'el' => array('PrimeFootball' => 1.05, 'GlobalSports Network' => 1.10, 'WorldSports+' => 1.06, 'EliteSports TV' => 1.08, 'SportStream24' => 1.03, 'Infinity Sports' => 1.04),
			'ecl' => array('PrimeFootball' => 1.02, 'GlobalSports Network' => 1.07, 'WorldSports+' => 1.08, 'EliteSports TV' => 1.09, 'SportStream24' => 1.05, 'Infinity Sports' => 1.04),
			'sc' => array('PrimeFootball' => 1.08, 'GlobalSports Network' => 1.06, 'WorldSports+' => 1.05, 'EliteSports TV' => 1.04, 'SportStream24' => 1.02, 'Infinity Sports' => 1.02),
		);
		$best = array('partner' => $partners[0], 'bid' => 0);
		foreach ($partners as $p) {
			$intMul = (float) ($interest[$competitionCode][$p] ?? 1.0);
			$random = mt_rand(95, 110) / 100.0;
			$bid = (int) round($baseValue * $intMul * $random);
			if ($bid > (int) $best['bid']) $best = array('partner' => $p, 'bid' => $bid);
		}
		return $best;
	}

	private static function computeCompetitionAttractiveness(DbConnection $db, array $participants) {
		if (!count($participants)) return 1.0;
		$totalMw = 0.0;
		$topCount = 0;
		foreach ($participants as $p) {
			$tid = (int) ($p['team_id'] ?? 0);
			if ($tid < 1) continue;
			$r = $db->querySelect('SUM(marktwert) AS mw', 'spieler', "verein_id = %d AND status = '1'", $tid, 1);
			$row = $r->fetch_array();
			$r->free();
			$mw = (int) ($row['mw'] ?? 0);
			$totalMw += $mw;
			if ($mw >= 600000000) $topCount++;
		}
		$avgMw = $totalMw / max(1, count($participants));
		$mwFactor = 0.85 + min(0.40, ($avgMw / 1000000000.0)); // 0.85..1.25
		$topFactor = 1.0 + min(0.20, ($topCount / max(1, count($participants))) * 0.30);
		return max(0.8, min(1.5, $mwFactor * $topFactor));
	}

	private static function payoutIntlTvContract(WebSoccer $websoccer, DbConnection $db, $seasonId, $competitionCode, array $participants, array $contract) {
		$seasonId = (int) $seasonId;
		$contractId = (int) ($contract['id'] ?? 0);
		$annual = max(0, (int) ($contract['annual_value'] ?? 0));
		if ($seasonId < 1 || $contractId < 1 || $annual < 1 || !count($participants)) return;

		// Idempotency: already paid this season/competition => do not pay again.
		// (contract_id may differ if contracts were recreated)
		$chk = $db->querySelect(
			'id',
			self::T_TV_PAYOUT,
			"season_id = %d AND competition_code = '%s'",
			array($seasonId, (string) $competitionCode),
			1
		);
		$row = $chk->fetch_array();
		$chk->free();
		if ($row) return;

		$clubPct = max(0, min(100, (int) ($contract['club_share_pct'] ?? 70)));
		$fedPct = max(0, min(100, (int) ($contract['federation_share_pct'] ?? 20)));
		$fifaPct = max(0, min(100, (int) ($contract['fifa_share_pct'] ?? 10)));
		if (($clubPct + $fedPct + $fifaPct) !== 100) {
			$clubPct = 70; $fedPct = 20; $fifaPct = 10;
		}
		$clubPool = (int) floor($annual * $clubPct / 100);
		$fedPool = (int) floor($annual * $fedPct / 100);
		$fifaPool = max(0, $annual - $clubPool - $fedPool);

		$fid = self::resolveHostFederationId($db);
		if ($fid > 0 && class_exists('FederationDataService')) {
			FederationDataService::creditFederationFund($db, $fid, $fedPool, 'intcomp_tv_income', 'Internationale TV-Rechte ' . (string) ($contract['competition_name'] ?? ''), 0, 0, 0, 0, 0);
		}
		if ($fifaPool > 0 && class_exists('FederationDataService')) {
			$assoc = FederationDataService::getResponsibleAssociation($db, array('scope' => 'fifa'));
			$fifa = $assoc['primary'];
			$fifaId = (int) ($fifa['id'] ?? 0);
			if ($fifaId > 0) {
				FederationDataService::creditFederationFund($db, $fifaId, $fifaPool, 'intcomp_tv_income', 'Internationale TV-Rechte (FIFA-Anteil) ' . (string) ($contract['competition_name'] ?? ''), 0, 0, 0, 0, 0);
			}
		}

		$weightsPerf = array();
		$weightsMarket = array();
		foreach ($participants as $p) {
			$tid = (int) ($p['team_id'] ?? 0);
			if ($tid < 1) continue;
			$rankPos = (int) ($p['rank_pos'] ?? 10);
			$weightsPerf[$tid] = max(1, 40 - min(39, $rankPos));
			$weightsMarket[$tid] = 1.0;
		}
		$eqPool = (int) floor($clubPool * 0.50);
		$perfPool = (int) floor($clubPool * 0.25);
		$marketPool = max(0, $clubPool - $eqPool - $perfPool);
		$eqShare = (int) floor($eqPool / max(1, count($weightsPerf)));
		$perfAlloc = self::proportionalAllocateInt($perfPool, $weightsPerf);
		$marketAlloc = self::proportionalAllocateInt($marketPool, $weightsMarket);

		foreach ($participants as $p) {
			$tid = (int) ($p['team_id'] ?? 0);
			if ($tid < 1) continue;
			$eq = $eqShare;
			$pf = (int) ($perfAlloc[$tid] ?? 0);
			$mp = (int) ($marketAlloc[$tid] ?? 0);
			$total = max(0, $eq + $pf + $mp);
			if ($total > 0) {
				BankAccountDataService::creditAmount($websoccer, $db, $tid, $total, 'intcomp_tv_rights_subject', (string) ($contract['competition_name'] ?? 'International'));
			}
			$db->queryInsert(array(
				'season_id' => (string) $seasonId,
				'competition_code' => (string) $competitionCode,
				'contract_id' => (string) $contractId,
				'team_id' => (string) $tid,
				'country_code' => strtoupper((string) ($p['country_code'] ?? '')),
				'equal_amount' => (string) $eq,
				'performance_amount' => (string) $pf,
				'marketpool_amount' => (string) $mp,
				'total_amount' => (string) $total,
				'created_at' => (string) getNowAsTimestamp(),
			), self::T_TV_PAYOUT);
		}
		if ($fid > 0 && class_exists('FederationDataService')) {
			FederationDataService::addSocialEvent(
				$db,
				$fid,
				'intcomp_tv_payout',
				'TV-Ausschüttung: ' . (string) ($contract['competition_name'] ?? ''),
				'Internationale TV-Einnahmen ausgeschüttet: ' . number_format($clubPool, 0, ',', '.') . ' EUR an Vereine, '
					. number_format($fedPool, 0, ',', '.') . ' EUR an Verband' . ($fifaPool > 0 ? ', ' . number_format($fifaPool, 0, ',', '.') . ' EUR an FIFA.' : '.')
			);
		}
	}

	private static function proportionalAllocateInt($total, array $weights) {
		$total = max(0, (int) $total);
		$out = array();
		if ($total < 1 || !count($weights)) return $out;
		$sum = 0.0;
		foreach ($weights as $w) $sum += max(0.0, (float) $w);
		if ($sum <= 0.0) {
			$eq = (int) floor($total / count($weights));
			foreach ($weights as $k => $_) $out[$k] = $eq;
			return $out;
		}
		$fractions = array();
		$used = 0;
		foreach ($weights as $k => $w) {
			$raw = $total * ((float) $w) / $sum;
			$base = (int) floor($raw);
			$out[$k] = $base;
			$fractions[$k] = $raw - $base;
			$used += $base;
		}
		$rest = $total - $used;
		arsort($fractions);
		foreach ($fractions as $k => $f) {
			if ($rest <= 0) break;
			$out[$k] += 1;
			$rest--;
		}
		return $out;
	}

	private static function seasonSeqBySeasonId(DbConnection $db, $seasonId) {
		$seasonId = (int) $seasonId;
		if ($seasonId < 1) return 0;
		$hasCycle = self::columnExists($db, 'saison', 'season_cycle_id');
		$r = $db->querySelect($hasCycle ? 'name,season_cycle_id' : 'name', 'saison', 'id = %d', $seasonId, 1);
		$row = $r->fetch_array();
		$r->free();
		$cycleId = (int) ($row['season_cycle_id'] ?? 0);
		if ($hasCycle && $cycleId > 0 && self::tableExists($db, 'season_cycle')) {
			$count = @$db->connection->query("SELECT COUNT(*) AS hits FROM season_cycle WHERE id<=" . $cycleId);
			$countRow = $count ? $count->fetch_assoc() : null;
			if ($count) $count->free();
			return max(1, (int) ($countRow['hits'] ?? 0));
		}
		$name = trim((string) ($row['name'] ?? ''));
		if ($name === '') return 0;
		$res = @$db->connection->query("SELECT name, MAX(id) AS mx FROM saison GROUP BY name ORDER BY mx ASC");
		$seq = 1;
		$map = array();
		if ($res) {
			while ($rr = $res->fetch_assoc()) {
				$n = trim((string) ($rr['name'] ?? ''));
				if ($n === '') continue;
				$map[$n] = $seq++;
			}
			$res->free();
		}
		return (int) ($map[$name] ?? 0);
	}

	private static function injectSeasonPools(WebSoccer $websoccer, DbConnection $db, $seasonId, array $options = array()) {
		$seasonId = (int) $seasonId;
		if ($seasonId < 1 || !class_exists('FederationDataService')) return;
		self::ensureSchema($db);

		$competitionOnly = isset($options['competition']) ? trim((string) $options['competition']) : '';
		$federationId = self::resolveHostFederationId($db); // UEFA by default
		if ($federationId < 1) return;
		$fifaSharePct = isset($options['fifa_share_pct']) ? max(0, min(100, (int) $options['fifa_share_pct']))
			: (isset($options['uefa_to_fifa_percent']) ? max(0, min(100, (int) $options['uefa_to_fifa_percent'])) : (int) getConfig('intcomp_uefa_to_fifa_percent', 7));
		if ($fifaSharePct !== null && class_exists('FederationDataService')) {
			FederationDataService::saveFederationRule($db, $federationId, 'fifa_upstream_pct', (string) $fifaSharePct);
		}

		$clPool = isset($options['cl_pool_income']) ? (int) $options['cl_pool_income'] : (int) getConfig('intcomp_cl_pool_income', 500000000);
		$elPool = isset($options['el_pool_income']) ? (int) $options['el_pool_income'] : (int) getConfig('intcomp_el_pool_income', 200000000);
		$eclPool = isset($options['ecl_pool_income']) ? (int) $options['ecl_pool_income'] : (int) getConfig('intcomp_ecl_pool_income', 120000000);
		$fifaBase = isset($options['fifa_global_income']) ? (int) $options['fifa_global_income'] : (int) getConfig('intcomp_fifa_global_income', 1000000000);

		$pools = array();
		if ($competitionOnly === 'cl') $pools[] = array('key' => 'cl_pool', 'name' => self::cupName('cl'), 'amount' => max(0, $clPool));
		elseif ($competitionOnly === 'el') $pools[] = array('key' => 'el_pool', 'name' => self::cupName('el'), 'amount' => max(0, $elPool));
		elseif ($competitionOnly === 'ecl') $pools[] = array('key' => 'ecl_pool', 'name' => self::cupName('ecl'), 'amount' => max(0, $eclPool));
		else {
			$pools[] = array('key' => 'cl_pool', 'name' => self::cupName('cl'), 'amount' => max(0, $clPool));
			$pools[] = array('key' => 'el_pool', 'name' => self::cupName('el'), 'amount' => max(0, $elPool));
			if (self::usesCoreQualification($db, (int)$seasonId) || (int)getConfig('intcomp_ecl_enabled',0) === 1) {
				$pools[] = array('key' => 'ecl_pool', 'name' => self::cupName('ecl'), 'amount' => max(0, $eclPool));
			}
		}

		foreach ($pools as $pool) {
			if ((int) $pool['amount'] < 1) continue;
			$chk = $db->querySelect('id', self::T_SEASON_POOL_LOG, 'season_id = %d AND pool_key = \'%s\'', array($seasonId, (string) $pool['key']), 1);
			$row = $chk->fetch_array();
			$chk->free();
			if ($row) continue;

			FederationDataService::creditFederationFund(
				$db,
				$federationId,
				(int) $pool['amount'],
				'intcomp_pool_income',
				'Pool-Einnahme fuer ' . (string) $pool['name'],
				0, 0, 0, 0, 0
			);
			FederationDataService::emitAssociationMessage(
				$db,
				array('scope' => 'international'),
				'intcomp_pool_income',
				'de',
				array('ma1' => (string) $pool['name'], 'betrag' => (string) (int) $pool['amount'], 'liga' => ''),
				'competition'
			);
			FederationDataService::addSocialEvent(
				$db,
				$federationId,
				'intcomp_pool_income',
				'Wettbewerbspool',
				'Die UEFA hat fuer ' . (string) $pool['name'] . ' einen Einnahmepool von ' . (int) $pool['amount'] . ' EUR aufgebaut.'
			);
			$db->queryInsert(array(
				'season_id' => (string) $seasonId,
				'pool_key' => (string) $pool['key'],
				'federation_id' => (string) (int) $federationId,
				'amount' => (string) (int) $pool['amount'],
				'created_at' => (string) getNowAsTimestamp()
			), self::T_SEASON_POOL_LOG);
		}

		// FIFA global base income once per season
		if ($fifaBase > 0) {
			$chk = $db->querySelect('id', self::T_SEASON_POOL_LOG, "season_id = %d AND pool_key = 'fifa_base_income'", array($seasonId), 1);
			$row = $chk->fetch_array();
			$chk->free();
			if (!$row) {
				$assoc = FederationDataService::getResponsibleAssociation($db, array('scope' => 'fifa'));
				$fifa = $assoc['primary'];
				$fifaId = (int) ($fifa['id'] ?? 0);
				if ($fifaId > 0) {
					FederationDataService::creditFederationFund($db, $fifaId, (int) $fifaBase, 'income_global_base', 'Globale FIFA-Saisoneinnahmen', 0, 0, 0, 0, 0);
					FederationDataService::emitAssociationMessage(
						$db,
						array('scope' => 'fifa'),
						'fifa_global_income',
						'de',
						array('betrag' => (string) (int) $fifaBase, 'liga' => '', 'ma1' => ''),
						'competition'
					);
					FederationDataService::addSocialEvent($db, $fifaId, 'fifa_global_income', 'FIFA: Globale Einnahmen', 'Die FIFA verbucht globale Saison-Einnahmen in Hoehe von ' . (int) $fifaBase . ' EUR.');
					$db->queryInsert(array(
						'season_id' => (string) $seasonId,
						'pool_key' => 'fifa_base_income',
						'federation_id' => (string) (int) $fifaId,
						'amount' => (string) (int) $fifaBase,
						'created_at' => (string) getNowAsTimestamp()
					), self::T_SEASON_POOL_LOG);
				}
			}
		}
	}

	private static function cupName($code) {
		if ($code === 'cl') return (string) getConfig('intcomp_cl_name', 'Champions League');
		if ($code === 'el') return (string) getConfig('intcomp_el_name', 'Europa League');
		if ($code === 'ecl') return (string) getConfig('intcomp_ecl_name', 'Conference League');
		return (string) getConfig('intcomp_el_name', 'Europa League');
	}

	private static function tableExists(DbConnection $db, $table) {
		$table = $db->connection->real_escape_string((string) $table);
		$result = @$db->connection->query("SHOW TABLES LIKE '" . $table . "'");
		$exists = $result && (int) $result->num_rows > 0;
		if ($result) $result->free();
		return $exists;
	}

	public static function getQualificationProfile(DbConnection $db, $seasonId = 0) {
		self::ensureSchema($db);
		$seasonId = (int) $seasonId;
		if ($seasonId < 1) {
			$result = @$db->connection->query(
				"SELECT season_id FROM `" . self::T_QUAL . "` GROUP BY season_id ORDER BY MAX(created_at) DESC,season_id DESC LIMIT 1"
			);
			$row = $result ? $result->fetch_assoc() : null;
			if ($result) $result->free();
			$seasonId = (int) ($row['season_id'] ?? 0);
		}
		$profile = array(
			'season_id' => $seasonId,
			'rules' => array(),
			'counts' => array('cl' => 0, 'el' => 0, 'ecl' => 0),
			'rank_scan_max' => 0,
			'rule_map' => '',
			'common_team_count' => 0
		);
		if ($seasonId < 1) return $profile;

		$sql = "SELECT competition,MIN(rank_pos) AS rank_from,MAX(rank_pos) AS rank_to,COUNT(DISTINCT team_id) AS team_count "
			. "FROM `" . self::T_QUAL . "` WHERE season_id=" . $seasonId . " GROUP BY competition "
			. "ORDER BY FIELD(competition,'cl','el','ecl')";
		$result = @$db->connection->query($sql);
		if (!$result) return $profile;
		$parts = array();
		$positiveCounts = array();
		while ($row = $result->fetch_assoc()) {
			$competition = strtolower(trim((string) ($row['competition'] ?? '')));
			if (!in_array($competition, array('cl', 'el', 'ecl'), true)) continue;
			$from = max(1, (int) ($row['rank_from'] ?? 0));
			$to = max($from, (int) ($row['rank_to'] ?? 0));
			$count = max(0, (int) ($row['team_count'] ?? 0));
			$profile['rules'][$competition] = array($from, $to);
			$profile['counts'][$competition] = $count;
			$profile['rank_scan_max'] = max((int) $profile['rank_scan_max'], $to);
			$parts[] = $competition . '=' . $from . '-' . $to;
			if ($count > 0 && ($competition !== 'ecl' || (int) getConfig('intcomp_ecl_enabled', 0) === 1)) {
				$positiveCounts[] = $count;
			}
		}
		$result->free();
		$profile['rule_map'] = implode(';', $parts);
		if (count($positiveCounts) && count(array_unique($positiveCounts)) === 1) {
			$profile['common_team_count'] = (int) $positiveCounts[0];
		}
		return $profile;
	}

	public static function getConfiguredRuleMap(): string {
		return 'cl=1-3;el=4-6;ecl=7-9';
	}

	public static function getSchedulerOptions() {
		return array(
			'avoid_same_league_phase' => (int) getConfig('intcomp_avoid_same_league', 1),
			'ko_two_legs' => (int) getConfig('intcomp_ko_two_legs', 1),
			'matchday_interval_days' => max(1, (int) getConfig('intcomp_matchday_interval_days', 3)),
			'cl_pool_income' => (int) getConfig('intcomp_cl_pool_income', 500000000),
			'el_pool_income' => (int) getConfig('intcomp_el_pool_income', 200000000),
			'ecl_pool_income' => (int) getConfig('intcomp_ecl_pool_income', 120000000),
			'fifa_global_income' => (int) getConfig('intcomp_fifa_global_income', 1000000000),
			'uefa_to_fifa_percent' => (int) getConfig('intcomp_uefa_to_fifa_percent', 7)
		);
	}

	// Aufrufkompatibilität für ältere, integrierte Migrationen.
	public static function synchronizeLatestCompletedQualification(DbConnection $db, $force = FALSE) {
		return self::getQualificationProfile($db);
	}

	private static function columnExists(DbConnection $db, $table, $column) {
		$table = $db->connection->real_escape_string((string) $table);
		$column = $db->connection->real_escape_string((string) $column);
		$result = @$db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $column . "'");
		$exists = $result && (int) $result->num_rows > 0;
		if ($result) $result->free();
		return $exists;
	}

	private static function nextFreeInternationalDate(DbConnection $db, $seasonId, $timestamp) {
		$seasonId = (int) $seasonId;
		$timestamp = (int) $timestamp;
		if ($seasonId < 1 || $timestamp < 1) return $timestamp;

		$seasonIds = array($seasonId);
		$res = $db->querySelect('name', 'saison', 'id = %d', $seasonId, 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) $res->free();
		$seasonName = trim((string) ($row['name'] ?? ''));
		if ($seasonName !== '') {
			$res = $db->querySelect('id', 'saison', "name = '%s'", $seasonName, 1000);
			while ($row = $res->fetch_array()) {
				$id = (int) ($row['id'] ?? 0);
				if ($id > 0) $seasonIds[] = $id;
			}
			$res->free();
		}
		$seasonIds = array_values(array_unique(array_filter(array_map('intval', $seasonIds))));
		$idList = implode(',', $seasonIds);
		$guard = 0;
		do {
			$dayStart=RmdCompetitionTimes::day($timestamp)->setTime(0,0)->getTimestamp();
			$dayEnd=RmdCompetitionTimes::shift($dayStart,1,'00:00');
			$clName = $db->connection->real_escape_string((string) getConfig('intcomp_cl_name', 'Champions League'));
			$elName = $db->connection->real_escape_string((string) getConfig('intcomp_el_name', 'Europa League'));
			$eclName = $db->connection->real_escape_string((string) getConfig('intcomp_ecl_name', 'Conference League'));
			$res = $db->querySelect(
				'id',
				'spiel',
				"saison_id IN (" . $idList . ") AND datum >= %d AND datum < %d AND (spieltyp = 'Ligaspiel' OR (spieltyp = 'Pokalspiel' AND pokalname NOT IN ('" . $clName . "','" . $elName . "','" . $eclName . "')))",
				array((int) $dayStart, (int) $dayEnd),
				1
			);
			$busy = $res ? (bool) $res->fetch_array() : false;
			if ($res) $res->free();
			if (!$busy) {
				$res = $db->querySelect(
					'R.id',
					'cup_round AS R INNER JOIN cup AS C ON C.id = R.cup_id',
					'R.firstround_date >= %d AND R.firstround_date < %d',
					array((int) $dayStart, (int) $dayEnd),
					1
				);
				$busy = $res ? (bool) $res->fetch_array() : false;
				if ($res) $res->free();
			}
			if (!$busy) return $timestamp;
			$timestamp=RmdCompetitionTimes::shift((int)$timestamp,1);
			$guard++;
		} while ($guard < 31);

		return $timestamp;
	}

	private static function applyCompetitionKickoffTime(DbConnection $db,$timestamp, $competitionCode, array $options = array()) {
		$competitionCode = strtolower(trim((string) $competitionCode));
		$defaults = array('cl' => '21:00', 'el' => '18:45', 'ecl' => '18:45');
		$configured=RmdCompetitionTimes::ready($db)?RmdCompetitionTimes::settings($db)['international'][$competitionCode][0]??null:null;
		$raw = $options['competition_kickoff_times'][$competitionCode] ?? $configured ?? getConfig(
			'intcomp_' . $competitionCode . '_kickoff_time',
			$defaults[$competitionCode] ?? '21:00'
		);
		if (is_array($raw)) {
			$hour = max(0, min(23, (int) ($raw[0] ?? 21)));
			$minute = max(0, min(59, (int) ($raw[1] ?? 0)));
		} elseif (preg_match('/^([0-2]?\d):([0-5]\d)$/', trim((string) $raw), $m)) {
			$hour = max(0, min(23, (int) $m[1]));
			$minute = (int) $m[2];
		} else {
			$hour = 21;
			$minute = 0;
		}
		return RmdCompetitionTimes::shift((int)$timestamp,0,sprintf('%02d:%02d',$hour,$minute));
	}

	private static function competitionCodeFromOptionsOrCupName($cupName) {
		return self::competitionCodeFromCupName((string) $cupName);
	}

	private static function finalTimestampAfterLeague(DbConnection $db, $seasonId, $cupName, $fallbackTs) {
		$seasonId = (int) $seasonId;
		$res = $db->querySelect('name', 'saison', 'id = %d', $seasonId, 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) $res->free();
		$name = trim((string) ($row['name'] ?? ''));
		$seasonIds = array($seasonId);
		if ($name !== '') {
			$res = $db->querySelect('id', 'saison', "name = '%s'", $name, 1000);
			while ($r = $res->fetch_array()) $seasonIds[] = (int) ($r['id'] ?? 0);
			$res->free();
		}
		$ids = implode(',', array_values(array_unique(array_filter($seasonIds))));
		$res = $db->querySelect('MAX(datum) AS mx', 'spiel', "saison_id IN (" . $ids . ") AND spieltyp = 'Ligaspiel'", array(), 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) $res->free();
		$leagueEnd = (int) ($row['mx'] ?? 0);
		if ($leagueEnd < 1) return (int) $fallbackTs;
		$gap = max(1, (int) getConfig('season_scheduler_final_gap_days', 3));
		$code = self::competitionCodeFromCupName($cupName);
		$factor = match ($code) {'cl'=>4,'el'=>3,default=>2};
		$minimum=RmdCompetitionTimes::shift($leagueEnd,$factor*$gap);
		return RmdCompetitionTimes::ready($db)?max((int)$fallbackTs,$minimum):RmdCompetitionTimes::shift($leagueEnd,($code==='cl'?3:2)*$gap);
	}

	/**
	 * Builds the effective competition format from the actual participant count.
	 * The configured matchday value remains a preference, but a too-small legacy
	 * value must not reduce a normal league phase below the established eight
	 * matchdays when the field can support them.
	 */
	public static function getCompetitionFormatPlan($participantCount, $configuredMatchdays = 8) {
		$participantCount = max(0, (int) $participantCount);
		$configuredMatchdays = max(1, (int) $configuredMatchdays);
		if ($participantCount < 2) {
			return array(
				'participants' => $participantCount,
				'league_matchdays' => 0,
				'knockout_size' => 0,
				'knockout_round' => '',
				'knockout_phase' => '',
				'eliminated_after_league' => $participantCount
			);
		}

		// A complete single round-robin has N-1 rounds for an even field and N
		// rounds for an odd field (one rotating bye per round).
		$maximumUniqueMatchdays = ($participantCount % 2 === 0)
			? max(1, $participantCount - 1)
			: $participantCount;
		$establishedTarget = min(8, $maximumUniqueMatchdays);
		$leagueMatchdays = min($maximumUniqueMatchdays, max($configuredMatchdays, $establishedTarget));

		// The existing international bracket starts at a maximum of 16 clubs.
		// Smaller fields enter at the largest complete power-of-two round.
		$knockoutSize = 1;
		$knockoutLimit = min(16, $participantCount);
		while (($knockoutSize * 2) <= $knockoutLimit) {
			$knockoutSize *= 2;
		}
		if ($knockoutSize < 2) $knockoutSize = 0;
		$rounds = array(
			16 => array('Achtelfinale', 'r16'),
			8 => array('Viertelfinale', 'qf'),
			4 => array('Halbfinale', 'sf'),
			2 => array('Finale', 'final')
		);
		$round = isset($rounds[$knockoutSize]) ? $rounds[$knockoutSize] : array('', '');
		return array(
			'participants' => $participantCount,
			'league_matchdays' => $leagueMatchdays,
			'knockout_size' => $knockoutSize,
			'knockout_round' => $round[0],
			'knockout_phase' => $round[1],
			'eliminated_after_league' => max(0, $participantCount - $knockoutSize)
		);
	}

	private static function qualificationTeams(DbConnection $db, $seasonId, $competitionCode, $cupName = '') {
		$q = $db->querySelect(
			'Q.team_id,Q.league_id',
			self::T_QUAL . ' AS Q',
			"Q.season_id = %d AND Q.competition = '%s' ORDER BY Q.rank_pos ASC, Q.id ASC",
			array((int) $seasonId, (string) $competitionCode),
			500
		);
		$teams = array();
		$seen = array();
		while ($r = $q->fetch_array()) {
			$teamId = (int) ($r['team_id'] ?? 0);
			if ($teamId < 1 || isset($seen[$teamId])) continue;
			$seen[$teamId] = true;
			$teams[] = array('team_id' => $teamId, 'league_id' => (int) ($r['league_id'] ?? 0));
		}
		$q->free();
		// Older or manually adjusted seasons may already contain fixtures while
		// their qualification snapshot is incomplete. Merge those participants so
		// the automation can repair and finish the existing competition.
		$cupName = trim((string) $cupName);
		if ($cupName !== '') {
			$fixtureRows = $db->querySelect(
				'home_verein,gast_verein',
				'spiel',
				"saison_id = %d AND pokalname = '%s'",
				array((int) $seasonId, $cupName),
				5000
			);
			$missingIds = array();
			while ($fixture = $fixtureRows->fetch_array()) {
				foreach (array((int) ($fixture['home_verein'] ?? 0), (int) ($fixture['gast_verein'] ?? 0)) as $teamId) {
					if ($teamId > 0 && !isset($seen[$teamId])) $missingIds[$teamId] = true;
				}
			}
			$fixtureRows->free();
			if (count($missingIds)) {
				$idList = implode(',', array_map('intval', array_keys($missingIds)));
				$clubRows = $db->querySelect('id,liga_id', 'verein', 'id IN (' . $idList . ')', array(), 500);
				while ($club = $clubRows->fetch_array()) {
					$teamId = (int) ($club['id'] ?? 0);
					if ($teamId < 1 || isset($seen[$teamId])) continue;
					$seen[$teamId] = true;
					$teams[] = array('team_id' => $teamId, 'league_id' => (int) ($club['liga_id'] ?? 0));
				}
				$clubRows->free();
			}
		}
		return $teams;
	}

	private static function fmtvPots(DbConnection $db,array $teams,string $code): array {
		// qualificationTeams supplies the configured qualification order.
		$groups=array_chunk($teams,$code==='ecl'?6:9);
		$pots=[];$membership=[];
		foreach ($groups as $index=>$group) {
			foreach ($group as $team) {
				$row=FmtvService::rows($db,'SELECT land,country_code FROM liga WHERE id=?',[(int)$team['league_id']])[0]??[];
				$country=strtoupper(trim((string)($row['country_code']??'')));
				if ($country==='') $country=mb_strtolower(trim((string)($row['land']??'')));
				$id=(int)$team['team_id'];
				$pots[$index][]=['id'=>$id,'country'=>$country];
				$membership[$id]=$index+1;
			}
		}
		return [$pots,$membership];
	}

	private static function tryGenerateLeaguePhase(DbConnection $db, $seasonId, $comp, array $options = array()) {
		$cupName = self::cupName($comp);
		$core = self::usesCoreQualification($db, (int)$seasonId);
		if (!$core && self::fixedQualificationEnabled($db)) return;
		$teams = self::qualificationTeams($db, $seasonId, $comp, $core ? '' : $cupName);
		if ($core && count($teams) !== 36) {
			throw new DomainException('Die gespeicherte Startliste für '.$cupName.' muss 36 Vereine enthalten.');
		}
		if (count($teams) < 2) return;
		$format = self::getCompetitionFormatPlan(
			count($teams),
			(int) getConfig('intcomp_league_phase_matchdays', 8)
		);

		$days = max(1, (int) (($options['matchday_interval_days'] ?? getConfig('intcomp_matchday_interval_days', 3))));
		$firstTs = (int) (($options['start_ts'] ?? (int) strtotime('today 20:00:00',getNowAsTimestamp())));
		if ($firstTs < getNowAsTimestamp()) $firstTs = getNowAsTimestamp() + 3600;
        $calendar=RmdSeasonCalendar::forSeason($db,(int)$seasonId);
        $firstTs=RmdSeasonCalendar::kickoff($calendar,$cupName,'Ligaphase Spieltag 1')?:$firstTs;
		$played = array();
		$homeCount = array();
		$existingMatchdayCounts = array();
		$existingMatchdayTeams = array();
		$existingMatchdayTimestamps = array();
		$existing = $db->querySelect(
			'home_verein,gast_verein,pokalrunde,datum',
			'spiel',
			"saison_id = %d AND spieltyp = 'Pokalspiel' AND pokalname = '%s' AND pokalrunde LIKE 'Ligaphase Spieltag %%'",
			array((int) $seasonId, $cupName),
			5000
		);
		while ($row = $existing->fetch_array()) {
			$home = (int) ($row['home_verein'] ?? 0);
			$guest = (int) ($row['gast_verein'] ?? 0);
			if ($home < 1 || $guest < 1) {
				continue;
			}
			$key = $home < $guest ? $home . ':' . $guest : $guest . ':' . $home;
			$played[$key] = true;
			$homeCount[$home] = (int) ($homeCount[$home] ?? 0) + 1;
			if (preg_match('/(\d+)\s*$/', (string) ($row['pokalrunde'] ?? ''), $match)) {
				$existingMatchday = (int) $match[1];
				$existingMatchdayCounts[$existingMatchday] = (int) ($existingMatchdayCounts[$existingMatchday] ?? 0) + 1;
				$existingMatchdayTeams[$existingMatchday][$home] = true;
				$existingMatchdayTeams[$existingMatchday][$guest] = true;
				if (!isset($existingMatchdayTimestamps[$existingMatchday])) {
					$existingMatchdayTimestamps[$existingMatchday] = (int) ($row['datum'] ?? 0);
				}
			}
		}
		$existing->free();

		$stored=FmtvService::round($db,(int)$seasonId,$cupName,'Ligaphase');
        if (!$played && (!$stored || !FmtvService::nativeCount($db,$stored))) {
            $rounds=count($teams)===36?($comp==='ecl'?6:8):(int)$format['league_matchdays'];
            RmdCompetitionRewards::freezeInternational($db,(int)$seasonId,$comp,$cupName,intdiv(count($teams),2)*$rounds);
        }
		if ($stored && FmtvService::nativeCount($db,$stored)) return;
		if (!$played && count($teams)===36) {
			$matchdays=$comp==='ecl'?6:8;
			$show=$stored?:FmtvService::reserve($db,(int)$seasonId,$cupName,'Ligaphase',$firstTs,18*$matchdays,'league');
			if ($show) {
				FmtvService::locked($db,$show,static function () use ($db,$seasonId,$cupName,$comp,$teams,$days,$firstTs,$options,$show,$core,$calendar) {
					if (FmtvService::nativeCount($db,$show)) return;
					try {
						[$pots,$membership]=self::fmtvPots($db,$teams,$comp);
						$pairings=FmtvLeagueDraw::plan($pots);
						$fixtures=[];
						$previous=0;
						foreach ($pairings as $index=>$pairs) {
							$nominal=max(RmdCompetitionTimes::shift($firstTs,$index*$days),RmdCompetitionTimes::shift($previous,$days));
							$previous=RmdSeasonCalendar::kickoff($calendar,$cupName,'Ligaphase Spieltag '.($index+1))
                                ?:self::applyCompetitionKickoffTime($db,self::nextFreeInternationalDate($db,$seasonId,$nominal),$comp,$options);
							foreach ($pairs as [$home,$away]) $fixtures[]=['spieltyp'=>'Pokalspiel','pokalname'=>$cupName,
								'pokalrunde'=>'Ligaphase Spieltag '.($index+1),'saison_id'=>(int)$seasonId,'spieltag'=>$index+1,
								'datum'=>$previous,'home_verein'=>$home,'gast_verein'=>$away];
						}
						FmtvService::stage($db,$show,$fixtures,$membership);
					} catch (DomainException $error) {
						FmtvService::rows($db,'UPDATE fmtv_show SET last_error=? WHERE id=?',[$error->getMessage(),$show['id']]);
						if ($core) throw $error;
					}
				});
				return;
			}
		}

		if ($core) {
			if ($played) return;
			throw new DomainException('Die 36er-Ligaphase für '.$cupName.' benötigt einen verfügbaren offiziellen fmTV-Auslosungstermin.');
		}
		$leaguePhaseMatchdays = (int) $format['league_matchdays'];
		$created = 0;
		$previousMatchdayTs = 0;
		$matchesPerMatchday = (int) floor(count($teams) / 2);
		$show=$stored;
		if (!$played && !$show) $show=FmtvService::reserve($db,(int)$seasonId,$cupName,'Ligaphase',$firstTs,
			$matchesPerMatchday*$leaguePhaseMatchdays,'league');
		$fixtures=[];
		for ($md = 1; $md <= $leaguePhaseMatchdays; $md++) {
			$existingCount = (int) ($existingMatchdayCounts[$md] ?? 0);
			if ($existingCount >= $matchesPerMatchday) {
				continue;
			}
			$availableTeams = array_values(array_filter($teams, function ($team) use ($existingMatchdayTeams, $md) {
				return !isset($existingMatchdayTeams[$md][(int) $team['team_id']]);
			}));
			$roundPairs = self::buildRoundPairs($availableTeams, $played, (int) (($options['avoid_same_league_phase'] ?? 1)) === 1);
			$missingMatches = $matchesPerMatchday - $existingCount;
			if (count($roundPairs) !== $missingMatches) {
				return;
			}
			$nominalTs = RmdCompetitionTimes::shift($firstTs,($md-1)*$days);
			if ($previousMatchdayTs > 0 && $nominalTs < RmdCompetitionTimes::shift($previousMatchdayTs,$days)) {
				$nominalTs = RmdCompetitionTimes::shift($previousMatchdayTs,$days);
			}
			$matchdayTs = (int) ($existingMatchdayTimestamps[$md] ?? 0);
			if ($matchdayTs < 1) {
				$matchdayTs=RmdSeasonCalendar::kickoff($calendar,$cupName,'Ligaphase Spieltag '.$md)
                    ?:self::applyCompetitionKickoffTime($db,self::nextFreeInternationalDate($db,$seasonId,$nominalTs),$comp,$options);
			}
			$previousMatchdayTs = $matchdayTs;
			foreach ($roundPairs as $pair) {
				$a = (int) $pair[0];
				$b = (int) $pair[1];
				$keyAB = ($a < $b) ? ($a . ':' . $b) : ($b . ':' . $a);
				$played[$keyAB] = TRUE;
				$ha = (int) ($homeCount[$a] ?? 0);
				$hb = (int) ($homeCount[$b] ?? 0);
				if ($ha >= 4 && $hb < 4) {
					$home = $b;
				} elseif ($hb >= 4 && $ha < 4) {
					$home = $a;
				} else {
					$home = ($ha <= $hb) ? $a : $b;
				}
				$guest = ($home === $a) ? $b : $a;
				$homeCount[$home] = (int) ($homeCount[$home] ?? 0) + 1;
				$fixture=array(
					'spieltyp' => 'Pokalspiel',
					'pokalname' => $cupName,
					'pokalrunde' => 'Ligaphase Spieltag ' . $md,
					'saison_id' => (string) (int) $seasonId,
					'spieltag' => (string) $md,
					'datum' => (string) $matchdayTs,
					'home_verein' => (string) $home,
					'gast_verein' => (string) $guest
				);
				$fixtures[]=$fixture;
				$created++;
			}
		}
		if ($show) {
			FmtvService::locked($db,$show,static function () use ($db,$show,$fixtures) {
				if (!FmtvService::nativeCount($db,$show)) FmtvService::stage($db,$show,$fixtures);
			});
		} elseif ($created > 0) {
			RmdForumDraw::saveNativeFixtures($db,(int)$seasonId,(string)$cupName,'Ligaphase',$fixtures);
			self::emitUefaDrawInboxMessages($db, (int) $seasonId, $cupName);
			self::emitUefaDrawMessage($db);
		}
	}

	/** Sends every managed participant its own structured league-phase schedule. */
	private static function emitUefaDrawInboxMessages(DbConnection $db, $seasonId, $cupName) {
		if (!class_exists('MessagesDataService') || !getConfig('messages_enabled')) return;
		$sql = "SELECT M.spieltag,M.datum,M.home_verein,M.gast_verein,H.name AS home_name,G.name AS guest_name,H.bild AS home_crest,G.bild AS guest_crest "
			. "FROM spiel M INNER JOIN verein H ON H.id=M.home_verein INNER JOIN verein G ON G.id=M.gast_verein "
			. "WHERE M.saison_id=" . (int) $seasonId . " AND M.pokalname='" . $db->connection->real_escape_string((string) $cupName) . "' "
			. "AND M.pokalrunde LIKE 'Ligaphase Spieltag %' ORDER BY M.spieltag ASC,M.datum ASC";
		$result = $db->connection->query($sql);
		$byTeam = array();
		if ($result) {
			while ($m = $result->fetch_assoc()) {
				foreach (array('home','away') as $venue) {
					$teamId = (int) ($venue === 'home' ? $m['home_verein'] : $m['gast_verein']);
					$opponent = $venue === 'home' ? 'guest' : 'home';
					$byTeam[$teamId][] = array('round'=>(int) $m['spieltag'],'date'=>date('d.m.Y',(int) $m['datum']),'time'=>date('H:i',(int) $m['datum']),
						'venue'=>$venue,'opponent'=>(string)$m[$opponent.'_name'],'crest'=>basename((string)$m[$opponent.'_crest']));
				}
			}
			$result->free();
		}
		foreach ($byTeam as $teamId => $fixtures) {
			$team = $db->querySelect('COALESCE(user_id_actual,user_id) AS uid,name', 'verein', 'id = %d', (int) $teamId, 1);
			$row = $team->fetch_array(); $team->free();
			$userId = (int) ($row['uid'] ?? 0);
			if ($userId < 1) continue;
			$plain = 'Die Auslosung der Ligaphase wurde abgeschlossen. Ihrem Verein wurden die unten aufgeführten Begegnungen zugelost.';
			$content = MessagesDataService::buildStructuredMessageContent($plain, array(
				'category'=>'competitions','priority'=>'important','action_required'=>false,
				'fixtures_title'=>'Spielplan der Ligaphase','fixtures'=>$fixtures,
				'context'=>array('title'=>$cupName,'name'=>'Ligaphase','subtitle'=>'Saison-Spielplan','meta'=>'Betrifft ' . (string) ($row['name'] ?? 'Ihren Verein')),
				'actions'=>array(array('label'=>'Wettbewerb anzeigen','page'=>'international-competition'),array('label'=>'Spielplan öffnen','page'=>'alltimetable','primary'=>true)),
				'quick_links'=>array(array('label'=>'Vollständiger Spielplan','page'=>'alltimetable'))
			));
			$letter = array('empfaenger_id'=>(string) $userId,'absender_id'=>null,'absender_name'=>'UEFA','datum'=>(string) getNowAsTimestamp(),'betreff'=>substr('Auslosung ' . $cupName . ' Ligaphase',0,50),'nachricht'=>$content,'gelesen'=>'0','typ'=>'eingang');
			MessagesDataService::mergeBriefeVereinId($db, $letter, (int) $teamId);
			$db->queryInsert($letter, 'briefe');
		}
	}

	private static function buildRoundPairs(array $teams, array $played, $avoidSameLeague) {
		$pool = array_values($teams);
		if (count($pool) < 2) return array();
		$gamesByTeam = array();
		foreach (array_keys($played) as $pairKey) {
			$parts = explode(':', (string) $pairKey, 2);
			if (count($parts) !== 2) continue;
			$a = (int) $parts[0]; $b = (int) $parts[1];
			$gamesByTeam[$a] = (int) ($gamesByTeam[$a] ?? 0) + 1;
			$gamesByTeam[$b] = (int) ($gamesByTeam[$b] ?? 0) + 1;
		}

		$candidatePools = array($pool);
		// Odd fields need one bye. Try clubs with the highest number of completed
		// fixtures first so participation stays balanced, but retain alternatives
		// if that particular bye would make the remaining draw impossible.
		if ((count($pool) % 2) !== 0) {
			shuffle($pool);
			usort($pool, function ($a, $b) use ($gamesByTeam) {
				$ga = (int) ($gamesByTeam[(int) $a['team_id']] ?? 0);
				$gb = (int) ($gamesByTeam[(int) $b['team_id']] ?? 0);
				return $gb <=> $ga;
			});
			$candidatePools = array();
			foreach ($pool as $byeIndex => $byeTeam) {
				$withoutBye = $pool;
				array_splice($withoutBye, $byeIndex, 1);
				$candidatePools[] = $withoutBye;
			}
		}

		// First try with the association restriction, then relax only that soft
		// rule. Already played pairings always remain forbidden.
		foreach ($candidatePools as $candidatePool) {
			$pairs = self::searchRoundPairing($candidatePool, $played, (bool) $avoidSameLeague);
			if ($pairs === false && $avoidSameLeague) {
				$pairs = self::searchRoundPairing($candidatePool, $played, false);
			}
			if (is_array($pairs)) return $pairs;
		}
		return array();
	}

	private static function searchRoundPairing(array $pool, array $played, $avoidSameLeague) {
		if (!count($pool)) return array();
		if ((count($pool) % 2) !== 0) return false;

		// Pick the most constrained club first. This prevents the old greedy
		// algorithm from getting stuck in the final pair despite a valid draw.
		$bestIndex = -1;
		$bestCandidates = array();
		foreach ($pool as $index => $team) {
			$candidates = array();
			foreach ($pool as $candidateIndex => $candidate) {
				if ($candidateIndex === $index) continue;
				$a = (int) $team['team_id']; $b = (int) $candidate['team_id'];
				$key = $a < $b ? $a . ':' . $b : $b . ':' . $a;
				if (isset($played[$key])) continue;
				if ($avoidSameLeague && (int) $team['league_id'] === (int) $candidate['league_id']) continue;
				$candidates[] = $candidateIndex;
			}
			if ($bestIndex < 0 || count($candidates) < count($bestCandidates)) {
				$bestIndex = $index;
				$bestCandidates = $candidates;
			}
		}
		if ($bestIndex < 0 || !count($bestCandidates)) return false;
		shuffle($bestCandidates);
		$team = $pool[$bestIndex];
		foreach ($bestCandidates as $candidateIndex) {
			$candidate = $pool[$candidateIndex];
			$remaining = array();
			foreach ($pool as $index => $item) {
				if ($index !== $bestIndex && $index !== $candidateIndex) $remaining[] = $item;
			}
			$rest = self::searchRoundPairing($remaining, $played, $avoidSameLeague);
			if ($rest !== false) {
				array_unshift($rest, array((int) $team['team_id'], (int) $candidate['team_id']));
				return $rest;
			}
		}
		return false;
	}

	private static function tryAdvanceCompetition(WebSoccer $websoccer, DbConnection $db, $seasonId, $cupName, array $options = array()) {
		$leagueRows = $db->querySelect('id,home_verein,gast_verein,home_tore,gast_tore,berechnet,pokalrunde', 'spiel', "saison_id = %d AND pokalname = '%s' AND pokalrunde LIKE 'Ligaphase Spieltag %%' ORDER BY id ASC", array((int) $seasonId, $cupName), 5000);
		$matches = array();
		$allDone = TRUE;
		$matchdays = array();
		while ($m = $leagueRows->fetch_array()) {
			$matches[] = $m;
			if ((string) ($m['berechnet'] ?? '0') !== '1') $allDone = FALSE;
			if (preg_match('/(\d+)\s*$/', (string) ($m['pokalrunde'] ?? ''), $matchdayMatch)) {
				$matchdays[(int) $matchdayMatch[1]] = true;
			}
		}
		$leagueRows->free();
		if (!count($matches) || !$allDone) return;

		$table = self::buildTableFromMatches($matches);
		if (!count($table)) return;
		$competitionCode = self::competitionCodeFromCupName($cupName);
		$participants = self::qualificationTeams($db, $seasonId, $competitionCode, $cupName);
		$knownTableTeams = array();
		foreach ($table as $tableTeam) $knownTableTeams[(int) $tableTeam['team_id']] = true;
		foreach ($participants as $participant) {
			$teamId = (int) $participant['team_id'];
			if ($teamId > 0 && !isset($knownTableTeams[$teamId])) {
				$table[] = array('team_id' => $teamId, 'pts' => 0, 'gd' => 0, 'gf' => 0, 'ga' => 0, 'played' => 0, 'wins' => 0, 'draws' => 0, 'losses' => 0, 'form' => array());
			}
		}
		usort($table, array('InternationalCompetitionService', 'sortTableRows'));
		$format = self::getCompetitionFormatPlan(count($table), (int) getConfig('intcomp_league_phase_matchdays', 8));
		$liveFormat=FmtvService::round($db,(int)$seasonId,(string)$cupName,'Ligaphase');
		$numberOfDays=$liveFormat?intdiv((int)$liveFormat['expected'],max(1,intdiv(count($table),2))):(int)$format['league_matchdays'];
		if (count($matchdays) < $numberOfDays) return;
		$expectedLeagueMatches = $numberOfDays * (int) floor(count($table) / 2);
		if (count($matches) < $expectedLeagueMatches) return;
		$startRound = (string) $format['knockout_round'];
		$knockoutSize = (int) $format['knockout_size'];
		if ($startRound === '' || $knockoutSize < 2) return;

		if ($liveFormat && count($table)===36 && !self::roundExists($db,$seasonId,$cupName,'Achtelfinale')) {
			$days=max(1,(int)($options['matchday_interval_days']??getConfig('intcomp_matchday_interval_days',3)));
			$ranked=array_map('intval',array_column($table,'team_id'));
			if (!self::roundExists($db,$seasonId,$cupName,'Play-offs')) {
				$kickoff=self::latestCompetitionTimestamp($db,$seasonId,$cupName,'Ligaphase Spieltag %')+$days*86400;
				self::createRoundMatches($db,$seasonId,$cupName,'Play-offs',FmtvKnockoutDraw::playoffs($ranked),$kickoff,true,$days);
				return;
			}
			$winners=self::completedRoundWinners($db,$seasonId,$cupName,'Play-offs',true);
			if (count($winners)===8) {
				$kickoff=self::latestCompetitionTimestamp($db,$seasonId,$cupName,'Play-offs%')+$days*86400;
				self::createRoundMatches($db,$seasonId,$cupName,'Achtelfinale',FmtvKnockoutDraw::roundOfSixteen($ranked,$winners),$kickoff,true,$days);
			}
			return;
		}
		$hasAnyKnockout = false;
		foreach (array('Achtelfinale', 'Viertelfinale', 'Halbfinale', 'Finale') as $roundName) {
			if (self::roundExists($db, $seasonId, $cupName, $roundName)) {
				$hasAnyKnockout = true;
				break;
			}
		}
		if (!$hasAnyKnockout) {
			$days = max(1, (int) ($options['matchday_interval_days'] ?? getConfig('intcomp_matchday_interval_days', 3)));
			$baseTs = self::latestCompetitionTimestamp($db, $seasonId, $cupName, 'Ligaphase Spieltag %') + ($days * 86400);
			$koTwoLegs = (int) ($options['ko_two_legs'] ?? getConfig('intcomp_ko_two_legs', 1)) === 1;
			$qualified = array_slice($table, 0, $knockoutSize);
			$teamIds = array();
			foreach ($qualified as $qualifiedTeam) $teamIds[] = (int) $qualifiedTeam['team_id'];
			$pairs = self::pairTeams($teamIds, array(), false);
			self::createRoundMatches($db, $seasonId, $cupName, $startRound, $pairs, $baseTs, $koTwoLegs && $startRound !== 'Finale', $days);
			if (!FmtvService::round($db,(int)$seasonId,(string)$cupName,$startRound)) self::emitUefaDrawMessage($db);
			return;
		}

		self::advanceKnockoutRound($websoccer, $db, $seasonId, $cupName, 'Achtelfinale', 'Viertelfinale', $options);
		self::advanceKnockoutRound($websoccer, $db, $seasonId, $cupName, 'Viertelfinale', 'Halbfinale', $options);
		self::advanceKnockoutRound($websoccer, $db, $seasonId, $cupName, 'Halbfinale', 'Finale', $options);
	}

	private static function advanceKnockoutRound(WebSoccer $websoccer, DbConnection $db, $seasonId, $cupName, $round, $nextRound, array $options = array()) {
		if (!self::roundExists($db, $seasonId, $cupName, $round)) return;
		if (self::roundExists($db, $seasonId, $cupName, $nextRound)) return;
		$koTwoLegs = (int) ($options['ko_two_legs'] ?? getConfig('intcomp_ko_two_legs', 1)) === 1;
		$liveFormat=FmtvService::round($db,(int)$seasonId,(string)$cupName,'Ligaphase');
		$bracket=$liveFormat && (int)$liveFormat['expected']>=108;
		$currentRoundHasTwoLegs = ($bracket || $koTwoLegs) && $round !== 'Finale';
		$winners = self::completedRoundWinners($db, $seasonId, $cupName, $round, $currentRoundHasTwoLegs);
		if (!count($winners)) return;
		self::payRound($websoccer, $db, $seasonId, $cupName, $round, $winners);
		$days = max(1, (int) ($options['matchday_interval_days'] ?? getConfig('intcomp_matchday_interval_days', 3)));
		$nextTs = self::latestCompetitionTimestamp($db, $seasonId, $cupName, $round . '%') + ($days * 86400);
		if ($nextRound === 'Finale') {
			if (count($winners) === 2) {
				self::createRoundMatches($db, $seasonId, $cupName, 'Finale', array(array((int) $winners[0], (int) $winners[1])), $nextTs);
			}
			return;
		}
		if ((count($winners) % 2) !== 0) return;
		$pairs = $bracket?FmtvKnockoutDraw::bracket($winners):self::pairTeams($winners, array(), false);
		self::createRoundMatches($db,$seasonId,$cupName,$nextRound,$pairs,$nextTs,($bracket || $koTwoLegs) && $nextRound!=='Finale',$days);
		if (!FmtvService::round($db,(int)$seasonId,(string)$cupName,$nextRound)) self::emitUefaDrawMessage($db);
	}

	private static function completedRoundWinners(DbConnection $db, $seasonId, $cupName, $round, $twoLegs) {
		$winners = array();
		if ($twoLegs) {
			$rows = $db->querySelect(
				'home_verein,gast_verein,home_tore,gast_tore,berechnet,pokalrunde,winner_team_id',
				'spiel',
				"saison_id = %d AND pokalname = '%s' AND (pokalrunde = '%s (Hin)' OR pokalrunde = '%s (Rueck)') ORDER BY id ASC",
				array((int) $seasonId, $cupName, $round, $round),
				500
			);
			$ties = array();
			while ($row = $rows->fetch_array()) {
				if ((string) ($row['berechnet'] ?? '0') !== '1') {
					$ties = array();
					break;
				}
				$a = (int) ($row['home_verein'] ?? 0);
				$b = (int) ($row['gast_verein'] ?? 0);
				$key = ($a < $b) ? ($a . ':' . $b) : ($b . ':' . $a);
				$ties[$key][] = $row;
			}
			$rows->free();
			if (!count($ties)) {
				return self::completedRoundWinners($db, $seasonId, $cupName, $round, false);
			}
			foreach ($ties as $legs) {
				if (count($legs) !== 2) {
					return array();
				}
				$winner = self::winnerFromTwoLegs($legs[0], $legs[1]);
				if ($winner < 1) {
					$decisionId = self::ensureDecisionMatch($db, $seasonId, $cupName, $round, $legs[0], $legs[1]);
					if ($decisionId > 0) {
						$decision = $db->querySelect('home_verein,gast_verein,home_tore,gast_tore,berechnet,winner_team_id', 'spiel', 'id = %d', $decisionId, 1);
						$decisionRow = $decision ? $decision->fetch_array() : null;
						if ($decision) {
							$decision->free();
						}
						if ($decisionRow && (string) ($decisionRow['berechnet'] ?? '0') === '1') {
							$winner = self::winnerFromRow($decisionRow);
						}
					}
				}
				if ($winner < 1) {
					return array();
				}
				$winners[] = $winner;
			}
			return $winners;
		}

		$rows = $db->querySelect(
			'home_verein,gast_verein,home_tore,gast_tore,berechnet,winner_team_id',
			'spiel',
			"saison_id = %d AND pokalname = '%s' AND pokalrunde = '%s' ORDER BY id ASC",
			array((int) $seasonId, $cupName, $round),
			200
		);
		while ($row = $rows->fetch_array()) {
			if ((string) ($row['berechnet'] ?? '0') !== '1') {
				$winners = array();
				break;
			}
			$winners[] = self::winnerFromRow($row);
		}
		$rows->free();
		return $winners;
	}

	private static function emitUefaDrawMessage(DbConnection $db) {
		$federationId = self::resolveHostFederationId($db);
		if ($federationId < 1 || !class_exists('FederationDataService')) return;
		$fedName = self::resolveHostFederationName($db, $federationId);
		FederationDataService::emitAssociationMessage(
			$db,
			array('league_id' => 0, 'club_id' => 0, 'scope' => 'international'),
			'intcomp_draw',
			'de',
			array('verband' => $fedName),
			'competition'
		);
		FederationDataService::addSocialEvent(
			$db,
			$federationId,
			'intcomp_draw',
			'UEFA: Auslosung',
			'Die UEFA hat die naechste Runde ausgelost und terminiert.'
		);
	}

	/**
	 * Distributes the entire current UEFA federation fund equally to all CL+EL participants of the season.
	 * Runs only once per season and federation (logged).
	 */
	private static function distributeUefaFundToParticipantsOnGenerate(WebSoccer $websoccer, DbConnection $db, $seasonId) {
		$seasonId = (int) $seasonId;
		if ($seasonId < 1) return;
		if (!class_exists('FederationDataService')) return;
		$federationId = self::resolveHostFederationId($db);
		if ($federationId < 1) return;

		self::ensureSchema($db);
		$chk = $db->querySelect('id', self::T_UEFA_DIST, 'season_id = %d AND federation_id = %d', array($seasonId, $federationId), 1);
		$done = $chk->fetch_array();
		$chk->free();
		if ($done) return;

		$bal = (int) FederationDataService::getFederationFundBalance($db, $federationId);
		if ($bal <= 0) {
			$db->queryInsert(array(
				'season_id' => (string) $seasonId,
				'federation_id' => (string) $federationId,
				'amount_total' => '0',
				'team_count' => '0',
				'amount_per_team' => '0',
				'created_at' => (string) getNowAsTimestamp()
			), self::T_UEFA_DIST);
			return;
		}

		// collect unique participants of CL + EL for this season
		$qualWhere = "season_id = %d AND (competition = 'cl' OR competition = 'el'";
		if ((int) getConfig('intcomp_ecl_enabled', 0) === 1) {
			$qualWhere .= " OR competition = 'ecl'";
		}
		$qualWhere .= ')';
		$res = $db->querySelect('team_id', self::T_QUAL, $qualWhere, array($seasonId), 700);
		$teamIds = array();
		while ($r = $res->fetch_array()) {
			$id = (int) ($r['team_id'] ?? 0);
			if ($id > 0) $teamIds[$id] = true;
		}
		$res->free();
		$teamIds = array_keys($teamIds);
		$count = count($teamIds);
		if ($count < 1) return;

		$per = (int) floor($bal / $count);
		if ($per < 1) {
			$db->queryInsert(array(
				'season_id' => (string) $seasonId,
				'federation_id' => (string) $federationId,
				'amount_total' => (string) $bal,
				'team_count' => (string) $count,
				'amount_per_team' => '0',
				'created_at' => (string) getNowAsTimestamp()
			), self::T_UEFA_DIST);
			return;
		}

		$totalPaid = 0;
		foreach ($teamIds as $teamId) {
			BankAccountDataService::creditAmount($websoccer, $db, (int) $teamId, $per, 'intcomp_uefa_pool_subject', 'UEFA');
			FederationDataService::debitFederationFund($db, $federationId, $per, 'payout_redistribution',
				'UEFA: Gleichmaessige Ausschüttung an Teilnehmer (CL/EL/ECL).', 0, 0, (int) $teamId, $per, 0);
			$totalPaid += $per;
		}

		$db->queryInsert(array(
			'season_id' => (string) $seasonId,
			'federation_id' => (string) $federationId,
			'amount_total' => (string) $bal,
			'team_count' => (string) $count,
			'amount_per_team' => (string) $per,
			'created_at' => (string) getNowAsTimestamp()
		), self::T_UEFA_DIST);

		// optional message
		FederationDataService::addSocialEvent(
			$db,
			$federationId,
			'intcomp_uefa_pool',
			'UEFA: Ausschüttung',
			'Die UEFA hat den aktuellen Kassenstand gleichmäßig an alle Teilnehmer der Champions League, Europa League und Conference League ausgeschüttet.'
		);
	}

	private static function ensureDecisionMatch(DbConnection $db, $seasonId, $cupName, $round, array $leg1, array $leg2) {
		$a = (int) ($leg1['home_verein'] ?? 0);
		$b = (int) ($leg1['gast_verein'] ?? 0);
		if ($a < 1 || $b < 1) return 0;
		$teamA = min($a, $b);
		$teamB = max($a, $b);
		$r = $db->querySelect('id', 'spiel',
			"saison_id = %d AND pokalname = '%s' AND pokalrunde = '%s (Entscheidung)' AND ((home_verein = %d AND gast_verein = %d) OR (home_verein = %d AND gast_verein = %d))",
			array((int) $seasonId, $cupName, $round, $teamA, $teamB, $teamB, $teamA),
			1
		);
		$row = $r->fetch_array();
		$r->free();
		if ($row && (int) ($row['id'] ?? 0) > 0) return (int) $row['id'];
		$days = max(1, (int) 2);
		$ts = getNowAsTimestamp() + ($days * 86400);
		$db->queryInsert(array(
			'spieltyp' => 'Pokalspiel',
			'pokalname' => $cupName,
			'pokalrunde' => $round . ' (Entscheidung)',
			'saison_id' => (string) (int) $seasonId,
			'datum' => (string) (int) $ts,
			'home_verein' => (string) (int) $teamA,
			'gast_verein' => (string) (int) $teamB,
			'elfmeter' => '1'
		), 'spiel');
		return (int) $db->getLastInsertedId();
	}

	private static function createRoundMatches(DbConnection $db, $seasonId, $cupName, $roundName, array $pairs, $dateTs, $twoLegs = false, $legGapDays = 2) {
        $calendar=RmdSeasonCalendar::forSeason($db,(int)$seasonId);
        $slot=RmdSeasonCalendar::kickoff($calendar,$cupName,$roundName.($twoLegs?' (Hin)':''),getNowAsTimestamp());
        if ($slot) {
            $dateTs=$slot;
        } else {
            if (strcasecmp((string) $roundName, 'Finale') === 0) {
                $dateTs = self::finalTimestampAfterLeague($db, $seasonId, $cupName, $dateTs);
            }
            $dateTs=self::applyCompetitionKickoffTime($db,self::nextFreeInternationalDate($db,$seasonId,$dateTs),self::competitionCodeFromOptionsOrCupName($cupName));
        }
		$days = max(1, min(30, (int) $legGapDays));
		$show=FmtvService::reserve($db,(int)$seasonId,(string)$cupName,(string)$roundName,(int)$dateTs,count($pairs));
		$fixtures=[];
		foreach ($pairs as $p) {
			$home = (int) $p[0];
			$guest = (int) $p[1];
			if ($twoLegs) {
				$fixtures[]=array(
					'spieltyp' => 'Pokalspiel', 'pokalname' => $cupName, 'pokalrunde' => $roundName . ' (Hin)',
					'saison_id' => (string) (int) $seasonId, 'datum' => (string) $dateTs,
					'home_verein' => (string) $home, 'gast_verein' => (string) $guest
				);
                $returnTs=RmdSeasonCalendar::kickoff($calendar,$cupName,$roundName.' (Rueck)',$dateTs+1)
                    ?:self::applyCompetitionKickoffTime($db,self::nextFreeInternationalDate($db,$seasonId,
                        RmdCompetitionTimes::shift($dateTs,$days)),self::competitionCodeFromOptionsOrCupName($cupName));
				$fixtures[]=array(
					'_return'=>1,'spieltyp' => 'Pokalspiel', 'pokalname' => $cupName, 'pokalrunde' => $roundName . ' (Rueck)',
					'saison_id' => (string) (int) $seasonId, 'datum' => (string) $returnTs,
					'home_verein' => (string) $guest, 'gast_verein' => (string) $home
				);
			} else {
				$matchData = array(
					'spieltyp' => 'Pokalspiel', 'pokalname' => $cupName, 'pokalrunde' => $roundName,
					'saison_id' => (string) (int) $seasonId, 'datum' => (string) $dateTs,
					'home_verein' => (string) $home, 'gast_verein' => (string) $guest
				);
				if (strcasecmp((string) $roundName, 'Finale') === 0) {
					$competitionCode = self::competitionCodeFromCupName($cupName);
					$stadiumId = self::resolveInternationalFinalStadium(
						$db,
						$seasonId,
						$competitionCode,
						$home,
						$guest
					);
					if ($stadiumId > 0) {
						$matchData['stadion_id'] = (string) $stadiumId;
					}
				}
				$fixtures[]=$matchData;
			}
		}
		if ($show) {
			FmtvService::locked($db,$show,static function () use ($db,$show,$fixtures) {
				if (!FmtvService::nativeCount($db,$show)) FmtvService::stage($db,$show,$fixtures);
			});
		} else {
			RmdForumDraw::saveNativeFixtures($db,(int)$seasonId,(string)$cupName,(string)$roundName,$fixtures);
		}
	}

	private static function latestCompetitionTimestamp(DbConnection $db, $seasonId, $cupName, $roundPattern) {
		$r = $db->querySelect(
			'MAX(datum) AS latest_ts',
			'spiel',
			"saison_id = %d AND pokalname = '%s' AND pokalrunde LIKE '%s'",
			array((int) $seasonId, $cupName, $roundPattern),
			1
		);
		$row = $r ? $r->fetch_array() : null;
		if ($r) $r->free();
		$latest = (int) ($row['latest_ts'] ?? 0);
		return $latest > 0 ? $latest : getNowAsTimestamp();
	}

	private static function pairTeams(array $teamIds, array $leagueMap = array(), $avoidSameLeague = false) {
		$ids = array_values(array_map('intval', $teamIds));
		shuffle($ids);
		$pairs = array();
		while (count($ids) > 1) {
			$a = array_pop($ids);
			$bIndex = count($ids) - 1;
			if ($avoidSameLeague && isset($leagueMap[$a])) {
				for ($i = count($ids) - 1; $i >= 0; $i--) {
					$candidate = (int) $ids[$i];
					if (!isset($leagueMap[$candidate])) { $bIndex = $i; break; }
					if ((int) $leagueMap[$candidate] !== (int) $leagueMap[$a]) { $bIndex = $i; break; }
				}
			}
			$b = (int) $ids[$bIndex];
			array_splice($ids, $bIndex, 1);
			$pairs[] = array($a, $b);
		}
		return $pairs;
	}


	private static function payRound(WebSoccer $websoccer, DbConnection $db, $seasonId, $cupName, $roundName, array $winnerTeamIds) {
        $code=self::competitionCodeFromCupName($cupName);
        if ($code && RmdCompetitionRewards::snapshot($db,(int)$seasonId,'international',$code)) return;
		$cfg = 0;
		if ($cupName === self::cupName('cl')) {
			if ($roundName === 'Achtelfinale') $cfg = (int) getConfig('intcomp_cl_award_r16', 5000000);
			elseif ($roundName === 'Halbfinale') $cfg = (int) getConfig('intcomp_cl_award_semi', 15000000);
			elseif ($roundName === 'Finale') $cfg = (int) getConfig('intcomp_cl_award_final', 60000000);
		} elseif ($cupName === self::cupName('ecl')) {
			if ($roundName === 'Achtelfinale') $cfg = (int) getConfig('intcomp_ecl_award_r16', 1000000);
			elseif ($roundName === 'Halbfinale') $cfg = (int) getConfig('intcomp_ecl_award_semi', 3500000);
			elseif ($roundName === 'Finale') $cfg = (int) getConfig('intcomp_ecl_award_final', 22000000);
		} else {
			if ($roundName === 'Achtelfinale') $cfg = (int) getConfig('intcomp_el_award_r16', 1500000);
			elseif ($roundName === 'Halbfinale') $cfg = (int) getConfig('intcomp_el_award_semi', 5750000);
			elseif ($roundName === 'Finale') $cfg = (int) getConfig('intcomp_el_award_final', 40000000);
		}
		if ($cfg <= 0) return;
		$federationId = self::resolveHostFederationId($db);
		$leagueId = 0;
		$fedName = self::resolveHostFederationName($db, $federationId);
		foreach ($winnerTeamIds as $teamId) {
			$exists = $db->querySelect('id', self::T_PAYOUT, "season_id = %d AND competition_name = '%s' AND round_name = '%s' AND team_id = %d", array((int) $seasonId, $cupName, $roundName, (int) $teamId), 1);
			$r = $exists->fetch_array();
			$exists->free();
			if ($r) continue;
			$booked = CompetitionPrizeService::credit(
				$websoccer,
				$db,
				(int) $teamId,
				(int) $cfg,
				'intcomp_round_award_subject',
				$cupName . ' - ' . $roundName,
				'international',
				0,
				(int) $seasonId,
				$cupName . ':' . $roundName
			);
			if ($booked && $federationId > 0 && class_exists('FederationDataService')) {
				// payout is money leaving the federation fund
				FederationDataService::debitFederationFund($db, $federationId, (int) $cfg, 'payout_prize', 'Preisgeld: ' . $cupName . ' - ' . $roundName, $leagueId, 0, (int) $teamId, (int) $cfg, 0);
				FederationDataService::emitAssociationMessage(
					$db,
					array('league_id' => $leagueId, 'club_id' => (int) $teamId, 'scope' => 'international'),
					'intcomp_prize_payout',
					'de',
					array('verband' => $fedName, 'betrag' => (string) (int) $cfg, 'liga' => ''),
					'competition'
				);
				FederationDataService::addSocialEvent(
					$db,
					$federationId,
					'intcomp_prize_payout',
					'UEFA: Preisgelder',
					'Die UEFA hat die Praemien fuer den Wettbewerb und seine jeweilige Runde ausgezahlt.'
				);
			}
			$db->queryInsert(array(
				'season_id' => (string) (int) $seasonId,
				'competition_name' => substr((string) $cupName, 0, 64),
				'round_name' => substr((string) $roundName, 0, 64),
				'team_id' => (string) (int) $teamId,
				'amount' => (string) (int) $cfg,
				'created_at' => (string) getNowAsTimestamp()
			), self::T_PAYOUT);
		}
	}

	private static function resolveHostFederationId(DbConnection $db) {
		$code = trim((string) getConfig('intcomp_supercup_host_federation_code', 'UEFA'));
		if (!strlen($code)) $code = 'UEFA';
		$r = $db->querySelect('id', 'federation', 'code = \'%s\'', $code, 1);
		$row = $r->fetch_array();
		$r->free();
		if ($row && (int) ($row['id'] ?? 0) > 0) return (int) $row['id'];
		$r = $db->querySelect('id', 'federation', 'name = \'%s\'', $code, 1);
		$row = $r->fetch_array();
		$r->free();
		return (int) ($row['id'] ?? 0);
	}

	private static function resolveHostFederationName(DbConnection $db, $federationId) {
		$federationId = (int) $federationId;
		if ($federationId < 1) return 'UEFA';
		$r = $db->querySelect('name', 'federation', 'id = %d', $federationId, 1);
		$row = $r->fetch_array();
		$r->free();
		return (string) ($row['name'] ?? 'UEFA');
	}

	private static function roundExists(DbConnection $db, $seasonId, $cupName, $roundName) {
		if (FmtvService::nativeCount($db,FmtvService::round($db,(int)$seasonId,(string)$cupName,(string)$roundName))) return true;
		$r = $db->querySelect(
			'id',
			'spiel',
			"saison_id = %d AND pokalname = '%s' AND (pokalrunde = '%s' OR pokalrunde = '%s (Hin)' OR pokalrunde = '%s (Rueck)')",
			array((int) $seasonId, $cupName, $roundName, $roundName, $roundName),
			1
		);
		$row = $r->fetch_array();
		$r->free();
		return (bool) $row;
	}

	public static function buildTableFromMatches(array $matches) {
		$table = array();
		foreach ($matches as $m) {
			$h = (int) ($m['home_verein'] ?? 0);
			$g = (int) ($m['gast_verein'] ?? 0);
			if ($h < 1 || $g < 1) continue;
			if (!isset($table[$h])) $table[$h] = array('team_id' => $h, 'pts' => 0, 'gd' => 0, 'gf' => 0, 'ga' => 0, 'played' => 0, 'wins' => 0, 'draws' => 0, 'losses' => 0, 'form' => array());
			if (!isset($table[$g])) $table[$g] = array('team_id' => $g, 'pts' => 0, 'gd' => 0, 'gf' => 0, 'ga' => 0, 'played' => 0, 'wins' => 0, 'draws' => 0, 'losses' => 0, 'form' => array());

			// Angesetzte, aber noch nicht berechnete Spiele gehoeren bereits zur
			// Teilnehmerliste, duerfen jedoch nicht als 0:0 gewertet werden.
			if ((int) ($m['berechnet'] ?? 0) !== 1) continue;

			$ht = (int) ($m['home_tore'] ?? 0);
			$gt = (int) ($m['gast_tore'] ?? 0);
			$table[$h]['gf'] += $ht;
			$table[$g]['gf'] += $gt;
			$table[$h]['ga'] += $gt;
			$table[$g]['ga'] += $ht;
			$table[$h]['gd'] += ($ht - $gt);
			$table[$g]['gd'] += ($gt - $ht);
			$table[$h]['played'] += 1;
			$table[$g]['played'] += 1;
			if ($ht > $gt) {
				$table[$h]['pts'] += 3; $table[$h]['wins']++; $table[$g]['losses']++;
				$table[$h]['form'][] = 'W'; $table[$g]['form'][] = 'L';
			} elseif ($gt > $ht) {
				$table[$g]['pts'] += 3; $table[$g]['wins']++; $table[$h]['losses']++;
				$table[$h]['form'][] = 'L'; $table[$g]['form'][] = 'W';
			} else {
				$table[$h]['pts'] += 1; $table[$g]['pts'] += 1; $table[$h]['draws']++; $table[$g]['draws']++;
				$table[$h]['form'][] = 'D'; $table[$g]['form'][] = 'D';
			}
		}
		foreach ($table as &$row) {
			$row['form'] = array_slice($row['form'], -5);
		}
		unset($row);
		return array_values($table);
	}

	public static function sortTableRows($a, $b) {
		if ((int) $a['pts'] !== (int) $b['pts']) return ((int) $b['pts'] - (int) $a['pts']);
		if ((int) $a['gd'] !== (int) $b['gd']) return ((int) $b['gd'] - (int) $a['gd']);
		if ((int) $a['gf'] !== (int) $b['gf']) return ((int) $b['gf'] - (int) $a['gf']);
		return ((int) $a['team_id'] - (int) $b['team_id']);
	}

	private static function winnerFromRow(array $r) {
		$h = (int) ($r['home_verein'] ?? 0);
		$g = (int) ($r['gast_verein'] ?? 0);
		$storedWinner = (int) ($r['winner_team_id'] ?? 0);
		if ($storedWinner === $h || $storedWinner === $g) return $storedWinner;
		$ht = (int) ($r['home_tore'] ?? 0);
		$gt = (int) ($r['gast_tore'] ?? 0);
		if ($ht > $gt) return $h;
		if ($gt > $ht) return $g;
		return ($h < $g) ? $h : $g;
	}

	private static function winnerFromTwoLegs(array $leg1, array $leg2) {
		$a1 = (int) ($leg1['home_verein'] ?? 0);
		$b1 = (int) ($leg1['gast_verein'] ?? 0);
		$h1 = (int) ($leg1['home_tore'] ?? 0);
		$g1 = (int) ($leg1['gast_tore'] ?? 0);
		$a2 = (int) ($leg2['home_verein'] ?? 0);
		$b2 = (int) ($leg2['gast_verein'] ?? 0);
		$h2 = (int) ($leg2['home_tore'] ?? 0);
		$g2 = (int) ($leg2['gast_tore'] ?? 0);
		$teamA = min($a1, $b1);
		$teamB = max($a1, $b1);
		$goalsA = 0;
		$goalsB = 0;
		// leg1
		if ($a1 === $teamA) { $goalsA += $h1; $goalsB += $g1; } else { $goalsA += $g1; $goalsB += $h1; }
		// leg2
		if ($a2 === $teamA) { $goalsA += $h2; $goalsB += $g2; } else { $goalsA += $g2; $goalsB += $h2; }
		if ($goalsA > $goalsB) return $teamA;
		if ($goalsB > $goalsA) return $teamB;
		return 0;
	}

	private static function tryGenerateSuperCup(DbConnection $db, $seasonId, array $options = array()) {
		if (RmdCompetitionTimes::ready($db)) {
			$from=RmdCompetitionTimes::settings($db)['international']['sc'][2];
			if (!$from || self::seasonSeqBySeasonId($db,(int)$seasonId)<$from) return;
		}
		$seasonId = self::canonicalSeasonId($db, $seasonId);
		if ($seasonId < 1) return;
		$name = (string) getConfig('intcomp_supercup_name', 'Super Cup');
		$exists = $db->querySelect('id', 'spiel', "saison_id = %d AND pokalname = '%s'", array((int) $seasonId, $name), 1);
		$row = $exists->fetch_array();
		$exists->free();
		if ($row) return;
		$previousSeasonName = self::previousSeasonName($db, $seasonId);
		if ($previousSeasonName === '') return;
		$clWinner = self::archivedWinnerBySeasonName($db, $previousSeasonName, 'cl');
		$elWinner = self::archivedWinnerBySeasonName($db, $previousSeasonName, 'el');
		if ($clWinner < 1 || $elWinner < 1 || $clWinner === $elWinner) return;
		$ts=RmdSeasonCalendar::kickoff(RmdSeasonCalendar::forSeason($db,(int)$seasonId),$name,'Supercup')
            ?: (int)($options['supercup_start_ts']??0);
		if ($ts < 1) {
			$ts = self::defaultSuperCupDate($db, $seasonId);
		}
		if (RmdCompetitionTimes::ready($db)) $ts=self::applyCompetitionKickoffTime($db,$ts,'sc',$options);
		$matchData = array(
			'spieltyp' => 'Pokalspiel', 'pokalname' => $name, 'pokalrunde' => 'Finale',
			'saison_id' => (string) (int) $seasonId, 'datum' => (string) (int) $ts,
			'home_verein' => (string) (int) $clWinner, 'gast_verein' => (string) (int) $elWinner
		);
		$stadiumId = self::resolveInternationalFinalStadium($db, $seasonId, 'sc', $clWinner, $elWinner);
		if ($stadiumId > 0) {
			$matchData['stadion_id'] = (string) $stadiumId;
		}
        RmdCompetitionRewards::freezeInternational($db,(int)$seasonId,'sc',$name,0);
		$db->queryInsert($matchData, 'spiel');
	}

	public static function competitionCodeFromCupName($cupName) {
		$cupName = trim((string) $cupName);
		foreach (array('cl', 'el', 'ecl') as $code) {
			if ($cupName === self::cupName($code)) {
				return $code;
			}
		}
		if ($cupName === trim((string) getConfig('intcomp_supercup_name', 'Super Cup'))) {
			return 'sc';
		}
		return '';
	}

	private static function previousSeasonName(DbConnection $db, $seasonId) {
		$seasonId = self::canonicalSeasonId($db, $seasonId);
		if ($seasonId < 1) return '';
		$current = $db->querySelect('name', 'saison', 'id = %d', $seasonId, 1);
		$currentRow = $current->fetch_array();
		$current->free();
		$currentName = trim((string) ($currentRow['name'] ?? ''));
		if ($currentName === '') return '';

		$names = array();
		$result = $db->executeQuery(
			"SELECT name,MIN(id) AS first_id FROM saison"
			. " WHERE name IS NOT NULL AND TRIM(name) <> ''"
			. ' GROUP BY name ORDER BY first_id ASC'
		);
		if ($result) {
			while ($row = $result->fetch_array()) {
				$names[] = trim((string) ($row['name'] ?? ''));
			}
			$result->free();
		}
		$index = array_search($currentName, $names, true);
		if ($index === false || $index < 1) return '';
		return (string) $names[$index - 1];
	}

	private static function archivedWinnerBySeasonName(DbConnection $db, $seasonName, $competitionCode) {
		self::ensureSchema($db);
		$seasonName = trim((string) $seasonName);
		$competitionCode = trim((string) $competitionCode);
		if ($seasonName === '' || $competitionCode === '') return 0;
		$result = $db->querySelect(
			'winner_team_id',
			self::T_ARCHIVE,
			"season_name = '%s' AND competition_code = '%s' AND winner_team_id > 0 ORDER BY id DESC",
			array($seasonName, $competitionCode),
			1
		);
		$row = $result->fetch_array();
		$result->free();
		$winner = (int) ($row['winner_team_id'] ?? 0);
		if ($winner > 0) return $winner;

		$cupName = self::cupName($competitionCode);
		$result = $db->querySelect(
			'M.home_verein,M.gast_verein,M.home_tore,M.gast_tore,M.berechnet,M.winner_team_id',
			'spiel AS M INNER JOIN saison AS S ON S.id = M.saison_id',
			"S.name = '%s' AND M.pokalname = '%s' AND M.pokalrunde = 'Finale' AND M.berechnet = '1' ORDER BY M.id DESC",
			array($seasonName, $cupName),
			1
		);
		$row = $result->fetch_array();
		$result->free();
		return $row ? self::winnerFromRow($row) : 0;
	}

	private static function defaultSuperCupDate(DbConnection $db, $seasonId) {
		$seasonId = self::canonicalSeasonId($db, $seasonId);
		$season = $db->querySelect('name', 'saison', 'id = %d', $seasonId, 1);
		$seasonRow = $season->fetch_array();
		$season->free();
		$seasonName = trim((string) ($seasonRow['name'] ?? ''));
		$firstLeagueMatch = 0;
		if ($seasonName !== '') {
			$result = $db->querySelect(
				'MIN(M.datum) AS first_match',
				'spiel AS M INNER JOIN saison AS S ON S.id = M.saison_id',
				"S.name = '%s' AND M.spieltyp = 'Ligaspiel' AND M.datum > 0",
				$seasonName,
				1
			);
			$row = $result->fetch_array();
			$result->free();
			$firstLeagueMatch = (int) ($row['first_match'] ?? 0);
		}
		$leadDays = 3;
		if ($firstLeagueMatch > 0) {
			return $firstLeagueMatch - ($leadDays * 86400);
		}
		return getNowAsTimestamp() + (3 * 86400);
	}

	private static function resolveInternationalFinalStadium(DbConnection $db, $seasonId, $competitionCode, $homeTeamId, $guestTeamId) {
		$seasonId = self::canonicalSeasonId($db, $seasonId);
		$competitionCode = trim((string) $competitionCode);
		$homeTeamId = (int) $homeTeamId;
		$guestTeamId = (int) $guestTeamId;
		if ($seasonId < 1) return 0;

		if (self::databaseTableExists($db, 'stadium_final_host')) {
			$seasonIds = array($seasonId);
			$seasonResult = $db->querySelect('name', 'saison', 'id = %d', $seasonId, 1);
			$seasonRow = $seasonResult ? $seasonResult->fetch_array() : null;
			if ($seasonResult) $seasonResult->free();
			$seasonName = trim((string) ($seasonRow['name'] ?? ''));
			if ($seasonName !== '') {
				$idsResult = $db->querySelect('id', 'saison', "name = '%s'", $seasonName, 500);
				while ($idsResult && ($idsRow = $idsResult->fetch_array())) {
					$seasonIds[] = (int) ($idsRow['id'] ?? 0);
				}
				if ($idsResult) $idsResult->free();
				$seasonIds = array_values(array_unique(array_filter($seasonIds)));
			}
			$result = $db->querySelect(
				'stadium_id,team_id',
				'stadium_final_host',
				"season_id IN (" . implode(',', $seasonIds) . ") AND competition_code = '%s' ORDER BY id DESC",
				array($competitionCode),
				1
			);
			$row = $result->fetch_array();
			$result->free();
			$stadiumId = (int) ($row['stadium_id'] ?? 0);
			$hostTeamId = (int) ($row['team_id'] ?? 0);
			if ($stadiumId > 0 && $hostTeamId !== $homeTeamId && $hostTeamId !== $guestTeamId) {
				return $stadiumId;
			}
		}

		$result = $db->executeQuery(
			'SELECT V.stadion_id,'
			. '(COALESCE(ST.p_steh,0)+COALESCE(ST.p_sitz,0)+'
			. 'COALESCE(ST.p_haupt_steh,0)+COALESCE(ST.p_haupt_sitz,0)+'
			. 'COALESCE(ST.p_vip,0)) AS capacity'
			. ' FROM verein V INNER JOIN stadion ST ON ST.id = V.stadion_id'
			. ' WHERE V.id NOT IN (' . $homeTeamId . ',' . $guestTeamId . ')'
			. " AND V.stadion_id > 0 AND (V.nationalteam IS NULL OR V.nationalteam <> '1')"
			. ' ORDER BY capacity DESC,V.id ASC LIMIT 1'
		);
		$row = $result ? $result->fetch_array() : null;
		if ($result) $result->free();
		return (int) ($row['stadion_id'] ?? 0);
	}

	private static function databaseTableExists(DbConnection $db, $tableName) {
		$tableName = trim((string) $tableName);
		if ($tableName === '') return false;
		$result = $db->executeQuery(
			"SHOW TABLES LIKE '" . $db->connection->escape_string($tableName) . "'"
		);
		$exists = $result && (int) $result->num_rows > 0;
		if ($result) $result->free();
		return $exists;
	}

	public static function getCompetitionOverview(DbConnection $db, $seasonId, $cupName) {
		$matches = array();
		$select = 'id,pokalrunde,datum,home_verein,gast_verein,home_tore,gast_tore,berechnet,elfmeter,zuschauer';
		if (class_exists('MatchesDataService')) {
			foreach (array('decision_type', 'home_penalty_goals', 'gast_penalty_goals') as $optionalColumn) {
				if (MatchesDataService::spielTableHasColumn($db, $optionalColumn)) {
					$select .= ',' . $optionalColumn;
				}
			}
		}
		$r = $db->querySelect(
			$select,
			'spiel',
			"saison_id = %d AND pokalname = '%s' ORDER BY datum ASC, id ASC",
			array((int) $seasonId, $cupName),
			5000
		);
		while ($row = $r->fetch_array()) $matches[] = $row;
		$r->free();
		$table = self::buildTableFromMatches(array_filter($matches, function ($m) {
			return (strpos((string) ($m['pokalrunde'] ?? ''), 'Ligaphase Spieltag ') === 0);
		}));
		usort($table, array('InternationalCompetitionService', 'sortTableRows'));
		return array('matches' => $matches, 'table' => $table);
	}

	public static function getArchiveRows(DbConnection $db, $competitionCode, $limit = 60) {
		self::ensureSchema($db);
		$competitionCode = substr(trim((string) $competitionCode), 0, 16);
		$rows = array();
		$r = $db->querySelect('*', self::T_ARCHIVE, "competition_code = '%s' ORDER BY season_id DESC", array($competitionCode), (int) max(1, min(200, (int) $limit)));
		while ($row = $r->fetch_array()) $rows[] = $row;
		$r->free();
		return $rows;
	}

	public static function getArchiveRow(DbConnection $db, $seasonId, $competitionCode) {
		self::ensureSchema($db);
		$seasonId = (int) $seasonId;
		$competitionCode = substr(trim((string) $competitionCode), 0, 16);
		if ($seasonId < 1 || $competitionCode === '') return null;
		$r = $db->querySelect('*', self::T_ARCHIVE, 'season_id = %d AND competition_code = \'%s\'', array($seasonId, $competitionCode), 1);
		$row = $r->fetch_array();
		$r->free();
		return $row ? $row : null;
	}

	private static function updateArchiveIfFinalDone(DbConnection $db, $seasonId, $competitionCode) {
		self::ensureSchema($db);
		$seasonId = (int) $seasonId;
		$competitionCode = trim((string) $competitionCode);
		if (!in_array($competitionCode, array('cl', 'el', 'ecl', 'sc'), true)) return;
		$exists = $db->querySelect('id', self::T_ARCHIVE, 'season_id = %d AND competition_code = \'%s\'', array($seasonId, $competitionCode), 1);
		$e = $exists->fetch_array();
		$exists->free();
		if ($e) return;

		$cupName = ($competitionCode === 'sc')
			? (string) getConfig('intcomp_supercup_name', 'Super Cup')
			: self::cupName($competitionCode);

		$final = $db->querySelect('home_verein,gast_verein,home_tore,gast_tore,berechnet,winner_team_id', 'spiel',
			"saison_id = %d AND pokalname = '%s' AND pokalrunde = 'Finale' ORDER BY id DESC",
			array($seasonId, $cupName),
			1
		);
		$f = $final->fetch_array();
		$final->free();
		if (!$f || (string) ($f['berechnet'] ?? '0') !== '1') return;
		$winner = self::winnerFromRow($f);
		$finalist = ((int) ($f['home_verein'] ?? 0) === $winner) ? (int) ($f['gast_verein'] ?? 0) : (int) ($f['home_verein'] ?? 0);

		// season name
		$sr = $db->querySelect('name', 'saison', 'id = %d', $seasonId, 1);
		$srow = $sr->fetch_array();
		$sr->free();
		$seasonName = (string) ($srow['name'] ?? '');

		// top scorer + assists via spiel_berechnung
		$topScorerId = 0; $topGoals = 0;
		$topAssistId = 0; $topAssists = 0;
		$ts = $db->querySelect('B.spieler_id,SUM(B.tore) AS g', 'spiel_berechnung AS B INNER JOIN spiel AS M ON M.id = B.spiel_id',
			"M.saison_id = %d AND M.pokalname = '%s' AND M.berechnet = '1' GROUP BY B.spieler_id ORDER BY g DESC, B.spieler_id ASC",
			array($seasonId, $cupName),
			1
		);
		$trow = $ts->fetch_array();
		$ts->free();
		if ($trow) { $topScorerId = (int) ($trow['spieler_id'] ?? 0); $topGoals = (int) ($trow['g'] ?? 0); }
		$as = $db->querySelect('B.spieler_id,SUM(COALESCE(B.assists,0)) AS a', 'spiel_berechnung AS B INNER JOIN spiel AS M ON M.id = B.spiel_id',
			"M.saison_id = %d AND M.pokalname = '%s' AND M.berechnet = '1' GROUP BY B.spieler_id ORDER BY a DESC, B.spieler_id ASC",
			array($seasonId, $cupName),
			1
		);
		$arow = $as->fetch_array();
		$as->free();
		if ($arow) { $topAssistId = (int) ($arow['spieler_id'] ?? 0); $topAssists = (int) ($arow['a'] ?? 0); }

		// best player: best avg rating (note) with min minutes
		$bp = $db->querySelect('B.spieler_id,AVG(B.note) AS n,SUM(B.minuten_gespielt) AS mins', 'spiel_berechnung AS B INNER JOIN spiel AS M ON M.id = B.spiel_id',
			"M.saison_id = %d AND M.pokalname = '%s' AND M.berechnet = '1' GROUP BY B.spieler_id HAVING mins >= 180 ORDER BY n DESC, mins DESC, B.spieler_id ASC",
			array($seasonId, $cupName),
			1
		);
		$bprow = $bp->fetch_array();
		$bp->free();
		$bestPlayerId = $bprow ? (int) ($bprow['spieler_id'] ?? 0) : 0;

		$db->queryInsert(array(
			'season_id' => (string) $seasonId,
			'season_name' => substr($seasonName, 0, 32),
			'competition_code' => $competitionCode,
			'competition_name' => substr($cupName, 0, 64),
			'winner_team_id' => (string) (int) $winner,
			'finalist_team_id' => (string) (int) $finalist,
			'top_scorer_player_id' => (string) (int) $topScorerId,
			'top_scorer_goals' => (string) (int) $topGoals,
			'top_assist_player_id' => (string) (int) $topAssistId,
			'top_assist_assists' => (string) (int) $topAssists,
			'best_player_id' => (string) (int) $bestPlayerId,
			'created_at' => (string) getNowAsTimestamp()
		), self::T_ARCHIVE);
		CoreDomainEventPublisherService::publishRequired(
			WebSoccer::getInstance(),
			$db,
			DomainEventTypes::COMPETITION_COMPLETED_V1,
			'international_competition',
			(int) $seasonId,
			'competition-completed:international:' . (int) $seasonId . ':' . $competitionCode,
			array(
				'competition_type' => 'international_club',
				'competition_code' => $competitionCode,
				'competition_name' => $cupName,
				'season_id' => (int) $seasonId,
				'winner_team_id' => (int) $winner,
				'finalist_team_id' => (int) $finalist,
				'top_scorer_player_id' => (int) $topScorerId,
				'top_assist_player_id' => (int) $topAssistId,
				'best_player_id' => (int) $bestPlayerId
			)
		);
	}
}

?>
