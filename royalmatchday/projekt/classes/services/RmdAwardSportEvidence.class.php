<?php

final class RmdAwardSportEvidence {
    public static function collect(DbConnection $db,array $ballot,array $candidates,int $from,int $until): array {
        if (!$candidates) return [];
        $query = static fn($sql,$args=[]) => RmdCommunityAwards::query($db,$sql,$args);
        $coach = str_starts_with($ballot['category'],'coach_');
        $standings = [];
        $form = [];
        if ($coach) {
            $games = $query("SELECT M.liga_id,M.home_verein,M.gast_verein,M.home_user_id,M.gast_user_id,
                M.home_tore,M.gast_tore,M.datum FROM spiel M JOIN saison S ON S.id=M.saison_id
                JOIN liga L ON L.id=M.liga_id WHERE S.season_cycle_id=? AND M.spieltyp='Ligaspiel'
                AND M.berechnet='1' AND M.home_tore IS NOT NULL AND M.gast_tore IS NOT NULL
                AND M.datum>=? AND M.datum<? AND (?=0 OR M.liga_id=?) AND (?='' OR L.land=?)",
                [(int)$ballot['season_id'],$from,$until,(int)$ballot['league_id'],(int)$ballot['league_id'],
                    $ballot['country'],$ballot['country']]);
            foreach ($games as $game) {
                foreach (['home'=>'gast','gast'=>'home'] as $side=>$other) {
                    $club = (int)$game[$side.'_verein'];
                    $manager = (int)$game[$side.'_user_id'];
                    $league = (int)$game['liga_id'];
                    $difference = (int)$game[$side.'_tore']-(int)$game[$other.'_tore'];
                    $points = $difference > 0 ? 3 : ($difference === 0 ? 1 : 0);
                    $standing = &$standings[$league][$club];
                    $standing ??= ['points'=>0,'difference'=>0,'wins'=>0,'draws'=>0,'goals'=>0,'id'=>$club];
                    $standing['points'] += $points;
                    $standing['difference'] += $difference;
                    $standing['wins'] += (int)($difference > 0);
                    $standing['draws'] += (int)($difference === 0);
                    $standing['goals'] += (int)$game[$side.'_tore'];
                    $record = &$form[$league][$club][$manager];
                    $record ??= ['games'=>0,'points'=>0,'difference'=>0,'first_games'=>0,'first_points'=>0,'last_games'=>0,'last_points'=>0];
                    $half = $game['datum'] < $from+intdiv($until-$from,2) ? 'first' : 'last';
                    $record['games']++;
                    $record['points'] += $points;
                    $record['difference'] += $difference;
                    $record[$half.'_games']++;
                    $record[$half.'_points'] += $points;
                    unset($standing,$record);
                }
            }
            foreach ($standings as &$table) {
                uasort($table,static fn($a,$b) => [$b['points'],$b['difference'],$b['wins'],$b['draws'],$b['goals'],-$b['id']]
                    <=> [$a['points'],$a['difference'],$a['wins'],$a['draws'],$a['goals'],-$a['id']]);
                $table = array_flip(array_keys($table));
            }
            unset($table);
        }
        $result = [];
        foreach ($candidates as $candidate) {
            $id = (int)$candidate['id'];
            $club = (int)($candidate['club_id'] ?? 0);
            $league = (int)($candidate['league_id'] ?? 0);
            $subject = (int)$candidate['subject_id'];
            $facts = ['id'=>$id,'clubs'=>[$club],'measured'=>false,'sport'=>0,'development'=>0,'efficiency'=>0,'impact'=>0];
            if ($coach) {
                $record = $form[$league][$club][$subject] ?? null;
                if ($record) {
                    $target = (int)($query('SELECT min_target_rank FROM verein WHERE id=?',[$club])[0]['min_target_rank'] ?? 0);
                    $rank = $standings[$league][$club]+1;
                    $ppg = $record['points']/$record['games'];
                    $delta = $record['last_games'] && $record['first_games']
                        ? $record['last_points']/$record['last_games']-$record['first_points']/$record['first_games'] : 0;
                    $champion = $ballot['category'] === 'coach_season' && $rank === 1;
                    $overPerformance = $target ? $target-$rank : 0;
                    $facts = array_replace($facts,$record,['measured'=>true,'ppg'=>$ppg,'rank'=>$rank,'target'=>$target,
                        'champion'=>$champion,'form_change'=>$delta,
                        'sport'=>(int)round(200*$champion+140*$ppg-12*$rank+14*$overPerformance+12*$delta),
                        'development'=>(int)round(90*$delta+35*$overPerformance+45*$ppg)]);
                }
            } elseif (str_starts_with($ballot['category'],'transfer_')) {
                $transfer = $query('SELECT spieler_id,buyer_club_id,seller_club_id,datum,directtransfer_amount FROM transfer
                    WHERE id=? AND datum>=? AND datum<?',[$subject,$from,$until])[0] ?? null;
                if ($transfer) {
                    $stats = $query("SELECT COUNT(DISTINCT B.spiel_id) AS games,COALESCE(SUM(B.minuten_gespielt),0) AS minutes,
                        COALESCE(SUM(B.tore),0) AS goals,AVG(CASE WHEN B.note>6.0
                            THEN 6.0-((LEAST(B.note,9.5)-3.0)/6.5*5.0) ELSE NULLIF(B.note,0) END) AS grade
                        FROM spiel_berechnung B JOIN spiel M ON M.id=B.spiel_id JOIN saison S ON S.id=M.saison_id
                        WHERE B.spieler_id=? AND B.team_id=? AND B.minuten_gespielt>0 AND M.berechnet='1'
                        AND M.spieltyp='Ligaspiel' AND S.season_cycle_id=? AND M.datum>=? AND M.datum<?",
                        [(int)$transfer['spieler_id'],(int)$transfer['buyer_club_id'],(int)$ballot['season_id'],(int)$transfer['datum'],$until])[0];
                    $grade = $stats['grade'] === null ? 0 : max(0,6-(float)$stats['grade']);
                    $impact = (int)round($stats['minutes']/12+22*$stats['goals']+15*$grade);
                    $efficiency = (int)round(100*$impact/max(1,log10(max(10,(int)$transfer['directtransfer_amount']))));
                    $facts = array_replace($facts,$stats,['clubs'=>[(int)$transfer['buyer_club_id'],(int)$transfer['seller_club_id']],
                        'measured'=>(int)$stats['games'] > 0,'impact'=>$impact,'efficiency'=>$efficiency,
                        'amount'=>(int)$transfer['directtransfer_amount'],'sport'=>4*$impact+$efficiency]);
                }
            } elseif ($club > 0) {
                // Administratively defined awards can use their nominated clubs' sporting record.
                $team = $query('SELECT sa_spiele,sa_punkte,sa_tore,sa_gegentore FROM verein WHERE id=?',[$club])[0] ?? null;
                if ($team && $team['sa_spiele'] > 0) {
                    $facts = array_replace($facts,$team,['measured'=>true,
                        'sport'=>(int)round(100*$team['sa_punkte']/$team['sa_spiele'])+$team['sa_tore']-$team['sa_gegentore']]);
                }
            }
            $result[$id] = $facts;
        }
        return $result;
    }

    public static function focus(string $specialization,string $category): string {
        if (str_starts_with($category,'coach_') && preg_match('/taktik|entwicklung|nachwuchs/i',$specialization)) return 'development';
        if (str_starts_with($category,'transfer_') && preg_match('/wirtschaft|finanz|daten|statistik/i',$specialization)) return 'efficiency';
        if (str_starts_with($category,'transfer_') && preg_match('/scout|transfer/i',$specialization)) return 'impact';
        return 'sport';
    }
}
