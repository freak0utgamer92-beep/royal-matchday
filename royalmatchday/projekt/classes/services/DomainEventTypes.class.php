<?php

/**
 * Stable names for domain events.
 *
 * Keep event names versioned. Consumers may rely on the payload contract even
 * when the producing feature is refactored later.
 */
final class DomainEventTypes {
	const TRANSFER_COMPLETED_V1 = 'transfer.completed.v1';
	const MATCH_COMPLETED_V1 = 'match.completed.v1';
	const COMPETITION_COMPLETED_V1 = 'competition.completed.v1';
	const SEASON_COMPLETED_V1 = 'season.completed.v1';
	const PLAYER_DEVELOPED_V1 = 'player.developed.v1';
	const PLAYER_CONTRACT_EXTENDED_V1 = 'player.contract_extended.v1';
	const YOUTH_PLAYER_SCOUTED_V1 = 'youth_player.scouted.v1';
	const BUILDING_COMPLETED_V1 = 'building.completed.v1';
	const MANAGER_CHANGED_CLUB_V1 = 'manager.changed_club.v1';
	const AWARD_ASSIGNED_V1 = 'award.assigned.v1';
	const NATIONALTEAM_SQUAD_CHANGED_V1 = 'nationalteam.squad_changed.v1';

	public static function coreEventTypes() {
		return array(
			self::MATCH_COMPLETED_V1,
			self::COMPETITION_COMPLETED_V1,
			self::SEASON_COMPLETED_V1,
			self::PLAYER_DEVELOPED_V1,
			self::PLAYER_CONTRACT_EXTENDED_V1,
			self::YOUTH_PLAYER_SCOUTED_V1,
			self::BUILDING_COMPLETED_V1,
			self::MANAGER_CHANGED_CLUB_V1,
			self::AWARD_ASSIGNED_V1,
			self::NATIONALTEAM_SQUAD_CHANGED_V1
		);
	}

	public static function all() {
		return array_merge(array(self::TRANSFER_COMPLETED_V1), self::coreEventTypes());
	}

	public static function assertSupported($eventType) {
		if (!in_array((string) $eventType, self::all(), true)) {
			throw new InvalidArgumentException('Unsupported domain event type: ' . (string) $eventType);
		}
		return true;
	}

	private function __construct() {
	}
}

?>
