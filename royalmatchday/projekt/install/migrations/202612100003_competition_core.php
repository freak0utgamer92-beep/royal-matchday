<?php

return static function (DbConnection $db): void {
    require_once BASE_FOLDER.'/classes/services/CompetitionCoreConfiguration.class.php';
    require_once BASE_FOLDER.'/classes/services/CompetitionCoreQualification.class.php';
    require_once BASE_FOLDER.'/classes/services/RmdSpotlightService.class.php';

    $query = static fn(string $sql, array $args = []) => RmdSpotlightService::query($db, $sql, $args);
    foreach (['federation', 'federation_country', 'liga', 'competition_config'] as $table) {
        if (!$query('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [$table])) {
            throw new RuntimeException('CompetitionCore benötigt zuerst die bestehende Grundmigration für '.$table.'.');
        }
    }

    // MySQL commits DDL separately. Repeating the migration is safe after either phase.
    if (!$query("SHOW COLUMNS FROM competition_config LIKE 'competitioncore_rules'")) {
        $query('ALTER TABLE competition_config ADD COLUMN competitioncore_rules JSON DEFAULT NULL');
    }

    $findFederation = static function (string $code, string $kind, string $name, int $parent, ?string $country, ?string $countryName) use ($query): int {
        $existing = $query('SELECT id,federation_type FROM federation WHERE code=?', [$code])[0] ?? null;
        if ($existing) {
            if ($existing['federation_type'] !== $kind) throw new DomainException('Verbandscode bereits belegt: '.$code.'.');
            if ($parent > 0) $query('UPDATE federation SET parent_id=? WHERE id=? AND COALESCE(parent_id,0)=0', [$parent, (int)$existing['id']]);
            return (int)$existing['id'];
        }
        $query('INSERT INTO federation (code,federation_type,name,parent_id,country_code,country_name,created_at,updated_at)
            VALUES (?,?,?,NULLIF(?,0),?,?,UNIX_TIMESTAMP(),UNIX_TIMESTAMP())', [$code, $kind, $name, $parent, $country, $countryName]);
        return (int)($query('SELECT id FROM federation WHERE code=?', [$code])[0]['id']);
    };

    $db->connection->begin_transaction();
    try {
        $fifa = $findFederation('FIFA', 'global', 'FIFA', 0, null, null);
        $uefa = $findFederation('UEFA', 'continental', 'UEFA', $fifa, null, null);
        foreach (CompetitionCoreConfiguration::NATIONS as $code => [$name, $fedCode, $fedName, $cup, $associations, $leagues, $partners]) {
            $codes = match ($code) { 'EN' => ['EN', 'GB-ENG'], 'GB-SCT' => ['GB-SCT', 'SCO'], default => [$code, $code] };
            $country = $query('SELECT id,national_federation_id FROM federation_country WHERE country_code IN (?,?)
                ORDER BY (country_code=?) DESC,id LIMIT 1', [...$codes, $code])[0] ?? null;
            $federation = (int)($country['national_federation_id'] ?? 0);
            if ($federation === 0) {
                $candidates = $query("SELECT id FROM federation WHERE federation_type='national' AND country_code IN (?,?)", $codes);
                if (count($candidates) > 1) throw new DomainException('Mehrdeutige nationale Verbände für '.$name.'.');
                $federation = (int)($candidates[0]['id'] ?? 0);
            }
            if ($federation === 0) $federation = $findFederation($fedCode, 'national', $fedName, $uefa, $code, $name);
            if ($country) {
                $query('UPDATE federation_country SET national_federation_id=COALESCE(NULLIF(national_federation_id,0),?),
                    continental_federation_id=COALESCE(NULLIF(continental_federation_id,0),?) WHERE id=?',
                    [$federation, $uefa, (int)$country['id']]);
            } else {
                $query('INSERT INTO federation_country (name,country_code,continental_federation_id,national_federation_id)
                    VALUES (?,?,?,?)', [$name, $code, $uefa, $federation]);
            }

            $leagueIds = [];
            $newLeagues = [];
            foreach ($leagues as $index => $league) {
                [$leagueName, $short] = $league;
                $names = [$leagueName, ...array_slice($league, 2)];
                $placeholders = implode(',', array_fill(0, count($names), '?'));
                $legacyShort = match ($short) { 'RL' => 'RL-D', 'AT1' => 'AUT-BL', default => $short };
                $matching = $query("SELECT id FROM liga WHERE COALESCE(is_reserve,0)=0
                    AND ((TRIM(land)=? AND (TRIM(kurz) IN (?,?) OR TRIM(name) IN ($placeholders)))
                        OR (country_code IN (?,?) AND TRIM(kurz) IN (?,?)))
                    ORDER BY id", [$name, $short, $legacyShort, ...$names, ...$codes, $short, $legacyShort]);
                // A few older imports reused the German country code for Austria.
                if (!$matching && $legacyShort === 'AUT-BL') {
                    $matching = $query("SELECT id FROM liga WHERE COALESCE(is_reserve,0)=0
                        AND TRIM(kurz)=? AND TRIM(name) IN ($placeholders) ORDER BY id", [$legacyShort, ...$names]);
                }
                if (count($matching) > 1) throw new DomainException('Mehrere Ligen passen zu '.$name.' / '.$leagueName.'.');
                if (!$matching) {
                    // New leagues are staged until the existing season workflow can validate their clubs.
                    $query("INSERT INTO liga (name,kurz,land,country_code,federation_id,league_level,visibility_mode,
                        is_reserve,simulation_depth,national_cup_eligible,international_eligible,public_transfer_access)
                        VALUES (?,?,?,?,?,?,'disabled',0,'full',0,0,0)", [$leagueName, $short, $name, $code, $federation, $index + 1]);
                    $id = (int)$db->connection->insert_id;
                    $newLeagues[$index + 1] = $id;
                } else {
                    $id = (int)$matching[0]['id'];
                }
                $leagueIds[$index + 1] = $id;
            }

            foreach ($newLeagues as $tier => $id) {
                $query('UPDATE liga SET promote_target_league_id=NULLIF(?,0),relegate_target_league_id=NULLIF(?,0) WHERE id=?',
                    [$leagueIds[$tier - 1] ?? 0, $leagueIds[$tier + 1] ?? 0, $id]);
            }
            $nationalRules = [
                'version' => 1, 'country' => $name, 'federation_id' => $federation, 'league_associations' => $associations,
                'leagues' => $leagueIds, 'national_cup' => $cup, 'cup_prizes' => CompetitionCoreConfiguration::CUP_PRIZES,
                'initial_slots' => CompetitionCoreQualification::SLOTS,
                'tv' => ['partners' => $partners, 'per_tier' => CompetitionCoreConfiguration::TV_BASE_PER_CLUB,
                    'club_percent' => 85, 'association_percent' => 15, 'equal_percent' => 70,
                    'placement_percent' => 20, 'reach_percent' => 10, 'installments' => [50, 30, 20]],
                'federation_fees' => CompetitionCoreConfiguration::FEDERATION_FEE,
                'federation_allocation' => ['prizes' => 60, 'solidarity' => 15, 'youth' => 10, 'administration' => 10, 'reserve' => 5],
                'league_prizes' => CompetitionCoreConfiguration::LEAGUE_PRIZES,
            ];
            $storedCup = $query("SELECT id FROM competition_config WHERE competition_type='national_cup'
                AND (country_key IN (?,?) OR country_name=?) ORDER BY (country_key=?) DESC,id LIMIT 1",
                [...$codes, $name, $code])[0] ?? null;
            $payload = json_encode($nationalRules, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            if ($storedCup) {
                $query('UPDATE competition_config SET competitioncore_rules=? WHERE id=? AND competitioncore_rules IS NULL',
                    [$payload, (int)$storedCup['id']]);
            } else {
                $query("INSERT INTO competition_config (competition_type,country_key,country_code,country_name,display_name,
                    competitioncore_rules,created_at,updated_at)
                    VALUES ('national_cup',?,?,?,?,?,UNIX_TIMESTAMP(),UNIX_TIMESTAMP())", [$code, $code, $name, $cup, $payload]);
            }
        }

        foreach (CompetitionCoreConfiguration::international() as $code => $rules) {
            $budget = CompetitionCoreConfiguration::internationalBudget($rules);
            if ($budget['headroom'] < 0) throw new DomainException('Unterdeckte Preisgeldvorlage für '.$rules['name'].'.');
            $query("INSERT INTO competition_config (competition_type,country_key,display_name,active,competitioncore_rules,created_at,updated_at)
                VALUES ('international_club',?,?,0,?,UNIX_TIMESTAMP(),UNIX_TIMESTAMP())
                ON DUPLICATE KEY UPDATE competitioncore_rules=COALESCE(competitioncore_rules,VALUES(competitioncore_rules))",
                [$code, $rules['name'], json_encode($rules, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
        }
        $db->connection->commit();
    } catch (Throwable $failure) {
        $db->connection->rollback();
        throw $failure;
    }
};

