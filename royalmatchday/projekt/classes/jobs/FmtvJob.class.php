<?php

final class FmtvJob extends AbstractJob {
    public function execute() {
        FmtvService::tick($this->_websoccer,$this->_db);
        require_once __DIR__.'/../services/RmdCeremonyProgram.class.php';
        if (RmdAwardCeremony::ready($this->_db)) RmdCeremonyProgram::releaseDue($this->_websoccer,$this->_db);
        if (FmtvService::ready($this->_db) && DatabaseMigrationService::isMigrationApplied($this->_db,'202611280001')) {
            MailboxDrawDeliveryService::process($this->_db);
        }
    }
}