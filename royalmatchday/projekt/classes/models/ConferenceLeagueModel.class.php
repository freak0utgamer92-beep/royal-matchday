<?php

class ConferenceLeagueModel extends InternationalCompetitionModel {
	public function __construct($db, $i18n, $websoccer) {
		parent::__construct($db, $i18n, $websoccer, 'ecl');
	}
}

?>
