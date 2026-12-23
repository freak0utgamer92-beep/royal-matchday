<?php

return static function (DbConnection $db): void {
    foreach (['spieler','youthplayer'] as $table) {
        $fields=RmdSpotlightService::query($db,"SELECT COLUMN_NAME,DATA_TYPE,COLUMN_TYPE,NUMERIC_SCALE,IS_NULLABLE,COLUMN_DEFAULT
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?
            AND COLUMN_NAME IN ('fminside_rating','fminside_potential')",[$table]);
        $changes=[];
        foreach ($fields as $field) {
            if ($field['DATA_TYPE']==='decimal' && (int)$field['NUMERIC_SCALE']>=4) continue;
            $nullable=$field['IS_NULLABLE']==='YES';
            $default=$field['COLUMN_DEFAULT'];
            if ($nullable && $default==='NULL') $default=null;
            if ($default!==null && !is_numeric($default)) throw new DomainException('Unerwarteter FMInside-Spaltenstandard.');
            $changes[]='MODIFY COLUMN `'.$field['COLUMN_NAME'].'` DECIMAL(7,4)'
                .(str_contains($field['COLUMN_TYPE'],'unsigned')?' UNSIGNED':'')
                .($nullable?' NULL':' NOT NULL').($default!==null?' DEFAULT '.$default:($nullable?' DEFAULT NULL':''));
        }
        if ($changes) RmdSpotlightService::query($db,'ALTER TABLE `'.$table.'` '.implode(', ',$changes));
    }
};
