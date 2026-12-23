<?php

/** A calendar skeleton fixes home/away, matchdays and pot quotas before clubs are assigned. */
final class FmtvLeagueDraw {
    public static function plan(array $pots): array {
        $count=count($pots);
        $size=count($pots[0]??[]);
        if (!(($count===4 && $size===9) || ($count===6 && $size===6))) {
            throw new DomainException('Die internationale Auslosung benötigt vier Neunertöpfe oder sechs Sechsertöpfe.');
        }
        $clubs=[];
        foreach ($pots as $pot) {
            if (count($pot)!==$size) throw new DomainException('Die Lostöpfe sind unvollständig.');
            foreach ($pot as $club) {
                if (empty($club['id']) || empty($club['country']) || isset($clubs[$club['id']])) {
                    throw new DomainException('Für jeden Teilnehmer werden eine eindeutige Vereinskennung und ein Verband benötigt.');
                }
                $clubs[$club['id']]=$club;
            }
        }
        $rounds=$count===4?self::nineClubRounds():self::sixClubRounds();
        $edges=array_merge(...$rounds);
        $countries=array_column($clubs,'country','id');
        $initial=array_map(static fn($pot)=>array_column($pot,'id'),$pots);
        for ($retry=0;$retry<8;$retry++) {
            $slots=[];
            foreach ($initial as $pot) {
                shuffle($pot);
                array_push($slots,...$pot);
            }
            $score=self::cost($slots,$edges,$countries);
            for ($step=0;$score && $step<8000;$step++) {
                $start=random_int(0,$count-1)*$size;
                $a=$start+random_int(0,$size-1);
                $b=$start+random_int(0,$size-1);
                if ($a===$b) continue;
                [$slots[$a],$slots[$b]]=[$slots[$b],$slots[$a]];
                $next=self::cost($slots,$edges,$countries);
                $temperature=max(.10,2.4*(1-$step/8000));
                if ($next<=$score || random_int(1,10000)<=10000*exp(($score-$next)/$temperature)) {
                    $score=$next;
                } else {
                    [$slots[$a],$slots[$b]]=[$slots[$b],$slots[$a]];
                }
            }
            if (!$score) return array_map(static fn($day)=>array_map(static fn($pair)=>[$slots[$pair[0]],$slots[$pair[1]]],$day),$rounds);
        }
        throw new DomainException('Es wurde kein vollständiger Spielplan für diese Lostöpfe und Verbandsgrenzen gefunden.');
    }

    private static function cost(array $slots,array $edges,array $countries): int {
        $score=0;
        $against=[];
        foreach ($edges as [$home,$away]) {
            $a=$countries[$slots[$home]];
            $b=$countries[$slots[$away]];
            if ($a===$b) $score+=8;
            $against[$home][$b]=($against[$home][$b]??0)+1;
            $against[$away][$a]=($against[$away][$a]??0)+1;
            if ($against[$home][$b]>2) $score+=3;
            if ($against[$away][$a]>2) $score+=3;
        }
        return $score;
    }

    private static function nineClubRounds(): array {
        $days=array_fill(0,8,[]);
        foreach ([[0,1],[2,3]] as [$a,$b]) {
            $left=$a*9;
            $right=$b*9;
            foreach ([$left,$right] as $start) {
                for ($i=0;$i<8;$i++) $days[$i%2][]=[$start+$i,$start+$i+1];
                $days[2][]=[$start+8,$start];
            }
            $days[0][]=[$left+8,$right+8];
            $days[1][]=[$left,$right];
            for ($i=1;$i<8;$i++) $days[2][]=[$left+$i,$right+$i];
            for ($i=0;$i<9;$i++) $days[3][]=[$right+(($i+1)%9),$left+$i];
        }
        foreach ([[[0,2],[1,3]],[[0,3],[1,2]]] as $index=>$pairs) {
            foreach ($pairs as [$a,$b]) {
                for ($i=0;$i<9;$i++) {
                    $days[4+$index*2][]=[$a*9+$i,$b*9+$i];
                    $days[5+$index*2][]=[$b*9+(($i+1)%9),$a*9+$i];
                }
            }
        }
        return $days;
    }

    private static function sixClubRounds(): array {
        $days=array_fill(0,6,[]);
        for ($pot=0;$pot<6;$pot++) {
            for ($i=0;$i<6;$i+=2) {
                $a=$pot*6+$i;
                $days[0][]=$pot<3?[$a+1,$a]:[$a,$a+1];
            }
        }
        $pots=range(0,5);
        for ($day=1;$day<=5;$day++) {
            for ($i=0;$i<3;$i++) {
                $a=$pots[$i]; $b=$pots[5-$i];
                $distance=($b-$a+6)%6;
                $aHome=$distance<3 || ($distance===3 && $a<$b);
                for ($seat=0;$seat<6;$seat++) {
                    $edge=[$a*6+$seat,$b*6+(($seat+2*$day)%6)];
                    $days[$day][]=($aHome===($seat%2===0))?$edge:array_reverse($edge);
                }
            }
            $last=array_pop($pots);
            array_splice($pots,1,0,[$last]);
        }
        return self::orientConference($days);
    }

    /** Each club has two edges to each paired set of pots. Orient its cycles consistently. */
    private static function orientConference(array $days): array {
        $edges=[];$nodes=[];
        foreach ($days as $day=>$matches) foreach ($matches as $index=>[$a,$b]) {
            $u=$a*3+intdiv($b,12);
            $v=$b*3+intdiv($a,12);
            $number=count($edges);
            $edges[]=[$day,$index,$a,$b,$u,$v];
            $nodes[$u][]=$number;
            $nodes[$v][]=$number;
        }
        $visited=[];
        foreach ($edges as $start=>$edge) {
            if (isset($visited[$start])) continue;
            $node=$edge[4];
            $current=$start;
            while (!isset($visited[$current])) {
                [$day,$index,$a,$b,$u,$v]=$edges[$current];
                $visited[$current]=true;
                $days[$day][$index]=$node===$u?[$a,$b]:[$b,$a];
                $node=$node===$u?$v:$u;
                $current=$nodes[$node][0]===$current?$nodes[$node][1]:$nodes[$node][0];
            }
        }
        return $days;
    }
}