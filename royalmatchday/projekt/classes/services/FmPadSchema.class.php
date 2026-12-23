<?php
/** Only the migration runner calls install; ordinary requests never execute DDL. */
class FmPadSchema {
    public static function apps() {
        return array(
            'news'=>array('News','news','#D21F42'), 'score'=>array('FMscore','trophy','#E0A924'),
            'competitions'=>array('Wettbewerbe','ball','#176CD1'), 'tables'=>array('Tabellen','chart','#176CD1'),
            'fmtv'=>array('fmTV','tv','#b3193c'), 'calendar'=>array('Kalender','calendar','#D21F42'), 'transfers'=>array('Transfers','transfer','#176CD1'),
            'social'=>array('Social','social','#9C43D8'), 'chat'=>array('Chat','chat','#9C43D8'),
            'forum'=>array('Community','users','#9C43D8'), 'notes'=>array('Notizen','note','#F4BE3B'),
            'tasks'=>array('Aufgaben','check','#17A8CA'), 'mail'=>array('E-Mail','mail','#178CEC'),
            'media'=>array('Medien','image','#176CD1'), 'statistics'=>array('Statistiken','chart','#C33591'),
            'awards'=>array('Auszeichnungen','medal','#E0A924'), 'history'=>array('Historie','clock','#527AAA'),
            'favorites'=>array('Favoriten','star','#527AAA'), 'notifications'=>array('Mitteilungen','bell','#527AAA'),
            'settings'=>array('Einstellungen','settings','#527AAA'), 'help'=>array('Hilfe','info','#527AAA')
        );
    }
    public static function defaults() {
        return array('enabled'=>true,'interval'=>15,'ticker'=>true,'statistics'=>true,'ratings'=>true,
            'favorites'=>true,'history'=>true,'youth'=>false,'reserve'=>false,'personalize'=>true,
            'notifications'=>true,'hidden_competitions'=>array(),'widgets'=>array('next','news','live','transfers','notifications'));
    }
    public static function install($db) {
        if(class_exists('DatabaseMigrationService')&&DatabaseMigrationService::shouldBlockRuntimeDdl($db))return;
        foreach(array(
            "fmpad_app (app_id varchar(24) PRIMARY KEY,name varchar(60) NOT NULL,icon varchar(255) NOT NULL,color varchar(7) NOT NULL,sort_order int NOT NULL,page int NOT NULL DEFAULT 0,enabled tinyint NOT NULL DEFAULT 1,maintenance tinyint NOT NULL DEFAULT 0,admin_only tinyint NOT NULL DEFAULT 0)",
            "fmpad_setting (setting_key varchar(40) PRIMARY KEY,payload text NOT NULL)",
            "fmpad_preference (user_id int PRIMARY KEY,payload text NOT NULL)",
            "fmpad_favorite (user_id int NOT NULL,kind varchar(16) NOT NULL,target varchar(120) NOT NULL,notify tinyint NOT NULL DEFAULT 0,PRIMARY KEY(user_id,kind,target))",
            "fmpad_event (id bigint unsigned AUTO_INCREMENT PRIMARY KEY,user_id int NOT NULL,title varchar(160) NOT NULL,description varchar(1000) NOT NULL,start_at int NOT NULL,remind_at int NOT NULL DEFAULT 0,KEY idx_fmpad_calendar(user_id,start_at))"
        ) as $ddl) {
            // No application or match data is duplicated in these tables.
            if(!$db->connection->query('CREATE TABLE IF NOT EXISTS '.$ddl.' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'))throw new RuntimeException($db->connection->error);
        }
        $i=0;
        $s=$db->connection->prepare('INSERT IGNORE INTO fmpad_app(app_id,name,icon,color,sort_order) VALUES(?,?,?,?,?)');
        foreach(self::apps() as $id=>$a){$order=++$i*10;$s->bind_param('ssssi',$id,$a[0],$a[1],$a[2],$order);$s->execute();}$s->close();
        $json=json_encode(self::defaults());$s=$db->connection->prepare("INSERT IGNORE INTO fmpad_setting VALUES('global',?)");$s->bind_param('s',$json);$s->execute();$s->close();
    }
}
