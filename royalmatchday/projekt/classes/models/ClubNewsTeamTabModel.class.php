<?php
class ClubNewsTeamTabModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;
	private $_teamId;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		$this->_teamId = (int) $this->_websoccer->getRequestParameter('teamid');
		return $this->_teamId > 0;
	}

	public function getTemplateParameters() {
		ClubNewsDataService::ensureSchema($this->_db);
		ClubNewsDataService::pullFlash($this->_websoccer);
		$items = ClubNewsDataService::getNewsForClub($this->_websoccer, $this->_db, $this->_teamId, 40);
		$userId = (int) ($this->_websoccer->getUser()->id ?? 0);
		$canManage = $userId > 0 && ClubNewsDataService::userCanManageClub($this->_db, $this->_websoccer, $this->_teamId);

		$tinfo = TeamsDataService::getTeamById($this->_websoccer, $this->_db, $this->_teamId);
		$tabLogoUrl = LeagueNewsDataService::getClubPictureUrl($this->_websoccer, $tinfo['team_logo'] ?? '');

		foreach ($items as &$it) {
			$ts = (int) ($it['created_at'] ?? 0);
			$it['meta_date'] = date('d.m.', $ts);
			$it['meta_time'] = date('H:i', $ts);
			$it['logo_url'] = $tabLogoUrl;
		}
		unset($it);

		return array(
			'cn_tab_items' => LeagueNewsDataService::utf8SafeForView($items),
			'cn_tab_team_id' => $this->_teamId,
			'cn_tab_can_manage' => $canManage,
			'cn_tab_team_name' => (string) ($tinfo['team_name'] ?? ''),
		);
	}
}
