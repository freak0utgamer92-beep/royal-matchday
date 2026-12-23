<?php

final class MailboxReference {
    private const LABELS = ['player'=>'Spieler','team'=>'Verein','user'=>'Manager','league'=>'Liga','transfer'=>'Transferangebot'];

    public static function resolve(DbConnection $db,string $input,int $sender,int $recipient): ?array {
        if (!preg_match('/^(player|team|user|league|transfer):([1-9][0-9]{0,9})$/D',$input,$parts)) return null;
        $kind = $parts[1];
        $id = (int)$parts[2];
        $row = match ($kind) {
            'player' => $db->queryRows("SELECT CONCAT_WS(' ',P.vorname,P.nachname) AS name,P.picture
                FROM spieler P LEFT JOIN verein V ON V.id=P.verein_id LEFT JOIN liga L ON L.id=V.liga_id
                WHERE P.id=$id AND P.status=1 AND (COALESCE(P.verein_id,0)=0 OR L.visibility_mode='active')")[0] ?? null,
            'team' => $db->queryRows("SELECT V.name,V.bild AS crest FROM verein V JOIN liga L ON L.id=V.liga_id
                WHERE V.id=$id AND V.status=1 AND L.visibility_mode='active'")[0] ?? null,
            'user' => $db->queryRows("SELECT nick AS name FROM user WHERE id=$id AND status='1'")[0] ?? null,
            'league' => $db->queryRows("SELECT name FROM liga WHERE id=$id AND visibility_mode='active'")[0] ?? null,
            'transfer' => $db->queryRows("SELECT 'Transferangebot' AS name FROM transfer_offer T JOIN verein V ON V.id=T.receiver_club_id
                WHERE T.id=$id AND ((T.sender_user_id=$sender AND V.user_id=$recipient)
                    OR (T.sender_user_id=$recipient AND V.user_id=$sender))")[0] ?? null,
        };
        if (!$row) return null;
        return [
            'name'=>$row['name'], 'label'=>self::LABELS[$kind],
            'player_picture'=>basename((string)($row['picture'] ?? '')), 'crest'=>basename((string)($row['crest'] ?? '')),
            'page'=>$kind==='transfer'?'transfer-negotiation':$kind,
            'query'=>($kind==='transfer'?'offer_id=':'id=').$id,
        ];
    }

    public static function get(DbConnection $db,array $letter): ?array {
        if (!MailboxOperations::ready($db) || empty($letter['sender_id'])) return null;
        $id = (int)$letter['message_id'];
        $key = $db->queryRows("SELECT target FROM mail_link WHERE message_id=$id")[0]['target'] ?? '';
        return self::resolve($db,$key,(int)$letter['sender_id'],(int)$letter['recipient_id']);
    }
}
