<?php

require_once __DIR__.'/RmdCommunityAwards.class.php';

final class RmdAwardPrestige {
    public const LIMITS = ['market_pct'=>3,'demand_pct'=>15,'reputation_points'=>5];
    private const AWARDS = ['ballon_dor','the_best','kopa','yashin','goldener_schuh','cruyff_trainer_v2','klub_des_jahres',
        'liga_spieler_der_saison','liga_meister'];
    private const RATED_LEVELS=[
        'ballon_dor'=>[100,100,100],'the_best'=>[80,80,80],
        'kopa'=>[65,65,65],'yashin'=>[65,65,65],'gerd_mueller'=>[65,65,65],'goldener_schuh'=>[65,65,65],
        'puskas'=>[45,45,45],'liga_tor_v3'=>[35,35,35],'liga_spieler_der_saison'=>[65,45,65],
        'liga_bester_torwart'=>[45,25,45],'liga_bester_vertreidiger'=>[45,25,45],
        'liga_bester_mittelfeldspieler'=>[45,25,45],'liga_bester_stuermer_v2'=>[45,25,45],
        'coach_season'=>[0,25,65],'cruyff_trainer_v2'=>[0,45,80],'klub_des_jahres'=>[0,80,0],
        'liga_meister'=>[0,65,0],
    ];
    private const COLUMNS = ['market_pct'=>'player_id','demand_pct'=>'club_id','reputation_points'=>'user_id'];

    private static function ready(DbConnection $db): bool {
        static $ready;
        $ready ??= new WeakMap();
        return $ready[$db->connection] ??= (bool)RmdCommunityAwards::query($db,"SHOW TABLES LIKE 'rmd_award_prestige'");
    }

    public static function record(DbConnection $db,int $ceremony,string $code,array $winner,array $rules,int $at): void {
        $levels=!empty($rules['rating_policy'])?(self::RATED_LEVELS[$code]??null):
            (in_array($code,self::AWARDS,true)?[100,100,100]:null);
        if (empty($rules['prestige_enabled']) || !$levels || !self::ready($db)) return;
        $player = (int)($winner['player_id'] ?? 0);
        $club = (int)($winner['team_id'] ?? 0);
        $manager = (int)($winner['user_id'] ?? 0);
        $market = $player ? intdiv(self::bounded($rules,'market_pct')*$levels[0],100) : 0;
        $demand = $club ? intdiv(self::bounded($rules,'demand_pct')*$levels[1],100) : 0;
        $reputation = $manager ? intdiv(self::bounded($rules,'reputation_points')*$levels[2],100) : 0;
        if (!$market && !$demand && !$reputation) return;
        $ends = $at+86400*min(30,max(1,(int)($rules['prestige_days'] ?? 14)));
        RmdCommunityAwards::query($db,'INSERT IGNORE INTO rmd_award_prestige VALUES (?,?,?,?,?,?,?,?,?,?)',
            [$ceremony,$code,$player,$club,$manager,$market,$demand,$reputation,$at,$ends]);
    }

    public static function recordFanInterest(DbConnection $db,int $cycle,int $ceremony,string $scope,string $code,array $winner,array $rules,int $at): void {
        $club=(int)($winner['team_id']??0);
        $points=max(0,min(5,(int)($rules['prestige_fan_interest']??0)));
        if ($scope!=='global' || !in_array($code,self::AWARDS,true) || !$club || !$points || empty($rules['prestige_enabled'])) return;
        if (!class_exists('FanCenterService') || !FanCenterService::ready($db)
            || !RmdCommunityAwards::query($db,"SHOW TABLES LIKE 'rmd_award_fan_effect'")) return;
        FanCenterService::applyAwardInterest($db,$cycle,$ceremony,$code,$club,$points,$at);
    }

    private static function bounded(array $rules,string $key): int {
        return min(self::LIMITS[$key],max(0,(int)($rules['prestige_'.$key] ?? 0)));
    }

    public static function bonus(DbConnection $db,string $key,int $id,int $at): int {
        if ($id < 1 || !isset(self::COLUMNS[$key]) || !self::ready($db)) return 0;
        $column = self::COLUMNS[$key];
        $row = RmdCommunityAwards::query($db,"SELECT MAX($key) AS bonus FROM rmd_award_prestige
            WHERE $column=? AND starts_at<=? AND ends_at>?",[$id,$at,$at])[0];
        return min(self::LIMITS[$key],(int)$row['bonus']);
    }
}
