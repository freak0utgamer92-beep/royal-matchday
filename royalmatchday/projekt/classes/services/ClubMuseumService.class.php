<?php
/** Permanent FTG snapshots. Never rebuild history from the current manager or real-world title counters. */
class ClubMuseumService {
    public static function rows($db, $sql) {
        $r = $db->connection->query($sql);
        if (!$r) throw new RuntimeException('Museum database: ' . $db->connection->error);
        $rows = array(); while ($row = $r->fetch_assoc()) $rows[] = $row;
        $r->free(); return $rows;
    }
    private static function one($db, $sql) { $r = self::rows($db,$sql); return $r ? $r[0] : array(); }
    public static function quote($db,$v) { return "'".$db->connection->real_escape_string((string)$v)."'"; }
    private static function json($v) { return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR); }
    public static function ready($db) {
        foreach(self::requiredTables() as $table) {
            if(!self::tableExists($db,$table)) return false;
        }
        return true;
    }
    private static function requiredTables() {
        return array('club_museum_exhibits','club_museum_assets','club_museum_matches','club_museum_player_matches');
    }
    private static function tableExists($db,$table) {
        $escaped=$db->connection->real_escape_string((string)$table);
        $r=$db->connection->query("SHOW TABLES LIKE '".$escaped."'");
        $ok=$r && $r->num_rows>0;
        if($r) $r->free();
        return $ok;
    }
    public static function install($db) {
        if(class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) return true;
        $original='202609050001_club_museum.sql';
        $fallback='202609050008_club_museum_schema_guard.sql';
        $migrationDirectory=dirname(__DIR__,2).'/install/migrations/';
        self::installSchemaFile($db,file_exists($migrationDirectory.$original)?$original:$fallback);
        self::assertRequiredTables($db);
        self::seedAssets($db);
        return true;
    }
    /** Repairs fresh or partial installations without depending on the original migration state. */
    public static function installSchemaGuard($db) {
        if(class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) return true;
        self::installSchemaFile($db,'202609050008_club_museum_schema_guard.sql');
        self::assertRequiredTables($db);
        self::seedAssets($db);
        return true;
    }
    private static function installSchemaFile($db,$filename) {
        $path=dirname(__DIR__,2).'/install/migrations/'.$filename;
        $sql=@file_get_contents($path);
        if(!is_string($sql) || trim($sql)==='') {
            foreach(self::schemaStatements() as $statement) {
                if(!$db->connection->query($statement)) throw new RuntimeException('Museum schema: '.$db->connection->error);
            }
            return;
        }
        // The migration files contain only DDL. Strip SQL line comments before splitting statements.
        $sql=preg_replace('/^\\s*--[^\\r\\n]*(?:\\r?\\n|$)/m','',$sql);
        foreach(explode(';',$sql) as $statement) if(trim($statement)!=='') {
            if(!$db->connection->query($statement)) throw new RuntimeException('Museum schema: '.$db->connection->error);
        }
    }
    private static function schemaStatements() {
        return array(
            "CREATE TABLE IF NOT EXISTS `club_museum_exhibits` (
              `id` bigint unsigned NOT NULL AUTO_INCREMENT,`club_id` int NOT NULL,
              `event_key` varchar(160) NOT NULL,`type` varchar(20) NOT NULL,`subtype` varchar(100) NOT NULL DEFAULT '',
              `season_id` int NOT NULL DEFAULT 0,`competition_id` varchar(100) NOT NULL DEFAULT '',
              `match_id` int NOT NULL DEFAULT 0,`player_id` int NOT NULL DEFAULT 0,`manager_id` int NOT NULL DEFAULT 0,
              `manager_name` varchar(150) NOT NULL DEFAULT '',`title` varchar(255) NOT NULL,`description` text NOT NULL,
              `asset_key` varchar(100) NOT NULL DEFAULT '',`event_date` int NOT NULL,`importance` int NOT NULL DEFAULT 0,
              `is_featured` tinyint NOT NULL DEFAULT 0,`payload` longtext NOT NULL,`created_at` int NOT NULL,
              PRIMARY KEY(`id`),UNIQUE KEY `event_once`(`club_id`,`event_key`),
              KEY `collection`(`club_id`,`type`,`event_date`,`id`),KEY `chronology`(`club_id`,`event_date`,`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS `club_museum_assets` (
              `competition_id` varchar(100) NOT NULL,`label` varchar(150) NOT NULL,`category` varchar(30) NOT NULL,
              `asset_path` varchar(255) NOT NULL DEFAULT '',PRIMARY KEY(`competition_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS `club_museum_matches` (
              `match_id` int NOT NULL,`club_id` int NOT NULL,`season_id` int NOT NULL,`event_date` int NOT NULL,
              `goals` int NOT NULL,`conceded` int NOT NULL,`competition_id` varchar(100) NOT NULL,`payload` longtext NOT NULL,
              PRIMARY KEY(`match_id`,`club_id`),KEY `season`(`club_id`,`season_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS `club_museum_player_matches` (
              `match_id` int NOT NULL,`club_id` int NOT NULL,`player_id` int NOT NULL,`season_id` int NOT NULL,
              `player_name` varchar(150) NOT NULL,`goals` int NOT NULL,`assists` int NOT NULL,
              `clean_sheet` int NOT NULL DEFAULT 0,`age` int NOT NULL DEFAULT 0,`captain` tinyint NOT NULL DEFAULT 0,
              `event_date` int NOT NULL,PRIMARY KEY(`match_id`,`club_id`,`player_id`),
              KEY `career`(`club_id`,`player_id`),KEY `season`(`club_id`,`season_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
    }
    private static function assertRequiredTables($db) {
        $missing=array();
        foreach(self::requiredTables() as $table) if(!self::tableExists($db,$table)) $missing[]=$table;
        if(count($missing)) throw new RuntimeException('Museum migration incomplete; missing tables: '.implode(', ',$missing));
    }
    private static function seedAssets($db) {
        $assets=array(
            'Bundesliga'=>array('league_bundesliga.png','National'), '1. Bundesliga'=>array('league_bundesliga.png','National'),
            '2. Bundesliga'=>array('league_2_bundesliga.png','National'), 'Premier League'=>array('league_premier_league.png','National'),
            'La Liga'=>array('league_la_liga.png','National'), 'Serie A'=>array('league_serie_a.png','National'),
            'Ligue 1'=>array('league_ligue_1.png','National'), 'Eredivisie'=>array('league_eredivisie.png','National'),
            'Liga Portugal'=>array('league_liga_portugal.png','National'), 'Süper Lig'=>array('league_super_lig.png','National'),
            'DFB-Pokal'=>array('cup_deutschland.png','National'), 'Champions League'=>array('cl.png','International'),
            'Europa League'=>array('el.png','International'), 'Super Cup'=>array('supercup.png','Supercups'),
            'Supercup'=>array('supercup.png','Supercups'), 'WM'=>array('wm.png','International'),
            'Weltmeisterschaft'=>array('wm.png','International'), 'EM'=>array('em.png','International'),
            'Europameisterschaft'=>array('em.png','International')
        );
        foreach($assets as $label=>$asset) self::insertOnce($db,'club_museum_assets',array('competition_id'=>self::competitionKey($label),'label'=>$label,'category'=>$asset[1],'asset_path'=>'img/verein_titel/'.$asset[0]));
        self::insertOnce($db,'club_museum_assets',array('competition_id'=>self::competitionKey('Conference League'),'label'=>'Conference League','category'=>'International','asset_path'=>'img/competition-trophies/conference-league-trophy.png'));
    }
    public static function competitionKey($name) { return 'competition:'.sha1(mb_strtolower(trim((string)$name),'UTF-8')); }
    private static function insertOnce($db,$table,array $data) {
        $keys=array_keys($data); $values=array(); foreach($data as $v) $values[]=self::quote($db,$v);
        $sql='INSERT INTO `'.$table.'` (`'.implode('`,`',$keys).'`) VALUES ('.implode(',',$values).') ON DUPLICATE KEY UPDATE `'.$keys[0].'`=`'.$keys[0].'`';
        if(!$db->connection->query($sql)) throw new RuntimeException($db->connection->error);
        return $db->connection->affected_rows===1;
    }
    public static function club($db,$id) {
        return self::one($db,'SELECT V.*, U.nick AS museum_manager FROM verein V LEFT JOIN user U ON U.id=V.user_id WHERE V.id='.(int)$id);
    }
    public static function record($db,$clubId,$key,$type,$title,array $data=array()) {
        if((int)$clubId<1) return false;
        if ($type==='memory' && (preg_match('/^(building:|stadium:|transfer-memory:)/D',$key)
            || ($data['subtype']??'')==='record_transfer')) {
            if (!ClubHistoryService::ready($db)) return false;
            $eventType=str_starts_with($key,'transfer-memory:')?'transfer':'club';
            return ClubHistoryService::record($db,$clubId,'museum:'.$key,$eventType,$title,$data);
        }
        if(!self::ready($db)) return false;
        $club=self::club($db,$clubId); if(!$club) return false;
        $managerId=array_key_exists('manager_id',$data)?(int)$data['manager_id']:(int)$club['user_id'];
        $managerName=array_key_exists('manager_name',$data)?$data['manager_name']:($club['museum_manager']??'');
        $data['club_name']=$data['club_name']??$club['name'];
        $created=self::insertOnce($db,'club_museum_exhibits',array(
            'club_id'=>(int)$clubId,'event_key'=>$key,'type'=>$type,'subtype'=>$data['subtype']??'',
            'season_id'=>(int)($data['season_id']??0),'competition_id'=>$data['competition_id']??'',
            'match_id'=>(int)($data['match_id']??0),'player_id'=>(int)($data['player_id']??0),
            'manager_id'=>$managerId,'manager_name'=>$managerName,'title'=>$title,'description'=>$data['description']??'',
            'asset_key'=>$data['competition_id']??'','event_date'=>(int)($data['event_date']??getNowAsTimestamp()),
            'importance'=>(int)($data['importance']??30),'is_featured'=>(int)($data['is_featured']??0),
            'payload'=>self::json($data),'created_at'=>getNowAsTimestamp()
        ));
        if($created && class_exists('ClubHistoryService') && ClubHistoryService::ready($db)){
            $saved=self::one($db,'SELECT id FROM club_museum_exhibits WHERE club_id='.(int)$clubId.' AND event_key='.self::quote($db,$key));
            $data['manager_id']=$managerId;$data['manager_name']=$managerName;
            ClubHistoryService::fromExhibit($db,$clubId,$key,$type,$title,$data,(int)($saved['id']??0));
        }
        return $created;
    }
    private static function trophy($db,$club,$key,$name,$data) {
        $data['competition_id']=self::competitionKey($name); $data['importance']=100;
        $kind=TeamTitlesService::classifyPokalname($name);
        $known=array('cl'=>'img/verein_titel/cl.png','el'=>'img/verein_titel/el.png','sc'=>'img/verein_titel/supercup.png','wm'=>'img/verein_titel/wm.png','em'=>'img/verein_titel/em.png');
        $asset=$known[$kind]??'';
        if (!$asset && (int)($data['season_id']??0)>0) {
            $league=self::one($db,'SELECT liga_id FROM saison WHERE id='.(int)$data['season_id']);
            $leagueId=(int)($league['liga_id']??0);
            $asset=ltrim(str_replace(rtrim(getConfig('context_root',''),'/').'/img/','img/',
                str_starts_with($key,'league:')?TeamTitlesService::resolveMeisterIconWebPath($db,$leagueId)
                    :TeamTitlesService::resolveLandespokalIconWebPath($db,$leagueId)),'/');
        }
        if(stripos($name,'conference league')!==false){$asset='img/competition-trophies/conference-league-trophy.png';$kind='el';}
        $category=$data['category']??'National';
        if(in_array($kind,array('cl','el','wm','em'),true))$category='International';
        if($kind==='sc')$category='Supercups';
        if(($data['category']??'')==='Jugend'){$category='Jugend';$asset='';}
        self::insertOnce($db,'club_museum_assets',array('competition_id'=>$data['competition_id'],'label'=>$name,'category'=>$category,'asset_path'=>self::safeAsset($asset)));
        $created=self::record($db,$club,$key,'trophy',$name.' – Sieger',$data);
        if($created && class_exists('PlayerClubLegacyService')) PlayerClubLegacyService::awardTitle($db,$club,$key,(int)($data['season_id']??0),$name,(int)($data['event_date']??getNowAsTimestamp()));
        if($created && str_starts_with($key,'league:')) self::record($db,$club,'first-league-title','milestone','Erste Meisterschaft',$data);
        if($created && $category==='International')self::record($db,$club,'first-international-title','milestone','Erster internationaler Titel',$data);
        return $created;
    }
    public static function winner($home,$away,$hg,$ag,$hp=0,$ap=0) {
        if($hg!==$ag) return $hg>$ag?$home:$away;
        return $hp===$ap?0:($hp>$ap?$home:$away);
    }
    public static function legendStatus($score) {
        return $score>=750?'Vereinslegende':($score>=500?'Vereinsikone':($score>=300?'Publikumsliebling':($score>=150?'Fanliebling':'Spieler')));
    }
    public static function onMatch($event) {
        $m=$event->match; $db=$event->db;
        if(!$m || !in_array($m->type,array('Ligaspiel','Pokalspiel'),true) || !self::ready($db)) return;
        $row=$event->museum['row']??self::matchRow($db,(int)$m->id);
        if(!$row) return;
        $hg=(int)$m->homeTeam->getGoals(); $ag=(int)$m->guestTeam->getGoals();
        $hp=(int)$m->shootoutHomeGoals; $ap=(int)$m->shootoutGuestGoals;
        $winner=self::winner((int)$row['home_verein'],(int)$row['gast_verein'],$hg,$ag,$hp,$ap);
        $replay=$event->museum['replay']??self::rows($db,'SELECT minute,goals,custom_text FROM matchreport WHERE match_id='.(int)$m->id.' ORDER BY minute,id');
        $homeDeficit=0;$awayDeficit=0;
        foreach($replay as $scene) if(preg_match('/^(\d+)\s*:\s*(\d+)$/',(string)$scene['goals'],$parts)) {
            $homeDeficit=max($homeDeficit,(int)$parts[2]-(int)$parts[1]);
            $awayDeficit=max($awayDeficit,(int)$parts[1]-(int)$parts[2]);
        }
        $comeback=($winner===(int)$row['home_verein'] && $homeDeficit>=2)||($winner===(int)$row['gast_verein'] && $awayDeficit>=2);
        $final=$m->type==='Pokalspiel' && mb_strtolower(trim((string)$m->cupRoundName))==='finale';
        $derby=class_exists('ClubRelationsService') && ClubRelationsService::isAcceptedDerbyBetween($db,(int)$row['home_verein'],(int)$row['gast_verein']);
        $league=$event->museum['league']??self::one($db,'SELECT name FROM liga WHERE id='.(int)$row['liga_id']);
        $competition=$m->type==='Pokalspiel'?(string)$m->cupName:($league['name']??'Liga');
        $score=$row['home_name'].' '.$hg.':'.$ag.' '.$row['away_name'];
        if($hp!==$ap) $score.=' ('.$hp.':'.$ap.' i. E.)';
        $data=array('match_id'=>(int)$m->id,'season_id'=>(int)$row['saison_id'],'season_name'=>$row['season_name'],
            'event_date'=>(int)$row['datum'],'competition_id'=>self::competitionKey($competition),
            'description'=>$score,'score'=>$score,'stadium'=>$row['stadium_name'],'competition'=>$competition,
            'replay'=>$replay,'comeback'=>$comeback,'decision'=>$m->decisionType,'importance'=>$final?95:65);
        foreach(array((int)$row['home_verein'],(int)$row['gast_verein']) as $clubId) {
            $home=$clubId===(int)$row['home_verein'];
            $club=$event->museum['clubs'][$clubId]??self::club($db,$clubId); $snapshot=$data;
            $snapshot['manager_id']=(int)($row[$home?'home_user_id':'gast_user_id']??0);
            $manager=self::one($db,'SELECT nick FROM user WHERE id='.$snapshot['manager_id']);
            $snapshot['manager_name']=$manager['nick']??'';
            if(isset($event->museum['managers'][$clubId])){$snapshot['manager_name']=$event->museum['managers'][$clubId];}
            $snapshot['club_name']=$club['name']??'';
            $snapshot['won']=$winner===$clubId;$snapshot['lost']=$winner>0&&$winner!==$clubId;
            self::insertOnce($db,'club_museum_matches',array('match_id'=>(int)$m->id,'club_id'=>$clubId,'season_id'=>(int)$row['saison_id'],
                'event_date'=>(int)$row['datum'],'goals'=>$home?$hg:$ag,'conceded'=>$home?$ag:$hg,'competition_id'=>$data['competition_id'],'payload'=>self::json($snapshot)));
            // Use the original snapshot on retries, even after a manager change.
            $stored=self::one($db,'SELECT payload FROM club_museum_matches WHERE match_id='.(int)$m->id.' AND club_id='.$clubId);
            $snapshot=json_decode($stored['payload'],true);
            $players=$event->museum['players'][$clubId]??self::rows($db,'SELECT * FROM spiel_berechnung WHERE spiel_id='.(int)$m->id.' AND team_id='.$clubId.' AND minuten_gespielt>0');
            foreach($players as $p) {
                $p['clean_sheet']=(($home?$ag:$hg)===0 && in_array(($p['position']??''),array('Torwart','TW','GK'),true))?1:0;
                $p['captain']=(int)$p['spieler_id']===(int)($club['captain_id']??0)?1:0;
                self::insertOnce($db,'club_museum_player_matches',array('match_id'=>(int)$m->id,'club_id'=>$clubId,
                    'player_id'=>(int)$p['spieler_id'],'season_id'=>(int)$row['saison_id'],'player_name'=>$p['name']??'',
                    'goals'=>(int)$p['tore'],'assists'=>(int)$p['assists'],'age'=>(int)$p['age'],
                    'clean_sheet'=>$p['clean_sheet'],'captain'=>$p['captain'],'event_date'=>(int)$row['datum']));
                if(class_exists('PlayerClubLegacyService')) PlayerClubLegacyService::recordMatch($db,$clubId,(int)$m->id,(int)$row['saison_id'],$competition,in_array(TeamTitlesService::classifyPokalname($competition),array('cl','el','wm','em'),true),$final,$derby,$p,(int)$row['datum']);
            }
            $earlier=self::one($db,'SELECT match_id FROM club_museum_matches WHERE club_id='.$clubId.' AND match_id<>'.(int)$m->id.
                ' AND (event_date<'.(int)$row['datum'].' OR (event_date='.(int)$row['datum'].' AND match_id<'.(int)$m->id.')) LIMIT 1');
            $first=!$earlier;
            if($first || $final || ($derby && $snapshot['won']) || $comeback || ($m->type==='Pokalspiel' && in_array(TeamTitlesService::classifyPokalname($competition),array('cl','el'),true) && preg_match('/finale/i',(string)$m->cupRoundName)) || abs($hg-$ag)>=5 || in_array($m->decisionType,array('extra_time','penalties'),true)) {
                $snapshot['subtype']=$first?'first_match':($final?'final':($derby?'derby':'special'));
                self::record($db,$clubId,'match:'.$m->id,'match',$competition.' · '.($final?($snapshot['won']?'Finalsieg':'Finalteilnahme'):($first?'Erstes dokumentiertes Pflichtspiel':($derby?'Derbysieg':($comeback?'Historisches Comeback':'Historisches Spiel')))),$snapshot);
            }
            if($final && $winner===$clubId) {
                $tops=self::rows($db,'SELECT P.player_id,MAX(P.player_name) AS name,SUM(P.goals) AS goals,SUM(P.assists) AS assists FROM club_museum_player_matches P JOIN club_museum_matches M ON M.match_id=P.match_id AND M.club_id=P.club_id WHERE P.club_id='.$clubId.' AND M.season_id='.(int)$row['saison_id'].' AND M.competition_id='.self::quote($db,$data['competition_id']).' GROUP BY P.player_id ORDER BY goals DESC,P.player_id');
                $snapshot['top_scorer']=$tops?$tops[0]:array();
                usort($tops,function($a,$b){return (int)$b['assists']<=>(int)$a['assists'];});$snapshot['top_assist']=$tops?$tops[0]:array();
                $snapshot['category']=in_array(TeamTitlesService::classifyPokalname($competition),array('cl','el','wm','em'),true)?'International':'National';
                self::trophy($db,$clubId,'cup:'.$m->id,$competition,$snapshot);
            }
            self::refreshRecords($db,$clubId,$snapshot);
            $totals=self::one($db,'SELECT COUNT(*) AS matches,SUM(goals) AS goals FROM club_museum_matches WHERE club_id='.$clubId);
            foreach(array('matches'=>1000,'goals'=>10000) as $metric=>$step) {
                $threshold=(int)floor((int)$totals[$metric]/$step)*$step;
                if($threshold>0)self::record($db,$clubId,'milestone:'.$metric.':'.$threshold,'milestone',number_format($threshold,0,',','.').($metric==='matches'?' Vereinsspiele':' Vereinstore'),$snapshot);
            }
            $runs=self::rows($db,'SELECT goals,conceded FROM club_museum_matches WHERE club_id='.$clubId.' ORDER BY event_date DESC,match_id DESC');
            $streak=0;foreach($runs as $run){if((int)$run['goals']<=(int)$run['conceded'])break;$streak++;}
            if($streak>0)self::recordValue($db,$clubId,'winning_streak','Längste Siegesserie',$streak,array_merge($snapshot,array('description'=>$streak.' Siege in Folge')));
        }
    }
    public static function refreshRecords($db,$clubId,$context=array()) {
        foreach(array('matches'=>'Meiste Einsätze','goals'=>'Meiste Tore','assists'=>'Meiste Vorlagen','clean_sheets'=>'Meiste Spiele ohne Gegentor') as $metric=>$label) {
            $row=self::one($db,'SELECT player_id,MAX(player_name) AS player_name,COUNT(*) AS matches,SUM(goals) AS goals,SUM(assists) AS assists,SUM(clean_sheet) AS clean_sheets FROM club_museum_player_matches WHERE club_id='.(int)$clubId.' GROUP BY player_id ORDER BY '.$metric.' DESC,player_id ASC LIMIT 1');
            if(!$row || (int)$row[$metric]<1) continue;
            $recorded=self::recordValue($db,$clubId,$metric,$label,(int)$row[$metric],array_merge($context,array('player_id'=>$row['player_id'],'description'=>$row['player_name'].' · '.$row[$metric],'value'=>(int)$row[$metric])));
            if($recorded && class_exists('PlayerClubLegacyService')) PlayerClubLegacyService::awardRecord($db,$clubId,$metric,(int)$row['player_id'],'record:'.$metric.':'.(int)$row[$metric],(int)($context['event_date']??getNowAsTimestamp()));
        }
        foreach(array('win'=>'Höchster Sieg','loss'=>'Höchste Niederlage') as $metric=>$label) {
            $expr=$metric==='win'?'goals-conceded':'conceded-goals';
            $row=self::one($db,'SELECT *,('.$expr.') AS margin FROM club_museum_matches WHERE club_id='.(int)$clubId.' ORDER BY margin DESC,event_date ASC LIMIT 1');
            if($row && (int)$row['margin']>0) self::recordValue($db,$clubId,$metric,$label,(int)$row['margin'],array_merge(json_decode($row['payload'],true),array('value'=>(int)$row['margin'])));
        }

        foreach(array('youngest_player'=>array('Jüngster eingesetzter Spieler','ASC',''), 'youngest_scorer'=>array('Jüngster Torschütze','ASC',' AND goals>0'), 'oldest_player'=>array('Ältester eingesetzter Spieler','DESC','')) as $key=>$rule) {
            $ageRow=self::one($db,'SELECT * FROM club_museum_player_matches WHERE club_id='.(int)$clubId.' AND age BETWEEN 1 AND 60'.$rule[2].' ORDER BY age '.$rule[1].',event_date ASC,player_id ASC LIMIT 1');
            if(!$ageRow)continue;
            $value=$rule[1]==='ASC'?100-(int)$ageRow['age']:(int)$ageRow['age'];
            self::recordValue($db,$clubId,$key,$rule[0],$value,array_merge($context,array('player_id'=>(int)$ageRow['player_id'],'event_date'=>(int)$ageRow['event_date'],'description'=>$ageRow['player_name'].' · '.$ageRow['age'].' Jahre')));
        }
    }
    private static function recordValue($db,$clubId,$metric,$label,$value,$data) {
        $old=self::one($db,'SELECT payload FROM club_museum_exhibits WHERE club_id='.(int)$clubId." AND type='record' AND subtype=".self::quote($db,$metric)." ORDER BY CAST(JSON_UNQUOTE(JSON_EXTRACT(payload,'$.value')) AS DECIMAL(20,0)) DESC LIMIT 1");
        $oldValue=$old?(int)(json_decode($old['payload'],true)['value']??0):0;
        if($value<=$oldValue) return false;
        $data['subtype']=$metric; $data['value']=$value;
        return self::record($db,$clubId,'record:'.$metric.':'.$value,'record',$label,$data);
    }
    public static function onSeason($event) {
        $db=$event->db; if(!self::ready($db)) return;
        $s=self::one($db,'SELECT S.*,L.name AS league_name FROM saison S JOIN liga L ON L.id=S.liga_id WHERE S.id='.(int)$event->seasonId);
        if(!$s) return;
        $data=array('season_id'=>(int)$s['id'],'season_name'=>$s['name'],'rank'=>(int)$event->rank,'description'=>$s['league_name'].' · Platz '.(int)$event->rank,'importance'=>70);
        $club=self::club($db,$event->teamId);
        $achievement=self::one($db,'SELECT A.user_id,U.nick,A.date_recorded FROM achievement A LEFT JOIN user U ON U.id=A.user_id WHERE A.team_id='.(int)$event->teamId.' AND A.season_id='.(int)$s['id'].' ORDER BY A.id LIMIT 1');
        if($achievement){$data['manager_id']=(int)$achievement['user_id'];$data['manager_name']=$achievement['nick']??'';$data['event_date']=(int)$achievement['date_recorded'];}
        $data['league_statistics']=array('Spiele'=>(int)$club['sa_spiele'],'Siege'=>(int)$club['sa_siege'],'Remis'=>(int)$club['sa_unentschieden'],'Niederlagen'=>(int)$club['sa_niederlagen'],'Tore'=>(int)$club['sa_tore'],'Gegentore'=>(int)$club['sa_gegentore']);
        $data['statistics']=self::one($db,'SELECT COUNT(*) AS Spiele,SUM(goals>conceded) AS Siege,SUM(goals=conceded) AS Remis,SUM(goals<conceded) AS Niederlagen,SUM(goals) AS Tore,SUM(conceded) AS Gegentore FROM club_museum_matches WHERE club_id='.(int)$event->teamId.' AND season_id='.(int)$s['id']);
        $data['top_scorer']=self::one($db,'SELECT MAX(player_name) AS name,SUM(goals) AS goals FROM club_museum_player_matches WHERE club_id='.(int)$event->teamId.' AND season_id='.(int)$s['id'].' GROUP BY player_id ORDER BY goals DESC,player_id LIMIT 1');
        self::record($db,$event->teamId,'season:'.$s['id'],'season','Saison '.$s['name'],$data);
        if((int)$event->rank===1) self::trophy($db,$event->teamId,'league:'.$s['id'],$s['league_name'],$data);
    }
    public static function onTransfer($event) {
        $db=$event->db;$p=$event->payload; if(!self::ready($db)||!empty($p['is_loan'])||(int)$p['amount']<=0) return;
        foreach(array('buyer'=>'Teuerster Einkauf','seller'=>'Teuerster Verkauf') as $side=>$label) {
            $id=(int)($p[$side.'_club_id']??0); if($id<1) continue;
            $data=array('player_id'=>(int)$p['player_id'],'manager_id'=>(int)($p[$side.'_user_id']??0),'transfer_id'=>(int)($p['transfer_id']??0),
                'description'=>$p['player_name'].' · '.number_format($p['amount'],0,',','.').' €',
                'from'=>$p['seller_team_name']??'','to'=>$p['buyer_team_name']??'',
                'event_date'=>(int)($p['occurred_at']??getNowAsTimestamp()));
            $active=self::one($db,'SELECT S.id,S.name FROM saison S JOIN verein V ON V.liga_id=S.liga_id WHERE V.id='.$id." AND S.beendet='0' ORDER BY S.id DESC LIMIT 1");
            if($active){$data['season_id']=(int)$active['id'];$data['season_name']=$active['name'];}
            $manager=self::one($db,'SELECT nick FROM user WHERE id='.$data['manager_id']); $data['manager_name']=$manager['nick']??'';
            if(isset($p['museum_context'][$side]))$data=array_merge($data,$p['museum_context'][$side]);
            $isRecord=self::recordValue($db,$id,'transfer_'.$side,$label,(int)$p['amount'],$data);
            if($isRecord)self::record($db,$id,'transfer-memory:'.($p['transfer_id']??sha1(self::json($p))).':'.$side,'memory','Rekordtransfer · '.$p['player_name'],array_merge($data,array('subtype'=>'record_transfer','importance'=>75)));
            if(class_exists('ClubHistoryService')&&ClubHistoryService::ready($db))foreach(array(100000000=>100,200000000=>200)as$threshold=>$millions)if((int)$p['amount']>=$threshold)ClubHistoryService::record($db,$id,'transfer-threshold:'.$side.':'.$threshold,'transfer','Erster '.$millions.'-Mio.-Transfer',array_merge($data,array('subtype'=>'transfer_milestone','importance'=>$millions===200?90:75,'description'=>$p['player_name'].' durchbricht für den Verein erstmals die Marke von '.$millions.' Millionen.')));
        }
    }
    public static function stadium($db,$clubId,$projectId,$capacity) {
        self::record($db,$clubId,'stadium:'.$projectId,'memory','Stadionausbau abgeschlossen',array('description'=>number_format($capacity,0,',','.').' zusätzliche Plätze','importance'=>70));
    }
    public static function retire($db,$clubId,$playerId) {
        if(!self::ready($db))return;
        if(class_exists('PlayerClubLegacyService') && PlayerClubLegacyService::ready($db)) {PlayerClubLegacyService::retire($db,$clubId,$playerId);return;}
        $p=self::one($db,'SELECT MAX(player_name) AS player_name,COUNT(*) AS matches,SUM(goals) AS goals,SUM(assists) AS assists FROM club_museum_player_matches WHERE club_id='.(int)$clubId.' AND player_id='.(int)$playerId);
        if(!$p || !(int)$p['matches']) return;
        $p['player_id']=(int)$playerId;$p['score']=(int)$p['matches']+2*(int)$p['goals']+(int)$p['assists']+50;
        self::record($db,$clubId,'retired:'.$playerId,'memory',$p['player_name'].' beendet die Karriere',$p);
    }
    public static function safeAsset($path) {
        if(!preg_match('~^(img|uploads)/[a-zA-Z0-9_./-]+\.(png|webp|jpg|jpeg|svg)$~D',$path) || strpos($path,'..')!==false) return '';
        $base=realpath(dirname(__DIR__,2));$file=realpath($base.'/'.$path);
        return $file && strpos($file,$base.DIRECTORY_SEPARATOR)===0 && is_file($file)?$path:'';
    }
    public const COLLECTIONS=[
        'trophy'=>['Trophäen','trophy'], 'legend'=>['Vereinslegenden','users'],
        'shirt'=>['Historische Trikots','tag'], 'match'=>['Historische Spiele','futbol-o'],
        'memory'=>['Erinnerungsstücke','certificate'], 'milestone'=>['Sportliche Meilensteine','flag'],
    ];

    private static function collectionPredicate(): string {
        return "(E.type IN ('trophy','legend','shirt','match') OR
            (E.type='memory' AND E.subtype IN ('sporting_artifact','award','team_photo','medal','match_ball')) OR
            (E.type='milestone' AND (E.event_key LIKE 'milestone:%' OR E.event_key LIKE 'first-%' OR
             E.subtype IN ('double','triple','unbeaten','sporting'))))";
    }

    public static function collection(DbConnection $db,int $club,string $category,int $page,int $detail,string $search): array {
        if (!isset(self::COLLECTIONS[$category])) $category='all';
        $out=['categories'=>self::COLLECTIONS,'category'=>$category,'counts'=>[],'items'=>[],'highlights'=>[],
            'recent'=>[],'detail'=>null,'page'=>$page,'pages'=>1];
        if (!self::ready($db)) return $out;
        $where='E.club_id=? AND '.self::collectionPredicate();
        $params=[$club];
        foreach (ClubCenterService::rows($db,"SELECT E.type,COUNT(*) n FROM club_museum_exhibits E WHERE $where GROUP BY E.type",$params) as $row) {
            $out['counts'][$row['type']]=(int)$row['n'];
        }
        $select="SELECT E.id,E.title,E.description,E.type,E.event_date,E.season_id,E.match_id,E.player_id,E.manager_id,
            E.manager_name,E.competition_id,E.payload,A.asset_path,COALESCE(S.name,'') season,
            COALESCE(A.label,'') competition,M.id report_id,L.logo league_logo
            FROM club_museum_exhibits E LEFT JOIN club_museum_assets A ON A.competition_id=E.asset_key
            LEFT JOIN saison S ON S.id=E.season_id LEFT JOIN spiel M ON M.id=E.match_id AND M.berechnet='1'
            LEFT JOIN liga L ON L.id=S.liga_id AND (M.spieltyp='Ligaspiel' OR E.event_key LIKE 'league:%')
            WHERE $where";
        $priority=' ORDER BY E.is_featured DESC,E.importance DESC,E.event_date DESC,E.id DESC';
        $out['highlights']=ClubCenterService::rows($db,$select.$priority.' LIMIT 3',$params);
        $out['recent']=ClubCenterService::rows($db,$select.' ORDER BY E.id DESC LIMIT 3',$params);
        if ($detail>0) $out['detail']=ClubCenterService::rows($db,$select.' AND E.id=?',[$club,$detail])[0]??null;
        $filter='';
        if ($category!=='all') { $filter.=' AND E.type=?'; $params[]=$category; }
        if ($search!=='') {
            $filter.=' AND (E.title LIKE ? OR E.description LIKE ?)';
            $term='%'.$search.'%';
            array_push($params,$term,$term);
        }
        $matches=ClubCenterService::rows($db,"SELECT COUNT(*) n FROM club_museum_exhibits E WHERE $where$filter",$params)[0]['n'];
        $out['pages']=max(1,(int)ceil($matches/8));
        $out['page']=min($page,$out['pages']);
        $out['items']=ClubCenterService::rows($db,$select.$filter.$priority.' LIMIT 8 OFFSET '.(($out['page']-1)*8),$params);
        $all=array_column(array_merge($out['items'],$out['highlights'],$out['recent'],array_filter([$out['detail']])),null,'id');
        ClubCenterService::addHistoryImages($db,$club,$all);
        foreach ($all as &$row) {
                $data=json_decode($row['payload'],true)?:[];
                $row['season']=$row['season']?:($data['season_name']??'');
                $image=self::safeAsset((string)($data['asset_path']??''));
                if ($image) { $row['visual']=$image; $row['visual_kind']='artifact'; }
                $row['competition']=$row['competition']?:($data['competition']??'');
                $row['competition_logo']=ClubCenterService::asset('uploads/league',$row['league_logo'])
                    ?:ClubCenterService::competitionLogo($db,$row['competition']);
                $row['team_label']=$data['club_name']??'';
                $row['sport_details']=array_intersect_key($data,array_flip(['matches','goals','titles','status','position']));
                unset($row['payload']);
        }
        unset($row);
        foreach (['items','highlights','recent'] as $key) $out[$key]=array_map(static fn($row)=>$all[$row['id']],$out[$key]);
        $out['detail']=$out['detail']?$all[$out['detail']['id']]:null;
        return $out;
    }

    public static function view($db,$clubId,$category='all',$page=1,$exhibitId=0,$filters=array()) {
        $categories=array('all'=>'Übersicht','trophy'=>'Trophäen','legend'=>'Hall of Fame','match'=>'Legendäre Spiele','memory'=>'Erinnerungen','record'=>'Rekorde','season'=>'Saisonarchiv','shirt'=>'Trikotgalerie','milestone'=>'Chronik');
        if(!isset($categories[$category]))$category='all';
        $query=trim((string)($filters['q']??''));$query=function_exists('mb_substr')?mb_substr($query,0,80,'UTF-8'):substr($query,0,80);
        $season=max(0,(int)($filters['season']??0));
        $trophyCategory=(string)($filters['trophy_category']??'all');
        if(!in_array($trophyCategory,array('all','National','International','Supercups','Jugend','Reserve'),true))$trophyCategory='all';
        $out=array('ready'=>self::ready($db),'categories'=>$categories,'category'=>$category,'counts'=>array(),'total'=>0,'items'=>array(),'groups'=>array(),'previews'=>array(),'recent'=>array(),'featured'=>null,'statistics'=>array(),'seasons'=>array(),'page'=>max(1,(int)$page),'detail'=>null,'level'=>0,
            'filters'=>array('q'=>$query,'q_url'=>rawurlencode($query),'season'=>$season,'trophy_category'=>$trophyCategory),'filters_active'=>$query!==''||$season>0||$trophyCategory!=='all');
        if(!$out['ready'])return $out;
        foreach(self::rows($db,'SELECT type,COUNT(*) AS n FROM club_museum_exhibits WHERE club_id='.(int)$clubId.' GROUP BY type') as $r){$out['counts'][$r['type']]=(int)$r['n'];$out['total']+=(int)$r['n'];}
        $where='E.club_id='.(int)$clubId.(in_array($category,array('all','milestone'),true)?'':' AND E.type='.self::quote($db,$category));
        if($query!==''){$like=self::quote($db,'%'.$query.'%');$where.=' AND (E.title LIKE '.$like.' OR E.description LIKE '.$like.' OR E.manager_name LIKE '.$like.' OR E.payload LIKE '.$like.')';}
        if($season>0)$where.=' AND E.season_id='.$season;
        if($category==='trophy'&&$trophyCategory!=='all')$where.=' AND A.category='.self::quote($db,$trophyCategory);
        if($category==='record')$where.=" AND NOT EXISTS (SELECT 1 FROM club_museum_exhibits N WHERE N.club_id=E.club_id AND N.type='record' AND N.subtype=E.subtype AND CAST(JSON_UNQUOTE(JSON_EXTRACT(N.payload,'$.value')) AS DECIMAL(20,0))>CAST(JSON_UNQUOTE(JSON_EXTRACT(E.payload,'$.value')) AS DECIMAL(20,0)))";
        $count=self::one($db,'SELECT COUNT(*) AS n FROM club_museum_exhibits E LEFT JOIN club_museum_assets A ON A.competition_id=E.asset_key WHERE '.$where);$out['filtered']=(int)($count['n']??0);
        $out['pages']=max(1,(int)ceil($out['filtered']/24));$out['page']=min($out['page'],$out['pages']);
        $select='SELECT E.*,A.asset_path,A.category AS trophy_category,P.picture AS player_picture FROM club_museum_exhibits E LEFT JOIN club_museum_assets A ON A.competition_id=E.asset_key LEFT JOIN spieler P ON P.id=E.player_id WHERE ';
        $out['items']=self::rows($db,$select.$where.' ORDER BY E.event_date DESC,E.id DESC LIMIT 24 OFFSET '.(($out['page']-1)*24));
        foreach($out['items'] as &$r)self::decorate($r);unset($r);
        $groupWhere='E.club_id='.(int)$clubId." AND E.type='trophy'";
        if($trophyCategory!=='all')$groupWhere.=' AND A.category='.self::quote($db,$trophyCategory);
        if($season>0)$groupWhere.=' AND E.season_id='.$season;
        if($query!=='')$groupWhere.=' AND (E.title LIKE '.self::quote($db,'%'.$query.'%').' OR E.description LIKE '.self::quote($db,'%'.$query.'%').')';
        $out['groups']=self::rows($db,"SELECT E.competition_id,MAX(E.title) AS title,COUNT(*) AS count,A.asset_path,A.category,MAX(E.id) AS exhibit_id FROM club_museum_exhibits E LEFT JOIN club_museum_assets A ON A.competition_id=E.competition_id WHERE ".$groupWhere." GROUP BY E.competition_id,A.asset_path,A.category ORDER BY FIELD(A.category,'International','National','Supercups','Jugend','Reserve'),title");
        foreach($out['groups'] as &$g){$g['asset_path']=self::safeAsset($g['asset_path']??'');$g['wins']=self::rows($db,'SELECT id,title,payload FROM club_museum_exhibits WHERE club_id='.(int)$clubId." AND type='trophy' AND competition_id=".self::quote($db,$g['competition_id']).' ORDER BY event_date DESC');foreach($g['wins'] as &$w){$p=json_decode($w['payload'],true);$w['season_name']=$p['season_name']??'';}unset($w);}unset($g);
        $out['recent']=self::rows($db,$select.'E.club_id='.(int)$clubId.' ORDER BY E.event_date DESC,E.id DESC LIMIT 4');
        foreach($out['recent'] as &$r)self::decorate($r);unset($r);
        $featured=self::one($db,$select.'E.club_id='.(int)$clubId.' ORDER BY E.is_featured DESC,E.importance DESC,E.event_date DESC,E.id DESC LIMIT 1');
        if($featured){self::decorate($featured);$out['featured']=$featured;}
        foreach(array('legend','match','memory','record','season') as $previewType){
            $previewWhere='E.club_id='.(int)$clubId.' AND E.type='.self::quote($db,$previewType);
            if($previewType==='record')$previewWhere.=" AND NOT EXISTS (SELECT 1 FROM club_museum_exhibits N WHERE N.club_id=E.club_id AND N.type='record' AND N.subtype=E.subtype AND CAST(JSON_UNQUOTE(JSON_EXTRACT(N.payload,'$.value')) AS DECIMAL(20,0))>CAST(JSON_UNQUOTE(JSON_EXTRACT(E.payload,'$.value')) AS DECIMAL(20,0)))";
            $out['previews'][$previewType]=self::rows($db,$select.$previewWhere.' ORDER BY E.importance DESC,E.event_date DESC,E.id DESC LIMIT 3');
            foreach($out['previews'][$previewType] as &$r)self::decorate($r);unset($r);
        }
        $out['seasons']=self::rows($db,'SELECT DISTINCT E.season_id,S.name FROM club_museum_exhibits E LEFT JOIN saison S ON S.id=E.season_id WHERE E.club_id='.(int)$clubId.' AND E.season_id>0 ORDER BY E.season_id DESC');
        $stats=self::one($db,"SELECT COUNT(DISTINCT NULLIF(season_id,0)) AS seasons,COUNT(DISTINCT NULLIF(manager_id,0)) AS managers FROM club_museum_exhibits WHERE club_id=".(int)$clubId);
        $out['statistics']=array('seasons'=>(int)($stats['seasons']??0),'managers'=>(int)($stats['managers']??0));
        if($exhibitId>0){$r=self::one($db,$select.'E.club_id='.(int)$clubId.' AND E.id='.(int)$exhibitId);if($r){self::decorate($r);$out['detail']=$r;
            if($r['type']==='trophy'){
                $out['detail']['data']['statistics']=self::one($db,'SELECT COUNT(*) AS Spiele,SUM(goals>conceded) AS Siege,SUM(goals=conceded) AS Remis,SUM(goals<conceded) AS Niederlagen,SUM(goals) AS Tore,SUM(conceded) AS Gegentore FROM club_museum_matches WHERE club_id='.(int)$clubId.' AND season_id='.(int)$r['season_id'].' AND competition_id='.self::quote($db,$r['competition_id']));
            }
            if((int)$r['match_id']>0){$out['detail']['has_match']=(bool)self::one($db,'SELECT id FROM spiel WHERE id='.(int)$r['match_id']);}
        }}
        $level=self::one($db,"SELECT MAX(B.infra_level) AS level FROM buildings_of_team T JOIN stadiumbuilding B ON B.id=T.building_id WHERE T.team_id=".(int)$clubId." AND B.infra_area='museum' AND T.construction_deadline<=".(int)getNowAsTimestamp());
        $raw=(int)($level['level']??0);$out['level']=$raw>=15?4:($raw>=12?3:($raw>=7?2:($raw>0?1:0)));
        return $out;
    }
    private static function decorate(&$r){$r['data']=json_decode($r['payload'],true)?:array();$r['asset_path']=self::safeAsset($r['asset_path']??'');$picture=(string)($r['player_picture']??'');$r['player_picture']=preg_match('~^[a-zA-Z0-9_.-]+$~D',$picture)?basename($picture):'';}
    public static function importAchievements($db) {
        // Only documented simulation achievements; never import real-world counters.
        $rows=self::rows($db,'SELECT A.*,S.name AS season_name,L.name AS league_name,U.nick AS manager_name FROM achievement A JOIN saison S ON S.id=A.season_id JOIN liga L ON L.id=S.liga_id LEFT JOIN user U ON U.id=A.user_id WHERE A.team_id>0 ORDER BY A.date_recorded,A.id');
        foreach($rows as $a){
            $data=array('manager_id'=>(int)$a['user_id'],'manager_name'=>$a['manager_name']??'','season_id'=>(int)$a['season_id'],'season_name'=>$a['season_name'],
                'event_date'=>(int)$a['date_recorded'],'description'=>$a['league_name'].' · Platz '.$a['rank'],'rank'=>(int)$a['rank'],'source'=>'achievement');
            self::record($db,$a['team_id'],'season:'.$a['season_id'],'season','Saison '.$a['season_name'],$data);
            if((int)$a['rank']===1)self::trophy($db,$a['team_id'],'league:'.$a['season_id'],$a['league_name'],$data);
        }
    }

    /** Builds the archive from completed FTG matches which predate the museum module. */
    public static function importHistoricalMatches($db) {
        if(!self::ready($db))return;
        $ids=self::rows($db,"SELECT id FROM spiel WHERE berechnet='1' AND spieltyp IN ('Ligaspiel','Pokalspiel') ORDER BY datum,id");
        $team=function($id,$goals){return new class($id,$goals){public $id;private $goals;public function __construct($id,$goals){$this->id=$id;$this->goals=$goals;}public function getGoals(){return $this->goals;}};};
        foreach($ids as $ref){$row=self::matchRow($db,(int)$ref['id']);if(!$row)continue;
            $m=(object)array('id'=>(int)$row['id'],'type'=>$row['spieltyp'],'cupName'=>$row['pokalname'],'cupRoundName'=>$row['pokalrunde'],
                'decisionType'=>(string)$row['elfmeter']==='1'?'penalties':(((int)($row['minutes']??90)>90)?'extra_time':'regular'),
                'shootoutHomeGoals'=>(int)$row['home_penalty_goals'],'shootoutGuestGoals'=>(int)$row['gast_penalty_goals'],
                'homeTeam'=>$team((int)$row['home_verein'],(int)$row['home_tore']),'guestTeam'=>$team((int)$row['gast_verein'],(int)$row['gast_tore']));
            self::onMatch((object)array('db'=>$db,'match'=>$m,'museum'=>self::captureMatch($db,$m)));
        }
    }

    /** Restores club-record transfers and memories from the permanent transfer history. */
    public static function importHistoricalTransfers($db) {
        if(!self::ready($db)||!self::tableExists($db,'transfer'))return;
        $rows=self::rows($db,"SELECT T.id,T.spieler_id,T.seller_user_id,T.seller_club_id,T.buyer_user_id,T.buyer_club_id,T.datum,COALESCE(T.directtransfer_amount,0) AS amount,COALESCE(NULLIF(P.kunstname,''),NULLIF(TRIM(CONCAT(COALESCE(P.vorname,''),' ',COALESCE(P.nachname,''))),''),'Spieler') AS player_name,SELLER.name AS seller_name,BUYER.name AS buyer_name,SU.nick AS seller_manager,BU.nick AS buyer_manager FROM transfer T LEFT JOIN spieler P ON P.id=T.spieler_id LEFT JOIN verein SELLER ON SELLER.id=T.seller_club_id LEFT JOIN verein BUYER ON BUYER.id=T.buyer_club_id LEFT JOIN user SU ON SU.id=T.seller_user_id LEFT JOIN user BU ON BU.id=T.buyer_user_id WHERE T.directtransfer_amount>0 AND T.buyer_club_id>0 ORDER BY T.datum,T.id");
        foreach($rows as $r){$contexts=array();foreach(array('buyer','seller') as $side){$clubId=(int)$r[$side.'_club_id'];if($clubId<1)continue;
                $season=self::one($db,'SELECT S.id,S.name FROM spiel M JOIN saison S ON S.id=M.saison_id WHERE (M.home_verein='.$clubId.' OR M.gast_verein='.$clubId.') AND M.datum<='.(int)$r['datum'].' ORDER BY M.datum DESC,M.id DESC LIMIT 1');
                $contexts[$side]=array('manager_id'=>(int)$r[$side.'_user_id'],'manager_name'=>$r[$side.'_manager']??'','event_date'=>(int)$r['datum'],'season_id'=>(int)($season['id']??0),'season_name'=>$season['name']??'');
            }
            self::onTransfer((object)array('db'=>$db,'payload'=>array('transfer_id'=>(int)$r['id'],'player_id'=>(int)$r['spieler_id'],'player_name'=>$r['player_name'],'seller_club_id'=>(int)$r['seller_club_id'],'buyer_club_id'=>(int)$r['buyer_club_id'],'seller_user_id'=>(int)$r['seller_user_id'],'buyer_user_id'=>(int)$r['buyer_user_id'],'seller_team_name'=>$r['seller_name']??'','buyer_team_name'=>$r['buyer_name']??'','amount'=>(int)$r['amount'],'occurred_at'=>(int)$r['datum'],'is_loan'=>false,'museum_context'=>$contexts)));
        }
    }

    private static function matchRow($db,$id) {
        return self::one($db,'SELECT M.*,S.name AS season_name,H.name AS home_name,G.name AS away_name,ST.name AS stadium_name FROM spiel M LEFT JOIN saison S ON S.id=M.saison_id LEFT JOIN verein H ON H.id=M.home_verein LEFT JOIN verein G ON G.id=M.gast_verein LEFT JOIN stadion ST ON ST.id=M.stadion_id WHERE M.id='.(int)$id);
    }
    public static function captureMatch($db,$match) {
        if(!in_array($match->type,array('Ligaspiel','Pokalspiel'),true))return array();
        $row=self::matchRow($db,$match->id);if(!$row)return array();
        $out=array('row'=>$row,'replay'=>self::rows($db,'SELECT minute,goals,custom_text FROM matchreport WHERE match_id='.(int)$match->id.' ORDER BY minute,id'),
            'home_goals'=>(int)$match->homeTeam->getGoals(),'away_goals'=>(int)$match->guestTeam->getGoals(),
            'home_penalties'=>(int)$match->shootoutHomeGoals,'away_penalties'=>(int)$match->shootoutGuestGoals,'decision'=>$match->decisionType,
            'league'=>self::one($db,'SELECT name FROM liga WHERE id='.(int)$row['liga_id']),'clubs'=>array(),'players'=>array(),'managers'=>array());
        foreach(array('home','gast') as $side){$id=(int)$row[$side.'_verein'];$out['clubs'][$id]=self::club($db,$id);
            $manager=self::one($db,'SELECT nick FROM user WHERE id='.(int)$row[$side.'_user_id']);$out['managers'][$id]=$manager['nick']??'';
            $out['players'][$id]=self::rows($db,'SELECT * FROM spiel_berechnung WHERE spiel_id='.(int)$match->id.' AND team_id='.$id.' AND minuten_gespielt>0');
        }
        return $out;
    }
    public static function applyCoreEvent($db,$type,$payload) {
        if(!self::ready($db))throw new RuntimeException('Museum migration 202609050001 is required.');
        if($type==='match.completed.v1') {
            $snapshot=$payload['museum_snapshot']??array();if(!$snapshot)return;
            $row=$snapshot['row'];
            $team=function($id,$goals){return new class($id,$goals){public $id;private $goals;public function __construct($id,$goals){$this->id=$id;$this->goals=$goals;}public function getGoals(){return $this->goals;}};};
            $m=(object)array('id'=>(int)$row['id'],'type'=>$row['spieltyp'],'cupName'=>$row['pokalname'],'cupRoundName'=>$row['pokalrunde'],
                'decisionType'=>$snapshot['decision'],'shootoutHomeGoals'=>$snapshot['home_penalties'],'shootoutGuestGoals'=>$snapshot['away_penalties'],
                'homeTeam'=>$team((int)$row['home_verein'],(int)$snapshot['home_goals']),'guestTeam'=>$team((int)$row['gast_verein'],(int)$snapshot['away_goals']));
            self::onMatch((object)array('db'=>$db,'match'=>$m,'museum'=>$snapshot));
        } elseif($type==='building.completed.v1') {
            $id=(int)($payload['club_id']??0);if($id<1)return;
            $manager=self::one($db,'SELECT nick FROM user WHERE id='.(int)($payload['user_id']??0));
            self::record($db,$id,'building:'.($payload['event_key']??sha1(self::json($payload))),'memory','Bauprojekt abgeschlossen',array(
                'description'=>$payload['building_name']??'Stadionausbau','event_date'=>(int)($payload['completed_at']??$payload['occurred_at']),
                'manager_id'=>(int)($payload['user_id']??0),'manager_name'=>$manager['nick']??''));
        }
    }
    public static function importCupFinals($db) {
        // Only completed FTG finals with a documented winner and event-time managers.
        $rows=self::rows($db,"SELECT id FROM spiel WHERE berechnet='1' AND spieltyp='Pokalspiel' AND pokalrunde='Finale' ORDER BY datum,id");
        foreach($rows as $ref){$row=self::matchRow($db,$ref['id']);
            $winner=self::winner((int)$row['home_verein'],(int)$row['gast_verein'],(int)$row['home_tore'],(int)$row['gast_tore'],(int)$row['home_penalty_goals'],(int)$row['gast_penalty_goals']);
            if(!$winner)continue;
            $side=$winner===(int)$row['home_verein']?'home':'gast';$managerId=(int)$row[$side.'_user_id'];
            $manager=self::one($db,'SELECT nick FROM user WHERE id='.$managerId);
            $data=array('manager_id'=>$managerId,'manager_name'=>$manager['nick']??'','season_id'=>(int)$row['saison_id'],'season_name'=>$row['season_name'],
                'event_date'=>(int)$row['datum'],'match_id'=>(int)$row['id'],'description'=>$row['home_name'].' '.$row['home_tore'].':'.$row['gast_tore'].' '.$row['away_name'],'stadium'=>$row['stadium_name'],'source'=>'completed_final');
            if((int)$row['home_penalty_goals']!==(int)$row['gast_penalty_goals'])$data['description'].=' ('.$row['home_penalty_goals'].':'.$row['gast_penalty_goals'].' i. E.)';
            $data['replay']=self::rows($db,'SELECT minute,goals,custom_text FROM matchreport WHERE match_id='.(int)$row['id'].' ORDER BY minute,id');
            self::trophy($db,$winner,'cup:'.$row['id'],$row['pokalname'],$data);
        }
    }

    public static function saveAsset($db,$key,$path,$category) {
        if($path!=='' && self::safeAsset($path)==='')throw new InvalidArgumentException('Invalid local trophy asset.');
        if(!in_array($category,array('National','International','Supercups','Jugend','Reserve'),true))throw new InvalidArgumentException('Invalid category.');
        $stmt=$db->connection->prepare('UPDATE club_museum_assets SET asset_path=?,category=? WHERE competition_id=?');
        $stmt->bind_param('sss',$path,$category,$key);$stmt->execute();$stmt->close();
    }
    public static function captureTransfer($db,$p) {
        $out=array();foreach(array('buyer','seller') as $side){$id=(int)($p[$side.'_club_id']??0);if($id<1)continue;
            $manager=self::one($db,'SELECT nick FROM user WHERE id='.(int)($p[$side.'_user_id']??0));
            $season=self::one($db,'SELECT S.id,S.name FROM saison S JOIN verein V ON V.liga_id=S.liga_id WHERE V.id='.$id." AND S.beendet='0' ORDER BY S.id DESC LIMIT 1");
            $out[$side]=array('manager_name'=>$manager['nick']??'','manager_id'=>(int)($p[$side.'_user_id']??0),'season_id'=>(int)($season['id']??0),'season_name'=>$season['name']??'','event_date'=>getNowAsTimestamp());
        }return $out;
    }
    public static function youthSeason($db,$leagueId,$seasonId,$rows) {
        if(!self::ready($db)||!count($rows))return;
        $league=self::one($db,'SELECT name FROM youth_league WHERE id='.(int)$leagueId);
        $season=self::one($db,'SELECT name FROM saison WHERE id='.(int)$seasonId);
        foreach($rows as $row){if((int)$row['played']<1)continue;
            $data=array('season_id'=>(int)$seasonId,'season_name'=>$season['name']??'','rank'=>(int)$row['rank'],'category'=>'Jugend',
                'description'=>($league['name']??'Jugendliga').' · Platz '.$row['rank'],
                'statistics'=>array('Spiele'=>$row['played'],'Siege'=>$row['wins'],'Remis'=>$row['draws'],'Niederlagen'=>$row['losses'],'Tore'=>$row['goals_for'],'Gegentore'=>$row['goals_against']));
            self::record($db,(int)$row['verein_id'],'youth-season:'.$leagueId.':'.$seasonId,'season','Jugendsaison '.($season['name']??''),$data);
            if((int)$row['rank']===1)self::trophy($db,(int)$row['verein_id'],'youth-title:'.$leagueId.':'.$seasonId,($league['name']??'Jugendliga').' · Jugend',$data);
        }
    }

}
