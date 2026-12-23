<?php
/** DDL is called exclusively by the AdminCenter migration runner. */
class CommunityChatSchema {
    public static function install($db) {
        if (class_exists('DatabaseMigrationService')
            && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) {
            return;
        }
        $cx=$db->connection;
        $tables=array(
          "community_chat_category (id int unsigned NOT NULL AUTO_INCREMENT,name varchar(80) NOT NULL,description varchar(255) NOT NULL DEFAULT '',icon varchar(30) NOT NULL DEFAULT '#',color varchar(7) NOT NULL DEFAULT '#1466C3',sort_order int NOT NULL DEFAULT 50,active tinyint NOT NULL DEFAULT 1,permissions text NULL,PRIMARY KEY(id))",
          "community_chat_channel (slug varchar(20) NOT NULL,category_id int unsigned NOT NULL,name varchar(80) NOT NULL,description varchar(255) NOT NULL DEFAULT '',icon varchar(30) NOT NULL DEFAULT '#',color varchar(7) NOT NULL DEFAULT '#1466C3',channel_type varchar(20) NOT NULL DEFAULT 'text',sort_order int NOT NULL DEFAULT 50,active tinyint NOT NULL DEFAULT 1,archived tinyint NOT NULL DEFAULT 0,settings text NULL,permissions text NULL,PRIMARY KEY(slug),KEY idx_chat_category(category_id,sort_order))",
          "community_chat_role (id int unsigned NOT NULL AUTO_INCREMENT,name varchar(60) NOT NULL,color varchar(7) NOT NULL DEFAULT '#A8BED8',sort_order int NOT NULL DEFAULT 50,permissions text NULL,PRIMARY KEY(id))",
          "community_chat_user_role (user_id int NOT NULL,role_id int unsigned NOT NULL,PRIMARY KEY(user_id,role_id))",
          "community_chat_setting (setting_key varchar(60) NOT NULL,setting_value text NOT NULL,PRIMARY KEY(setting_key))",
          "community_chat_preference (user_id int NOT NULL,payload text NOT NULL,PRIMARY KEY(user_id))",
          "community_chat_bookmark (user_id int NOT NULL,message_id int NOT NULL,PRIMARY KEY(user_id,message_id))",
          "community_chat_watch (user_id int NOT NULL,channel varchar(20) NOT NULL,PRIMARY KEY(user_id,channel),KEY idx_chat_watch(channel,user_id))",
          "community_chat_mention (message_id int NOT NULL,user_id int NOT NULL,original_name varchar(80) NOT NULL DEFAULT '',created_at int NOT NULL,PRIMARY KEY(message_id,user_id),KEY idx_chat_mention(user_id,created_at))",
          "community_chat_pin (message_id int NOT NULL,channel varchar(20) NOT NULL,actor_id int NOT NULL,created_at int NOT NULL,PRIMARY KEY(message_id),KEY idx_chat_pin(channel,created_at))",
          "community_chat_poll (message_id int NOT NULL,question varchar(255) NOT NULL,PRIMARY KEY(message_id))",
          "community_chat_poll_option (id int NOT NULL AUTO_INCREMENT,message_id int NOT NULL,label varchar(190) NOT NULL,PRIMARY KEY(id),KEY idx_chat_poll(message_id,id))",
          "community_chat_poll_vote (message_id int NOT NULL,user_id int NOT NULL,option_id int NOT NULL,PRIMARY KEY(message_id,user_id),KEY idx_chat_poll_option(option_id))",
          "community_chat_attachment (id int unsigned NOT NULL AUTO_INCREMENT,user_id int NOT NULL,channel varchar(20) NOT NULL,message_id int NOT NULL DEFAULT 0,original_name varchar(190) NOT NULL,stored_name varchar(80) NOT NULL,mime_type varchar(80) NOT NULL,file_size int NOT NULL,created_at int NOT NULL,PRIMARY KEY(id),KEY idx_chat_attachment(message_id),KEY idx_chat_orphan(user_id,message_id,created_at))",
          "community_chat_reaction (message_id int NOT NULL,user_id int NOT NULL,reaction varchar(20) NOT NULL,PRIMARY KEY(message_id,user_id,reaction))",
          "community_chat_read (user_id int NOT NULL,channel varchar(20) NOT NULL,last_id int NOT NULL DEFAULT 0,PRIMARY KEY(user_id,channel))",
          "community_chat_ignore (user_id int NOT NULL,ignored_id int NOT NULL,PRIMARY KEY(user_id,ignored_id))",
          "community_chat_lock (channel varchar(20) NOT NULL,locked tinyint NOT NULL DEFAULT 0,PRIMARY KEY(channel))",
          "community_chat_log (id int NOT NULL AUTO_INCREMENT,actor_id int NOT NULL,target_id int NOT NULL,action varchar(40) NOT NULL,detail text NOT NULL,created_at int NOT NULL,PRIMARY KEY(id),KEY idx_chat_log(created_at))"
        );
        foreach($tables as $ddl)if(!$cx->query('CREATE TABLE IF NOT EXISTS '.$ddl.' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'))throw new RuntimeException($cx->error);
        if(!$cx->query('ALTER TABLE home_shoutbox_message MODIFY message TEXT CHARACTER SET utf8mb4 NOT NULL'))throw new RuntimeException($cx->error);
        foreach(array('updated_at'=>'int NOT NULL DEFAULT 0','deleted_at'=>'int NOT NULL DEFAULT 0','reply_to'=>'int NOT NULL DEFAULT 0') as $col=>$ddl){
            $r=$cx->query("SHOW COLUMNS FROM home_shoutbox_message LIKE '$col'");if(!$r)throw new RuntimeException($cx->error);$found=$r->num_rows;$r->free();
            if(!$found&&!$cx->query("ALTER TABLE home_shoutbox_message ADD `$col` $ddl"))throw new RuntimeException($cx->error);
        }
        $indexes=array('idx_cc2_history'=>'channel,deleted_at,id','idx_cc2_sender'=>'user_id,id');
        foreach($indexes as $name=>$columns){
            $r=$cx->query("SHOW INDEX FROM home_shoutbox_message WHERE Key_name='$name'");
            if(!$r)throw new RuntimeException($cx->error);$found=$r->num_rows;$r->free();
            if(!$found&&!$cx->query("ALTER TABLE home_shoutbox_message ADD INDEX `$name` ($columns)"))throw new RuntimeException($cx->error);
        }
        $seed=array(
          "INSERT IGNORE INTO community_chat_category(id,name,description,icon,sort_order) VALUES(1,'Allgemein','Austausch und Community','☷',10),(2,'Football Manager','Taktik, Transfers und Spieltage','⚽',20),(3,'Support','Fragen und Hilfe','◎',30)",
          "INSERT IGNORE INTO community_chat_role(id,name,color,sort_order,permissions) VALUES(1,'Moderator','#46BFFF',20,'{\"moderate\":\"allow\"}'),(2,'Support-Team','#46BFFF',30,'{}'),(3,'Manager','#A8BED8',50,'{}')",
          "INSERT IGNORE INTO community_chat_channel(slug,category_id,name,description,icon,sort_order) VALUES('chat',1,'Allgemeiner Chat','Der Treffpunkt für den allgemeinen Austausch rund um Konzept FM.','☏',10),('vorstellungen',1,'Vorstellungen','Stelle dich der Community vor.','#',20),('matchday',2,'Matchday','Alles rund um die Spieltage.','⚽',50),('transfer',2,'Transfers','Gerüchte, Verhandlungen und Transfers.','⇄',20),('taktik',2,'Taktik & Aufstellung','Formationen und Spielstrategien.','#',10),('scouting',2,'Scouting & Jugend','Talente und Nachwuchsförderung.','⌕',30),('spielberichte',2,'Spielberichte','Berichte und Ergebnisse.','♜',40),('support',3,'Hilfe & Support','Manager helfen Managern.','◎',10),('feedback',3,'Fehler & Feedback','Fehlerberichte und Vorschläge.','⚑',20)",
          "INSERT IGNORE INTO community_chat_channel(slug,category_id,name,description,icon,sort_order,channel_type) VALUES('news',1,'News & Ankündigungen','Offizielle Informationen aus dem Team.','⚑',30,'announcement'),('live',2,'FTG Live','Spiele und Transfers aus der Managerwelt.','⚽',60,'system')"
        );
        foreach($seed as $sql)if(!$cx->query($sql))throw new RuntimeException($cx->error);
    }
}
