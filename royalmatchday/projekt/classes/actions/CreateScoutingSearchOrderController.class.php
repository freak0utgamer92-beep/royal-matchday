<?php

require_once(__DIR__ . '/../services/ScoutingSearchOrderDataService.class.php');
require_once(__DIR__ . '/../services/ScoutingScoutDataService.class.php');

class CreateScoutingSearchOrderController implements IActionController {
        private $_i18n;
        private $_websoccer;
        private $_db;

        public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
                $this->_i18n = $i18n;
                $this->_websoccer = $websoccer;
                $this->_db = $db;
        }

        public function executeAction($parameters) {
                if (!getConfig("transfermarket_enabled")) {
                        return NULL;
                }

                $clubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
                if ($clubId < 1) {
                        throw new Exception(getMessage("feature_requires_team"));
                }

                $sources = array();
                foreach (array('pro', 'youth', 'reserve', 'pool', 'free') as $key) {
                        if (!empty($parameters['source_' . $key])) {
                                $sources[] = $key;
                        }
                }
                if (!count($sources)) {
                        $sources[] = 'pool';
                }
                $regions = array();
                foreach (array('europe', 'southamerica', 'africa', 'asia', 'northamerica', 'oceania') as $key) {
                        if (!empty($parameters['region_' . $key])) {
                                $regions[] = $key;
                        }
                }

                // Countries and leagues come as JSON strings (not arrays) to avoid PHP trim() error
                $countries = $this->decodeGeoJson($parameters['countries_json'] ?? '');
                $leagues = $this->decodeGeoJson($parameters['leagues_json'] ?? '');

                // Auto-detect regions from selected countries/leagues if not explicitly checked
                if (empty($regions) && (count($countries) || count($leagues))) {
                        $regions = array_unique(array_merge(array_keys($countries), array_keys($leagues)));
                }

                // Handle position - use specific if provided, otherwise use general
                $position = !empty($parameters['position_specific']) ? (string) $parameters['position_specific'] : (string) ($parameters['position_general'] ?? '');
                if ($position === 'alle') {
                        $position = '';
                }

                $marketValueMax = $this->parseMarketValue((string) ($parameters['market_value_max'] ?? '0'));

                $orderId = ScoutingSearchOrderDataService::create($this->_db, $clubId, array(
                        'position_general' => (string) ($parameters['position_general'] ?? ''),
                        'position_specific' => (string) ($parameters['position_specific'] ?? ''),
                        'position' => $position,
                        'age_min' => max(15, min(40, (int) ($parameters['age_min'] ?? 17))),
                        'age_max' => max(15, min(40, (int) ($parameters['age_max'] ?? 22))),
                        'nationality_region' => (string) ($parameters['nationality_region'] ?? ''),
                        'nationality_country' => (string) ($parameters['nationality_country'] ?? ''),
                        'min_strength' => max(1, min(99, $this->optionalInt($parameters['min_strength'] ?? null, 50))),
                        'potential_min' => max(0, min(102, $this->optionalInt($parameters['potential_min'] ?? null, 0))),
                        'market_value_max' => max(0, $marketValueMax),
                        'sources' => implode(',', $sources),
                        'regions' => implode(',', $regions),
                        'countries' => json_encode($countries),
                        'leagues' => json_encode($leagues),
                        'priority' => (string) ($parameters['priority'] ?? 'medium'),
                        'duration_days' => max(1, min(30, (int) ($parameters['duration_days'] ?? 7)))
                ));
                $scoutId = 0;
                if (!empty($parameters['scout_id'])) {
                        $scoutId = (int) $parameters['scout_id'];
                        ScoutingScoutDataService::updateScoutAssignment($this->_db, $clubId, $orderId, $scoutId);
                } else {
                        $scoutId = ScoutingScoutDataService::assignFreeScoutToOrder($this->_db, $clubId, $orderId);
                }
                if ($scoutId > 0) {
                        ScoutingSearchOrderDataService::update($this->_db, $clubId, $orderId, array('scout_id' => $scoutId));
                }

                $this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage("scouting_search_order_create_success"), ""));
                return "scouting-search-orders";
        }

        /**
         * Decode a JSON string from a hidden form field into a region => [values] map.
         * Falls back to empty array on invalid input.
         */
        private function decodeGeoJson($raw) {
                $raw = trim((string) $raw);
                if ($raw === '' || $raw === 'null') return array();
                $decoded = json_decode($raw, true);
                if (!is_array($decoded)) return array();
                $out = array();
                foreach ($decoded as $region => $values) {
                        $region = preg_replace('/[^a-z]/', '', strtolower((string) $region));
                        if ($region === '') continue;
                        if (!is_array($values)) $values = array($values);
                        $clean = array();
                        foreach ($values as $v) {
                                $v = trim((string) $v);
                                if ($v !== '') $clean[] = $v;
                        }
                        if (count($clean)) $out[$region] = array_values(array_unique($clean));
                }
                return $out;
        }

        private function parseMarketValue($raw) {
                $raw = trim((string) $raw);
                if ($raw === '') return 0;
                $isMillion = stripos($raw, 'mio') !== false || stripos($raw, 'million') !== false;
                $clean = str_replace(array(getConfig('game_currency'), '€', 'EUR', 'eur', 'Mio.', 'Mio', 'mio.'), '', $raw);
                $clean = str_replace('.', '', $clean);
                $clean = str_replace(',', '.', $clean);
                $number = (float) preg_replace('/[^0-9.]/', '', $clean);
                if ($number <= 0) return 0;
                if ($isMillion || $number <= 250) return (int) round($number * 1000000);
                return (int) round($number);
        }

        private function optionalInt($raw, $default) {
                $raw = trim((string) $raw);
                if ($raw === '') return (int) $default;
                return (int) $raw;
        }
}

?>
