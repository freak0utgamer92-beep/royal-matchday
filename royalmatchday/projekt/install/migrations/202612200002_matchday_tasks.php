<?php
return static function (DbConnection $db): void {
    $columns = [
        'forum_board'=>['rmd_visibility_archived'=>'TINYINT UNSIGNED NOT NULL DEFAULT 0'],
        'spiel'=>['rmd_report_completed_at'=>'INT UNSIGNED NOT NULL DEFAULT 0'],
        'competition_auto_news_log'=>[
            'assignment_id'=>'INT UNSIGNED NOT NULL DEFAULT 0','editor_user_id'=>'INT UNSIGNED NOT NULL DEFAULT 0',
            'task_id'=>'INT UNSIGNED NOT NULL DEFAULT 0','chat_message_id'=>'INT UNSIGNED NOT NULL DEFAULT 0',
            'draft_news_id'=>'INT UNSIGNED NOT NULL DEFAULT 0','fixture_id'=>'INT UNSIGNED NOT NULL DEFAULT 0',
            'event_at'=>'INT UNSIGNED NOT NULL DEFAULT 0','deadline'=>'INT UNSIGNED NOT NULL DEFAULT 0',
            'decision'=>"VARCHAR(16) NOT NULL DEFAULT 'pending'",'reminder_step'=>'TINYINT UNSIGNED NOT NULL DEFAULT 0',
            'last_error'=>"VARCHAR(255) NOT NULL DEFAULT ''"
        ],
        'competition_auto_news_cfg'=>['preview_reminder_hours'=>'SMALLINT UNSIGNED NOT NULL DEFAULT 48','preview_second_hours'=>'SMALLINT UNSIGNED NOT NULL DEFAULT 30','preview_last_hours'=>'SMALLINT UNSIGNED NOT NULL DEFAULT 26','review_editor_hours'=>'SMALLINT UNSIGNED NOT NULL DEFAULT 12','review_second_hours'=>'SMALLINT UNSIGNED NOT NULL DEFAULT 6','review_last_hours'=>'SMALLINT UNSIGNED NOT NULL DEFAULT 10']
    ];
    foreach($columns as $table=>$definitions) foreach($definitions as $name=>$definition) {
        if (!RmdSpotlightService::query($db,"SHOW COLUMNS FROM $table LIKE '$name'")) RmdSpotlightService::query($db,"ALTER TABLE $table ADD COLUMN $name $definition");
    }
    foreach(['chat_message_id','draft_news_id','task_id'] as $column) {
        $index='rmd_matchday_'.$column;
        if (!RmdSpotlightService::query($db,"SHOW INDEX FROM competition_auto_news_log WHERE Key_name='$index'")) RmdSpotlightService::query($db,"ALTER TABLE competition_auto_news_log ADD INDEX $index ($column)");
    }
    RmdSpotlightService::query($db,'UPDATE competition_auto_news_cfg SET preview_hours_before=24,review_delay_minutes=5,forum_enabled=1');
    if (RmdSpotlightService::query($db,"SHOW TABLES LIKE 'core_job_state'")) RmdSpotlightService::query($db,"UPDATE core_job_state SET interval_seconds=60,next_run_at=0 WHERE job_id='autocnews'");
    RmdForumStructure::synchronize($db);
};
