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

echo "<h1>".  getMessage("match_manage_playerstatistics") . "</h1>";

if (!$admin["r_admin"] && !$admin["r_demo"] && !$admin["r_spiele"]) {
	throw new Exception(getMessage("error_access_denied"));
}

echo "<p><a href=\"?site=manage&entity=match\" class=\"btn\">". getMessage("back_label") . "</a></p>";

$matchId = (isset($_REQUEST["match"]) && is_numeric($_REQUEST["match"])) ? $_REQUEST["match"] : 0;
$button=$_POST['player_stats_action']??'';
if (is_string($button) && preg_match('/^(delete|generate):([a-z0-9]+)$/D',$button,$command)) {
	$action=$command[1];
}
if (in_array($action,['delete','update','create','generate'],true)
	&& ($_SERVER['REQUEST_METHOD']!=='POST' || !AdminCenterWorkspace::actionConfirmed($acCsrf)
		|| ($action!=='create' && ($_POST['confirm_stats_changes']??'')!=='1'))) {
	http_response_code(403);
	echo createErrorMessage('Aktion konnte nicht bestätigt werden','Bestätige die Änderungen im Statistikformular.',true);
	return;
}

$teamPrefixes = array("home", "guest");
$formFields = array("minuten_gespielt", "note", "tore", "assists", "karte_gelb", "karte_rot", "verletzt", "gesperrt", "ballcontacts", "wontackles", "shoots", "passes_successed", "passes_failed");


// ******** action: delete player from match
if ($action == "delete") {
	if ($admin["r_demo"]) {
		throw new Exception(getMessage("validationerror_no_changes_as_demo"));
	}

	$playerId = (int) ($command[2]??0);
	$db->queryDelete("spiel_berechnung", "spiel_id = %d AND spieler_id = %d", array($matchId, $playerId));
	echo createSuccessMessage(getMessage("manage_success_delete"), "");
}
// ******** action: update player statistics
elseif ($action == "update") {
	if ($admin["r_demo"]) {
		throw new Exception(getMessage("validationerror_no_changes_as_demo"));
	}

	$updateTable = "spiel_berechnung";
	$matchUpdateTable = "spiel";
	foreach ($teamPrefixes as $teamPrefix) {
		if (!isset($_REQUEST[$teamPrefix . "_players"])) {
			continue;
		}

		// update tactics
		$columnsPrefix = ($teamPrefix == "guest") ? "gast" : "home";
		$matchColumns = array(
				$columnsPrefix . "_offensive" => (isset($_POST[$teamPrefix . "_offensive"])) ? $_POST[$teamPrefix . "_offensive"] : 0,
				$columnsPrefix . "_longpasses" => (isset($_POST[$teamPrefix . "_longpasses"])) ? $_POST[$teamPrefix . "_longpasses"] : 0,
				$columnsPrefix . "_counterattacks" => (isset($_POST[$teamPrefix . "_counterattacks"])) ? $_POST[$teamPrefix . "_counterattacks"] : 0
				);

		// update substitutions
		for ($subNo = 1; $subNo <= 5; $subNo++) {
			$matchColumns[$columnsPrefix . "_w". $subNo . "_raus"] = $_POST[$teamPrefix . "_sub". $subNo . "_out"];
			$matchColumns[$columnsPrefix . "_w". $subNo . "_rein"] = $_POST[$teamPrefix . "_sub". $subNo . "_in"];
			$matchColumns[$columnsPrefix . "_w". $subNo . "_minute"] = $_POST[$teamPrefix . "_sub". $subNo . "_minute"];
			$matchColumns[$columnsPrefix . "_w". $subNo . "_condition"] = $_POST[$teamPrefix . "_sub". $subNo . "_condition"];
		}

		$db->queryUpdate($matchColumns, $matchUpdateTable, "id = %d", array($matchId));

		$playerIds = explode(";", $_REQUEST[$teamPrefix . "_players"]);
		foreach ($playerIds as $playerId) {
			$columns = array(
					"position" => $_POST["pl" . $playerId . "_pos"],
					"feld" => $_POST["pl" . $playerId . "_feld"]
					);
			foreach ($formFields as $formField) {
				$columns[$formField] = $_POST["pl" . $playerId . "_" . $formField];
			}

			// update player record
			$db->queryUpdate($columns, $updateTable, "spiel_id = %d AND spieler_id = %d", array($matchId, $playerId));
		}
	}

	echo createSuccessMessage(getMessage("alert_save_success"), "");
}
// ******** action: create new player statistics record
elseif ($action == "create") {
	if ($admin["r_demo"]) {
		throw new Exception(getMessage("validationerror_no_changes_as_demo"));
	}

	$teamId = (int) $_POST["team_id"];
	$playerId = (int) $_POST["playerid"];
	$position = $_POST["position"];

	if ($teamId && $playerId && strlen($position)) {
		$player = PlayersDataService::getPlayerById($website, $db, $playerId);
		$playerName = (strlen($player["player_pseudonym"])) ? $player["player_pseudonym"] : $player["player_firstname"] . " " . $player["player_lastname"];

		$db->queryInsert(array(
				"spiel_id" => $matchId,
				"spieler_id" => $playerId,
				"team_id" => $teamId,
				"position_main" => $position,
				"note" => 3.0,
				"name" => $playerName
				),"spiel_berechnung");
	}
}
// ******** action: generate player records out of current formation
elseif ($action == "generate") {
	if ($admin["r_demo"]) {
		throw new Exception(getMessage("validationerror_no_changes_as_demo"));
	}

	// init default simulation strategry in order to include dependend constants. Yeah, refactor this once having to much time...
	$dummyVar = new DefaultSimulationStrategy($website);

	$match = MatchesDataService::getMatchById($website, $db, $matchId, FALSE, FALSE);

	$teamPrefix=in_array($command[2]??'',array('home','guest'),true)?$command[2]:'home';
	$team = new SimulationTeam($match["match_". $teamPrefix ."_id"]);
	$team->isNationalTeam = $match["match_". $teamPrefix ."_nationalteam"];

	// get formation
	$formationcolumns = array(
			"offensive" => "offensive",
			"longpasses" => "longpasses",
			"counterattacks" => "counterattacks",
			"setup" => $teamPrefix . "_formation_setup"
			);
	for ($playerNo = 1; $playerNo <= 11; $playerNo++) {
		$formationcolumns["spieler" . $playerNo] = $teamPrefix . "_formation_player" . $playerNo;
	}
	for ($playerNo = 1; $playerNo <= 9; $playerNo++) {
		$formationcolumns["ersatz" . $playerNo] = $teamPrefix . "_formation_bench" . $playerNo;
	}
	for ($subNo = 1; $subNo <= 5; $subNo++) {
		$formationcolumns["w" . $subNo . "_raus"] = $teamPrefix . "_sub" . $subNo . "_out";
		$formationcolumns["w" . $subNo . "_rein"] = $teamPrefix . "_sub" . $subNo . "_in";
		$formationcolumns["w" . $subNo . "_minute"] = $teamPrefix . "_sub" . $subNo . "_minute";
		$formationcolumns["w" . $subNo . "_condition"] = $teamPrefix . "_sub" . $subNo . "_condition";
	}
	$result = $db->querySelect($formationcolumns,"aufstellung", "verein_id = %d", $team->id, 1);
	$formation = $result->fetch_array();
	$result->free();
	if (!$formation) {
		throw new Exception(getMessage("match_manage_playerstatistics_noformationavailable"));
	}

	$formation["match_id"] = $matchId;
	$formation["type"] = $match["match_type"];

	// update tactical parameters in match table
	$columnsPrefix = ($teamPrefix == "guest") ? "gast" : "home";

	$matchColumns = array(
			$columnsPrefix . "_offensive" => $formation["offensive"],
			$columnsPrefix . "_longpasses" => $formation["longpasses"],
			$columnsPrefix . "_counterattacks" => $formation["counterattacks"]
	);

	// update substitutions
	for ($subNo = 1; $subNo <= 5; $subNo++) {
		$matchColumns[$columnsPrefix . "_w". $subNo . "_raus"] = $formation[$teamPrefix . "_sub". $subNo . "_out"];
		$matchColumns[$columnsPrefix . "_w". $subNo . "_rein"] = $formation[$teamPrefix . "_sub". $subNo . "_in"];
		$matchColumns[$columnsPrefix . "_w". $subNo . "_minute"] = $formation[$teamPrefix . "_sub". $subNo . "_minute"];
		$matchColumns[$columnsPrefix . "_w". $subNo . "_condition"] = $formation[$teamPrefix . "_sub". $subNo . "_condition"];
	}

	$db->queryUpdate($matchColumns,"spiel", "id = %d", array($matchId));

	// create player records
	MatchSimulationExecutor::addPlayers($website, $db, $team, $formation, $teamPrefix);
}

$match = MatchesDataService::getMatchById($website, $db, $matchId, FALSE, FALSE);
if (!count($match)) {
	throw new Exception("illegal match id");
}

$positions = array('T','LV','IV', 'RV', 'LM', 'DM', 'ZM', 'OM', 'RM', 'LS', 'MS', 'RS');

// ******** form for adding players
echo "<form action=\"". $_SERVER['PHP_SELF'] . "\" class=\"form-horizontal\" method=\"post\">";
echo "<input type=\"hidden\" name=\"action\" value=\"create\">";
echo "<input type=\"hidden\" name=\"site\" value=\"$site\">";
echo "<input type=\"hidden\" name=\"match\" value=\"$matchId\">";
echo '<input type="hidden" name="admincenter_csrf" value="'.acEsc($acCsrf).'">';

echo "<fieldset><legend>".getMessage("match_manage_createplayer_title") ."</legend>";

echo "<div class=\"control-group\">";
echo "<label class=\"control-label\" for=\"team_id\">". getMessage("entity_player_verein_id") . "</label>";
echo "<div class=\"controls\">";
echo "<select name=\"team_id\" id=\"team_id\">";
echo "<option value=\"". $match["match_home_id"] . "\">". escapeOutput($match["match_home_name"]) . "</option>";
echo "<option value=\"". $match["match_guest_id"] . "\">". escapeOutput($match["match_guest_name"]) . "</option>";
echo "</select>";
echo "</div>";
echo "</div>";

echo FormBuilder::createFormGroup($i18n, "playerid", array("type" => "foreign_key",
		"jointable" => "spieler",
		"entity" => "player",
		"labelcolumns" => "vorname,nachname,kunstname"), "", "match_manage_createplayer_label_");

echo "<div class=\"control-group\">";
echo "<label class=\"control-label\" for=\"position\">". getMessage("entity_player_position_main") . "</label>";
echo "<div class=\"controls\">";
echo "<select name=\"position\" id=\"position\">";
foreach ($positions as $position) {
	echo "<option value=\"". $position . "\">". getMessage("option_" . $position). "</option>";
}
echo "</select>";
echo "</div>";
echo "</div>";


echo "</fieldset>";
echo "<div class=\"form-actions\">";
echo "<button type=\"submit\" class=\"btn btn-primary\">". getMessage("button_save") . "</button>";
echo "</div></form>";

// ******** list players and enable editing

echo "<form action=\"". $_SERVER['PHP_SELF'] . "\" method=\"post\">";
echo "<input type=\"hidden\" name=\"site\" value=\"$site\"/>";
echo "<input type=\"hidden\" name=\"action\" value=\"update\"/>";
echo "<input type=\"hidden\" name=\"match\" value=\"$matchId\"/>";
echo '<input type="hidden" name="admincenter_csrf" value="'.acEsc($acCsrf).'">';
echo '<label><input type="checkbox" name="confirm_stats_changes" value="1" required> Änderungen an den Spielstatistiken bestätigen</label>';

foreach ($teamPrefixes as $teamPrefix) {
	echo "<h2><a href=\"".getInternalUrl("team", "id=" . $match["match_". $teamPrefix . "_id"]) . "\" target=\"_blank\">". escapeOutput($match["match_". $teamPrefix . "_name"]) . "</a></h2>";

	// tactic
	echo "<div class=\"form-horizontal\">";
	echo FormBuilder::createFormGroup($i18n, $teamPrefix . "_offensive", array("type" => "number",
			"value" => $match["match_". $teamPrefix . "_offensive"]), $match["match_". $teamPrefix . "_offensive"], "formation_");
	echo FormBuilder::createFormGroup($i18n, $teamPrefix . "_longpasses", array("type" => "boolean",
			"value" => $match["match_". $teamPrefix . "_longpasses"]), $match["match_". $teamPrefix . "_longpasses"], "formation_");
	echo FormBuilder::createFormGroup($i18n, $teamPrefix . "_counterattacks", array("type" => "boolean",
			"value" => $match["match_". $teamPrefix . "_counterattacks"]), $match["match_". $teamPrefix . "_counterattacks"], "formation_");
	echo "</div>";

	// get existing players
	$playerTable = "spiel_berechnung SB";
	$playerTable .= " INNER JOIN spieler S ON S.id = SB.spieler_id";

	$result = $db->querySelect("SB.*", $playerTable, "spiel_id = %d AND team_id = %d ORDER BY feld ASC, field(SB.position_main, 'T', 'LV', 'IV', 'RV', 'DM', 'LM', 'ZM', 'RM', 'OM', 'LS', 'MS', 'RS')", array($matchId, $match["match_". $teamPrefix . "_id"]));
	$playersCount = $result->num_rows;

	// no player records
	if (!$playersCount) {
		echo createInfoMessage("", getMessage("match_manage_playerstatistics_noitems"));

		// check if any formation is available
		$fresult = $db->querySelect("COUNT(*) AS hits","aufstellung", "verein_id = %d", $match["match_". $teamPrefix . "_id"]);
		$formationCount = $fresult->fetch_array();
		$fresult->free();
		if ($formationCount && $formationCount["hits"]) {
			if (empty($admin['r_demo'])) echo '<p><button class="btn" type="submit" name="player_stats_action" value="generate:'.$teamPrefix.'">'
				.acEsc(getMessage('match_manage_playerstatistics_createfromfrmation')).'</button></p>';
		} else {
			echo "<p><i class=\"fa-solid text-warning fa-triangle-exclamation\"></i> ". getMessage("match_manage_playerstatistics_noformationavailable") . "</p>";
		}

		// list player records
	} else {
		$players = array();
		echo "<table class=\"table table-bordered table-striped table-hover\">";
		echo "<thead>";
		echo "<tr>";
		echo "<th>". getMessage("entity_player_position") . "</th>";
		echo "<th>". getMessage("entity_player") . "</th>";

		foreach ($formFields as $formField) {
			echo "<th>". getMessage("match_manage_" . $formField) . "</th>";
		}

		echo "</tr>";
		echo "</thead>";
		echo "<tbody>";

		$playerIds = array();
		while ($player = $result->fetch_array()) {
			$playerIds[] = $player["spieler_id"];
			$players[$player["spieler_id"]] = $player["name"];

			$fieldPrefix = "pl" . $player["spieler_id"];

			echo "<tr>";

			echo "<td>";
			echo "<select name=\"" . $fieldPrefix . "_pos\" class=\"input-medium\">";

			// position
			foreach ($positions as $position) {
				echo "<option value=\"". $position . "\"";
				if ($position == $player["position_main"]) echo " selected";
				echo ">". getMessage("option_" . $position). "</option>";
			}
			echo "</select><br/>";
			echo "<select name=\"" . $fieldPrefix . "_feld\" class=\"input-medium\">";
			echo "<option value=\"1\"";
			if ($player["feld"] === "1") echo " selected";
			echo ">". getMessage("match_manage_position_field_1") . "</option>";

			echo "<option value=\"Ersatzbank\"";
			if ($player["feld"] === "Ersatzbank") echo " selected";
			echo ">". getMessage("match_manage_position_field_bench") . "</option>";

			echo "<option value=\"Ausgewechselt\"";
			if ($player["feld"] === "Ausgewechselt") echo " selected";
			echo ">". getMessage("match_manage_position_field_substituted") . "</option>";
			echo "</select></td>";

			// name
			echo "<td>". acEsc($player["name"]);
			if (empty($admin['r_demo'])) echo ' <button class="btn btn-sm" type="submit" name="player_stats_action" value="delete:'.(int)$player['spieler_id'].'">'
				.acEsc(getMessage('manage_delete')).'</button>';
			echo "</td>";

			// statistics
			foreach ($formFields as $formField) {
				echo "<td><input type=\"text\" class=\"input-mini\" name=\"". $fieldPrefix . "_". $formField . "\" title=\"". getMessage("match_manage_" . $formField) . "\" value=\"". $player[$formField] . "\"/></td>";
			}

			echo "</tr>";
		}

		echo "</tbody>";
		echo "</table>";
		echo "<input type=\"hidden\" name=\"". $teamPrefix . "_players\" value=\"". implode(";", $playerIds) . "\"/>";

		// substitutions
		echo "<h4>". getMessage("match_manage_substitutions") . "</h4>";
		?>
		<table class="table table-striped">
			<thead>
				<tr>
					<th><?php echo getMessage("match_manage_substitutions_out") ?></th>
					<th><?php echo getMessage("match_manage_substitutions_in") ?></th>
					<th><?php echo getMessage("match_manage_substitutions_condition") ?></th>
					<th><?php echo getMessage("match_manage_substitutions_minute") ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				for ($subNo = 1; $subNo <= 5; $subNo++) {
					echo "<tr>";

					// out
					echo "<td><select name=\"". $teamPrefix . "_sub" . $subNo . "_out\"><option> </option>";
					foreach ($players as $playerId => $playerName) {
						echo "<option value=\"". $playerId . "\"";
						if ($match["match_". $teamPrefix . "_sub" . $subNo . "_out"] == $playerId) echo " selected";
						echo ">". escapeOutput($playerName) . "</option>";
					}
					echo "</select></td>";

					// in
					echo "<td><select name=\"". $teamPrefix . "_sub" . $subNo . "_in\"><option> </option>";
					foreach ($players as $playerId => $playerName) {
						echo "<option value=\"". $playerId . "\"";
						if ($match["match_". $teamPrefix . "_sub" . $subNo . "_in"] == $playerId) echo " selected";
						echo ">". escapeOutput($playerName) . "</option>";
					}
					echo "</select></td>";

					// condition
					echo "<td><select name=\"". $teamPrefix . "_sub" . $subNo . "_condition\"><option> </option>";

					echo "<option value=\"Tie\"";
					if ($match["match_". $teamPrefix . "_sub" . $subNo . "_condition"] == "Tie") echo " selected";
					echo ">". getMessage("match_manage_substitutions_condition_tie") . "</option>";

					echo "<option value=\"Leading\"";
					if ($match["match_". $teamPrefix . "_sub" . $subNo . "_condition"] == "Leading") echo " selected";
					echo ">". getMessage("match_manage_substitutions_condition_leading") . "</option>";

					echo "<option value=\"Deficit\"";
					if ($match["match_". $teamPrefix . "_sub" . $subNo . "_condition"] == "Deficit") echo " selected";
					echo ">". getMessage("match_manage_substitutions_condition_deficit") . "</option>";

					echo "</td>";

					// minute
					echo "<td><input class=\"input-mini\" type=\"number\" name=\"". $teamPrefix . "_sub" . $subNo . "_minute\" value=\"". $match["match_". $teamPrefix . "_sub" . $subNo . "_minute"] . "\"/></td>";

					echo "</tr>";
				}
				?>
			</tbody>
		</table>
		<?php
	}
	$result->free();
}

echo "<div class=\"form-actions\">";
echo "<button type=\"submit\" class=\"btn btn-primary\">". getMessage("button_save") . "</button>";
echo " <button type=\"reset\" class=\"btn\">". getMessage("button_reset") . "</button>";
echo "</div></form>";

?>
