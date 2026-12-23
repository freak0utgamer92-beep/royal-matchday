<?php
/** One verified malformed template. No broad rewrite or category changes. */
final class TickerV2FinalEditorialRepairService {
    const MIGRATION='202610040002';
    public static function migrate(DbConnection $db) {
        if(DatabaseMigrationService::shouldBlockRuntimeDdl($db))throw new LogicException('Editorial repair requires an explicit migration context');
        $sql=$db->connection;
        $before='Ausergewöhnlich! Nach der Flanke von {sp2} hat {sp1} kein Problem, volley scharf ins Netz zu bringen ein Tor, das die Massen begeistert!';
        $after='Außergewöhnlich! Nach der Flanke von {sp2} nimmt {sp1} den Ball volley und trifft ins Netz!';
        $sql->query('CREATE TABLE IF NOT EXISTS ticker_v2_editorial_backup (migration_id VARCHAR(20) NOT NULL,text_id INT NOT NULL,category VARCHAR(160) NOT NULL,before_text TEXT NOT NULL,after_text TEXT NOT NULL,before_sha256 CHAR(64) NOT NULL,after_sha256 CHAR(64) NOT NULL,changed_at INT NOT NULL,PRIMARY KEY(migration_id,text_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $sql->begin_transaction();
        try {
            $escaped=$sql->real_escape_string($before);$replacement=$sql->real_escape_string($after);
            $rows=$sql->query("SELECT id,aktion FROM spiel_text WHERE BINARY nachricht='$escaped' FOR UPDATE");
            while($row=$rows->fetch_assoc()) {
                $id=(int)$row['id'];$category=$sql->real_escape_string($row['aktion']);
                $sql->query("INSERT IGNORE INTO ticker_v2_editorial_backup VALUES ('".self::MIGRATION."',$id,'$category','$escaped','$replacement','".hash('sha256',$before)."','".hash('sha256',$after)."',".time().")");
                $sql->query("UPDATE spiel_text SET nachricht='$replacement' WHERE id=$id AND BINARY nachricht='$escaped'");
            }
            $rows->free();$sql->commit();
        } catch(Throwable $e) {$sql->rollback();throw $e;}
    }
}
