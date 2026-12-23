<?php

/**
 * Read model and context calculator for player quality, short-term condition
 * and market value. It does not write strength or form itself.
 */
class PlayerValueArchitectureService {

	public static function getMarketContextPercent(DbConnection $db, array $player, $seasonUpdate = false) {
		$context = self::buildContext($db, $player);
		$scale = $seasonUpdate ? 1.0 : 0.25;
		$pct = (
			$context['contract_factor']
			+ $context['reputation_factor']
			+ $context['league_factor']
			+ $context['demand_factor']
		) * $scale;
		$limit = $seasonUpdate ? 0.012 : 0.003;
		return max(-$limit, min($limit, $pct));
	}

	public static function getProfilePayload(DbConnection $db, $playerId) {
		$playerId = (int) $playerId;
		if ($playerId < 1) {
			return array('available' => false);
		}
		$result = $db->querySelect('*', 'spieler', 'id = %d', $playerId, 1);
		$player = $result->fetch_array();
		$result->free();
		if (!$player) {
			return array('available' => false);
		}
		$context = self::buildContext($db, $player);
		$context['available'] = true;
		$context['quality_value'] = (int) ($player['w_staerke'] ?? 0);
		$context['form_value'] = (float) ($player['form_rating'] ?? 0);
		$context['fitness_value'] = (int) ($player['w_frische'] ?? 0);
		$context['confidence_value'] = (int) ($player['self_confidence'] ?? 50);
		$context['potential_min'] = (int) ($player['potenzial_band_min'] ?? 0);
		$context['potential_max'] = (int) ($player['potenzial_band_max'] ?? 0);
		return $context;
	}

	private static function buildContext(DbConnection $db, array $player) {
		$playerId = (int) ($player['id'] ?? 0);
		$clubId = (int) ($player['verein_id'] ?? 0);
		$contract = max(0, (int) ($player['vertrag_spiele'] ?? 0));
		$contractFactor = $contract < 1 ? -0.010 : ($contract === 1 ? -0.006 : ($contract >= 4 ? 0.003 : 0.0));

		$reputation = 0;
		if ($playerId > 0 && class_exists('PlayerReputationService')) {
			try {
				$rep = PlayerReputationService::getByPlayerId($db, $playerId);
				if (!$rep) {
					$rep = PlayerReputationService::refreshForPlayer($db, $playerId);
				}
				$reputation = (int) ($rep['career_reputation'] ?? 0);
			} catch (Exception $e) {
				$reputation = 0;
			}
		}
		$reputationFactor = (($reputation - 50) / 50.0) * 0.006;

		$leagueName = '';
		$leagueStrength = 0;
		if ($clubId > 0) {
			$sql = 'SELECT L.name AS league_name, V.liga_id, AVG(V2.strength) AS league_strength'
				. ' FROM verein V LEFT JOIN liga L ON L.id = V.liga_id'
				. ' LEFT JOIN verein V2 ON V2.liga_id = V.liga_id AND V2.status = 1'
				. ' WHERE V.id = ' . $clubId . ' GROUP BY V.id, L.name, V.liga_id';
			$res = @$db->connection->query($sql);
			if ($res) {
				$row = $res->fetch_array();
				$res->free();
				$leagueName = (string) ($row['league_name'] ?? '');
				$leagueStrength = (int) round((float) ($row['league_strength'] ?? 0));
			}
		}
		$leagueFactor = max(-0.005, min(0.005, (($leagueStrength - 60) / 40.0) * 0.005));

		$demand = self::countDemandSignals($db, $playerId);
		$demandFactor = min(0.008, $demand * 0.0015);

		return array(
			'contract_seasons' => $contract,
			'contract_label' => $contract < 1 ? 'Vertrag läuft aus' : ($contract === 1 ? 'Kurze Restlaufzeit' : ($contract >= 4 ? 'Langfristig gebunden' : 'Stabile Laufzeit')),
			'contract_factor' => $contractFactor,
			'reputation' => $reputation,
			'reputation_label' => $reputation >= 85 ? 'Legende' : ($reputation >= 60 ? 'Star' : ($reputation >= 35 ? 'Etabliert' : 'Aufbau')),
			'reputation_factor' => $reputationFactor,
			'league_name' => $leagueName,
			'league_strength' => $leagueStrength,
			'league_factor' => $leagueFactor,
			'demand_signals' => $demand,
			'demand_label' => $demand >= 5 ? 'Sehr hohe Nachfrage' : ($demand >= 2 ? 'Mehrere Interessenten' : ($demand === 1 ? 'Beobachtet' : 'Keine aktive Nachfrage')),
			'demand_factor' => $demandFactor,
		);
	}

	private static function countDemandSignals(DbConnection $db, $playerId) {
		$playerId = (int) $playerId;
		if ($playerId < 1) {
			return 0;
		}
		$count = 0;
		if (self::tableExists($db, 'transfer_offer')) {
			$r = @$db->connection->query('SELECT COUNT(*) AS cnt FROM transfer_offer WHERE player_id = ' . $playerId . ' AND rejected_date = 0');
			if ($r) {
				$row = $r->fetch_array(); $r->free(); $count += (int) ($row['cnt'] ?? 0);
			}
		}
		if (self::tableExists($db, 'scouting_watchlist')) {
			$r = @$db->connection->query('SELECT COUNT(*) AS cnt FROM scouting_watchlist WHERE player_id = ' . $playerId);
			if ($r) {
				$row = $r->fetch_array(); $r->free(); $count += (int) ($row['cnt'] ?? 0);
			}
		}
		if (self::tableExists($db, 'transferroom_suggestion')) {
			$r = @$db->connection->query("SELECT COUNT(*) AS cnt FROM transferroom_suggestion WHERE player_id = " . $playerId . " AND status IN ('open','interested')");
			if ($r) {
				$row = $r->fetch_array(); $r->free(); $count += (int) ($row['cnt'] ?? 0);
			}
		}
		return min(20, $count);
	}

	private static function tableExists(DbConnection $db, $table) {
		$safe = preg_replace('/[^a-z0-9_]/i', '', (string) $table);
		$res = @$db->connection->query("SHOW TABLES LIKE '" . $db->connection->real_escape_string($safe) . "'");
		if (!$res) {
			return false;
		}
		$exists = $res->num_rows > 0;
		$res->free();
		return $exists;
	}
}

?>
