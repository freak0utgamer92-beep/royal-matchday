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
 * Common helper function for the match simulation.
 *
 * @author Ingo Hofmann
 */
class SimulationHelper {
	private static $randomMatch = null;
	public static function withMatchRandom(SimulationMatch $match, callable $simulate) {
		$previous = self::$randomMatch;
		// Der isolierte Zufallszustand je Partie ist Teil der Engine, kein
		// Zufallsschalter: sobald PHP 8.2 (Random\Engine\Mt19937) vorhanden ist,
		// läuft jede Partie mit ihrem eigenen, fortsetzbaren Zufallsstrom.
		// Taktik, Rollen und Anweisungen bleiben davon unberührt; sie sind
		// Eingaben und werden nie aus dem Zufallsstrom gezogen.
		$enabled=class_exists('Random\\Engine\\Mt19937');
		if ($enabled && !$match->physicalRandomEngine && (int)$match->minute === 0 && class_exists('Random\\Engine\\Mt19937')) {
			$seed = $match->physicalRandomSeed ?? mt_rand(0, 2147483647);
			$match->physicalRandomSeed = $seed;
			$match->physicalRandomEngine = new \Random\Engine\Mt19937($seed);
		}
		// A legacy mid-match save cannot reconstruct an unknown past MT state.
		self::$randomMatch = $match;
		try { return $simulate(); } finally { self::$randomMatch = $previous; }
	}
	/**
	 * Positionsqualität ohne Pflegeaufwand pro Spieler. Die Einstufung wird aus
	 * Haupt- und Zielrolle abgeleitet: A=2 %, B=5 %, C=8 %; nicht eingetragen
	 * wird nach Distanz mit 15–25 % bewertet.
	 */
	public static function getPositionStrengthReduction($target, $main, $second = '', $third = '') {
		$norm = function ($value) {
			$value = strtoupper(trim((string) $value));
			return ($value === 'ZDM') ? 'DM' : (($value === 'TW') ? 'T' : $value);
		};
		$target = $norm($target); $main = $norm($main); $second = $norm($second); $third = $norm($third);
		if ($target === '' || $main === '' || self::arePositionsEquivalent($target, $main)) return 0;
		$isRegistered = self::arePositionsEquivalent($target, $second) || self::arePositionsEquivalent($target, $third);
		$pair = array($main, $target); sort($pair); $key = implode(':', $pair);
		$gradeA = array('DM:ZM', 'LM:LV', 'RM:RV', 'LM:LS', 'RM:RS', 'LS:MS', 'MS:RS');
		$gradeB = array('DM:IV', 'DM:RV', 'DM:LV', 'IV:LV', 'IV:RV', 'OM:ZM', 'LM:ZM', 'RM:ZM');
		if ($isRegistered) {
			if (in_array($key, $gradeA, true)) return 2;
			if (in_array($key, $gradeB, true)) return 5;
			return 8;
		}
		$groups = array('T'=>'gk','LV'=>'def','IV'=>'def','RV'=>'def','DM'=>'mid','LM'=>'mid','ZM'=>'mid','OM'=>'mid','RM'=>'mid','LS'=>'att','MS'=>'att','RS'=>'att');
		$from = $groups[$main] ?? ''; $to = $groups[$target] ?? '';
		if ($from !== '' && $from === $to) return 15;
		if (($from === 'def' && $to === 'mid') || ($from === 'mid' && $to === 'def') || ($from === 'mid' && $to === 'att') || ($from === 'att' && $to === 'mid')) return 20;
		return 25;
	}

	/** @var int hard cap of substitutions per team per match */
	const MAX_SUBSTITUTIONS_PER_TEAM = 5;

	/**
	 * Placeholder minute when a planned sub is deferred (tactical condition not met).
	 * Must fit spiel.home_w*_minute (MySQL TINYINT, max 127) and stay above regular + extra time (≤121).
	 */
	const SUB_MINUTE_DEFERRED = 126;

	/**
	 * Picks an item from the specified set (array). The selection is picked randomly, but considering the specified probability.
	 *
	 * @param array $probabilities assoc. array with key=value to be returned if item is selected, value=probability (0-100).
	 * @return mixed Selected item picked from the specified set.
	 */
	public static function selectItemFromProbabilities($probabilities) {
		$magicNo = self::getMagicNumber();

		$oldBoundary = 0;
		foreach ($probabilities as $key => $probability) {
			$newBounday = $oldBoundary + $probability;

			if ($magicNo > $oldBoundary && $magicNo <= $newBounday) {
				return $key;
			}

			$oldBoundary = $newBounday;
		}

		// return last element, since probabilities are not 100 per cent
		return end($probabilities);
	}

	/**
	 * Generates a random number. If no parameters provided, from 1 to 100.
	 *
	 * @param number $min inclusive min boundary
	 * @param number $max inclusive max boundary
	 * @return number random number within specified range.
	 */
	public static function getMagicNumber($min = 1, $max = 100) {
		if (class_exists('EditorialExecution', false) && EditorialExecution::active())
			throw new LogicException('Editorial rendering must not consume gameplay randomness.');
		if ($min == $max) {
			return $min;
		}
		if (self::$randomMatch && self::$randomMatch->physicalRandomEngine) {
			$random = new \Random\Randomizer(self::$randomMatch->physicalRandomEngine);
			return $random->getInt($min, $max);
		}
		return mt_rand($min, $max);
	}

	/**
	 * Selects a random player from specified team of specified position. If there is no player at the specified position available, take
	 * one from the next best position.
	 *
	 * @param SimulationTeam $team target player's team
	 * @param string $position target position
	 * @param SimulationPlayer $excludePlayer exclude this player from possible selection.
	 * @return SimulationPlayer the selected player.
	 */
	public static function selectPlayer($team, $position, $excludePlayer = null) {

		$players = array();
		if (isset($team->positionsAndPlayers[$position]) && is_array($team->positionsAndPlayers[$position])) {
			if ($excludePlayer == null || $excludePlayer->position != $position) {
				foreach ($team->positionsAndPlayers[$position] as $player) {
					if ($player instanceof SimulationPlayer) {
						$players[] = $player;
					}
				}

				// filter excludePlayer
			} else {
				foreach ($team->positionsAndPlayers[$position] as $player) {
					if ($player instanceof SimulationPlayer && $player->id !== $excludePlayer->id) {
						$players[] = $player;
					}
				}
			}
		}

		$noOfPlayers = count($players);

		// no player at this position, take next best position
		if ($noOfPlayers < 1) {
			if ($position == PLAYER_POSITION_STRIKER) {
				return self::selectPlayer($team, PLAYER_POSITION_MIDFIELD, $excludePlayer);
			} else if ($position == PLAYER_POSITION_MIDFIELD) {
				return self::selectPlayer($team, PLAYER_POSITION_DEFENCE, $excludePlayer);
			} else if ($position == PLAYER_POSITION_DEFENCE) {
				return self::selectPlayer($team, PLAYER_POSITION_GOALY, $excludePlayer);
			}

			// if no goaly available, get just next available player in order to avoid infinite loop
			foreach ((array) $team->positionsAndPlayers as $pposition => $pplayers) {
				foreach ((array) $pplayers as $player) {
					if ($player instanceof SimulationPlayer
							&& ($excludePlayer === null || $player->id !== $excludePlayer->id)) {
						return $player;
					}
				}
			}
			return null;
		}

		$player = $players[SimulationHelper::getMagicNumber(0, $noOfPlayers - 1)];

		return $player;
	}

	/**
	 * Get the opponent team of specified player. E.g. if player is from home team, return the guest team.
	 *
	 * @param SimulationPlayer $player player.
	 * @param SimulationMatch $match match.
	 * @return SimulationTeam player's opponent team.
	 */
	public static function getOpponentTeam($player, $match) {
		return ($match->homeTeam->id == $player->team->id) ? $match->guestTeam : $match->homeTeam;
	}

	/**
	 * Get the opponent team of specified team. E.g. if team home team, return the guest team.
	 *
	 * @param SimulationTeam $team team.
	 * @param SimulationMatch $match match.
	 * @return SimulationTeam team's opponent team.
	 */
	public static function getOpponentTeamOfTeam($team, $match) {
		return ($match->homeTeam->id == $team->id) ? $match->guestTeam : $match->homeTeam;
	}

	/**
	 * Check if there are pending substitutions at the specified minute and execute them.
	 *
	 * @param SimulationMatch $match
	 * @param SimulationTeam $team
	 * @param array array of ISimulatorObserver instances.
	 */
	public static function checkAndExecuteSubstitutions(SimulationMatch $match, SimulationTeam $team, $observers) {
        if($match->spatialState)MatchSubstitutionPolicy::allowance($match,$team,'scheduled:'.$match->minute);
		$substitutions = $team->substitutions;
		if ($substitutions == null || !count($substitutions)) {
			return;
		}

		$preparing = array();
		foreach ($substitutions as $candidate) {
			if ((int) $candidate->minute === (int) $match->minute + 2
					&& !isset($team->removedPlayers[$candidate->playerOut->id])
					&& isset($team->playersOnBench[$candidate->playerIn->id])) {
				$preparing[] = $candidate;
			}
		}
		if (count($preparing)) {
			foreach ($observers as $observer) {
				if (method_exists($observer, 'onSubstitutionPreparation')) {
					$observer->onSubstitutionPreparation($match, $team, $preparing);
				}
			}
		}

		foreach ($substitutions as $substitution) {
			// hard cap: never execute more than allowed substitutions
			if ($match->spatialState ? MatchSubstitutionPolicy::allowance($match,$team,'scheduled:'.$match->minute)!==null : (isset($team->substitutionsExecuted) && $team->substitutionsExecuted >= self::MAX_SUBSTITUTIONS_PER_TEAM)) {
				return;
			}

			$subMinute = (int) $substitution->minute;
			if ($subMinute < 1 || $subMinute === self::SUB_MINUTE_DEFERRED) {
				continue;
			}

			// <= statt == : geplanter Wechsel wird auch ausgeführt, wenn die Sim-Minute ihn „übersprungen“ hat
			if ($subMinute <= (int) $match->minute
					&& !isset($team->removedPlayers[$substitution->playerOut->id])
					&& isset($team->playersOnBench[$substitution->playerIn->id])) {

				// check condition
				if ($substitution->condition == SUB_CONDITION_TIE && $match->homeTeam->getGoals() != $match->guestTeam->getGoals()
						|| $substitution->condition == SUB_CONDITION_LEADING && $team->getGoals() <= self::getOpponentTeamOfTeam($team, $match)->getGoals()
						|| $substitution->condition == SUB_CONDITION_DEFICIT && $team->getGoals() >= self::getOpponentTeamOfTeam($team, $match)->getGoals()) {
					// set minute to deferred marker, so that it could be replaced by an unplanned substitution.
					// do not simply remove it, because it might become out of sync with DB table entry on state saving.
					$substitution->minute = self::SUB_MINUTE_DEFERRED;
					continue;
				}

				if($substitution->playerIn->injured || isset($team->removedPlayers[$substitution->playerIn->id]))continue;
				if($match->spatialState)MatchSubstitutionPolicy::commit($match,$team,'scheduled:'.$match->minute);
				$team->removePlayer($substitution->playerOut);

				// determine main position.
				// first: is it specified at substition config?
				// second: has the player a main position? Note that youth players have main position "-"
				// third: add player to his general position, without any main position
				if (strlen((string) ($substitution->position ?? ''))) {
					$mainPosition = $substitution->position;
				} else if (strlen($substitution->playerIn->mainPosition) && $substitution->playerIn->mainPosition != "-") {
					$mainPosition = $substitution->playerIn->mainPosition;
				} else {
					$mainPosition = NULL;
				}

				// determine general position
				if ($mainPosition == NULL) {
					$position = $substitution->playerIn->position;
				} else {
					$positionMapping = self::getPositionsMapping();
					$position = $positionMapping[$mainPosition];
				}

				// strength deduction needed?
				$strength = $substitution->playerIn->strength;
				$isMainPosition = $mainPosition !== NULL
					&& self::arePositionsEquivalent($mainPosition, $substitution->playerIn->mainPosition);
				$isSecondaryPosition = $mainPosition !== NULL
					&& (self::arePositionsEquivalent($mainPosition, $substitution->playerIn->secondPosition)
						|| self::arePositionsEquivalent($mainPosition, $substitution->playerIn->thirdPosition));
				$positionReduction = self::getPositionStrengthReduction($mainPosition, $substitution->playerIn->mainPosition, $substitution->playerIn->secondPosition, $substitution->playerIn->thirdPosition);
				if ($positionReduction > 0) $strength = round($strength * (1 - $positionReduction / 100));

				// updates values
				$substitution->playerIn->position = $position;
				$substitution->playerIn->strength = $strength;
				$substitution->playerIn->mainPosition = $mainPosition;

				// add to playground
				$team->positionsAndPlayers[$substitution->playerIn->position][] = $substitution->playerIn;

				// remove from bench
				unset($team->playersOnBench[$substitution->playerIn->id]);

				if (isset($team->substitutionsExecuted)) {
					$team->substitutionsExecuted++;
				}

                if($match->spatialState)DiscretePitchState::substitution($match,$substitution);
                MatchStoppageTimeService::register($match,'substitution','sub:'.$match->minute.':'.
					$substitution->playerOut->id.':'.$substitution->playerIn->id,24);
				foreach ($observers as $observer) {
					$observer->onSubstitution($match, $substitution);
				}
			}
		}
	}

	/**
	 * Creates an unplanned substitution, e.g. in case one player got injured. Must be at least currentMinute+1, not earlier.
	 *
	 * @param int $minute match minute when the sub shall be executed.
	 * @param SimulationPlayer $playerOut player to substitute
	 * @return boolean TRUE if substitution could be created, FALSE otherwise.
	 */
	public static function createUnplannedSubstitutionForPlayer($minute, SimulationPlayer $playerOut) {
		$team = $playerOut->team;

		// no players on bench
		if (count($team->playersOnBench) < 1) {
			return FALSE;
		}

		$player = self::selectInjuryReplacementFromBench($team, $playerOut);

		// no appropriate player found
		if ($player == NULL) {
			return FALSE;
		}

		$replacementMain = self::normalizeMainPositionCode($player->mainPosition);
		$newsub = new SimulationSubstitution($minute, $player, $playerOut, null, $replacementMain);
		$newsub->source = 'injury';

		return self::addUnplannedSubstitution($minute, $newsub);
	}

	/**
	 * Verletzungsersatz: zuerst gleiche Detailposition (z. B. MS), dann sinnvolle Fallbacks (Sturm: MS → OM).
	 */
	public static function selectInjuryReplacementFromBench(SimulationTeam $team, SimulationPlayer $playerOut) {
		$excludeIn = self::_collectBenchPlayersAlreadyUsed($team);

		// Geplanter Wechsel für genau diesen Spieler hat Vorrang (Nutzer hat IN bereits gewählt)
		if (is_array($team->substitutions)) {
			foreach ($team->substitutions as $sub) {
				if (!isset($sub->playerOut, $sub->playerIn) || !($sub->playerOut instanceof SimulationPlayer) || !($sub->playerIn instanceof SimulationPlayer)) {
					continue;
				}
				if ((int) $sub->playerOut->id !== (int) $playerOut->id) {
					continue;
				}
				$plannedInId = (int) $sub->playerIn->id;
				if ($plannedInId < 1 || isset($excludeIn[$plannedInId])) {
					continue;
				}
				if (isset($team->playersOnBench[$plannedInId])) {
					return $team->playersOnBench[$plannedInId];
				}
			}
		}

		$chain = self::_buildInjuryReplacementMainPositionChain($playerOut);

		foreach ($chain as $mainCode) {
			$candidate = self::_selectStrongestBenchPlayerForMainCode($team->playersOnBench, $mainCode, $excludeIn);
			if ($candidate !== null) {
				return $candidate;
			}
		}

		// Letzter Fallback: stärkster verfügbarer Feldspieler (kein TW), gleiche grobe Linie bevorzugt
		$line = (string) $playerOut->position;
		$best = null;
		foreach ($team->playersOnBench as $benchPlayer) {
			if (isset($excludeIn[$benchPlayer->id])) {
				continue;
			}
			if ((string) $benchPlayer->position === PLAYER_POSITION_GOALY) {
				continue;
			}
			if ($line !== '' && (string) $benchPlayer->position !== $line) {
				continue;
			}
			if ($best === null || $benchPlayer->strength > $best->strength) {
				$best = $benchPlayer;
			}
		}
		if ($best !== null) {
			return $best;
		}
		foreach ($team->playersOnBench as $benchPlayer) {
			if (isset($excludeIn[$benchPlayer->id])) {
				continue;
			}
			if ((string) $benchPlayer->position === PLAYER_POSITION_GOALY) {
				continue;
			}
			if ($best === null || $benchPlayer->strength > $best->strength) {
				$best = $benchPlayer;
			}
		}
		return $best;
	}

	/**
	 * @return array<int,string>
	 */
	private static function _buildInjuryReplacementMainPositionChain(SimulationPlayer $playerOut) {
		$chain = array();
		$base = self::normalizeMainPositionCode($playerOut->mainPosition);
		if ($base !== '') {
			$chain[] = $base;
		}

		$line = (string) ($playerOut->position ?? '');
		if ($line === PLAYER_POSITION_STRIKER) {
			foreach (array('MS', 'LS', 'RS', 'OM', 'ZM', 'LM', 'RM') as $code) {
				$chain[] = $code;
			}
		} elseif ($line === PLAYER_POSITION_MIDFIELD) {
			foreach (array('OM', 'ZM', 'DM', 'LM', 'RM', 'MS', 'LS', 'RS') as $code) {
				$chain[] = $code;
			}
		} elseif ($line === PLAYER_POSITION_DEFENCE) {
			foreach (array('IV', 'LV', 'RV', 'DM', 'ZM', 'OM') as $code) {
				$chain[] = $code;
			}
		} elseif ($line === PLAYER_POSITION_GOALY) {
			$chain[] = 'T';
		}

		$out = array();
		foreach ($chain as $code) {
			$code = self::normalizeMainPositionCode($code);
			if ($code === '' || in_array($code, $out, true)) {
				continue;
			}
			$out[] = $code;
		}
		return $out;
	}

	public static function normalizeMainPositionCode($code) {
		$code = strtoupper(trim((string) $code));
		if ($code === '') {
			return '';
		}
		if (($dot = strpos($code, '.')) !== false) {
			$code = substr($code, 0, $dot);
		}
		if ($code === 'LA') {
			return 'LS';
		}
		if ($code === 'RA') {
			return 'RS';
		}
		return $code;
	}

	public static function arePositionsEquivalent($first, $second) {
		$first = self::normalizeMainPositionCode($first);
		$second = self::normalizeMainPositionCode($second);
		if ($first === '' || $second === '') {
			return false;
		}
		if ($first === $second) {
			return true;
		}
		return (in_array($first, array('LM', 'LS'), true) && in_array($second, array('LM', 'LS'), true))
			|| (in_array($first, array('RM', 'RS'), true) && in_array($second, array('RM', 'RS'), true));
	}

	private static function _playerMatchesMainPositionCode(SimulationPlayer $player, $wantedCode) {
		$wantedCode = self::normalizeMainPositionCode($wantedCode);
		if ($wantedCode === '') {
			return false;
		}
		foreach (array($player->mainPosition, $player->secondPosition, $player->thirdPosition) as $pos) {
			if (self::arePositionsEquivalent($pos, $wantedCode)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param array<int,SimulationPlayer> $bench
	 * @param array<int,bool> $excludeIn
	 */
	private static function _selectStrongestBenchPlayerForMainCode($bench, $mainCode, array $excludeIn) {
		$best = null;
		foreach ($bench as $player) {
			if (!($player instanceof SimulationPlayer)) {
				continue;
			}
			if (isset($excludeIn[$player->id])) {
				continue;
			}
			if ((string) $player->position === PLAYER_POSITION_GOALY && $mainCode !== 'T') {
				continue;
			}
			if (!self::_playerMatchesMainPositionCode($player, $mainCode)) {
				continue;
			}
			if ($best === null || $player->strength > $best->strength) {
				$best = $player;
			}
		}
		return $best;
	}

	/**
	 * @return array<int,bool>
	 */
	private static function _collectBenchPlayersAlreadyUsed(SimulationTeam $team) {
		$excludeIn = array();
		if (!is_array($team->substitutions)) {
			return $excludeIn;
		}
		foreach ($team->substitutions as $sub) {
			if (isset($sub->playerIn) && isset($sub->playerIn->id)) {
				$excludeIn[(int) $sub->playerIn->id] = true;
			}
		}
		return $excludeIn;
	}

	/**
	 * Gets availabl players of specified team for penalty shooting.
	 *
	 * @param SimulationTeam $team
	 * @return array array of all players of team, sorted by strength descending (strongest is first). Goalkeeper is appended to end.
	 */
	public static function getPlayersForPenaltyShooting(SimulationTeam $team) {
		$players = array();

		$goalkeeper = null;
		foreach($team->positionsAndPlayers as $position => $playersAtPosition) {
			if ($position == PLAYER_POSITION_GOALY && count($playersAtPosition)) {
				$goalkeeper = $playersAtPosition[0];
				continue;
			}

			$players = array_merge($players, $playersAtPosition);
		}

		// sort by strength
		usort($players, array("SimulationHelper", "sortByStrength"));

		// append goalkepper to end
		if ($goalkeeper != null) {
			$players[] = $goalkeeper;
		}

		return $players;
	}

	private static function selectPlayerFromBench(&$players, $position) {
		foreach ($players as $player) {
			if ($player->position == $position) {
				return $player;
			}
		}

		return NULL;
	}

	/**
	 * @param array $substitutions SimulationSubstitution[]
	 * @return array
	 */
	public static function filterSubstitutionsForPersistence(array $substitutions) {
		if (!count($substitutions)) {
			return $substitutions;
		}
		usort($substitutions, function ($a, $b) {
			$ma = isset($a->minute) ? (int) $a->minute : 0;
			$mb = isset($b->minute) ? (int) $b->minute : 0;
			if ($ma !== $mb) {
				return $ma - $mb;
			}
			$oa = (isset($a->playerOut) && isset($a->playerOut->id)) ? (int) $a->playerOut->id : 0;
			$ob = (isset($b->playerOut) && isset($b->playerOut->id)) ? (int) $b->playerOut->id : 0;
			return $oa - $ob;
		});
		$usedOut = array();
		$usedIn = array();
		$out = array();
		foreach ($substitutions as $sub) {
			if (!isset($sub->playerOut) || !isset($sub->playerIn)) {
				continue;
			}
			$minute = isset($sub->minute) ? (int) $sub->minute : 0;
			if ($minute === self::SUB_MINUTE_DEFERRED || $minute < 1 || $minute > 125) {
				continue;
			}
			$oid = (int) $sub->playerOut->id;
			$iid = (int) $sub->playerIn->id;
			if ($oid < 1 || $iid < 1) {
				continue;
			}
			if (isset($usedOut[$oid]) || isset($usedIn[$iid])) {
				continue;
			}
			$usedOut[$oid] = true;
			$usedIn[$iid] = true;
			$out[] = $sub;
		}
		return $out;
	}

	private static function removeFuturePlannedSubsForIncomingPlayer(SimulationTeam $team, SimulationSubstitution $substitution) {
		$inId = (int) $substitution->playerIn->id;
		$minute = (int) $substitution->minute;
		if ($inId < 1) {
			return;
		}
		$filtered = array();
		foreach ($team->substitutions as $existingSub) {
			if (!isset($existingSub->playerIn) || !isset($existingSub->playerIn->id)) {
				$filtered[] = $existingSub;
				continue;
			}
			if ((int) $existingSub->playerIn->id === $inId
					&& (int) $existingSub->minute > $minute
					&& (int) $existingSub->minute !== self::SUB_MINUTE_DEFERRED) {
				continue;
			}
			$filtered[] = $existingSub;
		}
		$team->substitutions = $filtered;
	}

	public static function scheduleUnplannedSubstitution($minute, SimulationSubstitution $substitution) {
		return self::addUnplannedSubstitution($minute, $substitution);
	}

	private static function addUnplannedSubstitution($minute, SimulationSubstitution $substitution) {
		$team = $substitution->playerIn->team;

		// check if player is on bench
		if (!isset($team->playersOnBench[$substitution->playerIn->id]) || $team->playersOnBench[$substitution->playerIn->id] == null) {
			return FALSE;
		}

		// do not exceed maximum substitutions per match
		if (isset($team->substitutionsExecuted) && $team->substitutionsExecuted >= $team->substitutionMaximum) {
			return FALSE;
		}

		self::removeFuturePlannedSubsForIncomingPlayer($team, $substitution);

		// append sub if not yet max subs planned
		if (count($team->substitutions) < $team->substitutionMaximum) {
			$team->substitutions[] = $substitution;
			return TRUE;
		}

		// check if player from bench was anyway scheduled for a substitution later.
		// In this case, this later substitution would not be possible, because the player is already on the field.
		// Hence, replace this invalid sub.
		$index = 0;
		foreach ($team->substitutions as $existingSub) {
			if ($existingSub->minute > $minute && $existingSub->playerIn->id == $substitution->playerIn->id) {
				$team->substitutions[$index] = $substitution;
				return TRUE;
			}

			$index++;
		}

		// otherwise replace first sub you can find that has not been executed
		$index = 0;
		foreach ($team->substitutions as $existingSub) {
			if ($existingSub->minute > $minute) {
				$team->substitutions[$index] = $substitution;
				return TRUE;
			}

			$index++;
		}

		return FALSE;
	}

	/**
	 * Sorts players by their strength attribute.
	 *
	 * @param SimulationPlayer $a player a
	 * @param SimulationPlayer $b player b
	 * @return number comparison result
	 */
	static function sortByStrength(SimulationPlayer $a, SimulationPlayer $b) {
		return $b->strength - $a->strength;
	}

	/**
	 *
	 * @return array assoc array with key=main position (e.g. "LV"), value=position (e.g. "Abwehr").
	 */
	/**
	 * Grobe Linie (Torwart/Abwehr/Mittelfeld/Sturm) aus Hauptposition ableiten.
	 */
	public static function resolveBroadPositionForPlayer($mainPosition, $fallbackPosition = '') {
		$mapping = self::getPositionsMapping();
		$base = self::normalizeMainPositionCode($mainPosition);
		if ($base !== '' && isset($mapping[$base])) {
			return $mapping[$base];
		}
		$fallback = trim((string) $fallbackPosition);
		if ($fallback !== '') {
			return $fallback;
		}
		return PLAYER_POSITION_MIDFIELD;
	}

	public static function getPositionsMapping() {
		return array(
				'T' => 'Torwart',
				'LV' => 'Abwehr',
				'IV' => 'Abwehr',
				'IV.leftPos' => 'Abwehr',
				'IV.rightPos' => 'Abwehr',
				'IV.leftWing' => 'Abwehr',
				'IV.centre' => 'Abwehr',
				'IV.rightWing' => 'Abwehr',
				'RV' => 'Abwehr',
				'DM' => 'Mittelfeld',
				'DM.leftPos' => 'Mittelfeld',
				'DM.rightPos' => 'Mittelfeld',
				'DM.innerPos' => 'Mittelfeld',
				'DM.leftOuterPos' => 'Mittelfeld',
				'DM.rightOuterPos' => 'Mittelfeld',
				'OM' => 'Mittelfeld',
				'OM.leftPos' => 'Mittelfeld',
				'OM.rightPos' => 'Mittelfeld',
				'OM.leftOuterPos' => 'Mittelfeld',
				'OM.rightOuterPos' => 'Mittelfeld',
				'OM.innerPos' => 'Mittelfeld',
				'ZM' => 'Mittelfeld',
				'ZM.leftPos' => 'Mittelfeld',
				'ZM.rightPos' => 'Mittelfeld',
				'ZM.leftOuterPos' => 'Mittelfeld',
				'ZM.rightOuterPos' => 'Mittelfeld',
				'LM' => 'Mittelfeld',
				'RM' => 'Mittelfeld',
				'LS' => 'Sturm',
				'MS' => 'Sturm',
				'MS.leftPos' => 'Sturm',
				'MS.rightPos' => 'Sturm',
				'RS' => 'Sturm'
		);
	}

}
?>
