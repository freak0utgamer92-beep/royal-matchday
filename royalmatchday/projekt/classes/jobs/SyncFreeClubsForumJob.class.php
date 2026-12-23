<?php
class SyncFreeClubsForumJob extends AbstractJob { public function execute() { FreeClubsForumSyncService::sync($this->_db); } }
?>
