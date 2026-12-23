<?php

/**
 * Creates daily transfer rumor posts in social feed.
 */
class GenerateTransferRumorsJob extends AbstractJob {

	function execute() {
		SocialFeedDataService::processRealTransferRumorEvents($this->_websoccer, $this->_db);
		// A few stories per day keep the feed credible and leave room for club posts.
		SocialFeedDataService::processRumorSchedule($this->_websoccer, $this->_db, 2, 4);
	}
}

?>
