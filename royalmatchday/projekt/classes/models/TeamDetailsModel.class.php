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

class TeamDetailsModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	/**
	 * (non-PHPdoc)
	 * @see IModel::renderView()
	 */
	public function renderView() {
		return TRUE;
	}

	/**
	 * (non-PHPdoc)
	 * @see IModel::getTemplateParameters()
	 */
	public function getTemplateParameters() {

		if (class_exists('ClubNewsDataService')) {
			ClubNewsDataService::pullFlash($this->_websoccer);
		}

		$teamId = (int) $this->_websoccer->getRequestParameter('id');
		if ($teamId < 1) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}

		$team = ClubCenterService::getTeam($this->_db, $teamId);
		if (!isset($team['team_id'])) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}
		if (class_exists('LeagueVisibilityService') && !LeagueVisibilityService::canUserSeeClub($this->_db, $teamId, $this->_websoccer)) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}

		if (empty($team['is_nationalteam'])) {
			return ['team' => $team, 'club_center' => ClubCenterModel::build($this->_websoccer, $this->_db, $team), 'suppress_global_sidebar' => true];
		}

		$team = TeamsDataService::getTeamById($this->_websoccer, $this->_db, $teamId);
		$stadium = StadiumsDataService::getStadiumByTeamId($this->_websoccer, $this->_db, $teamId);

		// compute strength level of national team
		if ($team['is_nationalteam']) {
					$result = $this->_db->querySelect('AVG(P.w_staerke) AS avgstrength','spieler AS P INNER JOIN nationalplayer AS NP ON P.id = NP.player_id','NP.team_id = %d', $team['team_id']);
			$players = $result->fetch_array();
			$result->free();
			if ($players) {
				$team['team_strength'] = $players['avgstrength'];
			}
		}

		if (!$team['is_nationalteam']) {
			$playerfacts = $this->getPlayerFacts($teamId);
		} else {
			$playerfacts = array();
		}
		$competitionStatsSeason = $this->getCompetitionStatsByCompetition($teamId, true);
		$competitionStatsTotal = $this->getCompetitionStatsByCompetition($teamId, false);
		$managerCareerStats = $this->getManagerCareerStats($teamId, $team['is_nationalteam']);

		$isNationalTeam = !empty($team['is_nationalteam']) && (string) $team['is_nationalteam'] !== '0';
		if (class_exists('TeamTitlesService')) {
			$team['titles'] = TeamTitlesService::getTitlesPresentation(
				$this->_db,
				(int) $team['team_id'],
				$isNationalTeam,
				(int) ($team['team_league_id'] ?? 0)
			);
		} else {
			$team['titles'] = array('has_any' => false);
		}
		if (!$team['is_nationalteam']) {
			$r = $this->_db->querySelect('id,name', 'verein', 'is_reserve = 1 AND parent_club_id = %d', $team['team_id'], 1);
			$reserve = $r->fetch_array();
			$r->free();
			$team['reserve_team_id'] = $reserve ? (int) $reserve['id'] : 0;
			$team['reserve_team_name'] = $reserve ? $reserve['name'] : '';
			$team['team_rank'] = TeamsDataService::getTableRankOfTeam($this->_websoccer, $this->_db, (int) $team['team_id']);
		}
		$clubRelations = array('partners' => array(), 'derbies' => array());
		$fanProfile = null;
		$clubIdentity = null;
		if (!$team['is_nationalteam'] && class_exists('ClubRelationsService')) {
			$overview = ClubRelationsService::getOverviewForClub($this->_websoccer, $this->_db, (int) $team['team_id']);
			$partners = isset($overview['partners']) && is_array($overview['partners']) ? $overview['partners'] : array();
			$derbies = isset($overview['derbies']) && is_array($overview['derbies']) ? $overview['derbies'] : array();

			$withLogo = function(array $rows) {
				$out = array();
				foreach ($rows as $r) {
					$otherId = (int) ($r['other_club_id'] ?? 0);
					$logo = '';
					if ($otherId > 0) {
						$res = $this->_db->querySelect('bild', 'verein', 'id = %d', $otherId, 1);
						$rr = $res->fetch_array();
						$res->free();
						$logo = isset($rr['bild']) ? trim((string) $rr['bild']) : '';
					}
					$r['other_club_logo'] = $logo;
					$out[] = $r;
				}
				return $out;
			};

			$clubRelations['partners'] = $withLogo($partners);
			$clubRelations['derbies'] = $withLogo($derbies);
		}
		if (!$team['is_nationalteam'] && class_exists('FanEcosystemService')) {
			$fanProfile = FanEcosystemService::getProfileForClub($this->_websoccer, $this->_db, (int) $team['team_id']);
		}
		if (!$team['is_nationalteam'] && class_exists('ClubIdentityService')) {
			$clubIdentity = ClubIdentityService::getProfileForClub($this->_websoccer, $this->_db, (int) $team['team_id']);
		}

		$teamHub = $this->buildTeamHubMeta($team, $playerfacts, $stadium);
		$teamProfile20 = $this->buildTeamProfile20($team, $playerfacts, $stadium, $fanProfile, $clubIdentity);
		$currentClubLegacies = class_exists('PlayerClubLegacyService') ? PlayerClubLegacyService::getClubActiveLeaders($this->_db,$teamId,3) : array();

        $exchangeListing=null;
        if (!$team['is_nationalteam'] && $this->_websoccer->getUser()->id && StockMarketService::isFeatureEnabled()) {
            $exchange=StockMarketService::getTeamStockData($this->_db,$teamId);
            if (!empty($exchange['is_listed']) && (int)$exchange['last_price']>0 && (int)$exchange['shares_total']>0) {
                $exchangeListing=['price'=>(int)$exchange['last_price'],
                    'value'=>(int)$exchange['last_price']*(int)$exchange['shares_total']];
            }
        }

		require_once __DIR__.'/../services/RmdCeremonyViews.class.php';
		return array(
			'profileAwards' => RmdCeremonyViews::profile($this->_db,'club',$teamId),
			'team' => $team,
            'exchangeListing' => $exchangeListing,
			'stadium' => $stadium,
			'playerfacts' => $playerfacts,
			'team_hub' => $teamHub,
            'museum' => ClubMuseumService::view($this->_db, $teamId),
            'museum_owner' => (int)$this->_websoccer->getUser()->getClubId($this->_websoccer,$this->_db) === $teamId,
			'currentClubLegacies' => $currentClubLegacies,
			'team_profile20' => $teamProfile20,
			'competitionStatsSeason' => $competitionStatsSeason,
			'competitionStatsTotal' => $competitionStatsTotal,
			'managerCareerStats' => $managerCareerStats,
			'clubRelations' => $clubRelations,
			'fanProfile' => $fanProfile,
			'clubIdentity' => $clubIdentity
		);
	}

	/**
	 * Daten für Vereins-Hero (Form, Stadion, Kennzahlen).
	 *
	 * @param array $team
	 * @param array $playerfacts
	 * @param array $stadium
	 * @return array
	 */
	private function buildTeamHubMeta($team, $playerfacts, $stadium) {
		$formDots = array();
		$teamId = (int) ($team['team_id'] ?? 0);
		$leagueId = (int) ($team['team_league_id'] ?? 0);
		if (empty($team['is_nationalteam']) && $leagueId > 0 && class_exists('LeagueTablePresentationService')) {
			$seasonId = 0;
			if (class_exists('ClubWorldRankingService')) {
				$seasonId = (int) ClubWorldRankingService::getCurrentSeasonId($this->_db);
			}
			if ($seasonId < 1) {
				$res = $this->_db->querySelect('MAX(id) AS sid', 'saison', '1=1');
				$row = $res ? $res->fetch_array() : null;
				if ($res) {
					$res->free();
				}
				$seasonId = max(1, (int) ($row['sid'] ?? 1));
			}
			$formMap = LeagueTablePresentationService::getFormByTeamId($this->_db, $leagueId, $seasonId, 5);
			if (isset($formMap[$teamId]['results']) && is_array($formMap[$teamId]['results'])) {
				$formDots = array_values($formMap[$teamId]['results']);
			}
		}

		$capacity = 0;
		$stadiumName = '';
		$stadiumPicture = '';
		if (isset($stadium['stadium_id']) && (int) $stadium['stadium_id'] > 0) {
			$stadiumName = trim((string) ($stadium['name'] ?? ''));
			$capacity = (int) ($stadium['places_stands'] ?? 0)
				+ (int) ($stadium['places_seats'] ?? 0)
				+ (int) ($stadium['places_stands_grand'] ?? 0)
				+ (int) ($stadium['places_seats_grand'] ?? 0)
				+ (int) ($stadium['places_vip'] ?? 0);
			$stadiumPicture = trim((string) ($stadium['picture'] ?? ''));
		}

		$hub = array(
			'form_dots' => $formDots,
			'stadium_name' => $stadiumName,
			'stadium_capacity' => $capacity,
			'stadium_picture' => $stadiumPicture,
			'has_banner' => (strlen($stadiumPicture) > 0),
			'sum_market_value' => isset($playerfacts['sumMarketValue']) ? (int) $playerfacts['sumMarketValue'] : 0,
			'avg_age' => isset($playerfacts['avgAge']) ? round((float) $playerfacts['avgAge'], 1) : 0,
			'player_count' => isset($playerfacts['numberOfPlayers']) ? (int) $playerfacts['numberOfPlayers'] : 0,
		);
		$hub['theme'] = TeamsDataService::resolveClubTheme($team);
		return $hub;
	}

	/**
	 * Daten für Vereinsprofil 2.0: KPI, Chronik-Vorschau, Museum und Legenden.
	 *
	 * @param array $team
	 * @param array $playerfacts
	 * @param array $stadium
	 * @param array|null $fanProfile
	 * @param array|null $clubIdentity
	 * @return array
	 */
	private function buildTeamProfile20($team, $playerfacts, $stadium, $fanProfile, $clubIdentity) {
		$teamId = (int) ($team['team_id'] ?? 0);
		$currency = getConfig('game_currency', '€');
		$capacity = 0;
		if (isset($stadium['stadium_id']) && (int) $stadium['stadium_id'] > 0) {
			$capacity = (int) ($stadium['places_stands'] ?? 0)
				+ (int) ($stadium['places_seats'] ?? 0)
				+ (int) ($stadium['places_stands_grand'] ?? 0)
				+ (int) ($stadium['places_seats_grand'] ?? 0)
				+ (int) ($stadium['places_vip'] ?? 0);
		}
		$marketValue = (int) ($playerfacts['sumMarketValue'] ?? 0);
		$budget = (int) ($team['team_budget'] ?? 0);
		$clubValue = max(0, $budget + $marketValue + ((int) ($team['team_strength'] ?? 0) * 1000000));
		$fans = 0;
		if (is_array($fanProfile) && isset($fanProfile['fans_total'])) {
			$fans = (int) $fanProfile['fans_total'];
		}
		if ($fans < 1) {
			$fans = max(0, (int) ($team['team_total_matches'] ?? 0) * 850 + (int) ($team['team_strength'] ?? 0) * 120);
		}

		$seasonName = $this->getCurrentSeasonName();
		$chronicle = $this->buildClubChronicle($team, $stadium, $seasonName);
		$museum = $this->buildClubMuseum($team, $playerfacts, $stadium, $chronicle);
		$attendance = null;
		if (empty($team['is_nationalteam']) && (int) ($team['team_league_id'] ?? 0) > 0) {
			$result = $this->_db->querySelect('AVG(M.zuschauer) AS average_attendance',
				'spiel M INNER JOIN saison S ON M.saison_id=S.id',
				"M.home_verein=%d AND S.liga_id=%d AND S.beendet='0' AND M.berechnet='1' AND M.spieltyp='Ligaspiel'",
				[$teamId,(int) $team['team_league_id']]);
			$attendance = $result->fetch_assoc()['average_attendance'] ?? null;
			$result->free();
		}

		return array(
			'currency' => $currency,
			'club_value' => $clubValue,
			'club_value_label' => $this->formatClubMoney($clubValue, $currency),
			'market_value' => $marketValue,
			'market_value_label' => MarketValuePresentationService::format($marketValue, $currency),
			'avg_strength' => PlayerRatingService::precise((float) ($playerfacts['avgStrength'] ?? ($team['team_strength'] ?? 0))),
			'club_base_strength' => $this->getClubBaseStrength($team),
			'avg_age' => round((float) ($playerfacts['avgAge'] ?? 0), 1),
			'fans' => $fans,
			'capacity' => $capacity,
			'attendance' => $attendance,
			'stadium_name' => trim((string) ($stadium['name'] ?? '')),
			'stadium_picture' => trim((string) ($stadium['picture'] ?? '')),
			'identity' => $clubIdentity,
			'fan_profile' => $fanProfile,
			'chronicle' => $chronicle,
			'museum' => $museum
		);
	}

	private function formatClubMoney($amount, $currency) {
		$amount = (int) $amount;
		if ($amount >= 1000000000) {
			return number_format($amount / 1000000000, 1, ',', '.') . ' Mrd. ' . $currency;
		}
		if ($amount >= 1000000) {
			return number_format($amount / 1000000, 1, ',', '.') . ' Mio. ' . $currency;
		}
		return number_format($amount, 0, ',', '.') . ' ' . $currency;
	}

	private function getCurrentSeasonName() {
		$name = '';
		$res = @$this->_db->connection->query("SELECT `name` FROM `saison` ORDER BY `id` DESC LIMIT 1");
		if ($res) {
			$row = $res->fetch_assoc();
			$res->free();
			$name = trim((string) ($row['name'] ?? ''));
		}
		return $name !== '' ? $name : (string) date('Y');
	}

	private function buildClubChronicle($team, $stadium, $seasonName) {
		$items = array();
		$titles = isset($team['titles']) && is_array($team['titles']) ? $team['titles'] : array();
		if (isset($titles['timeline']) && is_array($titles['timeline'])) {
			foreach ($titles['timeline'] as $row) {
				$items[] = array(
					'year' => (string) ($row['season_name'] ?? $seasonName),
					'type' => ((string) ($row['type'] ?? 'cup') === 'league') ? 'Titel' : 'Pokal',
					'icon' => ((string) ($row['type'] ?? 'cup') === 'league') ? '🏆' : '🏅',
					'title' => trim((string) ($row['label'] ?? 'Titel gewonnen')),
					'text' => trim((string) ($row['sub'] ?? 'Ein besonderer Erfolg wurde in die Vereinsgeschichte aufgenommen.')),
					'image' => trim((string) ($row['icon_url'] ?? ''))
				);
			}
		}
		if ((int) ($team['team_user_id'] ?? 0) > 0) {
			$items[] = array(
				'year' => $seasonName,
				'type' => 'Manager',
				'icon' => '👤',
				'title' => 'Manager prägt den Verein',
				'text' => (string) ($team['team_user_name'] ?? 'Der Manager') . ' verantwortet aktuell die sportliche Ausrichtung.',
				'image' => ''
			);
		}
		if (isset($stadium['stadium_id']) && (int) $stadium['stadium_id'] > 0) {
			$items[] = array(
				'year' => $seasonName,
				'type' => 'Stadion',
				'icon' => '🏟',
				'title' => trim((string) ($stadium['name'] ?? 'Stadion')),
				'text' => 'Die Heimspielstätte bildet das emotionale Zentrum des Vereins.',
				'image' => ''
			);
		}
		if (trim((string) ($team['team_history'] ?? '')) !== '') {
			$items[] = array(
				'year' => 'Historie',
				'type' => 'Verein',
				'icon' => '📜',
				'title' => 'Vereinsgeschichte',
				'text' => mb_substr(strip_tags((string) $team['team_history']), 0, 160, 'UTF-8'),
				'image' => ''
			);
		}
		if (!count($items)) {
			$items[] = array(
				'year' => $seasonName,
				'type' => 'Verein',
				'icon' => '⭐',
				'title' => 'Eine Geschichte entsteht',
				'text' => 'Titel, Rekorde, Managerwechsel, Stadionausbau und besondere Momente werden künftig automatisch hier gesammelt.',
				'image' => ''
			);
		}
		return array_slice($items, 0, 12);
	}

	private function buildClubMuseum($team, $playerfacts, $stadium, $chronicle) {
		$titles = isset($team['titles']) && is_array($team['titles']) ? $team['titles'] : array();
		$summary = isset($titles['summary']) && is_array($titles['summary']) ? $titles['summary'] : array();
		$icons = isset($titles['summary_icons']) && is_array($titles['summary_icons']) ? $titles['summary_icons'] : array();
		$trophyRoom = array(
			array('key' => 'league', 'label' => 'Meisterschaften', 'count' => (int) ($summary['league'] ?? 0), 'icon' => (string) ($icons['league'] ?? '')),
			array('key' => 'pokal', 'label' => 'Pokalsiege', 'count' => (int) ($summary['pokal'] ?? 0), 'icon' => (string) ($icons['pokal'] ?? '')),
			array('key' => 'cl', 'label' => 'Champions League', 'count' => (int) ($summary['cl'] ?? 0), 'icon' => (string) ($icons['cl'] ?? '')),
			array('key' => 'el', 'label' => 'Europa League', 'count' => (int) ($summary['el'] ?? 0), 'icon' => (string) ($icons['el'] ?? '')),
			array('key' => 'sc', 'label' => 'Supercup', 'count' => (int) ($summary['sc'] ?? 0), 'icon' => (string) ($icons['sc'] ?? ''))
		);

		return array(
			'trophy_room' => $trophyRoom,
			'legends' => $this->getClubLegendPreview((int) ($team['team_id'] ?? 0)),
			'records' => array(
				array('label' => 'Gesamtspiele', 'value' => (int) ($team['team_total_matches'] ?? 0)),
				array('label' => 'Siege', 'value' => (int) ($team['team_total_wins'] ?? 0)),
				array('label' => 'Tore', 'value' => (int) ($team['team_total_goals'] ?? 0)),
				array('label' => 'Punkte', 'value' => (int) ($team['team_total_score'] ?? 0)),
				array('label' => 'Kaderwert', 'value' => MarketValuePresentationService::format((int) ($playerfacts['sumMarketValue'] ?? 0), getConfig('game_currency', '€'))),
				array('label' => 'Stadion', 'value' => trim((string) ($stadium['name'] ?? '—')))
			),
			'moments' => array_slice($chronicle, 0, 3)
		);
	}

	private function getClubLegendPreview($teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return array();
		}
		$sql = "SELECT id, vorname, nachname, kunstname, position, picture, sa_spiele, sa_tore
			FROM `spieler`
			WHERE verein_id = " . $teamId . " AND status = '1'
			ORDER BY sa_spiele DESC, sa_tore DESC, w_staerke DESC
			LIMIT 3";
		$out = array();
		$res = @$this->_db->connection->query($sql);
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$name = trim((string) ($row['kunstname'] ?? ''));
				if ($name === '') {
					$name = trim((string) ($row['vorname'] ?? '') . ' ' . (string) ($row['nachname'] ?? ''));
				}
				$out[] = array(
					'id' => (int) ($row['id'] ?? 0),
					'name' => $name,
					'position' => (string) ($row['position'] ?? ''),
					'picture' => (string) ($row['picture'] ?? ''),
					'matches' => (int) ($row['sa_spiele'] ?? 0),
					'goals' => (int) ($row['sa_tore'] ?? 0)
				);
			}
			$res->free();
		}
		return $out;
	}

	private function getManagerCareerStats($teamId, $isNationalTeam) {
		$teamId = (int) $teamId;
		if ($teamId < 1 || !class_exists('UserCareerDataService')) {
			return array();
		}
		UserCareerDataService::ensureSchema($this->_db);
		$isNationalTeam = ((int) $isNationalTeam === 1 || (string) $isNationalTeam === '1') ? 1 : 0;

		$rows = array();
		$cols = array(
			'UC.user_id' => 'user_id',
			'UC.date_from' => 'date_from',
			'UC.date_to' => 'date_to',
			'U.nick' => 'user_nick'
		);
		$from = UserCareerDataService::TABLE . ' AS UC INNER JOIN user AS U ON U.id = UC.user_id';
		$where = 'UC.team_id = %d AND UC.is_nationalteam = %d ORDER BY (UC.date_to IS NULL) DESC, UC.date_to DESC, UC.date_from DESC, UC.id DESC';
		$res = $this->_db->querySelect($cols, $from, $where, array($teamId, $isNationalTeam));
		while ($row = $res->fetch_array()) {
			$userId = (int) ($row['user_id'] ?? 0);
			$dateFrom = (int) ($row['date_from'] ?? 0);
			$dateTo = isset($row['date_to']) && (int) $row['date_to'] > 0 ? (int) $row['date_to'] : null;
			if ($userId < 1 || $dateFrom < 1) {
				continue;
			}
			$stats = $this->getManagerPeriodMatchStats($teamId, $dateFrom, $dateTo);
			$achievementInfo = $this->getManagerPeriodAchievementInfo($teamId, $userId, $dateFrom, $dateTo);
			$competitionDetails = $this->getManagerPeriodCompetitionDetails($teamId, $dateFrom, $dateTo);
			$merged = array_merge(array(
				'user_id' => $userId,
				'user_nick' => (string) ($row['user_nick'] ?? ''),
				'date_from' => $dateFrom,
				'date_to' => $dateTo
			), $stats, $achievementInfo, array('competition_details' => $competitionDetails));
			$merged['titles_count'] = (int) ($merged['titles_count'] ?? 0) + (int) ($merged['cup_titles'] ?? 0);
			$rows[] = $merged;
		}
		$res->free();
		return $rows;
	}

	private function getManagerPeriodMatchStats($teamId, $dateFrom, $dateTo) {
		$teamId = (int) $teamId;
		$dateFrom = (int) $dateFrom;
		$dateTo = $dateTo ? (int) $dateTo : null;
		$whereTime = "M.datum >= " . $dateFrom;
		if ($dateTo) {
			$whereTime .= " AND M.datum <= " . $dateTo;
		}
		$sql = "SELECT
				COUNT(*) AS matches,
				SUM(CASE WHEN (M.home_verein = " . $teamId . " AND M.home_tore > M.gast_tore)
					OR (M.gast_verein = " . $teamId . " AND M.gast_tore > M.home_tore) THEN 1 ELSE 0 END) AS wins,
				SUM(CASE WHEN M.home_tore = M.gast_tore THEN 1 ELSE 0 END) AS draws,
				SUM(CASE WHEN (M.home_verein = " . $teamId . " AND M.home_tore < M.gast_tore)
					OR (M.gast_verein = " . $teamId . " AND M.gast_tore < M.home_tore) THEN 1 ELSE 0 END) AS losses,
				SUM(CASE WHEN M.home_verein = " . $teamId . " THEN COALESCE(M.home_tore,0) ELSE COALESCE(M.gast_tore,0) END) AS goals_for,
				SUM(CASE WHEN M.home_verein = " . $teamId . " THEN COALESCE(M.gast_tore,0) ELSE COALESCE(M.home_tore,0) END) AS goals_against,
				SUM(CASE
					WHEN M.spieltyp = 'Ligaspiel' AND (
						(M.home_verein = " . $teamId . " AND M.home_tore > M.gast_tore)
						OR (M.gast_verein = " . $teamId . " AND M.gast_tore > M.home_tore)
					) THEN 3
					WHEN M.spieltyp = 'Ligaspiel' AND M.home_tore = M.gast_tore THEN 1
					ELSE 0 END) AS league_points,
				SUM(CASE WHEN M.spieltyp = 'Pokalspiel'
					AND (
						(LOWER(COALESCE(M.pokalrunde,'')) LIKE '%final%' OR LOWER(COALESCE(M.pokalrunde,'')) LIKE '%endspiel%')
						AND (
							(M.home_verein = " . $teamId . " AND M.home_tore > M.gast_tore)
							OR (M.gast_verein = " . $teamId . " AND M.gast_tore > M.home_tore)
						)
					)
				THEN 1 ELSE 0 END) AS cup_titles
			FROM spiel AS M
			WHERE M.berechnet = '1'
				AND (M.home_verein = " . $teamId . " OR M.gast_verein = " . $teamId . ")
				AND M.spieltyp <> 'Freundschaft'
				AND " . $whereTime;
		$r = @$this->_db->connection->query($sql);
		$row = $r ? $r->fetch_assoc() : array();
		if ($r) { $r->free(); }
		return array(
			'matches' => (int) ($row['matches'] ?? 0),
			'wins' => (int) ($row['wins'] ?? 0),
			'draws' => (int) ($row['draws'] ?? 0),
			'losses' => (int) ($row['losses'] ?? 0),
			'goals_for' => (int) ($row['goals_for'] ?? 0),
			'goals_against' => (int) ($row['goals_against'] ?? 0),
			'league_points' => (int) ($row['league_points'] ?? 0),
			'cup_titles' => (int) ($row['cup_titles'] ?? 0)
		);
	}

	private function getManagerPeriodCompetitionDetails($teamId, $dateFrom, $dateTo) {
		$teamId = (int) $teamId;
		$dateFrom = (int) $dateFrom;
		$dateTo = $dateTo ? (int) $dateTo : null;
		$whereTime = "M.datum >= " . $dateFrom;
		if ($dateTo) {
			$whereTime .= " AND M.datum <= " . $dateTo;
		}
		$sql = "SELECT
				CASE
					WHEN M.spieltyp = 'Ligaspiel' THEN CONCAT('L-', COALESCE(M.liga_id, 0))
					WHEN M.spieltyp = 'Pokalspiel' THEN CONCAT('P-', COALESCE(M.pokalname, 'Pokal'))
					ELSE CONCAT('X-', M.spieltyp)
				END AS comp_key,
				MAX(CASE
					WHEN M.spieltyp = 'Ligaspiel' THEN COALESCE(L.name, 'Liga')
					WHEN M.spieltyp = 'Pokalspiel' THEN COALESCE(M.pokalname, 'Pokal')
					ELSE M.spieltyp
				END) AS comp_name,
				COUNT(*) AS matches,
				SUM(CASE WHEN (M.home_verein = " . $teamId . " AND M.home_tore > M.gast_tore)
					OR (M.gast_verein = " . $teamId . " AND M.gast_tore > M.home_tore) THEN 1 ELSE 0 END) AS wins,
				SUM(CASE WHEN M.home_tore = M.gast_tore THEN 1 ELSE 0 END) AS draws,
				SUM(CASE WHEN (M.home_verein = " . $teamId . " AND M.home_tore < M.gast_tore)
					OR (M.gast_verein = " . $teamId . " AND M.gast_tore < M.home_tore) THEN 1 ELSE 0 END) AS losses,
				SUM(CASE WHEN M.home_verein = " . $teamId . " THEN COALESCE(M.home_tore,0) ELSE COALESCE(M.gast_tore,0) END) AS goals_for,
				SUM(CASE WHEN M.home_verein = " . $teamId . " THEN COALESCE(M.gast_tore,0) ELSE COALESCE(M.home_tore,0) END) AS goals_against,
				SUM(CASE
					WHEN M.spieltyp = 'Ligaspiel' AND (
						(M.home_verein = " . $teamId . " AND M.home_tore > M.gast_tore)
						OR (M.gast_verein = " . $teamId . " AND M.gast_tore > M.home_tore)
					) THEN 3
					WHEN M.spieltyp = 'Ligaspiel' AND M.home_tore = M.gast_tore THEN 1
					ELSE 0 END) AS points
			FROM spiel AS M
			LEFT JOIN liga AS L ON L.id = M.liga_id
			WHERE M.berechnet = '1'
				AND (M.home_verein = " . $teamId . " OR M.gast_verein = " . $teamId . ")
				AND M.spieltyp <> 'Freundschaft'
				AND " . $whereTime . "
			GROUP BY comp_key
			ORDER BY comp_name ASC";
		$out = array();
		$res = @$this->_db->connection->query($sql);
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$out[] = array(
					'comp_name' => (string) ($row['comp_name'] ?? ''),
					'matches' => (int) ($row['matches'] ?? 0),
					'wins' => (int) ($row['wins'] ?? 0),
					'draws' => (int) ($row['draws'] ?? 0),
					'losses' => (int) ($row['losses'] ?? 0),
					'goals_for' => (int) ($row['goals_for'] ?? 0),
					'goals_against' => (int) ($row['goals_against'] ?? 0),
					'points' => (int) ($row['points'] ?? 0)
				);
			}
			$res->free();
		}
		return $out;
	}

	private function getManagerPeriodAchievementInfo($teamId, $userId, $dateFrom, $dateTo) {
		$teamId = (int) $teamId;
		$userId = (int) $userId;
		$dateFrom = (int) $dateFrom;
		$dateTo = $dateTo ? (int) $dateTo : null;
		$clName = (string) getConfig('intcomp_cl_name', 'Champions League');
		$elName = (string) getConfig('intcomp_el_name', 'Europa League');
		$scName = (string) getConfig('intcomp_supercup_name', 'Super Cup');
		$escCl = $this->_db->connection->real_escape_string($clName);
		$escEl = $this->_db->connection->real_escape_string($elName);
		$escSc = $this->_db->connection->real_escape_string($scName);
		$where = "A.user_id = " . $userId . " AND A.team_id = " . $teamId . " AND A.date_recorded >= " . $dateFrom;
		if ($dateTo) {
			$where .= " AND A.date_recorded <= " . $dateTo;
		}

		$rankSql = "SELECT GROUP_CONCAT(DISTINCT A.rank ORDER BY A.rank ASC SEPARATOR ', ') AS league_ranks,
				SUM(CASE WHEN A.rank = 1 THEN 1 ELSE 0 END) AS league_titles
			FROM achievement AS A
			WHERE " . $where . " AND A.season_id IS NOT NULL AND A.rank IS NOT NULL";
		$rr = @$this->_db->connection->query($rankSql);
		$rankRow = $rr ? $rr->fetch_assoc() : array();
		if ($rr) { $rr->free(); }

		$cupSql = "SELECT CR.name AS round_name
			FROM achievement AS A
			INNER JOIN cup_round AS CR ON CR.id = A.cup_round_id
			INNER JOIN cup AS C ON C.id = CR.cup_id
			WHERE " . $where . "
				AND C.name NOT IN ('" . $escCl . "','" . $escEl . "','" . $escSc . "')
			ORDER BY A.date_recorded DESC
			LIMIT 1";
		$cr = @$this->_db->connection->query($cupSql);
		$cupRow = $cr ? $cr->fetch_assoc() : array();
		if ($cr) { $cr->free(); }

		$intSql = "SELECT C.name AS comp_name, CR.name AS round_name, MAX(CASE WHEN CR.finalround = '1' THEN 1 ELSE 0 END) AS reached_final
			FROM achievement AS A
			INNER JOIN cup_round AS CR ON CR.id = A.cup_round_id
			INNER JOIN cup AS C ON C.id = CR.cup_id
			WHERE " . $where . "
				AND C.name IN ('" . $escCl . "','" . $escEl . "','" . $escSc . "')
			GROUP BY C.name, CR.name
			ORDER BY C.name ASC, reached_final DESC, CR.id DESC";
		$ir = @$this->_db->connection->query($intSql);
		$intComp = array();
		$seen = array();
		if ($ir) {
			while ($row = $ir->fetch_assoc()) {
				$name = trim((string) ($row['comp_name'] ?? ''));
				if ($name === '' || isset($seen[$name])) {
					continue;
				}
				$seen[$name] = true;
				$round = trim((string) ($row['round_name'] ?? ''));
				$intComp[] = $round !== '' ? ($name . ' (' . $round . ')') : $name;
			}
			$ir->free();
		}

		$titles = ((int) ($rankRow['league_titles'] ?? 0)) + 0;
		return array(
			'league_ranks' => trim((string) ($rankRow['league_ranks'] ?? '')),
			'cup_round' => trim((string) ($cupRow['round_name'] ?? '')),
			'international_competition' => implode(', ', $intComp),
			'titles_count' => $titles
		);
	}

	private function getCompetitionStatsByCompetition($teamId, $currentSeasonOnly) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return array();
		}
		$seasonWhere = '';
		if ($currentSeasonOnly) {
			$seasonId = 0;
			if (class_exists('PlayerProfileStatsService')) {
				$seasonId = (int) PlayerProfileStatsService::getCurrentSeasonId($this->_db);
			}
			if ($seasonId < 1) {
				$resSeason = $this->_db->querySelect('id', 'saison', "beendet = '0' ORDER BY id DESC", array(), 1);
				$rowSeason = $resSeason ? $resSeason->fetch_array() : null;
				if ($resSeason) { $resSeason->free(); }
				$seasonId = $rowSeason ? (int) $rowSeason['id'] : 0;
			}
			if ($seasonId > 0) {
				$seasonWhere = " AND M.saison_id = " . $seasonId . " ";
			}
		}
		$clName = (string) getConfig('intcomp_cl_name', 'Champions League');
		$elName = (string) getConfig('intcomp_el_name', 'Europa League');
		$scName = (string) getConfig('intcomp_supercup_name', 'Super Cup');
		$nationalCupName = (string) getConfig('nationalcup_name', 'Pokal');
		$escNationalCupName = $this->_db->connection->real_escape_string($nationalCupName);
		$escClName = $this->_db->connection->real_escape_string($clName);
		$escElName = $this->_db->connection->real_escape_string($elName);
		$escScName = $this->_db->connection->real_escape_string($scName);
		$sql = "
			SELECT
				CASE
					WHEN M.spieltyp = 'Ligaspiel' THEN CONCAT('L-', COALESCE(M.liga_id, 0))
					WHEN M.spieltyp = 'Pokalspiel' THEN CONCAT('P-', COALESCE(M.pokalname, 'Pokal'))
					ELSE CONCAT('X-', M.spieltyp)
				END AS comp_key,
				MAX(
					CASE
						WHEN M.spieltyp = 'Ligaspiel' THEN COALESCE(L.name, 'Liga')
						WHEN M.spieltyp = 'Pokalspiel' THEN COALESCE(M.pokalname, 'Pokal')
						ELSE M.spieltyp
					END
				) AS comp_name,
				MAX(COALESCE(L.logo, '')) AS league_logo,
				MAX(COALESCE(C.logo, '')) AS cup_logo,
				MAX(
					CASE
						WHEN M.spieltyp = 'Ligaspiel' THEN 10
						WHEN M.spieltyp = 'Pokalspiel' AND M.pokalname = '" . $escNationalCupName . "' THEN 20
						WHEN M.spieltyp = 'Pokalspiel' AND M.pokalname = '" . $escClName . "' THEN 30
						WHEN M.spieltyp = 'Pokalspiel' AND M.pokalname = '" . $escElName . "' THEN 40
						WHEN M.spieltyp = 'Pokalspiel' AND M.pokalname = '" . $escScName . "' THEN 50
						ELSE 90
					END
				) AS sort_order,
				COUNT(*) AS matches,
				SUM(CASE
					WHEN (M.home_verein = " . $teamId . " AND M.home_tore > M.gast_tore)
						OR (M.gast_verein = " . $teamId . " AND M.gast_tore > M.home_tore)
					THEN 1 ELSE 0 END) AS wins,
				SUM(CASE WHEN M.home_tore = M.gast_tore THEN 1 ELSE 0 END) AS draws,
				SUM(CASE
					WHEN (M.home_verein = " . $teamId . " AND M.home_tore < M.gast_tore)
						OR (M.gast_verein = " . $teamId . " AND M.gast_tore < M.home_tore)
					THEN 1 ELSE 0 END) AS losses,
				SUM(CASE WHEN M.home_verein = " . $teamId . " THEN COALESCE(M.home_tore,0) ELSE COALESCE(M.gast_tore,0) END) AS goals_for,
				SUM(CASE WHEN M.home_verein = " . $teamId . " THEN COALESCE(M.gast_tore,0) ELSE COALESCE(M.home_tore,0) END) AS goals_against,
				SUM(CASE
					WHEN (M.home_verein = " . $teamId . " AND COALESCE(M.gast_tore,0) = 0)
						OR (M.gast_verein = " . $teamId . " AND COALESCE(M.home_tore,0) = 0)
					THEN 1 ELSE 0 END) AS clean_sheets
			FROM spiel AS M
			LEFT JOIN liga AS L ON L.id = M.liga_id
			LEFT JOIN cup AS C ON C.name = M.pokalname
			WHERE
				M.berechnet = '1'
				AND (M.home_verein = " . $teamId . " OR M.gast_verein = " . $teamId . ")
				AND (
					M.spieltyp = 'Ligaspiel'
					OR (
						M.spieltyp = 'Pokalspiel'
						AND M.pokalname IN ('" . $escNationalCupName . "','" . $escClName . "','" . $escElName . "','" . $escScName . "')
					)
				)
				" . $seasonWhere . "
			GROUP BY comp_key
			ORDER BY sort_order ASC, comp_name ASC";
		$rows = array();
		$res = @$this->_db->connection->query($sql);
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$row['goal_diff'] = ((int) ($row['goals_for'] ?? 0)) - ((int) ($row['goals_against'] ?? 0));
				$row['points'] = ((int) ($row['wins'] ?? 0)) * 3 + ((int) ($row['draws'] ?? 0));
				$row['yellow'] = 0;
				$row['yellow_red'] = 0;
				$row['red'] = 0;
				$leagueLogo = trim((string) ($row['league_logo'] ?? ''));
				$cupLogo = trim((string) ($row['cup_logo'] ?? ''));
				$row['comp_icon'] = ($leagueLogo !== '') ? $leagueLogo : $cupLogo;
				$rows[] = $row;
			}
			$res->free();
		}
		$cardsByComp = $this->getCompetitionCardStats($teamId, $seasonWhere, $escNationalCupName, $escClName, $escElName, $escScName);
		if (!empty($cardsByComp)) {
			foreach ($rows as $idx => $r) {
				$key = (string) ($r['comp_key'] ?? '');
				if ($key !== '' && isset($cardsByComp[$key])) {
					$rows[$idx]['yellow'] = (int) ($cardsByComp[$key]['yellow'] ?? 0);
					$rows[$idx]['yellow_red'] = (int) ($cardsByComp[$key]['yellow_red'] ?? 0);
					$rows[$idx]['red'] = (int) ($cardsByComp[$key]['red'] ?? 0);
				}
			}
		}
		return $rows;
	}

	private function getCompetitionCardStats($teamId, $seasonWhere, $escNationalCupName, $escClName, $escElName, $escScName) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return array();
		}
		$sql = "
			SELECT
				CASE
					WHEN M.spieltyp = 'Ligaspiel' THEN CONCAT('L-', COALESCE(M.liga_id, 0))
					WHEN M.spieltyp = 'Pokalspiel' THEN CONCAT('P-', COALESCE(M.pokalname, 'Pokal'))
					ELSE CONCAT('X-', M.spieltyp)
				END AS comp_key,
				SUM(COALESCE(SB.karte_gelb,0)) AS yellow,
				SUM(CASE WHEN COALESCE(SB.karte_gelb,0) = 1 AND COALESCE(SB.karte_rot,0) = 1 THEN 1 ELSE 0 END) AS yellow_red,
				SUM(COALESCE(SB.karte_rot,0)) AS red
			FROM spiel_berechnung AS SB
			INNER JOIN spiel AS M ON M.id = SB.spiel_id
			WHERE
				SB.team_id = " . $teamId . "
				AND M.berechnet = '1'
				AND (
					M.spieltyp = 'Ligaspiel'
					OR (
						M.spieltyp = 'Pokalspiel'
						AND M.pokalname IN ('" . $escNationalCupName . "','" . $escClName . "','" . $escElName . "','" . $escScName . "')
					)
				)
				" . $seasonWhere . "
			GROUP BY comp_key";
		$out = array();
		$res = @$this->_db->connection->query($sql);
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$key = (string) ($row['comp_key'] ?? '');
				if ($key !== '') {
					$out[$key] = array(
						'yellow' => (int) ($row['yellow'] ?? 0),
						'yellow_red' => (int) ($row['yellow_red'] ?? 0),
						'red' => (int) ($row['red'] ?? 0)
					);
				}
			}
			$res->free();
		}
		return $out;
	}

    private function getClubBaseStrength(array $team): ?float {
        if (!empty($team['is_nationalteam']) || !empty($team['is_reserve']) || getConfig('hide_strength_attributes')=='1') return null;
        $players=CompetitionStrengthService::professionalSquad($this->_db,(int)$team['team_id']);
        foreach ($players as &$player) $player['rating']=$player['w_staerke'];
        unset($player);
        return PlayerInitialRatingService::teamStrength($players)['overall'];
    }

	private function getPlayerFacts($teamId) {
		$columns = array(
				'COUNT(*)' => 'numberOfPlayers',
				'AVG(w_staerke)' => 'avgStrength'
				);

		// age
		if (getConfig('players_aging') == 'birthday') {
			$ageColumn = 'TIMESTAMPDIFF(YEAR,geburtstag,CURDATE())';
		} else {
			$ageColumn = 'age';
		}
		$columns['AVG(' . $ageColumn . ')'] = 'avgAge';

		// Positive DB market values are canonical, exactly as on player profiles.
		$columns['SUM(CASE WHEN marktwert > 0 THEN marktwert ELSE 0 END)'] = 'sumMarketValue';

		$result = $this->_db->querySelect($columns,'spieler', 'verein_id = %d AND status = \'1\'', $teamId);
		$playerfacts = $result->fetch_array();
		$result->free();

		if ($playerfacts['numberOfPlayers'] > 0) {
			$playerfacts['avgMarketValue'] = $playerfacts['sumMarketValue'] / $playerfacts['numberOfPlayers'];
		} else {
			$playerfacts['avgMarketValue'] = 0;
		}


		return $playerfacts;
	}

}

?>
