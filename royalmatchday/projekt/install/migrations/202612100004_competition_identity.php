<?php

return static function (DbConnection $db): void {
    require_once BASE_FOLDER.'/classes/services/RmdSpotlightService.class.php';
    $query = static fn(string $sql, array $args = []) => RmdSpotlightService::query($db,$sql,$args);
    $nation = $query("SELECT competitioncore_rules FROM competition_config
        WHERE competition_type='national_cup' AND country_key='AT' AND competitioncore_rules IS NOT NULL")[0] ?? null;
    if (!$nation) throw new RuntimeException('Die österreichische CompetitionCore-Vorlage fehlt.');
    $rules = json_decode($nation['competitioncore_rules'],true,512,JSON_THROW_ON_ERROR);
    $league = (int)($rules['leagues'][1] ?? 0);
    $federation = (int)($rules['federation_id'] ?? 0);
    if (!$league || !$federation) throw new RuntimeException('Die österreichische Profiliga oder ihr Verband fehlt.');
    $query("UPDATE liga L JOIN federation F ON F.id=? AND F.federation_type='national' AND F.country_code='AT'
        SET L.country_code='AT',L.federation_id=F.id
        WHERE L.id=? AND L.is_reserve=0 AND L.league_level=1
        AND (L.kurz IN ('AUT-BL','AT1') OR L.land='Österreich')
        AND (COALESCE(L.country_code,'') IN ('','DE','AT'))", [$federation,$league]);
    if (!$query("SELECT id FROM liga WHERE id=? AND country_code='AT' AND federation_id=?",[$league,$federation])) {
        throw new RuntimeException('Die österreichische Ligazuordnung konnte anhand der vorhandenen Stammdaten nicht eindeutig bestätigt werden.');
    }
};

