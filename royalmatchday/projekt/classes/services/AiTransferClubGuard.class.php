<?php
/**
 * Wer darf vom KI-Transfersystem gesteuert werden?
 *
 * - KI-Verein (user_id = 0): Käufer, Verkäufer, Transferliste
 * - User-Verein: nur Empfänger von Kaufangeboten; User entscheidet
 * - Spieler-Auktionen: KI nie
 */
class AiTransferClubGuard {

	/**
	 * Verein wird von der KI aktiv gesteuert (Käufe, Verkäufe, Transferliste).
	 */
	public static function isAiControlledClub(DbConnection $db, $clubId, $websoccer = null) {
		if (ClubManagementService::ready($db) || !AiTransferConfigService::isEnabled()) {
			return false;
		}
		$clubId = (int) $clubId;
		if ($clubId < 1) {
			return false;
		}
		$summary = self::_teamSummary($websoccer, $db, $clubId);
		if (!$summary) {
			return false;
		}
		if (!empty($summary['nationalteam']) && (string) $summary['nationalteam'] === '1') {
			return false;
		}
		if (!empty($summary['is_reserve']) && (int) $summary['is_reserve'] === 1) {
			return false;
		}
		if (class_exists('LeagueVisibilityService') && !LeagueVisibilityService::allowsPublicTransfers($db, (int) ($summary['league_id'] ?? 0))) {
			return false;
		}
		$userId = self::_managerId($summary);
		if ($userId > 0) {
			return false;
		}
		AiTransferSchemaService::ensureSchema($db);
		$r = $db->querySelect('ai_transfer_control', 'ai_club_profiles', 'club_id = %d', $clubId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		if ($row && isset($row['ai_transfer_control']) && (int) $row['ai_transfer_control'] === 0) {
			return false;
		}
		return true;
	}

	/**
	 * Aktiver Verein ohne User (Computer-Klub, user_id = 0).
	 */
	public static function isComputerManagedClub(DbConnection $db, $clubId, $websoccer = null) {
		$clubId = (int) $clubId;
		if ($clubId < 1) {
			return false;
		}
		$summary = self::_teamSummary($websoccer, $db, $clubId);
		if (!$summary) {
			return false;
		}
		$status = $summary['status'] ?? '0';
		if ((string) $status !== '1' && (int) $status !== 1) {
			return false;
		}
		if (!empty($summary['nationalteam']) && (string) $summary['nationalteam'] === '1') {
			return false;
		}
		if (!empty($summary['is_reserve']) && (int) $summary['is_reserve'] === 1) {
			return false;
		}
		if (class_exists('LeagueVisibilityService') && !LeagueVisibilityService::allowsPublicTransfers($db, (int) ($summary['league_id'] ?? 0))) {
			return false;
		}
		return self::_managerId($summary) < 1;
	}

	/**
	 * Empfänger für User-Angebote: User-Verein oder aktiver Computer-Klub.
	 * Unabhängig von ai_transfer_enabled — Auto-Antworten laufen nur über isAiControlledClub().
	 */
	public static function canReceiveIncomingOffers(DbConnection $db, $clubId, $websoccer = null) {
		if (ClubManagementService::ready($db)) {
			$owner=ClubManagementService::query($db,'SELECT user_id FROM verein WHERE id=? AND status=1',[(int)$clubId])[0]['user_id']??0;
			return (int)$owner>0;
		}
		if (class_exists('DirectTransfersDataService')) {
			return DirectTransfersDataService::sellerClubAcceptsIncomingOffers($db, $clubId);
		}
		if (self::isUserManagedClub($db, $clubId, $websoccer)) {
			return true;
		}
		return self::isComputerManagedClub($db, $clubId, $websoccer);
	}

	/**
	 * User-Verein: KI darf Kaufangebote senden, nicht entscheiden.
	 */
	public static function isUserManagedClub(DbConnection $db, $clubId, $websoccer = null) {
		$clubId = (int) $clubId;
		if ($clubId < 1) {
			return false;
		}
		$summary = self::_teamSummary($websoccer, $db, $clubId);
		if (!$summary) {
			return false;
		}
		return self::_managerId($summary) > 0;
	}

	/**
	 * KI darf keine Spieler-Auktionen nutzen (global).
	 */
	public static function blocksAuctionParticipation(DbConnection $db, $clubId) {
		return self::isAiControlledClub($db, $clubId);
	}

	/**
	 * @param WebSoccer|null $websoccer
	 * @return array<string,mixed>|null
	 */
	private static function _teamSummary($websoccer, DbConnection $db, $clubId) {
		$clubId = (int) $clubId;
		if ($clubId < 1) {
			return null;
		}
		if (class_exists('LeagueVisibilityService')) {
			LeagueVisibilityService::ensureSchema($db);
		}
		// Immer direkt aus verein: getTeamSummaryById() liefert kein status/nationalteam/is_reserve.
		$r = $db->querySelect(
			'V.id,V.user_id,V.user_id_actual,V.nationalteam,V.status,V.is_reserve,V.liga_id AS league_id,L.visibility_mode AS league_visibility_mode',
			'verein AS V LEFT JOIN liga AS L ON L.id = V.liga_id',
			'V.id = %d',
			$clubId,
			1
		);
		$row = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		return $row ? $row : null;
	}

	private static function _managerId(array $summary) {
		$actual = (int) ($summary['user_id_actual'] ?? 0);
		return $actual > 0 ? $actual : (int) ($summary['user_id'] ?? 0);
	}

	/**
	 * Nach User-Übernahme: KI-Kontrolle sofort aus.
	 */
	public static function disableAiControlForClub(DbConnection $db, $clubId) {
		$clubId = (int) $clubId;
		if ($clubId < 1) {
			return;
		}
		AiTransferSchemaService::ensureSchema($db);
		$now = getNowAsTimestamp();
		$r = $db->querySelect('club_id', 'ai_club_profiles', 'club_id = %d', $clubId, 1);
		$exists = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		if ($exists) {
			$db->queryUpdate(array(
				'ai_transfer_control' => '0',
				'updated_at' => (string) $now,
			), 'ai_club_profiles', 'club_id = %d', $clubId);
		}
		@$db->connection->query(
			'UPDATE `ai_transfer_targets` SET status = \'cancelled\', updated_at = ' . (int) $now
			. ' WHERE club_id = ' . $clubId . " AND status = 'open'"
		);
	}
}
