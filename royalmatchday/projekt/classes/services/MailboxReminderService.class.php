<?php

final class MailboxReminderService {
    public static function process(DbConnection $db): void {
        if (!getConfig('messages_enabled')) return;
        $now = (int)getNowAsTimestamp();
        $since = $now - 60*86400;
        $deadline = MailboxActionStatus::deadline($db);
        $letters = $db->queryRows("SELECT L.id,L.empfaenger_id,L.verein_id
            FROM briefe L JOIN user U ON U.id=L.empfaenger_id AND U.status='1'
            LEFT JOIN mail_deadline_reminder R ON R.message_id=L.id
            LEFT JOIN mail_user_preference P ON P.user_id=L.empfaenger_id AND P.category='deadlines'
            WHERE L.typ='eingang' AND L.absender_id IS NULL AND L.mail_folder='active'
            AND L.datum>=$since AND R.message_id IS NULL AND COALESCE(P.enabled,1)=1
            AND LOCATE(' ACTION:1 ',L.nachricht)>0 AND ($deadline) BETWEEN $now AND ".($now+86400)."
            ORDER BY L.datum,L.id LIMIT 100");
        foreach ($letters as $letter) self::notify($db,$letter,$now);
    }

    private static function notify(DbConnection $db,array $letter,int $now): void {
        $db->connection->begin_transaction();
        try {
            $id = (int)$letter['id'];
            $db->executeQuery("INSERT IGNORE INTO mail_deadline_reminder VALUES ($id)");
            if ($db->connection->affected_rows === 1) {
                $uid = (int)$letter['empfaenger_id'];
                $club = (int)($letter['verein_id'] ?? 0);
                $columns = ['user_id'=>$uid,'eventdate'=>$now,'eventtype'=>'mailbox-deadline',
                    'message_key'=>'Eine Entscheidung im Postfach läuft bald ab.',
                    'target_pageid'=>'messages','target_querystr'=>'mid='.$id];
                if ($club > 0) $columns['team_id'] = $club;
                $db->queryInsert($columns,'notification');
            }
            $db->connection->commit();
        } catch (Throwable $error) {
            $db->connection->rollback();
            throw $error;
        }
    }
}
