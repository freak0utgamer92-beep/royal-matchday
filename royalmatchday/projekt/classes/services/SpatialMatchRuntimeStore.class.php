<?php
/** Atomic versioned full-state checkpoint. Schema must be installed explicitly, never runtime DDL. */
final class SpatialMatchRuntimeStore {
    const TABLE='match_runtime_state_v21';
    const VERSION=1;
    public static function hasCheckpoint(DbConnection $db,$matchId) {
        if(!($db->connection instanceof mysqli))return false;
        $r=$db->connection->query("SHOW TABLES LIKE '".self::TABLE."'");$exists=$r && $r->num_rows>0;if($r)$r->free();
        if(!$exists)return false;
        $r=$db->connection->query('SELECT match_id FROM '.self::TABLE.' WHERE match_id='.(int)$matchId);$exists=$r && $r->num_rows>0;if($r)$r->free();return $exists;
    }
    public static function available(DbConnection $db) {
        if(!($db->connection instanceof mysqli))return false;
        $r=$db->connection->query("SHOW TABLES LIKE '".self::TABLE."'");$ok=$r && $r->num_rows===1;if($r)$r->free();
        if(!$ok)return false;
        $r=$db->connection->query("SELECT COUNT(*) AS n FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('match_runtime_state_v21','matchreport','standard_match_event') AND UPPER(engine)='INNODB'");
        $transactional=(int)$r->fetch_assoc()['n']===3;$r->free();
        if(!$transactional)throw new RuntimeException('Spatial runtime requires InnoDB runtime/event/report tables; no automatic conversion');
        $r=$db->connection->query("SHOW COLUMNS FROM matchreport LIKE 'custom_text'");$column=$r?$r->fetch_assoc():null;if($r)$r->free();
        if(!$column || !preg_match('/^(?:mediumtext|longtext)$/i',$column['Type']))
            throw new RuntimeException('Native full-scene output requires matchreport.custom_text MEDIUMTEXT or LONGTEXT; install the explicit candidate schema migration before starting matches');
        return true;
    }
    private static function validateObjects($value,SplObjectStorage $seen,$depth=0) {
        if($depth>256)throw new LogicException('Invalid runtime graph depth');
        if(is_array($value)){foreach($value as $v)self::validateObjects($v,$seen,$depth+1);return;}
        if(!is_object($value))return;
        if($seen->contains($value))return;$seen->attach($value);
        if(!in_array(get_class($value),self::allowedClasses(),true))throw new LogicException('Unsupported runtime object: '.get_class($value));
        foreach((array)$value as $v)self::validateObjects($v,$seen,$depth+1);
    }
    private static function allowedClasses(){return array('SimulationMatch','SimulationTeam','SimulationPlayer','SimulationSubstitution','Random\\Engine\\Mt19937','stdClass');}
    private static $engineSignature=null;
    public static function engineSignature() {
        if(self::$engineSignature!==null)return self::$engineSignature;
        $root=dirname(__DIR__);$files=array('/DiscreteSpatialMatchStrategy.class.php','/Simulator.class.php','/SimulationHelper.class.php',
            '/SimulationMatch.class.php','/SimulationPlayer.class.php','/SimulationTeam.class.php',
            '/services/DiscretePitchState.class.php','/services/SpatialModelProfile.class.php','/services/SpatialRuleDecision.class.php',
            '/services/SpatialAttackOpportunity.class.php','/services/SpatialMisconductDecision.class.php','/services/SpatialIncidentAdjudicator.class.php',
            '/services/PhysicalContactResolution.class.php','/services/VarRulePolicy.class.php',
            '/services/SpatialBlockContact.class.php',
            '/services/SpatialFinishDecision.class.php','/services/SpatialDribbleDecision.class.php',
            '/services/SpatialShotFlight.class.php','/services/SpatialVarVisibility.class.php',
            '/services/SpatialFoulAction.class.php','/services/SpatialPassDifficulty.class.php','/services/SpatialSlidingTackle.class.php',
            '/services/StandardMatchEventService.class.php',
            '/services/SpatialMedicalState.class.php','/services/MatchSubstitutionPolicy.class.php',
            '/services/SpatialMatchRatings.class.php',
            '/services/SpatialPlayerStatistics.class.php',
            '/services/SpatialLiveInputs.class.php','/SimulationStateHelper.class.php','/MatchSimulationExecutor.class.php',
            '/services/MatchBehaviorService.class.php','/services/TacticsV2Service.class.php','/services/TacticsV2Catalog.class.php','/../config/tactics-v2.json',
            '/DefaultSimulationStrategy.class.php','/services/TacticalObservationService.class.php','/services/TacticalSystemService.class.php',
            '/services/MatchClockService.class.php','/services/MatchStoppageTimeService.class.php');
        $hashes=array();$configuration=array();
        foreach($files as $file) {
            $hashes[$file]=hash_file('sha256',$root.$file);
            preg_match_all('/getConfig\(\s*[\'\"]([a-zA-Z0-9_]+)[\'\"]/u',file_get_contents($root.$file),$keys);
            foreach($keys[1] as $key)if(!preg_match('/ticker|trace|editorial|library|report|drain/',$key))$configuration[$key]=getConfig($key,'__unset__');
        }
        ksort($configuration);
        self::$engineSignature=hash('sha256',json_encode(array($hashes,'physical_configuration'=>$configuration)));
        return self::$engineSignature;
    }
    public static function save(DbConnection $db,SimulationMatch $m) {
        if(!$m->spatialState || $m->spatialState['version']!==DiscretePitchState::VERSION)throw new LogicException('Not a spatial candidate state');
        $m->spatialState['runtime_engine_signature']=self::engineSignature();
        self::validateObjects($m,new SplObjectStorage());
        // The complete committed event stream lives in the transactional ledger.
        // Keep the recent composer window plus all physical facts needed by final
        // ratings; do not repeat accumulated recovery snapshots in every event.
        // A shallow clone preserves the live model and its RNG untouched.
        $snapshot=clone $m;
        // Last 200 public rows need not contain the last 24 library selections
        // when most rows use typed factual clauses. Persist the exact small
        // selection window alongside the atomic native checkpoint instead.
        $snapshot->editorialMatchFacts['__native_output_history']=TickerV2Pipeline::checkpointHistory($m->id);
        $snapshot->standardEventHistory=array_map(array('StandardMatchEventLedgerService','storageProjection'),array_slice($m->standardEventHistory,-256));
        $snapshot->physicalEventHistory=array_map(array('StandardMatchEventLedgerService','storageProjection'),$m->physicalEventHistory);
        $snapshot->standardAttackEvents=array_map(array('StandardMatchEventLedgerService','storageProjection'),$m->standardAttackEvents);
        $snapshot->standardCurrentEvent=StandardMatchEventLedgerService::storageProjection($m->standardCurrentEvent);
        $raw=serialize($snapshot);unset($snapshot);if(strlen($raw)>134217728)throw new LogicException('Runtime checkpoint exceeds bounded size');
        $compressed=gzcompress($raw,6);unset($raw);$payload=base64_encode($compressed);unset($compressed);
        if(strlen($payload)>33554432)throw new LogicException('Runtime checkpoint exceeds bounded size');
        $revision=hash('sha256',$payload);$sql=$db->connection;$escaped=$sql->real_escape_string($payload);
        $previous=$m->runtimeRevision;
        if($previous===null)$sql->query('INSERT INTO '.self::TABLE.' (match_id,format_version,revision,state_payload,event_id,minute) VALUES ('.
            (int)$m->id.','.self::VERSION.",'".$revision."','".$escaped."',".(int)$m->standardEventSequence.','.(int)$m->minute.')');
        else {
            $sql->query('UPDATE '.self::TABLE." SET revision='".$revision."',state_payload='".$escaped."',event_id=".(int)$m->standardEventSequence.
                ',minute='.(int)$m->minute.' WHERE match_id='.(int)$m->id." AND revision='".$sql->real_escape_string($previous)."'");
            if($sql->affected_rows!==1)throw new RuntimeException('Concurrent or stale spatial worker; checkpoint not committed');
        }
        $m->runtimeRevision=$revision;return $revision;
    }
    public static function load(DbConnection $db,$matchId) {
        $r=$db->connection->query('SELECT * FROM '.self::TABLE.' WHERE match_id='.(int)$matchId);$row=$r->fetch_assoc();$r->free();
        if(!$row)return null;
        if((int)$row['format_version']!==self::VERSION || !hash_equals($row['revision'],hash('sha256',$row['state_payload'])))
            throw new RuntimeException('Unsupported or damaged spatial checkpoint');
        $compressed=base64_decode($row['state_payload'],true);$raw=$compressed===false?false:gzuncompress($compressed,134217728);
        if($raw===false)throw new RuntimeException('Invalid compressed runtime state');
        $m=unserialize($raw,array('allowed_classes'=>self::allowedClasses()));
        if(!($m instanceof SimulationMatch) || (int)$m->id!==(int)$matchId || !$m->spatialState
            || $m->spatialState['version']!==DiscretePitchState::VERSION)throw new RuntimeException('Checkpoint identity/model mismatch');
        self::validateObjects($m,new SplObjectStorage());
        // Deploying any of the hashed engine files changes this signature. It is a
        // provenance marker, not a state contract: format_version and
        // DiscretePitchState::VERSION above are. Rejecting on drift here made every
        // in-progress match permanently unresumable after each upload.
        $storedSignature=$m->spatialState['runtime_engine_signature']??null;
        if($storedSignature!==self::engineSignature())$m->spatialState['runtime_engine_signature_previous']=$storedSignature;
        if(is_array($m->editorialMatchFacts['__native_output_history']??null))
            TickerV2Pipeline::restoreCheckpointHistory($m->id,$m->editorialMatchFacts['__native_output_history']);
        unset($m->editorialMatchFacts['__native_output_history']);
        $m->runtimeRevision=$row['revision'];return $m;
    }
}
