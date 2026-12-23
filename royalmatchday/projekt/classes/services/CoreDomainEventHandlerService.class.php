<?php

/**
 * Typed dispatcher for all non-transfer core events.
 *
 * Every event receives an integration-journal handler plus a domain-specific
 * projection. Handler state and retries are maintained by the outbox.
 */
final class CoreDomainEventHandlerService {
	const H_JOURNAL = 'core.integration-journal';
	const H_CONTRACT = 'contract.extension-projections';
	const H_MANAGER = 'manager.club-change-projections';

	private static $projectionHandlers = array(
		'match.completed.v1' => 'match.completed-projection',
		'competition.completed.v1' => 'competition.completed-projection',
		'season.completed.v1' => 'season.completed-projection',
		'player.developed.v1' => 'player.developed-projection',
		'youth_player.scouted.v1' => 'youth.scouted-projection',
		'building.completed.v1' => 'building.completed-projection',
		'award.assigned.v1' => 'award.assigned-projection',
		'nationalteam.squad_changed.v1' => 'nationalteam.squad-projection'
	);

	public static function supports($eventType) {
		return in_array((string) $eventType, DomainEventTypes::coreEventTypes(), true);
	}

	public static function getHandlerKeys($eventType, array $payload) {
		$eventType = (string) $eventType;
		$handlers = array(self::H_JOURNAL);
		if ($eventType === DomainEventTypes::PLAYER_CONTRACT_EXTENDED_V1) {
			$handlers[] = self::H_CONTRACT;
		} elseif ($eventType === DomainEventTypes::MANAGER_CHANGED_CLUB_V1) {
			$handlers[] = self::H_MANAGER;
		} elseif (isset(self::$projectionHandlers[$eventType])) {
			$handlers[] = self::$projectionHandlers[$eventType];
		} else {
			throw new RuntimeException('No core projection registered for event type: ' . $eventType);
		}
        if ($eventType === DomainEventTypes::SEASON_COMPLETED_V1) {
            $handlers[] = 'world.league-reputation';
            $handlers[] = 'world.season-archive';
        }
        if(in_array($eventType,array('match.completed.v1','building.completed.v1'),true)) $handlers[]='museum.archive';
        if($eventType==='award.assigned.v1') $handlers[]='player-club-legacy.award';
        if($eventType===DomainEventTypes::MANAGER_CHANGED_CLUB_V1) $handlers[]='club-history.manager';
		if (MailboxDomainReports::supports($eventType)) $handlers[] = 'mailbox.domain-report';
		return $handlers;
	}

	public static function handle(WebSoccer $websoccer, DbConnection $db, $eventType, $handlerKey, array $payload) {
		$eventType = (string) $eventType;
		$handlerKey = (string) $handlerKey;
        if ($handlerKey === 'world.league-reputation') {
            require_once __DIR__.'/LeagueReputationService.class.php';
            if (LeagueReputationService::ready($db)) LeagueReputationService::snapshotForSeason($db,(int)($payload['season_id'] ?? 0));
            return true;
        }
        if ($handlerKey === 'world.season-archive') {
            require_once __DIR__.'/FootballWorldArchive.class.php';
            $cycle = SeasonCycleService::cycleIdForSeason($db,(int)($payload['season_id'] ?? 0));
            StadiumEconomyService::finalize($db,(int)$cycle);
            StadiumEconomyService::publishCycleReview($db,(int)$cycle);
            if (FootballWorldArchive::ready($db)) {
                require_once __DIR__.'/FootballWorldBroadcast.class.php';
                if (FootballWorldArchive::finalize($db,$cycle)) FootballWorldBroadcast::publish($db,$cycle);
            }
            return true;
        }
        if($handlerKey==='museum.archive') {ClubMuseumService::applyCoreEvent($db,$eventType,$payload);return true;}
        if($handlerKey==='player-club-legacy.award') {PlayerClubLegacyService::awardIndividual($db,$payload);return true;}
        if($handlerKey==='club-history.manager') {ClubHistoryService::managerChanged($db,$payload);return true;}
		if ($handlerKey === self::H_JOURNAL) {
			CoreDomainEventProjectionService::record($db, $eventType, $handlerKey, $payload);
			return true;
		}
		if ($handlerKey === self::H_CONTRACT) {
			$db->connection->begin_transaction();
			try {
				self::handleContractExtended($websoccer, $db, $payload);
				CoreDomainEventProjectionService::record($db, $eventType, $handlerKey, $payload);
				$db->connection->commit();
			} catch (Throwable $e) {
				$db->connection->rollback();
				throw $e;
			}
			return true;
		}
		if ($handlerKey === self::H_MANAGER) {
			$db->connection->begin_transaction();
			try {
				self::handleManagerChangedClub($db, $payload);
				CoreDomainEventProjectionService::record($db, $eventType, $handlerKey, $payload);
				$db->connection->commit();
			} catch (Throwable $e) {
				$db->connection->rollback();
				throw $e;
			}
			return true;
		}
		if ($eventType === DomainEventTypes::AWARD_ASSIGNED_V1
				&& isset(self::$projectionHandlers[$eventType])
				&& self::$projectionHandlers[$eventType] === $handlerKey) {
			if (!class_exists('HallOfFameService')) {
				throw new RuntimeException('HallOfFameService is unavailable for award projection.');
			}
			$db->connection->begin_transaction();
			try {
				HallOfFameService::applyAwardAssignedProjections($websoccer, $db, $payload);
				CoreDomainEventProjectionService::record($db, $eventType, $handlerKey, $payload);
				$db->connection->commit();
			} catch (Throwable $e) {
				$db->connection->rollback();
				throw $e;
			}
			return true;
		}
		if ($eventType === DomainEventTypes::YOUTH_PLAYER_SCOUTED_V1
				&& isset(self::$projectionHandlers[$eventType])
				&& self::$projectionHandlers[$eventType] === $handlerKey) {
			$db->connection->begin_transaction();
			try {
				YouthScoutingMissionService::applyScoutingCompletedProjection($websoccer, $db, $payload);
				CoreDomainEventProjectionService::record($db, $eventType, $handlerKey, $payload);
				$db->connection->commit();
			} catch (Throwable $e) {
				$db->connection->rollback();
				throw $e;
			}
			return true;
		}
		if (isset(self::$projectionHandlers[$eventType])
				&& self::$projectionHandlers[$eventType] === $handlerKey) {
			if (class_exists('FanEcosystemService')) {
				if ($eventType === DomainEventTypes::COMPETITION_COMPLETED_V1) {
					FanEcosystemService::handleCompetitionCompletedEvent($db, $payload);
				} elseif ($eventType === DomainEventTypes::SEASON_COMPLETED_V1) {
					FanEcosystemService::handleSeasonCompletedEvent($db, $payload);
				}
			}
			CoreDomainEventProjectionService::record($db, $eventType, $handlerKey, $payload);
			return true;
		}
		throw new RuntimeException('Unknown core event handler: ' . $handlerKey);
	}

	private static function handleContractExtended(WebSoccer $websoccer, DbConnection $db, array $payload) {
		$playerId = (int) ($payload['player_id'] ?? 0);
		$clubId = (int) ($payload['club_id'] ?? 0);
		$strength = (int) ($payload['strength'] ?? 0);
		if ($playerId < 1 || $clubId < 1) {
			throw new InvalidArgumentException('Contract event requires player_id and club_id.');
		}
		if ($strength >= 80 && class_exists('PluginMediator') && class_exists('TopPlayerContractExtendedEvent')) {
			PluginMediator::dispatchEvent(new TopPlayerContractExtendedEvent(
				$websoccer,
				$db,
				I18n::getInstance(getConfig('supported_languages')),
				$playerId,
				$clubId,
				$strength,
				(int) ($payload['seasons'] ?? 0),
				(int) ($payload['salary'] ?? 0)
			));
		}
		$userId = (int) ($payload['user_id'] ?? 0);
		if ($userId > 0 && class_exists('UserInactivityDataService')) {
			UserInactivityDataService::resetContractExtensionField($websoccer, $db, $userId);
		}
	}

	private static function handleManagerChangedClub(DbConnection $db, array $payload) {
		ClubManagementService::managerChanged($db,$payload);
		$clubId = (int) ($payload['new_club_id'] ?? ($payload['club_id'] ?? 0));
		if ($clubId > 0 && class_exists('AiTransferIntegrationService')) {
			AiTransferIntegrationService::onUserTookClub($db, $clubId);
		}
		if (class_exists('FreeClubsForumSyncService')) {
			try {
				if ($clubId > 0) {
					FreeClubsForumSyncService::notifyTakeover($db, $clubId, (int) ($payload['user_id'] ?? 0), (string) ($payload['change_type'] ?? ''));
				}
				FreeClubsForumSyncService::sync($db);
			} catch (Throwable $e) { error_log('Free clubs forum sync: ' . $e->getMessage()); }
		}
	}

	private function __construct() {
	}
}

?>

