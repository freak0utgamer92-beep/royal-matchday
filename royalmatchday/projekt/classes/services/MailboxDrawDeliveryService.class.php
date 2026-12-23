<?php

final class MailboxDrawDeliveryService {
    public static function process(DbConnection $db): void {
        if (!MessagesDataService::foldersReady($db) || !getConfig('messages_enabled')) return;
        $draws = $db->queryRows("SELECT F.id FROM fmtv_show F
            JOIN mail_news_delivery C ON C.post_id=0
            LEFT JOIN mail_draw_delivery D ON D.show_id=F.id
              AND D.delivery=IF(F.status='finished','result','preview')
            WHERE F.mode='official' AND D.show_id IS NULL AND (
                F.status IN ('scheduled','live') AND F.scheduled_at>=C.started_at OR
                F.status='finished' AND F.ends_at>=C.started_at)
            AND EXISTS (SELECT 1 FROM fmtv_participant P WHERE P.show_id=F.id)
            AND (".FmtvService::drawParticipantsVisibilitySql('F').")
            AND ".LeagueVisibilityService::nationalCupVisibilitySql($db,'F.competition')."
            ORDER BY F.scheduled_at,F.id LIMIT 12");
        foreach ($draws as $draw) self::deliver($db,(int)$draw['id']);
    }

    private static function deliver(DbConnection $db, int $id): void {
        $db->connection->begin_transaction();
        try {
            $show = $db->queryRows("SELECT * FROM fmtv_show WHERE id=$id AND mode='official' FOR UPDATE")[0] ?? null;
            if (!$show || !in_array($show['status'],['scheduled','live','finished'],true)) {
                $db->connection->commit();
                return;
            }
            $result = $show['status'] === 'finished';
            $phase = $result ? 'result' : 'preview';
            $db->executeQuery("INSERT IGNORE INTO mail_draw_delivery (show_id,delivery) VALUES ($id,'$phase')");
            if (!$db->connection->affected_rows) {
                $db->connection->commit();
                return;
            }
            $clubs = $db->queryRows("SELECT V.id,V.name,V.bild,V.user_id FROM fmtv_participant P
                JOIN verein V ON V.id=P.team_id AND V.user_id>0 JOIN user U ON U.id=V.user_id AND U.status='1'
                WHERE P.show_id=$id ORDER BY V.id");
            $opponents = $result ? self::knownOpponents($db,$show) : [];
            foreach ($clubs as $club) {
                $facts = [
                    ['label'=>'Wettbewerb','value'=>$show['competition']],
                    ['label'=>'Runde','value'=>$show['round_name']],
                    ['label'=>'Auslosungstermin','value'=>date('d.m.Y H:i',(int)$show['scheduled_at']).' Uhr'],
                ];
                $clubId = (int)$club['id'];
                $fixtures = $opponents[$clubId] ?? [];
                MessagesDataService::createManagerInboxMessage($db,(int)$club['user_id'],$clubId,'fmTV',
                    mb_substr($show['competition'].' · '.($result?'Auslosungsergebnis':'Auslosung'),0,50),
                    $result ? 'Die Auslosung ist abgeschlossen. Deine Begegnungen stehen im Spielplan.' : 'Dein Verein nimmt an dieser Auslosung teil.',
                    ['category'=>'cup','facts'=>$facts,'fixtures'=>$fixtures,'fixtures_title'=>'Deine Paarungen',
                        'club_crest'=>basename((string)$club['bild']),'preference'=>$result?'':'fmtv',
                        'actions'=>[['label'=>$result?'Re-Live auf fmTV':'fmTV öffnen','page'=>'home','query'=>'fmtv='.$id,'variant'=>'primary'],
                            ['label'=>'Spielplan öffnen','page'=>'myschedule']]]);
            }
            $db->connection->commit();
        } catch (Throwable $error) {
            $db->connection->rollback();
            throw $error;
        }
    }

    private static function knownOpponents(DbConnection $db, array $show): array {
        $stage = $show['format'] === 'league' ? 'Ligaphase Spieltag ' : $show['round_name'].' (';
        $rows = FmtvService::rows($db,"SELECT M.pokalrunde,M.datum,M.home_verein,M.gast_verein,
            H.name AS home_name,H.bild AS home_crest,A.name AS away_name,A.bild AS away_crest
            FROM spiel M JOIN verein H ON H.id=M.home_verein JOIN verein A ON A.id=M.gast_verein
            WHERE M.saison_id=? AND M.pokalname=? AND (M.pokalrunde=? OR LEFT(M.pokalrunde,CHAR_LENGTH(?))=?)
            ORDER BY M.datum,M.id",[(int)$show['season_id'],$show['competition'],$show['round_name'],$stage,$stage]);
        $out = [];
        foreach ($rows as $row) {
            $fields = ['round'=>$row['pokalrunde'],'date'=>date('d.m.Y',(int)$row['datum']),'time'=>date('H:i',(int)$row['datum'])];
            $out[(int)$row['home_verein']][] = $fields+['venue'=>'home','opponent'=>$row['away_name'],'crest'=>basename((string)$row['away_crest'])];
            $out[(int)$row['gast_verein']][] = $fields+['venue'=>'away','opponent'=>$row['home_name'],'crest'=>basename((string)$row['home_crest'])];
        }
        return $out;
    }
}
