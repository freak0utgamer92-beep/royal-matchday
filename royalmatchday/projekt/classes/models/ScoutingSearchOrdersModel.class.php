<?php

require_once(__DIR__ . '/ScoutingWatchlistModel.class.php');
require_once(__DIR__ . '/../services/ScoutingSearchOrderDataService.class.php');
require_once(__DIR__ . '/../services/ScoutingScoutDataService.class.php');
require_once(__DIR__ . '/../services/ScoutingPoolDataService.class.php');

class ScoutingSearchOrdersModel extends ScoutingWatchlistModel {
        public function getTemplateParameters() {
                $clubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
                if ($clubId < 1) {
                        throw new Exception(getMessage("feature_requires_team"));
                }

                ScoutingPoolDataService::runDiscoveryTicks($this->_db, $clubId);
                ScoutingPoolDataService::runWebsoccerDiscoveryTicks($this->_db, $clubId);

                $clubScouts = ScoutingScoutDataService::getClubScouts($this->_db, $clubId);
                $orders = $this->decorateOrders(ScoutingSearchOrderDataService::getActive($this->_db, $clubId), $clubScouts);
                $regions = $this->availableRegions();
                $geoOptions = $this->buildGeoOptions();
                $countryLeaguesMap = $this->buildCountryLeaguesMap($geoOptions);
                $coverage = ScoutingScoutDataService::getCoverageByContinent($this->_db, $clubId);
                $networkCoverage = ScoutingScoutDataService::getNetworkCoverage($this->_db, $clubId);
                $kpis = $this->buildKpis(0, ScoutingScoutDataService::getKpis($this->_db, $clubId), $networkCoverage);
                $kpis[1]['value'] = (string) count($orders);
                $kpis[1]['hint'] = count($orders) ? 'aktiv' : 'noch kein Auftrag';
                $kpis[2]['value'] = (string) count($clubScouts);
                $kpis[2]['hint'] = count($clubScouts) ? 'verfügbar' : 'Scoutmarkt folgt';

                return array(
                        "scouting_kpis" => $kpis,
                        "scouting_search_orders" => $orders,
                        "scouting_scouts" => $clubScouts,
                        "scouting_reports" => array(),
                        "scouting_coverage" => $coverage,
                        "scouting_network_coverage" => $networkCoverage,
                        "scouting_order_slots_used" => count($orders),
                        "scouting_order_slots_max" => 10,
                        "scouting_regions" => $regions,
                        "scouting_geo_options" => $geoOptions,
                        "scouting_country_leagues_map" => $countryLeaguesMap,
                        "scouting_nationality_options" => $this->loadNationalityOptionsFromDb(),
                        "scouting_country_options" => $this->flattenGeoOptions($geoOptions, 'countries'),
                        "scouting_league_options" => $this->flattenGeoOptions($geoOptions, 'leagues'),
                        "scouting_duration_options" => array(1, 3, 7, 10, 14, 30)
                );
        }

        private function decorateOrders(array $rows, array $clubScouts) {
                $scoutNames = array();
                foreach ($clubScouts as $scout) {
                        $scoutNames[(int) $scout['id']] = (string) $scout['name'];
                }
                $out = array();
                foreach ($rows as $row) {
                        $position = (string) ($row['position'] ?? 'ST');
                        $positionGeneral = (string) ($row['position_general'] ?? '');
                        $positionSpecific = (string) ($row['position_specific'] ?? '');
                        $ageMin = (int) ($row['age_min'] ?? 17);
                        $ageMax = (int) ($row['age_max'] ?? 22);
                        $potential = (int) ($row['potential_min'] ?? 85);
                        $regions = $this->labelList((string) ($row['regions'] ?? ''));
                        $nationalityRegion = (string) ($row['nationality_region'] ?? '');
                        $nationalityCountry = (string) ($row['nationality_country'] ?? '');
                        $priority = (string) ($row['priority'] ?? 'medium');
                        $row['countries_map'] = $this->decodeMap($row['countries'] ?? '');
                        $row['leagues_map'] = $this->decodeMap($row['leagues'] ?? '');
                        $locationLabel = $this->locationLabel($row['countries_map'], $row['leagues_map'], $regions);

                        // Potential display label
                        $potentialLabel = $this->potentialLabel($potential);

                        $title = $this->positionTitle($position);
                        if ($positionSpecific && $positionGeneral) {
                                $title = $this->positionTitle($positionSpecific);
                        }

                        $metaParts = array();
                        $metaParts[] = $ageMin . '-' . $ageMax . ' Jahre';
                        $metaParts[] = 'Pot. ' . $potentialLabel;
                        $metaParts[] = $locationLabel;

                        if ($nationalityCountry) {
                                $metaParts[] = 'Nationalität: ' . $nationalityCountry;
                        } elseif ($nationalityRegion) {
                                $metaParts[] = 'Nationalität: ' . $this->regionLabel($nationalityRegion);
                        }

                        $meta = implode(' - ', $metaParts);

                        $marketValueMax = (int) ($row['market_value_max'] ?? 0);
                        $market = '';
                        if ($marketValueMax > 0) {
                                $marketValueInMillions = $marketValueMax / 1000000;
                                $market = 'Marktwert max. ' . number_format($marketValueInMillions, 1, ',', '.') . ' Mio ' . getConfig('game_currency');
                        } else {
                                $market = 'Marktwert offen';
                        }

                        $hitBreakdown = $this->countDiscoveryHits((int) ($row['id'] ?? 0));
                        $sourceLabels = $this->sourceLabels((string) ($row['sources'] ?? ''));

                        $out[] = array(
                                'id' => (int) ($row['id'] ?? 0),
                                'title' => $title,
                                'meta' => $meta,
                                'market' => $market,
                                'progress' => ScoutingSearchOrderDataService::computeProgress($row),
                                'hits' => $hitBreakdown['total'],
                                'pool_hits' => $hitBreakdown['pool'],
                                'ws_hits' => $hitBreakdown['websoccer'],
                                'source_labels' => $sourceLabels,
                                'has_pool_source' => $this->hasSource((string) ($row['sources'] ?? ''), 'pool') || $this->hasSource((string) ($row['sources'] ?? ''), 'scoutingpool'),
                                'priority' => $priority,
                                'priority_label' => $this->priorityLabel($priority),
                                'created' => date('d.m.Y', (int) ($row['created_at'] ?? getNowAsTimestamp())),
                                'scout' => !empty($row['scout_id']) && isset($scoutNames[(int) $row['scout_id']]) ? $scoutNames[(int) $row['scout_id']] : 'Automatisch zuweisen',
                                'raw' => $row
                        );
                }
                return $out;
        }

        private function potentialLabel($potential) {
                $potential = (int) $potential;
                if ($potential === 101) return 'Potential +20';
                if ($potential === 102) return 'Potential +50';
                return max(1, min(99, (int) $potential)) . '+';
        }

        private function countDiscoveryHits($orderId) {
                $pool = $this->countDiscoveries('scouting_pool_discoveries', $orderId);
                $websoccer = $this->countDiscoveries('scouting_ws_discoveries', $orderId);

                return array(
                        'pool' => $pool,
                        'websoccer' => $websoccer,
                        'total' => $pool + $websoccer
                );
        }

        private function countDiscoveries($table, $orderId) {
                if ($orderId < 1 || !$this->tableExists($table)) return 0;

                $res = @$this->_db->querySelect('COUNT(*) AS c', $table, 'search_order_id = %d', (int) $orderId, 1);
                if ($res) {
                        $row = $res->fetch_array();
                        $res->free();
                        return (int) ($row['c'] ?? 0);
                }

                return 0;
        }

        private function sourceLabels($csv) {
                $map = array(
                        'pro' => 'Profivereine',
                        'youth' => 'Jugendteams',
                        'reserve' => 'Reserve',
                        'pool' => 'Externe Pool-Datenbank',
                        'scoutingpool' => 'Externe Pool-Datenbank',
                        'free' => 'Vertragslose Spieler'
                );

                $labels = array();
                foreach (explode(',', strtolower((string) $csv)) as $source) {
                        $source = trim($source);
                        if ($source === '') continue;
                        $labels[] = isset($map[$source]) ? $map[$source] : ucfirst($source);
                }

                return array_values(array_unique($labels));
        }

        private function hasSource($csv, $needle) {
                foreach (explode(',', strtolower((string) $csv)) as $source) {
                        if (trim($source) === strtolower((string) $needle)) {
                                return true;
                        }
                }

                return false;
        }

        private function locationLabel(array $countriesMap, array $leaguesMap, $regionFallback) {
                $countries = $this->flattenMapValues($countriesMap);
                $leagues = $this->flattenMapValues($leaguesMap);
                if (count($countries) || count($leagues)) {
                        if (count($countries) === 1 && count($leagues) === 1) {
                                return $countries[0] . ' / ' . $leagues[0];
                        }
                        $parts = array();
                        if (count($countries)) {
                                $parts[] = (count($countries) === 1 ? 'Land: ' : 'Länder: ') . implode(', ', array_slice($countries, 0, 3)) . (count($countries) > 3 ? ' +' . (count($countries) - 3) : '');
                        }
                        if (count($leagues)) {
                                $parts[] = (count($leagues) === 1 ? 'Liga: ' : 'Ligen: ') . implode(', ', array_slice($leagues, 0, 3)) . (count($leagues) > 3 ? ' +' . (count($leagues) - 3) : '');
                        }
                        return implode(' | ', $parts);
                }
                return strlen((string) $regionFallback) ? (string) $regionFallback : 'Alle Regionen';
        }

        private function flattenMapValues(array $map) {
                $out = array();
                foreach ($map as $values) {
                        if (!is_array($values)) $values = array($values);
                        foreach ($values as $value) {
                                $value = trim((string) $value);
                                if ($value !== '') $out[$value] = $value;
                        }
                }
                return array_values($out);
        }

        private function positionTitle($position) {
                $map = array(
                        'ST' => 'Mittelstürmer', 'IV' => 'Innenverteidiger',
                        'ZM' => 'Zentraler Mittelfeldspieler', 'TW' => 'Torwart',
                        'LA' => 'Linksaußen', 'RA' => 'Rechtsaußen',
                        'LV' => 'Linksverteidiger', 'RV' => 'Rechtsverteidiger',
                        'DM' => 'Defensives Mittelfeld', 'OM' => 'Offensives Mittelfeld'
                );
                return $map[$position] ?? $position;
        }

        private function priorityLabel($priority) {
                if ($priority === 'high') return 'Hoch';
                if ($priority === 'low') return 'Niedrig';
                return 'Mittel';
        }

        private function labelList($csv) {
                $map = array(
                        'europe' => 'Europa', 'southamerica' => 'Südamerika',
                        'africa' => 'Afrika', 'asia' => 'Asien',
                        'northamerica' => 'Nordamerika', 'oceania' => 'Ozeanien'
                );
                $labels = array();
                foreach (explode(',', $csv) as $key) {
                        $key = trim($key);
                        if (isset($map[$key])) $labels[] = $map[$key];
                }
                return implode(', ', $labels);
        }

        protected function regionLabel($region) {
                $map = array(
                        'europe' => 'Europa', 'southamerica' => 'Südamerika',
                        'africa' => 'Afrika', 'asia' => 'Asien',
                        'northamerica' => 'Nordamerika', 'oceania' => 'Ozeanien'
                );
                return $map[$region] ?? $region;
        }

        private function availableRegions() {
                return array(
                        array('key' => 'europe', 'label' => 'Europa'),
                        array('key' => 'southamerica', 'label' => 'Südamerika'),
                        array('key' => 'africa', 'label' => 'Afrika'),
                        array('key' => 'asia', 'label' => 'Asien'),
                        array('key' => 'northamerica', 'label' => 'Nordamerika'),
                        array('key' => 'oceania', 'label' => 'Ozeanien')
                );
        }

        private function decodeMap($json) {
                $data = json_decode((string) $json, true);
                if (!is_array($data)) return array();
                foreach ($data as $key => $value) {
                        if (!is_array($value)) {
                                $data[$key] = strlen((string) $value) ? array((string) $value) : array();
                        }
                }
                return $data;
        }

        /**
         * Build geo options ONLY from selectable league/pool data.
         * No hardcoded defaults — only what actually exists in the game.
         */
        private function buildGeoOptions() {
                $geo = array();
                foreach ($this->availableRegions() as $region) {
                        $geo[$region['key']] = array(
                                'label' => $region['label'],
                                'countries' => array(),
                                'leagues' => array()
                        );
                }

                // Load league rows with country association from DB only
                foreach ($this->loadLeagueRowsFromDb() as $row) {
                        $league = trim((string) ($row['league'] ?? ''));
                        $country = trim((string) ($row['country'] ?? ''));
                        if ($league === '') continue;

                        // Determine region
                        $key = '';
                        if ($country !== '') $key = $this->regionKeyForCountry($country);
                        if (!$key) $key = $this->regionKeyForLeague($league);
                        if (!isset($geo[$key])) continue;

                        // Add country to region if not yet present
                        if ($country !== '' && !in_array($country, $geo[$key]['countries'])) {
                                $geo[$key]['countries'][] = $country;
                        }
                        // Add league to region if not yet present
                        if (!in_array($league, $geo[$key]['leagues'])) {
                                $geo[$key]['leagues'][] = $league;
                        }
                }

                // Also load countries configured directly on pool sources, even if no specific league is selected.
                foreach ($this->loadPoolSourceCountriesFromDb() as $country) {
                        $key = $this->regionKeyForCountry($country);
                        if (!$key || !isset($geo[$key])) continue;
                        if (!in_array($country, $geo[$key]['countries'])) {
                                $geo[$key]['countries'][] = $country;
                        }
                }

                foreach ($geo as $key => $data) {
                        $geo[$key]['countries'] = $this->uniqueSorted($data['countries']);
                        $geo[$key]['leagues'] = $this->uniqueSorted($data['leagues']);
                }
                return $geo;
        }

        /**
         * Build a flat map: country => [leagues] for JS cascading dropdowns.
         * A league is associated with a country if the liga/scouting_pool_sources table links them.
         */
        private function buildCountryLeaguesMap(array $geoOptions) {
                $map = array();
                foreach ($this->loadLeagueRowsFromDb() as $row) {
                        $league = trim((string) ($row['league'] ?? ''));
                        $country = trim((string) ($row['country'] ?? ''));
                        if ($league === '' || $country === '') continue;
                        if (!isset($map[$country])) $map[$country] = array();
                        if (!in_array($league, $map[$country])) $map[$country][] = $league;
                }
                // Sort each country's leagues
                foreach ($map as $country => $leagues) {
                        sort($map[$country], SORT_NATURAL | SORT_FLAG_CASE);
                }
                return $map;
        }

        /**
         * Load league rows (name + country) from DB tables only — no hardcoded values.
         */
        private function loadLeagueRowsFromDb() {
                $rows = array();
                $sources = array(
                        array('liga', 'name', 'land'),
                        array('liga', 'name', 'country'),
                        array('scouting_pool_sources', 'category', 'country'),
                        array('scouting_pool_sources', 'name', 'country'),
                        array('league', 'name', 'country'),
                        array('league', 'name', 'land'),
                        array('youth_league', 'name', 'country')
                );
                $seen = array();
                foreach ($sources as $source) {
                        $table = $source[0];
                        $nameCol = $source[1];
                        $countryCol = $source[2];
                        if (!$this->tableExists($table)) continue;
                        if (!$this->columnExists($table, $nameCol)) continue;
                        $hasCountry = $this->columnExists($table, $countryCol);
                        $countrySql = $hasCountry ? (", `" . $countryCol . "` AS country") : ", '' AS country";
                        $sql = "SELECT DISTINCT `" . $nameCol . "` AS league" . $countrySql
                                . " FROM `" . $table . "` WHERE `" . $nameCol . "` IS NOT NULL AND `" . $nameCol . "` <> '' LIMIT 500";
                        $res = @$this->_db->connection->query($sql);
                        if (!$res) continue;
                        while ($row = $res->fetch_array()) {
                                $league = trim((string) ($row['league'] ?? ''));
                                $country = trim((string) ($row['country'] ?? ''));
                                if ($league === '' || $this->isGenericPoolLeagueLabel($league)) continue;
                                $k = $league . '||' . $country;
                                if (isset($seen[$k])) continue;
                                $seen[$k] = true;
                                $rows[] = array('league' => $league, 'country' => $country);
                        }
                        $res->free();
                }
                return $rows;
        }

        /**
         * Load country names configured as pool source countries.
         */
        private function loadPoolSourceCountriesFromDb() {
                return $this->uniqueSorted($this->safeDistinct('scouting_pool_sources', 'country'));
        }

        private function isGenericPoolLeagueLabel($league) {
                $key = preg_replace('/[^a-z0-9]+/', '', $this->normalizeGeoText($league));
                return in_array($key, array(
                        'scoutingpool',
                        'scouting',
                        'pool',
                        'transfermarkt',
                        'quelle',
                        'quellen',
                        'source',
                        'sources',
                        'extern',
                        'external'
                ), true);
        }

        /**
         * Load nationality options from DB only — for the Nationalität filter.
         */
        private function loadNationalityOptionsFromDb() {
                $values = array();
                $sources = array(
                        array('spieler', 'nation'),
                        array('youthplayer', 'nation'),
                        array('scouting_pool_players', 'nationality'),
                        array('verein', 'land')
                );
                foreach ($sources as $source) {
                        $values = array_merge($values, $this->safeDistinct($source[0], $source[1]));
                }
                return $this->uniqueSorted($values);
        }

        private function flattenGeoOptions(array $geo, $field) {
                $out = array();
                foreach ($geo as $row) {
                        if (!empty($row[$field]) && is_array($row[$field])) $out = array_merge($out, $row[$field]);
                }
                return $this->uniqueSorted($out);
        }

        private function regionKeyForCountry($country) {
                $needle = $this->normalizeGeoText($country);
                // Mapping table — used ONLY for region assignment, not for display
                $regionMap = array(
                        'europe' => array('deutschland', 'spanien', 'england', 'frankreich', 'italien', 'portugal', 'niederlande', 'belgien', 'kroatien', 'schweden', 'norwegen', 'daenemark', 'oesterreich', 'schweiz', 'polen', 'tschechien', 'slowakei', 'tuerkei', 'schottland', 'wales', 'irland', 'griechenland', 'serbien', 'russland', 'ukraine', 'ungarn', 'rumaenien', 'bulgarien', 'slowenien', 'bosnien', 'albanien', 'finnland', 'island', 'nordirland', 'luxemburg', 'zypern', 'mazedonien', 'weissrussland', 'litauen', 'lettland', 'estland', 'moldawien', 'liechtenstein', 'san marino', 'andorra', 'malta', 'kosovo'),
                        'southamerica' => array('brasilien', 'argentinien', 'uruguay', 'chile', 'kolumbien', 'peru', 'paraguay', 'ecuador', 'bolivien', 'venezuela'),
                        'africa' => array('nigeria', 'marokko', 'ghana', 'senegal', 'kamerun', 'elfenbeinkueste', 'aegypten', 'suedafrika', 'algerien', 'tunesien', 'mali', 'burkina faso', 'guinea', 'mosambik', 'simbabwe', 'kenia', 'tansania', 'angola', 'sambia', 'madagaskar', 'kongo', 'ethiopia', 'aethiopien', 'ruanda', 'libyen', 'gabun'),
                        'asia' => array('japan', 'suedkorea', 'china', 'saudi-arabien', 'katar', 'iran', 'australien', 'vae', 'irak', 'indien', 'usbekistan', 'vietnam', 'thailand', 'indonesien', 'jordanien', 'syrien', 'bahrain', 'oman', 'israel', 'kasachstan'),
                        'northamerica' => array('usa', 'mexiko', 'kanada', 'costa rica', 'jamaika', 'el salvador', 'guatemala', 'honduras', 'panama', 'trinidad'),
                        'oceania' => array('australien', 'neuseeland', 'fidschi', 'papua-neuguinea', 'salomonen')
                );
                foreach ($regionMap as $region => $candidates) {
                        if (in_array($needle, $candidates, true)) return $region;
                }
                // Fuzzy: check if needle contains any candidate
                foreach ($regionMap as $region => $candidates) {
                        foreach ($candidates as $candidate) {
                                if (strpos($needle, $candidate) !== false || strpos($candidate, $needle) !== false) {
                                        return $region;
                                }
                        }
                }
                return '';
        }

        private function regionKeyForLeague($league) {
                $text = $this->normalizeGeoText($league);
                if (preg_match('/bundesliga|laliga|premier.league|serie.a|ligue.1|eredivisie|liga.portugal|primeira.liga|superliga|allsvenskan|ekstraklasa|eliteserien|super.lig|greek.super|russian.premier|czech.first|austrian.bundesliga|belgian.first|swiss.super/', $text)) return 'europe';
                if (preg_match('/brasile|argentina|uruguay|chile|colombia|peru|paraguay|ecuador|sudamer/', $text)) return 'southamerica';
                if (preg_match('/africa|egypt|botola|premier.soccer|nigerian|ghanian|linafoot|morocco|senegal|camero/', $text)) return 'africa';
                if (preg_match('/j1.league|k.league|saudi|qatar|iran|chinese|a-league|csl|afc|j-league|acl|k1-league/', $text)) return 'asia';
                if (preg_match('/mls|liga.mx|canadian|concacaf|nasl|usl|costa.rica|jamaika|mexiko/', $text)) return 'northamerica';
                if (preg_match('/a-league|new.zealand|auckland|wellington|oceania|ofc/', $text)) return 'oceania';
                return '';
        }

        private function normalizeGeoText($value) {
                $value = strtolower(trim((string) $value));
                return strtr($value, array('ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e', 'á' => 'a', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n'));
        }

        private function safeDistinct($table, $column) {
                $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $table);
                $column = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $column);
                if ($table === '' || $column === '' || !$this->tableExists($table) || !$this->columnExists($table, $column)) {
                        return array();
                }
                $out = array();
                $sql = "SELECT DISTINCT `" . $column . "` AS value FROM `" . $table . "` WHERE `" . $column . "` IS NOT NULL AND `" . $column . "` <> '' ORDER BY `" . $column . "` ASC LIMIT 500";
                $res = @$this->_db->connection->query($sql);
                if ($res) {
                        while ($row = $res->fetch_array()) {
                                $out[] = (string) $row['value'];
                        }
                        $res->free();
                }
                return $out;
        }

        private function tableExists($table) {
                $res = @$this->_db->connection->query("SHOW TABLES LIKE '" . $this->_db->connection->real_escape_string((string) $table) . "'");
                $exists = ($res && $res->num_rows > 0);
                if ($res) $res->free();
                return $exists;
        }

        private function columnExists($table, $column) {
                $res = @$this->_db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $this->_db->connection->real_escape_string((string) $column) . "'");
                $exists = ($res && $res->num_rows > 0);
                if ($res) $res->free();
                return $exists;
        }

        private function uniqueSorted(array $values) {
                $out = array();
                foreach ($values as $value) {
                        $value = trim(preg_replace('/\s+/', ' ', (string) $value));
                        if ($value === '' || strlen($value) > 80) continue;
                        $out[$value] = $value;
                }
                ksort($out, SORT_NATURAL | SORT_FLAG_CASE);
                return array_values($out);
        }
}

?>
