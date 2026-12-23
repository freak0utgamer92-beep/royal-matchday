<?php

/**
 * Gemeinsame Regeln für Campus-Bauaufträge.
 *
 * Die Gebäudeeffekte bleiben in StadiumEnvironmentPlugin. Dieser Service
 * verantwortet ausschließlich Voraussetzungen, Bauzustand und Abbruch.
 */
class CampusConstructionService {
	const MIGRATION_ID = '202607280005';

	public static function isSchemaReady(DbConnection $db) {
		if (!class_exists('DatabaseMigrationService')) {
			return false;
		}
		return DatabaseMigrationService::isMigrationApplied($db, self::MIGRATION_ID);
	}

	public static function getRequirementState(DbConnection $db, $teamId, array $building, $now = null) {
		$requiredId = (int) ($building['required_building_id'] ?? 0);
		if ($requiredId < 1) {
			return array('required' => false, 'ready' => true, 'name' => '');
		}
		$now = $now === null ? getNowAsTimestamp() : (int) $now;
		$result = $db->querySelect('name', 'stadiumbuilding', 'id = %d', $requiredId, 1);
		$definition = $result->fetch_array();
		$result->free();
		$result = $db->querySelect(
			'construction_deadline',
			'buildings_of_team',
			'team_id = %d AND building_id = %d',
			array((int) $teamId, $requiredId),
			1
		);
		$owned = $result->fetch_array();
		$result->free();
		$ready = $owned && (int) ($owned['construction_deadline'] ?? PHP_INT_MAX) <= $now;
		$name = $definition ? (string) ($definition['name'] ?? '') : '';
		if ($name !== '' && hasMessage($name)) {
			$name = getMessage($name);
		}
		return array('required' => true, 'ready' => $ready, 'name' => $name);
	}

	public static function assertRequirementReady(DbConnection $db, $teamId, array $building) {
		$state = self::getRequirementState($db, $teamId, $building);
		if (!$state['ready']) {
			throw new Exception(getMessage('stadiumenvironment_build_err_requires_completed_building', $state['name']));
		}
	}

	public static function cancelRefundPercent() {
		return max(0, min(100, (int) getConfig('campus_construction_cancel_refund_pct', 50)));
	}

	public static function calculateCancelRefund(array $building) {
		return (int) floor(max(0, (int) ($building['costs'] ?? 0)) * self::cancelRefundPercent() / 100);
	}

	public static function cancelConstruction(WebSoccer $websoccer, DbConnection $db, $teamId, $buildingId) {
		$now = getNowAsTimestamp();
		$result = $db->querySelect(
			'B.id, B.name, B.costs, B.premiumfee, BT.construction_deadline',
			'buildings_of_team AS BT INNER JOIN stadiumbuilding AS B ON B.id = BT.building_id',
			'BT.team_id = %d AND BT.building_id = %d',
			array((int) $teamId, (int) $buildingId),
			1
		);
		$project = $result->fetch_array();
		$result->free();
		if (!$project || (int) $project['construction_deadline'] <= $now) {
			throw new Exception(getMessage('stadiumenvironment_cancel_err_not_active'));
		}

		$refund = self::calculateCancelRefund($project);
		$db->connection->begin_transaction();
		try {
			$db->connection->query(
				"DELETE FROM `buildings_of_team` WHERE `team_id` = " . (int) $teamId
				. " AND `building_id` = " . (int) $buildingId
				. " AND `construction_deadline` > " . (int) $now
			);
			if ((int) $db->connection->affected_rows !== 1) {
				throw new Exception(getMessage('stadiumenvironment_cancel_err_not_active'));
			}
			if ($refund > 0) {
				BankAccountDataService::creditAmount(
					$websoccer,
					$db,
					(int) $teamId,
					$refund,
					'campus_construction_refund_subject',
					(string) $project['name']
				);
			}
			$db->connection->commit();
		} catch (\Throwable $e) {
			$db->connection->rollback();
			throw $e;
		}
		return array(
			'refund' => $refund,
			'premium_refund' => 0,
			'refund_percent' => self::cancelRefundPercent()
		);
	}
}

?>
