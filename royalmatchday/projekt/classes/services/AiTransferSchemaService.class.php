<?php
class AiTransferSchemaService {

	private static $_ready = false;

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$_ready) {
			return;
		}
		$tables = array(
			'ai_club_profiles' => "CREATE TABLE IF NOT EXISTS `ai_club_profiles` (
				`club_id` int(10) NOT NULL,
				`philosophy` varchar(32) NOT NULL DEFAULT 'balanced',
				`risk_level` varchar(16) NOT NULL DEFAULT 'balanced',
				`personality` varchar(32) NOT NULL DEFAULT 'default',
				`ai_transfer_control` tinyint(1) NOT NULL DEFAULT 1,
				`last_analysis_ts` int(11) NOT NULL DEFAULT 0,
				`last_action_ts` int(11) NOT NULL DEFAULT 0,
				`updated_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`club_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8",
			'ai_transfer_targets' => "CREATE TABLE IF NOT EXISTS `ai_transfer_targets` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`club_id` int(10) NOT NULL,
				`player_id` int(10) NOT NULL DEFAULT 0,
				`position_need` varchar(8) NOT NULL DEFAULT '',
				`priority` tinyint(2) NOT NULL DEFAULT 3,
				`transfer_score` smallint(5) NOT NULL DEFAULT 0,
				`reason` varchar(64) NOT NULL DEFAULT '',
				`status` varchar(16) NOT NULL DEFAULT 'open',
				`expires_at` int(11) NOT NULL DEFAULT 0,
				`created_at` int(11) NOT NULL DEFAULT 0,
				`updated_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `idx_ai_tt_club_status` (`club_id`,`status`,`priority`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8",
			'ai_transfer_activity' => "CREATE TABLE IF NOT EXISTS `ai_transfer_activity` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`club_id` int(10) NOT NULL,
				`player_id` int(10) NOT NULL DEFAULT 0,
				`action` varchar(32) NOT NULL DEFAULT '',
				`detail` varchar(255) NOT NULL DEFAULT '',
				`amount` int(11) NOT NULL DEFAULT 0,
				`created_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `idx_ai_ta_club_ts` (`club_id`,`created_at`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8",
			'ai_transfer_needs' => "CREATE TABLE IF NOT EXISTS `ai_transfer_needs` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`club_id` int(10) NOT NULL,
				`position` varchar(8) NOT NULL DEFAULT '',
				`need_type` varchar(24) NOT NULL DEFAULT 'quantity',
				`priority` tinyint(3) NOT NULL DEFAULT 0,
				`reason_data` text NOT NULL,
				`status` varchar(16) NOT NULL DEFAULT 'detected',
				`source` varchar(24) NOT NULL DEFAULT 'squad_analysis',
				`created_at` int(11) NOT NULL DEFAULT 0,
				`updated_at` int(11) NOT NULL DEFAULT 0,
				`expires_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `idx_ai_need_club_status` (`club_id`,`status`,`priority`),
				KEY `idx_ai_need_expiry` (`expires_at`,`status`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8",
			'ai_transfer_candidates' => "CREATE TABLE IF NOT EXISTS `ai_transfer_candidates` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`need_id` int(10) NOT NULL,
				`club_id` int(10) NOT NULL,
				`player_id` int(10) NOT NULL,
				`score` tinyint(3) NOT NULL DEFAULT 0,
				`rank_no` smallint(5) NOT NULL DEFAULT 0,
				`reason_data` text NOT NULL,
				`status` varchar(16) NOT NULL DEFAULT 'candidate',
				`created_at` int(11) NOT NULL DEFAULT 0,
				`updated_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uq_ai_candidate_need_player` (`need_id`,`player_id`),
				KEY `idx_ai_candidate_club_score` (`club_id`,`status`,`score`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8",
			'ai_transfer_decisions' => "CREATE TABLE IF NOT EXISTS `ai_transfer_decisions` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`club_id` int(10) NOT NULL,
				`player_id` int(10) NOT NULL DEFAULT 0,
				`need_id` int(10) NOT NULL DEFAULT 0,
				`request_id` int(10) NOT NULL DEFAULT 0,
				`action_type` varchar(32) NOT NULL DEFAULT '',
				`decision` varchar(24) NOT NULL DEFAULT '',
				`score` tinyint(3) NOT NULL DEFAULT 0,
				`reason_data` text NOT NULL,
				`created_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `idx_ai_decision_club_ts` (`club_id`,`created_at`),
				KEY `idx_ai_decision_player_ts` (`player_id`,`created_at`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8",
			'ai_transfer_cooldowns' => "CREATE TABLE IF NOT EXISTS `ai_transfer_cooldowns` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`club_id` int(10) NOT NULL DEFAULT 0,
				`player_id` int(10) NOT NULL DEFAULT 0,
				`reference_id` int(10) NOT NULL DEFAULT 0,
				`action_type` varchar(32) NOT NULL DEFAULT '',
				`reason` varchar(96) NOT NULL DEFAULT '',
				`expires_at` int(11) NOT NULL DEFAULT 0,
				`created_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uq_ai_cooldown_scope` (`club_id`,`player_id`,`reference_id`,`action_type`),
				KEY `idx_ai_cooldown_expiry` (`expires_at`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8",
			'ai_transfer_jobs' => "CREATE TABLE IF NOT EXISTS `ai_transfer_jobs` (
				`job_key` varchar(48) NOT NULL,
				`enabled` tinyint(1) NOT NULL DEFAULT 1,
				`last_run_at` int(11) NOT NULL DEFAULT 0,
				`next_run_at` int(11) NOT NULL DEFAULT 0,
				`last_status` varchar(16) NOT NULL DEFAULT 'never',
				`last_error` varchar(255) NOT NULL DEFAULT '',
				`updated_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`job_key`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8",
			'ai_transfer_job_runs' => "CREATE TABLE IF NOT EXISTS `ai_transfer_job_runs` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`job_key` varchar(48) NOT NULL,
				`status` varchar(16) NOT NULL DEFAULT 'running',
				`clubs_processed` smallint(5) NOT NULL DEFAULT 0,
				`actions_created` smallint(5) NOT NULL DEFAULT 0,
				`error_count` smallint(5) NOT NULL DEFAULT 0,
				`result_data` text NOT NULL,
				`started_at` int(11) NOT NULL DEFAULT 0,
				`finished_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `idx_ai_job_run_key_ts` (`job_key`,`started_at`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8",
			'ai_transfer_locks' => "CREATE TABLE IF NOT EXISTS `ai_transfer_locks` (
				`lock_key` varchar(160) NOT NULL,
				`job_key` varchar(48) NOT NULL DEFAULT '',
				`club_id` int(10) NOT NULL DEFAULT 0,
				`player_id` int(10) NOT NULL DEFAULT 0,
				`request_id` int(10) NOT NULL DEFAULT 0,
				`token` varchar(64) NOT NULL DEFAULT '',
				`expires_at` int(11) NOT NULL DEFAULT 0,
				`created_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`lock_key`),
				KEY `idx_ai_lock_expiry` (`expires_at`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8",
			'ai_transfer_logs' => "CREATE TABLE IF NOT EXISTS `ai_transfer_logs` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`job_run_id` int(10) NOT NULL DEFAULT 0,
				`club_id` int(10) NOT NULL DEFAULT 0,
				`player_id` int(10) NOT NULL DEFAULT 0,
				`need_id` int(10) NOT NULL DEFAULT 0,
				`level` varchar(12) NOT NULL DEFAULT 'info',
				`action_type` varchar(32) NOT NULL DEFAULT '',
				`message` varchar(255) NOT NULL DEFAULT '',
				`context_data` text NOT NULL,
				`created_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `idx_ai_log_run` (`job_run_id`,`created_at`),
				KEY `idx_ai_log_club` (`club_id`,`created_at`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8",
			'transferroom_interests' => "CREATE TABLE IF NOT EXISTS `transferroom_interests` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`request_id` int(10) NOT NULL,
				`suggestion_id` int(10) NOT NULL,
				`request_club_id` int(10) NOT NULL,
				`suggesting_club_id` int(10) NOT NULL,
				`player_id` int(10) NOT NULL,
				`status` varchar(24) NOT NULL DEFAULT 'interested',
				`offer_id` int(10) NOT NULL DEFAULT 0,
				`created_at` int(11) NOT NULL DEFAULT 0,
				`updated_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uq_tr_interest_suggestion` (`suggestion_id`),
				KEY `idx_tr_interest_club_status` (`request_club_id`,`status`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8",
			'transferroom_activity' => "CREATE TABLE IF NOT EXISTS `transferroom_activity` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`club_id` int(10) NOT NULL DEFAULT 0,
				`request_id` int(10) NOT NULL DEFAULT 0,
				`suggestion_id` int(10) NOT NULL DEFAULT 0,
				`player_id` int(10) NOT NULL DEFAULT 0,
				`action_type` varchar(32) NOT NULL DEFAULT '',
				`context_data` text NOT NULL,
				`created_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `idx_tr_activity_club_ts` (`club_id`,`created_at`),
				KEY `idx_tr_activity_request_ts` (`request_id`,`created_at`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8",
		);
		foreach ($tables as $sql) {
			@$db->connection->query($sql);
		}
		if (class_exists('AiTransferRoomService')) {
			AiTransferRoomService::ensureSchema($db);
		}
		self::$_ready = true;
	}
}
