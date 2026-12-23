<?php

require_once __DIR__.'/RmdSeasonCheckpoints.class.php';
require_once __DIR__.'/FootballWorldArchive.class.php';

final class RmdLeagueSeasonClose {
    public static function apply(WebSoccer $website, DbConnection $db, I18n $i18n, array $season, array $options,
        bool $isReserveLeague, bool $isBackgroundLeague, int $deferMovesForCycle = 0): void {
        $options += [
            'playerdisableage'=>0,'youthplayers_age_delete'=>0,'target_missed_popularityreduction'=>0,
            'target_missed_penalty'=>0,'target_accomplished_reward'=>0,
        ];
        PlayersDataService::ensureSpielerStatusColumn($db);
        $seasonId = (int)$season['id'];
        $leagueId = (int)$season['liga_id'];
        $infraSanctions = [];
        if (class_exists('StadiumInfrastructureSanctionsService') &&
            ((int)getConfig('infra_sanctions_enabled') === 1 ||
                ($deferMovesForCycle && RmdSeasonCheckpoints::has($db,$seasonId,'infrastructure')))) {
            $applySanctions = static fn() => StadiumInfrastructureSanctionsService::applyForSeason($website,$db,$seasonId,$leagueId,$deferMovesForCycle>0);
            if ($deferMovesForCycle) {
                StadiumInfrastructureSanctionsService::ensureSchema($db);
                if (class_exists('FederationDataService')) FederationDataService::ensureSchema($db);
                RmdSeasonCheckpoints::atomicModule($db,$seasonId,'infrastructure',$applySanctions);
                $infraSanctions = StadiumInfrastructureSanctionsService::recordedSeasonEffects($db,$seasonId,$leagueId);
            } else {
                try {
                    $infraSanctions = $applySanctions();
                } catch (Throwable $e) {
                    error_log('Season infrastructure sanctions: '.$e->getMessage());
                }
            }
        }

			try {
				if (class_exists('PlayerDevelopmentPipelineService')) {
					PlayerDevelopmentPipelineService::processLeagueSeasonEnd($website, $db, $season['liga_id'], $season['id']);
				}
			} catch (Throwable $e) {
				if ($deferMovesForCycle) throw $e;
                error_log('Spielerentwicklung zum Saisonabschluss: '.$e->getMessage());
			}

			try {
				if (class_exists('HallOfFameService')) {
					HallOfFameService::processLeagueSeasonEnd($website, $db, (int) $season['id'], (int) $season['liga_id']);
				}
			} catch (Throwable $e) {
				if ($deferMovesForCycle) throw $e;
                if (class_exists('RmdAwardCeremony',FALSE) && RmdAwardCeremony::enabled($db,(int)($season['season_cycle_id'] ?? 0))) throw $e;
				// Legacy season closes can proceed if the optional Hall of Fame calculation fails.
			}
			try {
				if (class_exists('ManagerSeasonAwardService')) {
					ManagerSeasonAwardService::processLeagueSeasonEnd($website, $db, (int) $season['id'], (int) $season['liga_id']);
				}
			} catch (Throwable $e) {
				if ($deferMovesForCycle) throw $e;
                // Non-fatal: continue without manager season awards.
			}
			try {
				if (class_exists('TvRightsService')) {
					TvRightsService::updateCountryRankingForSeasonName($db, (string) $season['name']);
				}
			} catch (Throwable $e) {
				if ($deferMovesForCycle) throw $e;
                // Non-fatal: continue without TV rights update.
			}

			// Annual player / youth / staff payroll for this league (before resetting season player stats).
			try {
				if (class_exists('SeasonEndSalaryPaymentsService')) {
					SeasonEndSalaryPaymentsService::processLeagueSeasonEnd($website, $db, (int) $season['liga_id'], (int) $season['id']);
				}
			} catch (Throwable $e) {
				throw new RuntimeException('Gehaltsabrechnung fehlgeschlagen.', 0, $e);
			}

		$seasoncolumns = array();
		$seasoncolumns['beendet'] = '1';

		$playerResetColumns = array('P.sa_tore', 'P.sa_spiele', 'P.sa_karten_gelb', 'P.sa_karten_gelb_rot', 'P.sa_karten_rot', 'P.sa_assists');
		RmdSeasonCheckpoints::rollPlayers($db,(int)$season['id'],(int)$season['liga_id']);

			// Vereinslose auf den Markt; abgelaufene Verträge nur bei Vereinen MIT Manager → ablösefrei (Markt).
			try {
				if (class_exists('TransfermarketDataService')) {
					TransfermarketDataService::movePlayersWithoutTeamToTransfermarket($website, $db);
                    PlayersDataService::ensureLendingSeasonAckColumn($db);
                    RmdSeasonCheckpoints::once($db,$seasonId,'expired_contracts',0,
                        static fn() => TransfermarketDataService::releaseExpiredContractsFromManagedClubs($website,$db));
				}
			} catch (Throwable $e) {
				if ($deferMovesForCycle) throw $e;
                // Non-fatal: continue with lending and remaining processing.
			}

		// Leihe (Saison-basiert): eine „Leih-Saison" endet erst, wenn Leihnehmer- UND Eigentümer-Liga
		// jeweils eine Saison abgeschlossen haben (Reihenfolge egal).
		try {
			if (getConfig('lending_enabled')) {
                PlayersDataService::ensureLendingSeasonAckColumn($db);
                if (class_exists('AdvancedTransferDataService')) AdvancedTransferDataService::prepareSeasonLoanSchema($db);
                if (class_exists('MessagesDataService') && getConfig('messages_enabled')) MessagesDataService::ensureBriefeVereinIdColumn($db);
                RmdSeasonCheckpoints::once($db,(int)$season['id'],'loan_contracts',0,static function() use ($website,$db,$season) {
                    PlayersDataService::processSeasonEndLendingAfterLeagueSeasonCompleted($website,$db,(int)$season['liga_id']);
                });
			}
		} catch (Throwable $e) {
            if ($deferMovesForCycle) throw new RuntimeException('Leihverträge konnten nicht fortgeschrieben werden.',0,$e);
            error_log('Season loan contracts: '.$e->getMessage());
		}

		// Decrease staff contract runtime (season-based) for teams in this league.
		try {
			if (class_exists('StaffsDataService')) {
				StaffsDataService::ensureSchema($db);
				RmdSeasonCheckpoints::once($db,(int)$season['id'],'staff_contracts',0,static function() use ($website,$db,$season) {
                    StaffsDataService::decreaseStaffContractsByOneSeason($website,$db,(int)$season['liga_id'],true);
                });
			}
		} catch (Throwable $e) {
            if ($deferMovesForCycle) throw new RuntimeException('Personalverträge konnten nicht fortgeschrieben werden.',0,$e);
            error_log('Season staff contracts: '.$e->getMessage());
		}

		// rset statistics of players without team
		$playersSql = 'UPDATE spieler AS P';
		$playersSql .= ' SET ';
		$firstColumn = TRUE;
		foreach ($playerResetColumns as $playerResetColumn) {
			if ($firstColumn) {
				$firstColumn = FALSE;
			} else {
				$playersSql .= ', ';
			}
			$playersSql .= $playerResetColumn . '= 0';
		}
		$playersSql .= ' WHERE P.status = \'1\' AND (P.verein_id = 0 OR P.verein_id IS NULL)';
		$db->executeQuery($playersSql);

		// disable old players (set to disabled state and reset team_id).
		$retirementAge = (int) $options['playerdisableage'];
		if ($retirementAge > 0) {

			$ageColumn = 'TIMESTAMPDIFF(YEAR,geburtstag,FROM_UNIXTIME('.(int)getNowAsTimestamp().'))';

			$retiredcolumns['P.status'] = '0';
			$retiredcolumns['P.verein_id'] = '';
			$whereCondition = 'T.liga_id = %d AND ' . $retirementAge . ' <= ' . $ageColumn;
            if (ClubMuseumService::ready($db)) {
                $museumRetirees = $db->querySelect('P.id,P.verein_id', 'spieler AS P INNER JOIN verein AS T ON T.id=P.verein_id', $whereCondition, $season['liga_id']);
                while ($museumPlayer=$museumRetirees->fetch_array()) ClubMuseumService::retire($db,(int)$museumPlayer['verein_id'],(int)$museumPlayer['id']);
                $museumRetirees->free();
            }
			$db->queryUpdate($retiredcolumns, 'spieler AS P INNER JOIN verein AS T ON T.id = P.verein_id', $whereCondition, $season['liga_id']);
		}

		try {
			if ($isBackgroundLeague && !RmdTestSeasonCenter::fullMatchEngine($db)
                && LeagueVisibilityService::reducedLeague($db,(int)$season['liga_id'])) {
				$work = static fn() => BackgroundLeagueSimulationService::processSeasonEndMaintenance($website, $db, (int) $season['liga_id'], (int) $season['id']);
                    if ($deferMovesForCycle) RmdSeasonCheckpoints::legacy($db,$seasonId,'background_maintenance',0,$work);
                    else $work();
			}
		} catch (Throwable $e) {
			if ($deferMovesForCycle) throw $e;
                // Non-fatal: background leagues must not block the visible season transition.
		}

		// get configurations for league changes
		$result = $db->querySelect('target_league_id,platz_von AS rank_from,platz_bis AS rank_to','tabelle_markierung', 'liga_id = %d AND target_league_id IS NOT NULL AND target_league_id > 0', $season['liga_id']);
		$moveConfigs = array();
		while ($moveConfig = $result->fetch_array()) {
			$moveConfigs[] = $moveConfig;
		}
		$result->free();

		// Determine actual team count of this league (needed for prize money max rank and relegation).
		$countRes = $db->querySelect('COUNT(*) AS c', 'verein', 'liga_id = %d AND sa_spiele > 0', (int) $season['liga_id'], 1);
		$countRow = $countRes->fetch_array();
		$countRes->free();
		$teamCount = (int) ($countRow['c'] ?? 0);

		// If no explicit movement configuration exists, fall back to league meta config (promote/relegate counts).
		if (!count($moveConfigs)) {
			$metaRes = $db->querySelect(
				'promote_target_league_id,promote_count,relegate_target_league_id,relegate_count',
				'liga',
				'id = %d',
				(int) $season['liga_id'],
				1
			);
			$meta = $metaRes->fetch_array();
			$metaRes->free();

			$promoteTarget = (int) ($meta['promote_target_league_id'] ?? 0);
			$promoteCount = (int) ($meta['promote_count'] ?? 0);
			if ($promoteTarget > 0 && $promoteCount > 0) {
				$moveConfigs[] = array('target_league_id' => $promoteTarget, 'rank_from' => 1, 'rank_to' => $promoteCount);
			}

			$relegTarget = (int) ($meta['relegate_target_league_id'] ?? 0);
			$relegCount = (int) ($meta['relegate_count'] ?? 0);
			if ($relegTarget > 0 && $relegCount > 0 && $teamCount > 0) {
				$from = max(1, $teamCount - $relegCount + 1);
				$moveConfigs[] = array('target_league_id' => $relegTarget, 'rank_from' => $from, 'rank_to' => $teamCount);
			}
		}
		if ($isReserveLeague) {
			$promoTarget = isset($options['reserve_promote_target_league']) ? (int) $options['reserve_promote_target_league'] : 0;
			$promoFrom = isset($options['reserve_promote_rank_from']) ? (int) $options['reserve_promote_rank_from'] : 0;
			$promoTo = isset($options['reserve_promote_rank_to']) ? (int) $options['reserve_promote_rank_to'] : 0;
			if ($promoTarget > 0 && $promoFrom > 0 && $promoTo >= $promoFrom) {
				$moveConfigs[] = array('target_league_id' => $promoTarget, 'rank_from' => $promoFrom, 'rank_to' => $promoTo);
			}
			$relegTarget = isset($options['reserve_relegate_target_league']) ? (int) $options['reserve_relegate_target_league'] : 0;
			$relegFrom = isset($options['reserve_relegate_rank_from']) ? (int) $options['reserve_relegate_rank_from'] : 0;
			$relegTo = isset($options['reserve_relegate_rank_to']) ? (int) $options['reserve_relegate_rank_to'] : 0;
			if ($relegTarget > 0 && $relegFrom > 0 && $relegTo >= $relegFrom) {
				$moveConfigs[] = array('target_league_id' => $relegTarget, 'rank_from' => $relegFrom, 'rank_to' => $relegTo);
			}
		}

        if (!$isReserveLeague) {
            FootballWorldArchive::captureLeague($db,$seasonId,(int)($season['season_cycle_id'] ?? 0),$leagueId);
            StadiumEconomyService::capture($db,(int)($season['season_cycle_id']??0),$leagueId);
        }

		// get teams in their ranking order
		$columns = 'id, sponsor_id, sponsor_spiele, min_target_rank, user_id';
		$fromTable = 'verein';
		$whereCondition = 'liga_id = %d AND sa_spiele > 0 ORDER BY sa_punkte DESC, (sa_tore - sa_gegentore) DESC, sa_siege DESC, sa_unentschieden DESC, sa_tore DESC, id ASC';
		$result = $db->querySelect($columns, $fromTable, $whereCondition, $season['liga_id']);

			// League prize money (seed defaults if empty, then pay per rank if configured).
			// Use actual team count of the league (or 16 minimum) so all ranks are covered.
			try {
				if (class_exists('LeaguePrizeMoneyService')) {
					$prizeMaxRank = max(16, (int) $teamCount);
					LeaguePrizeMoneyService::ensureDefaultsForLeague($db, (int) $season['liga_id'], $prizeMaxRank);
				}
			} catch (Throwable $e) {
				// Non-fatal: prize money table may not be set up; continue without defaults.
			}

		$maxYouthAge = (int) $options['youthplayers_age_delete'];
		if ($isReserveLeague) {
			$maxYouthAge = 0; // Reserve season completion must not delete youth players.
		}

		$rank = 1;
		while($team = $result->fetch_array()) {
			// update achievement of first 5 teams and pay sponsor premium to champion
			if ($rank <= 5) {
				$seasoncolumns['platz_' . $rank . '_id'] = $team['id'];

				// pay sponsor premium
				if ($rank === 1 && $team['sponsor_id'] && (int) $team['sponsor_spiele'] > 0) {
					$sponsorres = $db->querySelect('name, b_meisterschaft', 'sponsor', 'id = %d', $team['sponsor_id']);
					$sponsor = $sponsorres->fetch_array();
					if ($sponsor) {
						RmdSeasonCheckpoints::book($website,$db,(int)$season['id'],'champion_sponsor',(int)$team['id'],(int)$sponsor['b_meisterschaft'],
						'sponsor_championship_bonus_subject', $sponsor['name']);
					}
					$sponsorres->free();
				}

				// pay title bonus (contract clause) to league champion's players
				if ($rank === 1) {
					$bonusRes = $db->querySelect('SUM(vertrag_titelpraemie) AS s', 'spieler', 'verein_id = %d AND status = \'1\'', $team['id'], 1);
					$bonus = $bonusRes->fetch_array();
					$bonusRes->free();
					$totalTitleBonus = (isset($bonus['s']) && $bonus['s']) ? (int) $bonus['s'] : 0;
					if ($totalTitleBonus > 0) {
						RmdSeasonCheckpoints::book($website,$db,(int)$season['id'],'champion_payroll',(int)$team['id'],-$totalTitleBonus,
							'match_bonuspayment_subject', 'match_salarypayment_sender');
					}
				}

				if ($rank === 1 && class_exists('PlayerConfidenceService') && PlayerConfidenceService::isEnabled()) {
					PlayerConfidenceService::ensureSchema($db);
					$champStr = (int) getConfig('sim_confidence_evt_league_champion');
					$champRes = $db->querySelect('id', 'spieler', 'verein_id = %d AND status = \'1\'', $team['id']);
					while ($chp = $champRes->fetch_array()) {
						RmdSeasonCheckpoints::once($db,$seasonId,'champion_confidence',(int)$chp['id'],
                            static fn() => PlayerConfidenceService::addEffect($db,(int)$chp['id'],'league_champion',$champStr,0,true));
					}
					$champRes->free();
				}
			}

			// move to new league
			$alreadyMoved = false;
			if (isset($infraSanctions['forced_relegation']) && isset($infraSanctions['forced_relegation'][(int) $team['id']])) {
				$targetLeagueId = (int) $infraSanctions['forced_relegation'][(int) $team['id']];
				if ($targetLeagueId > 0) {
					$alreadyMoved = self::scheduleLeagueMove($db, $team, (int) $season['liga_id'], $targetLeagueId, $deferMovesForCycle, 'sanction');
				}
			}
			if (!$alreadyMoved) {
				foreach ($moveConfigs as $moveConfig) {
					if ($moveConfig['rank_from'] <= $rank && $moveConfig['rank_to'] >= $rank) {
						$targetLeagueId = (int) $moveConfig['target_league_id'];
						self::scheduleLeagueMove($db, $team, (int) $season['liga_id'], $targetLeagueId, $deferMovesForCycle, 'sporting');

						break;
					}
				}
			}

			// fire user or reduce popularity
			if ($team['user_id'] > 0) {

				// assign badge if applicable
				$res = $db->querySelect('id', 'badge',
						'event = \'completed_season_at_x\' AND event_benchmark = ' . $rank . ' AND id NOT IN (SELECT badge_id FROM badge_user WHERE user_id = ' . $team['user_id'] . ')',
						null, 1);
				$badge = $res->fetch_array();
				$res->free();
				if ($badge) {
                    if (class_exists('MessagesDataService') && getConfig('messages_enabled')) {
                        MessagesDataService::ensureBriefeVereinIdColumn($db);
                    }
                    RmdSeasonCheckpoints::once($db,$seasonId,'completion_badge',(int)$team['id'],
                        static fn() => BadgesDataService::awardBadge($website,$db,$team['user_id'],$badge['id']));
				}

				// check season target
				if ($team['min_target_rank'] > 0 && $team['min_target_rank'] < $rank) {

					// fire manager
					if (isset($options['target_missed_firemanager']) && $options['target_missed_firemanager']) {
						$db->queryUpdate(array('user_id' => ''), 'verein', 'id = %d', $team['id']);
					}

					// reduce popularity
					if ($options['target_missed_popularityreduction'] > 0) {
						$userres = $db->querySelect('fanbeliebtheit', 'user', 'id = %d', $team['user_id']);
						$manager = $userres->fetch_array();
						if ($manager) {
							$popularity = max(1, $manager['fanbeliebtheit'] - $options['target_missed_popularityreduction']);
							$db->queryUpdate(array('fanbeliebtheit' => $popularity), 'user', 'id = %d', $team['user_id']);
						}
						$userres->free();
					}

					// debit penalty
					if ($options['target_missed_penalty'] > 0) {
						RmdSeasonCheckpoints::book($website,$db,(int)$season['id'],'target_penalty',(int)$team['id'],-(int)$options['target_missed_penalty'],
							'seasontarget_failed_penalty_subject',getConfig('projectname'));
					}

				// pay reward for accomplishing target
				} else if ($team['min_target_rank'] > 0 && $team['min_target_rank'] >= $rank && $options['target_accomplished_reward'] > 0) {
					RmdSeasonCheckpoints::book($website,$db,(int)$season['id'],'target_reward',(int)$team['id'],(int)$options['target_accomplished_reward'],
						'seasontarget_accomplished_reward_subject',getConfig('projectname'));
				}
			}

			// Create achievement log even when the club has no user/manager.
			// TeamTitlesService reads league championships from `achievement` where rank=1.
			// Without this, "Meisterschaft" (count + hint) disappears for clubs without `user_id`.
			$chk = $db->querySelect(
				'id',
				'achievement',
				'team_id = %d AND season_id = %d AND `rank` = %d',
				array((int) ($team['id'] ?? 0), (int) ($season['id'] ?? 0), (int) $rank),
				1
			);
			$existsAchievement = $chk ? $chk->fetch_array() : null;
			if ($chk) $chk->free();
			if (!$existsAchievement) {
				$db->queryInsert(array(
					'user_id' => ((int) ($team['user_id'] ?? 0) > 0) ? $team['user_id'] : '',
					'team_id' => $team['id'],
					'season_id' => $season['id'],
					'rank' => $rank,
					'date_recorded' => getNowAsTimestamp()
				), 'achievement');
			}

				try {
					if (class_exists('ManagerMissionService') && (int) ($team['user_id'] ?? 0) > 0) {
						ManagerMissionService::onLeagueSeasonEndForTeam(
							$website,
							$db,
							(int) $season['id'],
							(int) $season['liga_id'],
							$team,
							$rank,
							$moveConfigs
						);
					}
				} catch (Throwable $e) {
					if ($deferMovesForCycle) throw $e;
                // Non-fatal: continue with prize money and remaining processing.
				}

            $reservePrizeRules=$isReserveLeague?RmdCompetitionRewards::snapshot($db,$seasonId,'league',(string)$season['liga_id']):null;
			if ($isReserveLeague && (!$reservePrizeRules || !empty($reservePrizeRules['legacy']))) {
				$reserveReward = 0;
				if ($rank === 1 && isset($options['reserve_rank1_reward'])) {
					$reserveReward = (int) $options['reserve_rank1_reward'];
				} elseif ($rank === 2 && isset($options['reserve_rank2_reward'])) {
					$reserveReward = (int) $options['reserve_rank2_reward'];
				} elseif ($rank === 3 && isset($options['reserve_rank3_reward'])) {
					$reserveReward = (int) $options['reserve_rank3_reward'];
				}
				if ($reserveReward > 0) {
					CompetitionPrizeService::credit(
						$website,
						$db,
						(int) $team['id'],
						$reserveReward,
						'season_reserve_reward_subject',
						getConfig('projectname'),
						'reserve_league',
						(int) $season['liga_id'],
						(int) $season['id'],
						'placement:' . $rank
					);
				}
			}

				// pay league prize money for this placement (pro league configurable)
				try {
					if (class_exists('LeaguePrizeMoneyService')) {
						$prize = LeaguePrizeMoneyService::getAmountForLeagueAndRank($db,(int)$season['liga_id'],$rank,$seasonId);
						if ($prize > 0) {
                            $payee=$isReserveLeague && $reservePrizeRules && empty($reservePrizeRules['legacy'])
                                ?(int)(RmdSpotlightService::query($db,'SELECT parent_club_id FROM verein WHERE id=?',[(int)$team['id']])[0]['parent_club_id']??0)
                                :(int)$team['id'];
							CompetitionPrizeService::credit(
								$website,
								$db,
								$payee,
								$prize,
								'season_league_prize_money_subject',
								getConfig('projectname'),
								'league',
								(int) $season['liga_id'],
								(int) $season['id'],
								'placement:' . $rank
							);
						}
					}
				} catch (Throwable $e) {
					if ($deferMovesForCycle) throw $e;
                // Non-fatal: log but continue with youth processing.
				}

            if ($maxYouthAge > 0) self::processYouthAgeLimit($website,$db,(int)$team['id'],$maxYouthAge);

                if(ClubMuseumService::ready($db)) ClubMuseumService::onSeason(new SeasonOfTeamCompletedEvent($website,$db,$i18n,$team['id'],$season['id'],$rank));
				// dispatch event
				try {
                    if (class_exists('PluginMediator')) {
                        $event = new SeasonOfTeamCompletedEvent($website,$db,$i18n,$team['id'],$seasonId,$rank);
                        $work = static fn() => PluginMediator::dispatchEvent($event);
                        if ($deferMovesForCycle) RmdSeasonCheckpoints::legacy($db,$seasonId,'team_completed_plugin',(int)$team['id'],$work);
                        else $work();
                    }
				} catch (Throwable $e) {
					if ($deferMovesForCycle) throw $e;
                // Non-fatal: continue with next team.
				}

			$rank++;
		}
			$result->free();
			try {
				if (class_exists('SponsorsDataService')) {
                    RmdSeasonCheckpoints::once($db,$seasonId,'sponsor_settlement',0,
                        static function() use ($website,$db,$seasonId,$leagueId) {
                            SponsorsDataService::settleSeasonBonusesForLeague($website,$db,$seasonId,$leagueId,true);
                            SponsorsDataService::decreaseContractSeasonsForLeague($db,$leagueId,$seasonId);
                        });
				}
			} catch (Throwable $e) {
				if ($deferMovesForCycle) throw $e;
                // Non-fatal: continue with season completion.
			}

			// reset clubs statistics of teams which have not been moved
		$teamcolumns = array();
		$teamcolumns['sa_tore'] = 0;
		$teamcolumns['sa_gegentore'] = 0;
		$teamcolumns['sa_spiele'] = 0;
		$teamcolumns['sa_siege'] = 0;
		$teamcolumns['sa_niederlagen'] = 0;
		$teamcolumns['sa_unentschieden'] = 0;
		$teamcolumns['sa_punkte'] = 0;
        RmdSeasonCheckpoints::once($db,(int)$season['id'],'league_results',0,static function() use ($db,$teamcolumns,$season,$infraSanctions,$seasoncolumns) {
            $db->queryUpdate($teamcolumns,'verein','liga_id = %d',$season['liga_id']);
            foreach (($infraSanctions['points_penalty']??[]) as $teamId=>$penaltyPoints) {
                if ((int)$penaltyPoints>0) $db->queryUpdate(['sa_punkte'=>-(int)$penaltyPoints],'verein','id = %d',(int)$teamId);
            }
            $db->queryUpdate($seasoncolumns,'saison','id = %d',$season['id']);
        });
        self::completeFollowups($website,$db,$season,$isReserveLeague,$deferMovesForCycle > 0);
    }

    private static function processYouthAgeLimit(WebSoccer $website,DbConnection $db,int $teamId,int $limit): void {
        YouthPlayersDataService::ensureSchema($db);
        $players = $db->querySelect('*','youthplayer','team_id = %d',$teamId);
        while ($player = $players->fetch_array()) {
            $age = YouthPlayersDataService::ageFromBirthdayField($player['geburtstag'] ?? '');
            if ($age < $limit) continue;
            $automaticPromotion = (int)getConfig('youth_season_end_auto_promote',1) === 1;
            if (YouthPlayersDataService::tryPromoteYouthAtSeasonEnd($website,$db,$player,$age)) continue;
            if (!$automaticPromotion || !GamePlayerDevelopmentService::installed($db)) {
                $db->queryDelete('youthplayer','id = %d',$player['id']);
            }
        }
        $players->free();
    }

    public static function completeFollowups(WebSoccer $website,DbConnection $db,array $season,bool $isReserveLeague,
        bool $replayable = false): void {
        $seasonId = (int)$season['id'];
        $leagueId = (int)$season['liga_id'];
        RmdSeasonCheckpoints::mark($db,$seasonId,'followup_started');

        if (class_exists('StatisticsAggregationService')) {
            self::followup($db,$seasonId,'statistics',$replayable,
                static fn() => StatisticsAggregationService::rebuild($db),false);
        }

        if (class_exists('HallOfFameService')) {
            self::followup($db,$seasonId,'global_hall_of_fame',$replayable,
                static fn() => HallOfFameService::processGlobalCycleIfComplete($website,$db,$seasonId));
        }

        if (class_exists('RefereeSeasonService')) {
            $work=static fn()=>RefereeSeasonService::onLeagueSeasonCompleted($website,$db,$seasonId,$leagueId);
            if ($replayable) {
                RefereeSeasonService::prepareForSeasonClose($db);
                RmdSeasonCheckpoints::atomicModule($db,$seasonId,'referees',$work);
            } else self::followup($db,$seasonId,'referees',false,$work);
        }

        if (class_exists('AdvancedTransferDataService')) {
            self::followup($db,$seasonId,'transfer_installments',$replayable,
                static fn() => AdvancedTransferDataService::processInstallmentsForLeagueSeasonTurnover($website,$db,$leagueId,$seasonId),false);
        }

        if (class_exists('YouthAdvancedTransferDataService')) {
            self::followup($db,$seasonId,'youth_installments',$replayable,
                static fn() => YouthAdvancedTransferDataService::processYouthInstallmentsForLeagueSeasonTurnover($website,$db,$leagueId,$seasonId),false);
        }

        if (class_exists('StadiumExpansionDataService')) {
            self::followup($db,$seasonId,'stadium_projects',$replayable,
                static fn() => StadiumExpansionDataService::processSeasonEndForLeague($website,$db,$leagueId,$replayable ? $seasonId : 0),false);
        }

        if (class_exists('StadiumFinalHostingService')) {
            $work=static fn()=>StadiumFinalHostingService::processSeasonEnd($website,$db,$seasonId,$leagueId,$replayable);
            if ($replayable) {
                StadiumFinalHostingService::ensureSchema($db);
                if (class_exists('MessagesDataService') && getConfig('messages_enabled')) MessagesDataService::ensureBriefeVereinIdColumn($db);
                RmdSeasonCheckpoints::atomicModule($db,$seasonId,'final_hosting',$work);
            } else self::followup($db,$seasonId,'final_hosting',false,$work);
        }

        if (class_exists('FederationFFPService')) {
            $work=static fn()=>FederationFFPService::runSeasonEndChecks($website,$db,$seasonId,$leagueId,$replayable);
            if ($replayable) {
                FederationFFPService::ensureSchema($db);
                if (class_exists('FederationDataService')) FederationDataService::bootstrap($db);
                RmdSeasonCheckpoints::atomicModule($db,$seasonId,'financial_fair_play',$work);
            } else self::followup($db,$seasonId,'financial_fair_play',false,$work);
        }

        if (class_exists('InternationalCompetitionService')) {
            self::followup($db,$seasonId,'international_auto',$replayable,
                static fn() => InternationalCompetitionService::processAutomation($website,$db,$seasonId));
        }

        if (class_exists('YouthLeagueDataService') && (int)getConfig('youth_league_enabled',1) === 1) {
            $land = RmdSpotlightService::query($db,'SELECT land FROM liga WHERE id=?',[$leagueId])[0]['land'] ?? '';
            $land = trim((string)$land) ?: null;
            $rewards=static fn()=>YouthLeagueDataService::paySeasonRewardsForSeason($website,$db,$seasonId,$land,$replayable);
            $relegation=static fn()=>YouthLeagueDataService::applyPromotionRelegationForEndedSeason($db,$seasonId,$land);
            if ($replayable) {
                YouthLeagueDataService::ensureSchema($db);
                RmdSeasonCheckpoints::atomicModule($db,$seasonId,'youth_rewards',$rewards);
                RmdSeasonCheckpoints::atomicModule($db,$seasonId,'youth_relegation',$relegation);
            } else {
                self::followup($db,$seasonId,'youth_rewards',false,$rewards);
                self::followup($db,$seasonId,'youth_relegation',false,$relegation);
            }
        }

        if (class_exists('YouthPlayersDataService') && (int)getConfig('youth_enabled',1) === 1) {
            self::followup($db,$seasonId,'youth_derived_skills',$replayable,
                static fn() => YouthPlayersDataService::backfillYouthDerivedSkillsBatch($db,600,0),false);
        }

        if (class_exists('DataRetentionService')) {
            self::followup($db,$seasonId,'data_retention',$replayable,
                static fn() => DataRetentionService::cleanupCompletedSeason($db,$seasonId),false);
        }

        RmdSeasonCheckpoints::mark($db,$seasonId,'outbox_ready');
        self::publishCompletion($website,$db,$season,$isReserveLeague);
    }

    private static function followup(DbConnection $db,int $seasonId,string $step,bool $replayable,callable $work,
        bool $journal = true): void {
        try {
            if ($replayable && $journal) RmdSeasonCheckpoints::legacy($db,$seasonId,$step,0,$work);
            else $work();
        } catch (Throwable $e) {
            if ($replayable) throw $e;
            error_log('Season follow-up '.$step.': '.$e->getMessage());
        }
    }

    public static function publishCompletion(WebSoccer $website,DbConnection $db,array $season,bool $isReserveLeague): void {
            CoreDomainEventPublisherService::publishRequired(
				$website,
				$db,
				DomainEventTypes::SEASON_COMPLETED_V1,
				'season',
				(int) $season['id'],
				'season-completed:' . (int) $season['id'],
				array(
					'season_id' => (int) $season['id'],
					'season_name' => (string) ($season['name'] ?? ''),
					'league_id' => (int) $season['liga_id'],
					'is_reserve_league' => (bool) $isReserveLeague
				)
			);
    }

    private static function scheduleLeagueMove(DbConnection $db,array &$team,int $source,int $target,int $cycle,string $reason): bool {
        if (!$cycle) return self::moveTeamToLeague($db,$team,$source,$target);
        if ($target<=0 || $source===$target) return false;
        $club=(int)$team['id'];
        RmdSpotlightService::query($db,'INSERT INTO rmd_season_execution_move
            (cycle_id,club_id,source_league_id,target_league_id) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE club_id=club_id',
            [$cycle,$club,$source,$target]);
        $move=RmdSpotlightService::query($db,'SELECT source_league_id,target_league_id FROM rmd_season_execution_move
            WHERE cycle_id=? AND club_id=?',[$cycle,$club])[0];
        if ((int)$move['source_league_id']!==$source || (int)$move['target_league_id']!==$target) {
            throw new DomainException("Der bereits geplante Ligawechsel für Verein #$club weicht von der aktuellen Planung ab.");
        }
        if (FootballWorldArchive::rfiReady($db)) {
            RmdSpotlightService::query($db,"UPDATE rmd_season_execution_move M
                JOIN liga S ON S.id=M.source_league_id JOIN liga T ON T.id=M.target_league_id
                SET M.decision_kind=?,M.source_name=S.name,M.target_name=T.name,
                    M.source_tier=S.league_level,M.target_tier=T.league_level
                WHERE M.cycle_id=? AND M.club_id=? AND M.decision_kind IS NULL AND M.completed_at=0",
                [$reason,$cycle,$club]);
        }
        return true;
    }

	public static function moveTeamToLeague(DbConnection $db, array &$team, $sourceLeagueId, $targetLeagueId, bool $schemaReady=false) {
		$teamId = (int) ($team['id'] ?? 0);
		$targetLeagueId = (int) $targetLeagueId;
		if ($teamId <= 0 || $targetLeagueId <= 0) {
			return false;
		}

		if (class_exists('PlayerConfidenceService') && PlayerConfidenceService::isEnabled()) {
			PlayerConfidenceService::onLeagueRelocationForTeamPlayers($db, $teamId, (int) $sourceLeagueId, $targetLeagueId);
		}

		$teamcolumns = array();
		$teamcolumns['liga_id'] = $targetLeagueId;
		$teamcolumns['sa_tore'] = 0;
		$teamcolumns['sa_gegentore'] = 0;
		$teamcolumns['sa_spiele'] = 0;
		$teamcolumns['sa_siege'] = 0;
		$teamcolumns['sa_niederlagen'] = 0;
		$teamcolumns['sa_unentschieden'] = 0;
		$teamcolumns['sa_punkte'] = 0;
		$db->queryUpdate($teamcolumns, 'verein', 'id = %d', $teamId);
		$team['liga_id'] = $targetLeagueId;

		if (class_exists('BackgroundLeagueSimulationService', false)) {
			$visibilityResult = BackgroundLeagueSimulationService::applyClubLeagueVisibility($db, $teamId, $targetLeagueId,$schemaReady);
			if (is_array($visibilityResult) && !empty($visibilityResult['manager_detached'])) {
				$team['_manager_detached_background'] = true;
			}
			if (is_array($visibilityResult) && !empty($visibilityResult['hidden'])) {
				$team['_moved_to_hidden_league'] = true;
			}
		}

		return true;
	}
}
