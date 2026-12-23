<?php
class ClubGroundResearchJob extends AbstractJob {
 public function execute(){if (!getConfig('campus_v3_legacy_spatial',false)) return;
  $start=microtime(true);$service=new ClubGroundResearchService($this->_db);
  for($i=0;$i<48&&microtime(true)-$start<10;$i++){
   if($service->processNext())continue;
   $delay=$service->nextDue()-time();
   // Wait only for an imminent mandatory source interval, within this bounded invocation.
   if($delay>0&&$delay<=2&&microtime(true)-$start+$delay<9)usleep($delay*1000000);else break;
  }
 }
}
