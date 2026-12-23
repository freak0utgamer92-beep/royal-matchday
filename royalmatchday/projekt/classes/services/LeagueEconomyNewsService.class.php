<?php
/**
 * System-generierte "Wirtschafts-News / Highlight" für den Tab "Wirtschaft & TV".
 *
 * Ziel:
 *  - Pro Liga+Saison+Spieltag (Trigger-Moment) genau 1x generieren (idempotent).
 *  - Beim Reload: Anzeige bleibt stabil (kein Reroll).
 *  - Text kommt aus festen Vorlagen (Fallback ohne GPT möglich).
 */
class LeagueEconomyNewsService {
	const TABLE = 'league_economy_news';

	private static function eventTemplates() {
		// Templates exakt aus der Benutzer-Vorgabe (Platzhalter bleiben drin).
		return array(
			// tv_deal -> TV-VERTRAG
			'tv_deal' => array(
				'title' => '💰 Mega-Deal: Liga sichert sich neuen TV-Vertrag',
				'text' => 'Die {liga} hat einen neuen TV-Vertrag abgeschlossen, der der Liga in den kommenden Jahren erhebliche Mehreinnahmen sichern soll. Insgesamt sollen rund {betrag} Euro verteilt werden, was vor allem den kleineren Vereinen zugutekommen dürfte. Experten erwarten, dass sich die finanzielle Stabilität der Liga deutlich verbessert. Auch international könnte die Wettbewerbsfähigkeit dadurch steigen.',
				'mood_class' => 'lc-fin-pos',
				'badge' => 'OK',
			),
		);
	}

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (!$db || !isset($db->connection)) return;

		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::TABLE . '` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`liga_id` int(10) NOT NULL,
				`saison_id` int(10) NOT NULL,
				`spieltag` smallint(6) NOT NULL,
				`event_key` varchar(64) NOT NULL,
				`title` varchar(255) NOT NULL,
				`text` text NOT NULL,
				`badge` varchar(64) NOT NULL DEFAULT \'\',
				`mood_class` varchar(64) NOT NULL DEFAULT \'lc-fin-pos\',
				`created_at` int(11) NOT NULL,
				`updated_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uq_econ_md` (`liga_id`,`saison_id`,`spieltag`),
				KEY `idx_econ_latest` (`liga_id`,`saison_id`,`spieltag`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
		);
	}

	private static function seedInt($ligaId, $seasonId, $matchday) {
		$key = (string) ((int) $ligaId) . '|' . (string) ((int) $seasonId) . '|' . (string) ((int) $matchday);
		return (int) (abs(crc32($key)) % 2147483647);
	}

	private static function shouldTrigger($seed, array $base) {
		// Trigger-Frequenz: nicht jeden Spieltag. Stabil deterministisch.
		// Dazu Signale: "negativ" Events etwas häufiger, wenn die finanzielle Schieflage sichtbar ist.
		$topAmount = (int) ($base['topAmount'] ?? 0);
		$bottomAmount = (int) ($base['bottomAmount'] ?? 0);

		$isFinanciallyTense = false;
		if ($topAmount > 0) {
			$ratio = $bottomAmount * 1.0 / $topAmount;
			$isFinanciallyTense = ($ratio < 0.65);
		} else {
			$isFinanciallyTense = ($bottomAmount > 0);
		}

		$chance = $isFinanciallyTense ? 42 : 28; // Prozent
		return (($seed % 100) < $chance);
	}

	private static function renderTemplate($tpl, array $vars) {
		$title = (string) ($tpl['title'] ?? '');
		$text = (string) ($tpl['text'] ?? '');

		foreach ($vars as $k => $v) {
			$title = str_replace('{' . $k . '}', (string) $v, $title);
			$text = str_replace('{' . $k . '}', (string) $v, $text);
		}
		return array($title, $text);
	}

	private static function detectMoodForEvent($eventKey, array $tpl) {
		// Die Templates enthalten mood_class/badge als Quelle.
		$mood = (string) ($tpl['mood_class'] ?? 'lc-fin-pos');
		$badge = (string) ($tpl['badge'] ?? '');
		return array($mood, $badge);
	}

	/**
	 * Liefert das zuletzt generierte (<= matchday). Generiert ggf. neu, aber nur wenn Trigger "ausgelöst" wurde.
	 *
	 * @return array{event_key:string,title:string,text:string,mood_class:string,badge:string,spieltag:int}
	 */
	public static function getEconomyHighlightForMatchday(
		DbConnection $db,
		$ligaId,
		$saisonId,
		$matchday,
		array $baseVars,
		$leagueName
	) {
		$ligaId = (int) $ligaId;
		$saisonId = (int) $saisonId;
		// $matchday wird inhaltlich ignoriert (TV-News soll nicht bei jedem Reload "wandern").
		$matchday = (int) $matchday;

		if ($ligaId < 1 || $saisonId < 1 || $matchday < 0) {
			return array();
		}

		self::ensureSchema($db);

		// TV-only: wir erzeugen genau 1x (pro Liga+Saison) einen Eintrag auf spieltag=1.
		$spieltag = 1;
		$exists = @$db->connection->query(
			'SELECT * FROM `' . self::TABLE . '`
				WHERE liga_id=' . (int) $ligaId . ' AND saison_id=' . (int) $saisonId . ' AND spieltag=' . (int) $spieltag . '
				LIMIT 1'
		);
		$row = $exists ? $exists->fetch_assoc() : null;
		if ($exists) $exists->free();
		if ($row) {
			return array(
				'event_key' => (string) ($row['event_key'] ?? ''),
				'title' => (string) ($row['title'] ?? ''),
				'text' => (string) ($row['text'] ?? ''),
				'mood_class' => (string) ($row['mood_class'] ?? 'lc-fin-pos'),
				'badge' => (string) ($row['badge'] ?? ''),
				'spieltag' => (int) ($row['spieltag'] ?? $spieltag),
			);
		}

		// Trigger: nur wenn ein TV-Vertrag für diese Saison+Land existiert.
		$countryCode = strtoupper((string) ($baseVars['country_code'] ?? ''));
		$seasonName = (string) ($baseVars['season_name'] ?? '');
		$contractAnnual = (int) ($baseVars['contractAnnual'] ?? 0);

		if ($countryCode === '' || $seasonName === '' || $contractAnnual < 1) {
			return array();
		}

		$tvContractExists = false;
		try {
			$tvSql = 'SELECT id FROM `' . 'tv_country_contract' . '`
				WHERE country_code = \'' . $db->connection->real_escape_string($countryCode) . '\'
				  AND start_season_name = \'' . $db->connection->real_escape_string($seasonName) . '\'
				  AND annual_value > 0
				LIMIT 1';
			$resTv = @$db->connection->query($tvSql);
			$tvRow = $resTv ? $resTv->fetch_assoc() : null;
			if ($resTv) $resTv->free();
			$tvContractExists = (bool) $tvRow;
		} catch (Exception $e) {
			$tvContractExists = false;
		}

		if (!$tvContractExists) {
			return array();
		}

		$templates = self::eventTemplates();
		$tpl = $templates['tv_deal'] ?? null;
		if (!$tpl) return array();

		$leagueName = (string) $leagueName;
		$betrag = (string) number_format($contractAnnual, 0, ',', '.');
		$vars = array('liga' => $leagueName, 'betrag' => $betrag);

		list($title, $text) = self::renderTemplate($tpl, $vars);
		$moodClass = (string) ($tpl['mood_class'] ?? 'lc-fin-pos');
		$badge = (string) ($tpl['badge'] ?? '');
		$eventKey = 'tv_rights_contract';

		$now = (int) getNowAsTimestamp();
		$evEsc = $db->connection->real_escape_string($eventKey);
		$titleEsc = $db->connection->real_escape_string($title);
		$textEsc = $db->connection->real_escape_string($text);
		$badgeEsc = $db->connection->real_escape_string($badge);
		$moodEsc = $db->connection->real_escape_string($moodClass);

		@$db->connection->query(
			'INSERT INTO `' . self::TABLE . '`
				(liga_id,saison_id,spieltag,event_key,title,text,badge,mood_class,created_at,updated_at)
			 VALUES (
				' . (int) $ligaId . ',
				' . (int) $saisonId . ',
				' . (int) $spieltag . ',
				\'' . $evEsc . '\',
				\'' . $titleEsc . '\',
				\'' . $textEsc . '\',
				\'' . $badgeEsc . '\',
				\'' . $moodEsc . '\',
				' . (int) $now . ',
				0
			)
			ON DUPLICATE KEY UPDATE title=VALUES(title), text=VALUES(text), event_key=VALUES(event_key), badge=VALUES(badge), mood_class=VALUES(mood_class), updated_at=' . (int) $now
		);

		return array(
			'event_key' => (string) $eventKey,
			'title' => (string) $title,
			'text' => (string) $text,
			'mood_class' => (string) $moodClass,
			'badge' => (string) $badge,
			'spieltag' => (int) $spieltag,
		);
	}
}

