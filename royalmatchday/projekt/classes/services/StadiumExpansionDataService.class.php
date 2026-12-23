<?php
/******************************************************
 * Modular stadium expansion (Phase 2): season-based construction,
 * per-stand blocking during build, annuitized loan repayment.
 ******************************************************/

class StadiumExpansionDataService {

	const INTEREST_RATE = 0.05;
	const MAX_GUEST_CAPACITY = 5000;
	const MAX_TRIBUNE_TOTAL_EXPAND = 15000;

	/** @return array<string,array{capacity:int,cost:int,build_seasons:int,credit_seasons:int}> */
	public static function getProjectPresets() {
		return array(
			'small' => array(
				'capacity' => 5000, 'cost' => 2500000, 'build_seasons' => 1, 'credit_seasons' => 3,
				'credit_range_label' => '2–3',
			),
			'medium' => array(
				'capacity' => 10000, 'cost' => 7500000, 'build_seasons' => 2, 'credit_seasons' => 6,
				'credit_range_label' => '4–6',
			),
			'large' => array(
				'capacity' => 15000, 'cost' => 18000000, 'build_seasons' => 3, 'credit_seasons' => 7,
				'credit_range_label' => '6–8',
			),
			'very_large' => array(
				'capacity' => 20000, 'cost' => 35000000, 'build_seasons' => 4, 'credit_seasons' => 9,
				'credit_range_label' => '8–10',
			),
		);
	}

	/**
	 * Completed modular expansions, newest first.
	 *
	 * @return array<int,array>
	 */
	public static function getExpansionHistory(DbConnection $db, $teamId, $limit = 40) {
		self::ensureSchema($db);
		$fromTable = 'stadium_expansion_history AS H LEFT JOIN stadium_builder AS B ON B.id = H.builder_id';
		$result = $db->querySelect(
			'H.*, B.name AS builder_name',
			$fromTable,
			'H.team_id = %d ORDER BY H.completed_at DESC, H.id DESC',
			(int) $teamId,
			(int) $limit
		);
		$rows = array();
		while ($row = $result->fetch_array()) {
			$rows[] = $row;
		}
		$result->free();
		return $rows;
	}

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		StadiumsDataService::ensureSchema($db);
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `stadium_expansion_project` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`team_id` int(10) NOT NULL,
			`builder_id` int(10) NOT NULL,
			`tribune_code` enum('main_grand','opposite','north','south','vip') NOT NULL,
			`project_size` enum('small','medium','large','very_large') NOT NULL,
			`capacity_add` int(10) NOT NULL DEFAULT 0,
			`cost_total` int(11) NOT NULL DEFAULT 0,
			`construction_seasons_total` tinyint(3) NOT NULL DEFAULT 1,
			`construction_seasons_remaining` tinyint(3) NOT NULL DEFAULT 1,
			`credit_principal_remaining` int(11) NOT NULL DEFAULT 0,
			`credit_installment` int(11) NOT NULL DEFAULT 0,
			`credit_seasons_remaining` tinyint(3) NOT NULL DEFAULT 0,
			`credit_seasons_total` tinyint(3) NOT NULL DEFAULT 0,
			`block_p_steh` int(10) NOT NULL DEFAULT 0,
			`block_p_sitz` int(10) NOT NULL DEFAULT 0,
			`block_p_haupt_steh` int(10) NOT NULL DEFAULT 0,
			`block_p_haupt_sitz` int(10) NOT NULL DEFAULT 0,
			`block_p_vip` int(10) NOT NULL DEFAULT 0,
			`status` enum('active','completed') NOT NULL DEFAULT 'active',
			`created_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `idx_stadium_expansion_team` (`team_id`),
			KEY `idx_stadium_expansion_status` (`status`),
			CONSTRAINT `fk_stadium_expansion_team` FOREIGN KEY (`team_id`) REFERENCES `verein` (`id`) ON DELETE CASCADE,
			CONSTRAINT `fk_stadium_expansion_builder` FOREIGN KEY (`builder_id`) REFERENCES `stadium_builder` (`id`) ON DELETE CASCADE
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `stadium_expansion_history` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`team_id` int(10) NOT NULL,
			`tribune_code` varchar(20) NOT NULL,
			`project_size` varchar(20) NOT NULL,
			`capacity_add` int(10) NOT NULL,
			`cost_total` int(11) NOT NULL,
			`builder_id` int(10) NOT NULL DEFAULT 0,
			`completed_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `idx_stadium_expansion_hist_team` (`team_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");
	}

	public static function getActiveProject(DbConnection $db, $teamId) {
		self::ensureSchema($db);
		$from = 'stadium_expansion_project AS P LEFT JOIN stadium_builder AS B ON B.id = P.builder_id';
		$res = $db->querySelect(
			'P.*, B.name AS builder_name, B.picture AS builder_picture',
			$from,
			'P.team_id = %d AND P.status = \'active\'',
			(int) $teamId,
			1
		);
		$row = $res->fetch_array();
		$res->free();
		return $row ? $row : NULL;
	}

	public static function sumExpandedForTribune(DbConnection $db, $teamId, $tribuneCode) {
		self::ensureSchema($db);
		$res = $db->querySelect('SUM(capacity_add) AS s', 'stadium_expansion_history', 'team_id = %d AND tribune_code = \'%s\'', array((int) $teamId, $tribuneCode), 1);
		$r = $res->fetch_array();
		$res->free();
		return $r && isset($r['s']) ? (int) $r['s'] : 0;
	}

	/**
	 * @return array{p_steh:int,p_sitz:int,p_haupt_steh:int,p_haupt_sitz:int,p_vip:int}
	 */
	public static function getTicketCapacityBlockForTeam(WebSoccer $websoccer, DbConnection $db, $teamId) {
		$out = array('p_steh' => 0, 'p_sitz' => 0, 'p_haupt_steh' => 0, 'p_haupt_sitz' => 0, 'p_vip' => 0);
		$p = self::getActiveProject($db, $teamId);
		if (!$p || (int) $p['construction_seasons_remaining'] < 1) {
			return $out;
		}
		return array(
			'p_steh' => (int) $p['block_p_steh'],
			'p_sitz' => (int) $p['block_p_sitz'],
			'p_haupt_steh' => (int) $p['block_p_haupt_steh'],
			'p_haupt_sitz' => (int) $p['block_p_haupt_sitz'],
			'p_vip' => (int) $p['block_p_vip'],
		);
	}

	/**
	 * @param string $tribuneCode main_grand|opposite|north|south|vip
	 */
	private static function computeBlockAmountsFromStadium(DbConnection $db, array $stadiumRow, $tribuneCode) {
		$b = array('p_steh' => 0, 'p_sitz' => 0, 'p_haupt_steh' => 0, 'p_haupt_sitz' => 0, 'p_vip' => 0);

		$sortOrder = null;
		switch ($tribuneCode) {
			case 'main_grand':
				$sortOrder = 10;
				break;
			case 'opposite':
				$sortOrder = 20;
				break;
			case 'north':
				$sortOrder = 30;
				break;
			case 'south':
				$sortOrder = 35;
				break;
			case 'vip':
				$sortOrder = 50;
				break;
		}
		if ($sortOrder === null) {
			return $b;
		}

		$stadiumId = isset($stadiumRow['stadium_id']) ? (int) $stadiumRow['stadium_id'] : 0;
		if ($stadiumId < 1) {
			return $b;
		}

		$res = $db->querySelect('seats_capacity, standing_capacity', 'stadium_sector',
			'stadium_id = %d AND sort_order = %d', array((int) $stadiumId, (int) $sortOrder), 1);
		$r = $res->fetch_array();
		$res->free();
		if (!$r) {
			return $b;
		}

		$seats = (int) $r['seats_capacity'];
		$standing = (int) $r['standing_capacity'];

		// For side zones we store seat/standing after applying the guest cap.
		// Ticket blocking should remove the physical capacity, so scale back up.
		if (in_array($tribuneCode, array('opposite', 'north', 'south'), true)) {
			$pSteh = max(0, (int) $stadiumRow['places_stands']);
			$pSitz = max(0, (int) $stadiumRow['places_seats']);
			$sideTotal = $pSteh + $pSitz;
			$guestCap = min(self::MAX_GUEST_CAPACITY, max(0, (int) round(($pSteh + $pSitz) * 0.15)));
			$homeTotal = max(0, $sideTotal - $guestCap);
			if ($sideTotal > 0 && $homeTotal > 0) {
				$factorNumer = $sideTotal;
				$factorDen = $homeTotal;
				$seats = (int) round($seats * $factorNumer / max(1, $factorDen));
				$standing = (int) round($standing * $factorNumer / max(1, $factorDen));
			}
		}

		switch ($tribuneCode) {
			case 'main_grand':
				$b['p_haupt_sitz'] = max(0, $seats);
				$b['p_haupt_steh'] = max(0, $standing);
				break;
			case 'opposite':
			case 'north':
			case 'south':
				$b['p_sitz'] = max(0, $seats);
				$b['p_steh'] = max(0, $standing);
				break;
			case 'vip':
				$b['p_vip'] = max(0, $seats + $standing);
				break;
		}
		return $b;
	}

	/**
	 * Apply new capacity to stadion + stadium_sector; enforce guest cap on guest sectors.
	 */
	private static function applyCapacityIncrease(DbConnection $db, WebSoccer $websoccer, $teamId, $stadiumId, $tribuneCode, $add) {
		$stadium = StadiumsDataService::getStadiumByTeamId($websoccer, $db, $teamId);
		if (!$stadium) {
			return;
		}
		$sortOrder = null;
		switch ($tribuneCode) {
			case 'main_grand':
				$sortOrder = 10;
				break;
			case 'opposite':
				$sortOrder = 20;
				break;
			case 'north':
				$sortOrder = 30;
				break;
			case 'south':
				$sortOrder = 35;
				break;
			case 'vip':
				$sortOrder = 50;
				break;
		}
		if ($sortOrder === null) {
			return;
		}

		$res = $db->querySelect('id, seats_capacity, standing_capacity', 'stadium_sector',
			'stadium_id = %d AND sort_order = %d', array((int) $stadiumId, (int) $sortOrder), 1);
		$r = $res->fetch_array();
		$res->free();
		if (!$r) {
			return;
		}

		$baseSeats = (int) $r['seats_capacity'];
		$baseStanding = (int) $r['standing_capacity'];

		$addSeats = 0;
		$addStanding = 0;
		if ($tribuneCode === 'main_grand' || $tribuneCode === 'vip') {
			$addSeats = (int) $add;
			$addStanding = 0;
		} else {
			$baseSum = max(0, $baseSeats + $baseStanding);
			if ($baseSum < 1) {
				$addSeats = (int) round($add / 2);
			} else {
				$addSeats = (int) round($add * $baseSeats / $baseSum);
			}
			$addSeats = max(0, min((int) $add, $addSeats));
			$addStanding = (int) $add - $addSeats;
		}

		$newSeats = max(0, $baseSeats + $addSeats);
		$newStanding = max(0, $baseStanding + $addStanding);
		$newCap = max(0, $newSeats + $newStanding);

		$db->queryUpdate(array(
			'seats_capacity' => (string) $newSeats,
			'standing_capacity' => (string) $newStanding,
			'capacity' => (string) $newCap,
		), 'stadium_sector', 'id = %d', (int) $r['id']);

		// Update counters in `stadion` to keep tickets and other logic consistent.
		$cols = array();
		switch ($tribuneCode) {
			case 'main_grand':
				$cols['p_haupt_sitz'] = (string) ((int) $stadium['places_seats_grand'] + $addSeats);
				$cols['p_haupt_steh'] = (string) ((int) $stadium['places_stands_grand'] + $addStanding);
				break;
			case 'opposite':
			case 'north':
			case 'south':
				$cols['p_sitz'] = (string) ((int) $stadium['places_seats'] + $addSeats);
				$cols['p_steh'] = (string) ((int) $stadium['places_stands'] + $addStanding);
				break;
			case 'vip':
				$cols['p_vip'] = (string) ((int) $stadium['places_vip'] + $addSeats);
				break;
			default:
				return;
		}
		$db->queryUpdate($cols, 'stadion', 'id = %d', (int) $stadiumId);

		$after = StadiumsDataService::getStadiumByTeamId($websoccer, $db, $teamId);
		if ($after) {
			StadiumsDataService::syncSectorCapacitiesFromStadiumData($db, $stadiumId, $after);
			$gc = StadiumsDataService::getSectorStatsByStadiumId($db, $stadiumId);
			if ($gc['guest_capacity'] > self::MAX_GUEST_CAPACITY) {
				self::clampGuestSectors($db, $stadiumId, self::MAX_GUEST_CAPACITY);
				$after2 = StadiumsDataService::getStadiumByTeamId($websoccer, $db, $teamId);
				if ($after2) {
					StadiumsDataService::syncSectorCapacitiesFromStadiumData($db, $stadiumId, $after2);
				}
			}
		}
	}

	private static function clampGuestSectors(DbConnection $db, $stadiumId, $maxGuest) {
		$res = $db->querySelect('id, capacity, seats_capacity, standing_capacity', 'stadium_sector', 'stadium_id = %d AND sector_type = \'guest\' ORDER BY id ASC', (int) $stadiumId);
		$total = 0;
		$rows = array();
		while ($r = $res->fetch_array()) {
			$rows[] = $r;
			$total += (int) $r['capacity'];
		}
		$res->free();
		if ($total <= $maxGuest || !count($rows)) {
			return;
		}
		$overflow = $total - $maxGuest;
		foreach ($rows as $r) {
			$c = (int) $r['capacity'];
			if ($overflow <= 0) {
				break;
			}
			$cut = min($c, $overflow);
			$remaining = max(0, (int) ($c - $cut));
			// Guest sector is usually either seats or standing depending on placement.
			$seats = ((int) $r['standing_capacity'] > 0) ? 0 : $remaining;
			$standing = ((int) $r['standing_capacity'] > 0) ? $remaining : 0;
			$db->queryUpdate(array(
				'capacity' => (string) $remaining,
				'seats_capacity' => (string) $seats,
				'standing_capacity' => (string) $standing,
			), 'stadium_sector', 'id = %d', (int) $r['id']);
			$overflow -= $cut;
		}
	}

	public static function startProject(WebSoccer $websoccer, DbConnection $db, $teamId, $builderId, $tribuneCode, $projectSize) {
		self::ensureSchema($db);
		if ($teamId < 1) {
			throw new Exception(getMessage('stadium_modular_err_noteam'));
		}
		// Finanzordnung: Während Zwangsverwaltung/Transfersperre dürfen keine Kredite aufgenommen werden.
		if (class_exists('FederationFinanceOrderService') && FederationFinanceOrderService::isInsolvencyAdminActive($db, (int) $teamId)) {
			throw new Exception(getMessage('stadium_modular_err_finanzordnung_no_credit'));
		}
		if (StadiumsDataService::getCurrentConstructionOrderOfTeam($websoccer, $db, $teamId)) {
			throw new Exception(getMessage('stadium_extend_err_constructionongoing'));
		}
		if (self::getActiveProject($db, $teamId)) {
			throw new Exception(getMessage('stadium_modular_err_active_project'));
		}

		$presets = self::getProjectPresets();
		if (!isset($presets[$projectSize])) {
			throw new Exception(getMessage('stadium_modular_err_invalid_size'));
		}
		$allowedT = array('main_grand', 'opposite', 'north', 'south', 'vip');
		if (!in_array($tribuneCode, $allowedT, true)) {
			throw new Exception(getMessage('stadium_modular_err_invalid_tribune'));
		}

		$preset = $presets[$projectSize];
		$addCap = (int) $preset['capacity'];
		$cost = (int) $preset['cost'];
		$buildSeasons = (int) $preset['build_seasons'];
		$creditSeasons = (int) $preset['credit_seasons'];

		$already = self::sumExpandedForTribune($db, $teamId, $tribuneCode);
		if ($already + $addCap > self::MAX_TRIBUNE_TOTAL_EXPAND) {
			throw new Exception(getMessage('stadium_modular_err_tribune_cap', array(self::MAX_TRIBUNE_TOTAL_EXPAND)));
		}

		$resB = $db->querySelect('*', 'stadium_builder', 'id = %d', (int) $builderId, 1);
		$builder = $resB->fetch_array();
		$resB->free();
		if (!$builder) {
			throw new Exception(getMessage('stadium_modular_err_builder'));
		}

		$stadium = StadiumsDataService::getStadiumByTeamId($websoccer, $db, $teamId);
		if (!$stadium) {
			throw new Exception(getMessage('stadium_nostadium'));
		}
		$currentTotal = (int) $stadium['places_stands'] + (int) $stadium['places_seats'] + (int) $stadium['places_stands_grand']
			+ (int) $stadium['places_seats_grand'] + (int) $stadium['places_vip'];
		$maxTotal = (int) getConfig('stadium_max_total');
		if ($maxTotal > 0 && $currentTotal + $addCap > $maxTotal) {
			throw new Exception(getMessage('stadium_extend_err_exceed_max_total', $maxTotal));
		}

		switch ($tribuneCode) {
			case 'main_grand':
				if ((int) $stadium['places_stands_grand'] + (int) $stadium['places_seats_grand'] + $addCap > (int) getConfig('stadium_max_grand')) {
					throw new Exception(getMessage('stadium_extend_err_exceed_max_grand', getConfig('stadium_max_grand')));
				}
				break;
			case 'opposite':
				if ((int) $stadium['places_stands'] + (int) $stadium['places_seats'] + $addCap > (int) getConfig('stadium_max_side')) {
					throw new Exception(getMessage('stadium_extend_err_exceed_max_side', getConfig('stadium_max_side')));
				}
				break;
			case 'north':
			case 'south':
				if ((int) $stadium['places_stands'] + (int) $stadium['places_seats'] + $addCap > (int) getConfig('stadium_max_side')) {
					throw new Exception(getMessage('stadium_extend_err_exceed_max_side', getConfig('stadium_max_side')));
				}
				break;
			case 'vip':
				if ((int) $stadium['places_vip'] + $addCap > (int) getConfig('stadium_max_vip')) {
					throw new Exception(getMessage('stadium_extend_err_exceed_max_vip', getConfig('stadium_max_vip')));
				}
				break;
		}

		$blocks = self::computeBlockAmountsFromStadium($db, $stadium, $tribuneCode);
		$installment = (int) ceil($cost / max(1, $creditSeasons));

		$user = $websoccer->getUser();
		if ($user && (int) $builder['premiumfee'] > 0) {
			PremiumDataService::debitAmount($websoccer, $db, $user->id, (int) $builder['premiumfee'], 'start-stadium-expansion-modular');
		}

		$db->queryInsert(array(
			'team_id' => (int) $teamId,
			'builder_id' => (int) $builderId,
			'tribune_code' => $tribuneCode,
			'project_size' => $projectSize,
			'capacity_add' => $addCap,
			'cost_total' => $cost,
			'construction_seasons_total' => $buildSeasons,
			'construction_seasons_remaining' => $buildSeasons,
			'credit_principal_remaining' => $cost,
			'credit_installment' => $installment,
			'credit_seasons_remaining' => $creditSeasons,
			'credit_seasons_total' => $creditSeasons,
			'block_p_steh' => $blocks['p_steh'],
			'block_p_sitz' => $blocks['p_sitz'],
			'block_p_haupt_steh' => $blocks['p_haupt_steh'],
			'block_p_haupt_sitz' => $blocks['p_haupt_sitz'],
			'block_p_vip' => $blocks['p_vip'],
			'status' => 'active',
			'created_at' => getNowAsTimestamp(),
		), 'stadium_expansion_project');

		BankAccountDataService::creditAmount($websoccer, $db, $teamId, $cost,
			'stadium_modular_loan_disbursement_subject',
			getMessage('stadium_modular_loan_sender'));

		$websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
			getMessage('stadium_modular_start_success'), ''));
	}

	/**
	 * Called once when admin completes a league season.
	 */
	public static function processSeasonEndForLeague(WebSoccer $websoccer, DbConnection $db, $leagueId, int $seasonId = 0) {
		self::ensureSchema($db);
		$res = $db->querySelect('id', 'verein', 'liga_id = %d', (int) $leagueId);
		$teamIds = array();
		while ($r = $res->fetch_array()) {
			$teamIds[] = (int) $r['id'];
		}
		$res->free();
		if (!count($teamIds)) {
			return;
		}
		$list = implode(',', $teamIds);
		$pres = $db->querySelect('*', 'stadium_expansion_project', 'status = \'active\' AND team_id IN (' . $list . ')');
		while ($proj = $pres->fetch_array()) {
			if (!$seasonId) {
				self::processOneProjectSeasonTick($websoccer, $db, $proj);
				continue;
			}
			$id = (int)$proj['id'];
			SeasonTicketsService::withReadOnlySchema($db,static function() use ($websoccer,$db,$seasonId,$id) {
				RmdSeasonCheckpoints::once($db,$seasonId,'stadium_project',$id,static function() use ($websoccer,$db,$id) {
					$project = RmdSpotlightService::query($db,"SELECT * FROM stadium_expansion_project
						WHERE id=? AND status='active' FOR UPDATE",[$id])[0] ?? null;
					if ($project) self::processOneProjectSeasonTick($websoccer,$db,$project,true);
				});
			});
		}
		$pres->free();
	}

	public static function nextSeasonPayment(array $project): int {
		$principal = max(0, (int) $project['credit_principal_remaining']);
		$seasons = (int) $project['credit_seasons_remaining'];
		return $seasons > 0 ? (int) ceil($principal / $seasons) + (int) round($principal * self::INTEREST_RATE) : $principal;
	}
	private static function processOneProjectSeasonTick(WebSoccer $websoccer, DbConnection $db, array $proj, bool $transactional = false) {
		$projectId = (int) $proj['id'];
		$teamId = (int) $proj['team_id'];
		$principal = (int) $proj['credit_principal_remaining'];
		$cr = (int) $proj['credit_seasons_remaining'];

		if ($principal > 0 && $cr > 0) {
			$principalPayment = (int) ceil($principal / $cr);
			$principalPayment = min($principalPayment, $principal);
			$payTotal = self::nextSeasonPayment($proj);
			if ($payTotal > 0) {
				BankAccountDataService::debitAmount($websoccer, $db, $teamId, $payTotal,
					'stadium_modular_loan_payment_subject',
					getMessage('stadium_modular_loan_sender'),0,0,$transactional);
			}
			$newPrincipal = $principal - $principalPayment;
			$newCr = max(0, $cr - 1);
			if ($newPrincipal === 0) {
				$newCr = 0;
			}
			$db->queryUpdate(array(
				'credit_principal_remaining' => (string) $newPrincipal,
				'credit_seasons_remaining' => (string) $newCr,
			), 'stadium_expansion_project', 'id = %d', $projectId);
			$proj['credit_principal_remaining'] = $newPrincipal;
			$proj['credit_seasons_remaining'] = $newCr;
		} elseif ($principal > 0 && $cr === 0) {
			BankAccountDataService::debitAmount($websoccer, $db, $teamId, $principal,
				'stadium_modular_loan_payment_subject',
				getMessage('stadium_modular_loan_sender'),0,0,$transactional);
			$db->queryUpdate(array(
				'credit_principal_remaining' => '0',
			), 'stadium_expansion_project', 'id = %d', $projectId);
			$proj['credit_principal_remaining'] = 0;
		}

		$csr = (int) $proj['construction_seasons_remaining'];
		if ($csr > 0) {
			$newCsr = $csr - 1;
			$upd = array('construction_seasons_remaining' => (string) $newCsr);
			if ($newCsr === 0) {
				$stadium = StadiumsDataService::getStadiumByTeamId($websoccer, $db, $teamId);
				if ($stadium) {
					self::applyCapacityIncrease($db, $websoccer, $teamId, (int) $stadium['stadium_id'],
						$proj['tribune_code'], (int) $proj['capacity_add']);
				}
				$db->queryInsert(array(
					'team_id' => $teamId,
					'tribune_code' => $proj['tribune_code'],
					'project_size' => $proj['project_size'],
					'capacity_add' => (int) $proj['capacity_add'],
					'cost_total' => (int) $proj['cost_total'],
					'builder_id' => (int) $proj['builder_id'],
					'completed_at' => getNowAsTimestamp(),
				), 'stadium_expansion_history');
                ClubMuseumService::stadium($db,$teamId,$projectId,(int)$proj['capacity_add']);
				$upd['block_p_steh'] = '0';
				$upd['block_p_sitz'] = '0';
				$upd['block_p_haupt_steh'] = '0';
				$upd['block_p_haupt_sitz'] = '0';
				$upd['block_p_vip'] = '0';
			}
			$db->queryUpdate($upd, 'stadium_expansion_project', 'id = %d', $projectId);
		}

		$fRes = $db->querySelect('*', 'stadium_expansion_project', 'id = %d', $projectId, 1);
		$fresh = $fRes->fetch_array();
		$fRes->free();
		if ($fresh && (int) $fresh['credit_principal_remaining'] === 0 && (int) $fresh['construction_seasons_remaining'] === 0) {
			$db->queryUpdate(array('status' => BuildingStatus::COMPLETED), 'stadium_expansion_project', 'id = %d', $projectId);
		}
	}

	/**
	 * @return array<int,array> stadium_builder rows keyed by id
	 */
	public static function getEligibleBuilders(WebSoccer $websoccer, DbConnection $db, $teamId) {
		$stadium = StadiumsDataService::getStadiumByTeamId($websoccer, $db, $teamId);
		if (!$stadium) {
			return array();
		}
		$existingCapacity = (int) $stadium['places_stands'] + (int) $stadium['places_seats']
			+ (int) $stadium['places_stands_grand'] + (int) $stadium['places_seats_grand'] + (int) $stadium['places_vip'];
		$result = $db->querySelect('*', 'stadium_builder',
			'min_stadium_size <= %d AND (max_stadium_size = 0 OR max_stadium_size >= %d)',
			array($existingCapacity, $existingCapacity));
		$out = array();
		while ($b = $result->fetch_array()) {
			$out[(int) $b['id']] = $b;
		}
		$result->free();
		return $out;
	}

	public static function earlyRepay(WebSoccer $websoccer, DbConnection $db, $teamId) {
		self::ensureSchema($db);
		$proj = self::getActiveProject($db, $teamId);
		if (!$proj) {
			throw new Exception(getMessage('stadium_modular_err_no_loan'));
		}
		$principal = (int) $proj['credit_principal_remaining'];
		if ($principal < 1) {
			throw new Exception(getMessage('stadium_modular_err_no_loan'));
		}
		BankAccountDataService::debitAmount($websoccer, $db, $teamId, $principal,
			'stadium_modular_loan_early_subject',
			getMessage('stadium_modular_loan_sender'));
		$upd = array(
			'credit_principal_remaining' => '0',
			'credit_seasons_remaining' => '0',
		);
		if ((int) $proj['construction_seasons_remaining'] === 0) {
			$upd['status'] = BuildingStatus::COMPLETED;
		}
		$db->queryUpdate($upd, 'stadium_expansion_project', 'id = %d', (int) $proj['id']);
		$websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
			getMessage('stadium_modular_early_success'), ''));
	}
}
