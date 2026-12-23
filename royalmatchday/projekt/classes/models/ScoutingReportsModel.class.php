<?php

require_once(__DIR__ . '/ScoutingWatchlistModel.class.php');
require_once(__DIR__ . '/../services/ScoutingSearchOrderDataService.class.php');
require_once(__DIR__ . '/../services/ScoutingScoutDataService.class.php');
require_once(__DIR__ . '/../services/ScoutingPoolDataService.class.php');
require_once(__DIR__ . '/../services/PlayerAttributeDefinitionService.class.php');

class ScoutingReportsModel extends ScoutingWatchlistModel {
        public function getTemplateParameters() {
                $clubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
                if ($clubId < 1) {
                        throw new Exception(getMessage("feature_requires_team"));
                }

                ScoutingPoolDataService::runDiscoveryTicks($this->_db, $clubId);
                ScoutingPoolDataService::runWebsoccerDiscoveryTicks($this->_db, $clubId);

                $clubScouts = ScoutingScoutDataService::getClubScouts($this->_db, $clubId);
                $orders = ScoutingSearchOrderDataService::getActive($this->_db, $clubId);
		$archiveView = (string)$this->_websoccer->getRequestParameter('view') === 'archive';
		$reports = $this->buildReportsFromDiscoveredPlayers($this->loadDiscoveredPlayers($clubId, $archiveView), $clubScouts);
                $selectedReport = $this->pickSelectedReport($reports);
                $networkCoverage = ScoutingScoutDataService::getNetworkCoverage($this->_db, $clubId);
                $kpis = $this->buildKpis(0, ScoutingScoutDataService::getKpis($this->_db, $clubId), $networkCoverage, count($reports));
                $kpis[0] = array("label" => "Scoutberichte", "value" => (string) count($reports), "hint" => "aus Suchaufträgen", "icon" => "icon-file", "tone" => "blue");
                $kpis[1]['value'] = (string) count($orders);
                $kpis[1]['hint'] = count($orders) ? "aktiv" : "noch kein Auftrag";

                return array(
                        "scouting_kpis" => $kpis,
                        "scouting_reports" => $reports,
                        "scouting_selected_report" => $selectedReport,
                        "scouting_report_count" => count($reports),
                        "scouting_new_report_count" => $this->countReportsByStatus($reports, 'Neu'),
			"scouting_watch_report_count" => $this->countReportsByStatus($reports, 'In Beobachtung'),
			"scouting_archive_view" => $archiveView,
                        "scouting_search_orders" => $this->decorateReportOrders($orders),
                        "scouting_network_coverage" => $networkCoverage
                );
        }

	private function loadDiscoveredPlayers($clubId, $archived = false) {
		return array_merge(
			$this->loadWebsoccerDiscoveryPlayers($clubId, $archived),
			$this->loadPoolDiscoveryPlayers($clubId, $archived)
		);
	}

	private function loadWebsoccerDiscoveryPlayers($clubId, $archived = false) {
                $sql = "SELECT D.id AS discovery_id, D.search_order_id, D.scout_id, D.discovered_at, "
                        . "P.id, P.vorname, P.nachname, P.kunstname, P.position, P.position_main, P.age, P.nation, P.picture, "
                        . "P.verein_id, P.marktwert, P.potenzial, P.w_staerke, P.w_technik, P.pa_1, P.pa_2, P.pa_3, P.pa_4, P.pa_5, P.pa_6, P.pa_7, P.pa_8, "
                        . "P.sa_spiele, P.sa_tore, P.sa_assists, P.form_rating, P.vertrag_spiele, "
                        . "C.name AS club_name, O.progress AS order_progress "
                        . "FROM scouting_ws_discoveries AS D "
                        . "INNER JOIN spieler AS P ON P.id = D.ws_player_id "
                        . "LEFT JOIN verein AS C ON C.id = P.verein_id "
                        . "LEFT JOIN scouting_search_order AS O ON O.id = D.search_order_id "
			. "WHERE D.club_id = " . (int) $clubId . " AND D.status " . ($archived ? "= 'archived' " : "!= 'archived' ")
                        . "AND COALESCE(C.is_reserve, 0) = 0 "
                        . "ORDER BY D.discovered_at DESC, D.id DESC LIMIT 100";

                $res = @$this->_db->connection->query($sql);
                if (!$res) {
                        return array();
                }

                $players = array();
                while ($row = $res->fetch_array()) {
                        $player = $this->decoratePlayer($row);
                        $player['discovery_id'] = (int) ($row['discovery_id'] ?? 0);
                        $player['discovered_at'] = (int) ($row['discovered_at'] ?? 0);
                        $player['search_order_id'] = (int) ($row['search_order_id'] ?? 0);
                        $player['scout_id'] = (int) ($row['scout_id'] ?? 0);
                        $player['watch_status'] = max(0, min(100, (int) ($row['order_progress'] ?? 0)));
                        $player['position_main'] = (string) ($row['position_main'] ?? '');
                        $player['technique'] = max(0, min(99, (int) ($row['w_technik'] ?? 0)));
                        for ($i = 1; $i <= 8; $i++) {
                                $key = 'pa_' . $i;
                                $player[$key] = max(0, min(99, (int) ($row[$key] ?? 0)));
                        }
                        $player['source_kind'] = 'websoccer';
                        $player['source_label'] = ((string) ($player['club'] ?? '') === 'Vereinslos') ? 'Vereinsdatenbank' : 'Profiverein';
                        $player['player_page'] = 'player';
                        $players[] = $player;
                }
                $res->free();
                return $players;
        }

	private function loadPoolDiscoveryPlayers($clubId, $archived = false) {
		$poolPlayers = ScoutingPoolDataService::getDiscoveredPlayers($this->_db, $clubId, 100, $archived);
                $players = array();
                foreach ($poolPlayers as $row) {
                        $name = (string) ($row['name'] ?? 'Unbekannter Spieler');
                        $position = (string) ($row['position_main'] ?? '');
                        if ($position === '') {
                                $position = (string) ($row['position'] ?? 'ZM');
                        }
                        $scoutingStatus = max(0, min(100, (int) ($row['scouting_status'] ?? 0)));
                        $marketValueRaw = (int) ($row['market_value_raw'] ?? 0);
                        $players[] = array(
                                'id' => (int) ($row['id'] ?? 0),
                                'name' => $name,
                                'position' => $position,
                                'position_main' => $position,
                                'age' => (int) ($row['age'] ?? 0),
                                'club' => (string) ($row['club'] ?? 'Vereinslos'),
                                'league' => strlen((string) ($row['source'] ?? '')) ? (string) $row['source'] : (string) ($row['nationality'] ?? 'Scoutingpool'),
                                'tag' => (float) ($row['potential'] ?? 0) >= 88 ? 'Talent' : 'Entdeckt',
                                'tag_tone' => (float) ($row['potential'] ?? 0) >= 88 ? 'green' : 'blue',
                                'strength' => (float) ($row['strength'] ?? 0),
                                'potential' => (float) ($row['potential'] ?? 0),
                                'matches' => 0,
                                'goals' => 0,
                                'assists' => 0,
                                'rating' => '-',
                                'rating_value' => 0,
                                'technique' => 0,
                                'market_value_raw' => $marketValueRaw,
				'market_value' => MarketValuePresentationService::format($marketValueRaw, getConfig('game_currency')),
                                'contract_matches' => 0,
                                'contract' => '-',
                                'watch_status' => $scoutingStatus,
                                'notice' => (string) ($row['status_label'] ?? 'Entdeckt'),
                                'initials' => $this->initials('', '', $name),
                                'picture' => '',
                                'image_url' => (string) ($row['image_url'] ?? ''),
                                'external_url' => (string) ($row['transfermarkt_url'] ?? ''),
                                'discovered_at' => (int) ($row['discovered_at'] ?? 0),
                                'search_order_id' => (int) ($row['search_order_id'] ?? 0),
                                'scout_id' => (int) ($row['scout_id'] ?? 0),
                                'source_kind' => 'pool',
                                'source_label' => 'Scoutingpool',
                                'player_page' => 'scouting-pool'
                        );
                }
                return $players;
        }

        private function buildReportsFromDiscoveredPlayers(array $players, array $clubScouts) {
                $reports = array();
                $index = 0;
                foreach ($players as $player) {
                        $report = $this->buildScoutingReport($player, $this->pickDiscoveryScout($clubScouts, (int) ($player['scout_id'] ?? 0), $index), $index);
                        $report['source'] = (string) ($player['source_label'] ?? $report['source']);
                        $report['source_kind'] = (string) ($player['source_kind'] ?? 'websoccer');
                        $report['search_order_id'] = (int) ($player['search_order_id'] ?? 0);
                        $report['report_key'] = $report['source_kind'] . '-' . (int) ($player['id'] ?? 0);
                        $report['discovered_ts'] = (int) ($player['discovered_at'] ?? 0);
                        $report['date'] = $report['discovered_ts'] > 0 ? date('d.m.Y', $report['discovered_ts']) : $report['date'];
                        $report['status'] = ((int) ($report['scouting_progress'] ?? 0) >= 75) ? 'Neu' : 'In Beobachtung';
                        $report['position_main'] = (string) ($player['position_main'] ?? $report['position']);
                        $report['rating_value'] = (float) ($player['rating_value'] ?? 0);
                        $report['market_value_raw'] = (int) ($player['market_value_raw'] ?? 0);
                        $report['technique'] = (int) ($player['technique'] ?? 0);
                        for ($i = 1; $i <= 8; $i++) {
                                $key = 'pa_' . $i;
                                $report[$key] = (int) ($player[$key] ?? 0);
                        }
                        $report['image_url'] = (string) ($player['image_url'] ?? '');
                        $report['external_url'] = (string) ($player['external_url'] ?? '');
                        $report['player_page'] = (string) ($player['player_page'] ?? 'player');
                        $report['grade'] = $this->gradeFromScore((int) ($report['recommendation_score'] ?? 0));
                        $report['potential_stars'] = $this->starsFromPotential((float) ($report['potential'] ?? 0));
                        $report['strengths'] = $this->strengthsForReport($report);
                        $report['weaknesses'] = $this->weaknessesForReport($report);
                        $report['summary_body'] = $this->summaryWithoutRecommendation((string) ($report['summary'] ?? ''), (string) ($report['recommendation'] ?? ''));
                        $progress = (int) ($report['scouting_progress'] ?? 0);
                        if ($progress < 50) {
                                $report['grade'] = '–';
                                $report['potential_stars'] = 0;
                                $report['strengths'] = array('Erste Beobachtungen werden noch ausgewertet.');
                                $report['weaknesses'] = array('Für eine belastbare Bewertung fehlen weitere Einsätze.');
                                $report['summary_body'] = 'Der Spieler wurde gefunden. Stärke, Potential, Marktwert und Spielprofil sind in dieser frühen Phase nur grob oder noch nicht einschätzbar.';
                                $report['recommendation'] = 'Weiter beobachten';
                                $report['recommendation_short'] = 'Beobachtung';
                                $report['recommendation_tone'] = 'gold';
                        } elseif ($progress < 75) {
                                $report['grade'] = 'Vorl.';
                                $report['strengths'] = array_slice($report['strengths'], 0, 2);
                                $report['weaknesses'] = array('Das Leistungsprofil ist noch nicht vollständig abgesichert.');
                                $report['summary_body'] = 'Ein erstes Leistungsprofil liegt vor. Die angezeigten Werte bleiben Schätzbereiche, bis der Scout genügend Beobachtungen abgeschlossen hat.';
                                $report['recommendation'] = 'Weiter beobachten';
                                $report['recommendation_short'] = 'Beobachtung';
                                $report['recommendation_tone'] = 'gold';
                        }
                        $reports[] = $report;
                        $index++;
                }

                usort($reports, function($a, $b) {
                        if ((int) ($b['discovered_ts'] ?? 0) === (int) ($a['discovered_ts'] ?? 0)) {
                                return (int) ($b['recommendation_score'] ?? 0) - (int) ($a['recommendation_score'] ?? 0);
                        }
                        return (int) ($b['discovered_ts'] ?? 0) - (int) ($a['discovered_ts'] ?? 0);
                });
                return $reports;
        }

        private function pickSelectedReport(array $reports) {
                if (!count($reports)) {
                        return null;
                }
                $requested = trim((string) $this->_websoccer->getRequestParameter('report'));
                if ($requested !== '') {
                        foreach ($reports as $report) {
                                if ((string) ($report['report_key'] ?? '') === $requested) {
                                        return $report;
                                }
                        }
                }
                return $reports[0];
        }

        private function countReportsByStatus(array $reports, $status) {
                $count = 0;
                foreach ($reports as $report) {
                        if ((string) ($report['status'] ?? '') === (string) $status) {
                                $count++;
                        }
                }
                return $count;
        }

        private function pickDiscoveryScout(array $clubScouts, $scoutId, $index) {
                if ($scoutId > 0) {
                        foreach ($clubScouts as $scout) {
                                if ((int) ($scout['id'] ?? 0) === (int) $scoutId) {
                                        return $scout;
                                }
                        }
                }
                return $this->pickScout($clubScouts, $index);
        }

        private function gradeFromScore($score) {
                if ($score >= 82) return '1';
                if ($score >= 70) return '2';
                if ($score >= 56) return '3';
                if ($score >= 42) return '4';
                if ($score >= 28) return '5';
                return '6';
        }

        private function starsFromPotential($potential) {
                if ($potential >= 92) return 5;
                if ($potential >= 86) return 4;
                if ($potential >= 80) return 3;
                if ($potential >= 74) return 2;
                return 1;
        }

        private function strengthsForReport(array $report) {
                return $this->traitLabels($this->strengthCandidatesForReport($report), 4);
        }

        private function weaknessesForReport(array $report) {
                return $this->traitLabels($this->weaknessCandidatesForReport($report), 3);
        }

        private function strengthCandidatesForReport(array $report) {
                $candidates = array();
                $strength = (float) ($report['strength'] ?? 0);
                $potential = (float) ($report['potential'] ?? $strength);
                $age = (int) ($report['age'] ?? 0);
                $matches = (int) ($report['matches'] ?? 0);
                $goals = (int) ($report['goals'] ?? 0);
                $assists = (int) ($report['assists'] ?? 0);
                $confidence = (int) ($report['confidence'] ?? 0);
                $ratingValue = (float) ($report['rating_value'] ?? 0);
                $technique = (int) ($report['technique'] ?? 0);
                $marketValue = (int) ($report['market_value_raw'] ?? 0);
                $gap = $potential - $strength;
                $goalRate = $matches > 0 ? ($goals / max(1, $matches)) : 0;
                $assistRate = $matches > 0 ? ($assists / max(1, $matches)) : 0;

                $this->addTraitCandidate($candidates, 'Potentialdecke', max(0, $potential - 70) * 1.8 + max(0, 23 - $age) * 1.2);
                $this->addTraitCandidate($candidates, 'Aktuelles Leistungsniveau', max(0, $strength - 70) * 1.7);
                $this->addTraitCandidate($candidates, 'Entwicklungsspielraum', max(0, $gap) * 4 + max(0, 22 - $age) * 1.5);
                if ($technique > 0) {
                        $this->addTraitCandidate($candidates, 'Technische Qualität', max(0, $technique - 68) * 1.7 + max(0, $technique - $strength) * 1.3);
                }
                if ($ratingValue > 0) {
                        $this->addTraitCandidate($candidates, 'Formstärke', max(0, 3.25 - $ratingValue) * 22);
                }
                $this->addTraitCandidate($candidates, 'Toroutput', ($goalRate * 95) + ($goals * 1.8));
                $this->addTraitCandidate($candidates, 'Vorlagen- und Verbindungsspiel', ($assistRate * 105) + ($assists * 2));
                $this->addTraitCandidate($candidates, 'Wettkampfrhythmus', min(34, $matches) * 2.1);
                $this->addTraitCandidate($candidates, 'Scouting-Sicherheit', max(0, $confidence - 58) * 1.3);
                if ($marketValue > 0 && $potential >= 82) {
                        $valueScore = max(0, (($potential * 850000) - $marketValue) / 850000);
                        $this->addTraitCandidate($candidates, 'Marktwert-Effizienz', $valueScore * 4);
                }

                foreach ($this->attributeTraitCandidates($report, true) as $candidate) {
                        $candidates[] = $candidate;
                }

                return $candidates;
        }

        private function weaknessCandidatesForReport(array $report) {
                $candidates = array();
                $confidence = (int) ($report['confidence'] ?? 0);
                $matches = (int) ($report['matches'] ?? 0);
                $strength = (float) ($report['strength'] ?? 0);
                $potential = (float) ($report['potential'] ?? $strength);
                $age = (int) ($report['age'] ?? 0);
                $position = strtoupper((string) ($report['position'] ?? ''));
                $goals = (int) ($report['goals'] ?? 0);
                $assists = (int) ($report['assists'] ?? 0);
                $ratingValue = (float) ($report['rating_value'] ?? 0);
                $technique = (int) ($report['technique'] ?? 0);
                $marketValue = (int) ($report['market_value_raw'] ?? 0);
                if ($marketValue <= 0) {
                        $marketValue = $this->parseReportMoney((string) ($report['market_value'] ?? '0'));
                }
                $gap = $potential - $strength;
                $goalRate = $matches > 0 ? ($goals / max(1, $matches)) : 0;
                $assistRate = $matches > 0 ? ($assists / max(1, $matches)) : 0;

                $this->addTraitCandidate($candidates, 'Scoutingbild noch nicht vollständig', max(0, 78 - $confidence) * 2);
                $this->addTraitCandidate($candidates, 'Kleine Leistungsstichprobe', max(0, 12 - $matches) * 5);
                $this->addTraitCandidate($candidates, 'Aktuelle Stärke', max(0, 74 - $strength) * 2.5);
                $this->addTraitCandidate($candidates, 'Erfahrung auf Topniveau', max(0, 22 - $age) * 4);
                $this->addTraitCandidate($candidates, 'Begrenzter Entwicklungsspielraum', max(0, 8 - $gap) * ($age >= 23 ? 5 : 2));
                $this->addTraitCandidate($candidates, 'Sehr hohes Transferpaket', min(60, $marketValue / 2500000));
                if ($ratingValue <= 0 || $ratingValue > 3.1) {
                        $this->addTraitCandidate($candidates, 'Form muss bestätigt werden', $ratingValue <= 0 ? 28 : ($ratingValue - 3.0) * 24);
                }
                if ($technique > 0) {
                        $this->addTraitCandidate($candidates, 'Technik im Verhältnis zur Stärke', max(0, $strength - $technique + 2) * 2.2);
                }

                if (in_array($position, array('MS', 'ST', 'RS', 'LS', 'RA', 'LA'), true)) {
                        $this->addTraitCandidate($candidates, 'Torbeitrag ausbaufähig', max(0, .32 - $goalRate) * 80);
                }
                if (in_array($position, array('OM', 'RM', 'LM', 'RS', 'LS', 'ZM'), true)) {
                        $this->addTraitCandidate($candidates, 'Kreativer Output ausbaufähig', max(0, .18 - $assistRate) * 90);
                }

                if (in_array($position, array('RS', 'LS', 'RA', 'LA', 'RM', 'LM', 'OM'), true)) {
                        $this->addTraitCandidate($candidates, 'Defensive Wege gegen den Ball', 18 + max(0, 75 - $strength) * .5);
                } elseif (in_array($position, array('MS', 'ST'), true)) {
                        $this->addTraitCandidate($candidates, 'Einbindung ins Kombinationsspiel', 16 + max(0, .12 - $assistRate) * 70);
                } elseif (in_array($position, array('ZM', 'DM'), true)) {
                        $this->addTraitCandidate($candidates, 'Tempo in offenen Räumen', 16);
                } elseif (in_array($position, array('IV', 'LV', 'RV'), true)) {
                        $this->addTraitCandidate($candidates, 'Pressingresistenz unter Druck', 16);
                } elseif ($position === 'TW') {
                        $this->addTraitCandidate($candidates, 'Spielaufbau unter hohem Druck', 16);
                }

                foreach ($this->attributeTraitCandidates($report, false) as $candidate) {
                        $candidates[] = $candidate;
                }

                if (!count($candidates)) {
                        $this->addTraitCandidate($candidates, 'Konstanz gegen Topgegner', 1);
                }
                return $candidates;
        }

        private function attributeTraitCandidates(array $report, $forStrengths) {
                $slots = array();
                for ($i = 1; $i <= 8; $i++) {
                        $value = (int) ($report['pa_' . $i] ?? 0);
                        if ($value > 0) {
                                $slots[$i] = max(1, min(99, $value));
                        }
                }
                if (count($slots) < 4) {
                        return array();
                }

                $positionMain = (string) ($report['position_main'] ?? $report['position'] ?? 'ZM');
                $labels = PlayerAttributeDefinitionService::getAdminFormLabelsForMain($positionMain);
                $weights = PlayerAttributeDefinitionService::getWeights($positionMain);
                $strength = (float) ($report['strength'] ?? 0);
                $items = array();

                foreach ($slots as $idx => $value) {
                        $label = isset($labels[$idx - 1]) ? $this->normalizeTraitLabel($labels[$idx - 1]) : ('Attribut ' . $idx);
                        $weight = isset($weights[$idx - 1]) ? (float) $weights[$idx - 1] : .12;
                        if ($forStrengths) {
                                $score = ($value * 1.35) + ($weight * 120) + max(0, $value - $strength) * 1.4;
                                $items[] = array('label' => $label, 'score' => $score);
                        } else {
                                $deficit = max(0, 99 - $value);
                                $relativeGap = max(0, $strength - $value);
                                $weaknessLabel = $this->weaknessLabelForAttribute($label, $value);
                                $score = ($deficit * 1.15) + ($relativeGap * 2.2) + ($weight * 65);
                                $items[] = array('label' => $weaknessLabel, 'score' => $score);
                        }
                }

                return $items;
        }

        private function weaknessLabelForAttribute($label, $value) {
                if ((int) $value >= 86) {
                        return $label . ' gegen absolute Topgegner';
                }
                if ((int) $value >= 74) {
                        return $label . ' unter Druck';
                }
                return $label . ' ausbaufähig';
        }

        private function normalizeTraitLabel($label) {
                $label = trim((string) $label);
                $label = str_replace(' / ', '/', $label);
                return $label;
        }

        private function addTraitCandidate(array &$candidates, $label, $score) {
                $score = (float) $score;
                if ($score <= 0) {
                        return;
                }
                $candidates[] = array('label' => (string) $label, 'score' => $score);
        }

        private function traitLabels(array $candidates, $limit) {
                usort($candidates, function($a, $b) {
                        $diff = (float) ($b['score'] ?? 0) - (float) ($a['score'] ?? 0);
                        if (abs($diff) < .0001) {
                                return strcmp((string) ($a['label'] ?? ''), (string) ($b['label'] ?? ''));
                        }
                        return $diff > 0 ? 1 : -1;
                });

                $labels = array();
                foreach ($candidates as $candidate) {
                        $label = trim((string) ($candidate['label'] ?? ''));
                        if ($label === '' || in_array($label, $labels, true)) {
                                continue;
                        }
                        $labels[] = $label;
                        if (count($labels) >= (int) $limit) {
                                break;
                        }
                }
                if (!count($labels)) {
                        $labels[] = 'Konstanz gegen Topgegner';
                }
                return $labels;
        }

        private function parseReportMoney($raw) {
                $raw = trim((string) $raw);
                if ($raw === '' || $raw === '-') return 0;
                $isMillion = stripos($raw, 'mio') !== false || stripos($raw, 'million') !== false;
                $clean = str_replace(array(getConfig('game_currency'), '€', 'EUR', 'eur', 'Mio.', 'Mio', 'mio.'), '', $raw);
                $clean = str_replace('.', '', $clean);
                $clean = str_replace(',', '.', $clean);
                $number = (float) preg_replace('/[^0-9.]/', '', $clean);
                if ($number <= 0) return 0;
                return $isMillion ? (int) round($number * 1000000) : (int) round($number);
        }

        private function summaryWithoutRecommendation($summary, $recommendation) {
                $summary = trim((string) $summary);
                $needle = 'Empfehlung: ' . trim((string) $recommendation) . '.';
                if ($needle !== 'Empfehlung: .' && substr($summary, -strlen($needle)) === $needle) {
                        $summary = trim(substr($summary, 0, -strlen($needle)));
                }
                return $summary;
        }

        private function decorateReportOrders(array $orders) {
                $out = array();
                foreach ($orders as $order) {
                        $out[] = array(
                                'id' => (int) ($order['id'] ?? 0),
                                'progress' => ScoutingSearchOrderDataService::computeProgress($order),
                                'title' => trim((string) ($order['position'] ?? 'Alle Positionen')),
                                'created' => date('d.m.Y', (int) ($order['created_at'] ?? getNowAsTimestamp()))
                        );
                }
                return $out;
        }
}

?>
