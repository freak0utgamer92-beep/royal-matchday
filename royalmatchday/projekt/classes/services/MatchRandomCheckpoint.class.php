<?php
/** Bounded RNG checkpoint in the existing event ledger. No DDL or live upload. */
final class MatchRandomCheckpoint {
    public static function capture(SimulationMatch $m) {
        if (!$m->physicalRandomEngine) return null;
        return array('version'=>1,'engine_class'=>get_class($m->physicalRandomEngine),
            'engine_state'=>base64_encode(serialize($m->physicalRandomEngine)),
            'seed'=>$m->physicalRandomSeed,'physical_ordinal'=>(int)$m->physicalEventSequence,
            'contact_ordinal'=>(int)$m->physicalContactSequence,'pending_contacts'=>$m->pendingPhysicalContacts,
            'editorial_ordinal'=>(int)$m->editorialRandomSequence,
            'pressing_physical_ordinal'=>(int)$m->tickerPressingChainEventSequence);
    }
    public static function restore(SimulationMatch $m, array $c) {
        if (($c['version']??0)!==1 || ($c['engine_class']??'')!=='Random\\Engine\\Mt19937'
            || !class_exists('Random\\Engine\\Mt19937')) throw new LogicException('Unsupported saved match RNG.');
        $raw=base64_decode($c['engine_state']??'',true);
        if (!$raw || strlen($raw)>20000) throw new LogicException('Invalid match RNG checkpoint.');
        $engine=unserialize($raw,array('allowed_classes'=>array('Random\\Engine\\Mt19937')));
        if (!($engine instanceof \Random\Engine\Mt19937)) throw new LogicException('Invalid saved RNG engine.');
        $m->physicalRandomEngine=$engine; $m->physicalRandomSeed=$c['seed'];
        $m->physicalEventSequence=(int)$c['physical_ordinal'];
        $m->physicalContactSequence=(int)($c['contact_ordinal']??0);
        $m->pendingPhysicalContacts=(array)($c['pending_contacts']??array());
        $m->editorialRandomSequence=(int)$c['editorial_ordinal'];
        $m->tickerPressingChainEventSequence=(int)$c['pressing_physical_ordinal'];
    }
    public static function record(SimulationMatch $m) {
        $checkpoint=self::capture($m); if (!$checkpoint && !$m->stoppageInterruptions) return;
        $saved=$m->standardCurrentEvent;
        try {
            StandardMatchEventService::recordSpecialEvent($m,'simulation_checkpoint',$m->homeTeam,array(),'saved',
                array('ticker_v2_observation'=>true,'match_random_checkpoint'=>$checkpoint,
                    'stoppage_checkpoint'=>$m->stoppageInterruptions));
        } finally { $m->standardCurrentEvent=$saved; }
    }
}
