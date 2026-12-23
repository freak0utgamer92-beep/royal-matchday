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

echo "<h1>".  getMessage("match_manage_complete") . "</h1>";

if (!$admin["r_admin"] && !$admin["r_demo"] && !$admin["r_spiele"]) {
	throw new Exception(getMessage("error_access_denied"));
}

echo "<p><a href=\"?site=manage&entity=match\" class=\"btn\">". getMessage("back_label") . "</a></p>";

$matchId = (isset($_REQUEST["match"]) && is_numeric($_REQUEST["match"])) ? $_REQUEST["match"] : 0;
$match = MatchesDataService::getMatchById($website, $db, $matchId, FALSE, FALSE);
if (!count($match)) {
	throw new Exception("illegal match id");
}

if ($match["match_simulated"]) {
	throw new Exception(getMessage("match_manage_complete_alreadysimulated"));
}

// ******** action: complete
if ($action == "complete") {
	if ($admin["r_demo"]) {
		throw new Exception(getMessage("validationerror_no_changes_as_demo"));
	}
	if ($_SERVER['REQUEST_METHOD']!=='POST' || !AdminCenterWorkspace::actionConfirmed($acCsrf)
		|| ($_POST['confirm_match_completion']??'')!=='1' || AdminMatchOperations::resultProtected($db,false,(int)$matchId)) {
		http_response_code(403);
		echo createErrorMessage('Aktion konnte nicht bestätigt werden','Bestätige die manuelle Wertung eines noch nicht begonnenen Spiels.',true);
		return;
	}

	// set goals and minutes played
	$statTable = "spiel_berechnung";
	$result = $db->querySelect("SUM(tore) AS goals, MAX(minuten_gespielt) AS minutes", $statTable, "spiel_id = %d AND team_id = %d",
			array($matchId, $match["match_home_id"]));
	$homeStat = $result->fetch_array();
	$result->free();

	$result = $db->querySelect("SUM(tore) AS goals", $statTable, "spiel_id = %d AND team_id = %d",
			array($matchId, $match["match_guest_id"]));
	$guestStat = $result->fetch_array();
	$result->free();

	if (class_exists('SimulationStateHelper')) {
		SimulationStateHelper::ensureMatchAggregateSchema($db);
	}
	$homeGoals = (int) $homeStat["goals"];
	$guestGoals = (int) $guestStat["goals"];
	$winnerTeamId = ($homeGoals > $guestGoals)
		? (int) $match["match_home_id"]
		: (($guestGoals > $homeGoals) ? (int) $match["match_guest_id"] : 0);
	$db->queryUpdate(array(
			"minutes" => $homeStat["minutes"],
			"home_tore" => $homeGoals,
			"gast_tore" => $guestGoals,
			"winner_team_id" => $winnerTeamId,
			"decision_type" => ($winnerTeamId > 0) ? "manual_result" : "draw",
			"berechnet" => "1"
			),"spiel", "id = %d", $matchId);

	// create internal model
	$fromTable = "spiel AS M";
	$fromTable .= " INNER JOIN verein AS HOME_T ON HOME_T.id = M.home_verein";
	$fromTable .= " INNER JOIN verein AS GUEST_T ON GUEST_T.id = M.gast_verein";

	$columns = array();
	$columns["M.id"] = "match_id";
	$columns["M.spieltyp"] = "type";
	$columns["M.home_verein"] = "home_id";
	$columns["M.gast_verein"] = "guest_id";
	$columns["M.minutes"] = "minutes";
	$columns["M.soldout"] = "soldout";
	$columns["M.elfmeter"] = "penaltyshooting";
	if (class_exists('MatchesDataService')) {
		MatchesDataService::ensureSpielCupJoinOnFrom($db, $fromTable);
		MatchesDataService::appendSpielCupSelectColumns($db, $columns, 'cup_name', 'cup_roundname');
		MatchesDataService::appendSpielCupGroupColumn($db, $columns, 'cup_groupname');
	} else {
		$columns["M.pokalname"] = "cup_name";
		$columns["M.pokalrunde"] = "cup_roundname";
		$columns["M.pokalgruppe"] = "cup_groupname";
	}

	$columns["M.player_with_ball"] = "player_with_ball";
	$columns["M.prev_player_with_ball"] = "prev_player_with_ball";
	$columns["M.home_tore"] = "home_goals";
	$columns["M.gast_tore"] = "guest_goals";

	$columns["M.home_offensive"] = "home_offensive";
	$columns["M.home_setup"] = "home_setup";
	$columns["M.home_noformation"] = "home_noformation";
	$columns["M.home_longpasses"] = "home_longpasses";
	$columns["M.home_counterattacks"] = "home_counterattacks";
	$columns["M.home_tactic_def"] = "home_tactic_def";
	$columns["M.home_tactic_mid"] = "home_tactic_mid";
	$columns["M.home_tactic_att"] = "home_tactic_att";
	$columns["M.home_press_def"] = "home_press_def";
	$columns["M.home_press_mid"] = "home_press_mid";
	$columns["M.home_press_att"] = "home_press_att";
	$columns["M.gast_offensive"] = "guest_offensive";
	$columns["M.guest_noformation"] = "guest_noformation";
	$columns["M.gast_setup"] = "guest_setup";
	$columns["M.gast_longpasses"] = "guest_longpasses";
	$columns["M.gast_counterattacks"] = "guest_counterattacks";
	$columns["M.gast_tactic_def"] = "guest_tactic_def";
	$columns["M.gast_tactic_mid"] = "guest_tactic_mid";
	$columns["M.gast_tactic_att"] = "guest_tactic_att";
	$columns["M.gast_press_def"] = "guest_press_def";
	$columns["M.gast_press_mid"] = "guest_press_mid";
	$columns["M.gast_press_att"] = "guest_press_att";

	$columns["HOME_T.name"] = "home_name";
	$columns["HOME_T.nationalteam"] = "home_nationalteam";
	$columns["GUEST_T.nationalteam"] = "guest_nationalteam";
	$columns["GUEST_T.name"] = "guest_name";

	// substitutions
	for ($subNo = 1; $subNo <= 5; $subNo++) {
		$columns["M.home_w" . $subNo . "_raus"] = "home_sub_" . $subNo . "_out";
		$columns["M.home_w" . $subNo . "_rein"] = "home_sub_" . $subNo . "_in";
		$columns["M.home_w" . $subNo . "_minute"] = "home_sub_" . $subNo . "_minute";
		$columns["M.home_w" . $subNo . "_condition"] = "home_sub_" . $subNo . "_condition";

		$columns["M.gast_w" . $subNo . "_raus"] = "guest_sub_" . $subNo . "_out";
		$columns["M.gast_w" . $subNo . "_rein"] = "guest_sub_" . $subNo . "_in";
		$columns["M.gast_w" . $subNo . "_minute"] = "guest_sub_" . $subNo . "_minute";
		$columns["M.gast_w" . $subNo . "_condition"] = "guest_sub_" . $subNo . "_condition";
	}

	$result = $db->querySelect($columns, $fromTable, "M.id = %d", $matchId);
	$matchinfo = $result->fetch_array();
	$result->free();

	// init default simulation strategry in order to include dependend constants. Yeah, refactor this once having to much time...
	$dummyVar = new DefaultSimulationStrategy($website);
	$matchModel = SimulationStateHelper::loadMatchState($website, $db, $matchinfo);

	// compute audience
	if ($website->getRequestParameter("computetickets")) {
		SimulationAudienceCalculator::computeAndSaveAudience($website, $db, $matchModel);
	}

	if ($matchinfo["type"] == "Pokalspiel") {
		SimulationCupMatchHelper::checkIfExtensionIsRequired($website, $db, $matchModel);
	}

	// complete match
	$observer = new DataUpdateSimulatorObserver($website, $db);
	$observer->onMatchCompleted($matchModel);

	if (class_exists('ClubWorldRankingService') && ClubWorldRankingService::isEnabled()) {
		$matchModel->isCompleted = TRUE;
		ClubWorldRankingService::processAfterMatchSaved($website, $db, $matchModel);
	}

	// show success message
	echo createSuccessMessage(getMessage("match_manage_complete_success"), "");

}

echo "<h3><a href=\"". getInternalUrl("team", "id=" . $match["match_home_id"]) . "\" target=\"_blank\">". escapeOutput($match["match_home_name"]) . "</a> - <a href=\"". getInternalUrl("team", "id=" . $match["match_guest_id"]) . "\" target=\"_blank\">". escapeOutput($match["match_guest_name"]) . "</a></h3>";

echo "<div class=\"well\">". getMessage("match_manage_complete_intro") . "</div>";

echo "<form action=\"". $_SERVER['PHP_SELF'] . "\" method=\"post\" class=\"form-horizontal\">";
echo "<input type=\"hidden\" name=\"site\" value=\"$site\"/>";
echo "<input type=\"hidden\" name=\"action\" value=\"complete\"/>";
echo "<input type=\"hidden\" name=\"match\" value=\"$matchId\"/>";
echo '<input type="hidden" name="admincenter_csrf" value="'.acEsc($acCsrf).'">';
echo '<label><input type="checkbox" name="confirm_match_completion" value="1" required> Manuelle Wertung für dieses Spiel bestätigen</label>';
echo FormBuilder::createFormGroup($i18n, "computetickets", array("type" => "boolean",
		"value" => "1"), "1", "match_manage_complete_");
echo "<div class=\"form-actions\">";
echo "<button type=\"submit\" class=\"btn btn-primary\">". getMessage("match_manage_complete_button") . "</button>";
echo "</div></form>";

?>
