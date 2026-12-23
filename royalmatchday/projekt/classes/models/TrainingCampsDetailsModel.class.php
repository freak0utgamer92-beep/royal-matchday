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
 * @author Ingo Hofmann
 */
class TrainingCampsDetailsModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return TRUE;
	}

	public function getTemplateParameters() {

		$camp = TrainingcampsDataService::getCampById($this->_websoccer, $this->_db, $this->_websoccer->getRequestParameter("id"));
		if (!$camp) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}

		$defaultDate = getNowAsTimestamp() + 24 * 3600;
		$teamId = $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		if ($teamId < 1) {
			throw new Exception(getMessage("feature_requires_team"));
		}
		$camp = array_merge($camp, $this->buildPresentation($camp));
		$budget = 0;
		$bRes = $this->_db->querySelect('finanz_budget', 'verein', 'id = %d', $teamId, 1);
		$bRow = $bRes->fetch_array(); $bRes->free();
		$budget = (int) ($bRow['finanz_budget'] ?? 0);
		
		// Try to get players count
		$playerCount = 0;
		try {
			$players = PlayersDataService::getPlayersOfTeamById($this->_websoccer, $this->_db, $teamId);
			$playerCount = count($players);
		} catch (Exception $e) {
			// If an error occurs, log it but continue
			error_log("Error fetching players for team " . $teamId . ": " . $e->getMessage());
			$playerCount = 0;
		}
		
		// If no players found, try alternative query to check if team exists and has players
		if ($playerCount == 0) {
			try {
				$result = $this->_db->querySelect('id', 'spieler', 'verein_id = %d', $teamId);
				$playerCount = $result->num_rows;
				$result->free();
			} catch (Exception $e) {
				// Ignore error
			}
		}
		$billingPlayerCount = $playerCount;
		if (!empty($camp['include_reserve'])) { $r=@$this->_db->connection->query("SELECT COUNT(S.id) amount FROM verein V INNER JOIN spieler S ON S.verein_id=V.id WHERE V.parent_club_id=".(int)$teamId." AND V.is_reserve=1 AND S.status='1'"); if($r){$x=$r->fetch_assoc();$billingPlayerCount+=(int)($x['amount']??0);$r->free();} }
		if (!empty($camp['include_youth'])) { $r=@$this->_db->connection->query("SELECT COUNT(id) amount FROM youthplayer WHERE team_id=".(int)$teamId); if($r){$x=$r->fetch_assoc();$billingPlayerCount+=(int)($x['amount']??0);$r->free();} }

		return array(
			"camp" => $camp, 
			"defaultDate" => $defaultDate, 
			"teamPlayerCount" => max(0, $playerCount),
			"billingPlayerCount" => max(0, $billingPlayerCount),
			"campMinDays" => 3,
			"campMaxDays" => 7
			,"teamBudget" => $budget
		);
	}

	private function buildPresentation(array $camp) {
		$countryRaw = trim((string) ($camp['country'] ?? ''));
		$country = strtolower($countryRaw);
		$name = trim((string) ($camp['name'] ?? 'Trainingslager'));
		$location = trim((string) ($camp['city'] ?? '')) ?: $name;
		if (empty($camp['city']) && strpos($name, ' - ') !== false) { $parts = explode(' - ', $name, 2); $location = trim((string) ($parts[1] ?? $parts[0])); }
		$image = 'munich.webp'; $flag = '🌍'; $continent = (string) ($camp['continent'] ?? 'Europa');
		if (strpos($country, 'deutsch') !== false || strpos($country, 'german') !== false) { $image='munich.webp'; $flag='🇩🇪'; }
		elseif (strpos($country, 'span') !== false) { $image='barcelona.webp'; $flag='🇪🇸'; }
		elseif (strpos($country, 'brasil') !== false) { $image='saopaulo.webp'; $flag='🇧🇷'; $continent='Südamerika'; }
		elseif (strpos($country, 'argentin') !== false) { $image='saopaulo.webp'; $flag='🇦🇷'; $continent='Südamerika'; }
		elseif (strpos($country, 'dubai') !== false || strpos($country, 'emirat') !== false || strpos($country, 'vae') !== false) { $image='dubai.webp'; $flag='🇦🇪'; $continent='Asien'; }
		elseif (strpos($country, 'england') !== false) { $image='london.webp'; $flag='🏴'; }
		elseif (strpos($country, 'ital') !== false) { $image='coverciano.webp'; $flag='🇮🇹'; }
		elseif (strpos($country, 'nieder') !== false || strpos($country, 'nether') !== false) { $image='amsterdam.webp'; $flag='🇳🇱'; }
		elseif (strpos($country, 'portu') !== false) { $image='lisbon.webp'; $flag='🇵🇹'; }
		elseif (strpos($country, 'austral') !== false) { $image='lisbon.webp'; $flag='🇦🇺'; $continent='Ozeanien'; }
		// Auch die Detail- und Buchungsseite verwendet das im Admin hinterlegte Bild.
		$uploadedLogo = basename(trim((string) ($camp['logo'] ?? '')));
		$visualPath = strlen($uploadedLogo) ? 'uploads/trainingcamp/' . rawurlencode($uploadedLogo) : 'img/trainingcamp/' . $image;
		$cost = max(0, (int) ($camp['costs'] ?? 0));
		$infra = (array) ($camp['infrastructure'] ?? array());
		$rating = isset($camp['overall_override']) && $camp['overall_override'] !== null ? (float) $camp['overall_override'] : max(3.5, min(5.0, round(3.4 + (($cost - 120000) / 90000) * 1.4, 1)));
		if ($infra && empty($camp['overall_override'])) $rating = round(array_sum($infra) / max(1, count($infra)) / 20, 1);
		return array(
			'display_name' => strtoupper($location), 'region' => $location, 'flag' => $flag, 'continent' => $continent,
			'visual_path' => $visualPath, 'rating' => $rating,
			'infra_training' => isset($infra['training']) ? round($infra['training'] / 20, 1) : min(5.0, $rating + 0.3), 'infra_hotel' => isset($infra['hotel']) ? round($infra['hotel'] / 20, 1) : max(3.5, $rating - 0.2),
			'infra_food' => isset($infra['food']) ? round($infra['food'] / 20, 1) : max(3.5, $rating), 'infra_medical' => isset($infra['medical']) ? round($infra['medical'] / 20, 1) : min(5.0, $rating + 0.1),
			'description' => (string) (($camp['long_description'] ?? '') ?: (($camp['short_description'] ?? '') ?: 'Exzellente Bedingungen für ein intensives Trainingslager. Die moderne Anlage bietet professionelle Trainingsplätze und ein optimales Umfeld für die Vorbereitung auf die neue Saison.'))
		);
	}

}

?>
