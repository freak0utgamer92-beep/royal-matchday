<?php
/** Bounded editorial correction: exact category + old content, never ordinal DB IDs. */
class TickerV2EditorialRepairService {
    const MIGRATION = '202610040001';
    const BACKUP_TABLE = 'ticker_v2_editorial_backup';
    public static function changes() {
        return array(
            array('category'=>'Pass_daneben','before'=>'{sp1} wählt einen zu langen Pass und der Ball geht weit am Ziel vorbei. Die gegnerische Abwehr freut sich über den Geschenktes!','after'=>'{sp1} spielt den Ball, doch das Zuspiel erreicht sein Ziel nicht.'),
            array('category'=>'Pass_daneben','before'=>'{sp1} mit einem Imitationspass, aber der trifft weder seinen Mitspieler noch die Linie und wird sofort von der gegnerischen Defensive abgefangen.','after'=>'{sp1} versucht das Zuspiel, doch die gegnerische Defensive fängt den Ball ab.'),
            array('category'=>'Pass_daneben','before'=>'{sp1} spielt einen harmlosen Pass, der die Zeit für den Gegner annimiert. Leichtsinnige Aktion!','after'=>'{sp1} spielt den Ball. Die gegnerische Defensive fängt das Zuspiel ab.'),
            array('category'=>'Torschuss_kein_Tor_Block','before'=>'Wow, was für eine Szene! {sp1} zielt aus der Distanz, doch sein Schuss wird von {sp2} heroisch abgeblockt. Der nächste Angriff folgt!','after'=>'{sp1} kommt zum Abschluss, doch {sp2} blockt den Schuss.'),
        );
    }
    public static function migrate(DbConnection $db) {
        if(DatabaseMigrationService::shouldBlockRuntimeDdl($db))throw new LogicException('Editorial repair requires an explicit migration context');
        $sql=$db->connection;
        $sql->query("CREATE TABLE IF NOT EXISTS ".self::BACKUP_TABLE." (migration_id VARCHAR(20) NOT NULL,text_id INT NOT NULL,category VARCHAR(160) NOT NULL,before_text TEXT NOT NULL,after_text TEXT NOT NULL,before_sha256 CHAR(64) NOT NULL,after_sha256 CHAR(64) NOT NULL,changed_at INT NOT NULL,PRIMARY KEY(migration_id,text_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $sql->begin_transaction();
        try {
            foreach(self::changes() as $change) {
                $category=$sql->real_escape_string($change['category']);
                $before=$sql->real_escape_string($change['before']);
                $after=$sql->real_escape_string($change['after']);
                $result=$sql->query("SELECT id,nachricht FROM spiel_text WHERE aktion='$category' AND BINARY nachricht='$before' FOR UPDATE");
                while($row=$result->fetch_assoc()) {
                    $id=(int)$row['id'];
                    $beforeHash=hash('sha256',$row['nachricht']);$afterHash=hash('sha256',$change['after']);
                    $sql->query("INSERT IGNORE INTO ".self::BACKUP_TABLE." (migration_id,text_id,category,before_text,after_text,before_sha256,after_sha256,changed_at) VALUES ('".self::MIGRATION."',$id,'$category','$before','$after','$beforeHash','$afterHash',".time().")");
                    $sql->query("UPDATE spiel_text SET nachricht='$after' WHERE id=$id AND BINARY nachricht='$before'");
                }
                $result->free();
            }
            $sql->commit();
        } catch(Throwable $e) { $sql->rollback(); throw $e; }
    }
}

