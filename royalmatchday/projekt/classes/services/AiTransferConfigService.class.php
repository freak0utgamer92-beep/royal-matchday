<?php
/**
 * Konfiguration KI-Transfersystem (getConfig + Admin-Defaults).
 */
class AiTransferConfigService {

	public static function isEnabled() {
		return (int) getConfig('ai_transfer_enabled', 0) === 1;
	}

	public static function clubsPerRun() {
		return max(1, min(30, (int) getConfig('ai_transfer_clubs_per_run', 6)));
	}

	public static function maxActionsPerClubPerRun() {
		return max(1, min(5, (int) getConfig('ai_transfer_max_actions_per_club', 2)));
	}

	public static function jobEnabled($jobKey) {
		return (int) getConfig('ai_transfer_job_' . self::_jobKey($jobKey) . '_enabled', 1) === 1;
	}

	public static function jobClubsPerRun($jobKey) {
		$default = self::clubsPerRun();
		return max(1, min(100, (int) getConfig('ai_transfer_job_' . self::_jobKey($jobKey) . '_clubs', $default)));
	}

	public static function jobMaxActions($jobKey) {
		$defaults = array(
			'squad_analysis' => 20,
			'transferroom_demand' => 3,
			'transferroom_proposal' => 8,
			'transferroom_review' => 6,
			'purchase' => 8,
			'sale' => 10,
			'negotiation' => 10,
			'chain' => 10,
			'cleanup' => 200,
		);
		$key = self::_jobKey($jobKey);
		$default = isset($defaults[$key]) ? $defaults[$key] : 10;
		return max(1, min(500, (int) getConfig('ai_transfer_job_' . $key . '_actions', $default)));
	}

	public static function jobLockSeconds($jobKey) {
		return max(60, min(3600, (int) getConfig('ai_transfer_job_' . self::_jobKey($jobKey) . '_lock_seconds', 600)));
	}

	public static function jobTimeoutSeconds($jobKey) {
		return max(30, min(3600, (int) getConfig('ai_transfer_job_' . self::_jobKey($jobKey) . '_timeout_seconds', 300)));
	}

	public static function jobRetries($jobKey) {
		return max(0, min(5, (int) getConfig('ai_transfer_job_' . self::_jobKey($jobKey) . '_retries', 1)));
	}

	public static function bidStartPct() {
		return max(50, min(120, (int) getConfig('ai_transfer_bid_start_pct', 85)));
	}

	public static function bidStepPct() {
		return max(1, min(30, (int) getConfig('ai_transfer_bid_step_pct', 10)));
	}

	public static function bidMaxPct() {
		return max(80, min(200, (int) getConfig('ai_transfer_bid_max_pct', 105)));
	}

	public static function directOfferStartPct() {
		return max(50, min(150, (int) getConfig('ai_transfer_direct_start_pct', 85)));
	}

	public static function directOfferPreferencePct() {
		return max(0, min(100, (int) getConfig('ai_transfer_direct_prefer_pct', 35)));
	}

	public static function maxDirectOffersPerClubPerDay() {
		return max(0, min(10, (int) getConfig('ai_transfer_max_direct_offers_day', 3)));
	}

	public static function incomingOffersPerRun() {
		return max(5, min(200, (int) getConfig('ai_transfer_incoming_per_run', 40)));
	}

	public static function incomingOfferMaxAgeDays() {
		return max(1, min(30, (int) getConfig('ai_transfer_incoming_max_age_days', 5)));
	}

	public static function maxParallelListBiddersPerPlayer() {
		return max(2, min(30, (int) getConfig('ai_transfer_max_parallel_list_bidders', 10)));
	}

	public static function maxParallelDirectOffersPerPlayer() {
		return max(1, min(30, (int) getConfig('ai_transfer_max_parallel_direct_offers', 8)));
	}

	public static function minSquadSize() {
		$v = (int) getConfig('ai_transfer_min_squad_size', 0);
		if ($v < 1) {
			$v = max(11, (int) getConfig('transfermarket_min_teamsize', 18));
		}
		return $v;
	}

	public static function targetTtlSeconds() {
		return max(3600, min(86400 * 14, (int) getConfig('ai_transfer_target_ttl_hours', 72) * 3600));
	}

	/** 0 = aus, 100 = immer Leihe wenn sinnvoll (jung/teuer). */
	public static function loanOfferChancePct() {
		return max(0, min(100, (int) getConfig('ai_transfer_loan_chance_pct', 25)));
	}

	public static function exchangeOfferEnabled() {
		return (int) getConfig('ai_transfer_exchange_enabled', 1) === 1;
	}

	/** Mindest-Ablöse (% Marktwert) wenn KI als Verkäufer annimmt. */
	public static function sellMinPct() {
		return max(80, min(300, (int) getConfig('ai_transfer_sell_min_pct', 110)));
	}

	/**
	 * Das Spiel kennt installationsabhängig keine festen Transferfenster.
	 * Kalender-Monate dürfen deshalb standardmäßig keine Aktivität auslösen.
	 */
	public static function windowActivityMultiplier() {
		// In dieser Spielwelt gibt es keine Sommer-/Winter-Transferphase.
		// Aktivität wird ausschließlich durch Bedarf, Ereignis, Cooldown und
		// globale Tageslimits bestimmt, niemals durch den Kalendermonat.
		return 1.0;
	}

	public static function shouldRunActionThisTick() {
		// Die echte Freigabe erfolgt über Bedarf, Cooldown und globale Limits.
		return true;
	}

	public static function competitionBidEnabled() {
		return (int) getConfig('ai_transfer_competition_bids', 1) === 1;
	}

	public static function rumorsEnabled() {
		return (int) getConfig('ai_transfer_rumor_enabled', 1) === 1;
	}

	public static function rumorNamedPct() {
		return max(0, min(100, (int) getConfig('ai_transfer_rumor_named_pct', 70)));
	}

	public static function rumorsPerRun() {
		return max(0, min(10, (int) getConfig('ai_transfer_rumor_per_run', 2)));
	}

	public static function assistantEnabled() {
		return (int) getConfig('ai_transfer_assistant_enabled', 0) === 1;
	}

	public static function assistantInactiveDays() {
		return max(3, min(90, (int) getConfig('ai_transfer_assistant_days_inactive', 14)));
	}

	public static function assistantTeamsPerRun() {
		return max(1, min(15, (int) getConfig('ai_transfer_assistant_teams_per_run', 3)));
	}

	public static function listMinBidPct() {
		return max(30, min(150, (int) getConfig('ai_transfer_list_min_bid_pct', 50)));
	}

	public static function chainsEnabled() {
		return (int) getConfig('ai_transfer_chain_enabled', 1) === 1;
	}

	public static function needScoreForAction() {
		return max(0, min(100, (int) getConfig('ai_transfer_need_score_action_min', 50)));
	}

	public static function needScoreForDirectOffer() {
		return max(0, min(100, (int) getConfig('ai_transfer_need_score_direct_min', 75)));
	}

	public static function globalConcreteActionsPerDay() {
		return max(1, min(100, (int) getConfig('ai_transfer_global_actions_day', 12)));
	}

	/** Deterministischer Tagesrhythmus: 25 % Ruhetage, meist nur 1-2 KI-Abschluesse. */
	public static function aiToAiCompletionTargetToday() {
		$roll = (int) (sprintf('%u', crc32('ftg-ai-market|' . date('Y-m-d', getNowAsTimestamp()))) % 100);
		if ($roll < 25) return 0;
		if ($roll < 60) return 1;
		if ($roll < 88) return 2;
		if ($roll < 98) return 3;
		return 4;
	}

	public static function clubActionCooldownHours($priorityScore) {
		$priorityScore = (int) $priorityScore;
		if ($priorityScore >= 100) return max(0, min(12, (int) getConfig('ai_transfer_cooldown_emergency_hours', 1)));
		if ($priorityScore >= 75) return max(0, min(24, (int) getConfig('ai_transfer_cooldown_urgent_hours', 3)));
		if ($priorityScore >= 65) return max(0, min(36, (int) getConfig('ai_transfer_cooldown_priority_hours', 6)));
		return max(0, min(48, (int) getConfig('ai_transfer_cooldown_normal_hours', 12)));
	}

	public static function playerMoveCooldownDays() {
		return max(7, min(365, (int) getConfig('ai_transfer_player_move_cooldown_days', 90)));
	}

	/** Neue Listings gehören zuerst den echten Managern. */
	public static function managerPriorityDays() {
		return max(0, min(14, (int) getConfig('ai_transfer_manager_priority_days', 4)));
	}

	public static function loanMinimumPlayingChance() {
		return max(25, min(95, (int) getConfig('ai_transfer_loan_min_playing_chance', 60)));
	}

	public static function needScoreForTransferRoom() {
		return max(0, min(100, (int) getConfig('ai_transfer_need_score_transferroom_min', 50)));
	}

	public static function transferRoomRequestChancePct() {
		return max(0, min(100, (int) getConfig('transferroom_ai_request_frequency', 35)));
	}

	public static function transferRoomSuggestionChancePct() {
		return max(0, min(100, (int) getConfig('transferroom_ai_proposal_frequency', 45)));
	}

	public static function transferRoomRequestCooldownHours() {
		return max(72, min(168, (int) getConfig('transferroom_ai_request_cooldown_hours', 72)));
	}

	public static function transferRoomSuggestionCooldownHours() {
		return max(48, min(168, (int) getConfig('transferroom_ai_proposal_cooldown_hours', 48)));
	}

	public static function transferRoomMaxSuggestionsPerClubRequest() {
		return max(1, min(5, (int) getConfig('transferroom_ai_max_proposals_per_club_request', 2)));
	}

	public static function transferRoomMaxSuggestionsPerPlayer() {
		return max(1, min(10, (int) getConfig('transferroom_ai_max_proposals_per_player', 3)));
	}

	public static function transferRoomMinSuggestionScore() {
		return max(0, min(100, (int) getConfig('transferroom_ai_min_proposal_score', 65)));
	}

	public static function transferRoomAiReviewMinAgeHours() {
		return max(1, min(72, (int) getConfig('transferroom_ai_review_min_age_hours', 6)));
	}

	public static function directOfferMinScore() {
		return max(0, min(100, (int) getConfig('ai_transfer_direct_min_score', 72)));
	}

	public static function directOfferPlayerRejectCooldownHours() {
		return max(1, min(720, (int) getConfig('ai_transfer_direct_reject_player_cooldown_hours', 168)));
	}

	public static function directOfferClubRejectCooldownHours() {
		return max(1, min(168, (int) getConfig('ai_transfer_direct_reject_club_cooldown_hours', 48)));
	}

	public static function directOfferRejectEscalationFactor() {
		return max(1, min(5, (int) getConfig('ai_transfer_direct_reject_escalation_factor', 2)));
	}

	public static function directOfferBlockAfterRejects() {
		return max(1, min(10, (int) getConfig('ai_transfer_direct_block_after_rejects', 3)));
	}

	public static function directOfferMaxUserClubContactsPerDay() {
		return max(0, min(20, (int) getConfig('ai_transfer_direct_max_userclub_contacts_day', 2)));
	}

	public static function listBidMaxRoundsPerPlayer() {
		return max(1, min(10, (int) getConfig('ai_transfer_bid_max_rounds_player', 3)));
	}

	public static function protectedStarStrength() {
		return max(50, min(99, (int) getConfig('ai_transfer_protected_star_strength', 78)));
	}

	public static function protectedTalentAge() {
		return max(16, min(25, (int) getConfig('ai_transfer_protected_talent_age', 23)));
	}

	public static function loanNeedScoreMin() {
		return max(0, min(100, (int) getConfig('ai_transfer_loan_need_score_min', 60)));
	}

	public static function loanSalaryShareMaxPct() {
		return max(0, min(100, (int) getConfig('ai_transfer_loan_salary_share_max_pct', 60)));
	}

	public static function loanBuyOptionPct() {
		return max(50, min(150, (int) getConfig('ai_transfer_loan_buy_option_pct', 90)));
	}

	public static function exchangeMaxMarketValueDiffPct() {
		return max(5, min(100, (int) getConfig('ai_transfer_exchange_max_value_diff_pct', 35)));
	}

	public static function exchangeMinSquadBuffer() {
		return max(0, min(10, (int) getConfig('ai_transfer_exchange_min_squad_buffer', 2)));
	}

	private static function _jobKey($value) {
		return preg_replace('/[^a-z0-9_]/', '', strtolower((string) $value));
	}
}
