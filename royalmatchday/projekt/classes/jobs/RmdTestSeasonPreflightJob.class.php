<?php

require_once __DIR__.'/../services/RmdTestSeasonCenter.class.php';
require_once __DIR__.'/../services/RmdSeasonExecution.class.php';

final class RmdTestSeasonPreflightJob extends AbstractJob
{
    public function execute()
    {
        RmdTestSeasonCenter::work($this->_db);
    }
}
