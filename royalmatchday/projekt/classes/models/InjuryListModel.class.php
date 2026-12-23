<?php

/**
 * Eingebettete Verletztenverwaltung des Kaders.
 * Es wird bewusst immer nur eine Mannschaft geladen: Profis, Reserve oder Jugend.
 */
class InjuryListModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return true;
	}

	public function getTemplateParameters() {
		$teamId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		if ($teamId < 1) {
			throw new Exception(getMessage('feature_requires_team'));
		}

		$proClubId = $teamId;
		$reserveClubId = 0;
		if (class_exists('ReserveTeamsDataService')) {
			try {
				ReserveTeamsDataService::ensureSchema($this->_db);
				$linked = ReserveTeamsDataService::getLinkedClubsByClubId($this->_db, $teamId);
				$proClubId = (int) (isset($linked['professional_club_id']) ? $linked['professional_club_id'] : $teamId);
				$reserveClubId = (int) (isset($linked['reserve_club_id']) ? $linked['reserve_club_id'] : 0);
			} catch (Exception $e) {
				$proClubId = $teamId;
				$reserveClubId = 0;
			}
		}

		if (class_exists('InjuriesDataService')) {
			try {
				InjuriesDataService::ensureSchema($this->_db);
			} catch (Exception $e) {
				// Die Liste bleibt auch mit den vorhandenen Verletzungsfeldern nutzbar.
			}
		}

		$selectedTeam = strtolower(trim((string) $this->_websoccer->getRequestParameter('it')));
		if (!in_array($selectedTeam, array('pro', 'reserve', 'youth'), true)) {
			$selectedTeam = 'pro';
		}

		$rows = array();
		if ($selectedTeam === 'reserve') {
			if ($reserveClubId > 0) {
				$rows = $this->_loadSeniorInjured($reserveClubId, 'reserve');
			}
		} elseif ($selectedTeam === 'youth') {
			$rows = $this->_loadYouthInjured($proClubId);
		} else {
			$rows = $this->_loadSeniorInjured($proClubId, 'pro');
		}

		return array(
			'injury_team' => $selectedTeam,
			'injury_rows' => $rows,
			'injury_summary' => $this->_buildSummary($rows),
			'injury_has_reserve' => $reserveClubId > 0,
			'injury_team_labels' => array(
				'pro' => 'Profis',
				'reserve' => 'Reserve',
				'youth' => 'Jugend',
			),
		);
	}

	private function _loadSeniorInjured($clubId, $scope) {
		$clubId = (int) $clubId;
		if ($clubId < 1 || !class_exists('InjuriesDataService')) {
			return array();
		}

		$out = array();
		try {
			$res = $this->_db->querySelect(
				'*',
				'spieler',
				'verein_id = %d AND verletzt > 0 AND (status = 1 OR status = \'1\') ORDER BY nachname ASC, vorname ASC',
				$clubId
			);
			while ($player = $res->fetch_array()) {
				$details = InjuriesDataService::getProInjuryDetailsForList($this->_db, (int) $player['id']);
				if (!$details) {
					continue;
				}
				$pseudonym = trim((string) (isset($player['kunstname']) ? $player['kunstname'] : ''));
				$name = $pseudonym !== '' ? $pseudonym : trim((string) $player['vorname'] . ' ' . (string) $player['nachname']);
				$out[] = $this->_decorateRow(array(
					'id' => (int) $player['id'],
					'player_name' => $name,
					'firstname' => (string) $player['vorname'],
					'lastname' => (string) $player['nachname'],
					'picture' => (string) (isset($player['picture']) ? $player['picture'] : ''),
					'age' => (int) (isset($player['age']) ? $player['age'] : 0),
					'position' => (string) (isset($player['position_main']) && $player['position_main'] !== '' ? $player['position_main'] : (isset($player['position']) ? $player['position'] : '–')),
					'injury_name' => (string) $details['injury_name'],
					'remaining_matches' => (int) $details['remaining_matches'],
					'duration_matches' => (int) $details['duration_matches'],
					'profile_page' => 'player',
					'picture_folder' => 'player',
					'scope' => $scope,
				));
			}
			$res->free();
		} catch (Exception $e) {
			return array();
		}
		return $out;
	}

	private function _loadYouthInjured($clubId) {
		if ((int) $clubId < 1 || !class_exists('InjuriesDataService') || !class_exists('YouthPlayersDataService')) {
			return array();
		}

		$out = array();
		try {
			$players = YouthPlayersDataService::getYouthPlayersOfTeam($this->_websoccer, $this->_db, (int) $clubId);
			foreach ($players as $player) {
				if ((int) (isset($player['verletzt']) ? $player['verletzt'] : 0) < 1) {
					continue;
				}
				$details = InjuriesDataService::getActiveInjuryDetailsForYouthPlayer($this->_db, (int) $player['id']);
				if (!$details) {
					continue;
				}
				$out[] = $this->_decorateRow(array(
					'id' => (int) $player['id'],
					'player_name' => trim((string) $player['firstname'] . ' ' . (string) $player['lastname']),
					'firstname' => (string) $player['firstname'],
					'lastname' => (string) $player['lastname'],
					'picture' => (string) (isset($player['picture']) ? $player['picture'] : ''),
					'age' => (int) (isset($player['age']) ? $player['age'] : 0),
					'position' => (string) (isset($player['position_main']) && $player['position_main'] !== '' ? $player['position_main'] : (isset($player['position']) ? $player['position'] : '–')),
					'injury_name' => (string) $details['injury_name'],
					'remaining_matches' => (int) $details['remaining_matches'],
					'duration_matches' => (int) $details['duration_matches'],
					'profile_page' => 'youthplayer',
					'picture_folder' => 'youthplayer',
					'scope' => 'youth',
				));
			}
		} catch (Exception $e) {
			return array();
		}
		return $out;
	}

	private function _decorateRow($row) {
		$remainingMatches = max(1, (int) $row['remaining_matches']);
		$durationMatches = max($remainingMatches, (int) $row['duration_matches']);
		$remainingDays = max(1, $remainingMatches * 3);
		$durationDays = max($remainingDays, $durationMatches * 3);
		$statusKey = $remainingDays >= 28 ? 'long' : ($remainingDays >= 8 ? 'medium' : 'short');
		$statusLabels = array('long' => 'Langzeit', 'medium' => 'Mittelfristig', 'short' => 'Kurzfristig');

		$row['remaining_days'] = $remainingDays;
		$row['duration_days'] = $durationDays;
		$row['return_ts'] = time() + ($remainingDays * 86400);
		$row['status_key'] = $statusKey;
		$row['status_label'] = $statusLabels[$statusKey];
		$row['missed_label'] = $remainingMatches === 1 ? 'ca. 1 Spiel' : 'ca. ' . $remainingMatches . ' Spiele';
		$row['body_area'] = $this->_bodyArea((string) $row['injury_name']);
		return $row;
	}

	private function _bodyArea($injuryName) {
		$name = strtolower($injuryName);
		$areas = array(
			'knie' => 'Knie', 'sprung' => 'Sprunggelenk', 'fuß' => 'Fuß', 'fuss' => 'Fuß',
			'oberschenkel' => 'Oberschenkel', 'muskel' => 'Muskulatur', 'schulter' => 'Schulter',
			'rücken' => 'Rücken', 'ruecken' => 'Rücken', 'hand' => 'Hand', 'kopf' => 'Kopf',
		);
		foreach ($areas as $needle => $label) {
			if (strpos($name, $needle) !== false) {
				return $label;
			}
		}
		return 'Medizinische Abteilung';
	}

	private function _buildSummary($rows) {
		$count = count($rows);
		$totalDays = 0;
		$longTerm = 0;
		$shortest = 0;
		$nextName = '';
		$nextDays = 0;
		foreach ($rows as $row) {
			$days = (int) $row['remaining_days'];
			$totalDays += $days;
			if ($days >= 28) {
				$longTerm++;
			}
			if ($shortest === 0 || $days < $shortest) {
				$shortest = $days;
				$nextDays = $days;
				$nextName = (string) $row['player_name'];
			}
		}
		return array(
			'count' => $count,
			'average_days' => $count > 0 ? (int) round($totalDays / $count) : 0,
			'long_term' => $longTerm,
			'shortest_days' => $shortest,
			'next_return_name' => $nextName,
			'next_return_days' => $nextDays,
		);
	}
}
