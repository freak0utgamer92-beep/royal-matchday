<?php

final class ProcessFanCenterJob extends AbstractJob {
    public function execute() {
        FanCenterActions::process($this->_websoccer,$this->_db);
        ClubCultureService::run($this->_websoccer,$this->_db);
    }
}

