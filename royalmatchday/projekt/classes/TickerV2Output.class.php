<?php
/** Sole public match-report writer. Adapters may record facts, never select prose. */
final class TickerV2Output {
    /** Public rows carry evidence REFERENCES, not recursively copied engine histories. */
    public static function publicStorageContext(array $event) {
        unset($event['completed_action_receipts'],$event['physical_action_checkpoint'],$event['control_checkpoint'],
            $event['control_interval'],$event['decision_checkpoint'],$event['editorial_checkpoint'],$event['ball_transitions'],
            $event['spatial_scene'],$event['scene_context'],$event['blueprint_scene']);
        unset($event['flags']['match_editorial_context']);
        if(($event['flags']['physical_model']??'')==='discrete_pitch_v1') {
            foreach(array('flags','ticker_flags') as $where) {
                if($where==='flags')$flags=&$event['flags'];else $flags=&$event['ticker_v2']['scene_context']['flags'];
                if(!empty($flags['decision_incident']))$flags['decision_incident']=array_intersect_key($flags['decision_incident'],array_flip(array('incident_id','source_event_id')));
                unset($flags);
            }
            foreach(array('physical_occupancy_snapshot','spatial_encounter','pass_path','shot_path','shot_resolution','prematch_decision') as $field) {
                unset($event['flags'][$field],$event['ticker_v2']['scene_context']['flags'][$field]);
            }
            $event['storage_projection']='public_evidence_refs_full_lossless_facts_in_standard_event_ledger';
        }
        if(isset($event['ticker_v2'])) {
            $v=&$event['ticker_v2'];
            unset($v['selection_failures'],$v['selection_diagnostics']);
            if(($event['flags']['physical_model']??'')==='discrete_pitch_v1') {
                // These are rendering diagnostics, not the published account.
                // Keep every source ID, final text, role, score and clock.
                unset($v['composition']['fact_provenance'],$v['text_contract'],$v['output_claim_contract'],
                    $v['narrative_scene']['participants'],$v['narrative_scene']['phases']);
            }
            unset($v['scene_context']['event_chain'],$v['scene_context']['previous_relevant_events'],
                $v['scene_context']['engine_scene'],$v['scene_context']['spatial_scene'],
                $v['scene_context']['flags']['match_editorial_context']);
            if(strlen(json_encode($event,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))>65536) {
                // Keep output, role/score facts, clocks and dedupe references intact.
                unset($v['composition']['fact_provenance'],$v['text_contract'],$v['output_claim_contract']);
                $event['storage_projection']='compact_public_evidence_refs_full_facts_in_standard_event_ledger';
            }
        }
        return $event;
    }
    private static $libraries=array();
    private static $testAudit=array();
    public static function audit($matchId) {return self::$testAudit[(int)$matchId]??array();}
    public static function clearTestAudit($matchId) {
        if(defined('BLUEPRINT_SCENARIO_FIXTURES_ONLY'))unset(self::$testAudit[(int)$matchId]);
    }
    public static function library(DbConnection $db) {
        $key=spl_object_hash($db);
        if(isset(self::$libraries[$key]))return self::$libraries[$key];
        $columns='id, aktion AS actiontype, nachricht, competition_type, competition_phase';
        if(LivetickerTextContextService::schemaAvailable($db))
            $columns.=', context_hard, context_soft, variant_group, length_type, intensity, selection_weight, context_version';
        $result=$db->querySelect($columns,'spiel_text','`active`=1');$library=array();
        while($row=$result->fetch_array())$library[$row['actiontype']][]=$row;
        $result->free();return self::$libraries[$key]=$library;
    }
    public static function emit(DbConnection $db,SimulationMatch $match,array $library=null,array $names=array(),$closeSegment=false) {
        if ($match->editorialOutputPolicy === 'disabled') return array('visible'=>false,'reason'=>'editorial_disabled');
        if (!$match->laboratoryCoverage) TickerV2History::restore($db,$match);
        $physical=StandardMatchEventService::currentContext($match);$flags=$physical['flags']??array();
        if(!$closeSegment) {
            $prior=null;
            foreach(array_reverse(StandardMatchEventService::physicalHistory($match)) as $candidate)
                if((int)$candidate['event_id']<(int)$physical['event_id']){$prior=$candidate;break;}
            if($prior && (int)($prior['possession_phase_id']??0)>0 && (int)($physical['possession_phase_id']??0)>0
                && (int)$prior['possession_phase_id']!==(int)$physical['possession_phase_id'])
                self::closePendingSegment($db,$match,(int)$physical['event_id']);
        }
        if(!$closeSegment && in_array($physical['event_type']??'',array('substitution','tactical_change','match_boundary','treatment','position_change','weather','tactical_observation'),true))
            self::closePendingSegment($db,$match,(int)$physical['event_id']);
        if(($flags['physical_model']??'')!=='discrete_pitch_v1' && in_array($physical['event_type']??'',array('shot','goal'),true)
            && (in_array($flags['var_decision']??'',array('confirmed','overturned'),true)
                || in_array($flags['goal_line_decision']??'',array('goal','no_goal'),true))) {
            $team=(int)$physical['team_id']===(int)$match->homeTeam->id?$match->homeTeam:$match->guestTeam;
            $isGlt=in_array($flags['goal_line_decision']??'',array('goal','no_goal'),true);
            $reviewType=$isGlt?'goal_line_review':'var_review';
            if(!TickerV2Pipeline::hasPublished($match->id,'review:'.(int)$physical['event_id'].':'.$reviewType)) {
            StandardMatchEventService::recordSpecialEvent($match,$isGlt?'goal_line_review':'var_review',$team,array(),'checking',
                array('ticker_v2_observation'=>true,'var_stage'=>'review','var_reason'=>$flags['var_reason']??'',
                    'decision_source_event_id'=>(int)$physical['event_id'],'is_key_event'=>true));
            self::emit($db,$match,$library,$names);
            $match->standardCurrentEvent=$physical;
            }
        }
        $selectedLibrary=$library??self::library($db);
        if ($match->editorialOutputPolicy === 'reversed_library') {
            foreach ($selectedLibrary as &$variants) $variants=array_reverse($variants);
            unset($variants);
        } elseif ($match->editorialOutputPolicy === 'rewritten_library' && defined('BLUEPRINT_SCENARIO_FIXTURES_ONLY')) {
            foreach ($selectedLibrary as &$variants) foreach ($variants as &$variant)
                $variant['nachricht']='Spielbericht: '.$variant['nachricht'];
            unset($variant,$variants);
        } elseif ($match->editorialOutputPolicy === 'empty_library') $selectedLibrary=array();
        $result=EditorialExecution::run(function()use($match,$selectedLibrary,$names,$closeSegment){
            return TickerV2Pipeline::decide($match,$selectedLibrary,array(),$names,array(),$closeSegment);
        });
        if ($match->laboratoryCoverage) {
            $match->laboratoryCoverage->output($result);
            if ($match->laboratoryCoverage->sceneObserver!==null) {
                ($match->laboratoryCoverage->sceneObserver)($match,$result);
            }
            return $result;
        }
        $event=StandardMatchEventService::currentContext($match);
        if(defined('BLUEPRINT_SCENARIO_FIXTURES_ONLY') && BLUEPRINT_SCENARIO_FIXTURES_ONLY)
            self::$testAudit[(int)$match->id][(int)($event['event_id']??0)]=array('visible'=>!empty($result['visible']),'reason'=>$result['reason']??null,
                'selection_failures'=>$result['selection_failures']??array());
        if(class_exists('MatchSimulationTraceService',false)) {
            $traceResult=$result;
            unset($traceResult['scene_context']);
            if(isset($traceResult['composition']) && is_array($traceResult['composition'])) {
                unset($traceResult['composition']['fact_provenance']);
            }
            MatchSimulationTraceService::record($match,'ticker_v2','output',
                !empty($result['visible'])?'triggered':'suppressed',$event['event_type']??'', $result['category']??'',
                $result['reason']??'Unified V2 output',array('output'=>$traceResult));
        }
        if(empty($result['visible']))return $result;
        $event=StandardMatchEventService::currentContext($match);$event['ticker_v2']=$result;
        $columns=array('match_id'=>$match->id,'minute'=>$result['minute'],'message_id'=>$result['message_id'],
            'playernames'=>implode(';',$result['names']),'custom_text'=>$result['text'],
            'goals'=>$result['scene_context']['score']['home'].':'.$result['scene_context']['score']['away'],
            'active_home'=>(int)($result['team_id']===(int)$match->homeTeam->id));
        if(StandardMatchEventService::storageColumnsAvailable($db)){
            foreach(array('event_id','previous_event_id','next_event_id','parent_event_id','attack_id','scene_id','event_type') as $field)$columns[$field]=$event[$field]??0;
            $columns['event_importance']=$event['importance']??0;
            $columns['chance_quality']=$event['flags']['chance_quality']??0;
            $columns['event_context']=json_encode(self::publicStorageContext($event),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        }
        try {
            $db->queryInsert($columns,'matchreport');$result['report_id']=(int)$db->getLastInsertedId();
        } catch (Throwable $failure) {
            // Selection is not publication. A failed insert must remain retryable.
            TickerV2Pipeline::resetHistory($match->id);TickerV2History::reset($db,$match->id);
            TickerV2History::restore($db,$match);
            throw $failure;
        }
        if(class_exists('LocalTickerUsageAudit',false))LocalTickerUsageAudit::published($result);
        if(class_exists('StandardMatchEventLedgerService')) StandardMatchEventLedgerService::markVisible($db,$match->id,$result['event_id'],$result['report_id'],$result['category']);
        return $result;
    }
    public static function decision(DbConnection $db,SimulationMatch $match,$type,SimulationTeam $team,array $roles,$outcome,array $flags=array()) {
        if(in_array($type,array('match_phase','match_boundary','var_review','goal_line_review','weather','substitution_preparation','tactical_change'),true))
            $flags['ticker_v2_observation']=true;
        StandardMatchEventService::recordSpecialEvent($match,$type,$team,$roles,$outcome,$flags);
        return self::emit($db,$match);
    }
    private static function closePendingSegment(DbConnection $db,SimulationMatch $match,$beforeEventId) {
        if($match->editorialOutputPolicy==='disabled')return;
        $saved=$match->standardCurrentEvent;
        try {
            foreach(array_reverse(StandardMatchEventService::physicalHistory($match)) as $event) {
                if((int)$event['event_id']>=$beforeEventId)continue;
                if(!in_array($event['event_type'],array('pass_completed','long_pass_completed','dribble_completed','duel_ball_won','ball_carry','second_ball','sprint_duel','throw_in','goal_kick'),true))break;
                $scene=TickerSceneContext::fromMatch($match,$event);
                if(!$scene || TickerV21SceneComposer::clause($event,$scene)==='')continue;
                // A boundary/restart or one duel is an engine fact, not by
                // itself a public scene.  A pending routine segment becomes
                // publishable only when it contains a real sequence to read.
                // Major endpoints are emitted directly and therefore do not
                // need this delayed fallback.
                if(in_array($event['event_type'],array('throw_in','goal_kick','second_ball','sprint_duel','duel_ball_won','dribble_completed'),true))continue;
                $gaps=array();$chain=TickerV21SceneComposer::chain($scene,(array)$match->standardEventHistory,$gaps);
                $hasPass=false;foreach($chain as $chainEvent)if(in_array($chainEvent['event_type'],array('pass_completed','long_pass_completed','ball_carry'),true)){$hasPass=true;break;}
                if(count($chain)<4 || !$hasPass)continue;
                // Render the saved factual event before publishing a later
                // interruption. No new physical event or random draw exists.
                $match->standardCurrentEvent=$event;
                self::emit($db,$match,null,array(),true);break;
            }
        } finally {$match->standardCurrentEvent=$saved;}
    }
}
