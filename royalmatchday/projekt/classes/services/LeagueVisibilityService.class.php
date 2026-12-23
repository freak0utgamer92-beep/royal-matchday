<?php

class LeagueVisibilityService {

	const MODE_ACTIVE = 'active';
	const MODE_BACKGROUND = 'background';
	const MODE_DISABLED = 'disabled';

    /** National cups remain visible if at least one eligible league in their country is active. */
    public static function hiddenNationalCups(DbConnection $db): array {
        if (!RmdSpotlightService::query($db,"SHOW TABLES LIKE 'competition_config'")) return [];
        $leagues = RmdSpotlightService::query($db,"SELECT land,country_code,visibility_mode FROM liga
            WHERE COALESCE(is_reserve,0)=0 AND COALESCE(national_cup_eligible,1)=1");
        $byCountry = [];
        foreach ($leagues as $league) {
            $country=RmdCompetitionTimes::country($league['country_code'] ?: $league['land']);
            if ($country==='') continue;
            $byCountry[$country] = ($byCountry[$country]??false) || self::normalizeMode($league['visibility_mode'])===self::MODE_ACTIVE;
        }
        $hidden=[];$visible=[];
        foreach (RmdSpotlightService::query($db,"SELECT C.country_key,C.country_code,C.country_name,C.display_name,S.cup_name
            FROM competition_config C LEFT JOIN competition_season S ON S.config_id=C.id
            WHERE C.competition_type='national_cup'") as $cup) {
            $country=RmdCompetitionTimes::country($cup['country_code'] ?: ($cup['country_key'] ?: $cup['country_name']));
            if (!array_key_exists($country,$byCountry)) continue;
            foreach ([$cup['display_name'],$cup['cup_name']] as $name) {
                if (!$name) continue;
                if ($byCountry[$country]) $visible[$name]=true;
                else $hidden[$name]=true;
            }
        }
        return array_keys(array_diff_key($hidden,$visible));
    }

    public static function nationalCupVisibilitySql(DbConnection $db,string $expression): string {
        $hidden=self::hiddenNationalCups($db);
        if (!$hidden) return '1=1';
        $names=array_map(static fn($name)=>"'".$db->connection->real_escape_string($name)."'",$hidden);
        return "COALESCE($expression,'') NOT IN (".implode(',',$names).")";
    }

	const DEPTH_FULL = 'full';
	const DEPTH_TABLE_STATS_DEVELOPMENT = 'table_stats_development';
	const DEPTH_TABLE_STATS = 'table_stats';
	const DEPTH_TABLE_ONLY = 'table_only';

	public static function ensureSchema(DbConnection $db) {
		if (class_exists('LeagueDataService', false)) {
			LeagueDataService::ensureLeagueStructureColumns($db, 'liga');
		}
	}

	public static function normalizeMode($mode) {
		$mode = strtolower(trim((string) $mode));
		if ($mode === self::MODE_BACKGROUND || $mode === self::MODE_DISABLED) {
			return $mode;
		}
		return self::MODE_ACTIVE;
	}

	public static function normalizeSimulationDepth($depth) {
		$depth = strtolower(trim((string) $depth));
		$valid = array(self::DEPTH_FULL, self::DEPTH_TABLE_STATS_DEVELOPMENT, self::DEPTH_TABLE_STATS, self::DEPTH_TABLE_ONLY);
		return in_array($depth, $valid, true) ? $depth : self::DEPTH_FULL;
	}

    /** Reduced simulation is available only for explicitly configured background leagues. */
    public static function reducedMatchSql(string $alias): string
    {
        if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/D',$alias)) throw new InvalidArgumentException('Ungültiger Liga-Alias.');
        return "(COALESCE($alias.visibility_mode,'active')='background' AND $alias.simulation_depth IN ('table_stats_development','table_stats','table_only'))";
    }

    public static function clubUnderProtection(DbConnection $db,int $club): bool
    {
        return (ClubProtectionService::status($db,$club)['reason']??'')!=='';
    }

    public static function reducedLeague(DbConnection $db,int $league): bool
    {
        $filter=self::reducedMatchSql('L');
        return (bool)RmdSpotlightService::query($db,"SELECT L.id FROM liga L WHERE L.id=? AND $filter",[$league]);
    }

	public static function getLeagueMode(DbConnection $db, $leagueId) {
		self::ensureSchema($db);
		$leagueId = (int) $leagueId;
		if ($leagueId < 1) {
			return self::MODE_ACTIVE;
		}
		$result = $db->querySelect('visibility_mode', 'liga', 'id = %d', $leagueId, 1);
		$row = $result ? $result->fetch_array() : null;
		if ($result) {
			$result->free();
		}
		return self::normalizeMode($row['visibility_mode'] ?? self::MODE_ACTIVE);
	}

	public static function isBackgroundLeague(DbConnection $db, $leagueId) {
		return self::getLeagueMode($db, $leagueId) === self::MODE_BACKGROUND;
	}

	public static function isDisabledLeague(DbConnection $db, $leagueId) {
		return self::getLeagueMode($db, $leagueId) === self::MODE_DISABLED;
	}

	public static function isHiddenLeague(DbConnection $db, $leagueId) {
		$mode = self::getLeagueMode($db, $leagueId);
		return $mode === self::MODE_BACKGROUND || $mode === self::MODE_DISABLED;
	}

	public static function canLeagueEnterNationalCup(DbConnection $db, $leagueId) {
		return self::leagueFlag($db, $leagueId, 'national_cup_eligible', 1)
			&& !self::isDisabledLeague($db, $leagueId);
	}

	public static function canLeagueEnterInternationalCompetitions(DbConnection $db, $leagueId) {
		return self::leagueFlag($db, $leagueId, 'international_eligible', 1)
			&& !self::isDisabledLeague($db, $leagueId);
	}

	public static function allowsPublicTransfers(DbConnection $db, $leagueId) {
		return self::leagueFlag($db, $leagueId, 'public_transfer_access', 1)
			&& self::getLeagueMode($db, $leagueId) !== self::MODE_DISABLED;
	}

	private static function leagueFlag(DbConnection $db, $leagueId, $column, $default) {
		self::ensureSchema($db);
		$leagueId = (int) $leagueId;
		$column = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $column);
		if ($leagueId < 1 || $column === '') return (bool) $default;
		$columnResult = @$db->connection->query("SHOW COLUMNS FROM `liga` LIKE '" . $db->connection->real_escape_string($column) . "'");
		$columnExists = $columnResult && (int) $columnResult->num_rows > 0;
		if ($columnResult) $columnResult->free();
		if (!$columnExists) return (bool) $default;
		$result = $db->querySelect($column, 'liga', 'id = %d', $leagueId, 1);
		$row = $result ? $result->fetch_array() : null;
		if ($result) $result->free();
		return isset($row[$column]) ? (int) $row[$column] === 1 : (bool) $default;
	}

	public static function getClubMode(DbConnection $db, $clubId) {
		self::ensureSchema($db);
		$clubId = (int) $clubId;
		if ($clubId < 1) {
			return self::MODE_ACTIVE;
		}
		$result = $db->querySelect('L.visibility_mode', 'verein AS V INNER JOIN liga AS L ON L.id = V.liga_id', 'V.id = %d', $clubId, 1);
		$row = $result ? $result->fetch_array() : null;
		if ($result) {
			$result->free();
		}
		return self::normalizeMode($row['visibility_mode'] ?? self::MODE_ACTIVE);
	}

	public static function isBackgroundClub(DbConnection $db, $clubId) {
		return self::getClubMode($db, $clubId) === self::MODE_BACKGROUND;
	}

	public static function isHiddenClub(DbConnection $db, $clubId) {
		$mode = self::getClubMode($db, $clubId);
		return $mode === self::MODE_BACKGROUND || $mode === self::MODE_DISABLED;
	}

	public static function getPlayerMode(DbConnection $db, $playerId) {
		self::ensureSchema($db);
		$playerId = (int) $playerId;
		if ($playerId < 1) {
			return self::MODE_ACTIVE;
		}
		$result = $db->querySelect(
			'L.visibility_mode',
			'spieler AS P INNER JOIN verein AS V ON V.id = P.verein_id INNER JOIN liga AS L ON L.id = V.liga_id',
			'P.id = %d',
			$playerId,
			1
		);
		$row = $result ? $result->fetch_array() : null;
		if ($result) {
			$result->free();
		}
		return self::normalizeMode($row['visibility_mode'] ?? self::MODE_ACTIVE);
	}

	public static function isBackgroundPlayer(DbConnection $db, $playerId) {
		return self::getPlayerMode($db, $playerId) === self::MODE_BACKGROUND;
	}

	public static function isHiddenPlayer(DbConnection $db, $playerId) {
		$mode = self::getPlayerMode($db, $playerId);
		return $mode === self::MODE_BACKGROUND || $mode === self::MODE_DISABLED;
	}

	public static function isAdminUser($website = null) {
		if (!empty($_SESSION['admin_preview_until']) && (int) $_SESSION['admin_preview_until'] >= time()
				&& !empty($_SESSION['admin_preview_admin_id'])) {
			return true;
		}
		if ($website && method_exists($website, 'getUser')) {
			$user = $website->getUser();
			if ($user instanceof User && $user->isAdmin()) {
				return true;
			}
			if ($user && isset($user->role) && (string) $user->role === 'admin') {
				return true;
			}
			if ($user && isset($user->is_admin) && (int) $user->is_admin === 1) {
				return true;
			}
		}
		return false;
	}

	public static function canUserSeeLeague(DbConnection $db, $leagueId, $website = null) {
		if (self::isAdminUser($website)) {
			return true;
		}
		return !self::isHiddenLeague($db, $leagueId);
	}

	public static function canUserSeeClub(DbConnection $db, $clubId, $website = null) {
		if (self::isAdminUser($website)) {
			return true;
		}
		return !self::isHiddenClub($db, $clubId);
	}

	public static function canUserSeePlayer(DbConnection $db, $playerId, $website = null) {
		if (self::isAdminUser($website)) {
			return true;
		}
        $filter=self::publicPlayerLeagueWhere();
        return (bool)RmdSpotlightService::query($db,"SELECT P.id FROM spieler P LEFT JOIN verein V ON V.id=P.verein_id
            LEFT JOIN liga L ON L.id=V.liga_id WHERE P.id=? AND $filter",[(int)$playerId]);
	}

    public static function publicPlayerLeagueWhere(): string
    {
        return "(COALESCE(L.visibility_mode,'active')='active'
            OR (L.visibility_mode='background' AND COALESCE(L.public_transfer_access,1)=1))";
    }

    public const INTERNATIONAL_SEARCH_ROUTES = [
        'cl'=>['champions-league','intcomp_cl_name','Champions League','CL'],
        'el'=>['europa-league','intcomp_el_name','Europa League','EL'],
        'ecl'=>['conference-league','intcomp_ecl_name','Conference League','ECL'],
        'sc'=>['super-cup','intcomp_supercup_name','Super Cup','Supercup'],
        'youth'=>['youth-international','youth_international_name','UEFA Youth League','Youth League'],
    ];

    public static function searchLeagueWhere($website, string $alias = 'L', bool $includeBackground = true): string
    {
        return $includeBackground && self::isAdminUser($website) ? '1=1' : self::publicLeagueWhere($alias);
    }

    public static function searchStatus(?string $mode, string $type): string
    {
        if ($mode==='background') return match($type) {
            'team','club'=>'Hintergrundverein', 'competition'=>'Hintergrundliga', default=>'Hintergrundspielwelt',
        };
        return $mode==='disabled' ? 'Deaktiviert' : 'Aktive Spielwelt';
    }

    /** Public fixture rules, independent of the queue that simulates a match. */
    public static function publicFixtureWhere(DbConnection $db): string
    {
        $names=[];
        foreach (['cl'=>'Champions League','el'=>'Europa League','ecl'=>'Conference League','supercup'=>'Super Cup'] as $key=>$name) {
            $names[]="'".$db->connection->real_escape_string(trim((string)getConfig('intcomp_'.$key.'_name',$name)))."'";
        }
        $international=implode(',',$names);
        return "((M.spieltyp='Ligaspiel' AND ".self::publicLeagueWhere('L').")
            OR (M.spieltyp<>'Ligaspiel' AND (H.nationalteam='1' OR G.nationalteam='1'
                OR (M.spieltyp='Pokalspiel' AND TRIM(M.pokalname) IN ($international))
                OR EXISTS (SELECT 1 FROM liga PUBLIC_L WHERE PUBLIC_L.id IN (H.liga_id,G.liga_id)
                    AND ".self::publicLeagueWhere('PUBLIC_L')."))))";
    }

    public static function canUserSeeFixture(DbConnection $db,int $match,$website): bool
    {
        if (self::isAdminUser($website)) return true;
        $filter=self::publicFixtureWhere($db);
        return (bool)RmdSpotlightService::query($db,"SELECT M.id FROM spiel M JOIN verein H ON H.id=M.home_verein
            JOIN verein G ON G.id=M.gast_verein LEFT JOIN liga L ON L.id=COALESCE(NULLIF(M.liga_id,0),H.liga_id)
            WHERE M.id=? AND $filter",[$match]);
    }

	public static function publicLeagueWhere($alias = 'L') {
		$alias = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $alias);
		if ($alias === '') {
			$alias = 'L';
		}
		return "(" . $alias . ".visibility_mode IS NULL OR " . $alias . ".visibility_mode = '' OR " . $alias . ".visibility_mode = '" . self::MODE_ACTIVE . "')";
	}
}
