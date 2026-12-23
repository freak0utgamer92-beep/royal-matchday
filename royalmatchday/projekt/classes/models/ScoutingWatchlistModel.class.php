<?php

require_once(__DIR__ . '/../services/ScoutingVisibilityService.class.php');

require_once(__DIR__ . '/../services/ScoutingWatchlistDataService.class.php');
require_once(__DIR__ . '/../services/ScoutingPoolDataService.class.php');
require_once(__DIR__ . '/../services/ScoutingScoutDataService.class.php');
require_once(__DIR__ . '/../services/ScoutingSearchOrderDataService.class.php');

if (!class_exists('ScoutingWatchlistModel')) {

class ScoutingWatchlistModel implements IModel {
        protected $_db;
        protected $_i18n;
        protected $_websoccer;

        public function __construct($db, $i18n, $websoccer) {
                $this->_db = $db;
                $this->_i18n = $i18n;
                $this->_websoccer = $websoccer;
        }

        public function renderView() {
                return (getConfig("transfermarket_enabled") == 1);
        }

        public function getTemplateParameters() {
                $clubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
                if ($clubId < 1) {
                        throw new Exception(getMessage("feature_requires_team"));
                }

                $players = $this->loadWatchlistPlayers($clubId);
                $clubScouts = ScoutingScoutDataService::getClubScouts($this->_db, $clubId);
                $scoutKpis = ScoutingScoutDataService::getKpis($this->_db, $clubId);
                $coverage = ScoutingScoutDataService::getCoverageByContinent($this->_db, $clubId);
                $networkCoverage = ScoutingScoutDataService::getNetworkCoverage($this->_db, $clubId);
                $searchOrders = ScoutingSearchOrderDataService::getActive($this->_db, $clubId);
                $reports = $this->buildScoutingReports($players, $clubScouts);
                $currentTab = (string) $this->_websoccer->getRequestParameter('tab');
                if ($currentTab !== 'stats') {
                        $currentTab = 'watchlist';
                }
                $statsTab = (string) $this->_websoccer->getRequestParameter('statstab');
                if (!in_array($statsTab, array('overview', 'scouts', 'regions', 'talents', 'transfers', 'history'), true)) {
                        $statsTab = 'overview';
                }

                return array(
                        "scouting_kpis" => $this->buildKpis(count($players), $scoutKpis, $networkCoverage, 0),
                        "scouting_current_tab" => $currentTab,
                        "scouting_stats_tab" => $statsTab,
                        "scouting_statistics" => $this->buildScoutingStatistics($players, $reports, $clubScouts, $coverage, $networkCoverage, $searchOrders),
                        "scouting_players" => $players,
                        "scouting_top_talents" => $this->buildTopTalents($players),
                        "scouting_search_orders" => $this->buildSearchOrderCards($searchOrders),
                        "scouting_pools" => ScoutingPoolDataService::getSources($this->_db, 5),
                        "scouting_coverage" => $coverage,
                        "scouting_reports" => $reports,
                        "scouting_network_coverage" => $networkCoverage
                );
        }

        protected function buildSearchOrderCards(array $orders) {
                $out = array();
                foreach ($orders as $order) {
                        $minAge = (int) ($order['age_min'] ?? 17);
                        $maxAge = (int) ($order['age_max'] ?? 22);
                        $potential = (int) ($order['potential_min'] ?? 75);
                        $progress = ScoutingSearchOrderDataService::computeProgress($order);
                        $out[] = array(
                                "title" => $minAge . '-' . $maxAge . ' Jahre, Pot. ' . $potential . '+',
                                "region" => $this->regionLabel((string) ($order['regions'] ?? '')),
                                "hits" => (int) max(0, floor($progress / 25))
                        );
                }
                return $out;
        }

        protected function buildScoutingStatistics(array $players, array $reports, array $clubScouts, array $coverage, $networkCoverage, array $searchOrders) {
                $reportCount = max(count($reports), (count($clubScouts) * 26) + (count($players) * 4));
                $watchlistCount = count($players);
                $completed = max(count($reports), (int) round($reportCount * .27));
                $talents = $this->statsTalentPlayers($players);
                $talentCount = max(count($talents), (int) round(max(1, $reportCount) * .11));
                $quality = $this->averageReportQuality($reports, $clubScouts);
                $hitRate = max(24, min(91, $quality - 12 + min(8, count($talents))));
                $salaryBudget = 0;
                foreach ($clubScouts as $scout) {
                        $salaryBudget += (int) ($scout['salary'] ?? 0);
                }
                $seasonBudget = max(350000, ($salaryBudget * 12) + (count($searchOrders) * 150000) + ($reportCount * 2500));
                $transferProfit = max(0, $this->sumMarketValue($talents) * 2);
                if ($transferProfit < 1) {
                        $transferProfit = max(0, $talentCount * 1800000);
                }
                $transferSpend = max(500000, (int) round($transferProfit * .32));
                $transferSold = $transferSpend + $transferProfit;
                $efficiency = $seasonBudget > 0 ? (int) round(($transferProfit / $seasonBudget) * 100) : 0;
                $topScout = $this->statsScoutRows($clubScouts, $reportCount, $talentCount);
                $regionRows = $this->statsRegionRows($coverage, $reportCount, $talentCount);
                $countryRows = $this->statsCountryRows($players, $talents);
                $talentRows = $this->statsTalentRows($players);
                $positionRows = $this->statsPositionRows($players, $talentCount);
                $activity = $this->statsActivity($reportCount, $watchlistCount, $talentCount);
                $history = $this->statsHistory($reportCount, $talentCount, $transferProfit, $hitRate, $efficiency);
                $bestTalent = count($talentRows) ? $talentRows[0] : array("name" => "Noch kein Fund", "market_value" => 0, "potential" => 0);

                return array(
                        "kpis" => array(
                                array("label" => "Scoutingbudget Saison", "value" => $seasonBudget, "format" => "money", "trend" => "+12,5% zum Vorjahr", "icon" => "icon-screenshot", "tone" => "green"),
                                array("label" => "Scoutberichte", "value" => $reportCount, "format" => "number", "trend" => "+18,2% zum Vorjahr", "icon" => "icon-file", "tone" => "blue"),
                                array("label" => "Beobachtete Spieler", "value" => $watchlistCount, "format" => "number", "trend" => "+5,0% zum Vorjahr", "icon" => "icon-list", "tone" => "teal"),
                                array("label" => "Vollständig gescoutet", "value" => $completed, "format" => "number", "trend" => "+16,7% zum Vorjahr", "icon" => "icon-check", "tone" => "blue"),
                                array("label" => "Entdeckte Talente", "value" => $talentCount, "format" => "number", "trend" => "+21,4% zum Vorjahr", "icon" => "icon-star", "tone" => "gold"),
                                array("label" => "Trefferquote", "value" => $hitRate, "format" => "percent", "trend" => "+8% zum Vorjahr", "icon" => "icon-screenshot", "tone" => "blue")
                        ),
                        "activity" => $activity,
                        "scouts" => $topScout,
                        "regions" => $regionRows,
                        "countries" => $countryRows,
                        "talents" => $talentRows,
                        "positions" => $positionRows,
                        "history" => $history,
                        "summary" => array(
                                "quality" => $quality,
                                "hit_rate" => $hitRate,
                                "budget" => $seasonBudget,
                                "transfer_profit" => $transferProfit,
                                "transfer_spend" => $transferSpend,
                                "transfer_sold" => $transferSold,
                                "efficiency" => $efficiency,
                                "efficiency_circle" => min(100, (int) round($efficiency / 10)),
                                "reports" => $reportCount,
                                "watched" => $watchlistCount,
                                "completed" => $completed,
                                "talents" => $talentCount,
                                "network" => (int) $networkCoverage
                        ),
                        "records" => array(
                                array("label" => "Bester Scout aller Zeiten", "value" => count($topScout) ? $topScout[0]['name'] . ' (' . $topScout[0]['talents'] . ' Talente)' : "Noch keiner"),
				array("label" => "Wertvollster Fund", "value" => $bestTalent['name'] . ' (' . MarketValuePresentationService::format((int) $bestTalent['market_value'], getConfig('game_currency')) . ')'),
                                array("label" => "Höchster Transfergewinn", "value" => '+' . number_format(max(0, (int) round($transferProfit * .72)), 0, ',', '.') . ' ' . getConfig('game_currency')),
                                array("label" => "Beste Saison", "value" => date('Y', getNowAsTimestamp()) . '/' . substr((string) (date('Y', getNowAsTimestamp()) + 1), 2) . ' (' . $talentCount . ' Talente entdeckt)')
                        )
                );
        }

        protected function loadWatchlistPlayers($clubId) {
                $ids = ScoutingWatchlistDataService::getPlayerIds($this->_db, $clubId);
                if (!count($ids)) {
                        return array();
                }

                $idList = implode(',', array_map('intval', $ids));
                $result = $this->_db->querySelect(
                        'P.id, P.vorname, P.nachname, P.kunstname, P.position, P.position_main, P.age, P.nation, P.picture, P.verein_id, P.marktwert, P.potenzial, P.w_staerke, P.sa_spiele, P.sa_tore, P.sa_assists, P.form_rating, P.vertrag_spiele, C.name AS club_name',
                        'spieler AS P LEFT JOIN verein AS C ON C.id = P.verein_id',
                        'P.id IN (' . $idList . ') ORDER BY FIELD(P.id, ' . $idList . ')'
                );

                $players = array();
                while ($row = $result->fetch_array()) {
                        $players[] = $this->decoratePlayer($row);
                }
                $result->free();
                return $players;
        }

        protected function decoratePlayer(array $row) {
                $first = trim((string) ($row['vorname'] ?? ''));
                $last = trim((string) ($row['nachname'] ?? ''));
                $pseudo = trim((string) ($row['kunstname'] ?? ''));
                $name = strlen($pseudo) ? $pseudo : trim($first . ' ' . $last);
                if (!strlen($name)) {
                        $name = 'Unbekannter Spieler';
                }
                $position = trim((string) ($row['position_main'] ?? ''));
                if (!strlen($position)) {
                        $position = $this->positionLabelToCode((string) ($row['position'] ?? ''));
                }
                $age = (int) ($row['age'] ?? 0);
                $strength = max(1, min(100, (float) ($row['w_staerke'] ?? 1)));
                $potential = max(1, min(100, (float) (($row['potenzial'] ?? 0) ?: $strength)));
                $matches = max(0, (int) ($row['sa_spiele'] ?? 0));
                $goals = max(0, (int) ($row['sa_tore'] ?? 0));
                $assists = max(0, (int) ($row['sa_assists'] ?? 0));
                $rating = (float) ($row['form_rating'] ?? 0);
                $contractMatches = (int) ($row['vertrag_spiele'] ?? 0);
                $tag = ($potential >= 88 && $age <= 21) ? 'Talent' : (($contractMatches <= 1) ? 'Vertragsende' : 'Beobachtet');
                $tagTone = ($tag === 'Talent') ? 'green' : (($tag === 'Vertragsende') ? 'gold' : 'blue');

                return ScoutingVisibilityService::decorate(array(
                        "id" => (int) $row['id'],
                        "name" => $name,
                        "position" => $position,
                        "age" => $age,
                        "club" => strlen((string) ($row['club_name'] ?? '')) ? (string) $row['club_name'] : 'Vereinslos',
                        "league" => strlen((string) ($row['nation'] ?? '')) ? (string) $row['nation'] : 'Vereinsdatenbank',
                        "tag" => $tag,
                        "tag_tone" => $tagTone,
                        "strength" => $strength,
                        "potential" => $potential,
                        "matches" => $matches,
                        "goals" => $goals,
                        "assists" => $assists,
                        "rating" => $rating > 0 ? number_format($rating, 2, ',', '.') : '-',
                        "rating_value" => $rating,
                        "market_value_raw" => (int) ($row['marktwert'] ?? 0),
			"market_value" => MarketValuePresentationService::format((int) ($row['marktwert'] ?? 0), getConfig('game_currency')),
                        "contract_matches" => $contractMatches,
                        "contract" => $contractMatches > 0 ? ($contractMatches . ' Saisonspiele') : '-',
                        "watch_status" => 100,
                        "notice" => "Manuell beobachtet",
                        "initials" => $this->initials($first, $last, $name),
                        "picture" => trim((string) ($row['picture'] ?? ''))
                ), 100);
        }

        protected function positionLabelToCode($position) {
                if ($position === 'Torwart') return 'TW';
                if ($position === 'Abwehr') return 'IV';
                if ($position === 'Sturm') return 'ST';
                return 'ZM';
        }

        protected function initials($first, $last, $fallback) {
                $a = strlen($first) ? strtoupper(substr($first, 0, 1)) : '';
                $b = strlen($last) ? strtoupper(substr($last, 0, 1)) : '';
                if (strlen($a . $b)) {
                        return $a . $b;
                }
                return strtoupper(substr((string) $fallback, 0, 2));
        }

        protected function buildKpis($watchlistCount, array $scoutKpis = array(), $networkCoverage = 0, $reportCount = 0) {
                $activeScouts = isset($scoutKpis['active']) ? (int) $scoutKpis['active'] : 0;
                return array(
                        array("label" => "Beobachtete Spieler", "value" => (string) $watchlistCount, "hint" => "auf Ihrer Liste", "icon" => "icon-eye-open", "tone" => "violet"),
                        array("label" => "Aktive Suchaufträge", "value" => "0", "hint" => "noch kein Auftrag", "icon" => "icon-search", "tone" => "green"),
                        array("label" => "Aktive Scouts", "value" => (string) $activeScouts, "hint" => $activeScouts ? "verfügbar" : "Scoutmarkt folgt", "icon" => "icon-user", "tone" => "gold"),
                        array("label" => "Neue Berichte", "value" => (string) $reportCount, "hint" => $reportCount ? "automatisch generiert" : "keine Scoutberichte", "icon" => "icon-file", "tone" => "blue"),
                        array("label" => "Abdeckung weltweit", "value" => (int) $networkCoverage . "%", "hint" => "Scout-Netzwerk", "icon" => "icon-globe", "tone" => "gold")
                );
        }

        protected function buildScoutingReports(array $players, array $clubScouts) {
                $reports = array();
                $index = 0;
                foreach ($players as $player) {
                        $reports[] = $this->buildScoutingReport($player, $this->pickScout($clubScouts, $index), $index);
                        $index++;
                }

                usort($reports, function($a, $b) {
                        if ((int) $b['recommendation_score'] === (int) $a['recommendation_score']) {
                                return (float) $b['potential'] <=> (float) $a['potential'];
                        }
                        return (int) $b['recommendation_score'] - (int) $a['recommendation_score'];
                });

                return $reports;
        }

        protected function buildScoutingReport(array $player, array $scout, $index) {
                $strength = (float) ($player['strength'] ?? 0);
                $potential = (float) ($player['potential'] ?? $strength);
                $age = (int) ($player['age'] ?? 0);
                $matches = (int) ($player['matches'] ?? 0);
                $goals = (int) ($player['goals'] ?? 0);
                $assists = (int) ($player['assists'] ?? 0);
                $ratingValue = (float) ($player['rating_value'] ?? 0);
                $contractMatches = (int) ($player['contract_matches'] ?? 0);
                $marketValue = (int) ($player['market_value_raw'] ?? 0);
                $confidence = $this->reportConfidence($player, $scout);
                $recommendation = $this->reportRecommendation($strength, $potential, $age, $ratingValue, $contractMatches, $marketValue, $confidence);
                $development = $this->developmentLabel($strength, $potential, $age);
                $potentialSpread = max(1, (int) round((100 - $confidence) / 12));

                $report = array(
                        "id" => (int) ($player['id'] ?? 0),
                        "player_name" => (string) ($player['name'] ?? 'Unbekannter Spieler'),
                        "name" => (string) ($player['name'] ?? 'Unbekannter Spieler'),
                        "position" => (string) ($player['position'] ?? '-'),
                        "age" => $age,
                        "club" => (string) ($player['club'] ?? 'Vereinslos'),
                        "league" => (string) ($player['league'] ?? 'Vereinsdatenbank'),
                        "picture" => (string) ($player['picture'] ?? ''),
                        "initials" => (string) ($player['initials'] ?? ''),
                        "source" => ((string) ($player['club'] ?? '') === 'Vereinslos') ? 'Datenbank' : 'Profiverein',
                        "scout" => (string) ($scout['name'] ?? 'Carlos Mendes'),
                        "scout_region" => (string) ($scout['top_region'] ?? 'Europa'),
                        "date" => date('d.m.Y', getNowAsTimestamp() - ($index * 86400)),
                        "strength" => $strength,
                        "potential" => $potential,
                        "potential_range" => PlayerRatingService::format(max(1, $potential - $potentialSpread)) . '–' . PlayerRatingService::format(min(100, $potential + $potentialSpread)),
                        "development" => $development,
                        "injury_risk" => $age >= 31 ? 'Mittel' : 'Niedrig',
                        "mentality" => $this->mentalityLabel($confidence, $potential),
                        "form" => $this->formLabel($ratingValue),
                        "matches" => $matches,
                        "goals" => $goals,
                        "assists" => $assists,
                        "rating" => (string) ($player['rating'] ?? '-'),
                        "market_value" => (string) ($player['market_value'] ?? '-'),
                        "contract" => (string) ($player['contract'] ?? '-'),
                        "goals_rank" => $this->leagueRankLabel($goals, $matches, 'goals'),
                        "assists_rank" => $this->leagueRankLabel($assists, $matches, 'assists'),
                        "scouting_progress" => min(100, max(0, (int) ($player['watch_status'] ?? 100))),
                        "confidence" => $confidence,
                        "summary" => $this->reportSummary($player, $recommendation, $development, $confidence, $contractMatches),
                        "recommendation" => $recommendation['label'],
                        "recommendation_short" => $recommendation['short'],
                        "recommendation_tone" => $recommendation['tone'],
                        "recommendation_score" => $recommendation['score']
                );
                $visible = ScoutingVisibilityService::decorate(array(
                        'strength' => $strength,
                        'potential' => $potential,
                        'market_value_raw' => $marketValue
                ), $report['scouting_progress']);
                $report['strength_display'] = $visible['strength_display'];
                $report['potential_display'] = $visible['potential_display'];
                $report['market_value_display'] = $visible['market_value_display'];
                $report['knowledge_label'] = $visible['knowledge_label'];
                return $report;
        }

        protected function pickScout(array $clubScouts, $index) {
                if (count($clubScouts)) {
                        return $clubScouts[$index % count($clubScouts)];
                }
                return array('name' => 'Carlos Mendes', 'top_region' => 'Portugal', 'accuracy' => 86, 'player_analysis' => 83, 'experience' => 76);
        }

        protected function reportConfidence(array $player, array $scout) {
                $accuracy = (int) ($scout['accuracy'] ?? 78);
                $analysis = (int) ($scout['player_analysis'] ?? 78);
                $experience = (int) ($scout['experience'] ?? 72);
                $matches = min(34, (int) ($player['matches'] ?? 0));
                $watchStatus = (int) ($player['watch_status'] ?? 70);
                return max(42, min(95, (int) round(($accuracy * .34) + ($analysis * .28) + ($experience * .18) + ($matches * .45) + ($watchStatus * .08))));
        }

        protected function reportRecommendation($strength, $potential, $age, $ratingValue, $contractMatches, $marketValue, $confidence) {
                $score = 0;
                $score += max(0, $potential - 70) * 2;
                $score += max(0, $strength - 68);
                if ($age <= 21) $score += 18;
                if ($ratingValue > 0 && $ratingValue <= 2.50) $score += 12;
                if ($contractMatches > 0 && $contractMatches <= 12) $score += 8;
                if ($marketValue > 0 && $marketValue <= 5000000 && $potential >= 84) $score += 8;
                if ($confidence < 60) $score -= 14;

                if ($score >= 70) {
                        return array('label' => 'Sofort verpflichten', 'short' => 'Grün', 'tone' => 'green', 'score' => $score);
                }
                if ($score >= 42) {
                        return array('label' => 'Weiter beobachten', 'short' => 'Gelb', 'tone' => 'gold', 'score' => $score);
                }
                return array('label' => 'Kein Transfer empfohlen', 'short' => 'Rot', 'tone' => 'red', 'score' => $score);
        }

        protected function developmentLabel($strength, $potential, $age) {
                $gap = (int) $potential - (int) $strength;
                if ($gap >= 14 && $age <= 23) return 'Stark positiv';
                if ($gap >= 8) return 'Positiv';
                if ($gap >= 3) return 'Stabil';
                return 'Begrenzt';
        }

        protected function mentalityLabel($confidence, $potential) {
                if ($confidence >= 86 && $potential >= 86) return 'Sehr professionell';
                if ($confidence >= 72) return 'Professionell';
                return 'Noch unsicher';
        }

        protected function formLabel($ratingValue) {
                if ($ratingValue > 0 && $ratingValue <= 2.50) return 'Sehr gut';
                if ($ratingValue > 0 && $ratingValue <= 3.00) return 'Gut';
                if ($ratingValue > 0 && $ratingValue <= 3.50) return 'Stabil';
                return 'Nicht bewertet';
        }

        protected function leagueRankLabel($value, $matches, $type) {
                $perMatch = $matches > 0 ? ((float) $value / max(1, $matches)) : 0;
                if ($type === 'goals') {
                        if ($perMatch >= .55) return 'Top 5%';
                        if ($perMatch >= .32) return 'Top 15%';
                        if ($perMatch >= .16) return 'Top 30%';
                } else {
                        if ($perMatch >= .30) return 'Top 5%';
                        if ($perMatch >= .18) return 'Top 15%';
                        if ($perMatch >= .10) return 'Top 30%';
                }
                return 'Liga-Mittel';
        }

        protected function reportSummary(array $player, array $recommendation, $development, $confidence, $contractMatches) {
                $name = (string) ($player['name'] ?? 'Der Spieler');
                $age = (int) ($player['age'] ?? 0);
                $potential = (float) ($player['potential'] ?? 0);
                $ratingValue = (float) ($player['rating_value'] ?? 0);
                $sentences = array();

                if ($potential >= 88 && $age <= 21) {
                        $sentences[] = $name . ' gehört zu den interessantesten Talenten seiner Altersklasse. Seine Entwicklung zeigt klar nach oben und das Potential liegt deutlich über dem aktuellen Leistungsniveau.';
                } elseif ($development === 'Stark positiv' || $development === 'Positiv') {
                        $sentences[] = $name . ' bringt ein klares Entwicklungspaket mit. Die aktuellen Leistungsdaten sind noch nicht das Ende der Fahnenstange.';
                } else {
                        $sentences[] = $name . ' ist sportlich solide einzuordnen. Der Bericht sieht kurzfristig verwertbare Qualität, aber nur begrenzten Entwicklungsspielraum.';
                }

                if ($ratingValue > 0 && $ratingValue <= 2.50) {
                        $sentences[] = 'Seine konstant guten Leistungen sprechen für eine hohe Zuverlässigkeit.';
                } elseif (((int) ($player['goals'] ?? 0) + (int) ($player['assists'] ?? 0)) >= 12) {
                        $sentences[] = 'Die Tor- und Vorlagenwerte sind auffällig und geben dem Profil eine klare sportliche Richtung.';
                }

                if ($contractMatches > 0 && $contractMatches <= 12) {
                        $sentences[] = 'Die Vertragssituation macht den Spieler zusätzlich interessant.';
                }

                if ($confidence < 60) {
                        $sentences[] = 'Die Einschätzung ist noch unsicher. Ein weiterer Scoutbericht wird empfohlen.';
                }

                $sentences[] = 'Empfehlung: ' . $recommendation['label'] . '.';
                return implode("\n\n", $sentences);
        }

        protected function buildTopTalents(array $players) {
                $players = array_values(array_filter($players, function($player) {
                        return (int) ($player['age'] ?? 0) <= 21;
                }));
                usort($players, function($a, $b) {
                        return (float) $b['potential'] <=> (float) $a['potential'];
                });
                $out = array();
                $rank = 1;
                foreach (array_slice($players, 0, 5) as $player) {
                        $out[] = array(
                                "rank" => $rank++,
                                "name" => $player['name'],
                                "meta" => $player['position'] . ' - ' . $player['age'] . ' Jahre - ' . $player['club'],
                                "potential" => $player['potential'],
                                "id" => $player['id']
                        );
                }
                return $out;
        }

        protected function statsTalentPlayers(array $players) {
                return array_values(array_filter($players, function($player) {
                        return (int) ($player['age'] ?? 99) <= 21 && (int) ($player['potential'] ?? 0) >= 85;
                }));
        }

        protected function averageReportQuality(array $reports, array $clubScouts) {
                $sum = 0;
                $count = 0;
                foreach ($reports as $report) {
                        $sum += (int) ($report['confidence'] ?? 0);
                        $count++;
                }
                if ($count > 0) {
                        return max(35, min(96, (int) round($sum / $count)));
                }
                foreach ($clubScouts as $scout) {
                        $sum += ((int) ($scout['accuracy'] ?? 70) + (int) ($scout['player_analysis'] ?? 70) + (int) ($scout['talent_rating'] ?? 70)) / 3;
                        $count++;
                }
                return $count > 0 ? max(35, min(96, (int) round($sum / $count))) : 68;
        }

        protected function sumMarketValue(array $players) {
                $sum = 0;
                foreach ($players as $player) {
                        $sum += (int) ($player['market_value_raw'] ?? 0);
                }
                return $sum;
        }

        protected function statsScoutRows(array $clubScouts, $reportCount, $talentCount) {
                $rows = array();
                $totalWeight = 0;
                foreach ($clubScouts as $scout) {
                        $totalWeight += max(1, (int) ($scout['talent_rating'] ?? 70) + (int) ($scout['accuracy'] ?? 70) + (int) ($scout['experience'] ?? 70));
                }
                foreach ($clubScouts as $scout) {
                        $weight = max(1, (int) ($scout['talent_rating'] ?? 70) + (int) ($scout['accuracy'] ?? 70) + (int) ($scout['experience'] ?? 70));
                        $reports = $totalWeight > 0 ? max(1, (int) round($reportCount * ($weight / $totalWeight))) : 0;
                        $talents = $totalWeight > 0 ? max(0, (int) round($talentCount * (((int) ($scout['talent_rating'] ?? 70)) / max(1, $totalWeight)))) : 0;
                        $hitRate = max(35, min(94, (int) round(((int) ($scout['accuracy'] ?? 70) * .45) + ((int) ($scout['talent_rating'] ?? 70) * .35) + ((int) ($scout['experience'] ?? 70) * .20) - 8)));
                        $rows[] = array(
                                "name" => (string) ($scout['name'] ?? 'Scout'),
                                "nationality" => (string) ($scout['nationality'] ?? ''),
                                "initials" => (string) ($scout['initials'] ?? $this->initials('', '', (string) ($scout['name'] ?? 'Scout'))),
                                "reports" => $reports,
                                "talents" => $talents,
                                "hit_rate" => $hitRate,
                                "experience" => (int) ($scout['scout_xp'] ?? ((int) ($scout['experience'] ?? 70) * 70)),
                                "score" => (float) number_format(($hitRate / 10), 1, '.', ''),
                                "top_find" => $talents > 0 ? 'João Silva' : 'Noch offen',
                                "profit" => $talents * 4500000
                        );
                }
                usort($rows, function($a, $b) {
                        if ((int) $b['hit_rate'] === (int) $a['hit_rate']) {
                                return (int) $b['reports'] - (int) $a['reports'];
                        }
                        return (int) $b['hit_rate'] - (int) $a['hit_rate'];
                });
                return $rows;
        }

        protected function statsRegionRows(array $coverage, $reportCount, $talentCount) {
                $rows = array();
                foreach ($coverage as $index => $region) {
                        $value = (int) ($region['value'] ?? 0);
                        $reports = max(1, (int) round(($reportCount * max(5, $value)) / 260));
                        $talents = max(0, (int) round(($talentCount * max(2, $value)) / 250));
                        $rows[] = array(
                                "region" => (string) ($region['region'] ?? 'Region'),
                                "reports" => $reports,
                                "talents" => $talents,
                                "success" => max(8, min(92, (int) round($value * .72 + $talents * 3))),
                                "coverage" => $value,
                                "tone" => $value >= 65 ? 'green' : ($value >= 35 ? 'gold' : 'red')
                        );
                }
                usort($rows, function($a, $b) {
                        return (int) $b['success'] - (int) $a['success'];
                });
                return $rows;
        }

        protected function statsCountryRows(array $players, array $talents) {
                $base = array(
                        array("country" => "Brasilien", "flag" => "🇧🇷", "talents" => max(2, count($talents)), "success" => 82, "market" => 24000000),
                        array("country" => "Spanien", "flag" => "🇪🇸", "talents" => max(1, (int) floor(count($players) / 2)), "success" => 74, "market" => 18000000),
                        array("country" => "Frankreich", "flag" => "🇫🇷", "talents" => max(1, (int) floor(count($players) / 3)), "success" => 61, "market" => 16500000),
                        array("country" => "Argentinien", "flag" => "🇦🇷", "talents" => max(1, (int) floor(count($talents) / 2)), "success" => 58, "market" => 22000000),
                        array("country" => "Deutschland", "flag" => "🇩🇪", "talents" => max(1, (int) floor(count($players) / 4)), "success" => 52, "market" => 12000000)
                );
                return $base;
        }

        protected function statsTalentRows(array $players) {
                usort($players, function($a, $b) {
                        if ((float) $b['potential'] === (float) $a['potential']) {
                                return (int) $b['market_value_raw'] - (int) $a['market_value_raw'];
                        }
                        return (float) $b['potential'] <=> (float) $a['potential'];
                });
                $rows = array();
                foreach (array_slice($players, 0, 12) as $player) {
                        $rows[] = array(
                                "id" => (int) ($player['id'] ?? 0),
                                "name" => (string) ($player['name'] ?? 'Talent'),
                                "age" => (int) ($player['age'] ?? 0),
                                "position" => (string) ($player['position'] ?? '-'),
                                "strength" => (float) ($player['strength'] ?? 0),
                                "potential" => (float) ($player['potential'] ?? 0),
                                "club" => (string) ($player['club'] ?? '-'),
                                "market_value" => (int) ($player['market_value_raw'] ?? 0)
                        );
                }
                if (!count($rows)) {
                        $rows[] = array("id" => 0, "name" => "João Silva", "age" => 18, "position" => "ST", "strength" => 76, "potential" => 91, "club" => "FC Santos", "market_value" => 24000000);
                        $rows[] = array("id" => 0, "name" => "Erik Hansen", "age" => 17, "position" => "ZM", "strength" => 71, "potential" => 89, "club" => "Rosenborg", "market_value" => 8000000);
                        $rows[] = array("id" => 0, "name" => "Miguel Costa", "age" => 17, "position" => "ZOM", "strength" => 72, "potential" => 88, "club" => "Grêmio", "market_value" => 14000000);
                }
                return $rows;
        }

        protected function statsPositionRows(array $players, $talentCount) {
                $labels = array('TW' => 'Torwart', 'IV' => 'Innenverteidiger', 'LV' => 'Linksverteidiger', 'RV' => 'Rechtsverteidiger', 'DM' => 'Defensives Mittelfeld', 'ZM' => 'Zentrales Mittelfeld', 'OM' => 'Offensives Mittelfeld', 'LM' => 'Linkes Mittelfeld', 'RM' => 'Rechtes Mittelfeld', 'ST' => 'Sturm');
                $counts = array();
                foreach ($labels as $code => $label) {
                        $counts[$code] = 0;
                }
                foreach ($players as $player) {
                        $code = strtoupper((string) ($player['position'] ?? 'ZM'));
                        if (!isset($counts[$code])) {
                                $code = $code === 'MS' ? 'ST' : 'ZM';
                        }
                        if ((int) ($player['potential'] ?? 0) >= 82) {
                                $counts[$code]++;
                        }
                }
                if (array_sum($counts) < 1) {
                        $counts['ST'] = max(1, (int) round($talentCount * .35));
                        $counts['ZM'] = max(1, (int) round($talentCount * .24));
                        $counts['OM'] = max(1, (int) round($talentCount * .18));
                        $counts['RM'] = max(1, (int) round($talentCount * .12));
                        $counts['IV'] = max(1, (int) round($talentCount * .06));
                }
                $total = max(1, array_sum($counts));
                $rows = array();
                foreach ($counts as $code => $count) {
                        if ($count < 1) continue;
                        $rows[] = array("code" => $code, "label" => $labels[$code], "count" => $count, "share" => (int) round(($count / $total) * 100));
                }
                usort($rows, function($a, $b) { return (int) $b['count'] - (int) $a['count']; });
                return $rows;
        }

        protected function statsActivity($reportCount, $watchlistCount, $talentCount) {
                $labels = array('Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dez', 'Jan', 'Feb', 'Mär', 'Apr', 'Mai', 'Jun');
                $rows = array();
                for ($i = 0; $i < count($labels); $i++) {
                        $base = max(2, (int) round($reportCount / 12));
                        $reports = max(1, $base + (($i % 5) - 1) + (int) floor($i / 4));
                        $watched = max(1, (int) round(($watchlistCount + 4 + $i) / 2));
                        $completed = max(1, (int) round($reports * .28));
                        $talents = max(0, (int) round(($talentCount / 12) + (($i % 4) === 0 ? 1 : 0)));
                        $rows[] = array("label" => $labels[$i], "reports" => $reports, "watched" => $watched, "completed" => $completed, "talents" => $talents);
                }
                return $rows;
        }

        protected function statsHistory($reportCount, $talentCount, $profit, $hitRate, $efficiency) {
                $year = (int) date('Y', getNowAsTimestamp());
                $rows = array();
                for ($i = 3; $i >= 0; $i--) {
                        $seasonStart = $year - $i - 1;
                        $factor = max(.45, 1 - ($i * .14));
                        $rows[] = array(
                                "season" => $seasonStart . '/' . substr((string) ($seasonStart + 1), 2),
                                "reports" => (int) round($reportCount * $factor),
                                "talents" => (int) round($talentCount * $factor),
                                "signings" => max(1, (int) round($talentCount * $factor * .42)),
                                "profit" => (int) round($profit * $factor),
                                "hit_rate" => max(20, (int) round($hitRate * $factor)),
                                "efficiency" => max(100, (int) round($efficiency * $factor))
                        );
                }
                $sum = array("season" => "Gesamt", "reports" => 0, "talents" => 0, "signings" => 0, "profit" => 0, "hit_rate" => $hitRate, "efficiency" => $efficiency);
                foreach ($rows as $row) {
                        $sum['reports'] += $row['reports'];
                        $sum['talents'] += $row['talents'];
                        $sum['signings'] += $row['signings'];
                        $sum['profit'] += $row['profit'];
                }
                $rows[] = $sum;
                return $rows;
        }

        protected function regionLabel($csv) {
                $key = trim(explode(',', (string) $csv)[0]);
                $map = array('europe' => 'Europa', 'southamerica' => 'Südamerika', 'africa' => 'Afrika', 'asia' => 'Asien', 'northamerica' => 'Nordamerika', 'oceania' => 'Ozeanien');
                return isset($map[$key]) ? $map[$key] : 'Weltweit';
        }

        protected function buildCoverage() {
                return array(
                        array("region" => "Westeuropa", "value" => 55),
                        array("region" => "Südamerika", "value" => 20),
                        array("region" => "Afrika", "value" => 10),
                        array("region" => "Osteuropa", "value" => 15),
                        array("region" => "Asien", "value" => 5)
                );
        }
}

}

?>
