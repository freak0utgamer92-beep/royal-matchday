<?php
/**
 * Getrennte, idempotente Job-Pipeline für das KI-Transfersystem.
 */
class AiTransferJobService {

	public static function runPipeline(WebSoccer $websoccer, DbConnection $db) {
		$result = array();
		$phases = array(
			'squad_analysis',
			'transferroom_demand',
			'transferroom_proposal',
			'transferroom_review',
			'purchase',
			'sale',
			'negotiation',
			'chain',
			'cleanup',
		);
		foreach ($phases as $phase) {
			$result[$phase] = self::run($phase, $websoccer, $db);
		}
		return $result;
	}

	public static function run($jobKey, WebSoccer $websoccer, DbConnection $db) {
		self::_loadDependencies();
		AiTransferSchemaService::ensureSchema($db);
		$jobKey = self::_cleanKey($jobKey);
		$empty = array('job' => $jobKey, 'clubs' => 0, 'actions' => 0, 'errors' => 0, 'skipped' => 0);
		if (!AiTransferConfigService::isEnabled() || !AiTransferConfigService::jobEnabled($jobKey)) {
			$empty['skipped'] = 1;
			return $empty;
		}

		$token = self::acquireLock($db, 'global:' . $jobKey, $jobKey, 0, 0, 0, AiTransferConfigService::jobLockSeconds($jobKey));
		if ($token === '') {
			$empty['skipped'] = 1;
			return $empty;
		}

		$runId = self::_startRun($db, $jobKey);
		$result = $empty;
		if (function_exists('set_time_limit')) {
			@set_time_limit(AiTransferConfigService::jobTimeoutSeconds($jobKey));
		}
		$maxAttempts = 1 + AiTransferConfigService::jobRetries($jobKey);
		$lastError = '';
		for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
			try {
				$result = self::_executePhase($jobKey, $websoccer, $db, $runId);
				$result += $empty;
				$lastError = '';
				break;
			} catch (Throwable $e) {
				$lastError = $e->getMessage();
				$result['errors'] = (int) ($result['errors'] ?? 0) + 1;
				self::logDecision($db, $runId, 0, 0, 0, 'error', $jobKey, $e->getMessage(), array(
					'attempt' => $attempt,
					'max_attempts' => $maxAttempts,
				));
			}
		}
		self::_finishRun($db, $runId, $jobKey, $lastError === '' ? 'completed' : 'failed', $result, $lastError);
		self::releaseLock($db, 'global:' . $jobKey, $token);
		return $result;
	}

	private static function _executePhase($jobKey, WebSoccer $websoccer, DbConnection $db, $runId) {
		switch ($jobKey) {
			case 'squad_analysis':
				return self::_runSquadAnalysis($websoccer, $db, $jobKey, $runId);
			case 'transferroom_demand':
				return self::_runTransferRoomDemand($websoccer, $db, $jobKey, $runId);
			case 'transferroom_proposal':
				return self::_runTransferRoomProposal($websoccer, $db, $jobKey, $runId);
			case 'transferroom_review':
				return self::_runTransferRoomReview($websoccer, $db, $jobKey, $runId);
			case 'purchase':
				$result = AiTransferMarketService::processPurchasePhase($websoccer, $db);
				$result['job'] = $jobKey;
				return $result;
			case 'sale':
				return self::_runSales($websoccer, $db, $jobKey, $runId);
			case 'negotiation':
				return self::_runNegotiations($websoccer, $db, $jobKey, $runId);
			case 'chain':
				return self::_runChains($websoccer, $db, $jobKey, $runId);
			case 'cleanup':
				return self::_runCleanup($db, $jobKey, $runId);
		}
		throw new Exception('Unbekannter KI-Transferjob: ' . $jobKey);
	}

	public static function acquireLock(DbConnection $db, $lockKey, $jobKey, $clubId, $playerId, $requestId, $ttlSeconds) {
		$lockKey = self::_lockKey($lockKey);
		$now = getNowAsTimestamp();
		@$db->connection->query(
			"DELETE FROM `ai_transfer_locks` WHERE lock_key = '" . self::_esc($db, $lockKey)
			. "' AND expires_at < " . (int) $now
		);
		$token = sha1(uniqid($jobKey . ':', true));
		$sql = "INSERT IGNORE INTO `ai_transfer_locks`"
			. " (lock_key,job_key,club_id,player_id,request_id,token,expires_at,created_at) VALUES ('"
			. self::_esc($db, $lockKey) . "','" . self::_esc($db, $jobKey) . "',"
			. (int) $clubId . "," . (int) $playerId . "," . (int) $requestId . ",'"
			. self::_esc($db, $token) . "'," . (int) ($now + max(30, (int) $ttlSeconds)) . "," . (int) $now . ")";
		@$db->connection->query($sql);
		return $db->connection->affected_rows > 0 ? $token : '';
	}

	public static function releaseLock(DbConnection $db, $lockKey, $token) {
		@$db->connection->query(
			"DELETE FROM `ai_transfer_locks` WHERE lock_key = '" . self::_esc($db, self::_lockKey($lockKey))
			. "' AND token = '" . self::_esc($db, $token) . "'"
		);
	}

	public static function logDecision(DbConnection $db, $runId, $clubId, $playerId, $needId, $level, $actionType, $message, array $context) {
		$now = getNowAsTimestamp();
		// Jede maschinelle Entscheidung erhält mindestens eine lesbare Begründung.
		// Spezifische Dienste können diese über context[explanation] präzisieren.
		if (!isset($context['explanation']) && !isset($context['reason']) && !isset($context['label']) && trim((string) $message) !== '') {
			$context['explanation'] = (string) $message;
		}
		$json = json_encode($context);
		$db->queryInsert(array(
			'job_run_id' => (string) (int) $runId,
			'club_id' => (string) (int) $clubId,
			'player_id' => (string) (int) $playerId,
			'need_id' => (string) (int) $needId,
			'level' => substr((string) $level, 0, 12),
			'action_type' => substr((string) $actionType, 0, 32),
			'message' => substr((string) $message, 0, 255),
			'context_data' => $json === false ? '{}' : $json,
			'created_at' => (string) $now,
		), 'ai_transfer_logs');
		$db->queryInsert(array(
			'club_id' => (string) (int) $clubId,
			'player_id' => (string) (int) $playerId,
			'need_id' => (string) (int) $needId,
			'request_id' => (string) (int) ($context['request_id'] ?? 0),
			'action_type' => substr((string) $actionType, 0, 32),
			'decision' => substr((string) ($context['decision'] ?? $level), 0, 24),
			'score' => (string) max(0, min(100, (int) ($context['score'] ?? $context['priority'] ?? 0))),
			'reason_data' => $json === false ? '{}' : $json,
			'created_at' => (string) $now,
		), 'ai_transfer_decisions');
		if ((int) $needId > 0 && class_exists('TransferProcessService')) {
			$decision = (string) ($context['decision'] ?? $level);
			$state = 'review';
			if (strpos((string) $actionType, 'analysis') !== false || strpos((string) $actionType, 'need') !== false) $state = 'need';
			if (strpos((string) $actionType, 'candidate') !== false || strpos((string) $actionType, 'target') !== false) $state = 'candidate';
			if (strpos((string) $actionType, 'offer') !== false || strpos((string) $actionType, 'negotiat') !== false) $state = 'negotiation';
			if (in_array($decision, array('accepted','completed','purchased'), true)) $state = 'completed';
			if (in_array($decision, array('rejected','cancelled','expired'), true)) $state = 'cancelled';
			TransferProcessService::record($db, 'ai_need', (int) $needId, $state, array(
				'buyer_club_id' => (int) $clubId, 'player_id' => (int) $playerId,
				'job_run_id' => (int) $runId, 'action_type' => (string) $actionType,
				'message' => (string) $message, 'decision_context' => $context
			), $decision);
		}
	}

	public static function activeNeeds(DbConnection $db, $clubId) {
		$rows = array();
		$q = @$db->connection->query(
			"SELECT * FROM `ai_transfer_needs` WHERE club_id = " . (int) $clubId
			. " AND status IN ('detected','observing','active','negotiating')"
			. " AND (expires_at = 0 OR expires_at >= " . (int) getNowAsTimestamp() . ")"
			. " ORDER BY priority DESC, updated_at DESC"
		);
		if ($q) {
			while ($row = $q->fetch_array()) {
				$reasonData = json_decode((string) ($row['reason_data'] ?? ''), true);
				$rows[] = array(
					'id' => (int) $row['id'],
					'group' => (string) $row['position'],
					'need_type' => (string) $row['need_type'],
					'priority_score' => (int) $row['priority'],
					'priority' => ((int) $row['priority'] >= 85 ? 1 : ((int) $row['priority'] >= 70 ? 2 : 3)),
					'reason' => (string) ($reasonData['reason'] ?? $row['need_type']),
					'label' => (string) ($reasonData['label'] ?? $row['need_type']),
					'source' => (string) $row['source'],
					'chain' => ((string) $row['source'] === 'transfer_chain'),
					'min_strength' => (int) ($reasonData['min_strength'] ?? 55),
					'preferred_transfer_type' => (string) ($reasonData['preferred_transfer_type'] ?? 'buy'),
					'competition_load' => (int) ($reasonData['competition_load'] ?? 1),
					'context' => (isset($reasonData['context']) && is_array($reasonData['context']))
						? $reasonData['context'] : array(),
				);
			}
			$q->free();
		}
		return $rows;
	}

	public static function onTransferCompleted(WebSoccer $websoccer, DbConnection $db, $buyerClubId, $playerId, $offerId = 0) {
		self::_loadDependencies();
		AiTransferSchemaService::ensureSchema($db);
		$q = @$db->connection->query(
			"SELECT position_main FROM spieler WHERE id = " . (int) $playerId
			. " AND verein_id = " . (int) $buyerClubId . " LIMIT 1"
		);
		$player = $q ? $q->fetch_array() : null;
		if ($q) {
			$q->free();
		}
		if (!$player) {
			return;
		}
		$group = AiTransferSquadAnalysisService::positionGroupForMain((string) $player['position_main']);
		if ($group !== '') {
			foreach (AiTransferChainService::getActiveChainNeeds($db, $buyerClubId) as $chainNeed) {
				if ((string) ($chainNeed['group'] ?? '') === $group) {
					AiTransferChainService::onReplacementAcquired($db, $buyerClubId, $chainNeed, $playerId);
				}
			}
			$now = getNowAsTimestamp();
			@$db->connection->query(
				"UPDATE `ai_transfer_needs` SET status='resolved',updated_at=" . (int) $now
				. " WHERE club_id=" . (int) $buyerClubId . " AND position='" . self::_esc($db, $group) . "'"
				. " AND status IN ('active','negotiating')"
			);
		}
		if ((int) $offerId > 0) {
			$q = @$db->connection->query(
				"SELECT request_id,suggestion_id FROM `transferroom_interests` WHERE offer_id=" . (int) $offerId . " LIMIT 1"
			);
			$interest = $q ? $q->fetch_array() : null;
			if ($q) {
				$q->free();
			}
			if ($interest) {
				$now = getNowAsTimestamp();
				@$db->connection->query("UPDATE `transferroom_interests` SET status='completed',updated_at=" . (int) $now . " WHERE offer_id=" . (int) $offerId);
				@$db->connection->query("UPDATE `transferroom_suggestion` SET status='completed',updated_at=" . (int) $now . " WHERE id=" . (int) $interest['suggestion_id']);
				@$db->connection->query("UPDATE `transferroom_request` SET status='completed',updated_at=" . (int) $now . " WHERE id=" . (int) $interest['request_id']);
			}
		}
		self::logDecision($db, 0, $buyerClubId, $playerId, 0, 'info', 'transfer_completed', 'Transferbedarf nach Abschluss nachkontrolliert', array(
			'decision' => 'resolved',
			'position' => $group,
			'offer_id' => (int) $offerId,
		));
	}

	private static function _runSquadAnalysis(WebSoccer $websoccer, DbConnection $db, $jobKey, $runId) {
		$result = array('job' => $jobKey, 'clubs' => 0, 'actions' => 0, 'errors' => 0, 'skipped' => 0);
		foreach (self::_clubIds($db, $jobKey) as $clubId) {
			$token = self::acquireLock($db, 'club:' . $clubId . ':analysis', $jobKey, $clubId, 0, 0, AiTransferConfigService::jobLockSeconds($jobKey));
			if ($token === '') {
				$result['skipped']++;
				continue;
			}
			try {
				if (!AiTransferClubGuard::isAiControlledClub($db, $clubId, $websoccer)) {
					self::releaseLock($db, 'club:' . $clubId . ':analysis', $token);
					continue;
				}
				$analysis = AiTransferSquadAnalysisService::analyzeClub($db, $clubId);
				self::_persistNeeds($db, $clubId, $analysis, $runId);
				$result['clubs']++;
				$result['actions'] += count($analysis['needs']);
				$db->queryUpdate(array(
					'last_analysis_ts' => (string) getNowAsTimestamp(),
					'updated_at' => (string) getNowAsTimestamp(),
				), 'ai_club_profiles', 'club_id = %d', $clubId);
			} catch (Throwable $e) {
				$result['errors']++;
				self::logDecision($db, $runId, $clubId, 0, 0, 'error', 'squad_analysis', $e->getMessage(), array());
			}
			self::releaseLock($db, 'club:' . $clubId . ':analysis', $token);
		}
		return $result;
	}

	private static function _runTransferRoomDemand(WebSoccer $websoccer, DbConnection $db, $jobKey, $runId) {
		$result = array('job' => $jobKey, 'clubs' => 0, 'actions' => 0, 'errors' => 0, 'skipped' => 0);
		$limit = AiTransferConfigService::jobMaxActions($jobKey);
		foreach (self::_clubIds($db, $jobKey) as $clubId) {
			if ($result['actions'] >= $limit || !AiTransferClubGuard::isAiControlledClub($db, $clubId, $websoccer)) {
				continue;
			}
			$profile = AiTransferClubProfileService::ensureProfile($db, $clubId);
			$team = TeamsDataService::getTeamSummaryById($websoccer, $db, $clubId);
			$result['clubs']++;
			foreach (self::activeNeeds($db, $clubId) as $need) {
				if ($result['actions'] >= $limit) {
					break;
				}
				$needId = (int) ($need['id'] ?? 0);
				$token = self::acquireLock($db, 'need:' . $needId . ':request', $jobKey, $clubId, 0, $needId, AiTransferConfigService::jobLockSeconds($jobKey));
				if ($token === '') {
					continue;
				}
				$requestId = AiTransferRoomService::createAiRequestForNeed($db, $clubId, $profile, $team, $need);
				if ($requestId) {
					$result['actions']++;
					self::_setNeedStatus($db, $needId, 'active');
					self::logDecision($db, $runId, $clubId, 0, $needId, 'info', 'transferroom_request', 'TransferRoom-Gesuch aus gespeichertem Bedarf erstellt', array(
						'request_id' => (int) $requestId,
						'priority' => (int) $need['priority_score'],
						'position' => (string) $need['group'],
						'reason' => (string) $need['reason'],
					));
				}
				self::releaseLock($db, 'need:' . $needId . ':request', $token);
			}
		}
		return $result;
	}

	private static function _runTransferRoomProposal(WebSoccer $websoccer, DbConnection $db, $jobKey, $runId) {
		$result = array('job' => $jobKey, 'clubs' => 0, 'actions' => 0, 'errors' => 0, 'skipped' => 0);
		$limit = AiTransferConfigService::jobMaxActions($jobKey);
		foreach (self::_clubIds($db, $jobKey) as $clubId) {
			if ($result['actions'] >= $limit || !AiTransferClubGuard::isAiControlledClub($db, $clubId, $websoccer)) {
				continue;
			}
			$token = self::acquireLock($db, 'club:' . $clubId . ':proposals', $jobKey, $clubId, 0, 0, AiTransferConfigService::jobLockSeconds($jobKey));
			if ($token === '') {
				continue;
			}
			$profile = AiTransferClubProfileService::ensureProfile($db, $clubId);
			$created = AiTransferRoomService::suggestPlayersForOpenRequests($websoccer, $db, $clubId, $profile);
			$result['clubs']++;
			$result['actions'] += min((int) $created, max(0, $limit - $result['actions']));
			self::logDecision($db, $runId, $clubId, 0, 0, 'info', 'transferroom_proposals', 'Fremde Gesuche geprüft', array('proposals_created' => (int) $created));
			self::releaseLock($db, 'club:' . $clubId . ':proposals', $token);
		}
		return $result;
	}

	private static function _runTransferRoomReview(WebSoccer $websoccer, DbConnection $db, $jobKey, $runId) {
		$result = array('job' => $jobKey, 'clubs' => 0, 'actions' => 0, 'errors' => 0, 'skipped' => 0);
		$limit = AiTransferConfigService::jobMaxActions($jobKey);
		foreach (self::_clubIds($db, $jobKey) as $clubId) {
			if ($result['actions'] >= $limit || !AiTransferClubGuard::isAiControlledClub($db, $clubId, $websoccer)) {
				continue;
			}
			$profile = AiTransferClubProfileService::ensureProfile($db, $clubId);
			$team = TeamsDataService::getTeamSummaryById($websoccer, $db, $clubId);
			$review = AiTransferRoomService::reviewIncomingAiSuggestions($db, $clubId, $profile, $team, self::activeNeeds($db, $clubId));
			$offersCreated = self::_createOffersForInterestedSuggestions($websoccer, $db, $clubId, $profile, $team, max(0, $limit - $result['actions']));
			$review['offers_created'] = $offersCreated;
			$actions = (int) ($review['interested'] ?? 0) + (int) ($review['rejected'] ?? 0) + $offersCreated;
			$result['clubs']++;
			$result['actions'] += min($actions, max(0, $limit - $result['actions']));
			self::logDecision($db, $runId, $clubId, 0, 0, 'info', 'transferroom_review', 'Gesammelte Vorschläge bewertet', $review);
		}
		return $result;
	}

	private static function _createOffersForInterestedSuggestions(WebSoccer $websoccer, DbConnection $db, $clubId, array $profile, array $team, $limit) {
		if ($limit < 1 || !getConfig('transferoffers_enabled')) {
			return 0;
		}
		if (!class_exists('DirectTransfersDataService')) {
			require_once dirname(__FILE__) . '/DirectTransfersDataService.class.php';
		}
		$sql = "SELECT S.*, P.verein_id AS seller_club_id, P.marktwert, P.w_staerke, P.age, P.position_main,"
			. " P.vertrag_spiele, P.vertrag_gehalt, P.vertrag_torpraemie, V.user_id AS seller_user_id"
			. " FROM `transferroom_suggestion` AS S"
			. " INNER JOIN spieler AS P ON P.id = S.player_id"
			. " INNER JOIN verein AS V ON V.id = P.verein_id"
			. " INNER JOIN liga AS L ON L.id = V.liga_id"
			. " WHERE S.request_club_id = " . (int) $clubId . " AND S.status = 'interested'"
			. " AND P.verein_id = S.suggesting_club_id AND P.status = '1'"
			. " AND COALESCE(L.visibility_mode,'active') <> 'disabled' AND COALESCE(L.public_transfer_access,1) = 1"
			. " ORDER BY S.matching_score DESC,S.updated_at ASC LIMIT " . (int) $limit;
		$q = @$db->connection->query($sql);
		if (!$q) {
			return 0;
		}
		$created = 0;
		while ($row = $q->fetch_array()) {
			$playerId = (int) $row['player_id'];
			$sellerClubId = (int) $row['seller_club_id'];
			$lockKey = 'player:' . $playerId . ':transferroom_offer';
			$token = self::acquireLock($db, $lockKey, 'transferroom_review', $clubId, $playerId, (int) $row['request_id'], AiTransferConfigService::jobLockSeconds('transferroom_review'));
			if ($token === '') {
				continue;
			}
			$open = $db->querySelect('id', 'transfer_offer',
				'sender_club_id = %d AND player_id = %d AND rejected_date = 0',
				array((int) $clubId, $playerId), 1);
			$hasOpen = $open ? $open->fetch_array() : null;
			if ($open) {
				$open->free();
			}
			if ($hasOpen || $sellerClubId === (int) $clubId) {
				self::releaseLock($db, $lockKey, $token);
				continue;
			}
			$rawTerms = json_decode((string) ($row['offer_terms_json'] ?? ''), true);
			if (!is_array($rawTerms)) {
				$rawTerms = array();
			}
			$terms = AiTransferRoomService::normalizeOfferTerms($rawTerms, (string) ($row['transfer_type'] ?? 'buy'), (int) ($row['asking_price'] ?? 0));
			$isLoan = ((string) ($terms['loan_enabled'] ?? '0') === '1');
			$amount = $isLoan
				? max(0, (int) ($terms['offer_amount'] ?? 0))
				: max((int) $row['asking_price'], (int) round(max(0, (int) $row['marktwert']) * 0.9));
			if (!$isLoan && $amount < 1) {
				self::releaseLock($db, $lockKey, $token);
				continue;
			}
			$immediateCost = (int) ceil($amount / max(1, (int) ($terms['installment_seasons'] ?? 1)))
				+ ($isLoan ? (int) ($terms['loan_fee'] ?? 0) : 0);
			if ($immediateCost > (int) ($team['team_budget'] ?? 0)) {
				self::logDecision($db, 0, $clubId, $playerId, 0, 'skipped', 'transferroom_offer', 'Kein Angebot aus Interesse erstellt', array(
					'decision' => 'budget_blocked',
					'amount' => $amount,
					'immediate_cost' => $immediateCost,
					'installment_seasons' => (int) ($terms['installment_seasons'] ?? 1),
					'loan_fee' => (int) ($terms['loan_fee'] ?? 0),
					'loan' => $isLoan ? 1 : 0,
				));
				self::releaseLock($db, $lockKey, $token);
				continue;
			}
			$advanced = class_exists('AiTransferOfferBuilderService')
				? AiTransferOfferBuilderService::buildDirectOfferAdvancedData($db, $clubId, $profile, array_merge($row, array(
					'need_score' => (int) $row['matching_score'],
				)), $amount, $team)
				: array('contract_matches' => (int) getConfig('transferoffers_contract_matches', 3));
			$advanced = array_merge($advanced, $terms);
			$aiUserId = AiTransferMarketService::aiSystemUserId($db);
			if ($aiUserId < 1) {
				self::releaseLock($db, $lockKey, $token);
				continue;
			}
			try {
				DirectTransfersDataService::createTransferOffer(
					$websoccer,
					$db,
					$playerId,
					$aiUserId,
					(int) $clubId,
					(int) $row['seller_user_id'],
					$sellerClubId,
					$amount,
					'[KI TransferRoom] Interesse bestätigt',
					null,
					null,
					$advanced
				);
				$offerId = (int) $db->getLastInsertedId();
			} catch (Throwable $e) {
				self::logDecision($db, 0, $clubId, $playerId, 0, 'skipped', 'transferroom_offer', 'Offizielles Angebot aus Interesse konnte nicht erstellt werden', array(
					'decision' => 'offer_creation_failed',
					'error' => substr($e->getMessage(), 0, 180),
					'request_id' => (int) $row['request_id'],
					'suggestion_id' => (int) $row['id'],
				));
				self::releaseLock($db, $lockKey, $token);
				continue;
			}
			if ($offerId > 0 && AiTransferRoomService::markSuggestionOfferCreated($db, (int) $row['id'], $clubId, $offerId)) {
				$created++;
				self::logDecision($db, 0, $clubId, $playerId, 0, 'info', 'transferroom_offer', 'Aus dem besten interessanten Vorschlag wurde ein offizielles Angebot', array(
					'decision' => 'offer_created',
					'request_id' => (int) $row['request_id'],
					'suggestion_id' => (int) $row['id'],
					'offer_id' => $offerId,
					'score' => (int) $row['matching_score'],
					'amount' => $amount,
					'immediate_cost' => $immediateCost,
					'installment_seasons' => (int) ($terms['installment_seasons'] ?? 1),
					'loan_fee' => (int) ($terms['loan_fee'] ?? 0),
					'loan' => $isLoan ? 1 : 0,
				));
			}
			self::releaseLock($db, $lockKey, $token);
		}
		$q->free();
		return $created;
	}

	private static function _runSales(WebSoccer $websoccer, DbConnection $db, $jobKey, $runId) {
		$result = array('job' => $jobKey, 'clubs' => 0, 'actions' => 0, 'errors' => 0, 'skipped' => 0);
		$limit = AiTransferConfigService::jobMaxActions($jobKey);
		foreach (self::_clubIds($db, $jobKey) as $clubId) {
			if ($result['actions'] >= $limit || !AiTransferClubGuard::isAiControlledClub($db, $clubId, $websoccer)) {
				continue;
			}
			$profile = AiTransferClubProfileService::ensureProfile($db, $clubId);
			$sale = AiTransferSellService::processSellDecisions($websoccer, $db, $clubId, $profile);
			$listed = (int) ($sale['listed'] ?? 0);
			$result['clubs']++;
			$result['actions'] += min($listed, max(0, $limit - $result['actions']));
			self::logDecision($db, $runId, $clubId, 0, 0, 'info', 'sale_review', 'Verkaufsstatus des Kaders geprüft', $sale);
		}
		return $result;
	}

	private static function _runNegotiations(WebSoccer $websoccer, DbConnection $db, $jobKey, $runId) {
		$neg = AiTransferNegotiationService::processAllPendingIncomingOffers($websoccer, $db);
		$buyerNeg = AiTransferNegotiationService::processAllPendingAiBuyerOffers($websoccer, $db);
		foreach (array('accepted', 'rejected', 'countered', 'completed', 'errors') as $key) {
			$neg[$key] = (int) ($neg[$key] ?? 0) + (int) ($buyerNeg[$key] ?? 0);
		}
		$actions = (int) ($neg['accepted'] ?? 0) + (int) ($neg['rejected'] ?? 0)
			+ (int) ($neg['countered'] ?? 0) + (int) ($neg['completed'] ?? 0);
		self::logDecision($db, $runId, 0, 0, 0, 'info', 'negotiation', 'Offene Verhandlungen verarbeitet', $neg);
		return array('job' => $jobKey, 'clubs' => 0, 'actions' => $actions, 'errors' => (int) ($neg['errors'] ?? 0), 'skipped' => 0);
	}

	private static function _runChains(WebSoccer $websoccer, DbConnection $db, $jobKey, $runId) {
		$result = array('job' => $jobKey, 'clubs' => 0, 'actions' => 0, 'errors' => 0, 'skipped' => 0);
		foreach (self::_clubIds($db, $jobKey) as $clubId) {
			if (!AiTransferClubGuard::isAiControlledClub($db, $clubId, $websoccer)) {
				continue;
			}
			$needs = AiTransferChainService::getActiveChainNeeds($db, $clubId);
			$result['clubs']++;
			$result['actions'] += count($needs);
			foreach ($needs as $need) {
				self::_persistChainNeed($db, $clubId, $need, $runId);
			}
		}
		return $result;
	}

	private static function _runCleanup(DbConnection $db, $jobKey, $runId) {
		$now = getNowAsTimestamp();
		$actions = 0;
		$queries = array(
			"DELETE FROM `ai_transfer_locks` WHERE expires_at < " . (int) $now,
			"DELETE FROM `ai_transfer_cooldowns` WHERE expires_at < " . (int) $now,
			"UPDATE `ai_transfer_needs` SET status = 'expired', updated_at = " . (int) $now
				. " WHERE status IN ('detected','observing','active') AND expires_at > 0 AND expires_at < " . (int) $now,
			"UPDATE `transferroom_request` SET status = 'expired', updated_at = " . (int) $now
				. " WHERE status IN ('active','reviewing') AND deadline_ts > 0 AND deadline_ts < " . (int) $now,
			"UPDATE `transferroom_suggestion` SET status = 'expired', updated_at = " . (int) $now
				. " WHERE status IN ('submitted','open','reviewing') AND deadline_ts > 0 AND deadline_ts < " . (int) $now,
		);
		foreach ($queries as $sql) {
			if (@$db->connection->query($sql)) {
				$actions += max(0, (int) $db->connection->affected_rows);
			}
		}
		self::logDecision($db, $runId, 0, 0, 0, 'info', 'cleanup', 'Abgelaufene KI-Transferdaten bereinigt', array('rows' => $actions));
		return array('job' => $jobKey, 'clubs' => 0, 'actions' => $actions, 'errors' => 0, 'skipped' => 0);
	}

	private static function _persistNeeds(DbConnection $db, $clubId, array $analysis, $runId) {
		$now = getNowAsTimestamp();
		$ttl = AiTransferConfigService::targetTtlSeconds();
		$seen = array();
		foreach ((array) ($analysis['needs'] ?? array()) as $need) {
			$position = substr((string) ($need['group'] ?? ''), 0, 8);
			$type = substr((string) ($need['need_type'] ?? 'quantity'), 0, 24);
			if ($position === '') {
				continue;
			}
			$key = $position . '|' . $type;
			$seen[$key] = true;
			$priority = self::_priorityWithClubVariation((int) ($need['priority_score'] ?? 0), $clubId, $position, $type, 0);
			$reasonPayload = array(
				'reason' => (string) ($need['reason'] ?? ''),
				'label' => (string) ($need['label'] ?? ''),
				'squad_count' => (int) ($analysis['squad_count'] ?? 0),
				'avg_age' => (float) ($analysis['avg_age'] ?? 0),
				'competition_load' => (int) ($analysis['competition_load'] ?? 1),
				'preferred_transfer_type' => (string) ($need['preferred_transfer_type'] ?? ''),
			);
			if (!empty($need['context']) && is_array($need['context'])) {
				$reasonPayload['context'] = $need['context'];
			}
			$reasonData = json_encode($reasonPayload);
			$q = @$db->connection->query(
				"SELECT id,status FROM `ai_transfer_needs` WHERE club_id = " . (int) $clubId
				. " AND position = '" . self::_esc($db, $position) . "'"
				. " AND need_type = '" . self::_esc($db, $type) . "'"
				. " AND status IN ('detected','observing','active','negotiating') LIMIT 1"
			);
			$row = $q ? $q->fetch_array() : null;
			if ($q) {
				$q->free();
			}
			$status = $priority >= AiTransferConfigService::needScoreForAction() ? 'active' : 'observing';
			if ($row) {
				$db->queryUpdate(array(
					'priority' => (string) $priority,
					'reason_data' => $reasonData === false ? '{}' : $reasonData,
					'status' => ((string) $row['status'] === 'negotiating' ? 'negotiating' : $status),
					'updated_at' => (string) $now,
					'expires_at' => (string) ($now + $ttl),
				), 'ai_transfer_needs', 'id = %d', (int) $row['id']);
				$needId = (int) $row['id'];
			} else {
				$db->queryInsert(array(
					'club_id' => (string) (int) $clubId,
					'position' => $position,
					'need_type' => $type,
					'priority' => (string) $priority,
					'reason_data' => $reasonData === false ? '{}' : $reasonData,
					'status' => $status,
					'source' => 'squad_analysis',
					'created_at' => (string) $now,
					'updated_at' => (string) $now,
					'expires_at' => (string) ($now + $ttl),
				), 'ai_transfer_needs');
				$needId = (int) $db->getLastInsertedId();
			}
			self::logDecision($db, $runId, $clubId, 0, $needId, 'info', 'need_detected', 'Kaderbedarf analysiert', array(
				'position' => $position,
				'type' => $type,
				'priority' => $priority,
				'reason' => (string) ($need['reason'] ?? ''),
				'explanation' => (string) ($need['label'] ?? ''),
				'preferred_transfer_type' => (string) ($need['preferred_transfer_type'] ?? ''),
			));
		}
		$q = @$db->connection->query(
			"SELECT id,position,need_type FROM `ai_transfer_needs` WHERE club_id = " . (int) $clubId
			. " AND source = 'squad_analysis' AND status IN ('detected','observing','active')"
		);
		if ($q) {
			while ($row = $q->fetch_array()) {
				if (!isset($seen[(string) $row['position'] . '|' . (string) $row['need_type']])) {
					self::_setNeedStatus($db, (int) $row['id'], 'resolved');
				}
			}
			$q->free();
		}
	}

	private static function _persistChainNeed(DbConnection $db, $clubId, array $need, $runId) {
		$position = substr((string) ($need['group'] ?? ''), 0, 8);
		if ($position === '') {
			return;
		}
		$now = getNowAsTimestamp();
		$priority = self::_priorityWithClubVariation((int) ($need['priority_score'] ?? 80), $clubId, $position, 'replacement', (int) ($need['player_id'] ?? 0));
		$reasonData = json_encode(array(
			'reason' => (string) ($need['reason'] ?? 'replacement_chain'),
			'label' => (string) ($need['label'] ?? 'Ersatzbedarf nach Abgang'),
			'trigger_player_id' => (int) ($need['player_id'] ?? 0),
			'min_strength' => (int) ($need['min_strength'] ?? 55),
		));
		$q = @$db->connection->query(
			"SELECT id FROM `ai_transfer_needs` WHERE club_id = " . (int) $clubId
			. " AND position = '" . self::_esc($db, $position) . "' AND source = 'transfer_chain'"
			. " AND status IN ('detected','active','negotiating') LIMIT 1"
		);
		$row = $q ? $q->fetch_array() : null;
		if ($q) {
			$q->free();
		}
		if ($row) {
			$needId = (int) $row['id'];
			$db->queryUpdate(array(
				'priority' => (string) $priority,
				'reason_data' => $reasonData === false ? '{}' : $reasonData,
				'updated_at' => (string) $now,
				'expires_at' => (string) ($now + AiTransferChainService::chainTtlSeconds()),
			), 'ai_transfer_needs', 'id = %d', $needId);
		} else {
			$db->queryInsert(array(
				'club_id' => (string) (int) $clubId,
				'position' => $position,
				'need_type' => 'replacement',
				'priority' => (string) $priority,
				'reason_data' => $reasonData === false ? '{}' : $reasonData,
				'status' => 'active',
				'source' => 'transfer_chain',
				'created_at' => (string) $now,
				'updated_at' => (string) $now,
				'expires_at' => (string) ($now + AiTransferChainService::chainTtlSeconds()),
			), 'ai_transfer_needs');
			$needId = (int) $db->getLastInsertedId();
		}
		self::logDecision($db, $runId, $clubId, (int) ($need['player_id'] ?? 0), $needId, 'info', 'transfer_chain_need', 'Transferkette als priorisierter Ersatzbedarf gespeichert', array(
			'position' => $position,
			'priority' => $priority,
		));
	}

	private static function _priorityWithClubVariation($basePriority, $clubId, $position, $needType, $playerId = 0) {
		$basePriority = max(0, min(100, (int) $basePriority));
		$seed = (string) (int) $clubId . '|' . (string) $position . '|' . (string) $needType . '|' . (int) $playerId;
		$hash = sprintf('%u', crc32($seed));
		$variation = ((int) $hash % 17) - 8;
		return max(0, min(100, $basePriority + $variation));
	}

	private static function _setNeedStatus(DbConnection $db, $needId, $status) {
		$db->queryUpdate(array(
			'status' => substr((string) $status, 0, 16),
			'updated_at' => (string) getNowAsTimestamp(),
		), 'ai_transfer_needs', 'id = %d', (int) $needId);
	}

	private static function _clubIds(DbConnection $db, $jobKey) {
		return AiTransferClubProfileService::listAiClubIds($db, AiTransferConfigService::jobClubsPerRun($jobKey), 0, 0);
	}

	private static function _startRun(DbConnection $db, $jobKey) {
		$now = getNowAsTimestamp();
		$db->queryInsert(array(
			'job_key' => $jobKey,
			'status' => 'running',
			'clubs_processed' => '0',
			'actions_created' => '0',
			'error_count' => '0',
			'result_data' => '{}',
			'started_at' => (string) $now,
			'finished_at' => '0',
		), 'ai_transfer_job_runs');
		$id = (int) $db->getLastInsertedId();
		@$db->connection->query(
			"INSERT INTO `ai_transfer_jobs` (job_key,enabled,last_run_at,next_run_at,last_status,last_error,updated_at)"
			. " VALUES ('" . self::_esc($db, $jobKey) . "',1," . (int) $now . ",0,'running',''," . (int) $now . ")"
			. " ON DUPLICATE KEY UPDATE last_run_at=VALUES(last_run_at),last_status='running',last_error='',updated_at=VALUES(updated_at)"
		);
		return $id;
	}

	private static function _finishRun(DbConnection $db, $runId, $jobKey, $status, array $result, $error) {
		$now = getNowAsTimestamp();
		$json = json_encode($result);
		$db->queryUpdate(array(
			'status' => $status,
			'clubs_processed' => (string) (int) ($result['clubs'] ?? 0),
			'actions_created' => (string) (int) ($result['actions'] ?? 0),
			'error_count' => (string) (int) ($result['errors'] ?? 0),
			'result_data' => $json === false ? '{}' : $json,
			'finished_at' => (string) $now,
		), 'ai_transfer_job_runs', 'id = %d', (int) $runId);
		@$db->connection->query(
			"UPDATE `ai_transfer_jobs` SET last_status = '" . self::_esc($db, $status)
			. "', last_error = '" . self::_esc($db, substr((string) $error, 0, 255))
			. "', updated_at = " . (int) $now . " WHERE job_key = '" . self::_esc($db, $jobKey) . "'"
		);
	}

	private static function _loadDependencies() {
		$files = array(
			'AiTransferConfigService',
			'AiTransferSchemaService',
			'AiTransferClubGuard',
			'AiTransferClubProfileService',
			'AiTransferSquadAnalysisService',
			'AiTransferRoomService',
			'AiTransferMarketService',
			'AiTransferOfferBuilderService',
			'AiTransferSellService',
			'AiTransferNegotiationService',
			'AiTransferChainService',
		);
		foreach ($files as $class) {
			if (!class_exists($class)) {
				require_once dirname(__FILE__) . '/' . $class . '.class.php';
			}
		}
	}

	private static function _cleanKey($value) {
		return preg_replace('/[^a-z0-9_]/', '', strtolower((string) $value));
	}

	private static function _lockKey($value) {
		return substr(preg_replace('/[^a-zA-Z0-9:_-]/', '', (string) $value), 0, 160);
	}

	private static function _esc(DbConnection $db, $value) {
		return $db->connection->real_escape_string((string) $value);
	}
}
