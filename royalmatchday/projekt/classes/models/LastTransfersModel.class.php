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
 * Neueste Transfers — Live-Feed mit kompakten Filtern, Gerüchte, Rekordtransfers.
 */
class LastTransfersModel implements IModel {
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
		if (!class_exists('TransfermarketFeedService', false)) {
			require_once dirname(__FILE__) . '/../services/TransfermarketFeedService.class.php';
		}

		$view = TransfermarketFeedService::parseFeedViewFromRequest($this->_websoccer);
		$filters = TransfermarketFeedService::parseFeedFiltersFromRequest($this->_websoccer);
		$seasonArchive = TransfermarketFeedService::getSeasonArchive($this->_db, $filters);
		$eps = TransfermarketFeedService::PER_PAGE;
		$embedded = trim((string) $this->_websoccer->getRequestParameter('page')) === 'transferroom';

		$transfers = array();
		$rumorPosts = array();
		$totalCount = 0;

		if ($view === TransfermarketFeedService::VIEW_RUMORS) {
			if (class_exists('SocialFeedDataService')) {
				SocialFeedDataService::ensureSchema($this->_db);
				$totalCount = SocialFeedDataService::countTransferRumorPosts($this->_db);
				$paginator = new Paginator($totalCount, $eps, $this->_websoccer);
				self::_addFilterParamsToPaginator($paginator, $filters, $view, $embedded);
				if ($totalCount > 0) {
					$rumorPosts = SocialFeedDataService::getTransferRumorPosts(
						$this->_websoccer,
						$this->_db,
						$eps,
						$paginator->getFirstIndex()
					);
					$now = time();
					foreach ($rumorPosts as $i => $post) {
						$rumorPosts[$i]['time_rel'] = SocialFeedDataService::formatRelativeTime(
							$this->_i18n,
							$now,
							(int) ($post['created_at'] ?? 0)
						);
					}
				}
			} else {
				$paginator = new Paginator(0, $eps, $this->_websoccer);
				self::_addFilterParamsToPaginator($paginator, $filters, $view, $embedded);
			}
		} elseif ($view === TransfermarketFeedService::VIEW_RECORDS) {
			$totalCount = TransfermarketFeedService::countRecordTransfers($this->_db, $filters);
			$paginator = new Paginator($totalCount, $eps, $this->_websoccer);
			self::_addFilterParamsToPaginator($paginator, $filters, $view, $embedded);
			if ($totalCount > 0) {
				$transfers = TransfermarketFeedService::getRecordTransfers(
					$this->_websoccer,
					$this->_db,
					$filters,
					$paginator->getFirstIndex(),
					$eps
				);
			}
		} else {
			$totalCount = TransfermarketFeedService::countFeedTransfers($this->_db, $filters);
			$paginator = new Paginator($totalCount, $eps, $this->_websoccer);
			self::_addFilterParamsToPaginator($paginator, $filters, $view, $embedded);
			if ($totalCount > 0) {
				$transfers = TransfermarketFeedService::getFeedTransfers(
					$this->_websoccer,
					$this->_db,
					$filters,
					$paginator->getFirstIndex(),
					$eps
				);
			}
		}

		return array(
			'completedtransfers' => $transfers,
			'tm_rumor_posts' => $rumorPosts,
			'tf_view' => $view,
			'tf_filters' => $filters,
			'tf_filter_ui' => array(),
			'tf_seasons' => $seasonArchive['options'],
			'tf_selected_season' => $seasonArchive['selected_id'],
			'tf_embedded' => $embedded,
			'tf_total_count' => $totalCount,
			'paginator' => $paginator,
			'transfermarket_playstyles' => array(),
		);
	}

	/**
	 * @param Paginator $paginator
	 * @param array<string,mixed> $filters
	 * @param string $view
	 */
	private static function _addFilterParamsToPaginator($paginator, array $filters, $view, $embedded = false) {
		$paginator->addParameter('page', $embedded ? 'transferroom' : 'transfermarket');
		if ($embedded) {
			$paginator->addParameter('tab', 'market');
			$paginator->addParameter('type', 'latest');
		}
		if ($view !== TransfermarketFeedService::VIEW_LATEST) {
			$paginator->addParameter('tf_view', $view);
		}
		if (isset($filters['country']) && strlen((string) $filters['country'])) {
			$paginator->addParameter('tf_country', (string) $filters['country']);
		}
		if (!empty($filters['league_id'])) {
			$paginator->addParameter('tf_league', (int) $filters['league_id']);
		}
		if (!empty($filters['club_id'])) {
			$paginator->addParameter('tf_club', (int) $filters['club_id']);
		}
		if (!empty($filters['advanced_open'])) {
			$paginator->addParameter('tf_adv', '1');
		}
		$map = array(
			'min_strength' => 'tf_min_strength',
			'max_strength' => 'tf_max_strength',
			'min_age' => 'tf_min_age',
			'max_age' => 'tf_max_age',
			'min_marketvalue' => 'tf_min_marketvalue',
			'max_marketvalue' => 'tf_max_marketvalue',
		);
		foreach ($map as $k => $param) {
			if (isset($filters[$k])) {
				$paginator->addParameter($param, (string) $filters[$k]);
			}
		}
		if (!empty($filters['loan_only'])) {
			$paginator->addParameter('tf_loan_only', '1');
		}
		if (!empty($filters['purchase_only'])) {
			$paginator->addParameter('tf_purchase_only', '1');
		}
		if (!empty($filters['season_cycle_id'])) {
			$paginator->addParameter('tf_season', (int) $filters['season_cycle_id']);
		}
		$quickMap = array(
			'keyword' => 'f_keyword',
			'sort' => 'sort',
			'max_salary' => 'f_max_salary',
		);
		foreach ($quickMap as $key => $param) {
			if (isset($filters[$key]) && (string) $filters[$key] !== '') {
				$paginator->addParameter($param, (string) $filters[$key]);
			}
		}
		if (isset($filters['min_strength'])) {
			$paginator->addParameter('f_min_strength', $filters['min_strength']);
		}
		if (isset($filters['max_age'])) {
			$paginator->addParameter('f_max_age', (int) $filters['max_age']);
		}
		if (isset($filters['max_marketvalue'])) {
			$paginator->addParameter('f_max_marketvalue', (int) $filters['max_marketvalue']);
		}
	}
}

?>
