<?php

class SupportTicketCreateModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return TRUE;
	}

	public function getTemplateParameters() {
		SupportTicketDataService::ensureSchema($this->_db);
		$user = $this->_websoccer->getUser();
		if ((int) $user->id < 1) {
			throw new Exception($this->_i18n->getMessage('error_access_denied'));
		}

		$preCat = $this->_websoccer->getRequestParameter('st_cat');
		if ($preCat === null || !strlen($preCat)) {
			$preCat = SupportTicketDataService::CAT_ALLGEMEIN;
		}
		$preCat = SupportTicketDataService::normalizeCategory($preCat);

		$areas = SupportTicketDataService::supportAreas();
		$areaParam = $this->_websoccer->getRequestParameter('st_area');
		if ($areaParam === null || !strlen((string) $areaParam)) {
			$areaParam = $this->_websoccer->getRequestParameter('area');
		}
		$areaParam = strtolower(trim((string)$areaParam));
		$defaultArea = isset($areas[$areaParam]) ? $areaParam : '';
		$clubId = (int) $user->getClubId($this->_websoccer, $this->_db);
		$club = $this->getClubContext($clubId);

		return array(
			'hc_csrf' => SupportHelpService::csrf(),
			'hc_form' => SupportHelpService::formNonce('create'),
			'hc_incidents' => SupportHelpService::incidents($this->_db),
			'st_origin' => SupportHelpService::origin($this->_websoccer->getRequestParameter('source'),$this->_websoccer->getRequestParameter('object')),
			'st_impact' => SupportHelpService::IMPACT,
			'hc_attachment_limit' => SupportHelpService::attachmentLimit(),
			'st_default_category' => $preCat,
			'st_support_areas' => $areas,
			'st_default_area' => $defaultArea,
			'st_club' => $club,
			'st_recent_matches' => $this->getRecentMatches($clubId),
			'showGlobalSidebar' => false,
			'showDefaultPageHeading' => false,
		);
	}

	private function getClubContext($clubId) {
		$clubId = (int) $clubId;
		$club = array('id' => $clubId, 'name' => '', 'logo' => '', 'league' => '');
		if ($clubId < 1) {
			return $club;
		}
		$from = 'verein AS V LEFT JOIN liga AS L ON L.id = V.liga_id';
		$result = $this->_db->querySelect(
			'V.id,V.name,V.bild AS logo,L.name AS league',
			$from,
			'V.id = %d',
			array($clubId),
			1
		);
		$row = $result->fetch_array();
		$result->free();
		if ($row) {
			$club['name'] = (string) ($row['name'] ?? '');
			$club['logo'] = (string) ($row['logo'] ?? '');
			$club['league'] = (string) ($row['league'] ?? '');
		}
		return $club;
	}

	private function getRecentMatches($clubId) {
		$clubId = (int) $clubId;
		if ($clubId < 1) {
			return array();
		}
		$matches = array();
		$from = 'spiel AS S INNER JOIN verein AS H ON H.id = S.home_verein INNER JOIN verein AS G ON G.id = S.gast_verein';
		$result = $this->_db->querySelect(
			'S.id,S.datum,S.home_tore,S.gast_tore,S.berechnet,H.name AS home_name,G.name AS guest_name',
			$from,
			'(S.home_verein = %d OR S.gast_verein = %d) ORDER BY S.datum DESC, S.id DESC',
			array($clubId, $clubId),
			20
		);
		while ($row = $result->fetch_array()) {
			$score = ((int) ($row['berechnet'] ?? 0) === 1)
				? ' (' . (int) ($row['home_tore'] ?? 0) . ':' . (int) ($row['gast_tore'] ?? 0) . ')'
				: '';
			$date = !empty($row['datum']) ? date('d.m.Y H:i', (int) $row['datum']) : '';
			$matches[] = array(
				'id' => (int) $row['id'],
				'label' => trim((string) ($row['home_name'] ?? '') . ' - ' . (string) ($row['guest_name'] ?? '') . $score . ($date !== '' ? ', ' . $date : '')),
			);
		}
		$result->free();
		return $matches;
	}
}
