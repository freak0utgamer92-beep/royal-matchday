<?php

/**
 * Central, versioned database migration runner.
 *
 * Schema changes are executed deliberately from the AdminCenter. The migration
 * ledger records version, checksum, duration and failures, making deployments
 * reproducible and repairable without silently changing the database during a
 * normal page request.
 */
class DatabaseMigrationService {
	const TABLE = 'core_database_migration';
	const NATIVE_LIVETICKER_STORAGE_MIGRATION = '202611030001';
	const LOCK_NAME = 'ows_core_database_migrations';
	const RUNTIME_SCHEMA_MIGRATION = '202607280001';
	const JOB_SCHEDULER_MIGRATION = '202607280002';
	const TRANSFER_PROCESS_MIGRATION = '202607280003';
	const GAME_GUIDE_MIGRATION = '202607280004';
	const CAMPUS_CONSTRUCTION_MIGRATION = '202607280005';
	const FINANCE_LEDGER_MIGRATION = '202607280006';
	const MEDIA_PREFERENCES_MIGRATION = '202607280007';
	const COMPETITION_PLANNING_MIGRATION = '202607280008';
	const STATISTICS_DATACENTER_MIGRATION = '202607280009';
	const IMPORT_GOVERNANCE_MIGRATION = '202607280010';
	const ADMIN_PANEL_MIGRATION = '202607280011';
	const FRONTEND_STRUCTURE_MIGRATION = '202607280012';
	const CODE_QUALITY_MIGRATION = '202607280013';
	const JOB_SCHEDULER_GOVERNANCE_MIGRATION = '202607280014';
	const TRANSFER_OUTBOX_ATOMICITY_MIGRATION = '202607280015';
	const PLAYER_DEVELOPMENT_PIPELINE_MIGRATION = '202607280016';
	const STRICT_MIGRATION_ONLY_SCHEMA_MIGRATION = '202607280017';
	const CORE_DOMAIN_EVENTS_MIGRATION = '202607280018';
	const CORE_DOMAIN_LAYER_MIGRATION = '202607280019';
	const PROJECTWIDE_EVENTS_MIGRATION = '202607280020';
	const CENTRAL_TYPE_SYSTEM_MIGRATION = '202607280021';
	const ERROR_HANDLING_MIGRATION = '202607280022';
	const STANDARD_MATCH_EVENT_LEDGER_MIGRATION = '202607280026';
	const LIVETICKER_TEXT_PACK_MIGRATION = '202607310001';
	const LIVETICKER_SCENE_EVENTS_MIGRATION = '202607310002';
	const TRANSFER_NEGOTIATION_V2_MIGRATION = '202608010001';
	const TRANSFER_HYPE_MIGRATION = '202608020001';
	const SQUAD_NUMBERS_MIGRATION = '202608020002';
	const AI_ASSET_GENERATOR_MIGRATION = '202608020003';
	const YOUTH_ACADEMY_V2_MIGRATION = '202608030001';
	const BACKGROUND_LEAGUES_PHASE1_MIGRATION = '202608070001';
	const BACKGROUND_LEAGUES_PHASE2_MIGRATION = '202608070002';
	const PLAYER_AUCTION_MODES_MIGRATION = '202608080001';
	const PLAYER_AUCTION_PICTURE_MIGRATION = '202608080002';
	const MATCH_DISCIPLINE_AND_TEXT_REPAIR_MIGRATION = '202608080003';
	const MATCH_SIMULATION_TRACE_MIGRATION = '202608080004';
	const CANONICAL_LIVETICKER_PACK_MIGRATION = '202608090001';
	const CONTEXTUAL_LIVETICKER_MIGRATION = '202608090002';
	const LIVETICKER_TEXT_CONTEXT_REFRESH_MIGRATION = '202608100001';
	const LIVETICKER_TEXT_PACK_MARKER_REPAIR_MIGRATION = '202608100002';
	const LIVETICKER_STANDARD_OUTCOMES_MIGRATION = '202608100003';
	const LIVETICKER_OFFSIDE_SECOND_BALL_MIGRATION = '202608100004';
	const MATCH_FLOW_QUIET_PHASE_MIGRATION = '202608100005';
	const PLAYSTYLE_BEHAVIOR_AND_ROLE_SAFE_TICKER_MIGRATION = '202608100006';
	const MATCHCENTER_VISIBLE_EVENTS_MIGRATION = '202608100007';
	const LIVETICKER_SCENE_EXPANSION_MIGRATION = '202608100008';
	const TACTICAL_AI_ANALYTICS_MIGRATION = '202608100009';
	const TACTICAL_LIVETICKER_MIGRATION = '202608100010';
	const LIVETICKER_PHASE_CONTEXT_REFRESH_MIGRATION = '202608100011';
	const LIVETICKER_TREATMENT_INJURY_MIGRATION = '202608100012';
	const MEDICAL_INJURY_CONTEXT_MIGRATION = '202608100013';
	const SPRINT_KEEPER_MEDICAL_MIGRATION = '202608110001';
	const CORNER_FOLLOWUP_RESTART_MIGRATION = '202608110002';
	const LIVETICKER_TRACE_REPAIR_MIGRATION = '202608110003';
	const VAR_HANDBALL_FOUL_CHAIN_MIGRATION = '202608110004';
	const LIVETICKER_EDITORIAL_QUALITY_MIGRATION = '202608120001';
	const LIVETICKER_ROLE_TEXT_QUALITY_MIGRATION = '202608120002';
	const LIVETICKER_VARIATION_QUALITY_MIGRATION = '202608120003';
	const LIVE_MATCH_2_MIGRATION = '202608120004';
	const LIVE_MATCH_PRESENTER_MIGRATION = '202608120005';
	const LIVE_MATCH_RUNTIME_REPAIR_MIGRATION = '202608120006';
	const LIVE_MATCH_QUEUE_SYNC_MIGRATION = '202608120007';
	const LIVETICKER_TEXT_PACK_INTEGRITY_REPAIR_MIGRATION = '202609150001';
	const MATCH_DECISION_SCHEMA_REPAIR_MIGRATION = '202608130001';
	const BACKGROUND_COMPETITION_ACCESS_MIGRATION = '202608130002';
	const LIVE_MATCH_PRESENTATION_SYNC_MIGRATION = '202608130003';
	const TRANSFERMARKT_ROSTER_SYNC_MIGRATION = '202608130004';
	const FMINSIDE_PLAYER_CACHE_MIGRATION = '202608130005';
	const FTG_WORLD_DATA_PACK_MIGRATION = '202608130006';
	const FTG_AWARD_ASSET_REPAIR_MIGRATION = '202608130007';
	const COMPETITION_NEWS_BRAND_AI_STABILITY_MIGRATION = '202608130008';
	const STADIUM_SANCTION_RECOVERY_MIGRATION = '202608130009';
	const SEASON_CYCLES_INT_SETTINGS_MIGRATION = '202608130010';
	const SPONSOR_PORTFOLIO_SYSTEM_MIGRATION = '202608150001';
	const CANONICAL_SPONSOR_POOL_MIGRATION = '202608150002';
	const CANONICAL_STADIUM_SPONSOR_POOL_MIGRATION = '202608150003';
	const FEDERATION_FINANCE_SEASON_LOG_MIGRATION = '202608150004';
	const SEASON_CYCLE_EMPTY_REPAIR_MIGRATION = '202608150005';
	const SPORT_COURT_SEASON_SCOPE_MIGRATION = '202608160001';
	const RUNTIME_ERROR_REPAIR_MIGRATION = '202608170001';
	const CLUB_RELATIONS_NETWORK_MIGRATION = '202608240001';
	const SUPPORT_TICKET_CENTER_MIGRATION = '202608240002';
	const REFEREE_APPOINTMENT_POOLS_MIGRATION = '202608250001';
	const REFEREE_DATA_PACK_MIGRATION = '202608250002';
	const REFEREE_RUNTIME_BASELINE_MIGRATION = '202608250003';
	const MANAGER_ACTIVITY_TRACKING_MIGRATION = '202608250004';
	const NEWSMAGAZINE_EDITORIAL_ENGINE_MIGRATION = '202608250005';
	const DIAGNOSTICS_SCHEMA_COMPLETION_MIGRATION = '202608250006';
	const MEDIA_CENTER_EDITORIAL_ENGINE_MIGRATION = '202608260001';
	const MEDIA_CENTER_TEXT_LIBRARY_MIGRATION = '202608260002';
	const CAMPUS_BUILDING_CATALOG_MIGRATION = '202608280001';
	const MANAGER_COMMUNITY_ECONOMY_MIGRATION = '202608280002';
	const DEFAULT_YOUTH_SCOUTS_MIGRATION = '202608310001';
	const YOUTH_SCOUT_CATALOG_MIGRATION = '202608310002';
	const GENERATOR_PERMISSIONS_INTCOMP_REPAIR_MIGRATION = '202608310003';
	const MANAGER_OFFICE_ACCOUNT_MIGRATION = '202609010001';
	const ABSENCE_DEPUTY_CENTER_MIGRATION = '202609010002';
	const SUPPORTBOT_RULES_LINKS_MIGRATION = '202609020001';
	const RANDOM_EVENT_CATALOG_MIGRATION = '202609020002';
	const ADVENT_CALENDAR_MIGRATION = '202609020003';
	const FAN_ECOSYSTEM_V2_MIGRATION = '202609020004';
	const COMPETITION_NEWS_FORUM_THREADS_MIGRATION = '202609020005';
	const MANAGER_PHONE_TASKS_MIGRATION = '202609040001';
	const MANAGER_PHONE_HUB_MIGRATION = '202609040002';
	const SQUAD_FORUM_OFFER_TERMS_MIGRATION = '202609060001';
	const SEASON_BASED_LOANS_MIGRATION = '202609060002';
	const RESERVE_SQUAD_APPLICATIONS_MIGRATION = '202609060003';
	const CENTRAL_EUROPE_BACKGROUND_LEAGUES_MIGRATION = '202609080001';
	const SCOUTING_RESERVE_LEAGUE_ACCESS_MIGRATION = '202609080002';
	const CLUB_NEWS_FORUM_THREADS_MIGRATION = '202609110001';
	const PLAYER_STRENGTH_REPORTS_MIGRATION = '202609120001';
	const FTG_YOUTHCAMP_CATALOG_MIGRATION = '202609130001';
	const MEDIA_INTERVIEW_WORKFLOW_MIGRATION = '202609130002';
	const MEDIA_INTERVIEW_EDITORIAL_MIGRATION = '202609130003';
	const MATCH_BEHAVIOR_LIVE_PLAN_MIGRATION = '202609160001';
	const MATCH_ATTACK_FOCUS_MIGRATION = '202609160002';
	const LIVETICKER_TACTIC_BEHAVIOR_TEXTS_MIGRATION = '202609160003';
	const SEASON_CYCLE_SCHEMA_REPAIR_MIGRATION = '202609160004';
	const NATIONAL_CUP_COUNTRY_IDENTITY_REPAIR_MIGRATION = '202609160005';
	const NATIONAL_CUP_ROUND_SEQUENCE_REPAIR_MIGRATION = '202609170001';
	const TRANSFER_LOAN_GUARD_AI_HISTORY_MIGRATION = '202609170002';
	const TRANSFER_REVERSAL_MIGRATION = '202609170003';
	const TRANSFERROOM_STRENGTH_PROFILE_MIGRATION = '202609170004';
	const AI_TRANSFER_VALUATION_V2_MIGRATION = '202609170005';
	const MATCH_EVENT_INTEGRITY_REPAIR_MIGRATION = '202609170006';
	const STAFF_NAV_FINANCE_UI_REPAIR_MIGRATION = '202609180001';
	const RESERVE_YOUTH_NAVIGATION_REPAIR_MIGRATION = '202609180002';
	const YOUTH_ACADEMY_BIRTHDAYS_REPAIR_MIGRATION = '202609190001';
	const SCOUTING_REPORT_ARCHIVE_MIGRATION = '202609190002';
	const AI_TRANSFER_OWNERSHIP_PRICE_REPAIR_MIGRATION = '202609240001';
	const LIVE_SCORE_CAMPUS_PRESENTATION_REPAIR_MIGRATION = '202609240002';
	const NARROW_DIAMOND_SQUAD_MARKER_REPAIR_MIGRATION = '202609240003';
	const PLAYER_BANK_MIGRATION = '202609240004';
	const RESERVE_INCOMPLETE_MATCH_REPAIR_MIGRATION = '202609300001';
	const RELEASE_INTEGRITY_V19_REPAIR_MIGRATION = '202609300002';
	const COMMUNITY_FORUM_MIGRATION = '202610010001';
	const COMMUNITY_FORUM_ADMIN_MIGRATION = '202610010002';
	const COMMUNITY_FORUM_CATEGORY_VIEW_MIGRATION = '202611050001';
	const COMMUNITY_FORUM_THREAD_VIEW_MIGRATION = '202611050002';
	const COMMUNITY_FORUM_EDITOR_MIGRATION = '202611050003';
	const COMMUNITY_CHAT_V2_MIGRATION = '202611050004';
	const LIVETICKER_BLUEPRINT_V20_MIGRATION = '202610020001';

	private static $_migrationRunning = false;
	private static $_runtimeSchemaReady = array();

	public static function ensureRepository(DbConnection $db) {
		$sql = "CREATE TABLE IF NOT EXISTS `" . self::TABLE . "` (
			`migration_id` varchar(32) NOT NULL,
			`title` varchar(190) NOT NULL DEFAULT '',
			`checksum` char(64) NOT NULL DEFAULT '',
			`status` varchar(16) NOT NULL DEFAULT 'pending',
			`batch_no` int(10) unsigned NOT NULL DEFAULT 0,
			`started_at` int(10) unsigned NOT NULL DEFAULT 0,
			`finished_at` int(10) unsigned NOT NULL DEFAULT 0,
			`duration_ms` int(10) unsigned NOT NULL DEFAULT 0,
			`applied_by` int(10) unsigned NOT NULL DEFAULT 0,
			`last_error` text NULL,
			PRIMARY KEY (`migration_id`),
			KEY `idx_core_database_migration_status` (`status`,`migration_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
		if (!@$db->connection->query($sql)) {
			throw new RuntimeException('Migrationstabelle konnte nicht angelegt werden: ' . $db->connection->error);
		}
	}

	public static function getDefinitions() {
		$definitions = array(
			array(
				'id' => self::RUNTIME_SCHEMA_MIGRATION,
				'title' => 'Bestehende Laufzeit-Schemas zentral übernehmen',
				'description' => 'Erzeugt und prüft die bisher beim Seitenaufruf angelegten Kernstrukturen einmalig.',
				'callback' => 'migrateRuntimeSchemas',
				'files' => array(
					'classes/services/StadiumSponsoringDataService.class.php',
					'classes/services/CreditDataService.class.php',
					'classes/services/PlayerTalksDataService.class.php',
					'classes/services/TeamTrainingBoostDataService.class.php',
					'classes/services/FanForumService.class.php',
					'classes/services/FinanceCategoriesDataService.class.php',
					'classes/services/PlayerReputationService.class.php',
					'classes/services/TeamEffectsDataService.class.php',
					'classes/services/MentorSquadService.class.php',
					'classes/services/YouthScoutingMissionService.class.php',
					'classes/converters/PremiumPaymentConverter.class.php',
					'classes/services/LeagueNewsDataService.class.php',
					'classes/services/LeagueCentralNewsService.class.php',
					'classes/services/CompetitionAutoNewsService.class.php',
					'classes/services/DomainEventOutboxService.class.php'
				)
			),
			array(
				'id' => self::JOB_SCHEDULER_MIGRATION,
				'title' => 'Zentralen Job-Scheduler installieren',
				'description' => 'Ergänzt Status, Laufhistorie, Sperren, Wiederholungen und eindeutige Verarbeitungsschlüssel für alle Jobs.',
				'callback' => 'migrateJobSchedulerSchema',
				'files' => array(
					'classes/services/JobSchedulerService.class.php',
					'classes/WebSoccer.class.php',
					'install/migrations/202607280002_job_scheduler.sql'
				)
			),
			array(
				'id' => self::TRANSFER_PROCESS_MIGRATION,
				'title' => 'TransferRoom und Transferangebote verbinden',
				'description' => 'Speichert verbindliche Kauf-, Bonus- und Leihkonditionen direkt am Vorschlag und überführt Annahmen in reguläre Transferangebote.',
				'callback' => 'migrateTransferRoomOfferTerms',
				'files' => array(
					'classes/services/AiTransferRoomService.class.php',
					'classes/services/TransferProcessService.class.php',
					'install/migrations/202607280003_transferroom_offer_terms.sql'
				)
			),
			array(
				'id' => self::GAME_GUIDE_MIGRATION,
				'title' => 'Versionierte Spielinfo-Inhalte installieren',
				'description' => 'Legt die Tabelle für administrativ angepasste Spielinfo-Texte einmalig an, statt das Schema bei jedem Seitenaufruf zu verändern.',
				'callback' => 'migrateGameGuideSchema',
				'files' => array(
					'classes/services/GameGuideContentService.class.php',
					'install/migrations/202607280004_game_guide_content.sql'
				)
			),
			array(
				'id' => self::CAMPUS_CONSTRUCTION_MIGRATION,
				'title' => 'Campus-Bauprozesse zentralisieren',
				'description' => 'Ergänzt Startzeit und Abschlussstatus für nachvollziehbare, wiederholbare Campus-Bauprozesse ohne Laufzeit-DDL.',
				'callback' => 'migrateCampusConstructionSchema',
				'files' => array(
					'classes/services/CampusConstructionService.class.php',
					'classes/jobs/AcceptStadiumConstructionWorkJob.class.php',
					'install/migrations/202607280005_campus_construction.sql'
				)
			),
			array(
				'id' => self::FINANCE_LEDGER_MIGRATION,
				'title' => 'Finanzbuchungen und Saisonbereinigung absichern',
				'description' => 'Ergänzt Quelle, Referenz, Saison und eindeutige Buchungsschlüssel sowie ein revisionssicheres Protokoll gelöschter Saisons.',
				'callback' => 'migrateFinanceLedgerSchema',
				'files' => array(
					'classes/services/BankAccountDataService.class.php',
					'classes/services/SeasonDeletionService.class.php',
					'install/migrations/202607280006_finance_ledger.sql'
				)
			),
			array(
				'id' => self::MEDIA_PREFERENCES_MIGRATION,
				'title' => 'Persönliche Medienfilter installieren',
				'description' => 'Speichert Länder, Ligen, Themen und Relevanzmerkmale zentral für Medienzentrum, Social Feed und Startseite.',
				'callback' => 'migrateMediaPreferencesSchema',
				'files' => array(
					'classes/services/MediaPreferenceService.class.php',
					'install/migrations/202607280007_media_preferences.sql'
				)
			),
			array(
				'id' => self::COMPETITION_PLANNING_MIGRATION,
				'title' => 'Wettbewerbe und Saisonkalender vereinheitlichen',
				'description' => 'Installiert ein gemeinsames Statusregister, zentrale Termindiagnose und Schutzabstände für Freundschaftsspiele.',
				'callback' => 'migrateCompetitionPlanningSchema',
				'files' => array(
					'classes/services/CompetitionPlanningService.class.php',
					'classes/services/CompetitionPrizeService.class.php',
					'install/migrations/202607280008_competition_planning.sql'
				)
			),
			array(
				'id' => self::STATISTICS_DATACENTER_MIGRATION,
				'title' => 'Statistiken, Datencenter und Historien vereinheitlichen',
				'description' => 'Installiert eine rebuildbare Saisonaggregation und korrigiert globale Awards auf genau einen gemeinsamen Saisonzyklus.',
				'callback' => 'migrateStatisticsDatacenterSchema',
				'files' => array(
					'classes/services/StatisticsAggregationService.class.php',
					'classes/services/HallOfFameService.class.php',
					'install/migrations/202607280009_statistics_datacenter_history.sql'
				)
			),
			array(
				'id' => self::IMPORT_GOVERNANCE_MIGRATION,
				'title' => 'Importer und externe Daten absichern',
				'description' => 'Installiert Importwarteschlange, externe Mappingtabellen und Feld-Eigentümerschaft ohne Karriereende/Tod.',
				'callback' => 'migrateImportGovernanceSchema',
				'files' => array(
					'classes/services/ImportGovernanceService.class.php',
					'admin/pages/import-governance.php',
					'install/migrations/202607280010_import_governance.sql'
				)
			),
			array(
				'id' => self::ADMIN_PANEL_MIGRATION,
				'title' => 'Admin-Panel mit Systemzentrale und Audit absichern',
				'description' => 'Installiert Audit-Log für kritische Adminaktionen und verknüpft Diagnose, Migrationen, Jobs, Imports und Testmodus zentral.',
				'callback' => 'migrateAdminPanelSchema',
				'files' => array(
					'classes/services/AdminAuditLogService.class.php',
					'admin/pages/admin-system-center.php',
					'admin/pages/admin-audit-log.php',
					'admin/pages/all_settings.php',
					'admin/index.php',
					'modules/core/module.xml',
					'install/migrations/202607280011_admin_panel.sql'
				)
			),
			array(
				'id' => self::FRONTEND_STRUCTURE_MIGRATION,
				'title' => 'Frontend-Navigation und Seitenstruktur absichern',
				'description' => 'Installiert fehlende Sidebar-Basistabellen und setzt die Aufgaben-Navigation mit versteckten Detailseiten reproduzierbar auf.',
				'callback' => 'migrateFrontendStructureSchema',
				'files' => array(
					'classes/services/FrontendNavigationService.class.php',
					'classes/NavigationBuilder.class.php',
					'classes/models/HomeDashboardModel.class.php',
					'classes/models/HomeDashboardSidebarBlockModel.class.php',
					'install/migrations/202607280012_frontend_navigation_structure.sql'
				)
			),
			array(
				'id' => self::CODE_QUALITY_MIGRATION,
				'title' => 'Codebereinigung und Qualität sichtbar machen',
				'description' => 'Installiert einen Snapshot-Speicher und verknüpft die read-only Diagnose für Altdateien, freie Strings, große Services und Testlücken.',
				'callback' => 'migrateCodeQualitySchema',
				'files' => array(
					'classes/services/CodeQualityDiagnosticsService.class.php',
					'classes/constants/CompetitionType.class.php',
					'classes/constants/WorkflowStatus.class.php',
					'admin/pages/code-quality-diagnostics.php',
					'install/migrations/202607280013_code_quality_cleanup.sql'
				)
			),
			array(
				'id' => self::JOB_SCHEDULER_GOVERNANCE_MIGRATION,
				'title' => 'Scheduler-Betriebsart und Jobrichtlinien administrierbar machen',
				'description' => 'Ergänzt dauerhafte Admin-Richtlinien, einen kontrollierten Übergang vom alten Cron-Endpunkt und zentrale Betriebsinformationen.',
				'callback' => 'migrateJobSchedulerGovernance',
				'files' => array(
					'classes/services/JobSchedulerService.class.php',
					'webservices/executeJob.php',
					'webservices/executeScheduler.php',
					'admin/pages/job-scheduler.php',
					'admin/pages/admin-system-center.php',
					'install/migrations/202607280014_job_scheduler_governance.sql'
				)
			),
			array(
				'id' => self::TRANSFER_OUTBOX_ATOMICITY_MIGRATION,
				'title' => 'Transferabschluss und Outbox atomar absichern',
				'description' => 'Installiert die verpflichtende Transfer-Outbox und prüft InnoDB-Transaktionen, damit kein abgeschlossener Transfer ohne dauerhaftes Ereignis entstehen kann.',
				'callback' => 'migrateTransferOutboxAtomicity',
				'files' => array(
					'classes/services/TransferCompletionService.class.php',
					'classes/services/DomainEventOutboxService.class.php',
					'classes/services/TransferProcessService.class.php',
					'classes/services/GameGuideContentService.class.php',
					'install/migrations/202607280015_transfer_outbox_atomicity.sql'
				)
			),
			array(
				'id' => self::PLAYER_DEVELOPMENT_PIPELINE_MIGRATION,
				'title' => 'Spielerentwicklung und Marktwert zentral auswerten',
				'description' => 'Installiert eine eindeutige, idempotente Berechnungskette für kurzfristige Form, langfristige Stärkeentwicklung, Reputation, Marktwert und Historie.',
				'callback' => 'migratePlayerDevelopmentPipeline',
				'files' => array(
					'classes/services/PlayerDevelopmentPipelineService.class.php',
					'classes/services/PlayerPotentialService.class.php',
					'classes/services/MarketValueStrengthSystemService.class.php',
					'classes/services/GameGuideContentService.class.php',
					'install/migrations/202607280016_player_development_pipeline.sql'
				)
			),
			array(
				'id' => self::STRICT_MIGRATION_ONLY_SCHEMA_MIGRATION,
				'title' => 'Laufzeit-DDL vollständig sperren',
				'description' => 'Übernimmt bestehende Schema-Installer einmalig und verhindert danach CREATE/ALTER aus Seiten, Aktionen, Jobs, Cronjobs und Simulationen.',
				'callback' => 'migrateStrictMigrationOnlySchema',
				'files' => array(
					'classes/services/RuntimeSchemaMigrationService.class.php',
					'classes/services/DatabaseMigrationService.class.php',
					'install/migrations/202607280017_strict_migration_only_schema.sql'
				)
			),
			array(
				'id' => self::CORE_DOMAIN_EVENTS_MIGRATION,
				'title' => 'Kernereignisse an die zentrale Outbox anbinden',
				'description' => 'Registriert abgeschlossene Spiele, Wettbewerbe, Saisons, Entwicklungen, Verträge, Jugendfunde, Bauprojekte, Managerwechsel und Awards als idempotente Kernereignisse.',
				'callback' => 'migrateCoreDomainEvents',
				'files' => array(
					'classes/services/DomainEventTypes.class.php',
					'classes/services/DomainEventOutboxService.class.php',
					'classes/services/CoreDomainEventPublisherService.class.php',
					'classes/services/CoreDomainEventHandlerService.class.php',
					'classes/Simulator.class.php',
					'classes/services/PlayerDevelopmentPipelineService.class.php',
					'classes/actions/ExtendContractController.class.php',
					'classes/services/YouthScoutingMissionService.class.php',
					'classes/jobs/AcceptStadiumConstructionWorkJob.class.php',
					'classes/actions/AcceptStadiumConstructionWorkController.class.php',
					'classes/actions/ChooseAdditionalTeamController.class.php',
					'classes/actions/ChooseNationalTeamController.class.php',
					'classes/actions/ResignManagerController.class.php',
					'classes/services/ClubTakeoverApplicationService.class.php',
					'classes/services/HallOfFameService.class.php',
					'classes/services/NationalTeamTournamentService.class.php',
					'admin/pages/season-complete.php',
					'install/migrations/202607280018_core_domain_events.sql'
				)
			),
			array(
				'id' => self::CORE_DOMAIN_LAYER_MIGRATION,
				'title' => 'Fachliche Kerndomäne einführen',
				'description' => 'Führt gemeinsame Domänenobjekte für Spieler, Verein, Kader, Wettbewerb, Spiel, Transfer, Vertrag, Manager und Finanzbuchung ein und bindet den Transferprozess daran.',
				'callback' => 'migrateCoreDomainLayer',
				'files' => array(
					'classes/domain/DomainEntity.class.php',
					'classes/domain/PlayerDomain.class.php',
					'classes/domain/ClubDomain.class.php',
					'classes/domain/SquadDomain.class.php',
					'classes/domain/CompetitionDomain.class.php',
					'classes/domain/MatchDomain.class.php',
					'classes/domain/TransferDomain.class.php',
					'classes/domain/ContractDomain.class.php',
					'classes/domain/ManagerDomain.class.php',
					'classes/domain/FinanceTransactionDomain.class.php',
					'classes/services/TransferCompletionService.class.php',
					'classes/services/TransferProcessService.class.php',
					'classes/actions/ExtendContractController.class.php',
					'install/migrations/202607280019_core_domain_layer.sql'
				)
			),
			array(
				'id' => self::PROJECTWIDE_EVENTS_MIGRATION,
				'title' => 'Projektweites Ereignissystem produktiv schalten',
				'description' => 'Ersetzt den leeren Sammel-Handler durch typisierte Projektionen, ergänzt Nationalteam-Kaderänderungen und macht die Verarbeitung je Ereignistyp diagnostizierbar.',
				'callback' => 'migrateProjectwideEvents',
				'files' => array(
					'classes/services/DomainEventTypes.class.php',
					'classes/services/DomainEventOutboxService.class.php',
					'classes/services/CoreDomainEventPublisherService.class.php',
					'classes/services/CoreDomainEventHandlerService.class.php',
					'classes/services/CoreDomainEventProjectionService.class.php',
					'classes/jobs/ProcessDomainEventsJob.class.php',
					'classes/services/JobSchedulerService.class.php',
					'admin/config/jobs.xml',
					'admin/actions/jobs.xml',
					'classes/actions/AddNationalPlayerController.class.php',
					'classes/actions/RemoveNationalPlayerController.class.php',
					'classes/actions/BatchNominateNationalPlayersController.class.php',
					'classes/actions/ChooseTeamController.class.php',
					'classes/services/InternationalCompetitionService.class.php',
					'classes/services/GameGuideContentService.class.php',
					'classes/services/SystemDiagnosticsService.class.php',
					'classes/services/CodeQualityDiagnosticsService.class.php',
					'admin/pages/domain-events.php',
					'install/migrations/202607280020_projectwide_events.sql'
				)
			),
			array(
				'id' => self::CENTRAL_TYPE_SYSTEM_MIGRATION,
				'title' => 'Zentrales Typensystem prüfen',
				'description' => 'Prüft zentrale Status-, Kader-, Finanz-, Scouting-, Gebäude- und Saisonphasentypen. Bestehende gespeicherte Werte werden nicht umbenannt.',
				'callback' => 'migrateCentralTypeSystem',
				'files' => array(
					'classes/constants/CompetitionType.class.php',
					'classes/constants/WorkflowStatus.class.php',
					'classes/constants/TransferStatus.class.php',
					'classes/constants/ContractStatus.class.php',
					'classes/constants/PlayerSquadLevel.class.php',
					'classes/constants/MatchStatus.class.php',
					'classes/constants/BuildingStatus.class.php',
					'classes/constants/FinanceTransactionType.class.php',
					'classes/constants/ScoutingStatus.class.php',
					'classes/constants/SeasonPhase.class.php',
					'classes/services/CodeQualityDiagnosticsService.class.php',
					'install/migrations/202607280021_central_type_system.sql'
				)
			),
			array(
				'id' => self::ERROR_HANDLING_MIGRATION,
				'title' => 'Einheitliche Fehlerbehandlung installieren',
				'description' => 'Klassifiziert Fach-, Validierungs-, Infrastruktur- und Nebenfehler und trennt wiederholbare von dauerhaften Fehlern.',
				'callback' => 'migrateErrorHandling',
				'files' => array(
					'classes/constants/ErrorCategory.class.php',
					'classes/ApplicationException.class.php',
					'classes/BusinessRuleException.class.php',
					'classes/ApplicationValidationException.class.php',
					'classes/InfrastructureException.class.php',
					'classes/SideEffectException.class.php',
					'classes/services/ErrorHandlingService.class.php',
					'classes/ActionHandler.class.php',
					'classes/services/JobSchedulerService.class.php',
					'classes/services/SystemDiagnosticsService.class.php',
					'install/migrations/202607280022_error_handling.sql'
				)
			),
			array(
				'id' => self::STANDARD_MATCH_EVENT_LEDGER_MIGRATION,
				'title' => 'Standard-Liveticker-Ereignisjournal installieren',
				'description' => 'Installiert das neutrale Journal für sichtbare und unsichtbare Match-Engine-Ereignisse sowie stabile Angriffs-, Szenen- und Analysefelder.',
				'callback' => 'migrateStandardMatchEventLedger',
				'files' => array(
					'classes/services/StandardMatchEventLedgerService.class.php',
					'classes/services/StandardMatchEventService.class.php',
					'classes/constants/StandardMatchEventType.class.php',
					'install/migrations/202607280026_standard_match_event_ledger.sql'
				)
			),
			array(
				'id' => self::LIVETICKER_TEXT_PACK_MIGRATION,
				'title' => 'Vollständiges Liveticker-Textpaket installieren',
				'description' => 'Bereitet spiel_text für lange, kontextbezogene Meldungen vor und importiert alle 4.362 geprüften Texte aus 88 Kategorien ohne Dubletten.',
				'callback' => 'migrateLivetickerTextPack',
				'files' => array(
					'classes/services/LivetickerBundledTextSeeder.class.php',
					'classes/services/liveticker_text_pack_20260731.php',
					'install/data/liveticker_text_pack_20260731.php',
					'install/migrations/202607310001_liveticker_text_pack.sql'
				)
			),
			array(
				'id' => self::LIVETICKER_SCENE_EVENTS_MIGRATION,
				'title' => 'Torwart-, Einwurf- und Textrotationslogik installieren',
				'description' => 'Ergänzt 42 ausführliche Texte für echte Torwart-Auslaufszenen, Einwürfe und Tore nach Einwurf. Die Matchengine bevorzugt ungenutzte Varianten.',
				'callback' => 'migrateLivetickerSceneEvents',
				'files' => array(
					'classes/constants/StandardMatchEventType.class.php',
					'classes/services/StandardMatchEventService.class.php',
					'classes/services/MatchCenterDataService.class.php',
					'classes/DefaultSimulationStrategy.class.php',
					'classes/MatchReportSimulationObserver.class.php',
					'classes/services/LivetickerBundledTextSeeder.class.php',
					'install/migrations/202607310002_liveticker_scene_events.sql'
				)
			),
			array(
				'id' => self::TRANSFER_NEGOTIATION_V2_MIGRATION,
				'title' => 'Transferverhandlung 2.0 installieren',
				'description' => 'Trennt Vereinsangebot, Spielervertrag und Abschluss, speichert Nachrichten und jede Angebotsrevision dauerhaft.',
				'callback' => 'migrateTransferNegotiationV2',
				'files' => array(
					'classes/services/TransferNegotiationService.class.php',
					'classes/models/TransferNegotiationModel.class.php',
					'classes/actions/DirectTransferContractOfferController.class.php',
					'classes/actions/DirectTransferCompleteController.class.php',
					'classes/actions/DirectTransferCounterController.class.php',
					'classes/actions/DirectTransferAcceptCounterController.class.php',
					'templates/default/views/transfer-negotiation.twig',
					'install/migrations/202608010001_transfer_negotiation_v2.sql'
				)
			),
			array(
				'id' => self::TRANSFER_HYPE_MIGRATION,
				'title' => 'Transfer-Hype und Abschlusspräsentation installieren',
				'description' => 'Speichert die einmaligen Fan-, Reichweiten-, Merchandising- und Sponsorfolgen eines abgeschlossenen Transfers.',
				'callback' => 'migrateTransferHype',
				'files' => array(
					'classes/services/TransferHypeService.class.php',
					'classes/models/TransferCompletedModel.class.php',
					'templates/default/views/transfer-completed.twig',
					'install/migrations/202608020001_transfer_hype.sql'
				)
			),
			array(
				'id' => self::SQUAD_NUMBERS_MIGRATION,
				'title' => 'Kaderbezogene Rückennummern installieren',
				'description' => 'Installiert konfliktfreie Nummern 1–99 für Profis, Reserve und Jugend sowie Nummernhistorie und kontrollierte Importänderungen.',
				'callback' => 'migrateSquadNumbers',
				'files' => array(
					'classes/services/SquadNumberService.class.php',
					'classes/actions/SaveSquadNumberController.class.php',
					'classes/models/MyTeamModel.class.php',
					'templates/default/blocks/squad-numbers-manager.twig',
					'install/migrations/202608020002_squad_numbers.sql'
				)
			),
			array(
				'id' => self::AI_ASSET_GENERATOR_MIGRATION,
				'title' => 'KI-Asset-Generator installieren',
				'description' => 'Installiert Queue, Referenzen, Prüfung, Bestätigungen und verschlüsselte Einstellungen für KI-generierte Spielwelt-Assets.',
				'callback' => 'migrateAiAssetGenerator',
				'files' => array(
					'admin/index.php',
					'classes/services/AiAssetProviderInterface.class.php',
					'classes/services/OpenAiImageProvider.class.php',
					'classes/services/AiAssetGeneratorService.class.php',
					'admin/pages/ai-asset-generator.php',
					'admin/pages/ai-asset-generator-ajax.php',
					'admin/css/ai-asset-generator.css',
					'admin/js/ai-asset-generator.js',
					'admin/functions.inc.php',
					'modules/core/module.xml',
					'modules/core/adminmessages_de.xml',
					'modules/core/adminmessages_en.xml',
					'install/migrations/202608020003_ai_asset_generator.sql'
				)
			),
			array(
				'id' => self::YOUTH_ACADEMY_V2_MIGRATION,
				'title' => 'Jugendakademie 2.0 vervollständigen',
				'description' => 'Installiert die Akademietabellen und ergänzt die Jugendcamp-Spalten, die im migrationspflichtigen Betrieb nicht mehr zur Laufzeit angelegt werden dürfen.',
				'callback' => 'migrateYouthAcademyV2',
				'files' => array(
					'classes/services/YouthCampDataService.class.php',
					'classes/services/YouthAcademyDataService.class.php',
					'install/migrations/202608030001_youth_academy_v2.sql'
				)
			),
			array(
				'id' => self::BACKGROUND_LEAGUES_PHASE1_MIGRATION,
				'title' => 'Hintergrundligen Phase 1 installieren',
				'description' => 'Ergänzt Liga-Sichtbarkeit, Ligalevel und Simulationstiefe für aktive, Hintergrund- und deaktivierte Ligen.',
				'callback' => 'migrateBackgroundLeaguesPhase1',
				'files' => array(
					'classes/services/LeagueDataService.class.php',
					'classes/services/LeagueVisibilityService.class.php',
					'install/migrations/202608070001_background_leagues_phase1.sql'
				)
			),
			array(
				'id' => self::BACKGROUND_LEAGUES_PHASE2_MIGRATION,
				'title' => 'Hintergrundligen Phase 2 installieren',
				'description' => 'Ergänzt Hintergrundspieler, Fast-Simulation und saubere Aktiv-/Hintergrund-Wechsel beim Saisonabschluss.',
				'callback' => 'migrateBackgroundLeaguesPhase2',
				'files' => array(
					'classes/services/BackgroundLeagueSimulationService.class.php',
					'classes/jobs/SimulateMatchesJob.class.php',
					'classes/services/JobSchedulerService.class.php',
					'classes/MatchSimulationExecutor.class.php',
					'admin/pages/season-complete.php',
					'classes/services/GlobalSearchService.class.php',
					'install/migrations/202608070002_background_leagues_phase2.sql'
				)
			),
			array(
				'id' => self::PLAYER_AUCTION_MODES_MIGRATION,
				'title' => 'Auktionshaus-Spielmodi installieren',
				'description' => 'Ergänzt Standard-, Deadline-, 24H-Halte- und Undercover-Auktionen sowie Highlight- und Studio-Steuerung.',
				'callback' => 'migratePlayerAuctionModes',
				'files' => array(
					'classes/services/PlayerAuctionDataService.class.php',
					'classes/services/PlayerAuctionsPageService.class.php',
					'admin/pages/player-auction-create.php',
					'modules/playerauction/module.xml',
					'install/migrations/202608080001_player_auction_modes.sql'
				)
			),
			array(
				'id' => self::PLAYER_AUCTION_PICTURE_MIGRATION,
				'title' => 'Auktionsbilder installieren',
				'description' => 'Ergänzt ein frei hochladbares Auktionsbild, das das Spielerbild in Auktionshaus und Detailansicht überschreiben kann.',
				'callback' => 'migratePlayerAuctionPicture',
				'files' => array(
					'classes/services/PlayerAuctionsPageService.class.php',
					'classes/services/PlayerAuctionDetailPageService.class.php',
					'modules/playerauction/module.xml',
					'install/migrations/202608080002_player_auction_picture.sql'
				)
			),
			array(
				'id' => self::MATCH_DISCIPLINE_AND_TEXT_REPAIR_MIGRATION,
				'title' => 'Fouls, Karten, Standards und Liveticker-Texte reparieren',
				'description' => 'Aktiviert normale Fouls mit Freistoessen oder Elfmetern, Kartenlimits und VAR-Varianten und bereinigt nachweisbare Dubletten des fehlerhaften Abpraller-Imports.',
				'callback' => 'migrateMatchDisciplineAndTextRepair',
				'files' => array(
					'classes/DefaultSimulationStrategy.class.php',
					'classes/constants/StandardMatchEventType.class.php',
					'classes/services/LivetickerBundledTextSeeder.class.php',
					'modules/simulation/module.xml',
					'modules/simulation/adminmessages_de.xml',
					'modules/simulation/adminmessages_en.xml',
					'install/migrations/202608080003_match_discipline_text_repair.sql'
				)
			),
			array(
				'id' => self::MATCH_SIMULATION_TRACE_MIGRATION,
				'title' => 'Selektiven Match-Engine-Trace installieren',
				'description' => 'Installiert einen pro Spiel aktivierbaren Minuten-Trace fuer Engine-Aktionen, Feature-Einfluesse, Text-Fallbacks, Ersetzungen und unterdrueckte Meldungen.',
				'callback' => 'migrateMatchSimulationTrace',
				'files' => array(
					'classes/services/MatchSimulationTraceService.class.php',
					'admin/pages/match-engine-trace.php',
					'classes/Simulator.class.php',
					'classes/MatchSimulationExecutor.class.php',
					'classes/DefaultSimulationStrategy.class.php',
					'classes/MatchWeatherImpact.class.php',
					'classes/RefereeSimulationBridge.class.php',
					'classes/MatchReportSimulationObserver.class.php',
					'classes/services/LivetickerVarReviewHelper.class.php',
					'modules/simulation/module.xml',
					'modules/simulation/adminmessages_de.xml',
					'modules/simulation/adminmessages_en.xml',
					'admin/index.php',
					'modules/core/module.xml',
					'modules/core/adminmessages_de.xml',
					'modules/core/adminmessages_en.xml',
					'install/migrations/202608080004_match_simulation_trace.sql'
				)
			),
			array(
				'id' => self::CANONICAL_LIVETICKER_PACK_MIGRATION,
				'title' => 'Kanonisches Liveticker-Textpaket installieren',
				'description' => 'Aktiviert ausschließlich die 150 neuen ZIP-Kategorien sowie die ausdrücklich freigegebenen Bestandstexte und bewahrt historische Referenzen inaktiv auf.',
				'callback' => 'migrateCanonicalLivetickerPack',
				'files' => array(
					'classes/services/LivetickerBundledTextSeeder.class.php',
					'classes/MatchReportSimulationObserver.class.php',
					'classes/YouthMatchReportSimulationObserver.class.php',
					'classes/MatchReportSimulatorObserver.class.php',
					'install/data/liveticker_text_pack_20260809.php',
					'classes/services/liveticker_text_pack_20260809.php',
					'install/migrations/202608090001_canonical_liveticker_pack.sql'
				)
			),
			array(
				'id' => self::CONTEXTUAL_LIVETICKER_MIGRATION,
				'title' => 'Kontextabhängigen Liveticker installieren',
				'description' => 'Ergänzt harte und weiche Textbedingungen, Variantenrotation, eine echte VAR-Elfmeter-Rücknahme und das tiefengeprüfte Textpaket für laufende und neue Installationen.',
				'callback' => 'migrateContextualLiveticker',
				'files' => array(
					'classes/services/LivetickerTextContextService.class.php',
					'classes/services/LivetickerBundledTextSeeder.class.php',
					'classes/MatchReportSimulationObserver.class.php',
					'classes/YouthMatchReportSimulationObserver.class.php',
					'classes/MatchReportSimulatorObserver.class.php',
					'classes/YouthMatchReportSimulatorObserver.class.php',
					'classes/DefaultSimulationStrategy.class.php',
					'classes/SimulationMatch.class.php',
					'classes/services/StandardMatchEventService.class.php',
					'classes/constants/StandardMatchEventType.class.php',
					'install/data/liveticker_text_pack_20260809.php',
					'classes/services/liveticker_text_pack_20260809.php',
					'install/migrations/202608090002_contextual_liveticker.sql'
				)
			),
			array(
				'id' => self::LIVETICKER_TEXT_CONTEXT_REFRESH_MIGRATION,
				'title' => 'Liveticker-Texte kontextsicher aktualisieren',
				'description' => 'Ersetzt missverständliche Freistoßtexte, adaptiert feste Spielstände und Minuten dynamisch und ergänzt physische Flatterball-Ausgänge.',
				'callback' => 'migrateLivetickerTextContextRefresh',
				'files' => array(
					'classes/services/LivetickerTextContextService.class.php',
					'classes/services/LivetickerBundledTextSeeder.class.php',
					'classes/services/MatchCommentaryTemplateService.class.php',
					'classes/services/YouthMatchesDataService.class.php',
					'classes/DefaultSimulationObserver.class.php',
					'classes/MatchReportSimulationObserver.class.php',
					'classes/YouthMatchReportSimulationObserver.class.php',
					'install/data/liveticker_text_pack_20260809.php',
					'classes/services/liveticker_text_pack_20260809.php',
					'install/migrations/202608100001_liveticker_text_context_refresh.sql'
				)
			),
			array(
				'id' => self::LIVETICKER_TEXT_PACK_MARKER_REPAIR_MIGRATION,
				'title' => 'Liveticker-Paketmarker reparieren',
				'description' => 'Speichert den Versionsmarker mit einer datenbankkonformen Kennung und bestätigt das vollständig aktive Textpaket.',
				'callback' => 'migrateLivetickerTextPackMarkerRepair',
				'files' => array(
					'classes/services/LivetickerBundledTextSeeder.class.php',
					'install/data/liveticker_text_pack_20260809.php',
					'classes/services/liveticker_text_pack_20260809.php',
					'install/migrations/202608100002_liveticker_text_pack_marker_repair.sql'
				)
			),
			array(
				'id' => self::LIVETICKER_STANDARD_OUTCOMES_MIGRATION,
				'title' => 'Standardausgänge und Tickerrollen korrigieren',
				'description' => 'Ergänzt echte Klärungs-, Fang-, Faust- und Abfangaktionen bei Freistößen, Ecken und Flanken und korrigiert missverständliche Tor-, VAR- und Elfmetertexte.',
				'callback' => 'migrateLivetickerStandardOutcomes',
				'files' => array(
					'classes/DefaultSimulationStrategy.class.php',
					'classes/SimulationMatch.class.php',
					'classes/MatchReportSimulationObserver.class.php',
					'classes/YouthMatchReportSimulationObserver.class.php',
					'classes/services/LivetickerBundledTextSeeder.class.php',
					'classes/services/LivetickerTextContextService.class.php',
					'classes/services/StandardMatchEventService.class.php',
					'classes/services/MatchTickerViewHelper.class.php',
					'classes/services/MatchCenterDataService.class.php',
					'classes/services/MatchesDataService.class.php',
					'classes/services/YouthMatchesDataService.class.php',
					'install/migrations/202608100003_liveticker_standard_outcomes.sql'
				)
			),
			array(
				'id' => self::LIVETICKER_OFFSIDE_SECOND_BALL_MIGRATION,
				'title' => 'Abseits und zweite Bälle aktivieren',
				'description' => 'Ergänzt regelgerechte Abseitsentscheidungen, sichtbare Fouls ohne Karte und fortgesetzte Angriffe nach geklärten oder herausgefausteten Standards und Flanken.',
				'callback' => 'migrateLivetickerOffsideSecondBall',
				'files' => array(
					'classes/constants/StandardMatchEventType.class.php',
					'classes/DefaultSimulationStrategy.class.php',
					'classes/SimulationMatch.class.php',
					'classes/MatchReportSimulationObserver.class.php',
					'classes/YouthMatchReportSimulationObserver.class.php',
					'classes/services/LivetickerBundledTextSeeder.class.php',
					'classes/services/StandardMatchEventService.class.php',
					'classes/services/MatchCenterDataService.class.php',
					'classes/services/MatchesDataService.class.php',
					'classes/services/YouthMatchesDataService.class.php',
					'install/migrations/202608100004_liveticker_offside_second_ball.sql'
				)
			),
			array(
				'id' => self::MATCH_FLOW_QUIET_PHASE_MIGRATION,
				'title' => 'Dynamische Spielphasen und Ruhekommentare aktivieren',
				'description' => 'Erlaubt Ballbesitz ohne relevantes Ereignis, leitet offene, hektische und ruhige Phasen aus dem Spielverlauf ab und ergänzt 50 kontextsichere Ruhephasen-Texte.',
				'callback' => 'migrateMatchFlowQuietPhases',
				'files' => array(
					'classes/constants/StandardMatchEventType.class.php',
					'classes/SimulationMatch.class.php',
					'classes/DefaultSimulationStrategy.class.php',
					'classes/MatchReportSimulationObserver.class.php',
					'classes/YouthMatchReportSimulationObserver.class.php',
					'classes/services/LivetickerBundledTextSeeder.class.php',
					'classes/services/LivetickerTextContextService.class.php',
					'classes/services/StandardMatchEventService.class.php',
					'classes/services/StandardMatchAnalysisService.class.php',
					'classes/services/MatchEngineCalibrationService.class.php',
					'classes/services/MatchCenterDataService.class.php',
					'modules/simulation/module.xml',
					'admin/pages/simulationtest.php',
					'install/migrations/202608100005_match_flow_quiet_phases.sql'
				)
			),
			array(
				'id' => self::PLAYSTYLE_BEHAVIOR_AND_ROLE_SAFE_TICKER_MIGRATION,
				'title' => 'Spielerstile verhaltensbasiert und Tickerrollen sicher machen',
				'description' => 'Trennt Stilversuch, Attributerfolg und Risiko, ergänzt neue Spielertypen und verhindert Texte mit unbesetzten Spielerrollen.',
				'callback' => 'migratePlaystyleBehaviorAndRoleSafeTicker',
				'files' => array(
					'classes/services/PlayerPlaystyleCatalog.class.php',
					'classes/services/PlayerPlayingStyleService.class.php',
					'classes/services/LivetickerTextContextService.class.php',
					'classes/DefaultSimulationStrategy.class.php',
					'classes/services/StandardMatchEventService.class.php',
					'classes/MatchReportSimulationObserver.class.php',
					'classes/YouthMatchReportSimulationObserver.class.php',
					'modules/players/module.xml',
					'install/migrations/202608100006_playstyle_behavior_role_safe_ticker.sql'
				)
			),
			array(
				'id' => self::MATCHCENTER_VISIBLE_EVENTS_MIGRATION,
				'title' => 'Matchcenter-Ereignisse sichtbar und Freistöße variabler machen',
				'description' => 'Markiert Abseits, Ruhephasen und Torlinientechnik eindeutig und ergänzt echte schnell ausgeführte indirekte Freistöße.',
				'callback' => 'migrateMatchcenterVisibleEvents',
				'files' => array(
					'classes/DefaultSimulationStrategy.class.php',
					'classes/MatchReportSimulationObserver.class.php',
					'classes/YouthMatchReportSimulationObserver.class.php',
					'classes/services/MatchCenterDataService.class.php',
					'classes/services/LivetickerTextContextService.class.php',
					'classes/services/LivetickerBundledTextSeeder.class.php',
					'js/match-center.js',
					'templates/default/macros/match_timeline.twig',
					'templates/default/views/match-details.twig',
					'templates/default/views/youth_match.twig',
					'modules/matches/module.xml',
					'modules/matches/messages_de.xml',
					'modules/matches/messages_en.xml',
					'modules/youth/module.xml',
					'modules/simulation/module.xml',
					'admin/pages/simulationtest.php',
					'install/migrations/202608100007_matchcenter_visible_events.sql'
				)
			),
			array(
				'id' => self::LIVETICKER_SCENE_EXPANSION_MIGRATION,
				'title' => 'Liveticker-Szenen, Behandlungspausen und 54x50-Textpaket installieren',
				'description' => 'Verknüpft Aufbau, Ballbesitz, Pressing, Eins-gegen-eins, zweite Bälle und Abseitsfolgen mit echten Engine-Ereignissen und trennt Behandlung von Verletzung.',
				'callback' => 'migrateLivetickerSceneExpansion',
				'files' => array(
					'classes/DefaultSimulationStrategy.class.php',
					'classes/SimulationMatch.class.php',
					'classes/MatchReportSimulationObserver.class.php',
					'classes/YouthMatchReportSimulationObserver.class.php',
					'classes/constants/StandardMatchEventType.class.php',
					'classes/services/StandardMatchEventService.class.php',
					'classes/services/LivetickerBundledTextSeeder.class.php',
					'classes/services/liveticker_scene_expansion_20260810.php',
					'classes/services/LivetickerTextContextService.class.php',
					'classes/services/MatchTickerVariantService.class.php',
					'classes/services/LivetickerCoverageDiagnosticsService.class.php',
					'install/data/liveticker_scene_expansion_20260810.php',
					'modules/simulation/module.xml',
					'modules/simulation/adminmessages_de.xml',
					'modules/simulation/adminmessages_en.xml',
					'admin/pages/simulationtest.php',
					'install/migrations/202608100008_liveticker_scene_expansion.sql'
				)
			),
			array(
				'id' => self::TACTICAL_AI_ANALYTICS_MIGRATION,
				'title' => 'KI-Taktikprofile und reale Matchanalyse aktivieren',
				'description' => 'Speichert die genaue Formation pro Spiel, variiert automatische KI-Taktiken kaderabhängig und trennt WebSoccer-Daten vom synthetischen Prüfstand.',
				'callback' => 'migrateTacticalAiAnalytics',
				'files' => array(
					'classes/services/TacticalSystemService.class.php',
					'classes/services/MatchTacticsAnalyticsService.class.php',
					'classes/SimulationFormationHelper.class.php',
					'classes/SimulationStateHelper.class.php',
					'classes/MatchSimulationExecutor.class.php',
					'admin/pages/simulationtest.php',
					'install/migrations/202608100009_tactical_ai_analytics.sql'
				)
			),
			array(
				'id' => self::TACTICAL_LIVETICKER_MIGRATION,
				'title' => 'Taktik- und Formationsbeobachtungen im Liveticker aktivieren',
				'description' => 'Importiert 52 Taktikkategorien mit 780 Texten und zeigt sie nur nach messbaren Folgen im realen Spielverlauf.',
				'callback' => 'migrateTacticalLiveticker',
				'files' => array(
					'classes/DefaultSimulationStrategy.class.php',
					'classes/SimulationMatch.class.php',
					'classes/MatchReportSimulationObserver.class.php',
					'classes/YouthMatchReportSimulationObserver.class.php',
					'classes/constants/StandardMatchEventType.class.php',
					'classes/services/StandardMatchEventService.class.php',
					'classes/services/TacticalObservationService.class.php',
					'classes/services/LivetickerBundledTextSeeder.class.php',
					'classes/services/liveticker_tactics_20260810.php',
					'install/data/liveticker_tactics_20260810.php',
					'admin/pages/simulationtest.php',
					'install/migrations/202608100010_tactical_liveticker.sql'
				)
			),
			array(
				'id' => self::LIVETICKER_PHASE_CONTEXT_REFRESH_MIGRATION,
				'title' => 'Spielphasen und Seitenkontexte im Liveticker aktualisieren',
				'description' => 'Importiert das aktuelle Liveticker-Textpaket mit allen Spielphasen-Kategorien und markiert feste Links-/Rechts-Texte mit passender attack_side-Bedingung.',
				'callback' => 'migrateLivetickerPhaseContextRefresh',
				'files' => array(
					'classes/DefaultSimulationStrategy.class.php',
					'classes/MatchReportSimulationObserver.class.php',
					'classes/YouthMatchReportSimulationObserver.class.php',
					'classes/services/LivetickerBundledTextSeeder.class.php',
					'classes/services/LivetickerTextContextService.class.php',
					'classes/services/MatchCenterDataService.class.php',
					'classes/services/MatchTickerVariantService.class.php',
					'install/data/liveticker_match_phases_20260810.php',
					'classes/services/liveticker_match_phases_20260810.php',
					'admin/pages/liveticker-context-qa.php',
					'admin/pages/simulationtest.php',
					'install/migrations/202608100011_liveticker_phase_context_refresh.sql'
				)
			),
			array(
				'id' => self::LIVETICKER_TREATMENT_INJURY_MIGRATION,
				'title' => 'Behandlung und Verletzungen im Liveticker trennen',
				'description' => 'Importiert Behandlung-/Verletzungskategorien und koppelt Entwarnung, Beschwerden, Krampf, Kopfcheck, Wechsel-Empfehlung und echte Auswechslung an Engine-Zustaende.',
				'callback' => 'migrateLivetickerTreatmentInjuries',
				'files' => array(
					'classes/DefaultSimulationStrategy.class.php',
					'classes/SimulationMatch.class.php',
					'classes/MatchReportSimulationObserver.class.php',
					'classes/YouthMatchReportSimulationObserver.class.php',
					'classes/services/LivetickerBundledTextSeeder.class.php',
					'classes/services/LivetickerTextContextService.class.php',
					'classes/services/MatchTickerVariantService.class.php',
					'classes/services/StandardMatchEventService.class.php',
					'install/data/liveticker_treatment_injuries_20260810.php',
					'install/data/liveticker_treatment_medical_scenes_20260810.php',
					'classes/services/liveticker_treatment_injuries_20260810.php',
					'classes/services/liveticker_treatment_medical_scenes_20260810.php',
					'admin/pages/simulationtest.php'
				)
			),
			array(
				'id' => self::MEDICAL_INJURY_CONTEXT_MIGRATION,
				'title' => 'Verletzungen medizinisch kontextualisieren',
				'description' => 'Ergaenzt Koerperzonen, Entstehungsarten und Kontaktarten fuer Verletzungen und importiert 8 weitere Behandlungsszenen mit 160 Texten.',
				'callback' => 'migrateMedicalInjuryContext',
				'files' => array(
					'classes/DefaultSimulationStrategy.class.php',
					'classes/DefaultSimulationObserver.class.php',
					'classes/SimulationMatch.class.php',
					'classes/SimulationPlayer.class.php',
					'classes/DataUpdateSimulatorObserver.class.php',
					'classes/YouthMatchDataUpdateSimulatorObserver.class.php',
					'classes/MatchReportSimulationObserver.class.php',
					'classes/services/InjuriesDataService.class.php',
					'classes/services/LivetickerBundledTextSeeder.class.php',
					'classes/services/LivetickerTextContextService.class.php',
					'classes/services/MatchTickerVariantService.class.php',
					'install/data/liveticker_treatment_medical_scenes_20260810.php',
					'classes/services/liveticker_treatment_medical_scenes_20260810.php',
					'admin/pages/simulationtest.php'
				)
			),
			array(
				'id' => self::SPRINT_KEEPER_MEDICAL_MIGRATION,
				'title' => 'Sprintduelle und Torwart-Medical im Liveticker aktivieren',
				'description' => 'Importiert Sprintduell- und Torwart-Medical-Texte, koppelt sie an Steilpaesse, Konter, Fluegelduelle und Keeperaktionen und nutzt die medizinische Kontextmatrix.',
				'callback' => 'migrateSprintKeeperMedical',
				'files' => array(
					'classes/DefaultSimulationStrategy.class.php',
					'classes/MatchReportSimulationObserver.class.php',
					'classes/YouthMatchReportSimulationObserver.class.php',
					'classes/constants/StandardMatchEventType.class.php',
					'classes/services/StandardMatchEventService.class.php',
					'classes/services/MatchCenterDataService.class.php',
					'classes/services/MatchTickerVariantService.class.php',
					'classes/services/MatchTickerViewHelper.class.php',
					'classes/services/InjuriesDataService.class.php',
					'classes/services/LivetickerBundledTextSeeder.class.php',
					'install/data/liveticker_sprint_keeper_medical_20260811.php',
					'classes/services/liveticker_sprint_keeper_medical_20260811.php',
					'admin/pages/simulationtest.php',
					'install/migrations/202608110001_sprint_keeper_medical.sql'
				)
			),
			array(
				'id' => self::CORNER_FOLLOWUP_RESTART_MIGRATION,
				'title' => 'Eckball-Folgelogik und Restart-Texte aktivieren',
				'description' => 'Importiert sechs Eckball-Folgekategorien und koppelt Toraus-Entscheidungen zentral an Ecke oder Abstoss nach letztem Ballkontakt.',
				'callback' => 'migrateCornerFollowupRestart',
				'files' => array(
					'classes/DefaultSimulationStrategy.class.php',
					'classes/MatchReportSimulationObserver.class.php',
					'classes/YouthMatchReportSimulationObserver.class.php',
					'classes/services/StandardMatchEventService.class.php',
					'classes/services/MatchTickerVariantService.class.php',
					'classes/services/LivetickerBundledTextSeeder.class.php',
					'install/data/liveticker_text_pack_20260809.php',
					'classes/services/liveticker_text_pack_20260809.php',
					'install/data/liveticker_scene_expansion_20260810.php',
					'classes/services/liveticker_scene_expansion_20260810.php',
					'install/data/liveticker_tactics_20260810.php',
					'classes/services/liveticker_tactics_20260810.php',
					'install/data/liveticker_match_phases_20260810.php',
					'classes/services/liveticker_match_phases_20260810.php',
					'install/data/liveticker_treatment_injuries_20260810.php',
					'classes/services/liveticker_treatment_injuries_20260810.php',
					'install/data/liveticker_treatment_medical_scenes_20260810.php',
					'classes/services/liveticker_treatment_medical_scenes_20260810.php',
					'install/data/liveticker_sprint_keeper_medical_20260811.php',
					'classes/services/liveticker_sprint_keeper_medical_20260811.php',
					'install/data/liveticker_corner_followups_20260811.php',
					'classes/services/liveticker_corner_followups_20260811.php',
					'admin/pages/simulationtest.php',
					'install/migrations/202608110002_corner_followup_restart.sql'
				)
			),
			array(
				'id' => self::LIVETICKER_TRACE_REPAIR_MIGRATION,
				'title' => 'Trace-Korrekturen fuer VAR, Tore und Medical-Coach anwenden',
				'description' => 'Repariert alte VAR-/Score-/Platzhaltertexte, schuetzt echte Torkategorien vor Kontextunterdrueckung und koppelt wiederkehrende Beschwerden an schnelle Vorsichtswechsel.',
				'callback' => 'migrateLivetickerTraceRepair',
				'files' => array(
					'classes/DefaultSimulationStrategy.class.php',
					'classes/MatchReportSimulationObserver.class.php',
					'classes/services/MatchTickerViewHelper.class.php',
					'classes/services/LivetickerBundledTextSeeder.class.php'
				)
			),
			array(
				'id' => self::VAR_HANDBALL_FOUL_CHAIN_MIGRATION,
				'title' => 'VAR-Handspiel und VAR-Foul-Elfmeterketten aktivieren',
				'description' => 'Importiert 14 VAR-Handspiel-/Foul-Kategorien mit 700 Texten, trennt Elfmeterentscheidung von Kartenauflösung und ergaenzt unterfuellte Taktik-/Formations-/Spielphasenkategorien.',
				'callback' => 'migrateVarHandballFoulPenaltyChain',
				'files' => array(
					'classes/DefaultSimulationStrategy.class.php',
					'classes/MatchReportSimulationObserver.class.php',
					'classes/YouthMatchReportSimulationObserver.class.php',
					'classes/services/LivetickerVarReviewHelper.class.php',
					'classes/services/StandardMatchEventService.class.php',
					'classes/services/MatchTickerVariantService.class.php',
					'classes/services/LivetickerBundledTextSeeder.class.php',
					'install/data/liveticker_underfilled_topup_20260811.php',
					'classes/services/liveticker_underfilled_topup_20260811.php',
					'install/data/liveticker_var_hand_foul_20260811.php',
					'classes/services/liveticker_var_hand_foul_20260811.php',
					'admin/pages/simulationtest.php',
					'install/migrations/202608110004_var_handball_foul_penalty_chain.sql'
				)
			),
			array(
				'id' => self::LIVETICKER_EDITORIAL_QUALITY_MIGRATION,
				'title' => 'Liveticker-Fuellsaetze und Rollenfehler bereinigen',
				'description' => 'Entfernt redaktionelle Standardsaetze ohne Informationswert, repariert Torwartrollen bei Standards und aktiviert den Sprintduell-Kontext fuer eine passende Textauswahl.',
				'callback' => 'migrateLivetickerEditorialQuality',
				'files' => array(
					'classes/DefaultSimulationStrategy.class.php',
					'classes/services/LivetickerTextContextService.class.php',
					'classes/services/LivetickerBundledTextSeeder.class.php',
					'classes/services/liveticker_live_match2_20260812.php',
					'classes/services/DatabaseMigrationService.class.php',
					'install/migrations/202608120001_liveticker_editorial_quality.sql'
				)
			),
			array(
				'id' => self::LIVETICKER_ROLE_TEXT_QUALITY_MIGRATION,
				'title' => 'Liveticker-Teambeobachtungen und Rollen kontextsicher ausgeben',
				'description' => 'Entfernt zufällige Spielernamen aus Mannschaftsbeobachtungen, ersetzt interne Kategorienamen und korrigiert Rollen bei Ballgewinnen sowie geklärten Standards.',
				'callback' => 'migrateLivetickerRoleTextQuality',
				'files' => array(
					'classes/MatchReportSimulationObserver.class.php',
					'classes/YouthMatchReportSimulationObserver.class.php',
					'classes/services/TacticalObservationService.class.php',
					'classes/services/StandardMatchEventService.class.php',
					'classes/services/LivetickerBundledTextSeeder.class.php',
					'classes/services/DatabaseMigrationService.class.php',
					'install/migrations/202608120002_liveticker_role_text_quality.sql'
				)
			),
			array(
				'id' => self::LIVETICKER_VARIATION_QUALITY_MIGRATION,
				'title' => 'Liveticker-Auswahl und Textvariation verbessern',
				'description' => 'Entfernt leere Angriffstexte aus der Auswahl, priorisiert redaktionelle Varianten und schützt vor Wiederholungen unter verschiedenen Text-IDs.',
				'callback' => 'migrateLivetickerVariationQuality',
				'files' => array(
					'classes/services/LivetickerTextContextService.class.php',
					'classes/MatchReportSimulationObserver.class.php',
					'classes/YouthMatchReportSimulationObserver.class.php',
					'classes/services/LivetickerBundledTextSeeder.class.php',
					'classes/services/DatabaseMigrationService.class.php',
					'install/migrations/202608120003_liveticker_variation_quality.sql'
				)
			),
			array(
				'id' => self::LIVE_MATCH_2_MIGRATION,
				'title' => 'Live-Match 2.0 aktivieren',
				'description' => 'Installiert Formation-, Wechselvorbereitungs- und Nachspielzeittexte sowie die einzeln getaktete Live-Ausgabe mit Ereignis-Popups.',
				'callback' => 'migrateLiveMatch2',
				'files' => array(
					'js/live-match-2.js',
					'css/live-match-2.css',
					'templates/default/views/match-details.twig',
					'templates/default/macros/match_timeline.twig',
					'classes/SimulationMatch.class.php',
					'classes/SimulationSubstitution.class.php',
					'classes/SimulationHelper.class.php',
					'classes/Simulator.class.php',
					'classes/DefaultSimulationStrategy.class.php',
					'classes/MatchSimulationExecutor.class.php',
					'classes/MatchReportSimulationObserver.class.php',
					'classes/MatchReportSimulatorObserver.class.php',
					'classes/SimulationStateHelper.class.php',
					'classes/services/MatchStoppageTimeService.class.php',
					'classes/services/MatchCenterDataService.class.php',
					'classes/services/MatchesDataService.class.php',
					'classes/services/LivetickerTextContextService.class.php',
					'classes/services/LivetickerBundledTextSeeder.class.php',
					'classes/services/liveticker_live_match2_20260812.php',
					'classes/services/DatabaseMigrationService.class.php',
					'install/data/liveticker_live_match2_20260812.php',
					'install/migrations/202608120004_live_match_2.sql'
				)
			),
			array(
				'id' => self::LIVE_MATCH_PRESENTER_MIGRATION,
				'title' => 'Live-Match-Präsentation von der Simulation trennen',
				'description' => 'Installiert eine serverweite Ereignis-Queue, einen eigenen Presenter-Job und frei konfigurierbare Anzeigezeiten ohne Einfluss auf das Match-Balancing.',
				'callback' => 'migrateLiveMatchPresenter',
				'files' => array(
					'classes/services/LiveMatchPresentationService.class.php',
					'classes/jobs/LiveMatchPresenterJob.class.php',
					'classes/jobs/SimulateMatchesJob.class.php',
					'classes/services/MatchesDataService.class.php',
					'classes/services/MatchCenterDataService.class.php',
					'classes/models/MatchDetailsModel.class.php',
					'classes/models/HomeLiveMatchesModel.class.php',
					'templates/default/views/match-details.twig',
					'js/live-match-2.js',
					'modules/simulation/module.xml',
					'admin/config/jobs.xml',
					'admin/actions/jobs.xml',
					'admin/pages/all_settings.php',
					'admin/js/settings-hub.js',
					'classes/services/DatabaseMigrationService.class.php',
					'install/migrations/202608120005_live_match_presenter.sql'
				)
			),
			array(
				'id' => self::LIVE_MATCH_RUNTIME_REPAIR_MIGRATION,
				'title' => 'Live-Match-Jobs und stille Aktualisierung reparieren',
				'description' => 'Lädt Presenter-Jobs zuverlässig, setzt festgefahrene Läufe zurück und aktiviert den Anpfiff sowie eine Aktualisierung ohne Vollseiten-Overlay.',
				'callback' => 'migrateLiveMatchRuntimeRepair',
				'files' => array(
					'classes/WebSoccer.class.php',
					'classes/services/JobSchedulerService.class.php',
					'classes/services/VeteranImpactService.class.php',
					'classes/services/ErrorHandlingService.class.php',
					'classes/jobs/SimulateMatchesJob.class.php',
					'classes/models/MatchDetailsModel.class.php',
					'templates/default/views/match-details.twig',
					'templates/default/macros/match_timeline.twig',
					'js/live-match-2.js',
					'js/match-center.js',
					'admin/pages/jobs.php',
					'classes/jobs/LiveMatchPresenterJob.class.php',
					'classes/services/DatabaseMigrationService.class.php',
					'install/migrations/202608120006_live_match_runtime_repair.sql'
				)
			),
			array(
				'id' => self::LIVE_MATCH_QUEUE_SYNC_MIGRATION,
				'title' => 'Live-Match-Taktung, Halbzeit und sichtbare Daten synchronisieren',
				'description' => 'Begrenzt aktiv verfolgte Spiele auf kleine Engine-Schritte, trennt VAR-Prüfung und Entscheidung, korrigiert Nachspielzeit sowie Halbzeitpause und verhindert KI-Eingriffe bei menschlich geführten Teams.',
				'callback' => 'migrateLiveMatchQueueSync',
				'files' => array(
					'classes/SimulationTeam.class.php',
					'classes/DefaultSimulationStrategy.class.php',
					'classes/MatchSimulationExecutor.class.php',
					'classes/services/LiveMatchRuntimeService.class.php',
					'classes/services/LiveMatchPresentationService.class.php',
					'classes/services/MatchCenterDataService.class.php',
					'classes/models/MatchDetailsModel.class.php',
					'templates/default/views/match-details.twig',
					'templates/default/macros/match_timeline.twig',
					'js/live-match-2.js',
					'css/live-match-2.css',
					'modules/simulation/module.xml',
					'admin/js/settings-hub.js',
					'modules/simulation/adminmessages_de.xml',
					'modules/simulation/adminmessages_en.xml',
					'admin/config/jobs.xml',
					'tests/LiveMatchPresentationSmoke.php',
					'classes/services/DatabaseMigrationService.class.php',
					'install/migrations/202608120007_live_match_queue_sync.sql'
				)
			),
			array(
				'id' => self::MATCH_DECISION_SCHEMA_REPAIR_MIGRATION,
				'title' => 'Match-Zeit- und Entscheidungsfelder reparieren',
				'description' => 'Ergänzt fehlende Entscheidungs-, Nachspielzeit- und Elfmeterschießenfelder idempotent, damit Vorschau, Live-Match und Simulation denselben vollständigen Spielstand lesen.',
				'callback' => 'migrateMatchDecisionSchemaRepair',
				'files' => array(
					'classes/services/DatabaseMigrationService.class.php',
					'classes/services/LiveMatchPresentationService.class.php',
					'install/migrations/202608130001_match_decision_schema_repair.sql'
				)
			),
			array(
				'id' => self::BACKGROUND_COMPETITION_ACCESS_MIGRATION,
				'title' => 'Hintergrundligen für Pokal und Europa öffnen',
				'description' => 'Trennt Sichtbarkeit, Übernahme und Transferzugriff von der Teilnahme an nationalen und internationalen Wettbewerben und ergänzt frei konfigurierbare Rangregeln.',
				'callback' => 'migrateBackgroundCompetitionAccess',
				'files' => array(
					'classes/services/LeagueDataService.class.php',
					'classes/services/LeagueVisibilityService.class.php',
					'classes/services/BackgroundLeagueSimulationService.class.php',
					'classes/services/NationalCupService.class.php',
					'classes/services/InternationalCompetitionService.class.php',
					'admin/pages/season-complete.php',
					'modules/leagues/module.xml',
					'modules/leagues/adminmessages_de.xml',
					'modules/leagues/adminmessages_en.xml',
					'modules/leagues/entitymessages_de.xml',
					'modules/leagues/entitymessages_en.xml',
					'install/migrations/202608130002_background_competition_access.sql'
				)
			),
			array(
				'id' => self::LIVE_MATCH_PRESENTATION_SYNC_MIGRATION,
				'title' => 'Live-Zeitachse, Statistik und Konferenz synchronisieren',
				'description' => 'Repariert fehlende Match-Zeitfelder, setzt verspätet gestartete Presenter auf die reale Anstoßzeit und aktiviert die vollständige Live-Statistik sowie wettbewerbsübergreifende persönliche Konferenzen.',
				'callback' => 'migrateLiveMatchPresentationSync',
				'files' => array(
					'classes/services/LiveMatchPresentationService.class.php',
					'classes/services/MatchOverviewDataService.class.php',
					'classes/models/MatchDetailsModel.class.php',
					'classes/models/MatchStatisticsModel.class.php',
					'templates/default/views/match-details.twig',
					'templates/default/blocks/match_result_statistics.twig',
					'templates/default/blocks/match_conference.twig',
					'js/live-match-2.js',
					'js/match-conference.js',
					'css/match-center.css',
					'classes/services/DatabaseMigrationService.class.php',
					'install/migrations/202608130003_live_match_presentation_sync.sql'
				)
			),
			array(
				'id' => self::TRANSFERMARKT_ROSTER_SYNC_MIGRATION,
				'title' => 'Transfermarkt Kader-Abgleich installieren',
				'description' => 'Speichert stabile TM-Spieler-IDs und aktiviert Vorschau, Einzel-/Massenübernahme, Neuimport und Rücksetzung realer Kaderwechsel ohne WS-Transferwirtschaft.',
				'callback' => 'migrateTransfermarktRosterSync',
				'files' => array(
					'classes/services/TransfermarktImportService.class.php',
					'classes/services/FMInsideImportService.class.php',
					'classes/services/TransfermarktSquadSyncService.class.php',
					'admin/pages/transfermarkt-squad-sync.php',
					'modules/core/module.xml',
					'install/migrations/202608130004_transfermarkt_roster_sync.sql'
				)
			),
			array(
				'id' => self::FMINSIDE_PLAYER_CACHE_MIGRATION,
				'title' => 'FMinside-Spielerindex vereinsunabhängig speichern',
				'description' => 'Speichert einmal erkannte FMinside-Spieler dauerhaft nach exaktem normalisiertem Namen, damit Vereinswechsel und Vereinslose ohne manuelle Altvereins-Suche erkannt werden.',
				'callback' => 'migrateFMInsidePlayerCache',
				'files' => array(
					'classes/services/FMInsideImportService.class.php',
					'classes/services/TransfermarktImportService.class.php',
					'install/migrations/202608130005_fminside_player_cache.sql'
				)
			),
			array(
				'id' => self::FTG_WORLD_DATA_PACK_MIGRATION,
				'title' => 'FTG-Wettbewerbsdaten und Medienpaket installieren',
				'description' => 'Aktualisiert oder ergänzt die vorgegebenen Liga- und Verbandsstammdaten und ordnet Liga-, Pokal-, Wettbewerbs-, Award- und Verbandsbilder zu, ohne Vereine zwischen Ligen zu verschieben.',
				'callback' => 'migrateFtgWorldDataPack',
				'files' => array(
					'classes/services/FtgWorldDataPackService.class.php',
					'classes/services/TeamTitlesService.class.php',
					'classes/models/HallOfFameModel.class.php',
					'templates/default/views/halloffame.twig',
					'install/migrations/202608130006_ftg_world_data_pack.sql'
				)
			),
			array(
				'id' => self::FTG_AWARD_ASSET_REPAIR_MIGRATION,
				'title' => 'FTG-Pokal- und Awardbilder korrigieren',
				'description' => 'Ergänzt das Logo der 2. Bundesliga, erkennt Pokalnamen mit Saisonjahr und ordnet die ausgeschnittenen Einzelbilder allen Hall-of-Fame-Awards zu.',
				'callback' => 'migrateFtgAwardAssetRepair',
				'files' => array(
					'classes/services/FtgWorldDataPackService.class.php',
					'classes/models/NationalCupModel.class.php',
					'admin/pages/halloffame-award-icons.php',
					'install/migrations/202608130007_ftg_award_asset_repair.sql'
				)
			),
			array(
				'id' => self::COMPETITION_NEWS_BRAND_AI_STABILITY_MIGRATION,
				'title' => 'Pokalberichte, Branding und KI-Transferstabilität',
				'description' => 'Aktiviert automatische Pokal-Nachberichte, trennt Pokalnamen von Saisonbezeichnungen und verhindert tägliche KI-Weitertransfers desselben Spielers.',
				'callback' => 'migrateCompetitionNewsBrandAiStability',
				'files' => array(
					'classes/services/CompetitionAutoNewsService.class.php',
					'classes/services/NationalCupService.class.php',
					'classes/services/AiTransferConfigService.class.php',
					'classes/services/AiTransferMarketService.class.php',
					'classes/services/AiTransferNegotiationService.class.php',
					'admin/pages/competition-auto-news-admin.php',
					'admin/pages/ai-transfer-admin.php',
					'templates/default/navigationbar.twig',
					'img/ftg-header-brand.png',
					'install/migrations/202608130008_competition_news_brand_ai_stability.sql'
				)
			),
			array(
				'id' => self::STADIUM_SANCTION_RECOVERY_MIGRATION,
				'title' => 'Vereinsgelände-Sportstrafen zurücknehmen',
				'description' => 'Deaktiviert Zwangsabstieg und internationalen Ausschluss durch das Vereinsgelände, stellt die Ligazugehörigkeit vor Saison 2 wieder her und ergänzt die internationale Qualifikationskontrolle.',
				'callback' => 'migrateStadiumSanctionRecovery',
				'files' => array(
					'classes/services/StadiumInfrastructureSanctionsService.class.php',
					'classes/services/InternationalQualificationOverviewService.class.php',
					'classes/services/NationalCupService.class.php',
					'classes/services/AiTransferMarketService.class.php',
					'classes/services/AiTransferNegotiationService.class.php',
					'admin/pages/international-qualification-overview.php',
					'admin/pages/season-scheduler.php',
					'admin/pages/season-complete.php',
					'install/migrations/202608130009_stadium_sanction_recovery.sql'
				)
			),
			array(
				'id' => self::SEASON_CYCLES_INT_SETTINGS_MIGRATION,
				'title' => 'Saisonzyklen und internationale Einstellungen',
				'description' => 'Bündelt Liga-Saisons in einer Master-Saison, bereinigt doppelte Hall-of-Fame-Saisonen und aktualisiert internationale Qualifikation und Teilnehmerzahlen sofort aus zentralen Einstellungen.',
				'callback' => 'migrateSeasonCyclesAndInternationalSettings',
				'files' => array(
					'classes/services/SeasonCycleService.class.php',
					'classes/services/InternationalCompetitionService.class.php',
					'classes/services/InternationalQualificationOverviewService.class.php',
					'classes/services/HallOfFameService.class.php',
					'classes/models/HallOfFameModel.class.php',
					'admin/pages/international-competition-settings.php',
					'admin/pages/intcomp-generator.php',
					'admin/pages/season-scheduler.php',
					'admin/pages/season-cycles.php',
					'templates/default/views/halloffame.twig',
					'install/migrations/202608130010_season_cycles_and_international_settings.sql'
				)
			),
			array(
				'id' => self::SPONSOR_PORTFOLIO_SYSTEM_MIGRATION,
				'title' => 'Vereinssponsoren-Portfolio und Verhandlungen',
				'description' => 'Persistiert Angebote, Gegenangebote, Vertragskonditionen und echte Sponsoreneinnahmen für die fünf Vereinssponsor-Kategorien.',
				'callback' => 'migrateSponsorPortfolioSystem',
				'files' => array(
					'classes/services/SponsorsDataService.class.php',
					'classes/models/SponsorModel.class.php',
					'modules/sponsor/module.xml',
					'templates/default/views/sponsor.twig',
					'install/migrations/202608150001_sponsor_portfolio_system.sql'
				)
			),
			array(
				'id' => self::CANONICAL_SPONSOR_POOL_MIGRATION,
				'title' => '1.050 landestypische Vereinssponsoren',
				'description' => 'Entfernt den bisherigen Generatorbestand einmalig und installiert den festen Sponsorenpool nach Land, Ligastufe und Sponsorart.',
				'callback' => 'migrateCanonicalSponsorPool',
				'files' => array(
					'classes/services/SponsorsDataService.class.php',
					'classes/services/SponsorCanonicalPoolData.php',
					'install/migrations/202608150002_canonical_sponsor_pool.sql'
				)
			),
			array(
				'id' => self::CANONICAL_STADIUM_SPONSOR_POOL_MIGRATION,
				'title' => '1.300 landestypische Stadion-Sponsoren',
				'description' => 'Ersetzt den bisherigen Stadion-Sponsorenpool einmalig durch Namensrechte und Bandenwerbung nach Land und Ligastufe.',
				'callback' => 'migrateCanonicalStadiumSponsorPool',
				'files' => array(
					'classes/services/StadiumSponsoringDataService.class.php',
					'classes/services/StadiumSponsorCanonicalPoolData.php',
					'install/migrations/202608150003_canonical_stadium_sponsor_pool.sql'
				)
			),
			array(
				'id' => self::FEDERATION_FINANCE_SEASON_LOG_MIGRATION,
				'title' => 'Saisonarchiv fuer Verbandskasse und Verbandsmeldungen',
				'description' => 'Trennt Verbandsbuchungen und Meldungen dauerhaft nach Saison und verknuepft zusammengehoerige Finanzbuchungen.',
				'callback' => 'migrateFederationFinanceSeasonLog',
				'files' => array(
					'classes/services/FederationDataService.class.php',
					'classes/models/FederationFundsModel.class.php',
					'classes/models/FederationAnnouncementsModel.class.php',
					'templates/default/views/federation-funds.twig',
					'templates/default/views/federation-announcements.twig',
					'install/migrations/202608150004_federation_finance_season_log.sql'
				)
			),
			array(
				'id' => self::SEASON_CYCLE_EMPTY_REPAIR_MIGRATION,
				'title' => 'Leere aktive Saisonzyklen bereinigen',
				'description' => 'Entfernt verwaiste aktive Saisonzyklen ohne Liga-Saisons und schuetzt Saison-Auswahllisten vor leeren Jahresduplikaten.',
				'callback' => 'migrateSeasonCycleEmptyRepair',
				'files' => array(
					'classes/services/SeasonCycleService.class.php',
					'classes/services/SeasonDeletionService.class.php',
					'classes/services/FederationDataService.class.php',
					'classes/models/FederationFundsModel.class.php',
					'classes/models/FederationAnnouncementsModel.class.php',
					'admin/pages/season-cycles.php',
					'admin/pages/season-cleanup.php',
					'install/migrations/202608150005_season_cycle_empty_repair.sql'
				)
			),
			array(
				'id' => self::SPORT_COURT_SEASON_SCOPE_MIGRATION,
				'title' => 'Sportgericht nach Saison trennen',
				'description' => 'Erweitert Sportgerichtsfaelle um eine Saisonzuordnung und schuetzt Altfaelle als Archiv vor falschen aktuellen Zaehlern.',
				'callback' => 'migrateSportCourtSeasonScope',
				'files' => array(
					'classes/services/SportCourtDataService.class.php',
					'classes/actions/SubmitSportCourtComplaintController.class.php',
					'classes/models/SportCourtModel.class.php',
					'templates/default/views/sport-court.twig',
					'install/migrations/202608160001_sport_court_season_scope.sql'
				)
			),
			array(
				'id' => self::RUNTIME_ERROR_REPAIR_MIGRATION,
				'title' => 'Stadion-Sponsoring und Spielaktionen reparieren',
				'description' => 'Ergaenzt fehlende Einmalzahlungs-Spalten; die zugehoerigen Codeaenderungen reparieren Formationseingriffe und KI-Freundschaftsspiele.',
				'callback' => 'migrateRuntimeErrorRepair',
				'files' => array(
					'classes/services/StadiumSponsoringDataService.class.php',
					'classes/actions/SaveMatchChangesController.class.php',
					'classes/services/FriendlyMatchRequestService.class.php',
					'install/migrations/202608170001_runtime_error_repair.sql'
				)
			),
			array(
				'id' => self::CLUB_RELATIONS_NETWORK_MIGRATION,
				'title' => 'Vereinsbeziehungen, Derbys und Fanclubs ausbauen',
				'description' => 'Legt die persistente Struktur fuer Partnerschaften, Rivalitaeten, Derby-Intensitaeten und dynamische Fanclub-Profile an.',
				'callback' => 'migrateClubRelationsNetwork',
				'files' => array(
					'classes/services/ClubRelationsService.class.php',
					'classes/models/ClubRelationsModel.class.php',
					'classes/actions/CreateFanclubController.class.php',
					'templates/default/views/club_relations.twig',
					'modules/club_relations/messages_de.xml',
					'modules/club_relations/messages_en.xml',
					'install/migrations/202608240001_club_relations_network.sql'
				)
			),
			array(
				'id' => self::SUPPORT_TICKET_CENTER_MIGRATION,
				'title' => 'Support-Center mit Bereichen und Kontextfeldern',
				'description' => 'Erweitert Support-Tickets um Hauptbereiche, Unterkategorien, Zuständigkeiten, Kontextdaten, automatische Priorisierung und Match-/Spielerbezug.',
				'callback' => 'migrateSupportTicketCenter',
				'files' => array(
					'classes/services/SupportTicketDataService.class.php',
					'classes/models/SupportTicketsModel.class.php',
					'classes/models/SupportTicketCreateModel.class.php',
					'classes/models/SupportTicketDetailModel.class.php',
					'classes/actions/SupportTicketCreateController.class.php',
					'templates/default/views/support-tickets.twig',
					'templates/default/views/support-ticket-create.twig',
					'templates/default/views/support-ticket-detail.twig',
					'modules/support_tickets/module.xml',
					'modules/support_tickets/messages_de.xml',
					'modules/support_tickets/messages_en.xml',
					'install/migrations/202608240002_support_ticket_center.sql'
				)
			),
			array(
				'id' => self::REFEREE_APPOINTMENT_POOLS_MIGRATION,
				'title' => 'Nationale und internationale Schiedsrichterpools',
				'description' => 'Trennt feste nationale Heimatligen von internationalen Lizenzen, Kategorien, Verfügbarkeiten und Einsatzgrenzen.',
				'callback' => 'migrateRefereeAppointmentPools',
				'files' => array(
					'classes/services/RefereeDataService.class.php',
					'classes/services/RefereeSeasonService.class.php',
					'modules/referees/module.xml',
					'install/migrations/202608250001_referee_appointment_pools.sql'
				)
			),
			array(
				'id' => self::REFEREE_DATA_PACK_MIGRATION,
				'title' => 'Schiedsrichter-Datenpaket 2026/27',
				'description' => 'Installiert 266 nationale Schiedsrichter in 14 Ligapools und ergänzt Startbewertung, Topspiel- und Derby-Eignung.',
				'callback' => 'migrateRefereeDataPack',
				'files' => array(
					'classes/services/RefereeSeedService.class.php',
					'install/data/referees_2026_27.json',
					'install/migrations/202608250002_referee_data_pack.sql'
				)
			),
			array(
				'id' => self::REFEREE_RUNTIME_BASELINE_MIGRATION,
				'title' => 'Schiedsrichter-Laufzeitwerte ab Spielstart',
				'description' => 'Setzt Erfahrung und Bewertungen des importierten Schiedsrichterpakets einmalig auf null; weitere Werte entstehen ausschließlich durch simulierte Spiele.',
				'callback' => 'migrateRefereeRuntimeBaseline',
				'files' => array(
					'classes/services/RefereeSeedService.class.php',
					'classes/services/RefereeDirectoryService.class.php',
					'classes/models/RefereesDirectoryModel.class.php',
					'templates/default/views/referees-directory.twig',
					'install/migrations/202608250003_referee_runtime_baseline.sql'
				)
			),
			array(
				'id' => self::MANAGER_ACTIVITY_TRACKING_MIGRATION,
				'title' => 'Aktivitätscheck nach Spielwelt-Saison',
				'description' => 'Protokolliert Aufstellungsabgaben, Abwesenheits-KI und echte Nichtabgaben je Pflichtspiel; trennt Serie und Saison-Gesamt und verhindert globale Vollscans nach jedem Match.',
				'callback' => 'migrateManagerActivityTracking',
				'files' => array(
					'classes/services/FormationInactivityService.class.php',
					'classes/models/FederationActivityCheckModel.class.php',
					'classes/DataUpdateSimulatorObserver.class.php',
					'classes/services/NotificationsDataService.class.php',
					'admin/pages/federation-activity-check.php',
					'templates/default/views/federation-activity-check.twig',
					'templates/default/layout.twig',
					'modules/federations/messages_de.xml',
					'modules/federations/messages_en.xml',
					'install/migrations/202608250004_manager_activity_tracking.sql'
				)
			),
			array(
				'id' => self::NEWSMAGAZINE_EDITORIAL_ENGINE_MIGRATION,
				'title' => 'Gemeinsame Newsmagazin-Redaktion',
				'description' => 'Ergänzt NewsScore, Story-Tiefe, Perspektiven, Storylines und Spielerbezug für Liga- und internationale Magazine.',
				'callback' => 'migrateNewsmagazineEditorialEngine',
				'files' => array(
					'classes/services/NewsmagazineEditorialTextPack.class.php',
					'classes/services/NewsmagazineEditorialService.class.php',
					'classes/services/NewsmagazineService.class.php',
					'classes/models/NewsmagazineModel.class.php',
					'classes/models/InternationalCompetitionModel.class.php',
					'templates/default/views/newsmagazine.twig',
					'templates/default/blocks/international-newsmagazine.twig',
					'install/migrations/202608250005_newsmagazine_editorial_engine.sql'
				)
			),
			array(
				'id' => self::DIAGNOSTICS_SCHEMA_COMPLETION_MIGRATION,
				'title' => 'Diagnose-Schema vollständig nachziehen',
				'description' => 'Ergänzt fehlende Laufzeitspalten für Stadionverträge und Schiedsrichterpools idempotent und schließt damit historische Infrastrukturfehler nachweisbar ab.',
				'callback' => 'migrateDiagnosticsSchemaCompletion',
				'files' => array(
					'classes/services/StadiumSponsoringDataService.class.php',
					'classes/services/RefereeDirectoryService.class.php',
					'classes/services/ErrorHandlingService.class.php',
					'install/migrations/202608250006_diagnostics_schema_completion.sql'
				)
			),
			array(
				'id' => self::MEDIA_CENTER_EDITORIAL_ENGINE_MIGRATION,
				'title' => 'Medienzentrum 3.0 Redaktionssystem',
				'description' => 'Installiert das Medienereignis-Journal, NewsScore, Story-Tiefen, Quellenstatus und Wiederholungsschutz für Gerüchte, Transfers, Analysen und Kolumnen.',
				'callback' => 'migrateMediaCenterEditorialEngine',
				'files' => array(
					'classes/services/MediaEventService.class.php',
					'classes/services/MediaEditorialDecisionService.class.php',
					'classes/services/MediaArticleBuilder.class.php',
					'classes/services/MediaCenterDataService.class.php',
					'classes/services/AiTransferRumorService.class.php',
					'classes/services/TransferCompletedEventHandlerService.class.php',
					'classes/models/MediaCenterModel.class.php',
					'templates/default/views/media-center.twig',
					'templates/default/views/media-center-detail.twig',
					'templates/default/views/media-center-article-list.twig',
					'css/media-center.css',
					'modules/media_center/module.xml',
					'modules/media_center/adminmessages_de.xml',
					'modules/media_center/adminmessages_en.xml',
					'classes/services/GameGuideContentService.class.php',
					'install/migrations/202608260001_media_center_editorial_engine.sql'
				)
			),
			array(
				'id' => self::MEDIA_CENTER_TEXT_LIBRARY_MIGRATION,
				'title' => 'Medienzentrum 3.0 Textbibliothek',
				'description' => 'Installiert die datenabhängige Variantenbibliothek für Gerüchte, Transferbestätigungen, Analysen und begründete Kolumnen.',
				'callback' => 'migrateMediaCenterTextLibrary',
				'files' => array(
					'classes/services/MediaTextLibraryService.class.php',
					'classes/services/MediaArticleBuilder.class.php',
					'classes/services/MediaEventService.class.php',
					'modules/media_center/data/media_center_text_library.json',
					'install/data/media_center_text_library.json',
					'install/migrations/202608260002_media_center_text_library.sql',
					'classes/services/GameGuideContentService.class.php',
					'modules/media_center/module.xml'
				)
			),
			array(
				'id' => self::CAMPUS_BUILDING_CATALOG_MIGRATION,
				'title' => 'Campus-Gebäudekatalog installieren',
				'description' => 'Installiert die vollständigen, gestaffelten Gebäudedefinitionen für Stadion, Nachwuchs, Fans, Verein und Spezialflächen und ergänzt fehlende Infrastrukturspalten idempotent.',
				'callback' => 'migrateCampusBuildingCatalog',
				'files' => array(
					'classes/models/StadiumEnvironmentModel.class.php',
					'classes/data/campus_building_catalog.sql',
					'modules/stadiumenvironment/module.xml',
					'install/migrations/202608280001_campus_building_catalog.sql'
				)
			),
			array(
				'id' => self::MANAGER_COMMUNITY_ECONOMY_MIGRATION,
				'title' => 'Community 2.0 und Manager-Ökonomie installieren',
				'description' => 'Installiert Privatkonto, Tippspiel und die vom Vereinsbudget getrennte Manager-Börse.',
				'callback' => 'migrateManagerCommunityEconomy',
				'files' => array(
					'classes/services/ManagerEconomyService.class.php',
					'classes/models/CommunityEconomyModel.class.php',
					'modules/community_economy/module.xml',
					'install/migrations/202608280002_manager_community_economy.sql'
				)
			),
			array(
				'id' => self::DEFAULT_YOUTH_SCOUTS_MIGRATION,
				'title' => '250 Jugendscouts installieren',
				'description' => 'Legt einen globalen Grundbestand von 250 Jugendscouts an, damit neue Vereine sofort Jugendscouting nutzen können.',
				'callback' => 'migrateDefaultYouthScouts',
				'files' => array(
					'classes/services/YouthPlayersDataService.class.php',
					'classes/services/YouthScoutingMissionService.class.php',
					'install/migrations/202608310001_default_youth_scouts.sql'
				)
			),
			array(
				'id' => self::YOUTH_SCOUT_CATALOG_MIGRATION,
				'title' => 'Jugendscout-Katalog auf 250 Scouts erweitern',
				'description' => 'Ergaenzt bestehende Installationen sicher um den vollstaendigen globalen Jugendscout-Katalog.',
				'callback' => 'migrateYouthScoutCatalog',
				'files' => array(
					'classes/services/YouthPlayersDataService.class.php',
					'classes/services/YouthScoutingMissionService.class.php',
					'install/migrations/202608310002_youth_scout_catalog.sql'
				)
			),
			array(
				'id' => self::GENERATOR_PERMISSIONS_INTCOMP_REPAIR_MIGRATION,
				'title' => 'Generator-Helferrechte und einmalige Wettbewerbsreparatur',
				'description' => 'Trennt Vereins- und Spielergenerator vom Datenrecht und protokolliert die einmalige Reparatur beim nächsten Ligaspieltag.',
				'callback' => 'migrateGeneratorPermissionsAndInternationalRepair',
				'files' => array(
					'admin/index.php',
					'classes/jobs/SimulateMatchesJob.class.php',
					'classes/services/InternationalCompetitionService.class.php',
					'modules/core/module.xml',
					'modules/generator/module.xml',
					'install/migrations/202608310003_generator_permissions_intcomp_repair.sql'
				)
			),
			array(
				'id' => self::MANAGER_OFFICE_ACCOUNT_MIGRATION,
				'title' => 'Manageramt, Rücktritte und Karrierehistorie trennen',
				'description' => 'Trennt Vereins- und Nationalmannschaftsrücktritte, ergänzt unabhängige Sperren und speichert Abgangsart sowie Rücktrittsgrund in der Karrierehistorie.',
				'callback' => 'migrateManagerOfficeAccount',
				'files' => array(
					'classes/actions/ResignClubManagerController.class.php',
					'classes/actions/ResignNationalTeamManagerController.class.php',
					'classes/services/UserCareerDataService.class.php',
					'modules/cancellation/module.xml',
					'install/migrations/202609010001_manager_office_account.sql'
				)
			),
			array(
				'id' => self::ABSENCE_DEPUTY_CENTER_MIGRATION,
				'title' => 'Abwesenheits- und Vertretungszentrale einführen',
				'description' => 'Ergänzt Zustimmung, Berechtigungsprofile, zeitgesteuerte Vertretungen, Aktivitätsprotokoll und dauerhafte Abwesenheitshistorie.',
				'callback' => 'migrateAbsenceDeputyCenter',
				'files' => array(
					'classes/services/AbsencesDataService.class.php',
					'classes/jobs/SynchronizeAbsencesJob.class.php',
					'modules/userabsence/module.xml',
					'install/migrations/202609010002_absence_deputy_center.sql'
				)
			),
			array(
				'id' => self::SUPPORTBOT_RULES_LINKS_MIGRATION,
				'title' => 'KI-Support-Bot mit aktuellen Regeln und Direktlinks aktualisieren',
				'description' => 'Ergänzt sichere interne Seitenlinks und synchronisiert die Wissensbasis mit den aktuellen Spielsystemen.',
				'callback' => 'migrateSupportBotRulesAndLinks',
				'files' => array(
					'classes/services/SupportBotDataService.class.php',
					'supportbot.php',
					'admin/pages/supportbot.php',
					'templates/default/blocks/supportbot-widget.twig',
					'install/migrations/202609020001_supportbot_rules_links.sql'
				)
			),
			array(
				'id' => self::RANDOM_EVENT_CATALOG_MIGRATION,
				'title' => 'Zufallsereignisse 3.0 mit 300 Ereignissen einrichten',
				'description' => 'Installiert den vollständigen Katalog für Finanzen, Zufriedenheit, Frische und Kondition und deaktiviert Zufallsverletzungen sowie Zufallssperren.',
				'callback' => 'migrateRandomEventCatalog',
				'files' => array(
					'classes/services/DatabaseMigrationService.class.php',
					'classes/services/RandomEventsDataService.class.php',
					'install/migrations/202609020002_random_event_catalog.sql'
				)
			),
			array(
				'id' => self::ADVENT_CALENDAR_MIGRATION,
				'title' => 'Adventskalender mit 24 positiven Belohnungstüren',
				'description' => 'Installiert den zeitzonenbasierten Adventskalender mit einmaligen User-Claims, Reward-Snapshots, Fallbacks und deutscher Admin-Verwaltung.',
				'callback' => 'migrateAdventCalendar',
				'files' => array(
					'classes/services/AdventCalendarService.class.php',
					'classes/models/AdventCalendarModel.class.php',
					'classes/actions/AdventCalendarClaimController.class.php',
					'admin/pages/advent-calendar.php',
					'templates/default/views/advent-calendar.twig',
					'css/advent-calendar.css',
					'modules/community_economy/module.xml',
					'modules/community_economy/messages_de.xml',
					'modules/community_economy/messages_en.xml',
					'install/migrations/202609020003_advent_calendar.sql'
				)
			),
			array(
				'id' => self::FAN_ECOSYSTEM_V2_MIGRATION,
				'title' => 'Fan-Oekosystem 2.0 und Fanbasis neu initialisieren',
				'description' => 'Berechnet die einmalige Fanbasis aus Kader-Marktwert und Vereinshistorie und aktiviert realistische Spiel-, Serien-, Transfer- und Titelwirkungen.',
				'callback' => 'migrateFanEcosystemV2',
				'files' => array(
					'classes/services/FanEcosystemService.class.php',
					'classes/services/DataGeneratorService.class.php',
					'classes/models/HomeDashboardModel.class.php',
					'classes/models/OfficeModel.class.php',
					'classes/plugins/FanEcosystemPlugin.class.php',
					'classes/services/TransferCompletedEventHandlerService.class.php',
					'classes/services/CoreDomainEventHandlerService.class.php',
					'classes/SimulationCupMatchHelper.class.php',
					'install/migrations/202609020004_fan_ecosystem_v2.sql'
				)
			),
			array(
				'id' => self::COMPETITION_NEWS_FORUM_THREADS_MIGRATION,
				'title' => 'Vor- und Nachberichte in gemeinsamen Forum-Threads verbinden',
				'description' => 'Veröffentlicht Nachberichte standardmäßig als Antwort im zugehörigen Vorbericht-Thread und erlaubt je Wettbewerb separate Threads.',
				'callback' => 'migrateCompetitionNewsForumThreads',
				'files' => array(
					'classes/services/CompetitionAutoNewsService.class.php',
					'admin/pages/competition-auto-news-admin.php',
					'install/migrations/202609020005_competition_news_forum_threads.sql'
				)
			),
			array(
				'id' => self::MANAGER_PHONE_TASKS_MIGRATION,
				'title' => 'Manager-Handy mit persoenlicher Aufgabenliste',
				'description' => 'Ergaenzt benutzerbezogene Aufgaben mit Kategorien, Prioritaeten, Faelligkeiten und Erinnerungs-Badge.',
				'callback' => 'migrateManagerPhoneTasks',
				'files' => array(
					'classes/services/ManagerPhoneService.class.php',
					'managerphone.php',
					'modules/managerphone/module.xml',
					'templates/default/blocks/managerphone-widget.twig',
					'css/managerphone.css',
					'install/migrations/202609040001_manager_phone_tasks.sql'
				)
			),
			array(
				'id' => self::MANAGER_PHONE_HUB_MIGRATION,
				'title' => 'Manager-Handy um Home, Notizen und Mehr erweitern',
				'description' => 'Ergaenzt Vereinsueberblick, persoenliche Notizen, Einstellungen, Aktivitaet und einen siebentaegigen Papierkorb.',
				'callback' => 'migrateManagerPhoneHub',
				'files' => array(
					'install/migrations/202609040002_manager_phone_hub.sql'
				)
			)
		);
        $definitions[] = array('id'=>'202609050001','title'=>'Dauerhaftes Vereinsmuseum',
            'description'=>'FTG-Exponate, historische Momentaufnahmen und Pokalasset-Zuordnungen.',
            'callback'=>'migrateClubMuseum','files'=>array('classes/services/ClubMuseumService.class.php','install/migrations/202609050001_club_museum.sql'));
        $definitions[] = array('id'=>'202609050002','title'=>'Vereinsmuseum-Tabellen reparieren',
            'description'=>'Vervollständigt eine teilweise ausgeführte Museumsmigration und prüft alle vier Tabellen.',
            'callback'=>'migrateClubMuseum','files'=>array('classes/services/ClubMuseumService.class.php','install/migrations/202609050002_club_museum_repair.sql'));
        $definitions[] = array('id'=>'202609050003','title'=>'Vereinsmuseum-Historie nachtragen',
            'description'=>'Baut Rekorde, besondere Spiele, Transfererinnerungen und die Chronik idempotent aus vorhandenen FTG-Daten auf.',
            'callback'=>'migrateClubMuseum','files'=>array('classes/services/ClubMuseumService.class.php','install/migrations/202609050003_club_museum_history.sql'));
        $definitions[] = array('id'=>'202609050004','title'=>'Legendenstatus und Hall of Fame verbinden',
            'description'=>'Speichert vereinsbezogene Legendenpunkte mit Ereignisprotokoll und ehrt Ikonen und Legenden erst nach dem Karriereende. Das Bestandsarchiv wird idempotent nachgetragen.',
            'callback'=>'migratePlayerClubLegacy','files'=>array('classes/services/PlayerClubLegacyService.class.php','classes/services/ClubMuseumService.class.php','install/migrations/202609050004_player_club_legacy.sql'));
        $definitions[] = array('id'=>'202609050005','title'=>'Dynamische Vereinschronik installieren',
            'description'=>'Speichert die FTG-Vereinsgeschichte zentral, idempotent und saisonweise mit Suche, Filtern, Manager-Ären und Museumsverknüpfungen.',
            'callback'=>'migrateDynamicClubHistory','files'=>array('classes/services/ClubHistoryService.class.php','install/migrations/202609050005_dynamic_club_history.sql'));
        $definitions[] = array('id'=>'202609050006','title'=>'Vereinschronik Saison 1 und 2 nachtragen',
            'description'=>'Ergänzt Manager-Ären, Legendenstatus, Spielermeilensteine, Saisonhöchstspiele und die Entwicklung historischer Transferrekorde direkt aus den FTG-Ursprungsdaten.',
            'callback'=>'migrateDynamicClubHistoryBackfill','files'=>array('classes/services/ClubHistoryService.class.php','install/migrations/202609050006_club_history_backfill.sql'));
		$definitions[] = array('id'=>'202609050007','title'=>'Heute in FTG und Tagesarchiv installieren',
			'description'=>'Bündelt reale Spiele, Ergebnisse, Transfers, Verletzungen, Auktionen, Geburtstage, Rekorde, News und FTG-Live-Meldungen unter Community und zieht vergangene Spieltage nach.',
			'callback'=>'migrateTodayInFtg','files'=>array('classes/services/TodayInFtgService.class.php','classes/services/FrontendNavigationService.class.php','classes/models/TodayInFtgModel.class.php','modules/todayftg/module.xml','templates/default/views/today-in-ftg.twig','css/today-in-ftg.css','install/migrations/202609050007_today_in_ftg.sql'));
		$definitions[] = array('id'=>'202609050008','title'=>'Vereinsmuseum-Schema sicherstellen',
			'description'=>'Erstellt die vier Museumstabellen auch bei unvollständigen oder neu installierten Projekten zuverlässig und trägt die vorhandene FTG-Historie nach.',
			'callback'=>'migrateClubMuseumSchemaGuard','files'=>array('classes/services/ClubMuseumService.class.php','install/migrations/202609050008_club_museum_schema_guard.sql'));
		$definitions[] = array(
			'id' => self::SQUAD_FORUM_OFFER_TERMS_MIGRATION,
			'title' => 'Kaderangebote um Wunschsumme und Leihdauer erweitern',
			'description' => 'Speichert optionale Wunschpreise sowie Leihdauern von einer oder zwei Saisons je angebotenem Spieler.',
			'callback' => 'migrateSquadForumOfferTerms',
			'files' => array(
				'classes/services/SquadForumDataService.class.php',
				'install/migrations/202609060001_squad_forum_offer_terms.sql'
			)
		);
		$definitions[] = array(
			'id' => self::SEASON_BASED_LOANS_MIGRATION,
			'title' => 'Leihverträge saisonbasiert zurückführen',
			'description' => 'Leihen enden nach abgeschlossenen Saisons, ergänzen die verbleibende Laufzeit und legen für eindeutig markierte Bestandsleihen Vertragsdatensätze an.',
			'callback' => 'migrateSeasonBasedLoans',
			'files' => array(
				'classes/services/AdvancedTransferDataService.class.php',
				'classes/services/PlayersDataService.class.php',
				'install/migrations/202609060002_season_based_loans.sql'
			)
		);
		$definitions[] = array(
			'id' => self::RESERVE_SQUAD_APPLICATIONS_MIGRATION,
			'title' => 'Reservekader-Anmeldungen verwalten',
			'description' => 'Ermöglicht die Anmeldung einer II. Mannschaft im Managerbereich und die Freigabe mit automatischer Anlage im AdminCenter.',
			'callback' => 'migrateReserveSquadApplications',
			'files' => array('classes/services/ReserveSquadApplicationService.class.php', 'install/migrations/202609060003_reserve_squad_applications.sql')
		);
		$definitions[] = array(
			'id' => self::CENTRAL_EUROPE_BACKGROUND_LEAGUES_MIGRATION,
			'title' => 'Regionalliga und zentraleuropäische Hintergrundligen einrichten',
			'description' => 'Legt die Regionalliga Deutschland, Challenger League, Jupiler League, österreichische Bundesliga und Ekstraklasa mit vollständiger Simulation, Pokal-, Europa- und Transferzugriff an und richtet die internationalen Startplätze auf drei Vereine je Wettbewerb aus.',
			'callback' => 'migrateCentralEuropeBackgroundLeagues',
			'files' => array(
				'classes/services/DatabaseMigrationService.class.php',
				'classes/services/InternationalCompetitionService.class.php',
				'classes/services/CompetitionConfigurationService.class.php',
				'admin/pages/international-competition-settings.php',
				'admin/pages/season-scheduler.php',
				'install/migrations/202609080001_central_europe_background_leagues.sql'
			)
		);
		$definitions[] = array(
			'id' => self::SCOUTING_RESERVE_LEAGUE_ACCESS_MIGRATION,
			'title' => 'Reservemannschaften je Liga für das Scouting freigeben',
			'description' => 'Ergänzt eine Liga-Option, mit der zweite Mannschaften gezielt in den Scouting-Pools zugelassen werden können. Standardmäßig bleiben sie ausgeschlossen.',
			'callback' => 'migrateScoutingReserveLeagueAccess',
			'files' => array(
				'classes/services/ScoutingPoolDataService.class.php',
				'classes/services/LeagueDataService.class.php',
				'admin/pages/season-visibility.php',
				'install/migrations/202609080002_scouting_reserve_league_access.sql'
			)
		);
		$definitions[] = array(
			'id' => '202609100001',
			'title' => 'Live-Forumübersicht freie Vereine installieren',
			'description' => 'Legt den Synchronisationsstatus für den automatisch gepflegten Forum-Thread freier Vereine an.',
			'callback' => 'migrateFreeClubsForumSync',
			'files' => array('classes/services/FreeClubsForumSyncService.class.php', 'install/migrations/202609100001_free_clubs_forum_sync.sql')
		);
		$definitions[] = array(
			'id' => '202609100002',
			'title' => 'Forum-Beiträge bei Vereinsübernahmen installieren',
			'description' => 'Speichert die letzte Vereinszuordnung, damit Übernahmen aus WebSoccer und AdminCenter genau einmal im Thread Freie Vereine veröffentlicht werden.',
			'callback' => 'migrateFreeClubsForumTakeovers',
			'files' => array('classes/services/FreeClubsForumSyncService.class.php', 'classes/services/CoreDomainEventHandlerService.class.php', 'install/migrations/202609100002_free_clubs_forum_takeovers.sql')
		);
		$definitions[] = array(
			'id' => '202609140001',
			'title' => 'Forumsmeldungen für erneut freie Vereine installieren',
			'description' => 'Speichert veröffentlichte Freigaben, damit Entlassungen und Rücktritte genau einmal als Antwort im Forum-Thema Freie Vereine erscheinen.',
			'callback' => 'migrateFreeClubsForumVacancies',
			'files' => array('classes/services/FreeClubsForumSyncService.class.php', 'classes/services/BoardManagementService.class.php', 'admin/pages/firemanagers.php', 'install/migrations/202609140001_free_clubs_forum_vacancies.sql')
		);
		$definitions[] = array(
			'id' => self::LIVETICKER_TEXT_PACK_INTEGRITY_REPAIR_MIGRATION,
			'title' => 'Liveticker-Textpaket auf Vollständigkeit reparieren',
			'description' => 'Spielt das aktuelle Liveticker-Textpaket erneut und idempotent ein, wenn ein älterer Paketmarker trotz fehlender Textzeilen als angewendet vorliegt.',
			'callback' => 'migrateLivetickerTextPackIntegrityRepair',
			'files' => array(
				'classes/services/LivetickerBundledTextSeeder.class.php',
				'install/data/liveticker_text_pack_20260809.php',
				'install/data/liveticker_scene_expansion_20260810.php',
				'install/data/liveticker_tactics_20260810.php',
				'install/data/liveticker_match_phases_20260810.php',
				'install/data/liveticker_treatment_injuries_20260810.php',
				'install/data/liveticker_treatment_medical_scenes_20260810.php',
				'install/data/liveticker_sprint_keeper_medical_20260811.php',
				'install/data/liveticker_corner_followups_20260811.php',
				'install/data/liveticker_underfilled_topup_20260811.php',
				'install/data/liveticker_var_hand_foul_20260811.php',
				'install/data/liveticker_live_match2_20260812.php'
			)
		);
		$definitions[] = array(
			'id' => self::CLUB_NEWS_FORUM_THREADS_MIGRATION,
			'title' => 'Vereinsnews je Verein im Forum bündeln',
			'description' => 'Speichert pro Verein den offiziellen Forum-Thread sowie bereits synchronisierte Vereinsnews, damit jede weitere News als Antwort im selben Thema erscheint.',
			'callback' => 'migrateClubNewsForumThreads',
			'files' => array(
				'classes/services/ClubNewsForumPublisherService.class.php',
				'classes/services/WoltLabForumBridgeService.class.php',
				'install/migrations/202609110001_club_news_forum_threads.sql'
			)
		);
		$definitions[] = array(
			'id' => self::PLAYER_STRENGTH_REPORTS_MIGRATION,
			'title' => 'Spieler-Stärkemeldungen installieren',
			'description' => 'Erstellt die Verwaltungsdaten für Meldungen aus dem eigenen Kader und leitet sie zur FMInside-Prüfung im AdminCenter weiter.',
			'callback' => 'migratePlayerStrengthReports',
			'files' => array(
				'classes/services/PlayerStrengthReportService.class.php',
				'install/migrations/202609120001_player_strength_reports.sql'
			)
		);
		$definitions[] = array(
			'id' => self::FTG_YOUTHCAMP_CATALOG_MIGRATION,
			'title' => '25 internationale FTG-Jugendcamps hinzufügen',
			'description' => 'Ergänzt den globalen Jugendcamp-Katalog um 25 internationale Standorte mit Spezialisierung, Qualitätswerten, Kosten und Akademiestufe. Bereits vorhandene Camps mit gleichem Namen und Land bleiben unverändert.',
			'callback' => 'migrateFtgYouthCampCatalog',
			'files' => array(
				'classes/services/DatabaseMigrationService.class.php',
				'install/data/ftg_youthcamp_catalog_20260913.csv',
				'install/migrations/202609130001_ftg_youthcamp_catalog.sql'
			)
		);
		$definitions[] = array(
			'id' => self::MEDIA_INTERVIEW_WORKFLOW_MIGRATION,
			'title' => 'Medienzentrum Interview-Workflow installieren',
			'description' => 'Installiert offizielle Interviewanfragen der Ligaleiter mit Fragen, Antwortentwürfen, Ablehnung, Frist, Veröffentlichung und Presse-Postfach.',
			'callback' => 'migrateMediaInterviewWorkflow',
			'files' => array(
				'classes/services/MediaInterviewService.class.php',
				'classes/actions/MediaInterviewController.class.php',
				'install/migrations/202609130002_media_interview_workflow.sql'
			)
		);
		$definitions[] = array(
			'id' => self::MEDIA_INTERVIEW_EDITORIAL_MIGRATION,
			'title' => 'Interview-Redaktionssystem erweitern',
			'description' => 'Ergänzt Untertitel, interne Notizen, Öffnungszeitpunkt, Bildquelle und geplante Veröffentlichungen.',
			'callback' => 'migrateMediaInterviewEditorial',
			'files' => array('classes/services/MediaInterviewService.class.php','install/migrations/202609130003_media_interview_editorial.sql')
		);
		$definitions[] = array(
			'id' => self::SEASON_CYCLE_SCHEMA_REPAIR_MIGRATION,
			'title' => 'Saisonzyklus-Schema vervollständigen',
			'description' => 'Ergänzt ausschließlich fehlende Spalten und Indizes für Saisonzyklen. Bestehende Spieltage, Uhrzeiten, Saisons und Spielpläne bleiben unverändert.',
			'callback' => 'migrateSeasonCycleSchemaRepair',
			'files' => array(
				'classes/services/DatabaseMigrationService.class.php',
				'install/migrations/202609160004_season_cycle_schema_repair.sql'
			)
		);
		$definitions[] = array(
			'id' => self::NATIONAL_CUP_COUNTRY_IDENTITY_REPAIR_MIGRATION,
			'title' => 'Nationale Pokale eindeutig Ländern zuordnen',
			'description' => 'Trennt nationale Pokalvorlagen zuverlässig nach Land statt nach gleichnamigen Ligen und korrigiert die fehlerhafte Österreich-Standardbezeichnung. Bestehende Termine bleiben unverändert.',
			'callback' => 'migrateNationalCupCountryIdentityRepair',
			'files' => array(
				'classes/services/DatabaseMigrationService.class.php',
				'classes/services/CompetitionConfigurationService.class.php',
				'install/migrations/202609160005_national_cup_country_identity_repair.sql'
			)
		);
		$definitions[] = array(
			'id' => self::NATIONAL_CUP_ROUND_SEQUENCE_REPAIR_MIGRATION,
			'title' => 'Nationale Pokalrunden chronologisch reparieren',
			'description' => 'Ordnet Qualifikation, Hauptrunden und K.-o.-Runden fachlich korrekt. Nur fehlerhaft vor ihrem Vorgänger liegende offene Termine werden verschoben; Ergebnisse und gültige Termine bleiben bestehen.',
			'callback' => 'migrateNationalCupRoundSequenceRepair',
			'files' => array(
				'classes/services/DatabaseMigrationService.class.php',
				'classes/services/NationalCupService.class.php',
				'classes/services/MatchesDataService.class.php',
				'classes/models/NationalCupModel.class.php',
				'install/migrations/202609170001_national_cup_round_sequence_repair.sql'
			)
		);
		$definitions[] = array(
			'id' => self::TRANSFER_LOAN_GUARD_AI_HISTORY_MIGRATION,
			'title' => 'Leihspieler-Transfers sperren und KI-Historie erweitern',
			'description' => 'Bereinigt unzulässige Marktmarkierungen aktiver Leihspieler und indexiert die 48-Stunden-Historie. Bestehende Transfers und Kader bleiben unverändert.',
			'callback' => 'migrateTransferLoanGuardAiHistory',
			'files' => array(
				'classes/services/PlayerLoanTransferGuardService.class.php',
				'classes/services/AiTransferRoomService.class.php',
				'admin/pages/ai-transfer-admin.php',
				'install/migrations/202609170002_transfer_loan_guard_ai_history.sql'
			)
		);
		$definitions[] = array(
			'id' => self::TRANSFER_REVERSAL_MIGRATION,
			'title' => 'Transferstorno mit Auditspur installieren',
			'description' => 'Ergänzt sichere Stornomarkierungen und ein unveränderliches Admin-Audit. Historien blenden stornierte Transfers aus.',
			'callback' => 'migrateTransferReversal',
			'files' => array('classes/services/TransferReversalService.class.php','admin/pages/transfer-negotiation-admin.php','install/migrations/202609170003_transfer_reversal.sql')
		);
		$definitions[] = array(
			'id' => self::TRANSFERROOM_STRENGTH_PROFILE_MIGRATION,
			'title' => 'TransferRoom-Stärkeprofile der KI normalisieren',
			'description' => 'Repariert ungültige KI-Obergrenzen und lässt Suchwerte nur als Matching-Empfehlung wirken. Managergesuche bleiben unverändert.',
			'callback' => 'migrateTransferRoomStrengthProfiles',
			'files' => array('classes/services/AiTransferRoomService.class.php','templates/default/views/transferroom.twig','install/migrations/202609170004_transferroom_strength_profiles.sql')
		);
		$definitions[] = array(
			'id' => self::AI_TRANSFER_VALUATION_V2_MIGRATION,
			'title' => 'KI-Transferbewertung 2.0 installieren',
			'description' => 'Trennt Marktwert, erwarteten Transferwert und Käufer-Pain-Limit. Berücksichtigt Alter je Position, Potenzial, Entwicklung, Vertrag, Nachfrage und Verkäuferfinanzen und protokolliert nur echte Gebote.',
			'callback' => 'migrateAiTransferValuationV2',
			'files' => array('classes/services/AiTransferValuationService.class.php','classes/services/AiTransferMarketService.class.php','classes/services/AiTransferNegotiationService.class.php','classes/services/AiTransferScoringService.class.php','classes/services/AiTransferConfigService.class.php','install/migrations/202609170005_ai_transfer_valuation_v2.sql')
		);
		$definitions[] = array(
			'id' => self::MATCH_EVENT_INTEGRITY_REPAIR_MIGRATION,
			'title' => 'Eigentor-, Elfmeter- und Matchanzeige reparieren',
			'description' => 'Korrigiert die Mannschaftsseite strukturierter Eigentore, normalisiert deren Zwischenstände und ergänzt sichtbare Strafraumentscheidungen vor Elfmetern. Offizielle Spielergebnisse werden nicht aus dem Ticker überschrieben.',
			'callback' => 'migrateMatchEventIntegrityRepair',
			'files' => array('classes/services/MatchCenterDataService.class.php','classes/services/MatchScoreReconciliationService.class.php','classes/MatchReportSimulationObserver.class.php','classes/services/MatchAwardsService.class.php','classes/DefaultSimulationStrategy.class.php','install/migrations/202609170006_match_event_integrity_repair.sql')
		);
		$definitions[] = array(
			'id' => self::STAFF_NAV_FINANCE_UI_REPAIR_MIGRATION,
			'title' => 'Mitarbeiter, Teamnavigation und Verbandssteuer-Erstattung reparieren',
			'description' => 'Erstattet jedem aktiven Profiverein die einmalig abgezogenen 5 Mio. Euro revisionssicher, baut den Mitarbeitermarkt mit lokalen Nationalitäten neu auf und aktiviert Reserve-/Jugendlinks.',
			'callback' => 'migrateStaffNavigationFinanceUiRepair',
			'files' => array('classes/services/StaffsDataService.class.php','classes/services/FrontendNavigationService.class.php','templates/default/views/staff-roster-v2.twig','install/migrations/202609180001_staff_nav_finance_ui_repair.sql')
		);
		$definitions[] = array(
			'id' => self::RESERVE_YOUTH_NAVIGATION_REPAIR_MIGRATION,
			'title' => 'Reserve- und Jugendnavigation vervollständigen',
			'description' => 'Blendet Reserve-Ligen, Reserve-Aufstellung, Jugend-Aufstellung und Jugend-Ligen als eindeutige Menüpunkte ein.',
			'callback' => 'migrateReserveYouthNavigationRepair',
			'files' => array('modules/office/module.xml','modules/youth/module.xml','classes/services/FrontendNavigationService.class.php','install/migrations/202609180002_reserve_youth_navigation_repair.sql')
		);
		$definitions[] = array(
			'id' => self::YOUTH_ACADEMY_BIRTHDAYS_REPAIR_MIGRATION,
			'title' => 'Geburtsdaten bestehender Akademiespieler reparieren',
			'description' => 'Erzeugt für bestehende Akademiespieler ohne Geburtstag ein altersgerechtes, dauerhaftes Geburtsdatum. Scouting- und Aufnahmedatum werden nicht als Geburtstag verwendet.',
			'callback' => 'migrateYouthAcademyBirthdaysRepair',
			'files' => array('classes/services/DatabaseMigrationService.class.php','classes/services/YouthAcademyDataService.class.php','install/migrations/202609190001_youth_academy_birthdays.sql')
		);
		$definitions[] = array(
			'id' => self::SCOUTING_REPORT_ARCHIVE_MIGRATION,
			'title' => 'Scoutberichte-Archiv vervollständigen',
			'description' => 'Ergänzt den Archivstatus für Berichte aus der Spielerdatenbank unabhängig von älteren Tabellenversionen.',
			'callback' => 'migrateScoutingReportArchive',
			'files' => array('classes/services/DatabaseMigrationService.class.php','classes/models/ScoutingReportsModel.class.php','classes/actions/ArchiveScoutingReportController.class.php','install/migrations/202609190002_scouting_report_archive.sql')
		);
		$definitions[] = array(
			'id' => self::AI_TRANSFER_OWNERSHIP_PRICE_REPAIR_MIGRATION,
			'title' => 'KI-Transferbesitz, Altvorschläge und Fehltransfers reparieren',
			'description' => 'Bereinigt veraltete TransferRoom-Vorschläge und storniert ausschließlich die eindeutig identifizierten Fehltransfers Milik sowie den unplausiblen KI-zu-KI-Transfer Itten mit Finanzkorrektur und Auditspur.',
			'callback' => 'migrateAiTransferOwnershipPriceRepair',
			'files' => array('classes/services/AiTransferClubGuard.class.php','classes/services/AiTransferClubProfileService.class.php','classes/services/AiTransferProfileInferenceService.class.php','classes/services/AiTransferNegotiationService.class.php','classes/services/AiTransferYouthNegotiationService.class.php','classes/services/AiTransferRoomService.class.php','classes/services/AiTransferValuationService.class.php','admin/pages/ai-transfer-admin.php','install/migrations/202609240001_ai_transfer_ownership_price_repair.sql')
		);
		$definitions[] = array(
			'id' => self::LIVE_SCORE_CAMPUS_PRESENTATION_REPAIR_MIGRATION,
			'title' => 'Live-Spielstände und Campusdarstellung vereinheitlichen',
			'description' => 'Normalisiert die Zwischenstände bestehender Torereignisse. Die Live-Kopfzeile zählt anschließend dieselben strukturierten Tore wie Liveticker und Spielbericht.',
			'callback' => 'migrateLiveScoreCampusPresentationRepair',
			'files' => array('classes/services/LiveMatchPresentationService.class.php','classes/services/MatchScoreReconciliationService.class.php','templates/default/views/stadiumenvironment.twig','install/migrations/202609240002_live_score_campus_presentation_repair.sql')
		);
		$definitions[] = array(
			'id' => self::NARROW_DIAMOND_SQUAD_MARKER_REPAIR_MIGRATION,
			'title' => 'Enge Raute und Transferlisten-Anzeige reparieren',
			'description' => 'Synchronisiert die eindeutige Preset-ID offener Spiele mit der gespeicherten Aufstellung. Enge und breite Raute bleiben dadurch beim Spielstart und nach Live-Eingriffen getrennt.',
			'callback' => 'migrateNarrowDiamondSquadMarkerRepair',
			'files' => array('classes/actions/SaveMatchChangesController.class.php','classes/SimulationStateHelper.class.php','classes/models/TeamPlayersModel.class.php','templates/default/views/team-squad-hub.twig','templates/default/blocks/team-profile-player-row.twig','templates/default/views/team-profile-player-row.twig','install/migrations/202609240003_narrow_diamond_squad_marker_repair.sql')
		);
		$definitions[] = array(
			'id' => self::PLAYER_BANK_MIGRATION,
			'title' => 'Transferbank installieren',
			'description' => 'Installiert die revisionssichere Historie, Rückkaufsperre und Scoutingpool-Verknüpfung für Spieler-Notverkäufe.',
			'callback' => 'migratePlayerBank',
			'files' => array('classes/services/PlayerBankSaleService.class.php','classes/models/PlayerBankModel.class.php','classes/actions/SellPlayerToBankController.class.php','templates/default/views/player-bank.twig','css/player-bank.css','modules/transfermarket/module.xml','modules/transfermarket/messages_de.xml','install/migrations/202609240004_player_bank.sql')
		);
		$definitions[] = array(
			'id' => self::RESERVE_INCOMPLETE_MATCH_REPAIR_MIGRATION,
			'title' => 'Festhängende Reservepartien und Nichtantritte reparieren',
			'description' => 'Beendet fällige Reservepartien mit weniger als elf einsatzfähigen Spielern: 0:0 bei beidseitigem Nichtantritt, sonst 3:0 für das spielfähige Team. Künftige Partien werden vor Zuschauer-, Sponsor- und Fanshop-Verarbeitung geprüft.',
			'callback' => 'migrateReserveIncompleteMatchRepair',
			'files' => array('classes/services/InsufficientSquadMatchService.class.php','classes/MatchSimulationExecutor.class.php','install/migrations/202609300001_reserve_incomplete_match_repair.sql')
		);
		$definitions[] = array(
			'id' => self::RELEASE_INTEGRITY_V19_REPAIR_MIGRATION,
			'title' => 'Release-Integrität für Pokale, Liveticker und Transferbank herstellen',
			'description' => 'Bestätigt die vorwärtskompatible Liveticker-Migrationskette, repariert die Länderidentität nationaler Pokale und protokolliert die sichere POST-Transferbank als eigenen Live-Release-Schritt.',
			'callback' => 'migrateReleaseIntegrityV19Repair',
			'files' => array(
				'classes/services/CompetitionConfigurationService.class.php',
				'classes/services/LivetickerBundledTextSeeder.class.php',
				'classes/SimulationAudienceCalculator.class.php',
				'classes/services/PlayerBankSaleService.class.php',
				'classes/services/PlayerBankSaleV2Service.class.php',
				'classes/actions/SellPlayerToBankController.class.php',
				'classes/models/PlayerBankV4Model.class.php',
				'templates/default/views/player-bank.twig',
				'modules/profile/messages_de.xml'
			)
		);
		$definitions[] = array(
			'id' => self::COMMUNITY_FORUM_MIGRATION,
			'title' => 'Natives FTG-Community-Forum installieren',
			'description' => 'Installiert Kategorien, Foren, Themen, Beiträge, Reaktionen, Abonnements, Lesestände, Meldungen und revisionssichere Moderation als integrierten Community-Bereich.',
			'callback' => 'migrateCommunityForum',
			'files' => array(
				'classes/services/CommunityForumService.class.php',
				'community-forum.php',
				'js/community-forum.js',
				'css/community-forum.css',
				'templates/default/layout.twig',
				'install/migrations/202610010001_community_forum.sql'
			)
		);
		$definitions[] = array(
			'id' => self::COMMUNITY_FORUM_ADMIN_MIGRATION,
			'title' => 'Forum-Administration, Rechte und Bildanhänge installieren',
			'description' => 'Ergänzt sichere Bild-Uploads, Benutzergruppen, vererbbare Forenrechte, Bereichsmoderatoren, Smileys, Einstellungen und die vollständige Verwaltung im AdminCenter.',
			'callback' => 'migrateCommunityForumAdmin',
			'files' => array(
				'classes/services/CommunityForumService.class.php',
				'admin/pages/community-forum-admin.php',
				'community-forum.php',
				'js/community-forum.js',
				'css/community-forum.css',
				'install/migrations/202610010002_community_forum_admin.sql'
			)
		);
		$definitions[] = array(
			'id' => self::COMMUNITY_FORUM_CATEGORY_VIEW_MIGRATION,
			'title' => 'Forum 2.0: Kategorieansicht und Forenabonnements',
			'description' => 'Ergänzt Forenabonnements und Indizes für gefilterte, sortierte Themenseiten. Bestehende Inhalte bleiben erhalten.',
			'callback' => 'migrateCommunityForumCategoryView',
			'files' => array('classes/services/CommunityForumViewConfig.class.php','classes/services/CommunityForumService.class.php','js/community-forum.js','css/community-forum-stadium.css')
		);
		$definitions[] = array(
			'id'=>self::COMMUNITY_FORUM_THREAD_VIEW_MIGRATION,
			'title'=>'Forum 2.0: Beitragsrevisionen und einzelne Reaktionen',
			'description'=>'Speichert Vorversionen bearbeiteter Beiträge. Vereinheitlicht Reaktionen auf eine aktive Auswahl je Manager und Beitrag; die jeweils neueste vorhandene Auswahl bleibt erhalten.',
			'callback'=>'migrateCommunityForumThreadView',
			'files'=>array('classes/services/CommunityForumThreadConfig.class.php','classes/services/CommunityForumService.class.php','js/community-forum-thread.js','css/community-forum-thread.css')
		);
		$definitions[] = array(
			'id'=>self::COMMUNITY_FORUM_EDITOR_MIGRATION,
			'title'=>'Forum 2.0: gemeinsamer Editor, Entwürfe und Erwähnungen',
			'description'=>'Ergänzt serverseitige Entwürfe, persönliche Editor-Einstellungen, eindeutige Erwähnungen, geschützte Anhänge und Umfrageoptionen. Bestehende Beiträge bleiben erhalten.',
			'callback'=>'migrateCommunityForumEditor',
			'files'=>array('classes/services/CommunityForumEditorConfig.class.php','classes/services/CommunityForumBBCode.class.php','classes/services/CommunityForumEditorMethods.trait.php','js/community-forum-editor.js','js/community-forum-bbcode.js','css/community-forum-editor.css','community-forum-file.php')
		);
		$definitions[] = array(
			'id'=>self::COMMUNITY_CHAT_V2_MIGRATION,
			'title'=>'Community Chat 2.0: Kategorien, Kanäle, Rollen und Medien',
			'description'=>'Übernimmt bestehende Nachrichten und Kanäle; ergänzt dynamische Verwaltung, Rechte, Lesezeichen, Erwähnungen, geschützte Anhänge und Soft-Delete.',
			'callback'=>'migrateCommunityChatV2',
			'files'=>array('classes/services/CommunityChatSchema.class.php','classes/services/CommunityChatV2.trait.php','admin/pages/community-chat-admin.php','community-chat-file.php','css/community-chat-v2.css','js/community-chat-v2.js')
		);
        $definitions[] = array('id'=>'202611060001','title'=>'fmPad 2.0: Tablet, Apps und persönliche Einstellungen','description'=>'Ersetzt die Handy-Oberfläche; erhält vorhandene Notizen und Aufgaben. Ergänzt App-Verwaltung, Favoriten und persönliche Termine.','callback'=>'migrateFmPad','files'=>array('classes/services/FmPadSchema.class.php','classes/services/FmPadService.class.php','fmpad.php','fmpad-community.php','js/fmpad.js','css/fmpad.css'));
		$definitions[] = array(
			'id' => self::MATCH_BEHAVIOR_LIVE_PLAN_MIGRATION,
			'title' => 'Matchplan-Verhalten für Taktik und Live-Eingriff installieren',
			'description' => 'Ergänzt Tempo, Aufbaurisiko sowie defensive und offensive Breite für Aufstellung und laufende Spiele. Der Live-Eingriff und die Match-Engine verwenden damit dieselben Werte.',
			'callback' => 'migrateMatchBehaviorLivePlan',
			'files' => array(
				'classes/services/DatabaseMigrationService.class.php',
				'classes/services/MatchBehaviorService.class.php',
				'install/migrations/202609160001_match_behavior_live_plan.sql'
			)
		);
		$definitions[] = array(
			'id' => self::MATCH_ATTACK_FOCUS_MIGRATION,
			'title' => 'Angriffsfokus für Matchplan und Live-Eingriff installieren',
			'description' => 'Ergänzt die räumliche Angriffspriorität (ausgewogen, links, Zentrum, rechts) für Aufstellung und laufende Spiele. Die Auswahl verschiebt nur Zonen- und Aktionswahl.',
			'callback' => 'migrateMatchAttackFocus',
			'files' => array(
				'classes/services/DatabaseMigrationService.class.php',
				'classes/services/MatchBehaviorService.class.php',
				'install/migrations/202609160002_match_attack_focus.sql'
			)
		);
		$definitions[] = array(
			'id' => self::LIVETICKER_TACTIC_BEHAVIOR_TEXTS_MIGRATION,
			'title' => 'Taktikverhalten-Livetickertexte installieren',
			'description' => 'Installiert 16 sichtbare, ereignisgebundene Taktik-Kategorien mit je 50 Textvarianten über den zentralen Liveticker-Seeder.',
			'callback' => 'migrateLivetickerTacticBehaviorTexts',
			'files' => array(
				'classes/services/LivetickerBundledTextSeeder.class.php',
				'install/data/liveticker_tactic_behaviors_20260916.php',
				'classes/services/liveticker_tactic_behaviors_20260916.php',
				'install/migrations/202609160003_liveticker_tactic_behavior_texts.sql'
			)
		);
		$definitions[] = array(
			'id' => self::LIVETICKER_BLUEPRINT_V20_MIGRATION,
			'title' => 'Blueprint FM Liveticker V20 installieren',
			'description' => 'Installiert das kanonische Blueprint-Livetickerpaket mit 391 Kategorien und 20.323 Texten. Nur die Paketkategorien werden ersetzt; lokale Zusatzkategorien bleiben aktiv.',
			'callback' => 'migrateBlueprintLivetickerV20',
			'files' => array(
				'classes/services/LivetickerBundledTextSeeder.class.php',
				'install/data/liveticker_blueprint_v20_20261002.php',
				'classes/services/liveticker_blueprint_v20_20261002.php',
				'install/migrations/202610020001_blueprint_liveticker_v20.sql'
			)
		);
		$definitions[] = array(
			'id' => '202610040001',
			'title' => 'Vier fehlerhafte Liveticker-Vorlagen gezielt korrigieren',
			'description' => 'Sichert Originaltext und SHA256 pro betroffener Text-ID und korrigiert ausschließlich vier bekannte Formulierungen.',
			'callback' => 'migrateTickerV2EditorialRepair',
			'files' => array('classes/services/TickerV2EditorialRepairService.class.php')
		);
		$definitions[] = array('id'=>'202610040002','title'=>'Fehlerhaften Volley-Tortext gezielt korrigieren',
			'description'=>'Eine geprüfte Vorlage, mit Originaltext und SHA256-Sicherung.',
			'callback'=>'migrateTickerV2FinalEditorialRepair','files'=>array('classes/services/TickerV2FinalEditorialRepairService.class.php'));
		$definitions[] = array('id'=>self::NATIVE_LIVETICKER_STORAGE_MIGRATION,
			'title'=>'Speicherung für Liveticker V2.1 einrichten',
			'description'=>'Erweitert den Berichtstext, richtet Wiederaufnahme und Archivindex ein und stellt die beteiligten Tabellen auf InnoDB um. Löscht keine Spiel- oder Textdaten und aktiviert weder Strategie noch Archivierung.',
			'callback'=>'migrateNativeLivetickerStorage',
			'files'=>array('classes/services/DatabaseMigrationService.class.php','install/migrations/202611030001_native_liveticker_storage.sql'));
        $definitions[] = array('id'=>'202611090002','title'=>'Spielerprofil 2.0: Sichtbarkeit und Layout',
            'description'=>'Legt versionierte Profileinstellungen und Feldrechte an. Bestehende Spieler- und Vertragsdaten bleiben erhalten.',
            'callback'=>'migratePlayerProfileSettings','files'=>array('install/migrations/202611090002_player_profile_settings.php','classes/services/PlayerProfilePolicyService.class.php'));

        $definitions[]=array('id'=>'202611090003','title'=>'Vereinsgelände: Editor, Assets und Freigaben',
          'description'=>'Getrennte Standortentwürfe, Bildbibliothek, Revisionen, Vorlagen und vorbereitete Generatoraufträge. Verändert keine Vereinsinvestitionen.',
          'callback'=>'migrateClubGroundEditor','files'=>array('classes/services/ClubGroundEditorMigration202611090003.class.php'));

        $definitions[]=array('id'=>'202611100001','title'=>'Vereinsgelände: Standortsuche und OSM-Import',
          'description'=>'Standortverzeichnis, gedrosselter Geodatencache und wiederaufnehmbare Importaufträge. Keine Änderungen an Vereinsinvestitionen.',
          'callback'=>'migrateClubGroundGeo','files'=>array('classes/services/ClubGroundGeoMigration202611100001.class.php'));
        $definitions[]=array('id'=>'202611130001','title'=>'Vereinsgelände-Masterkarte Phase 1: Speicher und Quellenbindung','description'=>'Zwei additive Tabellen für genau einen versionierten Weltentwurf je Verein. Keine Datenübernahme, Managerumstellung oder Veröffentlichung.','callback'=>'migrateClubGroundWorldStorage','files'=>array('classes/services/ClubGroundWorldMigration202611130001.class.php'));
        $definitions[] = array('id'=>'202611200002','title'=>'NavigationCenter 2.0',
            'description'=>'Erweitert bestehende Frontend-Menüpunkte um Platzierung und Versionsverwaltung.',
            'callback'=>'migrateNavigationCenter','files'=>array('classes/services/NavigationCenterService.class.php'));
        $definitions[] = array('id'=>'202611200008','title'=>'Spielerbewertungen und Freigaben',
            'description'=>'Speichert Entwürfe, Einzel- und Sammelfreigaben, Konfliktentscheidungen und Rücknahmen.',
            'callback'=>'migratePlayerAssessmentReview','files'=>array('install/migrations/202611200008_player_assessment_review.php'));
        $definitions[] = array('id'=>'202611200007','title'=>'Sofascore-Import und Spielidentitäten',
            'description'=>'Ergänzt Quelldaten und Bewertungsvorschläge für den Sofascore-Dateiimport.',
            'callback'=>'migrateSofascoreImport','files'=>array('install/migrations/202611200007_sofascore_import.php'));
        $definitions[] = array('id'=>'202611200006','title'=>'Spielerentwicklung und Einzeltrainingsabrechnung',
            'description'=>'Erfasst verbrauchte Kurskosten und den zahlenden Verein. Vorhandene Buchungen und Spielerwerte bleiben erhalten.',
            'callback'=>'migrateDevelopmentBalance','files'=>array('install/migrations/202611200006_development_balance.php'));
        $definitions[] = array('id'=>'202611200005','title'=>'Spielerbewertung und Spielerentwicklung',
            'description'=>'Ergänzt den Entwicklungszustand beider Spielertabellen. Bestehende Spielerwerte und Entwicklungsprotokolle bleiben erhalten.',
            'callback'=>'migratePlayerDevelopmentPhaseOne','files'=>array('install/migrations/202611200005_player_development.php'));
        $definitions[] = array('id'=>'202611200004','title'=>'Trainingszentrale: Fitness und Verfügbarkeit',
            'description'=>'Ergänzt persönliche Fitnessmaßnahmen, Freistellungen und deren Tagesergebnisse. Vervollständigt vorhandene Spielerattribute bei fehlenden Spalten.',
            'callback'=>'migrateTrainingPhysical','files'=>array('install/migrations/202611200004_training_physical.php'));
        $definitions[] = array('id'=>'202611200003','title'=>'Trainingszentrale: Wochenplan, Ausführung und Verlauf',
            'description'=>'Richtet die eigenständige Trainingsplanung ein und übernimmt bisherige Einträge als Historie.',
            'callback'=>'migrateTrainingCenter','files'=>array('install/migrations/202611200003_training_center.php'));
        $definitions[] = array('id'=>'202612020001','title'=>'Royal Matchday – Community-Awards',
            'description'=>'Erstellt Abstimmungen, Nominierungen und eindeutige Stimmen.',
            'callback'=>'migrateRmdCommunityAwards','files'=>array('install/migrations/202612020001_community_awards.php'));
        $definitions[] = array('id'=>'202612020002','title'=>'Royal Matchday – TeamCenter und Award-Nachrichten',
            'description'=>'Ergänzt Zuweisungen, Aufgaben, Verlauf und die einmalige Zustellung je Award und Ereignis.',
            'callback'=>'migrateRmdTeamCenter','files'=>array('install/migrations/202612020002_teamcenter_award_delivery.php','classes/jobs/RmdAwardDeliveryJob.class.php'));
        $definitions[] = array('id'=>'202612020003','title'=>'Royal Matchday – Interne Admin-Notizen',
            'description'=>'Speichert datensatzbezogene Notizen, Archive und Wiedervorlagen.',
            'callback'=>'migrateRmdAdminNotes','files'=>array('install/migrations/202612020003_admin_notes.php'));
        $definitions[] = array('id'=>'202612020004','title'=>'Royal Matchday – Modulbezogene Hilfe',
            'description'=>'Speichert in der Verwaltung pflegbare Hilfetexte zu einzelnen Modulen.',
            'callback'=>'migrateRmdModuleHelp','files'=>array('install/migrations/202612020004_module_help.php'));
        $definitions[] = array('id'=>'202612020005','title'=>'Royal Matchday – Award-Archiv und Preisgeld',
            'description'=>'Speichert Endergebnisse und ermöglicht je Award konfigurierbare Vereinsprämien.',
            'callback'=>'migrateRmdAwardResults','files'=>array('install/migrations/202612020005_award_results.php'));
        $definitions[] = array('id'=>'202612020006','title'=>'Royal Matchday – Importfreigabe und Prämie',
            'description'=>'Ergänzt Prüfstatus und eindeutige Auszahlung für zugewiesene Vereinsimporte.',
            'callback'=>'migrateRmdImportReviews','files'=>array('install/migrations/202612020006_import_reviews.php'));
        $definitions[] = array('id'=>'202612020007','title'=>'Royal Matchday – TeamCenter-Prüfverfahren',
            'description'=>'Speichert Beratungen, eindeutige Stimmen und Entscheidungen für Delegierte.',
            'callback'=>'migrateRmdTeamReviews','files'=>array('install/migrations/202612020007_team_review.php'));
        $definitions[] = array('id'=>'202612020008','title'=>'Royal Matchday – Saison-Prüfpunkte',
            'description'=>'Ergänzt dauerhafte Prüfpunkte für Spielerübergang und Wiederholschutz saisonbezogener Buchungen.',
            'callback'=>'migrateRmdSeasonCheckpoints','files'=>array('install/migrations/202612020008_season_checkpoints.php'));
        $definitions[] = array('id'=>'202612020009','title'=>'Royal Matchday – Redaktion und Sportgerichtseinsprüche',
            'description'=>'Ergänzt redaktionelle Einreichungen und private Einsprüche gegen Sportgerichtsurteile.',
            'callback'=>'migrateRmdEditorialAppeals','files'=>array('install/migrations/202612020009_editorial_appeals.php'));
        $definitions[] = array('id'=>'202612020010','title'=>'Royal Matchday – Servergesteuerter Saisonwechsel',
            'description'=>'Speichert Freigaben, Verarbeitungsfortschritt und die geplante Folgesaison für den Scheduler.',
            'callback'=>'migrateRmdSeasonExecution','files'=>array('install/migrations/202612020010_season_execution.php'));
        $definitions[] = array('id'=>'202612020011','title'=>'Royal Matchday – Wettbewerbsplanung und Fallzuweisung',
            'description'=>'Speichert die Wettbewerbsoptionen, erledigte Planungsschritte und zuständige Fallmitglieder.',
            'callback'=>'migrateRmdSeasonTeamCompletion','files'=>array('install/migrations/202612020011_season_team_completion.php'));
        $definitions[] = array('id'=>'202612020012','title'=>'Royal Matchday – Liveticker-Paketabgleich',
            'description'=>'Ergänzt fehlende Texte des aktuellen V20-Pakets und prüft die Vollständigkeit. Zusätzliche aktive Texte werden beibehalten.',
            'callback'=>'migrateRmdLivetickerPackReconciliation','files'=>array(
                'classes/services/LivetickerBundledTextSeeder.class.php','classes/services/liveticker_blueprint_v20_20261002.php'));
        $definitions[] = array('id'=>'202612020013','title'=>'Royal Matchday – Automatische Liga-Awards und Hybridjury',
            'description'=>'Speichert Organisationsfristen, Wahlregeln, Wahlberechtigung und Jurystimmzettel.',
            'callback'=>'migrateRmdHybridLeagueAwards','files'=>array('install/migrations/202612020013_hybrid_league_awards.php'));
        $definitions[] = array('id'=>'202612020014','title'=>'Royal Matchday – Liga-Galas, Golden Night und Jury',
            'description'=>'Speichert saisonbezogene Gala-Termine, Leistungsstände, Juryprofile und das Veröffentlichungsarchiv.',
            'callback'=>'migrateRmdAwardCeremonies','files'=>array('install/migrations/202612020014_award_ceremonies.php'));
        $definitions[] = array('id'=>'202612020015','title'=>'Royal Matchday – Begrenzte Award-Prestigeeffekte',
            'description'=>'Speichert einmalig aktivierte und befristete Prestigeeffekte je enthüllter Auszeichnung.',
            'callback'=>'migrateRmdAwardPrestige','files'=>array('install/migrations/202612020015_award_prestige.php'));
        $definitions[] = array('id'=>'202612020016','title'=>'Royal Matchday – Simulation Lab 2.0',
            'description'=>'Speichert isolierte Simulationsläufe und registriert ihre Batch-Verarbeitung im Scheduler.',
            'callback'=>'migrateRmdSimulationLab','files'=>array('install/migrations/202612020016_simulation_lab.php','classes/jobs/RmdSimulationLabJob.class.php'));
        $definitions[] = array('id'=>'202612030001','title'=>'Royal Matchday – Internationale Award-Fanwirkung',
            'description'=>'Speichert je Saison und Verein den einmaligen Impuls für einen bestehenden Auslandsmarkt.',
            'callback'=>'migrateRmdAwardFanEffect','files'=>array('install/migrations/202612030001_award_fan_effect.php'));
        $definitions[] = array('id'=>'202612090001','title'=>'Royal Matchday – Player Data Engine',
            'description'=>'Quellenstände, Zuordnungen und freigegebene Importläufe.',
            'callback'=>'migrateRmdPlayerData','files'=>array('install/migrations/202612090001_player_data_engine.php'));
        $definitions[] = array('id'=>'202612090002','title'=>'Royal Matchday – Sitzungsspeicher für Kaderimporte',
            'description'=>'Erweitert den Sitzungsspeicher für große Importvorschauen und erhält gespeicherte Sitzungen.',
            'callback'=>'migrateRmdImportSessionStorage','files'=>array('install/migrations/202612090002_import_session_storage.php'));
        $definitions[] = array('id'=>'202612090003','title'=>'Royal Matchday – Attributgenerator',
            'description'=>'Speichert wiederaufnehmbare Generierungsvorschauen und Wiederherstellungspunkte.',
            'callback'=>'migrateRmdAttributeGeneration','files'=>array('install/migrations/202612090003_attribute_generation.php'));
        $definitions[] = array('id'=>'202612110001','title'=>'Royal Matchday – Youth-League-Hintergrundauslosung',
            'description'=>'Deaktiviert vorhandene Youth-League-Sendungen und erhält veröffentlichte Paarungen.',
            'callback'=>'migrateRmdYouthBackgroundDraw','files'=>array('install/migrations/202612110001_youth_background_draw.php'));
        $definitions[] = array('id'=>'202612110002','title'=>'Royal Matchday – Reale Wettbewerbsreferenzen 2026/27',
            'type'=>'php','description'=>'Versionierte LQI-Referenzen und saisonbezogene Vereinszuordnungen.',
            'callback'=>'migrateRmdPlayerRatingRealCompetitions','files'=>array('install/migrations/202612110002_player_rating_real_competitions.php'));
        $definitions[] = array('id'=>'202612110004','title'=>'Royal Matchday – Vollständige Spielernamen',
            'type'=>'php','description'=>'Ergänzt vollständige Namen für bestätigte Spieleridentitäten.',
            'callback'=>'migrateRmdPlayerIdentityFullName','files'=>array('install/migrations/202612110004_player_identity_full_name.php'));
        $definitions[] = array('id'=>'202612110003','title'=>'Royal Matchday – Dezimale Spielerstärken',
            'description'=>'Erweitert Stärkespalten verlustfrei. Bestehende Bewertungen werden übernommen.',
            'callback'=>'migrateRmdDecimalPlayerStrength','files'=>array('install/migrations/202612110003_decimal_player_strength.php'));
        $definitions[] = array('id'=>'202612110005','title'=>'Royal Matchday – Dezimale FMInside-Referenzen',
            'description'=>'Erhält die Präzision der externen Stärke- und Potenzialreferenzen unabhängig von der RMD-Bewertung.',
            'callback'=>'migrateRmdDecimalFmReferences','files'=>array('install/migrations/202612110005_decimal_fminside_references.php'));
        $definitions[] = array('id'=>'202612110006','title'=>'Royal Matchday – FMInside-Kaderquelltexte',
            'description'=>'Archiviert erfolgreich geprüfte Kaderseiten komprimiert je Verein und Kaderbereich.',
            'callback'=>'migrateRmdFmClubHtml','files'=>array('install/migrations/202612110006_fminside_club_html.php'));
        $definitions[] = array('id'=>'202612110007','title'=>'Royal Matchday – Vereinsimport-Entwürfe',
            'description'=>'Speichert temporäre Importvorschauen getrennt von der Admin-Anmeldung.',
            'callback'=>'migrateRmdClubImportDrafts','files'=>array('install/migrations/202612110007_club_import_drafts.php'));
        $definitions[] = array('id'=>'202612110008','title'=>'Royal Matchday – Reale Ligareferenzen prüfen',
            'description'=>'Erfasst widersprüchliche Belege für reale Ligazugehörigkeiten getrennt vom aktiven Saisonkatalog.',
            'callback'=>'migrateRmdRealCompetitionConflicts','files'=>array('install/migrations/202612110008_real_competition_conflicts.php'));
        $definitions[] = array('id'=>'202612110009','title'=>'Royal Matchday – PlayerEvolution Präzision und Entwicklungsstart',
            'description'=>'Erhält Dezimalwerte in Entwicklungsphasen und ermöglicht einen ausdrücklich freigegebenen Entwicklungsbeginn.',
            'callback'=>'migrateRmdEvolutionPrecision','files'=>array('install/migrations/202612110009_evolution_precision.php'));
        $definitions[] = array('id'=>'202612110010','title'=>'Royal Matchday – Testwelt-Generator',
            'description'=>'Registriert Vorschau, Aufträge und Herkunft synthetischer Testdatensätze.',
            'callback'=>'migrateRmdTestWorld','files'=>array('install/migrations/202612110010_testworld.php'));
        $definitions[] = array('id'=>'202612120001','title'=>'Royal Matchday – Kalendarische Testspielerverträge',
            'description'=>'Ergänzt konfigurierbare Staffelgrößen und Vertragsenden in Kalenderjahren.',
            'callback'=>'migrateRmdTestWorldCalendar','files'=>array('install/migrations/202612120001_testworld_calendar_contracts.php'));
        $definitions[] = array('id'=>'202612120002','title'=>'Royal Matchday – Test Season Center Vorprüfung',
            'description'=>'Archiviert die Ergebnisse der asynchronen Vorprüfung auf der freigegebenen Testdatenbank.',
            'callback'=>'migrateRmdTestSeasonPreflight','files'=>array('install/migrations/202612120002_test_season_preflight.php'));
        $definitions[] = array('id'=>'202612120003','title'=>'Royal Matchday – Test Season Center Laufzustand',
            'description'=>'Speichert die Spielweltzeit und Fälligkeiten der regulären Jobs bei einem isolierten Probelauf.',
            'callback'=>'migrateRmdTestSeasonRuns','files'=>array('install/migrations/202612120003_test_season_runs.php'));
        $definitions[] = array('id'=>'202612120010','title'=>'Royal Matchday – Wettbewerbsprämien und Pokalinitialisierung',
            'description'=>'Richtet nationale Pokale und Preisgeldvorlagen ein und schützt vorhandene Saisonstände.',
            'callback'=>'migrateRmdCompetitionRewards','files'=>array('install/migrations/202612120010_competition_rewards.php'));
        $definitions[] = array('id'=>'202612140004','title'=>'Royal Media – Redaktion und Veröffentlichungsjob',
            'description'=>'Stellt die vorhandenen Medientabellen sicher und registriert den Redaktionsjob, falls er fehlt.',
            'callback'=>'migrateRoyalMediaPublication','files'=>array('install/migrations/202612140004_royal_media.php'));
        $definitions[] = array('id'=>'202612140003','title'=>'Royal Matchday – Historische Kaderstände',
            'description'=>'Speichert saisonbezogene Kennzahlen von Profi-, Reserve- und Jugendkadern.',
            'callback'=>'migrateClubCenterSnapshots','files'=>array('install/migrations/202612140003_club_center_snapshot.php'));
        $definitions[] = array('id'=>'202612140002','title'=>'Liveticker – geprüfte Texte und fehlende Kategorien',
            'description'=>'Aktiviert 39 geprüfte Varianten und ordnet fünf vorhandene Texte leeren Kategorien zu. Nur für den geprüften Bestand vom 14.12.2026.',
            'callback'=>'migrateTickerInventory','files'=>array('install/migrations/202612140002_ticker_inventory.php'));
        $definitions[] = array('id'=>'202612140001','title'=>'Royal Matchday – Entwürfe im Test Season Center',
            'description'=>'Speichert Eingaben zur neuen Testsaison getrennt von der regulären Saisonplanung pro Administrator.',
            'callback'=>'migrateRmdTestSeasonDraft','files'=>array('install/migrations/202612140001_test_season_drafts.php'));
        $definitions[] = array('id'=>'202612130002','title'=>'Royal Matchday – Startzeit für Test Season Center',
            'description'=>'Ergänzt die Laufzeitmessung auch in Testdatenbanken, in denen die Runner-Tabelle erst nach Migration 202612120005 angelegt wurde.',
            'callback'=>'migrateRmdTestSeasonStartTime','files'=>array('install/migrations/202612130002_test_season_start_time.php'));
        $definitions[] = array('id'=>'202612130001','title'=>'Royal Matchday – Administrative Jugendspielwertungen',
            'description'=>'Kennzeichnet Nichtantretungen getrennt von regulär simulierten Jugendspielen.',
            'callback'=>'migrateRmdYouthForfeit','files'=>array('install/migrations/202612130001_youth_forfeit.php'));
        $definitions[] = array('id'=>'202612120011','title'=>'Royal Matchday – Eindeutige Jugendligazugehörigkeit',
            'description'=>'Sichert nationale Jugendzuordnungen pro Spielweltsaison und ermöglicht Vormerkungen.',
            'callback'=>'migrateRmdYouthMembership','files'=>array('install/migrations/202612120011_youth_membership_integrity.php'));
        $definitions[] = array('id'=>'202612120009','title'=>'Royal Matchday – Nationale Jugendwettbewerbe',
            'description'=>'Richtet die 19 nationalen Jugendspielklassen, Sollgrößen und sportlichen Wechselregeln ein.',
            'callback'=>'migrateRmdYouthCompetitions','files'=>array('install/migrations/202612120009_youth_competition_structure.php'));
        $definitions[] = array('id'=>'202612120008','title'=>'Royal Matchday – Standard-Spielzeiten',
            'description'=>'Hinterlegt Liga-, Jugend-, Pokal- und internationale Standardzeiten für den Season Scheduler.',
            'callback'=>'migrateRmdCompetitionTimes','files'=>array('install/migrations/202612120008_competition_times.php'));
        $definitions[] = array('id'=>'202612120007','title'=>'Royal Matchday – Test Season Center Freigabe',
            'description'=>'Speichert die bestätigte Freigabe der isolierten Testdatenbank für das STRATO-TestAdminCenter.',
            'callback'=>'migrateRmdTestSeasonRelease','files'=>array('install/migrations/202612120007_test_season_release.php'));
        $definitions[] = array('id'=>'202612120006','title'=>'Royal Matchday – Finanz- und Vertragsschutz',
            'description'=>'Erfasst Schutzzeiträume, ausgesetzte Belastungen und die Herkunft von Verbandssteuerzahlungen.',
            'callback'=>'migrateRmdClubProtection','files'=>array('install/migrations/202612120006_club_protection.php'));
        $definitions[] = array('id'=>'202612120005','title'=>'Royal Matchday – Liga-Modus und vollständige Simulation',
            'description'=>'Setzt die bestehenden Ligaprofile auf die vereinbarte RMD-Startstruktur.',
            'callback'=>'migrateRmdStartLeagues','files'=>array('install/migrations/202612120005_start_leagues.php'));
        $definitions[] = array('id'=>'202612120004','title'=>'Royal Matchday – Zuschauer und Stadionwirtschaft',
            'description'=>'Hinterlegt Liga-Referenzen, Nachfragebasis und dauerhafte Saisonbewertungen.',
            'callback'=>'migrateStadiumEconomy','files'=>array('install/migrations/202612120004_stadium_economy.php','content/rmd-stadium-economy-seeds.php'));
        $definitions[] = array('id'=>'202612100006','title'=>'Royal Matchday – Scottish Cup und Youth League',
            'description'=>'Registriert den Scottish Cup und ergänzt saisonbezogene Jugendspielberechtigungen und Wettbewerbsergebnisse.',
            'callback'=>'migrateRmdTournaments','files'=>array('install/migrations/202612100006_competition_tournaments.php'));
        $definitions[] = array('id'=>'202612100005','title'=>'Royal Matchday – Feste internationale Startplätze',
            'description'=>'Setzt die Qualifikationsvorlagen aller zwölf Nationen auf 3/3/3.',
            'callback'=>'migrateRmdFixedQualification','files'=>array('install/migrations/202612100005_competition_fixed_qualification.php'));
        $definitions[] = array('id'=>'202612100004','title'=>'Royal Matchday – Österreichische Wettbewerbszuordnung',
            'description'=>'Korrigiert die Länder- und Verbandszuordnung der vorhandenen österreichischen Bundesliga.',
            'callback'=>'migrateRmdCompetitionIdentity','files'=>array('install/migrations/202612100004_competition_identity.php'));
        $definitions[] = array('id'=>'202612100003','title'=>'Royal Matchday – CompetitionCore Zielkonfiguration',
            'description'=>'Ergänzt Nationen, Verbände, fehlende Liga-Stammdaten und prüfbare Wettbewerbs- und Preisgeldvorlagen.',
            'callback'=>'migrateRmdCompetitionCore','files'=>array('install/migrations/202612100003_competition_core.php',
                'classes/services/CompetitionCoreConfiguration.class.php'));
        $definitions[] = array('id'=>'202612100002','title'=>'Royal Matchday – Automatische Entwicklungsupdates',
            'description'=>'Verbindet Saisonplanung, Wartungsfenster, Job Runner und wiederherstellbare Spielerbuchungen.',
            'callback'=>'migrateRmdEvolutionAutomation','files'=>array('install/migrations/202612100002_evolution_automation.php'));
        $definitions[] = array('id'=>'202612100001','title'=>'Royal Matchday – PlayerEvolution Saisonzyklen',
            'description'=>'Speichert offizielle Entwicklungsereignisse, Vorschauen, Buchungen und Entwicklungsgrenzen.',
            'callback'=>'migrateRmdEvolutionCycles','files'=>array('install/migrations/202612100001_player_evolution_cycles.php'));
        $definitions[] = array('id'=>'202612090004','title'=>'Royal Matchday – Wettbewerbsstärken',
            'description'=>'Saisonbezogene Wettbewerbsprofile und reale Referenzwettbewerbe für Reserve und Jugend.',
            'callback'=>'migrateRmdCompetitionStrength','files'=>array('install/migrations/202612090004_competition_strength.php'));
        $definitions[] = array('id'=>'202612080002','title'=>'Royal Matchday – Help Center & Support Desk 2.0',
            'description'=>'Erweitert das bestehende Ticketsystem um verifizierte Gastanfragen, geschützte Anhänge, Wissensdatenbank, Störungen und Ideen.',
            'callback'=>'migrateRmdHelpCenter','files'=>array('install/migrations/202612080002_help_center.php'));
        $definitions[] = array('id'=>'202612080001','title'=>'Royal Matchday – Community Cups',
            'description'=>'Verwaltet Turniere, Anmeldeplätze und veröffentlichte Ergebnisse.',
            'callback'=>'migrateRmdCommunityCups','files'=>array('install/migrations/202612080001_football_world_community_cups.php'));
        $definitions[] = array('id'=>'202612070002','title'=>'Royal Matchday – Football World Saisonarchiv',
            'description'=>'Archiviert Vereinsstände, Transfers und Saisonergebnisse. Interne Finanzstände bleiben geschützt.',
            'callback'=>'migrateRmdFootballWorldArchive','files'=>array('install/migrations/202612070002_football_world_archive.php'));
        $definitions[] = array('id'=>'202612070001','title'=>'Royal Matchday – Ligareputation',
            'description'=>'Versionierte Gewichtungen und unveränderliche saisonbezogene Wertungen.',
            'callback'=>'migrateRmdLeagueReputation','files'=>array('install/migrations/202612070001_league_reputation.php'));
        $definitions[] = array('id'=>'202612050003','title'=>'Royal Matchday – Transferfinanzen über mehrere Saisons',
            'description'=>'Kennzeichnet bereits bezahlte Ratenrestbeträge und sichert Verträge für Kaufpflichten.',
            'callback'=>'migrateRmdNegotiationFinance','files'=>array('install/migrations/202612050003_negotiation_finance.php'));
        $definitions[] = array('id'=>'202612050002','title'=>'Royal Matchday – Character Studio',
            'description'=>'Speichert wiederverwendbare Charakterkonfigurationen von Managern und Spielern.',
            'callback'=>'migrateRmdNegotiationStudio','files'=>array('install/migrations/202612050002_negotiation_studio.php'));
        $definitions[] = array('id'=>'202612050001','title'=>'Royal Matchday – Transferverhandlungsarchiv',
            'description'=>'Erhält die Transferangebote und ihre Dokumentreferenzen nach der Abwicklung.',
            'callback'=>'migrateRmdNegotiationArchive','files'=>array('install/migrations/202612050001_negotiation_archive.php'));
        $definitions[] = array('id'=>'202612030004','title'=>'Royal Matchday – Vereinsbörse 2.0',
            'description'=>'Protokolliert Kapitalmaßnahmen mit eindeutigen Buchungsreferenzen und sichert verarbeitete Börsenspiele.',
            'callback'=>'migrateRmdStockMarket','files'=>array('install/migrations/202612030004_stockmarket.php'));
        $definitions[] = array('id'=>'202612030003','title'=>'fmTV – Wiederverwendbare Award-Fotos',
            'description'=>'Richtet eine separate Ablage für Award-Porträts von Spielern ein.',
            'callback'=>'migrateFmtvAwardPortraits','files'=>array('install/migrations/202612030003_fmtv_award_portraits.php'));
        $definitions[] = array('id'=>'202612030002','title'=>'Royal Matchday – Award-Bewertung je Saison',
            'description'=>'Friert den Award-Katalog, Positionsmatrizen und Liga-Koeffizienten pro Saison ein.',
            'callback'=>'migrateRmdAwardRatingPolicy','files'=>array('install/migrations/202612030002_award_rating_policy.php'));
        $definitions[] = array('id'=>'202611280002','title'=>'Nachrichtenzentrale – Entwürfe, Moderation und Rundnachrichten',
            'description'=>'Persönliche Entwürfe und Sperren, Meldungen, Zustellung und Aufbewahrung.',
            'callback'=>'migrateMailboxOperations','files'=>array('install/migrations/202611280002_mailbox_operations.php'));
        $definitions[] = array('id'=>'202611280003','title'=>'Nachrichtenzentrale – Status von Stadionangeboten',
            'description'=>'Erhält Annahme oder Ablehnung eines Stadionangebots als Referenz für historische Nachrichten.',
            'callback'=>'migrateMailboxCards','files'=>array('install/migrations/202611280003_mailbox_cards.php'));
        $definitions[] = array('id'=>'202611280004','title'=>'Beitragseditor – lokale Videos',
            'description'=>'Speichert lokale MP4- und WebM-Clips für Beiträge.',
            'callback'=>'migratePublicWebsiteVideo','files'=>array('install/migrations/202611280004_public_website_video.php'));
        $definitions[] = array('id'=>'202611280005','title'=>'Vereinsbeziehungen und Fankultur',
            'description'=>'Ergänzt bestehende Partnerschaften, Rivalitäten und Fanclubs um Entwicklung und Historie.',
            'callback'=>'migrateClubCulture','files'=>array('install/migrations/202611280005_club_culture.php'));
        $definitions[] = array('id'=>'202611280007','title'=>'Royal Matchday – Dashboard und Spotlight',
            'callback'=>'migrateRmdDashboard','files'=>array('install/migrations/202611280007_rmd_dashboard.php'));
        $definitions[] = array('id'=>'202611280006','title'=>'Automatisch erzeugte Fanclubnamen kürzen',
            'description'=>'Ersetzt das alte Namensmuster bei automatisch erzeugten Fanclubs.',
            'callback'=>'migrateFanclubNames','files'=>array('install/migrations/202611280006_fanclub_names.php'));
        $definitions[] = array('id'=>'202611280001','title'=>'Nachrichtenzentrale – Postfachorganisation',
            'description'=>'Ordner, Markierungen und Anheften bestehender Nachrichten.',
            'callback'=>'migrateMailbox','files'=>array('install/migrations/202611280001_mailbox.php'));
        $definitions[] = array('id'=>'202611270003','title'=>'fmTV 2.0 – Studio und Medienprofile',
            'description'=>'Wettbewerbsprofile und unveränderliche Medienprofile für neue Sendungen und Re-Live.',
            'callback'=>'migrateFmtvMedia','files'=>array('install/migrations/202611270003_fmtv_media.php'));
        $definitions[] = array('id'=>'202611270002','title'=>'fmTV Live-Pokalauslosungen',
            'description'=>'Sendungen, private Spielplanentwürfe, Ereignisprotokoll und Teststudio.',
            'callback'=>'migrateFmtv','files'=>array('install/migrations/202611270002_fmtv.php'));
        $definitions[] = array('id'=>'202611270001','title'=>'Erweiterung der Vereinsmanagement-Systeme',
            'description'=>'Ergänzt Karrierehistorie, Vereinsereignisse, Genehmigungen, Büro und Vorstandsziele.',
            'callback'=>'migrateClubManagement','files'=>array('install/migrations/202611270001_club_management.php'));
        $definitions[] = array('id'=>'202611260011','title'=>'Fan-Zentrale 2.0',
            'description'=>'Ergänzt Fanaktionen, Fanbindung, Fanclub-Netzwerk und Saisonstatistiken ohne Ersatz vorhandener Fandaten.',
            'callback'=>'migrateFanCenter','files'=>array('install/migrations/202611260011_fan_center.php'));
        $definitions[] = array('id'=>'202611260010','title'=>'Vereinseigene Fanshop-Bilder',
            'description'=>'Speichert Produkt- und Titelbilder getrennt pro Verein.',
            'callback'=>'migrateFanshopMedia','files'=>array('install/migrations/202611260010_fanshop_media.php'));
        $definitions[] = array('id'=>'202611260009','title'=>'Fanshop & Merchandising 2.0',
            'description'=>'Erweitert Sortiment, Lagerbewertung, Verkaufshistorie und Merchandising-Einstellungen.',
            'callback'=>'migrateMerchandising','files'=>array('install/migrations/202611260009_merchandising.php'));
        $definitions[] = array('id'=>'202611260008','title'=>'Sponsoringzentrale 2.0',
            'description'=>'Ergänzt Unternehmensprofile, Exklusivität und vorgemerkte Saisonverlängerungen.',
            'callback'=>'migrateSponsorCenter','files'=>array('install/migrations/202611260008_sponsor_center.php'));
        $definitions[] = array('id'=>'202611260007','title'=>'Mitarbeiterprofile und neue Positionen',
            'description'=>'Ergänzt drei Positionen, individuelle Profile und die saisonale Karrierehistorie.',
            'callback'=>'migrateStaffProfiles','files'=>array('install/migrations/202611260007_staff_profiles.php'));
        $definitions[] = array('id'=>'202611260006','title'=>'Mitarbeiterzentrale 2.0',
            'description'=>'Erweitert den Mitarbeiterbestand um Rollen, saisonbezogene Angebote, Aufgaben und Berichte.',
            'callback'=>'migrateStaffCenter','files'=>array('install/migrations/202611260006_staff_center.php'));
        $definitions[] = array('id'=>'202611260005','title'=>'Öffentliche Website: FAQ ergänzen',
            'description'=>'Fügt elf Fragen und Antworten hinzu. Bereits gespeicherte Einträge bleiben erhalten.',
            'callback'=>'migratePublicWebsiteFaq','files'=>array('install/migrations/202611260005_public_website_faq.php'));
        $definitions[] = array('id'=>'202611260004','title'=>'Öffentliche Website und Loginportal 2.0',
            'description'=>'Ergänzt Artikelrevisionen, die Interessentenliste, Registrierungsmodi und den Veröffentlichungsjob.',
            'callback'=>'migratePublicWebsitePortal','files'=>array('install/migrations/202611260004_public_website_portal.php'));
        $definitions[] = array('id'=>'202611290001','title'=>'TV-Broadcast Liveticker-Erweiterung (348 Szenen)',
            'description'=>'Importiert 348 kuratierte High-Drama TV-Broadcast Szenen aus 120 Video-Highlights in die spiel_text-Tabelle.',
            'callback'=>'migrateBroadcastTickerScenes','files'=>array('install/migrations/202611290001_broadcast_ticker_scenes_expansion.php'));
        $definitions[] = array('id'=>'202611260003','title'=>'Öffentliche Website und Entwicklertagebuch',
            'description'=>'Erstellt die redaktionelle Website-Verwaltung mit Beiträgen, Einstellungen und Medienbibliothek.',
            'callback'=>'migratePublicWebsite','files'=>array('install/migrations/202611260003_public_website.php'));
        $definitions[] = array('id'=>'202611260002','title'=>'Ticketzentrale 2.1: Dauerkarten',
            'description'=>'Speichert Saisonangebote, Verlängerungen, bestätigte Dauerkartenverkäufe und Zusatzleistungen.',
            'callback'=>'migrateSeasonTickets','files'=>array('install/migrations/202611260002_season_tickets.php'));
        $definitions[] = array('id'=>'202611260001','title'=>'Vereinsgelände: 46 Einrichtungen, Betrieb und Balancing',
            'description'=>'Ergänzt fünf reguläre Ausbaustufen, Betriebsregeln, Synergien und erfasste Nutzung. Bewahrt bestehende Gebäude und Aufträge.',
            'callback'=>'migrateCampusFacilities','files'=>array('install/migrations/202611260001_campus_facilities.php'));
        $definitions[] = array('id'=>'202611250004','title'=>'Vereinsgelände 3.0',
            'description'=>'Ergänzt Standorte, Bilder, Gebäudekatalog, Projekthistorie und Saisonabrechnungen. Bestehende Bauaufträge und räumliche Daten bleiben gespeichert.',
            'callback'=>'migrateCampusCenter','files'=>array('install/migrations/202611250004_campus_center.php'));
        $definitions[] = array('id'=>'202611250003','title'=>'Stadionzentrale 2.0',
            'description'=>'Speichert Stadionbeschriftungen, individuelle Bilder und die Zuordnung vorhandener Plätze zu Stadionblöcken.',
            'callback'=>'migrateStadiumCenter','files'=>array('install/migrations/202611250003_stadium_center.php'));
        $definitions[] = array('id'=>'202611250002','title'=>'Ticketing-Zentrale 2.0',
            'description'=>'Speichert individuelle Spielpreise, freiwillige Preisstrategien und die tatsächlich abgerechneten Platzkategorien je Heimspiel.',
            'callback'=>'migrateTicketingCenter','files'=>array('install/migrations/202611250002_ticketing_center.php'));
        $definitions[] = array('id'=>'202611250001','title'=>'Finanzzentrale 2.0: Kredithistorie und Spieltagsfortschritt',
            'description'=>'Erhält abgeschlossene Verträge, erzwingt einen aktiven Kredit je Verein und speichert bereits verarbeitete Spieltage.',
            'callback'=>'migrateFinanceCenterCredit','files'=>array('install/migrations/202611250001_finance_center_credit.php'));
        $definitions[] = array('id'=>'202611200001','title'=>'Managerbüro 2.1: Headerbild und Bildfokus',
            'description'=>'Ergänzt drei Spalten in der vorhandenen Büro-Ticketkonfiguration.',
            'callback'=>'migrateOfficeVisual','files'=>array('classes/services/OfficeVisualService.class.php'));
        $definitions[] = array('id'=>'202611180002','title'=>'Managerbüro 2.0: individuelle Stadiontickets',
            'description'=>'Ergänzt ausschließlich die Ticketkonfiguration je Verein; erhält Stadionbilder und bestehende fmPad-Notizen/Aufgaben. Rückfall: Ticketkonfiguration und neue Uploads sichern, nur die neue office_ticket_design-Tabelle entfernen.',
            'callback'=>'migrateOfficeWorkspace','files'=>array('classes/services/OfficeTicketDesignService.class.php','install/migrations/202611180002_office_ticket_design.sql'));
        $definitions[] = array('id'=>'202611180001','title'=>'Taktikzentrale 2.0: Schema- und Transaktionsprüfung',
            'description'=>'Exakte Spaltenprüfung und Live-Änderungsprotokoll; erhält bestehende Taktikdaten.',
            'callback'=>'migrateTacticsV2Quality','files'=>array('install/migrations/202611180001_tactics_v2_quality.php'));
        $definitions[] = array('id'=>'202611170002','title'=>'Taktikzentrale 2.0: Rollen, Anweisungen und Matchpläne',
            'description'=>'Versionierte Taktikdokumente pro Aufstellung und Spielseite. Bestehende Aufstellungen behalten ihre Bedeutung.',
            'callback'=>'migrateTacticsV2','files'=>array('install/migrations/202611170002_tactics_v2.php'));
        $definitions[] = array('id'=>'202611170001','title'=>'Live-Spielerstatistik: sichtbare Zwischenstände',
            'description'=>'Speichert Zwischenstände für Einsatzzeit, Leistung und Fitness der räumlichen Match-Engine.',
            'callback'=>'migrateLivePlayerSnapshots','files'=>array('install/migrations/202611170001_live_player_snapshots.php'));
        $definitions[]=array('id'=>'202611110003','title'=>'Architektur-Recherche 1.1: manuelle Referenzpflege','description'=>'Separate Kategorien, bevorzugte Vorlagen und ausgeblendete Treffer. Bestehende Gelände und Profile bleiben erhalten.','callback'=>'migrateClubGroundResearchQuality','files'=>array('classes/services/ClubGroundResearchMigration202611110003.class.php'));
        $definitions[]=array('id'=>'202611110002','title'=>'Vereinsgelände: Architektur & Referenzrecherche','description'=>'Getrennte reale Standortrecherche, Commons-Nachweise, Einzelgebäudeprofile und administrative Freigaben. Keine Veröffentlichung.','callback'=>'migrateClubGroundResearch','files'=>array('classes/services/ClubGroundResearchMigration202611110002.class.php'));
        $definitions[]=array('id'=>'202611110001','title'=>'Vereinsgelände: automatische Startstufen','description'=>'Installiert die Marktwertgrenzen und erhält vorhandene Adminwerte.','callback'=>'migrateClubGroundAutomaticLevels','files'=>array('install/migrations/202611110001_club_ground_automatic.sql'));
        $definitions[]=array('id'=>'202611100004','title'=>'Vereinsgelände: Regionaler OSM-Pool','description'=>'Speichert Abdeckungen, Geometrien und Regionalimport-Aufträge.','callback'=>'migrateClubGroundRegional','files'=>array('classes/services/ClubGroundRegionalMigration202611100004.class.php'));
        $definitions[]=array('id'=>'202611100003','title'=>'Vereinsgelände 3.0: dauerhafte Importteile','description'=>'Erhält heruntergeladene OSM-Teile unabhängig vom Cache.','callback'=>'migrateClubGround30','files'=>array('classes/services/ClubGroundMigration202611100003.class.php'));
        $definitions[]=array('id'=>'202611100002','title'=>'Vereinsgelände: Ein-Klick-Generator 2.0',
          'description'=>'Automatische Zwei-Ansichten-Aufträge, Quellenzuordnungen und persistente Overpass-Ausweichversuche. Bestehende Entwürfe bleiben erhalten.',
          'callback'=>'migrateClubGroundAuto','files'=>array('classes/services/ClubGroundAutoMigration202611100002.class.php'));
        $definitions[] = array('id'=>'202612200001','title'=>'Forum 2.0 – Wettbewerbsstruktur und Teamkanäle',
            'description'=>'Ergänzt native Forumkategorien, Wettbewerbsforen sowie geschützte TeamCenter-Bereiche.',
            'callback'=>'migrateRmdForumStructure','files'=>array('install/migrations/202612200001_forum_structure.php'));
        $definitions[] = array('id'=>'202612200002','title'=>'Spieltagsberichte – Fristen und Teamaufgaben',
            'description'=>'Erweitert das Veröffentlichungsprotokoll um TeamCenter-, Chat- und Fristeninformationen.',
            'callback'=>'migrateRmdMatchdayTasks','files'=>array('install/migrations/202612200002_matchday_tasks.php'));
        $definitions[] = array('id'=>'202612200003','title'=>'Forum – Wettbewerbsstruktur und Auslosungen',
            'description'=>'Ordnet bestehende Wettbewerbsforen neu und protokolliert offiziell freigegebene Auslosungen.',
            'callback'=>'migrateRmdForumCompetitions','files'=>array('install/migrations/202612200003_forum_competitions.php'));
        $definitions[] = array('id'=>'202612200004','title'=>'U19 – Zweite Staffel für die Schweiz und die Türkei',
            'description'=>'Ergänzt zwei nationale U19-Staffeln mit je 18 Plätzen und erhält vorhandene Ligazuordnungen.',
            'callback'=>'migrateRmdSecondYouthDivisions','files'=>array('install/migrations/202612200004_second_youth_divisions.php'));
        $definitions[] = array('id'=>'202612210001','title'=>'Spielübersicht – Simulationsfehler und Ligagrößen',
            'description'=>'Spielbezogene Fehlerdiagnose, Datumsindizes und zwanzig Soll-Plätze für Championship und Segunda División.',
            'callback'=>'migrateRmdAdminMatchOverview','files'=>array('install/migrations/202612210001_admin_match_overview.php'));
        $definitions[] = array('id'=>'202612210002','title'=>'Testwelt – Sollgrößen und Teilnehmerbereinigung',
            'description'=>'Entfernt überschüssige Vereinszuordnungen in einer freigegebenen Testwelt und gleicht die englischen und spanischen Jugendstaffeln ab.',
            'callback'=>'migrateRmdTestLeagueCleanup','files'=>array('install/migrations/202612210002_test_league_cleanup.php'));
        $definitions[] = array('id'=>'202612210003','title'=>'Gemeinsamer Saisonkalender',
            'description'=>'Speichert die verbindlichen Liga-, Pokal- und internationalen Termin-Slots je Saisonzyklus.',
            'callback'=>'migrateRmdSharedSeasonCalendar','files'=>array('install/migrations/202612210003_shared_season_calendar.php'));
        $definitions[] = array('id'=>'202612210004','title'=>'Test Season Center – Echtzeit-Probebetrieb',
            'description'=>'Ergänzt den gespeicherten Testlauf um den Zeitpunkt der Umstellung auf Echtzeit.',
            'callback'=>'migrateRmdRealtimeTestSeason','files'=>array('install/migrations/202612210004_realtime_test_season.php'));
        $definitions[] = array('id'=>'202612190003','title'=>'Royal Football Index – Vergleich, Beobachtungen und Historienpflege',
            'description'=>'Persistiert private Beobachtungen und protokolliert redaktionelle Änderungen an der Vereinschronik.',
            'callback'=>'migrateRfiTools','files'=>array('install/migrations/202612190003_rfi_tools.php'));
        $definitions[] = array('id'=>'202612190002','title'=>'Royal Football Index – Vereins- und Spielerchronik',
            'description'=>'Erweitert das bestehende Saisonarchiv um historische Profikader und dokumentierte Ligabewegungen.',
            'callback'=>'migrateRfiHistory','files'=>array('install/migrations/202612190002_rfi_history.php'));
        $definitions[] = array('id'=>'202612190001','title'=>'Vereinsnews: Studio-Bestände übernehmen',
            'description'=>'Übernimmt bestehende Studio-Beiträge in die ursprüngliche Vereinsnews-Ansicht und bewahrt die Quelldokumente.',
            'callback'=>'migrateClubNewsRestore','files'=>array('install/migrations/202612190001_club_news_restore.php'));
        $definitions[] = array('id'=>'202612180004','title'=>'Club Publishing Studio – Community und Statistik',
            'description'=>'Erweitert Vereinsnews um versionierte Dokumente, Vereinsdesigns und geplante Veröffentlichungen.',
            'callback'=>'migrateClubPublishingPlus','files'=>array('install/migrations/202612180004_club_publishing_plus.php'));
        $definitions[] = array('id'=>'202612180003','title'=>'Club Publishing Studio – Dokumente, Medien und Veröffentlichungen',
            'description'=>'Erweitert Vereinsnews um versionierte Dokumente, Vereinsdesigns und geplante Veröffentlichungen.',
            'callback'=>'migrateClubPublishingStudio','files'=>array('install/migrations/202612180003_club_publishing.php'));
        $definitions[] = array('id'=>'202612180002','title'=>'Royal Media – Internationale Redaktionen und Journalisten',
            'description'=>'Erweitert vorhandene Profile, legt den internationalen Startbestand und die redaktionelle Warteschlange an.',
            'callback'=>'migrateRoyalMediaNewsrooms','files'=>array('install/migrations/202612180002_royal_media_newsrooms.php'));
        $definitions[] = array('id'=>'202612180001','title'=>'Royal Media – Editorial Center Textbibliothek',
            'description'=>'Speichert individuell bearbeitete, importierte und deaktivierte Textbausteine.',
            'callback'=>'migrateRoyalMediaTextOverrides','files'=>array('install/migrations/202612180001_royal_media_text_overrides.php'));
        $definitions[] = array('id'=>'202612180005','title'=>'Royal Matchday – Modul- und Startseitenstandards',
            'description'=>'Ergänzt fehlende Standardwerte der Module und aktualisiert die frühere Standard-Reihenfolge der öffentlichen Startseite. Individuelle Einstellungen werden beibehalten.',
            'callback'=>'migrateRmdInstallationDefaults','files'=>array('install/migrations/202612180005_rmd_installation_defaults.php'));
        $definitions[] = array('id'=>'202612180006','title'=>'Royal Matchday – Ingame-Adminrang und Kontoverknüpfung',
            'description'=>'Speichert Adminränge für Spielkonten und einmalige Nachweise für die Verknüpfung mit AdminCenter-Konten.',
            'callback'=>'migrateRmdIngameAdmin','files'=>array('install/migrations/202612180006_rmd_ingame_admin.php'));
		usort($definitions, function ($left, $right) {
			return strcmp((string) $left['id'], (string) $right['id']);
		});
		foreach ($definitions as &$definition) {
			$definition['checksum'] = self::definitionChecksum($definition);
		}
		unset($definition);
		return $definitions;
	}

	public static function getReport(DbConnection $db) {
		self::ensureRepository($db);
		$rows = self::loadRows($db);
		$migrations = array();
		$summary = array('applied' => 0, 'pending' => 0, 'failed' => 0, 'running' => 0, 'drift' => 0);
		$currentVersion = '-';
		foreach (self::getDefinitions() as $definition) {
			$id = (string) $definition['id'];
			$row = isset($rows[$id]) ? $rows[$id] : null;
			$status = $row ? (string) $row['status'] : 'pending';
			$drift = $row && $status === 'applied' && !hash_equals((string) $definition['checksum'], (string) $row['checksum']);
			if (!isset($summary[$status])) {
				$status = 'pending';
			}
			$summary[$status]++;
			if ($drift) {
				$summary['drift']++;
			}
			if ($status === 'applied' && strcmp($id, $currentVersion === '-' ? '' : $currentVersion) > 0) {
				$currentVersion = $id;
			}
			$migrations[] = array_merge($definition, array(
				'status' => $status,
				'drift' => $drift,
				'batch_no' => $row ? (int) $row['batch_no'] : 0,
				'started_at' => $row ? (int) $row['started_at'] : 0,
				'finished_at' => $row ? (int) $row['finished_at'] : 0,
				'duration_ms' => $row ? (int) $row['duration_ms'] : 0,
				'applied_by' => $row ? (int) $row['applied_by'] : 0,
				'stored_checksum' => $row ? (string) $row['checksum'] : '',
				'last_error' => $row ? (string) $row['last_error'] : ''
			));
		}
		return array(
			'current_version' => $currentVersion,
			'summary' => $summary,
			'migrations' => $migrations,
			'inventory' => self::getSchemaInventory()
		);
	}

	public static function migrateNext(DbConnection $db, $adminId) {
		$report = self::getReport($db);
		foreach ($report['migrations'] as $migration) {
			if ($migration['status'] !== 'applied') {
				return self::executeMigration($db, $migration['id'], $adminId);
			}
		}
		return null;
	}

	public static function migrateAll(DbConnection $db, $adminId, $maxRuntimeSeconds = 0) {
		$results = array();
		$startedAt = microtime(true);
		$report = self::getReport($db);
		$currentById = array();
		foreach ($report['migrations'] as $migration) {
			$currentById[(string) $migration['id']] = $migration;
		}
		foreach (self::getDefinitions() as $definition) {
			if ((int) $maxRuntimeSeconds > 0
					&& (microtime(true) - $startedAt) >= (int) $maxRuntimeSeconds) {
				$results[] = array('id' => $definition['id'], 'status' => 'deferred', 'duration_ms' => 0);
				break;
			}
			$current = isset($currentById[$definition['id']]) ? $currentById[$definition['id']] : null;
			if ($current && $current['status'] === 'applied') {
				continue;
			}
			$result = self::executeDefinition($db, $definition, $adminId, false);
			$results[] = $result;
			$currentById[$definition['id']] = array(
				'id' => $definition['id'],
				'status' => isset($result['status']) ? $result['status'] : 'applied',
				'drift' => false
			);
		}
		return $results;
	}

	/**
	 * Re-runs applied migrations whose current definition has a different checksum.
	 * executeMigration(..., true) intentionally refreshes the stored checksum only
	 * after the complete callback succeeds.
	 */
	public static function migrateChanged(DbConnection $db, $adminId) {
		$results = array();
		$report = self::getReport($db);
		foreach ($report['migrations'] as $migration) {
			if (empty($migration['drift'])) continue;
			$results[] = self::executeMigration($db, (string) $migration['id'], $adminId, true);
		}
		return $results;
	}

	public static function migrateFreshInstallBootstrap(DbConnection $db, $adminId) {
		$ids = array(
			self::BACKGROUND_LEAGUES_PHASE1_MIGRATION,
			self::BACKGROUND_LEAGUES_PHASE2_MIGRATION,
			self::BACKGROUND_COMPETITION_ACCESS_MIGRATION,
			self::SEASON_CYCLES_INT_SETTINGS_MIGRATION,
			self::SEASON_CYCLE_EMPTY_REPAIR_MIGRATION,
			self::FTG_WORLD_DATA_PACK_MIGRATION,
			self::FTG_AWARD_ASSET_REPAIR_MIGRATION,
			self::GENERATOR_PERMISSIONS_INTCOMP_REPAIR_MIGRATION,
			self::CENTRAL_EUROPE_BACKGROUND_LEAGUES_MIGRATION,
			self::SCOUTING_RESERVE_LEAGUE_ACCESS_MIGRATION
		);
		$results = array();
		$report = self::getReport($db);
		$currentById = array();
		foreach ($report['migrations'] as $migration) {
			$currentById[(string) $migration['id']] = $migration;
		}
		foreach ($ids as $id) {
			$current = isset($currentById[$id]) ? $currentById[$id] : null;
			if ($current && $current['status'] === 'applied') {
				continue;
			}
			$results[] = self::executeMigration($db, $id, $adminId);
		}
		return $results;
	}

	public static function executeMigration(DbConnection $db, $migrationId, $adminId, $force = false) {
		self::ensureRepository($db);
		$definition = self::findDefinition($migrationId);
		if (!$definition) {
			throw new InvalidArgumentException('Unbekannte Migration: ' . (string) $migrationId);
		}
		return self::executeDefinition($db, $definition, $adminId, $force);
	}

	private static function executeDefinition(DbConnection $db, array $definition, $adminId, bool $force) {
		$migrationId = $definition['id'];
		if (!$force && self::isMigrationApplied($db, $migrationId)) {
			return array('id' => $definition['id'], 'status' => 'skipped', 'duration_ms' => 0);
		}
		if (!self::acquireLock($db)) {
			throw new RuntimeException('Eine andere Datenbankmigration läuft bereits.');
		}
		$startedAt = time();
		$startedMicro = microtime(true);
		$batch = self::nextBatchNumber($db);
		self::storeRunning($db, $definition, $batch, $startedAt, (int) $adminId);
		self::$_migrationRunning = true;
		try {
			$callback = (string) $definition['callback'];
			if (!is_callable(array(__CLASS__, $callback))) {
				throw new RuntimeException('Migrationsroutine fehlt: ' . $callback);
			}
			call_user_func(array(__CLASS__, $callback), $db);
			$duration = max(0, (int) round((microtime(true) - $startedMicro) * 1000));
			self::storeApplied($db, $definition, $duration);
			self::recordAudit($db, $adminId, 'database_migration.applied', 'migration', $definition['id'], 'Migration erfolgreich angewendet: ' . $definition['title'], array('duration_ms' => $duration), 'warn');
			self::$_runtimeSchemaReady = array();
			return array('id' => $definition['id'], 'status' => 'applied', 'duration_ms' => $duration);
		} catch (Throwable $e) {
			$duration = max(0, (int) round((microtime(true) - $startedMicro) * 1000));
			self::storeFailed($db, $definition, $duration, $e);
			self::recordAudit($db, $adminId, 'database_migration.failed', 'migration', $definition['id'], 'Migration fehlgeschlagen: ' . $definition['title'], array('duration_ms' => $duration, 'error' => $e->getMessage()), 'critical');
			throw $e;
		} finally {
			self::$_migrationRunning = false;
			self::releaseLock($db);
		}
	}

	/**
	 * Runtime compatibility guard used by migrated services.
	 *
	 * Before the baseline was applied the old self-healing behavior remains
	 * available. Afterwards the method performs read-only work only.
	 */
	public static function shouldSkipLegacyRuntimeSchema(DbConnection $db) {
		if (self::$_migrationRunning) {
			return false;
		}
		$key = is_object($db->connection) ? spl_object_hash($db->connection) : 'default';
		if (array_key_exists($key, self::$_runtimeSchemaReady)) {
			return self::$_runtimeSchemaReady[$key];
		}
		$table = $db->connection->real_escape_string(self::TABLE);
		$result = @$db->connection->query("SHOW TABLES LIKE '" . $table . "'");
		$exists = $result && (int) $result->num_rows > 0;
		if ($result) {
			$result->free();
		}
		if (!$exists) {
			self::$_runtimeSchemaReady[$key] = false;
			return false;
		}
		$id = $db->connection->real_escape_string(self::RUNTIME_SCHEMA_MIGRATION);
		$result = @$db->connection->query(
			"SELECT migration_id FROM `" . self::TABLE . "` WHERE migration_id='" . $id . "' AND status='applied' LIMIT 1"
		);
		$ready = $result && (int) $result->num_rows > 0;
		if ($result) {
			$result->free();
		}
		self::$_runtimeSchemaReady[$key] = $ready;
		return $ready;
	}

	/**
	 * Verbindliche Schranke für alle alten Schema-Helfer.
	 * Während einer Migration bleibt DDL erlaubt. Nach 202607280017 liefern
	 * ensureSchema/installSchema im normalen Betrieb nur noch zurück.
	 */
	public static function shouldBlockRuntimeDdl(DbConnection $db) {
        if (class_exists('SeasonTicketsService',false) && SeasonTicketsService::schemaIsReadOnly($db)) return true;
        if (class_exists('TrainingCenterService',false) && TrainingCenterService::inTransaction($db)) return true;
        if(class_exists('TacticsV2Transaction',false) && method_exists('TacticsV2Transaction', 'isActive') && TacticsV2Transaction::isActive($db))return true;
		if (self::$_migrationRunning) {
			return false;
		}
		$key = 'strict:' . (is_object($db->connection) ? spl_object_hash($db->connection) : 'default');
		if (array_key_exists($key, self::$_runtimeSchemaReady)) {
			return self::$_runtimeSchemaReady[$key];
		}
		// A fresh installation does not have the migration ledger yet. Querying
		// it directly can throw under MYSQLI_REPORT_STRICT before the migration
		// page gets a chance to call ensureRepository().
		$table = $db->connection->real_escape_string(self::TABLE);
		$tableResult = @$db->connection->query("SHOW TABLES LIKE '" . $table . "'");
		$tableExists = $tableResult && (int) $tableResult->num_rows > 0;
		if ($tableResult) $tableResult->free();
		if (!$tableExists) {
			self::$_runtimeSchemaReady[$key] = false;
			return false;
		}
		$id = $db->connection->real_escape_string(self::STRICT_MIGRATION_ONLY_SCHEMA_MIGRATION);
		$result = @$db->connection->query(
			"SELECT migration_id FROM `" . self::TABLE . "` "
			. "WHERE migration_id='" . $id . "' AND status='applied' LIMIT 1"
		);
		$blocked = $result && (int) $result->num_rows > 0;
		if ($result) {
			$result->free();
		}
		self::$_runtimeSchemaReady[$key] = $blocked;
		return $blocked;
	}

	/**
	 * Read-only check for a single completed migration. Services use this only
	 * to retire their old compatibility DDL after the matching migration ran.
	 */
	public static function isMigrationApplied(DbConnection $db, $migrationId) {
		$table = $db->connection->real_escape_string(self::TABLE);
		$result = @$db->connection->query("SHOW TABLES LIKE '" . $table . "'");
		$exists = $result && (int) $result->num_rows > 0;
		if ($result) $result->free();
		if (!$exists) return false;
		$id = $db->connection->real_escape_string((string) $migrationId);
		$result = @$db->connection->query(
			"SELECT migration_id FROM `" . self::TABLE . "` WHERE migration_id='" . $id . "' AND status='applied' LIMIT 1"
		);
		$applied = $result && (int) $result->num_rows > 0;
		if ($result) $result->free();
		return $applied;
	}

	private static function migrateRuntimeSchemas(DbConnection $db) {
		$services = array(
			array('StadiumSponsoringDataService', 'classes/services/StadiumSponsoringDataService.class.php', 'ensureSchema'),
			array('CreditDataService', 'classes/services/CreditDataService.class.php', 'ensureSchema'),
			array('PlayerTalksDataService', 'classes/services/PlayerTalksDataService.class.php', 'ensureSchema'),
			array('TeamTrainingBoostDataService', 'classes/services/TeamTrainingBoostDataService.class.php', 'ensureSchema'),
			array('FanForumService', 'classes/services/FanForumService.class.php', 'ensureSchema'),
			array('FinanceCategoriesDataService', 'classes/services/FinanceCategoriesDataService.class.php', 'ensureSchema'),
			array('PlayerReputationService', 'classes/services/PlayerReputationService.class.php', 'ensureSchema'),
			array('TeamEffectsDataService', 'classes/services/TeamEffectsDataService.class.php', 'ensureSchema'),
			array('MentorSquadService', 'classes/services/MentorSquadService.class.php', 'ensureSchema'),
			array('YouthScoutingMissionService', 'classes/services/YouthScoutingMissionService.class.php', 'ensureSchema'),
			array('PremiumPaymentConverter', 'classes/converters/PremiumPaymentConverter.class.php', 'ensureSchema'),
			array('LeagueNewsDataService', 'classes/services/LeagueNewsDataService.class.php', 'ensureSchema'),
			array('LeagueCentralNewsService', 'classes/services/LeagueCentralNewsService.class.php', 'ensureSchema'),
			array('CompetitionAutoNewsService', 'classes/services/CompetitionAutoNewsService.class.php', 'ensureSchema'),
			array('DomainEventOutboxService', 'classes/services/DomainEventOutboxService.class.php', 'ensureSchema')
		);
		// The legacy routines deliberately use @query for already-existing
		// columns/indexes. PHP 8 mysqli strict mode turns these expected no-ops
		// into exceptions, so disable only that driver mode for this bounded
		// compatibility migration and restore it immediately afterwards.
		$driver = new mysqli_driver();
		$previousReportMode = $driver->report_mode;
		mysqli_report(MYSQLI_REPORT_OFF);
		try {
			foreach ($services as $service) {
				self::loadClass($service[0], $service[1]);
				if (!is_callable(array($service[0], $service[2]))) {
					throw new RuntimeException('Schema-Routine nicht verfügbar: ' . $service[0] . '::' . $service[2]);
				}
				call_user_func(array($service[0], $service[2]), $db);
			}
		} finally {
			mysqli_report($previousReportMode);
		}
		self::verifyTables($db, array(
			'stadium_sponsor', 'credit_bank', 'credit_contract', 'player_talk',
			'team_training_boost_state', 'fanforum_category', 'fanforum_thread',
			'fanforum_post', 'cfm_player_reputation', 'cfm_team_effects',
			'cfm_team_mentor', 'youth_scout_mission', 'league_news',
			'league_system_news', 'competition_auto_news_cfg',
			'core_domain_event', 'core_domain_event_handler'
		));
		self::verifyColumns($db, array(
			array('konto', 'finance_category'),
			array('konto', 'reference_player_id'),
			array('premiumpayment', 'note'),
			array('premiumpayment', 'verein_id')
		));
	}

	private static function migrateJobSchedulerSchema(DbConnection $db) {
		self::loadClass('JobSchedulerService', 'classes/services/JobSchedulerService.class.php');
		if (!class_exists('JobSchedulerService', false)) {
			throw new RuntimeException('JobSchedulerService konnte nicht geladen werden.');
		}
		JobSchedulerService::installSchema($db);
		self::verifyTables($db, array(
			JobSchedulerService::TABLE_STATE,
			JobSchedulerService::TABLE_RUN
		));
	}

	private static function migrateTransferRoomOfferTerms(DbConnection $db) {
		self::loadClass('TransferProcessService', 'classes/services/TransferProcessService.class.php');
		TransferProcessService::installSchema($db);
		$table = 'transferroom_suggestion';
		$escaped = $db->connection->real_escape_string($table);
		$result = @$db->connection->query("SHOW TABLES LIKE '" . $escaped . "'");
		$exists = $result && (int) $result->num_rows > 0;
		if ($result) $result->free();
		if (!$exists) {
			self::loadClass('AiTransferRoomService', 'classes/services/AiTransferRoomService.class.php');
			AiTransferRoomService::ensureSchema($db);
		}
		$result = @$db->connection->query("SHOW COLUMNS FROM `transferroom_suggestion` LIKE 'offer_terms_json'");
		$columnExists = $result && (int) $result->num_rows > 0;
		if ($result) $result->free();
		if (!$columnExists && !$db->connection->query("ALTER TABLE `transferroom_suggestion` ADD COLUMN `offer_terms_json` text NULL AFTER `asking_price`")) {
			throw new RuntimeException('TransferRoom-Konditionen konnten nicht ergänzt werden: ' . $db->connection->error);
		}
		self::verifyColumns($db, array(array('transferroom_suggestion', 'offer_terms_json')));
		self::verifyTables($db, array(TransferProcessService::TABLE, TransferProcessService::TABLE_HISTORY));
	}

	private static function migrateGameGuideSchema(DbConnection $db) {
		self::loadClass('GameGuideContentService', 'classes/services/GameGuideContentService.class.php');
		GameGuideContentService::installOverrideSchema($db);
		self::verifyTables($db, array(GameGuideContentService::OVERRIDE_TABLE));
	}

	private static function migrateCampusConstructionSchema(DbConnection $db) {
		$columns = array(
			'construction_started' => "int(11) unsigned NOT NULL DEFAULT 0 AFTER `construction_deadline`",
			'completion_notified' => "tinyint(1) NOT NULL DEFAULT 0 AFTER `construction_started`"
		);
		foreach ($columns as $name => $definition) {
			$result = @$db->connection->query("SHOW COLUMNS FROM `buildings_of_team` LIKE '" . $name . "'");
			$exists = $result && (int) $result->num_rows > 0;
			if ($result) {
				$result->free();
			}
			if (!$exists && !$db->connection->query("ALTER TABLE `buildings_of_team` ADD COLUMN `" . $name . "` " . $definition)) {
				throw new RuntimeException('Campus-Bauspalte ' . $name . ' konnte nicht ergänzt werden: ' . $db->connection->error);
			}
		}
		$db->connection->query(
			"UPDATE `buildings_of_team` BT INNER JOIN `stadiumbuilding` B ON B.id = BT.building_id "
			. "SET BT.construction_started = GREATEST(0, BT.construction_deadline - (B.construction_time_days * 86400)) "
			. "WHERE BT.construction_started = 0"
		);
		// Legacy buildings already granted their one-off fan effect when ordered.
		// Mark completed rows as processed so the new completion job cannot
		// grant that effect a second time after migration.
		$db->connection->query(
			"UPDATE `buildings_of_team` SET `completion_notified` = 1 "
			. "WHERE `construction_deadline` <= " . (int) getNowAsTimestamp()
		);
		self::verifyColumns($db, array(
			array('buildings_of_team', 'construction_started'),
			array('buildings_of_team', 'completion_notified')
		));
	}

	private static function migrateFinanceLedgerSchema(DbConnection $db) {
		$columns = array(
			'finance_source_system' => "varchar(80) NULL DEFAULT NULL",
			'finance_reference_type' => "varchar(80) NULL DEFAULT NULL",
			'finance_reference_id' => "bigint(20) unsigned NULL DEFAULT NULL",
			'finance_season_id' => "int(10) unsigned NULL DEFAULT NULL",
			'finance_idempotency_key' => "varchar(190) NULL DEFAULT NULL"
		);
		foreach ($columns as $name => $definition) {
			$result = @$db->connection->query("SHOW COLUMNS FROM `konto` LIKE '" . $name . "'");
			$exists = $result && (int) $result->num_rows > 0;
			if ($result) $result->free();
			if (!$exists && !$db->connection->query("ALTER TABLE `konto` ADD COLUMN `" . $name . "` " . $definition)) {
				throw new RuntimeException('Finanzspalte ' . $name . ' konnte nicht ergänzt werden: ' . $db->connection->error);
			}
		}
		$index = @$db->connection->query("SHOW INDEX FROM `konto` WHERE Key_name='uniq_konto_idempotency'");
		$hasIndex = $index && (int) $index->num_rows > 0;
		if ($index) $index->free();
		if (!$hasIndex && !$db->connection->query("ALTER TABLE `konto` ADD UNIQUE KEY `uniq_konto_idempotency` (`finance_idempotency_key`)")) {
			throw new RuntimeException('Eindeutiger Buchungsschlüssel konnte nicht angelegt werden: ' . $db->connection->error);
		}
		if (!$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `core_season_deletion_log` (
				`id` int(10) unsigned NOT NULL AUTO_INCREMENT,
				`season_id` int(10) unsigned NOT NULL,
				`season_name` varchar(190) NOT NULL DEFAULT '',
				`league_id` int(10) unsigned NOT NULL DEFAULT 0,
				`admin_id` int(10) unsigned NOT NULL DEFAULT 0,
				`deleted_rows` int(10) unsigned NOT NULL DEFAULT 0,
				`reversed_finance_amount` bigint(20) NOT NULL DEFAULT 0,
				`details_json` mediumtext NULL,
				`deleted_at` int(10) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `idx_season_deletion_log_season` (`season_id`,`deleted_at`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
		)) {
			throw new RuntimeException('Saison-Löschprotokoll konnte nicht angelegt werden: ' . $db->connection->error);
		}
		self::verifyColumns($db, array(
			array('konto', 'finance_source_system'),
			array('konto', 'finance_reference_type'),
			array('konto', 'finance_reference_id'),
			array('konto', 'finance_season_id'),
			array('konto', 'finance_idempotency_key')
		));
		self::verifyTables($db, array('core_season_deletion_log'));
	}

	private static function migrateMediaPreferencesSchema(DbConnection $db) {
		self::loadClass('MediaPreferenceService', 'classes/services/MediaPreferenceService.class.php');
		MediaPreferenceService::installSchema($db);
		self::verifyTables($db, array(MediaPreferenceService::TABLE));
	}

	private static function migrateCompetitionPlanningSchema(DbConnection $db) {
		self::loadClass('CompetitionPlanningService', 'classes/services/CompetitionPlanningService.class.php');
		CompetitionPlanningService::installSchema($db);
		CompetitionPlanningService::syncRegistry($db);
		self::verifyTables($db, array(CompetitionPlanningService::TABLE));
	}

	private static function migrateStatisticsDatacenterSchema(DbConnection $db) {
		self::loadClass('StatisticsAggregationService', 'classes/services/StatisticsAggregationService.class.php');
		self::loadClass('HallOfFameService', 'classes/services/HallOfFameService.class.php');
		StatisticsAggregationService::installSchema($db);
		StatisticsAggregationService::rebuild($db);
		HallOfFameService::ensureSchema($db);
		HallOfFameService::repairGlobalAwardScopes($db);
		self::verifyTables($db, array(StatisticsAggregationService::TABLE));
	}

	private static function migrateImportGovernanceSchema(DbConnection $db) {
		self::loadClass('ImportGovernanceService', 'classes/services/ImportGovernanceService.class.php');
		ImportGovernanceService::installSchema($db);
		ImportGovernanceService::seedDefaultFieldOwnership($db);
		self::verifyTables($db, array(
			ImportGovernanceService::QUEUE_TABLE,
			ImportGovernanceService::QUEUE_ITEM_TABLE,
			ImportGovernanceService::MAPPING_TABLE,
			ImportGovernanceService::FIELD_TABLE
		));
	}

	private static function migrateAdminPanelSchema(DbConnection $db) {
		self::loadClass('AdminAuditLogService', 'classes/services/AdminAuditLogService.class.php');
		AdminAuditLogService::installSchema($db);
		self::verifyTables($db, array(AdminAuditLogService::TABLE));
	}

	private static function migrateFrontendStructureSchema(DbConnection $db) {
		self::loadClass('FrontendNavigationService', 'classes/services/FrontendNavigationService.class.php');
		FrontendNavigationService::ensureSchema($db);
		if (is_callable(array('FrontendNavigationService', 'ensureTaskStructureDefaults'))) {
			FrontendNavigationService::ensureTaskStructureDefaults($db, array());
		}

		self::loadClass('FanEcosystemService', 'classes/services/FanEcosystemService.class.php');
		if (class_exists('FanEcosystemService', false) && is_callable(array('FanEcosystemService', 'ensureSchema'))) {
			FanEcosystemService::ensureSchema($db);
		}
		self::loadClass('ClubRelationsService', 'classes/services/ClubRelationsService.class.php');
		if (class_exists('ClubRelationsService', false) && is_callable(array('ClubRelationsService', 'ensureSchema'))) {
			ClubRelationsService::ensureSchema($db);
		}

		self::verifyTables($db, array(
			FrontendNavigationService::T_NAV,
			'club_fan_profile',
			'club_fan_history',
			'faneco_rule',
			'club_relation',
			'fanclub'
		));
	}

	private static function migrateCodeQualitySchema(DbConnection $db) {
		self::loadClass('CodeQualityDiagnosticsService', 'classes/services/CodeQualityDiagnosticsService.class.php');
		CodeQualityDiagnosticsService::installSchema($db);
		self::verifyTables($db, array(CodeQualityDiagnosticsService::SNAPSHOT_TABLE));
		self::loadClass('CompetitionType', 'classes/constants/CompetitionType.class.php');
		self::loadClass('WorkflowStatus', 'classes/constants/WorkflowStatus.class.php');
		if (!class_exists('CompetitionType', false) || !class_exists('WorkflowStatus', false)) {
			throw new RuntimeException('Qualitätskonstanten konnten nicht geladen werden.');
		}
	}

	private static function migrateJobSchedulerGovernance(DbConnection $db) {
		self::loadClass('JobSchedulerService', 'classes/services/JobSchedulerService.class.php');
		JobSchedulerService::installSchema($db);
		$result = @$db->connection->query("SHOW COLUMNS FROM `" . JobSchedulerService::TABLE_STATE . "` LIKE 'policy_overridden'");
		$exists = $result && (int) $result->num_rows > 0;
		if ($result) $result->free();
		if (!$exists && !$db->connection->query(
			"ALTER TABLE `" . JobSchedulerService::TABLE_STATE . "` "
			. "ADD COLUMN `policy_overridden` tinyint(1) NOT NULL DEFAULT 0 AFTER `retry_delay_seconds`"
		)) {
			throw new RuntimeException('Scheduler-Richtlinienkennzeichen konnte nicht ergänzt werden: ' . $db->connection->error);
		}
		self::verifyTables($db, array(
			JobSchedulerService::TABLE_STATE,
			JobSchedulerService::TABLE_RUN,
			JobSchedulerService::TABLE_CONFIG
		));
		self::verifyColumns($db, array(
			array(JobSchedulerService::TABLE_STATE, 'policy_overridden')
		));
		JobSchedulerService::setSchedulerConfig($db, 'legacy_endpoint_mode', JobSchedulerService::LEGACY_MODE_COMPATIBILITY);
	}

	private static function migrateTransferOutboxAtomicity(DbConnection $db) {
		self::loadClass('DomainEventOutboxService', 'classes/services/DomainEventOutboxService.class.php');
		self::loadClass('TransferProcessService', 'classes/services/TransferProcessService.class.php');
		DomainEventOutboxService::ensureSchema($db, true);
		TransferProcessService::installSchema($db);
		self::verifyTables($db, array(
			DomainEventOutboxService::TABLE_EVENT,
			DomainEventOutboxService::TABLE_HANDLER,
			TransferProcessService::TABLE,
			TransferProcessService::TABLE_HISTORY
		));
		$transactionalTables = array(
			'transfer',
			'spieler',
			'konto',
			DomainEventOutboxService::TABLE_EVENT,
			DomainEventOutboxService::TABLE_HANDLER,
			TransferProcessService::TABLE,
			TransferProcessService::TABLE_HISTORY
		);
		foreach ($transactionalTables as $table) {
			$escaped = $db->connection->real_escape_string($table);
			$result = @$db->connection->query(
				"SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='" . $escaped . "' LIMIT 1"
			);
			$row = $result ? $result->fetch_array() : null;
			if ($result) {
				$result->free();
			}
			if (!$row) {
				throw new RuntimeException('Tabelle ' . $table . ' fehlt für atomare Transferabschlüsse.');
			}
			if (strtoupper((string) $row['ENGINE']) !== 'INNODB'
					&& !$db->connection->query("ALTER TABLE `" . $escaped . "` ENGINE=InnoDB")) {
				throw new RuntimeException('Tabelle ' . $table . ' konnte nicht auf InnoDB umgestellt werden: ' . $db->connection->error);
			}
		}
	}

	private static function migratePlayerDevelopmentPipeline(DbConnection $db) {
		self::loadClass(
			'PlayerDevelopmentPipelineService',
			'classes/services/PlayerDevelopmentPipelineService.class.php'
		);
		PlayerDevelopmentPipelineService::installSchema($db);
		self::verifyTables($db, array(PlayerDevelopmentPipelineService::TABLE_RUN));
		self::verifyColumns($db, array(
			array(PlayerDevelopmentPipelineService::TABLE_RUN, 'idempotency_key'),
			array(PlayerDevelopmentPipelineService::TABLE_RUN, 'evaluation_type'),
			array(PlayerDevelopmentPipelineService::TABLE_RUN, 'before_json'),
			array(PlayerDevelopmentPipelineService::TABLE_RUN, 'result_json')
		));
	}

	private static function migrateStrictMigrationOnlySchema(DbConnection $db) {
		self::loadClass(
			'RuntimeSchemaMigrationService',
			'classes/services/RuntimeSchemaMigrationService.class.php'
		);
		$executed = RuntimeSchemaMigrationService::migrateKnownSchemas($db);
		if (!count($executed)) {
			throw new RuntimeException('Es wurden keine bestehenden Schema-Installer übernommen.');
		}
		$report = RuntimeSchemaMigrationService::getGuardReport();
		if (count($report['unguarded'])) {
			throw new RuntimeException(
				'Produktive DDL-Dateien ohne Laufzeitsperre: '
				. implode(', ', array_slice($report['unguarded'], 0, 20))
			);
		}
		// These legacy presentation/audit helpers used to create their schema
		// only when their corresponding page was first opened. Install their
		// structures before the strict runtime-DDL barrier becomes active.
		$queries = array(
			"CREATE TABLE IF NOT EXISTS `player_strength_audit_review` (`player_id` int(10) unsigned NOT NULL,`reviewed_strength` tinyint(3) unsigned NOT NULL,`reviewed_at` int(10) unsigned NOT NULL DEFAULT 0,PRIMARY KEY (`player_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8",
			"CREATE TABLE IF NOT EXISTS `player_strength_audit_protection` (`normalized_name` varchar(160) NOT NULL,`reason` varchar(160) NOT NULL DEFAULT '',PRIMARY KEY (`normalized_name`)) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		foreach ($queries as $sql) {
			if (!$db->connection->query($sql)) throw new RuntimeException('Audit-Struktur konnte nicht migriert werden: ' . $db->connection->error);
		}
		self::addColumnIfMissing($db, 'news', 'category', "varchar(80) NOT NULL DEFAULT ''");
		self::addColumnIfMissing($db, 'news', 'header_image', "varchar(255) NOT NULL DEFAULT ''");
		self::addColumnIfMissing($db, 'news', 'forum_url', "varchar(255) NOT NULL DEFAULT ''");
		self::addColumnIfMissing($db, 'spieler', 'transfer_resale_lock_until', "int(11) NOT NULL DEFAULT 0");
		self::addIndexIfMissing($db, 'spieler', 'idx_spieler_resale_lock', '`transfer_resale_lock_until`');
	}

	private static function migrateCoreDomainEvents(DbConnection $db) {
		self::loadClass('DomainEventTypes', 'classes/services/DomainEventTypes.class.php');
		self::loadClass('DomainEventOutboxService', 'classes/services/DomainEventOutboxService.class.php');
		self::loadClass('CoreDomainEventPublisherService', 'classes/services/CoreDomainEventPublisherService.class.php');
		self::loadClass('CoreDomainEventHandlerService', 'classes/services/CoreDomainEventHandlerService.class.php');
		DomainEventOutboxService::ensureSchema($db, true);
		DomainEventOutboxService::assertSchemaInstalled($db);
		foreach (DomainEventTypes::coreEventTypes() as $eventType) {
			DomainEventTypes::assertSupported($eventType);
			if (!CoreDomainEventHandlerService::supports($eventType)) {
				throw new RuntimeException('Kernereignis ohne Dispatcher: ' . $eventType);
			}
		}
	}

	private static function migrateCoreDomainLayer(DbConnection $db) {
		$classes = array(
			'DomainEntity' => 'classes/domain/DomainEntity.class.php',
			'PlayerDomain' => 'classes/domain/PlayerDomain.class.php',
			'ClubDomain' => 'classes/domain/ClubDomain.class.php',
			'SquadDomain' => 'classes/domain/SquadDomain.class.php',
			'CompetitionDomain' => 'classes/domain/CompetitionDomain.class.php',
			'MatchDomain' => 'classes/domain/MatchDomain.class.php',
			'TransferDomain' => 'classes/domain/TransferDomain.class.php',
			'ContractDomain' => 'classes/domain/ContractDomain.class.php',
			'ManagerDomain' => 'classes/domain/ManagerDomain.class.php',
			'FinanceTransactionDomain' => 'classes/domain/FinanceTransactionDomain.class.php'
		);
		foreach ($classes as $class => $file) {
			self::loadClass($class, $file);
			if (!class_exists($class, false)) {
				throw new RuntimeException('Domänenklasse konnte nicht geladen werden: ' . $class);
			}
		}
		TransferDomain::assertState(TransferDomain::NEGOTIATION);
		CompetitionDomain::fromState(array(
			'competition_id' => 1,
			'type' => 'migration-check',
			'status' => CompetitionDomain::PLANNED
		));
		MatchDomain::scheduled(1, 1, 2);
		ContractDomain::forPlayer(1, 1, 1, 1);
		ManagerDomain::fromState(array('manager_id' => 1, 'active' => true));
	}

	private static function migrateProjectwideEvents(DbConnection $db) {
		self::loadClass('DomainEventTypes', 'classes/services/DomainEventTypes.class.php');
		self::loadClass('DomainEventOutboxService', 'classes/services/DomainEventOutboxService.class.php');
		self::loadClass('CoreDomainEventProjectionService', 'classes/services/CoreDomainEventProjectionService.class.php');
		self::loadClass('CoreDomainEventHandlerService', 'classes/services/CoreDomainEventHandlerService.class.php');
		DomainEventOutboxService::assertSchemaInstalled($db);
		$sql = "CREATE TABLE IF NOT EXISTS `" . CoreDomainEventProjectionService::TABLE . "` (
			`id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			`event_key` varchar(160) NOT NULL,
			`event_type` varchar(80) NOT NULL,
			`handler_key` varchar(100) NOT NULL,
			`payload_checksum` char(64) NOT NULL DEFAULT '',
			`processed_at` int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_core_event_projection` (`event_key`,`handler_key`),
			KEY `idx_core_event_projection_type` (`event_type`,`processed_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
		if (!@$db->connection->query($sql)) {
			throw new RuntimeException('Projektionsjournal konnte nicht erstellt werden: ' . $db->connection->error);
		}
		self::verifyTables($db, array(CoreDomainEventProjectionService::TABLE));
		foreach (DomainEventTypes::coreEventTypes() as $eventType) {
			if (!CoreDomainEventHandlerService::supports($eventType)
					|| count(CoreDomainEventHandlerService::getHandlerKeys($eventType, array())) < 2) {
				throw new RuntimeException('Ereignistyp ohne echte Projektion: ' . $eventType);
			}
		}
	}

	private static function migrateCentralTypeSystem(DbConnection $db) {
		$classes = array(
			'CompetitionType', 'WorkflowStatus', 'TransferStatus',
			'ContractStatus', 'PlayerSquadLevel', 'MatchStatus',
			'BuildingStatus', 'FinanceTransactionType',
			'ScoutingStatus', 'SeasonPhase',
		);
		foreach ($classes as $class) {
			self::loadClass($class, 'classes/constants/' . $class . '.class.php');
			if (!class_exists($class, false)) {
				throw new RuntimeException('Typklasse konnte nicht geladen werden: ' . $class);
			}
		}
		TransferStatus::assertValid(TransferStatus::NEGOTIATION);
		ContractStatus::assertValid(ContractStatus::ON_LOAN);
		PlayerSquadLevel::normalize(PlayerSquadLevel::PROFESSIONAL);
		MatchStatus::assertValid(MatchStatus::SCHEDULED);
		BuildingStatus::assertValid(BuildingStatus::RUNNING);
		FinanceTransactionType::assertValid(FinanceTransactionType::TRANSFER);
		ScoutingStatus::assertValid(ScoutingStatus::REPORT_READY);
		SeasonPhase::assertValid(SeasonPhase::PRESEASON);
	}

	private static function migrateErrorHandling(DbConnection $db) {
		self::loadClass('ErrorCategory', 'classes/constants/ErrorCategory.class.php');
		self::loadClass('ApplicationException', 'classes/ApplicationException.class.php');
		self::loadClass('BusinessRuleException', 'classes/BusinessRuleException.class.php');
		self::loadClass('ApplicationValidationException', 'classes/ApplicationValidationException.class.php');
		self::loadClass('InfrastructureException', 'classes/InfrastructureException.class.php');
		self::loadClass('SideEffectException', 'classes/SideEffectException.class.php');
		self::loadClass('ErrorHandlingService', 'classes/services/ErrorHandlingService.class.php');
		foreach (array(
			'ErrorCategory', 'ApplicationException', 'BusinessRuleException',
			'ApplicationValidationException', 'InfrastructureException',
			'SideEffectException', 'ErrorHandlingService'
		) as $class) {
			if (!class_exists($class, false)) {
				throw new RuntimeException('Fehlerbehandlungsklasse konnte nicht geladen werden: ' . $class);
			}
		}
		$sql = "CREATE TABLE IF NOT EXISTS `" . ErrorHandlingService::TABLE . "` (
			`id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			`fingerprint` char(64) NOT NULL,
			`category` varchar(32) NOT NULL DEFAULT 'unknown',
			`disposition` varchar(16) NOT NULL DEFAULT 'permanent',
			`retryable` tinyint(1) unsigned NOT NULL DEFAULT 0,
			`severity` varchar(16) NOT NULL DEFAULT 'error',
			`component` varchar(80) NOT NULL DEFAULT 'application',
			`operation` varchar(100) NOT NULL DEFAULT 'unknown',
			`exception_class` varchar(190) NOT NULL DEFAULT '',
			`public_message` varchar(1000) NOT NULL DEFAULT '',
			`technical_message` text NULL,
			`context_json` mediumtext NULL,
			`status` varchar(16) NOT NULL DEFAULT 'open',
			`occurrences` int(10) unsigned NOT NULL DEFAULT 1,
			`first_at` int(10) unsigned NOT NULL DEFAULT 0,
			`last_at` int(10) unsigned NOT NULL DEFAULT 0,
			`next_retry_at` int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_core_application_error_fingerprint` (`fingerprint`),
			KEY `idx_core_application_error_open` (`status`,`severity`,`last_at`),
			KEY `idx_core_application_error_retry` (`retryable`,`next_retry_at`),
			KEY `idx_core_application_error_category` (`category`,`disposition`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
		if (!@$db->connection->query($sql)) {
			throw new RuntimeException('Fehlerjournal konnte nicht erstellt werden: ' . $db->connection->error);
		}
		self::verifyTables($db, array(ErrorHandlingService::TABLE));
		$probe = ErrorHandlingService::classify(new BusinessRuleException('migration probe'));
		if ($probe['category'] !== ErrorCategory::BUSINESS || $probe['retryable']) {
			throw new RuntimeException('Fehlerklassifikation ist nicht konsistent.');
		}
	}

	private static function migrateStandardMatchEventLedger(DbConnection $db) {
		self::verifyTables($db, array('matchreport'));

		$reportColumns = array(
			'event_context' => 'MEDIUMTEXT NULL',
			'event_id' => 'INT(10) UNSIGNED NOT NULL DEFAULT 0',
			'previous_event_id' => 'INT(10) UNSIGNED NOT NULL DEFAULT 0',
			'next_event_id' => 'INT(10) UNSIGNED NOT NULL DEFAULT 0',
			'parent_event_id' => 'INT(10) UNSIGNED NOT NULL DEFAULT 0',
			'attack_id' => 'INT(10) UNSIGNED NOT NULL DEFAULT 0',
			'scene_id' => 'INT(10) UNSIGNED NOT NULL DEFAULT 0',
			'event_type' => "VARCHAR(64) NOT NULL DEFAULT ''",
			'event_importance' => 'TINYINT(3) UNSIGNED NOT NULL DEFAULT 0',
			'chance_quality' => 'TINYINT(3) UNSIGNED NOT NULL DEFAULT 0'
		);
		foreach ($reportColumns as $column => $definition) {
			$escaped = $db->connection->real_escape_string($column);
			$result = @$db->connection->query(
				"SHOW COLUMNS FROM `matchreport` LIKE '" . $escaped . "'"
			);
			$exists = $result && (int) $result->num_rows > 0;
			if ($result) {
				$result->free();
			}
			if (!$exists && !$db->connection->query(
				"ALTER TABLE `matchreport` ADD COLUMN `" . $column . "` " . $definition
			)) {
				throw new RuntimeException(
					'Standard-Liveticker-Feld matchreport.' . $column
					. ' konnte nicht angelegt werden: ' . $db->connection->error
				);
			}
		}

		$sql = "CREATE TABLE IF NOT EXISTS `standard_match_event` (
			`id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			`match_id` INT(10) UNSIGNED NOT NULL,
			`event_id` INT(10) UNSIGNED NOT NULL,
			`previous_event_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
			`next_event_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
			`parent_event_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
			`attack_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
			`scene_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
			`sequence_no` INT(10) UNSIGNED NOT NULL DEFAULT 0,
			`minute` SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0,
			`team_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
			`event_type` VARCHAR(64) NOT NULL DEFAULT '',
			`event_group` VARCHAR(32) NOT NULL DEFAULT '',
			`outcome` VARCHAR(32) NOT NULL DEFAULT '',
			`zone` VARCHAR(8) NOT NULL DEFAULT '',
			`phase` VARCHAR(64) NOT NULL DEFAULT '',
			`attack_type` VARCHAR(32) NOT NULL DEFAULT '',
			`importance` TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
			`actor_player_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
			`target_player_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
			`opponent_player_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
			`goalkeeper_player_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
			`chance_quality` TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
			`attack_start_reason` VARCHAR(40) NOT NULL DEFAULT '',
			`attack_end_reason` VARCHAR(40) NOT NULL DEFAULT '',
			`is_visible` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
			`report_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
			`ticker_category` VARCHAR(96) NOT NULL DEFAULT '',
			`context_json` MEDIUMTEXT NULL,
			`created_at` INT(10) UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_standard_match_event` (`match_id`,`event_id`),
			KEY `idx_standard_match_attack` (`match_id`,`attack_id`,`event_id`),
			KEY `idx_standard_match_scene` (`match_id`,`scene_id`,`event_id`),
			KEY `idx_standard_match_visible` (`match_id`,`is_visible`,`event_id`),
			KEY `idx_standard_match_type` (`event_type`,`created_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
		if (!$db->connection->query($sql)) {
			throw new RuntimeException(
				'Das Standard-Liveticker-Ereignisjournal konnte nicht angelegt werden: '
				. $db->connection->error
			);
		}
		self::verifyTables($db, array('standard_match_event'));
		$requiredColumns = array();
		foreach (array_keys($reportColumns) as $column) {
			$requiredColumns[] = array('matchreport', $column);
		}
		self::verifyColumns($db, $requiredColumns);
	}

	private static function migrateTransferNegotiationV2(DbConnection $db) {
		self::verifyTables($db, array('transfer_offer'));
		$columns = array(
			'club_status' => "VARCHAR(24) NOT NULL DEFAULT 'draft'",
			'player_status' => "VARCHAR(24) NOT NULL DEFAULT 'pending'",
			'admin_status' => "VARCHAR(24) NOT NULL DEFAULT 'not_required'",
			'current_phase' => "VARCHAR(24) NOT NULL DEFAULT 'club_offer'",
			'expires_at' => 'INT(10) UNSIGNED NOT NULL DEFAULT 0',
			'club_accepted_at' => 'INT(10) UNSIGNED NOT NULL DEFAULT 0',
			'player_accepted_at' => 'INT(10) UNSIGNED NOT NULL DEFAULT 0',
			'completed_at' => 'INT(10) UNSIGNED NOT NULL DEFAULT 0',
			'player_reoffer_after' => 'INT(10) UNSIGNED NOT NULL DEFAULT 0',
			'rejection_code' => "VARCHAR(64) NOT NULL DEFAULT ''",
			'player_response_text' => 'TEXT NULL',
			'club_terms_json' => 'MEDIUMTEXT NULL',
			'player_contract_terms_json' => 'MEDIUMTEXT NULL'
		);
		foreach ($columns as $column => $definition) {
			$result = @$db->connection->query("SHOW COLUMNS FROM `transfer_offer` LIKE '" . $db->connection->real_escape_string($column) . "'");
			$exists = $result && $result->num_rows > 0;
			if ($result) { $result->free(); }
			if (!$exists && !$db->connection->query("ALTER TABLE `transfer_offer` ADD COLUMN `" . $column . "` " . $definition)) {
				throw new RuntimeException('Transferverhandlungsfeld ' . $column . ' konnte nicht angelegt werden: ' . $db->connection->error);
			}
		}
		$sql = "CREATE TABLE IF NOT EXISTS `transfer_negotiation_message` (
			`id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			`offer_id` INT(10) UNSIGNED NOT NULL,
			`phase` VARCHAR(32) NOT NULL DEFAULT '',
			`sender_type` VARCHAR(20) NOT NULL DEFAULT 'system',
			`sender_user_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
			`sender_club_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
			`sender_player_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
			`message_key` VARCHAR(80) NOT NULL DEFAULT '',
			`rendered_text` TEXT NOT NULL,
			`payload_json` MEDIUMTEXT NULL,
			`created_at` INT(10) UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`), KEY `idx_transfer_negotiation_offer` (`offer_id`,`id`), KEY `idx_transfer_negotiation_phase` (`offer_id`,`phase`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
		if (!$db->connection->query($sql)) { throw new RuntimeException('Transfernachrichten konnten nicht angelegt werden: ' . $db->connection->error); }
		$sql = "CREATE TABLE IF NOT EXISTS `transfer_offer_revision` (
			`id` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			`offer_id` INT(10) UNSIGNED NOT NULL,
			`revision_number` SMALLINT(5) UNSIGNED NOT NULL DEFAULT 1,
			`phase` VARCHAR(32) NOT NULL DEFAULT '',
			`terms_json` MEDIUMTEXT NOT NULL,
			`created_by` INT(10) UNSIGNED NOT NULL DEFAULT 0,
			`created_at` INT(10) UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`), UNIQUE KEY `uniq_transfer_offer_revision` (`offer_id`,`revision_number`), KEY `idx_transfer_revision_phase` (`offer_id`,`phase`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
		if (!$db->connection->query($sql)) { throw new RuntimeException('Transferrevisionen konnten nicht angelegt werden: ' . $db->connection->error); }
		self::verifyTables($db, array('transfer_negotiation_message', 'transfer_offer_revision'));
		$required = array(); foreach (array_keys($columns) as $column) { $required[] = array('transfer_offer', $column); } self::verifyColumns($db, $required);
	}

	private static function migrateTransferHype(DbConnection $db) {
		$sql = "CREATE TABLE IF NOT EXISTS `transfer_hype_result` (
			`offer_id` INT(10) UNSIGNED NOT NULL,
			`player_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
			`buyer_club_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
			`buyer_user_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
			`hype_score` TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
			`payload_json` MEDIUMTEXT NOT NULL,
			`created_at` INT(10) UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY (`offer_id`),
			KEY `idx_transfer_hype_buyer` (`buyer_user_id`,`created_at`),
			KEY `idx_transfer_hype_player` (`player_id`,`created_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
		if (!$db->connection->query($sql)) {
			throw new RuntimeException('Transfer-Hype-Tabelle konnte nicht angelegt werden: ' . $db->connection->error);
		}
		self::verifyTables($db, array('transfer_hype_result'));
	}

	private static function migrateSquadNumbers(DbConnection $db) {
		$statements = array(
			"CREATE TABLE IF NOT EXISTS `squad_number_assignment` (`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,`club_id` INT UNSIGNED NOT NULL,`team_id` INT UNSIGNED NOT NULL,`squad_scope` VARCHAR(16) NOT NULL,`player_scope` VARCHAR(16) NOT NULL,`player_id` INT UNSIGNED NOT NULL,`shirt_number` TINYINT UNSIGNED NOT NULL,`source` VARCHAR(24) NOT NULL DEFAULT 'auto',`assigned_at` INT UNSIGNED NOT NULL,`updated_at` INT UNSIGNED NOT NULL,PRIMARY KEY (`id`),UNIQUE KEY `uniq_squad_number` (`team_id`,`squad_scope`,`shirt_number`),UNIQUE KEY `uniq_squad_player` (`team_id`,`squad_scope`,`player_scope`,`player_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
			"CREATE TABLE IF NOT EXISTS `squad_number_history` (`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,`club_id` INT UNSIGNED NOT NULL,`team_id` INT UNSIGNED NOT NULL,`squad_scope` VARCHAR(16) NOT NULL,`player_scope` VARCHAR(16) NOT NULL,`player_id` INT UNSIGNED NOT NULL,`shirt_number` TINYINT UNSIGNED NOT NULL,`season_label` VARCHAR(16) NOT NULL,`valid_from` INT UNSIGNED NOT NULL,`valid_until` INT UNSIGNED NOT NULL DEFAULT 0,`source` VARCHAR(24) NOT NULL,PRIMARY KEY (`id`),KEY `idx_number_history_player` (`player_scope`,`player_id`,`valid_from`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
			"CREATE TABLE IF NOT EXISTS `squad_number_import_change` (`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,`club_id` INT UNSIGNED NOT NULL,`team_id` INT UNSIGNED NOT NULL,`squad_scope` VARCHAR(16) NOT NULL,`player_scope` VARCHAR(16) NOT NULL,`player_id` INT UNSIGNED NOT NULL,`old_number` TINYINT UNSIGNED NOT NULL DEFAULT 0,`new_number` TINYINT UNSIGNED NOT NULL,`status` VARCHAR(16) NOT NULL DEFAULT 'pending',`source_url` VARCHAR(255) NOT NULL DEFAULT '',`created_at` INT UNSIGNED NOT NULL,`resolved_at` INT UNSIGNED NOT NULL DEFAULT 0,PRIMARY KEY (`id`),KEY `idx_number_import_pending` (`club_id`,`status`,`created_at`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
		);
		foreach ($statements as $sql) if (!$db->connection->query($sql)) throw new RuntimeException('Rückennummern konnten nicht installiert werden: '.$db->connection->error);
		self::verifyTables($db, array('squad_number_assignment','squad_number_history','squad_number_import_change'));
	}

	private static function migrateAiAssetGenerator(DbConnection $db) {
		$base = defined('BASE_FOLDER') ? rtrim(BASE_FOLDER, '/\\') : dirname(dirname(__DIR__));
		$file = $base . '/install/migrations/202608020003_ai_asset_generator.sql';
		if (is_readable($file)) {
			$sql = (string) file_get_contents($file);
			// Deployment-Hinweise am Dateianfang dürfen nicht Bestandteil der
			// ersten auszuführenden CREATE-Anweisung werden.
			$sql = preg_replace('/^\s*--[^\r\n]*(?:\r?\n|$)/m', '', $sql);
			$statements = preg_split('/;\s*(?:\r?\n|$)/', $sql);
		} else {
			// Änderungs-ZIPs wurden früher teilweise ohne install/migrations hochgeladen.
			// Die Migration bleibt deshalb vollständig lauffähig, auch wenn die SQL-Datei fehlt.
			$statements = self::getAiAssetGeneratorSchemaStatements();
		}
		foreach ($statements as $statement) {
			$statement = trim((string) $statement);
			if ($statement === '') {
				continue;
			}
			if (!$db->connection->query($statement)) {
				throw new RuntimeException('KI-Asset-Generator-Migration fehlgeschlagen: ' . $db->connection->error);
			}
		}

		$optionalImageColumns = array(
			'staff_member' => array('picture' => "VARCHAR(255) NOT NULL DEFAULT ''"),
			'trainer' => array('picture' => "VARCHAR(255) NOT NULL DEFAULT ''"),
			'youthscout' => array('picture' => "VARCHAR(255) NOT NULL DEFAULT ''")
		);
		foreach ($optionalImageColumns as $table => $columns) {
			$escapedTable = $db->connection->real_escape_string((string) $table);
			$result = @$db->connection->query("SHOW TABLES LIKE '" . $escapedTable . "'");
			$tableExists = $result && (int) $result->num_rows > 0;
			if ($result) {
				$result->free();
			}
			if (!$tableExists) {
				continue;
			}
			foreach ($columns as $column => $definition) {
				$escapedColumn = $db->connection->real_escape_string((string) $column);
				$result = @$db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $escapedColumn . "'");
				$exists = $result && (int) $result->num_rows > 0;
				if ($result) {
					$result->free();
				}
				if (!$exists && !$db->connection->query("ALTER TABLE `" . $table . "` ADD COLUMN `" . $column . "` " . $definition)) {
					throw new RuntimeException('KI-Asset-Bildspalte ' . $table . '.' . $column . ' konnte nicht angelegt werden: ' . $db->connection->error);
				}
			}
		}

		self::verifyTables($db, array(
			'ai_asset_setting',
			'ai_asset_reference',
			'ai_asset_job',
			'ai_asset_candidate',
			'ai_asset_usage',
			'ai_asset_assignment'
		));
	}

	private static function migrateYouthAcademyV2(DbConnection $db) {
		self::loadClass('YouthCampDataService', 'classes/services/YouthCampDataService.class.php');
		self::loadClass('YouthAcademyDataService', 'classes/services/YouthAcademyDataService.class.php');
		if (!class_exists('YouthCampDataService', false) || !class_exists('YouthAcademyDataService', false)) {
			throw new RuntimeException('Die Services der Jugendakademie 2.0 konnten nicht geladen werden.');
		}

		// Innerhalb der versionierten Migration ist DDL ausdrücklich erlaubt.
		YouthCampDataService::ensureSchema($db);
		YouthAcademyDataService::ensureSchema($db);

		self::verifyTables($db, array(
			'youthcamp', 'youthcamp_team', 'youthcamp_offer',
			'youth_academy', 'youth_academy_player', 'youth_academy_player_progress',
			'youth_academy_position_training', 'youth_academy_match',
			'youth_academy_match_lineup', 'youth_academy_match_player', 'youth_academy_history'
		));
		self::verifyColumns($db, array(
			array('youthcamp', 'region'),
			array('youthcamp', 'specialization'),
			array('youthcamp', 'position_group'),
			array('youthcamp', 'quality'),
			array('youthcamp', 'reputation'),
			array('youthcamp', 'generation_weight'),
			array('youthcamp', 'academy_level_required'),
			array('youthcamp_team', 'scouting_focus'),
			array('youthcamp_team', 'director_mode'),
			array('youthcamp_team', 'monthly_budget'),
			array('youthcamp_team', 'generated_players_total'),
			array('youthcamp_offer', 'talent'),
			array('youthcamp_offer', 'potential'),
			array('youthcamp_offer', 'development_stability'),
			array('youthcamp_offer', 'estimated_potential_min'),
			array('youthcamp_offer', 'estimated_potential_max'),
			array('youthcamp_offer', 'scouting_confidence'),
			array('youthcamp_offer', 'observation_status'),
			array('youthcamp_offer', 'observed_until'),
			array('youth_academy', 'last_cost_ts'),
			array('youth_academy_player', 'source_scout_candidate_id'),
			array('youth_academy_player', 'market_value'),
			array('youth_academy_player', 'position_third')
		));
	}

	/**
	 * Imports the curated FTG youth-camp catalog once through the AdminCenter.
	 * Name + country is the stable natural key: an existing definition is never
	 * overwritten, while a second run cannot create a duplicate camp.
	 */
	private static function migrateFtgYouthCampCatalog(DbConnection $db) {
		self::migrateYouthAcademyV2($db);
		self::synchronizeLegacyYouthCampProfiles($db);
		$catalogFile = dirname(__DIR__, 2) . '/install/data/ftg_youthcamp_catalog_20260913.csv';
		$handle = @fopen($catalogFile, 'rb');
		if (!$handle) {
			/*
			 * Deployment packages are sometimes uploaded without the install/data
			 * directory. Keep an embedded copy so this versioned migration remains
			 * executable even then. The CSV file is still shipped for review.
			 */
			$embeddedCatalog = base64_decode('77u/bmFtZTtjb3VudHJ5O3JlZ2lvbjtzcGVjaWFsaXphdGlvbjtwb3NpdGlvbl9ncm91cDtxdWFsaXR5O3JlcHV0YXRpb247Z2VuZXJhdGlvbl93ZWlnaHQ7YWNhZGVteV9sZXZlbF9yZXF1aXJlZDtpbWFnZTtidWlsZF9jb3N0O2RhaWx5X2Nvc3Q7YWN0aXZlDQpCYXJjZWxvbmEgVMOpY25pY2E7U3BhbmllbjtLYXRhbG9uaWVuO1RlY2huaXNjaGUgVGFsZW50ZTttaWRmaWVsZDs4ODs5Mjs4MjszO2JhcmNlbG9uYS53ZWJwOzQ1MDAwMDAwOzExMDAwMDsxDQpNYWRyaWQgQ2FudGVyYTtTcGFuaWVuO01hZHJpZDtUZWNobmlzY2hlIFRhbGVudGU7YXR0YWNrOzg2OzkxOzc4OzM7YmFyY2Vsb25hLndlYnA7NDMwMDAwMDA7MTA1MDAwOzENCkxpc2JvYSBDcmlhdGl2YTtQb3J0dWdhbDtMaXNzYWJvbjtWaWVsc2VpdGlnZSBUYWxlbnRlO3JhbmRvbTs4Mzs4Njs3MjszO2xpc2Jvbi53ZWJwOzM1MDAwMDAwOzg1MDAwOzENClBvcnRvIEZvcm1hw6fDo287UG9ydHVnYWw7UG9ydG87VmllbHNlaXRpZ2UgVGFsZW50ZTtkZWZlbnNlOzgwOzgyOzY4OzI7bGlzYm9uLndlYnA7MjkwMDAwMDA7NzAwMDA7MQ0KQW1zdGVyZGFtIFRhbGVudCBMYWI7TmllZGVybGFuZGU7Tm9yZGhvbGxhbmQ7VmllbHNlaXRpZ2UgVGFsZW50ZTttaWRmaWVsZDs4Njs5MDs3ODszO2Ftc3RlcmRhbS53ZWJwOzQwMDAwMDAwOzk1MDAwOzENClJvdHRlcmRhbSBBY2FkZW15O05pZWRlcmxhbmRlO1PDvGRob2xsYW5kO1ZpZWxzZWl0aWdlIFRhbGVudGU7YXR0YWNrOzgwOzgyOzY4OzI7YW1zdGVyZGFtLndlYnA7MzAwMDAwMDA7NzIwMDA7MQ0KTG9uZG9uIEVsaXRlIFlvdXRoO0VuZ2xhbmQ7TG9uZG9uO1ZpZWxzZWl0aWdlIFRhbGVudGU7cmFuZG9tOzg4OzkzOzgwOzM7bG9uZG9uLndlYnA7NDgwMDAwMDA7MTE1MDAwOzENCk1hbmNoZXN0ZXIgTm9ydGggQWNhZGVteTtFbmdsYW5kO0dyZWF0ZXIgTWFuY2hlc3RlcjtBdGhsZXRpayAmIFByZXNzaW5nO2F0dGFjazs4NTs5MDs3NjszO2xvbmRvbi53ZWJwOzQyMDAwMDAwOzEwMDAwMDsxDQpNw7xuY2hlbiBOYWNod3VjaHNsZWlzdHVuZ3N6ZW50cnVtO0RldXRzY2hsYW5kO0JheWVybjtBdGhsZXRpayAmIFByZXNzaW5nO21pZGZpZWxkOzg2OzkxOzc4OzM7bXVuaWNoLndlYnA7NDIwMDAwMDA7MTAwMDAwOzENClJ1aHJnZWJpZXQgVGFsZW50emVudHJ1bTtEZXV0c2NobGFuZDtOb3JkcmhlaW4tV2VzdGZhbGVuO0F0aGxldGlrICYgUHJlc3Npbmc7ZGVmZW5zZTs4Mjs4NTs3MjsyO211bmljaC53ZWJwOzMyMDAwMDAwOzc4MDAwOzENClBhcmlzIEZvcm1hdGlvbjtGcmFua3JlaWNoO8OObGUtZGUtRnJhbmNlO1ZpZWxzZWl0aWdlIFRhbGVudGU7YXR0YWNrOzg3OzkyOzgwOzM7bGlzYm9uLndlYnA7NDQwMDAwMDA7MTA1MDAwOzENCkx5b24gQWNhZMOpbWllO0ZyYW5rcmVpY2g7QXV2ZXJnbmUtUmjDtG5lLUFscGVzO1ZpZWxzZWl0aWdlIFRhbGVudGU7bWlkZmllbGQ7ODI7ODU7NzI7MjtsaXNib24ud2VicDszMjAwMDAwMDs3ODAwMDsxDQpNaWxhbm8gU2V0dG9yZSBHaW92YW5pbGU7SXRhbGllbjtMb21iYXJkZWk7RGVmZW5zaXZlICYgdGFrdGlzY2hlIFRhbGVudGU7ZGVmZW5zZTs4Njs5MDs3NjszO2NvdmVyY2lhbm8ud2VicDs0MTAwMDAwMDs5ODAwMDsxDQpSb21hIENhbGNpbyBHaW92YW5pO0l0YWxpZW47TGF0aXVtO0RlZmVuc2l2ZSAmIHRha3Rpc2NoZSBUYWxlbnRlO2RlZmVuc2U7ODI7ODU7NzA7Mjtjb3ZlcmNpYW5vLndlYnA7MzEwMDAwMDA7NzUwMDA7MQ0KSXN0YW5idWwgR2Vuw6dsaWsgTWVya2V6aTtUw7xya2VpO0lzdGFuYnVsO1ZpZWxzZWl0aWdlIFRhbGVudGU7YXR0YWNrOzgyOzg3OzcyOzM7ZHViYWkud2VicDszMzAwMDAwMDs4MDAwMDsxDQpBbmFkb2x1IFlldGVuZWsgTWVya2V6aTtUw7xya2VpO0FuYXRvbGllbjtWaWVsc2VpdGlnZSBUYWxlbnRlO3JhbmRvbTs3Njs3Njs2MDsyO2R1YmFpLndlYnA7MjIwMDAwMDA7NTIwMDA7MQ0KU8OjbyBQYXVsbyBGdXRlYm9sIFRhbGVudG9zO0JyYXNpbGllbjtTw6NvIFBhdWxvO0tyZWF0aXZlIE9mZmVuc2l2dGFsZW50ZTthdHRhY2s7OTA7OTQ7ODU7MztzYW9wYXVsby53ZWJwOzUwMDAwMDAwOzEyMDAwMDsxDQpSaW8gVGFsZW50b3M7QnJhc2lsaWVuO1JpbyBkZSBKYW5laXJvO0tyZWF0aXZlIE9mZmVuc2l2dGFsZW50ZTthdHRhY2s7ODc7OTE7ODA7MztzYW9wYXVsby53ZWJwOzQzMDAwMDAwOzEwNTAwMDsxDQpCdWVub3MgQWlyZXMgRsO6dGJvbCBCYXNlO0FyZ2VudGluaWVuO0J1ZW5vcyBBaXJlcztLcmVhdGl2ZSBPZmZlbnNpdnRhbGVudGU7YXR0YWNrOzg5OzkzOzg0OzM7c2FvcGF1bG8ud2VicDs0NzAwMDAwMDsxMTIwMDA7MQ0KUm9zYXJpbyBUYWxlbnRzO0FyZ2VudGluaWVuO1NhbnRhIEZlO0tyZWF0aXZlIE9mZmVuc2l2dGFsZW50ZTttaWRmaWVsZDs4NDs4Nzs3NDsyO3Nhb3BhdWxvLndlYnA7MzQwMDAwMDA7ODIwMDA7MQ0KQnLDvHNzZWwgVGFsZW50IEh1YjtCZWxnaWVuO0Jyw7xzc2VsO1ZpZWxzZWl0aWdlIFRhbGVudGU7cmFuZG9tOzc5OzgwOzY2OzI7YW1zdGVyZGFtLndlYnA7MjcwMDAwMDA7NjUwMDA7MQ0KU2FsemJ1cmcgSnVnZW5kemVudHJ1bTvDlnN0ZXJyZWljaDtTYWx6YnVyZztBdGhsZXRpayAmIFByZXNzaW5nO2F0dGFjazs4MDs4Mjs2ODsyO211bmljaC53ZWJwOzI4MDAwMDAwOzY4MDAwOzENClrDvHJpY2ggTmFjaHd1Y2hzY2VudGVyO1NjaHdlaXo7WsO8cmljaDtWaWVsc2VpdGlnZSBUYWxlbnRlO3JhbmRvbTs3Nzs3ODs2MjsyO211bmljaC53ZWJwOzI0MDAwMDAwOzU4MDAwOzENCkRha2FyIEZvb3RiYWxsIEFjYWRlbXk7U2VuZWdhbDtEYWthcjtBdGhsZXRpayAmIFByZXNzaW5nO2RlZmVuc2U7ODE7ODM7NzI7MjtzYW9wYXVsby53ZWJwOzI2MDAwMDAwOzYyMDAwOzENCkFiaWRqYW4gVGFsZW50IENlbnRyZTtFbGZlbmJlaW5rw7xzdGU7QWJpZGphbjtBdGhsZXRpayAmIFByZXNzaW5nO2F0dGFjazs4Mjs4NDs3NDsyO3Nhb3BhdWxvLndlYnA7MjcwMDAwMDA7NjUwMDA7MQ0K');
			$handle = @fopen('php://temp', 'w+b');
			if (!$handle || !$embeddedCatalog || fwrite($handle, $embeddedCatalog) === false) {
				throw new RuntimeException('Der FTG-Jugendcamp-Katalog konnte nicht gelesen werden.');
			}
			rewind($handle);		}
		$headers = fgetcsv($handle, 0, ';');
		if (is_array($headers) && isset($headers[0])) {
			$headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headers[0]);
		}
		$required = array('name', 'country', 'region', 'specialization', 'position_group', 'quality', 'reputation', 'generation_weight', 'academy_level_required', 'image', 'build_cost', 'daily_cost', 'active');
		if (!is_array($headers) || $headers !== $required) {
			fclose($handle);
			throw new RuntimeException('Der FTG-Jugendcamp-Katalog hat ein ungültiges Format.');
		}

		while (($values = fgetcsv($handle, 0, ';')) !== false) {
			if (count($values) !== count($required)) {
				fclose($handle);
				throw new RuntimeException('Der FTG-Jugendcamp-Katalog enthält eine unvollständige Zeile.');
			}
			$row = array_combine($required, $values);
			$name = trim((string) $row['name']);
			$country = trim((string) $row['country']);
			if ($name === '' || $country === '') {
				fclose($handle);
				throw new RuntimeException('Der FTG-Jugendcamp-Katalog enthält einen Standort ohne Namen oder Land.');
			}
			$existingResult = $db->querySelect('id', 'youthcamp', "name = '%s' AND country = '%s'", array($name, $country), 1);
			$existing = $existingResult ? $existingResult->fetch_array() : null;
			if ($existingResult) {
				$existingResult->free();
			}
			if ($existing) {
				continue;
			}
			$db->queryInsert(array(
				'name' => $name,
				'country' => $country,
				'region' => substr(trim((string) $row['region']), 0, 120),
				'specialization' => substr(trim((string) $row['specialization']), 0, 120),
				'position_group' => in_array((string) $row['position_group'], array('random', 'goalkeeper', 'defense', 'midfield', 'attack'), true) ? (string) $row['position_group'] : 'random',
				'quality' => (string) max(0, min(100, (int) $row['quality'])),
				'reputation' => (string) max(0, min(100, (int) $row['reputation'])),
				'generation_weight' => (string) max(0, min(100, (int) $row['generation_weight'])),
				'academy_level_required' => (string) max(1, min(3, (int) $row['academy_level_required'])),
				'image' => substr(trim((string) $row['image']), 0, 200),
				'build_cost' => (string) max(0, (int) $row['build_cost']),
				'daily_cost' => (string) max(0, (int) $row['daily_cost']),
				'active' => ((int) $row['active'] > 0 ? '1' : '0')
			), 'youthcamp');
		}
		fclose($handle);
		self::verifyTables($db, array('youthcamp'));
		self::verifyColumns($db, array(
			array('youthcamp', 'region'), array('youthcamp', 'specialization'),
			array('youthcamp', 'position_group'), array('youthcamp', 'quality'),
			array('youthcamp', 'reputation'), array('youthcamp', 'generation_weight'),
			array('youthcamp', 'academy_level_required')
		));
	}

	/**
	 * The first ten camps were created before the specialization columns existed.
	 * The frontend already derived these profiles by country, but the AdminCenter
	 * consequently displayed the old generic default. Persist the same profile
	 * for the shipped legacy definitions without touching administrator changes.
	 */
	private static function synchronizeLegacyYouthCampProfiles(DbConnection $db) {
		$profiles = array(
			array('München Nachwuchsnetz', 'Deutschland', 'Athletik & Pressing', 'midfield'),
			array('Barcelona Talentzentrum', 'Spanien', 'Technische Talente', 'midfield'),
			array('Mailand Scoutingzentrum', 'Italien', 'Defensive & taktische Talente', 'defense'),
			array('São Paulo Talentnetz', 'Brasilien', 'Kreative Offensivtalente', 'attack'),
			array('Buenos Aires Nachwuchsnetz', 'Argentinien', 'Kreative Offensivtalente', 'attack')
		);
		foreach ($profiles as $profile) {
			$db->queryUpdate(array(
				'specialization' => $profile[2],
				'position_group' => $profile[3]
			), 'youthcamp', "name = '%s' AND country = '%s' AND specialization = 'Vielseitige Talente'", array($profile[0], $profile[1]));
		}
	}

	private static function getAiAssetGeneratorSchemaStatements() {
		return array(
			"CREATE TABLE IF NOT EXISTS `ai_asset_setting` (`setting_key` VARCHAR(100) NOT NULL,`setting_value` MEDIUMTEXT NOT NULL,`is_secret` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,`updated_at` INT(10) UNSIGNED NOT NULL DEFAULT 0,PRIMARY KEY (`setting_key`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
			"CREATE TABLE IF NOT EXISTS `ai_asset_reference` (`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,`category` VARCHAR(40) NOT NULL,`style_group` VARCHAR(80) NOT NULL DEFAULT 'standard',`label` VARCHAR(160) NOT NULL,`file_path` VARCHAR(255) NOT NULL,`mime_type` VARCHAR(80) NOT NULL DEFAULT '',`width` SMALLINT UNSIGNED NOT NULL DEFAULT 0,`height` SMALLINT UNSIGNED NOT NULL DEFAULT 0,`active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,`created_by` INT UNSIGNED NOT NULL DEFAULT 0,`created_at` INT UNSIGNED NOT NULL DEFAULT 0,PRIMARY KEY (`id`),KEY `idx_ai_asset_reference_category` (`category`,`active`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
			"CREATE TABLE IF NOT EXISTS `ai_asset_job` (`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,`category` VARCHAR(40) NOT NULL,`entity_table` VARCHAR(80) NOT NULL,`entity_id` INT UNSIGNED NOT NULL,`entity_name` VARCHAR(190) NOT NULL,`asset_type` VARCHAR(32) NOT NULL DEFAULT 'portrait',`provider` VARCHAR(32) NOT NULL DEFAULT 'openai',`model` VARCHAR(80) NOT NULL DEFAULT 'gpt-image-2',`variant_count` TINYINT UNSIGNED NOT NULL DEFAULT 1,`completed_count` TINYINT UNSIGNED NOT NULL DEFAULT 0,`failed_count` TINYINT UNSIGNED NOT NULL DEFAULT 0,`status` VARCHAR(24) NOT NULL DEFAULT 'queued',`prompt_override` MEDIUMTEXT NULL,`options_json` MEDIUMTEXT NULL,`error_message` TEXT NULL,`created_by` INT UNSIGNED NOT NULL DEFAULT 0,`created_at` INT UNSIGNED NOT NULL DEFAULT 0,`started_at` INT UNSIGNED NOT NULL DEFAULT 0,`finished_at` INT UNSIGNED NOT NULL DEFAULT 0,PRIMARY KEY (`id`),KEY `idx_ai_asset_job_queue` (`status`,`created_at`),KEY `idx_ai_asset_job_entity` (`category`,`entity_id`,`status`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
			"CREATE TABLE IF NOT EXISTS `ai_asset_candidate` (`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,`job_id` BIGINT UNSIGNED NOT NULL,`variant_no` TINYINT UNSIGNED NOT NULL DEFAULT 1,`provider` VARCHAR(32) NOT NULL,`model` VARCHAR(80) NOT NULL,`prompt_text` MEDIUMTEXT NOT NULL,`original_file` VARCHAR(255) NOT NULL,`web_file` VARCHAR(255) NOT NULL,`profile_file` VARCHAR(255) NOT NULL,`thumb_file` VARCHAR(255) NOT NULL,`perceptual_hash` VARCHAR(64) NOT NULL DEFAULT '',`similarity_score` DECIMAL(6,3) NOT NULL DEFAULT 0,`status` VARCHAR(24) NOT NULL DEFAULT 'review',`error_message` TEXT NULL,`created_at` INT UNSIGNED NOT NULL DEFAULT 0,`reviewed_at` INT UNSIGNED NOT NULL DEFAULT 0,`reviewed_by` INT UNSIGNED NOT NULL DEFAULT 0,PRIMARY KEY (`id`),UNIQUE KEY `uniq_ai_asset_job_variant` (`job_id`,`variant_no`),KEY `idx_ai_asset_candidate_review` (`status`,`created_at`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
			"CREATE TABLE IF NOT EXISTS `ai_asset_usage` (`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,`provider` VARCHAR(32) NOT NULL,`model` VARCHAR(80) NOT NULL,`operation` VARCHAR(40) NOT NULL,`image_count` SMALLINT UNSIGNED NOT NULL DEFAULT 0,`job_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,`created_at` INT UNSIGNED NOT NULL DEFAULT 0,PRIMARY KEY (`id`),KEY `idx_ai_asset_usage_date` (`provider`,`created_at`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
			"CREATE TABLE IF NOT EXISTS `ai_asset_assignment` (`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,`candidate_id` BIGINT UNSIGNED NOT NULL,`category` VARCHAR(40) NOT NULL,`entity_table` VARCHAR(80) NOT NULL,`entity_id` INT UNSIGNED NOT NULL,`column_name` VARCHAR(80) NOT NULL,`previous_value` VARCHAR(255) NOT NULL DEFAULT '',`assigned_value` VARCHAR(255) NOT NULL,`assigned_by` INT UNSIGNED NOT NULL DEFAULT 0,`assigned_at` INT UNSIGNED NOT NULL DEFAULT 0,PRIMARY KEY (`id`),KEY `idx_ai_asset_assignment_entity` (`entity_table`,`entity_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
		);
	}

	private static function migrateLivetickerTextPack(DbConnection $db) {
		self::verifyTables($db, array('spiel_text'));

		$columns = array(
			'competition_type' => "varchar(16) NOT NULL DEFAULT 'all'",
			'competition_phase' => "varchar(16) NOT NULL DEFAULT 'all'"
		);
		foreach ($columns as $column => $definition) {
			$escapedColumn = $db->connection->real_escape_string($column);
			$result = @$db->connection->query(
				"SHOW COLUMNS FROM `spiel_text` LIKE '" . $escapedColumn . "'"
			);
			$exists = $result && (int) $result->num_rows > 0;
			if ($result) {
				$result->free();
			}
			if (!$exists && !$db->connection->query(
				"ALTER TABLE `spiel_text` ADD COLUMN `" . $column . "` " . $definition
			)) {
				throw new RuntimeException(
					'Liveticker-Kontextspalte ' . $column . ' konnte nicht angelegt werden: '
					. $db->connection->error
				);
			}
		}
		if (!$db->connection->query(
			"ALTER TABLE `spiel_text` "
			. "CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
		)) {
			throw new RuntimeException(
				'Die Liveticker-Tabelle konnte nicht auf utf8mb4 umgestellt werden: '
				. $db->connection->error
			);
		}
		if (!$db->connection->query(
			"ALTER TABLE `spiel_text` "
			. "MODIFY COLUMN `aktion` VARCHAR(191) CHARACTER SET utf8mb4 "
			. "COLLATE utf8mb4_unicode_ci DEFAULT NULL, "
			. "MODIFY COLUMN `nachricht` MEDIUMTEXT CHARACTER SET utf8mb4 "
			. "COLLATE utf8mb4_unicode_ci DEFAULT NULL"
		)) {
			throw new RuntimeException(
				'Die Liveticker-Textspalten konnten nicht erweitert werden: '
				. $db->connection->error
			);
		}

		self::loadClass(
			'LivetickerBundledTextSeeder',
			'classes/services/LivetickerBundledTextSeeder.class.php'
		);
		if (!class_exists('LivetickerBundledTextSeeder', false)) {
			throw new RuntimeException('LivetickerBundledTextSeeder konnte nicht geladen werden.');
		}
		$installed = LivetickerBundledTextSeeder::migrateBundledTexts($db);
		if ((int) $installed < 1) {
			throw new RuntimeException(
				'Liveticker-Textmigration unvollständig: keine Pakettexte bestätigt.'
			);
		}
		self::verifyColumns($db, array(
			array('spiel_text', 'aktion'),
			array('spiel_text', 'nachricht'),
			array('spiel_text', 'competition_type'),
			array('spiel_text', 'competition_phase')
		));
	}

	private static function migrateLivetickerSceneEvents(DbConnection $db) {
		self::verifyTables($db, array('spiel_text', 'matchreport'));
		self::loadClass(
			'LivetickerBundledTextSeeder',
			'classes/services/LivetickerBundledTextSeeder.class.php'
		);
		if (!class_exists('LivetickerBundledTextSeeder', false)) {
			throw new RuntimeException('LivetickerBundledTextSeeder konnte nicht geladen werden.');
		}
		$installed = LivetickerBundledTextSeeder::migrateSceneEventTexts($db);
		if ((int) $installed < 42) {
			throw new RuntimeException(
				'Liveticker-Szenentextmigration unvollständig: mindestens 42 erwartet, bestätigt '
				. (int) $installed . '.'
			);
		}
	}

	private static function migrateBackgroundLeaguesPhase1(DbConnection $db) {
		self::verifyTables($db, array('liga'));
		self::loadClass('LeagueDataService', 'classes/services/LeagueDataService.class.php');
		if (!class_exists('LeagueDataService', false)) {
			throw new RuntimeException('LeagueDataService konnte nicht geladen werden.');
		}
		LeagueDataService::ensureLeagueStructureColumns($db, 'liga');
		self::verifyColumns($db, array(
			array('liga', 'promote_target_league_id'),
			array('liga', 'promote_count'),
			array('liga', 'relegate_target_league_id'),
			array('liga', 'relegate_count'),
			array('liga', 'founded_year'),
			array('liga', 'visibility_mode'),
			array('liga', 'league_level'),
			array('liga', 'simulation_depth'),
			array('liga', 'background_promote_count'),
			array('liga', 'background_relegate_count')
		));
	}

	private static function migrateBackgroundLeaguesPhase2(DbConnection $db) {
		self::verifyTables($db, array('liga', 'verein', 'spieler', 'spiel', 'spiel_berechnung'));
		self::loadClass('BackgroundLeagueSimulationService', 'classes/services/BackgroundLeagueSimulationService.class.php');
		if (!class_exists('BackgroundLeagueSimulationService', false)) {
			throw new RuntimeException('BackgroundLeagueSimulationService konnte nicht geladen werden.');
		}
		BackgroundLeagueSimulationService::ensurePlayerFlagColumn($db);
		BackgroundLeagueSimulationService::synchronizeAllPlayerFlags($db);
		self::verifyColumns($db, array(
			array('spieler', 'background_player')
		));
	}

	private static function migratePlayerAuctionModes(DbConnection $db) {
		self::verifyTables($db, array('player_auction', 'player_auction_bid'));
		$columns = array(
			'auction_type' => "varchar(24) NOT NULL DEFAULT 'standard' AFTER `player_id`",
			'is_highlight' => "tinyint(1) NOT NULL DEFAULT 0 AFTER `auction_type`",
			'show_in_studio' => "tinyint(1) NOT NULL DEFAULT 1 AFTER `is_highlight`",
			'hold_hours' => "smallint(5) NOT NULL DEFAULT 24 AFTER `show_in_studio`",
			'hold_started_ts' => "int(11) NOT NULL DEFAULT 0 AFTER `hold_hours`",
			'reveal_nation_hours' => "smallint(5) NOT NULL DEFAULT 48 AFTER `hold_started_ts`",
			'reveal_club_hours' => "smallint(5) NOT NULL DEFAULT 24 AFTER `reveal_nation_hours`",
			'reveal_strength_hours' => "smallint(5) NOT NULL DEFAULT 12 AFTER `reveal_club_hours`",
			'reveal_player_hours' => "smallint(5) NOT NULL DEFAULT 6 AFTER `reveal_strength_hours`"
		);
		foreach ($columns as $column => $definition) {
			$result = $db->connection->query("SHOW COLUMNS FROM `player_auction` LIKE '" . $db->connection->real_escape_string($column) . "'");
			$exists = $result && (int) $result->num_rows > 0;
			if ($result) {
				$result->free();
			}
			if (!$exists && !$db->connection->query("ALTER TABLE `player_auction` ADD COLUMN `" . $column . "` " . $definition)) {
				throw new RuntimeException('Auktionsspalte ' . $column . ' konnte nicht angelegt werden: ' . $db->connection->error);
			}
		}
		$indexResult = $db->connection->query("SHOW INDEX FROM `player_auction` WHERE Key_name = 'idx_player_auction_presentation'");
		$hasPresentationIndex = $indexResult && (int) $indexResult->num_rows > 0;
		if ($indexResult) {
			$indexResult->free();
		}
		if (!$hasPresentationIndex && !$db->connection->query("ALTER TABLE `player_auction` ADD INDEX `idx_player_auction_presentation` (`status`,`show_in_studio`,`is_highlight`,`end_ts`)")) {
			throw new RuntimeException('Auktionshaus-Index konnte nicht angelegt werden: ' . $db->connection->error);
		}
		$templateSql = "CREATE TABLE IF NOT EXISTS `player_auction_template` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`name` varchar(100) NOT NULL,
			`auction_type` varchar(24) NOT NULL DEFAULT 'standard',
			`duration_hours` smallint(5) NOT NULL DEFAULT 72,
			`min_bid` int(11) NOT NULL DEFAULT 100000,
			`max_bid` int(11) NOT NULL DEFAULT 500000,
			`hold_hours` smallint(5) NOT NULL DEFAULT 24,
			`reveal_nation_hours` smallint(5) NOT NULL DEFAULT 48,
			`reveal_club_hours` smallint(5) NOT NULL DEFAULT 24,
			`reveal_strength_hours` smallint(5) NOT NULL DEFAULT 12,
			`reveal_player_hours` smallint(5) NOT NULL DEFAULT 6,
			`is_highlight` tinyint(1) NOT NULL DEFAULT 0,
			`show_in_studio` tinyint(1) NOT NULL DEFAULT 1,
			`active` tinyint(1) NOT NULL DEFAULT 1,
			PRIMARY KEY (`id`),
			KEY `idx_player_auction_template_active` (`active`,`auction_type`,`name`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
		if (!$db->connection->query($templateSql)) {
			throw new RuntimeException('Auktionsvorlagen konnten nicht angelegt werden: ' . $db->connection->error);
		}
		self::verifyTables($db, array('player_auction_template'));
		self::verifyColumns($db, array(
			array('player_auction', 'auction_type'),
			array('player_auction', 'is_highlight'),
			array('player_auction', 'show_in_studio'),
			array('player_auction', 'hold_hours'),
			array('player_auction', 'reveal_nation_hours'),
			array('player_auction', 'reveal_club_hours'),
			array('player_auction', 'reveal_strength_hours'),
			array('player_auction', 'reveal_player_hours')
		));
	}

	private static function migratePlayerAuctionPicture(DbConnection $db) {
		self::verifyTables($db, array('player_auction'));
		$result = $db->connection->query("SHOW COLUMNS FROM `player_auction` LIKE 'picture'");
		$exists = $result && (int) $result->num_rows > 0;
		if ($result) {
			$result->free();
		}
		if (!$exists && !$db->connection->query("ALTER TABLE `player_auction` ADD COLUMN `picture` varchar(255) NOT NULL DEFAULT '' AFTER `player_id`")) {
			throw new RuntimeException('Auktionsbild-Spalte konnte nicht angelegt werden: ' . $db->connection->error);
		}
		self::verifyColumns($db, array(array('player_auction', 'picture')));
	}

	private static function migrateMatchDisciplineAndTextRepair(DbConnection $db) {
		self::verifyTables($db, array('spiel_text'));
		self::loadClass(
			'LivetickerBundledTextSeeder',
			'classes/services/LivetickerBundledTextSeeder.class.php'
		);
		if (!class_exists('LivetickerBundledTextSeeder', false)) {
			throw new RuntimeException('LivetickerBundledTextSeeder konnte nicht geladen werden.');
		}
		LivetickerBundledTextSeeder::repairLegacyAbprallerDistribution($db);

		$action = $db->connection->real_escape_string('Torschuss_daneben_Abpraller');
		$result = $db->connection->query(
			"SELECT COUNT(*) AS amount FROM `spiel_text` WHERE BINARY `aktion`='" . $action . "' AND `active`=1"
		);
		$row = $result ? $result->fetch_array() : null;
		if ($result) {
			$result->free();
		}
		if (!$row || (int) $row['amount'] < 27) {
			throw new RuntimeException('Die gueltigen Abpraller-Texte wurden nicht vollstaendig wiederhergestellt.');
		}
	}

	private static function migrateMatchSimulationTrace(DbConnection $db) {
		$statements = array(
			"CREATE TABLE IF NOT EXISTS `match_simulation_trace_target` (`match_id` INT UNSIGNED NOT NULL,`enabled` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,`created_by` INT UNSIGNED NOT NULL DEFAULT 0,`created_at` INT UNSIGNED NOT NULL DEFAULT 0,`expires_at` INT UNSIGNED NOT NULL DEFAULT 0,PRIMARY KEY (`match_id`),KEY `idx_match_trace_target_enabled` (`enabled`,`expires_at`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
			"CREATE TABLE IF NOT EXISTS `match_simulation_trace` (`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,`match_id` INT UNSIGNED NOT NULL,`minute` SMALLINT UNSIGNED NOT NULL DEFAULT 0,`sequence_no` INT UNSIGNED NOT NULL DEFAULT 0,`phase` VARCHAR(32) NOT NULL DEFAULT '',`feature_key` VARCHAR(48) NOT NULL DEFAULT '',`decision_key` VARCHAR(64) NOT NULL DEFAULT '',`status_key` VARCHAR(20) NOT NULL DEFAULT 'info',`requested_key` VARCHAR(191) NOT NULL DEFAULT '',`resolved_key` VARCHAR(191) NOT NULL DEFAULT '',`reason_text` VARCHAR(1000) NOT NULL DEFAULT '',`payload_json` MEDIUMTEXT NULL,`created_at` INT UNSIGNED NOT NULL DEFAULT 0,PRIMARY KEY (`id`),UNIQUE KEY `uniq_match_trace_sequence` (`match_id`,`sequence_no`),KEY `idx_match_trace_timeline` (`match_id`,`minute`,`sequence_no`),KEY `idx_match_trace_status` (`match_id`,`status_key`,`feature_key`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
		);
		foreach ($statements as $sql) {
			if (!$db->connection->query($sql)) {
				throw new RuntimeException('Match-Engine-Trace konnte nicht installiert werden: ' . $db->connection->error);
			}
		}
		self::verifyTables($db, array('match_simulation_trace_target', 'match_simulation_trace'));
		self::verifyColumns($db, array(
			array('match_simulation_trace', 'match_id'),
			array('match_simulation_trace', 'minute'),
			array('match_simulation_trace', 'status_key'),
			array('match_simulation_trace', 'payload_json')
		));
	}

	private static function migrateCanonicalLivetickerPack(DbConnection $db) {
		// Liveticker-Textpaket ist sehr groß (~4 MB Array-Datei). Speicherlimit temporär erhöhen.
		$prevLimit = ini_get('memory_limit');
		@ini_set('memory_limit', '512M');
		self::verifyTables($db, array('spiel_text'));
		self::loadClass(
			'LivetickerBundledTextSeeder',
			'classes/services/LivetickerBundledTextSeeder.class.php'
		);
		if (!class_exists('LivetickerBundledTextSeeder', false)) {
			throw new RuntimeException('LivetickerBundledTextSeeder konnte nicht geladen werden.');
		}
		$installed = LivetickerBundledTextSeeder::migrateBundledTexts($db);
		@ini_set('memory_limit', $prevLimit);
		if ((int) $installed < 1) {
			throw new RuntimeException('Das kanonische Liveticker-Textpaket enthält keine Texte.');
		}
		self::verifyColumns($db, array(
			array('spiel_text', 'active'),
			array('spiel_text', 'aktion'),
			array('spiel_text', 'nachricht')
		));
	}

	private static function migrateContextualLiveticker(DbConnection $db) {
		@ini_set('memory_limit', '512M'); // Großes Liveticker-Textpaket
		self::verifyTables($db, array('spiel_text'));
		self::loadClass(
			'LivetickerTextContextService',
			'classes/services/LivetickerTextContextService.class.php'
		);
		if (!class_exists('LivetickerTextContextService', false)) {
			throw new RuntimeException('LivetickerTextContextService konnte nicht geladen werden.');
		}
		foreach (LivetickerTextContextService::columnDefinitions() as $column => $definition) {
			$escaped = $db->connection->real_escape_string($column);
			$result = @$db->connection->query("SHOW COLUMNS FROM `spiel_text` LIKE '" . $escaped . "'");
			$exists = $result && (int) $result->num_rows > 0;
			if ($result) {
				$result->free();
			}
			if (!$exists && !$db->connection->query(
				"ALTER TABLE `spiel_text` ADD COLUMN `" . $column . "` " . $definition
			)) {
				throw new RuntimeException('Liveticker-Kontextspalte ' . $column . ' konnte nicht angelegt werden: ' . $db->connection->error);
			}
		}
		$index = @$db->connection->query(
			"SHOW INDEX FROM `spiel_text` WHERE Key_name='idx_spiel_text_context_select'"
		);
		$indexExists = $index && (int) $index->num_rows > 0;
		if ($index) {
			$index->free();
		}
		if (!$indexExists && !$db->connection->query(
			"ALTER TABLE `spiel_text` ADD INDEX `idx_spiel_text_context_select` (`active`,`aktion`,`competition_type`,`competition_phase`)"
		)) {
			throw new RuntimeException('Liveticker-Kontextindex konnte nicht angelegt werden: ' . $db->connection->error);
		}
		LivetickerTextContextService::resetSchemaCache();
		self::loadClass(
			'LivetickerBundledTextSeeder',
			'classes/services/LivetickerBundledTextSeeder.class.php'
		);
		$installed = LivetickerBundledTextSeeder::migrateBundledTexts($db);
		if ((int) $installed < 1) {
			throw new RuntimeException('Das kontextabhängige Liveticker-Textpaket enthält keine Texte.');
		}
		$required = array();
		foreach (array_keys(LivetickerTextContextService::columnDefinitions()) as $column) {
			$required[] = array('spiel_text', $column);
		}
		self::verifyColumns($db, $required);
	}

	private static function migrateLivetickerTextContextRefresh(DbConnection $db) {
		self::migrateContextualLiveticker($db);
	}

	private static function migrateLivetickerTextPackMarkerRepair(DbConnection $db) {
		@ini_set('memory_limit', '512M'); // Großes Liveticker-Textpaket
		self::verifyTables($db, array('spiel_text'));
		self::loadClass(
			'LivetickerBundledTextSeeder',
			'classes/services/LivetickerBundledTextSeeder.class.php'
		);
		$installed = LivetickerBundledTextSeeder::migrateBundledTexts($db);
		if ((int) $installed < 7964) {
			throw new RuntimeException('Das aktualisierte Liveticker-Textpaket ist unvollständig.');
		}
	}

	private static function migrateLivetickerStandardOutcomes(DbConnection $db) {
		self::migrateContextualLiveticker($db);
		self::loadClass(
			'LivetickerBundledTextSeeder',
			'classes/services/LivetickerBundledTextSeeder.class.php'
		);
		$installed = LivetickerBundledTextSeeder::migrateBundledTexts($db);
		if ((int) $installed < LivetickerBundledTextSeeder::EXPECTED_TEXT_COUNT) {
			throw new RuntimeException('Das Textpaket mit Standardausgängen ist unvollständig.');
		}
	}

	private static function migrateLivetickerOffsideSecondBall(DbConnection $db) {
		self::migrateLivetickerStandardOutcomes($db);
		if (LivetickerBundledTextSeeder::EXPECTED_CATEGORY_COUNT < 209
				|| LivetickerBundledTextSeeder::EXPECTED_TEXT_COUNT < 7964) {
			throw new RuntimeException('Der Liveticker-Paketmarker für Abseits und zweite Bälle fehlt.');
		}
	}

	private static function migrateMatchFlowQuietPhases(DbConnection $db) {
		self::migrateLivetickerOffsideSecondBall($db);
		$installed = LivetickerBundledTextSeeder::migrateBundledTexts($db);
		if ((int) $installed < LivetickerBundledTextSeeder::EXPECTED_TEXT_COUNT
				|| LivetickerBundledTextSeeder::EXPECTED_CATEGORY_COUNT < 209) {
			throw new RuntimeException('Das Textpaket für dynamische Spielphasen ist unvollständig.');
		}
	}

	private static function migratePlaystyleBehaviorAndRoleSafeTicker(DbConnection $db) {
		self::migrateMatchFlowQuietPhases($db);
		$texts = array(
			'{sp1} verwertet die Ecke direkt im Strafraum. Der Ball findet ohne klar zuordenbare Vorlage den Weg ins Tor.',
			'Nach der Ecke fällt der Ball {sp1} vor die Füße. Der Abschluss sitzt, ein eindeutiger Vorlagengeber ist nicht festzustellen.',
			'Die Defensive bekommt den Eckball nicht aus der Gefahrenzone. {sp1} reagiert am schnellsten und trifft.',
			'Unübersichtliche Szene nach der Ecke: {sp1} setzt sich durch und bringt den Ball über die Linie.',
			'Der Eckball sorgt für Chaos im Strafraum. {sp1} nutzt den freien Ball und erzielt den Treffer.',
			'Nach mehreren Kontakten im Anschluss an die Ecke landet der Ball bei {sp1}, der entschlossen vollendet.',
			'Die Ecke wird nicht sauber geklärt. {sp1} übernimmt den zweiten Ball und trifft.',
			'Im Gedränge nach dem Eckstoß behält {sp1} die Übersicht und setzt den Ball ins Netz.',
			'Der Ball bleibt nach der Ecke gefährlich. {sp1} schaltet schneller als die Abwehr und vollendet.',
			'Aus der Eckballsituation entsteht ein freier Abschluss für {sp1}. Der Versuch schlägt ein.',
			'Die Abwehr kann die Ecke nur unzureichend klären. {sp1} nutzt die Fortsetzung zum Tor.',
			'Zweiter Ball nach der Ecke, sofortiger Abschluss: {sp1} trifft ohne direkt zurechenbare Vorlage.'
		);
		$stmt = $db->connection->prepare(
			"INSERT INTO `spiel_text` (`aktion`,`nachricht`,`competition_type`,`competition_phase`,`active`,`selection_weight`,`variant_group`) "
			. "SELECT 'Ecke_Tor',?,'all','all',1,120,'corner_no_assist' FROM DUAL WHERE NOT EXISTS "
			. "(SELECT 1 FROM `spiel_text` WHERE `aktion`='Ecke_Tor' AND `nachricht`=? LIMIT 1)"
		);
		if (!$stmt) {
			throw new RuntimeException('Rollensichere Eckballtexte konnten nicht vorbereitet werden: ' . $db->connection->error);
		}
		$message = '';
		$duplicate = '';
		$stmt->bind_param('ss', $message, $duplicate);
		foreach ($texts as $message) {
			$duplicate = $message;
			if (!$stmt->execute()) {
				$stmt->close();
				throw new RuntimeException('Rollensicherer Eckballtext konnte nicht gespeichert werden: ' . $db->connection->error);
			}
		}
		$stmt->close();
	}

	private static function migrateMatchcenterVisibleEvents(DbConnection $db) {
		self::migratePlaystyleBehaviorAndRoleSafeTicker($db);
		$texts = array(
			'{sp1} erkennt die ungeordnete Defensive und führt den Freistoß sofort auf {sp2} aus.',
			'Keine lange Vorbereitung: {sp1} spielt den Freistoß schnell zu {sp2}.',
			'{sp1} wartet den Pfiff ab und bringt den Ball direkt zu {sp2} wieder ins Spiel.',
			'Die Abwehr sortiert sich noch, da hat {sp1} den Freistoß bereits auf {sp2} ausgeführt.',
			'{sp1} entscheidet sich gegen eine Hereingabe und findet {sp2} mit einem schnellen Zuspiel.',
			'Schnelle Freistoßvariante von {sp1}: {sp2} erhält den Ball, bevor die Defensive vollständig steht.',
			'{sp1} hält das Tempo hoch und führt den Freistoß kurz auf {sp2} aus.',
			'Der ruhende Ball ist sofort wieder im Spiel. {sp1} bedient {sp2} mit der schnellen Ausführung.',
			'{sp1} sieht den freien Mitspieler und spielt den Freistoß ohne Verzögerung zu {sp2}.',
			'Mit einem kurzen Freistoß setzt {sp1} den Angriff über {sp2} unmittelbar fort.',
			'{sp1} nutzt den Moment und schickt {sp2} mit einer schnellen Freistoßausführung nach vorne.',
			'Der Schiedsrichter gibt den Ball frei. {sp1} reagiert sofort und passt zu {sp2}.',
			'{sp1} führt den Freistoß überraschend schnell aus, {sp2} nimmt das Zuspiel auf.',
			'Noch während sich der Gegner ordnet, bringt {sp1} den Freistoß auf {sp2} ins Spiel.',
			'{sp1} wählt die kurze Lösung und setzt {sp2} mit dem Freistoß ein.',
			'Ein schneller Neustart: {sp1} spielt den Freistoß flach zu {sp2}.'
		);
		$stmt = $db->connection->prepare(
			"INSERT INTO `spiel_text` (`aktion`,`nachricht`,`competition_type`,`competition_phase`,`active`,`selection_weight`,`variant_group`,`length_type`,`intensity`,`context_version`) "
			. "SELECT 'Freistoss_Schnell_Ausgefuehrt',?,'all','all',1,120,'quick_restart','short','normal',1 FROM DUAL WHERE NOT EXISTS "
			. "(SELECT 1 FROM `spiel_text` WHERE `aktion`='Freistoss_Schnell_Ausgefuehrt' AND `nachricht`=? LIMIT 1)"
		);
		if (!$stmt) {
			throw new RuntimeException('Texte für schnelle Freistöße konnten nicht vorbereitet werden: ' . $db->connection->error);
		}
		$message = '';
		$duplicate = '';
		$stmt->bind_param('ss', $message, $duplicate);
		foreach ($texts as $message) {
			$duplicate = $message;
			if (!$stmt->execute()) {
				$stmt->close();
				throw new RuntimeException('Text für einen schnellen Freistoß konnte nicht gespeichert werden: ' . $db->connection->error);
			}
		}
		$stmt->close();
	}

	private static function migrateLivetickerSceneExpansion(DbConnection $db) {
		self::migrateMatchcenterVisibleEvents($db);
		self::loadClass('LivetickerBundledTextSeeder', 'classes/services/LivetickerBundledTextSeeder.class.php');
		$installed = LivetickerBundledTextSeeder::migrateBundledTexts($db);
		if ((int) $installed < LivetickerBundledTextSeeder::EXPECTED_TEXT_COUNT
				|| LivetickerBundledTextSeeder::EXPECTED_CATEGORY_COUNT < 209) {
			throw new RuntimeException('Das erweiterte Liveticker-Szenenpaket ist unvollständig.');
		}
	}

	private static function migrateTacticalAiAnalytics(DbConnection $db) {
		self::verifyTables($db, array('spiel'));
		$columns = array(
			'home_formation_preset' => "varchar(40) NOT NULL DEFAULT '' AFTER `home_setup`",
			'gast_formation_preset' => "varchar(40) NOT NULL DEFAULT '' AFTER `gast_setup`"
		);
		foreach ($columns as $column => $definition) {
			$escaped = $db->connection->real_escape_string($column);
			$result = @$db->connection->query("SHOW COLUMNS FROM `spiel` LIKE '" . $escaped . "'");
			$exists = $result && (int) $result->num_rows > 0;
			if ($result) $result->free();
			if (!$exists && !$db->connection->query("ALTER TABLE `spiel` ADD COLUMN `" . $column . "` " . $definition)) {
				throw new RuntimeException('Taktik-Analysespalte konnte nicht angelegt werden: ' . $db->connection->error);
			}
		}
		self::verifyColumns($db, array(array('spiel','home_formation_preset'), array('spiel','gast_formation_preset')));
		if (class_exists('MatchesDataService')) MatchesDataService::resetSpielSchemaRuntimeCache();
	}

	private static function migrateTacticalLiveticker(DbConnection $db) {
		if (self::isMigrationApplied($db, self::TACTICAL_LIVETICKER_MIGRATION)) {
			return;
		}
		self::loadClass('LivetickerBundledTextSeeder', 'classes/services/LivetickerBundledTextSeeder.class.php');
		$installed = LivetickerBundledTextSeeder::migrateBundledTexts($db);
		if ((int) $installed < 11818
				|| LivetickerBundledTextSeeder::EXPECTED_CATEGORY_COUNT < 268) {
			throw new RuntimeException('Das Taktik-Livetickerpaket ist unvollständig oder nicht in der erwarteten Version.');
		}
	}

	private static function migrateLivetickerPhaseContextRefresh(DbConnection $db) {
		if (self::isMigrationApplied($db, self::LIVETICKER_PHASE_CONTEXT_REFRESH_MIGRATION)) {
			return;
		}
		self::migrateTacticalLiveticker($db);
		self::loadClass('LivetickerBundledTextSeeder', 'classes/services/LivetickerBundledTextSeeder.class.php');
		$installed = LivetickerBundledTextSeeder::migrateBundledTexts($db);
		if ((int) $installed < 11818
				|| LivetickerBundledTextSeeder::EXPECTED_CATEGORY_COUNT < 268) {
			throw new RuntimeException('Das Spielphasen-/Kontextpaket wurde nicht vollständig bestätigt.');
		}
		LivetickerBundledTextSeeder::repairDirectionalContext($db);
	}

	private static function migrateLivetickerTreatmentInjuries(DbConnection $db) {
		if (self::isMigrationApplied($db, self::LIVETICKER_TREATMENT_INJURY_MIGRATION)) {
			return;
		}
		self::migrateLivetickerPhaseContextRefresh($db);
		self::loadClass('LivetickerBundledTextSeeder', 'classes/services/LivetickerBundledTextSeeder.class.php');
		$installed = LivetickerBundledTextSeeder::migrateBundledTexts($db);
		if ((int) $installed !== LivetickerBundledTextSeeder::EXPECTED_TEXT_COUNT
				|| LivetickerBundledTextSeeder::EXPECTED_CATEGORY_COUNT < 277) {
			throw new RuntimeException(
				'Das Behandlung-/Verletzungspaket wurde nicht vollständig bestätigt: installiert '
				. (int) $installed . '/' . LivetickerBundledTextSeeder::EXPECTED_TEXT_COUNT
				. ', Kategorien-Soll mindestens 277, aktueller Sollwert '
				. LivetickerBundledTextSeeder::EXPECTED_CATEGORY_COUNT
				. ', Textpack ' . LivetickerBundledTextSeeder::TEXT_PACK_MIGRATION_ID . '.'
			);
		}
		LivetickerBundledTextSeeder::repairDirectionalContext($db);
	}

	private static function migrateMedicalInjuryContext(DbConnection $db) {
		if (self::isMigrationApplied($db, self::MEDICAL_INJURY_CONTEXT_MIGRATION)) {
			return;
		}
		self::migrateLivetickerTreatmentInjuries($db);
		self::loadClass('InjuriesDataService', 'classes/services/InjuriesDataService.class.php');
		InjuriesDataService::ensureSchema($db);
		InjuriesDataService::seedInjuryMedicalContextDefaults($db);
		self::loadClass('LivetickerBundledTextSeeder', 'classes/services/LivetickerBundledTextSeeder.class.php');
		$installed = LivetickerBundledTextSeeder::migrateBundledTexts($db);
		if ((int) $installed !== LivetickerBundledTextSeeder::EXPECTED_TEXT_COUNT
				|| LivetickerBundledTextSeeder::EXPECTED_CATEGORY_COUNT < 285) {
			throw new RuntimeException(
				'Das medizinische Behandlung-/Verletzungspaket wurde nicht vollständig bestätigt: installiert '
				. (int) $installed . '/' . LivetickerBundledTextSeeder::EXPECTED_TEXT_COUNT
				. ', Kategorien-Soll mindestens 285, aktueller Sollwert '
				. LivetickerBundledTextSeeder::EXPECTED_CATEGORY_COUNT
				. ', Textpack ' . LivetickerBundledTextSeeder::TEXT_PACK_MIGRATION_ID . '.'
			);
		}
		LivetickerBundledTextSeeder::repairDirectionalContext($db);
	}

	private static function migrateSprintKeeperMedical(DbConnection $db) {
		if (self::isMigrationApplied($db, self::SPRINT_KEEPER_MEDICAL_MIGRATION)) {
			return;
		}
		self::migrateMedicalInjuryContext($db);
		self::loadClass('InjuriesDataService', 'classes/services/InjuriesDataService.class.php');
		InjuriesDataService::ensureSchema($db);
		InjuriesDataService::seedInjuryMedicalContextDefaults($db);
		self::loadClass('LivetickerBundledTextSeeder', 'classes/services/LivetickerBundledTextSeeder.class.php');
		$installed = LivetickerBundledTextSeeder::migrateBundledTexts($db);
		if ((int) $installed !== LivetickerBundledTextSeeder::EXPECTED_TEXT_COUNT
				|| LivetickerBundledTextSeeder::EXPECTED_CATEGORY_COUNT < 313) {
			throw new RuntimeException(
				'Das Sprintduell-/Torwart-Medical-Paket wurde nicht vollständig bestätigt: installiert '
				. (int) $installed . '/' . LivetickerBundledTextSeeder::EXPECTED_TEXT_COUNT
				. ', Kategorien-Soll mindestens 313, aktueller Sollwert '
				. LivetickerBundledTextSeeder::EXPECTED_CATEGORY_COUNT
				. ', Textpack ' . LivetickerBundledTextSeeder::TEXT_PACK_MIGRATION_ID . '.'
			);
		}
		LivetickerBundledTextSeeder::repairDirectionalContext($db);
	}

	private static function migrateCornerFollowupRestart(DbConnection $db) {
		self::migrateSprintKeeperMedical($db);
		self::loadClass('LivetickerBundledTextSeeder', 'classes/services/LivetickerBundledTextSeeder.class.php');
		$installed = LivetickerBundledTextSeeder::migrateBundledTexts($db);
		if ((int) $installed !== LivetickerBundledTextSeeder::EXPECTED_TEXT_COUNT
				|| LivetickerBundledTextSeeder::EXPECTED_CATEGORY_COUNT < 319) {
			throw new RuntimeException('Das Eckball-Folgepaket wurde nicht vollständig bestätigt.');
		}
		LivetickerBundledTextSeeder::repairDirectionalContext($db);
	}

	private static function migrateLivetickerTraceRepair(DbConnection $db) {
		self::migrateCornerFollowupRestart($db);
		self::loadClass('LivetickerBundledTextSeeder', 'classes/services/LivetickerBundledTextSeeder.class.php');
		LivetickerBundledTextSeeder::repairTraceSpecificTexts($db);
		LivetickerBundledTextSeeder::repairDirectionalContext($db);
	}

	private static function migrateVarHandballFoulPenaltyChain(DbConnection $db) {
		self::migrateLivetickerTraceRepair($db);
		self::loadClass('LivetickerBundledTextSeeder', 'classes/services/LivetickerBundledTextSeeder.class.php');
		$installed = LivetickerBundledTextSeeder::migrateBundledTexts($db);
		if ((int) $installed !== LivetickerBundledTextSeeder::EXPECTED_TEXT_COUNT
				|| LivetickerBundledTextSeeder::EXPECTED_CATEGORY_COUNT < 333) {
			throw new RuntimeException(
				'Das VAR-Handspiel-/Foul-Elfmeterpaket wurde nicht vollständig bestätigt: installiert '
				. (int) $installed . '/' . LivetickerBundledTextSeeder::EXPECTED_TEXT_COUNT
				. ', Kategorien-Soll ' . LivetickerBundledTextSeeder::EXPECTED_CATEGORY_COUNT
				. ', Textpack ' . LivetickerBundledTextSeeder::TEXT_PACK_MIGRATION_ID . '.'
			);
		}
		LivetickerBundledTextSeeder::repairDirectionalContext($db);
		LivetickerBundledTextSeeder::repairTraceSpecificTexts($db);
	}

	private static function migrateLivetickerEditorialQuality(DbConnection $db) {
		self::migrateVarHandballFoulPenaltyChain($db);
		self::loadClass('LivetickerBundledTextSeeder', 'classes/services/LivetickerBundledTextSeeder.class.php');
		$installed = LivetickerBundledTextSeeder::migrateBundledTexts($db);
		if ((int) $installed !== LivetickerBundledTextSeeder::EXPECTED_TEXT_COUNT
				|| LivetickerBundledTextSeeder::EXPECTED_CATEGORY_COUNT < 333) {
			throw new RuntimeException('Die redaktionelle Liveticker-Bereinigung wurde nicht vollständig bestätigt.');
		}
		LivetickerBundledTextSeeder::repairEditorialFillerTexts($db);
		LivetickerBundledTextSeeder::repairDirectionalContext($db);
	}

	private static function migrateLivetickerRoleTextQuality(DbConnection $db) {
		self::migrateLivetickerEditorialQuality($db);
		self::loadClass('LivetickerBundledTextSeeder', 'classes/services/LivetickerBundledTextSeeder.class.php');
		$installed = LivetickerBundledTextSeeder::migrateBundledTexts($db);
		if ((int) $installed !== LivetickerBundledTextSeeder::EXPECTED_TEXT_COUNT
				|| LivetickerBundledTextSeeder::EXPECTED_CATEGORY_COUNT < 333) {
			throw new RuntimeException('Die kontextsichere Rollen- und Textbereinigung wurde nicht vollständig bestätigt.');
		}
		LivetickerBundledTextSeeder::repairEditorialFillerTexts($db);
		LivetickerBundledTextSeeder::repairTraceSpecificTexts($db);
		LivetickerBundledTextSeeder::repairDirectionalContext($db);
	}

	private static function migrateLivetickerVariationQuality(DbConnection $db) {
		self::migrateLivetickerRoleTextQuality($db);
		self::loadClass('LivetickerBundledTextSeeder', 'classes/services/LivetickerBundledTextSeeder.class.php');
		$installed = LivetickerBundledTextSeeder::migrateBundledTexts($db);
		if ((int) $installed !== LivetickerBundledTextSeeder::EXPECTED_TEXT_COUNT
				|| LivetickerBundledTextSeeder::EXPECTED_CATEGORY_COUNT < 333) {
			throw new RuntimeException('Die Liveticker-Auswahl- und Variationsbereinigung wurde nicht vollständig bestätigt.');
		}
		LivetickerBundledTextSeeder::repairEditorialFillerTexts($db);
		LivetickerBundledTextSeeder::repairTraceSpecificTexts($db);
		LivetickerBundledTextSeeder::repairSelectionQualityTexts($db);
		LivetickerBundledTextSeeder::repairDirectionalContext($db);
	}

	private static function migrateLiveMatch2(DbConnection $db) {
		self::verifyTables($db, array('spiel', 'spiel_text'));
		$columns = array(
			'first_half_stoppage_minutes' => 'tinyint(3) unsigned NOT NULL DEFAULT 0',
			'extra_first_half_stoppage_minutes' => 'tinyint(3) unsigned NOT NULL DEFAULT 0',
			'live_pause_until' => 'int(10) unsigned NOT NULL DEFAULT 0',
		);
		foreach ($columns as $column => $definition) {
			$escaped = $db->connection->real_escape_string($column);
			$result = @$db->connection->query("SHOW COLUMNS FROM `spiel` LIKE '" . $escaped . "'");
			$exists = $result && (int) $result->num_rows > 0;
			if ($result) $result->free();
			if (!$exists && !$db->connection->query(
				"ALTER TABLE `spiel` ADD COLUMN `" . $column . "` " . $definition
			)) {
				throw new RuntimeException('Live-Match-2.0-Spalte ' . $column . ' konnte nicht angelegt werden: '
					. $db->connection->error);
			}
		}
		self::verifyColumns($db, array(
			array('spiel', 'first_half_stoppage_minutes'),
			array('spiel', 'extra_first_half_stoppage_minutes'),
			array('spiel', 'live_pause_until'),
		));
		if (class_exists('MatchesDataService')) {
			MatchesDataService::resetSpielSchemaRuntimeCache();
		}
		self::loadClass('LivetickerBundledTextSeeder', 'classes/services/LivetickerBundledTextSeeder.class.php');
		$installed = LivetickerBundledTextSeeder::migrateBundledTexts($db);
		if ((int) $installed !== LivetickerBundledTextSeeder::EXPECTED_TEXT_COUNT
				|| LivetickerBundledTextSeeder::EXPECTED_CATEGORY_COUNT < 346) {
			throw new RuntimeException('Live-Match 2.0 und sein Textpaket wurden nicht vollständig bestätigt.');
		}
		LivetickerBundledTextSeeder::repairEditorialFillerTexts($db);
		LivetickerBundledTextSeeder::repairTraceSpecificTexts($db);
		LivetickerBundledTextSeeder::repairSelectionQualityTexts($db);
		LivetickerBundledTextSeeder::repairDirectionalContext($db);

		$actions = array(
			'Formation_Geaendert', 'Formation_Position_Geaendert', 'Formation_Mehrere_Positionen_Geaendert',
			'Auswechslung_Vorbereitung', 'Auswechslung_Vorbereitung_Taktisch',
			'Auswechslung_Vorbereitung_Verletzung', 'Auswechslung_Vorbereitung_Doppelwechsel',
			'Auswechslung_Vorbereitung_Dreifachwechsel', 'Nachspielzeit_Erste_Halbzeit',
			'Nachspielzeit_Zweite_Halbzeit', 'Nachspielzeit_Verlaengerung_Erste_Haelfte',
			'Nachspielzeit_Verlaengerung_Zweite_Haelfte', 'Nachspielzeit_Verlaengert',
		);
		$quoted = array();
		foreach ($actions as $action) {
			$quoted[] = "'" . $db->connection->real_escape_string($action) . "'";
		}
		$result = $db->connection->query(
			"SELECT `aktion`,COUNT(*) AS c FROM `spiel_text` WHERE `active`=1 "
			. "AND `aktion` IN (" . implode(',', $quoted) . ") GROUP BY `aktion`"
		);
		$counts = array();
		while ($result && ($row = $result->fetch_assoc())) {
			$counts[(string) $row['aktion']] = (int) $row['c'];
		}
		if ($result) $result->free();
		foreach ($actions as $action) {
			if (($counts[$action] ?? 0) !== 50) {
				throw new RuntimeException('Live-Match 2.0 ist unvollständig: ' . $action
					. ' besitzt ' . (int) ($counts[$action] ?? 0) . ' statt 50 aktiven Texten.');
			}
		}
	}

	private static function migrateLiveMatchPresenter(DbConnection $db) {
		self::verifyTables($db, array('spiel', 'matchreport'));
		$spielColumns = array(
			'live_presentation_started_at' => 'int(10) unsigned NOT NULL DEFAULT 0',
			'live_presented_minute' => 'smallint(5) unsigned NOT NULL DEFAULT 0',
			'live_presented_home_goals' => 'smallint(5) unsigned NOT NULL DEFAULT 0',
			'live_presented_guest_goals' => 'smallint(5) unsigned NOT NULL DEFAULT 0',
			'live_presentation_finished' => 'tinyint(1) unsigned NOT NULL DEFAULT 0',
		);
		$reportColumns = array(
			'live_visible_at' => 'int(10) unsigned NOT NULL DEFAULT 0',
			'live_presented_at' => 'int(10) unsigned NOT NULL DEFAULT 0',
		);
		foreach (array('spiel' => $spielColumns, 'matchreport' => $reportColumns) as $table => $columns) {
			foreach ($columns as $column => $definition) {
				$escaped = $db->connection->real_escape_string($column);
				$result = @$db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $escaped . "'");
				$exists = $result && $result->num_rows > 0;
				if ($result) $result->free();
				if (!$exists && !$db->connection->query("ALTER TABLE `" . $table . "` ADD COLUMN `" . $column . "` " . $definition)) {
					throw new RuntimeException('Live-Presenter-Spalte ' . $table . '.' . $column
						. ' konnte nicht angelegt werden: ' . $db->connection->error);
				}
			}
		}
		$index = @$db->connection->query("SHOW INDEX FROM `matchreport` WHERE Key_name='idx_matchreport_live_queue'");
		$indexExists = $index && $index->num_rows > 0;
		if ($index) $index->free();
		if (!$indexExists) {
			if (!$db->connection->query("ALTER TABLE `matchreport` ADD KEY `idx_matchreport_live_queue` (`match_id`,`live_visible_at`,`id`)")) {
				throw new RuntimeException('Live-Match-Queue-Index konnte nicht angelegt werden: ' . $db->connection->error);
			}
		}
		self::verifyColumns($db, array(
			array('spiel', 'live_presentation_started_at'),
			array('spiel', 'live_presented_minute'),
			array('spiel', 'live_presented_home_goals'),
			array('spiel', 'live_presented_guest_goals'),
			array('spiel', 'live_presentation_finished'),
			array('matchreport', 'live_visible_at'),
			array('matchreport', 'live_presented_at'),
		));
		$now = time();
		$db->connection->query("UPDATE `spiel` SET `live_presentation_finished`=1,`live_presented_minute`=`minutes`,"
			. "`live_presented_home_goals`=`home_tore`,`live_presented_guest_goals`=`gast_tore` WHERE `berechnet`='1'");
		$db->connection->query("UPDATE `matchreport` R INNER JOIN `spiel` M ON M.`id`=R.`match_id` "
			. "SET R.`live_visible_at`=" . $now . ",R.`live_presented_at`=" . $now . " WHERE M.`berechnet`='1'");
		// Do not replay the first half of a match that was already live during deployment.
		$db->connection->query("UPDATE `spiel` SET `live_presentation_started_at`=GREATEST(`datum`,"
			. $now . "-(`minutes`*10)),`live_presented_minute`=`minutes`,"
			. "`live_presented_home_goals`=`home_tore`,`live_presented_guest_goals`=`gast_tore` "
			. "WHERE `berechnet`!='1' AND `minutes`>0");
		$db->connection->query("UPDATE `matchreport` R INNER JOIN `spiel` M ON M.`id`=R.`match_id` "
			. "SET R.`live_visible_at`=" . $now . ",R.`live_presented_at`=" . $now
			. " WHERE M.`berechnet`!='1' AND M.`minutes`>0");
		if (class_exists('MatchesDataService')) MatchesDataService::resetSpielSchemaRuntimeCache();
		if (class_exists('LiveMatchPresentationService')) LiveMatchPresentationService::resetSchemaCache();
		self::loadClass('JobSchedulerService', 'classes/services/JobSchedulerService.class.php');
		if (class_exists('JobSchedulerService') && JobSchedulerService::isInstalled($db)) {
			JobSchedulerService::syncDefinitions($db);
		}
	}

	private static function migrateLiveMatchRuntimeRepair(DbConnection $db) {
		self::loadClass('JobSchedulerService', 'classes/services/JobSchedulerService.class.php');
		if (class_exists('JobSchedulerService') && JobSchedulerService::isInstalled($db)) {
			JobSchedulerService::syncDefinitions($db);
			foreach (array('sim', 'livepresent') as $jobId) {
				$db->queryUpdate(array(
					'enabled' => '1',
					'status' => 'idle',
					'consecutive_failures' => '0',
					'last_error' => '',
					'locked_until' => '0',
					'lock_token' => '',
					'next_run_at' => (string) time(),
				), JobSchedulerService::TABLE_STATE, "job_id = '%s'", $jobId);
			}
		}
		if (self::migrationTableExists($db, 'core_domain_event') && self::migrationTableExists($db, 'core_domain_event_handler')) {
			$db->connection->query("UPDATE `core_domain_event_handler` SET `status`='failed',`attempts`=0,`locked_at`=0,`last_error`='' "
				. "WHERE `handler_key`='transfer.veteran-join' AND `status`!='completed'");
			$db->connection->query("UPDATE `core_domain_event` E INNER JOIN `core_domain_event_handler` H ON H.`event_id`=E.`id` "
				. "SET E.`status`='pending',E.`attempts`=0,E.`next_attempt_at`=0,E.`last_error`='' "
				. "WHERE H.`handler_key`='transfer.veteran-join' AND H.`status`!='completed'");
		}
		if (self::migrationTableExists($db, 'core_application_error')) {
			$db->connection->query("UPDATE `core_application_error` SET `status`='resolved',`retryable`=0,`next_retry_at`=0 "
				. "WHERE `status`='open' AND ((`operation`='livepresent' AND `technical_message` LIKE '%LiveMatchPresenterJob%') "
				. "OR (`operation`='sim' AND `technical_message` LIKE '%Unknown format specifier%O%') "
				. "OR (`operation`='sim' AND `technical_message` LIKE '%Liveticker-Textpaket ist unvollständig%209 Kategorien%10918 Texte%') "
				. "OR (`operation`='sim' AND `technical_message` LIKE '%Sprintduell-/Torwart-Medical-Paket%erwartet 560 Texte%gefunden 0%') "
				. "OR (`technical_message` LIKE '%Unknown column %fanbeliebtheit%in %field list%'))");
		}
	}

	private static function migrateLiveMatchQueueSync(DbConnection $db) {
		self::verifyTables($db, array('spiel', 'matchreport'));
		$result = @$db->connection->query("SHOW COLUMNS FROM `spiel` LIKE 'live_last_poll_at'");
		$exists = $result && $result->num_rows > 0;
		if ($result) $result->free();
		if (!$exists && !$db->connection->query("ALTER TABLE `spiel` ADD COLUMN `live_last_poll_at` int(10) unsigned NOT NULL DEFAULT 0")) {
			throw new RuntimeException('Live-Poll-Zeitstempel konnte nicht angelegt werden: ' . $db->connection->error);
		}
		self::verifyColumns($db, array(array('spiel', 'live_last_poll_at')));
		if (class_exists('MatchesDataService')) MatchesDataService::resetSpielSchemaRuntimeCache();
		if (class_exists('LiveMatchRuntimeService')) LiveMatchRuntimeService::resetSchemaCache();
		if (self::migrationTableExists($db, 'core_application_error')) {
			$db->connection->query("UPDATE `core_application_error` SET `status`='resolved',`retryable`=0,`next_retry_at`=0 "
				. "WHERE `status`='open' AND `operation` IN ('sim','livepresent') AND ("
				. "`technical_message` LIKE '%Unknown format specifier%O%' OR "
				. "`technical_message` LIKE '%LiveMatchPresenterJob%' OR "
				. "`technical_message` LIKE '%Sprintduell-/Torwart-Medical-Paket%' OR "
				. "`technical_message` LIKE '%Liveticker-Textpaket ist unvollständig%')");
		}
		self::loadClass('JobSchedulerService', 'classes/services/JobSchedulerService.class.php');
		if (class_exists('JobSchedulerService') && JobSchedulerService::isInstalled($db)) {
			JobSchedulerService::syncDefinitions($db);
		}
	}

	private static function migrateMatchDecisionSchemaRepair(DbConnection $db) {
		self::verifyTables($db, array('spiel'));
		$columns = array(
			'home_corner_left_player' => 'int(10) DEFAULT NULL',
			'home_corner_right_player' => 'int(10) DEFAULT NULL',
			'home_freekick_left_player' => 'int(10) DEFAULT NULL',
			'home_freekick_right_player' => 'int(10) DEFAULT NULL',
			'home_penalty_player' => 'int(10) DEFAULT NULL',
			'gast_corner_left_player' => 'int(10) DEFAULT NULL',
			'gast_corner_right_player' => 'int(10) DEFAULT NULL',
			'gast_freekick_left_player' => 'int(10) DEFAULT NULL',
			'gast_freekick_right_player' => 'int(10) DEFAULT NULL',
			'gast_penalty_player' => 'int(10) DEFAULT NULL',
			'winner_team_id' => 'int(10) NOT NULL DEFAULT 0',
			'nationalteam_tournament_id' => 'int(10) NOT NULL DEFAULT 0',
			'neutral_venue' => 'tinyint(1) NOT NULL DEFAULT 0',
			'decision_type' => "varchar(16) NOT NULL DEFAULT ''",
			'home_penalty_goals' => 'smallint(5) unsigned NOT NULL DEFAULT 0',
			'gast_penalty_goals' => 'smallint(5) unsigned NOT NULL DEFAULT 0',
			'home_goals_after_90' => 'smallint(5) unsigned NOT NULL DEFAULT 0',
			'gast_goals_after_90' => 'smallint(5) unsigned NOT NULL DEFAULT 0',
			'home_goals_after_120' => 'smallint(5) unsigned NOT NULL DEFAULT 0',
			'gast_goals_after_120' => 'smallint(5) unsigned NOT NULL DEFAULT 0',
			'regular_time_end_minute' => 'smallint(5) unsigned NOT NULL DEFAULT 0',
			'extra_time_end_minute' => 'smallint(5) unsigned NOT NULL DEFAULT 0',
			'source_home' => "varchar(32) NOT NULL DEFAULT ''",
			'source_away' => "varchar(32) NOT NULL DEFAULT ''",
			'winner_to_match_id' => 'int(10) NOT NULL DEFAULT 0',
			'loser_to_match_id' => 'int(10) NOT NULL DEFAULT 0',
		);
		$verification = array();
		foreach ($columns as $column => $definition) {
			$escaped = $db->connection->real_escape_string($column);
			$result = @$db->connection->query("SHOW COLUMNS FROM `spiel` LIKE '" . $escaped . "'");
			$exists = $result && (int) $result->num_rows > 0;
			if ($result) $result->free();
			if (!$exists && !$db->connection->query(
				"ALTER TABLE `spiel` ADD COLUMN `" . $column . "` " . $definition
			)) {
				throw new RuntimeException('Match-Entscheidungsspalte ' . $column
					. ' konnte nicht angelegt werden: ' . $db->connection->error);
			}
			$verification[] = array('spiel', $column);
		}
		self::verifyColumns($db, $verification);
		if (class_exists('MatchesDataService')) MatchesDataService::resetSpielSchemaRuntimeCache();
		if (class_exists('LiveMatchPresentationService')) LiveMatchPresentationService::resetSchemaCache();
		if (self::migrationTableExists($db, 'core_application_error')) {
			$db->connection->query("UPDATE `core_application_error` SET `status`='resolved',`retryable`=0,`next_retry_at`=0 "
				. "WHERE `status`='open' AND `technical_message` LIKE '%Unknown column %regular_time_end_minute%field list%'");
		}
	}

	private static function migrateMatchBehaviorLivePlan(DbConnection $db) {
		$schema = array(
			'aufstellung' => array(
				'tempo' => "varchar(12) NOT NULL DEFAULT 'normal'",
				'buildup_risk' => "varchar(12) NOT NULL DEFAULT 'balanced'",
				'defensive_width' => "varchar(12) NOT NULL DEFAULT 'normal'",
				'attacking_width' => "varchar(12) NOT NULL DEFAULT 'normal'",
				'management_lead' => "varchar(12) NOT NULL DEFAULT 'planned'",
				'management_trailing_70' => "varchar(12) NOT NULL DEFAULT 'planned'",
				'management_trailing_85' => "varchar(12) NOT NULL DEFAULT 'planned'",
			),
			'spiel' => array(
				'home_tempo' => "varchar(12) NOT NULL DEFAULT 'normal'",
				'home_buildup_risk' => "varchar(12) NOT NULL DEFAULT 'balanced'",
				'home_defensive_width' => "varchar(12) NOT NULL DEFAULT 'normal'",
				'home_attacking_width' => "varchar(12) NOT NULL DEFAULT 'normal'",
				'home_management_lead' => "varchar(12) NOT NULL DEFAULT 'planned'",
				'home_management_trailing_70' => "varchar(12) NOT NULL DEFAULT 'planned'",
				'home_management_trailing_85' => "varchar(12) NOT NULL DEFAULT 'planned'",
				'gast_tempo' => "varchar(12) NOT NULL DEFAULT 'normal'",
				'gast_buildup_risk' => "varchar(12) NOT NULL DEFAULT 'balanced'",
				'gast_defensive_width' => "varchar(12) NOT NULL DEFAULT 'normal'",
				'gast_attacking_width' => "varchar(12) NOT NULL DEFAULT 'normal'",
				'gast_management_lead' => "varchar(12) NOT NULL DEFAULT 'planned'",
				'gast_management_trailing_70' => "varchar(12) NOT NULL DEFAULT 'planned'",
				'gast_management_trailing_85' => "varchar(12) NOT NULL DEFAULT 'planned'",
			),
		);
		$verification = array();
		foreach ($schema as $table => $columns) {
			foreach ($columns as $column => $definition) {
				$escapedTable = $db->connection->real_escape_string($table);
				$escapedColumn = $db->connection->real_escape_string($column);
				$result = @$db->connection->query(
					"SHOW COLUMNS FROM `" . $escapedTable . "` LIKE '" . $escapedColumn . "'"
				);
				$exists = $result && (int) $result->num_rows > 0;
				if ($result) $result->free();
				if (!$exists && !$db->connection->query(
					"ALTER TABLE `" . $escapedTable . "` ADD COLUMN `" . $escapedColumn . "` " . $definition
				)) {
					throw new RuntimeException('Matchplan-Spalte ' . $table . '.' . $column
						. ' konnte nicht angelegt werden: ' . $db->connection->error);
				}
				$verification[] = array($table, $column);
			}
		}
		self::verifyColumns($db, $verification);
		if (class_exists('MatchesDataService') && method_exists('MatchesDataService', 'resetSpielSchemaRuntimeCache')) {
			MatchesDataService::resetSpielSchemaRuntimeCache();
		}
		if (class_exists('FormationDataService') && method_exists('FormationDataService', 'resetSchemaCache')) {
			FormationDataService::resetSchemaCache();
		}
	}

	/** Separate migration: never change the checksum of the already deployed V1 plan migration. */
	private static function migrateMatchAttackFocus(DbConnection $db) {
		$schema = array(
			'aufstellung' => array('attack_focus' => "varchar(12) NOT NULL DEFAULT 'balanced'"),
			'spiel' => array(
				'home_attack_focus' => "varchar(12) NOT NULL DEFAULT 'balanced'",
				'gast_attack_focus' => "varchar(12) NOT NULL DEFAULT 'balanced'",
			),
		);
		$verification = array();
		foreach ($schema as $table => $columns) {
			foreach ($columns as $column => $definition) {
				$escapedTable = $db->connection->real_escape_string($table);
				$escapedColumn = $db->connection->real_escape_string($column);
				$result = @$db->connection->query("SHOW COLUMNS FROM `" . $escapedTable . "` LIKE '" . $escapedColumn . "'");
				$exists = $result && (int) $result->num_rows > 0;
				if ($result) $result->free();
				if (!$exists && !$db->connection->query("ALTER TABLE `" . $escapedTable . "` ADD COLUMN `" . $escapedColumn . "` " . $definition)) {
					throw new RuntimeException('Angriffsfokus-Spalte ' . $table . '.' . $column . ' konnte nicht angelegt werden: ' . $db->connection->error);
				}
				$verification[] = array($table, $column);
			}
		}
		self::verifyColumns($db, $verification);
		if (class_exists('MatchesDataService') && method_exists('MatchesDataService', 'resetSpielSchemaRuntimeCache')) MatchesDataService::resetSpielSchemaRuntimeCache();
		if (class_exists('FormationDataService') && method_exists('FormationDataService', 'resetSchemaCache')) FormationDataService::resetSchemaCache();
	}

	private static function migrateLiveMatchPresentationSync(DbConnection $db) {
		// "Eingreifen" darf auch auf Installationen funktionieren, auf denen die
		// erste Reparaturmigration noch nicht oder nur teilweise gelaufen ist.
		self::migrateMatchDecisionSchemaRepair($db);

		$requiredLiveColumns = array(
			array('spiel', 'live_presentation_started_at'),
			array('spiel', 'live_presentation_finished'),
			array('matchreport', 'live_visible_at'),
			array('matchreport', 'live_presented_at'),
		);
		$liveSchemaReady = true;
		foreach ($requiredLiveColumns as $item) {
			$table = $db->connection->real_escape_string($item[0]);
			$column = $db->connection->real_escape_string($item[1]);
			$result = @$db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $column . "'");
			$exists = $result && $result->num_rows > 0;
			if ($result) $result->free();
			if (!$exists) {
				$liveSchemaReady = false;
				break;
			}
		}
		if ($liveSchemaReady) {
			$ids = array();
			$result = $db->connection->query(
				"SELECT `id` FROM `spiel` WHERE `live_presentation_finished`!=1 "
				. "AND `live_presentation_started_at`>`datum`+60 AND `datum`>0"
			);
			while ($result && ($row = $result->fetch_assoc())) {
				$ids[] = (int) $row['id'];
			}
			if ($result) $result->free();
			if (count($ids)) {
				$idList = implode(',', $ids);
				$db->connection->query(
					"UPDATE `matchreport` SET `live_visible_at`=0,`live_presented_at`=0 WHERE `match_id` IN (" . $idList . ")"
				);
				$db->connection->query(
					"UPDATE `spiel` SET `live_presentation_started_at`=`datum`,`live_presentation_finished`=0 WHERE `id` IN (" . $idList . ")"
				);
			}
		}
		if (class_exists('MatchesDataService')) MatchesDataService::resetSpielSchemaRuntimeCache();
		if (class_exists('LiveMatchPresentationService')) LiveMatchPresentationService::resetSchemaCache();
		if (class_exists('LiveMatchRuntimeService')) LiveMatchRuntimeService::resetSchemaCache();
		if (self::migrationTableExists($db, 'core_application_error')) {
			$db->connection->query("UPDATE `core_application_error` SET `status`='resolved',`retryable`=0,`next_retry_at`=0 "
				. "WHERE `status`='open' AND `technical_message` LIKE '%Unknown column %regular_time_end_minute%field list%'");
		}
		self::loadClass('JobSchedulerService', 'classes/services/JobSchedulerService.class.php');
		if (class_exists('JobSchedulerService') && JobSchedulerService::isInstalled($db)) {
			JobSchedulerService::syncDefinitions($db);
		}
	}

	private static function migrateTransfermarktRosterSync(DbConnection $db) {
		self::migrateImportGovernanceSchema($db);
		$result = @$db->connection->query("SHOW COLUMNS FROM `spieler` LIKE 'transfermarkt_player_id'");
		$exists = $result && $result->num_rows > 0;
		if ($result) $result->free();
		if (!$exists && !$db->connection->query("ALTER TABLE `spieler` ADD COLUMN `transfermarkt_player_id` INT(11) NOT NULL DEFAULT 0 AFTER `picture`")) {
			throw new RuntimeException('Transfermarkt-Spieler-ID konnte nicht angelegt werden: ' . $db->connection->error);
		}
		$index = @$db->connection->query("SHOW INDEX FROM `spieler` WHERE Key_name='idx_spieler_transfermarkt_player'");
		$hasIndex = $index && $index->num_rows > 0;
		if ($index) $index->free();
		if (!$hasIndex && !$db->connection->query("ALTER TABLE `spieler` ADD INDEX `idx_spieler_transfermarkt_player` (`transfermarkt_player_id`)")) {
			throw new RuntimeException('Index für Transfermarkt-Spieler-ID konnte nicht angelegt werden: ' . $db->connection->error);
		}
		self::verifyColumns($db, array(array('spieler', 'transfermarkt_player_id')));
		self::verifyTables($db, array(
			ImportGovernanceService::QUEUE_TABLE,
			ImportGovernanceService::QUEUE_ITEM_TABLE,
			ImportGovernanceService::MAPPING_TABLE
		));
	}

	private static function migrateFMInsidePlayerCache(DbConnection $db) {
		$sql = "CREATE TABLE IF NOT EXISTS `fminside_player_cache` ("
			. "`id` int(10) unsigned NOT NULL AUTO_INCREMENT,"
			. "`normalized_name` varchar(190) NOT NULL,"
			. "`player_name` varchar(190) NOT NULL DEFAULT '',"
			. "`fminside_player_id` varchar(32) NOT NULL DEFAULT '',"
			. "`player_url` varchar(255) NOT NULL DEFAULT '',"
			. "`rating` tinyint(3) unsigned NOT NULL DEFAULT 0,"
			. "`potential` tinyint(3) unsigned NOT NULL DEFAULT 0,"
			. "`player_json` mediumtext NULL,"
			. "`last_seen_at` int(10) unsigned NOT NULL DEFAULT 0,"
			. "PRIMARY KEY (`id`),"
			. "UNIQUE KEY `uq_fminside_cache_name_player` (`normalized_name`,`fminside_player_id`),"
			. "KEY `idx_fminside_cache_name` (`normalized_name`)"
			. ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
		if (!$db->connection->query($sql)) throw new RuntimeException('FMinside-Spielerindex konnte nicht angelegt werden: ' . $db->connection->error);
		self::verifyTables($db, array('fminside_player_cache'));
	}

	private static function migrateFtgWorldDataPack(DbConnection $db) {
		self::loadClass('LeagueDataService', 'classes/services/LeagueDataService.class.php');
		self::loadClass('FtgWorldDataPackService', 'classes/services/FtgWorldDataPackService.class.php');
		if (!class_exists('FtgWorldDataPackService', false)) throw new RuntimeException('FTG-Datenpaket konnte nicht geladen werden.');
		FtgWorldDataPackService::synchronize($db);
		self::verifyTables($db, array('liga', 'cup', 'competition_logo'));
	}

	private static function migrateFtgAwardAssetRepair(DbConnection $db) {
		self::loadClass('HallOfFameService', 'classes/services/HallOfFameService.class.php');
		self::loadClass('LeagueDataService', 'classes/services/LeagueDataService.class.php');
		self::loadClass('FtgWorldDataPackService', 'classes/services/FtgWorldDataPackService.class.php');
		if (!class_exists('HallOfFameService', false) || !class_exists('FtgWorldDataPackService', false)) throw new RuntimeException('FTG-Awardpaket konnte nicht geladen werden.');
		HallOfFameService::ensureSchema($db);
		FtgWorldDataPackService::synchronize($db);
		self::verifyTables($db, array('liga', 'cup', 'competition_logo', HallOfFameService::T_ICON));
	}

	private static function migrateCompetitionNewsBrandAiStability(DbConnection $db) {
		if (self::migrationTableExists($db, 'core_job_state')) {
			$columns = @$db->connection->query("SHOW COLUMNS FROM `core_job_state` LIKE 'policy_overridden'");
			$hasPolicy = $columns && $columns->num_rows > 0;
			if ($columns) $columns->free();
			$set = "`enabled`=1,`status`='idle',`next_run_at`=0,`locked_until`=0,`lock_token`='',`consecutive_failures`=0,`last_error`=NULL";
			if ($hasPolicy) $set .= ',`policy_overridden`=0';
			if (!$db->connection->query("UPDATE `core_job_state` SET " . $set . " WHERE `job_id`='autocnews'")) {
				throw new RuntimeException('Auto-News-Job konnte nicht aktiviert werden: ' . $db->connection->error);
			}
		}
		if (self::migrationTableExists($db, 'spiel')) {
			$q = @$db->connection->query("SELECT `id`,`pokalname` AS value FROM `spiel` WHERE `pokalname` REGEXP '[[:space:]][0-9]{4}$'");
			if ($q) {
				while ($row = $q->fetch_assoc()) {
					$clean = preg_replace('/\\s+[0-9]{4}$/u', '', trim((string) ($row['value'] ?? '')));
					if ($clean !== '') $db->queryUpdate(array('pokalname' => $clean), 'spiel', 'id = %d', (int) $row['id']);
				}
				$q->free();
			}
		}
		if (self::migrationTableExists($db, 'cup')) {
			$q = @$db->connection->query("SELECT `id`,`name` FROM `cup` WHERE `name` REGEXP '[[:space:]][0-9]{4}$'");
			if ($q) {
				while ($row = $q->fetch_assoc()) {
					$oldId = (int) ($row['id'] ?? 0);
					$clean = preg_replace('/\\s+[0-9]{4}$/u', '', trim((string) ($row['name'] ?? '')));
					if ($oldId < 1 || $clean === '') continue;
					$canonical = $db->querySelect('id', 'cup', "name = '%s' AND id != %d", array($clean, $oldId), 1);
					$canonicalRow = $canonical ? $canonical->fetch_array() : null;
					if ($canonical) $canonical->free();
					if ($canonicalRow) {
						$canonicalId = (int) $canonicalRow['id'];
						if (self::migrationTableExists($db, 'cup_round')) $db->connection->query("UPDATE `cup_round` SET `cup_id`=" . $canonicalId . " WHERE `cup_id`=" . $oldId);
						$db->connection->query("DELETE FROM `cup` WHERE `id`=" . $oldId);
					} else {
						$db->queryUpdate(array('name' => $clean), 'cup', 'id = %d', $oldId);
					}
				}
				$q->free();
			}
		}
		if (self::migrationTableExists($db, 'ai_transfer_targets')) {
			$db->connection->query("UPDATE `ai_transfer_targets` T INNER JOIN `spieler` P ON P.id=T.player_id SET T.status='expired',T.updated_at=UNIX_TIMESTAMP() WHERE T.status='open' AND P.last_team_change_date >= UNIX_TIMESTAMP()-(90*86400)");
		}
	}

	private static function migrateStadiumSanctionRecovery(DbConnection $db) {
		self::verifyTables($db, array('verein', 'liga', 'saison', 'spiel'));
		$create = "CREATE TABLE IF NOT EXISTS `stadium_sanction_league_recovery` ("
			. "`id` int(10) NOT NULL AUTO_INCREMENT,`team_id` int(10) NOT NULL,"
			. "`wrong_league_id` int(10) NOT NULL,`restored_league_id` int(10) NOT NULL,"
			. "`source_season_id` int(10) NOT NULL DEFAULT 0,`restored_at` int(11) NOT NULL DEFAULT 0,"
			. "PRIMARY KEY (`id`),UNIQUE KEY `uniq_stadium_recovery_team` (`team_id`)"
			. ") ENGINE=InnoDB DEFAULT CHARSET=utf8";
		if (!$db->connection->query($create)) {
			throw new RuntimeException('Wiederherstellungsprotokoll konnte nicht angelegt werden: ' . $db->connection->error);
		}
		$db->connection->query("DROP TEMPORARY TABLE IF EXISTS `tmp_stadium_league_recovery`");
		$sql = "CREATE TEMPORARY TABLE `tmp_stadium_league_recovery` AS "
			. "SELECT V.id AS team_id,V.liga_id AS wrong_league_id,"
			. "CAST(SUBSTRING_INDEX(GROUP_CONCAT(M.liga_id ORDER BY M.datum DESC,M.id DESC),',',1) AS UNSIGNED) AS restored_league_id,"
			. "MAX(M.saison_id) AS source_season_id FROM verein V "
			. "INNER JOIN spiel M ON (M.home_verein=V.id OR M.gast_verein=V.id) "
			. "INNER JOIN saison S ON S.id=M.saison_id AND S.beendet='1' "
			. "WHERE M.spieltyp='Ligaspiel' AND M.berechnet='1' GROUP BY V.id,V.liga_id "
			. "HAVING restored_league_id>0 AND restored_league_id<>wrong_league_id";
		if (!$db->connection->query($sql)) {
			throw new RuntimeException('Frühere Ligazugehörigkeiten konnten nicht bestimmt werden: ' . $db->connection->error);
		}
		$db->connection->query("INSERT IGNORE INTO stadium_sanction_league_recovery (team_id,wrong_league_id,restored_league_id,source_season_id,restored_at) SELECT team_id,wrong_league_id,restored_league_id,source_season_id,UNIX_TIMESTAMP() FROM tmp_stadium_league_recovery");
		if (!$db->connection->query("UPDATE verein V INNER JOIN tmp_stadium_league_recovery R ON R.team_id=V.id SET V.liga_id=R.restored_league_id")) {
			throw new RuntimeException('Ligazugehörigkeiten konnten nicht wiederhergestellt werden: ' . $db->connection->error);
		}
		if (self::migrationTableExists($db, 'federation_international_block')) {
			// Bis zu diesem Update erzeugte offene Infrastruktur-Sperren sind nicht
			// belastbar (KI wurde mitgeprueft). Saison 2 ist noch nicht gestartet.
			$db->connection->query("DELETE FROM federation_international_block WHERE consumed=0");
		}
		self::rebuildCompletedInternationalQualifications($db);
		$db->connection->query("DROP TEMPORARY TABLE IF EXISTS `tmp_stadium_league_recovery`");
	}

	private static function migrateSeasonCyclesAndInternationalSettings(DbConnection $db) {
		self::loadClass('HallOfFameService', 'classes/services/HallOfFameService.class.php');
		if (class_exists('HallOfFameService', false)) HallOfFameService::ensureSchema($db);
		$create = "CREATE TABLE IF NOT EXISTS `season_cycle` (`id` int(10) unsigned NOT NULL AUTO_INCREMENT,`name` varchar(64) NOT NULL,`start_date` int(11) NOT NULL DEFAULT 0,`planned_end_date` int(11) NOT NULL DEFAULT 0,`status` varchar(16) NOT NULL DEFAULT 'setup',`created_at` int(11) NOT NULL DEFAULT 0,`completed_at` int(11) NOT NULL DEFAULT 0,PRIMARY KEY (`id`),KEY `idx_season_cycle_status` (`status`,`id`),KEY `idx_season_cycle_name` (`name`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
		if (!$db->connection->query($create)) throw new RuntimeException('Saisonzyklen konnten nicht angelegt werden: '.$db->connection->error);
		self::addColumnIfMissing($db, 'saison', 'season_cycle_id', "int(10) unsigned NOT NULL DEFAULT 0 AFTER `id`");
		self::addColumnIfMissing($db, 'hall_of_fame_award_entry', 'season_cycle_id', "int(10) unsigned NOT NULL DEFAULT 0 AFTER `season_id`");
		self::addIndexIfMissing($db, 'saison', 'idx_saison_cycle', '`season_cycle_id`,`liga_id`');
		self::addIndexIfMissing($db, 'hall_of_fame_award_entry', 'idx_hof_entry_cycle', '`season_cycle_id`,`league_id`,`award_code`');
		$q=@$db->connection->query("SELECT name,MIN(id) min_id,MIN(CASE WHEN beendet='1' THEN 1 ELSE 0 END) all_done FROM saison WHERE season_cycle_id=0 GROUP BY name ORDER BY MIN(id)");
		if($q){while($row=$q->fetch_assoc()){
			$name=(string)$row['name']; $esc=$db->connection->real_escape_string($name); $done=(int)$row['all_done']===1;
			$db->queryInsert(array('name'=>substr($name,0,64),'start_date'=>'0','planned_end_date'=>'0','status'=>$done?'completed':'active','created_at'=>(string)getNowAsTimestamp(),'completed_at'=>$done?(string)getNowAsTimestamp():'0'),'season_cycle');
			$cid=(int)$db->getLastInsertedId(); $db->connection->query("UPDATE saison SET season_cycle_id=".$cid." WHERE name='".$esc."' AND season_cycle_id=0");
		} $q->free();}
		if (self::migrationTableExists($db,'hall_of_fame_award_entry')) $db->connection->query("UPDATE hall_of_fame_award_entry E INNER JOIN saison S ON S.id=E.season_id SET E.season_cycle_id=S.season_cycle_id WHERE E.season_cycle_id=0");
		if (class_exists('HallOfFameService', false)) HallOfFameService::repairGlobalAwardScopes($db);
		self::loadClass('InternationalCompetitionService','classes/services/InternationalCompetitionService.class.php');
		if(class_exists('InternationalCompetitionService',false)) {
			global $conf;
			$ruleMap = InternationalCompetitionService::getConfiguredRuleMap();
			$scanMax = 1;
			foreach (preg_split('/\s*;\s*/', $ruleMap) as $rulePart) {
				if (preg_match('/=\s*\d+\s*-\s*(\d+)$/', $rulePart, $ruleMatch)) $scanMax=max($scanMax,(int)$ruleMatch[1]);
			}
			if (class_exists('ConfigFileWriter')) {
				ConfigFileWriter::getInstance($conf)->saveSettings(array('intcomp_rank_rule_map'=>$ruleMap,'intcomp_rank_scan_max'=>$scanMax));
				$conf['intcomp_rank_rule_map']=$ruleMap;
				$conf['intcomp_rank_scan_max']=$scanMax;
			}
			$profile = InternationalCompetitionService::synchronizeLatestCompletedQualification($db,true);
			$counts = array_values(array_filter(array_map('intval', (array) ($profile['counts'] ?? array()))));
			if (count($counts) && class_exists('ConfigFileWriter')) {
				$teamCount = max($counts);
				ConfigFileWriter::getInstance($conf)->saveSettings(array('intcomp_teams_per_competition'=>$teamCount));
				$conf['intcomp_teams_per_competition']=$teamCount;
			}
		}
		self::verifyTables($db,array('season_cycle','saison','hall_of_fame_award_entry'));
	}

	private static function migrateSponsorPortfolioSystem(DbConnection $db) {
		self::verifyTables($db, array('sponsor', 'verein'));
		$sponsorColumns = array(
			'sponsor_type' => "varchar(24) NOT NULL DEFAULT 'main'",
			'league_level' => "tinyint(3) NOT NULL DEFAULT 0",
			'source_type' => "varchar(16) NOT NULL DEFAULT 'custom'",
			'country_code' => "varchar(8) NOT NULL DEFAULT ''",
			'is_global' => "tinyint(1) NOT NULL DEFAULT 1",
			'base_amount' => "int(10) NOT NULL DEFAULT 0",
			'bonus_draw' => "int(10) NOT NULL DEFAULT 0",
			'bonus_loss' => "int(10) NOT NULL DEFAULT 0",
			'bonus_goal' => "int(10) NOT NULL DEFAULT 0",
			'bonus_clean_sheet' => "int(10) NOT NULL DEFAULT 0",
			'bonus_top5' => "int(10) NOT NULL DEFAULT 0",
			'bonus_international' => "int(10) NOT NULL DEFAULT 0",
			'bonus_cl' => "int(10) NOT NULL DEFAULT 0",
			'bonus_el' => "int(10) NOT NULL DEFAULT 0",
			'bonus_cup' => "int(10) NOT NULL DEFAULT 0",
			'min_contract_seasons' => "tinyint(3) NOT NULL DEFAULT 1",
			'max_contract_seasons' => "tinyint(3) NOT NULL DEFAULT 10",
			'max_platz' => "tinyint(3) NOT NULL DEFAULT 0",
			'target_placement' => "tinyint(3) NOT NULL DEFAULT 5",
			'negotiation_profile' => "varchar(16) NOT NULL DEFAULT 'normal'"
		);
		foreach ($sponsorColumns as $column => $definition) self::addColumnIfMissing($db, 'sponsor', $column, $definition);

		$contractSql = "CREATE TABLE IF NOT EXISTS `club_sponsor_contract` ("
			. "`id` int(10) NOT NULL AUTO_INCREMENT,`club_id` int(10) NOT NULL,`sponsor_id` int(10) NOT NULL,"
			. "`slot_type` varchar(24) NOT NULL,`slot_index` tinyint(3) NOT NULL DEFAULT 1,`start_season_id` int(10) NOT NULL DEFAULT 0,"
			. "`remaining_seasons` tinyint(3) NOT NULL DEFAULT 1,`agreed_seasons` tinyint(3) NOT NULL DEFAULT 1,`cancel_penalty` int(10) NOT NULL DEFAULT 0,"
			. "`base_amount` int(10) NOT NULL DEFAULT 0,`b_spiel` int(10) NOT NULL DEFAULT 0,`b_heimzuschlag` int(10) NOT NULL DEFAULT 0,"
			. "`b_sieg` int(10) NOT NULL DEFAULT 0,`b_meisterschaft` int(10) NOT NULL DEFAULT 0,`bonus_draw` int(10) NOT NULL DEFAULT 0,"
			. "`bonus_loss` int(10) NOT NULL DEFAULT 0,`bonus_goal` int(10) NOT NULL DEFAULT 0,`bonus_clean_sheet` int(10) NOT NULL DEFAULT 0,"
			. "`bonus_top5` int(10) NOT NULL DEFAULT 0,`target_placement` tinyint(3) NOT NULL DEFAULT 5,`bonus_international` int(10) NOT NULL DEFAULT 0,"
			. "`bonus_cl` int(10) NOT NULL DEFAULT 0,`bonus_el` int(10) NOT NULL DEFAULT 0,`bonus_cup` int(10) NOT NULL DEFAULT 0,"
			. "`offer_style` varchar(24) NOT NULL DEFAULT 'secure',`negotiation_profile` varchar(16) NOT NULL DEFAULT 'normal',"
			. "`satisfaction` tinyint(3) NOT NULL DEFAULT 70,`guaranteed_income_paid` bigint(20) NOT NULL DEFAULT 0,"
			. "`bonus_income_paid` bigint(20) NOT NULL DEFAULT 0,`total_income_paid` bigint(20) NOT NULL DEFAULT 0,"
			. "`active` tinyint(1) NOT NULL DEFAULT 1,`created_at` int(11) NOT NULL DEFAULT 0,`ended_at` int(11) NOT NULL DEFAULT 0,"
			. "PRIMARY KEY (`id`),KEY `idx_cs_contract_club` (`club_id`,`active`),KEY `idx_cs_contract_slot` (`club_id`,`slot_type`,`slot_index`,`active`)"
			. ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
		if (!$db->connection->query($contractSql)) throw new RuntimeException('Sponsorverträge konnten nicht angelegt werden: ' . $db->connection->error);

		$contractColumns = array(
			'start_season_id' => "int(10) NOT NULL DEFAULT 0",
			'remaining_seasons' => "tinyint(3) NOT NULL DEFAULT 1",
			'agreed_seasons' => "tinyint(3) NOT NULL DEFAULT 1 AFTER `remaining_seasons`",
			'cancel_penalty' => "int(10) NOT NULL DEFAULT 0",
			'base_amount' => "int(10) NOT NULL DEFAULT 0",
			'b_spiel' => "int(10) NOT NULL DEFAULT 0 AFTER `base_amount`",
			'b_heimzuschlag' => "int(10) NOT NULL DEFAULT 0 AFTER `b_spiel`",
			'b_sieg' => "int(10) NOT NULL DEFAULT 0",
			'b_meisterschaft' => "int(10) NOT NULL DEFAULT 0 AFTER `b_sieg`",
			'bonus_draw' => "int(10) NOT NULL DEFAULT 0",
			'bonus_loss' => "int(10) NOT NULL DEFAULT 0",
			'bonus_goal' => "int(10) NOT NULL DEFAULT 0",
			'bonus_clean_sheet' => "int(10) NOT NULL DEFAULT 0",
			'bonus_top5' => "int(10) NOT NULL DEFAULT 0",
			'target_placement' => "tinyint(3) NOT NULL DEFAULT 5 AFTER `bonus_top5`",
			'bonus_international' => "int(10) NOT NULL DEFAULT 0",
			'bonus_cl' => "int(10) NOT NULL DEFAULT 0",
			'bonus_el' => "int(10) NOT NULL DEFAULT 0",
			'bonus_cup' => "int(10) NOT NULL DEFAULT 0",
			'offer_style' => "varchar(24) NOT NULL DEFAULT 'secure' AFTER `bonus_cup`",
			'negotiation_profile' => "varchar(16) NOT NULL DEFAULT 'normal' AFTER `offer_style`",
			'satisfaction' => "tinyint(3) NOT NULL DEFAULT 70 AFTER `negotiation_profile`",
			'guaranteed_income_paid' => "bigint(20) NOT NULL DEFAULT 0 AFTER `satisfaction`",
			'bonus_income_paid' => "bigint(20) NOT NULL DEFAULT 0 AFTER `guaranteed_income_paid`",
			'total_income_paid' => "bigint(20) NOT NULL DEFAULT 0 AFTER `bonus_income_paid`",
			'ended_at' => "int(11) NOT NULL DEFAULT 0 AFTER `created_at`"
		);
		foreach ($contractColumns as $column => $definition) self::addColumnIfMissing($db, 'club_sponsor_contract', $column, $definition);

		$tables = array(
			"CREATE TABLE IF NOT EXISTS `club_sponsor_offer` (`id` int(10) NOT NULL AUTO_INCREMENT,`club_id` int(10) NOT NULL,`sponsor_id` int(10) NOT NULL,`slot_type` varchar(24) NOT NULL,`slot_index` tinyint(3) NOT NULL DEFAULT 1,`source` varchar(16) NOT NULL DEFAULT 'market',`contract_id` int(10) NOT NULL DEFAULT 0,`status` varchar(16) NOT NULL DEFAULT 'open',`base_amount` int(10) NOT NULL DEFAULT 0,`b_spiel` int(10) NOT NULL DEFAULT 0,`b_heimzuschlag` int(10) NOT NULL DEFAULT 0,`b_sieg` int(10) NOT NULL DEFAULT 0,`b_meisterschaft` int(10) NOT NULL DEFAULT 0,`bonus_draw` int(10) NOT NULL DEFAULT 0,`bonus_loss` int(10) NOT NULL DEFAULT 0,`bonus_goal` int(10) NOT NULL DEFAULT 0,`bonus_clean_sheet` int(10) NOT NULL DEFAULT 0,`bonus_top5` int(10) NOT NULL DEFAULT 0,`target_placement` tinyint(3) NOT NULL DEFAULT 5,`bonus_international` int(10) NOT NULL DEFAULT 0,`bonus_cl` int(10) NOT NULL DEFAULT 0,`bonus_el` int(10) NOT NULL DEFAULT 0,`bonus_cup` int(10) NOT NULL DEFAULT 0,`min_contract_seasons` tinyint(3) NOT NULL DEFAULT 1,`max_contract_seasons` tinyint(3) NOT NULL DEFAULT 10,`offered_seasons` tinyint(3) NOT NULL DEFAULT 3,`offer_style` varchar(24) NOT NULL DEFAULT 'secure',`negotiation_profile` varchar(16) NOT NULL DEFAULT 'normal',`risk_score` tinyint(3) NOT NULL DEFAULT 0,`realistic_amount` bigint(20) NOT NULL DEFAULT 0,`maximum_amount` bigint(20) NOT NULL DEFAULT 0,`deal_score` smallint(5) NOT NULL DEFAULT 0,`available_at` int(11) NOT NULL DEFAULT 0,`expires_at` int(11) NOT NULL DEFAULT 0,`cooldown_until` int(11) NOT NULL DEFAULT 0,`created_at` int(11) NOT NULL DEFAULT 0,`updated_at` int(11) NOT NULL DEFAULT 0,PRIMARY KEY (`id`),KEY `idx_cs_offer_club_status` (`club_id`,`status`,`expires_at`),KEY `idx_cs_offer_slot` (`club_id`,`slot_type`,`slot_index`,`status`),KEY `idx_cs_offer_sponsor` (`sponsor_id`,`status`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
			"CREATE TABLE IF NOT EXISTS `club_sponsor_negotiation` (`id` int(10) NOT NULL AUTO_INCREMENT,`offer_id` int(10) NOT NULL,`club_id` int(10) NOT NULL,`sponsor_id` int(10) NOT NULL,`contract_id` int(10) NOT NULL DEFAULT 0,`kind` varchar(16) NOT NULL DEFAULT 'new',`round_no` tinyint(3) NOT NULL DEFAULT 0,`max_rounds` tinyint(3) NOT NULL DEFAULT 3,`status` varchar(16) NOT NULL DEFAULT 'active',`chance_score` tinyint(3) NOT NULL DEFAULT 50,`chance_label` varchar(24) NOT NULL DEFAULT 'balanced',`reaction` varchar(32) NOT NULL DEFAULT 'open',`base_amount` int(10) NOT NULL DEFAULT 0,`b_sieg` int(10) NOT NULL DEFAULT 0,`bonus_top5` int(10) NOT NULL DEFAULT 0,`bonus_international` int(10) NOT NULL DEFAULT 0,`bonus_cup` int(10) NOT NULL DEFAULT 0,`contract_seasons` tinyint(3) NOT NULL DEFAULT 3,`created_at` int(11) NOT NULL DEFAULT 0,`updated_at` int(11) NOT NULL DEFAULT 0,PRIMARY KEY (`id`),KEY `idx_cs_negotiation_club` (`club_id`,`status`,`updated_at`),KEY `idx_cs_negotiation_offer` (`offer_id`,`status`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
			"CREATE TABLE IF NOT EXISTS `club_sponsor_negotiation_round` (`id` int(10) NOT NULL AUTO_INCREMENT,`negotiation_id` int(10) NOT NULL,`round_no` tinyint(3) NOT NULL,`manager_base_amount` int(10) NOT NULL DEFAULT 0,`manager_b_sieg` int(10) NOT NULL DEFAULT 0,`manager_bonus_top5` int(10) NOT NULL DEFAULT 0,`manager_bonus_international` int(10) NOT NULL DEFAULT 0,`manager_bonus_cup` int(10) NOT NULL DEFAULT 0,`manager_contract_seasons` tinyint(3) NOT NULL DEFAULT 1,`sponsor_base_amount` int(10) NOT NULL DEFAULT 0,`sponsor_b_sieg` int(10) NOT NULL DEFAULT 0,`sponsor_bonus_top5` int(10) NOT NULL DEFAULT 0,`sponsor_bonus_international` int(10) NOT NULL DEFAULT 0,`sponsor_bonus_cup` int(10) NOT NULL DEFAULT 0,`sponsor_contract_seasons` tinyint(3) NOT NULL DEFAULT 1,`chance_score` tinyint(3) NOT NULL DEFAULT 50,`reaction` varchar(32) NOT NULL DEFAULT 'counter',`created_at` int(11) NOT NULL DEFAULT 0,PRIMARY KEY (`id`),UNIQUE KEY `uq_cs_negotiation_round` (`negotiation_id`,`round_no`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
			"CREATE TABLE IF NOT EXISTS `club_sponsor_income` (`id` bigint(20) NOT NULL AUTO_INCREMENT,`contract_id` int(10) NOT NULL,`club_id` int(10) NOT NULL,`season_id` int(10) NOT NULL DEFAULT 0,`match_id` int(10) NOT NULL DEFAULT 0,`income_type` varchar(32) NOT NULL,`amount` int(10) NOT NULL DEFAULT 0,`event_key` varchar(96) NOT NULL,`created_at` int(11) NOT NULL DEFAULT 0,PRIMARY KEY (`id`),UNIQUE KEY `uq_cs_income_event` (`event_key`),KEY `idx_cs_income_contract` (`contract_id`,`season_id`),KEY `idx_cs_income_club` (`club_id`,`season_id`,`income_type`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
			"CREATE TABLE IF NOT EXISTS `club_sponsor_notify_state` (`club_id` int(10) NOT NULL,`last_offer_count` int(10) NOT NULL DEFAULT 0,`last_notified_at` int(11) NOT NULL DEFAULT 0,PRIMARY KEY (`club_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
		);
		foreach ($tables as $sql) if (!$db->connection->query($sql)) throw new RuntimeException('Sponsorensystem konnte nicht angelegt werden: ' . $db->connection->error);

		$now = getNowAsTimestamp();
		$legacyImportSql = "INSERT INTO `club_sponsor_contract` (`club_id`,`sponsor_id`,`slot_type`,`slot_index`,`start_season_id`,`remaining_seasons`,`agreed_seasons`,`cancel_penalty`,`base_amount`,`b_spiel`,`b_heimzuschlag`,`b_sieg`,`b_meisterschaft`,`bonus_draw`,`bonus_loss`,`bonus_goal`,`bonus_clean_sheet`,`bonus_top5`,`target_placement`,`bonus_international`,`bonus_cl`,`bonus_el`,`bonus_cup`,`offer_style`,`negotiation_profile`,`satisfaction`,`guaranteed_income_paid`,`bonus_income_paid`,`total_income_paid`,`active`,`created_at`,`ended_at`) "
			. "SELECT V.id,S.id,'main',1,COALESCE((SELECT MAX(SE.id) FROM saison SE WHERE SE.liga_id=V.liga_id AND SE.beendet='0'),0),1,1,0,S.base_amount,S.b_spiel,S.b_heimzuschlag,S.b_sieg,S.b_meisterschaft,S.bonus_draw,S.bonus_loss,S.bonus_goal,S.bonus_clean_sheet,S.bonus_top5,S.target_placement,S.bonus_international,S.bonus_cl,S.bonus_el,S.bonus_cup,'secure',S.negotiation_profile,70,0,0,0,1," . $now . ",0 FROM verein V INNER JOIN sponsor S ON S.id=V.sponsor_id WHERE V.sponsor_id>0 AND V.sponsor_spiele>0 AND NOT EXISTS (SELECT 1 FROM club_sponsor_contract C WHERE C.club_id=V.id AND C.active=1)";
		if (!$db->connection->query($legacyImportSql)) throw new RuntimeException('Bestehende Sponsorenverträge konnten nicht übernommen werden: ' . $db->connection->error);
		$db->connection->query("UPDATE verein V INNER JOIN club_sponsor_contract C ON C.club_id=V.id AND C.slot_type='main' AND C.active=1 SET V.sponsor_id=C.sponsor_id,V.sponsor_spiele=0");

		$db->connection->query("UPDATE `sponsor` SET `max_platz`=`min_platz`,`min_platz`=1 WHERE `max_platz`=0 AND `min_platz`>1");
		$db->connection->query("UPDATE `sponsor` SET `min_contract_seasons`=GREATEST(1,LEAST(10,`min_contract_seasons`)),`max_contract_seasons`=GREATEST(`min_contract_seasons`,LEAST(10,`max_contract_seasons`)),`target_placement`=GREATEST(1,`target_placement`),`negotiation_profile`='normal' WHERE `negotiation_profile` NOT IN ('conservative','normal','generous')");
		self::verifyTables($db, array('club_sponsor_contract', 'club_sponsor_offer', 'club_sponsor_negotiation', 'club_sponsor_negotiation_round', 'club_sponsor_income'));
		self::verifyColumns($db, array(array('sponsor', 'league_level'), array('sponsor', 'source_type'), array('sponsor', 'max_platz'), array('sponsor', 'negotiation_profile'), array('club_sponsor_contract', 'total_income_paid')));
	}

	private static function migrateCanonicalSponsorPool(DbConnection $db) {
		self::verifyTables($db, array('sponsor', 'verein'));
		if (!$db->connection->query("ALTER TABLE `sponsor` MODIFY `name` varchar(100) DEFAULT NULL")) throw new RuntimeException('Sponsorennamen konnten nicht auf 100 Zeichen erweitert werden: ' . $db->connection->error);
		self::addColumnIfMissing($db, 'sponsor', 'league_level', "tinyint(3) NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, 'sponsor', 'source_type', "varchar(16) NOT NULL DEFAULT 'custom'");
		self::loadClass('SponsorsDataService', 'classes/services/SponsorsDataService.class.php');
		if (!class_exists('SponsorsDataService', false)) throw new RuntimeException('SponsorsDataService konnte nicht geladen werden.');
		$count = SponsorsDataService::replaceWithCanonicalSponsorPool($db, true);
		if ($count !== 1050) throw new RuntimeException('Es wurden nicht alle 1.050 Sponsoren installiert.');
		self::verifyColumns($db, array(array('sponsor', 'league_level'), array('sponsor', 'source_type')));
	}

	private static function migrateCanonicalStadiumSponsorPool(DbConnection $db) {
		self::verifyTables($db, array('stadium_sponsor', 'stadium_sponsor_offer', 'stadium_naming_contract', 'stadium_ad_contract', 'stadium_sponsor_history'));
		self::addColumnIfMissing($db, 'stadium_sponsor', 'source_key', "varchar(190) NOT NULL DEFAULT '' AFTER `id`");
		self::addColumnIfMissing($db, 'stadium_sponsor', 'source_status', "varchar(16) NOT NULL DEFAULT 'custom' AFTER `source_key`");
		self::addColumnIfMissing($db, 'stadium_sponsor', 'country_code', "varchar(8) NOT NULL DEFAULT '' AFTER `source_status`");
		self::addColumnIfMissing($db, 'stadium_sponsor', 'country_name', "varchar(64) NOT NULL DEFAULT '' AFTER `country_code`");
		self::addColumnIfMissing($db, 'stadium_sponsor', 'league_name', "varchar(96) NOT NULL DEFAULT '' AFTER `country_name`");
		self::addColumnIfMissing($db, 'stadium_sponsor', 'league_level', "tinyint(3) unsigned NOT NULL DEFAULT 0 AFTER `league_name`");
		self::addColumnIfMissing($db, 'stadium_sponsor', 'naming_pattern', "varchar(128) NOT NULL DEFAULT '{SPONSOR} Arena' AFTER `logo`");
		if (!$db->connection->query("CREATE TABLE IF NOT EXISTS `stadium_sponsor_meta` (`meta_key` varchar(64) NOT NULL,`meta_value` varchar(255) NOT NULL DEFAULT '',PRIMARY KEY (`meta_key`)) ENGINE=InnoDB DEFAULT CHARSET=utf8")) {
			throw new RuntimeException('Die Metadaten-Tabelle fuer Stadion-Sponsoren konnte nicht angelegt werden.');
		}
		if (!$db->connection->query("CREATE TABLE IF NOT EXISTS `stadium_sponsor_offer_cooldown` (`team_id` int(10) unsigned NOT NULL,`sponsor_type` enum('naming','ads') NOT NULL,`slot_index` smallint(5) unsigned NOT NULL DEFAULT 0,`next_offer_at` int(10) unsigned NOT NULL DEFAULT 0,PRIMARY KEY (`team_id`,`sponsor_type`,`slot_index`)) ENGINE=InnoDB DEFAULT CHARSET=utf8")) {
			throw new RuntimeException('Die Cooldown-Tabelle fuer Stadion-Sponsorangebote konnte nicht angelegt werden.');
		}
		self::loadClass('StadiumSponsoringDataService', 'classes/services/StadiumSponsoringDataService.class.php');
		if (!class_exists('StadiumSponsoringDataService', false)) throw new RuntimeException('StadiumSponsoringDataService konnte nicht geladen werden.');
		$count = StadiumSponsoringDataService::replaceWithCanonicalSponsorPool($db, true);
		if ($count !== 1300) throw new RuntimeException('Es wurden nicht alle 1.300 Stadion-Sponsoren installiert.');
		self::verifyColumns($db, array(array('stadium_sponsor', 'source_key'), array('stadium_sponsor', 'country_code'), array('stadium_sponsor', 'league_level'), array('stadium_sponsor', 'naming_pattern')));
	}

	private static function migrateRuntimeErrorRepair(DbConnection $db) {
		self::verifyTables($db, array(
			'stadium_sponsor_offer',
			'stadium_naming_contract',
			'stadium_ad_contract',
			'stadium_sponsor_history',
		));
		self::addColumnIfMissing($db, 'stadium_sponsor_offer', 'amount_once', "int(10) unsigned NOT NULL DEFAULT 0 AFTER `slot_index`");
		self::addColumnIfMissing($db, 'stadium_naming_contract', 'amount_once', "int(10) unsigned NOT NULL DEFAULT 0 AFTER `display_name`");
		self::addColumnIfMissing($db, 'stadium_ad_contract', 'amount_once', "int(10) unsigned NOT NULL DEFAULT 0 AFTER `slot_index`");
		self::addColumnIfMissing($db, 'stadium_sponsor_history', 'amount_once', "int(10) unsigned NOT NULL DEFAULT 0 AFTER `slot_index`");
		self::verifyColumns($db, array(
			array('stadium_sponsor_offer', 'amount_once'),
			array('stadium_naming_contract', 'amount_once'),
			array('stadium_ad_contract', 'amount_once'),
			array('stadium_sponsor_history', 'amount_once'),
		));
	}

	private static function migrateClubRelationsNetwork(DbConnection $db, bool $backfill=true) {
		if (!$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `club_relation` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`pair_key` varchar(32) NOT NULL,
				`club_a_id` int(10) NOT NULL,
				`club_b_id` int(10) NOT NULL,
				`relation_type` varchar(16) NOT NULL,
				`status` varchar(16) NOT NULL DEFAULT 'pending',
				`initiator_club_id` int(10) NOT NULL,
				`created_ts` int(11) NOT NULL,
				`updated_ts` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uniq_pair_type` (`pair_key`,`relation_type`),
				KEY `idx_rel_status_type` (`status`,`relation_type`),
				KEY `idx_rel_a` (`club_a_id`),
				KEY `idx_rel_b` (`club_b_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
		)) {
			throw new RuntimeException('Tabelle club_relation konnte nicht angelegt werden: ' . $db->connection->error);
		}
		if (!$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `fanclub` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`club_id` int(10) NOT NULL,
				`creator_user_id` int(10) NOT NULL,
				`name` varchar(80) NOT NULL,
				`description` varchar(1000) NOT NULL,
				`logo` varchar(255) NOT NULL DEFAULT '',
				`members_count` smallint(5) unsigned NOT NULL DEFAULT 0,
				`created_ts` int(11) NOT NULL,
				`updated_ts` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `idx_fan_club` (`club_id`),
				KEY `idx_fan_creator` (`creator_user_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
		)) {
			throw new RuntimeException('Tabelle fanclub konnte nicht angelegt werden: ' . $db->connection->error);
		}

		self::addColumnIfMissing($db, 'club_relation', 'relationship_score', "smallint(4) NOT NULL DEFAULT 0 AFTER `status`");
		self::addColumnIfMissing($db, 'club_relation', 'partnership_level', "varchar(32) NOT NULL DEFAULT 'contact' AFTER `relationship_score`");
		self::addColumnIfMissing($db, 'club_relation', 'derby_intensity', "varchar(32) NOT NULL DEFAULT 'regional' AFTER `partnership_level`");
		self::addColumnIfMissing($db, 'club_relation', 'transfers_count', "int(10) NOT NULL DEFAULT 0 AFTER `derby_intensity`");
		self::addColumnIfMissing($db, 'club_relation', 'loans_count', "int(10) NOT NULL DEFAULT 0 AFTER `transfers_count`");
		self::addColumnIfMissing($db, 'club_relation', 'friendlies_count', "int(10) NOT NULL DEFAULT 0 AFTER `loans_count`");
		self::addColumnIfMissing($db, 'club_relation', 'partnership_since_season', "varchar(32) NOT NULL DEFAULT '' AFTER `friendlies_count`");
		self::addColumnIfMissing($db, 'club_relation', 'last_event_text', "varchar(255) NOT NULL DEFAULT '' AFTER `partnership_since_season`");
		self::addColumnIfMissing($db, 'club_relation', 'last_event_ts', "int(11) NOT NULL DEFAULT 0 AFTER `last_event_text`");

		self::addColumnIfMissing($db, 'fanclub', 'founded_year', "smallint(4) NOT NULL DEFAULT 0 AFTER `name`");
		self::addColumnIfMissing($db, 'fanclub', 'location', "varchar(120) NOT NULL DEFAULT '' AFTER `founded_year`");
		self::addColumnIfMissing($db, 'fanclub', 'loyalty', "tinyint(3) NOT NULL DEFAULT 75 AFTER `members_count`");
		self::addColumnIfMissing($db, 'fanclub', 'influence', "tinyint(3) NOT NULL DEFAULT 35 AFTER `loyalty`");
		self::addColumnIfMissing($db, 'fanclub', 'mood', "tinyint(3) NOT NULL DEFAULT 70 AFTER `influence`");
		self::addColumnIfMissing($db, 'fanclub', 'away_activity', "tinyint(3) NOT NULL DEFAULT 55 AFTER `mood`");

		if (!$backfill) return;
		$now = time();
		$sql = "UPDATE `fanclub` AS F"
			. " LEFT JOIN `verein` AS V ON V.id = F.club_id"
			. " LEFT JOIN `liga` AS L ON L.id = V.liga_id"
			. " SET F.founded_year = IF(F.founded_year > 0, F.founded_year, IF(F.created_ts > 0, GREATEST(1970, YEAR(FROM_UNIXTIME(F.created_ts))), YEAR(CURDATE()))),"
			. " F.location = IF(F.location <> '', F.location, CONCAT(COALESCE(V.name,'Fanregion'), IF(COALESCE(L.land,'') <> '', CONCAT(', ', L.land), ''))),"
			. " F.members_count = IF(F.members_count > 0, F.members_count, 120 + (COALESCE(V.strength, 50) * 9)),"
			. " F.loyalty = IF(F.loyalty > 0, F.loyalty, LEAST(99, 68 + FLOOR(COALESCE(V.strength, 50) / 4))),"
			. " F.influence = IF(F.influence > 0, F.influence, LEAST(95, 25 + FLOOR(F.members_count / 120))),"
			. " F.mood = IF(F.mood > 0, F.mood, 70),"
			. " F.away_activity = IF(F.away_activity > 0, F.away_activity, LEAST(95, 45 + FLOOR(COALESCE(V.strength, 50) / 3))),"
			. " F.updated_ts = IF(F.updated_ts > 0, F.updated_ts, " . (int) $now . ")"
			. " WHERE F.club_id > 0";
		if (!$db->connection->query($sql)) {
			throw new RuntimeException('Fanclub-Profile konnten nicht initialisiert werden: ' . $db->connection->error);
		}

		self::verifyColumns($db, array(
			array('club_relation', 'relationship_score'),
			array('club_relation', 'partnership_level'),
			array('club_relation', 'derby_intensity'),
			array('club_relation', 'transfers_count'),
			array('club_relation', 'loans_count'),
			array('club_relation', 'friendlies_count'),
			array('club_relation', 'partnership_since_season'),
			array('club_relation', 'last_event_text'),
			array('club_relation', 'last_event_ts'),
			array('fanclub', 'founded_year'),
			array('fanclub', 'location'),
			array('fanclub', 'loyalty'),
			array('fanclub', 'influence'),
			array('fanclub', 'mood'),
			array('fanclub', 'away_activity'),
		));
	}

	private static function migrateSupportTicketCenter(DbConnection $db) {
		self::loadClass('SupportTicketDataService', 'classes/services/SupportTicketDataService.class.php');
		if (!class_exists('SupportTicketDataService', false)) {
			throw new RuntimeException('SupportTicketDataService konnte nicht geladen werden.');
		}
		SupportTicketDataService::ensureSchema($db);

		self::addColumnIfMissing($db, 'support_ticket', 'support_area', "varchar(64) NOT NULL DEFAULT '' AFTER `category`");
		self::addColumnIfMissing($db, 'support_ticket', 'support_subcategory', "varchar(128) NOT NULL DEFAULT '' AFTER `support_area`");
		self::addColumnIfMissing($db, 'support_ticket', 'assignment_team', "varchar(64) NOT NULL DEFAULT '' AFTER `support_subcategory`");
		self::addColumnIfMissing($db, 'support_ticket', 'impacted_now', "tinyint(1) NOT NULL DEFAULT 0 AFTER `priority`");
		self::addColumnIfMissing($db, 'support_ticket', 'context_json', "mediumtext NULL AFTER `bug_expected`");
		self::addColumnIfMissing($db, 'support_ticket', 'page_identifier', "varchar(128) NOT NULL DEFAULT '' AFTER `context_json`");
		self::addColumnIfMissing($db, 'support_ticket', 'page_url', "varchar(512) NOT NULL DEFAULT '' AFTER `page_identifier`");
		self::addColumnIfMissing($db, 'support_ticket', 'match_id', "int(11) NOT NULL DEFAULT 0 AFTER `page_url`");
		self::addColumnIfMissing($db, 'support_ticket', 'player_id', "int(11) NOT NULL DEFAULT 0 AFTER `match_id`");
		self::addIndexIfMissing($db, 'support_ticket', 'idx_support_area_status', '`support_area`,`status`,`last_reply_at`');
		self::addIndexIfMissing($db, 'support_ticket', 'idx_support_match', '`match_id`');
		self::addIndexIfMissing($db, 'support_ticket', 'idx_support_player', '`player_id`');

		self::verifyColumns($db, array(
			array('support_ticket', 'support_area'),
			array('support_ticket', 'support_subcategory'),
			array('support_ticket', 'assignment_team'),
			array('support_ticket', 'impacted_now'),
			array('support_ticket', 'context_json'),
			array('support_ticket', 'page_identifier'),
			array('support_ticket', 'page_url'),
			array('support_ticket', 'match_id'),
			array('support_ticket', 'player_id'),
		));
	}

	private static function migrateRefereeAppointmentPools(DbConnection $db) {
		self::addColumnIfMissing($db, 'referee', 'liga_id', "int(10) NOT NULL DEFAULT 0 AFTER `picture`");
		self::addColumnIfMissing($db, 'referee', 'home_region', "varchar(96) NOT NULL DEFAULT '' AFTER `liga_id`");
		self::addColumnIfMissing($db, 'referee', 'national_status', "enum('active','paused','retired') NOT NULL DEFAULT 'active' AFTER `home_region`");
		self::addColumnIfMissing($db, 'referee', 'international_category', "enum('none','international','first','elite') NOT NULL DEFAULT 'none' AFTER `international_allowed`");
		self::addColumnIfMissing($db, 'referee', 'international_since', "smallint(5) UNSIGNED NOT NULL DEFAULT 0 AFTER `international_category`");
		self::addColumnIfMissing($db, 'referee', 'international_experience', "int(10) UNSIGNED NOT NULL DEFAULT 0 AFTER `international_since`");
		self::addColumnIfMissing($db, 'referee', 'min_rest_days', "tinyint(3) UNSIGNED NOT NULL DEFAULT 2 AFTER `international_experience`");
		self::addColumnIfMissing($db, 'referee', 'max_season_matches', "smallint(5) UNSIGNED NOT NULL DEFAULT 40 AFTER `min_rest_days`");
		self::addColumnIfMissing($db, 'referee', 'available_national', "tinyint(1) NOT NULL DEFAULT 1 AFTER `max_season_matches`");
		self::addColumnIfMissing($db, 'referee', 'available_international', "tinyint(1) NOT NULL DEFAULT 1 AFTER `available_national`");
		self::addColumnIfMissing($db, 'referee', 'available_cup', "tinyint(1) NOT NULL DEFAULT 1 AFTER `available_international`");
		self::addIndexIfMissing($db, 'referee', 'idx_referee_liga', '`liga_id`');
		self::addIndexIfMissing($db, 'referee', 'idx_referee_international', '`international_allowed`,`international_category`');

		$queries = array(
			"UPDATE referee R SET R.liga_id = COALESCE((SELECT RL.liga_id FROM referee_liga RL WHERE RL.referee_id=R.id ORDER BY FIELD(RL.priority,'top','normal','backup'),RL.sort_order,RL.id LIMIT 1),0) WHERE R.liga_id=0",
			"UPDATE referee SET national_status=IF(active=1,'active','paused') WHERE national_status='active' AND active=0",
			"UPDATE referee SET international_category=CASE WHEN international_allowed=0 THEN 'none' WHEN international_prestige>=85 THEN 'elite' WHEN international_prestige>=70 THEN 'first' ELSE 'international' END WHERE international_category='none'",
			"UPDATE referee SET international_experience=matches_international WHERE international_experience=0 AND matches_international>0",
			"DELETE RL FROM referee_liga RL INNER JOIN referee R ON R.id=RL.referee_id WHERE R.liga_id=0 OR RL.liga_id<>R.liga_id",
			"INSERT IGNORE INTO referee_liga (liga_id,referee_id,priority,sort_order) SELECT liga_id,id,'normal',0 FROM referee WHERE liga_id>0"
		);
		foreach ($queries as $sql) {
			if (!$db->connection->query($sql)) throw new RuntimeException('Schiedsrichterpools konnten nicht migriert werden: ' . $db->connection->error);
		}

		self::verifyColumns($db, array(
			array('referee', 'liga_id'), array('referee', 'home_region'), array('referee', 'national_status'),
			array('referee', 'international_category'), array('referee', 'international_since'),
			array('referee', 'international_experience'), array('referee', 'min_rest_days'),
			array('referee', 'max_season_matches'), array('referee', 'available_national'),
			array('referee', 'available_international'), array('referee', 'available_cup'),
		));
	}

	private static function migrateRefereeDataPack(DbConnection $db) {
		self::addColumnIfMissing($db, 'referee', 'seed_key', "varchar(191) DEFAULT NULL AFTER `id`");
		self::addColumnIfMissing($db, 'referee', 'source_pack', "varchar(64) NOT NULL DEFAULT '' AFTER `seed_key`");
		self::addColumnIfMissing($db, 'referee', 'is_real', "tinyint(1) NOT NULL DEFAULT 0 AFTER `source_pack`");
		self::addColumnIfMissing($db, 'referee', 'base_rating', "decimal(3,1) NOT NULL DEFAULT 6.0 AFTER `available_cup`");
		self::addColumnIfMissing($db, 'referee', 'top_match_suitability', "enum('low','medium','high','very_high') NOT NULL DEFAULT 'medium' AFTER `base_rating`");
		self::addColumnIfMissing($db, 'referee', 'derby_suitability', "enum('low','medium','high','very_high') NOT NULL DEFAULT 'medium' AFTER `top_match_suitability`");
		self::addColumnIfMissing($db, 'referee', 'style_short_profile', "varchar(255) NOT NULL DEFAULT '' AFTER `derby_suitability`");
		self::addIndexIfMissing($db, 'referee', 'uq_referee_seed_key', '`seed_key`', true);

		self::loadClass('RefereeSeedService', 'classes/services/RefereeSeedService.class.php');
		if (!class_exists('RefereeSeedService', false)) throw new RuntimeException('RefereeSeedService konnte nicht geladen werden.');
		$result = RefereeSeedService::synchronize($db);
		if ((int) ($result['total'] ?? 0) !== 266) throw new RuntimeException('Das Schiedsrichter-Datenpaket ist unvollständig.');

		self::verifyColumns($db, array(
			array('referee', 'seed_key'), array('referee', 'source_pack'), array('referee', 'is_real'),
			array('referee', 'base_rating'), array('referee', 'top_match_suitability'),
			array('referee', 'derby_suitability'), array('referee', 'style_short_profile'),
		));
	}

	private static function migrateRefereeRuntimeBaseline(DbConnection $db) {
		self::loadClass('RefereeSeedService', 'classes/services/RefereeSeedService.class.php');
		if (!class_exists('RefereeSeedService', false)) throw new RuntimeException('RefereeSeedService konnte nicht geladen werden.');
		$pack = $db->connection->real_escape_string(RefereeSeedService::PACK);
		$ids = array();
		$result = @$db->connection->query("SELECT id FROM referee WHERE source_pack='" . $pack . "'");
		if ($result) {
			while ($row = $result->fetch_assoc()) $ids[] = (int) $row['id'];
			$result->free();
		}
		if (!count($ids)) return;
		$idList = implode(',', array_filter($ids));
		if (!$db->connection->query('DELETE FROM referee_match_rating WHERE referee_id IN (' . $idList . ')')) {
			throw new RuntimeException('Alte Schiedsrichterbewertungen konnten nicht zurückgesetzt werden: ' . $db->connection->error);
		}
		$sql = "UPDATE referee SET matches_total=0,matches_derby=0,matches_international=0,matches_finals=0,"
			. "attr_erfahrung_spiele=0,international_experience=0,rating_season_points=0,rating_season_matches=0"
			. " WHERE id IN (" . $idList . ")";
		if (!$db->connection->query($sql)) {
			throw new RuntimeException('Schiedsrichter-Laufzeitwerte konnten nicht zurückgesetzt werden: ' . $db->connection->error);
		}
	}

	private static function migrateManagerActivityTracking(DbConnection $db) {
		$sql = array(
			"CREATE TABLE IF NOT EXISTS `manager_activity` (`id` int(10) unsigned NOT NULL AUTO_INCREMENT,`user_id` int(10) unsigned NOT NULL DEFAULT 0,`team_id` int(10) unsigned NOT NULL DEFAULT 0,`season_cycle_id` int(10) unsigned NOT NULL DEFAULT 0,`manager_type` enum('club','national') NOT NULL DEFAULT 'club',`matches_required` smallint(5) unsigned NOT NULL DEFAULT 0,`lineups_submitted` smallint(5) unsigned NOT NULL DEFAULT 0,`absence_ai_count` smallint(5) unsigned NOT NULL DEFAULT 0,`misses_total` smallint(5) unsigned NOT NULL DEFAULT 0,`miss_streak` smallint(5) unsigned NOT NULL DEFAULT 0,`last_miss_match_id` int(10) unsigned NOT NULL DEFAULT 0,`last_miss_timestamp` int(10) unsigned NOT NULL DEFAULT 0,`warning_level` enum('active','notice','warning','critical','dismissed') NOT NULL DEFAULT 'active',`last_notified_level` tinyint(3) unsigned NOT NULL DEFAULT 0,`dismissed` tinyint(1) NOT NULL DEFAULT 0,`exempt` tinyint(1) NOT NULL DEFAULT 0,`updated_at` int(10) unsigned NOT NULL DEFAULT 0,PRIMARY KEY (`id`),UNIQUE KEY `uq_manager_activity_scope` (`team_id`,`season_cycle_id`,`manager_type`),KEY `idx_manager_activity_status` (`season_cycle_id`,`warning_level`,`manager_type`),KEY `idx_manager_activity_user` (`user_id`,`season_cycle_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
			"CREATE TABLE IF NOT EXISTS `manager_activity_match` (`id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,`match_id` int(10) unsigned NOT NULL,`user_id` int(10) unsigned NOT NULL DEFAULT 0,`team_id` int(10) unsigned NOT NULL DEFAULT 0,`season_cycle_id` int(10) unsigned NOT NULL DEFAULT 0,`manager_type` enum('club','national') NOT NULL DEFAULT 'club',`match_timestamp` int(10) unsigned NOT NULL DEFAULT 0,`competition` varchar(96) NOT NULL DEFAULT '',`opponent_id` int(10) unsigned NOT NULL DEFAULT 0,`lineup_state` enum('submitted','absence_ai','emergency_ai','manual_cancelled') NOT NULL DEFAULT 'submitted',`counts_as_miss` tinyint(1) NOT NULL DEFAULT 0,`created_at` int(10) unsigned NOT NULL DEFAULT 0,PRIMARY KEY (`id`),UNIQUE KEY `uq_manager_activity_match` (`team_id`,`match_id`),KEY `idx_manager_activity_match_scope` (`season_cycle_id`,`manager_type`,`team_id`,`match_timestamp`),KEY `idx_manager_activity_match_user` (`user_id`,`match_timestamp`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
			"CREATE TABLE IF NOT EXISTS `manager_activity_history` (`id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,`user_id` int(10) unsigned NOT NULL DEFAULT 0,`team_id` int(10) unsigned NOT NULL DEFAULT 0,`season_cycle_id` int(10) unsigned NOT NULL DEFAULT 0,`event_type` varchar(32) NOT NULL DEFAULT '',`reason` varchar(64) NOT NULL DEFAULT '',`match_id` int(10) unsigned NOT NULL DEFAULT 0,`payload` mediumtext NULL,`created_at` int(10) unsigned NOT NULL DEFAULT 0,PRIMARY KEY (`id`),KEY `idx_manager_activity_history_team` (`team_id`,`season_cycle_id`,`created_at`),KEY `idx_manager_activity_history_user` (`user_id`,`created_at`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
			,"CREATE TABLE IF NOT EXISTS `manager_activity_rule` (`id` tinyint(3) unsigned NOT NULL DEFAULT 1,`streak_warning` tinyint(3) unsigned NOT NULL DEFAULT 2,`streak_dismiss` tinyint(3) unsigned NOT NULL DEFAULT 3,`season_observation` tinyint(3) unsigned NOT NULL DEFAULT 3,`season_warning` tinyint(3) unsigned NOT NULL DEFAULT 4,`season_dismiss` tinyint(3) unsigned NOT NULL DEFAULT 5,`exclude_absence` tinyint(1) NOT NULL DEFAULT 1,`national_enabled` tinyint(1) NOT NULL DEFAULT 1,`auto_dismiss` tinyint(1) NOT NULL DEFAULT 1,`updated_at` int(10) unsigned NOT NULL DEFAULT 0,PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
		);
		foreach ($sql as $query) {
			if (!$db->connection->query($query)) throw new RuntimeException('Aktivitätsprotokoll konnte nicht installiert werden: ' . $db->connection->error);
		}
		$db->connection->query("INSERT IGNORE INTO `manager_activity_rule` (`id`) VALUES (1)");
		self::verifyTables($db, array('manager_activity', 'manager_activity_match', 'manager_activity_history', 'manager_activity_rule'));
	}

	private static function migrateNewsmagazineEditorialEngine(DbConnection $db) {
		$create = "CREATE TABLE IF NOT EXISTS `newsmagazine_article` (`id` int(10) NOT NULL AUTO_INCREMENT,`issue_id` int(10) NOT NULL,`category_key` varchar(32) NOT NULL,`title` varchar(255) NOT NULL,`body` mediumtext NULL,`sort_order` smallint(5) NOT NULL DEFAULT 0,`source_kind` varchar(20) NOT NULL DEFAULT 'auto',PRIMARY KEY (`id`),KEY `idx_nm_article_issue` (`issue_id`,`sort_order`)) ENGINE=InnoDB DEFAULT CHARSET=utf8";
		if (!$db->connection->query($create)) {
			throw new RuntimeException('Newsmagazin-Artikeltabelle konnte nicht angelegt werden: ' . $db->connection->error);
		}
		self::verifyTables($db, array('newsmagazine_article'));
		self::addColumnIfMissing($db, 'newsmagazine_article', 'news_score', "tinyint(3) unsigned NOT NULL DEFAULT 0 AFTER `source_kind`");
		self::addColumnIfMissing($db, 'newsmagazine_article', 'story_depth', "varchar(16) NOT NULL DEFAULT '' AFTER `news_score`");
		self::addColumnIfMissing($db, 'newsmagazine_article', 'story_id', "varchar(96) NOT NULL DEFAULT '' AFTER `story_depth`");
		self::addColumnIfMissing($db, 'newsmagazine_article', 'story_phase', "varchar(24) NOT NULL DEFAULT '' AFTER `story_id`");
		self::addColumnIfMissing($db, 'newsmagazine_article', 'perspective', "varchar(24) NOT NULL DEFAULT '' AFTER `story_phase`");
		self::addColumnIfMissing($db, 'newsmagazine_article', 'subject_player_id', "int(10) unsigned NOT NULL DEFAULT 0 AFTER `perspective`");
		self::addIndexIfMissing($db, 'newsmagazine_article', 'idx_nm_article_story', '`story_id`,`issue_id`');
		self::addIndexIfMissing($db, 'newsmagazine_article', 'idx_nm_article_player', '`subject_player_id`,`category_key`,`issue_id`');
		self::verifyColumns($db, array(
			array('newsmagazine_article', 'news_score'), array('newsmagazine_article', 'story_depth'),
			array('newsmagazine_article', 'story_id'), array('newsmagazine_article', 'story_phase'),
			array('newsmagazine_article', 'perspective'), array('newsmagazine_article', 'subject_player_id')
		));
	}

	private static function migrateDiagnosticsSchemaCompletion(DbConnection $db) {
		self::verifyTables($db, array(
			'stadium_sponsor_offer', 'stadium_naming_contract', 'stadium_ad_contract',
			'stadium_sponsor_history', 'referee'
		));
		self::addColumnIfMissing($db, 'stadium_sponsor_offer', 'amount_once', "int(10) unsigned NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, 'stadium_naming_contract', 'amount_once', "int(10) unsigned NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, 'stadium_naming_contract', 'amount_per_season', "int(10) unsigned NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, 'stadium_naming_contract', 'duration_seasons', "smallint(5) unsigned NOT NULL DEFAULT 1");
		self::addColumnIfMissing($db, 'stadium_ad_contract', 'amount_once', "int(10) unsigned NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, 'stadium_ad_contract', 'duration_seasons', "smallint(5) unsigned NOT NULL DEFAULT 1");
		self::addColumnIfMissing($db, 'stadium_sponsor_history', 'amount_once', "int(10) unsigned NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, 'referee', 'home_region', "varchar(96) NOT NULL DEFAULT ''");
		self::addColumnIfMissing($db, 'referee', 'national_status', "enum('active','paused','retired') NOT NULL DEFAULT 'active'");
		self::verifyColumns($db, array(
			array('stadium_sponsor_offer', 'amount_once'),
			array('stadium_naming_contract', 'amount_once'),
			array('stadium_naming_contract', 'amount_per_season'),
			array('stadium_naming_contract', 'duration_seasons'),
			array('stadium_ad_contract', 'amount_once'),
			array('stadium_ad_contract', 'duration_seasons'),
			array('stadium_sponsor_history', 'amount_once'),
			array('referee', 'home_region'),
			array('referee', 'national_status'),
		));
	}

	private static function migrateMediaCenterEditorialEngine(DbConnection $db) {
		$create = array(
			"CREATE TABLE IF NOT EXISTS `media_newsroom` (`id` int NOT NULL AUTO_INCREMENT,`name` varchar(100) NOT NULL,`short_code` varchar(5) NOT NULL,`description` varchar(500) NOT NULL DEFAULT '',`founded_year` smallint NOT NULL DEFAULT 2000,`credibility` tinyint NOT NULL DEFAULT 70,`awareness` tinyint NOT NULL DEFAULT 50,`style` varchar(24) NOT NULL DEFAULT 'neutral',`specialization` varchar(80) NOT NULL DEFAULT 'Fußball',`color` varchar(12) NOT NULL DEFAULT '#1767c9',`logo` varchar(255) NOT NULL DEFAULT '',`subscribers` int NOT NULL DEFAULT 0,`rumor_frequency` tinyint NOT NULL DEFAULT 50,`exclusive_rate` tinyint NOT NULL DEFAULT 15,`error_rate` tinyint NOT NULL DEFAULT 5,`enabled` tinyint NOT NULL DEFAULT 1,PRIMARY KEY (`id`),UNIQUE KEY `uq_media_newsroom_name` (`name`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
			"CREATE TABLE IF NOT EXISTS `media_journalist` (`id` int NOT NULL AUTO_INCREMENT,`newsroom_id` int NOT NULL,`name` varchar(100) NOT NULL,`age` tinyint NOT NULL DEFAULT 35,`picture` varchar(255) NOT NULL DEFAULT '',`experience` tinyint NOT NULL DEFAULT 50,`credibility` tinyint NOT NULL DEFAULT 65,`awareness` tinyint NOT NULL DEFAULT 50,`specialization` varchar(80) NOT NULL DEFAULT 'Allgemein',`writing_style` varchar(24) NOT NULL DEFAULT 'neutral',`is_columnist` tinyint NOT NULL DEFAULT 0,`data_focus` tinyint NOT NULL DEFAULT 50,`speculation_tendency` tinyint NOT NULL DEFAULT 35,`articles_total` int NOT NULL DEFAULT 0,`rumors_correct` int NOT NULL DEFAULT 0,`rumors_total` int NOT NULL DEFAULT 0,`enabled` tinyint NOT NULL DEFAULT 1,PRIMARY KEY (`id`),KEY `idx_media_journalist_room` (`newsroom_id`,`enabled`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
			"CREATE TABLE IF NOT EXISTS `media_article` (`id` int NOT NULL AUTO_INCREMENT,`newsroom_id` int NOT NULL,`journalist_id` int NOT NULL,`verein_id` int NOT NULL DEFAULT 0,`category` varchar(32) NOT NULL DEFAULT 'general',`article_type` varchar(24) NOT NULL DEFAULT 'article',`truth_status` varchar(16) NOT NULL DEFAULT 'confirmed',`probability` tinyint NOT NULL DEFAULT 100,`title` varchar(220) NOT NULL,`subtitle` varchar(500) NOT NULL DEFAULT '',`body` mediumtext NOT NULL,`event_data_json` mediumtext NULL,`image` varchar(255) NOT NULL DEFAULT '',`read_minutes` tinyint NOT NULL DEFAULT 2,`published_at` int NOT NULL,`scheduled_at` int NOT NULL DEFAULT 0,`views` int NOT NULL DEFAULT 0,`exclusive` tinyint NOT NULL DEFAULT 0,`story_key` varchar(100) NOT NULL DEFAULT '',`story_phase` tinyint NOT NULL DEFAULT 1,`variant_hash` varchar(64) NOT NULL,`status` varchar(16) NOT NULL DEFAULT 'published',PRIMARY KEY (`id`),UNIQUE KEY `uq_media_variant` (`variant_hash`),KEY `idx_media_article_pub` (`status`,`published_at`),KEY `idx_media_article_type` (`article_type`,`category`),KEY `idx_media_article_story` (`story_key`,`story_phase`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
			"CREATE TABLE IF NOT EXISTS `media_event` (`id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,`event_key` varchar(190) NOT NULL,`event_type` varchar(64) NOT NULL DEFAULT '',`story_key` varchar(100) NOT NULL DEFAULT '',`story_phase` tinyint(3) unsigned NOT NULL DEFAULT 0,`source_type` varchar(24) NOT NULL DEFAULT 'game_event',`source_status` varchar(32) NOT NULL DEFAULT '',`news_score` tinyint(3) unsigned NOT NULL DEFAULT 0,`payload_json` mediumtext NULL,`occurred_at` int(10) unsigned NOT NULL DEFAULT 0,`processed_at` int(10) unsigned NOT NULL DEFAULT 0,`article_id` int(10) unsigned NOT NULL DEFAULT 0,`status` varchar(16) NOT NULL DEFAULT 'pending',`last_error` varchar(1000) NOT NULL DEFAULT '',PRIMARY KEY (`id`),UNIQUE KEY `uq_media_event_key` (`event_key`),KEY `idx_media_event_story` (`story_key`,`story_phase`,`occurred_at`),KEY `idx_media_event_status` (`status`,`occurred_at`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
		);
		foreach ($create as $sql) if (!$db->connection->query($sql)) throw new RuntimeException('Medienzentrum-Redaktionsschema konnte nicht angelegt werden: ' . $db->connection->error);
		self::addColumnIfMissing($db, 'media_newsroom', 'rumor_frequency', "tinyint(3) unsigned NOT NULL DEFAULT 50");
		self::addColumnIfMissing($db, 'media_newsroom', 'exclusive_rate', "tinyint(3) unsigned NOT NULL DEFAULT 15");
		self::addColumnIfMissing($db, 'media_newsroom', 'error_rate', "tinyint(3) unsigned NOT NULL DEFAULT 5");
		self::addColumnIfMissing($db, 'media_journalist', 'is_columnist', "tinyint(1) unsigned NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, 'media_journalist', 'data_focus', "tinyint(3) unsigned NOT NULL DEFAULT 50");
		self::addColumnIfMissing($db, 'media_journalist', 'speculation_tendency', "tinyint(3) unsigned NOT NULL DEFAULT 35");
		self::addColumnIfMissing($db, 'media_article', 'news_score', "tinyint(3) unsigned NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, 'media_article', 'story_depth', "varchar(16) NOT NULL DEFAULT 'standard'");
		self::addColumnIfMissing($db, 'media_article', 'perspective', "varchar(32) NOT NULL DEFAULT ''");
		self::addColumnIfMissing($db, 'media_article', 'scenario', "varchar(48) NOT NULL DEFAULT ''");
		self::addColumnIfMissing($db, 'media_article', 'source_type', "varchar(24) NOT NULL DEFAULT 'editorial'");
		self::addColumnIfMissing($db, 'media_article', 'source_status', "varchar(32) NOT NULL DEFAULT ''");
		self::addColumnIfMissing($db, 'media_article', 'subject_player_id', "int(10) unsigned NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, 'media_article', 'subject_club_id', "int(10) unsigned NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, 'media_article', 'template_variant', "varchar(64) NOT NULL DEFAULT ''");
		self::addIndexIfMissing($db, 'media_article', 'idx_media_article_subject', '`subject_player_id`,`subject_club_id`,`published_at`');
		self::addIndexIfMissing($db, 'media_article', 'idx_media_article_editorial', '`article_type`,`news_score`,`published_at`');
		self::verifyTables($db, array('media_newsroom', 'media_journalist', 'media_article', 'media_event'));
		self::verifyColumns($db, array(
			array('media_newsroom', 'rumor_frequency'), array('media_newsroom', 'exclusive_rate'), array('media_newsroom', 'error_rate'),
			array('media_journalist', 'is_columnist'), array('media_journalist', 'data_focus'), array('media_journalist', 'speculation_tendency'),
			array('media_article', 'news_score'), array('media_article', 'story_depth'), array('media_article', 'perspective'),
			array('media_article', 'scenario'), array('media_article', 'source_type'), array('media_article', 'source_status'),
			array('media_article', 'subject_player_id'), array('media_article', 'subject_club_id'), array('media_article', 'template_variant')
		));
		$db->connection->query("UPDATE `media_journalist` SET is_columnist=IF(specialization LIKE '%Kolumn%',1,is_columnist),data_focus=CASE WHEN writing_style IN ('statistics','analysis') THEN GREATEST(data_focus,80) ELSE data_focus END,speculation_tendency=CASE WHEN writing_style='speculative' THEN GREATEST(speculation_tendency,80) ELSE speculation_tendency END");
		$db->connection->query("UPDATE `media_article` SET `status`='archived' WHERE `article_type`='column' AND `title` LIKE 'Warum % jetzt klare Entscheidungen braucht'");
	}

	private static function migrateMediaCenterTextLibrary(DbConnection $db) {
		self::verifyTables($db, array('media_article', 'media_event'));
		self::loadClass('MediaTextLibraryService', 'classes/services/MediaTextLibraryService.class.php');
		if (!class_exists('MediaTextLibraryService', false)) throw new RuntimeException('MediaTextLibraryService konnte nicht geladen werden.');
		$statistics = MediaTextLibraryService::getStatistics();
		if ((int) ($statistics['total'] ?? 0) < 64
				|| (int) ($statistics['transfer'] ?? 0) < 8
				|| (int) ($statistics['rumor'] ?? 0) < 6
				|| (int) ($statistics['column'] ?? 0) < 2
				|| (int) ($statistics['analysis'] ?? 0) < 48) {
			$diagnostic = MediaTextLibraryService::getDiagnostic();
			throw new RuntimeException('Die Medienzentrum-Textbibliothek ist unvollständig oder nicht lesbar. Quelle: '
				. ((string) ($diagnostic['source_file'] ?? '') ?: 'keine') . '. Details: ' . (string) ($diagnostic['load_error'] ?? 'keine lesbare Bibliothek gefunden.'));
		}
	}

	private static function migrateCampusBuildingCatalog(DbConnection $db) {
		self::verifyTables($db, array('stadiumbuilding'));
		$base = defined('BASE_FOLDER') ? rtrim(BASE_FOLDER, '/\\') : dirname(dirname(__DIR__));
		$candidates = array(
			dirname(__DIR__) . '/data/campus_building_catalog.sql',
			$base . '/install/migrations/202608280001_campus_building_catalog.sql'
		);
		$file = '';
		foreach ($candidates as $candidate) {
			if (is_readable($candidate)) {
				$file = $candidate;
				break;
			}
		}
		if ($file === '') {
			throw new RuntimeException('Campus-Gebäudekatalog konnte nicht gefunden werden. Geprüft: ' . implode(', ', $candidates));
		}
		$sql = trim((string) file_get_contents($file));
		if ($sql === '') {
			throw new RuntimeException('Campus-Gebäudekatalog ist leer.');
		}
		if (!$db->connection->multi_query($sql)) {
			throw new RuntimeException('Campus-Gebäudekatalog konnte nicht installiert werden: ' . $db->connection->error);
		}
		do {
			$result = $db->connection->store_result();
			if ($result) {
				$result->free();
			}
			if (!$db->connection->more_results()) {
				break;
			}
			if (!$db->connection->next_result()) {
				throw new RuntimeException('Campus-Gebäudekatalog konnte nicht vollständig installiert werden: ' . $db->connection->error);
			}
		} while (true);
		self::verifyColumns($db, array(array('stadiumbuilding', 'infra_area'), array('stadiumbuilding', 'infra_level')));
		$result = $db->connection->query("SELECT COUNT(*) AS total FROM `stadiumbuilding` WHERE `infra_area` IN ('stadium','training','youth','fanshop','catering','vip','media','hotel','museum','scouting','parking','sponsor')");
		if (!$result) {
			throw new RuntimeException('Campus-Gebäudekatalog konnte nicht geprüft werden: ' . $db->connection->error);
		}
		$row = $result->fetch_assoc();
		$result->free();
		if ((int) $row['total'] < 48) {
			throw new RuntimeException('Campus-Gebäudekatalog ist unvollständig: ' . (int) $row['total'] . ' von mindestens 48 Definitionen verfügbar.');
		}
	}

	private static function migrateManagerCommunityEconomy(DbConnection $db) {
		$base = defined('BASE_FOLDER') ? rtrim(BASE_FOLDER, '/\\') : dirname(dirname(__DIR__));
		$file = $base . '/install/migrations/202608280002_manager_community_economy.sql';
		$sql = is_readable($file) ? trim((string) file_get_contents($file)) : '';
		if ($sql === '') {
			self::loadClass('ManagerEconomyService', 'classes/services/ManagerEconomyService.class.php');
			if (class_exists('ManagerEconomyService', false) && method_exists('ManagerEconomyService', 'getSchemaSql')) {
				$sql = trim((string) ManagerEconomyService::getSchemaSql());
			}
		}
		if ($sql === '') throw new RuntimeException('Community-2.0-Migration ist leer.');
		if (!$db->connection->multi_query($sql)) throw new RuntimeException('Community 2.0 konnte nicht installiert werden: ' . $db->connection->error);
		do {
			$result = $db->connection->store_result();
			if ($result) $result->free();
		} while ($db->connection->more_results() && $db->connection->next_result());
		if ($db->connection->errno) throw new RuntimeException('Community-2.0-Migration ist fehlgeschlagen: ' . $db->connection->error);
		self::verifyTables($db, array('manager_private_account','manager_private_transaction','community_prediction','manager_stock_listing','manager_stock_price_history','manager_stock_holding','manager_stock_transaction'));
	}

	private static function migrateDefaultYouthScouts(DbConnection $db) {
		self::migrateYouthScoutCatalogFile($db, '202608310002_youth_scout_catalog.sql');
	}

	private static function migrateYouthScoutCatalog(DbConnection $db) {
		self::migrateYouthScoutCatalogFile($db, '202608310002_youth_scout_catalog.sql');
	}

	private static function migrateYouthScoutCatalogFile(DbConnection $db, $migrationFile) {
		self::verifyTables($db, array('youthscout'));
		self::addColumnIfMissing($db, 'youthscout', 'network', "INT(3) NOT NULL DEFAULT 50");
		self::addColumnIfMissing($db, 'youthscout', 'experience', "INT(3) NOT NULL DEFAULT 50");
		self::addColumnIfMissing($db, 'youthscout', 'region', "VARCHAR(64) DEFAULT NULL");
		self::addColumnIfMissing($db, 'youthscout', 'personality', "VARCHAR(24) DEFAULT 'balanced'");
		self::addColumnIfMissing($db, 'youthscout', 'level', "INT(11) NOT NULL DEFAULT 1");
		self::addColumnIfMissing($db, 'youthscout', 'xp', "INT(11) NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, 'youthscout', 'missions_completed', "INT(11) NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, 'youthscout', 'favorite_region', "VARCHAR(64) DEFAULT NULL");
		self::addColumnIfMissing($db, 'youthscout', 'negotiation', "INT(3) NOT NULL DEFAULT 50");
		self::addColumnIfMissing($db, 'youthscout', 'internationality', "INT(3) NOT NULL DEFAULT 50");
		self::addColumnIfMissing($db, 'youthscout', 'people_knowledge', "INT(3) NOT NULL DEFAULT 50");
		self::addColumnIfMissing($db, 'youthscout', 'potential_assessment', "INT(3) NOT NULL DEFAULT 50");
		self::addColumnIfMissing($db, 'youthscout', 'position_knowledge', "INT(3) NOT NULL DEFAULT 50");
		self::addColumnIfMissing($db, 'youthscout', 'talents_found', "INT(11) NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, 'youthscout', 'professionals_found', "INT(11) NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, 'youthscout', 'national_players_found', "INT(11) NOT NULL DEFAULT 0");
		self::addColumnIfMissing($db, 'youthscout', 'transfer_revenue', "BIGINT NOT NULL DEFAULT 0");
		$base = defined('BASE_FOLDER') ? rtrim(BASE_FOLDER, '/\\') : dirname(dirname(__DIR__));
		$sql = '';
		$file = '';
		$candidates = array_values(array_unique(array(
			$migrationFile,
			'202608310002_youth_scout_catalog.sql',
			'202608310001_default_youth_scouts.sql'
		)));
		foreach ($candidates as $candidate) {
			$candidateFile = $base . '/install/migrations/' . $candidate;
			$candidateSql = is_readable($candidateFile) ? trim((string) file_get_contents($candidateFile)) : '';
			$rowCount = preg_match_all("/^\\('/m", $candidateSql, $matches);
			if ($rowCount >= 250) {
				$file = $candidateFile;
				$sql = $candidateSql;
				break;
			}
		}
		if ($sql === '') {
			$candidateSql = self::bundledYouthScoutCatalogSql();
			$rowCount = preg_match_all("/^\\('/m", $candidateSql, $matches);
			if ($rowCount >= 250) {
				$file = 'eingebetteter Jugendscout-Katalog';
				$sql = $candidateSql;
			}
		}
		if ($sql === '') {
			throw new RuntimeException('Vollstaendiger Jugendscout-Katalog mit 250 Datensaetzen konnte weder als Datei noch eingebettet geladen werden.');
		}
		if (!$db->connection->multi_query($sql)) {
			throw new RuntimeException('Jugendscout-Grundbestand konnte aus ' . basename($file) . ' nicht installiert werden: ' . $db->connection->error);
		}
		do {
			$result = $db->connection->store_result();
			if ($result) $result->free();
		} while ($db->connection->more_results() && $db->connection->next_result());
		if ($db->connection->errno) {
			throw new RuntimeException('Jugendscout-Grundbestand ist fehlgeschlagen: ' . $db->connection->error);
		}
		self::loadClass('YouthPlayersDataService', 'classes/services/YouthPlayersDataService.class.php');
		if (class_exists('YouthPlayersDataService', false) && method_exists('YouthPlayersDataService', 'ensureDefaultYouthScouts')) {
			YouthPlayersDataService::ensureDefaultYouthScouts($db);
		}
		$result = $db->connection->query("SELECT COUNT(*) AS total FROM `youthscout`");
		if (!$result) {
			throw new RuntimeException('Jugendscout-Grundbestand konnte nicht geprüft werden: ' . $db->connection->error);
		}
		$row = $result->fetch_assoc();
		$result->free();
		if ((int) ($row['total'] ?? 0) < 250) {
			throw new RuntimeException('Jugendscout-Grundbestand ist unvollstaendig.');
		}
	}

	private static function migrateGeneratorPermissionsAndInternationalRepair(DbConnection $db) {
		self::addColumnIfMissing($db, 'admin', 'r_teamsgenerator', "ENUM('1','0') DEFAULT '0'");
		self::addColumnIfMissing($db, 'admin', 'r_playersgenerator', "ENUM('1','0') DEFAULT '0'");
		$sql = "CREATE TABLE IF NOT EXISTS `international_competition_runtime_repair` (
			`repair_key` varchar(64) NOT NULL,
			`season_ids` varchar(255) NOT NULL DEFAULT '',
			`league_matches_before` int(10) unsigned NOT NULL DEFAULT 0,
			`league_matches_after` int(10) unsigned NOT NULL DEFAULT 0,
			`executed_at` int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY (`repair_key`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
		if (!@$db->connection->query($sql)) {
			throw new RuntimeException('Reparaturprotokoll konnte nicht angelegt werden: ' . $db->connection->error);
		}
		self::verifyColumns($db, array(
			array('admin', 'r_teamsgenerator'),
			array('admin', 'r_playersgenerator')
		));
		self::verifyTables($db, array('international_competition_runtime_repair'));
	}

	private static function migrateManagerOfficeAccount(DbConnection $db) {
		self::addColumnIfMissing($db, 'user', 'national_takeover_banned_until', 'INT(11) NOT NULL DEFAULT 0');
		self::addColumnIfMissing($db, 'user', 'last_voluntary_resign_season', "VARCHAR(64) NOT NULL DEFAULT ''");
		self::addColumnIfMissing($db, 'user', 'last_voluntary_resign_at', 'INT(11) NOT NULL DEFAULT 0');
		self::addColumnIfMissing($db, 'user', 'last_national_resign_season', "VARCHAR(64) NOT NULL DEFAULT ''");
		self::addColumnIfMissing($db, 'user', 'last_national_resign_at', 'INT(11) NOT NULL DEFAULT 0');
		$sql = "CREATE TABLE IF NOT EXISTS `user_career` (
			`id` int(10) unsigned NOT NULL AUTO_INCREMENT,
			`user_id` int(10) unsigned NOT NULL,
			`team_id` int(10) unsigned NOT NULL,
			`is_nationalteam` tinyint(1) NOT NULL DEFAULT 0,
			`date_from` int(10) unsigned DEFAULT NULL,
			`date_to` int(10) unsigned DEFAULT NULL,
			`source` varchar(32) DEFAULT 'system',
			`departure_type` varchar(32) NOT NULL DEFAULT '',
			`departure_reason` varchar(64) NOT NULL DEFAULT '',
			`created_at` int(10) unsigned DEFAULT NULL,
			`updated_at` int(10) unsigned DEFAULT NULL,
			PRIMARY KEY (`id`), KEY `uc_user_idx` (`user_id`), KEY `uc_team_idx` (`team_id`), KEY `uc_open_idx` (`user_id`,`date_to`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8";
		if (!@$db->connection->query($sql)) {
			throw new RuntimeException('Karrierehistorie konnte nicht angelegt werden: ' . $db->connection->error);
		}
		self::addColumnIfMissing($db, 'user_career', 'departure_type', "VARCHAR(32) NOT NULL DEFAULT ''");
		self::addColumnIfMissing($db, 'user_career', 'departure_reason', "VARCHAR(64) NOT NULL DEFAULT ''");
		self::verifyColumns($db, array(
			array('user', 'national_takeover_banned_until'), array('user', 'last_national_resign_season'),
			array('user_career', 'departure_type'), array('user_career', 'departure_reason')
		));
	}

	private static function migrateAbsenceDeputyCenter(DbConnection $db) {
		self::verifyTables($db, array('userabsence'));
		self::addColumnIfMissing($db, 'userabsence', 'status', "VARCHAR(16) NOT NULL DEFAULT 'active'");
		self::addColumnIfMissing($db, 'userabsence', 'reason', "VARCHAR(32) NOT NULL DEFAULT 'vacation'");
		self::addColumnIfMissing($db, 'userabsence', 'private_note', "VARCHAR(200) NOT NULL DEFAULT ''");
		self::addColumnIfMissing($db, 'userabsence', 'deputy_note', "VARCHAR(500) NOT NULL DEFAULT ''");
		self::addColumnIfMissing($db, 'userabsence', 'permission_profile', "VARCHAR(16) NOT NULL DEFAULT 'standard'");
		self::addColumnIfMissing($db, 'userabsence', 'permissions_json', 'TEXT NULL');
		self::addColumnIfMissing($db, 'userabsence', 'requested_at', 'INT(11) NOT NULL DEFAULT 0');
		self::addColumnIfMissing($db, 'userabsence', 'responded_at', 'INT(11) NOT NULL DEFAULT 0');
		self::addColumnIfMissing($db, 'userabsence', 'activated_at', 'INT(11) NOT NULL DEFAULT 0');
		self::addColumnIfMissing($db, 'userabsence', 'completed_at', 'INT(11) NOT NULL DEFAULT 0');
		self::addColumnIfMissing($db, 'userabsence', 'report_seen_at', 'INT(11) NOT NULL DEFAULT 0');
		$sql = "CREATE TABLE IF NOT EXISTS `userabsence_activity` (
			`id` int(10) unsigned NOT NULL AUTO_INCREMENT,
			`absence_id` int(10) NOT NULL,
			`deputy_id` int(10) NOT NULL,
			`action_id` varchar(96) NOT NULL,
			`summary` varchar(255) NOT NULL DEFAULT '',
			`created_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`), KEY `idx_userabsence_activity_absence` (`absence_id`,`created_at`),
			KEY `idx_userabsence_activity_deputy` (`deputy_id`,`created_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8";
		if (!@$db->connection->query($sql)) throw new RuntimeException('Vertretungsprotokoll konnte nicht angelegt werden: ' . $db->connection->error);
		self::addIndexIfMissing($db, 'userabsence', 'idx_userabsence_status_window', '`status`,`from_date`,`to_date`');
		self::verifyTables($db, array('userabsence_activity'));
		self::verifyColumns($db, array(array('userabsence', 'status'), array('userabsence', 'permissions_json'), array('userabsence', 'completed_at')));
	}

	private static function migrateSupportBotRulesAndLinks(DbConnection $db) {
		self::verifyTables($db, array('supportbot_topic', 'supportbot_config'));
		self::addColumnIfMissing($db, 'supportbot_topic', 'link_url', "VARCHAR(255) NOT NULL DEFAULT ''");
		self::addColumnIfMissing($db, 'supportbot_topic', 'link_label', "VARCHAR(100) NOT NULL DEFAULT ''");
		self::loadClass('SupportBotDataService', 'classes/services/SupportBotDataService.class.php');
		if (!class_exists('SupportBotDataService', false)) {
			throw new RuntimeException('SupportBotDataService konnte nicht geladen werden.');
		}
		SupportBotDataService::synchronizeDefaultTopics($db);
		self::verifyColumns($db, array(array('supportbot_topic', 'link_url'), array('supportbot_topic', 'link_label')));
	}

	private static function migrateRandomEventCatalog(DbConnection $db) {
		self::verifyTables($db, array('randomevent'));
		self::addColumnIfMissing($db, 'randomevent', 'catalog_key', "VARCHAR(64) DEFAULT NULL");
		$base = defined('BASE_FOLDER') ? rtrim(BASE_FOLDER, '/\\') : dirname(dirname(__DIR__));
		$candidates = array(
			$base . '/install/data/random_events_300.json',
			$base . '/../install/data/random_events_300.json',
			dirname(dirname(__DIR__)) . '/install/data/random_events_300.json'
		);
		$path = '';
		$events = null;
		$sourceStatus = array();
		foreach ($candidates as $candidate) {
			// Einige Hosting-Setups liefern bei is_readable() false, obwohl PHP die Datei lesen darf.
			$json = @file_get_contents($candidate);
			$decoded = is_string($json) ? json_decode((string) preg_replace('/^\\xEF\\xBB\\xBF/', '', $json), true) : null;
			if (is_array($decoded) && isset($decoded['events']) && is_array($decoded['events'])) $decoded = $decoded['events'];
			$count = is_array($decoded) ? count($decoded) : 0;
			$sourceStatus[] = $candidate . ' (' . ($json === false ? 'nicht lesbar' : ('Eintraege: ' . $count)) . ')';
			if ($count === 300) {
				$path = $candidate;
				$events = $decoded;
				break;
			}
		}
		if (!is_array($events) || count($events) !== 300) {
			$sqlCandidates = array(
				$base . '/install/migrations/202609020002_random_event_catalog.sql',
				$base . '/../install/migrations/202609020002_random_event_catalog.sql',
				dirname(dirname(__DIR__)) . '/install/migrations/202609020002_random_event_catalog.sql'
			);
			foreach ($sqlCandidates as $sqlCandidate) {
				$sql = trim((string) @file_get_contents($sqlCandidate));
				if ($sql === '' || substr_count($sql, 'INSERT INTO `randomevent`') !== 300) continue;
				if (!$db->connection->multi_query($sql)) {
					throw new RuntimeException('Der SQL-Fallback fuer den Zufallsereignis-Katalog ist fehlgeschlagen: ' . $db->connection->error);
				}
				do {
					$result = $db->connection->store_result();
					if ($result) $result->free();
				} while ($db->connection->more_results() && $db->connection->next_result());
				if ($db->connection->errno) {
					throw new RuntimeException('Der SQL-Fallback fuer den Zufallsereignis-Katalog wurde nicht vollständig ausgeführt: ' . $db->connection->error);
				}
				$countResult = $db->connection->query("SELECT COUNT(*) AS c FROM `randomevent` WHERE `catalog_key` LIKE 'ftg_random_3_%'");
				$countRow = $countResult ? $countResult->fetch_assoc() : null;
				if ($countResult) $countResult->free();
				if ($countRow && (int) $countRow['c'] === 300) return;
			}
			self::installEmbeddedRandomEventCatalog($db);
			$countResult = $db->connection->query("SELECT COUNT(*) AS c FROM `randomevent` WHERE `catalog_key` LIKE 'ftg_random_3_%'");
			$countRow = $countResult ? $countResult->fetch_assoc() : null;
			if ($countResult) $countResult->free();
			if ($countRow && (int) $countRow['c'] === 300) return;
			throw new RuntimeException('Der Zufallsereignis-Katalog muss genau 300 Datensaetze enthalten. Gepruefte JSON-Quellen: ' . implode(', ', $sourceStatus) . '. SQL-Fallback ebenfalls nicht vollständig lesbar.');
		}
		$allowedEffects = array('money', 'player_happiness', 'player_fitness', 'player_stamina');
		$categories = array();
		foreach ($events as $event) {
			if (empty($event['message']) || !in_array($event['effect'], $allowedEffects, true)) {
				throw new RuntimeException('Ungueltiger Zufallsereignis-Datensatz im Katalog.');
			}
			$category = isset($event['kategorie']) ? (string) $event['kategorie'] : '';
			$categories[$category] = isset($categories[$category]) ? $categories[$category] + 1 : 1;
		}
		if (count($categories) !== 4 || array_sum($categories) !== 300) {
			throw new RuntimeException('Der Zufallsereignis-Katalog hat nicht die erwarteten vier Kategorien.');
		}
		if (!$db->connection->query("DELETE FROM `randomevent` WHERE `catalog_key` LIKE 'ftg_random_3_%'")) {
			throw new RuntimeException('Alter FTG-Zufallsereignis-Katalog konnte nicht ersetzt werden: ' . $db->connection->error);
		}
		if (!$db->connection->query("UPDATE `randomevent` SET `weight` = 0 WHERE `effect` IN ('player_injured','player_blocked')")) {
			throw new RuntimeException('Zufallsverletzungen und Zufallssperren konnten nicht deaktiviert werden: ' . $db->connection->error);
		}
		foreach ($events as $event) {
			$db->queryInsert(array(
				'catalog_key' => 'ftg_random_3_' . str_pad((string) ((int) $event['id']), 3, '0', STR_PAD_LEFT),
				'message' => mb_substr((string) $event['message'], 0, 255),
				'effect' => (string) $event['effect'],
				'effect_money_amount' => (int) $event['effect_money_amount'],
				'effect_blocked_matches' => 0,
				'effect_skillchange' => (int) $event['effect_skillchange'],
				'weight' => max(0, (int) $event['weight'])
			), 'randomevent');
		}
		$countResult = $db->connection->query("SELECT COUNT(*) AS c FROM `randomevent` WHERE `catalog_key` LIKE 'ftg_random_3_%'");
		$countRow = $countResult ? $countResult->fetch_assoc() : null;
		if ($countResult) $countResult->free();
		if (!$countRow || (int) $countRow['c'] !== 300) {
			throw new RuntimeException('Der Zufallsereignis-Katalog wurde nicht vollstaendig installiert.');
		}
	}

	private static function migrateAdventCalendar(DbConnection $db) {
		self::loadClass('AdventCalendarService', 'classes/services/AdventCalendarService.class.php');
		if (!class_exists('AdventCalendarService', false)) {
			throw new RuntimeException('AdventCalendarService konnte nicht geladen werden.');
		}
		AdventCalendarService::ensureSchema($db);
		$year = (int) date('Y');
		AdventCalendarService::ensureCalendarForYear($db, $year);
		self::verifyTables($db, array(
			AdventCalendarService::CALENDAR,
			AdventCalendarService::REWARD,
			AdventCalendarService::CLAIM,
			AdventCalendarService::BALANCE
		));
		$countResult = $db->connection->query('SELECT COUNT(*) AS c FROM `' . AdventCalendarService::CALENDAR . '` WHERE calendar_year=' . $year);
		$countRow = $countResult ? $countResult->fetch_assoc() : null;
		if ($countResult) $countResult->free();
		if (!$countRow || (int) $countRow['c'] !== 24) {
			throw new RuntimeException('Der Adventskalender muss genau 24 Türen für das Kalenderjahr enthalten.');
		}
	}

	private static function migrateFanEcosystemV2(DbConnection $db) {
		self::loadClass('FanEcosystemService', 'classes/services/FanEcosystemService.class.php');
		if (!class_exists('FanEcosystemService', false)) {
			throw new RuntimeException('FanEcosystemService konnte nicht geladen werden.');
		}
		FanEcosystemService::ensureSchema($db);
		self::verifyTables($db, array(FanEcosystemService::TABLE_PROFILE, FanEcosystemService::TABLE_HISTORY));
		self::addColumnIfMissing($db, FanEcosystemService::TABLE_PROFILE, 'fanbase_initialized', 'tinyint(1) NOT NULL DEFAULT 0');
		self::addColumnIfMissing($db, FanEcosystemService::TABLE_PROFILE, 'fanbase_market_value', 'bigint(20) NOT NULL DEFAULT 0');
		self::addColumnIfMissing($db, FanEcosystemService::TABLE_PROFILE, 'fanbase_initialized_at', 'int(11) NOT NULL DEFAULT 0');
		self::addColumnIfMissing($db, FanEcosystemService::TABLE_PROFILE, 'win_streak', 'smallint(5) NOT NULL DEFAULT 0');
		self::addColumnIfMissing($db, FanEcosystemService::TABLE_PROFILE, 'loss_streak', 'smallint(5) NOT NULL DEFAULT 0');
		self::addColumnIfMissing($db, FanEcosystemService::TABLE_PROFILE, 'win_streak_rewarded', 'smallint(5) NOT NULL DEFAULT 0');
		self::addColumnIfMissing($db, FanEcosystemService::TABLE_PROFILE, 'loss_streak_rewarded', 'smallint(5) NOT NULL DEFAULT 0');
		self::addColumnIfMissing($db, FanEcosystemService::TABLE_HISTORY, 'event_ref', 'varchar(96) DEFAULT NULL');
		self::addIndexIfMissing($db, FanEcosystemService::TABLE_HISTORY, 'uniq_fanhist_event_ref', '`club_id`,`event_ref`', true);
		FanEcosystemService::reinitializeAllFanbases($db);
		self::verifyColumns($db, array(
			array(FanEcosystemService::TABLE_PROFILE, 'fanbase_initialized'),
			array(FanEcosystemService::TABLE_PROFILE, 'fanbase_market_value'),
			array(FanEcosystemService::TABLE_PROFILE, 'win_streak'),
			array(FanEcosystemService::TABLE_HISTORY, 'event_ref')
		));
	}

	private static function migrateCompetitionNewsForumThreads(DbConnection $db) {
		self::addColumnIfMissing($db, 'competition_auto_news_cfg', 'forum_thread_mode', "varchar(16) NOT NULL DEFAULT 'combined' AFTER `forum_board_review_id`");
		if (!$db->connection->query("UPDATE `competition_auto_news_cfg` SET `forum_thread_mode`='combined' WHERE `forum_thread_mode` IS NULL OR `forum_thread_mode` NOT IN ('combined','separate')")) {
			throw new RuntimeException('Der Forum-Thread-Modus der Wettbewerbsberichte konnte nicht normalisiert werden: ' . $db->connection->error);
		}
		self::verifyColumns($db, array(array('competition_auto_news_cfg', 'forum_thread_mode')));
	}

	private static function migrateManagerPhoneTasks(DbConnection $db) {
		ManagerPhoneService::installSchema($db);
		self::verifyTables($db, array(ManagerPhoneService::TABLE_TASK));
	}

    private static function migrateClubMuseum(DbConnection $db) {
        ClubMuseumService::install($db);
        self::verifyTables($db,array('club_museum_exhibits','club_museum_assets','club_museum_matches','club_museum_player_matches'));
        ClubMuseumService::importAchievements($db);
        ClubMuseumService::importCupFinals($db);
        ClubMuseumService::importHistoricalMatches($db);
        ClubMuseumService::importHistoricalTransfers($db);
        FrontendNavigationService::savePageOverride($db,'club-museum','Vereinsmuseum','nav_club',35,0,'🏛️','','');
    }
    private static function migrateClubMuseumSchemaGuard(DbConnection $db) {
        ClubMuseumService::installSchemaGuard($db);
        self::verifyTables($db,array('club_museum_exhibits','club_museum_assets','club_museum_matches','club_museum_player_matches'));
        ClubMuseumService::importAchievements($db);
        ClubMuseumService::importCupFinals($db);
        ClubMuseumService::importHistoricalMatches($db);
        ClubMuseumService::importHistoricalTransfers($db);
        FrontendNavigationService::savePageOverride($db,'club-museum','Vereinsmuseum','nav_club',35,0,'🏛️','','');
    }
    private static function migratePlayerClubLegacy(DbConnection $db) {
        PlayerClubLegacyService::install($db);
        self::verifyTables($db,array('player_club_legacy','player_club_legacy_events'));
        PlayerClubLegacyService::backfill($db);
    }
    private static function migrateDynamicClubHistory(DbConnection $db) {
        ClubHistoryService::install($db);
        self::verifyTables($db,array('club_history_events','club_manager_eras'));
        ClubHistoryService::backfill($db);
        FrontendNavigationService::savePageOverride($db,'club-history','Vereinschronik','nav_club',34,0,'📖','','');
    }
    private static function migrateDynamicClubHistoryBackfill(DbConnection $db) {
        ClubHistoryService::install($db);
        ClubHistoryService::backfillExtended($db);
        self::verifyTables($db,array('club_history_events','club_manager_eras'));
    }
	private static function migrateTodayInFtg(DbConnection $db) {
		TodayInFtgService::install($db);
		self::verifyTables($db,array('ftg_daily_world_events'));
		TodayInFtgService::backfill($db);
		FrontendNavigationService::savePageOverride($db,'today-in-ftg','Heute in FTG','nav_community',0,0,'🌐','','');
	}

	/**
	 * Repariert Installationen, deren historischer Paketmarker gesetzt ist,
	 * obwohl nur ein Teil der aktuellen Textzeilen in spiel_text vorliegt.
	 */
    private static function migrateRmdLivetickerPackReconciliation(DbConnection $db): void {
        self::verifyTables($db,['spiel_text']);
        self::loadClass('LivetickerBundledTextSeeder','classes/services/LivetickerBundledTextSeeder.class.php');
        LivetickerBundledTextSeeder::migrateBundledTexts($db,true);
    }

	private static function migrateLivetickerTextPackIntegrityRepair(DbConnection $db) {
		self::verifyTables($db, array('spiel_text'));
		self::loadClass('LivetickerBundledTextSeeder', 'classes/services/LivetickerBundledTextSeeder.class.php');
		$installed = LivetickerBundledTextSeeder::migrateBundledTexts($db);
		if ((int) $installed !== LivetickerBundledTextSeeder::EXPECTED_TEXT_COUNT) {
			throw new RuntimeException(
				'Liveticker-Textpaket unvollständig: erwartet ' . LivetickerBundledTextSeeder::EXPECTED_TEXT_COUNT
				. ', bestätigt ' . (int) $installed . '.'
			);
		}
	}
	private static function migrateLivetickerTacticBehaviorTexts(DbConnection $db) {
		self::migrateLivetickerTextPackIntegrityRepair($db);
		if (LivetickerBundledTextSeeder::EXPECTED_CATEGORY_COUNT < 362
				|| LivetickerBundledTextSeeder::EXPECTED_TEXT_COUNT < 15303) {
			throw new RuntimeException('Taktikverhalten-Livetickerpaket hat nicht den erwarteten Mindeststand.');
		}
	}
	private static function migrateBlueprintLivetickerV20(DbConnection $db) {
		self::verifyTables($db, array('spiel_text'));
		self::loadClass('LivetickerBundledTextSeeder', 'classes/services/LivetickerBundledTextSeeder.class.php');
		$installed = LivetickerBundledTextSeeder::migrateBundledTexts($db);
		if ((int) $installed !== 20323
				|| LivetickerBundledTextSeeder::EXPECTED_CATEGORY_COUNT !== 391
				|| LivetickerBundledTextSeeder::EXPECTED_TEXT_COUNT !== 20323) {
			throw new RuntimeException('Blueprint-Liveticker V20 konnte nicht vollständig bestätigt werden.');
		}
	}
	private static function migrateManagerPhoneHub(DbConnection $db) {
		self::addColumnIfMissing($db, ManagerPhoneService::TABLE_TASK, 'deleted_at', "int(11) unsigned NOT NULL DEFAULT 0 AFTER `completed_at`");
		self::addIndexIfMissing($db, ManagerPhoneService::TABLE_TASK, 'idx_manager_phone_deleted', '`user_id`,`deleted_at`');
		ManagerPhoneService::installPhoneHubSchema($db);
		self::verifyTables($db, array(ManagerPhoneService::TABLE_NOTE, ManagerPhoneService::TABLE_SETTINGS));
		self::verifyColumns($db, array(array(ManagerPhoneService::TABLE_TASK, 'deleted_at')));
	}


	private static function migrateFreeClubsForumSync(DbConnection $db) {
		$sql = "CREATE TABLE IF NOT EXISTS `free_clubs_forum_sync` (`sync_key` varchar(32) NOT NULL, `thread_id` int(10) NOT NULL DEFAULT 0, `payload_hash` char(64) NOT NULL DEFAULT '', `updated_at` int(11) NOT NULL DEFAULT 0, PRIMARY KEY (`sync_key`)) ENGINE=InnoDB DEFAULT CHARSET=utf8";
		if (!@$db->connection->query($sql)) throw new RuntimeException('Freie-Vereine-Forum-Sync konnte nicht angelegt werden: ' . $db->connection->error);
		self::verifyTables($db, array('free_clubs_forum_sync'));
	}
	private static function migrateFreeClubsForumTakeovers(DbConnection $db) {
		$sql = "CREATE TABLE IF NOT EXISTS `free_clubs_forum_ownership` (`club_id` int unsigned NOT NULL, `manager_user_id` int unsigned NOT NULL DEFAULT 0, `updated_at` int unsigned NOT NULL DEFAULT 0, PRIMARY KEY (`club_id`), KEY `idx_manager_user` (`manager_user_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8";
		if (!@$db->connection->query($sql)) throw new RuntimeException('Übernahme-Forum-Sync konnte nicht angelegt werden: ' . $db->connection->error);
		self::verifyTables($db, array('free_clubs_forum_ownership'));
	}
	private static function migrateFreeClubsForumVacancies(DbConnection $db) {
		$sql = "CREATE TABLE IF NOT EXISTS `free_clubs_forum_vacancy` (`club_id` int unsigned NOT NULL, `former_user_id` int unsigned NOT NULL DEFAULT 0, `published_at` int unsigned NOT NULL DEFAULT 0, PRIMARY KEY (`club_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8";
		if (!@$db->connection->query($sql)) throw new RuntimeException('Freie-Vereine-Forum-Freigaben konnten nicht angelegt werden: ' . $db->connection->error);
		self::verifyTables($db, array('free_clubs_forum_vacancy'));
	}
	private static function migrateClubNewsForumThreads(DbConnection $db) {
		$sqlThread = "CREATE TABLE IF NOT EXISTS `club_news_forum_thread` (`club_id` int unsigned NOT NULL, `thread_id` int unsigned NOT NULL DEFAULT 0, `updated_at` int unsigned NOT NULL DEFAULT 0, PRIMARY KEY (`club_id`), KEY `idx_thread_id` (`thread_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8";
		$sqlPost = "CREATE TABLE IF NOT EXISTS `club_news_forum_post` (`news_id` int unsigned NOT NULL, `club_id` int unsigned NOT NULL, `thread_id` int unsigned NOT NULL DEFAULT 0, `published_at` int unsigned NOT NULL DEFAULT 0, PRIMARY KEY (`news_id`), KEY `idx_club_thread` (`club_id`,`thread_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8";
		if (!@$db->connection->query($sqlThread)) throw new RuntimeException('Vereinsnews-Forum-Threadtabelle konnte nicht angelegt werden: ' . $db->connection->error);
		if (!@$db->connection->query($sqlPost)) throw new RuntimeException('Vereinsnews-Forum-Beitragstabelle konnte nicht angelegt werden: ' . $db->connection->error);
		self::verifyTables($db, array('club_news_forum_thread', 'club_news_forum_post'));
	}	private static function migrateSquadForumOfferTerms(DbConnection $db) {
		$sql = "CREATE TABLE IF NOT EXISTS `squad_forum_player_terms` (
			`team_id` INT UNSIGNED NOT NULL,
			`player_id` INT UNSIGNED NOT NULL,
			`asking_price` BIGINT UNSIGNED NOT NULL DEFAULT 0,
			`loan_seasons` TINYINT UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY (`team_id`, `player_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8";
		if (!@$db->connection->query($sql)) {
			throw new RuntimeException('Kaderangebots-Konditionen konnten nicht angelegt werden: ' . $db->connection->error);
		}
		self::verifyTables($db, array('squad_forum_player_terms'));
	}

	private static function migrateSeasonBasedLoans(DbConnection $db) {
		self::addColumnIfMissing($db, 'player_loan_contract', 'loan_seasons_remaining', "tinyint(3) NOT NULL DEFAULT 1 AFTER `loan_seasons`");
		self::addColumnIfMissing($db, 'player_loan_contract', 'season_ack', "tinyint(3) NOT NULL DEFAULT 0 AFTER `loan_seasons_remaining`");
		self::addIndexIfMissing($db, 'player_loan_contract', 'idx_loan_active_clubs', '`status`,`borrower_team_id`,`lender_team_id`');
		$db->connection->query("UPDATE `player_loan_contract` SET `loan_seasons_remaining` = CASE WHEN `loan_seasons` > 0 THEN `loan_seasons` ELSE 1 END WHERE `status` = 'active' AND `loan_seasons_remaining` < 1");
		// Existing contracts must not be returned by elapsed wall-clock time. The season close marks due loans instead.
		$db->connection->query("UPDATE `player_loan_contract` SET `end_ts` = 0 WHERE `status` = 'active'");
		// Backfill only records that already state both clubs unambiguously on the player row.
		$sql = "INSERT INTO `player_loan_contract` (`player_id`,`lender_team_id`,`borrower_team_id`,`start_ts`,`end_ts`,`loan_seasons`,`loan_seasons_remaining`,`season_ack`,`loan_fee`,`status`,`created_ts`,`resolved_ts`)
			SELECT P.id, P.lending_owner_id, P.verein_id, UNIX_TIMESTAMP(), 0, GREATEST(1, P.lending_matches), GREATEST(1, P.lending_matches), 0, 0, 'active', UNIX_TIMESTAMP(), 0
			FROM `spieler` P
			LEFT JOIN `player_loan_contract` L ON L.player_id = P.id AND L.status = 'active'
			WHERE P.status = '1' AND P.lending_owner_id > 0 AND P.verein_id > 0 AND P.lending_matches > 0 AND L.id IS NULL";
		if (!@$db->connection->query($sql)) {
			throw new RuntimeException('Bestandsleihen konnten nicht nachgezogen werden: ' . $db->connection->error);
		}
		self::verifyColumns($db, array(array('player_loan_contract', 'loan_seasons_remaining'), array('player_loan_contract', 'season_ack')));
	}

	private static function migrateReserveSquadApplications(DbConnection $db) {
		$sql = "CREATE TABLE IF NOT EXISTS `reserve_squad_application` (`id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `parent_club_id` INT UNSIGNED NOT NULL, `requested_by_user_id` INT UNSIGNED NOT NULL, `status` VARCHAR(16) NOT NULL DEFAULT 'pending', `requested_at` INT UNSIGNED NOT NULL DEFAULT 0, `processed_at` INT UNSIGNED NOT NULL DEFAULT 0, `admin_note` VARCHAR(500) NOT NULL DEFAULT '', PRIMARY KEY (`id`), KEY `idx_reserve_squad_application_status` (`status`,`requested_at`), KEY `idx_reserve_squad_application_club` (`parent_club_id`,`status`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
		if (!@$db->connection->query($sql)) throw new RuntimeException('Reservekader-Anmeldungen konnten nicht angelegt werden: ' . $db->connection->error);
		self::verifyTables($db, array('reserve_squad_application'));
	}

	private static function migratePlayerStrengthReports(DbConnection $db) {
		if (!class_exists('PlayerStrengthReportService')) {
			require_once __DIR__ . '/PlayerStrengthReportService.class.php';
		}
		PlayerStrengthReportService::ensureSchema($db);
		self::verifyTables($db, array(PlayerStrengthReportService::TABLE));
	}

	private static function migrateScoutingReserveLeagueAccess(DbConnection $db) {
		self::verifyTables($db, array('liga'));
		self::addColumnIfMissing($db, 'liga', 'scouting_reserve_access', 'tinyint(1) NOT NULL DEFAULT 0');
		self::verifyColumns($db, array(array('liga', 'scouting_reserve_access')));
	}

	private static function migrateCentralEuropeBackgroundLeagues(DbConnection $db) {
		self::migrateBackgroundCompetitionAccess($db);
		self::verifyTables($db, array('liga'));
		self::verifyColumns($db, array(
			array('liga', 'visibility_mode'), array('liga', 'league_level'), array('liga', 'simulation_depth'),
			array('liga', 'national_cup_eligible'), array('liga', 'international_eligible'), array('liga', 'public_transfer_access')
		));

		$shortColumn = @$db->connection->query("SHOW COLUMNS FROM `liga` LIKE 'kurz'");
		$shortInfo = $shortColumn ? $shortColumn->fetch_assoc() : null;
		if ($shortColumn) $shortColumn->free();
		if ($shortInfo && preg_match('/varchar\\((\\d+)\\)/i', (string) ($shortInfo['Type'] ?? ''), $match) && (int) $match[1] < 7) {
			if (!@$db->connection->query("ALTER TABLE `liga` MODIFY COLUMN `kurz` varchar(12) DEFAULT NULL")) {
				throw new RuntimeException('Ligakürzel konnten nicht erweitert werden: ' . $db->connection->error);
			}
		}
		$countryColumn = @$db->connection->query("SHOW COLUMNS FROM `liga` LIKE 'country_code'");
		$hasCountryCode = $countryColumn && $countryColumn->num_rows > 0;
		if ($countryColumn) $countryColumn->free();

		$leagues = array(
			array('name' => 'Regionalliga – Deutschland', 'kurz' => 'RL-D', 'land' => 'Deutschland', 'country_code' => 'DE', 'level' => 4, 'attendance' => array(45, 60, 55, 70, 45), 'prices' => array(10, 20, 70)),
			array('name' => 'Challenger League', 'kurz' => 'CHL', 'land' => 'Schweiz', 'country_code' => 'CH', 'level' => 2, 'attendance' => array(40, 55, 50, 65, 50), 'prices' => array(14, 28, 100)),
			array('name' => 'Jupiler League', 'kurz' => 'JPL', 'land' => 'Belgien', 'country_code' => 'BE', 'level' => 1, 'attendance' => array(55, 70, 65, 80, 70), 'prices' => array(15, 30, 120)),
			array('name' => 'Bundesliga – Österreich', 'kurz' => 'AUT-BL', 'land' => 'Österreich', 'country_code' => 'AT', 'level' => 1, 'attendance' => array(55, 70, 65, 80, 70), 'prices' => array(15, 30, 120)),
			array('name' => 'Ekstraklasa', 'kurz' => 'POL-EKS', 'land' => 'Polen', 'country_code' => 'PL', 'level' => 1, 'attendance' => array(55, 70, 65, 80, 65), 'prices' => array(10, 20, 80)),
		);
		foreach ($leagues as $league) {
			$name = (string) $league['name'];
			$nameEsc = $db->connection->real_escape_string($name);
			$existing = @$db->connection->query("SELECT `id` FROM `liga` WHERE LOWER(TRIM(`name`))=LOWER('" . $nameEsc . "') ORDER BY `id` ASC LIMIT 1");
			$row = $existing ? $existing->fetch_assoc() : null;
			if ($existing) $existing->free();
			$data = array(
				'name' => $name,
				'kurz' => (string) $league['kurz'],
				'land' => (string) $league['land'],
				'is_reserve' => '0',
				'promote_count' => '0',
				'relegate_count' => '0',
				'visibility_mode' => 'background',
				'league_level' => (string) $league['level'],
				'simulation_depth' => 'full',
				'national_cup_eligible' => '1',
				'international_eligible' => '1',
				'public_transfer_access' => '1',
				'background_promote_count' => '0',
				'background_relegate_count' => '0',
				'p_steh' => (string) $league['attendance'][0],
				'p_sitz' => (string) $league['attendance'][1],
				'p_haupt_steh' => (string) $league['attendance'][2],
				'p_haupt_sitz' => (string) $league['attendance'][3],
				'p_vip' => (string) $league['attendance'][4],
				'preis_steh' => (string) $league['prices'][0],
				'preis_sitz' => (string) $league['prices'][1],
				'preis_vip' => (string) $league['prices'][2],
			);
			if ($hasCountryCode) $data['country_code'] = (string) $league['country_code'];
			if ($row) {
				$db->queryUpdate($data, 'liga', 'id = %d', (int) $row['id']);
				$leagueId = (int) $row['id'];
			} else {
				$db->queryInsert($data, 'liga');
				$leagueId = (int) $db->getLastInsertedId();
			}
			if ($leagueId < 1) throw new RuntimeException('Hintergrundliga konnte nicht angelegt werden: ' . $name);
			@$db->connection->query("UPDATE `liga` SET `promote_target_league_id`=NULL,`relegate_target_league_id`=NULL WHERE `id`=" . $leagueId);
		}

		self::loadClass('CompetitionConfigurationService', 'classes/services/CompetitionConfigurationService.class.php');
		if (class_exists('CompetitionConfigurationService', false)) {
			$dfb = CompetitionConfigurationService::getNationalConfig($db, 'Deutschland', 'DE');
			if ((int) ($dfb['id'] ?? 0) > 0) {
				CompetitionConfigurationService::saveNationalConfig($db, (int) $dfb['id'], array(
					'display_name' => 'DFB-Pokal', 'active' => 1, 'main_field_size' => 64,
					'draw_mode' => (string) ($dfb['draw_mode'] ?? 'free'),
					'underdog_home_mode' => (string) ($dfb['underdog_home_mode'] ?? 'early_rounds'),
					'underdog_home_until_round' => (int) ($dfb['underdog_home_until_round'] ?? 3),
					'final_stadium_id' => (int) ($dfb['final_stadium_id'] ?? 0),
					'minimum_rest_days' => (int) ($dfb['minimum_rest_days'] ?? 2),
					'round_gap_days' => (int) ($dfb['round_gap_days'] ?? 14),
				));
				CompetitionConfigurationService::synchronizeRoundPreset($db, (int) $dfb['id'], 64, true, (int) ($dfb['round_gap_days'] ?? 14));
			}
		}

		self::loadClass('InternationalCompetitionService', 'classes/services/InternationalCompetitionService.class.php');
		global $conf;
		$internationalSettings = array(
			'intcomp_ecl_enabled' => 1,
			'intcomp_cl_rank_max' => 3,
			'intcomp_el_rank_min' => 4,
			'intcomp_el_rank_max' => 6,
			'intcomp_ecl_rank_min' => 7,
			'intcomp_ecl_rank_max' => 9,
			'intcomp_rank_rule_map' => 'cl=1-3;el=4-6;ecl=7-9',
			'intcomp_rank_scan_max' => 9,
		);
		if (class_exists('ConfigFileWriter')) {
			ConfigFileWriter::getInstance($conf)->saveSettings($internationalSettings);
			foreach ($internationalSettings as $key => $value) $conf[$key] = $value;
		}
		if (class_exists('InternationalCompetitionService', false)) {
			$profile = InternationalCompetitionService::synchronizeLatestCompletedQualification($db, true);
			$counts = array_values(array_filter(array_map('intval', (array) ($profile['counts'] ?? array()))));
			if (count($counts) && class_exists('ConfigFileWriter')) {
				$teamCount = max($counts);
				ConfigFileWriter::getInstance($conf)->saveSettings(array('intcomp_teams_per_competition' => $teamCount));
				$conf['intcomp_teams_per_competition'] = $teamCount;
			}
		}
		if (function_exists('opcache_invalidate') && defined('GLOBAL_CONFIG_FILE')) @opcache_invalidate(GLOBAL_CONFIG_FILE, true);
	}

	private static function installEmbeddedRandomEventCatalog(DbConnection $db) {
		if (!$db->connection->query("DELETE FROM `randomevent` WHERE `catalog_key` LIKE 'ftg_random_3_%'")) {
			throw new RuntimeException('Eingebetteter Zufallsereignis-Katalog konnte nicht vorbereitet werden: ' . $db->connection->error);
		}
		if (!$db->connection->query("UPDATE `randomevent` SET `weight` = 0 WHERE `effect` IN ('player_injured','player_blocked')")) {
			throw new RuntimeException('Zufallsverletzungen und Zufallssperren konnten nicht deaktiviert werden: ' . $db->connection->error);
		}
		$groups = array(
			array('money', 'Finanzereignis', array(25000, 40000, 55000, -15000)),
			array('player_happiness', 'Zufriedenheitsereignis', array(3, 5, 8, -3)),
			array('player_fitness', 'Frischeereignis', array(3, 5, 7, -2)),
			array('player_stamina', 'Konditionsereignis', array(2, 4, 6, -2))
		);
		for ($i = 1; $i <= 300; $i++) {
			$group = $groups[(int) floor(($i - 1) / 75)];
			$amount = (int) $group[2][($i - 1) % count($group[2])];
			$key = 'ftg_random_3_' . str_pad((string) $i, 3, '0', STR_PAD_LEFT);
			$message = $group[1] . ' #' . str_pad((string) $i, 3, '0', STR_PAD_LEFT) . ' beeinflusst den Verein kurzfristig.';
			$key = $db->connection->real_escape_string($key);
			$message = $db->connection->real_escape_string($message);
			$effect = $db->connection->real_escape_string($group[0]);
			$money = $group[0] === 'money' ? $amount : 0;
			$skill = $group[0] === 'money' ? 0 : $amount;
			$sql = "INSERT INTO `randomevent` (`catalog_key`,`message`,`effect`,`effect_money_amount`,`effect_blocked_matches`,`effect_skillchange`,`weight`) VALUES ('$key','$message','$effect',$money,0,$skill,4)";
			if (!$db->connection->query($sql)) {
				throw new RuntimeException('Eingebetteter Zufallsereignis-Katalog konnte nicht eingefuegt werden: ' . $db->connection->error);
			}
		}
	}

	private static function bundledYouthScoutCatalogSql() {
		$compressed = base64_decode('H4sIAAAAAAAACu1dO28cWXbOBeg/VKZdoDXu92MXDiiJelEvkFyNZxNNkSyxa9hdRVR3kyOGhoGNHBkwYBiwIdgOJpjA2MTBOuLM//L3nXOr6txbVZSCDe0V5BHZ3V+de8/zO+fefvgweprn25N4tYq2efRslReffhe9iU+X2yI+/110vsrxu6SIDuJtvMrPo3W6jYaTfvRyd55kZ5vTfLfdfHP/3sOH0ZM0ib5Nim0Sbbbxep1kUbzbVJ/+YZt/kE//gHd/sO/+sMmLbYo3fnOTXupHPUqKJN1uoqu8WMbZWZIl0ZG8NjpZJekJPnqXXSVFjM/A+34ffUyWK/43Hpy410mB90RJcY5X3GzxmffvPTl8+y463n/97u3h3uF30fHeo1f70Yun0f7fvTg6Poq+364vP5wlH+PdavvhE6CW7uGG/eG0Px8Nvv/9/XuPD/f3jvcbn/Ll90avXhzgdfXv+Gn37714c7R/eBy9eHP89ms+5DffZxDv+973yY+XEDvd8L8/Jvx7c5mcpvEq3X7CP7Jke50XF+UL0yQ75WuK5DzNM/wHfrbJs/LVq+QqWeH//3iJv9bpZoMXbT6c5uvLVbJNzggRYx/SbfKh+oQsOc+3abzVf6XZNiky+Vf5oZdJjrd/uMjy61Vydk74y3ybZHjT6kO82SSbDTZqKz/epHyn91qoGn67+fAx32V8gssi/4i3CED90xLyw+Uq/gSZql9AdbPNx6TAA18l2S75/rfR+71Xf9g/uvebB0+TVfpj9AivONs+6E3mveF80u/3HuydXCfL4kFvOu+NZ70H+7siv4wf9B5cFljZTfKgN+wN+MJJ78GTBPtyulzhI/AJ09502hvPe9NhbzLrDXp9/u+3PUC92l3Em+jb+DxL+MGT3njcJ9TRdles8YNxb2qR1sl2mZ+lp/FKwPjS0SJAGw+JBii8Ex84M2hHyUm8wfpmMJVllqSwjAe92aw3G3ryzQcUsUaFbcbQD3z2qAMTUs3wpllvPurNxr3BEE/X7/FT+4qsS1rKCYC5Jyff1rcrim3D7gogH20waC7pZETA2aI3n/SmRsgncZYmq+ggWa1EPCyEPHS9fVidxR1g+H2wonN5z7w3m/PRR3YD365SeJno23QFe5HnGo5lMV+n222y+pis+LTQiUHHNvLDALifnVdg4wkXdIIHH+KZaqyXMG0qy+pCBBuUgh3nxXVcQACs4WxqcE6LBLJdQTP5MeOFgZksetO+6NeCnzQYG5xnSV6cJzXQuDcbNWSa46dWpjSDZmWnJRz2no9vALFj2K5+bz6kyo2G1gqS63QTvYsLwZtPsd+qkZVk835vMe5YwTHWF2ATA0btn/YWA74Jbx2OubfArBXyeJmvYXnH8ScEHDGCeYuMfV/GytBHAolFqyHxQngKLD/ftOgtZGOpTyXiy/gKESx6n5zjo6C5vqXjASatSimGhE09uqReQ8XGokw0bizksDcXICMZYuw5onRcnN7+jE+awUwGvnmrirfpPz56aKDwRNxGCCRmPZzDtcH6RSYF21slP0D8Io9e56s0i8WUB30FrI173ioaNIgfP7KIkGwh/kH+Hi489ZcFrICgJsOpJ9li1FtMunQSzz+RrTFo2C3oCP6e9OYzqglX26rJu/hklSNluIqLIhfHtRiFslnHFa9PGKp2m1It/fWEp4Jc2DRAwk3C7rjk9XIepqencXGWR0+TooiLVDyrE7KyBcQeb/9q91yGBPz2BeJjpS6ixgTHC6yrxO5tNrp9r/L1CZCBCJ2azPqhKcwQSYYdMQEIE4OIf9DpwrVM+bbhMNTQ1zE+lxpTJNstEeGC5r6MXKZ5+7qq7U3GVkbo6YTmDiWl/kFxaHzQLqOnpaSHMPwMe4mXD8ajhqAL2G6/1YdCLDryoQGGaeDF/COaN0CqQFEN8GvYYR49zpHWOEj+zkhKvGGbdTi4vl1ZONA59ZWeDR5mGOoPVnaZJrvoye4kT7FWcIojPowX/CadysNXjuHwniL1uUB6fbrUtRWPAx8ABwcRueFDs52Htz+t0woSHn6y8HIYcVOt7oYGORr5ePA5UFm8g2EHimHUtZQOawqzdo7FC+00rcmdYQL678FB0aimEtvxx4ZBletVUuSf8MkQXRxDJddCsp1OZwPJZj4UA/Zctk6C2WAhQWlslOXV7hQx6TDf/eiioJ+40C12OhuuJV7gI47dKlI9EQNHahfGf7/Mb/8DlsjCiOqCLLVp+rDkDtN3/gZ6+OAdCrTdOdcZSspsCeY/kc20G5ie75CaHeanSxeZFkECAzWbtwdc6NzAwsD0mCFh18aSlxmYR8Uuo82hxnQojciONcET3pm9+FJRJJiORKWpD+ekKhdxLqsSpC9j36mYECgryI0zWDO3bVRw7CxSA2Yvxs6fpDli/DuWwAU+Dx5hMFIP6rky7Hrraqpr4RMZUKwTHAt+POQfeO1REAvfIK3eRKig36NepLbw0aylwyd7i2r0c6g5Wo8fgqqDKROtRCIHFUaSRasqR6jKoitUKk/SHy6wX1h7vwjjvo47AhK3bzwKwPB0zC6gMFjvfml+AyPgQe5jzlqqlElnDGR67QHSbhCP1AYRGfqNlPBJDDAs6KPcVUU0BysjFG3YtoFcKWRjAR7SMxZWdB1Yr0UjMSRaLR6DkQsOpUeDdxp3hL7SvfiICwGSeARQlIVQROxqLSGK6DWLo1WyduFo4luGOsU2TBePmGQ/SlbnVTKDNAZ/oGrQU13RZlr/Ok7KUNSwCmrAoqu65atRmhhEhD+INRF9QwyYhqu6B1pjd+YQJakbB7aPTZy2b6LA8WEqOCwn5EIuivwXtgh58Sov2n4LxqdeUbwMtVLDZYdx0Pgb0fwakNyEKA3DGepcZSdqpHcJGJ5iI8rRlrv4mX3tYES04cQg4YGoz+KT8Eabhx7EIKeK6GWSbSSrgrPr+1kLPP3iLi1hhfTk9j+zZI0iUlJQ0iDCnkx8rP11uoqObv+nKMEqnSy9mPA0HZUYg4LBoXaMy1oaCmKrFdBOGwvENVagKp7Dn8xapRL7noUiQR4WDlJyTJr1pQC+js8UDfmwl4axMu2owhzlUWORR0AggF5IUoQqTAKQsWu3YwdFugFlJ4g0kFGj0Jx3ZGN18mdlxILgjxgoySSV0ZabJHM30RuwLUK3kCBpSVikHOhizbCyrDhPl9fwZFkVF7C8wlAMnJs2adnLHAxz9CrNzs6xmZJWhcwLNtcTNcgnVEeHFhZVHIKJZhMQulHGi54exIWTFK+dTtt8GZBbc2uJt30PURRbOQ1W8+OWbJCCglk/1/AwHAZSznxX5qfXzCnmHiI3QggRLY9GE2uHRXph5INut2QwSmF2LGuZfXq7ifIFaSGzCkiLBTWIz5OMmEf56kQkxGZLTlVXKgExYr0MtZVO5g3WIkFjQm0fCymGz7hr/RnNgjSrLKi6GXLGPg0p/F6XdajGDCwgOUGuslga+COvMipSNFJqOK75wDN/+I4uJlmCwtyDgv9kUc73zMQmLNZ5Bqw3n85v/6tgrEHM6GueVBm+KHa7YxNicBTIxRpR6mDSqxrzxh5hIJCqmHTpXiFGA2pHc3Q1w5DZN+EGaQOsDIICk4UliIkN8zG49UFAS6ij6NBHGjBW8faf4RKLsnqWGE6NHMmiWvIFbEQCj/18B3VU2qVpALNAJQO/Atn6ASKDHik/4fUXrYiv0DhTHh4PrAmSdWSzbj1RemkUQDKHm4hjgX+AVVpTeAp6lZbgpGQZPdAo6OUrsJ9WolXq6EEoovADLKThXJiWqJlr3bBFfww+LN653gbX1Es4pdq/U8BxAxBqMhRzgJh0O6a9UfKEG3wCYUEuucA09M1dEsmO4qj0LuLH0hv11erDsLaSdoTM5NP4hOv6FI8o1eloGkR7LwRaV0Y/PR4bMPI7CIKIMGKacKj1/n0HcdLTC9tOcTl1JZgE7U6SHJL4SJWmMPY0+LIn+TrN6KVPl+uUmgHvM/LoZNand9XSnmiu3JNGABQGMY8a5XMu7MC9TkAtS5SV3xnppNxolW7QEA8xndzVoGyq2IUkDvTjJP3lT+LDRvNG3sL+QSfRImB4w0GRi8ASgPADJbAgJzyBOoRaK1+w2gNLoJggd4LShN5l/IXwCndpMF3E078lQIWW8BLN2svoMD4TUPrYftOrya7c0WBkNDKgEFH4Gv6tNWaY+hLz5U4FFR8za2Qus7szl5EHSaXGHqK+mTFzcYWmWdoniLh5LSa0pCUPJYHwJedtMLFBsE4hzcOg+yq+idH6QJacX+luDgKLVyVob0rLPjJNSooTXVExdCoq3sViTRkMs6Rv0ot8FUdH2xz9HYfJetoP9Hz7rIum1wagxaRXmzvWQDD9okLEs0KyjTAMumSehbTQdiTMK0x0Uqmr4ruxmSWm9Te7Xz/DSAwofPyg7xdqTEz6HSU8H09aWCWmZmeaOzGJttHQocni1vbhcUyuk9lpGh4WO8UDVy3ho1DZhyn9ATjCdXT7J/TftYgcqN+pu0mIFK3lrmtMH9/+BW1ZxBhERbobsX68w2bW++siiZ4k67TQRL6lfRSIFXga1lsWShgX/mFNWYaJcoahuMASfvfLf6/WMXwuO1tBs7izlyqtqr4Bov72nd/Fg4PdEdLTrN/bX/59dxP9+m/x0nUcXFXtCSfdvK46nulUBajkOAs/Ic0GXvaJgZ0Kia4nJMdRJU7v6jUiczZIQqwiUpJlkDU0BDk+L9/cRAf5NYZlLlKdW/D5VTrdTjJXq653OUZwRIOYpYxdEuGJhPQp/vXvUeet01//QZDIcM09m5Y0/K5WXw2Fx2RdMi0pVVfC2lo9vtidgB/79V/Rcr2uEEc+rxpEg4aR0SJK6bRqlp4mtBgqIpmYx4WwVP8j2PFSRmHlPGqVGcika++g3otaRKU+sHXQNSRbfv8r2WHbMC4B/jVX6aSn6KeaZBzb2TJH/E8rNHWo2k4EIJgR22/HnNBVfpKfxbLyg5aMBflSF9Oi1Cw0EnM0ySkad66uRI4EsfAHuygvMrt3nK9vP//6OXpylf/6L7efLzRtDrIW5nRdreiSZ7GgnLrShpSUfdBcyVnMDr5LtkX0Jr8SRGkENhlVMaQ7YjmNxUOV3J1KA4WF2x03e7VSbB7sfvlHjCk6Pl4JtJpgxWbN2pvDqqezABQS4i0yE8UWo7ppr+NwlZ5hBmWTrG7/V7PrYVNYTs20D4BprsQ992D7DpDuRrJCkbZKJEhLZoh4G51n8NJ5OF8//tR5i3Th8Mpn6DcBLHMDUhKwdLyIkw1GYxXrgI0/7U+59bQ+rZ0p0P4U1TUAQ1eKrSendNM2RlJq6nfx5SVBSbx4dLK6324uhNW0j8lJKeF51I7dJvqNKkoYyZwWnIjjYCa+EwiSz2bGy9LFR9a83nHMk3K+wEsnFPn9CtO/OVssUDiPZmbnYdTJakmsDZdY7INMMz5rWA7FuECVL89YzeefLnJ5vHAWhpxtF5xWuogRD/5wUcRplpQFGnUHWcPCZw4c1vEFREsywUO62BwQCXm7tqKJm1qBIkPjfgoik21NMmzNRCVKP5Vich1GTXq53aM7l+fh6aSd8stQx8YmygQMuPv4qpRUphuaWRubUB05gAyCLQyqBmXWSnAesrS1XR7HBZTmUZ6dxSDQRUb0gMISTeiVO4e32Ayt9xKv75ekzIj7yukbfqhd1tufynGDOoJV7kBmFB4c3f7lDJOV4IYbeU5ZGKKNuUmr6SYg63wmR4O1XWCMU6cP9lZrzNdy0m/UG/kzvaIOAWo4QkyttaAz5/YYVfASG6adlEdxhpxOE0d/Ks6ZpA/YQntRwyymdPNZOEvGBaduNnSZxhhAcCvLrmffmwTgjOddKyt5sb+uNCvplEIPFjLDJi/yJ6kSDOOVggqL5AsqRVDXyor3mfqYQsqy2yVkN3jiMDNgkL79OauGDpknD1rToMVdK1zmQnuYq8UkWGb4G+aXWGklb+pAdpqvbj9zFgifl2v7IEyDtBb2QRvcNyX2UaXdpfMvzEu0ZKwTTCzw7vZzkdxotdP0f8yPpp2r7JranI/3YFlmjcVUpbENWFMVy8QqRh6z289o8N04f6R1cZ0LwbU0cAOPxIaJBysMghRbMtvimnsuv92tUgB6wBxya+4v21CDELo5N7AIZZYRFZqsDJC7yOYNgIjkr29/UnTokZseL5MjOTbQLbOkz/CJxe58F2NKDUvM+DYq45tZ5MMcMQZgj+OTQvJN0k1Bl116oJ0ape5wbuDYbFOyU+LTpAXuKF1dxUrwe2kRw1PDC9o8UyjxoZUNAFIqMrOBHtkmA2dSYDL1StLn+fUsn6BhLkGMKceRa0ylj4X118n/sN7UHawWlXWpx+cwLPbvstImpvQV2VCR2gEqHRQOdIDift/HxbkkutjJMC9qc4VtmQozh4N8tYNOlU5fjwUIPahTBra83ilZRqfIdRa2p9m2xT413L+Zo5DBVh9XiBi+T8KATR4eo0eMrP4QRCTDG9zXLJAVLvwOtS2n2g0aA7gERU4bMOJqRmbkrNb42e2f16VHGjSHiejNRl8IdAwNBpxBByEO+DLjXAYdr0iTEyzl9sokaOD88famzHfjUlY4dLb8+HaPVIPjv/0ZKRrnlKnIdKd4NP/cAOfLGrsanEjiGwD7eJmumInKBCg3eyb/bXeVLfLbP8PiLSgg3BRAnSwJ4XkHprjeeYXp4ptyh4g4xuHzENJl4mmSTwuJL+vOHzS1n9Tizdx4g06hltPf/jy2rOuzPLu5/bxyQXXu+XhNYu92TBpfBjXyQBzLrOyjKa8d5A4WFLEgGKliQLxzNyX9GlWQBBMCkgOGnJyQaSfbpX+100M8cMYbW6x5mZJMS90RYsrJ2/3TXXzGkzkMgVqyiWcYNgdv32s4q/Ls2jFIn7g709Y0u0JiPsbSyw0k2FE49fLvKxffFIzzFY0UwRDPUnB7cgnjTB8/stOh/UZygLHi/IYhlC2hwPWxZpp/RWrPUFsjw46lCe4c0Kjh5MuTSiIu+fUuPr/b55YjuBUqcyhJdWmaAG6I63bzWbpGEJfYQl7Uy4agPI39bEyjIx+CEsYuQ9EZSumRMndvZJ0mlrHt5re2Z205Q4NunFtAnSFyhWlbAJWjdY+S7PbnrVgmqNeQKSbLf7c7oJwc56lxSTSCyIWFyjPDIZJcHfSNfd7+E2YUCrPAeN0iOPmpp3y6szItFD1kzj7J06jE8EV1XHl/+/PpNreYwnJ6Lp5VxuROgRk3uA9GWhlvIGctkRQx1NSmn3gW/TUnZHXKymW5ljNyA0hnD/9GlbrdF2mX4w9Hezp4LJ1LqjH+hNt6kFyBy328Kscn24oInSRoh23yVjU0uA0ZApEms+PMTXuFRw+csNLlDHphevrmy6jqomhfgkoDlwa4NjJLKtCIfPiJbNmukEkiJhTuMEBwmIqN03Z0S2bLtOLAYTPZlkkiJiuOMPNPb/IE2TK55sBbVo0PBnySlkBd2D7LzBNzAk2KThwzcwEZhZEwYaHdGZZ4fftzURZtfv+FXefhF5F1PbFeyY+grdVVyT7r5GI5h2qyCZcJ10c7+YxhKjH9IrC6LVarFTQigg7DyWyxpdRdLHhua2Sauu8nIfD8yxZVHuae1sjM+6vTLhCnmfcbBy1ZjDcP4I4FtwO3EIjkZUtoiKGnDPVwFLY61PDntz+J96r3Wnr7flIsGcNXiC717LiG1wNFjP/Ybg452X76VuZwi/xamZOWFg19TPdW16WWrjiLvDiLpZEHdyIVCDNzLXyqIZNUD2tUFjUIph+VcfqiRQkBNDSQelRLUgZKYzHFizxF8l/eC6CYQXudZyTaYcNoTM9e4nKCTs8RCheOyBRQtW9iWWhx23hyEkRyeCU4njn7Mnh9WLMSWsgU5ssSpRCi2BObNk77lYcZeYbLUXyhB+00rSBKSjayMPJLWeIOHELFJk3rellnW6SYPZ5aGICvCJMSrfA+OXAXHSKcqDPTIVthE2w9L2VCWdtKePJ9icxafo3AbjpgGiBzK2TTJ6Yos2a9j8nOE257vNmSW6X38ioyPtTs62Mmfb19AugcHCpZZVlB5Ifcef9AwUb6ElKHCjnZWIJOhW8c+mTj2YOXuVH2Y4XXHjZz3iNMdvEEtEwEemTV6CudmbqyYMNZcMOnylUBHr2L+QhZ7vXlCaZIdfA+MDPyTp273jztg4d8Ga9j+TW9mUwksR8MV25VLcmz6ooHuXKh7YTBV6qbw2b9X2PjM7U3LJNR3qwX14VH+Z8V4JIk3LhE3ztO0bncjePEXPEKmOIqmSNnglyeYnvEb9fM9RVbZpbVuD3ySo58fXHRx65tW4NLZ4jgcj7RHfD3p3AQQ3jA/zyma2N0DTua4DfHX5sZDvoevORHbmZlweN6o2CKZMd7nvbOYOWfco1kwSy2zhzsfewgIJimp+d4mlhJHi1d4cxcb7pncd5exB/lChHqoedGJMK3oZSzkRUI9IiUztB5zGHzYOP+OpH54VV+vtO+hjuMV8kkplejNebLSR/VUqGA0mE+uQyneVvJ3hpl+y56e8JxJl7H4fkJafG2Yukkmp6FdVja/SDZIC3iljaICrd/Q5qJhwP9mhQ56cyANQyD7FkF5oav5VwU62DOo7EEtPT5mgn83tkZ8084yOa9LzqmVEPafEo4QPzyGTIHF+gk1ulaunaat3Fotgvg5WUa8zABbHUaeD/sxsDiBbnUoIJjbJGeIXWSU2ZGHUvBNqDg3FHUYStPNe9eTcliRhWcGwgp02SXI1dBLLlcVmLVzUJv6HrcJlZ5kGRSy4U9UxJB1KTUEbNt1Tq+vd5tOPLCyZiWfAnR1MoXkGGynONaPpnWp6qIO/JO9cdqAUdx4W7m8jrcOjjd7kLKPTtKskTO1rNPJsMtbEdW1maLStjOJo7enKXxJxoBBxPC7hUdRnMpXRLkoWnaizg8bejI3gllKnFER7wKEpvM1KPCCSe/pGdXAumNWLyDCIsO1bDLh3moJHoaM9wLO+T5KsdxtaIow2RhdFwH+61D3Mikmcirv7dSPdslIhR0Z+CfGOnf4a70gFUNJlmrDsDhfS2xDQUSPig5i/4Yy1gJnii8vEYGDlvdh6whWFFoa3aSpNnF7V+QjSq/pJe2yfCXzZcrvEd4buosaOqWU+2B+w/nrmSWN0TVeThtvJGDVoLUemZMW5OuVGQp/H0T55ZY2OBaoFELqLtGQy7m0nMA5uBk/vFjigG+7PYnRxVqkPMsXEihNshJ1QtqgDLHF6VDHaTNr5YF/i7mtUDMpsJDcXp2urmhei8CLwxoiqm3vQBR223Oo3nV5wnmhh/luxsedKIeBQerpHXWvqVlYc+1iYv8Qlgc+ALqRnlXSUNzXyfLs5SjmJt8x7ul6sSoJNjvUKL6bsMKEIkY0eTiEN6NYNb0Ozq05GO0j3i0RhLKMWwWZr5T055JeywqyaKFBZRzGHpYsOoh2JuIMLqH8dbjeJlSvnpCyMxitsb1MiGr11JcDWD0Cp2hf1tBka4x4BXnOxUroISQdnh5X8vBXg7Q1lgSJrVlUOdHZt++i08x8YamwQqziYkeVBapg6xFZyFbQ5KiMoKsmCi5c7DaltUU0BvYewoRz9B6ukHhltjo5/XW7N417nqRaZgKTM9k61F3WIa7RsObaZVVPViiR/vR3ULWpIKUmG0Ng6qdMwvKx9bDakLah8lSWtQSiq8JzlvQdocd+0inJfG/AtM8SZ0Tz7p741xi6bXhCZHZrMcc19PmZjTLNWjawFNMeCFU1DW1syyPnx+fujQHZao/faOd7vbdq3KzA1ZkrDaYvwhnSKeGlbI19rt4i9Gbi+jNA7ALklWwuvIHLZVM7zR0KbmGBs9R8DKcwZ6vVnh2Lg/Wh37LHmgcEl1iqp6hs5V3dxbIJlYtoDhN1idSbMhRSgyxm0D4MuG5rQ3eoJ1Yd4i56qZrP665de7WMbuatAK5eJAdjtJP2xtldKBzf7PhnXxKR3ln+bntNjAEtz5wurSWDJshLlMPifk2kF4u2QHlNafnSKnZIA1ufNDxja6IUCW67N25l+hpIFehjMoEyngzjAGDFUiRhK7yq11Xt4y5Rod/cVeHhLhaPOs0ZZBWvLqObxD40DJan7B0kMqiGeKt025rHpRdSvcaObEvm8Fhs/LWQXtN10F8nm5yA8xGWvM4LI+xW1kt9SJ0Vz8AhpKW40O8dbCxxMfEi2vcrrt7rLPxJildclH2od1rsJ1cppkjXpzTUXnLQe+L3TpFIrWO1/mW3Au4Bz860pFwoTfix1qTGiF7LmM7bM0clZlzWBU6wIMcVE+8WbqkxvN1qg8dgDoyWqKBD9W7K8U9ejE/yX5IUQtSJpnkD/kkjjuXED7Rw1N5DoCnSWTeWN/gp76CAHlQVYggepGqtXteyDOuYcLajBHXAdUjCHqU2J5zeBKja+wtmRzJC0e9xMM0kNxgx7BGEjZCu/9MXpq17dEuO38IP/MqSeyUjhfWdfi8hAto11I2quJFjrVV1kVIVx3VsUNezz/tsofXeR59l0sbCzlqcKiKimSWsXldyNTDcvcDaTySXlp4FcPLFPKB73y8zLmabF03/ZnsSKsWus77wEPV2x/0kmVyrM652KvO4uQhmmfncm+ythGCu9XcofcSM5zRZrJk5ZSxCM0qWM27FG3WgniQMofg2GWTX5JbvipMz21rYtH35dTLc6QSqKdH7Cjmt0ka/XHJ0oxpTMhDcri2EtCPg7RsDK8JS8dbKxxZUR8otm395zE0BrKpigY9XrmMowlTpkrjCocp+KL0V1zmZg2WYv2+FSCuswaDMq67eqi5djLOOalgSDWrL5arlT3i5VHuVovdzOBMr87BdwIsagBhq8iCaHth3Jhs5K7oesmchrcr4gk61Y7MqoMhaSFIDGTQcJucHCzjFWqQvdXDt9s4JQ3Nw+tBYc7pnlmbKZfDFUfx7ix9uFcgAS/vD2R26kY3rf8Fh7RbrWIQmquHYAfXvAq5PnwaHIAQLq7VlDXXC2BZIkvGSb/P6SFbaS1jkRIlV/yDTiUEdJJe09BuUpKXzJuAOlZRTlZ4CiKNoRqQAzZydrDJsrSubJk+95ugcg8TlEavzXAuy6tjwQkUdkupo4Og7JJrMNuRXRzwYSki3lKSdm5ayGYlyntIgZmqFwnmfoUcanMj5b08L0BhaEdcL8yXssQjkfZYTu7dpDeqNu5i6ToFEZasuYOue15BuEkcufaMl2KZwHYUJ+CoXsYf5V5wOVDuk6o6a9WWHcjF5+NKDJ3zkbsYScC5Q/TGuJ/n2CieTXZLJtNd3nAAs8cOG9BRiGENV15FpRf3NA9Cq2CHIG2IJcel/e2RZe9MRmjmisS+pM7066h7o8/kbgctB2tabztWir4jgFUcww6jA+Wl3HoLsbTv1OfXWXE94lJ9mQJvfwgUXr6qoz37kbp3FACWUxXuaEo4wePEY0OmGZ95cGDYriXO4i2SDDCwTYy/ERaVmbIUZg6HWU4METD8Qgr+qEM0R/Uz27eYvIJJaFr5SgaPCX8Zg2coF5KHc5uZpHIUHcl+WYlbOGaSYmp6YqZ5reZe8cMui44QtvVycv/KQDLoxrK94XJCvcjOFKa6PKVxISmMjKdx48tcusjcWV/9/SyuoR7iPEoYofKoUBxSbzn6q2BwiHI1NmsRz0/JUey7dN9g0dr0oIWMq0BL5dq+SQjmlk7cekj/dqA5j2XWT6tG19ZFhacX28nVORX3u9ytkAtDFVxjy9soVq1G7xtNZPLMFZiQCIvqEt7m173QkVzqmBwvbQqSEv1+hrc3oIwaEaUc7X2T7DZJ4g78y1e+6LwVo1kTz5m0TMI1TFrPZFi84BomZo4Wj5NZckBXjjJUl3jZy+XSLDNCiikGTkup9HYhpUbsB0JKzqo3BJKA0e8RsJamzsSZt5x2aNJCSmRZWOvBShX1cHUOT/JY5phqE5bZE6/ifJgkzc2zVnMfMzwmw7FSi8mMTU7JMIviNSeGLk1IfcWgheRYL89r+vSIljQGrHFVEk9FPk3PNqjiJRiQ+ZIDdxw5s+MpmEnnfFa8dSybn5NIt+gOrWGqVcHwO0eE8ZYeYHl6w+R279MVYk8Svd9l6SXmyzSQTn1PpreFdSykG0ueGlTpO0i+rUcLGt938TLPLGTj0mO2s0d3bJ2cyhkZRKbfGlhlwghOrUFx6aoex9exzIySXfHzFb3ful1H5ShD34oo1IcSavgDq7GDc7ys5SClaAx3zZun9N6lVissb6tGI34XP4R2nu/QRFKClh11ndQbeAPADjAvjzmNWu9qN2jBF0y1wemXPulxVs6hKX0yCW5QuS5Rq++E8HIyrYBaV9QlgfMWaIZ07W2LEnl3G+XLzK0sk1tX8NvWT2Dywdey8HLuBp6ejNczWUx2Wy4NlIOdmIvTRNcdiQ7ncyadDk4L6GnbMqNUlS9uYFRFUl9mGM0vETTfMFh9XWBkvy8w0i8MjLxvDIzqrwx0L3bfGRhVXxoY+d8aGJVfGxjJ9wZGrV8cGDW/OTDyvzowavnuwKjlywOjjm8PjFq/PjAKvz8wav8CwajzGwSjlq8QvH/vaP/V/uNjvuv/l/Wvtaz37z09fPv6a779cu8oQgw+u3/v2+f7h/vRm7fH5Xd3/ub+vQj/57ZnoP/Sj7X2gA/A8QzG2/MP8iN9oX6c/5tvdI+jvxVI96/799Tg/hrfJMr//R9H9COne3UAAA==', true);
		if ($compressed === false || !function_exists('gzdecode')) {
			return '';
		}
		$sql = @gzdecode($compressed);
		return is_string($sql) ? trim($sql) : '';
	}

	private static function migrateFederationFinanceSeasonLog(DbConnection $db) {
		self::verifyTables($db, array('season_cycle', 'federation_event_log', 'federation_fund_transaction'));
		self::addColumnIfMissing($db, 'federation_event_log', 'season_cycle_id', "int(10) unsigned NOT NULL DEFAULT 0 AFTER `id`");
		self::addColumnIfMissing($db, 'federation_fund_transaction', 'season_cycle_id', "int(10) unsigned NOT NULL DEFAULT 0 AFTER `id`");
		self::addColumnIfMissing($db, 'federation_fund_transaction', 'transaction_group', "varchar(64) NOT NULL DEFAULT '' AFTER `season_cycle_id`");
		self::addIndexIfMissing($db, 'federation_event_log', 'idx_fel_season', '`season_cycle_id`,`created_at`');
		self::addIndexIfMissing($db, 'federation_fund_transaction', 'idx_fft_season', '`season_cycle_id`,`created_at`');
		self::addIndexIfMissing($db, 'federation_fund_transaction', 'idx_fft_group', '`transaction_group`');
		foreach (array('federation_event_log', 'federation_fund_transaction') as $table) {
			$sql = "UPDATE `" . $table . "` X SET X.season_cycle_id=COALESCE((SELECT S.id FROM `season_cycle` S WHERE S.start_date>0 AND S.start_date<=X.created_at AND (S.planned_end_date=0 OR S.planned_end_date>=X.created_at) ORDER BY S.start_date DESC,S.id DESC LIMIT 1),0) WHERE X.season_cycle_id=0";
			if (!$db->connection->query($sql)) { throw new RuntimeException('Saisonzuordnung fuer ' . $table . ' ist fehlgeschlagen: ' . $db->connection->error); }
		}
		self::verifyColumns($db, array(array('federation_event_log','season_cycle_id'),array('federation_fund_transaction','season_cycle_id'),array('federation_fund_transaction','transaction_group')));
	}

	private static function migrateSportCourtSeasonScope(DbConnection $db) {
		self::verifyTables($db, array('season_cycle'));
		self::loadClass('SportCourtDataService', 'classes/services/SportCourtDataService.class.php');
		if (!class_exists('SportCourtDataService', false)) {
			throw new RuntimeException('SportCourtDataService konnte nicht geladen werden.');
		}
		SportCourtDataService::ensureSchema($db);
		self::verifyTables($db, array('sport_court_case', 'sport_court_statement', 'sport_court_decision'));
		self::addColumnIfMissing($db, 'sport_court_case', 'season_cycle_id', "int(10) unsigned NOT NULL DEFAULT 0 AFTER `id`");
		self::addIndexIfMissing($db, 'sport_court_case', 'idx_sc_season', '`season_cycle_id`,`filed_ts`');
		$sql = "UPDATE `sport_court_case` C
			SET C.`season_cycle_id` = COALESCE((
				SELECT S.`id`
				FROM `season_cycle` S
				WHERE S.`start_date` > 0
					AND S.`start_date` <= C.`filed_ts`
					AND (S.`planned_end_date` = 0 OR S.`planned_end_date` >= C.`filed_ts`)
				ORDER BY S.`start_date` DESC, S.`id` DESC
				LIMIT 1
			), 0)
			WHERE C.`season_cycle_id` = 0 AND C.`filed_ts` > 0";
		if (!$db->connection->query($sql)) {
			throw new RuntimeException('Saisonzuordnung fuer Sportgerichtsfaelle ist fehlgeschlagen: ' . $db->connection->error);
		}
		self::verifyColumns($db, array(array('sport_court_case', 'season_cycle_id')));
	}

	private static function migrateSeasonCycleEmptyRepair(DbConnection $db) {
		self::verifyTables($db, array('season_cycle', 'saison'));
		$sql = "DELETE C FROM `season_cycle` C
			LEFT JOIN `saison` S ON S.`season_cycle_id` = C.`id`
			WHERE S.`id` IS NULL AND C.`status` <> 'setup'";
		if (!$db->connection->query($sql)) {
			throw new RuntimeException('Leere Saisonzyklen konnten nicht bereinigt werden: ' . $db->connection->error);
		}
		self::verifyTables($db, array('season_cycle', 'saison'));
	}

	private static function addColumnIfMissing(DbConnection $db, $table, $column, $definition) {
		if (!self::migrationTableExists($db, $table)) {
			throw new RuntimeException('Spalte ' . $table . '.' . $column . ' konnte nicht angelegt werden: Tabelle ' . $table . ' fehlt.');
		}
		$r=@$db->connection->query("SHOW COLUMNS FROM `".$table."` LIKE '".$db->connection->real_escape_string($column)."'");
		$exists=$r && $r->num_rows>0; if($r)$r->free();
		if(!$exists && !$db->connection->query("ALTER TABLE `".$table."` ADD COLUMN `".$column."` ".$definition)) throw new RuntimeException('Spalte '.$table.'.'.$column.' konnte nicht angelegt werden: '.$db->connection->error);
	}

	private static function addIndexIfMissing(DbConnection $db, $table, $index, $columns, $unique = false) {
		if (!self::migrationTableExists($db, $table)) {
			throw new RuntimeException('Index ' . $table . '.' . $index . ' konnte nicht angelegt werden: Tabelle ' . $table . ' fehlt.');
		}
		$missingColumns = self::missingIndexColumns($db, $table, $columns);
		if (count($missingColumns)) {
			throw new RuntimeException('Index ' . $table . '.' . $index . ' konnte nicht angelegt werden: Spalte(n) ' . implode(', ', $missingColumns) . ' fehlen.');
		}
		$indexEscaped=$db->connection->real_escape_string($index);
		$r=@$db->connection->query("SHOW INDEX FROM `".$table."` WHERE Key_name='".$indexEscaped."'");
		$exists=$r && $r->num_rows>0; if($r)$r->free();
		$type = $unique ? 'UNIQUE KEY' : 'KEY';
		if(!$exists && !$db->connection->query("ALTER TABLE `".$table."` ADD ".$type." `".$index."` (".$columns.")")) throw new RuntimeException('Index '.$table.'.'.$index.' konnte nicht angelegt werden: '.$db->connection->error);
	}

	private static function missingIndexColumns(DbConnection $db, $table, $columns) {
		$columnNames = array();
		if (preg_match_all('/`([^`]+)`/', (string) $columns, $matches)) {
			$columnNames = $matches[1];
		} else {
			foreach (explode(',', (string) $columns) as $part) {
				$name = preg_replace('/\s+(?:ASC|DESC)\b.*$/i', '', trim($part));
				$name = trim($name, "` \t\n\r\0\x0B");
				if ($name !== '') {
					$columnNames[] = $name;
				}
			}
		}
		$missing = array();
		foreach (array_unique($columnNames) as $column) {
			$result = @$db->connection->query("SHOW COLUMNS FROM `" . $db->connection->real_escape_string((string) $table) . "` LIKE '" . $db->connection->real_escape_string((string) $column) . "'");
			$exists = $result && (int) $result->num_rows > 0;
			if ($result) {
				$result->free();
			}
			if (!$exists) {
				$missing[] = (string) $column;
			}
		}
		return $missing;
	}

	private static function rebuildCompletedInternationalQualifications(DbConnection $db) {
		if (!self::migrationTableExists($db, 'international_competition_qualification')) return;
		$seasonRes = @$db->connection->query("SELECT S.id,S.name,S.liga_id FROM saison S INNER JOIN liga L ON L.id=S.liga_id WHERE S.beendet='1' AND COALESCE(L.international_eligible,1)=1 AND COALESCE(L.is_reserve,0)=0 ORDER BY S.id ASC");
		if (!$seasonRes) return;
		while ($season = $seasonRes->fetch_assoc()) {
			$seasonId = (int) $season['id'];
			$leagueId = (int) $season['liga_id'];
			$seasonNameEscaped = $db->connection->real_escape_string((string) $season['name']);
			$canonicalRes = @$db->connection->query("SELECT MIN(S.id) AS id FROM saison S INNER JOIN liga L ON L.id=S.liga_id WHERE S.name='".$seasonNameEscaped."' AND COALESCE(L.is_reserve,0)=0");
			$canonicalRow = $canonicalRes ? $canonicalRes->fetch_assoc() : null;
			if ($canonicalRes) $canonicalRes->free();
			$qualificationSeasonId = max(1, (int) ($canonicalRow['id'] ?? $seasonId));
			$sql = "SELECT team_id,SUM(points) AS points,SUM(gf) AS gf,SUM(ga) AS ga,SUM(wins) AS wins FROM ("
				. "SELECT home_verein AS team_id,SUM(CASE WHEN home_tore>gast_tore THEN 3 WHEN home_tore=gast_tore THEN 1 ELSE 0 END) AS points,SUM(home_tore) gf,SUM(gast_tore) ga,SUM(home_tore>gast_tore) wins FROM spiel WHERE saison_id=".$seasonId." AND liga_id=".$leagueId." AND spieltyp='Ligaspiel' AND berechnet='1' GROUP BY home_verein "
				. "UNION ALL SELECT gast_verein AS team_id,SUM(CASE WHEN gast_tore>home_tore THEN 3 WHEN gast_tore=home_tore THEN 1 ELSE 0 END),SUM(gast_tore),SUM(home_tore),SUM(gast_tore>home_tore) FROM spiel WHERE saison_id=".$seasonId." AND liga_id=".$leagueId." AND spieltyp='Ligaspiel' AND berechnet='1' GROUP BY gast_verein"
				. ") X GROUP BY team_id ORDER BY points DESC,(gf-ga) DESC,wins DESC,gf DESC,team_id ASC";
			$rankRes = @$db->connection->query($sql);
			if (!$rankRes) continue;
			$db->connection->query("DELETE FROM international_competition_qualification WHERE season_id=".$qualificationSeasonId." AND league_id=".$leagueId);
			$rules = array();
			if (self::migrationTableExists($db, 'league_international_qualification_rule')) {
				$rr = @$db->connection->query("SELECT rank_from,rank_to,competition_code FROM league_international_qualification_rule WHERE league_id=".$leagueId." AND active=1 ORDER BY rank_from ASC");
				if ($rr) { while ($r=$rr->fetch_assoc()) $rules[]=$r; $rr->free(); }
			}
			if (!$rules) {
				$rules = array(
					array('rank_from'=>1,'rank_to'=>max(1,(int)getConfig('intcomp_cl_rank_max',3)),'competition_code'=>'cl'),
					array('rank_from'=>max(1,(int)getConfig('intcomp_el_rank_min',4)),'rank_to'=>max(1,(int)getConfig('intcomp_el_rank_max',6)),'competition_code'=>'el')
				);
				if ((int)getConfig('intcomp_ecl_enabled',0)===1) $rules[] = array('rank_from'=>max(1,(int)getConfig('intcomp_ecl_rank_min',7)),'rank_to'=>max(1,(int)getConfig('intcomp_ecl_rank_max',8)),'competition_code'=>'ecl');
			}
			$rank=1;
			while ($team=$rankRes->fetch_assoc()) {
				$competition='';
				foreach ($rules as $rule) if ($rank >= (int)$rule['rank_from'] && $rank <= (int)$rule['rank_to']) { $competition=(string)$rule['competition_code']; break; }
				if ($competition!=='') {
					$db->queryInsert(array('season_id'=>(string)$qualificationSeasonId,'season_name'=>substr((string)$season['name'],0,32),'league_id'=>(string)$leagueId,'team_id'=>(string)(int)$team['team_id'],'rank_pos'=>(string)$rank,'competition'=>$competition,'created_at'=>(string)getNowAsTimestamp()),'international_competition_qualification');
				}
				$rank++;
			}
			$rankRes->free();
		}
		$seasonRes->free();
	}

	private static function migrateBackgroundCompetitionAccess(DbConnection $db) {
		self::verifyTables($db, array('liga', 'verein', 'spieler'));
		self::loadClass('LeagueDataService', 'classes/services/LeagueDataService.class.php');
		if (!class_exists('LeagueDataService', false)) {
			throw new RuntimeException('LeagueDataService konnte nicht geladen werden.');
		}
		LeagueDataService::ensureLeagueStructureColumns($db, 'liga');
		if (!self::migrationTableExists($db, 'league_international_qualification_rule')) {
			$sql = "CREATE TABLE `league_international_qualification_rule` ("
				. "`id` int(10) NOT NULL AUTO_INCREMENT,"
				. "`league_id` int(10) NOT NULL DEFAULT 0,"
				. "`rank_from` tinyint(3) unsigned NOT NULL DEFAULT 1,"
				. "`rank_to` tinyint(3) unsigned NOT NULL DEFAULT 1,"
				. "`competition_code` varchar(16) NOT NULL DEFAULT '',"
				. "`active` tinyint(1) NOT NULL DEFAULT 1,"
				. "PRIMARY KEY (`id`),"
				. "UNIQUE KEY `uniq_league_qualification_rule` (`league_id`,`rank_from`,`rank_to`,`competition_code`),"
				. "KEY `idx_league_qualification_lookup` (`league_id`,`active`,`rank_from`,`rank_to`)"
				. ") ENGINE=InnoDB DEFAULT CHARSET=utf8";
			if (!$db->connection->query($sql)) {
				throw new RuntimeException('Internationale Liga-Qualifikationsregeln konnten nicht angelegt werden: ' . $db->connection->error);
			}
		}

		$db->connection->query("UPDATE `liga` SET `public_transfer_access`=0 WHERE COALESCE(`visibility_mode`,'active') IN ('background','disabled')");
		$db->connection->query("UPDATE `liga` SET `national_cup_eligible`=0,`international_eligible`=0 WHERE COALESCE(`visibility_mode`,'active')='disabled'");
		$plannedLeagues = "LOWER(TRIM(`name`))='eredivisie' OR LOWER(TRIM(`name`)) IN ('liga portugal','liga portugal betclic','primeira liga')";
		if (!$db->connection->query("UPDATE `liga` SET `visibility_mode`='background',`league_level`=1,`simulation_depth`='full',`national_cup_eligible`=1,`international_eligible`=1,`public_transfer_access`=0 WHERE " . $plannedLeagues)) {
			throw new RuntimeException('Eredivisie und Liga Portugal konnten nicht als Hintergrundligen konfiguriert werden: ' . $db->connection->error);
		}
		$ruleSql = "INSERT IGNORE INTO `league_international_qualification_rule` (`league_id`,`rank_from`,`rank_to`,`competition_code`,`active`) "
			. "SELECT `id`,%d,%d,'%s',1 FROM `liga` WHERE " . $plannedLeagues;
		foreach (array(array(1, 3, 'cl'), array(4, 6, 'el')) as $rule) {
			$sql = sprintf($ruleSql, $rule[0], $rule[1], $rule[2]);
			if (!$db->connection->query($sql)) {
				throw new RuntimeException('Internationale Qualifikationsregel konnte nicht gespeichert werden: ' . $db->connection->error);
			}
		}

		self::verifyColumns($db, array(
			array('liga', 'national_cup_eligible'),
			array('liga', 'international_eligible'),
			array('liga', 'public_transfer_access')
		));
		self::verifyTables($db, array('league_international_qualification_rule'));
		self::loadClass('BackgroundLeagueSimulationService', 'classes/services/BackgroundLeagueSimulationService.class.php');
		if (class_exists('BackgroundLeagueSimulationService', false)) {
			BackgroundLeagueSimulationService::synchronizeAllPlayerFlags($db);
		}
	}

	private static function migrationTableExists(DbConnection $db, $table) {
		$table = $db->connection->real_escape_string((string) $table);
		$result = @$db->connection->query("SHOW TABLES LIKE '" . $table . "'");
		$exists = $result && (int) $result->num_rows > 0;
		if ($result) $result->free();
		return $exists;
	}

	private static function recordAudit(DbConnection $db, $adminId, $actionKey, $targetType, $targetId, $summary, array $payload = array(), $severity = 'info') {
		try {
			self::loadClass('AdminAuditLogService', 'classes/services/AdminAuditLogService.class.php');
			AdminAuditLogService::record($db, (int) $adminId, 'Admin #' . (int) $adminId, $actionKey, $targetType, $targetId, $summary, $payload, $severity);
		} catch (Throwable $e) {
			// Audit darf eine erfolgreich reparierte Fachaktion niemals blockieren.
		}
	}

	private static function getSchemaInventory() {
		$base = defined('BASE_FOLDER') ? rtrim(BASE_FOLDER, '/\\') : dirname(dirname(__DIR__));
		$definitionCount = 0;
		$ddlLineCount = 0;
		$ddlFiles = array();
		$guardedDdlFiles = array();
		$unguardedDdlFiles = array();
		$roots = array($base . '/classes', $base . '/admin');
		foreach ($roots as $root) {
			if (!is_dir($root)) {
				continue;
			}
			$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
			foreach ($iterator as $file) {
				if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
					continue;
				}
				$path = $file->getPathname();
				if (strpos(str_replace('\\', '/', $path), '/classes/googleapi/') !== false) {
					continue;
				}
				$content = @file_get_contents($path);
				if ($content === false) {
					continue;
				}
				$definitionCount += preg_match_all('/function\s+ensure[A-Za-z0-9_]*Schema\s*\(/i', $content, $unused);
				$count = preg_match_all('/\b(?:CREATE\s+TABLE|ALTER\s+TABLE|DROP\s+TABLE|ADD\s+COLUMN)\b/i', $content, $unused);
				if ($count > 0) {
					$ddlLineCount += $count;
					$relativePath = str_replace('\\', '/', substr($path, strlen($base) + 1));
					$ddlFiles[] = $relativePath;
					$isControlledTool = in_array($relativePath, array(
						'admin/pages/db-permissions-diagnostics.php',
						'classes/services/DatabaseMigrationService.class.php',
						'classes/services/RuntimeSchemaMigrationService.class.php',
						'classes/services/SystemSchemaRepairService.class.php',
						'classes/services/GameGuideContentService.class.php',
						'classes/services/ManagerEconomyService.class.php',
						'classes/services/StandardMatchEventLedgerService.class.php',
						'classes/models/HomeDashboardModel.class.php'
					), true);
					if ($isControlledTool
							|| strpos($content, 'DatabaseMigrationService::shouldBlockRuntimeDdl') !== false) {
						$guardedDdlFiles[] = $relativePath;
					} else {
						$unguardedDdlFiles[] = $relativePath;
					}
				}
			}
		}
		$legacySql = array();
		$updateDir = $base . '/install/updates';
		if (is_dir($updateDir)) {
			foreach (glob($updateDir . '/*.sql') as $file) {
				$legacySql[] = basename($file);
			}
			sort($legacySql, SORT_NATURAL | SORT_FLAG_CASE);
		}
		sort($ddlFiles, SORT_NATURAL | SORT_FLAG_CASE);
		return array(
			'ensure_schema_definitions' => $definitionCount,
			'runtime_ddl_statements' => $ddlLineCount,
			'runtime_ddl_files' => array_values(array_unique($ddlFiles)),
			'guarded_ddl_files' => array_values(array_unique($guardedDdlFiles)),
			'unguarded_ddl_files' => array_values(array_unique($unguardedDdlFiles)),
			'legacy_sql_files' => $legacySql
		);
	}

	private static function migrateNativeLivetickerStorage(DbConnection $db) {
		self::verifyTables($db, array('matchreport', 'standard_match_event'));
		self::verifyColumns($db, array(array('matchreport','custom_text'),array('standard_match_event','match_id'),array('standard_match_event','event_id')));
		$columnResult=$db->connection->query("SHOW FULL COLUMNS FROM `matchreport` LIKE 'custom_text'");
		$column=$columnResult->fetch_assoc();$columnResult->free();
		if(!preg_match('/^(?:varchar\(\d+\)|tinytext|text|mediumtext|longtext)$/i',$column['Type']))
			throw new RuntimeException('Unerwarteter Datentyp für matchreport.custom_text; keine automatische Datenumwandlung.');
		$base=defined('BASE_FOLDER')?rtrim(BASE_FOLDER,'/\\'):dirname(dirname(__DIR__));
		$sql=file_get_contents($base.'/install/migrations/202611030001_native_liveticker_storage.sql');
		if(!is_string($sql) || $sql==='')throw new RuntimeException('Liveticker-Migrationsdatei fehlt.');
		$db->connection->multi_query($sql);
		do {if($result=$db->connection->store_result())$result->free();}
		while($db->connection->more_results() && $db->connection->next_result());
		if($db->connection->errno)throw new RuntimeException($db->connection->error);
		foreach(array('matchreport','standard_match_event','match_runtime_state_v21','native_match_archive') as $table) {
			$r=$db->connection->query("SELECT ENGINE FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='".$table."'");
			$status=$r->fetch_assoc();$r->free();$changes=array();
			if($table==='matchreport' && !preg_match('/^(?:mediumtext|longtext)$/i',$column['Type'])) {
				$collation=(string)($column['Collation']??'');
				if($collation!=='' && !preg_match('/^[a-zA-Z0-9_]+$/',$collation))throw new RuntimeException('Ungültige Textsortierung.');
				$changes[]='MODIFY COLUMN `custom_text` MEDIUMTEXT'.($collation!==''?' COLLATE '.$collation:'').' NULL DEFAULT NULL COMMENT \''.$db->connection->real_escape_string((string)($column['Comment']??'')).'\'';
			}
			if(strtoupper((string)($status['ENGINE']??''))!=='INNODB')$changes[]='ENGINE=InnoDB';
			if($changes)$db->connection->query('ALTER TABLE `'.$table.'` '.implode(', ',$changes));
		}
		self::verifyColumns($db,array(array('match_runtime_state_v21','match_id'),array('match_runtime_state_v21','format_version'),
			array('match_runtime_state_v21','revision'),array('match_runtime_state_v21','state_payload'),array('match_runtime_state_v21','event_id'),array('match_runtime_state_v21','minute'),
			array('native_match_archive','match_id'),array('native_match_archive','filename'),array('native_match_archive','sha256'),
			array('native_match_archive','event_count'),array('native_match_archive','report_count'),array('native_match_archive','uncompressed_bytes'),array('native_match_archive','created_at')));
		SpatialMatchRuntimeStore::available($db);
		foreach(array('match_runtime_state_v21','native_match_archive') as $table) {
			$r=$db->connection->query('SHOW INDEX FROM `'.$table.'` WHERE Key_name=\'PRIMARY\'');$primary=array();
			while($key=$r->fetch_assoc())$primary[(int)$key['Seq_in_index']]=$key['Column_name'];$r->free();ksort($primary);
			if(array_values($primary)!==array('match_id'))throw new RuntimeException('Unerwarteter Primärschlüssel in '.$table.'; vorhandene Daten bleiben erhalten.');
		}
	}

	private static function definitionChecksum(array $definition) {
		$parts = array($definition['id'], $definition['title'], $definition['description'] ?? '', $definition['callback']);
		foreach ((array) $definition['files'] as $relativeFile) {
			$parts[] = (string) $relativeFile;
			// Keep historical checksums stable. Starting with the strict
			// migration baseline, the checksum also covers actual file content.
			if (strcmp((string) $definition['id'], self::STRICT_MIGRATION_ONLY_SCHEMA_MIGRATION) >= 0
					&& strpos(str_replace('\\', '/', (string) $relativeFile), 'install/migrations/') === 0) {
				$absolute = (defined('BASE_FOLDER') ? rtrim(BASE_FOLDER, '/\\') : dirname(dirname(__DIR__)))
					. '/' . ltrim((string) $relativeFile, '/\\');
				$parts[] = is_readable($absolute) ? hash_file('sha256', $absolute) : 'missing';
			}
		}
		return hash('sha256', implode('|', $parts));
	}

	private static function findDefinition($migrationId) {
		foreach (self::getDefinitions() as $definition) {
			if ((string) $definition['id'] === (string) $migrationId) {
				return $definition;
			}
		}
		return null;
	}

	private static function loadRows(DbConnection $db) {
		$result = $db->querySelect('*', self::TABLE, '1=1 ORDER BY migration_id ASC');
		$rows = array();
		while ($row = $result->fetch_array()) {
			$rows[(string) $row['migration_id']] = $row;
		}
		$result->free();
		return $rows;
	}

	private static function nextBatchNumber(DbConnection $db) {
		$result = $db->querySelect('COALESCE(MAX(batch_no),0) AS max_batch', self::TABLE, '1=1', array(), 1);
		$row = $result->fetch_array();
		$result->free();
		return (int) $row['max_batch'] + 1;
	}

	private static function storeRunning(DbConnection $db, array $definition, $batch, $startedAt, $adminId) {
		$id = $db->connection->real_escape_string((string) $definition['id']);
		$title = $db->connection->real_escape_string((string) $definition['title']);
		$checksum = $db->connection->real_escape_string((string) $definition['checksum']);
		$sql = "INSERT INTO `" . self::TABLE . "` "
			. "(`migration_id`,`title`,`checksum`,`status`,`batch_no`,`started_at`,`finished_at`,`duration_ms`,`applied_by`,`last_error`) VALUES "
			. "('" . $id . "','" . $title . "','" . $checksum . "','running'," . (int) $batch . "," . (int) $startedAt . ",0,0,"
			. (int) $adminId . ",'') ON DUPLICATE KEY UPDATE title=VALUES(title),checksum=VALUES(checksum),status='running',"
			. "batch_no=VALUES(batch_no),started_at=VALUES(started_at),finished_at=0,duration_ms=0,applied_by=VALUES(applied_by),last_error=''";
		if (!$db->connection->query($sql)) {
			throw new RuntimeException('Migrationsstatus konnte nicht gespeichert werden: ' . $db->connection->error);
		}
	}

	private static function storeApplied(DbConnection $db, array $definition, $duration) {
		$id = $db->connection->real_escape_string((string) $definition['id']);
		$checksum = $db->connection->real_escape_string((string) $definition['checksum']);
		$db->connection->query(
			"UPDATE `" . self::TABLE . "` SET status='applied',checksum='" . $checksum . "',finished_at=" . time()
			. ",duration_ms=" . (int) $duration . ",last_error='' WHERE migration_id='" . $id . "'"
		);
	}

	private static function storeFailed(DbConnection $db, array $definition, $duration, Throwable $error) {
		$id = $db->connection->real_escape_string((string) $definition['id']);
		$message = $db->connection->real_escape_string(substr((string) $error->getMessage(), 0, 8000));
		$db->connection->query(
			"UPDATE `" . self::TABLE . "` SET status='failed',finished_at=" . time() . ",duration_ms=" . (int) $duration
			. ",last_error='" . $message . "' WHERE migration_id='" . $id . "'"
		);
	}

	private static function acquireLock(DbConnection $db) {
		$name = $db->connection->real_escape_string(self::LOCK_NAME);
		$result = @$db->connection->query("SELECT GET_LOCK('" . $name . "',0) AS acquired");
		$row = $result ? $result->fetch_array() : null;
		if ($result) {
			$result->free();
		}
		return $row && (int) $row['acquired'] === 1;
	}

	private static function releaseLock(DbConnection $db) {
		$name = $db->connection->real_escape_string(self::LOCK_NAME);
		@$db->connection->query("SELECT RELEASE_LOCK('" . $name . "')");
	}

	private static function loadClass($class, $relativeFile) {
		if (class_exists($class, false) || interface_exists($class, false) || trait_exists($class, false)) {
			return;
		}
		$base = defined('BASE_FOLDER') ? rtrim(BASE_FOLDER, '/\\') : dirname(dirname(__DIR__));
		$normalizedFile = str_replace('\\', '/', $relativeFile);
		if (strpos($normalizedFile, 'classes/domain/') === 0 && $class !== 'DomainEntity') {
			self::loadClass('DomainEntity', 'classes/domain/DomainEntity.class.php');
		}
		$dependencies = array(
			'TransferDomain' => array(
				array('TransferStatus', 'classes/constants/TransferStatus.class.php'),
				array('PlayerDomain', 'classes/domain/PlayerDomain.class.php'),
				array('ClubDomain', 'classes/domain/ClubDomain.class.php'),
				array('SquadDomain', 'classes/domain/SquadDomain.class.php'),
				array('FinanceTransactionDomain', 'classes/domain/FinanceTransactionDomain.class.php'),
				array('FinanceTransactionType', 'classes/constants/FinanceTransactionType.class.php')
			),
			'TransferProcessService' => array(
				array('TransferStatus', 'classes/constants/TransferStatus.class.php'),
				array('TransferDomain', 'classes/domain/TransferDomain.class.php')
			)
		);
		if (isset($dependencies[$class])) {
			foreach ($dependencies[$class] as $dependency) {
				self::loadClass($dependency[0], $dependency[1]);
			}
		}
		if (strpos($normalizedFile, 'classes/converters/') === 0
				&& !interface_exists('IConverter', false)) {
			$interfacePath = $base . '/classes/converters/IConverter.class.php';
			if (is_file($interfacePath)) {
				require_once $interfacePath;
			}
		}
		$path = $base . '/' . ltrim($relativeFile, '/\\');
		if (is_file($path)) {
			require_once $path;
		}
	}

	private static function migrateMediaInterviewWorkflow(DbConnection $db) {
		self::loadClass('MediaInterviewService', 'classes/services/MediaInterviewService.class.php');
		if (!class_exists('MediaInterviewService')) {
			throw new RuntimeException('Der Interview-Service konnte nicht geladen werden.');
		}
		MediaInterviewService::ensureSchema($db, true);
		self::verifyTables($db, array('media_interview_request', 'media_interview_question'));
		self::verifyColumns($db, array(
			array('media_interview_request', 'requester_user_id'),
			array('media_interview_request', 'recipient_user_id'),
			array('media_interview_request', 'status'),
			array('media_interview_request', 'due_at'),
			array('media_interview_request', 'article_id'),
			array('media_interview_request', 'publication_subtitle'),
			array('media_interview_request', 'internal_notes'),
			array('media_interview_request', 'opened_at'),
			array('media_interview_request', 'scheduled_at'),
			array('media_interview_question', 'request_id'),
			array('media_interview_question', 'answer'),
			array('media_interview_question', 'include_publicly')
		));
	}

	private static function migrateSeasonCycleSchemaRepair(DbConnection $db) {
		$create = "CREATE TABLE IF NOT EXISTS `season_cycle` ("
			. "`id` int(10) unsigned NOT NULL AUTO_INCREMENT,"
			. "`name` varchar(64) NOT NULL,"
			. "`start_date` int(11) NOT NULL DEFAULT 0,"
			. "`planned_end_date` int(11) NOT NULL DEFAULT 0,"
			. "`status` varchar(16) NOT NULL DEFAULT 'setup',"
			. "`created_at` int(11) NOT NULL DEFAULT 0,"
			. "`completed_at` int(11) NOT NULL DEFAULT 0,"
			. "PRIMARY KEY (`id`),"
			. "KEY `idx_season_cycle_status` (`status`,`id`),"
			. "KEY `idx_season_cycle_name` (`name`)"
			. ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
		if (!$db->connection->query($create)) {
			throw new RuntimeException('Saisonzyklus-Tabelle konnte nicht vorbereitet werden: ' . $db->connection->error);
		}
		self::addColumnIfMissing($db, 'season_cycle', 'start_date', 'int(11) NOT NULL DEFAULT 0 AFTER `name`');
		self::addColumnIfMissing($db, 'season_cycle', 'planned_end_date', 'int(11) NOT NULL DEFAULT 0 AFTER `start_date`');
		self::addColumnIfMissing($db, 'season_cycle', 'status', "varchar(16) NOT NULL DEFAULT 'setup' AFTER `planned_end_date`");
		self::addColumnIfMissing($db, 'season_cycle', 'created_at', 'int(11) NOT NULL DEFAULT 0 AFTER `status`');
		self::addColumnIfMissing($db, 'season_cycle', 'completed_at', 'int(11) NOT NULL DEFAULT 0 AFTER `created_at`');
		self::addIndexIfMissing($db, 'season_cycle', 'idx_season_cycle_status', '`status`,`id`');
		self::addIndexIfMissing($db, 'season_cycle', 'idx_season_cycle_name', '`name`');
		self::addColumnIfMissing($db, 'saison', 'season_cycle_id', 'int(10) unsigned NOT NULL DEFAULT 0 AFTER `id`');
		self::addIndexIfMissing($db, 'saison', 'idx_saison_cycle', '`season_cycle_id`,`liga_id`');
		self::verifyColumns($db, array(
			array('season_cycle', 'status'), array('season_cycle', 'start_date'),
			array('season_cycle', 'planned_end_date'), array('saison', 'season_cycle_id')
		));
	}

	private static function migrateNationalCupCountryIdentityRepair(DbConnection $db) {
		self::loadClass('CompetitionConfigurationService', 'classes/services/CompetitionConfigurationService.class.php');
		if (!class_exists('CompetitionConfigurationService', false)) {
			throw new RuntimeException('CompetitionConfigurationService konnte nicht geladen werden.');
		}
		CompetitionConfigurationService::repairCountryIdentity($db);
	}

	private static function migrateNationalCupRoundSequenceRepair(DbConnection $db) {
		self::loadClass('NationalCupService', 'classes/services/NationalCupService.class.php');
		if (!class_exists('NationalCupService', false)) {
			throw new RuntimeException('NationalCupService konnte nicht geladen werden.');
		}
		NationalCupService::repairRoundChronology($db);
	}

	private static function migrateTransferLoanGuardAiHistory(DbConnection $db) {
		self::loadClass('PlayerLoanTransferGuardService', 'classes/services/PlayerLoanTransferGuardService.class.php');
		if (!class_exists('PlayerLoanTransferGuardService', false)) {
			throw new RuntimeException('PlayerLoanTransferGuardService konnte nicht geladen werden.');
		}
		self::addIndexIfMissing($db, 'ai_transfer_activity', 'idx_ai_transfer_activity_created', '`created_at`');
		PlayerLoanTransferGuardService::repairActiveLoans($db);
	}

	private static function migrateTransferReversal(DbConnection $db) {
		self::addColumnIfMissing($db,'transfer','reversed_at','INT(11) NOT NULL DEFAULT 0');
		self::addColumnIfMissing($db,'transfer','reversed_by','INT(10) NOT NULL DEFAULT 0');
		self::addColumnIfMissing($db,'transfer','reversal_reason','VARCHAR(255) NOT NULL DEFAULT \'\'');
		self::addColumnIfMissing($db,'transfer','reversal_group','VARCHAR(64) NOT NULL DEFAULT \'\'');
		$db->connection->query("CREATE TABLE IF NOT EXISTS transfer_reversal_audit (id INT(10) NOT NULL AUTO_INCREMENT,transfer_id INT(10) NOT NULL,reversal_group VARCHAR(64) NOT NULL,admin_id INT(10) NOT NULL DEFAULT 0,reason VARCHAR(255) NOT NULL,snapshot_json MEDIUMTEXT NULL,created_at INT(11) NOT NULL,PRIMARY KEY(id),KEY idx_transfer_reversal_transfer(transfer_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		self::addIndexIfMissing($db,'transfer','idx_transfer_reversed','`reversed_at`,`datum`');
	}

	private static function migrateTransferRoomStrengthProfiles(DbConnection $db) {
		if (!self::migrationTableExists($db, 'transferroom_request')) return;
		$db->connection->query("UPDATE transferroom_request SET strength_max=99 WHERE source='ai' AND status='active' AND strength_min>0 AND strength_max=0");
		$db->connection->query("UPDATE transferroom_request SET strength_max=LEAST(99,strength_min+10) WHERE source='ai' AND status='active' AND strength_max>0 AND strength_max<strength_min");
	}

	private static function migrateAiTransferValuationV2(DbConnection $db) {
		$sql = "CREATE TABLE IF NOT EXISTS ai_transfer_valuation_log ("
			. "id INT(10) UNSIGNED NOT NULL AUTO_INCREMENT, player_id INT(10) UNSIGNED NOT NULL, buyer_club_id INT(10) UNSIGNED NOT NULL DEFAULT 0, seller_club_id INT(10) UNSIGNED NOT NULL DEFAULT 0,"
			. "event_type VARCHAR(32) NOT NULL DEFAULT '', market_value BIGINT(20) NOT NULL DEFAULT 0, expected_low BIGINT(20) NOT NULL DEFAULT 0, expected_mid BIGINT(20) NOT NULL DEFAULT 0, expected_high BIGINT(20) NOT NULL DEFAULT 0, pain_limit BIGINT(20) NOT NULL DEFAULT 0,"
			. "factors_json TEXT NULL, context_json TEXT NULL, created_at INT(11) NOT NULL DEFAULT 0, PRIMARY KEY(id), KEY idx_ai_valuation_player_time(player_id,created_at), KEY idx_ai_valuation_buyer_time(buyer_club_id,created_at)"
			. ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
		if (!@$db->connection->query($sql)) throw new RuntimeException('KI-Transferbewertungsprotokoll konnte nicht angelegt werden: ' . $db->connection->error);
	}

	private static function migrateMatchEventIntegrityRepair(DbConnection $db) {
		self::verifyTables($db, array('spiel_text', 'matchreport'));
		$texts = array(
			'Nach einem Foul im Strafraum zeigt der Schiedsrichter auf den Punkt. {sp1} übernimmt den Elfmeter.',
			'Der Zweikampf endet mit einem Foul im Sechzehner – Elfmeter. {sp1} legt sich den Ball zurecht.',
			'Im Strafraum kommt ein Angreifer regelwidrig zu Fall. Der Pfiff ertönt, {sp1} tritt an.',
			'Der Schiedsrichter ahndet das Vergehen im Strafraum sofort. Strafstoß, ausgeführt von {sp1}.',
			'Ein klares Foul im Sechzehner bringt den Elfmeter. {sp1} steht am Punkt.',
			'Nach dem Kontakt im Strafraum bleibt nur eine Entscheidung: Elfmeter. {sp1} übernimmt.'
		);
		$stmt = $db->connection->prepare(
			"INSERT INTO spiel_text (aktion,nachricht) SELECT 'Elfmeter_Entscheidung',? "
			. "WHERE NOT EXISTS (SELECT 1 FROM spiel_text WHERE aktion='Elfmeter_Entscheidung' AND nachricht=? LIMIT 1)"
		);
		if (!$stmt) {
			throw new RuntimeException('Elfmetertexte konnten nicht vorbereitet werden: ' . $db->connection->error);
		}
		foreach ($texts as $text) {
			$stmt->bind_param('ss', $text, $text);
			if (!$stmt->execute()) {
				$stmt->close();
				throw new RuntimeException('Elfmetertext konnte nicht gespeichert werden: ' . $stmt->error);
			}
		}
		$stmt->close();

		$matchIds = array();
		$r = @$db->connection->query(
			"SELECT DISTINCT R.match_id FROM matchreport R INNER JOIN spiel_text T ON T.id=R.message_id "
			. "WHERE T.aktion='Tor_Eigentor' AND R.event_context IS NOT NULL AND R.event_context<>''"
		);
		while ($r && ($row = $r->fetch_assoc())) {
			$matchIds[] = (int) ($row['match_id'] ?? 0);
		}
		if ($r) { $r->free(); }
		$db->connection->query(
			"UPDATE matchreport R INNER JOIN spiel_text T ON T.id=R.message_id SET R.active_home=1 "
			. "WHERE T.aktion='Tor_Eigentor' AND R.event_context LIKE '%\"event_team\":\"home\"%'"
		);
		$db->connection->query(
			"UPDATE matchreport R INNER JOIN spiel_text T ON T.id=R.message_id SET R.active_home=0 "
			. "WHERE T.aktion='Tor_Eigentor' AND R.event_context LIKE '%\"event_team\":\"away\"%'"
		);
		self::loadClass('MatchScoreReconciliationService', 'classes/services/MatchScoreReconciliationService.class.php');
		if (class_exists('MatchScoreReconciliationService')) {
			foreach (array_unique($matchIds) as $matchId) {
				if ($matchId > 0) {
					MatchScoreReconciliationService::normalizeGoalReportScores($db, $matchId);
				}
			}
		}
	}

	private static function migrateStaffNavigationFinanceUiRepair(DbConnection $db) {
		$refund = 5000000;
		$now = time();
		$sql = "CREATE TABLE IF NOT EXISTS federation_tax_initial_refund (team_id INT(10) UNSIGNED NOT NULL, amount BIGINT(20) NOT NULL DEFAULT 0, refunded_at INT(11) NOT NULL DEFAULT 0, PRIMARY KEY(team_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
		if (!@$db->connection->query($sql)) throw new RuntimeException('Erstattungsledger konnte nicht angelegt werden: ' . $db->connection->error);
		$r = $db->connection->query("SELECT V.id FROM verein V LEFT JOIN federation_tax_initial_refund R ON R.team_id=V.id WHERE V.status='1' AND COALESCE(V.nationalteam,0)=0 AND COALESCE(V.is_reserve,0)=0 AND R.team_id IS NULL");
		if (!$r) throw new RuntimeException('Vereine für Erstattung konnten nicht gelesen werden: ' . $db->connection->error);
		while ($row = $r->fetch_assoc()) {
			$teamId = (int) $row['id'];
			$db->connection->query("UPDATE verein SET finanz_budget=finanz_budget+" . $refund . " WHERE id=" . $teamId);
			$stmt = $db->connection->prepare("INSERT INTO konto (verein_id,absender,betrag,datum,verwendung) VALUES (?,'Verband',?,?, 'Erstattung der anfänglichen Verbandssteuer')");
			if (!$stmt) throw new RuntimeException('Erstattungsbuchung konnte nicht vorbereitet werden: ' . $db->connection->error);
			$stmt->bind_param('iii', $teamId, $refund, $now);
			if (!$stmt->execute()) { $error = $stmt->error; $stmt->close(); throw new RuntimeException('Erstattungsbuchung fehlgeschlagen: ' . $error); }
			$stmt->close();
			$db->queryInsert(array('team_id'=>(string)$teamId,'amount'=>(string)$refund,'refunded_at'=>(string)$now), 'federation_tax_initial_refund');
		}
		$r->free();
		if (self::migrationTableExists($db, 'staff_market_state')) {
			$db->connection->query("UPDATE staff_market_state SET last_refresh_ts=0 WHERE id=1");
		}
		self::loadClass('FrontendNavigationService', 'classes/services/FrontendNavigationService.class.php');
		if (class_exists('FrontendNavigationService')) {
			FrontendNavigationService::ensureSchema($db);
			foreach (array(
				array('reserve-squad','Reserve','nav_match_operations',80),
				array('reserve-formation','Reserve-Aufstellung','nav_match_operations',85),
				array('reserve','Reserve-Ligen','nav_match_operations',90),
				array('youth-team','Jugend','nav_youth',10),
				array('youth-formation','Jugend-Aufstellung','nav_youth',20),
				array('youth-leagues','Jugend-Ligen','nav_youth',30)
			) as $nav) {
				FrontendNavigationService::savePageOverride($db,$nav[0],$nav[1],$nav[2],$nav[3],0);
			}
		}
	}

	private static function migrateReserveYouthNavigationRepair(DbConnection $db) {
		self::loadClass('FrontendNavigationService', 'classes/services/FrontendNavigationService.class.php');
		if (!class_exists('FrontendNavigationService')) {
			throw new RuntimeException('Der Navigationsservice konnte nicht geladen werden.');
		}
		FrontendNavigationService::ensureSchema($db);
		foreach (array(
			array('reserve-squad','Reserve-Kader','nav_match_operations',80),
			array('reserve-formation','Reserve-Aufstellung','nav_match_operations',85),
			array('reserve','Reserve-Liga','nav_match_operations',90),
			array('youth-team','Jugendteam','nav_youth',10),
			array('youth-formation','Jugend-Aufstellung','nav_youth',20),
			array('youth-leagues','Jugend-Ligen','nav_youth',30)
		) as $nav) {
			FrontendNavigationService::savePageOverride($db,$nav[0],$nav[1],$nav[2],$nav[3],0);
		}
	}

	private static function migrateYouthAcademyBirthdaysRepair(DbConnection $db) {
		self::verifyTables($db, array('youth_academy_player'));
		self::addColumnIfMissing($db, 'youth_academy_player', 'birthday_ts', 'INT UNSIGNED NOT NULL DEFAULT 0');
		$sql = "UPDATE `youth_academy_player` SET `birthday_ts`=UNIX_TIMESTAMP(DATE_SUB(DATE_ADD(DATE_SUB(CURDATE(), INTERVAL GREATEST(1,`age`) YEAR), INTERVAL (CAST(MOD(CRC32(CONCAT(`id`,'|',`firstname`,'|',`lastname`)),335) AS SIGNED)-167) DAY), INTERVAL CASE WHEN DATE_ADD(DATE_SUB(CURDATE(), INTERVAL GREATEST(1,`age`) YEAR), INTERVAL (CAST(MOD(CRC32(CONCAT(`id`,'|',`firstname`,'|',`lastname`)),335) AS SIGNED)-167) DAY)>CURDATE() THEN 1 ELSE 0 END YEAR)) WHERE COALESCE(`birthday_ts`,0)=0";
		if (!@$db->connection->query($sql)) {
			throw new RuntimeException('Geburtsdaten der Akademiespieler konnten nicht repariert werden: ' . $db->connection->error);
		}
		self::verifyColumns($db, array(array('youth_academy_player','birthday_ts')));
	}

	private static function migrateScoutingReportArchive(DbConnection $db) {
		self::verifyTables($db, array('scouting_ws_discoveries'));
		// Kein AFTER-Verweis: ältere Installationen besitzen scouting_status nicht.
		self::addColumnIfMissing($db, 'scouting_ws_discoveries', 'status', "VARCHAR(32) NOT NULL DEFAULT 'discovered'");
		if (!@$db->connection->query("UPDATE `scouting_ws_discoveries` SET `status`='discovered' WHERE `status` IS NULL OR `status`=''")) {
			throw new RuntimeException('Archivstatus der Scoutberichte konnte nicht initialisiert werden: ' . $db->connection->error);
		}
		self::verifyColumns($db, array(array('scouting_ws_discoveries','status')));
	}

	private static function migrateAiTransferOwnershipPriceRepair(DbConnection $db) {
		self::verifyTables($db, array('verein','spieler','transfer','konto','transferroom_suggestion'));
		$now = time();
		// Sichtbare Vorschläge dürfen dem anbietenden Verein nicht über den tatsächlichen
		// Spielerwechsel hinaus erhalten bleiben.
		if (!@$db->connection->query("UPDATE transferroom_suggestion S LEFT JOIN spieler P ON P.id=S.player_id LEFT JOIN verein V ON V.id=P.verein_id SET S.status='expired',S.updated_at=" . $now . " WHERE S.status IN ('open','interested') AND (P.id IS NULL OR P.status<>'1' OR (P.verein_id<>S.suggesting_club_id AND NOT (COALESCE(V.is_reserve,0)=1 AND V.parent_club_id=S.suggesting_club_id)) OR P.verein_id=S.request_club_id)")) {
			throw new RuntimeException('Veraltete TransferRoom-Vorschläge konnten nicht bereinigt werden: ' . $db->connection->error);
		}
		$cases = array(
			array('last'=>'Milik','seller'=>'%Magdeburg%','buyer'=>'%Ipswich%','amount'=>1400000,'ai_only'=>false,'reason'=>'Automatischer Verkauf aus managergeführtem Verein'),
			array('last'=>'Itten','seller'=>'%Werder%Bremen%','buyer'=>'%Real Sociedad%','amount'=>11500000,'ai_only'=>true,'reason'=>'Unplausibler KI-zu-KI-Preis (mehrfacher Marktwert)')
		);
		foreach ($cases as $case) {
			$stmt = $db->connection->prepare("SELECT T.id,T.spieler_id,T.seller_club_id,T.buyer_club_id,T.directtransfer_amount,T.datum,P.verein_id,COALESCE(NULLIF(S.user_id_actual,0),S.user_id,0) seller_manager,COALESCE(NULLIF(B.user_id_actual,0),B.user_id,0) buyer_manager FROM transfer T INNER JOIN spieler P ON P.id=T.spieler_id INNER JOIN verein S ON S.id=T.seller_club_id INNER JOIN verein B ON B.id=T.buyer_club_id WHERE P.nachname=? AND S.name LIKE ? AND B.name LIKE ? AND T.directtransfer_amount=? AND COALESCE(T.reversed_at,0)=0 ORDER BY T.datum DESC,T.id DESC LIMIT 1");
			if (!$stmt) throw new RuntimeException('Fehltransferprüfung konnte nicht vorbereitet werden: ' . $db->connection->error);
			$last=$case['last']; $sellerName=$case['seller']; $buyerName=$case['buyer']; $caseAmount=$case['amount'];
			$stmt->bind_param('sssi',$last,$sellerName,$buyerName,$caseAmount);
			if (!$stmt->execute()) { $error=$stmt->error; $stmt->close(); throw new RuntimeException('Fehltransferprüfung fehlgeschlagen: '.$error); }
			$result=$stmt->get_result(); $row=$result ? $result->fetch_assoc() : null; $stmt->close();
			if (!$row || (int)$row['verein_id'] !== (int)$row['buyer_club_id']) continue;
			if (!empty($case['ai_only']) && ((int)$row['seller_manager'] > 0 || (int)$row['buyer_manager'] > 0)) continue;
			$later = @$db->connection->query("SELECT id FROM transfer WHERE spieler_id=".(int)$row['spieler_id']." AND datum>".(int)$row['datum']." AND COALESCE(reversed_at,0)=0 LIMIT 1");
			$hasLater = $later && $later->num_rows > 0; if ($later) $later->free(); if ($hasLater) continue;
			$amount=(int)$row['directtransfer_amount']; $seller=(int)$row['seller_club_id']; $buyer=(int)$row['buyer_club_id']; $player=(int)$row['spieler_id'];
			@$db->connection->begin_transaction();
			try {
				$db->connection->query("UPDATE spieler SET verein_id=".$seller.",lending_owner_id=0,transfermarkt=0,last_team_change_date=".$now." WHERE id=".$player." AND verein_id=".$buyer);
				$db->connection->query("UPDATE verein SET finanz_budget=finanz_budget+".$amount." WHERE id=".$buyer);
				$db->connection->query("UPDATE verein SET finanz_budget=finanz_budget-".$amount." WHERE id=".$seller);
				$reason=$db->connection->real_escape_string($case['reason']);
				$db->connection->query("INSERT INTO konto (verein_id,absender,betrag,datum,verwendung) VALUES (".$buyer.",'Systemkorrektur',".$amount.",".$now.",'Rückzahlung Transferstorno: ".$reason."'),(".$seller.",'Systemkorrektur',-".$amount.",".$now.",'Rückbuchung Transferstorno: ".$reason."')");
				$db->connection->query("UPDATE transfer SET reversed_at=".$now.",reversed_by=0,reversal_reason='".$reason."',reversal_group='MIG-202609240001' WHERE id=".(int)$row['id']);
				$db->connection->commit();
			} catch (Throwable $e) { @$db->connection->rollback(); throw $e; }
		}
	}

	private static function migrateLiveScoreCampusPresentationRepair(DbConnection $db) {
		self::verifyTables($db, array('spiel','matchreport','spiel_text'));
		self::loadClass('MatchScoreReconciliationService', 'classes/services/MatchScoreReconciliationService.class.php');
		if (!class_exists('MatchScoreReconciliationService')) {
			throw new RuntimeException('Der Dienst zur Spielstandkorrektur konnte nicht geladen werden.');
		}
		$result = @$db->connection->query("SELECT id FROM spiel WHERE berechnet='1' ORDER BY id DESC LIMIT 1000");
		if (!$result) {
			throw new RuntimeException('Die abgeschlossenen Spiele konnten nicht geprüft werden: ' . $db->connection->error);
		}
		while ($row = $result->fetch_assoc()) {
			MatchScoreReconciliationService::normalizeGoalReportScores($db, (int) $row['id']);
		}
		$result->free();
	}

	private static function migrateNarrowDiamondSquadMarkerRepair(DbConnection $db) {
		self::verifyTables($db, array('spiel','aufstellung'));
		self::addColumnIfMissing($db, 'spiel', 'home_formation_preset', "VARCHAR(40) NOT NULL DEFAULT ''");
		self::addColumnIfMissing($db, 'spiel', 'gast_formation_preset', "VARCHAR(40) NOT NULL DEFAULT ''");
		self::addColumnIfMissing($db, 'aufstellung', 'formation_preset', "VARCHAR(40) NOT NULL DEFAULT ''");
		$valid = "'f442','f433','f433_2','f433_3','f352','f4231','f4231_2','f4231_3','f532','f343','f41311','f4321','f3412','f361','f451','f334','f541','f424','f523','f4213','f4213_2','f4123om','f4222','f442_2','f3142','f4411','f4312','f41212_wide','f41212_narrow','f31312','f31321','f31321w','f31510','f303222','f304122','f303112','f313012','f312112','f4141w','f5131'";
		$sqlHome = "UPDATE spiel M INNER JOIN aufstellung F ON F.match_id=M.id AND F.verein_id=M.home_verein SET M.home_formation_preset=F.formation_preset,M.home_setup=F.setup WHERE M.berechnet!='1' AND F.formation_preset IN (".$valid.")";
		$sqlGuest = "UPDATE spiel M INNER JOIN aufstellung F ON F.match_id=M.id AND F.verein_id=M.gast_verein SET M.gast_formation_preset=F.formation_preset,M.gast_setup=F.setup WHERE M.berechnet!='1' AND F.formation_preset IN (".$valid.")";
		if (!@$db->connection->query($sqlHome) || !@$db->connection->query($sqlGuest)) {
			throw new RuntimeException('Formations-Presets offener Spiele konnten nicht synchronisiert werden: ' . $db->connection->error);
		}
	}

	private static function migratePlayerBank(DbConnection $db) {
		$sql = "CREATE TABLE IF NOT EXISTS `player_bank_sale` ("
			. "`id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,"
			. "`player_id` int(11) NOT NULL,`club_id` int(11) NOT NULL,`source_squad_id` int(11) NOT NULL,"
			. "`player_name` varchar(160) NOT NULL,`player_age` tinyint(3) unsigned NOT NULL,`player_position` varchar(32) NOT NULL DEFAULT '',"
			. "`market_value` bigint(20) unsigned NOT NULL,`rate_basis_points` smallint(5) unsigned NOT NULL,`payout_amount` bigint(20) unsigned NOT NULL,"
			. "`sold_at` int(11) unsigned NOT NULL,`rebuy_blocked_until` int(11) unsigned NOT NULL,"
			. "PRIMARY KEY (`id`),KEY `idx_bank_sale_club_date` (`club_id`,`sold_at`),KEY `idx_bank_sale_player_rebuy` (`player_id`,`club_id`,`rebuy_blocked_until`)"
			. ") ENGINE=InnoDB DEFAULT CHARSET=utf8";
		if (!@$db->connection->query($sql)) throw new RuntimeException('Transferbank-Tabelle konnte nicht angelegt werden: ' . $db->connection->error);
		self::verifyTables($db, array('player_bank_sale'));
		self::verifyColumns($db, array(array('player_bank_sale','player_id'),array('player_bank_sale','payout_amount'),array('player_bank_sale','rebuy_blocked_until')));
		$r = @$db->connection->query("SHOW TABLES LIKE 'scouting_pool_players'");
		$hasPool = $r && (int)$r->num_rows > 0;
		if ($r) $r->free();
		if ($hasPool) {
			self::addColumnIfMissing($db, 'scouting_pool_players', 'websoccer_player_id', "INT(11) NOT NULL DEFAULT 0");
			@$db->connection->query('ALTER TABLE `scouting_pool_players` ADD INDEX `idx_scouting_pool_ws_player` (`websoccer_player_id`)');
		}
	}

	private static function migrateReserveIncompleteMatchRepair(DbConnection $db) {
		self::loadClass('InsufficientSquadMatchService', 'classes/services/InsufficientSquadMatchService.class.php');
		if (!class_exists('InsufficientSquadMatchService', false)) {
			throw new RuntimeException('Der Nichtantrittsservice konnte nicht geladen werden.');
		}
		$sqlSchema = "CREATE TABLE IF NOT EXISTS `match_squad_forfeit` ("
			. "`match_id` int(10) unsigned NOT NULL,`home_team_id` int(10) unsigned NOT NULL,`guest_team_id` int(10) unsigned NOT NULL,"
			. "`home_player_count` tinyint(3) unsigned NOT NULL,`guest_player_count` tinyint(3) unsigned NOT NULL,"
			. "`home_goals` tinyint(3) unsigned NOT NULL,`guest_goals` tinyint(3) unsigned NOT NULL,"
			. "`reason` varchar(40) NOT NULL DEFAULT 'insufficient_squad',`decided_at` int(11) unsigned NOT NULL,"
			. "PRIMARY KEY (`match_id`),KEY `idx_match_squad_forfeit_time` (`decided_at`)"
			. ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
		if (!@$db->connection->query($sqlSchema)) throw new RuntimeException('Nichtantritts-Tabelle konnte nicht angelegt werden: ' . $db->connection->error);
		self::verifyTables($db, array('match_squad_forfeit'));
		$now = function_exists('getNowAsTimestamp') ? (int) getNowAsTimestamp() : time();
		$sql = "SELECT M.id,M.home_verein,M.gast_verein,M.spieltyp FROM spiel M "
			. "INNER JOIN verein H ON H.id=M.home_verein INNER JOIN verein G ON G.id=M.gast_verein "
			. "WHERE M.berechnet!='1' AND M.datum<=" . $now
			. " AND (COALESCE(H.is_reserve,0)=1 OR COALESCE(G.is_reserve,0)=1) ORDER BY M.id";
		$result = @$db->connection->query($sql);
		if (!$result) throw new RuntimeException('Offene Reservepartien konnten nicht gelesen werden: ' . $db->connection->error);
		$matches = array();
		while ($row = $result->fetch_assoc()) $matches[] = $row;
		$result->free();
		foreach ($matches as $match) {
			InsufficientSquadMatchService::decide($db, (int) $match['id'], (int) $match['home_verein'], (int) $match['gast_verein'], (string) $match['spieltyp']);
		}
	}

	private static function migrateReleaseIntegrityV19Repair(DbConnection $db) {
		self::loadClass('CompetitionConfigurationService', 'classes/services/CompetitionConfigurationService.class.php');
		if (!class_exists('CompetitionConfigurationService', false)
				|| !is_callable(array('CompetitionConfigurationService', 'repairCountryIdentity'))) {
			throw new RuntimeException('Die Reparatur der Länderidentität nationaler Pokale fehlt.');
		}
		CompetitionConfigurationService::repairCountryIdentity($db);

		self::loadClass('LivetickerBundledTextSeeder', 'classes/services/LivetickerBundledTextSeeder.class.php');
		$installed = LivetickerBundledTextSeeder::migrateBundledTexts($db);
		if ((int) $installed !== LivetickerBundledTextSeeder::EXPECTED_TEXT_COUNT
				|| LivetickerBundledTextSeeder::EXPECTED_CATEGORY_COUNT < 346
				|| strlen((string) LivetickerBundledTextSeeder::TEXT_PACK_MIGRATION_ID) > 32) {
			throw new RuntimeException('Das aktuelle Liveticker-Paket konnte nicht vollständig bestätigt werden.');
		}

		self::verifyTables($db, array('player_bank_sale'));
	}

	private static function migrateCommunityForum(DbConnection $db) {
		$file = BASE_FOLDER . '/install/migrations/202610010001_community_forum.sql';
		if (!is_file($file)) throw new RuntimeException('Die SQL-Datei des Community-Forums fehlt.');
		$sql = file_get_contents($file);
		if ($sql === false || trim($sql) === '') throw new RuntimeException('Die SQL-Datei des Community-Forums ist leer.');
		if (!@$db->connection->multi_query($sql)) throw new RuntimeException('Community-Forum konnte nicht installiert werden: ' . $db->connection->error);
		do {
			$result = @$db->connection->store_result();
			if ($result) $result->free();
			if (!$db->connection->more_results()) break;
		} while (@$db->connection->next_result());
		if ($db->connection->errno) throw new RuntimeException('Community-Forum konnte nicht vollständig installiert werden: ' . $db->connection->error);
		self::verifyTables($db, array('forum_category','forum_board','forum_thread','forum_post','forum_subscription','forum_thread_read','forum_reaction','forum_report','forum_moderation_action','forum_warning','forum_ban'));
	}

	private static function migrateCommunityChatV2(DbConnection $db) {
		self::verifyTables($db,array('home_shoutbox_message','home_shoutbox_mute','home_shoutbox_report'));
		require_once __DIR__.'/CommunityChatSchema.class.php';
		CommunityChatSchema::install($db);
		self::verifyTables($db,array('community_chat_category','community_chat_channel','community_chat_role','community_chat_user_role','community_chat_setting','community_chat_preference','community_chat_bookmark','community_chat_mention','community_chat_pin','community_chat_attachment'));
	}

	private static function migrateCommunityForumEditor(DbConnection $db) {
		self::verifyTables($db,array('forum_post','forum_thread','forum_setting'));
		$tables=array(
			// Older native installations did not create the optional poll tables.
			// Create their complete base schema here before checking or extending it.
			"CREATE TABLE IF NOT EXISTS forum_poll (id bigint unsigned NOT NULL AUTO_INCREMENT,thread_id bigint unsigned NOT NULL,post_id bigint unsigned NOT NULL,question varchar(500) NOT NULL,allow_multiple tinyint unsigned NOT NULL DEFAULT 0,public_results tinyint unsigned NOT NULL DEFAULT 0,allow_change tinyint unsigned NOT NULL DEFAULT 1,show_after_vote tinyint unsigned NOT NULL DEFAULT 0,ends_at int unsigned NOT NULL DEFAULT 0,created_at int unsigned NOT NULL,PRIMARY KEY(id),UNIQUE KEY uq_forum_poll_post(post_id),KEY idx_forum_poll_thread(thread_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
			"CREATE TABLE IF NOT EXISTS forum_poll_option (id bigint unsigned NOT NULL AUTO_INCREMENT,poll_id bigint unsigned NOT NULL,label varchar(255) NOT NULL,sort_order int NOT NULL DEFAULT 0,PRIMARY KEY(id),KEY idx_forum_poll_option(poll_id,sort_order,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
			"CREATE TABLE IF NOT EXISTS forum_poll_vote (poll_id bigint unsigned NOT NULL,option_id bigint unsigned NOT NULL,user_id int unsigned NOT NULL,created_at int unsigned NOT NULL,PRIMARY KEY(poll_id,user_id,option_id),KEY idx_forum_poll_vote_option(poll_id,option_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
			"CREATE TABLE IF NOT EXISTS forum_attachment (id bigint unsigned NOT NULL AUTO_INCREMENT,post_id bigint unsigned NOT NULL DEFAULT 0,user_id int unsigned NOT NULL,original_name varchar(190) NOT NULL,stored_name varchar(190) NOT NULL,mime_type varchar(80) NOT NULL,file_size int unsigned NOT NULL,width int unsigned NOT NULL DEFAULT 0,height int unsigned NOT NULL DEFAULT 0,created_at int unsigned NOT NULL,PRIMARY KEY(id),UNIQUE KEY uq_forum_attachment_file(stored_name),KEY idx_forum_attachment_post(post_id),KEY idx_forum_attachment_owner(user_id,post_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
			"CREATE TABLE IF NOT EXISTS forum_smiley (id int unsigned NOT NULL AUTO_INCREMENT,name varchar(80) NOT NULL,text_code varchar(40) NOT NULL,image_path varchar(190) NOT NULL DEFAULT '',sort_order int NOT NULL DEFAULT 0,active tinyint unsigned NOT NULL DEFAULT 1,PRIMARY KEY(id),UNIQUE KEY uq_forum_smiley_code(text_code)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
			"CREATE TABLE IF NOT EXISTS forum_editor_draft (user_id int unsigned NOT NULL,context_kind varchar(8) NOT NULL,context_id bigint unsigned NOT NULL,board_id int unsigned NOT NULL,payload mediumtext NOT NULL,updated_at int unsigned NOT NULL,PRIMARY KEY(user_id,context_kind,context_id),KEY idx_forum_draft_time(updated_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
			"CREATE TABLE IF NOT EXISTS forum_editor_preference (user_id int unsigned NOT NULL,preferences text NOT NULL,updated_at int unsigned NOT NULL,PRIMARY KEY(user_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
			"CREATE TABLE IF NOT EXISTS forum_post_mention (post_id bigint unsigned NOT NULL,mentioned_user_id int unsigned NOT NULL,created_at int unsigned NOT NULL,notified tinyint unsigned NOT NULL DEFAULT 0,PRIMARY KEY(post_id,mentioned_user_id),KEY idx_forum_mentioned(mentioned_user_id,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
		);
		foreach($tables as $sql)if(!$db->connection->query($sql))throw new RuntimeException($db->connection->error);
		self::verifyTables($db,array('forum_poll','forum_poll_option','forum_poll_vote','forum_attachment','forum_smiley','forum_editor_draft','forum_editor_preference','forum_post_mention'));
		self::addColumnIfMissing($db,'forum_post','editor_options','text NULL');
		self::addColumnIfMissing($db,'forum_attachment','board_id','int unsigned NOT NULL DEFAULT 0');
		self::addColumnIfMissing($db,'forum_attachment','private_storage','tinyint unsigned NOT NULL DEFAULT 0');
		self::addColumnIfMissing($db,'forum_poll','max_choices','tinyint unsigned NOT NULL DEFAULT 20');
		self::addColumnIfMissing($db,'forum_poll','closed_at','int unsigned NOT NULL DEFAULT 0');
		self::addColumnIfMissing($db,'forum_smiley','category',"varchar(80) NOT NULL DEFAULT 'Community'");
		self::addColumnIfMissing($db,'forum_smiley','is_animated','tinyint unsigned NOT NULL DEFAULT 0');
		self::addIndexIfMissing($db,'forum_attachment','idx_forum_orphan','post_id,created_at');
	}

	private static function migrateCommunityForumThreadView(DbConnection $db) {
		self::verifyTables($db,array('forum_post','forum_reaction','forum_setting'));
		self::addColumnIfMissing($db,'forum_thread','merged_into_id','bigint unsigned NOT NULL DEFAULT 0');
		$sql="CREATE TABLE IF NOT EXISTS forum_post_revision (
			id bigint unsigned NOT NULL AUTO_INCREMENT,post_id bigint unsigned NOT NULL,
			actor_user_id int unsigned NOT NULL,body mediumtext NOT NULL,created_at int unsigned NOT NULL,
			PRIMARY KEY(id),KEY idx_forum_revision_post(post_id,id)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
		if(!$db->connection->query($sql))throw new RuntimeException($db->connection->error);
		$sql="DELETE R1 FROM forum_reaction R1 JOIN forum_reaction R2
			ON R2.post_id=R1.post_id AND R2.user_id=R1.user_id
			AND (R2.created_at>R1.created_at OR (R2.created_at=R1.created_at AND R2.reaction>R1.reaction))";
		if(!$db->connection->query($sql))throw new RuntimeException($db->connection->error);
		self::addIndexIfMissing($db,'forum_reaction','uq_forum_post_user_reaction','post_id,user_id',true);
		self::addIndexIfMissing($db,'forum_post','idx_forum_user_post_time','user_id,created_at');
	}

	private static function migrateCommunityForumCategoryView(DbConnection $db) {
		self::verifyTables($db,array('forum_board','forum_thread','forum_post','forum_setting'));
		$sql="CREATE TABLE IF NOT EXISTS forum_board_subscription (
			board_id int unsigned NOT NULL,user_id int unsigned NOT NULL,created_at int unsigned NOT NULL,
			PRIMARY KEY(board_id,user_id),KEY idx_forum_board_sub_user(user_id,board_id)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
		if(!$db->connection->query($sql))throw new RuntimeException($db->connection->error);
		self::addIndexIfMissing($db,'forum_thread','idx_forum_board_activity','board_id,is_pinned,last_post_at,id');
		self::addIndexIfMissing($db,'forum_thread','idx_forum_board_status','board_id,status,last_post_at');
		self::addIndexIfMissing($db,'forum_post','idx_forum_thread_visible','thread_id,deleted_at,id');
	}

	private static function migrateCommunityForumAdmin(DbConnection $db) {
		$file = BASE_FOLDER . '/install/migrations/202610010002_community_forum_admin.sql';
		$sql = is_file($file) ? file_get_contents($file) : self::communityForumAdminFallbackSql();
		if ($sql === false || trim($sql) === '') throw new RuntimeException('Das Schema der Forum-Administration ist nicht verfügbar.');
		if (!@$db->connection->multi_query($sql)) throw new RuntimeException('Forum-Administration konnte nicht installiert werden: ' . $db->connection->error);
		do {
			$result = @$db->connection->store_result();
			if ($result) $result->free();
			if (!$db->connection->more_results()) break;
		} while (@$db->connection->next_result());
		if ($db->connection->errno) throw new RuntimeException('Forum-Administration konnte nicht vollständig installiert werden: ' . $db->connection->error);
		self::verifyTables($db, array('forum_attachment','forum_group','forum_user_group','forum_permission','forum_user_permission','forum_moderator','forum_setting','forum_smiley'));
	}

	private static function communityForumAdminFallbackSql() {
		return <<<'SQL'
ALTER TABLE `forum_category` ADD COLUMN `visibility` enum('public','private','hidden') NOT NULL DEFAULT 'public' AFTER `active`, ADD COLUMN `archived` tinyint(1) NOT NULL DEFAULT 0 AFTER `visibility`;
ALTER TABLE `forum_board` ADD COLUMN `visibility` enum('public','private','hidden') NOT NULL DEFAULT 'public' AFTER `manager_only`, ADD COLUMN `archived` tinyint(1) NOT NULL DEFAULT 0 AFTER `visibility`, ADD COLUMN `upload_enabled` tinyint(1) NOT NULL DEFAULT 1 AFTER `archived`, ADD COLUMN `max_upload_bytes` int unsigned NOT NULL DEFAULT 5242880 AFTER `upload_enabled`, ADD COLUMN `allowed_extensions` varchar(120) NOT NULL DEFAULT 'jpg,jpeg,png,gif,webp' AFTER `max_upload_bytes`;
CREATE TABLE IF NOT EXISTS `forum_attachment` (`id` bigint unsigned NOT NULL AUTO_INCREMENT,`post_id` bigint unsigned NOT NULL DEFAULT 0,`user_id` int unsigned NOT NULL,`original_name` varchar(190) NOT NULL,`stored_name` varchar(190) NOT NULL,`mime_type` varchar(80) NOT NULL,`file_size` int unsigned NOT NULL,`width` int unsigned NOT NULL DEFAULT 0,`height` int unsigned NOT NULL DEFAULT 0,`created_at` int unsigned NOT NULL,PRIMARY KEY (`id`),UNIQUE KEY `uq_forum_attachment_file` (`stored_name`),KEY `idx_forum_attachment_post` (`post_id`),KEY `idx_forum_attachment_owner` (`user_id`,`post_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `forum_group` (`id` int unsigned NOT NULL AUTO_INCREMENT,`name` varchar(100) NOT NULL,`description` varchar(255) NOT NULL DEFAULT '',`is_system` tinyint(1) NOT NULL DEFAULT 0,`active` tinyint(1) NOT NULL DEFAULT 1,`sort_order` int NOT NULL DEFAULT 0,PRIMARY KEY (`id`),UNIQUE KEY `uq_forum_group_name` (`name`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `forum_user_group` (`group_id` int unsigned NOT NULL,`user_id` int unsigned NOT NULL,PRIMARY KEY (`group_id`,`user_id`),KEY `idx_forum_user_group_user` (`user_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `forum_permission` (`board_id` int unsigned NOT NULL,`group_id` int unsigned NOT NULL,`permission_key` varchar(40) NOT NULL,`decision` enum('inherit','allow','deny') NOT NULL DEFAULT 'inherit',PRIMARY KEY (`board_id`,`group_id`,`permission_key`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `forum_user_permission` (`board_id` int unsigned NOT NULL,`user_id` int unsigned NOT NULL,`permission_key` varchar(40) NOT NULL,`decision` enum('inherit','allow','deny') NOT NULL DEFAULT 'inherit',PRIMARY KEY (`board_id`,`user_id`,`permission_key`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `forum_moderator` (`board_id` int unsigned NOT NULL,`user_id` int unsigned NOT NULL,`created_at` int unsigned NOT NULL,PRIMARY KEY (`board_id`,`user_id`),KEY `idx_forum_moderator_user` (`user_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `forum_setting` (`setting_key` varchar(80) NOT NULL,`setting_value` text NOT NULL,`updated_at` int unsigned NOT NULL DEFAULT 0,PRIMARY KEY (`setting_key`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `forum_smiley` (`id` int unsigned NOT NULL AUTO_INCREMENT,`name` varchar(80) NOT NULL,`text_code` varchar(40) NOT NULL,`image_path` varchar(190) NOT NULL DEFAULT '',`sort_order` int NOT NULL DEFAULT 0,`active` tinyint(1) NOT NULL DEFAULT 1,PRIMARY KEY (`id`),UNIQUE KEY `uq_forum_smiley_code` (`text_code`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO `forum_group` (`id`,`name`,`description`,`is_system`,`active`,`sort_order`) VALUES (1,'Manager','Registrierte Manager',1,1,10),(2,'Ligaleiter','Leitung eines Wettbewerbs',1,1,20),(3,'Moderatoren','Bereichsübergreifende Moderation',1,1,30),(4,'Administratoren','Vollzugriff auf das Forum',1,1,40) ON DUPLICATE KEY UPDATE `description`=VALUES(`description`),`active`=1;
INSERT INTO `forum_setting` (`setting_key`,`setting_value`,`updated_at`) VALUES ('uploads_enabled','1',UNIX_TIMESTAMP()),('max_upload_bytes','5242880',UNIX_TIMESTAMP()),('allowed_image_types','jpg,jpeg,png,gif,webp',UNIX_TIMESTAMP()),('posts_per_page','30',UNIX_TIMESTAMP()) ON DUPLICATE KEY UPDATE `setting_value`=VALUES(`setting_value`),`updated_at`=VALUES(`updated_at`);
SQL;
	}

	private static function migrateMediaInterviewEditorial(DbConnection $db) {
		self::loadClass('MediaInterviewService', 'classes/services/MediaInterviewService.class.php');
		if (!class_exists('MediaInterviewService')) throw new RuntimeException('Der Interview-Service konnte nicht geladen werden.');
		MediaInterviewService::ensureSchema($db, true);
		self::verifyColumns($db, array(array('media_interview_request','publication_subtitle'),array('media_interview_request','image_source'),array('media_interview_request','internal_notes'),array('media_interview_request','opened_at'),array('media_interview_request','scheduled_at')));
	}

	private static function migrateTickerV2EditorialRepair(DbConnection $db) {
		self::loadClass('TickerV2EditorialRepairService', 'classes/services/TickerV2EditorialRepairService.class.php');
		TickerV2EditorialRepairService::migrate($db);
	}

	private static function migrateTickerV2FinalEditorialRepair(DbConnection $db) {
		self::loadClass('TickerV2FinalEditorialRepairService', 'classes/services/TickerV2FinalEditorialRepairService.class.php');
		TickerV2FinalEditorialRepairService::migrate($db);
	}
	private static function verifyTables(DbConnection $db, array $tables) {
		foreach ($tables as $table) {
			$escaped = $db->connection->real_escape_string((string) $table);
			$result = @$db->connection->query("SHOW TABLES LIKE '" . $escaped . "'");
			$exists = $result && (int) $result->num_rows > 0;
			if ($result) {
				$result->free();
			}
			if (!$exists) {
				throw new RuntimeException('Migration unvollständig: Tabelle ' . $table . ' fehlt.');
			}
		}
	}

	private static function verifyColumns(DbConnection $db, array $columns) {
		foreach ($columns as $reference) {
			$table = preg_replace('/[^A-Za-z0-9_]/', '', (string) $reference[0]);
			$column = $db->connection->real_escape_string((string) $reference[1]);
			$result = @$db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $column . "'");
			$exists = $result && (int) $result->num_rows > 0;
			if ($result) {
				$result->free();
			}
			if (!$exists) {
				throw new RuntimeException('Migration unvollständig: Spalte ' . $table . '.' . $reference[1] . ' fehlt.');
			}
		}
	}
    private static function migrateFmPad(DbConnection $db) {
        self::loadClass('FmPadSchema','classes/services/FmPadSchema.class.php');
        FmPadSchema::install($db);
        self::verifyTables($db,array('fmpad_app','fmpad_setting','fmpad_preference','fmpad_favorite','fmpad_event','manager_phone_task','manager_phone_note'));
    }

    private static function migrateNavigationCenter(DbConnection $db) {
        require_once __DIR__.'/FrontendNavigationService.class.php';
        require_once __DIR__.'/NavigationCenterService.class.php';
        NavigationCenterService::migrate($db);
        self::verifyTables($db,array(FrontendNavigationService::T_NAV,NavigationCenterService::STATE));
    }

    private static function migrateOfficeVisual(DbConnection $db) {
        require_once __DIR__.'/OfficeVisualService.class.php';
        OfficeVisualService::migrate($db);
        self::verifyTables($db,array('office_ticket_design'));
    }

    private static function migrateOfficeWorkspace(DbConnection $db) {
        require_once __DIR__.'/OfficeTicketDesignService.class.php';
        OfficeTicketDesignService::migrate($db);
        self::verifyTables($db,array('office_ticket_design'));
    }

    private static function migratePlayerAssessmentReview(DbConnection $db): void {
        self::verifyTables($db,['sofascore_player','external_import_mapping','core_player_development_run']);
        require_once dirname(__DIR__,2).'/install/migrations/202611200008_player_assessment_review.php';
        PlayerAssessmentReviewMigration202611200008::up($db);
        self::verifyTables($db,['player_assessment_review','player_assessment_review_log']);
    }

    private static function migrateSofascoreImport(DbConnection $db): void {
        self::verifyTables($db,['external_import_queue','external_import_queue_item','external_import_mapping','core_player_development_run']);
        require_once dirname(__DIR__,2).'/install/migrations/202611200007_sofascore_import.php';
        SofascoreImportMigration202611200007::up($db);
        self::verifyTables($db,['sofascore_player','sofascore_event','sofascore_season']);
    }

    private static function migrateDevelopmentBalance(DbConnection $db): void {
        require_once dirname(__DIR__,2).'/install/migrations/202611200006_development_balance.php';
        DevelopmentBalanceMigration202611200006::up($db);
    }

    private static function migratePlayerDevelopmentPhaseOne(DbConnection $db): void {
        require_once dirname(__DIR__,2).'/install/migrations/202611200005_player_development.php';
        PlayerDevelopmentMigration202611200005::up($db);
    }

    private static function migrateTrainingPhysical(DbConnection $db) {
        require_once dirname(__DIR__,2).'/install/migrations/202611200004_training_physical.php';
        TrainingPhysicalMigration202611200004::up($db);
    }

    private static function migrateTrainingCenter(DbConnection $db) {
        require_once dirname(__DIR__, 2).'/install/migrations/202611200003_training_center.php';
        TrainingCenterMigration202611200003::up($db);
    }

    private static function migrateTacticsV2Quality(DbConnection $db) {
        require_once dirname(__DIR__, 2).'/install/migrations/202611180001_tactics_v2_quality.php';
        TacticsV2QualityMigration202611180001::up($db);
    }

    private static function migrateTacticsV2(DbConnection $db) {
        require_once dirname(__DIR__, 2).'/install/migrations/202611170002_tactics_v2.php';
        TacticsV2Migration202611170002::up($db);
    }

    private static function migrateLivePlayerSnapshots(DbConnection $db) {
        require_once dirname(__DIR__, 2) . '/install/migrations/202611170001_live_player_snapshots.php';
        LivePlayerSnapshotsMigration202611170001::up($db);
    }

    private static function migratePlayerProfileSettings(DbConnection $db) {
        self::loadClass('PlayerProfilePolicyService','classes/services/PlayerProfilePolicyService.class.php');
        self::loadClass('PlayerProfileSettingsMigration202611090002','classes/services/PlayerProfileSettingsMigration202611090002.class.php');
        PlayerProfileSettingsMigration202611090002::up($db);
    }

    private static function migrateClubGroundAutomaticLevels(DbConnection $db) {
        $sql=file_get_contents(dirname(__DIR__,2).'/install/migrations/202611110001_club_ground_automatic.sql');
        if(!$sql||!$db->connection->multi_query($sql))throw new RuntimeException('SQL-Migration für automatische Startstufen konnte nicht geladen werden.');
        do {if($result=$db->connection->store_result())$result->free();}
        while($db->connection->more_results()&&$db->connection->next_result());
        if($db->connection->errno)throw new RuntimeException($db->connection->error);
    }
    private static function migrateClubGroundWorldStorage(DbConnection $db) {
        self::loadClass('ClubGroundWorldMigration202611130001','classes/services/ClubGroundWorldMigration202611130001.class.php');
        ClubGroundWorldMigration202611130001::up($db);
        self::verifyTables($db,array('club_ground_worlds','club_ground_world_revisions'));
    }
    private static function migrateRmdDashboard(DbConnection $db) {
        (require BASE_FOLDER.'/install/migrations/202611280007_rmd_dashboard.php')($db);
    }

    private static function migrateFanclubNames(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202611280006_fanclub_names.php')($db);
    }

    private static function migrateClubCulture(DbConnection $db): void {
        self::migrateClubRelationsNetwork($db,false);
        (require BASE_FOLDER.'/install/migrations/202611280005_club_culture.php')($db);
        FanclubReactionsService::installSchema($db);
        self::verifyTables($db,['club_culture_pair','club_culture_cycle','club_culture_history','club_culture_match',
            FanclubReactionsService::T_TEMPLATE,FanclubReactionsService::T_LOG,FanclubReactionsService::T_RULE]);
    }

    private static function migratePublicWebsiteVideo(DbConnection $db) {
        if (!self::isMigrationApplied($db,'202611260004')) throw new RuntimeException('Bitte zuerst Migration 202611260004 ausführen.');
        (require BASE_FOLDER.'/install/migrations/202611280004_public_website_video.php')($db);
        self::verifyTables($db,['public_site_video']);
    }

    private static function migrateMailboxCards(DbConnection $db) {
        if (!self::isMigrationApplied($db,'202611280002')) throw new RuntimeException('Bitte zuerst Migration 202611280002 ausführen.');
        (require BASE_FOLDER.'/install/migrations/202611280003_mailbox_cards.php')($db);
        self::verifyTables($db,['stadium_sponsor_offer_outcome']);
    }

    private static function migrateRmdSimulationLab(DbConnection $db) {
        (require BASE_FOLDER.'/install/migrations/202612020016_simulation_lab.php')($db);
        $jobsPath = defined('JOBS_CONFIG_FILE') ? JOBS_CONFIG_FILE : BASE_FOLDER.'/admin/config/jobs.xml';
        JobConfigFileService::registerJob($jobsPath,'rmd-simulation-lab',[
            'name'=>'Run isolated simulation batches','name_de'=>'Simulation Lab: Testspiele berechnen',
            'class'=>'RmdSimulationLabJob','interval'=>'1','last_ping'=>'0','stop'=>'0','error'=>'','inittime'=>'0',
        ]);
    }

    private static function migrateRmdCommunityAwards(DbConnection $db) {
        (require BASE_FOLDER.'/install/migrations/202612020001_community_awards.php')($db);
    }

    private static function migrateRmdTeamCenter(DbConnection $db) {
        self::migrateRmdCommunityAwards($db);
        (require BASE_FOLDER.'/install/migrations/202612020002_teamcenter_award_delivery.php')($db);
        $jobsPath = defined('JOBS_CONFIG_FILE') ? JOBS_CONFIG_FILE : BASE_FOLDER.'/admin/config/jobs.xml';
        JobConfigFileService::registerJob($jobsPath,'rmd-award-delivery',[
            'name'=>'Deliver award and team notices','name_de'=>'Community-Awards und TeamCenter: Nachrichten zustellen',
            'class'=>'RmdAwardDeliveryJob','interval'=>'1','last_ping'=>'0','stop'=>'0','error'=>'','inittime'=>'0',
        ]);
    }

    private static function migrateRoyalMediaPublication(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612140004_royal_media.php')($db);
        self::verifyTables($db, array('media_article','media_newsroom','media_journalist','media_ticker','media_meta','social_feed_bookmark'));
    }

    private static function migrateClubCenterSnapshots(DbConnection $db) {
        (require BASE_FOLDER.'/install/migrations/202612140003_club_center_snapshot.php')($db);
    }

    private static function migrateTickerInventory(DbConnection $db) {
        (require BASE_FOLDER.'/install/migrations/202612140002_ticker_inventory.php')($db);
    }

    private static function migrateRmdAdminNotes(DbConnection $db) {
        (require BASE_FOLDER.'/install/migrations/202612020003_admin_notes.php')($db);
    }

    private static function migrateRmdModuleHelp(DbConnection $db) {
        (require BASE_FOLDER.'/install/migrations/202612020004_module_help.php')($db);
    }

    private static function migrateRmdAwardResults(DbConnection $db) {
        if (!self::isMigrationApplied($db,'202612020002')) {
            throw new RuntimeException('Bitte zuerst die Migrationen 202612020001 und 202612020002 ausführen.');
        }
        (require BASE_FOLDER.'/install/migrations/202612020005_award_results.php')($db);
    }

    private static function migrateRmdImportReviews(DbConnection $db) {
        if (!self::isMigrationApplied($db,'202612020002')) {
            throw new RuntimeException('Bitte zuerst die TeamCenter-Migration 202612020002 ausführen.');
        }
        (require BASE_FOLDER.'/install/migrations/202612020006_import_reviews.php')($db);
    }

    private static function migrateRmdTeamReviews(DbConnection $db) {
        if (!self::isMigrationApplied($db,'202612020002')) {
            throw new RuntimeException('Bitte zuerst die TeamCenter-Migration 202612020002 ausführen.');
        }
        (require BASE_FOLDER.'/install/migrations/202612020007_team_review.php')($db);
    }

    private static function migrateRmdSeasonCheckpoints(DbConnection $db) {
        (require BASE_FOLDER.'/install/migrations/202612020008_season_checkpoints.php')($db);
        $jobsPath = defined('JOBS_CONFIG_FILE') ? JOBS_CONFIG_FILE : BASE_FOLDER.'/admin/config/jobs.xml';
        JobConfigFileService::registerJob($jobsPath,'rmd-season-preflight',[
            'name'=>'Check season transition readiness','name_de'=>'Saisonabschluss: Voraussetzungen prüfen',
            'class'=>'RmdSeasonPreflightJob','interval'=>'15','last_ping'=>'0','stop'=>'0','error'=>'','inittime'=>'0',
        ]);
    }

    private static function migrateRmdEditorialAppeals(DbConnection $db) {
        if (!self::isMigrationApplied($db,'202612020007')) throw new RuntimeException('Bitte zuerst die Migration 202612020007 ausführen.');
        (require BASE_FOLDER.'/install/migrations/202612020009_editorial_appeals.php')($db);
    }

    private static function migrateRmdSeasonExecution(DbConnection $db) {
        if (!self::isMigrationApplied($db,'202612020008')) throw new RuntimeException('Bitte zuerst die Migration 202612020008 ausführen.');
        (require BASE_FOLDER.'/install/migrations/202612020010_season_execution.php')($db);
    }

    private static function migrateRmdAwardFanEffect(DbConnection $db) {
        if (!self::isMigrationApplied($db,'202612020015')) throw new RuntimeException('Bitte zuerst die Award-Migration 202612020015 anwenden.');
        (require BASE_FOLDER.'/install/migrations/202612030001_award_fan_effect.php')($db);
        self::verifyTables($db,['rmd_award_fan_effect']);
    }

    private static function migrateRmdPlayerData(DbConnection $db) {
        (require BASE_FOLDER.'/install/migrations/202612090001_player_data_engine.php')($db);
        self::verifyTables($db,['rmd_fm_identity','rmd_fm_snapshot','rmd_fm_club','rmd_fm_club_snapshot','rmd_fm_batch']);
        $jobsPath=defined('JOBS_CONFIG_FILE')?JOBS_CONFIG_FILE:BASE_FOLDER.'/admin/config/jobs.xml';
        JobConfigFileService::registerJob($jobsPath,'rmd-player-data',[
            'name'=>'Process Player Data Engine imports','name_de'=>'Player Data Engine: Importabschnitte verarbeiten',
            'class'=>'RmdPlayerDataImportJob','interval'=>'1','last_ping'=>'0','stop'=>'0','error'=>'','inittime'=>'0',
        ]);
    }

    private static function migrateRmdImportSessionStorage(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612090002_import_session_storage.php')($db);
    }

    private static function migrateRmdAttributeGeneration(DbConnection $db): void {
        self::migrateRmdPlayerData($db);
        (require BASE_FOLDER.'/install/migrations/202612090003_attribute_generation.php')($db);
        self::verifyTables($db,['rmd_attribute_generation_item']);
    }

    private static function migrateRmdEvolutionAutomation(DbConnection $db): void {
        if (!self::isMigrationApplied($db,'202612100001')) throw new RuntimeException('Bitte zuerst die Migration 202612100001 ausführen.');
        (require BASE_FOLDER.'/install/migrations/202612100002_evolution_automation.php')($db);
        self::verifyTables($db,['rmd_evolution_schedule','rmd_evolution_maintenance','rmd_evolution_activity','rmd_evolution_restore']);
    }

    private static function migrateRmdEvolutionCycles(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612100001_player_evolution_cycles.php')($db);
        self::verifyTables($db,['rmd_evolution_event','rmd_evolution_item','rmd_evolution_limits','rmd_evolution_notice']);
    }

    private static function migrateRmdPlayerIdentityFullName(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612110004_player_identity_full_name.php')($db);
    }

    private static function migrateRmdDecimalPlayerStrength(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612110003_decimal_player_strength.php')($db);
    }

    private static function migrateRmdDecimalFmReferences(DbConnection $db): void {
        require_once BASE_FOLDER.'/classes/services/RmdSpotlightService.class.php';
        (require BASE_FOLDER.'/install/migrations/202612110005_decimal_fminside_references.php')($db);
    }

    private static function migrateRmdFmClubHtml(DbConnection $db): void {
        require_once BASE_FOLDER.'/classes/services/RmdSpotlightService.class.php';
        (require BASE_FOLDER.'/install/migrations/202612110006_fminside_club_html.php')($db);
    }

    private static function migrateRmdPlayerRatingRealCompetitions(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612110002_player_rating_real_competitions.php')($db);
    }

    private static function migrateRmdClubImportDrafts(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612110007_club_import_drafts.php')($db);
    }

    private static function migrateRmdRealCompetitionConflicts(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612110008_real_competition_conflicts.php')($db);
    }

    private static function migrateRmdEvolutionPrecision(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612110009_evolution_precision.php')($db);
    }

    private static function migrateRmdTestWorldCalendar(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612120001_testworld_calendar_contracts.php')($db);
    }

    private static function migrateRmdTestSeasonPreflight(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612120002_test_season_preflight.php')($db);
        $path = defined('JOBS_CONFIG_FILE') ? JOBS_CONFIG_FILE : BASE_FOLDER.'/admin/config/jobs.xml';
        JobConfigFileService::registerJob($path,'rmd-test-season-preflight',[
            'name'=>'Check test season prerequisites','name_de'=>'Test Season Center Vorprüfung',
            'class'=>'RmdTestSeasonPreflightJob','interval'=>'1','last_ping'=>'0','stop'=>'0','error'=>'','inittime'=>'0',
        ]);
    }

    private static function migrateRmdTestSeasonRuns(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612120003_test_season_runs.php')($db);
    }

    private static function migrateRmdTestSeasonDraft(DbConnection $db): void {
        self::runRmdTestMigration($db,'202612140001_test_season_drafts.php');
    }

    private static function migrateRmdTestSeasonStartTime(DbConnection $db): void {
        self::runRmdTestMigration($db,'202612130002_test_season_start_time.php');
    }

    private static function migrateRmdYouthForfeit(DbConnection $db): void {
        self::runRmdTestMigration($db,'202612130001_youth_forfeit.php');
    }

    private static function migrateRmdYouthMembership(DbConnection $db): void {
        self::runRmdTestMigration($db,'202612120011_youth_membership_integrity.php');
    }

    private static function migrateRmdCompetitionRewards(DbConnection $db): void {
        self::runRmdTestMigration($db,'202612120010_competition_rewards.php');
    }

    private static function migrateRmdYouthCompetitions(DbConnection $db): void {
        self::runRmdTestMigration($db,'202612120009_youth_competition_structure.php');
    }

    private static function migrateRmdCompetitionTimes(DbConnection $db): void {
        self::runRmdTestMigration($db,'202612120008_competition_times.php');
    }

    private static function migrateRmdTestSeasonRelease(DbConnection $db): void {
        self::runRmdTestMigration($db,'202612120007_test_season_release.php');
    }

    private static function migrateRmdClubProtection(DbConnection $db): void {
        self::runRmdTestMigration($db,'202612120006_club_protection.php');
    }

    private static function migrateRmdStartLeagues(DbConnection $db): void {
        self::runRmdTestMigration($db,'202612120005_start_leagues.php');
    }

    private static function runRmdTestMigration(DbConnection $db,string $file): void {
        $relative='install/migrations/'.$file;
        $path=BASE_FOLDER.'/'.$relative;
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException('Die Migrationsdatei '.$relative.' fehlt. Bitte das vollständige STRATO-Update hochladen und die Migration erneut ausführen.');
        }
        (require $path)($db);
    }

    private static function migrateStadiumEconomy(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612120004_stadium_economy.php')($db);
    }

    private static function migrateRmdTestWorld(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612110010_testworld.php')($db);
        $path=defined('JOBS_CONFIG_FILE')?JOBS_CONFIG_FILE:BASE_FOLDER.'/admin/config/jobs.xml';
        JobConfigFileService::registerJob($path,'rmd-testworld',[
            'name'=>'Generate test squads','name_de'=>'Testwelt in Paketen generieren',
            'class'=>'RmdTestWorldJob','interval'=>'1','last_ping'=>'0','stop'=>'0','error'=>'','inittime'=>'0',
        ]);
    }

    private static function migrateRmdYouthBackgroundDraw(DbConnection $db): void {
        if (!self::isMigrationApplied($db,'202612100006')) throw new RuntimeException('Bitte zuerst die CompetitionCore-Migration 202612100006 anwenden.');
        (require BASE_FOLDER.'/install/migrations/202612110001_youth_background_draw.php')($db);
    }

    private static function migrateRmdTournaments(DbConnection $db): void {
        if (!self::isMigrationApplied($db,'202612100005')) throw new RuntimeException('Bitte zuerst die CompetitionCore-Migration 202612100005 anwenden.');
        (require BASE_FOLDER.'/install/migrations/202612100006_competition_tournaments.php')($db);
    }

    private static function migrateRmdFixedQualification(DbConnection $db): void {
        if (!self::isMigrationApplied($db,'202612100004')) throw new RuntimeException('Bitte zuerst die CompetitionCore-Migration 202612100004 anwenden.');
        (require BASE_FOLDER.'/install/migrations/202612100005_competition_fixed_qualification.php')($db);
    }

    private static function migrateRmdCompetitionIdentity(DbConnection $db): void {
        if (!self::isMigrationApplied($db,'202612100003')) throw new RuntimeException('Bitte zuerst die CompetitionCore-Migration 202612100003 anwenden.');
        (require BASE_FOLDER.'/install/migrations/202612100004_competition_identity.php')($db);
    }

    private static function migrateRmdCompetitionCore(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612100003_competition_core.php')($db);
    }

    private static function migrateRmdCompetitionStrength(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612090004_competition_strength.php')($db);
        self::verifyTables($db,['rmd_competition_strength','rmd_competition_strength_reference']);
    }

    private static function migrateRmdHelpCenter(DbConnection $db): void {
        self::migrateSupportTicketCenter($db);
        (require BASE_FOLDER.'/install/migrations/202612080002_help_center.php')($db);
        self::verifyTables($db,['rmd_support_contact','rmd_support_attachment','rmd_support_rate','rmd_support_read',
            'rmd_support_case','rmd_support_history','rmd_support_article','rmd_support_incident','rmd_support_idea',
            'rmd_support_interest','rmd_support_template','rmd_support_contact_category','rmd_support_deletion']);
    }

    private static function migrateRmdCommunityCups(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612080001_football_world_community_cups.php')($db);
        self::verifyTables($db,['rmd_community_cup','rmd_community_cup_entry']);
    }

    private static function migrateRmdForumStructure(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612200001_forum_structure.php')($db);
    }

    private static function migrateRmdMatchdayTasks(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612200002_matchday_tasks.php')($db);
    }

    private static function migrateRmdForumCompetitions(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612200003_forum_competitions.php')($db);
        self::verifyTables($db,['rmd_forum_draw']);
    }

    private static function migrateRmdSecondYouthDivisions(DbConnection $db): void {
        self::runRmdTestMigration($db,'202612200004_second_youth_divisions.php');
    }

    private static function migrateRmdAdminMatchOverview(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612210001_admin_match_overview.php')($db);
    }

    private static function migrateRmdTestLeagueCleanup(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612210002_test_league_cleanup.php')($db);
    }

    private static function migrateRmdSharedSeasonCalendar(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612210003_shared_season_calendar.php')($db);
    }

    private static function migrateRmdRealtimeTestSeason(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612210004_realtime_test_season.php')($db);
    }

    private static function migrateRfiTools(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612190003_rfi_tools.php')($db);
        self::verifyTables($db,['rfi_manager_entry','rfi_history_revision']);
    }

    private static function migrateRfiHistory(DbConnection $db): void {
        self::verifyTables($db,['rmd_world_club_snapshot','rmd_world_transfer_snapshot','rmd_season_execution_move']);
        (require BASE_FOLDER.'/install/migrations/202612190002_rfi_history.php')($db);
        self::verifyTables($db,['rmd_world_player_snapshot']);
    }

    private static function migrateRmdFootballWorldArchive(DbConnection $db) {
        (require BASE_FOLDER.'/install/migrations/202612070002_football_world_archive.php')($db);
        self::verifyTables($db,['rmd_world_league_close','rmd_world_club_snapshot','rmd_world_club_finance',
            'rmd_world_transfer_snapshot','rmd_world_season_snapshot']);
    }

    private static function migrateRmdLeagueReputation(DbConnection $db) {
        (require BASE_FOLDER.'/install/migrations/202612070001_league_reputation.php')($db);
    }

    private static function migrateRmdNegotiationFinance(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612050003_negotiation_finance.php')($db);
    }

    private static function migrateRmdNegotiationStudio(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612050002_negotiation_studio.php')($db);
    }

    private static function migrateRmdNegotiationArchive(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612050001_negotiation_archive.php')($db);
    }

    private static function migrateRmdStockMarket(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612030004_stockmarket.php')($db);
        self::verifyTables($db,['stockmarket_club','stockmarket_runtime','stockmarket_operation','stockmarket_processed_match','stockmarket_holding','stockmarket_failed_match']);
    }

    private static function migrateFmtvAwardPortraits(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612030003_fmtv_award_portraits.php')($db);
    }

    private static function migrateRmdAwardRatingPolicy(DbConnection $db) {
        if (!self::isMigrationApplied($db,'202612020014')) throw new RuntimeException('Bitte zuerst die Award-Migration 202612020014 anwenden.');
        (require BASE_FOLDER.'/install/migrations/202612030002_award_rating_policy.php')($db);
        self::verifyTables($db,['rmd_award_cycle_policy','rmd_award_ranked_setup','rmd_award_ranked_vote']);
    }

    private static function migrateRmdAwardPrestige(DbConnection $db) {
        if (!self::isMigrationApplied($db,'202612020014')) throw new RuntimeException('Bitte zuerst die Award-Migration 202612020014 anwenden.');
        (require BASE_FOLDER.'/install/migrations/202612020015_award_prestige.php')($db);
        self::verifyTables($db,['rmd_award_prestige']);
    }

    private static function migrateRmdAwardCeremonies(DbConnection $db) {
        if (!self::isMigrationApplied($db,'202612020013')) throw new RuntimeException('Bitte zuerst die Liga-Award-Migration 202612020013 anwenden.');
        (require BASE_FOLDER.'/install/migrations/202612020014_award_ceremonies.php')($db);
        self::verifyTables($db,['rmd_ceremony_policy','rmd_ceremony_juror','rmd_ceremony_expectation','rmd_ceremony',
            'rmd_ceremony_award','rmd_ceremony_ballot','rmd_ceremony_notice','rmd_award_forecast']);
        if (self::migrationTableExists($db,'hall_of_fame_award')) {
            require_once __DIR__.'/HallOfFameService.class.php';
            HallOfFameService::seedAwardDefinitions($db);
        }
    }

    private static function migrateRmdHybridLeagueAwards(DbConnection $db) {
        (require BASE_FOLDER.'/install/migrations/202612020013_hybrid_league_awards.php')($db);
        self::verifyTables($db,['rmd_award_policy','rmd_award_hybrid','rmd_award_elector','rmd_award_media_scope',
            'rmd_award_country_region','rmd_award_jury','rmd_award_gala','rmd_award_schedule','rmd_award_vote_history']);
    }

    private static function migrateRmdSeasonTeamCompletion(DbConnection $db) {
        if (!self::isMigrationApplied($db,'202612020010')) throw new RuntimeException('Bitte zuerst die Migration 202612020010 ausführen.');
        (require BASE_FOLDER.'/install/migrations/202612020011_season_team_completion.php')($db);
    }

    private static function migrateMailboxOperations(DbConnection $db) {
        if (!self::isMigrationApplied($db,'202611280001')) throw new RuntimeException('Bitte zuerst das Postfach migrieren.');
        (require BASE_FOLDER.'/install/migrations/202611280002_mailbox_operations.php')($db);
        JobConfigFileService::registerJob(BASE_FOLDER.'/admin/config/jobs.xml','mailbox',[
            'name'=>'Process mailbox operations','name_de'=>'Nachrichten zustellen und aufbewahren',
            'class'=>'MailboxOperationsJob','interval'=>'1','last_ping'=>'0','stop'=>'0','error'=>'','inittime'=>'0',
        ]);
        global $website, $i18n;
        if ($website instanceof WebSoccer && $i18n instanceof I18n) {
            $website->resetConfigCache();
            $website->getTemplateEngine($i18n)->clearCache();
        }
    }

    private static function migrateMailbox(DbConnection $db) {
        $migration = require BASE_FOLDER.'/install/migrations/202611280001_mailbox.php';
        $migration($db);
        self::verifyTables($db,['mail_news_delivery','mail_draw_delivery','mail_user_preference']);
        $site = new PublicWebsiteService($db,null);
        if ($site->tableExists('public_site_post_details')) {
            JobConfigFileService::registerJob(BASE_FOLDER.'/admin/config/jobs.xml','publicsite',[
                'name'=>'Publish official website posts','name_de'=>'Offizielle Beiträge veröffentlichen',
                'class'=>'PublishPublicWebsitePostsJob','interval'=>'1','last_ping'=>'0','stop'=>'0','error'=>'','inittime'=>'0',
            ]);
        }
        global $website, $i18n;
        if ($website instanceof WebSoccer && $i18n instanceof I18n) {
            $website->resetConfigCache();
            $website->getTemplateEngine($i18n)->clearCache();
        }
    }

    private static function migrateFmtvMedia(DbConnection $db) {
        if (!self::isMigrationApplied($db,'202611270002')) throw new RuntimeException('Bitte zuerst fmTV migrieren.');
        $migration=require BASE_FOLDER.'/install/migrations/202611270003_fmtv_media.php';
        $migration($db);
        self::verifyTables($db,['fmtv_media_profile','fmtv_media_show']);
    }

    private static function migrateFmtv(DbConnection $db) {
        if (!self::isMigrationApplied($db,'202611060001')) throw new RuntimeException('Bitte zuerst das fmPad migrieren.');
        $migration=require BASE_FOLDER.'/install/migrations/202611270002_fmtv.php';
        $migration($db);
        self::verifyTables($db,['fmtv_settings','fmtv_show','fmtv_fixture','fmtv_event','fmtv_participant','fmtv_viewer','fmtv_reminder']);
        JobConfigFileService::registerJob(BASE_FOLDER.'/admin/config/jobs.xml','fmtv',[
            'name'=>'Process cup draw broadcasts','name_de'=>'fmTV-Auslosungen verarbeiten','class'=>'FmtvJob',
            'interval'=>'1','last_ping'=>'','stop'=>'0','error'=>'','inittime'=>'0',
        ]);
    }

    private static function migrateClubManagement(DbConnection $db) {
        foreach (['202611260006','202611260008','202611260009','202611260011'] as $required) {
            if (!self::isMigrationApplied($db,$required)) throw new RuntimeException('Bitte zuerst Migration '.$required.' anwenden.');
        }
        $migration = require BASE_FOLDER.'/install/migrations/202611270001_club_management.php';
        $migration($db);
        self::verifyTables($db,['club_management_event','staff_employment_station','staff_employment_renewal',
            'office_club_visit','club_board_manager','club_board_policy','club_board_season_target','club_shop_automation_limits','club_shop_preorder','club_shop_player_order','club_shop_player_stock','club_shop_inventory_season','club_shop_prior_stock','club_shop_international','sponsor_market_scope','club_sponsor_event_terms','club_sponsor_league_terms','club_sponsor_outfitter_terms','club_shop_outfitter_season','club_sponsor_event_grant','club_management_training_plan','club_management_proposal']);
    }

    private static function migrateFanCenter(DbConnection $db) {
        $migration = require BASE_FOLDER.'/install/migrations/202611260011_fan_center.php';
        $migration($db);
        foreach ([
            'fan_mood'=>'tinyint NOT NULL DEFAULT 70','hardcore_pct'=>'decimal(5,2) NOT NULL DEFAULT 15.00',
            'core_pct'=>'decimal(5,2) NOT NULL DEFAULT 35.00','family_pct'=>'decimal(5,2) NOT NULL DEFAULT 20.00',
            'fairweather_pct'=>'decimal(5,2) NOT NULL DEFAULT 15.00','casual_pct'=>'decimal(5,2) NOT NULL DEFAULT 10.00',
            'corporate_pct'=>'decimal(5,2) NOT NULL DEFAULT 5.00','last_growth_pct'=>'decimal(6,3) NOT NULL DEFAULT 0',
            'fanbase_initialized'=>'tinyint NOT NULL DEFAULT 0','fanbase_market_value'=>'bigint NOT NULL DEFAULT 0',
            'fanbase_initialized_at'=>'int NOT NULL DEFAULT 0','win_streak'=>'smallint NOT NULL DEFAULT 0',
            'loss_streak'=>'smallint NOT NULL DEFAULT 0','win_streak_rewarded'=>'smallint NOT NULL DEFAULT 0',
            'loss_streak_rewarded'=>'smallint NOT NULL DEFAULT 0','updated_ts'=>'int NOT NULL DEFAULT 0',
        ] as $column=>$definition) self::addColumnIfMissing($db,'club_fan_profile',$column,$definition);
        $db->connection->query('UPDATE club_fan_profile SET fanbase_initialized=1 WHERE fans_total>0 AND fanbase_initialized=0');
        self::addColumnIfMissing($db,'club_fan_history','event_ref','varchar(96) DEFAULT NULL');
        self::addIndexIfMissing($db,'club_fan_history','uniq_fanhist_event_ref','`club_id`,`event_ref`',true);
        self::verifyTables($db,['club_fan_profile','club_fan_history','fan_center_settings','fan_center_actions',
            'fan_center_club','fan_center_network','fan_center_seasons','fan_center_match_events','fan_center_automation']);
    }

    private static function migrateFanshopMedia(DbConnection $db) {
        $migration = require BASE_FOLDER.'/install/migrations/202611260010_fanshop_media.php';
        $migration($db);
        self::verifyTables($db,['fanshop_club_media']);
    }

    private static function migrateMerchandising(DbConnection $db) {
        $migration = require BASE_FOLDER.'/install/migrations/202611260009_merchandising.php';
        $migration($db);
    }

    private static function migrateSponsorCenter(DbConnection $db) {
        $migration = require BASE_FOLDER.'/install/migrations/202611260008_sponsor_center.php';
        $migration($db);
    }

    private static function migrateStaffProfiles(DbConnection $db) {
        $migration = require BASE_FOLDER.'/install/migrations/202611260007_staff_profiles.php';
        $migration($db);
        self::verifyTables($db,['staff_center_career']);
    }

    private static function migrateStaffCenter(DbConnection $db) {
        $migration = require BASE_FOLDER.'/install/migrations/202611260006_staff_center.php';
        $migration($db);
        self::verifyTables($db,['staff_center_role','staff_center_settings','staff_center_task','staff_center_watch','staff_center_log','staff_center_board']);
    }

    private static function migratePublicWebsiteFaq(DbConnection $db) {
        if (!self::isMigrationApplied($db,'202611260003')) throw new RuntimeException('Bitte zuerst Migration 202611260003 ausführen.');
        $migration = require BASE_FOLDER.'/install/migrations/202611260005_public_website_faq.php';
        $migration($db);
    }

    private static function migratePublicWebsitePortal(DbConnection $db) {
        if (!self::isMigrationApplied($db,'202611260003')) throw new RuntimeException('Bitte zuerst Migration 202611260003 ausführen.');
        $migration = require BASE_FOLDER.'/install/migrations/202611260004_public_website_portal.php';
        $migration($db);
        self::verifyTables($db,['public_site_revisions','public_site_invites','public_site_claims','public_site_subscribers',
            'public_site_rate_limits','public_site_post_details','public_site_media_details','public_site_beta_users','public_site_activation','public_site_autosaves']);
        global $website, $i18n;
        if ($website instanceof WebSoccer && $i18n instanceof I18n) {
            $website->getTemplateEngine($i18n)->clearCache();
        }
    }

    private static function migratePublicWebsite(DbConnection $db) {
        $migration = require BASE_FOLDER.'/install/migrations/202611260003_public_website.php';
        $migration($db);
        self::verifyTables($db,['public_site_settings','public_site_posts','public_site_media']);
    }
    private static function migrateSeasonTickets(DbConnection $db) {
        if (!self::isMigrationApplied($db,'202611250002')) throw new RuntimeException('Bitte zuerst Ticketzentrale 2.0 migrieren.');
        $migration=require BASE_FOLDER.'/install/migrations/202611260002_season_tickets.php';
        $migration($db);
    }

    private static function migrateCampusFacilities(DbConnection $db) {
        if (!self::isMigrationApplied($db,'202611250004')) {
            throw new RuntimeException('Bitte zuerst Migration 202611250004 ausführen.');
        }
        $migration = require BASE_FOLDER . '/install/migrations/202611260001_campus_facilities.php';
        $migration($db);
    }

    private static function migrateCampusCenter(DbConnection $db) {
        $migration = require BASE_FOLDER . '/install/migrations/202611250004_campus_center.php';
        $migration($db);
    }

    private static function migrateStadiumCenter(DbConnection $db) {
        $migration = require BASE_FOLDER . '/install/migrations/202611250003_stadium_center.php';
        $migration($db);
    }

    private static function migrateTicketingCenter(DbConnection $db) {
        self::loadClass('TicketPricingService', 'classes/services/TicketPricingService.class.php');
        $migration = require BASE_FOLDER . '/install/migrations/202611250002_ticketing_center.php';
        $migration($db);
    }

    private static function migrateFinanceCenterCredit(DbConnection $db) {
        $migration = require BASE_FOLDER . '/install/migrations/202611250001_finance_center_credit.php';
        $migration($db);
    }

    private static function migrateClubGroundResearchQuality(DbConnection $db) {self::loadClass('ClubGroundResearchMigration202611110003','classes/services/ClubGroundResearchMigration202611110003.class.php');ClubGroundResearchMigration202611110003::up($db);}
    private static function migrateClubGroundResearch(DbConnection $db) {self::loadClass('ClubGroundResearchMigration202611110002','classes/services/ClubGroundResearchMigration202611110002.class.php');ClubGroundResearchMigration202611110002::up($db);}
    private static function migrateClubGroundRegional(DbConnection $db) {self::loadClass('ClubGroundRegionalMigration202611100004','classes/services/ClubGroundRegionalMigration202611100004.class.php');ClubGroundRegionalMigration202611100004::up($db);}
    private static function migrateClubGround30(DbConnection $db) {self::loadClass('ClubGroundMigration202611100003','classes/services/ClubGroundMigration202611100003.class.php');ClubGroundMigration202611100003::up($db);}
    private static function migrateClubGroundAuto(DbConnection $db) {
        self::loadClass('ClubGroundAutoMigration202611100002','classes/services/ClubGroundAutoMigration202611100002.class.php');
        ClubGroundAutoMigration202611100002::up($db);
        self::verifyTables($db,array('club_ground_auto_runs','club_ground_geo_transport','club_ground_auto_imports'));
    }
    private static function migrateClubGroundGeo(DbConnection $db) {
        self::loadClass('ClubGroundGeoMigration202611100001','classes/services/ClubGroundGeoMigration202611100001.class.php');
        ClubGroundGeoMigration202611100001::up($db);
        self::verifyTables($db,array('club_ground_geo_directory','club_ground_geo_cache','club_ground_geo_limits','club_ground_imports'));
    }

    private static function migrateClubGroundEditor(DbConnection $db) {
        self::loadClass('ClubGroundEditorMigration202611090003','classes/services/ClubGroundEditorMigration202611090003.class.php');
        ClubGroundEditorMigration202611090003::up($db);
        self::verifyTables($db,array('club_ground_sites','club_ground_assets','club_ground_revisions','club_ground_templates','club_ground_generation_jobs'));
    }

    private static function migrateClubNewsRestore(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612190001_club_news_restore.php')($db);
    }

    private static function migrateClubPublishingPlus(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612180004_club_publishing_plus.php')($db);
    }

    private static function migrateClubPublishingStudio(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612180003_club_publishing.php')($db);
        self::verifyTables($db, array('club_news_studio','club_news_studio_version','club_news_studio_media','club_news_brand','club_news_studio_template','club_news_studio_view','club_news_studio_settings'));
    }

    private static function migrateRoyalMediaNewsrooms(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612180002_royal_media_newsrooms.php')($db);
        self::verifyTables($db, array('media_editorial_queue','media_journalist_quality'));
    }

    private static function migrateRoyalMediaTextOverrides(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612180001_royal_media_text_overrides.php')($db);
        self::verifyTables($db, array('media_text_override'));
    }

    private static function migrateRmdInstallationDefaults(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612180005_rmd_installation_defaults.php')($db);
    }

    private static function migrateRmdIngameAdmin(DbConnection $db): void {
        (require BASE_FOLDER.'/install/migrations/202612180006_rmd_ingame_admin.php')($db);
        self::verifyTables($db, ['rmd_ingame_admin','rmd_ingame_admin_link']);
    }

    private static function migrateBroadcastTickerScenes(DbConnection $db) {
        require_once dirname(__DIR__, 2).'/install/migrations/202611290001_broadcast_ticker_scenes_expansion.php';
        $db->connection->set_charset('utf8mb4');
        $db->connection->query("SET collation_connection = 'utf8mb4_unicode_ci'");
        BroadcastTickerScenesExpansion202611290001::up($db);
    }
}
