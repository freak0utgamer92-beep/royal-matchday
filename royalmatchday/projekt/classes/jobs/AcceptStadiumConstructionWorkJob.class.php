<?php
/******************************************************

  This file is part of OpenWebSoccer-Sim.

  OpenWebSoccer-Sim is free software: you can redistribute it
  and/or modify it under the terms of the
  GNU Lesser General Public License
  as published by the Free Software Foundation, either version 3 of
  the License, or any later version.

  OpenWebSoccer-Sim is distributed in the hope that it will be
  useful, but WITHOUT ANY WARRANTY; without even the implied
  warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
  See the GNU Lesser General Public License for more details.

  You should have received a copy of the GNU Lesser General Public
  License along with OpenWebSoccer-Sim.
  If not, see <http://www.gnu.org/licenses/>.

******************************************************/

/**
 * Checks if any stadium construction is due and accepts the work.
 * Accepting means that, depending on the builder's reliability, the
 * completion might be delayed or done.
 * So either postpone the deadline or update the stadium.
 * And let the user know about the result by sending a user
 * notification.
 *
 * PLUS, checks due training camp bookings.
 *
 * @author Ingo Hofmann
 */
class AcceptStadiumConstructionWorkJob extends AbstractJob {

	/**
	 * @see AbstractJob::execute()
	 */
	function execute() {
		self::checkStadiumConstructions($this->_websoccer,$this->_db);
		$this->checkStadiumEnvironmentBuildingCompletions();

		$this->checkTrainingCamps();
        SeasonTicketsService::run($this->_websoccer,$this->_db);
        if (CampusFacilityOperations::ready($this->_db)) CampusFacilityEvents::run($this->_websoccer,$this->_db,getNowAsTimestamp());
	}

	private function checkStadiumEnvironmentBuildingCompletions() {
		$now = getNowAsTimestamp();
		// Schemaänderungen gehören in die zentrale Migration und niemals in den Job.
		if (!class_exists('CampusConstructionService') || !CampusConstructionService::isSchemaReady($this->_db)) {
			return;
		}

		$fromTable = 'buildings_of_team AS BT';
		$fromTable .= ' INNER JOIN stadiumbuilding AS B ON B.id = BT.building_id';
		$fromTable .= ' INNER JOIN verein AS T ON T.id = BT.team_id';

		$columns = array();
		$columns['BT.team_id'] = 'team_id';
		$columns['BT.building_id'] = 'building_id';
		$columns['BT.construction_deadline'] = 'construction_deadline';
		$columns['BT.construction_started'] = 'construction_started';
		$columns['T.user_id'] = 'user_id';
		$columns['B.name'] = 'building_name';
		$columns['B.effect_fanpopularity'] = 'fanpopularity_effect';

		$whereCondition = 'BT.construction_deadline > 0 AND BT.construction_deadline <= %d AND BT.completion_notified = 0 ORDER BY BT.construction_deadline,B.infra_level,B.id';
		$result = $this->_db->querySelect($columns, $fromTable, $whereCondition, $now, 5000);
		while ($row = $result->fetch_array()) {
			$eventId = 0;
			$this->_db->connection->begin_transaction();
			try {
                $campusClub = (int)$row['team_id'];
                $campusV3 = CampusCenterService::ready($this->_db);
                if ($campusV3) {
                    $lock=$this->_db->querySelect('id','verein','id=%d FOR UPDATE',[$campusClub]);
                    $lock->free();
                }
				$this->_db->connection->query(
					"UPDATE `buildings_of_team` SET `completion_notified` = 1 "
					. "WHERE `team_id` = " . (int) ($row['team_id'] ?? 0)
					. " AND `building_id` = " . (int) ($row['building_id'] ?? 0)
					. " AND `completion_notified` = 0"
				);
				if ((int) $this->_db->connection->affected_rows !== 1) {
					$this->_db->connection->rollback();
					continue;
				}

				$userId = (int) ($row['user_id'] ?? 0);
				if ($userId > 0) {
					$fanEffect = (int) ($row['fanpopularity_effect'] ?? 0);
					if ($fanEffect !== 0) {
						$userResult = $this->_db->querySelect('fanbeliebtheit', 'user', 'id = %d', $userId, 1);
						$userInfo = $userResult->fetch_array();
						$userResult->free();
						if ($userInfo) {
							$popularity = min(100, max(1, (int) $userInfo['fanbeliebtheit'] + $fanEffect));
							$fanEffect = $popularity - (int)$userInfo['fanbeliebtheit'];
							$this->_db->queryUpdate(array('fanbeliebtheit' => $popularity), 'user', 'id = %d', $userId);
						}
					}
					NotificationsDataService::createNotification(
						$this->_websoccer,
						$this->_db,
						$userId,
						'stadiumenvironment_build_notification_completed',
						['building'=>(string)$row['building_name'],'mail_building'=>self::mailBuilding($this->_db,$row,$fanEffect)],
						'stadiumenvironment',
						'stadiumenvironment',
						null,
						(int) ($row['team_id'] ?? 0)
					);
				}
				if ($campusV3) CampusCenterEffects::recordCompletion($this->_db,$campusClub,(int)$row['building_id'],(int)$row['construction_deadline']);
				$eventId = CoreDomainEventPublisherService::storeRequired(
					$this->_db,
					DomainEventTypes::BUILDING_COMPLETED_V1,
					'campus_building',
					(int) ($row['building_id'] ?? 0),
					'building-completed:campus:' . (int) ($row['team_id'] ?? 0)
						. ':' . (int) ($row['building_id'] ?? 0)
						. ':' . (int) ($row['construction_deadline'] ?? 0),
					array(
						'building_type' => 'campus',
						'building_id' => (int) ($row['building_id'] ?? 0),
						'building_name' => (string) ($row['building_name'] ?? ''),
						'club_id' => (int) ($row['team_id'] ?? 0),
						'user_id' => (int) ($row['user_id'] ?? 0),
						'completed_at' => (int) ($row['construction_deadline'] ?? 0)
					)
				);
				$this->_db->connection->commit();
			} catch (\Throwable $e) {
				$this->_db->connection->rollback();
				throw $e;
			}
			CoreDomainEventPublisherService::dispatchAfterCommit(
				$this->_websoccer,
				$this->_db,
				$eventId
			);
		}
		$result->free();
	}


	private static function mailBuilding(DbConnection $db, array $row, int $fanEffect): array {
		$club = (int)$row['team_id'];
		$building = (int)$row['building_id'];
		$name = (string)$row['building_name'];
		$card = ['name'=>hasMessage($name) ? getMessage($name) : $name,'completed'=>(int)$row['construction_deadline'],
			'started'=>(int)$row['construction_started'],'kind'=>'campus','fan_effect'=>$fanEffect];
		if (!CampusCenterService::ready($db)) return $card;
		$record = CampusCenterService::rows($db,"SELECT B.*,O.cost AS paid
			FROM stadiumbuilding B LEFT JOIN campus_v3_order O ON O.club_id=$club AND O.building_id=B.id
			WHERE B.id=$building")[0] ?? [];
		if (!$record) return $card;
		$card['cost'] = $record['paid'] === null ? null : (int)$record['paid'];
		$card['level'] = (int)$record['infra_level'];
		$card['type'] = CampusCenterService::typeOf($db,$record);
		return MailboxHistoricalContent::buildingImage($db,$club,$record,$card);
	}

	public static function checkStadiumConstructions(WebSoccer $env,DbConnection $db,?int $club=null): ?string {
		$constructions = StadiumsDataService::getDueConstructionOrders($env, $db);
		$newDeadline = getNowAsTimestamp() + getConfig('stadium_construction_delay') * 24 * 3600;

		foreach ($constructions as $construction) {
            if ($club !== null && (int)$construction['team_id'] !== $club) continue;

			$eventId = null;
            $connection = $db->connection;
            $connection->begin_transaction();
            try {
                $owner = $db->querySelect('id','verein','id=%d FOR UPDATE',[(int)$construction['team_id']]);
                $owner->free();
                $current = $db->querySelect('C.*,B.name AS builder_name,B.reliability AS builder_reliability,T.user_id',
                    'stadium_construction C JOIN stadium_builder B ON B.id=C.builder_id JOIN verein T ON T.id=C.team_id',
                    'C.id=%d AND C.deadline<=%d FOR UPDATE',[(int)$construction['id'],getNowAsTimestamp()]);
                $construction = $current->fetch_assoc();
                $current->free();
                if (!$construction) {
                    $connection->commit();
                    continue;
                }
                // is actually completed?
			$pStatus = array();
			$pStatus['completed'] = isset($construction['schedule_reliability'])
				? (int) $construction['schedule_reliability'] : (int) $construction['builder_reliability'];
			$pStatus['notcompleted'] = 100 - $pStatus['completed'];
			$constructionResult = SimulationHelper::selectItemFromProbabilities($pStatus);

			// not completed: postpone deadline
			if ($constructionResult == 'notcompleted') {

				$delayDays = max(1, (int) getConfig('stadium_construction_delay'));
				$db->queryUpdate(array(
					'deadline' => $newDeadline,
					'delay_days_total' => (int) ($construction['delay_days_total'] ?? 0) + $delayDays
				), 'stadium_construction',
						'id = %d', $construction['id']);

				// send notification
				if ($construction['user_id']) {
					NotificationsDataService::createNotification($env, $db, $construction['user_id'],
					'stadium_construction_notification_delay', null, 'stadium_construction', 'stadium');
				}

				// completed
			} else {
				$overrun = StadiumsDataService::applyPendingConstructionCostOverrun($env, $db, $construction, true);
				if ($overrun > 0 && $construction['user_id']) {
					NotificationsDataService::createNotification($env, $db, $construction['user_id'],
						'stadium_construction_notification_extra_cost', array('amount' => $overrun), 'stadium_construction', 'stadium');
				}

				// update stadium
				$stadium = StadiumsDataService::getStadiumByTeamId($env, $db, $construction['team_id']);
				$deltas = ['places_stands'=>(int)$construction['p_steh'],'places_seats'=>(int)$construction['p_sitz'],
					'places_stands_grand'=>(int)$construction['p_haupt_steh'],'places_seats_grand'=>(int)$construction['p_haupt_sitz'],
					'places_vip'=>(int)$construction['p_vip']];
				if (min($deltas) < 0) StadiumCenterLayout::validateReduction($db,$stadium,(string)$construction['tribune_code'],$deltas);
				$columns = array();
				$columns['p_steh'] = $stadium['places_stands'] + $construction['p_steh'];
				$columns['p_sitz'] = $stadium['places_seats'] + $construction['p_sitz'];
				$columns['p_haupt_steh'] = $stadium['places_stands_grand'] + $construction['p_haupt_steh'];
				$columns['p_haupt_sitz'] = $stadium['places_seats_grand'] + $construction['p_haupt_sitz'];
				$columns['p_vip'] = $stadium['places_vip'] + $construction['p_vip'];
				$db->queryUpdate($columns,'stadion', 'id = %d',
						$stadium['stadium_id']);

				// Update exact seat/standing split per physical tribune sector.
				$tribuneCode = isset($construction['tribune_code']) && strlen((string) $construction['tribune_code'])
					? (string) $construction['tribune_code'] : '';
				if (!$tribuneCode) {
					if ((int) $construction['p_haupt_sitz'] > 0 || (int) $construction['p_haupt_steh'] > 0) {
						$tribuneCode = 'main_grand';
					} elseif ((int) $construction['p_vip'] > 0) {
						$tribuneCode = 'vip';
					} else {
						$tribuneCode = 'opposite';
					}
				}

				$sortOrder = null;
				switch ($tribuneCode) {
					case 'main_grand':
						$sortOrder = 10;
						break;
					case 'opposite':
						$sortOrder = 20;
						break;
					case 'north':
						$sortOrder = 30;
						break;
					case 'south':
						$sortOrder = 35;
						break;
					case 'vip':
						$sortOrder = 50;
						break;
				}

				if ($sortOrder !== null) {
					$res = $db->querySelect('id, seats_capacity, standing_capacity', 'stadium_sector',
						'stadium_id = %d AND sort_order = %d', array((int) $stadium['stadium_id'], (int) $sortOrder), 1);
					$r = $res->fetch_array();
					$res->free();
					if ($r) {
						$newSeats = (int) $r['seats_capacity'];
						$newStanding = (int) $r['standing_capacity'];

						if ($tribuneCode === 'main_grand') {
							$newSeats += (int) $construction['p_haupt_sitz'];
							$newStanding += (int) $construction['p_haupt_steh'];
						} elseif ($tribuneCode === 'vip') {
							$newSeats += (int) $construction['p_vip'];
						} else {
							$newSeats += (int) $construction['p_sitz'];
							$newStanding += (int) $construction['p_steh'];
						}

						$newCap = max(0, $newSeats + $newStanding);
						$db->queryUpdate(array(
							'seats_capacity' => (string) max(0, $newSeats),
							'standing_capacity' => (string) max(0, $newStanding),
							'capacity' => (string) $newCap,
							'condition_pct' => StadiumsDataService::calculateNewSectorCondition($construction)
						), 'stadium_sector', 'id = %d', (int) $r['id']);
					}
				}

				$stadiumAfter = StadiumsDataService::getStadiumByTeamId($env, $db, $construction['team_id']);
				if ($stadiumAfter) {
					StadiumsDataService::syncSectorCapacitiesFromStadiumData($db, (int) $stadiumAfter['stadium_id'], $stadiumAfter);
					if (!empty($construction['center_block_id'])) {
						StadiumCenterLayout::finishBlock($db,(int)$stadiumAfter['stadium_id'],$construction);
					}
				}

				StadiumsDataService::recordCompletedBuilderProject($db, $construction);

				// delete order
				$db->queryDelete('stadium_construction',
						'id = %d', $construction['id']);

				// send notification
				if ($construction['user_id']) {
					NotificationsDataService::createNotification($env, $db, $construction['user_id'],
					'stadium_construction_notification_completed', ['mail_building'=>[
						'name'=>'Stadionausbau','kind'=>'stadium','completed'=>(int)$env->getNowAsTimestamp(),'capacity_delta'=>array_sum($deltas),
						'stadium_picture'=>basename((string)($stadiumAfter['picture'] ?? '')),
					]], 'stadium_construction', 'stadium', null, (int)$construction['team_id']);
				}

				$eventId = CoreDomainEventPublisherService::storeRequired(
					$db,
					DomainEventTypes::BUILDING_COMPLETED_V1,
					'stadium_construction',
					(int) $construction['id'],
					'building-completed:stadium-construction:' . (int) $construction['id'],
					array(
						'building_type' => 'stadium',
						'construction_id' => (int) $construction['id'],
						'club_id' => (int) $construction['team_id'],
						'stadium_id' => (int) ($stadium['stadium_id'] ?? 0),
						'user_id' => (int) ($construction['user_id'] ?? 0)
					)
				);
			}
                $connection->commit();
            } catch (Throwable $error) {
                $connection->rollback();
                throw $error;
            }
            if ($eventId) CoreDomainEventPublisherService::dispatchAfterCommit($env,$db,$eventId);
            if ($club !== null) return $constructionResult;
        }
        return null;
    }

    private function checkTrainingCamps() {

		$fromTable = 'trainingslager_belegung AS B';
		$fromTable .= ' INNER JOIN trainingslager AS C ON C.id = B.lager_id';

		$columns['B.id'] = 'id';
		$columns['B.datum_start'] = 'date_start';
		$columns['B.datum_ende'] = 'date_end';
		$columns['B.verein_id'] = 'team_id';
		$columns['C.name'] = 'name';
		$columns['C.land'] = 'country';
		$columns['C.preis_spieler_tag'] = 'costs';
		$columns['C.p_staerke'] = 'effect_strength';
		$columns['C.p_technik'] = 'effect_strength_technique';
		$columns['C.p_kondition'] = 'effect_strength_stamina';
		$columns['C.p_frische'] = 'effect_strength_freshness';
		$columns['C.p_zufriedenheit'] = 'effect_strength_satisfaction';

		$whereCondition = 'B.datum_ende < %d';

		$result = $this->_db->querySelect($columns, $fromTable, $whereCondition,getNowAsTimestamp());
		while ($booking = $result->fetch_array()) {
			TrainingcampsDataService::executeCamp($this->_websoccer, $this->_db, $booking['team_id'], $booking);
		}
		$result->free();


	}
}

?>
