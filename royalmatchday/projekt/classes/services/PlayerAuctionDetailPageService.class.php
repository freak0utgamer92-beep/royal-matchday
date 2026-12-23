<?php
/**
 * Spieler-Auktion: Detailseite (Hero, Gebote, Historie, Attribute).
 */
class PlayerAuctionDetailPageService {

	/**
	 * @return array<string,mixed>
	 */
	public static function buildDetailData(WebSoccer $websoccer, DbConnection $db, I18n $i18n, $auctionId) {
		PlayerAuctionDataService::activateScheduledAuctions($websoccer, $db);

		$teamId = (int) $websoccer->getUser()->getClubId($websoccer, $db);
		if ($teamId < 1) {
			throw new Exception(getMessage('feature_requires_team'));
		}

		$auctionId = (int) $auctionId;
		if ($auctionId < 1) {
			throw new Exception(getMessage('player_auction_err_not_found'));
		}

		$auction = PlayerAuctionDataService::getAuctionById($websoccer, $db, $auctionId);
		if (!$auction) {
			throw new Exception(getMessage('player_auction_err_not_found'));
		}

		$player = PlayersDataService::getPlayerById($websoccer, $db, (int) $auction['player_id']);
		if (!isset($player['player_id'])) {
			throw new Exception(getMessage('player_auction_err_player'));
		}
		$actualSellerTeamId = (int) ($player['team_id'] ?? 0);
		$auctionPicture = trim((string) ($auction['picture'] ?? ''));
		$undercoverVisibility = PlayerAuctionDataService::getUndercoverVisibility($auction);
		$undercoverAgeRange = max(16, (int) ($player['player_age'] ?? 0) - 2) . '–' . ((int) ($player['player_age'] ?? 0) + 2);
		$undercoverStrengthRange = max(1, (int) ($player['player_strength'] ?? 0) - 3) . '–' . min(99, (int) ($player['player_strength'] ?? 0) + 3);
		if (!empty($undercoverVisibility['is_undercover'])) {
			if (empty($undercoverVisibility['player'])) {
				$auctionPicture = '';
				$player['player_firstname'] = '';
				$player['player_lastname'] = '';
				$player['player_pseudonym'] = '';
				$player['player_picture'] = '';
				$player['player_groesse'] = 0;
				$player['player_starker_fuss'] = '';
			}
			if (empty($undercoverVisibility['nation'])) {
				$player['player_nationality'] = '';
			}
			if (empty($undercoverVisibility['club'])) {
				$player['team_id'] = 0;
				$player['team_name'] = 'Verein verdeckt';
			}
			if (empty($undercoverVisibility['strength'])) {
				$player['player_strength'] = 0;
				$player['player_strength_technique'] = 0;
				$player['player_strength_freshness'] = 0;
				$player['player_strength_stamina'] = 0;
				$player['player_strength_satisfaction'] = 0;
				$player['player_marketvalue'] = 0;
				$player['player_contract_salary'] = 0;
				for ($hiddenIndex = 1; $hiddenIndex <= 8; $hiddenIndex++) {
					$player['player_pa_' . $hiddenIndex] = 0;
				}
			}
		}

		if (class_exists('PlayerAttributeDefinitionService')) {
			$row = array('position_main' => isset($player['player_position_main']) ? $player['player_position_main'] : '');
			for ($pai = 1; $pai <= 8; $pai++) {
				$pk = 'player_pa_' . $pai;
				$row['pa_' . $pai] = isset($player[$pk]) ? $player[$pk] : 50;
			}
			$player['player_attribute_rows'] = PlayerAttributeDefinitionService::getAttributeSlotDisplayRows($row);
		} else {
			$player['player_attribute_rows'] = array();
		}

		foreach ($player['player_attribute_rows'] as &$attrRow) {
			$v = (int) ($attrRow['value'] ?? 0);
			if ($v >= 75) {
				$attrRow['bar_tier'] = 'strong';
			} elseif ($v >= 50) {
				$attrRow['bar_tier'] = 'good';
			} else {
				$attrRow['bar_tier'] = 'weak';
			}
		}
		unset($attrRow);

		$attributeCategories = self::_buildAttributeCategories($player);
		if (!empty($undercoverVisibility['is_undercover']) && empty($undercoverVisibility['strength'])) {
			$attributeCategories = array();
		}

		$high = PlayerAuctionDataService::getCurrentHighAmount($websoccer, $db, $auctionId);
		$bidRange = PlayerAuctionDataService::getBidAmountRange($auction, $high);
		$minEff = (int) $bidRange['min_step'];
		$maxEff = (int) $bidRange['max_step'];
		$nextMin = (int) $bidRange['min'];
		$nextMax = (int) $bidRange['max'];

		$leading = PlayerAuctionDataService::getLeadingBidderTeamDisplay($websoccer, $db, $auction);
		$leadingTeamId = (int) $leading['team_id'];
		$leadingTeamName = (string) $leading['team_name'];
		$leadingTeamLogo = '';
		if ($leadingTeamId > 0) {
			$lt = TeamsDataService::getTeamSummaryById($websoccer, $db, $leadingTeamId);
			$leadingTeamLogo = isset($lt['team_picture']) ? (string) $lt['team_picture'] : '';
		}

		$user = $websoccer->getUser();
		$now = (int) getNowAsTimestamp();
		$userIsLeading = ($auction['status'] === 'active' && $leadingTeamId > 0 && $leadingTeamId === $teamId);
		$statusKey = self::_userStatusKey($auction, $db, $teamId, (int) $user->id, $now);

		$bidCount = 0;
		$lastBidTs = 0;
		$bcRes = $db->querySelect('COUNT(*) AS c, MAX(created_ts) AS last_ts', 'player_auction_bid', 'auction_id = %d', $auctionId, 1);
		if ($bcRow = $bcRes->fetch_array()) {
			$bidCount = (int) ($bcRow['c'] ?? 0);
			$lastBidTs = (int) ($bcRow['last_ts'] ?? 0);
		}
		$bcRes->free();

		$myLastBid = 0;
		$mb = $db->querySelect('amount', 'player_auction_bid', 'auction_id = %d AND user_id = %d ORDER BY id DESC', array($auctionId, $user->id), 1);
		if ($mbRow = $mb->fetch_array()) {
			$myLastBid = (int) ($mbRow['amount'] ?? 0);
		}
		$mb->free();

		$teamBudget = 0;
		$teamSummary = TeamsDataService::getTeamSummaryById($websoccer, $db, $teamId);
		if (is_array($teamSummary) && isset($teamSummary['team_budget'])) {
			$teamBudget = (int) $teamSummary['team_budget'];
		}
		$availableBudget = $teamBudget;
		if ($leadingTeamId === $teamId && (int) ($auction['escrow_amount'] ?? 0) > 0) {
			$availableBudget += (int) $auction['escrow_amount'];
		}

		$sellerLogo = '';
		$sellerTeamId = (int) ($player['team_id'] ?? 0);
		if ($sellerTeamId > 0) {
			$st = TeamsDataService::getTeamSummaryById($websoccer, $db, $sellerTeamId);
			$sellerLogo = isset($st['team_picture']) ? (string) $st['team_picture'] : '';
		}

		$cardStats = array();
		if (class_exists('TransfermarketPresentationService')) {
			$cardStats = TransfermarketPresentationService::computeCardStats(array(
				'strength' => (int) ($player['player_strength'] ?? 0),
				'strength_technique' => (int) ($player['player_strength_technique'] ?? 0),
				'strength_freshness' => (int) ($player['player_strength_freshness'] ?? 0),
				'strength_stamina' => (int) ($player['player_strength_stamina'] ?? 0),
				'strength_satisfaction' => (int) ($player['player_strength_satisfaction'] ?? 0),
				'position' => (string) ($player['player_position'] ?? ''),
			));
		}

		$playstyleLabels = array();
		if (class_exists('PlayerPlayingStyleService') && PlayerPlayingStyleService::isEnabled()) {
			$psRow = array();
			for ($i = 1; $i <= 3; $i++) {
				$k = 'player_ps_' . $i;
				if (isset($player[$k])) {
					$psRow['ps_' . $i] = $player[$k];
				}
			}
			$ids = PlayerPlayingStyleService::fromDbRow($psRow);
			$playstyleLabels = PlayerPlayingStyleService::labelsForIds($ids);
		}
		if (!empty($undercoverVisibility['is_undercover']) && empty($undercoverVisibility['strength'])) {
			$cardStats = array();
			$playstyleLabels = array();
		}

		$countdown = PlayerAuctionsPageService::buildCountdownMeta($auction, $now);
		$cdDays = (int) floor($countdown['seconds'] / 86400);
		$cdRem = $countdown['seconds'] % 86400;
		$countdown['days'] = $cdDays;
		$countdown['hours_display'] = (int) floor($cdRem / 3600);
		$countdown['minutes_display'] = (int) floor(($cdRem % 3600) / 60);
		$countdown['seconds_display'] = (int) ($cdRem % 60);
		$endTs = (int) ($auction['end_ts'] ?? 0);
		$startTs = (int) ($auction['start_ts'] ?? 0);
		$padEndFormatted = $endTs > 0 ? $websoccer->getFormattedDatetime($endTs) : '';
		$padStartFormatted = $startTs > 0 ? $websoccer->getFormattedDatetime($startTs) : '';

		$historyPayload = PlayerAuctionsPageService::buildBidHistoryPayload($websoccer, $db, $i18n, $auctionId);
		$bidHistory = isset($historyPayload['bids']) ? $historyPayload['bids'] : array();

		$displayName = self::_playerDisplayName($player);
		if (!empty($undercoverVisibility['is_undercover']) && empty($undercoverVisibility['player'])) {
			$displayName = 'Undercover-Spieler';
		}
		$positionLabel = self::_positionLabel($i18n, $player);
		$isTopPlayer = ((int) ($player['player_strength'] ?? 0)) >= 75;

		$natFile = '';
		if (class_exists('PlayersDataService') && !empty($player['player_nationality'])) {
			$natFile = PlayersDataService::getFlagFilename($player['player_nationality']);
		}

		if ($availableBudget > 0 && $availableBudget < $nextMax) {
			$nextMax = $availableBudget;
		}
		$canBid = ($auction['status'] === 'active' && $now >= (int) $auction['start_ts'] && $now < (int) $auction['end_ts']);
		if ($availableBudget > 0 && $availableBudget < $nextMin) {
			$canBid = false;
		}
		$suggestedBid = $nextMin;

		return array(
			'auction' => $auction,
			'player' => $player,
			'pad_display_name' => $displayName,
			'pad_auction_picture' => $auctionPicture,
			'pad_undercover_visibility' => $undercoverVisibility,
			'pad_undercover_age_range' => $undercoverAgeRange,
			'pad_undercover_strength_range' => $undercoverStrengthRange,
			'pad_is_own_player' => ($actualSellerTeamId > 0 && $actualSellerTeamId === $teamId),
			'pad_position_label' => $positionLabel,
			'pad_is_top' => $isTopPlayer,
			'pad_seller_logo' => $sellerLogo,
			'pad_nationality_file' => $natFile,
			'pad_card_stats' => $cardStats,
			'pad_playstyle_labels' => $playstyleLabels,
			'pad_attribute_categories' => $attributeCategories,
			'high_amount' => $high,
			'min_effective' => $minEff,
			'max_effective' => $maxEff,
			'next_min_bid' => $nextMin,
			'next_max_bid' => $nextMax,
			'pad_suggested_bid' => $suggestedBid,
			'leading_team_id' => $leadingTeamId,
			'leading_team_name' => $leadingTeamName,
			'leading_team_logo' => $leadingTeamLogo,
			'user_is_leading' => $userIsLeading,
			'user_status_key' => $statusKey,
			'can_bid' => $canBid,
			'pad_bid_count' => $bidCount,
			'pad_last_bid_ts' => $lastBidTs,
			'pad_my_last_bid' => $myLastBid,
			'pad_team_budget' => $availableBudget,
			'pad_countdown' => $countdown,
			'pad_end_ts_formatted' => $padEndFormatted,
			'pad_start_ts_formatted' => $padStartFormatted,
			'pad_bid_history' => $bidHistory,
			'pad_status_tiles' => self::_buildStatusTiles($websoccer, $i18n, $auction, $bidCount, $lastBidTs, $now),
			'pad_watchers' => max(3, $bidCount * 2 + 7),
			'pad_poll_url' => $websoccer->getInternalActionUrl('player-auction-poll'),
			'pad_history_url' => $websoccer->getInternalActionUrl('player-auction-bid-history'),
			'pad_experience_stars' => self::_experienceStars($player),
			'pad_moral_label' => self::_moralLabel($i18n, (int) ($player['player_strength_satisfaction'] ?? 0)),
		);
	}

	/**
	 * @param array<string,mixed> $player
	 */
	private static function _playerDisplayName(array $player) {
		$kn = trim((string) ($player['player_pseudonym'] ?? ''));
		if ($kn !== '') {
			return $kn;
		}
		return trim((string) ($player['player_firstname'] ?? '') . ' ' . (string) ($player['player_lastname'] ?? ''));
	}

	/**
	 * @param array<string,mixed> $player
	 */
	private static function _positionLabel(I18n $i18n, array $player) {
		$main = trim((string) ($player['player_position_main'] ?? ''));
		$pos = (string) ($player['player_position'] ?? '');
		$posName = '';
		if ($pos === 'goaly' && $i18n->hasMessage('option_Torwart')) {
			$posName = $i18n->getMessage('option_Torwart');
		} elseif ($pos === 'defense' && $i18n->hasMessage('option_Abwehr')) {
			$posName = $i18n->getMessage('option_Abwehr');
		} elseif ($pos === 'midfield' && $i18n->hasMessage('option_Mittelfeld')) {
			$posName = $i18n->getMessage('option_Mittelfeld');
		} elseif ($pos === 'striker' && $i18n->hasMessage('option_Sturm')) {
			$posName = $i18n->getMessage('option_Sturm');
		}
		if ($main !== '' && $posName !== '') {
			return $posName . ' (' . $main . ')';
		}
		if ($main !== '') {
			return $main;
		}
		return $posName;
	}

	/**
	 * @param array<string,mixed> $auction
	 */
	private static function _userStatusKey(array $auction, DbConnection $db, $teamId, $userId, $now) {
		$statusKey = 'player_auction_status_active_user';
		if ($auction['status'] === 'processed') {
			if ((int) $auction['winner_team_id'] === $teamId && (int) $auction['winner_user_id'] === $userId) {
				return 'player_auction_status_won';
			}
			$bidCount = $db->querySelect('COUNT(*) AS c', 'player_auction_bid', 'auction_id = %d AND user_id = %d', array((int) $auction['id'], $userId), 1);
			$bc = $bidCount->fetch_array();
			$bidCount->free();
			return (isset($bc['c']) && (int) $bc['c'] > 0) ? 'player_auction_status_lost' : 'player_auction_status_ended';
		}
		if ($auction['status'] === 'ended_unsold') {
			return 'player_auction_status_ended_unsold_user';
		}
		if ($auction['status'] === 'cancelled') {
			return 'player_auction_status_cancelled_user';
		}
		if ($auction['status'] === 'paused') {
			return 'player_auction_status_paused_user';
		}
		if ($auction['status'] === 'scheduled') {
			return 'player_auction_status_scheduled_user';
		}
		if ($auction['status'] === 'active') {
			if ($now >= (int) $auction['end_ts']) {
				return 'player_auction_status_ended_pending';
			}
			if (strlen($auction['escrow_team_id']) && (int) $auction['escrow_team_id'] === $teamId) {
				return 'player_auction_status_leading';
			}
		}
		return $statusKey;
	}

	/**
	 * @param array<string,mixed> $auction
	 * @return array<int,array<string,mixed>>
	 */
	private static function _buildStatusTiles(WebSoccer $websoccer, I18n $i18n, array $auction, $bidCount, $lastBidTs, $now) {
		$tiles = array();
		$startTs = (int) ($auction['start_ts'] ?? 0);
		if ($startTs > 0) {
			$tiles[] = array(
				'icon' => '📅',
				'title' => $i18n->getMessage('player_auction_detail_tile_started'),
				'text' => $websoccer->getFormattedDatetime($startTs),
			);
		}
		if ($bidCount >= 8) {
			$tiles[] = array(
				'icon' => '🔥',
				'title' => $i18n->getMessage('player_auction_detail_tile_bidding_war'),
				'text' => $i18n->getMessage('player_auction_detail_tile_bidding_war_text'),
			);
		}
		$endTs = (int) ($auction['end_ts'] ?? 0);
		if ($auction['status'] === 'active' && $endTs > $now && ($endTs - $now) <= 3600) {
			$tiles[] = array(
				'icon' => '⏳',
				'title' => $i18n->getMessage('player_auction_detail_tile_ending'),
				'text' => $i18n->getMessage('player_auction_detail_tile_ending_text'),
			);
		}
		if ($lastBidTs > 0 && ($now - $lastBidTs) <= 120) {
			$ago = max(1, $now - $lastBidTs);
			$tiles[] = array(
				'icon' => '💰',
				'title' => $i18n->getMessage('player_auction_detail_tile_new_bid'),
				'text' => $i18n->getMessage('player_auction_detail_tile_new_bid_ago', array($ago)),
			);
		}
		if ($bidCount > 0) {
			$tiles[] = array(
				'icon' => '⚖',
				'title' => $i18n->getMessage('player_auction_bid_count', array($bidCount)),
				'text' => $i18n->getMessage('player_auction_detail_tile_bids_text'),
			);
		}
		return $tiles;
	}

	/**
	 * @param array<string,mixed> $player
	 */
	private static function _experienceStars(array $player) {
		$s = (int) ($player['player_strength'] ?? 0);
		if ($s >= 80) {
			return 5;
		}
		if ($s >= 70) {
			return 4;
		}
		if ($s >= 60) {
			return 3;
		}
		if ($s >= 50) {
			return 2;
		}
		return 1;
	}

	/**
	 * @param array<string,mixed> $player
	 * @return array<int,array<string,mixed>>
	 */
	private static function _buildAttributeCategories(array $player) {
		$positionRows = isset($player['player_attribute_rows']) ? $player['player_attribute_rows'] : array();
		if (class_exists('PlayerGlobalAttributeService')) {
			$categories = PlayerGlobalAttributeService::getCategoryRowsForPlayer($player, $positionRows);
			$out = array();
			foreach ($categories as $cat) {
				$items = array();
				foreach ($cat['items'] ?? array() as $item) {
					$v = (int) ($item['value'] ?? 0);
					$items[] = array(
						'key' => (string) ($item['key'] ?? ''),
						'label' => (string) ($item['label'] ?? ''),
						'value' => $v,
						'bar_tier' => self::_barTierForValue($v),
					);
				}
				if (!count($items)) {
					continue;
				}
				$out[] = array(
					'id' => (string) ($cat['id'] ?? ''),
					'label' => (string) ($cat['label'] ?? ''),
					'average' => (int) ($cat['average'] ?? 0),
					'items' => $items,
				);
			}
			if (count($out)) {
				return $out;
			}
		}
		if (!count($positionRows)) {
			return array();
		}
		$items = array();
		foreach ($positionRows as $row) {
			$v = (int) ($row['value'] ?? 0);
			$items[] = array(
				'key' => (string) ($row['key'] ?? ''),
				'label' => (string) ($row['label'] ?? ''),
				'value' => $v,
				'bar_tier' => self::_barTierForValue($v),
			);
		}
		return array(array(
			'id' => 'position',
			'label' => getMessage('player_auction_detail_attr_position'),
			'average' => count($items) ? (int) round(array_sum(array_column($items, 'value')) / count($items)) : 0,
			'items' => $items,
		));
	}

	private static function _barTierForValue($v) {
		$v = (int) $v;
		if ($v >= 75) {
			return 'strong';
		}
		if ($v >= 50) {
			return 'good';
		}
		return 'weak';
	}

	private static function _moralLabel(I18n $i18n, $satisfaction) {
		if ($satisfaction >= 85) {
			return $i18n->getMessage('player_auction_detail_moral_great');
		}
		if ($satisfaction >= 65) {
			return $i18n->getMessage('player_auction_detail_moral_good');
		}
		if ($satisfaction >= 45) {
			return $i18n->getMessage('player_auction_detail_moral_ok');
		}
		return $i18n->getMessage('player_auction_detail_moral_low');
	}
}

?>
