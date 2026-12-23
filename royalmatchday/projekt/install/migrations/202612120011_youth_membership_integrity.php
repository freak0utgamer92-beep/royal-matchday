<?php

return static function (DbConnection $db): void {
    $query=static fn($sql,$args=[])=>RmdSpotlightService::query($db,$sql,$args);
    $rows=$query("SELECT M.id,M.verein_id,M.youth_league_id,M.saison_id,C.id cycle_id,
        (EXISTS (SELECT 1 FROM youthmatch Y WHERE Y.youth_league_id=M.youth_league_id
            AND Y.youth_saison_id=M.saison_id AND (Y.home_team_id=M.verein_id OR Y.guest_team_id=M.verein_id))
         OR EXISTS (SELECT 1 FROM youth_league_standings T WHERE T.youth_league_id=M.youth_league_id
            AND T.saison_id=M.saison_id AND T.verein_id=M.verein_id AND (T.played>0 OR T.points<>0))) protected_row
        FROM youth_league_membership M LEFT JOIN saison S ON S.id=M.saison_id
        LEFT JOIN season_cycle C ON C.id=S.season_cycle_id ORDER BY M.id");
    $groups=$conflicts=$remove=[];
    foreach ($rows as $row) {
        if ((int)$row['cycle_id']<1 || (int)$row['verein_id']<1) {
            $conflicts[]='Zuordnung '.$row['id'].' ohne gültige Spielweltsaison oder Mannschaft';
            continue;
        }
        $groups[$row['cycle_id'].':'.$row['verein_id']][]=$row;
    }
    foreach ($groups as $key=>$duplicates) {
        if (count($duplicates)<2) continue;
        $protected=array_values(array_filter($duplicates,static fn($row)=>(bool)$row['protected_row']));
        if (count($protected)>1 || (!$protected && count(array_unique(array_column($duplicates,'youth_league_id')))>1)) {
            $conflicts[]='Saison/Mannschaft '.$key.' · Zuordnungen '.implode(', ',array_column($duplicates,'id'));
            continue;
        }
        $keep=$protected[0]['id']??$duplicates[0]['id'];
        foreach ($duplicates as $row) if ($row['id']!==$keep) $remove[]=$row['id'];
    }
    if ($conflicts) throw new DomainException('Jugendliga-Zuordnungen vor der Migration klären. '.implode(' | ',array_slice($conflicts,0,20)));

    if (!$query("SHOW COLUMNS FROM youth_league_membership WHERE Field='season_cycle_id'")) {
        $query('ALTER TABLE youth_league_membership ADD COLUMN season_cycle_id INT UNSIGNED NULL');
    }
    TrainingCenterService::atomic($db,static function()use($db,$query,$remove) {
        foreach ($remove as $id) {
            RmdSpotlightService::query($db,"DELETE M FROM youth_league_membership M WHERE M.id=?
                AND NOT EXISTS (SELECT 1 FROM youthmatch Y WHERE Y.youth_league_id=M.youth_league_id
                    AND Y.youth_saison_id=M.saison_id AND (Y.home_team_id=M.verein_id OR Y.guest_team_id=M.verein_id))
                AND NOT EXISTS (SELECT 1 FROM youth_league_standings T WHERE T.youth_league_id=M.youth_league_id
                    AND T.saison_id=M.saison_id AND T.verein_id=M.verein_id AND (T.played>0 OR T.points<>0))",
                [$id],$deleted);
            if ($deleted!==1) throw new DomainException('Zuordnung '.$id.' hat sich während der Migration geändert. Bitte erneut prüfen.');
        }
        $query('UPDATE youth_league_membership M JOIN saison S ON S.id=M.saison_id
            SET M.season_cycle_id=S.season_cycle_id WHERE M.season_cycle_id IS NULL');
    });
    if (!$query("SHOW INDEX FROM saison WHERE Key_name='uq_rmd_youth_season_cycle'")) {
        $query('ALTER TABLE saison ADD UNIQUE KEY uq_rmd_youth_season_cycle (id,season_cycle_id)');
    }
    if (!$query("SHOW INDEX FROM youth_league_membership WHERE Key_name='uq_rmd_youth_cycle_team'")) {
        $query('ALTER TABLE youth_league_membership MODIFY season_cycle_id INT UNSIGNED NOT NULL,
            ADD UNIQUE KEY uq_rmd_youth_cycle_team (season_cycle_id,verein_id),
            ADD CONSTRAINT chk_rmd_youth_cycle CHECK (season_cycle_id>0),
            ADD CONSTRAINT fk_rmd_youth_saison FOREIGN KEY (saison_id,season_cycle_id)
                REFERENCES saison(id,season_cycle_id) ON DELETE CASCADE,
            ADD CONSTRAINT fk_rmd_youth_cycle FOREIGN KEY (season_cycle_id)
                REFERENCES season_cycle(id) ON DELETE CASCADE');
    }
    $query("CREATE TABLE IF NOT EXISTS rmd_youth_assignment_pending (
        verein_id INT NOT NULL,
        youth_league_id INT NULL,
        PRIMARY KEY (verein_id),
        CONSTRAINT fk_rmd_youth_pending_team FOREIGN KEY (verein_id) REFERENCES verein(id) ON DELETE CASCADE,
        CONSTRAINT fk_rmd_youth_pending_league FOREIGN KEY (youth_league_id) REFERENCES youth_league(id) ON DELETE SET NULL
    ) ENGINE=InnoDB");
};
