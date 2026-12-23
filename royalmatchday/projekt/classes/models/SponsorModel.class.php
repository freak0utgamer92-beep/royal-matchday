<?php

class SponsorModel implements IModel {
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
		$teamId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		if ($teamId < 1) {
			throw new Exception(getMessage('feature_requires_team'));
		}

		SponsorsDataService::normalizeSponsorOfferData($this->_db);
		$team = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, $teamId);
		$activeTab = strtolower((string) $this->_websoccer->getRequestParameter('tab'));
		if (!in_array($activeTab, array('overview', 'offers', 'active', 'negotiations', 'analysis', 'history', 'stadium'), true)) {
			$activeTab = 'overview';
		}

		$expectationContext = SponsorsDataService::getClubExpectationContext($this->_websoccer, $this->_db, $teamId);
		$dynamicScore = (int) $expectationContext['score'];
		$slotConfig = SponsorsDataService::getSlotConfig();
		$contracts = $this->enrichContracts(
			SponsorsDataService::getActiveContractsByClubId($this->_websoccer, $this->_db, $teamId),
			$dynamicScore
		);
		$history = $this->enrichHistory(
			SponsorsDataService::getContractChronicleByClubId($this->_websoccer, $this->_db, $teamId)
		);

		$openSlots = SponsorsDataService::getOpenSlotsByClubId($this->_db, $teamId);
		$offerSlots = $this->reduceOpenSlotsForDisplay($openSlots);
		$teamMatchday = (int) MatchesDataService::getMatchdayNumberOfTeam($this->_websoccer, $this->_db, $teamId);
		$canChoose = SponsorsDataService::canClubChooseSponsors($this->_websoccer, $this->_db, $teamId);

		$offers = array();
		$offersBySlot = array();
		if ($canChoose) {
			foreach ($offerSlots as $slotType => $indices) {
				foreach ((array) $indices as $slotIndex) {
					$slotKey = $slotType . '_' . (int) $slotIndex;
					$offersBySlot[$slotKey] = array();
					foreach (SponsorsDataService::getSponsorOffersForSlot($this->_websoccer, $this->_db, $teamId, $slotType) as $offer) {
						$prepared = $this->enrichOffer($offer, $slotType, (int) $slotIndex, $expectationContext);
						$offers[] = $prepared;
						$offersBySlot[$slotKey][] = $prepared;
					}
				}
			}
		}
		usort($offers, function($left, $right) {
			return (int) ($right['deal_score'] ?? 0) - (int) ($left['deal_score'] ?? 0);
		});
		if (isset($offers[0])) {
			$offers[0]['is_top_deal'] = true;
		}

		$negotiationState = $this->buildNegotiationState($teamId);
		$profiles = SponsorCenterService::profiles($this->_db, array_merge(array_column($offers, 'sponsor_id'), array_column($contracts, 'sponsor_id'), array_column($history, 'sponsor_id'), array_column($negotiationState['items'], 'sponsor_id')));
		$pending = [];
		foreach ($history as $entry) {
			if ((int) $entry['active'] === 2) $pending[(int) $entry['renewed_contract_id']] = $entry;
		}
		$outfitter=ClubShopSales::outfitter($this->_db,$teamId);
		foreach ($contracts as &$contract) {
			$contract['outfitterTerms']=(int)($outfitter['id']??0)===(int)$contract['id']?$outfitter:[];
			$contract['pending'] = $pending[(int) $contract['id']] ?? null;
			$evaluation = SponsorCenterService::satisfaction($contract, $expectationContext, $profiles[(int) $contract['sponsor_id']] ?? []);
			$contract['satisfaction'] = $evaluation['score'];
			$contract['factors'] = $evaluation['factors'];
			$contract['leagueTerms'] = SponsorCenterService::leagueTerms($this->_db,(int)$contract['id']);
			$contract['relationship'] = ClubManagementService::ready($this->_db)
				? SponsorCenterService::relationship($this->_db,$teamId,(int)$contract['sponsor_id'],$evaluation['score']) : [];
		}
		unset($contract);
		foreach ($offers as &$offer) {
			$company = $profiles[(int) $offer['sponsor_id']] ?? [];
			$offer['exclusivity'] = $company['exclusivity'] ?? 'none';
			$offer['conflicts'] = [];
			$offer['restricted_offers'] = [];
			if (empty($company['industry'])) continue;
			foreach ($contracts as $contract) {
				$incumbent = $profiles[(int) $contract['sponsor_id']] ?? [];
				$industry = $contract['industry_snapshot'] ?: ($incumbent['industry'] ?? '');
				if (strcasecmp($industry, $company['industry']) !== 0) continue;
				$scopes = [$offer['exclusivity'], $contract['industry_exclusive']];
				if (in_array('industry', $scopes, true)
					|| ($contract['slot_type'] === $offer['slot_type'] && in_array('category', $scopes, true))) {
					$offer['conflicts'][] = $contract['name'];
				}
			}
			if ($offer['exclusivity'] !== 'none') {
				foreach ($offers as $other) {
					if ($other['id'] === $offer['id'] || ($offer['exclusivity'] === 'category' && $other['slot_type'] !== $offer['slot_type'])) continue;
					$competitor = $profiles[(int) $other['sponsor_id']] ?? [];
					if (strcasecmp($competitor['industry'] ?? '', $company['industry']) === 0) $offer['restricted_offers'][] = $other['name'];
				}
			}
		}
		unset($offer);
		$portfolio = $this->buildPortfolio($contracts, $slotConfig);
		$summary = $this->buildSummary($contracts, $slotConfig, $dynamicScore, $negotiationState['items']);
		$historySummary = $this->buildHistorySummary($history);
		$expiringContracts = array();
		foreach ($contracts as $contract) {
			if ((int) $contract['remaining_seasons'] <= 1 && !$contract['pending']) {
				$expiringContracts[] = $contract;
			}
		}

		$hasOpenSlots = false;
		foreach ($openSlots as $indices) {
			if (count((array) $indices) > 0) {
				$hasOpenSlots = true;
				break;
			}
		}

		$this->emitSponsorInterestPush($teamId, count($offers));
		$this->emitSponsorMomentumPush($teamId, $dynamicScore);

		$season = SponsorCenterService::season($this->_db, $teamId);
		$income = SponsorCenterService::income($this->_db, $teamId);
		$booked = 0;
		foreach ($income as $item) {
			if ($season && (int) $item['season_id'] === (int) $season['id']) $booked = (int) $item['total'];
		}
		return array(
			'sponsorToken' => SponsorCenterService::token(),
			'sponsorActiveTab' => $activeTab,
			'sponsorSeason' => $season,
			'sponsorPreseason' => SponsorCenterService::isPreseason($this->_db, $teamId),
			'sponsorIncome' => $income,
			'sponsorBooked' => $booked,
			'sponsorStadiumHistory' => $activeTab === 'history' ? StadiumSponsoringDataService::getHistory($this->_db, $teamId) : [],
			'sponsorStadium' => in_array($activeTab, ['overview', 'stadium'], true) ? SponsorCenterService::stadium($this->_websoccer, $this->_db, $teamId) : [],
			'sponsorProfiles' => $profiles,
			'sponsorAttractivenessFactors' => $expectationContext['factors'] ?? [],
			'sponsorFilter' => array_key_exists((string) $this->_websoccer->getRequestParameter('category'), $slotConfig) ? (string) $this->_websoccer->getRequestParameter('category') : '',
			'sponsorSelectedProfile' => $profiles[(int) $this->_websoccer->getRequestParameter('company')] ?? null,
			'sponsorTeam' => $team,
			'sponsorSummary' => $summary,
			'sponsorContracts' => $contracts,
			'sponsorContractHistory' => $history,
			'sponsorHistorySummary' => $historySummary,
			'sponsorPortfolio' => $portfolio,
			'sponsorOffers' => $offers,
			'offersBySlot' => $offersBySlot,
			'sponsorNegotiations' => $negotiationState['items'],
			'sponsorNegotiationRounds' => $activeTab === 'negotiations' ? $negotiationState['rounds'] : [],
			'selectedSponsorNegotiation' => $negotiationState['selected'],
			'expiringSponsorContracts' => $expiringContracts,
			'slotTypeLabels' => self::slotTypeLabels(),
			'slotConfig' => $slotConfig,
			'openSlots' => $openSlots,
			'canChooseSponsors' => $canChoose,
			'hasOpenSponsorSlots' => $hasOpenSlots,
			'teamMatchday' => $teamMatchday,
			'cupMatchesPlayed' => (int) MatchesDataService::getPlayedCupMatchCountOfTeam($this->_websoccer, $this->_db, $teamId),
			'sponsorEarliestMatchday' => max(1, (int) getConfig('sponsor_earliest_matchday', 3)),
			'sponsorEarliestCupMatches' => max(1, (int) getConfig('sponsor_earliest_cup_matches', 1)),
			'runtimeMin' => 1,
			'runtimeMax' => 10
		);
	}

	private static function slotTypeLabels() {
		return array(
			'main' => 'Hauptsponsor',
			'chest' => 'Brustsponsor',
			'outfitter' => 'Ausrüster',
			'premium' => 'Premium-Partner',
			'side' => 'Nebensponsor'
		);
	}

	private function enrichContracts(array $contracts, $dynamicScore) {
		$labels = self::slotTypeLabels();
		foreach ($contracts as $index => $contract) {
			$base = max(0, (int) ($contract['base_amount'] ?? 0));
			$bonus = max(0, (int) ($contract['b_sieg'] ?? 0) * 12)
				+ max(0, (int) ($contract['bonus_top5'] ?? 0))
				+ max(0, (int) ($contract['bonus_international'] ?? 0))
				+ max(0, (int) ($contract['bonus_cup'] ?? 0));
			$style = (string) ($contract['offer_style'] ?? 'secure');
			$satisfaction = max(0, min(100, (int) ($contract['satisfaction'] ?? 70)));
			$profile = $this->profileForStyle($style, $base, (string) ($contract['slot_type'] ?? 'side'));
			$contracts[$index]['base_amount'] = $base;
			$contracts[$index]['bonus_potential'] = $bonus;
			$contracts[$index]['slot_label'] = $labels[$contract['slot_type']] ?? (string) $contract['slot_type'];
			$contracts[$index]['satisfaction'] = $satisfaction;
			$contracts[$index]['partnership_seasons'] = max(1, (int) ($contract['agreed_seasons'] ?? 1) - max(0, (int) ($contract['remaining_seasons'] ?? 0)) + 1);
			$contracts[$index]['start_season_label'] = trim((string) ($contract['start_season_name'] ?? '')) !== '' ? (string) $contract['start_season_name'] : '—';
			$contracts[$index]['profile'] = $profile;
			$contracts[$index]['earned_bonus'] = max(0, (int) ($contract['bonus_income_paid'] ?? 0));
			$contracts[$index]['total_income'] = max(0, (int) ($contract['total_income_paid'] ?? 0));
		}
		return $contracts;
	}

	private function enrichOffer(array $offer, $slotType, $slotIndex, array $expectationContext) {
		$labels = self::slotTypeLabels();
		$base = max(0, (int) ($offer['base_amount'] ?? ($offer['effective_base_amount'] ?? 0)));
		$style = (string) ($offer['offer_style'] ?? 'secure');
		$profile = $this->profileForStyle($style, $base, $slotType);
		$riskScore = max(0, min(100, (int) ($offer['risk_score'] ?? $profile['risk_score'])));
		$realistic = max($base, (int) ($offer['realistic_amount'] ?? $base));
		$maximum = max($realistic, (int) ($offer['maximum_amount'] ?? $realistic));
		$expectationRank = max(1, (int) ($offer['target_placement'] ?? 10));
		$dealScore = (int) ($offer['deal_score'] ?? 0);

		$offer['slot_type'] = $slotType;
		$offer['slot_index'] = (int) $slotIndex;
		$offer['slot_label'] = $labels[$slotType] ?? $slotType;
		$offer['key'] = (string) (int) ($offer['id'] ?? 0);
		$offer['guaranteed_amount'] = $base;
		$offer['realistic_amount'] = $realistic;
		$offer['maximum_amount'] = $maximum;
		$offer['profile'] = $profile;
		$offer['risk_label'] = $riskScore >= 70 ? 'Hoch' : ($riskScore >= 40 ? 'Mittel' : 'Niedrig');
		$offer['risk_score'] = $riskScore;
		$offer['deal_score'] = $dealScore;
		$offer['is_top_deal'] = false;
		$offer['expires_in_days'] = max(0, (int) ceil(((int) ($offer['expires_at'] ?? 0) - getNowAsTimestamp()) / 86400));
		$offer['expectations'] = $this->buildOfferExpectations($expectationRank, $profile, $slotType, $expectationContext);
		return $offer;
	}

	private function buildOfferExpectations($targetPlacement, array $profile, $slotType, array $context) {
		$score = max(5, min(100, (int) ($context['score'] ?? 40)));
		$level = $score >= 95 ? 6 : ($score >= 88 ? 5 : ($score >= 80 ? 4 : ($score >= 70 ? 3 : ($score >= 58 ? 2 : ($score >= 45 ? 1 : 0)))));
		$profileKey = (string) ($profile['key'] ?? 'secure');
		if ($profileKey === 'ambitious' || $profileKey === 'premium') $level++;
		if ($profileKey === 'secure') $level--;
		if ($slotType === 'side') $level--;
		if ($slotType === 'main' || $slotType === 'chest') $level++;
		$level = max(0, min(6, $level));

		$targetPlacement = max(1, (int) $targetPlacement);
		$league = $targetPlacement === 1 ? 'Meisterschaft' : 'Top ' . $targetPlacement;
		$cupTargets = array('2. Runde', 'Achtelfinale', 'Viertelfinale', 'Halbfinale', 'Finale', 'Finale', 'Pokalsieg');
		if (!empty($context['international_participant'])) {
			$internationalTargets = array('Ligaphase', 'Ligaphase', 'Ligaphase überstehen', 'Achtelfinale', 'Viertelfinale', 'Halbfinale', ($profileKey === 'ambitious' || $profileKey === 'premium' ? 'Titel' : 'Finale'));
			$international = $internationalTargets[$level];
		} else {
			$international = $level <= 2 ? 'Keine Vorgabe' : ($level <= 4 ? 'Internationale Qualifikation' : 'Teilnahme erreichen');
		}
		$image = $score >= 88 ? 'Spitzenimage bestätigen' : ($score >= 70 ? 'Hohes Niveau halten' : ($score >= 50 ? 'Stabil entwickeln' : 'Reichweite aufbauen'));

		return array(
			'league' => $league,
			'cup' => $cupTargets[$level],
			'international' => $international,
			'image' => $image
		);
	}

	private function profileForStyle($style, $base, $slotType) {
		if ($style === 'ambitious') {
			return array(
				'key' => 'ambitious', 'label' => 'Ambitioniert', 'risk_label' => 'Mittel', 'risk_score' => 68,
				'description' => 'Hohe Zahlungen und großes Potenzial bei entsprechend anspruchsvollen sportlichen Zielen.'
			);
		}
		if (($slotType === 'main' || $slotType === 'chest') && $base >= 12000000) {
			return array(
				'key' => 'premium', 'label' => 'Premium', 'risk_label' => 'Mittel', 'risk_score' => 58,
				'description' => 'Hoher Fixbetrag mit hohen sportlichen und medialen Ansprüchen.'
			);
		}
		if ($style === 'risk') {
			return array(
				'key' => 'risk', 'label' => 'Risikoreich', 'risk_label' => 'Hoch', 'risk_score' => 84,
				'description' => 'Niedrigerer garantierter Betrag, dafür sehr hohe erfolgsabhängige Einnahmen.'
			);
		}
		if ($style === 'performance') {
			return array(
				'key' => 'performance', 'label' => 'Leistungsorientiert', 'risk_label' => 'Mittel', 'risk_score' => 60,
				'description' => 'Ausgewogener Fixbetrag mit starken Erfolgsboni.'
			);
		}
		return array(
			'key' => 'secure', 'label' => 'Sicher', 'risk_label' => 'Niedrig', 'risk_score' => 28,
			'description' => 'Hoher Fixbetrag, geringere Boni und überschaubare Erwartungen.'
		);
	}

	private function buildPortfolio(array $contracts, array $slotConfig) {
		$portfolio = array();
		$labels = self::slotTypeLabels();
		foreach (array('main', 'chest', 'outfitter', 'premium', 'side') as $type) {
			$matches = array();
			foreach ($contracts as $contract) {
				if ((string) ($contract['slot_type'] ?? '') === $type) {
					$matches[] = $contract;
				}
			}
			$portfolio[$type] = array(
				'type' => $type,
				'label' => $labels[$type],
				'contracts' => $matches,
				'primary' => isset($matches[0]) ? $matches[0] : null,
				'used' => count($matches),
				'total' => (int) ($slotConfig[$type] ?? 0),
				'last_slot' => max(array_merge([(int) ($slotConfig[$type] ?? 0)], array_map('intval', array_column($matches, 'slot_index'))))
			);
		}
		return $portfolio;
	}

	private function buildSummary(array $contracts, array $slotConfig, $dynamicScore, array $negotiations) {
		$guaranteed = 0;
		$possibleBonuses = 0;
		$satisfaction = 0;
		$risk = 0;
		$topPartner = null;
		foreach ($contracts as $contract) {
			$guaranteed += (int) $contract['base_amount'];
			$possibleBonuses += (int) $contract['bonus_potential'];
			$satisfaction += (int) $contract['satisfaction'];
			$risk += (int) $contract['profile']['risk_score'];
			if ($topPartner === null || (int) $contract['base_amount'] > (int) $topPartner['base_amount']) {
				$topPartner = $contract;
			}
		}
		$capacity = 0;
		foreach ($slotConfig as $count) {
			$capacity += (int) $count;
		}
		$count = count($contracts);
		return array(
			'season_total' => $guaranteed + (int) floor($possibleBonuses * 0.55),
			'guaranteed' => $guaranteed,
			'possible_bonuses' => $possibleBonuses,
			'active_count' => $count,
			'capacity' => $capacity,
			'attractiveness' => (int) $dynamicScore,
			'satisfaction' => $count > 0 ? (int) round($satisfaction / $count) : 0,
			'risk_score' => $count > 0 ? (int) round($risk / $count) : 0,
			'risk_label' => $count < 1 ? 'Niedrig' : (($risk / $count) >= 70 ? 'Hoch' : (($risk / $count) >= 45 ? 'Mittel' : 'Niedrig')),
			'top_partner' => $topPartner,
			'negotiation_count' => count($negotiations)
		);
	}

	private function buildNegotiationState($teamId) {
		$labels = self::slotTypeLabels();
		$items = SponsorsDataService::getNegotiationsByClubId($this->_db, $teamId);
		foreach ($items as $index => $item) {
			$style = (string) ($item['offer_style'] ?? 'secure');
			$items[$index]['slot_label'] = $labels[$item['slot_type']] ?? (string) $item['slot_type'];
			$items[$index]['profile'] = $this->profileForStyle($style, (int) $item['base_amount'], (string) $item['slot_type']);
			$items[$index]['chance_text'] = $this->negotiationChanceLabel((string) ($item['chance_label'] ?? 'good'));
			$items[$index]['reaction_text'] = $this->negotiationReaction((string) ($item['reaction'] ?? 'open'));
		}
		$selectedId = (int) $this->_websoccer->getRequestParameter('negotiation_id');
		$selected = null;
		if ($selectedId > 0) {
			foreach ($items as $item) {
				if ((int) $item['id'] === $selectedId) {
					$selected = $item;
					break;
				}
			}
		}
		if ($selected === null && isset($items[0])) {
			$selected = $items[0];
		}
		$rounds = [];
		if ($selected) {
			$result = $this->_db->querySelect('round_no,manager_base_amount,sponsor_base_amount,sponsor_contract_seasons',
				SponsorsDataService::T_NEGOTIATION_ROUND, 'negotiation_id=%d ORDER BY round_no DESC', (int) $selected['id']);
			while ($row = $result->fetch_array()) $rounds[] = $row;
			$result->free();
		}
		return array('items' => $items, 'selected' => $selected, 'rounds' => $rounds);
	}

	private function negotiationChanceLabel($label) {
		$labels = array('very_good' => 'Sehr wahrscheinlich', 'good' => 'Gut', 'balanced' => 'Ausgeglichen', 'risky' => 'Riskant', 'very_risky' => 'Sehr riskant');
		return $labels[$label] ?? 'Gut';
	}

	private function negotiationReaction($reaction) {
		$labels = array(
			'open' => 'Der Sponsor ist offen für dein erstes Gegenangebot.',
			'cooperative' => 'Der Sponsor kommt dir bei mehreren Konditionen entgegen.',
			'counter' => 'Der Sponsor bietet einen ausgewogenen Kompromiss an.',
			'firm_counter' => 'Der Sponsor bleibt bei seinem Rahmen, macht aber ein Gegenangebot.',
			'final_offer' => 'Das ist das letzte Angebot des Sponsors.'
		);
		return $labels[$reaction] ?? $labels['open'];
	}

	private function enrichHistory(array $history) {
		$labels = self::slotTypeLabels();
		foreach ($history as $index => $contract) {
			$duration = max(1, (int) ($contract['agreed_seasons'] ?? 1));
			$isActive = (int) ($contract['active'] ?? 0) === 1;
			$elapsedSeasons = $isActive
				? max(1, $duration - max(0, (int) ($contract['remaining_seasons'] ?? 0)) + 1)
				: $duration;
			$total = max(0, (int) ($contract['total_income_paid'] ?? 0));
			$history[$index]['slot_label'] = $labels[$contract['slot_type']] ?? (string) $contract['slot_type'];
			$history[$index]['start_season_label'] = trim((string) ($contract['start_season_name'] ?? '')) !== '' ? (string) $contract['start_season_name'] : '—';
			$history[$index]['duration'] = $duration;
			$history[$index]['elapsed_seasons'] = $elapsedSeasons;
			$history[$index]['is_active'] = $isActive;
			$history[$index]['status_label'] = (int) $contract['active'] === 2 ? 'Verlängerung vorgemerkt' : ($isActive ? 'Aktiv' : 'Beendet');
			$history[$index]['total_income'] = $total;
			$history[$index]['average_income'] = (int) floor($total / $elapsedSeasons);
		}
		return $history;
	}

	private function buildHistorySummary(array $history) {
		$total = 0;
		$averageTotal = 0;
		$longest = null;
		$highest = null;
		foreach ($history as $contract) {
			$total += (int) $contract['total_income'];
			$averageTotal += (int) $contract['average_income'];
			if ((int) $contract['active'] !== 2 && ($longest === null || (int) $contract['duration'] > (int) $longest['duration'])) {
				$longest = $contract;
			}
			if ($highest === null || (int) $contract['average_income'] > (int) $highest['average_income']) {
				$highest = $contract;
			}
		}
		$count = count($history);
		return array(
			'total_income' => $total,
			'average_income' => $count > 0 ? (int) floor($averageTotal / $count) : 0,
			'highest_season' => $highest ? (int) $highest['average_income'] : 0,
			'longest' => $longest,
			'highest' => $highest
		);
	}

	private function emitSponsorInterestPush($teamId, $totalInterested) {
		if ($totalInterested < 1 || !isset($_SESSION)) {
			return;
		}
		$key = 'sponsor_interest_push_' . (int) $teamId;
		$previous = isset($_SESSION[$key]) ? (int) $_SESSION[$key] : 0;
		if ($previous === (int) $totalInterested) {
			return;
		}
		$_SESSION[$key] = (int) $totalInterested;
		$this->_websoccer->addFrontMessage(new FrontMessage(
			MESSAGE_TYPE_INFO,
			getMessage('sponsor_interest_push', (int) $totalInterested),
			''
		));
	}

	private function emitSponsorMomentumPush($teamId, $score) {
		if (!isset($_SESSION)) {
			return;
		}
		$key = 'sponsor_score_' . (int) $teamId;
		$previous = isset($_SESSION[$key]) ? (int) $_SESSION[$key] : (int) $score;
		$_SESSION[$key] = (int) $score;
		$difference = (int) $score - $previous;
		if ($difference >= 8) {
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage('sponsor_momentum_up'), ''));
		} elseif ($difference <= -8) {
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_WARNING, getMessage('sponsor_momentum_down'), ''));
		}
	}

	private function reduceOpenSlotsForDisplay(array $openSlots) {
		$reduced = array();
		foreach (array('main', 'chest', 'outfitter', 'premium', 'side') as $type) {
			$reduced[$type] = array();
			$indices = isset($openSlots[$type]) ? (array) $openSlots[$type] : array();
			if (isset($indices[0])) {
				$reduced[$type][] = (int) $indices[0];
			}
		}
		return $reduced;
	}
}

?>
