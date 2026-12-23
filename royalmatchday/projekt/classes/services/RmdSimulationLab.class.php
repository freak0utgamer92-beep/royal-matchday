<?php

require_once __DIR__.'/RmdLabCoverage.class.php';

final class RmdSimulationLab {
    public const COUNTS = [100, 1000, 5000, 10000, 50000];
    public const MODES = ['full'=>'Vollständige Simulation','scores'=>'Ergebnissimulation','categories'=>'Kategorienanalyse',
        'texts'=>'Textanalyse','diagnose'=>'Ursachenanalyse','quality'=>'Vollständige Qualitätsprüfung','custom'=>'Eigene Auswahl'];
    public const ANALYSES = ['scores'=>'Einzelergebnisse','categories'=>'Kategorienabdeckung','texts'=>'Textabdeckung',
        'diagnose'=>'Ursachen- und Integritätsprüfung','stats'=>'Erweiterte Matchstatistiken','tactics'=>'Taktische Detailanalyse'];

    public static function analyses(string $mode,array $custom): array {
        return match ($mode) {
            'scores'=>['scores'],'categories'=>['categories'],'texts'=>['categories','texts'],
            'diagnose'=>['categories','texts','diagnose'],'quality'=>array_keys(self::ANALYSES),
            'custom'=>array_values(array_intersect(array_keys(self::ANALYSES),array_filter($custom,'is_string'))) ?: ['scores'],
            default=>['scores','stats','tactics'],
        };
    }
    public const SCENARIOS = [
        'balanced' => 'Ausgeglichen',
        'mismatch' => 'Favorit gegen Außenseiter',
        'press' => 'Hohes Pressing gegen tiefen Block',
        'early' => 'Frühe Abschlüsse gegen geduldigen Aufbau',
        'fatigue' => 'Ermüdete Mannschaft',
        'away' => 'Ohne Heimvorteil',
        'knockout' => 'K.-o.-Spiel mit Verlängerung',
        'coverage_mix' => 'Textabdeckung · Szenariomix',
    ];
    private const COVERAGE_CASES = [
        'balanced','press','early','mismatch','away','fatigue','knockout',
        'wings_and_marking','offside_and_counter','rain','snow','cloudy',
    ];
    public static function coverageCase(string $scenario,int $index): string {
        if ($scenario!=='coverage_mix') return $scenario;
        return self::COVERAGE_CASES[$index%count(self::COVERAGE_CASES)];
    }

    public static function scenarioLabel(string $scenario): string {
        return self::SCENARIOS[$scenario]??match ($scenario) {
            'wings_and_marking'=>'Flügelspiel gegen Manndeckung',
            'offside_and_counter'=>'Abseitsfalle gegen Konter',
            'rain'=>'Regen',
            'snow'=>'Schnee',
            'cloudy'=>'Bewölkt',
            default=>$scenario,
        };
    }
    public const TARGETS = [
        'goals' => ['Tore', '2,64', 2.60, 3.10],
        'shots' => ['Schüsse', '24,7', 22, 30],
        'on_target' => ['Schüsse aufs Tor', '7,0', 6, 9],
        'fouls' => ['Fouls', '16–17', 16, 17],
        'cards' => ['Karten', '2,7–2,9', 2.7, 2.9],
        'injuries' => ['Verletzungen', '0,19–0,20', 0.19, 0.20],
        'goalless' => ['0:0-Spiele (%)', '6 %', 5, 7],
        'standard' => ['Standardtore (%)', '25 %', 18, 26],
        'public_goal_var' => ['Öffentliche VAR-Prüfungen nach Tor (%)', null],
        'var_checks' => ['VAR-Prüfungen pro Spiel', null],
    ];
    public const PROFILES = ['youth'=>'Jugendtalent','senior'=>'Stammspieler','veteran'=>'Routinier'];
    public const CHECKS = [
        'finance'=>['Wirtschaft','Stadionkredit und Restschuld'],
        'competitions'=>['Wettbewerbe','Spielplan mit gerader und ungerader Teamzahl'],
        'transfers'=>['Verträge & Transfers','Letzte Transferrate und Rundungsrest'],
        'regressions'=>['Regressionstests','Geburtstag, Freundschaftsspiel und Training'],
    ];

    public static function check(string $key): array {
        if (!isset(self::CHECKS[$key])) throw new InvalidArgumentException('Ungültiger Testbereich.');
        [$label,$scope] = self::CHECKS[$key];
        $passed = match ($key) {
            'finance' => StadiumExpansionDataService::nextSeasonPayment(['credit_principal_remaining'=>10000,'credit_seasons_remaining'=>0])===10000
                && StadiumExpansionDataService::nextSeasonPayment(['credit_principal_remaining'=>0,'credit_seasons_remaining'=>2])===0,
            'competitions' => self::validSchedule(6) && self::validSchedule(7),
            'transfers' => FinanceSeasonSettlementService::nextInstallment(['seasons_total'=>3,'seasons_paid'=>1,'amount_per_season'=>100,'residual_amount'=>2])===100
                && FinanceSeasonSettlementService::nextInstallment(['seasons_total'=>3,'seasons_paid'=>2,'amount_per_season'=>100,'residual_amount'=>2])===102,
            'regressions' => self::checkDevelopment(),
        };
        return ['label'=>$label,'scope'=>$scope,'result'=>$passed?'Bestanden':'Prüfen'];
    }

    private static function validSchedule(int $teams): bool {
        $seen = [];
        foreach (ScheduleGenerator::createRoundRobinSchedule(range(1,$teams)) as $fixtures) {
            $available = array_fill_keys(range(1,$teams),true);
            foreach ($fixtures as [$home,$away]) {
                if ($home===$away || !isset($available[$home],$available[$away])) return false;
                unset($available[$home],$available[$away]);
                $pair = min($home,$away).':'.max($home,$away);
                if (isset($seen[$pair])) return false;
                $seen[$pair] = true;
            }
        }
        return count($seen)===$teams*($teams-1)/2;
    }

    private static function checkDevelopment(): bool {
        $player = ['geburtstag'=>'2008-12-03','age'=>99,'position_main'=>'ZM','strength'=>70];
        $before = strtotime('2026-12-02');
        $after = strtotime('2026-12-03');
        return (int)GamePlayerDevelopmentService::age($player,$before)===17
            && (int)GamePlayerDevelopmentService::age($player,$after)===18
            && !GamePlayerDevelopmentService::evolve($player,'training',[],$after)['columns']
            && !GamePlayerDevelopmentService::evolve($player,'match',['competition'=>'Freundschaftsspiel'],$after)['columns'];
    }

    public static function newRun(string $scenario,int $count,bool $local,string $mode='full',array $custom=[],int $seed=0): array {
        if (!isset(self::SCENARIOS[$scenario],self::MODES[$mode]) || $count<1 || $count>($local?50000:10000) || $seed<0 || $seed>1000000000) {
            throw new InvalidArgumentException('Ungültiger Testumfang oder ungültiges Szenario.');
        }
        $strategy = (string)getConfig('sim_strategy','DefaultSimulationStrategy');
        if (!in_array($strategy,['DefaultSimulationStrategy','DiscreteSpatialMatchStrategy'],true)) {
            throw new RuntimeException('Die konfigurierte Match-Engine unterstützt den isolierten Testmodus noch nicht.');
        }
        return ['id'=>bin2hex(random_bytes(8)),'type'=>'match','scenario'=>$scenario,'strategy'=>$strategy,
            'seed'=>$seed ?: random_int(1,1000000000),'settings'=>self::settingsFingerprint(),'engine'=>self::engineFingerprint($strategy),
            'mode'=>$mode,'analysis'=>self::analyses($mode,$custom),'score_rows'=>[],'status'=>'running',
            'created'=>time(),'target'=>$count,'done'=>0,'measurement_version'=>2,
            'histogram'=>array_fill(0,7,0),'totals'=>[], 'events'=>[], 'goal_types'=>[], 'shot_zones'=>[], 'team_metrics'=>[]];
    }

    public static function step(WebSoccer $website,array $run,int $limit=5,?DbConnection $db=null): array {
        if (($run['settings']??'')!==self::settingsFingerprint()) {
            throw new InvalidArgumentException('Die Match-Engine-Einstellungen haben sich geändert. Bitte einen neuen Lauf starten.');
        }
        if (isset($run['engine']) && $run['engine']!==self::engineFingerprint((string)getConfig('sim_strategy','DefaultSimulationStrategy'))) {
            throw new InvalidArgumentException('Der Engine-Code hat sich geändert. Bitte einen neuen Lauf starten.');
        }
        $analysis = $run['analysis'] ?? ['scores','stats','tactics'];
        $coverageRequested = (bool)array_intersect($analysis,['categories','texts','diagnose']);
        if ($coverageRequested && !$db) throw new InvalidArgumentException('Zur Textabdeckung wird der Liveticker-Bestand benötigt.');
        $rotateVariants=($run['mode']??'')==='quality';
        $coverage = $db ? new RmdLabCoverage((bool)array_intersect($analysis,['texts','diagnose']),in_array('diagnose',$analysis,true),$coverageRequested,$rotateVariants) : null;
        if ($coverage) {
            $coverage->counts = $run['coverage'] ?? $coverage->counts;
            if ($coverageRequested) $coverage->counts['measures_binding'] = true;
            if ($rotateVariants) $coverage->counts['rotation'] = 'least_tried';
            $db->connection->begin_transaction(MYSQLI_TRANS_START_READ_ONLY);
        }
        try {
            $simulator = new Simulator(null,$website);
            if ($coverage) {
                $inventoryHash = hash('sha256',serialize(RmdLabCoverage::inventory($db)));
                if (isset($run['inventory']) && $run['inventory']!==$inventoryHash) {
                    throw new InvalidArgumentException('Der Textbestand hat sich geändert. Bitte einen neuen Lauf starten.');
                }
                $run['inventory'] = $inventoryHash;
                $strategy = $simulator->getSimulationStrategy();
                if ($strategy instanceof DiscreteSpatialMatchStrategy) $strategy->bindDatabase($db);
                else $strategy->attachObserver(new MatchReportSimulationObserver($website,$db,true));
                $simulator->attachObserver(new MatchReportSimulatorObserver($website,$db));
                $simulator->attachObserver(new WeatherMatchSimulatorObserver($website,$db));
            }
            $deadline = microtime(true) + 2.0;
            $tactics = in_array('tactics',$analysis,true);
            $details = $tactics || in_array('stats',$analysis,true);
            for ($i=0; $i<$limit && $run['done']<$run['target']; $i++) {
                $coverage?->nextMatch();
                $scenario=self::coverageCase($run['scenario'],$run['done']);
                $sample = self::match($simulator,$scenario,$run['seed']+$run['done'],$details,$coverage,$tactics);
                if ($run['scenario']==='coverage_mix') $run['scenario_counts'][$scenario]=($run['scenario_counts'][$scenario]??0)+1;
                foreach (['totals','events','goal_types','shot_zones','shot_distances','team_metrics','tactics'] as $group) {
                    foreach ($sample[$group]??[] as $key=>$count) $run[$group][$key] = ($run[$group][$key]??0)+$count;
                }
                $run['score_rows'][] = [$sample['team_metrics']['home_goals'],$sample['team_metrics']['away_goals']];
                $run['histogram'][min(6,$sample['totals']['goals'])]++;
                $run['done']++;
                if (microtime(true)>=$deadline) break;
            }
        } finally {
            if ($coverage) $db->connection->rollback();
        }
        if ($coverageRequested) $run['coverage'] = $coverage->counts;
        if ($run['done']===$run['target']) $run['status'] = 'complete';
        return $run;
    }

    private static function engineFingerprint(string $strategy): string {
        $base = dirname(__DIR__);
        $paths = ["$base/$strategy.class.php","$base/Simulator.class.php","$base/services/TickerV2Pipeline.class.php",
            "$base/TickerV2Pipeline.class.php","$base/services/TickerV2TextMatcher.class.php","$base/services/TickerV2TextFamily.class.php",
            "$base/services/StandardMatchEventService.class.php","$base/SimulationHelper.class.php",
            "$base/services/MatchSimulationDynamicsService.class.php","$base/services/SpatialModelProfile.class.php",
            "$base/services/DiscreteSpatialMatchStrategy.class.php","$base/services/SpatialPassDifficulty.class.php",
            "$base/services/SpatialDribbleDecision.class.php","$base/services/TacticsV2Service.class.php",
            "$base/services/TickerV2DecisionState.class.php","$base/services/TickerV2MatchPhaseTracker.class.php",
            "$base/TickerV2Output.class.php","$base/services/TickerV2Output.class.php","$base/services/TickerV21SceneComposer.class.php",
            "$base/services/TacticalObservationService.class.php","$base/services/MatchEventMetrics.class.php",
            "$base/services/SpatialVarVisibility.class.php","$base/services/DiscretePitchState.class.php",
            "$base/services/TickerV2ContentBinding.class.php","$base/services/RmdLabCoverage.class.php",
            "$base/services/R31LibrarySceneContract.class.php",__FILE__];
        return hash('sha256',implode('',array_map(static fn($path)=>hash_file('sha256',$path),$paths)));
    }

    private static function settingsFingerprint(): string {
        global $conf;
        $settings = array_filter($conf,static fn($key)=>str_starts_with((string)$key,'sim_')
            || str_starts_with((string)$key,'tactics_'),ARRAY_FILTER_USE_KEY);
        ksort($settings);
        return hash('sha256',serialize($settings));
    }

    public static function isLocalRequest(array $server): bool {
        return in_array($server['REMOTE_ADDR']??'', ['127.0.0.1','::1'],true)
            && preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(?::[0-9]+)?$/iD',(string)($server['HTTP_HOST']??''))===1;
    }

    private static function match(Simulator $simulator,string $scenario,int $seed,bool $details,?RmdLabCoverage $coverage,bool $tactics): array {
        $home = self::team(1,$scenario);
        $away = self::team(2,$scenario);
        // Negative IDs are reserved for in-memory matches and cannot enter the live event ledger.
        $match = new SimulationMatch(-$seed,$home,$away,0);
        $match->physicalRandomSeed = $seed;
        $match->laboratoryCoverage = $coverage;
        $match->type = 'Ligaspiel';
        $match->penaltyShootingEnabled = $scenario==='knockout';
        $weather=match ($scenario) {
            'rain'=>['rain',13,17],'snow'=>['snow',0,10],'cloudy'=>['cloudy',17,12],default=>null,
        };
        if ($weather) [$match->weatherType,$match->weatherTempC,$match->weatherWindKmh]=$weather;
        $match->homeFieldStrengthBonus = $scenario==='away' ? 0 : (int)getConfig('sim_home_field_advantage',2);
        $events = $goalTypes = $shotZones = $shotDistances = $tactical = [];
        $standard = $publicGoalVar = $varChecks = 0;
        $match->laboratoryEventObserver = static function(array $event) use (&$events,&$goalTypes,&$shotZones,&$shotDistances,&$standard,&$publicGoalVar,&$varChecks,&$tactical,$details,$coverage,$tactics) {
            $type = $event['event_type'];
            $flags = $event['flags'] ?? [];
            $coverage?->physical($type,(string)($event['outcome']??''));
            if (!$details || !empty($flags['ticker_v2_observation'])) return;
            if ($type==='var_review' && ($event['outcome']??'')==='checking') {
                $varChecks++;
                $publicGoalVar+=(int)(($flags['decision_incident']['review_type']??'')==='goal');
            }
            $events[$type] = ($events[$type]??0)+1;
            if ($tactics && in_array($type,['shot','goal','pass_intercepted','tactical_change'],true)) {
                $side = ((int)($event['team_id']??0)===1)?'Heim':'Gast';
                $key = $side.' · '.$type.' · '.($event['attack_type']??'unbekannt');
                $tactical[$key] = ($tactical[$key]??0)+1;
            }
            $standardGoal = in_array($type,['penalty','free_kick'],true)
                && ($event['outcome']??'')==='goal' && empty($flags['penalty_shootout']);
            if (MatchEventMetrics::isAttempt($event)) {
                $zone = (string)(($event['zone']??'') ?: 'unbekannt');
                $shotZones[$zone] = ($shotZones[$zone]??0)+1;
                $distance = MatchEventMetrics::shotDistanceBand($event);
                $shotDistances[$distance] = ($shotDistances[$distance]??0)+1;
            }
            if ($type==='goal' || $standardGoal) {
                $origin = (string)($flags['origin_event_type']??$flags['restart_type']??'');
                $kind = (string)($flags['finish_type']??($origin ?: 'unbekannt'));
                $goalTypes[$kind] = ($goalTypes[$kind]??0)+1;
                if ($standardGoal || ($origin!=='throw_in' && (($event['attack_type']??'')==='set_piece'
                    || in_array($origin,['corner','free_kick','direct_free_kick','indirect_free_kick','penalty'],true)))) $standard++;
            }
        };
        try {
            $simulator->simulateMatch($match,140);
        } finally {
            if ($coverage) TickerV2Pipeline::resetHistory($match->id);
        }
        if (!$match->isCompleted) throw new RuntimeException('Das isolierte Spiel wurde nicht vollständig berechnet.');
        $goals = $home->getGoals()+$away->getGoals();
        $teamMetrics = ['home_goals'=>$home->getGoals(),'away_goals'=>$away->getGoals(),
            'home_wins'=>(int)($home->getGoals()>$away->getGoals()),'away_wins'=>(int)($away->getGoals()>$home->getGoals()),
            'draws'=>(int)($home->getGoals()===$away->getGoals()),'home_shots'=>0,'away_shots'=>0];
        if (!$details) return ['totals'=>['goals'=>$goals,'goalless'=>(int)($goals===0)],'events'=>[],
            'goal_types'=>[],'shot_zones'=>[],'team_metrics'=>array_diff_key($teamMetrics,['home_shots'=>0,'away_shots'=>0])];
        $unclassifiedGoals = $goals - array_sum($goalTypes);
        if ($unclassifiedGoals>0) $goalTypes['unbekannt'] = ($goalTypes['unbekannt']??0)+$unclassifiedGoals;
        $totals = ['goals'=>$goals,'goalless'=>(int)($goals===0),'standard'=>$standard,
            ...($simulator->getSimulationStrategy() instanceof DiscreteSpatialMatchStrategy?['public_goal_var'=>$publicGoalVar,'var_checks'=>$varChecks]:[]),
            'shots'=>0,'on_target'=>0,'fouls'=>0,'cards'=>0,'injuries'=>0];
        foreach (['home'=>$home,'away'=>$away] as $side=>$team) {
            $events['substitutions'] = ($events['substitutions']??0)+(int)$team->substitutionsExecuted;
            $events['corners_won'] = ($events['corners_won']??0)+(int)$team->cornersWon;
            $players = array_merge(...array_values($team->positionsAndPlayers));
            $players = array_merge($players,$team->removedPlayers);
            $seen = [];
            foreach ($players as $player) {
                if (isset($seen[$player->id])) continue;
                $seen[$player->id] = true;
                $totals['shots'] += $player->getShoots();
                $teamMetrics[$side.'_shots'] += $player->getShoots();
                $totals['on_target'] += $player->getShotsOnTarget();
                $totals['fouls'] += $player->getFoulsCommitted();
                $totals['cards'] += (int)$player->yellowCards+(int)(bool)$player->redCard;
                $totals['injuries'] += (int)($player->injured>0);
            }
        }
        return ['totals'=>$totals,'events'=>$events,'goal_types'=>$goalTypes,'shot_zones'=>$shotZones,'shot_distances'=>$shotDistances,
            'team_metrics'=>$teamMetrics,'tactics'=>$tactical];
    }

    private static function team(int $side,string $scenario): SimulationTeam {
        $team = new SimulationTeam($side,50);
        if (getConfig('sim_strategy','DefaultSimulationStrategy') === 'DefaultSimulationStrategy') $team->tacticsV2 = ['enabled'=>false];
        $team->name = $side===1 ? 'Labor Heim' : 'Labor Gast';
        $positions = match ($scenario) {
            'early' => ['T','LV','IV','IV','RV','DM','ZM','OM','LS','MS','RS'],
            'press' => $side===1 ? ['T','LV','IV','IV','RV','DM','ZM','ZM','LS','MS','RS']
                               : ['T','LV','IV','IV','IV','RV','DM','ZM','LM','RM','MS'],
            default => ['T','LV','IV','IV','RV','LM','ZM','ZM','RM','MS','MS'],
        };
        $team->setup = $scenario==='press' ? ($side===1?'4-3-3':'5-4-1') : '4-4-2';
        $team->formationPreset = $scenario==='press' ? ($side===1?'f433':'f541') : 'f442';
        if ($scenario==='early') { $team->setup='4-3-3'; $team->formationPreset='f433'; }
        if ($scenario==='press' && $side===1) {
            $team->offensive = 63;
            $team->tacticDef = 'high_line';
            $team->pressDef = 1;
            $team->pressMid = $team->pressAtt = 2;
        }
        if ($scenario==='wings_and_marking') {
            $team->tacticDef=$side===1?'deep_line':'man_marking';
            $team->tacticMid=$side===1?'wing_play':'short_passing';
            $team->tacticAtt=$side===1?'wings':'center';
            $team->tempo=$side===1?'high':'calm';
        }
        if ($scenario==='offside_and_counter') {
            $team->tacticDef=$side===1?'offside_trap':'high_line';
            $team->tacticAtt=$side===1?'center':'counter';
            $team->tacticMid=$side===1?'short_passing':'long_balls';
            $team->counterattacks=$side===2;
        }
        if ($scenario==='press' && $side===2) {
            $team->offensive = 43;
            $team->counterattacks = true;
            $team->tacticAtt = 'counter';
        }
        $strength = $scenario==='mismatch' ? ($side===1?83:55) : 72;
        $fitness = $scenario==='fatigue' && $side===2 ? 55 : 90;
        $lineup = [];
        foreach (array_merge($positions,['T','IV','ZM','MS']) as $index=>$position) {
            $broad = SimulationHelper::resolveBroadPositionForPlayer($position);
            $player = new SimulationPlayer(100*$side+$index+1,$team,$broad,$position,'','',3,25,
                $strength,$strength,$fitness,$fitness,80);
            $player->name = ($side===1?'Heim':'Gast').' '.($index+1);
            if ($index<11) $team->positionsAndPlayers[$broad][] = $player;
            else $team->playersOnBench[$player->id] = $player;
            $lineup[] = $player;
        }
        $team->substitutions[] = new SimulationSubstitution(65,$lineup[13],$lineup[6]);
        if ($team->tacticsV2===null) TacticsV2Service::prepareLaboratoryDocument($team);
        if ($scenario==='early') {
            $team->tacticAtt=$side===1?'long_shots':'wings';
            if (!empty($team->tacticsV2['enabled'])) {
                $team->tacticsV2['team']['attack_behavior']=$side===1?'early':'patient';
                foreach ($team->tacticsV2['slots'] as &$slot) {
                    if (isset(TacticsV2Catalog::instructions($slot['position'])['shooting'])) {
                        $slot['instructions']['shooting']=$side===1?'more':'less';
                    }
                }
                unset($slot);
            }
        }
        return $team;
    }

    public static function eventBench(DbConnection $db,string $event,string $category,int $textId,int $count): array {
        $inventory = RmdLabCoverage::inventory($db);
        if (!isset(self::benchEvents()[$event]) || !array_key_exists($category,$inventory['categories'])
            || !in_array($count,[10,100,1000],true) || $textId<0) {
            throw new InvalidArgumentException('Bitte Ereignis, Kategorie und Testumfang prüfen.');
        }
        [$type,$outcome,$flags] = self::benchEvents()[$event];
        $textRows = array_filter($inventory['texts'],static fn($row)=>$row['aktion']===$category && (!$textId || (int)$row['id']===$textId));
        if ($textId && !$textRows) throw new InvalidArgumentException('Diese Text-ID gehört nicht zur ausgewählten Kategorie.');
        $coverage = new RmdLabCoverage();
        $examples = [];
        $variantChecks = [];
        $variants = array_column(TickerV2Output::library($db)[$category]??[],null,'id');
        $db->connection->begin_transaction(MYSQLI_TRANS_START_READ_ONLY);
        try {
            for ($i=0;$i<$count;$i++) {
                $home = self::team(1,'balanced');
                $away = self::team(2,'balanced');
                $match = new SimulationMatch(-1900000000-$i,$home,$away,0);
                $match->laboratoryCoverage = $coverage;
                $match->type = 'Ligaspiel';
                $match->minute = 15+$i%75;
                $homePlayers = array_merge(...array_values($home->positionsAndPlayers));
                $awayPlayers = array_merge(...array_values($away->positionsAndPlayers));
                $actor = $homePlayers[count($homePlayers)-1];
                $opponent = $awayPlayers[min(4,count($awayPlayers)-1)];
                $keeper = $away->positionsAndPlayers['T'][0] ?? $awayPlayers[0];
                $roles = ['actor'=>$actor,'player'=>$actor,'shooter'=>$actor,'scorer'=>$actor,'runner'=>$actor,
                    'goalkeeper'=>$keeper,'keeper'=>$keeper,'offender'=>$opponent,'victim'=>$actor,'fouled'=>$actor,
                    'opponent'=>$opponent,'defender'=>$opponent,'sub_out'=>$actor,'sub_in'=>$homePlayers[2],
                    'passer'=>$homePlayers[2],'receiver'=>$actor,'thrower'=>$homePlayers[2],'winner'=>$actor,'loser'=>$opponent];
                if (isset($flags['throw_in_resolution'])) {
                    $flags['throw_in_resolution']['opponent_id']=(int)$opponent->id;
                    if ($type==='pass_intercepted') $roles['interceptor']=$opponent;
                }
                $coverage->nextMatch();
                try {
                    $result = TickerV2Output::decision($db,$match,$type,$home,$roles,$outcome,$flags+['is_key_event'=>true]);
                    if ($i<3) $examples[] = ['minute'=>$match->minute,'id'=>$result['message_id']??null,
                        'category'=>$result['category']??'','text'=>$result['text']??'','reason'=>$result['reason']??''];
                    if ($i===0) {
                        $scene = $result['scene_context'] ?? TickerSceneContext::fromMatch($match,StandardMatchEventService::currentContext($match));
                        if ($scene) {
                            $allowed = TickerV2ContentBinding::allows($scene,$category);
                            foreach ($textRows as $id=>$row) {
                                $check = new RmdLabCoverage();
                                $match->laboratoryCoverage=$check;
                                TickerV2Pipeline::resetHistory($match->id);
                                $attempt=isset($variants[$id])?TickerV2Output::emit($db,$match,[$category=>[$variants[$id]]]):[];
                                $metrics=$check->counts['texts'][$id]??[];
                                $rendered=!empty($metrics['rendered']);
                                $findings=array_keys(array_diff_key($metrics,array_flip(['offered','eligible','selected','rendered'])));
                                if (!$rendered && !$findings) $findings[]=$attempt['reason']??($row['active']?'library_variant_not_published':'inactive');
                                $variantChecks[]=['id'=>$id,'active'=>(int)$row['active'],'binding'=>$allowed,
                                    'output'=>$rendered?$attempt['text']:'','findings'=>$findings];
                            }
                            $match->laboratoryCoverage=$coverage;
                        }
                    }
                } finally {
                    TickerV2Pipeline::resetHistory($match->id);
                }
            }
        } finally {
            $db->connection->rollback();
        }
        return ['event'=>$event,'category'=>$category,'count'=>$count,'examples'=>$examples,'variants'=>$variantChecks,
            'measured'=>$coverage->counts['categories'][$category]??[],'output'=>$coverage->counts['output']];
    }

    public static function benchEvents(): array {
        $events = [
            'var_review'=>['var_review','checking',['var_subject'=>'penalty','var_reason'=>'foul','var_stage'=>'review']],
            'offside'=>['offside','offside',['offside_facts'=>['offence'=>true],'failed_pass'=>true]],
            'offside_through_ball'=>['offside','offside',['offside_facts'=>['offence'=>true],'offside_context'=>'through_ball','failed_pass'=>true]],
            'offside_cross'=>['offside','offside',['offside_facts'=>['offence'=>true],'offside_context'=>'cross','failed_pass'=>true]],
            'goal_line_review'=>['goal_line_review','checking',['goal_line_decision'=>'goal']],
            'penalty'=>['penalty','awarded',['var_reason'=>'foul']],
            'penalty_saved'=>['penalty','saved',[]],
            'shootout_goal'=>['penalty','goal',['penalty_shootout'=>true,'shootout_attempt'=>3,'shootout_score'=>['home'=>2,'away'=>1]]],
            'shootout_saved'=>['penalty','saved',['penalty_shootout'=>true,'shootout_attempt'=>3,'shootout_score'=>['home'=>1,'away'=>1]]],
            'weather_rain'=>['weather','weather',['weather_notice'=>2,'weather_type'=>'rain','weather_temperature'=>13,'weather_wind'=>17]],
            'weather_snow'=>['weather','weather',['weather_notice'=>3,'weather_type'=>'snow','weather_temperature'=>0,'weather_wind'=>10]],
            'red_card'=>['red_card','shown',[]],
            'injury'=>['injury','injured',[]],
            'shot_saved'=>['shot','saved',['shot_outcome'=>'saved']],
            'goal'=>['goal','goal',['shot_outcome'=>'goal']],
            'substitution'=>['substitution','completed',['substitution_reason'=>'tactical']],
        ];
        foreach ([
            'throw_in_safe'=>[true,false,false,2],'throw_in_quick'=>[true,false,true,2],
            'throw_in_long'=>[true,false,false,4],'throw_in_lost'=>[false,false,false,2],
            'throw_in_duel_won'=>[true,true,false,2],'throw_in_duel_lost'=>[false,true,false,2],
        ] as $key=>[$retained,$contested,$quick,$distance]) {
            $events[$key]=[$retained?'pass_completed':'pass_intercepted',$retained?'completed':'intercepted',[
                'assist_type'=>'throw_in','throw_in_resolution'=>[
                    'restart_event_id'=>1,'retained'=>$retained,'contested'=>$contested,'quick'=>$quick,'distance_cells'=>$distance,
                ],
            ]];
        }
        foreach ((new ReflectionClass(StandardMatchEventType::class))->getConstants() as $key) $events[$key] ??= [$key,'',[]];
        ksort($events);
        return $events;
    }

    public static function reference(array $run): array {
        $scenario = $run['scenario']??'';
        $metrics = self::metrics($run);
        $targets = [];
        if ($scenario==='balanced') {
            foreach (self::TARGETS as $key=>[$label,$target]) {
                if ($target!==null && isset($metrics[$key])) $targets[$key] = $target;
            }
        }
        $note = match ($scenario) {
            'balanced'=>'Die Zahlen sind Richtwerte für ausgeglichene Paarungen. Ziel für den Abstand zwischen Heim- und Auswärtssiegen sind rund vier Prozentpunkte über viele Partien.',
            'away'=>'Bei gleichen Startbedingungen sind ähnlich viele Heim- und Auswärtssiege zu erwarten. Die Differenz über viele Spiele ist aussagekräftig.',
            'mismatch'=>'Der Favorit (Heim) soll häufiger gewinnen und mehr Chancen haben. Der Außenseiter soll weiterhin gewinnen können.',
            'press'=>'Verglichen werden Pressing und tiefer Block, insbesondere Ballgewinne, Abseits und die Verteilung der Abschlüsse. Die Torzahl hat für diese Paarung keinen festen Sollwert.',
            'early'=>'Beide Mannschaften spielen 4-3-3. Verglichen werden Abschlüsse nach Zone und Entfernung bei früher Schussanweisung und geduldigem Aufbau.',
            'fatigue'=>'Die Effekte der Ermüdung (Gast) sind vor und nach der Pause zu vergleichen. Dafür braucht es einen Vergleichslauf mit frischen Kadern.',
            'knockout'=>'Die Gesamttore können aus 120 Spielminuten stammen. Tore im Elfmeterschießen zählen separat.',
            'coverage_mix'=>'Der Szenariomix wechselt Kader, Taktiken, Spielbedingungen und K.-o.-Partien nach einem festen Plan. Er dient der Textabdeckung. Für das Heimvorteil-Balancing gilt das Szenario Ausgeglichen.',
            default=>'Starte einen Testlauf für den passenden Vergleich.',
        };
        $distribution = [];
        $scores = $run['score_rows']??[];
        if ($scores) {
            $frequency = [];
            $wide = $homeWins = $awayWins = $draws = 0;
            foreach ($scores as [$home,$away]) {
                $score = $home.':'.$away;
                $frequency[$score] = ($frequency[$score]??0)+1;
                $wide += (int)(abs($home-$away)>=4);
                $homeWins += (int)($home>$away);
                $awayWins += (int)($away>$home);
                $draws += (int)($home===$away);
            }
            rsort($frequency,SORT_NUMERIC);
            $games = count($scores);
            $distribution = [
                'Vier häufigste Ergebnisse'=>100*array_sum(array_slice($frequency,0,4))/$games,
                'Heimsiege'=>100*$homeWins/$games,
                'Unentschieden'=>100*$draws/$games,
                'Auswärtssiege'=>100*$awayWins/$games,
                'Abstand Heim- und Auswärtssiege'=>100*($homeWins-$awayWins)/$games,
                'Mindestens vier Tore Differenz'=>100*$wide/$games,
            ];
        }
        if (isset($metrics['standard'])) {
            $note .= empty($run['measurement_version']) ? ' Historischer Lauf mit Einwürfen in der Standard-Definition.'
                : ' Standardtore umfassen Ecken, Freistöße und Strafstöße, ausgenommen das Elfmeterschießen.';
        }
        return ['note'=>$note,'targets'=>$targets,'distribution'=>$distribution];
    }

    public static function metrics(array $run): array {
        if (empty($run['done'])) return [];
        $values = [];
        foreach (self::TARGETS as $key=>$target) {
            if (!array_key_exists($key,$run['totals']??[])) continue;
            $total = $run['totals'][$key];
            $values[$key] = match ($key) {
                'standard','public_goal_var' => !empty($run['totals']['goals']) ? 100*$total/$run['totals']['goals'] : null,
                'goalless' => 100*$total/$run['done'],
                default => $total/$run['done'],
            };
        }
        return $values;
    }

    public static function development(string $profile,int $performance,int $injuryWeeks): array {
        if (!isset(self::PROFILES[$profile]) || $performance<0 || $performance>100 || $injuryWeeks<0 || $injuryWeeks>30) {
            throw new InvalidArgumentException('Ungültiges Entwicklungsprofil.');
        }
        [$age,$strength,$potential] = match ($profile) {
            'youth'=>[17,61,88], 'senior'=>[25,74,84], 'veteran'=>[32,78,81],
        };
        $start = new DateTimeImmutable('today');
        $base = ['id'=>21,'position_main'=>'ZM','strength'=>$strength,'potenzial'=>$potential,
            'geburtstag'=>$start->modify("-$age years")->format('Y-m-d')];
        foreach (PlayerGlobalAttributeService::getAllAttributeKeys() as $key) $base['ga_'.$key] = $strength;
        $series = ['breakthrough'=>[]];
        foreach (['regular'=>85,'limited'=>22] as $seriesKey=>$minutes) {
            $row = $base;
            $series[$seriesKey] = [$strength];
            $series['breakthrough'][$seriesKey] = 0;
            for ($year=0; $year<3; $year++) {
                for ($week=0; $week<52; $week++) {
                    $date = $start->modify("+$year years")->modify("+$week weeks");
                    $at = $date->getTimestamp();
                    $row['verletzt'] = (int)($week < $injuryWeeks);
                    $row = array_replace($row,GamePlayerDevelopmentService::evolve($row,'aging',[],$at)['columns']);
                    if ($week >= $injuryWeeks && $week < 34) {
                        $input = ['minutes'=>$minutes,'performance'=>$performance,'competition'=>'Ligaspiel','level'=>0.9,'played_at'=>$at];
                        $evaluation = GamePlayerDevelopmentService::evolve($row,'match',$input,$at);
                        if (!empty($evaluation['breakthrough'])) $series['breakthrough'][$seriesKey]++;
                        $row = array_replace($row,$evaluation['columns']);
                    }
                }
                $series[$seriesKey][] = $row['strength'];
            }
        }
        return $series;
    }
}
