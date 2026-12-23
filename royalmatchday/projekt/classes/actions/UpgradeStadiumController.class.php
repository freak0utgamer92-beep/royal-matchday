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
 * Upgrades a stadium maintenance item.
 */
class UpgradeStadiumController implements IActionController {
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
		SaveStadiumCenterController::requirePost();

		$user = $this->_websoccer->getUser();
		$teamId = $user->getClubId($this->_websoccer, $this->_db);
		if ($teamId < 1) {
			return null;
		}

		// validate type parameter
		$type = $parameters["type"];
		if (!in_array($type, array("pitch", "videowall", "seatsquality", "vipquality"))) {
			throw new Exception("illegal parameter: type");
		}

		$db = $this->_db;
        if ($type==='videowall' && CampusFacilityOperations::ready($db)) {
            throw new RuntimeException('Die Videowand wird im Vereinsgelände unter Stadion ausgebaut.');
        }
		$db->connection->begin_transaction();
		try {
		$result = $db->querySelect('S.*,S.id AS stadium_id,S.p_sitz AS places_seats,S.p_haupt_sitz AS places_seats_grand,
			S.p_vip AS places_vip,V.finanz_budget','verein V JOIN stadion S ON S.id=V.stadion_id','V.id=%d FOR UPDATE',[$teamId]);
		$stadium = $result->fetch_assoc();
		$result->free();
		if (!$stadium) throw new RuntimeException('Für deinen Verein fehlt ein Stadion.');

		$existingLevel = $stadium["level_" . $type];

		// upgradable?
		if ($existingLevel >= 5) {
			throw new Exception(getMessage("stadium_upgrade_err_not_upgradable"));
		}

		// can user afford it?
		$costs = StadiumsDataService::computeUpgradeCosts($this->_websoccer, $type, $stadium);
		if ($costs <= 0) {
			throw new Exception(getMessage("stadium_upgrade_err_no_capacity"));
		}
		if ($stadium["finanz_budget"] < $costs) {
			throw new Exception(getMessage("stadium_extend_err_too_expensive"));
		}

		// debit money
		BankAccountDataService::bookDebit($this->_websoccer, $this->_db, $teamId,
			$costs,
			"stadium_upgrade_transaction_subject",
			$stadium["name"],['source_system'=>'stadium','reference_type'=>'stadium','reference_id'=>(int)$stadium['stadium_id']],true);

		// update stadium
		$maintenanceDue = (int)getConfig("stadium_maintenanceinterval_" . $type);
		$this->_db->queryUpdate(array(
				"level_" . $type => $existingLevel + 1,
				"maintenance_" . $type => $maintenanceDue
				),"stadion", "id = %d", $stadium["stadium_id"]);
		$db->connection->commit();
		} catch (Throwable $error) {
			$db->connection->rollback();
			throw $error;
		}

		// success message
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
				getMessage("stadium_upgrade_success"),
				getMessage("stadium_upgrade_success_details")));

		return "stadium";
	}

}

?>
