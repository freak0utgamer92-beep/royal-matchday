<?php

/** Read-only assumptions and calculations for the CompetitionCore balancing report. */
final class CompetitionEconomySeasonScenario
{
    // Nominal contract bases from TvRightsService. Club counts describe the target world.
    private const MARKETS = [
        'EN' => [200000000, [1 => 20, 2 => 18]], 'DE' => [180000000, [1 => 18, 2 => 18, 3 => 20, 4 => 10]],
        'ES' => [170000000, [1 => 20, 2 => 18]], 'FR' => [140000000, [1 => 18, 2 => 18]],
        'IT' => [130000000, [1 => 20, 2 => 18]], 'NL' => [90000000, [1 => 18, 2 => 18]],
        'TR' => [80000000, [1 => 20, 2 => 18]], 'PT' => [70000000, [1 => 18, 2 => 18]],
        'BE' => [50000000, [1 => 18, 2 => 18]], 'AT' => [50000000, [1 => 18, 2 => 18]],
        'CH' => [50000000, [1 => 18, 2 => 18]],
    ];
    private const TIER_WEIGHTS = [1 => 100, 2 => 65, 3 => 40, 4 => 25];
    private const FEES = [1 => 5000000, 2 => 2500000, 3 => 1000000, 4 => 250000];
    private const LEGACY_PLACEMENT = [1 => 30000000, 22000000, 18000000, 14000000, 12000000, 10000000,
        7000000, 5000000, 3000000, 2000000, 1000000, 500000];

    public const PROFILE_LABELS = ['bayern' => 'FC Bayern München', 'first' => 'Durchschnittlicher Erstligist',
        'second' => 'Zweitligist', 'third' => 'Drittligist', 'fourth' => 'Regionalligist'];
    public const MONEY_FIELDS = [
        'opening' => 'Startliquidität', 'sponsor' => 'Sponsoring', 'stadium' => 'Stadion und Spieltag',
        'commercial' => 'Merchandising und übrige laufende Einnahmen',
        'salary' => 'Profis · Gehälter und Prämien', 'academy' => 'Reserve und Nachwuchs · Personal',
        'staff' => 'Übriges Personal', 'operations' => 'Stadion, Anlagen und übriger Betrieb',
        'federation' => 'Verbandsabgabe', 'domestic_youth' => 'Bestehende nationale Jugendprämien', 'solidarity' => 'Finanzierte Solidarität und Nachwuchsförderung',
        'sales' => 'Transfererlöse und sonstige Kapitalzuflüsse', 'investment' => 'Transfers und Investitionen',
    ];

    public static function presets(): array
    {
        $values = [
            'bayern' => [26009367, 11000000, 15000000, 2500000, 3739668, 1600000, 2200000, 4200000],
            'first' => [34270000, 3800000, 4200000, 700000, 1715843, 550000, 950000, 2200000],
            'second' => [29569000, 1500000, 2600000, 280000, 1089447, 300000, 480000, 1250000],
            'third' => [35000000, 700000, 1400000, 150000, 971254, 200000, 350000, 850000],
            'fourth' => [35000000, 320000, 650000, 75000, 845298, 100000, 220000, 475000],
        ];
        foreach ($values as $profile => $amounts) {
            $tier = array_search($profile, array_keys(self::PROFILE_LABELS), true);
            $values[$profile] = array_combine(array_keys(self::MONEY_FIELDS), array_merge(
                $amounts, [self::FEES[max(1, $tier)], 0, 0, 0, 0]
            ));
        }
        return $values;
    }

    /** 85% club pool. The shared and domestic components both follow tier weights. */
    public static function tv(int $localPercent, int $contractPercent): array
    {
        $total = 0;
        $weightedClubs = 0;
        $markets = [];
        foreach (self::MARKETS as $country => [$base, $clubs]) {
            $gross = intdiv($base * $contractPercent, 100);
            $weight = array_sum(array_map(static fn($tier, $n) => self::TIER_WEIGHTS[$tier] * $n, array_keys($clubs), $clubs));
            $markets[$country] = ['gross' => $gross, 'clubs' => $clubs, 'weight' => $weight];
            $total += $gross;
            $weightedClubs += $weight;
        }
        $clubPool = intdiv($total * 85, 100);
        foreach ($markets as &$market) {
            $domestic = $market['gross'] * 0.85;
            foreach ($market['clubs'] as $tier => $count) {
                $market['per_club'][$tier] = (int) floor(self::TIER_WEIGHTS[$tier] * (
                    $domestic / $market['weight'] * $localPercent / 100
                    + $clubPool / $weightedClubs * (100 - $localPercent) / 100
                ));
            }
            $market['legacy_average'] = (int) floor($domestic / array_sum($market['clubs']));
        }
        unset($market);
        return ['gross' => $total, 'club_pool' => $clubPool, 'markets' => $markets];
    }

    public static function club(string $profile, array $money, array $tv, int $prizePercent): array
    {
        [$tier, $wins, $draws, $rank, $stressWins, $stressDraws, $stressRank] = match ($profile) {
            'bayern' => [1, 24, 6, 1, 18, 8, 4],
            'first' => [1, 12, 9, 9, 8, 8, 15],
            'second' => [2, 13, 8, 8, 8, 8, 15],
            'third' => [3, 15, 10, 9, 10, 10, 17],
            'fourth' => [4, 7, 5, 5, 3, 5, 9],
        };
        $market = $tv['markets']['DE'];
        $clubs = $market['clubs'][$tier];
        $fixtures = 2 * ($clubs - 1);
        $prizes = static fn($code, $w, $d, $r, $rounds) => array_sum(CompetitionEconomyPreview::cup($code, $w, $d, $r, $rounds));
        $national = match ($profile) {
            'bayern' => ['r64', 'r32', 'r16', 'quarter', 'semi'],
            'first' => ['r64', 'r32', 'r16'],
            'second' => ['r64', 'r32'],
            default => ['r64'],
        };
        $bayern = $profile === 'bayern';
        $base = $market['per_club'][$tier];
        $normal = [
            'TV-Grundversorgung' => $base,
            'Ligaspielprämien' => 0,
            'Ligaplatzierungsprämie' => 0,
            'Nationaler Pokal' => $prizes('national', 0, 0, 0, $national),
            'International' => $bayern ? $prizes('cl', 6, 2, 4, ['r16', 'quarter']) : 0,
            'Youth League' => $bayern ? $prizes('youth', 3, 1, 0, ['r16']) : 0,
            'Nationale Jugendprämien' => $money['domestic_youth'],
        ];
        $stress = array_replace($normal, ['Nationaler Pokal' => $prizes('national', 0, 0, 0, ['r64']),
            'International' => 0, 'Youth League' => 0, 'Nationale Jugendprämien' => 0]);
        $operatingIncome = $money['sponsor'] + $money['stadium'] + $money['commercial'];
        $costs = $money['salary'] + $money['academy'] + $money['staff'] + $money['operations'] + $money['federation'];
        $score = static function (array $lines, int $w, int $d, int $r, int $income, int $costs, int $support) use (
            $tier, $clubs, $fixtures, $money, $prizePercent
        ): array {
            $league = CompetitionEconomyPreview::league($tier, $fixtures, $w, $d, $clubs, $r, $clubs <= 10 ? 2 : 3, false, 0);
            $lines['Ligaspielprämien'] = $league['Siegprämien'] + $league['Unentschieden'];
            $lines['Ligaplatzierungsprämie'] = $league['Platzierungsprämie'];
            foreach ($lines as $label => &$amount) {
                if ($label !== 'TV-Grundversorgung' && $label !== 'Nationale Jugendprämien') $amount = intdiv($amount * $prizePercent, 100);
            }
            unset($amount);
            $recurring = array_sum($lines) + $income + $support - $costs;
            return ['lines' => $lines, 'recurring' => $recurring, 'costs' => $costs,
                'income' => $income, 'support' => $support, 'closing' => $money['opening'] + $recurring,
                'record' => [$w, $d, $r]];
        };
        $normal = $score($normal, $wins, $draws, $rank, $operatingIncome, $costs, $money['solidarity']);
        $stressIncome = intdiv($money['sponsor'] * 80 + $money['stadium'] * 75 + $money['commercial'] * 80, 100);
        $stress = $score($stress, $stressWins, $stressDraws, $stressRank, $stressIncome, intdiv(($costs - $money['federation']) * 110, 100) + $money['federation'], 0);
        return ['normal' => $normal, 'stress' => $stress,
            'closing' => $normal['closing'] + $money['sales'] - $money['investment'],
            'stress_five' => $money['opening'] + 5 * $stress['recurring'],
            'legacy_tv' => $market['legacy_average'], 'legacy_placement' => self::LEGACY_PLACEMENT[$rank] ?? 0];
    }

    public static function budget(array $tv, int $prizePercent): array
    {
        $legacy = $oldBase = $placement = $matches = $promotion = $fees = $national = $legacyCup = 0;
        foreach ($tv['markets'] as $market) {
            $entrants = min(64, array_sum($market['clubs']));
            $roundCounts = ['r32' => 32, 'r16' => 16, 'quarter' => 8, 'semi' => 4, 'final' => 2, 'title' => 1];
            [, $entry, , , , $rounds] = CompetitionEconomyPreview::CUPS['national'];
            // Winner, runner-up, both finalists' participation and both clubs per tie.
            $legacyCup += 4500000 + ($entrants - 1) * 300000;
            $national += $entrants * $entry + 2 * ($entrants - 32) * $rounds['r64'];
            foreach ($roundCounts as $round => $count) $national += $rounds[$round] * $count;

            foreach ($market['clubs'] as $tier => $clubs) {
                [$base, $win, $draw, , $promoted] = CompetitionEconomyPreview::LEAGUE[$tier];
                $oldBase += $base * $clubs;
                $legacy += array_sum(array_slice(self::LEGACY_PLACEMENT, 0, $clubs));
                $fees += $clubs * self::FEES[$tier];
                $matches += intdiv($clubs * CompetitionEconomyPreview::REFERENCE_FIXTURES, 2) * max($win, 2 * $draw);
                if (2 * ($clubs - 1) !== CompetitionEconomyPreview::REFERENCE_FIXTURES) $matches += intdiv($clubs, 2);
                $promotion += 2 * $promoted;
                for ($rank = 1; $rank <= $clubs; $rank++) {
                    $payout = CompetitionEconomyPreview::league($tier, 2 * ($clubs - 1), 0, 0, $clubs, $rank, $clubs <= 10 ? 2 : 3, false, 0);
                    $placement += $payout['Platzierungsprämie'];
                }
            }
        }

        // Target cup formats. A win is budgeted for every main-phase match.
        $cups = [];
        foreach ([
            'cl' => [36, 8, 400000000, 500000000, ['playoff' => 16, 'r16' => 16, 'quarter' => 8, 'semi' => 4, 'final' => 2, 'title' => 1]],
            'el' => [36, 8, 200000000, 200000000, ['playoff' => 16, 'r16' => 16, 'quarter' => 8, 'semi' => 4, 'final' => 2, 'title' => 1]],
            'ecl' => [36, 6, 120000000, 120000000, ['playoff' => 16, 'r16' => 16, 'quarter' => 8, 'semi' => 4, 'final' => 2, 'title' => 1]],
            'youth' => [36, 6, 0, 0, ['r16' => 16, 'quarter' => 8, 'semi' => 4, 'final' => 2, 'title' => 1]],
        ] as $code => [$clubs, $fixtures, $contract, $pool, $roundCounts]) {
            [$label, $entry, $win, $draw, $ranks, $rounds] = CompetitionEconomyPreview::CUPS[$code];
            $cost = $clubs * $entry + intdiv($clubs * $fixtures, 2) * max($win, 2 * $draw) + 8 * array_sum($ranks);
            foreach ($roundCounts as $round => $count) $cost += $rounds[$round] * $count;
            $cappedPool = intdiv($contract * 70, 100) + $pool;
            $cups[$label] = ['cost' => intdiv($cost * $prizePercent, 100), 'funding' => $cappedPool];
        }
        return ['legacy' => $legacy, 'old_base' => $oldBase, 'placement' => intdiv($placement * $prizePercent, 100),
            'matches' => intdiv($matches * $prizePercent, 100), 'promotion' => intdiv($promotion * $prizePercent, 100),
            'national_cups' => intdiv($national * $prizePercent, 100), 'legacy_cups' => $legacyCup,
            'domestic_upper' => $tv['gross'] - $tv['club_pool'] + $fees, 'cups' => $cups];
    }
}

