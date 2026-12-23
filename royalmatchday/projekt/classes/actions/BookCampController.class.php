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

class BookCampController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {

		$now = getNowAsTimestamp();

		$user = $this->_websoccer->getUser();
		$teamId = $user->getClubId($this->_websoccer, $this->_db);
		if ($teamId < 1) {
			throw new Exception(getMessage("feature_requires_team"));
		}
		$team = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, $teamId);

		// check if duration is in range
		$min = 3;
		$max = 7;
		if ($parameters["days"] < $min || $parameters["days"] > $max) {
			throw new Exception(sprintf(getMessage("trainingcamp_booking_err_invaliddays"), $min, $max));
		}

		// check if date is in future
		$startDateObj = DateTime::createFromFormat(getConfig("date_format") . " H:i", $parameters["start_date"] . " 00:00");
		if (!($startDateObj instanceof DateTime)) {
			throw new Exception(getMessage("trainingcamp_booking_err_invaliddate", getConfig("date_format")));
		}
		$startDateTimestamp = $startDateObj->getTimestamp();
		// Inclusive stay: a three-day camp ends at 23:59:59 on day three.
		$endDateTimestamp = $startDateTimestamp + 3600 * 24 * $parameters["days"] - 1;

		if ($startDateTimestamp <= $now) {
			throw new Exception(getMessage("trainingcamp_booking_err_dateinpast"));
		}

		// check if too far in future
		$maxDate = $now + getConfig("trainingcamp_booking_max_days_in_future") * 3600 * 24;
		if ($startDateTimestamp > $maxDate) {
			throw new Exception(getMessage("trainingcamp_booking_err_datetoofar", getConfig("trainingcamp_booking_max_days_in_future")));
		}

		// get camp details
		$camp = TrainingcampsDataService::getCampById($this->_websoccer, $this->_db, $parameters["id"]);
		if (!$camp) {
			throw new Exception("Illegal ID");
		}
		$min = max(3, (int) ($camp['min_days'] ?? 3)); $max = min(7, max($min, (int) ($camp['max_days'] ?? 7)));
		if ($parameters['days'] < $min || $parameters['days'] > $max) throw new Exception(sprintf(getMessage('trainingcamp_booking_err_invaliddays'), $min, $max));
		if (isset($camp['active']) && (int) $camp['active'] !== 1) throw new Exception('Dieses Trainingslager ist derzeit nicht buchbar.');

		// check if user still has an open training camp
		$existingBookings = TrainingcampsDataService::getCampBookingsByTeam($this->_websoccer, $this->_db, $teamId);
		if (count($existingBookings)) {
			throw new Exception(getMessage("trainingcamp_booking_err_existingbookings"));
		}

		// check if team can afford it.
		$playersOfTeam = PlayersDataService::getPlayersOfTeamById($this->_websoccer, $this->_db, $teamId);
		$billablePlayers = count($playersOfTeam);
		if (!empty($camp['include_reserve'])) {
			$rr = @$this->_db->connection->query("SELECT COUNT(S.id) AS amount FROM verein V INNER JOIN spieler S ON S.verein_id=V.id WHERE V.parent_club_id=".(int)$teamId." AND V.is_reserve=1 AND S.status='1'");
			if ($rr) { $row=$rr->fetch_assoc(); $billablePlayers += (int)($row['amount']??0); $rr->free(); }
		}
		if (!empty($camp['include_youth'])) {
			$yr = @$this->_db->connection->query("SELECT COUNT(id) AS amount FROM youthplayer WHERE team_id=".(int)$teamId);
			if ($yr) { $row=$yr->fetch_assoc(); $billablePlayers += (int)($row['amount']??0); $yr->free(); }
		}
		if ($billablePlayers < (int)($camp['min_squad']??1) || $billablePlayers > (int)($camp['max_squad']??99)) throw new Exception('Die Kadergröße liegt außerhalb der Vorgaben dieses Trainingslagers.');
		if (!empty($camp['cost_per_player']) || !empty($camp['base_cost']) || !empty($camp['staff_cost'])) {
			$totalCosts = (int) ($camp['base_cost'] ?? 0) + (int) ($camp['staff_cost'] ?? 0)
				+ ((int) ($camp['cost_per_player'] ?? 0) * $billablePlayers * (int) $parameters['days']);
		} else {
			$totalCosts = $camp["costs"] * $parameters["days"];
		}
		if ($totalCosts > $team["team_budget"]) {
			throw new Exception(getMessage("trainingcamp_booking_err_tooexpensive"));
		}

		// check if there are matches within the time frame
		$matches = MatchesDataService::getMatchesByTeamAndTimeframe($this->_websoccer, $this->_db, $teamId, $startDateTimestamp, $endDateTimestamp);
		if (count($matches)) {
			throw new Exception(getMessage("trainingcamp_booking_err_matcheswithintimeframe"));
		}

		// debit amount
		BankAccountDataService::debitAmount($this->_websoccer, $this->_db, $teamId,
			$totalCosts,
			"trainingcamp_booking_costs_subject",
			$camp["name"]);

		// create camp booking
		$columns["verein_id"] = $teamId;
		$columns["lager_id"] = $camp["id"];
		$columns["datum_start"] = $startDateTimestamp;
		$columns["datum_ende"] = $endDateTimestamp;
		$this->_db->queryInsert($columns,"trainingslager_belegung");
		$bookingId = (int) $this->_db->getLastInsertedId();

		// Snapshot players so "last camp" can show deltas after completion.
		try {
			TrainingcampsDataService::createHistorySnapshotForBooking(
				$this->_db,
				$teamId,
				$bookingId,
				$camp,
				$startDateTimestamp,
				$endDateTimestamp,
				$playersOfTeam
			);
		} catch (\Throwable $e) {
			// ignore history failures
		}

		// success message
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
				getMessage("trainingcamp_booking_success"),""));

		return "trainingcamp";
	}

}

?>
