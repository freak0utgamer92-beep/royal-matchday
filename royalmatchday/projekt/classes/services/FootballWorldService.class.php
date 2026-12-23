<?php

final class FootballWorldService {
    public const TABS = [
        'overview'=>'Übersicht','nations'=>'Nationen','competitions'=>'Wettbewerbe','clubs'=>'Vereine',
        'rankings'=>'World Rankings','markets'=>'Global Markets','live'=>'World Live','records'=>'Records','history'=>'Season Review',
        'heritage'=>'Titel & Erfolge','players'=>'Spieler','managers'=>'Manager','rfi-search'=>'RFD-Suche','compare'=>'Spielervergleich','my-rfi'=>'Mein RFD','observatory'=>'Observatory & Index','community-events'=>'Community Events',
    ];

    private DbConnection $db;
    private PublicWebsiteService $site;
    private PublicWebsiteWorld $world;
    private bool $public;
    private bool $administrator;

    public function __construct(DbConnection $db, $website, bool $public) {
        $this->db = $db;
        $this->public = $public;
        $this->administrator = !$public && LeagueVisibilityService::isAdminUser($website);
        $this->site = new PublicWebsiteService($db,$website);
        $this->world = new PublicWebsiteWorld($this->site);
    }

    public static function render(DbConnection $db, $website, array $request, bool $public): string {
        $route = FootballPortalRoutes::DATABASE;
        $public = $public || !(int)$website->getUser()->id;
        $service = new self($db,$website,$public);
        $section = self::param($request,'section');
        $requestedSection=$section;
        $section = ['matches'=>'live','results'=>'live','transfers'=>'markets','tables'=>'competitions','news'=>'live',
            'search'=>'rfi-search','my-rfd'=>'my-rfi','talents'=>'players','market-values'=>'rankings',
            'statistics'=>'records','titles'=>'history'][$section] ?? $section;
        if ($requestedSection==='talents') $request['mode']='talents';
        if ($requestedSection==='market-values') $request['mode']='market-values';
        if ($section==='rankings' && !in_array(self::param($request,'mode'),['market-values','players','talents'],true)) $section='overview';
        if ($section==='observatory') $section='overview';
        if (($section==='' || $section==='overview') && in_array(self::param($request,'layer'),['score','clubs','value'],true)) $section = 'nations';
        $section = isset(self::TABS[$section]) && (!$public || !in_array($section,['community-events','compare','my-rfi'],true)) ? $section : 'overview';
        $root = rtrim((string)$website->getConfig('context_root'),'/').'/';
        $internal = static fn($page,$params=[])=>$website->getInternalUrl($page,http_build_query($params));
        $cycle = max(0,(int) self::param($request,'cycle'));
        try {
            if ($public && !$service->publicEnabled()) {
                return '<section class="fw fw-panel" aria-label="Football World"><p class="fw-empty">Die öffentliche Royal Football Database ist derzeit deaktiviert.</p></section>';
            }
            $data = $service->build($section,$request,$cycle);
            if ($section==='nations') {
                $data['configuredNations']=[];
                foreach (CompetitionCoreConfiguration::NATIONS as $code=>$definition) {
                    $data['configuredNations'][self::country(['land'=>$code])]=$definition[0];
                }
            }
            if ($section==='players' && $playerId=(int)self::param($request,'player')) {
                $data['playerProfile']=$service->playerProfile($playerId,$website,(int)($data['cycle']['id']??0));
                if (self::param($request,'profile')==='transfers' && $data['playerProfile'] && ($public || !empty($data['playerProfile']['career_allowed']))) {
                    $data['playerTransfers']=$service->playerTransfers($playerId);
                }
            }
            if ($section==='rfi-search' && $website instanceof WebSoccer) {
                $query=self::param($request,'q');
                if (mb_strlen($query)>=2) {
                    $data['searchResults']=$public?[]:GlobalSearchService::search($website,$db,$query);
                    $data['searchLeagues']=array_filter($data['leagues'],static fn($league)=>mb_stripos($league['name'],$query)!==false);
                    $data['searchManagers']=$service->managers($query);
                    $data['searchClubs']=array_filter($data['clubs'],static fn($club)=>mb_stripos($club['team_name'],$query)!==false);
                    $data['searchPlayers']=$service->players($data,false,$query,true);
                }
            }
            if (!$public) {
                try {
                    if ($section==='overview') $data['hub'] = FootballWorldFeatures::hub($db,$website);
                } catch (mysqli_sql_exception | RuntimeException $error) {
                    error_log('RMD Football World, Schnellzugriffe: '.$error->getMessage());
                }
                if ($section==='community-events') {
                    $user = $website->getUser();
                    $data['cupsAvailable'] = FootballWorldCommunityCups::ready($db);
                    $data['communityCups'] = $data['cupsAvailable'] ? FootballWorldCommunityCups::list($db,(int)$user->id) : [];
                    $data['cupClub'] = $website instanceof WebSoccer ? (int)$user->getClubId($website,$db) : 0;
                    $data['cupToken'] = $_SESSION['rmd_community_cup_csrf'] ??= bin2hex(random_bytes(24));
                    $data['communityAgenda'] = FootballWorldFeatures::upcomingEvents($db);
                }
                if ($website instanceof WebSoccer) {
                    $user=(int)$website->getUser()->id;
                    $rfiReady=RfiPersonal::ready($db);
                    $data['rfiToken']=$rfiReady?RfiPersonal::token():'';
                    if ($section==='compare') {
                        $selection=RfiPlayerComparison::ids($request['players']??[]);
                        $selectedCycle=(int)($data['cycle']['id']??0);
                        $data['comparisonPlayers']=RfiPlayerComparison::players($db,$website,$selection,$selectedCycle,true);
                        $data['comparisonCandidates']=RfiPlayerComparison::players($db,$website,array_column($service->players($data,false,self::param($request,'q')),'id'));
                        $data['comparisonMinimum']=max(90,min(9000,(int)getConfig('rfi_minimum_minutes',450)));
                    }
                    if ($section==='players' && self::param($request,'mode')==='talents' && empty($data['archive'])) {
                        $talentIds=array_column($data['players']??[],'id');
                        $allowed=RfiPlayerComparison::players($db,$website,$talentIds);
                        $strengthIds=array_keys(array_filter($allowed,static fn($player)=>$player['w_staerke']!==null));
                        $data['talentGrowth']=FootballWorldArchive::playerGrowth($db,$strengthIds);
                    }
                    if ($section==='my-rfi') {
                        $data['personal']=RfiPersonal::entries($db,$user);
                        foreach ($data['personal'] as $kind=>&$entries) foreach ($entries as &$entry) {
                            $entityKind=$kind==='recent'?($entry['type']??''):$kind;
                            $id=(int)($entry['id']??0);
                            if (in_array($entityKind,['club','league'],true)) $entry['entity']=RfiPersonal::entity($db,$entityKind,$id);
                            if ($entityKind==='player') $entry['entity']=RfiPlayerComparison::players($db,$website,[$id])[$id]??null;
                            if ($kind==='comparison') $entry['names']=array_column(RfiPlayerComparison::players($db,$website,$entry['players']??[]),'name');
                        }
                        unset($entries,$entry);
                        $viewerClub=(int)$website->getUser()->getClubId($website,$db);
                        $data['scoutedPlayers']=$viewerClub && $service->site->tableExists(ScoutingWatchlistDataService::TABLE)
                            ? RfiPlayerComparison::players($db,$website,ScoutingWatchlistDataService::getPlayerIds($db,$viewerClub)):[];
                    }
                    $entityType=['players'=>'player','clubs'=>'club','competitions'=>'league'][$section]??'';
                    $id=(int)self::param($request,$entityType==='league'?'liga':$entityType);
                    if ($rfiReady && $id>0 && $entityType &&
                        ($entityType==='player'?RfiPlayerComparison::players($db,$website,[$id]):isset($data[$entityType==='club'?'clubs':'leagues'][$id]))) {
                        RfiPersonal::save($db,$user,'recent',['type'=>$entityType,'id'=>$id]);
                    }
                }
                if ($section==='history' && $website instanceof WebSoccer) {
                    $data['viewerClub'] = (int)$website->getUser()->getClubId($website,$db);
                }
            }
        } catch (mysqli_sql_exception | RuntimeException $error) {
            error_log('RMD Football World: '.$error->getMessage());
            $data = [];
        }
        $cycle = (int)($data['cycle']['id'] ?? 0);
        $url = static function (string $tab, array $params = []) use ($internal,$route,$cycle): string {
            $name=match($tab){'rfi-search'=>'search','my-rfi'=>'my-rfd',default=>$tab};
            return $internal($route,$params + ['section'=>$name] + ($cycle ? ['cycle'=>$cycle] : []));
        };
        ob_start();
        try {
            require BASE_FOLDER.'/content/football-world.php';
            return ob_get_clean();
        } catch (Throwable $error) {
            ob_end_clean();
            throw $error;
        }
    }

    public static function renderIndex(DbConnection $db, WebSoccer $website, array $request): string {
        $route=FootballPortalRoutes::INDEX;
        $public=!(int)$website->getUser()->id;
        $service=new self($db,$website,$public);
        $root=rtrim((string)$website->getConfig('context_root'),'/').'/';
        $internal=static fn($page,$params=[])=>$website->getInternalUrl($page,http_build_query($params));
        $tabs=['observatory'=>'Observatory','clubs'=>'Vereinsindex','leagues'=>'Ligaindex','nations'=>'Länderindex',
            'managers'=>'Managerindex','points'=>'Weltranglistenpunkte','reputation'=>'Reputation',
            'talent'=>'Talent World','history'=>'Historie','my-rfi'=>'Mein RFI'];
        $requested=self::param($request,'section');
        $section=isset($tabs[$requested])?$requested:'observatory';
        if ($public && !$service->publicEnabled()) {
            return '<section class="fw fw-panel" aria-label="Royal Football Index"><p class="fw-empty">Die öffentliche Ansicht ist derzeit deaktiviert.</p></section>';
        }
        $cycle=max(0,(int)self::param($request,'cycle'));
        if (!$cycle && $section==='history') {
            foreach ($service->world->seasons() as $candidate) {
                if (in_array($candidate['status'],['completed','finished'],true)) {
                    $cycle=(int)$candidate['id'];
                    break;
                }
            }
        }
        $indexRequest=$request;
        $indexRequest['mode']=match($section){'managers'=>'managers','points'=>'clubs',default=>'power'};
        $analysis=in_array($section,['observatory','talent'],true);
        try {
            $data=$service->build($analysis?'observatory':'rankings',$indexRequest,$cycle);
            if ($section==='observatory') $data['managerIndex']=$service->managerIndex($data['archive']);
            if ($section==='reputation' || $section==='history' || ($section==='leagues' && !empty($data['leagueId']))) {
                $data['history']=$service->reputationHistory($data['leagues'],$data['cycles'],(int)($data['cycle']['id']??0));
            }
            if (!$public && in_array($section,['my-rfi','observatory'],true)) {
                $data['indexWatch']=array_intersect_key(RfiPersonal::entries($db,(int)$website->getUser()->id),['club'=>true,'league'=>true]);
                foreach ($data['indexWatch'] as $kind=>&$entries) foreach ($entries as &$entry) {
                    $entry['entity']=RfiPersonal::entity($db,$kind,(int)($entry['id']??0));
                }
                unset($entries,$entry);
            }
        } catch (mysqli_sql_exception | RuntimeException $error) {
            error_log('Royal Football Index: '.$error->getMessage());
            $data=[];
        }
        $cycle=(int)($data['cycle']['id']??0);
        $url=static fn($tab,$params=[])=>$internal($route,$params+['section'=>$tab]+($cycle?['cycle'=>$cycle]:[]));
        ob_start();
        try {
            require BASE_FOLDER.'/content/royal-football-index.php';
            return ob_get_clean();
        } catch (Throwable $error) {
            ob_end_clean();
            throw $error;
        }
    }

    private function publicEnabled(): bool {
        if (!$this->site->ready()) return true;
        $row = $this->site->rows("SELECT content FROM public_site_settings WHERE section='football-world'")[0] ?? null;
        return !$row || !empty(json_decode($row['content'],true)['enabled']);
    }

    public function compact(): array {
        $data = $this->build('live',[],0);
        return ['season'=>$data['cycle']['name'] ?? '',
            'events'=>array_map(static fn($event)=>array_intersect_key($event,['title'=>true,'label'=>true,'time'=>true]),
                array_slice($data['events'],0,5)),
            'leagues'=>array_values(array_map(static fn($league)=>array_intersect_key($league,['league_name'=>true,'score'=>true,'delta'=>true]),
                array_slice($data['ranking'],0,5,true))),
            'nations'=>array_values(array_map(static fn($nation)=>array_intersect_key($nation,['code'=>true,'name'=>true,'score'=>true]),
                array_slice($data['nations'],0,5,true))),
        ];
    }

    public static function param(array $request, string $key): string {
        return is_scalar($request[$key] ?? null) ? mb_substr(trim((string)$request[$key]),0,100) : '';
    }

    public static function country(array $league): string {
        foreach ([$league['country_code'] ?? '',$league['land'] ?? ''] as $value) {
            if ($code = LeagueReputationService::countryCode($value)) return $code;
            $value = strtoupper(trim((string)$value));
            if (preg_match('/^[A-Z]{2}(?:-[A-Z]{3})?$/D',$value)) return $value;
        }
        return mb_strtolower(trim((string)($league['land'] ?? '')));
    }

    private function build(string $section, array $request, int $cycleId): array {
        $leagues = array_column($this->site->leagues(false),null,'id');
        $cycles = $this->world->seasons();
        if (!$cycleId && $section==='history') {
            foreach ($cycles as $candidate) {
                if (in_array($candidate['status'],['completed','finished'],true)) {
                    $cycleId=(int)$candidate['id'];
                    break;
                }
            }
        }
        $cycle = $cycles[$cycleId] ?? reset($cycles) ?: [];
        $id = (int)($cycle['id'] ?? 0);
        $snapshot = FootballWorldArchive::load($this->db,$id);
        $archive = $snapshot || ($cycle && in_array($cycle['status'],['completed','finished'],true));
        $clubs = array_column($snapshot?FootballWorldArchive::clubs($this->db,$id):$this->world->directory($leagues,[],true),null,'team_id');
        if ($snapshot) {
            $archivedClubCounts = array_count_values(array_column($clubs,'league_id'));
            $archivedLeagues = array_column($clubs,null,'league_id');
            foreach ($leagues as $leagueId=>&$league) {
                $league['clubs'] = $archivedClubCounts[$leagueId] ?? 0;
                if (isset($archivedLeagues[$leagueId])) {
                    $league['name'] = $archivedLeagues[$leagueId]['league_name'];
                    $league['country_code'] = $archivedLeagues[$leagueId]['country_code'];
                }
            }
            unset($league);
            $leagues = array_intersect_key($leagues,$archivedClubCounts);
        }
        $ranking = $this->ranking($leagues,$archive ? $id : 0);
        $previous = [];
        $lastPublished = max(array_column($ranking,'cycle_id') ?: [0]);
        if ($lastPublished) {
            $changes = $this->site->rows('SELECT league_id,cycle_id,previous_score FROM (
                SELECT league_id,cycle_id,LAG(score) OVER (PARTITION BY league_id ORDER BY cycle_id) AS previous_score
                FROM rmd_league_reputation_snapshot WHERE cycle_id<='.(int)$lastPublished.') W WHERE previous_score IS NOT NULL');
            foreach ($changes as $change) $previous[$change['league_id']][$change['cycle_id']] = (float)$change['previous_score'];
        }
        foreach ($ranking as $leagueId=>&$row) {
            $before = $previous[$leagueId][$row['cycle_id']] ?? null;
            $row['delta'] = $before === null ? null : (float)$row['score']-$before;
        }
        unset($row);
        $nations = $this->nations($leagues,$clubs,$ranking);
        $country = self::param($request,'nation');
        if (!isset($nations[$country])) $country = '';
        $leagueId = max(0,(int)self::param($request,'liga'));
        $clubId = max(0,(int)self::param($request,'club'));
        $intl = $this->site->tableExists('federation_competition') ? $this->site->competitions() : [];
        $cups = $this->cups($id,$leagues,$clubs,$intl);
        $data = compact('leagues','cycles','cycle','archive','snapshot','clubs','ranking','nations','country','leagueId','clubId','cups');
        $archiveTransfers = null;
        if (($section==='nations' && $country) || ($section==='competitions' && $leagueId)) {
            $data['history'] = $this->reputationHistory($leagues,$cycles,$id);
        }
        if ($section==='competitions') {
            $data['registeredCompetitions']=$intl;
            if ($leagueId && isset($leagues[$leagueId])) {
                $data['leagueFixtures']=$this->world->fixturePage($id,$leagueId,'',false,1)['rows'];
                $data['leaguePlayed']=[];
                foreach ($this->world->standingsFixtures($id,$leagueId,'') as $match) {
                    if ((int)$match['berechnet']!==1) continue;
                    foreach (['home','guest'] as $side) {
                        $team=(int)$match[$side.'_id'];
                        $win=$side==='home'?(int)$match['home_tore']<=>(int)$match['gast_tore']:(int)$match['gast_tore']<=>(int)$match['home_tore'];
                        $stats=&$data['leaguePlayed'][$team];
                        $stats??=['played'=>0,'wins'=>0,'draws'=>0,'losses'=>0];
                        $stats['played']++;
                        $stats[$win>0?'wins':($win<0?'losses':'draws')]++;
                        unset($stats);
                    }
                }
                $data['leagueTitles']=FootballWorldArchive::leagueTitleRecords($this->db,0,$leagueId);
                $data['leagueTopPlayers']=$archive?[]:array_slice($this->players(['clubs'=>array_filter($clubs,static fn($c)=>(int)$c['league_id']===$leagueId),'country'=>''],false,'',true),0,10);
            }
        }
        if (in_array($section,['overview','live','history','records','heritage'],true)) {
            $data['titles'] = $this->titles($id,$leagues,$clubs);
            $data['awards'] = $this->awards($id);
        }
        if (in_array($section,['overview','markets','live','records','history'],true)) {
            if ($snapshot) {
                $archiveTransfers = FootballWorldArchive::transferRows($this->db,$id,$this->public);
                $data['transferFlows'] = $this->archiveTransfers($archiveTransfers);
                if ($country) $archiveTransfers = array_values(array_filter($archiveTransfers,
                    static fn($transfer)=>in_array($country,[$transfer['origin'],$transfer['destination']],true)));
                $leaders = $archiveTransfers;
                if (!$this->public) usort($leaders,static fn($a,$b)=>$b['amount']<=>$a['amount'] ?: $b['datum']<=>$a['datum'] ?: $b['id']<=>$a['id']);
                $data['transferLeaders'] = array_slice($leaders,0,20);
            } else {
                $data['transferFlows'] = $this->transferFlows($cycle,$clubs,$leagues);
                $data['transferLeaders'] = $this->transferList($cycle,$clubs,$leagues,$country,true);
            }
        }
        if (in_array($section,['overview','live','history'],true)) {
            $data['events'] = $this->events($data,$archiveTransfers!==null
                ? array_slice($archiveTransfers,0,20) : $this->transferList($cycle,$clubs,$leagues,$country,false));
        }
        if ($section==='heritage') $data['heritage'] = FootballWorldFeatures::heritage($this->db,$this->site,$leagues,$cycleId);
        if (in_array($section,['overview','live'],true)) {
            $data['schedule'] = $archive ? [] : $this->world->footballWorldSchedule($id);
        }
        if ($section==='rankings' && self::param($request,'mode')==='managers') {
            $data['managerIndex'] = $this->managerIndex($archive);
        }
        if ($section==='observatory' || ($section==='rankings' && in_array(self::param($request,'mode'),['','power'],true))) {
            $cutoff = (int)($snapshot['cutoff_at'] ?? ($archive ? ($cycle['completed_at'] ?? 0) : getNowAsTimestamp()));
            $needMatches = (!$archive || $snapshot) && (!isset($snapshot['results']['club_power']) || $section==='observatory');
            $clubMatches = $needMatches ? FootballWorldAnalytics::matches($this->db,$id,$clubs,$cutoff,$section==='observatory') : [];
            $data['power'] = FootballWorldAnalytics::withArchive($clubs,$clubMatches,$snapshot);
            $previous = array_filter($cycles,static fn($candidate)=> (int)$candidate['start_date']<(int)($cycle['start_date'] ?? 0)
                && in_array($candidate['status'],['completed','finished'],true));
            usort($previous,static fn($a,$b)=>$b['start_date']<=>$a['start_date'] ?: $b['id']<=>$a['id']);
            $previousCycle = $previous[0] ?? null;
            $previousSnapshot = $previousCycle ? FootballWorldArchive::load($this->db,(int)$previousCycle['id']) : null;
            if (isset($previousSnapshot['results']['club_power'])) {
                foreach ($previousSnapshot['results']['club_power'] as $position=>$rating) {
                    $data['previousPower'][(int)$rating['team_id']] = ['rank'=>$position+1,'score'=>$rating['score']];
                }
                $data['previousPowerName'] = $previousCycle['name'];
            }
            if ($section==='observatory') {
                $data['observatory'] = FootballWorldFeatures::observatory($this->db,$this->site,$leagues,$this->public);
                $data['tactics'] = FootballWorldAnalytics::tactics($clubMatches);
                $data['talentAnalysis'] = FootballWorldAnalytics::talent($this->db,$this->site,$cycle,$cutoff,$archive && !$snapshot ? [] : $clubs);
                if ($previousSnapshot) {
                    $previousClubs = array_column(FootballWorldArchive::clubs($this->db,(int)$previousCycle['id']),null,'team_id');
                    $previousCutoff = (int)$previousSnapshot['cutoff_at'];
                    $data['previousTactics'] = FootballWorldAnalytics::tactics(FootballWorldAnalytics::matches($this->db,
                        (int)$previousCycle['id'],$previousClubs,$previousCutoff,true));
                    $data['previousTalent'] = FootballWorldAnalytics::talent($this->db,$this->site,$previousCycle,$previousCutoff,$previousClubs);
                    $data['previousAnalysisName'] = $previousCycle['name'];
                }
            }
        }
        if (!$this->public && in_array($section,['records','observatory'],true)
            && class_exists('DatabaseMigrationService') && DatabaseMigrationService::isMigrationApplied($this->db,'202612100006')) {
            require_once __DIR__.'/YouthInternationalCompetition.class.php';
            $youthSeason=(int)(RmdSpotlightService::query($this->db,"SELECT MAX(A.season_id) AS season FROM youth_international_roster A
                JOIN saison S ON S.id=A.season_id WHERE S.season_cycle_id=?",[$id])[0]['season']??0);
            if ($youthSeason) $data['youthInternational']=YouthInternationalCompetition::overview($this->db,$youthSeason);
        }
        if ($section === 'records') {
            $allTime = self::param($request,'mode')==='all-time';
            $recordLeagues = $country ? array_filter($leagues,static fn($league)=>self::country($league)===$country) : $leagues;
            if (!$this->public && !$country && self::param($request,'kind')==='') {
                $data['titleRecords']=FootballWorldArchive::leagueTitleRecords($this->db,$allTime?0:$id,$leagueId);
                $titleClubs=[];
                foreach (array_unique(array_column($data['titleRecords'],'latest_cycle')) as $recordCycle) {
                    $titleClubs[$recordCycle]=array_column(FootballWorldArchive::clubs($this->db,(int)$recordCycle),null,'team_id');
                }
                $data['titleClubs']=$titleClubs;
            }
            $data['playerRecords'] = FootballWorldFeatures::records($this->site,$recordLeagues,$allTime?0:$id,
                self::param($request,'kind'),$leagueId);
            if (self::param($request,'kind')==='attendance') {
                $recordClub=max(0,(int)self::param($request,'club'));
                $recordLeague=max(0,(int)self::param($request,'liga'));
                if ($this->administrator) {
                    $recordLeagues=array_column($this->site->rows("SELECT id,name,land FROM liga
                        WHERE is_reserve=0 AND visibility_mode IN ('active','background') ORDER BY land,league_level,name"),null,'id');
                    if ($country) $recordLeagues=array_filter($recordLeagues,static fn($l)=>self::country($l)===$country);
                }
                $data['attendanceLeagues']=array_column($recordLeagues,'name','id');
                $ids=$recordLeague?array_keys(array_intersect_key($recordLeagues,[$recordLeague=>true])):array_keys($recordLeagues);
                $data['attendanceRecords']=StadiumEconomyService::records($this->db,$ids,$allTime?0:$id,$recordClub);
                $data['attendanceClub']=$recordClub;
                $data['attendanceLeague']=$recordLeague;
                if ($this->administrator && $ids) {
                    $sqlIds=implode(',',array_map('intval',$ids));
                    $data['attendanceClubs']=array_column($this->site->rows("SELECT id,name FROM verein
                        WHERE liga_id IN ($sqlIds) AND nationalteam<>'1' AND is_reserve=0 ORDER BY name"),'name','id');
                }
            }
            if ($snapshot && !$allTime) {
                $records = FootballWorldArchive::visibleMatches($snapshot['results']['records'],$leagues);
                usort($records,static fn($a,$b)=>$b['goals']<=>$a['goals'] ?: [$a['datum'],$a['id']]<=>[$b['datum'],$b['id']]);
                $data['matchRecord'] = $records[0] ?? null;
            } else {
                $data['matchRecord'] = $this->world->footballWorldMatchRecord($allTime ? 0 : $id);
            }
            if ($allTime && !$this->public) {
                $data['transferLeaders'] = $this->transferList(['start_date'=>1,'status'=>'active'],$clubs,$leagues,'',true);
            }
        }
        if ($section === 'history' && $archive) {
            $data['leagueMoves'] = FootballWorldArchive::leagueMoves($this->db,$id);
            if (!$this->public && $snapshot) $data['editorialHistory']=RfiHistoryEditor::forArchive($this->db,$id);
            $data['seasonLeaders'] = FootballWorldFeatures::records($this->site,$leagues,$id);
            $data['completedMatches'] = $snapshot?FootballWorldArchive::publicMatchCount($snapshot,$leagues):$this->world->completed($id);
            $data['cupWinners'] = $this->cupWinners($id,$clubs);
            if ($snapshot) {
                foreach (FootballWorldArchive::visibleMatches($snapshot['results']['cup_finals'],$leagues) as $final) {
                    $data['cupWinners'][$final['pokalname']] = $clubs[$final['winner']]['team_name'];
                }
                $data['broadcast'] = FootballWorldBroadcast::references($this->db,$id);
            }
            $compare = $cycles[(int)self::param($request,'compare')] ?? null;
            if ($compare && (int)$compare['id']!==$id && in_array($compare['status'],['completed','finished'],true)) {
                $other = (int)$compare['id'];
                $otherSnapshot = FootballWorldArchive::load($this->db,$other);
                $otherClubs = $otherSnapshot ? FootballWorldArchive::clubs($this->db,$other) : [];
                $visibleLeagues = array_column($this->site->leagues(false),null,'id');
                $data['comparison'] = ['name'=>$compare['name'],
                    'matches'=>$otherSnapshot?FootballWorldArchive::publicMatchCount($otherSnapshot,$visibleLeagues):$this->world->completed($other),
                    'ratings'=>count($this->ranking($visibleLeagues,$other)),
                    'market_value'=>$otherSnapshot?array_sum(array_column($otherClubs,'squad_marketvalue')):null,
                    'clubs'=>$otherSnapshot?count($otherClubs):null,
                    'transfers'=>$otherSnapshot?count(FootballWorldArchive::transferRows($this->db,$other,true))
                        :array_sum(array_column($this->transferFlows($compare,$clubs,$visibleLeagues),'transfers'))];
            }
        }
        if (in_array($section,['rankings','clubs'],true)) $data['clubPoints'] = $this->clubPoints($clubs);
        if ($section==='clubs' && $clubId) {
            $data['leagueMoves'] = FootballWorldArchive::leagueMoves($this->db,$id,$clubId);
            if (isset($clubs[$clubId])) {
                if (!$archive) {
                    $data['clubStadium']=ClubCenterService::stadium($this->db,$clubId);
                    $data['clubInfo']=ClubCenterService::getTeam($this->db,$clubId);
                    $data['clubReserve']=ClubCenterService::reserve($this->db,$clubId);
                    if ($data['clubReserve'] && LeagueVisibilityService::getClubMode($this->db,(int)$data['clubReserve']['id'])===LeagueVisibilityService::MODE_DISABLED) $data['clubReserve']=null;
                    $squad=self::param($request,'squad');
                    if ($squad==='reserve' && $data['clubReserve']) {
                        $data['clubRoster']=ClubCenterService::roster($this->db,(int)$data['clubReserve']['id'],false,'reserve');
                    } elseif ($squad==='youth') {
                        $data['clubRoster']=ClubCenterService::roster($this->db,$clubId,true,'youth');
                    } else {
                        $data['clubRoster']=ClubCenterService::roster($this->db,$clubId,false,'pro');
                    }
                }
                if (self::param($request,'profile')==='managers' && $this->site->tableExists('user_career')) {
                    $data['clubManagerHistory']=RmdSpotlightService::query($this->db,"SELECT DISTINCT U.id,U.nick,U.picture FROM user_career UC JOIN user U ON U.id=UC.user_id AND U.status=1 WHERE UC.team_id=? AND UC.is_nationalteam=0 AND UC.source<>'bootstrap' ORDER BY U.nick,U.id",[$clubId]);
                    if (ClubHistoryService::ready($this->db)) {
                        $eventManagers=RmdSpotlightService::query($this->db,"SELECT DISTINCT U.id,U.nick,U.picture FROM club_manager_eras E JOIN user U ON U.id=E.manager_id AND U.status=1 WHERE E.club_id=?",[$clubId]);
                        $data['clubManagerHistory']=array_values(array_column(array_merge($data['clubManagerHistory'],$eventManagers),null,'id'));
                    }
                    foreach ($data['clubManagerHistory'] as &$historyManager) {
                        $historyManager['club_id']=$clubId;
                        $historyManager['career']=$this->managerCareer($historyManager);
                    }
                    unset($historyManager);
                }
                if ($this->site->tableExists('spiel')) {
                    $seasonMatchId=(int)($this->site->rows('SELECT MIN(id) AS id FROM saison WHERE season_cycle_id='.(int)$id)[0]['id']??0);
                    $matchFilters=['season'=>$seasonMatchId,'official'=>true];
                    $data['clubMatches']=ClubCenterService::matchList($this->db,$clubId,false,true,$matchFilters,10);
                    $data['clubNext']=ClubCenterService::matchList($this->db,$clubId,false,false,$matchFilters+['upcoming'=>true],10);
                }
            }
            if ($snapshot) {
                $data['archivedSquad'] = FootballWorldArchive::playerHistory($this->db,$id,$clubId,0);
            } elseif (!$archive && isset($clubs[$clubId])) {
                $data['currentSquad'] = $this->players(['clubs'=>[$clubs[$clubId]],'country'=>''],false,'',true);
            }
            $data['clubHistory'] = FootballWorldArchive::ready($this->db)?RmdSpotlightService::query($this->db,
                "SELECT A.cycle_id,A.league_name,A.table_rank,A.points,A.market_value
                FROM rmd_world_club_snapshot A JOIN rmd_world_season_snapshot W ON W.cycle_id=A.cycle_id
                JOIN liga L ON L.id=A.league_id WHERE A.club_id=? AND ".LeagueVisibilityService::publicLeagueWhere('L')
                .' ORDER BY A.cycle_id DESC LIMIT 20',[$clubId]):[];
            $data['clubTitles']=RmdSpotlightService::query($this->db,"SELECT C.name season,L.name league_name
                FROM saison S JOIN season_cycle C ON C.id=S.season_cycle_id AND C.status IN ('completed','finished')
                JOIN liga L ON L.id=S.liga_id WHERE S.platz_1_id=? AND S.beendet='1' AND ".LeagueVisibilityService::publicLeagueWhere('L')
                .' ORDER BY C.start_date DESC',[$clubId]);
        }
        if ($section==='rankings' || ($section==='nations' && isset($nations[$country]))) {
            $data['players'] = $archive ? [] : $this->players($data,self::param($request,'mode')==='talents',self::param($request,'q'),self::param($request,'mode')==='market-values');
        }
        if ($section==='players') {
            $player = max(0,(int)self::param($request,'player'));
            $data['players']=$archive?[]:$this->players($data,self::param($request,'mode')==='talents',self::param($request,'q'),self::param($request,'sort')==='market',self::param($request,'position'),(int)self::param($request,'age'),$request);
            $data['playerNations']=$this->site->rows("SELECT DISTINCT nation FROM spieler WHERE status=1 AND nation IS NOT NULL AND nation<>'' ORDER BY nation");
            $data['playerHistory']= $player?FootballWorldArchive::playerHistory($this->db,0,0,$player):[];
        }
        if ($section==='managers') {
            $managerId=max(0,(int)self::param($request,'manager'));
            $data['managerList']=$this->managers(self::param($request,'q'),$request,$managerId);
            foreach ($data['managerList'] as &$manager) {
                $manager['career']=$this->managerCareer($manager);
                if ($managerId) $manager['career']+=$this->managerExtras($managerId);
            }
            unset($manager);
            $data['managerHistory']=$managerId?FootballWorldArchive::managerSeasons($this->db,$managerId):[];
        }
        $data['latestReview'] = 0;
        foreach ($cycles as $item) {
            if (in_array($item['status'],['completed','finished'],true)) {
                $data['latestReview'] = (int)$item['id'];
                break;
            }
        }
        if ($section==='overview') {
            $data['news'] = $this->news($cycle);
            $data['milestones'] = FootballWorldFeatures::milestones($this->db,$this->site,$leagues,$id,3);
            $data['focusPlayers'] = $archive ? [] : array_slice($this->players($data,false,'',true),0,5);
            $data['recentTransfers'] = $archive?array_slice($archiveTransfers??[],0,5):array_slice($this->transferList($cycle,$clubs,$leagues,$country,false),0,5);
            $data['seasonLeaders'] = FootballWorldFeatures::records($this->site,$leagues,$id);
            $data['power'] = $archive && !$snapshot ? [] : FootballWorldAnalytics::withArchive($clubs,
                isset($snapshot['results']['club_power']) ? [] :
                    FootballWorldAnalytics::matches($this->db,$id,$clubs,(int)($snapshot['cutoff_at'] ?? getNowAsTimestamp()),false),$snapshot);
            $data['managers'] = $snapshot ? array_sum(array_column($clubs,'manager_assigned')) : $this->activeManagers($clubs);
        }
        $data['lastUpdate'] = max([0,(int)($snapshot['captured_at'] ?? 0),
            ...array_map('intval',array_column($data['events'] ?? [],'time')),
            ...array_map('intval',array_column($data['news'] ?? [],'publish_at')),
            ...array_map('intval',array_column($data['milestones'] ?? [],'event_date')),
            ...array_map('intval',array_column($ranking,'created_at')),
        ]);
        return $data;
    }

    private function ranking(array $leagues, int $cycleId): array {
        return array_intersect_key(array_column(LeagueReputationService::ranking($this->db,$cycleId),null,'league_id'),$leagues);
    }

    private function nations(array $leagues, array $clubs, array $ranking): array {
        $nations = [];
        $profiles = require BASE_FOLDER.'/content/rmd-league-reputation-seeds.php';
        foreach ($leagues as $league) {
            $code = self::country($league);
            if ($code === '') continue;
            $name = $profiles[$code][0] ?? (class_exists('Locale') && preg_match('/^[A-Z]{2}$/D',$code)
                ? (Locale::getDisplayRegion('und_'.$code,'de') ?: $league['land']) : $league['land']);
            $nations[$code] ??= ['code'=>$code,'name'=>$name,'leagues'=>[],'clubs'=>0,'players'=>0,'value'=>0,'capacity'=>0,'scores'=>[],'deltas'=>[],'factors'=>[]];
            $nation = &$nations[$code];
            $nation['leagues'][] = $league['id'];
            if (isset($ranking[$league['id']])) {
                $row = $ranking[$league['id']];
                $tier = max(1,(int)$league['league_level']);
                $nation['scores'][$tier][] = (float)$row['score'];
                $nation['deltas'][$tier][] = $row['delta'] ?? null;
                foreach ($row['factors'] as $i=>$factor) $nation['factors'][$i][$tier][] = (float)$factor;
            }
            unset($nation);
        }
        foreach ($clubs as $club) {
            $code = self::country($leagues[$club['league_id']]);
            if (!isset($nations[$code])) continue;
            $nations[$code]['clubs']++;
            $nations[$code]['players'] += (int)$club['squad_players'];
            $nations[$code]['value'] += (int)$club['squad_marketvalue'];
            $nations[$code]['capacity'] += (int)$club['capacity'];
        }
        foreach ($nations as &$nation) {
            $nation['score'] = self::tierWeightedAverage($nation['scores']);
            $deltas = array_merge([], ...array_values($nation['deltas']));
            $nation['delta'] = in_array(null,$deltas,true) ? null : self::tierWeightedAverage($nation['deltas']);
            $nation['factors'] = array_map([self::class,'tierWeightedAverage'],$nation['factors']);
        }
        unset($nation);
        uasort($nations,static fn($a,$b)=>($b['score'] ?? -1)<=>($a['score'] ?? -1) ?: strcmp($a['name'],$b['name']));
        return $nations;
    }

    private static function tierWeightedAverage(array $tiers): ?float {
        $score = 0.0;
        $totalWeight = 0.0;
        foreach ($tiers as $tier=>$values) {
            $weight = 1 / ($tier * $tier);
            $score += $weight * array_sum($values) / count($values);
            $totalWeight += $weight;
        }
        return $totalWeight ? $score / $totalWeight : null;
    }

    private function reputationHistory(array $leagues, array $cycles, int $until): array {
        if (!$until || !$this->site->tableExists('rmd_league_reputation_snapshot')) return [];
        $rows = $this->site->rows('SELECT cycle_id,league_id,score FROM rmd_league_reputation_snapshot WHERE cycle_id<='.$until.' ORDER BY cycle_id');
        $history = ['league'=>[],'nation'=>[]];
        foreach ($rows as $row) {
            $league = $leagues[$row['league_id']] ?? null;
            if (!$league || !isset($cycles[$row['cycle_id']])) continue;
            $history['league'][$row['league_id']][$row['cycle_id']] = (float)$row['score'];
            $history['nation'][self::country($league)][$row['cycle_id']][max(1,(int)$league['league_level'])][] = (float)$row['score'];
        }
        foreach ($history['nation'] as &$series) $series = array_map([self::class,'tierWeightedAverage'],$series);
        unset($series);
        return $history;
    }

    private function cups(int $id, array $leagues, array $clubs, array $intl): array {
        if (!$id || !$clubs || !$leagues) return [];
        $rows = $this->world->footballWorldCups($id);
        $registered = array_column($intl,null,'name');
        foreach ($rows as &$row) {
            $row['type'] = isset($registered[$row['name']]) ? 'International' : 'Pokal';
            $row['id'] = $registered[$row['name']]['id'] ?? null;
            $codes = array_map(static fn($country)=>self::country(['land'=>$country]),explode('|',$row['home_countries'].'|'.$row['away_countries']));
            $row['countries'] = array_values(array_unique($codes));
        }
        unset($row);
        return $rows;
    }

    private function titles(int $id, array $leagues, array $clubs): array {
        if (!$id) return [];
        $rows = $this->site->rows("SELECT liga_id,platz_1_id FROM saison
            WHERE beendet='1' AND season_cycle_id=".$id.' ORDER BY liga_id, id');
        $titles = [];
        foreach ($rows as $row) {
            $league = $leagues[$row['liga_id']] ?? null;
            $winner = $clubs[$row['platz_1_id']] ?? null;
            if ($league && $winner) $titles[$league['id']] = ['league'=>$league,'club'=>$winner];
        }
        return array_values($titles);
    }

    private function cupWinners(int $id, array $clubs): array {
        $winners = [];
        foreach ($this->world->footballWorldCupFinals($id) as $row) {
            if (isset($clubs[$row['winner_team_id']])) $winners[$row['name']] = $clubs[$row['winner_team_id']]['team_name'];
        }
        if ($this->site->tableExists('international_competition_archive')) {
            $rows = $this->site->rows('SELECT A.competition_name,A.winner_team_id FROM international_competition_archive A
                JOIN saison S ON S.id=A.season_id WHERE S.season_cycle_id='.$id);
            foreach ($rows as $row) {
                if (isset($clubs[$row['winner_team_id']])) $winners[$row['competition_name']] = $clubs[$row['winner_team_id']]['team_name'];
            }
        }
        return $winners;
    }

    private function archiveTransfers(array $transfers): array {
        $flows = [];
        foreach ($transfers as $transfer) {
            $from = $transfer['origin']; $to = $transfer['destination'];
            $key = $from.'|'.$to;
            $flows[$key] ??= ['from'=>$from,'to'=>$to,'transfers'=>0,'amount'=>0];
            $flows[$key]['transfers']++;
            $flows[$key]['amount'] += (int)$transfer['amount'];
        }
        uasort($flows,static fn($a,$b)=>$b['amount']<=>$a['amount'] ?: $b['transfers']<=>$a['transfers']);
        return $flows;
    }

    private function transferSource(array $cycle, array $clubs, bool $includePlayer = false): string {
        if (!$clubs || !$this->site->tableExists('transfer') || !isset($cycle['start_date']) || !(int)$cycle['start_date']) return '';
        $ids = implode(',',array_map('intval',array_keys($clubs)));
        $end = (int)getNowAsTimestamp();
        if (in_array($cycle['status'],['completed','finished'],true)) {
            $end = (int)($cycle['completed_at'] ?: $cycle['end_date']);
            if (!$end) return '';
        }
        $reverse = $this->site->rows("SHOW COLUMNS FROM transfer LIKE 'reversed_at'");
        $visibility = $this->site->rows("SHOW COLUMNS FROM liga LIKE 'public_transfer_access'");
        $loan = $this->site->rows("SHOW COLUMNS FROM transfer LIKE 'directtransfer_is_loan'");
        $player = $includePlayer ? ' JOIN spieler P ON P.id=T.spieler_id ' : '';
        return " FROM transfer T JOIN verein S ON S.id=T.seller_club_id JOIN verein B ON B.id=T.buyer_club_id
            JOIN liga SL ON SL.id=S.liga_id JOIN liga BL ON BL.id=B.liga_id $player
            WHERE S.id IN ($ids) AND B.id IN ($ids) AND S.id<>B.id
            AND (S.parent_club_id IS NULL OR S.parent_club_id<>B.id)
            AND (B.parent_club_id IS NULL OR B.parent_club_id<>S.id)
            AND COALESCE(T.transfer_youth_promotion,'')='' AND T.datum BETWEEN ".(int)$cycle['start_date'].' AND '.$end
            .($reverse?' AND COALESCE(T.reversed_at,0)=0':'').($visibility?' AND SL.public_transfer_access=1 AND BL.public_transfer_access=1':'')
            .($loan?" AND COALESCE(T.directtransfer_is_loan,0)=0":'');
    }

    private function transferFlows(array $cycle, array $clubs, array $leagues): array {
        if (!($source = $this->transferSource($cycle,$clubs))) return [];
        $amount = $this->public ? 'NULL' : 'SUM(GREATEST(0,COALESCE(T.directtransfer_amount,0)))';
        $rows = $this->site->rows("SELECT S.liga_id AS origin,B.liga_id AS destination,COUNT(*) AS transfers,
            $amount AS amount".$source.' GROUP BY S.liga_id,B.liga_id');
        $flows = [];
        foreach ($rows as $row) {
            $from = self::country($leagues[$row['origin']]);
            $to = self::country($leagues[$row['destination']]);
            $key = $from.'|'.$to;
            $flows[$key] ??= ['from'=>$from,'to'=>$to,'transfers'=>0,'amount'=>0];
            $flows[$key]['transfers'] += (int)$row['transfers'];
            $flows[$key]['amount'] += (int)$row['amount'];
        }
        uasort($flows,static fn($a,$b)=>$b['amount']<=>$a['amount'] ?: $b['transfers']<=>$a['transfers']);
        return $flows;
    }

    private function transferList(array $cycle, array $clubs, array $leagues, string $country, bool $expensive): array {
        if (!($source = $this->transferSource($cycle,$clubs,true))) return [];
        if ($country !== '') {
            $selected = array_filter($leagues,static fn($league)=>self::country($league)===$country);
            $ids = implode(',',array_map('intval',array_keys($selected)));
            if (!$ids) return [];
            $source .= " AND (S.liga_id IN ($ids) OR B.liga_id IN ($ids))";
        }
        $amount = $this->public ? 'NULL' : 'GREATEST(0,COALESCE(T.directtransfer_amount,0))';
        $playerId=$this->public?'NULL':'T.spieler_id';
        return $this->site->rows("SELECT T.id,T.datum,$amount AS amount,$playerId AS player_id,
            COALESCE(NULLIF(P.kunstname,''),TRIM(CONCAT_WS(' ',P.vorname,P.nachname))) AS player_name,
            S.name AS seller,B.name AS buyer".$source.' ORDER BY '.($expensive && !$this->public?'amount DESC,':'').'T.datum DESC,T.id DESC LIMIT 20');
    }

    private function clubPoints(array $clubs): array {
        if (!$this->site->tableExists('pro_club_world_ranking')) return [];
        return array_intersect_key(array_column($this->site->rows('SELECT club_id,points,rank_num,rank_num_prev
            FROM pro_club_world_ranking ORDER BY points DESC,goals_for-goals_against DESC,goals_for DESC,club_id'),null,'club_id'),$clubs);
    }

    private function players(array $data, bool $talent, string $search, bool $marketOnly=false, string $position='', int $ageLimit=21,array $filters=[]): array {
        $ids = [];
        foreach ($data['clubs'] as $club) {
            if ($data['country'] && self::country($data['leagues'][$club['league_id']])!==$data['country']) continue;
            if (!empty($filters['liga']) && (int)$filters['liga']!==(int)$club['league_id']) continue;
            if (!empty($filters['club']) && (int)$filters['club']!==(int)$club['team_id']) continue;
            $ids[] = (int)$club['team_id'];
        }
        if (!$ids) return [];
        $name = "COALESCE(NULLIF(P.kunstname,''),TRIM(CONCAT_WS(' ',P.vorname,P.nachname)))";
        $ageLimit=in_array($ageLimit,[17,19,21],true)?$ageLimit:21;
        $strength = $this->public ? 'NULL' : 'P.w_staerke';
        $extra='';$params=array_merge($search!==''?[$search]:[],$position!==''?[$position]:[]);
        if ($nationality=self::param($filters,'nationality')) {$extra.=' AND P.nation=?';$params[]=$nationality;}
        foreach (['age_min'=>['age','>='],'age_max'=>['age','<='],'value_min'=>['marktwert','>='],'value_max'=>['marktwert','<=']] as $key=>[$column,$op]) {
            $value=self::param($filters,$key);
            if ($value!=='' && ctype_digit($value)) {$extra.=" AND P.$column $op ?";$params[]=(int)$value;}
        }
        return RmdSpotlightService::query($this->db,"SELECT P.id,P.verein_id,P.nation,P.age,P.position_main,P.marktwert,P.picture,$strength AS w_staerke,$name AS name
            FROM spieler P WHERE P.status=1 AND P.team_type='first' AND P.verein_id IN (".implode(',',$ids).')'
            .($talent?' AND P.age>=15 AND P.age<'.$ageLimit:'').($search!==''?" AND LOCATE(?, $name)>0":'')
            .($position!==''?' AND P.position_main=?':'')
            .$extra.' ORDER BY '.($this->public || $marketOnly?'':'P.w_staerke DESC,').'P.marktwert DESC,P.id LIMIT 100',$params);
    }

    private function awards(int $id): array {
        if (!$id || !$this->site->tableExists('rmd_ceremony_award')) return [];
        $rows = RmdSpotlightService::query($this->db,"SELECT C.id,C.league_id,A.code,A.label,A.released_at,
            JSON_UNQUOTE(JSON_EXTRACT(A.results,'$.winner.name')) AS winner
            FROM rmd_ceremony C JOIN rmd_ceremony_award A ON A.ceremony_id=C.id
            LEFT JOIN liga L ON L.id=C.league_id
            WHERE C.cycle_id=? AND A.released_at BETWEEN 1 AND ?
            AND (C.league_id=0 OR (L.id IS NOT NULL AND COALESCE(L.is_reserve,0)=0 AND ".LeagueVisibilityService::publicLeagueWhere('L')."))
            AND JSON_TYPE(JSON_EXTRACT(A.results,'$.winner'))='OBJECT'
            ORDER BY A.released_at DESC,A.sort_order LIMIT 100",[$id,time()]);
        return array_values(array_filter($rows,static fn($row)=>trim((string)$row['winner'])!==''));
    }

    private function news(array $cycle): array {
        if (!$cycle) return [];
        $end = (int)($cycle['completed_at'] ?: time());
        return array_slice(array_values(array_filter($this->site->posts(false,'',false,10),
            static fn($story)=>(int)$story['publish_at'] >= (int)$cycle['start_date'] && (int)$story['publish_at'] <= $end)),0,3);
    }

    private function managerIndex(bool $archive): array {
        return !$archive && $this->site->tableExists(ManagerLegacyService::T_LEGACY)
            ? $this->site->rows('SELECT U.id,U.nick,U.picture,A.legacy_points,A.matches_total,A.titles_total
                FROM '.ManagerLegacyService::T_LEGACY.' A JOIN user U ON U.id=A.user_id AND U.status=1
                WHERE A.legacy_points>0 ORDER BY A.legacy_points DESC,A.wins_total DESC,U.nick,U.id LIMIT 100') : [];
    }

    private function playerProfile(int $id,$website,int $cycle): array {
        if (!$this->public && $website instanceof WebSoccer) return RfiPlayerComparison::players($this->db,$website,[$id],$cycle,true)[$id]??[];
        return RmdSpotlightService::query($this->db,"SELECT P.id,P.picture,P.nation,P.age,P.position_main,P.marktwert,
            COALESCE(NULLIF(P.kunstname,''),TRIM(CONCAT_WS(' ',P.vorname,P.nachname))) AS name,
            V.id AS verein_id,V.name AS club_name,V.bild AS crest,L.id AS league_id,L.name AS league_name,L.logo AS league_logo
            FROM spieler P LEFT JOIN verein V ON V.id=P.verein_id LEFT JOIN liga L ON L.id=V.liga_id
            WHERE P.id=? AND P.status=1 AND ".LeagueVisibilityService::publicPlayerLeagueWhere(),[$id])[0]??[];
    }

    private function playerTransfers(int $id): array {
        if (!$this->site->tableExists('transfer')) return [];
        $columns=array_column($this->site->rows('SHOW COLUMNS FROM transfer'),'Field');
        $loan=in_array('directtransfer_is_loan',$columns,true)?"COALESCE(T.directtransfer_is_loan,0)":"0";
        $amount=$this->public?'NULL':"CASE WHEN $loan=1 THEN T.directtransfer_loan_fee ELSE T.directtransfer_amount END";
        if (!in_array('directtransfer_loan_fee',$columns,true)) $amount=$this->public?'NULL':'T.directtransfer_amount';
        return RmdSpotlightService::query($this->db,"SELECT T.datum,S.id AS from_id,S.name AS from_name,S.bild AS from_logo,
            B.id AS to_id,B.name AS to_name,B.bild AS to_logo,$loan AS loan,$amount AS amount
            FROM transfer T JOIN verein S ON S.id=T.seller_club_id JOIN verein B ON B.id=T.buyer_club_id
            JOIN liga SL ON SL.id=S.liga_id JOIN liga BL ON BL.id=B.liga_id
            WHERE T.spieler_id=? AND T.datum>0 AND T.datum<=? AND S.id<>B.id
                AND SL.public_transfer_access=1 AND BL.public_transfer_access=1
                AND ".LeagueVisibilityService::publicLeagueWhere('SL').' AND '.LeagueVisibilityService::publicLeagueWhere('BL')
                .(in_array('reversed_at',$columns,true)?' AND COALESCE(T.reversed_at,0)=0':'')
                .' ORDER BY T.datum DESC,T.id DESC LIMIT 100',[$id,(int)getNowAsTimestamp()]);
    }

    private function managers(string $search,array $request=[],int $managerId=0): array {
        $args=[];
        $where="U.status=1 AND U.id>0 AND U.nick<>''";
        if ($managerId) { $where.=' AND U.id=?'; $args[]=$managerId; }
        if ($this->public) $where.=' AND U.id IN (SELECT id FROM user WHERE '.$this->site->publicManagerWhere().')';
        if ($search!=='' && !$managerId) { $where.=' AND LOCATE(?,U.nick)>0'; $args[]=$search; }
        foreach (['manager_nation'=>'L.land','manager_league'=>'L.id','manager_club'=>'V.id'] as $key=>$column) {
            $value=self::param($request,$key);
            if ($value!=='' && !$managerId) { $where.=" AND $column=?"; $args[]=$value; }
        }
        $status=self::param($request,'manager_status');
        if (!$managerId && $status==='active') $where.=' AND V.id IS NOT NULL';
        if (!$managerId && in_array($status,['free','former'],true)) $where.=' AND V.id IS NULL';
        if (!$managerId && !$request && $search==='') $where.=' AND V.id IS NOT NULL';
        $careerTable=$this->site->tableExists('user_career');
        $eraTable=ClubHistoryService::ready($this->db);
        $careerCount=$careerTable?"(SELECT COUNT(*) FROM user_career UC JOIN verein CV ON CV.id=UC.team_id JOIN liga CL ON CL.id=CV.liga_id WHERE UC.user_id=U.id AND UC.is_nationalteam='0' AND UC.source<>'bootstrap' AND CV.is_reserve=0 AND ".LeagueVisibilityService::publicLeagueWhere('CL').')':'0';
        $eraCount=$eraTable?"(SELECT COUNT(*) FROM club_manager_eras E JOIN verein CV ON CV.id=E.club_id JOIN liga CL ON CL.id=CV.liga_id WHERE E.manager_id=U.id AND ".LeagueVisibilityService::publicLeagueWhere('CL')." AND EXISTS (SELECT 1 FROM club_history_events H WHERE H.club_id=E.club_id AND H.manager_id=E.manager_id AND H.event_unique_key=CONCAT('manager-joined:',E.manager_id,':',E.started_at)))":'0';
        $start=$careerTable?"(SELECT MAX(UC.date_from) FROM user_career UC WHERE UC.user_id=U.id AND UC.team_id=V.id AND UC.date_to IS NULL AND UC.source<>'bootstrap')":'NULL';
        if ($eraTable) $start="COALESCE((SELECT MAX(E.started_at) FROM club_manager_eras E WHERE E.manager_id=U.id AND E.club_id=V.id AND E.ended_at=0 AND EXISTS (SELECT 1 FROM club_history_events H WHERE H.club_id=E.club_id AND H.manager_id=E.manager_id AND H.event_unique_key=CONCAT('manager-joined:',E.manager_id,':',E.started_at))),$start)";
        $matchWhere="M.berechnet='1' AND M.spieltyp IN ('Ligaspiel','Pokalspiel') AND H.nationalteam='0' AND G.nationalteam='0' AND H.is_reserve=0 AND G.is_reserve=0 AND ".LeagueVisibilityService::publicLeagueWhere('HL').' AND '.LeagueVisibilityService::publicLeagueWhere('GL');
        $matchFrom=" FROM spiel M JOIN verein H ON H.id=M.home_verein JOIN verein G ON G.id=M.gast_verein JOIN liga HL ON HL.id=H.liga_id JOIN liga GL ON GL.id=G.liga_id WHERE $matchWhere AND (M.home_user_id=U.id OR M.gast_user_id=U.id)";
        $games="(SELECT COUNT(*) $matchFrom)";
        $wins="(SELECT COUNT(*) $matchFrom AND ((M.home_user_id=U.id AND M.home_tore>M.gast_tore) OR (M.home_user_id<>U.id AND M.gast_user_id=U.id AND M.gast_tore>M.home_tore)))";
        $titleCount=$this->site->tableExists('achievement')?"(SELECT COUNT(*) FROM achievement A JOIN verein CV ON CV.id=A.team_id JOIN liga CL ON CL.id=CV.liga_id LEFT JOIN cup_round CR ON CR.id=A.cup_round_id WHERE A.user_id=U.id AND CV.nationalteam='0' AND CV.is_reserve=0 AND ((A.season_id IS NOT NULL AND A.rank=1) OR CR.finalround='1') AND ".LeagueVisibilityService::publicLeagueWhere('CL').')':'0';
        if (!$managerId) {
            if ($status==='former') $where.=" AND GREATEST($careerCount,$eraCount)>0";
            $former=(int)self::param($request,'manager_former');
            if ($former>0) {
                $conditions=[];
                if ($careerTable) $conditions[]="EXISTS (SELECT 1 FROM user_career UC WHERE UC.user_id=U.id AND UC.team_id=$former AND UC.date_to IS NOT NULL AND UC.source<>'bootstrap')";
                if ($eraTable) $conditions[]="EXISTS (SELECT 1 FROM club_manager_eras E WHERE E.manager_id=U.id AND E.club_id=$former AND E.ended_at>0 AND EXISTS (SELECT 1 FROM club_history_events H WHERE H.club_id=E.club_id AND H.manager_id=E.manager_id AND H.event_unique_key=CONCAT('manager-joined:',E.manager_id,':',E.started_at)))";
                $where.=' AND ('.($conditions?implode(' OR ',$conditions):'1=0').')';
            }
            foreach (['registered_from'=>'>=','registered_to'=>'<='] as $key=>$op) {
                $date=self::param($request,$key);
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date) && ($timestamp=strtotime($date))!==false) {
                    $where.=" AND U.datum_anmeldung $op ?";$args[]=$timestamp+($op==='<='?86399:0);
                }
            }
            $days=self::param($request,'manager_days');
            if ($days!=='' && ctype_digit($days)) {$where.=" AND $start>0 AND $start<=?";$args[]=max(0,getNowAsTimestamp()-min(100000,(int)$days)*86400);}
            $titles=self::param($request,'manager_titles');
            if ($titles!=='' && ctype_digit($titles)) {$where.=" AND $titleCount>=?";$args[]=(int)$titles;}
        }
        $sort=match(self::param($request,'manager_sort')) {
            'registered'=>'U.datum_anmeldung DESC,U.id','appointed'=>"$start DESC,U.nick,U.id",'duration'=>"($start IS NULL),$start ASC,U.nick,U.id",
            'stations'=>"GREATEST($careerCount,$eraCount) DESC,U.nick,U.id",'matches'=>"$games DESC,U.nick,U.id",'wins'=>"$wins DESC,U.nick,U.id",
            'winrate'=>"($wins/NULLIF($games,0)) DESC,U.nick,U.id",'titles'=>"$titleCount DESC,U.nick,U.id",default=>'U.nick,U.id',
        };
        $offset=$managerId?0:(max(1,min(100000,(int)self::param($request,'mpage')))-1)*25;
        return RmdSpotlightService::query($this->db,"SELECT U.id,U.nick,U.picture,U.datum_anmeldung,V.id AS club_id,V.name AS club_name,
            V.bild AS club_picture,L.id AS league_id,L.name AS league_name,L.logo AS league_logo,L.land AS nation
            FROM user U LEFT JOIN verein V ON V.id=(SELECT MIN(T.id) FROM verein T
                JOIN liga TL ON TL.id=T.liga_id WHERE T.status=1 AND T.nationalteam<>'1' AND T.is_reserve=0
                AND COALESCE(NULLIF(T.user_id_actual,0),T.user_id)=U.id AND ".LeagueVisibilityService::publicLeagueWhere('TL').")
            LEFT JOIN liga L ON L.id=V.liga_id WHERE $where ORDER BY $sort LIMIT 26 OFFSET $offset",$args);
    }

    private function managerCareer(array $manager): array {
        $id=(int)$manager['id'];
        $stations=[];
        if ($this->site->tableExists('user_career')) {
            $stations=RmdSpotlightService::query($this->db,"SELECT UC.id,UC.team_id AS club_id,UC.date_from,UC.date_to,UC.source,
                V.name AS club_name,V.bild AS club_picture,L.id AS league_id,L.name AS league_name,L.logo AS league_logo,L.land AS nation
                FROM user_career UC JOIN verein V ON V.id=UC.team_id JOIN liga L ON L.id=V.liga_id
                WHERE UC.user_id=? AND UC.is_nationalteam='0' AND V.is_reserve=0 AND UC.source<>'bootstrap'
                AND ".LeagueVisibilityService::publicLeagueWhere('L').' ORDER BY UC.date_from DESC,UC.id DESC',[$id]);
        }
        if (ClubHistoryService::ready($this->db)) {
            $eras=RmdSpotlightService::query($this->db,"SELECT CONCAT('era-',E.id) AS id,E.club_id,E.started_at AS date_from,NULLIF(E.ended_at,0) AS date_to,
                V.name AS club_name,V.bild AS club_picture,L.id AS league_id,L.name AS league_name,L.logo AS league_logo,L.land AS nation
                FROM club_manager_eras E JOIN verein V ON V.id=E.club_id JOIN liga L ON L.id=V.liga_id
                WHERE E.manager_id=? AND V.nationalteam='0' AND V.is_reserve=0 AND EXISTS (SELECT 1 FROM club_history_events H
                    WHERE H.club_id=E.club_id AND H.manager_id=E.manager_id AND H.event_unique_key=CONCAT('manager-joined:',E.manager_id,':',E.started_at))
                AND ".LeagueVisibilityService::publicLeagueWhere('L').' ORDER BY E.started_at DESC,E.id DESC',[$id]);
            // Prefer documented assignment events over the older profile synchronization dates.
            $eras=array_values(array_filter($eras,static fn($era)=>!array_filter($stations,static fn($station)=>($station['source']??'')==='manual' && (int)$station['club_id']===(int)$era['club_id'] && (!$station['date_to'] || $station['date_to']>$era['date_from']) && (!$era['date_to'] || $era['date_to']>$station['date_from']))));
            foreach ($eras as $era) {
                $stations=array_values(array_filter($stations,static fn($station)=>
                    (int)$station['club_id']!==(int)$era['club_id'] || ($station['date_to'] && $station['date_to']<=$era['date_from']) ||
                    ($era['date_to'] && $era['date_to']<=$station['date_from'])));
            }
            $stations=array_merge($stations,$eras);
        }
        if (!empty($manager['club_id']) && !empty($manager['club_name']) && !array_filter($stations,static fn($station)=>!$station['date_to'] && (int)$station['club_id']===(int)$manager['club_id'])) {
            $stations[]=['id'=>'current-'.$manager['club_id'],'club_id'=>$manager['club_id'],'club_name'=>$manager['club_name'],
                'club_picture'=>$manager['club_picture'],'league_id'=>$manager['league_id'],'league_name'=>$manager['league_name'],
                'league_logo'=>$manager['league_logo'],'nation'=>$manager['nation'],'date_from'=>null,'date_to'=>null];
        }
        usort($stations,static fn($a,$b)=>(!$b['date_to']<=>!$a['date_to']) ?: ($b['date_from']<=>$a['date_from']));
        $totals=['matches'=>0,'wins'=>0,'draws'=>0,'losses'=>0,'goals'=>0,'conceded'=>0,'titles'=>0];
        $matches=RmdSpotlightService::query($this->db,"SELECT M.id,M.datum,M.spieltyp,M.pokalname,M.liga_id,M.home_verein,M.gast_verein,M.home_tore,M.gast_tore,
            M.home_user_id,M.gast_user_id,H.name AS home_name,G.name AS away_name,H.bild AS home_picture,G.bild AS away_picture
            FROM spiel M JOIN verein H ON H.id=M.home_verein JOIN verein G ON G.id=M.gast_verein
            JOIN liga HL ON HL.id=H.liga_id JOIN liga GL ON GL.id=G.liga_id
            WHERE M.berechnet='1' AND M.spieltyp IN ('Ligaspiel','Pokalspiel') AND (M.home_user_id=? OR M.gast_user_id=?)
            AND H.nationalteam='0' AND G.nationalteam='0' AND H.is_reserve=0 AND G.is_reserve=0
            AND ".LeagueVisibilityService::publicLeagueWhere('HL').' AND '.LeagueVisibilityService::publicLeagueWhere('GL').' ORDER BY M.datum DESC,M.id DESC',[$id,$id]);
        $titles=$this->site->tableExists('achievement')?RmdSpotlightService::query($this->db,"SELECT A.id,A.team_id,A.date_recorded,V.name AS club_name,V.bild AS club_picture,
            COALESCE(C.name,L.name) AS competition FROM achievement A JOIN verein V ON V.id=A.team_id JOIN liga L ON L.id=V.liga_id
            LEFT JOIN cup_round CR ON CR.id=A.cup_round_id LEFT JOIN cup C ON C.id=CR.cup_id
            WHERE A.user_id=? AND V.nationalteam='0' AND V.is_reserve=0 AND ((A.season_id IS NOT NULL AND A.rank=1) OR CR.finalround='1')
            AND ".LeagueVisibilityService::publicLeagueWhere('L').' ORDER BY A.date_recorded DESC,A.id DESC',[$id]):[];
        foreach ($stations as &$station) $station['stats']=$totals;
        unset($station);
        foreach ($matches as &$match) {
            $home=(int)$match['home_user_id']===$id;
            $match['club_id']=(int)$match[$home?'home_verein':'gast_verein'];
            $match['goals']=(int)$match[$home?'home_tore':'gast_tore'];
            $match['conceded']=(int)$match[$home?'gast_tore':'home_tore'];
            $result=$match['goals']>$match['conceded']?'wins':($match['goals']===$match['conceded']?'draws':'losses');
            $totals['matches']++;$totals[$result]++;$totals['goals']+=$match['goals'];$totals['conceded']+=$match['conceded'];
            foreach ($stations as &$station) if ((int)$station['club_id']===$match['club_id'] && $station['date_from'] && $match['datum']>=$station['date_from'] && (!$station['date_to'] || $match['datum']<$station['date_to'])) {
                $station['stats']['matches']++;$station['stats'][$result]++;$station['stats']['goals']+=$match['goals'];$station['stats']['conceded']+=$match['conceded'];break;
            }
            unset($station);
        }
        unset($match);
        $totals['titles']=count($titles);
        foreach ($titles as $title) {
            foreach ($stations as &$station) if ((int)$station['club_id']===(int)$title['team_id'] && $station['date_from'] && $title['date_recorded']>=$station['date_from'] && (!$station['date_to'] || $title['date_recorded']<$station['date_to'])) {
                $station['stats']['titles']++;break;
            }
            unset($station);
        }
        $current=null;
        foreach ($stations as $station) if (!$station['date_to'] && (int)$station['club_id']===(int)$manager['club_id']) { $current=$station; break; }
        return ['stations'=>$stations,'current'=>$current,'totals'=>$totals,'matches'=>$matches,'titles'=>$titles];
    }

    private function managerExtras(int $id): array {
        $transfers=[];$awards=[];$media=[];
        if ($this->site->tableExists('transfer')) {
            $columns=array_column($this->site->rows('SHOW COLUMNS FROM transfer'),'Field');
            $loan=in_array('directtransfer_is_loan',$columns,true)?'COALESCE(T.directtransfer_is_loan,0)':'0';
            $amount=$this->public?'NULL':(in_array('directtransfer_loan_fee',$columns,true)?"CASE WHEN $loan=1 THEN T.directtransfer_loan_fee ELSE T.directtransfer_amount END":'T.directtransfer_amount');
            $transfers=RmdSpotlightService::query($this->db,"SELECT T.id,T.datum,T.spieler_id,T.seller_user_id,T.buyer_user_id,
                S.id AS from_id,S.name AS from_name,S.bild AS from_logo,B.id AS to_id,B.name AS to_name,B.bild AS to_logo,
                P.picture,P.position_main,COALESCE(NULLIF(P.kunstname,''),TRIM(CONCAT_WS(' ',P.vorname,P.nachname))) AS player_name,$loan AS loan,$amount AS amount
                FROM transfer T JOIN verein S ON S.id=T.seller_club_id JOIN verein B ON B.id=T.buyer_club_id JOIN spieler P ON P.id=T.spieler_id
                JOIN liga SL ON SL.id=S.liga_id JOIN liga BL ON BL.id=B.liga_id
                WHERE (T.seller_user_id=? OR T.buyer_user_id=?) AND T.datum>0 AND T.datum<=? AND S.id<>B.id
                AND SL.public_transfer_access=1 AND BL.public_transfer_access=1 AND ".LeagueVisibilityService::publicLeagueWhere('SL').' AND '.LeagueVisibilityService::publicLeagueWhere('BL')
                .(in_array('reversed_at',$columns,true)?' AND COALESCE(T.reversed_at,0)=0':'').' ORDER BY T.datum DESC,T.id DESC LIMIT 100',[$id,$id,getNowAsTimestamp()]);
        }
        if ($this->site->tableExists('manager_season_award')) {
            $awards=RmdSpotlightService::query($this->db,"SELECT A.award_key,A.created_at,S.name AS season,V.id AS club_id,V.name AS club_name,V.bild AS club_picture,L.id AS league_id,L.name AS league_name,L.logo AS league_logo
                FROM manager_season_award A JOIN saison S ON S.id=A.season_id JOIN verein V ON V.id=A.team_id JOIN liga L ON L.id=A.league_id
                WHERE A.user_id=? AND ".LeagueVisibilityService::publicLeagueWhere('L').' ORDER BY A.created_at DESC,A.id DESC',[$id]);
        }
        if ($this->site->tableExists('media_article')) {
            $entries=RmdSpotlightService::query($this->db,"SELECT id FROM media_article WHERE status='published' AND published_at<=? AND JSON_VALID(event_data_json)
                AND JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(event_data_json),event_data_json,'{}'),'$.manager_user_id'))=? ORDER BY published_at DESC,id DESC LIMIT 100",[time(),(string)$id]);
            foreach ($entries as $entry) if ($article=MediaCenterDataService::getPublicArticleSummary($this->db,(int)$entry['id'])) $media[]=$article;
        }
        return ['transfers'=>$transfers,'awards'=>$awards,'media'=>$media];
    }

    private function activeManagers(array $clubs): ?int {
        if (!$this->site->tableExists('user')) return null;
        if (!$clubs) return 0;
        $ids = implode(',',array_map('intval',array_keys($clubs)));
        return (int)($this->site->rows("SELECT COUNT(DISTINCT U.id) AS n FROM user U JOIN verein V ON V.user_id=U.id
            WHERE V.id IN ($ids) AND U.status=1 AND U.lastonline>=".(time()-30*86400))[0]['n'] ?? 0);
    }

    private function events(array $data, array $transfers): array {
        $cycleId = (int)($data['cycle']['id'] ?? 0);
        if (!$cycleId) return [];
        $events = [];
        $international = array_fill_keys(array_column(array_filter($data['cups'],static fn($cup)=>$cup['type']==='International'),'name'),true);
        $matches = $data['snapshot'] ? FootballWorldArchive::visibleMatches($data['snapshot']['results']['recent_matches'],$data['leagues'])
            : $this->world->footballWorldMatches($cycleId);
        foreach ($matches as $match) {
            $leagueId = (int)($match['liga_id'] ?? $match['home_league']);
            $leagueName = $match['league_name'] ?? ($data['leagues'][$leagueId]['name'] ?? 'Pflichtspiel');
            $events[] = ['type'=>'match','label'=>$match['pokalname'] ?: $leagueName,'time'=>(int)$match['datum'],'level'=>isset($international[$match['pokalname']])?3:2,
                'title'=>$match['home_name'].' '.$match['home_tore'].':'.$match['gast_tore'].' '.$match['guest_name'],
                'page'=>$this->public?'public-results':'match',
                'params'=>$this->public?['liga'=>$leagueId,'saison'=>$cycleId]:['id'=>$match['id']]];
        }
        foreach ($transfers as $transfer) {
            $events[] = ['type'=>'transfer','label'=>'Transfer','time'=>(int)$transfer['datum'],'level'=>2,
                'title'=>$transfer['player_name'].' wechselt zu '.$transfer['buyer'],'params'=>['section'=>'markets']];
        }
        if (!empty($data['cycle']['completed_at'])) foreach ($data['titles'] as $title) {
            $events[] = ['type'=>'title','label'=>'Meisterschaft','time'=>(int)$data['cycle']['completed_at'],'level'=>3,
                'title'=>$title['club']['team_name'].' gewinnt die '.$title['league']['name'],'params'=>['section'=>'competitions','liga'=>$title['league']['id']]];
        }
        foreach ($data['awards'] as $award) {
            $events[] = ['type'=>'award','label'=>'Awards','time'=>(int)$award['released_at'],'level'=>$award['league_id']?2:3,
                'title'=>$award['label'].' · '.$award['winner'],'page'=>'halloffame',
                'params'=>['section'=>'detail','ceremony'=>$award['id'],'award'=>$award['code']]];
        }
        foreach ($data['ranking'] as $leagueId=>$rating) {
            if ((int)$rating['cycle_id']!==$cycleId || $rating['delta']===null || abs($rating['delta'])<1.0 || !$data['cycle']['completed_at']) continue;
            $events[] = ['type'=>'reputation','label'=>'Ligareputation','time'=>(int)$data['cycle']['completed_at'],'level'=>2,
                'title'=>$data['leagues'][$leagueId]['name'].' · '.($rating['delta']>0?'+':'').number_format($rating['delta'],2,',','.'),'params'=>['section'=>'competitions','liga'=>$leagueId]];
        }
        usort($events,static fn($a,$b)=>$b['time']<=>$a['time'] ?: $b['level']<=>$a['level']);
        return $events;
    }
}
