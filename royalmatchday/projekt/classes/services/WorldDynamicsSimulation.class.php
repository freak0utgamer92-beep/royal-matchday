<?php

final class WorldDynamicsSimulation {
    public const SCENARIOS = [
        'steady'=>'Konstante Ausgangslage',
        'international'=>'Internationaler Aufschwung',
        'economy'=>'Investitionen und Transfermarkt',
        'academy'=>'Nachwuchs und Infrastruktur',
        'decline'=>'Sportlicher und wirtschaftlicher Rückgang',
        'missing'=>'Internationale Datenlücke',
    ];

    /** Relative target changes for the six observed factors. */
    private const SHIFTS = [
        'steady'=>[0,0,0,0,0,0],
        'international'=>[24,7,0,0,0,15],
        'economy'=>[0,8,24,0,8,5],
        'academy'=>[0,8,0,22,22,0],
        'decline'=>[-18,-20,-22,-5,-5,-10],
        'missing'=>[null,0,0,0,0,0],
    ];

    public static function forecast(array $league,array $settings,string $scenario,int $years,bool $hasInternational): array {
        if (!isset(self::SCENARIOS[$scenario]) || $years<1 || $years>10) {
            throw new InvalidArgumentException('Ungültiges WorldDynamics-Szenario.');
        }
        $factors = $league['factors'];
        $published = (float)$league['score'];
        $weights = $settings['weights'];
        $cap = (float)$settings['season_cap'];
        $path = [['year'=>0,'score'=>$published,'delta'=>null,'factors'=>$factors]];
        $shifts = self::SHIFTS[$scenario];
        $targets = [];
        foreach ($shifts as $i=>$shift) {
            $targets[] = $shift===null?null:max(0,min(100,$factors[$i]+$shift));
        }
        for ($year=1;$year<=$years;$year++) {
            $observations = $targets;
            if ($year===1 || !$hasInternational) $observations[0] = null;
            $result = LeagueReputationService::evolve($factors,$observations,$weights,$cap,$published);
            $factors = $result['factors'];
            $next = $result['score'];
            $path[] = ['year'=>$year,'score'=>$next,'delta'=>round($next-$published,2),'factors'=>$factors];
            $published = $next;
        }
        return $path;
    }
}
