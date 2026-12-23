<?php

return static function (DbConnection $db): void {
    if (!DatabaseMigrationService::isMigrationApplied($db,'202611260006')) {
        throw new RuntimeException('Bitte zuerst Migration 202611260006 für die Mitarbeiterzentrale anwenden.');
    }
    $conn=$db->connection;
    if (!$conn->query("SHOW COLUMNS FROM staff_member LIKE 'staff_profile'")->fetch_assoc()) {
        $conn->query('ALTER TABLE staff_member ADD staff_profile JSON NULL');
    }
    $conn->query("CREATE TABLE IF NOT EXISTS staff_center_career (
        staff_id INT UNSIGNED NOT NULL,
        season_id INT UNSIGNED NOT NULL,
        score TINYINT UNSIGNED NOT NULL,
        recorded_at INT UNSIGNED NOT NULL,
        PRIMARY KEY (staff_id,season_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $catalog=require BASE_FOLDER.'/content/staff-center-catalog.php';
    $add=$conn->prepare("INSERT IGNORE INTO staff_center_role(role_code,min_salary,max_salary) VALUES (?,?,?)");
    foreach (['loan_coordinator','contract_analyst','travel_coordinator'] as $code) {
        $add->execute([$code,$catalog['positions'][$code][2],$catalog['positions'][$code][3]]);
    }
    $add->close();
    $conn->query("UPDATE staff_center_role SET min_salary=45000,max_salary=220000
        WHERE role_code='contract_manager' AND min_salary=20000 AND max_salary=200000");
    $conn->query("UPDATE staff_center_settings SET value='39' WHERE setting='large_limit' AND value='36'");
    $update=$conn->prepare('UPDATE staff_member SET staff_profile=? WHERE id=? AND staff_profile IS NULL');
    $last=0;
    do {
        $people=$conn->query("SELECT * FROM staff_member WHERE staff_profile IS NULL AND id>$last ORDER BY id LIMIT 250")->fetch_all(MYSQLI_ASSOC);
        foreach ($people as $person) {
            $last=(int)$person['id'];
            $update->execute([json_encode(StaffCenterProfiles::create($person),JSON_THROW_ON_ERROR),$last]);
        }
    } while ($people);
    $update->close();
};

