<?php

/**
 * Keeps volatile match diagnostics small without deleting durable results.
 */
final class DataRetentionService {
	const FRIENDLY_RETENTION_DAYS = 7;
	const TECHNICAL_ACTIVITY_RETENTION_HOURS = 24;
	const READ_NOTIFICATION_RETENTION_DAYS = 30;
	const FAN_HISTORY_DETAIL_RETENTION_DAYS = 30;
	const DOMAIN_EVENT_RETENTION_DAYS = 7;
	const COMMUNICATION_RETENTION_DAYS = 30;
	const DEBUG_RETENTION_DAYS = 7;
	const SECURITY_AUDIT_RETENTION_DAYS = 90;
	const COMPLETED_RUNTIME_RETENTION_DAYS = 7;
	public static function cleanupExpiredRuntime(DbConnection $db, $now = null) {
		if(NativeMatchArchiveService::enabled())return array('completed_runtime'=>0,'reason'=>'verified_private_archive_owns_native_cleanup');
		$now=$now===null?time():(int)$now;
		$cutoff=$now-self::COMPLETED_RUNTIME_RETENTION_DAYS*86400;
		$columns=$db->connection->query("SHOW COLUMNS FROM spiel LIKE 'live_presentation_finished'");
		$hasPresentation=$columns && $columns->num_rows>0;if($columns)$columns->free();
		$expired=$hasPresentation
            ? "(M.live_presentation_finished=1 OR (COALESCE(M.live_presentation_started_at,0)=0 AND M.datum<$cutoff))"
            : "M.datum<$cutoff";
		return array('completed_runtime'=>self::execute($db,
			"DELETE R FROM match_runtime_state_v21 R INNER JOIN spiel M ON M.id=R.match_id
            WHERE M.berechnet='1' AND M.blocked='0' AND M.datum>0 AND $expired"));
	}

	public static function cleanupCompletedSeason(DbConnection $db, $seasonId) {
		$seasonId = (int) $seasonId;
		if ($seasonId < 1) return array();

		$stats = array();
		$nativeGuard=NativeMatchArchiveService::enabled()?' AND NOT EXISTS (SELECT 1 FROM match_runtime_state_v21 NR WHERE NR.match_id=M.id) AND NOT EXISTS (SELECT 1 FROM native_match_archive NA WHERE NA.match_id=M.id)':'';
		$stats['matchreport'] = self::execute($db,
			'DELETE R FROM `matchreport` R INNER JOIN `spiel` M ON M.id=R.match_id WHERE M.berechnet=\'1\' AND M.saison_id=' . $seasonId.$nativeGuard);
		$stats['match_event_ledger'] = self::execute($db,
			'DELETE E FROM `standard_match_event` E INNER JOIN `spiel` M ON M.id=E.match_id WHERE M.berechnet=\'1\' AND M.saison_id=' . $seasonId.$nativeGuard);
		$stats['match_runtime'] = NativeMatchArchiveService::enabled() ? 0 : self::execute($db,
			'DELETE R FROM `match_runtime_state_v21` R INNER JOIN `spiel` M ON M.id=R.match_id WHERE M.berechnet=\'1\' AND M.saison_id=' . $seasonId.$nativeGuard);
		$stats['youth_matchreport'] = self::execute($db,
			'DELETE R FROM `youth_matchreport` R INNER JOIN `youthmatch` M ON M.id=R.match_id WHERE M.youth_saison_id=' . $seasonId);
		$stats['youth_matchreport_legacy'] = self::execute($db,
			'DELETE R FROM `youthmatch_reportitem` R INNER JOIN `youthmatch` M ON M.id=R.match_id WHERE M.youth_saison_id=' . $seasonId);
		$stats['development_runs'] = self::execute($db,
			"DELETE FROM `core_player_development_run` WHERE season_id=" . $seasonId
			. " OR (evaluation_type='match' AND ((player_type='senior' AND source_id IN (SELECT id FROM spiel WHERE saison_id=" . $seasonId . "))"
			. " OR (player_type='youth' AND source_id IN (SELECT id FROM youthmatch WHERE youth_saison_id=" . $seasonId . '))))');
		return $stats;
	}

	public static function cleanupExpiredFriendlies(DbConnection $db, $now = null) {
		$now = $now === null ? time() : (int) $now;
		$cutoff = $now - (self::FRIENDLY_RETENTION_DAYS * 86400);
		$stats = array();
		$nativeGuard=NativeMatchArchiveService::enabled()?' AND NOT EXISTS (SELECT 1 FROM match_runtime_state_v21 NR WHERE NR.match_id=M.id) AND NOT EXISTS (SELECT 1 FROM native_match_archive NA WHERE NA.match_id=M.id)':'';

		$stats['matchreport'] = self::execute($db,
			"DELETE R FROM `matchreport` R INNER JOIN `spiel` M ON M.id=R.match_id WHERE M.spieltyp='Freundschaft' AND M.berechnet='1' AND M.datum<" . $cutoff.$nativeGuard);
		$stats['match_event_ledger'] = self::execute($db,
			"DELETE E FROM `standard_match_event` E INNER JOIN `spiel` M ON M.id=E.match_id WHERE M.spieltyp='Freundschaft' AND M.berechnet='1' AND M.datum<" . $cutoff.$nativeGuard);
		$stats['match_runtime'] = NativeMatchArchiveService::enabled() ? 0 : self::execute($db,
			"DELETE R FROM `match_runtime_state_v21` R INNER JOIN `spiel` M ON M.id=R.match_id WHERE M.spieltyp='Freundschaft' AND M.berechnet='1' AND M.datum<" . $cutoff.$nativeGuard);
		$stats['match_player_calculations'] = self::execute($db,
			"DELETE P FROM `spiel_berechnung` P INNER JOIN `spiel` M ON M.id=P.spiel_id WHERE M.spieltyp='Freundschaft' AND M.berechnet='1' AND M.datum<" . $cutoff);
		$stats['youth_matchreport'] = self::execute($db,
			"DELETE R FROM `youth_matchreport` R INNER JOIN `youthmatch` M ON M.id=R.match_id WHERE M.youth_league_match=0 AND M.simulated='1' AND M.matchdate<" . $cutoff);
		$stats['youth_matchreport_legacy'] = self::execute($db,
			"DELETE R FROM `youthmatch_reportitem` R INNER JOIN `youthmatch` M ON M.id=R.match_id WHERE M.youth_league_match=0 AND M.simulated='1' AND M.matchdate<" . $cutoff);
		$stats['youth_match_player_calculations'] = self::execute($db,
			"DELETE P FROM `youthmatch_player` P INNER JOIN `youthmatch` M ON M.id=P.match_id WHERE M.youth_league_match=0 AND M.simulated='1' AND M.matchdate<" . $cutoff);
		$stats['development_runs'] = self::execute($db,
			"DELETE D FROM `core_player_development_run` D WHERE D.evaluation_type='match' AND ((D.player_type='senior' AND D.source_id IN "
			. "(SELECT id FROM spiel WHERE spieltyp='Freundschaft' AND berechnet='1' AND datum<" . $cutoff . '))'
			. " OR (D.player_type='youth' AND D.source_id IN (SELECT id FROM youthmatch WHERE youth_league_match=0 AND simulated='1' AND matchdate<" . $cutoff . ')))');
		return $stats;
	}

	/**
	 * Keep detailed player rows for the current and previous league season.
	 * Durable match results and season/player aggregates remain untouched.
	 */
	public static function cleanupHistoricalMatchCalculations(DbConnection $db) {
		return array(
			'match_player_calculations' => self::execute($db,
				"DELETE P FROM `spiel_berechnung` P"
				. " INNER JOIN `spiel` M ON M.id=P.spiel_id"
				. " INNER JOIN `saison` S ON S.id=M.saison_id"
				. " WHERE S.beendet='1' AND (SELECT COUNT(*) FROM `saison` S2"
				. " WHERE S2.liga_id=S.liga_id AND S2.id>S.id)>=2"),
			'youth_match_player_calculations' => self::execute($db,
				"DELETE P FROM `youthmatch_player` P"
				. " INNER JOIN `youthmatch` M ON M.id=P.match_id"
				. " WHERE M.youth_league_match=1 AND M.simulated='1'"
				. " AND (SELECT COUNT(DISTINCT M2.youth_saison_id) FROM `youthmatch` M2"
				. " WHERE M2.youth_league_match=1 AND M2.youth_league_id=M.youth_league_id"
				. " AND M2.youth_saison_id>M.youth_saison_id)>=2"),
		);
	}

	/**
	 * Remove short-lived admin/AI audit data. The durable `transfer` table is
	 * deliberately excluded because it powers player-profile transfer history.
	 */
	public static function cleanupTechnicalActivity(DbConnection $db, $now = null) {
		$now = $now === null ? time() : (int) $now;
		$cutoff = $now - (self::TECHNICAL_ACTIVITY_RETENTION_HOURS * 3600);
		$notificationCutoff = $now - (self::READ_NOTIFICATION_RETENTION_DAYS * 86400);
		$fanDetailCutoff = $now - (self::FAN_HISTORY_DETAIL_RETENTION_DAYS * 86400);
		$domainEventCutoff = $now - (self::DOMAIN_EVENT_RETENTION_DAYS * 86400);
		$communicationCutoff = $now - (self::COMMUNICATION_RETENTION_DAYS * 86400);
		$debugCutoff = $now - (self::DEBUG_RETENTION_DAYS * 86400);
		$securityAuditCutoff = $now - (self::SECURITY_AUDIT_RETENTION_DAYS * 86400);

		$stats = array();
		$stats['ai_transfer_activity'] = self::execute($db,
			'DELETE FROM `ai_transfer_activity` WHERE created_at>0 AND created_at<' . $cutoff);
		$stats['ai_transfer_logs'] = self::execute($db,
			'DELETE FROM `ai_transfer_logs` WHERE created_at>0 AND created_at<' . $cutoff);
		$stats['ai_transfer_job_runs'] = self::execute($db,
			'DELETE FROM `ai_transfer_job_runs` WHERE started_at>0 AND started_at<' . $cutoff);
		$stats['ai_transfer_decisions'] = self::execute($db,
			'DELETE FROM `ai_transfer_decisions` WHERE created_at>0 AND created_at<' . $cutoff);
		$stats['transferroom_activity'] = self::execute($db,
			'DELETE FROM `transferroom_activity` WHERE created_at>0 AND created_at<' . $cutoff);
		$stats['transfer_process_history'] = self::execute($db,
			"DELETE H FROM `core_transfer_process_history` H INNER JOIN `core_transfer_process` P ON P.id=H.process_id"
			. " WHERE P.state IN ('completed','cancelled') AND P.updated_at<" . $cutoff);
		$stats['transfer_processes'] = self::execute($db,
			"DELETE FROM `core_transfer_process` WHERE state IN ('completed','cancelled') AND updated_at<" . $cutoff);
		$stats['read_notifications'] = self::execute($db,
			"DELETE FROM `notification` WHERE seen='1' AND eventdate>0 AND eventdate<" . $notificationCutoff);
		$stats['expired_sessions'] = self::execute($db,
			'DELETE FROM `session` WHERE expires>0 AND expires<' . $now);

		// Completed outbox records are technical delivery receipts. Pending and
		// failed records stay available for retries and diagnosis.
		$stats['completed_domain_event_handlers'] = self::execute($db,
			"DELETE H FROM `core_domain_event_handler` H INNER JOIN `core_domain_event` E ON E.id=H.event_id"
			. " WHERE E.status='completed' AND E.processed_at>0 AND E.processed_at<" . $domainEventCutoff);
		$stats['completed_domain_events'] = self::execute($db,
			"DELETE FROM `core_domain_event` WHERE status='completed' AND processed_at>0 AND processed_at<" . $domainEventCutoff);
		$stats['domain_event_projections'] = self::execute($db,
			'DELETE FROM `core_domain_event_projection` WHERE processed_at>0 AND processed_at<' . $notificationCutoff);

		$stats['shoutbox_reports'] = self::execute($db,
			'DELETE FROM `home_shoutbox_report` WHERE created_at>0 AND created_at<' . $communicationCutoff);
		$stats['shoutbox_messages'] = self::execute($db,
			'DELETE FROM `home_shoutbox_message` WHERE created_at>0 AND created_at<' . $communicationCutoff);
		$stats['legacy_shoutbox_messages'] = self::execute($db,
			'DELETE FROM `shoutmessage` WHERE created_date>0 AND created_date<' . $communicationCutoff);
		$stats['expired_shoutbox_mutes'] = self::execute($db,
			'DELETE FROM `home_shoutbox_mute` WHERE until_ts>0 AND until_ts<' . $now);
		$stats['fanforum_debug_log'] = self::execute($db,
			'DELETE FROM `fanforum_debug_log` WHERE created_at>0 AND created_at<' . $debugCutoff);
		$stats['resolved_application_errors'] = self::execute($db,
			"DELETE FROM `core_application_error` WHERE status='resolved' AND last_at>0 AND last_at<" . $notificationCutoff);
		$stats['user_action_audit'] = self::execute($db,
			'DELETE FROM `useractionlog` WHERE created_date>0 AND created_date<' . $securityAuditCutoff);

		// Older fan events are reduced to the newest entry per club and calendar day.
		$stats['fan_history_daily_compaction'] = self::execute($db,
			'DELETE OldRow FROM `club_fan_history` OldRow INNER JOIN `club_fan_history` NewRow'
			. ' ON NewRow.club_id=OldRow.club_id AND NewRow.id>OldRow.id'
			. ' AND FROM_UNIXTIME(NewRow.event_ts, \'%Y-%m-%d\')=FROM_UNIXTIME(OldRow.event_ts, \'%Y-%m-%d\')'
			. ' WHERE OldRow.event_ts>0 AND OldRow.event_ts<' . $fanDetailCutoff);
		$stats['identity_history_daily_compaction'] = self::execute($db,
			'DELETE OldRow FROM `club_identity_history` OldRow INNER JOIN `club_identity_history` NewRow'
			. ' ON NewRow.club_id=OldRow.club_id AND NewRow.id>OldRow.id'
			. ' AND FROM_UNIXTIME(NewRow.created_ts, \'%Y-%m-%d\')=FROM_UNIXTIME(OldRow.created_ts, \'%Y-%m-%d\')'
			. ' WHERE OldRow.created_ts>0 AND OldRow.created_ts<' . $fanDetailCutoff);
		return $stats;
	}

	public static function cleanupVolatileDiagnostics(DbConnection $db, $now = null) {
		$now=$now===null?time():(int)$now;
		$cutoff=$now-self::DEBUG_RETENTION_DAYS*86400;
		$trace=MatchSimulationTraceService::cleanupExpired($db,$now);
		return array(
			'job_runs' => self::execute($db, 'DELETE FROM `core_job_run` WHERE finished_at>0 AND finished_at<' . $cutoff),
			'traces' => $trace['traces'],
			'expired_trace_targets' => self::execute($db,
				'DELETE FROM `match_simulation_trace_target` WHERE expires_at>0 AND expires_at<' . time()),
		);
	}

	private static function execute(DbConnection $db, $sql) {
		try {
			if (!@$db->connection->query($sql)) return 0;
			return max(0, (int) $db->connection->affected_rows);
		} catch (Throwable $e) {
			error_log('OpenWebSoccer retention skipped: ' . $e->getMessage());
			return 0;
		}
	}
}

?>
