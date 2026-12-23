<?php
class SyncForumLineupOpenJob extends AbstractJob { public function execute() { ForumLineupOpenService::sync($this->_db); } }
?>
