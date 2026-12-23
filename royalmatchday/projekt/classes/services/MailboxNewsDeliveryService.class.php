<?php

final class MailboxNewsDeliveryService {

    public static function options(DbConnection $db,int $post): array {
        if (!MailboxOperations::ready($db) || !$post) return [];
        return json_decode($db->queryRows("SELECT options FROM mail_news_options WHERE post_id=$post")[0]['options'] ?? '{}',true) ?: [];
    }

    public static function saveOptions(DbConnection $db,int $post,array $input): void {
        if (!isset($input['mail_audience']) || !MailboxOperations::ready($db)) return;
        $target = is_string($input['mail_audience']) ? $input['mail_audience'] : '';
        $value = trim(is_string($input['mail_target'] ?? null) ? $input['mail_target'] : '');
        $priority = is_string($input['mail_priority'] ?? null) ? $input['mail_priority'] : '';
        if (!in_array($target,['all','managed','clubless','league','country'],true)
            || !in_array($priority,['info','important','critical'],true)
            || ($target==='league' && !preg_match('/^[1-9][0-9]{0,9}$/D',$value))
            || ($target==='country' && (!$value || mb_strlen($value)>100))) {
            throw new InvalidArgumentException('Bitte überprüfe Zielgruppe oder Priorität der Zustellung.');
        }
        $options = ['target'=>$target,'value'=>$value,'priority'=>$priority,'bell'=>!empty($input['mail_bell']),
            'pin'=>!empty($input['mail_pin']),'ack'=>!empty($input['mail_ack'])];
        $json=json_encode($options,JSON_THROW_ON_ERROR);
        MailboxOperations::statement($db,'INSERT INTO mail_news_options (post_id,options) VALUES (?,?)
            ON DUPLICATE KEY UPDATE options=?',[$post,$json,$json]);
    }

    public static function deliver(DbConnection $db, PublicWebsiteService $site): void {
        if (!$site->tableExists('mail_news_delivery')) return;

        $extended = MailboxOperations::ready($db);
        $optionColumn = $extended ? ', delivery_options' : '';
        $optionValue = $extended ? ', O.options' : '';
        $optionJoin = $extended ? 'LEFT JOIN mail_news_options O ON O.post_id=P.id' : '';
        $db->executeQuery("INSERT IGNORE INTO mail_news_delivery (post_id, recipient_ceiling$optionColumn)
            SELECT P.id, (SELECT COALESCE(MAX(id),0) FROM user)$optionValue FROM public_site_posts P
            $optionJoin
            LEFT JOIN public_site_post_details D ON D.post_id=P.id
            JOIN mail_news_delivery C ON C.post_id=0
            WHERE P.status='published' AND P.visibility='public' AND COALESCE(D.archived,0)=0
              AND P.publish_at BETWEEN C.started_at AND UNIX_TIMESTAMP()
            ORDER BY P.publish_at,P.id");
        $jobs = $db->queryRows("SELECT post_id FROM mail_news_delivery WHERE post_id>0 AND finished=0 ORDER BY post_id LIMIT 4");
        foreach ($jobs as $job) self::deliverBatch($db,$site,(int) $job['post_id']);
    }

    public static function queueRedispatch(DbConnection $db, int $post): bool {
        if ($post < 1) return false;
        $extended = MailboxOperations::ready($db);
        $optionJoin = $extended ? 'LEFT JOIN mail_news_options O ON O.post_id=P.id' : '';
        $optionUpdate = $extended ? ',D.delivery_options=O.options' : '';
        $db->executeQuery("UPDATE mail_news_delivery D JOIN public_site_posts P ON P.id=D.post_id
            $optionJoin
            LEFT JOIN public_site_post_details X ON X.post_id=P.id
            SET D.recipient_cursor=0,D.recipient_ceiling=(SELECT COALESCE(MAX(id),0) FROM user),D.finished=0,D.dispatch=D.dispatch+1$optionUpdate
            WHERE D.post_id=$post AND D.finished=1 AND P.status='published' AND P.visibility='public'
                AND P.publish_at<=UNIX_TIMESTAMP() AND COALESCE(X.archived,0)=0");
        return $db->connection->affected_rows === 1;
    }

    private static function deliverBatch(DbConnection $db, PublicWebsiteService $site, int $id): void {
        $connection = $db->connection;
        $connection->begin_transaction();
        try {
            $delivery = $db->queryRows("SELECT * FROM mail_news_delivery WHERE post_id=$id FOR UPDATE")[0] ?? null;
            if (!$delivery || (int) $delivery['finished']) {
                $connection->commit();
                return;
            }
            $post = $db->queryRows("SELECT P.* FROM public_site_posts P LEFT JOIN public_site_post_details D ON D.post_id=P.id
                WHERE P.id=$id AND P.status='published' AND P.visibility='public' AND P.publish_at<=UNIX_TIMESTAMP()
                AND COALESCE(D.archived,0)=0")[0] ?? null;
            if (!$post) {
                $site->execute('UPDATE mail_news_delivery SET finished=1 WHERE post_id=?',[$id]);
                $connection->commit();
                return;
            }
            $cursor = (int) $delivery['recipient_cursor'];
            $ceiling = (int) $delivery['recipient_ceiling'];
            $options = json_decode($delivery['delivery_options'] ?? '{}',true) ?: [];
            $target = MailboxCampaignService::audienceWhere($db,$options['target'] ?? 'all',$options['value'] ?? '');
            $recipients = $db->queryRows("SELECT U.id FROM user U WHERE U.id>$cursor AND U.id<=$ceiling AND U.status='1' $target ORDER BY U.id LIMIT 200");
            $pin = (int)!empty($options['pin']);
            $summary = trim((string) $post['summary']);
            $title = (string) $post['title'];
            $body = MessagesDataService::buildStructuredMessageContent($summary, [
                'category'=>'rmdnews', 'priority'=>$options['priority'] ?? 'info', 'confirm_read'=>!empty($options['ack']),
                'news'=>['title'=>$title,'slug'=>$post['slug'],'category'=>$post['category'],
                    'cover'=>PublicWebsiteService::image((string) $post['cover']),'published_at'=>(int) $post['publish_at']],
            ]);
            if ($recipients) {
                $conn = $db->connection;
                $safeTitle = $conn->real_escape_string(mb_substr($title,0,50));
                $safeBody = $conn->real_escape_string($body);
                $dispatch = (int) $delivery['dispatch'];
                $date = $dispatch === 1 ? (int)$post['publish_at'] : time();
                $values = [];
                foreach ($recipients as $recipient) {
                    $cursor = (int) $recipient['id'];
                    $values[] = "($cursor,'Royal Matchday',$date,'$safeTitle','$safeBody','eingang','0',$id,$dispatch,$pin)";
                }
                $db->executeQuery("INSERT INTO briefe (empfaenger_id, absender_name, datum, betreff, nachricht, typ, gelesen,mail_news_post,mail_news_dispatch,mail_pinned) VALUES ".implode(',',$values));
                $recipientIds = implode(',',array_map('intval',array_column($recipients,'id')));
                if (!empty($options['ack'])) {
                    $db->executeQuery("INSERT INTO mail_news_ack (message_id,user_id)
                        SELECT id,empfaenger_id FROM briefe WHERE mail_news_post=$id AND mail_news_dispatch=$dispatch AND empfaenger_id IN ($recipientIds)");
                }
                if (!empty($options['bell'])) {
                    $db->executeQuery("INSERT INTO notification (user_id,eventdate,eventtype,message_key,target_pageid,target_querystr)
                        SELECT empfaenger_id,$date,'mailbox-news','Neue offizielle Royal-Matchday-Nachricht.','messages',CONCAT('mid=',id)
                        FROM briefe WHERE mail_news_post=$id AND mail_news_dispatch=$dispatch AND empfaenger_id IN ($recipientIds)");
                }
            }
            $site->execute('UPDATE mail_news_delivery SET recipient_cursor=?,finished=? WHERE post_id=?',[$cursor,(int)(count($recipients)<200),$id]);
            $connection->commit();
        } catch (Throwable $e) {
            $connection->rollback();
            throw $e;
        }
    }
}
