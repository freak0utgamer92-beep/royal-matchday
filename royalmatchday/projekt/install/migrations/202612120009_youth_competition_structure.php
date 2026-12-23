<?php

return static function (DbConnection $db): void {
    YouthLeagueDataService::ensureSchema($db);
    $query=static fn($sql,$args=[])=>RmdSpotlightService::query($db,$sql,$args);
    foreach (['rmd_code'=>'VARCHAR(20) NULL UNIQUE','rmd_capacity'=>'SMALLINT UNSIGNED NULL'] as $column=>$definition) {
        if (!$query("SHOW COLUMNS FROM youth_league WHERE Field=?",[$column])) {
            $query("ALTER TABLE youth_league ADD COLUMN $column $definition");
        }
    }
    TrainingCenterService::atomic($db,static function()use($query) {
        foreach (RmdYouthCompetitionPlan::profiles() as $profile) {
            if ($query('SELECT id FROM youth_league WHERE rmd_code=?',[$profile['code']])) continue;
            $existing=$query('SELECT id FROM youth_league WHERE land=? AND level=? AND name IN (?,?) ORDER BY id',
                [$profile['land'],$profile['level'],$profile['name'],$profile['alias']]);
            if (count($existing)>1) throw new DomainException('Mehrdeutige vorhandene Jugendliga: '.$profile['land'].' · '.$profile['name']);
            if ($existing) {
                $id=(int)$existing[0]['id'];
                $query('UPDATE youth_league SET rmd_code=?,rmd_capacity=?,name=?,promote_up_count=?,relegate_down_count=? WHERE id=?',
                    [$profile['code'],$profile['capacity'],$profile['name'],$profile['up'],$profile['down'],$id]);
            } else {
                $query('INSERT INTO youth_league (land,name,level,sort_order,rmd_code,rmd_capacity,promote_up_count,relegate_down_count) VALUES (?,?,?,?,?,?,?,?)',
                    [$profile['land'],$profile['name'],$profile['level'],$profile['level'],$profile['code'],$profile['capacity'],$profile['up'],$profile['down']]);
                $id=(int)$query('SELECT LAST_INSERT_ID() id')[0]['id'];
            }
            if ($profile['level']===1) $query("INSERT INTO youth_tabelle_markierung
                (youth_league_id,bezeichnung,farbe,platz_von,platz_bis) SELECT ?, 'Meister', '#2563EB', 1, 1
                WHERE NOT EXISTS (SELECT 1 FROM youth_tabelle_markierung WHERE youth_league_id=? AND bezeichnung='Meister')",[$id,$id]);
            if ($profile['up']) $query("INSERT INTO youth_tabelle_markierung
                (youth_league_id,bezeichnung,farbe,platz_von,platz_bis) SELECT ?, 'Aufstieg', '#22C55E', 1, ?
                WHERE NOT EXISTS (SELECT 1 FROM youth_tabelle_markierung WHERE youth_league_id=? AND bezeichnung='Aufstieg')",[$id,$profile['up'],$id]);
            if ($profile['down']) $query("INSERT INTO youth_tabelle_markierung
                (youth_league_id,bezeichnung,farbe,platz_von,platz_bis) SELECT ?, 'Abstieg', '#EF4444', ?, ?
                WHERE NOT EXISTS (SELECT 1 FROM youth_tabelle_markierung WHERE youth_league_id=? AND bezeichnung='Abstieg')",
                [$id,$profile['capacity']-$profile['down']+1,$profile['capacity'],$id]);
        }
    });
};
