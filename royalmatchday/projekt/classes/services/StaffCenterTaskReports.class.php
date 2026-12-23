<?php

final class StaffCenterTaskReports {
    private const DELEGATED = ['loans','renew','wages','travel'];

    public static function canRunAutomatically(string $task): bool {
        return in_array($task,self::DELEGATED,true);
    }

    public static function build(StaffCenterService $staff,int $club,string $task,array $rules): string {
        return match($task) {
            'loans'=>self::loans($staff,$club),
            'renew'=>self::contracts($staff,$club,(int)($rules['salary']??0)),
            'wages'=>self::wages($staff,$club),
            'travel'=>self::travel($staff,$club),
            default=>'',
        };
    }

    private static function player(array $row): string {
        return $row['kunstname'] ?: trim($row['vorname'].' '.$row['nachname']);
    }

    private static function loans(StaffCenterService $staff,int $club): string {
        $cutoff=getNowAsTimestamp()-28*86400;
        $players=$staff->query("SELECT P.vorname,P.nachname,P.kunstname,V.name AS borrower,
            (SELECT COUNT(*) FROM spiel M WHERE M.berechnet='1' AND M.spieltyp='Ligaspiel' AND M.datum>=?
                AND (M.home_verein=P.verein_id OR M.gast_verein=P.verein_id)) AS matches,
            (SELECT COALESCE(SUM(B.minuten_gespielt),0) FROM spiel_berechnung B JOIN spiel M ON M.id=B.spiel_id
                WHERE B.spieler_id=P.id AND B.team_id=P.verein_id AND M.spieltyp='Ligaspiel' AND M.berechnet='1' AND M.datum>=?) AS minutes
            FROM spieler P JOIN verein V ON V.id=P.verein_id
            WHERE P.status=1 AND P.lending_owner_id=? AND P.verein_id<>? ORDER BY minutes,P.id",[$cutoff,$cutoff,$club,$club]);
        if (!$players) return '';
        $checked=[];
        foreach (array_slice($players,0,3) as $player) {
            $entry=self::player($player).' · '.(int)$player['minutes'].' Min.';
            if ((int)$player['matches']>=3 && (int)$player['minutes'] <= 30) $entry.=' · Rückholung prüfen';
            $checked[]=$entry;
        }
        return count($players).' Leihspieler geprüft. Letzte 28 Tage: '.implode(', ',$checked).'.';
    }

    private static function contracts(StaffCenterService $staff,int $club,int $salaryLimit): string {
        $players=$staff->query("SELECT vorname,nachname,kunstname,vertrag_gehalt FROM spieler
            WHERE verein_id=? AND status=1 AND vertrag_spiele=1 AND (?=0 OR vertrag_gehalt<=?)
            ORDER BY vertrag_gehalt DESC,id LIMIT 3",[$club,$salaryLimit,$salaryLimit]);
        if (!$players) return '';
        $names=array_map(static fn($person)=>self::player($person).' · '.self::money((int)$person['vertrag_gehalt']),$players);
        return 'Verlängerungen vorbereitet. Auslaufende Spielerverträge und bisherige Gehälter: '.implode(', ',$names).'.';
    }

    private static function wages(StaffCenterService $staff,int $club): string {
        $wages=$staff->query("SELECT vertrag_gehalt FROM spieler WHERE verein_id=? AND status=1 AND vertrag_gehalt>0 ORDER BY vertrag_gehalt DESC,id",[$club]);
        if (!$wages) return '';
        $amounts=array_column($wages,'vertrag_gehalt');
        $total=array_sum($amounts);
        $share=(int)round(100*array_sum(array_slice($amounts,0,3))/$total);
        return count($amounts).' Gehälter geprüft. Vertragliche Grundgehälter pro Saison: '.self::money($total).'. Die drei höchsten Gehälter machen '.$share.' % aus.';
    }

    private static function travel(StaffCenterService $staff,int $club): string {
        $now=getNowAsTimestamp();
        $matches=$staff->query("SELECT M.datum,M.home_verein,M.gast_verein,G.name,S.stadt
            FROM spiel M JOIN verein G ON G.id=IF(M.home_verein=?,M.gast_verein,M.home_verein)
            LEFT JOIN stadion S ON S.id=COALESCE(NULLIF(M.stadion_id,0),G.stadion_id)
            WHERE M.berechnet='0' AND M.datum BETWEEN ? AND ? AND (M.home_verein=? OR M.gast_verein=?)
            ORDER BY M.datum,M.id",[$club,$now,$now+14*86400,$club,$club]);
        $trips=[];
        foreach ($matches as $index=>$match) {
            if ((int)$match['gast_verein']!==$club) continue;
            $next=$matches[$index+1]??null;
            $gap=$next ? intdiv((int)$next['datum']-(int)$match['datum'],3600) : null;
            $trip=date('d.m.',(int)$match['datum']).' gegen '.$match['name'];
            if ($match['stadt']) $trip.=' in '.$match['stadt'];
            if ($gap!==null && $gap<72) $trip.=' · nur '.$gap.' Std. bis zum nächsten Spiel';
            $trips[]=$trip;
        }
        return $trips ? 'Auswärtsplan für die nächsten 14 Tage: '.implode(', ',array_slice($trips,0,3)).'.' : '';
    }

    private static function money(int $amount): string {
        return number_format($amount,0,',','.').' €';
    }
}

