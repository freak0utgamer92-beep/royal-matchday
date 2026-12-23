<?php

require_once __DIR__.'/../services/RmdSimulationLabQueue.class.php';

final class RmdSimulationLabJob extends AbstractJob {
    public function execute() {
        RmdSimulationLabQueue::dispatch($this->_websoccer,$this->_db);
    }
}

