<?php

final class MailboxActionStatus {
    private static ?WeakMap $predicates = null;

    private static function payloadSql(): string {
        $encoded = "CONVERT(FROM_BASE64(SUBSTRING_INDEX(SUBSTRING_INDEX(L.nachricht,'<!-- CFM_MESSAGE:',-1),' -->',1)) USING utf8mb4)";
        return "IF(JSON_VALID($encoded),$encoded,'{}')";
    }

    public static function deadline(DbConnection $db): string {
        $json = self::payloadSql();
        $end = "COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT($json,'$.transfer_offer.deadline_at')) AS UNSIGNED),
            (SELECT MIN(S.deadline) FROM JSON_TABLE($json,'$.sponsor_offers[*]' COLUMNS (deadline BIGINT PATH '$.deadline' NULL ON ERROR)) AS S
              WHERE S.deadline>UNIX_TIMESTAMP()),
            (SELECT MIN(S.deadline) FROM JSON_TABLE($json,'$.stadium_offers[*]' COLUMNS (deadline BIGINT PATH '$.deadline' NULL ON ERROR)) AS S
              WHERE S.deadline>UNIX_TIMESTAMP()))";
        return "COALESCE(IF(($end)>UNIX_TIMESTAMP() AND (".self::predicate($db)."),($end),NULL),2147483647)";
    }

    /** Evaluated only for the signed-in manager's already scoped inbox rows. */
    public static function predicate(DbConnection $db): string {
        self::$predicates ??= new WeakMap();
        if (isset(self::$predicates[$db])) return self::$predicates[$db];

        $json = self::payloadSql();
        $transfer = "CAST(JSON_UNQUOTE(JSON_EXTRACT($json,'$.transfer_offer.id')) AS UNSIGNED)";
        $checks = [];
        if ($db->queryRows("SHOW COLUMNS FROM transfer_offer LIKE 'club_status'") &&
            $db->queryRows("SHOW COLUMNS FROM transfer_offer LIKE 'expires_at'")) {
            $checks[] = "(COALESCE($transfer,0)=0 OR EXISTS (SELECT 1 FROM transfer_offer T
                WHERE T.id=$transfer AND (T.receiver_club_id=L.verein_id OR T.sender_user_id=L.empfaenger_id)
                AND COALESCE(T.rejected_date,0)=0 AND COALESCE(T.club_status,'') NOT IN ('accepted','rejected','expired','withdrawn','draft')
                AND (COALESCE(T.expires_at,0)=0 OR T.expires_at>UNIX_TIMESTAMP())))";
        }
        if ($db->queryRows("SHOW TABLES LIKE 'club_sponsor_offer'")) {
            $checks[] = "(COALESCE(JSON_LENGTH(JSON_EXTRACT($json,'$.sponsor_offers')),0)=0 OR EXISTS (
                SELECT 1 FROM JSON_TABLE($json,'$.sponsor_offers[*]' COLUMNS (offer_id INT PATH '$.id' NULL ON ERROR)) AS F
                JOIN club_sponsor_offer S ON S.id=F.offer_id AND S.club_id=L.verein_id
                WHERE S.status IN ('open','negotiating') AND S.expires_at>UNIX_TIMESTAMP()))";
        }
        if ($db->queryRows("SHOW TABLES LIKE 'stadium_sponsor_offer'")) {
            $checks[] = "(COALESCE(JSON_LENGTH(JSON_EXTRACT($json,'$.stadium_offers')),0)=0 OR EXISTS (
                SELECT 1 FROM JSON_TABLE($json,'$.stadium_offers[*]' COLUMNS (offer_id INT PATH '$.id' NULL ON ERROR)) AS F
                JOIN stadium_sponsor_offer S ON S.id=F.offer_id AND S.team_id=L.verein_id
                WHERE S.expires_at>UNIX_TIMESTAMP()))";
        }
        if ($db->queryRows("SHOW TABLES LIKE 'player_talk_message'") && $db->queryRows("SHOW TABLES LIKE 'player_talk'")) {
            $checks[] = "(NOT EXISTS (SELECT 1 FROM player_talk_message M WHERE M.message_id=L.id)
                OR EXISTS (SELECT 1 FROM player_talk_message M JOIN player_talk T ON T.id=M.talk_id
                    WHERE M.message_id=L.id AND T.status='open'))";
        }
        return self::$predicates[$db] = ($checks ? implode(' AND ',$checks) : '1=1');
    }
}
