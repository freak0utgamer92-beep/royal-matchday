<?php

final class CompetitionCoreQualification
{
    public const NATIONS = [
        'EN'=>'England', 'ES'=>'Spanien', 'DE'=>'Deutschland', 'IT'=>'Italien',
        'FR'=>'Frankreich', 'PT'=>'Portugal', 'NL'=>'Niederlande', 'BE'=>'Belgien',
        'TR'=>'Türkei', 'AT'=>'Österreich', 'CH'=>'Schweiz', 'GB-SCT'=>'Schottland',
    ];
    public const RANGES = ['cl'=>[1,3], 'el'=>[4,6], 'ecl'=>[7,9]];
    public const SLOTS = ['cl'=>3, 'el'=>3, 'ecl'=>3];
    public const FIELD_SIZE = 36;

    public static function topLeagues(CompetitionCenterData $data): array
    {
        $templates = $data->templates()['national_cup'] ?? [];
        $topLeagues = [];
        foreach (self::NATIONS as $code => $name) {
            $topLeagues[$code] = (int)($templates[$code]['rules']['leagues'][1] ?? 0);
        }
        return $topLeagues;
    }

    public static function preview(DbConnection $db, int $cycle): array
    {
        $data = new CompetitionCenterData($db);
        $topLeagues = self::topLeagues($data);

        $ids = array_values(array_unique(array_filter($topLeagues)));
        $standings = [];
        if ($cycle > 0 && $ids && $data->has('achievement')) {
            $marks = implode(',', array_fill(0, count($ids), '?'));
            $blocked = $data->has('federation_international_block')
                ? 'AND NOT EXISTS (SELECT 1 FROM federation_international_block B WHERE B.team_id=T.team_id AND B.consumed=0)' : '';
            $rows = $data->rows("SELECT S.liga_id,T.`rank` position,T.team_id,L.country_code,
                COALESCE(L.league_level=1 AND L.is_reserve=0 AND L.visibility_mode<>'disabled'
                    AND V.status='1' AND COALESCE(V.is_reserve,0)=0
                    AND COALESCE(V.nationalteam,'0')='0' $blocked,0) eligible
                FROM saison S JOIN liga L ON L.id=S.liga_id JOIN achievement T ON T.season_id=S.id
                LEFT JOIN verein V ON V.id=T.team_id
                WHERE S.season_cycle_id=? AND S.beendet='1' AND S.liga_id IN ($marks)
                    AND COALESCE(T.cup_round_id,0)=0 AND T.`rank` BETWEEN 1 AND 9
                ORDER BY S.liga_id,T.`rank`,T.team_id", [$cycle,...$ids]);
            foreach ($rows as $club) {
                $standings[(int)$club['liga_id']][(int)$club['position']][] = $club;
            }
        }
        return self::plan($topLeagues, $standings);
    }

    private static function plan(array $topLeagues, array $standings): array
    {
        $entries = array_fill_keys([...array_keys(self::RANGES), 'youth'], []);
        $issues = [];
        $seen = [];
        foreach (self::NATIONS as $country => $name) {
            $league = $topLeagues[$country];
            if (!$league || count(array_keys($topLeagues, $league, true)) !== 1) {
                $issues[] = $name.' hat keine eindeutig zugeordnete erste Liga.';
                continue;
            }
            foreach (self::RANGES as $code => [$first, $last]) {
                for ($rank = $first; $rank <= $last; $rank++) {
                    $rows = $standings[$league][$rank] ?? [];
                    if (count($rows) !== 1) {
                        $issues[] = $name.' · Platz '.$rank.($rows ? ' ist mehrfach belegt.' : ' fehlt in der Abschlusstabelle.');
                        continue;
                    }
                    $club = $rows[0];
                    $id = (int)$club['team_id'];
                    $origin = match ($club['country_code']) { 'GB-ENG'=>'EN', 'SCO'=>'GB-SCT', default=>$club['country_code'] };
                    if (!$id || !$club['eligible'] || $origin !== $country) {
                        $issues[] = $name.' · Platz '.$rank.' enthält einen ungültigen Verein oder eine ungültige Liga.';
                        continue;
                    }
                    if (isset($seen[$id])) {
                        $issues[] = $name.' · Platz '.$rank.' enthält einen bereits vergebenen Verein (ID '.$id.').';
                        continue;
                    }
                    $seen[$id] = true;
                    $entries[$code][] = ['team_id'=>$id, 'liga_id'=>$league, 'position'=>$rank, 'country'=>$country];
                }
            }
        }

        // Jugendkader und nationale Jugendteams verwenden die Vereins-ID ihres Stammvereins.
        $entries['youth'] = $entries['cl'];
        return ['entries'=>$entries, 'issues'=>$issues];
    }

    public static function youthIssues(DbConnection $db, array $entries, int $seasonStart): array
    {
        if (!$entries) return [];
        if ($seasonStart <= 0) return ['Für die Youth-League-Kaderprüfung fehlt der Saisonbeginn.'];
        $squads = (new CompetitionCenterData($db))->youthRosterCheck(array_column($entries, 'team_id'), $seasonStart);
        if ($squads === null) return ['Für die Youth League fehlen die Jugendkaderdaten.'];
        $issues = [];
        foreach ($entries as $team) {
            $id = $team['team_id'];
            if (empty($squads[$id]['u19'])) {
                $issues[] = self::NATIONS[$team['country']].' · Platz '.$team['position']
                    .' (Verein '.$id.') hat keinen nachweislich altersberechtigten Jugendspieler zum Saisonbeginn.';
            }
        }
        return $issues;
    }
}

