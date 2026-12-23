<?php

require_once(__DIR__ . '/ScoutingWatchlistModel.class.php');
require_once(__DIR__ . '/../services/ScoutingScoutDataService.class.php');
require_once(__DIR__ . '/../services/ScoutingSearchOrderDataService.class.php');

class ScoutingScoutsModel extends ScoutingWatchlistModel {
	public function getTemplateParameters() {
		$clubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		if ($clubId < 1) {
			throw new Exception(getMessage("feature_requires_team"));
		}

		$tab = (string) $this->_websoccer->getRequestParameter('tab');
		if (!in_array($tab, array('market', 'development', 'history'), true)) {
			$tab = 'own';
		}

		$scouts = ScoutingScoutDataService::getClubScouts($this->_db, $clubId);
		$market = ScoutingScoutDataService::getMarketScouts($this->_db, $clubId);
		$kpi = ScoutingScoutDataService::getKpis($this->_db, $clubId);
		$networkCoverage = ScoutingScoutDataService::getNetworkCoverage($this->_db, $clubId);
		$development = $this->buildDevelopment($scouts);
		$selectedDevelopment = $this->pickDevelopmentRow($development, (int) $this->_websoccer->getRequestParameter('scout'));

		return array(
			"scouting_current_tab" => $tab,
			"scouting_scouts" => $scouts,
			"scouting_market_scouts" => $market,
			"scouting_search_orders" => $this->decorateOrders(ScoutingSearchOrderDataService::getActive($this->_db, $clubId)),
			"scouting_scout_kpis" => $this->buildScoutKpis($kpi),
			"scouting_network_coverage" => $networkCoverage,
			"scouting_coverage" => ScoutingScoutDataService::getCoverageByContinent($this->_db, $clubId),
			"scouting_development" => $development,
			"scouting_development_selected" => $selectedDevelopment,
			"scouting_development_courses" => ScoutingScoutDataService::developmentCourses(),
			"scouting_history" => $this->buildHistory($scouts)
		);
	}

	private function buildScoutKpis(array $kpi) {
		return array(
			array('label' => 'Aktive Scouts', 'value' => $kpi['active'] . ' / ' . $kpi['max'], 'hint' => 'Max. ' . $kpi['max'] . ' Scouts', 'icon' => 'icon-binoculars', 'tone' => 'violet'),
			array('label' => 'Auf Mission', 'value' => (string) $kpi['mission'], 'hint' => $kpi['mission'] . ' Scouts unterwegs', 'icon' => 'icon-screenshot', 'tone' => 'green'),
			array('label' => 'Freie Scouts', 'value' => (string) $kpi['free'], 'hint' => 'Verfügbar für Aufträge', 'icon' => 'icon-user', 'tone' => 'gold'),
			array('label' => 'Gehaltskosten', 'value' => number_format($kpi['salary'], 0, ',', '.') . ' ' . getConfig('game_currency'), 'hint' => 'pro Saison', 'icon' => 'icon-money', 'tone' => 'gold'),
			array('label' => 'Netzwerkstärke', 'value' => $kpi['network'] . '%', 'hint' => 'Weltweite Abdeckung', 'icon' => 'icon-globe', 'tone' => 'blue')
		);
	}

	private function buildDevelopment(array $scouts) {
		$out = array();
		foreach ($scouts as $scout) {
			$out[] = array(
				'scout' => $scout,
				'monthly' => number_format(max(1.1, ((int) $scout['experience'] + (int) ($scout['scout_xp'] ?? 0) / 10) / 35), 1, ',', '.'),
				'attribute' => ((int) $scout['youth_rating'] >= (int) $scout['talent_rating']) ? 'Jugendscouting' : 'Talentbewertung',
				'before' => max(1, (int) $scout['youth_rating'] - 2),
				'after' => (int) $scout['youth_rating'],
				'points' => (int) ($scout['dev_points'] ?? 0),
				'region' => count($scout['regions']) ? $scout['regions'][0] : array('name' => 'Europa', 'value' => 50)
			);
		}
		return $out;
	}

	private function pickDevelopmentRow(array $development, $clubScoutId) {
		if ($clubScoutId > 0) {
			foreach ($development as $row) {
				if ((int) ($row['scout']['club_scout_id'] ?? 0) === $clubScoutId) {
					return $row;
				}
			}
		}
		return count($development) ? $development[0] : null;
	}

	private function buildHistory(array $scouts) {
		$out = array();
		$missions = array(
			array('Mittelstürmer', 'Südamerika', 'Brasilien', 'João Silva', 'Erfolgreich', 14, 28, 8),
			array('Innenverteidiger', 'Skandinavien', 'Norwegen', 'Magnus Holm', 'Erfolgreich', 10, 16, 5),
			array('Zentrales Mittelfeld', 'Westafrika', 'Nigeria', 'Chinedu Eze', 'Erfolgreich', 21, 24, 7),
			array('Rechter Außenstürmer', 'Südeuropa', 'Italien', 'Alessandro Ricci', 'Teilweise', 14, 18, 4)
		);
		for ($i = 0; $i < count($missions); $i++) {
			$scout = count($scouts) ? $scouts[$i % count($scouts)] : array('name' => '-', 'nationality' => '');
			$m = $missions[$i];
			$out[] = array(
				'title' => $m[0],
				'scout' => $scout,
				'region' => $m[1],
				'country' => $m[2],
				'player' => $m[3],
				'result' => $m[4],
				'duration' => $m[5],
				'found' => $m[6],
				'reports' => $m[7],
				'date' => date('d.m.Y', getNowAsTimestamp() - (($i + 4) * 86400))
			);
		}
		return $out;
	}

	private function decorateOrders(array $rows) {
		$out = array();
		foreach ($rows as $row) {
			$out[] = array(
				'id' => (int) ($row['id'] ?? 0),
				'title' => $this->positionTitle((string) ($row['position'] ?? 'ST')),
				'region' => $this->regionLabel((string) ($row['regions'] ?? 'europe')),
				'progress' => ScoutingSearchOrderDataService::computeProgress($row),
				'priority' => (string) ($row['priority'] ?? 'medium')
			);
		}
		return $out;
	}

	private function positionTitle($position) {
		$map = array('ST' => 'Mittelstürmer', 'IV' => 'Innenverteidiger', 'ZM' => 'Zentraler Mittelfeldspieler', 'TW' => 'Torwart');
		return $map[$position] ?? ($position ?: 'Alle Positionen');
	}

	protected function regionLabel($csv) {
		$key = trim(explode(',', $csv)[0]);
		$map = array('europe' => 'Europa', 'southamerica' => 'Südamerika', 'africa' => 'Afrika', 'asia' => 'Asien', 'northamerica' => 'Nordamerika', 'oceania' => 'Ozeanien');
		return $map[$key] ?? 'Weltweit';
	}
}

?>
