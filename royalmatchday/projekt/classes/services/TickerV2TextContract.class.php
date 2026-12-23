<?php
/** Declarative contracts supplement the unchanged content library. Unknown != true. */
final class TickerV2TextContract {
    /** Pattern coverage is explicit, not a claim to understand arbitrary natural language. */
    public static function detectClaims($text) {
        // Only check real factual contradictions (score state, woodwork, VAR, offside, header/volley, shot outcome).
        // Vivid football commentary color (crowd reaction, tempo, pressure, decisions, backpasses) is allowed freely.
        $patterns=array(
            'editorial_meta_text'=>'/ich werde|ich würde|ausgearbeitet für|Texte[^.!?]*formatieren|als Torjäger einsetzen|hier sind die|Platzhalter/iu',
            'engine_jargon'=>'/Ballsicherheitswert|Attributwert|Wahrscheinlichkeitswert|Simulationswert/iu',
            'broken_term'=>'/Imitationspass|annimiert|den Geschenktes|Balkon an Erfahrung/iu',
            'redundant_goal_label'=>'/\bTor für die Mannschaft\b|\bTor für\s+\{sp[1-4]\}/iu',
            'team_short_handed'=>'/\bin Unterzahl\b/iu',
            'shot_missed'=>'/(?:Ball|Strafstoß|Versuch|Schuss)[^.!?]*(?:am Tor vorbei|verfehlt (?:das Ziel|das Tor))|kein Treffer|vergibt[^.!?]*Elfmeter/iu',
            'shot_wide'=>'/am Tor vorbei|verfehlt (?:das Ziel|das Tor)|über das Tor|neben das Tor/iu',
            'header'=>'/\bKopfball\b|köpft|per Kopf/iu',
            'volley'=>'/\bvolley\b|Volleyschuss/iu',
            'blocker'=>'/blockt|geblockt|blockiert .*Gefahr/iu',
            'extends_lead'=>'/Führung ausbauen|Führung ausgebaut|baut .*Führung aus/iu',
            'equalizer'=>'/Ausgleichstreffer|zum(?: \p{L}+)? Ausgleich/iu',
            'fresh_lead'=>'/Führungstreffer|zur Führung|bringt [^.!?]{1,65} in Führung|geht in Führung|geht in Front|eröffnet den Torreigen|Das ist die Führung/iu',
            'pulls_one_back'=>'/Anschlusstreffer/iu',
            'comeback'=>'/\bwendet\b[^.!?]*\bSpiel\b|\bdreht\b[^.!?]*\bSpiel\b|\bSpiel gedreht\b/iu',
            'first_goal'=>'/ersten Treffer des Spiels|erste Tor des Spiels|eröffnet den Torreigen/iu',
            'frame_hit'=>'/(?:trifft|prallt|kracht|knallt|landet) .*?(?:Pfosten|Latte|Aluminium)|(?:Pfosten|Latte)n?treffer/iu',
            'keeper_save'=>'/\bpariert\b|gehalten|Parade|entschärft den Abschluss/iu',
            'var'=>'/\bVAR\b|Videoassistent|Videobeweis|Videoschiedsrichter/iu',
            'offside'=>'/\bAbseits\b/iu',
        );
        $result=array();foreach($patterns as $claim=>$pattern)if(preg_match($pattern,(string)$text,$match))$result[$claim]=$match[0];
        if(preg_match('/\b(?:Führung|Ausgleich)\b/iu',(string)$text,$match) && !array_intersect(array_keys($result),array('equalizer','fresh_lead','extends_lead')))
            $result['unclassified_score_reference']=$match[0];
        return $result;
    }
    public static function claimEvidence($claim,array $s) {
        $f=$s['flags'];$r=$s['roles'];$type=$s['event_type'];$outcome=$s['event_subtype'];
        $chain=array_values(array_filter($s['event_chain'],function($e)use($s){return (int)$e['event_id']<(int)$s['event_id'] && (int)$e['team_id']===(int)$s['acting_team_id'];}));
        $types=array_column($chain,'event_type');
        $distance=$s['distance']??null;$quality=$s['chance_quality']??null;
        $goal=$type==='goal' || ($type==='penalty' && $outcome==='goal');
        $before=$s['score_before']??null;$after=$s['score']??null;
        $ownKey=$s['acting_team_id']===($f['home_team_id']??0)?'home':null;
        // Team side comes from the explicit acting-score snapshot, never names.
        $ownKey=$s['acting_side']??$ownKey;
        $own=$ownKey && $before!==null?$before[$ownKey]:null;
        $other=$ownKey && $before!==null?$before[$ownKey==='home'?'away':'home']:null;
        // A corner describes the preceding contact. Its own outcome is deflected_for_corner.
        if ($type==='corner' && $outcome==='deflected_for_corner' && !empty($f['v21_cause_event_id'])
            && ($f['restart_type']??'')==='corner' && ($f['exit_line']??'')==='goal_line'
            && ($f['last_touch_team']??'')==='defending') {
            $category=$f['scene_category']??'';
            $role=match(true) {
                $claim==='keeper_save' && $category==='Parade_zur_Ecke'=>'goalkeeper',
                $claim==='blocker' && in_array($category,['Flankenblock_zur_Ecke','Schussblock_zur_Ecke'],true)=>'defender',
                default=>null,
            };
            if ($role && !empty($r[$role]['id']) && (int)$r[$role]['id']===(int)($f['last_touch_player_id']??0)
                && (int)($r[$role]['team_id']??0)===(int)$s['opponent_team_id'])
                return ['event_id'=>(int)$s['event_id'],'cause_event_id'=>(int)$f['v21_cause_event_id'],'role'=>$role,'player_id'=>$r[$role]['id']];
        }
        switch($claim) {
            case 'first_goal':return empty($f['penalty_shootout']) && $outcome==='goal' && array_sum($s['score_before']??array(1))===0?array('score_before'=>$s['score_before']):null;
            case 'ball_in_net':return in_array($type,array('goal','penalty','free_kick'),true) && $outcome==='goal'?array('outcome'=>'goal'):null;
            case 'shot_missed':return in_array($outcome,array('wide','over','off_target','saved','woodwork'),true)?array('outcome'=>$outcome):null;
            case 'shot_wide':return in_array($outcome,array('wide','over','off_target'),true)?array('outcome'=>$outcome):null;
            case 'tactical_foul':return in_array($f['decision_incident']['card_offence']??'',array('taktikfoul','stopping_promising_attack'),true)
                ?array('card_offence'=>$f['decision_incident']['card_offence']):null;
            case 'injury_physical_detail':return !empty($f['semantic_evidence'][$claim])?array('semantic_evidence'=>$f['semantic_evidence'][$claim]):null;
            case 'projected_substitution_effect':case 'unproved_dramatic_effect':case 'unproved_player_assessment':case 'keeper_luck':case 'technical_penalty_filler':case 'shot_as_delivery':case 'unproved_emphatic_assessment':case 'unproved_goal_language':case 'redundant_goal_label':return null;
            case 'enters_penalty_area':
                $plane=$f['shot_resolution']['goal_plane_cell'][0]??null;$shooter=(int)($r['shooter']['id']??0);
                if($plane===null || !$shooter)return null;
                $inside=function($cell)use($plane){return is_array($cell) && ($plane===12?$cell[0]>=11:$cell[0]<=1) && $cell[1]>=1 && $cell[1]<=3;};
                foreach($chain as $e)if($e['event_type']==='ball_carry' && (int)($e['roles']['actor']['id']??0)===$shooter
                    && isset($e['flags']['start_cell'],$e['flags']['end_cell']) && !$inside($e['flags']['start_cell']) && $inside($e['flags']['end_cell']))
                    return array('event_id'=>$e['event_id'],'actual_area_entry'=>$e['flags']['end_cell']);
                return null;
            case 'unrecorded_movement':return !empty($f['semantic_evidence']['unrecorded_movement'])?array('semantic_evidence'=>$f['semantic_evidence']['unrecorded_movement']):null;
            case 'harmless_shot':return $quality!==null && $quality<=25 && in_array($outcome,array('wide','over','off_target'),true)?array('chance_quality'=>$quality,'outcome'=>$outcome):null;
            case 'recorded_dribble_technique':case 'defence_beaten':
                return !empty($f['semantic_evidence'][$claim])?array('semantic_evidence'=>$f['semantic_evidence'][$claim]):null;
            case 'defender_identity':
                $position=$r['loser']['position']??$r['opponent']['position']??$r['defender']['position']??null;
                return in_array($position,array('LV','IV','RV','LB','CB','RB'),true)?array('opponent_position'=>$position):null;
            case 'keeper_beaten':case 'keeper_deflection_to_out':case 'area_boundary_shot':case 'defensive_disorganisation':
                return !empty($f['semantic_evidence'][$claim])?array('semantic_evidence'=>$f['semantic_evidence'][$claim]):null;
            case 'curl_finish':return ($f['finish_technique']??'')==='curl'?array('finish_technique'=>'curl'):null;
            case 'chip_finish':return ($f['finish_technique']??'')==='chip'?array('finish_technique'=>'chip'):null;
            case 'half_volley_finish':return ($f['finish_type']??'')==='half_volley'?array('finish_type'=>'half_volley'):null;
            case 'placed_finish':return ($f['finish_technique']??'')==='placed'?array('finish_technique'=>'placed'):null;
            case 'stepover_action':case 'body_feint_action':case 'direction_change_action':
                $wanted=array('stepover_action'=>'stepover','body_feint_action'=>'body_feint','direction_change_action'=>'direction_change')[$claim];
                $d=$f['dribble_resolution']??$f['preceding_dribble_resolution']??array();
                return ($d['action']??'')===$wanted && !empty($d['succeeded'])?array('dribble_resolution'=>$d):null;
            case 'multiple_defenders_beaten':
                $opponents=array();$actor=(int)($r['scorer']['id']??$r['shooter']['id']??$r['actor']['id']??0);
                foreach($chain as $e)if(in_array($e['event_type'],array('dribble_completed','duel_ball_won','one_vs_one'),true)
                    && (int)($e['roles']['winner']['id']??0)===$actor && !empty($e['roles']['loser']['id']))
                    $opponents[(int)$e['roles']['loser']['id']]=(int)$e['event_id'];
                return count($opponents)>=2?array('beaten_opponents'=>$opponents):null;
            case 'unrecorded_intention':case 'unrecorded_motivation':case 'speculative_tactical_effect':
            case 'keeper_counterfactual':case 'crowd_reaction':case 'verbal_warning':
            case 'pressure_turn':case 'defensive_offside_movement':case 'league_stakes':case 'defensive_quality':
                // These need an explicit matching observation, not merely a successful action.
                return !empty($f['semantic_evidence'][$claim]) ? array('semantic_evidence'=>$f['semantic_evidence'][$claim]) : null;
            case 'future_importance':case 'engine_jargon':return null;
            case 'team_short_handed':
                $counts=$s['active_player_counts']??null;
                return is_array($counts) && isset($counts[$s['acting_team_id']],$counts[$s['opponent_team_id']])
                    && $counts[$s['acting_team_id']]<$counts[$s['opponent_team_id']]
                    ?array('active_player_counts'=>$counts):null;
            case 'striker_identity':
                $position=$r['shooter']['position']??$r['actor']['position']??null;
                return in_array($position,array('LS','MS','RS','ST'),true)?array('position'=>$position):null;
            case 'decision_rationale':return !empty($f['decision_rationale'])?array('decision_rationale'=>$f['decision_rationale']):null;
            case 'closed_space':return !empty($f['closed_space_verified'])?array('closed_space_verified'=>true):null;
            case 'direct_finish':return ($f['finish_control']??'')==='first_time'?array('finish_control'=>'first_time'):null;
            case 'controlled_finish':return ($f['finish_control']??'')==='controlled'?array('finish_control'=>'controlled'):null;
            case 'midfield_destination':return substr((string)$s['zone'],0,1)==='M'?array('zone'=>$s['zone']):null;
            case 'technique_action':return !empty($f['after_trick'])?array('after_trick'=>true):null;
            case 'foot_finish':return !in_array($f['finish_type']??'',array('header','head','body_finish'),true)
                && !empty($f['finish_type'])?array('finish_type'=>$f['finish_type']):null;
            case 'uncleared_delivery':return !empty($f['clearance_failed'])?array('clearance_failed'=>true):null;
            case 'unmarked':return !empty($f['unmarked_verified'])?array('unmarked_verified'=>true):null;
            case 'specific_contact':
                $mechanism=$f['contact_mechanism']??$f['decision_incident']['contact_mechanism']??null;
                return $mechanism && !in_array($mechanism,array('tackle_contact','not_recorded'),true)
                    ?array('contact_mechanism'=>$mechanism):null;
            case 'under_pressure':return !empty($f['under_pressure_verified'])?array('under_pressure_verified'=>true):null;
            case 'last_moment':return !empty($f['last_ditch_block'])?array('last_ditch_block'=>true):null;
            case 'header_extension':return !empty($f['header_extension'])?array('header_extension'=>true):null;
            case 'contact_late':case 'contact_leg':case 'contact_holding':case 'contact_trip':
                $contact=$f['decision_incident']['physical_contact']??array();$mechanism=$contact['contact_mechanism']??null;
                $valid=($claim==='contact_late' && ($mechanism==='late_tackle' || ($mechanism==='sliding_tackle' && ($contact['contact_timing']??'')==='late'))) || ($claim==='contact_leg' && ($contact['contact_body_part']??null)==='leg')
                    || ($claim==='contact_holding' && in_array($mechanism,array('holding','pulling'),true)) || ($claim==='contact_trip' && $mechanism==='tripping');
                return $valid?array('physical_contact'=>$contact):null;
            case 'shot_height_high':case 'shot_height_low':
                return ($f['shot_flight']['model']??'')===SpatialShotFlight::MODEL
                    && ($f['shot_flight']['execution']['height']??'')===($claim==='shot_height_high'?'high':'low')?array('shot_flight'=>$f['shot_flight']):null;
            case 'shot_target_corner':return ($f['shot_flight']['model']??'')===SpatialShotFlight::MODEL && !empty($f['shot_flight']['execution']['inside_goal_frame'])?array('shot_flight'=>$f['shot_flight']):null;
            case 'keeper_catch_choice':return !empty($f['keeper_catch_choice'])?array('keeper_catch_choice'=>$f['keeper_catch_choice']):null;
            case 'tempo_verified':return !empty($f['fast_sequence_verified'])?array('fast_sequence_verified'=>true):null;
            case 'discipline_argument':
                $reason=$f['decision_incident']['card_offence']??'';
                return in_array($reason,array('protest','meckern','reklamieren'),true)?array('card_offence'=>$reason):null;
            case 'backpass_action':
                return !empty($f['resolved_backpass'])?array('resolved_backpass'=>true):null;
            case 'spectator_reaction':return !empty($f['spectator_reaction_recorded'])?array('spectator_reaction_recorded'=>true):null;
            case 'six_yard_location':return ($f['delivery_target_area']??null)==='six_yard_box'?array('delivery_target_area'=>'six_yard_box'):null;
            case 'late_tackle_contact':
                $contact=$f['decision_incident']['physical_contact']??array();
                return (($contact['contact_mechanism']??null)==='late_tackle' || (($contact['contact_mechanism']??null)==='sliding_tackle' && ($contact['contact_timing']??'')==='late'))
                    ?array('physical_contact'=>$contact):null;
            case 'body_contact_location':
                $contact=$f['decision_incident']['physical_contact']??array();
                // This claim detector covers an explicitly recorded leg contact.
                // It must not infer an ankle/foot contact from the broader leg region.
                return ($contact['contact_body_part']??null)==='leg'
                    ?array('physical_contact'=>$contact):null;
            case 'sliding_tackle':
                $slide=$f['sliding_tackle_resolution']??$f['decision_incident']['physical_contact']['sliding_tackle_resolution']??array();
                return ($slide['model']??'')===SpatialSlidingTackle::MODEL && !empty($slide['resolved_before_event'])
                    && ($slide['technique']??'')==='sliding'?array('sliding_tackle_resolution'=>$slide):null;
            case 'precise_contact_location':case 'shirt_pull':
                // A generic tackle_contact proves neither timing, technique nor body part.
                return !empty($f['semantic_evidence'][$claim])?array('semantic_evidence'=>$f['semantic_evidence'][$claim]):null;
            case 'future_prediction':case 'broken_term':return null;
            case 'unclassified_score_reference':return null;
            case 'chasing_score':return $s['score_state']==='trailing'?array('score'=>$after,'acting_side'=>$ownKey):null;
            case 'big_chance':return !empty($f['big_chance']) || ($quality!==null && $quality>=61)?array('chance_quality'=>$quality,'big_chance'=>$f['big_chance']??false):null;
            case 'potential_lead':return !$goal && $after!==null && $after['home']===$after['away']?array('score'=>$after):null;
            case 'long_range':return $distance!==null && $distance>=22?array('distance'=>$distance):null;
            case 'close_range':return $distance!==null && $distance<=12?array('distance'=>$distance):null;
            case 'distance':return $distance!==null?array('distance'=>$distance):null;
            case 'header':return in_array($s['shot_type'],array('head','header'),true)?array('shot_type'=>$s['shot_type']):null;
            case 'volley':return $s['shot_type']==='volley'?array('shot_type'=>$s['shot_type']):null;
            case 'through_ball':return in_array($s['pass_type'],array('through_ball','through_pass'),true) || in_array('through_ball',$types,true)?array('pass_type'=>$s['pass_type'],'chain_types'=>$types):null;
            case 'previous_cross':case 'cross_action':
                foreach($chain as $e)if(in_array($e['flags']['assist_type']??'',array('cross','cross_high','cross_low','half_space_cross','counter_cross','overlap_cross'),true))return array('event_id'=>$e['event_id']);
                return in_array($s['pass_type'],array('cross','cross_high','cross_low','half_space_cross','counter_cross','overlap_cross'),true)?array('assist_type'=>$s['pass_type']):null;
            case 'dribble':
                $actor=(int)($r['shooter']['id']??$r['actor']['id']??0);
                foreach(array_reverse($chain) as $e) {
                    // A reception ends evidence of a preceding dribble. It must
                    // belong to the shooter's current continuous ball control.
                    if((int)($e['roles']['receiver']['id']??0)===$actor
                        || ((int)($e['roles']['passer']['id']??0)===$actor && $e['outcome']==='completed'))break;
                    if(in_array($e['event_type'],array('dribble_completed','one_vs_one'),true) && $e['outcome']==='won'
                        && (int)($e['roles']['winner']['id']??$e['roles']['actor']['id']??0)===$actor
                        && ($e['event_type']==='dribble_completed' || !empty($e['flags']['one_vs_one'])))return array('event_id'=>$e['event_id'],'outcome'=>$e['outcome']);
                }
                return $type==='dribble_completed' && $outcome==='won'?array('type'=>$type,'outcome'=>$outcome):null;
            case 'second_ball':return in_array('second_ball',$types,true) || $type==='second_ball'?array('chain_types'=>$types,'type'=>$type):null;
            case 'previous_keeper_save':
                foreach($chain as $e)if($e['event_type']==='shot' && $e['outcome']==='saved' && !empty($e['roles']['goalkeeper']['id']))return array('event_id'=>$e['event_id'],'keeper_id'=>$e['roles']['goalkeeper']['id']);
                return null;
            case 'counter_attack':return !empty($f['counterattack']) && (in_array('duel_ball_won',$types,true) || !empty($f['transition_ball_win_event_id']))?array('ball_win_chain'=>$types,'counterattack'=>true):null;
            case 'blocker':return $outcome==='blocked' && !empty($r['defender']['id'])?array('blocker_id'=>$r['defender']['id'],'outcome'=>$outcome):null;
            case 'teammate_deflection':return !empty($f['deflected']) && !empty($r['deflector']['id']) && (int)$r['deflector']['team_id']===(int)$s['acting_team_id']?array('deflector_id'=>$r['deflector']['id'],'deflected'=>true):null;
            case 'hesitation':return !empty($f['hesitation'])?array('hesitation'=>true):null;
            case 'clean_contact':return ($f['contact_quality']??0)>=70?array('contact_quality'=>$f['contact_quality']):null;
            case 'perfect_contact':return ($f['contact_quality']??0)>=95?array('contact_quality'=>$f['contact_quality']):null;
            case 'keeper_dive':return !empty($r['goalkeeper']['id']) && in_array($f['keeper_action']??'',array('dive','diving_save'),true)?array('keeper_action'=>$f['keeper_action'],'keeper_id'=>$r['goalkeeper']['id']):null;
            case 'keeper_deflection':return !empty($r['goalkeeper']['id']) && in_array($f['keeper_action']??'',array('parry','parried','tipped','deflect'),true)?array('keeper_action'=>$f['keeper_action'],'keeper_id'=>$r['goalkeeper']['id']):null;
            case 'keeper_catch':return !empty($r['goalkeeper']['id']) && ($outcome==='caught' || ($f['keeper_action']??'')==='catch')?array('keeper_id'=>$r['goalkeeper']['id'],'outcome'=>$outcome,'keeper_action'=>$f['keeper_action']??null):null;
            case 'pass_inaccuracy':return ($f['pass_failure_reason']??'')==='inaccurate'?array('pass_failure_reason'=>$f['pass_failure_reason']):null;
            case 'overhit_pass':return ($f['pass_failure_reason']??'')==='overhit'?array('pass_failure_reason'=>$f['pass_failure_reason']):null;
            case 'harmless_pass':return ($f['pass_relevance']??'')==='low'?array('pass_relevance'=>$f['pass_relevance']):null;
            case 'good_chance':return $quality!==null && $quality>=35?array('chance_quality'=>$quality):null;
            case 'excessive_foul':return ($f['foul_severity']??'')==='excessive'?array('foul_severity'=>$f['foul_severity']):null;
            case 'last_ditch_block':return $outcome==='blocked' && !empty($r['defender']['id']) && !empty($f['last_ditch_block'])?array('last_ditch_block'=>true):null;
            case 'keeper_save':return $outcome==='saved' && !empty($r['goalkeeper']['id'])?array('keeper_id'=>$r['goalkeeper']['id'],'outcome'=>$outcome):null;
            case 'strong_save':return $outcome==='saved' && !empty($r['goalkeeper']['id']) && ($quality!==null && $quality>=61)?array('keeper_id'=>$r['goalkeeper']['id'],'chance_quality'=>$quality):null;
            case 'keeper_comes_out':
                $contest=$f['keeper_contest']??$f['delivery_resolution']['keeper_contest']??array();
                if(isset($contest['keeper_cell'],$contest['contact_cell']) && $contest['keeper_cell']!==$contest['contact_cell'])return array('keeper_contest'=>$contest);
                return in_array($f['keeper_action']??'',array('rush_out','sweep','comes_out'),true)?array('keeper_action'=>$f['keeper_action']):null;
            case 'dangerous_build_up':return count($chain)>=2 && ($quality!==null && $quality>=61)?array('chain_events'=>array_column($chain,'event_id'),'chance_quality'=>$quality):null;
            case 'extends_lead':return $goal && $own!==null && $own>$other?array('score_before'=>$before,'score_after'=>$after):null;
            case 'fresh_lead':return $goal && $own!==null && $own===$other && $s['score_state']==='leading'?array('score_before'=>$before,'score_after'=>$after):null;
            case 'equalizer':return $goal && $own!==null && $own<$other && $after['home']===$after['away']?array('score_before'=>$before,'score_after'=>$after):null;
            case 'pulls_one_back':return $goal && $own!==null && $own<$other && $s['score_state']==='trailing'?array('score_before'=>$before,'score_after'=>$after):null;
            case 'comeback':return $goal && $s['score_state']==='leading' && !empty($f['score_history']) && !empty($f['previously_trailing'])?array('score_history'=>$f['score_history']):null;
            case 'frame_hit':return in_array($outcome,array('post_on_target','post_off_target','woodwork'),true)?array('outcome'=>$outcome,'frame_part'=>$f['frame_part']??null):null;
            case 'var':
                if (!empty($f['penalty_review_confirmed']) && !empty($f['penalty_review_event_id'])) {
                    return array('event_id'=>$f['penalty_review_event_id'],'var_decision'=>'penalty');
                }
                return $type==='var_review' || in_array($f['var_decision']??'',array('confirmed','overturned','penalty','no_penalty','penalty_withdrawn','red_confirmed','red_withdrawn'),true)
                    ?array('var_decision'=>$f['var_decision']??'review'):null;
            case 'offside':return $type==='offside' || ($f['var_reason']??'')==='offside'?array('type'=>$type,'var_reason'=>$f['var_reason']??null):null;
            case 'persistent_state':case 'wing_overload':
                $e=$f['phase_evidence']??array();
                if(($e['evidence_count']??0)<5 || ($e['last_seen']??0)-($e['first_seen']??0)<5)return null;
                if($claim==='wing_overload' && (!isset($f['numerical_attackers'],$f['numerical_defenders']) || $f['numerical_attackers']<=$f['numerical_defenders']))return null;
                return array('phase_evidence'=>$e);
            case 'pressure_increase':
                if(!in_array($f['phase_evidence']['phase_type']??'',array('pressing_pressure','sustained_pressure'),true))return null;
                return self::claimEvidence('confirmed_match_phase',$s);
            case 'confirmed_match_phase':
                $e=$f['phase_evidence']??array();
                return $type==='match_phase' && ($e['evidence_count']??0)>=5 && ($e['last_seen']??0)-($e['first_seen']??0)>=5
                    && !empty($e['evidence_event_ids'])?array('phase_type'=>$e['phase_type'],'event_ids'=>$e['evidence_event_ids'],'duration'=>$e['last_seen']-$e['first_seen']):null;
            case 'repeated_event':
                $actor=$r['shooter']['id']??$r['actor']['id']??null;
                foreach($s['previous_relevant_events']??array() as $e)if($e['event_type']===$type && ($e['outcome']??null)===$outcome && (int)$e['team_id']===(int)$s['acting_team_id']
                    && (!$actor || ($e['roles']['shooter']['id']??$e['roles']['actor']['id']??null)===$actor))return array('previous_event_id'=>$e['event_id']);
                return null;
        }
        return null;
    }
    public static function evaluateClaims(array $row,array $scene) {
        $claims=self::detectClaims($row['nachricht']??'');$proofs=array();$unproven=array();
        $declared=json_decode((string)($row['context_v2']??''),true);if(!is_array($declared))$declared=array();
        $hard=json_decode((string)($row['context_hard']??''),true);if(!is_array($hard))$hard=array();
        $declared=array_merge(is_array($hard['_v2']??null)?$hard['_v2']:array(),$declared);
        foreach(is_array($declared['claims']??null)?$declared['claims']:array() as $claim)if(is_string($claim))$claims[$claim]='declarative';
        foreach($claims as $claim=>$phrase){$evidence=self::claimEvidence($claim,$scene);if($evidence===null)$unproven[$claim]=$phrase;else $proofs[$claim]=$evidence;}
        return array('claims'=>$claims,'proofs'=>$proofs,'unproven'=>$unproven,
            'coverage'=>'recognised_claims_only','full_text_semantics_verified'=>false,
            'status'=>!$claims?'no_detected_claims':(!$unproven?'fully_proven':($proofs?'partially_proven':'unproven')));
    }
    public static function evaluate(array $row,array $scene) {
        $claims=self::evaluateClaims($row,$scene);
        if ($claims['unproven']) return ['valid'=>false,'failure'=>'claim:'.array_key_first($claims['unproven']),'claim_contract'=>$claims,'proofs'=>$claims['proofs']];
        $rawContract=trim((string)($row['context_v2']??''));
        $contract=$rawContract===''?array():json_decode($rawContract,true);
        if(!is_array($contract))$contract=array();
        $metadata=json_decode((string)($row['context_hard']??''),true)?:array();
        if(isset($metadata['_v2']) && is_array($metadata['_v2']))$contract=array_merge($metadata['_v2'],$contract);
        $roles=$scene['roles'];$flags=$scene['flags'];$types=array_column($scene['event_chain'],'event_type');
        $crosses=array('cross','cross_high','cross_low','half_space_cross','counter_cross','overlap_cross');
        $hasCross=in_array($scene['pass_type'],$crosses,true);
        $hasThroughBall=in_array($scene['pass_type'],array('through_ball','through_pass'),true);
        foreach($scene['event_chain'] as $e) {
            if(in_array($e['flags']['assist_type']??'',$crosses,true))$hasCross=true;
            if(in_array($e['flags']['assist_type']??'',array('through_ball','through_pass'),true)
                || ($e['event_type']??'')==='through_ball')$hasThroughBall=true;
        }
        $facts=array('requires_keeper'=>!empty($roles['goalkeeper']['id']),
            'requires_defender'=>!empty($roles['defender']['id']), 'requires_assist'=>!empty($roles['assist']['id']),
            'requires_cross'=>$hasCross,'requires_header'=>in_array($scene['shot_type'],array('head','header'),true),
            'requires_distance'=>$scene['distance']!==null && $scene['distance']>0,
            'requires_side'=>in_array($scene['side'],array('left','right','center'),true),
            'requires_zone'=>!empty($scene['zone']), 'requires_score_state'=>!empty($scene['score_state']),
            'requires_set_piece'=>in_array($flags['origin_event_type']??$scene['event_type'],array('corner','free_kick','penalty'),true),
            'requires_previous_event'=>count($scene['event_chain'])>1,
            'requires_injury'=>in_array($scene['event_type'],array('injury','treatment'),true),
            'requires_card'=>in_array($scene['event_type'],array('yellow_card','red_card','second_yellow_card'),true),
            'requires_tactical_state'=>!empty($flags['tactical_change']['changed_fields']),
            'requires_dribble'=>$scene['event_type']==='dribble_completed' || in_array('dribble_completed',$types,true) || !empty($flags['after_trick']),
            'requires_through_ball'=>$hasThroughBall,
            'requires_out_of_bounds'=>in_array($flags['ball_destination']??$flags['restart_reason']??'',array('touchline','out_of_bounds'),true),
            'requires_low_pass'=>in_array($scene['pass_type'],array('low_pass','driven_pass','cross_low'),true),
            'requires_var_offside'=>($flags['var_reason']??'')==='offside',
            'requires_goal_line'=>in_array($flags['goal_line_decision']??'',array('goal','no_goal'),true) || $scene['event_type']==='goal_line_review',
            'requires_var'=>!empty($flags['penalty_review_confirmed']) || in_array($flags['var_decision']??'',array('confirmed','overturned','penalty','no_penalty','penalty_withdrawn','red_confirmed','red_withdrawn'),true)
                || $scene['event_type']==='var_review',
            'requires_blocker'=>!empty($roles['defender']['id']) && $scene['event_subtype']==='blocked');
        if(isset($contract['requires'])) {
            if(!is_array($contract['requires']))return array('valid'=>false,'failure'=>'invalid_requires','proofs'=>array());
            $aliases=array('assister'=>'assist','previous_cross'=>'cross','previous_dribble'=>'dribble','header'=>'header',
                'counter_attack'=>'counter_attack','repeated_event'=>'repeated_event');
            $prior=array_values(array_filter($scene['event_chain'],function($e)use($scene){return (int)$e['event_id']<(int)$scene['event_id'] && (int)$e['team_id']===(int)$scene['acting_team_id'];}));
            $priorTypes=array_column($prior,'event_type');
            $facts['requires_previous_pass']=(bool)array_intersect($priorTypes,array('pass_completed','long_pass_completed'));
            $facts['requires_previous_ball_win']=in_array('duel_ball_won',$priorTypes,true);
            $facts['requires_counter_attack']=self::claimEvidence('counter_attack',$scene)!==null;
            $facts['requires_repeated_event']=self::claimEvidence('repeated_event',$scene)!==null;
            foreach($contract['requires'] as $requirement) {
                if(!is_string($requirement))return array('valid'=>false,'failure'=>'invalid_requires','proofs'=>array());
                $contract['requires_'.($aliases[$requirement]??$requirement)]=true;
            }
            unset($contract['requires']);
        }
        $text=(string)($row['nachricht']??'');
        $temporalProofs=array();
        if($scene['event_type']==='match_boundary' && $scene['event_subtype']==='stoppage_time') {
            if(!isset($flags['added_minutes']) || !is_numeric($flags['added_minutes']) || (int)$flags['added_minutes']<1)
                return array('valid'=>false,'failure'=>'missing_added_minutes','proofs'=>array());
            $temporalProofs['added_minutes']=(int)$flags['added_minutes'];
            $temporalProofs['period']=$flags['period']??null;
            // A time announcement does not prove competitiveness or either team's tactics.
            if(preg_match('/vollständig offen|alles offen|auf den Ausgleich|sichert .*Führung|drängt .*Tor/iu',$text))
                return array('valid'=>false,'failure'=>'unproven_stoppage_match_state','proofs'=>array());
        }
        if($scene['event_type']==='substitution') {
            $reason=$flags['substitution_reason']??'neutral';
            // An unknown motive does not invalidate the recorded change itself.
            // Require actual distinct, same-team in/out roles; every additional
            // performance/tactical statement still needs its separate evidence.
            $out=$roles['sub_out']??array();$in=$roles['sub_in']??array();
            if(empty($out['id']) || empty($in['id']) || $out['id']===$in['id']
                || (int)$out['team_id']!==(int)$scene['acting_team_id'] || (int)$in['team_id']!==(int)$scene['acting_team_id'])
                return array('valid'=>false,'failure'=>'substitution_actual_roles_missing','proofs'=>array());
            $temporalProofs['actual_substitution_roles']=array('out'=>$out['id'],'in'=>$in['id'],'reason'=>$reason);
            if(preg_match('/Leistung|(?:stark|schwach|gut|schlecht)[^.!?]{0,20}gespielt|Engagement|guten Eindruck/iu',$text)
                && !isset($flags['performance_rating']))
                return array('valid'=>false,'failure'=>'unproven_substitution_performance','proofs'=>array());
            if(preg_match('/Strategische Anpassung|Umstellung im Spielsystem|Formation.*änder/iu',$text)
                && !in_array($reason,array('tactical','formation_change'),true))
                return array('valid'=>false,'failure'=>'unproven_substitution_structure_change','proofs'=>array());
            foreach(array('/verletzungsbedingt|wegen (?:einer |seiner )?Verletzung/iu'=>'injury',
                '/erschöpft|Erschöpfung|müde|frische Kräfte/iu'=>'fatigue',
                '/offensiver Wechsel|erhöht das Risiko/iu'=>'offensive_change',
                '/defensiver Wechsel|sichert .*Führung/iu'=>'defensive_change',
                '/taktischer Wechsel|taktischen Gründen|Taktisch bedingte/iu'=>'tactical') as $pattern=>$requiredReason)
                if(preg_match($pattern,$text)) {
                    if($reason!==$requiredReason)return array('valid'=>false,'failure'=>'substitution_reason:'.$requiredReason,'proofs'=>array());
                    $temporalProofs['substitution_reason']=$reason;
                }
        }
        if(preg_match('/kurz vor (?:Spielende|Schluss)|Schlussphase/iu',$text)) {
            if($scene['minute']<75)return array('valid'=>false,'failure'=>'late_minute','proofs'=>array());
            $temporalProofs['late_minute']=$scene['minute'];
        }
        if(preg_match('/Anfangsphase|fruehe Phase|frühe Phase/iu',$text)) {
            if($scene['minute']>15)return array('valid'=>false,'failure'=>'early_minute','proofs'=>array());
            $temporalProofs['early_minute']=$scene['minute'];
        }
        if(preg_match('/Führungstreffer|zur Führung|geht in Führung|geht in Front|eröffnet den Torreigen|Das ist die Führung/iu',$text)) {
            $isGoal=$scene['event_type']==='goal' || ($scene['event_type']==='penalty' && $scene['event_subtype']==='goal');
            $score=$scene['score'];$lead=abs($score['home']-$score['away']);
            if(!$isGoal || $scene['score_state']!=='leading' || $lead!==1)return array('valid'=>false,'failure'=>'fresh_lead','proofs'=>array());
            $temporalProofs['fresh_lead']=$score;
        }
        if(preg_match('/Ausgleichstreffer|zum(?: \p{L}+)? Ausgleich/iu',$text)) {
            $isGoal=$scene['event_type']==='goal' || ($scene['event_type']==='penalty' && $scene['event_subtype']==='goal');
            if(!$isGoal || $scene['score_state']!=='draw')return array('valid'=>false,'failure'=>'equalizer_claim','proofs'=>array());
            $temporalProofs['equalizer']=$scene['score'];
        }
        // Colon between numbers can also be a score. Only require encounter
        // evidence when it is not explicitly score-labelled, or is a duel phrase.
        $ratioText=preg_replace('/(?:Spielstand|Zwischenstand|Endstand|zum|mit|steht es|führt[^.!?]{0,45})\s*\d+\s*:\s*\d+/iu','',$text);
        if(preg_match_all('/(?<!\d)(\d+)\s*(?:[-–—]?\s*(?:gegen|vs?\.?)\s*[-–—]?|:)\s*(\d+)(?!\d)/iu',$ratioText,$ratios,PREG_SET_ORDER)) {
            foreach($ratios as $ratio)if(!isset($flags['numerical_attackers'],$flags['numerical_defenders'])
                || (int)$ratio[1]!==$flags['numerical_attackers'] || (int)$ratio[2]!==$flags['numerical_defenders'])
                return array('valid'=>false,'failure'=>'numerical_advantage_claim','proofs'=>array());
            if(!class_exists('TickerV21SceneComposer') || !TickerV21SceneComposer::verifiedEncounter($scene))
                return array('valid'=>false,'failure'=>'missing_spatial_participants','proofs'=>array());
            $temporalProofs['numerical_advantage']=array($flags['numerical_attackers'],$flags['numerical_defenders']);
        }
        if(preg_match('/von einem Mitspieler (?:abgelenkt|abgeblockt|geblockt)|trifft .*eigenen Mitspieler|in die Beine eines Mitspielers|ein Mitspieler steht im Weg/iu',$text)) {
            $deflector=$roles['deflector']??array();
            if(empty($flags['deflected']) || empty($deflector['id']) || (int)$deflector['team_id']!==$scene['acting_team_id'])
                return array('valid'=>false,'failure'=>'teammate_deflection_claim','proofs'=>array());
            $temporalProofs['teammate_deflection']=$deflector['id'];
        }
        if(preg_match_all('/(?:(rund|etwa|ungefähr)\s+)?(\d{1,2})\s*(?:Metern?|m\b)/u',$text,$distances,PREG_SET_ORDER)) {
            foreach($distances as $distance)if($scene['distance']===null || abs((int)$distance[2]-$scene['distance'])>(empty($distance[1])?0:3))
                return array('valid'=>false,'failure'=>'distance_claim','proofs'=>array());
            $temporalProofs['distance_claim']=$scene['distance'];
        }
        if($scene['event_type']==='tactical_change') {
            $changed=$flags['tactical_change']['changed_fields']??array();
            foreach(array('/Absicherung/iu'=>array('tactic_def','defensive_width','formation_preset'),
                '/Passwege/iu'=>array('tactic_mid','buildup_risk'),
                '/bessere Kontrolle|Wirkung beurteilen/iu'=>array('measured_tactical_effect')) as $pattern=>$fields)
                if(preg_match($pattern,$text) && !array_intersect($fields,$changed))
                    return array('valid'=>false,'failure'=>'unproven_tactical_effect','proofs'=>array());
            foreach(array('/Formation|System|Grundordnung/iu'=>'formation_preset','/Pressing/iu'=>'pressing',
                '/Tempo/iu'=>'tempo','/Aufbau/iu'=>'buildup_risk','/Breite/iu'=>'attacking_width') as $pattern=>$field)
                if(preg_match($pattern,$text)) {
                    if(!in_array($field,$changed,true))return array('valid'=>false,'failure'=>'unchanged:'.$field,'proofs'=>array());
                    $temporalProofs['changed:'.$field]=$flags['tactical_change']['after'][$field]??null;
                }
        }
        // Detect a conservative set of legacy concrete claims, without rewriting prose.
        foreach(array('/nach .*Flanke|nach .*Hereingabe/iu'=>'requires_cross',
            '/nach .*Solo|nach .*Dribbling|dribbelt|dribbelnd/iu'=>'requires_dribble',
            '/Kopfball|köpft|per Kopf/iu'=>'requires_header',
            '/Durchsteckpass|Steilpass|Pass (?:hinter|durch) die (?:Abwehr|Kette)/iu'=>'requires_through_ball',
            '/(?:direkt|rollt|geht|fliegt) (?:ins|in das) Seitenaus/iu'=>'requires_out_of_bounds',
            '/(?:zu |einen? |der )flachen? Pass/iu'=>'requires_low_pass',
            '/Torlinientechnik|Torlinien-Technik|\bGLT\b/iu'=>'requires_goal_line',
            '/\bVAR\b|Videoassistent/iu'=>'requires_var',
            '/kein Abseits|lag kein Abseits/iu'=>'requires_var_offside') as $pattern=>$fact)
            if(preg_match($pattern,$text))$contract[$fact]=true;
        $proofs=$temporalProofs;
        unset($contract['claims']);
        foreach($contract as $field=>$expected) {
            if(array_key_exists($field,$facts)) {
                if(!is_bool($expected) || $facts[$field]!==$expected)return array('valid'=>false,'failure'=>$field,'proofs'=>$proofs);
                $proofs[$field]=$facts[$field];continue;
            }
            if(in_array($field,array('distance_range','chance_quality_range'),true)) {
                $actual=$scene[$field==='distance_range'?'distance':'chance_quality'];
                if(!is_array($expected) || count($expected)!==2 || $actual===null || $actual<$expected[0] || $actual>$expected[1])return array('valid'=>false,'failure'=>$field,'proofs'=>$proofs);
            } else {
                $actual=$field==='outcome'?$scene['event_subtype']:($scene[$field]??$flags[$field]??null);
                if($actual===null || (is_array($expected)?!in_array($actual,$expected,true):$actual!==$expected))return array('valid'=>false,'failure'=>$field,'proofs'=>$proofs);
            }
            $proofs[$field]=$actual;
        }
        return array('valid'=>true,'proofs'=>array_merge($proofs,$claims['proofs']),'declared_requirements'=>count($contract),'claim_contract'=>$claims);
    }
}
