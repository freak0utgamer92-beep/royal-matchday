<?php

/**
 * Idempotently orchestrated projections for transfer.completed.v1.
 */
class TransferCompletedEventHandlerService {
	const H_AI_REVIEW = 'transfer.ai-review';
	const H_MANAGER_MISSION = 'transfer.manager-mission';
	const H_TRADE_BADGES = 'transfer.trade-badges';
	const H_NEWS = 'transfer.news-magazine';
	const H_MEDIA_CENTER = 'transfer.media-center';
	const H_SOCIAL = 'transfer.social-feed';
	const H_SOCIAL_POST = 'transfer.official-social-post';
	const H_FAN_FORUM = 'transfer.fan-forum';
	const H_VETERAN_JOIN = 'transfer.veteran-join';
	const H_REPUTATION = 'transfer.player-reputation';
	const H_EXTERNAL_FORUM = 'transfer.external-forum';
	const H_STOCKMARKET = 'transfer.stockmarket';
	const H_FAN_ECOSYSTEM = 'transfer.fan-ecosystem';
	const H_PLUGIN_EVENT = 'transfer.plugin-event';

	public static function getHandlerKeys(array $payload) {
		$keys = array();
		if (!empty($payload['run_ai_review'])) $keys[] = self::H_AI_REVIEW;
		if (!empty($payload['run_manager_mission']) && empty($payload['is_loan'])
				&& (int) $payload['seller_user_id'] > 0 && (int) $payload['amount'] > 0) {
			$keys[] = self::H_MANAGER_MISSION;
		}
		if (!empty($payload['award_users'])) $keys[] = self::H_TRADE_BADGES;
		if (!empty($payload['publish_news'])) $keys[] = self::H_NEWS;
		if (!empty($payload['publish_news'])) $keys[] = self::H_MEDIA_CENTER;
		if (!empty($payload['mark_social_accepted'])) $keys[] = self::H_SOCIAL;
		if (!empty($payload['publish_social_post'])) $keys[] = self::H_SOCIAL_POST;
		if (!empty($payload['run_fan_forum'])) $keys[] = self::H_FAN_FORUM;
		if (!empty($payload['run_veteran_join'])) $keys[] = self::H_VETERAN_JOIN;
		if (!empty($payload['run_reputation'])) $keys[] = self::H_REPUTATION;
		if (!empty($payload['publish_external_forum'])) $keys[] = self::H_EXTERNAL_FORUM;
		if (empty($payload['is_loan']) && (int) $payload['amount'] > 0) $keys[] = self::H_STOCKMARKET;
		$keys[] = self::H_FAN_ECOSYSTEM;
		$keys[] = self::H_PLUGIN_EVENT;
		return $keys;
	}

	public static function handle(WebSoccer $websoccer, DbConnection $db, $handlerKey, array $payload) {
		switch ((string) $handlerKey) {
			case self::H_AI_REVIEW:
				self::handleAiReview($websoccer, $db, $payload);
				return;
			case self::H_MANAGER_MISSION:
				self::handleManagerMission($websoccer, $db, $payload);
				return;
			case self::H_TRADE_BADGES:
				self::handleTradeBadges($websoccer, $db, $payload);
				return;
			case self::H_NEWS:
				self::handleNews($websoccer, $db, $payload);
				return;
			case self::H_MEDIA_CENTER:
				self::handleMediaCenter($db, $payload);
				return;
			case self::H_SOCIAL:
				self::handleSocial($websoccer, $db, $payload);
				return;
			case self::H_SOCIAL_POST:
				self::handleOfficialSocialPost($websoccer, $db, $payload);
				return;
			case self::H_FAN_FORUM:
				self::handleFanForum($websoccer, $db, $payload);
				return;
			case self::H_VETERAN_JOIN:
				self::handleVeteranJoin($websoccer, $db, $payload);
				return;
			case self::H_REPUTATION:
				self::handleReputation($db, $payload);
				return;
			case self::H_EXTERNAL_FORUM:
				self::handleExternalForum($websoccer, $db, $payload);
				return;
			case self::H_STOCKMARKET:
				StockMarketService::applyTransferImpact(
					$db,
					(int) $payload['buyer_club_id'],
					(int) $payload['seller_club_id'],
					(int) $payload['player_id'],
					(int) $payload['amount'],
					(string) $payload['player_name']
				);
				return;
			case self::H_FAN_ECOSYSTEM:
				if (class_exists('FanEcosystemService')) {
					FanEcosystemService::recordTransferEvent($db, $payload);
				}
				return;
			case self::H_PLUGIN_EVENT:
				self::handlePluginEvent($websoccer, $db, $payload);
				return;
		}
		throw new RuntimeException('Unknown transfer event handler: ' . $handlerKey);
	}

	private static function handleAiReview(WebSoccer $websoccer, DbConnection $db, array $p) {
		if (!class_exists('AiTransferJobService')) {
			return;
		}
		AiTransferJobService::onTransferCompleted(
			$websoccer,
			$db,
			(int) $p['buyer_club_id'],
			(int) $p['player_id'],
			(int) $p['offer_id']
		);
	}

	private static function handleManagerMission(WebSoccer $websoccer, DbConnection $db, array $p) {
		if (!class_exists('ManagerMissionService')) {
			return;
		}
		ManagerMissionService::onPlayerSold(
			$websoccer,
			$db,
			(int) $p['seller_user_id'],
			(int) $p['seller_club_id'],
			(int) $p['amount']
		);
	}

	private static function handleTradeBadges(WebSoccer $websoccer, DbConnection $db, array $p) {
		if (!class_exists('TransfermarketDataService')) {
			return;
		}
		if ((int) $p['buyer_user_id'] > 0) {
			TransfermarketDataService::awardUserForTrades($websoccer, $db, (int) $p['buyer_user_id']);
		}
		if ((int) $p['seller_user_id'] > 0) {
			TransfermarketDataService::awardUserForTrades($websoccer, $db, (int) $p['seller_user_id']);
		}
	}

	private static function handleNews(WebSoccer $websoccer, DbConnection $db, array $p) {
		if (!class_exists('NewsmagazineService')) {
			return;
		}
		NewsmagazineService::appendTransferArticleToLatestIssue(
			$websoccer,
			$db,
			(int) $p['buyer_club_id'],
			(int) $p['seller_club_id'],
			(string) $p['player_name'],
			(int) $p['amount'],
			!empty($p['is_loan']),
			(int) $p['player_id']
		);
	}

	private static function handleMediaCenter(DbConnection $db, array $p) {
		if (!class_exists('MediaEventService')) {
			return;
		}
		$p['action'] = 'transfer_completed';
		$p['target_club_id'] = (int) $p['buyer_club_id'];
		$p['occurred_at'] = getNowAsTimestamp();
		MediaEventService::publishTransferAction($db, $p);
	}

	private static function handleSocial(WebSoccer $websoccer, DbConnection $db, array $p) {
		if (!class_exists('SocialFeedDataService')) {
			return;
		}
		SocialFeedDataService::markRealTransferAccepted(
			$websoccer,
			$db,
			(int) $p['player_id'],
			(int) $p['seller_club_id'],
			(int) $p['buyer_club_id']
		);
	}

	private static function handleOfficialSocialPost(WebSoccer $websoccer, DbConnection $db, array $p) {
		if (!class_exists('SocialFeedDataService')) {
			return;
		}
		$buyerName = trim((string) ($p['buyer_team_name'] ?? ''));
		$sellerName = trim((string) ($p['seller_team_name'] ?? ''));
		if (($buyerName === '' || $sellerName === '') && class_exists('TeamsDataService')) {
			if ($buyerName === '') {
				$buyer = TeamsDataService::getTeamSummaryById($websoccer, $db, (int) $p['buyer_club_id']);
				$buyerName = is_array($buyer) ? (string) (isset($buyer['team_name']) ? $buyer['team_name'] : '') : '';
			}
			if ($sellerName === '' && (int) $p['seller_club_id'] > 0) {
				$seller = TeamsDataService::getTeamSummaryById($websoccer, $db, (int) $p['seller_club_id']);
				$sellerName = is_array($seller) ? (string) (isset($seller['team_name']) ? $seller['team_name'] : '') : '';
			}
		}
		$playerName = trim((string) $p['player_name']);
		$text = !empty($p['is_loan']) ? 'Leihe bestätigt: ' : 'Transfer bestätigt: ';
		$text .= $playerName . ' wechselt';
		if ($sellerName !== '') $text .= ' von ' . $sellerName;
		if ($buyerName !== '') $text .= ' zu ' . $buyerName;
		$text .= '.';
		$link = $websoccer->getInternalUrl('player','id=' . (int) $p['player_id'] . '&transfer=' . (int) $p['transfer_id'],true);
		SocialFeedDataService::createSystemPost($db,(int) $p['buyer_club_id'],$text,$link,'Zum Spielerprofil','club_news',true);
		if ((int) $p['seller_club_id'] > 0 && (int) $p['seller_club_id'] !== (int) $p['buyer_club_id']) {
			$farewell = !empty($p['is_loan'])
				? $sellerName . ' verleiht ' . $playerName . ' an ' . $buyerName . '.'
				: $sellerName . ' verabschiedet ' . $playerName . '. Der Spieler wechselt zu ' . $buyerName . '.';
			SocialFeedDataService::createSystemPost($db,(int) $p['seller_club_id'],$farewell,$link,'Zum Spielerprofil','club_news',true);
		}
	}

	private static function handleFanForum(WebSoccer $websoccer, DbConnection $db, array $p) {
		if (!class_exists('FanForumService')) {
			return;
		}
		FanForumService::onTransferCompleted(
			$websoccer,
			$db,
			(int) $p['transfer_id'],
			(int) $p['buyer_club_id'],
			(int) $p['seller_club_id'],
			(string) $p['player_name'],
			(int) $p['amount'],
			!empty($p['is_loan'])
		);
	}

	private static function handleVeteranJoin(WebSoccer $websoccer, DbConnection $db, array $p) {
		if (!class_exists('VeteranImpactService')) {
			return;
		}
		VeteranImpactService::onPlayerJoinedClub(
			$websoccer,
			$db,
			(int) $p['player_id'],
			(int) $p['buyer_club_id'],
			(int) $p['transfer_id'],
			!empty($p['is_loan']),
			(string) $p['player_name']
		);
	}

	private static function handleReputation(DbConnection $db, array $p) {
		if (!class_exists('PlayerReputationService')) {
			return;
		}
		PlayerReputationService::ensureSchema($db);
		PlayerReputationService::refreshForPlayer($db, (int) $p['player_id']);
	}

	private static function handleExternalForum(WebSoccer $websoccer, DbConnection $db, array $p) {
		if (!class_exists('TransferForumPublisherService')) {
			return;
		}
		TransferForumPublisherService::publish($websoccer, $db, array(
			'transferId' => (int) $p['transfer_id'],
			'isLoan' => !empty($p['is_loan']) ? 1 : 0,
			'playerName' => (string) $p['player_name'],
			'playerId' => (int) $p['player_id'],
			'amount' => (int) $p['amount'],
			'sellerClubId' => (int) $p['seller_club_id'],
			'buyerClubId' => (int) $p['buyer_club_id'],
			'sellerTeamName' => (string) $p['seller_team_name'],
			'buyerTeamName' => (string) $p['buyer_team_name'],
			'loanFee' => (int) $p['loan_fee'],
			'loanBuyOptionPrice' => (int) $p['loan_buy_option_price'],
			'loanBuyObligation' => (string) $p['loan_buy_obligation'],
			'loanBuyObligationPrice' => (int) $p['loan_buy_obligation_price'],
			'loanSeasons' => (int) $p['loan_seasons'],
			'loanSalarySharePct' => (int) $p['loan_salary_share_pct'],
			'loanMinPlayPct' => (int) $p['loan_min_play_pct'],
			'contract_release_clause' => (int) $p['contract_release_clause'],
			'resale_bonus_pct' => (int) $p['resale_bonus_pct'],
			'performance_metric' => (string) $p['performance_metric'],
			'performance_target' => (int) $p['performance_target'],
			'performance_bonus_amount' => (int) $p['performance_bonus_amount'],
			'installment_seasons' => max(1, (int) $p['installment_seasons']),
			'exchangePlayerNames' => $p['exchange_player_names']
		));
	}

	private static function handlePluginEvent(WebSoccer $websoccer, DbConnection $db, array $p) {
		if (!class_exists('PluginMediator') || !class_exists('TransferCompletedEvent')) {
			return;
		}
		$i18n = I18n::getInstance(getConfig('supported_languages'));
		PluginMediator::dispatchEvent(new TransferCompletedEvent($websoccer, $db, $i18n, $p));
	}
}

?>
