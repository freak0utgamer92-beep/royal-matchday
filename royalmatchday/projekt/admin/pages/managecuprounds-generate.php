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

$mainTitle = getMessage("managecuprounds_generate_navlabel");

echo "<h1>$mainTitle</h1>";

if (!$admin["r_admin"] && !$admin["r_demo"] && !$admin["r_spiele"]) {
	throw new Exception(getMessage("error_access_denied"));
}

$roundid = (isset($_REQUEST["round"]) && is_numeric($_REQUEST["round"])) ? $_REQUEST["round"] : 0;

$result = $db->querySelect("R.id AS round_id,R.name AS round_name,firstround_date,secondround_date,C.id AS cup_id,C.name as cup_name",
		"_cup_round AS R INNER JOIN cup AS C ON C.id = R.cup_id","R.id = %d", $roundid);
$round = $result->fetch_array();
$result->free();
if (!isset($round["round_name"])) {
	throw new Exception("illegal round id");
}

echo "<h2>". getMessage("entity_cup") . " - " . escapeOutput($round["round_name"]) . "</h2>";

$isInternationalCup = false;
if (class_exists('FederationDataService')) {
	FederationDataService::ensureSchema($db);
}
$intCheck = $db->querySelect('id', 'federation_competition', "competition_type = 'international' AND name = '%s'", $round['cup_name'], 1);
$intRow = $intCheck->fetch_array();
$intCheck->free();
if ($intRow) {
	$isInternationalCup = true;
}

// ****** Generate matches ***********
if ($action == "generate" && isset($_POST["teams"]) && is_array($_POST["teams"])) {
	if ($admin["r_demo"]) {
		throw new Exception(getMessage("validationerror_no_changes_as_demo"));
	}

	$teamIds = $_POST["teams"];
	
	// Validate: Remove duplicates and check for duplicate team selections
	$teamIds = array_map('intval', $teamIds);
	$teamIds = array_unique($teamIds);
	$teamIds = array_values($teamIds); // Re-index array
	
	// Validate: Must have even number of teams for K.O. matches
	if (count($teamIds) < 2) {
		throw new Exception("Es müssen mindestens 2 Teams ausgewählt werden.");
	}
	if (count($teamIds) % 2 !== 0) {
		throw new Exception("Es muss eine gerade Anzahl von Teams ausgewählt werden (z.B. 2, 4, 8, 16 Teams).");
	}
	
	shuffle($teamIds);

	$insertTable = "spiel";

	// create combinations
	while(count($teamIds) > 1) {
		$homeTeamId = array_pop($teamIds);
		$guestTeamId = array_pop($teamIds);

		// create first round
		$db->queryInsert(array(
				"spieltyp" => "Pokalspiel",
				"pokalname" => $round["cup_name"],
				"pokalrunde" => $round["round_name"],
				"datum" => $round["firstround_date"],
				"home_verein" => $homeTeamId,
				"gast_verein" => $guestTeamId
				), $insertTable);
		$mid = (int) $db->getLastInsertedId();
		if ($mid > 0 && class_exists('RefereeDataService')) {
			try {
				$mi = array(
					'match_id' => $mid,
					'referee_id' => 0,
					'minutes' => 0,
					'type' => 'Pokalspiel',
					'home_id' => (int) $homeTeamId,
					'guest_id' => (int) $guestTeamId,
					'home_match_country' => '',
					'match_league_id' => 0,
					'cup_name' => (string) $round["cup_name"],
					'cup_roundname' => (string) $round["round_name"],
				);
				$rid = RefereeDataService::pickRefereeForMatch($db, $mi);
				if ($rid > 0) {
					$db->queryUpdate(array('referee_id' => (int) $rid), 'spiel', 'id = %d', $mid);
				}
			} catch (Exception $e) {
			}
		}

		// create second round
		if ($round["secondround_date"]) {
			$db->queryInsert(array(
					"spieltyp" => "Pokalspiel",
					"pokalname" => $round["cup_name"],
					"pokalrunde" => $round["round_name"],
					"datum" => $round["secondround_date"],
					"home_verein" => $guestTeamId,
					"gast_verein" => $homeTeamId
			), $insertTable);
			$mid2 = (int) $db->getLastInsertedId();
			if ($mid2 > 0 && class_exists('RefereeDataService')) {
				try {
					$mi2 = array(
						'match_id' => $mid2,
						'referee_id' => 0,
						'minutes' => 0,
						'type' => 'Pokalspiel',
						'home_id' => (int) $guestTeamId,
						'guest_id' => (int) $homeTeamId,
						'home_match_country' => '',
						'match_league_id' => 0,
						'cup_name' => (string) $round["cup_name"],
						'cup_roundname' => (string) $round["round_name"],
					);
					$rid2 = RefereeDataService::pickRefereeForMatch($db, $mi2);
					if ($rid2 > 0) {
						$db->queryUpdate(array('referee_id' => (int) $rid2), 'spiel', 'id = %d', $mid2);
					}
				} catch (Exception $e) {
				}
			}
		}
	}

	echo createSuccessMessage(getMessage("managecuprounds_generate_success"), "");
	echo "<p><a href=\"?site=managecuprounds&cup=". $round["cup_id"] . "\" class=\"btn btn-primary\">" . getMessage("managecuprounds_generate_success_overviewlink") ."</a></p>";
	if ($isInternationalCup) {
		$db->executeQuery("UPDATE federation_international_block SET consumed = 1 WHERE consumed = 0");
	}
}

// ****** Display selection form ***********
?>

	<div id="noCupPossibleAlert" class="alert" style="display: none;">
		<h5><?php echo getMessage("managecuprounds_generate_noroundspossible"); ?></h5>
	</div>
	<div id="possibleCupRoundsAlert" class="alert alert-info" style="display: none;">
		<h5><?php echo getMessage("managecuprounds_generate_possiblerounds"); ?>: <span id="roundsNo">0</span></h5>
	</div>

  <form action="<?php echo $_SERVER['PHP_SELF']; ?>" method="post" class="form-horizontal">
    <input type="hidden" name="action" value="generate">
	<input type="hidden" name="site" value="<?php echo $site; ?>">
	<input type="hidden" name="round" value="<?php echo $roundid; ?>">

	<fieldset>
    	<legend><?php echo getMessage("managecuprounds_generate_formlabel"); ?> (<span id="numberOfTeamsSelected">0</span>)</legend>

		<div style="width: 600px; height: 300px; overflow: auto; border: 1px solid #cccccc;">
			<table class="table table-striped table-hover">
				<colgroup>
					<col style="width: 30px">
					<col>
					<col>
				</colgroup>
				<thead>
					<tr>
						<th>&nbsp;</th>
						<th><?php echo getMessage("entity_club")?></th>
						<th><?php echo getMessage("entity_league")?></th>
					</tr>
				</thead>
				<tbody>
					<?php
					$whereCond = "1=1";
					if ($isInternationalCup) {
						$whereCond .= " AND T.id NOT IN (SELECT team_id FROM federation_international_block WHERE consumed = 0)";
					}
					$whereCond .= " ORDER BY team_name ASC";
					$result = $db->querySelect("T.id AS team_id,T.name AS team_name,L.name AS league_name,L.land AS league_country",
							"verein AS T LEFT JOIN liga AS L ON L.id = T.liga_id",
							$whereCond);

					while ($team = $result->fetch_array()) {
						echo "<tr>";
						echo "<td><input type=\"checkbox\" class=\"teamForCupCheckbox\" name=\"teams[]\" value=\"". $team["team_id"] . "\"></td>";
						echo "<td class=\"tableRowSelectionCell\">". escapeOutput($team["team_name"]) . "</td>";
						echo "<td class=\"tableRowSelectionCell\">". escapeOutput($team["league_name"] . " (" . $team["league_country"] . ")") . "</td>";
						echo "</tr>";
					}
					$result->free();
					?>
				</tbody>
			</table>
		</div>
	</fieldset>
	<div class="form-actions">
		<input type="submit" class="btn btn-primary" accesskey="s" title="Alt + s" value="<?php echo getMessage("managecuprounds_generate_submitbutton"); ?>">
		<?php
		echo " <a href=\"?site=managecuprounds&cup=". $round["cup_id"] . "\" class=\"btn\">" . getMessage("button_cancel") ."</a>";
		?>
	</div>
  </form>