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
 * Data service for leagues.
 */
class LeagueDataService {

	/**
	 * Provides information about a single league.
	 * Query is cached.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @param int $leagueId ID of league.
	 * @return array data about league or empty array if league could not be found.
	 */
	public static function getLeagueById(WebSoccer $websoccer, DbConnection $db, $leagueId) {
		self::ensureLeagueStructureColumns($db, 'liga');
		$fromTable = "liga AS L";

		// where
		$whereCondition = "L.id = %d";
		$parameters = $leagueId;

		// select
		$columns["L.id"] = "league_id";
		$columns["L.name"] = "league_name";
		$columns["L.kurz"] = "league_short";
		$columns["L.land"] = "league_country";
		$columns["L.logo"] = "league_logo";
		$columns["L.founded_year"] = "league_founded_year";
		$columns["L.visibility_mode"] = "league_visibility_mode";
		$columns["L.league_level"] = "league_level";
		$columns["L.simulation_depth"] = "league_simulation_depth";
		$columns["L.national_cup_eligible"] = "league_national_cup_eligible";
		$columns["L.international_eligible"] = "league_international_eligible";
		$columns["L.public_transfer_access"] = "league_public_transfer_access";
		$columns["L.background_promote_count"] = "league_background_promote_count";
		$columns["L.background_relegate_count"] = "league_background_relegate_count";

		$leagueinfos = $db->queryCachedSelect($columns, $fromTable, $whereCondition, $parameters, 1);
		$league = (isset($leagueinfos[0])) ? $leagueinfos[0] : array();

		return $league;
	}

	/**
	 * Provides leagues in a by country sorted order.
	 * Query is cached.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @return array list of leagues or empty array.
	 */
	public static function getLeaguesSortedByCountry(WebSoccer $websoccer, DbConnection $db) {
		self::ensureLeagueStructureColumns($db, 'liga');
		$fromTable = "liga AS L";

		// where
		// Public selectors contain only playable professional leagues. Admin
		// preview sessions from the AdminCenter may inspect background leagues
		// in the frontend, but disabled and reserve leagues remain hidden.
		$whereCondition = "COALESCE(L.is_reserve, 0) = 0";
		if (!class_exists('LeagueVisibilityService') || !LeagueVisibilityService::isAdminUser($websoccer)) {
			$whereCondition .= " AND COALESCE(L.visibility_mode, 'active') = 'active'";
		} else {
			$whereCondition .= " AND COALESCE(L.visibility_mode, 'active') != 'disabled'";
		}
		$whereCondition .= " ORDER BY league_country ASC, league_name ASC";

		// select
		$columns["L.id"] = "league_id";
		$columns["L.name"] = "league_name";
		$columns["L.kurz"] = "league_short";
		$columns["L.land"] = "league_country";
		$columns["L.logo"] = "league_logo";
		$columns["L.is_reserve"] = "league_is_reserve";
		$columns["L.visibility_mode"] = "league_visibility_mode";
		$columns["L.league_level"] = "league_level";
		$columns["L.simulation_depth"] = "league_simulation_depth";

		return $db->queryCachedSelect($columns, $fromTable, $whereCondition);
	}

	/**
	 * Provide total number of leagues.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @return int total number of leagues.
	 */
	public static function countTotalLeagues(WebSoccer $websoccer, DbConnection $db) {
		$result = $db->querySelect("COUNT(*) AS hits","liga",
				"1=1");
		$leagues = $result->fetch_array();
		$result->free();

		if (isset($leagues["hits"])) {
			return $leagues["hits"];
		}

		return 0;
	}

	/**
	 * Stellt sicher, dass die Tabelle `liga` eine Spalte `logo` hat (Admin-Upload, z. B. Spielerprofil-Statistik).
	 *
	 * @param DbConnection $db
	 * @param string $tableName vollständiger Tabellenname inkl. Präfix, z. B. ws_liga
	 */
	public static function ensureLeagueLogoColumn(DbConnection $db, $tableName) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		$tableName = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $tableName);
		if (!strlen($tableName)) {
			return;
		}
		$res = @$db->connection->query('SHOW COLUMNS FROM `' . $tableName . '` LIKE \'logo\'');
		if ($res && $res->num_rows > 0) {
			$res->free();
		} else {
			if ($res) {
				$res->free();
			}
			@$db->connection->query(
				'ALTER TABLE `' . $tableName . '` ADD COLUMN `logo` VARCHAR(255) NULL DEFAULT NULL AFTER `name`'
			);
		}
		if (defined('UPLOAD_FOLDER')) {
			$dir = rtrim((string) UPLOAD_FOLDER, '/\\') . DIRECTORY_SEPARATOR . 'league';
			if (!is_dir($dir)) {
				@mkdir($dir, 0755, true);
			}
		}
	}

	/**
	 * Ensures league structure meta columns exist on `liga` for admin configuration.
	 *
	 * @param DbConnection $db
	 * @param string $tableName full table name including prefix (e.g. ws_liga)
	 */
	public static function ensureLeagueStructureColumns(DbConnection $db, $tableName) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		$tableName = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $tableName);
		if (!strlen($tableName)) {
			return;
		}

		$ensureCol = function ($col, $ddl) use ($db, $tableName) {
			$col = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $col);
			if (!strlen($col)) {
				return;
			}
			$res = @$db->connection->query('SHOW COLUMNS FROM `' . $tableName . '` LIKE \'' . $col . '\'');
			if ($res && $res->num_rows > 0) {
				$res->free();
				return;
			}
			if ($res) {
				$res->free();
			}
			@$db->connection->query('ALTER TABLE `' . $tableName . '` ADD COLUMN `' . $col . '` ' . $ddl);
		};

		$ensureIdx = function ($idx, $col) use ($db, $tableName) {
			$idx = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $idx);
			$col = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $col);
			if (!strlen($idx) || !strlen($col)) {
				return;
			}
			$res = @$db->connection->query('SHOW INDEX FROM `' . $tableName . '` WHERE Key_name = \'' . $idx . '\'');
			if ($res && $res->num_rows > 0) {
				$res->free();
				return;
			}
			if ($res) {
				$res->free();
			}
			@$db->connection->query('ALTER TABLE `' . $tableName . '` ADD INDEX `' . $idx . '` (`' . $col . '`)');
		};

		$ensureCol('promote_target_league_id', 'int(10) DEFAULT NULL');
		$ensureCol('promote_count', 'tinyint(3) NOT NULL DEFAULT 0');
		$ensureCol('relegate_target_league_id', 'int(10) DEFAULT NULL');
		$ensureCol('relegate_count', 'tinyint(3) NOT NULL DEFAULT 0');
		$ensureCol('founded_year', 'smallint(4) NOT NULL DEFAULT 0');
		$ensureCol('is_reserve', 'tinyint(1) NOT NULL DEFAULT 0');
		$ensureCol('visibility_mode', "varchar(16) NOT NULL DEFAULT 'active'");
		$ensureCol('league_level', 'tinyint(3) NOT NULL DEFAULT 1');
		$ensureCol('simulation_depth', "varchar(32) NOT NULL DEFAULT 'full'");
		$ensureCol('national_cup_eligible', 'tinyint(1) NOT NULL DEFAULT 1');
		$ensureCol('international_eligible', 'tinyint(1) NOT NULL DEFAULT 1');
		$ensureCol('public_transfer_access', 'tinyint(1) NOT NULL DEFAULT 1');
		$ensureCol('scouting_reserve_access', 'tinyint(1) NOT NULL DEFAULT 0');
		$ensureCol('background_promote_count', 'tinyint(3) NOT NULL DEFAULT 0');
		$ensureCol('background_relegate_count', 'tinyint(3) NOT NULL DEFAULT 0');

		$ensureIdx('idx_liga_promote_target', 'promote_target_league_id');
		$ensureIdx('idx_liga_relegate_target', 'relegate_target_league_id');
		$ensureIdx('idx_liga_is_reserve', 'is_reserve');
		$ensureIdx('idx_liga_visibility_mode', 'visibility_mode');
		$ensureIdx('idx_liga_league_level', 'league_level');
		$ensureIdx('idx_liga_national_cup_eligible', 'national_cup_eligible');
	}

}
?>
