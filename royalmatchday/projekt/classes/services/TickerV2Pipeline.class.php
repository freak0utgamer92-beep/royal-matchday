<?php
/** Output-only orchestration: facts -> relevance -> library -> scored template. */
final class TickerV2Pipeline {
    private static $history=array();
    private static $lastOutput=array();
    private static $rejectedTexts=array();
    public static function rejectedTexts($matchId){return array_values(self::$rejectedTexts[(int)$matchId]??array());}
    public static function resetAudit($matchId){unset(self::$rejectedTexts[(int)$matchId]);}
    private static function rejectText($matchId,array $row,$reason,$eventId) {
        if(class_exists('LocalTickerUsageAudit',false))LocalTickerUsageAudit::reject($row,$reason);
        // Detailed row diagnostics are a local opt-in proof, never an unbounded
        // process-wide archive in a live scheduler worker.
        if(!defined('BLUEPRINT_SEMANTIC_AUDIT') || !BLUEPRINT_SEMANTIC_AUDIT)return;
        $key=(int)$row['id'].':'.$reason;$entry=&self::$rejectedTexts[(int)$matchId][$key];
        if(!$entry)$entry=array('message_id'=>(int)$row['id'],'category'=>$row['actiontype']??'',
            'text_hash'=>hash('sha256',(string)($row['nachricht']??'')),'reason'=>$reason,'count'=>0,'example_event_ids'=>array());
        $entry['count']++;if(count($entry['example_event_ids'])<4 && !in_array($eventId,$entry['example_event_ids'],true))$entry['example_event_ids'][]=$eventId;
    }
    public static function lastOutput($matchId) { return self::$lastOutput[(int)$matchId]??null; }
    public static function resetHistory($matchId) { unset(self::$history[(int)$matchId],self::$lastOutput[(int)$matchId]); }
    public static function checkpointHistory($matchId) {return self::$history[(int)$matchId]??null;}
    public static function restoreCheckpointHistory($matchId,array $history) {
        foreach(array('seen','used_event_ids','texts','templates','template_hashes','openings') as $key)
            if(!isset($history[$key]) || !is_array($history[$key]))throw new LogicException('Invalid persisted editorial selection state');
        // Older checkpoints predate the public-opening window.  They remain
        // readable, but every new checkpoint persists it so a resumed worker
        // makes the same anti-repetition choice as an uninterrupted one.
        if(!isset($history['public_openings']))$history['public_openings']=array();
        if(!is_array($history['public_openings']))throw new LogicException('Invalid persisted public-opening state');
        self::$history[(int)$matchId]=$history;
    }
    public static function hasPublished($matchId,$key) { return !empty(self::$history[(int)$matchId]['seen'][$key]); }
    public static function deferForContinuation(array $scene) {
        // Restarts belong to their real continuation, rather than a repeated
        // standalone preparation line. Minute-end flushes still publish them
        // when no continuation was calculated in the current worker segment.
        if(in_array($scene['event_type']??'',array('throw_in','goal_kick'),true))return true;
        if(($scene['event_type']??'')==='sprint_duel' && ($scene['event_subtype']??'')==='sprintduell_ball_erreicht'
            && !empty($scene['flags']['race_resolution']))return false;
        if(($scene['event_type']??'')==='second_ball' && ($scene['event_subtype']??'')==='won')return true;
        return ($scene['event_type']??'')==='sprint_duel' && in_array($scene['event_subtype']??'',
            array('sprintduell_angreifer_gewonnen','sprintduell_gleichauf','sprintduell_ball_erreicht'),true);
    }
    public static function restoreHistory($matchId,array $outputs) {
        $h=array('seen'=>array(),'used_event_ids'=>array(),'texts'=>array(),'templates'=>array(),'template_hashes'=>array(),'openings'=>array(),'public_openings'=>array(),'last'=>-20,'phases'=>0,'phase_last'=>-20);
        foreach($outputs as $v) {
            if(empty($v['visible']))continue;
            $incidentId=$v['scene_context']['flags']['decision_incident']['incident_id']??null;
            if($incidentId)$h['published_incidents'][$incidentId]=true;
            foreach($v['composition']['engine_event_ids']??array() as $eventId)$h['used_event_ids'][(int)$eventId]=true;
            $h['seen'][$v['dedupe_key']??($v['minute'].':'.$v['event_id'].':'.$v['event_type'])]=true;
            // The live repeat window stores the COMPOSED public paragraph.
            // A source-ending hash describes a different string and can reject
            // a different template after a worker restart.
            $h['texts'][]=hash('sha256',$v['text']);
            if(($v['fallback_level']??'')==='context')$h['templates'][]=(int)$v['message_id'];
            if(!empty($v['source_template_hash']))$h['template_hashes'][]=$v['source_template_hash'];
            $h['openings'][]=$v['opening']??'';
            $h['public_openings'][]=array('minute'=>(int)$v['minute'],'opening'=>$v['public_opening']??NarrativeSceneWriter::opening($v['text'],$v['scene_context']??array()));
            if ((int)$v['minute']>=$h['last'])
                $h['reports_this_minute']=(int)$v['minute']===$h['last']?($h['reports_this_minute']??0)+1:1;
            if ((int)$v['minute']>=$h['last']) $h['last_importance']=$v['importance']??'';
            $h['last']=max($h['last'],(int)$v['minute']);
            if (isset($v['editorial_rhythm'])) {
                $rhythm=(string)$v['editorial_rhythm'];
                $h['rhythm'][$rhythm]=max($h['rhythm'][$rhythm]??-20,(int)$v['minute']);
            }
            if(($v['event_type']??'')==='tactical_observation') {$h['phases']++;$h['phase_last']=max($h['phase_last'],(int)$v['minute']);}
        }
        $h['texts']=array_slice($h['texts'],-24);$h['templates']=array_slice($h['templates'],-24);$h['openings']=array_slice($h['openings'],-12);
        $h['template_hashes']=array_slice($h['template_hashes'],-24);
        $h['public_openings']=array_slice($h['public_openings']??array(),-12);
        if(!isset(self::$history[(int)$matchId]))self::$history[(int)$matchId]=$h;
    }
    private static function midfieldScene(array $event): ?string {
        if (($event['event_type']??'')==='goalkeeper_control' && ($event['outcome']??'')==='caught'
            && !empty($event['flags']['delivery_resolution'])) return 'cross_caught';
        if (TickerV2ContentBinding::throwInCategory($event)!==null) return 'throw_in';
        if (TickerV2ContentBinding::cutbackCategory($event)!==null || !empty($event['flags']['box_entry'])) return 'box_entry';
        if (!empty($event['flags']['keeper_distribution'])) return 'keeper_distribution';
        if (TickerV2ContentBinding::isForwardTransition($event)) return 'counter_build_up';
        if (($event['flags']['physical_model']??'')!=='discrete_pitch_v1') return null;
        $flags=$event['flags'];
        if (($event['event_type']??'')==='sprint_duel' && ($flags['race_resolution']['kind']??'')==='through_pass'
            && isset($flags['race_resolution']['runner_retained'])) return 'through_race';
        if (($event['event_type']??'')==='ball_carry' && ($flags['progress_cells']??0)>0) return 'carry';
        if (in_array($event['event_type']??'',['pass_completed','long_pass_completed'],true)
            && ($flags['pass_path']['outcome']??'')==='received') {
            if (TickerV2ContentBinding::contextMatchesCategory($event,'Spielaufbau_Seitenverlagerung')
                && isset($flags['pass_path']['source_cell'],$flags['pass_path']['target_cell'])) return 'switch';
            if (!empty($event['roles']['presser']['id'])) return 'pressure_pass';
            if (!empty($flags['resolved_backpass'])) return 'backpass';
            if ($event['event_type']==='long_pass_completed') return 'long_pass';
        }
        $roles=$event['roles']??[];
        return match ($event['event_type']??'') {
            'dribble_completed' => !empty($event['flags']['dribble_resolution']['succeeded'])
                && !empty($roles['winner']['id']) && !empty($roles['loser']['id']) ? 'dribble' : null,
            'duel_ball_won' => !empty($roles['winner']['id']) && !empty($roles['loser']['id'])
                ? (($event['flags']['dribble_resolution']['succeeded']??null)===false ? 'dribble' : 'duel') : null,
            'pass_intercepted' => !empty($roles['passer']['id']) && !empty($roles['receiver']['id'])
                && !empty($roles['interceptor']['id']) ? 'interception' : null,
            default => null,
        };
    }

    private static function routineAttempt(array $event): bool {
        $flags=$event['flags']??[];
        return ($flags['physical_model']??'')==='discrete_pitch_v1' && ($event['event_type']??'')==='shot'
            && in_array($event['outcome']??'',['wide','over','blocked'],true)
            && (int)($flags['chance_quality']??100)<55 && empty($flags['big_chance'])
            && empty($flags['direct_free_kick']) && empty($flags['frame_part']) && empty($flags['goal_line_decision']);
    }

    public static function relevance(array $scene) {
        $type=$scene['event_type']; $flags=$scene['flags'];
        if (in_array($type,array('goal','penalty','red_card','second_yellow_card','var_review','goal_line_review','match_boundary'),true)) return 'A';
        // The engine records direct/indirect free-kick goals as free_kick,
        // not as a second goal event. They must never enter routine cooldown.
        if($type==='free_kick' && ($scene['event_subtype']==='goal' || !empty($flags['goal'])))return 'A';
        if(in_array($flags['goal_line_decision']??'',array('goal','no_goal'),true)
            || in_array($flags['var_decision']??'',array('confirmed','overturned','penalty','no_penalty','penalty_withdrawn','red_confirmed','red_withdrawn'),true))return 'A';
        if ($type==='position_change' && !empty($flags['position_before']) && !empty($flags['position_after'])) return 'B';
        if ($type==='injury' && !empty($flags['substitution_required'])) return 'A';
        if ($type==='foul' && (($flags['decision_incident']['restart']??'')==='penalty' || ($scene['event_subtype']??'')==='penalty')) return 'A';
        
        // Category B: Major match actions (shots, saves, corners, dangerous free kicks, cards, subs)
        if (in_array($type, array('shot', 'corner', 'offside', 'yellow_card', 'injury', 'substitution', 'substitution_preparation', 'tactical_change', 'weather'), true)
            || !empty($flags['big_chance'])
            || in_array($scene['event_subtype'], array('shot', 'post_on_target', 'post_off_target', 'goal_line_clearance', 'saved', 'blocked', 'wide', 'over'), true)) return 'B';

        if ($type==='ball_carry' && !empty($flags['counterattack']) && ($flags['transition_resolution']['progress_cells']??0)>=3) return 'B';

        // Routine actions (individual dribbles, sprint duels, standard passes) are C
        if (in_array($type, array('match_phase', 'tactical_observation'), true)) return 'D';
        if (in_array($type, array('pass_completed', 'possession'), true) && empty($flags['creates_chance']) && empty($flags['scene_category'])) return 'C';
        return 'C';
    }
    /**
     * A physical ledger records every restart and duel.  The public report
     * must not turn that ledger into a line-by-line protocol: the event stays
     * available to a later chance/card/goal scene through its causal links.
     *
     * This deliberately only hides routine interruptions.  It never filters a
     * card, a penalty, a direct free-kick attempt, an injury, a VAR/GLT review
     * or a recorded boundary chain (pass-out -> throw-in).
     */
    private static function deferRoutineInterruption(array $scene) {
        $type=(string)($scene['event_type']??'');$subtype=(string)($scene['event_subtype']??'');$flags=(array)($scene['flags']??array());
        // The offside clause already states the indirect-free-kick restart.
        // Publishing the immediate retake produces a second announcement of
        // the same decision rather than a new reportable football action.
        if($type==='indirect_free_kick' && !empty($flags['v21_cause_event_id']))return true;
        if($type==='free_kick')
            return $subtype!=='goal' && empty($flags['indirect']) && in_array($subtype,array('short_pass','free_kick','restart'),true);
        if($type==='foul') {
            $incident=(array)($flags['decision_incident']??array());
            $card=(string)($incident['final_card_decision']??$incident['initial_card_decision']??'none');
            if(in_array($card, array('yellow','second_yellow','red'), true)) {
                return true; // Defer standalone foul; let card event narrate the foul + card together!
            }
            return false;
        }
        // Let possession-winning interceptions and counterattack ball wins trigger their own DB categories!
        if (in_array($type, array('duel_ball_won', 'pass_intercepted'), true) && !empty($flags['counterattack'])) {
            return false;
        }
        // Let trick dribbles and 1v1 duels trigger Dribbling categories instead of always swallowing them.
        if (($type === 'dribble_completed' && !empty($flags['after_trick'])) || $type === 'one_vs_one') {
            return false;
        }
        return in_array($type,array('duel_ball_won','dribble_completed','one_vs_one','pass_intercepted'),true);
    }
    public static function decide(SimulationMatch $match,array $library,array $hints,array $fallbackNames=array(),array $storedHistory=array(),$closeSegment=false) {
        $event=StandardMatchEventService::currentContext($match);
        $scene=TickerSceneContext::fromMatch($match,$event);
        if (!$scene) return array('visible'=>false,'reason'=>'missing_engine_context');
        if(($scene['flags']['physical_model']??'')==='discrete_pitch_v1'
            && ($scene['event_type']==='pass_out' || ($scene['event_type']==='defensive_action' && $scene['event_subtype']==='pass_deflected'))
            && TickerV2ContentBinding::cutbackCategory($event)===null)
            return array('visible'=>false,'reason'=>'boundary_contact_waits_for_recorded_restart','scene_context'=>$scene);
        if($scene['event_type']==='match_phase' && TickerV21SceneComposer::clause($event,$scene)==='')
            return array('visible'=>false,'reason'=>'no_evidenced_development_for_interim','scene_context'=>$scene);
        $roleFailures=TickerV2RoleValidator::failures($scene);
        if($roleFailures)return array('visible'=>false,'reason'=>'invalid_role_teams','role_failures'=>$roleFailures,'scene_context'=>$scene);
        if(in_array($scene['event_type'],array('tactical_observation','tactical_change','defensive_action'),true)
            && TickerV2ContentBinding::cutbackCategory($event)===null
            && TickerV21SceneComposer::clause($event,$scene)==='')
            return array('visible'=>false,'reason'=>'no_typed_evidence_for_editorial_claim','scene_context'=>$scene);
        $id=(int)$match->id;
        if (!isset(self::$history[$id])) self::$history[$id]=array('seen'=>array(),'used_event_ids'=>array(),'texts'=>array(),'templates'=>array(),'template_hashes'=>array(),'openings'=>array(),'public_openings'=>array(),'last'=>-20,'phases'=>0,'phase_last'=>-20);
        $history=&self::$history[$id];
        $incidentId=$scene['flags']['decision_incident']['incident_id']??null;
        if($scene['event_type']==='foul' && $incidentId && isset($history['published_incidents'][$incidentId]))
            return array('visible'=>false,'reason'=>'incident_already_explained','scene_context'=>$scene);
        $history['phases']=max($history['phases'],(int)($storedHistory['phases']??0));
        $history['phase_last']=max($history['phase_last'],(int)($storedHistory['phase_last']??-20));
        $importance=self::relevance($scene);
        $formationStart=$scene['event_type']==='tactical_observation' && ($scene['flags']['scene_category']??'')==='Formation_Startstruktur';
        $key=$scene['minute'].':'.$scene['event_id'].':'.$scene['event_type'];
        if($scene['event_type']==='match_boundary')$key='boundary:'.$scene['event_subtype'].':'.($scene['flags']['period']??'').':'.($scene['flags']['added_minutes']??'');
        if($scene['event_type']==='match_boundary' && $scene['event_subtype']==='kickoff_after_goal')
            $key.=':goal:'.(int)($scene['flags']['v21_cause_event_id']??$scene['event_id']);
        if(isset($scene['flags']['decision_source_event_id']))$key='review:'.$scene['flags']['decision_source_event_id'].':'.$scene['event_type'];
        if($scene['event_type']==='substitution_preparation') {
            $planned=$scene['flags']['planned_substitutions']??array();
            $pairs=array();foreach($planned as $sub)$pairs[]=(int)$sub['out'].':'.(int)$sub['in'];sort($pairs);
            $key='preparation:'.$scene['acting_team_id'].':'.implode(',',$pairs);
        }
        if (isset($history['seen'][$key])) return array('visible'=>false,'reason'=>'duplicate_event','scene_context'=>$scene);
        if(isset($history['used_event_ids'][$scene['event_id']]))return array('visible'=>false,'reason'=>'duplicate_chain_event','scene_context'=>$scene);
        // The through pass and its immediately recorded race share the same result.
        if (($scene['flags']['pass_path']['model']??'')==='discrete_through_pass_race_v1'
            && in_array($scene['event_type'],['pass_completed','pass_intercepted'],true) && !$closeSegment)
            return ['visible'=>false,'reason'=>'through_pass_waits_for_race','scene_context'=>$scene];
        $minutesSinceLast=(int)$scene['minute']-(int)$history['last'];
        $longSilence=$minutesSinceLast>=3;
        $midfield=self::midfieldScene(TickerV2ContentBinding::event($scene));
        $window=match($midfield) {
            'box_entry','counter_build_up','cross_caught'=>3,
            'interception','duel','dribble','throw_in'=>6,
            'backpass','carry','long_pass'=>12,
            default=>8,
        };
        $showMidfield=$midfield!==null && $scene['minute']-($history['rhythm'][$midfield]??-20)>=$window;
        // Allow one resolved incident after a routine report; never split its causal chain.
        $interim=($scene['event_type']==='match_phase' && !empty($scene['flags']['phase_evidence']))
            || ($scene['event_type']==='tactical_observation' && !empty($scene['flags']['evidence']) && !empty($scene['flags']['scene_category']));
        $extra=$minutesSinceLast===0 && ($importance==='C' || $interim)
            && ($history['reports_this_minute']??1)===1
            && ($interim || $scene['event_type']==='foul' || ($showMidfield && in_array($midfield,['throw_in','cross_caught','through_race'],true)))
            && !isset($history['used_event_ids'][$scene['flags']['v21_cause_event_id']??0])
            && (!$interim || ($history['last_importance']??'')==='C');
        if (!$formationStart && !$extra && $minutesSinceLast===0 && !in_array($importance,['A','B'],true))
            return ['visible'=>false,'reason'=>'minute_already_reported','scene_context'=>$scene];
        $standaloneThrow=$midfield==='throw_in' && $showMidfield;
        if ($midfield==='throw_in' && !$standaloneThrow) {
            return ['visible'=>false,'reason'=>'throw_in_report_window','scene_context'=>$scene];
        }
        $routineAttempt=self::routineAttempt($event);
        if ($routineAttempt && $scene['minute']-($history['rhythm']['routine_shot']??-20)<3) {
            return ['visible'=>false,'reason'=>'routine_shot_within_report_window','scene_context'=>$scene];
        }
        if ($scene['event_type']==='pass_intercepted' && !empty($scene['flags']['interceptor_is_goalkeeper'])
            && !empty($scene['flags']['delivery_resolution']) && empty($scene['flags']['pass_path']['inaccurate'])
            && !empty($scene['flags']['assist_type']))
            return ['visible'=>false,'reason'=>'keeper_contact_pending','scene_context'=>$scene];
        if(!in_array($importance,array('A','B','C'),true)
            && in_array($scene['event_type'],array('pass_completed','long_pass_completed','ball_carry','throw_in','goal_kick','possession'),true)
            && empty($scene['flags']['creates_chance'])
            && !$longSilence)
            return array('visible'=>false,'reason'=>'routine_retained_without_standalone_report','scene_context'=>$scene);
        if(!$closeSegment && !$standaloneThrow && self::deferForContinuation($scene))return array('visible'=>false,'reason'=>'sprint_retained_until_scene_resolution','scene_context'=>$scene);
        if($scene['event_type']==='sprint_duel' && TickerV21SceneComposer::clause($event,$scene)==='')
            return array('visible'=>false,'reason'=>'unresolved_sprint_retained_in_chain','scene_context'=>$scene);
        if($scene['event_type']==='corner' && !TickerV2ContentBinding::isCornerFollowupCategory($scene['flags']['scene_category']??'')
            && in_array($scene['event_subtype'],array('awarded','deflected_for_corner','goal_delivery'),true))
            return array('visible'=>false,'reason'=>'corner_origin_retained_for_delivery','scene_context'=>$scene);
        if(!$showMidfield && !$standaloneThrow && self::deferRoutineInterruption($scene) && $importance!=='B' && !$longSilence)
            return array('visible'=>false,'reason'=>'routine_fact_retained_for_later_causal_scene','scene_context'=>$scene);
        if(!$closeSegment && !$showMidfield && !$standaloneThrow && TickerV2EventChain::isMicroEvent($event))return array('visible'=>false,'reason'=>'chain_microevent','scene_context'=>$scene);
        if (!$closeSegment && $importance==='E' && !$longSilence) return array('visible'=>false,'reason'=>'internal_microevent','scene_context'=>$scene);
        if($scene['event_type']==='substitution_preparation') {
            $planned=$scene['flags']['planned_substitutions']??array();
            // Preparation is optional, not a mandatory second announcement.
            // Normal singles and unknown/immediate execution stay internal.
            $scheduled=array_column($planned,'scheduled_minute');
            if(count($planned)<2 || count($scheduled)!==count($planned) || min($scheduled)-$scene['minute']<2)
                return array('visible'=>false,'reason'=>'redundant_substitution_preparation','scene_context'=>$scene);
        }
        if ($importance==='D' && $scene['event_type']!=='match_phase' && !$formationStart) {
            $evidence=array_filter($match->standardEventHistory,function($e)use($scene){return (int)$e['minute']>=$scene['minute']-5 && (int)$e['minute']<$scene['minute'] && !in_array($e['event_type'],array('match_phase','tactical_observation'),true);});
            $minutes=array_unique(array_column($evidence,'minute'));
            if (count($evidence)<4 || count($minutes)<3 || $history['phases']>=6 || $scene['minute']-$history['phase_last']<12)
                return array('visible'=>false,'reason'=>'phase_evidence_or_cooldown','scene_context'=>$scene);
        }
        $terminal=in_array($scene['event_type'],array('shot','goal','corner','free_kick','indirect_free_kick','offside','foul','penalty','pass_intercepted','pass_out','goalkeeper_sweep','throw_in','sprint_duel','second_ball','injury','treatment','dropped_ball','goal_kick','position_change'),true);
        // Fouls always get reported regardless of cooldown — they are concrete
        // incidents that affect match flow and statistics.
        $isFoul = ($scene['event_type']==='foul');
        if (!$closeSegment && !$terminal && !$showMidfield && $importance==='C' && !$isFoul && $scene['minute']-$history['last']<($longSilence ? 0 : 2)) return array('visible'=>false,'reason'=>'independent_routine_cooldown','scene_context'=>$scene);
        if($scene['event_type']==='match_phase' && empty($scene['flags']['phase_evidence']))return array('visible'=>false,'reason'=>'unconfirmed_phase','scene_context'=>$scene);
        $candidates=array(); $anchor=null;
        $diagnostics=array('families'=>0,'family_rejected'=>0,'role_rejected'=>0,'hard_rejected'=>0,'contract_rejected'=>0,'placeholder_rejected'=>0,'repeat_rejected'=>0);
        $failureGroups=array();
        // Hints are content indexes only. Engine validation rejects mismatching families.
        foreach (TickerV2TextFamily::categories($scene,$library,$hints,$match->laboratoryCoverage) as $category) {
            if(class_exists('LocalTickerUsageAudit',false))LocalTickerUsageAudit::category($category,$library[$category]??array());
            $match->laboratoryCoverage?->category($category);
            $diagnostics['families']++;
            if (!TickerV2ContentBinding::allows($scene,$category)) {$diagnostics['family_rejected']++;
                $match->laboratoryCoverage?->reject($library[$category]??[],'family_binding');
                if(class_exists('LocalTickerUsageAudit',false))LocalTickerUsageAudit::upstream($library[$category]??array(),'family_binding');continue;}
            if (!isset($library[$category])) continue;
            $match->laboratoryCoverage?->allowed($category);
            // Legacy callback names are not authoritative semantic roles.
            $names=TickerV2ContentBinding::names($scene,$category);
            if (!self::namesKnown($match,$names)) {$diagnostics['role_rejected']++;
                $match->laboratoryCoverage?->reject($library[$category],'unknown_roles');
                if(class_exists('LocalTickerUsageAudit',false))LocalTickerUsageAudit::upstream($library[$category],'unknown_roles');continue;}
            $rows=array_map(fn($row)=>R31LibrarySceneContract::prepare($row,$scene),$library[$category]);
            // Decisions use the same verified database templates as other events.
            // Unknown motives/participants are rejected by the existing contracts.
            $competition=CompetitionContextService::contextFromSimulationMatch($match);
            $ids=CompetitionContextService::selectMessageIdsWithFallback($rows,$competition['competition_type'],$competition['phase']);
            $selection=TickerV2TextMatcher::candidates($match,$scene,$category,$rows,$ids,$names);
            $allowedIds=array_fill_keys(array_map('intval',$ids),true);
            $matchedIds=array_fill_keys($selection['ids'],true);
            foreach ($rows as $row) {
                $textId=(int)$row['id'];
                if (!isset($allowedIds[$textId])) {
                    $match->laboratoryCoverage?->text($textId,'competition_context');
                    continue;
                }
                if (!isset($matchedIds[$textId])) continue;
                $row=TickerLibrarySemanticContract::repair($row);
                $match->laboratoryCoverage?->text((int)$row['id'],'offered');
                if(class_exists('LocalTickerUsageAudit',false))LocalTickerUsageAudit::offer($row);
                if (!$anchor) $anchor=array('id'=>(int)$row['id'],'category'=>$category);
                $contract=TickerV2TextContract::evaluate($row,$scene);
                if (empty($contract['valid'])) {
                    $diagnostics['contract_rejected']++;
                    $reason='contract:'.$contract['failure'];
                    $match->laboratoryCoverage?->text($textId,$reason);
                    self::rejectText($match->id,$row,$reason,$scene['event_id']);
                    continue;
                }
                if ($scene['event_type']==='tactical_observation' && preg_match('/\{sp\d+\}/i',$row['nachricht'])) {
                    // Team-level statistics do not prove which two players made a run.
                    $match->laboratoryCoverage?->text($textId,'team_observation_without_player_evidence');
                    continue;
                }
                $score=self::score($row,$scene,$contract);
                // Slot meanings are category-specific. Legacy templates are migrated before expansion.
                $rowNames=$names;
                $text=self::expand((string)$row['nachricht'],$rowNames,$scene,TickerV2ContentBinding::values($scene,$category),
                    $match->laboratoryCoverage,(int)$row['id']);
                if (trim($text)==='') {
                    $diagnostics['placeholder_rejected']++;
                    self::rejectText($match->id,$row,'missing_variable',$scene['event_id']);
                    continue;
                }
                $opening=mb_strtolower(implode(' ',array_slice(preg_split('/\s+/u',strip_tags($text)),0,5)));
                $templateHash=hash('sha256',trim((string)$row['nachricht']));
                if (in_array((int)$row['id'],$history['templates'],true) || in_array(hash('sha256',$text),$history['texts'],true)
                    || in_array($templateHash,$history['template_hashes'],true)) {$diagnostics['repeat_rejected']++;$match->laboratoryCoverage?->text((int)$row['id'],'repeat_window');self::rejectText($match->id,$row,'repeat_window',$scene['event_id']);continue;}
                $match->laboratoryCoverage?->text((int)$row['id'],'eligible');
                if(class_exists('LocalTickerUsageAudit',false))LocalTickerUsageAudit::candidate($row);
                $candidates[]=array('message_id'=>(int)$row['id'],'category'=>$category,'text'=>$text,'names'=>$rowNames,
                    'score'=>$score+(int)($selection['scores'][$textId]??0)+self::detailScore((string)$row['nachricht'],$rowNames,$scene),'opening'=>$opening,
                    'source_template_hash'=>$templateHash,
                    'semantic_repair'=>$row['semantic_repair']??null,'original_text_hash'=>$row['original_text_hash']??null,
                    'text_contract'=>$contract);
            }
        }
        $rotationKey=$match->id.':'.$key;
        $available=$match->laboratoryCoverage?->leastTriedVariants($candidates)??$candidates;
        // Avoid letting the largest generic family dominate every equally suitable scene.
        $sizes=array_count_values(array_column($available,'category'));
        foreach ($available as &$variant) {
            $family=$variant['category'];
            $variant['score']-=min(18,(int)floor(log($sizes[$family],2))*3);
            if ($family===($scene['flags']['scene_category']??null)) $variant['score']+=20;
            if ($family===match($midfield) {
                'pressure_pass'=>'Spielaufbau_Gegnerdruck','switch'=>'Spielaufbau_Seitenverlagerung','backpass'=>'Spielaufbau_Rueckpass',
                'carry'=>'Progressive_Carry','long_pass'=>'Spielaufbau_Langer_Ball',
                'box_entry'=>'Box_Entry','keeper_distribution'=>'Keeper_Spieleroeffnung',
                'counter_build_up'=>'Attacking_Transition',default=>null,
            }) $variant['score']+=24;
        }
        unset($variant);
        usort($available,function($a,$b)use($rotationKey){return $b['score']<=>$a['score']
            ?: strcmp(hash('sha256',$rotationKey.':'.$a['message_id']),hash('sha256',$rotationKey.':'.$b['message_id']));});
        $selected=null;
        if($available) {
            $hash=hash('sha256',$rotationKey.':verified-library-rotation');
            // Rank still matters, while the last ranked candidate keeps a chance.
            $count=count($available);
            $draw=(hexdec(substr($hash,0,8))+0.5)/4294967296;
            $rank=min($count-1,(int)floor($count*(1-sqrt(1-$draw))));
            $selected=$available[$rank];
        }
        $fallback='context';
        $physical=StandardMatchEventService::currentContext($match);
        $hasRecordedClause=TickerV21SceneComposer::clause($physical,$scene)!=='';
        $metadataEvent=in_array($scene['event_type'],array('goal','yellow_card','red_card','second_yellow_card','injury','penalty','var_review','goal_line_review','substitution','match_boundary'),true)
            || ($scene['event_type']==='free_kick' && $scene['event_subtype']==='goal') || $importance==='A';
        if(!$anchor && ($metadataEvent || $hasRecordedClause)) {
            // The legacy report join needs a text ID. It is an FK anchor only,
            // never permission to display an unrelated database commentary.
            foreach($library as $category=>$rows) if($rows) {$anchor=array('id'=>(int)$rows[0]['id'],'category'=>$category);break;}
        }
        if (!$selected && $anchor && ($metadataEvent || $hasRecordedClause)) {
            // Preserve the real decision/card/substitution as metadata when no
            // safe database prose exists. Do not manufacture a commentator line.
            $selected=array('message_id'=>$anchor['id'],'category'=>$anchor['category'],'text'=>'','names'=>array(),'score'=>0,'opening'=>'');
            $fallback='event_metadata';
        }
        if (!$selected) return array('visible'=>false,'reason'=>'no_safe_content','scene_context'=>$scene,'selection_failures'=>$failureGroups,'selection_diagnostics'=>$diagnostics);
        if($fallback==='context') {
            $match->laboratoryCoverage?->text($selected['message_id'],'selected');
            if(class_exists('LocalTickerUsageAudit',false))LocalTickerUsageAudit::selected($selected);
        }
        $visual=in_array($scene['event_type'],array('goal','yellow_card','red_card','second_yellow_card','injury','penalty','var_review','goal_line_review'),true)?'special':'normal';
        if($scene['event_type']==='free_kick' && $scene['event_subtype']==='goal')$visual='special';
        if (in_array($scene['flags']['goal_line_decision']??'',array('goal','no_goal'),true)
            || in_array($scene['flags']['var_decision']??'',array('confirmed','overturned'),true)) $visual='special';
        $output=array_merge($selected,array('visible'=>true,'importance'=>$importance,'visual_type'=>$visual,'event_id'=>$scene['event_id'],
            'minute'=>$scene['minute'],'stoppage_time'=>$scene['stoppage_time'],'event_type'=>$scene['event_type'],
            'event_subtype'=>$scene['event_subtype'],'team_id'=>$scene['acting_team_id'],'player_ids'=>self::roleIds($scene['roles']),
            'scene_context'=>$scene,'event_chain_id'=>$scene['event_chain_id'],'fallback_level'=>$fallback,'candidate_count'=>count($candidates)));
        $output['selection_diagnostics']=$diagnostics;
        $output['selection_failures']=$failureGroups;
        $output['source_text_hash']=hash('sha256',$selected['text']);
        $output['commentary_source']=$fallback==='context'?'database':'event_metadata';
        $output['commentary_contract']='blueprint-master-20261017';
        $output['scene_context']['recent_public_openings']=array_values(array_filter($history['public_openings']??array(),
            fn($prior)=>(int)$scene['minute']-(int)$prior['minute']<=5));
        $output=TickerV21SceneComposer::compose($output,(array)$match->standardEventHistory,$history['used_event_ids']??array());
        if ($fallback==='context' && empty($output['library_text_used']) && ($output['commentary_source']??'')!=='database') {
            $match->laboratoryCoverage?->text($selected['message_id'],'composer_replacement');
        }
        $output['public_opening']=NarrativeSceneWriter::opening($output['text'],$scene);
        unset($output['scene_context']['recent_public_openings']);
        if(!empty($scene['flags']['penalty_shootout'])) {
            $pk=$scene['flags']['shootout_score'];
            $standing='Stand im Elfmeterschießen: '.(int)$pk['home'].':'.(int)$pk['away'].'.';
            if(!preg_match('/^\d+\. Versuch im Elfmeterschießen:/u',$output['text']))
                $output['text']='Versuch '.(int)$scene['flags']['shootout_attempt'].' – '.$scene['acting_team_name'].': '.$output['text'];
            if(strpos($output['text'],$standing)===false)$output['text'].=' '.$standing;
        }
        $output['output_claim_contract']=!empty($output['composition'])
            ? array('unproven'=>array(),'validation'=>'typed_event_clauses_and_recognised_library_claims_only',
                'full_text_semantics_verified'=>false,'source_event_ids'=>$output['composition']['engine_event_ids'])
            : TickerV2TextContract::evaluateClaims(array('nachricht'=>$output['text']),$scene);
        // Only placeholder expansion is allowed after selection; no composition.
        if($output['output_claim_contract']['unproven']) {
            if ($fallback==='context') $match->laboratoryCoverage?->text($selected['message_id'],'unproven_final_claim');
            return array('visible'=>false,'reason'=>'unproven_final_claim',
                'scene_context'=>$scene,'selection_failures'=>$failureGroups,'output_claim_contract'=>$output['output_claim_contract']);
        }
        $history['seen'][$key]=true;
        if($incidentId)$history['published_incidents'][$incidentId]=true;
        foreach($output['composition']['engine_event_ids']??array() as $eventId)$history['used_event_ids'][(int)$eventId]=true;
        $history['texts']=array_slice(array_merge($history['texts'],array(hash('sha256',$output['text']))),-24);
        if($fallback==='context')$history['templates']=array_slice(array_merge($history['templates'],array($selected['message_id'])),-24);
        if(!empty($selected['source_template_hash']))$history['template_hashes']=array_slice(array_merge($history['template_hashes'],array($selected['source_template_hash'])),-24);
        $history['openings']=array_slice(array_merge($history['openings'],array($selected['opening'])),-12);
        $history['public_openings']=array_slice(array_merge($history['public_openings']??array(),
            array(array('minute'=>(int)$scene['minute'],'opening'=>$output['public_opening']))),-12);
        $history['reports_this_minute']=$minutesSinceLast===0?($history['reports_this_minute']??1)+1:1;
        $history['last_importance']=$importance;
        $history['last']=$scene['minute'];
        if ($importance==='D' && $scene['event_type']==='tactical_observation') { $history['phases']++; $history['phase_last']=$scene['minute']; }
        $output['dedupe_key']=$key;
        $rhythm=$routineAttempt?'routine_shot':($scene['event_type']==='throw_in'?'throw_in':$midfield);
        if ($rhythm!==null) {
            $output['editorial_rhythm']=$rhythm;
            $history['rhythm'][$rhythm]=(int)$scene['minute'];
        }
        self::$lastOutput[$id]=$output;
        return $output;
    }
    public static function score(array $row,array $scene,?array $contract=null) {
        $contract??=TickerV2TextContract::evaluate($row,$scene);
        $text=(string)($row['nachricht']??''); $score=10;
        $flags=$scene['flags'];
        $chainTypes=array_column($scene['event_chain'],'event_type');
        if (in_array($scene['event_type'],array('shot','goal'),true)) {
            $claims=array(
                '/Kopfball|köpft|per Kopf/iu'=>in_array($scene['shot_type'],array('header','head'),true),
                '/Fallrückzieher|Fallrueckzieher/iu'=>$scene['shot_type']==='bicycle',
                '/dribbel|dribbling|lässt .* stehen|laesst .* stehen/iu'=>in_array('dribble_completed',$chainTypes,true),
                '/Konter|schaltet sofort um/iu'=>!empty($flags['counterattack']),
                '/nach .*Flanke|nach .*Hereingabe/iu'=>in_array($scene['pass_type'],array('cross','cross_high','cross_low','half_space_cross','counter_cross','overlap_cross'),true),
                '/Abpraller|abprallenden Ball/iu'=>!empty($flags['rebound_source']) || ($flags['goal_flavor']??'')==='rebound',
                '/frei vor .*Tor|allein vor .*Tor/iu'=>!empty($flags['one_vs_one']),
            );
            foreach($claims as $pattern=>$supported) if(preg_match($pattern,$text) && $supported) {
                $score+=12;
            }
        }
        if (preg_match_all('/(\d{1,2})\s*(?:Metern?|m\b)/u',$text,$ranges) && $scene['distance']!==null) {
            foreach ($ranges[1] as $distance) if (abs((int)$distance-(int)$scene['distance'])<=3) $score+=14;
        }
        if (preg_match('/Fernschuss|Distanz|aus der Ferne/iu',$text) && $scene['distance']!==null && (int)$scene['distance']>=22) {
            $score+=10;
        }
        if (preg_match('/Großchance|Grosschance|riesige Chance/iu',$text) && (!empty($scene['flags']['big_chance']) || (int)$scene['chance_quality']>=61)) {
            $score+=10;
        }
        $score+=16*(int)($contract['declared_requirements']??0);
        return $score;
    }
    public static function expand($text,array $names,array $scene,array $typedValues=array(),?RmdLabCoverage $coverage=null,int $textId=0) {
        $map=array('{ma1}'=>$scene['acting_team_name'],'{ma2}'=>$scene['opponent_team_name']);
        $map['{team1}']=$scene['acting_team_name'];
        $map['{team2}']=$scene['opponent_team_name'];
        if (($scene['event_type']??'')==='injury') $map['{club}']=$scene['acting_team_name'];
        $map['{temp}']=(string)($scene['flags']['weather_temperature']??'');
        $map['{wind}']=(string)($scene['flags']['weather_wind']??'');
        foreach($names as $i=>$name) if($name!=='')$map['{sp'.($i+1).'}']=$name;
        foreach(array('attacker'=>'shooter','creator'=>'creator','assister'=>'assist','defender'=>'defender','goalkeeper'=>'goalkeeper','sub_in'=>'sub_in','sub_out'=>'sub_out') as $placeholder=>$role)
            if (!empty($scene['roles'][$role]['name'])) $map['{'.$placeholder.'}']=$scene['roles'][$role]['name'];
        $keeper=$scene['roles']['goalkeeper']??[];
        if (!empty($keeper['id']) && !empty($keeper['name'])) {
            $map['{tw}']=$keeper['name'];
            if (!empty($keeper['team_id']) && (int)$keeper['team_id']===(int)($scene['acting_team_id']??0)) $map['{tw1}']=$keeper['name'];
            if (!empty($keeper['team_id']) && (int)$keeper['team_id']===(int)($scene['opponent_team_id']??0)) $map['{tw2}']=$keeper['name'];
        }
        $map['{minute}']=(string)($scene['minute']??'');
        $map['{tr1}']='dem Trainer';
        $map['{tr2}']='dem gegnerischen Trainer';
        $expanded=strtr($text,array_filter(array_merge($map,$typedValues),static fn($value)=>trim((string)$value)!==''));
        if ($coverage && str_contains($expanded,'{')) {
            preg_match_all('/\{([a-z][a-z0-9_]*)\}/iu',$expanded,$remaining);
            foreach (array_unique($remaining[1]) as $placeholder) $coverage->text($textId,'missing_variable:'.$placeholder);
        }
        if (str_contains($expanded,'{')) return '';
        // Only explicit slots may introduce a player name.
        // Inflection after inserting a measured number; never change the value.
        return preg_replace(array('/\b1 zusätzliche Minuten\b/u','/\b1 Minuten bleiben\b/u'),
            array('1 zusätzliche Minute','1 Minute bleibt'),$expanded);
    }
    /** Rank existing safe prose, never replace generic words or invent actors.
     * Distinct known participants count once, not repeated sp1 occurrences. */
    public static function detailScore($template,array $names,array $scene) {
        $participants=array();
        if(preg_match_all('/\{sp([1-4])\}/',$template,$slots))foreach($slots[1] as $slot) {
            $name=trim((string)($names[(int)$slot-1]??''));
            if($name!=='')$participants[$name]=true;
        }
        foreach(array('attacker'=>'shooter','creator'=>'creator','assister'=>'assist','defender'=>'defender','goalkeeper'=>'goalkeeper','sub_in'=>'sub_in','sub_out'=>'sub_out') as $placeholder=>$role)
            if(strpos($template,'{'.$placeholder.'}')!==false && !empty($scene['roles'][$role]['name']))$participants[$scene['roles'][$role]['name']]=true;
        $score=min(4,count($participants))*18;
        // Reward explicit spatial metadata/placeholders, not unsupported prose.
        if(!empty($scene['zone']) && strpos($template,'{zone}')!==false)$score+=8;
        if(!empty($scene['side']) && strpos($template,'{side}')!==false)$score+=4;
        // Rank the existing prose, not new generated padding. Longer verified
        // descriptions are useful for chances/goals, not every routine pass.
        if(in_array($scene['event_type'],array('goal','shot','penalty','corner'),true))
            $score+=min(12,max(0,(int)((mb_strlen(strip_tags($template))-100)/20)));
        if(strpos($template,'{ma1}')!==false)$score+=10;
        if(preg_match('/Die Szene entwickelt sich|Aus der laufenden Aktion heraus|Mit guter Bewegung|Die Mannschaft bleibt dran/iu',$template))$score-=18;
        if(preg_match('/Tor für das Team|können stolz|bringt die Mannschaft weiter nach vorne/iu',$template))$score-=35;
        return $score;
    }
    private static function namesKnown(SimulationMatch $match,array $names) {
        $event=StandardMatchEventService::currentContext($match); $known=array();
        foreach ((array)($event['roles']??array()) as $role) if (!empty($role['name'])) $known[]=$role['name'];
        foreach ($names as $name) if ($name!=='' && !in_array($name,$known,true)) return false;
        return true;
    }
    private static function roleIds(array $roles) {
        return array_values(array_unique(array_filter(array_map(function($r){return (int)($r['id']??0);},$roles))));
    }
    public static function minimal(array $scene) {
        $r=$scene['roles']??array(); $actor=$r['shooter']['name']??$r['actor']['name']??''; $keeper=$r['goalkeeper']['name']??'';
        if($scene['event_type']==='pass_intercepted' && !empty($r['passer']['name'])) {
            $by=!empty($r['interceptor']['name'])?$r['interceptor']['name'].' fängt den Pass ab.':'Der Pass wird abgefangen.';
            return $r['passer']['name'].' spielt den Ball. '.$by;
        }
        if ($scene['event_type']==='shot' && $actor!=='') {
            $ends=array('saved'=>$keeper!==''?$keeper.' pariert.':'Der Abschluss wird gehalten.','wide'=>'Der Ball geht daneben.','over'=>'Der Ball geht ueber das Tor.','blocked'=>'Der Schuss wird geblockt.','post_on_target'=>'Der Ball trifft das Aluminium.','post_off_target'=>'Der Ball trifft das Aluminium.','goal_line_clearance'=>'Der Ball wird auf der Linie geklaert.');
            return isset($ends[$scene['event_subtype']])?$actor.' kommt zum Abschluss. '.$ends[$scene['event_subtype']]:'';
        }
        if (($scene['event_type']==='goal' || ($scene['event_type']==='free_kick' && $scene['event_subtype']==='goal')) && $actor!=='') {
            if(($scene['flags']['goal_flavor']??'')==='own_goal' && !empty($r['scorer']['name']))return 'Eigentor von '.$r['scorer']['name'].'. Der Treffer zählt für '.$scene['acting_team_name'].'.';
            return $actor.' trifft für '.$scene['acting_team_name'].'.';
        }
        if($scene['event_type']==='tactical_change') {
            $change=$scene['flags']['tactical_change']??array();$formation=null;$changed=false;
            foreach($change['changed_fields']??array() as $field) {
                $before=$change['before'][$field]??null;$after=$change['after'][$field]??null;
                if($before===null || $after===null || $before===$after)continue;
                $changed=true;
                if($field==='formation_preset')$formation='stellt von '.TacticalSystemService::getPresetLabel($before).' auf '.TacticalSystemService::getPresetLabel($after).' um';
            }
            return !$changed?'':$scene['acting_team_name'].($formation?' '.$formation.' und nimmt weitere taktische Anpassungen vor.':' nimmt eine taktische Anpassung vor.');
        }
        if ($scene['event_type']==='substitution' && !empty($r['sub_in']['name']) && !empty($r['sub_out']['name'])) {
            $reason=$scene['flags']['substitution_reason']??'normal';
            $prefix=$reason==='injury'?'Für '.$r['sub_out']['name'].' geht es nicht weiter. ':($reason==='tactical'?$scene['acting_team_name'].' verändert die Struktur. ':$scene['acting_team_name'].' wechselt. ');
            return $prefix.$r['sub_in']['name'].' ersetzt '.$r['sub_out']['name'].'.';
        }
        if($scene['event_type']==='penalty') {
            if($scene['event_subtype']==='awarded')return 'Elfmeter für '.$scene['acting_team_name'].'.';
            $suffix=$scene['event_subtype']==='goal'?'verwandelt den Elfmeter.':(array('saved'=>$keeper.' hält den Elfmeter.','wide'=>'Der Elfmeter geht vorbei.','woodwork'=>'Der Elfmeter trifft das Aluminium.')[$scene['event_subtype']]??'Der Elfmeter wird nicht verwandelt.');
            return $actor!==''?$actor.' tritt an. '.$suffix:'';
        }
        $labels=array('yellow_card'=>'Gelbe Karte','red_card'=>'Rote Karte','second_yellow_card'=>'Gelb-Rote Karte','injury'=>'Verletzung','penalty'=>'Elfmeter','var_review'=>'VAR-Entscheidung','match_boundary'=>'Spielunterbrechung');
        if (isset($labels[$scene['event_type']])) return $labels[$scene['event_type']].': '.$scene['acting_team_name'].($actor!==''?' · '.$actor:'').'.';
        return '';
    }
}
