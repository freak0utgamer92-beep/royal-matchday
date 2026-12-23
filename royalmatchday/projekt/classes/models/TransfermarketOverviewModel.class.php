<?php
/******************************************************

  This file is part of OpenWebSoccer-Sim.

  OpenWebSoccer-Sim is free software: you can redistribute it
  and/or modify it under the terms of the
  GNU Lesser General Public License
  as published by the Free Software Foundation, either version 3 of
  the License, or any later version.

  OpenWebSoccer-Sim is distributed in the hope that it will be
  useful, but WITHOUT ANY WARRANTY; without even the implied
  warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
  See the GNU Lesser General Public License for more details.

  You should have received a copy of the GNU Lesser General Public
  License along with OpenWebSoccer-Sim.
  If not, see <http://www.gnu.org/licenses/>.

******************************************************/

/**
 * @author Ingo Hofmann
 */
class TransfermarketOverviewModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return (getConfig("transfermarket_enabled") == 1);
	}

	/**
	 * @param int $default
	 * @return int
	 */
	private function _intRequest($name, $min, $max, $default = 0) {
		$raw = $this->_websoccer->getRequestParameter($name);
		if ($raw === null || $raw === '') {
			return $default;
		}
		$digits = preg_replace('/\D+/', '', (string) $raw);
		if ($digits === '') {
			return $default;
		}
		$v = (int) $digits;
		if ($v < $min) {
			$v = $min;
		}
		if ($max > 0 && $v > $max) {
			$v = $max;
		}
		return $v;
	}

	/**
	 * @return array<string,mixed>
	 */
	private function _buildListOptions($positionFilter, $positionMainFilter) {
		$opts = array();
		$minS = PlayerRatingService::parsePublic($this->_websoccer->getRequestParameter('f_min_strength'));
		$maxS = PlayerRatingService::parsePublic($this->_websoccer->getRequestParameter('f_max_strength'));
		if ($minS > 0) {
			$opts['min_strength'] = $minS;
		}
		if ($maxS > 0) {
			$opts['max_strength'] = $maxS;
		}
		$minA = $this->_intRequest('f_min_age', 16, 50, 0);
		$maxA = $this->_intRequest('f_max_age', 16, 50, 0);
		if ($minA > 0) {
			$opts['min_age'] = $minA;
		}
		if ($maxA > 0) {
			$opts['max_age'] = $maxA;
		}
		$minMv = $this->_intRequest('f_min_marketvalue', 0, 2000000000, 0);
		$maxMv = $this->_intRequest('f_max_marketvalue', 0, 2000000000, 0);
		if ($minMv > 0) {
			$opts['min_marketvalue'] = $minMv;
		}
		if ($maxMv > 0) {
			$opts['max_marketvalue'] = $maxMv;
		}
		$minSal = $this->_intRequest('f_min_salary', 0, 2000000000, 0);
		$maxSal = $this->_intRequest('f_max_salary', 0, 2000000000, 0);
		if ($minSal > 0) {
			$opts['min_salary'] = $minSal;
		}
		if ($maxSal > 0) {
			$opts['max_salary'] = $maxSal;
		}
		$listing = trim((string) $this->_websoccer->getRequestParameter('f_listing'));
		if (in_array($listing, array('all', 'with_club', 'without_club'), true)) {
			$opts['listing'] = $listing;
		}
		$keyword = trim((string) $this->_websoccer->getRequestParameter('f_keyword'));
		if ($keyword !== '') {
			$opts['keyword'] = substr($keyword, 0, 80);
		}
		$sort = trim((string) $this->_websoccer->getRequestParameter('sort'));
		$allowedSort = array('name_asc', 'strength_desc', 'strength_asc', 'marketvalue_desc', 'marketvalue_asc', 'age_asc');
		if (in_array($sort, $allowedSort, true)) {
			$opts['sort'] = $sort;
		}
		if (class_exists('PlayerPlayingStyleService') && PlayerPlayingStyleService::isEnabled()) {
			$ps = trim((string) $this->_websoccer->getRequestParameter('f_play_style'));
			if ($ps !== '' && preg_match('/^[a-zA-Z0-9_\\-]{1,48}$/', $ps)) {
				$opts['play_style'] = $ps;
			}
		}
		if ($positionFilter != null) {
			$opts['db_position'] = $positionFilter;
		}
		if ($positionMainFilter != null) {
			$opts['position_main'] = $positionMainFilter;
		}
		return $opts;
	}

	/**
	 * @return array<int,array{id:string,label:string}>
	 */
	private function _playstyleFilterOptions() {
		if (!class_exists('PlayerPlaystyleCatalog') || !class_exists('PlayerPlayingStyleService') || !PlayerPlayingStyleService::isEnabled()) {
			return array();
		}
		$positions = array('T', 'IV', 'LV', 'RV', 'DM', 'LM', 'ZM', 'OM', 'RM', 'LS', 'MS', 'RS');
		$seen = array();
		$out = array();
		foreach ($positions as $pos) {
			foreach (PlayerPlaystyleCatalog::getAllowedIds($pos) as $id) {
				if (isset($seen[$id])) {
					continue;
				}
				$seen[$id] = true;
				$out[] = array('id' => $id, 'label' => PlayerPlaystyleCatalog::getLabel($id));
			}
		}
		usort($out, function ($a, $b) {
			return strcmp((string) $a['label'], (string) $b['label']);
		});
		return $out;
	}

	public function getTemplateParameters() {

		$teamId = $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		if ($teamId < 1) {
			throw new Exception(getMessage("feature_requires_team"));
		}

		$positionInput = $this->_websoccer->getRequestParameter("position");
		$positionMainInput = trim((string) $this->_websoccer->getRequestParameter("position_main"));
		$positionFilter = null;
		if ($positionInput == "goaly") {
			$positionFilter = "Torwart";
		} else if ($positionInput == "defense") {
			$positionFilter = "Abwehr";
		} else if ($positionInput == "midfield") {
			$positionFilter = "Mittelfeld";
		} else if ($positionInput == "striker") {
			$positionFilter = "Sturm";
		}
		$allowedMain = array('T','LV','IV','RV','LM','DM','ZM','OM','RM','LS','MS','RS');
		$positionMainFilter = in_array($positionMainInput, $allowedMain, true) ? $positionMainInput : null;

		$listOptions = $this->_buildListOptions($positionFilter, $positionMainFilter);

		$count = PlayersDataService::countPlayersOnTransferList($this->_websoccer, $this->_db, $positionFilter, $positionMainFilter, $listOptions);
		$eps = getConfig("entries_per_page");
		$paginator = new Paginator($count, $eps, $this->_websoccer);
		if ($positionFilter != null) {
			$paginator->addParameter("position", $positionInput);
		}
		if ($positionMainFilter != null) {
			$paginator->addParameter("position_main", $positionMainFilter);
		}
		foreach (array(
			'f_min_strength', 'f_max_strength', 'f_min_age', 'f_max_age',
			'f_min_marketvalue', 'f_max_marketvalue', 'f_min_salary', 'f_max_salary',
			'f_listing', 'f_keyword', 'f_play_style', 'sort'
		) as $pk) {
			$v = $this->_websoccer->getRequestParameter($pk);
			if ($v !== null && strlen(trim((string) $v))) {
				$paginator->addParameter($pk, (string) $v);
			}
		}

		if ($count > 0) {
			$players = PlayersDataService::getPlayersOnTransferList($this->_websoccer, $this->_db, $paginator->getFirstIndex(), $eps, $positionFilter, $positionMainFilter, $listOptions);
		} else {
			$players = array();
		}

		$freeOpts = $listOptions;
		if (isset($freeOpts['listing'])) {
			unset($freeOpts['listing']);
		}
		$freePlayers = PlayersDataService::getFreeAgentsForTransferMarketTab($this->_websoccer, $this->_db, $freeOpts, 80);
		$loanOpts = $listOptions;
		if (isset($loanOpts['listing'])) {
			unset($loanOpts['listing']);
		}
		$loanPlayers = PlayersDataService::getLendablePlayersForTransferMarketTab($this->_websoccer, $this->_db, $loanOpts, 80);

		return array(
			"transferplayers" => $players,
			"playerscount" => $count,
			"paginator" => $paginator,
			"loanplayers" => $loanPlayers,
			"freeplayers" => $freePlayers,
			"transfermarket_listoptions" => $listOptions,
			"transfermarket_playstyles" => $this->_playstyleFilterOptions(),
		);
	}

}

?>
