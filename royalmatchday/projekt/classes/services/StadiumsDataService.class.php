<?php
/******************************************************

  This file is part of OpenWebSoccer-Sim.

  OpenWebSoccer-Sim is free software: you can redistribute it
  and/or modify it under the terms of the
  GNU Lesser General Public License
  as published by the Free Software Foundation, either version 3 of
  the License, or any later version.

  OpenWebSoccer-Sim is distributed in the hope that it will be
  useful, but WITHOUT ANY WARRANTY; without even the implied
  warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
  See the GNU Lesser General Public License for more details.

  You should have received a copy of the GNU Lesser General Public
  License along with OpenWebSoccer-Sim.
  If not, see <http://www.gnu.org/licenses/>.

******************************************************/

/**
 * Data service for stadiums
 */
class StadiumsDataService {

	const GUEST_CAP_MAX = 5000;

	/**
	 * Ensures that a normal club has a valid stadium assignment.
	 *
	 * Some imported or manually created clubs have stadion_id = NULL, or point
	 * to a stadium which no longer exists. The old stadium page interpreted
	 * this as "user has no club". We repair only the missing relation and never
	 * replace an existing valid stadium.
	 *
	 * @return int Valid stadium ID, or 0 when the team is not a normal club.
	 */
	public static function ensureClubStadium(WebSoccer $websoccer, DbConnection $db, $clubId) {
		$clubId = (int) $clubId;
		if ($clubId < 1) {
			return 0;
		}
		self::ensureSchema($db);

		$res = $db->querySelect(
			'C.name,C.stadion_id,C.nationalteam,L.land AS league_country',
			'verein AS C LEFT JOIN liga AS L ON L.id = C.liga_id',
			'C.id = %d',
			$clubId,
			1
		);
		$club = $res->fetch_array();
		$res->free();
		if (!$club || (string) ($club['nationalteam'] ?? '0') === '1') {
			return 0;
		}

		$stadiumId = (int) ($club['stadion_id'] ?? 0);
		if ($stadiumId > 0) {
			$check = $db->querySelect('id', 'stadion', 'id = %d', $stadiumId, 1);
			$valid = $check->fetch_array();
			$check->free();
			if ($valid) {
				return $stadiumId;
			}
		}

		$clubName = trim((string) ($club['name'] ?? 'Verein'));
		$stadiumName = $clubName . ' Stadion';
		if (function_exists('mb_substr')) {
			$stadiumName = mb_substr($stadiumName, 0, 30, 'UTF-8');
		} else {
			$stadiumName = substr($stadiumName, 0, 30);
		}
		$country = trim((string) ($club['league_country'] ?? ''));
		$standing = max(0, (int) getConfig('stadium_initial_standing', 5000));
		$seats = max(0, (int) getConfig('stadium_initial_seats', 10000));
		$mainSeats = max(0, (int) getConfig('stadium_initial_main_seats', 5000));
		$vip = max(0, (int) getConfig('stadium_initial_vip', 100));

		$db->connection->begin_transaction();
		try {
			// Recheck under a row lock so two simultaneous page requests do not
			// create two stadiums for the same club.
			$locked = $db->connection->query(
				'SELECT stadion_id FROM verein WHERE id=' . $clubId . ' FOR UPDATE'
			);
			$lockedRow = $locked ? $locked->fetch_assoc() : null;
			if ($locked) {
				$locked->free();
			}
			$lockedStadiumId = (int) ($lockedRow['stadion_id'] ?? 0);
			if ($lockedStadiumId > 0) {
				$existing = $db->querySelect('id', 'stadion', 'id = %d', $lockedStadiumId, 1);
				$existingRow = $existing->fetch_array();
				$existing->free();
				if ($existingRow) {
					$db->connection->commit();
					return $lockedStadiumId;
				}
			}

			$db->queryInsert(array(
				'name' => $stadiumName,
				'stadt' => '',
				'land' => $country,
				'p_steh' => $standing,
				'p_sitz' => $seats,
				'p_haupt_steh' => 0,
				'p_haupt_sitz' => $mainSeats,
				'p_vip' => $vip,
				'level_pitch' => 3,
				'level_videowall' => 1,
				'level_seatsquality' => 5,
				'level_vipquality' => 5,
			), 'stadion');
			$newStadiumId = (int) $db->getLastInsertedId();
			if ($newStadiumId < 1) {
				throw new RuntimeException('Stadion konnte nicht angelegt werden.');
			}
			$db->queryUpdate(
				array('stadion_id' => $newStadiumId),
				'verein',
				'id = %d',
				$clubId
			);
			$db->connection->commit();
			return $newStadiumId;
		} catch (Throwable $e) {
			$db->connection->rollback();
			throw $e;
		}
	}

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		self::ensureStadionGuestPlacementColumn($db);
		self::ensureStadiumSectorSeatStandingColumns($db);
		self::ensureStadiumConstructionTribuneCodeColumn($db);

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `stadium_sector` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`stadium_id` int(10) NOT NULL,
			`name` varchar(80) NOT NULL,
			`sector_type` enum('home','guest','vip') NOT NULL DEFAULT 'home',
			`capacity` int(10) NOT NULL DEFAULT 0,
			`seats_capacity` int(10) NOT NULL DEFAULT 0,
			`standing_capacity` int(10) NOT NULL DEFAULT 0,
			`condition_pct` tinyint(3) NOT NULL DEFAULT 100,
			`price_factor` decimal(5,2) NOT NULL DEFAULT '1.00',
			`is_main_grand` tinyint(1) NOT NULL DEFAULT 0,
			`sort_order` int(10) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `idx_stadium_sector_stadium` (`stadium_id`),
			CONSTRAINT `fk_stadium_sector_stadium` FOREIGN KEY (`stadium_id`) REFERENCES `stadion` (`id`) ON DELETE CASCADE
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `stadium_builder_offer_history` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`team_id` int(10) NOT NULL,
			`builder_id` int(10) NOT NULL,
			`offer_key` int(11) NOT NULL DEFAULT 0,
			`project_hash` char(40) NOT NULL,
			`status` varchar(12) NOT NULL DEFAULT 'offered',
			`offered_at` int(11) NOT NULL DEFAULT 0,
			`decided_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uq_builder_offer_round` (`team_id`,`builder_id`,`project_hash`),
			KEY `idx_builder_offer_team_status` (`team_id`,`status`,`offered_at`),
			KEY `idx_builder_offer_builder` (`builder_id`,`offered_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");
	}

	private static function ensureStadiumSectorSeatStandingColumns(DbConnection $db) {
		// Ensure optional columns exist for existing installations.
		if (!self::_hasColumn($db, 'stadium_sector', 'seats_capacity')) {
			@$db->connection->query("ALTER TABLE `stadium_sector` ADD COLUMN `seats_capacity` int(10) NOT NULL DEFAULT 0");
		}
		if (!self::_hasColumn($db, 'stadium_sector', 'standing_capacity')) {
			@$db->connection->query("ALTER TABLE `stadium_sector` ADD COLUMN `standing_capacity` int(10) NOT NULL DEFAULT 0");
		}
		if (!self::_hasColumn($db, 'stadium_sector', 'condition_pct')) {
			@$db->connection->query("ALTER TABLE `stadium_sector` ADD COLUMN `condition_pct` tinyint(3) NOT NULL DEFAULT 100");
		}
	}

	private static function ensureStadiumConstructionTribuneCodeColumn(DbConnection $db) {
		if (!self::_hasColumn($db, 'stadium_construction', 'tribune_code')) {
			@$db->connection->query("ALTER TABLE `stadium_construction` ADD COLUMN `tribune_code` varchar(20) DEFAULT NULL");
		}
	}

	private static function _hasColumn(DbConnection $db, $table, $column) {
		$res = $db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $column . "'");
		if (!$res) {
			return false;
		}
		$exists = ($res->num_rows > 0);
		$res->free();
		return $exists;
	}

	/**
	 * Adds guest_sector_placement only for existing DBs (fresh installs get it from owsPro.sql).
	 */
	private static function ensureStadionGuestPlacementColumn(DbConnection $db) {
		$res = @$db->connection->query("SHOW COLUMNS FROM `stadion` LIKE 'guest_sector_placement'");
		if ($res && $res->num_rows > 0) {
			$res->free();
			return;
		}
		if ($res) {
			$res->free();
		}
		@$db->connection->query("ALTER TABLE `stadion` ADD COLUMN `guest_sector_placement` ENUM('opposite','north','south') NOT NULL DEFAULT 'opposite'");
	}

	/**
	 * Provides information about the team's stadium.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @param int $clubId ID of team.
	 * @return array Assoc. array with information about stadium or NULL.
	 */
	public static function getStadiumByTeamId(WebSoccer $websoccer, DbConnection $db, $clubId) {
		self::ensureSchema($db);
		if (!$clubId) {
			return NULL;
		}

		$columns["S.id"] = "stadium_id";
		$columns["S.name"] = "name";
		$columns["S.picture"] = "picture";
		$columns["S.p_steh"] = "places_stands";
		$columns["S.p_sitz"] = "places_seats";
		$columns["S.p_haupt_steh"] = "places_stands_grand";
		$columns["S.p_haupt_sitz"] = "places_seats_grand";
		$columns["S.p_vip"] = "places_vip";
		$columns["S.guest_sector_placement"] = "guest_sector_placement";

		$columns["S.level_pitch"] = "level_pitch";
		$columns["S.level_videowall"] = "level_videowall";
		$columns["S.level_seatsquality"] = "level_seatsquality";
		$columns["S.level_vipquality"] = "level_vipquality";

		$fromTable = "stadion AS S";
		$fromTable .= " INNER JOIN verein AS T ON T.stadion_id = S.id";
		$whereCondition = "T.id = %d";
		$result = $db->querySelect($columns, $fromTable, $whereCondition, $clubId, 1);
		$stadium = $result->fetch_array();
		$result->free();
		if ($stadium) {
			// Legacy normalization:
			// Main grandstand is treated as seats-only in the current layout.
			// If DB contains standing values for the main grandstand, convert them into seats.
			$mainGrandSteh = (int) ($stadium['places_stands_grand'] ?? 0);
			if ($mainGrandSteh > 0) {
				$stadium['places_seats_grand'] = (int) ($stadium['places_seats_grand'] ?? 0) + $mainGrandSteh;
				$stadium['places_stands_grand'] = 0;
			}

			self::ensureDefaultSectorsForStadium($db, (int) $stadium["stadium_id"], $stadium);
			self::syncSectorCapacitiesFromStadiumData($db, (int) $stadium["stadium_id"], $stadium);

			// Stadionnamensrechte: falls aktiv, Stadionname im gesamten Frontend überschreiben.
			if (class_exists('StadiumSponsoringDataService') && StadiumSponsoringDataService::isNamingEnabled()) {
				try {
					StadiumSponsoringDataService::ensureSchema($db);
					$n = StadiumSponsoringDataService::getActiveNamingContract($db, (int) $clubId);
					if ($n && strlen((string) ($n['display_name'] ?? ''))) {
						$stadium['name_original'] = (string) ($stadium['name'] ?? '');
						$stadium['name'] = (string) $n['display_name'];
						$stadium['naming_remaining_home_matches'] = (int) ($n['remaining_home_matches'] ?? 0);
					}
				} catch (Exception $e) {
					// optional
				}
			}
		}

		return $stadium;
	}

	/**
	 * Heim-Freundschaftsspiel einer Nationalmannschaft: Stadion im gleichen Land wie das Team (ISO-Code in verein.kurz),
	 * ermittelt über Vereine der Landesliga (liga.country_code bzw. liga.land ≈ federation_country.name).
	 * Wenn die Mannschaft bereits ein eigenes stadion_id hat, wird das verwendet.
	 * Fallback ohne passendes Stadion: größtes Stadion der Datenbank (neutraler Austragungsort).
	 *
	 * @return int stadion.id oder 0
	 */
	public static function resolveStadiumIdForNationalTeamHomeFriendly(DbConnection $db, $nationalTeamId) {
		self::ensureSchema($db);
		$nationalTeamId = (int) $nationalTeamId;
		if ($nationalTeamId < 1) {
			return 0;
		}
		$res = $db->querySelect('nationalteam,kurz,stadion_id', 'verein', 'id = %d', $nationalTeamId, 1);
		$row = $res->fetch_array();
		$res->free();
		if (!$row || (string) ($row['nationalteam'] ?? '') !== '1') {
			return 0;
		}
		$existing = (int) ($row['stadion_id'] ?? 0);
		if ($existing > 0) {
			return $existing;
		}
		$cc = strtoupper(trim((string) ($row['kurz'] ?? '')));
		if (!strlen($cc)) {
			return self::_largestStadiumIdFallback($db);
		}
		$escCc = mysqli_real_escape_string($db->connection, $cc);
		$fcName = '';
		if (self::_hasTable($db, 'federation_country')) {
			$fcRes = $db->querySelect('name', 'federation_country', "country_code = '%s'", $cc, 1);
			if ($fcRes) {
				$fcRow = $fcRes->fetch_array();
				$fcRes->free();
				$fcName = trim((string) ($fcRow['name'] ?? ''));
			}
		}
		$hasLigaCc = self::_hasColumn($db, 'liga', 'country_code');
		$ccPred = '';
		if ($hasLigaCc) {
			$ccPred = "(L.country_code IS NOT NULL AND L.country_code != '' AND L.country_code = '" . $escCc . "')";
		}
		$landPred = '';
		if (strlen($fcName)) {
			$escName = mysqli_real_escape_string($db->connection, $fcName);
			$landPred = "(L.land IS NOT NULL AND L.land != '' AND LOWER(TRIM(L.land)) = LOWER('" . $escName . "'))";
		}
		if (!strlen($ccPred) && !strlen($landPred)) {
			return self::_largestStadiumIdFallback($db);
		}
		$whereCountry = strlen($ccPred) && strlen($landPred) ? '(' . $ccPred . ' OR ' . $landPred . ')' : (strlen($ccPred) ? $ccPred : $landPred);
		$sql = "SELECT S.id FROM stadion AS S
			INNER JOIN verein AS V ON V.stadion_id = S.id AND V.nationalteam != '1'
			INNER JOIN liga AS L ON L.id = V.liga_id
			WHERE " . $whereCountry . "
			ORDER BY (COALESCE(S.p_steh,0)+COALESCE(S.p_sitz,0)+COALESCE(S.p_haupt_steh,0)+COALESCE(S.p_haupt_sitz,0)+COALESCE(S.p_vip,0)) DESC, S.id ASC
			LIMIT 1";
		$r2 = @$db->connection->query($sql);
		$sid = 0;
		if ($r2 && ($r2->num_rows ?? 0) > 0) {
			$rw = $r2->fetch_array();
			$sid = (int) ($rw['id'] ?? 0);
			$r2->free();
		}
		if ($sid > 0) {
			return $sid;
		}
		return self::_largestStadiumIdFallback($db);
	}

	/**
	 * Ein Vereins-Team, das dieses Stadion nutzt (für Ticket-/Liga-Durchschnitt), keine Nationalmannschaft.
	 *
	 * @return int verein.id oder 0
	 */
	public static function getClubIdForStadiumHomeTemplate(DbConnection $db, $stadiumId) {
		$stadiumId = (int) $stadiumId;
		if ($stadiumId < 1) {
			return 0;
		}
		$res = $db->querySelect('id', 'verein', "stadion_id = %d AND nationalteam != '1' ORDER BY id ASC", $stadiumId, 1);
		$row = $res->fetch_array();
		$res->free();
		return (int) ($row['id'] ?? 0);
	}

	private static function _largestStadiumIdFallback(DbConnection $db) {
		$res = @$db->connection->query(
			'SELECT id FROM stadion ORDER BY (COALESCE(p_steh,0)+COALESCE(p_sitz,0)+COALESCE(p_haupt_steh,0)+COALESCE(p_haupt_sitz,0)+COALESCE(p_vip,0)) DESC, id ASC LIMIT 1'
		);
		if (!$res || ($res->num_rows ?? 0) < 1) {
			if ($res) {
				$res->free();
			}
			return 0;
		}
		$row = $res->fetch_array();
		$res->free();
		return (int) ($row['id'] ?? 0);
	}

	private static function _hasTable(DbConnection $db, $table) {
		$t = $db->connection->real_escape_string((string) $table);
		$res = @$db->connection->query("SHOW TABLES LIKE '" . $t . "'");
		if (!$res) {
			return false;
		}
		$ok = ($res->num_rows > 0);
		$res->free();
		return $ok;
	}

	/**
	 * Maps a single tribune target + seat count to the five delta fields used by the classic extension / builders.
	 *
	 * @param string $tribuneCode main_grand|opposite|north|south|vip
	 * @return array{side_standing:int,side_seats:int,grand_standing:int,grand_seats:int,vip:int}
	 */
	public static function mapExtensionTribuneToSeatDeltas($tribuneCode, $amount, array $stadium) {
		$amount = (int) $amount;
		$out = array('side_standing' => 0, 'side_seats' => 0, 'grand_standing' => 0, 'grand_seats' => 0, 'vip' => 0);
		if ($amount < 1) {
			return $out;
		}
		$allowed = array('main_grand', 'opposite', 'north', 'south', 'vip');
		if (!in_array($tribuneCode, $allowed, true)) {
			throw new Exception(getMessage('stadium_modular_err_invalid_tribune'));
		}
		switch ($tribuneCode) {
			case 'opposite':
				// Gegentribüne = Stehplätze
				$out['side_standing'] = $amount;
				break;
			case 'north':
			case 'south':
				// Nord-/Südkurve = Sitzplätze
				$out['side_seats'] = $amount;
				break;
			case 'vip':
				$out['vip'] = $amount;
				break;
			case 'main_grand':
				// Haupttribüne = ausschließlich Sitzplätze
				$out['grand_seats'] = $amount;
				break;
		}
		return $out;
	}

	/**
	 * Redistribute stadium_sector capacities from stadion counters and guest placement (no guest on main grand).
	 */
	public static function syncSectorCapacitiesFromStadiumData(DbConnection $db, $stadiumId, array $stadiumRow) {
		self::ensureSchema($db);
		$stadiumId = (int) $stadiumId;
		self::renameLegacySectorNames($db, $stadiumId);
		self::ensureSouthSectorRow($db, $stadiumId);

		$pSteh = (int) $stadiumRow['places_stands'];
		$pSitz = (int) $stadiumRow['places_seats'];
		$vip = (int) $stadiumRow['places_vip'];

		$guestCap = min(self::GUEST_CAP_MAX, max(0, (int) round(($pSteh + $pSitz) * 0.15)));

		$placement = isset($stadiumRow['guest_sector_placement']) && strlen((string) $stadiumRow['guest_sector_placement'])
			? $stadiumRow['guest_sector_placement'] : 'opposite';
		if (!in_array($placement, array('opposite', 'north', 'south'), true)) {
			$placement = 'opposite';
		}

		// Backfill seat/standing columns for legacy installations that only had `capacity`.
		foreach (array(10, 20, 30, 35, 50) as $sortOrder) {
			$res = $db->querySelect('id, capacity, seats_capacity, standing_capacity', 'stadium_sector',
				'stadium_id = %d AND sort_order = %d', array((int) $stadiumId, (int) $sortOrder), 1);
			$r = $res->fetch_array();
			$res->free();
			if (!$r) {
				continue;
			}
			$cap = (int) $r['capacity'];
			$seats = (int) $r['seats_capacity'];
			$standing = (int) $r['standing_capacity'];
			if ($cap > 0 && ($seats + $standing) === 0) {
				$newSeats = 0;
				$newStanding = 0;
				if ($sortOrder === 20) {
					$newStanding = $cap;
				} elseif ($sortOrder === 30 || $sortOrder === 35) {
					$newSeats = $cap;
				} else {
					// main grand + vip: seats-only
					$newSeats = $cap;
				}
				$db->queryUpdate(array(
					'seats_capacity' => (string) $newSeats,
					'standing_capacity' => (string) $newStanding,
					'capacity' => (string) ($newSeats + $newStanding),
				), 'stadium_sector', 'id = %d', (int) $r['id']);
			}
		}

		// Keep home sectors' exact seat/standing split (seats_capacity/standing_capacity) intact.
		// Main grand and VIP are not affected by guest placement.
		self::recomputeSectorCapacityFromSeatStanding($db, $stadiumId, 10);
		self::recomputeSectorCapacityFromSeatStanding($db, $stadiumId, 50);

		// Apply guest cap by scaling the side zones (opposite/north/south) proportionally.
		$sideTotal = max(0, $pSteh + $pSitz);
		$targetSideHome = max(0, $sideTotal - $guestCap);

		$zones = array();
		$currentSideHome = 0;
		foreach (array(20, 30, 35) as $sortOrder) {
			$res = $db->querySelect('id, seats_capacity, standing_capacity', 'stadium_sector',
				'stadium_id = %d AND sort_order = %d', array((int) $stadiumId, (int) $sortOrder), 1);
			$r = $res->fetch_array();
			$res->free();
			if (!$r) {
				continue;
			}
			$seats = max(0, (int) $r['seats_capacity']);
			$standing = max(0, (int) $r['standing_capacity']);
			$total = $seats + $standing;
			$currentSideHome += $total;
			$zones[] = array(
				'sort_order' => (int) $sortOrder,
				'id' => (int) $r['id'],
				'seats' => $seats,
				'standing' => $standing,
				'total' => $total
			);
		}

		if ($currentSideHome > 0 && $targetSideHome >= 0 && $targetSideHome !== $currentSideHome) {
			$scale = $targetSideHome / max(1, $currentSideHome);
			$newTotals = array();
			$sumNew = 0;
			foreach ($zones as $z) {
				$nt = (int) floor($z['total'] * $scale);
				$nt = max(0, $nt);
				$newTotals[(int) $z['id']] = $nt;
				$sumNew += $nt;
			}
			$diff = (int) $targetSideHome - (int) $sumNew;
			// Distribute remaining units to zones in stable order.
			usort($zones, function($a, $b) { return $a['sort_order'] <=> $b['sort_order']; });
			for ($i = 0; $i < $diff && $i < count($zones); $i++) {
				$id = $zones[$i]['id'];
				$newTotals[$id] = ((int) $newTotals[$id]) + 1;
			}

			// Rebalance seats/standing using each zone's current ratio.
			foreach ($zones as $z) {
				$nt = (int) ($newTotals[(int) $z['id']] ?? 0);
				$zn = max(1, (int) $z['total']);
				$newSeats = (int) round($z['seats'] * $nt / $zn);
				$newSeats = max(0, min($nt, $newSeats));
				$newStanding = max(0, $nt - $newSeats);
				$db->queryUpdate(array(
					'seats_capacity' => (string) $newSeats,
					'standing_capacity' => (string) $newStanding,
					'capacity' => (string) $nt,
				), 'stadium_sector', 'id = %d', (int) $z['id']);
			}
		} else {
			// Ensure cached capacity is consistent if no scaling needed.
			foreach (array(20, 30, 35) as $sortOrder) {
				self::recomputeSectorCapacityFromSeatStanding($db, $stadiumId, $sortOrder);
			}
		}

		// Guest sector capacity is derived from counters and placement.
		self::updateGuestSector($db, $stadiumId, $guestCap, $placement);
	}

	private static function recomputeSectorCapacityFromSeatStanding(DbConnection $db, $stadiumId, $sortOrder) {
		$res = $db->querySelect('id, seats_capacity, standing_capacity', 'stadium_sector',
			'stadium_id = %d AND sort_order = %d', array((int) $stadiumId, (int) $sortOrder), 1);
		$r = $res->fetch_array();
		$res->free();
		if (!$r) {
			return;
		}
		$cap = max(0, (int) $r['seats_capacity'] + (int) $r['standing_capacity']);
		$db->queryUpdate(array('capacity' => (string) $cap), 'stadium_sector', 'id = %d', (int) $r['id']);
	}

	private static function renameLegacySectorNames(DbConnection $db, $stadiumId) {
		$map = array(
			'Haupttribuene' => 'Haupttribüne',
			'Haupttribune' => 'Haupttribüne',
			'Gegentribuene' => 'Gegentribüne',
			'Gegengerade' => 'Gegentribüne',
			'Gastblock' => 'Gästesektor',
			'Gaestblock' => 'Gästesektor',
		);
		foreach ($map as $from => $to) {
			$db->queryUpdate(array('name' => $to), 'stadium_sector', 'stadium_id = %d AND name = \'%s\'', array((int) $stadiumId, $from));
		}
	}

	public static function ensureSouthSectorRow(DbConnection $db, $stadiumId) {
		$res = $db->querySelect('id', 'stadium_sector', 'stadium_id = %d AND sort_order = 35', (int) $stadiumId, 1);
		$row = $res->fetch_array();
		$res->free();
		if ($row) {
			return;
		}
		$db->queryInsert(array(
			'stadium_id' => (int) $stadiumId,
			'name' => 'Südkurve',
			'sector_type' => 'home',
			'capacity' => 0,
			'seats_capacity' => 0,
			'standing_capacity' => 0,
			'price_factor' => '0.85',
			'is_main_grand' => 0,
			'sort_order' => 35
		), 'stadium_sector');
	}

	private static function splitGuestCapacityAcrossZones($guestCap, $nNorth, $nSouth, $nOpp, $placement) {
		$gn = $gs = $go = 0;
		$rem = (int) $guestCap;
		if ($placement === 'opposite') {
			$go = min($rem, $nOpp);
			$rem -= $go;
			if ($rem > 0) {
				$t = min($rem, $nNorth);
				$gn += $t;
				$rem -= $t;
			}
			if ($rem > 0) {
				$gs += min($rem, $nSouth);
			}
		} elseif ($placement === 'north') {
			$gn = min($rem, $nNorth);
			$rem -= $gn;
			if ($rem > 0) {
				$t = min($rem, $nSouth);
				$gs += $t;
				$rem -= $t;
			}
			if ($rem > 0) {
				$go += min($rem, $nOpp);
			}
		} else {
			$gs = min($rem, $nSouth);
			$rem -= $gs;
			if ($rem > 0) {
				$t = min($rem, $nNorth);
				$gn += $t;
				$rem -= $t;
			}
			if ($rem > 0) {
				$go += min($rem, $nOpp);
			}
		}
		return array('north' => $gn, 'south' => $gs, 'opposite' => $go);
	}

	/**
	 * Subtracts a total amount from a (seats + standing) pool proportionally.
	 *
	 * @return array{0:int,1:int} Remaining [seats, standing]
	 */
	private static function subtractFromSeatStanding($seats, $standing, $amount) {
		$seats = max(0, (int) $seats);
		$standing = max(0, (int) $standing);
		$amount = max(0, (int) $amount);
		$total = $seats + $standing;
		if ($amount <= 0 || $total <= 0) {
			return array($seats, $standing);
		}
		if ($amount >= $total) {
			return array(0, 0);
		}

		// Round seats removal proportionally; remaining removal goes to standing.
		$removedSeats = (int) round($seats * $amount / max(1, $total));
		$removedSeats = min($removedSeats, $seats);
		$removedStanding = $amount - $removedSeats;
		$removedStanding = max(0, min($removedStanding, $standing));
		// If rounding capped standing, re-balance seats so total removed matches as closely as possible.
		$actuallyRemoved = $removedSeats + $removedStanding;
		$remainingToRemove = $amount - $actuallyRemoved;
		if ($remainingToRemove > 0) {
			$extraSeats = min($remainingToRemove, $seats - $removedSeats);
			$removedSeats += $extraSeats;
		}

		return array(max(0, $seats - $removedSeats), max(0, $standing - $removedStanding));
	}

	private static function updateSectorCapacityBySortOrder(DbConnection $db, $stadiumId, $sortOrder, $capacity) {
		$res = $db->querySelect('id', 'stadium_sector', 'stadium_id = %d AND sort_order = %d', array((int) $stadiumId, (int) $sortOrder), 1);
		$r = $res->fetch_array();
		$res->free();
		if ($r) {
			$db->queryUpdate(array('capacity' => (string) max(0, (int) $capacity)), 'stadium_sector', 'id = %d', (int) $r['id']);
		}
	}

	private static function updateGuestSector(DbConnection $db, $stadiumId, $guestCap, $placement) {
		$res = $db->querySelect('id', 'stadium_sector', 'stadium_id = %d AND sector_type = \'guest\' ORDER BY id ASC', (int) $stadiumId, 1);
		$r = $res->fetch_array();
		$res->free();
		if (!$r) {
			return;
		}
		$seats = 0;
		$standing = 0;
		if ($placement === 'opposite') {
			$standing = (int) max(0, (int) $guestCap);
		} else {
			$seats = (int) max(0, (int) $guestCap);
		}
		$db->queryUpdate(array(
			'capacity' => (string) max(0, (int) $guestCap),
			'seats_capacity' => (string) $seats,
			'standing_capacity' => (string) $standing,
		), 'stadium_sector', 'id = %d', (int) $r['id']);
	}

	public static function getSectorsByStadiumId(DbConnection $db, $stadiumId) {
		self::ensureSchema($db);
		$result = $db->querySelect('*', 'stadium_sector', 'stadium_id = %d ORDER BY sort_order ASC, id ASC', $stadiumId);
		$items = array();
		while ($row = $result->fetch_array()) {
			$items[] = $row;
		}
		$result->free();
		return $items;
	}

	public static function getSectorStatsByStadiumId(DbConnection $db, $stadiumId) {
		$sectors = self::getSectorsByStadiumId($db, $stadiumId);
		$total = 0;
		$guest = 0;
		foreach ($sectors as $s) {
			$seats = (int) ($s['seats_capacity'] ?? 0);
			$standing = (int) ($s['standing_capacity'] ?? 0);
			$cap = $seats + $standing;
			$total += $cap;
			if ($s['sector_type'] === 'guest') {
				$guest += $cap;
			}
		}
		return array('total_capacity' => $total, 'guest_capacity' => $guest);
	}

	private static function ensureDefaultSectorsForStadium(DbConnection $db, $stadiumId, array $stadiumRow) {
		$countRes = $db->querySelect('COUNT(*) AS hits', 'stadium_sector', 'stadium_id = %d', $stadiumId, 1);
		$countRow = $countRes->fetch_array();
		$countRes->free();
		if ($countRow && (int) $countRow['hits'] > 0) {
			return;
		}

		$pSteh = (int) $stadiumRow['places_stands'];
		$pSitz = (int) $stadiumRow['places_seats'];
		$grandMain = max(0, (int) $stadiumRow['places_stands_grand'] + (int) $stadiumRow['places_seats_grand']);
		$vip = max(0, (int) $stadiumRow['places_vip']);
		$guestCapacity = min(self::GUEST_CAP_MAX, max(0, (int) round(($pSteh + $pSitz) * 0.15)));
		$placement = isset($stadiumRow['guest_sector_placement']) && strlen((string) $stadiumRow['guest_sector_placement'])
			? $stadiumRow['guest_sector_placement'] : 'opposite';
		if (!in_array($placement, array('opposite', 'north', 'south'), true)) {
			$placement = 'opposite';
		}

		// Deterministische Basis-Aufteilung:
		// Gegentribüne / Nord / Süd bekommen jeweils Sitz- und Stehplätze (damit die Tabelle
		// später "Sitz + Steh" exakt ausweist, ohne dass erst eine Erweiterung passieren muss).
		$oppSeats = (int) round($pSitz / 3);
		$remSeats = max(0, $pSitz - $oppSeats);
		$nNorthSeats = (int) round($remSeats / 2);
		$nSouthSeats = max(0, $remSeats - $nNorthSeats);

		$oppStanding = (int) round($pSteh / 3);
		$remStands = max(0, $pSteh - $oppStanding);
		$nNorthStanding = (int) round($remStands / 2);
		$nSouthStanding = max(0, $remStands - $nNorthStanding);

		$zoneNorthTotal = $nNorthSeats + $nNorthStanding;
		$zoneSouthTotal = $nSouthSeats + $nSouthStanding;
		$zoneOppTotal = $oppSeats + $oppStanding;

		$split = self::splitGuestCapacityAcrossZones($guestCapacity, $zoneNorthTotal, $zoneSouthTotal, $zoneOppTotal, $placement);

		$guestNorth = (int) $split['north'];
		$guestSouth = (int) $split['south'];
		$guestOpp = (int) $split['opposite'];

		// Ziehe den Gästekontingent proportional (innerhalb der Quote Sitz/Steh) aus den Seiten-Quoten ab.
		list($nNorthSeatsEff, $nNorthStandingEff) = self::subtractFromSeatStanding(
			$nNorthSeats, $nNorthStanding, $guestNorth);
		list($nSouthSeatsEff, $nSouthStandingEff) = self::subtractFromSeatStanding(
			$nSouthSeats, $nSouthStanding, $guestSouth);
		list($oppSeatsEff, $oppStandingEff) = self::subtractFromSeatStanding(
			$oppSeats, $oppStanding, $guestOpp);

		$capNord = max(0, $nNorthSeatsEff + $nNorthStandingEff);
		$capSud = max(0, $nSouthSeatsEff + $nSouthStandingEff);
		$capOpp = max(0, $oppSeatsEff + $oppStandingEff);

		$db->queryInsert(array(
			'stadium_id' => (int) $stadiumId,
			'name' => 'Haupttribüne',
			'sector_type' => 'home',
			'capacity' => $grandMain,
			'seats_capacity' => $grandMain,
			'standing_capacity' => 0,
			'price_factor' => '1.15',
			'is_main_grand' => 1,
			'sort_order' => 10
		), 'stadium_sector');
		$db->queryInsert(array(
			'stadium_id' => (int) $stadiumId,
			'name' => 'Gegentribüne',
			'sector_type' => 'home',
			'capacity' => $capOpp,
			'seats_capacity' => $oppSeatsEff,
			'standing_capacity' => $oppStandingEff,
			'price_factor' => '1.00',
			'is_main_grand' => 0,
			'sort_order' => 20
		), 'stadium_sector');
		$db->queryInsert(array(
			'stadium_id' => (int) $stadiumId,
			'name' => 'Nordkurve',
			'sector_type' => 'home',
			'capacity' => $capNord,
			'seats_capacity' => $nNorthSeatsEff,
			'standing_capacity' => $nNorthStandingEff,
			'price_factor' => '0.85',
			'is_main_grand' => 0,
			'sort_order' => 30
		), 'stadium_sector');
		$db->queryInsert(array(
			'stadium_id' => (int) $stadiumId,
			'name' => 'Südkurve',
			'sector_type' => 'home',
			'capacity' => $capSud,
			'seats_capacity' => $nSouthSeatsEff,
			'standing_capacity' => $nSouthStandingEff,
			'price_factor' => '0.85',
			'is_main_grand' => 0,
			'sort_order' => 35
		), 'stadium_sector');
		$db->queryInsert(array(
			'stadium_id' => (int) $stadiumId,
			'name' => 'Gästesektor',
			'sector_type' => 'guest',
			'capacity' => $guestCapacity,
			// Vereinfachung: Gästekapazität wird nur für die Anzeige in Sitz/Steh aufgeteilt.
			'seats_capacity' => $placement === 'opposite' ? 0 : $guestCapacity,
			'standing_capacity' => $placement === 'opposite' ? $guestCapacity : 0,
			'price_factor' => '0.90',
			'is_main_grand' => 0,
			'sort_order' => 40
		), 'stadium_sector');
		$db->queryInsert(array(
			'stadium_id' => (int) $stadiumId,
			'name' => 'VIP',
			'sector_type' => 'vip',
			'capacity' => $vip,
			'seats_capacity' => $vip,
			'standing_capacity' => 0,
			'price_factor' => '1.60',
			'is_main_grand' => 0,
			'sort_order' => 50
		), 'stadium_sector');
	}

	/**
	 * Provides offers for a stadium extension for the specified team and number of new seats.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection-
	 * @param int $clubId ID of team.
	 * @param int $newSideStanding number of new seats to construct. 0 for none.
	 * @param int $newSideSeats number of new seats to construct. 0 for none.
	 * @param int $newGrandStanding number of new seats to construct. 0 for none.
	 * @param int $newGrandSeats number of new seats to construct. 0 for none.
	 * @param int $newVips number of new seats to construct. 0 for none.
	 * @return array list of offers with key=builder ID, value= assoc array with offer details.
	 */
	public static function getBuilderOffersForExtension(WebSoccer $websoccer, DbConnection $db, $clubId,
			$newSideStanding = 0, $newSideSeats = 0, $newGrandStanding = 0, $newGrandSeats = 0, $newVips = 0,
			$offerKey = 0, $tribuneCode = '') {

		$offers = array();

		$deltas = [$newSideStanding,$newSideSeats,$newGrandStanding,$newGrandSeats,$newVips];
		$reducesCapacity = min($deltas) < 0;
		if ($reducesCapacity) {
			[$newSideStanding,$newSideSeats,$newGrandStanding,$newGrandSeats,$newVips] = array_map('abs',$deltas);
		}
		$totalNew = $newSideStanding + $newSideSeats + $newGrandStanding + $newGrandSeats + $newVips;
		if (!$totalNew) {
			return $offers;
		}

		$stadium = self::getStadiumByTeamId($websoccer, $db, $clubId);
		$existingCapacity = $stadium["places_stands"] + $stadium["places_seats"] + $stadium["places_stands_grand"] + $stadium["places_seats_grand"] + $stadium["places_vip"];

		$offerKey = (int) $offerKey;
		if ($offerKey < 1) {
			$offerKey = (int) floor(getNowAsTimestamp() / 86400);
		}
		$projectHash = sha1((int) $clubId . '|' . $offerKey . '|' . $totalNew . '|' . (string) $tribuneCode);
		if ($reducesCapacity) $projectHash = sha1($projectHash . '|' . implode(',', $deltas));
		$marketContext = self::loadBuilderMarketContext($db, $clubId, $projectHash);
		$capacityFactor = self::calculateCapacityProgressionFactor($existingCapacity, $totalNew);

		// Offer fluctuations are deterministic for this offer key. Therefore the
		// price shown to the manager is exactly the price accepted later.
		$result = $db->querySelect("*","stadium_builder",
				"min_stadium_size <= %d AND (max_stadium_size = 0 OR max_stadium_size >= %d)",
				array($existingCapacity, $existingCapacity));
		while ($builder = $result->fetch_array()) {
			if (isset($builder['active']) && !(int) $builder['active']) continue;
			if (!empty($builder['max_project_size']) && $totalNew > (int) $builder['max_project_size']) continue;

			$constructionTimeBase = max($builder["construction_time_days_min"],
					$builder["construction_time_days"] * ceil($totalNew / 5000));

			$costsPerSeat = $builder["cost_per_seat"];
			$costsSideStanding = $newSideStanding * (getConfig("stadium_cost_standing") + $costsPerSeat) * $capacityFactor;
			$costsSideSeats = $newSideSeats * (getConfig("stadium_cost_seats") + $costsPerSeat) * $capacityFactor;
			$costsGrandStanding = $newGrandStanding * (getConfig("stadium_cost_standing_grand") + $costsPerSeat) * $capacityFactor;
			$costsGrandSeats = $newGrandSeats * (getConfig("stadium_cost_seats_grand") + $costsPerSeat) * $capacityFactor;
			$costsVip = $newVips * (getConfig("stadium_cost_vip") + $costsPerSeat) * $capacityFactor;

			$baseTotal = $builder["fixedcosts"] + $costsSideStanding + $costsSideSeats + $costsGrandStanding + $costsGrandSeats + $costsVip;
			$specialization = (string) ($builder['specialization'] ?? '');
			$specializationBonus = max(0, min(25, (int) ($builder['specialization_bonus_pct'] ?? 0)));
			$specializationApplied = false;
			$specializationEffect = '';
			if ($specialization === 'tribune' && $tribuneCode !== 'vip') {
				$constructionTimeBase *= (100 - $specializationBonus) / 100;
				$specializationApplied = true;
				$specializationEffect = '-' . $specializationBonus . '% Bauzeit';
			} elseif ($specialization === 'large_stadium' && $existingCapacity >= 50000) {
				$baseTotal *= (100 - $specializationBonus) / 100;
				$specializationApplied = true;
				$specializationEffect = '-' . $specializationBonus . '% Kosten';
			} elseif ($specialization === 'vip' && $tribuneCode === 'vip') {
				$baseTotal *= (100 - $specializationBonus) / 100;
				$specializationApplied = true;
				$specializationEffect = '-' . $specializationBonus . '% Kosten';
			} elseif ($specialization === 'budget') {
				$baseTotal *= (100 - $specializationBonus) / 100;
				$specializationApplied = true;
				$specializationEffect = '-' . $specializationBonus . '% Kosten';
			} elseif ($specialization === 'fast') {
				$constructionTimeBase *= (100 - $specializationBonus) / 100;
				$specializationApplied = true;
				$specializationEffect = '-' . $specializationBonus . '% Bauzeit';
			}

			$relationship = $marketContext['relationships'][(int) $builder['id']] ?? array();
			$completedProjects = max(0, (int) ($relationship['projects_completed'] ?? 0));
			$relationshipDiscount = min(3, $completedProjects);
			if ($relationshipDiscount > 0) {
				$baseTotal *= (100 - $relationshipDiscount) / 100;
			}

			$costRange = max(0, min(30, (int) ($builder['cost_variance_pct'] ?? 0)));
			$timeRange = max(0, min(30, (int) ($builder['time_variance_pct'] ?? 0)));
			$costVariation = self::deterministicOfferVariation($clubId, $builder['id'], $offerKey, 'cost', $costRange);
			$timeVariation = self::deterministicOfferVariation($clubId, $builder['id'], $offerKey, 'time', $timeRange);
			$totalCosts = max(0, (int) round($baseTotal * (100 + $costVariation) / 100));
			$constructionTime = max(1, (int) round($constructionTimeBase * (100 + $timeVariation) / 100));
			$scheduleReliability = max(0, min(100, (int) ($builder['schedule_reliability'] ?? $builder['reliability'] ?? 100)));
			$costReliability = max(0, min(100, (int) ($builder['cost_reliability'] ?? 100)));
			$buildQuality = max(0, min(100, (int) ($builder['build_quality'] ?? 100)));
			$riskScore = (100 - $scheduleReliability) + (100 - $costReliability);

			$offer = array(
						"builder_id" => $builder["id"],
						"builder_name" => $builder["name"],
						"builder_picture" => $builder["picture"],
						"builder_premiumfee" => $builder["premiumfee"],
						"deadline" => getNowAsTimestamp() + $constructionTime * 24 * 3600,
						"deadline_days" => $constructionTime,
						"reliability" => $scheduleReliability,
						"schedule_reliability" => $scheduleReliability,
						"cost_reliability" => $costReliability,
						"build_quality" => $buildQuality,
						"specialization" => $specialization,
						"specialization_applied" => $specializationApplied,
						"specialization_effect" => $specializationEffect,
						"cost_variation" => $costVariation,
						"time_variation" => $timeVariation,
						"risk" => ($riskScore <= 18 ? 'Niedrig' : ($riskScore <= 38 ? 'Mittel' : 'Hoch')),
						"risk_class" => ($riskScore <= 18 ? 'low' : ($riskScore <= 38 ? 'medium' : 'high')),
						"offer_key" => $offerKey,
						"project_hash" => $projectHash,
						"capacity_factor" => $capacityFactor,
						"relationship_projects" => $completedProjects,
						"relationship_volume" => max(0, (int) ($relationship['total_volume'] ?? 0)),
						"relationship_discount" => $relationshipDiscount,
						"relationship_label" => self::getBuilderRelationshipLabel($completedProjects),
						"last_rejected_at" => max(0, (int) ($marketContext['last_rejected'][(int) $builder['id']] ?? 0)),
						"last_completed_at" => max(0, (int) ($relationship['last_completed_at'] ?? 0)),
						"fixedcosts" => $builder["fixedcosts"],
						"costsSideStanding" => $costsSideStanding,
						"costsSideSeats" => $costsSideSeats,
						"costsGrandStanding" => $costsGrandStanding,
						"costsGrandSeats" => $costsGrandSeats,
						"costsVip" => $costsVip,
						"totalCosts" => $totalCosts
					);

			$offers[$builder["id"]] = $offer;
		}
		$result->free();

		// The builder table is the available market, not the number of offers shown
		// to a manager. First determine which companies are interested, then select
		// four with cooldowns and existing business relationships as soft weights.
		if (count($offers) > 4) {
			$interested = array();
			foreach ($offers as $id => $candidate) {
				$interestChance = 38;
				if (!empty($candidate['specialization_applied'])) $interestChance += 18;
				$interestChance += min(12, (int) $candidate['relationship_projects'] * 3);
				$interestRoll = (int) sprintf('%u', crc32($projectHash . '|interest|' . (int) $id)) % 100;
				if ($interestRoll < $interestChance) $interested[$id] = $candidate;
			}
			if (count($interested) >= 4) $offers = $interested;

			$now = getNowAsTimestamp();
			uasort($offers, function($left, $right) use ($clubId, $offerKey, $totalNew, $tribuneCode, $now) {
				$projectKey = (int) $clubId . '|' . (int) $offerKey . '|' . (int) $totalNew . '|' . (string) $tribuneCode;
				$leftRank = sprintf('%u', crc32($projectKey . '|builder|' . (int) $left['builder_id']));
				$rightRank = sprintf('%u', crc32($projectKey . '|builder|' . (int) $right['builder_id']));
				$leftWeight = self::getBuilderSelectionWeight($left, $now);
				$rightWeight = self::getBuilderSelectionWeight($right, $now);
				$leftScore = (float) $leftRank / $leftWeight;
				$rightScore = (float) $rightRank / $rightWeight;
				if ($leftScore === $rightScore) {
					return (int) $left['builder_id'] <=> (int) $right['builder_id'];
				}
				return $leftScore <=> $rightScore;
			});
			$offers = array_slice($offers, 0, 4, true);
		}
		self::recordBuilderOfferSelection($db, $clubId, $offerKey, $projectHash, array_keys($offers));

		if ($offers) {
			$cheapest = min(array_column($offers, 'totalCosts'));
			$fastest = min(array_column($offers, 'deadline_days'));
			$bestQuality = max(array_column($offers, 'build_quality'));
			foreach ($offers as &$offer) {
				$offer['is_cheapest'] = ($offer['totalCosts'] === $cheapest);
				$offer['is_fastest'] = ($offer['deadline_days'] === $fastest);
				$offer['is_best_quality'] = ($offer['build_quality'] === $bestQuality);
				$offer['price_difference'] = $offer['totalCosts'] - $cheapest;
			}
			unset($offer);
		}
		return $offers;
	}

	private static function loadBuilderMarketContext(DbConnection $db, $clubId, $projectHash) {
		$context = array('last_rejected' => array(), 'relationships' => array());
		$clubId = (int) $clubId;
		$now = getNowAsTimestamp();
		$hash = $db->connection->real_escape_string((string) $projectHash);
		try {
			$db->connection->query("UPDATE `stadium_builder_offer_history` SET `status`='rejected',`decided_at`=" . $now
				. " WHERE `team_id`=" . $clubId . " AND `status`='offered' AND `project_hash`<>'" . $hash . "'");
			$res = $db->connection->query("SELECT `builder_id`,MAX(`decided_at`) AS `last_rejected_at`"
				. " FROM `stadium_builder_offer_history` WHERE `team_id`=" . $clubId
				. " AND `status`='rejected' GROUP BY `builder_id`");
			if ($res) {
				while ($row = $res->fetch_assoc()) {
					$context['last_rejected'][(int) $row['builder_id']] = (int) $row['last_rejected_at'];
				}
				$res->free();
			}
		} catch (Throwable $e) {
			// Existing installations keep working before the optional update SQL is imported.
		}

		try {
			$res = $db->connection->query("SELECT `builder_id`,COUNT(*) AS `projects_completed`,"
				. "COALESCE(SUM(`cost_total`),0) AS `total_volume`,MAX(`completed_at`) AS `last_completed_at`"
				. " FROM `stadium_expansion_history` WHERE `team_id`=" . $clubId . " GROUP BY `builder_id`");
			if ($res) {
				while ($row = $res->fetch_assoc()) {
					$context['relationships'][(int) $row['builder_id']] = $row;
				}
				$res->free();
			}
		} catch (Throwable $e) {
			// Relationship bonuses are optional when no history table exists yet.
		}
		return $context;
	}

	private static function recordBuilderOfferSelection(DbConnection $db, $clubId, $offerKey, $projectHash, array $builderIds) {
		if (!$builderIds) return;
		$values = array();
		$now = getNowAsTimestamp();
		$hash = $db->connection->real_escape_string((string) $projectHash);
		foreach ($builderIds as $builderId) {
			$values[] = '(' . (int) $clubId . ',' . (int) $builderId . ',' . (int) $offerKey
				. ",'" . $hash . "','offered'," . $now . ',0)';
		}
		try {
			$db->connection->query("INSERT IGNORE INTO `stadium_builder_offer_history`"
				. " (`team_id`,`builder_id`,`offer_key`,`project_hash`,`status`,`offered_at`,`decided_at`) VALUES "
				. implode(',', $values));
		} catch (Throwable $e) {
			// Offer calculation must remain available before the update SQL is imported.
		}
	}

	public static function markBuilderOfferDecision(DbConnection $db, $clubId, $builderId, $projectHash) {
		$clubId = (int) $clubId;
		$builderId = (int) $builderId;
		$now = getNowAsTimestamp();
		$hash = $db->connection->real_escape_string((string) $projectHash);
		try {
			$db->connection->query("UPDATE `stadium_builder_offer_history` SET `status`=IF(`builder_id`=" . $builderId
				. ",'accepted','rejected'),`decided_at`=" . $now . " WHERE `team_id`=" . $clubId
				. " AND `project_hash`='" . $hash . "' AND `status`='offered'");
		} catch (Throwable $e) {
			// Do not block a valid construction order on optional market history.
		}
	}

	public static function recordCompletedBuilderProject(DbConnection $db, array $construction) {
		$deltas = array_map(static fn($key)=>(int)($construction[$key] ?? 0),
			['p_steh','p_sitz','p_haupt_steh','p_haupt_sitz','p_vip']);
		$capacity = array_sum($deltas);
		$projectType = min($deltas) >= 0 ? 'classic' : (max($deltas) > 0 ? 'conversion' : 'demolition');
		try {
			$db->queryInsert(array(
				'team_id' => (int) ($construction['team_id'] ?? 0),
				'tribune_code' => (string) ($construction['tribune_code'] ?? 'opposite'),
				'project_size' => $projectType,
				'capacity_add' => $capacity,
				'cost_total' => max(0, (int) ($construction['agreed_cost'] ?? 0)),
				'builder_id' => max(0, (int) ($construction['builder_id'] ?? 0)),
				'completed_at' => getNowAsTimestamp()
			), 'stadium_expansion_history');
			$db->connection->query("UPDATE `stadium_builder_offer_history` SET `status`='completed',`decided_at`="
				. getNowAsTimestamp() . " WHERE `team_id`=" . (int) ($construction['team_id'] ?? 0)
				. " AND `builder_id`=" . (int) ($construction['builder_id'] ?? 0) . " AND `status`='accepted'");
		} catch (Throwable $e) {
			// Completion itself is more important than optional relationship history.
		}
	}

	private static function getBuilderSelectionWeight(array $offer, $now) {
		$weight = 100.0;
		$lastRejected = (int) ($offer['last_rejected_at'] ?? 0);
		$lastCompleted = (int) ($offer['last_completed_at'] ?? 0);
		if ($lastRejected > 0 && $lastRejected >= $now - 90 * 86400) $weight *= 0.25;
		if ($lastCompleted > 0 && $lastCompleted >= $now - 180 * 86400) $weight *= 0.15;
		$weight *= 1 + min(0.24, max(0, (int) ($offer['relationship_projects'] ?? 0)) * 0.06);
		return max(1.0, $weight);
	}

	private static function getBuilderRelationshipLabel($projects) {
		$projects = (int) $projects;
		if ($projects >= 5) return 'Sehr gut';
		if ($projects >= 3) return 'Gut';
		if ($projects >= 1) return 'Erprobt';
		return 'Neu';
	}

	private static function calculateCapacityProgressionFactor($existingCapacity, $newCapacity) {
		$remaining = max(0, (int) $newCapacity);
		if ($remaining < 1) return 1.0;
		$current = max(0, (int) $existingCapacity);
		$weighted = 0.0;
		$bands = array(
			array(20000, 1.00), array(35000, 1.10), array(50000, 1.25),
			array(70000, 1.45), array(90000, 1.75), array(105000, 2.10),
			array(120000, 2.60), array(PHP_INT_MAX, 2.60)
		);
		foreach ($bands as $band) {
			if ($remaining < 1) break;
			$upper = (int) $band[0];
			if ($current >= $upper) continue;
			$part = min($remaining, $upper - $current);
			$weighted += $part * (float) $band[1];
			$current += $part;
			$remaining -= $part;
		}
		return $weighted / max(1, (int) $newCapacity);
	}

	private static function deterministicOfferVariation($clubId, $builderId, $offerKey, $type, $range) {
		$range = (int) $range;
		if ($range < 1) return 0;
		$hash = sprintf('%u', crc32((int) $clubId . '|' . (int) $builderId . '|' . (int) $offerKey . '|' . $type));
		return ((int) $hash % ($range * 2 + 1)) - $range;
	}

	public static function calculateConstructionCostOverrun($clubId, array $offer) {
		$reliability = max(0, min(100, (int) ($offer['cost_reliability'] ?? 100)));
		$seed = (int) sprintf('%u', crc32((int) $clubId . '|' . (int) ($offer['builder_id'] ?? 0)
			. '|' . (int) ($offer['offer_key'] ?? 0) . '|overrun'));
		if (($seed % 100) < $reliability) return 0;
		$percent = 3 + (($seed >> 7) % 10);
		return max(0, (int) round((int) ($offer['totalCosts'] ?? 0) * $percent / 100));
	}

	public static function applyPendingConstructionCostOverrun(WebSoccer $websoccer, DbConnection $db, array $construction, bool $withinTransaction = false) {
		$amount = max(0, (int) ($construction['cost_overrun'] ?? 0));
		if ($amount < 1 || !empty($construction['cost_overrun_applied'])) return 0;
		BankAccountDataService::bookDebit($websoccer, $db, (int) $construction['team_id'], $amount,
			'stadium_construction_cost_overrun_transaction_subject',(string)($construction['builder_name'] ?? ''),
			['source_system'=>'stadium','reference_type'=>'stadium_construction','reference_id'=>(int)$construction['id'],
			 'idempotency_key'=>'stadium:overrun:' . (int)$construction['id']],$withinTransaction);
		$db->queryUpdate(array('cost_overrun_applied' => 1), 'stadium_construction', 'id = %d', (int) $construction['id']);
		return $amount;
	}

	public static function calculateNewSectorCondition(array $construction) {
		$quality = max(0, min(100, (int) ($construction['build_quality'] ?? 100)));
		$seed = (int) sprintf('%u', crc32((int) ($construction['id'] ?? 0) . '|quality'));
		if ($quality >= 95) return 100;
		if ($quality >= 85) return 98 + ($seed % 3);
		if ($quality >= 75) return 95 + ($seed % 5);
		return 92 + ($seed % 7);
	}

	/**
	 * Provides the current on-going stadium construction order of a team or NULL of no construction is on-going.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @param int $clubId ID of team.
	 * @return array|NULL the current on-going stadium construction order of a team or NULL of no construction is on-going
	 */
	public static function getCurrentConstructionOrderOfTeam(WebSoccer $websoccer, DbConnection $db, $clubId) {
		$fromTable = "stadium_construction AS C";
		$fromTable .= " INNER JOIN stadium_builder AS B ON B.id = C.builder_id";

		$result = $db->querySelect("C.*, B.name AS builder_name, B.picture AS builder_picture, B.reliability AS builder_reliability",
			$fromTable, "C.team_id = %d", $clubId);
		$order = $result->fetch_array();
		$result->free();

		if ($order) {
			return $order;
		} else {
			return NULL;
		}
	}

	/**
	 * Provides stadium construction orders which are due (i.e. deadline is in the past).
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @return array list of construction orders incl. builder's reliability and user ID.
	 */
	public static function getDueConstructionOrders(WebSoccer $websoccer, DbConnection $db) {
		$fromTable = "stadium_construction AS C";
		$fromTable .= " INNER JOIN stadium_builder AS B ON B.id = C.builder_id";
		$fromTable .= " INNER JOIN verein AS T ON T.id = C.team_id";

		$result = $db->querySelect("C.*, T.user_id AS user_id, B.name AS builder_name, B.reliability AS builder_reliability", $fromTable, "C.deadline <= %d",getNowAsTimestamp());

		$orders = array();
		while ($order = $result->fetch_array()) {
			$orders[] = $order;
		}
		$result->free();

		return $orders;
	}

	/**
	 * Computes costs for upgrading to the next level of a maintenace item (grass, video wall, seats or VIP lounges quality).
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param string $type pitch|videowall|seatsquality|vipquality
	 * @param array $stadium stadium data record.
	 * @return int costs for upgrading to the next level.
	 */
	public static function computeUpgradeCosts(WebSoccer $websoccer, $type, $stadium) {
		$existingLevel = $stadium["level_" . $type];

		if ($existingLevel >= 5) {
			return 0;
		}

		$defaultCosts = array(
			"pitch" => 10000,
			"videowall" => 100000,
			"seatsquality" => 10,
			"vipquality" => 50
		);
		$baseCost = (int) getConfig("stadium_". $type . "_price", isset($defaultCosts[$type]) ? $defaultCosts[$type] : 0);
		if ($baseCost <= 0 && isset($defaultCosts[$type])) {
			$baseCost = $defaultCosts[$type];
		}

		// costs per seat
		if ($type == "seatsquality") {
			$baseCost = $baseCost * ($stadium["places_seats"] + $stadium["places_seats_grand"]);
		} elseif ($type == "vipquality") {
			$baseCost = $baseCost * $stadium["places_vip"];
		}

		// additional charge for levels > 1
		$priceIncrease = (float) getConfig("stadium_maintenance_priceincrease_per_level", 10);
		if ($priceIncrease < 0) {
			$priceIncrease = 10;
		}
		$additionFactor = $priceIncrease * $existingLevel / 100;

		return round($baseCost + $baseCost * $additionFactor);
	}

}
?>
