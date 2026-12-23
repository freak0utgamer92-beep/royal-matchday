<?php
/******************************************************
 *
 *  This file is part of OpenWebSoccer-Sim.
 *
 *  OpenWebSoccer-Sim is free software: you can redistribute it
 *  and/or modify it under the terms of the
 *  GNU Lesser General Public License
 *  as published by the Free Software Foundation, either version 3 of
 *  the License, or any later version.
 *
 *  OpenWebSoccer-Sim is distributed in the hope that it will be
 *  useful, but WITHOUT ANY WARRANTY; without even the implied
 *  warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *  See the GNU Lesser General Public License for more details.
 *
 *  You should have received a copy of the GNU Lesser General Public License
 *  along with OpenWebSoccer-Sim.
 *  If not, see <http://www.gnu.org/licenses/>.
 *
 ******************************************************/

class SquadForumDataService {
	const OFFER_ALL = 0;
	const OFFER_SALE_ONLY = 1;
	const OFFER_LOAN_ONLY = 2;
	const OFFER_UNSELLABLE = 3;
	const OFFER_SWAP_ONLY = 4;
	private static $_schemaEnsured = false;

	public static function ensureSchema(DbConnection $db) {
		if (self::$_schemaEnsured) return true;

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		self::$_schemaEnsured = true;
		$db->executeQuery('CREATE TABLE IF NOT EXISTS `squad_forum_team` (
			`team_id` INT UNSIGNED NOT NULL,
			`thread_id` INT UNSIGNED NULL,
			`last_payload_hash` VARCHAR(64) NULL,
			`updated_at` INT UNSIGNED NULL,
			PRIMARY KEY (`team_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8;');

		$db->executeQuery('CREATE TABLE IF NOT EXISTS `squad_forum_player_offer` (
			`team_id` INT UNSIGNED NOT NULL,
			`player_id` INT UNSIGNED NOT NULL,
			`offer_type` TINYINT UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY (`team_id`, `player_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8;');

	}

	public static function getTeamThreadInfo(DbConnection $db, $teamId) {
		$result = $db->querySelect('*', 'squad_forum_team', 'team_id = %d', $teamId);
		$row = $result->fetch_array();
		$result->free();
		return $row ? $row : null;
	}

	public static function setTeamThreadInfo(DbConnection $db, $teamId, $threadId, $payloadHash) {
		$existing = self::getTeamThreadInfo($db, $teamId);
		$now = time();

		if ($existing) {
			$columns = array(
				'thread_id' => $threadId ? (int) $threadId : null,
				'last_payload_hash' => $payloadHash,
				'updated_at' => $now
			);
			$db->queryUpdate($columns, 'squad_forum_team', 'team_id = %d', $teamId);
		} else {
			$columns = array(
				'team_id' => (int) $teamId,
				'thread_id' => $threadId ? (int) $threadId : null,
				'last_payload_hash' => $payloadHash,
				'updated_at' => $now
			);
			$db->queryInsert($columns, 'squad_forum_team');
		}
	}

	public static function getOfferTypes(DbConnection $db, $teamId) {
		$result = $db->querySelect('player_id, offer_type', 'squad_forum_player_offer', 'team_id = %d', $teamId);
		$map = array();
		while ($row = $result->fetch_array()) {
			$map[(int) $row['player_id']] = (int) $row['offer_type'];
		}
		$result->free();
		return $map;
	}

	public static function upsertOfferType(DbConnection $db, $teamId, $playerId, $offerType) {
		// MySQL upsert via delete+insert for compatibility with older setups.
		$db->executeQuery(sprintf(
			'DELETE FROM `squad_forum_player_offer` WHERE team_id = %d AND player_id = %d',
			(int) $teamId,
			(int) $playerId
		));

		$db->queryInsert(array(
			'team_id' => (int) $teamId,
			'player_id' => (int) $playerId,
			'offer_type' => (int) $offerType
		), 'squad_forum_player_offer');
	}

	public static function getOfferTerms(DbConnection $db, $teamId) {
		$result = $db->querySelect('player_id, asking_price, loan_seasons', 'squad_forum_player_terms', 'team_id = %d', (int) $teamId);
		$map = array();
		while ($row = $result->fetch_array()) {
			$map[(int) $row['player_id']] = array(
				'asking_price' => max(0, (int) $row['asking_price']),
				'loan_seasons' => in_array((int) $row['loan_seasons'], array(1, 2), true) ? (int) $row['loan_seasons'] : 0
			);
		}
		$result->free();
		return $map;
	}

	public static function saveOfferTypes(DbConnection $db, $teamId, array $offerTypes) {
		$teamId = (int) $teamId;
		$values = array();
		foreach ($offerTypes as $playerId => $offerType) {
			$playerId = (int) $playerId;
			$offerType = max(self::OFFER_ALL, min(self::OFFER_SWAP_ONLY, (int) $offerType));
			if ($teamId > 0 && $playerId > 0) $values[] = '(' . $teamId . ',' . $playerId . ',' . $offerType . ')';
		}
		if (!count($values)) return;
		$db->executeQuery('INSERT INTO `squad_forum_player_offer` (`team_id`,`player_id`,`offer_type`) VALUES '
			. implode(',', $values) . ' ON DUPLICATE KEY UPDATE `offer_type`=VALUES(`offer_type`)');
	}

	public static function saveOfferTerms(DbConnection $db, $teamId, array $askingPrices, array $loanSeasons, array $validPlayerIds) {
		$teamId = (int) $teamId;
		$values = array();
		foreach ($validPlayerIds as $playerId => $valid) {
			$playerId = (int) $playerId;
			if ($teamId < 1 || $playerId < 1) continue;
			$rawPrice = isset($askingPrices[$playerId]) && is_scalar($askingPrices[$playerId]) ? (string) $askingPrices[$playerId] : '';
			$digits = preg_replace('/[^0-9]/', '', $rawPrice);
			$price = $digits === '' ? 0 : min(4294967295, (int) $digits);
			$duration = isset($loanSeasons[$playerId]) && is_scalar($loanSeasons[$playerId]) ? (int) $loanSeasons[$playerId] : 0;
			if (!in_array($duration, array(1, 2), true)) $duration = 0;
			$values[] = '(' . $teamId . ',' . $playerId . ',' . $price . ',' . $duration . ')';
		}
		if (!$values) return;
		$db->executeQuery('INSERT INTO `squad_forum_player_terms` (`team_id`,`player_id`,`asking_price`,`loan_seasons`) VALUES '
			. implode(',', $values) . ' ON DUPLICATE KEY UPDATE `asking_price`=VALUES(`asking_price`),`loan_seasons`=VALUES(`loan_seasons`)');
	}
}

?>
