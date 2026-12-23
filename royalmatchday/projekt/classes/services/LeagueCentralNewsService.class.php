<?php
/******************************************************
 *
 * System-generierte Liga-News für die Liga-Zentrale ("Übersicht" -> Reiter "Liga-News").
 *
 *  Ziele:
 *   - Pro Liga + Saison + Spieltag genau 1x generieren (idempotent)
 *   - Danach fix & stabil anzeigen (kein Reload-Reroll)
 *   - GPT optional: Titel + Excerpt werden einmalig per Spieltag erzeugt
 *   - Bilder (Spielerportrait + Vereinslogo) werden deterministisch gewählt und ebenfalls gespeichert
 *
 ******************************************************/

class LeagueCentralNewsService {
	const TABLE = 'league_system_news';
	const TABLE_ACTION_LOG = 'league_central_action_log';
	const EXPECTED_EVENTS = 6;

	/** @var array<string,int> */
	private static function eventOrder() {
		return array(
			'titelkampf' => 1,
			'spieltag_zusammenfassung' => 2,
			'krise' => 3,
			'trainer_unter_druck' => 4,
			'ueberraschungsteam' => 5,
			'spieler_im_fokus' => 6,
		);
	}

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (class_exists('DatabaseMigrationService')
				&& DatabaseMigrationService::shouldSkipLegacyRuntimeSchema($db)) {
			return;
		}
		if (!$db || !isset($db->connection)) {
			return;
		}

		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::TABLE . '` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`liga_id` int(10) NOT NULL,
				`saison_id` int(10) NOT NULL,
				`spieltag` smallint(6) NOT NULL,
				`event_key` varchar(64) NOT NULL,
				`title` varchar(255) NOT NULL,
				`excerpt` text NOT NULL,
				`hero_player_picture` varchar(255) NOT NULL DEFAULT \'\' ,
				`hero_team_logo` varchar(255) NOT NULL DEFAULT \'\' ,
				`hero_player_name` varchar(255) NOT NULL DEFAULT \'\' ,
				`time_label` varchar(64) NOT NULL DEFAULT \'\' ,
				`created_at` int(11) NOT NULL,
				`updated_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uq_news_event` (`liga_id`,`saison_id`,`spieltag`,`event_key`),
				KEY `idx_news_matchday` (`liga_id`,`saison_id`,`spieltag`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
		);

		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::TABLE_ACTION_LOG . '` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`liga_id` int(10) NOT NULL,
				`saison_id` int(10) NOT NULL,
				`spieltag` smallint(6) NOT NULL,
				`event_key` varchar(64) NOT NULL,
				`created_at` int(11) NOT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uq_action` (`liga_id`,`saison_id`,`spieltag`,`event_key`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
		);
	}

	private static function actionAlreadyDone(DbConnection $db, $ligaId, $seasonId, $matchday, $eventKey) {
		$ligaId = (int) $ligaId;
		$seasonId = (int) $seasonId;
		$matchday = (int) $matchday;
		$eventKey = (string) $eventKey;
		if ($ligaId < 1 || $seasonId < 1 || $matchday < 1 || $eventKey === '') return true;
		$ev = $db->connection->real_escape_string($eventKey);
		$res = @$db->connection->query(
			"SELECT id FROM `" . self::TABLE_ACTION_LOG . "` WHERE liga_id=" . (int) $ligaId . " AND saison_id=" . (int) $seasonId . " AND spieltag=" . (int) $matchday . " AND event_key='" . $ev . "' LIMIT 1"
		);
		$row = $res ? $res->fetch_assoc() : null;
		if ($res) $res->free();
		return (bool) ($row && isset($row['id']));
	}

	private static function markActionDone(DbConnection $db, $ligaId, $seasonId, $matchday, $eventKey) {
		$now = (int) getNowAsTimestamp();
		$ligaId = (int) $ligaId;
		$seasonId = (int) $seasonId;
		$matchday = (int) $matchday;
		$eventKey = (string) $eventKey;
		if ($ligaId < 1 || $seasonId < 1 || $matchday < 1 || $eventKey === '') return;
		$ev = $db->connection->real_escape_string($eventKey);
		@$db->connection->query(
			"INSERT INTO `" . self::TABLE_ACTION_LOG . "` (liga_id,saison_id,spieltag,event_key,created_at)
			 VALUES (" . (int) $ligaId . "," . (int) $seasonId . "," . (int) $matchday . ",'" . $ev . "'," . (int) $now . ")
			 ON DUPLICATE KEY UPDATE id=id"
		);
	}

	/**
	 * UI benötigt diese Felder:
	 *  - title, excerpt, time_label
	 *  - hero_player_picture, hero_team_logo
	 *  - is_system=true
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function getItemsForMatchday(DbConnection $db, $ligaId, $seasonId, $matchday) {
		$ligaId = (int) $ligaId;
		$seasonId = (int) $seasonId;
		$matchday = (int) $matchday;
		if ($ligaId < 1 || $seasonId < 1 || $matchday < 1) {
			return array();
		}

		self::ensureSchema($db);

		$r = $db->querySelect(
			'*',
			self::TABLE,
			'liga_id = %d AND saison_id = %d AND spieltag = %d',
			array($ligaId, $seasonId, $matchday),
			20
		);

		$out = array();
		while ($row = $r->fetch_array()) {
			$out[] = array(
				'id' => (int) ($row['id'] ?? 0),
				'title' => (string) ($row['title'] ?? ''),
				'excerpt' => (string) ($row['excerpt'] ?? ''),
				'time_label' => (string) ($row['time_label'] ?? ''),
				'hero_player_picture' => (string) ($row['hero_player_picture'] ?? ''),
				'hero_team_logo' => (string) ($row['hero_team_logo'] ?? ''),
				'hero_player_name' => (string) ($row['hero_player_name'] ?? ''),
				'category' => (string) ($row['event_key'] ?? ''),
				'is_system' => 1,
			);
		}
		$r->free();

		if (!count($out)) {
			return array();
		}

		$order = self::eventOrder();
		usort($out, function ($a, $b) use ($order) {
			$ak = (string) ($a['category'] ?? '');
			$bk = (string) ($b['category'] ?? '');
			return ((int) ($order[$ak] ?? 999)) <=> ((int) ($order[$bk] ?? 999));
		});

		return $out;
	}

	/**
	 * Triggert nur Aktionen (Forum/Stocks) für bereits gespeicherte Liga-News,
	 * ohne die News selbst neu zu generieren.
	 * Idempotent via self::TABLE_ACTION_LOG.
	 */
	public static function maybeTriggerActionsForMatchday(WebSoccer $websoccer, DbConnection $db, $ligaId, $seasonId, $matchday) {
		$ligaId = (int) $ligaId;
		$seasonId = (int) $seasonId;
		$matchday = (int) $matchday;
		if ($ligaId < 1 || $seasonId < 1 || $matchday < 1) return;

		$standings = self::getStandings($db, $ligaId);
		if (!count($standings)) return;

		$formRows = self::getFormRows($db, $ligaId, $seasonId, 5);
		$topScorers = self::getTopScorers($db, $ligaId, 5);
		$topAssists = self::getTopAssists($db, $ligaId, 5);
		$topKeepers = self::getTopKeepers($db, $ligaId, $seasonId, 5);

		$timeLabels = array('vor 30 Min.', 'vor 1 Std.', 'vor 2 Std.', 'vor 3 Std.', 'vor 5 Std.', 'vor 1 Tag.');
		$items = self::buildBaseNewsItems($db, $ligaId, $standings, $formRows, $topScorers, $topAssists, $topKeepers, $timeLabels);

		if (!count($items)) return;

		// Aktionsteil: identisch zu generateForMatchday, aber ohne GPT-News & ohne INSERTs in league_system_news.
		foreach ($items as $it) {
			$eventKey = (string) ($it['event_key'] ?? '');
			if (!in_array($eventKey, array('krise', 'trainer_unter_druck', 'spieler_im_fokus'), true)) continue;
			if (self::actionAlreadyDone($db, $ligaId, $seasonId, $matchday, $eventKey)) continue;

			$targetTeamId = 0;
			$targetPlayerName = '';
			$vars = isset($it['vars']) && is_array($it['vars']) ? $it['vars'] : array();
			if (isset($vars['team_id'])) $targetTeamId = (int) $vars['team_id'];
			if (isset($vars['player_name'])) $targetPlayerName = (string) $vars['player_name'];

			$now = (int) getNowAsTimestamp();
			if ($targetTeamId > 0) {
				if (class_exists('StockMarketService') && StockMarketService::isFeatureEnabled()) {
					if ($eventKey === 'krise') {
						StockMarketService::applyAdminEventImpact($db, $targetTeamId, 'leaguecentral:krise', -6.5, 'System-News: Krise');
					} elseif ($eventKey === 'trainer_unter_druck') {
						StockMarketService::applyAdminEventImpact($db, $targetTeamId, 'leaguecentral:trainer_unter_druck', -4.0, 'System-News: Trainer unter Druck');
					} elseif ($eventKey === 'spieler_im_fokus') {
						StockMarketService::applyAdminEventImpact($db, $targetTeamId, 'leaguecentral:spieler_im_fokus', +2.5, 'System-News: Transferfokus');
					}
				}

				if (!class_exists('FanForumService')) {
					$ff = dirname(__FILE__) . '/FanForumService.class.php';
					if (file_exists($ff)) {
						require_once($ff);
					}
				}
				if (class_exists('FanForumService')) {
					if ($eventKey === 'krise') {
						$rumor = 'Krise im Verein: Der Kader wirkt zu statisch, Fans fordern Antworten. Transfergerücht: Der Verein sucht offenbar nach Verstärkungen, um die Trendwende einzuleiten.';
						FanForumService::onJournalistRumor($db, $targetTeamId, $targetTeamId, $rumor, $now);
					} elseif ($eventKey === 'trainer_unter_druck') {
						$rumor = 'Trainer unter Druck: Berater sprechen bereits über einen möglichen Kader-Umbruch. Transfergerücht: Es gibt Gerüchte über mögliche Neuzugänge, falls die nächsten Spiele nicht kippen.';
						FanForumService::onJournalistRumor($db, $targetTeamId, $targetTeamId, $rumor, $now);
					} elseif ($eventKey === 'spieler_im_fokus' && $targetPlayerName !== '') {
						$rumor = $targetPlayerName . ' steht im Fokus mehrerer Vereine. Scouts beobachten die Leistung genau – Gespräche könnten bald folgen.';
						FanForumService::onJournalistRumor($db, $targetTeamId, $targetTeamId, $rumor, $now);
					}
				}
			}

			self::markActionDone($db, $ligaId, $seasonId, $matchday, $eventKey);
		}
	}

	/**
	 * Called from match-completed observer:
	 * - erkennt "matchday komplett" (keine offenen Ligaspiele mehr)
	 * - generiert News nur, wenn noch nicht vorhanden
	 */
	public static function maybeGenerateForMatchCompletion(WebSoccer $websoccer, DbConnection $db, $matchId) {
		$matchId = (int) $matchId;
		if ($matchId < 1) return;

		self::ensureSchema($db);

		// Fetch match info from DB (robust gegen fehlende SimulationMatch-Felder).
		$matchRow = $db->querySelect('liga_id,saison_id,spieltag,spieltyp,berechnet', 'spiel', 'id = %d', $matchId, 1);
		$m = $matchRow ? $matchRow->fetch_array() : null;
		if ($matchRow) $matchRow->free();
		if (!$m) return;

		$spieltyp = (string) ($m['spieltyp'] ?? '');
		if ($spieltyp !== 'Ligaspiel') return;

		$ligaId = (int) ($m['liga_id'] ?? 0);
		$seasonId = (int) ($m['saison_id'] ?? 0);
		$matchday = (int) ($m['spieltag'] ?? 0);
		if ($ligaId < 1 || $seasonId < 1 || $matchday < 1) return;

		// Ensure matchday is fully computed for this league.
		$rem = $db->querySelect(
			'COUNT(*) AS remaining',
			'spiel',
			"liga_id = %d AND saison_id = %d AND spieltag = %d AND spieltyp = 'Ligaspiel' AND COALESCE(berechnet,'0') != '1'",
			array($ligaId, $seasonId, $matchday),
			1
		);
		$remRow = $rem ? $rem->fetch_array() : null;
		if ($rem) $rem->free();
		$remaining = (int) ($remRow['remaining'] ?? 0);
		if ($remaining > 0) {
			return;
		}

		$already = $db->querySelect(
			'COUNT(*) AS c',
			self::TABLE,
			"liga_id = %d AND saison_id = %d AND spieltag = %d",
			array($ligaId, $seasonId, $matchday),
			1
		);
		$aRow = $already ? $already->fetch_array() : null;
		if ($already) $already->free();
		$count = (int) ($aRow['c'] ?? 0);
		if ($count >= self::EXPECTED_EVENTS) {
			return;
		}

		self::generateForMatchday($websoccer, $db, $ligaId, $seasonId, $matchday);
	}

	/**
	 * @return void
	 */
	private static function generateForMatchday(WebSoccer $websoccer, DbConnection $db, $ligaId, $seasonId, $matchday) {
		$ligaId = (int) $ligaId;
		$seasonId = (int) $seasonId;
		$matchday = (int) $matchday;
		if ($ligaId < 1 || $seasonId < 1 || $matchday < 1) return;

		// Base data (deterministisch).
		$ligaRow = $db->querySelect('name,kurz,land', 'liga', 'id = %d', $ligaId, 1);
		$lr = $ligaRow ? $ligaRow->fetch_array() : null;
		if ($ligaRow) $ligaRow->free();

		$ligaName = $lr ? (string) ($lr['name'] ?? '') : '';
		$saisonRow = $db->querySelect('name', 'saison', 'id = %d', $seasonId, 1);
		$sr = $saisonRow ? $saisonRow->fetch_array() : null;
		if ($saisonRow) $saisonRow->free();
		$saisonName = $sr ? (string) ($sr['name'] ?? '') : '';

		$standings = self::getStandings($db, $ligaId);
		if (!count($standings)) {
			return;
		}
		$formRows = self::getFormRows($db, $ligaId, $seasonId, 5);
		$topScorers = self::getTopScorers($db, $ligaId, 5);
		$topAssists = self::getTopAssists($db, $ligaId, 5);
		$topKeepers = self::getTopKeepers($db, $ligaId, $seasonId, 5);

		$top = array_slice($standings, 0, 5);
		$flop = (count($standings) > 5) ? array_slice(array_reverse($standings), 0, 5) : array();
		$form = $formRows ? $formRows : array();

		// Prompt configs / GPT settings (reuse Newsmagazine settings table).
		$gptEnabled = false;
		$gptApiKey = '';
		$gptModel = 'gpt-4o-mini';
		$gptTemp = 0.65;
		try {
			if (class_exists('NewsmagazineService')) {
				$settings = NewsmagazineService::getSettings($db, (int) $ligaId);
				$enabled = ((int) ($settings['enabled'] ?? 0) === 1);
				$gptEnabled = $enabled && ((int) ($settings['gpt_enabled'] ?? 0) === 1);
				$gptApiKey = trim((string) ($settings['gpt_api_key'] ?? ''));
				$gptModel = trim((string) ($settings['gpt_model'] ?? 'gpt-4o-mini'));
				if (isset($settings['gpt_temperature'])) {
					$gptTemp = max(0.0, min(1.6, (float) $settings['gpt_temperature']));
				}
			}
		} catch (Throwable $e) {
			$gptEnabled = false;
		}

		$timeLabels = array('vor 30 Min.', 'vor 1 Std.', 'vor 2 Std.', 'vor 3 Std.', 'vor 5 Std.', 'vor 1 Tag.');

		$baseItems = self::buildBaseNewsItems($db, $ligaId, $standings, $formRows, $topScorers, $topAssists, $topKeepers, $timeLabels);
		if (!count($baseItems)) {
			return;
		}

		// 1) Sofort deterministische Placeholder speichern:
		//    Dadurch sind Reloads während einer laufenden GPT-Phase stabil.
		$itemsFinal = $baseItems;
		$now = (int) getNowAsTimestamp();
		foreach ($itemsFinal as $it) {
			$eventKey = (string) ($it['event_key'] ?? '');
			if ($eventKey === '') continue;

			$ins = array(
				'liga_id' => (string) $ligaId,
				'saison_id' => (string) $seasonId,
				'spieltag' => (string) $matchday,
				'event_key' => (string) $eventKey,
				'title' => (string) self::utf8Safe($it['title'] ?? ''),
				'excerpt' => (string) self::utf8Safe($it['excerpt'] ?? ''),
				'hero_player_picture' => (string) ($it['hero_player_picture'] ?? ''),
				'hero_team_logo' => (string) ($it['hero_team_logo'] ?? ''),
				'hero_player_name' => (string) ($it['hero_player_name'] ?? ''),
				'time_label' => (string) ($it['time_label'] ?? ''),
				'created_at' => (string) $now,
				'updated_at' => (string) $now,
			);

			$sql = 'INSERT INTO `' . self::TABLE . '`
				(liga_id,saison_id,spieltag,event_key,title,excerpt,hero_player_picture,hero_team_logo,hero_player_name,time_label,created_at,updated_at)
				VALUES ('
				. (int) $ins['liga_id'] . ',' . (int) $ins['saison_id'] . ',' . (int) $ins['spieltag'] . ','
				. '\'' . $db->connection->real_escape_string((string) $ins['event_key']) . '\''
				. ',\'' . $db->connection->real_escape_string((string) $ins['title']) . '\''
				. ',\'' . $db->connection->real_escape_string((string) $ins['excerpt']) . '\''
				. ',\'' . $db->connection->real_escape_string((string) $ins['hero_player_picture']) . '\''
				. ',\'' . $db->connection->real_escape_string((string) $ins['hero_team_logo']) . '\''
				. ',\'' . $db->connection->real_escape_string((string) $ins['hero_player_name']) . '\''
				. ',\'' . $db->connection->real_escape_string((string) $ins['time_label']) . '\''
				. ',' . (int) $ins['created_at'] . ','
				. (int) $ins['updated_at']
				. ') ON DUPLICATE KEY UPDATE '
				. 'title = VALUES(title), excerpt = VALUES(excerpt), hero_player_picture = VALUES(hero_player_picture), hero_team_logo = VALUES(hero_team_logo), hero_player_name = VALUES(hero_player_name), time_label = VALUES(time_label), updated_at = VALUES(updated_at)';

			@$db->connection->query($sql);
		}

		// 2) GPT rewrite per event item (title + excerpt).
		if ($gptEnabled && strlen($gptApiKey) > 10) {
			foreach ($itemsFinal as $idx => $it) {
				$eventKey = (string) ($it['event_key'] ?? '');
				$prompt = self::buildGptPromptForEvent(
					$db,
					array(
						'liga' => $ligaName,
						'saison' => $saisonName,
						'spieltag' => (int) $matchday,
						'event_typ' => $eventKey,
						'verein1' => (string) ($it['vars']['verein1'] ?? ''),
						'verein2' => (string) ($it['vars']['verein2'] ?? ''),
						'spieler' => (string) ($it['vars']['spieler'] ?? ''),
						'trainer' => (string) ($it['vars']['trainer'] ?? ''),
						'ergebnis' => (string) ($it['vars']['ergebnis'] ?? ''),
						'tabelle' => (string) ($it['vars']['tabelle'] ?? ''),
						'besonderheit' => (string) ($it['vars']['besonderheit'] ?? ''),
					),
					$eventKey,
					(string) ($it['title'] ?? ''),
					(string) ($it['excerpt'] ?? '')
				);

				$gen = self::generateLeagueNewsWithGpt($gptApiKey, $gptModel, $gptTemp, $prompt);
				if (is_array($gen) && isset($gen['title'], $gen['excerpt'])) {
					$itemsFinal[$idx]['title'] = (string) ($gen['title'] ?? $it['title']);
					$itemsFinal[$idx]['excerpt'] = (string) ($gen['excerpt'] ?? $it['excerpt']);
				}
			}
		}

		// 3) Nur wenn GPT tatsächlich versucht wurde: finalen Stand speichern.
		if ($gptEnabled && strlen($gptApiKey) > 10) {
			$now = (int) getNowAsTimestamp();
			foreach ($itemsFinal as $it) {
				$eventKey = (string) ($it['event_key'] ?? '');
				if ($eventKey === '') continue;

				$ins = array(
					'liga_id' => (string) $ligaId,
					'saison_id' => (string) $seasonId,
					'spieltag' => (string) $matchday,
					'event_key' => (string) $eventKey,
					'title' => (string) self::utf8Safe($it['title'] ?? ''),
					'excerpt' => (string) self::utf8Safe($it['excerpt'] ?? ''),
					'hero_player_picture' => (string) ($it['hero_player_picture'] ?? ''),
					'hero_team_logo' => (string) ($it['hero_team_logo'] ?? ''),
					'hero_player_name' => (string) ($it['hero_player_name'] ?? ''),
					'time_label' => (string) ($it['time_label'] ?? ''),
					'created_at' => (string) $now,
					'updated_at' => (string) $now,
				);

				$sql = 'INSERT INTO `' . self::TABLE . '`
					(liga_id,saison_id,spieltag,event_key,title,excerpt,hero_player_picture,hero_team_logo,hero_player_name,time_label,created_at,updated_at)
					VALUES ('
					. (int) $ins['liga_id'] . ',' . (int) $ins['saison_id'] . ',' . (int) $ins['spieltag'] . ','
					. '\'' . $db->connection->real_escape_string((string) $ins['event_key']) . '\''
					. ',\'' . $db->connection->real_escape_string((string) $ins['title']) . '\''
					. ',\'' . $db->connection->real_escape_string((string) $ins['excerpt']) . '\''
					. ',\'' . $db->connection->real_escape_string((string) $ins['hero_player_picture']) . '\''
					. ',\'' . $db->connection->real_escape_string((string) $ins['hero_team_logo']) . '\''
					. ',\'' . $db->connection->real_escape_string((string) $ins['hero_player_name']) . '\''
					. ',\'' . $db->connection->real_escape_string((string) $ins['time_label']) . '\''
					. ',' . (int) $ins['created_at'] . ','
					. (int) $ins['updated_at']
					. ') ON DUPLICATE KEY UPDATE '
					. 'title = VALUES(title), excerpt = VALUES(excerpt), hero_player_picture = VALUES(hero_player_picture), hero_team_logo = VALUES(hero_team_logo), hero_player_name = VALUES(hero_player_name), time_label = VALUES(time_label), updated_at = VALUES(updated_at)';

				@$db->connection->query($sql);
			}
		}

		// 4) Zusätzliche Aktionen PRO Event (nur bestimmte Keys, nur negativ oder spekulativ).
		//    Diese Logik läuft NICHT im UI-Reload, sondern nur beim (einmaligen) Generieren des Spieltags.
		foreach ($itemsFinal as $it) {
			$eventKey = (string) ($it['event_key'] ?? '');
			if (!in_array($eventKey, array('krise', 'trainer_unter_druck', 'spieler_im_fokus'), true)) {
				continue;
			}
			if (self::actionAlreadyDone($db, $ligaId, $seasonId, $matchday, $eventKey)) {
				continue;
			}

			$targetTeamId = 0;
			$targetPlayerName = '';
			$targetPlayerId = 0;
			$vars = isset($it['vars']) && is_array($it['vars']) ? $it['vars'] : array();
			if (isset($vars['team_id'])) $targetTeamId = (int) $vars['team_id'];
			if (isset($vars['player_id'])) $targetPlayerId = (int) $vars['player_id'];
			if (isset($vars['player_name'])) $targetPlayerName = (string) $vars['player_name'];

			$now = (int) getNowAsTimestamp();
			if ($targetTeamId > 0) {
				// Stock impacts (plausibel, nicht extrem).
				if (class_exists('StockMarketService') && StockMarketService::isFeatureEnabled()) {
					if ($eventKey === 'krise') {
						StockMarketService::applyAdminEventImpact($db, $targetTeamId, 'leaguecentral:krise', -6.5, 'System-News: Krise');
					} elseif ($eventKey === 'trainer_unter_druck') {
						StockMarketService::applyAdminEventImpact($db, $targetTeamId, 'leaguecentral:trainer_unter_druck', -4.0, 'System-News: Trainer unter Druck');
					} elseif ($eventKey === 'spieler_im_fokus') {
						// Bei Spieler-Fokus nur spekulativer Transfer-Rahmen: kleiner Hype.
						StockMarketService::applyAdminEventImpact($db, $targetTeamId, 'leaguecentral:spieler_im_fokus', +2.5, 'System-News: Transferfokus');
					}
				}

				// Forum: nur negativ oder Transfer-Spekulation via "rumor" (damit es semantisch passt).
				if (class_exists('FanForumService')) {
					if ($eventKey === 'krise') {
						$rumor = 'Krise im Verein: Der Kader wirkt zu statisch, Fans fordern Antworten. Transfergerücht: Der Verein sucht offenbar nach Verstärkungen, um die Trendwende einzuleiten.';
						FanForumService::onJournalistRumor($db, $targetTeamId, $targetTeamId, $rumor, $now);
					} elseif ($eventKey === 'trainer_unter_druck') {
						$rumor = 'Trainer unter Druck: Berater sprechen bereits über einen möglichen Kader-Umbruch. Transfergerücht: Es gibt Gerüchte über mögliche Neuzugänge, falls die nächsten Spiele nicht kippen.';
						FanForumService::onJournalistRumor($db, $targetTeamId, $targetTeamId, $rumor, $now);
					} elseif ($eventKey === 'spieler_im_fokus' && $targetPlayerName !== '') {
						$rumor = $targetPlayerName . ' steht im Fokus mehrerer Vereine. Scouts beobachten die Leistung genau – Gespräche könnten bald folgen.';
						FanForumService::onJournalistRumor($db, $targetTeamId, $targetTeamId, $rumor, $now);
					}
				}
			}

			self::markActionDone($db, $ligaId, $seasonId, $matchday, $eventKey);
		}
	}

	private static function utf8Safe($s) {
		$s = (string) $s;
		if ($s === '') return '';
		// Strip 4-byte UTF-8 chars (common cause for MySQL utf8 errors).
		$s = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', $s);
		$s = preg_replace('/\s+/', ' ', (string) $s);
		return trim((string) $s);
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private static function buildBaseNewsItems(DbConnection $db, $ligaId, array $standings, array $formRows, array $topScorers, array $topAssists, array $topKeepers, array $timeLabels) {
		$top = array_slice($standings, 0, 5);
		$flop = (count($standings) > 5) ? array_slice(array_reverse($standings), 0, 5) : array();

		// Helper to get team logo/picture.
		$teamLogoByTeam = function (array $teamRow) {
			return (string) ($teamRow['bild'] ?? $teamRow['logo'] ?? '');
		};

		$playerNameFromRow = function (array $p) {
			$pseudo = trim((string) ($p['kunstname'] ?? ''));
			if ($pseudo !== '') return $pseudo;
			$fn = trim((string) ($p['vorname'] ?? ''));
			$ln = trim((string) ($p['nachname'] ?? ''));
			return trim($fn . ' ' . $ln);
		};

		$pickHeroForTeam = function ($teamId) use ($db, $playerNameFromRow) {
			return self::pickBestPlayerForTeam($db, (int) $teamId, $playerNameFromRow);
		};

		// Title race
		$team1 = isset($top[0]) ? $top[0] : null;
		$team2 = isset($top[1]) ? $top[1] : $team1;
		$hero1 = ($team1 && (int) ($team1['id'] ?? 0) > 0) ? $pickHeroForTeam($team1['id']) : null;
		$p1 = (int) ($team1['sa_punkte'] ?? 0);
		$p2 = (int) ($team2['sa_punkte'] ?? 0);
		$diff = abs($p1 - $p2);

		$tabelleShort = self::buildTableShortString($standings);

		$items = array();
		$items[] = array(
			'event_key' => 'titelkampf',
			'title' => 'Titelrennen spitzt sich zu',
			'excerpt' => 'In dieser Saison bleibt die Spitze heiß: ' . ($team1['name'] ?? 'Team') . ' und ' . ($team2['name'] ?? 'Team') . ' trennen nur wenige Punkte. Die nächsten Wochen entscheiden darüber, wer den Ton angibt.',
			'time_label' => (string) ($timeLabels[0] ?? ''),
			'hero_player_picture' => (string) ($hero1['picture'] ?? ''),
			'hero_team_logo' => (string) $teamLogoByTeam($team1 ?? array()),
			'hero_player_name' => (string) ($hero1['display_name'] ?? ''),
			'vars' => array(
				'verein1' => (string) ($team1['name'] ?? ''),
				'verein2' => (string) ($team2['name'] ?? ''),
				'spieler' => (string) ($hero1['display_name'] ?? ''),
				'trainer' => '',
				'ergebnis' => '',
				'tabelle' => $tabelleShort,
				'besonderheit' => 'Punkteabstand: ' . $diff,
			),
		);

		// Spieltag recap (based on top teams + biggest match of this matchday is handled later via GPT vars; here we provide context)
		$teamA = isset($top[2]) ? $top[2] : (isset($top[0]) ? $top[0] : $team1);
		$teamB = isset($top[3]) ? $top[3] : (isset($top[1]) ? $top[1] : $teamA);
		$hero2 = ($teamA && (int) ($teamA['id'] ?? 0) > 0) ? $pickHeroForTeam($teamA['id']) : null;

		$items[] = array(
			'event_key' => 'spieltag_zusammenfassung',
			'title' => 'Spieltag: Spannung bis zur letzten Minute',
			'excerpt' => 'Der Spieltag hinterlässt Spuren: ' . ($teamA['name'] ?? 'Team') . ' setzte ein Zeichen, während ' . ($teamB['name'] ?? 'Team') . ' mit knappen Momenten dagegenhielt. In der Tabelle verschiebt sich mehr als nur das Gefühl – konkrete Abstände bleiben sichtbar.',
			'time_label' => (string) ($timeLabels[1] ?? ''),
			'hero_player_picture' => (string) ($hero2['picture'] ?? ''),
			'hero_team_logo' => (string) $teamLogoByTeam($teamA ?? array()),
			'hero_player_name' => (string) ($hero2['display_name'] ?? ''),
			'vars' => array(
				'verein1' => (string) ($teamA['name'] ?? ''),
				'verein2' => (string) ($teamB['name'] ?? ''),
				'spieler' => (string) ($hero2['display_name'] ?? ''),
				'trainer' => '',
				'ergebnis' => '',
				'tabelle' => $tabelleShort,
				'besonderheit' => 'Spannung in den Schlüsselduellen.',
			),
		);

		// Krise
		$crisisTeam = isset($flop[0]) ? $flop[0] : (isset($standings[count($standings) - 1]) ? $standings[count($standings) - 1] : null);
		$crisisTeamId = $crisisTeam ? (int) ($crisisTeam['id'] ?? $crisisTeam['team_id'] ?? 0) : 0;
		$hero3 = ($crisisTeam && (int) ($crisisTeam['id'] ?? 0) > 0) ? $pickHeroForTeam($crisisTeam['id']) : null;
		$items[] = array(
			'event_key' => 'krise',
			'title' => 'Krisenstimmung im Abstiegskampf',
			'excerpt' => 'Die letzten Leistungen wirken angespannt: ' . ($crisisTeam['name'] ?? 'Team') . ' steht unter Druck, weil der Rhythmus fehlt und die direkten Duelle immer näher rücken. Die Erwartungen der Fans werden lauter – und das macht den nächsten Spieltag richtungsweisend.',
			'time_label' => (string) ($timeLabels[2] ?? ''),
			'hero_player_picture' => (string) ($hero3['picture'] ?? ''),
			'hero_team_logo' => (string) $teamLogoByTeam($crisisTeam ?? array()),
			'hero_player_name' => (string) ($hero3['display_name'] ?? ''),
			'vars' => array(
				'verein1' => (string) ($crisisTeam['name'] ?? ''),
				'verein2' => (string) ($crisisTeam['name'] ?? ''),
				'team_id' => $crisisTeamId,
				'spieler' => (string) ($hero3['display_name'] ?? ''),
				'player_id' => (int) ($hero3['player_id'] ?? 0),
				'player_name' => (string) ($hero3['display_name'] ?? ''),
				'trainer' => '',
				'ergebnis' => '',
				'tabelle' => $tabelleShort,
				'besonderheit' => 'Abstand zur Sicherheit ist klein.',
			),
		);

		// Trainer under pressure
		$trainerTeam = isset($flop[1]) ? $flop[1] : $crisisTeam;
		$trainerTeamId = $trainerTeam ? (int) ($trainerTeam['id'] ?? $trainerTeam['team_id'] ?? 0) : 0;
		$hero4 = ($trainerTeam && (int) ($trainerTeam['id'] ?? 0) > 0) ? $pickHeroForTeam($trainerTeam['id']) : $hero3;
		$trainerLabel = ($trainerTeam && (int) ($trainerTeam['id'] ?? 0) > 0) ? self::getTrainerLabel($db, (int) $trainerTeam['id']) : '';
		$items[] = array(
			'event_key' => 'trainer_unter_druck',
			'title' => 'Trainer und Druck: Jetzt zählt die Reaktion',
			'excerpt' => 'Die Situation wird spürbar: ' . ($trainerTeam['name'] ?? 'Team') . ' braucht Stabilität, doch die letzten Ergebnisse bleiben widersprüchlich. Medien und Fans fragen nach Klarheit – und der Trainer wird an der nächsten Linie gemessen.',
			'time_label' => (string) ($timeLabels[3] ?? ''),
			'hero_player_picture' => (string) ($hero4['picture'] ?? ''),
			'hero_team_logo' => (string) $teamLogoByTeam($trainerTeam ?? array()),
			'hero_player_name' => (string) ($hero4['display_name'] ?? ''),
			'vars' => array(
				'verein1' => (string) ($trainerTeam['name'] ?? ''),
				'verein2' => (string) ($trainerTeam['name'] ?? ''),
				'team_id' => $trainerTeamId,
				'spieler' => (string) ($hero4['display_name'] ?? ''),
				'player_id' => (int) ($hero4['player_id'] ?? 0),
				'player_name' => (string) ($hero4['display_name'] ?? ''),
				'trainer' => (string) $trainerLabel,
				'ergebnis' => '',
				'tabelle' => $tabelleShort,
				'besonderheit' => 'Serie ohne klare Trendwende.',
			),
		);

		// Überraschungsteam
		$surpriseTeam = isset($formRows[0]) ? $formRows[0] : (isset($top[4]) ? $top[4] : null);
		$surpriseRow = $surpriseTeam;
		$surpriseTeamId = isset($surpriseRow['team_id']) ? (int) $surpriseRow['team_id'] : (int) ($surpriseRow['id'] ?? 0);
		$hero5 = ($surpriseTeamId > 0) ? $pickHeroForTeam($surpriseTeamId) : null;
		$items[] = array(
			'event_key' => 'ueberraschungsteam',
			'title' => 'Überraschungsteam setzt Zeichen',
			'excerpt' => 'Mit einer starken Phase sorgt ' . ($surpriseRow['team_name'] ?? ($surpriseRow['name'] ?? 'Team')) . ' für positive Reaktionen. Der Rhythmus passt, die gefährlichen Aktionen häufen sich – und genau jetzt kann das Team die nächsten Schritte gehen.',
			'time_label' => (string) ($timeLabels[4] ?? ''),
			'hero_player_picture' => (string) ($hero5['picture'] ?? ''),
			'hero_team_logo' => (string) ($surpriseRow['team_logo'] ?? $teamLogoByTeam($surpriseRow ?? array())),
			'hero_player_name' => (string) ($hero5['display_name'] ?? ''),
			'vars' => array(
				'verein1' => (string) ($surpriseRow['team_name'] ?? ($surpriseRow['name'] ?? '')),
				'verein2' => (string) ($surpriseRow['team_name'] ?? ($surpriseRow['name'] ?? '')),
				'spieler' => (string) ($hero5['display_name'] ?? ''),
				'trainer' => '',
				'ergebnis' => '',
				'tabelle' => $tabelleShort,
				'besonderheit' => 'Entwicklung über die letzten Spiele sichtbar.',
			),
		);

		// Spieler im Fokus
		$focus = isset($topScorers[0]) ? $topScorers[0] : (isset($topAssists[0]) ? $topAssists[0] : null);
		$hero6 = null;
		$focusTeamId = ($focus && isset($focus['team_id'])) ? (int) $focus['team_id'] : 0;
		if ($focusTeamId > 0) {
			$hero6 = $pickHeroForTeam($focusTeamId);
		}
		$items[] = array(
			'event_key' => 'spieler_im_fokus',
			'title' => 'Spieler im Fokus: Einfluss in engen Momenten',
			'excerpt' => 'Ein Spieler sticht heraus: ' . (string) ($focus['display_name'] ?? ($hero6['display_name'] ?? 'Star')) . '. Sein Einfluss zeigt sich in entscheidenden Situationen – und die Diskussion dreht sich genau darum: Einsatz, Timing und Wirkung im System.',
			'time_label' => (string) ($timeLabels[5] ?? ''),
			'hero_player_picture' => (string) ($focus['picture'] ?? ($hero6['picture'] ?? '')),
			'hero_team_logo' => (string) ($focus['team_logo'] ?? ''),
			'hero_player_name' => (string) ((string) ($focus['display_name'] ?? ($hero6['display_name'] ?? ''))),
			'vars' => array(
				'verein1' => (string) ($focus['team_name'] ?? ''),
				'verein2' => (string) ($focus['team_name'] ?? ''),
				'team_id' => $focusTeamId,
				'spieler' => (string) ($focus['display_name'] ?? ''),
				'player_id' => (int) ($focus['player_id'] ?? 0),
				'player_name' => (string) ($focus['display_name'] ?? ''),
				'trainer' => '',
				'ergebnis' => '',
				'tabelle' => $tabelleShort,
				'besonderheit' => 'Top-Leistung im Ligageschehen.',
			),
		);

		// Ensure 6 items.
		return array_values(array_slice($items, 0, 6));
	}

	private static function buildTableShortString(array $standings) {
		$out = array();
		for ($i = 0; $i < min(5, count($standings)); $i++) {
			$r = $standings[$i];
			$rank = (int) ($r['rank'] ?? ($i + 1));
			$out[] = $rank . '. ' . (string) ($r['name'] ?? '') . ' (' . (int) ($r['sa_punkte'] ?? 0) . ' P)';
		}
		if (count($out)) {
			return implode(' | ', $out);
		}
		return '';
	}

	private static function buildGptPromptForEvent(DbConnection $db, array $vars, $eventKey, $baseTitle, $baseExcerpt) {
		$liga = (string) ($vars['liga'] ?? '');
		$saison = (string) ($vars['saison'] ?? '');
		$spieltag = (int) ($vars['spieltag'] ?? 0);
		$eventTyp = (string) ($vars['event_typ'] ?? '');
		$verein1 = (string) ($vars['verein1'] ?? '');
		$verein2 = (string) ($vars['verein2'] ?? '');
		$spieler = (string) ($vars['spieler'] ?? '');
		$trainer = (string) ($vars['trainer'] ?? '');
		$ergebnis = (string) ($vars['ergebnis'] ?? '');
		$tabelle = (string) ($vars['tabelle'] ?? '');
		$besonderheit = (string) ($vars['besonderheit'] ?? '');

		$master = "Erstelle eine realistische Fußball-Liga-News.\n\n"
			. "Kontext:\n"
			. "Liga: {$liga}\n"
			. "Saison: {$saison}\n"
			. "Spieltag: {$spieltag}\n"
			. "Event: {$eventTyp}\n"
			. "Beteiligte Vereine: {$verein1}, {$verein2}\n"
			. "Optional: Spieler: {$spieler}, Trainer: {$trainer}, Ergebnis: {$ergebnis}, Tabelle: {$tabelle}, Besonderheit: {$besonderheit}\n\n"
			. "Anforderungen:\n"
			. "- 3–6 Sätze\n"
			. "- realistisch wie ein Sportartikel\n"
			. "- emotional leicht, aber glaubwürdig\n"
			. "- keine Übertreibung\n"
			. "- klare Struktur (Einleitung → Kern → Bedeutung)\n\n"
			. "Stil:\n"
			. "- Sportjournalismus (kicker, Sky, DAZN)\n"
			. "- sachlich mit leichtem Drama\n\n"
			. "Gib nur den fertigen Text aus.\n";

		$spec = '';
		switch ((string) $eventKey) {
			case 'spieltag_zusammenfassung':
				$spec = "⚽ SPIELTAG-ZUSAMMENFASSUNG\n\n"
					. "Erstelle eine Zusammenfassung des Spieltags in der {$liga}.\n\n"
					. "Spieltag: {$spieltag}\n\n"
					. "Topspiel: {$verein1} vs {$verein2}" . ($ergebnis !== '' ? " ({$ergebnis})" : "") . "\n"
					. "Tabellenveränderung: {$tabelle}\n\n"
					. "Anforderungen:\n"
					. "- Fokus auf wichtigste Spiele\n"
					. "- Spannung + Übersicht\n"
					. "- 4–6 Sätze\n";
				break;
			case 'titelkampf':
				$spec = "🏆 TITELKAMPF / MEISTERSCHAFT\n\n"
					. "Erstelle eine Liga-News zum Titelrennen in der {$liga}.\n\n"
					. "Tabellenführer: {$verein1}\n"
					. "Verfolger: {$verein2}\n"
					. "Punkteabstand: {$besonderheit}\n"
					. "Restspiele: (aus Tabellenlage abgeleitet)\n\n"
					. "Anforderungen:\n"
					. "- Spannung aufbauen\n"
					. "- Druck auf Teams darstellen\n"
					. "- 3–5 Sätze\n";
				break;
			case 'krise':
				$spec = "📉 KRISE EINES TEAMS\n\n"
					. "Erstelle eine kritische News über die aktuelle Form von {$verein1}.\n\n"
					. "Letzte Spiele (Trend): {$besonderheit}\n"
					. "Tabellenplatz/Umfeld: {$tabelle}\n"
					. "Erwartung/Ziel: {$verein2}\n\n"
					. "Anforderungen:\n"
					. "- kritisch, aber realistisch\n"
					. "- Fans/Medien erwähnen\n"
					. "- 3–5 Sätze\n";
				break;
			case 'trainer_unter_druck':
				$spec = "💣 TRAINER UNTER DRUCK\n\n"
					. "Erstelle eine News über einen Trainer unter Druck.\n\n"
					. "Trainer: {$trainer}\n"
					. "Verein: {$verein1}\n"
					. "Ergebnisse/Serie: {$besonderheit}\n\n"
					. "Anforderungen:\n"
					. "- Gerüchte andeuten\n"
					. "- mögliche Entlassung erwähnen\n"
					. "- 3–5 Sätze\n";
				break;
			case 'ueberraschungsteam':
				$spec = "🔥 ÜBERRASCHUNGSTEAM\n\n"
					. "Erstelle eine News über ein überraschend starkes Team.\n\n"
					. "Verein: {$verein1}\n"
					. "Tabellenplatz: {$tabelle}\n"
					. "Vorhersage Saisonstart: {$besonderheit}\n\n"
					. "Anforderungen:\n"
					. "- positiv überrascht\n"
					. "- Entwicklung erklären\n"
					. "- 3–5 Sätze\n";
				break;
			case 'spieler_im_fokus':
			default:
				$spec = "⚡ SPIELER IM FOKUS\n\n"
					. "Erstelle eine News über einen Spieler im Fokus.\n\n"
					. "Spieler: {$spieler}\n"
					. "Leistung: {$besonderheit}\n"
					. "Besonderheit/Rekord: {$tabelle}\n\n"
					. "Anforderungen:\n"
					. "- Leistung hervorheben\n"
					. "- Bedeutung für Team\n"
					. "- 3–4 Sätze\n";
				break;
		}

		// Ask for title + excerpt JSON.
		$hint = "\n---\n"
			. "Zusätzlich:\n"
			. "- Formuliere einen passenden deutschen Titel (kurz, presse-artig).\n"
			. "- Der 'excerpt' ist der fertige Text (3–6 Sätze) im Stil oben.\n\n"
			. "Antworte ausschließlich als JSON:\n"
			. "{\"title\":\"...\",\"excerpt\":\"...\"}\n"
			. "Keine Markdown-Ausgabe. Keine zusätzlichen Keys.\n";

		$base = "\n---\n"
			. "Beispiel-Entwurf (kann als Referenz genutzt werden):\n"
			. "Titel (Entwurf): {$baseTitle}\n"
			. "Excerpt (Entwurf): {$baseExcerpt}\n";

		return $master . "\n" . $spec . $base . "\n" . $hint;
	}

	private static function generateLeagueNewsWithGpt($apiKey, $model, $temperature, $prompt) {
		if (!function_exists('curl_init')) {
			return null;
		}
		$payload = array(
			'model' => $model,
			'messages' => array(
				array('role' => 'system', 'content' => 'Du generierst realistische Fußball-Liga-News für ein Managerspiel. Antworte ausschließlich als JSON.'),
				array('role' => 'user', 'content' => $prompt),
			),
			'temperature' => (float) $temperature,
		);

		$ch = curl_init('https://api.openai.com/v1/chat/completions');
		if (!$ch) return null;
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_POST, true);
		curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/json', 'Authorization: Bearer ' . $apiKey));
		curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
		curl_setopt($ch, CURLOPT_TIMEOUT, 30);
		$raw = curl_exec($ch);
		$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);
		if ($code < 200 || $code >= 300 || !is_string($raw) || $raw === '') {
			return null;
		}

		$data = json_decode($raw, true);
		if (!is_array($data)) return null;
		$content = trim((string) (($data['choices'][0]['message']['content'] ?? '')));
		if ($content === '') return null;

		$obj = json_decode($content, true);
		if (!is_array($obj)) return null;

		$title = isset($obj['title']) ? trim((string) $obj['title']) : '';
		$excerpt = isset($obj['excerpt']) ? trim((string) $obj['excerpt']) : '';
		if ($title === '' || $excerpt === '') return null;

		return array('title' => $title, 'excerpt' => $excerpt);
	}

	// -------- Deterministische Daten-Bausteine (für Basis & Hero) --------

	private static function getStandings(DbConnection $db, $leagueId) {
		$leagueId = (int) $leagueId;
		if ($leagueId < 1) return array();
		$rows = array();
		$r = $db->querySelect(
			'id,name,bild,sa_spiele,sa_siege,sa_unentschieden,sa_niederlagen,sa_tore,sa_gegentore,sa_punkte',
			'verein',
			"liga_id = %d AND status = '1' AND nationalteam = '0' ORDER BY sa_punkte DESC, (sa_tore-sa_gegentore) DESC, sa_tore DESC, name ASC",
			$leagueId,
			0
		);
		$rank = 1;
		while ($row = $r->fetch_array()) {
			$row['rank'] = $rank++;
			$row['goal_diff'] = ((int) ($row['sa_tore'] ?? 0)) - ((int) ($row['sa_gegentore'] ?? 0));
			$rows[] = $row;
		}
		$r->free();
		return $rows;
	}

	private static function getFormRows(DbConnection $db, $leagueId, $seasonId, $window) {
		$leagueId = (int) $leagueId;
		$seasonId = (int) $seasonId;
		$window = max(3, min(8, (int) $window));
		if ($leagueId < 1 || $seasonId < 1) return array();

		$teams = array();
		$r = $db->querySelect('id,name,bild', 'verein', "liga_id = %d AND status = '1' AND nationalteam = '0'", $leagueId, 0);
		while ($row = $r->fetch_array()) {
			$teams[(int) $row['id']] = array(
				'team_id' => (int) $row['id'],
				'team_name' => (string) ($row['name'] ?? ''),
				'team_logo' => (string) ($row['bild'] ?? ''),
				'points' => 0,
				'goals_for' => 0,
				'goals_against' => 0,
				'results' => array(),
			);
		}
		$r->free();
		if (!count($teams)) return array();

		$sql = "SELECT id, home_verein, gast_verein, home_tore, gast_tore
			FROM spiel
			WHERE saison_id = " . $seasonId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1'
			ORDER BY spieltag DESC, id DESC";
		$res = @$db->connection->query($sql);
		if ($res) {
			while ($m = $res->fetch_assoc()) {
				$hid = (int) ($m['home_verein'] ?? 0);
				$gid = (int) ($m['gast_verein'] ?? 0);
				if (!isset($teams[$hid]) || !isset($teams[$gid])) continue;
				$ht = (int) ($m['home_tore'] ?? 0);
				$gt = (int) ($m['gast_tore'] ?? 0);

				self::pushFormMatch($teams[$hid], $window, $ht, $gt);
				self::pushFormMatch($teams[$gid], $window, $gt, $ht);
			}
			$res->free();
		}

		$out = array_values($teams);
		usort($out, function($a, $b) {
			if ((int) $a['points'] !== (int) $b['points']) {
				return ((int) $a['points'] > (int) $b['points']) ? -1 : 1;
			}
			$ad = ((int) $a['goals_for']) - ((int) $a['goals_against']);
			$bd = ((int) $b['goals_for']) - ((int) $b['goals_against']);
			if ($ad !== $bd) return ($ad > $bd) ? -1 : 1;
			return strcmp((string) ($a['team_name'] ?? ''), (string) ($b['team_name'] ?? ''));
		});
		return $out;
	}

	private static function pushFormMatch(array &$teamRow, $window, $gf, $ga) {
		if (count($teamRow['results']) >= (int) $window) return;
		$gf = (int) $gf;
		$ga = (int) $ga;
		$teamRow['goals_for'] += $gf;
		$teamRow['goals_against'] += $ga;
		if ($gf > $ga) { $teamRow['points'] += 3; $teamRow['results'][] = 'W'; }
		elseif ($gf === $ga) { $teamRow['points'] += 1; $teamRow['results'][] = 'D'; }
		else { $teamRow['results'][] = 'L'; }
	}

	private static function getTopScorers(DbConnection $db, $leagueId, $limit) {
		$leagueId = (int) $leagueId;
		$limit = max(1, min(50, (int) $limit));
		if ($leagueId < 1) return array();

		$sql = "SELECT P.id AS player_id, P.vorname, P.nachname, P.kunstname, P.picture,
				V.id AS team_id, V.name AS team_name, V.bild AS team_logo,
				P.st_tore AS goals,
				P.st_assists AS assists
			FROM spieler P
			INNER JOIN verein V ON V.id = P.verein_id
			WHERE V.liga_id = " . $leagueId . " AND V.status = '1' AND V.nationalteam = '0'
				AND P.status = '1'
			ORDER BY P.st_tore DESC, P.st_assists DESC, P.id ASC
			LIMIT " . $limit;
		$res = @$db->connection->query($sql);
		$out = array();
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$out[] = self::normalizePlayerRow($row);
			}
			$res->free();
		}
		return $out;
	}

	private static function getTopAssists(DbConnection $db, $leagueId, $limit) {
		$leagueId = (int) $leagueId;
		$limit = max(1, min(50, (int) $limit));
		if ($leagueId < 1) return array();

		$sql = "SELECT P.id AS player_id, P.vorname, P.nachname, P.kunstname, P.picture,
				V.id AS team_id, V.name AS team_name, V.bild AS team_logo,
				P.st_assists AS assists,
				P.st_tore AS goals
			FROM spieler P
			INNER JOIN verein V ON V.id = P.verein_id
			WHERE V.liga_id = " . $leagueId . " AND V.status = '1' AND V.nationalteam = '0'
				AND P.status = '1'
			ORDER BY P.st_assists DESC, P.st_tore DESC, P.id ASC
			LIMIT " . $limit;
		$res = @$db->connection->query($sql);
		$out = array();
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$out[] = self::normalizePlayerRow($row);
			}
			$res->free();
		}
		return $out;
	}

	private static function getTopKeepers(DbConnection $db, $leagueId, $seasonId, $limit) {
		$leagueId = (int) $leagueId;
		$seasonId = (int) $seasonId;
		$limit = max(1, min(50, (int) $limit));
		if ($leagueId < 1 || $seasonId < 1) return array();

		$sql = "SELECT
				P.id AS player_id,
				P.vorname,
				P.nachname,
				P.kunstname,
				P.picture,
				V.name AS team_name,
				V.bild AS team_logo,
				AVG(CASE WHEN B.note > 0 THEN B.note ELSE NULL END) AS grade_avg,
				SUM(CASE WHEN IF(B.team_id = M.home_verein, M.gast_tore, M.home_tore) = 0 THEN 1 ELSE 0 END) AS clean_sheets,
				COUNT(*) AS matches
			FROM spiel_berechnung B
			INNER JOIN spiel M ON M.id = B.spiel_id
			INNER JOIN spieler P ON P.id = B.spieler_id
			INNER JOIN verein V ON V.id = B.team_id
			WHERE M.saison_id = " . $seasonId . "
				AND M.spieltyp = 'Ligaspiel'
				AND M.berechnet = '1'
				AND B.position_main = 'T'
				AND B.minuten_gespielt > 0
				AND V.liga_id = " . $leagueId . "
			GROUP BY P.id, P.vorname, P.nachname, P.kunstname, P.picture, V.name, V.bild
			HAVING matches >= 3
			ORDER BY grade_avg ASC, clean_sheets DESC, matches DESC
			LIMIT " . $limit;
		$res = @$db->connection->query($sql);
		$out = array();
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$row = self::normalizePlayerRow($row);
				$out[] = $row;
			}
			$res->free();
		}
		return $out;
	}

	private static function normalizePlayerRow(array $row) {
		$row['display_name'] = self::playerDisplayNameFromRow($row);
		// unify to UI fields
		$row['goals'] = (int) ($row['goals'] ?? ($row['st_tore'] ?? 0));
		$row['assists'] = (int) ($row['assists'] ?? ($row['st_assists'] ?? 0));
		$row['picture'] = (string) ($row['picture'] ?? '');
		$row['team_id'] = (int) ($row['team_id'] ?? ($row['verein_id'] ?? 0));
		$row['team_logo'] = (string) ($row['team_logo'] ?? '');
		$row['team_name'] = (string) ($row['team_name'] ?? '');
		return $row;
	}

	private static function playerDisplayNameFromRow(array $p) {
		$pseudo = trim((string) ($p['kunstname'] ?? ''));
		if ($pseudo !== '') return $pseudo;
		$fn = trim((string) ($p['vorname'] ?? ''));
		$ln = trim((string) ($p['nachname'] ?? ''));
		return trim($fn . ' ' . $ln);
	}

	/**
	 * @return array{player_id:int,picture:string,display_name:string}|null
	 */
	private static function pickBestPlayerForTeam(DbConnection $db, $teamId, ?callable $playerNameCb = null) {
		$teamId = (int) $teamId;
		if ($teamId < 1) return null;

		$sql = "SELECT
				P.id,
				P.vorname,
				P.nachname,
				P.kunstname,
				P.picture,
				P.w_staerke,
				P.st_tore,
				P.st_assists
			FROM spieler P
			WHERE P.verein_id = " . $teamId . " AND P.status = '1'
			ORDER BY P.w_staerke DESC, P.st_tore DESC, P.st_assists DESC, P.id ASC
			LIMIT 1";
		$res = @$db->connection->query($sql);
		if (!$res) return null;
		$row = $res->fetch_assoc();
		$res->free();
		if (!$row) return null;

		$display = $playerNameCb ? (string) call_user_func($playerNameCb, $row) : self::playerDisplayNameFromRow($row);
		return array(
			'player_id' => (int) ($row['id'] ?? 0),
			'picture' => (string) ($row['picture'] ?? ''),
			'display_name' => $display,
		);
	}

	private static function getTrainerLabel(DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) return '';
		$sql = "SELECT U.nick, U.name FROM verein V LEFT JOIN user U ON V.user_id = U.id WHERE V.id = " . $teamId . " LIMIT 1";
		$res = @$db->connection->query($sql);
		if (!$res) return '';
		$row = $res->fetch_assoc();
		$res->free();
		if (!$row) return '';
		$name = trim((string) ($row['name'] ?? ''));
		$nick = trim((string) ($row['nick'] ?? ''));
		if ($name !== '') return $name;
		if ($nick !== '') return $nick;
		return '';
	}
}

?>
