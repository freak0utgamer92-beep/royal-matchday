<?php
return static function(DbConnection $db): void {
    foreach (['forum_category'=>['rmd_key'=>'VARCHAR(160) NULL UNIQUE','rmd_role'=>"VARCHAR(32) NOT NULL DEFAULT ''"],
        'forum_board'=>['rmd_key'=>'VARCHAR(160) NULL UNIQUE','rmd_role'=>"VARCHAR(32) NOT NULL DEFAULT ''",'rmd_league_id'=>'INT UNSIGNED NOT NULL DEFAULT 0','rmd_country'=>"VARCHAR(100) NOT NULL DEFAULT ''"],
        'forum_thread'=>['rmd_news_id'=>'BIGINT UNSIGNED NULL UNIQUE','rmd_demo_key'=>'VARCHAR(100) NULL UNIQUE'],
        'forum_post'=>['rmd_report_html'=>'MEDIUMTEXT NULL'],
        'community_chat_category'=>['rmd_role'=>"VARCHAR(32) NOT NULL DEFAULT ''"],
        'community_chat_channel'=>['rmd_role'=>"VARCHAR(32) NOT NULL DEFAULT ''"]] as $table=>$columns) {
        foreach ($columns as $name=>$definition) {
            if (!RmdSpotlightService::query($db,"SHOW COLUMNS FROM $table LIKE '$name'")) RmdSpotlightService::query($db,"ALTER TABLE $table ADD COLUMN $name $definition");
        }
    }
    RmdForumStructure::synchronize($db);
};
