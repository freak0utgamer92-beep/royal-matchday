<?php
/** Club-bound legend status. Hall of Fame entries are created only on retirement. */
final class PlayerClubLegacyService {
    const TABLE='player_club_legacy';
    const EVENT_TABLE='player_club_legacy_events';

    private static function q($db,$v){return "'".$db->connection->real_escape_string((string)$v)."'";}
    private static function rows($db,$sql){$r=$db->connection->query($sql);if(!$r)throw new RuntimeException('Legendenstatus: '.$db->connection->error);$a=array();while($x=$r->fetch_assoc())$a[]=$x;$r->free();return $a;}
    private static function one($db,$sql){$a=self::rows($db,$sql);return $a?$a[0]:array();}
    private static function hasTable($db,$name){
        if(!preg_match('/^[a-z0-9_]+$/D',(string)$name))return false;
        try{$r=$db->connection->query('SELECT 1 FROM `'.$name.'` LIMIT 0');$ok=(bool)$r;if($r)$r->free();return $ok;}catch(Throwable $e){return false;}
    }
    public static function ready($db){return self::hasTable($db,self::TABLE)&&self::hasTable($db,self::EVENT_TABLE);}
    public static function install($db){
        if(class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) return true;
        // Embedded deliberately: deployments that copy PHP before migration assets
        // must still be able to repair a failed installation from AdminCenter.
        foreach(self::schemaStatements() as $s){
            if(!$db->connection->query($s))throw new RuntimeException('Legendenstatus-SQL fehlgeschlagen: '.$db->connection->error);
        }
        $missing=array();foreach(array(self::TABLE,self::EVENT_TABLE)as$table)if(!self::hasTable($db,$table))$missing[]=$table;
        if($missing)throw new RuntimeException('Legendenstatus-Migration unvollständig. Nicht erreichbar: '.implode(', ',$missing).'. Datenbank: '.$db->connection->error);
        return true;
    }
    private static function schemaStatements(){return array(
        "CREATE TABLE IF NOT EXISTS `player_club_legacy` (
          `player_id` int(10) unsigned NOT NULL,`club_id` int(10) unsigned NOT NULL,
          `legacy_points` decimal(10,2) NOT NULL DEFAULT 0.00,`legacy_level` varchar(32) NOT NULL DEFAULT 'player',`highest_level` varchar(32) NOT NULL DEFAULT 'player',
          `appearances` int(10) unsigned NOT NULL DEFAULT 0,`goals` int(10) unsigned NOT NULL DEFAULT 0,`assists` int(10) unsigned NOT NULL DEFAULT 0,`clean_sheets` int(10) unsigned NOT NULL DEFAULT 0,
          `titles` int(10) unsigned NOT NULL DEFAULT 0,`captain_appearances` int(10) unsigned NOT NULL DEFAULT 0,`final_goals` int(10) unsigned NOT NULL DEFAULT 0,`awards` int(10) unsigned NOT NULL DEFAULT 0,
          `academy_player` tinyint(1) unsigned NOT NULL DEFAULT 0,`one_club_player` tinyint(1) unsigned NOT NULL DEFAULT 0,
          `first_joined_at` int(11) unsigned NOT NULL DEFAULT 0,`last_left_at` int(11) unsigned NOT NULL DEFAULT 0,`retired_at` int(11) unsigned NOT NULL DEFAULT 0,
          `hall_of_fame` tinyint(1) unsigned NOT NULL DEFAULT 0,`hall_of_fame_at` int(11) unsigned NOT NULL DEFAULT 0,`created_at` int(11) unsigned NOT NULL,`updated_at` int(11) unsigned NOT NULL,
          PRIMARY KEY (`player_id`,`club_id`),KEY `idx_legacy_club_points` (`club_id`,`legacy_points`),KEY `idx_legacy_hof` (`club_id`,`hall_of_fame`,`legacy_level`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS `player_club_legacy_events` (
          `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,`player_id` int(10) unsigned NOT NULL,`club_id` int(10) unsigned NOT NULL,
          `event_key` varchar(160) NOT NULL,`event_type` varchar(32) NOT NULL,`label` varchar(190) NOT NULL,`points` decimal(10,2) NOT NULL DEFAULT 0.00,
          `appearances_delta` smallint(5) unsigned NOT NULL DEFAULT 0,`goals_delta` smallint(5) unsigned NOT NULL DEFAULT 0,`assists_delta` smallint(5) unsigned NOT NULL DEFAULT 0,
          `clean_sheets_delta` smallint(5) unsigned NOT NULL DEFAULT 0,`titles_delta` tinyint(3) unsigned NOT NULL DEFAULT 0,`captain_delta` tinyint(3) unsigned NOT NULL DEFAULT 0,
          `final_goals_delta` tinyint(3) unsigned NOT NULL DEFAULT 0,`awards_delta` tinyint(3) unsigned NOT NULL DEFAULT 0,
          `season_id` int(10) unsigned NOT NULL DEFAULT 0,`match_id` int(10) unsigned NOT NULL DEFAULT 0,`payload` longtext NULL,
          `occurred_at` int(11) unsigned NOT NULL,`created_at` int(11) unsigned NOT NULL,
          PRIMARY KEY (`id`),UNIQUE KEY `uq_legacy_event` (`player_id`,`club_id`,`event_key`),KEY `idx_legacy_event_club` (`club_id`,`occurred_at`),KEY `idx_legacy_event_player` (`player_id`,`club_id`,`event_type`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );}
    public static function status($points){
        $p=(float)$points;
        if($p>=750)return array('key'=>'legend','label'=>'Vereinslegende','icon'=>'👑','minimum'=>750,'next'=>0);
        if($p>=500)return array('key'=>'icon','label'=>'Vereinsikone','icon'=>'⭐','minimum'=>500,'next'=>750);
        if($p>=300)return array('key'=>'crowd_favourite','label'=>'Publikumsliebling','icon'=>'❤️','minimum'=>300,'next'=>500);
        if($p>=150)return array('key'=>'fan_favourite','label'=>'Fanliebling','icon'=>'🔵','minimum'=>150,'next'=>300);
        return array('key'=>'player','label'=>'Spieler','icon'=>'⚪','minimum'=>0,'next'=>150);
    }
    public static function addEvent($db,$playerId,$clubId,$eventKey,$type,$points,$label,array $data=array()){
        $playerId=(int)$playerId;$clubId=(int)$clubId;if(!self::ready($db)||$playerId<1||$clubId<1)return false;
        $now=(int)($data['occurred_at']??getNowAsTimestamp());$payload=json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
        $fields=array('appearances','goals','assists','clean_sheets','titles','captain','final_goals','awards');$d=array();foreach($fields as $f)$d[$f]=max(0,(int)($data[$f.'_delta']??0));
        $sql='INSERT IGNORE INTO '.self::EVENT_TABLE.' (player_id,club_id,event_key,event_type,label,points,appearances_delta,goals_delta,assists_delta,clean_sheets_delta,titles_delta,captain_delta,final_goals_delta,awards_delta,season_id,match_id,payload,occurred_at,created_at) VALUES ('
            .$playerId.','.$clubId.','.self::q($db,$eventKey).','.self::q($db,$type).','.self::q($db,$label).','.(float)$points.','.$d['appearances'].','.$d['goals'].','.$d['assists'].','.$d['clean_sheets'].','.$d['titles'].','.$d['captain'].','.$d['final_goals'].','.$d['awards'].','.(int)($data['season_id']??0).','.(int)($data['match_id']??0).','.self::q($db,$payload).','.$now.','.getNowAsTimestamp().')';
        if(!$db->connection->query($sql))throw new RuntimeException($db->connection->error);
        if($db->connection->affected_rows!==1)return false;
        self::rebuild($db,$playerId,$clubId);return true;
    }
    public static function rebuild($db,$playerId,$clubId){
        if(!self::ready($db))return;
        $before=self::one($db,'SELECT legacy_level FROM '.self::TABLE.' WHERE player_id='.(int)$playerId.' AND club_id='.(int)$clubId);
        $sum=self::one($db,'SELECT COALESCE(SUM(points),0) points,COALESCE(SUM(appearances_delta),0) appearances,COALESCE(SUM(goals_delta),0) goals,COALESCE(SUM(assists_delta),0) assists,COALESCE(SUM(clean_sheets_delta),0) clean_sheets,COALESCE(SUM(titles_delta),0) titles,COALESCE(SUM(captain_delta),0) captain_appearances,COALESCE(SUM(final_goals_delta),0) final_goals,COALESCE(SUM(awards_delta),0) awards,MIN(occurred_at) first_date,MAX(occurred_at) last_date FROM '.self::EVENT_TABLE.' WHERE player_id='.(int)$playerId.' AND club_id='.(int)$clubId);
        $st=self::status($sum['points']??0);$now=getNowAsTimestamp();
        $sql='INSERT INTO '.self::TABLE.' (player_id,club_id,legacy_points,legacy_level,highest_level,appearances,goals,assists,clean_sheets,titles,captain_appearances,final_goals,awards,first_joined_at,last_left_at,created_at,updated_at) VALUES ('
            .(int)$playerId.','.(int)$clubId.','.(float)$sum['points'].','.self::q($db,$st['key']).','.self::q($db,$st['key']).','.(int)$sum['appearances'].','.(int)$sum['goals'].','.(int)$sum['assists'].','.(int)$sum['clean_sheets'].','.(int)$sum['titles'].','.(int)$sum['captain_appearances'].','.(int)$sum['final_goals'].','.(int)$sum['awards'].','.(int)$sum['first_date'].','.(int)$sum['last_date'].','.$now.','.$now.') ON DUPLICATE KEY UPDATE legacy_points=VALUES(legacy_points),legacy_level=VALUES(legacy_level),highest_level=IF(legacy_points>VALUES(legacy_points),highest_level,VALUES(highest_level)),appearances=VALUES(appearances),goals=VALUES(goals),assists=VALUES(assists),clean_sheets=VALUES(clean_sheets),titles=VALUES(titles),captain_appearances=VALUES(captain_appearances),final_goals=VALUES(final_goals),awards=VALUES(awards),first_joined_at=VALUES(first_joined_at),last_left_at=VALUES(last_left_at),updated_at=VALUES(updated_at)';
        if(!$db->connection->query($sql))throw new RuntimeException($db->connection->error);
        if(class_exists('ClubHistoryService')&&ClubHistoryService::ready($db)&&$st['key']!=='player'&&($before['legacy_level']??'player')!==$st['key'])ClubHistoryService::legacyMilestone($db,$playerId,$clubId,$st['key'],$st['label'],(float)$sum['points'],(int)($sum['last_date']??getNowAsTimestamp()));
    }
    private static function positionGroup($position){$p=mb_strtolower((string)$position,'UTF-8');if(preg_match('/torwart|keeper|\btw\b|\bgk\b/',$p))return'gk';if(preg_match('/abwehr|verteid|\biv\b|\blv\b|\brv\b/',$p))return'def';if(preg_match('/mittel|\bdm\b|\bzm\b|\bom\b|\blm\b|\brm\b/',$p))return'mid';return'att';}
    public static function recordMatch($db,$clubId,$matchId,$seasonId,$competition,$isInternational,$isFinal,$isDerby,array $p,$occurredAt){
        if(!self::ready($db))return;$pid=(int)($p['spieler_id']??$p['player_id']??0);if($pid<1)return;
        $pos=(string)($p['position_main']??$p['position']??'');$group=self::positionGroup($pos);$goals=(int)($p['tore']??$p['goals']??0);$assists=(int)($p['assists']??0);$clean=(int)($p['clean_sheet']??0);$captain=(int)($p['captain']??0);
        $base=$isInternational?.45:(stripos($competition,'pokal')!==false?.35:.30);$common=array('season_id'=>$seasonId,'match_id'=>$matchId,'occurred_at'=>$occurredAt);
        self::addEvent($db,$pid,$clubId,'match:'.$matchId.':appearance','appearance',$base,'Einsatz · '.$competition,array_merge($common,array('appearances_delta'=>1,'goals_delta'=>$goals,'assists_delta'=>$assists,'clean_sheets_delta'=>$clean,'captain_delta'=>$captain)));
        if($goals>0){$w=array('att'=>.50,'mid'=>.70,'def'=>1.00,'gk'=>1.20)[$group];self::addEvent($db,$pid,$clubId,'match:'.$matchId.':goals','goals',$goals*$w,$goals.' Tor(e)', $common);}
        if($assists>0){$w=array('att'=>.40,'mid'=>.60,'def'=>.80,'gk'=>1.00)[$group];self::addEvent($db,$pid,$clubId,'match:'.$matchId.':assists','assists',$assists*$w,$assists.' Vorlage(n)',$common);}
        if($clean&&$group==='gk')self::addEvent($db,$pid,$clubId,'match:'.$matchId.':clean','goalkeeper',.80,'Ohne Gegentor',$common);
        if($captain)self::addEvent($db,$pid,$clubId,'match:'.$matchId.':captain','captain',.10,'Einsatz als Kapitän',$common);
        if($isFinal&&$goals>0)self::addEvent($db,$pid,$clubId,'match:'.$matchId.':final-goals','special_match',$goals*($isInternational?10:5),'Finaltor',array_merge($common,array('final_goals_delta'=>$goals)));
        if($isDerby&&$goals>=2)self::addEvent($db,$pid,$clubId,'match:'.$matchId.':derby','special_match',$goals>=3?7:3,$goals>=3?'Hattrick im Derby':'Doppelpack im Derby',$common);
        self::applyLoyalty($db,$pid,$clubId,$occurredAt);
        if(class_exists('ClubHistoryService')&&ClubHistoryService::ready($db)){$stats=self::one($db,'SELECT appearances,goals,assists,clean_sheets FROM '.self::TABLE.' WHERE player_id='.$pid.' AND club_id='.(int)$clubId);ClubHistoryService::playerStatMilestones($db,$pid,$clubId,$stats,$occurredAt);}
    }
    private static function applyLoyalty($db,$pid,$clubId,$at){$row=self::one($db,'SELECT MIN(occurred_at) d FROM '.self::EVENT_TABLE.' WHERE player_id='.(int)$pid.' AND club_id='.(int)$clubId);$years=max(0,(int)floor(((int)$at-(int)($row['d']??$at))/31557600));foreach(array(3=>10,5=>15,8=>25,10=>30,15=>50)as$y=>$pts)if($years>=$y)self::addEvent($db,$pid,$clubId,'loyalty:'.$y,'loyalty',$pts,$y.' Jahre Vereinszugehörigkeit',array('occurred_at'=>$at));}
    public static function awardTitle($db,$clubId,$eventKey,$seasonId,$competition,$occurredAt){
        if(!self::ready($db))return;$n=mb_strtolower((string)$competition,'UTF-8');$base=30;if(strpos($n,'champions')!==false)$base=50;elseif(strpos($n,'europa league')!==false)$base=35;elseif(strpos($n,'conference')!==false)$base=25;elseif(strpos($n,'welt')!==false)$base=35;elseif(strpos($n,'super')!==false)$base=5;elseif(strpos($n,'pokal')!==false)$base=20;
        $total=self::one($db,'SELECT COUNT(*) n FROM club_museum_matches WHERE club_id='.(int)$clubId.' AND season_id='.(int)$seasonId.' AND competition_id='.ClubMuseumService::quote($db,ClubMuseumService::competitionKey($competition)));$possible=max(1,(int)($total['n']??0));
        $players=self::rows($db,'SELECT player_id,COUNT(*) n FROM club_museum_player_matches WHERE club_id='.(int)$clubId.' AND season_id='.(int)$seasonId.' GROUP BY player_id');
        foreach($players as$p){$rate=(int)$p['n']/$possible;$factor=$rate>=.8?1:($rate>=.5?.75:($rate>=.2?.5:.25));self::addEvent($db,$p['player_id'],$clubId,'title:'.$eventKey,'title',$base*$factor,$competition.' gewonnen',array('season_id'=>$seasonId,'occurred_at'=>$occurredAt,'titles_delta'=>1,'participation'=>$rate));}
    }
    public static function awardIndividual($db,array $p){$pid=(int)($p['player_id']??0);$club=(int)($p['team_id']??0);if($pid<1||$club<1)return;$s=mb_strtolower(($p['award_code']??'').' '.($p['award_name']??''),'UTF-8');$pts=5;if(strpos($s,'monat')!==false)$pts=2;elseif(strpos($s,'spieler')!==false&&strpos($s,'saison')!==false)$pts=15;elseif(strpos($s,'torsch')!==false)$pts=12;elseif(strpos($s,'vorlage')!==false)$pts=10;elseif(strpos($s,'torwart')!==false)$pts=12;elseif(strpos($s,'talent')!==false)$pts=8;elseif(strpos($s,'welt')!==false||strpos($s,'ballon')!==false)$pts=25;self::addEvent($db,$pid,$club,'award:'.($p['award_code']??'award').':'.(int)($p['season_id']??0),'award',$pts,(string)($p['award_name']??$p['award_code']??'Auszeichnung'),array('season_id'=>(int)($p['season_id']??0),'awards_delta'=>1));}
    public static function awardRecord($db,$clubId,$metric,$playerId,$eventKey,$at){$points=array('matches'=>25,'goals'=>25,'assists'=>20,'clean_sheets'=>20);if(isset($points[$metric]))self::addEvent($db,$playerId,$clubId,'record-first:'.$metric,'record',$points[$metric],'Neuer Vereinsrekord',array('occurred_at'=>$at,'record_event'=>$eventKey));}
    public static function retire($db,$clubId,$playerId){
        if(!self::ready($db))return false;self::rebuild($db,$playerId,$clubId);$row=self::one($db,'SELECT L.*,CONCAT(P.vorname," ",P.nachname) player_name FROM '.self::TABLE.' L LEFT JOIN spieler P ON P.id=L.player_id WHERE L.player_id='.(int)$playerId.' AND L.club_id='.(int)$clubId);if(!$row)return false;
        $clubs=self::one($db,'SELECT COUNT(*) n FROM '.self::TABLE.' WHERE player_id='.(int)$playerId);if((int)$clubs['n']===1&&!$row['one_club_player']){self::addEvent($db,$playerId,$clubId,'career:one-club','loyalty',75,'One Club Player',array());$db->connection->query('UPDATE '.self::TABLE.' SET one_club_player=1 WHERE player_id='.(int)$playerId.' AND club_id='.(int)$clubId);self::rebuild($db,$playerId,$clubId);$row=self::one($db,'SELECT L.*,CONCAT(P.vorname," ",P.nachname) player_name FROM '.self::TABLE.' L LEFT JOIN spieler P ON P.id=L.player_id WHERE L.player_id='.(int)$playerId.' AND L.club_id='.(int)$clubId);}
        $now=getNowAsTimestamp();$db->connection->query('UPDATE '.self::TABLE.' SET retired_at='.$now.',last_left_at='.$now.' WHERE player_id='.(int)$playerId.' AND club_id='.(int)$clubId);$st=self::status($row['legacy_points']);
        $data=array('player_id'=>(int)$playerId,'score'=>(float)$row['legacy_points'],'status'=>$st['label'],'status_key'=>$st['key'],'matches'=>(int)$row['appearances'],'goals'=>(int)$row['goals'],'assists'=>(int)$row['assists'],'titles'=>(int)$row['titles'],'captain_matches'=>(int)$row['captain_appearances'],'one_club_player'=>(int)$row['one_club_player'],'description'=>$st['label'].' · '.number_format($row['legacy_points'],0,',','.').' Punkte','importance'=>$st['key']==='legend'?100:85);
        if((float)$row['legacy_points']>=500){ClubMuseumService::record($db,$clubId,'hall-of-fame:'.$playerId,'legend',trim($row['player_name']),$data);$db->connection->query('UPDATE '.self::TABLE.' SET hall_of_fame=1,hall_of_fame_at='.$now.' WHERE player_id='.(int)$playerId.' AND club_id='.(int)$clubId);return true;}
        if((float)$row['legacy_points']>=300)ClubMuseumService::record($db,$clubId,'career-end:'.$playerId,'milestone',trim($row['player_name']).' beendet die Karriere',$data);
        return false;
    }
    private static function decorate($db,array $row){$st=self::status($row['legacy_points']);$row['status']=$st;$row['remaining']=$st['next']?max(0,$st['next']-(float)$row['legacy_points']):0;$span=$st['next']?max(1,$st['next']-$st['minimum']):1;$row['progress']=$st['next']?min(100,max(0,(($row['legacy_points']-$st['minimum'])/$span)*100)):100;$b=self::rows($db,'SELECT event_type,SUM(points) points FROM '.self::EVENT_TABLE.' WHERE player_id='.(int)$row['player_id'].' AND club_id='.(int)$row['club_id'].' GROUP BY event_type ORDER BY points DESC');$row['breakdown']=$b;return $row;}
    public static function getPlayerProfile($db,$playerId,$clubId=0){if(!self::ready($db))return array('ready'=>false,'current'=>null,'clubs'=>array());$rows=self::rows($db,'SELECT L.*,V.name club_name FROM '.self::TABLE.' L JOIN verein V ON V.id=L.club_id WHERE L.player_id='.(int)$playerId.' ORDER BY L.legacy_points DESC');$out=array();$current=null;foreach($rows as$r){$r=self::decorate($db,$r);$out[]=$r;if((int)$r['club_id']===(int)$clubId)$current=$r;}return array('ready'=>true,'current'=>$current?:($out?$out[0]:null),'clubs'=>$out);}
    public static function getClubActiveLeaders($db,$clubId,$limit=3){if(!self::ready($db))return array();$rows=self::rows($db,'SELECT L.*,CONCAT(P.vorname," ",P.nachname) player_name,P.picture FROM '.self::TABLE.' L JOIN spieler P ON P.id=L.player_id WHERE L.club_id='.(int)$clubId.' AND P.verein_id='.(int)$clubId." AND P.status='1' AND L.legacy_points>=150 ORDER BY L.legacy_points DESC LIMIT ".max(1,(int)$limit));foreach($rows as&$r)$r['status']=self::status($r['legacy_points']);unset($r);return $rows;}
    public static function backfill($db){
        if(!self::ready($db)||!ClubMuseumService::ready($db))return;
        $rows=self::rows($db,'SELECT P.*,S.position AS current_position,S.position_main AS current_position_main,M.competition_id,M.payload match_payload FROM club_museum_player_matches P JOIN club_museum_matches M ON M.match_id=P.match_id AND M.club_id=P.club_id LEFT JOIN spieler S ON S.id=P.player_id ORDER BY P.event_date,P.match_id,P.player_id');
        foreach($rows as$p){$m=json_decode($p['match_payload'],true)?:array();$competition=(string)($m['competition']??'Liga');$kind=class_exists('TeamTitlesService')?TeamTitlesService::classifyPokalname($competition):'';$p['position']=$p['current_position']??'';$p['position_main']=$p['current_position_main']??'';self::recordMatch($db,$p['club_id'],$p['match_id'],$p['season_id'],$competition,in_array($kind,array('cl','el','wm','em'),true),($m['subtype']??'')==='final',($m['subtype']??'')==='derby',$p,$p['event_date']);}
        $trophies=self::rows($db,"SELECT event_key,club_id,season_id,title,event_date,payload FROM club_museum_exhibits WHERE type='trophy'");foreach($trophies as$t){$d=json_decode($t['payload'],true)?:array();$name=(string)($d['competition']??preg_replace('/\s+[–-]\s+Sieger$/u','',$t['title']));self::awardTitle($db,$t['club_id'],$t['event_key'],$t['season_id'],$name,$t['event_date']);}
        if(self::hasTable($db,'hall_of_fame_award_entry')){$awards=self::rows($db,'SELECT E.*,A.name award_name FROM hall_of_fame_award_entry E LEFT JOIN hall_of_fame_award A ON A.code=E.award_code WHERE E.player_id>0 AND E.team_id>0');foreach($awards as$a)self::awardIndividual($db,$a);}
        $db->connection->query("DELETE E FROM club_museum_exhibits E JOIN spieler P ON P.id=E.player_id WHERE E.type='legend' AND P.status='1'");
        $retired=self::rows($db,"SELECT L.player_id,L.club_id FROM ".self::TABLE." L JOIN spieler P ON P.id=L.player_id WHERE P.status='0' AND L.retired_at=0");foreach($retired as$r)self::retire($db,$r['club_id'],$r['player_id']);
    }
    private function __construct(){}
}
?>
