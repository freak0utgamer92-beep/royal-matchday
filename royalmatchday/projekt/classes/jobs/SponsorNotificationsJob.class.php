<?php

/** Versendet Sponsorangebote einmal täglich im Zeitfenster 15:00 bis 15:59 Uhr. */
class SponsorNotificationsJob extends AbstractJob {

	public function execute() {
		$now = (int) $this->_websoccer->getNowAsTimestamp();
		if ((int) date('G', $now) !== 15) return;

		if (class_exists('SponsorsDataService')) {
			SponsorsDataService::notifyClubsAboutNewSponsorOffers($this->_websoccer, $this->_db);
		}
		if (class_exists('StadiumSponsoringDataService')) {
			StadiumSponsoringDataService::notifyClubsAboutStadiumSponsorOffers($this->_websoccer, $this->_db);
		}
	}
}

