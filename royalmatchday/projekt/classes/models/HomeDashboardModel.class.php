<?php
/******************************************************

  This file is part of OpenWebSoccer-Sim.

  OpenWebSoccer-Sim is free software: you can redistribute it
  and/or modify it under the terms of the
  GNU Lesser General Public License as published by the Free Software
  Foundation, either version 3 of the License, or any later version.

******************************************************/

/**
 * Provides the data used by the redesigned home dashboard header.
 */
require_once __DIR__ . '/../services/RmdSpotlightService.class.php';

class HomeDashboardModel implements IModel {
	private $_db;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return TRUE;
	}

	public function getTemplateParameters() {
		$user = $this->_websoccer->getUser();
		$clubId = ($user->getRole() !== ROLE_GUEST) ? (int) $user->getClubId($this->_websoccer, $this->_db) : 0;
		$club = $this->_getClubHeader($clubId);
		$offset = max(-12, min(12, (int) $this->_websoccer->getRequestParameter('week')));
		$today = strtotime(date('Y-m-d 00:00:00', getNowAsTimestamp()));
		$start = strtotime(sprintf('%+d weeks', $offset), $today);
		$months = array('Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember');

        $media = $this->_getMediaCenterArticles(20);
        $worldNews = $this->_getWorldNews();
        $spotlight = RmdSpotlightService::visible($this->_db, $this->_websoccer, $club);
        $featured = $media ? array_slice(MediaCenterDataService::rankHeadlines($media), 0, 5) : array();
        foreach ($featured as &$article) {
            $article['target'] = $article['target'] ?? $this->_websoccer->getInternalUrl('media-center', 'article=' . (int)$article['id']);
        }
        unset($article);
        $hiddenWidgets = ['quick'];
        try {
            $hiddenWidgets = RmdSpotlightService::hiddenWidgets($this->_db,(int)$user->id) ?? ['quick'];
        } catch (Throwable $error) {
            error_log('RMD Dashboard (Widget-Einstellungen): '.$error->getMessage());
        }
		return array(
			'home_dashboard_club' => $club,
            'home_dashboard_clubs' => $this->_getUserClubs((int)$user->id,$clubId),
			'home_dashboard_week' => $this->_getWeekCalendar($clubId, $start, $today, $spotlight),
			'home_calendar_offset' => $offset,
			'home_calendar_month' => $months[(int) date('n', $start) - 1] . ' ' . date('Y', $start),
			'home_dashboard_next_matches' => $this->_getNextClubMatches($clubId),
			'home_dashboard_last_match' => $this->_getLastClubMatch($clubId),
			'home_dashboard_status' => $this->_getClubStatus($clubId, $club),
			'home_dashboard_media' => $featured,
            'home_award_forecast' => class_exists('RmdCeremonyViews') ? RmdCeremonyViews::forecast($this->_db,true) : null,
            'home_world_news' => $worldNews,
            'home_community' => $this->_getCommunityStats((int)$user->id),
            'home_hidden_widgets' => $hiddenWidgets,
            'home_spotlight' => $spotlight,
            'home_spotlight_version' => hash('sha256',serialize($spotlight)),
            'home_now' => getNowAsTimestamp()
		);
	}

	private function _getNextClubMatches($clubId) {
		if ($clubId < 1 || !class_exists('MatchesDataService')) return array();
		$matches = MatchesDataService::getNextMatches($this->_websoccer, $this->_db, $clubId, 5);
		$clubIds = array();
		foreach ($matches as $match) { $clubIds[]=(int)($match['match_home_id']??0); $clubIds[]=(int)($match['match_guest_id']??0); }
		$pictures=$this->_getClubPictures($clubIds);$out=array();
		foreach ($matches as $match) {
			$homeId=(int)($match['match_home_id']??0);$guestId=(int)($match['match_guest_id']??0);$isHome=$homeId===(int)$clubId;$ts=(int)($match['match_date']??0);
            $competition = $this->_competitionDetails($match);
			$out[]=array('match_id'=>(int)($match['match_id']??0),'date'=>$ts,'date_label'=>date('d.m.Y', $ts),'time'=>date('H:i',$ts),'side'=>$isHome?'H':'A','competition'=>$this->_formatCompetition($match),'round'=>$match['match_pokalrunde']??'', 'matchday'=>(int)($match['match_spieltag']??0),'competition_logo'=>$competition['logo'],'competition_url'=>$competition['url'],'home_name'=>(string)($match['match_home_name']??''),'guest_name'=>(string)($match['match_guest_name']??''),'home_picture'=>$pictures[$homeId]??'','guest_picture'=>$pictures[$guestId]??'');
		}
		return $out;
	}

	private function _getLastClubMatch($clubId) {
		if ($clubId < 1 || !class_exists('MatchesDataService')) return null;
		$matches = MatchesDataService::getLatestMatchesByTeamExtended($this->_websoccer, $this->_db, $clubId, 20);
		$matches = array_values(array_filter($matches, function ($match) {
			return !empty($match['simulated']);
		}));
		if (!isset($matches[0])) return null;
		$match = $matches[0];
        $competition = $this->_competitionDetails($match);
		$isHome = (int) ($match['home_id'] ?? 0) === (int) $clubId;
		$ownGoals = (int) ($isHome ? ($match['home_goals'] ?? 0) : ($match['guest_goals'] ?? 0));
		$opponentGoals = (int) ($isHome ? ($match['guest_goals'] ?? 0) : ($match['home_goals'] ?? 0));
		return array(
			'match_id' => (int) ($match['id'] ?? 0),
			'date_label' => date('d.m.Y', (int) ($match['date'] ?? 0)),
            'time' => date('H:i',(int)($match['date']??0)),
            'side' => $isHome ? 'H' : 'A',
            'competition' => (string) (($match['cup_name']??'') ?: ($match['league_name'] ?? $match['type'] ?? 'Spiel')),
            'round' => $match['cup_round']??'',
            'matchday' => (int)($match['matchday']??0),
            'competition_logo'=>$competition['logo'],
            'competition_url'=>$competition['url'],
			'opponent_name' => (string) ($isHome ? ($match['guest_team'] ?? '') : ($match['home_team'] ?? '')),
			'opponent_picture' => (string) ($isHome ? ($match['guest_team_picture'] ?? '') : ($match['home_team_picture'] ?? '')),
			'own_goals' => $ownGoals,
			'opponent_goals' => $opponentGoals,
			'result_tone' => $ownGoals > $opponentGoals ? 'win' : ($ownGoals === $opponentGoals ? 'draw' : 'loss')
		);
	}
	private function _getMediaCenterArticles($limit) {
		if (!class_exists('MediaCenterDataService')) return array();
		try {
            $rows = MediaStreamService::managerHeadlines($this->_websoccer, $this->_db, $limit);
        } catch (Throwable $error) {
            error_log('RMD Medienzentrum: '.$error->getMessage());
            return [];
        }
		foreach ($rows as &$row) {
            if (($row['source_kind'] ?? '') === 'club_article') {
                $row['dashboard_label'] = 'Vereinsnews';
                $row['visual_background_url'] = $row['hero_image'];
                continue;
            }
            $row = MediaCenterDataService::enrichArticleVisuals($this->_websoccer, $this->_db, $row);
            $event = json_decode($row['event_data_json'] ?? '', true) ?: [];
            $category = $row['category'] ?? '';
            $type = strtolower((string)($event['match_type'] ?? $event['type'] ?? ''));
            $row['dashboard_filter'] = $category === 'transfer' ? 'transfer'
                : (in_array($category, ['cup','pokal'], true) || ($category === 'matches' && $type && !in_array($type, ['liga','ligaspiel','friendly','freundschaft'], true)) ? 'cup'
                : (in_array($category, ['matches','league','analysis','youth'], true) ? 'league'
                : (in_array($category, ['official','rmd','system'], true) ? 'rmd' : 'world')));
            $labels = ['transfer'=>'Transfermarkt','cup'=>'Pokal','league'=>'Liga & Spielberichte','rmd'=>'RMD-News','world'=>'Spielwelt'];
            $row['dashboard_label'] = ($row['visual_category'] ?? '') === 'transfer-rumor' ? 'Transfergerücht' : $labels[$row['dashboard_filter']];
        }
		unset($row);
        return $rows;
	}

    private function _getWorldNews(): array {
        $news = [];
        $url = $this->_websoccer;
        $user=$url->getUser();
        if ($user->isAdmin()) {
            foreach (MatchdayReportDemo::sessionReports((int)$user->id) as $key=>$test) {
                $kind=$test['review']?'Nachbericht':'Vorbericht';
                $round=match($test['scenario']) {'league'=>'5. Spieltag','events'=>'7. Spieltag',default=>'1. Spieltag'};
                $news[]=['title'=>'Fiktive Nordliga · '.$round.' · '.($test['title']?:$kind),
                    'dashboard_label'=>'TEST · '.$kind,'dashboard_filter'=>'league','published_at'=>$test['created_at'],
                    'target'=>$url->getInternalUrl('league-news-details','matchday_test='.rawurlencode($key)),
                    'dashboard_background_url'=>rtrim((string)$url->getConfig('context_root'),'/').'/img/assets/matchday-demo/nordliga.png'];
            }
        }
        try {
            foreach (LeagueNewsDataService::getLatestForHomeWithLogos($this->_db,12,true) as $row) {
                if ((int)$row['created_at']>time()) continue;
                $cup = !empty($row['cup_pokalname']);
                $logo = $cup ? ($row['cup_logo']??'') : ($row['league_logo']??'');
                $news[] = [
                    'title'=>!empty($row['matchday_phase']) && MatchdayReport::isMatchday($row['category']??'') && !str_contains($row['title'],$row['matchday_phase'])
                        ?$row['matchday_phase'].' · '.$row['title']:$row['title'],'dashboard_label'=>$cup?'Pokal':'Liga',
                    'dashboard_filter'=>$cup?'cup':'league','published_at'=>(int)$row['created_at'],
                    'target'=>$url->getInternalUrl('league-news-details','id='.(int)$row['id']),
                    'dashboard_background_url'=>$logo ? $url->getConfig('context_root').'/uploads/'.($cup?'cup/':'league/').rawurlencode(basename($logo)) : ''
                ];
            }
        } catch (Throwable $e) {
            error_log('RMD Liga-News: '.$e->getMessage());
        }
        $official = RmdSpotlightService::query($this->_db,'SELECT N.id,N.titel,N.datum FROM news N WHERE N.status=1 AND N.datum<=?'
            .FmtvService::drawNewsVisibilitySql($this->_db,'N').' ORDER BY N.datum DESC,N.id DESC LIMIT 8',[getNowAsTimestamp()]);
        foreach ($official as $row) {
            $news[] = ['title'=>$row['titel'],'dashboard_label'=>'RMD-News','dashboard_filter'=>'rmd','published_at'=>(int)$row['datum'],
                'target'=>$url->getInternalUrl('news-details','id='.(int)$row['id'])];
        }
        usort($news,static function ($a,$b) { return ($b['published_at'] <=> $a['published_at']) ?: strcmp($a['target'],$b['target']); });
        $unique = [];
        foreach ($news as $row) {
            $key=mb_strtolower(trim(html_entity_decode($row['title'],ENT_QUOTES,'UTF-8')));
            if (!isset($unique[$key])) $unique[$key] = $row;
        }
        return array_values($unique);
    }

    private function _getCommunityStats(int $user): array {
        if (!$user) return [];
        try {
            $count = RmdSpotlightService::query($this->_db, 'SELECT COUNT(*) n FROM user WHERE status=1 AND lastonline>=?', [getNowAsTimestamp()-30*86400]);
            $free = RmdSpotlightService::query($this->_db, "SELECT COUNT(*) n FROM verein V JOIN liga L ON L.id=V.liga_id
                WHERE V.status=1 AND COALESCE(V.user_id,0)=0 AND COALESCE(V.is_reserve,0)=0 AND COALESCE(V.nationalteam,0)=0 AND L.visibility_mode='active'");
            return [
                'active'=>(int)$count[0]['n'], 'free'=>(int)$free[0]['n'],
                'online'=>(int)UsersDataService::countOnlineUsers($this->_websoccer,$this->_db),
                'members'=>(int) RmdSpotlightService::query($this->_db,'SELECT COUNT(*) n FROM user WHERE status=1')[0]['n']
            ];
        } catch (Throwable $e) {
            error_log('RMD Community: '.$e->getMessage());
            return [];
        }
    }

	private function _getClubHeader($clubId) {
		if ($clubId < 1) {
			return null;
		}
		if (class_exists('FanEcosystemService')) {
			FanEcosystemService::initializeClubFanbaseIfReady($this->_db, $clubId);
		}
		$fanProfileAvailable = $this->_ensureFanProfileAvailable();

		$fromTable = 'verein AS C';
		$fromTable .= ' LEFT JOIN liga AS L ON L.id = C.liga_id';
		$fromTable .= ' LEFT JOIN stadion AS S ON S.id = C.stadion_id';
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
			($fanProfileAvailable ? 'F.fans_total' : 'NULL') => 'fans_total'
		);
		if (class_exists('TeamsDataService') && TeamsDataService::hasClubColorColumns($this->_db)) {
			$columns['C.color_primary'] = 'team_color_primary';
			$columns['C.color_secondary'] = 'team_color_secondary';
		}

		$result = $this->_db->queryCachedSelect($columns, $fromTable, 'C.id = %d AND C.status = 1', $clubId, 1);
		if (!isset($result[0])) {
			return null;
		}

		$club = $result[0];
        $club['league_rank'] = $this->_getLeagueRank((int) $club['team_id'], (int) $club['team_league_id']);
		$club['stadium_tier'] = $this->_getStadiumTier((int) $club['stadium_capacity']);
		$club['stadium_picture'] = trim((string) ($club['stadium_picture'] ?? ''));
		$club['theme'] = array(
			'has_brand' => false,
			'primary' => '',
			'secondary' => '',
			'primary_rgb' => '64, 11, 13',
			'secondary_rgb' => '35, 87, 217',
		);
		if (class_exists('TeamsDataService')) {
			$resolvedTheme = TeamsDataService::resolveClubTheme($club);
			if (!empty($resolvedTheme['has_brand'])) {
				$club['theme'] = $resolvedTheme;
			}
		}

		return $club;
	}

	/**
	 * Older installations may not have executed the fan-ecosystem migration yet.
	 * Try the idempotent initializer, but keep the dashboard usable when CREATE TABLE
	 * is unavailable or the optional service is not installed.
	 */
	private function _ensureFanProfileAvailable() {
		try {
			if (class_exists('FanEcosystemService')) {
				FanEcosystemService::ensureSchema($this->_db);
			}
			$res = @$this->_db->connection->query("SHOW TABLES LIKE 'club_fan_profile'");
			if (!$res) {
				return false;
			}
			$available = ($res->num_rows > 0);
			$res->free();
			return $available;
		} catch (\Throwable $e) {
			return false;
		}
	}

	private function _getWeekCalendar($clubId, $start, $today, array $spotlight) {
		$days = array();
		$end = strtotime('+7 days', $start);
		$labels = array('Mon' => 'MO', 'Tue' => 'DI', 'Wed' => 'MI', 'Thu' => 'DO', 'Fri' => 'FR', 'Sat' => 'SA', 'Sun' => 'SO');
		for ($i = 0; $i < 7; $i++) {
			$ts = strtotime('+' . $i . ' days', $start);
			$key = date('Y-m-d', $ts);
			$days[$key] = array(
				'key' => $key,
				'is_today' => $ts === $today,
				'label' => (isset($labels[date('D', $ts)]) ? $labels[date('D', $ts)] : strtoupper(date('D', $ts))) . ' ' . date('d.m.', $ts),
				'matches' => array(),
				'extra' => 0
			);
		}

		if ($clubId < 1 || !class_exists('MatchesDataService')) {
			return array_values($days);
		}

		$matches = MatchesDataService::getNextMatches($this->_websoccer, $this->_db, $clubId, 0, $start, $end);
		$clubIds = array();
		foreach ($matches as $match) {
			$clubIds[] = (int) ($match['match_home_id'] ?? 0);
			$clubIds[] = (int) ($match['match_guest_id'] ?? 0);
		}
		$pictures = $this->_getClubPictures($clubIds);

		foreach ($matches as $match) {
			$ts = (int) ($match['match_date'] ?? 0);
			if ($ts < $start || $ts >= $end) {
				continue;
			}
			$key = date('Y-m-d', $ts);
			if (!isset($days[$key])) {
				continue;
			}
			$homeId = (int) ($match['match_home_id'] ?? 0);
			$guestId = (int) ($match['match_guest_id'] ?? 0);
			$isHome = ($homeId === (int) $clubId);
			$opponentId = $isHome ? $guestId : $homeId;
			$days[$key]['matches'][] = array(
				'match_id' => (int) ($match['match_id'] ?? 0),
				'time' => date('H:i', $ts),
				'side' => $isHome ? 'H' : 'A',
				'competition' => $this->_formatCompetition($match),
				'home_picture' => isset($pictures[$homeId]) ? $pictures[$homeId] : '',
				'guest_picture' => isset($pictures[$guestId]) ? $pictures[$guestId] : '',
				'opponent_name' => $isHome ? (string) ($match['match_guest_name'] ?? '') : (string) ($match['match_home_name'] ?? ''),
				'opponent_picture' => isset($pictures[$opponentId]) ? $pictures[$opponentId] : ''
			);
		}

		require_once __DIR__.'/../services/TrainingCenterService.class.php';
		if (TrainingCenterService::installed($this->_db)) {
			try {
				$training = TrainingCenterService::dashboardPlan($this->_db,$clubId,$start);
				foreach ($training as $entry) {
					$unit = $entry['kind'];
					$dayKey = $entry['training_date'];
					$slot = (int)$entry['slot'];
					if (!isset($days[$dayKey]) || !isset(TrainingCenterService::HOURS[$slot])) continue;
					if (isset($days[$dayKey]['training']) && $days[$dayKey]['training']['slot'] < $slot) continue;
					$days[$dayKey]['training'] = array(
						'slot' => $slot,
						'kind' => $unit,
						'label' => TrainingCenterService::TYPES[$unit][0] ?? 'Training',
						'time' => $unit === 'free' ? '' : sprintf('%02d:00',TrainingCenterService::HOURS[$slot])
					);
				}
			} catch (Throwable $error) {
				// The training module is optional on older installations.
			}
		}

        $this->_addCalendarEvents($days,$clubId,$start,$end,$spotlight);

		foreach ($days as &$day) {
			$count = count($day['matches']);
			$extra = count($day['events']??[]);
            $day['extra'] = max(0, $count+$extra-1);
			$day['matches'] = array_slice($day['matches'], 0, 1);
		}
		unset($day);

		return array_values($days);
	}

    private function _addCalendarEvents(array &$days,int $clubId,int $start,int $end,array $spotlight): void {
        $add = static function (int $timestamp,string $label,string $url) use (&$days) {
            $key = date('Y-m-d',$timestamp);
            if (isset($days[$key])) $days[$key]['events'][] = ['label'=>$label,'url'=>$url,'time'=>date('H:i',$timestamp)];
        };
        $ws = $this->_websoccer;
        try {
            $timeOffset=(int)getConfig('time_offset',0);
            foreach (FmtvService::calendar($this->_db,$start+$timeOffset,$end+$timeOffset,$clubId) as $show) {
                $label=in_array($show['format'],['awards','ceremony'],true)?$show['competition']:'Auslosung · '.$show['competition'];
                $add((int)$show['scheduled_at']-$timeOffset,$label,$ws->getInternalUrl('home','fmtv='.(int)$show['id']));
            }
        } catch (Throwable $error) { error_log('RMD Kalender fmTV: '.$error->getMessage()); }
        $reserve = 0;
        try {
            $links = ReserveTeamsDataService::getLinkedClubsByClubId($this->_db,$clubId);
            $reserve = (int)($links['reserve_club_id']??0);
            if ($reserve) foreach (MatchesDataService::getNextMatches($ws,$this->_db,$reserve,0,$start,$end) as $match) {
                $add((int)$match['match_date'],'Reserve · '.$this->_formatCompetition($match),$ws->getInternalUrl('match','id='.(int)$match['match_id']));
            }
        } catch (Throwable $error) { error_log('RMD Kalender Reserve: '.$error->getMessage()); }
        try {
            if ($ws->getConfig('youth_enabled','0')) {
                $youth = RmdSpotlightService::query($this->_db,'SELECT id,matchdate FROM youthmatch WHERE (home_team_id=? OR guest_team_id=?) AND matchdate>=? AND matchdate<? ORDER BY matchdate,id LIMIT 30',[$clubId,$clubId,$start,$end]);
                foreach ($youth as $match) $add((int)$match['matchdate'],'Jugendspiel',$ws->getInternalUrl('youth-match','id='.(int)$match['id']));
            }
        } catch (Throwable $error) { error_log('RMD Kalender Jugend: '.$error->getMessage()); }
        try {
            if (SeasonCycleService::tableAvailable($this->_db)) {
                $cycles = RmdSpotlightService::query($this->_db,"SELECT DISTINCT C.id,C.start_date FROM season_cycle C JOIN saison S ON S.season_cycle_id=C.id
                  JOIN verein V ON V.liga_id=S.liga_id WHERE V.id=? AND C.start_date>=? AND C.start_date<?",[$clubId,$start,$end]);
                foreach ($cycles as $cycle) $add((int)$cycle['start_date'],'Saisonstart',$ws->getInternalUrl('myschedule'));
            }
        } catch (Throwable $error) { error_log('RMD Kalender Saison: '.$error->getMessage()); }
        foreach ($spotlight as $event) {
            if (empty($event['fmtv_id']) && !empty($event['id']) && !empty($event['countdown_at'])
                && !empty($event['url']) && in_array($event['kind'],['community','competition','live','season'],true)) {
                $add((int)$event['countdown_at'],$event['title'],$event['url']);
            }
        }
        try {
            $manager = (int)$ws->getUser()->id;
            foreach (RmdSpotlightService::query($this->_db,'SELECT title,start_at FROM fmpad_event WHERE user_id=? AND start_at>=? AND start_at<? ORDER BY start_at,id LIMIT 30',[$manager,$start,$end]) as $event) {
                $add((int)$event['start_at'],$event['title'],$ws->getInternalUrl('home','fmpad-calendar=1'));
            }
            foreach (ManagerPhoneService::listTasks($this->_db,$manager,'open')['tasks'] as $task) {
                if ($task['status']==='open' && (int)$task['due_at']>0) $add((int)$task['due_at'],$task['title'],$ws->getInternalUrl('office','office_view=planning'));
            }
        } catch (Throwable $error) { error_log('RMD persönliche Termine: '.$error->getMessage()); }
        try {
            $office = new OfficeWorkspaceService($this->_db,$ws,I18n::getInstance(getConfig('supported_languages')),$clubId,$reserve);
            foreach ($office->calendarDeadlines($start,$end) as $contract) {
                $add($contract['end'],'Vertrag · '.$contract['name'],$contract['negotiate_url']?:$contract['url']);
            }
        } catch (Throwable $error) { error_log('RMD Vertragskalender: '.$error->getMessage()); }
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

    private function _competitionDetails(array $match): array {
        $cup = trim((string)($match['match_pokalname']??$match['cup_name']??''));
        $league = (int)($match['match_liga_id']??0);
        $ctx = $this->_websoccer->getConfig('context_root');
        try {
            if ($cup!=='') {
                $row = RmdSpotlightService::query($this->_db,'SELECT logo FROM cup WHERE name=? AND COALESCE(archived,0)=0 ORDER BY id DESC LIMIT 1',[$cup])[0]??[];
                return ['logo'=>empty($row['logo'])?'':$ctx.'/uploads/cup/'.rawurlencode(basename($row['logo'])),
                    'url'=>$this->_websoccer->getInternalUrl('nationalcup','cup='.rawurlencode($cup))];
            }
            if ($league) {
                $row = RmdSpotlightService::query($this->_db,"SELECT logo FROM liga WHERE id=? AND visibility_mode='active'",[$league])[0]??null;
                if ($row) return ['logo'=>empty($row['logo'])?'':$ctx.'/uploads/league/'.rawurlencode(basename($row['logo'])),
                    'url'=>$this->_websoccer->getInternalUrl('leagues','id='.$league)];
            }
        } catch (Throwable $e) { error_log('RMD Wettbewerbslogo: '.$e->getMessage()); }
        return ['logo'=>'','url'=>''];
    }

	private function _formatCompetition(array $match) {
		$type = trim((string) ($match['match_type'] ?? ''));
		$cup = trim((string) ($match['match_pokalname'] ?? ''));
		if ($cup !== '') {
			return $cup;
		}
		$leagueId = (int) ($match['match_liga_id'] ?? 0);
		if ($leagueId > 0) {
			$league = $this->_getLeagueName($leagueId);
			if ($league !== '') {
				return $league;
			}
		}
		if ($type === 'league') {
			return getMessage('matchtype_league');
		}
		if ($type === 'cup') {
			return getMessage('matchtype_cup');
		}
		if ($type === 'friendly') {
			return getMessage('matchtype_friendly');
		}
		return strlen($type) ? $type : getMessage('matchtype_league');
	}

	private function _getLeagueName($leagueId) {
		static $cache = array();
		$leagueId = (int) $leagueId;
		if ($leagueId < 1) {
			return '';
		}
		if (isset($cache[$leagueId])) {
			return $cache[$leagueId];
		}
		$r = $this->_db->querySelect('name', 'liga', 'id = %d', $leagueId, 1);
		$row = $r->fetch_array();
		$r->free();
		$cache[$leagueId] = $row ? (string) $row['name'] : '';
		return $cache[$leagueId];
	}

    public function getSidebarParameters(): array {
        $user = $this->_websoccer->getUser();
        $clubId = $user->getRole() === ROLE_GUEST ? 0 : (int)$user->getClubId($this->_websoccer,$this->_db);
        $club = $this->_getClubHeader($clubId);
        return [
            'home_dashboard_club'=>$club,
            'home_dashboard_clubs'=>$this->_getUserClubs((int)$user->id,$clubId),
            'home_dashboard_status'=>$this->_getClubStatus($clubId,$club,true),
            'home_dashboard_tasks'=>$this->_getTasks((int)$user->id,$clubId)
        ];
    }

	private function _getUserClubs($userId, $currentClubId) {
		$userId = (int) $userId;
		if ($userId < 1) {
			return array();
		}
		$from = 'verein AS C LEFT JOIN liga AS L ON L.id = C.liga_id';
		$columns = array(
			'C.id' => 'id',
			'C.name' => 'name',
			'C.bild' => 'picture',
			'L.name' => 'league_name'
		);
		$r = $this->_db->querySelect($columns, $from, "C.user_id = %d AND C.status = '1' AND C.nationalteam != '1' ORDER BY C.name ASC", $userId);
		$clubs = array();
		while ($row = $r->fetch_array()) {
			$row['selected'] = ((int) $row['id'] === (int) $currentClubId);
			$clubs[] = $row;
		}
		$r->free();
		return $clubs;
	}

	private function _getClubStatus($clubId, $club, bool $sidebar = false) {
		if ($clubId < 1 || !$club) {
			return null;
		}
        $value = null;
        try {
            if (class_exists('StockMarketService')) {
                $value = StockMarketService::getFundamentalValueForTeam($this->_db, $clubId);
            }
        } catch (Throwable $error) {
            error_log('Vereinswert Startseite: ' . $error->getMessage());
        }
        $status = array(
            'budget' => (int) $club['team_budget'],
            'fans' => isset($club['fans_total']) ? (int) $club['fans_total'] : null,
            'club_value' => $value
        );
        if (!$sidebar) return $status;
		$user = $this->_websoccer->getUser();
		$profile = array('fanbeliebtheit' => 59, 'highscore' => 0);
		$r = $this->_db->querySelect('fanbeliebtheit, highscore', 'user', 'id = %d', (int) $user->id, 1);
		$row = $r->fetch_array();
		$r->free();
		if ($row) {
			$profile = $row;
		}

		$boardTrust = 100;
		if (class_exists('BoardManagementService')) {
			$bt = BoardManagementService::getBoardTrustPercent($this->_websoccer, $this->_db, $clubId, (int) $user->id);
			if ($bt !== null) {
				$boardTrust = (int) $bt;
			}
		}

		return $status + array(
			'fan_popularity' => max(0, min(100, (int) ($profile['fanbeliebtheit'] ?? 59))),
			'board_trust' => max(0, min(100, $boardTrust)),
			'team_chemistry' => max(40, min(100, (int) round(55 + ((int) ($club['team_strength'] ?? 50) / 2))))
		);
	}

	private function _getTasks($userId, $clubId) {
		if ($userId < 1 || $clubId < 1) {
			return array();
		}

		$tasks = array();
		$result = $this->_db->querySelect(
			'N.message_key,N.message_data,N.eventdate,N.eventtype,N.target_pageid,N.target_querystr',
			'notification AS N',
			"N.user_id = %d AND N.seen = '0' AND (N.team_id IS NULL OR N.team_id = %d) ORDER BY N.eventdate DESC, N.id DESC",
			array((int) $userId, (int) $clubId),
			5
		);
		while ($row = $result->fetch_array()) {
			$key = trim((string) ($row['message_key'] ?? ''));
			if ($key === '') {
				continue;
			}
			$data = json_decode((string) ($row['message_data'] ?? ''), true);
			$label = '';
			try {
				if (class_exists('NotificationsDataService')) {
					$label = NotificationsDataService::renderNotificationText($key, is_array($data) ? $data : array());
				} elseif (hasMessage($key)) {
					$label = getMessage($key);
				}
			} catch (Exception $e) {
				$label = '';
			}
			$label = trim(strip_tags((string) $label));
			if ($label === '' || strpos($label, '???') !== false) {
				continue;
			}

			$page = trim((string) ($row['target_pageid'] ?? ''));
			if ($page === '') {
				$page = 'notifications';
			}
			$style = $this->_taskStyle((string) ($row['eventtype'] ?? ''), $page);
			$tasks[] = array(
				'tone' => $style['tone'],
				'icon' => $style['icon'],
				'label' => $label,
				'meta' => $this->_taskRelativeTime((int) ($row['eventdate'] ?? 0)),
				'url_page' => $page,
				'url_query' => trim((string) ($row['target_querystr'] ?? ''))
			);
		}
		$result->free();
		return $tasks;
	}

	private function _taskStyle($type, $page) {
		$needle = strtolower(trim((string) $type) . ' ' . trim((string) $page));
		if (strpos($needle, 'transfer') !== false) {
			return array('tone' => 'green', 'icon' => 'icon-resize-horizontal');
		}
		if (strpos($needle, 'sponsor') !== false) {
			return array('tone' => 'gold', 'icon' => 'icon-star');
		}
		if (strpos($needle, 'stadium') !== false) {
			return array('tone' => 'orange', 'icon' => 'icon-home');
		}
		if (strpos($needle, 'scout') !== false) {
			return array('tone' => 'blue', 'icon' => 'icon-file');
		}
		return array('tone' => 'cyan', 'icon' => 'icon-info-sign');
	}

	private function _taskRelativeTime($timestamp) {
		$diff = max(0, getNowAsTimestamp() - (int) $timestamp);
		if ($diff < 60) {
			return 'gerade eben';
		}
		if ($diff < 3600) {
			return 'vor ' . max(1, (int) floor($diff / 60)) . ' Min.';
		}
		if ($diff < 86400) {
			return 'vor ' . max(1, (int) floor($diff / 3600)) . ' Std.';
		}
		$days = max(1, (int) floor($diff / 86400));
		return 'vor ' . $days . ($days === 1 ? ' Tag' : ' Tagen');
	}

	private function _getClubNews($clubId) {
		if ($clubId < 1 || !class_exists('ClubNewsDataService')) {
			return array();
		}
		ClubNewsDataService::ensureSchema($this->_db);
		$items = ClubNewsDataService::getNewsForClub($this->_websoccer, $this->_db, $clubId, 50);
		$pictures = $this->_getClubPictures(array($clubId));
		$clubPicture = isset($pictures[$clubId]) ? $pictures[$clubId] : '';
		$out = array();
		foreach ($items as $item) {
			$category = (string) ($item['category'] ?? 'sonder');
			$out[] = array(
				'id' => (int) ($item['id'] ?? 0),
				'title' => (string) ($item['title'] ?? ''),
				'club_picture' => $clubPicture,
				'category' => $category,
				'category_label' => $this->_clubNewsCategoryLabel($category),
				'created_at' => (int) ($item['created_at'] ?? 0),
				'date_label' => date('d.m.Y', (int) ($item['created_at'] ?? 0)),
				'time_label' => date('H:i', (int) ($item['created_at'] ?? 0))
			);
		}
		return $out;
	}

	private function _getClubNewsFilters() {
		return array(
			array('key' => 'all', 'label' => 'Alle'),
			array('key' => 'transfer', 'label' => 'Transfers'),
			array('key' => 'jugend', 'label' => 'Jugend'),
			array('key' => 'finanzen', 'label' => 'Finanzen'),
			array('key' => 'stadion', 'label' => 'Stadion'),
			array('key' => 'scouting', 'label' => 'Scouting'),
			array('key' => 'fanshop', 'label' => 'Fanshop')
		);
	}

	private function _clubNewsCategoryLabel($category) {
		switch ($category) {
			case 'transfer':
				return 'Transfer';
			case 'spiel_vorschau':
				return 'Vorschau';
			case 'spielbericht':
				return 'Spielbericht';
			case 'statement':
				return 'Statement';
			case 'pressemitteilung':
				return 'Presse';
			default:
				return 'Verein';
		}
	}

	private function _getStadiumTier($capacity) {
		if ($capacity >= 60000) {
			return 'elite';
		}
		if ($capacity >= 40000) {
			return 'large';
		}
		if ($capacity >= 20000) {
			return 'medium';
		}
		return 'small';
	}

	private function _getLeagueRank($clubId, $leagueId) {
		if ($clubId < 1 || $leagueId < 1 || !class_exists('TeamsDataService')) {
			return null;
		}

		$rows = $this->_db->queryCachedSelect(
			array('C.id' => 'team_id'),
			'verein AS C',
			'C.liga_id = %d AND C.status = 1 ORDER BY ' . TeamsDataService::vereinLeagueStandingsOrderSql('C'),
			$leagueId
		);

		$rank = 1;
		foreach ($rows as $row) {
			if ((int) $row['team_id'] === $clubId) {
				return $rank;
			}
			$rank++;
		}

		return null;
	}
}

?>
