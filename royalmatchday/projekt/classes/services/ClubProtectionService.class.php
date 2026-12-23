<?php

final class ClubProtectionService
{
    public const MIGRATION='202612120006';

    public static function ready(DbConnection $db): bool
    {
        static $cache;
        $cache??=new WeakMap();
        return $cache[$db->connection]??=DatabaseMigrationService::isMigrationApplied($db,self::MIGRATION);
    }

    private static function q(DbConnection $db,string $sql,array $args=[]): array
    {
        return RmdSpotlightService::query($db,$sql,$args);
    }

    public static function managedClubSql(string $club,string $parent,string $league): string
    {
        return "COALESCE($league.visibility_mode,'active')<>'background'
            AND (CASE WHEN $parent.id IS NOT NULL THEN COALESCE(NULLIF($parent.user_id_actual,0),$parent.user_id,0)
                ELSE COALESCE(NULLIF($club.user_id_actual,0),$club.user_id,0) END)>0";
    }

    public static function status(DbConnection $db,int $club): ?array
    {
        $row=self::q($db,"SELECT C.id,C.nationalteam,COALESCE(P.id,C.id) AS root_id,
            COALESCE(P.finanz_budget,C.finanz_budget) AS balance,COALESCE(L.visibility_mode,'active') AS mode,
            COALESCE(NULLIF(P.user_id_actual,0),NULLIF(P.user_id,0),
                IF(P.id IS NULL,COALESCE(NULLIF(C.user_id_actual,0),NULLIF(C.user_id,0)),NULL),0) AS manager
            FROM verein C LEFT JOIN verein P ON P.id=C.parent_club_id AND C.is_reserve=1
            LEFT JOIN liga L ON L.id=COALESCE(P.liga_id,C.liga_id) WHERE C.id=?",[$club])[0]??null;
        if (!$row) return null;
        $row['reason']=$row['nationalteam']==='1'?'':($row['mode']==='background'?'background':((int)$row['manager']?'':'vacant'));
        return $row;
    }

    public static function reconcileAll(DbConnection $db,int $at): void
    {
        foreach (self::q($db,"SELECT id FROM verein WHERE nationalteam='0' AND is_reserve=0 AND status='1' ORDER BY id") as $row) {
            self::reconcile($db,(int)$row['id'],$at);
        }
    }

    public static function initializeTestWorldAt(DbConnection $db,int $at): void
    {
        if (!self::ready($db)) return;
        // A fresh test scenario can begin before the installation timestamp of its baseline data.
        self::q($db,"UPDATE rmd_club_protection_period R JOIN verein C ON C.id=R.club_id
            LEFT JOIN liga L ON L.id=C.liga_id SET R.started_at=?,R.starting_balance=C.finanz_budget
            WHERE R.ended_at IS NULL AND R.started_at>? AND C.status='1' AND C.nationalteam='0'
            AND (L.visibility_mode='background' OR COALESCE(NULLIF(C.user_id_actual,0),C.user_id,0)=0)",[$at,$at]);
        self::reconcileChanges($db,$at);
    }

    public static function reconcileChanges(DbConnection $db,int $at): void
    {
        $rows=self::q($db,"SELECT C.id FROM verein C LEFT JOIN liga L ON L.id=C.liga_id
            LEFT JOIN rmd_club_protection_period R ON R.club_id=C.id AND R.ended_at IS NULL
            WHERE C.status='1' AND C.nationalteam='0' AND C.is_reserve=0 AND
            ((R.id IS NULL AND (L.visibility_mode='background' OR COALESCE(NULLIF(C.user_id_actual,0),C.user_id,0)=0))
                OR (R.id IS NOT NULL AND COALESCE(L.visibility_mode,'active')<>'background'
                    AND COALESCE(NULLIF(C.user_id_actual,0),C.user_id,0)>0))");
        foreach ($rows as $club) self::reconcile($db,(int)$club['id'],$at);
    }

    public static function reconcile(DbConnection $db,int $club,int $at): ?array
    {
        $state=self::status($db,$club);
        if (!$state) return null;
        $root=(int)$state['root_id'];
        if ($state['reason']!=='') {
            self::q($db,"INSERT IGNORE INTO rmd_club_protection_period (club_id,started_at,starting_balance,reason)
                VALUES (?,?,?,?)",[$root,$at,$state['balance'],$state['reason']]);
        } else {
            // Close the period and move calendar deadlines in the same statement.
            self::q($db,"UPDATE rmd_club_protection_period R
                LEFT JOIN verein T ON T.id=R.club_id OR (T.is_reserve=1 AND T.parent_club_id=R.club_id)
                LEFT JOIN spieler S ON S.verein_id=T.id AND S.rmd_contract_until IS NOT NULL
                    AND S.status='1' AND COALESCE(S.lending_owner_id,0)=0
                SET S.rmd_contract_until=DATE_ADD(S.rmd_contract_until,INTERVAL GREATEST(0,DATEDIFF(FROM_UNIXTIME(?),
                    FROM_UNIXTIME(GREATEST(R.started_at,COALESCE(S.last_team_change_date,0))))) DAY),
                    R.ended_at=GREATEST(R.started_at,?)
                WHERE R.club_id=? AND R.ended_at IS NULL",[$at,$at,$root]);
        }
        return $state+self::currentPeriod($db,$root);
    }

    public static function currentPeriod(DbConnection $db,int $root): array
    {
        return self::q($db,"SELECT id AS period_id,started_at,starting_balance FROM rmd_club_protection_period
            WHERE club_id=? AND ended_at IS NULL",[$root])[0]??[];
    }

    public static function suspend(DbConnection $db,int $club,int $amount,string $subject,array $meta): void
    {
        if (!self::ready($db)) return;
        $at=(int)getNowAsTimestamp();
        $state=self::reconcile($db,$club,$at);
        if (!$state) return;
        $from=(int)($meta['period_from']??0);
        $to=(int)($meta['period_to']??0);
        $periods=$from>0 && $to>$from
            ? self::q($db,"SELECT id AS period_id,LEAST(COALESCE(ended_at,?),?)-GREATEST(started_at,?) AS duration
                FROM rmd_club_protection_period WHERE club_id=? AND started_at<? AND (ended_at IS NULL OR ended_at>?)
                ORDER BY started_at,id",[$to,$to,$from,(int)$state['root_id'],$to,$from])
            : (empty($state['period_id'])?[]:[['period_id'=>$state['period_id'],'duration'=>1]]);
        if (!$periods) return;
        $duration=array_sum(array_column($periods,'duration'));
        if (!$duration) return;
        $category=preg_match('/salary|gehalt|match_bonuspayment/i',$subject)?'salary':'operating';
        $identity=$meta['idempotency_key']??implode(':',[$subject,$amount,$meta['source_system']??'',
            $meta['reference_type']??'',$meta['reference_id']??0,$meta['season_id']??0,date('Y-m-d',$at)]);
        $elapsed=0;
        $allocated=0;
        foreach ($periods as $period) {
            $elapsed+=(int)$period['duration'];
            $runningTotal=(int)round($amount*$elapsed/$duration);
            if ($runningTotal>$allocated) {
                self::q($db,"INSERT IGNORE INTO rmd_club_protection_suspended
                    (period_id,club_id,event_key,category,amount,observed_at) VALUES (?,?,?,?,?,?)",
                    [(int)$period['period_id'],$club,hash('sha256',$identity),$category,$runningTotal-$allocated,$at]);
            }
            $allocated=$runningTotal;
        }
    }

    /** Settlement recognizes only the managed portion of the billing window. */
    public static function managedFraction(DbConnection $db,int $club,int $from,int $to): float
    {
        if ($to<=$from) return LeagueVisibilityService::clubUnderProtection($db,$club)?0:1;
        if (!self::ready($db)) return LeagueVisibilityService::clubUnderProtection($db,$club)?0:1;
        $state=self::reconcile($db,$club,(int)getNowAsTimestamp());
        if (!$state) return 0;
        $row=self::q($db,"SELECT COALESCE(SUM(GREATEST(0,CAST(LEAST(COALESCE(ended_at,?),?) AS SIGNED)
            -CAST(GREATEST(started_at,?) AS SIGNED))),0) AS suspended FROM rmd_club_protection_period
            WHERE club_id=? AND started_at<? AND (ended_at IS NULL OR ended_at>?)",
            [$to,$to,$from,(int)$state['root_id'],$to,$from])[0];
        return max(0,1-(int)$row['suspended']/($to-$from));
    }

    public static function settleTax(WebSoccer $env,DbConnection $db,int $club,int $league,int $season,int $federation,int $amount): ?array
    {
        $at=(int)$env->getNowAsTimestamp();
        FederationDataService::ensureSchema($db);
        $receipt=null;
        FinanceSeasonSettlementService::once($db,'club_tax', $season,$club,
            static function()use($env,$db,$club,$league,$season,$federation,$amount,$at,&$receipt):void {
                self::q($db,'SELECT id FROM verein WHERE id=? FOR UPDATE',[$club]);
                $state=self::reconcile($db,$club,$at);
                $identity='license-fee:'.$season.':'.$club;
                $oldClub=self::q($db,'SELECT betrag,datum FROM konto WHERE finance_idempotency_key=?',[$identity])[0]??null;
                $oldSystem=self::q($db,"SELECT 1 FROM finance_season_settlement
                    WHERE kind='protected_club_tax' AND season_id=? AND reference_id=?",[$season,$club]);
                $payer=$oldClub?'club':($oldSystem || !empty($state['reason'])?'system':'club');
                if (!$oldClub && !$oldSystem) {
                    if ($payer==='club' && !BankAccountDataService::bookDebit($env,$db,$club,$amount,'tax_annual_subject',
                        getConfig('projectname'),['source_system'=>'federation_license','reference_type'=>'league',
                            'reference_id'=>$league,'season_id'=>$season,'idempotency_key'=>$identity],true)) {
                        throw new RuntimeException('Verbandssteuer konnte nicht gebucht werden.');
                    }
                    $flow=FederationDataService::distributeIncomeWithSink($env,$db,$federation,$league,$club,$amount,'income_tax',
                        $payer==='system'?'Vom System übernommene jährliche Verbandsabgabe':'Jährliche Verbandsabgabe',[],true);
                    $receipt=['payer'=>$payer,'flow'=>$flow];
                }
                self::q($db,'INSERT INTO rmd_club_protection_tax (season_id,club_id,federation_id,period_id,amount,payer,paid_at)
                    VALUES (?,?,?,?,?,?,?)',[$season,$club,$federation,$payer==='system'?($state['period_id']??null):null,
                        $oldClub?abs((int)$oldClub['betrag']):$amount,$payer,(int)($oldClub['datum']??$at)]);
            });
        return $receipt;
    }

    public static function report(DbConnection $db,int $club): ?array
    {
        $state=self::status($db,$club);
        if (!$state || !self::ready($db)) return null;
        $root=(int)$state['root_id'];
        $state+=self::currentPeriod($db,$root);
        $start=(int)($state['started_at']??0);
        if (!$start) return $state;
        $state['costs']=array_column(self::q($db,"SELECT category,SUM(amount) AS total FROM rmd_club_protection_suspended
            WHERE period_id=? GROUP BY category",[(int)$state['period_id']]),'total','category');
        $state['income']=self::q($db,"SELECT COALESCE(SUM(K.betrag),0) AS income,
            COALESCE(SUM(CASE WHEN K.verwendung LIKE '%prize%' OR K.verwendung LIKE '%premium%' OR K.verwendung LIKE '%praemie%'
                OR K.verwendung LIKE '%prämie%' THEN K.betrag ELSE 0 END),0) AS prizes
            FROM konto K JOIN verein V ON V.id=K.verein_id WHERE (V.id=? OR (V.is_reserve=1 AND V.parent_club_id=?))
            AND K.datum>=? AND K.betrag>0",[$root,$root,$start])[0];
        $state['tax']=self::q($db,"SELECT COALESCE(SUM(amount),0) AS total FROM rmd_club_protection_tax
            WHERE club_id=? AND payer='system' AND paid_at>=?",[$root,$start])[0]['total'];
        $state['contracts']=self::q($db,"SELECT IF(S.rmd_contract_until IS NULL,'seasons','days') AS unit,
            CASE WHEN S.rmd_contract_until IS NULL THEN S.vertrag_spiele ELSE GREATEST(0,
                DATEDIFF(S.rmd_contract_until,FROM_UNIXTIME(GREATEST(?,COALESCE(S.last_team_change_date,0))))) END AS remaining,
            COUNT(*) AS players FROM spieler S JOIN verein V ON V.id=S.verein_id
            WHERE S.status='1' AND COALESCE(S.lending_owner_id,0)=0
                AND (V.id=? OR (V.is_reserve=1 AND V.parent_club_id=?))
            GROUP BY unit,remaining ORDER BY unit,remaining",[$start,$root,$root]);
        $state['staff']=self::q($db,"SHOW TABLES LIKE 'staff_member'")?self::q($db,"SELECT S.contract_seasons_remaining AS remaining,
            COUNT(*) AS employees FROM staff_member S JOIN verein V ON V.id=S.team_id
            WHERE S.status='active' AND (V.id=? OR (V.is_reserve=1 AND V.parent_club_id=?))
            GROUP BY S.contract_seasons_remaining ORDER BY S.contract_seasons_remaining",[$root,$root]):[];
        return $state;
    }
}
