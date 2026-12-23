<?php

/**
 * Decides overdue matches before kick-off when a club cannot provide eleven
 * eligible players. The decision deliberately bypasses normal match observers:
 * a match that was never kicked off must not create tickets, salaries, sponsor
 * payments or Fanshop sales.
 */
class InsufficientSquadMatchService {

	const MIN_PLAYERS = 11;

	public static function decideAtKickoff(DbConnection $db, array $matchInfo) {
		if ((int) ($matchInfo['minutes'] ?? 0) > 0) return false;
		return self::decide(
			$db,
			(int) ($matchInfo['match_id'] ?? 0),
			(int) ($matchInfo['home_id'] ?? 0),
			(int) ($matchInfo['guest_id'] ?? 0),
			(string) ($matchInfo['type'] ?? '')
		);
	}

	public static function decide(DbConnection $db, $matchId, $homeTeamId, $guestTeamId, $matchType) {
		$matchId = (int) $matchId;
		$homeTeamId = (int) $homeTeamId;
		$guestTeamId = (int) $guestTeamId;
		if ($matchId < 1 || $homeTeamId < 1 || $guestTeamId < 1) return false;

		$homeCount = self::eligiblePlayerCount($db, $homeTeamId, $matchType);
		$guestCount = self::eligiblePlayerCount($db, $guestTeamId, $matchType);
		if ($homeCount >= self::MIN_PLAYERS && $guestCount >= self::MIN_PLAYERS) return false;

		$homeGoals = 0;
		$guestGoals = 0;
		if ($homeCount >= self::MIN_PLAYERS && $guestCount < self::MIN_PLAYERS) $homeGoals = 3;
		if ($guestCount >= self::MIN_PLAYERS && $homeCount < self::MIN_PLAYERS) $guestGoals = 3;

		if (!self::schemaExists($db)) return false;
		$db->connection->begin_transaction();
		try {
			$locked = @$db->connection->query("SELECT `berechnet` FROM `spiel` WHERE `id`=" . $matchId . " FOR UPDATE");
			$row = $locked ? $locked->fetch_assoc() : null;
			if ($locked) $locked->free();
			if (!$row || (string) $row['berechnet'] === '1') {
				$db->connection->rollback();
				return false;
			}

			$stmt = $db->connection->prepare("INSERT IGNORE INTO `match_squad_forfeit` (`match_id`,`home_team_id`,`guest_team_id`,`home_player_count`,`guest_player_count`,`home_goals`,`guest_goals`,`decided_at`) VALUES (?,?,?,?,?,?,?,?)");
			if (!$stmt) throw new RuntimeException($db->connection->error);
			$now = function_exists('getNowAsTimestamp') ? (int) getNowAsTimestamp() : time();
			$stmt->bind_param('iiiiiiii', $matchId, $homeTeamId, $guestTeamId, $homeCount, $guestCount, $homeGoals, $guestGoals, $now);
			if (!$stmt->execute()) { $error = $stmt->error; $stmt->close(); throw new RuntimeException($error); }
			$inserted = (int) $stmt->affected_rows === 1;
			$stmt->close();
			if (!$inserted) {
				$db->connection->rollback();
				return false;
			}

			$homeNoFormation = $homeCount < self::MIN_PLAYERS ? 1 : 0;
			$guestNoFormation = $guestCount < self::MIN_PLAYERS ? 1 : 0;
			$liveUpdate = '';
			if (self::hasColumn($db, 'spiel', 'live_presentation_finished')) $liveUpdate .= ",`live_presentation_finished`=1";
			if (self::hasColumn($db, 'spiel', 'live_presented_minute')) $liveUpdate .= ",`live_presented_minute`=90";
			if (self::hasColumn($db, 'spiel', 'live_presented_home_goals')) $liveUpdate .= ",`live_presented_home_goals`=" . $homeGoals;
			if (self::hasColumn($db, 'spiel', 'live_presented_guest_goals')) $liveUpdate .= ",`live_presented_guest_goals`=" . $guestGoals;
			$sql = "UPDATE `spiel` SET `home_tore`=" . $homeGoals . ",`gast_tore`=" . $guestGoals
				. ",`minutes`=90,`berechnet`='1',`blocked`='0',`home_noformation`=" . $homeNoFormation
				. ",`guest_noformation`=" . $guestNoFormation . $liveUpdate . " WHERE `id`=" . $matchId . " AND `berechnet`!='1'";
			if (!@$db->connection->query($sql) || (int) $db->connection->affected_rows !== 1) {
				throw new RuntimeException('Spiel konnte nicht als Nichtantritt gewertet werden: ' . $db->connection->error);
			}

			if ($matchType === 'Ligaspiel') {
				self::applyLeagueStatistics($db, $homeTeamId, $guestTeamId, $homeGoals, $guestGoals);
			}
			$db->connection->commit();
			return true;
		} catch (Throwable $e) {
			$db->connection->rollback();
			throw $e;
		}
	}

	private static function eligiblePlayerCount(DbConnection $db, $teamId, $matchType) {
		$suspensionColumn = $matchType === 'Pokalspiel' ? 'gesperrt_cups' : 'gesperrt';
		$sql = "SELECT COUNT(*) AS c FROM `spieler` WHERE `verein_id`=" . (int) $teamId
			. " AND `status`='1' AND COALESCE(`verletzt`,0)=0 AND COALESCE(`" . $suspensionColumn . "`,0)=0";
		$result = @$db->connection->query($sql);
		if (!$result) throw new RuntimeException('Kadergröße konnte nicht geprüft werden: ' . $db->connection->error);
		$row = $result->fetch_assoc();
		$result->free();
		return (int) ($row['c'] ?? 0);
	}

	private static function schemaExists(DbConnection $db) {
		$result = @$db->connection->query("SHOW TABLES LIKE 'match_squad_forfeit'");
		$exists = $result && (int) $result->num_rows > 0;
		if ($result) $result->free();
		return $exists;
	}

	private static function hasColumn(DbConnection $db, $table, $column) {
		static $cache = array();
		$key = $table . '.' . $column;
		if (isset($cache[$key])) return $cache[$key];
		$result = @$db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $column . "'");
		$cache[$key] = $result && (int) $result->num_rows > 0;
		if ($result) $result->free();
		return $cache[$key];
	}

	private static function applyLeagueStatistics(DbConnection $db, $homeId, $guestId, $homeGoals, $guestGoals) {
		$homeWin = $homeGoals > $guestGoals;
		$draw = $homeGoals === $guestGoals;
		$home = array('win' => $homeWin ? 1 : 0, 'draw' => $draw ? 1 : 0, 'loss' => (!$homeWin && !$draw) ? 1 : 0, 'points' => $homeWin ? 3 : ($draw ? 1 : 0));
		$guest = array('win' => (!$homeWin && !$draw) ? 1 : 0, 'draw' => $draw ? 1 : 0, 'loss' => $homeWin ? 1 : 0, 'points' => (!$homeWin && !$draw) ? 3 : ($draw ? 1 : 0));
		self::incrementTeamStatistics($db, $homeId, $homeGoals, $guestGoals, $home);
		self::incrementTeamStatistics($db, $guestId, $guestGoals, $homeGoals, $guest);
	}

	private static function incrementTeamStatistics(DbConnection $db, $teamId, $goals, $against, array $result) {
		$sql = "UPDATE `verein` SET "
			. "`st_spiele`=`st_spiele`+1,`sa_spiele`=`sa_spiele`+1,"
			. "`st_tore`=`st_tore`+" . (int) $goals . ",`sa_tore`=`sa_tore`+" . (int) $goals . ","
			. "`st_gegentore`=`st_gegentore`+" . (int) $against . ",`sa_gegentore`=`sa_gegentore`+" . (int) $against . ","
			. "`st_siege`=`st_siege`+" . $result['win'] . ",`sa_siege`=`sa_siege`+" . $result['win'] . ","
			. "`st_unentschieden`=`st_unentschieden`+" . $result['draw'] . ",`sa_unentschieden`=`sa_unentschieden`+" . $result['draw'] . ","
			. "`st_niederlagen`=`st_niederlagen`+" . $result['loss'] . ",`sa_niederlagen`=`sa_niederlagen`+" . $result['loss'] . ","
			. "`st_punkte`=`st_punkte`+" . $result['points'] . ",`sa_punkte`=`sa_punkte`+" . $result['points']
			. " WHERE `id`=" . (int) $teamId;
		if (!@$db->connection->query($sql) || (int) $db->connection->affected_rows !== 1) {
			throw new RuntimeException('Tabellenstatistik der Nichtantrittswertung konnte nicht aktualisiert werden: ' . $db->connection->error);
		}
	}
}

?>
