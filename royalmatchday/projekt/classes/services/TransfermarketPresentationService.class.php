<?php
/******************************************************
 * Transfermarkt: Karten-UI — abgeleitete Werte (Stufen, Stats, „Hotness“).
 ******************************************************/

class TransfermarketPresentationService {

	/**
	 * @param array<string,mixed> $player Row from getPlayersOnTransferList (incl. strength_* , optional ga_*)
	 * @return array<string,int> keys: ges, off, def, pas, tem, phy, for — Werte 1–100
	 */
	public static function computeCardStats(array $player) {
		$s = (float) (isset($player['strength']) ? $player['strength'] : 0);
		$tec = (int) (isset($player['strength_technique']) ? $player['strength_technique'] : 0);
		$fr = (int) (isset($player['strength_freshness']) ? $player['strength_freshness'] : 0);
		$kon = (int) (isset($player['strength_stamina']) ? $player['strength_stamina'] : 0);
		$zuf = (int) (isset($player['strength_satisfaction']) ? $player['strength_satisfaction'] : 0);

		$fromGa = self::_statsFromGlobalAttributes($player);
		if ($fromGa !== null) {
			return $fromGa;
		}

		$pas = max(1, min(100, $tec));
		$phy = max(1, min(100, (int) round(($s + $kon) / 2)));
		$tem = max(1, min(100, (int) round(($fr + $kon) / 2)));
		$for = max(1, min(100, (int) round(($zuf + $fr) / 2)));

		$pos = isset($player['position']) ? (string) $player['position'] : '';
		if ($pos === 'goaly') {
			$def = max(1, min(100, (int) round(($s + $kon + $tec * 0.5) / 2.5)));
			$off = max(1, min(100, (int) round($tec * 0.55 + $s * 0.25)));
		} elseif ($pos === 'defense') {
			$def = max(1, min(100, (int) round(($s + $kon) / 2)));
			$off = max(1, min(100, (int) round($tec * 0.65 + $s * 0.25)));
		} elseif ($pos === 'striker') {
			$off = max(1, min(100, (int) round(($s + $tec) / 2)));
			$def = max(1, min(100, (int) round($s * 0.45 + $kon * 0.45)));
		} else {
			$off = max(1, min(100, (int) round(($s + $tec) / 2)));
			$def = max(1, min(100, (int) round(($s + $kon) / 2)));
		}

		return array(
			'ges' => max(1, min(100, $s)),
			'off' => $off,
			'def' => $def,
			'pas' => $pas,
			'tem' => $tem,
			'phy' => $phy,
			'for' => $for,
		);
	}

	/**
	 * @return array<string,int>|null
	 */
	private static function _statsFromGlobalAttributes(array $player) {
		if (!class_exists('PlayerGlobalAttributeService')) {
			return null;
		}
		$hasAny = false;
		foreach (PlayerGlobalAttributeService::getAllAttributeKeys() as $gaKey) {
			$col = PlayerGlobalAttributeService::getDbColumnForKey($gaKey);
			if (isset($player[$col]) && strlen((string) $player[$col])) {
				$hasAny = true;
				break;
			}
		}
		if (!$hasAny) {
			return null;
		}
		$catRows = PlayerGlobalAttributeService::getCategoryRowsForPlayer($player);
		$byId = array();
		foreach ($catRows as $row) {
			$id = isset($row['id']) ? (string) $row['id'] : '';
			if ($id !== '') {
				$byId[$id] = (int) (isset($row['average']) ? $row['average'] : 0);
			}
		}
		$tem = isset($byId['tempo']) ? max(1, min(100, $byId['tempo'])) : 50;
		$off = isset($byId['offensive']) ? max(1, min(100, $byId['offensive'])) : 50;
		$def = isset($byId['defensive']) ? max(1, min(100, $byId['defensive'])) : 50;
		$pas = isset($byId['passen']) ? max(1, min(100, $byId['passen'])) : 50;
		$phy = isset($byId['physis']) ? max(1, min(100, $byId['physis'])) : 50;

		$s = (float) (isset($player['strength']) ? $player['strength'] : 0);
		$fr = (int) (isset($player['strength_freshness']) ? $player['strength_freshness'] : 0);
		$zuf = (int) (isset($player['strength_satisfaction']) ? $player['strength_satisfaction'] : 0);
		$for = max(1, min(100, (int) round(($zuf + $fr) / 2)));

		return array(
			'ges' => max(1, min(100, $s)),
			'off' => $off,
			'def' => $def,
			'pas' => $pas,
			'tem' => $tem,
			'phy' => $phy,
			'for' => $for,
		);
	}

	/**
	 * @return string worldclass|star|good|average
	 */
	public static function computeQualityTier(array $player) {
		$s = (float) (isset($player['strength']) ? $player['strength'] : 0);
		$mv = (int) (isset($player['marketvalue']) ? $player['marketvalue'] : 0);
		if ($s >= 84 || $mv >= 45000000) {
			return 'worldclass';
		}
		if ($s >= 78 || $mv >= 20000000) {
			return 'star';
		}
		if ($s >= 65 || $mv >= 4000000) {
			return 'good';
		}
		return 'average';
	}

	/**
	 * @return array{key: string, bid_count: int}|null
	 */
	public static function computeHotness(array $player, $bidCount) {
		$bidCount = (int) $bidCount;
		$s = (float) (isset($player['strength']) ? $player['strength'] : 0);
		$age = isset($player['age']) ? (int) $player['age'] : 99;
		$zuf = (int) (isset($player['strength_satisfaction']) ? $player['strength_satisfaction'] : 70);
		$mv = (int) (isset($player['marketvalue']) ? $player['marketvalue'] : 0);
		$minBid = (int) (isset($player['min_bid']) ? $player['min_bid'] : 0);

		if ($bidCount >= 8) {
			return array('key' => 'hotness_many_bids', 'bid_count' => $bidCount);
		}
		if ($bidCount >= 4) {
			return array('key' => 'hotness_in_demand', 'bid_count' => $bidCount);
		}
		if ($age <= 21 && $s >= 72) {
			return array('key' => 'hotness_top_talent', 'bid_count' => $bidCount);
		}
		if ($minBid > 0 && $mv > 0 && $mv < (int) round($minBid * 0.85)) {
			return array('key' => 'hotness_bargain', 'bid_count' => $bidCount);
		}
		if ($zuf < 55 && $s >= 75) {
			return array('key' => 'hotness_low_interest', 'bid_count' => $bidCount);
		}
		return null;
	}

	/**
	 * @param array<string,mixed> $player
	 * @return array<string,mixed>
	 */
	public static function enrichPlayerForCard(WebSoccer $websoccer, DbConnection $db, array $player, $bidCount) {
		$nation = isset($player['nationality']) ? (string) $player['nationality'] : '';
		$player['player_nationality_filename'] = PlayersDataService::getFlagFilename($nation);
		$player['card_stats'] = self::computeCardStats($player);
		$player['card_tier'] = self::computeQualityTier($player);
		$hot = self::computeHotness($player, $bidCount);
		$player['card_hotness'] = $hot;
		$player['transfer_bid_count'] = (int) $bidCount;
		if (class_exists('VeteranUiService') && class_exists('PlayerReputationService') && PlayerReputationService::isEnabled()) {
			$player = VeteranUiService::enrichPlayerWithReputation($db, $player);
		} else {
			$player['veteran_tier'] = '';
			$player['player_reputation'] = array('has_reputation' => false);
		}
		return $player;
	}
}
