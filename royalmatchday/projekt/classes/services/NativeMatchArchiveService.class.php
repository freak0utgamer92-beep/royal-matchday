<?php
/** Verified private-file archive. Off by default; never archives a running match. */
final class NativeMatchArchiveService {
    const TABLE='native_match_archive';
    const MAX_BYTES=134217728;
    private static function query(mysqli $sql,$query,$mode=MYSQLI_STORE_RESULT){$r=$sql->query($query,$mode);if($r===false)throw new RuntimeException('Matcharchiv SQL fehlgeschlagen: '.$sql->error);return $r;}
    public static function enabled(){return (int)getConfig('sim_native_archive_enabled',0)===1;}
    private static function installed(DbConnection $db) {
        $r=self::query($db->connection,"SHOW TABLES LIKE 'native_match_archive'");$ok=$r && $r->num_rows>0;if($r)$r->free();return $ok;
    }
    private static function directory() {
        $path=trim((string)getConfig('sim_native_archive_directory',''));
        if($path==='' || strpos($path,"\0")!==false || strpos($path,'://')!==false || !preg_match('/^(?:[A-Za-z]:[\\\\\/]|\/)/',$path))
            throw new RuntimeException('Privates Matcharchiv: absolutes Verzeichnis außerhalb des Webverzeichnisses konfigurieren.');
        $resolved=realpath($path);if($resolved===false || !is_dir($resolved))throw new RuntimeException('Privates Matcharchiv-Verzeichnis fehlt.');
        $normal=function($value){return strtolower(rtrim(str_replace('\\','/',$value),'/')).'/';};
        foreach(array(BASE_FOLDER,$_SERVER['DOCUMENT_ROOT']??'') as $root)if($root!=='' && realpath($root)!==false)
            if(strpos($normal($resolved),$normal(realpath($root)))===0)throw new RuntimeException('Matcharchiv darf nicht im Webverzeichnis liegen.');
        return $resolved;
    }
    public static function archiveExpired(DbConnection $db,$now=null,$limit=null) {
        if(!self::enabled())return array('archived'=>0,'enabled'=>false);
        if(!self::installed($db))throw new RuntimeException('Migration für das private Matcharchiv fehlt. Keine Rohdaten wurden gelöscht.');
        $engines=self::query($db->connection,"SELECT table_name,engine FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('standard_match_event','matchreport','match_runtime_state_v21','native_match_archive')");$transactional=0;while($table=$engines->fetch_assoc()){if(strtolower($table['engine'])!=='innodb')throw new RuntimeException('Matcharchiv benötigt InnoDB für alle Archivtabellen.');$transactional++;}$engines->free();if($transactional!==4)throw new RuntimeException('Matcharchiv-Tabellen fehlen.');
        $dir=self::directory();if(!is_writable($dir))throw new RuntimeException('Privates Matcharchiv ist nicht beschreibbar.');
        $days=max(1,min(30,(int)getConfig('sim_native_archive_after_days',1)));
        $cutoff=($now??time())-$days*86400;$limit=max(1,min(200,(int)($limit??getConfig('sim_native_archive_batch_size',50))));
        $columns=self::query($db->connection,"SHOW COLUMNS FROM spiel LIKE 'live_presentation_finished'");$hasPresentation=$columns->num_rows>0;$columns->free();
        $presentationGuard=$hasPresentation?' AND (COALESCE(M.live_presentation_started_at,0)=0 OR M.live_presentation_finished=1)':'';
        $r=self::query($db->connection,'SELECT M.id FROM spiel M WHERE M.berechnet=\'1\' AND M.blocked=\'0\' AND M.datum>0 AND M.datum<'.(int)$cutoff.$presentationGuard.
            ' AND EXISTS (SELECT 1 FROM standard_match_event E WHERE E.match_id=M.id) AND NOT EXISTS (SELECT 1 FROM native_match_archive A WHERE A.match_id=M.id) ORDER BY M.id LIMIT '.$limit);
        $ids=array();while($row=$r->fetch_assoc())$ids[]=(int)$row['id'];$r->free();
        $done=0;$started=microtime(true);foreach($ids as $id){if(microtime(true)-$started>15)break;if(self::archiveOne($db,$id,(int)$cutoff,$dir))$done++;}
        return array('archived'=>$done,'enabled'=>true,'candidate_count'=>count($ids),'batch_limit'=>$limit,'retention_days'=>$days);
    }
    private static function archiveOne(DbConnection $db,$id,$cutoff,$dir) {
        $sql=$db->connection;$tmp=null;$gz=null;$file=null;if(!$sql->begin_transaction())throw new RuntimeException('Archivtransaktion konnte nicht beginnen.');
        try {
            $r=self::query($sql,'SELECT * FROM spiel WHERE id='.(int)$id.' FOR UPDATE');$match=$r->fetch_assoc();$r->free();
            if(!$match || (int)$match['berechnet']!==1 || (int)$match['blocked']!==0 || (int)$match['datum']>$cutoff){$sql->rollback();return false;}
            if((int)($match['live_presentation_started_at']??0)>0 && empty($match['live_presentation_finished'])){$sql->rollback();return false;}
            $r=self::query($sql,'SELECT * FROM match_runtime_state_v21 WHERE match_id='.(int)$id.' FOR UPDATE');$runtime=$r->fetch_assoc();$r->free();
            $r=self::query($sql,'SELECT match_id FROM native_match_archive WHERE match_id='.(int)$id.' FOR UPDATE');$alreadyArchived=$r->fetch_assoc();$r->free();
            if($alreadyArchived){$sql->rollback();return false;}
            $tmp=tempnam($dir,'.match-');if($tmp===false)throw new RuntimeException('Archivdatei konnte nicht vorbereitet werden.');@chmod($tmp,0600);
            $gz=gzopen($tmp,'wb6');if(!$gz)throw new RuntimeException('Archivdatei konnte nicht geöffnet werden.');$bytes=0;$events=0;$reports=0;
            $write=function(array $value)use(&$bytes,$gz){$line=json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
                $bytes+=strlen($line);if($bytes>self::MAX_BYTES || gzwrite($gz,$line)!==strlen($line))throw new RuntimeException('Archiv ist zu groß oder unvollständig. Rohdaten bleiben erhalten.');};
            $write(array('kind'=>'manifest','format'=>1,'match_id'=>(int)$id,'match'=>$match));
            if($runtime)$write(array('kind'=>'runtime','row'=>$runtime));
            foreach(array('standard_match_event'=>'event','matchreport'=>'public_report') as $table=>$kind) {
                $r=self::query($sql,'SELECT * FROM '.$table.' WHERE match_id='.(int)$id.' ORDER BY '.($kind==='event'?'event_id':'id'),MYSQLI_USE_RESULT);
                try{while($row=$r->fetch_assoc()){$write(array('kind'=>$kind,'row'=>$row));if($kind==='event')$events++;else $reports++;}}finally{$r->free();}
            }
            if(!$events)throw new RuntimeException('Keine Rohereignisse vorhanden; Archivierung abgebrochen.');
            gzclose($gz);$gz=null;$sha=hash_file('sha256',$tmp);$name='match-'.(int)$id.'-'.$sha.'.jsonl.gz';$file=$dir.DIRECTORY_SEPARATOR.$name;
            if(!rename($tmp,$file))throw new RuntimeException('Archiv konnte nicht atomar abgeschlossen werden.');$tmp=null;
            $meta=array('match_id'=>(int)$id,'filename'=>$name,'sha256'=>$sha,'event_count'=>$events,'report_count'=>$reports,'uncompressed_bytes'=>$bytes);
            $verified=0;foreach(self::readFile($file,$meta) as $item)if($item['kind']==='event')$verified++;
            if($verified!==$events)throw new RuntimeException('Archivprüfung unvollständig. Rohdaten bleiben erhalten.');
            $escaped=$sql->real_escape_string($name);
            self::query($sql,"INSERT INTO native_match_archive (match_id,filename,sha256,event_count,report_count,uncompressed_bytes,created_at) VALUES (".(int)$id.",'$escaped','$sha',$events,$reports,$bytes,".time().")");
            self::query($sql,'DELETE FROM standard_match_event WHERE match_id='.(int)$id);
            self::query($sql,'DELETE FROM match_runtime_state_v21 WHERE match_id='.(int)$id);
            self::query($sql,'DELETE FROM matchreport WHERE match_id='.(int)$id);
            if(!$sql->commit())throw new RuntimeException('Archivtransaktion konnte nicht bestätigt werden.');return true;
        } catch(Throwable $e){if($gz)gzclose($gz);if($tmp && is_file($tmp))unlink($tmp);$sql->rollback();throw $e;}
    }
    private static function readFile($file,array $meta) {
        if(!is_file($file) || !hash_equals($meta['sha256'],hash_file('sha256',$file)))throw new RuntimeException('Matcharchiv fehlt oder ist beschädigt.');
        $gz=gzopen($file,'rb');if(!$gz)throw new RuntimeException('Matcharchiv nicht lesbar.');$bytes=0;$events=0;$reports=0;$manifest=false;$last=0;
        try {while(!gzeof($gz)) {
            $line=gzgets($gz,self::MAX_BYTES+1);if($line===false)break;$bytes+=strlen($line);
            if($bytes>self::MAX_BYTES || substr($line,-1)!=="\n")throw new RuntimeException('Matcharchiv überschreitet die Lesegrenze oder ist unvollständig.');
            $item=json_decode($line,true,512,JSON_THROW_ON_ERROR);$kind=$item['kind']??'';
            if(!$manifest){if($kind!=='manifest' || (int)($item['match_id']??0)!==(int)$meta['match_id'] || ($item['format']??0)!==1)throw new RuntimeException('Falsches Matcharchiv.');$manifest=true;}
            elseif($kind==='event'){$row=$item['row'];if((int)$row['match_id']!==(int)$meta['match_id'] || (int)$row['event_id']<=$last)throw new RuntimeException('Ungeordnetes Matcharchiv.');$last=(int)$row['event_id'];$events++;}
            elseif($kind==='public_report')$reports++;
            yield $item;
        }
        if(!$manifest || $events!==(int)$meta['event_count'] || $reports!==(int)$meta['report_count'] || $bytes!==(int)$meta['uncompressed_bytes'])throw new RuntimeException('Matcharchiv ist nicht vollständig.');
        } finally {gzclose($gz);}
    }
    public static function rows(DbConnection $db,$matchId,$kind='event') {
        if(!self::installed($db))return;
        $r=self::query($db->connection,'SELECT * FROM native_match_archive WHERE match_id='.(int)$matchId);$meta=$r->fetch_assoc();$r->free();if(!$meta)return;
        if(!preg_match('/^match-'.(int)$matchId.'-[a-f0-9]{64}\.jsonl\.gz$/',$meta['filename']))throw new RuntimeException('Ungültiger Archivpfad.');
        $file=self::directory().DIRECTORY_SEPARATOR.$meta['filename'];
        foreach(self::readFile($file,$meta) as $item)if($item['kind']===$kind)yield $item['row'];
    }
}
