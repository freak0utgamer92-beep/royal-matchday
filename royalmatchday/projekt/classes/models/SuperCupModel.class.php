<?php

class SuperCupModel extends InternationalCompetitionModel {
	public function __construct($db, $i18n, $websoccer) {
		parent::__construct($db, $i18n, $websoccer, 'sc');
	}
}

?>
