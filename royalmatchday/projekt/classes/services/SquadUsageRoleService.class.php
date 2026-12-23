<?php

/**
 * Ermittelt die beobachtete Einsatzrolle eines Profispielers aus den letzten
 * zehn berechneten Pflichtspielen. Es werden keine Vertragszusagen abgeleitet.
 */
class SquadUsageRoleService {

	const ROLE_STARTER = 'starter';
	const ROLE_ROTATION = 'rotation';
	const ROLE_SQUAD = 'squad';
	const ROLE_NONE = 'none';
	const ROLE_PROVISIONAL = 'provisional';

	/**
	 * @param DbConnection $db
	 * @param int $teamId
	 * @param array<int,array<string,mixed>> $players
	 * @return array<int,array<string,mixed>>
	 */
	public static function enrichPlayers($db, $teamId, array $players) {
		$teamId = (int) $teamId;
		if ($teamId < 1 || !count($players)) {
			return $players;
		}

		$matches = self::loadRecentCompetitiveMatches($db, $teamId, 10);
		$matchIds = array();
		foreach ($matches ?? [] as $match) {
			$matchIds[] = (int) $match['id'];
		}
		$usageByPlayer = self::loadUsageRows($db, $teamId, $matchIds);
		$evaluated = $matches===null || $usageByPlayer===null ? null : count($matchIds);

		foreach ($players as $index => $player) {
			$playerId = (int) (isset($player['id']) ? $player['id'] : 0);
			$usage = isset($usageByPlayer[$playerId]) ? $usageByPlayer[$playerId] : array();
			$summary = self::summarize($player, $usage, $evaluated);
			$players[$index] = array_merge($player, $summary);
		}
		return $players;
	}

	/** @return array<int,array<string,mixed>>|null */
	private static function loadRecentCompetitiveMatches($db, $teamId, $limit) {
		$rows = array();
		$sql = "SELECT id FROM spiel"
			. " WHERE berechnet = '1' AND (home_verein = " . (int) $teamId . " OR gast_verein = " . (int) $teamId . ")"
			. " AND spieltyp IN ('Ligaspiel','Pokalspiel')"
			. " ORDER BY datum DESC, id DESC LIMIT " . max(1, (int) $limit);
		try {
			$result = @$db->connection->query($sql);
			if (!$result) throw new RuntimeException($db->connection->error);
			while ($row = $result->fetch_assoc()) {
				$rows[] = $row;
			}
			$result->free();
		} catch (Throwable $exception) {
			error_log('Einsatzrollen: '.$exception->getMessage());
			return null;
		}
		return $rows;
	}

	/** @return array<int,array<int,array<string,mixed>>>|null */
	private static function loadUsageRows($db, $teamId, array $matchIds) {
		$rows = array();
		if (!count($matchIds)) {
			return $rows;
		}
		$ids = array_map('intval', $matchIds);
		$sql = "SELECT spiel_id, spieler_id, COALESCE(minuten_gespielt,0) AS minutes_played, COALESCE(feld,'') AS field_area"
			. " FROM spiel_berechnung WHERE team_id = " . (int) $teamId
			. " AND spiel_id IN (" . implode(',', $ids) . ")";
		try {
			$result = @$db->connection->query($sql);
			if (!$result) throw new RuntimeException($db->connection->error);
			while ($row = $result->fetch_assoc()) {
				$playerId = (int) $row['spieler_id'];
				if (!isset($rows[$playerId])) {
					$rows[$playerId] = array();
				}
				$rows[$playerId][(int) $row['spiel_id']] = $row;
			}
			$result->free();
		} catch (Throwable $exception) {
			error_log('Einsatzrollen: '.$exception->getMessage());
			return null;
		}
		return $rows;
	}

	/** @return array<string,mixed> */
	private static function summarize(array $player, array $usage, $evaluated) {
		$starts = 0;
		$subs = 0;
		$bench = 0;
		$minutes = 0;
		foreach ($usage as $row) {
			$mins = max(0, (int) (isset($row['minutes_played']) ? $row['minutes_played'] : 0));
			$field = strtolower(trim((string) (isset($row['field_area']) ? $row['field_area'] : '')));
			$minutes += $mins;
			if ($mins < 1) {
				$bench++;
			} elseif ($field === 'ausgewechselt' || $mins >= 60) {
				$starts++;
			} else {
				$subs++;
			}
		}
		$notInSquad = max(0, (int) $evaluated - $starts - $subs - $bench);
		$appearances = $starts + $subs;
		$startRate = $evaluated > 0 ? ($starts / $evaluated) : 0.0;
		$appearanceRate = $evaluated > 0 ? ($appearances / $evaluated) : 0.0;
		$role = self::ROLE_PROVISIONAL;
		$main = strtoupper(trim((string) (isset($player['position_main']) ? $player['position_main'] : '')));
		$isGoalkeeper = ($main === 'T' || $main === 'TW' || (isset($player['position']) && $player['position'] === 'goaly'));

		if ($evaluated >= 5) {
			$starterThreshold = $isGoalkeeper ? 0.80 : 0.70;
			if ($startRate >= $starterThreshold) {
				$role = self::ROLE_STARTER;
			} elseif (($isGoalkeeper && $startRate >= 0.20) || (!$isGoalkeeper && ($startRate >= 0.30 || $appearanceRate >= 0.50))) {
				$role = self::ROLE_ROTATION;
			} elseif ($appearances > 0 || $bench > 1) {
				$role = self::ROLE_SQUAD;
			} elseif ($appearances === 0 && $bench <= 1) {
				$role = self::ROLE_NONE;
			}
		}

		$labels = array(
			self::ROLE_STARTER => array('Stammspieler', 'Startet fast immer'),
			self::ROLE_ROTATION => array('Rotationsspieler', 'Wechselt zwischen Startelf und Bank'),
			self::ROLE_SQUAD => array('Ergänzungsspieler', 'Kommt gelegentlich zum Einsatz'),
			self::ROLE_NONE => array('Keine Rolle', 'Zuletzt ohne Berücksichtigung'),
			self::ROLE_PROVISIONAL => array('Noch nicht bewertet', 'Weniger als fünf Pflichtspiele'),
		);
		$label = $evaluated===null ? array('Daten nicht verfügbar','Pflichtspiel- oder Einsatzdaten konnten nicht geladen werden') : $labels[$role];
		return array(
			'squad_usage_role' => $role,
			'squad_usage_role_label' => $label[0],
			'squad_usage_role_hint' => $label[1],
			'squad_usage_starts' => $starts,
			'squad_usage_subs' => $subs,
			'squad_usage_bench' => $bench,
			'squad_usage_not_in_squad' => $notInSquad,
			'squad_usage_minutes' => $minutes,
			'squad_usage_matches' => $evaluated,
			'squad_usage_start_rate' => (int) round($startRate * 100),
			'squad_usage_appearance_rate' => (int) round($appearanceRate * 100),
		);
	}
}

