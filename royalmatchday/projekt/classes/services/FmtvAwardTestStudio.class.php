<?php

require_once __DIR__.'/RmdAwardCeremony.class.php';
require_once __DIR__.'/FmtvAwardArtwork.class.php';
require_once __DIR__.'/FmtvAwardCriteria.class.php';

final class FmtvAwardTestStudio {
    public const SOURCES = ['roster'=>'Spielwelt-Daten (automatisch)','fiction'=>'Fiktive Testdaten','current'=>'Vorläufige Vorschau aus Saisonleistungen',
        'history'=>'Veröffentlichte Saisonergebnisse'];
    private const FICTION_CLUBS = ['FC Eichenfeld','SV Nordhafen','Blau-Weiß Lindental','SC Felsenau','VfL Sonnenried'];

    public static function canUseFrontend(DbConnection $db,User $user): bool {
        return RmdIngameAdmin::hasRank($db, (int) $user->id, true);
    }

    public static function options(DbConnection $db,bool $admin): array {
        self::authorize($db,$admin);
        $config=RmdAwardCeremony::config($db);
        $policy=$config['rating_from_cycle']&&RmdAwardRatings::ready($db)?RmdAwardRatings::draftPolicy($config):null;
        return ['catalogue'=>['league'=>RmdAwardCeremony::studioCatalogue('league',$policy),'global'=>RmdAwardCeremony::studioCatalogue('global',$policy)],
            'sources'=>self::SOURCES,'clubs'=>self::clubs($db),
            'seasons'=>RmdCommunityAwards::query($db,"SELECT id,name,status FROM season_cycle ORDER BY id DESC"),
            'leagues'=>RmdCommunityAwards::query($db,"SELECT L.id,L.name,L.land,COALESCE(S.season_cycle_id,0) AS cycle
                FROM liga L LEFT JOIN saison S ON S.liga_id=L.id AND S.season_cycle_id>0 WHERE L.is_reserve=0
                GROUP BY L.id,L.name,L.land,S.season_cycle_id ORDER BY L.land,L.name,L.id")];
    }

    private static function clubs(DbConnection $db): array {
        return RmdCommunityAwards::query($db,"SELECT V.id,V.name,V.bild AS crest,V.liga_id AS league
            FROM verein V WHERE V.is_reserve=0 AND V.nationalteam='0' ORDER BY V.name,V.id");
    }

    private const PLAYER_SQL = "SELECT P.id,P.id AS player_id,COALESCE(NULLIF(P.kunstname,''),TRIM(CONCAT_WS(' ',P.vorname,P.nachname))) AS name,
        P.picture,P.nation,P.position_main AS position,V.id AS club_id,V.name AS club,V.bild AS crest
        FROM spieler P LEFT JOIN verein V ON V.id=P.verein_id";

    public static function players(DbConnection $db,bool $admin,array $input): array {
        self::authorize($db,$admin);
        $club=(int)($input['club']??0);
        $league=(int)($input['league']??0);
        $search=mb_substr(trim(is_string($input['q']??null)?$input['q']:''),0,80);
        if (!$club && mb_strlen($search)<2) return ['players'=>[]];
        $term='%'.strtr($search,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
        return ['players'=>RmdCommunityAwards::query($db,self::PLAYER_SQL." WHERE (?=0 OR V.id=?) AND (?=0 OR (V.liga_id=? AND V.is_reserve=0 AND V.nationalteam='0'))
            AND (COALESCE(P.kunstname,'') LIKE ? ESCAPE '!' OR CONCAT_WS(' ',P.vorname,P.nachname) LIKE ? ESCAPE '!')
            ORDER BY name,P.id LIMIT 50",[$club,$club,$league,$league,$term,$term])];
    }

    private static function lineup(array $players,string $formation): array {
        $lines=[];
        foreach (RmdCeremonySelection::FORMATIONS[$formation] as $positions) {
            $line=[];
            foreach ($positions as $position) {
                $player=null;
                foreach ($players as $key=>$candidate) {
                    $positionsForSlot=match($position) {
                        'TW'=>['T','TW','GK'], 'LA'=>['LS','LA','LF'], 'RA'=>['RS','RA','RF'],
                        'MS'=>['MS','ST'], 'DM'=>['DM','ZDM'], default=>[$position],
                    };
                    if (!in_array($candidate['position'],$positionsForSlot,true)) continue;
                    $player=$candidate;
                    unset($players[$key]);
                    break;
                }
                $line[]=['position'=>$position,'player'=>$player];
            }
            $lines[]=$line;
        }
        return $lines;
    }

    private static function ids(mixed $input): array {
        if (!is_string($input) || strlen($input)>350) throw new InvalidArgumentException('Ungültige Teilnehmerliste.');
        if ($input==='') return [];
        $ids=explode(',',$input);
        if (count($ids)>30 || array_filter($ids,static fn($id)=>!preg_match('/^[1-9][0-9]{0,9}$/D',$id))) {
            throw new InvalidArgumentException('Für den Test sind bis zu 30 Spieler und 30 Vereine möglich.');
        }
        return array_values(array_unique(array_map('intval',$ids)));
    }

    private static function roster(DbConnection $db,array $input,int $league): array {
        $clubs=array_column(self::clubs($db),null,'id');
        if ($league) $clubs=array_filter($clubs,static fn($club)=>(int)$club['league']===$league);
        $clubIds=self::ids($input['clubs']??'');
        $playerIds=self::ids($input['players']??'');
        $automatic=!$clubIds && !$playerIds;
        if (array_diff($clubIds,array_keys($clubs))) throw new InvalidArgumentException('Ein ausgewählter Verein ist nicht mehr verfügbar.');
        $players=[];
        if ($automatic) {
            $players=RmdCommunityAwards::query($db,"WITH draw_pool AS (
                SELECT eligible.*,ROW_NUMBER() OVER (PARTITION BY position ORDER BY RAND()) AS draw_position
                FROM (".self::PLAYER_SQL." WHERE (V.id IS NULL OR (V.is_reserve=0 AND V.nationalteam='0'))
                AND (?=0 OR V.liga_id=?)
                AND COALESCE(NULLIF(TRIM(P.kunstname),''),NULLIF(TRIM(CONCAT_WS(' ',P.vorname,P.nachname)),'')) IS NOT NULL) eligible)
                SELECT id,player_id,name,picture,nation,position,club_id,club,crest FROM draw_pool WHERE draw_position<=3
                ORDER BY draw_position,RAND()",[$league,$league]);
            foreach ($players as $player) {
                $id=(int)$player['club_id'];
                if (isset($clubs[$id])) $clubIds[]=$id;
            }
            $clubIds=array_values(array_unique($clubIds));
            $otherClubs=array_values(array_diff(array_keys($clubs),$clubIds));
            shuffle($otherClubs);
            $clubIds=array_slice(array_merge($clubIds,$otherClubs),0,30);
            shuffle($clubIds);
            if (!$players && !$clubIds) throw new InvalidArgumentException('Die Spielwelt enthält noch keine Spieler oder Vereine. Für einen Test stehen fiktive Testdaten zur Verfügung.');
        } elseif ($playerIds) {
            $rows=RmdCommunityAwards::query($db,self::PLAYER_SQL.' WHERE P.id IN ('.implode(',',$playerIds).')');
            $byId=array_column($rows,null,'id');
            foreach ($playerIds as $id) {
                if (!isset($byId[$id]) || ($league && !isset($clubs[(int)$byId[$id]['club_id']]))) {
                    throw new InvalidArgumentException('Ein ausgewählter Spieler gehört nicht zur Liga oder ist nicht mehr verfügbar.');
                }
                $players[]=$byId[$id];
                $club=(int)$byId[$id]['club_id'];
                if (isset($clubs[$club]) && !in_array($club,$clubIds,true)) $clubIds[]=$club;
            }
        } else {
            $players=RmdCommunityAwards::query($db,self::PLAYER_SQL.' WHERE V.id IN ('.implode(',',$clubIds).')
                ORDER BY FIELD(V.id,'.implode(',',$clubIds).'),P.id LIMIT 30');
        }
        $teams=array_map(static fn($id)=>$clubs[$id],$clubIds);
        $managers=[];
        if ($clubIds) {
            $managers=RmdCommunityAwards::query($db,"SELECT U.nick AS name,U.picture,V.name AS club,V.bild AS crest
                FROM verein V JOIN user U ON U.id=V.user_id AND U.status='1' WHERE V.id IN (".implode(',',$clubIds).')
                ORDER BY FIELD(V.id,'.implode(',',$clubIds).')');
        }
        return compact('players','teams','managers','automatic');
    }

    private static function rosterResult(array $roster,string $code,string $mode,string $formation,int $count): array {
        if ($mode==='eleven') return ['lineup'=>self::lineup($roster['players'],$formation)];
        $candidates=match($code) {
            'liga_meister','liga_beste_offensive','liga_beste_defensive','liga_ueberraschung_v2','liga_aufsteiger_v3','klub_des_jahres'
                =>array_map(static fn($club)=>$club+['club'=>$club['name']],$roster['teams']),
            'coach_season','cruyff_trainer_v2'=>$roster['managers'],
            'yashin','liga_bester_torwart','liga_weisse_weste_v3'=>array_values(array_filter($roster['players'],
                static fn($p)=>in_array($p['position'],['T','TW','GK'],true))),
            default=>$roster['players'],
        };
        if ($roster['automatic']) shuffle($candidates);
        $candidates=array_slice($candidates,0,$count);
        return ['nominees'=>$candidates,'ranking'=>$candidates,'winner'=>$candidates[0]??null];
    }

    private static function authorize(DbConnection $db,bool $admin): void {
        if (!$admin || !FmtvService::ready($db) || !RmdAwardCeremony::ready($db)) {
            throw new InvalidArgumentException('Das Award-Teststudio ist nur für berechtigte Administratoren verfügbar.');
        }
    }

    public static function preview(DbConnection $db,bool $admin,array $input): array {
        self::authorize($db,$admin);
        $db->connection->begin_transaction(MYSQLI_TRANS_START_READ_ONLY);
        try {
            return self::program($db,$input);
        } finally {
            $db->connection->rollback();
        }
    }

    private static function program(DbConnection $db,array $input): array {
        $scope = $input['scope'] ?? '';
        $source = $input['source'] ?? '';
        $code = $input['award'] ?? '';
        if (!in_array($scope,['league','global'],true) || !is_string($source) || !isset(self::SOURCES[$source]) || !is_string($code)) {
            throw new InvalidArgumentException('Bitte Veranstaltung und Datenquelle wählen.');
        }
        $cycle = (int)($input['cycle'] ?? 0);
        $league = $scope==='league' ? (int)($input['league'] ?? 0) : 0;
        $query = static fn($sql,$args=[])=>RmdCommunityAwards::query($db,$sql,$args);
        $brand=[];
        if ($scope==='league') {
            if (!$league && $source==='roster') {
                $league=(int)($query("SELECT L.id FROM liga L
                    JOIN verein V ON V.liga_id=L.id AND V.is_reserve=0 AND V.nationalteam='0'
                    WHERE L.is_reserve=0 ORDER BY L.id LIMIT 1")[0]['id']??0);
            }
            $brand=FmtvAwardArtwork::leagueBrand($db,$league);
            if (($league || $source!=='fiction') && !$brand) throw new InvalidArgumentException('Bitte eine Liga für die Übertragung auswählen.');
            if ($source==='roster' && !$cycle) {
                $cycle=(int)($query("SELECT C.id FROM season_cycle C JOIN saison S ON S.season_cycle_id=C.id
                    WHERE S.liga_id=? ORDER BY (C.status='active') DESC,C.id DESC LIMIT 1",[$league])[0]['id']??0);
            }
        }
        $season = $query("SELECT C.name,C.status,C.start_date,MIN(S.id) AS season,MAX(S.beendet='1') AS league_closed,MAX(L.land) AS country
            FROM season_cycle C JOIN saison S ON S.season_cycle_id=C.id
            JOIN liga L ON L.id=S.liga_id AND L.is_reserve=0
            WHERE C.id=? AND (?=0 OR L.id=?) GROUP BY C.id,C.name,C.status,C.start_date",[$cycle,$league,$league])[0] ?? null;
        if (in_array($source,['current','history'],true) && (!$season || ($scope==='league' && !$league))) {
            throw new InvalidArgumentException('Für diese Datenquelle ist eine gültige Saison und bei League Awards eine Liga erforderlich.');
        }
        if ($source==='roster' && $scope==='league' && $cycle && !$season) {
            throw new InvalidArgumentException('Für diese Liga ist der gewählte Saisonzyklus nicht verfügbar.');
        }
        $config = RmdAwardCeremony::config($db);
        $policy=$cycle?RmdAwardRatings::forLeague(RmdAwardRatings::policy($db,$cycle,$config),$league):null;
        if (!$policy && in_array($source,['fiction','roster'],true) && $config['rating_from_cycle'] && RmdAwardRatings::ready($db)) {
            $policy=RmdAwardRatings::draftPolicy($config);
        }
        $catalogue=RmdAwardCeremony::studioCatalogue($scope,$policy);
        if ($code!=='') {
            if (!isset($catalogue[$code])) throw new InvalidArgumentException('Diese Auszeichnung gehört nicht zur Veranstaltung.');
            $catalogue=[$code=>$catalogue[$code]];
        }
        $roster=$source==='roster'?self::roster($db,$input,$league):[];
        $results = [];
        if ($source==='current') {
            if ($season['status']!=='active') throw new InvalidArgumentException('Bitte einen aktiven Saisonzyklus wählen.');
            foreach (RmdAwardCeremony::studioPreview($db,$cycle,(int)$season['season'],$league,$scope) as $award) {
                $results[$award['code']] = $award['result'];
            }
        } elseif ($source==='history') {
            foreach ($query("SELECT A.code,A.results FROM rmd_ceremony_award A JOIN rmd_ceremony C ON C.id=A.ceremony_id
                WHERE C.cycle_id=? AND C.league_id=? AND C.scope=? AND A.released_at>0",[$cycle,$league,$scope]) as $award) {
                $results[$award['code']] = RmdAwardCeremony::decode($award['results']);
            }
        }
        if ($league && in_array($source,['current','history'],true) && RmdHybridAwards::ready($db)) {
            $filter = $source==='history' ? "AND H.final_json IS NOT NULL AND S.status='released'" : '';
            $rows = $query("SELECT S.category,S.ballot_id AS id,R.winner,C.id AS candidate_id,C.name_snapshot AS name,C.details_snapshot AS club
                FROM rmd_award_schedule S JOIN rmd_award_candidate C ON C.ballot_id=S.ballot_id
                JOIN rmd_award_hybrid H ON H.ballot_id=S.ballot_id
                LEFT JOIN rmd_award_result R ON R.ballot_id=S.ballot_id AND R.candidate_id=C.id
                WHERE S.cycle_id=? AND S.league_id=? AND
                (S.category IN ('coach_season','transfer_season') OR JSON_EXTRACT(H.rules_json,'$.ranked')=TRUE) $filter ORDER BY C.id",[$cycle,$league]);
            $rankedPlayers=[];
            if ($rows && RmdAwardRatings::ready($db)) {
                $ballots=array_unique(array_map('intval',array_column($rows,'id')));
                foreach ($query('SELECT candidates FROM rmd_award_ranked_setup WHERE ballot_id IN ('.implode(',',$ballots).')') as $setup) {
                    $rankedPlayers+=array_column(RmdAwardCeremony::decode($setup['candidates']),null,'id');
                }
            }
            foreach ($rows as $row) {
                if ($source==='history' && !RmdAwardGala::revealed($db,$row,time())) continue;
                $candidate = $rankedPlayers[(int)$row['candidate_id']]??['name'=>$row['name'],'club'=>$row['club']];
                $results[$row['category']]['nominees'][] = $candidate;
                if ($source==='history' && $row['winner']) $results[$row['category']]['winner'] = $candidate;
            }
        }
        if ($league && $source==='current') {
            foreach ($catalogue as $awardCode=>$definition) {
                if ($definition['mode']!=='community' || isset(RmdRatedLeagueVoting::CATEGORIES[$awardCode]) || !empty($results[$awardCode]['nominees'])) continue;
                $suggestions = RmdCommunityAwards::nomineeSuggestions($db,['category'=>$awardCode,'league_id'=>$league,
                    'country'=>$season['country'],'season_id'=>$cycle],(int)$season['start_date'],getNowAsTimestamp(),6);
                foreach ($suggestions as $suggestion) {
                    $candidate = $suggestion['candidate'];
                    $results[$awardCode]['nominees'][] = ['name'=>$candidate['name'],'club'=>$candidate['details'],
                        'reason'=>$suggestion['reason'],'crest'=>$candidate['logo']];
                }
            }
        }
        if ($source==='history' && !array_intersect_key($results,$catalogue)) {
            throw new InvalidArgumentException('Für diese Auswahl sind keine veröffentlichten Gala-Ergebnisse vorhanden.');
        }
        $events = [];
        $offset = 0;
        $add = static function(string $kind,string $scene,int $seconds,array $payload=[]) use (&$events,&$offset): void {
            $events[] = ['seq'=>count($events),'offset_s'=>$offset,'kind'=>$kind,'scene'=>$scene,'payload'=>$payload];
            $offset += $seconds;
        };
        $add('countdown','Countdown',5);
        $add('intro','Gala-Eröffnung',12);
        $add('carpet',$scope==='global'?'Trophäenvorschau':'Kamerafahrt',$scope==='global'?max(5,(int)ceil(count($catalogue)/6)*5):5);
        $artwork=FmtvAwardArtwork::forScope($db,$scope,$league);
        foreach ($catalogue as $awardCode=>$definition) {
            $title = $definition['label'];
            $mode = $definition['mode'];
            $result=match($source) {
                'fiction'=>self::fiction($awardCode,$mode,$config['formation'],$config['nominee_limit']),
                'roster'=>self::rosterResult($roster,$awardCode,$mode,$config['formation'],$config['nominee_limit']),
                default=>$results[$awardCode]??[],
            };
            if ($awardCode==='liga_meister') {
                if ($source==='roster') {
                    $leader=$season ? HallOfFameService::ceremonyLegacyWinner($db,(int)$season['season'],$league,$awardCode) : null;
                    $result=['winner'=>$leader ? RmdCeremonyEvidence::legacySnapshot($leader) : null];
                } elseif ($source==='fiction') {
                    $result=['winner'=>['name'=>self::FICTION_CLUBS[array_rand(self::FICTION_CLUBS)],'stat'=>'72 Punkte · Fiktive Abschlusstabelle']];
                }
            }
            $demoChampion = false;
            if ($awardCode==='liga_meister' && empty($result['winner']) && $league && in_array($source,['roster','current'],true)) {
                $demoClub=$source==='roster'?($roster['teams'][0]??null):($query(
                    "SELECT name,bild AS crest FROM verein WHERE liga_id=? AND is_reserve=0 AND nationalteam='0' ORDER BY RAND() LIMIT 1",[$league])[0]??null);
                if ($demoClub) {
                    $result['winner']=['name'=>$demoClub['name'],'club'=>$demoClub['name'],'crest'=>$demoClub['crest']];
                    $demoChampion=true;
                }
            }
            $winner = $result['winner'] ?? [];
            $ranking = $result['ranking'] ?? [];
            $nominees = array_map([RmdCeremonyProgram::class,'portrait'],$result['nominees']??[]);
            $voted=in_array($mode,['jury','community'],true);
            usort($nominees,static fn($a,$b)=>strcmp($a['name'],$b['name']));
            $sceneAward=['title'=>$title,'code'=>$awardCode,'artwork'=>$artwork[$awardCode]??''];
            $criteria=FmtvAwardCriteria::forScene($awardCode,$mode,$policy['awards'][$awardCode]??null,
                in_array($source,['fiction','roster'],true));
            $award = $sceneAward+['winner'=>$winner['name']??'','profile'=>$winner,
                'points'=>$voted?($winner['points']??null):null,'lineup'=>$result['lineup']??[],'bench'=>$result['bench']??[],
                'formation'=>$result['formation']??$config['formation'],'award_studio'=>true,
                'goal'=>$winner['goal_evidence']??null];
            if (isset($result['empty_reason'])) $award['empty_reason']=$result['empty_reason'];
            if ($awardCode==='liga_meister') {
                $award['championship_label']=in_array($source,['current','roster'],true)&&($season['status']??'')==='active'&&!$season['league_closed']
                    ? 'Tabellenführer · Zwischenstand' : 'Meister · Abschlusstabelle';
                if ($demoChampion) $award['championship_label']='Testmeister · Beispielverein';
                if (!$winner) $award['empty_reason']='Für diese Liga und Saison liegt kein Meisterschaftsergebnis vor.';
            }
            $favorite=$awardCode==='ballon_dor';
            $eleven=$mode==='eleven';
            if ($awardCode!=='liga_meister') $add('category','Kategorienvorstellung',$scope==='global'?4:6,$sceneAward);
            $add('trophy','Bewertungskriterien',$favorite?9:($awardCode==='liga_meister'?10:6),$sceneAward+['criteria'=>$criteria]);
            if ($voted && $nominees) {
                $duration=max(8,(int)ceil(count($nominees)/5)*4);
                $add('nominees','Nominierungen',$duration,$sceneAward+['nominees'=>$nominees,'page_duration'=>$duration]);
            }
            if ($favorite && count($ranking)>3) {
                $add('ranking','Ranglistenenthüllung',9,$sceneAward+['ranking'=>RmdCeremonyProgram::lowerRanks($ranking)]);
            }
            if ($voted && count($ranking)>1) {
                $top=array_map([RmdCeremonyProgram::class,'portrait'],array_slice($ranking,0,3));
                usort($top,static fn($a,$b)=>strcmp($a['name'],$b['name']));
                $add('finalists','Finalrunde',$favorite?9:6,$sceneAward+['nominees'=>$top]);
            }
            if (!$eleven && $winner && ($scope==='global'||$voted)) {
                $duration=$favorite?9:4;
                $add('suspense','Spannungsphase',$duration,$sceneAward+['duration'=>$duration]);
            }
            $add('award',$eleven?'Mannschaftsaufstellung':'Gewinnerenthüllung',$eleven?42:($favorite?15:11),$award);
            if ($winner && !$eleven && $awardCode!=='liga_meister') $add('analysis','Gewinneranalyse',9,$award);
            if ($voted && $ranking && $source!=='roster') {
                $add($mode==='jury'?'jury':'ranking','Abstimmungsergebnis',max(8,(int)ceil(count($ranking)/4)*4),
                    $sceneAward+['ranking'=>RmdCeremonyProgram::ranked($ranking)]);
            }
        }
        $add('closing','Abschlusssequenz',7);
        $add('credits','Abspann',5);
        $add('finish','Sendungsende',2);
        FmtvAwardPortrait::apply($db,$events);
        $now = time();
        $title = $scope==='global' ? 'RMD – The Golden Night' : ($brand ? $brand['name'].' Awards' : 'RMD League Awards');
        $context = $source==='roster' ? ($roster['automatic']?'Inszenierungstest · Automatische Auswahl':'Inszenierungstest · Manuelle Auswahl')
            : ($season ? $season['name'] : 'Testsaison');
        return ['show'=>['id'=>'award-studio','competition'=>$title,'round_name'=>$context.' · '.($source==='roster'?'Spielwelt-Daten':self::SOURCES[$source]),
            'season_name'=>$season['name']??'Testsaison','status'=>'finished','mode'=>'private','format'=>'ceremony','replay'=>1,'airing_at'=>$now,'ends_at'=>$now+$offset,
            'expected'=>count($catalogue),'spacing'=>28],'now'=>$now,'events'=>$events,'participants'=>[],
            'sound'=>FmtvService::settings($db)['sound'],'award_studio'=>true,'league_brand'=>$brand];
    }

    private static function fiction(string $code,string $mode,string $formation,int $count): array {
        $firstNames = ['Milan','Nico','Luca','Elias','Leon','Tom','Jan','Emil','Luis','Finn','Sami','Noah'];
        $surnames = ['Berner','Falk','Hagen','Brandt','Kramer','Winter','Berger','Wolf','Schneider','Maier','Hoffmann','Keller'];
        $clubs = self::FICTION_CLUBS;
        $names = [];
        foreach ($firstNames as $firstName) {
            foreach ($surnames as $surname) $names[] = $firstName.' '.$surname;
        }
        shuffle($names);
        $candidates = [];
        for ($i=0;$i<$count;$i++) {
            $candidates[] = ['name'=>$names[$i],'club'=>$clubs[array_rand($clubs)],'goals'=>max(0,28-$i),
                'assists'=>max(0,16-$i),'points'=>max(0,420-$i*14),'places'=>[max(0,18-$i),max(0,12-$i),max(0,8-$i)]];
        }
        if ($mode==='eleven') {
            $index = 0;
            $lineup = [];
            foreach (RmdCeremonySelection::FORMATIONS[$formation] as $line) {
                $slots = [];
                foreach ($line as $position) $slots[] = ['position'=>$position,'player'=>$candidates[$index++] ?? ['name'=>$names[$index-1]]];
                $lineup[] = $slots;
            }
            return ['lineup'=>$lineup];
        }
        if (in_array($code,['liga_beste_offensive','liga_beste_defensive','liga_ueberraschung_v2','liga_aufsteiger_v3','klub_des_jahres'],true)) {
            shuffle($clubs);
            $candidates=array_map(static fn($club)=>['name'=>$club,'club'=>$club],$clubs);
        }
        return ['nominees'=>$candidates,'ranking'=>$candidates,'winner'=>$candidates[0]];
    }
}

