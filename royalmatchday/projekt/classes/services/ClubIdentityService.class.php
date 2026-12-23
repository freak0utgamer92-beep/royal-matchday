<?php

class ClubIdentityService {

	private static $_schemaEnsured = false;

	private static function definitions() {
		return array(
			'youth' => array(
				'name' => 'Talentschmiede',
				'description' => 'Der Fokus liegt auf Ausbildung, Entwicklung und Einsatz junger Spieler.'
			),
			'mercenary' => array(
				'name' => 'Söldnerclub',
				'description' => 'Kurzfristiger Erfolg durch erfahrene Profis und hohe Kaderfluktuation.'
			),
			'south_america' => array(
				'name' => 'Südamerika-Connection',
				'description' => 'Technisch starke und kreative Spieler aus Südamerika prägen den Kader.'
			),
			'defensive' => array(
				'name' => 'Defensiv-Schule',
				'description' => 'Kompakte Ordnung, wenige Gegentore und ein pragmatischer Matchplan.'
			),
			'tradition' => array(
				'name' => 'Traditionsverein',
				'description' => 'Loyalität, Historie und Vereinskultur stehen im Mittelpunkt.'
			),
			'attractive' => array(
				'name' => 'Attraktiver Fußball',
				'description' => 'Offensiver Stil mit hohem Tempo, Risiko und vielen Toren.'
			),
			'investor' => array(
				'name' => 'Investorenprojekt',
				'description' => 'Hohe Budgets, große Namen und ein klarer Fokus auf Starqualität.'
			),
			'regional' => array(
				'name' => 'Regionale Verbundenheit',
				'description' => 'Der Verein setzt bewusst auf regionale Identität und lokale Spielerprofile.'
			),
			'wing' => array(
				'name' => 'Flügelsturm-Klub',
				'description' => 'Das Spiel läuft über außen: Tempo, Dribblings und Flanken.'
			),
			'success' => array(
				'name' => 'Erfolgsjäger',
				'description' => 'Konsequenter Fokus auf Punkte, Tabellenplatz und Titel.'
			),
			'surprise' => array(
				'name' => 'Wundertüten-Team',
				'description' => 'Unkonventioneller Kader-Mix mit hoher Variabilität und Überraschungsmoment.'
			)
		);
	}

	public static function getProfileForClub(WebSoccer $websoccer, DbConnection $db, $clubId, bool $readOnly = false) {
		$clubId = (int) $clubId;
		if ($clubId < 1) {
			return array();
		}
		if (!$readOnly) self::ensureSchema($db);

		$club = self::getClubBase($db, $clubId);
		if (empty($club) || !empty($club['nationalteam'])) {
			return array();
		}

		$squad = self::getSquadSummary($db, $clubId);
		$defs = self::definitions();
		$scores = array();
		foreach ($defs as $key => $meta) {
			$scores[$key] = 0;
		}

		$matches = max(1, (int) ($club['sa_spiele'] ?? 0));
		$goalsForPerMatch = ((int) ($club['sa_tore'] ?? 0)) / $matches;
		$goalsAgainstPerMatch = ((int) ($club['sa_gegentore'] ?? 0)) / $matches;
		$pointsPerMatch = ((int) ($club['sa_punkte'] ?? 0)) / $matches;
		$budget = (int) ($club['finanz_budget'] ?? 0);
		$titles = (int) ($club['meisterschaften'] ?? 0);
		$historyLen = mb_strlen(trim((string) ($club['history'] ?? '')));

		$playerCount = max(1, (int) ($squad['players'] ?? 0));
		$youngShare = ((int) ($squad['young_players'] ?? 0)) / $playerCount;
		$oldShare = ((int) ($squad['old_players'] ?? 0)) / $playerCount;
		$wingShare = ((int) ($squad['wing_players'] ?? 0)) / $playerCount;
		$southAmericaShare = ((int) ($squad['south_america_players'] ?? 0)) / $playerCount;
		$regionalShare = ((int) ($squad['regional_players'] ?? 0)) / $playerCount;
		$avgMarketValue = ((int) ($squad['sum_marketvalue'] ?? 0)) / $playerCount;
		$nationVariety = (int) ($squad['nations_count'] ?? 0);

		$scores['youth'] += (int) round($youngShare * 70);
		$scores['youth'] += (int) round(max(0, 26 - (float) ($squad['avg_age'] ?? 26)) * 4);

		$scores['mercenary'] += (int) round($oldShare * 65);
		$scores['mercenary'] += ($avgMarketValue > 3500000) ? 20 : 0;

		$scores['south_america'] += (int) round($southAmericaShare * 100);

		$scores['defensive'] += (int) round(max(0, 2.1 - $goalsAgainstPerMatch) * 45);
		$scores['defensive'] += ($goalsForPerMatch < 1.5) ? 10 : 0;

		$scores['tradition'] += min(35, (int) floor($historyLen / 120));
		$scores['tradition'] += min(25, $titles * 2);

		$scores['attractive'] += (int) round(max(0, $goalsForPerMatch - 1.2) * 40);
		$scores['attractive'] += ($goalsAgainstPerMatch > 1.4) ? 8 : 0;

		$scores['investor'] += ($budget > 25000000) ? 35 : (($budget > 12000000) ? 20 : 0);
		$scores['investor'] += ($avgMarketValue > 5000000) ? 25 : (($avgMarketValue > 2500000) ? 12 : 0);

		$scores['regional'] += (int) round($regionalShare * 100);

		$scores['wing'] += (int) round($wingShare * 85);

		$scores['success'] += (int) round($pointsPerMatch * 28);
		$scores['success'] += min(24, $titles * 2);

		$scores['surprise'] += min(40, max(0, $nationVariety - 4) * 3);
		$scores['surprise'] += ($southAmericaShare > 0.20 && $regionalShare > 0.25) ? 15 : 0;

		foreach ($scores as $k => $v) {
			$scores[$k] = max(0, min(100, (int) $v));
		}
		$persisted = !$readOnly || ImportGovernanceService::tableExists($db, 'club_identity_profile')
			? self::loadPersistedScores($db, $clubId) : array();
		if (!empty($persisted)) {
			$scores = self::blendScores($scores, $persisted, 0.65);
		}

		if ($readOnly) unset($scores['investor']);
		arsort($scores);
		$primaryKey = (string) array_key_first($scores);
		$secondary = array_slice($scores, 0, 3, true);
		$primaryMeta = $defs[$primaryKey];

		$topScore = max(1, (int) ($scores[$primaryKey] ?? 1));
		$secondaryRows = array();
		foreach ($secondary as $k => $val) {
			$secondaryRows[] = array(
				'key' => $k,
				'name' => $defs[$k]['name'],
				'score' => (int) $val,
				'pct' => (int) round(((int) $val / $topScore) * 100)
			);
		}
		if (!$readOnly) self::persistProfile($db, $clubId, $scores, $primaryKey);

		return array(
			'primary_key' => $primaryKey,
			'primary_name' => $primaryMeta['name'],
			'primary_description' => $primaryMeta['description'],
			'scores' => $scores,
			'dimensions' => $defs,
			'top3' => $secondaryRows
		);
	}

	private static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$_schemaEnsured) {
			return;
		}
		$db->executeQuery("CREATE TABLE IF NOT EXISTS `club_identity_profile` (
			`club_id` INT(10) NOT NULL,
			`scores_json` TEXT NULL,
			`primary_key` VARCHAR(40) NULL,
			`target_key` VARCHAR(40) NULL,
			`updated_ts` INT(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`club_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8;");
		$db->executeQuery("CREATE TABLE IF NOT EXISTS `club_identity_history` (
			`id` INT(10) NOT NULL AUTO_INCREMENT,
			`club_id` INT(10) NOT NULL,
			`primary_key` VARCHAR(40) NULL,
			`scores_json` TEXT NULL,
			`created_ts` INT(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `idx_ci_hist_club` (`club_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8;");
		self::$_schemaEnsured = true;
	}

	private static function loadPersistedScores(DbConnection $db, $clubId) {
		$res = $db->querySelect('scores_json', 'club_identity_profile', 'club_id = %d', (int) $clubId, 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) { $res->free(); }
		if (!$row || empty($row['scores_json'])) {
			return array();
		}
		$data = @json_decode((string) $row['scores_json'], true);
		return is_array($data) ? $data : array();
	}

	private static function blendScores(array $freshScores, array $storedScores, $freshWeight) {
		$out = array();
		foreach ($freshScores as $key => $value) {
			$fresh = (int) $value;
			$stored = isset($storedScores[$key]) ? (int) $storedScores[$key] : $fresh;
			$blended = (int) round(($fresh * $freshWeight) + ($stored * (1.0 - $freshWeight)));
			$out[$key] = max(0, min(100, $blended));
		}
		return $out;
	}

	private static function persistProfile(DbConnection $db, $clubId, array $scores, $primaryKey) {
		$clubId = (int) $clubId;
		$primaryKey = (string) $primaryKey;
		$json = $db->connection->real_escape_string((string) json_encode($scores));
		$pk = $db->connection->real_escape_string($primaryKey);
		$now = (int) getNowAsTimestamp();
		$db->executeQuery("INSERT INTO club_identity_profile (club_id, scores_json, primary_key, updated_ts)
			VALUES (" . $clubId . ", '" . $json . "', '" . $pk . "', " . $now . ")
			ON DUPLICATE KEY UPDATE scores_json = VALUES(scores_json), primary_key = VALUES(primary_key), updated_ts = VALUES(updated_ts)");
		$db->executeQuery("INSERT INTO club_identity_history (club_id, primary_key, scores_json, created_ts)
			VALUES (" . $clubId . ", '" . $pk . "', '" . $json . "', " . $now . ")");
	}

	private static function getClubBase(DbConnection $db, $clubId) {
		$sql = "SELECT C.id, C.nationalteam, C.finanz_budget, C.meisterschaften, C.history, C.sa_spiele, C.sa_tore, C.sa_gegentore, C.sa_punkte, L.land AS league_land
			FROM verein C
			LEFT JOIN liga L ON L.id = C.liga_id
			WHERE C.id = " . (int) $clubId . " LIMIT 1";
		$res = @$db->connection->query($sql);
		if (!$res) {
			return array();
		}
		$row = $res->fetch_assoc();
		$res->free();
		return is_array($row) ? $row : array();
	}

	private static function getSquadSummary(DbConnection $db, $clubId) {
		$landExpr = "COALESCE((SELECT L.land FROM liga L INNER JOIN verein C2 ON C2.liga_id = L.id WHERE C2.id = " . (int) $clubId . " LIMIT 1), '')";
		$sql = "SELECT
				COUNT(*) AS players,
				AVG(COALESCE(P.age, TIMESTAMPDIFF(YEAR, P.geburtstag, CURDATE()))) AS avg_age,
				SUM(CASE WHEN COALESCE(P.age, TIMESTAMPDIFF(YEAR, P.geburtstag, CURDATE())) <= 21 THEN 1 ELSE 0 END) AS young_players,
				SUM(CASE WHEN COALESCE(P.age, TIMESTAMPDIFF(YEAR, P.geburtstag, CURDATE())) >= 30 THEN 1 ELSE 0 END) AS old_players,
				SUM(CASE WHEN P.position_main IN ('LM','RM') THEN 1 ELSE 0 END) AS wing_players,
				SUM(CASE WHEN P.nation IN ('Brasilien','Argentinien','Uruguay','Kolumbien','Chile','Paraguay','Peru','Ecuador','Venezuela','Bolivien') THEN 1 ELSE 0 END) AS south_america_players,
				SUM(CASE WHEN " . $landExpr . " != '' AND P.nation = " . $landExpr . " THEN 1 ELSE 0 END) AS regional_players,
				SUM(COALESCE(P.marktwert,0)) AS sum_marketvalue,
				COUNT(DISTINCT NULLIF(TRIM(P.nation), '')) AS nations_count
			FROM spieler P
			WHERE P.verein_id = " . (int) $clubId . " AND P.status = '1' AND P.team_type = 'first'";
		$res = @$db->connection->query($sql);
		if (!$res) {
			return array();
		}
		$row = $res->fetch_assoc();
		$res->free();
		return is_array($row) ? $row : array();
	}
}

?>
