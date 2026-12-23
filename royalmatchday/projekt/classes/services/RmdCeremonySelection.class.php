<?php

final class RmdCeremonySelection {
    public const FORMATIONS = [
        '4-3-3'=>[['LA','MS','RA'],['ZM','DM','ZM'],['LV','IV','IV','RV'],['TW']],
        '4-4-2'=>[['MS','MS'],['LM','ZM','ZM','RM'],['LV','IV','IV','RV'],['TW']],
        '3-4-3'=>[['LA','MS','RA'],['LM','ZM','ZM','RM'],['IV','IV','IV'],['TW']],
    ];
    public const JURY_POINTS = [15,12,10,8,7,5,4,3,2,1];
    public const WEIGHTS = ['grade'=>30,'production'=>20,'team'=>20,'cup'=>10,'consistency'=>8,'final'=>7,'fair'=>5];

    public static function player(array $row): array {
        $snapshot=['player_id'=>(int)$row['player_id'],'team_id'=>(int)$row['team_id'],'user_id'=>0,
            'name'=>$row['name'],'club'=>$row['club'],'crest'=>$row['crest'],'picture'=>$row['picture'],'nation'=>$row['nation'],
            'minutes'=>(int)$row['minutes'],'goals'=>(int)$row['goals'],'assists'=>isset($row['assists'])?(int)$row['assists']:null,
            'grade'=>(float)$row['avgn'],'score'=>(float)$row['score']];
        foreach (['appearances'=>'games','clean_sheets'=>'clean_sheets','saves'=>'saves',
            'interceptions'=>'interceptions','wontackles'=>'tackles','tackles'=>'tackles'] as $source=>$target) {
            if (isset($row[$source])) $snapshot[$target]=(int)$row[$source];
        }
        foreach (['age','market_value','position_minutes','minimum_minutes'] as $field) {
            if (isset($row[$field])) $snapshot[$field]=(int)$row[$field];
        }
        if (!empty($row['position'])) $snapshot['position']=$row['position'];
        return $snapshot;
    }

    private static function position(string $position): string {
        return match ($position) {
            'T','GK'=>'TW','ST','LS','RS'=>'MS','LAV'=>'LV','RAV'=>'RV',default=>$position,
        };
    }

    public static function lineup(array $rows,string $formation): array {
        $lines = self::FORMATIONS[$formation];
        $positions = array_merge(...$lines);
        $byPosition = [];
        foreach ($rows as $row) {
            $pos = self::position($row['position']);
            if (!in_array($pos,$positions,true)) continue;
            $player = (int)$row['player_id'];
            if (isset($byPosition[$pos][$player]) || count($byPosition[$pos] ?? []) >= 11) continue;
            $byPosition[$pos][$player] = self::player($row);
        }
        $candidates = [];
        foreach ($positions as $slot=>$pos) {
            foreach ($byPosition[$pos] ?? [] as $id=>$row) $candidates[$id][$slot] = $row;
        }
        ksort($candidates);
        $best = [0=>['score'=>0,'slots'=>[]]];
        foreach ($candidates as $slots) {
            $next = $best;
            foreach ($best as $mask=>$state) {
                foreach ($slots as $slot=>$player) {
                    $bit = 1 << $slot;
                    if ($mask & $bit) continue;
                    $new = $mask | $bit;
                    // Cover as many positions as possible, then maximize total sporting score.
                    $score = $state['score']+100001+(int)round($player['score']*100);
                    if (!isset($next[$new]) || $score > $next[$new]['score']) {
                        $next[$new] = ['score'=>$score,'slots'=>$state['slots']+[$slot=>$player]];
                    }
                }
            }
            $best = $next;
        }
        usort($best,static fn($a,$b)=>$b['score'] <=> $a['score']);
        $slot = 0;
        $result = [];
        foreach ($lines as $line) {
            $row = [];
            foreach ($line as $pos) $row[] = ['position'=>$pos,'player'=>$best[0]['slots'][$slot++] ?? null];
            $result[] = $row;
        }
        return $result;
    }

    public static function weights(array $journalist): array {
        $weights = self::WEIGHTS;
        $specialization = mb_strtolower($journalist['specialization']);
        if (preg_match('/taktik|spielanalyse|statistik|scout/u',$specialization)) {
            $weights['production'] += 5;
            $weights['team'] -= 5;
        } elseif (preg_match('/liga|verein|mannschaft/u',$specialization)) {
            $weights['team'] += 5;
            $weights['grade'] -= 5;
        }
        return $weights;
    }

    public static function jury(array $candidates,array $jurors,string $code,array $pointsPerRank=self::JURY_POINTS): array {
        $ballots = [];
        $rankings = [];
        foreach ($candidates as $index=>$candidate) {
            $rankings[$candidate['id']] = $candidate+['points'=>0,'places'=>array_fill(0,count($pointsPerRank),0),'sport_order'=>$index];
        }
        foreach ($jurors as $juror) {
            $choices = [];
            foreach ($candidates as $candidate) {
                if ((int)$juror['conflict_club'] > 0 && in_array((int)$juror['conflict_club'],$candidate['clubs'],true)) continue;
                $components = $candidate['criteria'];
                if (isset($candidate['criteria_weights'])) {
                    $personal=[];
                    foreach ($candidate['criteria_weights'] as $key=>$weight) {
                        $bias=max(-0.2,min(0.2,(($juror['weights'][$key]??0)-(self::WEIGHTS[$key]??0))/50));
                        $personal[$key]=$weight*(1+$bias);
                    }
                    $weighted=RmdAwardCatalogue::weighted($components,$personal)??$candidate['score'];
                } else {
                    $weighted = 0.0;
                    foreach ($juror['weights'] as $key=>$weight) $weighted += $weight*($components[$key]??0)/100;
                }
                $score = match ($code) {
                    'puskas'=>0.70*$candidate['score']+0.30*$weighted,
                    'cruyff_trainer_v2'=>0.75*$candidate['score']+0.25*$weighted,
                    default=>0.70*$weighted+0.30*$candidate['score'],
                };
                $choices[] = ['id'=>$candidate['id'],'name'=>$candidate['name'],'components'=>$components,'score'=>round($score,4)];
            }
            usort($choices,static fn($a,$b)=>($b['score'] <=> $a['score'])
                ?: ($rankings[$a['id']]['sport_order'] <=> $rankings[$b['id']]['sport_order']));
            $choices = array_slice($choices,0,count($pointsPerRank));
            if (!$choices) continue;
            foreach ($choices as $rank=>&$choice) {
                $points = $pointsPerRank[$rank];
                $choice['points'] = $points;
                $rankings[$choice['id']]['points'] += $points;
                $rankings[$choice['id']]['places'][$rank]++;
            }
            unset($choice);
            $ballots[] = ['profile'=>$juror,'choices'=>$choices];
        }
        usort($rankings,static fn($a,$b)=>($b['points'] <=> $a['points']) ?: ($b['places'] <=> $a['places'])
            ?: ($a['sport_order'] <=> $b['sport_order']));
        return ['winner'=>$ballots ? ($rankings[0] ?? null) : null,'ranking'=>$rankings,'ballots'=>$ballots];
    }
}
