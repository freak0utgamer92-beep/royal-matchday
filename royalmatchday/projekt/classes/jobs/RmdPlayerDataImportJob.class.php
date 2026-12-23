<?php

final class RmdPlayerDataImportJob extends AbstractJob {
    public function execute() {
        try {
            AttributeGenerationRunService::process($this->_db);
        } finally {
            PlayerDataEngineService::process($this->_db);
        }
    }
}
