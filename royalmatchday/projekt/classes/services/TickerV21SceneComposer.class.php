<?php
/** V2.1 backend narration. Every clause cites a recorded event; no gameplay RNG. */
final class TickerV21SceneComposer {
    private static function playingPeriod(array $flags) {
        // Added time continues its half; it is not a restart/possession boundary.
        return preg_replace('/_added$/','',(string)($flags['clock']['period']??''));
    }
    public static function verifiedEncounter(array $scene) {
        $p=$scene['flags']['spatial_encounter']??array();
        if(($p['evidence']??'')!=='physical_positions' || empty($p['complete']) || empty($p['zone']) || !isset($p['event_id'])
            || (int)$p['event_id']!==(int)$scene['event_id'])return false;
        $seen=array();
        foreach(array('attackers'=>$scene['acting_team_id'],'defenders'=>$scene['opponent_team_id']) as $side=>$team) {
            $players=$p[$side]??array();
            $count=$scene['flags'][$side==='attackers'?'numerical_attackers':'numerical_defenders']??-1;
            if(!is_array($players) || count($players)!==(int)$count || !$players)return false;
            foreach($players as $player) {
                $id=(int)($player['id']??0);
                if(!$id || isset($seen[$id]) || empty($player['name']) || (int)($player['team_id']??0)!==(int)$team
                    || !isset($player['x'],$player['y']) || !is_numeric($player['x']) || !is_numeric($player['y'])
                    || ($player['zone']??'')!==$p['zone'] || (int)($player['observed_event_id']??0)!==(int)$scene['event_id'])return false;
                $seen[$id]=true;
            }
        }
        return true;
    }
    public static function chain(array $scene,array $history,array &$gaps=array()) {
        $index=array();foreach($history as $e)$index[(int)$e['event_id']]=$e;
        $id=(int)$scene['event_id'];$ids=array();$guard=0;
        // One causal spine, never merge unrelated branches merely because both pointers exist.
        while($id>0 && $guard++<96 && isset($index[$id]) && !isset($ids[$id])) {
            $e=$index[$id];$ids[$id]=true;
            if(!empty($e['flags']['penalty_shootout']))break;
            $cause=(int)($e['v21_cause_event_id']??0);
            $explicit=$cause>0;
            $previous=$explicit?$cause:(int)($e['previous_possession_event_id']??$e['previous_event_id']??0);
            if(!$previous)break;
            if($previous>=$id || !isset($index[$previous])) {
                $gaps[]='missing_or_nonchronological_chain_source:'.$id;break;
            }
            $p=$index[$previous];
            if(in_array($e['event_type'],array('sprint_duel','second_ball'),true) && isset($e['flags']['race_resolution']['target_cell'])) {
                foreach($index as $candidate)if($candidate['event_id']>$previous && $candidate['event_id']<$id
                    && $candidate['event_type']==='goalkeeper_parry' && $candidate['outcome']==='loose_ball'
                    && (int)($candidate['v21_cause_event_id']??$candidate['flags']['v21_cause_event_id']??0)===$previous
                    && end($candidate['flags']['parry_route'])===$e['flags']['race_resolution']['target_cell']) {
                    // The engine recorded the actual parry between the shot
                    // and race. Recover that explicit physical link; do not
                    // invent an intermediate touch from neighbouring events.
                    $previous=(int)$candidate['event_id'];$p=$candidate;$explicit=true;
                }
            }
            if(self::playingPeriod($e['flags']??array())!==self::playingPeriod($p['flags']??array())
                || abs((int)($e['minute']??0)-(int)($p['minute']??0))>3) {
                $gaps[]='rejected_time_or_period_link:'.$id.':'.$previous;break;
            }
            $sameAttack=(int)($e['attack_id']??0)>0 && (int)$e['attack_id']===(int)($p['attack_id']??0);
            $samePossession=(int)($e['possession_phase_id']??0)>0 && (int)$e['possession_phase_id']===(int)($p['possession_phase_id']??0);
            $sameTeam=(int)$e['team_id']===(int)$p['team_id'];
            $restart=$explicit && self::validRestartCause($e,$p);
            if($restart && in_array($e['event_type'],array('throw_in','free_kick','corner'),true)) {
                // Keep the actual restart cause, but never narrate an earlier
                // interrupted attack as the build-up of the new possession.
                $ids[$previous]=true;break;
            }
            $recovery=$explicit && $p['event_type']==='pass_intercepted'
                && (int)($p['ball_state']['possession_team_id']??0)===(int)$e['team_id']
                && (int)($p['ball_state']['carrier_id']??0)>0;
            if($explicit && $e['event_type']==='free_kick' && !$restart) {
                $gaps[]='rejected_wrong_restart_incident:'.$id.':'.$previous;break;
            }
            $boundary=in_array($p['event_type'],array('match_boundary','match_phase','substitution'),true);
            if(!$restart && !$recovery && ((!$sameAttack && !$samePossession) || !$sameTeam || $boundary || (!$samePossession && !empty($p['attack_end_reason'])))) {
                $gaps[]='rejected_cross_attack_link:'.$id.':'.$previous;break;
            }
            if($explicit && !$restart && !$recovery && !$sameAttack && !$samePossession)break;
            if($recovery){$ids[$previous]=true;break;}
            $id=$previous;
        }
        ksort($ids,SORT_NUMERIC);$out=array();foreach($ids as $id=>$_)$out[]=$index[$id];
        return $out;
    }
    private static function validRestartCause(array $e,array $p) {
        if($e['event_type']==='defensive_action' && $e['outcome']==='pass_deflected') {
            $path=$e['flags']['pass_path']??array();
            $passer=$e['roles']['passer']??array();$defender=$e['roles']['defender']??array();
            return ($path['outcome']??'')==='deflected' && !empty($path['source_cell'])
                && (int)($path['interceptor_id']??0)===(int)($defender['id']??0)
                && (int)($passer['id']??0)>0 && (int)$passer['id']===(int)($p['ball_state']['carrier_id']??0)
                && (int)($passer['team_id']??0)===(int)$p['team_id'] && $e['team_id']!==$p['team_id'];
        }
        if($e['event_type']==='throw_in' && $p['event_type']==='pass_out')
            return !empty($e['flags']['physical_restart']) && (int)($p['flags']['restart_team_id']??0)===(int)$e['team_id'];
        if($e['event_type']==='goalkeeper_parry' && $p['event_type']==='shot' && $p['outcome']==='saved')
            return (int)($e['roles']['goalkeeper']['id']??0)===(int)($p['roles']['goalkeeper']['id']??0);
        if($e['event_type']==='corner' && $e['outcome']==='deflected_for_corner') {
            $last=(int)($e['flags']['last_touch_player_id']??0);
            if($p['event_type']==='goalkeeper_parry' && $p['outcome']==='over_goal_line')
                return $last>0 && $last===(int)($p['roles']['goalkeeper']['id']??0) && $e['team_id']!==$p['team_id'];
            if($p['event_type']==='defensive_action' && $p['outcome']==='pass_deflected')
                return $last>0 && $last===(int)($p['roles']['defender']['id']??0) && $e['team_id']!==$p['team_id'];
        }
        if(in_array($e['event_type'],array('sprint_duel','second_ball'),true) && $p['event_type']==='goalkeeper_parry' && $p['outcome']==='loose_ball')
            return isset($p['flags']['parry_route'],$e['flags']['race_resolution']['target_cell'])
                && end($p['flags']['parry_route'])===$e['flags']['race_resolution']['target_cell'];
        if($e['event_type']==='free_kick')
            return !empty($e['flags']['decision_incident']['incident_id'])
                && $e['flags']['decision_incident']['incident_id']===($p['flags']['decision_incident']['incident_id']??null)
                && in_array($p['event_type'],array('foul','var_review'),true)
                && ((int)$e['team_id']===(int)$p['team_id'] || (int)($p['roles']['fouled']['team_id']??0)===(int)$e['team_id']);
        if((int)$e['team_id']!==(int)$p['team_id'])return false;
        if($e['event_type']==='corner')
            return (in_array($p['event_type'],array('corner','cross'),true) && in_array($p['outcome'],array('awarded','deflected_for_corner'),true))
                || ($e['outcome']==='deflected_for_corner' && $p['event_type']==='shot'
                    && (int)($e['flags']['last_touch_player_id']??0)>0
                    && in_array((int)$e['flags']['last_touch_player_id'],array((int)($p['roles']['defender']['id']??0),(int)($p['roles']['goalkeeper']['id']??0)),true))
                || (!empty($e['flags']['v21_restart_decision']) && $p['event_type']==='shot');
        if(in_array($e['event_type'],array('shot','goal'),true) && !empty($e['flags']['direct_rebound_finish']))
            return $p['event_type']==='shot' && in_array($p['outcome'],array('saved','post_on_target','post_off_target','blocked'),true);
        if(in_array($e['event_type'],array('shot','goal','penalty'),true))
            return $p['event_type']==='penalty' && $p['outcome']==='awarded';
        return false;
    }
    public static function compose(array $output,array $history,array $used=array()) {
        $s=$output['scene_context'];$s['reported_engine_event_ids']=$used;$gaps=array();$events=self::chain($s,$history,$gaps);$clauses=array();$proofs=array();
        $reviewOpening=$s['event_type']==='var_review' && ($s['event_subtype']??'')==='checking';
        $decisionOpening=$reviewOpening || in_array($s['event_type'],array('foul','yellow_card','red_card','second_yellow_card','injury'),true);
        if($decisionOpening) {
            $sourceId=(int)(($s['flags']['decision_incident']['possession_context_event_id']??0)
                ?:($s['flags']['decision_incident']['source_event_id']??$s['previous_possession_event_id']??0));
            foreach($history as $prior)if((int)$prior['event_id']===$sourceId) {
                $victim=(int)($s['flags']['decision_incident']['victim_id']??$s['roles']['injured']['id']??$s['roles']['fouled']['id']??0);
                $participants=array_map(function($r){return (int)($r['id']??0);},$prior['roles']??array());
                $actualSubject=$victim>0 && ((int)($prior['ball_state']['carrier_id']??0)===$victim || in_array($victim,$participants,true));
                $elapsed=(int)$s['minute']-(int)$prior['minute'];
                $samePeriod=self::playingPeriod($prior['flags']??array())===self::playingPeriod($s['flags']??array());
                $eligibleOrigin=$elapsed>=0 && $elapsed<=3 && $samePeriod && $actualSubject;
                if(($s['flags']['physical_model']??'')!=='discrete_pitch_v1')$eligibleOrigin=(int)$prior['minute']===(int)$s['minute'];
                if($eligibleOrigin && !in_array($prior['event_type'],array('foul','yellow_card','red_card','second_yellow_card','injury'),true)) {
                    $gaps=array_values(array_filter($gaps,function($gap)use($sourceId){
                        return !preg_match('/^rejected_cross_attack_link:\d+:'.(int)$sourceId.'$/',$gap);
                    }));
                    $events=array_merge(self::chain($prior,$history,$gaps),array(end($events)));
                }
                break;
            }
            if($sourceId>0 && !empty($s['flags']['decision_incident']['incident_id'])) {
                $incidentId=$s['flags']['decision_incident']['incident_id'];
                $events=array_values(array_filter($events,fn($e)=>(int)$e['event_id']>=$sourceId
                    || ($e['flags']['decision_incident']['incident_id']??null)===$incidentId));
            }
        }
        if(in_array($s['event_type'],array('match_boundary','match_phase','tactical_change','tactical_observation','var_review','goal_line_review','yellow_card','red_card','second_yellow_card','foul','substitution'),true))
            if(!$decisionOpening)$events=array_values(array_filter($events,function($e)use($s){return (int)$e['event_id']===(int)$s['event_id'];}));
        $terminal=$events?end($events):null;
        if(!$terminal || self::clause($terminal,$s)==='')return $output;
        $latestReported=0;foreach($events as $prior)if(isset($used[(int)$prior['event_id']]))$latestReported=max($latestReported,(int)$prior['event_id']);
        if($latestReported)$events=array_values(array_filter($events,function($e)use($latestReported,$s){
            if((int)$e['event_id']===(int)$s['event_id'] || (int)$e['event_id']>$latestReported)return true;
            // Do not resurrect an earlier silent throw-in/pass around a shot
            // which has already been narrated. Keep mandatory decisions intact.
            return !in_array($e['event_type'],array('pass_completed','long_pass_completed','pass_intercepted','ball_carry','ball_control',
                'dribble_completed','duel_ball_won','sprint_duel','second_ball','throw_in','pass_out','goal_kick','defensive_action'),true);
        }));
        $holder=0;
        foreach($events as $e) {
            $r=$e['roles']??array();$t=$e['event_type'];
            if(!empty($e['flags']['direct_rebound_finish']) && !empty($e['v21_cause_event_id']))$holder=0;
            $start=0;$end=0;
            if(in_array($t,array('pass_completed','long_pass_completed','pass_intercepted'),true) || !empty($e['flags']['v21_completed_circulation'])) {
                $start=(int)($r['passer']['id']??0);
                $end=(int)($r[$t==='pass_intercepted'?'interceptor':'receiver']['id']??0);
            } elseif(in_array($t,array('one_vs_one','dribble_completed','duel_ball_won','second_ball'),true)) {
                $start=in_array($t,array('duel_ball_won','second_ball'),true)?0:(int)($r['actor']['id']??0);
                $end=(int)($r['winner']['id']??$r['actor']['id']??0);
            } elseif(in_array($t,array('goal','shot'),true))$start=(int)($r['shooter']['id']??0);
            if($holder && $start && $holder!==$start)$gaps[]='unproven_ball_carrier_transition_before_event:'.$e['event_id'];
            if(array_key_exists('carrier_id',$e['ball_state']??array()))$holder=(int)($e['ball_state']['carrier_id']??0);
            elseif($end)$holder=$end;
            $id=(int)$e['event_id'];
            if(isset($used[$id]) && $id!==(int)$s['event_id'])continue;
            $sourceScene=$s;$sourceScene['event_type']=$e['event_type'];$sourceScene['roles']=$e['roles'];$sourceScene['flags']=$e['flags']??array();
            if((int)$e['team_id']!==(int)$s['acting_team_id']) {
                $sourceScene['acting_team_id']=$s['opponent_team_id'];$sourceScene['opponent_team_id']=$s['acting_team_id'];
            }
            if(TickerV2RoleValidator::failures($sourceScene)){$gaps[]='invalid_source_roles_at_event:'.$id;continue;}
            $line=self::clause($e,$s);
            if($line!=='') {$clauses[]=$line;$proofs[]=array('event_id'=>$id,'event_type'=>$e['event_type'],
                'team_id'=>$e['team_id'],'zone'=>$e['zone']??null,'roles'=>array_map(function($r){return (int)($r['id']??0);},$e['roles']??array()),'text'=>$line);}
        }
        if(!$clauses)return $output;
        $current=end($events);
        // A micro-action is not a promise of an unrecorded next pass or shot.
        if($current && in_array($current['event_type'],array('sprint_duel','dribble_completed'),true))$gaps[]='next_physical_action_not_yet_available';
        if($s['event_type']==='corner' && empty($s['v21_cause_event_id']) && empty($s['previous_event_id']))$gaps[]='corner_origin_not_recorded';
        if(isset($s['flags']['numerical_attackers']) && !self::verifiedEncounter($s))$gaps[]='simultaneous_spatial_overload_not_proven';
        $sourceIds=array_column($proofs,'event_id');
        $narrated=array_values(array_filter($events,function($e)use($sourceIds){return in_array((int)$e['event_id'],$sourceIds,true);}));
        // Do not turn an unrecorded carrier switch into an apparently seamless combination.
        $cut=0;foreach($gaps as $gap)if(preg_match('/unproven_ball_carrier_transition_before_event:(\d+)/',$gap,$m))$cut=max($cut,(int)$m[1]);
        if($cut)$narrated=array_values(array_filter($narrated,function($e)use($cut){return (int)$e['event_id']>=$cut;}));
        $narrative=NarrativeScene::build($s,$narrated,$gaps);
        // Retain a validated legacy-library ending instead of unconditionally
        // replacing the selected 20k-text library with a handful of clauses.
        $libraryText=null;
        if(($output['commentary_source']??'')==='database' && !empty($output['text']))
            $libraryText=$output['text'];
        if($cut && $libraryText!==null)foreach($output['text_contract']['claim_contract']['proofs']??array() as $proof)
            if(isset($proof['event_id']) && (int)$proof['event_id']!==(int)$s['event_id']){$libraryText=null;break;}
        $libraryCovers=array();
        if($libraryText!==null)foreach($output['text_contract']['claim_contract']['proofs']??array() as $proof)
            if(!empty($proof['event_id']) && isset($used[(int)$proof['event_id']])){$libraryText=null;break;}
        if($libraryText!==null)foreach($output['text_contract']['claim_contract']['proofs']??array() as $proof) {
            if(empty($proof['event_id']) || (int)$proof['event_id']===(int)$s['event_id'])continue;
            foreach($narrated as $source)if((int)$source['event_id']===(int)$proof['event_id']) {
                $required=in_array($source['event_type'],array('dribble_completed','one_vs_one','duel_ball_won'),true)
                    ?array('winner','loser'):array('passer','receiver');$named=true;
                foreach($required as $role)if(empty($source['roles'][$role]['name']) || mb_stripos($libraryText,$source['roles'][$role]['name'])===false)$named=false;
                // "After a dribble" proves the action, but does not name the
                // beaten defender. Preserve the typed source in that case.
                if($named)$libraryCovers[]=(int)$proof['event_id'];break;
            }
        }
        // A verified goal template may narrate its actual delivery. Do not
        // first print the same assist as a separate composer sentence.
        if($libraryText!==null && $s['event_type']==='goal'
            && !empty($s['roles']['assist']['name']) && !empty($s['roles']['scorer']['name'])
            && mb_stripos($libraryText,$s['roles']['assist']['name'])!==false
            && mb_stripos($libraryText,$s['roles']['scorer']['name'])!==false) {
            foreach($narrated as $source)if((int)$source['event_id']===(int)($s['flags']['delivery_event_id']??0)
                && in_array($source['event_type'],array('pass_completed','long_pass_completed','corner','free_kick'),true)
                && (int)($source['roles']['passer']['id']??0)===(int)$s['roles']['assist']['id']
                && (int)($source['roles']['receiver']['id']??0)===(int)$s['roles']['scorer']['id']) {
                $deliveryNamed=$source['event_type']==='corner'?preg_match('/Ecke|Eckball/iu',$libraryText):
                    ($source['event_type']==='free_kick'?preg_match('/Freistoß|Freistoss/iu',$libraryText):
                    (($source['flags']['assist_type']??'')==='throw_in'?preg_match('/Einwurf/iu',$libraryText):
                    (in_array($source['flags']['assist_type']??'',array('cross','cross_high','cross_low','half_space_cross','counter_cross','overlap_cross'),true)
                        ?preg_match('/Flanke|Hereingabe/iu',$libraryText):true)));
                if($deliveryNamed)$libraryCovers[]=(int)$source['event_id'];
            }
        }
        $written=NarrativeSceneWriter::render($narrative,$s,$libraryText,array_unique($libraryCovers));
        if(!$written)return $output;
        $output['text']=$written['text'];
        $proofs=array_values(array_filter($proofs,function($p)use($written){return in_array($p['event_id'],$written['event_ids'],true);}));
        $contextRefs=array();foreach($proofs as $p)if(isset($used[$p['event_id']]))$contextRefs[]=$p['event_id'];
        $proofs=array_values(array_filter($proofs,function($p)use($used){return !isset($used[$p['event_id']]);}));
        unset($narrative['events']);$output['narrative_scene']=$narrative;
        $output['composition']=array('version'=>'2.1','composed'=>true,'engine_event_ids'=>array_column($proofs,'event_id'),
            'engine_events_used'=>count($proofs),'fact_provenance'=>$proofs,'missing_facts'=>$gaps);
        $output['composition']['narrative_structure']=$written['structure'];
        $output['composition']['condensed_action_ids']=$written['condensed_action_ids']??array();
        $output['composition']['recalled_context_event_ids']=$contextRefs;
        $retained=$libraryText!==null && ($written['library_retained']??true);
        $output['commentary_source']=$retained?'v21_sequence_with_verified_library':'v21_recorded_sequence';
        $output['library_text_used']=$retained;
        $output['commentary_contract']='blueprint-v21-20261018';
        return $output;
    }
    private static function name(array $e,array $roles) {
        foreach($roles as $role) {
            if(!empty($e['roles'][$role]['id']) && !empty($e['roles'][$role]['name'])) {
                return $e['roles'][$role]['name'];
            }
        }
        return '';
    }
    private static function zone($zone) {
        return FootballSpatialLanguage::zone($zone);
    }
    public static function clause(array $e,array $scene) {
        $type=$e['event_type'];$out=$e['outcome']??'';$f=$e['flags']??array();$z=self::zone($e['zone']??'');
        $slide=$f['sliding_tackle_resolution']??array();
        if(($slide['model']??'')===SpatialSlidingTackle::MODEL && !empty($slide['resolved_before_event'])) {
            $challenger=self::name($e,array('winner','defender','actor'));$opponent=self::name($e,array('loser','opponent'));
            if($slide['outcome']==='ball_won') {
                $slideVars = array(
                    $challenger.' trennt '.$opponent.' '.$z.' mit einer perfekt getimten Grätsche vom Ball.',
                    $opponent.' legt sich den Ball vorbei, doch '.$challenger.' kommt mit einer sauberen Grätsche dazwischen und erobert das Spielgerät.',
                    $challenger.' setzt zur Grätsche an und trennt '.$opponent.' sauber vom Ball.',
                    'Ein riskanter Zweikampf '.$z.': '.$challenger.' grätscht gegen '.$opponent.', trifft aber ausschließlich den Ball. Das Spiel läuft weiter.',
                );
                return $slideVars[abs((int)crc32($challenger.$opponent)) % count($slideVars)];
            }
            if($slide['outcome']==='missed')return $challenger.' setzt gegen '.$opponent.' zur Grätsche an, kommt aber nicht an den Ball. '.$opponent.' bleibt am Ball.';
        }
        if($type==='match_boundary' && $out==='extra_time_toss') {
            $d=$f['extra_time_toss'];return 'Vor der Verlängerung gibt es eine neue Platzwahl. '.$d['winner_name'].' gewinnt den Münzwurf und wählt '.($d['choice']==='kickoff'?'den Anstoß':'die Spielrichtung').'. '.$d['first_kickoff_name'].' eröffnet die erste Hälfte der Verlängerung.';
        }
        if($type==='position_change' && $out==='emergency_goalkeeper') {
            if(($f['reason']??'')==='field_player_in_starting_goal')return self::name($e,array('actor')).' ist als Feldspieler für die Torwartposition eingeteilt.';
            return self::name($e,array('actor')).' übernimmt die Torwartposition, '.(($f['reason']??'')==='goalkeeper_sent_off'?'nachdem der bisherige Torwart des Feldes verwiesen wurde.':'weil der bisherige Torwart nicht weiterspielen kann.');
        }
        if($type==='ball_carry' && isset($f['start_cell'],$f['end_cell']) && $f['start_cell']!==$f['end_cell'])
            return self::name($e,array('actor')).' führt den Ball '.$z.' weiter.';
        if($type==='ball_control' && $out==='controlled_to_ground')return self::name($e,array('actor')).' bringt das hohe Zuspiel unter Kontrolle und legt sich den Ball am Boden zurecht.';
        if($type==='goal_kick')return self::name($e,array('actor','passer'),true).' legt den Ball zum Abstoß bereit.';
        if ($type==='weather' && isset($f['weather_notice'])) return TickerV2DecisionState::text($scene);
        if($type==='goalkeeper_parry')return self::name($e,array('goalkeeper','actor'),true).($out==='over_goal_line'?' lenkt den Ball über die eigene Torlinie.':' wehrt den Ball ab; er bleibt im Spiel und ist frei.');
        if($type==='defensive_action' && $out==='pass_deflected') {
            $def = self::name($e, array('defender','actor'));
            $pas = self::name($e, array('passer'));
            $rec = self::name($e, array('receiver'));
            $vars = array(
                $def . ' fängt das Zuspiel von ' . $pas . ' vor ' . $rec . ' aufmerksam ab.',
                $def . ' ist vor ' . $rec . ' zur Stelle und köpft die Hereingabe von ' . $pas . ' resolut aus der Gefahrenzone.',
                $def . ' geht vor ' . $rec . ' mit einer sauberen Grätsche dazwischen und bereinigt die Situation.',
                $pas . ' sucht ' . $rec . ', doch ' . $def . ' liest die Situation früh und fängt den Pass souverän ab.',
                $def . ' steigt hoch und köpft das Zuspiel von ' . $pas . ' vor ' . $rec . ' heraus.',
                $rec . ' will den Ball festmachen, doch ' . $def . ' geht energisch dazwischen und spitzelt ihm das Leder vom Fuß.',
            );
            return $vars[abs((int)crc32($def . $pas . $rec)) % count($vars)];
        }
        if($type==='pass_out' && !empty($f['defensive_clearance'])) {
            $clr = self::name($e, array('last_touch_player','actor'));
            $vars = array(
                $clr . ' bereinigt die Situation mit einem resoluten Schlag ins Seitenaus.',
                $clr . ' geht kompromisslos dazwischen und klärt ins Aus.',
                $clr . ' blockt die Hereingabe zur Seite ab - Einwurf.',
                $clr . ' klärt das Leder per Kopf über die Seitenlinie.',
                $clr . ' bekommt den Fuß noch dazwischen und befördert den Ball ins Seitenaus.',
            );
            return $vars[abs((int)crc32($clr . $z)) % count($vars)];
        }
        if($type==='pass_out' && !empty($f['inaccurate_pass']))return self::name($e,array('passer')).' will '.self::name($e,array('receiver')).' anspielen, doch das Zuspiel geht über die Seitenlinie.';
        $throwCategory=TickerV2ContentBinding::throwInCategory($e);
        if ($throwCategory!==null) {
            $thrower=self::name($e,['thrower']);
            $receiver=self::name($e,['receiver']);
            $opponent=self::name($e,['opponent']);
            return match ($throwCategory) {
                'Einwurf_Zweikampf_gewonnen'=>$thrower.' wirft ein. '.$receiver.' behauptet den Ball gegen '.$opponent.'.',
                'Einwurf_Zweikampf_verloren'=>$thrower.' wirft auf '.$receiver.' ein, doch '.$opponent.' gewinnt das Duell um den Ball.',
                'Einwurf_Ballverlust'=>$opponent.' fängt den Einwurf von '.$thrower.' auf '.$receiver.' ab.',
                'Einwurf_Lang'=>$thrower.' erreicht '.$receiver.' mit einem weiten Einwurf.',
                'Einwurf_Schnell'=>$thrower.' führt schnell aus. '.$receiver.' nimmt den Einwurf an.',
                default=>$thrower.' wirft kurz auf '.$receiver.' ein.',
            };
        }
        if($type==='throw_in' && !empty($f['physical_restart']))return 'Einwurf für '.($e['team_name']??$scene['acting_team_name']).'. '.self::name($e,array('actor','passer')).' übernimmt an der Seitenlinie.';
        if($type==='indirect_free_kick')return self::name($e,array('actor','passer')).' übernimmt den zugesprochenen indirekten Freistoß.';
        if($type==='free_kick' && $out==='free_kick')return self::name($e,array('actor','passer')).' legt den Ball zum direkten Freistoß bereit.';
        $handIncident=$f['decision_incident']??array();
        if($type==='goalkeeper_control' && $out==='prohibited_handling')return '';
        if($type==='foul' && !empty($handIncident['keeper_handling_facts'])) {
            $kf=$handIncident['keeper_handling_facts'];return 'Torwart '.self::name($e,array('offender','actor')).
                ' nimmt den Ball mit der Hand auf, nachdem '.self::name($e,array('passer')).' ihn '.($kf['direct_teammate_throw_in']?'mit einem direkten Einwurf':'mit einem absichtlichen Fußpass').
                ' angespielt hat. Dafür gibt es indirekten Freistoß für den Gegner, aber keine persönliche Strafe.';
        }
        if($type==='foul' && !empty($handIncident['handball_facts'])) {
            $hf=$handIncident['handball_facts'];$who=self::name($e,array('offender','actor'));$shooter=self::name($e,array('fouled'));
            return $shooter.' schießt. '.$who.' berührt den Ball beim Blockversuch mit dem Arm '.$z.'. '.
                ($hf['deliberate']?'Die Armbewegung geht gezielt zum Ball.':'Der abgespreizte Arm vergrößert die Körperfläche unnatürlich.').
                ' Der Schiedsrichter entscheidet auf '.($handIncident['original_decision']==='penalty'?'Elfmeter':'direkten Freistoß').'.';
        }
        if($type==='var_review' && !empty($handIncident['handball_facts'])) {
            $who=self::name($e,array('offender'));$subject=$handIncident['review_type'];
            if($out==='checking')return 'Der VAR prüft das Handspiel von '.$who.': Armkontakt, Armhaltung und Lage des Kontakts sind der Prüfgegenstand'.($subject==='direct_red'?' für die direkte Rote Karte.':' für die Strafstoßentscheidung.');
            return $subject==='direct_red'?'Die Prüfung bestätigt das strafbare Handspiel und die Vereitelung der klaren Torchance. Die Rote Karte bleibt bestehen.':
                'Der Armkontakt war strafbar und lag im eigenen Strafraum. Die Elfmeterentscheidung bleibt bestehen.';
        }
        if($type==='goalkeeper_control' && $out==='caught')return self::name($e,array('goalkeeper','actor')).
            (!empty($f['delivery_resolution'])?' fängt die Hereingabe von '.self::name($e,array('passer')).' vor '.self::name($e,array('receiver')).'.':' hat den Ball sicher und kann neu aufbauen.');
        if($type==='goalkeeper_sweep' && $out==='punched' && !empty($f['delivery_resolution']))
            return self::name($e,array('goalkeeper','actor')).' faustet die hohe Hereingabe von '.self::name($e,array('passer')).' weg.';
        if($type==='offside' && !empty($f['offside_facts']['offence']))return self::name($e,array('passer')).' spielt auf '.self::name($e,array('receiver','actor')).
            '. Beim Abspiel steht '.self::name($e,array('receiver','actor')).' näher zur gegnerischen Torlinie als der Ball und der vorletzte Gegenspieler und greift mit der Ballannahme ein. Abseits – es gibt indirekten Freistoß.';
        if($type==='dropped_ball')return (!empty($f['medical_source_event_id'])?'Nach der Behandlung':'Nach der Unterbrechung').' wird mit Schiedsrichterball fortgesetzt. '.
            (($f['drop_reason']??'')==='inside_area_defending_goalkeeper'?'Weil der Ball im Strafraum war, erhält ihn der verteidigende Torwart ':'Den Ball erhält ').self::name($e,array('actor')).'.';
        if($type==='treatment') {
            $name=self::name($e,array('actor'));
            if($out==='return_authorised' && !empty($f['medical_return']['referee_permission']))return $name.
                (($f['medical_return']['return_reason']??'')==='period_boundary_exception'?' darf zum neuen Spielabschnitt wieder mitwirken.':' darf nach Ablauf der Minute mit Erlaubnis des Schiedsrichters von der Seitenlinie zurückkehren.');
            if($out==='off_field_wait')return $name.' kann weiterspielen, wird aber nach der ersten Untersuchung außerhalb des Feldes behandelt und muss nach der Spielfortsetzung eine Minute draußen bleiben.';
            if($out==='unable_to_continue')return $name.' kann nach der Untersuchung nicht weitermachen.';
            if($out==='permanent_departure') {
                $reason=array('substitution_limit_reached'=>'Das Wechselkontingent ist ausgeschöpft.',
                    'substitution_windows_exhausted'=>'Es ist kein zulässiges Wechselfenster mehr verfügbar.',
                    'no_available_substitutes'=>'Es steht kein zulässiger Ersatzspieler zur Verfügung.')[$f['replacement_unavailable_reason']??'']??'Ein Ersatz wird nicht eingewechselt.';
                return $name.' scheidet verletzt aus. '.$reason.' '.$scene['acting_team_name'].' spielt mit '.(int)($f['active_players_after']??0).' Spielern weiter.';
            }
            if(!empty($f['medical_decision']['exception']))return $name.' kann weiterspielen. '.
                (($f['medical_decision']['exception']==='goalkeeper_injured')?'Als Torwart darf er nach der Behandlung auf dem Feld bleiben.':'Für diesen dokumentierten Ausnahmefall ist kein einminütiger Aufenthalt außerhalb vorgeschrieben.');
            return $name.' kann nach der Behandlung weiterspielen.';
        }
        if($type==='pass_incomplete' && $out==='loose_ball')
            return self::name($e,array('passer')).' spielt zurück in Richtung '.self::name($e,array('receiver')).'. Der Ball ist zunächst ohne Kontrolle.';
        if($type==='second_ball' && $out==='unopposed_recovery')
            return self::name($e,array('winner')).' übernimmt den freien Ball '.$z.'.';
        if($type==='match_phase')return !empty($f['match_editorial']['blocks'])?$f['match_editorial']['text']:TickerV2MatchPhaseTracker::text($scene);
        if($type==='tactical_observation') {
            $category=$f['scene_category']??'';
            $shape=(string)($f['formation_shape']??'');
            $evidence=$f['evidence']??array();
            $team=$scene['acting_team_name'];
            // Zusätzlich die Systeme selbst: eine Beobachtung, die nur an der
            // Form geht, bliebe sonst ohne sicheren Satz und fiele aus dem Ticker.
            $tacticPhrase=function($tactic){
                $tactic=(string)$tactic;
                if($tactic==='')return '';
                if(class_exists('TacticalSystemService') && method_exists('TacticalSystemService','getPresetLabel')) {
                    $label=(string)TacticalSystemService::getPresetLabel($tactic);
                    if($label!=='' && $label!==$tactic)return ' im System '.$label;
                }
                return '';
            };
            if($category==='Formation_Ballbesitzstruktur') return $team.' baut das Spiel'.$tacticPhrase($f['tactic_mid']??'').' auf.';
            if($category==='Formation_Defensivstruktur') return $team.' verteidigt'.$tacticPhrase($f['tactic_def']??'').'.';
            if($category==='Formation_Boxbesetzung') return $team.' besetzt den Strafraum'.$tacticPhrase($f['tactic_att']??'').'.';
            if($category==='Formation_Stuermer_isoliert') return $team.' lässt die vorderste Linie'.$tacticPhrase($f['tactic_att']??'').' allein.';
            if($category==='Formation_Startstruktur' && !preg_match('/^[0-9](?:-[0-9]){2,4}$/D',$shape)) return $team.' hat ihre Grundordnung bezogen.';
            // The observation service has already evaluated the tactic over its match window.
            $observed=match ($category) {
                'Formation_Ueberzahl_Zentrum'=>($evidence['central_delta']??0)>=2 && ($evidence['central_events']??0)>=2 ? 'hat im Zentrum mehr Anspielstationen.' : '',
                'Formation_Unterzahl_Zentrum'=>($evidence['central_delta']??0)<=-2 && ($evidence['opponent_central_events']??0)>=2 ? 'ist im Zentrum in Unterzahl.' : '',
                'Formation_Ueberzahl_Aussen'=>($evidence['width_delta']??0)>=2 && ($evidence['wide_events']??0)>=2 ? 'hat außen ein Übergewicht.' : '',
                'Formation_Unterzahl_Aussen'=>($evidence['wing_delta']??0)<=-2 && ($evidence['opponent_wide_events']??0)>=2 ? 'braucht außen mehr Unterstützung.' : '',
                'Formation_Raum_hinter_Abwehr'=>($evidence['depth_actions']??0)>=2 && !empty($evidence['own_line']) ? 'steht hoch und lässt Raum hinter der Abwehr.' : '',
                'Taktik_Abseitsfalle_funktioniert'=>!empty($evidence['opponent_offsides']) ? 'hat den Gegner ins Abseits gestellt.' : '',
                'Taktik_HoheLinie_funktioniert'=>($evidence['disruptions']??0)>=2 ? 'verteidigt hoch und stört den Gegner früh.' : '',
                'Taktik_HoheLinie_ausgespielt'=>($evidence['opponent_breaks']??0)>=2 ? 'lässt hinter der Abwehr Raum für Gegenstöße.' : '',
                'Taktik_Langball_funktioniert'=>!empty($evidence['long_passes']) && !empty($evidence['progress']) ? 'kommt mit langen Bällen nach vorne.' : '',
                'Taktik_Langball_verloren'=>($evidence['failed_long_balls']??0)>=2 ? 'verliert bei langen Bällen mehrfach den Ball.' : '',
                'Taktik_Fluegelspiel_funktioniert'=>!empty($evidence['crosses']) ? 'kommt über außen zum Flanken.' : '',
                'Taktik_Seitenverlagerung_erfolgreich'=>!empty($evidence['zone_switches']) && ($evidence['wide_events']??0)>=2 ? 'verlagert das Spiel auf die andere Seite.' : '',
                'Taktik_Distanzschuss_Raum'=>!empty($evidence['distance_shots']) ? 'versucht es aus der Distanz.' : '',
                'Taktik_Distanzschuss_ineffektiv'=>($evidence['distance_shots']??0)>=2 ? 'hat mit den Distanzschüssen bislang keinen Erfolg.' : '',
                'Taktik_Distanzschuss_erzwungen'=>($evidence['distance_shots']??0)>=2 && ($evidence['final_third']??2)<=1 ? 'kommt kaum nach vorne und versucht es aus der Entfernung.' : '',
                'Taktik_Zentrum_funktioniert'=>($evidence['central_events']??0)>=3 && ($evidence['progress']??0)>=2 ? 'kommt durch die Mitte gut nach vorne.' : '',
                'Formation_Ballbesitzstruktur'=>($evidence['passes']??0)>=3 ? 'lässt den Ball durch die eigenen Reihen laufen.' : '',
                'Formation_Boxbesetzung'=>($evidence['box_occupation']??0)>=8 && ($evidence['box_actions']??0)>=3 ? 'bringt bei den Angriffen mehrere Spieler in den Strafraum.' : '',
                'Formation_Defensivstruktur'=>($evidence['opponent_attacks']??0)>=3 && ($evidence['opponent_shots']??2)<=1 ? 'lässt hinten kaum Abschlüsse zu.' : '',
                'Formation_Stuermer_isoliert'=>($evidence['box_occupation']??0)<=3 && ($evidence['aborted']??0)>=1 ? 'lässt die vorderste Linie allein.' : '',
                'Taktik_Breite_angriff'=>($evidence['wide_actions']??0)>=3 ? 'sucht immer wieder den Weg über die Außenbahnen.' : '',
                'Taktik_Breite_ohne_Wirkung'=>($evidence['wide_events']??0)>=3 ? 'spielt über außen, kommt aber nicht zum Abschluss.' : '',
                'Taktik_Breite_zieht_Gegner_auseinander'=>($evidence['wide_events']??0)>=3 && !empty($evidence['central_followups']) ? 'wechselt zwischen den Flügeln und dem Zentrum.' : '',
                'Taktik_Fluegelspiel_gestoppt'=>($evidence['wide_events']??0)>=3 && ($evidence['crosses']??2)<=1 ? 'kommt außen kaum zum Flanken.' : '',
                'Taktik_Kurzpass_unter_Druck'=>($evidence['turnovers']??0)>=2 ? 'verliert beim Kurzpassspiel mehrfach den Ball.' : '',
                'Taktik_Pressing_funktioniert'=>($evidence['press_wins']??0)+($evidence['interceptions']??0)>=2 ? 'gewinnt mit dem Pressing mehrfach den Ball.' : '',
                'Taktik_Pressing_hoher_Ballgewinn'=>($evidence['high_press_wins']??0)>=1 ? 'erobert den Ball hoch in der gegnerischen Hälfte.' : '',
                'Taktik_Pressing_Langball_erzwungen'=>($evidence['forced_long_balls']??0)>=1 ? 'zwingt den Gegner zu langen Bällen.' : '',
                'Taktik_Pressing_Rueckpass_erzwungen'=>($evidence['forced_backpasses']??0)>=1 ? 'zwingt den Gegner zum Rückpass.' : '',
                'Taktik_Pressing_ueberspielt'=>($evidence['pressing_beaten']??0)>=1 ? 'wird vom Gegner überspielt.' : '',
                'Taktik_Pressing_teilweise'=>(($evidence['positive_pressing']??0)>=1 && ($evidence['beaten']??0)>=1) ? 'setzt den Gegner zeitweise unter Druck.' : '',
                'Taktik_Pressing_Kraefte_lassen_nach'=>!empty($evidence['minute']) ? 'lässt im Pressing nach.' : '',
                'Taktik_Manndeckung_herausgezogen'=>($evidence['opponent_space_actions']??0)>=3 ? 'wird durch die Manndeckung herausgezogen.' : '',
                'Taktik_Zentrum_geschlossen'=>($evidence['central_events']??0)>=3 && ($evidence['turnovers']??0)>=1 ? 'kommt durch die Mitte nicht durch.' : '',
                'Taktik_Seitenwechsel'=>($evidence['zone_switches']??0)>=1 && ($evidence['wide_events']??0)>=2 ? 'wechselt die Seite.' : '',
                'Taktik_Konter_keine_Raeume'=>!empty($evidence['all_match_blocked']) || (($evidence['turnovers']??0)+($evidence['aborted']??0)>=2) ? 'findet keine Räume für den Konter.' : '',
                'Taktik_Konter_Raum_erkannt'=>($evidence['depth_actions']??0)>=1 && ($evidence['counters']??0)>=1 ? 'erkennt den Raum für den Konter.' : '',
                'Taktik_Konter_schlecht_ausgespielt'=>($evidence['counters']??0)>=2 && ($evidence['turnovers']??0)>=1 ? 'spielt den Konter nicht sauber aus.' : '',
                'Taktik_TieferBlock_zu_passiv'=>($evidence['opponent_pressure']??0)>=4 ? 'steht tief und gerät immer stärker unter Druck.' : '',
                default=>'',
            };
            if ($observed!=='') return $team.' '.$observed;
            if($category==='Formation_Startstruktur' && preg_match('/^[0-9](?:-[0-9]){2,4}$/D',$shape))return $team.' beginnt im '.$shape.'.';
            if($category==='Taktik_Kurzpass_funktioniert' && ($evidence['passes']??0)>=5)
                return $team.' bringt in dieser Phase mehrere Zuspiele an und verliert dabei selten den Ball.';
            if($category==='Taktik_TieferBlock_funktioniert' && ($evidence['opponent_attacks']??0)>=3 && ($evidence['opponent_shots']??2)<=1)
                return $team.' verteidigt tief. Trotz mehrerer gegnerischer Angriffe gibt es in dieser Phase kaum Abschlüsse.';
            if($category==='Taktik_Konter_funktioniert' && ($evidence['counters']??0)>=2)
                return $team.' hat in dieser Phase mehrmals schnell umgeschaltet.';
        }
        if($type==='var_review' || $type==='goal_line_review') {
            $incident=$f['decision_incident']??null;
            if($type==='var_review' && ($f['physical_model']??'')==='discrete_pitch_v1' && ($incident['review_type']??'')==='goal') {
                $scorer=self::name($e,array('shooter','actor'));
                return $out==='checking'?'Der VAR überprüft beim Treffer von '.$scorer.' die Abseitsposition beim vorausgehenden Zuspiel.':
                    'Die Positionsdaten beim Abspiel bestätigen: kein Abseits. Der Treffer von '.$scorer.' zählt.';
            }
            if($type==='var_review' && ($incident['review_type']??'')==='clearly_incorrect_second_caution') {
                $who=self::name($e,array('offender'));
                return $out==='checking'?'Der VAR überprüft die bereits gezeigte zweite Verwarnung gegen '.$who.'. Prüfgrund ist eine möglicherweise klar falsche zweite Gelbe Karte.':
                    'Die Prüfung ergibt: Der dokumentierte Zweikampf war regelkonform. Die zweite Gelbe Karte und der daraus folgende Platzverweis gegen '.$who.' werden zurückgenommen. Die erste Verwarnung bleibt bestehen. Es geht mit Schiedsrichterball weiter.';
            }
            if($type==='var_review' && ($f['physical_model']??'')==='discrete_pitch_v1' && ($incident['review_type']??'')==='direct_red') {
                $offender=self::name($e,array('offender'));$victim=self::name($e,array('fouled'));
                $adjudication=$incident['final_adjudication']??array();
                $dogso=in_array('denying_obvious_goal_scoring_opportunity',$adjudication['simultaneous_grounds']??array(),true)
                    && !in_array($adjudication['offence']??'',array('serious_foul_play','violent_conduct'),true);
                if($dogso) {
                    if($out==='checking')return 'Der VAR überprüft die Kartenentscheidung gegen '.$offender.': Entscheidend sind die vereitelte klare Torchance von '.$victim.', der Foulort und die Art des Ballzweikampfs.';
                    if(($adjudication['card']??'')==='red')return 'Das Vergehen vereitelte eine klare Torchance. '.
                        (empty($incident['physical_contact']['location']['inside_penalty_area'])?'Es lag außerhalb des Strafraums. ':'Es war kein Versuch, den Ball zu spielen. ').
                        ($out==='red_upgraded'?'Nach der Korrektur erhält '.$offender.' die direkte Rote Karte.':'Die direkte Rote Karte gegen '.$offender.' bleibt bestehen.');
                    return 'Die direkte Rote Karte gegen '.$offender.' wird zurückgenommen: Das Vergehen lag im Strafraum und war ein Zweikampf um den Ball. Bei der Strafstoßentscheidung ist es mit einer Verwarnung zu ahnden; die tatsächliche Kartenhistorie wird berücksichtigt.';
                }
                if(($adjudication['offence']??'')==='violent_conduct')return $out==='checking'
                    ?'Der VAR überprüft das Vergehen von '.$offender.' gegen '.$victim.' wegen möglicher Tätlichkeit ohne Ballzweikampf.'
                    :'Die übermäßige Härte ohne Ballzweikampf ist bestätigt. Die direkte Rote Karte wegen Tätlichkeit gegen '.$offender.' bleibt bestehen.';
                return $out==='checking'?'Auf dem Feld hat '.$offender.' bereits Rot gesehen. Der VAR überprüft das Einsteigen gegen '.$victim.' auf übermäßige Härte.':
                    'Die Prüfung bestätigt das Einsteigen mit übermäßiger Härte. Die direkte Rote Karte für '.$offender.' bleibt bestehen.';
            }
            if($type==='var_review' && $incident && ($incident['review_type']??'')==='penalty') {
                $victim=self::name($e,array('fouled'));$offender=self::name($e,array('offender'));
                if($out==='checking') {
                    $cause=$offender!=='' && $victim!==''?$offender.' foult '.$victim.' '.self::zone($incident['zone']??$e['zone']).'. ':'';
                    if(isset($scene['reported_engine_event_ids'][(int)($incident['foul_event_id']??0)]))$cause='';
                    $original=$incident['original_decision']??null;
                    $decision=$original==='penalty'?'Der Schiedsrichter entscheidet zunächst auf Elfmeter. '
                        :($original==='free_kick'?'Auf dem Feld lautet die ursprüngliche Entscheidung Freistoß. ':'');
                    return $cause.$decision.'Der VAR überprüft, ob ein Strafstoß vorliegt.';
                }
                $initial=$incident['original_decision']??null;$final=$incident['final_decision']??null;
                if($final==='penalty')return ($initial==='penalty'?'Die Strafstoßentscheidung wird bestätigt. ':'Die Freistoßentscheidung wird in einen Strafstoß korrigiert. ').'Es gibt Elfmeter für '.
                    ((int)$e['team_id']===(int)$scene['acting_team_id']?$scene['acting_team_name']:$scene['opponent_team_name']).'.';
                if($final==='free_kick') {
                    $reason=isset($incident['physical_contact']['location']['inside_penalty_area']) && !$incident['physical_contact']['location']['inside_penalty_area']
                        ?' Das Vergehen lag außerhalb des Strafraums.':'';
                    $sameCard=($incident['initial_card_decision']??null)===($incident['final_card_decision']??$incident['initial_card_decision']??null);
                    $card=' Die Kartenentscheidung wird entsprechend der korrigierten Verortung angepasst.';
                    if($sameCard)$card=($incident['initial_card_decision']??'')==='second_yellow'?' Gelb-Rot bleibt bestehen; überprüft wurde die Strafstoßentscheidung.':
                        (($incident['initial_card_decision']??'')==='yellow'?' Die Verwarnung bleibt bestehen.':'');
                    return ($initial==='penalty'?'Der Strafstoß wird zurückgenommen. ':'Kein Strafstoß. ').$reason.' Die Spielfortsetzung ist ein Freistoß.'.$card;
                }
            }
            if($out==='checking')return $type==='var_review'?'Der Videoassistent prüft die Aktion.':'Die Torlinientechnik prüft die Situation.';
            if($type==='goal_line_review' && isset($f['goal_line_facts']))return $out==='goal'
                ?'Die Torlinientechnik bestätigt: Der Ball hat die Torlinie vollständig überschritten. Der Treffer zählt.'
                :'Kein Tor! Die Torlinientechnik bestätigt, dass der Ball die Torlinie nicht vollständig überschritten hat.';
            return array('penalty'=>'Die Entscheidung lautet Elfmeter.','no_penalty'=>'Die Entscheidung lautet: kein Elfmeter.',
                'confirmed'=>'Der Treffer wird bestätigt.','overturned'=>'Der Treffer zählt nicht.',
                'red_confirmed'=>'Die Rote Karte wird bestätigt.','red_withdrawn'=>'Die Rote Karte wird zurückgenommen.',
                'goal'=>'Die Torlinientechnik bestätigt den Treffer.','no_goal'=>'Die Torlinientechnik entscheidet auf kein Tor.')[$f['var_decision']??$out]??'';
        }
        if($type==='tactical_change') {
            $change=$f['tactical_change']??array();$formation=null;$changed=false;
            foreach($change['changed_fields']??array() as $field) {
                $before=$change['before'][$field]??null;$after=$change['after'][$field]??null;
                if($before===null || $after===null || $before===$after)continue;
                $changed=true;
                if($field==='formation_preset')$formation='stellt von '.TacticalSystemService::getPresetLabel($before).' auf '.TacticalSystemService::getPresetLabel($after).' um';
                // Numeric settings remain available in the tactical view.  A
                // live report should describe the recorded change without
                // reading like an internal configuration diff.
                elseif($field==='pressing' && is_array($before) && is_array($after))continue;
                elseif(in_array($field,array('tactic_def','tactic_mid','tactic_att'),true))continue;
                elseif($field==='offensive')continue;
            }
            $teamName=(int)$e['team_id']===(int)$scene['acting_team_id']?$scene['acting_team_name']:$scene['opponent_team_name'];
            if(!$changed)return '';
            return $teamName.' '.($formation?$formation.' und nimmt weitere taktische Anpassungen vor.':'nimmt eine taktische Anpassung vor.');
        }
        $team=(int)$e['team_id']===(int)$scene['acting_team_id']?$scene['acting_team_name']:$scene['opponent_team_name'];
        $actor=self::name($e,array('actor'));$passer=self::name($e,array('passer'));$receiver=self::name($e,array('receiver','target'));
        $keeperPath=$f['keeper_pass_path']??null;
        if($keeperPath && $passer && $receiver) {
            $start=self::zone($keeperPath['source_zone']);
            $intro=$passer.' spielt '.$start.' von '.$team.' einen Rückpass in Richtung Torwart '.$receiver.' in der eigenen Defensive.';
            if($type==='pass_intercepted') {
                $by=self::name($e,array('interceptor'));
                return $intro.($by?' '.$by.' fängt das Zuspiel ab, bevor es den Torwart erreicht.':' Das Zuspiel erreicht den Torwart nicht.');
            }
            if(in_array($type,array('pass_completed','long_pass_completed'),true))return $intro.' '.$receiver.' übernimmt den Ball.';
        }
        $shooter=self::name($e,array('shooter','scorer'));$keeper=self::name($e,array('goalkeeper','goalie'));
        $defender=self::name($e,array('defender','opponent'));
        if($type==='substitution') {
            $in=self::name($e,array('sub_in'));$outgoing=self::name($e,array('sub_out'));
            if($in==='' || $outgoing==='')return '';
            $text=$team.' wechselt: '.$in.' kommt für '.$outgoing.'.';
            if(($f['emergency_plan']['stage']??'')==='formation' && !empty($f['emergency_plan']['preset']))
                $text.=' Die neue Formation: '.TacticalSystemService::getPresetLabel($f['emergency_plan']['preset']).'.';
            elseif(($f['emergency_plan']['stage']??'')==='position_shift')
                $text.=' Damit ist eine Umverteilung der Positionen verbunden.';
            return $text;
        }
        if($type==='pressing') {
            $presser=self::name($e,array('presser'));$opponent=self::name($e,array('opponent'));$relief=self::name($e,array('receiver'));
            if($out==='keeper_dispossessed' && $presser && $opponent && !empty($f['keeper_under_pressure']))
                return $presser.' setzt Torwart '.$opponent.' '.self::zone($f['source_control_zone']??'').
                    ' seiner Mannschaft unter Druck und gewinnt den Ball.';
            if($out==='forced_backpass' && $presser && $opponent && $relief)return $presser.' zwingt '.$opponent.' zum Rückpass auf '.$relief.'.';
            if($out==='forced_long_ball' && $presser && $opponent && $relief)return $opponent.' löst den Druck von '.$presser.' mit einem langen Ball auf '.$relief.'.';
            if($out==='played_through' && $actor && $presser)return $actor.' überspielt das Pressing von '.$presser.'.';
            return '';
        }
        if(!empty($f['v21_completed_circulation']) && $passer!=='' && $receiver!=='' && $passer!==$receiver)
            return $passer.' spielt den Ball auf '.$receiver.'.';
        if(in_array($type,array('pass_completed','long_pass_completed'),true) && $passer!=='' && $receiver!=='' && $passer!==$receiver) {
            if(($f['assist_type']??'')==='throw_in')return $passer.' wirft den Ball an der Seitenlinie zu '.$receiver.'.';
            if(($e['roles']['receiver']['position']??'')==='T' && !empty($f['pass_path']))return $passer.' spielt '.preg_replace('/^im /','aus dem ',self::zone($f['pass_path']['source_zone'])).' '.($type==='long_pass_completed'?'einen langen Rückpass':'zurück').' auf '.$receiver.' '.self::zone($f['pass_path']['target_zone']).'.';
            $z=self::zone($f['start_zone']??$e['zone']);
            $kind=$type==='long_pass_completed'?'einen langen Pass':'den Ball';
            if(($f['assist_type']??'')==='cutback')return $passer.' legt den Ball '.str_replace('im ','aus dem ',$z).' zurück auf '.$receiver.'.';
            if(($f['assist_type']??'')==='cross_low')return $passer.' bringt den Ball '.str_replace('im ','aus dem ',$z).' flach zu '.$receiver.'.';
            if(in_array($f['assist_type']??'',array('cross','cross_high','cross_low','half_space_cross','counter_cross','overlap_cross'),true))
                return $passer.' flankt '.str_replace('im ','aus dem ',$z).' auf '.$receiver.'.';
            elseif(in_array($f['assist_type']??'',array('through_ball','through_pass'),true))$kind='einen Steilpass';
            return $passer.' spielt '.$z.' '.$kind.' auf '.$receiver.'.';
        }
        if($type==='pass_intercepted' && $passer!=='' && $receiver!=='') {
            $by=self::name($e,array('interceptor'));
            // The recorded pass zone belongs to the PASSER's team. Calling it
            // the interceptor's defensive third inverted the physical location.
            $origin=self::zone($f['start_zone']??$e['zone']);
            $interception=$by!==''?' '.$by.' geht '.$z.' aus Sicht von '.$team.' dazwischen und erobert den Ball.':' Das Zuspiel erreicht sein Ziel nicht.';
            if(!empty($f['interceptor_is_goalkeeper']) && !empty($f['interception_inside_defending_penalty_area']))$interception=' '.$by.' geht im eigenen Strafraum dazwischen und kontrolliert das Zuspiel.';
            return $passer.' spielt '.$origin.' von '.$team.' auf '.$receiver.'.'.$interception;
        }
        if(in_array($type,array('duel_ball_won','dribble_completed','one_vs_one'),true)) {
            $winner=self::name($e,array('winner','actor'));$loser=self::name($e,array('loser','opponent'));
            if($winner!=='' && $loser!=='' && $winner!==$loser) {
                $trick=$f['dribble_resolution']??array();
                $actions=array('body_feint'=>'mit einer Körpertäuschung','stepover'=>'mit einem Übersteiger','direction_change'=>'mit einem Richtungswechsel');
                if($type==='dribble_completed' && !empty($trick['succeeded']) && isset($actions[$trick['action']??'']))
                    return $winner.' setzt sich '.$z.' '.$actions[$trick['action']].' gegen '.$loser.' durch und bleibt am Ball.';
                $versions = $type === 'duel_ball_won' ? array(
                $winner . ' behauptet den Ball ' . $z . ' gegen ' . $loser . '.',
                $loser . ' schirmt den Ball gegen ' . $winner . ' ab, doch der bleibt körperlich dagegen und drängt den Gegenspieler erfolgreich vom Ball.',
                $loser . ' zieht an ' . $winner . ' vorbei, aber der stellt seinen Körper geschickt rein und gewinnt den Zweikampf.',
                'Ein intensives Duell ' . $z . ': ' . $winner . ' setzt seinen Körper fair ein und schiebt ' . $loser . ' vom Ball.',
                $winner . ' geht energisch dazwischen und spitzelt ' . $loser . ' im richtigen Moment den Ball vom Fuß.',
                $winner . ' stellt sich robust in den Weg, behauptet die Kugel gegen ' . $loser . ' und erobert das Spielgerät.',
                $winner . ' und ' . $loser . ' liefern sich ein intensives Laufduell. ' . $winner . ' setzt die Schulter korrekt ein und erobert den Ball.',
            ) : array(
                $winner . ' setzt sich ' . $z . ' gegen ' . $loser . ' durch.',
                'Gegen ' . $loser . ' behauptet ' . $winner . ' ' . $z . ' den Ball.',
                $winner . ' behält ' . $z . ' gegen ' . $loser . ' die Oberhand.',
                $winner . ' schirmt das Leder geschickt gegen ' . $loser . ' ab.',
            );
            return $versions[abs((int)crc32($winner . $loser . $e['event_id'])) % count($versions)];
            }
        }
        if($type==='sprint_duel' && $actor!=='' && $defender!=='') {
            if(in_array($f['race_resolution']['kind']??'',array('through_pass','pursuit_of_ball_carrier'),true)) {
                $runner=self::name($e,array('runner'));$pursuer=self::name($e,array('pursuer'));
                if($runner && $pursuer)return ($f['race_resolution']['kind']==='through_pass'
                    ?$runner.' und '.$pursuer.' laufen dem Steilpass nach. '
                    :$runner.' zieht mit dem Ball an, '.$pursuer.' nimmt die Verfolgung auf. ').
                    (!empty($f['race_resolution']['runner_retained'])?$runner.' entscheidet das Laufduell für sich und bleibt am Ball.':$pursuer.' erreicht den Ball und beendet den Vorstoß.');
            }
            $end=array('sprintduell_angreifer_gewonnen'=>$actor.' gewinnt das Laufduell.',
                'sprintduell_verteidiger_gewonnen'=>$defender.' entscheidet das Laufduell für sich.',
                'sprintduell_gleichauf'=>'Beide bleiben auf gleicher Höhe.',
                'sprintduell_ball_erreicht'=>$actor.' erreicht den Ball.',
                'sprintduell_ball_verpasst'=>$actor.' erreicht den Ball nicht.',
                'sprintduell_notklaerung'=>$defender.' klärt den Ball.');
            if(isset($end[$out]))return $actor.' und '.$defender.' gehen '.$z.' ins Sprintduell. '.$end[$out];
        }
        if($type==='corner' || ($type==='cross' && $out==='deflected_for_corner')) {
            if($out==='awarded')return 'Ecke für '.$team.'.';
            if($out==='deflected_for_corner') {
                $last=(string)($f['last_touch_player_name']??self::name($e,array('last_touch_player','defender')));
                if($type==='cross' && $last!=='' && $passer!=='')return $passer.' bringt den Ball '.$z.' herein. '.$last.' lenkt die Hereingabe über die eigene Torlinie; Ecke für '.$team.'.';
                return $last!==''?$last.' berührt den Ball zuletzt; es gibt Ecke für '.$team.'.':'';
            }
            if($passer==='' || $receiver==='')return '';
            $cornerOpenings=array(
                $passer.' bringt die Ecke auf '.$receiver.'.',
                'Die Hereingabe von '.$passer.' findet '.$receiver.'.',
                $passer.' schlägt den Eckball zu '.$receiver.'.'
            );
            $intro=$cornerOpenings[(int)$e['event_id']%count($cornerOpenings)];
            if($out==='wide')return $intro.' '.$receiver.' kommt zum Abschluss, verfehlt aber das Tor.';
            if($out==='caught' && $keeper!=='')return $intro.' '.$keeper.' fängt die Hereingabe ab.';
            if($out==='punched' && $keeper!=='')return $intro.' '.$keeper.' faustet den Ball weg.';
            if(in_array($out,array('cleared','intercepted'),true) && $defender!=='')return $intro.' '.$defender.' klärt vor '.$receiver.'.';
            return $out==='goal_delivery'?$intro:'';
        }
        if($type==='free_kick') {
            if($out==='direct_setup')return self::name($e,array('shooter','actor')).' tritt zum direkten Freistoß an.';
            if($out==='short_pass' && $passer!=='' && $receiver!=='')return $passer.' führt den Freistoß kurz auf '.$receiver.' aus.';
            if($out==='goal' && $shooter!=='') {
                $build=!empty($f['indirect']) && $passer!=='' && $passer!==$shooter
                    ? $passer.' bringt den Freistoß auf '.$shooter.'. '.$shooter.' trifft.'
                    : $shooter.' verwandelt den direkten Freistoß.';
                return $build.' Tor für '.$team.'! Spielstand '.$scene['score']['home'].':'.$scene['score']['away'].'.';
            }
            if(!empty($f['indirect']) && $passer!=='' && $receiver!=='') {
                $intro=$passer.' bringt den Freistoß auf '.$receiver.'.';
                if($out==='caught' && $keeper!=='')return $intro.' '.$keeper.' fängt die Hereingabe ab.';
                if($out==='punched' && $keeper!=='')return $intro.' '.$keeper.' faustet den Ball weg.';
                if(in_array($out,array('cleared','intercepted'),true) && $defender!=='')return $intro.' '.$defender.' klärt den Ball.';
            }
            if($shooter!=='' && $out==='missed') {
                if(!empty($f['indirect']) && $passer!=='' && $passer!==$shooter)
                    return $passer.' bringt den Freistoß auf '.$shooter.'. Aus dem Abschluss entsteht kein Treffer.';
                return $shooter.' führt den Freistoß aus, erzielt aber keinen Treffer.';
            }
            return '';
        }
        if($type==='foul') {
            $offender=self::name($e,array('offender','actor'));$victim=self::name($e,array('fouled'));
            if(($f['physical_model']??'')==='discrete_pitch_v1' && $offender!=='' && $victim!=='') {
                $i=$f['decision_incident']??array();$quality=$i['physical_contact']['contact_quality']??null;
                $where=!empty($i['penalty_area_fact'])?' im Strafraum':(' '.self::zone($i['zone']??$e['zone']));
                $qualification=array('careless'=>'fahrlässiges','reckless'=>'rücksichtsloses','excessive_force'=>'übermäßig hartes')[$quality]??'regelwidriges';
                $mechanism=$i['physical_contact']['contact_mechanism']??'';
                if($mechanism==='sliding_tackle' && ($i['physical_contact']['sliding_tackle_resolution']['outcome']??'')==='foul')
                    return $offender.' kommt mit seiner Grätsche gegen '.$victim.$where.' zu spät und trifft ihn am Bein. '.(!empty($i['penalty_area_fact'])?'Elfmeter!':'Der Schiedsrichter gibt Freistoß.');
                if($mechanism==='late_tackle')return $offender.' kommt gegen '.$victim.$where.' zu spät und trifft ihn am Bein. Der Schiedsrichter gibt '.(!empty($i['penalty_area_fact'])?'Elfmeter.':'Freistoß.');
                if($mechanism==='tripping')return $offender.' stellt '.$victim.$where.' ein Bein. '.(!empty($i['penalty_area_fact'])?'Elfmeter!':'Der Schiedsrichter pfeift Freistoß.');
                if(in_array($mechanism,array('holding','pulling','pushing'),true))return $offender.' stoppt '.$victim.' durch '.array('holding'=>'Halten','pulling'=>'Ziehen','pushing'=>'Stoßen')[$mechanism].$where.'. Der Schiedsrichter pfeift.';
                return $offender.' stoppt '.$victim.' durch ein '.$qualification.' Einsteigen'.$where.'. Der Schiedsrichter pfeift.';
            }
            if($offender!=='' && $victim!=='')return $offender.' foult '.$victim.' '.$z.'.';
        }
        if($type==='penalty') {
            if(!empty($f['penalty_shootout'])) {
                $score=$f['shootout_score']??null;
                if(!$score || $shooter==='')return '';
                return (int)($f['shootout_attempt']??0).'. Versuch im Elfmeterschießen: '.$shooter.' für '.$team.'. '.
                    ($out==='goal'?'Verwandelt!':($out==='saved' && $keeper!==''?$keeper.' hält!':'Der Versuch ist nicht erfolgreich.')).
                    ' Stand im Elfmeterschießen: '.$score['home'].':'.$score['away'].'.';
            }
            if($out==='awarded') {
                $offender=self::name($e,array('offender'));$victim=self::name($e,array('fouled'));
                $cause=$offender!=='' && $victim!==''?' '.$offender.' stoppt '.$victim.' regelwidrig.':'';
                return 'Elfmeter für '.$team.'.'.$cause;
            }
            if($shooter==='')return '';
            $aim=FootballSpatialLanguage::target($e);
            if($out==='goal')return $shooter.' verwandelt den Elfmeter'.($aim!==''?' '.$aim:'').'. Tor für '.$team.'! Spielstand '.$scene['score']['home'].':'.$scene['score']['away'].'.';
            if($out==='saved' && $keeper!=='')return $shooter.' schießt'.($aim!==''?' '.$aim:'').'. '.$keeper.' hält den Elfmeter.';
            if($out==='woodwork' || !empty($f['frame_part']))return $shooter.' trifft mit dem Elfmeter das Aluminium.';
            return $shooter.' vergibt den Elfmeter.';
        }
        if(in_array($type,array('goal','shot'),true) && $shooter!=='') {
            $z=FootballSpatialLanguage::shot($e);
            $finish=array('header'=>'köpft','head'=>'köpft','volley'=>'nimmt den Ball volley','bicycle'=>'setzt zum Fallrückzieher an')[$f['finish_type']??'']??'kommt zum Abschluss';
            $intro=$shooter.' '.$finish.' '.$z.'.';
            if($finish==='kommt zum Abschluss')$intro=(int)$e['event_id']%2===0?$shooter.' schließt '.$z.' ab.':'Abschluss von '.$shooter.' '.$z.'.';
            $distance=(int)($f['shot_distance_m']??0);
            if($distance>0)$intro=$shooter.' '.(in_array($f['finish_type']??'',array('header','head'),true)?'köpft':($finish==='kommt zum Abschluss'?'schließt':$finish)).' '.$z.' aus '.$distance.' Metern'.($finish==='kommt zum Abschluss'?' ab':'').'.'; // Keep finish, zone and distance together.
            $physicalTechnique=array('curl'=>'mit einem Schlenzer','placed'=>'mit einem platzierten Schuss',
                'volley'=>'volley','half_volley'=>'per Halbvolley','chip'=>'mit einem Lupfer','direct'=>'per Direktabnahme');
            $technique=$f['finish_technique']??'';
            if(isset($physicalTechnique[$technique]))$intro=$shooter.' schließt '.$z.
                ($distance>0?' aus '.$distance.' Metern':'').' '.$physicalTechnique[$technique].' ab.';
            $target=FootballSpatialLanguage::target($e);
            if($target!=='' && !empty($f['shot_flight']['execution']['inside_goal_frame']))$intro=rtrim($intro,'.').' – '.$target.'.';
            if(($f['finish_type']??$f['goal_flavor']??'')==='own_goal') {
                $own=self::name($e,array('scorer','actor'));
                return $own!==''?$own.' lenkt den Ball ins eigene Tor. Der Treffer zählt für '.$team.'. Spielstand '.$scene['score']['home'].':'.$scene['score']['away'].'.':'';
            }
            if($type==='goal') {
                $header=in_array($f['finish_type']??'',array('header','head'),true);
                return (isset($physicalTechnique[$technique])?$intro:$shooter.($header?' trifft per Kopf.':' trifft.')).' Tor für '.$team.'! Spielstand '.$scene['score']['home'].':'.$scene['score']['away'].'.';
            }
            if($out==='saved' && $keeper!=='') {
                $saveLine=match($f['keeper_action']??'') {
                    'catch'=>$keeper.' hält den Ball fest.',
                    'parry'=>$keeper.' wehrt den Schuss ab.',
                    default=>$keeper.' pariert.',
                };
                return $intro.' '.$saveLine;
            }
            if($out==='goal_line_pending' && $defender!=='')return $intro.' '.$defender.' greift auf der Torlinie ein. Ob der Ball vollständig hinter der Linie war, wird jetzt geprüft.';
            if($out==='blocked' && $defender!=='') {
                $blocks=[$defender.' blockt den Schuss.', $defender.' steht im Weg.', $defender.' bekommt den Ball noch ab.'];
                return $intro.' '.$blocks[(int)$e['event_id']%count($blocks)];
            }
            if(in_array($out,['post_on_target','post_off_target'],true)) {
                $part=match($f['frame_part']??'') {
                    'bar','crossbar'=>'die Latte','post'=>'den Pfosten',default=>'das Aluminium',
                };
                return $intro.' Der Ball prallt an '.$part.'!';
            }
            if($out==='goal_line_clearance' && $defender!=='')return $intro.' '.$defender.' klärt auf der Linie.';
            if($out==='var_disallowed_goal')return $intro.' Der Treffer zählt nach der VAR-Entscheidung nicht.';
            if($out==='goal_line_technology_no_goal')return $intro.' Die Torlinientechnik entscheidet auf kein Tor.';
            if(in_array($out,array('wide','over'),true)) {
                if($target!=='')return $intro.' Der Ball geht '.$target.'.';
                $ends=$out==='over'?array('Der Ball geht über das Tor.','Der Versuch fliegt über den Kasten.')
                    :array('Der Ball geht am Tor vorbei.','Der Abschluss verfehlt das Ziel.');
                return $intro.' '.$ends[(int)$e['event_id']%count($ends)];
            }
        }
        if($type==='offside' && $passer!=='' && $receiver!=='')return $passer.' spielt auf '.$receiver.'. '.$receiver.' steht beim Zuspiel im Abseits; der Angriff ist beendet.';
        if(in_array($type,array('yellow_card','red_card','second_yellow_card'),true) && $actor!=='') {
            if(!empty($f['provisional_card'])) {
                $shown=$f['provisional_card_type']??'second_yellow';
                $initial=$f['decision_incident']['original_decision']??null;
                $restart=$initial==='penalty'?' Die ursprüngliche Spielfortsetzung ist ein Strafstoß.':($initial==='free_kick'?' Die ursprüngliche Spielfortsetzung ist ein Freistoß.':'');
                return 'Der Schiedsrichter zeigt '.$actor.' zunächst '.array('red'=>'die direkte Rote Karte','yellow'=>'Gelb','second_yellow'=>'die zweite Gelbe Karte sowie Rot')[$shown].'.'.$restart.' Die Entscheidung wird noch überprüft.';
            }
            $victim=self::name($e,array('fouled'));
            $incident=$f['decision_incident']??array();
            $offence=$incident['card_offence']??$incident['offence']??$f['card_flavor']??'';
            if($offence==='abstand') {
                $prior=$f['card_history']['prior_cautions']??array();
                return $actor.($type==='second_yellow_card'?' sieht Gelb-Rot':' wird verwarnt').
                    ', weil er beim bereits zugesprochenen Freistoß den vorgeschriebenen Abstand nicht einhält.'.
                    ($prior?' Er war bereits in Minute '.($prior[0]['clock']['label']??$prior[0]['minute']).' verwarnt worden.':'').
                    ' Der Freistoß bleibt bestehen.';
            }
            $reason=array('meckern'=>'wegen Protestierens','ballwegschieben'=>'wegen Wegschiebens des Balls',
                'careless_tackle'=>'für ein fahrlässiges Einsteigen gegen '.$victim,
                'reckless_tackle'=>'für ein rücksichtsloses Einsteigen gegen '.$victim,
                'serious_foul_play'=>'für ein Einsteigen mit übermäßiger Härte gegen '.$victim,
                'violent_conduct'=>'wegen einer Tätlichkeit gegen '.$victim,
                'denying_obvious_goal_scoring_opportunity'=>'weil sein Vergehen eine klare Torchance von '.$victim.' vereitelt',
                'dogso_challenge_penalty'=>'wegen des Ballzweikampfs gegen '.$victim.', der eine klare Torchance vereitelt; bei dem zugesprochenen Strafstoß ist dieses Vergehen verwarnungswürdig',
                'stopping_promising_attack'=>'weil sein Vergehen einen aussichtsreichen Angriff von '.$victim.' unterbindet',
                'dogso_handball'=>'weil sein strafbares Handspiel eine klare Torchance verhindert',
                'dogso_non_deliberate_handball_penalty'=>'für das nicht absichtliche strafbare Handspiel, das eine klare Torchance verhindert; es gibt auch Elfmeter',
                'spa_handball'=>'weil sein strafbares Handspiel einen aussichtsreichen Angriff unterbindet',
                'rudelbildung'=>'wegen einer Rudelbildung','beleidigung'=>'wegen einer Beleidigung',
                'taetlichkeit'=>'wegen einer Tätlichkeit','schwere_taetlichkeit'=>'wegen einer schweren Tätlichkeit',
                'taetlichkeit_extrem'=>'wegen einer Tätlichkeit','taktikfoul'=>'wegen eines taktischen Fouls')[$offence]??
                ($victim!==''?'für das regelwidrige Einsteigen gegen '.$victim.' '.$z:'für das dokumentierte Vergehen');
            if($offence === 'rudelbildung' || !empty($f['mass_confrontation'])) {
                $cardLabel = array('yellow_card'=>'die Gelbe Karte','red_card'=>'die Rote Karte','second_yellow_card'=>'die zweite Gelbe Karte und damit Gelb-Rot')[$type];
                if($victim !== '') {
                    $vars = array(
                        'Nach dem hitzigen Zweikampf mit '.$victim.' kochen die Emotionen hoch. '.$actor.' gerät mit den Gegenspielern aneinander und löst eine Rudelbildung aus. Der Schiedsrichter greift energisch durch und zeigt '.$actor.' '.$cardLabel.'.',
                        'Aufregung nach dem Einsteigen gegen '.$victim.'! Es kommt zur Rudelbildung zwischen mehreren Akteuren. Der Unparteiische stellt die Gemüter ruhig und verwarnt '.$actor.' mit '.($type==='red_card'?'Rot':'Gelb').'.',
                        'Hitzige Szenen! '.$actor.' liefert sich nach der Aktion gegen '.$victim.' ein Wortgefecht, das in einer Rudelbildung mündet. Konsequenz: '.$cardLabel.' für '.$actor.'.',
                    );
                    return $vars[abs((int)crc32($actor.$victim.$e['event_id'])) % count($vars)];
                }
                return 'Nach einer hitzigen Rudelbildung auf dem Spielfeld greift der Schiedsrichter durch und zeigt '.$actor.' '.$cardLabel.'.';
            }
            $prior=$f['card_history']['prior_cautions']??array();$prefix='';
            $actions=$incident['actions']??array();
            if(count($actions)>1 && ($actions[1]['type']??'')==='misconduct' && $victim!=='')
                $prefix=$actor.' hatte '.$victim.' regelwidrig gestoppt. Nach der Unterbrechung kochen die Gemüter hoch: ';
            if($type==='second_yellow_card' && $prior) {
                $first=reset($prior);$prefix=$actor.' war bereits in Minute '.($first['clock']['label']??$first['minute']).' verwarnt worden. '.$prefix;
            }
            return $prefix.$actor.' sieht '.array('yellow_card'=>'Gelb','red_card'=>'Rot','second_yellow_card'=>'die zweite Gelbe Karte und damit Gelb-Rot')[$type].(strpos($reason,'weil ')===0?', ':' ').$reason.'.'.
                (($incident['red_review']['final_decision']??null)==='red'
                    ?' Auf dem Feld war bereits die direkte Rote Karte ausgesprochen worden. Die anschließende VAR-Prüfung dieses Feldverweises führt zu keiner Änderung.':'');
        }
        if($type==='injury' && $actor!=='') {
            $cause=$f['treatment_cause']??'';$incident=$f['decision_incident']??null;
            $text=$actor.' ist verletzt.';
            if($incident && (int)$incident['victim_id']===(int)($e['roles']['actor']['id']??0))$text=$actor.' verletzt sich bei der Zweikampfaktion'.
                (self::name($e,array('opponent'))!==''?' mit '.self::name($e,array('opponent')):'').'.';
            elseif(in_array($cause,array('noncontact_sprint','sprint'),true))$text=$actor.' verletzt sich beim Sprint ohne dokumentierten Gegnerkontakt.';
            $mechanism=array('ankle_twist'=>'Umknicken','muscle_strain'=>'Muskelverletzung')[$f['medical_mechanism']??'']??null;
            if($mechanism)$text.=' Die simulierte Verletzungsart: '.$mechanism.'.';
            if(!empty($f['substitution_required']))$text.=' Für '.$actor.' ist ein Wechsel erforderlich.';
            return $text;
        }
        if($type==='second_ball') {
            $winner=self::name($e,array('winner'));$loser=self::name($e,array('loser'));
            if($winner!=='' && $loser!=='')return $winner.' gewinnt '.$z.' den zweiten Ball gegen '.$loser.'.';
        }
        if($type==='match_boundary')return self::boundary($e,$scene);
        return '';
    }
    private static function boundary(array $e,array $s) {
        if(($e['outcome']??'')==='abandoned' && !empty($e['flags']['abandonment'])) {
            $a=$e['flags']['abandonment'];
            return 'SPIELABBRUCH: '.$a['team_name'].' hat nur noch '.(int)$a['available_players'].' verfügbare Spieler. Die Partie darf nicht fortgesetzt werden. Stand beim Abbruch: '.
                (int)$a['score_at_abandonment'][0].':'.(int)$a['score_at_abandonment'][1].'. Die Wettbewerbswertung steht noch aus.';
        }
        $d=$e['flags']['prematch_decision']??array();$type=$e['outcome'];$f=$e['flags'];
        if($type==='shootout_toss' && isset($f['shootout_decision']))return $s['acting_team_name'].' beginnt das Elfmeterschießen. Beide Mannschaften schießen auf dasselbe ausgewählte Tor; die berechtigten Schützen und ihre Reihenfolge sind festgelegt.';
        if($type==='kickoff_after_goal')return 'Weiter geht es mit dem Anstoß für '.$s['acting_team_name'].'. '.self::name($e,array('actor','passer')).' bringt den Ball wieder ins Spiel.';
        if($type==='extra_time')return 'Nach der regulären Spielzeit steht es '.$s['score']['home'].':'.$s['score']['away'].'. Die Partie geht in die Verlängerung.';
        if($type==='extra_time_half')return 'Die erste Hälfte der Verlängerung ist beendet. Zwischenstand '.$s['score']['home'].':'.$s['score']['away'].'.';
        if($type==='extra_time_end')return 'Die Verlängerung ist beendet. Spielstand '.$s['score']['home'].':'.$s['score']['away'].'.';
        if($type==='shootout_start')return 'Jetzt entscheidet das Elfmeterschießen. Die Spieltore bleiben getrennt vom Ergebnis der einzelnen Versuche.';
        if(!empty($f['match_editorial']['blocks']))return $f['match_editorial']['text'];
        if($type==='pre_match') {
            $i=$f['v21_match_intro']??array();$text=$s['acting_team_name'].' trifft auf '.$s['opponent_team_name'].'.';
            if(!empty($i['home_formation']) && !empty($i['away_formation']))$text.=' '.$s['acting_team_name'].' beginnt im '.$i['home_formation'].', '.$s['opponent_team_name'].' im '.$i['away_formation'].'.';
            if(isset($i['temperature']) && is_numeric($i['temperature']))$text.=' Temperatur: '.$i['temperature'].' °C.';
            return $text;
        }
        if($type==='kickoff' && !empty($d['first_team_name']))return $d['toss_winner_name'].' hat die Platzwahl gewonnen und '.($d['choice']==='kickoff'?'sich für den Anstoß entschieden.':'die Spielrichtung gewählt.').
            ' '.$d['first_team_name'].' beginnt; '.$d['first_player_name'].' hat den Ball. In der ersten Halbzeit spielt '.$d['home_name'].' in der gewählten Platzorientierung '.$d['home_direction'].'.';
        if($type==='half_time')return 'Halbzeit zwischen '.$s['acting_team_name'].' und '.$s['opponent_team_name'].'. Spielstand '.$s['score']['home'].':'.$s['score']['away'].'.';
        if($type==='second_half' && !empty($d['second_team_name']))return 'Die zweite Halbzeit beginnt. '.$d['second_team_name'].' hat Anstoß; die Mannschaften haben die Seiten gewechselt.';
        if($type==='stoppage_time' && isset($f['added_minutes']))return 'Der Schiedsrichter lässt '.(int)$f['added_minutes'].((int)$f['added_minutes']===1?' Minute':' Minuten').' nachspielen.';
        if($type==='full_time')return 'Abpfiff. '.$s['acting_team_name'].' gegen '.$s['opponent_team_name'].' endet mit '.$s['score']['home'].':'.$s['score']['away'].'.';
        return '';
    }
}
