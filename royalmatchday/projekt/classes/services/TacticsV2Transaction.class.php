<?php
/** Serialize an authorized command's existing row writes, snapshots and command revision. */
final class TacticsV2Transaction {
    private static bool $_active = false;

    public static function isActive(?DbConnection $db = null): bool {
        return self::$_active;
    }

    public static function run(DbConnection $db, string $table, int $id, callable $work, bool $beforeKickoff=false) {
        if(!($db->connection instanceof mysqli))return $work();
        if(!in_array($table,array('spiel','youthmatch'),true))throw new LogicException('Invalid tactical command table');
        self::$_active = true;
        $db->connection->begin_transaction();
        try {
            if($id>0) {
                $result=$db->connection->query('SELECT * FROM `'.$table.'` WHERE id='.(int)$id.' FOR UPDATE');
                $row=$result->fetch_assoc();$result->free();
                if(!$row)throw new ApplicationValidationException('Das Spiel ist nicht mehr verfügbar.');
                if($beforeKickoff && ($table==='spiel' ? !empty($row['minutes']) || ($row['berechnet']??'0')==='1' : ($row['simulated']??'0')==='1'))
                    throw new ApplicationValidationException('Das Spiel hat inzwischen begonnen. Bitte die Live-Taktik verwenden.');
            }
            $value=$work();
            $db->connection->commit();
            return $value;
        } catch(Throwable $e) {
            $db->connection->rollback();
            throw $e;
        } finally {
            self::$_active = false;
        }
    }
}
