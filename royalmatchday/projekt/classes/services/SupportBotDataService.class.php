<?php
/******************************************************
  KI Support Bot – Regelbasierter Antwort-Service.
  Liefert ausschließlich gespeicherte Inhalte aus der DB.
******************************************************/

class SupportBotDataService {

	/**
	 * Findet die passende Antwort anhand von Keyword-Matching.
	 * @param string $input User-Eingabe
	 * @return array ['found' => bool, 'content' => string, 'title' => string, 'link_url' => string, 'link_label' => string]
	 */
	public static function findBestAnswer(DbConnection $db, $input) {
		self::ensureSchema($db);
		$input = mb_strtolower(trim($input));
		if (!strlen($input)) {
			return ['found' => false, 'content' => '', 'title' => ''];
		}
		$intent = self::getInstructionalIntent($input);
		if ($intent) return $intent;

		$result = $db->querySelect('*', 'supportbot_topic', '1=1 ORDER BY sort_order ASC, id ASC');
		$bestMatch = null;
		$bestScore = 0;

		while ($topic = $result->fetch_array()) {
			$keywords = array_map('trim', explode(',', $topic['keywords']));
			$score = 0;
			$titleLc = mb_strtolower((string) $topic['title']);
			if (strlen($titleLc) && mb_strpos($input, $titleLc) !== false) {
				$score += 120;
			}
			foreach ($keywords as $kw) {
				if (strlen($kw) && mb_strpos($input, mb_strtolower($kw)) !== false) {
					$score += strlen($kw);
				}
			}
			if ($score > $bestScore) {
				$bestScore = $score;
				$bestMatch = $topic;
			}
		}
		$result->free();

		if ($bestMatch) {
			return [
				'found' => true,
				'content' => $bestMatch['content'],
				'title' => $bestMatch['title'],
				'link_url' => self::sanitizeInternalLink(isset($bestMatch['link_url']) ? $bestMatch['link_url'] : ''),
				'link_label' => isset($bestMatch['link_label']) ? trim((string) $bestMatch['link_label']) : ''
			];
		}

		return ['found' => false, 'content' => '', 'title' => ''];
	}

	private static function getInstructionalIntent($input) {
		if (preg_match('/aufstellung|startelf|formation|taktik einstellen|spieler aufstellen/u', $input)) {
			return self::instruction('Aufstellung und Taktik ändern', "1) Öffne Aufstellung und wähle die gewünschte Formation.\n2) Ziehe Spieler aus Kader oder Reserve auf eine Position oder wähle sie über die Positionsfelder.\n3) Prüfe, dass genau 11 Spieler auf dem Platz stehen und jeder Spieler einer gültigen Position zugeordnet ist.\n4) Lege anschließend Rollen, Mentalität, Pressing, Abwehrhöhe und Angriffsschwerpunkt fest.\n5) Speichere die Aufstellung und kontrolliere die Vorschau vor dem nächsten Spiel.\n\nDie Anzeige ist nach dem Speichern verbindlich. Änderungen kurz vor dem Live-Spiel können durch Sperren, Verletzungen, Fitness oder eine bereits gestartete Spielphase blockiert werden.", '?page=formation', 'Aufstellung öffnen');
		}
		if (preg_match('/live|wechsel|einwechsel|auswechsel|während.*spiel|match eingriff/u', $input)) {
			return self::instruction('Live-Spiel und Wechsel', "1) Öffne das laufende Spiel und den Tab „Eingreifen“.\n2) Wähle zuerst den Spieler, der den Platz verlässt, und danach einen verfügbaren Ersatz aus Kader oder Reserve.\n3) Prüfe die Vorschau: Es müssen vor und nach dem Wechsel genau 11 aktive Spieler auf dem Platz stehen.\n4) Speichere den Wechsel. Für eine reine Taktikänderung wählst du die neue Einstellung und speicherst sie ohne Spielerwechsel.\n\nEin Wechsel kann wegen Spielphase, bereits verwendeter Wechsel, fehlender Spieler, Sperre, Verletzung oder ungültiger Aufstellung abgelehnt werden. Die Fehlermeldung nennt den konkreten Grund.", '?page=myschedule', 'Spielplan öffnen');
		}
		if (preg_match('/training|trainingsplan|trainiere|trainieren|belastung einstellen/u', $input)) {
			return self::instruction('Training einstellen', "1) Öffne den Trainingsbereich.\n2) Wähle den Trainingsplan oder die gewünschten Schwerpunkte.\n3) Stelle Intensität und Belastung passend zu Fitness, Frische und den nächsten Spielen ein.\n4) Prüfe die Vorschau auf Entwicklungs- und Belastungseffekte.\n5) Speichere den Plan.\n\nHohe Intensität kann Entwicklung fördern, aber Frische senken und Belastungsrisiken erhöhen. Bei englischen Wochen sind Rotation und Regeneration wichtiger als ein maximaler Trainingsreiz.", '?page=training', 'Training öffnen');
		}
		if (preg_match('/jugendscout|jugendscouting|scouting.*jugend|jugendtalent|jugendspieler finden/u', $input)) {
			return self::instruction('Jugendscouting', "1) Öffne den Jugendbereich und wähle Jugendscouting.\n2) Wähle einen verfügbaren Jugendscout sowie Region, Position und Altersfokus.\n3) Prüfe Kosten, Dauer und die erwartete Berichtqualität.\n4) Starte den Suchauftrag.\n5) Öffne nach Abschluss den Bericht und entscheide, ob du das Talent in deine Jugendpipeline übernimmst.\n\nDer Katalog enthält 250 Jugendscouts mit unterschiedlichen Netzwerken, Erfahrungen, Regionen und Persönlichkeiten. Ein höherer Wert ist nicht automatisch für jede Region oder Position die beste Wahl.", '?page=youth-scouting', 'Jugendscouting öffnen');
		}
		if (preg_match('/jugendcamp|jugendakademie|jugendbereich|jugendliga|jugendspiel/u', $input)) {
			return self::instruction('Jugendbereich verwalten', "1) Öffne den Jugendbereich.\n2) Im Jugendcamp verwaltest du Aufbau und Förderung, unter Jugendscouting startest du Suchaufträge.\n3) Unter Jugendliga beziehungsweise Jugendspielen planst du Wettkampfpraxis und Aufstellung.\n4) Öffne einzelne Jugendspieler, um Entwicklung, Vertrag und möglichen Übergang in den Profikader zu prüfen.\n\nJugendförderung funktioniert als Kette: passende Suche, gute Entwicklung, Spielpraxis und ein geplanter Übergang. Kosten und freie Kapazitäten des Vereins bleiben dabei maßgeblich.", '?page=youth-team', 'Jugendbereich öffnen');
		}
		if (preg_match('/privatvermögen|tippspiel|manager-börse|managerbörse|depot|community-rang|rangliste/u', $input)) {
			return self::instruction('Community 2.0', "Die Community ist vom Vereinsbudget getrennt.\n\nTippspiel: Öffne die aktuelle Woche, trage die Ergebnisse ein und speichere jeden Tipp vor dem Anpfiff. Exaktes Ergebnis bringt 3 Punkte, richtige Tendenz 1 Punkt.\n\nManager-Börse: Öffne einen gelisteten Verein, prüfe Kurs und Chart und kaufe oder verkaufe virtuelle Anteile mit deinem Privatvermögen. Eigene geführte Vereine sind gesperrt; Aktien geben keine Vereinsrechte.\n\nPrivatvermögen: Hier siehst du Kontostand, Aktienvermögen, Einnahmen, Ausgaben, Transaktionen und den Bonusshop. Kein privater Euro kann auf das Vereinskonto übertragen werden. Ranglisten vergleichen Punkte, Vermögen und Rendite.", '?page=community', 'Community öffnen');
		}
		if (preg_match('/mitarbeiter|mitarbeitermarkt|mitarbeiterstab|trainerstab|jugendtrainer|physiotherapeut|datenanalyst/u', $input)) {
			return self::instruction('Mitarbeiterstab und Mitarbeitermarkt', "Im Mitarbeiterstab verwaltest du bereits angestellte Personen; im Markt suchst du neue Kandidaten.\n\n1) Wähle Rolle oder Bereich und nutze Suche, Nationalität, Region, Spezialgebiet und Gehaltsfilter.\n2) Vergleiche nur rollenrelevante Attribute, Qualität, Erfahrung, Persönlichkeit und Gehalt pro Saison.\n3) Öffne Details für Spezialgebiet und erwartete Wirkung.\n4) Im Markt verpflichtest du den ausgewählten Mitarbeiter; im eigenen Stab prüfst du Vertrag, Wirkung und Verlängerung.\n\nEs sind immer 100 Marktangebote verfügbar. Der Markt wird alle 48 Stunden erneuert. Gehälter belasten den Verein saisonal.", '?page=mitarbeiter', 'Mitarbeiter öffnen');
		}
		if (preg_match('/abwesenheit|urlaub|stellvertreter|vertretung|deputy/u', $input)) {
			return self::instruction('Abwesenheit und Stellvertretung', "1) Öffne Abwesenheit und Vertretung und lege Von- und Bis-Datum fest.\n2) Wähle Grund, Stellvertreter und Berechtigungsprofil.\n3) Prüfe die Pflichtspiele im Zeitraum und ergänze eine persönliche Notiz sowie Anweisungen an den Stellvertreter.\n4) Sende die Anfrage. Sie wird erst nach Zustimmung des anderen Managers aktiv.\n5) Während der Vertretung werden freigegebene Aktionen protokolliert.\n\nKonto-, Rücktritts-, Übernahme- und Stellvertreteränderungen bleiben immer gesperrt. Eine laufende Abwesenheit kann vorzeitig beendet werden.", '?page=absence', 'Abwesenheit öffnen');
		}
		if (preg_match('/konto schließen|benutzerkonto|verein verlassen|nationalmannschaft verlassen|manageramt|rücktritt|kündigen/u', $input)) {
			return self::instruction('Manageramt und Konto', "Die Seite trennt drei Vorgänge:\n\nVerein verlassen: Nur dein Vereinsamt endet; Konto, Karrierehistorie und ein Nationalmannschaftsamt bleiben erhalten.\nNationalmannschaft verlassen: Nur das Nationaltraineramt endet; Verein und Konto bleiben aktiv.\nBenutzerkonto schließen: Alle Ämter enden und der Zugang wird deaktiviert.\n\nÖffne die passende Karte, lies die Folgen und bestätige erst im jeweiligen Dialog. Rücktritte werden mit Grund und Bilanz in der Karrierehistorie gespeichert.", '?page=cancellation', 'Manageramt & Konto öffnen');
		}
		if (preg_match('/pokal|international|ligaphase|ko-runde|auslosung|wettbewerb|teilnehmer/u', $input)) {
			return self::instruction('Pokal- und internationale Wettbewerbe', "Wettbewerbe werden nach ihrer tatsächlichen Teilnehmerzahl geplant. Öffne den Wettbewerb und prüfe Tabelle, Spielplan und K.-o.-Baum.\n\nNach Abschluss einer Ligaphase werden die qualifizierten Teams automatisch in eine passende K.-o.-Struktur überführt. Bei ungeraden oder nicht passenden Teilnehmerzahlen verwendet das System die erforderlichen Vorrunden oder Freilose und lost danach die nächste vollständige Runde aus. Die Teilnehmerzahl bestimmt damit Spieltage und Runden, nicht eine fest eingebaute Standardgröße.", '?page=international-competition', 'Wettbewerbe öffnen');
		}
		if (preg_match('/stadion|ausbau|tribüne|kapazität/u', $input)) {
			return self::instruction('Stadion und Ausbau', "1) Öffne Stadion und prüfe Kapazität, Auslastung, Baukosten und laufende Belastungen.\n2) Wähle den gewünschten Ausbauabschnitt.\n3) Prüfe Fertigstellungszeit und Auswirkungen auf Budget und Spielbetrieb.\n4) Bestätige den Bau und verfolge ihn bis zum Abschluss.\n\nEin Ausbau erhöht nicht automatisch sofort alle Einnahmen. Plane nach Nachfrage und Liquidität und halte einen Finanzpuffer für Gehälter, Raten und Transfers.", '?page=stadium', 'Stadion öffnen');
		}
		if (preg_match('/sponsor|sponsorenvertrag|werbepartner/u', $input)) {
			return self::instruction('Sponsoren verwalten', "1) Öffne den Sponsorenbereich und vergleiche verfügbare Verträge.\n2) Prüfe Betrag, Laufzeit, Bedingungen und mögliche Prämien.\n3) Wähle den Vertrag, der zu deinem Saisonplan und deinem sicheren Cashflow passt.\n4) Bestätige die Auswahl und prüfe die nächste Auszahlung in den Finanzen.", '?page=sponsor', 'Sponsoren öffnen');
		}
		if (preg_match('/fanshop|fanartikel|merchandising/u', $input)) {
			return self::instruction('Fanshop und Produktion', "1) Öffne den Fanshop.\n2) Wähle Artikel, Preis und Produktionsmenge.\n3) Prüfe Produktionskosten, Bestand, Nachfrage und erwartete Marge.\n4) Starte die Produktion und kontrolliere Verkäufe sowie Lagerbestand regelmäßig.\n\nZu viel Bestand bindet Vereinsbudget; zu wenig Bestand kostet mögliche Verkäufe. Sportlicher Erfolg und Fanstimmung beeinflussen die Nachfrage.", '?page=fanshop', 'Fanshop öffnen');
		}
		if (preg_match('/nachricht|postfach|notification|benachrichtigung/u', $input)) {
			return self::instruction('Nachrichten und Benachrichtigungen', "Öffne dein Postfach beziehungsweise Benachrichtigungen und arbeite Meldungen nach Priorität ab: zuerst Fristen, Transfers, Verträge, Finanzen und Wettbewerbe; danach allgemeine Informationen. Öffne eine Meldung vollständig, damit verknüpfte Aktionen und Zielseiten sichtbar werden. Zeitkritische Meldungen solltest du nicht nur als gelesen markieren, sondern die genannte Aktion direkt ausführen.", '?page=messages', 'Nachrichten öffnen');
		}
		if (preg_match('/advent|weihnachtskalender|weihnachtstür|kalendertür/u', $input)) {
			return self::instruction('Adventskalender', "Der Adventskalender ist jedes Jahr vom 1. bis 24. Dezember nach der Spielzeitzone aktiv. Eine Tür wird ab 00:00 Uhr freigeschaltet, aber die Belohnung wird niemals automatisch beim Login gutgeschrieben. Du musst die verfügbare Tür selbst öffnen.\n\nSo funktioniert es:\n1) Öffne den Adventskalender.\n2) Wähle eine gold markierte verfügbare Tür.\n3) Lies die angezeigte Belohnung und klicke auf „Tür öffnen“.\n4) Die Gutschrift oder der Gutschein wird sofort verbucht und als Reward-Snapshot gespeichert.\n\nVergangene Türen kannst du standardmäßig bis zum 24. Dezember nachholen. Jede Tür kann pro Kalenderjahr genau einmal geöffnet werden; Doppelklicks oder mehrere Tabs erzeugen keine zweite Auszahlung. Zukünftige Türen bleiben gesperrt. Die Belohnungen sind ausschließlich positiv und können Vereinsbudget, Fans, Vorstand, Training, Scouting oder Gutscheine betreffen.", '?page=advent-calendar', 'Adventskalender öffnen');
		}
		if (preg_match('/zufallsereignis|sonderereignis|random event/u', $input)) {
			return self::instruction('Zufallsereignisse', "Zufallsereignisse werden automatisch ausgelöst, wenn du einen aktiven Verein besitzt und das eingestellte Intervall erreicht ist. In den ersten 24 Stunden nach Registrierung gibt es kein Ereignis. Die Auswahl ist gewichtet; kürzlich verwendete Ereignisse werden zunächst ausgeschlossen.\n\nDer aktuelle Katalog umfasst 300 Ereignisse für Vereinsfinanzen, Spielerzufriedenheit, Frische und Kondition. Zufallsverletzungen und Zufallssperren sind deaktiviert. Auswirkungen werden begrenzt und Spielerwerte bleiben zwischen 1 und 100. Die vollständige Meldung findest du in deinen Benachrichtigungen.", '?page=messages', 'Benachrichtigungen öffnen');
		}
		if (preg_match('/freundschaftsspiel|testspiel|vorbereitungsspiel/u', $input)) {
			return self::instruction('Freundschaftsspiel planen', "Öffne Freundschaftsspiele, wähle einen freien Termin und einen Gegner und sende die Anfrage. Prüfe vorher Kalender, Abstand zu Pflichtspielen und Belastung. Nach Bestätigung erscheint das Spiel im Spielplan. Freundschaftsspiele eignen sich für Rotation und Tests, ersetzen aber kein Pflichtspielziel.", '?page=friendlies', 'Freundschaftsspiele öffnen');
		}
		if (preg_match('/leihe|leihspieler|kaufoption|kaufpflicht/u', $input)) {
			return self::instruction('Leihen und Kaufoptionen', "Öffne den TransferRoom und wähle die Leihliste. Prüfe Leihdauer, Gehaltsanteil, Leihgebühr, Kaufoption und Kaufpflicht. Sende das Angebot erst nach dem Kostencheck. Eine Kaufoption ist freiwillig; eine Kaufpflicht wird bei Erfüllung ihrer Bedingungen verbindlich. Rückkehr und spätere Zahlungen stehen in den Transferdetails.", '?page=transferroom&tab=market&type=loan', 'Leihliste im TransferRoom öffnen');
		}
		if (preg_match('/vertrag.*spieler|spieler.*vertrag|gehalt.*spieler|verlängerung/u', $input)) {
			return self::instruction('Spielerverträge verwalten', "Öffne den Kader und den Vertrag des Spielers. Prüfe Restlaufzeit, Gehalt, Boni, Klauseln und deine langfristige Gehaltsquote. Wähle Verlängerung, Verkauf oder Auslaufenlassen und bestätige die neuen Konditionen erst nach Prüfung der Finanzvorschau. Vertragszahlungen und Fristen erscheinen zusätzlich im Finanzbereich.", '?page=players', 'Kader öffnen');
		}
		if (preg_match('/marktwert|spielerwert|potenzial|entwicklung.*spieler/u', $input)) {
			return self::instruction('Marktwert und Spielerentwicklung', "Öffne das Spielerprofil und vergleiche Stärke, Marktwert, Form, Fitness, Alter und Potenzialspanne. Entwicklung ist keine feste Garantie: Alter, Training, Einsatzminuten, Leistung und Saisonverlauf bestimmen die Richtung. Bei jungen Spielern sind größere Veränderungen möglich; ab 24 ist die sichtbare Spanne weitgehend stabil. Plane daher Entwicklung über mehrere Wochen und nicht nach einem einzelnen Spiel.", '?page=players', 'Kader öffnen');
		}
		if (preg_match('/finanz|budget|ffp|kredit|liquidität|cashflow|einnahmen|ausgaben/u', $input)) {
			return self::instruction('Finanzen und Vereinsbudget', "1) Öffne Finanzen und prüfe Kontostand, Einnahmen, Ausgaben und Prognose.\n2) Öffne bei Bedarf FFP, Kredite, Klauseln oder offene Raten.\n3) Plane Transfers, Gehälter, Stadion und Fanshop nur aus dem Vereinsbudget.\n4) Prüfe bei jeder größeren Ausgabe auch die nächsten Saison- und Ratenbelastungen.\n\nDas Vereinsbudget ist vollständig getrennt vom privaten Community-Vermögen und vom Depot. Private Gewinne können nicht zur Finanzierung des Vereins verwendet werden.", '?page=finances', 'Finanzen öffnen');
		}
		if (preg_match('/transferangebot|angebot.*(senden|abgeben|erstellen)|spieler.*(anbieten|kaufen)/u', $input)) {
			return array(
				'found' => true,
				'title' => 'Transferangebot Schritt für Schritt',
				'content' => "So sendest du ein Transferangebot:\n\n1) Öffne den Transfermarkt und suche den gewünschten Spieler. Prüfe Verein, Position, Alter, Vertrag, Marktwert und dein verfügbares Vereinsbudget.\n2) Öffne das Spielerprofil und wähle „Transferangebot“ bzw. „Angebot abgeben“.\n3) Trage die Ablöse ein und prüfe alle zusätzlichen Felder, zum Beispiel Gehalt, Laufzeit, Boni, Raten und Klauseln.\n4) Kontrolliere die Zusammenfassung. Die Ablöse wird erst bei Annahme bzw. Abschluss verbindlich; bis dahin wird kein Spieler transferiert.\n5) Klicke auf „Angebot senden“. Das Angebot erscheint anschließend unter Transferangebote mit dem Status „ausstehend“.\n\nWas passiert danach? Der verkaufende Verein kann annehmen, ablehnen oder ein Gegenangebot erstellen. Bei einem Gegenangebot prüfst du die neuen Konditionen und wählst „Annehmen“, „Ablehnen“ oder verhandelst erneut. Erst nach deiner Annahme und dem erfolgreichen Abschluss wechselt der Spieler.\n\nWichtig: Prüfe vor dem Absenden, ob die Gesamtkosten in dein Vereinsbudget passen. Vereinsbudget und dein privates Community-Vermögen sind getrennt.",
				'link_url' => '?page=transferroom&tab=market&type=transfer',
				'link_label' => 'TransferRoom öffnen'
			);
		}
		return null;
	}

	private static function instruction($title, $content, $url, $label) {
		return array('found' => true, 'title' => $title, 'content' => $content, 'link_url' => $url, 'link_label' => $label);
	}

	/**
	 * Holt den Begrüßungstext.
	 */
	public static function getGreeting(DbConnection $db) {
		self::ensureSchema($db);
		return self::_getConfig($db, 'greeting');
	}

	/**
	 * Holt den Fallback-Text, wenn kein Thema gefunden wird.
	 */
	public static function getFallback(DbConnection $db) {
		self::ensureSchema($db);
		return self::_getConfig($db, 'fallback');
	}

	/**
	 * Erstellt Tabellen bei Bedarf automatisch.
	 */
	public static function ensureSchema(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		$db->executeQuery(
			"CREATE TABLE IF NOT EXISTS `supportbot_topic` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`title` varchar(255) NOT NULL,
				`keywords` text NOT NULL,
				`content` mediumtext NOT NULL,
				`link_url` varchar(255) NOT NULL DEFAULT '',
				`link_label` varchar(100) NOT NULL DEFAULT '',
				`sort_order` int(10) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `sort_order` (`sort_order`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);

		$db->executeQuery(
			"CREATE TABLE IF NOT EXISTS `supportbot_config` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`config_key` varchar(64) NOT NULL,
				`config_value` text,
				PRIMARY KEY (`id`),
				UNIQUE KEY `config_key` (`config_key`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);

		$db->executeQuery(
			"INSERT IGNORE INTO `supportbot_config` (`config_key`, `config_value`) VALUES
			('greeting', 'Hallo! Ich bin der KI-Support-Bot. Stelle mir eine Frage zu Transfers, Finanzen, Regeln oder anderen Themen.'),
			('fallback', 'Ich kann dir die Spielbereiche Schritt für Schritt erklären. Frage mich zum Beispiel nach Aufstellung, Taktik, Live-Wechseln, Training, Transfers, Verträgen, Jugend und Jugendscouts, Mitarbeitern, Finanzen, Stadion, Sponsoren, Fanshop, Wettbewerben, Zufallsereignissen, Community, Abwesenheit oder deinem Manageramt. Formuliere deine Frage möglichst konkret, zum Beispiel: „Wie stelle ich einen Spieler auf?“ oder „Wie starte ich ein Jugendscouting?“')"
		);
		$db->executeQuery(
			"UPDATE `supportbot_config`
			 SET `config_value` = 'Ich kann dir die Spielbereiche Schritt für Schritt erklären. Frage mich zum Beispiel nach Aufstellung, Taktik, Live-Wechseln, Training, Transfers, Verträgen, Jugend und Jugendscouts, Mitarbeitern, Finanzen, Stadion, Sponsoren, Fanshop, Wettbewerben, Zufallsereignissen, Community, Abwesenheit oder deinem Manageramt. Formuliere deine Frage möglichst konkret, zum Beispiel: „Wie stelle ich einen Spieler auf?“ oder „Wie starte ich ein Jugendscouting?“'
			 WHERE `config_key` = 'fallback'
			 AND `config_value` = 'Zu diesem Thema habe ich aktuell keine Informationen. Bitte wende dich an den Support.'"
		);

		self::synchronizeDefaultTopics($db);
	}

	/**
	 * Synchronisiert Standard-Themen (neu anlegen oder aktualisieren).
	 */
	public static function synchronizeDefaultTopics(DbConnection $db) {
		$topics = self::getDefaultTopics();
		foreach ($topics as $topic) {
			$link = self::getDefaultTopicLink($topic);
			$exists = $db->querySelect('id', 'supportbot_topic', 'title = \'%s\' LIMIT 1', $topic['title']);
			$row = $exists->fetch_array();
			$exists->free();
			if ($row) {
				$db->queryUpdate(
					[
						'keywords' => $topic['keywords'],
						'content' => $topic['content'],
						'link_url' => $link['url'],
						'link_label' => $link['label'],
						'sort_order' => (int) $topic['sort_order']
					],
					'supportbot_topic',
					'id = %d',
					(int) $row['id']
				);
			} else {
				$db->queryInsert(
					[
						'title' => $topic['title'],
						'keywords' => $topic['keywords'],
						'content' => $topic['content'],
						'link_url' => $link['url'],
						'link_label' => $link['label'],
						'sort_order' => (int) $topic['sort_order']
					],
					'supportbot_topic'
				);
			}
		}
	}

	private static function getDefaultTopicLink(array $topic) {
		if (!empty($topic['link_url'])) {
			return array('url' => self::sanitizeInternalLink($topic['link_url']), 'label' => !empty($topic['link_label']) ? $topic['link_label'] : 'Bereich öffnen');
		}
		$haystack = mb_strtolower($topic['title'] . ' ' . $topic['keywords']);
		$routes = array(
			array(array('abwesen', 'stellvertreter', 'vertretung'), '?page=absence', 'Abwesenheit öffnen'),
			array(array('manageramt', 'konto schließen', 'verein verlassen', 'nationalmannschaft verlassen', 'rücktritt'), '?page=cancellation', 'Manageramt & Konto öffnen'),
			array(array('manager-börse', 'börse', 'aktie', 'depot'), '?page=community-exchange', 'Manager-Börse öffnen'),
			array(array('privatvermögen', 'bonusshop', 'privates geld'), '?page=community-wealth', 'Privatvermögen öffnen'),
			array(array('tippspiel', 'tippen'), '?page=community-predictions', 'Tippspiel öffnen'),
			array(array('rangliste', 'ranking'), '?page=community-rankings', 'Ranglisten öffnen'),
			array(array('community'), '?page=community', 'Community öffnen'),
			array(array('jugendscout', 'jugend scouting', 'jugendscouting'), '?page=youth-scouting', 'Jugendscouting öffnen'),
			array(array('jugendcamp'), '?page=youth-camp', 'Jugendcamp öffnen'),
			array(array('jugendliga', 'jugendspiel'), '?page=youth-leagues', 'Jugendliga öffnen'),
			array(array('jugend', 'nachwuchs'), '?page=youth-team', 'Jugendbereich öffnen'),
			array(array('mitarbeiter', 'stab', 'trainer', 'physiotherapeut', 'analyst'), '?page=mitarbeiter', 'Mitarbeiter öffnen'),
			array(array('transferangebot', 'gegenangebot', 'verhandlung'), '?page=transferroom&tab=market&type=transfer', 'TransferRoom öffnen'),
			array(array('transfer', 'spieler kaufen', 'spieler verkaufen', 'scouting'), '?page=transferroom&tab=market&type=transfer', 'TransferRoom öffnen'),
			array(array('aufstellung', 'formation', 'startelf', 'chemie'), '?page=formation', 'Aufstellung öffnen'),
			array(array('training', 'belastung', 'fitness'), '?page=training', 'Training öffnen'),
			array(array('finanz', 'budget', 'ffp', 'kredit', 'gehalt'), '?page=finances', 'Finanzen öffnen'),
			array(array('stadion'), '?page=stadium', 'Stadion öffnen'),
			array(array('sponsor'), '?page=sponsor', 'Sponsoren öffnen'),
			array(array('fanshop'), '?page=fanshop', 'Fanshop öffnen'),
			array(array('nachricht', 'postfach'), '?page=messages', 'Nachrichten öffnen'),
			array(array('international', 'champions league', 'ligaphase', 'ko-runde'), '?page=international-competition', 'Internationale Wettbewerbe öffnen'),
			array(array('liveticker', 'matchcenter', 'simulation'), '?page=myschedule', 'Spielplan öffnen'),
			array(array('zufallsereignis'), '?page=notifications', 'Benachrichtigungen öffnen'),
			array(array('adventskalender','advent','weihnachtskalender'), '?page=advent-calendar', 'Adventskalender öffnen')
		);
		foreach ($routes as $route) {
			foreach ($route[0] as $needle) {
				if (mb_strpos($haystack, $needle) !== false) return array('url' => $route[1], 'label' => $route[2]);
			}
		}
		return array('url' => '?page=game-guide', 'label' => 'Spielhilfe öffnen');
	}

	private static function sanitizeInternalLink($url) {
		$url = trim((string) $url);
		return preg_match('/^\?page=[a-z0-9_-]+(?:[&#][a-z0-9_=&%-]+)*$/i', $url) ? $url : '';
	}

	/**
	 * Standard-Wissensbasis für häufige Spielsysteme.
	 */
	private static function getDefaultTopics() {
		return [
			[
				'title' => 'Erste Schritte als neuer Manager',
				'keywords' => 'anfang,start,erste schritte,neu,newbie,beginner,hilfe,wo anfangen',
				'content' => "Was bedeutet das?\nDieser Leitfaden hilft dir in der ersten Woche, damit dein Verein stabil startet.\n\nAuswirkungen:\nGute Anfangsentscheidungen verhindern Geldprobleme, Unzufriedenheit und unnötige Niederlagen.\n\nSo gehst du vor:\n1) Stelle zuerst eine stabile Startelf auf.\n2) Prüfe Verträge mit kurzer Restlaufzeit.\n3) Setze Training auf ausgewogene Intensität.\n4) Öffne Finanzen und kontrolliere Fixkosten.\n5) Mache Transfers nur, wenn sie in Budget und System passen.\n\nHäufiger Fehler:\nZu viele Baustellen gleichzeitig. Starte mit Stabilität, danach optimierst du Schritt für Schritt.",
				'sort_order' => 5
			],
			[
				'title' => 'Aufstellung, Chemie und Teamharmonie',
				'keywords' => 'chemie,aufstellung,harmonie,teamchemie,elf,startelf,formation,zusammenspiel,teamgeist,moral,rollen',
				'content' => "Was bedeutet das?\nChemie beschreibt, wie gut deine Spieler im System zusammenarbeiten.\n\nWovon hängt Chemie ab?\n- Spieler auf natürlicher Position\n- Eingespielte Formation\n- klare Rollenverteilung\n- stabile Kernachse\n\nAuswirkungen:\nGute Chemie verbessert Abstimmung, Laufwege und Konstanz. Schlechte Chemie führt häufiger zu Fehlern im Spielaufbau und in der Restverteidigung.\n\nTipps:\nNutze nicht jede Woche eine komplett neue Formation. Tausche lieber 1 bis 2 Rollen gezielt und beobachte die Wirkung über mehrere Spieltage.",
				'sort_order' => 10
			],
			[
				'title' => 'Taktik, Formation und Match-Einfluss',
				'keywords' => 'taktik,formation,spielstil,pressing,defensiv,offensiv,ausrichtung,strategie,matchplan,linien',
				'content' => "Was bedeutet das?\nTaktik legt fest, wie dein Team Chancen kreiert und wie es gegen den Ball verteidigt.\n\nAuswirkungen:\nOffensive Ausrichtung erzeugt mehr Druck, aber öffnet Räume. Defensive Ausrichtung stabilisiert, erzeugt jedoch oft weniger Torchancen.\n\nPraxisregel:\nPasse Taktik an deinen Kader an, nicht umgekehrt. Wenn dein Team langsam ist, spiele weniger riskant hinter hoher Linie. Wenn dein Mittelfeld stark ist, kontrolliere das Zentrum statt nur Flankenfokus.",
				'sort_order' => 12
			],
			[
				'title' => 'Live Match-Eingriffe und Wechsel',
				'keywords' => 'live,wechsel,einwechslung,match eingriff,live taktik,spielsteuerung',
				'content' => "Was bedeutet das?\nIm Live-Spiel kannst du per Wechsel und Taktikänderung auf den Spielverlauf reagieren.\n\nAuswirkungen:\nRichtige Eingriffe drehen enge Spiele. Zu viele hektische Wechsel zerstören Struktur und Rhythmus.\n\nWann eingreifen?\n- gelb-gefährdete Spieler\n- starke Müdigkeit\n- klarer taktischer Nachteil\n- Ergebnis muss aktiv verwaltet werden\n\nTipp:\nPlane vor dem Spiel 2 bis 3 Szenarien, dann reagierst du ruhiger und gezielter.",
				'sort_order' => 13
			],
			[
				'title' => 'Training, Belastung und Entwicklung',
				'keywords' => 'training,trainingsplan,entwicklung,belastung,fitness,fortschritt,trainingslager,trainingscamp,intensität',
				'content' => "Was bedeutet das?\nTraining steuert Form, Fitness und langfristige Entwicklung deiner Spieler.\n\nAuswirkungen:\nHohe Intensität bringt kurzfristig Schub, erhöht aber Müdigkeit und Verletzungsrisiko. Zu wenig Intensität bremst Fortschritt.\n\nBeginner-Setup:\nNutze ein ausgewogenes Niveau als Standard. Erhöhe Intensität nur in stabilen Wochen ohne enge Spielbelastung.\n\nWichtig:\nEntwicklung entsteht aus Training plus Einsatzminuten. Spieler ohne Spielzeit entwickeln sich deutlich langsamer.",
				'sort_order' => 14
			],
			[
				'title' => 'Trainingslager richtig einsetzen',
				'keywords' => 'trainingslager,camp,zeitpunkt,vorbereitung,effekt,kosten',
				'content' => "Was bedeutet das?\nTrainingslager sind gezielte Entwicklungs- und Formbooster zu einem festen Zeitpunkt.\n\nAuswirkungen:\nSehr stark, aber kostenintensiv. Falsches Timing kann den Effekt durch Termin- oder Belastungskonflikte reduzieren.\n\nTipps:\nBuche Lager in ruhigen Phasen. Prüfe vorab Kosten, Kaderzustand und kommende Gegner. Nutze das Lager als geplanten Peak vor wichtigen Saisonabschnitten.",
				'sort_order' => 15
			],
			[
				'title' => 'Verletzungen und Regeneration',
				'keywords' => 'verletzung,verletzt,ausfall,regeneration,physio,belastung,muskel,rehabilitation,fit',
				'content' => "Was bedeutet das?\nVerletzungen entstehen durch Belastung, Fitnesszustand und Spielsituationen.\n\nAuswirkungen:\nAusfälle schwächen Qualität und Chemie, oft genau in wichtigen Phasen.\n\nVorbeugung:\n- Rotation bei englischen Wochen\n- Belastung im Training steuern\n- Rückkehrer langsam integrieren\n\nHäufiger Fehler:\nDirekt wieder Vollgas nach Verletzung. Besser schrittweise Minuten erhöhen.",
				'sort_order' => 16
			],
			[
				'title' => 'Transfers und Transfermarkt',
				'keywords' => 'transfer,transfermarkt,kaufen,verkaufen,gebot,verhandlung,ablöse,spieler holen,bieten',
				'content' => "Was bedeutet das?\nTransfers sind der schnellste Weg, die Kaderqualität zu verändern.\n\nAuswirkungen:\nGute Transfers verbessern Leistung und Marktwertstruktur. Schlechte Deals blockieren Budget über mehrere Saisons.\n\nVor jedem Kauf prüfen:\n- Gesamtpaket aus Ablöse, Gehalt, Boni, Klauseln\n- Positionsbedarf im System\n- Alter und Entwicklungspotenzial\n\nTipp:\nPlane pro Transferfenster klare Prioritäten statt viele spontane Käufe.",
				'sort_order' => 20
			],
			[
				'title' => 'Leihen, Kaufoption und Rückkehr',
				'keywords' => 'leihe,leihspieler,kaufoption,rückkehr,ausleihen,loan,buy option,kaufpflicht',
				'content' => "Was bedeutet das?\nLeihen geben dir kurzfristige Kaderhilfe ohne volle Sofortinvestition.\n\nAuswirkungen:\nKann sportlich sofort helfen, aber Gehaltsanteile und Optionen wirken später auf das Budget.\n\nWichtige Punkte:\nKaufoption ist freiwillig, Kaufpflicht ist bindend. Leihspieler ohne Einsatz bringen wenig Nutzen.\n\nTipp:\nNutze Leihen für klare Rollen und zur Überbrückung von Verletzungs- oder Entwicklungsphasen.",
				'sort_order' => 22
			],
			[
				'title' => 'Klauseln im Vertrag',
				'keywords' => 'klausel,ausstiegsklausel,weiterverkauf,kaufklausel,bonusklausel,release clause,sell on',
				'content' => "Was bedeutet das?\nKlauseln verschieben Geldflüsse in die Zukunft.\n\nAuswirkungen:\nSie können spätere Einnahmen sichern oder spätere Ausgaben erzwingen. Deshalb beeinflussen Klauseln dein Budget oft stärker als gedacht.\n\nBeispiele:\nWeiterverkaufsanteil, Erfolgsboni, Ausstiegsklausel, Nachzahlungen bei Einsätzen.\n\nTipp:\nSieh dir im Klauseln-Tab regelmäßig die offenen Risiken und nächsten Zahlungen an.",
				'sort_order' => 24
			],
			[
				'title' => 'Verträge, Gehalt und Kaderplanung',
				'keywords' => 'vertrag,verlängern,gehalt,vertragslaufzeit,kaderplanung,ablauf',
				'content' => "Was bedeutet das?\nVerträge bestimmen, wie lange Spieler gebunden sind und wie hoch deine feste Kostenlast ist.\n\nAuswirkungen:\nZu hohe Gehälter drücken FFP und Budget. Auslaufende Verträge ohne Verlängerung kosten Marktwert und Verhandlungsmacht.\n\nTipp:\nKontrolliere monatlich alle Spieler mit kurzer Restlaufzeit und entscheide früh zwischen Verlängerung, Verkauf oder Ersatzplanung.",
				'sort_order' => 26
			],
			[
				'title' => 'Jugend, Scouting und Talente',
				'keywords' => 'jugend,academy,akademie,scouting,talent,u19,u23,nachwuchs,jugendspieler,promotion',
				'content' => "Was bedeutet das?\nJugendarbeit ist dein langfristiger Motor für günstige Qualität und Verkaufserlöse.\n\nAuswirkungen:\nKonsequentes Scouting und saubere Förderung liefern sportliche Tiefe und finanzielle Stabilität.\n\nPraxis:\nScoute regelmäßig, fördere gezielt nach Position und gib Top-Talenten echte Einsatzpfade. Ohne Spielzeit stagniert Entwicklung schnell.",
				'sort_order' => 30
			],
			[
				'title' => 'Jugendliga und Entwicklungstempo',
				'keywords' => 'jugendliga,jugendspiele,entwicklungstempo,einsatzminuten,u19 liga',
				'content' => "Was bedeutet das?\nJugendspiele und Jugendligen liefern Wettkampfpraxis für Nachwuchsspieler.\n\nAuswirkungen:\nRegelmäßige Belastung im passenden Niveau verbessert Lernkurve, Matchhärte und Talentbewertung.\n\nTipp:\nNutze Jugendwettbewerbe aktiv, statt Talente nur im Kader mitzuziehen. Entwicklung braucht Spielpraxis.",
				'sort_order' => 32
			],
			[
				'title' => 'Teamhierarchie, Moral und Kabine',
				'keywords' => 'hierarchie,moral,kabine,teamgeist,führer,kapitän,stimmung',
				'content' => "Was bedeutet das?\nJeder Kader hat interne Rollen und Einflussgruppen. Diese wirken auf Stimmung und Stabilität.\n\nAuswirkungen:\nUnzufriedene Schlüsselspieler können Leistung und Harmonie senken. Eine stabile Hierarchie wirkt als Leistungspuffer in Krisenphasen.\n\nTipp:\nAchte auf Warnungen zur Kabinenlage und reagiere früh mit klaren Rollen, fairen Einsatzzeiten und nachvollziehbaren Entscheidungen.",
				'sort_order' => 34
			],
			[
				'title' => 'Finanzen, Cashflow und Budget',
				'keywords' => 'finanzen,budget,cashflow,einnahmen,ausgaben,konto,liquidität,prognose,fixkosten',
				'content' => "Was bedeutet das?\nKontostand ist nur jetzt. Cashflow zeigt, wie sich dein Geld bis Saisonende entwickelt.\n\nAuswirkungen:\nWer nur auf den aktuellen Kontostand schaut, übersieht kommende Belastungen wie Gehälter, Raten und Klauseln.\n\nBeginner-Regel:\nPlane immer mit Prognose und Fixkosten. Ein Transfer ist nur dann sinnvoll, wenn auch Gehalt und Folgekosten tragbar sind.",
				'sort_order' => 40
			],
			[
				'title' => 'Financial Fairplay (FFP)',
				'keywords' => 'ffp,financial fairplay,verbandsstatus,risiko-level,ffp-balance,sanktion,kontrolle',
				'content' => "Was bedeutet das?\nFFP prüft, ob dein Verein nachhaltig wirtschaftet.\n\nAuswirkungen:\nDauerhaft hohe Gehälter und negative Transferbilanzen erhöhen den Risikolevel. Bei kritischer Lage drohen Auflagen oder Beschränkungen.\n\nSo nutzt du den Tab:\nBeobachte FFP-Balance, Risiko-Level und Prognose gemeinsam. Gegensteuern gelingt am besten über Kostenkontrolle, Gehaltsstruktur und gezielte Verkaufserlöse.",
				'sort_order' => 42
			],
			[
				'title' => 'Kredite, Raten und finanzielle Verpflichtungen',
				'keywords' => 'kredit,raten,verpflichtungen,schuld,tilgung,zinsen,installments',
				'content' => "Was bedeutet das?\nKredite und Raten verteilen Ausgaben über die Zeit.\n\nAuswirkungen:\nSie entlasten kurzfristig, erhöhen aber den Druck in späteren Wochen und Saisons.\n\nTipp:\nBewerte neue Verpflichtungen immer mit Blick auf bestehende Ratenpläne. Zu viele parallele Lasten machen selbst gute Einnahmemonate instabil.",
				'sort_order' => 44
			],
			[
				'title' => 'Ticketpreise und Heimspiel-Einnahmen',
				'keywords' => 'ticket,eintrittspreise,zuschauer,heimspiel,auslastung,preis',
				'content' => "Was bedeutet das?\nTicketpreise steuern deine Auslastung und Matchday-Umsätze.\n\nAuswirkungen:\nZu hohe Preise senken Zuschauerzahlen, zu niedrige Preise lassen Umsatz liegen.\n\nPraxis:\nFinde je Wettbewerb einen stabilen Bereich aus guter Auslastung und solidem Ertrag. Prüfe regelmäßig die Entwicklung statt nur auf ein einzelnes Heimspiel zu reagieren.",
				'sort_order' => 46
			],
			[
				'title' => 'Sponsoren-Management',
				'keywords' => 'sponsor,sponsoren,vertrag,slot,werbung,prämie',
				'content' => "Was bedeutet das?\nSponsoren liefern planbare Einnahmen über Vertragslaufzeiten.\n\nAuswirkungen:\nStarke Sponsorendeals stabilisieren Budget und reduzieren Abhängigkeit von Spielerverkäufen.\n\nTipp:\nVerhandle nicht nur auf Maximalbetrag. Achte auf Laufzeit, Bedingungen und die Wirkung auf deinen mittelfristigen Finanzplan.",
				'sort_order' => 48
			],
			[
				'title' => 'Stadion, Ausbau und Infrastruktur',
				'keywords' => 'stadion,ausbau,kapazität,infrastruktur,tribüne,vip,wartung',
				'content' => "Was bedeutet das?\nDas Stadion bestimmt langfristig dein Umsatzpotenzial bei Heimspielen.\n\nAuswirkungen:\nAusbau erhöht Einnahmechancen, verursacht aber Investitions- und Folgekosten.\n\nTipp:\nBaue nicht nur nach Wunsch, sondern nach Nachfrage und Finanzkraft. Ein überhasteter Ausbau kann Cashflow und FFP gleichzeitig belasten.",
				'sort_order' => 50
			],
			[
				'title' => 'Börse und Aktien',
				'keywords' => 'manager-börse,börse,aktie,aktien,depot,investition,kurs,portfolio,privatvermögen',
				'content' => "Die Manager-Börse ist ein persönliches Community-Metaspiel. Du kaufst und verkaufst virtuelle Vereinsanteile ausschließlich mit deinem Privatvermögen. Vereinsbudget und Privatvermögen bleiben vollständig getrennt.\n\nWichtig:\n- Aktienbesitz gibt keinen Einfluss auf Verein, Transfers oder Vorstand.\n- Der Verein erhält kein Geld aus dem Handel.\n- Eigene, von dir geführte Vereine sind für Käufe gesperrt.\n- Kurse reagieren auf sportliche und wirtschaftliche Vereinsereignisse.\n- Es gibt keine begrenzte reale Aktienmenge und zunächst keine Dividenden.",
				'sort_order' => 52
			],
			[
				'title' => 'Fanshop und Fan-Ecosystem',
				'keywords' => 'fanshop,merch,artikel,fanbasis,stimmung,fan ecosystem',
				'content' => "Was bedeutet das?\nFanshop und Fanbasis sind zusätzliche Einnahme- und Bindungshebel.\n\nAuswirkungen:\nGute Stimmung und passende Angebote erhöhen Shopumsatz und langfristige Vereinsentwicklung.\n\nTipp:\nDenke in Zyklen: sportlicher Erfolg, Fanstimmung und kommerzielle Erträge verstärken sich gegenseitig.",
				'sort_order' => 54
			],
			[
				'title' => 'Liga, Saison und Spielplan',
				'keywords' => 'liga,saison,spielplan,spieltag,tabelle,pokal,international,kalender',
				'content' => "Was bedeutet das?\nSpielplan und Wettbewerbe bestimmen Belastung, Prioritäten und Rotationsbedarf.\n\nAuswirkungen:\nDichte Phasen erhöhen Verletzungsgefahr und Leistungsschwankungen. Gute Planung verbessert Punkteausbeute und Kaderfitness.\n\nTipp:\nSetze für jede Saisonphase klare Ziele: Punkte sichern, Pokal priorisieren oder Kräfte für internationale Spiele bündeln.",
				'sort_order' => 60
			],
			[
				'title' => 'Spielsimulation und Liveticker',
				'keywords' => 'simulation,liveticker,match engine,spielberechnung,tore,spielbericht,live,matchcenter',
				'content' => "Was bedeutet das?\nDie Matchsimulation kombiniert Stärke, Form, Taktik, Fitness und Spielsituationen.\n\nAuswirkungen:\nEinzelspiele können schwanken, langfristig setzt sich dein System durch.\n\nSo nutzt du es:\nAnalysiere nach Spielen nicht nur das Ergebnis, sondern Muster im Spielbericht. Passe dann gezielt 1 bis 2 Punkte an, statt alles umzubauen.",
				'sort_order' => 62
			],
			[
				'title' => 'Freundschaftsspiele sinnvoll nutzen',
				'keywords' => 'freundschaftsspiel,testspiel,freundschaftsturnier,vorbereitung',
				'content' => "Was bedeutet das?\nFreundschaftsspiele sind dein Testfeld für Taktik, Rotation und Formaufbau.\n\nAuswirkungen:\nRichtig geplant verbessern sie Vorbereitung und Einsatzminutensteuerung.\n\nTipp:\nNutze Testspiele für Spieler, die im Pflichtspiel wenig Minuten erhalten. So entwickelst du Breite im Kader.",
				'sort_order' => 64
			],
			[
				'title' => 'Nationalteam und internationale Wettbewerbe',
				'keywords' => 'nationalteam,länderspiel,international,champions league,europa',
				'content' => "Was bedeutet das?\nInternationale und nationale Sonderwettbewerbe erhöhen Anspruch, Prestige und Einnahmepotenzial.\n\nAuswirkungen:\nMehr Spiele bedeuten mehr Chancen, aber auch mehr Belastung und Rotationsdruck.\n\nTipp:\nBaue früh Kaderbreite auf, wenn du mehrere Wettbewerbe ernsthaft spielen willst.",
				'sort_order' => 66
			],
			[
				'title' => 'Nachrichten, Postfach und Kommunikation',
				'keywords' => 'nachrichten,postfach,mail,kommunikation,inbox',
				'content' => "Was bedeutet das?\nIm Nachrichtenbereich laufen wichtige Systeminfos, Fristen und Hinweise zusammen.\n\nAuswirkungen:\nWer Nachrichten ignoriert, verpasst oft Deadlines bei Verträgen, Finanzen oder Spielorganisation.\n\nTipp:\nKontrolliere das Postfach regelmäßig und priorisiere Aufgaben mit direktem Zeitbezug.",
				'sort_order' => 68
			],
			[
				'title' => 'Support-Tickets richtig erstellen',
				'keywords' => 'support,ticket,bug,fehler,melden,hilfe',
				'content' => "Was bedeutet das?\nSupport-Tickets sind der direkte Weg, technische oder spielbezogene Probleme sauber zu melden.\n\nFür schnelle Hilfe immer angeben:\n- betroffene Seite\n- genaue Schritte\n- erwartetes Verhalten\n- tatsächliches Verhalten\n\nTipp:\nJe genauer dein Ticket, desto schneller kann das Problem reproduziert und gelöst werden.",
				'sort_order' => 69
			],
			[
				'title' => 'Cronjobs und automatische Abläufe',
				'keywords' => 'cronjob,job,aitrans,extransf,stats,sim,automatisch,hintergrundjob,webjob',
				'content' => "Was bedeutet das?\nViele Spielsysteme aktualisieren sich über Hintergrundjobs.\n\nWichtige Beispiele:\n- aitrans: KI-Transfermarkt\n- extransf: offene Transfers ausführen\n- stats: Statistiken aktualisieren\n- sim: Simulation\n\nAuswirkungen:\nFehlende oder falsche Reihenfolge bei Jobs führt zu veralteten Anzeigen oder inkonsistenten Daten.\n\nTipp für Betreiber:\nJobplan stabil halten und Ausführungen regelmäßig prüfen.",
				'sort_order' => 70
			],
			[
				'title' => 'Dynamischer Marktwert, Stärke und Entwicklung',
				'keywords' => 'marktwert,mw,dynamisch,stärke,entwicklung,spielerwert,potenzial,jugend,u23,korridor,attribute,leistung,form,wertsteigerung,wertverlust',
				'content' => "Was bedeutet das?\nMarktwert, Leistungsentwicklung und Potenzial hängen im Zeitverlauf zusammen.\n\nAuswirkungen:\nStarke Formphasen und gute Leistungen können Wert und Wahrnehmung verbessern. Schlechte Phasen bremsen Entwicklung.\n\nWichtig für Anfänger:\nBewerte Spieler nicht nur nach einem Spieltag. Entscheidend ist der Trend über mehrere Wochen und Saisonteile.",
				'sort_order' => 72
			],
			[
				'title' => 'Wo finde ich was? Schnellnavigation im Spiel',
				'keywords' => 'wo finde ich,wo ist,menü,navigation,seite finden,xyz finden,büro,managerwelt',
				'content' => "Schnellhilfe Navigation:\n- Aufstellung/Taktik: Menü > Büro > Aufstellung\n- Mein Kader: Menü > Büro > Mein Kader\n- Finanzen/FFP/Klauseln: Menü > Büro > Finanzen\n- Transfermarkt: Menü > Büro > Transfermarkt\n- Jugend/Scouting: Menü > Büro > Jugendbereich\n- Stadion/Vereinsgelände: Menü > Büro > Stadion\n- Sponsoren: Menü > Büro > Sponsor\n- Ticketpreise: Menü > Büro > Eintrittspreise\n- Training: Menü > Büro > Training\n\nTipp:\nWenn du etwas nicht findest, starte im Bereich Büro. Dort liegen die meisten Management-Funktionen.",
				'sort_order' => 74
			],
			[
				'title' => 'Wie stelle ich richtig auf? Schritt für Schritt',
				'keywords' => 'wie stelle ich auf,aufstellung machen,startelf wählen,formation einstellen,spieler aufstellen',
				'content' => "Schritt-für-Schritt:\n1) Wähle eine Formation, die zu deinem Kader passt.\n2) Stelle den Torwart und die natürliche Vierer-/Dreierkette zuerst.\n3) Besetze zentrale Achse (DM/ZM/OM/ST) mit deinen stabilsten Spielern.\n4) Prüfe Fitness und Form, nicht nur Stärke.\n5) Lege Standardschützen fest.\n6) Setze sinnvolle Bank (Defensivjoker, Offensivjoker, polyvalenter Spieler).\n\nAuswirkungen:\nEine saubere Grundordnung bringt mehr als einzelne Starspieler auf falscher Position.\n\nHäufiger Fehler:\nMaximalstärke erzwingen und dafür mehrere Spieler auf Fremdposition stellen.",
				'sort_order' => 76
			],
			[
				'title' => 'Wie mache ich Transfers richtig? Schritt für Schritt',
				'keywords' => 'wie mache ich transfers,transfer machen,spieler kaufen anleitung,gebot abgeben',
				'content' => "Schritt-für-Schritt Transfer:\n1) Definiere Positionsbedarf und Budgetobergrenze.\n2) Suche Spieler nach Rolle, Alter, Gehalt und Entwicklung.\n3) Prüfe Gesamtpaket: Ablöse + Gehalt + Boni + Klauseln + Raten.\n4) Gib ein realistisches Erstgebot ab.\n5) Beobachte Konkurrenz und passe kontrolliert an.\n6) Nach Abschluss sofort Kaderrolle und Einsatzplan festlegen.\n\nAuswirkungen:\nTransfers entscheiden nicht nur über Qualität, sondern auch über FFP-Risiko und Gehaltsstruktur.\n\nRegel:\nEin Transfer ist gut, wenn er sportlich passt UND in den Finanzplan passt.",
				'sort_order' => 78
			],
			[
				'title' => 'TV-Geld: Wofür ist es und wie setzt es sich zusammen?',
				'keywords' => 'tv geld,tv-gelder,fernsehgeld,medienerlöse,wie rechnet sich tv geld',
				'content' => "Was ist TV-Geld?\nTV-Geld sind zentrale Medienerlöse, die deinem Verein als Einnahme gutgeschrieben werden.\n\nWofür ist TV-Geld wichtig?\nEs stabilisiert dein Saisonbudget, weil es (anders als Transfererlöse) planbarer ist.\n\nWie setzt es sich zusammen?\nJe nach Ligasetup und Saisonlogik typischerweise aus:\n- Grundanteil der Liga\n- leistungsbezogene Anteile (z. B. Tabellen-/Wettbewerbsleistung)\n- ggf. internationale Komponenten\n\nWichtig:\nDie exakte Verteilung hängt von den aktiven Spielregeln/Servereinstellungen ab.\n\nPraxis:\nNutze TV-Geld primär zur Deckung fixer Kosten (Gehälter, Infrastruktur), nicht als Freifahrtschein für riskante Transfers.",
				'sort_order' => 80
			],
			[
				'title' => 'Vereinsgelände: Wofür ist das und was bringt es?',
				'keywords' => 'vereinsgelände,campus,stadionumfeld,umfeld,stadion umfeld,wofür vereinsgelände,stadion features',
				'content' => "Was ist das Vereinsgelände?\nDas Vereinsgelände umfasst sichtbare Gebäude und ergänzende Faktoren rund um deinen Spieltagbetrieb (z. B. Fanerlebnis, Infrastruktur, kommerzielles Umfeld).\n\nAuswirkungen:\nEin besseres Gelände kann mittel- bis langfristig Zuschauerzufriedenheit, Einnahmestabilität und Club-Attraktivität verbessern.\n\nWann lohnt es sich?\nWenn dein Kerngeschäft bereits stabil läuft (solide Auslastung, keine akute Finanzkrise).\n\nTipp:\nErst Basis sichern (Kader, Finanzen, Ticketstrategie), dann das Gelände systematisch ausbauen.",
				'sort_order' => 82
			],
			[
				'title' => 'Einnahmen im Detail: Welche Quellen gibt es?',
				'keywords' => 'einnahmen quellen,woher geld,umsatz,club einnahmen,finanzquellen',
				'content' => "Typische Einnahmequellen:\n- Ticketing (Heimspiele)\n- Sponsorenverträge\n- TV-/Medienerlöse\n- Transfererlöse\n- Fanshop/Fanartikel\n- Wettbewerbsprämien\n- Klausel- und Rateneingänge\n\nSo liest du das richtig:\nEinmalige Einnahmen (z. B. großer Verkauf) sind nicht so stabil wie wiederkehrende Einnahmen (Sponsoren, Tickets, TV).\n\nManager-Regel:\nBaue dein Budget auf wiederkehrende Erlöse auf. Einmalerlöse sind Bonus, nicht Fundament.",
				'sort_order' => 84
			],
			[
				'title' => 'Ausgaben im Detail: Warum werde ich trotz Einnahmen knapp?',
				'keywords' => 'ausgaben fixkosten,warum geld weg,gehaltskosten,kostenstruktur,liquidität problem',
				'content' => "Hauptkostentreiber:\n- Gehälter (Profis, Reserve, Jugend)\n- Boni/Prämien\n- Transferausgaben und Raten\n- Klauselzahlungen\n- Kredite/Tilgungen\n- Infrastrukturkosten\n\nWarum wird es trotzdem knapp?\nWeil Ausgaben oft monatlich/wöchentlich laufen, während große Einnahmen punktuell kommen.\n\nTipp:\nAnalysiere nicht nur Summe, sondern Timing. Cashflow-Engpässe entstehen häufig durch falsche Verteilung über die Saison.",
				'sort_order' => 86
			],
			[
				'title' => 'FFP für Anfänger: Was löst Risiko wirklich aus?',
				'keywords' => 'ffp anfänger,ffp risiko,warum kritisch,verbandswarnung,ffp erklärung',
				'content' => "FFP-Risiko steigt typischerweise bei:\n- dauerhaft hoher Gehaltsquote\n- negativer Transferbilanz über längere Zeit\n- schwachen wiederkehrenden Einnahmen\n- hoher fixer Kostenlast ohne sportliche Erträge\n\nWas senkt Risiko?\n- Gehaltsstruktur konsolidieren\n- gezielte Verkäufe statt Panikkäufe\n- Sponsoren/Tickets stabilisieren\n- Budgetdisziplin in Transferphasen\n\nMerksatz:\nFFP ist kein Einzelspiel-Test, sondern ein Nachhaltigkeits-Check über Zeit.",
				'sort_order' => 88
			],
			[
				'title' => 'Klauseln und Raten: Versteckte Kosten erkennen',
				'keywords' => 'versteckte kosten,klauseln raten,nachzahlungen,warum plötzlich kosten',
				'content' => "Warum ist das wichtig?\nViele Vereine unterschätzen nicht die Ablöse, sondern die Folgekosten.\n\nTypische versteckte Lasten:\n- leistungsabhängige Boni\n- Weiterverkaufsanteile\n- Ratenzahlungen aus alten Transfers\n- Ausstiegsklausel-Folgen\n\nWas tun?\nPrüfe vor jedem neuen Deal die Summe aller offenen Verpflichtungen. Die echte Transferbelastung ist immer: Heute + später.",
				'sort_order' => 90
			],
			[
				'title' => 'Jugendförderung von A bis Z',
				'keywords' => 'jugendförderung,wie fördere ich jugendspieler,jugend plan,entwicklung jugend',
				'content' => "Komplettplan Jugend:\n1) Kontinuierlich scouten (nicht nur einmal pro Saison).\n2) Talente nach Positionsbedarf clustern.\n3) Für Top-Talente klare Minutenziele definieren.\n4) Passendes Training + passende Einsätze kombinieren.\n5) Früh entscheiden: fördern, verleihen oder verkaufen.\n\nAuswirkungen:\nGute Jugendarbeit senkt Transferdruck und verbessert mittel- bis langfristig Finanzen und Kaderqualität.\n\nFehler:\nTalente ohne Plan im Kader parken. Entwicklung braucht Struktur.",
				'sort_order' => 92
			],
			[
				'title' => 'Jugendcamp: Was ist das und wo finde ich es?',
				'keywords' => 'jugendcamp,wo finde ich jugendcamp,youth camp,nachwuchscamp',
				'content' => "Wo finde ich das?\nMenü > Büro > Jugendbereich > Jugendcamp.\n\nWas ist das?\nDas Jugendcamp ist ein strukturierter Baustein, um Nachwuchsspieler systematisch zu gewinnen und zu entwickeln.\n\nAuswirkungen:\nEin gut geführtes Jugendcamp erhöht mittelfristig die Talentdichte und reduziert teuren Transferbedarf.\n\nWann ist es sinnvoll?\nWenn dein Verein eine langfristige Kaderstrategie verfolgt und nicht nur kurzfristig einkauft.",
				'sort_order' => 93
			],
			[
				'title' => 'Jugendcamp richtig aufbauen',
				'keywords' => 'jugendcamp aufbauen,jugendcamp starten,jugendcamp bauen',
				'content' => "Schritt-für-Schritt:\n1) Finanzlage prüfen (Camp hat Aufbau- und Folgekosten).\n2) Zielprofile definieren (welche Positionen fehlen in 1 bis 2 Saisons?).\n3) Camp aktivieren und regelmäßig auswerten.\n4) Talente mit Entwicklungsplan in die Pipeline übernehmen.\n\nAuswirkungen:\nFalscher Camp-Betrieb bindet Geld ohne Ertrag. Richtiger Betrieb liefert dauerhaft Kaderwert.\n\nTipp:\nCamp nie isoliert betrachten, sondern immer zusammen mit Scouting, Jugendspielen und späterem Einsatzpfad.",
				'sort_order' => 93
			],
			[
				'title' => 'Jugendcamp Kosten und Nutzen',
				'keywords' => 'jugendcamp kosten,jugendcamp lohnt sich,jugendcamp nutzen',
				'content' => "Kosten:\nAufbau + laufender Betrieb + indirekt Zeit bis Ertrag.\n\nNutzen:\nBessere Talentbasis, geringerer Transferdruck, potenzielle Verkaufserlöse.\n\nWie beurteilen?\nNicht in einem Spieltag denken. Jugendcamp ist ein mittel- bis langfristiges Investment.\n\nDaumenregel:\nWenn dein Budget nur knapp für Kernkosten reicht, zuerst Stabilität schaffen, dann Camp offensiv ausbauen.",
				'sort_order' => 93
			],
			[
				'title' => 'Jugendcamp mit Scouting kombinieren',
				'keywords' => 'jugendcamp scouting kombi,nachwuchs pipeline',
				'content' => "Bestes Setup:\nJugendcamp + regelmäßiges Scouting + klare Entwicklungsrollen.\n\nWarum?\nCamp allein erzeugt Potenzial, Scouting schärft Auswahl, Einsatzplanung macht daraus echte Spielerentwicklung.\n\nPraxis:\nDefiniere pro Saison wenige klare Nachwuchsziele statt viele parallele Experimente.",
				'sort_order' => 93
			],
			[
				'title' => 'Scouting-Berichte richtig lesen',
				'keywords' => 'scouting bericht lesen,scout report,bewertung talent,interpretation scouting',
				'content' => "So liest du Scoutinfos richtig:\n- nicht nur Einzelwert betrachten\n- Position + Rolle + Entwicklungspfad zusammen bewerten\n- Risiko/Unsicherheit einkalkulieren\n\nAuswirkungen:\nWer Reports isoliert liest, kauft oft den falschen Spielertyp.\n\nTipp:\nImmer gegen deinen Kaderbedarf spiegeln: Was bringt dir das Talent in 6 bis 12 Monaten konkret?",
				'sort_order' => 94
			],
			[
				'title' => 'Ticketpreise richtig einstellen (ohne Zuschauerverlust)',
				'keywords' => 'ticketpreise einstellen,zuschauerverlust,eintrittspreise tipps,preismodell',
				'content' => "Grundprinzip:\nPreis und Auslastung wirken zusammen. Höchster Preis ist nicht automatisch höchster Ertrag.\n\nVorgehen:\n- In kleinen Schritten anpassen\n- nach jedem Heimspiel Auslastung/Ertrag vergleichen\n- je Wettbewerb eigene Preislogik nutzen\n\nAuswirkungen:\nZu aggressive Preissprünge kosten Fanbindung und wiederkehrende Erlöse.\n\nZiel:\nStabiles Gleichgewicht aus Auslastung, Stimmung und Umsatz.",
				'sort_order' => 96
			],
			[
				'title' => 'Sponsoren strategisch managen',
				'keywords' => 'sponsor strategie,sponsor wechseln,sponsorvertrag optimieren,sponsor tipps',
				'content' => "Strategie statt Zufall:\nSponsoren sind ein Kernpfeiler wiederkehrender Erlöse.\n\nSo optimierst du:\n- Laufzeiten staffeln\n- Vertragsbedingungen mit Saisonzielen abgleichen\n- nicht nur auf Maximalbetrag schauen, sondern auf Planbarkeit\n\nAuswirkungen:\nGute Sponsorstruktur reduziert Druck, Spieler unter Wert verkaufen zu müssen.",
				'sort_order' => 98
			],
			[
				'title' => 'Stadionausbau: Wann lohnt sich welcher Schritt?',
				'keywords' => 'stadionausbau wann lohnt,kapazität erhöhen,stadion investition',
				'content' => "Entscheidungsrahmen:\nAusbau lohnt sich, wenn Nachfrage dauerhaft hoch ist und Finanzierung stabil bleibt.\n\nCheckliste:\n- Heimspielauslastung über mehrere Spiele\n- verfügbare Liquidität + Reserven\n- laufende Kredit-/Ratenlast\n- sportliche Perspektive\n\nAuswirkungen:\nRichtiger Ausbau erhöht langfristig Einnahmen. Falsches Timing erzeugt Cashflowstress.",
				'sort_order' => 100
			],
			[
				'title' => 'Fanshop: Produktion, Bestand und Marge',
				'keywords' => 'fanshop erklärung,produktion bestand,marge fanartikel,shop tipps',
				'content' => "Wie funktioniert es?\nDer Fanshop verbindet Angebot, Nachfrage und Timing.\n\nWichtig:\n- zu wenig Bestand = verpasste Erlöse\n- zu viel Bestand = Kapitalbindung\n\nPraxis:\nPlane Bestand auf Heimspielphasen und Fanstimmung. Erfolg + gute Stimmung erhöhen Nachfrage, deshalb regelmäßig nachsteuern.",
				'sort_order' => 102
			],
			[
				'title' => 'Börse/Aktien für Anfänger',
				'keywords' => 'manager-börse anfänger,aktien anfänger,kaufen,verkaufen,depot,privatvermögen',
				'content' => "So startest du:\n1) Prüfe dein verfügbares Privatvermögen.\n2) Wähle einen gelisteten Verein, den du nicht selbst führst.\n3) Lege die Stückzahl fest und kaufe zum aktuellen Systemkurs.\n4) Beobachte Kurschart und Ereignisse.\n5) Verkaufe später zum dann gültigen Kurs.\n\nGewinne und Verluste betreffen nur dein persönliches Depot. Das Vereinsbudget bleibt unverändert.",
				'sort_order' => 104
			],
			[
				'title' => 'Kalendersteuerung: Englische Wochen überleben',
				'keywords' => 'englische wochen,kalendersteuerung,belastungssteuerung,rotation plan',
				'content' => "Problem:\nViele Spiele in kurzer Zeit senken Frische und erhöhen Verletzungsrisiko.\n\nLösung:\n- Rotation früh planen\n- Kernspieler dosiert einsetzen\n- Training anpassen\n- Prioritäten je Wettbewerb setzen\n\nAuswirkungen:\nGute Kalendersteuerung bringt über Saison oft mehr Punkte als kurzfristige All-in-Aufstellungen.",
				'sort_order' => 106
			],
			[
				'title' => 'Matchanalyse: Wie verbessere ich mein Team nach Spielen?',
				'keywords' => 'matchanalyse,spielanalyse,was verbessern nach spiel,taktik lernen',
				'content' => "Nach jedem Spiel prüfen:\n- Wo entstanden gegnerische Chancen?\n- Welche Zone war bei dir instabil?\n- Wer fiel durch Fitness-/Formabfall auf?\n\nRegel:\nNicht alles ändern. Immer nur wenige Stellschrauben anpassen und Wirkung über mehrere Spiele beobachten.\n\nZiel:\nSystematisch lernen statt emotional reagieren.",
				'sort_order' => 108
			],
			[
				'title' => 'Nachrichten, Alerts und Fristen verstehen',
				'keywords' => 'alerts,nachrichten fristen,deadline,was ist wichtig im postfach',
				'content' => "Warum wichtig?\nIm Postfach laufen viele zeitkritische Infos zusammen (Verträge, Finanzen, Systemmeldungen).\n\nAuswirkungen:\nÜbersehene Fristen führen oft zu teuren Fehlern.\n\nTipp:\nArbeite Nachrichten nach Priorität ab: zuerst Fristen, dann Finanzhinweise, dann allgemeine Infos.",
				'sort_order' => 110
			],
			[
				'title' => 'Support-Ticket richtig schreiben (mit schneller Lösung)',
				'keywords' => 'ticket schreiben,bug melden richtig,support anfrage,hilfe anfrage',
				'content' => "Best Practice Ticket:\n1) Seite/Funktion nennen\n2) Schritt-für-Schritt Reproduktion\n3) Erwartetes Ergebnis\n4) Tatsächliches Ergebnis\n5) Zeitpunkt und ggf. Kontext\n\nWarum?\nJe reproduzierbarer dein Ticket, desto schneller kann das Problem gefixt werden.",
				'sort_order' => 112
			],
			[
				'title' => 'Cronjobs: Welche Jobs machen was?',
				'keywords' => 'welcher cronjob wofür,aitrans extransf stats sim,job bedeutung',
				'content' => "Überblick:\n- aitrans: KI erzeugt/aktualisiert Transfermarktaktivitäten.\n- extransf: offene Transfers werden ausgeführt.\n- stats: Statistiken/abgeleitete Werte aktualisieren.\n- sim: Simulation von Spielbetrieb.\n\nWichtig:\nFalsche Reihenfolge oder Ausfälle erzeugen inkonsistente Anzeigen.\n\nFür Betreiber:\nJobs regelmäßig prüfen und stabil takten.",
				'sort_order' => 114
			],
			[
				'title' => 'Warum verliere ich oft trotz starkem Kader?',
				'keywords' => 'warum verliere ich trotz starkem kader,starker kader aber schlecht,hilfe leistung',
				'content' => "Häufige Ursachen:\n- schlechte Chemie durch Rollen-/Positionsmix\n- unausgewogene Taktik zum Kaderprofil\n- Überbelastung und sinkende Fitness\n- instabile Kabine/Moral\n- fehlende Anpassung an Gegnerprofil\n\nLösung:\nArbeite in Reihenfolge:\n1) Struktur stabilisieren\n2) Belastung senken\n3) Taktik vereinfachen\n4) nur gezielte Transfers",
				'sort_order' => 116
			],
			[
				'title' => 'Warum fehlt mir immer Budget?',
				'keywords' => 'warum kein budget,budget fehlt,immer pleite,finanzprobleme',
				'content' => "Typische Gründe:\n- Gehaltsquote zu hoch\n- zu viele Raten/Klauseln parallel\n- einmalige Erlöse überschätzt\n- keine stabile Sponsor-/Ticketbasis\n\nGegenmaßnahmen:\n- Lohnstruktur bereinigen\n- teure Kaderrollen abbauen\n- Verkäufe mit Wiederholbarkeit planen\n- Prognose monatlich kontrollieren\n\nMerksatz:\nBudgetproblem ist meist Strukturproblem, nicht Einzelproblem.",
				'sort_order' => 118
			],
			[
				'title' => 'Kompletter Beginner-Fahrplan für eine Saison',
				'keywords' => 'beginner fahrplan,saison plan,anfänger saison,roadmap manager',
				'content' => "Phase 1 (Saisonstart):\nKader sortieren, Verträge prüfen, Grundformation festlegen.\n\nPhase 2 (frühe Spieltage):\nTaktik stabilisieren, Training kalibrieren, Finanzen tracken.\n\nPhase 3 (Mitte):\nRotation für Belastung, gezielte Transfers, Jugend einbinden.\n\nPhase 4 (Finale):\nZiele priorisieren, Risiko in Finanzen/FFP reduzieren, Kader für nächste Saison vorbereiten.\n\nSo bleibst du stabil:\nNicht alles gleichzeitig optimieren. Jede Phase hat klare Schwerpunkte.",
				'sort_order' => 120
			],
			[
				'title' => 'FFP-Risiko-Level im Detail erklärt',
				'keywords' => 'ffp risiko level,ffp status farben,kritisch ffp',
				'content' => "Was ist das?\nDer Risiko-Level zeigt, wie gefährdet dein Verein aus FFP-Sicht ist.\n\nWie lesen?\nNiedrig = stabil. Mittel = Beobachtung. Hoch = akute Gegenmaßnahmen nötig.\n\nWas erhöht Risiko?\n- hohe Gehaltsquote\n- negative Transferbilanz\n- sinkende wiederkehrende Einnahmen\n\nWas senkt Risiko?\n- Lohnstruktur bereinigen\n- gezielte Verkäufe\n- klare Budgetdisziplin.",
				'sort_order' => 122
			],
			[
				'title' => 'FFP-Balance vs Kontostand',
				'keywords' => 'ffp balance vs konto,warum trotz geld ffp problem',
				'content' => "Wichtig zu verstehen:\nKontostand ist Liquidität heute. FFP-Balance ist Nachhaltigkeit über den Zeitraum.\n\nDeshalb kann es sein:\nDu hast Geld auf dem Konto, aber FFP ist trotzdem kritisch (z. B. wegen Kostenstruktur und Transferprofil).\n\nMerksatz:\nLiquide sein ist gut. FFP-konform sein ist dauerhaft überlebenswichtig.",
				'sort_order' => 124
			],
			[
				'title' => 'Szenarien lesen: Best, Realistisch, Worst',
				'keywords' => 'best case realistisch worst case,prognose szenarien lesen',
				'content' => "Best Case:\nOptimale sportliche Entwicklung + höhere Erlöse.\n\nRealistisch:\nAktueller Trend ohne extreme Sonderereignisse.\n\nWorst Case:\nSchwächere Ergebnisse + ausbleibende Zusatzerlöse + mögliche Mehrkosten.\n\nPraxis:\nPlane Entscheidungen auf Realistisch, aber prüfe immer, ob Worst Case überlebbar ist.",
				'sort_order' => 126
			],
			[
				'title' => 'Fixkosten und Runway verstehen',
				'keywords' => 'fixkosten runway,monatliche kostenreichweite,burn rate',
				'content' => "Runway bedeutet:\nWie lange dein Budget bei aktueller Kostenstruktur reicht.\n\nFixkosten sind vor allem:\nGehälter, laufende Verpflichtungen, infrastrukturelle Dauerlasten.\n\nWarum wichtig?\nWenn Runway schrumpft, musst du früh handeln (Kosten senken, Einnahmen stabilisieren), nicht erst beim Notstand.",
				'sort_order' => 128
			],
			[
				'title' => 'Transferkosten-Check vor jedem Deal',
				'keywords' => 'transfer kosten checkliste,gesamtpaket transfer',
				'content' => "Checkliste vor Unterschrift:\n1) Ablöse\n2) Gehalt\n3) Boni/Prämien\n4) Klauseln\n5) Raten\n6) FFP-Effekt\n\nNur wenn alle 6 Punkte tragbar sind, ist ein Transfer sauber geplant.\n\nFehler:\nNur auf Ablöse schauen und die Folgekosten ignorieren.",
				'sort_order' => 130
			],
			[
				'title' => 'Ratenzahlungen als Budgetfalle',
				'keywords' => 'raten budgetfalle,installments problem,zu viele raten',
				'content' => "Warum kritisch?\nRaten wirken harmlos beim Kauf, summieren sich aber über Zeit.\n\nFolge:\nMehrere alte Deals blockieren zukünftige Handlungsspielräume.\n\nTipp:\nMaximalanzahl paralleler Raten intern festlegen und strikt einhalten.",
				'sort_order' => 132
			],
			[
				'title' => 'Leistungsklauseln prognostizieren',
				'keywords' => 'leistungsklauseln prognose,bonuszahlungen abschätzen',
				'content' => "So schätzt du Klauselrisiko:\n- Welche Trigger sind realistisch?\n- Welche Spieler/Teamziele liegen nahe?\n- Wie hoch wäre die Auszahlung im Erfolgsfall?\n\nPraxis:\nLege einen Risikopuffer im Budget an, wenn mehrere Trigger gleichzeitig wahrscheinlich sind.",
				'sort_order' => 134
			],
			[
				'title' => 'Stadionausbau: klassisch vs modular',
				'keywords' => 'klassisch modular stadion,welcher ausbau',
				'content' => "Klassisch:\nHäufig klarer Großschritt, planbar, aber kapitalintensiv.\n\nModular:\nKleinere Schritte, flexibler, dafür längere Ausbaukurve.\n\nEntscheidung:\nBei unsicherer Nachfrage modular. Bei stabil hoher Auslastung klassischer größerer Schritt möglich.",
				'sort_order' => 136
			],
			[
				'title' => 'Vereinsgelände Build-Order für Anfänger',
				'keywords' => 'vereinsgelände build order,campus build order,stadionumfeld build order,reihenfolge umfeld',
				'content' => "Empfehlung:\n1) Maßnahmen mit direktem Spieltags-/Nachfrageeffekt\n2) Maßnahmen mit Entwicklungs-/Scoutingnutzen\n3) Premium-/Komfortfeatures\n\nWarum so?\nFrühe Wirkung auf Einnahmestabilität und Kaderwert ist für Anfänger wichtiger als Prestigeprojekte.",
				'sort_order' => 138
			],
			[
				'title' => 'Infrastruktur-Strafen vermeiden',
				'keywords' => 'infrastruktur strafe,punktabzug stadion,verbandsauflage',
				'content' => "Risiko:\nUnzureichende Infrastruktur kann zu Auflagen oder Sanktionen führen.\n\nSchutz:\n- Mindeststandards früh sichern\n- Fristen beachten\n- Investitionen nicht komplett aufschieben\n\nWichtig:\nPrävention ist billiger als Strafe plus sportlicher Schaden.",
				'sort_order' => 140
			],
			[
				'title' => 'Sponsoren-Slots und ihre Rolle',
				'keywords' => 'sponsor slots,hauptsponsor ausrüster premium sponsor',
				'content' => "Nicht jeder Sponsorvertrag ist gleich:\nUnterschiedliche Slots bedeuten unterschiedliche Wirkung auf Stabilität und Potenzial.\n\nStrategie:\nBaue ein ausgewogenes Sponsorportfolio statt nur auf einen Mega-Deal zu setzen.",
				'sort_order' => 142
			],
			[
				'title' => 'Sponsoren verhandeln ohne Risiko',
				'keywords' => 'sponsor verhandeln tipps,sicher verhandeln',
				'content' => "Sicher verhandeln heißt:\nNicht nur Maximalwert jagen, sondern Laufzeit, Sicherheit und Planbarkeit beachten.\n\nPraktisch:\nMittelgute, verlässliche Deals sind für Anfänger oft besser als hochriskante Topangebote.",
				'sort_order' => 144
			],
			[
				'title' => 'Fanshop-Margen und Preisstrategie',
				'keywords' => 'fanshop marge,preisstrategie fanshop',
				'content' => "Ziel:\nNicht maximaler Preis, sondern stabiler Gewinn bei passender Nachfrage.\n\nArbeitsweise:\nPreise schrittweise testen, Verkäufe beobachten, Bestand dynamisch anpassen.\n\nFehler:\nEinmal einstellen und nie wieder optimieren.",
				'sort_order' => 146
			],
			[
				'title' => 'Fanshop-Bestand richtig planen',
				'keywords' => 'fanshop bestand planen,stockout overstock',
				'content' => "Stockout = Umsatzverlust.\nOverstock = gebundenes Kapital.\n\nLösung:\nBestände an Heimspielrhythmus und Nachfrage koppeln. Nach größeren Formschwankungen neu kalibrieren.",
				'sort_order' => 148
			],
			[
				'title' => 'Fan-Ecosystem: Stimmung aktiv steuern',
				'keywords' => 'fan ecosystem stimmung,fanstimmung verbessern',
				'content' => "Stimmung entsteht aus Leistung, Kommunikation und Clubentwicklung.\n\nAuswirkungen:\nBessere Stimmung kann indirekt wirtschaftliche Hebel stärken.\n\nPraxis:\nKrisenphasen sportlich und strukturell aktiv managen statt nur kurzfristige Panikentscheidungen.",
				'sort_order' => 150
			],
			[
				'title' => 'Teamhierarchie und Führungsgruppen',
				'keywords' => 'führungsgruppe teamhierarchie,leader einfluss',
				'content' => "Jede Mannschaft hat ein internes Machtgefüge.\n\nAuswirkung:\nUnruhe bei einflussreichen Spielern kann Gesamtleistung deutlich schwächen.\n\nTipp:\nKernspieler früh einbinden, klare Rollen kommunizieren, Konflikte nicht ignorieren.",
				'sort_order' => 152
			],
			[
				'title' => 'Dressing-Room-Rettungsplan',
				'keywords' => 'kabine retten,moral stabilisieren',
				'content' => "7-Tage-Notfallplan:\n1) Kaderrollen stabilisieren\n2) unnötige Härteentscheidungen pausieren\n3) verlässliche Startelf-Achse nutzen\n4) Training nicht überziehen\n5) Fokus auf Ergebnisse und Ruhe\n\nZiel:\nSchnell wieder Stabilität statt hektischer Komplettumbau.",
				'sort_order' => 154
			],
			[
				'title' => 'Trainingswoche richtig planen',
				'keywords' => 'trainingswoche planen,slots training',
				'content' => "Prinzip:\nBelastung und Regeneration müssen zum Spielkalender passen.\n\nIn dichten Wochen:\nMehr Frische und Matchvorbereitung.\n\nIn ruhigen Wochen:\nMehr Entwicklungs- und Schwerpunktarbeit.",
				'sort_order' => 156
			],
			[
				'title' => 'Übertraining erkennen und stoppen',
				'keywords' => 'übertraining erkennen,zu hohe trainingslast',
				'content' => "Warnsignale:\nSinkende Frische, Leistungseinbruch, steigende Ausfallgefahr.\n\nSofortmaßnahmen:\nIntensität reduzieren, Rotation erhöhen, Prioritäten auf Stabilität setzen.",
				'sort_order' => 158
			],
			[
				'title' => 'Injury-Stack: Warum verletzen sich Spieler?',
				'keywords' => 'warum verletzungen,injury stack,verletzungsrisiko',
				'content' => "Verletzungsrisiko steigt meist durch Kombination aus:\nBelastung + Dichte + Fitness + individuellem Kontext.\n\nDeshalb:\nNicht nur einen Faktor fixen, sondern Gesamtsystem steuern (Training, Rotation, Einsatzminuten).",
				'sort_order' => 160
			],
			[
				'title' => 'Jugendscouting mit System',
				'keywords' => 'jugendscouting system,missionen scouting',
				'content' => "Erfolgsmodell:\nRegelmäßige Missionen, klare Zielprofile pro Position, späterer Einsatzplan schon vor Vertragsentscheidung.\n\nFehler:\nNur nach Talentlabel handeln, ohne Entwicklungs- und Spielzeitpfad.",
				'sort_order' => 162
			],
			[
				'title' => 'Scout-Berichte und Unsicherheit',
				'keywords' => 'scout bericht unsicherheit,scout fehler',
				'content' => "Scout-Berichte sind Entscheidungshilfe, keine absolute Wahrheit.\n\nPraxis:\nMehrere Indikatoren kombinieren: Profilfit, Entwicklungstrend, Kaderbedarf, Finanzspielraum.",
				'sort_order' => 164
			],
			[
				'title' => 'Jugend-Softcap und Entwicklungstempo',
				'keywords' => 'jugend softcap,entwicklung tempo jugend',
				'content' => "Warum langsamer trotz Talent?\nMit steigendem Niveau wird Fortschritt oft teurer und langsamer.\n\nLösung:\nGezielte Minuten, individuelles Training und passende Wettbewerbe kombinieren.",
				'sort_order' => 166
			],
			[
				'title' => 'Jugendmarkt: Kaufen oder selbst fördern?',
				'keywords' => 'jugendmarkt kaufen oder fördern,make or buy youth',
				'content' => "Kaufen lohnt, wenn Zeitdruck hoch ist.\nSelbst fördern lohnt, wenn Struktur und Geduld vorhanden sind.\n\nBeste Strategie:\nHybridmodell aus 1 bis 2 gezielten Käufen plus eigener Pipeline.",
				'sort_order' => 168
			],
			[
				'title' => 'Friendlies sinnvoll einsetzen',
				'keywords' => 'freundschaftsspiele nutzen,testspiele sinnvoll',
				'content' => "Nutzen:\nRotation, Formaufbau, Taktiktests.\n\nNicht nutzen für:\nSinnlose Belastung ohne klaren Zweck.\n\nRegel:\nJedes Testspiel braucht ein Lernziel (z. B. neue Rolle, Fitnessaufbau, Formcheck).",
				'sort_order' => 170
			],
			[
				'title' => 'Internationale Wettbewerbe planen',
				'keywords' => 'international planen,cl el ecl strategie',
				'content' => "Mehr Wettbewerb = mehr Chance + mehr Belastung.\n\nPlan:\nKaderbreite aufbauen, Reise-/Spielrhythmus berücksichtigen, Prioritäten pro Phase setzen.",
				'sort_order' => 172
			],
			[
				'title' => 'Sportgericht: Ablauf und Verhalten',
				'keywords' => 'sportgericht ablauf,beschwerde einreichen,statement',
				'content' => "Ablauf:\nBeschwerde/Statement -> Prüfung -> Entscheidung.\n\nFür dich wichtig:\nSachlich, vollständig, reproduzierbar argumentieren. Emotionale Kurzmeldungen helfen selten.",
				'sort_order' => 174
			],
			[
				'title' => 'Föderationsfonds und Verbandsentscheidungen',
				'keywords' => 'föderationsfonds,verbandsmittel,verbandsentscheidung',
				'content' => "Verbandsentscheidungen können finanzielle und sportliche Folgen haben.\n\nTipp:\nRegulatorische Themen nicht ignorieren. Sie beeinflussen oft indirekt Budget und Wettbewerbsfähigkeit.",
				'sort_order' => 176
			],
			[
				'title' => 'Social Feed, Gerüchte und Informationsqualität',
				'keywords' => 'social feed gerüchte,wie verlässlich infos',
				'content' => "Nicht jede Info ist gleich belastbar.\n\nVorgehen:\nGerüchte als Signal nutzen, aber Entscheidungen auf harte Daten stützen (Form, Finanzen, Kaderbedarf).",
				'sort_order' => 178
			],
			[
				'title' => 'A-Z Masterplan: Verein langfristig aufbauen',
				'keywords' => 'a bis z masterplan,langfristiger aufbau verein,komplettstrategie',
				'content' => "Langfristig erfolgreich bist du, wenn 5 Bereiche zusammenpassen:\n1) Kaderstruktur\n2) Taktik-/Trainingssystem\n3) Finanzdisziplin\n4) Jugendpipeline\n5) Infrastruktur/Sponsoring\n\nWenn ein Bereich dauerhaft schwach bleibt, bremst er alle anderen.\n\nArbeitsweise:\nJede Saison klar priorisieren, Fortschritt messen, nicht impulsiv alles gleichzeitig ändern.",
				'sort_order' => 180
			],
			[
				'title' => 'FAQ Aufstellung: Warum ist mein Team trotz hoher Stärke instabil?',
				'keywords' => 'aufstellung instabil,trotz staerke schlecht,warum aufstellung schlecht',
				'content' => "Häufige Gründe:\n- zu viele Spieler auf Nebenpositionen\n- Rollen passen nicht zur Formation\n- fehlende Balance zwischen Defensive und Offensive\n\nSofortcheck:\n1) zentrale Achse stabilisieren\n2) Positionstreue erhöhen\n3) Formation 3 bis 5 Spiele konstant halten",
				'sort_order' => 182
			],
			[
				'title' => 'FAQ Aufstellung: Wo stelle ich Standardschützen ein?',
				'keywords' => 'standardschuetzen wo,ecken freistoss elfer einstellen',
				'content' => "Pfad:\nBüro > Aufstellung.\nDort findest du die Standardrollen (Ecken/Freistöße/Elfmeter) im Aufstellungs-/Taktikbereich.\n\nTipp:\nNicht nur den besten Gesamtspieler nehmen, sondern je Standard den passenden Spezialisten.",
				'sort_order' => 183
			],
			[
				'title' => 'FAQ Taktik: Welche Formation ist für Anfänger am sichersten?',
				'keywords' => 'anfänger formation,sicheres system 442 4231',
				'content' => "Für Beginner sind balancierte Systeme meist am stabilsten (z. B. 4-4-2 oder 4-2-3-1).\n\nWarum?\nKlare Rollen, gute Restverteidigung, weniger Extremrisiken.\n\nRegel:\nLieber ein stabiles System gut trainieren als jede Woche ein neues testen.",
				'sort_order' => 184
			],
			[
				'title' => 'FAQ Transfer: Warum wird mein Gebot abgelehnt?',
				'keywords' => 'gebot abgelehnt warum,transfer angebot abgelehnt',
				'content' => "Ablehnungsgründe sind oft:\n- Gesamtpaket zu schwach (Ablöse + Gehalt + Boni)\n- Spieler/Club sieht keinen sportlichen Mehrwert\n- Konkurrenzangebote besser\n\nTipp:\nErhöhe nicht blind nur die Ablöse. Verbessere das Gesamtpaket kontrolliert.",
				'sort_order' => 185
			],
			[
				'title' => 'FAQ Transfer: Wie viele Angebote gleichzeitig sind sinnvoll?',
				'keywords' => 'wie viele angebote gleichzeitig,transfer parallel',
				'content' => "Beginner-Regel:\nNur so viele parallele Deals, wie dein Budget im Worst Case tragen kann.\n\nSonst passiert:\nDu bindest dich an mehrere teure Szenarien und verlierst finanzielle Kontrolle.",
				'sort_order' => 186
			],
			[
				'title' => 'FAQ Jugend: Wann soll ich ein Talent hochziehen?',
				'keywords' => 'wann jugend hochziehen,promotion u19',
				'content' => "Hochziehen, wenn:\n- sportliche Rolle vorhanden ist\n- Einsatzminuten realistisch sind\n- Kaderplatz nicht nur symbolisch ist\n\nFehler:\nTalent früh hochziehen und dann ohne Minuten auf die Bank setzen.",
				'sort_order' => 187
			],
			[
				'title' => 'FAQ Jugendcamp: Warum sehe ich nicht sofort Top-Talente?',
				'keywords' => 'jugendcamp keine talente,warum dauert jugendcamp',
				'content' => "Jugendcamp ist ein Pipeline-System, kein Sofort-Gewinn.\n\nErwartung:\nErtrag über Zeit mit stabiler Struktur.\n\nHebel:\nRegelmäßigkeit, Scouting-Kombi, klarer Entwicklungsplan.",
				'sort_order' => 188
			],
			[
				'title' => 'FAQ Training: Warum sinkt meine Fitness trotz Training?',
				'keywords' => 'fitness sinkt trotz training,spieler muede training',
				'content' => "Training ohne ausreichende Regeneration erzeugt Überlastung.\n\nLösung:\nIntensität an Spielkalender anpassen, Rotation erhöhen, Belastungsspitzen glätten.",
				'sort_order' => 189
			],
			[
				'title' => 'FAQ Training: Was bringt Einzeltraining wirklich?',
				'keywords' => 'einzeltraining was bringt,lohnt einzeltraining',
				'content' => "Einzeltraining schärft gezielt Profile (z. B. Standardspezialisten).\n\nAm stärksten bei:\n- klar definierten Rollen\n- jungen, entwicklungsfähigen Spielern\n- konsequenter Einsatzplanung parallel zum Training",
				'sort_order' => 190
			],
			[
				'title' => 'FAQ Finanzen: Warum habe ich Plus auf dem Konto, aber Risiko in Prognose?',
				'keywords' => 'konto plus aber risiko,prognose negativ trotz geld',
				'content' => "Weil Prognose zukünftige Lasten einrechnet:\n- Gehälter\n- Raten\n- Klauseln\n- Kredite\n\nDer Kontostand zeigt heute. Die Prognose zeigt die Zukunft.",
				'sort_order' => 191
			],
			[
				'title' => 'FAQ Finanzen: Welche Kennzahl ist am wichtigsten?',
				'keywords' => 'wichtigste finanz kennzahl,welche zahl beachten',
				'content' => "Für Stabilität sind 3 Werte zentral:\n1) Saisonendprognose\n2) Gehaltsquote\n3) FFP-Risiko-Level\n\nWenn alle 3 stabil sind, ist dein Verein finanziell kontrollierbar.",
				'sort_order' => 192
			],
			[
				'title' => 'FAQ FFP: Welche Maßnahmen helfen schnell?',
				'keywords' => 'ffp schnell verbessern,ffp retten',
				'content' => "Schnellmaßnahmen:\n- Gehaltslast reduzieren\n- riskante Neuverpflichtungen stoppen\n- geplante Verkäufe sauber umsetzen\n- wiederkehrende Einnahmen stabilisieren\n\nWichtig:\nEinmalige Noterlöse lösen selten das Strukturproblem.",
				'sort_order' => 193
			],
			[
				'title' => 'FAQ Tickets: Warum fallen Zuschauer trotz guter Ergebnisse?',
				'keywords' => 'zuschauer fallen trotz siege,tickets zu wenig',
				'content' => "Häufiger Grund: Preis/Erlebnis passt nicht zur Fanerwartung.\n\nPrüfe:\n- letzte Preisänderungen\n- Wettbewerbskontext\n- Stadion-/Umfeldfaktoren\n\nTipp:\nIn kleinen Schritten optimieren, nicht mit großen Preissprüngen.",
				'sort_order' => 194
			],
			[
				'title' => 'FAQ Sponsor: Wann sollte ich einen Deal ablehnen?',
				'keywords' => 'sponsor deal ablehnen,wann sponsor nicht annehmen',
				'content' => "Ablehnen, wenn:\n- Bedingungen dein Risiko stark erhöhen\n- Laufzeit unpassend zur Strategie ist\n- Deal kurzfristig gut wirkt, aber mittelfristig blockiert\n\nNicht nur Betrag vergleichen, sondern Gesamtrahmen.",
				'sort_order' => 195
			],
			[
				'title' => 'FAQ Stadion: Erst Kader oder erst Ausbau?',
				'keywords' => 'erst kader oder stadion,ausbau oder transfer',
				'content' => "Standard für Anfänger:\n1) sportliche Basis stabilisieren\n2) Finanzen sichern\n3) dann Ausbau passend zur Nachfrage\n\nZu früher Ausbau kann sportliche Handlungsfähigkeit einschränken.",
				'sort_order' => 196
			],
			[
				'title' => 'FAQ Vereinsgelände: Was bringt mir das konkret?',
				'keywords' => 'vereinsgelände konkret nutzen,campus nutzen,stadionumfeld konkret nutzen,was bringt umfeld genau',
				'content' => "Das Vereinsgelände wirkt als Multiplikator auf Clubökonomie und Entwicklung.\n\nKurz:\nNicht nur Optik, sondern langfristiger Strukturhebel.\n\nBestes Timing:\nWenn Kernprozesse (Kader, Finanzen, Spielbetrieb) bereits stabil laufen.",
				'sort_order' => 197
			],
			[
				'title' => 'FAQ Fanshop: Warum verkaufe ich plötzlich weniger?',
				'keywords' => 'fanshop verkauft weniger warum,shop einbruch',
				'content' => "Mögliche Ursachen:\n- falscher Bestand\n- Preis nicht marktgerecht\n- schwächere Fanstimmung\n\nVorgehen:\nBestand, Preis und Saisonphase gemeinsam prüfen und nachjustieren.",
				'sort_order' => 198
			],
			[
				'title' => 'FAQ Börse: Warum ist mein Prozentwert krumm?',
				'keywords' => 'boerse krumme prozente,8 90 9 99 aktien verkauft',
				'content' => "Die Prozentanzeige im Depot ist deine persönliche Rendite: (aktueller Depotwert minus investierter Betrag) geteilt durch den investierten Betrag. Sie ist kein Vereinsanteil.\n\nDezimalwerte entstehen durch unterschiedliche Kaufkurse, Stückzahlen und laufende Kursänderungen. Aktienbesitz verleiht keinerlei Eigentums- oder Stimmrechte am Verein.",
				'sort_order' => 199
			],
			[
				'title' => 'FAQ Börse: Warum kann ich trotz 9,99% nichts mehr verkaufen?',
				'keywords' => 'boerse kann nicht verkaufen,aktien verkaufen fehler,depot verkauf',
				'content' => "Du kannst nur Aktien verkaufen, die sich tatsächlich in deinem persönlichen Depot befinden. Prüfe Stückzahl und ausgewählten Verein.\n\nAktien des aktuell selbst geführten Vereins werden beim Vereinswechsel automatisch zum aktuellen Kurs verkauft; dadurch kann dort kein verkaufbarer Bestand mehr vorhanden sein. Vereinsanteils- oder Stimmrechtsgrenzen gibt es in der Manager-Börse nicht.",
				'sort_order' => 200
			],
			[
				'title' => 'FAQ Friendlies: Warum kann ich kein Testspiel planen?',
				'keywords' => 'kein testspiel moeglich,freundschaftsspiel geht nicht',
				'content' => "Typische Ursachen:\n- Terminfenster blockiert\n- Anfragefristen überschritten\n- organisatorische Restriktionen aktiv\n\nLösung:\nKalender prüfen, früher planen, Alternativfenster nutzen.",
				'sort_order' => 201
			],
			[
				'title' => 'FAQ Nachrichten: Welche Meldungen sind wirklich kritisch?',
				'keywords' => 'welche nachrichten wichtig,kritische meldungen',
				'content' => "Priorität 1:\nFristen, Finanzwarnungen, Vertrags-/Wettbewerbsrelevantes.\n\nPriorität 2:\nallgemeine Hinweise und Kontextinfos.\n\nRegel:\nZeitkritisches zuerst abarbeiten.",
				'sort_order' => 202
			],
			[
				'title' => 'FAQ Support: Wie bekomme ich schneller Hilfe?',
				'keywords' => 'schneller support,hilfe ticket schnell',
				'content' => "Für schnelle Lösung im Ticket:\n- genaue Seite/Funktion\n- Reproduktionsschritte\n- Soll vs Ist\n- Zeitpunkt/Kontext\n\nJe präziser das Ticket, desto schneller der Fix.",
				'sort_order' => 203
			],
			[
				'title' => 'FAQ Cronjobs: Welche Reihenfolge ist sinnvoll?',
				'keywords' => 'cronjob reihenfolge,aitrans extransf stats sim reihenfolge',
				'content' => "Typisch sinnvoll:\n1) aitrans\n2) extransf\n3) sim\n4) stats\n\nWichtig:\nJe nach Serverlogik kann die exakte Reihenfolge variieren, aber Konsistenz ist entscheidend.",
				'sort_order' => 204
			],
			[
				'title' => 'FAQ TV-Geld: Warum schwankt mein TV-Anteil?',
				'keywords' => 'tv anteil schwankt warum,mediengeld variiert',
				'content' => "TV-Erlöse können durch sportliche Entwicklung, Saisonkontext und Regelwerk schwanken.\n\nDeshalb:\nTV-Geld als stabilen Block einplanen, aber nicht als statischen Fixwert behandeln.",
				'sort_order' => 205
			],
			[
				'title' => 'FAQ Wo finde ich Jugendscouting, Jugendcamp und Jugendliga?',
				'keywords' => 'wo jugendscouting,wo jugendliga,wo jugendcamp',
				'content' => "Pfad:\nBüro > Jugendbereich.\nDort findest du in der Regel:\n- Scouting\n- Jugendcamp\n- Jugendspiele/Jugendliga\n\nTipp:\nAlle drei zusammen planen, nicht isoliert nutzen.",
				'sort_order' => 206
			],
			[
				'title' => 'FAQ Wo finde ich FFP, Klauseln und Kreditstatus?',
				'keywords' => 'wo ffp,wo klauseln,wo kredite status',
				'content' => "Pfad:\nBüro > Finanzen.\nDort in den Tabs:\n- FFP\n- Klauseln\n- Kredite\n- Prognose\n\nSo erkennst du früh Risiken und offene Verpflichtungen.",
				'sort_order' => 207
			],
			[
				'title' => 'FAQ ich bin Anfänger: Was mache ich diese Woche konkret?',
				'keywords' => 'anfänger diese woche was tun,quick start woche',
				'content' => "Wochenplan:\nMontag: Kader + Verträge prüfen\nDienstag: Aufstellung/Taktik fixieren\nMittwoch: Training kalibrieren\nDonnerstag: Finanzen + Prognose checken\nFreitag: Gegneranalyse + Matchplan\nWochenende: Spiel + Nachanalyse\n\nSo baust du schnell Struktur auf.",
				'sort_order' => 208
			],
			[
				'title' => 'Wie stelle ich die beste Startelf auf?',
				'keywords' => 'wie stelle ich beste startelf auf,beste startelf aufstellen,wie aufstellen anfänger',
				'content' => "Kurzantwort:\nDie beste Startelf ist nicht nur die mit der höchsten Einzelstärke, sondern die mit der besten Rollenbalance.\n\nSchritte:\n1) Torwart + Innenverteidigung stabilisieren\n2) Zentrale Rollen (6/8/10 oder ähnliche Achse) passend besetzen\n3) Flügel/Spitze nach Spielidee wählen\n4) Fitness/Form gegen Stärke abwägen\n5) Bank für Match-Szenarien planen\n\nErgebnis:\nDu bekommst mehr Konstanz über mehrere Spieltage.",
				'sort_order' => 210
			],
			[
				'title' => 'Wo stelle ich Taktik und Pressing ein?',
				'keywords' => 'wo taktik einstellen,wo pressing einstellen,wo formation ändern',
				'content' => "Pfad:\nBüro > Aufstellung.\n\nDort findest du Formation, taktische Ausrichtung, Pressing-/Linienlogik und Standards.\n\nTipp:\nNur 1 bis 2 Parameter pro Spieltag ändern, sonst wird die Wirkung schwer messbar.",
				'sort_order' => 211
			],
			[
				'title' => 'Wie mache ich einen Transfer Schritt für Schritt?',
				'keywords' => 'wie mache ich transfer schritt für schritt,spieler kaufen wie',
				'content' => "Ablauf:\n1) Bedarf definieren\n2) Kandidaten filtern\n3) Gesamtpaket kalkulieren (Ablöse/Gehalt/Boni/Klauseln/Raten)\n4) Gebot platzieren\n5) Konkurrenz beobachten\n6) Deal finalisieren und Rolle zuweisen\n\nWichtig:\nNur Deals machen, die sportlich und finanziell gleichzeitig passen.",
				'sort_order' => 212
			],
			[
				'title' => 'Wann kommen Jugendspieler im Jugendcamp?',
				'keywords' => 'wann kommen jugendspieler jugendcamp,wann neue talente camp,wie oft jugendcamp',
				'content' => "Jugendspieler erscheinen nicht zwingend täglich, sondern im Camp-Rhythmus der aktiven Prozesse.\n\nWovon hängt es ab?\n- aktiver Camp-Status\n- laufende Camp-/Scoutingprozesse\n- zeitlicher Verlauf (kein Sofortsystem)\n- allgemeine Nachwuchs-/Serverlogik\n\nPraxis:\nCamp regelmäßig prüfen und über Wochen denken, nicht in einzelnen Tagen. Jugendcamp ist eine Pipeline, kein Sofort-Spawn.",
				'sort_order' => 213
			],
			[
				'title' => 'Wie kommen Jugendspieler aus dem Camp genau?',
				'keywords' => 'wie kommen jugendspieler aus camp,wie entstehen camp spieler',
				'content' => "Grundprinzip:\nDas Camp erzeugt Kandidaten über Zeit, die dann bewertet und in die Jugendpipeline übernommen werden.\n\nTypischer Ablauf:\n1) Camp läuft aktiv\n2) Kandidaten tauchen im Camp-/Jugendkontext auf\n3) du prüfst Profil/Fit\n4) du übernimmst oder verwirfst\n5) übernommene Talente brauchen Entwicklungsplan\n\nWichtig:\nNicht jeder Camp-Spieler ist ein Top-Talent. Der Vorteil entsteht durch Menge + Selektion + Förderung.",
				'sort_order' => 214
			],
			[
				'title' => 'Warum kommen im Jugendcamp manchmal keine guten Talente?',
				'keywords' => 'jugendcamp keine guten talente,schlechte camp spieler warum',
				'content' => "Das ist normal.\nJugendförderung arbeitet mit Streuung und Zeit.\n\nWarum passiert das?\n- natürliche Talentverteilung\n- kurzer Betrachtungszeitraum\n- fehlende Kombination mit Scouting/Entwicklungsplan\n\nSo verbesserst du die Trefferquote:\nCamp dauerhaft betreiben, Scouting ergänzen, Talente systematisch nach Bedarf auswählen.",
				'sort_order' => 215
			],
			[
				'title' => 'Wie oft sollte ich Jugendcamp und Scouting checken?',
				'keywords' => 'wie oft jugendcamp prüfen,scouting rhythmus jugend',
				'content' => "Empfehlung:\nMindestens 1 bis 2 feste Checks pro Woche im Spielrhythmus.\n\nWarum?\nSo verpasst du keine relevanten Entwicklungen und reagierst rechtzeitig auf neue Kandidaten.\n\nRegel:\nLieber regelmäßige kurze Kontrollen als seltene große Aktionen.",
				'sort_order' => 216
			],
			[
				'title' => 'Wann soll ich Jugendspieler aus dem Camp hochziehen?',
				'keywords' => 'wann jugendspieler aus camp hochziehen,promotion aus jugendcamp',
				'content' => "Hochziehen, wenn drei Punkte erfüllt sind:\n1) sportliche Rolle im Profikader vorhanden\n2) Einsatzminuten realistisch planbar\n3) finanziell/vertraglich sinnvoll\n\nZu frühes Hochziehen ohne Minuten bremst Entwicklung oft stärker als eine saubere Jugendphase.",
				'sort_order' => 217
			],
			[
				'title' => 'Wo sehe ich Jugendcamp Kosten und Ertrag?',
				'keywords' => 'wo sehe ich jugendcamp kosten,jugendcamp ertrag finanzen',
				'content' => "Kosten findest du über den Finanzbereich in den passenden Ausgabenkategorien (z. B. Jugendcamp).\n\nErtrag zeigt sich meist indirekt:\n- bessere Talentbasis\n- weniger Transferdruck\n- potenzielle spätere Verkaufserlöse\n\nWichtig:\nJugendcamp-Rendite immer mittel- bis langfristig bewerten.",
				'sort_order' => 218
			],
			[
				'title' => 'Wo finde ich TV-Geld, Sponsoren und Ticket-Einnahmen einzeln?',
				'keywords' => 'wo finde ich tv geld einzeln,wo sponsor einnahmen,wo ticket einnahmen',
				'content' => "Pfad:\nBüro > Finanzen.\n\nDort kannst du Einnahmen nach Quellen auswerten (u. a. TV, Sponsoren, Tickets je nach Tab/Detailbereich).\n\nTipp:\nNicht nur Summen vergleichen, sondern auch Entwicklung über Zeit.",
				'sort_order' => 219
			],
			[
				'title' => 'Wie lese ich den FFP-Tab richtig?',
				'keywords' => 'wie lese ich ffp tab,ffp tab verstehen',
				'content' => "In Reihenfolge lesen:\n1) FFP-Balance\n2) Risiko-Level\n3) Transferbilanz\n4) Lohnkostenquote\n5) Prognose\n\nWenn Balance schwach und Risiko hoch ist, sofort Kostenkontrolle + Transferdisziplin priorisieren.",
				'sort_order' => 220
			],
			[
				'title' => 'Warum ist meine Gehaltsquote gefährlich?',
				'keywords' => 'gehaltsquote zu hoch warum gefährlich,lohnkostenquote problem',
				'content' => "Hohe Gehaltsquote macht dein System unflexibel.\n\nFolgen:\n- weniger Spielraum für Transfers\n- höheres FFP-Risiko\n- höherer Druck bei sportlichen Schwankungen\n\nZiel:\nGehälter so steuern, dass wiederkehrende Einnahmen die Struktur sicher tragen.",
				'sort_order' => 221
			],
			[
				'title' => 'Community 2.0, Tippspiel und Privatvermögen',
				'keywords' => 'community 2.0,privatvermögen,tippspiel,manager-börse,ranglisten,community dashboard',
				'content' => "Community 2.0 verbindet Tippspiel, Privatvermögen, Manager-Börse und Ranglisten. Exakte Tipps bringen 3 Punkte, die richtige Tendenz 1 Punkt; private Prämien kommen zusätzlich hinzu.\n\nPrivatvermögen und Vereinsbudget sind getrennte Wirtschaftskreisläufe. Privates Geld kann nicht auf das Vereinskonto überwiesen werden. Im Bonusshop gibt es begrenzte persönliche Saisonboni, keine freie Finanzierung des Vereins.",
				'sort_order' => 223,
				'link_url' => '?page=community',
				'link_label' => 'Community öffnen'
			],
			[
				'title' => 'Mitarbeiterstab und Mitarbeitermarkt',
				'keywords' => 'mitarbeiterstab,mitarbeitermarkt,trainer,scout,jugendscout,mediziner,analyst,markt refresh',
				'content' => "Im Mitarbeiterbereich verwaltest du deinen Stab und den Markt. Rollen besitzen unterschiedliche relevante Attribute: Trainer werden nach Training und Taktik bewertet, Scouts nach Beobachtung, Potenzial und Netzwerk, Mediziner nach Behandlung und Prävention.\n\nAuf dem Markt stehen immer 100 Mitarbeiter bereit. Der Markt wird alle 48 Stunden erneuert. Gehälter werden pro Saison belastet; eine zusätzliche Ablöse gibt es nur, wenn sie die tatsächliche Mitarbeiterlogik vorsieht.",
				'sort_order' => 224,
				'link_url' => '?page=mitarbeiter',
				'link_label' => 'Mitarbeiter öffnen'
			],
			[
				'title' => 'Abwesenheit und Stellvertretung',
				'keywords' => 'abwesenheit,urlaub,stellvertreter,vertretung,berechtigungen,anfrage bestätigen',
				'content' => "Plane eine Abwesenheit mit Von-/Bis-Datum und wähle einen Stellvertreter. Die Vertretung wird erst wirksam, nachdem der andere Manager die Anfrage bestätigt hat.\n\nDu bestimmst über Profile oder einzelne Rechte, ob Aufstellung, Taktik, Training, Kader, Transfers oder Vereinsfunktionen erlaubt sind. Konto-, Rücktritts- und Stellvertreterverwaltung bleiben immer gesperrt. Aktionen des Stellvertreters werden protokolliert.",
				'sort_order' => 225,
				'link_url' => '?page=absence',
				'link_label' => 'Abwesenheit öffnen'
			],
			[
				'title' => 'Manageramt, Rücktritt und Benutzerkonto',
				'keywords' => 'manageramt,rücktritt,verein verlassen,nationalmannschaft verlassen,konto schließen,kündigung',
				'content' => "Vereinsrücktritt, Rücktritt als Nationaltrainer und Kontoschließung sind getrennte Aktionen. Beim Verlassen eines Vereins bleiben Benutzerkonto und Nationalmannschaftsamt aktiv. Beim Nationalteam-Rücktritt bleiben Verein und Konto aktiv.\n\nNur die Kontoschließung beendet alle Ämter und deaktiviert den Zugang. Rücktritte werden in der Karrierehistorie gespeichert; eine neue Übernahme ist frühestens nach der angezeigten Sperrfrist möglich.",
				'sort_order' => 226,
				'link_url' => '?page=cancellation',
				'link_label' => 'Manageramt & Konto öffnen'
			],
			[
				'title' => 'Dynamische Pokale und internationale Wettbewerbe',
				'keywords' => 'internationaler wettbewerb,ligaphase,ko-runde,auslosung,teilnehmerzahl,pokalrunde,freilos',
				'content' => "Pokal- und internationale Wettbewerbe richten Spieltage und K.-o.-Runden nach der tatsächlichen Teilnehmerzahl aus. Die Planung darf nicht von einer festen Teamzahl ausgehen.\n\nNach Abschluss der Ligaphase werden die qualifizierten Teams in eine passende K.-o.-Struktur überführt. Bei nicht passenden Zweierpotenzen berücksichtigt das System Vorrunden oder Freilose und erzeugt anschließend die korrekten Runden und Auslosungen.",
				'sort_order' => 227,
				'link_url' => '?page=international-competition',
				'link_label' => 'Wettbewerbe öffnen'
			],
			[
				'title' => 'Zufallsereignisse 3.0',
				'keywords' => 'zufallsereignis,random event,sonderereignis,finanzereignis,zufriedenheit,frische,kondition',
				'content' => "Zufallsereignisse treten nur bei Managern mit aktivem Verein auf. In den ersten 24 Stunden nach der Registrierung gibt es kein Ereignis; danach gilt das im AdminCenter eingestellte Intervall, standardmäßig 10 Tage. Die Auswahl erfolgt gewichtet und kürzlich erlebte Ereignisse werden zunächst ausgeschlossen.\n\nDer aktuelle Katalog enthält 300 Ereignisse für Finanzen, Spielerzufriedenheit, Frische und Kondition. Zufallsverletzungen und Zufallssperren sind deaktiviert. Spielerwerte bleiben immer im Bereich 1 bis 100.",
				'sort_order' => 228,
				'link_url' => '?page=notifications',
				'link_label' => 'Benachrichtigungen öffnen'
			],
			[
				'title' => 'Wie vermeide ich Budget-Schocks mitten in der Saison?',
				'keywords' => 'budget schock vermeiden,ploetzlich budget weg',
				'content' => "Vorbeugung:\n- offene Raten/Klauseln aktiv überwachen\n- keinen Transfer ohne Worst-Case-Check\n- monatliche Finanzkontrolle als Routine\n- Puffer im Konto lassen\n\nDamit vermeidest du Überraschungen in kritischen Saisonphasen.",
				'sort_order' => 222
			]
		];
	}

	private static function _getConfig(DbConnection $db, $key) {
		try {
			$result = $db->querySelect('config_value', 'supportbot_config', 'config_key = \'%s\'', $key);
			if ($row = $result->fetch_array()) {
				$val = $row['config_value'];
				$result->free();
				return $val ?: '';
			}
			$result->free();
		} catch (Exception $e) {
			// Tabelle existiert evtl. noch nicht
		}
		return '';
	}

	/**
	 * Speichert einen Config-Wert.
	 */
	public static function setConfig(DbConnection $db, $key, $value) {
		self::ensureSchema($db);
		$existing = $db->querySelect('id', 'supportbot_config', 'config_key = \'%s\'', $key);
		if ($existing->fetch_array()) {
			$existing->free();
			$db->queryUpdate(['config_value' => $value], 'supportbot_config', 'config_key = \'%s\'', $key);
		} else {
			$existing->free();
			$db->queryInsert(['config_key' => $key, 'config_value' => $value], 'supportbot_config');
		}
	}

	/**
	 * Alle Themen für Admin-Übersicht.
	 */
	public static function getAllTopics(DbConnection $db) {
		self::ensureSchema($db);
		$result = $db->querySelect('*', 'supportbot_topic', '1=1 ORDER BY sort_order ASC, id ASC');
		$topics = [];
		while ($row = $result->fetch_array()) {
			$topics[] = $row;
		}
		$result->free();
		return $topics;
	}

	/**
	 * Einzelnes Thema laden.
	 */
	public static function getTopicById(DbConnection $db, $id) {
		self::ensureSchema($db);
		$result = $db->querySelect('*', 'supportbot_topic', 'id = %d', $id);
		$row = $result->fetch_array();
		$result->free();
		return $row;
	}

	/**
	 * Thema speichern (Neu oder Update).
	 */
	public static function saveTopic(DbConnection $db, $id, $title, $keywords, $content, $sortOrder = 0, $linkUrl = '', $linkLabel = '') {
		self::ensureSchema($db);
		$data = [
			'title' => $title,
			'keywords' => $keywords,
			'content' => $content,
			'link_url' => self::sanitizeInternalLink($linkUrl),
			'link_label' => mb_substr(trim((string) $linkLabel), 0, 100),
			'sort_order' => (int) $sortOrder
		];
		if ($id) {
			$db->queryUpdate($data, 'supportbot_topic', 'id = %d', $id);
		} else {
			$db->queryInsert($data, 'supportbot_topic');
		}
	}

	/**
	 * Thema löschen.
	 */
	public static function deleteTopic(DbConnection $db, $id) {
		self::ensureSchema($db);
		$db->queryDelete('supportbot_topic', 'id = %d', $id);
	}
}
