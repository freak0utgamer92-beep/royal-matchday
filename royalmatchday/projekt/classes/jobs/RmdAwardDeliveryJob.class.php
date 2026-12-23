<?php

require_once __DIR__.'/../services/RmdAwardDelivery.class.php';
require_once __DIR__.'/../services/RmdTeamCenter.class.php';
require_once __DIR__.'/../services/RmdAwardResults.class.php';

require_once __DIR__.'/../services/RmdLeagueAwardScheduler.class.php';
require_once __DIR__.'/../services/RmdAwardGala.class.php';
require_once __DIR__.'/../services/RmdCeremonyProgram.class.php';

final class RmdAwardDeliveryJob extends AbstractJob {
    public function execute() {
        RmdLeagueAwardScheduler::run($this->_db);
        try {
            RmdCeremonyProgram::run($this->_websoccer,$this->_db);
        } finally {
            RmdAwardGala::prepare($this->_db);
            RmdAwardResults::run($this->_websoccer,$this->_db);
            RmdAwardDelivery::run($this->_db);
            RmdTeamCenter::remindOverdue($this->_db);
        }
    }
}
