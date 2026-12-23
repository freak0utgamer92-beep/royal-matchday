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
 * Represents a team's football player during a match simulation.
 *
 * @author Ingo Hofmann
 */
class SimulationPlayer {
    public $tacticsV2Slot = null;
    /** Temporary medical absence; a roster member, not an available action participant. */
    public $medicalAbsence = null;

	/**
	 * @var int Player ID as in database
	 */
	public $id;

	/**
	 * @var SimulationTeam player's team
	 */
	public $team;

	/**
	 * @var string first and last name
	 */
	public $name;

	/**
	 * @var general position (as in DB) on which player is actually playing during this match.
	 */
	public $position;

	/**
	 * @var main position (as in DB) on which player is actually playing during this match.
	 * NOTE that before version 4.0.0, this had been the player's main position, regardless of actual positiom.
	 */
	public $mainPosition;
	public $secondPosition;
	public $thirdPosition;

	/**
	 * @var int age in years.
	 */
	public $age;

	/**
	 * @var int body height in centimeters, used for immutable heading strength.
	 */
	public $heightCm = 0;

	/**
	 * @var float strength attribute: strength (in per cent). Including strength weakness due to wrong position.
	 */
	public $strength;

	/**
	 * @var int strength attribute: technique (in per cent)
	 */
	public $strengthTech;

	/**
	 * @var int strength attribute: stamina (in per cent)
	 */
	public $strengthStamina;

	/**
	 * @var int strength attribute: freshness (in per cent)
	 */
	public $strengthFreshness;
	/** Explicit lineup decision, consumed once before kickoff; never a hidden role reassignment. */
	public $pendingGoalkeeperDesignation = null;

	/**
	 * @var int strength attribute: satisfaction (in per cent)
	 */
	public $strengthSatisfaction;

	/**
	 * @var array|null Acht Positionsattribute (1–99), Index 0..7; null = nicht geladen (Jugend o. ä.)
	 */
	public $paSlots;

	/**
	 * @var array bis zu drei Spielstil-IDs (Slug)
	 */
	public $playstyleIds = array();

	/**
	 * @var array<string,int> Globale Attribute, z.B. ga_abschluss => 73
	 */
	public $globalAttributes = array();

	/**
	 * @var int Einzeltraining Elfmeter 1–100 (Standard 50)
	 */
	public $standardPenalty = 50;
	public $standardCorner = 50;
    public string $individualPreparation='';

    public function preparedSkill(string $column,int $base):int {
        if ($this->individualPreparation!==$column) return $base;
        return min(str_starts_with($column,'standard_')?100:99,$base+2);
    }
	public $standardFreekick = 50;

	/**
	 * @var int effektives Selbstvertrauen 0–100 (inkl. Event-Modifikatoren) für die Simulation
	 */
	public $confidenceEffective = 50;

	/**
	 * @var int verworfene Elfmeter in diesem Spiel (für Selbstvertrauen-Update)
	 */
	public $penaltyMissesThisMatch = 0;

	/**
	 * @var int Hidden mental attribute: nerves strength (0-100).
	 */
	public $nervesStrength = 50;

	/**
	 * @var int number of yellow cards got
	 */
	public $yellowCards;

	/**
	 * @var int number of red cards got
	 */
	public $redCard;

	/**
	 * @var int number of next matches which he cannot play due to an injury.
	 */
	public $injured;
	public $injuryMechanism = '';
	public $injuryBodyZone = '';
	public $injuryContactType = '';
	public $injuryImpactSeverity = 0;
	public $injuryTreatmentCause = '';

	/**
	 * @var int number of next matches which he cannot play due to a (yellow-)red card.
	 */
	public $blocked;

	/**
	 * @var int number of goals that this player scored.
	 */
	public $goals;

	private $minutesPlayed;
	private $totalStrength;
	/** @var array Trace of the strength envelope and applied match-day cap. */
	public $effectiveStrengthTrace = array();
	private $mark;

	private $ballContacts;
	private $wonTackles;
	private $lostTackles;
	private $shoots;
	private $passesSuccessed;
	private $passesFailed;
	private $assists;
	private $interceptions;
	private $foulsCommitted;
	private $foulsSuffered;
	private $saves;
	private $shotsOnTarget;
	private $bigChancesMissed;
	private $goalsInsideBox;
	private $goalsOutsideBox;
	private $dribblesWon;
	private $ballLosses;
	private $blockedShots;
	private $errorsLeadingToShots;
	private $errorsLeadingToGoals;
	private $ballWinsFinalThird;
	private $recoveries;
	private $goalkeeperCatches;
	private $goalkeeperParries;
	private $savesInsideBox;
	private $savesOutsideBox;
	private $goalsConcededInsideBox;
	private $goalsConcededOutsideBox;
	private $sprintDuelsWon;
	private $runDistanceM;

	private $needsStrengthRecomputation;

    public function __construct($id, $team, $position, $mainPosition, $secondPosition, $thirdPosition,
    		$mark, $age, $strength, $strengthTech, $strengthStamina, $strengthFreshness, $strengthSatisfaction) {
    	$this->id = $id;
    	$this->team = $team;
    	$this->position = $position;
    	$this->mainPosition = $mainPosition;
    	$this->secondPosition = $secondPosition;
    	$this->thirdPosition = $thirdPosition;
    	$this->mark = $mark;
    	$this->age = $age;
    	$this->strength = (float) $strength;
    	$this->strengthTech = $strengthTech;
    	$this->strengthStamina = $strengthStamina;
    	$this->strengthFreshness = $strengthFreshness;
    	$this->strengthSatisfaction = $strengthSatisfaction;

    	$this->injured = 0;
    	$this->injuryMechanism = '';
    	$this->injuryBodyZone = '';
    	$this->injuryContactType = '';
    	$this->injuryImpactSeverity = 0;
    	$this->injuryTreatmentCause = '';
    	$this->blocked = 0;
    	$this->goals = 0;

    	$this->minutesPlayed = 0;

    	$this->ballContacts = 0;
    	$this->wonTackles = 0;
    	$this->lostTackles = 0;
    	$this->shoots = 0;
    	$this->passesSuccessed = 0;
    	$this->passesFailed = 0;
    	$this->assists = 0;
		$this->interceptions = 0;
		$this->foulsCommitted = 0;
		$this->foulsSuffered = 0;
		$this->saves = 0;
		$this->shotsOnTarget = 0;
		$this->bigChancesMissed = 0;
		$this->goalsInsideBox = 0;
		$this->goalsOutsideBox = 0;
		$this->dribblesWon = 0;
		$this->ballLosses = 0;
		$this->blockedShots = 0;
		$this->errorsLeadingToShots = 0;
		$this->errorsLeadingToGoals = 0;
		$this->ballWinsFinalThird = 0;
		$this->recoveries = 0;
		$this->goalkeeperCatches = 0;
		$this->goalkeeperParries = 0;
		$this->savesInsideBox = 0;
		$this->savesOutsideBox = 0;
		$this->goalsConcededInsideBox = 0;
		$this->goalsConcededOutsideBox = 0;
		$this->sprintDuelsWon = 0;
		$this->runDistanceM = 0;
		$this->needsStrengthRecomputation = FALSE;
    }

	/**
	 * Marks cached total strength as dirty so it will be recomputed.
	 */
	public function markStrengthDirty() {
		$this->needsStrengthRecomputation = TRUE;
	}

    /**
     * Player's current total strength. Considering configured weights and player's mark / grade.
     *
     * @param WebSoccer $websoccer application context.
     * @param SimulationMatch $match match model.
     */
    public function getTotalStrength(WebSoccer $websoccer, SimulationMatch $match) {
    	if ($this->totalStrength == null || $this->needsStrengthRecomputation == TRUE) {
    		$this->recomputeTotalStrength($websoccer,$match);
    	}
    	return $this->totalStrength;
    }

    /**
     * @return double current grade / mark.
     */
    public function getMark() {
    	return $this->mark;
    }

    /**
     * @param double $mark grade / mark to set.
     */
    public function setMark($mark) {
    	if ($this->mark !== $mark) {
    		$this->mark = $mark;

    		$this->needsStrengthRecomputation = TRUE;
    	}
    }

    /**
     * Improves the player's current grade.
     *
     * @param double $improvement grade improvement
     */
    public function improveMark($improvement) {
    	$newMark = max((float) $this->mark - $improvement, 1);
    	$this->setMark($newMark);
    }

    /**
     * downgrades player.
     *
     * @param double $downgrade downgrade
     */
    public function downgradeMark($downgrade) {
    	$newMark = min((float) $this->mark + $downgrade, 6);
    	$this->setMark($newMark);
    }

    /**
     * Triggers a recomputation of the total strength. This might be necessary when the player's grade or freshness has changed due
     * to the match simulation.
     *
     * @param WebSoccer $websoccer application context.
     * @param SimulationMatch $match match model.
     */
    public function recomputeTotalStrength(WebSoccer $websoccer, SimulationMatch $match) {
    	$mainStrength = $this->strength;

    	// home field advantage (legacy sold-out bonus or dynamic occupancy bonus).
    	if ($this->team->id == $match->homeTeam->id) {
    		if ($match->homeFieldStrengthBonus !== null) {
    			$mainStrength += (float) $match->homeFieldStrengthBonus;
    		} else if ($match->isSoldOut) {
	    		$mainStrength += getConfig("sim_home_field_advantage");
	    	}
    	}

    	// weakening of NAs
    	if ($this->team->noFormationSet) {
    		$mainStrength *= getConfig("sim_createformation_strength") / 100;
    	}

    	$weightsSum = getConfig("sim_weight_strength")
    		+ getConfig("sim_weight_strengthTech")
    		+ getConfig("sim_weight_strengthStamina")
    		+ getConfig("sim_weight_strengthFreshness")
    		+ getConfig("sim_weight_strengthSatisfaction");

    	// get weights from settings
    	$totalStrength = $mainStrength * getConfig("sim_weight_strength");
    	$totalStrength += $this->strengthTech * getConfig("sim_weight_strengthTech");
    	$totalStrength += $this->strengthStamina * getConfig("sim_weight_strengthStamina");
    	$totalStrength += $this->strengthFreshness * getConfig("sim_weight_strengthFreshness");
    	$totalStrength += $this->strengthSatisfaction * getConfig("sim_weight_strengthSatisfaction");
    	$totalStrength = $totalStrength / $weightsSum;

    	// consider mark (1.0 -> +10%, 6.0 -> -10%)
    	$totalStrength = $totalStrength * (114 - 4 * $this->mark) / 100;

    	$totalStrength = $totalStrength * TacticalSystemService::getPlayerStrengthMultiplier($this, $match);

    	/*
    	 * Match form, freshness and the tactical system may move a player, but
    	 * must not turn a 50-strength regional player into a 70+ player.  The
    	 * base strength remains the player's performance envelope; modifiers
    	 * describe the match day inside that envelope.
    	 */
		// Existing installations may run a queued simulation before the first
		// configuration-cache refresh after a deployment. The default keeps that
		// run safe and has exactly the intended calibration value.
		$maxDelta = max(4, min(10, (int) getConfig('sim_effective_strength_max_delta', 8)));
	    	$lowerBound = max(1, $this->strength - $maxDelta);
	    	$upperBound = min(100, $this->strength + $maxDelta);
	    	$rawTotalStrength = $totalStrength;
	    	$this->totalStrength = PlayerRatingService::precise(min($upperBound, max($lowerBound, $rawTotalStrength)));
	    	$this->effectiveStrengthTrace = array(
	    		'effective_strength_base_before_modifiers' => $this->strength,
	    		'effective_strength_raw' => PlayerRatingService::precise($rawTotalStrength),
	    		'effective_strength_cap_min' => PlayerRatingService::precise($lowerBound),
	    		'effective_strength_cap_max' => PlayerRatingService::precise($upperBound),
	    		'effective_strength_final' => $this->totalStrength,
	    		'effective_strength_cap_applied' => (bool) ($rawTotalStrength < $lowerBound || $rawTotalStrength > $upperBound),
	    	);

    	$this->needsStrengthRecomputation = FALSE;
    }

    /**
     * @return int Number of tackles that the player won.
     */
    public function getWonTackles() {
    	return $this->wonTackles;
    }

    /**
     *
     * @param int $wonTackles Number of tackles that the player won.
     */
    public function setWonTackles($wonTackles) {
    	if ($this->wonTackles !== $wonTackles) {
    		$this->wonTackles = $wonTackles;

    	}
    }

    /**
     * @return int Number of tackles that the player lost.
     */
    public function getLostTackles() {
    	return $this->lostTackles;
    }

    /**
     *
     * @param int $wonTackles Number of tackles that the player lost.
     */
    public function setLostTackles($lostTackles) {
    	if ($this->lostTackles !== $lostTackles) {
    		$this->lostTackles = $lostTackles;
    	}
    }

    /**
     *
     * @return int number of successful passes by the player.
     */
    public function getPassesSuccessed() {
    	return $this->passesSuccessed;
    }

    /**
     * @param int $passesSuccessed number of successful passes by the player.
     */
    public function setPassesSuccessed($passesSuccessed) {
    	if ($this->passesSuccessed !== $passesSuccessed) {
    		$this->passesSuccessed = $passesSuccessed;

    	}
    }

    /**
     * @return int number of unseccessful passes by the player
     */
    public function getPassesFailed() {
    	return $this->passesFailed;
    }

    /**
     * @param int $passesFailed number of unseccessful passes by the player
     */
    public function setPassesFailed($passesFailed) {
    	if ($this->passesFailed !== $passesFailed) {
    		$this->passesFailed = $passesFailed;

    	}
    }

    /**
     * @return int number of attempts by the player
     */
    public function getShoots() {
    	return $this->shoots;
    }

    /**
     * @param int $shoots number of attempts by the player
     */
    public function setShoots($shoots) {
    	if ($this->shoots !== $shoots) {
    		$this->shoots = $shoots;

    	}
    }

    /**
     * @return int number of ball contacts during the match.
     */
    public function getBallContacts() {
    	return $this->ballContacts;
    }

    /**
     * @param int $ballContacts number of ball contacts during the match.
     */
    public function setBallContacts($ballContacts) {
		$ballContacts = (int) $ballContacts;
		$current = (int) $this->ballContacts;

		// Soft-cap for very high offensive contact counts:
		// keeps occasional peaks, but reduces frequent 100+ outliers.
		if ($ballContacts > $current
				&& ($this->position == PLAYER_POSITION_STRIKER || $this->position == PLAYER_POSITION_MIDFIELD)
				&& $ballContacts > 92) {
			$overflow = $ballContacts - 92;
			$skipChance = min(72, 18 + ($overflow * 6));
			if (SimulationHelper::getMagicNumber(1, 100) <= $skipChance) {
				$ballContacts = $current;
			}
		}

    	if ($this->ballContacts !== $ballContacts) {
    		$this->ballContacts = $ballContacts;

    	}
    }

    /**
     * @return int number of goals that the player scored.
     */
    public function getGoals() {
    	return $this->goals;
    }

    /**
     * @param int $goals number of goals that the player scored.
     */
    public function setGoals($goals) {
    	if ($this->goals !== $goals) {
    		$this->goals = $goals;

    	}
    }

	/**
	 * @return int number of interceptions during the match.
	 */
	public function getInterceptions() {
		return $this->interceptions;
	}

	/**
	 * @param int $interceptions number of interceptions during the match.
	 */
	public function setInterceptions($interceptions) {
		if ($this->interceptions !== $interceptions) {
			$this->interceptions = $interceptions;
		}
	}

	/**
	 * @return int number of committed fouls during the match.
	 */
	public function getFoulsCommitted() {
		return $this->foulsCommitted;
	}

	/**
	 * @param int $foulsCommitted number of committed fouls during the match.
	 */
	public function setFoulsCommitted($foulsCommitted) {
		if ($this->foulsCommitted !== $foulsCommitted) {
			$this->foulsCommitted = $foulsCommitted;
		}
	}

	/**
	 * @return int number of suffered fouls during the match.
	 */
	public function getFoulsSuffered() {
		return $this->foulsSuffered;
	}

	/**
	 * @param int $foulsSuffered number of suffered fouls during the match.
	 */
	public function setFoulsSuffered($foulsSuffered) {
		if ($this->foulsSuffered !== $foulsSuffered) {
			$this->foulsSuffered = $foulsSuffered;
		}
	}

	/**
	 * @return int number of saves by the goalkeeper during the match.
	 */
	public function getSaves() {
		return $this->saves;
	}

	/**
	 * @param int $saves number of saves by the goalkeeper during the match.
	 */
	public function setSaves($saves) {
		if ($this->saves !== $saves) {
			$this->saves = $saves;
		}
	}

	public function getShotsOnTarget() { return $this->shotsOnTarget; }
	public function setShotsOnTarget($v) { if ($this->shotsOnTarget !== $v) { $this->shotsOnTarget = $v; } }
	public function getBigChancesMissed() { return $this->bigChancesMissed; }
	public function setBigChancesMissed($v) { if ($this->bigChancesMissed !== $v) { $this->bigChancesMissed = $v; } }
	public function getGoalsInsideBox() { return $this->goalsInsideBox; }
	public function setGoalsInsideBox($v) { if ($this->goalsInsideBox !== $v) { $this->goalsInsideBox = $v; } }
	public function getGoalsOutsideBox() { return $this->goalsOutsideBox; }
	public function setGoalsOutsideBox($v) { if ($this->goalsOutsideBox !== $v) { $this->goalsOutsideBox = $v; } }
	public function getDribblesWon() { return $this->dribblesWon; }
	public function setDribblesWon($v) { if ($this->dribblesWon !== $v) { $this->dribblesWon = $v; } }
	public function getBallLosses() { return $this->ballLosses; }
	public function setBallLosses($v) { if ($this->ballLosses !== $v) { $this->ballLosses = $v; } }
	public function getBlockedShots() { return $this->blockedShots; }
	public function setBlockedShots($v) { if ($this->blockedShots !== $v) { $this->blockedShots = $v; } }
	public function getErrorsLeadingToShots() { return $this->errorsLeadingToShots; }
	public function setErrorsLeadingToShots($v) { if ($this->errorsLeadingToShots !== $v) { $this->errorsLeadingToShots = $v; } }
	public function getErrorsLeadingToGoals() { return $this->errorsLeadingToGoals; }
	public function setErrorsLeadingToGoals($v) { if ($this->errorsLeadingToGoals !== $v) { $this->errorsLeadingToGoals = $v; } }
	public function getBallWinsFinalThird() { return $this->ballWinsFinalThird; }
	public function setBallWinsFinalThird($v) { if ($this->ballWinsFinalThird !== $v) { $this->ballWinsFinalThird = $v; } }
	public function getRecoveries() { return $this->recoveries; }
	public function setRecoveries($v) { if ($this->recoveries !== $v) { $this->recoveries = $v; } }
	public function getGoalkeeperCatches() { return $this->goalkeeperCatches; }
	public function setGoalkeeperCatches($v) { if ($this->goalkeeperCatches !== $v) { $this->goalkeeperCatches = $v; } }
	public function getGoalkeeperParries() { return $this->goalkeeperParries; }
	public function setGoalkeeperParries($v) { if ($this->goalkeeperParries !== $v) { $this->goalkeeperParries = $v; } }
	public function getSavesInsideBox() { return $this->savesInsideBox; }
	public function setSavesInsideBox($v) { if ($this->savesInsideBox !== $v) { $this->savesInsideBox = $v; } }
	public function getSavesOutsideBox() { return $this->savesOutsideBox; }
	public function setSavesOutsideBox($v) { if ($this->savesOutsideBox !== $v) { $this->savesOutsideBox = $v; } }
	public function getGoalsConcededInsideBox() { return $this->goalsConcededInsideBox; }
	public function setGoalsConcededInsideBox($v) { if ($this->goalsConcededInsideBox !== $v) { $this->goalsConcededInsideBox = $v; } }
	public function getGoalsConcededOutsideBox() { return $this->goalsConcededOutsideBox; }
	public function setGoalsConcededOutsideBox($v) { if ($this->goalsConcededOutsideBox !== $v) { $this->goalsConcededOutsideBox = $v; } }
	public function getSprintDuelsWon() { return $this->sprintDuelsWon; }
	public function setSprintDuelsWon($v) { if ($this->sprintDuelsWon !== $v) { $this->sprintDuelsWon = $v; } }
	public function getRunDistanceM() { return $this->runDistanceM; }
	public function setRunDistanceM($v) { if ($this->runDistanceM !== $v) { $this->runDistanceM = $v; } }

    /**
     * @return int number of goal assists.
     */
    public function getAssists() {
    	return $this->assists;
    }

    /**
     * @param int $assists number of goal assists.
     */
    public function setAssists($assists) {
    	if ($this->assists !== $assists) {
    		$this->assists = $assists;

    	}
    }

    /**
     * @return int number of minutes that the player has been on the pitch.
     */
    public function getMinutesPlayed() {
    	return $this->minutesPlayed;
    }

    /**
     *
     * @param int $minutesPlayed number of minutes that the player has been on the pitch.
     * @param boolean $recomputeFreshness TRUE (default) if the total strength shall be recomputed after setting the minutes.
     * If so, player also looses freshness over time.
     */
    public function setMinutesPlayed($minutesPlayed, $recomputeFreshness = TRUE) {
    	if ($this->minutesPlayed < $minutesPlayed) {
			$delta = (int) $minutesPlayed - (int) $this->minutesPlayed;
			$delta = max(0, $delta);
    		$this->minutesPlayed = $minutesPlayed;
			if ($delta > 0) {
				$mPerMin = 98;
				if ($this->position == PLAYER_POSITION_GOALY) {
					$mPerMin = 42;
				} elseif ($this->position == PLAYER_POSITION_DEFENCE) {
					$mPerMin = 96;
				} elseif ($this->position == PLAYER_POSITION_MIDFIELD) {
					$mPerMin = 112;
				} elseif ($this->position == PLAYER_POSITION_STRIKER) {
					$mPerMin = 104;
				}
				$staminaAdj = ($this->matchWorkCapacity() - 50) * 0.28;
				$paceAdj = 0;
				if (isset($this->team) && isset($this->team->offensive) && ($this->position == PLAYER_POSITION_MIDFIELD || $this->position == PLAYER_POSITION_STRIKER)) {
					$paceAdj = ((int) $this->team->offensive - 50) * 0.18;
				}
				$variance = SimulationHelper::getMagicNumber(-7, 9);
				$perMin = max(30, min(145, (int) round($mPerMin + $staminaAdj + $paceAdj + $variance)));
				$this->runDistanceM += $delta * $perMin;
				$cap = max(1800, min(13500, (int) round($this->minutesPlayed * 150)));
				if ($this->runDistanceM > $cap) {
					$this->runDistanceM = $cap;
				}
			}

    		if ($recomputeFreshness && $minutesPlayed % 20 == 0) {

    			// goaly looses only 1 freshness only after 20 minutes
    			if ($minutesPlayed == 20 && $this->position == PLAYER_POSITION_GOALY) {
    				$this->strengthFreshness = max(1, $this->strengthFreshness - 1);
    				$this->needsStrengthRecomputation = TRUE;
    			} else if ($this->position != PLAYER_POSITION_GOALY) {
    				$this->looseFreshness();
    			}

    		}
    	}
    }

    /**
     * Unsets all object refrences in order to get destroyed by the garbage collector.
     */
    public function cleanReferences() {
    	unset($this->team);
    }

    public function matchWorkCapacity(): float {
        $endurance=$this->preparedSkill('ga_ausdauer',(int)($this->globalAttributes['ga_ausdauer']??50));
        return min(100,max(1,$this->strengthStamina+((float)$endurance-50)*0.10));
    }

    private function looseFreshness() {
    	$freshness = $this->strengthFreshness - 1;

    	if ($this->age > 32 && $this->position != PLAYER_POSITION_GOALY) {
    		$freshness -= 1;
    	}

    	// playing offensive is extra tiring for offensive players
    	if ($this->team->offensive >= 80 && ($this->position == PLAYER_POSITION_MIDFIELD || $this->position == PLAYER_POSITION_STRIKER)) {
    		$freshness -= 1;
    	}

    	// consider bad stamina
    	if ($this->matchWorkCapacity() < 40) {
    		$freshness -= 1;
    	}

    	$freshness = max(1, $freshness);
    	$this->strengthFreshness = $freshness;

    	$this->needsStrengthRecomputation = TRUE;
    }

    /**
     *
     * @return string key atributes and their values.
     */
    public function __toString() {
    	return "{id: ". $this->id .", team: ". $this->team->id . ", position: ". $this->position .", mark: ". $this->mark
    		.", strength: " . $this->strength . ", strengthTech: " . $this->strengthTech . ", strengthStamina: " . $this->strengthStamina . ", strengthFreshness: " . $this->strengthFreshness . ", strengthSatisfaction: " . $this->strengthSatisfaction . "}";
    }

}
?>
