<?php

require_once __DIR__.'/RmdAwardBallotPresentation.class.php';
require_once __DIR__.'/RmdAwardPortal.class.php';
require_once __DIR__.'/RmdAwardNominees.class.php';

final class RmdAwardPagePreview {
    public const PAGES = ['awards-center','halloffame','player'];
    private const TABS = ['active'=>'Aktive Abstimmungen','upcoming'=>'Kommende Awards','winners'=>'Gewinner & Archiv'];
    private const SEASONS = [2=>'Testsaison 2',1=>'Testsaison 1',3=>'Archivtestsaison'];
    private const LEAGUES = [1=>'Bundesliga',2=>'Premier League',3=>'2. Bundesliga'];
    private const VOTERS = [
        'bundesliga'=>['id'=>1,'name'=>'Lena Weber','club'=>'FC Bayern München','league_id'=>1,'country'=>'Deutschland','enabled'=>true],
        'zweite'=>['id'=>3,'name'=>'Nina Krause','club'=>'Fortuna Düsseldorf','league_id'=>3,'country'=>'Deutschland','enabled'=>true],
        'premier'=>['id'=>2,'name'=>'Jamie Carter','club'=>'Chelsea FC','league_id'=>2,'country'=>'England','enabled'=>true],
        'neutral'=>['id'=>4,'name'=>'Daniel Koch','club'=>'SC Freiburg','league_id'=>1,'country'=>'Deutschland','enabled'=>true],
        'saved'=>['id'=>5,'name'=>'Felix Becker','club'=>'1. FSV Mainz 05','league_id'=>1,'country'=>'Deutschland','enabled'=>true],
        'blocked'=>['id'=>6,'name'=>'Robin Klein','club'=>'VfL Wolfsburg','league_id'=>1,'country'=>'Deutschland','enabled'=>false],
    ];

    private static function persona(): string {
        return $_SESSION['rmd_award_preview_persona']??'bundesliga';
    }

    private static function votes(): array {
        return $_SESSION['rmd_award_preview_votes_v2'][self::persona()] ?? (self::persona()==='saved' ? [1=>[1,2,3]] : []);
    }

    private static function canVote(array $ballot): bool {
        $manager=self::VOTERS[self::persona()];
        if (!$manager['enabled'] || $ballot['tab']!=='active' || !$ballot['managers'] || time()>=$ballot['ends_at']) return false;
        return match ($ballot['audience']) {
            'league'=>$manager['league_id']===$ballot['league_id'],
            'country'=>$manager['country']===$ballot['country'],
            'all'=>true,
            default=>false,
        };
    }

    public static function vote(array $input): string {
        $token=$_SESSION['rmd_award_preview_csrf']??'';
        if ($token==='' || !is_string($input['csrf']??null) || !hash_equals($token,$input['csrf'])) {
            throw new InvalidArgumentException('Bitte die Testabstimmung neu öffnen.');
        }
        $awardId=filter_var($input['award_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $ballot=self::ballots(self::clock())[$awardId]??null;
        if (!$ballot || !self::canVote($ballot) || ($input['preview_persona']??'')!==self::persona()) {
            throw new InvalidArgumentException('Diese Testabstimmung ist für Manager geschlossen.');
        }
        try {
            $choices=RmdCommunityAwards::rankedChoices($input);
            if (!$ballot['ranked'] && count($choices)>1) throw new DomainException('Bitte nur eine Stimme auswählen.');
            RmdCommunityAwards::validateChoices($choices,self::nominees($ballot),$ballot,self::VOTERS[self::persona()]['id'],['rules'=>['ranked'=>$ballot['ranked']]]);
        } catch (DomainException $error) {
            throw new InvalidArgumentException($error->getMessage(),0,$error);
        }
        $votes=self::votes();
        $votes[$awardId]=$choices;
        $_SESSION['rmd_award_preview_votes_v2'][self::persona()]=$votes;
        return 'Deine Teststimme wurde für diese Sitzung gespeichert.';
    }

    public static function model(DbConnection $db,string $page,array $input): array {
        $requested=$input['preview_persona']??'';
        if (is_string($requested) && isset(self::VOTERS[$requested])) $_SESSION['rmd_award_preview_persona']=$requested;
        $scenario=$input['scenario']??null;
        $scenarios=['standard'=>'Standardzustand','live'=>'Laufende Gala','partial'=>'Teilweise enthüllt','empty'=>'Leere Vorschau',
            'two'=>'Liga · Zwei Manager','one'=>'Liga · Ein Manager','fallback'=>'Liga · Nur Journalisten','unrevealed'=>'Liga · Vor der Enthüllung'];
        if (is_string($scenario) && isset($scenarios[$scenario])) $_SESSION['rmd_award_preview_scenario']=$scenario;
        $input['scenario']=$_SESSION['rmd_award_preview_scenario']??'standard';
        $now=time();
        $manager=self::VOTERS[self::persona()];
        return ['award_preview'=>true,'awardPreviewPage'=>$page,'portalSections'=>RmdAwardPortal::sections(),'previewPersona'=>self::persona(),
            'previewScenario'=>$input['scenario'],'previewScenarios'=>$scenarios,'previewManager'=>$manager+['league'=>self::LEAGUES[$manager['league_id']]],'previewManagers'=>self::VOTERS,
            'previewContext'=>array_intersect_key($input,array_fill_keys(['section','tab','id','ceremony','award','season_id','league_id','edition','scope','cycle','category','records','player_search','preview_awards'],true))]
            +match($page) {
                'awards-center'=>self::awards($db,$input,$now),
                'halloffame'=>self::hall($db,$input,$now),
                'player'=>self::player(self::people($db)[0])+[
                    'previewPlayers'=>self::profilePlayers($db,$input['player_search']??''),
                    'previewPlayerSearch'=>mb_substr(trim($input['player_search']??''),0,100),
                ],
            };
    }

    public static function profilePlayers(DbConnection $db,string $search,int $id=0): array {
        $search=mb_substr(trim($search),0,100);
        $where=$id>0 ? 'P.id=?' : "CONCAT_WS(' ',P.vorname,P.nachname) LIKE ? ESCAPE '!'";
        $parameter=$id>0 ? $id : '%'.strtr($search,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
        return RmdCommunityAwards::query($db,"SELECT P.id, P.vorname, P.nachname, V.name AS club
            FROM spieler P LEFT JOIN verein V ON V.id=P.verein_id
            WHERE $where ORDER BY P.nachname,P.vorname,P.id LIMIT 30",[$parameter]);
    }

    public static function applyPlayerPreview(array $preview,array $profile,array $selected): array {
        $demo=($preview['previewContext']['preview_awards']??'example')!=='actual';
        $example=$preview['hofAwardProfile'];
        $exampleCeremonies=$preview['profileAwards'];
        $preview=array_replace($preview,$profile);
        $preview['previewSelectedPlayer']=$selected;
        $preview['previewAwardMode']=$demo?'example':'actual';
        $preview['profile']['actions']=array_fill_keys(array_keys($profile['profile']['actions']),false);
        $preview['can_upload_missing_player_picture']=false;
        $preview['statsDetailOpen']=false;
        if (empty($preview['previewContext']['tab'])) $preview['profile']['tab']='awards';
        $preview['profile']['tabs']['awards']='Auszeichnungen';
        if ($demo) {
            $preview['hofAwardProfile']=$example;
            $preview['profileAwards']=$exampleCeremonies;
            foreach ($preview['profileAwards'] as &$award) $award['club']=$selected['club']??'';
            unset($award);
        }
        return $preview;
    }

    private static function people(DbConnection $db): array {
        $players=RmdCommunityAwards::query($db,"SELECT P.vorname,P.nachname,P.picture,P.nation,P.position_main,
            V.name AS club,V.bild AS crest FROM spieler P JOIN verein V ON V.id=P.verein_id
            WHERE V.is_reserve=0 AND V.nationalteam='0' AND TRIM(P.vorname)<>'' AND TRIM(P.nachname)<>''
            ORDER BY (COALESCE(P.picture,'')<>'' AND COALESCE(V.bild,'')<>'') DESC,P.id LIMIT 11");
        $examples=[['Milan','Berner'],['Emil','Wolf'],['Luis','Schneider'],['Luca','Hagen'],['Nico','Falk'],
            ['Elias','Brandt'],['Leon','Kramer'],['Tom','Winter'],['Jan','Berger'],['Finn','Maier'],['Sami','Hoffmann']];
        foreach ($examples as $index=>[$first,$last]) {
            $players[$index]??=['vorname'=>$first,'nachname'=>$last,'nation'=>'Deutschland','position_main'=>'ZM',
                'club'=>'FC Eichenfeld','picture'=>'','crest'=>''];
            $players[$index]['name']=trim($players[$index]['vorname'].' '.$players[$index]['nachname']);
            foreach (['picture'=>'player','crest'=>'club'] as $field=>$folder) {
                $file=(string)$players[$index][$field];
                if ($file!==basename($file) || str_contains($file,'\\') || !is_file(BASE_FOLDER.'/uploads/'.$folder.'/'.$file)) {
                    $players[$index][$field]='';
                }
            }
        }
        return $players;
    }

    private static function clock(): int {
        return $_SESSION['rmd_award_preview_clock'] ??= time();
    }

    private static function nominees(array $ballot): array {
        $german=[
            ['Jonas Adler','Borussia Dortmund','Deutschland','MS',26,31,24,7,1.96,2640],
            ['Luca Brandt','Bayer 04 Leverkusen','Österreich','OM',23,30,12,16,1.91,2510],
            ['Malik Seifert','RB Leipzig','Deutschland','RA',24,29,14,11,2.08,2330],
            ['Nils Ahrens','VfB Stuttgart','Dänemark','IV',27,32,3,2,2.04,2790],
            ['Emil Winter','FC Bayern München','Deutschland','ZM',25,31,10,15,1.88,2580],
            ['Noah Falk','FC Bayern München','Schweiz','TW',28,30,0,0,2.02,2700],
        ];
        $english=[
            ['Oliver Hayes','Arsenal FC','England','RA',20,29,10,12,2.18,2180],
            ['Noah Bennett','Liverpool FC','Wales','MS',21,31,16,6,2.15,2310],
            ['Ethan Cole','Manchester City','England','ZM',22,28,5,14,2.23,2000],
            ['Liam Parker','Newcastle United','Schottland','IV',21,30,2,3,2.28,2480],
            ['Lucas Reed','Chelsea FC','England','LV',20,27,1,7,2.30,2100],
        ];
        if ($ballot['category']==='coach_season') {
            $coaches=[
                ['Max Berg','Borussia Dortmund',67,20,3],
                ['Oliver Klein','Bayer 04 Leverkusen',73,22,2],
                ['Tobias Albrecht','RB Leipzig',62,18,4],
                ['Alex Meier','FC Bayern München',78,24,1],
            ];
            $nominees=[];
            foreach ($coaches as $index=>[$name,$club,$points,$wins,$rank]) {
                $id=$index+1;
                $nominees[$id]=['id'=>$id,'name_snapshot'=>$name,'details_snapshot'=>$club,
                    'owner_id'=>(int)($rank===1),'other_owner_id'=>0,'reason'=>'Für die simulierte Ligabilanz des Vereins nominiert.',
                    'person'=>compact('club','points','wins','rank')];
            }
            return $nominees;
        }
        $second=[
            ['Miro Lehmann','Fortuna Düsseldorf','Deutschland','OM',24,30,8,11,2.14,2380],
            ['Tim Koch','Hannover 96','Deutschland','MS',27,31,17,5,2.20,2451],
            ['Paul Beyer','1. FC Nürnberg','Österreich','IV',25,27,2,2,2.21,2250],
            ['Dario König','Karlsruher SC','Schweiz','RA',23,30,9,10,2.22,2300],
        ];
        $list = match ($ballot['league_id']) {1=>$german,2=>$english,default=>$second};
        if ($ballot['id'] === 7) $list = array_slice($list,2,null,true);
        $nominees=[];
        foreach ($list as $index=>[$name,$club,$nation,$position,$age,$games,$goals,$assists,$grade,$minutes]) {
            $id=count($nominees)+1;
            $owner=$ballot['managers'] ? (['FC Bayern München'=>1,'Chelsea FC'=>2,'Fortuna Düsseldorf'=>3][$club]??0) : 0;
            $nominees[$id]=['id'=>$id,'name_snapshot'=>$name,'details_snapshot'=>$club,
                'owner_id'=>(int)$owner,'other_owner_id'=>0,'reason'=>sprintf('%d Einsätze in der simulierten Ligasaison.', $games),
                'demo_portrait'=>$ballot['league_id']===1 ? $index+1 : null,
                'person'=>compact('club','nation','position','age','games','goals','assists','grade','minutes')];
        }
        return $nominees;
    }

    private static function ballots(int $now): array {
        $data=[
            1=>['Spieler der Saison','liga_spieler_der_saison','active',1,2,true,18],
            2=>['Durchbruch der Saison','liga_durchbruch_v3','active',2,2,true,18],
            3=>['Tor der Saison','liga_tor_v3','upcoming',1,2,true,18],
            4=>['Trainer der Saison','coach_season','upcoming',2,2,true,18],
            5=>['Spieler der Saison','liga_spieler_der_saison','winners',1,1,true,18],
            6=>['Durchbruch der Saison','liga_durchbruch_v3','winners',2,1,true,18],
            7=>['Spieler der Saison · Zwei Manager','liga_spieler_der_saison','active',1,2,true,2],
            8=>['Spieler der Saison · Ein Manager','liga_spieler_der_saison','active',1,2,true,1],
            9=>['Spieler der Saison · Jurywahl','liga_spieler_der_saison','active',1,2,true,0],
            10=>['Spieler der Saison · Vor der Enthüllung','liga_spieler_der_saison','winners',1,2,true,18],
            11=>['Trainer der Saison','coach_season','active',1,2,true,18],
            12=>['Spieler der Saison','liga_spieler_der_saison','active',3,2,true,16],
        ];
        $ballots=[];
        foreach ($data as $id=>[$title,$category,$tab,$league,$season,$ranked,$managers]) {
            [$start,$end]=match($tab) {'active'=>[-1,3],'upcoming'=>[5,10],'winners'=>[-10,-4]};
            $ballots[$id]=['id'=>$id,'title'=>$title,'category'=>$category,'tab'=>$tab,'ranked'=>$ranked,'managers'=>$managers,
                'league_id'=>$league,'league'=>self::LEAGUES[$league],'category_label'=>RmdCommunityAwards::CATEGORIES[$category]??$title,'season_id'=>$season,'scope_label'=>self::LEAGUES[$league],'season'=>self::SEASONS[$season],
                'country'=>$league===2?'England':'Deutschland','audience'=>'league','allow_change'=>true,
                'description'=>'Community-Auszeichnung für herausragende Leistungen in der Saison.',
                'starts_at'=>$now+$start*86400,'ends_at'=>$now+$end*86400,'publish_at'=>$now+($id===10 ? 1 : $end+1)*86400];
        }
        return $ballots;
    }

    private static function previewBallotVisible(array $ballot): bool {
        $scenario=$_SESSION['rmd_award_preview_scenario']??'standard';
        $variant=['two'=>7,'one'=>8,'fallback'=>9,'unrevealed'=>10][$scenario]??1;
        return !in_array($ballot['id'],[1,7,8,9,10],true) || $variant===$ballot['id'];
    }

    private static function awards(DbConnection $db,array $input,int $now): array {
        $ballots=self::ballots(self::clock());
        $artwork=[];
        foreach ($ballots as &$row) {
            $league=$row['league'];
            $artwork[$league]??=FmtvAwardArtwork::forScope($db,'league',0,true,$league);
            $row['trophy']=$artwork[$league][$row['category']]??'';
        }
        unset($row);
        $tab=isset(self::TABS[$input['tab']??''])?$input['tab']:'active';
        $selected=$ballots[(int)($input['id']??0)]??null;
        $tab=$selected['tab']??$tab;
        $filters=['league_id'=>self::LEAGUES,'season_id'=>self::SEASONS,'country'=>['Deutschland'=>'Deutschland','England'=>'England'],
            'category'=>array_column($ballots,'title','category')];
        $values=[];
        foreach ($filters as $field=>$options) {
            $value=$input[$field]??null;
            if (is_string($value) && isset($options[$value])) $values[$field]=$value;
        }
        $list=array_values(array_filter($ballots,static function($ballot)use($tab,$values){
            if ($ballot['tab']!==$tab || !self::previewBallotVisible($ballot)) return false;
            foreach ($values as $key=>$value) if ((string)$ballot[$key]!==$value) return false;
            return true;
        }));
        if (!isset($input['id'])) $selected??=$list[0]??null;
        if (($input['section']??'')==='overview' || (!isset($input['section']) && !isset($input['id']) && !isset($input['tab']))) {
            $open=array_values(array_filter($ballots,static fn($ballot)=>$ballot['tab']==='active' && self::previewBallotVisible($ballot)));
            $votes=[];$voted=[];
            foreach ($open as $ballot) {
                if (isset(self::votes()[$ballot['id']])) $voted[]=$ballot;
                elseif (self::canVote($ballot)) $votes[]=$ballot;
            }
            return ['showGlobalSidebar'=>false,'showDefaultPageHeading'=>false,'awards_ready'=>true,'portalSection'=>'overview',
                'portalOverview'=>RmdAwardPortal::overview($votes,self::events(),[$ballots[5]+['name_snapshot'=>'Jonas Adler']],$voted),
                'portalOpen'=>$open,'award_guest'=>false];
        }
        if (($input['section']??'')==='voting' || (isset($input['tab']) && !isset($input['id']))) {
            $ballots=array_filter($ballots,[self::class,'previewBallotVisible']);
            foreach ($ballots as &$row) {
                $row+=['saved'=>isset(self::votes()[$row['id']]),'eligible'=>self::canVote($row),
                    'nominee_count'=>$row['tab']==='upcoming'?0:count(self::nominees($row)),
                    'public_result'=>$row['tab']==='winners' && $row['publish_at']<=$now];
            }
            unset($row);
            return ['showGlobalSidebar'=>false,'showDefaultPageHeading'=>false,'awards_ready'=>true,'portalSection'=>'ballots',
                'award_guest'=>false,'voteDesk'=>RmdAwardPortal::voteDesk(array_values($ballots),$input)];
        }
        $ranked=$selected && $selected['ranked'];
        $managers=$selected['managers']??0;
        $jury=$selected?['mode'=>$ranked?'Top 3 · 5 / 3 / 1':'Community','ranked'=>$ranked,'community_only'=>!$ranked,
            'electorate'=>$managers,'jury_count'=>$managers<3 ? 3-$managers : 0,'reserve'=>0,'transfer_conflict'=>'both']:null;
        $candidates=[];
        $published=$tab==='winners' && $selected && $now >= $selected['publish_at'];
        $final=null;
        if ($published) {
            $ranks=[[1,2,3],[2,1,3],[1,3,2],[4,2,1],[1,2,4],[1,2,3],[3,4,2],[1,4,2],[2,1,3],[1,3,4],[5,1,3],[1,2,3]];
            $final=RmdRatedLeagueVoting::score(array_values(self::nominees($selected)),$ranks,[]);
        }
        $brand=[];
        if ($selected) {
            $key=$selected['league_id']===1?'bundesliga':'premier_league';
            $brand=$selected['league_id']===3 ? [] : ['logos'=>['img/league-awards-logos/'.$key.'.png']];
        }
        if ($selected && $tab!=='upcoming') {
            $nominees=self::nominees($selected);
            $names=array_values(array_unique(array_column($nominees,'details_snapshot')));
            $placeholders=implode(',',array_fill(0,count($names),'?'));
            $clubs=array_column(RmdCommunityAwards::query($db,"SELECT name,bild FROM verein
                WHERE is_reserve=0 AND nationalteam='0' AND name IN ($placeholders) ORDER BY id DESC",$names),'bild','name');
            foreach ($nominees as $candidate) {
                $candidate['logo_url']=RmdAwardBallotPresentation::image('club',(string)($clubs[$candidate['details_snapshot']]??''));
                $candidate['conflict_reason']=RmdHybridAwards::conflictReason($selected,$candidate,self::VOTERS[self::persona()]['id'],null);
                $candidate['own']=$candidate['conflict_reason']!=='';
                $candidate['winner']=$final && $candidate['id']===$final['winner'];
                if ($final) $candidate['score']=array_column($final['scores'],null,'id')[$candidate['id']];
                $person=$candidate['person'];
                unset($candidate['person'],$candidate['owner_id'],$candidate['other_owner_id']);
                $candidates[]=RmdAwardBallotPresentation::candidate($candidate,$person,$selected['category']);
            }
        }
        if ($final) {
            $order=array_flip(array_column($final['scores'],'id'));
            usort($candidates,static fn($a,$b)=>$order[$a['id']]<=>$order[$b['id']]);
        }
        $ranks=self::votes()[$selected['id']??0]??[];
        $minutes=max(0,(int)ceil((($selected['ends_at']??$now)-$now)/60));
        return ['showGlobalSidebar'=>false,'showDefaultPageHeading'=>false,'awards_ready'=>true,
            'award_tabs'=>self::TABS,'award_tab'=>$tab,'award_active_count'=>count(array_filter($ballots,static fn($ballot)=>$ballot['tab']==='active')),
            'award_filters'=>$filters,'award_filter_values'=>$values,'award_list'=>$list,'award'=>$selected,
            'award_candidates'=>$candidates,'award_guest'=>false,'award_eligible'=>$selected && self::canVote($selected),
            'award_countdown'=>['Tage'=>intdiv($minutes,1440),'Std.'=>intdiv($minutes%1440,60),'Min.'=>$minutes%60],
            'award_jury'=>$jury,'award_final'=>$final,
            'award_personal'=>$ranks[0]??null,'award_personal_ranks'=>$ranks,
            'award_league_ranking'=>$final ? RmdAwardBallotPresentation::ranking($candidates,true) : [],
            'award_rank_fields'=>RmdAwardBallotPresentation::fields($candidates,$ranks),'award_brand'=>$brand,
            'award_trophy'=>$selected['trophy']??'',
            'award_csrf'=>$_SESSION['rmd_award_preview_csrf']??=bin2hex(random_bytes(24))];
    }

    private static function trophy(string $code): string {
        return rtrim(getConfig('context_root'),'/').'/media/fmtv/awards/trophies/'.$code.'.webp';
    }

    private static function events(): array {
        $now=self::clock();
        $events=[
            1=>['title'=>'Bundesliga Awards','scope'=>'league','country'=>'Deutschland','league'=>'Bundesliga','league_id'=>1,'season'=>self::SEASONS[2],'scheduled_at'=>$now+3*86400],
            2=>['title'=>'RMD – The Golden Night','scope'=>'global','season'=>self::SEASONS[1],'scheduled_at'=>$now-7*86400,'broadcast_status'=>'finished','replay'=>true],
            3=>['title'=>'RMD – The Golden Night','scope'=>'global','season'=>self::SEASONS[2],'scheduled_at'=>$now+9*86400],
            4=>['title'=>'Bundesliga Awards','scope'=>'league','country'=>'Deutschland','league'=>'Bundesliga','league_id'=>1,'season'=>self::SEASONS[1],'scheduled_at'=>$now-11*86400,'broadcast_status'=>'finished','replay'=>true],
            5=>['title'=>'RMD – The Golden Night','scope'=>'global','season'=>self::SEASONS[3],'scheduled_at'=>$now-367*86400,'broadcast_status'=>'finished','replay'=>true],
        ];
        $scenario=$_SESSION['rmd_award_preview_scenario']??'standard';
        if (in_array($scenario,['live','partial'],true)) {
            $events[3]['broadcast_status']='live';
            $events[3]['scheduled_at']=$now-3600;
            $events[3]['revealed_count']=$scenario==='partial'?1:0;
        }
        foreach ($events as $id=>&$event) $event=RmdAwardPortal::event($event+['id'=>$id,'show_id'=>0,'hours_left'=>72,
            'season_id'=>[1=>2,2=>1,3=>2,4=>1,5=>3][$id],'award_count'=>[1=>2,2=>7,3=>2,4=>5,5=>1][$id]]);
        unset($event);
        return $events;
    }

    private static function tournamentPlayers(): array {
        $first=['Jonas','Luca','Malik','Nils','Emil','Noah','Adam','Elias','Rafael','Hugo','Saïd','Oscar','Milan','Nico','Ivo'];
        $last=['Adler','Brandt','Seifert','Ahrens','Winter','Falk','Nyman','Vidal','Santos','Moreau','Fernandes','Okafor','Rossi','Bakker','Meier'];
        $clubs=['Borussia Dortmund','Bayer 04 Leverkusen','RB Leipzig','VfB Stuttgart','FC Bayern München','FC Bayern München',
            'Ajax Amsterdam','Olympique Lyon','Atlético Madrid','AS Monaco','Sporting CP','Liverpool FC','AC Mailand','Arsenal FC','FC Zürich'];
        $countries=['Deutschland','Österreich','Deutschland','Dänemark','Deutschland','Schweiz','Schweden','Spanien','Portugal','Frankreich',
            'Marokko','England','Italien','Niederlande','Schweiz'];
        $positions=['MS','OM','RA','IV','ZM','TW','LA','RV','LV','IV','DM','LA','IV','MS','TW'];
        $players=[];
        for ($i=0;$i<30;$i++) {
            $j=$i%count($first);
            $n=$i<15 ? $j : ($j+6)%count($last);
            $position=$positions[$j];
            $goalkeeper=$position==='TW';
            $rating=1.81+($i%11)*0.07;
            $players[]=['id'=>$i+1,'name'=>$first[$j].' '.$last[$n],'player_id'=>0,'user_id'=>0,'team_id'=>$j+1,
                'clubs'=>[$j+1],'club'=>$clubs[$j],'nation'=>$countries[$j],'position'=>$position,'picture'=>'','crest'=>'',
                'demo_portrait'=>$i+1,
                'games'=>28+$i%6,'minutes'=>(28+$i%6)*90-260-$i*9,'goals'=>$goalkeeper?0:($position==='MS'?22-$i%9:2+$i%13),
                'assists'=>$goalkeeper?0:2+$i%12,'grade'=>$rating,'age'=>$i%4===0?19+$i%2:22+$i%10,
                'clean_sheets'=>$goalkeeper?13+$i%5:null,'saves'=>$goalkeeper?94+$i:null,
                'score'=>97-$i*0.53,'criteria'=>['grade'=>100-20*($rating-1),'production'=>91-$i,'team'=>68+$i%13,
                    'cup'=>55+$i%17,'consistency'=>80-$i%19,'final'=>55+$i%27,'fair'=>85+$i%14]];
        }
        return $players;
    }

    private static function previewLineup(array $players): array {
        $lineup=[];
        $used=[];
        foreach (RmdCeremonySelection::FORMATIONS['4-3-3'] as $positions) {
            $line=[];
            foreach ($positions as $position) {
                $player=null;
                foreach ($players as $candidate) {
                    if ($candidate['position']!==$position || isset($used[$candidate['id']])) continue;
                    $used[$candidate['id']]=true;
                    $player=$candidate;
                    break;
                }
                $line[]=compact('position','player');
            }
            $lineup[]=$line;
        }
        return ['formation'=>'4-3-3','lineup'=>$lineup];
    }

    private static function hall(DbConnection $db,array $input,int $now): array {
        $tab=$input['tab']??'overview';
        if (!in_array($tab,['overview','league','global','international','legends','clubs','records','history'],true)) $tab='overview';
        $season=(int)($input['season_id']??2);
        $league=(int)($input['league_id']??self::VOTERS[self::persona()]['league_id']);
        $season=isset(self::SEASONS[$season])?$season:2;
        $league=isset(self::LEAGUES[$league])?$league:1;
        $people=self::tournamentPlayers();
        $clubs=array_values(array_unique(array_column($people,'club')));
        $marks=implode(',',array_fill(0,count($clubs),'?'));
        $crests=array_column(RmdCommunityAwards::query($db,"SELECT name,bild FROM verein
            WHERE is_reserve=0 AND nationalteam='0' AND name IN ($marks) ORDER BY id DESC",$clubs),'bild','name');
        foreach ($people as &$person) $person['crest']=$crests[$person['club']]??'';
        unset($person);
        $make=static function(string $code,string $name,array $person,string $metric,int $ceremony=0): array {
            return ['award_code'=>$code,'award_name'=>$name,'award_icon_url'=>self::trophy($code),
                'player_name'=>$person['name']??'','player_picture'=>'','team_name'=>$person['club']??'','team_logo'=>'',
                'stat_line'=>$metric,'ceremony'=>$ceremony];
        };
        $events=self::events();
        $targetView=$input['section']??'';
        $eventId=(int)($input['ceremony']??2);
        if (!isset($input['ceremony']) && in_array($targetView,['results','jury','detail'],true)) {
            $requestedSeason=(int)($input['cycle']??$input['season_id']??0);
            $requestedLeague=(int)($input['league_id']??0);
            $possibilities=array_filter($events,static fn($event)=>(
                !isset($input['scope']) || $event['scope']===$input['scope'])
                && (!$requestedSeason || $event['season_id']===$requestedSeason)
                && (!$requestedLeague || ($event['league_id']??0)===$requestedLeague));
            foreach ([2,4,5,3,1] as $choice) if (isset($possibilities[$choice])) { $eventId=$choice; break; }
            if (!$possibilities) $eventId=0;
        }
        $selected=$events[$eventId]??null;
        $jury=[];
        foreach (['Deutschland'=>'Spielraum','England'=>'Touchline Review','Frankreich'=>'Le Terrain','Spanien'=>'Área Táctica','Portugal'=>'O Jogo Simulado','Italien'=>'La Tribuna'] as $country=>$newsroom) {
            $index=count($jury);
            $journalist=['id'=>$index+1,'name'=>['Eva Seidel','Jules Morgan','Camille Simon','Rosa Vidal','Inês Lopes','Giulia Neri'][$index],
                'country'=>$country,'newsroom'=>$newsroom,'conflict_club'=>0,'specialization'=>'Leistungsanalyse','demo_portrait'=>31+$index,'flag_symbol'=>RmdAwardPortal::flag($country)];
            $journalist['weights']=RmdCeremonySelection::weights($journalist);
            $jury[]=$journalist;
        }
        $world=RmdCeremonySelection::jury($people,$jury,'ballon_dor');
        $definitions=RmdAwardCatalogue::definitions();
        $extraJury=[];
        foreach ($definitions as $code=>$rule) {
            if (!$rule['enabled'] || $rule['mode']!=='jury' || !in_array($rule['metric'],['goal','coaches'],true)) continue;
            $pool=[];
            foreach (array_slice($people,0,6) as $index=>$person) {
                if ($rule['metric']==='goal') {
                    if ($person['position']==='TW') continue;
                    $person['goal_evidence']=['minute'=>32+7*$index,'opponent'=>$people[$index+1]['club']];
                    $person['stat']='Dokumentiertes Saisontor · '.$person['goal_evidence']['minute'].'. Minute';
                } else {
                    $person['name']=['Mara Stein','Thomas Berger','Elena Ruiz','Henrik Dahl','Clara Weber','Julien Martin'][$index];
                    $person['position']=''; $person['demo_portrait']=31+$index;
                    $person['stat']=(72-3*$index).' Punkte · '.(22-$index).' Siege';
                }
                $pool[]=$person;
            }
            $extraJury[$code]=[HallOfFameService::getAwardDefinitions()[$code]['name'],'jury',RmdCeremonySelection::jury($pool,$jury,$code)];
        }
        $keepers=RmdCeremonySelection::jury(array_values(array_filter($people,static fn($player)=>$player['position']==='TW')),$jury,'yashin');
        $youth=RmdCeremonySelection::jury(array_values(array_filter($people,static fn($player)=>$player['age']<21)),$jury,'kopa');
        $lineup=self::previewLineup($people);
        $german=self::nominees(['league_id'=>1,'id'=>1,'managers'=>18,'category'=>'liga_spieler_der_saison']);
        $english=self::nominees(['league_id'=>2,'id'=>2,'managers'=>18,'category'=>'liga_durchbruch_v3']);
        $leaguePeople=array_values($league===1?$german:($league===2?$english:self::nominees(['league_id'=>3,'id'=>12,'managers'=>16,'category'=>'liga_spieler_der_saison'])));
        $leader=$leaguePeople[0];
        $scorer=$leader;
        $keeper=$german[6];
        $leagueCards=[
            $make('liga_spieler_der_saison','Spieler der Saison',$leader['person']+['name'=>$leader['name_snapshot']],'Ø Note '.number_format($leader['person']['grade'],2,',','.'),$league===1?4:0),
            $make('liga_torschuetzenkoenig','Torschützenkönig',$scorer['person']+['name'=>$scorer['name_snapshot']],$scorer['person']['goals'].' Tore',$league===1?4:0),
        ];
        if ($league===1) $leagueCards[]=$make('liga_bester_torwart','Bester Torwart',$keeper['person']+['name'=>$keeper['name_snapshot']],'16 Spiele zu null',4);
        $historicLeague=$league===1 && $season===1;
        $champion=$make('liga_meister','Meister',['club'=>$german[1]['person']['club']],'74 Punkte',4);
        $historicPlayers=array_slice($people,0,6);
        foreach (array_slice($people,6,9) as $index=>$person) {
            $club=$people[$index%6];
            $historicPlayers[]=array_replace($person,array_intersect_key($club,array_flip(['club','team_id','crest'])));
        }
        foreach ($people as $person) if ($person['position']==='ZM' && count($historicPlayers)===15 && $person['id']>15) {
            $historicPlayers[]=array_replace($person,array_intersect_key($people[3],array_flip(['club','team_id','crest'])));
        }
        $historicLineup=self::previewLineup($historicPlayers);
        $historicLineup['bench']=[];
        $globalCards=[
            $make('ballon_dor','Ballon d’Or',$world['winner'],$world['winner']['points'].' Wahlpunkte',2),
            $make('yashin','Yashin Trophy',$keepers['winner'],$keepers['winner']['points'].' Wahlpunkte',2),
            $make('kopa','Kopa Trophy',$youth['winner'],$youth['winner']['points'].' Wahlpunkte',2),
        ];
        $historicVotes=RmdRatedLeagueVoting::score(array_slice($people,0,6),[[1,2,3],[2,1,4],[1,3,2]],[[2,1,3]]);
        $leagueRank=[];
        foreach ($historicVotes['scores'] as $score) $leagueRank[]=array_replace($people[$score['id']-1],$score);
        $historicPapers=[];
        foreach ([[1,2,3],[2,1,4],[1,3,2],[2,1,3]] as $voter=>$ranks) {
            $profile=$voter===3?$jury[0]:['name'=>['Lena Weber','Daniel Koch','Felix Becker'][$voter],
                'country'=>'Deutschland','flag_symbol'=>RmdAwardPortal::flag('Deutschland')];
            $choices=[];
            foreach ($ranks as $rank=>$id) $choices[]=['id'=>$id,'name'=>$people[$id-1]['name'],'points'=>[5,3,1][$rank]];
            $historicPapers[]=['profile'=>$profile,'type'=>$voter===3?'journalist':'manager','choices'=>$choices];
        }
        $programmes=[
            1=>['liga_meister'=>['Meister','auto',null],'liga_spieler_der_saison'=>['Spieler der Saison','community',null]],
            2=>['ballon_dor'=>['Ballon d’Or','jury',$world],'yashin'=>['Yashin Trophy','jury',$keepers],
                'kopa'=>['Kopa Trophy','jury',$youth],...$extraJury,'weltelf_v2'=>['Weltelf der Saison','eleven',$lineup],
                'gerd_mueller'=>['Gerd Müller Trophy','auto',['winner'=>$people[0],'ranking'=>array_slice($people,0,1)]]],
            3=>['ballon_dor'=>['Ballon d’Or','jury',null],'weltelf_v2'=>['Weltelf der Saison','eleven',null]],
            4=>['liga_meister'=>['Meister','auto',['winner'=>['name'=>$champion['team_name'],'club'=>$champion['team_name'],'crest'=>$crests[$champion['team_name']]??'','team_id'=>1],'ranking'=>[]]],
                'liga_spieler_der_saison'=>['Spieler der Saison','league_vote',['winner'=>$leagueRank[0],'ranking'=>$leagueRank,'ballots'=>$historicPapers]],
                'liga_torschuetzenkoenig'=>['Torschützenkönig','auto',['winner'=>$people[0],'ranking'=>[$people[0]+['stat'=>'22 Tore']]]],
                'liga_bester_torwart'=>['Bester Torwart','auto',['winner'=>$people[5],'ranking'=>[$people[5]+['stat'=>'16 Spiele zu null']]]],
                'liga_elf_v2'=>['Elf der Saison','eleven',$historicLineup]],
            5=>['ballon_dor'=>['Ballon d’Or','jury',RmdCeremonySelection::jury(array_slice($people,1),$jury,'ballon_dor')]],
        ];
        if (($input['scenario']??'')==='partial') $programmes[3]['ballon_dor'][2]=$world;
        $goldenEvent=$events[$input['ceremony']??3]??null;
        if (($goldenEvent['scope']??null)!=='global') $goldenEvent=null;
        $goldenAwards=[];
        foreach ($programmes[($goldenEvent['id']??0)===5?5:2] as $code=>[$label,$mode,$result]) {
            $nominees=$result['ranking']??[];
            usort($nominees,static fn($a,$b)=>strnatcasecmp($a['name'],$b['name']));
            $nominees=array_map(static fn($person)=>RmdAwardPortal::person(RmdAwardPortal::nomineeSnapshot($person)+['demo_portrait'=>$person['demo_portrait']??null]),$nominees);
            $released=in_array($goldenEvent['id']??0,[2,5],true) || (($goldenEvent['revealed_count']??0) && $code==='ballon_dor');
            $goldenAwards[]=compact('code','label','mode','nominees')+['trophy'=>'media/fmtv/awards/trophies/'.$code.'.webp',
                'jurors'=>$released?count($result['ballots']??[]):null,'released_at'=>$released?$goldenEvent['scheduled_at']:0];
        }
        if (($input['section']??'')==='lineups' && !isset($input['ceremony'])) $input['award']='weltelf_v2';
        $programme=[];
        $details=null;
        $ballots=[];
        $request=$input['award']??$input['category']??'';
        $juryView=($input['section']??'')==='jury';
        if ($request==='' && in_array($input['section']??'',['jury','results'],true)) {
            foreach ($programmes[$eventId]??[] as $code=>[$label,$mode,$result]) {
                if ($result && (!$juryView || !empty($result['ballots']))) { $request=$code; break; }
            }
        }
        $validContext=$selected && (!isset($input['scope']) || $input['scope']===$selected['scope'])
            && (!isset($input['cycle']) || (int)$input['cycle']===(int)$selected['season_id'])
            && (!in_array($targetView,['results','jury','detail'],true) || !isset($input['season_id']) || (int)$input['season_id']===$selected['season_id'])
            && (!isset($input['league_id'], $input['ceremony']) || (int)$input['league_id']===(int)($selected['league_id']??0));
        if (!$validContext) $selected=null;
        foreach ($validContext ? ($programmes[$eventId]??[]) : [] as $code=>[$label,$mode,$result]) {
            $paperCount=count($result['ballots']??[]);
            if ($juryView && !$paperCount) continue;
            $item=compact('code','label','mode')+['released_at'=>$result?$selected['scheduled_at']:0,
                'trophy'=>ltrim(parse_url(self::trophy($code),PHP_URL_PATH),'/'),'paper_count'=>$paperCount,
                'nominee_count'=>isset($result['ranking']) ? count($result['ranking']) : null,
                'winner'=>!empty($result['winner']) ? RmdAwardPortal::person($result['winner']) : null];
            $item['trophy']=substr($item['trophy'],strpos($item['trophy'],'media/'));
            $programme[]=$item;
            if ($result && $code===$request) {
                $ballots=$result['ballots']??[];
                unset($result['ballots']);
                $details=$item+['icon'=>self::trophy($code),'result'=>RmdAwardPortal::lineupPeople($result),'lineupStats'=>RmdAwardPortal::lineupStats($result),'summary'=>RmdAwardPortal::result($result,$ballots,$mode==='jury')];
            }
        }
        $nominationData=[];
        if (($input['section']??'')==='nominees') {
            $editions=[];
            $sources=[];
            foreach (self::ballots(self::clock()) as $row) {
                if ($row['starts_at']>$now || !self::previewBallotVisible($row)) continue;
                $key='liga-'.$row['id'];
                $editions[]=$row+['label'=>$row['title'],'code'=>$row['category'],'key'=>$key,'kind'=>'league'];
                foreach (self::nominees($row) as $candidate) {
                    $sources[$key][]=$candidate['person']+['name'=>$candidate['name_snapshot'],'reason'=>$candidate['reason'],
                        'demo_portrait'=>$candidate['demo_portrait']??null];
                }
            }
            foreach ([3,2] as $editionId) {
                foreach ($goldenAwards as $award) {
                    if (!$award['nominees']) continue;
                    $key='gala-'.$editionId.'-'.$award['code'];
                    $editions[]=['key'=>$key,'id'=>$editionId,'code'=>$award['code'],'label'=>$award['label'],'league'=>'',
                        'season'=>$events[$editionId]['season'],'season_id'=>$editionId===3?2:1,'country'=>'','league_id'=>0,'kind'=>'global'];
                    $sources[$key]=$award['nominees'];
                }
            }
            if (($input['scenario']??'')==='empty') $editions=[];
            $nominationData=RmdAwardNominees::selection($editions,$input);
            $chosen=$nominationData['selected'];
            $nominationData['candidates']=$chosen ? RmdAwardNominees::present($sources[$chosen['key']],$chosen['code']) : [];
        }
        $section=RmdAwardPortal::section($input) ?: (isset($input['ceremony']) || $request!==''?'results':'hall');
        $competitions=['ucl'=>'Champions League','uel'=>'Europa League'];
        $competition=$input['competition']??'ucl';
        $competitionLabel=$competitions[$competition]??$competitions['ucl'];
        $seasonArchive=[];
        foreach ($events as $event) {
            if ($event['season']!==self::SEASONS[$season]) continue;
            $count=count($programmes[$event['id']]??[]);
            $released=count(array_filter($programmes[$event['id']]??[],static fn($item)=>$item[2]!==null));
            $seasonArchive[]=$event+['awards'=>$count,'released'=>$released,'league_id'=>0];
        }
        $gallery=[];
        $chronicle=[];
        $countries=[];
        $awardCounts=[];
        foreach ([2,4,5] as $id) {
            foreach ($programmes[$id] as $code=>[$label,$mode,$result]) {
                if (empty($result['winner']) && empty($result['lineup'])) continue;
                $name=$events[$id]['season'];
                $chronicle[$name]=1+($chronicle[$name]??0);
                $awardCounts[$code]=1+($awardCounts[$code]??0);
                if (empty($result['winner'])) continue;
                $winner=RmdAwardPortal::person($result['winner']);
                if (!empty($winner['nation'])) $countries[$winner['nation']]=1+($countries[$winner['nation']]??0);
                $gallery[]=['winner'=>$winner,'ceremony'=>$id,'label'=>$label,'code'=>$code,'season'=>$name];
            }
        }
        arsort($countries);
        $portalRecords=['chronicle'=>array_map(static fn($season,$total)=>compact('season','total'),array_keys($chronicle),array_values($chronicle)),
            'countries'=>array_map(static fn($name,$total)=>compact('name','total')+['flag'=>RmdAwardPortal::flag($name)],array_keys($countries),array_values($countries))];
        $portalCatalogue=[];
        $historyByCode=array_column(array_reverse($gallery),null,'code');
        $art=FmtvAwardArtwork::forScope($db,'league',0,true,self::LEAGUES[$league]);
        $globalArt=FmtvAwardArtwork::forScope($db,'global',0,true);
        $leagueCatalogue=RmdAwardCeremony::studioCatalogue('league',['awards'=>RmdAwardCatalogue::definitions()]);
        $leagueEvent=$events[$historicLeague?4:1];
        $leagueProgramme=[];
        if ($league===1 && ($season===1 || $season===2)) {
            foreach ($programmes[$leagueEvent['id']] as $code=>[$label,$mode,$result]) {
                $leagueProgramme[]=['ceremony'=>$leagueEvent['id'],'title'=>$leagueEvent['title'],'scheduled_at'=>$leagueEvent['scheduled_at'],
                    'mode'=>$mode,'code'=>$code,'label'=>$label,'released_at'=>$result?$leagueEvent['scheduled_at']:0,
                    'nominee_count'=>isset($result['ranking'])?count($result['ranking']):null,
                    'winner'=>!empty($result['winner'])?RmdAwardPortal::person($result['winner']):null];
            }
            if (!$historicLeague) {
                foreach (['liga_elf_v2'=>'Elf der Saison','liga_bester_torwart'=>'Bester Torwart'] as $code=>$label) {
                    $leagueProgramme[]=['ceremony'=>1,'title'=>$leagueEvent['title'],'scheduled_at'=>$leagueEvent['scheduled_at'],
                        'mode'=>$leagueCatalogue[$code]['mode'],'code'=>$code,'label'=>$label,'released_at'=>0];
                }
            }
        }
        foreach (HallOfFameService::getAwardDefinitions() as $code=>$definition) {
            $file=RmdAwardPortal::catalogueTrophy($code,$definition,$globalArt,$art);
            $portalCatalogue[]=['code'=>$code,'name'=>$definition['name'],'scope'=>$definition['scope']??'',
                'total'=>$awardCounts[$code]??0,'trophy'=>is_file(BASE_FOLDER.'/'.$file)?$file:'',
                'latest'=>isset($historyByCode[$code]) ? $historyByCode[$code]+['name'=>$historyByCode[$code]['winner']['name']] : null];
        }
        $archive=['totals'=>['awards'=>array_sum($awardCounts),'players'=>count(array_unique(array_filter(array_column(array_column($gallery,'winner'),'name')))),'clubs'=>count(array_unique(array_filter(array_column(array_column($gallery,'winner'),'club')))),'seasons'=>count($chronicle)],
            'leaders'=>['players'=>[['name'=>$world['winner']['name'],'wins'=>2]],'clubs'=>[['name'=>$world['winner']['club'],'wins'=>2,'picture'=>$world['winner']['crest']??'','league_wins'=>1,'global_wins'=>1]]],
            'gallery'=>$gallery];
        return ['featureDisabled'=>false,'season_id'=>$season,'league_id'=>$league,'tab'=>$tab,'portalSection'=>$section==='hall' && in_array($tab,['league','records'],true)?$tab:$section,
            'goldenEvent'=>$goldenEvent,'goldenAwards'=>$goldenAwards,
            'goldenPodium'=>(in_array($goldenEvent['id']??0,[2,5],true) || !empty($goldenEvent['revealed_count'])) ? RmdAwardPortal::result($podiumResult=$programmes[($goldenEvent['id']??0)===5?5:2]['ballon_dor'][2],$podiumResult['ballots'],true)['ranking'] : [],'nominationData'=>$nominationData,
            'lineupOptions'=>[['ceremony'=>2,'code'=>'weltelf_v2','label'=>'Weltelf der Saison','season'=>self::SEASONS[1]],
                ['ceremony'=>4,'code'=>'liga_elf_v2','label'=>'Elf der Saison','season'=>self::SEASONS[1],'league'=>'Bundesliga']],
            'portalArchive'=>($input['scenario']??'')==='empty'?[]:$archive,
            'recordTab'=>in_array($input['records']??null,['overview','players','managers','clubs','countries','awards'],true)?$input['records']:'overview',
            'portalCatalogue'=>$portalCatalogue,'seasonArchive'=>$seasonArchive,'portalRecords'=>$portalRecords,
            'seasons'=>array_map(static fn($id,$name)=>compact('id','name'),array_keys(self::SEASONS),array_values(self::SEASONS)),
            'leagues'=>[['league_id'=>1,'league_name'=>self::LEAGUES[1]],['league_id'=>2,'league_name'=>self::LEAGUES[2]],['league_id'=>3,'league_name'=>self::LEAGUES[3]]],
            'leagueBrand'=>$league===3?[]:['logos'=>['img/league-awards-logos/'.($league===1?'bundesliga':'premier_league').'.png']],
            'leagueProgramme'=>$leagueProgramme,
            'leagueHistory'=>$league===1?array_map(static fn($row)=>$row+['trophy'=>$art[$row['code']]??''],array_values(array_filter($gallery,static fn($row)=>$row['ceremony']===4))):[],
            'leagueLineup'=>$historicLeague?RmdAwardPortal::lineupPeople($historicLineup):null,
            'leagueVoting'=>array_values(array_map(static function($item)use($programmes,$historicLeague) {
                $result=$historicLeague?($programmes[4][$item['category']][2]??null):null;
                return $item+['can_vote'=>self::canVote($item),'nominee_count'=>$item['tab']==='upcoming'?null:count(self::nominees($item)),
                    'published'=>!empty($result['winner'])?['winner'=>RmdAwardPortal::person($result['winner'])]:null];
            },array_filter(self::ballots(self::clock()),static fn($item)=>$item['league_id']===$league && $item['season_id']===$season && self::previewBallotVisible($item)))),
            'leagueArt'=>$art,
            'leagueCatalogue'=>array_values(array_map(static fn($rule,$code)=>$rule+['code'=>$code,'trophy'=>$art[$code]??''],
                $leagueCatalogue,array_keys($leagueCatalogue))),
            'selectedLeagueName'=>self::LEAGUES[$league],'entriesLeague'=>$historicLeague?[$champion,...$leagueCards]:[],'entriesLeagueCards'=>$historicLeague?$leagueCards:[],
            'entryLeagueChampion'=>$historicLeague?$champion:null,'entriesGlobal'=>$season===1?$globalCards:[],
            'competition'=>$competition,'selectedCompetitionLabel'=>$competitionLabel,
            'internationalCompetitions'=>array_map(static fn($id,$label)=>compact('id','label'),array_keys($competitions),array_values($competitions)),
            'internationalAwardCards'=>[],'entryInternationalWinner'=>$make('klub_des_jahres',$competitionLabel.'-Sieger',['club'=>'Atlético Madrid'],'Finale · 2:1'),
            'historySeasons'=>[['season_id'=>1,'name'=>self::SEASONS[1]],['season_id'=>2,'name'=>self::SEASONS[2]]],
            'recordCategories'=>[['code'=>'ballon_dor','name'=>'Ballon d’Or'],['code'=>'liga_meister','name'=>'Meister']],
            'recordMap'=>['ballon_dor'=>1,'liga_meister'=>1],
            'awardCeremony'=>['eventFilters'=>RmdAwardPortal::eventFilters($events),'next'=>$events[1],'events'=>array_values($events),'selected'=>$selected,'awards'=>$programme,'details'=>$details,'ballots'=>$ballots]];
    }

    private static function player(array $person): array {
        $groups=[
            ['award_name'=>"Ballon d’Or",'icon_url'=>self::trophy('ballon_dor'),'win_count'=>2,'summary_stat_line'=>'412 Wahlpunkte · Testsaison 2'],
            ['award_name'=>'Spieler der Saison','icon_url'=>self::trophy('liga_spieler_der_saison'),'win_count'=>1,'summary_stat_line'=>'Ø Note 1,62 · Testsaison 1'],
        ];
        return ['profile'=>['theme'=>'','ready'=>true,'logged'=>true,'tab'=>'awards','tabs'=>['awards'=>'Auszeichnungen'],
            'visible'=>array_fill_keys(['name','image','nationality','main_position','club','awards'],true)
                +array_fill_keys(['age','birthday','character','foot','height','loan_status','market_history','market_value','number',
                    'overall','potential','statistics'],false),
            'actions'=>array_fill_keys(['contract','language','transfer','watch'],false),'values'=>[]],
            'player'=>['player_id'=>0,'player_firstname'=>$person['vorname'],'player_lastname'=>$person['nachname'],
                'player_picture'=>$person['picture'],'player_nationality'=>$person['nation'],'player_position_main'=>$person['position_main'],
                'team_name'=>$person['club']],
            'pp_team_logo'=>$person['crest'],
            'hofAwardProfile'=>['sections'=>[['groups'=>$groups]]],
            'profileAwards'=>[
                ['page'=>'halloffame','args'=>'award_preview=1&ceremony=2&award=ballon_dor#award-ergebnis','title'=>"Ballon d’Or",'season'=>self::SEASONS[2],'club'=>$person['club'],'name'=>''],
                ['page'=>'awards-center','args'=>'award_preview=1&id=5','title'=>'Spieler der Saison','season'=>self::SEASONS[1],'club'=>$person['club'],'name'=>''],
            ]];
    }
}
