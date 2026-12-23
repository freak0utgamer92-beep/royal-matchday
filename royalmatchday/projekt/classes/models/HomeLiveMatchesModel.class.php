<?php

class HomeLiveMatchesModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;
	/** @var array<int,array{title_key:string,matches:array<int,array<string,mixed>>}> */
	private $_sections = array();
	/** @var string */
	private $_uiMode = 'sections';
	/** @var array<int,array{id:string,label:string,matches:array}> */
	private $_competitions = array();
	/** @var string */
	private $_defaultCompetitionId = '';
	/** @var array<int,array<string,mixed>> */
	private $_flatMatches = array();

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		$this->_prepareLiveMatchesUi();
		return TRUE;
	}

	public function getTemplateParameters() {
		$flat = $this->_flatMatches;
		if (!count($flat) && count($this->_sections)) {
			foreach ($this->_sections as $sec) {
				if (!isset($sec['matches']) || !is_array($sec['matches'])) {
					continue;
				}
				foreach ($sec['matches'] as $m) {
					if (!isset($m['filter_group_id'])) {
						$m['filter_group_id'] = '';
					}
					$flat[] = $m;
				}
			}
		}
		return array(
			'live_matches_ui' => 'list',
			'live_match_competitions' => $this->_competitions,
			'live_match_default_competition' => $this->_defaultCompetitionId,
			'live_matches_sections' => array(),
			'live_matches' => $flat,
		);
	}

	private function _prepareLiveMatchesUi() {
		$perCat = (int) getConfig('home_live_matches_max_per_category', 50);
		if ($perCat < 6) {
			$perCat = 6;
		}
		if ($perCat > 120) {
			$perCat = 120;
		}
		$limit = min(200, max($perCat * 3, 60));

		$rows = $this->_fetchAllLiveMatchRows($limit);
		if (!count($rows)) {
			$this->_sections = array();
			$this->_uiMode = 'sections';
			$this->_flatMatches = array();
			$this->_competitions = array();
			$this->_defaultCompetitionId = '';
			return;
		}

		$clName = (string) getConfig('intcomp_cl_name', 'Champions League');
		$elName = (string) getConfig('intcomp_el_name', 'Europa League');

		$groups = array();
		$flat = array();
		$visibleRows = array();
		foreach ($rows as $row) {
			$m = $this->_mapRowToMatch($row, $clName, $elName);
			if (!empty($m['finished'])) {
				// Eine nachtraeglich komplett simulierte Partie kann beim Laden des
				// Blocks erstmals mit der Live-Zeitleiste synchronisiert werden.
				// Danach gehoert sie nicht mehr in die Liste der Live-Spiele.
				continue;
			}
			$visibleRows[] = $row;
			$key = $this->_competitionGroupKey($row);
			if (!isset($groups[$key])) {
				$groups[$key] = array(
					'id' => $key,
					'label' => $this->_buildCompetitionDropdownLabel($row, $clName, $elName),
					'matches' => array(),
				);
			}
			$m['filter_group_id'] = $key;
			$groups[$key]['matches'][] = $m;
			$flat[] = $m;
		}

		$userClubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		$userGroupId = null;
		foreach ($visibleRows as $row) {
			$hid = (int) ($row['home_verein'] ?? 0);
			$gid = (int) ($row['gast_verein'] ?? 0);
			if ($userClubId > 0 && ($hid === $userClubId || $gid === $userClubId)) {
				$userGroupId = $this->_competitionGroupKey($row);
				break;
			}
		}

		// Dropdown sobald mehr als ein Wettbewerb gleichzeitig live ist (unabhängig davon, ob der eigene Verein spielt).
		// Ist der eigene Verein beteiligt, wird dessen Wettbewerb vorausgewählt und in der Liste zuerst sortiert.
		if (count($groups) >= 1) {
			$sorted = $this->_sortCompetitionOptions(array_values($groups), $userGroupId);
			$this->_uiMode = 'dropdown';
			$this->_competitions = $sorted;
			if ($userGroupId !== null) {
				$this->_defaultCompetitionId = $userGroupId;
			} else {
				$this->_defaultCompetitionId = isset($sorted[0]['id']) ? (string) $sorted[0]['id'] : '';
			}
			$this->_flatMatches = $flat;
			$this->_sections = array();
			return;
		}

		$this->_uiMode = 'sections';
		$this->_competitions = array();
		$this->_defaultCompetitionId = '';
		$this->_sections = $this->_buildSectionsFromRows($visibleRows, $clName, $elName);
		$this->_flatMatches = array();
	}

	/**
	 * @return array<int,array{title_key:string,matches:array<int,array<string,mixed>>}>
	 */
	private function _buildSectionsFromRows(array $rows, $clName, $elName) {
		$league = array();
		$cup = array();
		$other = array();
		foreach ($rows as $row) {
			$m = $this->_mapRowToMatch($row, $clName, $elName);
			$t = (string) ($row['spieltyp'] ?? '');
			if ($t === 'Ligaspiel') {
				$league[] = $m;
			} elseif ($t === 'Pokalspiel') {
				$cup[] = $m;
			} else {
				$other[] = $m;
			}
		}

		$sections = array();
		if (count($league)) {
			$sections[] = array('title_key' => 'home_today_matches_league', 'matches' => $league);
		}
		if (count($cup)) {
			$sections[] = array('title_key' => 'home_today_matches_cup', 'matches' => $cup);
		}
		if (count($other)) {
			$sections[] = array('title_key' => 'home_live_matches_section_other', 'matches' => $other);
		}
		return $sections;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private function _fetchAllLiveMatchRows($limit) {
		$now = (int) $this->_websoccer->getNowAsTimestamp();
		$intervalMin = max(1, (int) getConfig('sim_interval'));
		$freshKickoffWindowSec = ($intervalMin * 60) + 120;
		$freshKickoffFromTs = $now - $freshKickoffWindowSec;
		$limit = (int) $limit;

		$livePresenter = class_exists('LiveMatchPresentationService')
			&& LiveMatchPresentationService::isEnabled()
			&& LiveMatchPresentationService::schemaAvailable($this->_db);
		$sql = 'SELECT'
			. ' M.id, M.spieltyp, M.spieltag, IFNULL(M.pokalname, \'\') AS pokalname,'
			. ' IFNULL(M.pokalrunde, \'\') AS pokalrunde, IFNULL(M.pokalgruppe, \'\') AS pokalgruppe,'
			. ' IFNULL(NULLIF(M.liga_id, 0), IFNULL(H.liga_id, 0)) AS effective_liga_id,'
			. ' IFNULL(H.liga_id, 0) AS home_liga_id,'
			. ' M.home_verein, M.gast_verein,'
			. ' M.home_tore, M.gast_tore, M.minutes, M.berechnet,'
			. ($livePresenter ? ' M.live_presentation_finished,' : ' 0 AS live_presentation_finished,')
			. ' H.name AS home_name, IFNULL(H.bild, \'\') AS home_picture, IFNULL(H.nationalteam, 0) AS home_national,'
			. ' G.name AS guest_name, IFNULL(G.bild, \'\') AS guest_picture, IFNULL(G.nationalteam, 0) AS guest_national,'
			. ' IFNULL(L.name, \'\') AS league_name, IFNULL(L.logo, \'\') AS league_logo,'
			. ' IFNULL(C.logo, \'\') AS cup_logo'
			. ' FROM spiel AS M'
			. ' INNER JOIN verein AS H ON H.id = M.home_verein'
			. ' INNER JOIN verein AS G ON G.id = M.gast_verein'
			. ' LEFT JOIN liga AS L ON L.id = IFNULL(NULLIF(M.liga_id, 0), H.liga_id)'
			. ' LEFT JOIN cup AS C ON C.name = M.pokalname'
			. ' WHERE ' . ($livePresenter
				? '(M.berechnet != \'1\' OR M.live_presentation_finished != 1)'
				: 'M.berechnet != \'1\'')
			. ' AND M.blocked != \'1\''
            . (LeagueVisibilityService::isAdminUser($this->_websoccer)?'':' AND '.LeagueVisibilityService::publicFixtureWhere($this->_db))
			. ' AND (M.minutes > 0 OR (M.minutes = 0 AND M.datum <= ' . $now . ' AND M.datum >= ' . $freshKickoffFromTs . '))'
			. ' ORDER BY M.datum DESC, M.minutes DESC, M.id DESC'
			. ' LIMIT ' . $limit;

		$result = $this->_db->executeQuery($sql);
		$matches = array();

		while ($row = $result->fetch_array()) {
			$matches[] = $row;
		}
		$result->free();

		return $matches;
	}

	/**
	 * @param array<string,mixed> $row
	 */
	private function _competitionGroupKey(array $row) {
		$type = (string) ($row['spieltyp'] ?? '');
		if ($type === 'Ligaspiel') {
			$lid = (int) ($row['effective_liga_id'] ?? 0);
			if ($lid < 1) {
				$lid = (int) ($row['home_liga_id'] ?? 0);
			}
			return 'lg_' . max(1, $lid);
		}
		if ($type === 'Pokalspiel') {
			$name = (string) ($row['pokalname'] ?? '');
			$round = (string) ($row['pokalrunde'] ?? '');
			$grp = (string) ($row['pokalgruppe'] ?? '');
			return 'cup_' . md5($name . "\0" . $round . "\0" . $grp);
		}
		$name = (string) ($row['pokalname'] ?? '');
		return 'ot_' . md5($type . "\0" . $name);
	}

	/**
	 * @param array<string,mixed> $row
	 */
	private function _buildCompetitionDropdownLabel(array $row, $clName, $elName) {
		$type = (string) ($row['spieltyp'] ?? '');
		$ti = $this->_resolveTypeInfo($row, $clName, $elName);
		$label = (string) $ti['competition_label'];
		$md = (int) ($row['spieltag'] ?? 0);
		if ($type === 'Ligaspiel' && $md > 0) {
			$label .= ' · ' . $this->_i18n->getMessage('home_live_matches_matchday') . ' ' . $md;
		}
		$pr = trim((string) ($row['pokalrunde'] ?? ''));
		if ($type === 'Pokalspiel' && strlen($pr)) {
			$label .= ' · ' . $pr;
		}
		$pg = trim((string) ($row['pokalgruppe'] ?? ''));
		if (strlen($pg)) {
			$label .= ' · ' . $pg;
		}
		return $label;
	}

	/**
	 * @param array<int,array{id:string,label:string,matches:array}> $groups
	 * @return array<int,array{id:string,label:string,matches:array}>
	 */
	private function _sortCompetitionOptions(array $groups, $userGroupId) {
		usort($groups, function ($a, $b) use ($userGroupId) {
			if ($userGroupId !== null) {
				if ($a['id'] === $userGroupId) {
					return -1;
				}
				if ($b['id'] === $userGroupId) {
					return 1;
				}
			}
			return strcmp((string) $a['label'], (string) $b['label']);
		});
		return $groups;
	}

	private function _mapRowToMatch(array $row, $clName, $elName) {
		$typeInfo = $this->_resolveTypeInfo($row, $clName, $elName);
		$finished = false;
		if (class_exists('LiveMatchPresentationService')
				&& LiveMatchPresentationService::isEnabled()
				&& LiveMatchPresentationService::schemaAvailable($this->_db)) {
			if ((int) ($row['berechnet'] ?? 0) === 1
					&& (int) ($row['live_presentation_finished'] ?? 0) !== 1) {
				// Manuell/nachtraeglich vollstaendig simulierte Spiele haben ihre
				// Reportereignisse unter Umstaenden noch nicht eingeplant. Ohne diese
				// Reparatur laeuft die Uhr bis zum Ende, waehrend der Live-Score 0:0 bleibt.
				LiveMatchPresentationService::scheduleMatch(
					$this->_db,
					(int) ($row['id'] ?? 0),
					(int) $this->_websoccer->getNowAsTimestamp()
				);
			}
			$state = LiveMatchPresentationService::displayState($this->_db, (int) ($row['id'] ?? 0));
			$row['minutes'] = $state['minute'];
			$row['minute_label'] = $state['minute_label'];
			$row['home_tore'] = $state['home_goals'];
			$row['gast_tore'] = $state['guest_goals'];
			$finished = !empty($state['finished']);
		}
		$minutes = max(0, (int) ($row['minutes'] ?? 0));
		$minuteLabel = ($minutes === 0)
			? $this->_i18n->getMessage('home_live_matches_kickoff')
			: ((string) ($row['minute_label'] ?? $minutes) . '\'');
		return array(
			'match_id' => (int) ($row['id'] ?? 0),
			'finished' => $finished,
			'minute_label' => $minuteLabel,
			'score_label' => (int) ($row['home_tore'] ?? 0) . ' : ' . (int) ($row['gast_tore'] ?? 0),
			'event_type_key' => $typeInfo['event_type_key'],
			'competition_label' => $typeInfo['competition_label'],
			'matchday_label' => ((int) ($row['spieltag'] ?? 0) > 0) ? ($this->_i18n->getMessage('home_live_matches_matchday') . ' ' . (int) $row['spieltag']) : '',
			'competition_logo' => $typeInfo['competition_logo'],
			'competition_logo_type' => $typeInfo['competition_logo_type'],
			'home_name' => (string) ($row['home_name'] ?? ''),
			'guest_name' => (string) ($row['guest_name'] ?? ''),
			'home_picture' => (string) ($row['home_picture'] ?? ''),
			'guest_picture' => (string) ($row['guest_picture'] ?? '')
		);
	}

	private function _resolveTypeInfo($row, $clName, $elName) {
		$type = (string) ($row['spieltyp'] ?? '');
		$pokal = (string) ($row['pokalname'] ?? '');
		$homeNational = ((int) ($row['home_national'] ?? 0) === 1);
		$guestNational = ((int) ($row['guest_national'] ?? 0) === 1);

		$eventTypeKey = 'home_live_matches_type_cup';
		$competitionLabel = $pokal;
		$competitionLogo = (string) ($row['cup_logo'] ?? '');
		$competitionLogoType = 'cup';

		if ($homeNational || $guestNational) {
			$eventTypeKey = 'home_live_matches_type_national';
			$competitionLabel = strlen($pokal) ? $pokal : $this->_i18n->getMessage('home_live_matches_national_default_comp');
		} else if ($type === 'Freundschaft') {
			$eventTypeKey = 'home_live_matches_type_friendly';
			$competitionLabel = $this->_i18n->getMessage('home_live_matches_friendly_default_comp');
			$competitionLogo = '';
			$competitionLogoType = '';
		} else if ($type === 'Ligaspiel') {
			$eventTypeKey = 'home_live_matches_type_league';
			$competitionLabel = (string) ($row['league_name'] ?? '');
			$competitionLogo = (string) ($row['league_logo'] ?? '');
			$competitionLogoType = 'league';
		} else if ($type === 'Pokalspiel') {
			$isCl = (strlen($clName) && stripos($pokal, $clName) !== false) || stripos($pokal, 'champions') !== false;
			$isEl = (strlen($elName) && stripos($pokal, $elName) !== false) || stripos($pokal, 'europa') !== false;
			if ($isCl) {
				$eventTypeKey = 'home_live_matches_type_cl';
			} else if ($isEl) {
				$eventTypeKey = 'home_live_matches_type_el';
			}
		}

		if (!strlen($competitionLabel)) {
			$competitionLabel = $this->_i18n->getMessage('home_live_matches_comp_unknown');
		}

		return array(
			'event_type_key' => $eventTypeKey,
			'competition_label' => $competitionLabel,
			'competition_logo' => $competitionLogo,
			'competition_logo_type' => $competitionLogoType
		);
	}
}
