<?php

require_once __DIR__.'/CompetitionPrizeService.class.php';
require_once __DIR__.'/YouthInternationalCompetition.class.php';

final class YouthInternationalAwards
{
    /** A season budget comes from the signed contract. The 70% reserve never enters the general club balance. */
    public static function freeze(DbConnection $db,int $season,int $contract,array $rules,int $available): void {
        $limit=CompetitionCoreConfiguration::internationalBudget($rules);
        if ($available < $limit['maximum']) {
            throw new DomainException('Der Youth-League-TV-Vertrag deckt die möglichen Saisonprämien nicht.');
        }
        FmtvService::rows($db,'INSERT IGNORE INTO competition_youth_budget
            (season_id,contract_id,available,rules) VALUES (?,?,?,?)',
            [$season,$contract,$available,json_encode($rules,JSON_THROW_ON_ERROR)]);
    }

    public static function reconcile(WebSoccer $website,DbConnection $db): void {
        if (!YouthInternationalCompetition::installed($db)
            || !DatabaseMigrationService::isMigrationApplied($db,'202612110001')) return;
        self::recoverCash($website,$db);
        $budgets=FmtvService::rows($db,"SELECT B.* FROM competition_youth_budget B
            JOIN saison S ON S.id=B.season_id WHERE S.beendet='0' AND B.settled_at=0 ORDER BY B.season_id");
        foreach ($budgets as $budget) {
            $season=(int)$budget['season_id'];
            $rules=json_decode($budget['rules'],true,16,JSON_THROW_ON_ERROR);
            $teams=FmtvService::rows($db,"SELECT team_id FROM international_competition_qualification
                WHERE season_id=? AND competition='youth'",[$season]);
            $fixtures=YouthInternationalCompetition::fixtures($db,$season);
            if (!$fixtures) continue;
            $existing=[];
            foreach (FmtvService::rows($db,'SELECT team_id,claim_code FROM competition_youth_grant WHERE season_id=?',[$season]) as $claim) {
                $existing[(int)$claim['team_id']][$claim['claim_code']]=true;
            }
            $post=static function(int $team,string $key,int $amount) use ($website,$db,$season,&$existing) {
                if ($amount<1 || isset($existing[$team][$key])) return;
                self::credit($website,$db,$season,$team,$key,$amount);
                $existing[$team][$key]=true;
            };
            foreach ($teams as $team) $post((int)$team['team_id'],'entry',(int)$rules['entry']);
            $league=[];
            $completedFinal=false;
            $knockout=[1=>'playoff',2=>'r16',3=>'quarter',4=>'semi',5=>'final'];
            foreach ($fixtures as $match) {
                $phase=(int)$match['international_phase'];
                $home=(int)$match['home_team_id'];
                $away=(int)$match['guest_team_id'];
                if ($phase===0) $league[]=$match;
                else {
                    $round=$knockout[$phase];
                    $post($home,$round,(int)$rules['rounds'][$round]);
                    $post($away,$round,(int)$rules['rounds'][$round]);
                }
                if ((int)$match['simulated']!==1) continue;
                $winner=(int)$match['international_winner'];
                if ($phase===0) {
                    $key='match-'.(int)$match['id'];
                    if ($winner) $post($winner,$key,(int)$rules['win']);
                    else {
                        $post($home,$key,(int)$rules['draw']);
                        $post($away,$key,(int)$rules['draw']);
                    }
                } elseif ($phase===5 && $winner) {
                    $post($winner,'title',(int)$rules['rounds']['title']);
                    $completedFinal=true;
                }
            }
            if (count($league)===108 && !array_filter($league,static fn($match)=>(int)$match['simulated']!==1)) {
                foreach (YouthInternationalCompetition::table($league) as $index=>$row) {
                    foreach ($rules['placement'] as $limit=>$award) {
                        if ($index+1>$limit) continue;
                        $post($row['team'],'placement',(int)$award);
                        break;
                    }
                }
            }
            if ($completedFinal) FmtvService::rows($db,'UPDATE competition_youth_budget SET settled_at=? WHERE season_id=?',[time(),$season]);
        }
    }

    public static function payAcademyCosts(WebSoccer $website,DbConnection $db,int $team,int $period,int $amount): void {
        $subject='youthacademy_player_cost_subject';
        if (!YouthInternationalCompetition::installed($db)
            || !(new CompetitionCenterData($db))->has('konto','finance_idempotency_key')) {
            BankAccountDataService::debitAmount($website,$db,$team,$amount,$subject,'Jugendakademie');
            return;
        }
        $query=static fn($sql,$args)=>FmtvService::rows($db,$sql,$args);
        $db->connection->begin_transaction();
        try {
            $query('INSERT IGNORE INTO competition_youth_grant_use (team_id,cost_period,grant_amount,club_amount,created_at)
                VALUES (?,?,0,0,0)',[$team,$period]);
            $prior=$query('SELECT created_at FROM competition_youth_grant_use WHERE team_id=? AND cost_period=? FOR UPDATE',[$team,$period])[0];
            if (!(int)$prior['created_at']) {
                $remaining=$amount;
                foreach ($query('SELECT season_id,claim_code,remaining_amount FROM competition_youth_grant
                    WHERE team_id=? AND remaining_amount>0 ORDER BY season_id,claim_code FOR UPDATE',[$team]) as $grant) {
                    $used=min($remaining,(int)$grant['remaining_amount']);
                    if (!$used) break;
                    $query('UPDATE competition_youth_grant SET remaining_amount=remaining_amount-?
                        WHERE season_id=? AND team_id=? AND claim_code=?',[$used,(int)$grant['season_id'],$team,$grant['claim_code']]);
                    $remaining-=$used;
                }
                if ($remaining>0) BankAccountDataService::bookDebit($website,$db,$team,$remaining,$subject,'Jugendakademie',
                    ['source_system'=>'youth_academy','idempotency_key'=>'youth-academy-cost:'.$team.':'.$period],true);
                $query('UPDATE competition_youth_grant_use SET grant_amount=?,club_amount=?,created_at=? WHERE team_id=? AND cost_period=?',
                    [$amount-$remaining,$remaining,time(),$team,$period]);
            }
            $db->connection->commit();
        } catch (Throwable $failure) {
            $db->connection->rollback();
            throw $failure;
        }
    }

    private static function recoverCash(WebSoccer $website,DbConnection $db): void {
        $query=static fn($sql,$args=[])=>RmdSpotlightService::query($db,$sql,$args);
        $pending=$query("SELECT season_id,team_id,claim_code FROM competition_youth_grant
            WHERE cash_booked=0 ORDER BY season_id,team_id,(claim_code<>'entry'),claim_code LIMIT 200");
        foreach ($pending as $grant) {
            $season=(int)$grant['season_id'];
            $team=(int)$grant['team_id'];
            $key=$grant['claim_code'];
            $db->connection->begin_transaction();
            try {
                $current=$query('SELECT cash_amount,cash_booked FROM competition_youth_grant
                    WHERE season_id=? AND team_id=? AND claim_code=? FOR UPDATE',[$season,$team,$key])[0]??null;
                if ($current && !(int)$current['cash_booked']) {
                    self::bookCash($website,$db,$season,$team,$key,(int)$current['cash_amount']);
                    $query('UPDATE competition_youth_grant SET cash_booked=1 WHERE season_id=? AND team_id=? AND claim_code=?',
                        [$season,$team,$key]);
                }
                $db->connection->commit();
            } catch (Throwable $failure) {
                $db->connection->rollback();
                throw $failure;
            }
        }
    }

    private static function bookCash(WebSoccer $website,DbConnection $db,int $season,int $team,string $key,int $cash): void {
        if ($key==='entry') {
            // The former call stored one cash credit per club and season under the boolean payout key.
            $prefix='competition-prize:youth_league:'.$season.':'.$team.':';
            $legacy=RmdSpotlightService::query($db,'SELECT id,betrag FROM konto
                WHERE finance_idempotency_key=? AND finance_reference_type=? AND finance_reference_id=?
                AND finance_season_id=? AND verein_id=? FOR UPDATE',
                [$prefix.hash('sha256','1'),'youth_league',$season,$season,$team])[0]??null;
            if ($legacy) {
                if ((int)$legacy['betrag']!==$cash) {
                    throw new DomainException('Historische Youth-League-Buchung #'.$legacy['id'].' stimmt nicht mit der Teilnahmeprämie überein.');
                }
                RmdSpotlightService::query($db,'UPDATE konto SET finance_idempotency_key=? WHERE id=?',
                    [$prefix.hash('sha256',$season.':'.$key),(int)$legacy['id']]);
                return;
            }
        }
        CompetitionPrizeService::credit($website,$db,$team,$cash,'cup_cuproundaward_perround_subject',
            YouthInternationalCompetition::NAME,'youth_league',$season,$season,$season.':'.$key,true);
    }

    private static function credit(WebSoccer $website,DbConnection $db,int $season,int $team,string $key,int $amount): void {
        if (!(new CompetitionCenterData($db))->has('konto','finance_idempotency_key')) {
            throw new DomainException('Für Youth-League-Auszahlungen fehlt das Finanzjournal mit Buchungsreferenzen.');
        }
        $query=static fn($sql,$args)=>FmtvService::rows($db,$sql,$args);
        $db->connection->begin_transaction();
        try {
            $budget=$query('SELECT available,spent FROM competition_youth_budget WHERE season_id=? FOR UPDATE',[$season])[0];
            if (!$query('SELECT 1 FROM competition_youth_grant WHERE season_id=? AND team_id=? AND claim_code=?',[$season,$team,$key])) {
                if ((int)$budget['spent']+$amount>(int)$budget['available']) {
                    throw new DomainException('Die Youth-League-Saisongrenze ist erreicht.');
                }
                $restricted=intdiv($amount*70,100);
                $cash=$amount-$restricted;
                self::bookCash($website,$db,$season,$team,$key,$cash);
                $query('INSERT INTO competition_youth_grant
                    (season_id,team_id,claim_code,cash_amount,restricted_amount,remaining_amount,created_at,cash_booked)
                    VALUES (?,?,?,?,?,?,?,1)',[$season,$team,$key,$cash,$restricted,$restricted,time()]);
                $query('UPDATE competition_youth_budget SET spent=spent+? WHERE season_id=?',[$amount,$season]);
            }
            $db->connection->commit();
        } catch (Throwable $failure) {
            $db->connection->rollback();
            throw $failure;
        }
    }
}

