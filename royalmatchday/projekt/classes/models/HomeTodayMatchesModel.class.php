<?php
class HomeTodayMatchesModel implements IModel {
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
		if (!class_exists('HomeTodayMatchesService', false)) {
			require_once dirname(__FILE__) . '/../services/HomeTodayMatchesService.class.php';
		}
		$matches = HomeTodayMatchesService::getFlatTodayMatches($this->_websoccer, $this->_db, 48);
		$competitions = HomeTodayMatchesService::buildCompetitionFilterOptions($this->_i18n, $matches);
		$sections = array();
		if (count($matches)) {
			if (method_exists('HomeTodayMatchesService', 'groupMatchesByCompetition')) {
				$sections = HomeTodayMatchesService::groupMatchesByCompetition($matches);
			}
			if (!count($sections)) {
				$sections = self::_fallbackMatchSections($matches);
			}
		}
		return array(
			'home_today_matches' => $matches,
			'home_today_match_sections' => $sections,
			'home_today_competitions' => $competitions,
		);
	}

	/**
	 * @param array<int,array<string,mixed>> $matches
	 * @return array<int,array<string,mixed>>
	 */
	private static function _fallbackMatchSections(array $matches) {
		$byLabel = array();
		foreach ($matches as $m) {
			$label = trim((string) ($m['competition_label'] ?? ''));
			if ($label === '') {
				$label = (string) ($m['filter_competition'] ?? 'other');
			}
			if (!isset($byLabel[$label])) {
				$byLabel[$label] = array(
					'competition_label' => $label,
					'competition_logo' => (string) ($m['competition_logo'] ?? ''),
					'competition_logo_type' => (string) ($m['competition_logo_type'] ?? ''),
					'filter_competition' => (string) ($m['filter_competition'] ?? ''),
					'sort_ts' => (int) ($m['sort_ts'] ?? 0),
					'games' => array(),
				);
			}
			$kick = (int) ($m['sort_ts'] ?? 0);
			if ($kick > 0 && ($byLabel[$label]['sort_ts'] < 1 || $kick < $byLabel[$label]['sort_ts'])) {
				$byLabel[$label]['sort_ts'] = $kick;
			}
			$byLabel[$label]['games'][] = $m;
		}
		$sections = array_values($byLabel);
		usort($sections, function ($a, $b) {
			return ((int) ($a['sort_ts'] ?? 0)) <=> ((int) ($b['sort_ts'] ?? 0));
		});
		return $sections;
	}
}
