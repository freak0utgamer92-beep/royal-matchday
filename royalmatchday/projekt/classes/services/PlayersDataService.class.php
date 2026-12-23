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
 * Data service for players.
 */
class PlayersDataService {

	/**
	 * Ensure `spieler.status` exists (active/disabled flag). Older databases may lack this column.
	 * Default '1' keeps existing rows active when the column is added.
	 *
	 * @param DbConnection $db
	 */
	public static function ensureSpielerStatusColumn(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::_spielerStatusColumnExists($db)) {
			return;
		}
		try {
			$db->executeQuery("ALTER TABLE `spieler` ADD COLUMN `status` enum('1','0') NOT NULL DEFAULT '1'");
		} catch (Throwable $e) {
			$msg = $e->getMessage();
			if (stripos($msg, 'duplicate') !== false && stripos($msg, 'status') !== false) {
				return;
			}
			throw new Exception(
				'spieler.status column missing and ALTER failed: ' . $msg
				. ' | Run manually: ALTER TABLE `spieler` ADD COLUMN `status` enum(\'1\',\'0\') NOT NULL DEFAULT \'1\';',
				0,
				$e
			);
		}
		if (!self::_spielerStatusColumnExists($db)) {
			throw new Exception('spieler.status still missing after ALTER. Check DB user privileges.');
		}
	}

	/**
	 * @param DbConnection $db
	 * @return bool
	 */
	private static function _spielerStatusColumnExists(DbConnection $db) {
		try {
			$res = $db->executeQuery(
				'SELECT COUNT(*) AS c FROM information_schema.COLUMNS '
				. 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'spieler\' AND COLUMN_NAME = \'status\''
			);
			if ($res && ($row = $res->fetch_assoc())) {
				if (method_exists($res, 'free')) {
					$res->free();
				}
				return (int) $row['c'] > 0;
			}
			if ($res && method_exists($res, 'free')) {
				$res->free();
			}
		} catch (Throwable $ignored) {
		}
		$res = $db->executeQuery("SHOW COLUMNS FROM `spieler` LIKE 'status'");
		if (!$res) {
			return FALSE;
		}
		$row = method_exists($res, 'fetch_assoc') ? $res->fetch_assoc() : NULL;
		if (method_exists($res, 'free')) {
			$res->free();
		}
		return is_array($row) && count($row) > 0;
	}

	/**
	 * Tracks which side of a cross-league loan has had a season completed (bit 1 = borrower league, 2 = owner league).
	 *
	 * @param DbConnection $db
	 */
	public static function ensureLendingSeasonAckColumn(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		static $done = false;
		if ($done) {
			return;
		}
		$res = $db->executeQuery("SHOW COLUMNS FROM `spieler` LIKE 'lending_season_ack'");
		$row = ($res && method_exists($res, 'fetch_assoc')) ? $res->fetch_assoc() : null;
		if ($res && method_exists($res, 'free')) {
			$res->free();
		}
		if (is_array($row) && count($row) > 0) {
			$done = true;
			return;
		}
		try {
			$db->executeQuery('ALTER TABLE `spieler` ADD COLUMN `lending_season_ack` TINYINT UNSIGNED NOT NULL DEFAULT 0');
		} catch (Throwable $e) {
			$m = $e->getMessage();
			if (stripos($m, 'Duplicate') === false && stripos($m, 'duplicate') === false) {
				throw $e;
			}
		}
		$done = true;
	}

	/**
	 * Minimum simple-loan length in seasons (admin: lending_seasons_min; legacy: lending_matches_min).
	 *
	 * @return int
	 */
	public static function getLendingSeasonsMin() {
		$v = getConfig('lending_seasons_min');
		if ($v !== null && $v !== '' && $v !== false) {
			return max(1, (int) $v);
		}
		$old = getConfig('lending_matches_min');
		if ($old !== null && $old !== '' && $old !== false) {
			return max(1, (int) $old);
		}
		return 1;
	}

	/**
	 * Maximum simple-loan length in seasons (admin: lending_seasons_max; legacy: lending_matches_max).
	 *
	 * @return int
	 */
	public static function getLendingSeasonsMax() {
		$v = getConfig('lending_seasons_max');
		if ($v !== null && $v !== '' && $v !== false) {
			return max(self::getLendingSeasonsMin(), (int) $v);
		}
		$old = getConfig('lending_matches_max');
		if ($old !== null && $old !== '' && $old !== false) {
			return max(self::getLendingSeasonsMin(), (int) $old);
		}
		return max(self::getLendingSeasonsMin(), 2);
	}

	/**
	 * Provides players of a team, grouped by their positions.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection
	 * @param int $clubId ID of team
	 * @param string $positionSort ASC|DESC - sort order of position.
	 * @param boolean $considerBlocksForCups if TRUE, then consider only blocked matches for cups, not for league matches.
	 * @return array array with key=converted position ID, value=array of players.
	 */
	public static function getPlayersOfTeamByPosition(WebSoccer $websoccer, DbConnection $db, $clubId, $positionSort = 'ASC', $considerBlocksForCups = FALSE, $considerBlocks = TRUE) {
		$columns = array(
				'id' => 'id',
				'vorname' => 'firstname',
				'nachname' => 'lastname',
				'kunstname' => 'pseudonym',
				'verletzt' => 'matches_injured',
				'COALESCE(einzeltraining, \'0\')' => 'einzeltraining',
				'position' => 'position',
				'position_main' => 'position_main',
				'position_second' => 'position_second',
				'position_third' => 'position_third',
				'w_staerke' => 'strength',
				'w_technik' => 'strength_technique',
				'w_kondition' => 'strength_stamina',
				'w_frische' => 'strength_freshness',
				'standard_corner' => 'standard_corner',
				'standard_freekick' => 'standard_freekick',
				'standard_penalty' => 'standard_penalty',
				'w_zufriedenheit' => 'strength_satisfaction',
				'w_selbstvertrauen' => 'self_confidence',
				'w_selbstvertrauen' => 'self_confidence',
				'transfermarkt' => 'transfermarket',
				'nation' => 'player_nationality',
				'picture' => 'picture',
				'sa_tore' => 'st_goals',
				'sa_spiele' => 'st_matches',
				'sa_karten_gelb' => 'st_cards_yellow',
				'sa_karten_gelb_rot' => 'st_cards_yellow_red',
				'sa_karten_rot' => 'st_cards_red',
				'marktwert' => 'marketvalue',
				'vertrag_spiele' => 'contract_matches',
				'form_rating' => 'form_rating'
				);

		// Position attributes (pa_1..pa_8) + global attributes for modern formation UI (OFF/DEF/PAS/TEM etc.).
		for ($pai = 1; $pai <= 8; $pai++) {
			$columns['pa_' . $pai] = 'pa_' . $pai;
		}
		if (class_exists('PlayerGlobalAttributeService')) {
			foreach (PlayerGlobalAttributeService::getAllAttributeKeys() as $gaKey) {
				$dbCol = PlayerGlobalAttributeService::getDbColumnForKey($gaKey);
				$columns[$dbCol] = $dbCol;
			}
		}

		if (getConfig('players_aging') == 'birthday') {
			$ageColumn = 'TIMESTAMPDIFF(YEAR,geburtstag,FROM_UNIXTIME('.(int)getNowAsTimestamp().'))';
		} else {
			$ageColumn = 'age';
		}
		$columns[$ageColumn] = 'age';

		if ($considerBlocksForCups) {
			$columns['gesperrt_cups'] = 'matches_blocked';
		} else if ($considerBlocks) {
			$columns['gesperrt'] = 'matches_blocked';
		}

		$fromTable = 'spieler';
		$whereCondition = 'status = 1 AND verein_id = %d ORDER BY position '. $positionSort . ', position_main ASC, nachname ASC, vorname ASC';
		$result = $db->querySelect($columns, $fromTable, $whereCondition, $clubId);

		$players = array();
		while ($player = $result->fetch_array()) {
			$player['position'] = self::_convertPosition($player['position']);
			$player['player_nationality_filename'] = self::getFlagFilename($player['player_nationality']);
			$player['marketvalue'] = self::getMarketValue($websoccer, $player, '');

			// Compute compact tactical categories for formation UI (OFF/DEF/PAS/TEM).
			$player['attr_off'] = 0;
			$player['attr_def'] = 0;
			$player['attr_pas'] = 0;
			$player['attr_tem'] = 0;
			if (class_exists('PlayerGlobalAttributeService') && class_exists('PlayerAttributeDefinitionService')) {
				try {
					$paRow = array('position_main' => isset($player['position_main']) ? (string) $player['position_main'] : '');
					for ($pai = 1; $pai <= 8; $pai++) {
						$k = 'pa_' . $pai;
						$paRow[$k] = isset($player[$k]) ? (int) $player[$k] : 50;
					}
					$positionAttrRows = PlayerAttributeDefinitionService::getAttributeSlotDisplayRows($paRow);
					$categoryRows = PlayerGlobalAttributeService::getCategoryRowsForPlayer($player, $positionAttrRows);
					foreach ($categoryRows as $cat) {
						if (!is_array($cat) || !isset($cat['id'])) {
							continue;
						}
						$id = (string) $cat['id'];
						$avg = isset($cat['average']) ? (int) $cat['average'] : 0;
						if ($id === 'offensive') {
							$player['attr_off'] = $avg;
						} elseif ($id === 'defensive') {
							$player['attr_def'] = $avg;
						} elseif ($id === 'passen') {
							$player['attr_pas'] = $avg;
						} elseif ($id === 'tempo') {
							$player['attr_tem'] = $avg;
						}
					}
				} catch (\Throwable $ignored) {
					// Keep defaults (0) if attributes are not available.
				}
			}

			$players[$player['position']][] = $player;
		}
		$result->free();

		return $players;
	}

	/**
	 * Provides players of a team.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB Connection.
	 * @param int $clubId ID of team
	 * @param boolean $nationalteam TRUE if team is a national team.
	 * @param boolean $considerBlocksForCups if TRUE, then consider only blocked matches for cups, not for league matches. Irrelevant for national teams.
	 * @return array List of players with key=Player ID, value=player info array.
	 */
	public static function getPlayersOfTeamById(WebSoccer $websoccer, DbConnection $db, $clubId, $nationalteam = FALSE, $considerBlocksForCups = FALSE, $considerBlocks = TRUE) {

		$columns = array(
				'id' => 'id',
				'verein_id' => 'verein_id',
				'vorname' => 'firstname',
				'nachname' => 'lastname',
				'kunstname' => 'pseudonym',
				'verletzt' => 'matches_injured',
				'position' => 'position',
				'position_main' => 'position_main',
				'position_second' => 'position_second',
				'position_third' => 'position_third',
				'w_staerke' => 'strength',
				'w_technik' => 'strength_technic',
				'w_kondition' => 'strength_stamina',
				'w_frische' => 'strength_freshness',
				'w_zufriedenheit' => 'strength_satisfaction',
				'transfermarkt' => 'transfermarket',
				'nation' => 'player_nationality',
				'picture' => 'picture',
				'sa_tore' => 'st_goals',
				'sa_spiele' => 'st_matches',
				'sa_karten_gelb' => 'st_cards_yellow',
				'sa_karten_gelb_rot' => 'st_cards_yellow_red',
				'sa_karten_rot' => 'st_cards_red',
				'note_last' => 'note_last',
				'note_schnitt' => 'note_average',
				'marktwert' => 'marketvalue',
				'vertrag_spiele' => 'contract_matches',
				'vertrag_gehalt' => 'contract_salary',
				'unsellable' => 'unsellable',
				'lending_matches' => 'lending_matches',
				'lending_fee' => 'lending_fee',
				'lending_owner_id' => 'lending_owner_id',
				'position_change_saison_id' => 'position_change_saison_id',
				'position_change_count' => 'position_change_count',
				'potenzial' => 'potential',
				'einzeltraining' => 'einzeltraining',
		);

		if (class_exists('PlayerGlobalAttributeService')) {
			PlayerGlobalAttributeService::ensureSchema($db);
			foreach (PlayerGlobalAttributeService::getAllAttributeKeys() as $gaKey) {
				$dbCol = PlayerGlobalAttributeService::getDbColumnForKey($gaKey);
				$columns[$dbCol] = $dbCol;
			}
		}

		if (getConfig('players_aging') == 'birthday') {
			$ageColumn = 'TIMESTAMPDIFF(YEAR,geburtstag,FROM_UNIXTIME('.(int)getNowAsTimestamp().'))';
		} else {
			$ageColumn = 'age';
		}
		$columns[$ageColumn] = 'age';

		if (!$nationalteam) {
			if ($considerBlocksForCups) {
				$columns['gesperrt_cups'] = 'matches_blocked';
			} elseif ($considerBlocks) {
				$columns['gesperrt'] = 'matches_blocked';
			} else {
				$columns['\'0\''] = 'matches_blocked';
			}

			$fromTable = 'spieler';
			$whereCondition = 'status = 1 AND verein_id = %d';
		} else {
			$columns['gesperrt_nationalteam'] = 'matches_blocked';
			$fromTable = 'spieler AS P';
			$fromTable .= ' INNER JOIN nationalplayer AS NP ON NP.player_id = P.id';
			$whereCondition = 'status = 1 AND NP.team_id = %d';
		}

		$whereCondition .= ' ORDER BY position ASC, position_main ASC, nachname ASC, vorname ASC';

		// Do not artificially cap team player list too low (trainingcamp, youth, etc. need full squad).
		// Keep a high ceiling as a safety net.
		$result = $db->querySelect($columns, $fromTable, $whereCondition, $clubId, 500);

		$players = array();
		$teamId = (int) $clubId;
		while ($player = $result->fetch_array()) {
			$player['position'] = self::_convertPosition($player['position']);
			$player['player_nationality_filename'] = self::getFlagFilename($player['player_nationality']);
			
			// Security: Verify player belongs to this team
			if (!$nationalteam && (int) $player['verein_id'] !== $teamId) {
				continue;
			}
			
			$players[$player['id']] = $player;
		}
		$result->free();

		return $players;
	}

	/**
	 * Provides players who are currently available on the transfer market.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @param string $positionFilter position ID as in DB table.
	 * @param int $startIndex fetch start index.
	 * @param int $entries_per_page number of items to fetch.
	 * @return array list of found players or empty array.
	 */
	public static function getPlayersOnTransferList(WebSoccer $websoccer, DbConnection $db, $startIndex, $entries_per_page, $positionFilter = null, $positionMainFilter = null, $listOptions = null) {

		$opts = is_array($listOptions) ? $listOptions : array();

		$columns['P.id'] = 'id';
		$columns['P.vorname'] = 'firstname';
		$columns['P.nachname'] = 'lastname';
		$columns['P.kunstname'] = 'pseudonym';
		$columns['P.position'] = 'position';
		$columns['P.position_main'] = 'position_main';
		$columns['P.position_second'] = 'position_second';
		$columns['P.position_third'] = 'position_third';

		$columns['P.vertrag_gehalt'] = 'contract_salary';
		$columns['P.vertrag_torpraemie'] = 'contract_goalbonus';
		$columns['P.vertrag_spiele'] = 'contract_matches';

		$columns['P.w_staerke'] = 'strength';
		$columns['P.w_technik'] = 'strength_technique';
		$columns['P.w_kondition'] = 'strength_stamina';
		$columns['P.w_frische'] = 'strength_freshness';
		$columns['P.w_zufriedenheit'] = 'strength_satisfaction';

		$columns['P.transfermarkt'] = 'transfermarket';
		$columns['P.marktwert'] = 'marketvalue';
		$columns['P.transfer_start'] = 'transfer_start';
		$columns['P.transfer_ende'] = 'transfer_deadline';
		$columns['P.transfer_mindestgebot'] = 'min_bid';

		$columns['P.nation'] = 'nationality';
		$columns['P.picture'] = 'picture';
		$columns['P.ps_1'] = 'ps_1';
		$columns['P.ps_2'] = 'ps_2';
		$columns['P.ps_3'] = 'ps_3';

		if (getConfig('players_aging') == 'birthday') {
			$columns['TIMESTAMPDIFF(YEAR,P.geburtstag,CURDATE())'] = 'age';
		} else {
			$columns['P.age'] = 'age';
		}

		$columns['C.id'] = 'team_id';
		$columns['C.name'] = 'team_name';
		$columns['C.bild'] = 'team_logo';

		if (class_exists('PlayerGlobalAttributeService')) {
			PlayerGlobalAttributeService::ensureSchema($db);
			foreach (PlayerGlobalAttributeService::getAllAttributeKeys() as $gaKey) {
				$dbCol = PlayerGlobalAttributeService::getDbColumnForKey($gaKey);
				$columns['P.' . $dbCol] = $dbCol;
			}
		}

		$fromTable = 'spieler AS P';
		$fromTable .= ' LEFT JOIN verein AS C ON C.id = P.verein_id';
		$fromTable .= ' LEFT JOIN liga AS L ON L.id = C.liga_id';

		// Eine gültige Spielerliste darf nicht von der Darstellungsart der Liga
		// abhängen. Hintergrundligen (z. B. Monaco) nehmen normal am Markt teil.
		$whereCondition = 'P.status = 1 AND P.transfermarkt = 1';
		$parameters = array();
		if (class_exists('PlayerAuctionDataService')) {
			$whereCondition = PlayerAuctionDataService::appendExcludeOpenAuctionsSql($whereCondition);
		}

		if ($positionFilter != null) {
			$whereCondition .= ' AND P.position = \'%s\'';
			$parameters[] = $positionFilter;
		}
		if ($positionMainFilter != null) {
			$whereCondition .= ' AND P.position_main = \'%s\'';
			$parameters[] = $positionMainFilter;
		}

		$ageCol = (getConfig('players_aging') == 'birthday')
			? 'TIMESTAMPDIFF(YEAR,P.geburtstag,CURDATE())'
			: 'P.age';

		if (($strengthLimit=PlayerRatingService::parsePublic($opts['min_strength']??null))!==null) {
			$whereCondition .= ' AND P.w_staerke >= %f';
			$parameters[] = PlayerRatingService::filterBoundary($strengthLimit,false);
		}
		if (($strengthLimit=PlayerRatingService::parsePublic($opts['max_strength']??null))!==null) {
			$whereCondition .= ' AND P.w_staerke < %f';
			$parameters[] = PlayerRatingService::filterBoundary($strengthLimit,true);
		}
		if (isset($opts['min_age']) && (int) $opts['min_age'] > 0) {
			$whereCondition .= ' AND ' . $ageCol . ' >= %d';
			$parameters[] = (int) $opts['min_age'];
		}
		if (isset($opts['max_age']) && (int) $opts['max_age'] > 0) {
			$whereCondition .= ' AND ' . $ageCol . ' <= %d';
			$parameters[] = (int) $opts['max_age'];
		}
		if (isset($opts['min_marketvalue']) && (int) $opts['min_marketvalue'] > 0) {
			$whereCondition .= ' AND P.marktwert >= %d';
			$parameters[] = (int) $opts['min_marketvalue'];
		}
		if (isset($opts['max_marketvalue']) && (int) $opts['max_marketvalue'] > 0) {
			$whereCondition .= ' AND P.marktwert <= %d';
			$parameters[] = (int) $opts['max_marketvalue'];
		}
		if (isset($opts['min_salary']) && (int) $opts['min_salary'] > 0) {
			$whereCondition .= ' AND P.vertrag_gehalt >= %d';
			$parameters[] = (int) $opts['min_salary'];
		}
		if (isset($opts['max_salary']) && (int) $opts['max_salary'] > 0) {
			$whereCondition .= ' AND P.vertrag_gehalt <= %d';
			$parameters[] = (int) $opts['max_salary'];
		}

		$listing = isset($opts['listing']) ? (string) $opts['listing'] : 'all';
		if ($listing === 'with_club') {
			$whereCondition .= ' AND P.verein_id > 0';
		} elseif ($listing === 'without_club') {
			$whereCondition .= ' AND (P.verein_id IS NULL OR P.verein_id = 0)';
		}
		$keyword = isset($opts['keyword']) ? trim((string) $opts['keyword']) : '';
		if ($keyword !== '') {
			$keywordLike = '%' . $keyword . '%';
			$whereCondition .= ' AND (P.vorname LIKE \'%s\' OR P.nachname LIKE \'%s\' OR P.kunstname LIKE \'%s\' OR C.name LIKE \'%s\' OR P.nation LIKE \'%s\')';
			$parameters[] = $keywordLike;
			$parameters[] = $keywordLike;
			$parameters[] = $keywordLike;
			$parameters[] = $keywordLike;
			$parameters[] = $keywordLike;
		}

		$playStyle = isset($opts['play_style']) ? trim((string) $opts['play_style']) : '';
		if ($playStyle !== '' && preg_match('/^[a-zA-Z0-9_\\-]{1,48}$/', $playStyle)) {
			$whereCondition .= ' AND (P.ps_1 = \'%s\' OR P.ps_2 = \'%s\' OR P.ps_3 = \'%s\')';
			$parameters[] = $playStyle;
			$parameters[] = $playStyle;
			$parameters[] = $playStyle;
		}

		$sort = isset($opts['sort']) ? (string) $opts['sort'] : 'name_asc';
		switch ($sort) {
			case 'strength_desc':
				$orderBy = 'P.w_staerke DESC, P.nachname ASC, P.vorname ASC, P.id ASC';
				break;
			case 'strength_asc':
				$orderBy = 'P.w_staerke ASC, P.nachname ASC, P.vorname ASC, P.id ASC';
				break;
			case 'marketvalue_desc':
				$orderBy = 'P.marktwert DESC, P.nachname ASC, P.vorname ASC';
				break;
			case 'marketvalue_asc':
				$orderBy = 'P.marktwert ASC, P.nachname ASC, P.vorname ASC';
				break;
			case 'age_asc':
				$orderBy = $ageCol . ' ASC, P.nachname ASC, P.vorname ASC';
				break;
			default:
				$orderBy = 'P.nachname ASC, P.vorname ASC';
		}
		$whereCondition .= ' ORDER BY ' . $orderBy;

		$limit = $startIndex .','. $entries_per_page;
		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters, $limit);

		$players = array();
		while ($player = $result->fetch_array()) {
			$player['position'] = self::_convertPosition($player['position']);
			$player['highestbid'] = TransfermarketDataService::getHighestBidForPlayer($websoccer, $db, $player['id'], $player['transfer_start'], $player['transfer_deadline']);
			$players[] = $player;
		}
		$result->free();

		$ids = array();
		foreach ($players as $pl) {
			$ids[] = (int) $pl['id'];
		}
		$bidMap = count($ids) ? TransfermarketDataService::getBidCountsForPlayers($websoccer, $db, $ids) : array();

		if (class_exists('TransfermarketPresentationService')) {
			$out = array();
			foreach ($players as $pl) {
				$pid = (int) $pl['id'];
				$bc = isset($bidMap[$pid]) ? (int) $bidMap[$pid] : 0;
				$out[] = TransfermarketPresentationService::enrichPlayerForCard($websoccer, $db, $pl, $bc);
			}
			return $out;
		}

		return $players;
	}

	/**
	 * Leihangebote für Transfermarkt-Karten (erweiterte Felder).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function getLendablePlayersForTransferMarketTab(WebSoccer $websoccer, DbConnection $db, $listOptions = null, $limit = 80) {
		$opts = is_array($listOptions) ? $listOptions : array();
		$columns['P.id'] = 'id';
		$columns['P.vorname'] = 'firstname';
		$columns['P.nachname'] = 'lastname';
		$columns['P.kunstname'] = 'pseudonym';
		$columns['P.position'] = 'position';
		$columns['P.position_main'] = 'position_main';
		$columns['P.position_second'] = 'position_second';
		$columns['P.position_third'] = 'position_third';
		$columns['P.w_staerke'] = 'strength';
		$columns['P.w_technik'] = 'strength_technique';
		$columns['P.w_kondition'] = 'strength_stamina';
		$columns['P.w_frische'] = 'strength_freshness';
		$columns['P.w_zufriedenheit'] = 'strength_satisfaction';
		$columns['P.marktwert'] = 'marketvalue';
		$columns['P.nation'] = 'nationality';
		$columns['P.picture'] = 'picture';
		$columns['P.vertrag_gehalt'] = 'contract_salary';
		$columns['P.vertrag_spiele'] = 'contract_matches';
		$columns['P.lending_fee'] = 'lending_fee';
		$columns['P.ps_1'] = 'ps_1';
		$columns['P.ps_2'] = 'ps_2';
		$columns['P.ps_3'] = 'ps_3';
		$columns['C.id'] = 'team_id';
		$columns['C.name'] = 'team_name';
		$columns['C.bild'] = 'team_logo';
		if (getConfig('players_aging') == 'birthday') {
			$columns['TIMESTAMPDIFF(YEAR,P.geburtstag,CURDATE())'] = 'age';
		} else {
			$columns['P.age'] = 'age';
		}
		if (class_exists('PlayerGlobalAttributeService')) {
			PlayerGlobalAttributeService::ensureSchema($db);
			foreach (PlayerGlobalAttributeService::getAllAttributeKeys() as $gaKey) {
				$dbCol = PlayerGlobalAttributeService::getDbColumnForKey($gaKey);
				$columns['P.' . $dbCol] = $dbCol;
			}
		}
		$fromTable = 'spieler AS P LEFT JOIN verein AS C ON C.id = P.verein_id';
		$where = 'P.status = 1 AND P.lending_fee > 0 AND (P.lending_owner_id IS NULL OR P.lending_owner_id = 0)';
		$parameters = array();
		if (isset($opts['db_position']) && strlen((string) $opts['db_position'])) {
			$where .= ' AND P.position = \'%s\'';
			$parameters[] = (string) $opts['db_position'];
		}
		if (isset($opts['position_main']) && strlen((string) $opts['position_main'])) {
			$pm = (string) $opts['position_main'];
			$allowedMain = array('T', 'LV', 'IV', 'RV', 'LM', 'DM', 'ZM', 'OM', 'RM', 'LS', 'MS', 'RS');
			if (in_array($pm, $allowedMain, true)) {
				$where .= ' AND P.position_main = \'%s\'';
				$parameters[] = $pm;
			}
		}
		$ageCol = (getConfig('players_aging') == 'birthday')
			? 'TIMESTAMPDIFF(YEAR,P.geburtstag,CURDATE())'
			: 'P.age';
		if (($strengthLimit=PlayerRatingService::parsePublic($opts['min_strength']??null))!==null) {
			$where .= ' AND P.w_staerke >= %f';
			$parameters[] = PlayerRatingService::filterBoundary($strengthLimit,false);
		}
		if (($strengthLimit=PlayerRatingService::parsePublic($opts['max_strength']??null))!==null) {
			$where .= ' AND P.w_staerke < %f';
			$parameters[] = PlayerRatingService::filterBoundary($strengthLimit,true);
		}
		if (isset($opts['min_age']) && (int) $opts['min_age'] > 0) {
			$where .= ' AND ' . $ageCol . ' >= %d';
			$parameters[] = (int) $opts['min_age'];
		}
		if (isset($opts['max_age']) && (int) $opts['max_age'] > 0) {
			$where .= ' AND ' . $ageCol . ' <= %d';
			$parameters[] = (int) $opts['max_age'];
		}
		if (isset($opts['min_marketvalue']) && (int) $opts['min_marketvalue'] > 0) {
			$where .= ' AND P.marktwert >= %d';
			$parameters[] = (int) $opts['min_marketvalue'];
		}
		if (isset($opts['max_marketvalue']) && (int) $opts['max_marketvalue'] > 0) {
			$where .= ' AND P.marktwert <= %d';
			$parameters[] = (int) $opts['max_marketvalue'];
		}
		if (isset($opts['min_salary']) && (int) $opts['min_salary'] > 0) {
			$where .= ' AND P.vertrag_gehalt >= %d';
			$parameters[] = (int) $opts['min_salary'];
		}
		if (isset($opts['max_salary']) && (int) $opts['max_salary'] > 0) {
			$where .= ' AND P.vertrag_gehalt <= %d';
			$parameters[] = (int) $opts['max_salary'];
		}
		$playStyle = isset($opts['play_style']) ? trim((string) $opts['play_style']) : '';
		if ($playStyle !== '' && preg_match('/^[a-zA-Z0-9_\\-]{1,48}$/', $playStyle)) {
			$where .= ' AND (P.ps_1 = \'%s\' OR P.ps_2 = \'%s\' OR P.ps_3 = \'%s\')';
			$parameters[] = $playStyle;
			$parameters[] = $playStyle;
			$parameters[] = $playStyle;
		}
		$where .= ' ORDER BY P.lending_fee ASC, P.nachname ASC';
		$result = $db->querySelect($columns, $fromTable, $where, $parameters, (int) $limit);
		$players = array();
		while ($player = $result->fetch_array()) {
			$player['position'] = self::_convertPosition($player['position']);
			$player['min_bid'] = 0;
			$player['transfer_start'] = 0;
			$player['transfer_deadline'] = 0;
			$player['highestbid'] = array();
			if (class_exists('TransfermarketPresentationService')) {
				$players[] = TransfermarketPresentationService::enrichPlayerForCard($websoccer, $db, $player, 0);
			} else {
				$players[] = $player;
			}
		}
		$result->free();
		return $players;
	}

	/**
	 * Vertragslose 18+ für Transfermarkt-Karten.
	 *
	 * @param array<string,mixed>|null $listOptions min/max strength, age, marketvalue (wie Transferliste)
	 * @return array<int,array<string,mixed>>
	 */
	public static function getFreeAgentsForTransferMarketTab(WebSoccer $websoccer, DbConnection $db, $listOptions = null, $limit = 80) {
		$opts = is_array($listOptions) ? $listOptions : array();
		$ageCol = (getConfig('players_aging') == 'birthday') ? 'TIMESTAMPDIFF(YEAR,P.geburtstag,CURDATE())' : 'P.age';

		$columns['P.id'] = 'id';
		$columns['P.vorname'] = 'firstname';
		$columns['P.nachname'] = 'lastname';
		$columns['P.kunstname'] = 'pseudonym';
		$columns['P.position'] = 'position';
		$columns['P.position_main'] = 'position_main';
		$columns['P.position_second'] = 'position_second';
		$columns['P.position_third'] = 'position_third';
		$columns['P.w_staerke'] = 'strength';
		$columns['P.w_technik'] = 'strength_technique';
		$columns['P.w_kondition'] = 'strength_stamina';
		$columns['P.w_frische'] = 'strength_freshness';
		$columns['P.w_zufriedenheit'] = 'strength_satisfaction';
		$columns['P.marktwert'] = 'marketvalue';
		$columns['P.nation'] = 'nationality';
		$columns['P.picture'] = 'picture';
		$columns['P.vertrag_gehalt'] = 'contract_salary';
		$columns['P.vertrag_spiele'] = 'contract_matches';
		$columns['P.ps_1'] = 'ps_1';
		$columns['P.ps_2'] = 'ps_2';
		$columns['P.ps_3'] = 'ps_3';
		if (getConfig('players_aging') == 'birthday') {
			$columns['TIMESTAMPDIFF(YEAR,P.geburtstag,CURDATE())'] = 'age';
		} else {
			$columns['P.age'] = 'age';
		}
		if (class_exists('PlayerGlobalAttributeService')) {
			PlayerGlobalAttributeService::ensureSchema($db);
			foreach (PlayerGlobalAttributeService::getAllAttributeKeys() as $gaKey) {
				$dbCol = PlayerGlobalAttributeService::getDbColumnForKey($gaKey);
				$columns['P.' . $dbCol] = $dbCol;
			}
		}

		$fromTable = 'spieler AS P';
		$whereCondition = 'P.status = \'1\' AND (P.verein_id IS NULL OR P.verein_id = 0 OR P.verein_id = \'\') AND ' . $ageCol . ' >= 18';
		$parameters = array();
		if (class_exists('PlayerAuctionDataService')) {
			$whereCondition = PlayerAuctionDataService::appendExcludeOpenAuctionsSql($whereCondition);
		}

		$positionFilter = isset($opts['db_position']) ? (string) $opts['db_position'] : '';
		if ($positionFilter !== '') {
			$whereCondition .= ' AND P.position = \'%s\'';
			$parameters[] = $positionFilter;
		}
		if (isset($opts['position_main']) && strlen((string) $opts['position_main'])) {
			$pm = (string) $opts['position_main'];
			$allowedMain = array('T', 'LV', 'IV', 'RV', 'LM', 'DM', 'ZM', 'OM', 'RM', 'LS', 'MS', 'RS');
			if (in_array($pm, $allowedMain, true)) {
				$whereCondition .= ' AND P.position_main = \'%s\'';
				$parameters[] = $pm;
			}
		}
		if (($strengthLimit=PlayerRatingService::parsePublic($opts['min_strength']??null))!==null) {
			$whereCondition .= ' AND P.w_staerke >= %f';
			$parameters[] = PlayerRatingService::filterBoundary($strengthLimit,false);
		}
		if (($strengthLimit=PlayerRatingService::parsePublic($opts['max_strength']??null))!==null) {
			$whereCondition .= ' AND P.w_staerke < %f';
			$parameters[] = PlayerRatingService::filterBoundary($strengthLimit,true);
		}
		if (isset($opts['min_age']) && (int) $opts['min_age'] > 0) {
			$whereCondition .= ' AND ' . $ageCol . ' >= %d';
			$parameters[] = (int) $opts['min_age'];
		}
		if (isset($opts['max_age']) && (int) $opts['max_age'] > 0) {
			$whereCondition .= ' AND ' . $ageCol . ' <= %d';
			$parameters[] = (int) $opts['max_age'];
		}
		if (isset($opts['min_marketvalue']) && (int) $opts['min_marketvalue'] > 0) {
			$whereCondition .= ' AND P.marktwert >= %d';
			$parameters[] = (int) $opts['min_marketvalue'];
		}
		if (isset($opts['max_marketvalue']) && (int) $opts['max_marketvalue'] > 0) {
			$whereCondition .= ' AND P.marktwert <= %d';
			$parameters[] = (int) $opts['max_marketvalue'];
		}
		if (isset($opts['min_salary']) && (int) $opts['min_salary'] > 0) {
			$whereCondition .= ' AND P.vertrag_gehalt >= %d';
			$parameters[] = (int) $opts['min_salary'];
		}
		if (isset($opts['max_salary']) && (int) $opts['max_salary'] > 0) {
			$whereCondition .= ' AND P.vertrag_gehalt <= %d';
			$parameters[] = (int) $opts['max_salary'];
		}
		$playStyle = isset($opts['play_style']) ? trim((string) $opts['play_style']) : '';
		if ($playStyle !== '' && preg_match('/^[a-zA-Z0-9_\\-]{1,48}$/', $playStyle)) {
			$whereCondition .= ' AND (P.ps_1 = \'%s\' OR P.ps_2 = \'%s\' OR P.ps_3 = \'%s\')';
			$parameters[] = $playStyle;
			$parameters[] = $playStyle;
			$parameters[] = $playStyle;
		}

		$sort = isset($opts['sort']) ? (string) $opts['sort'] : 'strength_desc';
		switch ($sort) {
			case 'strength_asc':
				$orderBy = 'P.w_staerke ASC, P.nachname ASC, P.vorname ASC, P.id ASC';
				break;
			case 'marketvalue_desc':
				$orderBy = 'P.marktwert DESC, P.nachname ASC';
				break;
			case 'marketvalue_asc':
				$orderBy = 'P.marktwert ASC, P.nachname ASC';
				break;
			case 'age_asc':
				$orderBy = $ageCol . ' ASC, P.nachname ASC';
				break;
			case 'name_asc':
				$orderBy = 'P.nachname ASC, P.vorname ASC';
				break;
			default:
				$orderBy = 'P.w_staerke DESC, P.nachname ASC, P.vorname ASC, P.id ASC';
		}
		$whereCondition .= ' ORDER BY ' . $orderBy;

		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters, (int) $limit);
		$raw = array();
		while ($player = $result->fetch_array()) {
			$player['position'] = self::_convertPosition($player['position']);
			$player['team_id'] = 0;
			$player['team_name'] = '';
			$player['team_logo'] = '';
			$player['min_bid'] = 0;
			$player['transfer_start'] = 0;
			$player['transfer_deadline'] = 0;
			$player['highestbid'] = array();
			$raw[] = $player;
		}
		$result->free();
		$ids = array();
		foreach ($raw as $pl) {
			$ids[] = (int) $pl['id'];
		}
		$bidMap = count($ids) ? TransfermarketDataService::getBidCountsForPlayers($websoccer, $db, $ids) : array();
		$players = array();
		foreach ($raw as $player) {
			$pid = (int) $player['id'];
			$bc = isset($bidMap[$pid]) ? (int) $bidMap[$pid] : 0;
			if (class_exists('TransfermarketPresentationService')) {
				$players[] = TransfermarketPresentationService::enrichPlayerForCard($websoccer, $db, $player, $bc);
			} else {
				$players[] = $player;
			}
		}
		return $players;
	}

	/**
	 * Counts number of players who are currently available on the transfer market.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @param string $positionFilter position ID as in DB table.
	 * @return int number of found players. 0 if no players found.
	 */
	public static function countPlayersOnTransferList(WebSoccer $websoccer, DbConnection $db, $positionFilter = null, $positionMainFilter = null, $listOptions = null) {

		$opts = is_array($listOptions) ? $listOptions : array();

		$columns = 'COUNT(*) AS hits';

		$fromTable = 'spieler AS P';
		$fromTable .= ' LEFT JOIN verein AS C ON C.id = P.verein_id';
		$fromTable .= ' LEFT JOIN liga AS L ON L.id = C.liga_id';

		$whereCondition = 'P.status = 1 AND P.transfermarkt = 1';
		$parameters = array();
		if (class_exists('PlayerAuctionDataService')) {
			$whereCondition = PlayerAuctionDataService::appendExcludeOpenAuctionsSql($whereCondition);
		}

		if ($positionFilter != null) {
			$whereCondition .= ' AND P.position = \'%s\'';
			$parameters[] = $positionFilter;
		}
		if ($positionMainFilter != null) {
			$whereCondition .= ' AND P.position_main = \'%s\'';
			$parameters[] = $positionMainFilter;
		}

		$ageCol = (getConfig('players_aging') == 'birthday')
			? 'TIMESTAMPDIFF(YEAR,P.geburtstag,CURDATE())'
			: 'P.age';

		if (($strengthLimit=PlayerRatingService::parsePublic($opts['min_strength']??null))!==null) {
			$whereCondition .= ' AND P.w_staerke >= %f';
			$parameters[] = PlayerRatingService::filterBoundary($strengthLimit,false);
		}
		if (($strengthLimit=PlayerRatingService::parsePublic($opts['max_strength']??null))!==null) {
			$whereCondition .= ' AND P.w_staerke < %f';
			$parameters[] = PlayerRatingService::filterBoundary($strengthLimit,true);
		}
		if (isset($opts['min_age']) && (int) $opts['min_age'] > 0) {
			$whereCondition .= ' AND ' . $ageCol . ' >= %d';
			$parameters[] = (int) $opts['min_age'];
		}
		if (isset($opts['max_age']) && (int) $opts['max_age'] > 0) {
			$whereCondition .= ' AND ' . $ageCol . ' <= %d';
			$parameters[] = (int) $opts['max_age'];
		}
		if (isset($opts['min_marketvalue']) && (int) $opts['min_marketvalue'] > 0) {
			$whereCondition .= ' AND P.marktwert >= %d';
			$parameters[] = (int) $opts['min_marketvalue'];
		}
		if (isset($opts['max_marketvalue']) && (int) $opts['max_marketvalue'] > 0) {
			$whereCondition .= ' AND P.marktwert <= %d';
			$parameters[] = (int) $opts['max_marketvalue'];
		}
		if (isset($opts['min_salary']) && (int) $opts['min_salary'] > 0) {
			$whereCondition .= ' AND P.vertrag_gehalt >= %d';
			$parameters[] = (int) $opts['min_salary'];
		}
		if (isset($opts['max_salary']) && (int) $opts['max_salary'] > 0) {
			$whereCondition .= ' AND P.vertrag_gehalt <= %d';
			$parameters[] = (int) $opts['max_salary'];
		}

		$listing = isset($opts['listing']) ? (string) $opts['listing'] : 'all';
		if ($listing === 'with_club') {
			$whereCondition .= ' AND P.verein_id > 0';
		} elseif ($listing === 'without_club') {
			$whereCondition .= ' AND (P.verein_id IS NULL OR P.verein_id = 0)';
		}
		$keyword = isset($opts['keyword']) ? trim((string) $opts['keyword']) : '';
		if ($keyword !== '') {
			$keywordLike = '%' . $keyword . '%';
			$whereCondition .= ' AND (P.vorname LIKE \'%s\' OR P.nachname LIKE \'%s\' OR P.kunstname LIKE \'%s\' OR C.name LIKE \'%s\' OR P.nation LIKE \'%s\')';
			$parameters[] = $keywordLike;
			$parameters[] = $keywordLike;
			$parameters[] = $keywordLike;
			$parameters[] = $keywordLike;
			$parameters[] = $keywordLike;
		}

		$playStyle = isset($opts['play_style']) ? trim((string) $opts['play_style']) : '';
		if ($playStyle !== '' && preg_match('/^[a-zA-Z0-9_\\-]{1,48}$/', $playStyle)) {
			$whereCondition .= ' AND (P.ps_1 = \'%s\' OR P.ps_2 = \'%s\' OR P.ps_3 = \'%s\')';
			$parameters[] = $playStyle;
			$parameters[] = $playStyle;
			$parameters[] = $playStyle;
		}

		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters);
		$players = $result->fetch_array();
		$result->free();

		if (isset($players['hits'])) {
			return $players['hits'];
		}

		return 0;
	}

	/**
	 * Provides info about player, its team and lender.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB Connection.
	 * @param int $playerId ID of player.
	 * @return array assoc. array with data about player.
	 */
	public static function getPlayerById(WebSoccer $websoccer, DbConnection $db, $playerId) {

		if (class_exists('LanguagesDataService')) {
			LanguagesDataService::ensureSchema($db);
		}
		if (class_exists('PlayerGlobalAttributeService')) {
			PlayerGlobalAttributeService::ensureSchema($db);
		}
		if (class_exists('ReserveTeamsDataService')) {
			try {
				ReserveTeamsDataService::ensureSchema($db);
			} catch (Exception $e) {
				// fail open
			}
		}
		if (class_exists('PlayerConfidenceService')) {
			try {
				PlayerConfidenceService::ensureSchema($db);
			} catch (Exception $e) {
				// fail open
			}
		}
		if (class_exists('PlayerPotentialService')) {
			try {
				PlayerPotentialService::ensureSchema($db);
			} catch (Exception $e) {
				// fail open
			}
		}
		if (class_exists('IndividualTrainingService')) {
			try {
				IndividualTrainingService::ensureSchema($db);
			} catch (Exception $e) {
				// fail open
			}
		}

		$columns['P.id'] = 'player_id';
		$columns['P.vorname'] = 'player_firstname';
		$columns['P.nachname'] = 'player_lastname';
		$columns['P.kunstname'] = 'player_pseudonym';
		if (ExternalPlayerIdentityService::supportsFullName($db)) {
			$columns['P.identity_full_name'] = 'player_identity_full_name';
		}
		$columns['P.position'] = 'player_position';
		$columns['P.position_main'] = 'player_position_main';
		$columns['P.position_second'] = 'player_position_second';
		$columns['P.position_third'] = 'player_position_third';
		$columns['P.geburtstag'] = 'player_birthday';
		$columns['P.nation'] = 'player_nationality';
		$columns['P.team_type'] = 'player_team_type';
		$columns['P.groesse'] = 'player_groesse';
		$columns['P.starker_fuss'] = 'player_starker_fuss';
		$columns['P.picture'] = 'player_picture';

		if (getConfig('players_aging') == 'birthday') {
			$ageColumn = 'TIMESTAMPDIFF(YEAR,P.geburtstag,CURDATE())';
		} else {
			$ageColumn = 'P.age';
		}
		$columns[$ageColumn] = 'player_age';

		$columns['P.verletzt'] = 'player_matches_injured';
		$columns['P.gesperrt'] = 'player_matches_blocked';
		$columns['P.gesperrt_cups'] = 'player_matches_blocked_cups';
		$columns['P.gesperrt_nationalteam'] = 'player_matches_blocked_nationalteam';

		$columns['P.vertrag_gehalt'] = 'player_contract_salary';
		$columns['P.vertrag_spiele'] = 'player_contract_matches';
		$columns['P.last_team_change_date'] = 'player_last_team_change_date';
		$columns['P.vertrag_torpraemie'] = 'player_contract_goalbonus';
		$columns['P.vertrag_einsatzpraemie'] = 'player_contract_appearance_bonus';
		$columns['P.vertrag_vorlagenpraemie'] = 'player_contract_assist_bonus';
		$columns['P.vertrag_titelpraemie'] = 'player_contract_title_bonus';
		$columns['P.vertrag_zu_null_praemie'] = 'player_contract_clean_sheet_bonus';
		$columns['P.vertrag_ausstiegsklausel'] = 'player_contract_release_clause';

		$columns['P.w_staerke'] = 'player_strength';
		$columns['P.w_technik'] = 'player_strength_technique';
		$columns['P.w_kondition'] = 'player_strength_stamina';
		$columns['P.w_frische'] = 'player_strength_freshness';
		$columns['P.w_zufriedenheit'] = 'player_strength_satisfaction';
		$columns['P.w_selbstvertrauen'] = 'player_self_confidence';
		$columns['P.selbstvertrauen_effects'] = 'player_self_confidence_effects';
		$columns['P.standard_corner'] = 'player_standard_corner';
		$columns['P.standard_freekick'] = 'player_standard_freekick';
		$columns['P.standard_penalty'] = 'player_standard_penalty';
		// Marks attributes imported from an FM CSV. The profile uses this marker to
		// display those calculated source values without applying position weights again.
		$columns['P.fminside_attributes_json'] = 'fminside_attributes_json';

		for ($pai = 1; $pai <= 8; $pai++) {
			$columns['P.pa_' . $pai] = 'player_pa_' . $pai;
		}
		if (class_exists('PlayerGlobalAttributeService')) {
			foreach (PlayerGlobalAttributeService::getAllAttributeKeys() as $gaKey) {
				$columns['P.' . PlayerGlobalAttributeService::getDbColumnForKey($gaKey)] = PlayerGlobalAttributeService::getDbColumnForKey($gaKey);
			}
		}

		$columns['P.ps_1'] = 'ps_1';
		$columns['P.ps_2'] = 'ps_2';
		$columns['P.ps_3'] = 'ps_3';

		$columns['P.sa_tore'] = 'player_season_goals';
		$columns['P.sa_assists'] = 'player_season_assists';
		$columns['P.sa_spiele'] = 'player_season_matches';
		$columns['P.sa_karten_gelb'] = 'player_season_yellow';
		$columns['P.sa_karten_gelb_rot'] = 'player_season_yellow_red';
		$columns['P.sa_karten_rot'] = 'player_season_red';

		$columns['P.st_tore'] = 'player_total_goals';
		$columns['P.st_assists'] = 'player_total_assists';
		$columns['P.st_spiele'] = 'player_total_matches';
		$columns['P.st_karten_gelb'] = 'player_total_yellow';
		$columns['P.st_karten_gelb_rot'] = 'player_total_yellow_red';
		$columns['P.st_karten_rot'] = 'player_total_red';


		$columns['P.transfermarkt'] = 'player_transfermarket';
		$columns['P.marktwert'] = 'player_marketvalue';
		$columns['P.potenzial'] = 'player_potenzial';
		$columns['P.potenzial_band_min'] = 'player_potenzial_band_min';
		$columns['P.potenzial_band_max'] = 'player_potenzial_band_max';
		$columns['P.potenzial_trend'] = 'player_potenzial_trend';
		$columns['P.potenzial_trait'] = 'player_potenzial_trait';
		$columns['P.talent_factor'] = 'player_talent_factor';
		$columns['P.form_rating'] = 'player_form_rating';
		$columns['P.development_rate'] = 'player_development_rate';

		$columns['P.transfer_start'] = 'transfer_start';
		$columns['P.transfer_ende'] = 'transfer_end';
		$columns['P.transfer_mindestgebot'] = 'transfer_min_bid';

		$columns['P.history'] = 'player_history';

		// Languages (MVP).
		$columns['P.language_mother'] = 'player_language_mother';
		$columns['P.language_foreign1'] = 'player_language_foreign1';
		$columns['P.language_foreign1_level'] = 'player_language_foreign1_level';
		$columns['P.language_foreign2'] = 'player_language_foreign2';
		$columns['P.language_foreign2_level'] = 'player_language_foreign2_level';
		$columns['P.language_foreign3'] = 'player_language_foreign3';
		$columns['P.language_foreign3_level'] = 'player_language_foreign3_level';
		$columns['P.language_foreign4'] = 'player_language_foreign4';
		$columns['P.language_foreign4_level'] = 'player_language_foreign4_level';
		$columns['P.language_foreign5'] = 'player_language_foreign5';
		$columns['P.language_foreign5_level'] = 'player_language_foreign5_level';

		// Course progress (for later UI / job).
		$columns['P.language_course_slot'] = 'player_language_course_slot';
		$columns['P.language_course_target_level'] = 'player_language_course_target_level';
		$columns['P.language_course_weeks_remaining'] = 'player_language_course_weeks_remaining';
		$columns['P.language_course_weeks_total'] = 'player_language_course_weeks_total';
		$columns['P.language_course_last_week'] = 'player_language_course_last_week';

		$columns['P.unsellable'] = 'player_unsellable';

		$columns['P.lending_owner_id'] = 'lending_owner_id';
		$columns['L.name'] = 'lending_owner_name';
		$columns['P.lending_fee'] = 'lending_fee';
		$columns['P.lending_matches'] = 'lending_matches';

		$columns['C.id'] = 'team_id';
		$columns['C.name'] = 'team_name';
		$columns['C.finanz_budget'] = 'team_budget';
		$columns['C.user_id'] = 'team_user_id_raw';
		$columns['C.is_reserve'] = 'team_is_reserve';
		$columns['C.parent_club_id'] = 'team_parent_club_id';
		$columns['PC.id'] = 'team_parent_id';
		$columns['(CASE WHEN C.is_reserve = 1 THEN COALESCE(PC.user_id, C.user_id) ELSE C.user_id END)'] = 'team_user_id';
		$columns['(CASE WHEN C.is_reserve = 1 THEN COALESCE(PC.id, C.id) ELSE C.id END)'] = 'effective_team_id';

		$columns['(SELECT CONCAT(AVG(S.note), \';\', SUM(S.assists)) FROM spiel_berechnung AS S WHERE S.spieler_id = P.id AND S.minuten_gespielt > 0 AND S.note > 0)'] = 'matches_info';

		$fromTable = 'spieler AS P';
		$fromTable .= ' LEFT JOIN verein AS C ON C.id = P.verein_id';
		$fromTable .= ' LEFT JOIN verein AS PC ON PC.id = C.parent_club_id';
		$fromTable .= ' LEFT JOIN verein AS L ON L.id = P.lending_owner_id';

		$whereCondition = 'P.status = 1 AND P.id = %d';
		$players = $db->queryCachedSelect($columns, $fromTable, $whereCondition, $playerId, 1);
		if (count($players)) {
			$player = $players[0];

			// Defensive fix: if season match counters in `spieler` are stale (e.g. 0),
			// but match reports show appearances, align the displayed "this season" matches.
			// This also unblocks features that depend on this number (e.g. language courses).
			try {
				$teamIdForSeason = isset($player['team_id']) ? (int) $player['team_id'] : 0;
				$playerIdInt = (int) $playerId;
				$dbSeasonMatches = (int) ($player['player_season_matches'] ?? 0);
				$reportedMatches = 0;

				if ($teamIdForSeason > 0) {
					$sRes = $db->querySelect(
						'MAX(saison_id) AS sid',
						'spiel',
						"(spieltyp = 'Ligaspiel') AND saison_id IS NOT NULL AND saison_id > 0 AND (home_verein = %d OR gast_verein = %d)",
						array($teamIdForSeason, $teamIdForSeason),
						1
					);
					$sRow = $sRes->fetch_array();
					$sRes->free();
					$seasonId = (int) ($sRow['sid'] ?? 0);

					if ($seasonId > 0) {
						$cRes = $db->querySelect(
							'COUNT(*) AS hits',
							"spiel_berechnung AS S INNER JOIN spiel AS M ON M.id = S.spiel_id",
							"S.spieler_id = %d AND S.minuten_gespielt > 0 AND M.spieltyp = 'Ligaspiel' AND M.saison_id = %d",
							array($playerIdInt, $seasonId),
							1
						);
						$cRow = $cRes->fetch_array();
						$cRes->free();
						$reportedMatches = (int) ($cRow['hits'] ?? 0);
					}
				}

				$player['player_season_matches_reported'] = $reportedMatches;
				if ($reportedMatches > $dbSeasonMatches) {
					$player['player_season_matches'] = $reportedMatches;
				}
			} catch (\Throwable $ignored) {
				// keep original counters
			}

			if (class_exists('PlayerGlobalAttributeService')) {
				$gaRow = array(
					'id' => (int) $player['player_id'],
					'position' => isset($player['player_position']) ? $player['player_position'] : '',
					'position_main' => isset($player['player_position_main']) ? $player['player_position_main'] : '',
					'marktwert' => isset($player['player_marketvalue']) ? (int) $player['player_marketvalue'] : 0,
					'w_staerke' => isset($player['player_strength']) ? $player['player_strength'] : 50,
					'w_technik' => isset($player['player_strength_technique']) ? $player['player_strength_technique'] : 50,
					'w_kondition' => isset($player['player_strength_stamina']) ? $player['player_strength_stamina'] : 50,
					'w_zufriedenheit' => isset($player['player_strength_satisfaction']) ? $player['player_strength_satisfaction'] : 50,
					'pa_1' => isset($player['player_pa_1']) ? $player['player_pa_1'] : 50,
					'pa_2' => isset($player['player_pa_2']) ? $player['player_pa_2'] : 50,
					'pa_3' => isset($player['player_pa_3']) ? $player['player_pa_3'] : 50,
					'pa_4' => isset($player['player_pa_4']) ? $player['player_pa_4'] : 50,
					'pa_5' => isset($player['player_pa_5']) ? $player['player_pa_5'] : 50,
					'pa_6' => isset($player['player_pa_6']) ? $player['player_pa_6'] : 50,
					'pa_7' => isset($player['player_pa_7']) ? $player['player_pa_7'] : 50,
					'pa_8' => isset($player['player_pa_8']) ? $player['player_pa_8'] : 50
				);
				foreach (PlayerGlobalAttributeService::getAllAttributeKeys() as $gaKey) {
					$dbCol = PlayerGlobalAttributeService::getDbColumnForKey($gaKey);
					$gaRow[$dbCol] = isset($player[$dbCol]) ? $player[$dbCol] : 50;
				}
				$updateCols = PlayerGlobalAttributeService::ensureInitializedForPlayerRow($db, $gaRow);
				if (count($updateCols)) {
					foreach ($updateCols as $k => $v) {
						$player[$k] = $v;
					}
				}
			}

			// Backfill missing language values (MVP) so match penalties can be deterministic.
			if (class_exists('LanguagesDataService')) {
				try {
					LanguagesDataService::ensurePlayerLanguagesInitialized($websoccer, $db, $player);
				} catch (Exception $e) {
					// ignore to keep player page usable
				}
			}

			// If player was loaded from cache, ensure we still have up-to-date language fields immediately.
			// Some environments cache the DB result for the first request; backfill persists to DB,
			// so we re-read language columns once if they are still missing in the current response.
			if (class_exists('LanguagesDataService')) {
				try {
					LanguagesDataService::ensureSchema($db);
					$r2 = $db->querySelect(
						"language_mother,language_foreign1,language_foreign1_level,language_foreign2,language_foreign2_level,language_foreign3,language_foreign3_level,language_foreign4,language_foreign4_level,language_foreign5,language_foreign5_level",
						"spieler",
						"id = %d",
						(int) $playerId,
						1
					);
					$row2 = $r2->fetch_array();
					$r2->free();
					if ($row2) {
						$player['player_language_mother'] = (string) ($row2['language_mother'] ?? '');
						$player['player_language_foreign1'] = (string) ($row2['language_foreign1'] ?? '');
						$player['player_language_foreign1_level'] = (int) ($row2['language_foreign1_level'] ?? 0);
						$player['player_language_foreign2'] = (string) ($row2['language_foreign2'] ?? '');
						$player['player_language_foreign2_level'] = (int) ($row2['language_foreign2_level'] ?? 0);
						$player['player_language_foreign3'] = (string) ($row2['language_foreign3'] ?? '');
						$player['player_language_foreign3_level'] = (int) ($row2['language_foreign3_level'] ?? 0);
						$player['player_language_foreign4'] = (string) ($row2['language_foreign4'] ?? '');
						$player['player_language_foreign4_level'] = (int) ($row2['language_foreign4_level'] ?? 0);
						$player['player_language_foreign5'] = (string) ($row2['language_foreign5'] ?? '');
						$player['player_language_foreign5_level'] = (int) ($row2['language_foreign5_level'] ?? 0);
					}
				} catch (Exception $e) {
					// ignore
				}
			}

			// Derived course display fields (MVP).
			if (class_exists('LanguagesDataService')) {
				$courseSlot = isset($player['player_language_course_slot']) ? (int) $player['player_language_course_slot'] : 0;
				$courseTarget = isset($player['player_language_course_target_level']) ? (int) $player['player_language_course_target_level'] : 0;
				$weeksRemaining = isset($player['player_language_course_weeks_remaining']) ? (int) $player['player_language_course_weeks_remaining'] : 0;
				$weeksTotal = isset($player['player_language_course_weeks_total']) ? (int) $player['player_language_course_weeks_total'] : 0;
				if ($courseSlot > 0 && $courseTarget > 0 && $weeksTotal > 0) {
					$player['player_language_course_months_total'] = LanguagesDataService::weeksToMonthsCeil($weeksTotal);
					$player['player_language_course_months_remaining'] = LanguagesDataService::weeksToMonthsCeil($weeksRemaining);
					$player['player_language_course_months_done'] = max(0,
						((int) $player['player_language_course_months_total']) - ((int) $player['player_language_course_months_remaining']));
				} else {
					$player['player_language_course_months_total'] = 0;
					$player['player_language_course_months_remaining'] = 0;
					$player['player_language_course_months_done'] = 0;
				}
			}

			$player['player_position'] = self::_convertPosition($player['player_position']);
			$player['player_marketvalue'] = self::getMarketValue($websoccer, $player);
			$player['player_nationality_filename'] = self::getFlagFilename($player['player_nationality']);

			$matchesInfo = explode(';', $player['matches_info']);
			if(!is_numeric($matchesInfo[0])) {
				$matchesInfo[0] = (int)$matchesInfo[0];
			}
			$player['player_avg_grade'] = round($matchesInfo[0], 2);
			if (isset($matchesInfo[1])) {
				$player['player_assists'] = $matchesInfo[1];
			} else {
				$player['player_assists'] = 0;
			}

			$player['player_attributes'] = array();
			for ($pai = 1; $pai <= 8; $pai++) {
				$pk = 'player_pa_' . $pai;
				$player['player_attributes']['pa_' . $pai] = isset($player[$pk]) ? (int) $player[$pk] : 50;
			}

			$player['player_playstyles'] = array();
			if (class_exists('PlayerPlayingStyleService') && PlayerPlayingStyleService::isEnabled()) {
				$pmMain = isset($player['player_position_main']) ? $player['player_position_main'] : '';
				$player['player_playstyles'] = PlayerPlayingStyleService::labelsForIds(
					PlayerPlayingStyleService::fromDbRow(array(
						'position_main' => $pmMain,
						'ps_1' => isset($player['ps_1']) ? $player['ps_1'] : '',
						'ps_2' => isset($player['ps_2']) ? $player['ps_2'] : '',
						'ps_3' => isset($player['ps_3']) ? $player['ps_3'] : '',
					))
				);
			}

			if (class_exists('PlayerPotentialService')) {
				try {
					$pid = (int) ($player['player_id'] ?? 0);
					if ($pid > 0) {
						$probe = $db->querySelect('*', 'spieler', 'id = %d', $pid, 1);
						$rawRow = $probe->fetch_array();
						$probe->free();
						if ($rawRow) {
							$age = (int) ($player['player_age'] ?? 0);
							if ($age < 1) {
								$age = PlayerPotentialService::ageFromRow($rawRow);
							}
							$player['player_potenzial'] = PlayerPotentialService::syncSeniorPotentialForProfile($db, $rawRow, $age);
							$player['player_potenzial_band_min'] = (float) ($rawRow['potenzial_band_min'] ?? 0);
							$player['player_potenzial_band_max'] = (float) ($rawRow['potenzial_band_max'] ?? 0);
							$player['player_potenzial_trend'] = (int) ($rawRow['potenzial_trend'] ?? 0);
							$player['player_potenzial_trait'] = (string) ($rawRow['potenzial_trait'] ?? '');
							if (isset($rawRow['talent_factor'])) {
								$player['player_talent_factor'] = (float) $rawRow['talent_factor'];
							}
							if (isset($rawRow['form_rating'])) {
								$player['player_form_rating'] = (float) $rawRow['form_rating'];
							}
							if (isset($rawRow['development_rate'])) {
								$player['player_development_rate'] = (int) $rawRow['development_rate'];
							}
						}
					}
				} catch (Throwable $e) {
					// ignore
				}
			}

		} else {
			$player = array();
		}


		return $player;
	}

	/**
	 * Provides players ranked by number of shot goals in the current season.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @param int $limit Maximum number of players to fetch.
	 * @param int|NULL $leagueId ID of league. If not provided, total top strikers will be returned.
	 * @return array list of found players or empty array if no players exist.
	 */
	public static function getTopStrikers(WebSoccer $websoccer, DbConnection $db, $limit = 20, $leagueId = null) {
		$parameters = array();

		$columns['P.id'] = 'id';
		$columns['P.vorname'] = 'firstname';
		$columns['P.nachname'] = 'lastname';
		$columns['P.kunstname'] = 'pseudonym';

		$columns['P.sa_tore'] = 'goals';
		$columns['P.sa_spiele'] = 'matches';

		$columns['P.transfermarkt'] = 'transfermarket';

		$columns['C.id'] = 'team_id';
		$columns['C.name'] = 'team_name';

		$fromTable = 'spieler AS P';
		$fromTable .= ' LEFT JOIN verein AS C ON C.id = P.verein_id';

		$whereCondition = 'P.status = 1 AND P.sa_tore > 0';
		if ($leagueId != null) {
			$whereCondition .= ' AND liga_id = %d';
			$parameters[] = (int) $leagueId;
		}
		$whereCondition .= ' ORDER BY P.sa_tore DESC, P.sa_spiele ASC';

		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters, $limit);

		$players = array();
		while ($player = $result->fetch_array()) {
			$players[] = $player;
		}
		$result->free();

		return $players;
	}

	/**
	 * Provides players ranked by sum of number of shot goals and assists in the current season.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @param int $limit Maximum number of players to fetch.
	 * @param int|NULL $leagueId ID of league. If not provided, total top strikers will be returned.
	 * @return array list of found players or empty array if no players exist.
	 */
	public static function getTopScorers(WebSoccer $websoccer, DbConnection $db, $limit = 20, $leagueId = null) {
		$parameters = array();

		$columns['P.id'] = 'id';
		$columns['P.vorname'] = 'firstname';
		$columns['P.nachname'] = 'lastname';
		$columns['P.kunstname'] = 'pseudonym';

		$columns['P.sa_tore'] = 'goals';
		$columns['P.sa_assists'] = 'assists';
		$columns['P.sa_spiele'] = 'matches';

		$columns['(P.sa_tore + P.sa_assists)'] = 'score';

		$columns['P.transfermarkt'] = 'transfermarket';

		$columns['C.id'] = 'team_id';
		$columns['C.name'] = 'team_name';

		$fromTable = 'spieler AS P';
		$fromTable .= ' LEFT JOIN verein AS C ON C.id = P.verein_id';

		$whereCondition = 'P.status = \'1\' AND (P.sa_tore + P.sa_assists) > 0';
		if ($leagueId != null) {
			$whereCondition .= ' AND liga_id = %d';
			$parameters[] = (int) $leagueId;
		}
		$whereCondition .= ' ORDER BY score DESC, P.sa_assists DESC, P.sa_tore DESC, P.sa_spiele ASC, P.id ASC';

		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters, $limit);

		$players = array();
		while ($player = $result->fetch_array()) {
			$players[] = $player;
		}
		$result->free();

		return $players;
	}

	/**
	 * Dynamic query to find players by specified criteria.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @param string $firstName Start of first name (case sensitive).
	 * @param string $lastName Start of last name or pseudonym (case sensitive).
	 * @param string $clubName name of team (exact match)
	 * @param string $position position ID as in DB.
	 * @param int $strengthMax Maximum strength value
	 * @param boolean $lendableOnly TRUE if only lendable players shall be returned.
	 * @param int $startIndex fetch start index.
	 * @param int $entries_per_page number of items to fetch.
	 * @return array list of found players or empty array.
	 */
	public static function findPlayers(WebSoccer $websoccer, DbConnection $db,
			$firstName, $lastName, $clubName, $position, $strengthMax, $lendableOnly, $startIndex, $entries_per_page) {

		$columns['P.id'] = 'id';
		$columns['P.vorname'] = 'firstname';
		$columns['P.nachname'] = 'lastname';
		$columns['P.kunstname'] = 'pseudonym';

		$columns['P.position'] = 'position';
		$columns['P.position_main'] = 'position_main';
		$columns['P.position_second'] = 'position_second';

		$columns['P.transfermarkt'] = 'transfermarket';
		$columns['P.unsellable'] = 'unsellable';

		$columns['P.w_staerke'] = 'strength';
		$columns['P.w_technik'] = 'strength_technique';
		$columns['P.w_kondition'] = 'strength_stamina';
		$columns['P.w_frische'] = 'strength_freshness';
		$columns['P.w_zufriedenheit'] = 'strength_satisfaction';

		$columns['P.vertrag_gehalt'] = 'contract_salary';
		$columns['P.vertrag_spiele'] = 'contract_matches';

		$columns['P.lending_owner_id'] = 'lending_owner_id';
		$columns['P.lending_fee'] = 'lending_fee';
		$columns['P.lending_matches'] = 'lending_matches';

		$columns['C.id'] = 'team_id';
		$columns['C.name'] = 'team_name';

		$limit = $startIndex .','. $entries_per_page;
		$result = self::executeFindQuery($websoccer, $db, $columns, $limit, $firstName, $lastName, $clubName, $position, $strengthMax, $lendableOnly);

		$players = array();
		while ($player = $result->fetch_array()) {
			$player['position'] = self::_convertPosition($player['position']);
			$players[] = $player;

		}
		$result->free();

		return $players;

	}

	/**
	 * Counts found players of dynamic query.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @param string $firstName Start of first name (case sensitive).
	 * @param string $lastName Start of last name or pseudonym (case sensitive).
	 * @param string $clubName name of team (exact match)
	 * @param string $position position ID as in DB.
	 * @param int $strengthMax Maximum strength value
	 * @param boolean $lendableOnly TRUE if only lendable players shall be returned.
	 * @return int number of found player. 0 if no players found.
	 */
	public static function findPlayersCount(WebSoccer $websoccer, DbConnection $db,
			$firstName, $lastName, $clubName, $position, $strengthMax, $lendableOnly) {
		$columns = 'COUNT(*) AS hits';

		$result = self::executeFindQuery($websoccer, $db, $columns, 1,
				$firstName, $lastName, $clubName, $position, $strengthMax, $lendableOnly);
		$players = $result->fetch_array();
		$result->free();

		if (isset($players['hits'])) {
			return $players['hits'];
		}

		return 0;
	}

	private static function executeFindQuery(WebSoccer $websoccer, DbConnection $db, $columns, $limit,
			$firstName, $lastName, $clubName, $position, $strengthMax, $lendableOnly) {
		$whereCondition = LeagueVisibilityService::isAdminUser($websoccer)
			? '1=1'
			: 'P.status = 1 AND ' . LeagueVisibilityService::searchLeagueWhere($websoccer, 'L', false);

		$parameters = array();

		$nameCondition = '';
		if ($firstName != null) {
			$firstName = ucfirst($firstName);
			$nameCondition .= ' AND P.vorname LIKE \'%s%%\'';
			$parameters[] = $firstName;
		}

		if ($lastName != null) {
			$lastName = ucfirst($lastName);
			$nameCondition .= ' AND (P.nachname LIKE \'%s%%\' OR P.kunstname LIKE \'%s%%\')';
			$parameters[] = $lastName;
			$parameters[] = $lastName;
		}

		if ($nameCondition !== '') {
			$term = trim((string)$firstName . ' ' . (string)$lastName);
			$whereCondition .= ' AND ((' . substr($nameCondition,5) . ') OR CONCAT_WS(\' \', P.vorname, P.nachname) LIKE \'%s%%\' OR P.kunstname LIKE \'%s%%\'';
			$parameters[] = $term;
			$parameters[] = $term;
			if (ExternalPlayerIdentityService::supportsFullName($db)) {
				$whereCondition .= ' OR P.identity_full_name LIKE \'%%%s%%\'';
				$parameters[] = $term;
			}
			$whereCondition .= ')';
		}

		if ($clubName != null) {
			$whereCondition .= ' AND C.name = \'%s\'';
			$parameters[] = $clubName;
		}

		if ($position != null) {
			$whereCondition .= ' AND P.position = \'%s\'';
			$parameters[] = $position;
		}

		if (($strengthMax=PlayerRatingService::parsePublic($strengthMax))!==null && Config('hide_strength_attributes') !== '1') {
			$strengthMinValue = PlayerRatingService::filterBoundary(max(1,$strengthMax-20),false);
			$strengthMaxValue = PlayerRatingService::filterBoundary($strengthMax,true);

			$whereCondition .= ' AND P.w_staerke >= %f AND P.w_staerke < %f';
			$parameters[] = $strengthMinValue;
			$parameters[] = $strengthMaxValue;
		}

		if ($lendableOnly) {
			$whereCondition .= ' AND P.lending_fee > 0 AND (P.lending_owner_id IS NULL OR P.lending_owner_id = 0)';
		}

		$fromTable = 'spieler AS P';
		$fromTable .= ' LEFT JOIN verein AS C ON C.id = P.verein_id';
		$fromTable .= ' LEFT JOIN liga AS L ON L.id = C.liga_id';

		return $db->querySelect($columns, $fromTable, $whereCondition, $parameters, $limit);
	}

	/**
	 * Groups team roster players into Torwart / Abwehr / Mittelfeld / Sturm by Hauptposition (position_main).
	 * Falls back to coarse position (goaly|defense|midfield|striker) when position_main is empty.
	 *
	 * @param array<int,array<string,mixed>> $players Players as returned by getPlayersOfTeamById (id-keyed).
	 * @return array<string,array<int,array<string,mixed>>> keys: goaly, defense, midfield, striker — each a 0-based list.
	 */
	public static function groupTeamPlayersByMainPositionLine(array $players) {
		$lines = array(
			'goaly' => array(),
			'defense' => array(),
			'midfield' => array(),
			'striker' => array(),
		);
		foreach ($players as $player) {
			$line = self::resolveSquadLineFromMainPosition(
				isset($player['position_main']) ? (string) $player['position_main'] : '',
				isset($player['position']) ? (string) $player['position'] : ''
			);
			$lines[$line][] = $player;
		}
		return $lines;
	}

	/**
	 * @param string $positionMain Fine position code (T, IV, ZM, ...).
	 * @param string $positionGroup Converted group: goaly|defense|midfield|striker.
	 * @return string goaly|defense|midfield|striker
	 */
	public static function resolveSquadLineFromMainPosition($positionMain, $positionGroup) {
		$pm = trim((string) $positionMain);
		if ($pm === 'T') {
			return 'goaly';
		}
		if (in_array($pm, array('LV', 'IV', 'RV'), true)) {
			return 'defense';
		}
		if (in_array($pm, array('LM', 'DM', 'ZM', 'OM', 'RM'), true)) {
			return 'midfield';
		}
		if (in_array($pm, array('LS', 'MS', 'RS'), true)) {
			return 'striker';
		}
		$pg = (string) $positionGroup;
		if ($pg === 'goaly' || $pg === 'defense' || $pg === 'midfield' || $pg === 'striker') {
			return $pg;
		}
		return 'striker';
	}

	/**
	 * Converts DB position ID into ID for view.
	 *
	 * @param string $dbPosition Position ID as in database.
	 * @return string goaly|defense|midfield|striker
	 */
	public static function _convertPosition($dbPosition) {
		switch (strtolower(trim((string) $dbPosition))) {
			case 'torwart':
			case 'torhüter':
			case 'tor':
			case 't':
			case 'tw':
			case 'gk':
			case 'goaly':
			case 'goalkeeper':
				return 'goaly';
			case 'abwehr':
			case 'defense':
			case 'defence':
				return 'defense';
			case 'mittelfeld':
			case 'midfield':
				return 'midfield';
			default:
				return 'striker';
		}

	}

	/**
	 * Provides the canonical market value of a player.
	 *
	 * A positive value stored in `spieler.marktwert` is always authoritative.
	 * The legacy strength formula is only a fallback for incomplete records
	 * without a stored market value. Whether dynamic value development is
	 * enabled must never change the number displayed in profiles or lists.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param array $player Player info array.
	 * @param string $columnPrefix column prefix used in player array.
	 * @return int market value of player.
	 */
	public static function getMarketValue(WebSoccer $websoccer, $player, $columnPrefix = 'player_') {
		unset($websoccer);
		$marketValueKey = $columnPrefix . 'marketvalue';
		$storedMarketValue = isset($player[$marketValueKey]) ? (int) $player[$marketValueKey] : 0;
		if ($storedMarketValue > 0) {
			return self::roundMarketValue($storedMarketValue);
		}
		if (!getConfig('transfermarket_computed_marketvalue')) {
			return self::roundMarketValue(max(0, $storedMarketValue));
		}

		return self::roundMarketValue(self::computeFallbackMarketValue($player, $columnPrefix));
	}

	/**
	 * Rounds senior market values to football-manager-like clean steps.
	 * Values >= 1m use 100k steps, smaller values use 100 € steps.
	 *
	 * @param int|float|string $value raw market value
	 * @return int rounded market value
	 */
	public static function roundMarketValue($value) {
		$value = max(0, (int) round((float) $value));
		if ($value < 1) {
			return 0;
		}
		$step = ($value >= 1000000) ? 100000 : 100;
		return max($step, (int) (round($value / $step) * $step));
	}

	/**
	 * Legacy fallback for imported or newly created records without market value.
	 * This result is never allowed to overwrite a positive stored market value.
	 */
	public static function computeFallbackMarketValue($player, $columnPrefix = 'player_') {
		$strength = isset($player[$columnPrefix . 'strength']) ? (float) $player[$columnPrefix . 'strength'] : 0.0;
		$technique = isset($player[$columnPrefix . 'strength_technique']) ? (float) $player[$columnPrefix . 'strength_technique'] : $strength;
		$stamina = isset($player[$columnPrefix . 'strength_stamina']) ? (float) $player[$columnPrefix . 'strength_stamina'] : $strength;
		$freshness = isset($player[$columnPrefix . 'strength_freshness']) ? (float) $player[$columnPrefix . 'strength_freshness'] : $strength;
		$satisfaction = isset($player[$columnPrefix . 'strength_satisfaction']) ? (float) $player[$columnPrefix . 'strength_satisfaction'] : $strength;

		$weightStrength = (float) getConfig('sim_weight_strength');
		$weightTechnique = (float) getConfig('sim_weight_strengthTech');
		$weightStamina = (float) getConfig('sim_weight_strengthStamina');
		$weightFreshness = (float) getConfig('sim_weight_strengthFreshness');
		$weightSatisfaction = (float) getConfig('sim_weight_strengthSatisfaction');
		$totalWeight = $weightStrength + $weightTechnique + $weightStamina + $weightFreshness + $weightSatisfaction;
		if ($totalWeight <= 0) {
			$totalWeight = 1.0;
			$weightStrength = 1.0;
		}

		$totalStrength = $weightStrength * $strength;
		$totalStrength += $weightTechnique * $technique;
		$totalStrength += $weightStamina * $stamina;
		$totalStrength += $weightFreshness * $freshness;
		$totalStrength += $weightSatisfaction * $satisfaction;
		$totalStrength /= $totalWeight;

		return max(0, (int) round($totalStrength * (float) getConfig('transfermarket_value_per_strength')));
	}

	/**
	 * After any league season is completed: for each active simple loan, record that this league's side
	 * (borrower and/or owner) has finished a season. When both sides have been seen, decrease
	 * remaining loan seasons (DB column lending_matches) by one; at zero return the player to
	 * lending_owner_id. Advanced transfer loan contracts are handled elsewhere.
	 *
	 * @param WebSoccer $websoccer
	 * @param DbConnection $db
	 * @param int $leagueId liga_id of the season that was just completed
	 */
	public static function processSeasonEndLendingAfterLeagueSeasonCompleted(WebSoccer $websoccer, DbConnection $db, $leagueId) {
		if (!getConfig('lending_enabled')) {
			return;
		}
		$completedLeagueId = (int) $leagueId;
		if ($completedLeagueId < 1) {
			return;
		}

		self::ensureLendingSeasonAckColumn($db);
		if (class_exists('AdvancedTransferDataService')) {
			AdvancedTransferDataService::processSeasonEndLoanContracts($websoccer, $db, $completedLeagueId);
		}

		$columns = array(
			'P.id' => 'id',
			'P.lending_matches' => 'lending_matches',
			'P.lending_owner_id' => 'lending_owner_id',
			'P.verein_id' => 'verein_id',
			'P.lending_season_ack' => 'lending_season_ack',
			'P.vorname' => 'vorname',
			'P.nachname' => 'nachname',
			'P.kunstname' => 'kunstname',
			'B.liga_id' => 'borrower_liga',
			'O.liga_id' => 'owner_liga',
		);
		$fromTable = 'spieler AS P INNER JOIN verein AS B ON B.id = P.verein_id INNER JOIN verein AS O ON O.id = P.lending_owner_id';
		// Advanced contracts are processed above. Excluding them here prevents a migrated loan
		// from losing two seasons when lender and borrower finish their leagues.
		$where = 'P.status = \'1\' AND P.lending_owner_id > 0 AND P.lending_matches > 0'
			. ' AND NOT EXISTS (SELECT 1 FROM player_loan_contract AS AL WHERE AL.player_id = P.id AND AL.status = \'active\')';
		$result = $db->querySelect($columns, $fromTable, $where);
		while ($row = $result->fetch_array()) {
			$ack = (int) $row['lending_season_ack'];
			$bLiga = (int) $row['borrower_liga'];
			$oLiga = (int) $row['owner_liga'];
			// Wenn eine Seite keiner Liga zugeordnet ist (z. B. Nationalteam liga_id=0),
			// darf die Laufzeit nicht an der fehlenden Liga „hängenbleiben“.
			if ($oLiga < 1 && $bLiga > 0) {
				$ack |= 2;
			} elseif ($bLiga < 1 && $oLiga > 0) {
				$ack |= 1;
			}

			if ($bLiga === $completedLeagueId && $bLiga > 0) {
				$ack |= 1;
			}
			if ($oLiga === $completedLeagueId && $oLiga > 0) {
				$ack |= 2;
			}

			if ($ack < 3) {
				$db->queryUpdate(array('lending_season_ack' => (string) $ack), 'spieler', 'id = %d', (int) $row['id']);
				continue;
			}

			$newLeft = max(0, (int) $row['lending_matches'] - 1);
			if ($newLeft > 0) {
				$db->queryUpdate(array(
					'lending_matches' => $newLeft,
					'lending_season_ack' => '0',
				), 'spieler', 'id = %d', (int) $row['id']);
				continue;
			}

			$ownerId = (int) $row['lending_owner_id'];
			$borrowerId = (int) $row['verein_id'];
			$upd = array(
				'lending_fee' => 0,
				'lending_matches' => 0,
				'lending_owner_id' => 0,
				'lending_season_ack' => '0',
				'verein_id' => (string) $ownerId,
			);
			$db->queryUpdate($upd, 'spieler', 'id = %d', (int) $row['id']);

			$borrower = TeamsDataService::getTeamSummaryById($websoccer, $db, $borrowerId);
			$lender = TeamsDataService::getTeamSummaryById($websoccer, $db, $ownerId);
			$playerName = strlen($row['kunstname']) ? $row['kunstname'] : $row['vorname'] . ' ' . $row['nachname'];
			$messageData = array(
				'player' => $playerName,
				'borrower' => isset($borrower['team_name']) ? $borrower['team_name'] : '',
				'lender' => isset($lender['team_name']) ? $lender['team_name'] : '',
			);
			$messageKey = 'lending_notification_return';
			$messageType = 'lending_return';
			if (!empty($borrower['user_id'])) {
				NotificationsDataService::createNotification($websoccer, $db, $borrower['user_id'],
					$messageKey, $messageData, $messageType, 'player', 'id=' . (int) $row['id']);
			}
			if (!empty($lender['user_id'])) {
				NotificationsDataService::createNotification($websoccer, $db, $lender['user_id'],
					$messageKey, $messageData, $messageType, 'player', 'id=' . (int) $row['id']);
			}
		}
		$result->free();
	}

	/**
	 * Provides the correct flag file name for specified nationality.
	 * Converts country names to the historic ASCII file names used by the
	 * player-flag directory (for example Oesterreich.png and Tuerkei.png).
	 *
	 * @param string $nationality
	 * @return string fag file name.
	 */
	public static function getFlagFilename($nationality) {
		if (!strlen($nationality)) {
			return $nationality;
		}

		// Do not rely on the source file's character encoding here. The byte
		// notation is unambiguous on all installations and fixes the former
		// broken "??" replacement placeholders.
		return strtr((string) $nationality, array(
			"\xC3\x84" => 'Ae', "\xC3\x96" => 'Oe', "\xC3\x9C" => 'Ue',
			"\xC3\xA4" => 'ae', "\xC3\xB6" => 'oe', "\xC3\xBC" => 'ue',
			"\xC3\x9F" => 'ss',
			"\xC3\xA9" => 'e',  "\xC3\xA8" => 'e',  "\xC3\xAA" => 'e',
			"\xC3\xA1" => 'a',  "\xC3\xA0" => 'a',  "\xC3\xA2" => 'a',
			"\xC3\xB8" => 'o',  "\xC3\x85" => 'Aa', "\xC3\xA5" => 'aa'
		));
	}

}
?>
