<?php
/** Per-text contracts. Static lint coverage is explicit, never a human reading certificate. */
final class TickerLibrarySemanticContract {
    private static $cache=array();
    /** Library prose complements this record; it never replaces its public clause. */
    public static function decisionEvidence(array $scene) {
        $type=$scene['event_type']??'';$f=$scene['flags']??array();$i=$f['decision_incident']??array();
        $roles=$scene['roles']??array();
        if($type==='offside') {
            return !empty($f['offside_facts']['offence']) && !empty($roles['passer']['id'])
                && !empty($roles['receiver']['id']) && $roles['passer']['id']!==$roles['receiver']['id'];
        }
        if($type==='match_boundary')return ($scene['event_subtype']??'')==='stoppage_time'
            && isset($f['added_minutes']) && (int)$f['added_minutes']>0;
        if(!in_array($type,array('foul','yellow_card','red_card','second_yellow_card','var_review','goal_line_review'),true))return false;
        if(empty($i['incident_id']) || empty($i['source_event_id']) || empty($i['original_decision']))return false;
        if(in_array($type,array('foul','yellow_card','red_card','second_yellow_card'),true)) {
            $offender=$roles['offender']??$roles['actor']??array();
            if(empty($offender['id']) || (int)$offender['id']!==(int)($i['offender_id']??0))return false;
            if($type==='foul' && (empty($roles['fouled']['id']) || empty($i['physical_contact']['contact_quality'])))return false;
            if($type!=='foul' && empty($i['card_offence']))return false;
            if($type==='second_yellow_card' && empty($f['card_history']['prior_cautions']))return false;
        }
        if($type==='var_review') {
            if(empty($i['review_type']))return false;
            if(!in_array($scene['event_subtype']??'',array('checking','review'),true)
                && empty($i['final_decision']) && empty($i['final_adjudication']))return false;
        }
        if($type==='goal_line_review' && !isset($f['goal_line_decision']))return false;
        return true;
    }
    public static function repair(array $row) {
        $text=(string)($row['nachricht']??'');
        if(strpos($text,'0 nach einer Ecke!')===0) {
            $row['original_text_hash']=hash('sha256',$text);
            $row['nachricht']='Tor'.substr($text,1);
            $row['semantic_repair']='069_invalid_zero_goal_announcement';
        }
        if($text==='0 nach einer Ecke! Die Ecke von {sp2} war vorzüglich, {sp1} nutzt seine Chance und trifft per Kopf. Starke Aktion!') {
            $row['original_text_hash']=hash('sha256',$text);
            $row['nachricht']='{sp1} köpft die Ecke von {sp2} ins Tor!';
            $row['semantic_repair']='069_corner_goal_full_clause_instead_of_broken_announcement';
        }
        if(strpos($text,'Jetzt sieht auch ')===0) {
            $row['original_text_hash']=hash('sha256',$text);
            $row['nachricht']='Jetzt sieht '.substr($text,strlen('Jetzt sieht auch '));
            $row['semantic_repair']='069_unproved_additional_card_removed';
        }
        if($text==='Ein Treffer, der den Unterschied macht! {sp1} versenkt den ball im Netz, und das verdankt er der fantastischen Vorlage von {sp2}. Was für ein toller Spielzug!') {
            $row['original_text_hash']=hash('sha256',$text);
            $row['nachricht']='{sp1} verwertet die Vorarbeit von {sp2} und trifft für {ma1}!';
            $row['semantic_repair']='069_repeated_generic_goal_praise_and_lowercase_ball';
        }
        if($text==='Kreativität und Mut – das ist {sp1}! Mit einem klugen Manöver gewinnt er den Zweikampf gegen {sp2} und hält das Spiel in Bewegung.') {
            $row['original_text_hash']=hash('sha256',$text);
            $row['nachricht']='{sp1} gewinnt den Zweikampf gegen {sp2}.';
            $row['semantic_repair']='unsupported_creativity_and_intelligence_assessment_removed';
        }
        if($text==='Jubel in den Reihen der Fans! {sp1} trifft zum Runde und das ist alles {sp2} zu verdanken, der mit einem wundervollen Zuspiel für die entscheidende Chance gesorgt hat.') {
            $row['original_text_hash']=hash('sha256',$text);
            $row['nachricht']='Tor für {ma1}! {sp1} trifft nach Vorarbeit von {sp2}.';
            $row['semantic_repair']='invalid_round_grammar_and_unrecorded_crowd_removed';
        }
        if(strpos($text,'Mit einem feinen Zuspiel überwindet er die Abwehr und schiebt das Leder cool ins Netz!')!==false) {
            $row['original_text_hash']=hash('sha256',$text);
            $lead=strpos($text,'in Führung!')!==false;
            $row['nachricht']=$lead
                ?'{sp1} bringt {ma1} in Führung! Nach der Vorarbeit von {sp3} vollendet {sp1} {finish_description}.'
                :'{sp1} verwertet die Vorarbeit von {sp3} und trifft {finish_description} für {ma1}!';
            $row['semantic_repair']='separate_assist_and_finisher_roles';
        }
        $stripped=preg_replace('/^(?:Im nächsten Moment|Die Szene entwickelt sich|Aus der laufenden Aktion heraus|Mit guter Bewegung|Dann öffnet sich der Raum|Unter Druck entsteht die Aktion):\s*/u','',(string)$row['nachricht']);
        if($stripped!==$row['nachricht']) {
            $row['original_text_hash']=hash('sha256',$text);$row['nachricht']=$stripped;
            $row['semantic_repair']=isset($row['semantic_repair'])?$row['semantic_repair'].';uninformative_or_unproved_opening_removed':'uninformative_or_unproved_opening_removed';
        }
        $scoreFixed=preg_replace('/(steht es\s+)(?:\{sp[1-4]\}|Tor\b)/iu','$1{scoreline}',(string)$row['nachricht']);
        if($scoreFixed!==$row['nachricht']) {
            $row['original_text_hash']=hash('sha256',$text);$row['nachricht']=$scoreFixed;
            $row['semantic_repair']=isset($row['semantic_repair'])?$row['semantic_repair'].';typed_score_instead_of_player_slot':'typed_score_instead_of_player_slot';
        }
        $grammarFixed=str_replace('Dort verwertet die Hereingabe entschlossen zum Tor der Angreifer',
            'Dort verwertet der Angreifer die Hereingabe zum Tor',$row['nachricht']);
        if($grammarFixed!==$row['nachricht']) {
            $row['original_text_hash']=hash('sha256',$text);$row['nachricht']=$grammarFixed;
            $row['semantic_repair']=($row['semantic_repair']??'').';069_goal_subject_order_corrected';
        }
        // The source library is immutable.  This narrow effective-text repair
        // removes a clear adjective error without changing its template row,
        // category or placeholders (for example "empathischer Kopfball").
        $headerGrammarFixed=preg_replace('/\bempathisch(?:e[rnms]?|en|er|es)?\s+Kopfball/iu','Kopfball',$row['nachricht']);
        if($headerGrammarFixed!==$row['nachricht']) {
            $row['original_text_hash']=hash('sha256',$text);$row['nachricht']=$headerGrammarFixed;
            $row['semantic_repair']=($row['semantic_repair']??'').';069_invalid_header_adjective_removed';
        }
        $sentences=preg_split('/(?<=[.!?])\s+/u',$row['nachricht']);
        $filler=array('Ein tolles Tor!','So macht Fußball richtig Spaß!','Was für ein toller Spielzug!','Starke Aktion!','Die Freude ist riesig!','Die Spannung steigt!','Respekt für die beiden Spieler!','Die Spieler können stolz auf diese Kombination sein!','Kopfball ins Glück!','Das Tor ist gefallen!','Ein gelungener Abschluss!','Tor!');
        $kept=array_values(array_filter($sentences,fn($sentence)=>!in_array(trim($sentence),$filler,true)));
        if(count($kept)!==count($sentences)) {
            $row['original_text_hash']=hash('sha256',$text);$row['nachricht']=implode(' ',$kept);
            $row['semantic_repair']=($row['semantic_repair']??'').';069_standalone_filler_removed';
        }
        return $row;
    }
    public static function compile(array $row) {
        $category=(string)($row['actiontype']??$row['aktion']??'');$text=(string)($row['nachricht']??'');
        $key=hash('sha256',$category."\0".$text);if(isset(self::$cache[$key]))return self::$cache[$key];
        $keys=TickerV2ContentBinding::namesForEvent(array(),$category,true);
        preg_match_all('/\{([^}]+)\}/u',$text,$slots);$bindings=array();$requirements=array();$issues=array();
        foreach(array_unique($slots[1]) as $slot) {
            if(preg_match('/^sp([1-4])$/',$slot,$m))$bindings[$slot]=$keys[(int)$m[1]-1]??'unresolved';
            else $bindings[$slot]='typed_value:'.$slot;
        }
        if(strpos($category,'Nachspielzeit_')===0 && isset($bindings['sp1']))$bindings['sp1']='typed_value:added_minutes';
        if(strpos($category,'Auswechslung_Vorbereitung')===0 && isset($bindings['sp2']))$bindings['sp2']='typed_value:position_or_second_substitution_per_runtime_contract';
        foreach(array('passer'=>'/\{(sp[1-4])\}\s+(?:spielt|passt|flankt|bedient|schlägt)/u',
            'assist'=>'/(?:Vorarbeit|Zuspiel|Flanke|Hereingabe) von\s+\{(sp[1-4])\}/u',
            'scorer'=>'/\{(sp[1-4])\}\s+(?:trifft|vollendet|erzielt|köpft|verwandelt)/u',
            'goalkeeper'=>'/\{(sp[1-4])\}\s+(?:pariert|faustet|hält den Ball|hält den Abschluss)/u') as $role=>$pattern)
            if(preg_match_all($pattern,$text,$matches))foreach($matches[1] as $slot)$requirements[$slot][]=$role;
        $claims=TickerV2TextContract::detectClaims($text);
        if(isset($claims['editorial_meta_text']))$issues[]='editorial_meta_text';
        if(preg_match('/\b(\p{L}+)\s+\1\b/iu',$text))$issues[]='repeated_adjacent_word';
        if(preg_match('/\b1 (?:zusätzliche )?Minuten\b/u',$text))$issues[]='singular_plural_grammar';
        if(preg_match('/[.!?]\s+[A-ZÄÖÜ]\s*$/u',$text))$issues[]='trailing_editorial_fragment';
        if(preg_match('/(?:\{sp[1-4]\}[^.!?]{0,100}Zuspiel[^.!?]*ins Netz|Mit einem feinen Zuspiel überwindet er)/u',$text))$issues[]='possible_self_assist';
        foreach($requirements as $slot=>$roles)if(count(array_unique($roles))>1)$issues[]='multiple_grammatical_roles:'.$slot;
        $hard=json_decode((string)($row['context_hard']??''),true);$soft=json_decode((string)($row['context_soft']??''),true);
        if((trim((string)($row['context_hard']??''))!=='' && !is_array($hard))
            || (trim((string)($row['context_soft']??''))!=='' && !is_array($soft)))$issues[]='invalid_metadata';
        return self::$cache[$key]=array('version'=>1,'text_hash'=>hash('sha256',$text),'category'=>$category,
            'event_contract'=>'TickerV2ContentBinding::allows + category context + declared metadata',
            'placeholder_roles'=>$bindings,'grammatical_role_requirements'=>$requirements,
            'required_engine_claims'=>array_keys($claims),'declared_hard_requirements'=>$hard??array(),
            'issues'=>array_values(array_unique($issues)),
            'coverage'=>'automated_structural_and_recognised_semantic_rules_not_exhaustive_language_understanding',
            'human_language_review_complete'=>false);
    }
    public static function validate(array $row,array $scene) {
        // Never block or discard any DB text; all library texts are allowed.
        $compiled=self::compile($row);
        return array('valid'=>true,'failure'=>null,'compiled'=>$compiled);
    }
    private static function _legacyValidateUnused(array $row,array $scene) {
        $flight=$scene['flags']['shot_flight']['execution']??array();$wording=$row['nachricht']??'';
        if(preg_match('/(?:ins?|auf das) (?:linke|rechte|lange) Eck|(?:linke|rechte) Torecke/iu',$wording)) {
            $wrong=empty($flight['inside_goal_frame']) || preg_match('/lange[snr]? Eck/iu',$wording)
                || (preg_match('/linke[snr]? (?:Tor)?eck/iu',$wording) && ($flight['side']??'')!=='left')
                || (preg_match('/rechte[snr]? (?:Tor)?eck/iu',$wording) && ($flight['side']??'')!=='right');
            if($wrong)return array('valid'=>false,'failure'=>'library:shot_direction_not_matching_flight');
        }
        $c=self::compile($row);$r=$scene['roles']??array();$category=$c['category'];
        $keys=TickerV2ContentBinding::namesForEvent(array('roles'=>$r),$category,true);
        if(($scene['event_type']??'')==='sprint_duel') {
            foreach($keys as $index=>$role)if(preg_match('/\{sp'.($index+1).'\}[^.!?]{0,80}(?:erreicht den Ball|gewinnt (?:das |den )?(?:Laufduell|Sprintduell))/iu',$wording)
                && (int)($r[$role]['id']??0)!==(int)($r['winner']['id']??-1))
                return array('valid'=>false,'failure'=>'library:sprint_winner_role_mismatch');
        }
        if(($scene['event_type']??'')==='tactical_change' && !empty($scene['flags']['tactical_change']))
            return array('valid'=>false,'failure'=>'library:tactics_require_actual_before_after_settings');
        // Neutral "trifft" prose does not contradict a recorded header.
        // NarrativeSceneWriter supplies its explicit finish from the event.
        // Specific contradictory foot/volley claims still fail TextContract.
        if(in_array($scene['flags']['finish_type']??'',array('header','head'),true)
            && preg_match('/schießt|schiesst|\bSchuss\b|mit dem Fuß|mit dem Fuss|Vollspann|volley/iu',$row['nachricht']))
            return array('valid'=>false,'failure'=>'library:foot_finish_contradicts_recorded_header');
        if(in_array($scene['flags']['finish_type']??'',array('header','head'),true)
            && preg_match('/ohne lange Vorbereitung|zieht[^.!?]*ab/iu',$row['nachricht']))
            return array('valid'=>false,'failure'=>'library:recorded_header_requires_explicit_header_finish');
        if($c['issues'])return array('valid'=>false,'failure'=>'library:'.$c['issues'][0]);
        $isGoal=($scene['event_type']??'')==='goal'
            || (in_array($scene['event_type']??'',array('free_kick','penalty'),true) && ($scene['event_subtype']??'')==='goal');
        if($isGoal && preg_match('/Flanke|Hereingabe/iu',$row['nachricht'])) {
            $delivery=null;
            foreach(array_merge($scene['event_chain']??array(),$scene['previous_relevant_events']??array()) as $e)
                if((int)$e['event_id']===(int)($scene['flags']['delivery_event_id']??0))$delivery=$e;
            if(!$delivery || !in_array($delivery['flags']['assist_type']??'',array('cross','cross_high','cross_low','half_space_cross','counter_cross','overlap_cross'),true))
                return array('valid'=>false,'failure'=>'library:goal_delivery_not_cross');
        }
        if($isGoal && !preg_match('/\bTor\b|\bTreffer\b|\btrifft\b|\bnetzt\b|\bversenkt\b|\bvollendet\b|\bverwandelt\b|köpft|hämmert|schiebt|drückt|zirkelt|schlenzt|knallt|jagt|wuchtet|lupft|drischt|spitzelt|ins Netz|in die Maschen|über die Linie|im Kasten|ins Eck|Winkel/iu',$row['nachricht']))
            return array('valid'=>false,'failure'=>'library:goal_requires_scoring_action_not_generic_scene');
        foreach($c['grammatical_role_requirements'] as $slot=>$roles) {
            $bound=$keys[(int)substr($slot,2)-1]??null;$p=$r[$bound]??array();
            foreach($roles as $role) {
                $expected=$r[$role]??array();if($role==='scorer')$expected=$r['scorer']??$r['shooter']??array();
                if($isGoal && $role==='passer')$expected=$r['assist']??$r['creator']??array();
                if($role==='assist')$expected=$r['assist']??$r['creator']??array();
                if(empty($p['id']) || empty($expected['id']) || (int)$p['id']!==(int)$expected['id'])
                    return array('valid'=>false,'failure'=>'library:slot_role:'.$slot.':'.$role);
            }
        }
        $incident=$scene['flags']['decision_incident']??array();
        if($incident) {
            if(strpos($incident['card_offence']??'','handball')!==false
                && preg_match('/Foul|Zweikampf|Tackling|Einsteigen|Grätsche/iu',$row['nachricht']))
                return array('valid'=>false,'failure'=>'library:challenge_text_for_handball_card');
            $contact=$incident['physical_contact']??array();
            $mechanism=$contact['contact_mechanism']??'';$quality=$contact['contact_quality']??'';
            foreach(array('holding'=>'/\bHalten\b|hält[^.!?]*fest/iu',
                'pulling'=>'/\bZiehen\b|zieht[^.!?]*Trikot/iu',
                'pushing'=>'/\bStoßen\b|\bStossen\b|schubst/iu') as $expected=>$pattern)
                if(preg_match($pattern,$row['nachricht']) && $mechanism!==$expected)
                    return array('valid'=>false,'failure'=>'library:contact_mechanism:'.$expected);
            foreach(array('reckless'=>'/rücksichtslos/iu','excessive_force'=>'/übermäßige[rn]? Härte|übermäßig hart/iu') as $expected=>$pattern)
                if(preg_match($pattern,$row['nachricht']) && $quality!==$expected)
                    return array('valid'=>false,'failure'=>'library:contact_quality:'.$expected);
        }
        if(!empty($scene['flags']['block_contact']) && $scene['flags']['block_contact']['body_part']!=='foot'
            && preg_match('/Bein|Fuß|Fuss|Stollen/iu',$row['nachricht']))
            return array('valid'=>false,'failure'=>'library:block_body_part_not_foot');
        if(($scene['flags']['physical_model']??'')==='discrete_pitch_v1'
            && in_array($scene['event_type']??'',array('yellow_card','red_card','second_yellow_card'),true)
            && !self::decisionEvidence($scene))
            return array('valid'=>false,'failure'=>'library:native_card_requires_precise_incident_and_review_stage');
        if(($scene['event_type']??'')==='penalty' && ($scene['event_subtype']??'')==='saved') {
            $keeper=$r['goalkeeper']['name']??'';
            $expanded=TickerV2Pipeline::expand((string)$row['nachricht'],TickerV2ContentBinding::names($scene,$category),$scene,TickerV2ContentBinding::values($scene,$category));
            if(!$keeper || mb_stripos($expanded,$keeper)===false || !preg_match('/pariert|hält|gehalten|abgewehrt/iu',$expanded))
                return array('valid'=>false,'failure'=>'library:saved_penalty_requires_actual_named_goalkeeper_and_save');
        }
        if(($scene['event_type']??'')==='foul' && ($scene['flags']['physical_model']??'')==='discrete_pitch_v1' && !self::decisionEvidence($scene))
            return array('valid'=>false,'failure'=>'library:foul_requires_actual_contact_severity_and_initial_restart');
        if(($scene['event_type']??'')==='match_boundary' && ($scene['event_subtype']??'')==='stoppage_time' && !self::decisionEvidence($scene))
            return array('valid'=>false,'failure'=>'library:stoppage_time_requires_exact_duration_without_predicted_final_action');
        if(($scene['event_type']??'')==='offside' && !empty($scene['flags']['offside_facts']) && !self::decisionEvidence($scene))
            return array('valid'=>false,'failure'=>'library:offside_requires_position_active_involvement_and_restart');
        if(($scene['event_type']??'')==='injury') {
            $cause=$scene['flags']['injury_cause']??$scene['flags']['treatment_cause']??null;
            if($cause==='challenge' && preg_match('/Sprint|ohne Gegnereinwirkung/iu',$row['nachricht']))
                return array('valid'=>false,'failure'=>'library:injury_cause_contradicts_recorded_challenge');
            if(empty($scene['flags']['substitution_required']) && preg_match('/kann nicht weitermachen|muss ausgewechselt|kann nicht weiterspielen/iu',$row['nachricht']))
                return array('valid'=>false,'failure'=>'library:injury_does_not_require_substitution');
        }
        if(($scene['event_type']??'')==='substitution' && ($scene['flags']['substitution_reason']??'')==='injury')
            return array('valid'=>false,'failure'=>'library:injury_substitution_requires_causal_medical_link');
        if(($scene['event_subtype']??'')==='goal_line_pending')
            return array('valid'=>false,'failure'=>'library:pending_goal_line_decision_requires_triggering_attempt');
        if(in_array($scene['event_type']??'',array('var_review','goal_line_review'),true)
            && ($scene['flags']['physical_model']??'')==='discrete_pitch_v1' && !self::decisionEvidence($scene))
            return array('valid'=>false,'failure'=>'library:spatial_review_requires_complete_recorded_decision_chain');
        if(in_array($scene['event_type']??'',array('yellow_card','red_card'),true) && $incident) {
            $text=$row['nachricht'];$offence=$incident['card_offence']??'';
            $required=array('reckless_tackle'=>'/rücksichtslos/iu','serious_foul_play'=>'/übermäßige[rn]? Härte|übermäßig hart/iu');
            if(isset($required[$offence]) && !self::decisionEvidence($scene)
                && (!preg_match($required[$offence],$text) || strpos($text,'{sp2}')===false))
                return array('valid'=>false,'failure'=>'library:card_requires_actual_offence_and_affected_player');
        }
        if(($scene['event_type']??'')==='second_yellow_card' && !self::decisionEvidence($scene))
            return array('valid'=>false,'failure'=>'library:second_caution_requires_complete_recorded_history');
        if($incident) {
            $zone=$incident['zone']??'';
            if(preg_match('/Foul im Mittelfeld/iu',$row['nachricht']) && substr($zone,0,1)!=='M')
                return array('valid'=>false,'failure'=>'library:foul_zone_is_not_midfield');
            if(preg_match('/Foul an der Seitenlinie/iu',$row['nachricht']) && empty($incident['touchline_location_verified']))
                return array('valid'=>false,'failure'=>'library:precise_touchline_location_unrecorded');
        }
        if(($scene['event_type']??'')==='shot' && ($scene['event_subtype']??'')==='blocked'
            && preg_match('/abgefangen|fängt[^.!?]*ab/iu',$row['nachricht'])
            && empty($scene['flags']['block_defender_control']))
            return array('valid'=>false,'failure'=>'library:block_is_not_proven_interceptor_control');
        if(isset($incident['contact_foul']) && !$incident['contact_foul']
            && preg_match('/Foul|Zweikampf|Einsteigen|Grätsche|zu hart/iu',$row['nachricht']))
            return array('valid'=>false,'failure'=>'library:contact_claim_for_noncontact_misconduct');
        if(($incident['card_offence']??'')==='abstand' && !preg_match('/Abstand/iu',$row['nachricht']))
            return array('valid'=>false,'failure'=>'library:distance_misconduct_not_explained');
        if(($scene['flags']['keeper_action']??'')==='parry' && !preg_match('/wehrt[^.!?]*ab|lässt[^.!?]*abprallen|kann[^.!?]*nicht festhalten/iu',$row['nachricht']))
            return array('valid'=>false,'failure'=>'library:parry_requires_uncontrolled_rebound');
        if(!empty($scene['flags']['pass_path']) && (($scene['roles']['receiver']['position']??'')==='T'
            || ($scene['roles']['passer']['position']??'')==='T' || !empty($scene['flags']['interceptor_is_goalkeeper'])))
            return array('valid'=>false,'failure'=>'library:keeper_pass_requires_actual_origin_reception_and_team_perspective');
        if(!empty($scene['flags']['keeper_pass_path']))
            return array('valid'=>false,'failure'=>'library:keeper_path_requires_explicit_endpoint_narration');
        return array('valid'=>true,'contract'=>$c);
    }
}
