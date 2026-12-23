<?php

return static function (DbConnection $db): void {
    require_once BASE_FOLDER.'/classes/services/RmdSpotlightService.class.php';
    $columns=[
        'spieler'=>['w_staerke','potenzial','potenzial_band_min','potenzial_band_max','strength_last_change'],
        'youthplayer'=>['strength','potenzial','potenzial_band_min','potenzial_band_max','strength_last_change'],
        'verein'=>['strength'],
        'spiel_berechnung'=>['w_staerke'],
        'youthmatch_player'=>['strength'],
        'youthcamp_offer'=>['strength'],
        'youth_academy_player'=>['strength','potential','assessment_min','assessment_max'],
        'trainingcamp_history_player'=>['strength_before','strength_after'],
        'rmd_evolution_item'=>['delta'],
    ];
    foreach ($columns as $table=>$names) {
        $params=implode(',',array_fill(0,count($names),'?'));
        $current=RmdSpotlightService::query($db,"SELECT COLUMN_NAME,DATA_TYPE,COLUMN_TYPE,NUMERIC_PRECISION,NUMERIC_SCALE,
            IS_NULLABLE,COLUMN_DEFAULT,COLUMN_COMMENT,EXTRA FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME IN ($params)",[$table,...$names]);
        $changes=[];
        foreach ($current as $field) {
            $type=$field['DATA_TYPE'];
            $scale=(int)$field['NUMERIC_SCALE'];
            if ($type==='decimal' && $scale>=4) continue;
            if (!in_array($type,['tinyint','smallint','mediumint','int','bigint','decimal'],true)
                || $field['EXTRA']!=='') {
                throw new DomainException('Unerwartete Definition der Stärkespalte '.$table.'.'.$field['COLUMN_NAME']);
            }
            $precision=max(3,(int)$field['NUMERIC_PRECISION']-$scale)+4;
            $nullable=$field['IS_NULLABLE']==='YES';
            $default=$field['COLUMN_DEFAULT'];
            // MariaDB reports an explicit DEFAULT NULL as the unquoted text NULL.
            if ($nullable && $default==='NULL') $default=null;
            if ($default!==null && !preg_match('/^-?\d+(?:\.\d+)?$/D',(string)$default)) {
                throw new DomainException('Ungültiger Standardwert für '.$table.'.'.$field['COLUMN_NAME']);
            }
            $changes[]='MODIFY COLUMN `'.$field['COLUMN_NAME'].'` DECIMAL('.$precision.',4)'
                .(str_contains($field['COLUMN_TYPE'],'unsigned')?' UNSIGNED':'')
                .($nullable?' NULL':' NOT NULL')
                .($default!==null?' DEFAULT '.$default:($nullable?' DEFAULT NULL':''))
                ." COMMENT '".$db->connection->real_escape_string($field['COLUMN_COMMENT'])."'";
        }
        if ($changes) RmdSpotlightService::query($db,'ALTER TABLE `'.$table.'` '.implode(', ',$changes));
    }
};
