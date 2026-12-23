<?php

class ChampionsLeagueModel extends InternationalCompetitionModel {
	public function __construct($db, $i18n, $websoccer) {
		parent::__construct($db, $i18n, $websoccer, 'cl');
	}
}

?>
