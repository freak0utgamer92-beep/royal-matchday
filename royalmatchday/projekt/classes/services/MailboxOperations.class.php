<?php

final class MailboxOperations {
    public static function ready(DbConnection $db): bool {
        return DatabaseMigrationService::isMigrationApplied($db,'202611280002');
    }

    public static function draft(DbConnection $db, int $uid): array {
        $row = $db->queryRows("SELECT content,revision FROM mail_draft WHERE user_id=$uid")[0] ?? [];
        return ['fields'=>json_decode($row['content'] ?? 'null',true), 'revision'=>(int)($row['revision'] ?? 0)];
    }

    public static function storeDraft(DbConnection $db,int $uid,array $input): array {
        $revision = max(0,(int)($input['revision'] ?? 0));
        $limits = ['nick'=>50,'subject'=>50,'msgcontent'=>1024,'reply_to'=>10,'reference'=>45];
        $data = [];
        foreach ($limits as $key=>$max) {
            $data[$key] = mb_substr(is_string($input[$key] ?? null) ? $input[$key] : '',0,$max);
        }
        $body = !empty($input['clear']) || !array_filter($data) ? null : json_encode($data,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
        if ($revision === 0) {
            $write = self::statement($db,'INSERT IGNORE INTO mail_draft (user_id,content) VALUES (?,?)',[$uid,$body]);
        } else {
            $write = self::statement($db,'UPDATE mail_draft SET content=?,revision=revision+1 WHERE user_id=? AND revision=?',[$body,$uid,$revision]);
        }
        return ['saved'=>$write['affected'] === 1] + self::draft($db,$uid);
    }

    public static function blocked(DbConnection $db,int $from,int $to): bool {
        return self::ready($db) && (bool)$db->queryRows("SELECT 1 FROM mail_block WHERE (user_id=$from AND blocked_id=$to) OR (user_id=$to AND blocked_id=$from) LIMIT 1");
    }

    public static function blockList(DbConnection $db,int $uid): array {
        return self::ready($db) ? $db->queryRows("SELECT B.blocked_id,U.nick FROM mail_block B JOIN user U ON U.id=B.blocked_id WHERE B.user_id=$uid ORDER BY U.nick LIMIT 200") : [];
    }

    public static function moderate(WebSoccer $ws,DbConnection $db,string $operation,int $id,string $reason): void {
        $uid = (int)$ws->getUser()->id;
        if ($operation === 'unblock') {
            self::statement($db,'DELETE FROM mail_block WHERE user_id=? AND blocked_id=?',[$uid,$id]);
            return;
        }
        $letter = MessagesDataService::getMessageById($ws,$db,$id);
        $sender = (int)($letter['sender_id'] ?? 0);
        if (($letter['brief_typ'] ?? '') !== 'eingang' || $sender < 1 || $sender === $uid) {
            throw new InvalidArgumentException('Die Nachricht steht für diese Aktion nicht zur Verfügung.');
        }
        if ($operation === 'block') {
            self::statement($db,'INSERT IGNORE INTO mail_block (user_id,blocked_id) VALUES (?,?)',[$uid,$sender]);
            return;
        }
        if ($operation !== 'report' || mb_strlen($reason) < 3 || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('Bitte gib einen Grund mit 3 bis 500 Zeichen an.');
        }
        self::statement($db,'INSERT IGNORE INTO mail_report (reporter_id,message_id,sender_id,subject,body,reason,created_at)
            VALUES (?,?,?,?,?,?,?)',[$uid,$id,$sender,$letter['subject'],$letter['content'],$reason,time()]);
    }

    public static function formatPersonal(string $text): string {
        $html = htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $html = preg_replace_callback('/(\*\*|__|\*|\+\+)([^\r\n]+?)\1/u',static function(array $match): string {
            $tag = ['**'=>'strong','__'=>'em','*'=>'em','++'=>'u'][$match[1]];
            return '<'.$tag.'>'.$match[2].'</'.$tag.'>';
        },$html);
        $lines = preg_split('/\R/u',$html);
        $out = '';
        $list = false;
        foreach ($lines as $line) {
            if (str_starts_with($line,'- ')) {
                if (!$list) $out .= '<ul>';
                $out .= '<li>'.substr($line,2).'</li>';
                $list = true;
            } else {
                if ($list) $out .= '</ul>';
                $list = false;
                $out .= $line.'<br>';
            }
        }
        return $out.($list?'</ul>':'');
    }

    public static function statement(DbConnection $db,string $sql,array $args): array {
        $stmt = $db->connection->prepare($sql);
        try {
            $stmt->execute($args);
            return ['affected'=>$stmt->affected_rows,'id'=>(int)$stmt->insert_id];
        } finally {
            $stmt->close();
        }
    }
}
