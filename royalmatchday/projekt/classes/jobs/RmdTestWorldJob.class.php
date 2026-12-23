<?php
final class RmdTestWorldJob extends AbstractJob {
    public function execute() {
        RmdTestWorldService::work($this->_db);
    }
}
