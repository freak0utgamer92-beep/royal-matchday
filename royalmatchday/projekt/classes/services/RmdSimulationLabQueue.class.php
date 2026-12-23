<?php

require_once __DIR__.'/RmdSimulationLab.class.php';

final class RmdSimulationLabQueue {
    private const TABLE = 'rmd_simulation_lab_run';

    public static function ready(DbConnection $db): bool {
        return (bool)$db->queryRows("SHOW TABLES LIKE 'rmd_simulation_lab_run'");
    }

    private static function query(DbConnection $db,string $sql,array $parameters): array {
        $statement = $db->connection->prepare($sql);
        try {
            if ($parameters) $statement->bind_param(str_repeat('s',count($parameters)),...$parameters);
            $statement->execute();
            $result = $statement->get_result();
            return $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
        } finally {
            $statement->close();
        }
    }

    private static function encode(array $run): string {
        return json_encode($run,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public static function create(DbConnection $db,int $admin,array $run): array {
        if (array_intersect($run['analysis'],['categories','texts','diagnose'])) {
            $inventory = RmdLabCoverage::inventory($db);
            $run['inventory'] = hash('sha256',serialize($inventory));
            self::query($db,'INSERT IGNORE INTO rmd_simulation_lab_inventory VALUES (?,?)',[$run['inventory'],self::encode($inventory)]);
        }
        self::query($db,'INSERT INTO '.self::TABLE.' VALUES (?,?,?,?,?,?)',
            [$run['id'],$admin,$run['status'],$run['created'],$run['created'],self::encode($run)]);
        return $run;
    }

    public static function read(DbConnection $db,int $admin,string $id): array {
        $row = self::query($db,'SELECT payload,status FROM '.self::TABLE.' WHERE id=? AND admin_id=?',[$id,$admin])[0] ?? null;
        if (!$row) throw new InvalidArgumentException('Dieser Testlauf ist für dein Adminkonto nicht verfügbar.');
        return array_replace(json_decode($row['payload'],true,512,JSON_THROW_ON_ERROR),['status'=>$row['status']]);
    }

    public static function inventory(DbConnection $db,array $run): array {
        $row = self::query($db,'SELECT payload FROM rmd_simulation_lab_inventory WHERE fingerprint=?',[$run['inventory']??''])[0] ?? null;
        if (!$row) throw new InvalidArgumentException('Für diesen Lauf ist kein Textbestand archiviert.');
        return json_decode($row['payload'],true,512,JSON_THROW_ON_ERROR);
    }

    public static function latest(DbConnection $db,int $admin): ?array {
        $row = self::query($db,'SELECT id FROM '.self::TABLE.' WHERE admin_id=? ORDER BY created_at DESC,id DESC LIMIT 1',[$admin])[0] ?? null;
        return $row ? self::read($db,$admin,$row['id']) : null;
    }

    public static function archives(DbConnection $db,int $admin): array {
        // Keep the large run payloads out of the database sort.
        $rows = self::query($db,"SELECT recent.id,recent.created_at,JSON_UNQUOTE(JSON_EXTRACT(R.payload,'$.scenario')) AS scenario,
            JSON_UNQUOTE(JSON_EXTRACT(R.payload,'$.mode')) AS mode,CAST(JSON_EXTRACT(R.payload,'$.done') AS UNSIGNED) AS games
            FROM (SELECT id,created_at FROM ".self::TABLE."
                WHERE admin_id=? AND status='complete' ORDER BY created_at DESC,id DESC LIMIT 25) recent
            JOIN ".self::TABLE." R ON R.id=recent.id",[$admin]);
        usort($rows,static fn($a,$b)=>($b['created_at']<=>$a['created_at']) ?: strcmp($b['id'],$a['id']));
        return $rows;
    }

    public static function control(DbConnection $db,int $admin,string $id,string $action): array {
        $status = ['pause'=>'paused','resume'=>'running','cancel'=>'cancelled'][$action];
        self::read($db,$admin,$id);
        self::query($db,"UPDATE ".self::TABLE." SET status=?,updated_at=? WHERE id=? AND admin_id=? AND status IN ('running','paused')",
            [$status,time(),$id,$admin]);
        return self::read($db,$admin,$id);
    }

    public static function advance(WebSoccer $website,DbConnection $db,int $admin,string $id): array {
        if (!preg_match('/^[a-f0-9]{16}$/D',$id)) throw new InvalidArgumentException('Ungültiger Testlauf.');
        $key = 'rmd-lab:'.$id;
        $locked = (int)(self::query($db,'SELECT GET_LOCK(?,0) AS acquired',[$key])[0]['acquired']??0)===1;
        if (!$locked) return self::read($db,$admin,$id);
        try {
            $run = self::read($db,$admin,$id);
            if ($run['status']!=='running') return $run;
            try {
                $run = RmdSimulationLab::step($website,$run,40,$db);
            } catch (Throwable $failure) {
                self::query($db,"UPDATE ".self::TABLE." SET status='failed',updated_at=? WHERE id=? AND admin_id=? AND status='running'",
                    [time(),$id,$admin]);
                throw $failure;
            }
            self::query($db,"UPDATE ".self::TABLE." SET payload=?,updated_at=?,
                status=IF(status='running',?,status) WHERE id=? AND admin_id=? AND status IN ('running','paused')",
                [self::encode($run),time(),$run['status'],$id,$admin]);
            if ($run['status']==='complete') {
                self::query($db,"UPDATE ".self::TABLE." SET status='complete' WHERE id=? AND admin_id=? AND status='paused'",[$id,$admin]);
            }
            return self::read($db,$admin,$id);
        } finally {
            self::query($db,'SELECT RELEASE_LOCK(?)',[$key]);
        }
    }

    public static function dispatch(WebSoccer $website,DbConnection $db): void {
        if (!self::ready($db)) return;
        $row = self::query($db,"SELECT id,admin_id FROM ".self::TABLE." WHERE status='running' ORDER BY updated_at,id LIMIT 1",[])[0] ?? null;
        if (!$row) return;
        $deadline = microtime(true)+6;
        $previous = -1;
        do {
            $run = self::advance($website,$db,(int)$row['admin_id'],$row['id']);
            if ($run['done']===$previous) break;
            $previous = $run['done'];
        } while ($run['status']==='running' && microtime(true)<$deadline);
    }
}

