<?php

/**
 * Dedicated retry worker for all project-wide domain events.
 */
class ProcessDomainEventsJob extends AbstractJob {
	public function execute() {
		$count=DomainEventOutboxService::processPending($this->_websoccer, $this->_db, 200);
		return ['outcome'=>$count?'processed':'no_work','events_checked'=>$count];
	}
}

?>
