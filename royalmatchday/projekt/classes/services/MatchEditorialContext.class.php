<?php
require_once __DIR__.'/MatchEventMetrics.class.php';
/** Bounded, replayable editorial facts. No random draws and no gameplay decisions. */
final class MatchEditorialContext {
    public static function emptyState() {
        return array('version'=>1,'last_event_id'=>0,'complete'=>true,'goals'=>array(),'score_keys'=>array(),
            'cards'=>array(),'substitutions'=>array(),'tactics'=>array(),'highlights'=>array(),'periods'=>array(),'half_time_minute'=>null);
    }
    private static function metric() {
        return array('shots'=>0,'shots_on_target'=>0,'saved'=>0,'blocked'=>0,'big_chances'=>0,'xg'=>0.0,'xg_samples'=>0,'passes'=>0,'shot_ids'=>array());
    }
    public static function ingest(SimulationMatch $match,array $e) {
        $state=&$match->matchEditorialState;
        if(!is_array($state) || !isset($state['version']))$state=self::emptyState();
        $id=(int)$e['event_id'];if($id<=$state['last_event_id'])return;
        if($id!==$state['last_event_id']+1)$state['complete']=false;
        $state['last_event_id']=$id;
        $type=$e['event_type'];$f=$e['flags']??array();$roles=$e['roles']??array();
        $minute=(int)$e['minute'];$team=(int)$e['team_id'];
        if($type==='match_boundary' && $e['outcome']==='half_time') {
            $state['half_time_minute']=$minute;
            $state['halftime_lineups']=$f['match_editorial_context']['lineups']??array();
        }
        $halfEnd=$state['half_time_minute']??(45+(int)$match->firstHalfStoppageMinutes);
        $period=$minute<=$halfEnd?'first':'second';
        if(!empty($match->extraTimeStarted) && $minute>(int)$match->regularTimeEndMinute)$period='extra';
        if(!isset($state['periods'][$period][$team]))$state['periods'][$period][$team]=self::metric();
        $metric=&$state['periods'][$period][$team];
        $metric=array_merge(self::metric(),$metric);
        $isShot=MatchEventMetrics::isAttempt($e);
        if($isShot) {
            $metric['shots']++;if(!empty($f['big_chance']))$metric['big_chances']++;
            if(in_array($e['outcome'],array('goal','saved','goal_line_clearance','goal_line_pending'),true))$metric['shots_on_target']++;
            if($e['outcome']==='saved')$metric['saved']++;
            if($e['outcome']==='blocked')$metric['blocked']++;
            if(isset($f['xg']) && is_numeric($f['xg']) && $f['xg']>=0 && $f['xg']<=1){$metric['xg']+=(float)$f['xg'];$metric['xg_samples']++;}
            $metric['shot_ids']=array_slice(array_merge($metric['shot_ids'],array($id)),-16);
            if($type!=='goal' && (!empty($f['big_chance']) || in_array($e['outcome'],array('saved','post_on_target','post_off_target','goal_line_clearance','goal_line_pending'),true))) {
                $state['highlights'][]=array('event_id'=>$id,'minute'=>$minute,'period'=>$period,'team_id'=>$team,
                    'shooter'=>$roles['shooter']['name']??null,'goalkeeper'=>$roles['goalkeeper']['name']??null,
                    'defender'=>$roles['defender']['name']??null,'outcome'=>$e['outcome'],'frame_part'=>$f['frame_part']??null,
                    'finish_type'=>$f['finish_type']??null,'chance_quality'=>$f['chance_quality']??null);
                $state['highlights']=array_slice($state['highlights'],-24);
            }
        }
        if($type==='goal_line_review' && in_array($e['outcome'],array('goal','no_goal'),true)) {
            foreach($state['highlights'] as &$highlight)if((int)$highlight['event_id']===(int)($f['shot_event_id']??0)) {
                $highlight['outcome']=$e['outcome']==='no_goal'?'goal_line_clearance':'goal_confirmed';
                $highlight['decision_event_id']=$id;
            }unset($highlight);
        }
        if(in_array($type,array('pass_completed','long_pass_completed'),true) || !empty($f['v21_completed_circulation']))$metric['passes']++;
        $isGoal=($type==='goal' || (in_array($type,array('penalty','free_kick'),true) && $e['outcome']==='goal')) && empty($f['penalty_shootout']);
        if($isGoal) {
            $score=$e['match_snapshot']['score']??null;
            $key=$score?((int)$score['home'].':'.(int)$score['away']):('event:'.$id);
            if(!isset($state['score_keys'][$key])) {
                $state['score_keys'][$key]=true;
                $scorer=$roles['scorer']??$roles['shooter']??array();$assister=null;
                // A named assist must be supported by a connected completed pass.
                $scene=array('event_id'=>$id);
                $creation=array();$connected=TickerV21SceneComposer::chain($scene,array_merge((array)$match->standardEventHistory,array($e)));
                foreach($connected as $prior) {
                    if((int)$prior['event_id']!==$id && in_array($prior['event_type'],array('pass_completed','long_pass_completed','pass_intercepted','duel_ball_won','dribble_completed','corner'),true))
                        $creation[]=array('event_id'=>$prior['event_id'],'type'=>$prior['event_type'],'outcome'=>$prior['outcome'],
                            'passer'=>$prior['roles']['passer']['name']??null,'receiver'=>$prior['roles']['receiver']['name']??null,
                            'winner'=>$prior['roles']['winner']['name']??$prior['roles']['interceptor']['name']??null,
                            'opponent'=>$prior['roles']['loser']['name']??null,'assist_type'=>$prior['flags']['assist_type']??null);
                    if((in_array($prior['event_type'],array('pass_completed','long_pass_completed'),true)
                        || ($prior['event_type']==='corner' && $prior['outcome']==='goal_delivery') || ($prior['event_type']==='free_kick' && $prior['outcome']==='short_pass'))
                        && (int)($prior['roles']['receiver']['id']??0)===(int)($scorer['id']??-1))
                        $assister=array('id'=>(int)$prior['event_id'],'name'=>$prior['roles']['passer']['name']??'','type'=>$prior['flags']['assist_type']??null);
                }
                // A pass preceding the FOUL is not an assist for the later penalty.
                if($type==='penalty')$assister=null;
                $state['goals'][]=array('event_id'=>$id,'minute'=>$minute,'team_id'=>$team,'period'=>$period,
                    'scorer'=>$scorer['name']??null,'scorer_id'=>$scorer['id']??null,'score'=>$score,'assist'=>$assister,
                    'own_goal'=>($f['finish_type']??$f['goal_flavor']??'')==='own_goal','penalty'=>$type==='penalty',
                    'finish_type'=>$f['finish_type']??null,'distance'=>$f['shot_distance_m']??null,'creation'=>array_slice($creation,-8));
                $state['goals']=array_slice($state['goals'],-24);
            }
        }
        if(in_array($type,array('yellow_card','red_card','second_yellow_card'),true) && empty($e['flags']['provisional_card'])) {
            $counts=$e['match_snapshot']['active_player_counts']??array();
            if(!empty($f['card_removal_after_event']) && isset($counts[$team]))$counts[$team]--;
            $state['cards'][]=array('event_id'=>$id,'minute'=>$minute,'period'=>$period,'team_id'=>$team,'type'=>$type,'name'=>$roles['actor']['name']??null,
                'active_counts_after'=>$counts);
            $state['cards']=array_slice($state['cards'],-32);
        }
        if($type==='substitution' && $e['outcome']==='completed') {
            $state['substitutions'][]=array('event_id'=>$id,'minute'=>$minute,'team_id'=>$team,
                'in'=>$roles['sub_in']['name']??null,'out'=>$roles['sub_out']['name']??null,
                'in_id'=>$roles['sub_in']['id']??null,'out_id'=>$roles['sub_out']['id']??null,'reason'=>$f['substitution_reason']??null);
            $state['substitutions']=array_slice($state['substitutions'],-20);
        }
        if($type==='tactical_change' && !empty($f['tactical_change']['changed_fields'])) {
            $state['tactics'][]=array('event_id'=>$id,'minute'=>$minute,'team_id'=>$team,'change'=>$f['tactical_change']);
            $state['tactics']=array_slice($state['tactics'],-12);
        }
    }
    public static function restore(SimulationMatch $match,array $events) {
        $match->matchEditorialState=self::emptyState();$after=0;
        foreach($events as $e)if(isset($e['editorial_checkpoint']['version'])) {
            $match->matchEditorialState=$e['editorial_checkpoint'];$after=(int)$e['event_id'];
        }
        foreach($events as $e)if((int)$e['event_id']>$after)self::ingest($match,$e);
    }
    public static function build(SimulationMatch $match,$stage) {
        if(!is_array($match->matchEditorialState))self::restore($match,(array)$match->standardEventHistory);
        $s=$match->matchEditorialState;$home=(int)$match->homeTeam->id;$away=(int)$match->guestTeam->id;
        $c=array('version'=>1,'match_id'=>(int)$match->id,'stage'=>$stage,'minute'=>(int)$match->minute,
            'home'=>array('id'=>$home,'name'=>$match->homeTeam->name,'formation'=>(string)$match->homeTeam->setup),
            'away'=>array('id'=>$away,'name'=>$match->guestTeam->name,'formation'=>(string)$match->guestTeam->setup),
            'score'=>array('home'=>(int)$match->homeTeam->getGoals(),'away'=>(int)$match->guestTeam->getGoals()),
            'decision'=>array('type'=>(string)$match->decisionType,'shootout_home'=>(int)$match->shootoutHomeGoals,'shootout_away'=>(int)$match->shootoutGuestGoals),
            'clock'=>array('first_added'=>(int)$match->firstHalfStoppageMinutes,'regular_end'=>max(90+(int)$match->firstHalfStoppageMinutes,(int)$match->regularTimeEndMinute),'extra_first_added'=>(int)$match->extraFirstHalfStoppageMinutes),
            'competition'=>array('type'=>(string)$match->type,'cup'=>(string)$match->cupName,'round'=>(string)$match->cupRoundName,'matchday'=>(int)$match->matchday),
            'weather'=>array('type'=>(string)$match->weatherType,'temperature'=>$match->weatherTempC),
            'referee'=>is_array($match->refereeProfile)?($match->refereeProfile['name']??null):null,
            'confirmed_facts'=>$match->editorialMatchFacts,'kickoff'=>$match->v21PrematchDecision,
            'facts'=>$s,'quality'=>array('complete_event_coverage'=>$s['complete'],'goal_score_consistent'=>false,
                'possession_duration_available'=>false,'individual_spatial_positions_available'=>!empty($match->spatialState),
                'measured_tracking_coordinates_available'=>false));
        $c['lineups']=array();foreach(array('home'=>$match->homeTeam,'away'=>$match->guestTeam) as $side=>$team) {
            $preset=TacticalSystemService::presetIdFromSetupString((string)$team->setup);
            if($preset!=='')$c[$side]['formation']=TacticalSystemService::getPresetLabel($preset);
            $players=array();foreach((array)$team->positionsAndPlayers as $line)foreach((array)$line as $p)if($p instanceof SimulationPlayer)
                $players[(int)$p->id]=array('id'=>(int)$p->id,'name'=>MatchPlayerName::clean($p->name),'position'=>$p->mainPosition);
            ksort($players,SORT_NUMERIC);$c['lineups'][$side]=$players;
        }
        $goals=array($home=>0,$away=>0);foreach($s['goals'] as $g)if(isset($goals[$g['team_id']]))$goals[$g['team_id']]++;
        $c['quality']['goal_score_consistent']=$goals[$home]===$c['score']['home'] && $goals[$away]===$c['score']['away'];
        return $c;
    }
    public static function metrics(array $c,$period=null) {
        $out=array($c['home']['id']=>self::metric(),$c['away']['id']=>self::metric());
        foreach($c['facts']['periods'] as $name=>$teams)if($period===null || $period===$name)foreach($teams as $id=>$m) {
            if(!isset($out[$id]))continue;
            foreach(array('shots','shots_on_target','saved','blocked','big_chances','xg','xg_samples','passes') as $key)$out[$id][$key]+=$m[$key]??0;
            $out[$id]['shot_ids']=array_merge($out[$id]['shot_ids'],$m['shot_ids']);
        }
        return $out;
    }
    public static function hydrate(SimulationMatch $match,array $row) {
        foreach(array('match_stadium_name'=>'stadium','match_stadium_city'=>'city','home_manager_name'=>'home_manager',
            'guest_manager_name'=>'away_manager','league_name'=>'league') as $column=>$key)
            if(isset($row[$column]) && is_scalar($row[$column]) && trim((string)$row[$column])!=='')
                $match->editorialMatchFacts[$key]=(string)$row[$column];
    }

    /** Loads head-to-head match history between home and guest from the spiel table. */
    public static function hydrateHeadToHead(SimulationMatch $match, DbConnection $db) {
        $home = (int) $match->homeTeam->id;
        $away = (int) $match->guestTeam->id;
        $matchId = (int) $match->id;
        if ($home < 1 || $away < 1) return;
        try {
            $sql = 'SELECT id, home_verein, gast_verein, home_tore, gast_tore, datum, spieltyp FROM spiel '
                . "WHERE berechnet='1' AND id!=" . $matchId
                . ' AND ((home_verein=' . $home . ' AND gast_verein=' . $away . ') OR (home_verein=' . $away . ' AND gast_verein=' . $home . ')) '
                . 'ORDER BY datum DESC, id DESC LIMIT 50';
            $res = @$db->connection->query($sql);
            if (!$res) return;
            $h2h = array('total' => 0, 'home_wins' => 0, 'draws' => 0, 'away_wins' => 0, 'last' => null);
            while ($r = $res->fetch_assoc()) {
                $h2h['total']++;
                $hg = (int) ($r['home_tore'] ?? 0);
                $ag = (int) ($r['gast_tore'] ?? 0);
                $rowHome = (int) ($r['home_verein'] ?? 0);
                if ($hg === $ag) {
                    $h2h['draws']++;
                } elseif (($rowHome === $home && $hg > $ag) || ($rowHome === $away && $ag > $hg)) {
                    $h2h['home_wins']++;
                } else {
                    $h2h['away_wins']++;
                }
                if ($h2h['last'] === null) {
                    $ts = (int) ($r['datum'] ?? 0);
                    $h2h['last'] = array(
                        'date' => $ts > 0 ? date('d.m.Y', $ts) : '',
                        'score' => $hg . ':' . $ag,
                        'home_team_id' => $rowHome,
                        'type' => (string) ($r['spieltyp'] ?? ''),
                    );
                }
            }
            $res->free();
            $match->editorialMatchFacts['h2h'] = $h2h;

            // Load per-team form, clean-sheet streaks, last competitive match, top stars & youngster/tactic rotation
            $storylines = array();
            foreach (array('home' => $match->homeTeam, 'away' => $match->guestTeam) as $side => $teamObj) {
                $tid = (int) $teamObj->id;
                $info = array(
                    'games' => 0, 'wins' => 0, 'draws' => 0, 'losses' => 0, 'gf' => 0, 'ga' => 0,
                    'clean_sheet_streak' => 0, 'last_competitive' => null,
                    'top_scorer' => null, 'top_assister' => null, 'top_rated' => null,
                    'tactic_changed' => false, 'prev_setup' => '', 'youngsters' => array(),
                );
                $qForm = @$db->connection->query('SELECT home_verein, gast_verein, home_tore, gast_tore, spieltyp, home_setup, gast_setup FROM spiel WHERE berechnet=\'1\' AND id!=' . $matchId . ' AND (home_verein=' . $tid . ' OR gast_verein=' . $tid . ') ORDER BY datum DESC, id DESC LIMIT 10');
                if ($qForm) {
                    $streakBroken = false;
                    $idx = 0;
                    while ($fr = $qForm->fetch_assoc()) {
                        $isH = ((int) ($fr['home_verein'] ?? 0) === $tid);
                        $gf = (int) ($isH ? ($fr['home_tore'] ?? 0) : ($fr['gast_tore'] ?? 0));
                        $ga = (int) ($isH ? ($fr['gast_tore'] ?? 0) : ($fr['home_tore'] ?? 0));
                        if ($idx === 0) {
                            $prevSetup = trim((string) ($isH ? ($fr['home_setup'] ?? '') : ($fr['gast_setup'] ?? '')));
                            if ($prevSetup !== '' && trim((string) $teamObj->setup) !== '' && $prevSetup !== trim((string) $teamObj->setup)) {
                                $info['tactic_changed'] = true;
                                $info['prev_setup'] = $prevSetup;
                            }
                        }
                        if ($idx < 5) {
                            $info['games']++;
                            $info['gf'] += $gf;
                            $info['ga'] += $ga;
                            if ($gf > $ga) $info['wins']++;
                            elseif ($gf === $ga) $info['draws']++;
                            else $info['losses']++;
                        }
                        if (!$streakBroken) {
                            if ($ga === 0) $info['clean_sheet_streak']++;
                            else $streakBroken = true;
                        }
                        $idx++;
                    }
                    $qForm->free();
                }
                $qComp = @$db->connection->query('SELECT s.home_verein, s.gast_verein, s.home_tore, s.gast_tore, s.spieltyp, ch.name AS hname, cg.name AS gname FROM spiel s LEFT JOIN verein ch ON ch.id=s.home_verein LEFT JOIN verein cg ON cg.id=s.gast_verein WHERE s.berechnet=\'1\' AND s.id!=' . $matchId . " AND s.spieltyp!='Freundschaft' AND (s.home_verein=" . $tid . ' OR s.gast_verein=' . $tid . ') ORDER BY s.datum DESC, s.id DESC LIMIT 1');
                if ($qComp) {
                    if ($cr = $qComp->fetch_assoc()) {
                        $isH = ((int) ($cr['home_verein'] ?? 0) === $tid);
                        $gf = (int) ($isH ? ($cr['home_tore'] ?? 0) : ($cr['gast_tore'] ?? 0));
                        $ga = (int) ($isH ? ($cr['gast_tore'] ?? 0) : ($cr['home_tore'] ?? 0));
                        $opp = (string) ($isH ? ($cr['gname'] ?? '') : ($cr['hname'] ?? ''));
                        $info['last_competitive'] = array('score' => $gf . ':' . $ga, 'opponent' => $opp, 'type' => (string) ($cr['spieltyp'] ?? ''));
                    }
                    $qComp->free();
                }
                $qStars = @$db->connection->query('SELECT P.id, P.vorname, P.nachname, P.kunstname, SUM(M.tore) AS g, SUM(M.assists) AS a, AVG(CASE WHEN M.note > 0 THEN M.note ELSE NULL END) AS avg_note, COUNT(*) AS apps FROM spiel_berechnung M INNER JOIN spieler P ON P.id=M.spieler_id WHERE M.team_id=' . $tid . ' AND M.spiel_id!=' . $matchId . ' GROUP BY P.id HAVING apps >= 1');
                if ($qStars) {
                    $bestG = 0; $bestA = 0; $bestN = 99.0;
                    while ($sr = $qStars->fetch_assoc()) {
                        $pname = trim((string) ($sr['kunstname'] ?? ''));
                        if ($pname === '') $pname = trim((string) ($sr['vorname'] ?? '') . ' ' . (string) ($sr['nachname'] ?? ''));
                        $g = (int) ($sr['g'] ?? 0);
                        $a = (int) ($sr['a'] ?? 0);
                        $n = (float) ($sr['avg_note'] ?? 0);
                        $apps = (int) ($sr['apps'] ?? 0);
                        if ($g > $bestG && $pname !== '') { $bestG = $g; $info['top_scorer'] = array('name' => $pname, 'goals' => $g); }
                        if ($a > $bestA && $pname !== '') { $bestA = $a; $info['top_assister'] = array('name' => $pname, 'assists' => $a); }
                        if ($apps >= 2 && $n > 0.5 && $n < 2.98 && $n < $bestN && $pname !== '') { $bestN = $n; $info['top_rated'] = array('name' => $pname, 'note' => round($n, 2)); }
                    }
                    $qStars->free();
                }
                foreach ((array) $teamObj->positionsAndPlayers as $line) {
                    foreach ((array) $line as $sp) {
                        if ($sp instanceof SimulationPlayer && (int) $sp->age > 0 && (int) $sp->age <= 20) {
                            $info['youngsters'][] = array('id' => (int) $sp->id, 'name' => MatchPlayerName::clean($sp->name), 'age' => (int) $sp->age);
                        }
                    }
                }
                $storylines[$side] = $info;
            }
            $match->editorialMatchFacts['storylines'] = $storylines;
        } catch (\Throwable $e) {
        }
    }
}
