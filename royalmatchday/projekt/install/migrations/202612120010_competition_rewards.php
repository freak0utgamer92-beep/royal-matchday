<?php

return static function (DbConnection $db): void {
    $q=static fn($sql,$args=[])=>RmdSpotlightService::query($db,$sql,$args);
    LeaguePrizeMoneyService::ensureSchema($db);
    CompetitionConfigurationService::ensureSchema($db);
    if (!$q("SHOW COLUMNS FROM competition_config WHERE Field='competitioncore_rules'")) {
        throw new RuntimeException('Bitte zuerst die CompetitionCore-Migrationen ausführen.');
    }
    $q("CREATE TABLE IF NOT EXISTS rmd_reward_snapshot (
        season_id INT UNSIGNED NOT NULL, kind VARCHAR(20) NOT NULL, competition_key VARCHAR(24) NOT NULL,
        rules JSON NOT NULL, phase_paid TINYINT UNSIGNED NOT NULL DEFAULT 0, PRIMARY KEY(season_id,kind,competition_key)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $q("CREATE TABLE IF NOT EXISTS rmd_test_club_opening_balance (
        club_id INT UNSIGNED NOT NULL PRIMARY KEY, admin_id INT UNSIGNED NOT NULL,
        old_amount BIGINT NOT NULL, new_amount BIGINT NOT NULL, applied_at BIGINT UNSIGNED NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    if (!$q("SHOW COLUMNS FROM spiel WHERE Field='rmd_league_rewards_settled'")) {
        $q('ALTER TABLE spiel ADD COLUMN rmd_league_rewards_settled TINYINT UNSIGNED NOT NULL DEFAULT 0');
    }
    if (!$q("SHOW COLUMNS FROM spiel WHERE Field='rmd_international_rewards_settled'")) {
        $q('ALTER TABLE spiel ADD COLUMN rmd_international_rewards_settled TINYINT UNSIGNED NOT NULL DEFAULT 0');
    }
    if ($q("SELECT 1 FROM competition_config WHERE competition_type='international_club' AND country_key='sc'
        AND JSON_EXTRACT(competitioncore_rules,'$.rmd_reward_version')=2")) return;
    TrainingCenterService::atomic($db,static function()use($db,$q) {
        $seasons=$q("SELECT S.id,S.liga_id FROM saison S
            WHERE EXISTS (SELECT 1 FROM spiel M WHERE M.saison_id=S.id)
               OR S.beendet='1'");
        $leaguePrizes=[];
        foreach ($q('SELECT league_id,`rank`,amount FROM league_prize_money ORDER BY `rank`') as $row) {
            $leaguePrizes[(int)$row['league_id']][(int)$row['rank']]=(int)$row['amount'];
        }
        foreach ($seasons as $season) {
            $league=(int)$season['liga_id'];
            $legacy=$leaguePrizes[$league]??[];
            if (!$legacy) {
                $legacy=[1=>30000000,22000000,18000000,14000000,12000000,10000000,
                    7000000,5000000,3000000,2000000,1000000,500000];
                $reserve=$q('SELECT is_reserve FROM liga WHERE id=?',[$league])[0]['is_reserve']??0;
                if ($reserve) $legacy=[];
            }
            RmdCompetitionRewards::freeze($db,(int)$season['id'],'league',(string)$league,
                ['legacy'=>true,'win'=>0,'draw'=>0,'placement'=>$legacy]);
        }
        $oldDefault=[1=>30000000,22000000,18000000,14000000,12000000,10000000,7000000,5000000,3000000,2000000,1000000,500000];
        foreach ($q('SELECT * FROM liga WHERE is_reserve=0') as $league) {
            $profile=CompetitionCoreConfiguration::startLeague($league);
            if (!$profile) continue;
            $leagueId=(int)$league['id'];
            $stored=$leaguePrizes[$leagueId]??[];
            $obsolete=$stored && array_filter($stored)!==[] && array_filter($stored)===$oldDefault;
            foreach (RmdCompetitionRewards::placementDefaults($profile['tier'],RmdCompetitionRewards::leagueSize($db,$league)) as $rank=>$amount) {
                if ($obsolete || empty($stored[$rank])) {
                    $q('INSERT INTO league_prize_money (league_id,`rank`,amount) VALUES (?,?,?) ON DUPLICATE KEY UPDATE amount=?',
                        [$leagueId,$rank,$amount,$amount]);
                }
            }
        }
        foreach (CompetitionCoreConfiguration::NATIONS as $code=>[$land,,,$name]) {
            $keys=$code==='GB-SCT'?[$code,'SCO']:[$code,$code];
            $row=$q("SELECT * FROM competition_config WHERE competition_type='national_cup'
                AND (country_key IN (?,?) OR country_name=?) ORDER BY competitioncore_rules IS NOT NULL DESC,(country_key=?) DESC,id LIMIT 1",
                [...$keys,$land,$code])[0]??null;
            $rules=json_decode($row['competitioncore_rules']??'{}',true,32,JSON_THROW_ON_ERROR);
            $previousName=trim((string)($row['display_name']??$name))?:$name;
            $stableName=$name;
            if ($previousName!==$stableName && !$q('SELECT id FROM cup WHERE name=?',[$stableName])) {
                $unused=$q('SELECT C.id FROM cup C WHERE C.name=? AND C.winner_id IS NULL
                    AND NOT EXISTS (SELECT 1 FROM competition_season P WHERE P.cup_id=C.id)
                    AND NOT EXISTS (SELECT 1 FROM cup_round R WHERE R.cup_id=C.id)
                    AND NOT EXISTS (SELECT 1 FROM spiel M WHERE M.pokalname=C.name)',[$previousName])[0]??null;
                if ($unused) $q('UPDATE cup SET name=? WHERE id=?',[$stableName,(int)$unused['id']]);
            }
            $rules['cup_prizes']=RmdCompetitionRewards::CUP;
            $rules['national_cup']=$stableName;
            $json=json_encode($rules,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            if ($row) {
                $q('UPDATE competition_config SET display_name=?,competitioncore_rules=?,active=1 WHERE id=?',[$stableName,$json,(int)$row['id']]);
            } else {
                $q("INSERT INTO competition_config (competition_type,country_key,country_code,country_name,display_name,active,
                    competitioncore_rules,created_at,updated_at) VALUES ('national_cup',?,?,?,?,1,?,UNIX_TIMESTAMP(),UNIX_TIMESTAMP())",
                    [$code,$code,$land,$stableName,$json]);
            }
            $q("INSERT IGNORE INTO cup(name,winner_award,second_award,perround_award,archived) VALUES (?,?,?,?,'0')",
                [$stableName,RmdCompetitionRewards::CUP['title'],RmdCompetitionRewards::CUP['final'],RmdCompetitionRewards::CUP['main_win']]);
        }
        foreach (['youth_rewards'=>RmdCompetitionRewards::YOUTH,'reserve_rewards'=>RmdCompetitionRewards::RESERVE] as $kind=>$levels) {
            foreach ($levels as $level=>[$champion,$promotion]) {
                $name=$level.'. '.($kind==='youth_rewards'?'Jugendliga':'Reserveliga');
                $q("INSERT IGNORE INTO competition_config(competition_type,country_key,display_name,active,competitioncore_rules,created_at,updated_at)
                    VALUES (?,?,?,1,?,UNIX_TIMESTAMP(),UNIX_TIMESTAMP())",[$kind,(string)$level,$name,
                    json_encode(['champion'=>$champion,'promotion'=>$promotion],JSON_THROW_ON_ERROR)]);
            }
        }
        $templates=CompetitionCoreConfiguration::international();
        foreach (RmdCompetitionRewards::EUROPE as $code=>$_) {
            $row=$q("SELECT id,competitioncore_rules FROM competition_config WHERE competition_type='international_club' AND country_key=?",[$code])[0]??null;
            $base=$row ? json_decode($row['competitioncore_rules']??'{}',true,32,JSON_THROW_ON_ERROR) : ($templates[$code]??['name'=>'UEFA Super Cup']);
            $rules=array_replace($base,RmdCompetitionRewards::europeanDefaults($code),['rmd_reward_version'=>2]);
            $json=json_encode($rules,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            if ($row) $q('UPDATE competition_config SET competitioncore_rules=? WHERE id=?',[$json,(int)$row['id']]);
            else $q("INSERT INTO competition_config(competition_type,country_key,display_name,active,competitioncore_rules,created_at,updated_at)
                VALUES ('international_club',?,?,0,?,UNIX_TIMESTAMP(),UNIX_TIMESTAMP())",[$code,$rules['name'],$json]);
        }
    });
};
