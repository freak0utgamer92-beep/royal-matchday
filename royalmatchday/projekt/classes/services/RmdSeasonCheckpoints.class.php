<?php
require_once __DIR__.'/RmdCommunityAwards.class.php';

final class RmdSeasonCheckpoints {
    public static function ready(DbConnection $db): bool {
        return (bool)RmdSpotlightService::query($db,"SHOW TABLES LIKE 'rmd_season_step'");
    }

    public static function once(DbConnection $db,int $season,string $step,int $reference,callable $work): void {
        RmdCommunityAwards::transaction($db,static function() use ($db,$season,$step,$reference,$work) {
            $changed = 0;
            RmdSpotlightService::query($db,'INSERT IGNORE INTO rmd_season_step (season_id,step_code,reference_id,completed_at) VALUES (?,?,?,?)',
                [$season,$step,$reference,time()],$changed);
            if ($changed===1) $work();
        });
    }

    public static function has(DbConnection $db,int $season,string $step): bool {
        return (int)(self::entry($db,$season,$step,0)['completed_at']??0)>0;
    }

    private static function entry(DbConnection $db,int $season,string $step,int $reference): ?array {
        return RmdSpotlightService::query($db,'SELECT completed_at FROM rmd_season_step
            WHERE season_id=? AND step_code=? AND reference_id=?',[$season,$step,$reference])[0] ?? null;
    }

    public static function pending(DbConnection $db,int $season): array {
        return RmdSpotlightService::query($db,'SELECT step_code,reference_id FROM rmd_season_step
            WHERE season_id=? AND completed_at=0 ORDER BY step_code,reference_id',[$season]);
    }

    public static function atomicModule(DbConnection $db,int $season,string $step,callable $work): void {
        $previous=self::entry($db,$season,$step,0);
        if ($previous) {
            if (!(int)$previous['completed_at']) throw new DomainException("Saison #$season: Altlauf $step muss abgeglichen werden.");
            return;
        }
        SeasonTicketsService::withReadOnlySchema($db,static fn()=>self::once($db,$season,$step,0,$work));
    }

    public static function mark(DbConnection $db,int $season,string $step): void {
        RmdSpotlightService::query($db,'INSERT IGNORE INTO rmd_season_step
            (season_id,step_code,reference_id,completed_at) VALUES (?,?,0,?)',[$season,$step,time()]);
    }

    /**
     * Journal a module that owns its own commits. A completed call can be skipped.
     * An interrupted call requires reconciliation before the scheduler can retry it.
     */
    public static function legacy(DbConnection $db,int $season,string $step,int $reference,callable $work) {
        $row = self::entry($db,$season,$step,$reference);
        if ($row) {
            if ((int)$row['completed_at'] === 0) {
                throw new DomainException("Saison #$season: Unterbrochener Schritt $step (#$reference) muss abgeglichen werden.");
            }
            return null;
        }
        RmdSpotlightService::query($db,'INSERT INTO rmd_season_step (season_id,step_code,reference_id,completed_at)
            VALUES (?,?,?,0)',[$season,$step,$reference]);
        $result = $work();
        RmdSpotlightService::query($db,'UPDATE rmd_season_step SET completed_at=?
            WHERE season_id=? AND step_code=? AND reference_id=?',[time(),$season,$step,$reference]);
        return $result;
    }

    public static function rollPlayers(DbConnection $db,int $season,int $league): void {
        self::once($db,$season,'players',0,static function() use ($db,$league,$season) {
            RmdSpotlightService::query($db,"UPDATE spieler P JOIN verein T ON T.id=P.verein_id
                SET P.sa_tore=0,P.sa_spiele=0,P.sa_karten_gelb=0,P.sa_karten_gelb_rot=0,
                    P.sa_karten_rot=0,P.sa_assists=0 WHERE T.liga_id=?",[$league]);
            RmdCalendarContractService::refreshLeague($db,$league,getNowAsTimestamp());
            $managed=ClubProtectionService::managedClubSql('T','TPC','L');
            $legacy=RmdCalendarContractService::installed($db)?' AND P.rmd_contract_until IS NULL':'';
            $args=[$league];
            if (ClubProtectionService::ready($db)) {
                [$from,$to]=SeasonEndSalaryPaymentsService::window($db,$season);
                if ($to>$from) {
                    $legacy.=" AND NOT EXISTS (SELECT 1 FROM rmd_club_protection_period R
                        WHERE R.club_id=COALESCE(TPC.id,T.id) AND R.started_at<? AND (R.ended_at IS NULL OR R.ended_at>?))";
                    array_push($args,$to,$from);
                }
            }
            RmdSpotlightService::query($db,"UPDATE spieler P JOIN verein T ON T.id=P.verein_id
                LEFT JOIN verein TPC ON TPC.id=T.parent_club_id AND T.is_reserve=1
                JOIN liga L ON L.id=COALESCE(TPC.liga_id,T.liga_id)
                SET P.vertrag_spiele=GREATEST(0,P.vertrag_spiele-1)
                WHERE T.liga_id=? AND P.status='1' AND COALESCE(P.lending_owner_id,0)=0
                AND $managed".$legacy,$args);
        });
    }

    public static function book(WebSoccer $website,DbConnection $db,int $season,string $step,int $club,
        int $amount,string $subject,string $sender): void {
        if (!$amount) return;
        self::once($db,$season,$step,$club,static function() use ($website,$db,$season,$step,$club,$amount,$subject,$sender) {
            $row = RmdSpotlightService::query($db,"SELECT C.status,
                CASE WHEN C.is_reserve=1 THEN COALESCE(P.user_id,C.user_id) ELSE C.user_id END AS manager
                FROM verein C LEFT JOIN verein P ON P.id=C.parent_club_id WHERE C.id=? FOR UPDATE",[$club])[0] ?? null;
            if (!$row || $row['status']!=='1') throw new DomainException('Der Verein für die saisonbezogene Buchung ist nicht aktiv.');
            $metadata = ['season_id'=>$season,'source_system'=>'season','reference_type'=>$step,'reference_id'=>$club,
                'idempotency_key'=>'rmd-season-'.$season.'-'.$step.'-'.$club];
            if ($amount<0 && LeagueVisibilityService::clubUnderProtection($db,$club)) {
                ClubProtectionService::suspend($db,$club,abs($amount),$subject,$metadata);
                return;
            }
            $ok = $amount>0 ? BankAccountDataService::bookCredit($website,$db,$club,$amount,$subject,$sender,$metadata,true)
                : BankAccountDataService::bookDebit($website,$db,$club,abs($amount),$subject,$sender,$metadata,true);
            if (!$ok) throw new RuntimeException('Die saisonbezogene Buchung konnte nicht gespeichert werden.');
        });
    }
}
