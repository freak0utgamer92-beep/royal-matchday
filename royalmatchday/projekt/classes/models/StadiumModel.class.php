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
 * Provides data for information about user's stadium.
 */
class StadiumModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;
	
	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}
	
	/**
	 * (non-PHPdoc)
	 * @see IModel::renderView()
	 */
	public function renderView() {
		return TRUE;
	}
	
	/**
	 * (non-PHPdoc)
	 * @see IModel::getTemplateParameters()
	 */
	public function getTemplateParameters() {
		
		$teamId = $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		$stadiumSetupError = '';
		if ((int) $teamId > 0) {
			try {
				StadiumsDataService::ensureClubStadium($this->_websoccer, $this->_db, (int) $teamId);
			} catch (Throwable $e) {
				$stadiumSetupError = $e->getMessage();
			}
		}
		$stadium = null;
		try {
			$stadium = StadiumsDataService::getStadiumByTeamId($this->_websoccer, $this->_db, $teamId);
		} catch (Throwable $e) {
			$stadiumSetupError = trim($stadiumSetupError . ' ' . $e->getMessage());
		}
		$stadiumSponsoring = array(
			'enabled' => false,
			'naming_enabled' => false,
			'ads_enabled' => false,
			'capacity_total' => 0,
			'ad_slots_total' => 0,
			'naming_contract' => null,
			'naming_offer' => null,
			'ad_contracts' => array(),
			'ad_offers' => array(),
			'free_slots' => array(),
			'history' => array(),
			'naming_history' => array(),
			'ad_history' => array(),
			'annual_total' => 0,
			'naming_annual' => 0,
			'ads_annual' => 0,
			'history_total' => 0,
		);
		$sectors = array();
		if ($stadium) {
            $sectors = StadiumsDataService::getSectorsByStadiumId($this->_db,(int)$stadium["stadium_id"]);
        }

        // Stadion-Sponsoring (Naming Rights + Banden)
		if ($stadium && class_exists('StadiumSponsoringDataService')) {
			try {
				StadiumSponsoringDataService::ensureSchema($this->_db);
				$repairedAds = StadiumSponsoringDataService::repairInactiveAdContractsWithRemaining($this->_db, (int) $teamId);
				if ($repairedAds > 0) {
					$this->_websoccer->addFrontMessage(new FrontMessage(
						MESSAGE_TYPE_SUCCESS,
						getMessage('stadium_sponsor_ads_restored', $repairedAds),
						''
					));
				}
				$capacityTotal = (int) (($stadium['places_stands'] ?? 0) + ($stadium['places_seats'] ?? 0) + ($stadium['places_stands_grand'] ?? 0) + ($stadium['places_seats_grand'] ?? 0) + ($stadium['places_vip'] ?? 0));
				$adSlots = StadiumSponsoringDataService::calculateAdSlotsFromCapacity($capacityTotal);
				$stadiumSponsoring['enabled'] = true;
				$stadiumSponsoring['next_offer_at'] = StadiumSponsoringDataService::getEarliestOfferCooldownEnd($this->_db, (int) $teamId);
				$stadiumSponsoring['naming_enabled'] = StadiumSponsoringDataService::isNamingEnabled() && $capacityTotal >= StadiumSponsoringDataService::namingMinCapacity();
				$stadiumSponsoring['ads_enabled'] = StadiumSponsoringDataService::isAdsEnabled() && $capacityTotal >= StadiumSponsoringDataService::adsMinCapacity();
				$stadiumSponsoring['capacity_total'] = $capacityTotal;
				$stadiumSponsoring['ad_slots_total'] = $adSlots;
				$stadiumSponsoring['naming_contract'] = StadiumSponsoringDataService::getActiveNamingContract($this->_db, (int) $teamId);
				if ($stadiumSponsoring['naming_enabled'] && !$stadiumSponsoring['naming_contract']) {
					$stadiumSponsoring['naming_offer'] = StadiumSponsoringDataService::getOrCreateOffer($this->_websoccer, $this->_db, (int) $teamId, 'naming', 0, $capacityTotal);
					if ($stadiumSponsoring['naming_offer']) {
						$pattern = trim((string) ($stadiumSponsoring['naming_offer']['naming_pattern'] ?? ''));
						if ($pattern === '') $pattern = '{SPONSOR} Arena';
						$stadiumSponsoring['naming_offer']['display_name'] = trim(str_replace(
							array('{SPONSOR}', '{STADION}'),
							array((string) ($stadiumSponsoring['naming_offer']['sponsor_name'] ?? 'Sponsor'), (string) ($stadium['name'] ?? 'Stadion')),
							$pattern
						));
					}
				}
				$stadiumSponsoring['ad_contracts'] = StadiumSponsoringDataService::getActiveAdContracts($this->_db, (int) $teamId);
				if ($stadiumSponsoring['ads_enabled'] && $adSlots > 0) {
					$offerIds = array();
					for ($i = 1; $i <= $adSlots; $i++) {
						// Only create offer if slot not taken
						$taken = false;
						foreach ($stadiumSponsoring['ad_contracts'] as $c) {
							if ((int) ($c['slot_index'] ?? 0) === $i) { $taken = true; break; }
						}
						if (!$taken) {
							$stadiumSponsoring['free_slots'][] = $i;
							$offer = StadiumSponsoringDataService::getOrCreateOffer($this->_websoccer, $this->_db, (int) $teamId, 'ads', $i, $capacityTotal);
							if ($offer && !isset($offerIds[(int) $offer['id']]) && count($stadiumSponsoring['ad_offers']) < 4) {
								$stadiumSponsoring['ad_offers'][] = $offer;
								$offerIds[(int) $offer['id']] = true;
							}
						}
					}
				}
				$stadiumSponsoring['naming_annual'] = max(0, (int) ($stadiumSponsoring['naming_contract']['amount_per_season'] ?? 0));
				foreach ($stadiumSponsoring['ad_contracts'] as $contract) {
					$stadiumSponsoring['ads_annual'] += max(0, (int) ($contract['amount_per_home_match'] ?? 0));
				}
				$stadiumSponsoring['annual_total'] = $stadiumSponsoring['naming_annual'] + $stadiumSponsoring['ads_annual'];
				$stadiumSponsoring['history'] = StadiumSponsoringDataService::getHistory($this->_db, (int) $teamId);
				foreach ($stadiumSponsoring['history'] as $historyEntry) {
					$stadiumSponsoring['history_total'] += max(0, (int) ($historyEntry['contract_total'] ?? 0));
					if (($historyEntry['sponsor_type'] ?? '') === 'naming') {
						$stadiumSponsoring['naming_history'][] = $historyEntry;
					} else {
						$stadiumSponsoring['ad_history'][] = $historyEntry;
					}
				}
				$this->emitStadiumOfferPush((int) $teamId, $stadiumSponsoring['naming_offer'], 'naming');
				if (!empty($stadiumSponsoring['ad_offers']) && is_array($stadiumSponsoring['ad_offers'])) {
					foreach ($stadiumSponsoring['ad_offers'] as $adOffer) {
						$this->emitStadiumOfferPush((int) $teamId, $adOffer, 'ads');
					}
				}
			} catch (\Throwable $e) {
				// optional
			}
		}
		
		$construction = StadiumsDataService::getCurrentConstructionOrderOfTeam($this->_websoccer, $this->_db, $teamId);
		$builderOffers = array();
		$expansionPlan = null;
		$requestedTribune = (string) $this->_websoccer->getRequestParameter('extend_tribune');
		$requestedSeats = max(-20000,min(20000,(int)$this->_websoccer->getRequestParameter('extend_seats')));
		$requestedStanding = max(-20000,min(20000,(int)$this->_websoccer->getRequestParameter('extend_standing')));
		$offerKey = max(1, (int) $this->_websoccer->getRequestParameter('offer_key'));
		if ($offerKey === 1) $offerKey = (int) floor(getNowAsTimestamp() / 86400);
		if ($stadium && !$construction && $requestedTribune && ($requestedSeats !== 0 || $requestedStanding !== 0)) {
			$sideStanding = $sideSeats = $grandStanding = $grandSeats = $vips = 0;
			$currentTribuneCapacity = 0;
			switch ($requestedTribune) {
				case 'main_grand':
					$grandSeats = $requestedSeats;
					$requestedStanding = 0;
					$currentTribuneCapacity = (int) $stadium['places_stands_grand'] + (int) $stadium['places_seats_grand'];
					break;
				case 'vip':
					$vips = $requestedSeats;
					$requestedStanding = 0;
					$currentTribuneCapacity = (int) $stadium['places_vip'];
					break;
				case 'opposite': case 'north': case 'south':
					$sideSeats = $requestedSeats;
					$sideStanding = $requestedStanding;
					foreach ($sectors as $sector) {
						$sort = (int) ($sector['sort_order'] ?? 0);
						$wanted = array('opposite' => 20, 'north' => 30, 'south' => 35);
						if ($sort === $wanted[$requestedTribune]) $currentTribuneCapacity = (int) ($sector['capacity'] ?? 0);
					}
					break;
			}
			$builderOffers = StadiumsDataService::getBuilderOffersForExtension($this->_websoccer, $this->_db, $teamId,
				$sideStanding, $sideSeats, $grandStanding, $grandSeats, $vips, $offerKey, $requestedTribune);
			$currentTotal = (int) $stadium['places_stands'] + (int) $stadium['places_seats'] + (int) $stadium['places_stands_grand'] + (int) $stadium['places_seats_grand'] + (int) $stadium['places_vip'];
			$prices = array_column($builderOffers, 'totalCosts');
			$times = array_column($builderOffers, 'deadline_days');
			$expansionPlan = array(
				'tribune' => $requestedTribune,
				'current_tribune_capacity' => $currentTribuneCapacity,
				'new_tribune_capacity' => $currentTribuneCapacity + $requestedSeats + $requestedStanding,
				'current_total_capacity' => $currentTotal,
				'new_total_capacity' => $currentTotal + $requestedSeats + $requestedStanding,
				'seats' => $requestedSeats,
				'standing' => $requestedStanding,
				'cost_min' => $prices ? min($prices) : 0,
				'cost_max' => $prices ? max($prices) : 0,
				'days_min' => $times ? min($times) : 0,
				'days_max' => $times ? max($times) : 0,
				'offer_key' => $offerKey
			);
		}

		$modularProject = NULL;
		$modularPresets = array();
		$modularBuilders = array();
		$modularTribuneExpanded = array();
		$modularExpansionHistory = array();
		$modularExpansionEnabled = ($teamId > 0 && class_exists('StadiumExpansionDataService'));
		if ($modularExpansionEnabled) {
			try {
				StadiumExpansionDataService::ensureSchema($this->_db);
				$modularProject = StadiumExpansionDataService::getActiveProject($this->_db, $teamId);
				$modularPresets = StadiumExpansionDataService::getProjectPresets();
				$modularBuilders = StadiumExpansionDataService::getEligibleBuilders($this->_websoccer, $this->_db, $teamId);
				$modularExpansionHistory = StadiumExpansionDataService::getExpansionHistory($this->_db, $teamId, 40);
				foreach (array('main_grand', 'opposite', 'north', 'south', 'vip') as $tc) {
					$modularTribuneExpanded[$tc] = StadiumExpansionDataService::sumExpandedForTribune($this->_db, $teamId, $tc);
				}
			} catch (\Throwable $e) {
				$modularExpansionEnabled = false;
				$modularProject = NULL;
				$modularPresets = array();
				$modularBuilders = array();
				$modularExpansionHistory = array();
				$modularTribuneExpanded = array();
			}
		}
		
		$upgradeCosts = array();
		if ($stadium) {
			$upgradeCosts["pitch"] = StadiumsDataService::computeUpgradeCosts($this->_websoccer, "pitch", $stadium);
			$upgradeCosts["videowall"] = StadiumsDataService::computeUpgradeCosts($this->_websoccer, "videowall", $stadium);
			$upgradeCosts["seatsquality"] = StadiumsDataService::computeUpgradeCosts($this->_websoccer, "seatsquality", $stadium);
			$upgradeCosts["vipquality"] = StadiumsDataService::computeUpgradeCosts($this->_websoccer, "vipquality", $stadium);
		}
		$finalHosting = array(
			'enabled' => true,
			'season_id' => 0,
			'season_name' => '',
			'rows' => array(
				array('code' => 'cl', 'label' => (string) getConfig('intcomp_cl_name', 'Champions League'), 'capacity_min' => (int) getConfig('stadium_final_cl_capacity_min', 60000), 'infra_min' => (int) getConfig('stadium_final_cl_infra_min', 3), 'fee' => (int) getConfig('stadium_final_cl_bid_fee', 5000000), 'prize' => (int) getConfig('stadium_final_cl_prize', 15000000), 'eligible' => false, 'reason' => 'stadium_final_err_no_data', 'applied' => false, 'status' => '', 'criteria_met' => 0, 'criteria_total' => 3),
				array('code' => 'el', 'label' => (string) getConfig('intcomp_el_name', 'Europa League'), 'capacity_min' => (int) getConfig('stadium_final_el_capacity_min', 40000), 'infra_min' => (int) getConfig('stadium_final_el_infra_min', 2), 'fee' => (int) getConfig('stadium_final_el_bid_fee', 3000000), 'prize' => (int) getConfig('stadium_final_el_prize', 8000000), 'eligible' => false, 'reason' => 'stadium_final_err_no_data', 'applied' => false, 'status' => '', 'criteria_met' => 0, 'criteria_total' => 3),
				array('code' => 'sc', 'label' => (string) getConfig('intcomp_supercup_name', 'Super Cup'), 'capacity_min' => (int) getConfig('stadium_final_sc_capacity_min', 30000), 'infra_min' => (int) getConfig('stadium_final_sc_infra_min', 2), 'fee' => (int) getConfig('stadium_final_sc_bid_fee', 1500000), 'prize' => (int) getConfig('stadium_final_sc_prize', 4000000), 'eligible' => false, 'reason' => 'stadium_final_err_no_data', 'applied' => false, 'status' => '', 'criteria_met' => 0, 'criteria_total' => 3)
			),
			'overview' => array('stadium_name' => (string) ($stadium['name'] ?? ''), 'capacity' => (int) (($stadium['places_stands'] ?? 0) + ($stadium['places_seats'] ?? 0) + ($stadium['places_stands_grand'] ?? 0) + ($stadium['places_seats_grand'] ?? 0) + ($stadium['places_vip'] ?? 0)), 'infra' => 0, 'no_construction' => true, 'not_insolvent' => true),
			'existing_bid' => null,
			'top_applicants' => array(),
			'latest_result' => null
		);
		if ($teamId > 0 && class_exists('StadiumFinalHostingService')) {
			try {
				$finalHosting = StadiumFinalHostingService::getTeamDashboard($this->_websoccer, $this->_db, $teamId);
			} catch (\Throwable $e) {
				// Keep fallback data visible in UI.
			}
		}

		$center = $stadium ? (new StadiumCenterDataService($this->_db,$this->_websoccer,$this->_i18n))
            ->dashboard((int)$teamId,$stadium,$construction,$modularProject,$expansionPlan) : null;
        if ($center) $center['internationalEligible'] = (bool) array_filter($finalHosting['rows'] ?? [],static fn($row)=>!empty($row['eligible']));

        return array(
			"managedClubId" => (int) $teamId,
			"stadiumSetupError" => $stadiumSetupError,
			"stadium" => $stadium,
			"stadiumSponsoring" => $stadiumSponsoring,
			"construction" => $construction,
			"builderOffers" => $builderOffers,
			"expansionPlan" => $expansionPlan,
			"upgradeCosts" => $upgradeCosts,
			"stadiumSectors" => $sectors,
            "center" => $center,
			"stadiumCapacityLimit" => (int) getConfig("stadium_max_total"),
			"modularProject" => $modularProject,
			"modularPresets" => $modularPresets,
			"modularBuilders" => $modularBuilders,
			"modularTribuneExpanded" => $modularTribuneExpanded,
			"modularTribuneMaxExpand" => class_exists('StadiumExpansionDataService') ? StadiumExpansionDataService::MAX_TRIBUNE_TOTAL_EXPAND : 15000,
			"modularExpansionEnabled" => $modularExpansionEnabled,
			"modularExpansionHistory" => $modularExpansionHistory,
			"finalHosting" => $finalHosting
		);
	}

	private function emitStadiumOfferPush($teamId, $offer, $kind = 'naming') {
		if (!is_array($offer) || (int) ($offer['id'] ?? 0) < 1) {
			return;
		}
		if (!isset($_SESSION)) {
			return;
		}
		$offerId = (int) $offer['id'];
		$slot = (int) ($offer['slot_index'] ?? 0);
		$sessionKey = 'stadium_' . $kind . '_push_' . (int) $teamId . '_' . $slot;
		if (isset($_SESSION[$sessionKey]) && (int) $_SESSION[$sessionKey] === $offerId) {
			return;
		}
		$_SESSION[$sessionKey] = $offerId;
		$partner = trim((string) ($offer['sponsor_name'] ?? ''));
		if ($partner === '') {
			$partner = '#' . (int) ($offer['sponsor_id'] ?? 0);
		}
		$msgKey = ($kind === 'ads') ? 'stadium_sponsor_ads_offer_push' : 'stadium_sponsor_naming_offer_push';
		$this->_websoccer->addFrontMessage(
			new FrontMessage(MESSAGE_TYPE_INFO, getMessage($msgKey, $partner), '')
		);
	}
	
}

?>
