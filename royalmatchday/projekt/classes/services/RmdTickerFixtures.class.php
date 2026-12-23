<?php
/** Independent sample events for the lab. No generated matches or production counters. */
final class RmdTickerFixtures {
    private static function cases(): Generator {
        foreach (['wide','over','blocked','saved','post_off_target','post_on_target','goal_line_clearance'] as $out) {
            yield ['shot',$out,[]];
            yield ['shot',$out,['direct_free_kick'=>true]];
            yield ['shot',$out,['delivery_event_type'=>'corner']];
            yield ['penalty',$out,[]];
            yield ['free_kick',$out,[]];
        }
        foreach (['outside_foot','no_look','trick','knuckleball','volley','header','side_volley','backheel','toe_poke','bicycle','power','body_finish','nutmeg_goalkeeper','chip','rabona','curled'] as $finish) {
            yield ['goal','goal',['finish_type'=>$finish]];
            yield ['shot','wide',['finish_type'=>$finish]];
        }
        foreach (['rebound','counter','zone_switch','own_goal','own_half','advantage','keeper_error','keeper_positioning','defensive_pass_error'] as $flavor)
            yield ['goal','goal',['goal_flavor'=>$flavor]];
        foreach (['cross_high','free_kick','corner','throw_in','indirect_free_kick'] as $delivery)
            yield ['goal','goal',['assist_type'=>$delivery,'origin_event_type'=>$delivery]];
        foreach (['one_vs_one','direct_free_kick','keeper_forward','late_decider'] as $flag)
            yield ['goal','goal',[$flag=>true]];
        foreach (['after_trick','zone_switch','keeper_error','defensive_error','one_vs_one','rebound_source','combination_passes'] as $flag)
            yield ['shot','wide',[$flag=>$flag==='combination_passes'?4:true]];
        yield ['shot','blocked',['inside_box'=>true,'counterattack'=>true]];
        yield ['shot','saved',['one_vs_one'=>true,'keeper_action'=>'parry']];
        foreach (['crossbar','post'] as $frame) yield ['shot','post_on_target',['frame_part'=>$frame]];
        yield ['shot','goal_line_clearance',['goal_line_decision'=>'no_goal']];
        yield ['goal_line_review','goal',[]];
        yield ['var_review','confirmed',['var_reason'=>'offside','var_decision'=>'confirmed']];
        yield ['goal','goal',['goal_line_decision'=>'goal']];
        yield ['shot','var_disallowed_goal',['var_reason'=>'offside']];
        foreach (['offside','foul'] as $reason) yield ['goal','goal',['var_decision'=>'confirmed','var_reason'=>$reason]];
        yield ['var_review','overturned',['var_decision'=>'overturned']];
        foreach (['foul','handball'] as $reason) {
            foreach (['checking','no_penalty','penalty_withdrawn'] as $verdict)
                yield ['var_review',$verdict,['var_reason'=>$reason,'var_subject'=>'penalty','var_decision'=>$verdict]];
            foreach (['none','yellow','second_yellow','red'] as $card)
                yield ['var_review','penalty',['var_reason'=>$reason,'var_decision'=>'penalty','card_outcome'=>$card]];
        }
        foreach (['goal','wide'] as $out) {
            yield ['penalty',$out,['penalty_shootout'=>true]];
            yield ['penalty',$out,['penalty_review_confirmed'=>true,'var_reason'=>'handball']];
            yield ['penalty',$out,['after_advantage'=>true]];
            yield ['penalty',$out,['special_run_up'=>true]];
            yield ['free_kick',$out,['after_advantage'=>true]];
        }
        yield ['penalty','awarded',[]];
        yield ['shot','wide',['keeper_error'=>true,'rebound_source'=>1]];
        yield ['goal','goal',['keeper_forward_scorer_id'=>2]];
        yield ['goal','goal',['counter_against_advanced_keeper'=>true]];
        yield ['corner','awarded',['advanced_keeper_id'=>24]];
        yield ['match_boundary','full_time',['late_decider'=>true]];
        yield ['var_review','red_confirmed',['var_decision'=>'red_confirmed']];
        foreach (['injury','tactical'] as $reason) yield ['substitution_preparation','planned',['planned_substitutions'=>[['in'=>51,'out'=>61,'position'=>'RM','reason'=>$reason]]]];
        yield ['free_kick','goal',['free_kick_flavor'=>'idea']];
        yield ['free_kick','goal',['wall_bypassed'=>true]];
        yield ['free_kick','short_pass',['quick_restart'=>true]];
        foreach (['caught','punched','cleared','intercepted'] as $out) {
            yield ['corner',$out,[]];
            yield ['free_kick',$out,[]];
            yield ['goalkeeper_sweep',$out,['delivery_resolution'=>['type'=>'cross_high']]];
        }
        yield ['goalkeeper_sweep','cleared',['through_ball'=>true]];
        foreach (['Abfaelschung_zur_Ecke','Flankenblock_zur_Ecke','Freistoss_Mauer_Ecke','Parade_zur_Ecke','Schussblock_zur_Ecke','Sprintduell_Notklaerung_Ecke'] as $key)
            yield ['corner','deflected_for_corner',['scene_category'=>$key,'exit_line'=>'goal_line','restart_type'=>'corner','last_touch_team'=>'defending']];
        foreach (['through_ball','cross','free_kick','after_corner','combination','counter','interfering','rebound','second_ball','goal_disallowed'] as $context)
            yield ['offside','offside',['offside_context'=>$context]];
        foreach (['retained','quick','long','lost','duel_won','duel_lost'] as $out) yield ['throw_in',$out,[]];
        yield ['pass_completed','completed',['keeper_distribution'=>true]];
        yield ['pass_completed','completed',['counterattack'=>true,'progress_cells'=>3,'transition_ball_win_event_id'=>1]];
        yield ['pass_completed','completed',['box_entry'=>true]];
        yield ['pass_completed','completed',['resolved_backpass'=>true]];
        yield ['long_pass_completed','completed',['pass_path'=>['source_cell'=>[4,0],'target_cell'=>[9,4]]]];
        yield ['pass_intercepted','intercepted',['pass_failure_reason'=>'inaccurate']];
        yield ['pass_intercepted','intercepted',['assist_type'=>'cross_high']];
        foreach (['pass_completed','pass_intercepted','pass_out','defensive_action'] as $type)
            yield [$type,$type==='defensive_action'?'pass_deflected':'completed',['delivery_resolution'=>['type'=>'cutback','from_byline'=>true],'receiver_narrowly_missed'=>$type==='pass_out']];
        foreach (['line_breaking_pass','between_lines_reception','overlap','underlap','third_man_combination','decoy_run','isolation_created','pressing_resistance','gk_pressure'] as $action)
            yield ['pass_completed','completed',['blueprint_events'=>[['type'=>$action]]]];
        foreach (['defensive_shift','defensive_transition','recovery_run','runner_tracking'] as $action)
            yield ['defensive_action','tracked',['blueprint_events'=>[['type'=>$action]]]];
        yield ['ball_carry','advanced',['progress_cells'=>2]];
        yield ['dribble_completed','won',['dribble_resolution'=>['succeeded'=>true]]];
        yield ['duel_ball_won','won',['dribble_resolution'=>['succeeded'=>false]]];
        yield ['second_ball','won',['second_ball_recovery'=>true,'second_ball_attack_continues'=>true]];
        foreach ([true,false] as $win)
            yield ['sprint_duel','sprintduell_ball_erreicht',['race_resolution'=>['kind'=>'through_pass','runner_retained'=>$win,
                'start_cell'=>[4,0],'target_cell'=>[7,0]],'counterattack'=>true,'depth_run_behind_line'=>$win]];
        foreach (['none','foul_tactic','mass_confrontation','dissent','delaying_restart','distance_violation','violent_conduct','offensive_insult','extreme_violent_conduct'] as $flag)
            foreach (['yellow_card','red_card','second_yellow_card'] as $type) yield [$type,'shown',[$flag=>true]];
        yield ['foul','foul',['discipline_outcome'=>'foul']];
        yield ['foul','advantage',['advantage_played'=>true]];
        yield ['foul','foul',['dribble_foul'=>true]];
        yield ['injury','treatment_required',['substitution_required'=>true,'severe'=>true]];
        yield ['treatment','return_authorised',['medical_return'=>['referee_permission'=>true]]];
        yield ['treatment','can_continue',['medical_facts'=>['goalkeeper_injured'=>false]]];
        yield ['treatment','can_continue',['medical_facts'=>['goalkeeper_injured'=>true]]];
        yield ['weather','weather',['weather_notice'=>0,'weather_type'=>'sunny','weather_temperature'=>16,'weather_wind'=>10]];
        foreach (['first_half','second_half','extra_first','extra_second','extended'] as $period)
            yield ['match_boundary','stoppage_time',['period'=>$period,'added_minutes'=>4]];
        foreach (['quiet','wild','pressure','hectic','late_pressure','management','dominance','probing'] as $phase)
            yield ['match_phase',$phase,['flow_phase'=>$phase,'phase_evidence'=>['passes'=>10]]];
        yield ['substitution','completed',[]];
        yield ['tactical_change','changed',[]];
        foreach ([1,2,3] as $n) {
            $plan=[];
            for ($i=1;$i<=$n;$i++) $plan[]=['in'=>50+$i,'out'=>60+$i,'position'=>'RM','scheduled_minute'=>70];
            yield ['substitution_preparation','planned',['planned_substitutions'=>$plan]];
        }
    }

    public static function bindings(array $categories): array {
        $events=self::cases();
        $result=[];
        foreach ($events as [$type,$out,$flags]) self::measure($result,$type,$out,$flags);
        foreach (array_keys($categories) as $key) {
            $type=match(true) {
                preg_match('/^(Taktik|Formation|Decoy_Run|Third_Man|Isolation_)/',$key)===1=>'tactical_observation',
                str_starts_with($key,'Behandlung_')=>'treatment',
                preg_match('/^(Verletzung|Torwart_)/',$key)===1=>'injury',
                str_starts_with($key,'Sprintduell_')=>'sprint_duel',
                preg_match('/^(Defensive_|Recovery_Run|Runner_Tracking)/',$key)===1=>'defensive_action',
                preg_match('/^(Gegenpressing|Pressing|pressing_|Keeper_unter)/',$key)===1=>'pressing',
                str_starts_with($key,'Duell_vor_')=>'one_vs_one',
                in_array($key,['Angriff_Abgebrochen','Konter_Abgebrochen'],true)=>'attack_aborted',
                default=>null
            };
            if ($type && !isset($result[$key])) self::measure($result,$type,'observed',['scene_category'=>$key,'evidence'=>['passes'=>6]]);
        }
        return $result;
    }

    private static function measure(array &$result,string $type,string $out,array $flags): void {
        $roles=[];
        $opponents=['goalkeeper','defender','interceptor','opponent','loser','pursuer','presser'];
        if ($type==='goalkeeper_sweep') $opponents=['passer','receiver'];
        if ($type==='foul') $opponents=['fouled'];
        foreach (explode(' ','actor shooter scorer assist creator originator runner pursuer passer receiver goalkeeper defender interceptor opponent loser winner presser fouled offender thrower support sub_in sub_out advanced_keeper') as $i=>$role)
            $roles[$role]=['id'=>$i+1,'name'=>'Test '.($i+1),'team_id'=>in_array($role,$opponents,true)?2:1];
        $roles['scorer']=$roles['shooter'];
        foreach ($flags['planned_substitutions']??[] as $i=>$sub) foreach (['in','out'] as $direction)
            $roles['sub_'.$direction.'_'.($i+1)]=['id'=>$sub[$direction],'team_id'=>1,'name'=>'Test '.$sub[$direction]];
        $scene=['event_type'=>$type,'event_subtype'=>$out,'event_id'=>10,'minute'=>63,'flags'=>$flags,'roles'=>$roles,
            'acting_team_id'=>1,'opponent_team_id'=>2,'shot_type'=>$flags['finish_type']??null,'pass_type'=>$flags['assist_type']??null,
            'distance'=>24,'event_chain'=>[],'previous_relevant_events'=>[]];
        foreach (TickerV2TextFamily::sceneFamilies($scene) as $key) {
            if (!isset($result[$key]) && TickerV2ContentBinding::allows($scene,$key)) $result[$key]=$type.' · '.$out;
        }
    }
}

