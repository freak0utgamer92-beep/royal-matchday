<?php
/** Experimental discrete contact model. Generates contact facts BEFORE adjudication. */
final class PhysicalContactResolution {
    const MODEL = 'discrete_contact_v1_uncalibrated';
    public static function classify($contactRoll, $severityRoll, $foulPct, SimulationPlayer $offender) {
        if ($contactRoll > $foulPct*100) return 'clean';
        $imprecision=max(-300,min(300,(50-(int)$offender->strengthTech)*6));
        $fatigue=max(0,min(15,(70-(int)$offender->strengthFreshness)));
        if ($severityRoll+$fatigue >= 9975) return 'excessive_force';
        return $severityRoll+$imprecision >= 8500 ? 'reckless' : 'careless';
    }
    public static function adjudicate(array $facts) {
        if (!in_array($facts['contact_quality']??'',array('clean','careless','reckless','excessive_force'),true)
            || !is_bool($facts['location']['inside_penalty_area']??null))
            throw new LogicException('Contact adjudication needs explicit contact quality and incident location.');
        $quality=$facts['contact_quality'];
        return array('card'=>array('clean'=>'fair','careless'=>'foul','reckless'=>'yellow','excessive_force'=>'red')[$quality],
            'offence'=>array('clean'=>'none','careless'=>'careless_tackle','reckless'=>'reckless_tackle','excessive_force'=>'serious_foul_play')[$quality],
            'restart'=>$quality==='clean'?'play_on':($facts['location']['inside_penalty_area']?'penalty':'free_kick'),
            'red_basis'=>$quality==='excessive_force'?'serious_foul_play_in_challenge':null);
    }
    public static function sample(SimulationMatch $m, SimulationPlayer $victim, SimulationPlayer $offender, $foulPct) {
        $contactRoll=SimulationHelper::getMagicNumber(1,10000);
        $severityRoll=SimulationHelper::getMagicNumber(1,10000);
        $quality=self::classify($contactRoll,$severityRoll,$foulPct,$offender);
        $inside=false;$locationRoll=null;
        if($quality!=='clean' && substr($m->zone,0,1)==='A') {
            $locationRoll=SimulationHelper::getMagicNumber(1,100);
            $inside=$locationRoll<=max(5,min(35,(int)getConfig('sim_penalty_area_foul_pct',17)));
        }
        // This is a new subregion state at the action, not a coordinate reconstruction.
        $facts=array('model'=>self::MODEL,'ruleset'=>VarRulePolicy::RULESET,
            'offender_id'=>(int)$offender->id,'victim_id'=>(int)$victim->id,
            'contact_quality'=>$quality,'challenge_for_ball'=>true,
            'contact_mechanism'=>'tackle_contact','contact_body_part'=>null,
            'location'=>array('zone'=>$m->zone,'zone_reference_team_id'=>(int)$victim->team->id,
                'subregion'=>$inside?'penalty_area':'outside_penalty_area','inside_penalty_area'=>$inside,
                'source'=>'sampled_action_subregion_before_referee_decision','exact_coordinates'=>false),
            'resolution_draws'=>array('contact'=>$contactRoll,'severity'=>$severityRoll,'subregion'=>$locationRoll),
            'calibrated'=>false);
        $facts['sample_id']=++$m->physicalContactSequence;
        $facts['source_duel_event_id']=(int)$m->standardEventSequence;
        $facts['minute']=(int)$m->minute;$facts['before_referee_decision']=true;
        $facts['adjudication']=self::adjudicate($facts);
        $m->physicalContactSamples[]=$facts;$m->pendingPhysicalContacts[]=$facts;
        if(count($m->physicalContactSamples)>256)array_shift($m->physicalContactSamples);
        if(count($m->pendingPhysicalContacts)>64)throw new LogicException('Unrecorded contact facts exceed the bounded checkpoint.');
        return $facts;
    }
}
