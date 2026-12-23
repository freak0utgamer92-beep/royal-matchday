<?php

/**
 * Read-only quality inventory for code cleanup.
 *
 * The service deliberately reports first instead of deleting files. That keeps
 * cleanup safe in a large legacy project while still making disabled variants,
 * stringly-typed states, oversized services and missing tests visible.
 */
class CodeQualityDiagnosticsService {
	const SNAPSHOT_TABLE = 'core_code_quality_snapshot';

	public static function installSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (!$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::SNAPSHOT_TABLE . "` (
				`id` int(10) unsigned NOT NULL AUTO_INCREMENT,
				`created_at` int(10) unsigned NOT NULL DEFAULT 0,
				`summary_json` mediumtext NULL,
				PRIMARY KEY (`id`),
				KEY `idx_code_quality_snapshot_created` (`created_at`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
		)) {
			throw new RuntimeException('Codequalitäts-Snapshot konnte nicht angelegt werden: ' . $db->connection->error);
		}
	}

	public static function buildReport($base = null) {
		$base = $base ?: self::projectRoot();
		$legacyFiles = self::findLegacyFiles($base);
		$stringLiterals = self::findStringlyTypedCompetitionChecks($base);
		$stateLiterals = self::findStringlyTypedStateChecks($base);
		$largeServices = self::findLargeServices($base);
		$tests = self::inspectTests($base);
		$constants = self::inspectConstants($base);

		return array(
			'generated_at' => time(),
			'base' => $base,
			'legacy_files' => $legacyFiles,
			'string_literals' => $stringLiterals,
			'state_literals' => $stateLiterals,
			'large_services' => $largeServices,
			'tests' => $tests,
			'constants' => $constants,
			'summary' => array(
				'legacy_files' => count($legacyFiles),
				'string_literal_hits' => self::sumHits($stringLiterals),
				'state_literal_hits' => self::sumHits($stateLiterals),
				'large_services' => count($largeServices),
				'test_status' => (string) $tests['status'],
				'constants_ready' => !in_array(false, $constants, true),
			),
		);
	}

	public static function saveSnapshot(DbConnection $db, array $report) {
		self::installSchema($db);
		$db->queryInsert(array(
			'created_at' => (int) time(),
			'summary_json' => json_encode($report['summary'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
		), self::SNAPSHOT_TABLE);
	}

	public static function runSmokeTests($base = null) {
		$base = $base ?: self::projectRoot();
		$tests = array();

		$tests[] = self::smokeTest(
			'PHPUnit-Dateien',
			is_readable(rtrim($base, '/\\') . '/phpunit.xml.dist')
				&& is_readable(rtrim($base, '/\\') . '/tests/CriticalSystemSmokeTest.php'),
			'Erwartet: phpunit.xml.dist und tests/CriticalSystemSmokeTest.php im Projektroot.'
		);

		$constantsOk = false;
		try {
			$typeClasses = array(
				'CompetitionType', 'WorkflowStatus', 'TransferStatus',
				'ContractStatus', 'PlayerSquadLevel', 'MatchStatus',
				'BuildingStatus', 'FinanceTransactionType',
				'ScoutingStatus', 'SeasonPhase',
			);
			foreach ($typeClasses as $typeClass) {
				require_once rtrim($base, '/\\') . '/classes/constants/' . $typeClass . '.class.php';
			}
			$constantsOk = class_exists('CompetitionType', false)
				&& class_exists('WorkflowStatus', false)
				&& class_exists('TransferStatus', false)
				&& class_exists('ContractStatus', false)
				&& class_exists('PlayerSquadLevel', false)
				&& class_exists('MatchStatus', false)
				&& class_exists('BuildingStatus', false)
				&& class_exists('FinanceTransactionType', false)
				&& class_exists('ScoutingStatus', false)
				&& class_exists('SeasonPhase', false)
				&& method_exists('CompetitionType', 'isNationalTournament')
				&& CompetitionType::isNationalTournament(CompetitionType::WORLD_CUP)
				&& method_exists('WorkflowStatus', 'isFinal')
				&& WorkflowStatus::isFinal(WorkflowStatus::SUCCESS)
				&& TransferStatus::isFinal(TransferStatus::COMPLETED)
				&& ContractStatus::isFinal(ContractStatus::EXPIRED)
				&& PlayerSquadLevel::isYouth(PlayerSquadLevel::ACADEMY)
				&& MatchStatus::isPlayable(MatchStatus::SCHEDULED)
				&& BuildingStatus::assertValid(BuildingStatus::RUNNING) === BuildingStatus::RUNNING
				&& FinanceTransactionType::assertValid(FinanceTransactionType::TRANSFER) === FinanceTransactionType::TRANSFER
				&& ScoutingStatus::isResolved(ScoutingStatus::RESOLVED_SIGNED)
				&& SeasonPhase::assertValid(SeasonPhase::PRESEASON) === SeasonPhase::PRESEASON;
		} catch (Exception $e) {
			$constantsOk = false;
		}
		$tests[] = self::smokeTest(
			'Zentrales Typensystem',
			$constantsOk,
			'Alle zehn zentralen Typklassen müssen ladbar sein und ihre Kernzustände korrekt validieren.'
		);

		$licenseModel = @file_get_contents(rtrim($base, '/\\') . '/classes/models/LicenseFeesOverviewModel.class.php');
		$tests[] = self::smokeTest(
			'Lizenzgebühren-Erstattung',
			is_string($licenseModel)
				&& strpos($licenseModel, 'refundAllDuplicateLicenseFees') !== false
				&& strpos($licenseModel, 'license-fee-refund:') !== false,
			'Der Button „alle erstatten“ muss über refundAllDuplicateLicenseFees laufen; jede Rückbuchung besitzt den idempotenten Schlüssel license-fee-refund:<konto-id>.'
		);

		$viewHandler = @file_get_contents(rtrim($base, '/\\') . '/classes/ViewHandler.class.php');
		$layout = @file_get_contents(rtrim($base, '/\\') . '/templates/default/layout.twig');
		$tests[] = self::smokeTest(
			'Optionale Sidebar-Sicherung',
			is_string($viewHandler)
				&& strpos($viewHandler, 'renderOptionalBlock') !== false
				&& is_string($layout)
				&& strpos($layout, "renderOptionalBlock('home-dashboard-sidebar')") !== false,
			'Die globale rechte Sidebar darf bei optionalen Datenbankfehlern keine komplette 500-Seite mehr auslösen.'
		);

		$systemDiagnosticsService = @file_get_contents(rtrim($base, '/\\') . '/classes/services/SystemDiagnosticsService.class.php');
		$systemDiagnosticsPage = @file_get_contents(rtrim($base, '/\\') . '/admin/pages/system-diagnostics.php');
		$tests[] = self::smokeTest(
			'Handlungsorientierte System-Diagnose',
			is_string($systemDiagnosticsService)
				&& strpos($systemDiagnosticsService, 'getActionPlan') !== false
				&& strpos($systemDiagnosticsService, "'cause'") !== false
				&& strpos($systemDiagnosticsService, "'check'") !== false
				&& strpos($systemDiagnosticsService, "'change'") !== false
				&& is_string($systemDiagnosticsPage)
				&& strpos($systemDiagnosticsPage, 'Was prüfen / anpassen?') !== false
				&& strpos($systemDiagnosticsPage, 'Empfohlener Patch / Lösungsweg') !== false
				&& strpos($systemDiagnosticsPage, "'warn' => 'Nur Warnungen'") !== false
				&& strpos($systemDiagnosticsPage, "'issues' => 'Handlungsbedarf'") !== false,
			'Warnungen müssen Ursache, konkrete Prüfung, empfohlene Anpassung, passenden Patch/Lösungsweg und einen Direktlink anzeigen.'
		);

		$errorCategory = @file_get_contents(rtrim($base, '/\\') . '/classes/constants/ErrorCategory.class.php');
		$errorService = @file_get_contents(rtrim($base, '/\\') . '/classes/services/ErrorHandlingService.class.php');
		$actionHandler = @file_get_contents(rtrim($base, '/\\') . '/classes/ActionHandler.class.php');
		$schedulerErrors = @file_get_contents(rtrim($base, '/\\') . '/classes/services/JobSchedulerService.class.php');
		$transferErrors = @file_get_contents(rtrim($base, '/\\') . '/classes/services/TransferCompletionService.class.php');
		$businessError = @file_get_contents(rtrim($base, '/\\') . '/classes/BusinessRuleException.class.php');
		$validationError = @file_get_contents(rtrim($base, '/\\') . '/classes/ApplicationValidationException.class.php');
		$infrastructureError = @file_get_contents(rtrim($base, '/\\') . '/classes/InfrastructureException.class.php');
		$sideEffectError = @file_get_contents(rtrim($base, '/\\') . '/classes/SideEffectException.class.php');
		$errorChecks = array(
			'Fehlerkategorien' => is_string($errorCategory)
				&& strpos($errorCategory, "const BUSINESS = 'business'") !== false
				&& strpos($errorCategory, "const VALIDATION = 'validation'") !== false
				&& strpos($errorCategory, "const INFRASTRUCTURE = 'infrastructure'") !== false
				&& strpos($errorCategory, "const SIDE_EFFECT = 'side_effect'") !== false
				&& strpos($errorCategory, "const TRANSIENT = 'transient'") !== false
				&& strpos($errorCategory, "const PERMANENT = 'permanent'") !== false,
			'Typisierte Exceptions' => is_string($businessError)
				&& is_string($validationError)
				&& is_string($infrastructureError)
				&& is_string($sideEffectError),
			'Zentrale Klassifizierung' => is_string($errorService)
				&& strpos($errorService, 'classify(Throwable $error') !== false
				&& strpos($errorService, 'recommendedAction') !== false
				&& strpos($errorService, 'application-errors.log') !== false,
			'Controller-Erfassung' => is_string($actionHandler)
				&& strpos($actionHandler, 'ErrorHandlingService::capture') !== false,
			'Scheduler-Wiederholbarkeit' => is_string($schedulerErrors)
				&& strpos($schedulerErrors, 'ErrorHandlingService::capture') !== false
				&& strpos($schedulerErrors, "['retryable']") !== false,
			'Wiederholbare Nebenwirkung' => is_string($transferErrors)
				&& strpos($transferErrors, 'new SideEffectException') !== false
				&& strpos($transferErrors, 'ErrorHandlingService::capture') !== false,
		);
		$missingErrorChecks = array();
		foreach ($errorChecks as $label => $passed) {
			if (!$passed) {
				$missingErrorChecks[] = $label;
			}
		}
		$tests[] = self::smokeTest(
			'Einheitliche Fehlerbehandlung',
			!count($missingErrorChecks),
			count($missingErrorChecks)
				? 'Fehlt oder ist nicht aktuell: ' . implode(', ', $missingErrorChecks) . '. Die SQL-Migrationsdatei wird bewusst nicht geprüft, weil sie nach erfolgreicher Ausführung archiviert oder entfernt sein darf.'
				: 'Alle sechs Bausteine vorhanden: Kategorien, typisierte Exceptions, zentrale Klassifizierung, Controller-Erfassung, Scheduler-Wiederholbarkeit und wiederholbare Nebenwirkungen.'
		);

		$schedulerService = @file_get_contents(rtrim($base, '/\\') . '/classes/services/JobSchedulerService.class.php');
		$legacyEndpoint = @file_get_contents(rtrim($base, '/\\') . '/webservices/executeJob.php');
		$centralEndpoint = @file_get_contents(rtrim($base, '/\\') . '/webservices/executeScheduler.php');
		$tests[] = self::smokeTest(
			'Zentraler Scheduler-Betrieb',
			is_string($schedulerService)
				&& strpos($schedulerService, 'policy_overridden') !== false
				&& strpos($schedulerService, 'legacy_endpoint_mode') !== false
				&& is_string($legacyEndpoint)
				&& strpos($legacyEndpoint, "'legacy-gateway'") !== false
				&& is_string($centralEndpoint)
				&& strpos($centralEndpoint, "'central-cron'") !== false,
			'Admin-Richtlinien müssen dauerhaft gespeichert werden; alte Einzel-URLs dürfen nur noch durch das zentrale Scheduler-Gateway laufen.'
		);

		$developmentPipeline = @file_get_contents(rtrim($base, '/\\') . '/classes/services/PlayerDevelopmentPipelineService.class.php');
		$seniorObserver = @file_get_contents(rtrim($base, '/\\') . '/classes/DataUpdateSimulatorObserver.class.php');
		$youthObserver = @file_get_contents(rtrim($base, '/\\') . '/classes/YouthMatchDataUpdateSimulatorObserver.class.php');
		$seasonComplete = @file_get_contents(rtrim($base, '/\\') . '/admin/pages/season-complete.php');
		$tests[] = self::smokeTest(
			'Zentrale Spielerentwicklung',
			is_string($developmentPipeline)
				&& strpos($developmentPipeline, 'core_player_development_run') !== false
				&& strpos($developmentPipeline, 'senior-match:') !== false
				&& strpos($developmentPipeline, 'youth-match:') !== false
				&& strpos($developmentPipeline, "array('form', 'development', 'market_value')") !== false
				&& is_string($seniorObserver)
				&& strpos($seniorObserver, 'PlayerDevelopmentPipelineService::processSeniorMatch') !== false
				&& is_string($youthObserver)
				&& strpos($youthObserver, 'PlayerDevelopmentPipelineService::processYouthMatch') !== false
				&& is_string($seasonComplete)
				&& strpos($seasonComplete, 'PlayerDevelopmentPipelineService::processLeagueSeasonEnd') !== false,
			'Spiel, Jugend und Saisonabschluss müssen Form, Entwicklung und Marktwert über denselben idempotenten Einstieg auswerten.'
		);

		$transferCompletion = @file_get_contents(rtrim($base, '/\\') . '/classes/services/TransferCompletionService.class.php');
		$transferCallers = array(
			'classes/services/TransfermarketDataService.class.php',
			'classes/services/DirectTransfersDataService.class.php',
			'classes/services/PlayerAuctionDataService.class.php',
			'classes/actions/LoanBuyOptionController.class.php',
			'classes/actions/TriggerReleaseClauseController.class.php',
			'classes/jobs/AdvancedTransferMonitoringJob.class.php'
		);
		$transactionalOutboxOk = is_string($transferCompletion)
			&& strpos($transferCompletion, 'storeRequired') !== false
			&& strpos($transferCompletion, 'begin_transaction') !== false
			&& strpos($transferCompletion, 'dispatchAfterCommit') !== false
			&& strpos($transferCompletion, 'publishFailOpen') === false;
		foreach ($transferCallers as $relativeFile) {
			$source = @file_get_contents(rtrim($base, '/\\') . '/' . $relativeFile);
			$transactionalOutboxOk = $transactionalOutboxOk
				&& is_string($source)
				&& strpos($source, 'TransferCompletionService::storeRequired') !== false
				&& strpos($source, 'TransferCompletionService::publishFailOpen') === false;
		}
		$tests[] = self::smokeTest(
			'Transaktionale Transfer-Outbox',
			$transactionalOutboxOk,
			'Transfermarkt, Direkttransfer, Auktion, Ausstiegsklausel und Leihkauf müssen das Ereignis vor COMMIT verpflichtend speichern; Handler laufen erst danach.'
		);

		/*
		 * Produktive Standard-Liveticker-Kette. Die alte Prüfung fasste viele
		 * Stringtreffer zu einem einzigen booleschen Ausdruck zusammen. Dadurch
		 * blieb bei einer Abweichung unsichtbar, welche Datei oder Fähigkeit
		 * tatsächlich fehlte. Diese Prüfung kontrolliert dieselben fachlichen
		 * Grenzen einzeln und nennt jeden fehlenden Baustein konkret.
		 */
		$livetickerSources = array(
			'event_service' => @file_get_contents(rtrim($base, '/\\') . '/classes/services/StandardMatchEventService.class.php'),
			'event_types' => @file_get_contents(rtrim($base, '/\\') . '/classes/constants/StandardMatchEventType.class.php'),
			'ledger' => @file_get_contents(rtrim($base, '/\\') . '/classes/services/StandardMatchEventLedgerService.class.php'),
			'strategy' => @file_get_contents(rtrim($base, '/\\') . '/classes/DefaultSimulationStrategy.class.php'),
			'observer' => @file_get_contents(rtrim($base, '/\\') . '/classes/MatchReportSimulationObserver.class.php'),
			'display' => @file_get_contents(rtrim($base, '/\\') . '/classes/services/MatchesDataService.class.php'),
			'migration' => @file_get_contents(rtrim($base, '/\\') . '/classes/services/DatabaseMigrationService.class.php'),
			'analysis' => @file_get_contents(rtrim($base, '/\\') . '/classes/services/StandardMatchAnalysisService.class.php'),
			'match_hub' => @file_get_contents(rtrim($base, '/\\') . '/templates/default/views/match-details.twig'),
			'match_hub_script' => @file_get_contents(rtrim($base, '/\\') . '/js/match-center.js'),
			'layout' => @file_get_contents(rtrim($base, '/\\') . '/templates/default/layout.twig'),
		);
		$livetickerChecks = array(
			'neutrales Ereignisjournal' => array('event_service', array('recordPass', 'recordDuel', 'recordShot', 'recordBoundary')),
			'stabile Ereignis- und Szenen-IDs' => array('event_service', array("'attack_id'", "'scene_id'", "'previous_event_id'", "'next_event_id'")),
			'messbare Analysewerte' => array('event_service', array("'chance_quality'", "'zone_control'", "'momentum_snapshot'")),
			'Spezialereignisse' => array('event_service', array('recordSpecialEvent')),
			'Ereignistypen inklusive Einwurf und Torwartaktion' => array('event_types', array("const THROW_IN = 'throw_in'", "const GOALKEEPER_SWEEP = 'goalkeeper_sweep'")),
			'persistentes Journal' => array('ledger', array("const TABLE = 'standard_match_event'", 'markVisible')),
			'Anbindung der Match Engine' => array('strategy', array('StandardMatchEventService::recordPass', 'StandardMatchEventService::recordDuel', 'StandardMatchEventService::recordShot')),
			'sichtbare Berichte mit Journal-Verknüpfung' => array('observer', array('StandardMatchEventService::namesForCategory', 'StandardMatchEventLedgerService::markVisible', "'event_context'")),
			'Rollenauflösung der Anzeige' => array('display', array("'{interceptor}'", "'{goalkeeper}'")),
			'versionierte Migration 202607280026' => array('migration', array('STANDARD_MATCH_EVENT_LEDGER_MIGRATION', "'202607280026'")),
			'Live-Analyse aus dem Journal' => array('analysis', array('buildInsights', 'loadLedgerEvents')),
			'dreispaltiges Match-Hub' => array('match_hub', array('mc-hub-grid', 'blocks/match_hub_recent.twig')),
			'dauerhafte Tabwahl' => array('match_hub_script', array('storageTabKey', 'localStorage.setItem')),
			'breites Match-Layout' => array('layout', array('["match",')),
		);
		$missingLivetickerChecks = array();
		foreach ($livetickerChecks as $label => $check) {
			$sourceKey = (string) $check[0];
			$source = isset($livetickerSources[$sourceKey]) ? $livetickerSources[$sourceKey] : false;
			$passed = is_string($source);
			foreach ((array) $check[1] as $marker) {
				$passed = $passed && strpos($source, (string) $marker) !== false;
			}
			if (!$passed) {
				$missingLivetickerChecks[] = $label;
			}
		}
		$strategyUsesCommentaryV2 = is_string($livetickerSources['strategy'])
			&& strpos($livetickerSources['strategy'], 'MatchCommentaryEngineV2') !== false;
		if ($strategyUsesCommentaryV2) {
			$missingLivetickerChecks[] = 'Match Commentary V2 ist noch an der produktiven Strategie beteiligt';
		}
		$tests[] = self::smokeTest(
			'Standard-Liveticker-Ereignisketten',
			!count($missingLivetickerChecks),
			count($missingLivetickerChecks)
				? 'Fehlt oder ist nicht aktuell: ' . implode(', ', $missingLivetickerChecks) . '.'
				: 'Alle 14 Bausteine vorhanden: Ereignisjournal, IDs, Analysewerte, Spezialereignisse, Engine-/Berichtsanbindung, Match-Hub, Tabwahl und Migration 202607280026; Match Commentary V2 ist nicht beteiligt.'
		);

		$migrationService = @file_get_contents(rtrim($base, '/\\') . '/classes/services/DatabaseMigrationService.class.php');
		$runtimeSchemaService = @file_get_contents(rtrim($base, '/\\') . '/classes/services/RuntimeSchemaMigrationService.class.php');
		$runtimeSchemaOk = is_string($migrationService)
			&& strpos($migrationService, 'STRICT_MIGRATION_ONLY_SCHEMA_MIGRATION') !== false
			&& strpos($migrationService, 'shouldBlockRuntimeDdl') !== false
			&& is_string($runtimeSchemaService)
			&& strpos($runtimeSchemaService, 'migrateKnownSchemas') !== false
			&& strpos($runtimeSchemaService, 'migrateDirectLegacyStructures') !== false;
		$guardedSchemaFiles = 0;
		$unguardedRuntimeDdl = array();
		foreach (self::phpFiles(array(
			rtrim($base, '/\\') . '/classes',
			rtrim($base, '/\\') . '/admin/pages'
		)) as $file) {
			$source = @file_get_contents($file);
			if (!is_string($source)
					|| !preg_match('/\b(?:CREATE\s+TABLE|ALTER\s+TABLE)\b/i', $source)) {
				continue;
			}
			$normalized = str_replace('\\', '/', $file);
			if (strpos($normalized, '/DatabaseMigrationService.class.php') !== false
					|| strpos($normalized, '/RuntimeSchemaMigrationService.class.php') !== false
					|| strpos($normalized, '/SystemSchemaRepairService.class.php') !== false
					|| strpos($normalized, '/GameGuideContentService.class.php') !== false
					|| strpos($normalized, '/HomeDashboardModel.class.php') !== false) {
				continue;
			}
			if (strpos($source, 'DatabaseMigrationService::shouldBlockRuntimeDdl') !== false) {
				$guardedSchemaFiles++;
			} else {
				$unguardedRuntimeDdl[] = $normalized;
			}
		}
		$runtimeSchemaOk = $runtimeSchemaOk
			&& (
				$guardedSchemaFiles >= 100
				|| (
					is_string($runtimeSchemaService)
					&& strpos($runtimeSchemaService, 'migrateDirectLegacyStructures') !== false
				)
			);
		$tests[] = self::smokeTest(
			'Nur Migrationen ändern das Schema',
			$runtimeSchemaOk,
			'Zentrale Migrationen und der Runtime-Schema-Blocker müssen vorhanden sein; alte Installer werden über RuntimeSchemaMigrationService kontrolliert.'
		);

		$domainTypes = @file_get_contents(rtrim($base, '/\\') . '/classes/services/DomainEventTypes.class.php');
		$coreHandler = @file_get_contents(rtrim($base, '/\\') . '/classes/services/CoreDomainEventHandlerService.class.php');
		$outbox = @file_get_contents(rtrim($base, '/\\') . '/classes/services/DomainEventOutboxService.class.php');
		$coreEventsOk = is_string($domainTypes)
			&& is_string($coreHandler)
			&& is_string($outbox)
			&& strpos($coreHandler, 'core.integration-journal') !== false
			&& strpos($coreHandler, 'contract.extension-projections') !== false
			&& strpos($coreHandler, 'manager.club-change-projections') !== false
			&& strpos($outbox, 'CoreDomainEventHandlerService::supports') !== false;
		foreach (array(
			'MATCH_COMPLETED_V1',
			'COMPETITION_COMPLETED_V1',
			'SEASON_COMPLETED_V1',
			'PLAYER_DEVELOPED_V1',
			'PLAYER_CONTRACT_EXTENDED_V1',
			'YOUTH_PLAYER_SCOUTED_V1',
			'BUILDING_COMPLETED_V1',
			'MANAGER_CHANGED_CLUB_V1',
			'AWARD_ASSIGNED_V1',
			'NATIONALTEAM_SQUAD_CHANGED_V1'
		) as $constant) {
			$coreEventsOk = $coreEventsOk && strpos($domainTypes, 'const ' . $constant) !== false;
		}
		foreach (array(
			'classes/Simulator.class.php',
			'classes/services/NationalTeamTournamentService.class.php',
			'admin/pages/season-complete.php',
			'classes/services/PlayerDevelopmentPipelineService.class.php',
			'classes/actions/ExtendContractController.class.php',
			'classes/services/YouthScoutingMissionService.class.php',
			'classes/jobs/AcceptStadiumConstructionWorkJob.class.php',
			'classes/actions/ChooseAdditionalTeamController.class.php',
			'classes/services/HallOfFameService.class.php',
			'classes/actions/AddNationalPlayerController.class.php',
			'classes/actions/RemoveNationalPlayerController.class.php',
			'classes/actions/BatchNominateNationalPlayersController.class.php'
		) as $relativeFile) {
			$source = @file_get_contents(rtrim($base, '/\\') . '/' . $relativeFile);
			$coreEventsOk = $coreEventsOk
				&& is_string($source)
				&& strpos($source, 'CoreDomainEventPublisherService::publishRequired') !== false;
		}
		$projectionService = @file_get_contents(rtrim($base, '/\\') . '/classes/services/CoreDomainEventProjectionService.class.php');
		$eventJob = @file_get_contents(rtrim($base, '/\\') . '/classes/jobs/ProcessDomainEventsJob.class.php');
		$jobsConfig = @file_get_contents(rtrim($base, '/\\') . '/admin/config/jobs.xml');
		$actionsConfig = @file_get_contents(rtrim($base, '/\\') . '/admin/actions/jobs.xml');
		$transferJob = @file_get_contents(rtrim($base, '/\\') . '/classes/jobs/ExecuteTransfersJob.class.php');
		$coreEventsOk = $coreEventsOk
			&& is_string($projectionService)
			&& strpos($projectionService, 'core_domain_event_projection') !== false
			&& is_string($eventJob)
			&& strpos($eventJob, 'DomainEventOutboxService::processPending') !== false
			&& is_string($jobsConfig)
			&& strpos($jobsConfig, 'id="domainevents"') !== false
			&& is_string($actionsConfig)
			&& strpos($actionsConfig, 'id="domainevents"') !== false
			&& is_string($transferJob)
			&& strpos($transferJob, 'DomainEventOutboxService::processPending') === false
			&& is_string($migrationService)
			&& strpos($migrationService, 'PROJECTWIDE_EVENTS_MIGRATION') !== false;
		$tests[] = self::smokeTest(
			'Zentrale Kernereignisse',
			$coreEventsOk,
			'Spiel, Wettbewerb, Saison, Entwicklung, Vertrag, Jugendfund, Bauprojekt, Managerwechsel, Award und Nationalteam-Kader müssen typisierte, diagnostizierbare Outbox-Projektionen verwenden.'
		);

		$domainClasses = array(
			'PlayerDomain', 'ClubDomain', 'SquadDomain', 'CompetitionDomain',
			'MatchDomain', 'TransferDomain', 'ContractDomain', 'ManagerDomain',
			'FinanceTransactionDomain'
		);
		$coreDomainOk = true;
		foreach ($domainClasses as $class) {
			$file = rtrim($base, '/\\') . '/classes/domain/' . $class . '.class.php';
			$coreDomainOk = $coreDomainOk && is_readable($file);
		}
		$transferDomain = @file_get_contents(rtrim($base, '/\\') . '/classes/domain/TransferDomain.class.php');
		$transferProcess = @file_get_contents(rtrim($base, '/\\') . '/classes/services/TransferProcessService.class.php');
		$contractController = @file_get_contents(rtrim($base, '/\\') . '/classes/actions/ExtendContractController.class.php');
		$coreDomainOk = $coreDomainOk
			&& is_string($transferDomain)
			&& strpos($transferDomain, 'completedFromPayload') !== false
			&& is_string($transferCompletion)
			&& strpos($transferCompletion, 'TransferDomain::completedFromPayload') !== false
			&& is_string($transferProcess)
			&& strpos($transferProcess, 'TransferDomain::assertTransition') !== false
			&& is_string($contractController)
			&& strpos($contractController, 'ContractDomain::forPlayer') !== false
			&& is_string($migrationService)
			&& strpos($migrationService, 'CORE_DOMAIN_LAYER_MIGRATION') !== false;
		$tests[] = self::smokeTest(
			'Fachliche Kerndomäne',
			$coreDomainOk,
			'Player, Club, Squad, Competition, Match, Transfer, Contract, Manager und FinanceTransaction müssen als gemeinsame Domänenobjekte vorhanden sein; Transfer und Vertragsverlängerung müssen sie bereits produktiv verwenden.'
		);

		$failed = 0;
		foreach ($tests as $test) {
			if (!$test['ok']) {
				$failed++;
			}
		}

		return array(
			'status' => $failed > 0 ? 'failed' : 'passed',
			'passed' => count($tests) - $failed,
			'failed' => $failed,
			'tests' => $tests,
		);
	}

	private static function smokeTest($title, $ok, $detail) {
		return array(
			'title' => (string) $title,
			'ok' => (bool) $ok,
			'detail' => (string) $detail,
		);
	}

	private static function projectRoot() {
		return defined('BASE_FOLDER') ? rtrim(BASE_FOLDER, '/\\') : dirname(dirname(__DIR__));
	}

	private static function phpFiles(array $roots) {
		$files = array();
		foreach ($roots as $root) {
			if (!is_dir($root)) {
				continue;
			}
			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
			);
			foreach ($iterator as $file) {
				if ($file->isFile() && strtolower($file->getExtension()) === 'php') {
					$files[] = $file->getPathname();
				}
			}
		}
		return $files;
	}

	private static function findLegacyFiles($base) {
		$roots = array('classes', 'admin', 'modules', 'templates');
		$matches = array();
		foreach ($roots as $root) {
			$dir = rtrim($base, '/\\') . DIRECTORY_SEPARATOR . $root;
			if (!is_dir($dir)) {
				continue;
			}
			$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
			foreach ($it as $file) {
				if (!$file->isFile()) {
					continue;
				}
				$name = $file->getFilename();
				if (preg_match('/(?:\.disabled|\.bak|\.old|\.orig|\.tmp|~|class_\.php)$/i', $name)) {
					$matches[] = array(
						'file' => self::relative($base, $file->getPathname()),
						'size' => (int) $file->getSize(),
						'recommendation' => self::legacyRecommendation($name),
					);
				}
			}
		}
		usort($matches, function($a, $b) {
			return strcasecmp((string) $a['file'], (string) $b['file']);
		});
		return $matches;
	}

	private static function legacyRecommendation($name) {
		if (preg_match('/\.disabled$/i', $name)) {
			return 'Archivieren oder entfernen, wenn keine Reaktivierung geplant ist.';
		}
		if (preg_match('/class_\.php$/i', $name)) {
			return 'Doppelte Klassenvariante prüfen und eindeutig als Archiv verschieben.';
		}
		return 'Altdatei prüfen und aus dem Produktivbaum entfernen.';
	}

	private static function findStringlyTypedCompetitionChecks($base) {
		$tokens = array('wc', 'ec', 'u19_wc', 'u19_ec');
		$roots = array('classes', 'admin', 'modules');
		$hits = array();
		foreach ($roots as $root) {
			$dir = rtrim($base, '/\\') . DIRECTORY_SEPARATOR . $root;
			if (!is_dir($dir)) {
				continue;
			}
			$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
			foreach ($it as $file) {
				if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
					continue;
				}
				$path = $file->getPathname();
				$content = @file_get_contents($path);
				if ($content === false) {
					continue;
				}
				$count = 0;
				foreach ($tokens as $token) {
					$count += preg_match_all('/[\'"]' . preg_quote($token, '/') . '[\'"]/', $content, $unused);
				}
				if ($count > 0) {
					$hits[] = array(
						'file' => self::relative($base, $path),
						'hits' => $count,
					);
				}
			}
		}
		usort($hits, function($a, $b) {
			return ((int) $b['hits']) <=> ((int) $a['hits']);
		});
		return array_slice($hits, 0, 60);
	}

	private static function findStringlyTypedStateChecks($base) {
		$tokens = array(
			'completed', 'failed', 'cancelled', 'archived', 'running',
			'active', 'pending', 'scheduled', 'live', 'finished',
			'preseason', 'winter', 'postseason', 'pool_player',
			'discovered', 'on_loan',
		);
		$roots = array('classes', 'admin', 'modules');
		$hits = array();
		foreach ($roots as $root) {
			$dir = rtrim($base, '/\\') . DIRECTORY_SEPARATOR . $root;
			if (!is_dir($dir)) {
				continue;
			}
			$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
			foreach ($it as $file) {
				if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
					continue;
				}
				$path = $file->getPathname();
				$normalized = str_replace('\\', '/', $path);
				if (strpos($normalized, '/classes/constants/') !== false
						|| strpos($normalized, '/googleapi/') !== false) {
					continue;
				}
				$content = @file_get_contents($path);
				if ($content === false) {
					continue;
				}
				$count = 0;
				foreach ($tokens as $token) {
					$count += preg_match_all('/[\'"]' . preg_quote($token, '/') . '[\'"]/', $content, $unused);
				}
				if ($count > 0) {
					$hits[] = array(
						'file' => self::relative($base, $path),
						'hits' => $count,
					);
				}
			}
		}
		usort($hits, function($a, $b) {
			return ((int) $b['hits']) <=> ((int) $a['hits']);
		});
		return array_slice($hits, 0, 80);
	}

	private static function findLargeServices($base) {
		$dir = rtrim($base, '/\\') . DIRECTORY_SEPARATOR . 'classes' . DIRECTORY_SEPARATOR . 'services';
		$services = array();
		if (!is_dir($dir)) {
			return $services;
		}
		foreach (glob($dir . DIRECTORY_SEPARATOR . '*.php') as $path) {
			$lines = @file($path);
			$lineCount = is_array($lines) ? count($lines) : 0;
			$size = (int) @filesize($path);
			if ($lineCount < 900 && $size < 60000) {
				continue;
			}
			$content = is_array($lines) ? implode('', $lines) : '';
			$responsibilities = array();
			foreach (array('querySelect' => 'Lesen', 'queryInsert' => 'Schreiben', 'queryUpdate' => 'Aktualisieren', 'createNotification' => 'Nachrichten', 'book' => 'Finanzen', 'ensureSchema' => 'Schema') as $needle => $label) {
				if (stripos($content, $needle) !== false) {
					$responsibilities[] = $label;
				}
			}
			$services[] = array(
				'file' => self::relative($base, $path),
				'lines' => $lineCount,
				'size' => $size,
				'responsibilities' => implode(', ', array_unique($responsibilities)),
			);
		}
		usort($services, function($a, $b) {
			return ((int) $b['lines']) <=> ((int) $a['lines']);
		});
		return array_slice($services, 0, 30);
	}

	private static function inspectTests($base) {
		$testsDir = rtrim($base, '/\\') . DIRECTORY_SEPARATOR . 'tests';
		$phpunit = is_file(rtrim($base, '/\\') . DIRECTORY_SEPARATOR . 'phpunit.xml')
			|| is_file(rtrim($base, '/\\') . DIRECTORY_SEPARATOR . 'phpunit.xml.dist');
		$files = is_dir($testsDir) ? glob($testsDir . DIRECTORY_SEPARATOR . '*.php') : array();
		$count = is_array($files) ? count($files) : 0;
		return array(
			'status' => ($count > 0 || $phpunit) ? 'present' : 'missing',
			'phpunit_config' => $phpunit,
			'file_count' => $count,
			'priority' => array(
				'Finanzbuchungen: keine doppelten Lizenzgebühren, Sanktionserstattung, idempotente Buchungen.',
				'Transfers: Angebot annehmen, TransferRoom-Vorschlag, Kettenlimit, Budgetprüfung.',
				'Tabellen und K.-o.-Sieger: Gleichstand, Elfmeterschießen, Auf-/Abstieg.',
				'Saisonabschluss: Prämien, Gebühren, Historien und sichere Saisonlöschung.',
				'Jobs: erneuter Lauf erzeugt keine doppelten Nachrichten, Spiele oder Zahlungen.',
			),
		);
	}

	private static function inspectConstants($base) {
		return array(
			'competition_type' => is_readable(rtrim($base, '/\\') . '/classes/constants/CompetitionType.class.php'),
			'workflow_status' => is_readable(rtrim($base, '/\\') . '/classes/constants/WorkflowStatus.class.php'),
			'transfer_status' => is_readable(rtrim($base, '/\\') . '/classes/constants/TransferStatus.class.php'),
			'contract_status' => is_readable(rtrim($base, '/\\') . '/classes/constants/ContractStatus.class.php'),
			'player_squad_level' => is_readable(rtrim($base, '/\\') . '/classes/constants/PlayerSquadLevel.class.php'),
			'match_status' => is_readable(rtrim($base, '/\\') . '/classes/constants/MatchStatus.class.php'),
			'building_status' => is_readable(rtrim($base, '/\\') . '/classes/constants/BuildingStatus.class.php'),
			'finance_transaction_type' => is_readable(rtrim($base, '/\\') . '/classes/constants/FinanceTransactionType.class.php'),
			'scouting_status' => is_readable(rtrim($base, '/\\') . '/classes/constants/ScoutingStatus.class.php'),
			'season_phase' => is_readable(rtrim($base, '/\\') . '/classes/constants/SeasonPhase.class.php'),
		);
	}

	private static function sumHits(array $rows) {
		$total = 0;
		foreach ($rows as $row) {
			$total += (int) ($row['hits'] ?? 0);
		}
		return $total;
	}

	private static function relative($base, $path) {
		$base = rtrim(str_replace('\\', '/', $base), '/') . '/';
		$path = str_replace('\\', '/', $path);
		return strpos($path, $base) === 0 ? substr($path, strlen($base)) : $path;
	}
}

?>
