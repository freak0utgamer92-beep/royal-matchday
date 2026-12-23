<?php

require_once __DIR__ . '/StockMarketHistory.class.php';

class StockMarketService {

	const TABLE = 'stockmarket_club';
	const TABLE_HISTORY = 'stockmarket_price_history';
	const TABLE_EVENTS = 'stockmarket_event_log';
	const TABLE_RUNTIME = 'stockmarket_runtime';

	private static function hasColumn(DbConnection $db, $table, $column) {
		$res = @$db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $db->connection->real_escape_string($column) . "'");
		if (!$res) {
			return false;
		}
		$ok = ((int) $res->num_rows > 0);
		$res->free();
		return $ok;
	}

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::TABLE . "` (
				`team_id` INT(10) NOT NULL,
				`is_listed` TINYINT(1) NOT NULL DEFAULT 0,
				`listed_percent` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
				`shares_total` INT(10) NOT NULL DEFAULT 10000,
				`shares_sold` INT(10) NOT NULL DEFAULT 0,
				`sale_season_id` INT(10) NOT NULL DEFAULT 0,
				`sold_percent_this_season` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
				`next_sale_allowed_season` INT(10) NOT NULL DEFAULT 0,
				`board_trust_pct` DECIMAL(5,2) NOT NULL DEFAULT 100.00,
				`board_pressure_streak` INT(10) NOT NULL DEFAULT 0,
				`ipo_price` INT(10) NOT NULL DEFAULT 0,
				`last_price` INT(10) NOT NULL DEFAULT 0,
				`cash_raised_total` BIGINT(20) NOT NULL DEFAULT 0,
				`listed_ts` INT(10) NOT NULL DEFAULT 0,
				`buyback_allowed_season` INT(10) NOT NULL DEFAULT 0,
				`updated_ts` INT(10) NOT NULL DEFAULT 0,
				PRIMARY KEY (`team_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8;"
		);
		if (!self::hasColumn($db, self::TABLE, 'sale_season_id')) {
			@$db->connection->query("ALTER TABLE `" . self::TABLE . "` ADD COLUMN `sale_season_id` INT(10) NOT NULL DEFAULT 0 AFTER `shares_sold`");
		}
		if (!self::hasColumn($db, self::TABLE, 'sold_percent_this_season')) {
			@$db->connection->query("ALTER TABLE `" . self::TABLE . "` ADD COLUMN `sold_percent_this_season` DECIMAL(6,2) NOT NULL DEFAULT 0.00 AFTER `sale_season_id`");
		}
		if (!self::hasColumn($db, self::TABLE, 'next_sale_allowed_season')) {
			@$db->connection->query("ALTER TABLE `" . self::TABLE . "` ADD COLUMN `next_sale_allowed_season` INT(10) NOT NULL DEFAULT 0 AFTER `sold_percent_this_season`");
		}
		if (!self::hasColumn($db, self::TABLE, 'board_trust_pct')) {
			@$db->connection->query("ALTER TABLE `" . self::TABLE . "` ADD COLUMN `board_trust_pct` DECIMAL(5,2) NOT NULL DEFAULT 100.00 AFTER `next_sale_allowed_season`");
		}
		if (!self::hasColumn($db, self::TABLE, 'board_pressure_streak')) {
			@$db->connection->query("ALTER TABLE `" . self::TABLE . "` ADD COLUMN `board_pressure_streak` INT(10) NOT NULL DEFAULT 0 AFTER `board_trust_pct`");
		}
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::TABLE_HISTORY . "` (
				`id` INT(10) NOT NULL AUTO_INCREMENT,
				`team_id` INT(10) NOT NULL,
				`price_old` INT(10) NOT NULL DEFAULT 0,
				`price_new` INT(10) NOT NULL DEFAULT 0,
				`change_pct` DECIMAL(8,3) NOT NULL DEFAULT 0.000,
				`reason_key` VARCHAR(80) NOT NULL DEFAULT '',
				`reason_meta` VARCHAR(255) NOT NULL DEFAULT '',
				`created_ts` INT(10) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `idx_sm_hist_team_ts` (`team_id`,`created_ts`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8;"
		);
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::TABLE_EVENTS . "` (
				`id` INT(10) NOT NULL AUTO_INCREMENT,
				`team_id` INT(10) NOT NULL,
				`event_key` VARCHAR(80) NOT NULL DEFAULT '',
				`impact_pct` DECIMAL(8,3) NOT NULL DEFAULT 0.000,
				`note` VARCHAR(255) NOT NULL DEFAULT '',
				`created_ts` INT(10) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `idx_sm_ev_team_ts` (`team_id`,`created_ts`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8;"
		);
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::TABLE_RUNTIME . "` (
				`league_id` INT(10) NOT NULL,
				`season_id` INT(10) NOT NULL,
				`last_processed_matchday` INT(10) NOT NULL DEFAULT 0,
				`season_adjusted` TINYINT(1) NOT NULL DEFAULT 0,
				`updated_ts` INT(10) NOT NULL DEFAULT 0,
				PRIMARY KEY (`league_id`,`season_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8;"
		);
		if (!self::hasColumn($db, self::TABLE_RUNTIME, 'season_adjusted')) {
			@$db->connection->query("ALTER TABLE `" . self::TABLE_RUNTIME . "` ADD COLUMN `season_adjusted` TINYINT(1) NOT NULL DEFAULT 0 AFTER `last_processed_matchday`");
		}
	}

	public static function isFeatureEnabled() {
		return (int) getConfig('stockmarket_enabled') === 1;
	}

	public static function getTeamStockData(DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return null;
		}
		$r = $db->querySelect('*', self::TABLE, 'team_id = %d', $teamId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		if (!$row) {
			return null;
		}
		$row = self::normalizeShareState($row);
		return $row;
	}

	private static function normalizeShareState(array $row) {
		$row['structure_valid']=(int)$row['shares_total']>0 && (int)$row['shares_sold']>=0 && (int)$row['shares_sold']<=(int)$row['shares_total'];
		$sharesTotalCfg = (int) getConfig('stockmarket_shares_total');
		if ($sharesTotalCfg < 10000) {
			$sharesTotalCfg = 10000;
		}
		$sharesTotal = (int) (isset($row['shares_total']) ? $row['shares_total'] : 0);
		if ($sharesTotal < 1) {
			$sharesTotal = $sharesTotalCfg;
		}
		$sharesSold = (int) (isset($row['shares_sold']) ? $row['shares_sold'] : 0);
		if ($sharesSold < 0) {
			$sharesSold = 0;
		}
		if ($sharesSold > $sharesTotal) {
			$sharesSold = $sharesTotal;
		}
		$listedPercentByShares = ($sharesTotal > 0) ? (($sharesSold * 100.0) / $sharesTotal) : 0.0;
		$row['shares_total'] = $sharesTotal;
		$row['shares_sold'] = $sharesSold;
		$row['listed_percent'] = number_format($listedPercentByShares, 2, '.', '');
		$row['is_listed'] = ($sharesSold > 0 && !empty($row['is_listed']) ? '1' : '0');

		return $row;
	}

	/**
	 * Secondary follow-on sales are logged as ipo_step; the initial listing is ipo.
	 */
	private static function countSecondarySaleEvents(DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return 0;
		}
		$r = $db->querySelect(
			'COUNT(*) AS cnt',
			self::TABLE_HISTORY,
			"team_id = %d AND reason_key = 'ipo_step'",
			$teamId,
			1
		);
		$row = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		return (int) ($row ? $row['cnt'] : 0);
	}

	/**
	 * Seasonal cap applies only to follow-on sales, not the initial listing (IPO).
	 *
	 * @param array<string,mixed> $existing
	 */
	private static function resolveSecondarySoldPercentThisSeason(DbConnection $db, array $existing, $seasonId, $sharesTotal, $alreadySold) {
		$seasonId = (int) $seasonId;
		$sharesTotal = (int) $sharesTotal;
		$alreadySold = (int) $alreadySold;
		$saleSeasonId = (int) (isset($existing['sale_season_id']) ? $existing['sale_season_id'] : 0);
		if ($seasonId < 1 || $saleSeasonId !== $seasonId || $sharesTotal < 1) {
			return 0.0;
		}
		if (self::countSecondarySaleEvents($db, (int) $existing['team_id']) < 1) {
			return 0.0;
		}
		$stored = (float) (isset($existing['sold_percent_this_season']) ? $existing['sold_percent_this_season'] : 0.0);
		if ($stored < 0.0) {
			$stored = 0.0;
		}
		$totalSoldPct = ($alreadySold * 100.0) / $sharesTotal;
		return min($stored, $totalSoldPct);
	}

	public static function getCurrentSeasonId(DbConnection $db) {
		$r = $db->querySelect('id', 'saison', "beendet = '0' ORDER BY id DESC", array(), 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		return (int) ($row ? $row['id'] : 0);
	}

	private static function getCurrentSeasonOrdinalForLeague(DbConnection $db, $leagueId) {
		$leagueId = (int) $leagueId;
		if ($leagueId < 1) {
			return 0;
		}
		$r = $db->querySelect('id', 'saison', "liga_id = %d AND beendet = '0' ORDER BY id DESC", $leagueId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) { $r->free(); }
		if (!$row || !isset($row['id'])) {
			return 0;
		}
		$currentSeasonId = (int) $row['id'];
		$c = $db->querySelect('COUNT(*) AS cnt', 'saison', 'liga_id = %d AND id <= %d', array($leagueId, $currentSeasonId), 1);
		$crow = $c ? $c->fetch_array() : null;
		if ($c) { $c->free(); }
		return (int) ($crow ? $crow['cnt'] : 0);
	}

	public static function getLeagueTier(DbConnection $db, $leagueId) {
		$leagueId = (int) $leagueId;
		if ($leagueId < 1) {
			return 1;
		}
		$r = $db->querySelect('name', 'liga', 'id = %d', $leagueId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		if (!$row) {
			return 1;
		}
		$name = trim((string) $row['name']);
		if (preg_match('/^([1-9])\s*\./', $name, $m)) {
			return (int) $m[1];
		}
		return 1;
	}

	public static function estimateClubValue(array $team) {
		if (isset($team['fundamental_value'])) {
			return max(3000000, (int) $team['fundamental_value']);
		}
		$strength = (int) (isset($team['team_strength']) ? $team['team_strength'] : 0);
		$points = (int) (isset($team['team_points']) ? $team['team_points'] : 0);
		$goalDiff = (int) (isset($team['team_goals']) ? $team['team_goals'] : 0) - (int) (isset($team['team_goalsagainst']) ? $team['team_goalsagainst'] : 0);

		// IMPORTANT: Do not use current budget as primary driver (prevents money inflation loop).
		$value = ($strength * 600000)
			+ (max(0, $points) * 40000)
			+ (max(-25, min(70, $goalDiff)) * 10000);

		return max(3000000, (int) $value);
	}

    public static function getFundamentalValueForTeam(DbConnection $db, $teamId) {
        $teamId = (int) $teamId;
        return self::fundamentals($db, [$teamId])[$teamId] ?? 3000000;
    }

    private static function fundamentals(DbConnection $db, array $teams): array {
        if (!$teams) return [];
        $ids = implode(',', array_map('intval', $teams));
        $result = $db->connection->query("SELECT V.id,V.finanz_budget,V.meisterschaften,V.st_punkte,
            V.last_steh,V.last_sitz,V.last_haupt_steh,V.last_haupt_sitz,V.last_vip,
            S.p_steh,S.p_sitz,S.p_haupt_steh,S.p_haupt_sitz,S.p_vip,S.level_pitch,S.level_videowall,
            S.level_seatsquality,S.level_vipquality, COALESCE(P.value,0) AS squad,
            COALESCE(B.cash_raised_total,0) AS capital
            FROM verein V LEFT JOIN stadion S ON S.id=V.stadion_id LEFT JOIN stockmarket_club B ON B.team_id=V.id
            LEFT JOIN (
                SELECT verein_id,SUM(COALESCE(marktwert,0)) AS value FROM spieler
                WHERE verein_id IN ($ids) AND status='1' AND (team_type='first' OR team_type IS NULL OR team_type='')
                GROUP BY verein_id
            ) P ON P.verein_id=V.id WHERE V.id IN ($ids)");
        $values = [];
        foreach ($result as $row) {
            $capacity = (int) $row['p_steh'] + (int) $row['p_sitz'] + (int) $row['p_haupt_steh'] + (int) $row['p_haupt_sitz'] + (int) $row['p_vip'];
            $levels = (int) $row['level_pitch'] + (int) $row['level_videowall'] + (int) $row['level_seatsquality'] + (int) $row['level_vipquality'];
            $fans = (int) $row['last_steh'] + (int) $row['last_sitz'] + (int) $row['last_haupt_steh'] + (int) $row['last_haupt_sitz'] + (int) $row['last_vip'];
            $budget = (int) $row['finanz_budget'];
            // Financing cash may become productive assets, but issuing shares alone cannot raise the valuation.
            if ($budget > 0) $budget = max(0, $budget - max(0, (int) $row['capital']));
            $values[(int)$row['id']] = max(3000000, (int)$row['squad'] + (int) round(max(-30000000,min(300000000,$budget)) * 0.25)
                + $capacity*250 + $levels*1000000 + $fans*150 + (int)$row['meisterschaften']*5000000 + (int)$row['st_punkte']*4000);
        }
        $result->free();
        return $values;
    }

	public static function getFundamentalPriceForTeam(DbConnection $db, $teamId) {
        $stock=self::getTeamStockData($db,(int)$teamId);
        $sharesTotal=$stock ? (int)$stock['shares_total'] : max(10000,(int)getConfig('stockmarket_shares_total'));
        return (int) max(1,floor(self::getFundamentalValueForTeam($db,$teamId)/$sharesTotal));
	}

	public static function calculateCurrentPrice(array $team, ?array $stockData = null) {
		$sharesTotal = (int) getConfig('stockmarket_shares_total');
		if ($sharesTotal < 10000) {
			$sharesTotal = 10000;
		}
		$value = self::estimateClubValue($team);
		$basePrice = (int) max(1, floor($value / $sharesTotal));
		if ($stockData && isset($stockData['ipo_price']) && (int) $stockData['ipo_price'] > 0) {
			// Keep price anchored to IPO price with mild variation by current estimated value.
			$ipo = (int) $stockData['ipo_price'];
			$adj = (int) round($basePrice * 0.6 + $ipo * 0.4);
			$volatility = (float) getConfig('stockmarket_volatility_pct');
			if ($volatility <= 0 || $volatility > 50) {
				$volatility = 4.0;
			}
			$randPct = (mt_rand((int) (-1000 * $volatility), (int) (1000 * $volatility)) / 1000.0);
			$adj = (int) round($adj * (1.0 + ($randPct / 100.0)));
			return max(1, $adj);
		}
		return max(1, $basePrice);
	}

	private static function getBankFeePct() {
		$fee = (float) getConfig('stockmarket_bank_fee_pct');
		if ($fee < 0) {
			$fee = 0.0;
		}
		if ($fee > 25.0) {
			$fee = 25.0;
		}
		return $fee;
	}

	private static function calculateIpoPriceByStrengthRank(DbConnection $db, array $team) {
		$sharesTotal = (int) getConfig('stockmarket_shares_total');
		if ($sharesTotal < 10000) {
			$sharesTotal = 10000;
		}
		$base = (int) max(1, floor(self::estimateClubValue($team) / $sharesTotal));
		$res = $db->querySelect(
			'id',
			'verein',
			"status = 1 AND (nationalteam IS NULL OR nationalteam != '1') ORDER BY strength DESC, id ASC"
		);
		$pos = 1;
		$rank = 1;
		$total = 0;
		$teamId = (int) (isset($team['team_id']) ? $team['team_id'] : 0);
		while ($row = $res->fetch_array()) {
			$total++;
			if ((int) $row['id'] === $teamId) {
				$rank = $pos;
			}
			$pos++;
		}
		$res->free();
		if ($total < 2) {
			return $base;
		}
		$percentileTop = 1.0 - ((max(1, $rank) - 1) / (float) ($total - 1));
		$multiplier = 0.75 + (0.85 * $percentileTop);
		return (int) max(1, round($base * $multiplier));
	}

	private static function computeDemandFactor(array $team) {
		$points = (int) (isset($team['team_points']) ? $team['team_points'] : 0);
		$gd = (int) (isset($team['team_goals']) ? $team['team_goals'] : 0) - (int) (isset($team['team_goalsagainst']) ? $team['team_goalsagainst'] : 0);
		$str = (int) (isset($team['team_strength']) ? $team['team_strength'] : 0);
		$hype = 0.45;
		$hype += max(0.0, min(0.30, $points / 120.0));
		$hype += max(-0.10, min(0.20, $gd / 200.0));
		$hype += max(0.0, min(0.15, ($str - 50) / 300.0));
		return max(0.20, min(1.00, $hype));
	}

	public static function getDemandSnapshot(array $team) {
		$demand = self::computeDemandFactor($team);
		$label = 'schwaches Interesse';
		if ($demand >= 0.80) {
			$label = 'Aktien sehr gefragt';
		} elseif ($demand >= 0.60) {
			$label = 'solide Nachfrage';
		}
		return array(
			'score' => $demand,
			'label' => $label
		);
	}

	public static function getMarketStatusByHistory(DbConnection $db, $teamId) {
		$history = self::getPriceHistory($db, (int) $teamId, 6);
		if (!count($history)) {
			return 'stabil';
		}
		$sum = 0.0;
		$count = 0;
		foreach ($history as $h) {
			$sum += (float) (isset($h['change_pct']) ? $h['change_pct'] : 0.0);
			$count++;
		}
		$avg = ($count > 0) ? ($sum / $count) : 0.0;
		if ($avg >= 2.0) {
			return 'hype';
		}
		if ($avg <= -2.0) {
			return 'krise';
		}
		return 'stabil';
	}

	private static function recordPriceHistory(DbConnection $db, $teamId, $oldPrice, $newPrice, $reasonKey, $reasonMeta, array $effects = []) {
		$teamId = (int) $teamId;
		$oldPrice = (int) $oldPrice;
		$newPrice = (int) $newPrice;
		$pct = 0.0;
		if ($oldPrice > 0) {
			$pct = (($newPrice - $oldPrice) / $oldPrice) * 100.0;
		}
		$row=array(
			'team_id' => (string) $teamId,
			'price_old' => (string) $oldPrice,
			'price_new' => (string) $newPrice,
			'change_pct' => number_format($pct, 3, '.', ''),
			'reason_key' => (string) $reasonKey,
			'reason_meta' => (string) $reasonMeta,
			'created_ts' => (string) getNowAsTimestamp()
		);
        if ($effects) $row['effect_data']=json_encode($effects,JSON_THROW_ON_ERROR);
        $db->queryInsert($row,self::TABLE_HISTORY);
	}

	private static function recordEvent(DbConnection $db, $teamId, $eventKey, $impactPct, $note) {
		$db->queryInsert(array(
			'team_id' => (string) (int) $teamId,
			'event_key' => (string) $eventKey,
			'impact_pct' => number_format((float) $impactPct, 3, '.', ''),
			'note' => (string) $note,
			'created_ts' => (string) getNowAsTimestamp()
		), self::TABLE_EVENTS);
	}

	public static function validateIpoEligibility(DbConnection $db, array $team) {
		if (!self::isFeatureEnabled()) {
			throw new Exception(getMessage('stockmarket_err_disabled'));
		}
		$leagueTierMax = (int) getConfig('stockmarket_max_league_tier');
		if ($leagueTierMax < 1) {
			$leagueTierMax = 2;
		}
		$leagueTier = self::getLeagueTier($db, (int) $team['team_league_id']);
		if ($leagueTier > $leagueTierMax) {
			throw new Exception(getMessage('stockmarket_err_league_tier', $leagueTierMax));
		}
		$valueMin = (int) getConfig('stockmarket_min_club_value');
		if ($valueMin < 1000000) {
			$valueMin = 40000000;
		}
		$teamId = (int) (isset($team['team_id']) ? $team['team_id'] : 0);
		$clubValue = ($teamId > 0) ? self::getFundamentalValueForTeam($db, $teamId) : self::estimateClubValue($team);
		if ($clubValue < $valueMin) {
			throw new Exception(getMessage('stockmarket_err_value_min', array(number_format($valueMin, 0, ',', ' '), getConfig('game_currency'))));
		}
	}

    public static function demandForTeam(DbConnection $db,int $teamId): array {
        return self::getDemandSnapshot(self::performance($db,$teamId));
    }

    private static function performance(DbConnection $db,int $teamId): array {
        $result=$db->querySelect('strength AS team_strength,sa_punkte AS team_points,sa_tore AS team_goals,sa_gegentore AS team_goalsagainst',
            'verein','id=%d',$teamId,1);
        $row=$result->fetch_assoc()??[];
        $result->free();
        return $row;
    }

    public static function capitalQuote(DbConnection $db,array $team,string $kind,float $percent): array {
        if (empty($team['team_id']) || !self::isFeatureEnabled() || !is_finite($percent) || $percent<=0 || $percent>49) {
            throw new BusinessRuleException('Die Kapitalmaßnahme ist nicht verfügbar oder der Anteil ist ungültig.');
        }
        $teamId=(int)$team['team_id'];
        $stock=self::getTeamStockData($db,$teamId);
        $season=self::getCurrentSeasonId($db);
        $league=(int)$team['team_league_id'];
        $leagueSeason=self::activeLeagueSeason($db,$league);
        if (!$season || !$leagueSeason) throw new BusinessRuleException('Für diesen Verein ist keine aktive Liga-Saison hinterlegt.');
        $total=$stock ? (int)$stock['shares_total'] : max(10000,(int)getConfig('stockmarket_shares_total'));
        $held=(int)($stock['shares_sold']??0);
        if (($stock && !$stock['structure_valid']) || $total<1 || $held<0 || $held>$total) throw new BusinessRuleException('Die Aktienstruktur ist fehlerhaft und muss im AdminCenter geprüft werden.');
        $requested=(int)round($total*$percent/100);
        $before=$held*100/$total;
        $budget=(int)$team['team_budget'];
        $previousPrice=(int)($stock['last_price']??0);
        $capitalHistory=$stock ? self::capitalSeasonHistory($db,$teamId,$leagueSeason,$league) : [];
        $buybackDelay=max(0,(int)getConfig('stockmarket_buyback_seasons_delay'));
        $feeRate=self::getBankFeePct();
        if ($requested < 1) throw new BusinessRuleException('Der gewählte Anteil entspricht keiner ganzen Aktie.');

        $demand=null;
        $remaining=null;
        $seasonSold=0.0;
        $legacySecondaryShares=0;
        if ($kind==='placement') {
            self::validateIpoEligibility($db,$team);
            $minSeasons=max(1,(int)getConfig('stockmarket_ipo_min_league_seasons'));
            $ordinal=self::getCurrentSeasonOrdinalForLeague($db,(int)$team['team_league_id']);
            if ($ordinal<$minSeasons) throw new BusinessRuleException(getMessage('stockmarket_err_ipo_too_early',$minSeasons-$ordinal));
            if (isset($capitalHistory['buyback_age']) ? $capitalHistory['buyback_age']===0 : (int)($stock['next_sale_allowed_season']??0)>$season) throw new BusinessRuleException('Nach dem Rückkauf ist in dieser Saison keine Platzierung möglich.');
            $max=(float)getConfig('stockmarket_max_sell_percent');
            if ($max<=0 || $max>49) $max=49;
            $initial=(float)getConfig('stockmarket_ipo_initial_max_percent');
            if ($initial<=0 || $initial>$max) $initial=min(20,$max);
            $secondary=(float)getConfig('stockmarket_secondary_sell_max_percent');
            if ($secondary<=0 || $secondary>20) $secondary=10;
            $seasonSold=$held ? self::resolveSecondarySoldPercentThisSeason($db,$stock,$season,$total,$held) : 0.0;
            if (isset($capitalHistory['placement_age'])) {
                $seasonSold=$capitalHistory['placement_age']===0 ? $capitalHistory['secondary_shares']*100/$total : 0.0;
                $legacySecondaryShares=$capitalHistory['placement_age']===0 ? $capitalHistory['legacy_secondary_shares'] : 0;
            } else {
                $legacySecondaryShares=(int)round($seasonSold*$total/100);
            }
            $remaining=min((int)floor($total*$max/100)-$held,
                $held ? (int)floor($total*$secondary/100)-(int)round($total*$seasonSold/100) : (int)floor($total*$initial/100));
            if ($requested>$remaining) throw new BusinessRuleException('Für diese Platzierung sind höchstens '.number_format(max(0,$remaining)*100/$total,2,',','.').' % verfügbar.');
            $demand=self::computeDemandFactor(self::performance($db,$teamId));
            $quantity=min($requested,(int)floor($requested*$demand));
            if ($quantity<1) throw new BusinessRuleException('Für das Angebot liegt keine ausreichende Nachfrage vor.');
            $base=$previousPrice>0 ? $previousPrice : (int)floor(self::getFundamentalValueForTeam($db,$teamId)/$total);
            $price=max(1,(int)round($base*(0.96+$demand*0.08)));
            $heldAfter=$held+$quantity;
            $remaining=max(0,$remaining-$quantity);
        } elseif ($kind==='buyback') {
            if ((int)getConfig('stockmarket_allow_buyback')!==1 || !$held || $previousPrice<1) {
                throw new BusinessRuleException('Für den Verein ist derzeit kein Aktienrückkauf möglich.');
            }
            if (isset($capitalHistory['placement_age']) ? $capitalHistory['placement_age']<$capitalHistory['buyback_delay'] : (int)($stock['buyback_allowed_season']??0)>$season) throw new BusinessRuleException('Der Rückkauf ist für diese Saison noch gesperrt.');
            if ($requested>$held) throw new BusinessRuleException('Der Rückkauf überschreitet die extern gehaltenen Aktien.');
            $quantity=$requested;
            $price=$previousPrice;
            $heldAfter=$held-$quantity;
        } else {
            throw new InvalidArgumentException('Ungültiger Vorgang.');
        }
        $gross=$quantity*$price;
        $fee=(int)round($gross*$feeRate/100);
        $cash=$kind==='placement' ? $gross-$fee : -$gross-$fee;
        if ($kind==='buyback' && $budget+$cash<0) throw new BusinessRuleException(getMessage('stockmarket_err_buyback_budget'));
        return [
            'kind'=>$kind,'percent'=>$percent,'team'=>$teamId,'season'=>$season,'finance_season'=>$leagueSeason,
            'total'=>$total,'held'=>$held,'held_after'=>$heldAfter,'requested'=>$requested,'quantity'=>$quantity,
            'current_price'=>$previousPrice,'price'=>$price,'demand'=>$demand,'fee_rate'=>$feeRate,'gross'=>$gross,'fee'=>$fee,'cash'=>$cash,
            'budget'=>$budget,'budget_after'=>$budget+$cash,'external_before'=>$before,'external_after'=>$heldAfter*100/$total,
            'pressure_before'=>self::pressureLabel(min(100,(int)round($before/49*100))),
            'pressure_after'=>self::pressureLabel(min(100,(int)round(($heldAfter*100/$total)/49*100))),
            'remaining'=>$remaining,'season_sold'=>$seasonSold,'buyback_delay'=>$buybackDelay,'legacy_secondary_shares'=>$legacySecondaryShares,
            'stock_version'=>hash('sha256',json_encode($stock,JSON_THROW_ON_ERROR)),
        ];
    }

    private static function capitalSeasonHistory(DbConnection $db,int $teamId,int $season,int $league): array {
        $statement=$db->connection->prepare("SELECT O.kind,O.season_id,O.payload
            FROM stockmarket_operation O WHERE O.team_id=? AND O.kind IN ('placement','buyback') ORDER BY O.id DESC");
        $statement->bind_param('i',$teamId);
        $statement->execute();
        $result=$statement->get_result();
        $history=['secondary_shares'=>0];
        $ages=[];
        while ($row=$result->fetch_assoc()) {
            $kind=$row['kind'];
            $operationSeason=(int)$row['season_id'];
            $age=$ages[$operationSeason]??=self::capitalSeasonAge($db,$operationSeason,$season,$league);
            $payload=json_decode($row['payload'],true,512,JSON_THROW_ON_ERROR);
            if (!isset($history[$kind.'_age'])) {
                $history[$kind.'_age']=$age;
                if ($kind==='placement') {
                    $history['buyback_delay']=(int)($payload['buyback_delay']??max(0,(int)getConfig('stockmarket_buyback_seasons_delay')));
                    $history['legacy_secondary_shares']=(int)($payload['legacy_secondary_shares']??0);
                    $history['secondary_shares']+=$history['legacy_secondary_shares'];
                }
            }
            if ($kind==='placement' && $age===0 && !empty($payload['held'])) {
                $history['secondary_shares']+=(int)$payload['quantity'];
            }
            if ($age>0 && isset($history['placement_age'],$history['buyback_age'])) break;
        }
        $result->free();
        $statement->close();
        return $history;
    }

    private static function capitalSeasonAge(DbConnection $db,int $previous,int $current,int $league): int {
        if ($previous===$current) return 0;
        if (SeasonCycleService::tableAvailable($db)) {
            $result=$db->querySelect('season_cycle_id','saison','id=%d',$previous,1);
            $cycle=(int)($result->fetch_assoc()['season_cycle_id']??0);
            $result->free();
            if ($cycle>0) {
                $result=$db->querySelect('COUNT(DISTINCT season_cycle_id) AS elapsed','saison',
                    'liga_id=%d AND id<=%d AND season_cycle_id>%d',[$league,$current,$cycle],1);
                $elapsed=(int)$result->fetch_assoc()['elapsed'];
                $result->free();
                return $elapsed;
            }
        }
        $result=$db->querySelect('COUNT(*) AS elapsed','saison','liga_id=%d AND id>%d AND id<=%d',[$league,$previous,$current],1);
        $elapsed=(int)$result->fetch_assoc()['elapsed'];
        $result->free();
        return $elapsed;
    }

    private static function activeLeagueSeason(DbConnection $db,int $league): int {
        $res=$db->querySelect('id','saison','liga_id=%d AND beendet=0 ORDER BY id DESC',$league,1);
        $id=(int)($res->fetch_assoc()['id']??0);
        $res->free();
        return $id;
    }

    public static function confirmCapital(WebSoccer $websoccer,DbConnection $db,array $expected,string $key): array {
        $teamId=(int)$expected['team'];
        $user=$websoccer->getUser();
        if ($teamId<1 || $teamId!==(int)$user->getClubId($websoccer,$db) || !preg_match('/^[a-f0-9]{64}$/D',$key)) {
            throw new BusinessRuleException('Die Vorschau passt nicht zum aktuell verwalteten Verein.');
        }
        self::inTransaction($db,static function()use($websoccer,$db,$expected,$key,$teamId){
            // Lock in club → stock order, shared by automated writers.
            $budget=self::lockClub($db,$teamId);
            $team=TeamsDataService::getTeamSummaryById($websoccer,$db,$teamId);
            $team['team_budget']=$budget;
            $quote=self::capitalQuote($db,$team,$expected['kind'],$expected['percent']);
            if ($quote !== $expected) throw new BusinessRuleException('Die Berechnungsgrundlage hat sich geändert. Bitte berechne eine neue Vorschau.');

            $stock=self::getTeamStockData($db,$teamId);
            $placement=$quote['kind']==='placement';
            $now=getNowAsTimestamp();
            $season=$quote['season'];
            $price=$quote['price'];
            $count=$quote['quantity'];
            $ipoPrice=(int)($stock['ipo_price']??0);
            $reason=$placement ? ($quote['held'] ? 'ipo_step' : ($ipoPrice ? 'relisting' : 'ipo')) : 'buyback';
            $operation=self::recordOperation($db,$teamId,$quote['finance_season'],$quote['kind'],$key,$quote);
            $fields=[
                'team_id'=>$teamId,'is_listed'=>(int)($quote['held_after']>0),'shares_total'=>$quote['total'],
                'shares_sold'=>$quote['held_after'],'listed_percent'=>number_format($quote['external_after'],2,'.',''),
                'last_price'=>$price,'updated_ts'=>$now,
            ];
            if ($placement) {
                $fields += [
                    'sale_season_id'=>$season,'listed_ts'=>(int)($stock['listed_ts']??0)?:$now,
                    'ipo_price'=>$ipoPrice?:$price,
                    'sold_percent_this_season'=>number_format($quote['held'] ? $quote['season_sold']+$count*100/$quote['total'] : 0,2,'.',''),
                    'cash_raised_total'=>(int)($stock['cash_raised_total']??0)+$quote['cash'],
                    'buyback_allowed_season'=>$season+$quote['buyback_delay'],
                ];
            } else {
                $fields += ['next_sale_allowed_season'=>$season+1];
            }
            if ($stock) $db->queryUpdate($fields,self::TABLE,'team_id = %d',$teamId);
            else $db->queryInsert($fields,self::TABLE);

            self::updateHoldings($db,$quote);
            self::bookCapital($websoccer,$db,$teamId,$operation,$quote['finance_season'],
                $placement ? $quote['gross'] : -$quote['gross'],$placement ? 'stockmarket_ipo_sale_subject' : 'stockmarket_buyback_subject','gross');
            if ($quote['fee']>0) self::bookCapital($websoccer,$db,$teamId,$operation,$quote['finance_season'],-$quote['fee'],
                $placement ? 'Börse – Emissionsgebühr' : 'Börse – Rückkaufgebühr','fee');
            $old=$quote['current_price'];
            self::recordPriceHistory($db,$teamId,$old,$price,$reason,
                $placement ? "$count von ".$quote['requested'].' Aktien platziert' : "$count Aktien zurückgekauft");
        });
        return $expected;
    }

    public static function holdings(DbConnection $db,int $team,int $total): array {
        $res=$db->connection->query("SELECT investor_key,shares,profile,acquired_ts FROM stockmarket_holding
            WHERE team_id=$team AND shares>0 ORDER BY shares DESC,investor_key");
        $out=[];
        foreach ($res as $row) {
            $profile=json_decode($row['profile'],true,512,JSON_THROW_ON_ERROR);
            $out[]=$row+$profile+['percent'=>(int)$row['shares']*100/max(1,$total)];
        }
        $res->free();
        return $out;
    }

    private static function updateHoldings(DbConnection $db,array $quote): void {
        $team=$quote['team'];
        $count=$quote['quantity'];
        $now=(int)getNowAsTimestamp();
        $holdings=self::holdings($db,$team,$quote['total']);
        if ($quote['kind']==='placement') {
            $country=$db->connection->query("SELECT L.land FROM verein V JOIN liga L ON L.id=V.liga_id WHERE V.id=$team")->fetch_assoc()['land']??'';
            $countryKey=self::mapCountryToInvestorKey($country);
            $pool=self::buildInternationalInvestorMix($countryKey,'club:'.$team);
            $selected=self::pickDeterministicRows($pool,1,'club:'.$team);
            if (!$selected || $count<2) return;
            $investor=$selected[0];
            $profile=[
                'name'=>$investor['name'],'company'=>$investor['company'],'type'=>$investor['type'],
                'country'=>self::countryLabelByKey($investor['country_key']??$countryKey),
                'flag'=>self::countryFlagEmojiByKey($investor['country_key']??$countryKey),
                'expectation'=>self::expectationByType($investor['type']),
                'initials'=>self::buildInitials($investor['company']),
                'logo'=>self::slugifyAscii($investor['company']).'.jpg',
            ];
            $key=hash('sha256',$investor['name'].'|'.$investor['company']);
            // Unallocated shares remain in the free float. Legacy holdings are left anonymous.
            $allocated=intdiv($count,2);
            $payload=json_encode($profile,JSON_THROW_ON_ERROR);
            $statement=$db->connection->prepare('INSERT INTO stockmarket_holding
                (team_id,investor_key,shares,profile,acquired_ts) VALUES (?,?,?,?,?)
                ON DUPLICATE KEY UPDATE shares=shares+VALUES(shares)');
            $statement->bind_param('isisi',$team,$key,$allocated,$payload,$now);
            if (!$statement->execute()) throw new RuntimeException('Die Beteiligung konnte nicht gespeichert werden.');
            $statement->close();
            return;
        }
        $free=max(0,$quote['held']-array_sum(array_column($holdings,'shares')));
        $remaining=max(0,$count-$free);
        foreach ($holdings as $holding) {
            if ($remaining<1) break;
            $released=min($remaining,(int)$holding['shares']);
            $db->queryUpdate(['shares'=>(int)$holding['shares']-$released],
                'stockmarket_holding',"team_id=%d AND investor_key='%s'",[$team,$holding['investor_key']]);
            $remaining-=$released;
        }
    }

    private static function inTransaction(DbConnection $db,callable $work): void {
        $db->connection->query('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        if (!$db->connection->begin_transaction()) throw new RuntimeException('Die Börsentransaktion konnte nicht gestartet werden.');
        try {
            $work();
            if (!$db->connection->commit()) throw new RuntimeException('Die Börsentransaktion konnte nicht gespeichert werden.');
        } catch (Throwable $failure) {
            $db->connection->rollback();
            throw $failure;
        }
    }

    private static function lockClub(DbConnection $db,int $teamId): int {
        $club=$db->connection->query("SELECT finanz_budget FROM verein WHERE id=$teamId FOR UPDATE")->fetch_assoc();
        if (!$club) throw new BusinessRuleException('Der Verein ist nicht verfügbar.');
        $db->connection->query("SELECT team_id FROM stockmarket_club WHERE team_id=$teamId FOR UPDATE")->free();
        return (int)$club['finanz_budget'];
    }

    private static function recordOperation(DbConnection $db,int $team,int $season,string $kind,string $key,array $snapshot): int {
        $statement=$db->connection->prepare('INSERT INTO stockmarket_operation (team_id,season_id,kind,operation_key,payload,created_ts) VALUES (?,?,?,?,?,?)');
        $payload=json_encode($snapshot,JSON_THROW_ON_ERROR);
        $now=(int)getNowAsTimestamp();
        $statement->bind_param('iisssi',$team,$season,$kind,$key,$payload,$now);
        if (!$statement->execute()) throw new RuntimeException('Die Kapitalmaßnahme konnte nicht protokolliert werden.');
        $id=(int)$statement->insert_id;
        $statement->close();
        return $id;
    }

    private static function bookCapital(WebSoccer $websoccer,DbConnection $db,int $team,int $ref,int $season,int $amount,string $subject,string $component): void {
        $metadata=['source_system'=>'stockmarket','reference_type'=>'stockmarket_operation','reference_id'=>$ref,
            'season_id'=>$season,'force'=>true,'idempotency_key'=>"stockmarket:$ref:$component"];
        $sender=(string)getConfig('projectname');
        $booked=$amount>0 ? BankAccountDataService::bookCredit($websoccer,$db,$team,$amount,$subject,$sender,$metadata,true)
            : BankAccountDataService::bookDebit($websoccer,$db,$team,-$amount,$subject,$sender,$metadata,true);
        if (!$booked) throw new RuntimeException('Die Kapitalmaßnahme konnte nicht eindeutig gebucht werden.');
    }

    public static function dividendRate(): float {
        return max(0,min(10,(float)getConfig('stockmarket_dividend_rate_pct')));
    }

    public static function forecastDividend(DbConnection $db,int $teamId,int $season): int {
        if ($season<1 || !self::isFeatureEnabled() || (int)getConfig('stockmarket_auto_enabled')!==1 || self::dividendRate()<=0) return 0;
        $migration=$db->connection->query("SHOW TABLES LIKE 'stockmarket_operation'");
        $ready=(bool)$migration->num_rows;
        $migration->free();
        if (!$ready) return 0;
        $result=$db->connection->query("SELECT S.last_price,S.shares_sold,V.finanz_budget FROM stockmarket_club S
            JOIN verein V ON V.id=S.team_id WHERE S.team_id=$teamId AND S.is_listed=1 AND NOT EXISTS
            (SELECT 1 FROM stockmarket_runtime R WHERE R.league_id=V.liga_id AND R.season_id=$season AND R.season_adjusted=1)");
        $row=$result->fetch_assoc();
        $result->free();
        return $row ? self::dividendAmount((int)$row['last_price'],(int)$row['shares_sold'],self::dividendRate(),
            (int)$row['finanz_budget']) : 0;
    }

    public static function dividendAmount(int $price,int $shares,float $rate,int $liquidity): int {
        return min(max(0,$liquidity),max(0,(int)floor($price*$shares*$rate/100)));
    }

    public static function operations(DbConnection $db,int $team): array {
        $res=$db->connection->query("SELECT id,season_id,kind,payload,created_ts FROM stockmarket_operation
            WHERE team_id=$team AND kind IN ('placement','buyback','dividend') ORDER BY created_ts DESC,id DESC");
        $out=[];
        foreach ($res as $row) $out[]=$row+['values'=>json_decode($row['payload'],true,512,JSON_THROW_ON_ERROR)];
        $res->free();
        return $out;
    }

	public static function recomputePriceForTeam(DbConnection $db, $teamId) {
		self::ensureSchema($db);
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return 0;
		}
		$teamRes = $db->querySelect(
			array(
				'id' => 'team_id',
				'finanz_budget' => 'team_budget',
				'strength' => 'team_strength'
			),
			'verein',
			'id = %d',
			$teamId,
			1
		);
		$team = $teamRes ? $teamRes->fetch_array() : null;
		if ($teamRes) {
			$teamRes->free();
		}
		if (!$team || !isset($team['team_id'])) {
			return 0;
		}
		$team['team_points'] = 0;
		$team['team_goals'] = 0;
		$team['team_goalsagainst'] = 0;
		$stock = self::getTeamStockData($db, $teamId);
		if (!$stock) {
			return 0;
		}
		$newPrice = self::getFundamentalPriceForTeam($db, $teamId);
		$oldPrice = (int) (isset($stock['last_price']) ? $stock['last_price'] : 0);
		$db->queryUpdate(
			array(
				'last_price' => (string) $newPrice,
				'updated_ts' => (string) getNowAsTimestamp()
			),
			self::TABLE,
			'team_id = %d',
			$teamId
		);
		self::recordPriceHistory($db, $teamId, $oldPrice, $newPrice, 'recompute', 'admin');
		return $newPrice;
	}

	public static function recomputePricesForAllListed(DbConnection $db) {
		self::ensureSchema($db);
		$res = $db->querySelect('team_id', self::TABLE, "is_listed = '1' ORDER BY team_id ASC");
		$updated = 0;
		while ($row = $res->fetch_array()) {
			$tid = (int) (isset($row['team_id']) ? $row['team_id'] : 0);
			if ($tid > 0) {
				self::recomputePriceForTeam($db, $tid);
				$updated++;
			}
		}
		$res->free();
		return $updated;
	}

    public static function adminCorrectionPreview(DbConnection $db,string $kind,int $teamId,array $input): array {
        if ($kind==='recompute_all') {
            $result=$db->connection->query('SELECT team_id FROM stockmarket_club WHERE is_listed=1 ORDER BY team_id');
            $teamIds=array_map('intval',array_column($result->fetch_all(MYSQLI_ASSOC),'team_id'));
            $result->free();
            $changes=[];
            foreach ($teamIds as $id) $changes+=self::adminCorrectionPreview($db,'recompute_team',$id,[]);
            return $changes;
        }
        $stock=self::getTeamStockData($db,$teamId);
        if (!$stock) throw new BusinessRuleException('Für diesen Verein sind keine Börsendaten vorhanden.');
        $old=(int)$stock['last_price'];
        $amount=$kind==='inject_capital' ? (int)($input['inject_amount']??0) : 0;
        $event=$kind==='apply_event' ? strtolower(trim((string)($input['event_key']??''))) : '';
        $impact=$kind==='apply_event' ? (float)($input['event_impact']??0) : 0.0;
        $note=trim((string)($input[$kind==='inject_capital'?'inject_reason':'event_note']??''));
        $budget=0;
        $season=0;
        if ($kind==='apply_event' && (!preg_match('/^[a-z0-9_]{1,32}$/D',$event) || abs($impact)>25 || !$impact || $old<1)) {
            throw new BusinessRuleException('Das Ereignis benötigt einen gültigen Schlüssel, einen gültigen Kurs und eine Kurswirkung zwischen −25 % und +25 %.');
        }
        if ($kind==='inject_capital') {
            $res=$db->querySelect('finanz_budget,liga_id','verein','id=%d',$teamId,1);
            $club=$res->fetch_assoc();
            $res->free();
            $season=self::activeLeagueSeason($db,(int)($club['liga_id']??0));
            $budget=(int)($club['finanz_budget']??0);
            if (!$season || $amount<1 || $amount>1000000000 || $note==='') {
                throw new BusinessRuleException('Die Kapitalzufuhr benötigt eine aktive Liga-Saison, einen Betrag zwischen 1 und 1 Mrd. und eine Begründung.');
            }
        }
        $price=match ($kind) {
            'recompute_team'=>self::getFundamentalPriceForTeam($db,$teamId),
            'reset_price'=>(int)$stock['ipo_price'],
            'apply_event'=>max(1,(int)round($old*(1+$impact/100))),
            'inject_capital'=>$old,
            default=>throw new InvalidArgumentException('Ungültige Börsenkorrektur.'),
        };
        if ($kind!=='inject_capital' && $price<1) throw new BusinessRuleException('Für die Korrektur fehlt ein gültiger Zielkurs.');
        return [$teamId=>[
            'old'=>$old,'price'=>$price,'amount'=>$amount,'budget'=>$budget,'season'=>$season,
            'event'=>$event,'impact'=>$impact,'note'=>$note,
        ]];
    }

    public static function confirmAdminCorrection(WebSoccer $website,DbConnection $db,array $pending,string $actor): void {
        self::inTransaction($db,static function()use($website,$db,$pending,$actor) {
            foreach (array_keys($pending['changes']) as $id) self::lockClub($db,$id);
            $kind=$pending['kind'];
            $changes=self::adminCorrectionPreview($db,$kind,$pending['team'],$pending['input']);
            if ($changes!==$pending['changes']) throw new BusinessRuleException('Die Börsendaten haben sich geändert. Bitte berechne eine neue Vorschau.');
            foreach ($changes as $id=>$item) {
                if ($kind==='inject_capital') {
                    $ref=self::recordOperation($db,$id,$item['season'],'admin_injection','admin:'.$pending['key'],$item+['actor'=>$actor]);
                    self::bookCapital($website,$db,$id,$ref,$item['season'],$item['amount'],'stockmarket_admin_injection_subject','gross');
                    continue;
                }
                $reason=match ($kind) {
                    'apply_event'=>'event:'.$item['event'],
                    'reset_price'=>'reset',
                    default=>'recompute',
                };
                $note=trim($actor.' '.$item['note']);
                $db->queryUpdate(['last_price'=>$item['price'],'updated_ts'=>getNowAsTimestamp()],self::TABLE,'team_id=%d',$id);
                self::recordPriceHistory($db,$id,$item['old'],$item['price'],$reason,$note);
                if ($kind==='apply_event') self::recordEvent($db,$id,$item['event'],$item['impact'],$note);
            }
        });
    }

	public static function getAdminOverview(DbConnection $db) {
		self::ensureSchema($db);
		$sqlCols = "S.team_id, S.is_listed, S.listed_percent, S.shares_total, S.shares_sold, S.ipo_price, S.last_price, S.cash_raised_total, S.listed_ts, S.buyback_allowed_season, V.name AS team_name, V.finanz_budget, V.liga_id, L.name AS league_name";
		$from = self::TABLE . " AS S INNER JOIN verein AS V ON V.id = S.team_id LEFT JOIN liga AS L ON L.id = V.liga_id";
		$res = $db->querySelect($sqlCols, $from, "1=1 ORDER BY S.is_listed DESC, S.cash_raised_total DESC, V.name ASC");
		$out = array();
		while ($row = $res->fetch_array()) {
			$out[] = $row;
		}
		$res->free();
		return $out;
	}

    public static function getListedClubsOverview(DbConnection $db, $limit = 0): array {
        $res = $db->querySelect(
            'S.*,V.name AS team_name,V.bild AS team_logo,V.liga_id,L.name AS league_name,L.land AS country_name,L.logo AS league_logo',
            self::TABLE . ' AS S JOIN verein V ON V.id=S.team_id JOIN liga L ON L.id=V.liga_id',
            "S.is_listed=1 AND S.shares_sold BETWEEN 1 AND S.shares_total AND S.last_price>0 AND V.status=1
             AND COALESCE(V.nationalteam,0)<>1 AND COALESCE(V.is_reserve,0)=0
             ORDER BY CAST(S.last_price AS SIGNED)*S.shares_total DESC,V.name,V.id",
            [], max(0,(int)$limit)
        );
        $clubs = $res->fetch_all(MYSQLI_ASSOC);
        $res->free();
        if (!$clubs) return [];
        $ids = array_column($clubs, 'team_id');
        $values = self::fundamentals($db, $ids);
        $histories = self::historyForClubs($db, $ids);
        $seasons = self::marketSeasonStarts($db, array_column($clubs,'liga_id'));
        foreach ($clubs as &$club) {
            $id = (int)$club['team_id'];
            $club = self::normalizeShareState($club);
            $series = $histories[$id] ?? [];
            $price = (int)$club['last_price'];
            $club['market_cap'] = $price * (int)$club['shares_total'];
            $club['market_cap_24h_baseline'] = (StockMarketHistory::baseline($series,getNowAsTimestamp()-86400)??0)*(int)$club['shares_total'];
            $club['fundamental_value'] = $values[$id] ?? 3000000;
            $club['analytics'] = self::buildAnalyticsFromHistory($series,$price,(int)$club['ipo_price'],$club['market_cap'],
                $club['fundamental_value'],$seasons[(int)$club['liga_id']] ?? 0);
            $club['analytics']['pressure_pct'] = min(100,(int)round((float)$club['listed_percent']/49*100));
            $club['sparkline'] = StockMarketHistory::sparkline($series,getNowAsTimestamp()-30*86400);
        }
        unset($club);
        return $clubs;
    }

    private static function marketSeasonStarts(DbConnection $db,array $leagues): array {
        $ids = implode(',',array_unique(array_map('intval',$leagues)));
        $cycle = SeasonCycleService::tableAvailable($db);
        $start = $cycle ? 'COALESCE(NULLIF(C.start_date,0),MIN(M.datum))' : 'MIN(M.datum)';
        $join = $cycle ? 'LEFT JOIN season_cycle C ON C.id=S.season_cycle_id' : '';
        $group = $cycle ? 'S.id,C.id' : 'S.id';
        $result = $db->connection->query("SELECT S.liga_id,$start AS start_ts FROM saison S
            JOIN (SELECT liga_id,MAX(id) AS id FROM saison WHERE beendet=0 AND liga_id IN ($ids) GROUP BY liga_id) active ON active.id=S.id
            $join LEFT JOIN spiel M ON M.saison_id=S.id AND M.spieltyp='Ligaspiel' AND M.datum>0 GROUP BY $group");
        $dates = array_column($result->fetch_all(MYSQLI_ASSOC),'start_ts','liga_id');
        $result->free();
        return array_map(static fn($date)=>$date ? strtotime('today',(int)$date) : 0,$dates);
    }

    private static function historyForClubs(DbConnection $db,array $teamIds): array {
        if (!$teamIds) return [];
        $ids = implode(',',array_map('intval',$teamIds));
        $clock = (int)getNowAsTimestamp();
        $result = $db->connection->query("SELECT id,team_id,price_old,price_new,reason_key,reason_meta,created_ts,effect_data
            FROM stockmarket_price_history WHERE team_id IN ($ids) AND price_new>0 AND created_ts BETWEEN 1 AND $clock
            ORDER BY team_id,created_ts,id");
        $grouped = [];
        foreach ($result as $row) $grouped[(int)$row['team_id']][] = $row;
        $result->free();
        return $grouped;
    }

    public static function clubHistory(DbConnection $db,int $teamId): array {
        $history = self::historyForClubs($db,[$teamId])[$teamId] ?? [];
        foreach ($history as &$row) {
            $row['change_pct'] = StockMarketHistory::change((int)$row['price_new'],(int)$row['price_old']);
            $reason = self::describeHistoryReason($row['reason_key'],$row['reason_meta']);
            $row['reason_label'] = $reason['label'];
            $row['reason_detail'] = $reason['detail'];
            $row['effects'] = $row['effect_data'] ? json_decode($row['effect_data'],true,512,JSON_THROW_ON_ERROR) : [];
        }
        return $history;
    }

	public static function getStockRanking(DbConnection $db, $limit = 20) {
		self::ensureSchema($db);
		$limit = max(1, min(100, (int) $limit));
		$res = $db->querySelect(
			'S.team_id,S.last_price,S.ipo_price,S.shares_total,V.name AS team_name,V.bild AS team_logo,L.name AS league_name',
			self::TABLE . ' AS S INNER JOIN verein AS V ON V.id = S.team_id LEFT JOIN liga AS L ON L.id = V.liga_id',
			"S.is_listed = '1' AND V.status = 1 ORDER BY (S.last_price * S.shares_total) DESC, V.name ASC",
			array(),
			$limit
		);
		$out = array();
		$rank = 1;
		while ($row = $res->fetch_array()) {
			$row['rank'] = $rank++;
			$row['market_cap'] = (int) ((int) (isset($row['last_price']) ? $row['last_price'] : 0) * (int) (isset($row['shares_total']) ? $row['shares_total'] : 0));
			$out[] = $row;
		}
		$res->free();
		return $out;
	}

	public static function simulateBuybackCost(DbConnection $db, $teamId, $percent) {
		self::ensureSchema($db);
		$teamId = (int) $teamId;
		$percent = (float) $percent;
		if ($teamId < 1 || $percent <= 0) {
			return array('ok' => false, 'error' => 'invalid');
		}
		$stock = self::getTeamStockData($db, $teamId);
		if (!$stock || (int) $stock['is_listed'] !== 1) {
			return array('ok' => false, 'error' => 'not_listed');
		}
		$teamRes = $db->querySelect(
			array(
				'id' => 'team_id',
				'finanz_budget' => 'team_budget',
				'strength' => 'team_strength'
			),
			'verein',
			'id = %d',
			$teamId,
			1
		);
		$team = $teamRes ? $teamRes->fetch_array() : null;
		if ($teamRes) {
			$teamRes->free();
		}
		if (!$team) {
			return array('ok' => false, 'error' => 'team_missing');
		}
		$team['team_points'] = 0;
		$team['team_goals'] = 0;
		$team['team_goalsagainst'] = 0;
		$price = max(1, (int) (isset($stock['last_price']) ? $stock['last_price'] : self::getFundamentalPriceForTeam($db, $teamId)));

		$listedPercent = (float) $stock['listed_percent'];
		$sharesTotal = (int) $stock['shares_total'];
		$sharesSold = (int) $stock['shares_sold'];
		$percent = min($percent, $listedPercent);
		$sharesToBuy = (int) round($sharesTotal * ($percent / 100.0));
		$sharesToBuy = min($sharesToBuy, $sharesSold);
		$cost = max(0, (int) ($sharesToBuy * $price));
		$fee = (int) round($cost * (self::getBankFeePct() / 100.0));

		return array(
			'ok' => true,
			'price' => $price,
			'shares' => $sharesToBuy,
			'cost' => $cost,
			'fee' => $fee,
			'total_cost' => ($cost + $fee),
			'listed_percent' => $listedPercent
		);
	}

	public static function adminCapitalInjection(WebSoccer $websoccer, DbConnection $db, $teamId, $amount, $reason) {
		$teamId = (int) $teamId;
		$amount = (int) $amount;
		$reason = trim((string) $reason);
		if ($teamId < 1 || $amount < 1) {
			throw new Exception('invalid input');
		}
		BankAccountDataService::creditAmount(
			$websoccer,
			$db,
			$teamId,
			$amount,
			'stockmarket_admin_injection_subject',
			(strlen($reason) ? $reason : getConfig('projectname'))
		);
	}

	public static function resetPriceToIpo(DbConnection $db, $teamId) {
		self::ensureSchema($db);
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return 0;
		}
		$stock = self::getTeamStockData($db, $teamId);
		if (!$stock) {
			return 0;
		}
		$oldPrice = (int) (isset($stock['last_price']) ? $stock['last_price'] : 0);
		$newPrice = (int) (isset($stock['ipo_price']) ? $stock['ipo_price'] : 0);
		if ($newPrice < 1) {
			$newPrice = $oldPrice;
		}
		$db->queryUpdate(
			array(
				'last_price' => (string) $newPrice,
				'updated_ts' => (string) getNowAsTimestamp()
			),
			self::TABLE,
			'team_id = %d',
			$teamId
		);
		self::recordPriceHistory($db, $teamId, $oldPrice, $newPrice, 'reset', 'admin');
		return $newPrice;
	}

	public static function applyAdminEventImpact(DbConnection $db, $teamId, $eventKey, $impactPct, $note) {
		self::ensureSchema($db);
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return 0;
		}
		$stock = self::getTeamStockData($db, $teamId);
		if (!$stock) {
			return 0;
		}
		$oldPrice = (int) (isset($stock['last_price']) ? $stock['last_price'] : 0);
		if ($oldPrice < 1) {
			$oldPrice = (int) (isset($stock['ipo_price']) ? $stock['ipo_price'] : 1);
		}
		$impactPct = (float) $impactPct;
		$newPrice = (int) max(1, round($oldPrice * (1.0 + ($impactPct / 100.0))));
		$db->queryUpdate(
			array(
				'last_price' => (string) $newPrice,
				'updated_ts' => (string) getNowAsTimestamp()
			),
			self::TABLE,
			'team_id = %d',
			$teamId
		);
		self::recordPriceHistory($db, $teamId, $oldPrice, $newPrice, 'event:' . $eventKey, (string) $note);
		self::recordEvent($db, $teamId, $eventKey, $impactPct, (string) $note);
		return $newPrice;
	}

	public static function getPriceHistory(DbConnection $db, $teamId, $limit = 20) {
		$teamId = (int) $teamId;
		$limit = max(1, min(200, (int) $limit));
		$res = $db->querySelect('*', self::TABLE_HISTORY, 'team_id = %d ORDER BY id DESC', $teamId, $limit);
		$out = array();
		while ($row = $res->fetch_array()) {
			$labels = self::describeHistoryReason((string) $row['reason_key'], (string) $row['reason_meta']);
			$row['reason_label'] = $labels['label'];
			$row['reason_detail'] = $labels['detail'];
			$out[] = $row;
		}
		$res->free();
		return $out;
	}

	public static function getRecentEvents(DbConnection $db, $teamId, $limit = 10) {
		self::ensureSchema($db);
		$teamId = (int) $teamId;
		$limit = max(1, min(100, (int) $limit));
		$res = $db->querySelect('*', self::TABLE_EVENTS, 'team_id = %d ORDER BY id DESC', $teamId, $limit);
		$out = array();
		while ($row = $res->fetch_array()) {
			$out[] = $row;
		}
		$res->free();
		return $out;
	}

	public static function buildShareholderProfiles($teamName, array $stockData, $countryName = '') {
		$sold = (float) (isset($stockData['listed_percent']) ? $stockData['listed_percent'] : 0);
		if ($sold <= 0) {
			return array();
		}
		$countryKey = self::mapCountryToInvestorKey($countryName);
		$seed = (string) $teamName . '|' . number_format($sold, 2, '.', '') . '|' . $countryKey;
		$pool = self::buildInternationalInvestorMix($countryKey, $seed);
		if (!count($pool)) {
			return array();
		}
		$totalMain = max(3, min(8, 3 + (int) floor($sold / 10.0)));
		$selected = self::pickDeterministicRows($pool, $totalMain, $seed);
		if (!count($selected)) {
			return array();
		}

		$typeBehavior = array(
			'Langfristiger Investor' => 'bleibt stabil und reagiert kaum auf Niederlagen',
			'Spekulant' => 'verkauft schnell bei Niederlagen und erhöht die Volatilität',
			'Fan-Investor' => 'reagiert emotional und investiert stärker nach Erfolgen',
			'Strategischer Investor' => 'setzt Ziele und erzeugt bei Zielverfehlung Druck',
			'Großinvestor' => 'hält große Pakete und kann Einfluss auf Entscheidungen nehmen',
			'Private Equity' => 'fokussiert starke Rendite in kurzer bis mittlerer Frist',
			'Sport-Investor' => 'drückt auf sportlichen Fortschritt und internationale Plätze',
			'Tech-Investor' => 'treibt Innovation, Marke und datenbasierte Entscheidungen'
		);

		$visibleTop = array_slice($selected, 0, min(3, count($selected)));
		$topShares = self::distributeVisibleShares($sold, count($visibleTop), $seed);
		$out = array();
		for ($i = 0; $i < count($visibleTop); $i++) {
			$r = $visibleTop[$i];
			$type = (string) (isset($r['type']) ? $r['type'] : 'Langfristiger Investor');
			$company = (string) (isset($r['company']) ? $r['company'] : 'Investmentgruppe');
			$originKey = strtoupper(trim((string) (isset($r['country_key']) ? $r['country_key'] : $countryKey)));
			$behavior = isset($typeBehavior[$type]) ? $typeBehavior[$type] : 'agiert marktgetrieben';
			$countryLabel = self::countryLabelByKey($originKey);
			$flagFilename = '';
			if (class_exists('PlayersDataService')) {
				$flagFilename = (string) PlayersDataService::getFlagFilename($countryLabel);
			}
			$out[] = array(
				'name' => (string) (isset($r['name']) ? $r['name'] : 'Investor'),
				'focus' => $type,
				'company' => $company,
				'country_key' => $originKey,
				'country_flag' => self::countryFlagEmojiByKey($originKey),
				'country_label' => $countryLabel,
				'country_flag_filename' => $flagFilename,
				'behavior' => $behavior,
				'expectation' => $company . ' - ' . $behavior,
				'share_percent' => $topShares[$i]
			);
		}

		$shown = 0.0;
		foreach ($out as $row) {
			$shown += (float) (isset($row['share_percent']) ? $row['share_percent'] : 0);
		}
		$publicMarket = max(0.0, round($sold - $shown, 2));
		if ($publicMarket > 0.0) {
			$out[] = array(
				'name' => 'Öffentlicher Markt',
				'focus' => 'Kleinanleger',
				'company' => '',
				'country_key' => 'GLOBAL',
				'country_flag' => self::countryFlagEmojiByKey('GLOBAL'),
				'country_label' => self::countryLabelByKey('GLOBAL'),
				'country_flag_filename' => '',
				'behavior' => 'Breiter Streubesitz aus Fans und privaten Anlegern',
				'expectation' => 'Breiter Streubesitz aus Fans und privaten Anlegern',
				'share_percent' => $publicMarket
			);
		}
		return $out;
	}

	public static function buildShareholderDashboard($teamName, array $stockData, $countryName, $currentPrice) {
		$profiles = self::buildShareholderProfiles($teamName, $stockData, $countryName);
		$sold = (float) (isset($stockData['listed_percent']) ? $stockData['listed_percent'] : 0.0);
		$trust = (float) (isset($stockData['board_trust_pct']) ? $stockData['board_trust_pct'] : 100.0);
		$streak = (int) (isset($stockData['board_pressure_streak']) ? $stockData['board_pressure_streak'] : 0);
		$seedBase = (string) $teamName . '|' . number_format($sold, 2, '.', '') . '|' . (string) $countryName;
		$top = array();
		$firmRows = array();
		$topSum = 0.0;
		$idx = 0;
		foreach ($profiles as $p) {
			$name = (string) (isset($p['name']) ? $p['name'] : '');
			$isMarket = (mb_strtolower($name, 'UTF-8') === 'öffentlicher markt');
			if ($isMarket) {
				continue;
			}
			$originKey = strtoupper(trim((string) (isset($p['country_key']) ? $p['country_key'] : 'GLOBAL')));
			$countryLabel = self::countryLabelByKey($originKey);
			$flagFilename = '';
			if (class_exists('PlayersDataService')) {
				$flagFilename = (string) PlayersDataService::getFlagFilename($countryLabel);
			}
			$share = (float) (isset($p['share_percent']) ? $p['share_percent'] : 0.0);
			$topSum += $share;
			$type = (string) (isset($p['focus']) ? $p['focus'] : 'Investor');
			$company = (string) (isset($p['company']) ? $p['company'] : 'Firmengruppe');
			$entryPrice = max(1, (int) round((int) $currentPrice * (0.68 + ((abs((int) crc32($seedBase . '|ep|' . $idx)) % 50) / 100.0))));
			$pnlPct = ($entryPrice > 0) ? round((((int) $currentPrice - $entryPrice) / $entryPrice) * 100.0, 1) : 0.0;
			$moodLabel = 'Zufrieden';
			$moodDelta = '+3%';
			if ($streak >= 2 || $pnlPct < -5.0) { $moodLabel = 'Unruhig'; $moodDelta = '-3%'; }
			if ($trust < 45 || $streak >= 3) { $moodLabel = 'Kritisch'; $moodDelta = '-6%'; }
			$influencePct = max(15, min(90, (int) round(($share * 3.4) + (($type === 'Großinvestor' || $type === 'Strategischer Investor') ? 16 : 0))));
			$influenceLabel = ($influencePct >= 70) ? 'Hoch' : (($influencePct >= 45) ? 'Mittel' : 'Niedrig');
			$ageBucketRaw = abs((int) crc32($seedBase . '|age|' . $name)) % 3;
			$ageBucket = ($ageBucketRaw === 0) ? 'jung' : (($ageBucketRaw === 1) ? 'mittelalt' : 'alt');
			$countryFlag = self::countryFlagEmojiByKey($originKey);
			$personSlug = self::slugifyAscii($name);
			$companySlug = self::slugifyAscii($company !== '' ? $company : $name);
			$personFile = $personSlug . '.jpg';
			$companyFile = $companySlug . '.jpg';
			$initials = self::buildInitials(($company !== '') ? $company : $name);
			$expectation = self::expectationByType($type);
			$top[] = array(
				'name' => $name,
				'company' => $company,
				'type' => $type,
				'share_percent' => $share,
				'entry_price' => $entryPrice,
				'current_price' => (int) $currentPrice,
				'pnl_pct' => $pnlPct,
				'mood_label' => $moodLabel,
				'mood_delta' => $moodDelta,
				'influence_pct' => $influencePct,
				'influence_label' => $influenceLabel,
				'age_group' => $ageBucket,
				'person_photo_file' => $personFile,
				'company_photo_file' => $companyFile,
				'initials' => $initials,
				'country_flag' => $countryFlag,
				'country_key' => $originKey,
				'country_label' => $countryLabel,
				'country_flag_filename' => $flagFilename,
				'expectation' => $expectation
			);
			$firmRows[] = array(
				'company' => $company,
				'type' => $type,
				'share_percent' => $share,
				'influence_label' => $influenceLabel,
				'sponsor_active' => ($type === 'Großinvestor' || $type === 'Strategischer Investor'),
				'company_photo_file' => $companyFile,
				'initials' => self::buildInitials($company !== '' ? $company : $name)
			);
			$idx++;
		}
		$publicPct = max(0.0, round($sold - $topSum, 2));
		$influenceLevelPct = max(0, min(100, (int) round(($sold * 2.2) + ($streak * 6))));
		$influenceDots = (int) max(1, min(5, ceil($influenceLevelPct / 20)));
		$stabilityDots = (int) max(1, min(5, ceil($trust / 20)));
		return array(
			'top' => array_slice($top, 0, 3),
			'firms' => $firmRows,
			'public_percent' => $publicPct,
			'influence_level_pct' => $influenceLevelPct,
			'influence_dots' => $influenceDots,
			'stability_dots' => $stabilityDots,
			'pressure_streak' => $streak,
			'board_trust_pct' => $trust
		);
	}

	private static function buildInitials($text) {
		$t = trim((string) $text);
		if ($t === '') {
			return 'IN';
		}
		$parts = preg_split('/\s+/', $t);
		$a = isset($parts[0]) ? mb_substr($parts[0], 0, 1, 'UTF-8') : 'I';
		$b = isset($parts[1]) ? mb_substr($parts[1], 0, 1, 'UTF-8') : '';
		$s = mb_strtoupper($a . $b, 'UTF-8');
		return ($s !== '') ? $s : 'IN';
	}

	private static function slugifyAscii($text) {
		$s = mb_strtolower(trim((string) $text), 'UTF-8');
		$map = array(
			'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss',
			'é' => 'e', 'è' => 'e', 'ê' => 'e', 'á' => 'a', 'à' => 'a', 'â' => 'a',
			'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o',
			'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ñ' => 'n', 'ç' => 'c'
		);
		$s = strtr($s, $map);
		$s = preg_replace('/[^a-z0-9]+/', '-', $s);
		$s = trim((string) $s, '-');
		if ($s === '') {
			$s = 'investor';
		}
		return $s;
	}

	public static function slugifyInvestorAssetName($text) {
		return self::slugifyAscii($text);
	}

	public static function getInvestorAssetCatalog() {
		$keys = array('DE','EN','ES','FR','IT','NL','TR','PT','BR','AR','US','SA','GLOBAL');
		$investors = array();
		$companies = array();
		foreach ($keys as $k) {
			$rows = self::getInvestorPoolByCountry($k);
			foreach ($rows as $r) {
				$n = trim((string) (isset($r['name']) ? $r['name'] : ''));
				$c = trim((string) (isset($r['company']) ? $r['company'] : ''));
				if ($n !== '') {
					$slug = self::slugifyAscii($n);
					$investors[$slug] = array(
						'name' => $n,
						'slug' => $slug,
						'country_key' => (string) $k,
						'country_label' => self::countryLabelByKey((string) $k),
						'country_flag' => self::countryFlagEmojiByKey((string) $k)
					);
				}
				if ($c !== '') {
					$slug = self::slugifyAscii($c);
					$companies[$slug] = array(
						'name' => $c,
						'slug' => $slug,
						'country_key' => (string) $k,
						'country_label' => self::countryLabelByKey((string) $k),
						'country_flag' => self::countryFlagEmojiByKey((string) $k)
					);
				}
			}
		}
		ksort($investors);
		ksort($companies);
		return array(
			'investors' => array_values($investors),
			'companies' => array_values($companies)
		);
	}

	private static function countryFlagEmojiByKey($key) {
		$k = strtoupper(trim((string) $key));
		$map = array(
			'DE' => '🇩🇪', 'EN' => '🇬🇧', 'ES' => '🇪🇸', 'FR' => '🇫🇷', 'IT' => '🇮🇹',
			'NL' => '🇳🇱', 'TR' => '🇹🇷', 'PT' => '🇵🇹', 'BR' => '🇧🇷', 'AR' => '🇦🇷',
			'US' => '🇺🇸', 'SA' => '🇸🇦', 'GLOBAL' => '🌍'
		);
		return isset($map[$k]) ? $map[$k] : '🌍';
	}

	private static function countryLabelByKey($key) {
		$k = strtoupper(trim((string) $key));
		$map = array(
			'DE' => 'Deutschland',
			'EN' => 'England',
			'ES' => 'Spanien',
			'FR' => 'Frankreich',
			'IT' => 'Italien',
			'NL' => 'Niederlande',
			'TR' => 'Türkei',
			'PT' => 'Portugal',
			'BR' => 'Brasilien',
			'AR' => 'Argentinien',
			'US' => 'USA',
			'SA' => 'Saudi-Arabien',
			'GLOBAL' => 'International'
		);
		return isset($map[$k]) ? $map[$k] : 'International';
	}

	private static function expectationByType($type) {
		$t = mb_strtolower((string) $type, 'UTF-8');
		if (strpos($t, 'langfrist') !== false) return 'Finanzielle Stabilität';
		if (strpos($t, 'spekulant') !== false) return 'Gewinnsteigerung';
		if (strpos($t, 'fan') !== false) return 'Derby-Erfolge und Identität';
		if (strpos($t, 'strateg') !== false) return 'Internationaler Wettbewerb';
		if (strpos($t, 'sport') !== false) return 'Top-6 und Entwicklung';
		if (strpos($t, 'groß') !== false || strpos($t, 'private equity') !== false) return 'Titel und Markenwachstum';
		return 'Kontinuierliche Wertsteigerung';
	}

	private static function countryFlagEmojiByName($countryName) {
		$key = self::mapCountryToInvestorKey($countryName);
		return self::countryFlagEmojiByKey($key);
	}

	private static function buildInternationalInvestorMix($homeCountryKey, $seed) {
		$home = self::getInvestorPoolByCountry($homeCountryKey);
		$global = self::getInvestorPoolByCountry('GLOBAL');
		$allKeys = array('DE','EN','ES','FR','IT','NL','TR','PT','BR','AR','US','SA');
		$otherKeys = array_values(array_filter($allKeys, function($k) use ($homeCountryKey) {
			return $k !== $homeCountryKey;
		}));
		$otherPool = array();
		if (count($otherKeys) > 0) {
			$ordered = self::pickDeterministicRows(array_map(function($k){ return array('k'=>$k); }, $otherKeys), min(4, count($otherKeys)), $seed . '|countries');
			foreach ($ordered as $item) {
				$key = (string) (isset($item['k']) ? $item['k'] : '');
				$rows = self::getInvestorPoolByCountry($key);
				$otherPool = array_merge($otherPool, $rows);
			}
		}
		$mix = array_merge($home, $global, $otherPool);
		$uniq = array();
		$seen = array();
		foreach ($mix as $row) {
			$n = (string) (isset($row['name']) ? $row['name'] : '');
			if ($n === '' || isset($seen[$n])) { continue; }
			$seen[$n] = true;
			$uniq[] = $row;
		}
		return $uniq;
	}

	private static function getInvestorBehaviorImpactForMatch(array $profiles,$gf,$ga,$rank,$totalTeams) {
		$impact = 0.0;
		$volMult = 1.0;
		foreach ($profiles as $sh) {
			$type = mb_strtolower((string) (isset($sh['type']) ? $sh['type'] : ''), 'UTF-8');
			$share = (float) (isset($sh['percent']) ? $sh['percent'] : 0.0);
			$weight = max(0.05, min(1.0, $share / 20.0));
			if (strpos($type, 'spekulant') !== false) {
				$volMult += 0.22 * $weight;
				if ((int) $gf < (int) $ga) { $impact -= 0.35 * $weight; }
			} elseif (strpos($type, 'langfrist') !== false) {
				$volMult -= 0.15 * $weight;
				if ((int) $gf < (int) $ga) { $impact += 0.15 * $weight; }
			} elseif (strpos($type, 'fan-investor') !== false || strpos($type, 'fan') !== false) {
				if ((int) $gf > (int) $ga) { $impact += 0.22 * $weight; }
				if ((int) $gf < (int) $ga) { $impact -= 0.22 * $weight; }
			} elseif (strpos($type, 'strateg') !== false) {
				if ((int) $rank >= max(4, (int) $totalTeams - 2)) { $impact -= 0.25 * $weight; }
				if ((int) $rank <= 4) { $impact += 0.10 * $weight; }
			} elseif (strpos($type, 'grossinvestor') !== false || strpos($type, 'private equity') !== false) {
				if ((int) $gf > (int) $ga) { $impact += 0.10 * $weight; }
				if ((int) $gf < (int) $ga) { $impact -= 0.15 * $weight; }
			}
		}
		$impact = max(-0.90, min(0.90, $impact));
		$volMult = max(0.80, min(1.50, $volMult));
		return array('impact' => $impact, 'vol_mult' => $volMult);
	}

	private static function distributeVisibleShares($soldPercent, $count, $seed) {
		$count = max(1, (int) $count);
		$soldPercent = max(0.0, (float) $soldPercent);
		$targetVisible = round($soldPercent * 0.62, 2);
		$targetVisible = min($soldPercent, max(0.0, $targetVisible));
		if ($count === 1) {
			return array($targetVisible);
		}
		$weights = array();
		$sum = 0;
		for ($i = 0; $i < $count; $i++) {
			$w = (abs((int) crc32($seed . '|w|' . $i)) % 100) + 40;
			$weights[] = $w;
			$sum += $w;
		}
		$out = array();
		$acc = 0.0;
		for ($i = 0; $i < $count; $i++) {
			if ($i === $count - 1) {
				$val = max(0.0, round($targetVisible - $acc, 2));
			} else {
				$val = round(($targetVisible * $weights[$i]) / max(1, $sum), 2);
				$acc += $val;
			}
			$out[] = $val;
		}
		return $out;
	}

	private static function pickDeterministicRows(array $rows, $count, $seed) {
		$count = max(1, (int) $count);
		$n = count($rows);
		if ($n === 0) {
			return array();
		}
		$indices = range(0, $n - 1);
		usort($indices, function($a, $b) use ($seed) {
			$ha = abs((int) crc32($seed . '|i|' . $a));
			$hb = abs((int) crc32($seed . '|i|' . $b));
			if ($ha === $hb) { return 0; }
			return ($ha < $hb) ? -1 : 1;
		});
		$out = array();
		for ($i = 0; $i < min($count, $n); $i++) {
			$out[] = $rows[$indices[$i]];
		}
		return $out;
	}

	private static function mapCountryToInvestorKey($countryName) {
		$key = mb_strtolower(trim((string) $countryName), 'UTF-8');
		$map = array(
			'deutschland' => 'DE', 'germany' => 'DE',
			'england' => 'EN', 'united kingdom' => 'EN', 'uk' => 'EN',
			'spanien' => 'ES', 'spain' => 'ES',
			'frankreich' => 'FR', 'france' => 'FR',
			'italien' => 'IT', 'italy' => 'IT',
			'niederlande' => 'NL', 'netherlands' => 'NL', 'holland' => 'NL',
			'tuerkei' => 'TR', 'turkei' => 'TR', 'turkey' => 'TR',
			'portugal' => 'PT',
			'brasilien' => 'BR', 'brazil' => 'BR',
			'argentinien' => 'AR', 'argentina' => 'AR',
			'usa' => 'US', 'united states' => 'US',
			'saudi-arabien' => 'SA', 'saudi arabien' => 'SA', 'saudi arabia' => 'SA'
		);
		return isset($map[$key]) ? $map[$key] : 'GLOBAL';
	}

	private static function getInvestorPoolByCountry($countryKey) {
		$countryKey = strtoupper(trim((string) $countryKey));
		$pools = array(
			'DE' => array(
				array('name' => 'Klaus Reinhardt', 'type' => 'Großinvestor', 'company' => 'Reinhardt Group'),
				array('name' => 'Stefan Vogt', 'type' => 'Private Equity', 'company' => 'Vogt Capital'),
				array('name' => 'Markus Feldmann', 'type' => 'Strategischer Investor', 'company' => 'Bergmann Holding'),
				array('name' => 'Thomas Bergmann', 'type' => 'Langfristiger Investor', 'company' => 'Bergmann Holding'),
				array('name' => 'Jens Krueger', 'type' => 'Spekulant', 'company' => 'Krueger Logistics'),
				array('name' => 'Oliver Hartwig', 'type' => 'Sport-Investor', 'company' => 'Hartwig Sports'),
				array('name' => 'Daniel Weiss', 'type' => 'Tech-Investor', 'company' => 'Weiss Technologies')
			),
			'EN' => array(
				array('name' => 'James Harrington', 'type' => 'Private Equity', 'company' => 'Harrington Investments'),
				array('name' => 'Oliver Bennett', 'type' => 'Großinvestor', 'company' => 'Bennett Holdings'),
				array('name' => 'William Carter', 'type' => 'Langfristiger Investor', 'company' => 'Carter Group'),
				array('name' => 'Ethan Collins', 'type' => 'Tech-Investor', 'company' => 'Collins Tech Ltd.'),
				array('name' => 'Harry Whitmore', 'type' => 'Spekulant', 'company' => 'Whitmore Capital'),
				array('name' => 'George Sinclair', 'type' => 'Strategischer Investor', 'company' => 'Sinclair Capital')
			),
			'ES' => array(
				array('name' => 'Carlos Mendoza', 'type' => 'Großinvestor', 'company' => 'Mendoza Construcción'),
				array('name' => 'Javier Ruiz', 'type' => 'Sport-Investor', 'company' => 'Ruiz Sports Management'),
				array('name' => 'Alejandro Torres', 'type' => 'Strategischer Investor', 'company' => 'Torres Media Group'),
				array('name' => 'Diego Navarro', 'type' => 'Langfristiger Investor', 'company' => 'Navarro Holdings'),
				array('name' => 'Luis Herrera', 'type' => 'Spekulant', 'company' => 'Herrera Risk Capital')
			),
			'FR' => array(
				array('name' => 'Pierre Dubois', 'type' => 'Großinvestor', 'company' => 'Dubois Groupe'),
				array('name' => 'Antoine Laurent', 'type' => 'Private Equity', 'company' => 'Laurent Finance'),
				array('name' => 'Marc Lefevre', 'type' => 'Strategischer Investor', 'company' => 'Lefevre Luxury Group'),
				array('name' => 'Julien Moreau', 'type' => 'Spekulant', 'company' => 'Moreau Invest'),
				array('name' => 'Nicolas Garnier', 'type' => 'Langfristiger Investor', 'company' => 'Garnier Capital')
			),
			'IT' => array(
				array('name' => 'Marco Bianchi', 'type' => 'Langfristiger Investor', 'company' => 'Bianchi Industria'),
				array('name' => 'Alessandro Romano', 'type' => 'Private Equity', 'company' => 'Romano Capital'),
				array('name' => 'Luca Ferrari', 'type' => 'Sport-Investor', 'company' => 'Ferrari Sports Group'),
				array('name' => 'Giovanni Ricci', 'type' => 'Strategischer Investor', 'company' => 'Ricci Partners'),
				array('name' => 'Matteo Conti', 'type' => 'Spekulant', 'company' => 'Conti Holdings')
			),
			'NL' => array(
				array('name' => 'Daan van der Meer', 'type' => 'Tech-Investor', 'company' => 'Van der Meer Tech'),
				array('name' => 'Lars de Jong', 'type' => 'Strategischer Investor', 'company' => 'De Jong Analytics'),
				array('name' => 'Ruben Bakker', 'type' => 'Langfristiger Investor', 'company' => 'Bakker Investments'),
				array('name' => 'Sven Visser', 'type' => 'Spekulant', 'company' => 'Visser Capital')
			),
			'TR' => array(
				array('name' => 'Mehmet Yılmaz', 'type' => 'Großinvestor', 'company' => 'Yılmaz Holding'),
				array('name' => 'Ahmet Kaya', 'type' => 'Fan-Investor', 'company' => 'Kaya Group'),
				array('name' => 'Emre Demir', 'type' => 'Spekulant', 'company' => 'Demir Investments'),
				array('name' => 'Burak Sahin', 'type' => 'Langfristiger Investor', 'company' => 'Sahin Industries'),
				array('name' => 'Can Aydin', 'type' => 'Strategischer Investor', 'company' => 'Aydin Media')
			),
			'PT' => array(
				array('name' => 'Joao Silva', 'type' => 'Private Equity', 'company' => 'Silva Finance Group'),
				array('name' => 'Miguel Costa', 'type' => 'Sport-Investor', 'company' => 'Costa Sports Investments'),
				array('name' => 'Ricardo Fernandes', 'type' => 'Langfristiger Investor', 'company' => 'Fernandes Holding'),
				array('name' => 'Pedro Alves', 'type' => 'Spekulant', 'company' => 'Alves Capital')
			),
			'BR' => array(
				array('name' => 'Rafael Souza', 'type' => 'Sport-Investor', 'company' => 'Souza Group'),
				array('name' => 'Bruno Oliveira', 'type' => 'Strategischer Investor', 'company' => 'Oliveira Media'),
				array('name' => 'Lucas Pereira', 'type' => 'Spekulant', 'company' => 'Pereira Investments'),
				array('name' => 'Gabriel Santos', 'type' => 'Langfristiger Investor', 'company' => 'Santos Holdings')
			),
			'AR' => array(
				array('name' => 'Diego Morales', 'type' => 'Spekulant', 'company' => 'Morales Group'),
				array('name' => 'Juan Perez', 'type' => 'Fan-Investor', 'company' => 'Perez Investments'),
				array('name' => 'Nicolas Gomez', 'type' => 'Langfristiger Investor', 'company' => 'Gomez Capital'),
				array('name' => 'Martin Rojas', 'type' => 'Spekulant', 'company' => 'Rojas Holdings')
			),
			'US' => array(
				array('name' => 'Michael Johnson', 'type' => 'Private Equity', 'company' => 'Johnson Capital Partners'),
				array('name' => 'David Miller', 'type' => 'Großinvestor', 'company' => 'Miller Investments LLC'),
				array('name' => 'Robert Anderson', 'type' => 'Tech-Investor', 'company' => 'Anderson Tech Group'),
				array('name' => 'Chris Walker', 'type' => 'Sport-Investor', 'company' => 'Walker Sports Group'),
				array('name' => 'Kevin Brown', 'type' => 'Spekulant', 'company' => 'Brown Hedge Fund')
			),
			'SA' => array(
				array('name' => 'Khalid Al-Faraj', 'type' => 'Großinvestor', 'company' => 'Al-Faraj Investment Group'),
				array('name' => 'Faisal Al-Saud', 'type' => 'Strategischer Investor', 'company' => 'Al-Saud Holdings'),
				array('name' => 'Mohammed Al-Harbi', 'type' => 'Großinvestor', 'company' => 'Al-Harbi Capital'),
				array('name' => 'Abdulrahman Al-Qahtani', 'type' => 'Langfristiger Investor', 'company' => 'Al-Qahtani Group')
			),
			'GLOBAL' => array(
				array('name' => 'Atlas Longterm Holding', 'type' => 'Langfristiger Investor', 'company' => 'Atlas Longterm Holding'),
				array('name' => 'Urban Football Investments', 'type' => 'Sport-Investor', 'company' => 'Urban Football Investments'),
				array('name' => 'Helios Growth Group', 'type' => 'Private Equity', 'company' => 'Helios Growth Group'),
				array('name' => 'BlueWave Capital', 'type' => 'Spekulant', 'company' => 'BlueWave Capital'),
				array('name' => 'FanBase Trust', 'type' => 'Fan-Investor', 'company' => 'FanBase Trust')
			)
		);
		$rows = isset($pools[$countryKey]) ? $pools[$countryKey] : $pools['GLOBAL'];
		for ($i = 0; $i < count($rows); $i++) {
			if (!isset($rows[$i]) || !is_array($rows[$i])) {
				continue;
			}
			$rows[$i]['country_key'] = $countryKey;
		}
		return $rows;
	}

    public static function enqueueAutomationRetry(DbConnection $db,int $matchId): void {
        $now=(int)getNowAsTimestamp();
        $next=$now+60;
        $db->connection->query("INSERT INTO stockmarket_failed_match (match_id,attempts,last_attempt,next_attempt)
            VALUES ($matchId,1,$now,$next) ON DUPLICATE KEY UPDATE next_attempt=$now+LEAST(3600,60*attempts),
            last_attempt=$now,attempts=attempts+1");
    }

    public static function retryFailedMatches(WebSoccer $website,DbConnection $db,float $deadline): void {
        if (!self::isFeatureEnabled() || (int)getConfig('stockmarket_auto_enabled')!==1 || microtime(true)>=$deadline) return;
        $now=(int)getNowAsTimestamp();
        $result=$db->connection->query("SELECT match_id FROM stockmarket_failed_match WHERE next_attempt<=$now ORDER BY next_attempt,match_id LIMIT 5");
        $matches=array_column($result->fetch_all(MYSQLI_ASSOC),'match_id');
        $result->free();
        foreach ($matches as $id) {
            if (microtime(true)>=$deadline) break;
            $match=(int)$id;
            try {
                self::processAutomationForCompletedMatch($website,$db,$match);
                $db->connection->query("DELETE FROM stockmarket_failed_match WHERE match_id=$match");
            } catch (Throwable $failure) {
                self::enqueueAutomationRetry($db,$match);
                error_log('Vereinsbörse: Spiel '.$match.' wartet weiterhin auf die Verarbeitung: '.$failure->getMessage());
            }
        }
    }

	public static function processAutomationForCompletedMatch(WebSoccer $websoccer, DbConnection $db, $matchId) {
		if (!self::isFeatureEnabled() || (int) getConfig('stockmarket_auto_enabled') !== 1) {
			return;
		}
		$matchId = (int) $matchId;
		if ($matchId < 1) {
			return;
		}
		$res = $db->querySelect(
			'id,spieltyp,saison_id,liga_id,spieltag,berechnet,home_verein,gast_verein,home_tore,gast_tore',
			'spiel',
			'id = %d',
			$matchId,
			1
		);
		$m = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		if (!$m || (string) (isset($m['berechnet']) ? $m['berechnet'] : '0') !== '1') {
			return;
		}
		$seasonId = (int) (isset($m['saison_id']) ? $m['saison_id'] : 0);
		$leagueId = (int) (isset($m['liga_id']) ? $m['liga_id'] : 0);
		$matchday = (int) (isset($m['spieltag']) ? $m['spieltag'] : 0);
		if ($seasonId < 1 || $leagueId < 1) {
			return;
		}
        $publications=[];
        $dividendNotices=[];
        self::inTransaction($db,static function()use($websoccer,$db,$matchId,$leagueId,$seasonId,$matchday,$m,&$publications,&$dividendNotices) {
            $db->connection->query("INSERT INTO stockmarket_runtime (league_id,season_id) VALUES ($leagueId,$seasonId)
                ON DUPLICATE KEY UPDATE season_id=VALUES(season_id)");
            $matchLock=$db->connection->query("SELECT match_id FROM stockmarket_processed_match WHERE match_id=$matchId FOR UPDATE");
            $alreadyProcessed=(bool)$matchLock->fetch_assoc();
            $matchLock->free();
            if ($alreadyProcessed) return;
            $now=(int)getNowAsTimestamp();
            $db->connection->query("INSERT INTO stockmarket_processed_match (match_id,season_id,processed_ts) VALUES ($matchId,$seasonId,$now)");
            $teams=[(int)$m['home_verein'],(int)$m['gast_verein']];
            sort($teams,SORT_NUMERIC);
            foreach (array_unique($teams) as $team) if ($team>0) self::lockClub($db,$team);
            self::applyAutomaticImpactForTeam($db,$leagueId,$seasonId,$matchday,(int)$m['home_verein'],(int)$m['gast_verein'],(int)$m['home_tore'],(int)$m['gast_tore'],$publications);
            self::applyAutomaticImpactForTeam($db,$leagueId,$seasonId,$matchday,(int)$m['gast_verein'],(int)$m['home_verein'],(int)$m['gast_tore'],(int)$m['home_tore'],$publications);
            if ($m['spieltyp']==='Ligaspiel' && $matchday>0) {
                $db->connection->query("UPDATE stockmarket_runtime SET last_processed_matchday=GREATEST(last_processed_matchday,$matchday),
                    updated_ts=$now WHERE league_id=$leagueId AND season_id=$seasonId");
                self::applySeasonEndRebaseIfNeeded($websoccer,$db,$leagueId,$seasonId,$publications,$dividendNotices);
            }
        });
        foreach ($publications as $publication) {
            try {
                self::publishStockUpdate($db,...$publication);
            } catch (Throwable $failure) {
                error_log('Vereinsbörse: Kursmeldung konnte nicht veröffentlicht werden: '.$failure->getMessage());
            }
        }
        foreach ($dividendNotices as [$user,$team,$amount]) {
            try {
                MessagesDataService::createManagerInboxMessage($db,$user,$team,'Vereinsbörse','Dividende ausgeschüttet',
                    'Die Saisondividende von '.number_format($amount,0,',','.').' '.getConfig('game_currency','€').' wurde im Finanzjournal gebucht.',
                    ['category'=>'finance','actions'=>[['label'=>'Kapitalmaßnahmen öffnen','page'=>'stockmarket','params'=>'stock_tab=capital']]],
                    'stockmarket');
            } catch (Throwable $failure) {
                error_log('Vereinsbörse: Dividendenmitteilung fehlgeschlagen: '.$failure->getMessage());
            }
        }

    }

	private static function applyAutomaticImpactForTeam(DbConnection $db, $leagueId, $seasonId, $matchday, $teamId, $opponentId, $gf, $ga, array &$publications) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return;
		}
		$cres = $db->querySelect(
			'S.team_id,S.last_price,S.ipo_price,S.listed_percent,S.shares_total,V.name AS team_name,V.finanz_budget,L.land AS country_name',
			self::TABLE . ' AS S INNER JOIN verein AS V ON V.id = S.team_id LEFT JOIN liga AS L ON L.id = V.liga_id',
			"S.team_id = %d AND S.is_listed = '1' AND V.status = 1 AND (V.nationalteam IS NULL OR V.nationalteam != '1')",
			$teamId,
			1
		);
		$c = $cres ? $cres->fetch_array() : null;
		if ($cres) {
			$cres->free();
		}
		if (!$c) {
			return;
		}
		$rankRes = $db->querySelect('id', 'verein', 'liga_id = %d AND status = 1 ORDER BY ' . TeamsDataService::vereinLeagueStandingsOrderSql(), (int) $leagueId);
		$ranks = array();
		$idx = 1;
		while ($row = $rankRes->fetch_array()) {
			$ranks[(int) $row['id']] = $idx++;
		}
		$rankRes->free();
		$totalTeams = max(1, count($ranks));
		$rank = (int) (isset($ranks[$teamId]) ? $ranks[$teamId] : $totalTeams);
		$oldPrice = (int) (isset($c['last_price']) ? $c['last_price'] : 0);
		if ($oldPrice < 1) {
			$oldPrice = (int)($c['ipo_price']??0);
            if ($oldPrice<1) return;
		}
		$basePrice = self::getFundamentalPriceForTeam($db, $teamId);
		$impact = 0.0;
		$resultSign = ((int) $gf > (int) $ga) ? 1 : (((int) $gf < (int) $ga) ? -1 : 0);
		$impact += $resultSign * 0.55;
		$opponentRank = (int) (isset($ranks[(int) $opponentId]) ? $ranks[(int) $opponentId] : $rank);
		$expectationGap = ($rank - $opponentRank) / (float) max(1, $totalTeams - 1);
		$impact += max(-0.75, min(0.75, $resultSign * $expectationGap * 1.5));
		$impact += max(-0.35, min(0.35, (((int) $gf - (int) $ga) * 0.12)));
		if ($rank <= 3) {
			$impact += 0.2;
		} elseif ($rank >= max(4, $totalTeams - 2)) {
			$impact -= 0.2;
		}
		$sportImpact=$impact;
		$budget = (int) (isset($c['finanz_budget']) ? $c['finanz_budget'] : 0);
		if ($budget < 0) {
			$impact -= 0.25;
		}
		$budgetImpact=$impact-$sportImpact;
		$listedPercent = (float) (isset($c['listed_percent']) ? $c['listed_percent'] : 0.0);
		if ($listedPercent >= 30.0) {
			// shareholder pressure: more downside risk in weak phases when control is lower.
			if ((int) $gf < (int) $ga) {
				$impact -= 0.2;
			}
			if ($rank >= max(4, $totalTeams - 2)) {
				$impact -= 0.15;
			}
		}
		$ownershipImpact=$impact-$sportImpact-$budgetImpact;
		$vol = (float) getConfig('stockmarket_volatility_pct');
		if ($vol < 0 || $vol > 50) {
			$vol = 4.0;
		}
        $investorFx=self::getInvestorBehaviorImpactForMatch(self::holdings($db,$teamId,(int)$c['shares_total']),$gf,$ga,$rank,$totalTeams);
        $investorImpact=(float)$investorFx['impact']*0.35;
        $vol *= $investorFx['vol_mult'];
        $marketImpact=mt_rand((int)(-100*$vol),(int)(100*$vol))/2000.0;
        $impact += $investorImpact+$marketImpact;
		$mood = self::getMarketStatusByHistory($db, $teamId);
		$moodFactor = ($mood === 'hype') ? 1.15 : (($mood === 'krise') ? 0.85 : 1.00);
		$driftPct = 0.0;
		if ($oldPrice > 0 && $basePrice > 0) {
			$driftPct = max(-1.0, min(1.0, (($basePrice - $oldPrice) / $oldPrice) * 0.08));
		}
		$totalPct = max(-2.5, min(2.5, ($impact * $moodFactor) + $driftPct));
		$newPrice = (int) max(1, round($oldPrice * (1.0 + ($totalPct / 100.0))));
		$db->queryUpdate(array('last_price' => (string) $newPrice, 'updated_ts' => (string) getNowAsTimestamp()), self::TABLE, 'team_id = %d', $teamId);
		$meta = 'S' . (int) $seasonId . '-MD' . (int) $matchday . ' ' . (int) $gf . ':' . (int) $ga;
		self::recordPriceHistory($db,$teamId,$oldPrice,$newPrice,'auto_match',$meta,[
            'Sportliche Entwicklung'=>$sportImpact*$moodFactor,
            'Finanzlage'=>$budgetImpact*$moodFactor,
            'Aktionärseinfluss'=>($ownershipImpact+$investorImpact)*$moodFactor,
            'Marktschwankung'=>$marketImpact*$moodFactor,
            'Annäherung an den Fundamentalwert'=>$driftPct,
            'Begrenzung und Rundung'=>StockMarketHistory::change($newPrice,$oldPrice)-($impact*$moodFactor+$driftPct),
        ]);
		$changePct = ($oldPrice > 0) ? ((($newPrice - $oldPrice) / $oldPrice) * 100.0) : 0.0;
		$threshold = (float) getConfig('stockmarket_social_feed_min_change_pct');
		if ($threshold <= 0) {
			$threshold = 8.0;
		}
		if (abs($changePct) >= $threshold) {
			$publications[]=[$leagueId,$teamId,(string)$c['team_name'],$oldPrice,$newPrice,$changePct,$seasonId,$matchday];
		}
	}

	private static function applySeasonEndRebaseIfNeeded(WebSoccer $websoccer,DbConnection $db,$leagueId,$seasonId,array &$publications,array &$dividendNotices) {
		$allRes = $db->querySelect(
			array(
				'COUNT(*)' => 'total',
				"SUM(CASE WHEN berechnet = '1' THEN 1 ELSE 0 END)" => 'computed'
			),
			'spiel',
			"saison_id = %d AND liga_id = %d AND spieltyp = 'Ligaspiel'",
			array((int) $seasonId, (int) $leagueId),
			1
		);
		$all = $allRes ? $allRes->fetch_array() : null;
		if ($allRes) {
			$allRes->free();
		}
		if (!$all || (int) $all['total'] < 1 || (int) $all['computed'] !== (int) $all['total']) {
			return;
		}
		$rr = $db->querySelect('season_adjusted,last_processed_matchday', self::TABLE_RUNTIME, 'league_id = %d AND season_id = %d', array((int) $leagueId, (int) $seasonId), 1);
		$rrow = $rr ? $rr->fetch_array() : null;
		if ($rr) {
			$rr->free();
		}
		if ($rrow && (int) $rrow['season_adjusted'] === 1) {
			return;
		}
		$rankRes = $db->querySelect('id', 'verein', 'liga_id = %d AND status = 1 ORDER BY ' . TeamsDataService::vereinLeagueStandingsOrderSql(), (int) $leagueId);
		$ranks = array();
		$rk = 1;
		while ($rrk = $rankRes->fetch_array()) {
			$ranks[(int) $rrk['id']] = $rk++;
		}
		$rankRes->free();

		$listed = $db->querySelect(
			'S.team_id,S.last_price,S.ipo_price,S.listed_percent,S.shares_total,S.shares_sold,S.board_trust_pct,S.board_pressure_streak,V.name AS team_name,V.user_id,V.finanz_budget,V.sa_punkte AS score,(V.sa_tore - V.sa_gegentore) AS goals_diff,V.min_target_rank',
			self::TABLE . ' AS S INNER JOIN verein AS V ON V.id = S.team_id',
			"S.is_listed = '1' AND V.liga_id = %d AND V.status = 1 ORDER BY S.team_id",
			(int) $leagueId
		);
		while ($club = $listed->fetch_array()) {
			$teamId = (int) $club['team_id'];
            $budget=self::lockClub($db,$teamId);
            $fresh=self::getTeamStockData($db,$teamId);
            if (empty($fresh['is_listed'])) continue;
            $club=array_replace($club,$fresh);
			$oldPrice = (int) $club['last_price'];
			if ($oldPrice < 1) {
				$oldPrice = (int)$club['ipo_price'];
			}
			$score = (int) $club['score'];
			$gd = (int) $club['goals_diff'];
			$basePrice = self::getFundamentalPriceForTeam($db, $teamId);
			$perfPct = max(-25.0, min(25.0, (($score - 45) * 0.5) + ($gd * 0.2)));
			$targetPrice = (int) max(1, round($basePrice * (1.0 + ($perfPct / 100.0))));
			$newPrice = $oldPrice>0 ? (int)max(1,round($oldPrice*0.35+$targetPrice*0.65)) : $targetPrice;
			$db->queryUpdate(array('last_price' => (string) $newPrice, 'updated_ts' => (string) getNowAsTimestamp()), self::TABLE, 'team_id = %d', $teamId);
			self::recordPriceHistory($db, $teamId, $oldPrice, $newPrice, 'season_rebase', 'S' . (int) $seasonId);
			$changePct = ($oldPrice > 0) ? ((($newPrice - $oldPrice) / $oldPrice) * 100.0) : 0.0;
			$threshold = (float) getConfig('stockmarket_social_feed_min_change_pct');
			if ($threshold <= 0) {
				$threshold = 8.0;
			}
			if (abs($changePct) >= $threshold) {
				$publications[]=[$leagueId,$teamId,(string)$club['team_name'],$oldPrice,$newPrice,$changePct,$seasonId,(int)($rrow['last_processed_matchday']??0)];
			}
            $shares=(int)($club['shares_sold']??0);
            $rate=self::dividendRate();
            $dividend=self::dividendAmount($newPrice,$shares,$rate,$budget);
            if ($dividend>0) {
                $operation=self::recordOperation($db,$teamId,(int)$seasonId,'dividend',"dividend:$seasonId:$teamId",[
                    'finance_season'=>(int)$seasonId,'price'=>$newPrice,'quantity'=>$shares,'rate'=>$rate,
                    'cash'=>-$dividend,'budget'=>$budget,'budget_after'=>$budget-$dividend,
                ]);
                self::bookCapital($websoccer,$db,$teamId,$operation,(int)$seasonId,-$dividend,
                    'stockmarket_dividend_subject','gross');
                self::recordEvent($db,$teamId,'dividend',0,'Saisonende Ausschüttung');
                if (!empty($club['user_id'])) $dividendNotices[]=[(int)$club['user_id'],$teamId,$dividend];
            }

			$rank = (int) (isset($ranks[$teamId]) ? $ranks[$teamId] : 99);
			$targetRank = (int) (isset($club['min_target_rank']) ? $club['min_target_rank'] : 0);
			$listedPct = (float) (isset($club['listed_percent']) ? $club['listed_percent'] : 0.0);
			$trust = (float) (isset($club['board_trust_pct']) ? $club['board_trust_pct'] : 100.0);
			$streak = (int) (isset($club['board_pressure_streak']) ? $club['board_pressure_streak'] : 0);
			$goalFailed = ($targetRank > 0) ? ($rank > $targetRank) : ((int) $club['score'] < 45);
			if ($goalFailed) {
				$streak++;
				$trust -= ($listedPct >= 30.0) ? 12.0 : 8.0;
				if ($streak >= 2) { $trust -= 6.0; }
				if ($streak >= 3) { $trust -= 10.0; }
			} else {
				$streak = max(0, $streak - 1);
				$trust += 4.0;
			}
			$trust = max(0.0, min(100.0, $trust));
			$db->queryUpdate(
				array(
					'board_trust_pct' => number_format($trust, 2, '.', ''),
					'board_pressure_streak' => (string) $streak,
					'updated_ts' => (string) getNowAsTimestamp()
				),
				self::TABLE,
				'team_id = %d',
				$teamId
			);
			if ($goalFailed && $streak >= 2) {
				self::recordEvent(
					$db,
					$teamId,
					'shareholder_pressure',
					-2.0,
					'Aktionäre erhöhen den Druck. Vorstand entscheidet weiterhin eigenständig über den Trainer.'
				);
			}
		}
		$listed->free();
		$data = array(
			'league_id' => (string) (int) $leagueId,
			'season_id' => (string) (int) $seasonId,
			'last_processed_matchday' => (string) (int) ($rrow ? $rrow['last_processed_matchday'] : 0),
			'season_adjusted' => '1',
			'updated_ts' => (string) getNowAsTimestamp()
		);
		if ($rrow) {
			$db->queryUpdate($data, self::TABLE_RUNTIME, 'league_id = %d AND season_id = %d', array((int) $leagueId, (int) $seasonId));
		} else {
			$db->queryInsert($data, self::TABLE_RUNTIME);
		}
	}

    public static function getTeamMarketAnalytics(DbConnection $db,$teamId,?array $stockData=null,$fundamentalValue=0,$currentPrice=0,
        ?array $history=null,int $seasonStart=0): array {
        $stockData ??= self::getTeamStockData($db,(int)$teamId);
        $sharesTotal = $stockData ? (int)$stockData['shares_total'] : max(10000,(int)getConfig('stockmarket_shares_total'));
        $listed = (float)($stockData['listed_percent']??0);
        $cap = !empty($stockData['is_listed']) && $currentPrice>0 && $sharesTotal>0 ? (int)$currentPrice * $sharesTotal : null;
        $out = self::buildAnalyticsFromHistory($history??self::clubHistory($db,(int)$teamId),(int)$currentPrice,
            (int)($stockData['ipo_price']??0),$cap,(int)$fundamentalValue,$seasonStart);
        $pressure = min(100,(int)round($listed/49*100));
        return $out + ['shares_total'=>$sharesTotal,'listed_percent'=>$listed,'pressure_pct'=>$pressure,
            'pressure_label'=>self::pressureLabel($pressure),'board_trust_pct'=>$stockData ? (float)$stockData['board_trust_pct'] : null];
    }

    private static function buildAnalyticsFromHistory(array $history,int $price,int $ipoPrice,?int $marketCap,int $fundamental,int $seasonStart): array {
        $now = (int)getNowAsTimestamp();
        $ratio = $marketCap !== null && $fundamental > 0 ? $marketCap / $fundamental : null;
        return [
            'market_cap'=>$marketCap,'fundamental_value'=>$fundamental,
            'valuation_ratio'=>$ratio,'valuation_premium_pct'=>$ratio === null ? null : ($ratio-1)*100,
            'valuation'=>$ratio === null ? ['key'=>'','label'=>'Nicht verfügbar'] : self::describeValuation($ratio),
            'change_24h'=>StockMarketHistory::change($price,StockMarketHistory::baseline($history,$now-86400)),
            'change_7d'=>StockMarketHistory::change($price,StockMarketHistory::baseline($history,$now-7*86400)),
            'change_30d'=>StockMarketHistory::change($price,StockMarketHistory::baseline($history,$now-30*86400)),
            'change_season'=>StockMarketHistory::change($price,StockMarketHistory::baseline($history,$seasonStart-1)),
            'change_ipo'=>StockMarketHistory::change($price,$ipoPrice),
        ];
    }

	private static function describeValuation($ratio) {
		if ($ratio < 0.75) return array('key' => 'strong-under', 'label' => 'Stark unterbewertet');
		if ($ratio < 0.90) return array('key' => 'under', 'label' => 'Unterbewertet');
		if ($ratio <= 1.10) return array('key' => 'fair', 'label' => 'Fair bewertet');
		if ($ratio <= 1.35) return array('key' => 'over', 'label' => 'Überbewertet');
		if ($ratio <= 1.70) return array('key' => 'strong-over', 'label' => 'Stark überbewertet');
		return array('key' => 'bubble', 'label' => 'Spekulationsblase');
	}

	private static function pressureLabel($pressure) {
		if ($pressure >= 90) return 'Krise';
		if ($pressure >= 70) return 'Hoch';
		if ($pressure >= 50) return 'Erhöht';
		if ($pressure >= 25) return 'Moderat';
		return 'Niedrig';
	}

	public static function getMarketRankings(array $clubs, $limit = 8) {
		$rules = array(
			'capitalization' => array('label' => 'Höchste Marktkapitalisierung', 'field' => 'market_cap', 'direction' => -1),
			'winners' => array('label' => 'Größte Gewinner Saison', 'field' => 'change_season', 'direction' => -1),
			'losers' => array('label' => 'Größte Verlierer Saison', 'field' => 'change_season', 'direction' => 1),
			'freefloat' => array('label' => 'Höchster Streubesitz', 'field' => 'listed_percent', 'direction' => -1),
			'pressure' => array('label' => 'Höchste Aktionärsmacht', 'field' => 'pressure_pct', 'direction' => -1),
			'overvalued' => array('label' => 'Stärkste Überbewertung', 'field' => 'valuation_ratio', 'direction' => -1),
			'undervalued' => array('label' => 'Stärkste Unterbewertung', 'field' => 'valuation_ratio', 'direction' => 1)
		);
		$out = array();
		foreach ($rules as $key => $rule) {
            $field = $rule['field'];
            $rows = array_values(array_filter($clubs, static function($club) use ($field,$key) {
                $value = $club['analytics'][$field] ?? $club[$field] ?? null;
                if ($value === null) return false;
                return match($key) {
                    'losers' => $value < 0, 'winners' => $value > 0,
                    'overvalued' => $value > 1, 'undervalued' => $value < 1, default => true,
                };
            }));
			usort($rows, function($a, $b) use ($rule) {
				$fa = ($rule['field'] === 'listed_percent') ? (float) $a['listed_percent'] : (float) (isset($a['analytics'][$rule['field']]) ? $a['analytics'][$rule['field']] : (isset($a[$rule['field']]) ? $a[$rule['field']] : 0));
				$fb = ($rule['field'] === 'listed_percent') ? (float) $b['listed_percent'] : (float) (isset($b['analytics'][$rule['field']]) ? $b['analytics'][$rule['field']] : (isset($b[$rule['field']]) ? $b[$rule['field']] : 0));
				if ($fa == $fb) return 0;
				return ($fa < $fb ? -1 : 1) * $rule['direction'];
			});
			$out[$key] = array('label' => $rule['label'], 'rows' => array_slice($rows, 0, $limit));
		}
		return $out;
	}

	private static function describeHistoryReason($key, $meta) {
		$label = 'Kursanpassung';
		if ($key === 'auto_match') $label = 'Spielergebnis';
		elseif ($key === 'ipo') $label = 'Börsengang';
		elseif ($key === 'ipo_step') $label = 'Weitere Aktien platziert';
        elseif ($key === 'relisting') $label = 'Wiederzulassung';
		elseif ($key === 'buyback') $label = 'Aktienrückkauf';
		elseif ($key === 'season_rebase') $label = 'Saisonbewertung';
		elseif ($key === 'reset') $label = 'Kurskorrektur';
		elseif (strpos($key, 'transfer_buy') !== false) $label = 'Spieler verpflichtet';
		elseif (strpos($key, 'transfer_sell') !== false) $label = 'Spieler verkauft';
		elseif (strpos($key, 'event:') === 0) $label = 'Vereinsereignis';
		return array('label' => $label, 'detail' => trim($meta));
	}

	public static function applyTransferImpact(DbConnection $db, $buyerId, $sellerId, $playerId, $amount, $playerName = '') {
		$amount = max(0, (int) $amount);
		if ($amount < 1) return;
		$res = $db->querySelect('marktwert', 'spieler', 'id = %d', (int) $playerId, 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) $res->free();
		$marketValue = max(1, (int) ($row ? $row['marktwert'] : $amount));
		$ratio = $amount / (float) $marketValue;
		$buyerImpact = max(-5.0, min(5.0, 1.2 + min(2.8, $marketValue / 30000000.0) - max(0.0, ($ratio - 1.15) * 3.0)));
		$sellerImpact = max(-5.0, min(5.0, (($ratio - 1.0) * 4.0) - min(1.5, $marketValue / 80000000.0)));
		$name = trim((string) $playerName) !== '' ? (string) $playerName : 'Spieler';
		self::applyAdminEventImpact($db, (int) $buyerId, 'transfer_buy', $buyerImpact, 'Verpflichtung von ' . $name . ' für ' . number_format($amount, 0, ',', '.') . ' ' . getConfig('game_currency'));
		self::applyAdminEventImpact($db, (int) $sellerId, 'transfer_sell', $sellerImpact, 'Verkauf von ' . $name . ' für ' . number_format($amount, 0, ',', '.') . ' ' . getConfig('game_currency'));
	}

	private static function publishStockUpdate(DbConnection $db, $leagueId, $teamId, $teamName, $oldPrice, $newPrice, $changePct, $seasonId, $matchday) {
		$currency = (string) getConfig('game_currency');
		$actor = trim((string) getConfig('stockmarket_social_feed_actor_name'));
		if (!strlen($actor)) $actor = 'BoersenTicker';
		$text = $actor . ': ' . $teamName . ' '
			. (($changePct >= 0) ? 'steigt' : 'faellt')
			. ' auf ' . number_format((int) $newPrice, 0, ',', ' ') . ' ' . $currency
			. ' (' . (($changePct >= 0) ? '+' : '') . number_format($changePct, 2, ',', '.') . '%)';

		if ((int) getConfig('stockmarket_social_feed_enabled') === 1 && class_exists('SocialFeedDataService')) {
			SocialFeedDataService::createSystemPost($db, (int) $teamId, $text, null, null);
		}

		if ((int) getConfig('stockmarket_newsmagazine_enabled') === 1 && class_exists('NewsmagazineService')) {
			NewsmagazineService::ensureSchema($db);
			$r = $db->querySelect(
				'id',
				'newsmagazine_issue',
				'liga_id = %d AND saison_id = %d AND spieltag = %d ORDER BY id DESC',
				array((int) $leagueId, (int) $seasonId, (int) $matchday),
				1
			);
			$issue = $r ? $r->fetch_array() : null;
			if ($r) $r->free();
			if ($issue && (int) (isset($issue['id']) ? $issue['id'] : 0) > 0) {
				$title = 'Boersencheck: ' . $teamName . ' ' . (($changePct >= 0) ? 'im Plus' : 'unter Druck');
				$body = $teamName . ' verzeichnet nach dem Spieltag eine Kursbewegung von '
					. (($changePct >= 0) ? '+' : '') . number_format($changePct, 2, ',', '.') . '%. '
					. 'Neuer Kurs: ' . number_format((int) $newPrice, 0, ',', ' ') . ' ' . $currency . '.';
				$db->queryInsert(array(
					'issue_id' => (string) (int) $issue['id'],
					'category_key' => 'stock',
					'title' => $title,
					'body' => $body,
					'sort_order' => '99',
					'source_kind' => 'auto'
				), 'newsmagazine_article');
			}
		}
	}
}

?>
