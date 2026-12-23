<?php

class SponsorCenterService {
    public const SCOPES=['local'=>'Lokal','regional'=>'Regional','national'=>'National','international'=>'International','global'=>'Global'];

    public static function allowsMarket(DbConnection $db,int $sponsor,int $club): bool {
        if (!ClubManagementService::ready($db)) return true;
        $scope=ClubManagementService::query($db,'SELECT scope,targets FROM sponsor_market_scope WHERE sponsor_id=?',[$sponsor])[0]??[];
        if (!$scope) return true;
        $where=ClubManagementService::query($db,'SELECT V.liga_id,L.country_code,L.land FROM verein V LEFT JOIN liga L ON L.id=V.liga_id WHERE V.id=?',[$club])[0]??[];
        $country=trim((string)($where['country_code']??''));
        $country=$country!==''?strtoupper($country):SponsorsDataService::normalizeCountryCodeForSponsor($where['land']??'');
        $targets=json_decode($scope['targets'],true);
        return match($scope['scope']) {
            'local'=>in_array($club,$targets,true),
            'regional'=>in_array((int)($where['liga_id']??0),$targets,true),
            'national','international'=>in_array($country,$targets,true),
            'global'=>true,
            default=>false,
        };
    }

    public static function token(): string {
        return $_SESSION['sponsor_center_token'] ??= bin2hex(random_bytes(32));
    }

    public static function requirePost(): void {
        $token = $_POST['sponsor_token'] ?? null;
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_string($token)
            || !isset($_SESSION['sponsor_center_token']) || !hash_equals($_SESSION['sponsor_center_token'], $token)) {
            throw new BusinessRuleException('Bitte lade die Sponsoringzentrale neu und sende das Formular erneut.');
        }
    }

    public static function season(DbConnection $db, int $clubId): array {
        $result = $db->querySelect('S.id,S.name', 'saison AS S INNER JOIN verein AS V ON V.liga_id=S.liga_id',
            "V.id=%d AND S.beendet='0' ORDER BY S.id DESC", $clubId, 1);
        $row = $result->fetch_array();
        $result->free();
        return $row ?: [];
    }

    public static function isPreseason(DbConnection $db, int $clubId, ?int $seasonId = null): bool {
        $days = max(0, min(90, (int) getConfig('sponsor_preseason_days', 21)));
        $seasonId ??= (int) (self::season($db, $clubId)['id'] ?? 0);
        if (!$days || !$seasonId) return false;
        $result = $db->querySelect('MIN(datum) AS first_match', 'spiel',
            "saison_id=%d AND spieltyp='Ligaspiel' AND (home_verein=%d OR gast_verein=%d)",
            [$seasonId, $clubId, $clubId], 1);
        $row = $result->fetch_array();
        $result->free();
        $now = getNowAsTimestamp();
        return (int) $row['first_match'] > $now && (int) $row['first_match'] <= $now + $days * 86400;
    }

    public static function profiles(DbConnection $db, array $sponsorIds): array {
        $ids = array_filter(array_unique(array_map('intval', $sponsorIds)));
        if (!$ids) return [];
        $market=[];
        if (ClubManagementService::ready($db)) {
            $market=array_column(ClubManagementService::query($db,'SELECT sponsor_id,scope FROM sponsor_market_scope WHERE sponsor_id IN ('.implode(',',$ids).')'),'scope','sponsor_id');
        }
        $result = $db->querySelect('*', 'sponsor', 'id IN (' . implode(',', $ids) . ')');
        $profiles = [];
        while ($row = $result->fetch_array()) {
            $flexibility = ['conservative' => 35, 'normal' => 55, 'generous' => 78];
            $base = max(1, (int) $row['base_amount']);
            $risk = 20 + min(65, (int) round(((int) $row['bonus_top5'] + (int) $row['bonus_international'] + (int) $row['bonus_cup'] + 10 * (int) $row['b_sieg']) * 50 / $base));
            $profiles[(int) $row['id']] = [
                'name' => $row['name'], 'picture' => $row['bild'], 'country' => $row['country_code'],
                'global' => (bool) $row['is_global'], 'geography'=>self::SCOPES[$market[$row['id']]??($row['is_global']?'global':(!empty($row['liga_id'])?'regional':'national'))], 'industry' => $row['profile_industry'] ?? '',
                'category' => $row['sponsor_type'], 'min_score' => (int) ($row['profile_min_score'] ?? 0),
                'exclusivity' => $row['profile_exclusivity'] ?? 'none',
                'attributes' => [
                    'Finanzkraft' => self::rating($row['profile_finance'] ?? min(100, round(32 + log10($base) * 8))),
                    'Verhandlungsbereitschaft' => self::rating($row['profile_flexibility'] ?? ($flexibility[$row['negotiation_profile']] ?? 55)),
                    'Risikobereitschaft' => self::rating($row['profile_risk'] ?? $risk),
                    'Erfolgsorientierung' => self::rating($row['profile_ambition'] ?? (35 + $risk / 2)),
                    'Langfristiges Interesse' => self::rating($row['profile_longevity'] ?? (30 + 7 * (int) $row['max_contract_seasons'])),
                ],
            ];
        }
        $result->free();
        return $profiles;
    }

    public static function satisfaction(array $contract, array $context, array $profile): array {
        $played = (int) ($context['played'] ?? 0);
        $rank = (int) $context['rank'];
        $target = max(1, (int) $contract['target_placement']);
        $ambition = (int) ($profile['attributes']['Erfolgsorientierung'] ?? 60);
        $factors = [
            'Sportliche Entwicklung' => $played && $rank ? max(-18, min(14, (int) round(($target - $rank) * (0.9 + $ambition / 100)))) : 0,
            'Internationale Präsenz' => $context['international_participant'] ? 5 : 0,
            'Fanbeliebtheit' => (int) round(((int) ($context['fans'] ?? 50) - 50) / 7),
            'Sponsoringzentrum' => (int) round(35 * ($context['campus_bonus'] ?? 0)),
            'Jüngster Vereinserfolg' => (int)($context['title_impact']??0),
            'Internationales Fanclub-Netzwerk' => (int)round(35*($context['fan_center_bonus']??0)),
        ];
        return ['score' => self::rating(70 + array_sum($factors)), 'factors' => $factors];
    }

    public static function leagueTerms(DbConnection $db,int $contract): array {
        if (!ClubManagementService::ready($db)) return [];
        return ClubManagementService::query($db,'SELECT promotion_pct,relegation_pct FROM club_sponsor_league_terms WHERE contract_id=?',[$contract])[0]??[];
    }

    public static function baseForSeason(DbConnection $db,array $contract,int $league): int {
        $base=(int)$contract['base_amount'];
        $terms=self::leagueTerms($db,(int)$contract['id']);
        if (!$terms) return $base;
        $levels=ClubManagementService::query($db,'SELECT P.league_level baseline,L.league_level current_level
            FROM saison S JOIN liga P ON P.id=S.liga_id JOIN liga L ON L.id=? WHERE S.id=?',
            [$league,(int)$contract['start_season_id']])[0]??[];
        if (empty($levels['baseline']) || empty($levels['current_level'])) return $base;
        $tier=(int)$levels['current_level']<=>(int)$levels['baseline'];
        $pct=match($tier){-1=>(int)$terms['promotion_pct'],1=>-(int)$terms['relegation_pct'],default=>0};
        return max(0,(int)round($base*(1+$pct/100)));
    }

    public static function eventPartners(DbConnection $db,int $club,int $season,int $cost): array {
        if (!ClubManagementService::ready($db) || !$season || $cost<2) return [];
        return ClubManagementService::query($db,"SELECT C.id,S.name,LEAST(T.max_amount,?) AS amount
            FROM club_sponsor_event_terms T JOIN club_sponsor_contract C ON C.id=T.contract_id JOIN sponsor S ON S.id=C.sponsor_id
            LEFT JOIN club_sponsor_event_grant G ON G.contract_id=C.id AND G.season_id=?
            WHERE C.club_id=? AND C.active=1 AND C.remaining_seasons>0 AND T.max_amount>0 AND G.action_id IS NULL ORDER BY amount DESC,C.id",
            [(int)floor($cost*.65),$season,$club]);
    }

    public static function relationship(DbConnection $db,int $club,int $sponsor,int $satisfaction): array {
        $rows=ClubManagementService::query($db,"SELECT DISTINCT I.season_id FROM club_sponsor_income I JOIN club_sponsor_contract C ON C.id=I.contract_id
            WHERE I.club_id=? AND C.sponsor_id=? AND I.income_type='base' AND I.season_id>0",[$club,$sponsor]);
        $seasons=count($rows);
        $loyalty=min(100,35+$seasons*9);
        $renewal=self::rating(round(.25*$loyalty+.75*$satisfaction));
        return compact('seasons','loyalty','renewal');
    }

    public static function income(DbConnection $db, int $clubId): array {
        $result = $db->querySelect("I.season_id,S.name,SUM(I.amount) AS total,SUM(CASE WHEN I.income_type='base' THEN I.amount ELSE 0 END) AS guaranteed",
            'club_sponsor_income AS I LEFT JOIN saison AS S ON S.id=I.season_id',
            'I.club_id=%d GROUP BY I.season_id,S.name ORDER BY I.season_id DESC', $clubId);
        $income = [];
        while ($row = $result->fetch_array()) {
            $income[] = $row + ['label' => $row['name'] ?: 'Ohne Saison'];
        }
        $result->free();
        return $income;
    }

    public static function stadium(WebSoccer $websoccer, DbConnection $db, int $clubId): array {
        $stadium = StadiumsDataService::getStadiumByTeamId($websoccer, $db, $clubId);
        if (!$stadium) return [];
        $capacity = 0;
        foreach (['places_stands', 'places_seats', 'places_stands_grand', 'places_seats_grand', 'places_vip'] as $key) {
            $capacity += (int) ($stadium[$key] ?? 0);
        }
        $naming = StadiumSponsoringDataService::getActiveNamingContract($db, $clubId);
        $ads = StadiumSponsoringDataService::getActiveAdContracts($db, $clubId);
        $slots = StadiumSponsoringDataService::isAdsEnabled() && $capacity >= StadiumSponsoringDataService::adsMinCapacity()
            ? StadiumSponsoringDataService::calculateAdSlotsFromCapacity($capacity) : 0;
        $labels = [];
        $annualAds = 0;
        foreach ($ads as $ad) {
            $slot = (int) $ad['slot_index'];
            $labels[$slot] = $ad['sponsor_name'];
            $slots = max($slots, $slot);
            $annualAds += (int) $ad['amount_per_home_match'];
        }
        $annualNaming = (int) ($naming['amount_per_season'] ?? 0);
        return [
            'name' => $stadium['name'], 'capacity' => $capacity, 'picture' => $stadium['picture'], 'naming' => $naming,
            'ads' => $labels, 'slots' => $slots, 'annual_ads' => $annualAds,
            'annual_naming' => $annualNaming, 'annual' => $annualNaming + $annualAds,
        ];
    }

    public static function staffReport(WebSoccer $env, DbConnection $db, int $club, string $task, array $rules, bool $automatic = false): string {
        if ($task === 'sponsor_renew') {
            $contracts = SponsorsDataService::getActiveContractsByClubId($env, $db, $club);
            $expiring = array_filter($contracts, static fn($contract) => (int) $contract['remaining_seasons'] === 1);
            return $expiring ? 'Verlängerung prüfen: ' . implode(', ', array_column($expiring, 'name')) . '.' : '';
        }
        $authorized = !ClubManagementService::ready($db) && $task === 'sponsor_sign' && $automatic && ($rules['approval'] ?? true) === false
            && !empty($rules['sponsor_min_base']) && !empty($rules['sponsor_max_seasons']);
        if ($task === 'sponsor' || ($task === 'sponsor_sign' && !$authorized)) {
            $negotiations = SponsorsDataService::getNegotiationsByClubId($db, $club);
            if (!$negotiations) return '';
            $names = implode(', ', array_column($negotiations, 'name'));
            return $task === 'sponsor_sign' ? "Gegenangebote zur Freigabe: $names." : "Laufende Sponsorenverhandlungen prüfen: $names.";
        }
        if ($task === 'sponsor_ads' || $task === 'sponsor_naming') {
            $stadium = self::stadium($env, $db, $club);
            if (!$stadium) return '';
            $free = max(0, $stadium['slots'] - count($stadium['ads']));
            if ($task === 'sponsor_ads') return $free ? "$free freie Werbeflächen in " . $stadium['name'] . '.' : '';
            return !$stadium['naming'] && StadiumSponsoringDataService::isNamingEnabled() && $stadium['capacity'] >= StadiumSponsoringDataService::namingMinCapacity()
                ? 'Namensrechte für ' . $stadium['name'] . ' sind frei.' : '';
        }
        if (!SponsorsDataService::canClubChooseSponsors($env, $db, $club)) return '';
        $offers = [];
        foreach (SponsorsDataService::getOpenSlotsByClubId($db, $club) as $category => $slots) {
            if ($slots) $offers = array_merge($offers, SponsorsDataService::getSponsorOffersForSlot($env, $db, $club, $category));
        }
        $penaltyLimit = (int) ($rules['fee'] ?? 0);
        $offers = array_filter($offers, static fn($offer) => $offer['status'] === 'open' && (!$penaltyLimit || floor((int) $offer['base_amount'] * .35) <= $penaltyLimit));
        usort($offers, static fn($a,$b) => (int) $b['deal_score'] <=> (int) $a['deal_score']);
        if ($authorized) {
            $profiles = self::profiles($db, array_column($offers, 'sponsor_id'));
            foreach ($offers as $offer) {
                if ($offer['source'] !== 'market' || $offer['base_amount'] < $rules['sponsor_min_base']
                    || $offer['offered_seasons'] > $rules['sponsor_max_seasons'] || floor($offer['base_amount'] * .35) > $penaltyLimit
                    || ($profiles[(int)$offer['sponsor_id']]['exclusivity'] ?? '') !== 'none') continue;
                try {
                    SponsorsDataService::chooseSponsorForSlot($env, $db, $club, (int) $offer['id']);
                    return $offer['name'] . ' innerhalb der freigegebenen Grenzen verpflichtet.';
                } catch (BusinessRuleException $error) {
                    continue;
                }
            }
            return 'Kein Angebot erfüllte die Freigabe für den automatischen Abschluss.';
        }
        return $offers ? 'Bestbewertete Angebote nach Prüfung: ' . implode(', ', array_column(array_slice($offers, 0, 3), 'name')) . '.' : '';
    }

    private static function rating($value): int {
        return max(0, min(100, (int) round($value)));
    }
}

