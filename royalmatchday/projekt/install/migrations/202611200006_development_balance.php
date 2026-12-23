<?php
final class DevelopmentBalanceMigration202611200006 {
    public static function up(DbConnection $db): void {
        $columns=$db->connection->query("SHOW COLUMNS FROM player_individual_training");
        if (!$columns) throw new RuntimeException($db->connection->error);
        $existing=array_column($columns->fetch_all(MYSQLI_ASSOC),'Field');
        $columns->free();
        $changes=[];
        if (!in_array('consumed_cost',$existing,true)) $changes[]='ADD COLUMN consumed_cost BIGINT UNSIGNED NULL DEFAULT NULL';
        if (!in_array('billing_team_id',$existing,true)) $changes[]='ADD COLUMN billing_team_id INT UNSIGNED NULL DEFAULT NULL';
        if ($changes && !$db->connection->query("ALTER TABLE player_individual_training ".implode(', ',$changes))) {
            throw new RuntimeException($db->connection->error);
        }
    }
}
