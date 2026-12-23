<?php
require_once __DIR__.'/RmdTeamCenter.class.php';

final class RmdImportReviews {
    public const REWARD = 150000;
    public const MINIMUM_SQUAD = 11;

    public static function ready(DbConnection $db): bool {
        return (bool)RmdSpotlightService::query($db,"SHOW TABLES LIKE 'rmd_import_review'");
    }

    public static function qualityIssues(DbConnection $db,int $club,bool $lock = false): array {
        $clause = $lock ? ' FOR SHARE' : '';
        $query = static fn($sql,$args) => RmdSpotlightService::query($db,$sql,$args);
        $team = $query("SELECT V.name,V.bild,V.transfermarkt_verein_id,V.status,V.is_reserve,V.nationalteam,L.id AS league
            FROM verein V LEFT JOIN liga L ON L.id=V.liga_id WHERE V.id=?".$clause,[$club])[0] ?? null;
        if (!$team || $team['status']!=='1' || $team['is_reserve'] || $team['nationalteam']==='1')
            return ['Der Importverein muss ein aktiver Profiverein sein.'];
        $issues = [];
        if (!trim((string)$team['name']) || !$team['league']) $issues[] = 'Vereinsname oder Liga fehlt.';
        if (!trim((string)$team['bild'])) $issues[] = 'Das Vereinswappen fehlt.';
        $external = trim((string)$team['transfermarkt_verein_id']);
        if ($external!=='' && $query('SELECT id FROM verein WHERE transfermarkt_verein_id=? AND id<>? LIMIT 1',[$external,$club]))
            $issues[] = 'Die Transfermarkt-Vereins-ID ist mehrfach vergeben.';
        $players = $query("SELECT id,vorname,nachname,kunstname,position,position_main,transfermarkt_player_id FROM spieler
            WHERE verein_id=? AND status='1' ORDER BY id".$clause,[$club]);
        if (count($players)<self::MINIMUM_SQUAD) $issues[] = 'Der Kader enthält weniger als '.self::MINIMUM_SQUAD.' aktive Spieler.';
        $keeper = false;
        $invalid = [];
        foreach ($players as $player) {
            $keeper = $keeper || $player['position']==='Torwart' || $player['position_main']==='T';
            $name = trim($player['vorname'].' '.$player['nachname'].' '.$player['kunstname']);
            if ($name==='' || (!$player['position'] && !$player['position_main'])) $invalid[]=$player['id'];
        }
        if (!$keeper) $issues[] = 'Der Kader enthält keinen aktiven Torwart.';
        if ($invalid) $issues[] = 'Spieler ohne Namen oder Position: '.implode(', ',array_slice($invalid,0,15)).'.';
        if ($query("SELECT P.id FROM spieler P JOIN spieler D ON D.transfermarkt_player_id=P.transfermarkt_player_id
            AND D.id<>P.id AND D.status='1' WHERE P.verein_id=? AND P.status='1' AND P.transfermarkt_player_id>0 LIMIT 1",[$club]))
            $issues[] = 'Mindestens eine Transfermarkt-Spieler-ID ist mehrfach vergeben.';
        return $issues;
    }

    public static function attach(DbConnection $db, int $taskId, array $assignment, int $clubId, int $rewardClub): void {
        if ($assignment['team_role']!=='import_helper') throw new DomainException('Vereinsimporte brauchen eine Import-Helfer-Zuweisung.');
        $query = static fn($sql,$args) => RmdSpotlightService::query($db,$sql,$args);
        $season = $query("SELECT S.id FROM verein V JOIN liga L ON L.id=V.liga_id AND L.is_reserve=0
            JOIN saison S ON S.liga_id=L.id AND S.beendet='0' JOIN season_cycle G ON G.id=S.season_cycle_id AND G.status='active'
            WHERE V.id=? AND V.status='1' AND V.is_reserve=0 AND V.nationalteam='0'
            AND (?=0 OR L.id=?) AND (?='' OR L.land=?) ORDER BY S.id DESC LIMIT 1",
            [$clubId,(int)$assignment['league_id'],(int)$assignment['league_id'],$assignment['country'],$assignment['country']])[0] ?? null;
        if (!$season) throw new DomainException('Für den Importverein fehlt eine aktive Saison innerhalb der zugewiesenen Zuständigkeit.');
        if ($rewardClub && !self::ownedClub($db,$rewardClub,(int)$assignment['user_id']))
            throw new DomainException('Der Prämienverein muss dem zugewiesenen Import-Helfer gehören.');
        if ($query('SELECT task_id FROM rmd_import_review WHERE club_id=? AND season_id=?',[$clubId,(int)$season['id']])) {
            throw new DomainException('Für den Verein ist in dieser Saison bereits ein Importauftrag vorhanden.');
        }
        $query('INSERT INTO rmd_import_review (task_id,club_id,season_id,reward_club_id) VALUES (?,?,?,?)',
            [$taskId,$clubId,(int)$season['id'],$rewardClub]);
    }

    public static function submit(DbConnection $db,int $taskId,int $userId,string $report): void {
        if (!self::ready($db) || mb_strlen(trim($report))<10 || mb_strlen($report)>3000)
            throw new DomainException('Bitte den ausgeführten Import in 10 bis 3.000 Zeichen beschreiben.');
        $now = time();
        $changed = 0;
        RmdSpotlightService::query($db,"UPDATE rmd_import_review R JOIN rmd_team_task T ON T.id=R.task_id
            JOIN rmd_team_assignment A ON A.id=T.assignment_id JOIN user U ON U.id=A.user_id AND U.status='1'
            SET R.status='submitted',R.report=?,R.submitted_at=?
            WHERE T.id=? AND A.user_id=? AND A.team_role='import_helper' AND T.completed_at=0 AND A.revoked_at=0
            AND A.starts_at<=? AND (A.ends_at=0 OR A.ends_at>?) AND R.status IN ('assigned','returned')",
            [trim($report),$now,$taskId,$userId,$now,$now],$changed);
        if ($changed!==1) throw new DomainException('Dieser Importauftrag kann von deinem Konto nicht eingereicht werden.');
    }

    public static function review(WebSoccer $website,DbConnection $db,int $taskId,int $adminId,bool $approve,string $feedback,int $amount): void {
        if (mb_strlen($feedback)>2000 || (!$approve && trim($feedback)==='')) throw new DomainException('Bitte die Rückgabe begründen.');
        if ($amount<1 || $amount>10000000) throw new DomainException('Bitte eine Prämie zwischen 1 und 10.000.000 eingeben.');
        RmdCommunityAwards::transaction($db,static function() use ($website,$db,$taskId,$adminId,$approve,$feedback,$amount) {
            $query = static fn($sql,$args) => RmdSpotlightService::query($db,$sql,$args);
            $row = $query("SELECT R.*,A.user_id FROM rmd_import_review R JOIN rmd_team_task T ON T.id=R.task_id
                JOIN rmd_team_assignment A ON A.id=T.assignment_id WHERE R.task_id=? AND R.status='submitted' FOR UPDATE",[$taskId])[0] ?? null;
            if (!$row) throw new DomainException('Der Import wurde bereits bearbeitet oder ist nicht zur Prüfung eingereicht.');
            $now = time();
            $paid = 0;
            if ($approve) {
                $issues = self::qualityIssues($db,(int)$row['club_id'],true);
                if ($issues) throw new DomainException(implode(' ',$issues));
                if (self::ownedClub($db,(int)$row['reward_club_id'],(int)$row['user_id'])) {
                    self::book($website,$db,$row,(int)$row['reward_club_id'],$amount);
                    $paid = $now;
                }
                $query('UPDATE rmd_team_task SET completed_at=? WHERE id=?',[$now,$taskId]);
            }
            $query('UPDATE rmd_import_review SET status=?,feedback=?,reviewer_id=?,reviewed_at=?,reward_amount=?,paid_at=? WHERE task_id=?',
                [$approve?'approved':'returned',trim($feedback),$adminId,$now,$approve?$amount:0,$paid,$taskId]);
            $text = $paid ? self::paidMessage($amount) : 'Dein Vereinsimport wurde freigegeben. Die Prämie bleibt offen, bis ein eigener Prämienverein zugeordnet ist.';
            RmdOfficialNotice::send($db,(int)$row['user_id'],'both',$approve?'Vereinsimport freigegeben':'Vereinsimport zurückgegeben',
                $approve ? $text : trim($feedback),'team-center');
        });
    }

    public static function payPending(WebSoccer $website, DbConnection $db, int $taskId,int $club): void {
        RmdCommunityAwards::transaction($db,static function() use ($website,$db,$taskId,$club) {
            $row = RmdSpotlightService::query($db,"SELECT R.*,A.user_id
                FROM rmd_import_review R JOIN rmd_team_task T ON T.id=R.task_id
                JOIN rmd_team_assignment A ON A.id=T.assignment_id
                WHERE R.task_id=? AND R.status='approved' AND R.paid_at=0 AND R.reward_amount>0 FOR UPDATE",[$taskId])[0] ?? null;
            if (!$row || !self::ownedClub($db,$club,(int)$row['user_id']))
                throw new DomainException('Es ist keine offene Prämie vorhanden oder der Verein gehört dem Helfer nicht.');
            $amount = (int)$row['reward_amount'];
            self::book($website,$db,$row,$club,$amount);
            RmdSpotlightService::query($db,'UPDATE rmd_import_review SET reward_club_id=?,paid_at=? WHERE task_id=?',[$club,time(),$taskId]);
            RmdOfficialNotice::send($db,(int)$row['user_id'],'both','Importprämie ausgezahlt',self::paidMessage($amount),'team-center');
        });
    }

    private static function ownedClub(DbConnection $db,int $club,int $user): bool {
        return $club>0 && (bool)RmdSpotlightService::query($db,"SELECT id FROM verein
            WHERE id=? AND user_id=? AND status='1' AND is_reserve=0 AND nationalteam='0' FOR UPDATE",[$club,$user]);
    }

    private static function book(WebSoccer $website, DbConnection $db,array $row,int $club,int $amount): void {
        if (!BankAccountDataService::bookCredit($website,$db,$club,$amount,'Belohnung für Vereinsimport','Royal Matchday',[
            'source_system'=>'rmd_import','reference_type'=>'rmd_import_review','reference_id'=>(int)$row['task_id'],
            'season_id'=>(int)$row['season_id'],'idempotency_key'=>'rmd-import-'.$row['task_id'],'force'=>true,
        ],true)) throw new RuntimeException('Die Importprämie konnte nicht gebucht werden.');
    }

    private static function paidMessage(int $amount): string {
        return 'Die Prämie von '.number_format($amount,0,',','.').' '.getConfig('game_currency','€').' wurde deinem Prämienverein gutgeschrieben.';
    }
}
