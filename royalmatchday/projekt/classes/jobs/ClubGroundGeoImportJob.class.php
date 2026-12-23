<?php
class ClubGroundGeoImportJob extends AbstractJob {
 public function execute(){if (!getConfig('campus_v3_legacy_spatial',false)) return;(new ClubGroundGeoService($this->_db))->processNext();}
}
