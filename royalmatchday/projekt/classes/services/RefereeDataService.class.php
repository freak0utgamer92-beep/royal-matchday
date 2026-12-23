<?php
/******************************************************
 * Schiedsrichter: Schema, Zuteilung, Profil für Simulation, Nachspiel-Noten.
 ******************************************************/

class RefereeDataService {
	private static $_schemaEnsured = false;

	private static function _cfg($key, $default = '') {
		global $conf;
		return isset($conf[$key]) ? $conf[$key] : $default;
	}

	private static function _cfgInt($key, $default = 0) {
		return (int) self::_cfg($key, (string) (int) $default);
	}

	public static function isEnabled() {
		return self::_cfgInt('ref_enabled', 1) === 1;
	}

	public static function isSmartMatchingEnabled() {
		return self::_cfgInt('ref_smart_matching', 1) === 1;
	}

	public static function ensureSchema(DbConnection $db) {
		if (self::$_schemaEnsured) { return true; }

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (!$db || !$db->connection) {
			return;
		}
		self::$_schemaEnsured = true;
		$c = $db->connection;

		@$c->query("CREATE TABLE IF NOT EXISTS `referee` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`seed_key` varchar(191) DEFAULT NULL,
			`source_pack` varchar(64) NOT NULL DEFAULT '',
			`is_real` tinyint(1) NOT NULL DEFAULT 0,
			`name` varchar(128) NOT NULL,
			`age` tinyint(3) UNSIGNED NOT NULL DEFAULT 35,
			`nation` varchar(64) NOT NULL DEFAULT '',
			`picture` varchar(255) DEFAULT NULL,
			`liga_id` int(10) NOT NULL DEFAULT 0,
			`home_region` varchar(96) NOT NULL DEFAULT '',
			`national_status` enum('active','paused','retired') NOT NULL DEFAULT 'active',
			`matches_total` int(10) NOT NULL DEFAULT 0,
			`matches_derby` int(10) NOT NULL DEFAULT 0,
			`matches_international` int(10) NOT NULL DEFAULT 0,
			`matches_finals` int(10) NOT NULL DEFAULT 0,
			`attr_strenge` tinyint(3) UNSIGNED NOT NULL DEFAULT 50,
			`attr_kulanz` tinyint(3) UNSIGNED NOT NULL DEFAULT 50,
			`attr_laufstaerke` tinyint(3) UNSIGNED NOT NULL DEFAULT 50,
			`attr_autoritaet` tinyint(3) UNSIGNED NOT NULL DEFAULT 50,
			`attr_erfahrung_spiele` int(10) NOT NULL DEFAULT 0,
			`attr_stressresistenz` tinyint(3) UNSIGNED NOT NULL DEFAULT 50,
			`attr_var_kompetenz` tinyint(3) UNSIGNED NOT NULL DEFAULT 50,
			`attr_fairness` tinyint(3) UNSIGNED NOT NULL DEFAULT 50,
			`attr_entscheidungsqualitaet` tinyint(3) UNSIGNED NOT NULL DEFAULT 50,
			`comm_style` enum('wenig','normal','viel') NOT NULL DEFAULT 'normal',
			`tend_quick_yellow` tinyint(1) NOT NULL DEFAULT 0,
			`tend_few_fouls` tinyint(1) NOT NULL DEFAULT 0,
			`tend_home_friendly` tinyint(1) NOT NULL DEFAULT 0,
			`tend_stops_often` tinyint(1) NOT NULL DEFAULT 0,
			`tend_advantage` tinyint(1) NOT NULL DEFAULT 0,
			`tend_physical` tinyint(1) NOT NULL DEFAULT 0,
			`tend_body_contact_fast` tinyint(1) NOT NULL DEFAULT 0,
			`tend_rustic` tinyint(1) NOT NULL DEFAULT 0,
			`tend_nervous_big_games` tinyint(1) NOT NULL DEFAULT 0,
			`career_level` enum('A','B','C','D') NOT NULL DEFAULT 'C',
			`international_prestige` tinyint(3) UNSIGNED NOT NULL DEFAULT 0,
			`international_allowed` tinyint(1) NOT NULL DEFAULT 0,
			`international_category` enum('none','international','first','elite') NOT NULL DEFAULT 'none',
			`international_since` smallint(5) UNSIGNED NOT NULL DEFAULT 0,
			`international_experience` int(10) UNSIGNED NOT NULL DEFAULT 0,
			`min_rest_days` tinyint(3) UNSIGNED NOT NULL DEFAULT 2,
			`max_season_matches` smallint(5) UNSIGNED NOT NULL DEFAULT 40,
			`available_national` tinyint(1) NOT NULL DEFAULT 1,
			`available_international` tinyint(1) NOT NULL DEFAULT 1,
			`available_cup` tinyint(1) NOT NULL DEFAULT 1,
			`base_rating` decimal(3,1) NOT NULL DEFAULT 6.0,
			`top_match_suitability` enum('low','medium','high','very_high') NOT NULL DEFAULT 'medium',
			`derby_suitability` enum('low','medium','high','very_high') NOT NULL DEFAULT 'medium',
			`style_short_profile` varchar(255) NOT NULL DEFAULT '',
			`rating_season_points` int(11) NOT NULL DEFAULT 0,
			`rating_season_matches` int(11) NOT NULL DEFAULT 0,
			`suspended_until` int(10) NOT NULL DEFAULT 0,
			`active` tinyint(1) NOT NULL DEFAULT 1,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uq_referee_seed_key` (`seed_key`),
			KEY `idx_referee_active` (`active`),
			KEY `idx_referee_level` (`career_level`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		self::_ensureRefereeColumn($c, 'seed_key', "varchar(191) DEFAULT NULL");
		self::_ensureRefereeColumn($c, 'source_pack', "varchar(64) NOT NULL DEFAULT ''");
		self::_ensureRefereeColumn($c, 'is_real', "tinyint(1) NOT NULL DEFAULT 0");
		self::_ensureRefereeColumn($c, 'liga_id', "int(10) NOT NULL DEFAULT 0");
		self::_ensureRefereeColumn($c, 'home_region', "varchar(96) NOT NULL DEFAULT ''");
		self::_ensureRefereeColumn($c, 'national_status', "enum('active','paused','retired') NOT NULL DEFAULT 'active'");
		self::_ensureRefereeColumn($c, 'international_category', "enum('none','international','first','elite') NOT NULL DEFAULT 'none'");
		self::_ensureRefereeColumn($c, 'international_since', "smallint(5) UNSIGNED NOT NULL DEFAULT 0");
		self::_ensureRefereeColumn($c, 'international_experience', "int(10) UNSIGNED NOT NULL DEFAULT 0");
		self::_ensureRefereeColumn($c, 'min_rest_days', "tinyint(3) UNSIGNED NOT NULL DEFAULT 2");
		self::_ensureRefereeColumn($c, 'max_season_matches', "smallint(5) UNSIGNED NOT NULL DEFAULT 40");
		self::_ensureRefereeColumn($c, 'available_national', "tinyint(1) NOT NULL DEFAULT 1");
		self::_ensureRefereeColumn($c, 'available_international', "tinyint(1) NOT NULL DEFAULT 1");
		self::_ensureRefereeColumn($c, 'available_cup', "tinyint(1) NOT NULL DEFAULT 1");
		self::_ensureRefereeColumn($c, 'base_rating', "decimal(3,1) NOT NULL DEFAULT 6.0");
		self::_ensureRefereeColumn($c, 'top_match_suitability', "enum('low','medium','high','very_high') NOT NULL DEFAULT 'medium'");
		self::_ensureRefereeColumn($c, 'derby_suitability', "enum('low','medium','high','very_high') NOT NULL DEFAULT 'medium'");
		self::_ensureRefereeColumn($c, 'style_short_profile', "varchar(255) NOT NULL DEFAULT ''");
		self::_ensureRefereeIndex($c, 'uq_referee_seed_key', '`seed_key`', true);
		self::_ensureRefereeIndex($c, 'idx_referee_liga', '`liga_id`');
		self::_ensureRefereeIndex($c, 'idx_referee_international', '`international_allowed`,`international_category`');

		@$c->query("CREATE TABLE IF NOT EXISTS `referee_liga` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`liga_id` int(10) NOT NULL,
			`referee_id` int(10) NOT NULL,
			`priority` enum('top','normal','backup') NOT NULL DEFAULT 'normal',
			`sort_order` smallint(5) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uq_referee_liga` (`liga_id`,`referee_id`),
			KEY `idx_rl_liga` (`liga_id`),
			KEY `idx_rl_ref` (`referee_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		@$c->query("CREATE TABLE IF NOT EXISTS `referee_match_rating` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`spiel_id` int(10) NOT NULL,
			`referee_id` int(10) NOT NULL,
			`rating` decimal(4,2) NOT NULL,
			`yellows_total` smallint(5) NOT NULL DEFAULT 0,
			`reds_total` smallint(5) NOT NULL DEFAULT 0,
			`penalty_incidents` smallint(5) NOT NULL DEFAULT 0,
			`created_at` int(10) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uq_referee_match` (`spiel_id`),
			KEY `idx_rmr_ref` (`referee_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		self::_ensureSpielRefereeColumn($db);

		if (class_exists('RefereeDecisionLogService')) {
			RefereeDecisionLogService::ensureSchema($db);
		}
		if (class_exists('RefereeSeasonService')) {
			RefereeSeasonService::ensureSchema($db);
		}
	}

	private static function _ensureRefereeColumn($connection, $column, $definition) {
		$column = preg_replace('/[^a-z0-9_]/i', '', (string) $column);
		if ($column === '') return;
		$check = @$connection->query("SHOW COLUMNS FROM `referee` LIKE '" . $column . "'");
		$exists = $check && $check->num_rows > 0;
		if ($check) $check->free();
		if (!$exists) @$connection->query("ALTER TABLE `referee` ADD COLUMN `" . $column . "` " . $definition);
	}

	private static function _ensureRefereeIndex($connection, $index, $columns, $unique = false) {
		$index = preg_replace('/[^a-z0-9_]/i', '', (string) $index);
		if ($index === '') return;
		$escaped = $connection->real_escape_string($index);
		$check = @$connection->query("SHOW INDEX FROM `referee` WHERE Key_name='" . $escaped . "'");
		$exists = $check && $check->num_rows > 0;
		if ($check) $check->free();
		if (!$exists) {
			$kind = $unique ? 'UNIQUE KEY' : 'KEY';
			@$connection->query("ALTER TABLE `referee` ADD " . $kind . " `" . $index . "` (" . $columns . ")");
		}
	}

	public static function syncDomesticLeaguePool(DbConnection $db, $refereeId, $leagueId) {
		$refereeId = (int) $refereeId;
		$leagueId = (int) $leagueId;
		if ($refereeId < 1 || !$db || !$db->connection) return false;
		$db->queryUpdate(array('liga_id' => $leagueId), 'referee', 'id = %d', $refereeId);
		$db->queryDelete('referee_liga', 'referee_id = %d', $refereeId);
		if ($leagueId > 0) {
			$db->queryInsert(array(
				'liga_id' => $leagueId,
				'referee_id' => $refereeId,
				'priority' => 'normal',
				'sort_order' => 0,
			), 'referee_liga');
		}
		return true;
	}

	private static function _ensureSpielRefereeColumn(DbConnection $db) {
		if (!$db->connection) {
			return;
		}
		$col = 'referee_id';
		$esc = mysqli_real_escape_string($db->connection, $col);
		$chk = @$db->connection->query("SHOW COLUMNS FROM `spiel` LIKE '" . $esc . "'");
		if ($chk && $chk->num_rows > 0) {
			if ($chk) {
				$chk->free();
			}
			return;
		}
		if ($chk) {
			$chk->free();
		}
		@$db->connection->query("ALTER TABLE `spiel` ADD COLUMN `referee_id` int(10) DEFAULT NULL");
		@$db->connection->query("ALTER TABLE `spiel` ADD KEY `idx_spiel_referee` (`referee_id`)");
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function getRowById(DbConnection $db, $refereeId) {
		self::ensureSchema($db);
		$id = (int) $refereeId;
		if ($id < 1) {
			return null;
		}
		$result = $db->querySelect('*', 'referee', 'id = %d', $id);
		$row = $result->fetch_array();
		$result->free();
		return $row ? $row : null;
	}

	/**
	 * Normalisiert DB-Zeile für Simulation & Bridge (0–100, Flags).
	 *
	 * @param array<string,mixed>|null $row
	 * @return array<string,mixed>|null
	 */
	public static function profileFromRow($row) {
		if (!$row || !is_array($row)) {
			return null;
		}
		$clamp = function ($v) {
			return max(0, min(100, (int) $v));
		};
		return array(
			'id' => (int) $row['id'],
			'name' => isset($row['name']) ? (string) $row['name'] : '',
			'attr_strenge' => $clamp(isset($row['attr_strenge']) ? $row['attr_strenge'] : 50),
			'attr_kulanz' => $clamp(isset($row['attr_kulanz']) ? $row['attr_kulanz'] : 50),
			'attr_laufstaerke' => $clamp(isset($row['attr_laufstaerke']) ? $row['attr_laufstaerke'] : 50),
			'attr_autoritaet' => $clamp(isset($row['attr_autoritaet']) ? $row['attr_autoritaet'] : 50),
			'attr_stressresistenz' => $clamp(isset($row['attr_stressresistenz']) ? $row['attr_stressresistenz'] : 50),
			'attr_var_kompetenz' => $clamp(isset($row['attr_var_kompetenz']) ? $row['attr_var_kompetenz'] : 50),
			'attr_fairness' => $clamp(isset($row['attr_fairness']) ? $row['attr_fairness'] : 50),
			'attr_entscheidungsqualitaet' => $clamp(isset($row['attr_entscheidungsqualitaet']) ? $row['attr_entscheidungsqualitaet'] : 50),
			'tend_quick_yellow' => !empty($row['tend_quick_yellow']),
			'tend_few_fouls' => !empty($row['tend_few_fouls']),
			'tend_home_friendly' => !empty($row['tend_home_friendly']),
			'tend_stops_often' => !empty($row['tend_stops_often']),
			'tend_advantage' => !empty($row['tend_advantage']),
			'tend_physical' => !empty($row['tend_physical']),
			'tend_body_contact_fast' => !empty($row['tend_body_contact_fast']),
			'tend_rustic' => !empty($row['tend_rustic']),
			'tend_nervous_big_games' => !empty($row['tend_nervous_big_games']),
			'career_level' => isset($row['career_level']) ? (string) $row['career_level'] : 'C',
		);
	}

	public static function attachProfileToMatch(DbConnection $db, SimulationMatch $match, $refereeId) {
		$match->refereeProfile = null;
		if (!self::isEnabled()) {
			return;
		}
		$row = self::getRowById($db, $refereeId);
		if (!$row || empty($row['active'])) {
			return;
		}
		$until = isset($row['suspended_until']) ? (int) $row['suspended_until'] : 0;
		if ($until > getNowAsTimestamp()) {
			return;
		}
		$match->refereeProfile = self::profileFromRow($row);
	}

	/**
	 * @param array<string,mixed> $matchinfo
	 */
	/**
	 * Freundschaftsspiel: Schiri vor der Simulation in der DB setzen (z. B. Spielvorschau / Match-Details).
	 *
	 * @param array<string,mixed> $match Zeile wie von MatchesDataService::getMatchById (nach match_spieltyp_raw)
	 */
	public static function ensureFriendlyRefereeOnLoadedMatch(WebSoccer $websoccer, DbConnection $db, array &$match) {
		if (!self::isEnabled() || empty($match['match_id'])) {
			return;
		}
		if (!isset($match['match_spieltyp_raw']) || $match['match_spieltyp_raw'] !== 'Freundschaft') {
			return;
		}
		$rid = isset($match['match_referee_id']) ? (int) $match['match_referee_id'] : 0;
		if ($rid > 0) {
			return;
		}
		if (isset($match['match_simulated']) && $match['match_simulated'] === '1') {
			return;
		}
		$min = isset($match['match_minutes']) ? (int) $match['match_minutes'] : 0;
		if ($min > 0) {
			return;
		}
		self::ensureSchema($db);
		$matchinfo = array(
			'match_id' => (int) $match['match_id'],
			'referee_id' => 0,
			'minutes' => $min,
			'type' => 'Freundschaft',
			'home_match_country' => isset($match['match_home_league_land']) ? trim((string) $match['match_home_league_land']) : '',
			'match_league_id' => isset($match['match_league_id']) ? (int) $match['match_league_id'] : 0,
			'cup_name' => isset($match['match_cup_name']) ? (string) $match['match_cup_name'] : '',
			'cup_roundname' => isset($match['match_cup_round']) ? (string) $match['match_cup_round'] : '',
		);
		self::ensureMatchHasReferee($websoccer, $db, $matchinfo);
		if (empty($matchinfo['referee_id'])) {
			return;
		}
		$newId = (int) $matchinfo['referee_id'];
		$row = self::getRowById($db, $newId);
		if ($row) {
			$match['match_referee_id'] = $newId;
			$match['match_referee_name'] = $row['name'];
			$match['match_referee_nation'] = isset($row['nation']) ? $row['nation'] : '';
			$match['match_referee_level'] = isset($row['career_level']) ? $row['career_level'] : '';
		}
	}

    public static function appointUpcoming(WebSoccer $websoccer,DbConnection $db): array {
        if (!self::isEnabled()) return [];
        self::ensureSchema($db);
        $now=time();
        $rows=RmdSpotlightService::query($db,"SELECT M.id AS match_id, M.referee_id, M.minutes
            FROM spiel M LEFT JOIN liga L ON L.id=M.liga_id
            WHERE M.datum>? AND M.datum<=? AND M.berechnet<>'1' AND COALESCE(M.minutes,0)=0
            AND COALESCE(M.referee_id,0)=0 AND M.blocked<>'1'
            AND M.spieltyp IN ('Ligaspiel','Pokalspiel','Freundschaft')
            AND (M.spieltyp<>'Ligaspiel' OR (COALESCE(L.visibility_mode,'active')<>'disabled' AND NOT ".LeagueVisibilityService::reducedMatchSql('L')."))
            ORDER BY M.datum,M.id LIMIT 40",[$now,$now+3*86400]);
        $missing=[];
        foreach ($rows as $match) {
            self::ensureMatchHasReferee($websoccer,$db,$match);
            if (empty($match['referee_id'])) $missing[]=(int)$match['match_id'];
        }
        return $missing;
    }

    public static function requiresAppointment(array $matchinfo): bool {
        return self::isEnabled() && (in_array($matchinfo['type']??'',['Ligaspiel','Pokalspiel','Freundschaft'],true)
            || self::isInternationalCompetitionMatch($matchinfo));
    }

	public static function ensureMatchHasReferee(WebSoccer $websoccer, DbConnection $db, array &$matchinfo) {
		if (!self::isEnabled()) {
			return;
		}
		self::ensureSchema($db);
		$mid = isset($matchinfo['match_id']) ? (int) $matchinfo['match_id'] : 0;
		if ($mid < 1) {
			return;
		}
		$rid = isset($matchinfo['referee_id']) ? (int) $matchinfo['referee_id'] : 0;
		$minutes = isset($matchinfo['minutes']) ? (int) $matchinfo['minutes'] : 0;
		if ($minutes > 0) {
			return;
		}
		if ($rid > 0) {
			$validated = self::_hydrateMatchInfo($db, $matchinfo);
			$eligible = self::_candidateRowsForMatch($db, $validated);
			foreach ($eligible as $candidate) if ((int) $candidate['id'] === $rid) return;
			$rid = 0;
		}
		$picked = self::pickRefereeForMatch($db, $matchinfo);
		if ($picked < 1) {
			// Kein Kandidat im regulären Pool (z. B. Liga ohne Schiedsrichterpaket):
			// lieber ein zulässiger Schiedsrichter aus dem erweiterten Pool als
			// eine Partie, die gar nicht angepfiffen werden kann.
			$picked = self::pickFallbackRefereeForMatch($db, $matchinfo);
		}
		if ($picked > 0) {
			$db->queryUpdate(array('referee_id' => $picked), 'spiel', 'id = %d', $mid);
			$matchinfo['referee_id'] = $picked;
		} else $matchinfo['referee_id']=0;
	}

	/**
	 * @param array<string,mixed> $matchinfo
	 * @return int referee id or 0
	 */
	public static function pickRefereeForMatch(DbConnection $db, array $matchinfo) {
		self::ensureSchema($db);
		$matchinfo = self::_hydrateMatchInfo($db, $matchinfo);
		$candidates = self::_candidateRowsForMatch($db, $matchinfo);
		if (!count($candidates)) return 0;
		$metrics = self::_assignmentMetrics($db, $candidates, $matchinfo);
		return self::_weightedAppointmentPick($candidates, $metrics, $matchinfo);
	}

	/**
	 * @param array<string,mixed> $matchinfo
	 * @return int 0–100 (höher = anspruchsvolleres Spiel)
	 */
	public static function matchImportance(array $matchinfo) {
		if (isset($matchinfo['importance_score'])) return max(0, min(100, (int) $matchinfo['importance_score']));
		$type = isset($matchinfo['type']) ? (string) $matchinfo['type'] : '';
		$cup = isset($matchinfo['cup_name']) ? (string) $matchinfo['cup_name'] : '';
		$round = isset($matchinfo['cup_roundname']) ? strtolower((string) $matchinfo['cup_roundname']) : '';
		$key = self::_competitionKey($cup, $type);
		$stage = self::_roundStage($round);
		$imp = ($type === 'Freundschaft') ? 20 : (($type === 'Ligaspiel') ? 35 : 55);
		if ($key === 'supercup') return 100;
		$maps = array(
			'cl' => array('league'=>55,'playoff'=>72,'r16'=>78,'qf'=>85,'sf'=>92,'final'=>100),
			'el' => array('league'=>50,'playoff'=>66,'r16'=>73,'qf'=>81,'sf'=>90,'final'=>96),
			'ecl' => array('league'=>45,'playoff'=>61,'r16'=>69,'qf'=>77,'sf'=>87,'final'=>94),
			'wm' => array('league'=>70,'playoff'=>78,'r16'=>83,'qf'=>89,'sf'=>96,'final'=>100),
			'em' => array('league'=>68,'playoff'=>77,'r16'=>82,'qf'=>88,'sf'=>95,'final'=>100),
		);
		if (isset($maps[$key])) $imp = $maps[$key][$stage];
		elseif ($type === 'Pokalspiel') {
			$domestic = array('league'=>55,'playoff'=>62,'r16'=>70,'qf'=>78,'sf'=>86,'final'=>92);
			$imp = $domestic[$stage];
		}
		if (!empty($matchinfo['is_top_match'])) $imp = max($imp, 65);
		if (!empty($matchinfo['is_derby'])) $imp = max($imp, 75);
		if (!empty($matchinfo['is_title_decider'])) $imp = max($imp, 85);
		return max(0, min(100, $imp));
	}

	private static function _hydrateMatchInfo(DbConnection $db, array $matchinfo) {
		$mid = (int) ($matchinfo['match_id'] ?? 0);
		if ($mid > 0) {
			$r = $db->querySelect('id,datum,spieltyp,liga_id,pokalname,pokalrunde,home_verein,gast_verein,saison_id,spieltag', 'spiel', 'id = %d', $mid, 1);
			$row = $r ? $r->fetch_array() : null;
			if ($r) $r->free();
			if ($row) {
				$map = array('match_kickoff_ts'=>'datum','type'=>'spieltyp','match_league_id'=>'liga_id','cup_name'=>'pokalname','cup_roundname'=>'pokalrunde','home_id'=>'home_verein','guest_id'=>'gast_verein','season_id'=>'saison_id','matchday'=>'spieltag');
				foreach ($map as $target => $source) if (!isset($matchinfo[$target]) || $matchinfo[$target] === '' || (int) $matchinfo[$target] === 0) $matchinfo[$target] = $row[$source];
			}
		}
		$home = (int) ($matchinfo['home_id'] ?? 0);
		if (trim((string) ($matchinfo['home_match_country'] ?? '')) === '' && $home > 0) $matchinfo['home_match_country'] = self::getTeamCountry($db, $home);
		$matchinfo['importance_score'] = self::matchImportance($matchinfo);
		$matchinfo['competition_key'] = self::_competitionKey((string) ($matchinfo['cup_name'] ?? ''), (string) ($matchinfo['type'] ?? ''));
		return $matchinfo;
	}

	private static function _competitionKey($cupName, $type) {
		if (trim((string) $type) !== 'Pokalspiel') return '';
		$cup = strtolower(trim((string) $cupName));
		if ($cup === '') return '';
		$configured = array(
			'supercup'=>strtolower(trim((string) getConfig('intcomp_supercup_name','Super Cup'))),
			'cl'=>strtolower(trim((string) getConfig('intcomp_cl_name','Champions League'))),
			'el'=>strtolower(trim((string) getConfig('intcomp_el_name','Europa League'))),
			'ecl'=>strtolower(trim((string) getConfig('intcomp_ecl_name','Conference League'))),
		);
		foreach ($configured as $key => $name) if ($name !== '' && $cup === $name) return $key;
		if (strpos($cup, 'super cup') !== false || strpos($cup, 'supercup') !== false) return 'supercup';
		if (strpos($cup, 'conference') !== false) return 'ecl';
		if (strpos($cup, 'champions') !== false) return 'cl';
		if (strpos($cup, 'europa league') !== false) return 'el';
		if (strpos($cup, 'weltmeister') !== false || strpos($cup, 'world cup') !== false) return 'wm';
		if (strpos($cup, 'europameister') !== false || strpos($cup, 'european championship') !== false) return 'em';
		return '';
	}

	private static function _roundStage($round) {
		$round = strtolower(trim((string) $round));
		if (strpos($round, 'final') !== false && strpos($round, 'halb') === false && strpos($round, 'semi') === false && strpos($round, 'viertel') === false && strpos($round, 'quarter') === false && strpos($round, 'achtel') === false) return 'final';
		if (strpos($round, 'halb') !== false || strpos($round, 'semi') !== false) return 'sf';
		if (strpos($round, 'viertel') !== false || strpos($round, 'quarter') !== false) return 'qf';
		if (strpos($round, 'achtel') !== false || strpos($round, 'round of 16') !== false) return 'r16';
		if (strpos($round, 'play') !== false || strpos($round, 'qual') !== false) return 'playoff';
		return 'league';
	}

	private static function isInternationalCompetitionMatch(array $matchinfo) {
		$key = (string) ($matchinfo['competition_key'] ?? self::_competitionKey((string) ($matchinfo['cup_name'] ?? ''), (string) ($matchinfo['type'] ?? '')));
		return in_array($key, array('cl','el','ecl','supercup','wm','em'), true);
	}

	/**
	 * Ersatzwahl, wenn der reguläre Kandidatenfilter leer bleibt: national
	 * zugelassene, freie Schiedsrichter im Land des Heimteams (danach alle
	 * freien). Die Partie wird dadurch nicht abgesagt; die Auswahl bleibt
	 * sachbezogen (Land, Verfügbarkeit, Ruhezeiten, Saisonlimit).
	 */
	public static function pickFallbackRefereeForMatch(DbConnection $db, array $matchinfo) {
		self::ensureSchema($db);
		$matchinfo = self::_hydrateMatchInfo($db, $matchinfo);
		$base = "R.active=1 AND R.national_status='active' AND (R.suspended_until=0 OR R.suspended_until<" . (int) getNowAsTimestamp() . ")";
		$country = trim((string) ($matchinfo['home_match_country'] ?? ''));
		if ($country === '') $country = self::getTeamCountry($db, (int) ($matchinfo['home_id'] ?? 0));
		$queries = array();
		if ($country !== '') {
			$esc = mysqli_real_escape_string($db->connection, $country);
			$queries[] = $base . " AND R.available_national=1 AND LOWER(TRIM(R.nation))=LOWER('" . $esc . "')";
		}
		$queries[] = $base . ' AND R.available_national=1';
		foreach ($queries as $where) {
			$result = @$db->connection->query('SELECT R.* FROM referee R WHERE ' . $where . ' ORDER BY R.id');
			$rows = array();
			if ($result) {
				while ($row = $result->fetch_assoc()) $rows[] = $row;
				$result->free();
			}
			$rows = self::_filterCandidateRowsByLimits($db, $rows, $matchinfo);
			if (!count($rows)) continue;
			$metrics = self::_assignmentMetrics($db, $rows, $matchinfo);
			$picked = (int) self::_weightedAppointmentPick($rows, $metrics, $matchinfo);
			if ($picked > 0) return $picked;
		}
		return 0;
	}

	private static function _candidateRowsForMatch(DbConnection $db, array $matchinfo) {
		$type = trim((string) ($matchinfo['type'] ?? ''));
		$leagueId = (int) ($matchinfo['match_league_id'] ?? 0);
		$homeId = (int) ($matchinfo['home_id'] ?? 0);
		$guestId = (int) ($matchinfo['guest_id'] ?? 0);
		$key = (string) ($matchinfo['competition_key'] ?? '');
		$base = "R.active=1 AND R.national_status='active' AND (R.suspended_until=0 OR R.suspended_until<" . (int) getNowAsTimestamp() . ")";
		$where = '';
		if (self::isInternationalCompetitionMatch($matchinfo)) {
			$where = $base . " AND R.international_allowed=1 AND R.available_international=1 AND R.international_category<>'none' AND TRIM(R.nation)<>''";
		} elseif ($type === 'Ligaspiel' && $leagueId > 0) {
			$where = $base . ' AND R.available_national=1 AND R.liga_id=' . $leagueId;
		} elseif ($type === 'Pokalspiel') {
			$homeLeague = self::getLeagueRow($db, self::getTeamLeagueId($db, $homeId));
			$guestLeague = self::getLeagueRow($db, self::getTeamLeagueId($db, $guestId));
			$country = trim((string) ($homeLeague['land'] ?? ($matchinfo['home_match_country'] ?? '')));
			$levels = array();
			if ($homeLeague) $levels[] = max(1, (int) ($homeLeague['league_level'] ?? 1));
			if ($guestLeague && strcasecmp($country, (string) ($guestLeague['land'] ?? '')) === 0) $levels[] = max(1, (int) ($guestLeague['league_level'] ?? 1));
			$maxLevel = count($levels) ? min($levels) : 1;
			$esc = mysqli_real_escape_string($db->connection, $country);
			$where = $base . " AND R.available_cup=1 AND LOWER(TRIM(R.nation))=LOWER('" . $esc . "') AND R.liga_id IN (SELECT id FROM liga WHERE LOWER(TRIM(land))=LOWER('" . $esc . "') AND league_level<=" . $maxLevel . ')';
		} elseif ($type === 'Freundschaft') {
			$homeLeague = self::getTeamLeagueId($db, $homeId);
			if ($homeLeague > 0) $where = $base . ' AND R.available_national=1 AND R.liga_id=' . $homeLeague;
		}
		if ($where === '') return array();
		$sql = 'SELECT R.* FROM referee R WHERE ' . $where . ' ORDER BY R.id';
		$result = @$db->connection->query($sql);
		$rows = array();
		if ($result) {
			while ($row = $result->fetch_assoc()) $rows[] = $row;
			$result->free();
		}

		if (self::isInternationalCompetitionMatch($matchinfo)) {
			$homeCountry = strtolower(self::getTeamCountry($db, $homeId));
			$guestCountry = strtolower(self::getTeamCountry($db, $guestId));
			if ($homeCountry === '' || $guestCountry === '') return array();
			$rules = self::_internationalCategoryWeights($key, self::_roundStage((string) ($matchinfo['cup_roundname'] ?? '')));
			$rows = array_values(array_filter($rows, function($row) use ($homeCountry, $guestCountry, $rules, $key) {
				$nation = strtolower(trim((string) ($row['nation'] ?? '')));
				$cat = strtolower((string) ($row['international_category'] ?? 'none'));
				if ($nation === '' || $nation === $homeCountry || $nation === $guestCountry) return false;
				if (!isset($rules[$cat]) || $rules[$cat] <= 0) return false;
				if ($key === 'supercup' && ((int) ($row['attr_stressresistenz'] ?? 0) < 75 || max((int) ($row['attr_erfahrung_spiele'] ?? 0), (int) ($row['matches_total'] ?? 0)) < 70)) return false;
				return true;
			}));
		}
		return self::_filterCandidateRowsByLimits($db, $rows, $matchinfo);
	}

	private static function _filterCandidateRowsByLimits(DbConnection $db, array $rows, array $matchinfo) {
		if (!count($rows)) return $rows;
		$ids = array_map(function($r){ return (int) $r['id']; }, $rows);
		$in = implode(',', $ids);
		$kickoff = (int) ($matchinfo['match_kickoff_ts'] ?? 0);
		$mid = (int) ($matchinfo['match_id'] ?? 0);
		$seasonId = (int) ($matchinfo['season_id'] ?? 0);
		$busy = array();
		if ($kickoff > 0) {
			$maxRest = 2;
			foreach ($rows as $row) $maxRest = max($maxRest, min(14, (int) ($row['min_rest_days'] ?? 2)));
			$sql = 'SELECT referee_id,datum FROM spiel WHERE referee_id IN (' . $in . ') AND referee_id>0 AND id<>' . $mid
				. ' AND datum BETWEEN ' . ($kickoff - $maxRest * 86400) . ' AND ' . ($kickoff + $maxRest * 86400);
			$r = @$db->connection->query($sql);
			if ($r) { while ($x = $r->fetch_assoc()) $busy[(int) $x['referee_id']][] = (int) $x['datum']; $r->free(); }
		}
		$seasonCounts = array();
		if ($seasonId > 0) {
			$r = @$db->connection->query('SELECT referee_id,COUNT(*) c FROM spiel WHERE referee_id IN (' . $in . ') AND saison_id=' . $seasonId . ' AND id<>' . $mid . ' GROUP BY referee_id');
			if ($r) { while ($x = $r->fetch_assoc()) $seasonCounts[(int) $x['referee_id']] = (int) $x['c']; $r->free(); }
		}
		$key = (string) ($matchinfo['competition_key'] ?? '');
		$home = (int) ($matchinfo['home_id'] ?? 0); $guest = (int) ($matchinfo['guest_id'] ?? 0);
		$out = array();
		foreach ($rows as $row) {
			$rid = (int) $row['id']; $rest = max(0, min(14, (int) ($row['min_rest_days'] ?? 2)));
			$blocked = false;
			foreach (($busy[$rid] ?? array()) as $date) if (abs($date - $kickoff) <= $rest * 86400) { $blocked = true; break; }
			if ($blocked) continue;
			$maxMatches = (int) ($row['max_season_matches'] ?? 40);
			if ($maxMatches > 0 && (int) ($seasonCounts[$rid] ?? 0) >= $maxMatches) continue;
			if ($key === 'supercup' && $kickoff > 0 && self::_hadRecentTeamAssignment($db, $rid, $home, $guest, $kickoff, 14, $mid)) continue;
			$out[] = $row;
		}
		return $out;
	}

	private static function _hadRecentTeamAssignment(DbConnection $db, $rid, $home, $guest, $kickoff, $days, $excludeMatchId) {
		if ($home < 1 && $guest < 1) return false;
		$from = (int) $kickoff - max(1, (int) $days) * 86400;
		$sql = 'SELECT id FROM spiel WHERE referee_id=' . (int) $rid . ' AND id<>' . (int) $excludeMatchId . ' AND datum BETWEEN ' . $from . ' AND ' . ((int) $kickoff - 1)
			. ' AND (home_verein IN (' . (int) $home . ',' . (int) $guest . ') OR gast_verein IN (' . (int) $home . ',' . (int) $guest . ')) LIMIT 1';
		$r = @$db->connection->query($sql); $found = $r && $r->num_rows > 0; if ($r) $r->free(); return $found;
	}

	private static function _internationalCategoryWeights($key, $stage) {
		$sets = array(
			'cl'=>array('league'=>array('elite'=>.40,'first'=>.50,'international'=>.10),'playoff'=>array('elite'=>.60,'first'=>.40),'r16'=>array('elite'=>.70,'first'=>.30),'qf'=>array('elite'=>.80,'first'=>.20),'sf'=>array('elite'=>.90,'first'=>.10),'final'=>array('elite'=>1)),
			'el'=>array('league'=>array('elite'=>.20,'first'=>.55,'international'=>.25),'playoff'=>array('elite'=>.35,'first'=>.50,'international'=>.15),'r16'=>array('elite'=>.45,'first'=>.50,'international'=>.05),'qf'=>array('elite'=>.60,'first'=>.40),'sf'=>array('elite'=>.70,'first'=>.30),'final'=>array('elite'=>.80,'first'=>.20)),
			'ecl'=>array('league'=>array('elite'=>.10,'first'=>.45,'international'=>.45),'playoff'=>array('elite'=>.15,'first'=>.50,'international'=>.35),'r16'=>array('elite'=>.20,'first'=>.55,'international'=>.25),'qf'=>array('elite'=>.30,'first'=>.60,'international'=>.10),'sf'=>array('elite'=>.45,'first'=>.55),'final'=>array('elite'=>.60,'first'=>.40)),
			'wm'=>array('league'=>array('elite'=>.45,'first'=>.45,'international'=>.10),'playoff'=>array('elite'=>.60,'first'=>.40),'r16'=>array('elite'=>.65,'first'=>.35),'qf'=>array('elite'=>.75,'first'=>.25),'sf'=>array('elite'=>.90,'first'=>.10),'final'=>array('elite'=>1)),
			'em'=>array('league'=>array('elite'=>.45,'first'=>.45,'international'=>.10),'playoff'=>array('elite'=>.60,'first'=>.40),'r16'=>array('elite'=>.65,'first'=>.35),'qf'=>array('elite'=>.75,'first'=>.25),'sf'=>array('elite'=>.90,'first'=>.10),'final'=>array('elite'=>1)),
			'supercup'=>array('league'=>array('elite'=>1),'final'=>array('elite'=>1)),
		);
		return isset($sets[$key][$stage]) ? $sets[$key][$stage] : (isset($sets[$key]['league']) ? $sets[$key]['league'] : array());
	}

	private static function _assignmentMetrics(DbConnection $db, array $candidates, array $matchinfo) {
		$metrics = array(); $ids = array();
		foreach ($candidates as $row) { $rid=(int)$row['id']; $ids[]=$rid; $metrics[$rid]=array('season'=>0,'teams'=>0,'pair'=>0,'recent_team'=>0,'last_team'=>0); }
		if (!count($ids)) return $metrics;
		$season = (int) ($matchinfo['season_id'] ?? 0); $home=(int)($matchinfo['home_id']??0); $guest=(int)($matchinfo['guest_id']??0); $mid=(int)($matchinfo['match_id']??0); $matchday=(int)($matchinfo['matchday']??0);
		$seasonExpr = $season > 0 ? 'M.saison_id=' . $season : '1=0';
		$teamExpr = '(M.home_verein IN (' . $home . ',' . $guest . ') OR M.gast_verein IN (' . $home . ',' . $guest . '))';
		$pairExpr = '((M.home_verein=' . $home . ' AND M.gast_verein=' . $guest . ') OR (M.home_verein=' . $guest . ' AND M.gast_verein=' . $home . '))';
		$recentExpr = $matchday > 0 ? $seasonExpr . ' AND M.spieltag>=' . max(1, $matchday - 2) . ' AND M.spieltag<' . $matchday . ' AND ' . $teamExpr : '1=0';
		$sql = 'SELECT M.referee_id,SUM(CASE WHEN ' . $seasonExpr . ' THEN 1 ELSE 0 END) season_count,SUM(CASE WHEN ' . $seasonExpr . ' AND ' . $teamExpr . ' THEN 1 ELSE 0 END) team_count,SUM(CASE WHEN ' . $seasonExpr . ' AND ' . $pairExpr . ' THEN 1 ELSE 0 END) pair_count,MAX(CASE WHEN ' . $recentExpr . ' THEN 1 ELSE 0 END) recent_team,MAX(CASE WHEN ' . $teamExpr . ' THEN M.datum ELSE 0 END) last_team FROM spiel M WHERE M.referee_id IN (' . implode(',',$ids) . ') AND M.id<>' . $mid . ' GROUP BY M.referee_id';
		$r=@$db->connection->query($sql);
		if($r){while($x=$r->fetch_assoc()){ $rid=(int)$x['referee_id']; if(isset($metrics[$rid])) $metrics[$rid]=array('season'=>(int)$x['season_count'],'teams'=>(int)$x['team_count'],'pair'=>(int)$x['pair_count'],'recent_team'=>(int)$x['recent_team'],'last_team'=>(int)$x['last_team']); } $r->free();}
		return $metrics;
	}

	private static function _weightedAppointmentPick(array $candidates, array $metrics, array $matchinfo) {
		$importance = (int) ($matchinfo['importance_score'] ?? 35); $key=(string)($matchinfo['competition_key']??''); $stage=self::_roundStage((string)($matchinfo['cup_roundname']??''));
		$catWeights = self::_internationalCategoryWeights($key,$stage);
		if ($key !== '' && count($catWeights)) {
			$groups = array(); $availableWeight = 0.0;
			foreach ($candidates as $candidate) {
				$category = strtolower((string) ($candidate['international_category'] ?? 'none'));
				if (!isset($catWeights[$category]) || $catWeights[$category] <= 0) continue;
				if (!isset($groups[$category])) $groups[$category] = array();
				$groups[$category][] = $candidate;
			}
			foreach ($groups as $category => $rows) $availableWeight += (float) $catWeights[$category];
			if ($availableWeight > 0) {
				$categoryDraw = lcg_value() * $availableWeight; $categoryRun = 0.0; $selectedCategory = '';
				foreach ($groups as $category => $rows) {
					$categoryRun += (float) $catWeights[$category];
					if ($categoryDraw <= $categoryRun) { $selectedCategory = $category; break; }
				}
				if ($selectedCategory === '') $selectedCategory = array_key_last($groups);
				$candidates = $groups[$selectedCategory];
			}
		}
		$kickoff=(int)($matchinfo['match_kickoff_ts']??0); $scored=array();
		$freshCandidates = array_values(array_filter($candidates, function($row) use ($metrics, $kickoff) {
			$rid = (int) $row['id'];
			$m = $metrics[$rid] ?? array('pair'=>0,'recent_team'=>0,'last_team'=>0);
			if ((int) ($m['pair'] ?? 0) > 0 || (int) ($m['recent_team'] ?? 0) > 0) return false;
			return $kickoff < 1 || (int) ($m['last_team'] ?? 0) < 1 || $kickoff - (int) $m['last_team'] >= 14 * 86400;
		}));
		if (count($freshCandidates)) $candidates = $freshCandidates;
		foreach($candidates as $row){
			$rid=(int)$row['id']; $m=$metrics[$rid]??array('season'=>0,'teams'=>0,'pair'=>0,'recent_team'=>0,'last_team'=>0);
			$quality=((int)$row['attr_entscheidungsqualitaet']+(int)$row['attr_autoritaet']+(int)$row['attr_laufstaerke'])/3;
			if($key!=='') $quality=($quality*3+(int)$row['attr_var_kompetenz'])/4;
			$experience=max(min(100,(int)$row['attr_erfahrung_spiele']),min(100,(int)$row['matches_total']/2));
			$rating=(int)$row['rating_season_matches']>0
				? min(100,max(0,((int)$row['rating_season_points']/max(1,(int)$row['rating_season_matches']))))
				: min(100,max(0,(float)($row['base_rating']??6.0)*10));
			$stress=(int)$row['attr_stressresistenz']; $capacity=($quality+$experience+$stress)/3; $fit=max(0,100-abs($importance-$capacity));
			$maxMatches=max(1,(int)$row['max_season_matches']); $load=max(0,100-((int)$m['season']/$maxMatches)*100);
			$variety=max(0,100-(int)$m['teams']*14-(int)$m['pair']*35);
			if($kickoff>0 && (int)$m['last_team']>0 && $kickoff-(int)$m['last_team']<14*86400) $variety*=.25;
			$score=$quality*.30+$experience*.20+$rating*.15+$stress*.10+$fit*.10+$load*.10+$variety*.05;
			if($importance>=65) $score*=self::_suitabilityFactor($row['top_match_suitability']??'medium');
			if(!empty($matchinfo['is_derby'])) $score*=self::_suitabilityFactor($row['derby_suitability']??'medium');
			$scored[]=array('id'=>$rid,'score'=>max(1,$score));
		}
		usort($scored,function($a,$b){return $a['score']==$b['score']?0:($a['score']>$b['score']?-1:1);});
		$short=array_slice($scored,0,min(8,count($scored))); $total=0.0; foreach($short as $item)$total+=pow($item['score'],1.35);
		if($total<=0)return (int)$short[0]['id']; $draw=lcg_value()*$total; $run=0.0;
		foreach($short as $item){$run+=pow($item['score'],1.35);if($draw<=$run)return (int)$item['id'];}
		return (int)$short[count($short)-1]['id'];
	}

	private static function _suitabilityFactor($value) {
		$value = strtolower(trim((string) $value));
		if ($value === 'very_high') return 1.14;
		if ($value === 'high') return 1.08;
		if ($value === 'low') return .88;
		return 1.0;
	}

	private static function getTeamLeagueId(DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) return 0;
		$r = $db->querySelect('liga_id', 'verein', 'id = %d', $teamId, 1);
		$row = $r->fetch_array();
		$r->free();
		return (int) ($row['liga_id'] ?? 0);
	}

	private static function getTeamCountry(DbConnection $db, $teamId) {
		return self::getLeagueCountry($db, self::getTeamLeagueId($db, $teamId));
	}

	private static function getLeagueRow(DbConnection $db, $leagueId) {
		$leagueId=(int)$leagueId; if($leagueId<1)return null;
		$r=$db->querySelect('id,name,land,league_level,promote_target_league_id,relegate_target_league_id','liga','id = %d',$leagueId,1);
		$row=$r?$r->fetch_array():null; if($r)$r->free(); return $row?:null;
	}

	private static function getLeagueCountry(DbConnection $db, $leagueId) {
		$leagueId = (int) $leagueId;
		if ($leagueId < 1) return '';
		$r = $db->querySelect('land', 'liga', 'id = %d', $leagueId, 1);
		$row = $r->fetch_array();
		$r->free();
		return trim((string) ($row['land'] ?? ''));
	}

	public static function onMatchCompleted(DbConnection $db, SimulationMatch $match) {
		if (!self::isEnabled()) {
			return;
		}
		self::ensureSchema($db);
		$result = $db->querySelect('referee_id', 'spiel', 'id = %d', $match->id);
		$sp = $result->fetch_array();
		$result->free();
		$rid = isset($sp['referee_id']) ? (int) $sp['referee_id'] : 0;
		if ($rid < 1) {
			return;
		}
		$ref = self::getRowById($db, $rid);
		if (!$ref) {
			return;
		}

		$chk = @$db->connection->query('SELECT id FROM referee_match_rating WHERE spiel_id = ' . (int) $match->id . ' LIMIT 1');
		if ($chk && $chk->num_rows > 0) {
			if ($chk) {
				$chk->free();
			}
			return;
		}
		if ($chk) {
			$chk->free();
		}

		$stats = self::_aggregateCardStats($db, $match->id, $match->homeTeam->id, $match->guestTeam->id);
		$rating = self::_computePostMatchRating($db, $ref, $stats, $match);

		$db->queryInsert(array(
			'spiel_id' => $match->id,
			'referee_id' => $rid,
			'rating' => $rating,
			'yellows_total' => $stats['yellows'],
			'reds_total' => $stats['reds'],
			'penalty_incidents' => $stats['penalties'],
			'created_at' => getNowAsTimestamp(),
		), 'referee_match_rating');

		$upd = array(
			'matches_total' => (int) $ref['matches_total'] + 1,
			'rating_season_points' => (int) $ref['rating_season_points'] + (int) round($rating * 10),
			'rating_season_matches' => (int) $ref['rating_season_matches'] + 1,
		);
		$imp = self::matchImportance(array(
			'type' => $match->type,
			'cup_name' => $match->cupName,
			'cup_roundname' => $match->cupRoundName,
		));
		$competitionKey = self::_competitionKey($match->cupName, $match->type);
		$stage = self::_roundStage($match->cupRoundName);
		if ($imp >= 65) {
			$upd['matches_derby'] = (int) $ref['matches_derby'] + 1;
		}
		if ($stage === 'final' || $competitionKey === 'supercup') {
			$upd['matches_finals'] = (int) $ref['matches_finals'] + 1;
		}
		if (in_array($competitionKey, array('cl','el','ecl','supercup','wm','em'), true)) {
			$upd['matches_international'] = (int) $ref['matches_international'] + 1;
			$upd['international_experience'] = (int) ($ref['international_experience'] ?? 0) + 1;
		}
		$db->queryUpdate($upd, 'referee', 'id = %d', $rid);
	}

	/**
	 * @return array{yellows:int,reds:int,penalties:int,home_yellows:int,guest_yellows:int}
	 */
	private static function _aggregateCardStats(DbConnection $db, $matchId, $homeId, $guestId) {
		$yellows = 0;
		$reds = 0;
		$hy = 0;
		$gy = 0;
		$r = @$db->connection->query(
			'SELECT team_id, karte_gelb, karte_rot FROM spiel_berechnung WHERE spiel_id = ' . (int) $matchId
		);
		if ($r) {
			while ($row = $r->fetch_array()) {
				$yg = (int) $row['karte_gelb'];
				$yellows += $yg;
				$rd = (int) $row['karte_rot'];
				if ($rd > 0) {
					$reds += $rd;
				}
				$tid = (int) $row['team_id'];
				if ($tid === (int) $homeId) {
					$hy += $yg;
				} elseif ($tid === (int) $guestId) {
					$gy += $yg;
				}
			}
			$r->free();
		}
		$pen = 0;
		$r2 = @$db->connection->query(
			"SELECT COUNT(*) AS c FROM matchreport WHERE match_id = " . (int) $matchId . " AND message_type LIKE '%Elfmeter%'"
		);
		if ($r2 && ($x = $r2->fetch_array())) {
			$pen = (int) $x['c'];
			$r2->free();
		} elseif ($r2) {
			$r2->free();
		}
		return array(
			'yellows' => $yellows,
			'reds' => $reds,
			'penalties' => $pen,
			'home_yellows' => $hy,
			'guest_yellows' => $gy,
		);
	}

	/**
	 * @param array<string,mixed> $ref
	 * @param array<string,int> $stats
	 */
	private static function _computePostMatchRating(DbConnection $db, $ref, array $stats, SimulationMatch $match) {
		$strenge = max(0, min(100, (int) $ref['attr_strenge']));
		$expectedY = 1.5 + ($strenge / 100) * 4.0;
		if (!empty($ref['tend_quick_yellow'])) {
			$expectedY += 0.8;
		}
		if (!empty($ref['tend_few_fouls']) || !empty($ref['tend_advantage'])) {
			$expectedY -= 0.6;
		}
		if (!empty($ref['tend_physical']) || !empty($ref['tend_rustic'])) {
			$expectedY -= 0.4;
		}
		$imp = self::matchImportance(array(
			'type' => $match->type,
			'cup_name' => $match->cupName,
			'cup_roundname' => $match->cupRoundName,
		));
		if ($imp >= 65 && !empty($ref['tend_nervous_big_games'])) {
			$expectedY += 0.5;
		}
		$stress = max(0, min(100, (int) $ref['attr_stressresistenz']));
		$dec = max(0, min(100, (int) $ref['attr_entscheidungsqualitaet']));
		$fair = max(0, min(100, (int) $ref['attr_fairness']));

		$actualY = (int) $stats['yellows'];
		$diff = abs($actualY - $expectedY);
		$base = 7.2 - min(2.8, $diff * 0.35) - min(1.2, (int) $stats['reds'] * 0.35);
		$base += ($dec - 50) / 80;
		$base += ($fair - 50) / 100;
		if ($imp >= 65) {
			$base += ($stress - 50) / 120;
		}
		if (!empty($ref['tend_home_friendly'])) {
			$hb = abs((int) $stats['home_yellows'] - (int) $stats['guest_yellows']);
			if ($hb >= 3) {
				$base -= 0.35;
			}
		}
		$base += (lcg_value() - 0.5) * 0.4;
		if (class_exists('RefereeDecisionLogService')) {
			$wrongN = RefereeDecisionLogService::countWrongForMatch($db, $match->id);
			$base -= min(1.6, $wrongN * 0.28);
		}
		if ($base < 1) {
			$base = 1;
		}
		if ($base > 10) {
			$base = 10;
		}
		return round($base, 2);
	}
}
