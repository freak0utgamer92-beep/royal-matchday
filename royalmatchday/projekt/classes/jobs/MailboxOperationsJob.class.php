<?php

final class MailboxOperationsJob extends AbstractJob {
    public function execute() {
        if (!MailboxOperations::ready($this->_db)) return;
        MailboxCampaignService::process($this->_db);
        MailboxReminderService::process($this->_db);
    }
}
