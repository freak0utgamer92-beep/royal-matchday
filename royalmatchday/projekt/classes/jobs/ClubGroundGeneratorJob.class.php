<?php
class ClubGroundGeneratorJob extends AbstractJob {
 public function execute(){if (!getConfig('campus_v3_legacy_spatial',false)) return;ClubGroundGeneratorService::processOne($this->_db);}
}
