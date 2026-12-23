<?php

/**
 * Jugendspieler: Transferhistorie im gleichen Format wie PlayerTransferHistoryService.
 */
class YouthTransferHistoryService {

	/**
	 * @param array<int,array<string,mixed>> $youthTransfers rows from YouthTransfersDataService
	 * @param array<string,mixed> $player mapped profile player
	 */
	public static function buildProfilePayload(WebSoccer $websoccer, DbConnection $db, I18n $i18n, $youthPlayerId, array $youthTransfers, array $player) {
		$mapped = array();
		foreach ($youthTransfers as $t) {
			$mapped[] = array(
				'transfer_id' => (int) ($t['id'] ?? 0),
				'transfer_date' => (int) ($t['transfer_date'] ?? 0),
				'from_id' => (int) ($t['from_id'] ?? 0),
				'from_name' => (string) ($t['from_name'] ?? ''),
				'to_id' => (int) ($t['to_id'] ?? 0),
				'to_name' => (string) ($t['to_name'] ?? ''),
				'amount' => (int) ($t['amount'] ?? 0),
				'contract_matches' => 0,
				'player_marketvalue' => (int) ($player['player_marketvalue'] ?? 0),
			);
		}

		if (!class_exists('PlayerTransferHistoryService')) {
			return array(
				'has_items' => count($mapped) > 0,
				'timeline' => array(),
				'summary' => array(),
				'career_path' => array(),
				'currency' => (string) $websoccer->getConfig('game_currency'),
			);
		}

		return PlayerTransferHistoryService::buildProfilePayload(
			$websoccer,
			$db,
			$i18n,
			(int) $youthPlayerId,
			$mapped,
			array(),
			$player
		);
	}
}
