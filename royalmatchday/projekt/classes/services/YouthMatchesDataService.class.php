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
 * Data service for youth matches data management.
 */
class YouthMatchesDataService {

	/** @var bool */
	private static $_youthMatchReportTableEnsured = false;

	/**
	 * Tabelle youth_matchreport (gleiche Struktur wie matchreport) bei bestehenden Installationen anlegen.
	 */
	public static function ensureYouthMatchReportTable(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (!$db || !isset($db->connection) || self::$_youthMatchReportTableEnsured) {
			return;
		}
		$res = @$db->connection->query("SHOW TABLES LIKE 'youth_matchreport'");
		if ($res && $res->num_rows > 0) {
			$res->free();
			self::$_youthMatchReportTableEnsured = true;
			return;
		}
		if ($res) {
			$res->free();
		}
		$sql = "CREATE TABLE IF NOT EXISTS `youth_matchreport` (
  `id` int(10) NOT NULL AUTO_INCREMENT,
  `match_id` int(10) DEFAULT NULL,
  `message_id` int(10) DEFAULT NULL,
  `custom_text` varchar(2000) DEFAULT NULL,
  `minute` tinyint(3) DEFAULT NULL,
  `goals` varchar(8) DEFAULT NULL,
  `playernames` varchar(512) DEFAULT NULL,
  `active_home` tinyint(1) DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `youth_matchreport_match_fk` (`match_id`),
  KEY `youth_matchreport_message_fk` (`message_id`),
  CONSTRAINT `youth_matchreport_message_fk` FOREIGN KEY (`message_id`) REFERENCES `spiel_text` (`id`) ON DELETE CASCADE,
  CONSTRAINT `youth_matchreport_match_fk` FOREIGN KEY (`match_id`) REFERENCES `youthmatch` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8";
		@$db->connection->query($sql);
		self::$_youthMatchReportTableEnsured = true;
	}

	/**
	 * Provides information about specified match, incl. all DB table columns plus team name.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @param I18n $i18n messages context.
	 * @param int $matchId ID of match
	 * @throws Exception if match could not be found. Message is "page not found".
	 * @return array assoc. array of match info.
	 */
	public static function getYouthMatchinfoById(WebSoccer $websoccer, DbConnection $db, I18n $i18n, $matchId) {
		self::ensureYouthMatchTacticalSchema($db);
		$columns = "M.*, HOME.name AS home_team_name, GUEST.name AS guest_team_name";
		$fromTable = "youthmatch AS M";
		$fromTable .= " INNER JOIN verein AS HOME ON HOME.id = M.home_team_id";
		$fromTable .= " INNER JOIN verein AS GUEST ON GUEST.id = M.guest_team_id";

		$result = $db->querySelect($columns, $fromTable, "M.id = %d", $matchId);
		$match = $result->fetch_array();
		$result->free();

		if (!$match) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}

		self::_labelYouthMatchTeamNames($match);

		return $match;
	}

	private static function _labelYouthMatchTeamNames(array &$row) {
		if (!class_exists('YouthPlayersDataService')) {
			return;
		}
		foreach (array('home_team', 'guest_team', 'home_team_name', 'guest_team_name') as $k) {
			if (isset($row[$k]) && strlen((string) $row[$k])) {
				$row[$k] = YouthPlayersDataService::appendYouthTeamLabel($row[$k]);
			}
		}
	}

	/**
	 * Provides the number of created matches which involve the specified team and which take place on the same day
	 * as the specified timestamp.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @param int $teamId ID of team.
	 * @param int $timestamp UNIX timestamp.
	 * @return int number of actual matches on the same day of the specified timestamp.
	 */
	public static function countMatchesOfTeamOnSameDay(WebSoccer $websoccer, DbConnection $db, $teamId, $timestamp) {
		$fromTable = "youthmatch";

		$dateObj = new DateTime();
		$dateObj->setTimestamp($timestamp);

		$dateObj->setTime(0, 0, 0);
		$minTimeBoundary = $dateObj->getTimestamp();

		$dateObj->setTime(23, 59, 59);
		$maxTimeBoundary = $dateObj->getTimestamp();

		$result = $db->querySelect("COUNT(*) AS hits", $fromTable,
				"(home_team_id = %d OR guest_team_id = %d) AND matchdate BETWEEN %d AND %d",
				array($teamId, $teamId, $minTimeBoundary, $maxTimeBoundary));
		$rows = $result->fetch_array();
		$result->free();

		if ($rows) {
			return $rows["hits"];
		}

		return 0;
	}

	/**
	 * WHERE-Fragmente für Jugend-Spieleliste (inkl. Freundschaftsspiele, wenn nicht league_only).
	 *
	 * @param string $matchFilter all|league|friendly
	 * @param string $venueFilter all|home|away
	 * @return array{0:string,1:array}
	 */
	private static function _youthMatchesListWhere($teamId, $leagueOnly, $seasonId, $youthLeagueId, $matchFilter, $venueFilter = 'all') {
		$teamId = (int) $teamId;
		$seasonId = (int) $seasonId;
		$youthLeagueId = (int) $youthLeagueId;
		$mf = strtolower(trim((string) $matchFilter));
		if ((int) $leagueOnly === 1) {
			$mf = 'league';
		}
		$params = array($teamId, $teamId);
		$where = '(M.home_team_id = %d OR M.guest_team_id = %d)';
		if ($mf === 'friendly') {
			$where .= ' AND M.youth_league_match = 0';
			if ($seasonId > 0) {
				$where .= ' AND (M.youth_saison_id = ' . $seasonId . ' OR M.youth_saison_id = 0 OR M.youth_saison_id IS NULL)';
			}
		} elseif ($mf === 'league') {
			$where .= ' AND M.youth_league_match = 1';
			if ($seasonId > 0) {
				$where .= ' AND M.youth_saison_id = ' . $seasonId;
			}
			if ($youthLeagueId > 0) {
				$where .= ' AND M.youth_league_id = ' . $youthLeagueId;
			}
		} else {
			if ($seasonId > 0) {
				$where .= ' AND ((M.youth_league_match = 1 AND M.youth_saison_id = ' . $seasonId . ') OR M.youth_league_match = 0)';
				if ($youthLeagueId > 0) {
					$where .= ' AND (M.youth_league_id = ' . $youthLeagueId . ' OR M.youth_league_match = 0)';
				}
			} else {
				if ($youthLeagueId > 0) {
					$where .= ' AND (M.youth_league_id = ' . $youthLeagueId . ' OR M.youth_league_match = 0)';
				}
			}
		}
		$vf = strtolower(trim((string) $venueFilter));
		if ($vf === 'home') {
			$where .= ' AND M.home_team_id = %d';
			$params[] = $teamId;
		} elseif ($vf === 'away') {
			$where .= ' AND M.guest_team_id = %d';
			$params[] = $teamId;
		}
		return array($where, $params);
	}

	/**
	 * Anzahl Jugendspiele für die Liste (Filter: Liga/Freundschaft/Heim/Auswärts).
	 */
	public static function countMatchesOfTeam(WebSoccer $websoccer, DbConnection $db, $teamId, $leagueOnly = FALSE, $seasonId = 0, $youthLeagueId = 0, $matchFilter = 'all', $venueFilter = 'all') {
		list($where, $params) = self::_youthMatchesListWhere($teamId, $leagueOnly, $seasonId, $youthLeagueId, $matchFilter, $venueFilter);
		$fromTable = 'youthmatch AS M';
		$result = $db->querySelect('COUNT(*) AS hits', $fromTable, $where, $params);
		$rows = $result->fetch_array();
		$result->free();
		return ($rows && isset($rows['hits'])) ? (int) $rows['hits'] : 0;
	}

	/**
	 * Provides list of matches of team (including pictures and user info).
	 * Sortierung: zuerst offene Spiele (Anstoß aufsteigend), danach beendete (jüngste zuerst).
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @param int $teamId ID of team.
	 * @param int $startIndex start fetch index.
	 * @param int $entries_per_page number of items to fetch
	 * @return array list of matches or empty array if no matches found.
	 */
	public static function getMatchesOfTeam(WebSoccer $websoccer, DbConnection $db, $teamId, $startIndex, $entries_per_page, $leagueOnly = FALSE, $seasonId = 0, $youthLeagueId = 0, $matchFilter = 'all', $venueFilter = 'all') {
		$fromTable = "youthmatch AS M";
		$fromTable .= " INNER JOIN verein AS HOME ON M.home_team_id = HOME.id";
		$fromTable .= " INNER JOIN verein AS GUEST ON M.guest_team_id = GUEST.id";
		$fromTable .= " LEFT JOIN user AS HOMEUSER ON HOME.user_id = HOMEUSER.id";
		$fromTable .= " LEFT JOIN user AS GUESTUSER ON GUEST.user_id = GUESTUSER.id";
		$fromTable .= " LEFT JOIN youth_league AS YL ON YL.id = M.youth_league_id";

		// select
		$columns["M.id"] = "match_id";
		$columns["HOME.name"] = "home_team";
		$columns["HOME.bild"] = "home_team_picture";
		$columns["HOME.id"] = "home_id";
		$columns["HOMEUSER.id"] = "home_user_id";
		$columns["HOMEUSER.nick"] = "home_user_nick";
		$columns["HOMEUSER.email"] = "home_user_email";
		$columns["HOMEUSER.picture"] = "home_user_picture";
		$columns["GUEST.name"] = "guest_team";
		$columns["GUEST.bild"] = "guest_team_picture";
		$columns["GUEST.id"] = "guest_id";
		$columns["GUESTUSER.id"] = "guest_user_id";
		$columns["GUESTUSER.nick"] = "guest_user_nick";
		$columns["GUESTUSER.email"] = "guest_user_email";
		$columns["GUESTUSER.picture"] = "guest_user_picture";
		$columns["M.home_goals"] = "home_goals";
		$columns["M.guest_goals"] = "guest_goals";
		$columns["M.simulated"] = "simulated";
        if (DatabaseMigrationService::isMigrationApplied($db,'202612130001')) $columns['M.rmd_forfeit']='rmd_forfeit';
		$columns["M.matchdate"] = "date";
		$columns["M.youth_spieltag"] = "youth_spieltag";
		$columns["M.youth_league_match"] = "is_league_match";
		$columns["M.youth_saison_id"] = "youth_saison_id";
		$columns["M.youth_league_id"] = "youth_league_id";
		$columns["YL.name"] = "youth_league_name";

		$matches = array();
		$limit = $startIndex . "," . $entries_per_page;
		list($where, $params) = self::_youthMatchesListWhere($teamId, $leagueOnly, $seasonId, $youthLeagueId, $matchFilter, $venueFilter);
		$where .= " ORDER BY (M.simulated = '1') ASC, IF(M.simulated = '1', -M.matchdate, M.matchdate) ASC";
		$result = $db->querySelect($columns, $fromTable, $where,
				$params, $limit);
		while ($matchinfo = $result->fetch_array()) {
			$matchinfo["home_user_picture"] = UsersDataService::getUserProfilePicture($websoccer, $matchinfo["home_user_picture"], $matchinfo["home_user_email"]);
			$matchinfo["guest_user_picture"] = UsersDataService::getUserProfilePicture($websoccer, $matchinfo["guest_user_picture"], $matchinfo["guest_user_email"]);
			self::_labelYouthMatchTeamNames($matchinfo);
			$matches[] = $matchinfo;
		}
		$result->free();
		return $matches;
	}

	/**
	 * Liveticker für die Anzeige: zuerst youth_matchreport + spiel_text (wie Profis),
	 * sonst Fallback auf alte youthmatch_reportitem-Zeilen.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @param I18n $i18n Messages context.
	 * @param int $matchId ID of match.
	 * @return array Rows wie MatchesDataService::getMatchReportMessages (minute, type, message, goals, active_home, …).
	 */
	public static function getMatchReportItems(WebSoccer $websoccer, DbConnection $db, I18n $i18n, $matchId) {
		self::ensureYouthMatchReportTable($db);
		$matchId = (int) $matchId;
		if ($matchId < 1) {
			return array();
		}

		$fromTable = 'youth_matchreport AS R';
		$fromTable .= ' INNER JOIN spiel_text AS T ON R.message_id = T.id';

		$columns['R.id'] = 'report_id';
		$columns['R.minute'] = 'minute';
		$columns['R.playernames'] = 'playerNames';
		$columns['R.goals'] = 'goals';
		$columns['R.custom_text'] = 'custom_text';
		$columns['T.nachricht'] = 'message';
		$columns['T.aktion'] = 'type';
		$columns['R.active_home'] = 'active_home';

		$whereCondition = 'R.match_id = %d ORDER BY R.minute DESC, R.id DESC';
		$parameters = $matchId;

		$reportmessages = array();
		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters);
		$match = null;

		while ($reportmessage = $result->fetch_array()) {

			$players = self::normalizeTickerPlayersByType(
				isset($reportmessage['type']) ? (string) $reportmessage['type'] : '',
				explode(';', (string) $reportmessage['playerNames'])
			);
			$useCustom = isset($reportmessage['custom_text']) && strlen(trim((string) $reportmessage['custom_text']));
			if (
				$useCustom
				&& class_exists('PlayerPlaystyleTickerService')
				&& PlayerPlaystyleTickerService::looksLikePlaystyleTickerText((string) $reportmessage['custom_text'])
			) {
				$useCustom = false;
			}
			if ($useCustom) {
				$rmsg = (string) $reportmessage['custom_text'];
			} else {
				$rmsg = $reportmessage['message'];
				$rmsg = stripslashes($rmsg);

				$msgKey = strip_tags($rmsg);
				if (hasMessage($msgKey)) {
					$rmsg = getMessage($msgKey);
				}
			}

			$slotPlayers = self::resolveSmartPlayerSlots(
				$useCustom ? (string) $reportmessage['custom_text'] : (string) $reportmessage['message'],
				isset($reportmessage['type']) ? (string) $reportmessage['type'] : '',
				$players
			);
			for ($playerIndex = 1; $playerIndex <= count($slotPlayers); $playerIndex++) {
				$rmsg = str_replace('{sp' . $playerIndex . '}', (string) $slotPlayers[$playerIndex - 1], $rmsg);
			}
			$rmsg = self::replaceTickerAliasPlaceholders(
				$rmsg,
				isset($reportmessage['type']) ? (string) $reportmessage['type'] : '',
				$slotPlayers
			);
			$rmsg = self::sanitizeTickerMessageAfterPlaceholderReplacement($rmsg);

			if (strpos($rmsg, '{ma1}') !== false || strpos($rmsg, '{ma2}') !== false) {
				if ($match == null) {
					$match = self::getYouthMatchinfoById($websoccer, $db, $i18n, $matchId);
				}

				if ($reportmessage['active_home']) {
					$rmsg = str_replace('{ma1}', $match['home_team_name'], $rmsg);
					$rmsg = str_replace('{ma2}', $match['guest_team_name'], $rmsg);
				} else {
					$rmsg = str_replace('{ma1}', $match['guest_team_name'], $rmsg);
					$rmsg = str_replace('{ma2}', $match['home_team_name'], $rmsg);
				}
			}
			if (class_exists('MatchCommentaryTemplateService')
					&& MatchCommentaryTemplateService::hasExtendedPlaceholders($rmsg)) {
				if ($match == null) {
					$match = self::getYouthMatchinfoById($websoccer, $db, $i18n, $matchId);
				}
				$rmsg = MatchCommentaryTemplateService::replaceDisplayPlaceholders(
					$rmsg,
					self::normalizeYouthMatchForTemplate(is_array($match) ? $match : array()),
					$reportmessage
				);
			}

			$reportmessage['message'] = $rmsg;
			MatchTickerViewHelper::applyViewMetadata($reportmessage, $db);
			$reportmessages[] = $reportmessage;
		}
		$result->free();

		if (count($reportmessages) > 0) {
			return $reportmessages;
		}

		$legacy = $db->querySelect('*', 'youthmatch_reportitem', 'match_id = %d ORDER BY minute ASC', $matchId);
		$legacyItems = array();
		while ($item = $legacy->fetch_array()) {
			$message = getMessage($item['message_key']);
			if (strlen($item['message_data'])) {
				$messageData = json_decode($item['message_data'], true);
				if ($messageData) {
					foreach ($messageData as $placeholderName => $placeholderValue) {
						$message = str_replace('{' . $placeholderName . '}',
							htmlspecialchars($placeholderValue, ENT_COMPAT, 'UTF-8'), $message);
					}
				}
			}
			$legacyRow = array(
				'report_id' => -(int) $item['id'],
				'minute' => $item['minute'],
				'playerNames' => '',
				'goals' => '',
				'custom_text' => null,
				'message' => $message,
				'type' => isset($item['message_key']) ? (string) $item['message_key'] : '',
				'active_home' => $item['home_on_ball'],
			);
			MatchTickerViewHelper::applyViewMetadata($legacyRow, $db);
			$legacyItems[] = $legacyRow;
		}
		$legacy->free();

		return array_reverse($legacyItems);
	}

	/**
	 * @param string $type
	 * @param array<int,string> $players
	 * @return array<int,string>
	 */
	private static function normalizeTickerPlayersByType($type, array $players) {
		$type = (string) $type;
		$p = array_values(array_map('trim', $players));
		$sp1 = isset($p[0]) ? (string) $p[0] : '';
		$sp2 = isset($p[1]) ? (string) $p[1] : '';
		$sp3 = isset($p[2]) ? (string) $p[2] : '';
		$sp4 = isset($p[3]) ? (string) $p[3] : '';

		if (preg_match('/^Tor_mit_vorlage(?:_|$)/', $type)) {
			if ($sp3 === '') { $sp3 = $sp2; }
			return array($sp1, $sp2, $sp3, $sp4);
		}
		if (preg_match('/^(?:Freistoss_Hereingabe_|Ecke_(?:Geklaert|Gefangen|Herausgefaustet|Abgefangen|Abschluss_Daneben)|Flanke_|Abseits(?:_|$)|Foul_ohne_Karte$)/', $type)) {
			return array($sp1, $sp2, $sp3, $sp4);
		}
		if (preg_match('/^Tor(?:_|$)/', $type) || preg_match('/^Elfmeter_/', $type) || preg_match('/^Freistoss_/', $type) || preg_match('/^Torschuss_/', $type)) {
			if ($sp3 === '') { $sp3 = $sp2; }
			if ($sp4 === '') { $sp4 = $sp3; }
			return array($sp1, $sp2, $sp3, $sp4);
		}
		if (preg_match('/^Ecke(?:_|$)/', $type)) {
			if ($sp3 === '') { $sp3 = $sp2; }
			return array($sp1, $sp2, $sp3, $sp4);
		}
		return array($sp1, $sp2, $sp3, $sp4);
	}

	/**
	 * Stable slot resolver with strict action-type semantics.
	 * No text-context heuristics to avoid wrong remapping.
	 *
	 * @param string $template
	 * @param string $type
	 * @param array<int,string> $players
	 * @return array<int,string>
	 */
	private static function resolveSmartPlayerSlots($template, $type, array $players) {
		return self::normalizeTickerPlayersByType($type, $players);
	}

	/**
	 * @param string $message
	 * @param string $type
	 * @param array<int,string> $players
	 * @return string
	 */
	private static function replaceTickerAliasPlaceholders($message, $type, array $players) {
		$msg = (string) $message;
		$type = (string) $type;
		$sp1 = isset($players[0]) ? (string) $players[0] : '';
		$sp2 = isset($players[1]) ? (string) $players[1] : '';
		$sp3 = isset($players[2]) ? (string) $players[2] : '';
		$sp4 = isset($players[3]) ? (string) $players[3] : '';

		$map = array(
			'{scorer}' => $sp1,
			'{assist}' => '',
			'{goalie}' => '',
			'{corner_taker}' => '',
			'{corner_target}' => '',
			'{opponent}' => ($sp4 !== '' ? $sp4 : $sp3),
		);

		if (preg_match('/^Tor_mit_vorlage(?:_|$)/', $type)) {
			$map['{assist}'] = $sp2;
			$map['{goalie}'] = $sp3;
		} elseif (preg_match('/^Tor(?:_|$)/', $type) || preg_match('/^Elfmeter_/', $type) || preg_match('/^Freistoss_/', $type) || preg_match('/^Torschuss_/', $type)) {
			$map['{goalie}'] = $sp2;
		} elseif (preg_match('/^Ecke(?:_|$)/', $type)) {
			$map['{corner_taker}'] = $sp1;
			$map['{corner_target}'] = $sp2;
		}

		foreach ($map as $ph => $value) {
			$msg = str_replace($ph, (string) $value, $msg);
		}
		return $msg;
	}

	/**
	 * Cleans up awkward leftovers after empty placeholder replacement,
	 * e.g. "von hat" if assist is missing.
	 *
	 * @param string $message
	 * @return string
	 */
	private static function sanitizeTickerMessageAfterPlaceholderReplacement($message) {
		$msg = (string) $message;

		// dangling preposition before punctuation or end
		$msg = preg_replace('/\b(von|by|from)\s+(?=[\.,!\?:;]|$)/iu', '', $msg);
		// common German leftover after assist removal: "von hat/ist/..."
		$msg = preg_replace('/\bvon\s+(?=(hat|ist|war|wird|kann|konnte|setzt|zieht|schie(?:ß|ss)t|trifft|traf|dr(?:ü|ue)ckt)\b)/iu', '', $msg);
		// common English leftover after assist removal
		$msg = preg_replace('/\b(from|by)\s+(?=(is|was|has|had|can|could|puts|shoots|hits|scores)\b)/iu', '', $msg);
		// tidy spaces around punctuation
		$msg = preg_replace('/\s+([,.;:!?])/u', '$1', $msg);
		$msg = preg_replace('/\s{2,}/u', ' ', $msg);
		return trim((string) $msg);
	}

	/**
	 * Last saved trainer_control (0/1) for this team on the most recent other youth match.
	 */
	public static function getLastYouthTrainerControlForTeam(DbConnection $db, $teamId, $excludeMatchId = 0) {
		self::ensureYouthMatchTacticalSchema($db);
		$teamId = (int) $teamId;
		$excludeMatchId = (int) $excludeMatchId;
		if ($teamId < 1) {
			return 0;
		}
		$params = $excludeMatchId > 0 ? array($teamId, $teamId, $excludeMatchId) : array($teamId, $teamId);
		$where = '(home_team_id = %d OR guest_team_id = %d) AND simulated = \'1\'';
		if ($excludeMatchId > 0) {
			$where .= ' AND id <> %d';
		}
		$where .= ' ORDER BY matchdate DESC, id DESC';
		$result = $db->querySelect(
			'home_team_id, guest_team_id, home_trainer_control, guest_trainer_control',
			'youthmatch',
			$where,
			$params,
			1
		);
		$row = $result->fetch_array();
		$result->free();
		if ($row) {
			if ((int) ($row['home_team_id'] ?? 0) === $teamId) {
				return ((int) ($row['home_trainer_control'] ?? 0) === 1) ? 1 : 0;
			}
			if ((int) ($row['guest_team_id'] ?? 0) === $teamId) {
				return ((int) ($row['guest_trainer_control'] ?? 0) === 1) ? 1 : 0;
			}
		}
		$snapRes = $db->querySelect(
			'trainer_control',
			'aufstellung',
			"verein_id = %d AND match_id IS NULL AND templatename LIKE '__autosave_last_form_y%' ORDER BY datum DESC, id DESC",
			$teamId,
			1
		);
		$snapRow = $snapRes->fetch_array();
		$snapRes->free();
		if ($snapRow && (int) ($snapRow['trainer_control'] ?? 0) === 1) {
			return 1;
		}
		return 0;
	}

	/**
	 * Frühere Jugendbegegnungen zwischen zwei Vereinen (bereits simuliert), neueste zuerst.
	 *
	 * @return array<int,array{id:int,home_team:string,guest_team:string,home_goals:int,guest_goals:int}>
	 */
	public static function getPreviousYouthH2h(WebSoccer $websoccer, DbConnection $db, $clubIdA, $clubIdB, $limit = 4) {
		$clubIdA = (int) $clubIdA;
		$clubIdB = (int) $clubIdB;
		$limit = max(1, min(12, (int) $limit));
		if ($clubIdA < 1 || $clubIdB < 1) {
			return array();
		}
		$fromTable = 'youthmatch AS M';
		$fromTable .= ' INNER JOIN verein AS HOME ON M.home_team_id = HOME.id';
		$fromTable .= ' INNER JOIN verein AS GUEST ON M.guest_team_id = GUEST.id';
		$columns = array();
		$columns['M.id'] = 'id';
		$columns['HOME.name'] = 'home_team';
		$columns['GUEST.name'] = 'guest_team';
		$columns['M.home_goals'] = 'home_goals';
		$columns['M.guest_goals'] = 'guest_goals';
		$whereCondition = 'M.simulated = \'1\' AND ((M.home_team_id = %d AND M.guest_team_id = %d) OR (M.home_team_id = %d AND M.guest_team_id = %d)) ORDER BY M.matchdate DESC, M.id DESC';
		$parameters = array($clubIdA, $clubIdB, $clubIdB, $clubIdA);
		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters, $limit);
		$rows = array();
		while ($row = $result->fetch_array()) {
			$rows[] = $row;
		}
		$result->free();
		return $rows;
	}

	/**
	 * Aktuelle Jugendliga-Saison für einen Verein (höchste youth_saison_id mit Ligaspielen).
	 * Entspricht der Default-Logik auf der Seite „Jugend → Spiele“ (current_only).
	 *
	 * @return int 0 wenn noch keine Ligaspiele existieren
	 */
	public static function getCurrentYouthLeagueSeasonIdForTeam(DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return 0;
		}
		$result = $db->querySelect(
			'MAX(youth_saison_id) AS sid',
			'youthmatch',
			'(home_team_id = %d OR guest_team_id = %d) AND youth_league_match = 1',
			array($teamId, $teamId),
			1
		);
		$row = $result->fetch_array();
		$result->free();
		return (int) ($row['sid'] ?? 0);
	}

	/**
	 * Liga-Kontext für Tabellen/Form: letzte bekannte Jugendliga + Saison aus Ligaspielen.
	 *
	 * @return array{league_id:int,season_id:int}
	 */
	public static function getPrimaryYouthLeagueSeasonContext(DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return array('league_id' => 0, 'season_id' => 0);
		}
		$result = $db->querySelect(
			'M.youth_league_id AS lid, M.youth_saison_id AS sid',
			'youthmatch AS M',
			'(M.home_team_id = %d OR M.guest_team_id = %d) AND M.youth_league_match = 1 AND M.youth_saison_id > 0 ORDER BY M.youth_saison_id DESC, M.matchdate DESC',
			array($teamId, $teamId),
			1
		);
		$row = $result->fetch_array();
		$result->free();
		if (!$row) {
			return array('league_id' => 0, 'season_id' => 0);
		}
		return array(
			'league_id' => (int) ($row['lid'] ?? 0),
			'season_id' => (int) ($row['sid'] ?? 0),
		);
	}

	/**
	 * Letzte fünf Ligaspiele als Buchstaben W/U/N aus Sicht des Vereins (aktuellste zuerst in DB-Abfrage, Ausgabe chronologisch alt→neu).
	 *
	 * @return array<int,string> z. B. array('W','W','D','L','W')
	 * @param int $leagueId optional youth_league_id (nur Ligaspiele dieser Liga)
	 */
	public static function getLastFiveYouthLeagueFormLetters(DbConnection $db, $teamId, $seasonId = 0, $leagueId = 0) {
		$teamId = (int) $teamId;
		$seasonId = (int) $seasonId;
		if ($teamId < 1) {
			return array();
		}
		$where = '(home_team_id = %d OR guest_team_id = %d) AND youth_league_match = 1 AND simulated = \'1\'';
		$params = array($teamId, $teamId);
        if (DatabaseMigrationService::isMigrationApplied($db,'202612130001')) $where .= ' AND rmd_forfeit IS NULL';
		if ($seasonId > 0) {
			$where .= ' AND youth_saison_id = %d';
			$params[] = $seasonId;
		}
		$leagueId = (int) $leagueId;
		if ($leagueId > 0) {
			$where .= ' AND youth_league_id = %d';
			$params[] = $leagueId;
		}
		$where .= ' ORDER BY matchdate DESC, id DESC';
		$result = $db->querySelect(
			'home_team_id, guest_team_id, home_goals, guest_goals',
			'youthmatch',
			$where,
			$params,
			5
		);
		$letters = array();
		while ($row = $result->fetch_array()) {
			$hg = (int) ($row['home_goals'] ?? 0);
			$gg = (int) ($row['guest_goals'] ?? 0);
			$isHome = ((int) ($row['home_team_id'] ?? 0) === $teamId);
			$gf = $isHome ? $hg : $gg;
			$ga = $isHome ? $gg : $hg;
			if ($gf > $ga) {
				$letters[] = 'W';
			} elseif ($gf < $ga) {
				$letters[] = 'L';
			} else {
				$letters[] = 'D';
			}
		}
		$result->free();
		return array_reverse($letters);
	}

	/**
	 * Letzte fünf Ligaspiele mit Gegner (für Hover-Text), chronologisch alt → neu.
	 *
	 * @return array<int,array{letter:string,opponent:string,for:int,against:int}>
	 */
	public static function getLastFiveYouthLeagueFormEntries(DbConnection $db, $teamId, $seasonId = 0, $leagueId = 0) {
		$teamId = (int) $teamId;
		$seasonId = (int) $seasonId;
		$leagueId = (int) $leagueId;
		if ($teamId < 1 || !$db || !isset($db->connection)) {
			return array();
		}
		$sql = 'SELECT M.home_team_id, M.guest_team_id, M.home_goals, M.guest_goals,'
			. ' HV.name AS home_name, GV.name AS guest_name'
			. ' FROM `youthmatch` AS M'
			. ' INNER JOIN `verein` AS HV ON HV.id = M.home_team_id'
			. ' INNER JOIN `verein` AS GV ON GV.id = M.guest_team_id'
			. ' WHERE (M.home_team_id = ' . $teamId . ' OR M.guest_team_id = ' . $teamId . ')'
			. " AND M.youth_league_match = 1 AND M.simulated = '1'";
		if ($seasonId > 0) {
			$sql .= ' AND M.youth_saison_id = ' . $seasonId;
		}
		if ($leagueId > 0) {
			$sql .= ' AND M.youth_league_id = ' . $leagueId;
		}
		$sql .= ' ORDER BY M.matchdate DESC, M.id DESC LIMIT 5';
		$res = @$db->connection->query($sql);
		if (!$res) {
			return array();
		}
		$rows = array();
		while ($row = $res->fetch_assoc()) {
			$hg = (int) ($row['home_goals'] ?? 0);
			$gg = (int) ($row['guest_goals'] ?? 0);
			$hid = (int) ($row['home_team_id'] ?? 0);
			$isHome = ($hid === $teamId);
			$gf = $isHome ? $hg : $gg;
			$ga = $isHome ? $gg : $hg;
			if ($gf > $ga) {
				$letter = 'W';
			} elseif ($gf < $ga) {
				$letter = 'L';
			} else {
				$letter = 'D';
			}
			$opp = $isHome ? (string) ($row['guest_name'] ?? '') : (string) ($row['home_name'] ?? '');
			$rows[] = array(
				'letter' => $letter,
				'opponent' => $opp,
				'for' => $gf,
				'against' => $ga,
			);
		}
		$res->free();
		return array_reverse($rows);
	}

	/**
	 * Next not-yet-simulated youth match for team (by kickoff, ascending).
	 * Ligaspiele der aktuellen youth_saison_id sowie alle anstehenden Freundschaftsspiele (youth_league_match = 0).
	 *
	 * @return array|null row with keys like getMatchesOfTeam or null
	 */
	public static function getNextYouthMatchForTeam(WebSoccer $websoccer, DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return null;
		}
		$seasonId = self::getCurrentYouthLeagueSeasonIdForTeam($db, $teamId);
		$fromTable = 'youthmatch AS M';
		$fromTable .= ' INNER JOIN verein AS HOME ON M.home_team_id = HOME.id';
		$fromTable .= ' INNER JOIN verein AS GUEST ON M.guest_team_id = GUEST.id';
		$fromTable .= ' LEFT JOIN user AS HOMEUSER ON HOME.user_id = HOMEUSER.id';
		$fromTable .= ' LEFT JOIN user AS GUESTUSER ON GUEST.user_id = GUESTUSER.id';
		$fromTable .= ' LEFT JOIN youth_league AS YL ON YL.id = M.youth_league_id';
		$columns = self::_youthMatchSummaryColumns();
		$where = '(M.home_team_id = %d OR M.guest_team_id = %d) AND M.simulated != \'1\'';
		$params = array($teamId, $teamId);
        if (DatabaseMigrationService::isMigrationApplied($db,'202612130001')) $columns['M.rmd_forfeit']='rmd_forfeit';
		if ($seasonId > 0) {
			$where .= ' AND ((M.youth_league_match = 1 AND M.youth_saison_id = %d) OR M.youth_league_match = 0)';
			$params[] = $seasonId;
		}
		$where .= ' ORDER BY M.matchdate ASC, M.id ASC';
		$result = $db->querySelect(
			$columns,
			$fromTable,
			$where,
			$params,
			1
		);
		$row = $result->fetch_array();
		$result->free();
		if (!$row) {
			return null;
		}
		$row['home_user_picture'] = UsersDataService::getUserProfilePicture($websoccer, $row['home_user_picture'], $row['home_user_email']);
		$row['guest_user_picture'] = UsersDataService::getUserProfilePicture($websoccer, $row['guest_user_picture'], $row['guest_user_email']);
		self::_labelYouthMatchTeamNames($row);
		return $row;
	}

	/**
	 * Most recent simulated youth match for team.
	 * Ligaspiele der aktuellen youth_saison_id sowie Freundschaftsspiele (letztes beendetes Spiel insgesamt).
	 *
	 * @return array|null row with keys like getMatchesOfTeam or null
	 */
	public static function getLastCompletedYouthMatchForTeam(WebSoccer $websoccer, DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return null;
		}
		$seasonId = self::getCurrentYouthLeagueSeasonIdForTeam($db, $teamId);
		$fromTable = 'youthmatch AS M';
		$fromTable .= ' INNER JOIN verein AS HOME ON M.home_team_id = HOME.id';
		$fromTable .= ' INNER JOIN verein AS GUEST ON M.guest_team_id = GUEST.id';
		$fromTable .= ' LEFT JOIN user AS HOMEUSER ON HOME.user_id = HOMEUSER.id';
		$fromTable .= ' LEFT JOIN user AS GUESTUSER ON GUEST.user_id = GUESTUSER.id';
		$fromTable .= ' LEFT JOIN youth_league AS YL ON YL.id = M.youth_league_id';
		$columns = self::_youthMatchSummaryColumns();
		$where = '(M.home_team_id = %d OR M.guest_team_id = %d) AND M.simulated = \'1\'';
		$params = array($teamId, $teamId);
        if (DatabaseMigrationService::isMigrationApplied($db,'202612130001')) $columns['M.rmd_forfeit']='rmd_forfeit';
		if ($seasonId > 0) {
			$where .= ' AND ((M.youth_league_match = 1 AND M.youth_saison_id = %d) OR M.youth_league_match = 0)';
			$params[] = $seasonId;
		}
		$where .= ' ORDER BY M.matchdate DESC, M.id DESC';
		$result = $db->querySelect(
			$columns,
			$fromTable,
			$where,
			$params,
			1
		);
		$row = $result->fetch_array();
		$result->free();
		if (!$row) {
			return null;
		}
		$row['home_user_picture'] = UsersDataService::getUserProfilePicture($websoccer, $row['home_user_picture'], $row['home_user_email']);
		$row['guest_user_picture'] = UsersDataService::getUserProfilePicture($websoccer, $row['guest_user_picture'], $row['guest_user_email']);
		self::_labelYouthMatchTeamNames($row);
		return $row;
	}

	/**
	 * Fehlende Spalten für Jugend-Taktik/Aufstellung (wie SaveYouthFormationController).
	 * Muss vor SELECTs auf home_trainer_control & Co. laufen.
	 */
	public static function ensureYouthMatchTacticalSchema(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (!$db || !isset($db->connection)) {
			return;
		}
		$hasColumn = function ($column) use ($db) {
			$escaped = (string) $column;
			if (method_exists($db->connection, 'real_escape_string')) {
				$escaped = $db->connection->real_escape_string((string) $column);
			} else {
				$escaped = addslashes((string) $column);
			}
			$res = @$db->connection->query("SHOW COLUMNS FROM `youthmatch` LIKE '" . $escaped . "'");
			if (!$res) {
				return false;
			}
			$exists = ($res->num_rows > 0);
			$res->free();
			return $exists;
		};

		$defs = array(
			'home_setup' => "varchar(24) DEFAULT NULL",
			'guest_setup' => "varchar(24) DEFAULT NULL",
			'home_formation_preset' => "varchar(24) DEFAULT ''",
			'guest_formation_preset' => "varchar(24) DEFAULT ''",
			'home_offensive' => "tinyint(3) DEFAULT 60",
			'guest_offensive' => "tinyint(3) DEFAULT 60",
			'home_longpasses' => "enum('1','0') DEFAULT '0'",
			'guest_longpasses' => "enum('1','0') DEFAULT '0'",
			'home_counterattacks' => "enum('1','0') DEFAULT '0'",
			'guest_counterattacks' => "enum('1','0') DEFAULT '0'",
			'home_tactic_def' => "varchar(24) DEFAULT 'deep_line'",
			'guest_tactic_def' => "varchar(24) DEFAULT 'deep_line'",
			'home_tactic_mid' => "varchar(24) DEFAULT 'short_passing'",
			'guest_tactic_mid' => "varchar(24) DEFAULT 'short_passing'",
			'home_tactic_att' => "varchar(24) DEFAULT 'wings'",
			'guest_tactic_att' => "varchar(24) DEFAULT 'wings'",
			'home_press_def' => "tinyint(1) NOT NULL DEFAULT 1",
			'guest_press_def' => "tinyint(1) NOT NULL DEFAULT 1",
			'home_press_mid' => "tinyint(1) NOT NULL DEFAULT 1",
			'guest_press_mid' => "tinyint(1) NOT NULL DEFAULT 1",
			'home_press_att' => "tinyint(1) NOT NULL DEFAULT 1",
			'guest_press_att' => "tinyint(1) NOT NULL DEFAULT 1",
			'home_freekickplayer' => "int(10) DEFAULT NULL",
			'guest_freekickplayer' => "int(10) DEFAULT NULL",
			'home_corner_left_player' => "int(10) DEFAULT NULL",
			'guest_corner_left_player' => "int(10) DEFAULT NULL",
			'home_corner_right_player' => "int(10) DEFAULT NULL",
			'guest_corner_right_player' => "int(10) DEFAULT NULL",
			'home_freekick_left_player' => "int(10) DEFAULT NULL",
			'guest_freekick_left_player' => "int(10) DEFAULT NULL",
			'home_freekick_right_player' => "int(10) DEFAULT NULL",
			'guest_freekick_right_player' => "int(10) DEFAULT NULL",
			'home_penalty_player' => "int(10) DEFAULT NULL",
			'guest_penalty_player' => "int(10) DEFAULT NULL",
			'home_trainer_control' => "tinyint(1) NOT NULL DEFAULT 0",
			'guest_trainer_control' => "tinyint(1) NOT NULL DEFAULT 0"
		);

		foreach ($defs as $col => $ddl) {
			if (!$hasColumn($col)) {
				@$db->connection->query("ALTER TABLE `youthmatch` ADD COLUMN `" . $col . "` " . $ddl);
			}
		}

		if (class_exists('YouthLeagueDataService')) {
			YouthLeagueDataService::ensureSchema($db);
		}
	}

	/**
	 * Zusätzliche Spieler-Statistikspalten (wie spiel_berechnung / Profi-Ansicht).
	 */
	public static function ensureYouthMatchPlayerExtendedStatsSchema(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (!$db || !isset($db->connection)) {
			return;
		}
		$hasColumn = function ($column) use ($db) {
			$escaped = (string) $column;
			if (method_exists($db->connection, 'real_escape_string')) {
				$escaped = $db->connection->real_escape_string((string) $column);
			} else {
				$escaped = addslashes((string) $column);
			}
			$res = @$db->connection->query("SHOW COLUMNS FROM `youthmatch_player` LIKE '" . $escaped . "'");
			if (!$res) {
				return false;
			}
			$exists = ($res->num_rows > 0);
			$res->free();
			return $exists;
		};
		$defs = array(
			'losttackles' => "smallint(5) UNSIGNED NOT NULL DEFAULT 0",
			'interceptions' => "smallint(5) UNSIGNED NOT NULL DEFAULT 0",
			'fouls_committed' => "smallint(5) UNSIGNED NOT NULL DEFAULT 0",
			'fouls_suffered' => "smallint(5) UNSIGNED NOT NULL DEFAULT 0",
			'saves' => "smallint(5) UNSIGNED NOT NULL DEFAULT 0",
			'performance_score' => "tinyint(3) UNSIGNED NOT NULL DEFAULT 0"
		);
		foreach ($defs as $col => $ddl) {
			if (!$hasColumn($col)) {
				@$db->connection->query("ALTER TABLE `youthmatch_player` ADD COLUMN `" . $col . "` " . $ddl);
			}
		}
	}

	/**
	 * @return bool
	 */
	private static function _vereinHasColorColumns(DbConnection $db) {
		$res = @$db->connection->query("SHOW COLUMNS FROM `verein` LIKE 'color_primary'");
		if (!$res) {
			return false;
		}
		$ok = ($res->num_rows > 0);
		$res->free();
		return $ok;
	}

	/**
	 * Vereinswappen / Vereinsfarben für die Spielansicht (wie Profi).
	 *
	 * @param DbConnection $db
	 * @param array $match Zeile aus getYouthMatchinfoById (wird erweitert)
	 */
	private static function _mergeClubBrandingForYouthMatch(DbConnection $db, array &$match) {
		$hid = isset($match['home_team_id']) ? (int) $match['home_team_id'] : 0;
		$gid = isset($match['guest_team_id']) ? (int) $match['guest_team_id'] : 0;
		$hasColors = self::_vereinHasColorColumns($db);
		foreach (array('home' => $hid, 'guest' => $gid) as $side => $vid) {
			if ($vid < 1) {
				continue;
			}
			$columns = array('bild' => $side . '_club_bild');
			if ($hasColors) {
				$columns['color_primary'] = $side . '_club_color_primary';
				$columns['color_secondary'] = $side . '_club_color_secondary';
			}
			$res = $db->querySelect($columns, 'verein', 'id = %d', $vid, 1);
			$row = $res->fetch_array();
			$res->free();
			if (is_array($row)) {
				$match = array_merge($match, $row);
			}
		}
	}

	/**
	 * Jugendspiel für Templates im Profi-Schema (match_* Keys), inkl. Wappen/Farben.
	 *
	 * @param WebSoccer $websoccer
	 * @param DbConnection $db
	 * @param I18n $i18n
	 * @param int $matchId
	 * @return array
	 */
	public static function getYouthMatchForDetailsView(WebSoccer $websoccer, DbConnection $db, I18n $i18n, $matchId) {
		$match = self::getYouthMatchinfoById($websoccer, $db, $i18n, $matchId);
		self::_mergeClubBrandingForYouthMatch($db, $match);
		$ylTable = @$db->connection->query("SHOW TABLES LIKE 'youth_league'");
		if ($ylTable && $ylTable->num_rows > 0) {
			$ylTable->free();
			if (!empty($match['youth_league_id']) && (int) $match['youth_league_id'] > 0) {
				$ylId = (int) $match['youth_league_id'];
				$lr = $db->querySelect('name', 'youth_league', 'id = %d', $ylId, 1);
				$yl = $lr->fetch_array();
				$lr->free();
				if ($yl && isset($yl['name'])) {
					$match['youth_league_name'] = $yl['name'];
				}
			}
		} elseif ($ylTable) {
			$ylTable->free();
		}
		return self::normalizeYouthMatchForTemplate($match);
	}

	/**
	 * Normalisiert Jugend-Daten auf die gleichen Keys wie MatchesDataService::getMatchById (Frontend).
	 *
	 * @param array $m Rohzeile inkl. home_team_name, …
	 * @return array
	 */
	public static function normalizeYouthMatchForTemplate(array $m) {
		$sim = !empty($m['simulated']) && ($m['simulated'] === '1' || $m['simulated'] === 1);
		$out = $m;
		$out['is_youth_match'] = true;
		$out['matchdate'] = isset($m['matchdate']) ? (int) $m['matchdate'] : 0;
		$out['match_id'] = isset($m['id']) ? (int) $m['id'] : 0;
		$out['match_home_id'] = isset($m['home_team_id']) ? (int) $m['home_team_id'] : 0;
		$out['match_guest_id'] = isset($m['guest_team_id']) ? (int) $m['guest_team_id'] : 0;
		$out['match_home_name'] = isset($m['home_team_name']) ? $m['home_team_name'] : '';
		$out['match_guest_name'] = isset($m['guest_team_name']) ? $m['guest_team_name'] : '';
		$out['match_goals_home'] = isset($m['home_goals']) ? (int) $m['home_goals'] : 0;
		$out['match_goals_guest'] = isset($m['guest_goals']) ? (int) $m['guest_goals'] : 0;
		$out['match_minutes'] = $sim && empty($m['rmd_forfeit']) ? 90 : 0;
        $out['administrative_result']=match ($m['rmd_forfeit']??null) {
            'home'=>'Administrativ gewertet. Die Heimmannschaft konnte keine regelkonforme Aufstellung stellen.',
            'away'=>'Administrativ gewertet. Die Gastmannschaft konnte keine regelkonforme Aufstellung stellen.',
            'both'=>'Beidseitige Nichtantretung. Beide Mannschaften erhalten null Punkte.',
            default=>'',
        };
		$out['match_simulated'] = $sim ? 1 : 0;
		$out['match_home_noformation'] = isset($m['home_noformation']) ? $m['home_noformation'] : '0';
		$out['match_guest_noformation'] = isset($m['guest_noformation']) ? $m['guest_noformation'] : '0';
		$out['match_home_picture'] = isset($m['home_club_bild']) ? $m['home_club_bild'] : '';
		$out['match_guest_picture'] = isset($m['guest_club_bild']) ? $m['guest_club_bild'] : '';
		if (isset($m['home_club_color_primary'])) {
			$out['match_home_color_primary'] = $m['home_club_color_primary'];
		}
		if (isset($m['home_club_color_secondary'])) {
			$out['match_home_color_secondary'] = $m['home_club_color_secondary'];
		}
		if (isset($m['guest_club_color_primary'])) {
			$out['match_guest_color_primary'] = $m['guest_club_color_primary'];
		}
		if (isset($m['guest_club_color_secondary'])) {
			$out['match_guest_color_secondary'] = $m['guest_club_color_secondary'];
		}
		$out['match_stadium_name'] = '';
		$out['match_audience'] = 0;
		$out['match_soldout'] = 0;
		$out['match_motm_player_id'] = isset($m['motm_player_id']) ? (int) $m['motm_player_id'] : 0;
		$out['match_deprecated_report'] = '';
		$out['match_type'] = 'youth';
		$out['match_penalty_enabled'] = 0;
		$out['youth_league_match'] = !empty($m['youth_league_match']) && ((string) $m['youth_league_match'] === '1' || (int) $m['youth_league_match'] === 1);
		$out['match_league_id'] = isset($m['youth_league_id']) ? (int) $m['youth_league_id'] : 0;
		$out['match_season_id'] = isset($m['youth_saison_id']) ? (int) $m['youth_saison_id'] : 0;
		$out['match_matchday'] = isset($m['youth_spieltag']) ? (int) $m['youth_spieltag'] : 0;
		$out['match_home_freekicks'] = 0;
		$out['match_guest_freekicks'] = 0;
		$out['match_home_corners'] = 0;
		$out['match_guest_corners'] = 0;
		if (isset($m['youth_league_name']) && strlen((string) $m['youth_league_name'])) {
			$out['youth_league_name'] = $m['youth_league_name'];
		}
		for ($i = 1; $i <= 5; $i++) {
			$out['match_home_sub' . $i . '_out'] = isset($m['home_s' . $i . '_out']) ? (int) $m['home_s' . $i . '_out'] : null;
			$out['match_home_sub' . $i . '_in'] = isset($m['home_s' . $i . '_in']) ? (int) $m['home_s' . $i . '_in'] : null;
			$out['match_home_sub' . $i . '_minute'] = isset($m['home_s' . $i . '_minute']) ? (int) $m['home_s' . $i . '_minute'] : null;
			$out['match_guest_sub' . $i . '_out'] = isset($m['guest_s' . $i . '_out']) ? (int) $m['guest_s' . $i . '_out'] : null;
			$out['match_guest_sub' . $i . '_in'] = isset($m['guest_s' . $i . '_in']) ? (int) $m['guest_s' . $i . '_in'] : null;
			$out['match_guest_sub' . $i . '_minute'] = isset($m['guest_s' . $i . '_minute']) ? (int) $m['guest_s' . $i . '_minute'] : null;
		}
		$out['match_home_formation_preset'] = isset($m['home_formation_preset']) ? (string) $m['home_formation_preset'] : '';
		$out['match_guest_formation_preset'] = isset($m['guest_formation_preset']) ? (string) $m['guest_formation_preset'] : '';
		$out['match_home_setup'] = isset($m['home_setup']) ? (string) $m['home_setup'] : '';
		$out['match_guest_setup'] = isset($m['guest_setup']) ? (string) $m['guest_setup'] : '';
		return $out;
	}

	/**
	 * Aufstellungs-Array wie `aufstellung` (spieler1..11, spielerN_position) für Spielfeld im Jugend-Spielbericht.
	 * Reihenfolge = Trikotnummer 1–11 (entspricht Slots beim Speichern).
	 *
	 * @return array<string,int|string>
	 */
	public static function getYouthMatchPitchFormationForTeam(DbConnection $db, $matchId, $teamId) {
		$formation = array();
		$matchId = (int) $matchId;
		$teamId = (int) $teamId;
		if ($matchId < 1 || $teamId < 1) {
			return $formation;
		}
		$result = $db->querySelect(
			'*',
			'youthmatch_player',
			'match_id = %d AND team_id = %d AND state != \'Ersatzbank\' ORDER BY playernumber ASC',
			array($matchId, $teamId)
		);
		while ($result && ($row = $result->fetch_array())) {
			$slot = (int) ($row['playernumber'] ?? 0);
			if ($slot < 1 || $slot > 11) {
				continue;
			}
			$pid = (int) ($row['player_id'] ?? 0);
			if ($pid > 0) {
				$formation['spieler' . $slot] = $pid;
			}
			$pm = trim((string) ($row['position_main'] ?? ''));
			if ($pm !== '') {
				if (!class_exists('MatchPitchReportService', false)) {
					require_once dirname(__FILE__) . '/MatchPitchReportService.class.php';
				}
				$norm = MatchPitchReportService::normalizeSlotPositionCode($pm);
				$formation['spieler' . $slot . '_position'] = ($norm !== '') ? $norm : $pm;
			}
		}
		if ($result) {
			$result->free();
		}
		return $formation;
	}

	/**
	 * Anzeigenamen Jugendspieler (id => "Vorname Nachname").
	 *
	 * @param DbConnection $db
	 * @param int[] $ids
	 * @return array int => string
	 */
	public static function getYouthPlayerDisplayNamesByIds(DbConnection $db, array $ids) {
		$ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
		if (!count($ids)) {
			return array();
		}
		$inList = implode(',', $ids);
		$columns['id'] = 'id';
		$columns['firstname'] = 'firstname';
		$columns['lastname'] = 'lastname';
		$result = $db->querySelect($columns, 'youthplayer', 'id IN (' . $inList . ')', null);
		$names = array();
		while ($row = $result->fetch_array()) {
			$pid = (int) $row['id'];
			$names[$pid] = trim((string) $row['firstname'] . ' ' . (string) $row['lastname']);
		}
		$result->free();
		return $names;
	}

	/**
	 * Spieler auf dem Platz (wie MatchesDataService::getMatchReportPlayerRecords).
	 *
	 * @return array
	 */
	public static function getYouthMatchReportPlayerRecords(WebSoccer $websoccer, DbConnection $db, $matchId, $teamId) {
		self::ensureYouthMatchPlayerExtendedStatsSchema($db);
		if (class_exists('SimulationStateHelper')) {
			SimulationStateHelper::ensureBallcontactsColumnsWideEnough($db);
		}
		$matchId = (int) $matchId;
		$teamId = (int) $teamId;
		$order = 'playernumber ASC, player_id ASC';
		$whereCondition = 'match_id = %d AND team_id = %d AND state != \'Ersatzbank\' ORDER BY ' . $order;
		$result = $db->querySelect('*', 'youthmatch_player', $whereCondition, array($matchId, $teamId));
		$rows = array();
		$ids = array();
		while ($row = $result->fetch_array()) {
			$rows[] = $row;
			$ids[] = (int) $row['player_id'];
		}
		$result->free();
		$meta = self::_getYouthPlayerMetaForIds($db, $ids);
		$players = array();
		foreach ($rows as $row) {
			$players[] = self::_mapYouthMatchPlayerRow($row, isset($meta[$row['player_id']]) ? $meta[$row['player_id']] : array());
		}
		return $players;
	}

	/**
	 * Ersatzbank (inkl. nicht eingewechselte Reservisten).
	 *
	 * @return array
	 */
	public static function getYouthMatchReportBenchPlayerRecords(WebSoccer $websoccer, DbConnection $db, $matchId, $teamId) {
		self::ensureYouthMatchPlayerExtendedStatsSchema($db);
		if (class_exists('SimulationStateHelper')) {
			SimulationStateHelper::ensureBallcontactsColumnsWideEnough($db);
		}
		$matchId = (int) $matchId;
		$teamId = (int) $teamId;
		$order = 'playernumber ASC, player_id ASC';
		$whereCondition = 'match_id = %d AND team_id = %d AND state = \'Ersatzbank\' ORDER BY ' . $order;
		$result = $db->querySelect('*', 'youthmatch_player', $whereCondition, array($matchId, $teamId));
		$rows = array();
		$ids = array();
		while ($row = $result->fetch_array()) {
			$rows[] = $row;
			$ids[] = (int) $row['player_id'];
		}
		$result->free();
		$meta = self::_getYouthPlayerMetaForIds($db, $ids);
		$players = array();
		foreach ($rows as $row) {
			$players[] = self::_mapYouthMatchPlayerRow($row, isset($meta[$row['player_id']]) ? $meta[$row['player_id']] : array());
		}
		return $players;
	}

	/**
	 * @param int[] $ids
	 * @return array int => array firstname, lastname, age, verletzt
	 */
	private static function _getYouthPlayerMetaForIds(DbConnection $db, array $ids) {
		$ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
		$out = array();
		if (!count($ids)) {
			return $out;
		}
		$inList = implode(',', $ids);
		$columns['id'] = 'id';
		$columns['firstname'] = 'firstname';
		$columns['lastname'] = 'lastname';
		$columns['age'] = 'age';
		$columns['verletzt'] = 'verletzt';
		$result = $db->querySelect($columns, 'youthplayer', 'id IN (' . $inList . ')', null);
		while ($row = $result->fetch_array()) {
			$out[(int) $row['id']] = $row;
		}
		$result->free();
		return $out;
	}

	/**
	 * @param array $m youthmatch_player Zeile
	 * @param array $p youthplayer Teildaten oder leer
	 * @return array
	 */
	private static function _mapYouthMatchPlayerRow(array $m, array $p) {
		$pid = isset($m['player_id']) ? (int) $m['player_id'] : 0;
		$firstName = isset($p['firstname']) ? $p['firstname'] : '';
		$lastName = isset($p['lastname']) ? $p['lastname'] : '';
		$out = array(
			'id' => $pid,
			'firstName' => $firstName,
			'lastName' => $lastName,
			'pseudonym' => '',
			'playernumber' => isset($m['playernumber']) ? (int) $m['playernumber'] : 0,
			'picture' => '',
			'position' => isset($m['position']) ? $m['position'] : '',
			'position_main' => isset($m['position_main']) ? $m['position_main'] : '',
			'grade' => isset($m['grade']) ? (float) $m['grade'] : 0.0,
			'injured' => isset($p['verletzt']) ? (int) $p['verletzt'] : 0,
			'blocked' => 0,
			'yellowCards' => isset($m['card_yellow']) ? (int) $m['card_yellow'] : 0,
			'redCard' => isset($m['card_red']) ? (int) $m['card_red'] : 0,
			'playstatus' => isset($m['state']) ? $m['state'] : '1',
			'minutesPlayed' => isset($m['minutes_played']) ? (int) $m['minutes_played'] : 0,
			'assists' => isset($m['assists']) ? (int) $m['assists'] : 0,
			'ballcontacts' => isset($m['ballcontacts']) ? (int) $m['ballcontacts'] : 0,
			'wontackles' => isset($m['wontackles']) ? (int) $m['wontackles'] : 0,
			'losttackles' => isset($m['losttackles']) ? (int) $m['losttackles'] : 0,
			'shoots' => isset($m['shoots']) ? (int) $m['shoots'] : 0,
			'passes_successed' => isset($m['passes_successed']) ? (int) $m['passes_successed'] : 0,
			'passes_failed' => isset($m['passes_failed']) ? (int) $m['passes_failed'] : 0,
			'interceptions' => isset($m['interceptions']) ? (int) $m['interceptions'] : 0,
			'fouls_committed' => isset($m['fouls_committed']) ? (int) $m['fouls_committed'] : 0,
			'fouls_suffered' => isset($m['fouls_suffered']) ? (int) $m['fouls_suffered'] : 0,
			'saves' => isset($m['saves']) ? (int) $m['saves'] : 0,
			'age' => isset($p['age']) ? (int) $p['age'] : 0,
			'strength' => isset($m['strength']) ? (int) $m['strength'] : 0,
			'goals' => isset($m['goals']) ? (int) $m['goals'] : 0
		);
		$optionalNumeric = array(
			'run_distance_m', 'shots_on_target', 'big_chances_missed', 'goals_inside_box', 'goals_outside_box',
			'dribbles_won', 'ball_losses', 'blocked_shots', 'errors_leading_to_shots', 'errors_leading_to_goals',
			'ball_wins_final_third', 'recoveries', 'goalkeeper_catches', 'goalkeeper_parries', 'saves_inside_box',
			'saves_outside_box', 'goals_conceded_inside_box', 'goals_conceded_outside_box', 'sprint_duels_won',
		);
		foreach ($optionalNumeric as $col) {
			$out[$col] = isset($m[$col]) ? (float) $m[$col] : 0.0;
		}
		return $out;
	}

	private static function _youthMatchSummaryColumns() {
		$columns = array();
		$columns['M.id'] = 'match_id';
		$columns['M.youth_league_match'] = 'is_league_match';
		$columns['YL.name'] = 'youth_league_name';
		$columns['HOME.name'] = 'home_team';
		$columns['HOME.bild'] = 'home_team_picture';
		$columns['HOME.id'] = 'home_id';
		$columns['HOMEUSER.id'] = 'home_user_id';
		$columns['HOMEUSER.nick'] = 'home_user_nick';
		$columns['HOMEUSER.email'] = 'home_user_email';
		$columns['HOMEUSER.picture'] = 'home_user_picture';
		$columns['GUEST.name'] = 'guest_team';
		$columns['GUEST.bild'] = 'guest_team_picture';
		$columns['GUEST.id'] = 'guest_id';
		$columns['GUESTUSER.id'] = 'guest_user_id';
		$columns['GUESTUSER.nick'] = 'guest_user_nick';
		$columns['GUESTUSER.email'] = 'guest_user_email';
		$columns['GUESTUSER.picture'] = 'guest_user_picture';
		$columns['M.home_goals'] = 'home_goals';
		$columns['M.guest_goals'] = 'guest_goals';
		$columns['M.simulated'] = 'simulated';
		$columns['M.matchdate'] = 'date';
		return $columns;
	}

}
?>
