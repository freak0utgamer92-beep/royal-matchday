<?php

/**
 * Balancing proposal for CompetitionCore. The existing finance report supplies
 * actual bookings. This projection has no payment or scheduler entry point.
 */
final class CompetitionEconomyPreview {
    public const REFERENCE_FIXTURES=34;
    public const LEAGUE=[
        1=>[10000000,300000,100000,[12000000,10000000,9000000,7000000,5000000,4000000,3000000],0],
        2=>[8000000,250000,85000,[10000000,9000000,8000000,6000000,4500000,3500000,3000000],8000000],
        3=>[6000000,200000,70000,[8000000,7000000,6000000,5000000,4000000,3000000,2500000],5000000],
        4=>[4000000,150000,50000,[6000000,5000000,4500000,4000000,3000000,2500000,2000000],3000000],
    ];
    public const ROUNDS=['playoff'=>'Play-offs','r64'=>'Letzte 64','r32'=>'Letzte 32','r16'=>'Achtelfinale',
        'quarter'=>'Viertelfinale','semi'=>'Halbfinale','final'=>'Finale','title'=>'Titel'];
    public const CUPS=[
        'national'=>['Nationaler Pokal',500000,0,0,[],['r64'=>250000,'r32'=>500000,'r16'=>750000,'quarter'=>1250000,'semi'=>2000000,'final'=>3000000,'title'=>5000000]],
        'cl'=>['Champions League',12000000,1500000,500000,[3000000,2000000,1000000],
            ['playoff'=>1000000,'r16'=>3000000,'quarter'=>4000000,'semi'=>5000000,'final'=>7000000,'title'=>10000000]],
        'el'=>['Europa League',8000000,1000000,350000,[2000000,1500000,750000],
            ['playoff'=>750000,'r16'=>2000000,'quarter'=>3000000,'semi'=>4000000,'final'=>5000000,'title'=>7000000]],
        'ecl'=>['Conference League',5000000,750000,250000,[1500000,1000000,500000],
            ['playoff'=>500000,'r16'=>1500000,'quarter'=>2000000,'semi'=>3000000,'final'=>4000000,'title'=>5000000]],
        'youth'=>['Youth League',1000000,100000,35000,[],['r16'=>250000,'quarter'=>400000,'semi'=>600000,'final'=>800000,'title'=>1500000]],
    ];

    public static function league(int $tier,int $fixtures,int $wins,int $draws,int $clubs,int $rank,int $relegationPlaces,bool $promoted,?int $tvAmount=null): array {
        if (!isset(self::LEAGUE[$tier]) || $fixtures<1 || $fixtures>200 || $wins<0 || $draws<0 || $wins+$draws>$fixtures
            || $clubs<2 || $clubs>100 || $rank<1 || $rank>$clubs || $relegationPlaces<0 || $relegationPlaces>=$clubs
            || ($promoted && ($tier===1 || $rank>$clubs-$relegationPlaces))) {
            throw new DomainException('Bitte Spiele, Ergebnisse, Platzierung und Aufstieg prüfen.');
        }
        [$base,$win,$draw,$ranks,$promotion]=self::LEAGUE[$tier];
        $band=match (true) {
            $rank<=3=>$rank-1,
            $rank>$clubs-$relegationPlaces=>6,
            $rank<=round($clubs/3)=>3,
            $rank<=round($clubs*10/18)=>4,
            default=>5,
        };
        $funding=$tvAmount===null?[
            'Grundvergütung · Saisonstart'=>intdiv($base,2),
            'Grundvergütung · Winterpause'=>$base-intdiv($base,2),
        ]:['TV-Grundversorgung'=>$tvAmount];
        return $funding+[
            'Siegprämien'=>(int)round($wins*$win*self::REFERENCE_FIXTURES/$fixtures),
            'Unentschieden'=>(int)round($draws*$draw*self::REFERENCE_FIXTURES/$fixtures),
            'Platzierungsprämie'=>$ranks[$band],
            'Aufstiegsprämie'=>$promoted?$promotion:0,
        ];
    }

    /** Round keys represent actual participation, including the entry round. */
    public static function cup(string $code,int $wins,int $draws,int $rank,array $playedRounds): array {
        if (!isset(self::CUPS[$code]) || $wins<0 || $draws<0 || $wins+$draws>100 || $rank<0 || $rank>100) {
            throw new DomainException('Ungültiger Wettbewerb oder Spielverlauf.');
        }
        [, $entry,$win,$draw,$ranks,$rounds]=self::CUPS[$code];
        if (array_diff($playedRounds,array_keys($rounds))) throw new DomainException('Unbekannte Wettbewerbsrunde.');
        $amounts=['Teilnahme'=>$entry,'Siegprämien'=>$wins*$win,'Unentschieden'=>$draws*$draw,
            'Platzierungsprämie'=>$rank>0?($ranks[intdiv($rank-1,8)]??0):0];
        foreach ($rounds as $key=>$amount) if (in_array($key,$playedRounds,true)) $amounts[self::ROUNDS[$key]]=$amount;
        return $amounts;
    }

    public static function solidarity(int $budget,array $eligible): array {
        if ($budget<0 || $budget>1000000000000) throw new DomainException('Ungültiges internationales Saisonbudget.');
        $fund=intdiv($budget,10);
        $result=[];
        foreach ([1=>40,2=>35,3=>15,4=>10] as $tier=>$percent) {
            $count=$eligible[$tier]??0;
            if (!is_int($count) || $count<0) throw new DomainException('Ungültige Zahl anspruchsberechtigter Vereine.');
            $allocation=intdiv($fund*$percent,100);
            $result[$tier]=['budget'=>$allocation,'clubs'=>$count,'per_club'=>$count?intdiv($allocation,$count):0];
        }
        return $result;
    }
}
