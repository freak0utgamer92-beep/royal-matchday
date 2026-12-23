<?php

final class RmdClubInitialization {
    public static function budget(): int {
        return max(0,min(2147483647,(int)getConfig('rmd_professional_opening_budget',50000000)));
    }

    public static function eligibleTestClubs(DbConnection $db): array {
        if (!RmdCompetitionRewards::ready($db) || !RmdTestSeasonCenter::authorized($db) || RmdTestSeasonRun::blocksRegularWork($db)) return [];
        $q=static fn($sql,$args=[])=>RmdSpotlightService::query($db,$sql,$args);
        if (!$q("SHOW TABLES LIKE 'rmd_testworld_origin'") || $q("SELECT id FROM season_cycle WHERE status='completed' LIMIT 1")
            || $q("SELECT id FROM spiel WHERE berechnet='1' OR COALESCE(minutes,0)>0 LIMIT 1")
            || $q("SELECT id FROM youthmatch WHERE simulated='1' LIMIT 1")) return [];
        return $q("SELECT V.id,V.name,V.finanz_budget,L.id AS league_id,L.name AS league,L.land FROM verein V
            JOIN liga L ON L.id=V.liga_id WHERE V.status=1 AND V.is_reserve=0 AND V.nationalteam='0'
            AND V.team_type='first' AND COALESCE(V.user_id,0)=0
            AND EXISTS (SELECT 1 FROM rmd_testworld_origin O WHERE O.kind='club' AND O.entity_id=V.id)
            AND NOT EXISTS (SELECT 1 FROM rmd_test_club_opening_balance B WHERE B.club_id=V.id)
            AND NOT EXISTS (SELECT 1 FROM konto K WHERE K.verein_id=V.id)
            ORDER BY L.land,L.name,V.name,V.id");
    }

    public static function prepareTestClubs(DbConnection $db,array $balances,int $amount,int $admin): int {
        if (!$balances || $amount!==self::budget()) throw new DomainException('Bitte die Startbudget-Vorschau erneut berechnen.');
        $q=static fn($sql,$args=[])=>RmdSpotlightService::query($db,$sql,$args);
        $lock=RmdSeasonCloseChecks::lock($db);
        try {
            return TrainingCenterService::atomic($db,static function()use($db,$q,$balances,$amount,$admin) {
                $ids=array_map('intval',array_keys($balances));
                sort($ids);
                $marks=implode(',',array_fill(0,count($ids),'?'));
                $q("SELECT id FROM verein WHERE id IN ($marks) ORDER BY id FOR UPDATE",$ids);
                $eligible=array_column(self::eligibleTestClubs($db),null,'id');
                foreach ($balances as $club=>$old) {
                    if (!isset($eligible[$club]) || (int)$eligible[$club]['finanz_budget']!==(int)$old) {
                        throw new DomainException('Seit der Vorschau haben sich Vereinsdaten oder der Teststatus geändert.');
                    }
                    $q('INSERT INTO rmd_test_club_opening_balance (club_id,admin_id,old_amount,new_amount,applied_at) VALUES (?,?,?,?,?)',
                        [$club,$admin,$old,$amount,time()]);
                    $q('UPDATE verein SET finanz_budget=? WHERE id=?',[$amount,$club]);
                }
                return count($balances);
            });
        } finally { RmdSeasonCloseChecks::unlock($db,$lock); }
    }

    /** Apply only when inserting a new club. The initial balance is part of that INSERT. */
    public static function newClub(array $columns): array {
        if (!empty($columns['nationalteam'])) return $columns;
        $first=empty($columns['is_reserve']) && empty($columns['parent_club_id'])
            && ($columns['team_type']??'first')==='first';
        $columns['finanz_budget']=(string)($first?self::budget():0);
        return $columns;
    }
}
