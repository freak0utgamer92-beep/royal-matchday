<?php
/** Candidate strategy: all open-play actors are selected from a persistent discrete pitch.
 * It intentionally does not promise legacy result parity. No publication is gameplay input.
 */
class DiscreteSpatialMatchStrategy implements ISimulationStrategy {
    private $db;
    private $observers=array();
    private $controlledDraws=array();
    private $fixtureMode=false;
    private $controlledChallengeStyle=null;
    private $matchCoach;
    public function __construct(WebSoccer $websoccer){
        // Der isolierte Zufallszustand je Partie wird vom Simulator über
        // SimulationHelper::withMatchRandom() bereitgestellt, sobald PHP 8.2
        // verfügbar ist. Er ist kein eigenständiger Schalter: eine räumliche
        // Partie darf nicht daran scheitern, dass eine Einstellung fehlt.
        if(!class_exists('Random\\Engine\\Mt19937'))
            throw new RuntimeException('Spatial strategy requires PHP 8.2+ with Random\\Engine\\Mt19937');
        // Reuse existing coaching decisions, without legacy action/stat observers.
        $this->matchCoach=new DefaultSimulationStrategy($websoccer);
    }
    public function attachObserver(ISimulationObserver $observer){$this->observers[]=$observer;}
    public function bindDatabase(DbConnection $db){$this->db=$db;}
    public function actionsPerMinute(SimulationMatch $m){
        $holder=$m->getPlayerWithBall();
        $team=$holder?TacticsV2Service::team($holder->team):null;
        if(!$team)return SpatialModelProfile::ACTIONS_PER_MINUTE;
        $tempo=$team['tempo'];
        if($holder->position===PLAYER_POSITION_GOALY) {
            $speed=TacticsV2Service::player($holder)['instructions']['keeper_speed']??'normal';
            if($speed!=='normal')$tempo=$speed==='quick'?'high':'calm';
        }
        return array('calm'=>6,'normal'=>7,'high'=>8)[$tempo];
    }
    public function simulateAmbientMinute(SimulationMatch $m) {
        if(!$this->db || $m->editorialOutputPolicy==='disabled' || ($m->laboratoryCoverage && !$m->laboratoryCoverage->enabled()))return;
        if($m->laboratoryCoverage)TickerV2MatchPhaseTracker::tick($this->db,$m);
        $teams=($m->minute%2===0)?array($m->homeTeam,$m->guestTeam):array($m->guestTeam,$m->homeTeam);
        foreach($teams as $team) {
            $observation=TacticalObservationService::maybeObserve($m,$team,$this->other($m,$team));
            if(!$observation)continue;
            try {
                TickerV2Output::emit($this->db,$m);
            } finally {
                TacticalObservationService::restoreAfterObservation($m,$observation);
            }
        }
    }
    public function applyAiMatchCoachMinute(SimulationMatch $m,SimulationTeam $team,SimulationTeam $opponent) {
        if(TacticsV2Service::document($team) || $team->tacticsV2Changed) {
            if($team->tacticsV2Changed) {
                $source=$m->spatialState['last_event_id']??null;
                $change=$team->tacticsV2Change;
                $change['team_id']=$team->id;$change['minute']=$m->minute;
                $team->tacticsV2Changed=false;$team->tacticsV2Change=null;
                $this->event($m,'tactical_change',$team,array(),'settings_changed',array('tactics_v2_source'=>$team->tacticsV2Source,'tactical_change'=>$change));
                $m->spatialState['last_event_id']=$source;
                return true;
            }
            return false;
        }
        $changed=$this->matchCoach->applyAiMatchCoachMinute($m,$team,$opponent);
        $decision=$m->tickerV2TacticalChange??array();
        if($changed && ($decision['team_id']??0)===$team->id && ($decision['minute']??0)===$m->minute && !empty($decision['changed_fields'])) {
            DiscretePitchState::initialize($m);$source=$m->spatialState['last_event_id'];
            $this->event($m,'tactical_change',$team,array(),'settings_changed',array('tactical_change'=>$decision));
            // A coach decision is not a new ball-possession action.
            $m->spatialState['last_event_id']=$source;
        }
        return $changed;
    }
    /** Terminal simulation state; competition adjudication must remain separate. */
    public function enforceMinimumPlayers(SimulationMatch $m) {
        if(!empty($m->spatialState['abandonment']))return true;
        if($m->isPenaltyShootout)return false; // Law 10: seven-player minimum does not apply to kicks.
        foreach(array($m->homeTeam,$m->guestTeam) as $team) {
            $count=count($this->all($m,$team));if($count>=7)continue;
            $m->spatialState['abandonment']=array('reason'=>'fewer_than_seven_players','team_id'=>$team->id,'team_name'=>$team->name,
                'available_players'=>$count,'minute'=>$m->minute,'cause_event_id'=>$m->spatialState['last_event_id'],
                'score_at_abandonment'=>array($m->homeTeam->getGoals(),$m->guestTeam->getGoals()),
                'competition_adjudication'=>'pending','ruleset'=>SpatialRuleDecision::RULESET);
            $m->decisionType='abandoned';$m->isCompleted=true;
            $m->setPlayerWithBall(null,'match_abandoned');
            $this->event($m,'match_boundary',$team,array(),'abandoned',array('abandonment'=>$m->spatialState['abandonment']));
            return true;
        }
        return false;
    }
    public function onPhysicalPeriodBoundary(SimulationMatch $m,$stage) {
        if(in_array($stage,array('second_half','extra_time','extra_time_half'),true)) {
            DiscretePitchState::initialize($m);
            if($stage==='extra_time' && empty($m->spatialState['extra_time_toss'])) {
                $winner=$this->roll(2)===1?$m->homeTeam:$m->guestTeam;$choice=$this->roll(2)===1?'kickoff':'direction';
                $first=$choice==='kickoff'?$winner:$this->other($m,$winner);$directionChooser=$choice==='direction'?$winner:$this->other($m,$winner);
                $m->spatialState['extra_time_toss']=array('winner_team_id'=>$winner->id,'winner_name'=>$winner->name,'choice'=>$choice,
                    'first_kickoff_team_id'=>$first->id,'first_kickoff_name'=>$first->name,'second_kickoff_team_id'=>$this->other($m,$first)->id,
                    'home_direction_sign'=>$directionChooser->id===$m->homeTeam->id?1:-1);
                $this->event($m,'match_boundary',$winner,array(),'extra_time_toss',array('extra_time_toss'=>$m->spatialState['extra_time_toss']));
            }
            $team=$stage==='second_half'
                ?((int)$m->v21PrematchDecision['second_half_kickoff_team_id']===(int)$m->homeTeam->id?$m->homeTeam:$m->guestTeam)
                :((int)$m->spatialState['extra_time_toss'][$stage==='extra_time'?'first_kickoff_team_id':'second_kickoff_team_id']===(int)$m->homeTeam->id?$m->homeTeam:$m->guestTeam);
            DiscretePitchState::initialize($m);$p=$this->nearest($m,$team,array(6,2));
            DiscretePitchState::restart($m,$p,array(6,2),$stage.'_kickoff');
            $this->medicalReturns($m,true);
            if($stage==='second_half')$m->spatialState['second_kickoff']=true;
        }
    }
    public function setControlledDraws(array $draws) {
        if(!defined('BLUEPRINT_SCENARIO_FIXTURES_ONLY'))throw new LogicException('Controlled draws are test-only');
        $this->controlledDraws=$draws;$this->fixtureMode=true;
    }
    public function setControlledChallengeStyle($style) {
        if(!defined('BLUEPRINT_SCENARIO_FIXTURES_ONLY') || !in_array($style,array('standing','sliding'),true))throw new LogicException('Controlled challenge style is test-only');
        $this->controlledChallengeStyle=$style;$this->fixtureMode=true;
    }
    private function lateralChoice(int $lane,int $left,int $right): int {
        return ($lane===2?$this->roll(2)===1:$lane<2)?$left:$right;
    }

    private function roll($max=10000){
        if($this->controlledDraws){$draw=array_shift($this->controlledDraws);if($draw<1 || $draw>$max)throw new LogicException('Controlled draw outside bound');return $draw;}
        return SimulationHelper::getMagicNumber(1,$max);
    }
    private function all(SimulationMatch $m,$team=null,$outfield=false) {
        return array_values(array_filter(DiscretePitchState::players($m),function($p)use($team,$outfield){
            return (!$team || $p->team->id===$team->id) && (!$outfield || $p->position!==PLAYER_POSITION_GOALY);
        }));
    }
    private function other(SimulationMatch $m,SimulationTeam $team){return $team->id===$m->homeTeam->id?$m->guestTeam:$m->homeTeam;}
    private function keeper(SimulationMatch $m,SimulationTeam $t) {
        foreach($this->all($m,$t) as $p)if($p->position===PLAYER_POSITION_GOALY)return $p;
        throw new LogicException('No active goalkeeper in spatial match');
    }
    private function ensureGoalkeeper(SimulationMatch $m,SimulationTeam $team,$cause,$reason) {
        foreach($this->all($m,$team) as $p)if($p->position===PLAYER_POSITION_GOALY)return;
        $candidates=$this->all($m,$team,true);
        usort($candidates,function($a,$b){return $a->strengthTech<=>$b->strengthTech?:$a->id<=>$b->id;});
        if(!$candidates)throw new LogicException('No eligible player for emergency goalkeeper');
        $chosen=$candidates[0];$oldPosition=$chosen->mainPosition;
        foreach($team->positionsAndPlayers as &$line)$line=array_values(array_filter($line,function($p)use($chosen){return $p->id!==$chosen->id;}));unset($line);
        $chosen->position=PLAYER_POSITION_GOALY;$chosen->mainPosition='T';
        $oldStrength=$chosen->strength;$chosen->strength=max(10,(int)round($oldStrength*0.65));
        $team->positionsAndPlayers[PLAYER_POSITION_GOALY][]=$chosen;
        $holder=$m->getPlayerWithBall();
        DiscretePitchState::move($m,$chosen,DiscretePitchState::canonical($m,$team->id,array(0,2)),'dead_ball_reposition:emergency_goalkeeper',12);
        if($holder && $holder->id===$chosen->id)$m->spatialState['ball']=$m->spatialState['players'][$chosen->id];
        $this->event($m,'position_change',$team,array('actor'=>$chosen),'emergency_goalkeeper',array('v21_cause_event_id'=>$cause,
            'position_before'=>$oldPosition,'position_after'=>'T','reason'=>$reason,'emergency_keeper_strength'=>array('before'=>$oldStrength,'after'=>$chosen->strength,'factor'=>0.65)));
    }
    private function pick(array $players) {return $players?$players[$this->roll(count($players))-1]:null;}
    private function nearest(SimulationMatch $m,SimulationTeam $team,array $cell,$radius=99,$outfield=true) {
        $list=$this->all($m,$team,$outfield);usort($list,function($a,$b)use($m,$cell){
            return DiscretePitchState::distance($m->spatialState['players'][$a->id],$cell)<=>DiscretePitchState::distance($m->spatialState['players'][$b->id],$cell)
                ?:($a->id<=>$b->id);
        });
        if(!$list)return null;$minimum=DiscretePitchState::distance($m->spatialState['players'][$list[0]->id],$cell);
        if($minimum>$radius)return null;
        // Coarse-cell ties do not imply that the lowest database ID wins every
        // challenge. Rotate tied reachable participants by physical simulation tick.
        $tied=array_values(array_filter($list,function($p)use($m,$cell,$minimum){return DiscretePitchState::distance($m->spatialState['players'][$p->id],$cell)===$minimum;}));
        return $tied[$m->spatialState['tick']%count($tied)];
    }
    private function syncZone(SimulationMatch $m,SimulationTeam $t){$m->zone=DiscretePitchState::zone($m,$t->id,$m->spatialState['ball']);}
    private function event(SimulationMatch $m,$type,SimulationTeam $team,array $roles,$outcome,array $flags=array(),$publish=true) {
        SpatialPlayerStatistics::apply($m,$type,$roles,$outcome,$flags);
        $this->syncZone($m,$team);$id=(int)$m->standardEventSequence+1;
        $state=&$m->spatialState;$holder=$m->getPlayerWithBall();
        $wonBy=$type==='pass_intercepted'?($roles['interceptor']??null):
            ($type==='duel_ball_won'?($roles['winner']??null):
            ($type==='sprint_duel' && !empty($flags['recovery'])?($roles['winner']??null):null));
        if($wonBy && $wonBy->position!==PLAYER_POSITION_GOALY) {
            $progress=DiscretePitchState::relative($m,$wonBy->team->id,$state['ball'])[0];
            $state['transition']=array('team_id'=>$wonBy->team->id,'ball_win_event_id'=>$id,
                'start_tick'=>$state['tick'],'start_progress'=>$progress,'event_ids'=>array());
        }
        $transition=$state['transition']??null;
        if($transition) {
            $continuing=($holder && $holder->team->id===$transition['team_id']) ||
                (in_array($type,array('shot','goal'),true) && $team->id===$transition['team_id']);
            if(!$continuing || $state['tick']-$transition['start_tick']>5 ||
                in_array($type,array('corner','free_kick','indirect_free_kick','throw_in','match_boundary','goal_kick','foul'),true)) {
                unset($state['transition']);
            } else {
                $state['transition']['event_ids'][]=$id;
                $gain=DiscretePitchState::relative($m,$transition['team_id'],$state['ball'])[0]-$transition['start_progress'];
                if($gain>=2 && $team->id===$transition['team_id']) {
                    $flags['counterattack']=true;$flags['transition_ball_win_event_id']=$transition['ball_win_event_id'];
                    $flags['transition_resolution']=array_merge($state['transition'],array('progress_cells'=>$gain,'end_tick'=>$state['tick'],
                        'classification'=>'ball_win_and_two_cells_progress_within_five_ticks'));
                }
            }
        }
        $actor=$roles['passer']??$roles['shooter']??$roles['actor']??$roles['winner']??null;
        if($actor && TacticsV2Service::document($actor->team)) {
            $flags['tactics_v2']=array('recording_version'=>2,'team_id'=>(int)$actor->team->id,'team'=>TacticsV2Service::team($actor->team),'player'=>TacticsV2Service::player($actor),'source'=>$actor->team->tacticsV2Source);
        }
        $policy=$flags['contact_policy']??array();
        if(in_array($type,array('dribble_completed','duel_ball_won','defensive_action','foul'),true)
            && isset($policy['action_ordinal']) && $policy['action_ordinal']===$state['action_ordinal']) {
            $challenger=DiscretePitchState::players($m)[(int)($policy['challenger_id']??0)]??null;
            if($challenger && ($press=TacticsV2Service::team($challenger->team)))$flags['pressing_action']=array(
                'player_id'=>(int)$challenger->id,'team_id'=>(int)$challenger->team->id,'action_ordinal'=>$state['action_ordinal'],
                'intensity'=>$press['press_intensity'],'height'=>$press['press_height'],
                'won'=>$type==='duel_ball_won' && (int)($roles['winner']->id??0)===(int)$challenger->id,
                'definition'=>'executed_ball_challenge_under_v2_pressing');
        }
        $flags['physical_model']='discrete_pitch_v1';
        $flags['controlled_fixture']=$this->fixtureMode;
        $flags['physical_occupancy_snapshot']=DiscretePitchState::snapshot($m,$id,$team);
        if(!empty($flags['released_by_id']))foreach($flags['physical_occupancy_snapshot']['players'] as &$person)
            if($person['id']===$flags['released_by_id'])$person['participation']='ball_carrier';
        unset($person);
        $occupancy=$flags['physical_occupancy_snapshot'];$attackers=array();$defenders=array();
        foreach($occupancy['players'] as $person)if(DiscretePitchState::distance($person['cell'],$occupancy['ball_cell'])<=$occupancy['interaction_region']['radius_cells']) {
            $person['zone']=$occupancy['scene_zone'];
            if($person['team_id']===$team->id)$attackers[]=$person;else $defenders[]=$person;
        }
        if(!$m->isPenaltyShootout && $attackers && $defenders && (($m->getPlayerWithBall() && $m->getPlayerWithBall()->team->id===$team->id) || !empty($flags['released_by_id']))) {
            $flags['spatial_encounter']=array('evidence'=>'physical_positions','complete'=>true,'zone'=>$occupancy['scene_zone'],
                'event_id'=>$id,'units'=>'discrete_cells','tick'=>$occupancy['tick'],'attackers'=>$attackers,'defenders'=>$defenders,
                'interaction_region'=>$occupancy['interaction_region']);
            $flags['numerical_attackers']=count($attackers);$flags['numerical_defenders']=count($defenders);
        }
        $flags['physical_action_ordinal']=$m->spatialState['action_ordinal'];
        $flags['ball_cell']=$m->spatialState['ball'];$flags['zone_reference_team_id']=(int)$team->id;
        $flags['physical_ball_zone']=(string)$m->zone;
        $flags['v21_cause_event_id']=$flags['v21_cause_event_id']??$m->spatialState['last_event_id'];
        $e=StandardMatchEventService::recordSpecialEvent($m,$type,$team,$roles,$outcome,$flags);
        $m->spatialState['last_event_id']=(int)$e['event_id'];
        $metrics=&$m->spatialState['metrics'];$metrics[$type]=($metrics[$type]??0)+1;
        if($publish && $this->db)TickerV2Output::emit($this->db,$m);
        return $e;
    }
    private function restart(SimulationMatch $m,SimulationTeam $team,$kind,array $cell,$cause=0) {
        if($this->enforceMinimumPlayers($m))return;
        $p=$kind==='goal_kick'?$this->keeper($m,$team):$this->nearest($m,$team,DiscretePitchState::canonical($m,$team->id,$cell));
        if(!$p)return;
        DiscretePitchState::restart($m,$p,$cell,$kind);
        $m->spatialState['last_event_id']=$cause;
        $restart=$this->event($m,$kind==='kickoff_after_goal'?'match_boundary':($kind==='goal_kick'?'goal_kick':$kind),$team,
            array('actor'=>$p,'passer'=>$p),$kind,array('v21_cause_event_id'=>$cause,'physical_restart'=>true));
        $m->spatialState['throw_in_restart_id']=$kind==='throw_in'?(int)$restart['event_id']:null;
    }
    public function kickoff(SimulationMatch $m) {
        DiscretePitchState::initialize($m);
        if($m->v21PrematchDecision) {
            $first = (int)$m->v21PrematchDecision['first_kickoff_team_id'] === (int)$m->homeTeam->id ? $m->homeTeam : $m->guestTeam;
            $p = null;
            $firstPlayerId = (int)($m->v21PrematchDecision['first_kickoff_player_id'] ?? 0);
            foreach ($this->all($m, $first) as $candidate) {
                if ((int)$candidate->id === $firstPlayerId) {
                    $p = $candidate;
                    break;
                }
            }
            if (!$p) $p = $this->nearest($m, $first, array(6,2));
            DiscretePitchState::restart($m, $p, array(6,2), 'opening_kickoff');
            $m->spatialState['last_event_id'] = 0;
            return;
        }
        foreach(array($m->homeTeam,$m->guestTeam) as $team)foreach($this->all($m,$team) as $player) {
            if(!$player->pendingGoalkeeperDesignation)continue;
            $decision=$player->pendingGoalkeeperDesignation;$player->pendingGoalkeeperDesignation=null;
            $this->event($m,'position_change',$team,array('actor'=>$player),'emergency_goalkeeper',
                array('position_before'=>$decision['position_before'],'position_after'=>'T','reason'=>$decision['reason'],'lineup_designation'=>true));
        }
        $winner=$this->roll(2)===1?$m->homeTeam:$m->guestTeam;
        $first=TickerV21PrematchDecision::choice($m)==='kickoff'?$winner:$this->other($m,$winner);
        // Prefer attacking positions for kickoff (ST, OM, then midfield, then closest).
        // The striker or offensive midfielder naturally takes the opening touch; a DM
        // only takes it when no attacker or offensive midfielder is close enough.
        $kickoffPositionPriority = array('MS','LS','RS','OM','ZM','LM','RM','LA','RA','DM','IV','LV','RV');
        $p = null;
        foreach ($kickoffPositionPriority as $pos) {
            foreach ($this->all($m, $first) as $candidate) {
                if (($candidate->mainPosition ?? '') === $pos
                    && DiscretePitchState::distance($m->spatialState['players'][$candidate->id], array(6,2)) <= 3) {
                    $p = $candidate; break 2;
                }
            }
        }
        if (!$p) $p = $this->nearest($m, $first, array(6,2));
        TickerV21PrematchDecision::capture($m,$first,$p,$winner);
        DiscretePitchState::restart($m,$p,array(6,2),'opening_kickoff');
        $m->spatialState['last_event_id']=0;
    }
    public function nextAction(SimulationMatch $m) {
        DiscretePitchState::step($m);$p=$m->getPlayerWithBall();
        if(!$p)throw new LogicException('Spatial action has no controlled ball or pending recovery');
        // The existing half-time scheduler assigns its actual kickoff player first.
        if(DiscretePitchState::distance($m->spatialState['players'][$p->id],$m->spatialState['ball'])>0) {
            if(!empty($m->v21PrematchDecision['second_started']) && empty($m->spatialState['second_kickoff'])) {
                DiscretePitchState::restart($m,$p,array(6,2),'second_half_kickoff');$m->spatialState['second_kickoff']=true;
            } else throw new LogicException('Ball carrier and physical ball diverged');
        }
        $this->medicalReturns($m,false);
        if (($m->spatialState['restart']??null)==='throw_in') return 'passBall';
        if($p->position===PLAYER_POSITION_GOALY) {
            if((int)($m->spatialState['last_pass']['receiver_id']??0)===(int)$p->id
                && DiscretePitchState::insideArea($m,$this->other($m,$p->team)->id,$m->spatialState['ball'])
                && $this->roll()<=SpatialModelProfile::KEEPER_ILLEGAL_HANDLING_PER_10000
                && $this->keeperHandlingSource($m)!==null)return 'keeperHandling';
            return 'passBall';
        }
        if(!empty($m->spatialState['requires_second_touch'])
            || (!empty($m->spatialState['restart']) && strpos($m->spatialState['restart'],'kickoff')!==false)) {
            $m->spatialState['restart']=null;
            return 'passBall';
        }
        $cell=$m->spatialState['players'][$p->id];$rel=DiscretePitchState::relative($m,$p->team->id,$cell);
        $opponent=$this->nearest($m,$this->other($m,$p->team),$cell,1);
        $behavior=MatchBehaviorService::getProfile($m,$p->team,$this->other($m,$p->team));
        $modern=TacticsV2Service::team($p->team);
        $legacyLongShots=!$modern && $p->team->tacticAtt==='long_shots';
        $transition=$m->spatialState['transition']??null;
        if($transition && $transition['team_id']===$p->team->id && $m->spatialState['tick']-$transition['start_tick']<=5
            && !$modern && ($p->team->counterattacks || $p->team->tacticAtt==='counter'))$behavior['tempo']='high';
        $cellX=$rel[0];$cellY=$rel[1];$isCentral=($cellY===2);
        $baseShotThreshold=0;
        $markingLane=$opponent?DiscretePitchState::relative($m,$p->team->id,$m->spatialState['players'][$opponent->id]):null;
        $roomForDistanceShot=!$markingLane || ($cellX===8 && ($markingLane[0]<$cellX || $markingLane[1]!==$cellY));
        $modernLongShot = ($cellX===7 || $cellX===8) && $modern && $roomForDistanceShot && $cellY>=1 && $cellY<=3
            && (($modern['attack_behavior']??'')==='early' || (TacticsV2Service::player($p)['intent']['shoot']??0)>0
                || ($cellX===8 && ($modern['attack_behavior']??'')!=='patient' && $p->mainPosition!=='DM'
                    && $p->position===PLAYER_POSITION_MIDFIELD && (TacticsV2Service::player($p)['instructions']['shooting']??'')!=='less'))
            && $p->preparedSkill('ga_abschluss_distanz',(int)$p->strengthTech)>=($cellX===7?79:67);
        if($cellX===7 && $modernLongShot) $baseShotThreshold=280;
        elseif($cellX===8 && ($legacyLongShots || $modernLongShot)) $baseShotThreshold=$legacyLongShots?1200:(($modern['attack_behavior']??'')==='early'?650:410);
        elseif($cellX===9){$baseShotThreshold=($legacyLongShots?3200:2200);}
        elseif($cellX===10){$baseShotThreshold=($legacyLongShots?4500:3800);}
        elseif($cellX===11){$baseShotThreshold=$isCentral?6500:5000;}
        elseif($cellX>=12){$baseShotThreshold=$isCentral?8200:7000;}
        if($baseShotThreshold>0){
            $matchupAdj=class_exists('TacticalSystemService')?(int)round(TacticalSystemService::formationMatchupModifier($p->team,$this->other($m,$p->team))*25):0;
            $strengthAdj=max(-550,min(550,(int)round(($p->strength-68)*22)));
            $shotThreshold=$baseShotThreshold-($opponent?350:0)
                +max(-250,min(250,(int)(($p->strengthTech-70)*10)))
                +$strengthAdj+$matchupAdj
                +($behavior['tempo']==='high'?200:($behavior['tempo']==='calm'?-200:0));
            $shootProbMod=function_exists('getConfig')?max(0.5,min(1.5,(int)getConfig('sim_shootprobability',95)/90.0)):1.0;
            $shotThreshold=(int)round($shotThreshold*0.60*$shootProbMod*TacticsV2Service::tendency($p,'shoot'));
            if($this->roll()<=$shotThreshold)return 'shoot';
        }
        if($opponent) {
            $tackleBase=max(1000,min(3200,1800+(int)round(MatchSimulationDynamicsService::effectiveQualityGap($opponent->strength-$p->strength)*12)));
            $pressLevel=$rel[0]<=4?$opponent->team->pressAtt:($rel[0]<=8?$opponent->team->pressMid:$opponent->team->pressDef);
            $tackleBase+=($pressLevel>=2?250:($pressLevel<=0?-250:0));
            if($this->roll()<=(int)round($tackleBase*TacticsV2Service::tendency($opponent,'press')))return 'tackle';
        }
        $carry=10000-($behavior['tempo']==='calm'?8200:7000);
        $carry=(int)round($carry*TacticsV2Service::tendency($p,'dribble'));
        return $this->roll()<=10000-$carry?'passBall':'carryBall';
    }
    /** IDs from mysqli-backed team models may be numeric strings; ledger IDs are integers. */
    private function keeperHandlingSource(SimulationMatch $m) {
        $p=$m->getPlayerWithBall();$last=$m->spatialState['last_pass']??null;
        if(!$p || (int)$p->id<1 || (int)$p->team->id<1 || !$last || (int)($last['event_id']??0)<1 || (int)($last['receiver_id']??0)!==(int)$p->id)return null;
        foreach(StandardMatchEventService::physicalHistory($m) as $pass) {
            if((int)($pass['event_id']??0)!==(int)$last['event_id'])continue;
            $passer=$pass['roles']['passer']??[];$receiver=$pass['roles']['receiver']??[];
            if(!in_array($pass['event_type']??'',array('pass_completed','long_pass_completed','free_kick'),true)
                || (int)($pass['team_id']??0)!==(int)$p->team->id
                || (int)($receiver['id']??0)!==(int)$p->id
                || (int)($passer['id']??0)<1 || (int)$passer['id']===(int)$p->id
                || (int)$passer['id']!==(int)($last['passer_id']??0)
                || (int)($passer['team_id']??0)!==(int)$p->team->id)return null;
            return $pass;
        }
        return null;
    }
    public function keeperHandling(SimulationMatch $m) {
        $p=$m->getPlayerWithBall();$s=&$m->spatialState;$last=$s['last_pass'];$other=$p?$this->other($m,$p->team):null;
        if(!$p || $p->position!==PLAYER_POSITION_GOALY || (int)($last['receiver_id']??0)!==(int)$p->id
            || !DiscretePitchState::insideArea($m,$other->id,$s['ball']))throw new LogicException('Keeper handling requires actual teammate reception inside the own penalty area');
        $pass=$this->keeperHandlingSource($m);
        if(!$pass) {
            return $this->passBall($m);
        }
        $f=array('goalkeeper'=>true,'inside_own_penalty_area'=>true,'hand_arm_contact'=>true,
            'released_from_hand_control'=>false,'another_player_touched_since_release'=>true,
            'deliberate_teammate_kick'=>$last['type']!=='throw_in','direct_teammate_throw_in'=>$last['type']==='throw_in',
            'clearly_kicked_or_attempted_release'=>false,'restart_second_touch'=>false,
            'source_event_id'=>$pass['event_id'],'contact_cell'=>$s['ball'],'touch_action'=>'received_with_feet_then_hand_arm_control');
        $d=SpatialMisconductDecision::goalkeeperHandling($f);$id=$m->id.':keeper_handling:'.(++$s['incident_sequence']);
        $m->decisionIncident=array('incident_id'=>$id,'source_event_id'=>$pass['event_id'],'minute'=>$m->minute,
            'offender_id'=>$p->id,'victim_id'=>0,'action'=>'goalkeeper_handling','keeper_handling_facts'=>$f,
            'zone'=>DiscretePitchState::zone($m,$p->team->id,$s['ball']),'zone_reference_team_id'=>$p->team->id,
            'offence'=>$d['offence'],'card_offence'=>'none','original_decision'=>$d['restart'],'final_decision'=>$d['restart'],
            'restart'=>$d['restart'],'initial_card_decision'=>'foul','final_card_decision'=>'foul','ruleset'=>SpatialRuleDecision::RULESET);
        $touch=$this->event($m,'goalkeeper_control',$p->team,array('actor'=>$p,'goalkeeper'=>$p),'prohibited_handling',array('hand_arm_contact'=>true),false);
        $m->decisionIncident['handling_event_id']=$touch['event_id'];$s['incidents'][$id]=$m->decisionIncident;
        $active=DiscretePitchState::players($m);$sender=$active[$pass['roles']['passer']['id']]??null;
        $roles=array('actor'=>$p,'offender'=>$p);if($sender)$roles['passer']=$sender;
        $p->setFoulsCommitted($p->getFoulsCommitted()+1);
        $foul=$this->event($m,'foul',$p->team,$roles,'indirect_free_kick',array('v21_cause_event_id'=>$touch['event_id']));
        $cell=DiscretePitchState::relative($m,$other->id,$s['ball']);
        // In-goal-area IFKs are taken from its parallel boundary, not on the goal line.
        if($cell[0]>=11 && $cell[1]>=1 && $cell[1]<=3)$cell[0]=11;
        $this->restart($m,$other,'indirect_free_kick',$cell,$foul['event_id']);return false;
    }
    public function carryBall(SimulationMatch $m,$allowPass=true) {
        $p=$m->getPlayerWithBall();$s=&$m->spatialState;$old=$s['ball'];
        $r=DiscretePitchState::relative($m,$p->team->id,$old);
        // A two-cell burst needs an actual reachable pursuer and a free landing
        // cell. Ordinary close contact remains a tackle, not a second sprint stat.
        $runTarget=DiscretePitchState::canonical($m,$p->team->id,array(min(11,$r[0]+2),$r[1]));
        $pursuer=$this->nearest($m,$this->other($m,$p->team),$runTarget,2);
        if($r[0]<=9 && $pursuer && !$this->nearest($m,$this->other($m,$p->team),$old,1)
            && !$this->nearest($m,$this->other($m,$p->team),$runTarget,0))return $this->runningDuel($m,$p,$pursuer,$runTarget);
        $target=DiscretePitchState::canonical($m,$p->team->id,array(min(11,$r[0]+1),$r[1]));
        $def=$this->nearest($m,$this->other($m,$p->team),$target,1);
        if($def) {
            if($allowPass && $this->roll(100)<=65)return $this->passBall($m);
            if($this->nearest($m,$this->other($m,$p->team),$old,1))return $this->tackle($m);
        }
        $s['ball']=DiscretePitchState::move($m,$p,$target,'carry_with_ball');$s['last_pass']=null;
        $s['ball_height']='ground';
        $this->event($m,'ball_carry',$p->team,array('actor'=>$p),'advanced',array('start_cell'=>$old,'end_cell'=>$s['ball']));
        if($def)return $this->tackle($m);
        return true;
    }
    private function runningDuel(SimulationMatch $m,SimulationPlayer $runner,SimulationPlayer $pursuer,array $target) {
        $s=&$m->spatialState;$from=$s['players'][$runner->id];$defFrom=$s['players'][$pursuer->id];
        $performance=function($p){
            $speed=isset($p->globalAttributes['ga_schnelligkeit'])?$p->preparedSkill('ga_schnelligkeit',(int)$p->globalAttributes['ga_schnelligkeit']):null;
            // Without a loaded pace attribute use a named fitness proxy, never
            // record overall strength as if it were measured sprint speed.
            $base=$speed!==null?(float)$speed:(($p->strengthStamina+$p->strengthFreshness)/2);
            return array('base'=>$base,'source'=>$speed!==null?'ga_schnelligkeit':'stamina_freshness_proxy',
                'effective'=>max(20,$base*(0.7+max(0,min(100,$p->strengthFreshness))/333.333)));
        };
        $a=$performance($runner);$b=$performance($pursuer);$draw=$this->roll(100);
        $chance=max(10,min(90,50+(int)round(($a['effective']-$b['effective'])/2)+
            (DiscretePitchState::distance($defFrom,$target)-DiscretePitchState::distance($from,$target))*12));
        $won=$draw<=$chance;$winner=$won?$runner:$pursuer;$loser=$won?$pursuer:$runner;
        // Both actual routes are traversed within this two-cell action interval.
        DiscretePitchState::move($m,$runner,$target,'sprint_with_ball',2);
        DiscretePitchState::move($m,$pursuer,$target,'pursuit_of_ball_carrier',$won?max(0,DiscretePitchState::distance($defFrom,$target)-1):2);
        $s['ball']=$won?$s['players'][$runner->id]:$s['players'][$pursuer->id];
        $m->setPlayerWithBall($winner,$won?'sprint_carrier_retains_ball':'sprint_pursuer_wins_ball');
        $s['last_pass']=null;$s['ball_height']='ground';$s['requires_second_touch']=false;
        $this->event($m,'sprint_duel',$winner->team,array('actor'=>$winner,'winner'=>$winner,'opponent'=>$loser,'runner'=>$runner,'pursuer'=>$pursuer),
            'sprintduell_ball_erreicht',array('race_resolution'=>array('kind'=>'pursuit_of_ball_carrier',
                'runner_id'=>$runner->id,'pursuer_id'=>$pursuer->id,'start_cell'=>$from,'pursuer_start_cell'=>$defFrom,'target_cell'=>$target,
                'runner_performance'=>$a,'pursuer_performance'=>$b,'success_percent'=>$chance,'physical_draw'=>$draw,'runner_retained'=>$won),
                'recovery'=>$won?false:true));
        return $won;
    }
    public function passBall(SimulationMatch $m,?SimulationPlayer $controlledReceiver=null) {
        if($controlledReceiver!==null && !defined('BLUEPRINT_SCENARIO_FIXTURES_ONLY'))throw new LogicException('Controlled pass receiver is test-only');
        $p=$m->getPlayerWithBall();$s=&$m->spatialState;$source=$s['ball'];$team=$p->team;$other=$this->other($m,$team);
        $options=array();$weights=array();$r=DiscretePitchState::relative($m,$team->id,$source);
        $behavior=MatchBehaviorService::getProfile($m,$team,$other);$selection=array();$modern=TacticsV2Service::team($team);$transition=$s['transition']??null;
        $counterPhase=$modern && $transition && $transition['team_id']===$team->id && $s['tick']-$transition['start_tick']<=5 && $modern['after_gain']==='counter';
        $previousPass=$s['last_pass']??null;
        $throwIn=($s['restart']??null)==='throw_in';
        $quickReceiver=$throwIn?($s['throw_in_quick_receiver']??null):null;
        if(!$this->fixtureMode && $controlledReceiver===null && empty($s['requires_second_touch']) && empty($s['restart'])
            && $r[0]>=4 && $r[0]<=9 && ($modern || $team->counterattacks || $team->tacticAtt==='counter' || $behavior['tempo']==='high')) {
            $runners=array();
            foreach($this->all($m,$team,true) as $runner) {
                if($modern) {
                    $profile=TacticsV2Service::player($runner);
                    if(($profile['instructions']['runs']??'')==='hold')continue;
                    if(($profile['intent']['run']??0)<=0 && $behavior['tempo']!=='high' && !$counterPhase)continue;
                }
                $cell=$s['players'][$runner->id];$relative=DiscretePitchState::relative($m,$team->id,$cell);
                if($runner->id===$p->id || $relative[0]<=$r[0] || $relative[0]>10 || DiscretePitchState::distance($source,$cell)>4)continue;
                $target=DiscretePitchState::canonical($m,$team->id,array($relative[0]+1,$relative[1]));
                $challenger=$this->nearest($m,$other,$target,3);
                if($challenger && !$this->nearest($m,$other,$target,0))$runners[]=array($runner,$challenger,$target);
            }
            if($runners) {
                $choice=TacticsV2Service::depthRunChoice($p,array_map(static fn($run)=>$run[0],$runners));
                $draw=$this->roll(100);
                if($draw<=$choice['chance_percent']) {
                    $pick=$this->roll(array_sum($choice['weights']));$selected=0;
                    foreach($choice['weights'] as $i=>$weight){$pick-=$weight;if($pick<=0){$selected=$i;break;}}
                    $run=$runners[$selected];
                    $facts=$modern?array('runner_id'=>(int)$run[0]->id,'chance_percent'=>$choice['chance_percent'],'selection_draw'=>$draw,'weights'=>$choice['weights']):null;
                    return $this->throughPassRace($m,$p,$run[0],$run[1],$run[2],$facts);
                }
            }
        }
        $releaseDefenders=array();foreach($this->all($m,$other) as $def)
            $releaseDefenders[]=DiscretePitchState::relative($m,$team->id,$s['players'][$def->id])[0];
        rsort($releaseDefenders);
        foreach($this->all($m,$team) as $q)if($q->id!==$p->id) {
            $target=$s['players'][$q->id];$d=DiscretePitchState::distance($source,$target);
            if($d>7 || ($throwIn && ($d>4 || $d<1)) || ($q->position===PLAYER_POSITION_GOALY && $r[0]>6))continue;
            $rq=DiscretePitchState::relative($m,$team->id,$target);
            $weight=max(1,14-$d+min(5,max(-3,$rq[0]-$r[0])));
            $progress=$rq[0]-$r[0];$riskAdjustment=$behavior['buildup_risk']==='risky'?max(-2,min(4,$progress)):
                ($behavior['buildup_risk']==='safe'?-max(0,min(5,$progress)):0);
            $focus=$behavior['attack_focus'];$focusAdjustment=!$modern && (($focus==='left' && $rq[1]<=1) || ($focus==='right' && $rq[1]>=3) || ($focus==='center' && $rq[1]===2))?4:0;
            $weight=max(1,$weight+$riskAdjustment+$focusAdjustment);
            $legacyAdjustment=0;
            if(!$modern) {
            if($team->tacticAtt==='center' && $rq[1]===2)$legacyAdjustment+=3;
            if($team->tacticAtt==='wings' && ($rq[1]<=1 || $rq[1]>=3))$legacyAdjustment+=3;
            $transition=$s['transition']??null;
            if($team->tacticAtt==='counter' && $progress>0)$legacyAdjustment+=2;
            if($transition && $transition['team_id']===$team->id && $s['tick']-$transition['start_tick']<=5
                && ($team->counterattacks || $team->tacticAtt==='counter'))$legacyAdjustment+=max(-3,min(5,$progress*2));
            if($team->tacticMid==='short_passing' && $d<=3)$legacyAdjustment+=3;
            if(($team->tacticMid==='long_balls' || $team->longPasses) && $d>=5)$legacyAdjustment+=3;
            if(in_array($team->tacticMid,array('wide_play','wing_play'),true) && abs($rq[1]-2)>=1)$legacyAdjustment+=3;
            if($team->tacticMid==='center_play' && $rq[1]===2)$legacyAdjustment+=3;
            if($team->counterattacks && $progress>0)$legacyAdjustment+=2;
            if(!empty($s['restart']) && strpos($s['restart'],'kickoff')!==false && $rq[0]<=$r[0] && $d>=1 && $d<=4)$legacyAdjustment+=25;
            } elseif(!empty($s['restart']) && strpos($s['restart'],'kickoff')!==false && $rq[0]<=$r[0] && $d>=1 && $d<=4) {
                $weight+=25;
            }
            $weight+=$legacyAdjustment;
            $v2Weight=TacticsV2Service::receiverWeight($m,$p,$q,$r,$rq);
            $weight=max(1,$weight+$v2Weight);
            $releaseOffside=SpatialRuleDecision::offside(array('receiver_progress'=>$rq[0],'ball_progress'=>$r[0],
                'second_last_opponent_progress'=>$releaseDefenders[1]??12,'active_involvement'=>true,'restart'=>$s['restart']));
            // An offside station remains possible (mistimed/poor selection),
            // but must not receive the positive forward-option preference.
            // This changes the actual physical receiver selection, not the law
            // or its later publication. No additional random draw is consumed.
            if($releaseOffside['offence'])$weight=min(5,max(1,intdiv($weight,4)));
            if ($throwIn && $d>2) $weight=max(1,intdiv($weight,4));
            if ($quickReceiver===(int)$q->id && $d<=2) $weight*=6;
            $selection[$q->id]=array('weight'=>$weight,'distance_cells'=>$d,'progress_cells'=>$progress,'risk_adjustment'=>$riskAdjustment,'focus_adjustment'=>$focusAdjustment,'legacy_tactic_adjustment'=>$legacyAdjustment,'tactics_v2_adjustment'=>$v2Weight,
                'offside_at_selection'=>$releaseOffside,'selection_policy'=>'prefer_onside_options_v1');
            $options[]=$q;$weights[]=$weight;
        }
        if (!$options) return $throwIn?false:$this->carryBall($m,false);
        $roll=$this->roll(array_sum($weights));$q=null;foreach($options as $i=>$candidate){$roll-=$weights[$i];if($roll<=0){$q=$candidate;break;}}
        if($controlledReceiver!==null) {
            if(!in_array($controlledReceiver,$options,true))throw new LogicException('Controlled receiver is not an actual reachable option');
            $q=$controlledReceiver;$this->fixtureMode=true;
        }
        $target=$s['players'][$q->id];$route=DiscretePitchState::route($source,$target);$distance=count($route)-1;
        $qr=DiscretePitchState::relative($m,$team->id,$target);
        $earlyCross=(TacticsV2Service::player($p)['instructions']['crossing']??'')==='early';
        $cross=!$throwIn && $r[0]>=($earlyCross?7:8) && ($r[1]===0 || $r[1]===4) && $qr[0]>=8 && $q->position!==PLAYER_POSITION_GOALY && $qr[1]!==$r[1];
        $passSkill=$p->preparedSkill($cross?'ga_flankenpraezision':($distance>=6?'ga_passspiel_lang':'ga_passspiel_kurz'),(int)$p->strengthTech);
        $delivery=$cross?($r[0]>=10 && $qr[0]<$r[0]?'cutback':($this->roll(100)<=$passSkill-20?'cross_low':'cross_high')):null;
        $height=$cross?($delivery==='cross_high'?'high':'ground'):(($distance>=6 || ($throwIn && $distance>=3))?'lofted':'ground');
        $deliveryFacts=$cross?array('type'=>$delivery,'source_cell'=>$source,'target_cell'=>$target,'height'=>$height,
            'from_byline'=>$r[0]>=11):null;
        $defenders=array();$eligible=array();
        foreach($this->all($m,$other) as $def) {
            $cell=$s['players'][$def->id];
            foreach(array_slice($route,1) as $i=>$pathCell) {
                if($def->position===PLAYER_POSITION_GOALY && !DiscretePitchState::insideArea($m,$team->id,$pathCell))continue;
                if(DiscretePitchState::distance($cell,$pathCell)===0 || ($i===count($route)-2 && DiscretePitchState::distance($cell,$pathCell)<=1)) {
                    $defenders[]=$def;$eligible[$def->id]=array('cell'=>$cell,'interception_cell'=>$pathCell,'route_index'=>$i+1);break;
                }
            }
        }
        // Exact positions at release, not an independent random offside category.
        $pressure=0;
        $presser=null;
        foreach ($this->all($m,$other) as $near) {
            if (DiscretePitchState::distance($s['players'][$near->id],$source)>1) continue;
            $pressure++;
            // The pressure count alone cannot identify an individual among several players.
            $presser=$pressure===1 && $near->position!==PLAYER_POSITION_GOALY?$near:null;
        }
        $passDifficulty=SpatialPassDifficulty::resolve($source,$target,$passSkill,$p->strengthFreshness,$pressure,
            $behavior['tempo']??$team->tempo,$modern?$behavior['buildup_risk']:$team->buildupRisk);
        $failure=$passDifficulty['failure_percent'];
        $accuracyRoll=$this->roll(100);
        $interceptor=$defenders && $accuracyRoll<=$failure?$this->pick($defenders):null;
        $keeperContest=null;
        if($cross && !$interceptor && $accuracyRoll>$failure) {
            $gk=$this->keeper($m,$other);
            if(isset($eligible[$gk->id]) && DiscretePitchState::insideArea($m,$team->id,$target)) {
                $claimChance=max(10,min(65,35+(int)round(($gk->strength-$q->strengthTech)/3)));
                $claimDraw=$this->roll(100);
                $keeperContest=array('goalkeeper_id'=>$gk->id,'receiver_id'=>$q->id,'claim_percent'=>$claimChance,
                    'physical_draw'=>$claimDraw,'keeper_cell'=>$s['players'][$gk->id],'contact_cell'=>$eligible[$gk->id]['interception_cell']);
                if($claimDraw<=$claimChance)$interceptor=$gk;
            }
        }
        if(!$interceptor && $accuracyRoll<=$failure && $distance>=2 && ($s['restart']??null)!=='throw_in') {
            // Own flight from release to out: no invented turn at the recipient.
            $outRelative=array($qr[0],$this->lateralChoice($qr[1],-1,5));
            $outCell=DiscretePitchState::canonical($m,$team->id,$outRelative);
            $actualRoute=array();$boundary=$source;
            foreach(DiscretePitchState::route($source,$outCell) as $cell) {
                $actualRoute[]=$cell;
                if($cell[0]<0 || $cell[0]>12 || $cell[1]<0 || $cell[1]>4){$outCell=$cell;break;}
                $boundary=$cell;
            }
            $reachable=array();$missInterceptor=null;$hit=null;
            foreach(array_slice($actualRoute,1) as $step=>$cell) {
                if($cell[0]<0 || $cell[0]>12 || $cell[1]<0 || $cell[1]>4)break;
                foreach($this->all($m,$other) as $def) {
                    if(isset($reachable[$def->id]))continue;
                    if($def->position===PLAYER_POSITION_GOALY && !DiscretePitchState::insideArea($m,$team->id,$cell))continue;
                    // A wild ball does not imply a guaranteed one-cell reach
                    // and perfect trap by every opponent alongside its path.
                    if(DiscretePitchState::distance($s['players'][$def->id],$cell)!==0)continue;
                    $reachable[$def->id]=array('cell'=>$s['players'][$def->id],'interception_cell'=>$cell,'route_index'=>$step+1);
                    if(!$missInterceptor){$missInterceptor=$def;$hit=$reachable[$def->id];}
                }
            }
            if($missInterceptor) {
                $s['ball']=DiscretePitchState::move($m,$missInterceptor,$hit['interception_cell'],'inaccurate_pass_interception',1);
                $m->setPlayerWithBall($missInterceptor,'pass_interception');$p->setPassesFailed($p->getPassesFailed()+1);
                $missInterceptor->setInterceptions($missInterceptor->getInterceptions()+1);$s['last_pass']=null;$s['ball_height']='ground';$s['restart']=null;$s['requires_second_touch']=false;
                $this->event($m,'pass_intercepted',$team,array('actor'=>$p,'passer'=>$p,'receiver'=>$q,'interceptor'=>$missInterceptor),'intercepted',
                    array('start_zone'=>DiscretePitchState::zone($m,$team->id,$source),'ball_height'=>$height,
                        'delivery_resolution'=>$deliveryFacts,'interceptor_is_goalkeeper'=>$missInterceptor->position===PLAYER_POSITION_GOALY,
                        'interception_inside_defending_penalty_area'=>DiscretePitchState::insideArea($m,$team->id,$s['ball']),
                        'pass_path'=>array('source_cell'=>$source,'target_cell'=>$target,'planned_route'=>$route,'actual_trajectory'=>$actualRoute,
                            'traversed_route'=>array_slice($actualRoute,0,$hit['route_index']+1),'height'=>$height,'outcome'=>'intercepted',
                            'interceptor_id'=>$missInterceptor->id,'eligible_interceptors'=>$reachable,'model'=>'persistent_discrete_cells_v1','inaccurate'=>true)));
                return false;
            }
            $s['ball']=$outCell;$m->setPlayerWithBall(null,'inaccurate_pass_over_touchline');
            $p->setPassesFailed($p->getPassesFailed()+1);$s['last_pass']=null;$s['ball_height']='ground';
            $e=$this->event($m,'pass_out',$team,array('passer'=>$p,'receiver'=>$q,'last_touch_player'=>$p),'touchline',
                array('start_zone'=>DiscretePitchState::zone($m,$team->id,$source),'delivery_resolution'=>$deliveryFacts,
                    'receiver_narrowly_missed'=>$delivery==='cutback' && min(array_map(static fn($cell)=>DiscretePitchState::distance($cell,$target),$actualRoute))===1,
                    'inaccurate_pass'=>array('source_cell'=>$source,'intended_target_cell'=>$target,'actual_end_cell'=>$outCell,
                        'traversed_route'=>$actualRoute,'boundary_cell'=>$boundary,'accuracy_roll'=>$accuracyRoll),
                    'last_touch_player_id'=>$p->id,'restart_team_id'=>$other->id,'ball_in_play'=>false));
            return $this->restart($m,$other,'throw_in',DiscretePitchState::relative($m,$other->id,$boundary),$e['event_id']);
        }
        $defX=array();foreach($this->all($m,$other) as $def)$defX[]=DiscretePitchState::relative($m,$team->id,$s['players'][$def->id])[0];
        rsort($defX);$off=SpatialRuleDecision::offside(array('receiver_progress'=>$qr[0],'ball_progress'=>$r[0],
            'second_last_opponent_progress'=>$defX[1]??12,'active_involvement'=>$interceptor===null,'restart'=>$s['restart']));
        $restartType=$s['restart'];$s['restart']=null;
        if($off['offence']) {
            $s['ball']=$target;$m->setPlayerWithBall(null,'offside_at_receipt');$p->setPassesFailed($p->getPassesFailed()+1);
            $offsideContext=match (true) {
                $cross=>'cross',
                in_array($restartType,array('free_kick','indirect_free_kick'),true)=>'free_kick',
                $transition && $transition['team_id']===$team->id && $s['tick']-$transition['start_tick']<=5
                    && $qr[0]-$transition['start_progress']>=3=>'counter',
                !empty($previousPass['originator_id']) && (int)($previousPass['receiver_id']??0)===(int)$p->id=>'combination',
                default=>'',
            };
            $e=$this->event($m,'offside',$team,array('actor'=>$q,'passer'=>$p,'receiver'=>$q),'offside',array('offside_facts'=>$off,'pass_route'=>$route,'failed_pass'=>true,'offside_touch_player_id'=>$q->id,
                'offside_context'=>$offsideContext));
            $restartCell=DiscretePitchState::relative($m,$other->id,$target);
            $this->restart($m,$other,'indirect_free_kick',$restartCell,$e['event_id']);return false;
        }
        $path=array('source_cell'=>$source,'target_cell'=>$target,'planned_route'=>$route,'height'=>$height,
            'flight'=>$restartType==='throw_in'?'overhead_airborne_throw_to_controlled_reception':($height==='ground'?'low_pass':'aerial_pass'),
            'source_zone'=>DiscretePitchState::zone($m,$team->id,$source),'target_zone'=>DiscretePitchState::zone($m,$team->id,$target),
            'eligible_interceptors'=>$eligible,'model'=>'persistent_discrete_cells_v1');
        $flags=array('pass_difficulty'=>$passDifficulty,'start_zone'=>DiscretePitchState::zone($m,$team->id,$source),'assist_type'=>$restartType==='throw_in'?'throw_in':($cross?$delivery:($distance>=6?'long_ball':'short_pass')),
            'delivery_resolution'=>$deliveryFacts?$deliveryFacts+array('keeper_contest'=>$keeperContest):null,
            'target_selection'=>array('profile'=>$behavior,'options'=>$selection,'selected_receiver_id'=>$q->id),
            'offside_at_release'=>$off,
            'pass_path'=>$path,'ball_height'=>$height,'resolved_backpass'=>$qr[0]<$r[0],'progress_cells'=>$qr[0]-$r[0]);
        $throwRoles=array();
        $throwContest=null;
        if ($throwIn) {
            // Receipt under nearby pressure is still a normal reception. A
            // duel needs an opponent at the landing cell or an actual challenge there.
            $throwContest=$interceptor??$this->nearest($m,$other,$target,0);
            $contested=$throwContest!==null
                && (!$interceptor || $eligible[$interceptor->id]['interception_cell']===$target);
            $retained=$interceptor===null;
            $quick=$quickReceiver===(int)$q->id && $distance<=2;
            $flags['throw_in_resolution']=array('retained'=>$retained,'contested'=>$contested,'quick'=>$quick,'distance_cells'=>$distance,
                'restart_event_id'=>(int)($s['throw_in_restart_id']??0),'opponent_id'=>$throwContest?(int)$throwContest->id:null);
            if ($flags['throw_in_resolution']['restart_event_id']>0) $flags['v21_cause_event_id']=$flags['throw_in_resolution']['restart_event_id'];
            $throwRoles=array('thrower'=>$p);
            if ($throwContest) $throwRoles['opponent']=$throwContest;
        }
        if($interceptor) {
            $p->setPassesFailed($p->getPassesFailed()+1);
            $hit=$eligible[$interceptor->id];$s['ball']=DiscretePitchState::move($m,$interceptor,$hit['interception_cell'],'pass_interception',1);
            $pressure=DiscretePitchState::distance($s['players'][$q->id],$s['ball'])<=1;
            if(!$throwIn && $interceptor->position!==PLAYER_POSITION_GOALY && ($height!=='ground' || $pressure)) {
                // A reached, contested delivery is cleared, not assigned as a
                // perfectly controlled possession. Choose the safety boundary
                // from the actual contact and incoming direction.
                $flags['pass_path']['traversed_route']=array_slice($route,0,$hit['route_index']+1);
                $flags['pass_path']['outcome']='deflected';$flags['pass_path']['interceptor_id']=$interceptor->id;
                $flags['clearance_context']=array('incoming_height'=>$height,'receiver_within_one_cell'=>$pressure,'contact_cell'=>$s['ball']);
                $m->setPlayerWithBall(null,'defensive_pass_deflection');$s['last_pass']=null;$s['restart']=null;$s['requires_second_touch']=false;
                $contact=$this->event($m,'defensive_action',$other,array('actor'=>$interceptor,'defender'=>$interceptor,'passer'=>$p,'receiver'=>$q),'pass_deflected',$flags);
                $relative=DiscretePitchState::relative($m,$team->id,$s['ball']);
                if($cross && $relative[0]>=10)return $this->corner($m,$team,$interceptor,$contact['event_id']);
                return $this->clearToTouchline($m,$interceptor,$contact['event_id']);
            }
            $m->setPlayerWithBall($interceptor,'pass_interception');$s['last_pass']=null;
            $s['requires_second_touch']=false;$s['ball_height']='ground';
            $flags['pass_path']['traversed_route']=array_slice($route,0,$hit['route_index']+1);
            $flags['pass_path']['outcome']='intercepted';$flags['pass_path']['interceptor_id']=$interceptor->id;
            $flags['interceptor_is_goalkeeper']=$interceptor->position===PLAYER_POSITION_GOALY;
            $flags['interception_inside_defending_penalty_area']=DiscretePitchState::insideArea($m,$team->id,$s['ball']);
            $interceptor->setInterceptions($interceptor->getInterceptions()+1);
            $intercept=$this->event($m,'pass_intercepted',$team,array('actor'=>$p,'passer'=>$p,'receiver'=>$q,'interceptor'=>$interceptor)+$throwRoles,'intercepted',$flags);
            if($interceptor->position===PLAYER_POSITION_GOALY && $cross) {
                $punch=$height==='high' && $this->nearest($m,$team,$s['ball'],1)!==null && $this->roll(100)>$interceptor->strengthTech;
                $flags['v21_cause_event_id']=$intercept['event_id'];$flags['keeper_action']=$punch?'punch':'catch';
                $flags['keeper_contest']=$keeperContest;
                $control=$this->event($m,$punch?'goalkeeper_sweep':'goalkeeper_control',$other,
                    array('actor'=>$interceptor,'goalkeeper'=>$interceptor,'passer'=>$p,'receiver'=>$q),$punch?'punched':'caught',$flags);
                if($punch)return $this->clearToTouchline($m,$interceptor,$control['event_id']);
            }
            $this->syncZone($m,$other);return false;
        }
        $s['ball']=$target;$m->setPlayerWithBall($q,'completed_pass');$p->setPassesSuccessed($p->getPassesSuccessed()+1);
        $s['requires_second_touch']=false;$s['ball_height']=$throwIn?'ground':$height;
        $flags['pass_path']['traversed_route']=$route;$flags['pass_path']['outcome']='received';
        $flags['keeper_distribution']=$p->position===PLAYER_POSITION_GOALY && $restartType!=='throw_in'
            && DiscretePitchState::insideArea($m,$other->id,$source) && !$pressure;
        $flags['box_entry']=!$restartType && !DiscretePitchState::insideArea($m,$team->id,$source)
            && DiscretePitchState::insideArea($m,$team->id,$target) && $qr[0]>$r[0];
        if ($presser && !$restartType && !$cross) $throwRoles['presser']=$presser;
        $e=$this->event($m,$distance>=6?'long_pass_completed':'pass_completed',$team,array('actor'=>$p,'passer'=>$p,'receiver'=>$q)+$throwRoles,'completed',$flags);
        $s['last_pass']=array('event_id'=>$e['event_id'],'passer_id'=>$p->id,'receiver_id'=>$q->id,'height'=>$s['ball_height'],'type'=>$flags['assist_type'],
            'offside_facts'=>$off,'start_side'=>$r[1]<2?'left':($r[1]>2?'right':'center'),
            'originator_id'=>(!$restartType && (int)($previousPass['receiver_id']??0)===(int)$p->id)
                ?(int)$previousPass['passer_id']:null,
            'originator_side'=>$previousPass['start_side']??null);
        return true;
    }
    private function throughPassRace(SimulationMatch $m,SimulationPlayer $passer,SimulationPlayer $runner,SimulationPlayer $defender,array $target,?array $selectionFacts=null) {
        $s=&$m->spatialState;$source=$s['ball'];$runnerStart=$s['players'][$runner->id];$defenderStart=$s['players'][$defender->id];
        $team=$passer->team;$other=$this->other($m,$team);
        $progress=array();foreach($this->all($m,$other) as $person)$progress[]=DiscretePitchState::relative($m,$team->id,$s['players'][$person->id])[0];rsort($progress);
        $off=SpatialRuleDecision::offside(array('receiver_progress'=>DiscretePitchState::relative($m,$team->id,$runnerStart)[0],
            'ball_progress'=>DiscretePitchState::relative($m,$team->id,$source)[0],'second_last_opponent_progress'=>$progress[1]??12,
            'active_involvement'=>true,'restart'=>null));
        if($off['offence']) {
            $passer->setPassesFailed($passer->getPassesFailed()+1);$s['ball']=$runnerStart;$m->setPlayerWithBall(null,'through_pass_offside');
            $e=$this->event($m,'offside',$team,array('actor'=>$runner,'passer'=>$passer,'receiver'=>$runner),'offside',
                array('offside_facts'=>$off,'failed_pass'=>true,'offside_context'=>'through_ball','offside_touch_player_id'=>$runner->id)+($selectionFacts?array('depth_run_selection'=>$selectionFacts,'through_pass_attempt'=>true):array()));
            $this->restart($m,$other,'indirect_free_kick',DiscretePitchState::relative($m,$other->id,$runnerStart),$e['event_id']);return false;
        }
        $performance=function($p){$speed=isset($p->globalAttributes['ga_schnelligkeit'])?$p->preparedSkill('ga_schnelligkeit',(int)$p->globalAttributes['ga_schnelligkeit']):null;
            return array('source'=>$speed!==null?'ga_schnelligkeit':'stamina_freshness_proxy',
                'value'=>max(20,($speed??(($p->strengthStamina+$p->strengthFreshness)/2))*(0.7+$p->strengthFreshness/333.333)));};
        $a=$performance($runner);$b=$performance($defender);$route=DiscretePitchState::route($source,$target);
        $chance=max(10,min(90,50+(int)round(($a['value']-$b['value'])/3)+
            (DiscretePitchState::distance($defenderStart,$target)-DiscretePitchState::distance($runnerStart,$target))*12+
            (int)round(($passer->strengthTech-70)/4)-count($route)));
        $draw=$this->roll(100);$won=$draw<=$chance;$winner=$won?$runner:$defender;$loser=$won?$defender:$runner;
        DiscretePitchState::move($m,$runner,$target,'run_onto_through_pass',1);
        DiscretePitchState::move($m,$defender,$target,'race_to_through_pass',3);
        $s['ball']=$target;$m->setPlayerWithBall($winner,$won?'through_pass_received':'through_pass_intercepted');
        $s['ball_height']='ground';$s['last_pass']=null;$s['requires_second_touch']=false;
        $flags=array('assist_type'=>'through_ball','ball_height'=>'ground','start_zone'=>DiscretePitchState::zone($m,$team->id,$source),
            'offside_at_release'=>$off,'pass_path'=>array('source_cell'=>$source,'target_cell'=>$target,'planned_route'=>$route,'traversed_route'=>$route,
                'height'=>'ground','outcome'=>$won?'received':'intercepted','interceptor_id'=>$won?null:$defender->id,
                'eligible_interceptors'=>array($defender->id=>array('cell'=>$defenderStart,'interception_cell'=>$target,'route_index'=>count($route)-1,
                    'reach_model'=>'through_pass_race_with_up_to_three_cells','max_reach_cells'=>3)),'model'=>'discrete_through_pass_race_v1'));
        if($selectionFacts)$flags['depth_run_selection']=$selectionFacts;
        $roles=array('actor'=>$passer,'passer'=>$passer,'receiver'=>$runner);
        if($won)$passer->setPassesSuccessed($passer->getPassesSuccessed()+1);
        else {$passer->setPassesFailed($passer->getPassesFailed()+1);$defender->setInterceptions($defender->getInterceptions()+1);$roles['interceptor']=$defender;}
        $pass=$this->event($m,$won?'pass_completed':'pass_intercepted',$team,$roles,$won?'completed':'intercepted',$flags);
        $targetProgress=DiscretePitchState::relative($m,$team->id,$target)[0];
        $line=($progress[1]??12);
        $race=$this->event($m,'sprint_duel',$winner->team,
            array('actor'=>$winner,'winner'=>$winner,'opponent'=>$loser,'runner'=>$runner,'pursuer'=>$defender,'passer'=>$passer),'sprintduell_ball_erreicht',
            array('v21_cause_event_id'=>$pass['event_id'],'recovery'=>!$won,'assist_type'=>'through_ball',
                'depth_run_behind_line'=>$won && $targetProgress>$line,
                'race_resolution'=>array('kind'=>'through_pass','pass_event_id'=>$pass['event_id'],'runner_id'=>$runner->id,'pursuer_id'=>$defender->id,
                    'runner_start_cell'=>$runnerStart,'pursuer_start_cell'=>$defenderStart,'target_cell'=>$target,
                    'runner_performance'=>$a,'pursuer_performance'=>$b,'success_percent'=>$chance,'physical_draw'=>$draw,'runner_retained'=>$won)));
        if($won)$s['last_pass']=array('event_id'=>$pass['event_id'],'passer_id'=>$passer->id,'receiver_id'=>$runner->id,'height'=>'ground','type'=>'through_ball',
            'offside_facts'=>$off,'receipt_event_id'=>$race['event_id']);
        return $won;
    }
    public function tackle(SimulationMatch $m) {
        $p=$m->getPlayerWithBall();$s=&$m->spatialState;$def=$this->nearest($m,$this->other($m,$p->team),$s['ball'],1);
        if(!$def)return $this->carryBall($m);
        $challengeFacts=array('defender_cell'=>$s['players'][$def->id],'ball_cell'=>$s['ball'],'ball_height'=>$s['ball_height']??'ground',
            'goalkeeper'=>$def->position===PLAYER_POSITION_GOALY,'technique'=>$def->strengthTech,'freshness'=>$def->strengthFreshness,
            'attacker_technique'=>$p->strengthTech,'booked'=>count($s['cards'][$def->id]??array())>0);
        $selection=SpatialSlidingTackle::selection($challengeFacts,$this->fixtureMode?10000:$this->roll());
        $modern=TacticsV2Service::team($def->team);
        if($modern && $selection['eligible'] && $this->controlledChallengeStyle===null) {
            $factor=array('careful'=>0.55,'normal'=>1.0,'aggressive'=>1.45)[$modern['tackling']];
            $factor*=max(0.5,1+0.18*(TacticsV2Service::player($def)['intent']['tackle']??0));
            $selection['selection_per_10000']=(int)round($selection['selection_per_10000']*$factor);
            $selection['selected']=$selection['physical_draw']<=$selection['selection_per_10000'];
            $selection['tactics_v2_factor']=$factor;
        }
        $slide=$this->controlledChallengeStyle==='sliding' || ($this->controlledChallengeStyle===null && $selection['selected']);
        if($slide && !$selection['eligible'])throw new LogicException('Sliding challenge selected outside eligibility');
        DiscretePitchState::move($m,$def,$s['ball'],$slide?'sliding_challenge_body_route':'challenge_for_ball');
        $foulChance=DiscretePitchState::insideArea($m,$p->team->id,$s['ball'])?SpatialModelProfile::INSIDE_FOUL_PER_10000:SpatialModelProfile::OUTSIDE_FOUL_PER_10000;
        if (!empty($m->refereeProfile) && is_array($m->refereeProfile) && class_exists('RefereeSimulationBridge', false)) {
            $tmp = array('yellow' => 100, 'red' => 10, 'fair' => 1000);
            RefereeSimulationBridge::adjustTackleCardProbabilities($tmp, $m, $def);
            $refFactor = max(0.7, min(1.35, ($tmp['yellow'] / 100.0)));
            $foulChance = (int) round($foulChance * $refFactor);
        }
        $booked=count($s['cards'][$def->id]??array())>0;
        if($booked)$foulChance=(int)round($foulChance*SpatialModelProfile::BOOKED_CONTACT_PERCENT/100);
        $s['contact_policy']=array('challenger_id'=>$def->id,'prior_caution'=>$booked,'foul_per_10000'=>$foulChance,
            'model'=>$booked?'caution_aware_controlled_challenge':'ordinary_challenge');
        if($modern)$s['contact_policy']['action_ordinal']=$s['action_ordinal'];
        if($slide) {
            $challengeFacts['base_foul_per_10000']=$foulChance;
            $resolved=SpatialSlidingTackle::resolve($challengeFacts,$this->roll());$resolved['selection']=$selection;
            if($this->controlledChallengeStyle!==null)$resolved['explicit_controlled_fixture']=true;
            if($resolved['outcome']==='foul')return $this->contactIncident($m,$p,$def,null,array(
                'contact_mechanism'=>'sliding_tackle','challenge_for_ball'=>true,'contact_body_part'=>'leg','contact_timing'=>'late',
                'sliding_tackle_resolution'=>$resolved,'physical_action'=>array('model'=>SpatialSlidingTackle::MODEL,
                    'mechanism'=>'sliding_tackle','offender_cell'=>$challengeFacts['defender_cell'],'victim_cell'=>$challengeFacts['ball_cell'],
                    'body_route'=>$resolved['body_route'],'contact_order'=>$resolved['contact_order'])));
            $won=$resolved['outcome']==='ball_won';
            if($won){$m->setPlayerWithBall($def,'sliding_tackle_ball_win');$s['last_pass']=null;$s['requires_second_touch']=false;}
            $s['ball_height']='ground';
            $roles=$won?array('actor'=>$def,'winner'=>$def,'loser'=>$p,'opponent'=>$p):array('actor'=>$def,'defender'=>$def,'opponent'=>$p);
            $this->event($m,$won?'duel_ball_won':'defensive_action',$def->team,$roles,$won?'won':'sliding_tackle_missed',
                array('contact_quality'=>'clean','tackle_attempt'=>true,'tackle_technique'=>'sliding','sliding_tackle_resolution'=>$resolved,
                    'contact_policy'=>$s['contact_policy'],'challenge_cells'=>array($s['players'][$p->id],$s['players'][$def->id])));
            return !$won;
        }
        if($this->roll()<=$foulChance)return $this->contactIncident($m,$p,$def);
        $relative=DiscretePitchState::relative($m,$p->team->id,$s['ball']);$lateralTarget=null;
        $firstSide=$this->lateralChoice($relative[1],1,-1);
        foreach(array($firstSide,-$firstSide) as $side) {
            $lane=$relative[1]+$side;if($lane<0 || $lane>4)continue;
            $cell=DiscretePitchState::canonical($m,$p->team->id,array($relative[0],$lane));
            if(!$this->nearest($m,$this->other($m,$p->team),$cell,0)){$lateralTarget=$cell;break;}
        }
        $dribble=SpatialDribbleDecision::resolve($p->preparedSkill('ga_dribbling',(int)$p->strengthTech),
            $def->preparedSkill('ga_zweikampf',(int)$def->strength),$p->strengthFreshness,$lateralTarget!==null,$this->roll());
        $chance=$dribble['success_percent'];
        $win=$this->roll(100)<=$chance;$winner=$win?$p:$def;$loser=$win?$def:$p;
        $s['ball_height']='ground';
        if(!$win){$m->setPlayerWithBall($def,'duel_ball_win');$s['last_pass']=null;$s['requires_second_touch']=false;}
        $duel=$this->event($m,$win?'dribble_completed':'duel_ball_won',$winner->team,
            array('actor'=>$winner,'winner'=>$winner,'loser'=>$loser,'opponent'=>$loser),'won',array('contact_quality'=>'clean','contact_policy'=>$s['contact_policy'],
                'dribble_resolution'=>array_merge($dribble,array('attacker_id'=>$p->id,'defender_id'=>$def->id,'succeeded'=>$win)),
                'after_trick'=>$win && $dribble['action']!=='close_control',
                'challenge_cells'=>array($s['players'][$p->id],$s['players'][$def->id])));
        if(count($s['cards'][$def->id]??array())===1 && (int)getConfig('sim_var_enabled',1)===1 && $this->roll()<=30) {
            try {
                if ($this->reviewIncorrectSecondCaution($m,$def,$p,(int)$duel['event_id'])) {
                    return $win;
                }
            } catch (\Throwable $e) {
            }
        }
        if($win) {
            $r=DiscretePitchState::relative($m,$p->team->id,$s['ball']);
            $to=DiscretePitchState::canonical($m,$p->team->id,array(min(11,$r[0]+1),$r[1]));
            if($dribble['action']==='direction_change' && $lateralTarget!==null)$to=$lateralTarget;
            $start=$s['ball'];$s['ball']=DiscretePitchState::move($m,$p,$to,'advance_after_successful_dribble');
            $this->event($m,'ball_carry',$p->team,array('actor'=>$p),'advanced',array('start_cell'=>$start,'end_cell'=>$s['ball']));
        }
        if($this->roll()<=68)$this->injury($m,$loser,$winner,'challenge',null,(int)$duel['event_id']);
        return $win;
    }
    public function reviewIncorrectSecondCaution(SimulationMatch $m,SimulationPlayer $offender,SimulationPlayer $victim,$source) {
        $e=null;foreach(StandardMatchEventService::physicalHistory($m) as $candidate)
            if((int)$candidate['event_id']===(int)$source){$e=$candidate;break;}
        $ids=$e?array_map(function($r){return $r['id']??0;},$e['roles']):array();
        if(!$e || ($e['flags']['contact_quality']??'')!=='clean' || !in_array($offender->id,$ids,false)
            || !in_array($victim->id,$ids,false) || count($m->spatialState['cards'][$offender->id]??array())!==1) {
            return false;
        }
        $s=&$m->spatialState;$id=$m->id.':spatial_incident:'.(++$s['incident_sequence']);
        $m->decisionIncident=array('incident_id'=>$id,'source_event_id'=>$source,'possession_context_event_id'=>$source,
            'minute'=>$m->minute,'offender_id'=>$offender->id,'victim_id'=>$victim->id,
            'offender_team_id'=>$offender->team->id,'victim_team_id'=>$victim->team->id,
            'zone'=>$m->zone,'zone_reference_team_id'=>$e['team_id'],'action'=>'clean_challenge_misread_by_referee',
            'contact_foul'=>false,'offence'=>'none','card_offence'=>'none','review_type'=>'clearly_incorrect_second_caution',
            'second_caution_shown'=>true,'clear_error'=>true,'original_decision'=>'second_yellow_and_free_kick',
            'final_decision'=>'no_card_no_foul','restart'=>'dropped_ball','ruleset'=>SpatialRuleDecision::RULESET,
            'verified_facts'=>array('contact_quality'=>'clean','source_event_id'=>$source),
            'prior_cautions'=>$s['cards'][$offender->id]);
        $prior=$m->cardEventHistory[$offender->id]??array();
        $shown=$this->event($m,'second_yellow_card',$offender->team,array('actor'=>$offender,'offender'=>$offender,'fouled'=>$victim),
            'provisional_second_yellow',array('provisional_card'=>true,'card_removal_after_event'=>false));
        $m->cardEventHistory[$offender->id]=$prior;
        $review=SpatialRuleDecision::review(array('review_type'=>'clearly_incorrect_second_caution',
            'second_caution_shown'=>true,'clear_error'=>true,'physical_decision'=>array('card'=>'fair','restart'=>'dropped_ball'),
            'facts'=>$m->decisionIncident['verified_facts']),array('card'=>'second_yellow','restart'=>'free_kick'));
        if(!$review['performed']) {
            return false;
        }
        $m->decisionIncident['shown_card_event_id']=$shown['event_id'];$m->decisionIncident['review']=$review;
        $this->event($m,'var_review',$victim->team,array('offender'=>$offender,'fouled'=>$victim),'checking');
        $final=$this->event($m,'var_review',$victim->team,array('offender'=>$offender,'fouled'=>$victim),'second_caution_withdrawn',
            array('rescinded_card_event_id'=>$shown['event_id'],'var_decision'=>'second_caution_withdrawn'));
        $s['incidents'][$id]=$m->decisionIncident;MatchStoppageTimeService::register($m,'var',$id,55,true);
        $holder=$m->getPlayerWithBall();
        foreach(array($m->homeTeam,$m->guestTeam) as $team)if(DiscretePitchState::insideArea($m,$this->other($m,$team)->id,$s['ball'])) {
            $holder=$this->keeper($m,$team);DiscretePitchState::move($m,$holder,$s['ball'],'dead_ball_reposition:dropped_ball',12);
            $m->setPlayerWithBall($holder,'dropped_ball_after_incorrect_second_caution');break;
        }
        foreach($this->all($m) as $waiting)if($waiting->id!==$holder->id && $s['players'][$waiting->id]===$s['ball'])
            DiscretePitchState::move($m,$waiting,array($s['ball'][0]<12?$s['ball'][0]+1:$s['ball'][0]-1,$s['ball'][1]),'dead_ball_reposition:dropped_ball_distance',12);
        $s['requires_second_touch']=true;$s['last_pass']=null;$s['ball_height']='ground';
        $this->event($m,'dropped_ball',$holder->team,array('actor'=>$holder),'restart',array('v21_cause_event_id'=>$final['event_id'],'requires_two_players_for_goal'=>true));
        return true;
    }
    private function incidentCard(SimulationMatch $m,SimulationPlayer $offender,SimulationPlayer $victim,array $decision,$id,$provisional=false) {
        if(!in_array($decision['card'],array('yellow','second_yellow','red'),true))return null;
        $s=&$m->spatialState;$type=array('yellow'=>'yellow_card','second_yellow'=>'second_yellow_card','red'=>'red_card')[$decision['card']];
        $m->decisionIncident['card_offence']=$decision['offence'];$priorHistory=$m->cardEventHistory[$offender->id]??array();
        $card=$this->event($m,$type,$offender->team,array('actor'=>$offender,'offender'=>$offender,'fouled'=>$victim),$decision['card'],
            array('provisional_card'=>$provisional,'provisional_card_type'=>$provisional?$decision['card']:null,
                'card_removal_after_event'=>!$provisional && $decision['card']!=='yellow',
                'violent_conduct'=>$decision['offence']==='violent_conduct',
                'foul_tactic'=>in_array('stopping_promising_attack',$decision['simultaneous_grounds']??[],true)));
        if($provisional){$m->cardEventHistory[$offender->id]=$priorHistory;return $card;}
        if($decision['card']!=='red'){$s['cards'][$offender->id][]=array('event_id'=>$card['event_id'],'minute'=>$m->minute,'incident_id'=>$id);$offender->yellowCards++;}
        if($decision['card']!=='yellow') {
            $offender->redCard=$decision['card']==='red'?1:0;$offender->blocked=$decision['card']==='red'?3:1;
            $offender->team->removePlayer($offender);DiscretePitchState::initialize($m);
            if($offender->position===PLAYER_POSITION_GOALY)$this->ensureGoalkeeper($m,$offender->team,$card['event_id'],'goalkeeper_sent_off');
        }
        return $card;
    }
    public function contactIncident(SimulationMatch $m,SimulationPlayer $victim,SimulationPlayer $offender,?array $controlledFacts=null,?array $resolvedAction=null) {
        $s=&$m->spatialState;
        if($controlledFacts!==null && !defined('BLUEPRINT_SCENARIO_FIXTURES_ONLY'))throw new LogicException('Controlled contact facts are test fixtures only');
        if(DiscretePitchState::distance($s['players'][$victim->id],$s['players'][$offender->id])>1)
            throw new LogicException('Contact participants are not spatially reachable');
        $qualityRoll=$this->roll();$quality=$qualityRoll>=SpatialModelProfile::EXCESSIVE_FROM?'excessive_force':($qualityRoll>=SpatialModelProfile::RECKLESS_FROM?'reckless':'careless');
        $f=$controlledFacts??array('contact_quality'=>$quality,'offender_id'=>$offender->id,'victim_id'=>$victim->id,
            'challenge_for_ball'=>true,'contact_mechanism'=>'tackle_contact','contact_body_part'=>null,
            'location'=>array('inside_penalty_area'=>DiscretePitchState::insideArea($m,$victim->team->id,$s['ball']),
                'cell'=>$s['ball'],'zone'=>DiscretePitchState::zone($m,$victim->team->id,$s['ball']),
                'zone_reference_team_id'=>$victim->team->id,'source'=>'persistent_discrete_action_cell'));
        if($resolvedAction!==null) {
            if(($resolvedAction['sliding_tackle_resolution']['model']??'')!==SpatialSlidingTackle::MODEL
                || ($resolvedAction['sliding_tackle_resolution']['outcome']??'')!=='foul')throw new LogicException('Missing resolved sliding contact');
            $f=array_replace($f,$resolvedAction);
        } elseif($controlledFacts===null)$f=array_replace($f,SpatialFoulAction::resolve($s['players'][$offender->id],$s['players'][$victim->id],
            $offender->strengthTech,$offender->strengthFreshness,$this->roll()));
        $f['attack_opportunity']=SpatialAttackOpportunity::capture($m,$victim,$offender);
        $prior=$s['cards'][$offender->id]??array();
        if((int)$f['offender_id']!==(int)$offender->id || (int)$f['victim_id']!==(int)$victim->id
            || $f['location']['cell']!==$s['ball'])throw new LogicException('Contact identity or location does not match physical state');
        $relative=DiscretePitchState::relative($m,$victim->team->id,$s['ball']);$observedInside=$f['location']['inside_penalty_area'];
        $perceptionRoll=null;
        if((int)getConfig('sim_var_enabled',1)===1 && in_array($relative[0],array(10,11),true) && $relative[1]>=1 && $relative[1]<=3) {
            $perceptionRoll=$this->roll(100);if($perceptionRoll<=4)$observedInside=!$observedInside;
        }
        if(array_key_exists('controlled_referee_inside_area',$f))$observedInside=$f['controlled_referee_inside_area'];
        $plan=SpatialIncidentAdjudicator::contact($f,count($prior),$observedInside,(int)getConfig('sim_var_enabled',1)===1);
        $original=$plan['original'];$decision=$plan['final'];
        $id=$m->id.':spatial_incident:'.(++$s['incident_sequence']);
        $i=array('incident_id'=>$id,'source_event_id'=>$s['last_event_id'],'possession_context_event_id'=>$s['last_event_id'],
            'minute'=>$m->minute,'offender_id'=>$offender->id,'victim_id'=>$victim->id,'offender_team_id'=>$offender->team->id,
            'victim_team_id'=>$victim->team->id,'zone'=>$f['location']['zone'],'zone_reference_team_id'=>$victim->team->id,
            'action'=>!empty($f['challenge_for_ball'])?'challenge_for_ball':$f['contact_mechanism'],'offence'=>$decision['offence'],'card_offence'=>$decision['offence'],
            'physical_contact'=>$f,'physical_detail_available'=>isset($f['physical_action']),'adjudication_facts_available'=>true,
            'initial_card_decision'=>$original['card'],'final_card_decision'=>$decision['card'],
            'original_adjudication'=>$original,'final_adjudication'=>$decision,'physical_truth'=>$plan['physical_truth'],
            'original_decision'=>$original['restart'],'final_decision'=>$decision['restart'],
            'restart'=>$decision['restart'],'review_type'=>$decision['card']==='red'?'direct_red':'penalty',
            'prior_cautions'=>$prior,'ruleset'=>SpatialRuleDecision::RULESET,'contact_mechanism'=>$f['contact_mechanism'],
            'penalty_area_fact'=>$f['location']['inside_penalty_area'],
            'referee_observation'=>array('inside_penalty_area'=>$observedInside,'boundary_perception_roll'=>$perceptionRoll,
                'source'=>array_key_exists('controlled_referee_inside_area',$f)?'explicit_controlled_fixture':'discrete_referee_perception'),
            'contact_resolution_roll'=>$controlledFacts===null?$qualityRoll:null,'contact_policy'=>$s['contact_policy']??null);
        $m->decisionIncident=$i;$s['incidents'][$id]=$i;
        $offender->setFoulsCommitted($offender->getFoulsCommitted()+1);$victim->setFoulsSuffered($victim->getFoulsSuffered()+1);
        $foul=$this->event($m,'foul',$offender->team,array('actor'=>$offender,'offender'=>$offender,'fouled'=>$victim),$original['restart'],array('incident_location'=>$f['location']));
        $m->decisionIncident['foul_event_id']=$foul['event_id'];
        $shown=$this->incidentCard($m,$offender,$victim,$original,$id,$plan['original_card_provisional']);
        if($shown){$m->decisionIncident['shown_card_event_id']=$shown['event_id'];if(!$plan['original_card_provisional'])$m->decisionIncident['final_card_event_id']=$shown['event_id'];}
        $subjects=$plan['review_subjects'];
        if(!$subjects && (int)getConfig('sim_var_enabled',1)===1) {
            if($decision['restart']==='penalty' && $this->roll(100)<=30)$subjects[]='penalty';
            elseif($decision['card']==='red' && $this->roll(100)<=30)$subjects[]='direct_red';
        }
        foreach($subjects as $subject) {
            $m->decisionIncident['review_type']=$subject;
            $review=SpatialRuleDecision::review(array('review_type'=>$subject,'physical_decision'=>$decision,'facts'=>$f),$original);
            $m->decisionIncident['review']=$review;
            $m->decisionIncident['reviews'][]=$review;
            $this->event($m,'var_review',$victim->team,array('offender'=>$offender,'fouled'=>$victim),'checking',array('var_stage'=>'review','var_reason'=>($decision['offence']==='handball'?'handball':'foul')));
            $verdict=$subject==='direct_red'?($decision['card']==='red'?($original['card']==='red'?'red_confirmed':'red_upgraded'):'red_withdrawn'):
                ($decision['restart']==='penalty'?'penalty':'no_penalty');
            $flags=array('var_decision'=>$verdict,'var_reason'=>($decision['offence']==='handball'?'handball':'foul'),'card_outcome'=>$decision['card'],'review'=>$review);
            if($shown && $plan['original_card_provisional'])$flags['rescinded_card_event_id']=$shown['event_id'];
            $this->event($m,'var_review',$victim->team,array('offender'=>$offender,'fouled'=>$victim),$verdict,$flags);
            MatchStoppageTimeService::register($m,'var',$id,55,true);
        }
        if($plan['requires_final_card_after_review']) {
            $finalCard=$this->incidentCard($m,$offender,$victim,$decision,$id);$m->decisionIncident['final_card_event_id']=$finalCard['event_id'];
        }
        $m->decisionIncident['card_offence']=$decision['offence'];
        $s['incidents'][$id]=$m->decisionIncident;
        if($this->enforceMinimumPlayers($m))return false;
        if($decision['restart']==='penalty')$this->penalty($m,$victim->team,$foul['event_id']);
        else {
            $active=DiscretePitchState::players($m);$side=DiscretePitchState::relative($m,$victim->team->id,$f['location']['cell'])[1];
            $preferred=$side<=1?$victim->team->freeKickLeftPlayer:($side>=3?$victim->team->freeKickRightPlayer:$victim->team->freeKickPlayer);
            $target=$preferred instanceof SimulationPlayer && isset($active[$preferred->id])?$preferred:$victim;
            DiscretePitchState::move($m,$target,$f['location']['cell'],'dead_ball_reposition:free_kick_taker',12);
            $s['ball']=$f['location']['cell'];$m->setPlayerWithBall($target,'free_kick_restart');
            $r=DiscretePitchState::relative($m,$victim->team->id,$s['ball']);
            $freeDistance=(12-$r[0])*8+5+abs(2-$r[1])*3;
            if($r[0]>=9 && $r[1]>=1 && $r[1]<=3 && $freeDistance<=32 && $target->strengthTech>=55 && $this->roll(100)<=25) {
                $setup=$this->event($m,'free_kick',$victim->team,array('actor'=>$target,'shooter'=>$target),'direct_setup',
                    array('v21_cause_event_id'=>$foul['event_id'],'restart_type'=>'direct_free_kick','shot_distance_m'=>$freeDistance));
                $s['pending_direct_free_kick_event_id']=$setup['event_id'];$s['last_pass']=null;$s['ball_height']='ground';$s['requires_second_touch']=false;
                return $this->shoot($m);
            }
            $others=array_values(array_filter($this->all($m,$victim->team,true),function($p)use($target){return $p->id!==$target->id;}));
            $receiver=$others?$others[0]:$target;
            $release=$s['ball'];$r=DiscretePitchState::relative($m,$victim->team->id,$release);
            $receiveCell=DiscretePitchState::canonical($m,$victim->team->id,array(max(1,$r[0]-1),$r[1]));
            DiscretePitchState::move($m,$receiver,$receiveCell,'dead_ball_reposition:free_kick_option',12);
            $s['ball']=$receiveCell;
            $m->setPlayerWithBall($receiver,'completed_free_kick');$s['last_pass']=null;
            $s['restart']=null;$s['ball_height']='ground';$s['requires_second_touch']=false;
            $kick=$this->event($m,'free_kick',$victim->team,array('passer'=>$target,'receiver'=>$receiver),'short_pass',
                array('v21_cause_event_id'=>$foul['event_id'],'free_kick_route'=>DiscretePitchState::route($release,$receiveCell),'assist_type'=>'short_pass','ball_height'=>'ground'));
            $s['last_pass']=array('event_id'=>$kick['event_id'],'passer_id'=>$target->id,'receiver_id'=>$receiver->id,'height'=>'ground','type'=>'short_pass');
            $target->setPassesSuccessed($target->getPassesSuccessed()+1);
        }
        return false;
    }
    public function injury(SimulationMatch $m,SimulationPlayer $p,SimulationPlayer $opponent,$cause,$controlledSeverity=null,$triggerEventId=null) {
        if($controlledSeverity!==null && !defined('BLUEPRINT_SCENARIO_FIXTURES_ONLY'))throw new LogicException('Controlled injury severity is a fixture only');
        $source=$triggerEventId??$m->spatialState['last_event_id'];$severe=$controlledSeverity??($this->roll(100)<=25);$p->injured=$severe?1:0;
        $trigger=null;foreach(StandardMatchEventService::physicalHistory($m) as $candidate)if((int)$candidate['event_id']===(int)$source){$trigger=$candidate;break;}
        $participants=$trigger?array_map(function($role){return (int)($role['id']??0);},$trigger['roles']):array();
        if(!$trigger || !in_array($trigger['event_type'],array('dribble_completed','duel_ball_won','foul'),true)
            || !in_array((int)$p->id,$participants,true) || !in_array((int)$opponent->id,$participants,true))throw new LogicException('Medical incident requires its actual contact participants');
        $injuryZone=DiscretePitchState::zone($m,$p->team->id,$m->spatialState['players'][$p->id]);
        $previousIncident=$m->decisionIncident;
        $m->decisionIncident=array('incident_id'=>$m->id.':medical:'.$source,'source_event_id'=>$source,'minute'=>$m->minute,
            'offender_id'=>0,'victim_id'=>$p->id,'zone'=>$injuryZone,'zone_reference_team_id'=>$p->team->id,
            'action'=>'injury_during_'.$cause,'contact_foul'=>false,'card_offence'=>'none',
            'original_decision'=>'medical_stoppage','final_decision'=>$severe?'unable_to_continue':'can_continue',
            'restart'=>'dropped_ball','ruleset'=>SpatialRuleDecision::RULESET);
        $injury=$this->event($m,'injury',$p->team,array('actor'=>$p,'opponent'=>$opponent),'treatment_required',
            array('injury_cause'=>$cause,'event_zone_override'=>$injuryZone,'v21_cause_event_id'=>$source,'treatment_required'=>true,'substitution_required'=>$severe,
                'treatment_state'=>$severe?'sub_required':null));
        $injuryId=(int)$injury['event_id'];
        $medicalFacts=array('play_stopped_for_injury'=>true,'medical_staff_signalled'=>true,'on_field_attention_requested'=>true,
            'initial_assessment_on_field'=>true,'goalkeeper_injured'=>$p->position===PLAYER_POSITION_GOALY,
            'injured_by_cautioned_or_sent_off_opponent'=>
                (int)($previousIncident['victim_id']??0)===(int)$p->id && (int)($previousIncident['offender_id']??0)===(int)$opponent->id
                && in_array($source,array((int)($previousIncident['foul_event_id']??0),(int)($previousIncident['source_event_id']??0)),true)
                && in_array($previousIncident['final_card_decision']??'',array('yellow','red','second_yellow'),true));
        $medicalDecision=SpatialMedicalState::decision($medicalFacts);
        if(!$severe && $medicalDecision['must_leave']) {
            if($m->getPlayerWithBall() && $m->getPlayerWithBall()->id===$p->id)$m->setPlayerWithBall(null,'medical_departure_ball_free');
            SpatialMedicalState::leave($m,$p,$injuryId,$medicalDecision);
        }
        $this->event($m,'treatment',$p->team,array('actor'=>$p),$severe?'unable_to_continue':($medicalDecision['must_leave']?'off_field_wait':'can_continue'),
            array('injury_source_event_id'=>$injuryId,'event_zone_override'=>$injuryZone,'medical_facts'=>$medicalFacts,'medical_decision'=>$medicalDecision));
        if($severe) {
            $team=$p->team;$replacement=null;
            $replacementReason=MatchSubstitutionPolicy::allowance($m,$team,'medical:'.$source);
            $plan=null;
            if($replacementReason===null) {
                $plan=$this->matchCoach->injuryReplacementPlan($team,$p);
                $replacement=$plan['in']??null;
                $replacementReason='no_available_substitutes';
            }
            $oldCell=$m->spatialState['players'][$p->id];$wasCarrier=$m->getPlayerWithBall() && $m->getPlayerWithBall()->id===$p->id;
            $team->removePlayer($p);
            if($replacement) {
                MatchSubstitutionPolicy::commit($m,$team,'medical:'.$source);
                $team->positionsAndPlayers[$replacement->position][]=$replacement;
                $mapping=SimulationHelper::getPositionsMapping();$reassigned=array();
                foreach($team->positionsAndPlayers as $line)foreach($line as $active) {
                    $target=$plan['assignments'][$active->id]??$active->mainPosition;
                    if(isset($mapping[$target])) {
                        $reduction=SimulationHelper::getPositionStrengthReduction($target,$active->mainPosition,$active->secondPosition,$active->thirdPosition);
                        $active->strength=PlayerRatingService::precise($active->strength*(1-$reduction/100));
                        $active->mainPosition=$target;$active->position=$mapping[$target];
                    }
                    $reassigned[$active->position][]=$active;
                }
                $team->positionsAndPlayers=$reassigned;
                if(!empty($plan['preset'])){$team->formationPreset=$plan['preset'];$team->setup=TacticalSystemService::setupForPreset($plan['preset']);}
                foreach($team->playersOnBench as $index=>$bench)if($bench->id===$replacement->id)unset($team->playersOnBench[$index]);
                $team->substitutionsExecuted++;DiscretePitchState::initialize($m);
                DiscretePitchState::move($m,$replacement,$oldCell,'dead_ball_reposition:injury_substitution',12);
                if($wasCarrier)$m->setPlayerWithBall($replacement,'injury_substitution_restart');
                $this->event($m,'substitution',$team,array('sub_out'=>$p,'sub_in'=>$replacement),'completed',array('substitution_reason'=>'injury','injury_source_event_id'=>$injuryId,
                    'emergency_plan'=>array('stage'=>$plan['stage'],'assignments'=>$plan['assignments'],'preset'=>$plan['preset'])));
                MatchStoppageTimeService::register($m,'substitution','injury:'.$source,24,false);
            } elseif($wasCarrier) {
                $new=$this->nearest($m,$team,$oldCell);if($new){DiscretePitchState::move($m,$new,$oldCell,'dead_ball_reposition:medical_restart',12);$m->setPlayerWithBall($new,'medical_restart');}
            }
            DiscretePitchState::initialize($m);
            if($p->position===PLAYER_POSITION_GOALY)$this->ensureGoalkeeper($m,$p->team,$injuryId,'goalkeeper_unable_to_continue');
            if(!$replacement)$this->event($m,'treatment',$team,array('actor'=>$p),'permanent_departure',array(
                'injury_source_event_id'=>$injuryId,'removed_player_id'=>$p->id,
                'replacement_unavailable_reason'=>$replacementReason,
                'active_players_after'=>count($this->all($m,$team)),
                'substitutions_executed'=>$team->substitutionsExecuted));
        }
        $m->decisionIncident=$previousIncident;
        if($this->enforceMinimumPlayers($m))return;
        $holder=$m->getPlayerWithBall();$dropReason='clear_retained_possession_outside_area';
        if(!$holder){$holder=$this->nearest($m,$p->team,$m->spatialState['ball']);if($holder){
            DiscretePitchState::move($m,$holder,$m->spatialState['ball'],'dead_ball_reposition:medical_restart',12);$m->setPlayerWithBall($holder,'medical_restart_retained_possession');}}
        foreach(array($m->homeTeam,$m->guestTeam) as $defendingTeam)
            if(DiscretePitchState::insideArea($m,$this->other($m,$defendingTeam)->id,$m->spatialState['ball'])) {
                $holder=$this->keeper($m,$defendingTeam);
                $dropReason='inside_area_defending_goalkeeper';
                DiscretePitchState::move($m,$holder,$m->spatialState['ball'],'dead_ball_reposition:dropped_ball',12);
                $m->setPlayerWithBall($holder,'dropped_ball_to_defending_goalkeeper');break;
            }
        if($holder) {
            foreach($this->all($m) as $waiting)if($waiting->id!==$holder->id && $m->spatialState['players'][$waiting->id]===$m->spatialState['ball']) {
                $ball=$m->spatialState['ball'];$away=array($ball[0]<12?$ball[0]+1:$ball[0]-1,$ball[1]);
                DiscretePitchState::move($m,$waiting,$away,'dead_ball_reposition:dropped_ball_distance',12);
            }
            $m->spatialState['last_pass']=null;$m->spatialState['ball_height']='ground';$m->spatialState['requires_second_touch']=true;
            SpatialMedicalState::restartClock($m,$p);
            $this->event($m,'dropped_ball',$holder->team,array('actor'=>$holder),'restart',array('medical_source_event_id'=>$injuryId,'requires_two_players_for_goal'=>true,'drop_reason'=>$dropReason));
        }
    }
    private function medicalReturns(SimulationMatch $m,$periodBoundary) {
        foreach(SpatialMedicalState::releaseDue($m,$periodBoundary) as $return) {
            $source=$m->spatialState['last_event_id'];$incident=$m->decisionIncident;$m->decisionIncident=array();
            $this->event($m,'treatment',$return['player']->team,array('actor'=>$return['player']),'return_authorised',
                array('medical_return'=>$return['facts'],'treatment_state'=>'temporary_discomfort','injury_source_event_id'=>$return['facts']['injury_event_id'],
                    'v21_cause_event_id'=>$return['facts']['injury_event_id']));
            $m->spatialState['last_event_id']=$source;$m->decisionIncident=$incident;
        }
    }
    private function handballAfterShot(SimulationMatch $m,SimulationPlayer $shooter,SimulationPlayer $handler,array $shot) {
        $s=&$m->spatialState;$contact=$shot['flags']['block_contact']??null;
        if(!$contact || $contact['body_part']!=='arm' || $contact['contact_cell']!==$s['players'][$handler->id])throw new LogicException('Handball must originate at the actual shot contact');
        $route=DiscretePitchState::route($contact['contact_cell'],$contact['intended_target_cell']);$cover=array();
        foreach($this->all($m,$handler->team) as $p)if($p->id!==$handler->id)
            foreach(array_slice($route,1) as $cell)if(DiscretePitchState::distance($s['players'][$p->id],$cell)<=1){$cover[]=$p->id;break;}
        $relative=DiscretePitchState::relative($m,$shooter->team->id,$contact['contact_cell']);
        $f=array('body_part'=>'arm','deliberate'=>$contact['movement_toward_ball'],
            'unnaturally_bigger'=>$contact['arm_pose']==='extended_away_from_body','goalkeeper'=>$handler->position===PLAYER_POSITION_GOALY,
            'inside_own_penalty_area'=>DiscretePitchState::insideArea($m,$shooter->team->id,$contact['contact_cell']),
            'denies_obvious_opportunity'=>$contact['aim_on_target'] && $relative[0]>=10 && !$cover,
            'stops_promising_attack'=>$contact['aim_on_target'] && $relative[0]>=9,'handler_scores_directly'=>false,
            'physical_contact'=>$contact,'covering_player_ids'=>$cover,'source_shot_event_id'=>$shot['event_id']);
        $d=SpatialMisconductDecision::handball($f,count($s['cards'][$handler->id]??array()));
        if($d['card']==='fair')return false;
        $id=$m->id.':handball:'.(++$s['incident_sequence']);
        $m->decisionIncident=array('incident_id'=>$id,'source_event_id'=>$shot['event_id'],'possession_context_event_id'=>$shot['event_id'],
            'minute'=>$m->minute,'offender_id'=>$handler->id,'victim_id'=>$shooter->id,'offender_team_id'=>$handler->team->id,
            'victim_team_id'=>$shooter->team->id,'action'=>'handball_after_shot','handball_facts'=>$f,
            'zone'=>DiscretePitchState::zone($m,$shooter->team->id,$contact['contact_cell']),'zone_reference_team_id'=>$shooter->team->id,
            'offence'=>$d['offence'],'card_offence'=>$d['offence'],'initial_card_decision'=>$d['card'],'final_card_decision'=>$d['card'],
            'original_decision'=>$d['restart'],'final_decision'=>$d['restart'],'restart'=>$d['restart'],
            'original_adjudication'=>$d,'final_adjudication'=>$d,'prior_cautions'=>$s['cards'][$handler->id]??array(),
            'adjudication_facts_available'=>true,'physical_detail_available'=>true,'physical_detail_model'=>'discrete_ball_body_contact_v1',
            'ruleset'=>SpatialRuleDecision::RULESET);
        $handler->setFoulsCommitted($handler->getFoulsCommitted()+1);
        $foul=$this->event($m,'foul',$handler->team,array('actor'=>$handler,'offender'=>$handler,'fouled'=>$shooter),$d['restart'],array('v21_cause_event_id'=>$shot['event_id']));
        $m->decisionIncident['foul_event_id']=$foul['event_id'];
        $card=$this->incidentCard($m,$handler,$shooter,$d,$id);if($card)$m->decisionIncident['final_card_event_id']=$card['event_id'];
        if((int)getConfig('sim_var_enabled',1)===1 && !empty($f['referee_observation_conflict']))foreach(array('direct_red','penalty') as $subject) {
            if(($subject==='direct_red' && $d['card']!=='red') || ($subject==='penalty' && $d['restart']!=='penalty'))continue;
            $review=SpatialRuleDecision::review(array('review_type'=>$subject,'physical_decision'=>$d,'facts'=>$f),$d);
            $m->decisionIncident['review_type']=$subject;$m->decisionIncident['reviews'][]=$review;
            $this->event($m,'var_review',$shooter->team,array('offender'=>$handler,'fouled'=>$shooter),'checking',
                array('var_stage'=>'review','var_reason'=>'handball','var_subject'=>$subject));
            $this->event($m,'var_review',$shooter->team,array('offender'=>$handler,'fouled'=>$shooter),$subject==='penalty'?'penalty':'red_confirmed',array('review'=>$review,'var_reason'=>'handball','var_subject'=>$subject));
            MatchStoppageTimeService::register($m,'var',$id,55,true);
        }
        $s['incidents'][$id]=$m->decisionIncident;
        if($this->enforceMinimumPlayers($m))return true;
        if($d['restart']==='penalty')$this->penalty($m,$shooter->team,$foul['event_id']);
        else $this->restart($m,$shooter->team,'free_kick',DiscretePitchState::relative($m,$shooter->team->id,$contact['contact_cell']),$foul['event_id']);
        return true;
    }
    public function shoot(SimulationMatch $m) {
        if(!empty($m->spatialState['requires_second_touch']))return $this->passBall($m);
        $p=$m->getPlayerWithBall();$s=&$m->spatialState;$r=DiscretePitchState::relative($m,$p->team->id,$s['ball']);
        if($r[0]<7 || $p->position===PLAYER_POSITION_GOALY)return $this->passBall($m);
        $other=$this->other($m,$p->team);$keeper=$this->keeper($m,$other);$def=$this->nearest($m,$other,$s['ball'],1);
        $distance=(12-$r[0])*8+5+abs(2-$r[1])*3;
        $last=$s['last_pass'];$aerial=$last && $last['receiver_id']===$p->id && in_array($s['ball_height']??'ground',array('high','lofted'),true);
        // A close central breakaway allows a real one-cell advance by the
        // keeper before the shot. The advance and its consequence are stored.
        $keeperStart=$s['players'][$keeper->id];$keeperOwn=DiscretePitchState::relative($m,$other->id,$keeperStart);
        $rush=null;
        if($distance<=21 && $r[1]===2 && !$aerial && !$def && $keeperOwn[0]<=1) {
            $rushDraw=$this->roll(100);$rushChance=max(10,min(65,30+(int)round(($keeper->strengthTech-60)/3)));
            if($rushDraw<=$rushChance) {
                $to=DiscretePitchState::canonical($m,$other->id,array(2,2));
                DiscretePitchState::move($m,$keeper,$to,'keeper_closes_breakaway_angle',1);
                $rush=array('from'=>$keeperStart,'to'=>$s['players'][$keeper->id],'physical_draw'=>$rushDraw,'probability'=>$rushChance,
                    'reason'=>'central_breakaway_with_no_reachable_outfield_blocker');
            }
        }
        $keeperRelative=DiscretePitchState::relative($m,$p->team->id,$s['players'][$keeper->id]);
        $finishDecision=SpatialFinishDecision::resolve(array('distance_m'=>$distance,'technique'=>$p->strengthTech,
            'aerial'=>(bool)$aerial,'incoming_height'=>$s['ball_height']??'ground',
            'immediate_delivery'=>(bool)($last && $last['receiver_id']===$p->id &&
                in_array((int)$s['last_event_id'],array((int)$last['event_id'],(int)($last['receipt_event_id']??0)),true)),
            'delivery_event_id'=>$last['event_id']??null,'under_pressure'=>$def!==null,
            'keeper_cell'=>$s['players'][$keeper->id],'keeper_off_line'=>$keeperRelative[0]<=10),$this->roll());
        $header=$finishDecision['finish_type']==='header';
        if($finishDecision['control_to_ground']) {
            $s['ball_height']='ground';
            $this->event($m,'ball_control',$p->team,array('actor'=>$p),'controlled_to_ground',
                array('source_pass_event_id'=>$last['event_id'],'incoming_ball_height'=>$last['height'],'ball_height'=>'ground','body_part'=>'not_resolved'),false);
        }
        if($finishDecision['selection']==='half_volley') {
            $s['ball_height']='bounce';
            $this->event($m,'ball_control',$p->team,array('actor'=>$p),'bounce_before_half_volley',
                array('source_pass_event_id'=>$last['event_id'],'incoming_ball_height'=>$last['height'],
                    'ball_height'=>'bounce','finish_decision'=>$finishDecision),false);
        }
        $finish=$finishDecision['finish_type'];
        $finishSkill=$p->preparedSkill($header?'ga_kopfballspiel':($distance>23?'ga_abschluss_distanz':'ga_abschluss'),(int)$p->strengthTech);
        $onTarget=max(24,min(74,50+(int)round(($finishSkill-68)/2.5)-($distance>25?12:0)+$finishDecision['accuracy_delta']));
        $goalPct=max(5,min(85,SpatialModelProfile::shotGoalProbability($p->strength,$keeper->strength,$distance)+$finishDecision['conversion_delta']));
        if($rush && $finishDecision['selection']!=='chip') {
            $oneOnOne=PlayerAttributeSimulationBridge::goalkeeperSkill($keeper,'eins_gegen_eins',(int)$keeper->strength);
            $adjustment=(int)round(max(-4,min(4,($oneOnOne-$keeper->strength)*.12)));
            $goalPct=max(5,$goalPct-5-$adjustment);
        }
        if($header && $distance>18)$goalPct=max(3,(int)round($goalPct*0.35));
        $blockPercent=0;
        if($def) {
            $blockPercent=SpatialModelProfile::REACHABLE_SHOT_BLOCK_PERCENT;
            $allNearby=array_filter($this->all($m,$other,true),function($d)use($m,$s){
                return DiscretePitchState::distance($m->spatialState['players'][$d->id],$s['ball'])<=1;
            });
            if(count($allNearby)>=2)$blockPercent+=(count($allNearby)-1)*12;
            $blockPercent=min(55,$blockPercent);
        }
        $flight=SpatialShotFlight::resolve(array('technique'=>$finishDecision['finish_technique'],'accuracy_percent'=>$onTarget,
            'player_technique'=>$p->strengthTech,'keeper_lateral_cell'=>$keeperRelative[1],'keeper_strength'=>$keeper->strength),
            array('side'=>$this->roll(),'height'=>$this->roll(),'horizontal_error'=>$this->roll(),'vertical_error'=>$this->roll()));
        $goalPct=max(5,min(88,$goalPct+$flight['keeper']['conversion_delta']));
        $openPlayScale=function_exists('getConfig')?(int)getConfig('sim_open_play_goal_scale_pct',85):85;
        $goalScaleFactor=max(0.75,min(1.5,$openPlayScale/75.0));
        $venueAdjustment=empty($s['pending_direct_free_kick_event_id'])
            ?SpatialModelProfile::finishingVenueAdjustment($m,$p->team,(int)$s['action_ordinal']):0;
        $goalPct=max(8,min(94,(int)round($goalPct*$goalScaleFactor)+$venueAdjustment));
        $roll=$this->roll(100);$out=$def && $roll<=$blockPercent?'blocked':
            ($flight['execution']['inside_goal_frame']?'on_target':$flight['execution']['miss']);
        if($out==='blocked')DiscretePitchState::move($m,$def,$s['ball'],'shot_block_attempt',1);
        if($out==='on_target'){
            $conversionDraw=$this->roll(100);
            $out=!$flight['keeper']['physically_reachable'] || $conversionDraw<=$goalPct?'goal':'saved';
        }
        $lineDef=null;$lineFacts=null;
        if($out==='goal' && $this->roll(100)<=4) {
            $line=DiscretePitchState::canonical($m,$p->team->id,array(12,2));
            $lineDef=$this->nearest($m,$other,$line,1);
            if($lineDef) {
                $lineFacts=array('whole_ball_crossed'=>true,'between_posts'=>true,'under_crossbar'=>true,
                    'clearer_id'=>$lineDef->id,'clearance_cell'=>$m->spatialState['players'][$lineDef->id],
                    'goal_line_cell'=>$line,'units'=>'discrete_goal_plane','resolved_before_goal_decision'=>true);
            }
        }
        $parryRoll=$out==='saved'?$this->roll(100):null;
        $handling=PlayerAttributeSimulationBridge::goalkeeperSkill($keeper,'fangtechnik',(int)$keeper->strengthTech);
        $parryThreshold=max(8,min(40,18+(int)round((70-$handling)/4)+($distance<=13?7:0)
            +(in_array($finishDecision['selection'],array('volley','half_volley','direct'),true)?5:0)));
        $parried=$out==='saved' && $parryRoll<=$parryThreshold;
        $blockContact=null;
        if($out==='blocked')$blockContact=SpatialBlockContact::resolve($s['ball'],$s['players'][$def->id],
            DiscretePitchState::canonical($m,$p->team->id,array(12,2)),
            DiscretePitchState::canonical($m,$p->team->id,array(13,$this->lateralChoice($r[1],0,4))),
            $flight['execution']['inside_goal_frame'],$this->roll(),$this->roll(),$this->roll());
        $flags=array('finish_type'=>$finish,'finish_control'=>$finishDecision['finish_control'],
            'finish_technique'=>$finishDecision['finish_technique'],'finish_decision'=>$finishDecision,'shot_distance_m'=>$distance,
            'chance_quality'=>max(5,min(90,85-$distance*2)),'inside_box'=>DiscretePitchState::insideArea($m,$p->team->id,$s['ball']),
            'ball_height'=>$finishDecision['selection']==='half_volley'?'bounce':($aerial && !$finishDecision['control_to_ground']?$last['height']:'ground'),
            'body_part'=>$header?'head':'foot','frame_part'=>$flight['execution']['frame_part']??null,'keeper_action'=>$out==='saved'?($parried?'parry':'catch'):null,'is_key_event'=>true);
        $flags['shot_flight']=$flight;
        $rebound=$s['rebound_finish_source']??null;
        unset($s['rebound_finish_source']);
        if ($rebound && $rebound['winner_id']===(int)$p->id && $rebound['recovery_event_id']===(int)($s['last_event_id']??0)) {
            $flags['direct_rebound_finish']=true;
            $flags['rebound_source']=$rebound['source'];
            $flags['rebound_shot_event_id']=$rebound['shot_event_id'];
            $flags['goal_flavor']='rebound';
        }
        if(!empty($s['pending_direct_free_kick_event_id'])) {
            $flags['direct_free_kick']=true;$flags['restart_event_id']=$s['pending_direct_free_kick_event_id'];
            unset($s['pending_direct_free_kick_event_id']);
        }
        $flags['released_by_id']=(int)$p->id;$flags['shot_origin_cell']=$s['ball'];
        // Only continuous control by this shooter can link a preceding trick.
        // A pass, restart or another player's ball contact terminates the scan.
        foreach(array_reverse(StandardMatchEventService::physicalHistory($m)) as $prior) {
            if((int)$prior['minute']!==(int)$m->minute)break;
            if($prior['event_type']==='ball_carry' && (int)($prior['roles']['actor']['id']??0)===$p->id)continue;
            if($prior['event_type']==='dribble_completed' && (int)($prior['roles']['winner']['id']??0)===$p->id
                && !empty($prior['flags']['dribble_resolution']['succeeded'])) {
                $flags['after_trick']=!empty($prior['flags']['after_trick']);$flags['dribble_event_id']=$prior['event_id'];
                $flags['preceding_dribble_resolution']=$prior['flags']['dribble_resolution'];
            }
            break;
        }
        if ($rush) {
            $flags['keeper_rush_resolution']=$rush;
            $flags['one_vs_one']=true;
        }
        if($out==='saved')$flags['keeper_save_resolution']=array('shot_origin_cell'=>$s['ball'],'contact_cell'=>$s['players'][$keeper->id],
            'response'=>$parried?'deflection':'secure_control','reaction_context'=>$distance<=13?'close_range':'ordinary',
            'incoming_finish'=>$finishDecision['selection'],'handling_draw'=>$parryRoll,'parry_threshold'=>$parryThreshold,
            'goalkeeper_technique'=>$handling,'rush'=>$rush,'goal_plane_contact'=>$flight['execution'],
            'parade_action'=>$flight['execution']['height']==='low'?'low_save':($flight['execution']['height']==='high'?'high_reach':'standing_save'));
        $flags['shot_probability']=array('on_target_percent'=>$onTarget,'goal_given_on_target_percent'=>$goalPct,
            'shooter_strength'=>$p->strength,'goalkeeper_strength'=>$keeper->strength,'home_finishing_adjustment_pp'=>$venueAdjustment,
            'profile'=>SpatialModelProfile::NAME);
        if($blockContact)$flags['block_contact']=$blockContact;
        // A wide attempt crosses the end line outside the modelled goal mouth.
        // This is a discrete outcome location, not measured shot tracking or a
        // newly sampled aim. In particular it consumes no gameplay RNG.
        $terminalRelative=$out==='wide'?array(13,$flight['execution']['x']<0?0:4):($out==='over'?array(13,2):array(12,2));
        $terminal=DiscretePitchState::canonical($m,$p->team->id,$terminalRelative);
        if($blockContact)$terminal=$blockContact['intended_target_cell'];
        $flags['shot_path']=DiscretePitchState::route($s['ball'],$terminal);
        $contactCell=$out==='blocked'?$s['players'][$def->id]:($out==='saved'?$s['players'][$keeper->id]:$terminal);
        $flags['shot_resolution']=array('source_cell'=>$s['ball'],'goal_plane_cell'=>DiscretePitchState::canonical($m,$p->team->id,array(12,2)),
            'contact_cell'=>$contactCell,'traversed_route'=>DiscretePitchState::route($s['ball'],$contactCell),'outcome'=>$out,
            'terminal_cell'=>$contactCell,'location_precision'=>'discrete_outcome_cell',
            'intended_aim_recorded'=>true,'aim_model'=>SpatialShotFlight::MODEL,
            'between_posts'=>abs($flight['execution']['x'])<=1,'under_crossbar'=>$flight['execution']['z']<=1);
        if($blockContact)$flags['shot_resolution']['intended_aim_recorded']=true;
        if($lineFacts){$flags['goal_line_facts']=$lineFacts;$flags['goal_line_decision']=$out==='goal'?'goal':'no_goal';}
        $roles=array('actor'=>$p,'shooter'=>$p,'goalkeeper'=>$keeper);if($def)$roles['defender']=$def;
        if (!empty($flags['direct_rebound_finish'])) {
            $priorShooter=DiscretePitchState::players($m)[$rebound['shooter_id']]??null;
            if ($priorShooter && $priorShooter->team===$p->team) $roles['creator']=$priorShooter;
        }
        if($last && $last['receiver_id']===$p->id){
            $active=DiscretePitchState::players($m);
            if(isset($active[$last['passer_id']]) && $active[$last['passer_id']]->team->id===$p->team->id) {
                $roles['assist']=$active[$last['passer_id']];$flags['assist_type']=$last['type'];
                $flags['delivery_event_id']=(int)$last['event_id'];
                $originator=$active[$last['originator_id']??0]??null;
                if ($originator && $originator->team===$p->team && $originator->id!==$p->id && $originator->id!==$roles['assist']->id) {
                    $roles['creator']=$roles['assist'];
                    $roles['originator']=$originator;
                    $flags['combination_start_side']=$last['originator_side']??null;
                }
                foreach(array_reverse(StandardMatchEventService::physicalHistory($m)) as $delivery) {
                    if((int)$delivery['event_id']!==(int)$last['event_id'])continue;
                    $flags['delivery_event_type']=$delivery['event_type'];
                    $flags['origin_event_type']=$last['type']==='throw_in'?'throw_in':$delivery['event_type'];break;
                }
            }
        }
        $m->setPlayerWithBall(null,'shot_ball_release');
        if($lineFacts) {
            // Publish the actual attempt BEFORE checking/adjudication; no review
            // observation inserted ahead of its as-yet unseen triggering shot.
            unset($flags['goal_line_decision']);$flags['shot_origin_cell']=$s['ball'];
            $p->setShoots($p->getShoots()+1);$p->setShotsOnTarget($p->getShotsOnTarget()+1);
            $attempt=$this->event($m,'shot',$p->team,$roles,'goal_line_pending',$flags);
            $s['ball']=$lineFacts['goal_line_cell'];$m->setPlayerWithBall(null,'goal_line_review_ball_free');
            $reviewFlags=array('goal_line_facts'=>$lineFacts,'v21_cause_event_id'=>$attempt['event_id'],'shot_event_id'=>$attempt['event_id']);
            $this->event($m,'goal_line_review',$p->team,$roles,'checking',$reviewFlags);
            $resolved=$this->event($m,'goal_line_review',$p->team,$roles,'goal',$reviewFlags);
            $s['last_pass']=null;
            $p->setGoals($p->getGoals()+1);$p->team->setGoals($p->team->getGoals()+1);$roles['scorer']=$p;
            if(isset($roles['assist']))$roles['assist']->setAssists($roles['assist']->getAssists()+1);
            $flags['counts_as_new_shot']=false;$flags['shot_event_id']=$attempt['event_id'];$flags['v21_cause_event_id']=$resolved['event_id'];
            unset($flags['released_by_id']);
            $goal=$this->event($m,'goal',$p->team,$roles,'goal',$flags);
            $this->restart($m,$other,'kickoff_after_goal',array(6,2),$goal['event_id']);return true;
        }
        $p->setShoots($p->getShoots()+1);if(in_array($out,array('goal','saved','goal_line_clearance'),true))$p->setShotsOnTarget($p->getShotsOnTarget()+1);
        if($out==='goal'){$p->setGoals($p->getGoals()+1);$p->team->setGoals($p->team->getGoals()+1);$roles['scorer']=$p;
            if(isset($roles['assist']))$roles['assist']->setAssists($roles['assist']->getAssists()+1);}
        if($out==='goal' && (int)getConfig('sim_var_enabled',1)===1)$flags['var_routine_check']=SpatialVarVisibility::goal($last['offside_facts']??array(),(int)$s['action_ordinal']);
        $e=$this->event($m,$out==='goal'?'goal':'shot',$p->team,$roles,$out,$flags);
        $s['last_pass']=null;
        if($out==='goal'){
            if(!empty($flags['var_routine_check']['public_review'])) {
                $savedIncident=$m->decisionIncident;
                $m->decisionIncident=array('incident_id'=>$m->id.':goal_review:'.$e['event_id'],'source_event_id'=>$e['event_id'],
                    'minute'=>$m->minute,'offender_id'=>0,'victim_id'=>$p->id,'zone'=>$m->zone,'zone_reference_team_id'=>$p->team->id,
                    'review_type'=>'goal','original_decision'=>'goal','final_decision'=>'goal','restart'=>'kickoff_after_goal',
                    'verified_goal_facts'=>array('offside'=>$last['offside_facts'],'whole_ball_crossed'=>true),'ruleset'=>SpatialRuleDecision::RULESET);
                $reviewRoles=array('actor'=>$p,'shooter'=>$p,'scorer'=>$p)+array_intersect_key($roles,array('assist'=>true,'goalkeeper'=>true));
                $this->event($m,'var_review',$p->team,$reviewRoles,'checking',array('var_reason'=>'offside','var_stage'=>'review'));
                $this->event($m,'var_review',$p->team,$reviewRoles,'confirmed',array('var_decision'=>'confirmed','var_reason'=>'offside'));
                MatchStoppageTimeService::register($m,'var','goal:'.$e['event_id'],55,true);$m->decisionIncident=$savedIncident;
            }
            $this->restart($m,$other,'kickoff_after_goal',array(6,2),$e['event_id']);return true;
        }
        if($out==='goal_line_clearance')return $this->corner($m,$p->team,$lineDef,$e['event_id']);
        if($out==='blocked') {
            $def->setBlockedShots($def->getBlockedShots()+1);
            if($blockContact['body_part']==='arm' && $this->handballAfterShot($m,$p,$def,$e))return false;
            // The contact resolution determines the departing ball, not a
            // separate category draw for an editorial corner label.
            $departure=$blockContact['departure'];
            if($departure['outcome']==='goal_line_out') {
                if($departure['attacking_goal_line_crossed'])return $this->corner($m,$p->team,$def,$e['event_id'],$departure);
                return $this->restart($m,$p->team,'goal_kick',array(1,2),$e['event_id']);
            }
            if($departure['outcome']==='touchline_out')return $this->clearToTouchline($m,$def,$e['event_id'],$departure);
            $s['ball']=$departure['terminal_cell'];$s['ball_height']='ground';
            $m->setPlayerWithBall(null,'shot_block_loose_ball');
            return $this->looseBallRace($m,$e['event_id'],'blocked_shot',max(3,$departure['range_cells']));
        } elseif($out==='saved') {
            if($parried) {
                $keeper->setSaves($keeper->getSaves()+1);
                if($parryRoll<=intdiv($parryThreshold,2)) {
                    $parry=$this->event($m,'goalkeeper_parry',$other,array('actor'=>$keeper,'goalkeeper'=>$keeper),'over_goal_line',
                        array('v21_cause_event_id'=>$e['event_id'],'parry_resolution'=>array('contact_cell'=>$s['players'][$keeper->id],'physical_draw'=>$parryRoll,'outcome'=>'over_goal_line')));
                    return $this->corner($m,$p->team,$keeper,$parry['event_id']);
                }
                $rebound=DiscretePitchState::canonical($m,$p->team->id,array(11,$this->lateralChoice($r[1],1,3)));
                $s['ball']=$rebound;$s['ball_height']='ground';$m->setPlayerWithBall(null,'goalkeeper_parry_loose_ball');
                $this->event($m,'goalkeeper_parry',$other,array('actor'=>$keeper,'goalkeeper'=>$keeper),'loose_ball',
                    array('v21_cause_event_id'=>$e['event_id'],'parry_route'=>DiscretePitchState::route($s['players'][$keeper->id],$rebound)));
                return $this->looseBallRace($m,$e['event_id']);
            }
            $keeper->setSaves($keeper->getSaves()+1);$s['ball']=$s['players'][$keeper->id];$m->setPlayerWithBall($keeper,'goalkeeper_save_control');
            $this->event($m,'goalkeeper_control',$other,array('actor'=>$keeper,'goalkeeper'=>$keeper),'caught',array('v21_cause_event_id'=>$e['event_id']));
        } else $this->restart($m,$other,'goal_kick',array(0,2),$e['event_id']);
        return false;
    }
    private function clearToTouchline(SimulationMatch $m,SimulationPlayer $last,$cause,?array $departure=null) {
        $s=&$m->spatialState;$from=$s['ball'];$out=array($from[0],$this->lateralChoice($from[1],-1,5));
        $route=$departure?$departure['traversed_route']:DiscretePitchState::route($from,$out);
        if($departure)$out=$departure['terminal_cell'];
        $edge=$route[count($route)-2];$other=$this->other($m,$last->team);
        $s['ball']=$out;$m->setPlayerWithBall(null,'defensive_clearance_over_touchline');$s['last_pass']=null;$s['ball_height']='ground';
        $e=$this->event($m,'pass_out',$last->team,array('actor'=>$last,'last_touch_player'=>$last),'touchline',
            array('v21_cause_event_id'=>$cause,'defensive_clearance'=>array('contact_cell'=>$from,'out_cell'=>$out,'route'=>$route),
                'last_touch_player_id'=>$last->id,'restart_team_id'=>$other->id,'ball_in_play'=>false));
        return $this->restart($m,$other,'throw_in',DiscretePitchState::relative($m,$other->id,$edge),$e['event_id']);
    }
    private function looseBallRace(SimulationMatch $m,$cause,$kind='parried_shot',$reachCells=3) {
        $s=&$m->spatialState;$target=$s['ball'];$candidates=array();
        foreach($this->all($m,null,true) as $p) {
            $d=DiscretePitchState::distance($s['players'][$p->id],$target);
            // Three cells within the logical action interval, no invented runs.
            if($d>$reachCells)continue;
            $speed=max(20,min(99,$p->preparedSkill('ga_schnelligkeit',(int)($p->globalAttributes['ga_schnelligkeit']??$p->strength))));
            $candidates[]=array('player'=>$p,'from'=>$s['players'][$p->id],'distance'=>$d,'speed'=>$speed,
                'arrival_units'=>round($d/(0.65+$speed/100),6));
        }
        usort($candidates,function($a,$b){return $a['arrival_units']<=>$b['arrival_units']?:$a['player']->id<=>$b['player']->id;});
        if(!$candidates)throw new LogicException('No physically reachable player for parried ball');
        $fastest=$candidates[0]['arrival_units'];
        $tiedByTeam=[];
        foreach ($candidates as $candidate) {
            if ($candidate['arrival_units']!==$fastest) break;
            $tiedByTeam[$candidate['player']->team->id][]=$candidate;
        }
        // Equal arrivals between teams must not go to the lower database ID.
        $tiedTeams=array_values($tiedByTeam);
        $winningTies=count($tiedTeams)>1?$this->pick($tiedTeams):$tiedTeams[0];
        $win=$winningTies[$s['tick']%count($winningTies)];
        $winner=$win['player'];$opponent=null;
        foreach($candidates as $c)if($c['player']->team->id!==$winner->team->id){$opponent=$c;break;}
        DiscretePitchState::move($m,$winner,$target,'race_to_'.$kind,$reachCells);
        $m->setPlayerWithBall($winner,'race_winner_controls_'.$kind);
        $sourceShot=null;
        foreach (array_reverse(StandardMatchEventService::physicalHistory($m)) as $prior) {
            if ((int)$prior['event_id']===(int)$cause) {$sourceShot=$prior;break;}
        }
        $attackingTeamId=(int)($sourceShot['team_id']??0);
        $flags=array('v21_cause_event_id'=>$cause,'second_ball_recovery'=>true,
            'second_ball_attack_continues'=>$attackingTeamId>0 && $attackingTeamId===(int)$winner->team->id);
        $facts=array('kind'=>$kind,'max_race_cells'=>$reachCells,'target_cell'=>$target,'winner'=>array_diff_key($win,array('player'=>true)),
            'opponent'=>$opponent?array_diff_key($opponent,array('player'=>true)):null,'timing_model'=>'distance_over_attribute_speed',
            'equal_arrival_team_ids'=>array_keys($tiedByTeam),'units'=>'discrete_action_time');
        if($opponent) {
            $loser=$opponent['player'];$route=DiscretePitchState::route($opponent['from'],$target);
            $steps=min(max(0,$opponent['distance']-1),(int)floor($win['arrival_units']*(0.65+$opponent['speed']/100)));
            DiscretePitchState::move($m,$loser,$route[$steps],'race_to_'.$kind,$reachCells);
            $recovery=$this->event($m,'sprint_duel',$winner->team,array('actor'=>$winner,'winner'=>$winner,'opponent'=>$loser,'defender'=>$loser,'loser'=>$loser),
                'sprintduell_ball_erreicht',$flags+array('race_resolution'=>$facts));
        } else $recovery=$this->event($m,'second_ball',$winner->team,array('actor'=>$winner,'winner'=>$winner),'recovered',$flags+array('race_resolution'=>$facts));
        $s['rebound_finish_source']=$flags['second_ball_attack_continues']?[
            'recovery_event_id'=>(int)$recovery['event_id'],'shot_event_id'=>(int)$cause,'source'=>$kind,
            'shooter_id'=>(int)($sourceShot['roles']['shooter']['id']??0),'winner_id'=>(int)$winner->id,
        ]:null;
        $s['last_pass']=null;$s['requires_second_touch']=false;return true;
    }
    public function corner(SimulationMatch $m,SimulationTeam $team,SimulationPlayer $last,$cause,?array $departure=null) {
        $s=&$m->spatialState;$from=$s['ball'];$side=$this->lateralChoice(DiscretePitchState::relative($m,$team->id,$from)[1],0,4);
        $line=$departure?$departure['terminal_cell']:DiscretePitchState::canonical($m,$team->id,array(13,$side));
        $s['ball']=$line;$m->setPlayerWithBall(null,'deflection_out_for_corner');
        $cornerFacts=[];
        $cornerRoles=array('last_touch_player'=>$last,'defender'=>$last);
        $active=DiscretePitchState::players($m);
        foreach (array_reverse(StandardMatchEventService::physicalHistory($m)) as $prior) {
            if ((int)$prior['event_id']!==(int)$cause) continue;
            $priorType=$prior['event_type'];
            if ($priorType==='goalkeeper_parry' && $prior['outcome']==='over_goal_line') {
                $cornerFacts['scene_category']='Parade_zur_Ecke';
                $cornerRoles['goalkeeper']=$last;
            } elseif ($priorType==='shot' && $prior['outcome']==='blocked' && !empty($departure['attacking_goal_line_crossed'])) {
                $cornerFacts['scene_category']='Schussblock_zur_Ecke';
                $cornerRoles['shooter']=$active[$prior['roles']['shooter']['id']??0]??null;
            } elseif ($priorType==='defensive_action' && $prior['outcome']==='pass_deflected'
                && !empty($prior['flags']['delivery_resolution'])) {
                $cornerFacts['scene_category']='Flankenblock_zur_Ecke';
                $cornerRoles['passer']=$active[$prior['roles']['passer']['id']??0]??null;
                $cornerRoles['receiver']=$active[$prior['roles']['receiver']['id']??0]??null;
            }
            break;
        }
        if ($cornerFacts) $cornerFacts+=['restart_type'=>'corner','exit_line'=>'goal_line','last_touch_team'=>'defending'];
        $e=$this->event($m,'corner',$team,$cornerRoles,'deflected_for_corner',
            $cornerFacts+array('last_touch_player_id'=>$last->id,'last_touch_player_name'=>$last->name,'v21_cause_event_id'=>$cause,
                'deflected_ball_route'=>$departure?$departure['traversed_route']:DiscretePitchState::route($from,$line)));
        $preferred=$side===0?$team->cornerLeftPlayer:$team->cornerRightPlayer;
        $taker=$preferred instanceof SimulationPlayer && isset($active[$preferred->id])?$preferred:
            $this->nearest($m,$team,DiscretePitchState::canonical($m,$team->id,array(12,$side)));
        DiscretePitchState::restart($m,$taker,array(12,$side),'corner');
        $target=$this->pick(array_values(array_filter($this->all($m,$team,true),function($p)use($taker){return $p->id!==$taker->id;})));
        // Set-piece movement is explicitly performed during the dead-ball interval.
        $arrivalX=$this->roll(100)<=35?12:11;$arrivalY=$this->roll(3);
        DiscretePitchState::move($m,$target,DiscretePitchState::canonical($m,$team->id,array($arrivalX,$arrivalY)),'corner_target_reposition',12);
        $s['ball']=$s['players'][$target->id];$m->setPlayerWithBall($target,'completed_corner_delivery');
        $delivery=$this->event($m,'corner',$team,array('passer'=>$taker,'receiver'=>$target),'goal_delivery',array('v21_cause_event_id'=>$e['event_id'],'assist_type'=>'cross_high','ball_height'=>'high'));
        $taker->setPassesSuccessed($taker->getPassesSuccessed()+1);
        $s['last_pass']=array('event_id'=>$delivery['event_id'],'passer_id'=>$taker->id,'receiver_id'=>$target->id,'height'=>'high','type'=>'cross_high');
        $s['ball_height']='high';
        $s['restart']=null;$s['requires_second_touch']=false;
        // A delivery can be controlled or played on before a player elects to shoot.
        if($this->roll(100)>65)return true;
        return $this->shoot($m);
    }
    public function penalty(SimulationMatch $m,SimulationTeam $team,$cause=0,$shootout=false,$ordinal=0,?SimulationPlayer $designatedShooter=null) {
        $active=DiscretePitchState::players($m);$preferred=$team->penaltyPlayer;
        $p=$designatedShooter??($preferred instanceof SimulationPlayer && isset($active[$preferred->id])?$preferred:null);
        if(!$p){$choices=$this->all($m,$team,true);usort($choices,function($a,$b){return $b->strengthTech<=>$a->strengthTech?:$a->id<=>$b->id;});$p=reset($choices);}
        $keeper=$this->keeper($m,$this->other($m,$team));
        if(!$shootout)DiscretePitchState::restart($m,$p,array(11,2),'penalty');
        else {
            $s=&$m->spatialState;$s['tick']++;$s['movements']=array();$goalX=$s['shootout']['goal_x'];
            foreach($this->all($m) as $waiting) {
                $cell=array(6,2);
                if($waiting->id===$p->id)$cell=array($goalX===12?11:1,2);
                elseif($waiting->id===$keeper->id)$cell=array($goalX,2);
                elseif($waiting->position===PLAYER_POSITION_GOALY)$cell=array($goalX,4);
                DiscretePitchState::move($m,$waiting,$cell,'dead_ball_reposition:shootout',12);
            }
            $s['ball']=$s['players'][$p->id];$m->setPlayerWithBall($p,'shootout_penalty_setup');
        }
        $penaltyFlight=SpatialShotFlight::resolve(array('technique'=>'placed','accuracy_percent'=>90,
            'player_technique'=>$p->strengthTech,'keeper_lateral_cell'=>2,'keeper_strength'=>$keeper->strength),
            array('side'=>$this->roll(),'height'=>$this->roll(),'horizontal_error'=>$this->roll(),'vertical_error'=>$this->roll()));
        $conversion=max(55,min(92,80+(int)round(($p->strengthTech-$keeper->strength)/5)+$penaltyFlight['keeper']['conversion_delta']));
        $penaltyDraw=$this->roll(100);
        $goal=$penaltyFlight['execution']['inside_goal_frame'] && (!$penaltyFlight['keeper']['physically_reachable'] || $penaltyDraw<=$conversion);
        $outcome=$goal?'goal':($penaltyFlight['execution']['inside_goal_frame']?'saved':'wide');
        if(!$shootout){$p->setShoots($p->getShoots()+1);if($outcome!=='wide')$p->setShotsOnTarget($p->getShotsOnTarget()+1);
            if($outcome==='saved')$keeper->setSaves($keeper->getSaves()+1);}
        if($goal && !$shootout){$team->setGoals($team->getGoals()+1);$p->setGoals($p->getGoals()+1);}
        if($shootout){if($goal){if($team->id===$m->homeTeam->id)$m->shootoutHomeGoals++;else $m->shootoutGuestGoals++;}}
        $roles=array('actor'=>$p,'shooter'=>$p,'goalkeeper'=>$keeper);if($goal)$roles['scorer']=$p;
        $reviewFlags=[];
        if (!$shootout && $cause) {
            $incidentId=$m->decisionIncident['incident_id']??null;
            foreach (array_reverse(StandardMatchEventService::physicalHistory($m)) as $prior) {
                if ((int)$prior['event_id']<=(int)$cause) break;
                if ($prior['event_type']!=='var_review' || $prior['outcome']!=='penalty'
                    || $incidentId===null || ($prior['flags']['decision_incident']['incident_id']??null)!==$incidentId) continue;
                $reviewFlags=['penalty_review_confirmed'=>true,'var_reason'=>$prior['flags']['var_reason']??null,
                    'penalty_review_event_id'=>(int)$prior['event_id']];
                break;
            }
        }
        $e=$this->event($m,'penalty',$team,$roles,$outcome,$reviewFlags+
            array('shot_flight'=>$penaltyFlight,'frame_part'=>$penaltyFlight['execution']['frame_part'],
                'penalty_flavor'=>$penaltyFlight['execution']['frame_part']!==null?'aluminium':null,
                'penalty_conversion_percent'=>$conversion,'penalty_conversion_draw'=>$penaltyDraw,'v21_cause_event_id'=>$cause,'penalty_shootout'=>$shootout,'shootout_attempt'=>$ordinal,
                'shootout_goal_x'=>$shootout?$m->spatialState['shootout']['goal_x']:null,
                'shootout_score'=>array('home'=>$m->shootoutHomeGoals,'away'=>$m->shootoutGuestGoals),'finish_type'=>'penalty',
                'keeper_action'=>$outcome==='saved'?'catch':null));
        if(!$shootout) {
            if($outcome==='saved') {
                $m->spatialState['ball']=$m->spatialState['players'][$keeper->id];
                $m->setPlayerWithBall($keeper,'goalkeeper_catches_penalty');$m->spatialState['last_pass']=null;
                $this->event($m,'goalkeeper_control',$keeper->team,array('actor'=>$keeper,'goalkeeper'=>$keeper),'caught',array('v21_cause_event_id'=>$e['event_id']));
            } else $this->restart($m,$this->other($m,$team),$goal?'kickoff_after_goal':'goal_kick',$goal?array(6,2):array(0,2),$e['event_id']);
        }
        return $goal;
    }
    public function penaltyShooting(SimulationMatch $m) {
        $this->medicalReturns($m,true);
        $m->isPenaltyShootout=true;$homeId=$m->homeTeam->id;$awayId=$m->guestTeam->id;
        $taken=array($homeId=>0,$awayId=>0);$ordinal=0;$orders=array();$excluded=array();
        $equalCount=min(count($this->all($m,$m->homeTeam)),count($this->all($m,$m->guestTeam)));
        foreach(array($m->homeTeam,$m->guestTeam) as $team) {
            $list=$this->all($m,$team);usort($list,function($a,$b){return $b->strengthTech<=>$a->strengthTech?:$a->id<=>$b->id;});
            while(count($list)>$equalCount)for($i=count($list)-1;$i>=0;$i--)if($list[$i]->position!==PLAYER_POSITION_GOALY) {
                $excluded[$team->id][]=$list[$i]->id;array_splice($list,$i,1);break;
            }
            $orders[$team->id]=$list;
        }
        $first=$this->roll(2)===1?$m->homeTeam:$m->guestTeam;
        $m->spatialState['shootout']=array('goal_x'=>$this->roll(2)===1?12:0,'first_team_id'=>$first->id,
            'eligible_orders'=>array_map(function($list){return array_column($list,'id');},$orders),'excluded_to_equate'=>$excluded);
        $this->event($m,'match_boundary',$first,array(),'shootout_toss',array('shootout_decision'=>$m->spatialState['shootout']));
        for($round=0;$round<100;$round++) {
            foreach(array($first,$this->other($m,$first)) as $team) {
                $list=$orders[$team->id];$p=$list[$taken[$team->id]%count($list)];
                $this->penalty($m,$team,0,true,++$ordinal,$p);$taken[$team->id]++;
                $h=$m->shootoutHomeGoals;$a=$m->shootoutGuestGoals;
                if($round<5 && ($h>$a+max(0,5-$taken[$awayId]) || $a>$h+max(0,5-$taken[$homeId])))break 2;
                if($taken[$homeId]>=5 && $taken[$awayId]>=5 && $taken[$homeId]===$taken[$awayId] && $h!==$a)break 2;
            }
        }
        if($m->shootoutHomeGoals===$m->shootoutGuestGoals)throw new LogicException('Shootout safety limit reached without a decision');
        $m->isPenaltyShootout=false;
    }
}
