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
class TrainingCampsModel implements IModel {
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
		$user = $this->_websoccer->getUser();
		$teamId = $user->getClubId($this->_websoccer, $this->_db);
		if ($teamId < 1) {
			throw new Exception(getMessage("feature_requires_team"));
		}

		$camps = array();
		$bookedCamp = array();

		$bookedCamps = TrainingcampsDataService::getCampBookingsByTeam($this->_websoccer, $this->_db, $teamId);
		$activeCampUi = array();
		$activeCampHistory = null;

		$listCamps = TRUE;
		if (count($bookedCamps)) {

			$bookedCamp = $bookedCamps[0];
			if ($bookedCamp["date_end"] < getNowAsTimestamp()) {
				TrainingcampsDataService::executeCamp($this->_websoccer, $this->_db, $teamId, $bookedCamp);
				$bookedCamp = array();
			} else {
				$listCamps = FALSE;
				$bookedCamp = array_merge($bookedCamp, $this->buildCampPresentation($bookedCamp, 0));
				$startTs = (int) ($bookedCamp['date_start'] ?? 0);
				$endTs = (int) ($bookedCamp['date_end'] ?? 0);
				$nowTs = (int) getNowAsTimestamp();
				$totalDays = max(1, (int) floor(($endTs - $startTs) / 86400) + 1);
				$currentDay = max(1, min($totalDays, (int) floor(($nowTs - $startTs) / 86400) + 1));
				$daysLeft = max(0, (int) ceil(($endTs - $nowTs) / 86400));

				$mods = TrainingcampsDataService::getActiveCampModifiersForTeam($this->_websoccer, $this->_db, $teamId);
				$friendlyRows = TrainingcampsDataService::getCampFriendlyMatchesOverview($this->_db, $teamId, $startTs, $endTs, 5);
				$playerForecast = TrainingcampsDataService::getCampPlayerForecast($this->_websoccer, $this->_db, $teamId, $startTs, $endTs, 6);
				$devReport = TrainingcampsDataService::getCampPlayerDevelopmentReport($this->_websoccer, $this->_db, $teamId, $startTs, $endTs, $mods);
				$timelineReport = TrainingcampsDataService::getCampTimelineReport($this->_websoccer, $this->_db, $teamId, $bookedCamp, $mods, $devReport);

				$relevantFriendlies = count($friendlyRows);
				$remainingRelevantFriendlies = max(0, 5 - $relevantFriendlies);

				$activeCampUi = array(
					'total_days' => $totalDays,
					'current_day' => $currentDay,
					'days_left' => $daysLeft,
					'friendly_rows' => $friendlyRows,
					'player_forecast' => $playerForecast,
					'dev_report' => $devReport,
					'timeline_report' => $timelineReport,
					'relevant_friendlies' => $relevantFriendlies,
					'remaining_relevant_friendlies' => $remainingRelevantFriendlies,
					'mods' => $mods,
					'focus_label' => (string) ($bookedCamp['focus_label'] ?? 'Saisonvorbereitung'),
					'focus_attributes' => (array) ($bookedCamp['focus_attribute_labels'] ?? array()),
				);
				$activeCampHistory = TrainingcampsDataService::getHistoryForBooking($this->_db, $teamId, (int) $bookedCamp['id']);
			}

		}

		$lastCampHistory = null;
		try {
			$lastCampHistory = TrainingcampsDataService::getLastCompletedHistory($this->_db, $teamId);
		} catch (\Throwable $e) {
			$lastCampHistory = null;
		}

		// Camps remain available for archive comparison even while one is booked.
		{
			$camps = TrainingcampsDataService::getCamps($this->_websoccer, $this->_db);
			usort($camps, function($a, $b) {
				if (isset($a['sort_order']) || isset($b['sort_order'])) { $cmp=(int)($a['sort_order']??100)<=>(int)($b['sort_order']??100); if($cmp!==0)return $cmp; }
				return $this->campSortWeight((string) ($a['country'] ?? '')) <=> $this->campSortWeight((string) ($b['country'] ?? ''));
			});
			foreach ($camps as $index => $camp) {
				$country = (string) ($camp['country'] ?? '');
				$camps[$index]['continent'] = $this->mapCountryToContinent($country);
				$camps[$index] = array_merge($camps[$index], $this->buildCampPresentation($camp, $index));
			}
		}
		$campHistories = array(); $historyAggregate = array();
		try {
			$campHistories = TrainingcampsDataService::getCompletedHistories($this->_db, $teamId, 12);
			$historyAggregate = TrainingcampsDataService::buildHistoryAggregate($campHistories);
		} catch (\Throwable $e) { $campHistories = array(); $historyAggregate = array(); }
		$teamBudget = 0;
		$budgetRes = $this->_db->querySelect('finanz_budget', 'verein', 'id = %d', $teamId, 1);
		$budgetRow = $budgetRes->fetch_array();
		$budgetRes->free();
		$teamBudget = (int) ($budgetRow['finanz_budget'] ?? 0);

		return array(
			"bookedCamp" => $bookedCamp,
			"camps" => $camps,
			"activeCampUi" => $activeCampUi,
			"activeCampHistory" => $activeCampHistory,
			"lastCampHistory" => $lastCampHistory,
			"campHistories" => $campHistories,
			"historyAggregate" => $historyAggregate,
			"teamBudget" => $teamBudget
		);
	}

	private function buildCampPresentation(array $camp, $index) {
		$country = strtolower(trim((string) ($camp['country'] ?? '')));
		$name = trim((string) ($camp['name'] ?? 'Trainingslager'));
		$displayName = $name;
		if (strpos($name, ' - ') !== false) {
			$parts = explode(' - ', $name, 2);
			$displayName = trim((string) ($parts[1] ?? $parts[0]));
		}
		$image = 'munich.webp'; $flag = '🌍'; $flagCode = 'world';
		if (strpos($country, 'deutsch') !== false || strpos($country, 'german') !== false) { $image = 'munich.webp'; $flag = '🇩🇪'; $flagCode = 'de'; $displayName = 'MÜNCHEN'; }
		elseif (strpos($country, 'span') !== false) { $image = 'barcelona.webp'; $flag = '🇪🇸'; $flagCode = 'es'; $displayName = 'BARCELONA'; }
		elseif (strpos($country, 'brasil') !== false) { $image = 'saopaulo.webp'; $flag = '🇧🇷'; $flagCode = 'br'; $displayName = 'SÃO PAULO'; }
		elseif (strpos($country, 'dubai') !== false || strpos($country, 'vae') !== false || strpos($country, 'emirat') !== false || strpos($country, 'katar') !== false) { $image = 'dubai.webp'; $flag = '🇦🇪'; $flagCode = 'ae'; $displayName = 'DUBAI'; }
		elseif (strpos($country, 'england') !== false || strpos($country, 'usa') !== false) { $image = 'london.webp'; $flag = (strpos($country, 'usa') !== false) ? '🇺🇸' : '🏴'; $flagCode = (strpos($country, 'usa') !== false) ? 'us' : 'gb'; $displayName = (strpos($country, 'usa') !== false) ? 'FLORIDA' : 'LONDON'; }
		elseif (strpos($country, 'ital') !== false) { $image = 'coverciano.webp'; $flag = '🇮🇹'; $flagCode = 'it'; $displayName = 'COVERCIANO'; }
		elseif (strpos($country, 'nieder') !== false || strpos($country, 'nether') !== false) { $image = 'amsterdam.webp'; $flag = '🇳🇱'; $flagCode = 'nl'; $displayName = 'AMSTERDAM'; }
		elseif (strpos($country, 'portu') !== false) { $image = 'lisbon.webp'; $flag = '🇵🇹'; $flagCode = 'pt'; $displayName = 'LISSABON'; }
		elseif (strpos($country, 'argentin') !== false) { $image = 'saopaulo.webp'; $flag = '🇦🇷'; $flagCode = 'ar'; }
		elseif (strpos($country, 'austral') !== false) { $image = 'lisbon.webp'; $flag = '🇦🇺'; $flagCode = 'au'; }
		elseif (strpos($country, 'japan') !== false) { $image = 'amsterdam.webp'; $flag = '🇯🇵'; $flagCode = 'jp'; }
		elseif (strpos($country, 'korea') !== false) { $image = 'amsterdam.webp'; $flag = '🇰🇷'; $flagCode = 'kr'; }
		elseif (strpos($country, 'schweiz') !== false) { $image = 'munich.webp'; $flag = '🇨🇭'; $flagCode = 'ch'; }
		elseif (strpos($country, 'island') !== false) { $image = 'munich.webp'; $flag = '🇮🇸'; $flagCode = 'is'; }
		elseif (strpos($country, 'marok') !== false) { $image = 'dubai.webp'; $flag = '🇲🇦'; $flagCode = 'ma'; }
		elseif (strpos($country, 'afrika') !== false) { $image = 'saopaulo.webp'; $flag = '🇿🇦'; $flagCode = 'za'; }
		elseif (strpos($country, 'mex') !== false) { $image = 'saopaulo.webp'; $flag = '🇲🇽'; $flagCode = 'mx'; }
		if (!empty($camp['city'])) $displayName = (string) $camp['city'];
		// Das Bild aus der Verwaltung hat Vorrang vor dem Länder-Standardbild.
		// basename verhindert, dass ein fehlerhafter Altdatenwert einen Pfad verlässt.
		$uploadedLogo = basename(trim((string) ($camp['logo'] ?? '')));
		$visualPath = strlen($uploadedLogo) ? 'uploads/trainingcamp/' . rawurlencode($uploadedLogo) : 'img/trainingcamp/' . $image;
		$cost = max(0, (int) ($camp['costs'] ?? 0));
		$infra=(array)($camp['infrastructure']??array());
		$rating = isset($camp['overall_override']) && $camp['overall_override'] !== null ? (float)$camp['overall_override'] : max(3.5, min(5.0, round(3.4 + (($cost - 120000) / 90000) * 1.4, 1)));
		if ($infra && empty($camp['overall_override'])) $rating=round(array_sum($infra)/max(1,count($infra))/20,1);
		return array(
			'display_name' => strtoupper($displayName), 'flag' => $flag, 'flag_code' => $flagCode,
			'visual_path' => $visualPath,
			'rating' => $rating, 'stars_full' => max(3, min(5, (int) round($rating))),
			'duration_label' => (int)($camp['min_days']??3) . ' - ' . (int)($camp['max_days']??7) . ' Tage',
			'infra_training' => min(5.0, $rating + 0.2), 'infra_hotel' => max(3.5, $rating),
			'infra_food' => max(3.5, $rating - 0.1), 'infra_medical' => min(5.0, $rating + 0.1),
			'list_index' => (int) $index
		);
	}

	private function campSortWeight($country) {
		$c = strtolower(trim((string) $country));
		$priority = array('deutsch' => 10, 'german' => 10, 'span' => 20, 'brasil' => 30, 'dubai' => 40, 'vae' => 40, 'emirat' => 40, 'england' => 50, 'ital' => 60, 'nieder' => 70, 'nether' => 70, 'portu' => 80);
		foreach ($priority as $needle => $weight) if (strpos($c, $needle) !== false) return $weight;
		return 100 + (int) sprintf('%u', crc32($c)) % 1000;
	}

	private function resolveSeasonIdForTeam($teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) return 0;
		$res = $this->_db->querySelect(
			'MAX(saison_id) AS sid',
			'spiel',
			"(spieltyp = 'Ligaspiel') AND saison_id IS NOT NULL AND saison_id > 0 AND (home_verein = %d OR gast_verein = %d)",
			array($teamId, $teamId),
			1
		);
		$row = $res->fetch_array();
		$res->free();
		$sid = (int) ($row['sid'] ?? 0);
		if ($sid > 0) return $sid;

		$tRes = $this->_db->querySelect('liga_id', 'verein', 'id = %d', $teamId, 1);
		$team = $tRes->fetch_array();
		$tRes->free();
		$leagueId = (int) ($team['liga_id'] ?? 0);
		if ($leagueId < 1) return 0;

		$sRes = $this->_db->querySelect('id', 'saison', 'liga_id = %d AND beendet = 0 ORDER BY id DESC', $leagueId, 1);
		$season = $sRes->fetch_array();
		$sRes->free();
		return (int) ($season['id'] ?? 0);
	}

	private function mapCountryToContinent($country) {
		$c = strtolower(trim((string) $country));
		if ($c === '') return 'Sonstige';

		$europe = array('deutschland', 'germany', 'oesterreich', 'österreich', 'austria', 'schweiz', 'switzerland', 'italien', 'italy', 'spanien', 'spain', 'portugal', 'frankreich', 'france', 'niederlande', 'netherlands', 'england', 'uk', 'vereinigtes königreich', 'polen', 'poland', 'kroatien', 'croatia', 'griechenland', 'greece');
		$southAmerica = array('brasilien', 'brazil', 'argentinien', 'argentina', 'chile', 'kolumbien', 'colombia', 'uruguay', 'peru');
		$northAmerica = array('usa', 'united states', 'kanada', 'canada', 'mexiko', 'mexico');
		$africa = array('suedafrika', 'südafrika', 'south africa', 'marokko', 'morocco', 'aegypten', 'ägypten', 'egypt');
		$asia = array('japan', 'china', 'suedkorea', 'südkorea', 'south korea', 'katar', 'qatar', 'vereinigte arabische emirate', 'uae');
		$oceania = array('australien', 'australia', 'neuseeland', 'new zealand');

		if (in_array($c, $europe, true)) return 'Europa';
		if (in_array($c, $southAmerica, true)) return 'Suedamerika';
		if (in_array($c, $northAmerica, true)) return 'Nordamerika';
		if (in_array($c, $africa, true)) return 'Afrika';
		if (in_array($c, $asia, true)) return 'Asien';
		if (in_array($c, $oceania, true)) return 'Ozeanien';
		return 'Sonstige';
	}

}

?>
