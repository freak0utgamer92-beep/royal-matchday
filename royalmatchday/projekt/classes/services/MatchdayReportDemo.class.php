<?php

/** Reproducible fictional fixtures for the administrator's report previews. */
final class MatchdayReportDemo {
    public const CLUBS = [
        'FC Eichenhafen', 'SV Morgenfeld', 'TuS Silberbrück', 'SC Birkenau-West',
        'VfL Windtal', 'TSV Falkenried', 'SG Rosenwerder', 'FC Kupferhain',
        'SV Quellenfels', 'SC Abendmünde', 'VfB Lindenort', 'TSV Nebelbach',
        'FC Seewinkel', 'SG Auenkrone', 'SV Nordquell', 'TuS Grafenheide',
        'SC Wolkenfurt', 'VfL Sonnenweide',
    ];

    public const SCENARIOS = ['opening'=>'Saisonauftakt','league'=>'Spieltag während der Saison','events'=>'Spieltag mit vielen Toren'];

    public static function sessionReports(int $admin): array {
        return $_SESSION['rmd_matchday_test'][$admin]??[];
    }

    public static function renderSaved(WebSoccer $website,array $report): string {
        return self::render($website,$report['review'],-1,'','',$report['scenario'],$report['edits'],$report['title'],$report['intro']);
    }

    public static function render(WebSoccer $website, bool $review, int $editedMatch = -1, string $headline = '', string $body = '', string $scenario = 'opening', array $edits = [], string $title = '', string $introText = '', ?string $assetBase = null): string {
        $name = 'Fiktive Nordliga';
        $day = $scenario==='opening'?1:($scenario==='league'?5:7);
        $round = $day.'. Spieltag';
        $root = rtrim($assetBase??(string)$website->getConfig('context_root'),'/').'/';
        $logo = 'img/assets/matchday-demo/nordliga.png';
        $clubLogo=static fn(int $team): string => $root.'img/assets/matchday-demo/club-'.($team+1).'.png';
        $cover = $root.'img/assets/stadium/asset_stadium_default_large_night.webp';
        $markers = LeagueTablePresentationService::buildMarkersForLevel(1,18,3,true);
        $previousRanks = $highlights = $next = $matches = [];
        $standings = array_map(static fn(string $club): array => [
            'name'=>$club, 'logo_url'=>null, 'played'=>0, 'wins'=>0, 'draws'=>0, 'losses'=>0,
            'gf'=>0, 'ga'=>0, 'gd'=>0, 'pts'=>0, 'form'=>[],
        ], self::CLUBS);
        $scorers = [
            'Jaron Eichenroth', 'Mika Sanderow', 'Enno Silbert', 'Loris Birkenhorst',
            'Tarek Windner', 'Nilo Falkert', 'Levin Rosenbruch', 'Samir Kupferling',
            'Ivo Quellmann', 'Arian Abendroth', 'Janis Lindenau', 'Marek Nebelstein',
            'Dario Seefeldt', 'Kian Auenwald', 'Luan Nordberg', 'Nuri Grafental',
            'Elias Wolkenhain', 'Ruben Sonnacker',
        ];
        $results = $scenario==='events'?['AHHAAH','AHHH','AAHHH','HAHA','AAAA','HHHH','AHAHHA','HHAHH','HAAHAA']:['HAHAH','A','HH','HA','AAA','','AHH','HHAH','HAH'];
        $minutes = [8, 24, 49, 73, 90];
        $minutes[] = 94;
        $goals = 0;
        $audience = 0;
        $record = static function(array &$table,int $home,int $away,int $h,int $a): void {
            foreach ([$home=>[$h,$a],$away=>[$a,$h]] as $team=>[$scored,$conceded]) {
                $row=&$table[$team];
                $row['played']++;
                $row['wins']+=(int)($scored>$conceded);
                $row['draws']+=(int)($scored===$conceded);
                $row['losses']+=(int)($scored<$conceded);
                $row['gf']+=$scored;
                $row['ga']+=$conceded;
                $row['gd']=$row['gf']-$row['ga'];
                $row['pts']=3*$row['wins']+$row['draws'];
                $row['form']=array_slice([...$row['form'],$scored>$conceded?'S':($scored===$conceded?'U':'N')],-5);
            }
        };
        foreach ($standings as $team=>&$standing) {
            $standing['logo_url']=$clubLogo($team);
            $standing['rank_key']=$team+1;
        }
        unset($standing);
        for ($previous=1;$previous<$day;$previous++) {
            for ($game=0;$game<9;$game++) {
                $record($standings,$game*2,($game*2+1+$previous*2)%18,($game+$previous)%4,($game*2+$previous)%3);
            }
        }
        if ($day>1 && $review) {
            $before=$standings;
            usort($before,static fn(array $a,array $b): int => $b['pts']<=>$a['pts'] ?: $b['gd']<=>$a['gd'] ?: $b['gf']<=>$a['gf'] ?: strcmp($a['name'],$b['name']));
            foreach ($before as $position=>$row) $previousRanks[$row['rank_key']]=$position+1;
        }
        $discipline=['yellow_cards'=>0,'red_cards'=>0,'penalties'=>0,'var_decisions'=>0];
        foreach ($results as $game => $sequence) {
            $home = $game * 2;
            $away = $home + 1;
            $homeGoals = substr_count($sequence, 'H');
            $awayGoals = substr_count($sequence, 'A');
            $date=strtotime('2026-10-10 15:30 Europe/Berlin')+($day-1)*604800;
            $fixture = [
                'home_name'=>self::CLUBS[$home], 'guest_name'=>self::CLUBS[$away],
                'berechnet'=>$review ? '1' : '0', 'home_tore'=>$homeGoals, 'gast_tore'=>$awayGoals,
                'datum'=>$date,
            ];
            $fixtures[] = $fixture;
            $lines = [];
            $homeScore = $awayScore = 0;
            $halftime = '0:0';
            foreach (str_split($sequence) as $goal => $side) {
                if ($side === 'H') $homeScore++;
                else $awayScore++;
                $team=$side==='H'?$home:$away;
                if ($minutes[$goal]<=45) $halftime="$homeScore:$awayScore";
                $lines[] = sprintf('%d. Minute %d:%d %s%s', $minutes[$goal], $homeScore, $awayScore,$scorers[$team],
                    $goal%2===0?' (Vorlage: Alex '.explode(' ',$scorers[$team],2)[1].')':'');
            }
            $attendance = 10900 + $game*1100;
            $events=['yellow_cards'=>3+$game%3,'red_cards'=>(int)($game===2),'penalties'=>(int)($game===4),'var_decisions'=>(int)($game===0 || $game===4)];
            foreach ($events as $key=>$value) $discipline[$key]+=$value;
            $matches[] = [
                'home_name'=>self::CLUBS[$home], 'away_name'=>self::CLUBS[$away],
                'home_logo_url'=>$clubLogo($home),'away_logo_url'=>$clubLogo($away),
                'match_datetime'=>date('d.m.Y · H:i',$date), 'score'=>$review ? "$homeGoals:$awayGoals" : '',
                'halftime'=>$review?$halftime:'',
                'home_standing'=>null, 'away_standing'=>null,
                'postgame_detail_lines'=>$review ? ($lines ?: ['In dieser Begegnung fielen keine Tore.']) : [],
                'discipline'=>$review?$events:[],
            ];
            $next[] = [
                'home_name'=>self::CLUBS[$home], 'away_name'=>self::CLUBS[($away+2)%count(self::CLUBS)],
                'home_logo_url'=>$clubLogo($home), 'away_logo_url'=>$clubLogo(($away+2)%18), 'date_label'=>date('d.m.Y · H:i',$date+604800).' Uhr',
            ];
            if (!$review) continue;
            $goals += $homeGoals + $awayGoals;
            $audience += $attendance;
            $record($standings,$home,$away,$homeGoals,$awayGoals);
        }
        usort($standings, static fn(array $a, array $b): int => $b['pts'] <=> $a['pts']
            ?: $b['gd'] <=> $a['gd'] ?: $b['gf'] <=> $a['gf'] ?: strcmp($a['name'],$b['name']));
        foreach ($standings as $index => &$standing) $standing['rank'] = $index+1;
        unset($standing);
        $byClub=array_column($standings,null,'name');
        if ($editedMatch>=0) $edits[$editedMatch]=['heading'=>$headline,'text'=>$body];
        foreach ($matches as $game=>&$match) {
            foreach (['home','away'] as $side) {
                $match[$side.'_standing']=$byClub[$match[$side.'_name']];
                $match[$side.'_form']=$match[$side.'_standing']['form'];
            }
            $match+=MatchdayReport::narrative($match+$fixtures[$game],$review);
            foreach (['heading','text'] as $field) if (!empty($edits[$game][$field])) $match[$field]=$edits[$game][$field];
        }
        unset($match);
        $news = ['fictional'=>true, 'title'=>$title?:$round.' · '.$matches[0]['heading'],'season'=>'Saison 2026/27','author'=>'Testredaktion'];
        $intro = [$introText?:($review
            ? $goals.' Tore in neun Spielen. '.$standings[0]['name'].' führt die Nordliga nach der Runde mit '.$standings[0]['pts'].' Punkten an.'
            : 'Neun Begegnungen stehen am '.$round.' an. '.$matches[0]['heading'].'.')];
        $metrics = $review ? ['matches'=>count($fixtures),'goals'=>$goals,'audience'=>$audience]+$discipline : [];
        $highlights = $review ? MatchdayReport::highlights($matches,$standings) : [];
        $nextTitle = 'Nächster Spieltag · '.($day+1).'. Spieltag';
        $leaderGame=array_values(array_filter($next,static fn(array $game): bool => in_array($standings[0]['name'],[$game['home_name'],$game['away_name']],true)))[0]??null;
        $after = $review && $leaderGame ? ['Für Tabellenführer '.$standings[0]['name'].' folgt das Spiel '.$leaderGame['home_name'].' gegen '.$leaderGame['away_name'].'.'] : [];
        if (!$review) $next = [];
        return MatchdayReport::renderArticle($website,compact('news','review','fixtures','matches','name','round',
            'root','logo','cover','intro','standings','previousRanks','markers','metrics','highlights','next','nextTitle','after'));
    }
}
