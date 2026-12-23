<?php

/** Zielkonfiguration für den Saisonwechsel und die Budgetprüfung von CompetitionCore. */
final class CompetitionCoreConfiguration
{
    // Country identity follows FederationDataService and CompetitionConfigurationService.
    public const NATIONS = [
        'DE' => ['Deutschland', 'DFB', 'Deutscher Fußball-Bund', 'DFB-Pokal', ['DFL' => 'Deutsche Fußball Liga'],
            [['Bundesliga', 'BL', '1. Bundesliga'], ['2. Bundesliga', '2BL'], ['3. Liga', '3L'], ['Regionalliga', 'RL', 'Regionalliga – Deutschland', 'Regionalliga - Deutschland']],
            ['Sky Sport', 'DAZN', 'ARD', 'ZDF', 'Sport1', 'MagentaSport']],
        'EN' => ['England', 'FA', 'The Football Association', 'FA Cup', ['EPL' => 'Premier League', 'EFL' => 'English Football League'],
            [['Premier League', 'PL'], ['Championship', 'EFLCH', 'EFL Championship']],
            ['Sky Sports', 'TNT Sports', 'BBC Sport', 'ITV Sport', 'Amazon Prime Video']],
        'ES' => ['Spanien', 'RFEF', 'Real Federación Española de Fútbol', 'Copa del Rey', ['LALIGA' => 'LaLiga'],
            [['La Liga', 'LAL', 'LaLiga', 'Primera División'], ['Segunda División', 'SEG', 'LaLiga Hypermotion', 'LaLiga 2']],
            ['Movistar Plus+', 'DAZN España', 'RTVE', 'Gol Play']],
        'IT' => ['Italien', 'FIGC', 'Federazione Italiana Giuoco Calcio', 'Coppa Italia', ['LEGA-A' => 'Lega Serie A', 'LEGA-B' => 'Lega B'],
            [['Serie A', 'SA'], ['Serie B', 'SB']],
            ['DAZN Italia', 'Sky Sport Italia', 'Mediaset', 'RAI Sport']],
        'FR' => ['Frankreich', 'FFF', 'Fédération Française de Football', 'Coupe de France', ['LFP' => 'Ligue de Football Professionnel'],
            [['Ligue 1', 'L1'], ['Ligue 2', 'L2']],
            ['Ligue 1+', 'beIN Sports', 'Canal+', 'France Télévisions', 'DAZN France']],
        'NL' => ['Niederlande', 'KNVB', 'Koninklijke Nederlandse Voetbalbond', 'KNVB Beker',
            ['ERE-CV' => 'Eredivisie CV', 'CED' => 'Coöperatie Eerste Divisie'],
            [['Eredivisie', 'ERE'], ['Eerste Divisie', 'EER']],
            ['ESPN Nederland', 'NOS', 'Ziggo Sport']],
        'BE' => ['Belgien', 'RBFA', 'Royal Belgian Football Association', 'Belgian Cup', ['BEL-PL' => 'Pro League'],
            [['Pro League', 'BE1', 'Belgian Pro League', 'Jupiler Pro League', 'Jupiler League'], ['Challenger Pro League', 'BE2']],
            ['DAZN Belgium', 'Play Sports', 'Sporza', 'RTBF']],
        'PT' => ['Portugal', 'FPF', 'Federação Portuguesa de Futebol', 'Taça de Portugal', ['LPFP' => 'Liga Portugal'],
            [['Liga Portugal', 'LP', 'Primeira Liga', 'Liga Portugal Betclic'], ['Liga Portugal 2', 'LP2', 'Liga Portugal 2 Meu Super', 'Segunda Liga']],
            ['Sport TV', 'DAZN Portugal', 'RTP', 'SIC']],
        'TR' => ['Türkei', 'TFF', 'Türkiye Futbol Federasyonu', 'Türkiye Kupası', [],
            [['Süper Lig', 'SL', 'Super Lig'], ['1. Lig', 'T1L', 'TFF 1. Lig']],
            ['beIN Sports Türkiye', 'TRT Spor', 'A Spor']],
        'AT' => ['Österreich', 'ÖFB', 'Österreichischer Fußball-Bund', 'ÖFB-Cup', ['AUT-BL' => 'Österreichische Fußball-Bundesliga'],
            [['Bundesliga', 'AT1', 'Österreichische Bundesliga'], ['2. Liga', 'AT2', 'Österreichische 2. Liga']],
            ['Sky Sport Austria', 'ORF', 'ServusTV', 'LAOLA1']],
        'CH' => ['Schweiz', 'SFV', 'Schweizerischer Fussballverband', 'Schweizer Cup', ['SFL' => 'Swiss Football League'],
            [['Super League', 'CH1'], ['Challenge League', 'CH2', 'Challenger League']],
            ['blue Sport', 'SRF', 'RTS', 'RSI']],
        'GB-SCT' => ['Schottland', 'SFA', 'Scottish Football Association', 'Scottish Cup', ['SPFL' => 'Scottish Professional Football League'],
            [['Scottish Premiership', 'SPL', 'Scottish Premier League']],
            ['Sky Sports', 'Premier Sports', 'BBC Scotland', 'STV']],
    ];

    // Positive sizes are active, negative sizes are full-engine background leagues.
    private const START_LEAGUES = [
        'DE'=>[18,18,-20,-12], 'EN'=>[20,-20], 'ES'=>[20,-20], 'IT'=>[20,-20],
        'FR'=>[18,-18], 'NL'=>[-18], 'BE'=>[-18], 'PT'=>[-18], 'TR'=>[18],
        'AT'=>[-18], 'CH'=>[-18], 'GB-SCT'=>[-18],
    ];

    public static function startLeague(array $league): ?array
    {
        $country=LeagueReputationService::countryCode($league['land']??'')
            ?? LeagueReputationService::countryCode($league['country_code']??'');
        if ($country==='GB-ENG') $country='EN';
        if (!isset(self::START_LEAGUES[$country]) || !empty($league['is_reserve'])) return null;
        $name=mb_strtolower(trim((string)($league['name']??'')));
        $short=mb_strtolower(trim((string)($league['kurz']??'')));
        $matches=[];
        foreach (self::START_LEAGUES[$country] as $index=>$size) {
            $aliases=self::NATIONS[$country][5][$index];
            if ($country==='DE' && $index===3) $aliases[]='RL-D';
            if ($country==='AT') $aliases[]='AUT-BL';
            $aliases=array_map(static fn($v)=>mb_strtolower($v),$aliases);
            if (!in_array($name,$aliases,true) && !in_array($short,$aliases,true)) continue;
            $matches[]=[
                'country'=>$country,'tier'=>$index+1,'clubs'=>abs($size),
                'mode'=>$size>0?'active':'background','closed'=>count(self::START_LEAGUES[$country])===1,
            ];
        }
        if (count($matches)>1) throw new DomainException('Widersprüchliche Liga-Zuordnung für '.($league['name']??'').'.');
        return $matches[0]??null;
    }

    public static function leagueSize(array $league): ?int
    {
        if ((int)($league['target_clubs']??0)>1) return (int)$league['target_clubs'];
        return self::startLeague($league)['clubs']??null;
    }

    public const TV_BASE_PER_CLUB = [1 => 15000000, 2 => 10000000, 3 => 6000000, 4 => 3500000];
    public const FEDERATION_FEE = [1 => 2000000, 2 => 750000, 3 => 250000, 4 => 100000];
    public const LEAGUE_PRIZES = [
        1 => ['win' => 300000, 'draw' => 100000, 'promotion' => 0, 'relegation' => 2000000,
            'placement_thousands' => [15000, 12000, 10000, 8500, 7000, 6000, 5000, 4500, 4000, 3500, 3000, 2500, 2000, 1750, 1500, 1250, 1000, 750, 500, 500]],
        2 => ['win' => 225000, 'draw' => 75000, 'promotion' => 5000000, 'relegation' => 1000000,
            'placement_thousands' => [12000, 10000, 8000, 6500, 5500, 4500, 4000, 3500, 3000, 2500, 2250, 2000, 1750, 1500, 1250, 1000, 900, 750, 600, 500, 450, 400, 350, 300]],
        3 => ['win' => 150000, 'draw' => 50000, 'promotion' => 3500000, 'relegation' => 500000,
            'placement_thousands' => [8000, 6500, 5000, 4000, 3500, 3000, 2500, 2250, 2000, 1750, 1500, 1250, 1000, 900, 800, 700, 600, 500]],
        4 => ['win' => 100000, 'draw' => 35000, 'promotion' => 2000000, 'relegation' => 0,
            'placement_thousands' => [5000, 4000, 3250, 2750, 2250, 2000, 1750, 1500, 1250, 1000, 750, 500]],
    ];
    public const CUP_PRIZES = ['entry' => 100000, 'qualifying_win' => 150000, 'r32' => 250000, 'r16' => 500000,
        'quarter' => 750000, 'semi' => 1250000, 'final' => 2000000, 'title' => 4000000];
    private const ROUND_ENTRANTS = ['playoff' => 16, 'r16' => 16, 'quarter' => 8, 'semi' => 4, 'final' => 2, 'title' => 1];

    public static function leaguePlacement(int $tier, int $clubs, int $rank): int
    {
        if (!isset(self::LEAGUE_PRIZES[$tier]) || $clubs < 2 || $rank < 1 || $rank > $clubs) {
            throw new DomainException('Ungültige Ligaebene, Ligagröße oder Platzierung.');
        }
        return RmdCompetitionRewards::placementDefaults($tier,$clubs)[$rank];
    }

    /** Domestic forecast for an actual target roster, assuming home and away fixtures. */
    public static function nationalBudget(array $leagues): array
    {
        $tvClubs = $fees = $prizes = $cupEntrants = 0;
        foreach ($leagues as $tier => $league) {
            $clubs = (int)$league['clubs'];
            $tvClubs += $clubs * self::TV_BASE_PER_CLUB[$tier];
            $fees += $clubs * self::FEDERATION_FEE[$tier];
            $cupEntrants += (int)$league['cup_clubs'];
            if ($clubs < 2) continue;
            $rates = self::LEAGUE_PRIZES[$tier];
            $prizes += $clubs * ($clubs - 1) * max($rates['win'], 2 * $rates['draw']);
            $prizes += min($clubs, (int)$league['promote']) * $rates['promotion'];
            $prizes += min($clubs, (int)$league['relegate']) * $rates['relegation'];
            for ($rank = 1; $rank <= $clubs; $rank++) $prizes += self::leaguePlacement($tier, $clubs, $rank);
        }

        if ($cupEntrants >= 2) {
            $main = min($cupEntrants, 32);
            $prizes += $main * self::CUP_PRIZES['entry'] + max(0, $cupEntrants - 32) * self::CUP_PRIZES['qualifying_win'];
            foreach (['r32'=>32,'r16'=>16,'quarter'=>8,'semi'=>4,'final'=>2] as $round => $size) {
                if ($main > intdiv($size, 2)) $prizes += min($main, $size) * self::CUP_PRIZES[$round];
            }
            $prizes += self::CUP_PRIZES['title'];
        }

        $gross = intdiv($tvClubs * 100 + 84, 85);
        $funding = intdiv(($gross - $tvClubs + $fees) * 60, 100);
        return ['clubs' => array_sum(array_column($leagues, 'clubs')), 'cup_entrants' => $cupEntrants, 'tv' => $gross,
            'maximum' => $prizes, 'funding' => $funding, 'shortfall' => max(0, $prizes - $funding)];
    }

    public static function international(): array
    {
        $rows = [
            'cl' => ['UEFA Champions League', 8, 2, 950000000, 8000000, 1500000, 500000,
                [4000000, 3000000, 2000000, 1000000, 500000, 250000], [500000, 3000000, 5000000, 7000000, 10000000, 15000000]],
            'el' => ['UEFA Europa League', 8, 2, 500000000, 4000000, 750000, 250000,
                [2000000, 1500000, 1000000, 500000, 250000, 100000], [250000, 1500000, 2500000, 4000000, 6000000, 9000000]],
            'ecl' => ['UEFA Conference League', 6, 2, 300000000, 2500000, 500000, 150000,
                [1250000, 1000000, 750000, 400000, 200000, 100000], [150000, 1000000, 1750000, 2500000, 4000000, 6000000]],
            'youth' => ['UEFA Youth League', 6, 1, 60000000, 500000, 100000, 35000,
                [250000, 175000, 100000, 75000, 25000], [50000, 150000, 250000, 400000, 600000, 1000000]],
        ];
        $result = [];
        foreach ($rows as $code => [$name, $matchdays, $legs, $tv, $entry, $win, $draw, $placement, $rounds]) {
            $result[$code] = [
                'name' => $name, 'season_start' => 2, 'teams' => 36, 'matches_per_team' => $matchdays,
                'knockout_legs' => $legs, 'final_legs' => 1, 'squad' => $code === 'youth' ? 'youth' : 'senior',
                'tv' => $tv, 'prize_share' => 80, 'solidarity_share' => 10, 'uefa_share' => 8, 'fifa_share' => 2,
                'tv_partners' => ['DAZN', 'Sky Sports', 'TNT Sports', 'Amazon Prime Video', 'beIN Sports',
                    'Canal+', 'ESPN', 'Paramount+', 'UEFA.tv'],
                'tv_contract' => $name.($code === 'youth' ? ' – Global Youth Media Rights' : ' – Global Media Rights'),
                'tv_seasons' => ['minimum' => 2, 'default' => 3, 'maximum' => 4],
                'entry' => $entry, 'win' => $win, 'draw' => $draw,
                'placement' => array_combine($code === 'youth' ? [4, 8, 16, 24, 36] : [4, 8, 16, 24, 30, 36], $placement),
                'rounds' => array_combine(array_keys(self::ROUND_ENTRANTS), $rounds),
            ];
        }
        return $result;
    }

    public static function internationalBudget(array $rules): array
    {
        if ($rules['teams'] !== 36 || !in_array($rules['matches_per_team'], [6, 8], true)) {
            throw new DomainException('Die Budgetprüfung benötigt das konfigurierte 36er-Format.');
        }
        $entry = $rules['teams'] * $rules['entry'];
        $matches = intdiv($rules['teams'] * $rules['matches_per_team'], 2) * max($rules['win'], 2 * $rules['draw']);
        $lastRank = 0;
        $placements = 0;
        foreach ($rules['placement'] as $rank => $amount) {
            $placements += ($rank - $lastRank) * $amount;
            $lastRank = $rank;
        }
        $rounds = 0;
        foreach (self::ROUND_ENTRANTS as $round => $count) $rounds += $count * $rules['rounds'][$round];
        $maximum = $entry + $matches + $placements + $rounds;
        $budget = intdiv($rules['tv'] * $rules['prize_share'], 100);
        return ['entry' => $entry, 'matches' => $matches, 'placements' => $placements, 'rounds' => $rounds,
            'maximum' => $maximum, 'budget' => $budget, 'headroom' => $budget - $maximum];
    }
}

