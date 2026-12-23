<?php

require_once(__DIR__ . '/ScoutingWatchlistModel.class.php');
require_once(__DIR__ . '/../services/ScoutingScoutDataService.class.php');
require_once(__DIR__ . '/../services/ScoutingSearchOrderDataService.class.php');
require_once(__DIR__ . '/../services/ScoutingRegionNetworkDataService.class.php');

class ScoutingRegionsModel extends ScoutingWatchlistModel {
        public function getTemplateParameters() {
                $clubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
                if ($clubId < 1) {
                        throw new Exception(getMessage("feature_requires_team"));
                }

                $scouts = ScoutingScoutDataService::getClubScouts($this->_db, $clubId);
                $orders = ScoutingSearchOrderDataService::getActive($this->_db, $clubId);
                $continentCoverage = $this->decorateContinentCoverage(ScoutingScoutDataService::getCoverageByContinent($this->_db, $clubId));
                $regionBoosts = ScoutingRegionNetworkDataService::getBoosts($this->_db, $clubId);
                $regions = $this->buildRegions($continentCoverage, $scouts, $regionBoosts);
                $selectedKey = $this->normalizeRegionKey((string) $this->_websoccer->getRequestParameter('region'));
                $selected = $this->pickSelectedRegion($regions, $selectedKey);
                $tab = (string) $this->_websoccer->getRequestParameter('tab');
                if (!in_array($tab, array('overview', 'talents', 'clubs', 'youth', 'scouts', 'history'), true)) {
                        $tab = 'overview';
                }
                $totalTalents = $this->countTotalDiscoveries($clubId);
                if ($totalTalents < 1) {
                        foreach ($regions as $region) {
                                $totalTalents += (int) ($region['talents'] ?? 0);
                        }
                }

                return array(
                        "scouting_regions_kpis" => $this->buildRegionKpis($continentCoverage, count($scouts), count($orders), $totalTalents, $this->countRecentDiscoveries($clubId, 7)),
                        "scouting_regions" => $regions,
                        "scouting_region_detail" => $this->buildRegionDetail($selected, $scouts),
                        "scouting_region_tab" => $tab,
                        "scouting_continent_coverage" => $continentCoverage,
                        "scouting_network_coverage" => ScoutingScoutDataService::getNetworkCoverage($this->_db, $clubId),
                        "scouting_competition_regions" => $this->buildCompetitionRegions($regions)
                );
        }

        private function buildRegionKpis(array $coverage, $activeScouts, $activeOrders, $totalTalents, $newTalents) {
                $sum = 0;
                foreach ($coverage as $row) {
                        $sum += (int) ($row['value'] ?? 0);
                }
                $world = count($coverage) ? (int) round($sum / count($coverage)) : 0;
                return array(
                        array('label' => 'Weltweite Abdeckung', 'value' => $world . ' %', 'hint' => '+4% zur letzten Saison', 'icon' => 'icon-globe', 'tone' => 'blue'),
                        array('label' => 'Aktive Scouts', 'value' => (string) $activeScouts, 'hint' => 'im Netzwerk', 'icon' => 'icon-binoculars', 'tone' => 'violet'),
                        array('label' => 'Aktive Suchaufträge', 'value' => (string) $activeOrders, 'hint' => $activeOrders ? 'laufen aktuell' : 'kein Auftrag aktiv', 'icon' => 'icon-screenshot', 'tone' => 'green'),
                        array('label' => 'Gefundene Talente', 'value' => (string) $totalTalents, 'hint' => 'in allen Regionen', 'icon' => 'icon-star', 'tone' => 'gold'),
                        array('label' => 'Neue Talente', 'value' => (string) $newTalents, 'hint' => 'diese Woche', 'icon' => 'icon-group', 'tone' => 'violet')
                );
        }

        private function decorateContinentCoverage(array $rows) {
                $base = array(
                        'Europa' => 0,
                        'Südamerika' => 0,
                        'Afrika' => 0,
                        'Nordamerika' => 0,
                        'Asien' => 0,
                        'Ozeanien' => 0
                );
                foreach ($rows as $row) {
                        $name = (string) ($row['region'] ?? '');
                        if (isset($base[$name])) {
                                $base[$name] = max(0, min(100, (int) ($row['value'] ?? 0)));
                        }
                }

                $out = array();
                foreach ($base as $name => $value) {
                        $out[] = array(
                                'region' => $name,
                                'value' => $value,
                                'tone' => $this->coverageTone($value),
                                'map_key' => $this->mapKey($name)
                        );
                }
                return $out;
        }

        private function buildRegions(array $continentCoverage, array $scouts, array $regionBoosts = array()) {
                $continentValues = array();
                foreach ($continentCoverage as $row) {
                        $continentValues[$row['region']] = (int) $row['value'];
                }

                $defs = array(
                        array('Deutschland', 'Europa', 'DE', 16, 342, 128, 5),
                        array('Spanien', 'Europa', 'ES', 8, 281, 104, 5),
                        array('England', 'Europa', 'EN', 4, 265, 97, 5),
                        array('Brasilien', 'Südamerika', 'BR', 0, 198, 87, 5),
                        array('Argentinien', 'Südamerika', 'AR', -13, 114, 45, 4),
                        array('Frankreich', 'Europa', 'FR', -6, 98, 67, 4),
                        array('Nigeria', 'Afrika', 'NG', -4, 89, 26, 5),
                        array('Japan', 'Asien', 'JP', 6, 33, 18, 3),
                        array('USA', 'Nordamerika', 'US', -4, 28, 32, 3),
                        array('Australien', 'Ozeanien', 'AU', 4, 12, 12, 3)
                );

                $regions = array();
                foreach ($defs as $def) {
                        $name = $def[0];
                        $continent = $def[1];
                        $base = isset($continentValues[$continent]) ? (int) $continentValues[$continent] : 0;
                        $key = $this->normalizeRegionKey($name);
                        $boost = (int) ($regionBoosts[$key] ?? 0);
                        $value = min(100, $this->regionCoverageFromScouts($name, $continent, $base + (int) $def[3], $scouts) + $boost);
                        $regions[] = array(
                                'key' => $key,
                                'name' => $name,
                                'continent' => $continent,
                                'abbr' => $def[2],
                                'coverage' => $value,
                                'boost' => $boost,
                                'tone' => $this->coverageTone($value),
                                'talents' => max(8, (int) round(((int) $def[4]) * max(.28, $value / 100))),
                                'clubs' => max(4, (int) round(((int) $def[5]) * max(.35, $value / 100))),
                                'top_talent' => (int) $def[6],
                                'scouts' => $this->countScoutsForRegion($name, $continent, $scouts)
                        );
                }
                return $regions;
        }

        private function buildRegionDetail(array $region, array $scouts) {
                $coverage = (int) ($region['coverage'] ?? 0);
                $scoutsInRegion = $this->scoutsForRegion($region['name'], $region['continent'], $scouts);
                if (!count($scoutsInRegion) && count($scouts)) {
                        $scoutsInRegion[] = $scouts[0];
                }

                return array(
                        'region' => $region,
                        'club_knowledge' => min(100, $coverage + 7),
                        'player_knowledge' => max(0, $coverage - 6),
                        'youth_knowledge' => max(0, min(100, $coverage - 1)),
                        'new_week' => max(0, (int) round($coverage / 11)),
                        'next_level' => min(100, $coverage + 5),
                        'upgrade_cost' => number_format(max(250000, (int) round((55 + $coverage) * 9500)), 0, ',', '.') . ' ' . getConfig('game_currency'),
                        'top_talents' => $this->topTalentsForRegion((string) ($region['name'] ?? '')),
                        'clubs' => $this->clubsForRegion((string) ($region['name'] ?? '')),
                        'scouts' => $scoutsInRegion,
                        'history' => $this->historyForCoverage($coverage)
                );
        }

        private function topTalentsForRegion($region) {
                $map = array(
                        'Brasilien' => array(array('João Silva', 'ST', 18, 91), array('Miguel Costa', 'ZOM', 17, 88), array('Lucas Santos', 'RM', 16, 93)),
                        'Deutschland' => array(array('Finn Wagner', 'ZM', 18, 87), array('Mats Becker', 'IV', 17, 85), array('Leon Krüger', 'RM', 19, 84)),
                        'Spanien' => array(array('Iker Ruiz', 'OM', 17, 90), array('Pablo Marin', 'ZM', 18, 86), array('Sergio Alba', 'LV', 19, 84)),
                        'Nigeria' => array(array('Chinedu Eze', 'ST', 17, 89), array('Tayo Adebayo', 'DM', 18, 86), array('Musa Bello', 'RS', 16, 88))
                );
                $rows = $map[$region] ?? array(array('Alex Moreno', 'ZM', 18, 84), array('Noah Keller', 'IV', 19, 82), array('Luca Rossi', 'ST', 17, 85));
                $out = array();
                foreach ($rows as $row) {
                        $out[] = array(
                                'name' => $row[0],
                                'position' => $row[1],
                                'age' => $row[2],
                                'potential' => $row[3],
                                'link_query' => 'search=' . rawurlencode((string) $row[0])
                        );
                }
                return $out;
        }

        private function clubsForRegion($region) {
                $map = array(
                        'Brasilien' => array('FC Santos', 'Flamengo', 'Palmeiras', 'Corinthians', 'São Paulo FC'),
                        'Deutschland' => array('FC Bayern München', 'Borussia Dortmund', 'RB Leipzig', 'Bayer Leverkusen', 'VfB Stuttgart'),
                        'Spanien' => array('FC Barcelona', 'Real Madrid', 'FC Sevilla', 'Real Sociedad', 'Valencia CF'),
                        'Nigeria' => array('Enyimba FC', 'Kano Pillars', 'Rivers United', 'Shooting Stars', 'Remo Stars')
                );
                $rows = $map[$region] ?? array('Akademie Nord', 'City Juniors', 'United FC', 'Sporting Club', 'Athletic Zentrum');
                $out = array();
                foreach ($rows as $club) {
                        $out[] = array(
                                'name' => $club,
                                'link_query' => 'club=' . rawurlencode((string) $club)
                        );
                }
                return $out;
        }

        private function historyForCoverage($coverage) {
                $coverage = max(0, min(100, (int) $coverage));
                return array(
                        array('label' => 'S1', 'value' => max(4, $coverage - 56)),
                        array('label' => 'S2', 'value' => max(12, $coverage - 39)),
                        array('label' => 'S3', 'value' => max(24, $coverage - 22)),
                        array('label' => 'S4', 'value' => max(34, $coverage - 12)),
                        array('label' => 'Aktuell', 'value' => $coverage)
                );
        }

        private function buildCompetitionRegions(array $regions) {
                usort($regions, function($a, $b) {
                        return (int) ($b['talents'] ?? 0) - (int) ($a['talents'] ?? 0);
                });
                $out = array();
                foreach (array_slice($regions, 0, 5) as $index => $region) {
                        $out[] = array(
                                'rank' => $index + 1,
                                'name' => (string) $region['name'],
                                'clubs' => max(6, (int) round(((int) $region['clubs']) / 2.1)),
                                'value' => max(12, min(100, (int) $region['coverage']))
                        );
                }
                return $out;
        }

        private function pickSelectedRegion(array $regions, $selectedKey) {
                foreach ($regions as $region) {
                        if ((string) $region['key'] === (string) $selectedKey) {
                                return $region;
                        }
                }
                foreach ($regions as $region) {
                        if ((string) $region['key'] === 'brasilien') {
                                return $region;
                        }
                }
                return count($regions) ? $regions[0] : array('name' => 'Brasilien', 'coverage' => 0, 'clubs' => 0, 'talents' => 0, 'scouts' => 0, 'continent' => 'Südamerika', 'abbr' => 'BR', 'tone' => 'red', 'key' => 'brasilien', 'boost' => 0);
        }

        private function regionCoverageFromScouts($region, $continent, $fallback, array $scouts) {
                $values = array();
                foreach ($scouts as $scout) {
                        foreach ((array) ($scout['regions'] ?? array()) as $row) {
                                $name = (string) ($row['name'] ?? '');
                                if ($this->normalizeRegionKey($name) === $this->normalizeRegionKey($region)) {
                                        $values[] = (int) ($row['value'] ?? 0);
                                }
                        }
                }
                if (count($values)) {
                        return max(0, min(100, (int) round(array_sum($values) / count($values))));
                }
                return max(0, min(100, (int) $fallback));
        }

        private function countScoutsForRegion($region, $continent, array $scouts) {
                return count($this->scoutsForRegion($region, $continent, $scouts));
        }

        private function scoutsForRegion($region, $continent, array $scouts) {
                $out = array();
                foreach ($scouts as $scout) {
                        $matches = false;
                        foreach ((array) ($scout['regions'] ?? array()) as $row) {
                                $name = (string) ($row['name'] ?? '');
                                if ($this->normalizeRegionKey($name) === $this->normalizeRegionKey($region) || $this->continentForRegionName($name) === $continent) {
                                        $matches = true;
                                }
                        }
                        if ($matches) {
                                $out[] = $scout;
                        }
                }
                return $out;
        }

        private function countTotalDiscoveries($clubId) {
                return $this->countRows('scouting_ws_discoveries', $clubId, 0) + $this->countRows('scouting_pool_discoveries', $clubId, 0);
        }

        private function countRecentDiscoveries($clubId, $days) {
                $since = getNowAsTimestamp() - (max(1, (int) $days) * 86400);
                return $this->countRows('scouting_ws_discoveries', $clubId, $since) + $this->countRows('scouting_pool_discoveries', $clubId, $since);
        }

        private function countRows($table, $clubId, $since) {
                $where = "club_id = " . (int) $clubId;
                if ($since > 0) {
                        $where .= " AND discovered_at >= " . (int) $since;
                }
                $sql = "SELECT COUNT(*) AS c FROM " . $table . " WHERE " . $where;
                $res = @$this->_db->connection->query($sql);
                if (!$res) {
                        return 0;
                }
                $row = $res->fetch_array();
                $res->free();
                return (int) ($row['c'] ?? 0);
        }

        private function coverageTone($value) {
                $value = (int) $value;
                if ($value >= 81) return 'green';
                if ($value >= 51) return 'blue';
                if ($value >= 21) return 'orange';
                return 'red';
        }

        private function mapKey($name) {
                $map = array('Europa' => 'europe', 'Südamerika' => 'southamerica', 'Afrika' => 'africa', 'Nordamerika' => 'northamerica', 'Asien' => 'asia', 'Ozeanien' => 'oceania');
                return $map[$name] ?? $this->normalizeRegionKey($name);
        }

        private function normalizeRegionKey($value) {
                $text = strtolower(trim((string) $value));
                $text = strtr($text, array('ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e', 'á' => 'a', 'í' => 'i', 'ó' => 'o', 'ã' => 'a'));
                return preg_replace('/[^a-z0-9]+/', '', $text);
        }

        private function continentForRegionName($name) {
                $text = $this->normalizeRegionKey($name);
                $map = array(
                        'Europa' => array('europa', 'westeuropa', 'osteuropa', 'suedeuropa', 'nordeuropa', 'skandinavien', 'deutschland', 'spanien', 'england', 'frankreich', 'portugal', 'italien'),
                        'Südamerika' => array('suedamerika', 'brasilien', 'argentinien', 'uruguay', 'chile', 'kolumbien', 'peru'),
                        'Afrika' => array('afrika', 'westafrika', 'nigeria', 'ghana', 'senegal', 'elfenbeinkueste', 'marokko'),
                        'Asien' => array('asien', 'japan', 'china', 'suedkorea', 'saudi', 'katar'),
                        'Nordamerika' => array('nordamerika', 'usa', 'mexiko', 'kanada'),
                        'Ozeanien' => array('ozeanien', 'australien', 'neuseeland')
                );
                foreach ($map as $continent => $needles) {
                        foreach ($needles as $needle) {
                                if (strpos($text, $needle) !== false) {
                                        return $continent;
                                }
                        }
                }
                return '';
        }
}

?>
