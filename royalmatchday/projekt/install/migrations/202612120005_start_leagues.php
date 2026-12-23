<?php

return static function (DbConnection $db): void {
    $q=[RmdSpotlightService::class,'query'];
    if (!$q($db,"SHOW COLUMNS FROM liga WHERE Field='target_clubs'")) {
        $q($db,'ALTER TABLE liga ADD COLUMN target_clubs SMALLINT UNSIGNED NULL');
    }

    if ($q($db,"SHOW TABLES LIKE 'rmd_test_season_run'") && !$q($db,"SHOW COLUMNS FROM rmd_test_season_run WHERE Field='started_at'")) {
        $q($db,'ALTER TABLE rmd_test_season_run ADD COLUMN started_at BIGINT UNSIGNED NOT NULL DEFAULT 0');
    }

    TrainingCenterService::atomic($db,static function()use($db,$q): void {
        $rows=$q($db,'SELECT * FROM liga WHERE is_reserve=0 ORDER BY id FOR UPDATE');
        $profiles=[];
        foreach ($rows as $row) {
            $profile=CompetitionCoreConfiguration::startLeague($row);
            if (!$profile) continue;
            $key=$profile['country'].'/'.$profile['tier'];
            if (isset($profiles[$key])) throw new DomainException('Mehrere Ligen entsprechen dem RMD-Profil '.$key.'.');
            $profiles[$key]=[$row,$profile];
        }

        foreach ($profiles as [$row,$profile]) {
            $columns=[
                'visibility_mode'=>$profile['mode'], 'simulation_depth'=>'full',
                'league_level'=>$profile['tier'], 'target_clubs'=>$profile['clubs'],
                'national_cup_eligible'=>1,'international_eligible'=>(int)($profile['tier']===1),
                'public_transfer_access'=>1,
            ];
            if (array_key_exists('country_code',$row)) $columns['country_code']=$profile['country'];
            if ($profile['closed']) {
                $columns+=['promote_target_league_id'=>null,'promote_count'=>0,'relegate_target_league_id'=>null,'relegate_count'=>0,
                    'background_promote_count'=>0,'background_relegate_count'=>0];
                foreach (['relegation_enabled','relegation_playoff_enabled'] as $field) {
                    if (array_key_exists($field,$row)) $columns[$field]=0;
                }
            }
            $q($db,'UPDATE liga SET '.implode('=?,',array_keys($columns)).'=? WHERE id=?',[...array_values($columns),(int)$row['id']]);
        }
    });
};
