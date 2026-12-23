<?php
class ClubGroundAutoJob extends AbstractJob {public function execute(){if (!getConfig('campus_v3_legacy_spatial',false)) return;(new ClubGroundAutoService($this->_db))->processNext();}}
