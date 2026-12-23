<?php
/******************************************************
 * Simple reserve hub page model.
 ******************************************************/

class ReserveOverviewModel implements IModel {
	private $_db;
	private $_websoccer;
	public function __construct($db, $i18n, $websoccer) { $this->_db = $db; $this->_websoccer = $websoccer; }
	public function renderView() {
		return TRUE;
	}
	public function getTemplateParameters() {
		$clubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		$league = null;
		if ($clubId > 0) {
			$r = $this->_db->querySelect(
				'L.id,L.name,L.land,S.id AS season_id,S.name AS season_name',
				'verein R INNER JOIN liga L ON L.id=R.liga_id LEFT JOIN saison S ON S.liga_id=L.id AND S.beendet=\'0\'',
				'R.parent_club_id=%d AND R.is_reserve=1 ORDER BY S.id DESC', $clubId, 1
			);
			$league = $r->fetch_array();
			$r->free();
		}
		return array('reserveLeague' => $league);
	}
}

?>
