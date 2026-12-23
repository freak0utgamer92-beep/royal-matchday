<?php
require_once __DIR__ . '/MatchEventMetrics.class.php';
require_once __DIR__ . '/LivePlayerSnapshotService.class.php';

/** Presentation of one match's player rows, published events and native checkpoints. */
final class MatchPlayerAnalysisService {
    private const STORED = array(
        'minutes'=>'minuten_gespielt', 'grade'=>'note', 'goals'=>'tore', 'assists'=>'assists',
        'yellow'=>'karte_gelb', 'red'=>'karte_rot', 'shots'=>'shoots', 'on_target'=>'shots_on_target',
        'passes_ok'=>'passes_successed', 'passes_failed'=>'passes_failed', 'duels_won'=>'wontackles',
        'duels_lost'=>'losttackles', 'interceptions'=>'interceptions', 'contacts'=>'ballcontacts',
        'fouls'=>'fouls_committed', 'fouls_suffered'=>'fouls_suffered', 'dribbles'=>'dribbles_won',
        'blocks'=>'blocked_shots', 'recoveries'=>'recoveries', 'losses'=>'ball_losses', 'saves'=>'saves',
        'sprint_duels'=>'sprint_duels_won', 'big_missed'=>'big_chances_missed',
        'catches'=>'goalkeeper_catches', 'parries'=>'goalkeeper_parries', 'conceded_inside'=>'goals_conceded_inside_box', 'conceded_outside'=>'goals_conceded_outside_box',
    );

    public static function build(WebSoccer $websoccer, DbConnection $db, array $match, array $center, array $reports): array {
        $id = (int) $match['match_id'];
        $finished = !empty($match['match_simulated']);
        $minute = (int) ($match['match_minutes'] ?? 0);
        $context = rtrim((string) $websoccer->getConfig('context_root'), '/');
        $players = self::roster($websoccer, $db, $match, $center['tactics'] ?? array(), $context, $finished);
        $eventData = self::events($match, $center['stadium_momentum_rows'] ?? array(), $reports, array_keys($players));
        $checkpoints = $finished ? array() : LivePlayerSnapshotService::visible($db, $id, $minute);
        foreach ($players as $playerId => &$player) {
            $events = $eventData[$playerId] ?? array();
            $estimatedFromEvents = $events['metrics'] ?? array();
            $checkpoint = $checkpoints[0]['players'][$playerId] ?? array();
            $previous = $checkpoints[1]['players'][$playerId]['grade'] ?? null;
            $player['actions'] = $events['actions'] ?? array();
            $player['passes'] = $events['passes'] ?? array();
            $player['cells'] = $events['cells'] ?? array();
            $player['heat_samples'] = $events['heat_samples'] ?? array();
            // Add only event-specific counters not directly exposed by the engine's aggregates.

            $stats = $finished ? $player['stats'] : $checkpoint;
            unset($stats['fitness']);
            $stats += $estimatedFromEvents;
            $grade = (float) ($stats['grade'] ?? 0);
            $player['grade'] = $grade >= 1 && $grade <= 6 ? round($grade, 1) : null;
            $player['grade_change'] = $player['grade'] !== null && $previous !== null
                ? round(round((float) $previous, 1) - $player['grade'], 1) : null;
            $player['stats_minute'] = $checkpoint ? $checkpoints[0]['minute'] : null;
            $player['stats_clock'] = $checkpoint ? LiveMatchPresentationService::minuteLabel($checkpoints[0]['minute'], $match) : null;
            if (!$finished) $player['fitness'] = self::fitness($checkpoint['fitness'] ?? array());
            $player['stats'] = self::derivedMetrics($stats);
            $minutes = $stats['minutes'] ?? null;
            $player['participation'] = ($minutes !== null && $minutes > 0) || !empty($player['actions']) ? 'used'
                : (($minutes !== null && $minutes == 0) || $player['status'] === 'Ersatzbank' ? 'not_used' : 'unknown');
        }
        unset($player);
        return array('match_id'=>$id, 'finished'=>$finished, 'players'=>(object) $players);
    }

    private static function roster(WebSoccer $websoccer, DbConnection $db, array $match, array $tactics, $context, $finished): array {
        $teamIds = array((int) $match['match_home_id'], (int) $match['match_guest_id']);
        $teams = array();
        $lineup = array();
        foreach (array('home','guest') as $i => $side) {
            $teams[$teamIds[$i]] = array(
                'team'=>$match['match_'.$side.'_name'], 'team_id'=>$teamIds[$i], 'side'=>$side, 'formation'=>$tactics[$side]['formation'] ?? '',
                'crest'=>self::asset($context, 'club', ($match['match_'.$side.'_picture'] ?? '') ?: ($match['match_'.$side.'_logo'] ?? '')),
            );
            $tactic = $tactics[$side] ?? array();
            $starters = array_fill_keys(array_column($tactic['start_layout'] ?? array(), 'id'), true);
            $reserves = array_fill_keys(array_column($tactic['bench'] ?? array(), 'id'), true);
            foreach (array_merge($tactic['bench'] ?? array(), $tactic['start_layout'] ?? array(), $tactic['layout'] ?? array()) as $point) {
                if (!empty($point['id'])) {
                    $point['status'] = !empty($point['red']) ? 'Platzverweis' : (($point['subbed'] ?? '')
                        ?: (isset($starters[$point['id']]) ? 'Startelf' : (isset($reserves[$point['id']]) ? 'Ersatzbank' : '')));
                    $lineup[$point['id']] = $point;
                }
            }
        }

        $players = array();
        $result = $db->querySelect(($finished ? 'M.*,' : 'M.team_id,M.position_main,')
            . 'P.id AS player_id,P.vorname,P.nachname,P.kunstname,P.picture',
            'spiel_berechnung M INNER JOIN spieler P ON P.id=M.spieler_id',
            'M.spiel_id=%d AND M.team_id IN (%d,%d) ORDER BY M.id ASC', array((int) $match['match_id'], $teamIds[0], $teamIds[1]));
        if (!$result) return $players;
        while ($row = $result->fetch_assoc()) {
            $id = (int) $row['player_id'];
            $team = $teams[(int) $row['team_id']];
            $point = $lineup[$id] ?? array();
            $stats = array();
            $fitness = array();
            $used = $finished && (int) ($row['minuten_gespielt'] ?? 0) > 0;
            if ($used) {
                foreach (self::STORED as $key => $field) {
                    if (isset($row[$field]) && is_numeric($row[$field])) $stats[$key] = (float) $row[$field];
                }
                $fitness = self::fitness(array('stamina'=>$row['w_kondition'] ?? null, 'freshness'=>$row['w_frische'] ?? null));
            } elseif ($finished && isset($row['minuten_gespielt'])) {
                $stats['minutes'] = 0;
            }
            $players[$id] = $team + array(
                'id'=>$id, 'name'=>trim((string) $row['kunstname']) ?: trim($row['vorname'].' '.$row['nachname']),
                'number'=>(int) ($point['shirt_number'] ?? 0), 'status'=>$point['status'] ?? '', 'position'=>$point['position'] ?? $row['position_main'],
                'portrait'=>self::asset($context, 'player', $row['picture']),
                'profile'=>$websoccer->getInternalUrl('player', 'id='.$id), 'stats'=>$stats, 'fitness'=>$fitness,
            );
        }
        $result->free();
        return $players;
    }

    private static function asset($context, $type, $filename): string {
        return trim((string) $filename) === '' ? '' : $context.'/uploads/'.$type.'/'.rawurlencode($filename);
    }

    private static function fitness(array $values): array {
        return array_map('floatval', array_filter($values, function ($value) { return is_numeric($value) && $value >= 0 && $value <= 100; }));
    }

    private static function derivedMetrics(array $stats): array {
        if (isset($stats['passes_ok'], $stats['passes_failed'])) {
            $stats['passes'] = $stats['passes_ok'] + $stats['passes_failed'];
            if ($stats['passes'] > 0) $stats['pass_pct'] = round(100 * $stats['passes_ok'] / $stats['passes'], 1);
        }
        if (isset($stats['conceded_inside'], $stats['conceded_outside'])) $stats['conceded'] = $stats['conceded_inside'] + $stats['conceded_outside'];
        unset($stats['conceded_inside'], $stats['conceded_outside']);
        if (isset($stats['duels_won'], $stats['duels_lost'])) $stats['duels'] = $stats['duels_won'] + $stats['duels_lost'];
        unset($stats['grade'], $stats['passes_failed']);
        return $stats;
    }

    private static function events(array $match, array $rows, array $reports, array $ids): array {
        $data = array();
        $recognized = array_fill_keys($ids, true);
        $reportByEvent = array();
        foreach ($reports as $report) {
            $eventId = (int) ($report['mc_event_id'] ?? 0);
            if ($eventId > 0) $reportByEvent[$eventId] = $report;
        }
        $seen = array();
        $keyPassSources = array();
        $completedPassers = array();
        $nativeMatch = false;
        $nativeCards = array();
        foreach ($rows as $row) {
            $e = json_decode((string) ($row['event_context'] ?? ''), true);
            $f = $e['flags'] ?? array();
            if (($f['physical_model'] ?? '') !== 'discrete_pitch_v1' || !empty($f['ticker_v2_observation'])) continue;
            $eventId = (int) ($e['event_id'] ?? 0);
            if ($eventId < 1 || isset($seen[$eventId])) continue;
            $seen[$eventId] = true;
            $nativeMatch = true;
            $type = $e['event_type'] ?? '';
            if ($type === '') continue;
            $roles = $e['roles'] ?? array();
            $when = (int) ($e['minute'] ?? $row['minute'] ?? 0);
            $outcome = $e['outcome'] ?? '';
            $shootout = !empty($f['penalty_shootout']);
            $period = (string) ($f['clock']['period'] ?? '');
            $clockLabel = $f['clock']['label'] ?? LiveMatchPresentationService::minuteLabel($when, $match);
            // Keep recorded phases and labels on every spatial sample. Stadium coordinates remain fixed across halves.
            if ($period === '') $period = self::period($when, $match);
            $report = $reportByEvent[$eventId] ?? array();
            $attempt = MatchEventMetrics::isAttempt($e);
            $passOk = MatchEventMetrics::isCompletedPass($e);
            $passFailed = MatchEventMetrics::isFailedPass($e);
            $category = self::category($type, $attempt, $passOk || $passFailed);
            $passer = (int) ($roles['passer']['id'] ?? 0);
            $source = self::cell($f['pass_path']['source_cell'] ?? $f['inaccurate_pass']['source_cell'] ?? null);
            $end = self::cell($f['pass_path']['target_cell'] ?? $f['inaccurate_pass']['intended_target_cell'] ?? null);
            $long = $type === 'long_pass_completed' || ($f['assist_type'] ?? '') === 'long_ball';
            if ($attempt) {
                $linkedPass = (int) ($f['delivery_event_id'] ?? 0);
                if ($linkedPass) $keyPassSources[$linkedPass] = true;
            }
            $participants = array();
            foreach ($roles as $role => $person) {
                $pid = (int) ($person['id'] ?? 0);
                if (!isset($recognized[$pid])) continue;
                $participants[$pid][] = $role;
            }
            foreach ($participants as $pid => $involved) {
                $p =& $data[$pid];
                if ($shootout) {
                    $p['actions'][$eventId] = self::action($match, $when, $eventId, $report, 'shootout', $type, $outcome, true, (int) ($f['shootout_attempt'] ?? 0));
                    unset($p);
                    continue;
                }
                $m =& $p['metrics'];
                if ($m === null) $m = array();
                $isPasser = $pid === $passer;
                if ($isPasser && ($passOk || $passFailed)) {
                    if ($passOk) $completedPassers[$eventId] = $pid;
                    self::add($m, $passOk ? 'passes_ok' : 'passes_failed');
                    if ($long) {
                        self::add($m, 'long_passes');
                        if ($passOk) self::add($m, 'long_ok');
                    }
                    if (!empty($f['delivery_resolution'])) {
                        self::add($m, 'crosses');
                        if ($passOk) self::add($m, 'crosses_ok');
                    }
                    // Lines require actual emitted route endpoints; a nominal receiver is insufficient for a failed pass.
                    $route = $f['pass_path']['traversed_route'] ?? $f['inaccurate_pass']['traversed_route'] ?? array();
                    $destination = $passOk ? $end : ($route ? self::routeEnd($route) : null);
                    if ($source && $destination) $p['passes'][] = array('id'=>$eventId,'from'=>$source,'to'=>$destination,'ok'=>$passOk,'long'=>$long,'minute'=>$when,'period'=>$period,'clock'=>$clockLabel);
                }
                if ($attempt && self::has($involved, 'shooter','scorer')) {
                    self::add($m, 'shots');
                    if (MatchEventMetrics::isOnTarget($e)) self::add($m, 'on_target');
                    if ((int) ($e['chance_quality'] ?? $f['chance_quality'] ?? 0) >= 70) self::add($m, 'big_chances');
                }
                if (($type === 'goal' || (in_array($type, array('penalty', 'free_kick'), true) && $outcome === 'goal')) && empty($f['own_goal']) && ($f['finish_type'] ?? $f['goal_flavor'] ?? '') !== 'own_goal') {
                    if (self::has($involved,'scorer','shooter')) self::add($m, 'goals');
                    if (self::has($involved,'assister','assist')) self::add($m, 'assists');
                }
                if (self::has($involved, 'goalkeeper') && ($attempt || $type === 'goal')) {
                    if ($outcome === 'saved') self::add($m, 'saves');
                    if ($outcome === 'goal') self::add($m, 'conceded');
                    if ($outcome === 'saved' && $type === 'penalty') self::add($m, 'penalties_saved');
                }
                if ($type === 'duel_ball_won') {
                    if (self::has($involved, 'winner')) self::add($m, 'duels_won');
                    if (self::has($involved, 'loser')) self::add($m, 'duels_lost');
                }
                if ($type === 'pass_intercepted' && self::has($involved, 'interceptor')) self::add($m, 'interceptions');
                if ($type === 'dribble_completed' && self::has($involved, 'winner')) self::add($m, 'dribbles');
                if ($type === 'foul') {
                    if (self::has($involved, 'offender','fouler')) self::add($m, 'fouls');
                    if (self::has($involved, 'victim','fouled')) self::add($m, 'fouls_suffered');
                }
                if ($type === 'offside' && self::has($involved, 'receiver')) self::add($m, 'offsides');
                if (!empty($f['defensive_clearance']) && self::has($involved, 'actor','defender')) self::add($m, 'clearances');
                if ($category === 'cards' && self::has($involved,'offender','actor')) {
                    $cardEvent = array_replace($e, array('team_id'=>$pid));
                    if (isset($cardEvent['flags']['decision_incident']['offender_team_id'])) $cardEvent['flags']['decision_incident']['offender_team_id'] = $pid;
                    if (isset($cardEvent['roles']['offender'])) $cardEvent['roles']['offender']['team_id'] = $pid;
                    $nativeCards[$pid][] = $cardEvent;
                }
                foreach (array_merge($f['physical_occupancy_snapshot']['players'] ?? array(), $f['physical_occupancy_snapshot']['goalkeepers'] ?? array()) as $position) {
                    if ((int) ($position['id'] ?? 0) !== $pid) continue;
                    $cell = self::cell($position['cell'] ?? null);
                    if ($cell) {
                        $p['cells'][$cell[0].':'.$cell[1]] = ($p['cells'][$cell[0].':'.$cell[1]] ?? 0) + 1;
                        $p['heat_samples'][] = array('id'=>$eventId, 'cell'=>$cell, 'minute'=>$when, 'period'=>$period);
                    }
                    break;
                }
                if ($category !== '' || $report) {
                    $p['actions'][$eventId] = self::action($match, $when, $eventId, $report, $category, $type, $outcome);
                    $p['actions'][$eventId]['clock'] = $report['mc_clock']['label'] ?? $clockLabel;
                }
                unset($p, $m);
            }
        }

        // Historical reports can identify a player even when their match predates the cell model.
        foreach ($reports as $report) {
            $pid = (int) ($report['mc_player_id'] ?? 0);
            $eid = (int) ($report['mc_event_id'] ?? 0);
            $reportId = (int) ($report['report_id'] ?? 0);
            $actionKey = $eid ?: -$reportId;
            if (!isset($recognized[$pid]) || (!$reportId && !$eid) || isset($data[$pid]['actions'][$actionKey])) continue;
            if (!empty($report['mc_is_goal']) && ($report['mc_kind'] ?? '') !== 'shootout' && !$nativeMatch) self::add($data[$pid]['metrics'], 'goals');
            $kind = $report['mc_kind'] ?? '';
            $category = array('goal'=>'offense','chance'=>'offense','card'=>'cards','sub'=>'substitutions','duel'=>'duels','pass'=>'passes','standard'=>'setpiece','shootout'=>'shootout')[$kind] ?? 'other';
            $data[$pid]['actions'][$actionKey] = self::action($match, (int) ($report['minute'] ?? 0), $eid, $report, $category, $kind, '', $kind === 'shootout' || ($report['mc_clock']['period'] ?? '') === 'shootout', (int) ($report['mc_shootout_attempt'] ?? 0));
        }
        foreach ($keyPassSources as $eventId => $unused) {
            if (isset($completedPassers[$eventId])) self::add($data[$completedPassers[$eventId]]['metrics'], 'key_passes');
        }
        foreach ($data as $pid => &$player) {
            if (!empty($nativeCards[$pid])) {
                $cards = MatchEventMetrics::cardCounts($nativeCards[$pid])[$pid] ?? array();
                $player['metrics']['yellow'] = $cards['yellow_cards'] ?? 0;
                $player['metrics']['red'] = $cards['red_cards'] ?? 0;
            }
            if (!empty($player['actions'])) {
                uasort($player['actions'], function ($a, $b) { return array($a['minute'],$a['order']) <=> array($b['minute'],$b['order']); });
                $player['actions'] = array_values($player['actions']);
            }
            if (!empty($player['passes'])) {
                foreach ($player['passes'] as &$pass) {
                    $pass['key'] = isset($keyPassSources[$pass['id']]);
                }
                unset($pass);
            }
        }
        unset($player);
        return $data;
    }

    private static function category($type, $shot, $pass): string {
        if (in_array($type, array('yellow_card','red_card','second_yellow_card','var_review'), true)) return 'cards';
        if (in_array($type, array('corner','free_kick','indirect_free_kick','throw_in','penalty','goal_kick'), true)) return 'setpiece';
        if ($shot || in_array($type, array('dribble_completed','ball_carry'), true)) return 'offense';
        if ($pass) return 'passes';
        if ($type === 'substitution') return 'substitutions';
        if (in_array($type, array('duel_ball_won','sprint_duel'), true)) return 'duels';
        if (in_array($type, array('defensive_action','second_ball','goalkeeper_sweep','goalkeeper_control','foul'), true)) return 'defense';
        return '';
    }

    private static function action(array $match, int $when, int $eventId, array $report, $category, $type, $outcome, bool $shootout = false, int $attempt = 0): array {
        $labels = array('goal'=>'Tor','shot'=>'Abschluss','pass_completed'=>'Pass angekommen','long_pass_completed'=>'Langer Pass angekommen',
            'pass_intercepted'=>'Pass abgefangen','pass_out'=>'Pass ins Aus','pass_failed'=>'Fehlpass','duel_ball_won'=>'Zweikampf',
            'dribble_completed'=>'Erfolgreiches Dribbling','ball_carry'=>'Ballführung','sprint_duel'=>'Laufduell','goalkeeper_control'=>'Ballkontrolle des Torwarts',
            'second_ball'=>'Zweiter Ball','foul'=>'Foul','defensive_action'=>'Defensivaktion','free_kick'=>'Freistoß','corner'=>'Ecke',
            'penalty'=>'Elfmeter','throw_in'=>'Einwurf','yellow_card'=>'Gelbe Karte','red_card'=>'Rote Karte',
            'second_yellow_card'=>'Gelb-Rote Karte','offside'=>'Abseits','substitution'=>'Auswechslung','var_review'=>'VAR-Entscheidung');
        $id = $eventId ?: (int) ($report['report_id'] ?? 0);
        return array(
            'minute'=>$when,'order'=>$id,'shootout'=>$shootout,'type'=>$type,
            'clock'=>$shootout ? ('Elfm.'.($attempt > 0 ? ' '.$attempt : '')) : ($report['mc_clock']['label'] ?? LiveMatchPresentationService::minuteLabel($when, $match)),
            'category'=>$shootout ? 'shootout' : ($category ?: 'other'), 'title'=>($report['mc_stadium_title'] ?? '') ?: ($labels[$type] ?? 'Spielaktion'),
            'text'=>$report['mc_stadium_text'] ?? '', 'target'=>$report ? $id : 0,
            'important'=>$shootout || !empty($report['mc_stadium_highlight']) || in_array($type, array('goal','duel_ball_won','pass_intercepted','red_card'), true),
        );
    }

    private static function period(int $minute, array $match): string {
        $firstEnd = 45 + (int) ($match['match_first_half_stoppage_minutes'] ?? 0);
        $regularEnd = max(90 + (int) ($match['match_first_half_stoppage_minutes'] ?? 0), (int) ($match['match_regular_time_end_minute'] ?? 0));
        if ($minute <= $firstEnd) return 'first';
        return $minute <= $regularEnd ? 'second' : 'extra';
    }

    private static function cell($value): ?array {
        if (!is_array($value) || !isset($value[0], $value[1]) || !is_numeric($value[0]) || !is_numeric($value[1])) return null;
        $x = (int) $value[0];
        $y = (int) $value[1];
        return $x >= 0 && $x <= 12 && $y >= 0 && $y <= 4 ? array($x, $y) : null;
    }

    private static function routeEnd(array $route): ?array {
        foreach (array_reverse($route) as $cell) {
            $point = self::cell($cell);
            if ($point) return $point;
        }
        return null;
    }

    private static function has(array $roles, string ...$keys): bool {
        return (bool) array_intersect($roles, $keys);
    }

    private static function add(?array &$metrics, string $key): void {
        $metrics[$key] = ($metrics[$key] ?? 0) + 1;
    }
}
