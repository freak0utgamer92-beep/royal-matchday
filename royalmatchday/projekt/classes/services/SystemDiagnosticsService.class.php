<?php
/******************************************************
 * Zentrale System-Diagnose: Jobs, Simulation, Logs, Liveticker, Sponsoren.
 ******************************************************/

class SystemDiagnosticsService {
	public static function sponsorPoolsNeedRepair(DbConnection $db) {
		if (!self::tableExists($db, 'sponsor') || !self::columnExists($db, 'sponsor', 'sponsor_type')) {
			return true;
		}
		if (!self::tableExists($db, 'stadium_sponsor')
				|| !self::columnExists($db, 'stadium_sponsor', 'sponsor_type')
				|| !self::columnExists($db, 'stadium_sponsor', 'active')) {
			return true;
		}
		$main = self::countQuery($db, 'sponsor', "sponsor_type = 'main' OR sponsor_type = '' OR sponsor_type IS NULL", null);
		$naming = self::countQuery($db, 'stadium_sponsor', "sponsor_type = 'naming' AND active = 1", null);
		$ads = self::countQuery($db, 'stadium_sponsor', "sponsor_type = 'ads' AND active = 1", null);
		return $main < 1 || $naming < 1 || $ads < 1;
	}

	/**
	 * Turns a technical diagnostic item into an admin-facing action plan.
	 * This is deliberately advisory: only existing, explicitly safe repair
	 * actions are linked. Source files and business data are never changed by
	 * merely opening the diagnosis.
	 *
	 * @return array<string,string|bool>
	 */
	public static function getActionPlan(array $item, $sectionId = '') {
		$level = (string) ($item['level'] ?? 'info');
		$title = (string) ($item['title'] ?? '');
		$detail = (string) ($item['detail'] ?? '');
		$haystack = strtolower($sectionId . ' ' . $title . ' ' . $detail);
		$plan = array(
			'cause' => 'Die Diagnose hat einen abweichenden oder noch nicht bestätigten Zustand erkannt.',
			'check' => 'Öffne die Details und prüfe die dort genannten Klassen, Dateien, Tabellen, Einstellungen oder Laufzeiten.',
			'change' => $level === 'error'
				? 'Behebe den konkreten Fehler und starte anschließend „Erneut prüfen“.'
				: 'Nur anpassen, wenn die Funktion tatsächlich genutzt wird oder der empfohlene Sollwert für deine Installation gelten soll.',
			'action_label' => '',
			'action_url' => '',
			'patch' => '',
			'automatic' => false,
		);

		if (strpos($haystack, 'tabelle fehlt') !== false
				|| strpos($haystack, 'spalte fehlt') !== false
				|| strpos($haystack, 'upgrade noetig') !== false
				|| strpos($haystack, 'datenbank') !== false) {
			$plan['cause'] = 'Eine erwartete Datenbankstruktur fehlt oder eine Migration ist noch offen.';
			$plan['check'] = 'Öffne „Datenbank-Migrationen“ und prüfe die erste offene oder fehlgeschlagene Migration samt Fehlermeldung.';
			$plan['change'] = 'Zuerst alle offenen Migrationen in Reihenfolge ausführen. Nur wenn danach weiterhin eine optionale Struktur fehlt, die sichere DB-Reparatur verwenden.';
			$plan['action_label'] = 'Migrationen öffnen';
			$plan['action_url'] = 'index.php?site=database-migrations';
			$refs = array();
			if (preg_match_all('/(?:Tabelle fehlt|Spalte fehlt\\/Upgrade noetig):\\s*([^\\r\\n]+)/i', $detail, $matches)) {
				$refs = array_values(array_unique(array_map('trim', $matches[1])));
			}
			$plan['patch'] = 'Kein manueller SQL-Patch empfohlen. Die Struktur muss über die zugehörige versionierte Migration ergänzt werden.'
				. (count($refs) ? "\nBetroffene Strukturen:\n- " . implode("\n- ", $refs) : '');
		} elseif (strpos($haystack, 'adminseite fehlt') !== false) {
			$plan['cause'] = 'Die Diagnose kennt eine Adminroute, findet aber deren Seitendatei oder Registrierung nicht.';
			$plan['check'] = 'Prüfe, ob die genannte Datei unter admin/pages vorhanden und die Route in der Admin-Konfiguration registriert ist.';
			$plan['change'] = 'Fehlende Datei aus dem passenden Update-Paket hochladen oder die veraltete Diagnose-/Navigationserwartung entfernen. Nicht blind eine leere Seite anlegen.';
			$plan['action_label'] = 'Dateien prüfen';
			$plan['action_url'] = 'index.php?site=file-compatibility-diagnostics';
			$pages = array();
			if (preg_match_all('/Adminseite fehlt:\\s*([^\\r\\n]+)/i', $detail, $matches)) {
				$pages = array_values(array_unique(array_map('trim', $matches[1])));
			}
			$plan['patch'] = 'Patch-Vorlage: Seitendatei + Route gemeinsam ergänzen. Wenn die Funktion bewusst entfernt wurde, stattdessen den Diagnoseeintrag und Menüpunkt entfernen.'
				. (count($pages) ? "\nErwartete Seitendateien/Routen:\n- admin/pages/" . implode(".php\n- admin/pages/", $pages) . '.php' : '');
		} elseif (strpos($haystack, 'klasse ') !== false && (strpos($haystack, 'fehlt') !== false || strpos($haystack, 'laedt nicht') !== false)) {
			$plan['cause'] = 'Eine benötigte PHP-Klasse fehlt oder kann wegen eines Syntax-/Abhängigkeitsfehlers nicht geladen werden.';
			$plan['check'] = 'Datei- und Kompatibilitätsdiagnose öffnen, die genannte Klassendatei suchen und PHP-Lint beziehungsweise Abhängigkeiten prüfen.';
			$plan['change'] = 'Die korrekte Klassendatei aus dem Update einspielen oder den gemeldeten Ladefehler reparieren. Danach Cache leeren und erneut prüfen.';
			$plan['action_label'] = 'Dateien prüfen';
			$plan['action_url'] = 'index.php?site=file-compatibility-diagnostics';
			$classes = array();
			if (preg_match_all('/Klasse\\s+([^\\s]+)\\s+fehlt/i', $detail, $matches)) {
				$classes = array_values(array_unique(array_map('trim', $matches[1])));
			}
			$plan['patch'] = 'Patch-Vorlage: fehlende Klasse nicht durch einen leeren Stub ersetzen; stattdessen die vollständige Implementierung und ihre Abhängigkeiten ausliefern.'
				. (count($classes) ? "\nBetroffene Klassen:\n- " . implode("\n- ", $classes) : '');
		} elseif (strpos($haystack, 'config') !== false || strpos($haystack, 'einstellung') !== false || strpos($haystack, 'empfohlen:') !== false) {
			$plan['cause'] = 'Eine Einstellung fehlt oder weicht vom empfohlenen Betriebswert ab.';
			$plan['check'] = 'Vergleiche im Detail „Aktuell“ und „empfohlen“. Prüfe vor der Änderung, ob du bewusst eine abweichende Spielregel verwendest.';
			$plan['change'] = 'Den genannten Schlüssel in den Einstellungen anpassen und danach die betroffene Funktion erneut testen.';
			$plan['action_label'] = 'Einstellungen öffnen';
			$plan['action_url'] = 'index.php?site=all_settings';
			$plan['patch'] = 'Kein Code-Patch nötig. Dies ist eine Admin-Einstellung; vorhandene bewusste Abweichungen dürfen bestehen bleiben.'
				. (preg_match('/Aktuell:\\s*([^\\r\\n]+?\\s+—\\s+empfohlen:\\s*[^\\r\\n]+)/i', $detail, $match)
					? "\nKonkreter Sollvergleich: " . trim($match[1])
					: '');
		} elseif (strpos($haystack, 'cron') !== false || strpos($haystack, 'job') !== false || strpos($haystack, 'scheduler') !== false) {
			$plan['cause'] = 'Ein Hintergrundjob ist überfällig, gestoppt, fehlgeschlagen oder seine zentrale Ausführung ist nicht bestätigt.';
			$plan['check'] = 'Im Job-Scheduler letzten Lauf, Fehlertext, Sperre, Wiederholungszeitpunkt und Abhängigkeiten des genannten Jobs prüfen.';
			$plan['change'] = 'Zuerst die konkrete Ursache beheben, dann genau diesen Job einmalig oder alle fälligen Jobs zentral ausführen. Keine parallelen alten Cron-URLs starten.';
			$plan['action_label'] = 'Job-Scheduler öffnen';
			$plan['action_url'] = 'index.php?site=job-scheduler';
			$plan['patch'] = 'Betriebspatch: cron-job.org soll ausschließlich executeScheduler.php mit gültigem sectoken aufrufen.';
		} elseif (strpos($haystack, 'simulation') !== false || strpos($haystack, 'spiel-queue') !== false || strpos($haystack, 'blocked=1') !== false) {
			$plan['cause'] = 'Mindestens ein Spiel ist fällig, blockiert oder nicht vollständig simuliert.';
			$plan['check'] = 'Im Simulation Test die konkret genannten Spiel-IDs, blocked, minutes und den letzten Simulationsfehler prüfen.';
			$plan['change'] = 'Nur veraltete Sperren lösen; danach die zentrale Simulation einmal ausführen und Ergebnis sowie Liveticker kontrollieren.';
			$plan['action_label'] = 'Simulation Test';
			$plan['action_url'] = 'index.php?site=simulationtest';
			$plan['patch'] = 'Kein pauschaler Datenpatch: Spiel-ID und Fehlerursache müssen vor einer Statuskorrektur eindeutig sein.';
		} elseif (strpos($haystack, 'codequalität') !== false || strpos($haystack, 'altdatei') !== false || strpos($haystack, 'string') !== false || strpos($haystack, 'tests') !== false) {
			$plan['cause'] = 'Die Qualitätsanalyse hat technische Schulden oder noch nicht automatisiert abgedeckte Bereiche gefunden.';
			$plan['check'] = 'Auf der Qualitätsseite die konkrete Datei, Trefferzahl oder fehlgeschlagene Smoke-Prüfung öffnen.';
			$plan['change'] = 'Den vorgeschlagenen Bereich einzeln patchen und anschließend PHP-Lint sowie Smoke-Test ausführen. Altdateien nicht automatisch löschen.';
			$plan['action_label'] = 'Codequalität öffnen';
			$plan['action_url'] = 'index.php?site=code-quality-diagnostics';
			$plan['patch'] = 'Patch-Reihenfolge: kritischen Ablauf auswählen → freie Werte durch passenden zentralen Typ ersetzen → Test ergänzen → Diagnose erneut starten.';
		} elseif (strpos($haystack, 'noch einen vertrag mit einem sponsor') !== false) {
			$plan['cause'] = 'Die Aktion wurde korrekt durch die Geschäftsregel für einen bereits laufenden Sponsorvertrag abgelehnt.';
			$plan['check'] = 'Aktiven Vertrag, Restlaufzeit und den gewählten Sponsor-Slot des Vereins prüfen.';
			$plan['change'] = 'Keinen Datenpatch ausführen. Der neue Sponsor kann erst nach Vertragsende oder über eine dafür vorgesehene Vertragsauflösung gewählt werden.';
			$plan['patch'] = 'Kein Sponsor-Grunddaten-Patch erforderlich; vorhandene eigene Sponsor-Daten bleiben unverändert.';
		} elseif (strpos($haystack, 'fehlerklassifikation') !== false || strpos($haystack, 'fehlerjournal') !== false
				|| strpos($haystack, 'infrastrukturfehler') !== false || strpos($haystack, 'nebenfehler') !== false) {
			$plan['cause'] = 'Ein zentral erfasster Fehler ist offen. Kategorie und Wiederholbarkeit bestimmen die weitere Behandlung.';
			$plan['check'] = 'Komponente, Vorgang, technische Meldung, Häufigkeit und Kennzeichnung „vorübergehend“ oder „dauerhaft“ prüfen.';
			$plan['change'] = 'Fach-/Validierungsfehler nicht automatisch wiederholen. Vorübergehende Infrastruktur- oder Nebenfehler begrenzt erneut versuchen. Dauerhafte Infrastrukturfehler zuerst reparieren.';
			$plan['action_label'] = 'Fehlerjournal anzeigen';
			$plan['action_url'] = '#error-governance';
			$plan['patch'] = 'Empfohlenes Muster: Fehler als BusinessRuleException, ApplicationValidationException, InfrastructureException oder SideEffectException auslösen und am zentralen Einstieg über ErrorHandlingService::capture protokollieren.';
		} elseif (strpos($haystack, 'sponsor') !== false) {
			$plan['cause'] = 'Sponsor-Grunddaten oder ein konkreter Vereinsbezug fehlen beziehungsweise sind nicht prüfbar.';
			$plan['check'] = 'Für eine Vereinsprüfung oben eine gültige Verein-ID wählen und Sponsor- sowie Stadion-Sponsor-Grunddaten kontrollieren.';
			$plan['change'] = 'Fehlende Grunddaten über die sichere Sponsor-Aktion ergänzen; bestehende Verträge werden dabei nicht überschrieben.';
			$plan['action_label'] = 'Zu den Reparaturwerkzeugen';
			$plan['action_url'] = '#repair-tools';
			$plan['automatic'] = true;
			$plan['patch'] = 'Sicherer Datenpatch vorhanden: „Sponsor-Grunddaten anlegen“.';
		} elseif (strpos($haystack, 'log') !== false || strpos($haystack, 'fehlerzeilen') !== false || strpos($haystack, 'fatal') !== false) {
			$plan['cause'] = 'Ein Fehlerprotokoll enthält aktuelle oder historische Fehlerzeilen.';
			$plan['check'] = 'Zeitpunkt und neuesten Stacktrace prüfen. Danach die betroffene Seite erneut öffnen und vergleichen, ob ein neuer Eintrag entsteht.';
			$plan['change'] = 'Historische Frontend-Einträge erst nach erfolgreichem Gegencheck archivieren. Aktuelle Fehler müssen am ersten projektnahen Stacktrace behoben werden.';
			$plan['action_label'] = 'Zu den Reparaturwerkzeugen';
			$plan['action_url'] = '#repair-tools';
			$plan['automatic'] = true;
			$plan['patch'] = 'Kein automatischer Code-Patch aus einem Stacktrace. Der konkrete erste Projektpfad und die Fehlermeldung bestimmen die Änderung.';
		}

		return $plan;
	}

	/**
	 * @return array{sections:array<int,array<string,mixed>>,summary:array<string,int>}
	 */
	public static function runFullReport(WebSoccer $websoccer, DbConnection $db, array $options = array()) {
		$clubId = isset($options['club_id']) ? (int) $options['club_id'] : 0;
		$livetickerLimit = isset($options['liveticker_limit']) ? (int) $options['liveticker_limit'] : 100;

		$sections = array(
			self::sectionFeatureOverview($db),
			self::sectionDomainEvents($db),
			self::sectionCodeQuality(),
			self::sectionErrorGovernance($db),
			self::sectionScoutingPoolDiagnostics($db),
			self::sectionDevelopmentSystem($db),
			self::sectionForumSystems($db),
			self::sectionModuleInventory(),
			self::sectionJobs(),
			self::sectionSimulation($db),
			self::sectionLogs(),
			self::sectionHttp500Logs(),
			self::sectionPhpEnvironment(),
			self::sectionLiveticker($db, $livetickerLimit),
			self::sectionSponsors($websoccer, $db, $clubId),
			self::sectionConfigHints(),
		);

		$summary = array('error' => 0, 'warn' => 0, 'ok' => 0, 'info' => 0);
		foreach ($sections as $sec) {
			foreach ((array) ($sec['items'] ?? array()) as $item) {
				$lvl = (string) ($item['level'] ?? 'info');
				if (!isset($summary[$lvl])) {
					$summary[$lvl] = 0;
				}
				$summary[$lvl]++;
			}
		}

		return array('sections' => $sections, 'summary' => $summary);
	}

	/**
	 * Shows producer, dispatcher and runtime state for every central event.
	 */
	private static function sectionDomainEvents(DbConnection $db) {
		$items = array();
		$requiredTables = array(
			'core_domain_event',
			'core_domain_event_handler',
			'core_domain_event_projection'
		);
		$missing = array();
		foreach ($requiredTables as $table) {
			if (!self::tableExists($db, $table)) $missing[] = $table;
		}
		if (count($missing)) {
			$items[] = self::item(
				'error',
				'Projektweites Ereignissystem nicht vollständig migriert',
				'Fehlende Tabelle(n): ' . implode(', ', $missing) . '. Migration 202607280020 ausführen.'
			);
			return self::wrapSection(
				'domain-events',
				'Zentrales Ereignissystem',
				'error',
				$items
			);
		}

		$runtime = array();
		$result = $db->querySelect(
			"event_type,status,COUNT(*) AS amount,MAX(created_at) AS last_created_at,"
				. "SUM(CASE WHEN status='failed' AND attempts >= 12 THEN 1 ELSE 0 END) AS exhausted",
			'core_domain_event',
			'1=1 GROUP BY event_type,status ORDER BY event_type ASC',
			array()
		);
		while ($row = $result->fetch_array()) {
			$type = (string) $row['event_type'];
			if (!isset($runtime[$type])) $runtime[$type] = array();
			$runtime[$type][(string) $row['status']] = array(
				'amount' => (int) $row['amount'],
				'last_created_at' => (int) $row['last_created_at'],
				'exhausted' => (int) ($row['exhausted'] ?? 0)
			);
		}
		$result->free();
		$latestErrors = array();
		foreach (DomainEventOutboxService::getRecentEvents($db, 250) as $event) {
			$type = (string) $event['event_type'];
			$error = trim((string) $event['last_error']);
			if ($error !== '' && !isset($latestErrors[$type])) {
				$latestErrors[$type] = $error;
			}
		}

		$producerFiles = array(
			'transfer.completed.v1' => array('classes/services/TransferCompletionService.class.php', 'storeRequired'),
			'match.completed.v1' => array('classes/Simulator.class.php', 'publishRequired'),
			'competition.completed.v1' => array('classes/services/NationalTeamTournamentService.class.php', 'publishRequired'),
			'season.completed.v1' => array('admin/pages/season-complete.php', 'publishRequired'),
			'player.developed.v1' => array('classes/services/PlayerDevelopmentPipelineService.class.php', 'publishRequired'),
			'player.contract_extended.v1' => array('classes/actions/ExtendContractController.class.php', 'publishRequired'),
			'youth_player.scouted.v1' => array('classes/services/YouthScoutingMissionService.class.php', 'publishRequired'),
			'building.completed.v1' => array('classes/jobs/AcceptStadiumConstructionWorkJob.class.php', 'publishRequired'),
			'manager.changed_club.v1' => array('classes/actions/ChooseTeamController.class.php', 'publishRequired'),
			'award.assigned.v1' => array('classes/services/HallOfFameService.class.php', 'publishRequired'),
			'nationalteam.squad_changed.v1' => array('classes/actions/AddNationalPlayerController.class.php', 'publishRequired')
		);
		$base = defined('BASE_FOLDER') ? rtrim(BASE_FOLDER, '/\\') : dirname(dirname(__DIR__));
		foreach ($producerFiles as $eventType => $producer) {
			$source = @file_get_contents($base . '/' . $producer[0]);
			$producerOk = is_string($source) && strpos($source, $producer[1]) !== false;
			$handlerOk = $eventType === DomainEventTypes::TRANSFER_COMPLETED_V1
				|| (CoreDomainEventHandlerService::supports($eventType)
					&& count(CoreDomainEventHandlerService::getHandlerKeys($eventType, array())) >= 2);
			$failed = (int) (($runtime[$eventType]['failed']['amount'] ?? 0));
			$exhausted = (int) (($runtime[$eventType]['failed']['exhausted'] ?? 0));
			$pending = (int) (($runtime[$eventType]['pending']['amount'] ?? 0))
				+ (int) (($runtime[$eventType]['processing']['amount'] ?? 0));
			$completed = (int) (($runtime[$eventType]['completed']['amount'] ?? 0));
			$level = !$producerOk || !$handlerOk || $exhausted > 0
				? 'error' : (($failed > 0 || $pending > 0) ? 'warn' : ($completed > 0 ? 'ok' : 'info'));
			$detail = ($producerOk ? 'Erzeuger vorhanden' : 'Erzeuger fehlt')
				. '; ' . ($handlerOk ? 'Handler vollständig' : 'Handler fehlt')
				. '; abgeschlossen ' . $completed
				. ', offen ' . $pending
				. ', fehlgeschlagen ' . $failed
				. ($exhausted > 0 ? ' (davon endgültig ausgeschöpft ' . $exhausted . ')' : ' (automatische Wiederholung offen)') . '.';
			if (isset($latestErrors[$eventType])) {
				$detail .= ' Letzter Fehler: ' . $latestErrors[$eventType];
			}
			if ($completed === 0 && $failed === 0 && $pending === 0) {
				$detail .= ' Noch kein reales Ereignis dieses Typs erzeugt.';
			}
			$items[] = self::item($level, $eventType, $detail);
		}
		$eventJob = @file_get_contents($base . '/classes/jobs/ProcessDomainEventsJob.class.php');
		$jobsConfig = @file_get_contents($base . '/admin/config/jobs.xml');
		$workerOk = is_string($eventJob)
			&& strpos($eventJob, 'DomainEventOutboxService::processPending') !== false
			&& is_string($jobsConfig)
			&& strpos($jobsConfig, 'id="domainevents"') !== false;
		$items[] = self::item(
			$workerOk ? 'ok' : 'error',
			'Outbox-Wiederholungsjob',
			$workerOk
				? 'Der Scheduler verarbeitet offene und fehlgeschlagene Folgeaktionen jede Minute erneut.'
				: 'Der eigenständige Job domainevents fehlt oder ist nicht registriert.'
		);

		return self::wrapSection(
			'domain-events',
			'Zentrales Ereignissystem',
			self::severityFromItems($items),
			$items
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function sectionFeatureOverview(DbConnection $db) {
		$features = array(
			array(
				'name' => 'Match Engine / Spielberechnung',
				'classes' => array(
					'MatchSimulationExecutor',
					'SimulationStateHelper',
					'DataUpdateSimulatorObserver',
					'PlayerPerformanceScoreService',
				),
				'tables' => array('spiel', 'spiel_berechnung'),
				'columns' => array(
					'spiel.berechnet',
					'spiel.blocked',
					'spiel.minutes',
					'spiel_berechnung.spieler_id',
					'spiel_berechnung.note',
					'spiel_berechnung.minuten_gespielt',
					'spiel_berechnung.performance_score',
				),
				'admin_pages' => array('simulationtest', 'cup-match-diagnostics'),
				'configs' => array('sim_interval', 'sim_batch_cap_enabled', 'sim_skip_kickoff_delay'),
			),
			array(
				'name' => 'Spielerentwicklung / Marktwert entkoppelt',
				'classes' => array(
					'PlayerPotentialService',
					'PlayerPerformanceScoreService',
					'MarketValueStrengthSystemService',
					'PlayerAttributeDefinitionService',
					'PlayerGlobalAttributeService',
				),
				'tables' => array('spieler'),
				'columns' => array(
					'spieler.w_staerke',
					'spieler.potenzial',
					'spieler.potenzial_band_min',
					'spieler.potenzial_band_max',
					'spieler.talent',
					'spieler.development_rate',
					'spieler.development_points',
					'spieler.last_performance_score',
				),
				'admin_pages' => array('player-attributes-tools', 'teamsgenerator'),
				'configs' => array('player_performance_development_enabled', 'market_value_development_enabled'),
			),
			array(
				'name' => 'Importer / externe Daten / Feldschutz',
				'classes' => array('TransfermarktImportService', 'FMEditorImportService', 'ImportGovernanceService'),
				'tables' => array(
					'verein',
					'spieler',
					'youthplayer',
					'external_import_queue',
					'external_import_queue_item',
					'external_import_mapping',
					'external_import_field_ownership',
				),
				'columns' => array(
					'verein.transfermarkt_verein_id',
					'verein.fminside_club_url',
					'spieler.transfermarkt_player_id',
					'spieler.fminside_player_id',
					'spieler.fminside_player_url',
					'spieler.fminside_rating',
					'spieler.fminside_potential',
					'spieler.fminside_attributes_json',
				),
				'admin_pages' => array('import-governance', 'teamsgenerator', 'playersgenerator', 'u19-senior-backfill'),
				'configs' => array('transfermarkt_import_enabled', 'fminside_import_enabled'),
			),
			array(
				'name' => 'Admin-Panel / Systemzentrale / Audit',
				'classes' => array('AdminAuditLogService', 'DatabaseMigrationService', 'SystemDiagnosticsService', 'JobSchedulerService'),
				'tables' => array('admin_action_audit', 'core_database_migration'),
				'admin_pages' => array('admin-system-center', 'admin-audit-log', 'all_settings', 'system-diagnostics', 'database-migrations', 'job-scheduler', 'import-governance'),
				'configs' => array('request_profiler_enabled'),
			),
			array(
				'name' => 'Jugend, Jugendscouting und Jugendcamp',
				'classes' => array(
					'YouthPlayersDataService',
					'YouthMatchesDataService',
					'YouthMatchSimulationExecutor',
					'YouthMatchDataUpdateSimulatorObserver',
					'YouthScoutingMissionService',
					'YouthCampDataService',
				),
				'tables' => array(
					'youthplayer',
					'youthmatch',
					'youthmatch_player',
					'youthscout',
					'youth_scout_mission',
					'youth_scout_candidate',
					'youthcamp',
					'youthcamp_team',
					'youthcamp_offer',
				),
				'columns' => array(
					'youthplayer.strength',
					'youthplayer.potenzial',
					'youthplayer.talent',
					'youthplayer.development_rate',
					'youthplayer.development_points',
					'youthplayer.pro_readiness',
					'youthplayer.last_performance_score',
					'youthmatch_player.performance_score',
				),
				'admin_pages' => array(
					'youth-match-diagnostics',
					'youth-scout-missions',
					'youth-scout-sources',
					'youth-scout-portraits',
					'youth-league-generator',
					'youth-skills-backfill',
				),
				'configs' => array('youth_enabled', 'youth_scouting_enabled', 'youthcamp_enabled'),
			),
			array(
				'name' => 'Scouting / Spielerbeobachtung',
				'classes' => array(
					'ScoutingPoolDataService',
					'ScoutingScoutDataService',
					'ScoutingWatchlistDataService',
					'ScoutingSearchOrderDataService',
					'ScoutingRegionNetworkDataService',
				),
				'tables' => array(
					'scouting_pool_sources',
					'scouting_pool_players',
					'scouting_pool_discoveries',
					'scouting_scouts',
					'scouting_club_scouts',
					'scouting_watchlist',
					'scouting_search_order',
					'scouting_region_network',
				),
				'admin_pages' => array('scouting-pool', 'scouting-scouts', 'scouting-pool-bulk-import', 'scouting-scout-bulk-import'),
				'configs' => array('scouting_enabled'),
			),
			array(
				'name' => 'KI-Transfers / Auktionen',
				'classes' => array(
					'AiTransferIntegrationService',
					'AiTransferSchemaService',
					'AiTransferMarketService',
					'PlayerAuctionDataService',
					'PlayerAuctionBidAuditService',
				),
				'tables' => array('ai_club_profiles', 'ai_transfer_targets', 'ai_transfer_activity', 'player_auction', 'player_auction_bid'),
				'admin_pages' => array('ai-transfer-admin', 'player-auction-create', 'player-auction-bid-audit'),
				'configs' => array('ai_transfer_enabled', 'playerauction_enabled', 'playerauction_default_min_bid', 'playerauction_default_max_bid'),
			),
			array(
				'name' => 'Vorstand / Managerentlassung',
				'classes' => array('BoardManagementService', 'BoardManagementJob'),
				'tables' => array('verein', 'user', 'verein_board_state'),
				'columns' => array('user.club_takeover_banned_until', 'user.last_voluntary_resign_season', 'user.last_voluntary_resign_at'),
				'admin_pages' => array('board-management', 'club-manager-overview'),
				'configs' => array('board_system_enabled', 'board_sender_name', 'board_takeover_ban_hours'),
			),
			array(
				'name' => 'Sponsoren / Stadion',
				'classes' => array('SponsorsDataService', 'StadiumSponsoringDataService'),
				'tables' => array('sponsor', 'club_sponsor_contract', 'stadium_sponsor'),
				'admin_pages' => array('sponsor-bulk-import', 'stadium-sponsoring-bulk-import', 'stadiumbuilder-bulk-import'),
				'configs' => array('sponsor_earliest_matchday', 'sponsor_earliest_cup_matches'),
			),
			array(
				'name' => 'Fans / Vereinsbeziehungen',
				'classes' => array('FanEcosystemService', 'ClubRelationsService'),
				'tables' => array('club_fan_profile', 'club_fan_history', 'faneco_rule', 'club_relation', 'fanclub'),
				'admin_pages' => array('club-relations-admin', 'fan-ecosystem-admin'),
				'configs' => array(),
			),
			array(
				'name' => 'Statistiken / Datencenter / Hall of Fame',
				'classes' => array('StatisticsAggregationService', 'DatacenterDataService', 'HallOfFameService'),
				'tables' => array(
					'spiel',
					'spiel_berechnung',
					'team_league_statistics',
					'core_player_season_statistics',
					'hall_of_fame_award',
					'hall_of_fame_award_entry',
					'hall_of_fame_global_done',
				),
				'admin_pages' => array('halloffame-admin', 'halloffame-award-icons'),
				'configs' => array('halloffame_enabled', 'halloffame_min_minutes_grade'),
			),
			array(
				'name' => 'News, Storylines und Social Feed',
				'classes' => array('LeagueNewsDataService', 'CompetitionAutoNewsService', 'LeagueCentralNewsService', 'SocialFeedDataService'),
				'tables' => array('league_news', 'league_news_block', 'competition_auto_news_cfg', 'competition_auto_news_log', 'league_system_news', 'social_feed_post'),
				'admin_pages' => array('league-news-admin', 'competition-auto-news-admin', 'league-storyline-admin', 'social-feed-reports'),
				'configs' => array('league_news_enabled', 'social_feed_enabled'),
			),
			array(
				'name' => 'Frontend-Navigation / Seitenstruktur',
				'classes' => array('FrontendNavigationService', 'NavigationBuilder', 'NavigationLabelResolver', 'HomeDashboardSidebarBlockModel'),
				'tables' => array('frontend_nav_item', 'club_fan_profile', 'club_fan_history', 'faneco_rule'),
				'admin_pages' => array('frontend-navigation', 'game-guide-admin'),
				'configs' => array('show_global_sidebar'),
			),
			array(
				'name' => 'Codequalität / Bereinigung',
				'classes' => array('CodeQualityDiagnosticsService'),
				'tables' => array('core_code_quality_snapshot'),
				'files' => array(
					'classes/services/CodeQualityDiagnosticsService.class.php',
					'classes/constants/CompetitionType.class.php',
					'classes/constants/WorkflowStatus.class.php',
				),
				'admin_pages' => array('code-quality-diagnostics'),
				'configs' => array(),
			),
		);

		$items = array();
		foreach ($features as $feature) {
			$items[] = self::featureStatusItem($db, $feature);
		}
		return self::wrapSection('feature-overview', 'Feature-Ampel (alle Kernbereiche)', self::severityFromItems($items), $items);
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function sectionCodeQuality() {
		$items = array();
		$path = dirname(__FILE__) . '/CodeQualityDiagnosticsService.class.php';
		if (is_readable($path) && !class_exists('CodeQualityDiagnosticsService', false)) {
			require_once $path;
		}
		if (!class_exists('CodeQualityDiagnosticsService', false)) {
			$items[] = self::item('warn', 'Codequalitäts-Diagnose', 'Service nicht verfügbar.');
			return self::wrapSection('code-quality', 'Codebereinigung und Qualität', 'warn', $items);
		}
		try {
			$report = CodeQualityDiagnosticsService::buildReport(defined('BASE_FOLDER') ? BASE_FOLDER : dirname(dirname(__DIR__)));
			$summary = $report['summary'];
			$items[] = self::item(
				((int) $summary['legacy_files'] > 0) ? 'warn' : 'ok',
				'Deaktivierte/verdächtige Dateien',
				(int) $summary['legacy_files'] . ' Datei(en). Details unter Admin → Codequalität & Bereinigung.'
			);
			$items[] = self::item(
				((int) $summary['string_literal_hits'] > 0) ? 'info' : 'ok',
				'Freie Wettbewerbs-Strings',
				(int) $summary['string_literal_hits'] . ' Treffer in Top-Dateien. Neue Logik soll CompetitionType/WorkflowStatus verwenden.'
			);
			$items[] = self::item(
				((int) $summary['large_services'] > 0) ? 'info' : 'ok',
				'Große Services',
				(int) $summary['large_services'] . ' Kandidat(en) für spätere Aufteilung nach Lesen, Berechnen, Schreiben und Präsentation.'
			);
			$items[] = self::item(
				$summary['test_status'] === 'present' ? 'ok' : 'warn',
				'Automatisierte Tests',
				$summary['test_status'] === 'present'
					? 'Teststruktur wurde erkannt.'
					: 'Noch keine robuste Testsuite erkannt. Priorität: Geld, Transfers, Tabellen, K.-o.-Sieger, Saisonabschluss und Jobs.'
			);
		} catch (Throwable $e) {
			$items[] = self::item('warn', 'Codequalitäts-Diagnose fehlgeschlagen', $e->getMessage());
		}
		return self::wrapSection('code-quality', 'Codebereinigung und Qualität', self::severityFromItems($items), $items);
	}

	/**
	 * Shows the shared category/disposition instead of mixing business errors,
	 * validation failures and retryable infrastructure failures.
	 *
	 * @return array<string,mixed>
	 */
	private static function sectionErrorGovernance(DbConnection $db) {
		$items = array();
		if (!class_exists('ErrorHandlingService')) {
			$items[] = self::item(
				'error',
				'Fehlerklassifikation fehlt',
				'ErrorHandlingService ist nicht verfügbar. Update-Dateien vollständig hochladen und Migration 202607280022 ausführen.'
			);
			return self::wrapSection('error-governance', 'Fehlerbehandlung und Wiederholungen', 'error', $items);
		}
		try {
			$dashboard = ErrorHandlingService::dashboard($db, 10);
			if (!$dashboard['ready']) {
				$items[] = self::item(
					'error',
					'Fehlerjournal-Datenbank fehlt',
					'Tabelle core_application_error fehlt. Migration 202607280022 „Einheitliche Fehlerbehandlung installieren“ ausführen.'
				);
				return self::wrapSection('error-governance', 'Fehlerbehandlung und Wiederholungen', 'error', $items);
			}
			$summaryLevel = (int) ($dashboard['actionable_permanent'] ?? $dashboard['permanent']) > 0 ? 'warn' : 'ok';
			$items[] = self::item(
				$summaryLevel,
				'Zentrale Fehlerklassifikation',
				(int) $dashboard['open'] . ' offene Fehlerbilder: '
					. (int) $dashboard['transient'] . ' vorübergehend/wiederholbar, '
					. (int) $dashboard['permanent'] . " dauerhaft.\n"
					. 'Fach- und Validierungsfehler werden nicht automatisch wiederholt; Neben- und Infrastrukturfehler nur bei Kennzeichnung als vorübergehend.'
			);
			foreach ((array) $dashboard['recent'] as $row) {
				$category = (string) $row['category'];
				$disposition = (string) $row['disposition'];
				$level = (string) $row['severity'] === 'error' ? 'error'
					: ((string) $row['severity'] === 'warn' ? 'warn' : 'info');
				$items[] = self::item(
					$level,
					self::errorCategoryLabel($category) . ' · ' . ($disposition === 'transient' ? 'vorübergehend' : 'dauerhaft'),
					'Komponente: ' . (string) $row['component'] . ' / ' . (string) $row['operation']
						. "\nKlasse: " . (string) $row['exception_class']
						. "\nMeldung: " . (string) $row['technical_message']
						. "\nVorkommen: " . (int) $row['occurrences']
						. ' · zuletzt ' . date('d.m.Y H:i:s', (int) $row['last_at'])
						. "\nWiederholung: " . ((int) $row['retryable'] === 1 ? 'begrenzt erlaubt' : 'nicht automatisch')
				);
			}
			if (!(int) $dashboard['open']) {
				$items[] = self::item('ok', 'Fehlerjournal', 'Keine offenen klassifizierten Fehler.');
			}
		} catch (Throwable $e) {
			$items[] = self::item('error', 'Fehlerjournal nicht lesbar', $e->getMessage());
		}
		return self::wrapSection('error-governance', 'Fehlerbehandlung und Wiederholungen', self::severityFromItems($items), $items);
	}

	private static function errorCategoryLabel($category) {
		$labels = array(
			'business' => 'Fachfehler',
			'validation' => 'Validierungsfehler',
			'infrastructure' => 'Infrastrukturfehler',
			'side_effect' => 'Wiederholbarer Nebenfehler',
			'unknown' => 'Unklassifizierter Fehler',
		);
		return isset($labels[$category]) ? $labels[$category] : (string) $category;
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function sectionScoutingPoolDiagnostics(DbConnection $db) {
		$items = array();
		$requiredTables = array(
			'scouting_pool_sources',
			'scouting_pool_players',
			'scouting_pool_discoveries',
			'scouting_search_order',
		);
		$missingTables = array();
		foreach ($requiredTables as $table) {
			if (!self::tableExists($db, $table)) {
				$missingTables[] = $table;
			}
		}

		if (count($missingTables)) {
			$items[] = self::item(
				'error',
				'ScoutingPool-Tabellen fehlen',
				'Fehlende Tabellen: ' . implode(', ', $missingTables) . "\n"
				. "Was funktioniert deshalb nicht?\n"
				. "- Suchauftraege koennen keine extern importierten Transfermarkt-Spieler finden.\n"
				. "Fehlerloesung\n"
				. "- Scouting-Migrationen/Upgrade erneut ausfuehren und danach Admin-Cache leeren."
			);
			return self::wrapSection('scouting-pool-runtime', 'ScoutingPool und Suchauftraege', 'error', $items);
		}

		try {
			$activeSources = self::countQuery(
				$db,
				'scouting_pool_sources',
				"status != 'archived' AND transfermarkt_url IS NOT NULL AND transfermarkt_url != ''",
				null
			);
			$poolPlayers = self::countQuery($db, 'scouting_pool_players', "status != 'archived'", null);
			$transfermarktPlayers = self::countQuery(
				$db,
				'scouting_pool_players',
				"status != 'archived' AND transfermarkt_url IS NOT NULL AND transfermarkt_url != ''",
				null
			);
			$activeOrders = self::countQuery($db, 'scouting_search_order', "status = 'active'", null);
			$poolOrders = self::countQuery(
				$db,
				'scouting_search_order',
				"status = 'active' AND (sources IS NULL OR sources = '' OR LOWER(sources) LIKE '%%pool%%' OR LOWER(sources) LIKE '%%scoutingpool%%' OR LOWER(sources) LIKE '%%external%%')",
				null
			);
			$discoveries = self::countQuery($db, 'scouting_pool_discoveries', '1=1', null);
			$strictOrders = self::countQuery(
				$db,
				'scouting_search_order',
				"status = 'active' AND (min_strength >= 70 OR potential_min >= 80)",
				null
			);
		} catch (Throwable $e) {
			$items[] = self::item(
				'error',
				'ScoutingPool-Diagnose konnte nicht lesen',
				$e->getMessage() . "\nFehlerloesung\n- Tabellenstruktur und letzte SQL-Fehler pruefen."
			);
			return self::wrapSection('scouting-pool-runtime', 'ScoutingPool und Suchauftraege', 'error', $items);
		}

		$items[] = self::item(
			$activeSources > 0 ? 'ok' : 'warn',
			'Transfermarkt-Quellen',
			$activeSources . " aktive externe Transfermarkt-Quelle(n).\n"
			. ($activeSources > 0
				? 'OK: Der ScoutingPool hat externe Quellen zum Importieren.'
				: "Was funktioniert deshalb nicht?\n- Suchauftraege koennen keine externen TM.de-Spieler finden.\nFehlerloesung\n- Unter ScoutingPool mindestens eine Transfermarkt-Quelle hinterlegen.")
		);

		$playersLevel = 'ok';
		if ($activeSources > 0 && $poolPlayers < 1) {
			$playersLevel = 'error';
		} elseif ($activeSources > 0 && $transfermarktPlayers < 1) {
			$playersLevel = 'warn';
		}
		$items[] = self::item(
			$playersLevel,
			'Importierte ScoutingPool-Spieler',
			$poolPlayers . ' Pool-Spieler, davon ' . $transfermarktPlayers . " mit Transfermarkt-URL.\n"
			. ($playersLevel === 'ok'
				? 'OK: Der Pool enthaelt auswertbare Spieler fuer Suchauftraege.'
				: "Was funktioniert deshalb nicht?\n- Suchauftraege laufen, finden aber keine externen Spieler.\nMoegliche Ursache\n- Transfermarkt liefert ein geaendertes/blockiertes HTML oder der Importjob lief noch nicht.\nFehlerloesung\n- ScoutingPool-Import erneut ausfuehren und bei weiterhin 0 Treffern die TM.de-Quelle pruefen.")
		);

		$items[] = self::item(
			($activeOrders > 0 && $poolOrders < 1) ? 'warn' : 'ok',
			'Suchauftraege mit externer Pool-Quelle',
			$activeOrders . ' aktive Suchauftraege, ' . $poolOrders . " pruefen den ScoutingPool/externe Quellen.\n"
			. (($activeOrders > 0 && $poolOrders < 1)
				? "Was funktioniert deshalb nicht?\n- Bestehende Suchauftraege ignorieren externe TM.de-Spieler.\nFehlerloesung\n- Suchauftrag neu speichern oder Quellen auf ScoutingPool/external setzen."
				: 'OK: Suchauftraege koennen externe Pool-Spieler beruecksichtigen.')
		);

		$items[] = self::item(
			($activeOrders > 0 && $poolPlayers > 0 && $discoveries < 1) ? 'warn' : 'ok',
			'Gefundene Spieler in Suchauftraegen',
			$discoveries . " Discovery-Eintraege vorhanden.\n"
			. (($activeOrders > 0 && $poolPlayers > 0 && $discoveries < 1)
				? "Was funktioniert deshalb nicht?\n- Der Pool ist gefuellt, aber Suchauftraege zeigen keine Spieler.\nFehlerloesung\n- Discovery-Job laufen lassen und Filter wie Staerke, Potential, Alter und Position pruefen."
				: 'OK: Es gibt bereits Suchauftrag-Treffer oder noch keinen aktiven Auftrag.')
		);

		if ($strictOrders > 0) {
			$items[] = self::item(
				'info',
				'Strenge Suchfilter',
				$strictOrders . " aktive Suchauftrag(e) mit Staerke >= 70 oder Potential >= 80.\nHinweis\n- Sehr strenge Filter koennen korrekte externe Spieler ausblenden."
			);
		}

		return self::wrapSection('scouting-pool-runtime', 'ScoutingPool und Suchauftraege', self::severityFromItems($items), $items);
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function sectionDevelopmentSystem(DbConnection $db) {
		$items = array();
		$proCols = array(
			'w_staerke',
			'potenzial',
			'potenzial_band_min',
			'potenzial_band_max',
			'talent',
			'w_frische',
			'w_selbstvertrauen',
			'development_rate',
			'development_points',
			'development_attr_points',
			'pro_readiness',
			'last_performance_score',
			'fminside_rating',
			'fminside_potential',
		);
		$missingPro = self::missingColumns($db, 'spieler', $proCols);
		$items[] = self::item(
			count($missingPro) ? 'error' : 'ok',
			'Profis: Entwicklungsdaten',
			count($missingPro) ? 'Fehlende Spalten in spieler: ' . implode(', ', $missingPro) : 'Stärke, Talent, Potential, Form, Entwicklungstempo und Performance Score sind vorhanden.'
		);

		$youthCols = array(
			'strength',
			'potenzial',
			'potenzial_band_min',
			'potenzial_band_max',
			'talent',
			'development_rate',
			'development_points',
			'development_attr_points',
			'pro_readiness',
			'last_performance_score',
		);
		$missingYouth = self::missingColumns($db, 'youthplayer', $youthCols);
		$items[] = self::item(
			count($missingYouth) ? 'warn' : 'ok',
			'Jugendspieler: Entwicklungsdaten',
			count($missingYouth) ? 'Fehlende Spalten in youthplayer: ' . implode(', ', $missingYouth) : 'Jugendstärke, Talent, Potential, Entwicklungstempo und Profi-Reife sind vorhanden.'
		);

		$missingMatch = self::missingColumns($db, 'spiel_berechnung', array('performance_score', 'minuten_gespielt', 'note'));
		$missingYouthMatch = self::missingColumns($db, 'youthmatch_player', array('performance_score', 'minutes_played', 'grade'));
		$items[] = self::item(
			(count($missingMatch) || count($missingYouthMatch)) ? 'warn' : 'ok',
			'Performance Score nach Spielen',
			(count($missingMatch) || count($missingYouthMatch))
				? 'Fehlende Match-Spalten: Profis [' . implode(', ', $missingMatch) . '], Jugend [' . implode(', ', $missingYouthMatch) . '].'
				: 'Profis und Jugend können interne Performance Scores speichern.'
		);

		try {
			if (self::tableExists($db, 'spieler') && self::columnExists($db, 'spieler', 'last_performance_score')) {
				$scored = self::countQuery($db, 'spieler', 'last_performance_score > 0', null);
				$total = self::countQuery($db, 'spieler', '1=1', null);
				$items[] = self::item($scored > 0 ? 'ok' : 'info', 'Profis mit Performance-Historie', $scored . ' von ' . $total . ' Spielern haben einen gespeicherten Performance Score.');
			}
			if (self::tableExists($db, 'youthplayer') && self::columnExists($db, 'youthplayer', 'last_performance_score')) {
				$yscored = self::countQuery($db, 'youthplayer', 'last_performance_score > 0', null);
				$ytotal = self::countQuery($db, 'youthplayer', '1=1', null);
				$items[] = self::item($yscored > 0 ? 'ok' : 'info', 'Jugend mit Performance-Historie', $yscored . ' von ' . $ytotal . ' Jugendspielern haben einen gespeicherten Performance Score.');
			}
		} catch (Throwable $e) {
			$items[] = self::item('warn', 'Performance-Historie konnte nicht gezählt werden', $e->getMessage());
		}

		return self::wrapSection('development-system', 'Entwicklung, Stärke, Talent & Jugend', self::severityFromItems($items), $items);
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function sectionForumSystems(DbConnection $db) {
		$items = array();
		$items[] = self::featureStatusItem($db, array(
			'name' => 'Fanforum / Vereinsforum',
			'classes' => array('FanForumService', 'FanForumPlugin', 'FanForumModel'),
			'tables' => array('fanforum_category', 'fanforum_thread', 'fanforum_post', 'fanforum_generation_log', 'fanforum_debug_log'),
			'columns' => array(
				'fanforum_category.enabled',
				'fanforum_thread.team_id',
				'fanforum_thread.category_id',
				'fanforum_thread.last_activity_at',
				'fanforum_post.thread_id',
				'fanforum_post.content',
			),
			'admin_pages' => array('fanforum-admin'),
			'configs' => array('fanforum_enabled', 'fanforum_debug'),
		));
		$items[] = self::featureStatusItem($db, array(
			'name' => 'Transfermarkt-Forum / WoltLab-Brücke',
			'classes' => array(
				'TransferForumModel',
				'TransferForumPermissionsService',
				'WoltLabForumBridgeService',
				'TransferForumPublisherService',
				'TransferForumCreateThreadController',
				'TransferForumReplyController',
				'TransferForumEditPostController',
				'TransferForumDeletePostController',
			),
			'files' => array(
				'classes/models/TransferForumModel.class.php',
				'classes/actions/TransferForumCreateThreadController.class.php',
				'classes/actions/TransferForumReplyController.class.php',
				'classes/actions/TransferForumEditPostController.class.php',
				'classes/actions/TransferForumDeletePostController.class.php',
			),
			'configs' => array(
				'woltlab_forum_api_endpoint',
				'woltlab_forum_api_key',
				'woltlab_forum_transfer_visible_board_ids',
				'woltlab_forum_transfer_create_board_ids',
				'woltlab_forum_transfer_reply_board_ids',
			),
		));
		return self::wrapSection('forums', 'Forum-Systeme', self::severityFromItems($items), $items);
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function sectionModuleInventory() {
		$items = array();
		$base = defined('BASE_FOLDER') ? BASE_FOLDER : dirname(__FILE__) . '/../..';
		$modulesDir = $base . '/modules';
		if (!is_dir($modulesDir)) {
			$items[] = self::item('warn', 'Module-Verzeichnis nicht gefunden', $modulesDir);
			return self::wrapSection('module-inventory', 'Module & Adminseiten', 'warn', $items);
		}
		$moduleCount = 0;
		$parseErrors = 0;
		$missingAdminPages = array();
		$summaryLines = array();
		foreach (glob($modulesDir . '/*/module.xml') as $xmlFile) {
			$moduleCount++;
			$moduleName = basename(dirname($xmlFile));
			$xml = @simplexml_load_file($xmlFile);
			if ($xml === false) {
				$parseErrors++;
				$summaryLines[] = $moduleName . ': module.xml unlesbar';
				continue;
			}
			$pages = self::countXmlNodes($xml, '//page');
			$adminPages = self::countXmlNodes($xml, '//adminpage');
			$actions = self::countXmlNodes($xml, '//action');
			$jobs = self::countXmlNodes($xml, '//job');
			$settings = self::countXmlNodes($xml, '//setting');
			$summaryLines[] = $moduleName . ': Pages ' . $pages . ', Admin ' . $adminPages . ', Actions ' . $actions . ', Jobs ' . $jobs . ', Settings ' . $settings;
			foreach ($xml->xpath('//adminpage') as $ap) {
				$file = trim((string) ($ap['file'] ?? $ap['filename'] ?? ''));
				if ($file === '') {
					continue;
				}
				$file = preg_replace('/\.php$/', '', $file);
				if (!self::adminPageExists($file)) {
					$missingAdminPages[] = $moduleName . ':' . $file;
				}
			}
		}
		$items[] = self::item($parseErrors ? 'error' : 'ok', 'Module gelesen', $moduleCount . ' module.xml Dateien, Parse-Fehler: ' . $parseErrors);
		$items[] = self::item(count($missingAdminPages) ? 'warn' : 'ok', 'Adminseiten aus Modulen',
			count($missingAdminPages)
				? 'Fehlende Adminseiten: ' . implode(', ', array_slice($missingAdminPages, 0, 30)) . (count($missingAdminPages) > 30 ? ' ...' : '')
				: 'Alle referenzierten Adminseiten-Dateien wurden gefunden.');
		$items[] = self::item('info', 'Modul-Inventar', implode("\n", array_slice($summaryLines, 0, 45)) . (count($summaryLines) > 45 ? "\n..." : ''));
		return self::wrapSection('module-inventory', 'Module & Adminseiten', self::severityFromItems($items), $items);
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function sectionJobs() {
		$items = array();
		$path = defined('JOBS_CONFIG_FILE') ? JOBS_CONFIG_FILE : (dirname(__FILE__) . '/../../admin/config/jobs.xml');
		if (!is_readable($path)) {
			$items[] = self::item('error', 'jobs.xml nicht lesbar', $path);
			return self::wrapSection('jobs', 'Cron-Jobs', 'error', $items);
		}
		$xml = @simplexml_load_file($path);
		if ($xml === false) {
			$items[] = self::item('error', 'jobs.xml ungültig', 'XML parse failed');
			return self::wrapSection('jobs', 'Cron-Jobs', 'error', $items);
		}
		$now = (int) getNowAsTimestamp();
		$staleCount = 0;
		$stoppedCount = 0;
		foreach ($xml->job as $job) {
			$id = (string) ($job['id'] ?? '');
			$name = (string) ($job['name_de'] ?? $job['name'] ?? $id);
			$interval = max(1, (int) ($job['interval'] ?? 1));
			$stop = (string) ($job['stop'] ?? '0');
			$lastPing = (int) ($job['last_ping'] ?? 0);
			$error = trim((string) ($job['error'] ?? ''));
			if ($stop === '1') {
				$stoppedCount++;
				$items[] = self::item('warn', 'Job gestoppt: ' . $name, 'ID=' . $id . ' — im Admin unter Jobs starten.');
				continue;
			}
			if (strlen($error)) {
				$items[] = self::item('error', 'Job-Fehler: ' . $name, $error);
			}
			$maxAge = $interval * 120;
			if ($id === 'sim') {
				$maxAge = max(180, $interval * 90);
			}
			if ($lastPing > 0 && ($now - $lastPing) > $maxAge) {
				$staleCount++;
				$hint = ($id === 'sim')
					? ' Nur dieser Job muss jede Minute laufen. Andere Jobs nur, wenn sie im Server-Cron eingetragen sind.'
					: ' Nur relevant, wenn der Job im Hosting-Cron aufgerufen wird (nicht jeder Job läuft bei jedem Install).';
				$items[] = self::item('warn', 'Job ohne frischen Ping: ' . $name,
					'ID=' . $id . ', Intervall=' . $interval . ' Min, letzter Ping vor '
					. (int) floor(($now - $lastPing) / 60) . ' Min (' . date('d.m.Y H:i', $lastPing) . ').' . $hint);
			}
		}
		if (!$stoppedCount && !$staleCount) {
			$items[] = self::item('ok', 'Alle Jobs aktiv', 'Keine gestoppten Jobs, keine stark veralteten Pings.');
		}
		if ($stoppedCount) {
			$items[] = self::item('info', 'Hinweis Sponsoren-Benachrichtigung',
				'Hauptsponsor-Angebote werden u. a. vom Job „Vorstand / Managerentlassung“ (boardmg) ausgelöst — muss laufen.');
		}
		return self::wrapSection('jobs', 'Cron-Jobs', $staleCount || $stoppedCount ? 'warn' : 'ok', $items);
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function sectionSimulation(DbConnection $db) {
		$items = array();
		$now = (int) getNowAsTimestamp();
		try {
			$openDue = self::countQuery($db, 'spiel', "berechnet != '1' AND blocked != '1' AND datum <= %d", $now);
			$blockedDue = self::countQuery($db, 'spiel', "berechnet != '1' AND blocked = '1' AND datum <= %d", $now);
			$stuckKickoff = self::countQuery($db, 'spiel',
				"berechnet != '1' AND (minutes IS NULL OR minutes = 0) AND datum <= %d AND datum >= %d",
				array($now, $now - 7200));
			$items[] = self::item($openDue > 0 ? 'warn' : 'ok', 'Spiel-Queue',
				'Fällig & simulierbar: ' . $openDue . ', blocked: ' . $blockedDue . ', Anpfiff 0\' (2h): ' . $stuckKickoff
				. ' — Details: Admin → Simulation Test');
			if ($blockedDue > 0) {
				$items[] = self::item('warn', 'Hängende Sperren (blocked=1)',
					'Cron sollte diese automatisch lösen. Sonst: Simulation Test → Queue freigeben.');
			}
			$res = @$db->connection->query(
				"SELECT id, spieltyp, datum, minutes, blocked, home_verein, gast_verein FROM spiel"
				. " WHERE berechnet != '1' AND datum <= " . (int) $now
				. ' ORDER BY datum ASC LIMIT 10'
			);
			if ($res && $res->num_rows > 0) {
				$lines = array();
				while ($r = $res->fetch_assoc()) {
					$lines[] = '#' . (int) $r['id'] . ' ' . (string) $r['spieltyp']
						. ' ' . date('d.m. H:i', (int) $r['datum'])
						. ' min=' . (int) $r['minutes'] . ' blk=' . (string) $r['blocked']
						. ' ' . (int) $r['home_verein'] . ':' . (int) $r['gast_verein'];
				}
				$res->free();
				$items[] = self::item('info', 'Offene Spiele (max. 10)', implode("\n", $lines));
			}
		} catch (Throwable $e) {
			$items[] = self::item('error', 'Simulation-Check fehlgeschlagen', $e->getMessage());
		}
		$severity = 'ok';
		foreach ($items as $it) {
			if (($it['level'] ?? '') === 'error') {
				$severity = 'error';
				break;
			}
			if (($it['level'] ?? '') === 'warn') {
				$severity = 'warn';
			}
		}
		return self::wrapSection('simulation', 'Simulation', $severity, $items);
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function sectionLogs() {
		$items = array();
		$base = defined('BASE_FOLDER') ? BASE_FOLDER : dirname(__FILE__) . '/../..';
		$paths = array(
			'Frontend-Fehler' => $base . '/generated/live_page_errors.log',
			'Optionale Frontend-Blöcke' => $base . '/generated/optional_block_errors.log',
			'Sim-Fehler (Match)' => $base . '/generated/sim_match_errors.log',
			'Job sim' => $base . '/admin/logs/job-sim.log',
			'Job boardmg' => $base . '/admin/logs/job-boardmg.log',
		);
		$foundError = false;
		foreach ($paths as $label => $path) {
			if (!is_readable($path)) {
				$items[] = self::item('info', $label, 'Keine Logdatei: ' . $path);
				continue;
			}
			$tail = self::tailFile($path, 40);
			$simErrors = array();
			foreach ($tail as $line) {
				if (stripos($line, '[sim-error]') !== false || stripos($line, 'ERROR') !== false || stripos($line, 'Fatal') !== false) {
					$simErrors[] = $line;
				}
			}
			if (count($simErrors)) {
				$isRecent = (@filemtime($path) ?: 0) >= (time() - 172800);
				$supersededByFix = self::logErrorsSupersededByKnownFix($label, $simErrors, $base);
				if ($supersededByFix) {
					$isRecent = false;
				}
				if ($isRecent) {
					$foundError = true;
				}
				$extraHint = '';
				if ($label === 'Frontend-Fehler' && stripos(implode("\n", $simErrors), 'club_fan_profile') !== false) {
					$extraHint = "\n\nKonkreter Hinweis: Es fehlt die Fanprofil-Tabelle `club_fan_profile` oder ein alter Fehlerlogeintrag zeigt noch darauf. "
						. "Klicke zuerst „Fehlende DB-Strukturen reparieren“. Wenn danach kein neuer 500er entsteht, kannst du „Frontend-Fehlerlog archivieren“ nutzen.";
				}
				$items[] = self::item(
					$isRecent ? 'error' : 'info',
					$label . ($isRecent ? ' — aktuelle Fehlerzeilen' : ' — historische Einträge (kein aktueller Fehler)'),
					implode("\n", array_slice($simErrors, -8))
					. $extraHint
					. ($supersededByFix
						? "\n\nDer betroffene Quellcode ist neuer als diese Fehlerzeilen. Der Eintrag bleibt zur Nachvollziehbarkeit sichtbar, gilt aber erst dann wieder als aktuell, wenn er nach dem Code-Update erneut entsteht."
						: ($isRecent ? '' : "\n\nDie Logdatei wurde seit mehr als 48 Stunden nicht geändert. Der Eintrag bleibt zur Nachvollziehbarkeit sichtbar, beeinflusst den aktuellen Fehlerstatus aber nicht."))
				);
			} else {
				$items[] = self::item('ok', $label, 'Letzte ' . count($tail) . ' Zeilen ohne ERROR/[sim-error].');
			}
		}
		return self::wrapSection('logs', 'PHP- & Job-Logs', $foundError ? 'error' : 'ok', $items);
	}

	/**
	 * A log line is evidence for the code version that produced it, not forever
	 * for every later deployment. For fixes with an unambiguous signature we
	 * compare the newest recorded error with the mtime of the repaired source.
	 */
	private static function logErrorsSupersededByKnownFix($label, array $errorLines, $base) {
		$text = implode("\n", $errorLines);
		$sourceFiles = array();
		if ($label === 'Frontend-Fehler'
				&& stripos($text, 'page=nationalcup') !== false
				&& stripos($text, 'count(): Argument #1') !== false) {
			$sourceFiles[] = $base . '/classes/models/NationalCupModel.class.php';
		}
		if ($label === 'Frontend-Fehler'
				&& stripos($text, 'blocks/match_hub_recent.twig') !== false
				&& stripos($text, 'Unable to find template') !== false) {
			$sourceFiles[] = $base . '/templates/default/blocks/match_hub_recent.twig';
		}
		if ($label === 'Frontend-Fehler'
				&& stripos($text, "Unknown column 'A.picture'") !== false) {
			$sourceFiles[] = $base . '/classes/services/PlayerAuctionsPageService.class.php';
		}
		if ($label === 'Frontend-Fehler'
				&& stripos($text, "Unknown column 'F.founded_year'") !== false) {
			$sourceFiles[] = $base . '/classes/services/ClubRelationsService.class.php';
		}
		if ($label === 'Frontend-Fehler'
				&& stripos($text, "Unknown column 'R.home_region'") !== false) {
			$sourceFiles[] = $base . '/classes/services/RefereeDirectoryService.class.php';
		}
		if ($label === 'Frontend-Fehler'
				&& stripos($text, 'unexpected character 0x00') !== false
				&& stripos($text, 'wsconfigfront.inc.php') !== false) {
			$sourceFiles[] = $base . '/classes/ConfigCacheFileWriter.class.php';
			$sourceFiles[] = $base . '/classes/ConfigCacheRuntimeLoader.class.php';
		}
		if (stripos($label, 'PHP-Fehler') !== false
				&& stripos($text, 'Undefined constant "NOTIFICATION_TYPE"') !== false) {
			$sourceFiles[] = $base . '/classes/services/TransferNegotiationService.class.php';
		}
		if ($label === 'Sim-Fehler (Match)'
				&& (stripos($text, 'DefaultSimulationStrategy') !== false
					|| stripos($text, 'DefaultSimulationStrategy->nextAction()') !== false)) {
			$sourceFiles[] = $base . '/classes/DefaultSimulationStrategy.class.php';
		}
		if (!count($sourceFiles)) {
			return false;
		}

		$newestError = 0;
		foreach ($errorLines as $line) {
			if (preg_match('/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})/', trim((string) $line), $match)
					|| preg_match('/^\[(\d{2}-[A-Za-z]{3}-\d{4} \d{2}:\d{2}:\d{2})/', trim((string) $line), $match)) {
				$timestamp = strtotime($match[1]);
				if ($timestamp !== false) {
					$newestError = max($newestError, (int) $timestamp);
				}
			}
		}
		if ($newestError < 1) {
			return false;
		}
		foreach ($sourceFiles as $sourceFile) {
			$sourceMtime = @filemtime($sourceFile) ?: 0;
			if ($sourceMtime <= $newestError) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Reads the PHP/web-server logs which are actually visible to the PHP
	 * process. The former diagnostics only inspected application job logs and
	 * therefore could report "0 errors" after a fatal error or HTTP 500.
	 *
	 * @return array<string,mixed>
	 */
	private static function sectionHttp500Logs() {
		$base = defined('BASE_FOLDER') ? BASE_FOLDER : dirname(__FILE__) . '/../..';
		$configuredErrorLog = trim((string) ini_get('error_log'));
		$candidates = array(
			'PHP error_log (Projekt)' => $base . '/error_log',
			'PHP-Fehler (generated)' => $base . '/generated/php_errors.log',
			'PHP-Fehler (logs)' => $base . '/logs/error.log',
			'Apache error.log' => '/var/log/apache2/error.log',
			'Nginx error.log' => '/var/log/nginx/error.log',
			'Apache access.log' => '/var/log/apache2/access.log',
			'Nginx access.log' => '/var/log/nginx/access.log',
		);
		if ($configuredErrorLog !== '') {
			$configuredPath = $configuredErrorLog;
			if ($configuredPath[0] !== '/' && !preg_match('/^[A-Za-z]:[\\\\\\/]/', $configuredPath)) {
				$configuredPath = $base . '/' . $configuredPath;
			}
			$candidates = array('PHP error_log (konfiguriert)' => $configuredPath) + $candidates;
		}
		foreach (array('/var/log/php*-fpm.log', '/var/log/php/*fpm*.log') as $pattern) {
			foreach ((array) @glob($pattern) as $path) {
				$candidates['PHP-FPM ' . basename($path)] = $path;
			}
		}

		$items = array();
		$readable = 0;
		$recentErrors = 0;
		$seen = array();
		foreach ($candidates as $label => $path) {
			$normalized = str_replace('\\', '/', (string) $path);
			if (isset($seen[$normalized])) {
				continue;
			}
			$seen[$normalized] = true;
			if (!is_file($path) || !is_readable($path)) {
				continue;
			}
			$readable++;
			$matches = array();
			foreach (self::tailFile($path, 250) as $line) {
				if (preg_match('/(?:PHP (?:Fatal|Parse|Warning)|Uncaught|Twig\\\\(?:Error|Exception)|RuntimeException|Allowed memory size|Maximum execution time|\\s500\\s)/i', $line)) {
					$matches[] = $line;
				}
			}
			if (count($matches)) {
				$newestError = self::newestLogTimestamp($matches);
				$isRecent = $newestError > 0
					? $newestError >= time() - 172800
					: ((@filemtime($path) ?: 0) >= time() - 172800);
				$supersededByFix = self::logErrorsSupersededByKnownFix($label, $matches, $base);
				$isCurrent = $isRecent && !$supersededByFix;
				if ($isCurrent) {
					$recentErrors += count($matches);
				}
				$items[] = self::item(
					$isCurrent ? 'error' : 'info',
					$label . ($isCurrent ? ' — aktuelle Fehler gefunden' : ' — historische Fehler'),
					'Datei: ' . $path . "\n" . implode("\n", array_slice($matches, -12))
					. (!$isCurrent ? "\n\nDiese Zeilen sind älter als 48 Stunden oder durch neueren Quellcode überholt. Erst ein neuer Eintrag nach dem Update gilt wieder als aktueller Fehler." : '')
				);
			} else {
				$items[] = self::item('ok', $label, 'Lesbar; in den letzten 250 Zeilen kein PHP-Fatal/HTTP 500.');
			}
		}

		if ($readable < 1) {
			$items[] = self::item(
				'warn',
				'Keine Server-Fehlerprotokolle lesbar',
				'Die Diagnose kann nur Dateien auswerten, auf die der PHP-Prozess Zugriff hat. '
				. 'Aktuell ist kein PHP-, Apache- oder Nginx-Fehlerlog lesbar. '
				. 'Im Hosting sollte PHP error_log auf eine für PHP lesbare Datei zeigen, z. B. generated/php_errors.log. '
				. 'Ein HTTP 500, der vor dem Anwendungsstart entsteht, kann sonst nicht historisch angezeigt werden.'
			);
		} else {
			$items[] = self::item(
				'info',
				'Auswertungsumfang',
				$readable . ' lesbare Logdatei(en), ' . $recentErrors . ' passende Fehlerzeile(n). '
				. 'Angezeigt werden jeweils die letzten Treffer mit Zeitstempel, Datei und Zeile, soweit der Server diese protokolliert.'
			);
		}

		return self::wrapSection(
			'http-500-logs',
			'HTTP 500 / PHP-Fatalfehler',
			$recentErrors > 0 ? 'error' : ($readable > 0 ? 'ok' : 'warn'),
			$items
		);
	}

	private static function newestLogTimestamp(array $lines) {
		$newest = 0;
		foreach ($lines as $line) {
			$match = array();
			if (preg_match('/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})/', trim((string) $line), $match)
					|| preg_match('/^\[(\d{2}-[A-Za-z]{3}-\d{4} \d{2}:\d{2}:\d{2})/', trim((string) $line), $match)) {
				$timestamp = strtotime($match[1]);
				if ($timestamp !== false) $newest = max($newest, (int) $timestamp);
			}
		}
		return $newest;
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function sectionPhpEnvironment() {
		$items = array();
		$items[] = self::item('info', 'PHP-Version', PHP_VERSION);
		$items[] = self::item('info', 'memory_limit', (string) ini_get('memory_limit'));
		$items[] = self::item('info', 'max_execution_time', (string) ini_get('max_execution_time'));
		$base = defined('BASE_FOLDER') ? BASE_FOLDER : dirname(__FILE__) . '/../..';
		$coreClasses = array(
			'MatchSimulationExecutor' => $base . '/classes/MatchSimulationExecutor.class.php',
			'FormationDataService' => $base . '/classes/services/FormationDataService.class.php',
		);
		foreach ($coreClasses as $class => $path) {
			$loadError = '';
			if (!class_exists($class, true) && is_readable($path)) {
				try {
					require_once $path;
				} catch (Throwable $e) {
					$loadError = $e->getMessage();
				}
			}
			$loaded = class_exists($class, true);
			$items[] = self::item(
				$loaded ? 'ok' : 'warn',
				$class,
				$loaded ? 'Datei vorhanden und ladbar.' : ('Datei fehlt oder Parse-Fehler: ' . $path . ($loadError !== '' ? ' — ' . $loadError : ''))
			);
		}
		return self::wrapSection('php', 'PHP-Umgebung', 'ok', $items);
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function sectionLiveticker(DbConnection $db, $matchLimit) {
		$items = array();
		if (!class_exists('LivetickerCoverageDiagnosticsService', false)) {
			$path = dirname(__FILE__) . '/LivetickerCoverageDiagnosticsService.class.php';
			if (is_readable($path)) {
				require_once $path;
			}
		}
		if (!class_exists('LivetickerCoverageDiagnosticsService')) {
			$items[] = self::item('warn', 'Liveticker-Diagnose', 'Service nicht verfügbar.');
			return self::wrapSection('liveticker', 'Liveticker-Texte', 'warn', $items);
		}
		try {
			$report = LivetickerCoverageDiagnosticsService::buildReport($db, $matchLimit, 0);
			$never = isset($report['never_triggered_actions']) ? (array) $report['never_triggered_actions'] : array();
			$mislabeled = isset($report['mislabeled_db_actions']) ? count((array) $report['mislabeled_db_actions']) : 0;
			$items[] = self::item('info', 'Auswertungsbasis',
				'Letzte ' . (int) ($report['match_count'] ?? $matchLimit) . ' berechnete Spiele. '
				. 'Details: Admin → Simulation Test → Liveticker-Abdeckung.');
			if ($mislabeled > 0) {
				$items[] = self::item('warn', 'Falsch benannte DB-Aktionen', (string) $mislabeled
					. ' Einträge in spiel_text (Import-Altlasten) — können Trigger verhindern.');
			}
			if (count($never) > 0) {
				$top = array_slice($never, 0, 12);
				$lines = array();
				foreach ($top as $row) {
					if (is_array($row)) {
						$lines[] = (string) ($row['aktion'] ?? $row['action'] ?? '?')
							. ' (' . (int) ($row['text_count'] ?? 0) . ' Texte in DB, 0× ausgelöst)';
					}
				}
				$items[] = self::item('warn', 'Aktionen nie ausgelöst (Top 12)',
					implode("\n", $lines) . (count($never) > 12 ? "\n… und " . (count($never) - 12) . ' weitere' : ''));
			} else {
				$items[] = self::item('ok', 'Liveticker-Aktionen', 'Keine komplett ungenutzten Aktionen im Zeitraum.');
			}
		} catch (Throwable $e) {
			$items[] = self::item('error', 'Liveticker-Check', $e->getMessage());
		}
		$severity = 'ok';
		foreach ($items as $it) {
			if (($it['level'] ?? '') === 'error') {
				$severity = 'error';
			} elseif (($it['level'] ?? '') === 'warn' && $severity !== 'error') {
				$severity = 'warn';
			}
		}
		return self::wrapSection('liveticker', 'Liveticker-Texte', $severity, $items);
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function sectionSponsors(WebSoccer $websoccer, DbConnection $db, $clubIdFilter) {
		$items = array();
		if (!class_exists('SponsorsDataService')) {
			$items[] = self::item('warn', 'SponsorsDataService', 'Nicht verfügbar.');
			return self::wrapSection('sponsors', 'Hauptsponsor & Angebote', 'warn', $items);
		}
		SponsorsDataService::normalizeSponsorOfferData($db);
		$earliestLeague = max(1, (int) getConfig('sponsor_earliest_matchday', 3));
		$earliestCup = max(1, (int) getConfig('sponsor_earliest_cup_matches', 1));
		$items[] = self::item('info', 'Konfiguration',
			'sponsor_earliest_matchday=' . $earliestLeague
			. ' (letzter abgeschlossener Ligaspieltag), sponsor_earliest_cup_matches=' . $earliestCup);

		$where = "status = '1' AND nationalteam = '0' AND user_id IS NOT NULL AND user_id > 0";
		$params = array();
		if ($clubIdFilter > 0) {
			$where .= ' AND id = %d';
			$params[] = $clubIdFilter;
		}
		$res = $db->querySelect('id, name, liga_id, sponsor_id, sponsor_spiele', 'verein', $where, $params, $clubIdFilter > 0 ? 1 : 80);
		$blocked = 0;
		$eligible = 0;
		while ($club = $res->fetch_array()) {
			$clubId = (int) ($club['id'] ?? 0);
			$lastDone = class_exists('MatchesDataService')
				? (int) MatchesDataService::getMatchdayNumberOfTeam($websoccer, $db, $clubId) : 0;
			$maxScheduled = self::getMaxScheduledLeagueMatchday($db, $clubId);
			$can = SponsorsDataService::canClubChooseSponsors($websoccer, $db, $clubId);
			if ($can) {
				$eligible++;
			} else {
				$blocked++;
			}
			if ($clubIdFilter > 0 || $blocked <= 5) {
				$detail = self::buildSponsorClubDetail($websoccer, $db, $clubId, $club, $lastDone, $maxScheduled, $earliestLeague, $earliestCup, $can);
				$items[] = self::item($can ? 'ok' : 'info',
					($club['name'] ?? 'Verein') . ' (#' . $clubId . ')',
					$detail);
			}
		}
		$res->free();
		if ($clubIdFilter < 1 && $blocked > 5) {
			$items[] = self::item('info', 'Weitere Vereine',
				$blocked . ' Vereine noch ohne Freischaltung (Filter: ?club_id=ID).');
		}
		$mainSponsors = self::countQuery($db, 'sponsor',
			"(sponsor_type = 'main' OR sponsor_type = '' OR sponsor_type IS NULL)",
			null);
		$typedMain = self::countQuery($db, 'sponsor', "sponsor_type = 'main'", null);
		$legacyEmpty = self::countQuery($db, 'sponsor',
			"(sponsor_type = '' OR sponsor_type IS NULL)",
			null);
		$sideType = self::countQuery($db, 'sponsor', "sponsor_type = 'side'", null);
		$globalMain = self::countQuery($db, 'sponsor',
			"(sponsor_type = 'main' OR sponsor_type = '' OR sponsor_type IS NULL) AND is_global = 1",
			null);
		$items[] = self::item($mainSponsors > 0 ? 'ok' : 'error', 'Sponsor-Stammdaten (main)',
			$mainSponsors . ' gesamt (main: ' . $typedMain . ', leer: ' . $legacyEmpty . ', side: ' . $sideType . ', global: ' . $globalMain . ').');
		if ($clubIdFilter > 0) {
			$offers = SponsorsDataService::getSponsorOffersForSlot($websoccer, $db, $clubIdFilter, 'main');
			$items[] = self::item(count($offers) > 0 ? 'ok' : 'warn',
				'Test Hauptsponsor-Angebote Verein #' . $clubIdFilter,
				count($offers) . ' Angebote nach aktueller Abfrage-Logik.');
		} else {
			$sampleLeagues = array(1, 2, 3, 7, 11);
			$ligaLines = array();
			foreach ($sampleLeagues as $lid) {
				$c = self::countQuery($db, 'sponsor',
					"(sponsor_type = 'main' OR sponsor_type = '' OR sponsor_type IS NULL) AND (liga_id = 0 OR liga_id = %d)",
					$lid);
				$ligaLines[] = 'Liga ' . $lid . ': ' . $c . ' main-Treffer';
			}
			$items[] = self::item('info', 'Main-Sponsoren pro Liga (Stichprobe)', implode("\n", $ligaLines));
		}
		if (class_exists('StadiumSponsoringDataService', true)) {
			StadiumSponsoringDataService::ensureSchema($db);
			$namingPool = self::countQuery($db, 'stadium_sponsor', "sponsor_type = 'naming' AND active = 1", null);
			$adsPool = self::countQuery($db, 'stadium_sponsor', "sponsor_type = 'ads' AND active = 1", null);
			$items[] = self::item(
				($namingPool > 0 && $adsPool > 0) ? 'ok' : 'warn',
				'Stadion-Sponsor-Pool (Banden/Naming)',
				'Naming: ' . $namingPool . ', Banden (ads): ' . $adsPool
				. ' — Angebote erscheinen beim Besuch der Stadion-Seite (Kapazität ≥ '
				. (int) StadiumSponsoringDataService::adsMinCapacity() . ' für Banden).'
			);
			if ($namingPool < 1 || $adsPool < 1) {
				$items[] = self::item('info', 'Sponsor-Pool reparieren',
					'Im Adminbereich „Sponsor-Grunddaten anlegen“ ausführen. Der boardmg-Job verarbeitet danach neue Angebote.');
			}
		}
		return self::wrapSection('sponsors', 'Hauptsponsor & Angebote', $mainSponsors < 1 ? 'error' : 'ok', $items);
	}

	private static function buildSponsorClubDetail(WebSoccer $websoccer, DbConnection $db, $clubId, array $club, $lastDone, $maxScheduled, $earliestLeague, $earliestCup, $can) {
		$lines = array();
		$lines[] = 'Letzter abgeschlossener Ligaspieltag (berechnet=1): ' . $lastDone;
		$lines[] = 'Höchster geplanter Ligaspieltag in DB: ' . $maxScheduled;
		$lines[] = 'Freischaltung: ' . ($can ? 'JA' : 'NEIN')
			. ' (benötigt Ligaspieltag ≥ ' . $earliestLeague . ' abgeschlossen ODER ' . $earliestCup . ' Pokalspiel(e))';
		if (!$can) {
			if ($lastDone < $earliestLeague) {
				$lines[] = '→ Noch ' . ($earliestLeague - $lastDone) . ' abgeschlossene Spieltag(e) bis zur Freischaltung.';
			}
			if ($maxScheduled >= $earliestLeague && $lastDone < $earliestLeague) {
				$lines[] = '→ Spieltag ' . $maxScheduled . ' ist terminiert, zählt aber erst nach Abpfiff (berechnet=1).';
			}
		}
		$legacy = (int) ($club['sponsor_id'] ?? 0);
		$legacyGames = (int) ($club['sponsor_spiele'] ?? 0);
		if ($legacy > 0 && $legacyGames > 0) {
			$lines[] = 'Legacy-Sponsor aktiv (verein.sponsor_id=' . $legacy . ', Restspiele=' . $legacyGames . ').';
		}
		$contracts = SponsorsDataService::getActiveContractsByClubId($websoccer, $db, $clubId);
		$lines[] = 'Aktive Verträge (club_sponsor_contract): ' . count($contracts);
		$open = SponsorsDataService::getOpenSlotsByClubId($db, $clubId);
		$offerTotal = 0;
		foreach ((array) $open as $slotType => $indices) {
			$offers = SponsorsDataService::getSponsorOffersForSlot($websoccer, $db, $clubId, (string) $slotType);
			$c = is_array($offers) ? count($offers) : 0;
			$offerTotal += $c * count((array) $indices);
			if ($slotType === 'main' && count((array) $indices) > 0) {
				$lines[] = 'Hauptsponsor-Slot offen: ' . count((array) $indices) . ' Platz/Plätze, ' . $c . ' Angebote in Liga ' . (int) ($club['liga_id'] ?? 0);
				if ($c < 1 && $can) {
					$lines[] = '→ Keine passenden Sponsoren (liga_id/is_global/country_code; land vs. DE — nach Update SponsorsDataService.class.php deployen).';
				}
			}
		}
		if ($can && $offerTotal < 1 && !count($contracts)) {
			$lines[] = '→ Freigeschaltet, aber keine Angebote — sponsor-Tabelle oder Liga-Zuordnung prüfen.';
		}
		return implode("\n", $lines);
	}

	private static function getMaxScheduledLeagueMatchday(DbConnection $db, $clubId) {
		$clubId = (int) $clubId;
		$res = $db->querySelect(
			'MAX(spieltag) AS mx',
			'spiel',
			"spieltyp = 'Ligaspiel' AND (home_verein = %d OR gast_verein = %d)",
			array($clubId, $clubId),
			1
		);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		return $row ? (int) ($row['mx'] ?? 0) : 0;
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function sectionConfigHints() {
		$items = array();
		$checks = array(
			'sim_interval' => '7',
			'sim_batch_cap_enabled' => '0',
			'sim_skip_kickoff_delay' => '1',
			'sponsor_earliest_matchday' => '3',
			'webjobexecution_enabled' => '1',
		);
		foreach ($checks as $key => $recommended) {
			$cur = (string) getConfig($key, $recommended);
			if ($cur !== (string) $recommended) {
				$items[] = self::item('info', $key, 'Aktuell: ' . $cur . ' — empfohlen: ' . $recommended);
			}
		}
		if (!count($items)) {
			$items[] = self::item('ok', 'Kern-Einstellungen', 'Simulations- und Sponsor-Basiseinstellungen wie empfohlen.');
		}
		return self::wrapSection('config', 'Einstellungen (optionale Empfehlungen)', 'ok', $items);
	}

	private static function featureStatusItem(DbConnection $db, array $feature) {
		$name = (string) ($feature['name'] ?? 'Feature');
		$ok = array();
		$warn = array();
		$error = array();
		foreach ((array) ($feature['classes'] ?? array()) as $class) {
			$class = (string) $class;
			$loadError = '';
			if (self::classAvailable($class, $loadError)) {
				$ok[] = 'Klasse ' . $class;
			} else {
				$error[] = 'Klasse ' . $class . ' fehlt oder laedt nicht' . ($loadError !== '' ? ': ' . $loadError : '');
			}
		}
		foreach ((array) ($feature['files'] ?? array()) as $file) {
			$file = (string) $file;
			if (self::projectFileExists($file)) {
				$ok[] = 'Datei ' . $file;
			} else {
				$error[] = 'Datei fehlt: ' . $file;
			}
		}
		foreach ((array) ($feature['tables'] ?? array()) as $table) {
			$table = (string) $table;
			if (self::tableExists($db, $table)) {
				$ok[] = 'Tabelle ' . $table;
			} else {
				$error[] = 'Tabelle fehlt: ' . $table;
			}
		}
		foreach ((array) ($feature['columns'] ?? array()) as $columnRef) {
			$parts = explode('.', (string) $columnRef, 2);
			if (count($parts) !== 2) {
				$warn[] = 'Ungueltige Spaltenreferenz in Diagnose: ' . (string) $columnRef;
				continue;
			}
			if (!self::tableExists($db, $parts[0])) {
				$error[] = 'Spalte nicht pruefbar, Tabelle fehlt: ' . (string) $columnRef;
				continue;
			}
			if (self::columnExists($db, $parts[0], $parts[1])) {
				$ok[] = 'Spalte ' . (string) $columnRef;
			} else {
				$warn[] = 'Spalte fehlt/Upgrade noetig: ' . (string) $columnRef;
			}
		}
		foreach ((array) ($feature['admin_pages'] ?? array()) as $page) {
			$page = (string) $page;
			if (self::adminPageExists($page)) {
				$ok[] = 'Adminseite ' . $page;
			} else {
				$warn[] = 'Adminseite fehlt: ' . $page;
			}
		}
		$configLines = array();
		foreach ((array) ($feature['configs'] ?? array()) as $key) {
			$key = (string) $key;
			$value = '';
			try {
				$value = (string) getConfig($key, '');
			} catch (Throwable $e) {
				$warn[] = 'Config nicht lesbar: ' . $key . ' (' . $e->getMessage() . ')';
				continue;
			}
			$configLines[] = $key . '=' . ($value === '' ? '[leer/nicht gesetzt]' : $value);
		}
		if (count($configLines)) {
			$ok[] = 'Config: ' . implode(', ', $configLines);
		}
		$level = count($error) ? 'error' : (count($warn) ? 'warn' : 'ok');
		$detail = array();
		if (count($error)) {
			$detail[] = 'Fehler:';
			foreach ($error as $line) {
				$detail[] = '- ' . $line;
			}
		}
		if (count($warn)) {
			$detail[] = 'Anpassen/pruefen:';
			foreach ($warn as $line) {
				$detail[] = '- ' . $line;
			}
		}
		if (count($ok)) {
			$detail[] = 'OK:';
			foreach (array_slice($ok, 0, 18) as $line) {
				$detail[] = '- ' . $line;
			}
			if (count($ok) > 18) {
				$detail[] = '- ... ' . (count($ok) - 18) . ' weitere Checks OK';
			}
		}
		return self::item($level, $name, implode("\n", $detail));
	}

	private static function severityFromItems(array $items) {
		$severity = 'ok';
		foreach ($items as $it) {
			$level = (string) ($it['level'] ?? 'info');
			if ($level === 'error') {
				return 'error';
			}
			if ($level === 'warn') {
				$severity = 'warn';
			}
		}
		return $severity;
	}

	private static function classAvailable($class, &$loadError = '') {
		$loadError = '';
		try {
			return class_exists((string) $class, true);
		} catch (Throwable $e) {
			$loadError = $e->getMessage();
			return false;
		}
	}

	private static function projectFileExists($relativePath) {
		$base = defined('BASE_FOLDER') ? BASE_FOLDER : dirname(__FILE__) . '/../..';
		$relativePath = str_replace('\\', '/', (string) $relativePath);
		return is_readable(rtrim($base, '/\\') . '/' . ltrim($relativePath, '/'));
	}

	private static function adminPageExists($page) {
		$page = preg_replace('/\.php$/', '', (string) $page);
		$base = defined('BASE_FOLDER') ? BASE_FOLDER : dirname(__FILE__) . '/../..';
		return is_readable(rtrim($base, '/\\') . '/admin/pages/' . $page . '.php');
	}

	private static function tableExists(DbConnection $db, $table) {
		$table = (string) $table;
		if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
			return false;
		}
		try {
			$escaped = $db->connection->real_escape_string($table);
			$res = @$db->connection->query(
				"SELECT COUNT(*) AS c FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $escaped . "'"
			);
			$row = $res ? $res->fetch_assoc() : null;
			if ($res) {
				$res->free();
			}
			return $row && (int) ($row['c'] ?? 0) > 0;
		} catch (Throwable $e) {
			return false;
		}
	}

	private static function columnExists(DbConnection $db, $table, $column) {
		$table = (string) $table;
		$column = (string) $column;
		if (!preg_match('/^[A-Za-z0-9_]+$/', $table) || !preg_match('/^[A-Za-z0-9_]+$/', $column)) {
			return false;
		}
		try {
			$escapedTable = $db->connection->real_escape_string($table);
			$escapedColumn = $db->connection->real_escape_string($column);
			$res = @$db->connection->query(
				"SELECT COUNT(*) AS c FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE()"
				. " AND TABLE_NAME = '" . $escapedTable . "' AND COLUMN_NAME = '" . $escapedColumn . "'"
			);
			$row = $res ? $res->fetch_assoc() : null;
			if ($res) {
				$res->free();
			}
			return $row && (int) ($row['c'] ?? 0) > 0;
		} catch (Throwable $e) {
			return false;
		}
	}

	private static function missingColumns(DbConnection $db, $table, array $columns) {
		$missing = array();
		if (!self::tableExists($db, $table)) {
			return array('Tabelle fehlt: ' . $table);
		}
		foreach ($columns as $column) {
			if (!self::columnExists($db, $table, (string) $column)) {
				$missing[] = (string) $column;
			}
		}
		return $missing;
	}

	private static function countXmlNodes(SimpleXMLElement $xml, $path) {
		$nodes = $xml->xpath($path);
		return is_array($nodes) ? count($nodes) : 0;
	}

	/**
	 * @param string $level ok|warn|error|info
	 * @return array<string,string>
	 */
	private static function item($level, $title, $detail) {
		return array(
			'level' => $level,
			'title' => (string) $title,
			'detail' => (string) $detail,
		);
	}

	/**
	 * @param array<int,array<string,string>> $items
	 * @return array<string,mixed>
	 */
	private static function wrapSection($id, $title, $severity, array $items) {
		return array(
			'id' => $id,
			'title' => $title,
			'severity' => $severity,
			'items' => $items,
		);
	}

	private static function countQuery(DbConnection $db, $table, $where, $params) {
		$res = $db->querySelect('COUNT(*) AS hits', $table, $where, $params, 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		return (int) ($row['hits'] ?? 0);
	}

	/**
	 * @return array<int,string>
	 */
	private static function tailFile($path, $lines = 30) {
		$lines = max(5, (int) $lines);
		if (!is_readable($path)) {
			return array();
		}
		$handle = @fopen($path, 'rb');
		if ($handle === false) {
			return array();
		}
		$buffer = '';
		$position = @filesize($path);
		if ($position === false) {
			@fclose($handle);
			return array();
		}
		$chunkSize = 8192;
		while ($position > 0 && substr_count($buffer, "\n") <= $lines) {
			$readSize = min($chunkSize, $position);
			$position -= $readSize;
			if (@fseek($handle, $position) !== 0) {
				break;
			}
			$chunk = @fread($handle, $readSize);
			if ($chunk === false) {
				break;
			}
			$buffer = $chunk . $buffer;
		}
		@fclose($handle);
		$rows = preg_split('/\r\n|\r|\n/', $buffer);
		if (!is_array($rows)) {
			return array();
		}
		if (count($rows) && end($rows) === '') {
			array_pop($rows);
		}
		return array_slice($rows, -$lines);
	}
}
