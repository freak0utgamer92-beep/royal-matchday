<?php

require_once __DIR__.'/RmdSpotlightService.class.php';
require_once __DIR__.'/RmdHybridAwards.class.php';
require_once __DIR__.'/RmdRatedLeagueVoting.class.php';

final class RmdCommunityAwards {
    public const CATEGORIES = [
        'coach_month' => 'Trainer des Monats', 'coach_season' => 'Trainer der Saison',
        'transfer_month' => 'Transfer des Monats', 'transfer_season' => 'Transfer der Saison',
    ] + RmdRatedLeagueVoting::CATEGORIES;

    public static function query(DbConnection $db, string $sql, array $params = []): array {
        return RmdSpotlightService::query($db, $sql, $params);
    }

    public static function ready(DbConnection $db): bool {
        return count(self::query($db, "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
            AND TABLE_NAME IN ('rmd_award_ballot','rmd_award_candidate','rmd_award_vote')")) === 3;
    }

    public static function transaction(DbConnection $db, callable $work): void {
        if (!$db->connection->begin_transaction()) throw new RuntimeException('Transaktion konnte nicht gestartet werden.');
        try {
            $work();
            if (!$db->connection->commit()) throw new RuntimeException('Änderung konnte nicht gespeichert werden.');
        } catch (Throwable $e) {
            $db->connection->rollback();
            throw $e;
        }
    }

    public static function ballot(DbConnection $db, int $id, bool $lock = false): ?array {
        return self::query($db, 'SELECT * FROM rmd_award_ballot WHERE id=?'.($lock ? ' FOR UPDATE' : ''), [$id])[0] ?? null;
    }

    public static function eligible(DbConnection $db, array $ballot, int $userId, bool $lock = false): bool {
        if ($userId < 1) return false;
        [$where,$params] = self::voterScope($ballot);
        $ban = self::managerBanClause($db,$lock);
        return (bool)self::query($db, "SELECT V.id FROM verein V JOIN user U ON U.id=V.user_id
            JOIN liga L ON L.id=V.liga_id WHERE U.id=? AND $where $ban LIMIT 1".($lock ? ' FOR SHARE' : ''),
            array_merge([$userId],$params,$ban === '' ? [] : [time()]));
    }

    public static function managerBanClause(DbConnection $db, bool $lock = false): string {
        $exists = self::query($db, "SELECT TABLE_NAME FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sport_court_manager_ban'");
        return $exists ? ' AND NOT EXISTS (SELECT 1 FROM sport_court_manager_ban B
            WHERE B.user_id=U.id AND B.active=1 AND (B.until_ts=0 OR B.until_ts>=?)'.($lock ? ' FOR SHARE' : '').')' : '';
    }

    public static function voterScope(array $ballot): array {
        $where = "U.status='1' AND V.status='1' AND V.nationalteam='0' AND V.is_reserve=0";
        $params = [];
        if ($ballot['audience'] === 'league') {
            $where .= ' AND V.liga_id=?';
            $params[] = (int)$ballot['league_id'];
        } elseif ($ballot['audience'] === 'country') {
            $where .= ' AND L.land=?';
            $params[] = $ballot['country'];
        } elseif ($ballot['audience'] !== 'all') {
            return ['1=0',[]];
        }
        return [$where,$params];
    }

    public static function ownCandidate(array $candidate, int $userId): bool {
        return $userId > 0 && in_array($userId, [(int)$candidate['owner_id'], (int)$candidate['other_owner_id']], true);
    }

    public static function displayName(array $ballot,array $candidate): string {
        if (str_starts_with($ballot['category'],'coach_') && trim($candidate['details_snapshot']) !== '') {
            return $candidate['name_snapshot'].' ('.$candidate['details_snapshot'].')';
        }
        return $candidate['name_snapshot'];
    }

    public const RANK_FIELDS = ['candidate_id'=>5,'rank_two'=>3,'rank_three'=>1];

    public static function rankedChoices(array $input): array {
        $choices = [];
        $gap = false;
        foreach (array_keys(self::RANK_FIELDS) as $field) {
            $value = $input[$field] ?? '';
            if ($value === '') {
                $gap = true;
                continue;
            }
            $id = filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);
            if ($gap || $id === false || in_array($id,$choices,true)) {
                throw new DomainException('Bitte unterschiedliche Nominierte in lückenloser Reihenfolge auswählen.');
            }
            $choices[] = $id;
        }
        if (!$choices) throw new DomainException('Bitte mindestens eine Nominierung auswählen.');
        return $choices;
    }

    public static function validateChoices(array $choices,array $candidates,array $ballot,int $userId,?array $hybrid): void {
        if (!$choices || count($choices) > count(self::RANK_FIELDS) || count($choices) !== count(array_unique($choices))) {
            throw new DomainException('Bitte pro Platz eine andere Nominierung wählen.');
        }
        foreach ($choices as $choice) {
            if (!isset($candidates[$choice])) throw new DomainException('Diese Nominierung gehört nicht zur Abstimmung.');
            $reason = RmdHybridAwards::conflictReason($ballot,$candidates[$choice],$userId,$hybrid);
            if ($reason !== '') throw new DomainException($reason.'. Diese Stimme ist gesperrt.');
        }
        if (!empty($hybrid['rules']['ranked'])) {
            $available = array_filter($candidates,static fn($candidate) => !RmdHybridAwards::conflict($ballot,$candidate,$userId,$hybrid));
            if (count($choices) !== min(count(self::RANK_FIELDS),count($available))) {
                throw new DomainException('Bitte alle verfügbaren Plätze ausfüllen.');
            }
        }
    }

    public static function vote(DbConnection $db, int $ballotId, int $candidateId, int $userId,array $additional=[]): void {
        self::transaction($db, static function () use ($db, $ballotId, $candidateId, $userId,$additional) {
            $ballot = self::ballot($db, $ballotId, true);
            $now = time();
            if (!$ballot || !$ballot['released'] || $now < $ballot['starts_at'] || $now >= $ballot['ends_at']) {
                throw new DomainException('Diese Abstimmung ist nicht geöffnet.');
            }
            $hybrid = RmdHybridAwards::snapshot($db,$ballotId);
            if (!self::eligible($db,$ballot,$userId,true) || ($hybrid && (!(int)$hybrid['manager_weight'] || !RmdHybridAwards::listsUser($db,$hybrid,$userId)))) {
                throw new DomainException('Du bist für diese Abstimmung nicht stimmberechtigt.');
            }
            $ranked=!empty($hybrid['rules']['ranked']);
            if ($additional && !$ranked) throw new DomainException('Diese Abstimmung erlaubt nur eine Platzierung.');
            $choices=[$candidateId,...$additional];
            $candidates = self::query($db,'SELECT id,owner_id,other_owner_id FROM rmd_award_candidate WHERE ballot_id=?',[$ballotId]);
            self::validateChoices($choices,array_column($candidates,null,'id'),$ballot,$userId,$hybrid);
            $previous = self::query($db, 'SELECT candidate_id FROM rmd_award_vote WHERE ballot_id=? AND user_id=?', [$ballotId, $userId])[0] ?? null;
            if ($previous && !$ballot['allow_change']) throw new DomainException('Du hast für diesen Award bereits abgestimmt.');
            $now = time();
            if ($now >= $ballot['ends_at']) throw new DomainException('Diese Abstimmung ist bereits beendet.');
            if ($previous) {
                self::query($db, 'UPDATE rmd_award_vote SET candidate_id=?, voted_at=? WHERE ballot_id=? AND user_id=?', [$candidateId, $now, $ballotId, $userId]);
            } else {
                self::query($db, 'INSERT INTO rmd_award_vote VALUES (?,?,?,?)', [$ballotId, $userId, $candidateId, $now]);
            }
            if ($ranked) {
                $ranks=json_encode($choices,JSON_THROW_ON_ERROR);
                self::query($db,'INSERT INTO rmd_award_ranked_vote VALUES (?,?,?) ON DUPLICATE KEY UPDATE ranks=?',
                    [$ballotId,$userId,$ranks,$ranks]);
            }
            if ($hybrid) self::query($db,'INSERT INTO rmd_award_vote_history (ballot_id,user_id,candidate_id,voted_at) VALUES (?,?,?,?)',
                [$ballotId,$userId,$candidateId,$now]);
            if (!$previous) RmdAwardDelivery::acknowledgeVote($db,$ballotId,$userId,$ballot['title']);
        });
    }

    public static function candidates(DbConnection $db, array $ballot, int $now): array {
        $id = (int)$ballot['id'];
        if (!$ballot['released'] || $now < $ballot['ends_at'] || $now < $ballot['publish_at']
            || !RmdAwardGala::revealed($db,$ballot,$now) || RmdHybridAwards::snapshot($db,$id)) {
            return self::query($db, 'SELECT * FROM rmd_award_candidate WHERE ballot_id=? ORDER BY id', [$id]);
        }
        return self::candidateTotals($db,$id);
    }

    public static function candidateTotals(DbConnection $db,int $id): array {
        return self::query($db, 'SELECT C.*, COALESCE(V.total,0) AS votes
            FROM rmd_award_candidate C LEFT JOIN (
                SELECT candidate_id, COUNT(*) total FROM rmd_award_vote WHERE ballot_id=? GROUP BY candidate_id
            ) V ON V.candidate_id=C.id WHERE C.ballot_id=? ORDER BY votes DESC, C.id', [$id, $id]);
    }

    public static function nominee(DbConnection $db, array $ballot, int $subjectId, int $clubId): ?array {
        if (RmdRatedLeagueVoting::owns($db,$ballot)) return null;
        if (str_starts_with($ballot['category'], 'coach_')) {
            return self::query($db, "SELECT U.nick AS name, V.name AS details, V.bild AS logo, U.id AS owner, 0 AS other_owner,
                V.id AS club_id,V.liga_id AS league_id
                FROM user U JOIN verein V ON V.user_id=U.id JOIN liga L ON L.id=V.liga_id
                WHERE U.id=? AND V.id=? AND U.status='1' AND V.status='1' AND V.nationalteam='0' AND V.is_reserve=0
                AND (?=0 OR V.liga_id=?) AND (?='' OR L.land=?)", [
                $subjectId, $clubId, (int)$ballot['league_id'], (int)$ballot['league_id'], $ballot['country'], $ballot['country'],
            ])[0] ?? null;
        }
        if (!str_starts_with($ballot['category'],'transfer_')) {
            return self::query($db,"SELECT V.name AS name,'' AS details,V.bild AS logo,
                COALESCE(V.user_id,0) AS owner,0 AS other_owner,V.id AS club_id,V.liga_id AS league_id
                FROM verein V JOIN liga L ON L.id=V.liga_id WHERE V.id=? AND V.status='1'
                AND V.nationalteam='0' AND V.is_reserve=0 AND (?=0 OR V.liga_id=?) AND (?='' OR L.land=?)",
                [$subjectId,(int)$ballot['league_id'],(int)$ballot['league_id'],$ballot['country'],$ballot['country']])[0] ?? null;
        }
        return self::query($db, "SELECT CONCAT_WS(' ', P.vorname, P.nachname) AS name,
            CONCAT_WS(' → ', S.name, B.name) AS details, T.directtransfer_amount AS amount, B.bild AS logo,
            COALESCE(T.seller_user_id,0) AS owner, COALESCE(T.buyer_user_id,0) AS other_owner,B.id AS club_id,B.liga_id AS league_id
            FROM transfer T JOIN spieler P ON P.id=T.spieler_id
            JOIN verein S ON S.id=T.seller_club_id JOIN verein B ON B.id=T.buyer_club_id
            JOIN liga SL ON SL.id=S.liga_id JOIN liga BL ON BL.id=B.liga_id
            WHERE T.id=? AND T.directtransfer_amount>0".self::transferNotReversed($db)."
            AND (?=0 OR ? IN (S.liga_id,B.liga_id)) AND (?='' OR ? IN (SL.land,BL.land))", [
            $subjectId, (int)$ballot['league_id'], (int)$ballot['league_id'], $ballot['country'], $ballot['country'],
        ])[0] ?? null;
    }

    private static function transferNotReversed(DbConnection $db): string {
        return self::query($db,"SHOW COLUMNS FROM transfer LIKE 'reversed_at'") ?
            ' AND COALESCE(T.reversed_at,0)=0' : '';
    }

    public static function storeNominee(DbConnection $db,int $ballotId,int $subject,array $candidate,string $reason): void {
        $details = $candidate['details'];
        if (isset($candidate['amount'])) $details .= ' · '.number_format($candidate['amount'],0,',','.').' '.getConfig('game_currency','€');
        self::query($db,'INSERT INTO rmd_award_candidate
            (ballot_id,subject_id,name_snapshot,details_snapshot,club_logo,owner_id,other_owner_id,reason)
            VALUES (?,?,?,?,?,?,?,?)',[$ballotId,$subject,$candidate['name'],$details,$candidate['logo']??'',
                (int)$candidate['owner'],(int)$candidate['other_owner'],$reason]);
        $id = (int)$db->connection->insert_id;
        if (self::query($db,"SHOW TABLES LIKE 'rmd_award_nominee_club'")) {
            self::query($db,'INSERT INTO rmd_award_nominee_club (candidate_id,club_id,league_id) VALUES (?,?,?)',
                [$id,(int)$candidate['club_id'],(int)$candidate['league_id']]);
        }
    }

    public static function nomineeSuggestions(DbConnection $db,array $ballot,int $from,int $until,int $limit,array $existing=[]): array {
        $league = (int)$ballot['league_id'];
        $country = $ballot['country'];
        $coach = str_starts_with($ballot['category'],'coach_');
        if ($coach) {
            $rows = self::query($db, "SELECT E.manager_id AS subject_id,E.club_id,E.liga_id,COUNT(*) AS played,
                SUM(CASE WHEN E.scored>E.conceded THEN 3 WHEN E.scored=E.conceded THEN 1 ELSE 0 END) AS points
                FROM (
                    SELECT M.saison_id,M.liga_id,M.home_user_id manager_id,M.home_verein club_id,
                        M.home_tore scored,M.gast_tore conceded
                    FROM spiel M WHERE M.spieltyp='Ligaspiel' AND M.berechnet='1' AND M.datum>=? AND M.datum<?
                    UNION ALL
                    SELECT M.saison_id,M.liga_id,M.gast_user_id,M.gast_verein,M.gast_tore,M.home_tore
                    FROM spiel M WHERE M.spieltyp='Ligaspiel' AND M.berechnet='1' AND M.datum>=? AND M.datum<?
                ) E JOIN saison S ON S.id=E.saison_id JOIN liga L ON L.id=E.liga_id
                WHERE S.season_cycle_id=? AND L.is_reserve=0 AND E.manager_id>0
                AND E.scored IS NOT NULL AND E.conceded IS NOT NULL
                AND (?=0 OR E.liga_id=?) AND (?='' OR L.land=?)
                GROUP BY E.manager_id,E.club_id,E.liga_id ORDER BY points DESC,played DESC,E.manager_id,E.club_id,E.liga_id LIMIT 100",
                [$from,$until,$from,$until,(int)$ballot['season_id'],$league,$league,$country,$country]);
        } elseif (str_starts_with($ballot['category'],'transfer_')) {
            $rows = self::query($db, "SELECT T.id AS subject_id FROM transfer T
                JOIN verein S ON S.id=T.seller_club_id JOIN verein B ON B.id=T.buyer_club_id
                JOIN liga SL ON SL.id=S.liga_id JOIN liga BL ON BL.id=B.liga_id
                WHERE T.datum>=? AND T.datum<? AND T.directtransfer_amount>0
                AND (?=0 OR ? IN (S.liga_id,B.liga_id))
                AND (?='' OR ? IN (SL.land,BL.land))".self::transferNotReversed($db)."
                ORDER BY T.directtransfer_amount DESC,T.id LIMIT 100",
                [$from,$until,$league,$league,$country,$country]);
        } else {
            return [];
        }
        $suggestions = [];
        foreach ($rows as $row) {
            if (count($existing) >= $limit) break;
            $subject = (int)$row['subject_id'];
            if (isset($existing[$subject])) continue;
            $candidate = $coach ? (self::query($db,"SELECT U.nick AS name,V.name AS details,V.bild AS logo,
                    U.id AS owner,0 AS other_owner,V.id AS club_id,? AS league_id FROM user U JOIN verein V ON V.id=?
                    WHERE U.id=? AND U.status='1'",[(int)$row['liga_id'],(int)$row['club_id'],$subject])[0] ?? null)
                : self::nominee($db,$ballot,$subject,0);
            if (!$candidate) continue;
            $reason = $coach ? $row['points'].' Punkte in '.$row['played'].' Ligaspielen'
                : 'Transferbetrag '.number_format($candidate['amount'],0,',','.').' '.getConfig('game_currency','€');
            $suggestions[] = ['subject'=>$subject,'candidate'=>$candidate,'reason'=>$reason];
            $existing[$subject] = true;
        }
        return $suggestions;
    }

    public static function suggestNominees(DbConnection $db,array $ballot,int $from,int $until,int $limit): int {
        $id = (int)$ballot['id'];
        $existing = array_flip(array_column(self::query($db,'SELECT subject_id FROM rmd_award_candidate WHERE ballot_id=?',[$id]),'subject_id'));
        $suggestions = self::nomineeSuggestions($db,$ballot,$from,$until,$limit,$existing);
        foreach ($suggestions as $suggestion) self::storeNominee($db,$id,$suggestion['subject'],$suggestion['candidate'],$suggestion['reason']);
        return count($suggestions);
    }
}
