<?php
/**
 * Gemeinsamer TransferRoom-Service fuer Manager und KI.
 *
 * Der TransferRoom erzeugt keine direkten Transfers. Er speichert Gesuche und
 * Spielervorschlaege. Erst ein "Interessiert" kann spaeter ein offizielles
 * Transferangebot erzeugen.
 */
class AiTransferRoomService {

	const TABLE_REQUEST = 'transferroom_request';
	const TABLE_SUGGESTION = 'transferroom_suggestion';
	const TABLE_FEED = 'transferroom_feed';

	public static function isEnabled() {
		return ((int) getConfig('transferroom_enabled', 1) === 1);
	}

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::TABLE_REQUEST . "` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`club_id` int(10) NOT NULL,
			`created_by_user_id` int(10) NOT NULL DEFAULT 0,
			`source` varchar(16) NOT NULL DEFAULT 'manager',
			`position_group` varchar(8) NOT NULL DEFAULT '',
			`position_label` varchar(64) NOT NULL DEFAULT '',
			`position_codes` varchar(64) NOT NULL DEFAULT '',
			`need_type` varchar(32) NOT NULL DEFAULT '',
			`priority_score` tinyint(3) NOT NULL DEFAULT 0,
			`transfer_type` varchar(24) NOT NULL DEFAULT 'buy',
			`budget_max` int(11) NOT NULL DEFAULT 0,
			`strength_min` tinyint(3) NOT NULL DEFAULT 0,
			`strength_max` tinyint(3) NOT NULL DEFAULT 0,
			`age_min` tinyint(3) NOT NULL DEFAULT 0,
			`age_max` tinyint(3) NOT NULL DEFAULT 0,
			`nationality` varchar(64) NOT NULL DEFAULT '',
			`play_style` varchar(64) NOT NULL DEFAULT '',
			`contract_max_seasons` tinyint(3) NOT NULL DEFAULT 0,
			`status` varchar(24) NOT NULL DEFAULT 'active',
			`suggestions_count` int(10) NOT NULL DEFAULT 0,
			`deadline_ts` int(11) NOT NULL DEFAULT 0,
			`created_at` int(11) NOT NULL DEFAULT 0,
			`updated_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `idx_tr_req_status_deadline` (`status`,`deadline_ts`),
			KEY `idx_tr_req_club_status` (`club_id`,`status`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::TABLE_SUGGESTION . "` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`request_id` int(10) NOT NULL,
			`request_club_id` int(10) NOT NULL,
			`suggesting_club_id` int(10) NOT NULL,
			`suggesting_user_id` int(10) NOT NULL DEFAULT 0,
			`source` varchar(16) NOT NULL DEFAULT 'manager',
			`player_id` int(10) NOT NULL,
			`transfer_type` varchar(24) NOT NULL DEFAULT 'buy',
			`asking_price` int(11) NOT NULL DEFAULT 0,
			`offer_terms_json` text NULL,
			`matching_score` tinyint(3) NOT NULL DEFAULT 0,
			`status` varchar(24) NOT NULL DEFAULT 'open',
			`deadline_ts` int(11) NOT NULL DEFAULT 0,
			`created_at` int(11) NOT NULL DEFAULT 0,
			`updated_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_tr_sug_req_player` (`request_id`,`player_id`),
			KEY `idx_tr_sug_receiver_status` (`request_club_id`,`status`,`deadline_ts`),
			KEY `idx_tr_sug_sender_status` (`suggesting_club_id`,`status`,`deadline_ts`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::TABLE_FEED . "` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`club_id` int(10) NOT NULL DEFAULT 0,
			`request_id` int(10) NOT NULL DEFAULT 0,
			`suggestion_id` int(10) NOT NULL DEFAULT 0,
			`kind` varchar(32) NOT NULL DEFAULT '',
			`text` varchar(255) NOT NULL DEFAULT '',
			`created_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `idx_tr_feed_ts` (`created_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `transferroom_interests` (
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
			UNIQUE KEY `uq_tr_interest_suggestion` (`suggestion_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `transferroom_activity` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`club_id` int(10) NOT NULL DEFAULT 0,
			`request_id` int(10) NOT NULL DEFAULT 0,
			`suggestion_id` int(10) NOT NULL DEFAULT 0,
			`player_id` int(10) NOT NULL DEFAULT 0,
			`action_type` varchar(32) NOT NULL DEFAULT '',
			`context_data` text NOT NULL,
			`created_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `idx_tr_activity_club_ts` (`club_id`,`created_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");
	}

	public static function processTick(WebSoccer $websoccer, DbConnection $db, $clubId, array $profile, array $team, array $needs) {
		$stats = array('requests' => 0, 'suggestions' => 0, 'expired' => 0, 'interested' => 0, 'rejected' => 0);
		if (!self::isEnabled() || (int) getConfig('transferroom_ai_enabled', 1) !== 1) {
			return $stats;
		}
		self::ensureSchema($db);
		$stats['expired'] = self::expireOldRows($db);
		$review = self::reviewIncomingAiSuggestions($db, $clubId, $profile, $team, $needs);
		$stats['interested'] += (int) ($review['interested'] ?? 0);
		$stats['rejected'] += (int) ($review['rejected'] ?? 0);
		$stats['suggestions'] += self::suggestPlayersForOpenRequests($websoccer, $db, $clubId, $profile);
		foreach ($needs as $need) {
			if (self::createAiRequestForNeed($db, $clubId, $profile, $team, $need)) {
				$stats['requests']++;
				break;
			}
		}
		return $stats;
	}

	public static function expireOldRows(DbConnection $db) {
		$now = getNowAsTimestamp();
		$changed = 0;
		@$db->connection->query("UPDATE `" . self::TABLE_SUGGESTION . "` SET status = 'expired', updated_at = " . (int) $now
			. " WHERE status = 'open' AND deadline_ts > 0 AND deadline_ts < " . (int) $now);
		$changed += (int) @$db->connection->affected_rows;
		@$db->connection->query("UPDATE `" . self::TABLE_REQUEST . "` SET status = 'expired', updated_at = " . (int) $now
			. " WHERE status = 'active' AND deadline_ts > 0 AND deadline_ts < " . (int) $now);
		$changed += (int) @$db->connection->affected_rows;
		return $changed;
	}

	public static function createManagerRequest(DbConnection $db, $clubId, $userId, array $data) {
		self::loadApplicationExceptionClasses();
		self::ensureSchema($db);
		$clubId = (int) $clubId;
		if ($clubId < 1) {
			throw new ApplicationValidationException('Für ein Transfergesuch wird ein Verein benötigt.');
		}

		$maxActive = max(1, (int) getConfig('transferroom_max_active_requests_per_club', 3));
		$countResult = @$db->connection->query(
			"SELECT COUNT(*) AS c FROM `" . self::TABLE_REQUEST . "`"
			. " WHERE club_id = " . $clubId . " AND status = 'active'"
		);
		$countRow = $countResult ? $countResult->fetch_array() : null;
		if ($countResult) {
			$countResult->free();
		}
		if ((int) ($countRow['c'] ?? 0) >= $maxActive) {
			throw new BusinessRuleException('Die maximale Anzahl aktiver Transfergesuche ist erreicht.');
		}

		$positionGroup = substr((string) ($data['position_group'] ?? ''), 0, 8);
		$positionCodes = substr((string) ($data['position_codes'] ?? ''), 0, 64);
		$duplicateResult = $db->querySelect(
			'id',
			self::TABLE_REQUEST,
			"club_id = %d AND status = 'active' AND position_group = '%s' AND position_codes = '%s'",
			array($clubId, $positionGroup, $positionCodes),
			1
		);
		$duplicate = $duplicateResult ? $duplicateResult->fetch_array() : null;
		if ($duplicateResult) {
			$duplicateResult->free();
		}
		if ($duplicate) {
			throw new BusinessRuleException('Für diese Position besteht bereits ein aktives Gesuch.');
		}

		$now = getNowAsTimestamp();
		$durationHours = max(
			(int) getConfig('transferroom_min_duration_hours', 24),
			min(
				(int) getConfig('transferroom_max_duration_hours', 168),
				(int) ($data['duration_hours'] ?? getConfig('transferroom_default_duration_hours', 72))
			)
		);
		$db->queryInsert(array(
			'club_id' => (string) $clubId,
			'created_by_user_id' => (string) max(0, (int) $userId),
			'source' => 'manager',
			'position_group' => $positionGroup,
			'position_label' => substr((string) ($data['position_label'] ?? 'Spieler'), 0, 64),
			'position_codes' => $positionCodes,
			'need_type' => 'manager_request',
			'priority_score' => '70',
			'transfer_type' => substr((string) ($data['transfer_type'] ?? 'buy'), 0, 24),
			'budget_max' => (string) max(0, (int) ($data['budget_max'] ?? 0)),
			'strength_min' => (string) max(0, min(99, (int) ($data['strength_min'] ?? 0))),
			'strength_max' => (string) max(0, min(99, (int) ($data['strength_max'] ?? 0))),
			'age_min' => (string) max(0, min(50, (int) ($data['age_min'] ?? 0))),
			'age_max' => (string) max(0, min(50, (int) ($data['age_max'] ?? 0))),
			'nationality' => substr(trim((string) ($data['nationality'] ?? '')), 0, 64),
			'play_style' => substr(trim((string) ($data['play_style'] ?? '')), 0, 64),
			'status' => 'active',
			'deadline_ts' => (string) ($now + $durationHours * 3600),
			'created_at' => (string) $now,
			'updated_at' => (string) $now,
		), self::TABLE_REQUEST);
		$requestId = (int) $db->getLastInsertedId();
		if ($requestId < 1) {
			throw new InfrastructureException(
				'Das Transfergesuch konnte nicht gespeichert werden.',
				false,
				'Das Transfergesuch konnte wegen eines technischen Fehlers nicht gespeichert werden.'
			);
		}
		if (class_exists('TransferProcessService')) {
			TransferProcessService::record($db, 'transferroom_request', $requestId, 'need',
				array('buyer_club_id' => $clubId), 'manager_request');
		}

		self::_addFeed(
			$db,
			$clubId,
			$requestId,
			0,
			'new_request',
			self::_clubName($db, $clubId) . ' sucht ' . (string) ($data['position_label'] ?? 'Spieler')
		);
		return $requestId;
	}

	/**
	 * Der Service wird auch außerhalb des Migrationslaufes direkt geladen.
	 * Deshalb müssen die typisierten Fehlerklassen hier verfügbar sein, bevor
	 * eine erwartbare Geschäftsregel ausgelöst wird.
	 */
	private static function loadApplicationExceptionClasses() {
		$base = dirname(__FILE__) . '/..';
		$classes = array(
			'ErrorCategory' => $base . '/constants/ErrorCategory.class.php',
			'ApplicationException' => $base . '/ApplicationException.class.php',
			'BusinessRuleException' => $base . '/BusinessRuleException.class.php',
			'ApplicationValidationException' => $base . '/ApplicationValidationException.class.php',
			'InfrastructureException' => $base . '/InfrastructureException.class.php',
		);
		foreach ($classes as $className => $path) {
			if (!class_exists($className, false) && is_file($path)) {
				require_once $path;
			}
		}
	}

	public static function createAiRequestForNeed(DbConnection $db, $clubId, array $profile, array $team, array $need) {
		$score = (int) ($need['priority_score'] ?? self::_legacyPriorityScore($need));
		if ($score < AiTransferConfigService::needScoreForTransferRoom()) {
			return false;
		}
		$group = (string) ($need['group'] ?? '');
		if ($group === '') {
			return false;
		}
		$now = getNowAsTimestamp();
		if (self::_hasRecentActivity($db, $clubId, 0, 'transferroom_request', AiTransferConfigService::transferRoomRequestCooldownHours(), 'group=' . $group)) {
			return false;
		}
		if (self::_openNegotiationCountForClub($db, $clubId) >= max(1, AiTransferConfigService::maxActionsPerClubPerRun() * 2)) {
			return false;
		}
		$r = $db->querySelect('id', self::TABLE_REQUEST,
			"club_id = %d AND status = 'active' AND position_group = '%s'",
			array((int) $clubId, $group), 1);
		$exists = $r ? $r->fetch_array() : null;
		if ($r) $r->free();
		if ($exists) {
			return false;
		}
		$maxActive = max(1, (int) getConfig('transferroom_max_active_requests_per_club', 3));
		$r = @$db->connection->query("SELECT COUNT(*) AS c FROM `" . self::TABLE_REQUEST . "` WHERE club_id = " . (int) $clubId . " AND status = 'active'");
		if ($r) {
			$row = $r->fetch_array();
			$r->free();
			if ((int) ($row['c'] ?? 0) >= $maxActive) {
				return false;
			}
		}
		$positions = AiTransferSquadAnalysisService::mainPositionsForGroup($group);
		$label = self::_labelForGroup($group);
		$teamBudget = (int) ($team['team_budget'] ?? $team['budget'] ?? 0);
		$teamStrength = (int) ($team['team_strength'] ?? $team['strength'] ?? 55);
		$ageRange = self::_requestAgeRange($profile, $need);
		$duration = max(
			(int) getConfig('transferroom_min_duration_hours', 24),
			min((int) getConfig('transferroom_max_duration_hours', 168), (int) getConfig('transferroom_default_duration_hours', 72))
		);
		$transferType = self::_transferTypeForNeed($need, $teamBudget);
		$strengthRange = self::_requestStrengthRange($teamStrength, $score, $transferType);
		$budgetMax = self::_requestBudget($teamBudget, $transferType, $score);
		$db->queryInsert(array(
			'club_id' => (string) (int) $clubId,
			'created_by_user_id' => '0',
			'source' => 'ai',
			'position_group' => $group,
			'position_label' => $label,
			'position_codes' => implode(',', $positions),
			'need_type' => substr((string) ($need['need_type'] ?? $need['reason'] ?? 'need'), 0, 32),
			'priority_score' => (string) max(0, min(100, $score)),
			'transfer_type' => $transferType,
			'budget_max' => (string) $budgetMax,
			'strength_min' => (string) $strengthRange[0],
			'strength_max' => (string) $strengthRange[1],
			'age_min' => (string) $ageRange[0],
			'age_max' => (string) $ageRange[1],
			'status' => 'active',
			'deadline_ts' => (string) ($now + $duration * 3600),
			'created_at' => (string) $now,
			'updated_at' => (string) $now,
		), self::TABLE_REQUEST);
		$requestId = (int) $db->getLastInsertedId();
		self::_addFeed($db, $clubId, $requestId, 0, 'new_request', self::_clubName($db, $clubId) . ' sucht ' . $label);
		if ($requestId > 0) {
			self::_logTransferRoomActivity($db, $clubId, 0, 'transferroom_request', 'group=' . $group . ';score=' . $score, $budgetMax);
		}
		return $requestId;
	}

	public static function suggestPlayersForOpenRequests(WebSoccer $websoccer, DbConnection $db, $clubId, array $profile) {
		$now = getNowAsTimestamp();
		$q = @$db->connection->query("SELECT * FROM `" . self::TABLE_REQUEST . "` WHERE status = 'active' AND club_id != "
			. (int) $clubId . " AND deadline_ts > " . (int) $now . " ORDER BY priority_score DESC, created_at ASC LIMIT 8");
		if (!$q) {
			return 0;
		}
		$created = 0;
		while ($req = $q->fetch_array()) {
			$requestId = (int) ($req['id'] ?? 0);
			if ($requestId < 1) {
				continue;
			}
			if (self::_suggestionCountForClubRequest($db, $clubId, $requestId, 0) >= AiTransferConfigService::transferRoomMaxSuggestionsPerClubRequest()) {
				continue;
			}
			if (self::_hasRecentActivity($db, $clubId, 0, 'transferroom_suggestion', AiTransferConfigService::transferRoomSuggestionCooldownHours(), 'request=' . $requestId)) {
				continue;
			}
			$player = self::_bestSuggestionCandidate($db, $clubId, $req, $profile);
			if (!$player) {
				continue;
			}
			if (self::_suggestionCountForPlayer($db, (int) $player['id'], $now - 7 * 86400) >= AiTransferConfigService::transferRoomMaxSuggestionsPerPlayer()) {
				continue;
			}
			$proposalType = self::_suggestionTransferTypeForRequest($req, $player, $profile);
			$askingPrice = self::_suggestionAskingPrice($proposalType, (int) $player['marktwert'], (int) ($req['budget_max'] ?? 0));
			$terms = self::_defaultSuggestionTerms($proposalType, $askingPrice, (int) $player['marktwert']);
			if (self::createSuggestion($db, (int) $req['id'], (int) $clubId, 0, 'ai', (int) $player['id'], $proposalType, $askingPrice, (int) $player['match_score'], $terms)) {
				$created++;
				break;
			}
		}
		$q->free();
		return $created;
	}

	public static function createSuggestion(DbConnection $db, $requestId, $suggestingClubId, $suggestingUserId, $source, $playerId, $transferType, $askingPrice, $matchingScore, array $offerTerms = array()) {
		$r = $db->querySelect('*', self::TABLE_REQUEST, "id = %d AND status = 'active'", (int) $requestId, 1);
		$request = $r ? $r->fetch_array() : null;
		if ($r) $r->free();
		if (!$request) {
			return false;
		}
		$playerResult = $db->querySelect('P.verein_id,P.status,V.parent_club_id,V.is_reserve', 'spieler P INNER JOIN verein V ON V.id=P.verein_id', 'P.id = %d', (int) $playerId, 1);
		$currentPlayer = $playerResult ? $playerResult->fetch_array() : null;
		if ($playerResult) $playerResult->free();
		$belongsToSuggestingClub = $currentPlayer && ((int) ($currentPlayer['verein_id'] ?? 0) === (int) $suggestingClubId
			|| ((int) ($currentPlayer['is_reserve'] ?? 0) === 1 && (int) ($currentPlayer['parent_club_id'] ?? 0) === (int) $suggestingClubId));
		if (!$currentPlayer || (string) ($currentPlayer['status'] ?? '0') !== '1'
				|| !$belongsToSuggestingClub
				|| (int) ($currentPlayer['verein_id'] ?? 0) === (int) $request['club_id']) {
			return false;
		}
		if (class_exists('LeagueVisibilityService') && (
				LeagueVisibilityService::isHiddenClub($db, (int) $request['club_id'])
				|| LeagueVisibilityService::isHiddenClub($db, (int) $suggestingClubId)
				|| LeagueVisibilityService::isHiddenPlayer($db, (int) $playerId)
			)) {
			return false;
		}
		$now = getNowAsTimestamp();
		$ttl = max(1, (int) getConfig('transferroom_proposal_ttl_hours', 24));
		$terms = self::normalizeOfferTerms($offerTerms, $transferType, $askingPrice);
		@$db->queryInsert(array(
			'request_id' => (string) (int) $requestId,
			'request_club_id' => (string) (int) $request['club_id'],
			'suggesting_club_id' => (string) (int) $suggestingClubId,
			'suggesting_user_id' => (string) (int) $suggestingUserId,
			'source' => substr((string) $source, 0, 16),
			'player_id' => (string) (int) $playerId,
			'transfer_type' => substr((string) $transferType, 0, 24),
			'asking_price' => (string) max(0, (int) $askingPrice),
			'offer_terms_json' => json_encode($terms, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
			'matching_score' => (string) max(0, min(100, (int) $matchingScore)),
			'status' => 'open',
			'deadline_ts' => (string) ($now + $ttl * 3600),
			'created_at' => (string) $now,
			'updated_at' => (string) $now,
		), self::TABLE_SUGGESTION, array('offer_terms_json'));
		$suggestionId = (int) $db->getLastInsertedId();
		if ($suggestionId < 1) {
			return false;
		}
		if (class_exists('TransferProcessService')) {
			TransferProcessService::record($db, 'transferroom_suggestion', $suggestionId, 'candidate', array(
				'buyer_club_id' => (int) $request['club_id'], 'seller_club_id' => (int) $suggestingClubId,
				'player_id' => (int) $playerId, 'request_id' => (int) $requestId, 'matching_score' => (int) $matchingScore
			), 'proposal_created');
		}
		@$db->connection->query("UPDATE `" . self::TABLE_REQUEST . "` SET suggestions_count = suggestions_count + 1, updated_at = "
			. (int) $now . " WHERE id = " . (int) $requestId);
		self::_addFeed($db, (int) $request['club_id'], (int) $requestId, $suggestionId, 'suggestion',
			self::_clubName($db, $suggestingClubId) . ' bietet ' . self::_playerName($db, $playerId) . ' für '
			. self::_clubName($db, (int) $request['club_id']) . ' an · ' . self::_termsSummary(json_encode($terms), (string) $transferType));
		if ((string) $source === 'ai') {
			self::_logTransferRoomActivity($db, $suggestingClubId, $playerId, 'transferroom_suggestion', 'request=' . (int) $requestId, (int) $askingPrice);
		}
		return true;
	}

	public static function createManagerSuggestion(DbConnection $db, $requestId, $clubId, $userId, $playerId, array $terms) {
		self::ensureSchema($db);
		if (class_exists('LeagueVisibilityService') && LeagueVisibilityService::isHiddenClub($db, (int) $clubId)) {
			throw new Exception('Hintergrundvereine können keine TransferRoom-Vorschläge abgeben.');
		}
		$request = self::_row($db, self::TABLE_REQUEST, (int) $requestId);
		if (!$request || (string) $request['status'] !== 'active' || (int) $request['deadline_ts'] <= getNowAsTimestamp()) {
			throw new Exception('Dieses Transfergesuch ist nicht mehr aktiv.');
		}
		if (class_exists('LeagueVisibilityService') && LeagueVisibilityService::isHiddenClub($db, (int) $request['club_id'])) {
			throw new Exception('Dieses Transfergesuch ist nicht mehr verfügbar.');
		}
		if ((int) $request['club_id'] === (int) $clubId) {
			throw new Exception('Auf ein eigenes Gesuch kann kein Spieler vorgeschlagen werden.');
		}
		$q = @$db->connection->query(
			"SELECT P.id,P.verein_id,P.position_main,P.position_second,P.w_staerke,P.marktwert,P.age,P.transfermarkt,P.unsellable,P.status,P.lending_owner_id"
			. " FROM spieler P INNER JOIN verein V ON V.id=P.verein_id WHERE P.id=" . (int) $playerId
			. " AND (P.verein_id=" . (int) $clubId . " OR (V.parent_club_id=" . (int) $clubId
			. " AND COALESCE(V.is_reserve,0)=1)) LIMIT 1"
		);
		$player = $q ? $q->fetch_array() : null;
		if ($q) $q->free();
		if (!$player || (string) $player['status'] !== '1' || (int) $player['transfermarkt'] === 1 || (int) $player['unsellable'] === 1) {
			throw new Exception('Der Spieler kann nicht vorgeschlagen werden.');
		}
		PlayerLoanTransferGuardService::assertTransferable($db, (int) $playerId);
		if (class_exists('LeagueVisibilityService') && LeagueVisibilityService::isHiddenPlayer($db, (int) $playerId)) {
			throw new Exception('Der Spieler kann nicht vorgeschlagen werden.');
		}
		// Das Suchprofil beeinflusst das Matching, ist aber keine harte Sperre.
		// Manager dürfen bewusst abweichende Spieler vorschlagen.
		$playerClubId = (int) $player['verein_id'];
		$squad = @$db->connection->query("SELECT COUNT(*) AS c FROM spieler WHERE status='1' AND verein_id=" . $playerClubId);
		$squadRow = $squad ? $squad->fetch_array() : null;
		if ($squad) $squad->free();
		if ((int) ($squadRow['c'] ?? 0) <= (int) getConfig('transfermarket_min_teamsize')) {
			throw new Exception('Der Mindestkader darf durch den Transfer nicht unterschritten werden.');
		}
		$type = self::normalizeTransferType((string) ($terms['transfer_type'] ?? $request['transfer_type']));
		$requestType = self::normalizeTransferType((string) $request['transfer_type']);
		if ($requestType !== 'loan_or_buy' && $type !== $requestType) {
			throw new Exception('Die Transferart passt nicht zum Gesuch.');
		}
		$amount = max(0, (int) ($terms['offer_amount'] ?? 0));
		$score = self::matchingScore($player, $request);
		if (!self::createSuggestion($db, $requestId, $playerClubId, $userId, 'manager', $playerId, $type, $amount, $score, $terms)) {
			throw new Exception('Der Vorschlag besteht bereits oder konnte nicht gespeichert werden.');
		}
		return (int) $db->getLastInsertedId();
	}

	public static function acceptSuggestionAsOffer(WebSoccer $websoccer, DbConnection $db, $suggestionId, $buyerClubId, $buyerUserId) {
		self::ensureSchema($db);
		if (class_exists('LeagueVisibilityService') && LeagueVisibilityService::isHiddenClub($db, (int) $buyerClubId)) {
			throw new Exception('TransferRoom-Angebote mit Hintergrundligen sind nicht möglich.');
		}
		$sql = "SELECT S.*,R.status AS request_status,P.verein_id AS current_club_id,P.status AS player_status,"
			. " P.vertrag_gehalt,P.vertrag_spiele,P.unsellable,P.transfermarkt,V.user_id,V.user_id_actual"
			. " FROM `" . self::TABLE_SUGGESTION . "` S"
			. " INNER JOIN `" . self::TABLE_REQUEST . "` R ON R.id=S.request_id"
			. " INNER JOIN spieler P ON P.id=S.player_id"
			. " INNER JOIN verein V ON V.id=P.verein_id"
			. " INNER JOIN liga L ON L.id=V.liga_id"
			. " WHERE S.id=" . (int) $suggestionId . " AND S.request_club_id=" . (int) $buyerClubId
			. " AND COALESCE(L.visibility_mode,'active')<>'disabled' AND COALESCE(L.public_transfer_access,1)=1 LIMIT 1 FOR UPDATE";
		@$db->connection->begin_transaction();
		try {
			$q = @$db->connection->query($sql);
			$row = $q ? $q->fetch_array() : null;
			if ($q) $q->free();
			if (!$row || !in_array((string) $row['status'], array('open', 'interested'), true)
					|| (int) $row['deadline_ts'] <= getNowAsTimestamp() || (string) $row['request_status'] === 'closed') {
				throw new Exception('Der Vorschlag ist nicht mehr verfügbar.');
			}
			if ((int) $row['current_club_id'] !== (int) $row['suggesting_club_id'] || (string) $row['player_status'] !== '1') {
				throw new Exception('Der Spieler gehört nicht mehr zum anbietenden Verein.');
			}
			if ((int) $row['unsellable'] === 1 || (int) $row['transfermarkt'] === 1) {
				throw new Exception('Der Spieler ist aktuell nicht direkt transferierbar.');
			}
			$boundary = getNowAsTimestamp() - 86400 * max(0, (int) getConfig('transferoffers_transfer_stop_days'));
			if ((int) getConfig('transferoffers_transfer_stop_days') > 0) {
				$stop = $db->querySelect('id', 'transfer', 'spieler_id = %d AND datum > %d',
					array((int) $row['player_id'], $boundary), 1);
				$stopped = $stop ? $stop->fetch_array() : null;
				if ($stop) $stop->free();
				if ($stopped) throw new Exception('Für den Spieler gilt noch eine Wechselsperre.');
			}
			$existing = $db->querySelect('id', 'transfer_offer',
				'sender_club_id = %d AND player_id = %d AND rejected_date = 0',
				array((int) $buyerClubId, (int) $row['player_id']), 1);
			$existingRow = $existing ? $existing->fetch_array() : null;
			if ($existing) $existing->free();
			if ($existingRow) {
				self::markSuggestionOfferCreated($db, $suggestionId, $buyerClubId, (int) $existingRow['id']);
				if (class_exists('TransferNegotiationService')) {
					TransferNegotiationService::acceptClub($websoccer, $db, (int) $existingRow['id'], 0);
				}
				@$db->connection->commit();
				return (int) $existingRow['id'];
			}
			$terms = json_decode((string) ($row['offer_terms_json'] ?? ''), true);
			if (!is_array($terms)) $terms = array();
			$terms = self::normalizeOfferTerms($terms, (string) $row['transfer_type'], (int) $row['asking_price']);
			$terms['contract_salary'] = max((int) $terms['contract_salary'], (int) ceil((int) $row['vertrag_gehalt'] * 1.1));
			$amount = (int) $terms['offer_amount'];
			if ((int) $terms['loan_enabled'] !== 1 && $amount < 1) {
				throw new Exception('Ein Kaufvorschlag benötigt eine Ablösesumme.');
			}
			$team = TeamsDataService::getTeamSummaryById($websoccer, $db, $buyerClubId);
			$immediate = (int) ceil($amount / max(1, (int) $terms['installment_seasons'])) + ((int) $terms['loan_enabled'] ? (int) $terms['loan_fee'] : 0);
			$openSum = $db->querySelect('COALESCE(SUM(offer_amount),0) AS amount', 'transfer_offer',
				'rejected_date = 0 AND sender_user_id = %d AND sender_club_id = %d', array((int) $buyerUserId, (int) $buyerClubId), 1);
			$openRow = $openSum ? $openSum->fetch_array() : null;
			if ($openSum) $openSum->free();
			if ((int) ($team['team_budget'] ?? 0) < $immediate + (int) ($openRow['amount'] ?? 0)) {
				throw new Exception('Das Transferbudget reicht für diese Konditionen nicht aus.');
			}
			TeamsDataService::validateWhetherTeamHasEnoughBudgetForSalaryBid(
				$websoccer, $db, I18n::getInstance(getConfig('supported_languages')), $buyerClubId, (int) $terms['contract_salary']
			);
			$sellerUserId = (int) ($row['user_id_actual'] ?: $row['user_id']);
			if ($sellerUserId > 0 && TransfermarketDataService::getTransactionsBetweenUsers(
					$websoccer, $db, $sellerUserId, (int) $buyerUserId) >= (int) getConfig('transfermarket_max_transactions_between_users')) {
				throw new Exception('Zwischen diesen Managern sind bereits zu viele Transfers erfolgt.');
			}
			$offerId = (int) DirectTransfersDataService::createTransferOffer(
				$websoccer, $db, (int) $row['player_id'], (int) $buyerUserId, (int) $buyerClubId,
				$sellerUserId, (int) $row['suggesting_club_id'], $amount,
				(string) $terms['comment'], null, null, $terms
			);
			if ($offerId < 1 || !self::markSuggestionOfferCreated($db, $suggestionId, $buyerClubId, $offerId)) {
				throw new Exception('Das offizielle Transferangebot konnte nicht erstellt werden.');
			}
			if (class_exists('TransferNegotiationService')) {
				TransferNegotiationService::acceptClub($websoccer, $db, $offerId, 0);
				TransferNegotiationService::addMessage($db, $offerId, TransferNegotiationService::PHASE_CLUB, 'system',
					"Schön, dass Sie den TransferRoom-Vorschlag angenommen haben.\n\nDie vorgeschlagenen Konditionen wurden 1:1 als offizielles Transferangebot übernommen.",
					'transferroom_suggestion_accepted',
					array('suggestion_id' => (int) $suggestionId, 'request_id' => (int) $row['request_id'])
				);
				if (class_exists('AiTransferNegotiationService')) {
					AiTransferNegotiationService::settleAiBuyerOffer($websoccer, $db, $offerId);
				}
			}
			@$db->connection->commit();
			return $offerId;
		} catch (Throwable $e) {
			@$db->connection->rollback();
			throw $e;
		}
	}

	public static function normalizeTransferType($type) {
		return in_array($type, array('buy', 'loan', 'loan_or_buy', 'loan_with_option'), true) ? $type : 'buy';
	}

	public static function normalizeOfferTerms(array $data, $transferType, $askingPrice) {
		$type = self::normalizeTransferType((string) $transferType);
		$isLoan = in_array($type, array('loan', 'loan_with_option'), true);
		$money = function($key, $default = 0) use ($data) {
			return max(0, (int) ($data[$key] ?? $default));
		};
		$defaultOfferAmount = $isLoan ? 0 : max(0, (int) $askingPrice);
		$defaultLoanFee = $isLoan ? max(0, (int) ($data['loan_fee'] ?? 0)) : 0;
		$terms = array(
			'transfer_type' => $type,
			'offer_amount' => $money('offer_amount', $defaultOfferAmount),
			'comment' => substr(trim((string) ($data['comment'] ?? 'TransferRoom-Vorschlag angenommen')), 0, 500),
			'contract_matches' => max(1, min(6, (int) ($data['contract_matches'] ?? getConfig('transferoffers_contract_matches', 3)))),
			'contract_salary' => $money('contract_salary', 1000),
			'contract_goal_bonus' => $money('contract_goal_bonus'),
			'contract_appearance_bonus' => $money('contract_appearance_bonus'),
			'contract_assist_bonus' => $money('contract_assist_bonus'),
			'contract_clean_sheet_bonus' => $money('contract_clean_sheet_bonus'),
			'contract_title_bonus' => $money('contract_title_bonus'),
			'contract_release_clause' => $money('contract_release_clause'),
			'resale_bonus_pct' => max(0, min(100, (int) ($data['resale_bonus_pct'] ?? 0))),
			'performance_metric' => substr((string) ($data['performance_metric'] ?? ''), 0, 16),
			'performance_target' => $money('performance_target'),
			'performance_bonus_amount' => $money('performance_bonus_amount'),
			'installment_seasons' => max(1, min(5, (int) ($data['installment_seasons'] ?? 1))),
			'loan_enabled' => $isLoan ? '1' : '0',
			'loan_seasons' => $isLoan ? max(1, min(2, (int) ($data['loan_seasons'] ?? 1))) : 0,
			'loan_fee' => $isLoan ? $money('loan_fee', $defaultLoanFee) : 0,
			'loan_salary_share_pct' => $isLoan ? max(0, min(100, (int) ($data['loan_salary_share_pct'] ?? 100))) : 0,
			'loan_min_play_pct' => $isLoan ? max(0, min(100, (int) ($data['loan_min_play_pct'] ?? 0))) : 0,
			'loan_buy_option_price' => ($type === 'loan_with_option') ? $money('loan_buy_option_price') : 0,
			'loan_buy_option_installment_seasons' => max(1, min(5, (int) ($data['loan_buy_option_installment_seasons'] ?? 1))),
			'loan_buy_obligation' => !empty($data['loan_buy_obligation']) ? '1' : '0',
			'loan_buy_obligation_price' => $money('loan_buy_obligation_price'),
			'loan_buy_obligation_installment_seasons' => max(1, min(5, (int) ($data['loan_buy_obligation_installment_seasons'] ?? 1)))
		);
		if ($terms['contract_salary'] < 1) $terms['contract_salary'] = 1000;
		return $terms;
	}

	public static function listSuggestionCandidates(DbConnection $db, $clubId) {
		if (class_exists('LeagueVisibilityService') && LeagueVisibilityService::isHiddenClub($db, (int) $clubId)) {
			return array();
		}
		$out = array();
		$youthMinAge = (int) getConfig('youth_contract_offer_min_age');
		if ($youthMinAge < 14 || $youthMinAge > 19) $youthMinAge = 16;
		$q = @$db->connection->query("SELECT P.id,P.vorname,P.nachname,P.kunstname,P.position_main,P.position_second,P.w_staerke,P.marktwert,P.age,P.verein_id,"
			. " CASE WHEN P.verein_id=" . (int) $clubId . " THEN 'Profis' ELSE 'Reserve' END AS squad_group"
			. " FROM spieler P INNER JOIN verein V ON V.id=P.verein_id"
			. " WHERE (P.verein_id=" . (int) $clubId . " OR (V.parent_club_id=" . (int) $clubId
			. " AND COALESCE(V.is_reserve,0)=1))"
			. " AND P.status='1' AND P.transfermarkt!='1' AND P.unsellable!='1' AND COALESCE(P.lending_owner_id,0)=0"
			. " ORDER BY FIELD(squad_group,'Profis','Reserve'),P.position_main,P.w_staerke DESC,P.nachname ASC");
		while ($q && ($row = $q->fetch_array())) {
			$name = trim((string) $row['kunstname']);
			if ($name === '') $name = trim((string) $row['vorname'] . ' ' . (string) $row['nachname']);
			$out[] = array('id' => (int) $row['id'], 'name' => $name, 'position' => (string) $row['position_main'],
				'secondary' => (string) $row['position_second'], 'strength' => (int) $row['w_staerke'],
				'age' => (int) ($row['age'] ?? 0),
				'group' => (string) ($row['squad_group'] ?? 'Profis'),
				'marketvalue' => self::_money((int) $row['marktwert']));
		}
		if ($q) $q->free();
		$yq = @$db->connection->query("SELECT id,firstname,lastname,position_main,position_second,strength,marktwert,age FROM youthplayer WHERE team_id=" . (int) $clubId . " AND age>=" . (int) $youthMinAge . " ORDER BY position_main,strength DESC,lastname ASC");
		while ($yq && ($row = $yq->fetch_array())) {
			$name = trim((string) ($row['firstname'] ?? '') . ' ' . (string) ($row['lastname'] ?? ''));
			$out[] = array('id' => 'y' . (int) $row['id'], 'name' => $name, 'position' => (string) $row['position_main'], 'secondary' => (string) ($row['position_second'] ?? ''), 'strength' => (int) $row['strength'], 'age' => (int) $row['age'], 'group' => 'U19', 'marketvalue' => self::_money((int) ($row['marktwert'] ?? 0)), 'disabled' => true);
		}
		if ($yq) $yq->free();
		return $out;
	}

	private static function _row(DbConnection $db, $table, $id) {
		$r = $db->querySelect('*', $table, 'id = %d', (int) $id, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) $r->free();
		return $row;
	}

	public static function reviewIncomingAiSuggestions(DbConnection $db, $clubId, array $profile, array $team, array $needs) {
		$out = array('interested' => 0, 'rejected' => 0);
		$now = getNowAsTimestamp();
		$minAgeTs = $now - AiTransferConfigService::transferRoomAiReviewMinAgeHours() * 3600;
		$sql = "SELECT S.*, R.position_group, R.priority_score, R.budget_max, R.strength_min, R.strength_max,"
			. " R.age_min, R.age_max, R.position_codes, P.w_staerke, P.marktwert, P.age, P.position_main, P.position_second"
			. " FROM `" . self::TABLE_SUGGESTION . "` AS S"
			. " INNER JOIN `" . self::TABLE_REQUEST . "` AS R ON R.id = S.request_id AND R.source = 'ai' AND R.status = 'active'"
			. " INNER JOIN spieler AS P ON P.id = S.player_id"
			. " INNER JOIN verein AS V ON V.id = P.verein_id"
			. " INNER JOIN liga AS L ON L.id = V.liga_id"
			. " WHERE S.request_club_id = " . (int) $clubId . " AND S.status = 'open'"
			. " AND COALESCE(L.visibility_mode,'active') <> 'disabled' AND COALESCE(L.public_transfer_access,1) = 1"
			. " AND S.deadline_ts > " . (int) $now . " AND S.created_at <= " . (int) $minAgeTs
			. " ORDER BY S.request_id ASC, S.matching_score DESC, S.created_at ASC";
		$q = @$db->connection->query($sql);
		if (!$q) {
			return $out;
		}
		$groups = array();
		while ($row = $q->fetch_array()) {
			$row['review_score'] = self::_incomingSuggestionValue($row, $profile, $team);
			$rid = (int) ($row['request_id'] ?? 0);
			if (!isset($groups[$rid])) {
				$groups[$rid] = array();
			}
			$groups[$rid][] = $row;
		}
		$q->free();
		foreach ($groups as $requestId => $rows) {
			usort($rows, function($a, $b) {
				return (int) ($b['review_score'] ?? 0) - (int) ($a['review_score'] ?? 0);
			});
			$interestSlots = 0;
			foreach ($rows as $idx => $row) {
				$score = (int) ($row['review_score'] ?? 0);
				$suggestionId = (int) ($row['id'] ?? 0);
				if ($suggestionId < 1) {
					continue;
				}
				if ($score >= 85 || ($score >= 70 && $interestSlots < 1)) {
					if ($interestSlots < 2 && self::_setSuggestionStatus($db, $suggestionId, $clubId, 'interested')) {
						$interestSlots++;
						$out['interested']++;
						self::_addFeed($db, $clubId, (int) $requestId, $suggestionId, 'interested', self::_clubName($db, $clubId) . ' zeigt Interesse an einem Vorschlag');
					}
				} elseif ($score < 55 || $idx > 7) {
					if (self::_setSuggestionStatus($db, $suggestionId, $clubId, 'rejected')) {
						$out['rejected']++;
					}
				}
			}
		}
		return $out;
	}

	public static function markSuggestionInterested(DbConnection $db, $suggestionId, $clubId) {
		return self::_updateSuggestionStatus($db, $suggestionId, $clubId, 'interested');
	}

	public static function rejectSuggestion(DbConnection $db, $suggestionId, $clubId) {
		return self::_updateSuggestionStatus($db, $suggestionId, $clubId, 'rejected');
	}

	public static function markSuggestionOfferCreated(DbConnection $db, $suggestionId, $clubId, $offerId) {
		$now = getNowAsTimestamp();
		$q = @$db->connection->query(
			"SELECT request_id,suggesting_club_id,player_id,transfer_type,offer_terms_json,status FROM `" . self::TABLE_SUGGESTION . "` WHERE id = " . (int) $suggestionId
			. " AND request_club_id = " . (int) $clubId . " LIMIT 1"
		);
		$row = $q ? $q->fetch_array() : null;
		if ($q) {
			$q->free();
		}
		if (!$row) {
			return false;
		}
		@$db->connection->query(
			"UPDATE `" . self::TABLE_SUGGESTION . "` SET status='offer_created',updated_at=" . (int) $now
			. " WHERE id=" . (int) $suggestionId . " AND request_club_id=" . (int) $clubId
			. " AND status IN ('open','interested')"
		);
		if ((int) @$db->connection->affected_rows < 1 && (string) ($row['status'] ?? '') !== 'offer_created') {
			return false;
		}
		@$db->connection->query(
			"INSERT INTO `transferroom_interests`"
			. " (request_id,suggestion_id,request_club_id,suggesting_club_id,player_id,status,offer_id,created_at,updated_at) VALUES ("
			. (int) ($row['request_id'] ?? 0) . "," . (int) $suggestionId . "," . (int) $clubId . ","
			. (int) ($row['suggesting_club_id'] ?? 0) . "," . (int) ($row['player_id'] ?? 0) . ",'offer_created',"
			. (int) $offerId . "," . (int) $now . "," . (int) $now . ")"
			. " ON DUPLICATE KEY UPDATE status='offer_created',offer_id=VALUES(offer_id),updated_at=VALUES(updated_at)"
		);
		@$db->connection->query(
			"UPDATE `" . self::TABLE_REQUEST . "` SET status='negotiating',updated_at=" . (int) $now
			. " WHERE id=" . (int) $row['request_id'] . " AND club_id=" . (int) $clubId
		);
		if ((string) ($row['status'] ?? '') !== 'offer_created') {
			self::_addFeed($db, (int) $clubId, (int) $row['request_id'], (int) $suggestionId, 'offer_created',
				self::_clubName($db, (int) $clubId) . ' nimmt ' . self::_playerName($db, (int) $row['player_id'])
				. ' von ' . self::_clubName($db, (int) $row['suggesting_club_id']) . ' als offizielles Angebot an · '
				. self::_termsSummary((string) ($row['offer_terms_json'] ?? ''), (string) ($row['transfer_type'] ?? 'buy')));
		}
		if (class_exists('TransferProcessService')) {
			TransferProcessService::record($db, 'transferroom_suggestion', (int) $suggestionId, 'negotiation',
				array('buyer_club_id' => (int) $clubId, 'offer_id' => (int) $offerId), 'official_offer_created');
		}
		return true;
	}

	private static function _updateSuggestionStatus(DbConnection $db, $suggestionId, $clubId, $status) {
		return self::_setSuggestionStatus($db, $suggestionId, $clubId, $status);
	}

	private static function _setSuggestionStatus(DbConnection $db, $suggestionId, $clubId, $status) {
		$now = getNowAsTimestamp();
		$q = @$db->connection->query(
			"SELECT request_id,request_club_id,suggesting_club_id,player_id FROM `" . self::TABLE_SUGGESTION . "`"
			. " WHERE id = " . (int) $suggestionId . " AND request_club_id = " . (int) $clubId . " LIMIT 1"
		);
		$suggestion = $q ? $q->fetch_array() : null;
		if ($q) {
			$q->free();
		}
		$db->queryUpdate(array('status' => $status, 'updated_at' => (string) $now), self::TABLE_SUGGESTION,
			"id = %d AND request_club_id = %d AND status = 'open' AND deadline_ts > %d",
			array((int) $suggestionId, (int) $clubId, (int) $now));
		$changed = ((int) @$db->connection->affected_rows > 0);
		if ($changed && $suggestion) {
			if ($status === 'interested') {
				@$db->connection->query(
					"INSERT INTO `transferroom_interests`"
					. " (request_id,suggestion_id,request_club_id,suggesting_club_id,player_id,status,offer_id,created_at,updated_at) VALUES ("
					. (int) $suggestion['request_id'] . "," . (int) $suggestionId . "," . (int) $suggestion['request_club_id'] . ","
					. (int) $suggestion['suggesting_club_id'] . "," . (int) $suggestion['player_id'] . ",'interested',0,"
					. (int) $now . "," . (int) $now . ")"
					. " ON DUPLICATE KEY UPDATE status='interested',updated_at=VALUES(updated_at)"
				);
			}
			$context = json_encode(array('status' => $status));
			$db->queryInsert(array(
				'club_id' => (string) (int) $clubId,
				'request_id' => (string) (int) $suggestion['request_id'],
				'suggestion_id' => (string) (int) $suggestionId,
				'player_id' => (string) (int) $suggestion['player_id'],
				'action_type' => 'suggestion_' . substr((string) $status, 0, 20),
				'context_data' => $context === false ? '{}' : $context,
				'created_at' => (string) $now,
			), 'transferroom_activity');
			if (class_exists('TransferProcessService')) {
				TransferProcessService::record($db, 'transferroom_suggestion', (int) $suggestionId,
					$status === 'rejected' ? 'cancelled' : 'review',
					array('buyer_club_id' => (int) $clubId, 'seller_club_id' => (int) $suggestion['suggesting_club_id'],
						'player_id' => (int) $suggestion['player_id']), 'suggestion_' . $status);
			}
		}
		return $changed;
	}

	public static function listOpenRequests(DbConnection $db, $clubId, $limit = 20) {
		self::ensureSchema($db);
		if (class_exists('LeagueVisibilityService') && LeagueVisibilityService::isHiddenClub($db, (int) $clubId)) {
			return array();
		}
		$now = getNowAsTimestamp();
		$limit = max(1, min(10, (int) $limit));
		$sql = "SELECT R.*, V.name AS club_name FROM `" . self::TABLE_REQUEST . "` AS R"
			. " INNER JOIN verein AS V ON V.id = R.club_id"
			. " INNER JOIN liga AS L ON L.id = V.liga_id"
			. " WHERE R.status = 'active' AND R.club_id != " . (int) $clubId . " AND R.deadline_ts > " . (int) $now
			. " AND COALESCE(L.visibility_mode,'active') <> 'disabled' AND COALESCE(L.public_transfer_access,1) = 1"
			. " ORDER BY R.priority_score DESC, R.created_at DESC LIMIT " . (int) $limit;
		return self::_requestRows($db, $sql);
	}

	public static function listOwnRequests(DbConnection $db, $clubId, $limit = 20) {
		self::ensureSchema($db);
		if (class_exists('LeagueVisibilityService') && LeagueVisibilityService::isHiddenClub($db, (int) $clubId)) {
			return array();
		}
		$since = getNowAsTimestamp() - 14 * 86400;
		$limit = max(1, min(10, (int) $limit));
		$sql = "SELECT R.*, V.name AS club_name FROM `" . self::TABLE_REQUEST . "` AS R"
			. " INNER JOIN verein AS V ON V.id = R.club_id"
			. " WHERE R.club_id = " . (int) $clubId
			. " AND R.created_at >= " . (int) $since
			. " ORDER BY FIELD(R.status,'active','suggestions','negotiating','offer_sent','expired','closed'), R.updated_at DESC LIMIT " . (int) $limit;
		return self::_requestRows($db, $sql);
	}

	public static function listIncomingSuggestions(DbConnection $db, $clubId, $limit = 20) {
		self::ensureSchema($db);
		self::_expireStaleSuggestions($db, (int) $clubId);
		if (class_exists('LeagueVisibilityService') && LeagueVisibilityService::isHiddenClub($db, (int) $clubId)) {
			return array();
		}
		$since = getNowAsTimestamp() - 14 * 86400;
		$limit = max(1, min(10, (int) $limit));
		$sql = "SELECT S.*,R.position_label AS request_label, P.vorname, P.nachname, P.kunstname, P.position_main, P.position_second, P.w_staerke, P.marktwert,"
			. " V.name AS club_name,V.bild AS club_logo FROM `" . self::TABLE_SUGGESTION . "` AS S"
			. " INNER JOIN `" . self::TABLE_REQUEST . "` AS R ON R.id = S.request_id"
			. " INNER JOIN spieler AS P ON P.id = S.player_id"
			. " INNER JOIN verein AS V ON V.id = S.suggesting_club_id"
			. " INNER JOIN liga AS L ON L.id = V.liga_id"
			. " WHERE S.request_club_id = " . (int) $clubId
			. " AND COALESCE(L.visibility_mode,'active') <> 'disabled' AND COALESCE(L.public_transfer_access,1) = 1"
			. " AND S.created_at >= " . (int) $since
			. " ORDER BY FIELD(S.status,'open','interested','offer_created','rejected','expired'), S.created_at DESC LIMIT " . (int) $limit;
		return self::_suggestionRows($db, $sql);
	}

	public static function listOwnSuggestions(DbConnection $db, $clubId, $limit = 20) {
		self::ensureSchema($db);
		self::_expireStaleSuggestions($db, 0, (int) $clubId);
		if (class_exists('LeagueVisibilityService') && LeagueVisibilityService::isHiddenClub($db, (int) $clubId)) {
			return array();
		}
		$since = getNowAsTimestamp() - 14 * 86400;
		$limit = max(1, min(10, (int) $limit));
		$sql = "SELECT S.*,R.position_label AS request_label, P.vorname, P.nachname, P.kunstname, P.position_main, P.position_second, P.w_staerke, P.marktwert,"
			. " V.name AS club_name,V.bild AS club_logo FROM `" . self::TABLE_SUGGESTION . "` AS S"
			. " INNER JOIN `" . self::TABLE_REQUEST . "` AS R ON R.id = S.request_id"
			. " INNER JOIN spieler AS P ON P.id = S.player_id"
			. " INNER JOIN verein AS V ON V.id = S.request_club_id"
			. " WHERE S.suggesting_club_id = " . (int) $clubId
			. " AND S.created_at >= " . (int) $since
			. " ORDER BY S.created_at DESC LIMIT " . (int) $limit;
		return self::_suggestionRows($db, $sql);
	}

	private static function _expireStaleSuggestions(DbConnection $db, $requestClubId = 0, $suggestingClubId = 0) {
		$where = "S.status IN ('open','interested') AND (P.id IS NULL OR P.status<>'1' OR (P.verein_id<>S.suggesting_club_id AND NOT (COALESCE(V.is_reserve,0)=1 AND V.parent_club_id=S.suggesting_club_id)) OR P.verein_id=S.request_club_id)";
		if ($requestClubId > 0) $where .= ' AND S.request_club_id=' . (int) $requestClubId;
		if ($suggestingClubId > 0) $where .= ' AND S.suggesting_club_id=' . (int) $suggestingClubId;
		@$db->connection->query("UPDATE `" . self::TABLE_SUGGESTION . "` S LEFT JOIN spieler P ON P.id=S.player_id LEFT JOIN verein V ON V.id=P.verein_id SET S.status='expired',S.updated_at=" . (int) getNowAsTimestamp() . ' WHERE ' . $where);
	}

	public static function listFeed(DbConnection $db, $limit = 12) {
		self::ensureSchema($db);
		$out = array();
		$since = getNowAsTimestamp() - 14 * 86400;
		$limit = max(1, min(10, (int) $limit));
		$q = @$db->connection->query(
			"SELECT F.*,S.player_id,S.suggesting_club_id,S.request_club_id,S.transfer_type,S.offer_terms_json,S.asking_price,"
			. " P.vorname,P.nachname,P.kunstname,VC.name AS suggesting_club_name,VR.name AS request_club_name"
			. " FROM `" . self::TABLE_FEED . "` F"
			. " LEFT JOIN `" . self::TABLE_SUGGESTION . "` S ON S.id=F.suggestion_id"
			. " LEFT JOIN spieler P ON P.id=S.player_id"
			. " LEFT JOIN verein VC ON VC.id=S.suggesting_club_id"
			. " LEFT JOIN verein VR ON VR.id=S.request_club_id"
			. " LEFT JOIN liga LVC ON LVC.id=VC.liga_id"
			. " LEFT JOIN liga LVR ON LVR.id=VR.liga_id"
			. " WHERE F.created_at >= " . (int) $since
			. " AND (VC.id IS NULL OR (COALESCE(LVC.visibility_mode,'active')<>'disabled' AND COALESCE(LVC.public_transfer_access,1)=1))"
			. " AND (VR.id IS NULL OR (COALESCE(LVR.visibility_mode,'active')<>'disabled' AND COALESCE(LVR.public_transfer_access,1)=1))"
			. " ORDER BY F.created_at DESC LIMIT " . (int) $limit
		);
		if ($q) {
			while ($row = $q->fetch_array()) {
				$kind = (string) ($row['kind'] ?? '');
				$text = self::_feedText($row);
				$out[] = array(
					'kind' => self::_feedKindLabel($kind),
					'text' => $text,
					'time' => self::_relativeTime((int) ($row['created_at'] ?? 0)),
					'crest' => self::_initial((string) ($row['suggesting_club_name'] ?: $row['request_club_name'] ?: 'TR')),
				);
			}
			$q->free();
		}
		return $out;
	}

	public static function listRequestSuggestionDetails(DbConnection $db, array $requestIds) {
		self::ensureSchema($db);
		$ids = array();
		foreach ($requestIds as $id) {
			$id = (int) $id;
			if ($id > 0) {
				$ids[$id] = $id;
			}
		}
		$out = array();
		foreach ($ids as $id) {
			$out[$id] = array();
		}
		if (!count($ids)) {
			return $out;
		}
		$since = getNowAsTimestamp() - 14 * 86400;
		$sql = "SELECT S.*,I.offer_id,P.vorname,P.nachname,P.kunstname,P.position_main,P.w_staerke,P.marktwert,"
			. " VC.name AS suggesting_club_name,VR.name AS request_club_name"
			. " FROM `" . self::TABLE_SUGGESTION . "` S"
			. " INNER JOIN spieler P ON P.id=S.player_id"
			. " INNER JOIN verein VC ON VC.id=S.suggesting_club_id"
			. " INNER JOIN verein VR ON VR.id=S.request_club_id"
			. " LEFT JOIN transferroom_interests I ON I.suggestion_id=S.id"
			. " WHERE S.request_id IN (" . implode(',', $ids) . ")"
			. " AND S.created_at >= " . (int) $since
			. " ORDER BY FIELD(S.status,'offer_created','interested','open','rejected','expired'), S.matching_score DESC, S.created_at DESC";
		$q = @$db->connection->query($sql);
		if ($q) {
			while ($row = $q->fetch_array()) {
				$requestId = (int) ($row['request_id'] ?? 0);
				if (!isset($out[$requestId])) {
					$out[$requestId] = array();
				}
				$name = self::_rowPlayerName($row);
				$out[$requestId][] = array(
					'id' => (int) ($row['id'] ?? 0),
					'player_id' => (int) ($row['player_id'] ?? 0),
					'player' => $name,
					'suggesting_club' => (string) ($row['suggesting_club_name'] ?? ''),
					'request_club' => (string) ($row['request_club_name'] ?? ''),
					'position' => (string) ($row['position_main'] ?? ''),
					'strength' => (int) ($row['w_staerke'] ?? 0),
					'marketvalue' => self::_money((int) ($row['marktwert'] ?? 0)),
					'type' => self::_transferTypeLabel((string) ($row['transfer_type'] ?? 'buy')),
					'terms' => self::_termsSummary((string) ($row['offer_terms_json'] ?? ''), (string) ($row['transfer_type'] ?? 'buy')),
					'match' => (int) ($row['matching_score'] ?? 0),
					'status' => self::_statusLabel((string) ($row['status'] ?? 'open')),
					'accepted' => ((string) ($row['status'] ?? '') === 'offer_created'),
					'offer_id' => (int) ($row['offer_id'] ?? 0),
					'created' => self::_relativeTime((int) ($row['created_at'] ?? 0)),
				);
			}
			$q->free();
		}
		return $out;
	}

	public static function closeManagerRequest(DbConnection $db, $requestId, $clubId) {
		self::ensureSchema($db);
		$now = getNowAsTimestamp();
		$request = self::_row($db, self::TABLE_REQUEST, (int) $requestId);
		if (!$request || (int) ($request['club_id'] ?? 0) !== (int) $clubId || (string) ($request['status'] ?? '') !== 'active') {
			return false;
		}
		$db->queryUpdate(array('status' => 'closed', 'updated_at' => (string) $now), self::TABLE_REQUEST,
			"id = %d AND club_id = %d AND status = 'active'", array((int) $requestId, (int) $clubId));
		if ((int) @$db->connection->affected_rows < 1) {
			return false;
		}
		@$db->connection->query("UPDATE `" . self::TABLE_SUGGESTION . "` SET status='expired',updated_at=" . (int) $now
			. " WHERE request_id=" . (int) $requestId . " AND status='open'");
		self::_addFeed($db, (int) $clubId, (int) $requestId, 0, 'request_closed',
			self::_clubName($db, (int) $clubId) . ' beendet das Gesuch nach ' . (string) ($request['position_label'] ?? 'Spieler'));
		return true;
	}

	public static function getMatchingAnalysis(DbConnection $db, $clubId) {
		self::ensureSchema($db);
		$minSquad = (int) getConfig('transfermarket_min_teamsize');
		if ($minSquad < 1 && class_exists('AiTransferConfigService')) {
			$minSquad = (int) AiTransferConfigService::minSquadSize();
		}
		$q = @$db->connection->query("SELECT COUNT(*) AS total,"
			. " SUM(CASE WHEN transfermarkt!='1' AND unsellable!='1' THEN 1 ELSE 0 END) AS sellable,"
			. " AVG(CASE WHEN transfermarkt!='1' AND unsellable!='1' THEN w_staerke ELSE NULL END) AS avg_strength,"
			. " AVG(CASE WHEN transfermarkt!='1' AND unsellable!='1' THEN age ELSE NULL END) AS avg_age"
			. " FROM spieler WHERE verein_id=" . (int) $clubId . " AND status='1'");
		$row = $q ? $q->fetch_array() : array();
		if ($q) $q->free();
		$total = (int) ($row['total'] ?? 0);
		$sellable = (int) ($row['sellable'] ?? 0);
		$avgStrength = (float) ($row['avg_strength'] ?? 0);
		$avgAge = (float) ($row['avg_age'] ?? 0);
		$openRequests = 0;
		$matchingRequests = 0;
		$requestQuery = @$db->connection->query("SELECT id,position_codes,strength_min,strength_max,age_min,age_max,budget_max FROM `" . self::TABLE_REQUEST . "` WHERE status='active' AND club_id!=" . (int) $clubId . " AND deadline_ts>" . (int) getNowAsTimestamp());
		if ($requestQuery) {
			while ($request = $requestQuery->fetch_array()) {
				$openRequests++;
				if (self::_bestSuggestionCandidate($db, $clubId, $request, array('personality' => 'availability_check', 'philosophy' => 'budget'))) {
					$matchingRequests++;
				}
			}
			$requestQuery->free();
		}
		$coverage = $openRequests > 0 ? (int) round(($matchingRequests / max(1, $openRequests)) * 100) : 0;
		$availability = $total <= $minSquad ? 0 : min(100, (int) round((($sellable - $minSquad) / max(1, $total)) * 100));
		return array(
			array('label' => 'Kadergröße', 'stars' => self::_stars($total > $minSquad ? min(100, (int) round(($total / max(1, $minSquad + 8)) * 100)) : 0), 'note' => $total . ' Spieler'),
			array('label' => 'Anbietbare Spieler', 'stars' => self::_stars($availability), 'note' => max(0, $sellable - $minSquad) . ' frei'),
			array('label' => 'Passende Gesuche', 'stars' => self::_stars($coverage), 'note' => $matchingRequests . ' / ' . $openRequests),
			array('label' => 'Stärkeprofil', 'stars' => self::_stars((int) round($avgStrength)), 'note' => $avgStrength > 0 ? number_format($avgStrength, 1, ',', '.') : '–'),
			array('label' => 'Altersprofil', 'stars' => self::_stars($avgAge > 0 ? max(0, 100 - abs($avgAge - 25) * 8) : 0), 'note' => $avgAge > 0 ? number_format($avgAge, 1, ',', '.') . ' Jahre' : '–'),
		);
	}

	private static function _requestRows(DbConnection $db, $sql) {
		$out = array();
		$q = @$db->connection->query($sql);
		if ($q) {
			while ($row = $q->fetch_array()) {
				$out[] = array(
					'id' => (int) $row['id'],
					'club' => (string) ($row['club_name'] ?? ''),
					'crest' => self::_initial((string) ($row['club_name'] ?? 'TR')),
					'need' => (string) ($row['position_label'] ?? ''),
					'position' => (string) ($row['position_label'] ?? ''),
					'type' => self::_transferTypeLabel((string) ($row['transfer_type'] ?? 'buy')),
					'transfer_type' => (string) ($row['transfer_type'] ?? 'buy'),
					'position_codes' => (string) ($row['position_codes'] ?? ''),
					'strength_min' => (int) ($row['strength_min'] ?? 0),
					'strength_max' => (int) ($row['strength_max'] ?? 0),
					'age_min' => (int) ($row['age_min'] ?? 0),
					'age_max' => (int) ($row['age_max'] ?? 0),
					'age' => self::_rangeLabel((int)$row['age_min'], (int)$row['age_max'], 'Jahre'),
					'strength' => self::_rangeLabel((int)$row['strength_min'], (int)$row['strength_max'], 'Stärke'),
					'budget' => self::_money((int) $row['budget_max']),
					'deadline' => self::_deadline((int) $row['deadline_ts']),
					'deadline_at' => self::_dateTimeLabel((int) $row['deadline_ts']),
					'status' => self::_requestStatusLabel((string) ($row['status'] ?? 'active')),
					'raw_status' => (string) ($row['status'] ?? ''),
					'suggestions' => (int) ($row['suggestions_count'] ?? 0),
					'title' => (string) ($row['position_label'] ?? ''),
				);
			}
			$q->free();
		}
		return $out;
	}

	private static function _suggestionRows(DbConnection $db, $sql) {
		$out = array();
		$q = @$db->connection->query($sql);
		if ($q) {
			while ($row = $q->fetch_array()) {
				$name = trim((string) ($row['kunstname'] ?? ''));
				if ($name === '') {
					$name = trim((string) ($row['vorname'] ?? '') . ' ' . (string) ($row['nachname'] ?? ''));
				}
				$out[] = array(
					'id' => (int) $row['id'],
					'player_id' => (int) $row['player_id'],
					'name' => $name,
					'player' => $name,
					'request' => (string) ($row['request_label'] ?? ('Gesuch #' . (int) ($row['request_id'] ?? 0))),
					'club' => (string) ($row['club_name'] ?? ''),
					'club_logo' => (string) ($row['club_logo'] ?? ''),
					'position' => (string) ($row['position_main'] ?? ''),
					'secondary' => (string) ($row['position_second'] ?? ''),
					'strength' => (int) ($row['w_staerke'] ?? 0),
					'marketvalue' => self::_money((int) ($row['asking_price'] ?: $row['marktwert'])),
					'asking_price' => self::_money((int) $row['asking_price']),
					'terms' => self::_termsSummary((string) ($row['offer_terms_json'] ?? ''), (string) ($row['transfer_type'] ?? 'buy')),
					'type' => self::_transferTypeLabel((string) ($row['transfer_type'] ?? 'buy')),
					'match' => (int) ($row['matching_score'] ?? 0),
					'status' => self::_statusLabel((string) ($row['status'] ?? 'open')),
					'deadline' => self::_deadline((int) ($row['deadline_ts'] ?? 0)),
					'deadline_at' => self::_dateTimeLabel((int) ($row['deadline_ts'] ?? 0)),
				);
			}
			$q->free();
		}
		return $out;
	}

	private static function _bestSuggestionCandidate(DbConnection $db, $clubId, array $request, array $profile = array()) {
		if (class_exists('LeagueVisibilityService') && LeagueVisibilityService::isHiddenClub($db, (int) $clubId)) {
			return null;
		}
		$squad = @$db->connection->query("SELECT COUNT(*) AS c FROM spieler WHERE status = '1' AND verein_id = " . (int) $clubId);
		if ($squad) {
			$row = $squad->fetch_array();
			$squad->free();
			if ((int) ($row['c'] ?? 0) <= AiTransferConfigService::minSquadSize()) {
				return null;
			}
		}
		$codes = array();
		foreach (explode(',', (string) ($request['position_codes'] ?? '')) as $c) {
			$c = strtoupper(preg_replace('/[^A-Z]/', '', trim($c)));
			if ($c !== '') $codes[] = "'" . $c . "'";
		}
		if (!count($codes)) {
			return null;
		}
		$sql = "SELECT id, position_main, position_second, position_third, w_staerke, marktwert, age, vertrag_spiele, unsellable FROM spieler"
			. " WHERE status = '1' AND verein_id = " . (int) $clubId
			. " AND transfermarkt != '1' AND unsellable != '1' AND COALESCE(lending_owner_id,0)=0"
			. " AND (position_main IN (" . implode(',', $codes) . ") OR position_second IN (" . implode(',', $codes) . ")"
			. " OR position_third IN (" . implode(',', $codes) . "))"
			. " ORDER BY w_staerke DESC LIMIT 20";
		$q = @$db->connection->query($sql);
		if (!$q) return null;
		$best = null;
		while ($row = $q->fetch_array()) {
			$playerId = (int) ($row['id'] ?? 0);
			if ($playerId < 1) {
				continue;
			}
			if (self::_openOfferCountForPlayer($db, $playerId) > 0) {
				continue;
			}
			if (self::_isProtectedPlayer($row, $profile)) {
				continue;
			}
			$row['match_score'] = self::_proposalValue($row, $request, $profile);
			if ((int) $row['match_score'] < AiTransferConfigService::transferRoomMinSuggestionScore()) {
				continue;
			}
			if (!$best || (int) $row['match_score'] > (int) $best['match_score']) {
				$best = $row;
			}
		}
		$q->free();
		return $best;
	}

	public static function matchingScore(array $player, array $request) {
		$score = 0;
		$codes = array_map('trim', explode(',', (string) ($request['position_codes'] ?? '')));
		if (in_array((string) ($player['position_main'] ?? ''), $codes, true)) {
			$score += (int) getConfig('transferroom_match_weight_position', 35);
		} elseif (in_array((string) ($player['position_second'] ?? ''), $codes, true)) {
			$score += (int) round((int) getConfig('transferroom_match_weight_position', 35) * 0.75);
		} elseif (in_array((string) ($player['position_third'] ?? ''), $codes, true)) {
			$score += (int) round((int) getConfig('transferroom_match_weight_position', 35) * 0.55);
		}
		$st = (int) ($player['w_staerke'] ?? 0);
		if ($st >= (int) ($request['strength_min'] ?? 0) && ($st <= (int) ($request['strength_max'] ?? 99) || (int) ($request['strength_max'] ?? 0) < 1)) {
			$score += (int) getConfig('transferroom_match_weight_strength', 25);
		}
		$mv = (int) ($player['marktwert'] ?? 0);
		if ((int) ($request['budget_max'] ?? 0) < 1 || $mv <= (int) $request['budget_max']) {
			$score += (int) getConfig('transferroom_match_weight_budget', 20);
		}
		$age = (int) ($player['age'] ?? 0);
		if ($age >= (int) ($request['age_min'] ?? 0) && ($age <= (int) ($request['age_max'] ?? 99) || (int) ($request['age_max'] ?? 0) < 1)) {
			$score += (int) getConfig('transferroom_match_weight_age', 20);
		}
		return max(0, min(100, $score));
	}

	private static function _proposalValue(array $player, array $request, array $profile) {
		$score = self::matchingScore($player, $request);
		$mv = (int) ($player['marktwert'] ?? 0);
		$budget = (int) ($request['budget_max'] ?? 0);
		if ($budget > 0 && $mv > $budget) {
			$score -= min(30, (int) round((($mv - $budget) / max(1, $budget)) * 35));
		}
		if (self::_isProtectedPlayer($player, $profile)) {
			$score -= 35;
		}
		if ((int) ($player['vertrag_spiele'] ?? 0) <= 1) {
			$score += 5;
		}
		$personality = (string) ($profile['personality'] ?? '');
		if ($personality === 'squad_trader' || (string) ($profile['philosophy'] ?? '') === 'budget') {
			$score += 5;
		}
		return max(0, min(100, $score));
	}

	private static function _incomingSuggestionValue(array $row, array $profile, array $team) {
		$score = (int) ($row['matching_score'] ?? self::matchingScore($row, $row));
		$mv = (int) ($row['asking_price'] ?? $row['marktwert'] ?? 0);
		$budget = (int) ($row['budget_max'] ?? $team['team_budget'] ?? 0);
		if ($budget > 0 && $mv > $budget) {
			$score -= min(35, (int) round((($mv - $budget) / max(1, $budget)) * 40));
		} elseif ($budget > 0 && $mv <= (int) round($budget * 0.75)) {
			$score += 4;
		}
		$st = (int) ($row['w_staerke'] ?? 0);
		$teamStrength = (int) ($team['team_strength'] ?? $team['strength'] ?? 0);
		if ($teamStrength > 0 && $st < $teamStrength - 18) {
			$score -= 12;
		}
		if ((string) ($profile['philosophy'] ?? '') === 'talent' && (int) ($row['age'] ?? 99) <= 24) {
			$score += 6;
		}
		return max(0, min(100, $score));
	}

	private static function _isProtectedPlayer(array $player, array $profile) {
		$strength = (int) ($player['w_staerke'] ?? 0);
		$marketValue = (int) ($player['marktwert'] ?? 0);
		if ($strength < 75 && $marketValue < 8000000) {
			return false;
		}
		$personality = (string) ($profile['personality'] ?? '');
		$philosophy = (string) ($profile['philosophy'] ?? '');
		return !($personality === 'squad_trader' || $philosophy === 'budget');
	}

	private static function _hasRecentActivity(DbConnection $db, $clubId, $playerId, $action, $cooldownHours, $detailLike = '') {
		$since = getNowAsTimestamp() - max(1, (int) $cooldownHours) * 3600;
		$sql = "SELECT id FROM `ai_transfer_activity` WHERE club_id = " . (int) $clubId
			. " AND action = '" . $db->connection->real_escape_string((string) $action) . "'"
			. " AND created_at >= " . (int) $since;
		if ((int) $playerId > 0) {
			$sql .= " AND player_id = " . (int) $playerId;
		}
		if ($detailLike !== '') {
			$sql .= " AND detail LIKE '%" . $db->connection->real_escape_string((string) $detailLike) . "%'";
		}
		$sql .= " LIMIT 1";
		$r = @$db->connection->query($sql);
		if (!$r) {
			return false;
		}
		$has = ($r->num_rows > 0);
		$r->free();
		return $has;
	}

	private static function _logTransferRoomActivity(DbConnection $db, $clubId, $playerId, $action, $detail, $amount) {
		$db->queryInsert(array(
			'club_id' => (string) (int) $clubId,
			'player_id' => (string) (int) $playerId,
			'action' => substr((string) $action, 0, 32),
			'detail' => substr((string) $detail, 0, 255),
			'amount' => (string) (int) $amount,
			'created_at' => (string) getNowAsTimestamp(),
		), 'ai_transfer_activity');
	}

	private static function _openNegotiationCountForClub(DbConnection $db, $clubId) {
		$q = @$db->connection->query(
			"SELECT COUNT(*) AS c FROM `transfer_offer` WHERE rejected_date = 0"
			. " AND (sender_club_id = " . (int) $clubId . " OR receiver_club_id = " . (int) $clubId . ")"
		);
		if (!$q) {
			return 0;
		}
		$row = $q->fetch_array();
		$q->free();
		return (int) ($row['c'] ?? 0);
	}

	private static function _openOfferCountForPlayer(DbConnection $db, $playerId) {
		$q = @$db->connection->query(
			"SELECT COUNT(*) AS c FROM `transfer_offer` WHERE player_id = " . (int) $playerId . " AND rejected_date = 0"
		);
		if (!$q) {
			return 0;
		}
		$row = $q->fetch_array();
		$q->free();
		return (int) ($row['c'] ?? 0);
	}

	private static function _suggestionCountForClubRequest(DbConnection $db, $clubId, $requestId, $sinceTs) {
		$sql = "SELECT COUNT(*) AS c FROM `" . self::TABLE_SUGGESTION . "` WHERE suggesting_club_id = " . (int) $clubId
			. " AND request_id = " . (int) $requestId;
		if ((int) $sinceTs > 0) {
			$sql .= " AND created_at >= " . (int) $sinceTs;
		}
		$q = @$db->connection->query($sql);
		if (!$q) {
			return 0;
		}
		$row = $q->fetch_array();
		$q->free();
		return (int) ($row['c'] ?? 0);
	}

	private static function _suggestionCountForPlayer(DbConnection $db, $playerId, $sinceTs) {
		$sql = "SELECT COUNT(*) AS c FROM `" . self::TABLE_SUGGESTION . "` WHERE player_id = " . (int) $playerId;
		if ((int) $sinceTs > 0) {
			$sql .= " AND created_at >= " . (int) $sinceTs;
		}
		$q = @$db->connection->query($sql);
		if (!$q) {
			return 0;
		}
		$row = $q->fetch_array();
		$q->free();
		return (int) ($row['c'] ?? 0);
	}

	private static function _requestStrengthRange($teamStrength, $priorityScore, $transferType = 'buy') {
		$center = max(35, min(90, (int) $teamStrength));
		$isLoan = in_array((string)$transferType, array('loan','loan_or_buy','loan_with_option'), true);
		$min = max(1, $center - ($isLoan ? 14 : (($priorityScore >= 80) ? 6 : 9)));
		$max = min(99, $center + ($isLoan ? 8 : (($priorityScore >= 80) ? 5 : 4)));
		if (($max - $min) < 6) {
			$max = min(99, $min + 6);
		}
		return array($min, $max);
	}

	private static function _rangeLabel($min, $max, $unit) {
		$min=(int)$min; $max=(int)$max;
		if ($min>0 && $max>0) return $min . ' - ' . $max . ' ' . $unit;
		if ($min>0) return 'ab ' . $min . ' ' . $unit;
		if ($max>0) return 'bis ' . $max . ' ' . $unit;
		return 'Offen';
	}

	private static function _requestAgeRange(array $profile, array $need) {
		$philosophy = (string) ($profile['philosophy'] ?? '');
		$reason = (string) ($need['reason'] ?? $need['need_type'] ?? '');
		if ($philosophy === 'talent' || $reason === 'development') {
			return array(18, 24);
		}
		if ($philosophy === 'budget') {
			return array(20, 28);
		}
		return array(21, 30);
	}

	private static function _requestBudget($teamBudget, $transferType, $priorityScore) {
		$teamBudget = max(0, (int) $teamBudget);
		if ($teamBudget < 1 || $transferType === 'loan') {
			return 0;
		}
		$pct = ($priorityScore >= 85) ? 0.42 : (($priorityScore >= 70) ? 0.34 : 0.26);
		$budget = (int) round($teamBudget * $pct);
		if ($transferType === 'loan_or_buy') {
			$budget = (int) round($budget * 0.75);
		}
		if ($transferType === 'loan_with_option') {
			$budget = (int) round($budget * 0.45);
		}
		return max(250000, min($teamBudget, $budget));
	}

	private static function _legacyPriorityScore(array $need) {
		$p = (int) ($need['priority'] ?? 3);
		return $p <= 1 ? 85 : ($p === 2 ? 68 : 45);
	}

	private static function _labelForGroup($group) {
		$map = array(
			'T' => 'Torwart', 'IV' => 'Innenverteidiger', 'AV' => 'Außenverteidiger',
			'DM' => 'Defensiver Mittelfeldspieler', 'ZM' => 'Zentraler Mittelfeldspieler',
			'OM' => 'Offensiver Mittelfeldspieler', 'FL' => 'Flügelspieler',
			'ABW' => 'Abwehrspieler', 'MID' => 'Mittelfeldspieler', 'STU' => 'Stürmer'
		);
		return $map[(string) $group] ?? 'Spieler';
	}

	private static function _transferTypeForNeed(array $need, $budget) {
		$reason = strtolower((string) ($need['reason'] ?? $need['need_type'] ?? ''));
		$score = (int) ($need['priority_score'] ?? self::_legacyPriorityScore($need));
		$budget = (int) $budget;
		$preferred = self::normalizeTransferType((string) ($need['preferred_transfer_type'] ?? ''));
		if ($preferred !== 'buy') {
			return $preferred;
		}
		if (strpos($reason, 'injur') !== false || strpos($reason, 'verlet') !== false
				|| strpos($reason, 'rotation') !== false || strpos($reason, 'emergency') !== false) {
			return 'loan';
		}
		if (strpos($reason, 'succession') !== false || strpos($reason, 'talent') !== false
				|| strpos($reason, 'opportun') !== false) {
			return 'loan_with_option';
		}
		if ($budget < 1000000 || $score < AiTransferConfigService::loanNeedScoreMin()) {
			return 'loan_or_buy';
		}
		return 'buy';
	}

	private static function _suggestionTransferTypeForRequest(array $request, array $player, array $profile) {
		$requestType = self::normalizeTransferType((string) ($request['transfer_type'] ?? 'buy'));
		if ($requestType !== 'loan_or_buy') {
			return $requestType;
		}
		$budget = (int) ($request['budget_max'] ?? 0);
		$mv = (int) ($player['marktwert'] ?? 0);
		$age = (int) ($player['age'] ?? 25);
		$score = (int) ($request['priority_score'] ?? 50);
		$philosophy = (string) ($profile['philosophy'] ?? 'balanced');
		if ($budget < 1 || ($mv > 0 && $budget < (int) round($mv * 0.75))) {
			return $age <= 24 ? 'loan' : 'loan_with_option';
		}
		if ($philosophy === 'budget') {
			return 'loan_with_option';
		}
		if ($philosophy === 'talent' && $age <= 23) {
			return 'loan';
		}
		if ($score >= 85 && $mv > 0 && $budget >= $mv) {
			return 'buy';
		}
		return 'loan_with_option';
	}

	private static function _suggestionAskingPrice($transferType, $marketValue, $requestBudget) {
		$type = self::normalizeTransferType((string) $transferType);
		$marketValue = max(0, (int) $marketValue);
		$requestBudget = max(0, (int) $requestBudget);
		if ($type === 'loan') {
			return 0;
		}
		if ($type === 'loan_with_option') {
			return max(0, (int) round($marketValue * 0.88));
		}
		$price = $marketValue;
		if ($requestBudget > 0) {
			$price = min($price, max(0, $requestBudget));
		}
		return max(0, (int) $price);
	}

	private static function _defaultSuggestionTerms($transferType, $askingPrice, $marketValue) {
		$type = self::normalizeTransferType((string) $transferType);
		$askingPrice = max(0, (int) $askingPrice);
		$marketValue = max(0, (int) $marketValue);
		$terms = array(
			'transfer_type' => $type,
			'offer_amount' => in_array($type, array('loan', 'loan_with_option'), true) ? 0 : $askingPrice,
			'installment_seasons' => 1,
		);
		if ($type === 'loan' || $type === 'loan_with_option') {
			$terms['loan_enabled'] = '1';
			$terms['loan_seasons'] = ($type === 'loan_with_option') ? 2 : 1;
			$terms['loan_fee'] = ($marketValue > 0) ? max(0, (int) round($marketValue * 0.08)) : 0;
			$terms['loan_salary_share_pct'] = AiTransferConfigService::loanSalaryShareMaxPct();
			$terms['loan_min_play_pct'] = 20;
			if ($type === 'loan_with_option') {
				$terms['loan_buy_option_price'] = max($askingPrice, (int) round($marketValue * (AiTransferConfigService::loanBuyOptionPct() / 100)));
			}
		}
		return $terms;
	}

	private static function _addFeed(DbConnection $db, $clubId, $requestId, $suggestionId, $kind, $text) {
		$now = getNowAsTimestamp();
		$db->queryInsert(array(
			'club_id' => (string) (int) $clubId,
			'request_id' => (string) (int) $requestId,
			'suggestion_id' => (string) (int) $suggestionId,
			'kind' => substr((string) $kind, 0, 32),
			'text' => substr((string) $text, 0, 255),
			'created_at' => (string) $now,
		), self::TABLE_FEED);
		$context = json_encode(array('text' => substr((string) $text, 0, 255)));
		$db->queryInsert(array(
			'club_id' => (string) (int) $clubId,
			'request_id' => (string) (int) $requestId,
			'suggestion_id' => (string) (int) $suggestionId,
			'player_id' => '0',
			'action_type' => substr((string) $kind, 0, 32),
			'context_data' => $context === false ? '{}' : $context,
			'created_at' => (string) $now,
		), 'transferroom_activity');
	}

	private static function _clubName(DbConnection $db, $clubId) {
		$r = $db->querySelect('name', 'verein', 'id = %d', (int) $clubId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) $r->free();
		return $row ? (string) $row['name'] : ('Verein #' . (int) $clubId);
	}

	private static function _playerName(DbConnection $db, $playerId) {
		$q = @$db->connection->query("SELECT vorname,nachname,kunstname FROM spieler WHERE id=" . (int) $playerId . " LIMIT 1");
		$row = $q ? $q->fetch_array() : null;
		if ($q) $q->free();
		return $row ? self::_rowPlayerName($row) : ('Spieler #' . (int) $playerId);
	}

	private static function _rowPlayerName(array $row) {
		$name = trim((string) ($row['kunstname'] ?? ''));
		if ($name === '') {
			$name = trim((string) ($row['vorname'] ?? '') . ' ' . (string) ($row['nachname'] ?? ''));
		}
		return $name !== '' ? $name : 'Unbekannter Spieler';
	}

	private static function _feedKindLabel($kind) {
		$map = array(
			'new_request' => 'Neues Gesuch',
			'suggestion' => 'Spieler angeboten',
			'interested' => 'Interesse',
			'offer_created' => 'Angebot angenommen',
			'request_closed' => 'Gesuch beendet',
			'rejected' => 'Vorschlag abgelehnt',
		);
		return $map[(string) $kind] ?? (string) $kind;
	}

	private static function _feedText(array $row) {
		$kind = (string) ($row['kind'] ?? '');
		$player = self::_rowPlayerName($row);
		$from = (string) ($row['suggesting_club_name'] ?? '');
		$to = (string) ($row['request_club_name'] ?? '');
		if ((int) ($row['suggestion_id'] ?? 0) > 0 && $from !== '' && $to !== '') {
			$terms = self::_termsSummary((string) ($row['offer_terms_json'] ?? ''), (string) ($row['transfer_type'] ?? 'buy'));
			if ($kind === 'offer_created') {
				return $to . ' nimmt ' . $player . ' von ' . $from . ' an · ' . $terms;
			}
			if ($kind === 'interested') {
				return $to . ' markiert Interesse an ' . $player . ' von ' . $from . ' · ' . $terms;
			}
			if ($kind === 'suggestion') {
				return $from . ' bietet ' . $player . ' an ' . $to . ' an · ' . $terms;
			}
		}
		return (string) ($row['text'] ?? '');
	}

	private static function _stars($score) {
		$filled = max(0, min(5, (int) ceil(((float) $score) / 20)));
		return str_repeat('★', $filled) . str_repeat('☆', 5 - $filled);
	}

	private static function _initial($name) {
		$name = trim((string) $name);
		return strtoupper(substr($name !== '' ? $name : 'T', 0, 1));
	}

	private static function _transferTypeLabel($type) {
		$map = array('buy' => 'Kauf', 'loan' => 'Leihe', 'loan_or_buy' => 'Kauf oder Leihe', 'loan_with_option' => 'Leihe + KO');
		return $map[$type] ?? $type;
	}

	private static function _statusLabel($status) {
		$map = array('open' => 'Offen', 'interested' => 'Interessiert', 'rejected' => 'Abgelehnt', 'expired' => 'Abgelaufen', 'offer_created' => 'Angebot erstellt');
		return $map[$status] ?? $status;
	}

	private static function _requestStatusLabel($status) {
		$map = array('active' => 'Aktiv', 'suggestions' => 'Vorschläge', 'negotiating' => 'In Verhandlung', 'offer_sent' => 'Angebot erstellt', 'expired' => 'Abgelaufen', 'closed' => 'Beendet');
		return $map[$status] ?? $status;
	}

	private static function _deadline($ts) {
		$left = (int) $ts - getNowAsTimestamp();
		if ($left <= 0) return 'abgelaufen';
		if ($left < 3600) return max(1, (int) ceil($left / 60)) . ' Min.';
		if ($left < 86400) return max(1, (int) ceil($left / 3600)) . ' Std.';
		return max(1, (int) ceil($left / 86400)) . ' Tage';
	}

	private static function _dateTimeLabel($ts) {
		$ts = (int) $ts;
		if ($ts < 1) return '–';
		return date('d.m.Y, H:i', $ts);
	}

	private static function _relativeTime($ts) {
		$diff = max(0, getNowAsTimestamp() - (int) $ts);
		if ($diff < 3600) return 'vor ' . max(1, (int) floor($diff / 60)) . ' Min';
		if ($diff < 86400) return 'vor ' . (int) floor($diff / 3600) . ' Std';
		return 'vor ' . (int) floor($diff / 86400) . ' Tag(en)';
	}

	private static function _money($amount) {
		$currency = trim((string) getConfig('game_currency'));
		if ($currency === '') $currency = '€';
		return number_format((float) $amount / 1000000, 2, ',', '.') . ' Mio. ' . $currency;
	}

	private static function _termsSummary($json, $type) {
		$data = json_decode((string) $json, true);
		if (!is_array($data)) $data = array();
		$parts = array(self::_transferTypeLabel($type));
		if (!empty($data['offer_amount'])) $parts[] = self::_money((int) $data['offer_amount']) . ' Ablöse';
		if (!empty($data['installment_seasons']) && (int) $data['installment_seasons'] > 1) $parts[] = (int) $data['installment_seasons'] . ' Raten';
		if (!empty($data['resale_bonus_pct'])) $parts[] = (int) $data['resale_bonus_pct'] . '% Weiterverkauf';
		if (!empty($data['loan_fee'])) $parts[] = self::_money((int) $data['loan_fee']) . ' Leihgebühr';
		if (!empty($data['loan_buy_option_price'])) $parts[] = self::_money((int) $data['loan_buy_option_price']) . ' Kaufoption';
		return implode(' · ', $parts);
	}
}
?>
