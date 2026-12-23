<?php
/******************************************************
 * Fanshop: Lager, Preise, Produktion, Heimspiel-Verkauf
 ******************************************************/

class FanshopDataService {

	const CAT_SMALL = 1;
	const CAT_CLOTHING = 2;
	const CAT_PREMIUM = 3;

	public static function cfg($name, $default) {
		global $conf;
		return isset($conf[$name]) ? $conf[$name] : $default;
	}

	/**
	 * Finance bookings may be created by a job where the fanshop language bundle
	 * has not been loaded yet. Store a resolved label instead of ???message_key???.
	 */
	private static function ledgerSubject($messageKey) {
		if (class_exists('BankAccountDataService')) {
			return BankAccountDataService::resolveStatementSubject($messageKey);
		}
		$subject = trim((string) getMessage($messageKey));
		return (strpos($subject, '???') === 0) ? 'Fanshop' : $subject;
	}

	private static function ledgerSender() {
		$sender = trim((string) getMessage('fanshop_bank_sender'));
		return (strpos($sender, '???') === 0 || $sender === '') ? 'Fanshop' : $sender;
	}

	public static function ensureMasterDataSchema(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		static $done = false;
		if ($done) {
			return;
		}
		$done = true;
		if (!isset($db->connection) || !$db->connection) {
			return;
		}

		$db->connection->query("CREATE TABLE IF NOT EXISTS `fanshop_product_categories` (
			`id` INT AUTO_INCREMENT PRIMARY KEY,
			`name` VARCHAR(100) NOT NULL,
			`sort_order` INT DEFAULT 0,
			`is_active` TINYINT(1) DEFAULT 1,
			UNIQUE KEY `uniq_fanshop_product_category_name` (`name`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		$db->connection->query("CREATE TABLE IF NOT EXISTS `fanshop_products` (
			`id` INT AUTO_INCREMENT PRIMARY KEY,
			`category_id` INT NOT NULL,
			`name` VARCHAR(120) NOT NULL,
			`description` TEXT NULL,
			`image` VARCHAR(255) NULL,
			`unlock_fanshop_level` INT DEFAULT 1,
			`production_cost` DECIMAL(12,2) NOT NULL DEFAULT 0,
			`production_time_hours` DECIMAL(8,2) NOT NULL DEFAULT 0,
			`default_price` DECIMAL(12,2) NOT NULL DEFAULT 0,
			`min_price` DECIMAL(12,2) NOT NULL DEFAULT 0,
			`max_price` DECIMAL(12,2) NOT NULL DEFAULT 120,
			`base_popularity` INT DEFAULT 100,
			`saturation_loss_per_month` DECIMAL(5,2) DEFAULT 2.00,
			`storage_size` INT DEFAULT 1,
			`is_player_product` TINYINT(1) DEFAULT 0,
			`is_special_product` TINYINT(1) DEFAULT 0,
			`sort_order` INT DEFAULT 0,
			`is_active` TINYINT(1) DEFAULT 1,
			UNIQUE KEY `uniq_fanshop_product_name` (`name`),
			KEY `idx_fanshop_product_category` (`category_id`),
			KEY `idx_fanshop_product_unlock` (`unlock_fanshop_level`,`is_active`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		$db->connection->query("CREATE TABLE IF NOT EXISTS `club_fanshop_products` (
			`id` INT AUTO_INCREMENT PRIMARY KEY,
			`club_id` INT NOT NULL,
			`product_id` INT NOT NULL,
			`stock` INT DEFAULT 0,
			`price` DECIMAL(12,2) NOT NULL,
			`popularity` DECIMAL(5,2) DEFAULT 100,
			`produced_total` INT DEFAULT 0,
			`sold_total` INT DEFAULT 0,
			`revenue_total` DECIMAL(14,2) DEFAULT 0,
			`production_cost_total` DECIMAL(14,2) DEFAULT 0,
			`is_unlocked` TINYINT(1) DEFAULT 0,
			`is_active` TINYINT(1) DEFAULT 1,
			UNIQUE KEY `uniq_club_fanshop_product` (`club_id`,`product_id`),
			KEY `idx_club_fanshop_product_product` (`product_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		$db->connection->query("CREATE TABLE IF NOT EXISTS `fanshop_collections` (
			`id` INT AUTO_INCREMENT PRIMARY KEY,
			`name` VARCHAR(120) NOT NULL,
			`type` VARCHAR(50) NOT NULL,
			`unlock_fanshop_level` INT DEFAULT 1,
			`cost` DECIMAL(14,2) DEFAULT 0,
			`duration_days` INT DEFAULT 0,
			`popularity_reset` TINYINT(1) DEFAULT 0,
			`sales_bonus_percent` DECIMAL(5,2) DEFAULT 0,
			`affected_category_id` INT NULL,
			`is_active` TINYINT(1) DEFAULT 1,
			UNIQUE KEY `uniq_fanshop_collection_name` (`name`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		$db->connection->query("CREATE TABLE IF NOT EXISTS `fanshop_special_editions` (
			`id` INT AUTO_INCREMENT PRIMARY KEY,
			`name` VARCHAR(120) NOT NULL,
			`unlock_fanshop_level` INT DEFAULT 1,
			`cost` DECIMAL(14,2) DEFAULT 0,
			`product_name` VARCHAR(120) NOT NULL,
			`duration_days` INT DEFAULT 0,
			`demand_bonus_percent` DECIMAL(5,2) DEFAULT 0,
			`is_active` TINYINT(1) DEFAULT 1,
			UNIQUE KEY `uniq_fanshop_special_edition_name` (`name`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		$db->connection->query("CREATE TABLE IF NOT EXISTS `fanshop_player_presentation_templates` (
			`id` INT AUTO_INCREMENT PRIMARY KEY,
			`name` VARCHAR(120) NOT NULL,
			`unlock_fanshop_level` INT DEFAULT 5,
			`cost` DECIMAL(14,2) DEFAULT 250000,
			`popularity_bonus` DECIMAL(5,2) DEFAULT 10,
			`jersey_sales_bonus_percent` DECIMAL(5,2) DEFAULT 15,
			`duration_days` INT DEFAULT 14,
			`is_active` TINYINT(1) DEFAULT 1,
			UNIQUE KEY `uniq_fanshop_player_presentation_name` (`name`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		$db->connection->query("CREATE TABLE IF NOT EXISTS `fanshop_player_presentations` (
			`id` INT AUTO_INCREMENT PRIMARY KEY,
			`club_id` INT NOT NULL,
			`player_id` INT NOT NULL,
			`player_name` VARCHAR(160) NOT NULL,
			`cost` DECIMAL(14,2) DEFAULT 0,
			`popularity_bonus` DECIMAL(5,2) DEFAULT 0,
			`jersey_sales_bonus_percent` DECIMAL(5,2) DEFAULT 0,
			`starts_at` INT NOT NULL,
			`ends_at` INT NOT NULL,
			`created_at` INT NOT NULL,
			`is_active` TINYINT(1) DEFAULT 1,
			KEY `idx_fanshop_player_presentation_club` (`club_id`,`is_active`),
			KEY `idx_fanshop_player_presentation_player` (`player_id`,`ends_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		$db->connection->query("CREATE TABLE IF NOT EXISTS `club_fanshop_collections` (
			`id` INT AUTO_INCREMENT PRIMARY KEY,
			`club_id` INT NOT NULL,
			`collection_id` INT DEFAULT 0,
			`name` VARCHAR(120) NOT NULL,
			`cost` DECIMAL(14,2) DEFAULT 0,
			`sales_bonus_percent` DECIMAL(5,2) DEFAULT 0,
			`popularity_reset` TINYINT(1) DEFAULT 0,
			`starts_at` INT NOT NULL,
			`ends_at` INT NOT NULL,
			`created_at` INT NOT NULL,
			`is_active` TINYINT(1) DEFAULT 1,
			KEY `idx_club_fanshop_collection_club` (`club_id`,`is_active`,`ends_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		$db->connection->query("CREATE TABLE IF NOT EXISTS `club_fanshop_special_editions` (
			`id` INT AUTO_INCREMENT PRIMARY KEY,
			`club_id` INT NOT NULL,
			`special_edition_id` INT DEFAULT 0,
			`name` VARCHAR(120) NOT NULL,
			`product_name` VARCHAR(120) NOT NULL,
			`cost` DECIMAL(14,2) DEFAULT 0,
			`demand_bonus_percent` DECIMAL(5,2) DEFAULT 0,
			`starts_at` INT NOT NULL,
			`ends_at` INT NOT NULL,
			`created_at` INT NOT NULL,
			`is_active` TINYINT(1) DEFAULT 1,
			KEY `idx_club_fanshop_special_club` (`club_id`,`is_active`,`ends_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		$db->connection->query("CREATE TABLE IF NOT EXISTS `fanshop_automation_settings` (
			`club_id` INT NOT NULL,
			`target_stock_percent` INT DEFAULT 70,
			`price_strategy` VARCHAR(20) NOT NULL DEFAULT 'normal',
			`special_editions_mode` VARCHAR(20) NOT NULL DEFAULT 'suggest',
			`collection_auto_threshold` INT DEFAULT 70,
			`is_active` TINYINT(1) DEFAULT 1,
			`last_run_ts` INT DEFAULT 0,
			PRIMARY KEY (`club_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		self::seedMasterData($db);
	}

	private static function seedMasterData(DbConnection $db) {
		$categories = array(
			array('Kleinteile', 10), array('Fanartikel', 20), array('Kleidung', 30),
			array('Trikots', 40), array('Accessoires', 50), array('Boxen', 60),
			array('Premium', 70), array('Sonderedition', 80), array('Spielerartikel', 90)
		);
		foreach ($categories as $cat) {
			$db->connection->query("INSERT IGNORE INTO `fanshop_product_categories` (`name`,`sort_order`,`is_active`) VALUES ('" . $db->connection->real_escape_string($cat[0]) . "'," . (int) $cat[1] . ",1)");
		}

		$catIds = self::getCategoryIdMap($db);
		$products = array(
			array('Aufkleber Set', 'Kleinteile', 1, 1.00, 4, 3.00, 1, 4),
			array('Schlüsselband', 'Kleinteile', 1, 3.00, 6, 8.00, 1, 6),
			array('Fanschal', 'Fanartikel', 1, 5.00, 8, 20.00, 1, 8),
			array('Cap / Mütze', 'Kleidung', 2, 7.00, 10, 18.00, 1, 10),
			array('Fan-T-Shirt', 'Kleidung', 3, 9.00, 12, 25.00, 1, 12),
			array('Heimtrikot', 'Trikots', 5, 17.50, 16, 70.00, 1, 14),
			array('Auswärtstrikot', 'Trikots', 6, 17.50, 16, 70.00, 1, 16),
			array('Retro-Trikot', 'Trikots', 8, 22.00, 20, 80.00, 1, 18),
			array('Fanbox Standard', 'Boxen', 8, 20.00, 24, 45.00, 2, 20),
			array('Tasse', 'Accessoires', 9, 4.00, 8, 12.00, 1, 22),
			array('Sammlerpin', 'Accessoires', 10, 2.00, 6, 8.00, 1, 24),
			array('Fanbox Premium', 'Premium', 12, 35.00, 36, 90.00, 3, 26),
			array('Signiertes Trikot', 'Premium', 15, 35.00, 48, 120.00, 2, 28),
			array('Limitierter Schal', 'Premium', 15, 12.00, 24, 45.00, 1, 30),
			array('Jubiläumstrikot', 'Premium', 18, 30.00, 48, 100.00, 2, 32),
			array('Sammlerbox Deluxe', 'Premium', 20, 60.00, 72, 150.00, 4, 34)
		);
		foreach ($products as $p) {
			$catId = isset($catIds[$p[1]]) ? (int) $catIds[$p[1]] : 1;
			$min = max(1, round((float) $p[5] * 0.65, 2));
			$max = max($p[5], round((float) $p[5] * 1.75, 2));
			$sql = "INSERT IGNORE INTO `fanshop_products`
				(`category_id`,`name`,`description`,`image`,`unlock_fanshop_level`,`production_cost`,`production_time_hours`,`default_price`,`min_price`,`max_price`,`base_popularity`,`saturation_loss_per_month`,`storage_size`,`is_player_product`,`is_special_product`,`sort_order`,`is_active`)
				VALUES (" . $catId . ",'" . $db->connection->real_escape_string($p[0]) . "','',''," . (int) $p[2] . "," . (float) $p[3] . "," . (float) $p[4] . "," . (float) $p[5] . "," . (float) $min . "," . (float) $max . ",100,2.00," . (int) $p[6] . ",0,0," . (int) $p[7] . ",1)";
			$db->connection->query($sql);
		}

		$collections = array(
			array('Standardkollektion', 'Saison', 1, 0, 0, 0, 0, 0, null),
			array('Neue Saisonkollektion', 'Reset', 1, 250000, 0, 1, 0, 0, null),
			array('Retro-Kollektion', 'Aktion', 8, 500000, 30, 0, 15, 0, 'Trikots'),
			array('Kinderkollektion', 'Aktion', 3, 350000, 30, 0, 10, 0, 'Kleidung'),
			array('Stadt-Kollektion', 'Aktion', 5, 400000, 21, 0, 10, 0, null),
			array('Premium-Kollektion', 'Aktion', 12, 750000, 30, 0, 20, 0, 'Premium')
		);
		foreach ($collections as $c) {
			$affected = ($c[8] !== null && isset($catIds[$c[8]])) ? (int) $catIds[$c[8]] : 'NULL';
			$db->connection->query("INSERT IGNORE INTO `fanshop_collections`
				(`name`,`type`,`unlock_fanshop_level`,`cost`,`duration_days`,`popularity_reset`,`sales_bonus_percent`,`affected_category_id`,`is_active`)
				VALUES ('" . $db->connection->real_escape_string($c[0]) . "','" . $db->connection->real_escape_string($c[1]) . "'," . (int) $c[2] . "," . (float) $c[3] . "," . (int) $c[4] . "," . (int) $c[5] . "," . (float) $c[6] . "," . $affected . ",1)");
		}

		$editions = array(
			array('Derby-Shirt', 5, 250000, 'Derby-Shirt', 14, 20),
			array('Aufstiegsshirt', 6, 300000, 'Aufstiegsshirt', 21, 25),
			array('Pokalsieger-Shirt', 8, 500000, 'Pokalsieger-Shirt', 30, 30),
			array('Meistershirt', 10, 750000, 'Meistershirt', 30, 35),
			array('Europapokal-Shirt', 12, 900000, 'Europa-Shirt', 30, 35),
			array('Jubiläumsedition', 15, 1000000, 'Jubiläumsbox', 45, 40)
		);
		foreach ($editions as $e) {
			$db->connection->query("INSERT IGNORE INTO `fanshop_special_editions`
				(`name`,`unlock_fanshop_level`,`cost`,`product_name`,`duration_days`,`demand_bonus_percent`,`is_active`)
				VALUES ('" . $db->connection->real_escape_string($e[0]) . "'," . (int) $e[1] . "," . (float) $e[2] . ",'" . $db->connection->real_escape_string($e[3]) . "'," . (int) $e[4] . "," . (float) $e[5] . ",1)");
		}

		$db->connection->query("INSERT IGNORE INTO `fanshop_player_presentation_templates`
			(`name`,`unlock_fanshop_level`,`cost`,`popularity_bonus`,`jersey_sales_bonus_percent`,`duration_days`,`is_active`)
			VALUES ('Spieler präsentieren',5,250000,10,15,14,1)");
	}

	private static function getCategoryIdMap(DbConnection $db) {
		$map = array();
		$res = $db->querySelect('id,name', 'fanshop_product_categories', '1=1');
		while ($row = $res->fetch_array()) {
			$map[(string) $row['name']] = (int) $row['id'];
		}
		$res->free();
		return $map;
	}

	public static function getClubFanshopLevel(DbConnection $db, $teamId) {
		self::ensureMasterDataSchema($db);
		$level = 1;
		try {
			$now = getNowAsTimestamp();
			$result = $db->querySelect(
				'MAX(B.infra_level) AS level',
				'buildings_of_team AS T INNER JOIN stadiumbuilding AS B ON B.id = T.building_id',
				"T.team_id = %d AND (T.construction_deadline IS NULL OR T.construction_deadline <= %d) AND (LOWER(B.infra_area) = 'fanshop' OR LOWER(B.name) LIKE '%%fanshop%%' OR LOWER(B.name) LIKE '%%fan%%shop%%')",
				array((int) $teamId, $now),
				1
			);
			$row = $result->fetch_array();
			$result->free();
			if ($row && (int) $row['level'] > 0) {
				$level = (int) $row['level'];
			}
		} catch (\Throwable $e) {
		}
		return max(1, min(20, $level));
	}

	public static function getStorageCapacity(DbConnection $db, $teamId) {
		$level = self::getClubFanshopLevel($db, $teamId);
		$bonus = $level >= 20 ? 75 : ($level >= 15 ? 50 : ($level >= 10 ? 30 : ($level >= 5 ? 15 : 0)));
		return (int) round(10000 * (1 + ($bonus / 100)));
	}

	public static function getReservedStorage(DbConnection $db, $teamId) {
		$inventory = 0;
		$pending = 0;
		try {
			$res = $db->querySelect('COALESCE(SUM(quantity),0) AS quantity', 'fanshop_inventory', 'verein_id = %d', (int) $teamId, 1);
			$row = $res->fetch_array();
			$res->free();
			$inventory = (int) ($row['quantity'] ?? 0);
			$res = $db->querySelect('COALESCE(SUM(quantity),0) AS quantity', 'fanshop_production', 'verein_id = %d', (int) $teamId, 1);
			$row = $res->fetch_array();
			$res->free();
			$pending = (int) ($row['quantity'] ?? 0);
		} catch (\Throwable $e) {
			return PHP_INT_MAX;
		}
		return max(0, $inventory) + max(0, $pending);
	}

	/**
	 * Nach Spielende (nur Heim, kein neutraler Rasen): Verkauf buchen, Nachricht.
	 */
	public static function processAfterMatchIfEnabled(WebSoccer $websoccer, DbConnection $db, SimulationMatch $match) {
		if (!self::cfg('fanshop_enabled', '1')) {
			return;
		}
		$wsDebug = (defined('WS_JOB_DEBUG') && WS_JOB_DEBUG);
		if ($wsDebug) {
			echo "DEBUG: fanshop_start match_id=" . (int) $match->id . " foreign=" . (int) ($match->isAtForeignStadium ? 1 : 0) . " homeNat=" . (int) ($match->homeTeam->isNationalTeam ? 1 : 0) . "\n";
		}

		if (!$match->ticketSettlementInTransaction) self::processDueProductions($websoccer, $db);

		// Fanartikel gehören ausschließlich zu Pflichtspielen. Freundschaftsspiele
		// können Zuschauer haben, dürfen aber keinen Fanshop-Umsatz erzeugen.
		// Fällige Produktionen werden vorher trotzdem zuverlässig eingebucht.
		if ((string) $match->type === 'Freundschaft') {
			if ($wsDebug) {
				echo "DEBUG: fanshop_skip friendly_match\n";
			}
			return;
		}

		if ($match->isAtForeignStadium) {
			if ($wsDebug) {
				echo "DEBUG: fanshop_skip foreign_stadium\n";
			}
			return;
		}
		if ($match->homeTeam->isNationalTeam) {
			if ($wsDebug) {
				echo "DEBUG: fanshop_skip national_team\n";
			}
			return;
		}

		$homeTeamId = (int) $match->homeTeam->id;

		// Reserve matches should use the professional club's fanshop (inventory/prices/budget),
		// otherwise the reserve club would typically have 0 stock and no configured prices.
		$shopTeamId = $homeTeamId;
		try {
			$r = $db->querySelect('is_reserve,parent_club_id', 'verein', 'id = %d', $homeTeamId, 1);
			$club = $r->fetch_array();
			$r->free();
			if ($club && (int) ($club['is_reserve'] ?? 0) === 1 && (int) ($club['parent_club_id'] ?? 0) > 0) {
				$shopTeamId = (int) $club['parent_club_id'];
			}
		} catch (Exception $e) {
			$shopTeamId = $homeTeamId;
		}

		$campusReady=CampusFacilityOperations::ready($db);
		if (!$campusReady && !MerchandisingService::ready($db)) {
            self::sellMatchInventory($websoccer,$db,$match,$shopTeamId,$homeTeamId,$wsDebug);
            return;
        }
        $c=$db->connection;
        $inside=$match->ticketSettlementInTransaction;
        if ($inside) $c->query('SAVEPOINT campus_fanshop'); else $c->begin_transaction();
        try {
            CampusCenterService::lockClub($db,$shopTeamId);
            $cards=$campusReady ? CampusCenterEffects::operatingCards($db,$shopTeamId) : [];
			if (!$campusReady) self::sellMatchInventory($websoccer,$db,$match,$shopTeamId,$homeTeamId,$wsDebug,null,MerchandisingService::activeSeason($db,$shopTeamId));
            $facility=$cards['fanshop'] ?? [];
            if ($campusReady && (!$facility || $facility['operating'])) {
                $season=(int)(CampusCenterService::rows($db,"SELECT saison_id FROM spiel WHERE id=".(int)$match->id)[0]['saison_id'] ?? 0);
                $capacity=$facility && $facility['managed'] ? CampusFacilityOperations::facilityCapacity($facility) : 0;
                $matchId=(int)$match->id;
                $c->query("INSERT IGNORE INTO campus_facility_usage VALUES ($shopTeamId,$matchId,'fanshop',$season,0,$capacity)");
                if ($c->affected_rows===1) {
                    self::sellMatchInventory($websoccer,$db,$match,$shopTeamId,$homeTeamId,$wsDebug,$cards,$season);
                }
            }
            if ($inside) $c->query('RELEASE SAVEPOINT campus_fanshop'); else $c->commit();
        } catch (Throwable $error) {
            if ($inside) {
                $c->query('ROLLBACK TO SAVEPOINT campus_fanshop');
                $c->query('RELEASE SAVEPOINT campus_fanshop');
            } else $c->rollback();
            throw $error;
        }
    }

    private static function sellMatchInventory(WebSoccer $websoccer,DbConnection $db,SimulationMatch $match,int $shopTeamId,
        int $homeTeamId,bool $wsDebug,?array $campus=null,int $season=0): void {
        $facility=$campus['fanshop'] ?? [];
        $managed=!empty($facility['managed']);
        $sale=$campus!==null && DatabaseMigrationService::isMigrationApplied($db,'202611250002') ? TicketingService::settled($db,(int)$match->id) : null;
        $strategy=$facility['preferences']['strategy'] ?? 'balanced';
        $sortiment=$facility['preferences']['sortiment'] ?? 'general';
        $unitsSold=0;
        $capacity=$managed ? CampusFacilityOperations::facilityCapacity($facility) : PHP_INT_MAX;
        $campusDemand=$managed ? min(0.05,CampusFacilityOperations::effect($campus,'demand',CampusFacilityOperations::synergies($db),'fanshop')) : 0.0;
        $result = $db->querySelect('zuschauer', 'spiel', 'id = %d', $match->id);
		$row = $result->fetch_array();
		$result->free();
		$zuschauer = isset($row['zuschauer']) ? (int) $row['zuschauer'] : 0;
		if ($wsDebug) {
			echo "DEBUG: fanshop_match homeTeamId=" . $homeTeamId . " shopTeamId=" . $shopTeamId . " zuschauer_db=" . $zuschauer . "\n";
		}

		// Determine manager user_id for this fanshop.
		// Note: Some installations store `fanbeliebtheit` on `user`, not on `verein`.
		$result = $db->querySelect(
			'CASE ' .
				'WHEN C.is_reserve = 1 THEN COALESCE(P.user_id_actual, P.user_id, C.user_id_actual, C.user_id) ' .
				'ELSE COALESCE(C.user_id_actual, C.user_id) ' .
			'END AS user_id',
			'verein AS C LEFT JOIN verein AS P ON P.id = C.parent_club_id',
			'C.id = %d',
			$shopTeamId,
			1
		);
		$teamRow = $result->fetch_array();
		$result->free();
		$userId = (int) ($teamRow['user_id'] ?? 0);
		if (!$teamRow || ($userId < 1 && !MerchandisingService::ready($db))) {
			if ($wsDebug) {
				echo "DEBUG: fanshop_skip no_user teamRow=" . (is_array($teamRow) ? '1' : '0') . " user_id=" . (string) ($teamRow['user_id'] ?? '') . "\n";
			}
			return;
		}

		// Load fan popularity (default 50) from user table for this manager.
		$fanBel = 50;
		try {
			$fbRes = $db->querySelect('fanbeliebtheit', 'user', 'id = %d', $userId, 1);
			$fbRow = $fbRes->fetch_array();
			$fbRes->free();
			if ($fbRow && isset($fbRow['fanbeliebtheit'])) {
				$fanBel = (int) $fbRow['fanbeliebtheit'];
			}
		} catch (\Throwable $e) {
			$fanBel = 50;
		}
		$fanBel = max(1, min(100, (int) $fanBel));
		if ($wsDebug) {
			echo "DEBUG: fanshop_team userId=" . $userId . " fanBel=" . $fanBel . "\n";
		}

		// Some match types/environments may not store `zuschauer` (NULL/0).
		// Use a reasonable fallback based on stadium capacity and fan popularity, so fanshop still works.
		if ($zuschauer <= 0 && ($campus!==null || MerchandisingService::ready($db))) return;
		if ($zuschauer <= 0) {
			try {
				$capRes = $db->querySelect(
					'COALESCE(S.p_steh,0)+COALESCE(S.p_sitz,0)+COALESCE(S.p_haupt_steh,0)+COALESCE(S.p_haupt_sitz,0)+COALESCE(S.p_vip,0) AS cap',
					'verein AS V INNER JOIN stadion AS S ON S.id = V.stadion_id',
					'V.id = %d',
					(int) $homeTeamId,
					1
				);
				$capRow = $capRes->fetch_array();
				$capRes->free();
				$cap = (int) ($capRow['cap'] ?? 0);
				if ($cap < 500) {
					$cap = 5000;
				}
				$fill = 0.30 + ($fanBel / 200.0); // 0.305 .. 0.80
				$zuschauer = max(500, (int) floor($cap * $fill));
			} catch (Exception $e) {
				$zuschauer = 2000;
			}
			if ($wsDebug) {
				echo "DEBUG: fanshop_zuschauer_fallback zuschauer=" . $zuschauer . "\n";
			}
		}

		$products = self::getActiveProducts($db, self::getClubFanshopLevel($db, $shopTeamId));
		if (!count($products)) {
			if ($wsDebug) {
				echo "DEBUG: fanshop_skip no_products\n";
			}
			return;
		}
		if ($wsDebug) {
			echo "DEBUG: fanshop_products count=" . count($products) . "\n";
		}

		self::ensureClubRows($websoccer, $db, $shopTeamId, $products);

		$homeGoals = $match->homeTeam->getGoals();
		$guestGoals = $match->guestTeam->getGoals();
		if ($homeGoals > $guestGoals) {
			$resultFactor = (float) self::cfg('fanshop_result_win_factor', '112') / 100;
		} elseif ($homeGoals == $guestGoals) {
			$resultFactor = (float) self::cfg('fanshop_result_draw_factor', '100') / 100;
		} else {
			$resultFactor = (float) self::cfg('fanshop_result_loss_factor', '88') / 100;
		}

		$attractiveness = 1.0;
		if (strlen((string) $match->cupName)) {
			$attractiveness = (float) self::cfg('fanshop_cup_bonus_factor', '108') / 100;
		}

		$homeFanShare = (float) self::cfg('fanshop_home_fan_share', '62') / 100;
		$homeFans = max(1, (int) floor($zuschauer * $homeFanShare));
        if ($sale) {
            $guest=(int)($sale['by_sector']['guest'] ?? 0);
            $guestWeight=match($sortiment) {'visitors'=>0.80,'local'=>0.08,default=>0.35};
            $homeFans=max(0,(int)floor($zuschauer-$guest+$guest*$guestWeight));
        }
        if ($managed) $capacity=min($capacity,(int)floor($homeFans*($facility['completed']['demand']/10000)*(1+$campusDemand)
            *match($strategy) {'friendly'=>1.14,'premium'=>0.79,default=>1.0}));
		if ($wsDebug) {
			echo "DEBUG: fanshop_fans homeFans=" . $homeFans . " resultFactor=" . $resultFactor . " attractiveness=" . $attractiveness . "\n";
		}

		$minP = (int) self::cfg('fanshop_min_price', '1');
		$maxP = (int) self::cfg('fanshop_max_price', '120');
		$lowThreshold = (int) self::cfg('fanshop_low_stock_threshold', '5');

		$totalRevenue = 0;
		$salesLines = array();
		$demandContext = self::getCommercialDemandContext($websoccer, $db, $shopTeamId);

		if (MerchandisingService::ready($db)) {
			$matchId=(int)$match->id;
			if ($homeTeamId!==$shopTeamId || !$season) $season=MerchandisingService::activeSeason($db,$shopTeamId) ?: $season;
			[$totalRevenue,$unitsSold,$salesLines]=MerchandisingService::sale($websoccer,$db,$shopTeamId,'match',$matchId,$season,
				getNowAsTimestamp(),$homeFans,$capacity,$attractiveness*$resultFactor,$demandContext,$strategy,$sortiment);
			if ($campus!==null && $unitsSold>0) $db->connection->query("UPDATE campus_facility_usage SET used=$unitsSold WHERE club_id=$shopTeamId AND match_id=$matchId AND type='fanshop'");
			if ($userId>0 && $salesLines) {
				try {
					self::sendMatchReportMessage($websoccer,$db,$userId,$salesLines,$totalRevenue,
						self::getLowStockProducts($db,$shopTeamId,$products,$lowThreshold),$match->homeTeam->name,$shopTeamId);
				} catch (Throwable $error) {
					error_log('Fanshop-Spielbericht: '.$error->getMessage());
				}
			}
			return;
		}
		$debugShown = 0;
		foreach ($products as $p) {
            if ($unitsSold>=$capacity) break;
			$pid = (int) $p['id'];
			$inv = self::getInventory($db, $shopTeamId, $pid);
			if ($wsDebug && $debugShown < 5) {
				echo "DEBUG: fanshop_item pid=" . $pid . " name=" . (string) ($p['name'] ?? '') . " inv=" . (int) $inv . "\n";
			}
			if ($inv <= 0) {
				continue;
			}

			$price = self::getPrice($db, $shopTeamId, $pid, $p);
			$price = max($minP, min($maxP, (int)round($price*match($strategy) {'friendly'=>0.83,'premium'=>1.25,default=>1.0})));
			if ($price < 1) {
				continue;
			}

			$catMul = self::categoryDemandMultiplier((int) $p['category']);
			$pop = max(5, min(100, (int) $p['popularity'])) / 100;
			$elasticity = self::priceElasticity($price, $minP, $maxP);
			$tg = self::targetGroupFactor($p['target_group']);

			$fanFactor = $fanBel / 100;
			$raw = $homeFans * $fanFactor * $attractiveness * $resultFactor * $catMul * $pop * $elasticity * $tg;
			$raw *= (float) $demandContext['total_factor'];
            if ($managed && $sortiment!=='general') {
                $preferred=$sortiment==='local' ? self::CAT_CLOTHING : self::CAT_SMALL;
                $raw*=((int)$p['category']===$preferred) ? 1.15 : 0.90;
            }
			$raw *= 1 + ((float) $demandContext['collection_bonus_pct'] / 100);
			$raw *= 1 + ((float) $demandContext['special_edition_bonus_pct'] / 100);
			if ((int) $p['category'] === self::CAT_CLOTHING) {
				$raw *= 1 + ((float) $demandContext['player_jersey_bonus_pct'] / 100);
			}
			if (class_exists('StaffsDataService')) {
				$raw *= (1 + (StaffsDataService::getFanshopRevenueBonusPct($websoccer, $db, $shopTeamId) / 100));
			}

			$variance = 0.88 + (mt_rand(0, 24) / 100);
			$units = (int) floor($raw * $variance / max(8, (int) ($price / 3)));
			$units = max(0, min($inv, $units, $capacity-$unitsSold));

			if ($wsDebug && $debugShown < 5) {
				echo "DEBUG: fanshop_calc pid=" . $pid . " price=" . (int) $price . " raw=" . (int) $raw . " units=" . (int) $units . "\n";
				$debugShown++;
			}

			if ($units <= 0) {
				continue;
			}

			$revenue = $units * $price;
			$totalRevenue += $revenue;
            $unitsSold+=$units;

			$newQty = $inv - $units;
			$db->queryUpdate(array('quantity' => $newQty), 'fanshop_inventory', 'verein_id = %d AND product_id = %d', array($shopTeamId, $pid));
			self::recordClubProductSale($db, $shopTeamId, $pid, $newQty, $units, $revenue);

			$salesLines[] = array(
				'name' => $p['name'],
				'product_id' => $pid,
				'image' => (string)($p['image'] ?? ''),
				'units' => $units,
				'price' => $price,
				'revenue' => $revenue,
				'remaining' => $newQty
			);
		}

        if ($campus!==null) {
            $matchId=(int)$match->id;
            $db->connection->query("UPDATE campus_facility_usage SET used=$unitsSold WHERE club_id=$shopTeamId AND match_id=$matchId AND type='fanshop'");
            if ($totalRevenue) BankAccountDataService::bookCredit($websoccer,$db,$shopTeamId,$totalRevenue,
                'fanshop_revenue_subject','Fanshop',['source_system'=>'campus','season_id'=>$season,
                'reference_type'=>'campus_building','reference_id'=>(int)($facility['completed']['id'] ?? 0),
                'idempotency_key'=>"campus:fanshop:$shopTeamId:$matchId"],true);
        } elseif ($totalRevenue) {
            BankAccountDataService::creditAmount($websoccer,$db,$shopTeamId,$totalRevenue,self::ledgerSubject('fanshop_revenue_subject'),self::ledgerSender());
        }

		$lowStock = self::getLowStockProducts($db, $shopTeamId, $products, $lowThreshold);

		$teamName = strlen((string) $match->homeTeam->name) ? $match->homeTeam->name : getMessage('fanshop_team_fallback');
		if ($wsDebug) {
			echo "DEBUG: fanshop_result revenue=" . (int) $totalRevenue . " salesLines=" . count($salesLines) . " lowStock=" . (int) count($lowStock) . "\n";
		}
		try {
			self::sendMatchReportMessage($websoccer, $db, $userId, $salesLines, $totalRevenue, $lowStock, $teamName, $shopTeamId);
			if ($wsDebug) {
				echo "DEBUG: fanshop_message_sent userId=" . (int) $userId . "\n";
			}
		} catch (\Throwable $e) {
			if ($wsDebug) {
				echo "DEBUG: fanshop_message_error=" . (string) $e->getMessage() . "\n";
			}
		}
	}

	/**
	 * Gemeinsames, lesbares Nachfragesignal aus Fanökosystem, Saisonphase und
	 * bereits vorhandenen Fanshop-Aktionen. Es ersetzt keine Fachlogik, sondern
	 * verbindet deren Ergebnisse für Verkauf und Oberfläche.
	 */
	public static function getCommercialDemandContext(WebSoccer $websoccer, DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		$fanMood = 70;
		$fansTotal = 0;
		$segmentFactor = 1.0;
		if (class_exists('FanEcosystemService')) {
			try {
				$profile = FanEcosystemService::getProfileForClub($websoccer, $db, $teamId);
				if (is_array($profile)) {
					$fanMood = max(15, min(100, (int) ($profile['fan_mood'] ?? 70)));
					$fansTotal = max(0, (int) ($profile['fans_total'] ?? 0));
					$types = isset($profile['types']) && is_array($profile['types']) ? $profile['types'] : array();
					$corePct = (float) ($types['core']['pct'] ?? 0) + (float) ($types['hardcore']['pct'] ?? 0);
					$familyPct = (float) ($types['family']['pct'] ?? 0);
					$successPct = (float) ($types['fairweather']['pct'] ?? 0);
					$segmentFactor = max(0.88, min(1.18, 0.86 + (($corePct * 0.18 + $familyPct * 0.10 + $successPct * 0.13) / 100)));
				}
			} catch (\Throwable $e) {
			}
		}

		$matchday = 0;
		try {
			$matchday = (int) MatchesDataService::getMatchdayNumberOfTeam($websoccer, $db, $teamId);
		} catch (\Throwable $e) {
		}
		$seasonFactor = $matchday <= 3 ? 1.10 : ($matchday >= 28 ? 1.08 : 1.0);
		$moodFactor = max(0.78, min(1.22, 0.78 + ($fanMood / 230)));
		$fanbaseFactor = $fansTotal > 0 ? max(0.92, min(1.12, 0.94 + (log10(max(1000, $fansTotal)) - 3) * 0.06)) : 1.0;

		$fanbaseFactor *= 1 + max(FanCenterService::marketBonus($db,$teamId,'merch'),ClubManagementService::peak($db,$teamId,'shop')/100);
		$promotion = self::getCollectionState($db, $teamId);
		$collectionBonus = (float) ($promotion['active_collection']['sales_bonus_percent'] ?? 0);
		$specialBonus = (float) ($promotion['active_special']['demand_bonus_percent'] ?? 0);
		$playerBonus = 0.0;
		$newSigningBonus = 0.0;
		try {
			$res = $db->querySelect(
				'MAX(jersey_sales_bonus_percent) AS bonus',
				'fanshop_player_presentations',
				'club_id = %d AND is_active = 1 AND ends_at > %d',
				array($teamId, (int) getNowAsTimestamp()),
				1
			);
			$row = $res->fetch_array();
			$res->free();
			$playerBonus = max(0, (float) ($row['bonus'] ?? 0));
		} catch (\Throwable $e) {
		}
		try {
			$cutoff = (int) getNowAsTimestamp() - (14 * 86400);
			$res = $db->querySelect('COUNT(*) AS hits', 'transfer', 'buyer_club_id = %d AND datum > %d AND COALESCE(reversed_at,0)=0', array($teamId, $cutoff), 1);
			$row = $res->fetch_array();
			$res->free();
			$newSigningBonus = min(15.0, max(0, (int) ($row['hits'] ?? 0)) * 5.0);
		} catch (\Throwable $e) {
		}

		return array(
			'fan_mood' => $fanMood,
			'fans_total' => $fansTotal,
			'matchday' => $matchday,
			'mood_factor' => $moodFactor,
			'fanbase_factor' => $fanbaseFactor,
			'segment_factor' => $segmentFactor,
			'season_factor' => $seasonFactor,
			'total_factor' => $moodFactor * $fanbaseFactor * $segmentFactor * $seasonFactor * (1 + ($newSigningBonus / 100)),
			'collection_bonus_pct' => $collectionBonus,
			'special_edition_bonus_pct' => $specialBonus,
			'player_jersey_bonus_pct' => $playerBonus,
			'new_signing_bonus_pct' => $newSigningBonus
		);
	}

	public static function processDueProductions(WebSoccer $websoccer, DbConnection $db) {
		if (!self::cfg('fanshop_enabled', '1')) {
			return;
		}
		$now = getNowAsTimestamp();
		$columns = array('id', 'verein_id', 'product_id', 'quantity', 'cost_total');
		$from = 'fanshop_production';
		$where = 'completes_at <= %d';
		$result = $db->querySelect($columns, $from, $where, $now);
		$rows = array();
		while ($r = $result->fetch_array()) {
			$rows[] = $r;
		}
		$result->free();

		foreach ($rows as $r) {
			if (MerchandisingService::ready($db)) {
				self::receiveProduction($websoccer,$db,(int)$r['id'],(int)$r['verein_id'],$now);
				continue;
			}
			$vid = (int) $r['verein_id'];
			$pid = (int) $r['product_id'];
			$q = (int) $r['quantity'];
			// Upsert: falls die Inventory-Zeile für (verein_id, product_id) noch nicht existiert,
			// wird sonst nur ein UPDATE mit 0 betroffenen Zeilen ausgeführt (kein Bestand trotz Fertigproduktion).
			$invResult = $db->querySelect(
				'quantity',
				'fanshop_inventory',
				'verein_id = %d AND product_id = %d',
				array($vid, $pid),
				1
			);
			$invRow = $invResult->fetch_array();
			$invResult->free();

			if ($invRow) {
				$inv = (int) $invRow['quantity'];
				$db->queryUpdate(
					array('quantity' => $inv + $q),
					'fanshop_inventory',
					'verein_id = %d AND product_id = %d',
					array($vid, $pid)
				);
			} else {
				$db->queryInsert(
					array(
						'verein_id' => $vid,
						'product_id' => $pid,
						'quantity' => $q,
					),
					'fanshop_inventory'
				);
			}
			self::recordClubProductProduction($db, $vid, $pid, ($invRow ? ((int) $invRow['quantity'] + $q) : $q), $q, (float) $r['cost_total']);

			$db->queryDelete('fanshop_production', 'id = %d', (int) $r['id']);
		}
	}

	private static function receiveProduction(WebSoccer $env,DbConnection $db,int $id,int $club,int $now): void {
		$db->connection->begin_transaction();
		try {
			CampusCenterService::lockClub($db,$club);
			$order=MerchandisingService::rows($db,"SELECT product_id,quantity,cost_total FROM fanshop_production WHERE id=$id AND verein_id=$club AND completes_at<=$now FOR UPDATE")[0]??null;
			if ($order) {
				$product=(int)$order['product_id'];
				$quantity=max(0,(int)$order['quantity']);
				$cost=max(0,(int)$order['cost_total']);
				if (ClubManagementService::ready($db)) ClubShopSales::snapshotPriorStock($db,$club,MerchandisingService::activeSeason($db,$club));
				$sold=ClubShopSales::fulfill($env,$db,$club,$id,$product,$quantity,$cost,$now);
				$freeStock=$quantity-$sold;
				$cents=$cost*100-(int)round($cost*100*$sold/max(1,$quantity));
				$db->connection->query("INSERT INTO fanshop_inventory (verein_id,product_id,quantity,value_cents)
					VALUES ($club,$product,$freeStock,$cents) ON DUPLICATE KEY UPDATE
					quantity=quantity+$freeStock,value_cents=COALESCE(value_cents,0)+$cents");
				self::recordClubProductProduction($db,$club,$product,self::getInventory($db,$club,$product),$quantity,$cost);
				ClubShopSales::outfitterDelivery($env,$db,$club,$product,$quantity);
				if (ClubManagementService::ready($db)) {
					ClubShopSales::receivePlayerStock($db,$id,$club,$product,$freeStock,$cents);
					$name=ClubManagementService::query($db,'SELECT name FROM fanshop_products WHERE id=?',[$product])[0]['name']??'Fanshop-Artikel';
					$details=json_encode(['product'=>$name,'stored'=>$freeStock,'sold'=>$sold],JSON_THROW_ON_ERROR);
					ClubManagementService::query($db,'INSERT IGNORE INTO club_management_event VALUES (?,?,?,?,?,?)',
						[$club,"production:$id",'production_done',$now,$now,$details]);
				}
				$db->connection->query("DELETE FROM fanshop_production WHERE id=$id");
			}
			$db->connection->commit();
		} catch (Throwable $error) {
			$db->connection->rollback();
			throw $error;
		}
	}

	public static function getActiveProducts(DbConnection $db, $fanshopLevel = null, int $club = 0, bool $sellThrough = false) {
		self::ensureMasterDataSchema($db);
		if (MerchandisingService::ready($db) || self::masterProductsAvailable($db)) {
			return self::getActiveMasterProducts($db, $fanshopLevel,$club,$sellThrough);
		}
		$columns = array('id', 'name', 'category', 'production_cost', 'production_hours', 'popularity', 'target_group');
		$result = $db->querySelect($columns, 'fanshop_product', '1=1 ORDER BY sort_order ASC, id ASC');
		$list = array();
		while ($row = $result->fetch_array()) {
			$list[] = $row;
		}
		$result->free();
		return $list;
	}

	private static function masterProductsAvailable(DbConnection $db) {
		try {
			$res = $db->querySelect('COUNT(*) AS hits', 'fanshop_products', 'is_active = 1', null, 1);
			$row = $res->fetch_array();
			$res->free();
			return $row && (int) $row['hits'] > 0;
		} catch (\Throwable $e) {
			return false;
		}
	}

	private static function getActiveMasterProducts(DbConnection $db, $fanshopLevel, int $club, bool $sellThrough) {
		$where = 'P.is_active = 1 AND C.is_active = 1';
		if (MerchandisingService::ready($db)) {
			$now=getNowAsTimestamp();
			$where.=" AND (P.is_special_product=0";
			if ($club>0) {
				$where.=" OR EXISTS(SELECT 1 FROM club_fanshop_special_editions E
					WHERE E.club_id=$club AND E.product_name=P.name AND E.is_active=1 AND E.starts_at<=$now AND E.ends_at>$now)";
				if ($sellThrough) $where.=" OR EXISTS(SELECT 1 FROM fanshop_inventory I WHERE I.verein_id=$club AND I.product_id=P.id AND I.quantity>0)";
			}
			$where.=')';
		}
		$params = null;
		if ($fanshopLevel !== null) {
			$where .= ' AND P.unlock_fanshop_level <= %d';
			$params = max(1, min(20, (int) $fanshopLevel));
		}
		$where .= ' ORDER BY P.sort_order ASC, P.id ASC';
		$columns = array(
			'P.id' => 'id',
			'P.name' => 'name',
			'P.description' => 'description',
			'P.image' => 'image',
			'P.category_id' => 'category_id',
			'C.name' => 'category_name',
			'P.unlock_fanshop_level' => 'unlock_fanshop_level',
			'P.production_cost' => 'production_cost_raw',
			'P.production_time_hours' => 'production_time_hours',
			'P.default_price' => 'default_price',
			'P.min_price' => 'min_price',
			'P.max_price' => 'max_price',
			'P.base_popularity' => 'popularity',
			'P.saturation_loss_per_month' => 'saturation_loss_per_month',
			'P.storage_size' => 'storage_size',
			'P.is_player_product' => 'is_player_product',
			'P.is_special_product' => 'is_special_product'
		);
		$result = $db->querySelect($columns, 'fanshop_products AS P INNER JOIN fanshop_product_categories AS C ON C.id = P.category_id', $where, $params);
		$list = array();
		while ($row = $result->fetch_array()) {
			$row['category'] = self::legacyCategoryFromName((string) ($row['category_name'] ?? ''));
			$row['production_cost'] = (float) $row['production_cost_raw'];
			$row['production_hours'] = max(1, (int) ceil((float) $row['production_time_hours']));
			$row['target_group'] = self::targetGroupFromCategoryName((string) ($row['category_name'] ?? ''));
			$list[] = $row;
		}
		$result->free();
		return $list;
	}

	private static function legacyCategoryFromName($name) {
		$n = strtolower((string) $name);
		if (strpos($n, 'premium') !== false || strpos($n, 'sonder') !== false || strpos($n, 'spieler') !== false) {
			return self::CAT_PREMIUM;
		}
		if (strpos($n, 'kleidung') !== false || strpos($n, 'trikot') !== false || strpos($n, 'box') !== false) {
			return self::CAT_CLOTHING;
		}
		return self::CAT_SMALL;
	}

	private static function targetGroupFromCategoryName($name) {
		$n = strtolower((string) $name);
		if (strpos($n, 'premium') !== false || strpos($n, 'box') !== false || strpos($n, 'sonder') !== false) {
			return 'sammler';
		}
		if (strpos($n, 'trikot') !== false || strpos($n, 'fanartikel') !== false) {
			return 'ultras';
		}
		return 'casual';
	}

	public static function ensureClubRows(WebSoccer $websoccer, DbConnection $db, $teamId, $products) {
		self::ensureMasterDataSchema($db);
		$level = self::getClubFanshopLevel($db, $teamId);
		$allProducts = self::masterProductsAvailable($db) ? self::getActiveProducts($db,null,(int)$teamId,true) : $products;
		foreach ($allProducts as $p) {
			$pid = (int) $p['id'];
			$isUnlocked = ((int) ($p['unlock_fanshop_level'] ?? 1) <= $level) ? 1 : 0;
			$ex = $db->querySelect('verein_id', 'fanshop_inventory', 'verein_id = %d AND product_id = %d', array($teamId, $pid));
			$row = $ex->fetch_array();
			$ex->free();
			if (!$row) {
				$db->queryInsert(array(
					'verein_id' => $teamId,
					'product_id' => $pid,
					'quantity' => 0
				), 'fanshop_inventory');

				$defPrice = self::suggestPrice($p);
				$db->queryInsert(array(
					'verein_id' => $teamId,
					'product_id' => $pid,
					'price' => $defPrice
				), 'fanshop_price');
			}
			self::ensureClubMasterProductRow($db, $teamId, $p, $isUnlocked);
		}
	}

	public static function applyClubProductState(DbConnection $db, $teamId, $products) {
		self::ensureMasterDataSchema($db);
		$teamId = (int) $teamId;
		if ($teamId < 1 || !count($products)) {
			return $products;
		}

		$state = array();
		try {
			$columns='product_id,popularity,stock,price,is_unlocked,is_active';
			if (MerchandisingService::ready($db)) $columns.=',popularity_since';
			$res = $db->querySelect($columns, 'club_fanshop_products', 'club_id = %d', $teamId);
			while ($row = $res->fetch_array()) {
				$state[(int) $row['product_id']] = $row;
			}
			$res->free();
		} catch (\Throwable $e) {
			return $products;
		}

		foreach ($products as &$product) {
			$pid = (int) $product['id'];
			if (!isset($state[$pid])) {
				continue;
			}
			$product['listed']=!empty($state[$pid]['is_active']);
			$since=(int)($state[$pid]['popularity_since']??0);
			$months=$since ? max(0,(getNowAsTimestamp()-$since)/2592000) : 0;
			$loss=min(65,$months*(float)($product['saturation_loss_per_month']??2));
			$product['popularity']=max(10,min(100,(int)round((float)$state[$pid]['popularity']-$loss)));
		}
		unset($product);
		return $products;
	}

	private static function ensureClubMasterProductRow(DbConnection $db, $teamId, $product, $isUnlocked) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db) && !MerchandisingService::ready($db)) return;
		if (MerchandisingService::ready($db)) {
			$club=(int)$teamId;
			$id=(int)$product['id'];
			$now=getNowAsTimestamp();
			$unlocked=(int)$isUnlocked;
			$popularity=(int)$product['popularity'];
			$price=(int)self::suggestPrice($product);
			$db->connection->query("INSERT IGNORE INTO club_fanshop_products(club_id,product_id,stock,price,popularity,is_unlocked,is_active,popularity_since)
				SELECT $club,$id,COALESCE((SELECT quantity FROM fanshop_inventory WHERE verein_id=$club AND product_id=$id),0),$price,$popularity,$unlocked,1,$now");
			return;
		}
		try {
			$productId = (int) $product['id'];
			$res = $db->querySelect('id,price,is_unlocked', 'club_fanshop_products', 'club_id = %d AND product_id = %d', array($teamId, $productId), 1);
			$row = $res->fetch_array();
			$res->free();
			if ($row) {
				if ((int) $isUnlocked > (int) ($row['is_unlocked'] ?? 0)) {
					$db->queryUpdate(array('is_unlocked' => 1, 'is_active' => 1), 'club_fanshop_products', 'id = %d', (int) $row['id']);
				}
				return;
			}
			$db->queryInsert(array(
				'club_id' => (int) $teamId,
				'product_id' => $productId,
				'stock' => 0,
				'price' => self::suggestPrice($product),
				'popularity' => 100,
				'produced_total' => 0,
				'sold_total' => 0,
				'revenue_total' => 0,
				'production_cost_total' => 0,
				'is_unlocked' => (int) $isUnlocked,
				'is_active' => 1
			), 'club_fanshop_products');
		} catch (\Throwable $e) {
		}
	}

	public static function suggestPrice($product) {
		$minP = (int) self::cfg('fanshop_min_price', '1');
		$maxP = (int) self::cfg('fanshop_max_price', '120');
		if (isset($product['default_price']) && (float) $product['default_price'] > 0) {
			return max((int)ceil($product['min_price']??$minP), min((int)floor($product['max_price']??$maxP), (int) round((float) $product['default_price'])));
		}
		$base = (int) $product['production_cost'];
		$suggested = (int) round($base * 1.45 / 10) * 10;
		return max($minP, min($maxP, max($minP, $suggested)));
	}

	public static function getInventory(DbConnection $db, $teamId, $productId) {
		$result = $db->querySelect('quantity', 'fanshop_inventory', 'verein_id = %d AND product_id = %d', array($teamId, $productId));
		$row = $result->fetch_array();
		$result->free();
		return $row ? (int) $row['quantity'] : 0;
	}

	public static function getPrice(DbConnection $db, $teamId, $productId, $product) {
		$result = $db->querySelect('price', 'fanshop_price', 'verein_id = %d AND product_id = %d', array($teamId, $productId));
		$row = $result->fetch_array();
		$result->free();
		if ($row) {
			return (int) $row['price'];
		}
		return self::suggestPrice($product);
	}

	public static function getClubPrices(DbConnection $db, $teamId, $products) {
		$map = array();
		foreach ($products as $p) {
			$map[$p['id']] = self::getPrice($db, $teamId, (int) $p['id'], $p);
		}
		return $map;
	}

	public static function getClubInventory(DbConnection $db, $teamId, $products) {
		$map = array();
		foreach ($products as $p) {
			$map[$p['id']] = self::getInventory($db, $teamId, $p['id']);
		}
		return $map;
	}

	public static function getPendingProductions(DbConnection $db, $teamId) {
		self::ensureMasterDataSchema($db);
		$columns = array(
				'P.id' => 'id',
				'P.product_id' => 'product_id',
				"COALESCE(Pr.name, CONCAT('Artikel ', P.product_id))" => 'name',
				'P.quantity' => 'quantity',
				'P.cost_total' => 'cost_total',
				'P.created_at' => 'created_at',
				'P.completes_at' => 'completes_at');
		$from = self::masterProductsAvailable($db)
			? 'fanshop_production AS P LEFT JOIN fanshop_products AS Pr ON Pr.id = P.product_id'
			: 'fanshop_production AS P INNER JOIN fanshop_product AS Pr ON Pr.id = P.product_id';
		$where = 'P.verein_id = %d ORDER BY P.completes_at ASC';
		$result = $db->querySelect($columns, $from, $where, $teamId);
		$list = array();
		while ($row = $result->fetch_array()) {
			$list[] = $row;
		}
		$result->free();
		return $list;
	}

	public static function getLowStockProducts(DbConnection $db, $teamId, $products, $threshold) {
		$low = array();
		foreach ($products as $p) {
			$q = self::getInventory($db, $teamId, $p['id']);
			if ($q <= $threshold) {
				$low[] = array('name' => $p['name'], 'quantity' => $q);
			}
		}
		return $low;
	}

	public static function orderProduction(WebSoccer $websoccer, DbConnection $db, $teamId, $productId, $quantity, int $automationBudget = 0, int $playerId=0) {
		$db->connection->begin_transaction();
		try {
			CampusCenterService::lockClub($db,(int)$teamId);
			self::placeProduction($websoccer,$db,(int)$teamId,(int)$productId,(int)$quantity,$automationBudget,null,$playerId);
			$db->connection->commit();
		} catch (Throwable $error) {
			$db->connection->rollback();
			throw $error;
		}
	}

	public static function productionFactor(WebSoccer $websoccer, DbConnection $db, int $teamId): float {
		$reduction=StaffsDataService::getFanshopProductionCostReductionPct($websoccer,$db,$teamId);
		$logistics=CampusCenterEffects::rated($db,$teamId,'logistics',0.10);
		return (1-$reduction/100)*(1-$logistics);
	}

	public static function productionSpeed(WebSoccer $env,DbConnection $db,int $club): float {
		$level=self::getClubFanshopLevel($db,$club);
		$person=StaffsDataService::getActiveFanshopManager($env,$db,$club);
		return 1+($level-1)*.015+($person ? ((int)($person['organization']??50)+(int)($person['efficiency']??50))*.00075 : 0);
	}

	public static function placeProduction(WebSoccer $websoccer, DbConnection $db, int $teamId, int $productId, int $quantity, int $automationBudget, ?int $approvedCost=null,int $playerId=0): void {
		$products = self::getActiveProducts($db, self::getClubFanshopLevel($db, $teamId),$teamId);
		self::ensureClubRows($websoccer, $db, $teamId, $products);
		$product = null;
		foreach ($products as $p) {
			if ((int) $p['id'] === (int) $productId) {
				$product = $p;
				break;
			}
		}
		if (!$product) {
			throw new Exception(getMessage('fanshop_err_product'));
		}
		if ($quantity < 1) {
			throw new Exception(getMessage('fanshop_err_quantity'));
		}
		$player=[];
		if (ClubManagementService::ready($db) && !empty($product['is_player_product'])) {
			$player=array_column(MerchandisingService::players($db,$teamId),null,'id')[$playerId]??[];
			if (!$player) throw new BusinessRuleException('Wähle für den personalisierten Artikel einen aktiven Spieler deiner ersten Mannschaft.');
		}
		$maxEdition=ClubShopSales::editionRemaining($db,$teamId,$product);
		if ($maxEdition!==null && $quantity>$maxEdition) {
			throw new BusinessRuleException('Die gewünschte Menge überschreitet die verbleibende Auflage dieser Sonderedition.');
		}
		$capacity = self::getStorageCapacity($db, $teamId);
		$reserved = self::getReservedStorage($db, $teamId);
		if ((int) $quantity > max(0, $capacity - $reserved)) {
			throw new Exception(getMessage('fanshop_err_storage_capacity'));
		}

		$cost=max(1,(int)round((float)$quantity*ClubShopSales::unitCost($websoccer,$db,$teamId,$product)));
        if (ClubManagementService::ready($db) && ($automationBudget>0 || $approvedCost!==null)) {
            if ($approvedCost!==null && $cost>$approvedCost) throw new BusinessRuleException('Die Produktionskosten sind gestiegen. Ein neuer Vorschlag ist erforderlich.');
            ClubShopApprovals::check($websoccer,$db,$teamId,$product,$quantity,$cost);
        }
        $batchFactor=.5+sqrt($quantity/1000)*.5;
        $hours=max(1,(int)ceil($product['production_hours']*$batchFactor/self::productionSpeed($websoccer,$db,$teamId)));
		$now = getNowAsTimestamp();
		$completes = $now + $hours * 3600;

		$db->queryInsert(array(
			'verein_id' => $teamId,
			'product_id' => (int) $product['id'],
			'quantity' => $quantity,
			'cost_total' => $cost,
			'created_at' => $now,
			'completes_at' => $completes
		), 'fanshop_production');
		$id=(int)$db->getLastInsertedId();
		if ($player) ClubManagementService::query($db,'INSERT INTO club_shop_player_order VALUES (?,?,?,?)',
			[$id,$playerId,$player['name'],(int)$player['popularity']]);
		MerchandisingService::charge($websoccer,$db,$teamId,$cost,'fanshop_production_subject','production',$id,$automationBudget);
	}

	public static function processAutomation(WebSoccer $websoccer, DbConnection $db) {
		if (!self::cfg('fanshop_enabled','1')) return;
		self::ensureMasterDataSchema($db);
		if (!class_exists('StaffsDataService') || !StaffsDataService::getConfigOrDefaultInt('staff_enabled', 1)) {
			return;
		}
		StaffsDataService::ensureSchema($db);
		$res = $db->querySelect('team_id', 'staff_member', "status = 'active' AND position = 'fanshop_manager' AND team_id > 0");
		$teamIds = array();
		while ($row = $res->fetch_array()) {
			$teamIds[] = (int) $row['team_id'];
		}
		$res->free();
		foreach (array_unique($teamIds) as $teamId) {
			try {
				self::runAutomationForTeam($websoccer,$db,$teamId);
			} catch (Throwable $error) {
				error_log('Fanshop-Mitarbeiter für Verein '.(int)$teamId.': '.$error->getMessage());
			}
		}
	}

	private static function runAutomationForTeam(WebSoccer $websoccer, DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return;
		}
		if (ClubManagementService::ready($db) && !ClubManagementService::query($db,
			"SELECT id FROM verein WHERE id=? AND user_id>0 AND status=1 AND nationalteam='0' AND is_reserve=0",[$teamId])) return;
		$settings = self::getAutomationSettings($db, $teamId);
		if (empty($settings['is_active'])) {
			return;
		}
		$now = getNowAsTimestamp();
		$minInterval = max(1, (int) self::cfg('fanshop_automation_interval_hours', '6')) * 3600;
		if ((int) $settings['last_run_ts'] > 0 && ($now - (int) $settings['last_run_ts']) < $minInterval) {
			return;
		}
		$products = self::applyClubProductState($db,$teamId,self::getActiveProducts($db,self::getClubFanshopLevel($db,$teamId),$teamId));
		if (!count($products)) {
			self::touchAutomationRun($db, $teamId, $now);
			return;
		}
		self::ensureClubRows($websoccer, $db, $teamId, $products);
		if (MerchandisingService::ready($db)) {
			$policy=MerchandisingService::policy($db,$teamId);
			$manager=StaffsDataService::getActiveFanshopManager($websoccer,$db,$teamId);
			if (!$manager) return;
			MerchandisingService::staffReview($db,$teamId,(int)$manager['id'],$policy,$products);
			if (in_array('review',[$policy['modes']['planning'],$policy['modes']['restock']],true)) {
			    ClubShopApprovals::propose($websoccer,$db,(int)$teamId,(int)$manager['id'],$products);
			}
			if ($policy['modes']['prices']==='auto') self::optimizeAutomatedPrices($websoccer,$db,$teamId,$products,$settings);
			if ($policy['modes']['restock']==='auto' && $policy['budget']>0) {
				$settings['automation_budget']=$policy['budget'];
				self::autoRestockProducts($websoccer,$db,$teamId,$products,$settings);
			}
			MerchandisingService::runMarketing($websoccer,$db,$teamId,$policy,$products,(int)$settings['collection_auto_threshold']);
		} else {
			self::optimizeAutomatedPrices($websoccer,$db,$teamId,$products,$settings);
			self::autoRestockProducts($websoccer,$db,$teamId,$products,$settings);
		}
		self::touchAutomationRun($db, $teamId, $now);
	}

	public static function getAutomationSettings(DbConnection $db, $teamId) {
		self::ensureMasterDataSchema($db);
		$defaults = array(
			'club_id' => (int) $teamId,
			'target_stock_percent' => 70,
			'price_strategy' => 'normal',
			'special_editions_mode' => 'suggest',
			'collection_auto_threshold' => 70,
			'is_active' => 1,
			'last_run_ts' => 0
		);
		$res = $db->querySelect('*', 'fanshop_automation_settings', 'club_id = %d', (int) $teamId, 1);
		$row = $res->fetch_array();
		$res->free();
		return $row ? array_merge($defaults, $row) : $defaults;
	}

	public static function saveAutomationSettings(DbConnection $db, $teamId, array $input) {
		self::ensureMasterDataSchema($db);
		$teamId = (int) $teamId;
		$target = max(10, min(100, (int) ($input['target_stock_percent'] ?? 70)));
		$strategy = strtolower(trim((string) ($input['price_strategy'] ?? 'normal')));
		if (!in_array($strategy, array('conservative', 'normal', 'aggressive'), true)) {
			$strategy = 'normal';
		}
		$special = strtolower(trim((string) ($input['special_editions_mode'] ?? 'suggest')));
		if (!in_array($special, array('auto', 'suggest', 'off'), true)) {
			$special = 'suggest';
		}
		$threshold = max(30, min(95, (int) ($input['collection_auto_threshold'] ?? 70)));
		$active = !empty($input['is_active']) ? 1 : 0;
		$data = array(
			'target_stock_percent' => (string) $target,
			'price_strategy' => $strategy,
			'special_editions_mode' => $special,
			'collection_auto_threshold' => (string) $threshold,
			'is_active' => (string) $active
		);
		$exists = $db->querySelect('club_id', 'fanshop_automation_settings', 'club_id = %d', $teamId, 1);
		$row = $exists->fetch_array();
		$exists->free();
		if ($row) {
			$db->queryUpdate($data, 'fanshop_automation_settings', 'club_id = %d', $teamId);
		} else {
			$data['club_id'] = (string) $teamId;
			$data['last_run_ts'] = '0';
			$db->queryInsert($data, 'fanshop_automation_settings');
		}
	}

	public static function getAutomationProfile(WebSoccer $websoccer, DbConnection $db, $teamId) {
		$settings = self::getAutomationSettings($db, $teamId);
		$manager = NULL;
		if (class_exists('StaffsDataService')) {
			$manager = StaffsDataService::getActiveFanshopManager($websoccer, $db, $teamId);
		}
		return array(
			'enabled' => ($manager !== NULL),
			'manager' => $manager,
			'settings' => $settings,
			'revenue_bonus' => ($manager && class_exists('StaffsDataService')) ? StaffsDataService::getFanshopRevenueBonusPct($websoccer, $db, $teamId) : 0,
			'cost_reduction' => ($manager && class_exists('StaffsDataService')) ? StaffsDataService::getFanshopProductionCostReductionPct($websoccer, $db, $teamId) : 0,
			'collection_bonus' => ($manager && class_exists('StaffsDataService')) ? StaffsDataService::getFanshopCollectionBonusPct($websoccer, $db, $teamId) : 0
		);
	}

	private static function optimizeAutomatedPrices(WebSoccer $websoccer, DbConnection $db, $teamId, $products, $settings) {
		$manager = class_exists('StaffsDataService') ? StaffsDataService::getActiveFanshopManager($websoccer, $db, $teamId) : NULL;
		if (!$manager) {
			return;
		}
		$strategy = (string) ($settings['price_strategy'] ?? 'normal');
		$strategyFactor = array('conservative' => 0.95, 'normal' => 1.05, 'aggressive' => 1.20);
		$factor = isset($strategyFactor[$strategy]) ? $strategyFactor[$strategy] : 1.05;
		$skillFactor = 0.94 + ((((int) ($manager['sales'] ?? 50) + (int) ($manager['trend'] ?? 50)) / 200) * 0.12);
		$prices = array();
		foreach ($products as $p) {
			$pid = (int) $p['id'];
			$base = isset($p['default_price']) && (float) $p['default_price'] > 0 ? (float) $p['default_price'] : (float) self::suggestPrice($p);
			$min = isset($p['min_price']) ? (int) round((float) $p['min_price']) : (int) self::cfg('fanshop_min_price', '1');
			$max = isset($p['max_price']) ? (int) round((float) $p['max_price']) : (int) self::cfg('fanshop_max_price', '120');
			$prices[$pid] = max($min, min($max, (int) round($base * $factor * $skillFactor)));
		}
		if (count($prices)) {
			self::saveClubPrices($db, $teamId, $prices);
		}
	}

	private static function autoRestockProducts(WebSoccer $websoccer, DbConnection $db, $teamId, $products, $settings) {
		$count = max(1, count($products));
		$targetPercent = max(10, min(100, (int) ($settings['target_stock_percent'] ?? 70)));
		$baseCapacity = 10000;
		$level = self::getClubFanshopLevel($db, $teamId);
		$capacityBonus = ($level >= 20) ? 75 : (($level >= 15) ? 50 : (($level >= 10) ? 30 : (($level >= 5) ? 15 : 0)));
		$totalTarget = (int) round($baseCapacity * (1 + $capacityBonus / 100) * ($targetPercent / 100));
		$perProductTarget = max(50, (int) floor($totalTarget / $count));
		$needs = array();
		foreach ($products as $p) {
			$pid = (int) $p['id'];
			if (isset($p['listed']) && !$p['listed']) continue;
			$available = self::getInventory($db, $teamId, $pid) + self::getPendingQuantity($db, $teamId, $pid);
			$need = $perProductTarget - $available;
			if ($need > max(25, (int) round($perProductTarget * 0.35))) {
				$needs[] = array('product' => $p, 'quantity' => min(5000, $need));
			}
		}
		usort($needs, function($a, $b) {
			return (int) $b['quantity'] - (int) $a['quantity'];
		});
		foreach (array_slice($needs, 0, 3) as $need) {
			try {
				self::orderProduction($websoccer, $db, $teamId, (int) $need['product']['id'], (int) $need['quantity'], (int)($settings['automation_budget']??0));
			} catch (\Throwable $e) {
				continue;
			}
		}
	}

	public static function getPendingQuantity(DbConnection $db, $teamId, $productId) {
		$res = $db->querySelect('SUM(quantity) AS qty', 'fanshop_production', 'verein_id = %d AND product_id = %d', array((int) $teamId, (int) $productId), 1);
		$row = $res->fetch_array();
		$res->free();
		return $row ? (int) $row['qty'] : 0;
	}

	private static function touchAutomationRun(DbConnection $db, $teamId, $ts) {
		$teamId = (int) $teamId;
		$res = $db->querySelect('club_id', 'fanshop_automation_settings', 'club_id = %d', $teamId, 1);
		$row = $res->fetch_array();
		$res->free();
		if ($row) {
			$db->queryUpdate(array('last_run_ts' => (string) (int) $ts), 'fanshop_automation_settings', 'club_id = %d', $teamId);
		} else {
			$db->queryInsert(array(
				'club_id' => (string) $teamId,
				'target_stock_percent' => '70',
				'price_strategy' => 'normal',
				'special_editions_mode' => 'suggest',
				'collection_auto_threshold' => '70',
				'is_active' => '1',
				'last_run_ts' => (string) (int) $ts
			), 'fanshop_automation_settings');
		}
	}

	private static function recordClubProductSale(DbConnection $db, $teamId, $productId, $newStock, $units, $revenue) {
		try {
			$res = $db->querySelect('id,sold_total,revenue_total', 'club_fanshop_products', 'club_id = %d AND product_id = %d', array((int) $teamId, (int) $productId), 1);
			$row = $res->fetch_array();
			$res->free();
			if (!$row) {
				return;
			}
			$db->queryUpdate(array(
				'stock' => max(0, (int) $newStock),
				'sold_total' => (int) $row['sold_total'] + max(0, (int) $units),
				'revenue_total' => (float) $row['revenue_total'] + max(0, (float) $revenue),
			), 'club_fanshop_products', 'id = %d', (int) $row['id']);
		} catch (\Throwable $e) {
		}
	}

	private static function recordClubProductProduction(DbConnection $db, $teamId, $productId, $newStock, $quantity, $costTotal) {
		try {
			$res = $db->querySelect('id,produced_total,production_cost_total', 'club_fanshop_products', 'club_id = %d AND product_id = %d', array((int) $teamId, (int) $productId), 1);
			$row = $res->fetch_array();
			$res->free();
			if (!$row) {
				return;
			}
			$db->queryUpdate(array(
				'stock' => max(0, (int) $newStock),
				'produced_total' => (int) $row['produced_total'] + max(0, (int) $quantity),
				'production_cost_total' => (float) $row['production_cost_total'] + max(0, (float) $costTotal),
			), 'club_fanshop_products', 'id = %d', (int) $row['id']);
		} catch (\Throwable $e) {
		}
	}

	public static function categoryDemandMultiplier($cat) {
		switch ((int) $cat) {
			case self::CAT_PREMIUM:
				return (float) self::cfg('fanshop_cat_premium_factor', '32') / 100;
			case self::CAT_CLOTHING:
				return (float) self::cfg('fanshop_cat_clothing_factor', '88') / 100;
			default:
				return (float) self::cfg('fanshop_cat_small_factor', '112') / 100;
		}
	}

	private static function targetGroupFactor($group) {
		$g = strtolower(trim((string) $group));
		$map = array(
			'kinder' => 1.05,
			'ultras' => 1.12,
			'casual' => 1.0,
			'sammler' => 0.92,
			'collector' => 0.92
		);
		return isset($map[$g]) ? $map[$g] : 1.0;
	}

	private static function priceElasticity($price, $minP, $maxP) {
		if ($maxP <= $minP) {
			return 1.0;
		}
		$t = ($price - $minP) / ($maxP - $minP);
		return max(0.12, 1.0 - $t * 0.82);
	}

	/**
	 * Lädt Fanshop-Texte nach, falls sie im Message-Cache fehlen (z. B. frische Installation, Cron vor erstem Frontend-Zugriff).
	 *
	 * @param string $lang ISO-Sprachcode (z. B. de, en)
	 */
	public static function ensureFanshopMessagesLoaded($lang) {
		global $msg;
		if (!isset($msg) || !is_array($msg)) {
			$msg = array();
		}
		if (isset($msg['fanshop_msg_intro_screen'])) {
			return;
		}
		self::mergeFanshopMessagesForLanguage($lang);
	}

	/**
	 * Stellt sicher, dass Fanshop-Texte in global $msg stehen (Cron/Job ohne vollständigen Message-Cache).
	 *
	 * @param string $lang ISO-Sprachcode (z. B. de, en)
	 */
	private static function mergeFanshopMessagesForLanguage($lang) {
		global $msg;
		if (!isset($msg) || !is_array($msg)) {
			$msg = array();
		}
		$lang = strtolower(substr((string) $lang, 0, 2));
		if (!preg_match('/^[a-z]{2}$/', $lang)) {
			$lang = 'de';
		}
		$modDir = defined('FOLDER_MODULES') ? FOLDER_MODULES : (dirname(__DIR__) . '/../modules');
		$path = $modDir . '/fanshop/messages_' . $lang . '.xml';
		if (!is_file($path)) {
			$path = $modDir . '/fanshop/messages_de.xml';
		}
		if (!is_file($path)) {
			return;
		}
		$xml = @simplexml_load_file($path);
		if (!$xml || !isset($xml->message)) {
			return;
		}
		foreach ($xml->message as $node) {
			$id = (string) $node['id'];
			if ($id === '') {
				continue;
			}
			$msg[$id] = (string) $node;
		}
	}

	private static function sendMatchReportMessage(WebSoccer $websoccer, DbConnection $db, $userId,
			$salesLines, $totalRevenue, $lowStock, $teamName, $teamId) {

		// Fanshop report is a system message. Always send (regardless of user messaging setting).

		$result = $db->querySelect('lang', 'user', 'id = %d', $userId);
		$userLang = $result->fetch_array();
		$result->free();
		$langCode = 'de';
		if ($userLang && isset($userLang['lang']) && strlen((string) $userLang['lang'])) {
			$langCode = strtolower(substr((string) $userLang['lang'], 0, 2));
		}
		if (!preg_match('/^[a-z]{2}$/', $langCode)) {
			$langCode = 'de';
		}
		self::ensureFanshopMessagesLoaded($langCode);
		$langIsEn = ($langCode === 'en');

		$subject = getMessage('fanshop_message_subject_format', array($teamName));
		if (strlen($subject) > 50) {
			if (function_exists('mb_substr')) {
				$subject = mb_substr($subject, 0, 47, 'UTF-8') . '...';
			} else {
				$subject = substr($subject, 0, 47) . '...';
			}
		}

		$currency = (string) getConfig('game_currency');
		if (!strlen($currency)) {
			$currency = '€';
		}
		if ($langIsEn) {
			$amountStr = number_format((int) $totalRevenue, 0, '.', ',') . ' ' . $currency;
			$zeroStr = number_format(0, 0, '.', ',') . ' ' . $currency;
		} else {
			$amountStr = number_format((int) $totalRevenue, 0, ',', '.') . ' ' . $currency;
			$zeroStr = number_format(0, 0, ',', '.') . ' ' . $currency;
		}

		$parts = array();
		$parts[] = getMessage('fanshop_msg_intro_screen', array($teamName));
		$parts[] = '';

		if (count($salesLines)) {
			$parts[] = getMessage('fanshop_msg_sold_header');
			$soldChunks = array();
			foreach ($salesLines as $s) {
				$soldChunks[] = getMessage('fanshop_msg_sold_item', array((int) $s['units'], $s['name']));
			}
			$parts[] = implode(', ', $soldChunks);
			$parts[] = '';
			$parts[] = getMessage('fanshop_msg_revenue_line', array($amountStr));
		} else {
			$parts[] = getMessage('fanshop_msg_no_sales_screen');
			$parts[] = '';
			$parts[] = getMessage('fanshop_msg_revenue_line', array($zeroStr));
		}

		$parts[] = '';
		$parts[] = getMessage('fanshop_msg_low_intro_screen');
		if (count($lowStock)) {
			$lowChunks = array();
			foreach ($lowStock as $l) {
				$lowChunks[] = getMessage('fanshop_msg_low_item', array($l['name'], (int) $l['quantity']));
			}
			$parts[] = implode(', ', $lowChunks);
		}

		$body = implode("\n", $parts);
		$body = MessagesDataService::buildStructuredMessageContent($body, array(
			'category' => 'fanshop', 'priority' => count($lowStock) ? 'important' : 'info',
			'action_required' => count($lowStock) > 0,
			'facts' => array(array('label' => 'Einnahmen', 'value' => $amountStr), array('label' => 'Kritische Bestände', 'value' => (string) count($lowStock))),
			'shop_sales' => array_values($salesLines),
			'actions' => array(array('label' => 'Fanshop öffnen', 'page' => 'fanshop', 'primary' => true))
		));

		$senderLabel = getMessage('fanshop_sender_name');
		if ($senderLabel === '???fanshop_sender_name???') {
			$senderLabel = 'Fanshop';
		}

		$columns = array(
			'empfaenger_id' => $userId,
			'absender_id' => null,
			'absender_name' => $senderLabel,
			'datum' => getNowAsTimestamp(),
			'betreff' => $subject,
			'nachricht' => $body,
			'typ' => 'eingang',
			'gelesen' => '0'
		);
		MessagesDataService::mergeBriefeVereinId($db, $columns, (int) $teamId);
		$db->queryInsert($columns, 'briefe');
	}

	public static function presentPlayer(WebSoccer $websoccer, DbConnection $db, $teamId, $playerId) {
		self::ensureMasterDataSchema($db);
		$teamId = (int) $teamId;
		$playerId = (int) $playerId;
		if ($teamId < 1 || $playerId < 1) {
			throw new Exception(getMessage('fanshop_err_player_presentation'));
		}

		$cols = array(
			'id' => 'id',
			"CASE WHEN kunstname IS NOT NULL AND LENGTH(TRIM(kunstname)) > 0 THEN kunstname ELSE TRIM(CONCAT(IFNULL(vorname,''), ' ', IFNULL(nachname,''))) END" => 'name'
		);
		$res = $db->querySelect($cols, 'spieler', "id = %d AND verein_id = %d AND status = '1' AND team_type = 'first'", array($playerId, $teamId), 1);
		$player = $res->fetch_array();
		$res->free();
		if (!$player) {
			throw new Exception(getMessage('fanshop_err_player_presentation'));
		}

		$now = getNowAsTimestamp();
		$active = $db->querySelect('id', 'fanshop_player_presentations', 'club_id = %d AND player_id = %d AND is_active = 1 AND ends_at > %d', array($teamId, $playerId, $now), 1);
		$activeRow = $active->fetch_array();
		$active->free();
		if ($activeRow) {
			throw new Exception(getMessage('fanshop_err_player_presentation_active'));
		}

		$template = array(
			'cost' => 250000,
			'popularity_bonus' => 10,
			'jersey_sales_bonus_percent' => 15,
			'duration_days' => 14
		);
		try {
			$tres = $db->querySelect('cost,popularity_bonus,jersey_sales_bonus_percent,duration_days', 'fanshop_player_presentation_templates', 'is_active = 1 ORDER BY unlock_fanshop_level ASC, cost ASC', null, 1);
			$trow = $tres->fetch_array();
			$tres->free();
			if ($trow) {
				$template = $trow;
			}
		} catch (\Throwable $e) {
		}

		$cost = max(0, (int) round((float) $template['cost']));
		$durationDays = max(1, (int) $template['duration_days']);
		$endsAt = $now + ($durationDays * 86400);

		BankAccountDataService::debitAmount($websoccer, $db, $teamId, $cost, self::ledgerSubject('fanshop_player_presentation_subject'), self::ledgerSender(), $playerId);
		$db->queryInsert(array(
			'club_id' => $teamId,
			'player_id' => $playerId,
			'player_name' => (string) $player['name'],
			'cost' => $cost,
			'popularity_bonus' => (float) $template['popularity_bonus'],
			'jersey_sales_bonus_percent' => (float) $template['jersey_sales_bonus_percent'],
			'starts_at' => $now,
			'ends_at' => $endsAt,
			'created_at' => $now,
			'is_active' => 1
		), 'fanshop_player_presentations');

		return array(
			'player_name' => (string) $player['name'],
			'cost' => $cost,
			'duration_days' => $durationDays
		);
	}

	public static function renewCollection(WebSoccer $websoccer, DbConnection $db, $teamId) {
		self::ensureMasterDataSchema($db);
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			throw new Exception(getMessage('feature_requires_team'));
		}

		$level = self::getClubFanshopLevel($db, $teamId);
		$template = array(
			'id' => 0,
			'name' => 'Neue Saisonkollektion',
			'cost' => 250000,
			'duration_days' => 90,
			'popularity_reset' => 1,
			'sales_bonus_percent' => 0
		);
		try {
			$res = $db->querySelect('id,name,cost,duration_days,popularity_reset,sales_bonus_percent', 'fanshop_collections', "is_active = 1 AND unlock_fanshop_level <= %d AND (type = 'Reset' OR popularity_reset = 1) ORDER BY cost ASC, id ASC", $level, 1);
			$row = $res->fetch_array();
			$res->free();
			if ($row) {
				$template = $row;
			}
		} catch (\Throwable $e) {
		}

		$cost = max(0, (int) round((float) $template['cost']));
		$templateDuration = (int) $template['duration_days'];
		$durationDays = max(30, ($templateDuration > 0 ? $templateDuration : 90));
		$now = getNowAsTimestamp();

		BankAccountDataService::debitAmount($websoccer, $db, $teamId, $cost, self::ledgerSubject('fanshop_collection_renew_subject'), self::ledgerSender());
		$db->queryUpdate(array('popularity' => 100), 'club_fanshop_products', 'club_id = %d', $teamId);
		$db->queryInsert(array(
			'club_id' => $teamId,
			'collection_id' => (int) $template['id'],
			'name' => (string) $template['name'],
			'cost' => $cost,
			'sales_bonus_percent' => (float) $template['sales_bonus_percent'],
			'popularity_reset' => (int) $template['popularity_reset'],
			'starts_at' => $now,
			'ends_at' => $now + ($durationDays * 86400),
			'created_at' => $now,
			'is_active' => 1
		), 'club_fanshop_collections');

		return array(
			'name' => (string) $template['name'],
			'cost' => $cost,
			'duration_days' => $durationDays
		);
	}

	public static function createSpecialEdition(WebSoccer $websoccer, DbConnection $db, $teamId) {
		self::ensureMasterDataSchema($db);
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			throw new Exception(getMessage('feature_requires_team'));
		}

		$now = getNowAsTimestamp();
		$active = $db->querySelect('id,name', 'club_fanshop_special_editions', 'club_id = %d AND is_active = 1 AND ends_at > %d', array($teamId, $now), 1);
		$activeRow = $active->fetch_array();
		$active->free();
		if ($activeRow) {
			throw new Exception(getMessage('fanshop_err_special_edition_active'));
		}

		$level = self::getClubFanshopLevel($db, $teamId);
		$template = null;
		$res = $db->querySelect('id,name,cost,product_name,duration_days,demand_bonus_percent', 'fanshop_special_editions', 'is_active = 1 AND unlock_fanshop_level <= %d ORDER BY unlock_fanshop_level ASC, cost ASC, id ASC', $level, 1);
		$row = $res->fetch_array();
		$res->free();
		if ($row) {
			$template = $row;
		}
		if (!$template) {
			throw new Exception(getMessage('fanshop_err_special_edition_unavailable'));
		}

		$cost = max(0, (int) round((float) $template['cost']));
		$templateDuration = (int) $template['duration_days'];
		$durationDays = max(1, ($templateDuration > 0 ? $templateDuration : 14));
		BankAccountDataService::debitAmount($websoccer, $db, $teamId, $cost, self::ledgerSubject('fanshop_special_edition_subject'), self::ledgerSender());
		$db->queryInsert(array(
			'club_id' => $teamId,
			'special_edition_id' => (int) $template['id'],
			'name' => (string) $template['name'],
			'product_name' => (string) $template['product_name'],
			'cost' => $cost,
			'demand_bonus_percent' => (float) $template['demand_bonus_percent'],
			'starts_at' => $now,
			'ends_at' => $now + ($durationDays * 86400),
			'created_at' => $now,
			'is_active' => 1
		), 'club_fanshop_special_editions');

		return array(
			'name' => (string) $template['name'],
			'product_name' => (string) $template['product_name'],
			'cost' => $cost,
			'duration_days' => $durationDays
		);
	}

	public static function getCollectionState(DbConnection $db, $teamId) {
		self::ensureMasterDataSchema($db);
		$state = array(
			'active_collection' => null,
			'active_special' => null,
			'past_specials' => array()
		);
		$now = getNowAsTimestamp();
		try {
			$res = $db->querySelect('*', 'club_fanshop_collections', 'club_id = %d AND is_active = 1 AND ends_at > %d ORDER BY starts_at DESC', array((int) $teamId, $now), 1);
			$row = $res->fetch_array();
			$res->free();
			if ($row) {
				$state['active_collection'] = $row;
			}
		} catch (\Throwable $e) {
		}
		try {
			$res = $db->querySelect('*', 'club_fanshop_special_editions', 'club_id = %d AND is_active = 1 AND ends_at > %d ORDER BY starts_at DESC', array((int) $teamId, $now), 1);
			$row = $res->fetch_array();
			$res->free();
			if ($row) {
				$state['active_special'] = $row;
			}
		} catch (\Throwable $e) {
		}
		try {
			$res = $db->querySelect('*', 'club_fanshop_special_editions', 'club_id = %d ORDER BY starts_at DESC', (int) $teamId, 5);
			while ($row = $res->fetch_array()) {
				$state['past_specials'][] = $row;
			}
			$res->free();
		} catch (\Throwable $e) {
		}
		return $state;
	}

	public static function saveClubPrices(DbConnection $db, $teamId, array $priceByProductId) {
		self::ensureMasterDataSchema($db);
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			throw new Exception(getMessage('feature_requires_team'));
		}
		$minP = (int) self::cfg('fanshop_min_price', '1');
		$maxP = (int) self::cfg('fanshop_max_price', '120');
		$products = self::getActiveProducts($db,self::getClubFanshopLevel($db,$teamId),$teamId,true);
		if (!count($products)) {
			throw new Exception(getMessage('fanshop_err_prices'));
		}
		$validProducts = array();
		foreach ($products as $p) {
			$validProducts[(int) $p['id']] = $p;
		}

		$saved = 0;
		foreach ($priceByProductId as $pid => $price) {
			$pid = (int) $pid;
			if (!isset($validProducts[$pid])) {
				continue;
			}
			if ($price === '' || $price === null) {
				continue;
			}
			$price = (int) $price;
			$productMin = isset($validProducts[$pid]['min_price']) ? (int) ceil((float) $validProducts[$pid]['min_price']) : $minP;
			$productMax = isset($validProducts[$pid]['max_price']) ? (int) floor((float) $validProducts[$pid]['max_price']) : $maxP;
			$price = max($productMin, min($productMax, $price));

			$ex = $db->querySelect('verein_id', 'fanshop_price', 'verein_id = %d AND product_id = %d', array($teamId, $pid));
			$row = $ex->fetch_array();
			$ex->free();
			if ($row) {
				$db->queryUpdate(array('price' => (string) $price), 'fanshop_price', 'verein_id = %d AND product_id = %d', array($teamId, $pid));
			} else {
				$db->queryInsert(array(
					'verein_id' => (string) $teamId,
					'product_id' => (string) $pid,
					'price' => (string) $price,
				), 'fanshop_price');
			}
			$clubProduct = $db->querySelect('id', 'club_fanshop_products', 'club_id = %d AND product_id = %d', array($teamId, $pid), 1);
			$clubRow = $clubProduct->fetch_array();
			$clubProduct->free();
			if ($clubRow) {
				$db->queryUpdate(array('price' => (string) $price), 'club_fanshop_products', 'id = %d', (int) $clubRow['id']);
			} else {
				self::ensureClubMasterProductRow($db, $teamId, $validProducts[$pid], 1);
				$db->queryUpdate(array('price' => (string) $price), 'club_fanshop_products', 'club_id = %d AND product_id = %d', array($teamId, $pid));
			}
			$saved++;
		}
		if ($saved < 1) {
			throw new Exception(getMessage('fanshop_err_prices'));
		}
		return $saved;
	}
}
