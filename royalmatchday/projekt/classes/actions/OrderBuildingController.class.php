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
 * Validates and stores a building order for the stadium environment.
 */
class OrderBuildingController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	/**
	 * (non-PHPdoc)
	 * @see IActionController::executeAction()
	 */
	public function executeAction($parameters) {

		$rawId = $parameters['id'] ?? null;
		$buildingId = (is_int($rawId) || is_string($rawId)) ? filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
		if ($buildingId === false) {
			throw new InvalidArgumentException('illegal building.');
		}
		$user = $this->_websoccer->getUser();
		$teamId = (int) $user->getClubId($this->_websoccer, $this->_db);
		if ($teamId < 1 || (int) $user->id < 1) {
			throw new Exception(getMessage("feature_requires_team"));
		}

		if (CampusCenterService::ready($this->_db)) {
            CampusCenterService::requirePost();
            CampusCenterProjects::change($this->_websoccer,$this->_db,$teamId,(int)$user->id,'build',$buildingId);
            return null;
        }

		$groundRules = new ClubGroundEditorService($this->_db);
		$groundRules->acquireClubLock($teamId);
		try {
		$connection = $this->_db->connection;
		$previousPremium = $user->premiumBalance;
		$schemaReady = CampusConstructionService::isSchemaReady($this->_db);
		$connection->begin_transaction();
		try {
			$team = $connection->query('SELECT C.finanz_budget, CASE WHEN C.is_reserve = 1 THEN COALESCE(P.user_id, C.user_id) ELSE C.user_id END AS manager_id '
				. 'FROM verein C LEFT JOIN verein P ON P.id = C.parent_club_id WHERE C.status = 1 AND C.id = ' . $teamId . ' FOR UPDATE')->fetch_assoc();
			if (!$team || (int) $team['manager_id'] !== (int) $user->id) {
				throw new RuntimeException(getMessage('feature_requires_team'));
			}
		$result = $this->_db->querySelect('*','stadiumbuilding', 'id = %d', $buildingId);
		$building = $result->fetch_array();
		$result->free();

		if (!$building) {
			// no i18n required since this should actually not happen if used properly.
			throw new Exception('illegal building.');
		}

		// Published administrator slots add restrictions; existing economics and prerequisites remain authoritative.
        $groundRules->assertBuildAllowed($teamId, $building);

        // check budget
		if ($team['finanz_budget'] < $building['costs']) {
			throw new Exception(getMessage('stadiumenvironment_build_err_too_expensive'));
		}

		// check if already exists in team
		$result = $this->_db->querySelect('*', 'buildings_of_team', 'team_id = %d AND building_id = %d', array($teamId, $buildingId));
		$buildingExists = $result->fetch_array();
		$result->free();
		if ($buildingExists) {
			throw new Exception(getMessage('stadiumenvironment_build_err_already_exists'));
		}

		// A predecessor only counts after its construction has really finished.
		CampusConstructionService::assertRequirementReady($this->_db, $teamId, $building);

		// check premium costs
		if ($building['premiumfee'] > 0) {
			$payer = $connection->query('SELECT premium_balance FROM user WHERE status = 1 AND id = ' . (int) $user->id . ' FOR UPDATE')->fetch_assoc();
			if (!$payer || $building['premiumfee'] > $payer['premium_balance']) {
				throw new Exception(getMessage('stadiumenvironment_build_err_premium_balance'));
			}
		}

		// withdraw costs
		if (!empty($building['costs']) && BankAccountDataService::debitAmount($this->_websoccer, $this->_db, $teamId, $building['costs'],
			'building_construction_fee_subject', $building['name'], insideTransaction: true) !== true) {
			throw new RuntimeException('Baukosten konnten nicht verbucht werden.');
		}

		// place order
		$constructionStarted = getNowAsTimestamp();
		$constructionDeadline = $constructionStarted + $building['construction_time_days'] * 24 * 3600;
		$orderColumns = array(
				'building_id' => $buildingId,
				'team_id' => $teamId,
				'construction_deadline' => $constructionDeadline
		);
		if ($schemaReady) {
			$orderColumns['construction_started'] = $constructionStarted;
			$orderColumns['completion_notified'] = 0;
		}
		$this->_db->queryInsert($orderColumns, 'buildings_of_team');

		// withdraw premium fee
		if ($building['premiumfee']) {
			PremiumDataService::debitAmount($this->_websoccer, $this->_db, $user->id, $building['premiumfee'], "order-building");
		}
		$connection->commit();
		} catch (Throwable $e) {
			$connection->rollback();
			$user->premiumBalance = $previousPremium;
			throw $e;
		}

		// success message
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
				getMessage("stadiumenvironment_build_success"),""));

		return null;
		} finally {
			$groundRules->releaseClubLock($teamId);
		}
	}

}

?>
