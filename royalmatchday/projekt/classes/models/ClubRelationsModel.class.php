<?php
/**
 * User panel page for partner clubs, derbies and fanclubs.
 */
class ClubRelationsModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return true;
	}

	public function getTemplateParameters() {
		$user = $this->_websoccer->getUser();
		$clubId = (int) $user->getClubId($this->_websoccer, $this->_db);
		if (!FanCenterDashboard::hasTable($this->_db,ClubRelationsService::T_REL)
			|| !FanCenterDashboard::hasTable($this->_db,ClubRelationsService::T_FAN)) {
			return ['migrationRequired'=>true,'suppress_global_sidebar'=>true];
		}
		$activeTab = strtolower(trim((string) $this->_websoccer->getRequestParameter('tab')));
		if (!in_array($activeTab, array('overview', 'partners', 'relationships', 'derbies', 'fanclubs', 'requests', 'history'), true)) {
			$activeTab = 'overview';
		}
		$selectedCountry = trim((string) $this->_websoccer->getRequestParameter('cr_country'));
		$selectedLeagueId = (int) $this->_websoccer->getRequestParameter('cr_league');
		$search=mb_substr(trim((string)$this->_websoccer->getRequestParameter('cr_club')),0,80);
		$overview = ClubRelationsService::getOverviewForClub($this->_websoccer, $this->_db, $clubId);
		$showSuggestions=in_array($activeTab,['partners','derbies'],true) && $clubId>0;
		$clubs=$showSuggestions?ClubRelationsService::getClubSuggestions($this->_db,$clubId,250,$selectedCountry,$selectedLeagueId,$search):[];
		$suggestions=array_values(array_filter($clubs,static fn($club)=>(bool)$club['can_request']));
		$unavailable=array_values(array_filter($clubs,static fn($club)=>!(bool)$club['can_request']));
		$filterMeta=$showSuggestions?ClubRelationsService::getSuggestionFilterMeta($this->_db,$clubId):[];
		$culture=$clubId>0?ClubCultureDashboard::view($this->_websoccer,$this->_db,$clubId,$overview,$activeTab):[];

		return array(
			'club_id' => $clubId,
			'activeTab' => $activeTab,
			'overview' => $overview,
			'culture' => $culture,
			'suppress_global_sidebar' => true,
			'suggestions' => $suggestions,
			'unavailableClubs' => $unavailable,
			'clubSearch' => $search,
			'suggestionCountries' => isset($filterMeta['countries']) ? $filterMeta['countries'] : array(),
			'suggestionLeagues' => isset($filterMeta['leagues']) ? $filterMeta['leagues'] : array(),
			'selectedCountry' => $selectedCountry,
			'selectedLeagueId' => $selectedLeagueId,
			'showGlobalSidebar' => false,
			'showDefaultPageHeading' => false,
		);
	}
}

?>
