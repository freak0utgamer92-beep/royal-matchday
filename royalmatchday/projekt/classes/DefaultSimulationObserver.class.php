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

// define mark/grade improvements or downgrades for particular events.
define('MARK_IMPROVE_GOAL_SCORER', 1);
define('MARK_IMPROVE_GOAL_PASSPLAYER', 0.75);
define('MARK_DOWNGRADE_GOAL_GOALY', 0.8);
define('MARK_DOWNGRADE_SHOOTFAILURE', 0.5);
define('MARK_IMPROVE_SHOOTFAILURE_GOALY', 0.22);
define('MARK_IMPROVE_TACKLE_WINNER', 0.18);
define('MARK_DOWNGRADE_TACKLE_LOOSER', 0.5);
define('MARK_DOWNGRADE_BALLPASS_FAILURE', 0.2);
define('MARK_IMPROVE_BALLPASS_SUCCESS', 0.04);

/**
 * The default simulation observer updates statistics and player grades and controls playerWithBall on appropriate events.
 * 
 * @author Ingo Hofmann
 */
class DefaultSimulationObserver implements ISimulationObserver {

	/**
	 * @see ISimulationObserver::onGoal()
	 */
	public function onGoal(SimulationMatch $match, SimulationPlayer $scorer, SimulationPlayer $goaly) {
		if ((string) ($match->tickerGoalFlavor ?? '') === 'own_goal'
				&& $match->tickerOwnGoalPlayer instanceof SimulationPlayer) {
			$ownGoalPlayer = $match->tickerOwnGoalPlayer;
			$scorer->team->setGoals($scorer->team->getGoals() + 1);
			$scorer->team->momentum = max(-5, min(5, (int) $scorer->team->momentum + 2));
			$goaly->team->momentum = max(-5, min(5, (int) $goaly->team->momentum - 2));
			$scorer->setShoots($scorer->getShoots() + 1);
			$scorer->setBallContacts($scorer->getBallContacts() + 1);
			$ownGoalPlayer->downgradeMark(0.65);
			$ownGoalPlayer->setErrorsLeadingToGoals($ownGoalPlayer->getErrorsLeadingToGoals() + 1);
			$goaly->downgradeMark(MARK_DOWNGRADE_GOAL_GOALY * 0.55);
			$goaly->setBallContacts($goaly->getBallContacts() + 1);
			if (!empty($match->tickerShotInsideBox)) {
				$goaly->setGoalsConcededInsideBox($goaly->getGoalsConcededInsideBox() + 1);
			} else {
				$goaly->setGoalsConcededOutsideBox($goaly->getGoalsConcededOutsideBox() + 1);
			}
			$match->tickerLateDeciderGoal = $this->isLikelyLateDecider($match);
			$match->tickerLateDeciderMinute = $match->tickerLateDeciderGoal ? (int) $match->minute : 0;
			$match->tickerLastDefErrorPlayerId = 0;
			$match->tickerLastDefErrorTeamId = 0;
			$match->tickerLastDefErrorMinute = 0;
			$match->tickerLastDefErrorPlayer = null;
			$this->enforceGoalkeeperMarkBounds($goaly);
			$this->enforceOutfieldMarkBounds($scorer);
			$this->enforceOutfieldMarkBounds($ownGoalPlayer);
			return;
		}
		$cornerWithoutAssist = !empty($match->tickerCornerGoal) && empty($match->tickerCornerAssistGoal);
		$previousPlayer = $match->getPreviousPlayerWithBall();
		$keeperAssistAllowed = !($previousPlayer instanceof SimulationPlayer)
			|| ((string) $previousPlayer->position !== (string) PLAYER_POSITION_GOALY
				&& (string) $previousPlayer->mainPosition !== 'T')
			|| (string) ($match->tickerAssistType ?? '') === 'goalkeeper_long_ball';
		$assistPlayer = (!$cornerWithoutAssist && $keeperAssistAllowed
			&& $previousPlayer instanceof SimulationPlayer
			&& $previousPlayer->team->id == $scorer->team->id)
			? $previousPlayer : null;
		if (!empty($match->tickerCornerGoal)
				&& $match->tickerCornerTaker instanceof SimulationPlayer
				&& (int) $match->tickerCornerTaker->team->id === (int) $scorer->team->id
				&& (int) $match->tickerCornerTaker->id !== (int) $scorer->id) {
			$assistPlayer = $match->tickerCornerTaker;
		}
		
		$scorer->improveMark(MARK_IMPROVE_GOAL_SCORER);
		$goaly->downgradeMark(MARK_DOWNGRADE_GOAL_GOALY);
		
		// pass player
		if ($assistPlayer instanceof SimulationPlayer) {
			$assistPlayer->improveMark(MARK_IMPROVE_GOAL_PASSPLAYER);
			$assistPlayer->setAssists($assistPlayer->getAssists() + 1);
		}
		
		// update result
		$scorer->team->setGoals($scorer->team->getGoals() + 1);
		$scorer->setGoals($scorer->getGoals() + 1);
		$scorer->team->momentum = max(-5, min(5, (int) $scorer->team->momentum + 2));
		$goaly->team->momentum = max(-5, min(5, (int) $goaly->team->momentum - 2));
		
		$scorer->setShoots($scorer->getShoots() + 1);
		$scorer->setShotsOnTarget($scorer->getShotsOnTarget() + 1);
		if (!empty($match->tickerShotInsideBox)) {
			$scorer->setGoalsInsideBox($scorer->getGoalsInsideBox() + 1);
			$goaly->setGoalsConcededInsideBox($goaly->getGoalsConcededInsideBox() + 1);
		} else {
			$scorer->setGoalsOutsideBox($scorer->getGoalsOutsideBox() + 1);
			$goaly->setGoalsConcededOutsideBox($goaly->getGoalsConcededOutsideBox() + 1);
		}
		$scorer->setBallContacts($scorer->getBallContacts() + 1);
		$goaly->setBallContacts($goaly->getBallContacts() + 1);
		if (!empty($match->tickerLastDefErrorPlayerId)
				&& !empty($match->tickerLastDefErrorTeamId)
				&& (int) $match->tickerLastDefErrorTeamId === (int) $goaly->team->id
				&& ((int) $match->minute - (int) $match->tickerLastDefErrorMinute) <= 2) {
			if (!empty($match->tickerLastDefErrorPlayer) && $match->tickerLastDefErrorPlayer instanceof SimulationPlayer) {
				$defErr = $match->tickerLastDefErrorPlayer;
				$defErr->setErrorsLeadingToGoals($defErr->getErrorsLeadingToGoals() + 1);
				$defErr->downgradeMark(0.55);
			}
		}
		if (in_array((string) ($match->tickerGoalFlavor ?? ''), array('keeper_error', 'keeper_positioning'), true)) {
			$goaly->setErrorsLeadingToGoals($goaly->getErrorsLeadingToGoals() + 1);
		}
		$match->tickerLastDefErrorPlayerId = 0;
		$match->tickerLastDefErrorTeamId = 0;
		$match->tickerLastDefErrorMinute = 0;
		$match->tickerLastDefErrorPlayer = null;
		$match->tickerLateDeciderGoal = $this->isLikelyLateDecider($match);
		$match->tickerLateDeciderMinute = $match->tickerLateDeciderGoal ? (int) $match->minute : 0;
		$this->enforceGoalkeeperMarkBounds($goaly);
		$this->enforceOutfieldMarkBounds($scorer);
		if ($assistPlayer instanceof SimulationPlayer) {
			$this->enforceOutfieldMarkBounds($assistPlayer);
		}
	}
	
	/**
	 * @see ISimulationObserver::onShootFailure()
	 */
	public function onShootFailure(SimulationMatch $match, SimulationPlayer $scorer, SimulationPlayer $goaly) {
		
		// downgrade striker, if he isno hero yet (= scored at least two goals)
		if ($scorer->getGoals() < 3) {
			$scorer->downgradeMark(MARK_DOWNGRADE_SHOOTFAILURE);
		}
		
		$isBlocked = (!empty($match->tickerPreShotDuel) && empty($match->tickerPreShotDuelWon))
			|| (string) ($match->tickerShotOutcome ?? '') === 'blocked';
		$isOnTarget = !empty($match->tickerShotOnTarget);

		// Only improve goalkeeper mark if the goalkeeper actually made a save, not on shots blocked by defenders
		if (!$isBlocked && $isOnTarget) {
			$goaly->improveMark(MARK_IMPROVE_SHOOTFAILURE_GOALY);
		}
		// consider goals against goaly (goals scored by opponent scorer team), in order to prevent goalies in team of the day when losing high
		if ($scorer->team->getGoals() > 3) {
			$goaly->setMark(max(2.0, $goaly->getMark()));
		}
		
		$scorer->setShoots($scorer->getShoots() + 1);
		$scorer->setBallContacts($scorer->getBallContacts() + 1);
		$scorer->setBallLosses($scorer->getBallLosses() + 1);
		// Zusätzlicher Ballverlust bei "unsauberem" Abschluss:
		// Offensivspieler verlieren hier häufiger den zweiten Ball.
		$extraLossChance = 14;
		if ($scorer->position == PLAYER_POSITION_STRIKER) {
			$extraLossChance = 52;
		} elseif ($scorer->position == PLAYER_POSITION_MIDFIELD) {
			$extraLossChance = 36;
		}
		if (empty($match->tickerShotOnTarget)) {
			$extraLossChance += 10;
		}
		if (SimulationHelper::getMagicNumber(1, 100) <= min(85, $extraLossChance)) {
			$scorer->setBallLosses($scorer->getBallLosses() + 1);
		}
		// Goalkeeper only gets a ball contact if he was actually involved (save/catch), not on shots blocked by outfield defenders
		if (!$isBlocked && ($isOnTarget || (string) ($match->tickerShotOutcome ?? '') === 'saved')) {
			$goaly->setBallContacts($goaly->getBallContacts() + 1);
		}
		if (!empty($match->tickerShotOnTarget)) {
			$scorer->setShotsOnTarget($scorer->getShotsOnTarget() + 1);
		}
		$physicalOutcome = (string) ($match->tickerShotOutcome ?? '');
		if (!empty($match->tickerShotOnTarget)
				&& ($physicalOutcome === '' || $physicalOutcome === 'saved'
					|| $physicalOutcome === 'goal_line_technology_no_goal')) {
			$goaly->setSaves($goaly->getSaves() + 1);
			if (!empty($match->tickerShotInsideBox)) {
				$goaly->setSavesInsideBox($goaly->getSavesInsideBox() + 1);
			} else {
				$goaly->setSavesOutsideBox($goaly->getSavesOutsideBox() + 1);
			}
			// Heuristik: klare Fangchance bei "sauberem" Schuss, sonst Parade.
			$catchRoll = 40;
			if (!empty($match->tickerShotInsideBox)) {
				$catchRoll -= 8;
			}
			$catchRoll = max(10, min(85, $catchRoll));
			if (SimulationHelper::getMagicNumber(1, 100) <= $catchRoll) {
				$goaly->setGoalkeeperCatches($goaly->getGoalkeeperCatches() + 1);
			} else {
				$goaly->setGoalkeeperParries($goaly->getGoalkeeperParries() + 1);
			}
		}
		if (!empty($match->tickerBigChance)) {
			$scorer->setBigChancesMissed($scorer->getBigChancesMissed() + 1);
		}
		$scorer->team->momentum = max(-5, min(5, (int) $scorer->team->momentum - 1));
		$goaly->team->momentum = max(-5, min(5, (int) $goaly->team->momentum + 1));
		$this->enforceGoalkeeperMarkBounds($goaly);
		$this->enforceOutfieldMarkBounds($scorer);
	}
	
	/**
	 * @see ISimulationObserver::onAfterTackle()
	 */
	public function onAfterTackle(SimulationMatch $match, SimulationPlayer $winner, SimulationPlayer $looser) {
		
		$baseDowngrade = MARK_DOWNGRADE_TACKLE_LOOSER;
		if ($looser->position == PLAYER_POSITION_STRIKER) {
			$baseDowngrade = 0.18;
		} elseif ($looser->position == PLAYER_POSITION_MIDFIELD) {
			$baseDowngrade = 0.28;
		} elseif ($looser->position == PLAYER_POSITION_DEFENCE) {
			$baseDowngrade = 0.42;
		}
		if ($looser->position == PLAYER_POSITION_STRIKER) {
			$baseDowngrade = 0.14;
		}

		// show mercy for productive attackers:
		// multiple goals should not be neutralized by many duel events.
		$goals = (int) $looser->getGoals();
		$assists = (int) $looser->getAssists();
		if ($goals >= 2) {
			$looser->downgradeMark($baseDowngrade * 0.35);
		} elseif ($goals >= 1 || $assists >= 2) {
			$looser->downgradeMark($baseDowngrade * 0.55);
		} elseif ($goals > 0 && $goals < 3 && $assists > 0 && $assists < 3) {
			$looser->downgradeMark($baseDowngrade * 0.5);
		} elseif ($goals < 3 && $assists < 3) {
			$looser->downgradeMark($baseDowngrade);
		}
		
		$winner->improveMark(MARK_IMPROVE_TACKLE_WINNER);
		
		$winner->setWonTackles($winner->getWonTackles() + 1);
		$looser->setLostTackles($looser->getLostTackles() + 1);
		$recoveryChance = 62;
		if ($winner->position == PLAYER_POSITION_DEFENCE) {
			$recoveryChance = 78;
		} elseif ($winner->position == PLAYER_POSITION_MIDFIELD) {
			$recoveryChance = 68;
		}
		if (SimulationHelper::getMagicNumber(1, 100) <= $recoveryChance) {
			$winner->setRecoveries($winner->getRecoveries() + 1);
		}
		$looser->setBallLosses($looser->getBallLosses() + 1);
		if (($looser->position == PLAYER_POSITION_STRIKER || $looser->position == PLAYER_POSITION_MIDFIELD)
			&& SimulationHelper::getMagicNumber(1, 100) <= 34) {
			$looser->setBallLosses($looser->getBallLosses() + 1);
		}
		$winner->setDribblesWon($winner->getDribblesWon() + 1);
		$winner->setBallContacts($winner->getBallContacts() + 1);
		$looser->setBallContacts($looser->getBallContacts() + 1);
		$sprintChance = 20;
		if ($winner->position == PLAYER_POSITION_STRIKER || $winner->position == PLAYER_POSITION_MIDFIELD) {
			$sprintChance = 55;
		} elseif ($winner->position == PLAYER_POSITION_DEFENCE) {
			$sprintChance = 32;
		}
		if (SimulationHelper::getMagicNumber(1, 100) <= $sprintChance) {
			$winner->setSprintDuelsWon($winner->getSprintDuelsWon() + 1);
		}
		if ($winner->team->id !== $looser->team->id) {
			$incInterception = FALSE;
			if ($winner->position == PLAYER_POSITION_DEFENCE) {
				$incInterception = (SimulationHelper::getMagicNumber(1, 100) <= 88);
			} elseif ($winner->position == PLAYER_POSITION_MIDFIELD) {
				$incInterception = (SimulationHelper::getMagicNumber(1, 100) <= 62);
			} else {
				// Strikers can still intercept in pressing moments, but should stay rare.
				$incInterception = (SimulationHelper::getMagicNumber(1, 100) <= 14);
			}
			if ($incInterception) {
				$winner->setInterceptions($winner->getInterceptions() + 1);
			}
			$finalThirdChance = 0;
			$pressBonus = 0;
			$pressSum = (int) $winner->team->pressMid + (int) $winner->team->pressAtt;
			if ($pressSum >= 3) {
				$pressBonus = 4;
			}
			if ($pressSum >= 4) {
				$pressBonus = 8;
			}
			if ($winner->position == PLAYER_POSITION_STRIKER) {
				$finalThirdChance = 34 + $pressBonus;
			} elseif ($winner->position == PLAYER_POSITION_MIDFIELD) {
				$finalThirdChance = 34 + $pressBonus;
			} elseif ($winner->position == PLAYER_POSITION_DEFENCE) {
				$finalThirdChance = 9 + (int) floor($pressBonus / 2);
			}
			if ($finalThirdChance > 0 && SimulationHelper::getMagicNumber(1, 100) <= $finalThirdChance) {
				$winner->setBallWinsFinalThird($winner->getBallWinsFinalThird() + 1);
			}
		}
		$this->enforceOutfieldMarkBounds($winner);
		$this->enforceOutfieldMarkBounds($looser);
	}
	
	/**
	 * @see ISimulationObserver::onBallPassSuccess()
	 */
	public function onBallPassSuccess(SimulationMatch $match, SimulationPlayer $player) {
		$player->improveMark(MARK_IMPROVE_BALLPASS_SUCCESS);
		
		$player->setPassesSuccessed($player->getPassesSuccessed() + 1);
		$player->setBallContacts($player->getBallContacts() + 1);
		$receiver = $match->getPlayerWithBall();
		if ($receiver !== null) {
			$receiver->setBallContacts($receiver->getBallContacts() + 1);
		}
	}
	
	/**
	 * @see ISimulationObserver::onBallPassFailure()
	 */
	public function onBallPassFailure(SimulationMatch $match, SimulationPlayer $player) {
		
		// show mercy when player already hit at least twice or assisted twice or both scored and assisted
		$goals = (int) $player->getGoals();
		$assists = (int) $player->getAssists();
		if ($goals >= 2) {
			$player->downgradeMark(MARK_DOWNGRADE_BALLPASS_FAILURE * 0.35);
		} elseif ($goals >= 1 || $assists >= 2) {
			$player->downgradeMark(MARK_DOWNGRADE_BALLPASS_FAILURE * 0.6);
		} elseif ($goals < 2 && $assists < 2 && ($goals == 0 || $assists == 0)) {
			$player->downgradeMark(MARK_DOWNGRADE_BALLPASS_FAILURE);
		}
		
		$player->setPassesFailed($player->getPassesFailed() + 1);
		$player->setBallLosses($player->getBallLosses() + 1);
		$extraLossChance = 10;
		if ($player->position == PLAYER_POSITION_STRIKER) {
			$extraLossChance = 50;
		} elseif ($player->position == PLAYER_POSITION_MIDFIELD) {
			$extraLossChance = 42;
		} elseif ($player->position == PLAYER_POSITION_DEFENCE) {
			$extraLossChance = 18;
		}
		if ($player->getPassesFailed() > $player->getPassesSuccessed()) {
			$extraLossChance += 10;
		}
		if (SimulationHelper::getMagicNumber(1, 100) <= min(95, $extraLossChance)) {
			$player->setBallLosses($player->getBallLosses() + 1);
		}
		if ($player->position == PLAYER_POSITION_DEFENCE) {
			$player->setErrorsLeadingToShots($player->getErrorsLeadingToShots() + 1);
			$player->downgradeMark(0.12);
			// Defensiv-Fehlpass wird etwas seltener als direkte Tor-Fehlerkette markiert
			// (verhindert Übergewicht bei AV/IV in Fehler->Tor/90).
			if (SimulationHelper::getMagicNumber(1, 100) <= 25) {
				$match->tickerLastDefErrorPlayerId = (int) $player->id;
				$match->tickerLastDefErrorTeamId = (int) $player->team->id;
				$match->tickerLastDefErrorMinute = (int) $match->minute;
				$match->tickerLastDefErrorPlayer = $player;
			}
		}
		$player->setBallContacts($player->getBallContacts() + 1);
		$winner = $match->getPlayerWithBall();
		if ($winner !== null && $winner->team->id != $player->team->id) {
			$winner->setBallContacts($winner->getBallContacts() + 1);
			$recoveryChance = 74;
			if ($winner->position == PLAYER_POSITION_DEFENCE) {
				$recoveryChance = 82;
			} elseif ($winner->position == PLAYER_POSITION_STRIKER) {
				$recoveryChance = 48;
			}
			if (SimulationHelper::getMagicNumber(1, 100) <= $recoveryChance) {
				$winner->setRecoveries($winner->getRecoveries() + 1);
			}
			$incInterception = 0;
			// Abfangen bei Ballverlust:
			// - Basis immer +1
			// - Extra (+1) hängt nicht nur von der Spielerposition ab,
			//   sondern auch von Pressing/Momentum-Differenz der Teams (weniger "gespiegelte" Werte).
			$opponentTeam = ($match->homeTeam->id === $winner->team->id) ? $match->guestTeam : $match->homeTeam;
			$winnerPress = (int) $winner->team->pressMid + (int) $winner->team->pressAtt;
			$opponentPress = (int) $opponentTeam->pressMid + (int) $opponentTeam->pressAtt;
			$pressDiff = max(-3, min(3, $winnerPress - $opponentPress));
			$momentumDiff = (int) $winner->team->momentum - (int) $opponentTeam->momentum;
			$momentumDiff = max(-5, min(5, $momentumDiff));

			if ($winner->position == PLAYER_POSITION_DEFENCE) {
				$cutout = 32;
				if ($winnerPress >= 3) {
					$cutout += 10;
				}
				$cutout += ($pressDiff * 6) + ($momentumDiff * 2);
				$cutout = max(5, min(90, (int) $cutout));
				if (SimulationHelper::getMagicNumber(1, 100) <= $cutout) {
					$incInterception++;
				}
			} elseif ($winner->position == PLAYER_POSITION_MIDFIELD) {
				$cutout = 18 + ($pressDiff * 4) + $momentumDiff;
				$cutout = max(3, min(80, (int) $cutout));
				if (SimulationHelper::getMagicNumber(1, 100) <= $cutout) {
					$incInterception++;
				}
			}
			if ($incInterception > 0) {
				$winner->setInterceptions($winner->getInterceptions() + $incInterception);
			}
			$finalThirdChance = 0;
			$pressBonus = 0;
			$pressSum = (int) $winner->team->pressMid + (int) $winner->team->pressAtt;
			if ($pressSum >= 3) {
				$pressBonus = 5;
			}
			if ($pressSum >= 4) {
				$pressBonus = 9;
			}
			if ($winner->position == PLAYER_POSITION_STRIKER) {
				$finalThirdChance = 48 + $pressBonus;
			} elseif ($winner->position == PLAYER_POSITION_MIDFIELD) {
				$finalThirdChance = 38 + $pressBonus;
			} elseif ($winner->position == PLAYER_POSITION_DEFENCE) {
				$finalThirdChance = 11 + (int) floor($pressBonus / 2);
			}
			if ($finalThirdChance > 0 && SimulationHelper::getMagicNumber(1, 100) <= $finalThirdChance) {
				$winner->setBallWinsFinalThird($winner->getBallWinsFinalThird() + 1);
			}
		}
		$this->enforceOutfieldMarkBounds($player);
		if ($winner !== null) {
			$this->enforceOutfieldMarkBounds($winner);
		}
	}
	
	/**
	 * @see ISimulationObserver::onInjury()
	 */
	public function onInjury(SimulationMatch $match, SimulationPlayer $player, $numberOfMatches) {
		$player->injured = $numberOfMatches;
		$player->injuryMechanism = (string) ($match->tickerTreatmentMechanism ?? '');
		$player->injuryBodyZone = (string) ($match->tickerTreatmentBodyZone ?? '');
		$player->injuryContactType = (string) ($match->tickerTreatmentContactType ?? '');
		$player->injuryImpactSeverity = (int) ($match->tickerTreatmentImpactSeverity ?? 0);
		$player->injuryTreatmentCause = (string) ($match->tickerTreatmentCause ?? '');
		
		// try to substitute in next minute
		$substituted = SimulationHelper::createUnplannedSubstitutionForPlayer($match->minute + 1, $player);
			
		// not possible, hence just remove player
		if (!$substituted) {
			$player->team->removePlayer($player);
		}
		
	}
	
	/**
	 * @see ISimulationObserver::onYellowCard()
	 */
	public function onYellowCard(SimulationMatch $match, SimulationPlayer $player) {
		$player->yellowCards = $player->yellowCards + 1;
		$player->setFoulsCommitted($player->getFoulsCommitted() + 1);
		$fouled = $match->getPlayerWithBall();
		if ($fouled !== null && $fouled->team->id != $player->team->id) {
			$fouled->setFoulsSuffered($fouled->getFoulsSuffered() + 1);
		}
		if (class_exists('StandardMatchEventService')) {
			StandardMatchEventService::recordSpecialEvent(
				$match,
				$player->yellowCards >= 2 ? 'second_yellow_card' : 'yellow_card',
				$player->team,
				array('actor' => $player, 'fouled' => $fouled, 'opponent' => $fouled),
				$player->yellowCards >= 2 ? 'second_yellow' : 'yellow',
				array('is_key_event' => true, 'foul' => true, 'card_flavor' => (string) ($match->tickerCardFlavor ?? '')),
				false,
				true
			);
		}
		
		if ($player->yellowCards == 2) {
			$player->downgradeMark(MARK_DOWNGRADE_TACKLE_LOOSER);
			$player->team->removePlayer($player);
		}
		$this->enforceOutfieldMarkBounds($player);
		
	}
	
	/**
	 * @see ISimulationObserver::onRedCard()
	 */
	public function onRedCard(SimulationMatch $match, SimulationPlayer $player, $matchesBlocked) {
		$player->redCard = 1;
		$player->setFoulsCommitted($player->getFoulsCommitted() + 1);
		$fouled = $match->getPlayerWithBall();
		if ($fouled !== null && $fouled->team->id != $player->team->id) {
			$fouled->setFoulsSuffered($fouled->getFoulsSuffered() + 1);
		}
		
		$player->blocked = $matchesBlocked;
		
		$player->team->removePlayer($player);
		$this->enforceOutfieldMarkBounds($player);
		if (class_exists('StandardMatchEventService')) {
			StandardMatchEventService::recordSpecialEvent(
				$match,
				'red_card',
				$player->team,
				array('actor' => $player, 'fouled' => $fouled, 'opponent' => $fouled),
				'red',
				array('is_key_event' => true, 'foul' => true, 'matches_blocked' => (int) $matchesBlocked,
					'card_flavor' => (string) ($match->tickerCardFlavor ?? '')),
				false,
				true
			);
		}
	}
	
	/**
	 * @see ISimulationObserver::onPenaltyShoot()
	 */
	public function onPenaltyShoot(SimulationMatch $match, SimulationPlayer $player, SimulationPlayer $goaly, $successful) {
		// A shootout decides the winner, but it must never alter the official
		// match score, player goals/assists, grades or goalkeeper statistics.
		if (!empty($match->isPenaltyShootout)) {
			return;
		}
        if ($match->laboratoryEventObserver) {
            ($match->laboratoryEventObserver)(['event_type'=>'penalty','outcome'=>$successful?'goal':'missed',
                'zone'=>'Strafraum','flags'=>['finish_type'=>'penalty']]);
        }
		$player->setShoots($player->getShoots() + 1);
		$player->setBallContacts($player->getBallContacts() + 1);
		$goaly->setBallContacts($goaly->getBallContacts() + 1);
		// adapt grades
		if ($successful) {
			$player->improveMark(MARK_IMPROVE_GOAL_SCORER);
			// do not decrease goaly's grade since it is probably not his fault, poor guy..
		
			// update goals
			$player->team->setGoals($player->team->getGoals() + 1);
			$player->setGoals($player->getGoals() + 1);
			$player->setShotsOnTarget($player->getShotsOnTarget() + 1);
			$player->setGoalsInsideBox($player->getGoalsInsideBox() + 1);
			$goaly->setGoalsConcededInsideBox($goaly->getGoalsConcededInsideBox() + 1);
		} else {
			$player->downgradeMark(MARK_DOWNGRADE_SHOOTFAILURE);
			if ((string) ($match->tickerPenaltyFlavor ?? '') === 'tw_haelt') {
				$goaly->improveMark(MARK_IMPROVE_SHOOTFAILURE_GOALY);
				$player->setShotsOnTarget($player->getShotsOnTarget() + 1);
				$goaly->setSaves($goaly->getSaves() + 1);
				$goaly->setSavesInsideBox($goaly->getSavesInsideBox() + 1);
			}
		}
		$this->enforceGoalkeeperMarkBounds($goaly);
		$this->enforceOutfieldMarkBounds($player);
		
	}
	
	/**
	 * (non-PHPdoc)
	 * @see ISimulationObserver::onCorner()
	 */
	public function onCorner(SimulationMatch $match, SimulationPlayer $concededByPlayer, SimulationPlayer $targetPlayer) {
		// Ausführende Mannschaft erhält eine Ecke (Ticker nutzt ersten Parameter als Angriffsspieler)
		if (isset($concededByPlayer->team)) {
			$concededByPlayer->team->cornersWon++;
		}

		// simply improve mark for successful pass
		$match->setPlayerWithBall($concededByPlayer);
		$concededByPlayer->improveMark(MARK_IMPROVE_BALLPASS_SUCCESS);
		$concededByPlayer->setPassesSuccessed($concededByPlayer->getPassesSuccessed() + 1);
	}
	
	/**
	 * (non-PHPdoc)
	 * @see ISimulationObserver::onFreeKick()
	 */
	public function onFreeKick(SimulationMatch $match, SimulationPlayer $player, SimulationPlayer $goaly, $successful) {
		if (isset($player->team)) {
			$player->team->freeKicksAwarded++;
		}
		$freeKickFlavor = (string) ($match->tickerFreeKickFlavor ?? '');
		if (strpos($freeKickFlavor, 'delivery_') === 0) {
			// Die Hereingabe wurde verteidigt, bevor ein Abschluss entstand.
			// Deshalb weder Schuss noch Fehlschuss beim Zielspieler verbuchen.
			if ($freeKickFlavor === 'delivery_caught') {
				$goaly->setGoalkeeperCatches($goaly->getGoalkeeperCatches() + 1);
			} elseif ($freeKickFlavor === 'delivery_punched') {
				$goaly->setGoalkeeperParries($goaly->getGoalkeeperParries() + 1);
			}
			$this->enforceGoalkeeperMarkBounds($goaly);
			return;
		}

		$scorer = $player;
		$isAssistFkGoal = (!empty($match->tickerFreeKickAssistGoal) && !empty($match->tickerFreeKickAssistScorer)
			&& $match->tickerFreeKickAssistScorer instanceof SimulationPlayer);
        if ($successful && $match->laboratoryEventObserver) {
            ($match->laboratoryEventObserver)(['event_type'=>'free_kick','outcome'=>'goal',
                'zone'=>'Freistoß','flags'=>['finish_type'=>$isAssistFkGoal?'indirect_free_kick':'direct_free_kick']]);
        }
		if ($isAssistFkGoal) {
			$scorer = $match->tickerFreeKickAssistScorer;
		}
		$scorer->setShoots($scorer->getShoots() + 1);
		
		// adapt grades
		if ($successful) {
			$scorer->improveMark(MARK_IMPROVE_GOAL_SCORER);
			// do not decrease goaly's grade since it is probably not his fault, poor guy..
			if ($isAssistFkGoal && (int) $player->id !== (int) $scorer->id) {
				$player->improveMark(MARK_IMPROVE_GOAL_PASSPLAYER);
				$player->setAssists($player->getAssists() + 1);
				if (class_exists('MatchSimulationTraceService')) {
					MatchSimulationTraceService::record(
						$match,
						'standards',
						'indirect_free_kick_assist',
						'triggered',
						'Tor_mit_vorlage_Indirekter_FK',
						'Tor_mit_vorlage_Indirekter_FK',
						'Der Freistoßausführende erhält die Vorlage, der Zielspieler das Tor.',
						array(
							'assist_player_id' => (int) $player->id,
							'assist_player' => (string) $player->name,
							'scorer_player_id' => (int) $scorer->id,
							'scorer_player' => (string) $scorer->name,
						)
					);
				}
			}

			// update goals
			$scorer->team->setGoals($scorer->team->getGoals() + 1);
			$scorer->setGoals($scorer->getGoals() + 1);
			$scorer->setShotsOnTarget($scorer->getShotsOnTarget() + 1);
			$scorer->setGoalsOutsideBox($scorer->getGoalsOutsideBox() + 1);
			$goaly->setGoalsConcededOutsideBox($goaly->getGoalsConcededOutsideBox() + 1);
		} else {
			$scorer->downgradeMark(MARK_DOWNGRADE_SHOOTFAILURE);
			if ((string) ($match->tickerFreeKickFlavor ?? '') === 'saved') {
				$goaly->improveMark(MARK_IMPROVE_SHOOTFAILURE_GOALY);
				$scorer->setShotsOnTarget($scorer->getShotsOnTarget() + 1);
				$goaly->setSaves($goaly->getSaves() + 1);
				$goaly->setSavesOutsideBox($goaly->getSavesOutsideBox() + 1);
			}
		}
		$this->enforceGoalkeeperMarkBounds($goaly);
		$this->enforceOutfieldMarkBounds($scorer);
		if ($isAssistFkGoal && (int) $player->id !== (int) $scorer->id) {
			$this->enforceOutfieldMarkBounds($player);
		}
	
	}

	private function enforceOutfieldMarkBounds(SimulationPlayer $player) {
		if ($player->position == PLAYER_POSITION_GOALY || $player->mainPosition === 'T') {
			return;
		}

		$goals = (int) $player->getGoals();
		$assists = (int) $player->getAssists();
		$shotsOnTarget = (int) $player->getShotsOnTarget();
		$ballLosses = (int) $player->getBallLosses();
		$wonTackles = (int) $player->getWonTackles();
		$errorsToShots = (int) $player->getErrorsLeadingToShots();
		$errorsToGoals = (int) $player->getErrorsLeadingToGoals();
		$hasRed = ((int) $player->redCard > 0);

		$maxBadMark = 6.0;
		// Productive attackers should not end up with very poor marks
		// unless there are severe negatives (red card / hard error chain).
		if ($goals >= 2) {
			$maxBadMark = min($maxBadMark, 3.9);
		} elseif ($goals >= 1 && $assists >= 1) {
			$maxBadMark = min($maxBadMark, 4.4);
		} elseif ($assists >= 2) {
			$maxBadMark = min($maxBadMark, 4.6);
		}
		if ($goals >= 1 && $shotsOnTarget >= 3) {
			$maxBadMark = min($maxBadMark, 4.5);
		}

		// Defensive accountability: real mistakes reduce mercy.
		$errorPenalty = 0.0;
		$errorPenalty += min(0.5, $errorsToShots * 0.08);
		$errorPenalty += min(0.9, $errorsToGoals * 0.45);
		if ($hasRed) {
			$errorPenalty += 0.6;
		}
		if ($player->position == PLAYER_POSITION_DEFENCE) {
			$errorPenalty += min(0.4, max(0, $ballLosses - 8) * 0.05);
		}
		$maxBadMark = min(6.0, $maxBadMark + $errorPenalty);

		// On the other side: prevent unrealistically perfect marks for weak output.
		$minGoodMark = 1.0;
		if ($goals == 0 && $assists == 0 && $shotsOnTarget == 0) {
			$minGoodMark = max($minGoodMark, 2.6);
		}
		if ($ballLosses >= 10) {
			$minGoodMark = max($minGoodMark, 3.1);
		}
		if ($errorsToGoals >= 1) {
			$minGoodMark = max($minGoodMark, 3.8);
		}
		if ($player->position == PLAYER_POSITION_DEFENCE && $wonTackles <= 2 && $errorsToShots >= 2) {
			$minGoodMark = max($minGoodMark, 4.0);
		}

		$mark = (float) $player->getMark();
		$mark = max($minGoodMark, min($maxBadMark, $mark));
		$player->setMark($mark);
	}

	private function isLikelyLateDecider(SimulationMatch $match) {
		if ((int) $match->minute < 88) {
			return FALSE;
		}
		$minute = (int) $match->minute;
		$regularEnd = max(90, (int) $match->regularTimeEndMinute);
		$extraEnd = max(120, (int) $match->extraTimeEndMinute);
		$isLateRegular = ($minute >= 88 && $minute <= $regularEnd);
		$isLateExtraTime = ($minute >= 118 && $minute <= $extraEnd);
		if (!$isLateRegular && !$isLateExtraTime) {
			return FALSE;
		}
		$goalDiff = abs((int) $match->homeTeam->getGoals() - (int) $match->guestTeam->getGoals());
		if ($goalDiff !== 1) {
			return FALSE;
		}
		$round = strtolower(trim((string) $match->cupRoundName));
		$isKnockout = ((string) $match->type === 'Pokalspiel'
			|| strpos($round, 'finale') !== FALSE
			|| strpos($round, 'halbfinale') !== FALSE
			|| strpos($round, 'viertelfinale') !== FALSE
			|| strpos($round, 'achtelfinale') !== FALSE
			|| strpos($round, 'releg') !== FALSE
			|| strpos($round, 'abstieg') !== FALSE
			|| strpos($round, 'aufstieg') !== FALSE);
		$isLeagueHotPhase = ((string) $match->type === 'Ligaspiel' && (int) $match->matchday >= 30);
		$hasLiveTableStakes = !empty($match->stakesTitleRace) || !empty($match->stakesPromotionRace) || !empty($match->stakesRelegationRace);
		return ($isKnockout || $isLeagueHotPhase || $hasLiveTableStakes);
	}

	private function enforceGoalkeeperMarkBounds(SimulationPlayer $goaly) {
		if ($goaly->position != PLAYER_POSITION_GOALY && $goaly->mainPosition !== 'T') {
			return;
		}
		$conceded = (int) $goaly->getGoalsConcededInsideBox() + (int) $goaly->getGoalsConcededOutsideBox();
		$saves = (int) $goaly->getSaves();

		$minMark = 2.0;
		if ($conceded === 0 && $saves >= 8) {
			$minMark = 1.4;
		} elseif ($conceded === 0 && $saves >= 5) {
			$minMark = 1.6;
		}
		if ($conceded >= 1) {
			$minMark = max($minMark, 2.6);
		}
		if ($conceded >= 2) {
			$minMark = max($minMark, 3.5);
		}
		if ($conceded >= 3) {
			$minMark = max($minMark, 4.2);
		}
		if ($conceded >= 4) {
			$minMark = max($minMark, 4.8);
		}
		if ($conceded >= 5) {
			$minMark = max($minMark, 5.2);
		}
		if ($conceded >= 6) {
			$minMark = max($minMark, 5.6);
		}
		if ($conceded >= 7) {
			$minMark = max($minMark, 5.8);
		}

		// Ausnahme: bei sehr vielen Paraden darf die Note etwas abgefedert werden,
		// aber nie in "gute" Bereiche fallen.
		if ($conceded >= 4 && $saves >= 8) {
			$minMark = max(4.9, $minMark - 0.2);
		}
		if ($goaly->getMark() < $minMark) {
			$goaly->setMark($minMark);
		}
	}

	/**
	 * @see ISimulationObserver::onAmbientMinuteChurn()
	 */
	public function onAmbientMinuteChurn(SimulationMatch $match, $eventCode, array $ctx = array()) {
		switch ((string) $eventCode) {
			case 'silent_corner_stat':
				if (!empty($ctx['forTeam']) && $ctx['forTeam'] instanceof SimulationTeam) {
					$ctx['forTeam']->cornersWon++;
				}
				break;
			case 'silent_freekick_stat':
				if (!empty($ctx['forTeam']) && $ctx['forTeam'] instanceof SimulationTeam) {
					$ctx['forTeam']->freeKicksAwarded++;
				}
				break;
			case 'implied_pass':
				if (empty($ctx['passer']) || !($ctx['passer'] instanceof SimulationPlayer)) {
					break;
				}
				$passer = $ctx['passer'];
				$receiver = (isset($ctx['receiver']) && $ctx['receiver'] instanceof SimulationPlayer) ? $ctx['receiver'] : null;
				$success = !empty($ctx['success']);
				if ($success) {
					$passer->setPassesSuccessed($passer->getPassesSuccessed() + 1);
					$passer->setBallContacts($passer->getBallContacts() + 1);
					if ($receiver !== null) {
						$receiver->setBallContacts($receiver->getBallContacts() + 1);
					}
				} else {
					$passer->setPassesFailed($passer->getPassesFailed() + 1);
					$passer->setBallContacts($passer->getBallContacts() + 1);
					if ($receiver !== null) {
						$receiver->setBallContacts($receiver->getBallContacts() + 1);
					}
				}
				break;
			case 'turnover_error':
				// Stiller Abwehr-Fehler (Fehlpass/unsichere Klärung): Pass daneben + Abfang Gegner — passt zu Tor_Fehlpass_Abwehr-Texten.
				if (empty($ctx['defender']) || empty($ctx['thief'])
						|| !($ctx['defender'] instanceof SimulationPlayer) || !($ctx['thief'] instanceof SimulationPlayer)) {
					break;
				}
				$def = $ctx['defender'];
				$thief = $ctx['thief'];
				if ($def->team->id === $thief->team->id) {
					break;
				}
				$def->setPassesFailed($def->getPassesFailed() + 1);
				$def->setBallContacts($def->getBallContacts() + 1);
				if (SimulationHelper::getMagicNumber(1, 100) <= 62) {
					$thief->setInterceptions($thief->getInterceptions() + 1);
				}
				$thief->setBallContacts($thief->getBallContacts() + 1);
				break;
			case 'micro_duel':
				if (empty($ctx['winner']) || empty($ctx['loser'])
						|| !($ctx['winner'] instanceof SimulationPlayer) || !($ctx['loser'] instanceof SimulationPlayer)) {
					break;
				}
				$winner = $ctx['winner'];
				$loser = $ctx['loser'];
				$winner->setWonTackles($winner->getWonTackles() + 1);
				$loser->setLostTackles($loser->getLostTackles() + 1);
				$winner->setBallContacts($winner->getBallContacts() + 1);
				$loser->setBallContacts($loser->getBallContacts() + 1);
				if (!empty($ctx['interception']) && $winner->team->id !== $loser->team->id
						&& SimulationHelper::getMagicNumber(1, 100) <= 58) {
					$winner->setInterceptions($winner->getInterceptions() + 1);
				}
				break;
			case 'pressing_interception':
				if (!empty($ctx['player']) && $ctx['player'] instanceof SimulationPlayer) {
					$p = $ctx['player'];
					if (SimulationHelper::getMagicNumber(1, 100) <= 60) {
						$p->setInterceptions($p->getInterceptions() + 1);
					}
					$p->setBallContacts($p->getBallContacts() + 1);
				}
				break;
		}
	}

	public function onTacticalChange(SimulationMatch $match, SimulationTeam $team) {
		// Default implementation does nothing
	}

}
?>
