<?php

require_once __DIR__.'/RmdAwardBallotPresentation.class.php';
require_once __DIR__.'/YouthLeagueDataService.class.php';
require_once __DIR__.'/FmtvAwardPortrait.class.php';

final class RmdAwardPortal {
    public static function section(array $input): string {
        $section=$input['section']??'';
        return in_array($section,['galas','results','jury','golden','lineups','nominees','detail'],true) ? $section : '';
    }

    public static function sections(): array {
        return [
            'overview'=>['label'=>'Awards Center','page'=>'awards-center','query'=>'section=overview'],
            'league'=>['label'=>'Liga Awards','page'=>'halloffame','query'=>'tab=league'],
            'golden'=>['label'=>'Globale Awards','page'=>'halloffame','query'=>'section=golden'],
            'ballots'=>['label'=>'Award-Abstimmungen','page'=>'awards-center','query'=>'section=voting'],
            'results'=>['label'=>'Ranglisten & Ergebnisse','page'=>'halloffame','query'=>'section=results'],
            'nominees'=>['label'=>'Nominierungen','page'=>'halloffame','query'=>'section=nominees'],
            'jury'=>['label'=>'Jury & Stimmen','page'=>'halloffame','query'=>'section=jury'],
            'lineups'=>['label'=>'Elf der Saison / Weltelf','page'=>'halloffame','query'=>'section=lineups'],
            'hall'=>['label'=>'Hall of Fame','page'=>'halloffame','query'=>'tab=overview'],
            'records'=>['label'=>'Rekorde & Historie','page'=>'halloffame','query'=>'tab=records'],
            'galas'=>['label'=>'Gala- & Saisonarchiv','page'=>'halloffame','query'=>'section=galas'],
        ];
    }

    public static function globalNominees(DbConnection $db,int $id): array {
        if (!$id || !RmdAwardCeremony::ready($db)) return [];
        $rows=RmdCommunityAwards::query($db,"SELECT A.code,A.label,A.released_at,A.mode,
            JSON_EXTRACT(A.results,'$.nominees') AS nominees,
            (SELECT COUNT(*) FROM rmd_ceremony_ballot B WHERE B.ceremony_id=A.ceremony_id AND B.code=A.code) AS jurors
            FROM rmd_ceremony_award A JOIN rmd_ceremony C ON A.ceremony_id=C.id
            WHERE C.scope='global' AND C.id=? ORDER BY A.sort_order",[$id]);
        $art=FmtvAwardArtwork::forScope($db,'global',0,true);
        foreach ($rows as &$row) {
            $row['trophy']=$art[$row['code']]??'';
            $people=$row['nominees'] ? RmdAwardCeremony::decode($row['nominees']) : [];
            usort($people,static fn($a,$b)=>strnatcasecmp($a['name'],$b['name']));
            $row['nominees']=array_map([self::class,'person'],self::portraits($db,['nominees'=>array_map([self::class,'nomineeSnapshot'],$people)])['nominees']);
            if (!(int)$row['released_at'] || (int)$row['released_at']>time()) $row['jurors']=null;
        }
        unset($row);
        return $rows;
    }

    public static function nomineeSnapshot(array $person): array {
        return RmdCeremonyProgram::portrait($person)+array_intersect_key($person,array_flip(['team_id','user_id','age',
            'save_rate','conceded','pass_rate','conversion','position_minutes','minimum_minutes','improvement','wins']))
            +['player_id'=>0,'user_id'=>0,'team_id'=>0];
    }

    public static function portraits(DbConnection $db,array $result): array {
        $media=[['payload'=>['profile'=>$result['winner']??[], 'ranking'=>$result['ranking']??[],
            'nominees'=>$result['nominees']??[], 'lineup'=>$result['lineup']??[]]]];
        FmtvAwardPortrait::apply($db,$media);
        foreach (['winner'=>'profile','ranking'=>'ranking','nominees'=>'nominees','lineup'=>'lineup'] as $key=>$source) {
            if (isset($result[$key])) $result[$key]=$media[0]['payload'][$source];
        }
        return $result;
    }

    public static function lineupPeople(array $result,?DbConnection $db=null): array {
        if (!isset($result['lineup'])) return $result;
        if ($db) {
            $result=self::portraits($db,$result);
            $teamIds=[];
            foreach ($result['lineup'] as $line) foreach ($line as $slot) {
                if (($id=(int)($slot['player']['team_id']??0))>0) $teamIds[$id]=$id;
            }
            $crest=[];
            if ($teamIds) {
                $marks=implode(',',array_fill(0,count($teamIds),'?'));
                $crest=array_column(RmdCommunityAwards::query($db,"SELECT id,bild FROM verein WHERE id IN ($marks)",array_values($teamIds)),'bild','id');
            }
            foreach ($result['lineup'] as &$line) {
                foreach ($line as &$slot) {
                    if (empty($slot['player'])) continue;
                    $person=&$slot['player'];
                    if (!RmdAwardBallotPresentation::image('club',(string)($person['crest']??''))) {
                        $person['crest']=$crest[$person['team_id']??0]??'';
                    }
                    unset($person);
                }
                unset($slot);
            }
            unset($line);
        }
        foreach ($result['lineup'] as &$line) {
            foreach ($line as &$slot) if (!empty($slot['player'])) $slot['player']=self::person($slot['player']);
            unset($slot);
        }
        unset($line);
        return $result;
    }

    public static function lineupStats(array $lineup): array {
        $players=[];
        foreach ($lineup['lineup']??[] as $line) {
            foreach ($line as $slot) if (!empty($slot['player'])) $players[]=$slot['player'];
        }
        if (!$players) return [];
        $count=count($players);
        $values=[];
        foreach (['goals'=>'Tore','assists'=>'Vorlagen','minutes'=>'Einsatzminuten','market_value'=>'Gesamtmarktwert'] as $key=>$label) {
            $available=array_filter(array_column($players,$key),static fn($value)=>is_numeric($value));
            if (count($available)===$count) $values[$label]=number_format(array_sum($available),0,',','.');
        }
        $ages=array_filter(array_column($players,'age'),static fn($value)=>is_numeric($value));
        if (count($ages)===$count) $values['Ø Alter']=number_format(array_sum($ages)/$count,1,',','.');
        $clubs=array_count_values(array_filter(array_column($players,'club')));
        $nations=array_count_values(array_filter(array_column($players,'nation')));
        $grades=array_filter(array_column($players,'grade'),static fn($value)=>is_numeric($value));
        if (count($grades)===$count) $values['Ø Note']=number_format(array_sum($grades)/$count,2,',','.');
        if ($clubs) $values['Vertretene Vereine']=count($clubs);
        if ($nations) $values['Vertretene Länder']=count($nations);
        arsort($clubs);
        arsort($nations);
        $clubRows=[];
        foreach ($clubs as $club=>$number) {
            $members=array_values(array_filter($players,static fn($person)=>($person['club']??'')===$club));
            $member=$members[0];
            $clubRows[]=['name'=>$club,'total'=>$number,'id'=>$member['team_id']??0,
                'image'=>self::person($member)['crest_url']];
        }
        $nationRows=[];
        foreach ($nations as $nation=>$number) $nationRows[]=['name'=>$nation,'total'=>$number,'flag'=>self::flag($nation)];
        return compact('values','clubs','nations','clubRows','nationRows','count');
    }

    public static function categories(DbConnection $db,string $scope,int $league=0): array {
        if (!RmdAwardCeremony::ready($db)) return [];
        $config=RmdAwardCeremony::config($db);
        $policy=RmdAwardRatings::ready($db) ? RmdAwardRatings::draftPolicy($config) : null;
        if ($league && $policy) $policy=RmdAwardRatings::forLeague($policy,$league);
        $art=FmtvAwardArtwork::forScope($db,$scope,$league,true);
        $definitions=HallOfFameService::getAwardDefinitions();
        $awards=[];
        foreach (RmdAwardCeremony::studioCatalogue($scope,$policy) as $code=>$rule) {
            $awards[]=$rule+['code'=>$code,'trophy'=>$art[$code]??'','description'=>$definitions[$code]['description']??''];
        }
        return $awards;
    }

    public static function lineups(DbConnection $db): array {
        if (!RmdAwardCeremony::ready($db)) return [];
        return RmdCommunityAwards::query($db,"SELECT C.id AS ceremony,S.name AS season,A.code,A.label,L.name AS league,L.land AS country
            FROM rmd_ceremony_award A JOIN rmd_ceremony C ON C.id=A.ceremony_id
            JOIN season_cycle S ON S.id=C.cycle_id LEFT JOIN liga L ON L.id=C.league_id
            WHERE A.released_at BETWEEN 1 AND ? AND A.code IN ('liga_elf_v2','weltelf_v2')
            ORDER BY C.cycle_id DESC,C.league_id,A.code",[time()]);
    }

    public static function person(array $person): array {
        $person['profile_page']=!empty($person['player_id'])?'player':(!empty($person['user_id'])?'user':(!empty($person['team_id'])?'team':''));
        $person['profile_id']=($person['player_id']??0)?:($person['user_id']??0)?:($person['team_id']??0);
        $person['portrait_url']=RmdAwardBallotPresentation::portrait($person,$person['profile_page']==='user');
        $person['flag_symbol']=self::flag((string)($person['nation']??''));
        $person['crest_url']=RmdAwardBallotPresentation::image('club',(string)($person['crest']??'')) ?: ($person['crest_url']??'');
        return $person;
    }

    public static function flag(string $nation): string {
        if ($nation==='') return '';
        $code=match (mb_strtolower(trim($nation))) {
            'england'=>'gb-eng','schottland','scotland'=>'gb-sct','wales'=>'gb-wls','nordirland','northern ireland'=>'gb-nir',
            default=>strtolower(YouthLeagueDataService::resolveLandToIso2($nation)),
        };
        if (!preg_match('/^[a-z]{2}(?:-[a-z]{3})?$/D',$code)) return '';
        static $symbols=[];
        if (!array_key_exists($code,$symbols)) {
            static $sprite=[];
            $symbols[$code]='';
            foreach (['player-flags.svg','flags.svg'] as $name) {
                $path='media/fmtv/ceremony-2/'.$name;
                $sprite[$name]??=is_file(BASE_FOLDER.'/'.$path)?(string)file_get_contents(BASE_FOLDER.'/'.$path):'';
                if (!str_contains($sprite[$name],'id="flag-'.$code.'"')) continue;
                $symbols[$code]=$path.'#flag-'.$code;
                break;
            }
        }
        return $symbols[$code]!=='' ? rtrim(getConfig('context_root'),'/').'/'.$symbols[$code] : '';
    }

    public static function result(array $result,array $ballots,bool $juryMode): array {
        $ranking=[];
        foreach ($result['ranking']??[] as $index=>$person) {
            $person+=['player_id'=>0,'user_id'=>0,'team_id'=>0];
            $row=self::person($person);
            $row['rank']=$index+1;
            if ($juryMode) {
                $row['vote_count']=isset($row['places']) ? array_sum($row['places']) : null;
                if (!$ballots && empty($row['points'])) $row['points']=null;
            }
            $ranking[]=$row;
        }
        $countries=[];
        $total=0;
        $depth=0;
        $firstPlaceValue=0;
        $pointsByRank=[];
        $types=[];
        foreach ($ballots as $ballot) {
            $kind=$ballot['type']??'journalist';
            $types[$kind]=($types[$kind]??0)+1;
            foreach ($ballot['choices'] as $index=>$choice) {
                $pointsByRank[$index]??=['points'=>0,'votes'=>0,'value'=>null];
                $pointsByRank[$index]['points']+=(int)$choice['points'];
                $pointsByRank[$index]['votes']++;
                $pointsByRank[$index]['value']=(int)$choice['points'];
            }
            $country=$ballot['profile']['country']??'';
            $country=$country!==''?$country:'Ohne Länderzuordnung';
            $countries[$country]??=['ballots'=>0,'points'=>0,'first'=>[],'flag'=>self::flag($country)];
            $countries[$country]['ballots']++;
            $countryPoints=array_sum(array_column($ballot['choices'],'points'));
            $countries[$country]['points']+=$countryPoints;
            $winner=$ballot['choices'][0]['name']??'';
            if ($winner!=='') $countries[$country]['first'][$winner]=($countries[$country]['first'][$winner]??0)+1;
            $depth=max($depth,count($ballot['choices']));
            $firstPlaceValue+=(int)($ballot['choices'][0]['points']??0);
            $total+=$countryPoints;
        }
        ksort($countries,SORT_NATURAL|SORT_FLAG_CASE);
        return ['ranking'=>$ranking,'countries'=>$countries,'points'=>$total,'depth'=>$depth,'max_points'=>$firstPlaceValue,'points_by_rank'=>$pointsByRank,'types'=>$types];
    }

    public static function eventFilters(array $events): array {
        $filters=[];
        foreach (['season','country','league'] as $name) {
            $values=array_values(array_unique(array_filter(array_column($events,$name))));
            natsort($values);
            $filters[$name]=array_values($values);
        }
        return $filters;
    }

    public static function event(array $event): array {
        $event['image']='media/fmtv/awards/'.(($event['scope']??'')==='global'?'golden-cover.webp':'league-cover.webp');
        $event['type']=match ($event['scope']??'') {
            'league'=>'RMD League Awards','global'=>'The Golden Night',default=>'International',
        };
        $event['status']=match ($event['broadcast_status']??'') {
            'finished'=>!empty($event['replay'])?'Wiederholung':'Abgeschlossen','live'=>'Jetzt live','cancelled'=>'Abgesagt',
            default=>!empty($event['scheduled_at'])?'Termin angesetzt':'In Vorbereitung',
        };
        $event['watch']=!empty($event['show_id']) && ($event['status']==='Wiederholung' || ($event['broadcast_status']??'')==='live');
        return $event;
    }

    public static function leagueAwards(DbConnection $db,int $league,int $season): array {
        if (!$league || !RmdCommunityAwards::ready($db)) return [];
        $cycle=(int)(RmdCommunityAwards::query($db,'SELECT season_cycle_id FROM saison WHERE id=?',[$season])[0]['season_cycle_id']??0);
        return RmdCommunityAwards::query($db,"SELECT A.id,A.title,A.category,A.starts_at,A.ends_at,A.description,A.audience,A.country,A.league_id,A.publish_at,A.released,
            (SELECT COUNT(*) FROM rmd_award_candidate N WHERE N.ballot_id=A.id) AS nominee_count
            FROM rmd_award_ballot A WHERE A.league_id=? AND A.season_id=? AND A.released=1 ORDER BY A.starts_at,A.id",[$league,$cycle]);
    }

    public static function eventMatches(DbConnection $db,int $season,int $league): array {
        if (!RmdAwardCeremony::ready($db)) return [];
        $cycle=(int)(RmdCommunityAwards::query($db,'SELECT season_cycle_id FROM saison WHERE id=?',[$season])[0]['season_cycle_id']??0);
        return RmdCommunityAwards::query($db,"SELECT A.code,A.label,A.mode,A.released_at,C.id AS ceremony,C.title,C.show_id,C.scheduled_at,
            IF(A.code='liga_elf_v2' AND A.released_at BETWEEN 1 AND ?,A.results,NULL) AS lineup,
            IF(A.released_at BETWEEN 1 AND ? AND JSON_TYPE(JSON_EXTRACT(A.results,'$.winner'))='OBJECT',JSON_EXTRACT(A.results,'$.winner'),NULL) AS winner,
            JSON_LENGTH(JSON_EXTRACT(A.results,'$.nominees')) AS nominee_count
            FROM rmd_ceremony C JOIN rmd_ceremony_award A ON A.ceremony_id=C.id
            WHERE C.scope='league' AND C.league_id=? AND C.cycle_id=? ORDER BY A.sort_order",[time(),time(),$league,$cycle]);
    }

    public static function historicalCards(DbConnection $db,int $season,int $league): array {
        if (!$season || !RmdAwardCeremony::ready($db)) return [];
        $cycle=(int)(RmdCommunityAwards::query($db,'SELECT season_cycle_id FROM saison WHERE id=?',[$season])[0]['season_cycle_id']??0);
        if (!$cycle) return [];
        $cards=[];
        foreach (RmdCommunityAwards::query($db,"SELECT C.id,C.league_id,A.code,A.results
            FROM rmd_ceremony C JOIN rmd_ceremony_award A ON A.ceremony_id=C.id
            WHERE C.cycle_id=? AND C.league_id IN (0,?) AND A.released_at BETWEEN 1 AND ?",[$cycle,$league,time()]) as $row) {
            $cards[(int)$row['league_id']][$row['code']]=['id'=>$row['id'],'result'=>RmdAwardCeremony::decode($row['results'])];
        }
        return $cards;
    }

    public static function historicalCard(array $entry,array $match): array {
        $result=$match['result'];
        $candidates=$result['shared_winners']??(isset($result['winner'])?[$result['winner']]:[]);
        if (!empty($result['lineup'])) {
            foreach ($result['lineup'] as $line) {
                foreach ($line as $slot) if (!empty($slot['player'])) $candidates[]=$slot['player'];
            }
        }
        foreach ($candidates as $person) {
            $player=(int)($entry['player_id']??0);
            $user=(int)($entry['user_id']??0);
            $team=(int)($entry['team_id']??0);
            if ($player ? $player!==(int)($person['player_id']??0) :
                ($user ? $user!==(int)($person['user_id']??0) : !$team || $team!==(int)($person['team_id']??0))) continue;
            $entry['ceremony']=$match['id'];
            $entry['team_name']=$person['club']??$entry['team_name'];
            $entry['team_logo']=$person['crest']??$entry['team_logo'];
            if ($player) {
                $entry['player_name']=$person['name'];
                $entry['player_picture']=$person['picture']??'';
            } elseif ($user) {
                $entry['user_nick']=$person['name'];
                $entry['manager_picture']=$person['picture']??'';
            } elseif (empty($entry['team_name'])) $entry['team_name']=$person['name'];
            break;
        }
        return $entry;
    }

    public static function seasonArchive(DbConnection $db,int $season): array {
        if (!$season || !RmdAwardCeremony::ready($db)) return [];
        $cycle=(int)(RmdCommunityAwards::query($db,'SELECT season_cycle_id FROM saison WHERE id=?',[$season])[0]['season_cycle_id']??0);
        if (!$cycle) return [];
        return RmdCommunityAwards::query($db,"SELECT C.id,C.title,C.scope,C.scheduled_at,C.league_id,L.name AS league,
            COUNT(A.code) AS awards,SUM(IF(A.released_at BETWEEN 1 AND ?,1,0)) AS released
            FROM rmd_ceremony C LEFT JOIN liga L ON L.id=C.league_id
            LEFT JOIN rmd_ceremony_award A ON A.ceremony_id=C.id
            WHERE C.cycle_id=? GROUP BY C.id,C.title,C.scope,C.scheduled_at,C.league_id,L.name
            ORDER BY C.scheduled_at,C.id",[time(),$cycle]);
    }

    public static function leagueHistory(DbConnection $db,int $league): array {
        if (!$league || !RmdAwardCeremony::ready($db)) return [];
        $rows=RmdCommunityAwards::query($db,"SELECT C.id AS ceremony,S.name AS season,A.code,A.label,
            JSON_EXTRACT(A.results,'$.winner') AS winner
            FROM rmd_ceremony C JOIN season_cycle S ON S.id=C.cycle_id JOIN rmd_ceremony_award A ON A.ceremony_id=C.id
            WHERE C.scope='league' AND C.league_id=? AND A.released_at BETWEEN 1 AND ?
            AND JSON_TYPE(JSON_EXTRACT(A.results,'$.winner'))='OBJECT' ORDER BY C.cycle_id DESC,A.sort_order LIMIT 12",[$league,time()]);
        $art=FmtvAwardArtwork::forScope($db,'league',$league,true);
        foreach ($rows as &$row) {
            $row['winner']=self::person(RmdAwardCeremony::decode($row['winner']));
            $row['trophy']=$art[$row['code']]??'';
        }
        unset($row);
        return $rows;
    }

    public static function records(DbConnection $db): array {
        if (!RmdAwardCeremony::ready($db)) return [];
        $q=static fn($sql,$args=[])=>RmdCommunityAwards::query($db,$sql,$args);
        $published="A.released_at BETWEEN 1 AND ?";
        $now=time();
        $nominations=$q("SELECT R.player_id AS id, MAX(R.name) AS name,COUNT(*) AS total
            FROM rmd_ceremony_award A CROSS JOIN JSON_TABLE(A.results,'$.nominees[*]' COLUMNS(
                player_id INT PATH '$.player_id',name VARCHAR(255) PATH '$.name')) R
            WHERE $published AND R.player_id>0 GROUP BY R.player_id ORDER BY total DESC,id LIMIT 10",[$now]);
        $countries=$q("SELECT R.nation AS name,COUNT(*) AS total FROM rmd_ceremony_award A
            CROSS JOIN JSON_TABLE(A.results,'$.winner' COLUMNS(nation VARCHAR(80) PATH '$.nation')) R
            WHERE $published AND COALESCE(R.nation,'')<>'' GROUP BY R.nation ORDER BY total DESC,name LIMIT 10",[$now]);
        foreach ($countries as &$country) $country['flag']=self::flag($country['name']);
        unset($country);
        $decisions=$q("WITH editions AS (
                SELECT A.ceremony_id AS ceremony,A.code,A.label,S.name AS season,COUNT(*) AS papers
                FROM rmd_ceremony_award A JOIN rmd_ceremony_ballot B ON B.ceremony_id=A.ceremony_id AND B.code=A.code
                JOIN rmd_ceremony C ON C.id=A.ceremony_id JOIN season_cycle S ON S.id=C.cycle_id
                WHERE $published AND A.mode='jury' GROUP BY A.ceremony_id,A.code,A.label,S.name
            ), ranks AS (
                SELECT E.*,W.name,W.points,F.points AS runner_up FROM editions E
                JOIN rmd_ceremony_award A ON A.ceremony_id=E.ceremony AND A.code=E.code
                CROSS JOIN JSON_TABLE(A.results,'$.ranking[0]' COLUMNS(name VARCHAR(255) PATH '$.name',points INT PATH '$.points')) W
                CROSS JOIN JSON_TABLE(A.results,'$.ranking[1]' COLUMNS(points INT PATH '$.points')) F
                WHERE W.points>0 AND F.points IS NOT NULL AND JSON_VALUE(A.results,'$.winner.points')=W.points
            ) SELECT R.*,ROUND(100*R.points/NULLIF(15*R.papers,0),2) AS share,
                ROUND(100*(R.points-R.runner_up)/NULLIF(15*R.papers,0),2) AS gap
              FROM ranks R WHERE R.code='ballon_dor' AND R.papers>0 ORDER BY R.ceremony DESC",[$now]);
        $best=$closest=null;
        foreach ($decisions as $edition) {
            if (!$best || $edition['share']>$best['share']) $best=$edition;
            if (!$closest || $edition['gap']<$closest['gap']) $closest=$edition;
        }
        $chronicle=$q("SELECT S.name AS season,COUNT(*) AS total FROM hall_of_fame_award_entry E
            JOIN saison S ON S.id=E.season_id GROUP BY S.name ORDER BY MAX(S.id) DESC LIMIT 12");
        $streaks=$q("WITH wins AS (
            SELECT DISTINCT C.cycle_id,A.code,C.scope,C.league_id,R.player_id,R.user_id,R.team_id,R.name
            FROM rmd_ceremony_award A JOIN rmd_ceremony C ON C.id=A.ceremony_id
            CROSS JOIN JSON_TABLE(A.results,'$.winner' COLUMNS(player_id INT PATH '$.player_id',
                user_id INT PATH '$.user_id',team_id INT PATH '$.team_id',name VARCHAR(255) PATH '$.name')) R
            WHERE $published AND COALESCE(R.player_id,0)+COALESCE(R.user_id,0)+COALESCE(R.team_id,0)>0
        ), cycles AS (
            SELECT id,DENSE_RANK() OVER (ORDER BY id) AS season_order FROM season_cycle WHERE status='completed'
        ), runs AS (
            SELECT W.*,C.season_order-ROW_NUMBER() OVER (PARTITION BY W.code,W.scope,W.league_id,
                IF(W.player_id>0,1,IF(W.user_id>0,2,3)),COALESCE(NULLIF(W.player_id,0),NULLIF(W.user_id,0),W.team_id)
                ORDER BY C.season_order) AS streak
            FROM wins W JOIN cycles C ON C.id=W.cycle_id
        ) SELECT code,MAX(name) AS name,COUNT(*) AS total FROM runs
            GROUP BY code,scope,league_id,IF(player_id>0,1,IF(user_id>0,2,3)),
                COALESCE(NULLIF(player_id,0),NULLIF(user_id,0),team_id),streak
            HAVING COUNT(*)>1 ORDER BY total DESC,name LIMIT 10",[$now]);
        return compact('nominations','countries','best','closest','chronicle','streaks');
    }

    public static function catalogue(DbConnection $db,array $definitions,int $league=0): array {
        $totals=array_column(RmdCommunityAwards::query($db,'SELECT award_code,COUNT(*) AS total
            FROM hall_of_fame_award_entry GROUP BY award_code'),'total','award_code');
        $latest=[];
        if (RmdAwardCeremony::ready($db)) {
            $latest=array_column(RmdCommunityAwards::query($db,"WITH recent AS (
                SELECT A.code,C.id AS ceremony,S.name AS season,JSON_UNQUOTE(JSON_EXTRACT(A.results,'$.winner.name')) AS name,
                    ROW_NUMBER() OVER (PARTITION BY A.code ORDER BY C.cycle_id DESC,A.released_at DESC,C.id DESC) AS position
                FROM rmd_ceremony_award A JOIN rmd_ceremony C ON C.id=A.ceremony_id
                JOIN season_cycle S ON S.id=C.cycle_id WHERE A.released_at BETWEEN 1 AND ?
                AND JSON_TYPE(JSON_EXTRACT(A.results,'$.winner'))='OBJECT'
            ) SELECT code,ceremony,season,name FROM recent WHERE position=1",[time()]),null,'code');
        }
        $items=[];
        $art=FmtvAwardArtwork::forScope($db,'global',0,true);
        $leagueArt=FmtvAwardArtwork::forScope($db,'league',$league,true);
        $internationalArt=[];
        foreach ($definitions as $code=>$definition) {
            $competition=$definition['intl_comp']??'';
            if ($competition!=='') $internationalArt[$competition]??=FmtvAwardArtwork::forScope($db,$competition,0,true);
            $item=['code'=>$code,'name'=>$definition['name'],'scope'=>$definition['scope']??'',
                'sort'=>(int)($definition['sort']??9999),'trophy'=>$internationalArt[$competition][$code]??self::catalogueTrophy($code,$definition,$art,$leagueArt),'total'=>(int)($totals[$code]??0)];
            $items[]=$item+['latest'=>$latest[$code]??null];
        }
        usort($items,static fn($a,$b)=>[$a['sort'],$a['name']]<=>[$b['sort'],$b['name']]);
        return $items;
    }

    public static function catalogueTrophy(string $code,array $definition,array $globalArt,array $leagueArt): string {
        if (($definition['scope']??'')==='league_only') return $leagueArt[$code]??'';
        if (isset($globalArt[$code]) || ($definition['scope']??'')!=='international') return $globalArt[$code]??'';

        $kind=$definition['intl_kind'];
        if ($kind==='sieger') {
            $cup=match($definition['intl_comp']) {
                'cl'=>'champions-league','el'=>'europa-league','ecl'=>'conference-league',default=>'',
            };
            if ($cup!=='') return 'img/competition-trophies/'.$cup.'-trophy.png';
            return '';
        }
        $equivalent=match($kind) {
            'spieler_turnier'=>'liga_spieler_der_saison','offensive'=>'liga_beste_offensive','defensive'=>'liga_beste_defensive',
            'torschuetze'=>'liga_torschuetzenkoenig','vorlage'=>'liga_bester_vorlagengeber','torwart'=>'liga_bester_torwart',
            'verteidiger'=>'liga_bester_vertreidiger','mittelfeld'=>'liga_bester_mittelfeldspieler',
            'fairplay'=>'liga_fairplay','neuzugang'=>'liga_neuzugang',default=>'',
        };
        return $globalArt[$equivalent]??'';
    }

    public static function archive(DbConnection $db): array {
        $q=static fn($sql,$args=[])=>RmdCommunityAwards::query($db,$sql,$args);
        $totals=$q("SELECT COUNT(*) AS awards,COUNT(DISTINCT NULLIF(player_id,0)) players,
            COUNT(DISTINCT NULLIF(user_id,0)) managers,COUNT(DISTINCT NULLIF(team_id,0)) clubs,
            COUNT(DISTINCT IF(season_cycle_id>0,season_cycle_id,-CAST(season_id AS SIGNED))) seasons
            FROM hall_of_fame_award_entry")[0]??[];
        $leaders=[];
        foreach (['players'=>['player_id','spieler','COALESCE(NULLIF(P.kunstname,\'\'),NULLIF(TRIM(CONCAT_WS(\' \',P.vorname,P.nachname)),\'\'))','picture'],
            'managers'=>['user_id','user','P.nick','picture'],'clubs'=>['team_id','verein','P.name','bild']] as $type=>[$column,$table,$name,$image]) {
            $leaders[$type]=$q("SELECT T.id,T.wins,T.league_wins,T.global_wins,$name AS name,P.$image AS picture
                FROM (SELECT $column AS id,COUNT(*) AS wins,SUM(league_id>0) AS league_wins,
                    SUM(league_id=0 AND award_code NOT LIKE 'int\\_%') AS global_wins FROM hall_of_fame_award_entry
                WHERE $column>0 GROUP BY $column ORDER BY wins DESC,id LIMIT 12) T
                LEFT JOIN $table P ON P.id=T.id ORDER BY T.wins DESC,T.id");
        }
        $gallery=[];
        $records=[];
        if (RmdAwardCeremony::ready($db)) {
            $gallery=$q("SELECT A.code,A.label,C.id AS ceremony,S.name AS season,
                JSON_EXTRACT(A.results,'$.winner') AS winner
                FROM rmd_ceremony_award A JOIN rmd_ceremony C ON C.id=A.ceremony_id
                JOIN season_cycle S ON S.id=C.cycle_id WHERE A.released_at BETWEEN 1 AND ?
                AND JSON_TYPE(JSON_EXTRACT(A.results,'$.winner'))='OBJECT'
                ORDER BY C.cycle_id DESC,A.released_at DESC,A.sort_order LIMIT 24",[time()]);
            foreach ($gallery as &$item) {
                $item['winner']=self::person(RmdAwardCeremony::decode($item['winner'])+['player_id'=>0,'user_id'=>0,'team_id'=>0]);
            }
            unset($item);
            $records=$q("SELECT A.code,A.label,C.id AS ceremony,S.name AS season,
                JSON_UNQUOTE(JSON_EXTRACT(A.results,'$.winner.name')) AS name,
                CAST(JSON_UNQUOTE(JSON_EXTRACT(A.results,'$.winner.age')) AS UNSIGNED) AS age
                FROM rmd_ceremony_award A JOIN rmd_ceremony C ON C.id=A.ceremony_id
                JOIN season_cycle S ON S.id=C.cycle_id WHERE A.released_at BETWEEN 1 AND ?
                AND JSON_TYPE(JSON_EXTRACT(A.results,'$.winner.age'))='INTEGER'
                ORDER BY age,C.cycle_id,A.sort_order",[time()]);
        }
        return ['totals'=>$totals,'leaders'=>$leaders,'gallery'=>$gallery,'ages'=>array_filter([$records[0]??null,$records?end($records):null])];
    }

    public static function recentAwards(DbConnection $db): array {
        if (!RmdAwardCeremony::ready($db)) return [];
        $rows=RmdCommunityAwards::query($db,"SELECT A.code,A.label,C.id AS ceremony,C.scope,C.league_id,S.name AS season,
            JSON_EXTRACT(A.results,'$.winner') AS winner
            FROM rmd_ceremony_award A JOIN rmd_ceremony C ON C.id=A.ceremony_id
            JOIN season_cycle S ON S.id=C.cycle_id WHERE A.released_at BETWEEN 1 AND ?
            AND JSON_TYPE(JSON_EXTRACT(A.results,'$.winner'))='OBJECT'
            ORDER BY A.released_at DESC,C.id DESC,A.sort_order LIMIT 6",[time()]);
        $artwork=[];
        foreach ($rows as &$row) {
            $row['winner']=self::person(RmdAwardCeremony::decode($row['winner']));
            $key=$row['scope'].':'.$row['league_id'];
            $artwork[$key]??=FmtvAwardArtwork::forScope($db,$row['scope'],(int)$row['league_id'],true);
            $row['trophy']=$artwork[$key][$row['code']]??self::catalogueTrophy($row['code'],HallOfFameService::getAwardDefinitions()[$row['code']]??[],$artwork[$key],$artwork[$key]);
        }
        unset($row);
        return $rows;
    }

    public static function news(DbConnection $db): array {
        if (!RmdCommunityAwards::query($db,"SHOW TABLES LIKE 'league_news'")) return [];
        return RmdCommunityAwards::query($db,"SELECT id,title,created_at FROM league_news
            WHERE published=1 AND matchday_phase LIKE 'hof|%' ORDER BY created_at DESC,id DESC LIMIT 5");
    }

    public static function voteDesk(array $rows,array $input): array {
        $tab=$input['tab']??'active';
        if (!in_array($tab,['active','mine','upcoming','winners'],true)) $tab='active';
        $relevant=($input['relevant']??'')==='1';
        $open=$saved=$pending=0;
        $deadline=0;
        foreach ($rows as $item) {
            if ($item['saved']) $saved++;
            if ($item['tab']!=='active') continue;
            $open++;
            if ($item['eligible'] && !$item['saved']) {
                $pending++;
                $deadline=$deadline ? min($deadline,$item['ends_at']) : $item['ends_at'];
            }
        }
        $rows=array_values(array_filter($rows,static fn($item)=>($tab==='mine'
            ? ($item['eligible']||$item['saved']) : $item['tab']===$tab) && (!$relevant||$item['eligible']||$item['saved'])));
        $filters=[];
        $query=$relevant?['relevant'=>1]:[];
        foreach (['season_id'=>'season','country'=>'country','league_id'=>'league','category'=>'category_label'] as $field=>$label) {
            $options=[];
            foreach ($rows as $item) if (!empty($item[$label])) $options[$item[$field]]=$item[$label];
            $value=$input[$field]??'';
            if (!is_string($value)||!isset($options[$value])) $value='';
            $filters[$field]=compact('value','options');
            if ($value!=='') {
                $query[$field]=$value;
                $rows=array_values(array_filter($rows,static fn($item)=>(string)$item[$field]===$value));
            }
        }
        $query=$query?'&'.http_build_query($query):'';
        return compact('rows','filters','tab','open','saved','pending','deadline','relevant','query');
    }

    public static function overview(array $ballots,array $events,array $winners,array $voted): array {
        $next=[];
        foreach ($events as $event) {
            $scope=$event['scope']??'';
            if (!in_array($scope,['league','global'],true) || $event['status']==='Abgesagt') continue;
            $stamp=(int)$event['scheduled_at'];
            if ($stamp<=time() && ($event['broadcast_status']??'')!=='live') continue;
            if (!isset($next[$scope]) || $stamp < (int)$next[$scope]['scheduled_at']) $next[$scope]=$event;
        }
        return ['votes'=>$ballots,'next'=>$next,'winners'=>array_slice($winners,0,6),'voted'=>$voted];
    }
}
