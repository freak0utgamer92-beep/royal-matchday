<?php
/******************************************************

  This file is part of OpenWebSoccer-Sim.

  OpenWebSoccer-Sim is free software: you can redistribute it and/or modify it
  under the terms of the GNU Lesser General Public License as published by the
  Free Software Foundation, either version 3 of the License, or any later version.

******************************************************/

/**
 * Provides data for the office club command center.
 */
class OfficeModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
        $playerDetail = ($_SERVER['HTTP_X_OFFICE_PLAYER'] ?? '') === '1';
        if ((!$playerDetail && ($_SERVER['HTTP_X_OFFICE_REFRESH'] ?? '') !== '1') || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
            return true;
        }

        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, no-store');
        header('Vary: X-Office-Refresh, X-Office-Player', false);
        try {
            $service = $this->workspaceService(false);
            $workspace = $service ? ($playerDetail ? $service->playerDetail() : $service->build()) : null;
            if ($workspace === null) {
                http_response_code(403);
                echo '{"error":"office_unavailable"}';
            } else {
                if (!$playerDetail) $this->addDashboard($workspace, false);
                echo self::encodeWorkspace($workspace);
            }
        } catch (InvalidArgumentException $error) {
            http_response_code(400);
            echo '{"error":"invalid_office_request"}';
        } catch (Throwable $error) {
            $reference = bin2hex(random_bytes(6));
            error_log('Office refresh ['.$reference.'] '.get_class($error).': '.$error->getMessage());
            http_response_code(500);
            echo json_encode(['error'=>'office_refresh_failed','reference'=>$reference]);
        }
        // The page dispatcher treats an empty HTML response as an error.
        exit;
    }

    public function getTemplateParameters() {
        $service = $this->workspaceService(true);
        $workspace = $service ? $service->build() : null;
        if ($workspace === null) return [];
        $management = $this->addDashboard($workspace);
        if (!headers_sent()) {
            header('Cache-Control: private, no-store');
            header('Vary: X-Office-Refresh, X-Office-Player', false);
        }
        $staffActivity=[];
        if (StaffCenterService::installed($this->_db)) {
            $user=$this->_websoccer->getUser();
            $staffActivity=(new StaffCenterService($this->_db,$this->_websoccer))->recent((int)$user->getClubId($this->_websoccer,$this->_db),(int)$user->id,3);
        }
        return ['office_management'=>$management,'suppress_global_sidebar'=>true,'office_workspace'=>$workspace,'office_workspace_json'=>self::encodeWorkspace($workspace),'staff_activity'=>$staffActivity];
    }

    private function addDashboard(array &$workspace, bool $recordVisit=true): array {
        try {
            $workspace['mailbox'] = OfficeManagementService::mailbox($this->_websoccer, $this->_db);
        } catch (Throwable $error) {
            error_log('Office mailbox: '.$error->getMessage());
            $workspace['warnings'][] = 'Der Posteingang konnte nicht geladen werden.';
        }
        try {
            $management = OfficeManagementService::view($this->_websoccer, $this->_db, $this->_i18n, $workspace, $recordVisit);
            $workspace['dashboard'] = $management['dashboard'] ?? [];
            $workspace['agenda'] = OfficeManagementService::agenda($workspace, $management);
            $workspace['week'] = OfficeManagementService::week($workspace, $management);
            if (isset($workspace['week_today'])) {
                $workspace['week_today'] = OfficeManagementService::week(array_replace(
                    $workspace, ['week'=>$workspace['week_today'], 'week_offset'=>0]), $management);
            }
            return $management;
        } catch (Throwable $error) {
            error_log('Office management: '.$error->getMessage());
            $workspace['warnings'][] = 'Vereinskennzahlen und weitere Aufgaben konnten nicht vollständig geladen werden.';
            return [];
        }
    }

    private static function encodeWorkspace(array $data): string {
        return json_encode($data, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
    }

    private function workspaceService(bool $runPageHooks): ?OfficeWorkspaceService {
		$user = $this->_websoccer->getUser();
		$clubId = (int) $user->getClubId($this->_websoccer, $this->_db);
		if ($clubId && $runPageHooks) {
			RandomEventsDataService::createEventIfRequired($this->_websoccer, $this->_db, $user->id);
		}
		if (!$clubId) {
			return null;
		}

		$proClubId = $clubId;
		$reserveClubId = 0;
		if (class_exists('ReserveTeamsDataService')) {
			try {
				$linked = ReserveTeamsDataService::getLinkedClubsByClubId($this->_db, $clubId);
				$proClubId = (int) $linked['professional_club_id'];
				$reserveClubId = (int) $linked['reserve_club_id'];
			} catch (Exception $e) {
				$proClubId = $clubId;
				$reserveClubId = 0;
			}
		}

		if ($runPageHooks && class_exists('TrainerFormationAutoService')) {
			if ($reserveClubId > 0) {
				TrainerFormationAutoService::ensureNextSeniorMatchForTeam($this->_websoccer, $this->_db, $reserveClubId);
			}
			if ($proClubId > 0 && getConfig('youth_enabled')) {
				TrainerFormationAutoService::ensureNextYouthMatchForTeam($this->_websoccer, $this->_db, $proClubId);
			}
		}

        require_once __DIR__.'/../services/OfficeWorkspaceService.class.php';
        return new OfficeWorkspaceService($this->_db,$this->_websoccer,$this->_i18n,$proClubId,$reserveClubId);
    }

	private function _getClubHeader($clubId) {
		$clubId = (int) $clubId;
		if ($clubId < 1) {
			return null;
		}
		if (class_exists('FanEcosystemService')) {
			FanEcosystemService::initializeClubFanbaseIfReady($this->_db, $clubId);
		}
		$fromTable = 'verein AS C';
		$fromTable .= ' LEFT JOIN liga AS L ON L.id = C.liga_id';
		$fromTable .= ' LEFT JOIN stadion AS S ON S.id = C.stadion_id';
		$fanProfileAvailable = $this->_isFanProfileAvailable();
		if ($fanProfileAvailable) {
			$fromTable .= ' LEFT JOIN club_fan_profile AS F ON F.club_id = C.id';
		}
		$columns = array(
			'C.id' => 'team_id',
			'C.name' => 'team_name',
			'C.bild' => 'team_picture',
			'C.finanz_budget' => 'team_budget',
			'C.liga_id' => 'team_league_id',
			'C.st_spiele' => 'team_total_matches',
			'C.strength' => 'team_strength',
			'L.name' => 'team_league_name',
			'L.land' => 'league_country',
			'S.name' => 'stadium_name',
			'S.picture' => 'stadium_picture',
			'(COALESCE(S.p_steh,0) + COALESCE(S.p_sitz,0) + COALESCE(S.p_haupt_steh,0) + COALESCE(S.p_haupt_sitz,0) + COALESCE(S.p_vip,0))' => 'stadium_capacity',
			($fanProfileAvailable ? 'F.fans_total' : 'CAST(0 AS SIGNED)') => 'fans_total'
		);
		$result = $this->_db->queryCachedSelect($columns, $fromTable, 'C.id = %d AND C.status = 1', $clubId, 1);
		if (!isset($result[0])) {
			return null;
		}

		$club = $result[0];
		$club['team_value'] = (int) $club['team_budget'] + ((int) $club['team_strength'] * 1000000);
		$club['fans_estimate'] = (!empty($club['fans_total']) && (int) $club['fans_total'] > 0)
			? (int) $club['fans_total']
			: max(0, ((int) $club['team_total_matches'] * 850) + ((int) $club['team_strength'] * 120));
		$club['league_rank'] = $this->_getLeagueRank((int) $club['team_id'], (int) $club['team_league_id']);
		$club['stadium_tier'] = $this->_getStadiumTier((int) $club['stadium_capacity']);
		$club['stadium_asset'] = 'img/assets/stadium/asset_stadium_default_' . $club['stadium_tier'] . '_night.webp';
		$club['stadium_picture'] = trim((string) ($club['stadium_picture'] ?? ''));
		$club['budget_delta_30'] = $this->_sumAccountDelta($clubId, 30);
		$club['value_delta_30'] = $this->_sumMarketValueDelta($clubId, 30) + (int) $club['budget_delta_30'];
		$club['fans_delta_30'] = $this->_estimateFansDelta($club);
		$club['fan_popularity'] = $this->_getFanPopularity();
		return $club;
	}

	private function _isFanProfileAvailable() {
		try {
			if (class_exists('FanEcosystemService')) {
				FanEcosystemService::ensureSchema($this->_db);
			}
			$res = @$this->_db->connection->query("SHOW TABLES LIKE 'club_fan_profile'");
			if (!$res) {
				return false;
			}
			$available = ((int) $res->num_rows > 0);
			$res->free();
			return $available;
		} catch (Throwable $e) {
			return false;
		}
	}

	private function _officeSeniorTier($tierId, $title, $teamId, $useReserveFormation, $squadPage, $formationPage, $trainingPage) {
		$teamId = (int) $teamId;
		$nextFull = MatchesDataService::getNextMatch($this->_websoccer, $this->_db, $teamId);
		$hasPendingCup = !empty($nextFull['match_cup_pending_queue']);
		$hasNext = ((int) ($nextFull['match_id'] ?? 0) > 0) || $hasPendingCup;
		$mid = (!$hasPendingCup && $hasNext) ? (int) $nextFull['match_id'] : 0;

		$lineupSet = false;
		$lineupAuto = false;
		if ($mid > 0 && class_exists('FormationDataService')) {
			$fm = FormationDataService::getFormationByTeamId($this->_websoccer, $this->_db, $teamId, $mid);
			$lineupAuto = (count($fm) && isset($fm['trainer_control']) && (int) $fm['trainer_control'] === 1);
			$lineupSet = (count($fm) && (FormationDataService::hasAnyStarter($fm) || $lineupAuto));
			if (!$lineupSet && $useReserveFormation) {
				$lineupAuto = (FormationDataService::getLastTrainerControlForVerein($this->_db, $teamId, $mid) === 1);
				$lineupSet = $lineupAuto;
			}
		}

		$tier = array(
			'id' => $tierId,
			'title' => $title,
			'is_youth' => FALSE,
			'unavailableKey' => NULL,
			'next_match' => $hasNext ? $nextFull : null,
			'next_card' => MatchesDataService::getNextSeniorSidebarMatch($this->_websoccer, $this->_db, $teamId),
			'lineup_set_for_match' => $lineupSet,
			'lineup_auto_for_match' => $lineupAuto,
			'last' => MatchesDataService::getLastSeniorSidebarMatch($this->_websoccer, $this->_db, $teamId),
			'detail_page' => 'match',
			'formation_page' => $formationPage,
			'formation_query' => ($useReserveFormation && $mid > 0) ? 'id=' . $mid : '',
			'squad_page' => $squadPage,
			'training_page' => $trainingPage,
			'stats' => $this->_getSeniorSquadStats($teamId),
		);
		return $this->_decorateTier($tier, $teamId);
	}

	private function _officeReserveTier($reserveClubId) {
		$reserveClubId = (int) $reserveClubId;
		if ($reserveClubId < 1) {
			return array(
				'id' => 'odmRes',
				'title' => 'Reserve',
				'is_youth' => FALSE,
				'unavailableKey' => 'home_club_matches_no_reserve_team',
				'next_match' => NULL,
				'next_card' => NULL,
				'last' => NULL,
				'detail_page' => 'match',
				'formation_page' => 'reserve-formation',
				'formation_query' => '',
				'squad_page' => 'reserve-squad',
				'training_page' => '',
				'stats' => array('players' => 0, 'strength' => 0, 'injured' => 0),
			);
		}
		return $this->_officeSeniorTier('odmRes', 'Reserve', $reserveClubId, TRUE, 'reserve-squad', 'reserve-formation', 'training');
	}

	private function _officeYouthTier($proClubId) {
		$proClubId = (int) $proClubId;
		if (!getConfig('youth_enabled')) {
			return array(
				'id' => 'odmYouth',
				'title' => 'Jugend',
				'is_youth' => TRUE,
				'unavailableKey' => 'home_club_matches_youth_unavailable',
				'next_match' => NULL,
				'next_card' => NULL,
				'last' => NULL,
				'detail_page' => 'youth-match',
				'formation_page' => 'youth-formation',
				'formation_query' => '',
				'squad_page' => 'youth-team',
				'training_page' => 'training',
				'stats' => array('players' => 0, 'strength' => 0, 'injured' => 0),
			);
		}

		$nextRow = YouthMatchesDataService::getNextYouthMatchForTeam($this->_websoccer, $this->_db, $proClubId);
		$lastRow = YouthMatchesDataService::getLastCompletedYouthMatchForTeam($this->_websoccer, $this->_db, $proClubId);
		$youthMid = ($nextRow && isset($nextRow['match_id'])) ? (int) $nextRow['match_id'] : 0;
		$lineupAuto = false;
		$lineupSet = false;
		if ($youthMid > 0) {
			$lineupAuto = (YouthMatchesDataService::getLastYouthTrainerControlForTeam($this->_db, $proClubId, $youthMid) === 1);
			$lineupSet = $lineupAuto;
			if (!$lineupSet) {
				$c = $this->_db->querySelect('COUNT(*) AS cnt', 'youthmatch_player', "match_id = %d AND team_id = %d AND state != 'Ersatzbank'", array($youthMid, $proClubId), 1);
				$r = $c->fetch_array();
				$c->free();
				$lineupSet = ($r && (int) ($r['cnt'] ?? 0) > 0);
			}
		}

		$tier = array(
			'id' => 'odmYouth',
			'title' => 'Jugend',
			'is_youth' => TRUE,
			'unavailableKey' => NULL,
			'next_match' => $nextRow,
			'next_card' => $this->_youthNextCard($nextRow),
			'lineup_set_for_match' => $lineupSet,
			'lineup_auto_for_match' => $lineupAuto,
			'last' => $this->_youthLastCard($lastRow),
			'detail_page' => 'youth-match',
			'formation_page' => 'youth-formation',
			'formation_query' => ($youthMid > 0) ? 'matchid=' . $youthMid : '',
			'squad_page' => 'youth-team',
			'training_page' => 'training',
			'stats' => $this->_getYouthSquadStats($proClubId),
		);
		return $this->_decorateTier($tier, $proClubId);
	}

	private function _decorateTier(array $tier, $teamId) {
		$tier['next_summary'] = $this->_buildMatchSummary($tier, true, $teamId);
		$tier['last_summary'] = $this->_buildMatchSummary($tier, false, $teamId);
		return $tier;
	}

	private function _buildMatchSummary(array $tier, $next, $teamId) {
		$card = $next ? ($tier['next_card'] ?? null) : ($tier['last'] ?? null);
		if (!$card) {
			return null;
		}
		$out = array(
			'match_id' => (int) ($card['match_id'] ?? 0),
			'timestamp' => (int) ($card['timestamp'] ?? 0),
			'home_picture' => trim((string) ($card['home_picture'] ?? '')),
			'guest_picture' => trim((string) ($card['guest_picture'] ?? '')),
			'competition' => (string) ($card['competition'] ?? ''),
			'home_goals' => $card['home_goals'] ?? null,
			'guest_goals' => $card['guest_goals'] ?? null,
			'home_name' => '',
			'guest_name' => '',
			'side' => '',
		);
		if (!empty($tier['is_youth']) && !empty($tier['next_match']) && $next) {
			$m = $tier['next_match'];
			$out['home_name'] = (string) ($m['home_team'] ?? '');
			$out['guest_name'] = (string) ($m['guest_team'] ?? '');
			$out['side'] = ((int) ($m['home_id'] ?? 0) === (int) $teamId) ? 'H' : 'A';
		} elseif (!$next && !empty($tier['is_youth'])) {
			$out['home_name'] = 'U19';
			$out['guest_name'] = '';
		} elseif (!empty($tier['next_match']) && $next) {
			$m = $tier['next_match'];
			$out['home_name'] = (string) ($m['match_home_name'] ?? '');
			$out['guest_name'] = (string) ($m['match_guest_name'] ?? '');
			$out['side'] = ((int) ($m['match_home_id'] ?? 0) === (int) $teamId) ? 'H' : 'A';
		}
		return $out;
	}

	private function _getSeniorSquadStats($teamId) {
		$r = $this->_db->querySelect('COUNT(*) AS players, AVG(w_staerke) AS strength, SUM(CASE WHEN verletzt > 0 THEN 1 ELSE 0 END) AS injured', 'spieler', "verein_id = %d AND status = '1'", (int) $teamId, 1);
		$row = $r->fetch_array();
		$r->free();
		return array(
			'players' => (int) ($row['players'] ?? 0),
			'strength' => (int) round((float) ($row['strength'] ?? 0)),
			'injured' => (int) ($row['injured'] ?? 0),
		);
	}

	private function _getYouthSquadStats($teamId) {
		$injuredExpr = $this->_hasColumn('youthplayer', 'verletzt') ? 'SUM(CASE WHEN verletzt > 0 THEN 1 ELSE 0 END)' : '0';
		$r = $this->_db->querySelect('COUNT(*) AS players, AVG(strength) AS strength, ' . $injuredExpr . ' AS injured', 'youthplayer', 'team_id = %d', (int) $teamId, 1);
		$row = $r->fetch_array();
		$r->free();
		return array(
			'players' => (int) ($row['players'] ?? 0),
			'strength' => (int) round((float) ($row['strength'] ?? 0)),
			'injured' => (int) ($row['injured'] ?? 0),
		);
	}

	private function _getWeekCalendar($proClubId, $reserveClubId) {
		$days = array();
		$start = strtotime(date('Y-m-d 00:00:00', getNowAsTimestamp()));
		$labels = array('Mon' => 'MO', 'Tue' => 'DI', 'Wed' => 'MI', 'Thu' => 'DO', 'Fri' => 'FR', 'Sat' => 'SA', 'Sun' => 'SO');
		for ($i = 0; $i < 7; $i++) {
			$ts = $start + ($i * 86400);
			$key = date('Y-m-d', $ts);
			$days[$key] = array('key' => $key, 'label' => $labels[date('D', $ts)] . ' ' . date('d.m.', $ts), 'matches' => array(), 'extra' => 0);
		}
		$this->_appendSeniorWeekMatches($days, $proClubId, $start);
		if ((int) $reserveClubId > 0) {
			$this->_appendSeniorWeekMatches($days, $reserveClubId, $start);
		}
		$this->_appendYouthWeekMatch($days, $proClubId, $start);
		foreach ($days as &$day) {
			usort($day['matches'], function($a, $b) { return (int) $a['timestamp'] - (int) $b['timestamp']; });
			$count = count($day['matches']);
			$day['extra'] = ($count > 1) ? $count - 1 : 0;
			$day['matches'] = array_slice($day['matches'], 0, 1);
		}
		unset($day);
		return array_values($days);
	}

	private function _appendSeniorWeekMatches(array &$days, $teamId, $start) {
		$matches = MatchesDataService::getNextMatches($this->_websoccer, $this->_db, (int) $teamId, 18);
		$ids = array();
		foreach ($matches as $m) {
			$ids[] = (int) ($m['match_home_id'] ?? 0);
			$ids[] = (int) ($m['match_guest_id'] ?? 0);
		}
		$pictures = $this->_getClubPictures($ids);
		foreach ($matches as $m) {
			$ts = (int) ($m['match_date'] ?? 0);
			if ($ts < $start || $ts >= ($start + 7 * 86400)) {
				continue;
			}
			$key = date('Y-m-d', $ts);
			if (!isset($days[$key])) {
				continue;
			}
			$homeId = (int) ($m['match_home_id'] ?? 0);
			$guestId = (int) ($m['match_guest_id'] ?? 0);
			$days[$key]['matches'][] = array(
				'match_id' => (int) ($m['match_id'] ?? 0),
				'page' => 'match',
				'timestamp' => $ts,
				'time' => date('H:i', $ts),
				'side' => ($homeId === (int) $teamId) ? 'H' : 'A',
				'competition' => $this->_formatCompetition($m),
				'home_picture' => isset($pictures[$homeId]) ? $pictures[$homeId] : '',
				'guest_picture' => isset($pictures[$guestId]) ? $pictures[$guestId] : '',
			);
		}
	}

	private function _appendYouthWeekMatch(array &$days, $teamId, $start) {
		if (!getConfig('youth_enabled')) {
			return;
		}
		$m = YouthMatchesDataService::getNextYouthMatchForTeam($this->_websoccer, $this->_db, (int) $teamId);
		if (!$m) {
			return;
		}
		$ts = (int) ($m['date'] ?? 0);
		if ($ts < $start || $ts >= ($start + 7 * 86400)) {
			return;
		}
		$key = date('Y-m-d', $ts);
		if (!isset($days[$key])) {
			return;
		}
		$days[$key]['matches'][] = array(
			'match_id' => (int) ($m['match_id'] ?? 0),
			'page' => 'youth-match',
			'timestamp' => $ts,
			'time' => date('H:i', $ts),
			'side' => ((int) ($m['home_id'] ?? 0) === (int) $teamId) ? 'H' : 'A',
			'competition' => getMessage('home_club_matches_matchtype_youth'),
			'home_picture' => trim((string) ($m['home_team_picture'] ?? '')),
			'guest_picture' => trim((string) ($m['guest_team_picture'] ?? '')),
		);
	}

	private function _getTasks($clubId, $reserveClubId, array $tiers) {
		$tasks = array();
		$unread = $this->_countUnreadMessages($clubId);
		if ($unread > 0) {
			$tasks[] = array('priority' => 'critical', 'icon' => 'icon-envelope', 'label' => $unread . ' ungelesene Nachricht(en)', 'meta' => 'Postfach', 'page' => 'messages');
		}
		$expiring = $this->_countExpiringContracts($clubId, 120);
		if ($expiring > 0) {
			$tasks[] = array('priority' => 'important', 'icon' => 'icon-file', 'label' => $expiring . ' Vertrag/Vertraege laufen bald aus', 'meta' => '120 Tage', 'page' => 'myteam');
		}
		$injured = 0;
		foreach ($tiers as $tier) {
			$injured += (int) ($tier['stats']['injured'] ?? 0);
			if (empty($tier['unavailableKey']) && empty($tier['lineup_set_for_match']) && !empty($tier['next_card'])) {
				$tasks[] = array('priority' => 'critical', 'icon' => 'icon-warning-sign', 'label' => $tier['title'] . ': Aufstellung offen', 'meta' => 'Naechstes Spiel', 'page' => (string) ($tier['formation_page'] ?? 'formation'), 'query' => (string) ($tier['formation_query'] ?? ''));
			}
		}
		if ($injured > 0) {
			$tasks[] = array('priority' => 'important', 'icon' => 'icon-plus-sign', 'label' => $injured . ' verletzte Spieler pruefen', 'meta' => 'Medizin', 'page' => 'injury-list');
		}
		if ($this->_hasActiveStadiumProject($clubId)) {
			$tasks[] = array('priority' => 'info', 'icon' => 'icon-home', 'label' => 'Stadionprojekt aktiv', 'meta' => 'Baufortschritt', 'page' => 'stadium');
		}
		if (!count($tasks)) {
			$tasks[] = array('priority' => 'info', 'icon' => 'icon-ok', 'label' => 'Keine dringenden Aufgaben', 'meta' => 'Alles ruhig', 'page' => 'office');
		}
		return array_slice($tasks, 0, 8);
	}

	private function _getDevelopmentCards($club, $clubId) {
		if (!$club) {
			return array();
		}
		return array(
			array('label' => 'Vereinswert', 'value' => $this->_formatShortMoney((int) $club['team_value']), 'delta' => $this->_formatSignedShortMoney((int) $club['value_delta_30']), 'spark' => array(24, 34, 31, 47, 45, 58, 64)),
			array('label' => 'Budget', 'value' => $this->_formatShortMoney((int) $club['team_budget']), 'delta' => $this->_formatSignedShortMoney((int) $club['budget_delta_30']), 'spark' => array(22, 28, 40, 38, 49, 45, 56)),
			array('label' => 'Fans', 'value' => number_format((int) $club['fans_estimate'], 0, ',', '.'), 'delta' => $this->_formatSignedNumber((int) $club['fans_delta_30']), 'spark' => array(18, 31, 35, 44, 43, 54, 62)),
			array('label' => 'Fanbeliebtheit', 'value' => (int) $club['fan_popularity'] . '%', 'delta' => '+ 4%', 'spark' => array(25, 27, 41, 39, 53, 55, 68)),
		);
	}

	private function _getRecentEvents($userId, $clubId) {
		$out = array();
		$r = $this->_db->querySelect('N.message_key,N.message_data,N.eventdate,N.target_pageid,N.target_querystr', 'notification AS N', '(N.user_id = %d OR N.team_id = %d) AND (N.team_id IS NULL OR N.team_id = %d) ORDER BY N.eventdate DESC, N.id DESC', array((int) $userId, (int) $clubId, (int) $clubId), 10);
		while ($row = $r->fetch_array()) {
			$out[] = array(
				'icon' => $this->_eventIcon((string) ($row['target_pageid'] ?? '')),
				'label' => $this->_notificationLabel($row),
				'time' => $this->_relativeTime((int) ($row['eventdate'] ?? 0)),
				'page' => strlen((string) ($row['target_pageid'] ?? '')) ? (string) $row['target_pageid'] : 'notifications',
				'query' => (string) ($row['target_querystr'] ?? ''),
			);
		}
		$r->free();
		if (!count($out)) {
			$out[] = array('icon' => 'icon-briefcase', 'label' => 'Büro bereit. Keine wichtigen Vereinsereignisse.', 'time' => 'jetzt', 'page' => 'office', 'query' => '');
		}
		return $out;
	}

	private function _getQuicklinks() {
		return array(
			array('icon' => 'icon-resize-horizontal', 'label' => 'Transfermarkt', 'page' => 'transfermarket'),
			array('icon' => 'icon-eye-open', 'label' => 'Scouting', 'page' => 'scouting-watchlist'),
			array('icon' => 'icon-road', 'label' => 'Training', 'page' => 'training'),
			array('icon' => 'icon-group', 'label' => 'Jugend', 'page' => 'youth-formation'),
			array('icon' => 'icon-tasks', 'label' => 'Finanzen', 'page' => 'finances'),
			array('icon' => 'icon-home', 'label' => 'Stadion', 'page' => 'stadium'),
			array('icon' => 'icon-shopping-cart', 'label' => 'Fanshop', 'page' => 'fanshop'),
			array('icon' => 'icon-star', 'label' => 'Sponsoren', 'page' => 'sponsor'),
			array('icon' => 'icon-user', 'label' => 'Mitarbeiter', 'page' => 'mitarbeiter'),
			array('icon' => 'icon-bar-chart', 'label' => 'Statistik', 'page' => 'projectstatistics'),
			array('icon' => 'icon-envelope', 'label' => 'Postfach', 'page' => 'messages', 'badge' => $this->_countUnreadMessages((int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db))),
			array('icon' => 'icon-cog', 'label' => 'Profil', 'page' => 'profile'),
		);
	}

	private function _getAppointments($clubId, $reserveClubId, array $tiers) {
		$out = array();
		$out[] = array('when' => 'Heute', 'icon' => 'icon-group', 'label' => 'Training', 'meta' => '');
		foreach ($tiers as $tier) {
			if (empty($tier['next_summary'])) {
				continue;
			}
			$s = $tier['next_summary'];
			$out[] = array('when' => $this->_relativeDay((int) $s['timestamp']), 'icon' => 'icon-calendar', 'label' => $tier['title'] . ': ' . $this->_matchName($s), 'meta' => (string) $s['competition']);
		}
		$out[] = array('when' => 'In 7 Tagen', 'icon' => 'icon-resize-horizontal', 'label' => 'Transferfenster prüfen', 'meta' => '');
		return array_slice($out, 0, 6);
	}

	private function _matchName(array $s) {
		$home = trim((string) ($s['home_name'] ?? ''));
		$guest = trim((string) ($s['guest_name'] ?? ''));
		if ($home !== '' && $guest !== '') {
			return $home . ' - ' . $guest;
		}
		return 'Nächstes Spiel';
	}

	private function _youthNextCard($row) {
		if (!$row) {
			return NULL;
		}
		return array(
			'match_id' => (int) ($row['match_id'] ?? 0),
			'timestamp' => (int) $row['date'],
			'home_picture' => trim((string) ($row['home_team_picture'] ?? '')),
			'guest_picture' => trim((string) ($row['guest_team_picture'] ?? '')),
			'competition' => getMessage('home_club_matches_matchtype_youth'),
			'home_goals' => NULL,
			'guest_goals' => NULL,
		);
	}

	private function _youthLastCard($row) {
		if (!$row) {
			return NULL;
		}
		$card = $this->_youthNextCard($row);
		$card['home_goals'] = (int) ($row['home_goals'] ?? 0);
		$card['guest_goals'] = (int) ($row['guest_goals'] ?? 0);
		return $card;
	}

	private function _countUnreadMessages($clubId) {
		return MessagesDataService::countUnseenInboxMessages($this->_websoccer, $this->_db);
	}

	private function _countExpiringContracts($clubId, $matches) {
		$r = $this->_db->querySelect('COUNT(*) AS cnt', 'spieler', "verein_id = %d AND status = '1' AND vertrag_spiele > 0 AND vertrag_spiele <= %d", array((int) $clubId, (int) $matches), 1);
		$row = $r->fetch_array();
		$r->free();
		return (int) ($row['cnt'] ?? 0);
	}

	private function _hasActiveStadiumProject($clubId) {
		if (!$this->_hasColumn('stadium_expansion_project', 'id')) {
			return false;
		}
		$r = $this->_db->querySelect('COUNT(*) AS cnt', 'stadium_expansion_project', "team_id = %d AND status = 'active'", (int) $clubId, 1);
		$row = $r->fetch_array();
		$r->free();
		return ((int) ($row['cnt'] ?? 0) > 0);
	}

	private function _sumAccountDelta($clubId, $days) {
		$from = getNowAsTimestamp() - ((int) $days * 86400);
		$r = $this->_db->querySelect('SUM(betrag) AS delta', 'konto', 'verein_id = %d AND datum >= %d', array((int) $clubId, $from), 1);
		$row = $r->fetch_array();
		$r->free();
		return (int) ($row['delta'] ?? 0);
	}

	private function _sumMarketValueDelta($clubId, $days) {
		$from = getNowAsTimestamp() - ((int) $days * 86400);
		$r = $this->_db->querySelect('SUM(marktwert) AS value_sum', 'spieler', "verein_id = %d AND status = '1' AND last_team_change_date >= %d", array((int) $clubId, $from), 1);
		$row = $r->fetch_array();
		$r->free();
		return (int) ($row['value_sum'] ?? 0);
	}

	private function _estimateFansDelta($club) {
		return max(0, (int) round(((int) ($club['fans_estimate'] ?? 0)) * 0.018));
	}

	private function _getFanPopularity() {
		$r = $this->_db->querySelect('fanbeliebtheit', 'user', 'id = %d', (int) $this->_websoccer->getUser()->id, 1);
		$row = $r->fetch_array();
		$r->free();
		return max(0, min(100, (int) ($row['fanbeliebtheit'] ?? 59)));
	}

	private function _getClubPictures(array $clubIds) {
		$clubIds = array_values(array_unique(array_filter(array_map('intval', $clubIds))));
		if (!count($clubIds)) {
			return array();
		}
		$out = array();
		$result = $this->_db->querySelect('id,bild', 'verein', 'id IN (' . implode(',', $clubIds) . ')', array());
		while ($row = $result->fetch_array()) {
			$out[(int) $row['id']] = trim((string) ($row['bild'] ?? ''));
		}
		$result->free();
		return $out;
	}

	private function _formatCompetition(array $match) {
		$cup = trim((string) ($match['match_pokalname'] ?? ''));
		if ($cup !== '') {
			return $cup;
		}
		$leagueId = (int) ($match['match_liga_id'] ?? 0);
		if ($leagueId > 0) {
			$r = $this->_db->querySelect('name', 'liga', 'id = %d', $leagueId, 1);
			$row = $r->fetch_array();
			$r->free();
			if ($row && trim((string) $row['name']) !== '') {
				return (string) $row['name'];
			}
		}
		$type = trim((string) ($match['match_type'] ?? 'league'));
		return getMessage('matchtype_' . $type);
	}

	private function _notificationLabel($row) {
		$key = (string) ($row['message_key'] ?? '');
		$data = json_decode((string) ($row['message_data'] ?? ''), true);
		if ($key !== '') {
			try {
				if (class_exists('NotificationsDataService')) {
					return NotificationsDataService::renderNotificationText($key, is_array($data) ? $data : array());
				}
				$text = getMessage($key);
				if (is_array($data)) {
					foreach ($data as $name => $value) {
						if (is_scalar($value) || $value === null) {
							$text = str_replace('{' . $name . '}', (string) $value, $text);
						}
					}
				}
				return trim(strip_tags((string) $text));
			} catch (Exception $e) {
			}
		}
		return $key !== '' ? $key : 'Vereinsereignis';
	}

	private function _eventIcon($page) {
		if (strpos($page, 'stadium') !== false) return 'icon-home';
		if (strpos($page, 'transfer') !== false) return 'icon-resize-horizontal';
		if (strpos($page, 'youth') !== false) return 'icon-group';
		if (strpos($page, 'sponsor') !== false) return 'icon-star';
		return 'icon-info-sign';
	}

	private function _relativeDay($ts) {
		$today = strtotime(date('Y-m-d 00:00:00', getNowAsTimestamp()));
		$day = strtotime(date('Y-m-d 00:00:00', (int) $ts));
		$diff = (int) floor(($day - $today) / 86400);
		if ($diff <= 0) return 'Heute';
		if ($diff === 1) return 'Morgen';
		return 'In ' . $diff . ' Tagen';
	}

	private function _relativeTime($ts) {
		$diff = max(0, getNowAsTimestamp() - (int) $ts);
		if ($diff < 3600) return 'gerade eben';
		if ($diff < 86400) return 'vor ' . (int) floor($diff / 3600) . ' Std.';
		return 'vor ' . (int) floor($diff / 86400) . ' Tagen';
	}

	private function _formatShortMoney($value) {
		$value = (int) $value;
		if (abs($value) >= 1000000) {
			return number_format($value / 1000000, 1, ',', '.') . ' Mio. ' . getConfig('game_currency');
		}
		return number_format($value, 0, ',', '.') . ' ' . getConfig('game_currency');
	}

	private function _formatSignedShortMoney($value) {
		$sign = ((int) $value >= 0) ? '+ ' : '- ';
		return $sign . $this->_formatShortMoney(abs((int) $value));
	}

	private function _formatSignedNumber($value) {
		$sign = ((int) $value >= 0) ? '+ ' : '- ';
		return $sign . number_format(abs((int) $value), 0, ',', '.');
	}

	private function _getStadiumTier($capacity) {
		if ($capacity >= 60000) return 'elite';
		if ($capacity >= 40000) return 'large';
		if ($capacity >= 20000) return 'medium';
		return 'small';
	}

	private function _getLeagueRank($clubId, $leagueId) {
		if ($clubId < 1 || $leagueId < 1 || !class_exists('TeamsDataService')) {
			return null;
		}
		$rows = $this->_db->queryCachedSelect(array('C.id' => 'team_id'), 'verein AS C', 'C.liga_id = %d AND C.status = 1 ORDER BY ' . TeamsDataService::vereinLeagueStandingsOrderSql('C'), $leagueId);
		$rank = 1;
		foreach ($rows as $row) {
			if ((int) $row['team_id'] === (int) $clubId) {
				return $rank;
			}
			$rank++;
		}
		return null;
	}

	private function _hasColumn($table, $column) {
		try {
			$res = $this->_db->executeQuery("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $column . "'");
			$ok = ($res && $res->num_rows > 0);
			if ($res) {
				$res->free();
			}
			return $ok;
		} catch (Exception $e) {
			return false;
		}
	}
}

?>
