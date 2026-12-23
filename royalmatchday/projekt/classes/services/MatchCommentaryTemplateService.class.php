<?php

/**
 * Context-aware commentary layer for match reports.
 *
 * The match engine still emits action types. This service turns those action
 * types plus match context into readable, varied commentary blocks.
 */
class MatchCommentaryTemplateService {
	const TABLE = 'match_commentary_templates';

	private static $_schemaReady = false;
	private static $_seedReady = false;
	private static $_validPlaceholders = array(
		'sp1' => true, 'sp2' => true, 'sp3' => true, 'sp4' => true,
		'ma1' => true, 'ma2' => true,
		'minute' => true, 'score' => true, 'competition' => true,
		'stadium' => true, 'attendance' => true, 'weather' => true,
		'zone' => true, 'side' => true, 'playstyle' => true, 'position' => true,
		'home' => true, 'away' => true, 'leading_team' => true, 'trailing_team' => true
	);

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$_schemaReady) {
			return;
		}
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::TABLE . "` (
			`id` int(11) NOT NULL AUTO_INCREMENT,
			`action_type` varchar(120) NOT NULL,
			`text` text NOT NULL,
			`length_type` enum('short','medium','long','highlight') NOT NULL DEFAULT 'medium',
			`intensity` enum('calm','normal','danger','big_chance','dramatic') NOT NULL DEFAULT 'normal',
			`phase` enum('early','mid','late','stoppage','any') NOT NULL DEFAULT 'any',
			`zone` varchar(8) NOT NULL DEFAULT 'any',
			`weather` varchar(24) NOT NULL DEFAULT 'any',
			`playstyle` varchar(80) NOT NULL DEFAULT 'any',
			`tactic_tag` varchar(40) NOT NULL DEFAULT 'any',
			`result_type` varchar(24) NOT NULL DEFAULT 'neutral',
			`rarity` enum('common','uncommon','rare','epic') NOT NULL DEFAULT 'common',
			`min_importance` tinyint(3) unsigned NOT NULL DEFAULT 0,
			`cooldown_group` varchar(80) NOT NULL DEFAULT '',
			`sort_order` int(11) NOT NULL DEFAULT 0,
			`is_active` tinyint(1) NOT NULL DEFAULT 1,
			`created_at` int(11) NOT NULL DEFAULT 0,
			`updated_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `idx_action_active` (`action_type`, `is_active`),
			KEY `idx_context` (`phase`, `zone`, `weather`, `tactic_tag`, `result_type`),
			KEY `idx_cooldown` (`cooldown_group`)
		) DEFAULT CHARSET=utf8mb4");
		self::$_schemaReady = true;
	}

	public static function ensureAdminSchema(DbConnection $db) {
		self::ensureSchema($db);
		$columns = array(
			'module_type' => "`module_type` varchar(50) NOT NULL DEFAULT 'action'",
			'side' => "`side` varchar(20) NOT NULL DEFAULT 'any'",
			'attribute_tag' => "`attribute_tag` varchar(80) NOT NULL DEFAULT 'any'",
			'match_context' => "`match_context` varchar(80) NOT NULL DEFAULT 'any'",
			'min_danger_score' => "`min_danger_score` int(11) NOT NULL DEFAULT 0",
			'min_importance_score' => "`min_importance_score` int(11) NOT NULL DEFAULT 0",
			'weight' => "`weight` int(11) NOT NULL DEFAULT 100",
			'cooldown_matches' => "`cooldown_matches` int(11) NOT NULL DEFAULT 0"
		);
		foreach ($columns as $columnName => $definition) {
			if (self::_columnExists($db, self::TABLE, $columnName)) {
				continue;
			}
			$result = @$db->connection->query("ALTER TABLE `" . self::TABLE . "` ADD COLUMN " . $definition);
			if (!$result && isset($db->connection) && stripos((string) $db->connection->error, 'Duplicate column') === false) {
				throw new Exception($db->connection->error);
			}
		}
	}

	private static function _columnExists(DbConnection $db, $table, $column) {
		if (!$db || !isset($db->connection)) {
			return false;
		}
		$table = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $table);
		$column = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $column);
		if ($table === '' || $column === '') {
			return false;
		}
		$res = @$db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $db->connection->real_escape_string($column) . "'");
		if (!$res) {
			return false;
		}
		$exists = (bool) $res->fetch_array();
		$res->free();
		return $exists;
	}

	public static function seedDefaults(DbConnection $db) {
		self::ensureSchema($db);
		if (self::$_seedReady) {
			return;
		}
		$now = function_exists('getNowAsTimestamp') ? getNowAsTimestamp() : time();
		self::_upgradeBundledTexts($db);
		foreach (self::_defaultTemplates() as $tpl) {
			$exists = false;
			$res = $db->querySelect('id', self::TABLE, "action_type = '%s' AND text = '%s'", array($tpl['action_type'], $tpl['text']), 1);
			$row = $res->fetch_array();
			$res->free();
			if (!empty($row['id'])) {
				$exists = true;
			}
			if ($exists) {
				continue;
			}
			$tpl['created_at'] = $now;
			$tpl['updated_at'] = $now;
			$db->queryInsert($tpl, self::TABLE);
		}
		self::$_seedReady = true;
	}

	private static function _upgradeBundledTexts(DbConnection $db) {
		foreach (self::_legacyTextReplacements() as $old => $new) {
			$db->queryUpdate(
				array('text' => $new, 'updated_at' => function_exists('getNowAsTimestamp') ? getNowAsTimestamp() : time()),
				self::TABLE,
				"text = '%s'",
				array($old)
			);
		}
	}

	private static function _legacyTextReplacements() {
		return array(
			'BALLJAEGER {sp1}! {sp1} geht sofort dazwischen und erobert den zweiten Ball. {ma1} bleibt am Druecker.' =>
				'BALLJÄGER {sp1}! {sp1} geht sofort dazwischen und erobert den zweiten Ball. {ma1} bleibt am Drücker.',
			'{ma1} versucht jetzt frueher zu stoeren. {sp1} attackiert den Ballfuehrenden sofort und zwingt {ma2} zum hektischen Aufbau.' =>
				'{ma1} versucht jetzt früher zu stören. {sp1} attackiert den Ballführenden sofort und zwingt {ma2} zum hektischen Aufbau.',
			'UEBERSICHT VON {sp1}! {sp1} hebt den Kopf und findet {sp2} im freien Raum. {ma1} bleibt sauber im Aufbau.' =>
				'ÜBERSICHT VON {sp1}! {sp1} hebt den Kopf und findet {sp2} im freien Raum. {ma1} bleibt sauber im Aufbau.',
			'{ma1} laesst den Ball geduldig laufen. {sp1} spielt den naechsten Pass in den Fuss von {sp2}, ohne das Tempo zu verlieren.' =>
				'{ma1} lässt den Ball geduldig laufen. {sp1} spielt den nächsten Pass in den Fuß von {sp2}, ohne das Tempo zu verlieren.',
			'{sp1} will das Spiel hinten heraus loesen, aber der erste Kontakt ist unsauber. {ma2} riecht die Chance.' =>
				'{sp1} will das Spiel hinten heraus lösen, aber der erste Kontakt ist unsauber. {sp2} ist dazwischen, {ma2} riecht die Chance.',
			'{sp1} setzt den Koerper clever ein und gewinnt das kleine Duell gegen {sp2}. Genau solche Szenen verschieben das Momentum.' =>
				'{sp1} setzt den Körper clever ein und gewinnt das kleine Duell gegen {sp2}. Genau solche Szenen verschieben das Momentum.',
			'{sp1} geht in den Zweikampf gegen {sp2}, kommt aber einen Schritt zu spaet. Der Ball ist weg.' =>
				'{sp1} geht in den Zweikampf gegen {sp2}, kommt aber einen Schritt zu spät. Der Ball ist weg.',
			'{sp1} verliert den Zweikampf in einer heiklen Zone. {ma2} hat ploetzlich Platz vor dem Strafraum.' =>
				'{sp1} verliert den Zweikampf in einer heiklen Zone. {ma2} hat plötzlich Platz vor dem Strafraum.',
			'{sp1} sieht die Option zu spaet. Der Pass kommt ungenau und wird abgefangen.' =>
				'{sp1} sieht die Option zu spät. Der Pass kommt ungenau, {sp2} fängt den Ball ab.',
			'{ma1} will sich mit kurzen Paessen durch das Zentrum kombinieren. {sp1} spielt den Ball aber zu ungenau, {ma2} schnappt zu.' =>
				'{ma1} will sich mit kurzen Pässen durch das Zentrum kombinieren. {sp1} spielt den Ball aber zu ungenau, {sp2} schnappt zu.',
			'{ma1} sucht frueh den langen Ball hinter die letzte Linie. Der Versuch von {sp1} ist zu steil und landet beim Gegner.' =>
				'{ma1} sucht früh den langen Ball hinter die letzte Linie. Der Versuch von {sp1} ist zu steil, {sp2} nimmt ihn auf.',
			'ABRAEUMER {sp1}! {sp1} liest die Situation frueh und trennt {sp2} sauber vom Ball.' =>
				'ABRÄUMER {sp1}! {sp1} liest die Situation früh und trennt {sp2} sauber vom Ball.',
			'{sp1} setzt sich direkt vor dem Abschluss gegen {sp2} durch. Jetzt wird es richtig gefaehrlich.' =>
				'{sp1} setzt sich direkt vor dem Abschluss gegen {sp2} durch. Jetzt wird es richtig gefährlich.',
			'SEITENWECHSEL! {sp1} verlagert den Ball auf die {side} Seite. Dort oeffnet sich fuer {ma1} neuer Raum.' =>
				'SEITENWECHSEL! {sp1} verlagert den Ball auf die {side} Seite. Dort öffnet sich für {ma1} neuer Raum.',
			'TOR! {score} {ma1}! {sp1} bleibt vor dem Tor eiskalt und schiebt ueberlegt ein.' =>
				'TOR! {score} {ma1}! {sp1} bleibt vor dem Tor eiskalt und schiebt überlegt ein.',
			'TOR! {sp2} erkennt die Luecke frueh und spielt den Ball praezise in den Lauf von {sp1}. Der Abschluss sitzt.' =>
				'TOR! {sp2} erkennt die Lücke früh und spielt den Ball präzise in den Lauf von {sp1}. Der Abschluss sitzt.',
			'SCHARFE FLANKE! {sp2} bringt den Ball von aussen in den Strafraum. {sp1} steigt hoch und drueckt den Kopfball ins Tor.' =>
				'SCHARFE FLANKE! {sp2} bringt den Ball von außen in den Strafraum. {sp1} steigt hoch und drückt den Kopfball ins Tor.',
			'Die Ecke kommt hoch in den Strafraum. {sp1} steigt zwar hoch, kann den Ball aber nicht richtig druecken.' =>
				'Die Ecke kommt hoch in den Strafraum. {sp1} steigt zwar hoch, kann den Ball aber nicht richtig drücken.',
			'Der Wind drueckt den Ball leicht ab und macht die Ecke schwer berechenbar. {ma2} bekommt die Szene gerade noch geklaert.' =>
				'Der Wind drückt den Ball leicht ab und macht die Ecke schwer berechenbar. {ma2} bekommt die Szene gerade noch geklärt.',
			'STANDARD-SPEZIALIST {sp1}! Der Freistoss ist scharf getreten und schlaegt unhaltbar ein.' =>
				'STANDARD-SPEZIALIST {sp1}! Der Freistoß ist scharf getreten und schlägt unhaltbar ein.',
			'{ma1} bekommt einen Freistoss in aussichtsreicher Position. Die Hereingabe findet aber keinen Abnehmer, {ma2} kann klaeren.' =>
				'{ma1} bekommt einen Freistoß in aussichtsreicher Position. Die Hereingabe findet aber keinen Abnehmer, {ma2} kann klären.',
			'{sp1} kommt zu spaet und sieht Gelb. In dieser Intensitaet kann jeder Zweikampf Folgen haben.' =>
				'{sp1} kommt zu spät und sieht Gelb. In dieser Intensität kann jeder Zweikampf Folgen haben.',
			'{sp1} bleibt nach der Szene liegen. Die Betreuer muessen raus, das sieht nicht gut aus.' =>
				'{sp1} bleibt nach der Szene liegen. Die Betreuer müssen raus, das sieht nicht gut aus.',
			'DER REGEN WIRD STAERKER. Der Ball wird schneller, die Paesse ungenauer. Fehler haeufen sich auf beiden Seiten.' =>
				'DER REGEN WIRD STÄRKER. Der Ball wird schneller, die Pässe ungenauer. Fehler häufen sich auf beiden Seiten.'
		);
	}

	public static function selectText(DbConnection $db, SimulationMatch $match, $actionType, $playerNames = null, $isHomeActive = true, $focusPlayer = null) {
		self::ensureSchema($db);
		$ctx = self::buildContext($match, $actionType, $isHomeActive, $focusPlayer);
		$rows = self::_fetchCandidates($db, $actionType, $ctx);
		if (!count($rows)) {
			return '';
		}

		$weighted = array();
		$byKey = array();
		foreach ($rows as $idx => $row) {
			$score = self::_scoreCandidate($row, $ctx, $match);
			if ($score < 1) {
				continue;
			}
			$key = (string) $idx;
			$weighted[$key] = $score;
			$byKey[$key] = $row;
		}
		if (!count($weighted)) {
			return '';
		}

		$pickedKey = SimulationHelper::selectItemFromProbabilities($weighted);
		$row = isset($byKey[$pickedKey]) ? $byKey[$pickedKey] : reset($byKey);
		self::_rememberTemplate($match, $row);
		$text = (string) ($row['text'] ?? '');
		$slots = array('action' => $text);
		if (class_exists('MatchTacticCommentaryService')) {
			$activeTeam = $isHomeActive ? $match->homeTeam : $match->guestTeam;
			$opponentTeam = $isHomeActive ? $match->guestTeam : $match->homeTeam;
			$tacticText = MatchTacticCommentaryService::buildTacticText($match, $actionType, $activeTeam, $opponentTeam, $focusPlayer);
			if (is_string($tacticText) && trim($tacticText) !== '') {
				$slots['tactic'] = trim($tacticText);
			}
		}
		if (class_exists('MatchWeatherCommentaryService')) {
			$weatherText = MatchWeatherCommentaryService::buildWeatherText($match, $actionType, $focusPlayer);
			if (is_string($weatherText) && trim($weatherText) !== '') {
				$slots['weather'] = trim($weatherText);
			}
		}
		if (class_exists('MatchContextCommentaryService')) {
			$activeTeam = $isHomeActive ? $match->homeTeam : $match->guestTeam;
			$opponentTeam = $isHomeActive ? $match->guestTeam : $match->homeTeam;
			$contextText = MatchContextCommentaryService::buildActionText($match, $actionType, $activeTeam, $opponentTeam, $focusPlayer);
			if (is_string($contextText) && trim($contextText) !== '') {
				$slots['context'] = trim($contextText);
			}
		}
		if (class_exists('MatchNarrativeCommentaryService')) {
			$activeTeam = $isHomeActive ? $match->homeTeam : $match->guestTeam;
			$opponentTeam = $isHomeActive ? $match->guestTeam : $match->homeTeam;
			$narrativeText = MatchNarrativeCommentaryService::buildActionText($match, $actionType, $activeTeam, $opponentTeam, $focusPlayer);
			if (is_string($narrativeText) && trim($narrativeText) !== '') {
				$slots['narrative'] = trim($narrativeText);
			}
		}
		if (class_exists('MatchLongTermNarrativeCommentaryService')) {
			$activeTeam = $isHomeActive ? $match->homeTeam : $match->guestTeam;
			$opponentTeam = $isHomeActive ? $match->guestTeam : $match->homeTeam;
			$longTermText = MatchLongTermNarrativeCommentaryService::buildActionText($match, $actionType, $activeTeam, $opponentTeam, $focusPlayer);
			if (is_string($longTermText) && trim($longTermText) !== '') {
				$slots['longterm'] = trim($longTermText);
			}
		}
		if (class_exists('MatchIdentityEngineService')) {
			$activeTeam = $isHomeActive ? $match->homeTeam : $match->guestTeam;
			$opponentTeam = $isHomeActive ? $match->guestTeam : $match->homeTeam;
			$identityText = MatchIdentityEngineService::buildActionText($match, $actionType, $activeTeam, $opponentTeam, $focusPlayer);
			if (is_string($identityText) && trim($identityText) !== '') {
				$slots['identity'] = trim($identityText);
			}
		}
		if (class_exists('MatchSceneCommentaryService')) {
			$activeTeam = $isHomeActive ? $match->homeTeam : $match->guestTeam;
			$opponentTeam = $isHomeActive ? $match->guestTeam : $match->homeTeam;
			$sceneText = MatchSceneCommentaryService::buildActionText($match, $actionType, $activeTeam, $opponentTeam, $focusPlayer);
			if (is_string($sceneText) && trim($sceneText) !== '') {
				$slots['scene'] = trim($sceneText);
			}
		}
		if (class_exists('MatchMentalityCommentaryService')) {
			$activeTeam = $isHomeActive ? $match->homeTeam : $match->guestTeam;
			$opponentTeam = $isHomeActive ? $match->guestTeam : $match->homeTeam;
			$emotionText = MatchMentalityCommentaryService::buildActionText($match, $actionType, $activeTeam, $opponentTeam, $focusPlayer);
			if (is_string($emotionText) && trim($emotionText) !== '') {
				$slots['emotion'] = trim($emotionText);
			}
		}
		if (class_exists('MatchPlaystyleCommentaryService')) {
			$secondaryPlayer = null;
			if (method_exists($match, 'getPreviousPlayerWithBall')) {
				$secondaryPlayer = $match->getPreviousPlayerWithBall();
			}
			$pairingText = MatchPlaystyleCommentaryService::buildPairingText($match, $actionType, $focusPlayer, $secondaryPlayer);
			if (!self::_isGoalAction($actionType) && is_string($pairingText) && trim($pairingText) !== '') {
				$slots['story'] = trim($pairingText);
			}
			$playstyleText = MatchPlaystyleCommentaryService::buildPlaystyleText($match, $actionType, $focusPlayer, $secondaryPlayer);
			if (is_string($playstyleText) && trim($playstyleText) !== '') {
				$slots['playstyle'] = trim($playstyleText);
			}
		}
		if (class_exists('MatchAttributeCommentaryService')) {
			$attributeText = MatchAttributeCommentaryService::buildAttributeText($match, $actionType, $focusPlayer);
			if (is_string($attributeText) && trim($attributeText) !== '') {
				$slots['attribute'] = trim($attributeText);
			}
		}
		if (class_exists('MatchEventPipelineService')) {
			return MatchEventPipelineService::composeActionComment($match, $actionType, $slots);
		}
		return trim(implode(' ', $slots));
	}

	public static function hasTemplateForAction(DbConnection $db, $actionType) {
		self::ensureSchema($db);
		$actionType = trim((string) $actionType);
		if ($actionType === '') {
			return false;
		}
		$res = $db->querySelect('id', self::TABLE, "is_active = 1 AND action_type = '%s'", array($actionType), 1);
		$row = $res->fetch_array();
		$res->free();
		return !empty($row['id']);
	}

	public static function hasAnyActiveTemplates(DbConnection $db) {
		self::ensureSchema($db);
		$res = $db->querySelect('COUNT(*) AS c', self::TABLE, 'is_active = 1', array(), 1);
		$row = $res->fetch_array();
		$res->free();
		return !empty($row['c']);
	}

	public static function ensureLegacyCarrierSpielText(DbConnection $db, $actionType) {
		$actionType = substr(trim((string) $actionType), 0, 191);
		if ($actionType === '') {
			return null;
		}
		$res = $db->querySelect('id, aktion AS actiontype, competition_type, competition_phase', 'spiel_text', "aktion = '%s'", array($actionType), 1);
		$row = $res->fetch_array();
		$res->free();
		if (!empty($row['id'])) {
			return $row;
		}
		$db->queryInsert(array(
			'aktion' => $actionType,
			'nachricht' => '{ma1} bleibt am Ball.',
			'competition_type' => 'all',
			'competition_phase' => 'all'
		), 'spiel_text');
		$id = $db->getLastInsertedId();
		return array(
			'id' => (int) $id,
			'actiontype' => $actionType,
			'competition_type' => 'all',
			'competition_phase' => 'all'
		);
	}

	public static function buildContext(SimulationMatch $match, $actionType, $isHomeActive = true, $focusPlayer = null) {
		$minute = (int) $match->minute;
		$phase = 'mid';
		if ($minute <= 20) {
			$phase = 'early';
		} elseif ($minute >= 86) {
			$phase = 'stoppage';
		} elseif ($minute >= 71) {
			$phase = 'late';
		}

		$type = (string) $actionType;
		$importance = self::_importanceForAction($match, $type);
		$intensity = 'normal';
		if ($importance >= 85) {
			$intensity = 'dramatic';
		} elseif ($importance >= 65) {
			$intensity = 'big_chance';
		} elseif ($importance >= 45) {
			$intensity = 'danger';
		} elseif ($importance < 15) {
			$intensity = 'calm';
		}

		$zone = self::_normalizeZone(isset($match->zone) ? (string) $match->zone : 'MM');
		if ($zone === 'any') {
			$zone = self::_inferZone($type);
		}

		$activeTeam = $isHomeActive ? $match->homeTeam : $match->guestTeam;
		$weather = self::_weatherToken(isset($match->weatherType) ? (string) $match->weatherType : 'sunny', isset($match->weatherWindKmh) ? (int) $match->weatherWindKmh : 0);
		$tactic = self::_tacticTag($activeTeam);
		$result = self::_resultType($type);
		$playstyle = self::_focusPlaystyle($focusPlayer);
		$position = self::_focusPosition($focusPlayer);

		return array(
			'action_type' => $type,
			'length_type' => self::_lengthType($importance),
			'intensity' => $intensity,
			'phase' => $phase,
			'zone' => $zone,
			'weather' => $weather,
			'playstyle' => $playstyle,
			'tactic_tag' => $tactic,
			'result_type' => $result,
			'importance' => $importance,
			'side' => self::_sideFromZone($zone),
			'position' => $position
		);
	}

	public static function hasExtendedPlaceholders($message) {
		return (bool) preg_match('/\{(minute|score|competition|stadium|attendance|weather|zone|side|playstyle|position|home|away|leading_team|trailing_team)\}/', (string) $message);
	}

	public static function replaceDisplayPlaceholders($message, array $match, array $reportmessage) {
		$text = (string) $message;
		if ($text === '') {
			return $text;
		}
		$home = (string) ($match['match_home_name'] ?? '');
		$away = (string) ($match['match_guest_name'] ?? '');
		$score = (string) ($reportmessage['goals'] ?? ($match['match_goals_home'] ?? '0') . ':' . ($match['match_goals_guest'] ?? '0'));
		$parts = explode(':', $score);
		$hg = isset($parts[0]) ? (int) $parts[0] : 0;
		$ag = isset($parts[1]) ? (int) $parts[1] : 0;
		$leading = ($hg > $ag) ? $home : (($ag > $hg) ? $away : '');
		$trailing = ($hg > $ag) ? $away : (($ag > $hg) ? $home : '');
		$competition = trim((string) ($match['match_cup_name'] ?? ''));
		if ($competition === '') {
			$competition = trim((string) ($match['match_type'] ?? ''));
		}
		$map = array(
			'{minute}' => (string) ($reportmessage['minute'] ?? ''),
			'{score}' => $score,
			'{competition}' => $competition,
			'{stadium}' => (string) ($match['match_stadium_name'] ?? ''),
			'{attendance}' => isset($match['match_audience']) ? number_format((int) $match['match_audience'], 0, ',', '.') : '',
			'{weather}' => (string) ($match['match_weather_type'] ?? ''),
			'{zone}' => '',
			'{side}' => '',
			'{playstyle}' => '',
			'{position}' => '',
			'{home}' => $home,
			'{away}' => $away,
			'{leading_team}' => $leading,
			'{trailing_team}' => $trailing,
		);
		return strtr($text, $map);
	}

	public static function diagnostics(DbConnection $db) {
		self::ensureSchema($db);
		$stats = array(
			'total' => 0,
			'active' => 0,
			'duplicates' => 0,
			'invalid_placeholders' => array(),
			'action_counts' => array()
		);
		$res = @$db->connection->query("SELECT * FROM `" . self::TABLE . "` ORDER BY action_type ASC, id ASC");
		$seen = array();
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$stats['total']++;
				if (!empty($row['is_active'])) {
					$stats['active']++;
				}
				$action = (string) $row['action_type'];
				if (!isset($stats['action_counts'][$action])) {
					$stats['action_counts'][$action] = 0;
				}
				$stats['action_counts'][$action]++;
				$txtKey = md5(trim((string) $row['text']));
				if (isset($seen[$txtKey])) {
					$stats['duplicates']++;
				}
				$seen[$txtKey] = true;
				if (preg_match_all('/\{([a-zA-Z0-9_]+)\}/', (string) $row['text'], $m)) {
					foreach ($m[1] as $ph) {
						if (!isset(self::$_validPlaceholders[$ph])) {
							$stats['invalid_placeholders'][] = array('id' => (int) $row['id'], 'placeholder' => $ph);
						}
					}
				}
			}
			$res->free();
		}
		return $stats;
	}

	private static function _fetchCandidates(DbConnection $db, $actionType, array $ctx) {
		$escAction = $db->connection->real_escape_string((string) $actionType);
		$phase = $db->connection->real_escape_string((string) $ctx['phase']);
		$weather = $db->connection->real_escape_string((string) $ctx['weather']);
		$result = $db->connection->real_escape_string((string) $ctx['result_type']);
		$where = "is_active = 1"
			. " AND (action_type = '" . $escAction . "' OR action_type = '*' OR action_type = 'generic')"
			. " AND min_importance <= " . (int) $ctx['importance']
			. " AND (phase = 'any' OR phase = '" . $phase . "')"
			. " AND (weather = 'any' OR weather = '" . $weather . "')"
			. " AND (result_type = 'any' OR result_type = 'neutral' OR result_type = '" . $result . "')";
		$res = $db->querySelect('*', self::TABLE, $where . ' ORDER BY sort_order ASC, id ASC', array(), 220);
		$rows = array();
		while ($row = $res->fetch_array()) {
			$rows[] = $row;
		}
		$res->free();
		return $rows;
	}

	private static function _scoreCandidate(array $row, array $ctx, SimulationMatch $match) {
		$score = 10;
		if ((string) $row['action_type'] === (string) $ctx['action_type']) $score += 70;
		if ((string) $row['length_type'] === (string) $ctx['length_type']) $score += 9;
		if ((string) $row['intensity'] === (string) $ctx['intensity']) $score += 13;
		if ((string) $row['phase'] === (string) $ctx['phase']) $score += 10;
		if ((string) $row['zone'] === (string) $ctx['zone']) $score += 11;
		if ((string) $row['weather'] === (string) $ctx['weather']) $score += 10;
		if ((string) $row['tactic_tag'] === (string) $ctx['tactic_tag']) $score += 12;
		if ((string) $row['playstyle'] !== 'any' && (string) $row['playstyle'] === (string) $ctx['playstyle']) $score += 14;
		if ((string) $row['cooldown_group'] !== '' && self::_isCoolingDown($match, (string) $row['cooldown_group'])) {
			$score = (int) floor($score * 0.25);
		}
		switch ((string) $row['rarity']) {
			case 'epic': $score = (int) floor($score * 0.35); break;
			case 'rare': $score = (int) floor($score * 0.55); break;
			case 'uncommon': $score = (int) floor($score * 0.80); break;
		}
		return max(1, $score);
	}

	private static function _rememberTemplate(SimulationMatch $match, array $row) {
		if (!isset($match->commentaryCooldownGroups) || !is_array($match->commentaryCooldownGroups)) {
			$match->commentaryCooldownGroups = array();
		}
		if (!isset($match->commentaryRecentTemplateIds) || !is_array($match->commentaryRecentTemplateIds)) {
			$match->commentaryRecentTemplateIds = array();
		}
		$group = trim((string) ($row['cooldown_group'] ?? ''));
		if ($group !== '') {
			$match->commentaryCooldownGroups[] = $group;
			if (count($match->commentaryCooldownGroups) > 8) {
				$match->commentaryCooldownGroups = array_slice($match->commentaryCooldownGroups, -8);
			}
		}
		$match->commentaryRecentTemplateIds[] = (int) ($row['id'] ?? 0);
		if (count($match->commentaryRecentTemplateIds) > 12) {
			$match->commentaryRecentTemplateIds = array_slice($match->commentaryRecentTemplateIds, -12);
		}
	}

	private static function _isCoolingDown(SimulationMatch $match, $group) {
		return isset($match->commentaryCooldownGroups) && is_array($match->commentaryCooldownGroups)
			&& in_array($group, $match->commentaryCooldownGroups, true);
	}

	private static function _importanceForAction(SimulationMatch $match, $type) {
		$importance = 18;
		if (self::_isGoalAction($type)) $importance = 92;
		elseif (!empty($match->tickerBigChance) || strpos($type, 'Duell_vor_Abschluss') !== false) $importance = 68;
		elseif (strpos($type, 'Torschuss') !== false || strpos($type, 'Ecke') !== false || strpos($type, 'Freistoss') !== false) $importance = 52;
		elseif (strpos($type, 'Karte') !== false || strpos($type, 'Verletzung') !== false) $importance = 56;
		elseif (strpos($type, 'Pass_daneben') !== false || strpos($type, 'Zweikampf') !== false || $type === 'pressing_interception') $importance = 32;
		if ((int) $match->minute >= 80) $importance += 10;
		if (!empty($match->stakesTitleRace) || !empty($match->stakesPromotionRace) || !empty($match->stakesRelegationRace)) $importance += 6;
		return max(0, min(100, $importance));
	}

	private static function _lengthType($importance) {
		if ($importance >= 82) return 'highlight';
		if ($importance >= 58) return 'long';
		if ($importance >= 25) return 'medium';
		return 'short';
	}

	private static function _normalizeZone($zone) {
		$z = strtoupper(str_replace('-', '', trim((string) $zone)));
		$map = array('AL' => 'A-L', 'AM' => 'A-M', 'AR' => 'A-R', 'ML' => 'M-L', 'MM' => 'M-M', 'MR' => 'M-R', 'DL' => 'D-L', 'DM' => 'D-M', 'DR' => 'D-R');
		return isset($map[$z]) ? $map[$z] : 'any';
	}

	private static function _inferZone($type) {
		if (self::_isGoalAction($type) || strpos($type, 'Torschuss') !== false || strpos($type, 'Ecke') !== false) return 'A-M';
		if (strpos($type, 'Zweikampf') !== false || strpos($type, 'Pass') !== false) return 'M-M';
		return 'any';
	}

	private static function _sideFromZone($zone) {
		if (strpos($zone, '-L') !== false) return 'linke';
		if (strpos($zone, '-R') !== false) return 'rechte';
		if (strpos($zone, '-M') !== false) return 'zentrale';
		return '';
	}

	private static function _weatherToken($weather, $windKmh) {
		$w = strtolower(trim((string) $weather));
		if ($w === 'rain') return 'rain';
		if ($w === 'snow') return 'heavy_rain';
		if ($windKmh >= 35) return 'wind';
		if ($w === 'cloudy') return 'cloudy';
		return 'clear';
	}

	private static function _tacticTag($team) {
		if (!$team) return 'any';
		if (class_exists('MatchTacticCommentaryService') && $team instanceof SimulationTeam) {
			$tag = MatchTacticCommentaryService::primaryTag($team);
			if (is_string($tag) && trim($tag) !== '') {
				return trim($tag);
			}
		}
		$def = isset($team->tacticDef) ? (string) $team->tacticDef : '';
		$mid = isset($team->tacticMid) ? (string) $team->tacticMid : '';
		$att = isset($team->tacticAtt) ? (string) $team->tacticAtt : '';
		$press = 0;
		if (isset($team->pressingAttack)) $press += (int) $team->pressingAttack;
		if (isset($team->pressingMidfield)) $press += (int) $team->pressingMidfield;
		if (isset($team->pressingDefense)) $press += (int) $team->pressingDefense;
		if (isset($team->pressAtt)) $press += (int) $team->pressAtt;
		if (isset($team->pressMid)) $press += (int) $team->pressMid;
		if (isset($team->pressDef)) $press += (int) $team->pressDef;
		if ($press >= 5) return 'pressing_high';
		if ($def === 'high_line') return 'high_line';
		if ($def === 'deep_line') return 'deep_block';
		if ($att === 'counter') return 'counter';
		if ($mid === 'long_balls') return 'long_balls';
		if ($mid === 'wing_play' || $mid === 'wide_play' || $att === 'wings') return 'wing_play';
		if ($mid === 'center_play' || $att === 'center_play' || $att === 'center') return 'through_middle';
		if ($mid === 'short_passing') return 'short_passing';
		if ($att === 'long_shots') return 'distance_shots';
		return 'any';
	}

	private static function _resultType($type) {
		if (strpos($type, 'daneben') !== false || strpos($type, 'verloren') !== false || strpos($type, 'kein_Tor') !== false) return 'fail';
		if (self::_isGoalAction($type)) return 'goal';
		if (strpos($type, 'TW_haelt') !== false || strpos($type, 'gehalten') !== false) return 'save';
		if (strpos($type, 'Karte') !== false) return 'card';
		if (strpos($type, 'Verletzung') !== false) return 'injury';
		if (strpos($type, 'gewonnen') !== false || $type === 'pressing_interception') return 'success';
		return 'neutral';
	}

	private static function _focusPosition($focusPlayer) {
		if (!$focusPlayer) return '';
		if (isset($focusPlayer->mainPosition) && (string) $focusPlayer->mainPosition !== '') return (string) $focusPlayer->mainPosition;
		if (isset($focusPlayer->position) && (string) $focusPlayer->position !== '') return (string) $focusPlayer->position;
		return '';
	}

	private static function _focusPlaystyle($focusPlayer) {
		if (!$focusPlayer) return 'any';
		foreach (array('playstyle', 'playStyle', 'primaryPlaystyle', 'primary_playstyle', 'style_id') as $prop) {
			if (isset($focusPlayer->$prop) && trim((string) $focusPlayer->$prop) !== '') {
				return (string) $focusPlayer->$prop;
			}
		}
		return 'any';
	}

	private static function _isGoalAction($actionType) {
		$type = (string) $actionType;
		return $type === 'Tor'
			|| strpos($type, 'Tor_') === 0
			|| preg_match('/^Tor(?:\s|$)/u', $type)
			|| preg_match('/^Torwarttor\b/u', $type)
			|| strpos($type, 'Eigentor') !== false
			|| $type === 'Elfmeter_erfolg'
			|| $type === 'Elfmeter_getroffen'
			|| strpos($type, 'Elfmeter_erfolg_') === 0
			|| $type === 'Freistoss_treffer';
	}

	private static function _tpl($action, $text, $length = 'medium', $intensity = 'normal', $phase = 'any', $zone = 'any', $weather = 'any', $playstyle = 'any', $tactic = 'any', $result = 'neutral', $rarity = 'common', $importance = 0, $cooldown = '', $sort = 0) {
		return array(
			'action_type' => $action,
			'text' => $text,
			'length_type' => $length,
			'intensity' => $intensity,
			'phase' => $phase,
			'zone' => $zone,
			'weather' => $weather,
			'playstyle' => $playstyle,
			'tactic_tag' => $tactic,
			'result_type' => $result,
			'rarity' => $rarity,
			'min_importance' => $importance,
			'cooldown_group' => $cooldown,
			'sort_order' => $sort,
			'is_active' => 1
		);
	}

	private static function _defaultTemplates() {
		$t = array();
		$t[] = self::_tpl('pressing_interception', 'BALLJÄGER {sp1}! {sp1} geht sofort dazwischen und erobert den zweiten Ball. {ma1} bleibt am Drücker.', 'medium', 'normal', 'any', 'M-M', 'any', 'any', 'pressing_high', 'success', 'common', 15, 'pressing_gain');
		$t[] = self::_tpl('pressing_interception', '{ma1} versucht jetzt früher zu stören. {sp1} attackiert den Ballführenden sofort und zwingt {ma2} zum hektischen Aufbau.', 'medium', 'danger', 'any', 'M-M', 'any', 'any', 'pressing_high', 'success', 'common', 20, 'pressing_gain');
		$t[] = self::_tpl('implied_pass', 'ÜBERSICHT VON {sp1}! {sp1} hebt den Kopf und findet {sp2} im freien Raum. {ma1} bleibt sauber im Aufbau.', 'medium', 'normal', 'any', 'M-M', 'any', 'any', 'short_passing', 'success', 'common', 10, 'pass_success');
		$t[] = self::_tpl('implied_pass', '{ma1} lässt den Ball geduldig laufen. {sp1} spielt den nächsten Pass in den Fuß von {sp2}, ohne das Tempo zu verlieren.', 'medium', 'calm', 'any', 'M-M', 'any', 'any', 'short_passing', 'success', 'common', 5, 'pass_success');
		$t[] = self::_tpl('turnover_error', '{sp1} steht unter Druck und verliert den Ball in einer unangenehmen Zone. {sp2} reagiert sofort und bringt {ma2} ins Umschalten.', 'medium', 'danger', 'any', 'D-M', 'any', 'any', 'pressing_high', 'fail', 'common', 30, 'turnover');
		$t[] = self::_tpl('turnover_error', '{sp1} will das Spiel hinten heraus lösen, aber der erste Kontakt ist unsauber. {sp2} ist dazwischen, {ma2} riecht die Chance.', 'medium', 'danger', 'any', 'D-M', 'rain', 'any', 'any', 'fail', 'uncommon', 25, 'rain_turnover');
		$t[] = self::_tpl('micro_duel', '{sp1} setzt den Körper clever ein und gewinnt das kleine Duell gegen {sp2}. Genau solche Szenen verschieben das Momentum.', 'medium', 'normal', 'any', 'M-M', 'any', 'any', 'any', 'success', 'common', 15, 'micro_duel');
		$t[] = self::_tpl('Zweikampf_verloren', '{sp1} geht in den Zweikampf gegen {sp2}, kommt aber einen Schritt zu spät. Der Ball ist weg.', 'medium', 'normal', 'any', 'M-M', 'any', 'any', 'any', 'fail', 'common', 0, 'duel_fail');
		$t[] = self::_tpl('Zweikampf_verloren', '{sp1} verliert den Zweikampf in einer heiklen Zone. {ma2} hat plötzlich Platz vor dem Strafraum.', 'medium', 'danger', 'any', 'D-M', 'any', 'any', 'any', 'fail', 'uncommon', 35, 'duel_fail');
		$t[] = self::_tpl('Zweikampf_verloren', '{sp1} wirkt in dieser Phase nicht mehr frisch. Im Zweikampf fehlt der letzte Schritt, und {sp2} nimmt den Ball mit.', 'medium', 'danger', 'late', 'any', 'any', 'any', 'any', 'fail', 'uncommon', 35, 'duel_tired');
		$t[] = self::_tpl('Zweikampf_verloren', '{sp1} sucht den Körperkontakt, doch {sp2} bleibt stabil und nimmt ihm den Ball sauber ab.', 'medium', 'normal', 'any', 'M-M', 'any', 'any', 'any', 'fail', 'common', 10, 'duel_fail_body');
		$t[] = self::_tpl('Zweikampf_verloren', '{sp1} setzt zum Tackling an, aber {sp2} liest die Bewegung früh und löst sich aus dem Druck.', 'medium', 'normal', 'any', 'M-M', 'any', 'any', 'any', 'fail', 'common', 10, 'duel_fail_tackle');
		$t[] = self::_tpl('Zweikampf_verloren', '{sp1} wird an der Linie gestellt. {sp2} setzt den Fuß dazwischen, der Ball ist weg.', 'medium', 'normal', 'any', 'M-L', 'any', 'any', 'wing_play', 'fail', 'common', 15, 'duel_fail_wide');
		$t[] = self::_tpl('Zweikampf_verloren', 'Im Zentrum verliert {sp1} das direkte Duell gegen {sp2}. Damit kippt der Ballbesitz sofort.', 'medium', 'normal', 'any', 'M-M', 'any', 'any', 'any', 'fail', 'common', 15, 'duel_fail_center');
		$t[] = self::_tpl('Zweikampf_verloren', '{sp1} presst mutig nach, doch {sp2} bleibt ruhig und spielt sich aus der engen Situation.', 'medium', 'normal', 'any', 'M-M', 'any', 'any', 'pressing_high', 'fail', 'common', 15, 'duel_fail_pressing');
		$t[] = self::_tpl('Zweikampf_verloren', 'Kurz vor dem Strafraum kommt {sp1} nicht richtig in den Zweikampf. {sp2} nimmt den Ball mit, die Szene bleibt offen.', 'medium', 'danger', 'any', 'D-M', 'any', 'any', 'any', 'fail', 'uncommon', 35, 'duel_fail_box');
		$t[] = self::_tpl('Zweikampf_verloren', '{sp1} will den Ball behaupten, aber {sp2} stellt den Körper clever rein und gewinnt das Duell.', 'medium', 'normal', 'any', 'M-M', 'any', 'any', 'any', 'fail', 'common', 10, 'duel_fail_shield');
		$t[] = self::_tpl('Zweikampf_verloren', '{sp1} kommt im direkten Duell einen Tick zu spät. {sp2} nutzt genau diesen Moment.', 'short', 'normal', 'any', 'any', 'any', 'any', 'any', 'fail', 'common', 10, 'duel_fail_late');
		$t[] = self::_tpl('Zweikampf_verloren', 'Der Zweikampf von {sp1} ist zu ungestüm. {sp2} bleibt auf den Beinen und nimmt Tempo aus der Szene.', 'medium', 'normal', 'any', 'M-M', 'any', 'any', 'any', 'fail', 'common', 10, 'duel_fail_rash');
		$t[] = self::_tpl('Zweikampf_verloren', '{sp1} verliert das Duell im Halbraum. {sp2} hat danach sofort den Kopf oben.', 'medium', 'danger', 'any', 'A-M', 'any', 'any', 'through_middle', 'fail', 'common', 25, 'duel_fail_halfspace');
		$t[] = self::_tpl('Zweikampf_gewonnen', 'ABRÄUMER {sp1}! {sp1} liest die Situation früh und trennt {sp2} sauber vom Ball.', 'medium', 'normal', 'any', 'any', 'any', 'iv_abraeumer', 'any', 'success', 'uncommon', 20, 'duel_win');
		$t[] = self::_tpl('Duell_vor_Abschluss_gewonnen', '{sp1} setzt sich direkt vor dem Abschluss gegen {sp2} durch. Jetzt wird es richtig gefährlich.', 'medium', 'big_chance', 'any', 'A-M', 'any', 'any', 'any', 'success', 'common', 45, 'pre_shot_duel');
		$t[] = self::_tpl('Duell_vor_Abschluss_verloren', '{sp1} will sich den letzten Meter verschaffen, aber {sp2} bleibt eng dran. Die Chance verpufft kurz vor dem Abschluss.', 'medium', 'danger', 'any', 'A-M', 'any', 'any', 'any', 'fail', 'common', 40, 'pre_shot_duel');
		$t[] = self::_tpl('Pass_daneben', '{sp1} sieht die Option zu spät. Der Pass kommt ungenau, {sp2} fängt den Ball ab.', 'short', 'normal', 'any', 'M-M', 'any', 'any', 'any', 'fail', 'common', 0, 'pass_fail');
		$t[] = self::_tpl('Pass_daneben_Kombination', '{ma1} will sich mit kurzen Pässen durch das Zentrum kombinieren. {sp1} spielt den Ball aber zu ungenau, {sp2} schnappt zu.', 'medium', 'normal', 'any', 'M-M', 'any', 'any', 'short_passing', 'fail', 'common', 10, 'pass_fail');
		$t[] = self::_tpl('Pass_daneben_Langball', '{ma1} sucht früh den langen Ball hinter die letzte Linie. Der Versuch von {sp1} ist zu steil, {sp2} nimmt ihn auf.', 'medium', 'normal', 'any', 'M-M', 'any', 'any', 'long_balls', 'fail', 'common', 10, 'long_ball_fail');
		$t[] = self::_tpl('Seitenwechsel', 'SEITENWECHSEL! {sp1} verlagert den Ball auf die {side} Seite. Dort öffnet sich für {ma1} neuer Raum.', 'medium', 'normal', 'any', 'any', 'any', 'any', 'wing_play', 'neutral', 'common', 0, 'switch_side');
		$t[] = self::_tpl('Torschuss_kein_Tor_TW_haelt', 'RIESENCHANCE! {sp1} kommt frei zum Abschluss, doch {sp2} reagiert blitzschnell und lenkt den Ball noch weg.', 'long', 'big_chance', 'any', 'A-M', 'any', 'tw_reflexmonster', 'any', 'save', 'uncommon', 55, 'keeper_save');
		$t[] = self::_tpl('Torschuss_kein_Tor_TW_haelt', '{sp1} zieht ab. {sp2} bleibt lange stehen, macht die Ecke zu und pariert stark.', 'medium', 'danger', 'any', 'A-M', 'any', 'any', 'any', 'save', 'common', 35, 'keeper_save');
		$t[] = self::_tpl('Torschuss_daneben', '{sp1} versucht es aus der zweiten Reihe, bekommt aber nicht genug Druck hinter den Ball. Der Schuss geht vorbei.', 'medium', 'normal', 'any', 'A-M', 'any', 'any', 'distance_shots', 'fail', 'common', 20, 'shot_miss');
		$t[] = self::_tpl('Torschuss_daneben', 'Der nasse Rasen macht es schwer. {sp1} rutscht beim Abschluss leicht weg und setzt den Ball neben das Tor.', 'medium', 'danger', 'any', 'A-M', 'rain', 'any', 'any', 'fail', 'uncommon', 25, 'rain_shot');
		$t[] = self::_tpl('Tor', 'TOR! {score} {ma1}! {sp1} bleibt vor dem Tor eiskalt und schiebt überlegt ein.', 'highlight', 'dramatic', 'any', 'A-M', 'any', 'any', 'any', 'goal', 'common', 70, 'goal');
		$t[] = self::_tpl('Tor_mit_vorlage', 'TOR! {sp2} erkennt die Lücke früh und spielt den Ball präzise in den Lauf von {sp1}. Der Abschluss sitzt.', 'highlight', 'dramatic', 'any', 'A-M', 'any', 'any', 'short_passing', 'goal', 'common', 75, 'goal');
		$t[] = self::_tpl('Tor_mit_vorlage_Flanke', 'SCHARFE FLANKE! {sp2} bringt den Ball von außen in den Strafraum. {sp1} steigt hoch und drückt den Kopfball ins Tor.', 'highlight', 'dramatic', 'any', 'A-M', 'any', 'ms_kopf', 'wing_play', 'goal', 'uncommon', 75, 'header_goal');
		$t[] = self::_tpl('Tor_Konter', '{ma1} schaltet nach Ballgewinn blitzschnell um. {sp1} startet im perfekten Moment in den freien Raum und vollendet den Konter.', 'highlight', 'dramatic', 'any', 'A-M', 'any', 'any', 'counter', 'goal', 'uncommon', 75, 'counter_goal');
		$t[] = self::_tpl('Tor_Lupfer', 'TOR! {sp1} sieht den herauskommenden Torwart und hebt den Ball mit viel Gefühl über ihn hinweg.', 'highlight', 'dramatic', 'any', 'A-M', 'any', 'st_knipser', 'any', 'goal', 'rare', 85, 'lob_goal');
		$t[] = self::_tpl('Tor_Lupfer', 'Was für ein feiner Abschluss von {sp1}. Der Ball senkt sich über den Keeper hinweg ins Tor.', 'highlight', 'dramatic', 'any', 'A-M', 'any', 'any', 'any', 'goal', 'rare', 85, 'lob_goal');
		$t[] = self::_tpl('Tor_mit_vorlage_Lupfer', 'TOR! {sp2} spielt den Ball genau in den Lauf von {sp1}. Der Abschluss ist fein gelupft, der Keeper ist geschlagen.', 'highlight', 'dramatic', 'any', 'A-M', 'any', 'st_knipser', 'short_passing', 'goal', 'rare', 85, 'lob_assist_goal');
		$t[] = self::_tpl('Tor_mit_vorlage_Lupfer', '{sp2} öffnet die Lücke mit einem klugen Zuspiel. {sp1} bleibt ruhig und lupft den Ball über den herauskommenden Torwart.', 'highlight', 'dramatic', 'any', 'A-M', 'any', 'any', 'short_passing', 'goal', 'rare', 85, 'lob_assist_goal');
		$t[] = self::_tpl('Tor_mit_vorlage_Lupfer', 'Der Pass von {sp2} kommt perfekt in den freien Raum. {sp1} nimmt den Kopf hoch und hebt den Ball gefühlvoll ins Tor.', 'highlight', 'dramatic', 'any', 'A-M', 'any', 'any', 'through_middle', 'goal', 'rare', 85, 'lob_assist_goal');
		$t[] = self::_tpl('Tor_mit_vorlage_NoLook', 'TOR! {sp2} täuscht alle mit einem No-Look-Pass. {sp1} startet durch und vollendet eiskalt.', 'highlight', 'dramatic', 'any', 'A-M', 'any', 'om_spielmacher', 'short_passing', 'goal', 'rare', 85, 'nolook_goal');
		$t[] = self::_tpl('Tor_mit_vorlage_Aussenriss', 'TOR! {sp2} spielt den Ball mit dem Außenrist in die Schnittstelle. {sp1} nutzt diesen besonderen Pass perfekt.', 'highlight', 'dramatic', 'any', 'A-M', 'any', 'any', 'short_passing', 'goal', 'rare', 85, 'outside_goal');
		$t[] = self::_tpl('Tor_mit_vorlage_Konter', 'Nach dem Ballgewinn geht es sofort nach vorne. {sp2} steckt durch, {sp1} bleibt im Laufduell vorne und trifft.', 'highlight', 'dramatic', 'any', 'A-M', 'any', 'any', 'counter', 'goal', 'uncommon', 80, 'counter_goal');
		$t[] = self::_tpl('Tor_mit_vorlage_Ecke', 'TOR NACH ECKE! {sp2} bringt den Ball scharf in den Strafraum. {sp1} ist zuerst oben und köpft ein.', 'highlight', 'dramatic', 'any', 'A-M', 'any', 'ms_kopf', 'any', 'goal', 'uncommon', 80, 'corner_goal');
		$t[] = self::_tpl('Tor nach Vorlage Freistoß', 'TOR NACH FREISTOSS! {sp2} legt den ruhenden Ball präzise in die Gefahrenzone. {sp1} nutzt den Moment und trifft.', 'highlight', 'dramatic', 'any', 'A-M', 'any', 'om_standard', 'any', 'goal', 'uncommon', 82, 'freekick_assist_goal');
		$t[] = self::_tpl('Tor_mit_vorlage_VAR_kein_Abseits', 'TOR! Der VAR prüft die Linie, doch {sp1} steht nicht im Abseits. Die Vorlage von {sp2} zählt, {ma1} darf jubeln.', 'highlight', 'dramatic', 'any', 'A-M', 'any', 'any', 'any', 'goal', 'rare', 90, 'var_goal');
		$t[] = self::_tpl('Tor_mit_vorlage_VAR_kein_Foul', 'Kurz bleibt das Stadion still, weil der VAR ein mögliches Foul prüft. Dann ist klar: Der Treffer von {sp1} nach Vorlage von {sp2} zählt.', 'highlight', 'dramatic', 'any', 'A-M', 'any', 'any', 'any', 'goal', 'rare', 90, 'var_goal');
		$t[] = self::_tpl('Tor_VAR_kein_Abseits', 'TOR! Erst geht der Blick zum Assistenten, dann zum VAR. Die Überprüfung bestätigt: kein Abseits, der Treffer von {sp1} zählt.', 'highlight', 'dramatic', 'any', 'A-M', 'any', 'any', 'any', 'goal', 'rare', 90, 'var_goal');
		$t[] = self::_tpl('Tor_VAR_kein_Foul', 'Der VAR schaut sich die Entstehung genau an. Nach kurzer Pause bleibt es dabei: {sp1}s Treffer zählt.', 'highlight', 'dramatic', 'any', 'A-M', 'any', 'any', 'any', 'goal', 'rare', 90, 'var_goal');
		$t[] = self::_tpl('Tor_nach_VAR_Elfmeter', 'Der VAR bringt {ma1} den Elfmeter. {sp1} übernimmt Verantwortung und verwandelt sicher.', 'highlight', 'dramatic', 'any', 'A-M', 'any', 'any', 'any', 'goal', 'rare', 90, 'var_penalty_goal');
		$t[] = self::_tpl('Tor_Elfmeter_VAR_Hand', 'Nach dem Hinweis aus dem Videoraum zeigt der Schiedsrichter auf den Punkt. {sp1} bleibt ruhig und trifft.', 'highlight', 'dramatic', 'any', 'A-M', 'any', 'any', 'any', 'goal', 'rare', 90, 'var_penalty_goal');
		$t[] = self::_tpl('Ecke_kein_Tor', 'Die Ecke kommt hoch in den Strafraum. {sp1} steigt zwar hoch, kann den Ball aber nicht richtig drücken.', 'medium', 'danger', 'any', 'A-M', 'any', 'any', 'any', 'fail', 'common', 25, 'corner');
		$t[] = self::_tpl('Ecke_kein_Tor', 'Der Wind drückt den Ball leicht ab und macht die Ecke schwer berechenbar. {ma2} bekommt die Szene gerade noch geklärt.', 'medium', 'danger', 'any', 'A-M', 'wind', 'any', 'any', 'fail', 'uncommon', 25, 'wind_corner');
		$t[] = self::_tpl('Freistoss_treffer', 'STANDARD-SPEZIALIST {sp1}! Der Freistoß ist scharf getreten und schlägt unhaltbar ein.', 'highlight', 'dramatic', 'any', 'A-M', 'any', 'om_standard', 'any', 'goal', 'rare', 80, 'freekick_goal');
		$t[] = self::_tpl('Freistoss_daneben', '{ma1} bekommt einen Freistoß in aussichtsreicher Position. Die Hereingabe findet aber keinen Abnehmer, {ma2} kann klären.', 'medium', 'normal', 'any', 'A-M', 'any', 'any', 'any', 'fail', 'common', 25, 'freekick_miss');
		$t[] = self::_tpl('Elfmeter_erfolg', '{sp1} bleibt vom Punkt ruhig. {sp2} ahnt die Ecke, kommt aber nicht mehr heran.', 'highlight', 'dramatic', 'any', 'A-M', 'any', 'any', 'any', 'goal', 'common', 80, 'penalty');
		$t[] = self::_tpl('Elfmeter_erfolg_VAR', 'Der VAR bestätigt den Elfmeter. {sp1} lässt sich von der langen Wartezeit nicht aus der Ruhe bringen und trifft.', 'highlight', 'dramatic', 'any', 'A-M', 'any', 'any', 'any', 'goal', 'rare', 90, 'var_penalty_goal');
		$t[] = self::_tpl('Elfmeter_erfolg_VAR_Hand', 'Handspiel nach VAR-Check, Elfmeter für {ma1}. {sp1} tritt an und verwandelt mit voller Überzeugung.', 'highlight', 'dramatic', 'any', 'A-M', 'any', 'any', 'any', 'goal', 'rare', 90, 'var_penalty_goal');
		$t[] = self::_tpl('Elfmeter_VAR_kein_Tor', 'Der VAR bringt {ma1} den Elfmeter, aber {sp1} nutzt die Chance nicht. {sp2} bleibt vom Punkt der Sieger.', 'highlight', 'dramatic', 'any', 'A-M', 'any', 'any', 'any', 'fail', 'rare', 90, 'var_penalty_miss');
		$t[] = self::_tpl('Elfmeter_kein_Tor_VAR_Hand', 'Nach dem Handspiel-Check zeigt der Schiedsrichter auf den Punkt. {sp1} scheitert jedoch, {sp2} hält {ma2} im Spiel.', 'highlight', 'dramatic', 'any', 'A-M', 'any', 'any', 'any', 'fail', 'rare', 90, 'var_penalty_miss');
		$t[] = self::_tpl('Torschuss_auf_Tor_VAR_kein_Tor', 'Der Ball liegt im Netz, doch der VAR prüft die Szene. Nach kurzer Wartezeit wird der Treffer zurückgenommen.', 'highlight', 'dramatic', 'any', 'A-M', 'any', 'any', 'any', 'fail', 'rare', 90, 'var_no_goal');
		$t[] = self::_tpl('Torschuss_auf_Tor_VAR_kein_Tor', 'Schon brandet Jubel auf, dann greift der VAR ein. Die Überprüfung nimmt {ma1} den vermeintlichen Treffer wieder weg.', 'highlight', 'dramatic', 'any', 'A-M', 'any', 'any', 'any', 'fail', 'rare', 90, 'var_no_goal');
		$t[] = self::_tpl('Karte_gelb', '{sp1} kommt zu spät und sieht Gelb. In dieser Intensität kann jeder Zweikampf Folgen haben.', 'medium', 'danger', 'any', 'any', 'any', 'any', 'any', 'card', 'common', 30, 'card');
		$t[] = self::_tpl('Karte_rot', '{sp1} kommt viel zu spät. Der Schiedsrichter zögert nicht lange und zeigt Rot.', 'long', 'dramatic', 'any', 'any', 'any', 'any', 'any', 'card', 'common', 70, 'red_card');
		$t[] = self::_tpl('Karte_rot_VAR', 'Der VAR schaltet sich ein. Nach dem Blick auf die Bilder nimmt der Schiedsrichter die Gelbe zurück und zeigt {sp1} Rot.', 'long', 'dramatic', 'any', 'any', 'any', 'any', 'any', 'card', 'rare', 90, 'var_red_card');
		$t[] = self::_tpl('Karte_rot_VAR', 'Zunächst läuft das Spiel weiter, dann meldet sich der Videoraum. Die Szene wird überprüft, am Ende muss {sp1} vom Platz.', 'long', 'dramatic', 'any', 'any', 'any', 'any', 'any', 'card', 'rare', 90, 'var_red_card');
		$t[] = self::_tpl('Auswechslung', '{sp1} geht vom Feld, {sp2} kommt neu hinein. Der Trainer sucht jetzt frische Energie für die nächste Phase.', 'medium', 'normal', 'any', 'any', 'any', 'any', 'any', 'neutral', 'common', 35, 'substitution');
		$t[] = self::_tpl('Auswechslung', '{ma1} bringt mit {sp2} neue Impulse. {sp1} hat Feierabend.', 'short', 'normal', 'any', 'any', 'any', 'any', 'any', 'neutral', 'common', 35, 'substitution');
		$t[] = self::_tpl('Verletzung', '{sp1} bleibt nach der Szene liegen. Die Betreuer müssen raus, das sieht nicht gut aus.', 'long', 'danger', 'any', 'any', 'any', 'any', 'any', 'injury', 'common', 45, 'injury');
		$t[] = self::_tpl('Wetter', 'DER REGEN WIRD STÄRKER. Der Ball wird schneller, die Pässe ungenauer. Fehler häufen sich auf beiden Seiten.', 'medium', 'normal', 'any', 'any', 'rain', 'any', 'any', 'neutral', 'common', 0, 'weather_rain');
		$t[] = self::_tpl('Taktikaenderung', '{ma1} stellt um. Die Linien verschieben sich, und das Spiel bekommt eine neue Statik.', 'medium', 'normal', 'any', 'any', 'any', 'any', 'any', 'neutral', 'common', 0, 'tactic_change');
		$t[] = self::_tpl('Taktikaenderung', '{ma1} verändert die Ordnung. Die Abstände werden enger, und der Trainer will sichtbar mehr Kontrolle im Zentrum.', 'medium', 'normal', 'any', 'any', 'any', 'any', 'through_middle', 'neutral', 'common', 25, 'tactic_change');
		$t[] = self::_tpl('Taktikaenderung', '{ma1} schiebt die Linien höher. Das soll den Aufbau von {ma2} früher unter Druck setzen.', 'medium', 'normal', 'any', 'any', 'any', 'any', 'pressing_high', 'neutral', 'common', 25, 'tactic_press_change');
		$t[] = self::_tpl('Taktikaenderung', '{ma1} zieht sich etwas tiefer zurück. Jetzt geht es darum, die Räume vor dem Strafraum zu schließen.', 'medium', 'normal', 'late', 'D-M', 'any', 'any', 'deep_block', 'neutral', 'common', 25, 'tactic_deep_change');
		$t[] = self::_tpl('*', '{ma1} versucht, das Tempo dieser Phase zu kontrollieren. {ma2} wartet auf den Moment zum Umschalten.', 'short', 'calm', 'any', 'any', 'any', 'any', 'any', 'neutral', 'common', 0, 'generic_flow');
		return $t;
	}
}
