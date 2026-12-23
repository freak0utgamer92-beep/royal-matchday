<?php

/**
 * Manuelle Qualitätskontrolle für Spieler-Stärken.
 *
 * Die Seite ist bewusst nur ein Prüf- und Freigabewerkzeug: Sie ändert keine
 * Werte beim Aufruf. Ein Vorschlag wird erst nach dem einzelnen Klick des
 * Administrators gespeichert.
 */

if (empty($admin) || (empty($admin['r_admin']) && empty($admin['r_demo']))) {
	echo '<p>' . escapeOutput(getMessage('error_access_denied')) . '</p>';
	exit;
}

if (!class_exists('MarketValueStrengthSystemService')) {
	require_once BASE_FOLDER . '/classes/services/MarketValueStrengthSystemService.class.php';
}
if (!class_exists('PlayerGlobalAttributeService')) {
	require_once BASE_FOLDER . '/classes/services/PlayerGlobalAttributeService.class.php';
}
if (!class_exists('PlayerAttributeDefinitionService')) {
	require_once BASE_FOLDER . '/classes/services/PlayerAttributeDefinitionService.class.php';
}
if (!class_exists('TransfermarktImportService')) {
	require_once BASE_FOLDER . '/classes/services/TransfermarktImportService.class.php';
}

if (!function_exists('playerStrengthAuditName')) {
	function playerStrengthAuditName(array $player) {
		$name = trim((string) ($player['kunstname'] ?? ''));
		if ($name === '') {
			$name = trim((string) ($player['vorname'] ?? '') . ' ' . (string) ($player['nachname'] ?? ''));
		}
		return $name !== '' ? $name : ('Spieler #' . (int) ($player['id'] ?? 0));
	}
}

if (!function_exists('playerStrengthAuditTeamType')) {
	/**
	 * The team type belongs to the club record, not necessarily to the player
	 * record. Keep the player fallback for older installations.
	 */
	function playerStrengthAuditTeamType(array $player) {
		$teamType = strtolower(trim((string) ($player['club_team_type'] ?? $player['team_type'] ?? 'first')));
		return in_array($teamType, array('u19', 'u23', 'reserve'), true) ? $teamType : 'first';
	}
}

if (!function_exists('playerStrengthAuditSalaryForStrength')) {
	/**
	 * Contract salaries originated from the old strength before the correction.
	 * Reuse the importer formula so audit changes and fresh imports share one
	 * economic scale. A lower corrected strength therefore also lowers salary.
	 */
	function playerStrengthAuditSalaryForStrength(array $player, $newStrength) {
		$teamType = (string) ($player['club_team_type'] ?? $player['team_type'] ?? 'first');
		$marketValue = max(0, (int) ($player['marktwert'] ?? 0));
		$fallback = max(1000, (int) ($player['vertrag_gehalt'] ?? 1000));
		return (int) TransfermarktImportService::computeImportedPlayerSalary(
			$teamType,
			max(1, min(99, (int) $newStrength)),
			$marketValue,
			$fallback
		);
	}
}

if (!function_exists('playerStrengthAuditReviewKey')) {
	function playerStrengthAuditReviewKey(array $player) {
		$id = max(0, (int) ($player['id'] ?? 0));
		return (($player['audit_entity'] ?? 'senior') === 'youth') ? (2000000000 + $id) : $id;
	}
}

if (!function_exists('playerStrengthAuditYouthRecommendation')) {
	/** Current youth strength is derived from the academy curve; potential is only a ceiling. */
	function playerStrengthAuditYouthRecommendation(array $player) {
		$age = max(14, min(21, (int) ($player['age'] ?? 16)));
		$marketValue = max(0, (int) ($player['marktwert'] ?? 0));
		$marketCorridor = MarketValueStrengthSystemService::getStrengthCorridorForMv($marketValue, true);
		$matches = max(0, (int) ($player['st_matches'] ?? 0));
		$goals = max(0, (int) ($player['st_goals'] ?? 0));
		$assists = max(0, (int) ($player['st_assists'] ?? 0));
		$ageCapByYear = array(14 => 38, 15 => 45, 16 => 53, 17 => 61, 18 => 69, 19 => 76, 20 => 82, 21 => 88);
		$ageBaseByYear = array(14 => 20, 15 => 25, 16 => 30, 17 => 35, 18 => 41, 19 => 48, 20 => 56, 21 => 64);
		$ageCap = $ageCapByYear[$age];
		$marketBase = (int) round(((int) $marketCorridor[0] + (int) $marketCorridor[1]) / 2);
		$practiceBonus = min(8, (int) floor($matches / 3)) + min(3, (int) floor(($goals + $assists) / 5));
		$suggested = max($ageBaseByYear[$age], $marketBase + max(0, $age - 16) * 2) + $practiceBonus;
		$potential = max(0, min(99, (int) ($player['potenzial'] ?? 0)));
		if ($potential > 0 && $potential < $ageCap) $suggested = min($suggested, max($ageBaseByYear[$age], $potential - 2));
		$suggested = max(1, min($ageCap, (int) round($suggested)));
		$min = max(1, min($suggested - 10, (int) $marketCorridor[0]));
		$max = max($min, min($ageCap, max($suggested + 8, (int) $marketCorridor[1])));
		return array('min'=>$min, 'max'=>$max, 'suggested'=>$suggested, 'experience'=>$matches,
			'source'=>'Jugendentwicklungs-Korridor (Alter, Einsätze, Marktwert; Potenzial nur als Obergrenze)',
			'protected'=>(int) ($player['w_staerke'] ?? $player['strength'] ?? 0) <= $suggested + 3,
			'fm_rating'=>0, 'profile_attribute_rating'=>null, 'attribute_rating'=>null, 'youth_age_cap'=>$ageCap, 'youth_potential'=>$potential);
	}
}

if (!function_exists('playerStrengthAuditRecommendation')) {
	function playerStrengthAuditRecommendation(array $player) {
		if (($player['audit_entity'] ?? 'senior') === 'youth') return playerStrengthAuditYouthRecommendation($player);
		$marketValue = max(0, (int) ($player['marktwert'] ?? 0));
		$age = max(14, min(45, (int) ($player['age'] ?? 25)));
		$corridor = MarketValueStrengthSystemService::getStrengthCorridorForMv($marketValue, false);
		$min = (int) $corridor[0];
		$max = (int) $corridor[1];

		// Der Vorschlag folgt bewusst immer dem Marktwert-Korridor. FMInside und
		// Detailattribute bleiben Prüfhilfen, dürfen aber keine 90er-Stärke für
		// einen Spieler mit niedrigem Marktwert erzeugen.
		$seasonGames = max(0, (int) ($player['sa_spiele'] ?? 0));
		$careerGames = max(0, (int) ($player['st_spiele'] ?? 0));
		$experienceBonus = min(3, (int) floor(($seasonGames + $careerGames) / 30));
		$ageCorrection = $age <= 17 ? -5 : ($age <= 19 ? -3 : ($age <= 21 ? -1 : ($age >= 34 ? -3 : ($age >= 30 ? -1 : 0))));
		$teamType = playerStrengthAuditTeamType($player);
		$squadCorrection = $teamType === 'u19' ? -5 : ($teamType === 'u23' ? -3 : ($teamType === 'reserve' ? -2 : 2));
		$marketSuggestion = (int) round((($min + $max) / 2) + $experienceBonus + $ageCorrection + $squadCorrection);
		$marketSuggestion = max($min, min($max, $marketSuggestion));

		// FMInside liefert eine bereits auf die FTG-Skala (1-100) umgerechnete
		// Gesamtstärke. Sie ist bei echten Profiltreffern belastbarer als ein
		// Marktwert, der z. B. bei älteren Weltklassespielern deutlich sinken kann.
		$fmRawRating = (int) ($player['fminside_rating'] ?? 0);
		// Older imports stored FMInside's 1-200 values verbatim. New imports
		// already store 1-100, so normalize only values above the FTG scale.
		$fmRating = $fmRawRating > 100 ? (int) round($fmRawRating / 2) : $fmRawRating;
		$fmRating = max(0, min(100, $fmRating));
		// FMInside und Profilattribute erklären, warum ein Spieler auffällt;
		// sie überschreiben den Marktwert-Korridor nicht.
		$profileAttributeRating = playerStrengthAuditProfileAttributeRating($player);
		$attributeRating = playerStrengthAuditAttributeRating($player);
		$teamTypeLabel = $teamType === 'u19' ? 'U19' : ($teamType === 'u23' ? 'U23' : ($teamType === 'reserve' ? 'Reserve' : 'Profikader'));
		$source = 'Marktwert-, Alters- und Kaderkorrektur (' . $teamTypeLabel . ')';
		$suggested = $marketSuggestion;
		$protected = (int) ($player['w_staerke'] ?? 0) <= $suggested + 3;

		return array(
			'min' => $min,
			'max' => $max,
			'suggested' => max(1, min(99, $suggested)),
			'experience' => $seasonGames + $careerGames,
			'source' => $source,
			'protected' => $protected,
			'fm_rating' => $fmRating,
			'profile_attribute_rating' => $profileAttributeRating,
			'attribute_rating' => $attributeRating,
		);
	}
}

if (!function_exists('playerStrengthAuditIsEstablishedElite')) {
	/**
	 * Weltklassespieler im Profikader werden nicht aus einer automatischen
	 * Marktwert-Korridorprüfung abgeleitet. Ihr hoher Wert ist bewusst Teil der
	 * Spielbalance und soll nicht von einer pauschalen Prüfung heruntergesetzt
	 * werden. Offensichtliche Fehler bei Reserve- und Jugendspielern bleiben
	 * davon ausdrücklich unberührt.
	 */
	function playerStrengthAuditIsEstablishedElite(array $player) {
		$marketValue = max(0, (int) ($player['marktwert'] ?? 0));
		$currentStrength = max(0, (int) ($player['w_staerke'] ?? 0));
		$age = max(0, (int) ($player['age'] ?? 0));
		$teamType = playerStrengthAuditTeamType($player);
		$isYouthOrReserve = in_array($teamType, array('u19', 'u23', 'reserve'), true);
		return !$isYouthOrReserve
			&& $age >= 19 && $age <= 33
			&& $marketValue >= 50000000
			&& $currentStrength >= 85;
	}
}

if (!function_exists('playerStrengthAuditMainPosition')) {
	function playerStrengthAuditMainPosition(array $player) {
		$main = trim((string) ($player['position_main'] ?? ''));
		if ($main === '' && in_array((string) ($player['position'] ?? ''), array('Torwart', 'goaly'), true)) {
			$main = 'T';
		}
		return class_exists('PlayerAttributeDefinitionService')
			? PlayerAttributeDefinitionService::normalizeMainPosition($main)
			: $main;
	}
}

if (!function_exists('playerStrengthAuditPositionSlotRating')) {
	/**
	 * The eight pa_* values are the attributes that directly determine FTG's
	 * strength. They are position specific, so a goalkeeper is evaluated from
	 * reflexes, positioning, catching, distribution and command of the area.
	 */
	function playerStrengthAuditPositionSlotRating(array $player) {
		if (!class_exists('PlayerAttributeDefinitionService')) {
			return null;
		}
		$hasCustomValue = false;
		for ($i = 1; $i <= 8; $i++) {
			$key = 'pa_' . $i;
			if (!isset($player[$key]) || !is_numeric($player[$key])) {
				return null;
			}
			$value = (int) $player[$key];
			if ($value < 1 || $value > 99) {
				return null;
			}
			if ($value !== 50) {
				$hasCustomValue = true;
			}
		}
		// A complete block of default 50 values is not a real player profile.
		if (!$hasCustomValue) {
			return null;
		}
		$player['position_main'] = playerStrengthAuditMainPosition($player);
		return (int) PlayerAttributeDefinitionService::computeOverallStrength($player);
	}
}

if (!function_exists('playerStrengthAuditProfileAttributeSource')) {
	function playerStrengthAuditProfileAttributeSource(array $player) {
		if (playerStrengthAuditPositionSlotRating($player) !== null) {
			return playerStrengthAuditMainPosition($player) === 'T'
				? 'positionsgewichtete Torwartattribute'
				: 'positionsgewichtete FTG-Profilattribute';
		}
		return playerStrengthAuditMainPosition($player) === 'T'
			? 'sichtbare Torwart-Profilattribute'
			: 'sichtbare FTG-Profilattribute';
	}
}

if (!function_exists('playerStrengthAuditProfileAttributeRating')) {
	/**
	 * Calculates a conservative reference from the attributes rendered on the
	 * FTG player page. The best values alone do not make a 90-rated player:
	 * the full profile remains part of the result.
	 */
	function playerStrengthAuditProfileAttributeRating(array $player) {
		$positionSlotRating = playerStrengthAuditPositionSlotRating($player);
		if ($positionSlotRating !== null) {
			return $positionSlotRating;
		}

		$keys = class_exists('PlayerGlobalAttributeService')
			? PlayerGlobalAttributeService::getAllAttributeKeys()
			: array();
		$positionMain = playerStrengthAuditMainPosition($player);
		if ($positionMain === 'T') {
			// Field player values such as finishing, tackling, stamina or dribbling
			// must not turn a goalkeeper into a top-rated player. If no pa_* profile
			// exists yet, use only the available goalkeeper-relevant global values.
			$weights = array(
				'reaktionsgeschwindigkeit' => 0.16,
				'stellungsspiel' => 0.14,
				'konzentration' => 0.10,
				'strafraumbeherrschung' => 0.12,
				'elfmeter_halten' => 0.07,
				'abschlaege' => 0.08,
				'kommunikation' => 0.08,
				'ballannahme' => 0.07,
				'passspiel_kurz' => 0.06,
				'passspiel_lang' => 0.04,
				'beweglichkeit' => 0.04,
				'sprungkraft' => 0.04,
			);
			$weightedSum = 0.0;
			$weightTotal = 0.0;
			foreach ($weights as $key => $weight) {
				$column = PlayerGlobalAttributeService::getDbColumnForKey($key);
				if (!isset($player[$column]) || !is_numeric($player[$column])) {
					continue;
				}
				$value = (int) $player[$column];
				if ($value < 1 || $value > 100) {
					continue;
				}
				$weightedSum += $value * $weight;
				$weightTotal += $weight;
			}
			if ($weightTotal >= 0.45) {
				return max(1, min(99, (int) round($weightedSum / $weightTotal)));
			}
		}

		$values = array();
		foreach ($keys as $key) {
			if (PlayerGlobalAttributeService::shouldSkipAttributeForMainPosition($key, $positionMain)) {
				continue;
			}
			$column = class_exists('PlayerGlobalAttributeService')
				? PlayerGlobalAttributeService::getDbColumnForKey($key)
				: 'ga_' . $key;
			if (!isset($player[$column]) || !is_numeric($player[$column])) {
				continue;
			}
			$value = (int) $player[$column];
			if ($value >= 1 && $value <= 100) {
				$values[] = $value;
			}
		}
		if (count($values) < 12) {
			return null;
		}
		rsort($values, SORT_NUMERIC);
		$topValues = array_slice($values, 0, min(8, count($values)));
		$topAverage = array_sum($topValues) / count($topValues);
		$allAverage = array_sum($values) / count($values);
		return max(1, min(99, (int) round(($topAverage * 0.45) + ($allAverage * 0.55))));
	}
}

if (!function_exists('playerStrengthAuditAttributeRating')) {
	/**
	 * Creates a conservative 1-100 reference from genuine FMInside profile
	 * attributes. An imported profile can contain either 1-20 or 1-100 values.
	 */
	function playerStrengthAuditAttributeRating(array $player) {
		$attributes = json_decode((string) ($player['fminside_attributes_json'] ?? ''), true);
		if (!is_array($attributes)) {
			return null;
		}
		$values = array();
		foreach ($attributes as $value) {
			if (!is_numeric($value)) {
				continue;
			}
			$value = (float) $value;
			if ($value < 1 || $value > 100) {
				continue;
			}
			$values[] = $value;
		}
		if (count($values) < 8) {
			return null;
		}
		$maxValue = max($values);
		if ($maxValue <= 20) {
			foreach ($values as &$value) {
				$value *= 5;
			}
			unset($value);
		}
		rsort($values, SORT_NUMERIC);
		$topValues = array_slice($values, 0, min(8, count($values)));
		$topAverage = array_sum($topValues) / count($topValues);
		$allAverage = array_sum($values) / count($values);
		return max(1, min(99, (int) round(($topAverage * 0.65) + ($allAverage * 0.35))));
	}
}

if (!function_exists('playerStrengthAuditFindPlayer')) {
	function playerStrengthAuditFindPlayer($db, $playerId, $entity = 'senior') {
		$isYouth = $entity === 'youth';
		$result = $isYouth
			? $db->querySelect('Y.*,V.name AS club_name,V.team_type AS club_team_type', 'youthplayer AS Y LEFT JOIN verein AS V ON V.id = Y.team_id', 'Y.id = %d', (int) $playerId, 1)
			: $db->querySelect('P.*,V.name AS club_name,V.team_type AS club_team_type', 'spieler AS P LEFT JOIN verein AS V ON V.id = P.verein_id', "P.id = %d AND P.status = '1'", (int) $playerId, 1);
		$row = $result ? $result->fetch_array() : null;
		if ($result) $result->free();
		if (!$row) return null;
		if ($isYouth) { $row['audit_entity'] = 'youth'; $row['w_staerke'] = (int) ($row['strength'] ?? 0); $row['club_team_type'] = 'u19'; }
		return $row;
	}
}

if (!function_exists('playerStrengthAuditEnsureReviewTable')) {
	function playerStrengthAuditEnsureReviewTable($db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) return;
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `player_strength_audit_review` (
			`player_id` int(10) unsigned NOT NULL,
			`reviewed_strength` tinyint(3) unsigned NOT NULL,
			`reviewed_at` int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY (`player_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");
	}
}

if (!function_exists('playerStrengthAuditMarkManualReview')) {
	function playerStrengthAuditMarkManualReview($db, $playerId, $strength) {
		playerStrengthAuditEnsureReviewTable($db);
		$db->queryDelete('player_strength_audit_review', 'player_id = %d', (int) $playerId);
		$db->queryInsert(array(
			'player_id' => (int) $playerId,
			'reviewed_strength' => max(1, min(99, (int) $strength)),
			'reviewed_at' => getNowAsTimestamp()
		), 'player_strength_audit_review');
	}
}

if (!function_exists('playerStrengthAuditNormalizedName')) {
	function playerStrengthAuditNormalizedName($name) {
		$name = trim((string) $name);
		if (function_exists('iconv')) {
			$converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name);
			if ($converted !== false) {
				$name = $converted;
			}
		}
		$name = strtolower($name);
		return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $name));
	}
}

if (!function_exists('playerStrengthAuditEnsureProtectionTable')) {
	function playerStrengthAuditEnsureProtectionTable($db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) return;
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `player_strength_audit_protection` (
			`normalized_name` varchar(160) NOT NULL,
			`reason` varchar(160) NOT NULL DEFAULT '',
			PRIMARY KEY (`normalized_name`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		// Der Katalog schützt bekannte reale Profis auch dann, wenn ihr
		// Marktwert wegen des Alters bereits deutlich gesunken ist. Er kann
		// über die Tabelle ohne Änderung an der Prüfungslogik erweitert werden.
		$names = array(
			'Alisson','Alisson Becker','Virgil van Dijk','Kevin De Bruyne','Paulo Dybala','Marc ter Stegen','Marc-André ter Stegen',
			'Kylian Mbappé','Erling Haaland','Vinícius Júnior','Jude Bellingham','Rodri','Mohamed Salah','Harry Kane','Robert Lewandowski',
			'Lionel Messi','Cristiano Ronaldo','Neymar','Ousmane Dembélé','Lamine Yamal','Jamal Musiala','Florian Wirtz','Bukayo Saka',
			'Pedri','Gavi','Lautaro Martínez','Victor Osimhen','Khvicha Kvaratskhelia','Rafael Leão','Alexander Isak','Cole Palmer','Phil Foden',
			'Declan Rice','Federico Valverde','Eduardo Camavinga','Aurélien Tchouaméni','Martin Ødegaard','Bruno Fernandes','Bernardo Silva',
			'Antoine Griezmann','Son Heung-min','Viktor Gyökeres','Julián Álvarez','Dušan Vlahović','Marcus Thuram','Achraf Hakimi',
			'Theo Hernández','Alphonso Davies','Trent Alexander-Arnold','William Saliba','Rúben Dias','Antonio Rüdiger','Ronald Araújo',
			'Marquinhos','Gianluigi Donnarumma','Thibaut Courtois','Mike Maignan','Manuel Neuer','Ederson','Jan Oblak'
		);
		foreach ($names as $name) {
			$normalized = playerStrengthAuditNormalizedName($name);
			if ($normalized === '') {
				continue;
			}
			@$db->connection->query("INSERT IGNORE INTO `player_strength_audit_protection` (`normalized_name`,`reason`) VALUES ('"
				. $db->connection->real_escape_string($normalized) . "','Bekannter Weltfußballer')");
		}
	}
}

if (!function_exists('playerStrengthAuditIsProtectedWorldPlayer')) {
	function playerStrengthAuditIsProtectedWorldPlayer($db, array $player) {
		static $knownNames = null;
		if ($knownNames === null) {
			playerStrengthAuditEnsureProtectionTable($db);
			$knownNames = array();
			$result = @$db->connection->query("SELECT `normalized_name` FROM `player_strength_audit_protection`");
			if ($result) {
				while ($row = $result->fetch_assoc()) {
					$knownNames[(string) $row['normalized_name']] = true;
				}
				$result->free();
			}
		}
		$name = playerStrengthAuditNormalizedName(playerStrengthAuditName($player));
		return $name !== '' && !empty($knownNames[$name]);
	}
}

if (!function_exists('playerStrengthAuditIsEstablishedFirstTeamProfessional')) {
	function playerStrengthAuditIsEstablishedFirstTeamProfessional(array $player) {
		$age = max(0, (int) ($player['age'] ?? 0));
		$teamType = playerStrengthAuditTeamType($player);
		return $age >= 24 && !in_array($teamType, array('u19', 'u23', 'reserve'), true);
	}
}

if (!function_exists('playerStrengthAuditFindCandidates')) {
	function playerStrengthAuditFindCandidates($db, $minimumGap, $fmMinimumGap, $clubFilter, $limit = 500) {
		$minimumGap = max(5, min(50, (int) $minimumGap));
		$fmMinimumGap = max(1, min(50, (int) $fmMinimumGap));
		$limit = max(1, min(500, (int) $limit));
		playerStrengthAuditEnsureReviewTable($db);
		playerStrengthAuditEnsureProtectionTable($db);
		// Die Prüfung wird zunächst bewusst auf den Entwicklungs- und
		// Ergänzungsspielerbereich begrenzt. Etablierte Namen mit höherem
		// Marktwert werden nicht automatisiert zur Korrektur vorgeschlagen.
		$where = "P.status = '1' AND P.w_staerke > 0 AND P.marktwert BETWEEN 0 AND 10000000";
		// A manual save is an explicit administrator decision. Show the player
		// again only if the stored strength later changes.
		$where .= ' AND (R.player_id IS NULL OR R.reviewed_strength <> P.w_staerke)';
		if (trim((string) $clubFilter) !== '') {
			$escapedClub = $db->connection->real_escape_string(trim((string) $clubFilter));
			$where .= " AND V.name LIKE '%" . $escapedClub . "%'";
		}

		$players = array();
		$result = $db->querySelect(
			'P.*,V.name AS club_name,V.team_type AS club_team_type',
			'spieler AS P LEFT JOIN verein AS V ON V.id = P.verein_id LEFT JOIN player_strength_audit_review AS R ON R.player_id = P.id',
			$where . ' ORDER BY P.w_staerke DESC, ABS(P.w_staerke - COALESCE(P.fminside_rating,P.w_staerke)) DESC, P.marktwert ASC, P.id ASC',
			array(),
			$limit
		);
		while ($row = $result->fetch_array()) {
			// Die erste Bereinigungsrunde gilt nur Entwicklungs- und
			// Ergänzungsspielern. Erfahrene Profis sowie der Weltfußball-Katalog
			// sind immer geschützt.
			// A strength of 90+ with a market value up to 10 Mio. € is always
			// suspicious unless it is explicitly protected in the world-player
			// catalog. This catches old import leftovers even for adult pros.
			$isExtremeLowValue90 = (int) $row['w_staerke'] >= 90;
			if ((playerStrengthAuditIsEstablishedFirstTeamProfessional($row) && !$isExtremeLowValue90)
				|| playerStrengthAuditIsProtectedWorldPlayer($db, $row)) {
				continue;
			}
			// Spieler wie Dembélé oder Vinícius gehören bei passendem Marktwert,
			// Profikader und hoher Stärke nicht in die Korrekturliste.
			if (playerStrengthAuditIsEstablishedElite($row)) {
				continue;
			}
			$recommendation = playerStrengthAuditRecommendation($row);
			$referenceMax = max((int) $recommendation['max'], (int) $recommendation['suggested'] + 3);
			$gap = (int) $row['w_staerke'] - $referenceMax;
			// Ein vollständiges FTG- oder FM-Attributprofil ist ein eigener
			// Prüfhaken. Marktwert-Korridore sind absichtlich grob und würden
			// sonst z. B. einen 19-Jährigen mit 5 Mio. Marktwert und Stärke 100
			// trotz eines klar niedrigeren Attributprofils übersehen.
			$hasAttributeEvidence = $recommendation['profile_attribute_rating'] !== null
				|| $recommendation['attribute_rating'] !== null;
			$attributeGap = (int) $row['w_staerke'] - ((int) $recommendation['suggested'] + 3);
			$attributeMinimumGap = max(5, (int) floor($minimumGap / 2));
			$isAttributeOutlier = $hasAttributeEvidence && $attributeGap >= $attributeMinimumGap;
			$fmRating = (int) ($recommendation['fm_rating'] ?? 0);
			$fmDifference = (int) $row['w_staerke'] - $fmRating;
			$isFmDifference = $fmRating > 0 && abs($fmDifference) >= $fmMinimumGap;
			if ($isExtremeLowValue90 || $isFmDifference || (!$recommendation['protected'] && ($gap >= $minimumGap || $isAttributeOutlier))) {
				$row['audit'] = $recommendation;
				$row['gap'] = $gap;
				$row['attribute_gap'] = $attributeGap;
				$row['attribute_outlier'] = $isAttributeOutlier;
				$row['fm_difference'] = $fmDifference;
				$row['fm_outlier'] = $isFmDifference;
				$row['extreme_strength_outlier'] = $isExtremeLowValue90;
				$row['reference_max'] = $referenceMax;
				$players[] = $row;
			}
		}
		$result->free();
		// youthplayer is a separate youth-squad table; it needs the academy curve.
		if (count($players) < $limit) {
			$remaining = $limit - count($players);
			$yWhere = "Y.strength > 0 AND (R.player_id IS NULL OR R.reviewed_strength <> Y.strength)";
			if (trim((string) $clubFilter) !== '') {
				$escapedClub = $db->connection->real_escape_string(trim((string) $clubFilter));
				$yWhere .= " AND V.name LIKE '%" . $escapedClub . "%'";
			}
			$yResult = $db->querySelect('Y.*,V.name AS club_name,V.team_type AS club_team_type', 'youthplayer AS Y LEFT JOIN verein AS V ON V.id = Y.team_id LEFT JOIN player_strength_audit_review AS R ON R.player_id = (2000000000 + Y.id)', $yWhere . ' ORDER BY Y.strength DESC, Y.age ASC, Y.id ASC', array(), $remaining);
			while ($row = $yResult->fetch_array()) {
				$row['audit_entity'] = 'youth'; $row['w_staerke'] = (int) $row['strength']; $row['club_team_type'] = 'u19';
				$recommendation = playerStrengthAuditRecommendation($row);
				$referenceMax = max((int) $recommendation['max'], (int) $recommendation['suggested'] + 3);
				$gap = (int) $row['w_staerke'] - $referenceMax;
				$isExtreme = (int) $row['w_staerke'] >= 80;
				if ($isExtreme || (!$recommendation['protected'] && $gap >= $minimumGap)) {
					$row['audit'] = $recommendation; $row['gap'] = $gap; $row['attribute_gap'] = $gap; $row['attribute_outlier'] = false; $row['fm_difference'] = 0; $row['fm_outlier'] = false; $row['extreme_strength_outlier'] = $isExtreme; $row['reference_max'] = $referenceMax; $players[] = $row;
				}
			}
			$yResult->free();
		}
		return $players;
	}
}

if (!function_exists('playerStrengthAuditFindOverpaidContracts')) {
	/**
	 * Finds contracts that still use the salary from a former, higher strength.
	 * This intentionally does not use the normal audit/review list: strengths may
	 * already have been imported through CSV and therefore no longer be an audit
	 * candidate.
	 */
	function playerStrengthAuditFindOverpaidContracts($db, $clubFilter = '', $limit = 5000) {
		$limit = max(1, min(5000, (int) $limit));
		$where = "P.status = '1' AND P.w_staerke BETWEEN 1 AND 99 AND P.marktwert BETWEEN 0 AND 10000000 AND P.vertrag_gehalt > 0";
		if (trim((string) $clubFilter) !== '') {
			$escapedClub = $db->connection->real_escape_string(trim((string) $clubFilter));
			$where .= " AND V.name LIKE '%" . $escapedClub . "%'";
		}

		$contracts = array();
		$result = $db->querySelect(
			'P.*,V.name AS club_name,V.team_type AS club_team_type',
			'spieler AS P LEFT JOIN verein AS V ON V.id = P.verein_id',
			$where . ' ORDER BY P.vertrag_gehalt DESC, P.id ASC',
			array(),
			$limit
		);
		while ($row = $result->fetch_array()) {
			// Well-known players keep their deliberately maintained contracts.
			if (playerStrengthAuditIsProtectedWorldPlayer($db, $row)) {
				continue;
			}
			$recommendedSalary = playerStrengthAuditSalaryForStrength($row, (int) $row['w_staerke']);
			$currentSalary = (int) $row['vertrag_gehalt'];
			// This maintenance run is deliberately one-way: it never raises a wage.
			if ($recommendedSalary < $currentSalary) {
				$row['recommended_salary'] = $recommendedSalary;
				$row['salary_reduction'] = $currentSalary - $recommendedSalary;
				$contracts[] = $row;
			}
		}
		$result->free();
		return $contracts;
	}
}

$mainTitle = getMessage('player-strength-audit_navlabel');
$flash = '';
$minimumGap = isset($_REQUEST['minimum_gap']) ? (int) $_REQUEST['minimum_gap'] : 10;
$minimumGap = max(5, min(50, $minimumGap));
$fmMinimumGap = isset($_REQUEST['fm_minimum_gap']) ? (int) $_REQUEST['fm_minimum_gap'] : 5;
$fmMinimumGap = max(1, min(50, $fmMinimumGap));
$clubFilter = isset($_REQUEST['club']) ? trim((string) $_REQUEST['club']) : '';
$auditScope = (string) ($_REQUEST['scope'] ?? 'youth');
if (!in_array($auditScope, array('youth', 'senior', 'all'), true)) $auditScope = 'youth';
playerStrengthAuditEnsureReviewTable($db);
playerStrengthAuditEnsureProtectionTable($db);

if (!empty($_POST['strength_audit_action'])) {
	if (!empty($admin['r_demo'])) {
		$flash = createErrorMessage(getMessage('alert_error_title'), getMessage('validationerror_no_changes_as_demo'), true);
	} else {
		$action = (string) $_POST['strength_audit_action'];
		if ($action === 'sync_overpaid_salaries') {
			$updated = 0;
			$totalReduction = 0;
			foreach (playerStrengthAuditFindOverpaidContracts($db, $clubFilter) as $contract) {
				$db->queryUpdate(array('vertrag_gehalt' => (string) $contract['recommended_salary']), 'spieler', 'id = %d', (int) $contract['id']);
				$updated++;
				$totalReduction += (int) $contract['salary_reduction'];
			}
			$flash = createSuccessMessage(
				getMessage('alert_save_success'),
				$updated . ' überhöhte Vertragsgehälter wurden an die bereits gespeicherte Stärke angepasst. Zusammen wurden ' . number_format($totalReduction, 0, ',', '.') . ' € Gehalt pro Saison gesenkt.',
				true
			);
		} else {
		$playerId = (int) ($_POST['player_id'] ?? 0);
		$entity = ((string) ($_POST['player_entity'] ?? 'senior')) === 'youth' ? 'youth' : 'senior';
		$player = playerStrengthAuditFindPlayer($db, $playerId, $entity);
		if ($action === 'apply_all' || $action === 'apply_selected' || $action === 'reject_selected') {
			$updated = 0;
			$salaryUpdated = 0;
			$selected = isset($_POST['selected']) && is_array($_POST['selected']) ? array_flip(array_map('strval', $_POST['selected'])) : array();
			foreach (playerStrengthAuditFindCandidates($db, $minimumGap, $fmMinimumGap, $clubFilter) as $candidate) {
				$candidateEntity = ($candidate['audit_entity'] ?? 'senior') === 'youth' ? 'youth' : 'senior';
				if ($auditScope !== 'all' && $candidateEntity !== $auditScope) continue;
				$candidateKey = $candidateEntity . ':' . (int) $candidate['id'];
				if (($action === 'apply_selected' || $action === 'reject_selected') && !isset($selected[$candidateKey])) continue;
				if ($action === 'reject_selected') { playerStrengthAuditMarkManualReview($db, playerStrengthAuditReviewKey($candidate), (int) $candidate['w_staerke']); $updated++; continue; }
				$suggested = (int) $candidate['audit']['suggested'];
				if ($suggested !== (int) $candidate['w_staerke']) {
					if (($candidate['audit_entity'] ?? 'senior') === 'youth') {
						$db->queryUpdate(array('strength' => (string) $suggested), 'youthplayer', 'id = %d', (int) $candidate['id']);
						$updated++;
					} else {
						$newSalary = playerStrengthAuditSalaryForStrength($candidate, $suggested);
						$db->queryUpdate(array('w_staerke' => (string) $suggested, 'vertrag_gehalt' => (string) $newSalary), 'spieler', 'id = %d', (int) $candidate['id']);
						$updated++;
						if ($newSalary !== (int) ($candidate['vertrag_gehalt'] ?? 0)) $salaryUpdated++;
					}
				}
			}
			$flash = createSuccessMessage(
				getMessage('alert_save_success'),
				($action === 'reject_selected' ? $updated . ' ausgewählte Vorschläge wurden abgelehnt und ausgeblendet.' : $updated . ' Vorschläge im gewählten Tab wurden übernommen; bei ' . $salaryUpdated . ' Profis wurde das Vertragsgehalt angepasst.'),
				true
			);
		} elseif (!$player) {
			$flash = createErrorMessage(getMessage('alert_error_title'), 'Der Spieler wurde nicht gefunden oder ist nicht mehr aktiv.', true);
		} elseif ($action === 'reject_suggestion') {
			playerStrengthAuditMarkManualReview($db, playerStrengthAuditReviewKey($player), (int) $player['w_staerke']);
			$flash = createSuccessMessage(
				getMessage('alert_save_success'),
				escapeOutput(playerStrengthAuditName($player)) . ': Vorschlag abgelehnt. Die aktuelle Stärke ' . (int) $player['w_staerke'] . ' bleibt erhalten und der Spieler wird ausgeblendet, bis sie sich wieder ändert.',
				true
			);
		} else {
			$recommendation = playerStrengthAuditRecommendation($player);
			if ($action === 'apply_suggestion') {
				$newStrength = (int) $recommendation['suggested'];
			} elseif ($action === 'save_manual') {
				$newStrength = max(1, min(99, (int) ($_POST['manual_strength'] ?? 0)));
			} else {
				$newStrength = 0;
			}

			if ($newStrength < 1) {
				$flash = createErrorMessage(getMessage('alert_error_title'), 'Bitte eine Stärke zwischen 1 und 99 angeben.', true);
			} elseif ($newStrength === (int) $player['w_staerke']) {
				if ($action === 'save_manual') {
					playerStrengthAuditMarkManualReview($db, playerStrengthAuditReviewKey($player), $newStrength);
					$flash = createSuccessMessage(getMessage('alert_save_success'), 'Manuelle Prüfung gespeichert. Der Spieler wird ausgeblendet, bis sich seine Stärke wieder ändert.', true);
				} else {
					$flash = createInfoMessage('Stärkenprüfung', 'Der Spieler hat bereits diesen Stärkewert.', true);
				}
			} else {
				$oldSalary = (int) ($player['vertrag_gehalt'] ?? 0);
				$newSalary = playerStrengthAuditSalaryForStrength($player, $newStrength);
				if ($entity === 'youth') {
					$db->queryUpdate(array('strength' => (string) $newStrength), 'youthplayer', 'id = %d', $playerId);
				} else {
					$db->queryUpdate(array('w_staerke' => (string) $newStrength, 'vertrag_gehalt' => (string) $newSalary), 'spieler', 'id = %d', $playerId);
				}
				if ($action === 'save_manual') {
					playerStrengthAuditMarkManualReview($db, playerStrengthAuditReviewKey($player), $newStrength);
				}
				$message = $entity === 'youth'
					? escapeOutput(playerStrengthAuditName($player)) . ': Jugendstärke von ' . (int) $player['w_staerke'] . ' auf ' . $newStrength . ' gesetzt. Jugendspieler haben kein Vertragsgehalt.'
					: escapeOutput(playerStrengthAuditName($player)) . ': Stärke von ' . (int) $player['w_staerke'] . ' auf ' . $newStrength . ' gesetzt; Gehalt von ' . number_format($oldSalary, 0, ',', '.') . ' € auf ' . number_format($newSalary, 0, ',', '.') . ' € pro Saison angepasst.';
				$flash = createSuccessMessage(getMessage('alert_save_success'), $message, true);
			}
		}
		}
	}
}

echo '<h1>' . escapeOutput($mainTitle) . '</h1>';
echo '<p class="text-muted">Profi- und Jugendkader werden getrennt geprüft. Der Jugendtab verwendet die Jugendentwicklungs-Logik; Potential bleibt dabei ausschließlich eine Obergrenze.</p>';
echo $flash;

echo '<form method="get" class="form-inline" style="margin:12px 0 14px;">';
echo '<input type="hidden" name="site" value="player-strength-audit" />';
echo '<input type="hidden" name="scope" value="' . escapeOutput($auditScope) . '" />';
echo '<label>Mindestens <input type="number" name="minimum_gap" min="5" max="50" value="' . $minimumGap . '" style="width:65px;" /></label> ';
echo '<label style="margin-left:12px;">FMInside-Differenz <input type="number" name="fm_minimum_gap" min="1" max="50" value="' . $fmMinimumGap . '" style="width:60px;" /></label> ';
echo '<label style="margin-left:12px;">Verein <input type="text" name="club" value="' . escapeOutput($clubFilter) . '" placeholder="optional suchen" style="width:190px;" /></label> ';
echo '<button class="btn btn-primary" type="submit">Prüfen</button></form>';

$allPlayers = playerStrengthAuditFindCandidates($db, $minimumGap, $fmMinimumGap, $clubFilter);
$players = array_values(array_filter($allPlayers, function ($player) use ($auditScope) {
	$entity = (($player['audit_entity'] ?? 'senior') === 'youth') ? 'youth' : 'senior';
	return $auditScope === 'all' || $entity === $auditScope;
}));
$youthCount = count(array_filter($allPlayers, function ($p) { return ($p['audit_entity'] ?? 'senior') === 'youth'; }));
$seniorCount = count($allPlayers) - $youthCount;

$tabBase = 'site=player-strength-audit&minimum_gap=' . $minimumGap . '&fm_minimum_gap=' . $fmMinimumGap . '&club=' . urlencode($clubFilter);
echo '<div class="btn-group" style="margin:4px 0 16px;">';
echo '<a class="btn ' . ($auditScope === 'youth' ? 'btn-primary' : 'btn-default') . '" href="index.php?' . $tabBase . '&scope=youth">Jugend <span class="badge">' . $youthCount . '</span></a>';
echo '<a class="btn ' . ($auditScope === 'senior' ? 'btn-primary' : 'btn-default') . '" href="index.php?' . $tabBase . '&scope=senior">Profis <span class="badge">' . $seniorCount . '</span></a>';
echo '<a class="btn ' . ($auditScope === 'all' ? 'btn-primary' : 'btn-default') . '" href="index.php?' . $tabBase . '&scope=all">Alle <span class="badge">' . count($allPlayers) . '</span></a></div>';

if ($auditScope === 'senior') {
	$overpaidContracts = playerStrengthAuditFindOverpaidContracts($db, $clubFilter);
	if (count($overpaidContracts)) echo '<div class="alert alert-warning"><strong>Gehaltsabgleich:</strong> ' . count($overpaidContracts) . ' Profi-Verträge haben noch ein zu hohes Altgehalt. <button class="btn btn-warning btn-sm" form="salary-sync" type="submit">Gehälter anpassen</button></div><form id="salary-sync" method="post"><input type="hidden" name="strength_audit_action" value="sync_overpaid_salaries"><input type="hidden" name="scope" value="senior"><input type="hidden" name="minimum_gap" value="' . $minimumGap . '"><input type="hidden" name="fm_minimum_gap" value="' . $fmMinimumGap . '"><input type="hidden" name="club" value="' . escapeOutput($clubFilter) . '"></form>';
}

echo '<p><strong>' . count($players) . '</strong> auffällige ' . ($auditScope === 'youth' ? 'Jugendspieler' : ($auditScope === 'senior' ? 'Profis' : 'Spieler')) . ' in diesem Tab.</p>';
echo '<form method="post" id="strength-audit-batch">';
echo '<input type="hidden" name="scope" value="' . escapeOutput($auditScope) . '"><input type="hidden" name="minimum_gap" value="' . $minimumGap . '"><input type="hidden" name="fm_minimum_gap" value="' . $fmMinimumGap . '"><input type="hidden" name="club" value="' . escapeOutput($clubFilter) . '">';
echo '<div style="margin:0 0 12px;display:flex;gap:8px;align-items:center;flex-wrap:wrap;">';
echo '<button type="submit" name="strength_audit_action" value="apply_all" class="btn btn-success" onclick="return confirm(\'Alle ' . count($players) . ' Vorschläge dieses Tabs übernehmen?\');">Alle im Tab übernehmen</button>';
echo '<button type="submit" name="strength_audit_action" value="apply_selected" class="btn btn-primary">Ausgewählte übernehmen</button>';
echo '<button type="submit" name="strength_audit_action" value="reject_selected" class="btn btn-warning" onclick="return confirm(\'Ausgewählte Vorschläge ablehnen und ausblenden?\');">Ausgewählte ablehnen</button>';
echo '<label style="margin:0 0 0 8px;"><input type="checkbox" id="audit-select-all"> alle auswählen</label></div>';
echo '<table class="table table-striped table-bordered" style="width:100%;table-layout:auto;">';
echo '<thead><tr><th style="width:36px;"></th><th>Spieler</th><th>Verein</th><th>Alter</th><th>Stärke</th><th>Korridor</th><th>Vorschlag</th><th>Hinweis</th></tr></thead><tbody>';
if (!count($players)) echo '<tr><td colspan="8" class="muted">Keine auffälligen Spieler für diesen Tab gefunden.</td></tr>';
foreach ($players as $player) {
	$a = $player['audit']; $current = (int) $player['w_staerke']; $suggested = (int) $a['suggested'];
	$entity = (($player['audit_entity'] ?? 'senior') === 'youth') ? 'youth' : 'senior';
	$hint = $entity === 'youth' ? 'Jugendentwicklung: Alter, Einsätze und Marktwert.' : (string) $a['source'];
	echo '<tr><td><input class="audit-select" type="checkbox" name="selected[]" value="' . $entity . ':' . (int) $player['id'] . '"></td>';
	echo '<td><strong>' . escapeOutput(playerStrengthAuditName($player)) . '</strong><br><small>#' . (int) $player['id'] . '</small></td>';
	echo '<td>' . escapeOutput((string) ($player['club_name'] ?: 'Vereinslos')) . '</td><td>' . (int) $player['age'] . '</td><td><strong>' . $current . '</strong></td><td>' . (int) $a['min'] . '–' . (int) $a['max'] . '</td><td><strong>' . $suggested . '</strong></td><td><small>' . escapeOutput($hint) . '</small></td></tr>';
}
echo '</tbody></table></form>';
echo '<script>(function(){var all=document.getElementById("audit-select-all");if(!all)return;all.addEventListener("change",function(){var boxes=document.querySelectorAll(".audit-select");for(var i=0;i<boxes.length;i++)boxes[i].checked=all.checked;});})();</script>';

