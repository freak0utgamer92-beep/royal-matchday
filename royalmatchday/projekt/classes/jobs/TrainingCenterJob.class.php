<?php
require_once __DIR__.'/../services/TrainingCenterService.class.php';

final class TrainingCenterJob extends AbstractJob {
    public function execute() {
        TrainingCenterService::run($this->_websoccer, $this->_db);
    }
}
