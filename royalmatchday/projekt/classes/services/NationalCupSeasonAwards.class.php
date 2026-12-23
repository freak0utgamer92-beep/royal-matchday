<?php

require_once __DIR__.'/RmdSpotlightService.class.php';
require_once __DIR__.'/CompetitionPrizeService.class.php';

final class NationalCupSeasonAwards
{
    public static function freeze(DbConnection $db,int $config,int $season,string $name,string $rules): void {
        RmdSpotlightService::query($db,"UPDATE competition_season C
            SET C.core_prize_rules=JSON_EXTRACT(?,'$.cup_prizes')
            WHERE C.config_id=? AND C.season_id=? AND C.core_prize_rules IS NULL
            AND NOT EXISTS (SELECT 1 FROM spiel M WHERE M.saison_id=C.season_id AND M.pokalname=? AND M.berechnet='1')",
            [$rules,$config,$season,$name]);
    }

    public static function manages(DbConnection $db,int $match): bool {
        return $match > 0 && DatabaseMigrationService::isMigrationApplied($db,'202612100006')
            && (bool)RmdSpotlightService::query($db,"SELECT C.id FROM spiel M JOIN competition_season C
                ON C.season_id=M.saison_id AND C.cup_name=M.pokalname WHERE M.id=? AND C.core_prize_rules IS NOT NULL",[$match]);
    }

    public static function reconcile(WebSoccer $website,DbConnection $db): void {
        if (!DatabaseMigrationService::isMigrationApplied($db,'202612100006')) return;
        $query = static fn($sql,$args=[])=>RmdSpotlightService::query($db,$sql,$args);
        $matches=$query("SELECT M.id,M.saison_id,M.pokalrunde,M.home_verein,M.gast_verein,M.winner_team_id,M.home_tore,M.gast_tore,
            C.id cup_season,C.cup_name,C.core_prize_rules,C.main_field_size
            FROM spiel M JOIN competition_season C ON C.season_id=M.saison_id AND C.cup_name=M.pokalname
            WHERE C.core_prize_rules IS NOT NULL AND M.spieltyp='Pokalspiel' AND M.berechnet='1'
                AND M.national_cup_prizes_settled=0 ORDER BY M.id LIMIT 100");
        if ($matches && !(new CompetitionCenterData($db))->has('konto','finance_idempotency_key')) {
            throw new DomainException('Für Pokalprämien fehlt das Finanzjournal mit Buchungsreferenzen.');
        }
        foreach ($matches as $match) {
            $id=(int)$match['id'];
            $season=(int)$match['saison_id'];
            $reference=(int)$match['cup_season'];
            $rules=json_decode($match['core_prize_rules'],true,16,JSON_THROW_ON_ERROR);
            $round=(string)$match['pokalrunde'];
            $winner=(int)$match['winner_team_id'];
            $home=(int)$match['home_verein'];
            $away=(int)$match['gast_verein'];
            if (!$winner && (int)$match['home_tore']!==(int)$match['gast_tore']) {
                $winner=(int)$match['home_tore']>(int)$match['gast_tore']?$home:$away;
            }
            if (!in_array($winner,[$home,$away],true)) throw new DomainException($match['cup_name'].' · Spiel '.$id.' hat keinen gültigen Sieger.');
            $db->connection->begin_transaction();
            try {
                $state=$query('SELECT national_cup_prizes_settled FROM spiel WHERE id=? FOR UPDATE',[$id])[0];
                if ((int)$state['national_cup_prizes_settled']===1) {
                    $db->connection->commit();
                    continue;
                }
                $booking=static function(int $club,string $key,string $event='') use ($website,$db,$rules,$match,$season,$reference) {
                    if (!empty($rules[$key])) CompetitionPrizeService::credit($website,$db,$club,(int)$rules[$key],
                        'cup_cuproundaward_perround_subject',$match['cup_name'],'national_cup',$reference,$season,$reference.':'.$key.$event,true);
                };
                $isQualifier=in_array($round,NationalCupService::qualificationRoundNamesForMatching(),true);
                if ($isQualifier) {
                    if (isset($rules['main_win'])) {
                        $booking($home,'entry');
                        $booking($away,'entry');
                    }
                    $booking($winner,'qualifying_win');
                } else {
                    $booking($home,'entry');
                    $booking($away,'entry');
                    $level=match ($round) {
                        'Achtelfinale'=>'r16','Viertelfinale'=>'quarter','Halbfinale'=>'semi','Finale'=>'final',
                        default=>self::fieldSize((int)$match['main_field_size'],$round)===32?'r32':'',
                    };
                    if (isset($rules['main_win']) && str_starts_with($round,'Runde ')) {
                        $booking($winner,'main_win',':'.$id);
                    }
                    if ($level!=='') {
                        $booking($home,$level);
                        $booking($away,$level);
                    }
                    if ($round==='Finale') {
                        $booking($winner,'title');
                        $query("UPDATE competition_season SET status='completed' WHERE id=?",[$reference]);
                    }
                }
                $query('UPDATE spiel SET national_cup_prizes_settled=1 WHERE id=?',[$id]);
                $db->connection->commit();
            } catch (Throwable $failure) {
                $db->connection->rollback();
                throw $failure;
            }
        }
    }

    private static function fieldSize(int $main,string $round): int {
        if (!preg_match('/^Runde ([1-9][0-9]*)$/D',$round,$parts)) return 0;
        return $main >> ((int)$parts[1]-1);
    }
}

