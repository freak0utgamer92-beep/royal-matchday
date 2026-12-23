<?php

final class MailboxCampaignService {
    public static function enqueue(DbConnection $db,int $admin,array $input): int {
        $read = static fn(string $key): string => trim(is_string($input[$key] ?? null) ? $input[$key] : '');
        $subject = $read('subject');
        $body = $read('body');
        $target = $read('target');
        $value = $read('target_value');
        $priority = $read('priority');
        if ($admin < 1 || !$subject || mb_strlen($subject)>50 || !$body || mb_strlen($body)>6000
            || !in_array($target,['all','clubless','managed','manager','club','league','country','competition','selection'],true)
            || !in_array($priority,['info','important','critical'],true)) {
            throw new InvalidArgumentException('Bitte Titel, Text, Priorität und Empfänger prüfen.');
        }
        if (in_array($target,['manager','club','league','competition'],true) && !preg_match('/^[1-9][0-9]{0,9}$/D',$value)) {
            throw new InvalidArgumentException('Bitte eine gültige Empfänger-ID angeben.');
        }
        if ($target === 'country' && (!$value || mb_strlen($value)>100)) {
            throw new InvalidArgumentException('Bitte ein Land oder einen Ländercode angeben.');
        }
        if ($target === 'selection') {
            $ids = array_values(array_unique(array_map('trim',explode(',',$value))));
            if (!$ids || count($ids)>20 || array_filter($ids,static fn($id)=>!preg_match('/^[1-9][0-9]{0,9}$/D',$id))) {
                throw new InvalidArgumentException('Bitte höchstens 20 Manager-IDs, durch Komma getrennt, angeben.');
            }
            $value = implode(',',$ids);
        }
        if ($target === 'competition') {
            $show = (int)$value;
            if (!$db->queryRows("SHOW TABLES LIKE 'fmtv_show'") || !$db->queryRows("SELECT id FROM fmtv_show WHERE id=$show AND mode='official'")) {
                throw new InvalidArgumentException('Die offizielle Auslosung ist nicht verfügbar.');
            }
        }
        $ceiling = (int)$db->queryRows('SELECT COALESCE(MAX(id),0) AS n FROM user')[0]['n'];
        $insert = MailboxOperations::statement($db,'INSERT INTO mail_campaign
            (admin_id,subject,body,target,target_value,priority,confirm_read,created_at,recipient_ceiling)
            VALUES (?,?,?,?,?,?,?,?,?)',[$admin,$subject,$body,$target,$value,$priority,(int)!empty($input['confirm_read']),time(),$ceiling]);
        return $insert['id'];
    }

    public static function process(DbConnection $db): void {
        foreach ($db->queryRows('SELECT id FROM mail_campaign WHERE finished=0 ORDER BY id LIMIT 4') as $row) {
            self::batch($db,(int)$row['id']);
        }
        $days = (int)($db->queryRows('SELECT trash_days FROM mail_operation_config WHERE id=1')[0]['trash_days'] ?? 0);
        if ($days > 0) {
            $cutoff = time()-86400*$days;
            // Keep delivery ledgers and season backfill tombstones available for retries.
            $db->executeQuery("DELETE FROM briefe WHERE mail_folder='trash' AND mail_trashed_at>0 AND mail_trashed_at<$cutoff
                AND mail_news_post IS NULL AND NOT EXISTS (SELECT 1 FROM mail_campaign_receipt R WHERE R.message_id=briefe.id)
                AND (nachricht IS NULL OR LOCATE('CFM_BACKFILL:',nachricht)=0) ORDER BY mail_trashed_at LIMIT 200");
        }
    }

    private static function batch(DbConnection $db,int $id): void {
        $db->connection->begin_transaction();
        try {
            $c = $db->queryRows("SELECT * FROM mail_campaign WHERE id=$id FOR UPDATE")[0] ?? [];
            if (!$c || $c['finished']) {
                $db->connection->commit();
                return;
            }
            $cursor = (int)$c['recipient_cursor'];
            $max = (int)$c['recipient_ceiling'];
            $target = self::audienceWhere($db,$c['target'],$c['target_value']);
            $recipients = $db->queryRows("SELECT U.id FROM user U WHERE U.status='1' AND U.id>$cursor AND U.id<=$max $target ORDER BY U.id LIMIT 200");
            $body = MessagesDataService::buildStructuredMessageContent((string)$c['body'],[
                'category'=>'rmdnews','priority'=>$c['priority'],'confirm_read'=>(bool)$c['confirm_read'],
            ]);
            foreach ($recipients as $recipient) {
                $cursor = (int)$recipient['id'];
                $db->queryInsert(['empfaenger_id'=>$cursor,'absender_name'=>'Royal Matchday','datum'=>$c['created_at'],
                    'betreff'=>$c['subject'],'nachricht'=>$body,'typ'=>'eingang','gelesen'=>'0'],'briefe');
                self::insertReceipt($db,$db->getLastInsertedId(),$id,$cursor);
            }
            MailboxOperations::statement($db,'UPDATE mail_campaign SET recipient_cursor=?,finished=? WHERE id=?',[$cursor,(int)(count($recipients)<200),$id]);
            $db->connection->commit();
        } catch (Throwable $error) {
            $db->connection->rollback();
            throw $error;
        }
    }

    public static function audienceWhere(DbConnection $db,string $audience,string $input): string {
        $value = $db->connection->real_escape_string($input);
        $club = "SELECT 1 FROM verein V LEFT JOIN liga L ON L.id=V.liga_id WHERE V.user_id=U.id AND V.status='1' AND V.nationalteam='0'";
        $countryCode = $audience==='country' && $db->queryRows("SHOW COLUMNS FROM liga LIKE 'country_code'")
            ? " OR L.country_code='$value'" : '';
        return match ($audience) {
            'manager' => 'AND U.id='.(int)$value,
            'managed' => "AND EXISTS ($club)",
            'clubless' => "AND NOT EXISTS ($club)",
            'club' => "AND EXISTS ($club AND V.id=".(int)$value.")",
            'league' => "AND EXISTS ($club AND V.liga_id=".(int)$value.")",
            'competition' => "AND EXISTS ($club AND EXISTS (SELECT 1 FROM fmtv_participant F WHERE F.team_id=V.id AND F.show_id=".(int)$value."))",
            'selection' => 'AND U.id IN ('.implode(',',array_map('intval',explode(',',$value))).')',
            'country' => "AND EXISTS ($club AND (L.land='$value'$countryCode))",
            'all' => '',
            default => 'AND 1=0',
        };
    }

    private static function insertReceipt(DbConnection $db,int $message,int $campaign,int $uid): void {
        MailboxOperations::statement($db,'INSERT INTO mail_campaign_receipt (message_id,campaign_id,user_id) VALUES (?,?,?)',[$message,$campaign,$uid]);
    }

    public static function receipt(DbConnection $db,int $id,int $uid): ?array {
        return $db->queryRows("SELECT R.confirmed_at FROM mail_campaign_receipt R JOIN mail_campaign C ON C.id=R.campaign_id
            WHERE R.message_id=$id AND R.user_id=$uid AND C.confirm_read=1")[0]
            ?? $db->queryRows("SELECT confirmed_at FROM mail_news_ack WHERE message_id=$id AND user_id=$uid")[0] ?? null;
    }

    public static function confirm(WebSoccer $ws,DbConnection $db,int $id): void {
        $uid = (int)$ws->getUser()->id;
        if (!MessagesDataService::getMessageById($ws,$db,$id) || !self::receipt($db,$id,$uid)) {
            throw new InvalidArgumentException('Lesebestätigung nicht verfügbar.');
        }
        $at = time();
        foreach (['mail_campaign_receipt','mail_news_ack'] as $table) {
            MailboxOperations::statement($db,"UPDATE $table SET confirmed_at=? WHERE message_id=? AND user_id=? AND confirmed_at=0",[$at,$id,$uid]);
        }
    }
}
