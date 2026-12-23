<?php

final class RmdCalendarContractService {
    public static function installed(DbConnection $db): bool {
        static $installed;
        $installed??=new WeakMap();
        return $installed[$db->connection]??=DatabaseMigrationService::isMigrationApplied($db,'202612120001');
    }

    public static function ends(DbConnection $db,int $at): array {
        if (!RmdSpotlightService::query($db,"SHOW TABLES LIKE 'season_cycle'")) return [];
        $rows=RmdSpotlightService::query($db,"SELECT DISTINCT planned_end_date FROM season_cycle
            WHERE start_date>0 AND planned_end_date>? AND planned_end_date>start_date
            AND status IN ('active','planned','setup') ORDER BY planned_end_date",[$at]);
        return array_map(static fn($row)=>date('Y-m-d',(int)$row['planned_end_date']),$rows);
    }

    public static function remaining(string $until,array $ends,string $today): ?int {
        if ($until<=$today) return 0;
        if (!$ends || end($ends)<$until) return null;
        return count(array_filter($ends,static fn($end)=>$end>=$today && $end<$until))+1;
    }

    public static function refreshLeague(DbConnection $db,int $league,int $at): void {
        if (!self::installed($db)) return;
        $ends=self::ends($db,$at);
        $today=date('Y-m-d',$at);
        $managed="V.liga_id=? AND P.status='1' AND ".ClubProtectionService::managedClubSql('V','R','L');
        $clubs='JOIN verein V ON V.id=P.verein_id LEFT JOIN verein R ON R.id=V.parent_club_id AND V.is_reserve=1
            JOIN liga L ON L.id=COALESCE(R.liga_id,V.liga_id)';
        $rows=RmdSpotlightService::query($db,"SELECT DISTINCT P.rmd_contract_until FROM spieler P
            $clubs WHERE $managed
            AND COALESCE(P.lending_owner_id,0)=0 AND P.rmd_contract_until IS NOT NULL",[$league]);
        foreach ($rows as $row) {
            $until=$row['rmd_contract_until'];
            RmdSpotlightService::query($db,"UPDATE spieler P $clubs
                SET P.vertrag_spiele=? WHERE $managed
                AND COALESCE(P.lending_owner_id,0)=0 AND P.rmd_contract_until=?",
                [self::remaining($until,$ends,$today),$league,$until]);
        }
    }
}
