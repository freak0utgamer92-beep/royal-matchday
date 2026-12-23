<?php

final class RmdOfficialNotice {
    public const MODES = ['none'=>'Keine', 'bell'=>'Benachrichtigung', 'mail'=>'Postfach', 'both'=>'Beide'];

    public static function send(DbConnection $db, int $userId, string $mode, string $title,
        string $text, string $page, string $query = '', bool $required = false): void {
        if (in_array($mode, ['bell','both'], true)) {
            $db->queryInsert([
                'user_id'=>$userId, 'eventdate'=>getNowAsTimestamp(), 'message_key'=>'rmd_official_notification',
                'message_data'=>json_encode(['text'=>$text], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'eventtype'=>'rmd-official', 'target_pageid'=>$page, 'target_querystr'=>$query,
            ], 'notification');
        }
        if (in_array($mode, ['mail','both'], true) && getConfig('messages_enabled')) {
            MessagesDataService::createManagerInboxMessage($db, $userId, 0, 'Royal Matchday', $title, $text, [
                'category'=>'rmdnews', 'priority'=>$required ? 'important' : 'info',
                'action_required'=>$required,
                'actions'=>[['label'=>'Im Websoccer öffnen','page'=>$page,'query'=>$query,'primary'=>true]],
            ]);
        }
    }
}
