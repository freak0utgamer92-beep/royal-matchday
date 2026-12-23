<?php
/** Versioned physical state. Cells are simulation units, NOT measured coordinates. */
final class DiscretePitchState {
    const VERSION=1;
    const LENGTH=12;
    const WIDTH=4;
    public static function players(SimulationMatch $m,$includeUnavailable=false) {
        $out=array();foreach(array($m->homeTeam,$m->guestTeam) as $t)
            foreach($t->positionsAndPlayers as $line)foreach($line as $p)if($p instanceof SimulationPlayer && ($includeUnavailable || $m->isPenaltyShootout || !$p->medicalAbsence))$out[(int)$p->id]=$p;
        ksort($out);return $out;
    }
    public static function direction(SimulationMatch $m,$teamId) {
        $sign=(int)$teamId===(int)$m->homeTeam->id?1:-1;
        if(($m->v21PrematchDecision['home_direction']??'')==='von rechts nach links')$sign=-$sign;
        $period=MatchClockService::snapshot($m)['period'];
        if(strpos($period,'extra_')===0 && !empty($m->spatialState['extra_time_toss'])) {
            $sign=$m->spatialState['extra_time_toss']['home_direction_sign']*((int)$teamId===(int)$m->homeTeam->id?1:-1);
            return in_array($period,array('extra_second','extra_second_added'),true)?-$sign:$sign;
        }
        return in_array($period,array('second','second_added','extra_second','extra_second_added'),true)?-$sign:$sign;
    }
    public static function relative(SimulationMatch $m,$teamId,array $cell) {
        return self::direction($m,$teamId)>0?$cell:array(self::LENGTH-$cell[0],self::WIDTH-$cell[1]);
    }
    public static function canonical(SimulationMatch $m,$teamId,array $cell){return self::relative($m,$teamId,$cell);}
    public static function zone(SimulationMatch $m,$teamId,array $cell) {
        $c=self::relative($m,$teamId,$cell);
        return ($c[0]<=4?'D':($c[0]<=8?'M':'A')).($c[1]<=1?'L':($c[1]>=3?'R':'M'));
    }
    public static function insideArea(SimulationMatch $m,$attackTeam,array $cell) {
        // Column 10 has an estimated central shot distance of 21m: outside.
        // Only the two goal-near discrete columns can represent the area.
        $c=self::relative($m,$attackTeam,$cell);return $c[0]>=11 && $c[1]>=1 && $c[1]<=3;
    }
    public static function distance(array $a,array $b){return max(abs($a[0]-$b[0]),abs($a[1]-$b[1]));}
    /** Snapshot before movement; supporting players recover towards an onside
     * lane at the same one-cell speed as every other open-play movement. */
    public static function supportLine(SimulationMatch $m,$teamId,array $ball,array $positions) {
        $opponents=array();foreach(self::players($m) as $p)if((int)$p->team->id!==(int)$teamId)
            $opponents[]=self::relative($m,$teamId,$positions[$p->id])[0];
        rsort($opponents);
        return max(6,self::relative($m,$teamId,$ball)[0],$opponents[1]??12);
    }
    public static function route(array $a,array $b) {
        $out=array($a);while($a!==$b){$a=array($a[0]+($b[0]<=>$a[0]),$a[1]+($b[1]<=>$a[1]));$out[]=$a;}return $out;
    }
    public static function anchor(SimulationPlayer $p) {
        $x=$p->position===PLAYER_POSITION_GOALY?0:($p->position===PLAYER_POSITION_DEFENCE?3:($p->position===PLAYER_POSITION_STRIKER?9:6));
        $pos=strtoupper((string)$p->mainPosition);$y=strpos($pos,'L')!==false?0:(strpos($pos,'R')!==false?4:2);
        return array($x,$y);
    }
    public static function initialize(SimulationMatch $m) {
        if(!$m->spatialState)$m->spatialState=array('version'=>self::VERSION,'tick'=>0,'players'=>array(),'ball'=>array(6,2),
            'movements'=>array(),'period'=>null,'last_pass'=>null,'ball_height'=>'ground','requires_second_touch'=>false,
            'restart'=>null,'incident_sequence'=>0,'incidents'=>array(),
            'cards'=>array(),'last_event_id'=>0,'action_ordinal'=>0,'metrics'=>array());
        $s=&$m->spatialState;$period=MatchClockService::snapshot($m)['period'];
        $directionPeriod=self::direction($m,$m->homeTeam->id);
        if($s['period']!==null && $s['period']!==$directionPeriod) {
            foreach($s['players'] as &$cell)$cell=array(self::LENGTH-$cell[0],self::WIDTH-$cell[1]);unset($cell);
            $s['ball']=array(self::LENGTH-$s['ball'][0],self::WIDTH-$s['ball'][1]);
        }
        $s['period']=$directionPeriod;$active=self::players($m,true);
        foreach($s['players'] as $id=>$_)if(!isset($active[$id]))unset($s['players'][$id]);
        foreach($active as $id=>$p)if(!isset($s['players'][$id]))$s['players'][$id]=self::canonical($m,$p->team->id,self::anchor($p));
    }
    public static function substitution(SimulationMatch $m,SimulationSubstitution $substitution) {
        if(!$m->spatialState)return;
        $substitution->playerIn->tacticsV2Slot=$substitution->playerOut->tacticsV2Slot;
        $cell=$m->spatialState['players'][$substitution->playerOut->id]??null;
        if($cell===null)throw new LogicException('Missing outgoing player cell at substitution');
        self::initialize($m);
        // A substitution is an explicit dead-ball boundary. A delivery from
        // before this interruption cannot become an assist after resumption.
        $m->spatialState['last_pass']=null;
        self::move($m,$substitution->playerIn,$cell,'dead_ball_reposition:scheduled_substitution',12);
        $holder=$m->getPlayerWithBall();
        if($holder && $holder->id===$substitution->playerOut->id) {
            $m->setPlayerWithBall($substitution->playerIn,'scheduled_substitution_restart');
            $holder=$substitution->playerIn;
        }
        if($holder && $holder->id===$substitution->playerIn->id)$m->spatialState['ball']=$cell;
    }
    public static function move(SimulationMatch $m,SimulationPlayer $p,array $target,$reason,$maxSteps=1) {
        self::initialize($m);$s=&$m->spatialState;$old=$s['players'][$p->id];$route=self::route($old,$target);
        $new=$route[min(count($route)-1,$maxSteps)];$s['players'][$p->id]=$new;
        if($old!==$new)$s['movements'][]=array('player_id'=>(int)$p->id,'team_id'=>(int)$p->team->id,'from'=>$old,'to'=>$new,
            'route'=>array_slice($route,0,$maxSteps+1),'reason'=>$reason,'tick'=>$s['tick']);
        return $new;
    }
    public static function step(SimulationMatch $m) {
        self::initialize($m);$s=&$m->spatialState;$s['tick']++;$s['action_ordinal']++;$s['movements']=array();
        $holder=$m->getPlayerWithBall();$ball=$s['ball'];
        $supportLine=$holder?self::supportLine($m,$holder->team->id,$ball,$s['players']):12;
        $profiles=array();foreach(array($m->homeTeam,$m->guestTeam) as $team)
            $profiles[$team->id]=MatchBehaviorService::getProfile($m,$team,$team->id===$m->homeTeam->id?$m->guestTeam:$m->homeTeam);
        $s['effective_behavior_profiles']=$profiles;
        foreach(self::players($m) as $p) {
            if($holder && $p->id===$holder->id)continue;
            $a=self::anchor($p);$relBall=self::relative($m,$p->team->id,$ball);
            if($p->position===PLAYER_POSITION_GOALY)$a=TacticsV2Service::shape($m,$p,array($relBall[0]<=3?1:0,2),$holder && $holder->team->id===$p->team->id,$relBall);
            else {
                $own=$holder && $holder->team->id===$p->team->id;
                $profile=$profiles[$p->team->id];$modern=TacticsV2Service::team($p->team);$offensive=$modern?50:(int)($p->team->offensive??50);
                $depth=max(-1,min(1,(int)round(($offensive-50)/30)));
                if(!$own && !$modern)$depth+=($p->team->tacticDef==='high_line'?1:($p->team->tacticDef==='deep_line'?-1:0));
                if(!$own && !$modern && $p->team->tacticDef==='offside_trap' && $p->position===PLAYER_POSITION_DEFENCE)$depth++;
                if($own && !$modern && $p->team->tacticMid==='overload' && $p->position===PLAYER_POSITION_MIDFIELD)$depth++;
                $management=$own?(int)$profile['box_commitment']:-(int)$profile['rest_defense'];
                $a[0]=max(1,min(11,(int)round($a[0]+($relBall[0]-6)*0.55+($own?1:-1)+$depth+$management)));
                $width=$profile[$own?'attacking_width':'defensive_width'];
                if($width==='narrow')$a[1]=max(1,min(3,$a[1]));
                elseif($width==='wide' && $a[1]!==2)$a[1]=$a[1]<2?0:4;
                $a[1]=max(0,min(4,(int)round(($a[1]*2+$relBall[1])/3)));
                $press=$relBall[0]<=4?$p->team->pressDef:($relBall[0]<=8?$p->team->pressMid:$p->team->pressAtt);
                if(!$own && !$modern && (int)$press>=2) {
                    $a[0]=max(1,min(11,$a[0]+($relBall[0]<=>$a[0])));
                    $a[1]=max(0,min(4,$a[1]+($relBall[1]<=>$a[1])));
                }
                if(!$own && $p->team->tacticDef==='man_marking') {
                    $nearest=null;$distance=4;
                    foreach(self::players($m) as $opponent)if($opponent->team->id!==$p->team->id && $opponent->position!==PLAYER_POSITION_GOALY) {
                        $d=self::distance($s['players'][$p->id],$s['players'][$opponent->id]);
                        if($d<$distance){$distance=$d;$nearest=self::relative($m,$p->team->id,$s['players'][$opponent->id]);}
                    }
                    if($nearest)$a=$nearest;
                }
                $a=TacticsV2Service::shape($m,$p,$a,$own,$relBall);
                if($own) {
                    $runner=TacticsV2Service::player($p);
                    $runInstruction=$runner['instructions']['runs']??'';
                    $depthRun=$p->position===PLAYER_POSITION_STRIKER
                        && !in_array($runInstruction,array('hold','come_short'),true) && ($runner['intent']['run']??0)>=0;
                    $carrierProgress=$relBall[0];
                    // Advancing runners can cross the line one step early on a
                    // committed run. Adjudication still uses the positions at release.
                    if($depthRun && $carrierProgress>=4 && $carrierProgress<$supportLine && $supportLine<12
                        && ($s['tick']+3*(int)($p->tacticsV2Slot??$p->id))%8 < (($runner['intent']['run']??0)>0?4:2)) {
                        $a[0]=$supportLine+1;
                    } else {
                        $a[0]=min($a[0],$supportLine);
                    }
                }
            }
            self::move($m,$p,self::canonical($m,$p->team->id,$a),$p->position===PLAYER_POSITION_GOALY?'goalkeeper_positioning':'team_shape',1);
        }
        if($holder && isset($s['players'][$holder->id]))$m->zone=self::zone($m,$holder->team->id,$ball);
    }
    public static function restart(SimulationMatch $m,SimulationPlayer $taker,array $relativeCell,$kind) {
        self::initialize($m);$s=&$m->spatialState;$target=self::canonical($m,$taker->team->id,$relativeCell);
        $s['tick']++;$s['movements']=array();
        // Dead-ball repositioning is explicit; it is not an open-play run or pass.
        $kickoff=strpos($kind,'kickoff')!==false;
        $quickReceiver=null;
        if ($kind==='throw_in') {
            $players=self::players($m);
            foreach ($players as $candidate) {
                if ($candidate->team!==$taker->team || $candidate->id===$taker->id || $candidate->position===PLAYER_POSITION_GOALY) continue;
                $position=$s['players'][$candidate->id];
                $distance=self::distance($position,$target);
                if ($distance<1 || $distance>2 || self::relative($m,$taker->team->id,$position)[0]<=$relativeCell[0]) continue;
                foreach ($players as $defender) {
                    if ($defender->team!==$taker->team && self::distance($s['players'][$defender->id],$position)<=1) continue 2;
                }
                $quickReceiver=(int)$candidate->id;
                break;
            }
        }
        $s['throw_in_quick_receiver']=$quickReceiver;
        foreach($quickReceiver===null?self::players($m):array() as $p) {
            $anchor=self::anchor($p);
            if($kickoff)$anchor[0]=min($anchor[0],$p->team->id===$taker->team->id?5:4);
            self::move($m,$p,self::canonical($m,$p->team->id,$anchor),'dead_ball_reposition:'.$kind,12);
        }
        self::move($m,$taker,$target,'restart_taker:'.$kind,12);
        if($kind==='throw_in') {
            $option=null;$distance=PHP_INT_MAX;
            foreach(self::players($m) as $p)if($p->team->id===$taker->team->id && $p->id!==$taker->id && $p->position!==PLAYER_POSITION_GOALY) {
                $d=self::distance($s['players'][$p->id],$target);if($d<$distance){$option=$p;$distance=$d;}
            }
            if($option && $distance>2) {
                $r=self::relative($m,$taker->team->id,$target);$receive=array(max(1,min(11,$r[0]-1)),$r[1]===0?1:3);
                self::move($m,$option,self::canonical($m,$taker->team->id,$receive),'dead_ball_reposition:throw_in_option',12);
            }
        }
        $s['ball']=$target;$m->setPlayerWithBall($taker,$kind);$m->zone=self::zone($m,$taker->team->id,$target);
        $s['last_pass']=null;$s['ball_height']='ground';$s['requires_second_touch']=in_array($kind,array('throw_in','indirect_free_kick'),true);$s['restart']=$kind;
    }
    public static function snapshot(SimulationMatch $m,$eventId,SimulationTeam $team) {
        $s=$m->spatialState;$zone=self::zone($m,$team->id,$s['ball']);$players=array();$keepers=array();
        foreach(self::players($m) as $p) {
            if($p->position===PLAYER_POSITION_GOALY) {
                $keepers[]=array('id'=>(int)$p->id,'team_id'=>(int)$p->team->id,'cell'=>$s['players'][$p->id]);continue;
            }
            $cell=$s['players'][$p->id];$r=self::relative($m,$team->id,$cell);
            $players[]=array('id'=>(int)$p->id,'name'=>$p->name,'team_id'=>(int)$p->team->id,'position'=>$p->mainPosition,
                'cell'=>$cell,'x'=>$cell[0],'y'=>$cell[1],'canonical_zone'=>self::zone($m,$team->id,$cell),
                'observed_event_id'=>$eventId,'participation'=>$p->team->id===$team->id
                    ?($m->getPlayerWithBall() && $m->getPlayerWithBall()->id===$p->id?'ball_carrier':'pass_option'):'covering_defender');
        }
        $unavailable=array();foreach(self::players($m,true) as $p)if($p->medicalAbsence)$unavailable[]=array('id'=>$p->id,'team_id'=>$p->team->id,'reason'=>'medical_off_field','state'=>$p->medicalAbsence);
        return array('source'=>'physical_engine','model'=>'discrete_pitch_v1','phase'=>$m->isPenaltyShootout?'shootout':'open_play','event_id'=>$eventId,'tick'=>$s['tick'],'unavailable_players'=>$unavailable,
            'units'=>'discrete_cells_not_measured_coordinates','scene_zone'=>$zone,'ball_cell'=>$s['ball'],
            'players'=>$players,'goalkeepers'=>$keepers,'movements'=>$s['movements'],
            'interaction_region'=>array('kind'=>'ball_radius','radius_cells'=>1,'center'=>$s['ball']));
    }
}
