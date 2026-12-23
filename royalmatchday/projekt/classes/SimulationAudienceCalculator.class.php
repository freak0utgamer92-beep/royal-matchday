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
 * Calculates sold tickets for a given match.
 *
 * @author Ingo Hofmann
 */
class SimulationAudienceCalculator {

	/**
	 * Computes and stores the audience, including crediting the sales revenue.
	 * Considers following factors:
	 * - Fan popularity
	 * - Ticket prices (compared to league average prices, which are set by the admin)
	 * - bonus if the match is attractive. It is attractive if it is a cup match or if teams are neighbors in the standings.
	 *
	 * @param WebSoccer $websoccer request context.
	 * @param DbConnection $db database connection.
	 * @param SimulationMatch $match Simulation match for that the audience shall be computed.
	 * @param array<string,bool> $options credit_revenue: Ticketeinnahmen gutschreiben; update_club_ticket_stats: verein.last_* aktualisieren (z. B. bei Freundschaft ohne Einnahmen aus).
	 */
	public static function computeAndSaveAudience(WebSoccer $websoccer, DbConnection $db, SimulationMatch $match, array $options = array()) {
		if (!(bool) $match->homeTeam->isNationalTeam && (int) $match->homeTeam->id > 0 && (int) $match->id > 0) {
			if (SeasonTicketsService::ready($db)) {
                SeasonTicketsService::withReadOnlySchema($db,static fn()=>self::settleClubTickets($websoccer,$db,$match,$options));
            } else {
                self::settleClubTickets($websoccer,$db,$match,$options);
            }
			return;
		}
		$creditRevenue = !array_key_exists('credit_revenue', $options) || $options['credit_revenue'];
		$updateClubTicketStats = !array_key_exists('update_club_ticket_stats', $options) || $options['update_club_ticket_stats'];
		if (class_exists('TicketPricingService')) {
			TicketPricingService::ensureSchema($db);
		}
		$matchStadiumId = 0;
		$msr = $db->querySelect('stadion_id,saison_id', 'spiel', 'id = %d', (int) $match->id, 1);
		$msrow = $msr ? $msr->fetch_array() : null;
		if ($msr) {
			$msr->free();
		}
		if ($msrow && isset($msrow['stadion_id']) && (int) $msrow['stadion_id'] > 0) {
			$matchStadiumId = (int) $msrow['stadion_id'];
		}
		// get stadium, user and team info
		$homeInfo = self::getHomeInfo($websoccer, $db, $match->homeTeam->id);
		if (!$homeInfo && ($match->homeTeam->isNationalTeam == '1' || $match->homeTeam->isNationalTeam === true)) {
			$mr = $db->querySelect('stadion_id', 'spiel', 'id = %d', $match->id, 1);
			$mrow = $mr->fetch_array();
			$mr->free();
			$sid = (int) ($mrow['stadion_id'] ?? 0);
			if ($sid < 1 && class_exists('StadiumsDataService')) {
				$sid = StadiumsDataService::resolveStadiumIdForNationalTeamHomeFriendly($db, (int) $match->homeTeam->id);
				if ($sid > 0) {
					$db->queryUpdate(array('stadion_id' => (string) $sid), 'spiel', 'id = %d', $match->id);
				}
			}
			if ($sid > 0 && class_exists('StadiumsDataService')) {
				$tplClub = StadiumsDataService::getClubIdForStadiumHomeTemplate($db, $sid);
				if ($tplClub > 0) {
					$homeInfo = self::getHomeInfo($websoccer, $db, $tplClub);
				}
			}
		}
		if (!$homeInfo) {
			$homeInfo = self::getHomeInfoFlexible($websoccer, $db, (int) $match->homeTeam->id, $matchStadiumId);
		}
		if ($homeInfo && $matchStadiumId > 0 && (int) ($homeInfo['stadium_id'] ?? 0) !== $matchStadiumId) {
			$venue = self::loadStadiumCapacityRow($db, $matchStadiumId);
			if ($venue) {
				self::mergeVenueCapacitiesIntoHomeInfo($websoccer, $db, $homeInfo, $venue, (int) $match->homeTeam->id);
				$homeInfo['stadium_id'] = $matchStadiumId;
			}
		}
		if (!$homeInfo) {
			$homeInfo = self::buildEmergencyHomeInfo($db, $matchStadiumId);
		}
		$capSum = (int) ($homeInfo['places_stands'] ?? 0) + (int) ($homeInfo['places_seats'] ?? 0)
			+ (int) ($homeInfo['places_stands_grand'] ?? 0) + (int) ($homeInfo['places_seats_grand'] ?? 0) + (int) ($homeInfo['places_vip'] ?? 0);
		if ($capSum < 500) {
			$homeInfo = self::applySyntheticStadiumCapacity($homeInfo);
		}

		// Fanbeauftragter: erhöht effektive Popularität für Ticket-Nachfrage (indirekt Zuschauer / Einnahmen).
		if (class_exists('StaffsDataService')) {
			$popBoost = StaffsDataService::getFanOfficerAudiencePopularityShift($websoccer, $db, (int) $match->homeTeam->id);
			if ($popBoost > 0) {
				$homeInfo['popularity'] = min(100, (int) $homeInfo['popularity'] + $popBoost);
			}
		}

		// is match in particular attractive?
		$isAttractiveMatch = FALSE;
		if ($match->type == 'Pokalspiel') {
			$isAttractiveMatch = TRUE;
		} else if ($match->type == 'Ligaspiel') {
			// consider difference between points
			$tcolumns = 'sa_punkte';
			$fromTable = 'verein';
			$whereCondition = 'id = %d';

			$result = $db->querySelect($tcolumns, $fromTable, $whereCondition, $match->homeTeam->id);
			$home = $result->fetch_array();
			$result->free();

			$result = $db->querySelect($tcolumns, $fromTable, $whereCondition, $match->guestTeam->id);
			$guest = $result->fetch_array();
			$result->free();

			if (abs($home['sa_punkte'] - $guest['sa_punkte']) <= 9) {
				$isAttractiveMatch = TRUE;
			}
		}

		// consider stadium extras
		$maintenanceInfluence = $homeInfo['level_videowall'] * getConfig('stadium_videowall_effect');
		$maintenanceInfluenceSeats = (5 - $homeInfo['level_seatsquality']) * getConfig('stadium_seatsquality_effect');
		$maintenanceInfluenceVip = (5 - $homeInfo['level_vipquality']) * getConfig('stadium_vipquality_effect');

		// compute sold tickets
		$ctx = class_exists('TicketPricingService') ? TicketPricingService::resolveMatchContext($match) : 'league';
		$priceSet = self::resolvePriceSetByContext($homeInfo, $ctx);
		$compMultiplier = self::competitionDemandMultiplier($ctx);
		$topMatchBonus = self::getTopMatchBonus($match, $db);
		$demandMultiplier = max(0.4, min(2.5, $compMultiplier + $topMatchBonus));
		if (class_exists('TeamEffectsDataService') && TeamEffectsDataService::isEnabled()) {
			try {
				TeamEffectsDataService::ensureSchema($db);
				$attFx = TeamEffectsDataService::getActiveAttendanceBonusPct($db, (int) $match->homeTeam->id);
				if ($attFx != 0.0) {
					$demandMultiplier = max(0.35, min(2.6, $demandMultiplier * (1.0 + ($attFx / 100.0))));
				}
			} catch (Throwable $e) {
				// fail open
			}
		}
		$guestPop = self::fetchGuestFanPopularity($db, (int) $match->guestTeam->id);
		if ($guestPop !== null) {
			$draw = (max(10, min(100, $guestPop)) - 50.0) / 220.0;
			$demandMultiplier = max(0.4, min(2.5, $demandMultiplier + $draw));
		}
		$rateStands = self::computeRate($homeInfo['avg_price_stands'],
											$homeInfo['avg_sales_stands'],
											$priceSet['stands'],
											$homeInfo['popularity'],
											$isAttractiveMatch,
											$maintenanceInfluence,
											$demandMultiplier);

		$rateSeats = self::computeRate($homeInfo['avg_price_seats'],
											$homeInfo['avg_sales_seats'],
											$priceSet['seats'],
											$homeInfo['popularity'],
											$isAttractiveMatch,
											$maintenanceInfluence - $maintenanceInfluenceSeats,
											$demandMultiplier);

		$rateStandsGrand = self::computeRate($homeInfo['avg_price_stands'] * 1.2,
											$homeInfo['avg_sales_stands_grand'],
											$priceSet['stands_grand'],
											$homeInfo['popularity'],
											$isAttractiveMatch,
											$maintenanceInfluence,
											$demandMultiplier);

		$rateSeatsGrand = self::computeRate($homeInfo['avg_price_seats'] * 1.2,
											$homeInfo['avg_sales_seats_grand'],
											$priceSet['seats_grand'],
											$homeInfo['popularity'],
											$isAttractiveMatch,
											$maintenanceInfluence - $maintenanceInfluenceSeats,
											$demandMultiplier);

		$rateVip = self::computeRate($homeInfo['avg_price_vip'],
											$homeInfo['avg_sales_vip'],
											$priceSet['vip'],
											$homeInfo['popularity'],
											$isAttractiveMatch,
											$maintenanceInfluence - $maintenanceInfluenceVip,
											$demandMultiplier);

		// call plug-ins
		$event = new TicketsComputedEvent($websoccer, $db, I18n::getInstance(getConfig('supported_languages')),
				$match, $homeInfo['stadium_id'], $rateStands, $rateSeats, $rateStandsGrand, $rateSeatsGrand, $rateVip);
		PluginMediator::dispatchEvent($event);

		$tickets_stands = min(1, max(0, $rateStands)) * $homeInfo['places_stands'];
		$tickets_seats = min(1, max(0, $rateSeats)) * $homeInfo['places_seats'];
		$tickets_stands_grand = min(1, max(0, $rateStandsGrand)) * $homeInfo['places_stands_grand'];
		$tickets_seats_grand = min(1, max(0, $rateSeatsGrand)) * $homeInfo['places_seats_grand'];
		$tickets_vip = min(1, max(0, $rateVip)) * $homeInfo['places_vip'];

		// Robust fallback for installations with incomplete legacy data:
		// If calculated audience still collapses to zero, estimate a realistic minimum attendance
		// from capacity, popularity and competition type. This ensures managerless clubs and
		// normal clubs still attract spectators.
		$audienceComputed = (int) round($tickets_stands + $tickets_seats + $tickets_stands_grand + $tickets_seats_grand + $tickets_vip);
		if ($audienceComputed <= 0) {
			$fallbackAudience = self::fallbackAudienceEstimate($match, $homeInfo, $isAttractiveMatch, $demandMultiplier);
			if ($fallbackAudience > 0) {
				$capacityTotalFallback = max(1,
					(int) $homeInfo['places_stands']
					+ (int) $homeInfo['places_seats']
					+ (int) $homeInfo['places_stands_grand']
					+ (int) $homeInfo['places_seats_grand']
					+ (int) $homeInfo['places_vip']
				);
				$ratio = min(1.0, max(0.02, ((float) $fallbackAudience / $capacityTotalFallback)));
				$tickets_stands = (int) round($homeInfo['places_stands'] * $ratio);
				$tickets_seats = (int) round($homeInfo['places_seats'] * $ratio);
				$tickets_stands_grand = (int) round($homeInfo['places_stands_grand'] * $ratio);
				$tickets_seats_grand = (int) round($homeInfo['places_seats_grand'] * $ratio);
				$tickets_vip = (int) round($homeInfo['places_vip'] * min(1.0, $ratio * 0.75));
			}
		}

		// Zuschauer-Streuung: Zielsumme, dann Ticketaufteilung anpassen (Einnahmen/last_* konsistent mit spiel.zuschauer)
		$capacityTotal = max(1, (int) $homeInfo['places_stands'] + (int) $homeInfo['places_seats'] + (int) $homeInfo['places_stands_grand'] + (int) $homeInfo['places_seats_grand'] + (int) $homeInfo['places_vip']);
		$finalAudience = (int) round($tickets_stands + $tickets_seats + $tickets_stands_grand + $tickets_seats_grand + $tickets_vip);
		if (self::isReserveOrYouthContext($homeInfo)) {
			$bounds = self::reserveYouthAudienceBounds($homeInfo, $isAttractiveMatch);
			$finalAudience = max($bounds['min'], min($bounds['max'], $finalAudience));
			$finalAudience = self::applyAudienceVariance($match, $finalAudience, $capacityTotal, (int) $bounds['min'], (int) $bounds['max']);
		} else {
			$finalAudience = max(0, min($capacityTotal, $finalAudience));
			$finalAudience = self::applyAudienceVariance($match, $finalAudience, $capacityTotal, null, null);
		}
		self::alignSoldTicketsToAudience($homeInfo, $tickets_stands, $tickets_seats, $tickets_stands_grand, $tickets_seats_grand, $tickets_vip, $finalAudience);
		$finalAudience = (int) ($tickets_stands + $tickets_seats + $tickets_stands_grand + $tickets_seats_grand + $tickets_vip);

		$match->isSoldOut = ($capacityTotal > 0 && $finalAudience >= $capacityTotal);

		// update team statistic (nur wenn echte Einnahmen-Simulation gewünscht)
		if ($updateClubTicketStats) {
			$columns['last_steh'] = $tickets_stands;
			$columns['last_sitz'] = $tickets_seats;
			$columns['last_haupt_steh'] = $tickets_stands_grand;
			$columns['last_haupt_sitz'] = $tickets_seats_grand;
			$columns['last_vip'] = $tickets_vip;
			$fromTable = 'verein';
			$whereCondition = 'id = %d';
			$db->queryUpdate($columns, $fromTable, $whereCondition, $match->homeTeam->id);
		}

		$mcolumns['zuschauer'] = $finalAudience;
		$fromTable = 'spiel';
		$whereCondition = 'id = %d';
		$db->queryUpdate($mcolumns, $fromTable, $whereCondition, $match->id);

		// compute and credit income
		if ($creditRevenue) {
			$guestCap = (int) getConfig('stadium_guest_cap_max', 5000);
			$guestSold = min((int) $tickets_stands, $guestCap);
			$homeStandSold = max(0, (int) $tickets_stands - $guestSold);
			$revenue = $homeStandSold * $priceSet['stands'];
			$revenue += $guestSold * $priceSet['guest'];
			$revenue += $tickets_seats * $priceSet['seats'];
			$revenue += $tickets_stands_grand * $priceSet['stands_grand'];
			$revenue += $tickets_seats_grand * $priceSet['seats_grand'];
			$revenue += $tickets_vip * $priceSet['vip'];

			BankAccountDataService::bookCredit($websoccer, $db, $match->homeTeam->id,
					$revenue,
					'match_ticketrevenue_subject',
					'match_ticketrevenue_sender', [
						'source_system' => 'match',
						'reference_type' => 'match',
						'reference_id' => (int) $match->id,
						'season_id' => (int) ($msrow['saison_id'] ?? 0),
						'idempotency_key' => 'ticket:match:' . (int) $match->id,
					]);
		}
		// Stadion-Sponsoring (Banden + Naming) nach Heimspiel auszahlen / Restspiele reduzieren.
		if ($creditRevenue && class_exists('StadiumSponsoringDataService')) {
			try {
				StadiumSponsoringDataService::processHomeMatch($websoccer, $db, (int) $match->id, (int) $match->homeTeam->id,$match->ticketSettlementInTransaction);
			} catch (Exception $e) {
				// fail open
			}
		}
		$capacityTotal = max(1, (int) $homeInfo['places_stands'] + (int) $homeInfo['places_seats'] + (int) $homeInfo['places_stands_grand'] + (int) $homeInfo['places_seats_grand'] + (int) $homeInfo['places_vip']);
		$occupancy = ((float) $mcolumns['zuschauer'] / $capacityTotal) * 100.0;
		$match->homeFieldStrengthBonus = self::homeFieldBonusByOccupancy($occupancy);

		self::weakenPlayersDueToGrassQuality($websoccer, $homeInfo, $match);
		$isNtHome = ($match->homeTeam->isNationalTeam == '1' || $match->homeTeam->isNationalTeam === true);
		$isFriendly = self::isFriendlyMatchType($match->type ?? '');
		// Legacy clubs can legitimately have no stadium assigned. In that case
		// buildEmergencyHomeInfo() supplies synthetic capacities, but there is no
		// stadion row whose maintenance state can be updated.
		// Freundschaftsspiele belasten weder Rasen noch Stadionausstattung.
		if (!$isNtHome && !$isFriendly && $creditRevenue && (int) ($homeInfo['stadium_id'] ?? 0) > 0) {
			self::updateMaintenanceStatus($websoccer, $db, $homeInfo);
		}
	}

	/**
	 * The match row is also locked by individual price saves. A sale, its
	 * category breakdown and its finance booking are committed together.
	 */
	private static function settleClubTickets(WebSoccer $env, DbConnection $db, SimulationMatch $match, array $options): void {
		$ownTransaction = !$match->ticketSettlementInTransaction;
		$connection = $db->connection;
		$club = (int) $match->homeTeam->id;
		$id = (int) $match->id;
		$charge = !array_key_exists('credit_revenue',$options) || $options['credit_revenue'];
		if ($ownTransaction) $connection->begin_transaction();
		try {
			$r = $db->querySelect('id,home_verein,gast_verein,stadion_id,spieltyp,pokalname,pokalrunde,saison_id,zuschauer,berechnet,minutes,datum,neutral_venue',
				'spiel','id=%d FOR UPDATE',[$id]);
			$row = $r->fetch_assoc();
			$r->free();
			if (!$row || (int) $row['home_verein'] !== $club) throw new RuntimeException('Heimspiel für Ticketabrechnung nicht verfügbar.');
			$existing = TicketingService::settled($db,$id);
			$input = self::ticketInput($env,$db,$club,(int) $row['gast_verein'],$row['spieltyp'],(string) $row['pokalname'],(int) $row['stadion_id'],(string) $row['pokalrunde'],(int)$row['datum'],(bool)$row['neutral_venue']);
			$new = !$existing && (int) $row['berechnet'] === 0 && (int) $row['minutes'] === 0 && $row['zuschauer'] === null;
			if ($new) {
				if (SeasonTicketsService::ready($db) && !self::isReserveOrYouthContext($input['home'])) {
                    $pass=null;
                    if ($charge && $row['spieltyp']==='Ligaspiel' && (int)$row['saison_id']>0) {
                        $pass=SeasonTicketsService::advance($env,$db,$club,(int)$row['saison_id'],max($env->getNowAsTimestamp(),(int)$row['datum']));
                    }
                    $input['season_pass']=SeasonTicketMatchService::context($db,$club,$row,$input,$pass);
                }
				$pricing=TicketingService::priceForMatch($db,$input,$id,$club);
				[$prices,$origin]=$pricing;
				$input['ignore_block_prices'] = $origin === 'individual';
				$spread = max(0.0,min(25.0,(float) getConfig('tickets_audience_variance_pct',8))) / 100;
				$sample = (crc32($id . '|' . $club . '|' . (int) $row['gast_verein']) % 1000003) / 1000003;
				$variation = 1 + $spread * (2 * $sample - 1);
				$sale = self::ticketEstimate($input,$prices,$variation);
				$sale += ['origin'=>$origin,'standard_prices'=>$input['prices'],'factors'=>$input['factors'],
					'variation'=>$variation,'stadium_id'=>(int) ($input['home']['stadium_id'] ?? 0),
					'home_league_id'=>(int)($input['home']['liga_id']??0)];
				TicketingService::storeSale($env,$db,$row,$club,$sale,$charge);
				if ($charge && !empty($pricing[2])) {
					$staffCenter=new StaffCenterService($db,$env);
					$staffCenter->query("INSERT IGNORE INTO staff_center_log(team_id,staff_id,event,detail,event_at,event_key) VALUES (?,?,'Erledigt',?,?,?)",
						[$club,(int)$pricing[2],'Eintrittspreise innerhalb deiner Vorgaben für Heimspiel #'.$id.' angewendet.',$env->getNowAsTimestamp(),'tickets/'.$id]);
				}
				$db->queryUpdate(['zuschauer'=>$sale['audience']],'spiel','id=%d',[$id]);
				if ($options['update_club_ticket_stats'] ?? true) {
					$sold = $sale['by_sector'];
					$db->queryUpdate(['last_steh'=>$sold['stands'],'last_sitz'=>$sold['seats'],'last_haupt_steh'=>$sold['stands_grand'],
						'last_haupt_sitz'=>$sold['seats_grand'],'last_vip'=>$sold['vip']],'verein','id=%d',[$club]);
				}
				if ((int) ($input['home']['stadium_id'] ?? 0) > 0 && !self::isFriendlyMatchType($match->type) && $charge) {
					self::updateMaintenanceStatus($env,$db,$input['home']);
				}
			} else {
				$sale = $existing ?? ['audience'=>(int) $row['zuschauer'],'capacity'=>array_sum($input['capacities'])];
			}
			if ($ownTransaction) $connection->commit();
		} catch (Throwable $error) {
			if ($ownTransaction) $connection->rollback();
			throw $error;
		}
		$cap = (int) $sale['capacity'];
		$match->isSoldOut = $cap > 0 && $sale['audience'] >= $cap;
		$match->homeFieldStrengthBonus = $cap > 0 ? self::homeFieldBonusByOccupancy(100 * $sale['audience'] / $cap) : 0;
		if (($options['apply_pitch']??true) && (int) ($input['home']['stadium_id'] ?? 0) > 0) {
			self::weakenPlayersDueToGrassQuality($env,$input['home'],$match);
		}
		if (($new || $existing) && $charge && class_exists('StadiumSponsoringDataService')) {
			try { StadiumSponsoringDataService::processHomeMatch($env,$db,$id,$club,!$ownTransaction); }
			catch (Exception $ignored) {}
		}
	}

	public static function settleBackgroundLeague(WebSoccer $env,DbConnection $db,int $id,int $home,int $away): void {
		$match=new SimulationMatch($id,new SimulationTeam($home,0),new SimulationTeam($away,0),0);
		$match->type='Ligaspiel';
		self::computeAndSaveAudience($env,$db,$match,['apply_pitch'=>false]);
	}


	/**
	 * @return array<string,mixed>|null
	 */
	private static function loadStadiumCapacityRow(DbConnection $db, $stadiumId) {
		$stadiumId = (int) $stadiumId;
		if ($stadiumId < 1) {
			return null;
		}
		$r = $db->querySelect(
			'id, p_steh, p_sitz, p_haupt_steh, p_haupt_sitz, p_vip, level_pitch, level_videowall, level_seatsquality, level_vipquality, maintenance_pitch, maintenance_videowall, maintenance_seatsquality, maintenance_vipquality',
			'stadion',
			'id = %d',
			$stadiumId,
			1
		);
		$row = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		return $row ? $row : null;
	}

	/**
	 * @param array<string,mixed> $homeInfo
	 * @param array<string,mixed> $venue stadion row
	 */
	private static function mergeVenueCapacitiesIntoHomeInfo(WebSoccer $websoccer, DbConnection $db, array &$homeInfo, array $venue, $homeTeamId) {
		$homeInfo['places_stands'] = (int) ($venue['p_steh'] ?? 0);
		$homeInfo['places_seats'] = (int) ($venue['p_sitz'] ?? 0);
		$homeInfo['places_stands_grand'] = (int) ($venue['p_haupt_steh'] ?? 0);
		$homeInfo['places_seats_grand'] = (int) ($venue['p_haupt_sitz'] ?? 0);
		$homeInfo['places_vip'] = (int) ($venue['p_vip'] ?? 0);
		$homeInfo['level_pitch'] = (int) ($venue['level_pitch'] ?? 3);
		$homeInfo['level_videowall'] = (int) ($venue['level_videowall'] ?? 3);
		$homeInfo['level_seatsquality'] = (int) ($venue['level_seatsquality'] ?? 3);
		$homeInfo['level_vipquality'] = (int) ($venue['level_vipquality'] ?? 3);
		$homeInfo['maintenance_pitch'] = (int) ($venue['maintenance_pitch'] ?? 10);
		$homeInfo['maintenance_videowall'] = (int) ($venue['maintenance_videowall'] ?? 10);
		$homeInfo['maintenance_seatsquality'] = (int) ($venue['maintenance_seatsquality'] ?? 10);
		$homeInfo['maintenance_vipquality'] = (int) ($venue['maintenance_vipquality'] ?? 10);
		if (class_exists('StadiumExpansionDataService')) {
			$block = StadiumExpansionDataService::getTicketCapacityBlockForTeam($websoccer, $db, (int) $homeTeamId);
			$homeInfo['places_stands'] = max(0, (int) $homeInfo['places_stands'] - (int) $block['p_steh']);
			$homeInfo['places_seats'] = max(0, (int) $homeInfo['places_seats'] - (int) $block['p_sitz']);
			$homeInfo['places_stands_grand'] = max(0, (int) $homeInfo['places_stands_grand'] - (int) $block['p_haupt_steh']);
			$homeInfo['places_seats_grand'] = max(0, (int) $homeInfo['places_seats_grand'] - (int) $block['p_haupt_sitz']);
			$homeInfo['places_vip'] = max(0, (int) $homeInfo['places_vip'] - (int) $block['p_vip']);
		}
	}

	/**
	 * @param array<string,mixed> $homeInfo
	 * @return array<string,mixed>
	 */
	private static function applySyntheticStadiumCapacity(array $homeInfo) {
		$homeInfo['places_stands'] = max((int) ($homeInfo['places_stands'] ?? 0), 8000);
		$homeInfo['places_seats'] = max((int) ($homeInfo['places_seats'] ?? 0), 4000);
		$homeInfo['places_stands_grand'] = max((int) ($homeInfo['places_stands_grand'] ?? 0), 2000);
		$homeInfo['places_seats_grand'] = max((int) ($homeInfo['places_seats_grand'] ?? 0), 1500);
		$homeInfo['places_vip'] = max((int) ($homeInfo['places_vip'] ?? 0), 200);
		$homeInfo['level_pitch'] = isset($homeInfo['level_pitch']) ? (int) $homeInfo['level_pitch'] : 3;
		$homeInfo['level_videowall'] = isset($homeInfo['level_videowall']) ? (int) $homeInfo['level_videowall'] : 3;
		$homeInfo['level_seatsquality'] = isset($homeInfo['level_seatsquality']) ? (int) $homeInfo['level_seatsquality'] : 3;
		$homeInfo['level_vipquality'] = isset($homeInfo['level_vipquality']) ? (int) $homeInfo['level_vipquality'] : 3;
		$homeInfo['maintenance_pitch'] = isset($homeInfo['maintenance_pitch']) ? (int) $homeInfo['maintenance_pitch'] : 10;
		$homeInfo['maintenance_videowall'] = isset($homeInfo['maintenance_videowall']) ? (int) $homeInfo['maintenance_videowall'] : 10;
		$homeInfo['maintenance_seatsquality'] = isset($homeInfo['maintenance_seatsquality']) ? (int) $homeInfo['maintenance_seatsquality'] : 10;
		$homeInfo['maintenance_vipquality'] = isset($homeInfo['maintenance_vipquality']) ? (int) $homeInfo['maintenance_vipquality'] : 10;
		if (!isset($homeInfo['popularity']) || (int) $homeInfo['popularity'] < 1) {
			$homeInfo['popularity'] = 50;
		}
		foreach (array('avg_price_stands', 'avg_price_seats', 'avg_price_vip', 'avg_sales_stands', 'avg_sales_seats', 'avg_sales_stands_grand', 'avg_sales_seats_grand', 'avg_sales_vip') as $k) {
			if (!isset($homeInfo[$k]) || (float) $homeInfo[$k] <= 0) {
				if (strpos($k, 'price') !== false) {
					$homeInfo[$k] = 15.0;
				} else {
					$homeInfo[$k] = 65.0;
				}
			}
		}
		return $homeInfo;
	}

	/**
	 * Builds a safe fallback dataset if legacy joins fail.
	 *
	 * @return array<string,mixed>
	 */
	private static function buildEmergencyHomeInfo(DbConnection $db, $matchStadiumId = 0) {
		$info = array(
			'stadium_id' => (int) $matchStadiumId,
			'is_reserve' => 0,
			'team_type' => 'first',
			'league_is_reserve' => 0,
			'places_stands' => 0,
			'places_seats' => 0,
			'places_stands_grand' => 0,
			'places_seats_grand' => 0,
			'places_vip' => 0,
			'level_pitch' => 3,
			'level_videowall' => 3,
			'level_seatsquality' => 3,
			'level_vipquality' => 3,
			'maintenance_pitch' => 10,
			'maintenance_videowall' => 10,
			'maintenance_seatsquality' => 10,
			'maintenance_vipquality' => 10,
			'popularity' => 50,
			'avg_price_stands' => 15.0,
			'avg_price_seats' => 25.0,
			'avg_price_vip' => 100.0,
			'avg_sales_stands' => 65.0,
			'avg_sales_seats' => 60.0,
			'avg_sales_stands_grand' => 58.0,
			'avg_sales_seats_grand' => 56.0,
			'avg_sales_vip' => 52.0,
			'price_stands' => 15,
			'price_seats' => 25,
			'price_stands_grand' => 18,
			'price_seats_grand' => 30,
			'price_vip' => 100,
		);

		if ((int) $matchStadiumId > 0) {
			$venue = self::loadStadiumCapacityRow($db, (int) $matchStadiumId);
			if ($venue) {
				$info['places_stands'] = (int) ($venue['p_steh'] ?? 0);
				$info['places_seats'] = (int) ($venue['p_sitz'] ?? 0);
				$info['places_stands_grand'] = (int) ($venue['p_haupt_steh'] ?? 0);
				$info['places_seats_grand'] = (int) ($venue['p_haupt_sitz'] ?? 0);
				$info['places_vip'] = (int) ($venue['p_vip'] ?? 0);
				$info['level_pitch'] = (int) ($venue['level_pitch'] ?? 3);
				$info['level_videowall'] = (int) ($venue['level_videowall'] ?? 3);
				$info['level_seatsquality'] = (int) ($venue['level_seatsquality'] ?? 3);
				$info['level_vipquality'] = (int) ($venue['level_vipquality'] ?? 3);
				$info['maintenance_pitch'] = (int) ($venue['maintenance_pitch'] ?? 10);
				$info['maintenance_videowall'] = (int) ($venue['maintenance_videowall'] ?? 10);
				$info['maintenance_seatsquality'] = (int) ($venue['maintenance_seatsquality'] ?? 10);
				$info['maintenance_vipquality'] = (int) ($venue['maintenance_vipquality'] ?? 10);
			}
		}

		return self::applySyntheticStadiumCapacity($info);
	}

	/**
	 * Wenn verein.stadion_id fehlt oder Join scheitert: Verein + optional Spiel-Stadion mit LEFT JOINs.
	 *
	 * @return array<string,mixed>|null
	 */
	private static function getHomeInfoFlexible(WebSoccer $websoccer, DbConnection $db, $teamId, $matchStadiumId = 0) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return null;
		}
		$sidExpr = ((int) $matchStadiumId > 0) ? (string) (int) $matchStadiumId : 'T.stadion_id';
		$sql = 'SELECT S.id AS stadium_id, T.stadion_id AS assigned_stadium_id,
			S.p_steh AS places_stands, S.p_sitz AS places_seats, S.p_haupt_steh AS places_stands_grand, S.p_haupt_sitz AS places_seats_grand, S.p_vip AS places_vip,
			S.level_pitch, S.level_videowall, S.level_seatsquality, S.level_vipquality,
			S.maintenance_pitch, S.maintenance_videowall, S.maintenance_seatsquality, S.maintenance_vipquality,
			COALESCE(U.fanbeliebtheit, 50) AS popularity,T.liga_id,
			COALESCE(T.is_reserve, 0) AS is_reserve, COALESCE(T.team_type, \'first\') AS team_type, COALESCE(L.is_reserve, 0) AS league_is_reserve,
			T.preis_stehen AS price_stands, T.preis_sitz AS price_seats, T.preis_haupt_stehen AS price_stands_grand, T.preis_haupt_sitze AS price_seats_grand, T.preis_vip AS price_vip,
			T.preis_liga_stehen, T.preis_liga_sitz, T.preis_liga_haupt_stehen, T.preis_liga_haupt_sitze, T.preis_liga_vip, T.preis_liga_gast,
			T.preis_pokal_stehen, T.preis_pokal_sitz, T.preis_pokal_haupt_stehen, T.preis_pokal_haupt_sitze, T.preis_pokal_vip, T.preis_pokal_gast,
			T.preis_int_stehen, T.preis_int_sitz, T.preis_int_haupt_stehen, T.preis_int_haupt_sitze, T.preis_int_vip, T.preis_int_gast,
			T.preis_fre_stehen, T.preis_fre_sitz, T.preis_fre_haupt_stehen, T.preis_fre_haupt_sitze, T.preis_fre_vip, T.preis_fre_gast,
			L.p_steh AS avg_sales_stands, L.p_sitz AS avg_sales_seats, L.p_haupt_steh AS avg_sales_stands_grand, L.p_haupt_sitz AS avg_sales_seats_grand, L.p_vip AS avg_sales_vip,
			L.preis_steh AS avg_price_stands, L.preis_sitz AS avg_price_seats, L.preis_vip AS avg_price_vip
			FROM verein AS T
			LEFT JOIN stadion AS S ON S.id = ' . $sidExpr . '
			LEFT JOIN liga AS L ON L.id = T.liga_id
			LEFT JOIN user AS U ON U.id = T.user_id
			WHERE T.id = ' . $teamId . ' LIMIT 1';
		$res = @$db->connection->query($sql);
		$record = $res ? $res->fetch_assoc() : null;
		if ($res) {
			$res->free();
		}
		if (!$record) {
			return null;
		}
		if (class_exists('StadiumExpansionDataService') && (int) $record['stadium_id'] > 0
			&& (int) $record['stadium_id'] === (int) $record['assigned_stadium_id']) {
			$block = StadiumExpansionDataService::getTicketCapacityBlockForTeam($websoccer, $db, $teamId);
			$record['places_stands'] = max(0, (int) ($record['places_stands'] ?? 0) - (int) $block['p_steh']);
			$record['places_seats'] = max(0, (int) ($record['places_seats'] ?? 0) - (int) $block['p_sitz']);
			$record['places_stands_grand'] = max(0, (int) ($record['places_stands_grand'] ?? 0) - (int) $block['p_haupt_steh']);
			$record['places_seats_grand'] = max(0, (int) ($record['places_seats_grand'] ?? 0) - (int) $block['p_haupt_sitz']);
			$record['places_vip'] = max(0, (int) ($record['places_vip'] ?? 0) - (int) $block['p_vip']);
		}
		if (class_exists('StadiumCenterDataService') && (int) $record['stadium_id'] > 0
			&& (int) $record['stadium_id'] === (int) $record['assigned_stadium_id']) {
			$record = StadiumCenterDataService::applyClassicCapacityBlock($db,$teamId,$record);
		}
		if (!empty($record['places_vip']) && StadiumEconomyService::ready($db)) {
			$vip=RmdSpotlightService::query($db,'SELECT rmd_vip_seats_per_unit FROM stadion WHERE id=?',[(int)$record['stadium_id']])[0]??[];
			$record['places_vip']*=max(1,(int)($vip['rmd_vip_seats_per_unit']??1));
		}
		return $record;
	}

	private static function getHomeInfo($websoccer, $db, $teamId) {
		$fromTable = 'verein AS T';
		$fromTable .= ' INNER JOIN stadion AS S ON S.id = T.stadion_id';
		$fromTable .= ' INNER JOIN liga AS L ON L.id = T.liga_id';
		$fromTable .= ' LEFT JOIN user AS U ON U.id = T.user_id';
		$whereCondition = 'T.id = %d';

		$columns['S.id'] = 'stadium_id';
		$columns['S.p_steh'] = 'places_stands';
		$columns['S.p_sitz'] = 'places_seats';
		$columns['S.p_haupt_steh'] = 'places_stands_grand';
		$columns['S.p_haupt_sitz'] = 'places_seats_grand';
		$columns['S.p_vip'] = 'places_vip';

		$columns['S.level_pitch'] = 'level_pitch';
		$columns['S.level_videowall'] = 'level_videowall';
		$columns['S.level_seatsquality'] = 'level_seatsquality';
		$columns['S.level_vipquality'] = 'level_vipquality';

		$columns['S.maintenance_pitch'] = 'maintenance_pitch';
		$columns['S.maintenance_videowall'] = 'maintenance_videowall';
		$columns['S.maintenance_seatsquality'] = 'maintenance_seatsquality';
		$columns['S.maintenance_vipquality'] = 'maintenance_vipquality';

		$columns['U.fanbeliebtheit'] = 'popularity';
		$columns['T.is_reserve'] = 'is_reserve';
		$columns['T.team_type'] = 'team_type';
		$columns['L.is_reserve'] = 'league_is_reserve';

		$columns['T.preis_stehen'] = 'price_stands';
		$columns['T.preis_sitz'] = 'price_seats';
		$columns['T.preis_haupt_stehen'] = 'price_stands_grand';
		$columns['T.preis_haupt_sitze'] = 'price_seats_grand';
		$columns['T.preis_vip'] = 'price_vip';
		$columns['T.preis_liga_stehen'] = 'preis_liga_stehen';
		$columns['T.preis_liga_sitz'] = 'preis_liga_sitz';
		$columns['T.preis_liga_haupt_stehen'] = 'preis_liga_haupt_stehen';
		$columns['T.preis_liga_haupt_sitze'] = 'preis_liga_haupt_sitze';
		$columns['T.preis_liga_vip'] = 'preis_liga_vip';
		$columns['T.preis_liga_gast'] = 'preis_liga_gast';
		$columns['T.preis_pokal_stehen'] = 'preis_pokal_stehen';
		$columns['T.preis_pokal_sitz'] = 'preis_pokal_sitz';
		$columns['T.preis_pokal_haupt_stehen'] = 'preis_pokal_haupt_stehen';
		$columns['T.preis_pokal_haupt_sitze'] = 'preis_pokal_haupt_sitze';
		$columns['T.preis_pokal_vip'] = 'preis_pokal_vip';
		$columns['T.preis_pokal_gast'] = 'preis_pokal_gast';
		$columns['T.preis_int_stehen'] = 'preis_int_stehen';
		$columns['T.preis_int_sitz'] = 'preis_int_sitz';
		$columns['T.preis_int_haupt_stehen'] = 'preis_int_haupt_stehen';
		$columns['T.preis_int_haupt_sitze'] = 'preis_int_haupt_sitze';
		$columns['T.preis_int_vip'] = 'preis_int_vip';
		$columns['T.preis_int_gast'] = 'preis_int_gast';
		$columns['T.preis_fre_stehen'] = 'preis_fre_stehen';
		$columns['T.preis_fre_sitz'] = 'preis_fre_sitz';
		$columns['T.preis_fre_haupt_stehen'] = 'preis_fre_haupt_stehen';
		$columns['T.preis_fre_haupt_sitze'] = 'preis_fre_haupt_sitze';
		$columns['T.preis_fre_vip'] = 'preis_fre_vip';
		$columns['T.preis_fre_gast'] = 'preis_fre_gast';

		$columns['L.p_steh'] = 'avg_sales_stands';
		$columns['L.p_sitz'] = 'avg_sales_seats';
		$columns['L.p_haupt_steh'] = 'avg_sales_stands_grand';
		$columns['L.p_haupt_sitz'] = 'avg_sales_seats_grand';
		$columns['L.p_vip'] = 'avg_sales_vip';

		$columns['L.preis_steh'] = 'avg_price_stands';
		$columns['L.preis_sitz'] = 'avg_price_seats';
		$columns['L.preis_vip'] = 'avg_price_vip';

		$result = $db->querySelect($columns, $fromTable, $whereCondition, $teamId);
		$record = $result->fetch_array();
		$result->free();

		if ($record && class_exists('StadiumExpansionDataService')) {
			$block = StadiumExpansionDataService::getTicketCapacityBlockForTeam($websoccer, $db, $teamId);
			$record['places_stands'] = max(0, (int) $record['places_stands'] - (int) $block['p_steh']);
			$record['places_seats'] = max(0, (int) $record['places_seats'] - (int) $block['p_sitz']);
			$record['places_stands_grand'] = max(0, (int) $record['places_stands_grand'] - (int) $block['p_haupt_steh']);
			$record['places_seats_grand'] = max(0, (int) $record['places_seats_grand'] - (int) $block['p_haupt_sitz']);
			$record['places_vip'] = max(0, (int) $record['places_vip'] - (int) $block['p_vip']);
		}

		return $record;
	}

	private static function resolvePriceSetByContext(array $homeInfo, $context) {
		$out = array(
			'stands' => (int) ($homeInfo['price_stands'] ?? 10),
			'seats' => (int) ($homeInfo['price_seats'] ?? 20),
			'stands_grand' => (int) ($homeInfo['price_stands_grand'] ?? 12),
			'seats_grand' => (int) ($homeInfo['price_seats_grand'] ?? 24),
			'vip' => (int) ($homeInfo['price_vip'] ?? 100),
			'guest' => (int) ($homeInfo['price_stands'] ?? 10)
		);
		if (!class_exists('TicketPricingService')) return $out;
		$prefix = TicketPricingService::prefixByContext($context);
		$out['stands'] = (int) ($homeInfo[$prefix . 'stehen'] ?? $out['stands']);
		$out['seats'] = (int) ($homeInfo[$prefix . 'sitz'] ?? $out['seats']);
		$out['stands_grand'] = (int) ($homeInfo[$prefix . 'haupt_stehen'] ?? $out['stands_grand']);
		$out['seats_grand'] = (int) ($homeInfo[$prefix . 'haupt_sitze'] ?? $out['seats_grand']);
		$out['vip'] = (int) ($homeInfo[$prefix . 'vip'] ?? $out['vip']);
		$out['guest'] = (int) ($homeInfo[$prefix . 'gast'] ?? $out['guest']);
		return $out;
	}

	private static function competitionDemandMultiplier($ctx) {
		if ($ctx === 'cup') return max(0.4, (float) getConfig('tickets_demand_mult_cup', 1.10));
		if ($ctx === 'international') return max(0.4, (float) getConfig('tickets_demand_mult_international', 1.30));
		if ($ctx === 'friendly') return max(0.4, (float) getConfig('tickets_demand_mult_friendly', 0.70));
		return max(0.4, (float) getConfig('tickets_demand_mult_league', 1.00));
	}

	private static function getTopMatchBonus(SimulationMatch $match, DbConnection $db) {
		// Optional: Derby / Spitzenspiel.
		$bonus = 0.0;
		if (!class_exists('ClubRelationsService', false)) {
			$relationsPath = dirname(__FILE__) . '/services/ClubRelationsService.class.php';
			if (is_file($relationsPath)) require_once $relationsPath;
		}
		if (class_exists('ClubRelationsService', false)) {
			try {
				if (ClubRelationsService::isAcceptedDerbyBetween($db, (int) $match->homeTeam->id, (int) $match->guestTeam->id)) {
					$bonus += 0.10;
				}
			} catch (\Throwable $e) {
				// ignore
			}
		}
		if ((string) $match->type === 'Ligaspiel') {
			$hr = $db->querySelect('sa_punkte', 'verein', 'id = %d', (int) $match->homeTeam->id, 1);
			$h = $hr->fetch_array(); $hr->free();
			$gr = $db->querySelect('sa_punkte', 'verein', 'id = %d', (int) $match->guestTeam->id, 1);
			$g = $gr->fetch_array(); $gr->free();
			if ($h && $g && abs((int) $h['sa_punkte'] - (int) $g['sa_punkte']) <= 3) {
				$bonus += 0.08;
			}
		}
		return $bonus;
	}

	/**
	 * Unified audience calculation for predictions, ecosystem, and AI recommendations.
	 * Uses the same price-elastic formula as the simulation to ensure consistency.
	 *
	 * @param array $homeInfo Team/stadium data with price columns (preis_liga_stehen, preis_pokal_stehen, etc.)
	 * @param string $context Match context: 'league', 'cup', 'international', 'friendly'
	 * @param array $capacities Stadium capacities: ['stands' => int, 'seats' => int, 'stands_grand' => int, 'seats_grand' => int, 'vip' => int]
	 * @param array $options Optional: ['is_attractive' => bool, 'demand_multiplier' => float, 'guest_popularity' => int]
	 * @return array ['audience' => int, 'occupancy_pct' => float, 'revenue' => int, 'by_sector' => array]
	 */
	public static function ticketInput(WebSoccer $env, DbConnection $db, int $club, int $opponent, string $type, string $cup = '', int $venue = 0, string $round = '', int $kickoff = 0, bool $neutral = false,string $squadOverride=''): array {
		$home = self::getHomeInfoFlexible($env, $db, $club, $venue) ?? [];
		if ($squadOverride==='youth') $home['team_type']='u19';
		$ctx = TicketingService::context($type, $cup);
		$popularity = (int) ($home['popularity'] ?? 50);
		$guest = $opponent > 0 ? self::fetchGuestFanPopularity($db, $opponent) : null;
		$derby = false;
		if ($opponent > 0 && class_exists('ClubRelationsService')) {
			try { $derby = ClubRelationsService::isAcceptedDerbyBetween($db, $club, $opponent); }
			catch (Throwable $ignored) {}
		}
		$gap = null;
		$form = 1.0;
		$teams = $db->querySelect('id,liga_id,sa_punkte,sa_spiele', 'verein', 'id IN (%d,%d)', [$club,$opponent]);
		$table = [];
		foreach ($teams as $row) $table[(int) $row['id']] = $row;
		$teams->free();
		$tableBonus = 0.0;
		if ($ctx === 'league' && !empty($table[$opponent]['sa_spiele']) && !empty($table[$club]['sa_spiele'])
			&& $table[$opponent]['liga_id'] === $table[$club]['liga_id']) {
			$gap = abs((int) $table[$club]['sa_punkte'] - (int) $table[$opponent]['sa_punkte']);
			if ($gap <= 6 && $table[$club]['liga_id'] > 0) {
				$highPoints = (int) max($table[$club]['sa_punkte'],$table[$opponent]['sa_punkte']);
				$lowPoints = $highPoints - $gap;
				$standings = $db->querySelect("COUNT(*) AS teams,SUM(sa_punkte>$highPoints) AS ahead_high,SUM(sa_punkte>=$lowPoints) AS ahead_low",
					'verein','liga_id=%d AND sa_spiele>0',[(int) $table[$club]['liga_id']]);
				$positions = $standings->fetch_assoc();
				$standings->free();
				if ($positions['teams'] >= 8 && ($positions['ahead_low'] <= 4 || $positions['ahead_high'] >= $positions['teams'] - 3)) {
					$tableBonus = max(0.0,min(0.25,(float) getConfig('tickets_table_weight',0.06)));
				}
			}
		}
		$neutral=$neutral || ($venue>0 && $venue!==(int)($home['assigned_stadium_id']??0));
		$market=StadiumEconomyService::matchMarket($db,$club,$opponent,(int)($home['liga_id']??0),$neutral);
		$formWeight = max(0.0,min(0.25,(float) getConfig('tickets_form_weight', $market ? 0.10 : 0.0)));
		if ($formWeight && $opponent > 0) {
			$recent = $db->querySelect('home_verein,home_tore,gast_tore', 'spiel',
				"(home_verein=%d OR gast_verein=%d) AND berechnet='1' AND spieltyp<>'Freundschaft' AND datum<=%d ORDER BY datum DESC,id DESC",
				[$club,$club,$env->getNowAsTimestamp()], 5);
			$points = $n = 0;
			foreach ($recent as $row) {
				$delta = ((int) $row['home_tore'] - (int) $row['gast_tore']) * ((int) $row['home_verein'] === $club ? 1 : -1);
				$points += $delta > 0 ? 3 : ($delta === 0 ? 1 : 0);
				$n++;
			}
			$recent->free();
			if ($n) $form += $formWeight * (2 * $points / (3 * $n) - 1);
		}
		$teamEffect = $building = 0.0;
		if ($home && class_exists('StaffsDataService')) {
			try { $popularity += StaffsDataService::getFanOfficerAudiencePopularityShift($env,$db,$club); }
			catch (Throwable $ignored) {}
		}
		if ($home && class_exists('TeamEffectsDataService') && TeamEffectsDataService::isEnabled()) {
			try { $teamEffect = (float) TeamEffectsDataService::getActiveAttendanceBonusPct($db,$club); }
			catch (Throwable $ignored) {}
		}
		if ($home && !CampusFacilityOperations::ready($db) && class_exists('StadiumEnvironmentPlugin')) {
			try { $building = StadiumEnvironmentPlugin::ticketBonus($env,$db,$club); }
			catch (Throwable $ignored) {}
		}
		$competition = self::competitionDemandMultiplier($ctx);
		$capacities = TicketingService::capacities($home);
		$seatsAvailable = array_sum($capacities);
		$squad=($home['team_type']??'')==='u19'?'youth':(self::isReserveOrYouthContext($home)?'reserve':'first');
		$isYouthInternational=$squad==='youth' && str_contains(mb_strtolower($cup),'youth league');
		if ($market) {
			$rules=$market['rules'];
			$competition=$rules[$ctx]??1.0;
			if ($squad!=='first') {
				$competition*=$rules[$squad];
				if ($isYouthInternational) $competition*=2.0;
			}
		}
        $campus=null;
        if ($home && !self::isReserveOrYouthContext($home) && CampusFacilityOperations::ready($db)
            && (int)$home['stadium_id']===(int)$home['assigned_stadium_id']) {
            $campus=CampusCenterEffects::audience($db,$club,$seatsAvailable);
            $building=0.0;
            $home['level_videowall']=$campus['video_level'];
        }
		$fanBase = 1.0;
		$fanWeight = max(0.0,min(0.20,(float) getConfig('tickets_fanbase_weight',0.05)));
		if (!$market && $seatsAvailable && $fanWeight && class_exists('FanEcosystemService')) {
			try {
				$fanRow = $db->querySelect('fans_total',FanEcosystemService::TABLE_PROFILE,'club_id=%d',[$club],1);
				$fans = (int) ($fanRow->fetch_assoc()['fans_total'] ?? 0);
				$fanRow->free();
				if ($fans > 0) $fanBase += $fanWeight * max(-1.0,min(1.0,log10($fans / $seatsAvailable)));
			} catch (Exception $ignored) {
				// Older fan data may not have a recorded profile.
			}
		}
		$derbyBonus = $derby ? max(0.0,min(0.5,(float) ($market['rules']['derby']??getConfig('tickets_derby_bonus', 0.10)))) : 0.0;
		$closeness = $gap !== null && $gap <= 3 ? 0.08 : 0.0;
		$roundBonus = 0.0;
		if (in_array($ctx,['cup','international'],true)) {
			$finalWeight = max(0.0,min(0.30,(float) getConfig('tickets_final_bonus',0.12)));
			$roundName = strtolower(trim($round));
			if (in_array($roundName,['finale','final','endspiel'],true)) $roundBonus = $finalWeight;
			elseif (in_array($roundName,['halbfinale','semi-final','semi-finals'],true)) $roundBonus = $finalWeight / 2;
		}
		$draw = $guest !== null ? (max(10,min(100,$guest))-50)/220 : 0.0;
		$historyFactor = 1.0;
		$historyWeight = max(0.0,min(0.20,(float) getConfig('tickets_history_weight',0.06)));
		if ($opponent && $historyWeight) {
			$matches = $db->querySelect('M.spieltyp,M.pokalname,M.zuschauer,X.payload',
				'ticketing_match_sale X INNER JOIN spiel M ON M.id=X.match_id',
				"X.club_id=%d AND M.berechnet='1' AND M.spieltyp='%s' AND M.datum<=%d ORDER BY M.datum DESC,M.id DESC",
				[$club,$type,$env->getNowAsTimestamp()],10);
			$historicSales = $historicCapacity = 0;
			foreach ($matches as $match) {
				if (TicketingService::context($match['spieltyp'],(string) $match['pokalname']) !== $ctx) continue;
				$past = json_decode($match['payload'],true);
				$historicSales += (int) $match['zuschauer'];
				$historicCapacity += (int) ($past['capacity'] ?? 0);
			}
			$matches->free();
			if ($historicCapacity) $historyFactor += $historyWeight * max(-1.0,min(1.0,($historicSales/$historicCapacity - 0.70)/0.30));
		}
		$fanBase *= 1 + FanCenterService::marketBonus($db,$club,'ticket');
		$timeFactor=1.0;
		if ($market && $kickoff>0) {
			$hour=(int)date('G',$kickoff);
			$timeFactor=((int)date('N',$kickoff)>=6?1.04:0.97)*($hour<13 || $hour>=21?0.94:1.0);
		}
		$appeal=$market?1+((float)$market['rules']['appeal']-65)/225:1.0;
		$importance=$market && $squad!=='first' ? 1+$derbyBonus+$roundBonus :
			1+($derbyBonus+$closeness+$roundBonus+$tableBonus+$draw)/max(0.4,$competition);
		$demand = $market
			? max(0,min(2.5,$competition*$importance*(1+$teamEffect/100)*$form*$fanBase*$historyFactor*$timeFactor*$appeal))
			: max(0.4,min(2.5,(($competition+$derbyBonus+$closeness+$roundBonus+$tableBonus)*(1+$teamEffect/100)+$draw)*$form*$fanBase*$historyFactor));
		$free = $squadOverride==='youth' || ($ctx === 'friendly' && !getConfig('sim_income_trough_friendly'));
		$factors = compact('derby','competition','derbyBonus','closeness','roundBonus','tableBonus','draw','form','fanBase','historyFactor','teamEffect','demand','building','popularity','guest','campus','timeFactor','appeal','market');
		$factors['context'] = $ctx;
		$blocks = [];
		if (class_exists('StadiumCenterLayout') && $seatsAvailable > 0 && !self::isReserveOrYouthContext($home)
			&& (int) $home['stadium_id'] === (int) $home['assigned_stadium_id']) {
			$layout = StadiumCenterLayout::decodeForView(StadiumCenterLayout::load($db,(int)$home['stadium_id']));
			$capacities = StadiumCenterLayout::ticketCapacity($home,$layout);
			$blocks = StadiumCenterLayout::allocate(StadiumCenterLayout::pools($capacities,$home),$layout);
		}
		return ['home'=>$home, 'capacities'=>$capacities, 'blocks'=>$blocks,'prices'=>self::resolvePriceSetByContext($home, $ctx),
			'factors'=>$factors,'free'=>$free,'attractive'=>$type === 'Pokalspiel' || ($gap !== null && $gap <= 9)];
	}

	public static function ticketEstimate(array $input, array $prices, float $variation = 1.0, bool $withDemand = false): array {
		$home = $input['home'];
		$f = $input['factors'];
		$capacity = $input['capacities'];
		$video = (int) ($home['level_videowall'] ?? 0) * (float) getConfig('stadium_videowall_effect', 0);
		$seats = $video - (5 - (int) ($home['level_seatsquality'] ?? 3)) * (float) getConfig('stadium_seatsquality_effect',0);
		$vip = $video - (5 - (int) ($home['level_vipquality'] ?? 3)) * (float) getConfig('stadium_vipquality_effect',0);
		$pStand = (float) ($home['avg_price_stands'] ?? 15);
		$pSeat = (float) ($home['avg_price_seats'] ?? 25);
		$average = [
			'stands'=>[$pStand,$home['avg_sales_stands'] ?? 65,$video,1.15],
			'seats'=>[$pSeat,$home['avg_sales_seats'] ?? 60,$seats,1.0],
			'guest'=>[$pStand,$home['avg_sales_stands'] ?? 65,0,1.25],
			'stands_grand'=>[1.2*$pStand,$home['avg_sales_stands_grand'] ?? 58,$video,0.9],
			'seats_grand'=>[1.2*$pSeat,$home['avg_sales_seats_grand'] ?? 56,$seats,0.85],
			'vip'=>[$home['avg_price_vip'] ?? 100,$home['avg_sales_vip'] ?? 52,$vip,0.65]
		];
		$sold = [];
		$baseSales = [];
		if ($input['free']) $prices = array_fill_keys(array_keys(TicketingService::SECTORS),0);
		$market=$f['market']??null;
		if ($market) {
			foreach ($market['rates'] as $key=>$rate) {
				$average[$key][0]=$market['prices'][$key];
				$average[$key][1]=$rate;
			}
			$average['guest'][0]=$market['prices']['stands'];
			$average['guest'][1]=$market['rates']['stands'];
		}
		$rateFor = static function (string $key,int $price,bool $uncapped = false) use ($average,$f,$input,$variation,$market,$capacity): float {
			if ($market && ($f['demand'] <= 0 || $capacity[$key] <= 0)) return 0;
			[$reference,$sales,$maintenance,$defaultSensitivity] = $average[$key];
			$popularity = $key === 'guest' ? ($f['guest'] ?? 50) : ($f['popularity'] ?? 50);
			$weight = max(0, min(0.5, (float) getConfig('tickets_popularity_weight', 1 / 4.2)));
			$sensitivity = max(0.15, min(3.0, (float) getConfig('tickets_sensitivity_' . $key,$defaultSensitivity)*($market['rules']['sensitivity']??1)));
			$rate = self::computeRate($reference,$sales,$price,max(0,min(100,$popularity)),$input['attractive'],
				$maintenance,$f['demand'],$sensitivity,$weight,!$uncapped && !$market,$market!==null);
			if ($rate > 0 && $key !== 'guest') {
                if (isset($f['campus'])) {
                    $factor=$f['campus']['factor']+($key==='vip' ? $f['campus']['vip'] : 0);
                    if ($f['campus']['premium'] && $price>1.10*$reference) {
                        $factor-=min(0.10,0.15*($price/max(1,$reference)-1.10));
                    }
                    $rate*=1+max(-0.15,min(0.12,$factor));
                } else {
                    $rate+=($f['building'] ?? 0)/100;
                }
            }
			if ($market) {
				if ($key==='guest') $rate*=$market['rules']['guest'];
				$rate*=($market['capacity_anchor'][$key]??0)/max(1,$capacity[$key]);
			}
			return $uncapped ? max(0,$rate * $variation) : min(1,max(0,$rate * $variation));
		};
		foreach ($average as $key => [$reference,$sales,$maintenance,$defaultSensitivity]) {
			$baseSales[$key] = max($market?0.0:10.0,min($market?100.0:95.0,(float) $sales));
		}
		$potential = [];
		if ($withDemand) {
			$demand = 0;
			foreach ($capacity as $key=>$count) $demand += $count * $rateFor($key,(int)($prices[$key]??0),true);
			$potential['ticket_demand'] = (int)round($demand);
		}
		if (!empty($input['blocks'])) {
            $quote=StadiumCenterLayout::ticketQuote($input,$prices,$rateFor)+['base_sales'=>$baseSales]+$potential;
            return SeasonTicketMatchService::apply($input,$quote,$variation);
        }
		foreach ($average as $key => $unused) $sold[$key] = $capacity[$key] * $rateFor($key,$prices[$key]);
		if (!$market && self::isReserveOrYouthContext($home)) {
			$limit = self::reserveYouthAudienceBounds($home,$input['attractive'])['max'];
			$total = array_sum($sold);
			if ($total > $limit) {
				$remaining = $limit;
				$fractions = [];
				foreach ($sold as $key => $count) {
					$exact = $count * $limit / $total;
					$sold[$key] = (int) floor($exact);
					$fractions[$key] = $exact - $sold[$key];
					$remaining -= $sold[$key];
				}
				arsort($fractions,SORT_NUMERIC);
				foreach (array_slice(array_keys($fractions),0,$remaining) as $key) $sold[$key]++;
			}
		}
		$quote=TicketingService::result($capacity,$sold,$prices)+['base_sales'=>$baseSales]+$potential;
        return SeasonTicketMatchService::apply($input,$quote,$variation);
	}

	public static function computeAudiencePrediction(array $homeInfo, $context, array $capacities, array $options = []) {
		$ctx = isset(TicketingService::CONTEXTS[$context]) ? $context : 'league';
		$prices = self::resolvePriceSetByContext($homeInfo,$ctx);
		$guest = isset($options['guest_popularity']) ? (int) $options['guest_popularity'] : null;
		$demand = self::competitionDemandMultiplier($ctx) + (float) ($options['demand_multiplier'] ?? 0);
		if ($guest !== null) $demand += (max(10,min(100,$guest))-50)/220;
		return self::ticketEstimate(['home'=>$homeInfo,'capacities'=>TicketingService::withGuestCapacity($capacities),
			'factors'=>['demand'=>max(0.4,min(2.5,$demand)),'guest'=>$guest,'popularity'=>$homeInfo['popularity'] ?? 50],
			'free'=>$ctx === 'friendly' && !getConfig('sim_income_trough_friendly'),'attractive'=>!empty($options['is_attractive'])],$prices);
	}


	private static function computeRate($avgPrice, $avgSales, $actualPrice, $fanpopularity, $isAttractiveMatch, $maintenanceInfluence, $demandMultiplier = 1.0, float $sensitivity = 1.0, float $popWeight = 1 / 4.2, bool $cap = true,bool $market=false) {
		$avgPrice = max(1.0, (float) $avgPrice);
		$avgSales = max($market?0.0:10.0, min($market?100.0:95.0, (float) $avgSales));
		$actualPrice = max(1.0, (float) $actualPrice);
		$rate = 100 - 16 * $sensitivity * pow($actualPrice / $avgPrice, 2);

		// consider average sales
		$deviation = $avgSales - (100 - 16 * $sensitivity);
		$rate = $rate + $deviation;

		// consider fan popularity (wider spread vs old 1/5 so Heim-Fanbasis stärker wirkt)
		if ($rate > 0) {
			$rate = $rate - 10 + $popWeight * $fanpopularity;
		}

		if ($isAttractiveMatch) {
			$rate = $rate * 1.1;
		}
		$rate = $rate * max($market?0:0.4, (float) $demandMultiplier);

		// stadium extras
		if ($rate > 0) {
			$rate = $rate + $maintenanceInfluence;
		}

		return ($cap ? min(100,max(0,$rate)) : max(0,$rate)) / 100;
	}

	private static function fallbackAudienceEstimate(SimulationMatch $match, array $homeInfo, $isAttractiveMatch, $demandMultiplier = 1.0) {
		$capacity = max(1,
			(int) ($homeInfo['places_stands'] ?? 0)
			+ (int) ($homeInfo['places_seats'] ?? 0)
			+ (int) ($homeInfo['places_stands_grand'] ?? 0)
			+ (int) ($homeInfo['places_seats_grand'] ?? 0)
			+ (int) ($homeInfo['places_vip'] ?? 0)
		);
		$popularity = max(10, min(100, (int) ($homeInfo['popularity'] ?? 50)));
		$fill = 0.22 + (($popularity / 100.0) * 0.26);
		if ((string) $match->type === 'Ligaspiel') $fill += 0.06;
		if ((string) $match->type === 'Pokalspiel') $fill += 0.10;
		if ($isAttractiveMatch) $fill += 0.08;
		$fill *= max(0.5, min(2.0, (float) $demandMultiplier));
		$fill = max(0.08, min(0.92, $fill));
		if (self::isReserveOrYouthContext($homeInfo)) {
			$bounds = self::reserveYouthAudienceBounds($homeInfo, $isAttractiveMatch);
			return (int) max($bounds['min'], min($bounds['max'], floor($capacity * 0.015)));
		}
		return (int) max(250, floor($capacity * $fill));
	}

	private static function isReserveOrYouthContext(array $homeInfo) {
		if ((int) ($homeInfo['is_reserve'] ?? 0) === 1) return true;
		if ((int) ($homeInfo['league_is_reserve'] ?? 0) === 1) return true;
		$type = strtolower(trim((string) ($homeInfo['team_type'] ?? 'first')));
		return in_array($type, array('u19', 'u23', 'reserve'), true);
	}

	private static function isYouthContext(array $homeInfo) {
		$type = strtolower(trim((string) ($homeInfo['team_type'] ?? 'first')));
		return in_array($type, array('u19', 'u23'), true);
	}

	/**
	 * @return array{min:int,max:int}
	 */
	private static function reserveYouthAudienceBounds(array $homeInfo, $isAttractiveMatch) {
		$type = strtolower(trim((string) ($homeInfo['team_type'] ?? 'first')));
		$isReserve = ((int) ($homeInfo['is_reserve'] ?? 0) === 1) || ((int) ($homeInfo['league_is_reserve'] ?? 0) === 1) || $type === 'reserve';

		if ($type === 'u19') {
			return array(
				'min' => 20,
				'max' => $isAttractiveMatch ? 120 : 100
			);
		}
		if ($type === 'u23') {
			return array(
				'min' => 35,
				'max' => $isAttractiveMatch ? 170 : 150
			);
		}
		if ($isReserve) {
			return array(
				'min' => 50,
				'max' => $isAttractiveMatch ? 240 : 220
			);
		}

		return array(
			'min' => 25,
			'max' => $isAttractiveMatch ? 180 : 160
		);
	}

	private static function homeFieldBonusByOccupancy($occupancyPct) {
		$occ = (float) $occupancyPct;
		if ($occ >= 100.0) return (int) getConfig('tickets_home_bonus_full', 5);
		if ($occ >= 80.0) return (int) getConfig('tickets_home_bonus_high', 3);
		if ($occ >= 60.0) return (int) getConfig('tickets_home_bonus_mid', 1);
		if ($occ >= 40.0) return (int) getConfig('tickets_home_bonus_low', 0);
		return (int) getConfig('tickets_home_bonus_very_low', -2);
	}

	/**
	 * Per-match spread so identical deterministic inputs do not always round to the same crowd.
	 * Factor is uniform in [1 - h/100, 1 + h/100] with h = tickets_audience_variance_pct (0 disables).
	 *
	 * @param int|null $minBound inclusive lower clamp (reserve/youth)
	 * @param int|null $maxBound inclusive upper clamp
	 * @return int
	 */
	private static function applyAudienceVariance(SimulationMatch $match, $audience, $capacityTotal, $minBound, $maxBound) {
		$half = (float) getConfig('tickets_audience_variance_pct', 8);
		$half = max(0.0, min(25.0, $half));
		$cap = max(1, (int) $capacityTotal);
		$mid = (int) round((float) $audience);
		if ($half < 0.01) {
			$n = $mid;
			if ($minBound !== null) {
				$n = max((int) $minBound, $n);
			}
			if ($maxBound !== null) {
				$n = min((int) $maxBound, $n);
			}
			return max(0, min($cap, $n));
		}
		$key = (string) $match->id . '|' . (string) $match->homeTeam->id . '|' . (string) $match->guestTeam->id;
		$raw = crc32($key);
		if ($raw < 0) {
			$raw += 4294967296;
		}
		$u = ($raw % 1000003) / 1000003.0;
		$mult = 1.0 - ($half / 100.0) + ($u * 2.0 * $half / 100.0);
		$n = (int) round($mid * $mult);
		$n = max(0, min($cap, $n));
		if ($minBound !== null) {
			$n = max((int) $minBound, $n);
		}
		if ($maxBound !== null) {
			$n = min((int) $maxBound, $n);
		}
		return max(0, $n);
	}

	/**
	 * Passt die verkauften Tickets je Kategorie an die Ziel-Zuschauerzahl an (Summe = Einnahmen = spiel.zuschauer).
	 *
	 * @return void
	 */
	private static function alignSoldTicketsToAudience(array $homeInfo, &$tickets_stands, &$tickets_seats, &$tickets_stands_grand, &$tickets_seats_grand, &$tickets_vip, $targetAudience) {
		$caps = array(
			max(0, (int) ($homeInfo['places_stands'] ?? 0)),
			max(0, (int) ($homeInfo['places_seats'] ?? 0)),
			max(0, (int) ($homeInfo['places_stands_grand'] ?? 0)),
			max(0, (int) ($homeInfo['places_seats_grand'] ?? 0)),
			max(0, (int) ($homeInfo['places_vip'] ?? 0))
		);
		$capTotal = $caps[0] + $caps[1] + $caps[2] + $caps[3] + $caps[4];
		if ($capTotal < 1) {
			$tickets_stands = 0;
			$tickets_seats = 0;
			$tickets_stands_grand = 0;
			$tickets_seats_grand = 0;
			$tickets_vip = 0;
			return;
		}
		$target = max(0, (int) $targetAudience);
		if ($target > $capTotal) {
			$target = $capTotal;
		}
		$vals = array(
			max(0, (int) round((float) $tickets_stands)),
			max(0, (int) round((float) $tickets_seats)),
			max(0, (int) round((float) $tickets_stands_grand)),
			max(0, (int) round((float) $tickets_seats_grand)),
			max(0, (int) round((float) $tickets_vip))
		);
		for ($i = 0; $i < 5; $i++) {
			if ($vals[$i] > $caps[$i]) {
				$vals[$i] = $caps[$i];
			}
		}
		$sum = $vals[0] + $vals[1] + $vals[2] + $vals[3] + $vals[4];
		if ($sum === $target) {
			$tickets_stands = $vals[0];
			$tickets_seats = $vals[1];
			$tickets_stands_grand = $vals[2];
			$tickets_seats_grand = $vals[3];
			$tickets_vip = $vals[4];
			return;
		}
		if ($sum < 1) {
			if ($target < 1) {
				$tickets_stands = $tickets_seats = $tickets_stands_grand = $tickets_seats_grand = $tickets_vip = 0;
				return;
			}
			$out = array(0, 0, 0, 0, 0);
			$frac = array();
			for ($i = 0; $i < 5; $i++) {
				$exact = $target * ($caps[$i] / $capTotal);
				$out[$i] = (int) floor($exact);
				$frac[$i] = $exact - $out[$i];
			}
			$rem = $target - ($out[0] + $out[1] + $out[2] + $out[3] + $out[4]);
			$order = array(0, 1, 2, 3, 4);
			usort($order, function ($a, $b) use ($frac) {
				if ($frac[$a] == $frac[$b]) {
					return 0;
				}
				return ($frac[$a] < $frac[$b]) ? 1 : -1;
			});
			for ($k = 0; $k < $capTotal && $rem > 0; $k++) {
				foreach ($order as $i) {
					if ($rem <= 0) {
						break 2;
					}
					if ($out[$i] < $caps[$i]) {
						$out[$i]++;
						$rem--;
					}
				}
			}
			$tickets_stands = $out[0];
			$tickets_seats = $out[1];
			$tickets_stands_grand = $out[2];
			$tickets_seats_grand = $out[3];
			$tickets_vip = $out[4];
			return;
		}
		$factor = $target / $sum;
		$ideal = array();
		for ($i = 0; $i < 5; $i++) {
			$ideal[$i] = $vals[$i] * $factor;
		}
		$out = array(0, 0, 0, 0, 0);
		$pairs = array();
		for ($i = 0; $i < 5; $i++) {
			$x = (int) floor($ideal[$i]);
			if ($x > $caps[$i]) {
				$x = $caps[$i];
			}
			$out[$i] = $x;
			$pairs[] = array('i' => $i, 'f' => $ideal[$i] - $x);
		}
		$rem = $target - ($out[0] + $out[1] + $out[2] + $out[3] + $out[4]);
		usort($pairs, function ($a, $b) {
			if ($a['f'] == $b['f']) {
				return 0;
			}
			return ($a['f'] < $b['f']) ? 1 : -1;
		});
		for ($k = 0; $k < $capTotal && $rem > 0; $k++) {
			foreach ($pairs as $p) {
				if ($rem <= 0) {
					break 2;
				}
				$i = (int) $p['i'];
				if ($out[$i] < $caps[$i]) {
					$out[$i]++;
					$rem--;
				}
			}
		}
		for ($guard = 0; $guard < $capTotal && $rem > 0; $guard++) {
			$picked = false;
			for ($i = 0; $i < 5; $i++) {
				if ($out[$i] < $caps[$i]) {
					$out[$i]++;
					$rem--;
					$picked = true;
					break;
				}
			}
			if (!$picked) {
				break;
			}
		}
		for ($k = 0; $k < $capTotal && $rem < 0; $k++) {
			$bi = -1;
			$bv = -1;
			for ($i = 0; $i < 5; $i++) {
				if ($out[$i] > $bv) {
					$bv = $out[$i];
					$bi = $i;
				}
			}
			if ($bi < 0 || $out[$bi] < 1) {
				break;
			}
			$out[$bi]--;
			$rem++;
		}
		$tickets_stands = $out[0];
		$tickets_seats = $out[1];
		$tickets_stands_grand = $out[2];
		$tickets_seats_grand = $out[3];
		$tickets_vip = $out[4];
	}

	/**
	 * Gast-Verein Fanbeliebtheit (User), für leichte Nachfrage-Korrektur.
	 *
	 * @return int|null 10..100 oder null
	 */
	private static function fetchGuestFanPopularity(DbConnection $db, $guestClubId) {
		$guestClubId = (int) $guestClubId;
		if ($guestClubId < 1) {
			return null;
		}
		$r = $db->querySelect(
			'COALESCE(U.fanbeliebtheit, 50) AS pop',
			'verein AS T LEFT JOIN user AS U ON U.id = T.user_id',
			'T.id = %d',
			$guestClubId,
			1
		);
		if (!$r) {
			return null;
		}
		$row = $r->fetch_array();
		$r->free();
		if (!$row || !array_key_exists('pop', $row)) {
			return null;
		}
		return (int) $row['pop'];
	}

	private static function updateMaintenanceStatus(WebSoccer $websoccer, DbConnection $db, $homeInfo) {
		$stadiumId = (int) ($homeInfo['stadium_id'] ?? 0);
		if ($stadiumId < 1) {
			return;
		}

		$columns = array(
				'maintenance_pitch' => $homeInfo['maintenance_pitch'] - 1,
				'maintenance_videowall' => $homeInfo['maintenance_videowall'] - 1,
				'maintenance_seatsquality' => $homeInfo['maintenance_seatsquality'] - 1,
				'maintenance_vipquality' => $homeInfo['maintenance_vipquality'] - 1
				);

		// check if maintenance interval expired
		$types = array('pitch', 'videowall', 'seatsquality', 'vipquality');
		foreach ($types as $type) {
			if ($columns['maintenance_' . $type] <= 0) {
				$columns['maintenance_' . $type] = getConfig('stadium_maintenanceinterval_' . $type);
				$columns['level_' . $type] = max(0, $homeInfo['level_' . $type] - 1);
			}
		}

		$db->queryUpdate($columns, 'stadion', 'id = %d', $stadiumId);
	}

	/**
	 * Identifies friendly fixtures without relying on one exact localized label.
	 *
	 * @param string $type Match type supplied by the scheduler.
	 * @return bool
	 */
	private static function isFriendlyMatchType($type) {
		$type = strtolower(trim((string) $type));
		return (strpos($type, 'freundschaft') !== false || strpos($type, 'friendly') !== false);
	}

	private static function weakenPlayersDueToGrassQuality(WebSoccer $websoccer, $homeInfo, SimulationMatch $match) {

		$strengthChange = (5 - $homeInfo['level_pitch']) * getConfig('stadium_pitch_effect');
		if ($strengthChange && $match->type != 'Freundschaft') {
			$playersAndPositions = $match->homeTeam->positionsAndPlayers;
			foreach ($playersAndPositions as $positions => $players) {
				foreach ($players as $player) {
					$player->strengthTech = max(1, $player->strengthTech - $strengthChange);
				}
			}
		}
	}
}
?>
