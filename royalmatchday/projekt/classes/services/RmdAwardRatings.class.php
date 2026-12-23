<?php

require_once __DIR__.'/RmdAwardCatalogue.class.php';

final class RmdAwardRatings {
    public static function ready(DbConnection $db): bool {
        return (bool)RmdCommunityAwards::query($db,"SHOW TABLES LIKE 'rmd_award_cycle_policy'");
    }

    public static function policy(DbConnection $db,int $cycle,array $config,bool $freeze=false): ?array {
        if (!self::ready($db)) return null;
        $query=static fn($sql,$args=[])=>RmdCommunityAwards::query($db,$sql,$args);
        $existing=$query('SELECT policy FROM rmd_award_cycle_policy WHERE cycle_id=?',[$cycle])[0]??null;
        if ($existing) return RmdAwardCeremony::decode($existing['policy']);
        if (empty($config['rating_from_cycle']) || $cycle<(int)$config['rating_from_cycle']
            || $query('SELECT id FROM rmd_ceremony WHERE cycle_id=? LIMIT 1',[$cycle])) return null;
        $policy=self::draftPolicy($config);
        $policy['age_cutoff']=(int)($query('SELECT start_date FROM season_cycle WHERE id=?',[$cycle])[0]['start_date']??0);
        unset($policy['revision']);
        $policy['revision']=hash('sha256',RmdAwardCeremony::encode($policy));
        if (!$freeze) return $policy;
        $query('INSERT IGNORE INTO rmd_award_cycle_policy VALUES (?,?,?)',[$cycle,RmdAwardCeremony::encode($policy),time()]);
        return RmdAwardCeremony::decode($query('SELECT policy FROM rmd_award_cycle_policy WHERE cycle_id=?',[$cycle])[0]['policy']);
    }

    public static function draftPolicy(array $config): array {
        $policy=['version'=>RmdAwardCatalogue::VERSION,'awards'=>RmdAwardCatalogue::definitions(),
            'jury_minimum'=>(int)($config['rating_jury_minimum']??10),'formation'=>$config['formation'],
            'leagues'=>$config['rating_leagues']??null,
            'matrices'=>RmdAwardCatalogue::MATRICES,'coefficients'=>$config['rating_coefficients']??[]];
        foreach ($config['rating_awards']??[] as $code=>$rule) {
            if (isset($policy['awards'][$code])) $policy['awards'][$code]=array_replace($policy['awards'][$code],$rule);
        }
        foreach ($config['rating_matrices']??[] as $group=>$weights) {
            if (isset($policy['matrices'][$group])) $policy['matrices'][$group]=$weights;
        }
        $policy['revision']=hash('sha256',RmdAwardCeremony::encode($policy));
        return $policy;
    }

    public static function weights($values,array $defaults): array {
        if (!is_array($values) || array_diff_key($values,$defaults) || array_diff_key($defaults,$values)) {
            throw new DomainException('Bitte alle Bewertungskriterien angeben.');
        }
        $weights=[];
        foreach ($defaults as $key=>$_) $weights[$key]=self::number($values[$key],0,100);
        if (array_sum($weights)!==100) throw new DomainException('Die Gewichtung muss 100 Prozent ergeben.');
        return $weights;
    }

    public static function forLeague(?array $policy,int $league): ?array {
        if ($league && isset($policy['leagues']) && !in_array($league,$policy['leagues'],true)) return null;
        return $policy;
    }

    public static function number($value,int $min,int $max): int {
        $int=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]);
        if ($int===false) throw new DomainException('Bitte die zulässigen Bewertungsgrenzen beachten.');
        return $int;
    }

    public static function save(DbConnection $db,array $input): void {
        if (!self::ready($db)) throw new DomainException('Bitte die Migration für den Award-Katalog anwenden.');
        $config=RmdAwardCeremony::config($db);
        $group=$input['matrix_group']??'';
        $code=$input['rating_code']??'';
        if (!is_string($group) || !is_string($code)) throw new DomainException('Ungültige Award-Auswahl.');
        if ($group!=='') {
            $defaults=RmdAwardCatalogue::MATRICES[$group]??null;
            if (!$defaults) throw new DomainException('Unbekannte Positionsgruppe.');
            $config['rating_matrices'][$group]=self::weights($input['weights']??null,$defaults);
        } elseif ($code!=='') {
            $rule=RmdAwardCatalogue::definitions()[$code]??null;
            if (!$rule) throw new DomainException('Unbekannte Auszeichnung.');
            $data=['enabled'=>isset($input['rating_enabled']) && $rule['metric']!=='unavailable'];
            if ($rule['metric']!=='legacy' && $rule['metric']!=='unavailable') {
                $positions=$input['positions']??[];
                $allowed=array_merge(...array_values(RmdAwardCatalogue::GROUPS));
                if (!is_array($positions) || array_filter($positions,static fn($value)=>!is_string($value))
                    || array_diff($positions,$allowed) || ($rule['positions'] && !$positions)) {
                    throw new DomainException('Bitte gültige Einsatzpositionen wählen.');
                }
                $mode=$input['mode']??'';
                $modes=self::modes($rule);
                if (!is_string($mode) || !isset($modes[$mode])) throw new DomainException('Ungültiges Vergabeverfahren.');
                $competition=$input['competition']??'';
                if (!in_array($competition,($rule['scope']==='league'||$rule['metric']==='golden_shoe')?['liga']:['pflicht','liga'],true)) {
                    throw new DomainException('Ungültiger Wettbewerb.');
                }
                $data+=['positions'=>array_values(array_unique($positions)),'mode'=>$mode,'competition'=>$competition];
                foreach (['minutes'=>[0,12000],'max_age'=>[0,99],'league_pct'=>[0,100],'position_pct'=>[0,100],
                    'limit'=>[1,30],'appearances'=>[0,90]] as $key=>[$min,$max]) {
                    $data[$key]=self::number($input[$key]??null,$min,$max);
                }
                if ($rule['weights']) $data['weights']=self::weights($input['weights']??null,$rule['weights']);
            }
            $config['rating_awards'][$code]=$data;
        } else {
            $from=self::number($input['rating_from_cycle']??null,0,2147483647);
            if ($from && $from!==(int)$config['rating_from_cycle'] && !RmdCommunityAwards::query($db,"SELECT C.id FROM season_cycle C
                WHERE C.id=? AND C.status IN ('active','setup') AND NOT EXISTS
                (SELECT 1 FROM rmd_ceremony E WHERE E.cycle_id=C.id) AND NOT EXISTS
                (SELECT 1 FROM saison S WHERE S.season_cycle_id=C.id AND S.beendet='1')",[$from])) {
                throw new DomainException('Bitte einen Saisonzyklus ohne begonnenen Ligaabschluss auswählen.');
            }
            $config['rating_from_cycle']=$from;
            $config['rating_jury_minimum']=self::number($input['rating_jury_minimum']??null,3,100);
            $coefficients=[];
            $values=$input['coefficients']??[];
            $active=$input['rating_leagues']??[];
            if (!is_array($values) || !is_array($active)) throw new DomainException('Ungültige Liga-Auswahl.');
            $leagues=[];
            foreach (RmdCommunityAwards::query($db,'SELECT id FROM liga WHERE is_reserve=0') as $row) {
                $value=self::number($values[$row['id']]??0,0,4);
                if ($value===1) throw new DomainException('Bitte eine Ligaklasse von A bis C wählen.');
                if ($value) $coefficients[(int)$row['id']]=$value;
                if (isset($active[$row['id']])) $leagues[]=(int)$row['id'];
            }
            $config['rating_coefficients']=$coefficients;
            $config['rating_leagues']=$leagues;
        }
        $json=RmdAwardCeremony::encode($config);
        RmdCommunityAwards::query($db,'INSERT INTO rmd_ceremony_policy VALUES (1,?) ON DUPLICATE KEY UPDATE config=?',[$json,$json]);
    }

    public static function modes(array $rule): array {
        if ($rule['mode']==='eleven') return ['eleven'=>'Berechnete Mannschaft'];
        $modes=['auto'=>'Automatisch'];
        if ($rule['scope']==='global') $modes['jury']='Journalistenjury';
        if (isset(RmdRatedLeagueVoting::CATEGORIES[$rule['code']]) || $rule['code']==='coach_season') $modes['community']='Top-3-Abstimmung';
        return $modes;
    }

    public static function season(DbConnection $db,int $cycle,int $season,int $league,array $policy,bool $leagueOnly=false): array {
        $query=static fn($sql,$args=[])=>RmdCommunityAwards::query($db,$sql,$args);
        $row=$query('SELECT start_date FROM season_cycle WHERE id=?',[$cycle])[0]??[];
        $clubs=$query("SELECT sides.club,COUNT(*) AS matches FROM (
            SELECT M.home_verein AS club FROM spiel M JOIN saison S ON S.id=M.saison_id
            WHERE S.season_cycle_id=? AND (?=0 OR (S.id=? AND M.liga_id=?)) AND M.spieltyp='Ligaspiel'
            UNION ALL
            SELECT M.gast_verein FROM spiel M JOIN saison S ON S.id=M.saison_id
            WHERE S.season_cycle_id=? AND (?=0 OR (S.id=? AND M.liga_id=?)) AND M.spieltyp='Ligaspiel'
            ) sides GROUP BY sides.club",[$cycle,$league,$season,$league,$cycle,$league,$season,$league]);
        $games=$clubs?max(array_column($clubs,'matches')):0;
        $rows=HallOfFameService::ceremonyPlayerRows($db,$season,$league,true,true,$leagueOnly,false);
        $scorers=HallOfFameService::ceremonyPlayerRows($db,$season,$league,false,true,$leagueOnly,false);
        return ['positions'=>self::positionRows($rows,$policy['matrices']),'scorers'=>array_column($scorers,null,'player_id'),
            'games'=>(int)$games,'club_games'=>array_column($clubs,'matches','club'),
            'date'=>$policy['age_cutoff']??(int)($row['start_date']??0)];
    }

    private static function ratio(array $row,string $num,string $den): ?float {
        return isset($row[$num],$row[$den]) && $row[$den]>0 ? $row[$num]/$row[$den] : null;
    }

    private static function per90(array $row,string $key): ?float {
        return isset($row[$key]) ? $row[$key]*90/$row['minutes'] : null;
    }

    private static function metrics(array $row): array {
        $row['conceded']=isset($row['goals_conceded_inside_box'],$row['goals_conceded_outside_box'])
            ? $row['goals_conceded_inside_box']+$row['goals_conceded_outside_box'] : null;
        $row['shots_faced']=isset($row['conceded'],$row['saves'])?$row['conceded']+$row['saves']:null;
        $row['passes']=isset($row['passes_successed'],$row['passes_failed'])?$row['passes_successed']+$row['passes_failed']:null;
        $row['duels']=isset($row['wontackles'],$row['losttackles'])?$row['wontackles']+$row['losttackles']:null;
        $values=[
            'grade'=>max(0,min(100,100-20*($row['weighted_note']/$row['minutes']-1))),
            'save_rate'=>self::ratio($row,'saves','shots_faced'),'clean_rate'=>self::ratio($row,'clean_sheets','appearances'),
            'conceded_rate'=>isset($row['conceded'])?-self::per90($row,'conceded'):null,
            'pass_rate'=>self::ratio($row,'passes_successed','passes'),'duel_rate'=>self::ratio($row,'wontackles','duels'),
            'interceptions'=>self::per90($row,'interceptions'),'blocks'=>self::per90($row,'blocked_shots'),
            'errors'=>isset($row['errors_leading_to_shots'])?-self::per90($row,'errors_leading_to_shots'):null,
            'recoveries'=>self::per90($row,'recoveries'),'losses'=>isset($row['ball_losses'])?-self::per90($row,'ball_losses'):null,
            'assists'=>self::per90($row,'assists'),'goals'=>self::per90($row,'goals'),
            'dribbles'=>self::per90($row,'dribbles_won'),'conversion'=>self::ratio($row,'goals','shoots'),
        ];
        return $values;
    }

    public static function positionRows(array $rows,array $matrices): array {
        $groups=[];
        foreach ($rows as $row) {
            $position=RmdAwardCatalogue::position((string)$row['position']);
            if (!$position) continue;
            $row['position']=$position;
            $row['raw_metrics']=self::metrics($row);
            $groups[RmdAwardCatalogue::group($position)][]=$row;
        }
        $all=[];
        foreach ($groups as $group=>$entries) {
            $percentiles=[];
            foreach (array_keys(RmdAwardCatalogue::CRITERIA) as $key) {
                if ($key==='grade') continue;
                $values=[];
                foreach ($entries as $i=>$entry) {
                    if ($entry['minutes']>=90 && isset($entry['raw_metrics'][$key])) $values[$i]=$entry['raw_metrics'][$key];
                }
                asort($values,SORT_NUMERIC);
                $count=count($values);
                if (!$count) continue;
                $ordered=array_values($values);
                $ties=[];
                foreach ($values as $i=>$value) $ties[self::metricKey($value)][]=$i;
                $rank=0;
                foreach ($ties as $indices) {
                    $point=$count===1 || $ordered[0]===$ordered[$count-1] ? 50 : 100*($rank+(count($indices)-1)/2)/($count-1);
                    foreach ($indices as $i) $percentiles[$i][$key]=$point;
                    $rank+=count($indices);
                }
            }
            foreach ($entries as $i=>$entry) {
                $entry['metrics']=($percentiles[$i]??[])+['grade'=>$entry['raw_metrics']['grade']];
                $entry['score']=RmdAwardCatalogue::weighted($entry['metrics'],$matrices[$group])??$entry['raw_metrics']['grade'];
                $entry['rating_group']=$group;
                $all[(int)$entry['player_id']][]=$entry;
            }
        }
        return $all;
    }

    private static function metricKey(float $value): string {
        return sprintf('%.10F',$value);
    }

    public static function minimum(array $rule,int $games): int {
        $leagueMinimum=(int)ceil($games*90*$rule['league_pct']/100);
        $seasonMinimum=$games && $games<20 ? (int)ceil($rule['minutes']*$games/20) : $rule['minutes'];
        return max($leagueMinimum,$seasonMinimum);
    }

    public static function allowsAge(array $rule,array $row,int $stichtag): bool {
        if (!$rule['max_age']) return true;
        $age=self::age($row['birth_date']??null,$stichtag);
        return $age!==null && $age<=$rule['max_age'];
    }

    private static function age(?string $birthday,int $cutoff): ?int {
        if (!$birthday || !$cutoff) return null;
        $birth=DateTimeImmutable::createFromFormat('!Y-m-d',$birthday);
        if (!$birth || $birth->format('Y-m-d')!==$birthday) return null;
        $date=new DateTimeImmutable('@'.$cutoff);
        return $birth <= $date ? $birth->diff($date)->y : null;
    }

    public static function candidates(array $data,array $rule): array {
        if (!$rule['enabled']) return [];
        $items=[];
        foreach ($data['scorers'] as $id=>$row) {
            $minimum=self::minimum($rule,(int)($data['club_games'][$row['team_id']]??$data['games']));
            $rows=array_values(array_filter($data['positions'][$id]??[],static fn($pos)=>in_array($pos['position'],$rule['positions'],true)));
            $minutes=(int)$row['minutes'];
            $eligibleMinutes=(int)array_sum(array_column($rows,'minutes'));
            if ($minutes<$minimum || $row['appearances']<($rule['appearances']??0) || 100*$eligibleMinutes<$minutes*$rule['position_pct']
                || !self::allowsAge($rule,$row,$data['date'])) continue;
            if ($rule['code']==='yashin' && $eligibleMinutes<$minimum) continue;
            $metrics=[];
            foreach (RmdAwardCatalogue::CRITERIA as $key=>$_) {
                $num=0;
                $den=0;
                foreach ($rows as $pos) {
                    if (!isset($pos['metrics'][$key])) continue;
                    $num+=$pos['metrics'][$key]*$pos['minutes'];
                    $den+=$pos['minutes'];
                }
                if ($den && $den===$eligibleMinutes) $metrics[$key]=$num/$den;
            }
            $criteria=[
                'grade'=>max(0,min(100,100-20*($row['weighted_note']/$minutes-1))),
                'team'=>(float)$row['team_score'],'consistency'=>max(0,100-35*$row['grade_spread']),
                'fair'=>max(0,100-900*($row['yellow']+3*$row['red'])/$minutes),
                'final'=>$row['final_minutes'] ? max(0,min(100,100-20*($row['final_note']/$row['final_minutes']-1))) : null,
                'practice'=>min(100,100*$minutes/max(900,$minimum*1.5)),
            ];
            if ($eligibleMinutes) $criteria['production']=array_sum(array_map(static fn($pos)=>$pos['score']*$pos['minutes'],$rows))/$eligibleMinutes;
            $criteria += $metrics;
            if (array_diff($rule['required']??[],array_keys(array_filter($criteria,static fn($value)=>$value!==null)))) continue;
            if ($rule['metric']==='index' && !$eligibleMinutes) continue;
            $score=match ($rule['metric']) {
                'index'=>RmdAwardCatalogue::weighted($criteria,$rule['weights']),
                'goals'=>(float)$row['goals'],
                'assists'=>isset($row['assists'])?(float)$row['assists']:null,
                'scorers'=>isset($row['assists'])?(float)($row['goals']+$row['assists']):null,
                'clean'=>(float)array_sum(array_column($rows,'clean_sheets')),
                default=>null,
            };
            if ($score===null || ($rule['metric']!=='index' && $score<=0)) continue;
            usort($rows,static fn($a,$b)=>($b['minutes']<=>$a['minutes']) ?: ($a['position']<=>$b['position']));
            $player=RmdCeremonySelection::player(array_replace($row,['score'=>$score]));
            if ($row['assists']===null) unset($player['assists']);
            $raw=self::metrics($row);
            $player['age']=self::age($row['birth_date']??null,(int)$data['date']);
            if (isset($row['market_value'])) $player['market_value']=(int)$row['market_value'];
            $player['position']=$rows[0]['position']??null;
            $player['save_rate']=$raw['save_rate'];
            $player['pass_rate']=$raw['pass_rate'];
            $player['conversion']=$raw['conversion'];
            $player['conceded']=isset($row['goals_conceded_inside_box'],$row['goals_conceded_outside_box'])
                ? $row['goals_conceded_inside_box']+$row['goals_conceded_outside_box'] : null;
            $items[]=$player+['id'=>(int)$id,'clubs'=>array_values(array_unique(array_map('intval',array_column($rows,'team_id')))),
                'criteria'=>$criteria,'criteria_weights'=>$rule['weights'],
                'position_minutes'=>$eligibleMinutes,'minimum_minutes'=>$minimum,
                'stat'=>$rule['metric']==='clean'?(int)$score.' weiße Westen':''];
        }
        usort($items,static function($a,$b)use($rule){
            $score=$b['score']<=>$a['score'];
            if ($rule['metric']==='goals') {
                return $score ?: ($a['minutes']<=>$b['minutes']) ?: (($b['assists']??-1)<=>($a['assists']??-1)) ?: ($a['id']<=>$b['id']);
            }
            return $score ?: ($a['grade']<=>$b['grade']) ?: ($b['minutes']<=>$a['minutes']) ?: ($a['id']<=>$b['id']);
        });
        return $items;
    }

    public static function eleven(array $data,array $rule,string $formation): array {
        $allowed=['TW'=>['TW'],'LV'=>['LV','LAV'],'RV'=>['RV','RAV'],'IV'=>['IV'],
            'DM'=>['ZDM','ZM'],'ZM'=>['ZM','ZDM','ZOM'],'LM'=>['LM','LF'],'RM'=>['RM','RF'],
            'LA'=>['LF','LM'],'RA'=>['RF','RM'],'MS'=>['MS','HS']];
        $slots=array_unique(array_merge(...RmdCeremonySelection::FORMATIONS[$formation]));
        $candidates=[];
        $positionRankings=[];
        foreach ($slots as $slot) {
            $slotRule=array_replace($rule,['mode'=>'auto','positions'=>array_values(array_intersect($allowed[$slot],$rule['positions']))]);
            foreach (array_slice(self::candidates($data,$slotRule),0,11) as $player) {
                $player['position']=$slot;
                $player['avgn']=$player['grade'];
                $positionRankings[$slot][]=$player;
                $candidates[]=$player;
            }
        }
        $lineup=RmdCeremonySelection::lineup($candidates,$formation);
        $selected=[];
        foreach ($lineup as $line) foreach ($line as $slot) if ($slot['player']) $selected[$slot['player']['player_id']]=true;
        $bench=[];
        foreach ([['TW'],['IV','AV'],['ZDM','ZM','ZOM'],['ST','FL']] as $index=>$groups) {
            $positions=[];
            foreach ($groups as $group) $positions=array_merge($positions,RmdAwardCatalogue::GROUPS[$group]);
            $slotRule=array_replace($rule,['positions'=>array_intersect($positions,$rule['positions'])]);
            $remaining=$index===0?1:2;
            foreach (self::candidates($data,$slotRule) as $player) {
                if (isset($selected[$player['player_id']])) continue;
                $selected[$player['player_id']]=true;
                $bench[]=$player;
                if (--$remaining===0) break;
            }
        }
        return compact('lineup','bench','formation','positionRankings');
    }

    public static function goldenShoe(DbConnection $db,int $season,array $coefficients): array {
        $rows=HallOfFameService::ceremonyPlayerRows($db,$season,0,false,true,true);
        $players=[];
        foreach ($rows as $row) {
            if ($row['goals']<1) continue;
            // A missing classification would make scores across leagues incomparable.
            if (!isset($coefficients[$row['match_league']])) return [];
            $id=(int)$row['player_id'];
            $points=$row['goals']*$coefficients[$row['match_league']]/2;
            if (!isset($players[$id])) {
                $players[$id]=RmdCeremonySelection::player(array_replace($row,['score'=>0,'goals'=>0,'minutes'=>0]));
            }
            $players[$id]['score']+=$points;
            $players[$id]['goals']+=(int)$row['goals'];
            $players[$id]['minutes']+=(int)$row['minutes'];
        }
        usort($players,static fn($a,$b)=>($b['score']<=>$a['score']) ?: ($b['goals']<=>$a['goals'])
            ?: ($a['minutes']<=>$b['minutes']) ?: ($a['player_id']<=>$b['player_id']));
        foreach ($players as &$player) $player['stat']=$player['goals'].' Ligatore · '.number_format($player['score'],1,',','.').' Punkte';
        return $players;
    }

    public static function breakthrough(DbConnection $db,int $cycle,int $league,array $data,array $rule,array $policy): array {
        $prior=RmdCommunityAwards::query($db,"SELECT C.id,MIN(S.id) AS season FROM season_cycle C JOIN saison S ON S.season_cycle_id=C.id
            WHERE C.id<? AND (?=0 OR S.liga_id=?) AND S.beendet='1'
            GROUP BY C.id ORDER BY C.id DESC LIMIT 1",[$cycle,$league,$league])[0]??null;
        if (!$prior) return [];
        $previous=self::season($db,(int)$prior['id'],(int)$prior['season'],$league,$policy,$rule['competition']==='liga');
        $scoring=array_replace($rule,['metric'=>'index','weights'=>['production'=>100]]);
        $priorRule=array_replace($scoring,['minutes'=>450,'league_pct'=>0]);
        $before=array_column(self::candidates($previous,$priorRule),null,'id');
        $ranked=[];
        foreach (self::candidates($data,$scoring) as $row) {
            $old=$before[$row['id']]??null;
            if (!$old || $row['score']<=$old['score'] || $row['minutes']<=$old['minutes']) continue;
            $row['improvement']=$row['score']-$old['score'];
            $increase=min(100,100*($row['minutes']-$old['minutes'])/max(900,$old['minutes']));
            $row['score']=0.5*$row['improvement']+0.2*$increase+0.3*$row['score'];
            $ranked[]=$row;
        }
        usort($ranked,static fn($a,$b)=>($b['score']<=>$a['score']) ?: ($a['id']<=>$b['id']));
        return $ranked;
    }
}
