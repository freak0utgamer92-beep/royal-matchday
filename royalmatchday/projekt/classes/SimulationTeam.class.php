<?php
require_once __DIR__.'/services/TacticsV2Service.class.php';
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

require_once dirname(__FILE__) . '/ISimulationStrategy.class.php';

/**
 * Represents a football team during a match simulation.
 *
 * @author Ingo Hofmann
 */
class SimulationTeam {
    public $tacticsV2 = null;
    public $tacticsV2Effective = null;
    public $tacticsV2Manual = false;
    public $tacticsV2Source = 'base';
    public $tacticsV2Changed = false;
    public $tacticsV2Change = null;

	/**
	 * @var int actual ID
	 */
	public $id;
	
	/**
	 * @var string team name.
	 */
	public $name;
	
	/**
	 * @var boolean Indicates whether team is a national team.
	 */
	public $isNationalTeam;
	
	/**
	 * @var boolean Indicates whether team is managed by an interim manager.
	 */
	public $isManagedByInterimManager;

	/** @var boolean TRUE when a real user manages this team. */
	public $humanManaged = FALSE;
	
	/**
	 * @var array with key=player position, value=array of players at this position
	 */
	public $positionsAndPlayers;
	
	/**
	 * @var array array with key=player ID and value=player instance
	 */
	public $playersOnBench;
	
	/**
	 * @var int percent of how offensive the team shall play.
	 */
	public $offensive;
	
	/**
	 * @var string formation setup (e.g. 4-1-3-1-1)
	 */
	public $setup;

	/** @var string formation preset id (optional, e.g. f433) */
	public $formationPreset = '';
	
	/**
	 * @var int number of shot goals.
	 */
	private $goals;
	
	/**
	 * @var array Array of SimulationSubstitution. Contains planned substitutions.
	 */
	public $substitutions;

	/**
	 * @var int Number of executed substitutions in this match.
	 */
	public $substitutionsExecuted = 0;
    public $substitutionMaximum = 5;
	
	/**
	 * @var array Removed (due to red card or substitution) players. array with key=player ID, value=player instance
	 */
	public $removedPlayers;
	
	/**
	 * @var boolean TRUE if team has no valid formation set.
	 */
	public $noFormationSet;
	
	/**
	 * @var boolean TRUE if players shall try long passes.
	 */
	public $longPasses;
	
	/**
	 * @var boolean TRUE if players shall try counterattacks.
	 */
	public $counterattacks;
	
	/**
	 * @var int Team morale in per cent. 0 means, it is not considerable.
	 */
	public $morale;

	/**
	 * @var float Analyst bonus in percent (e.g. 5.0 means +5%).
	 */
	public $analystBonusPct = 0.0;

	/**
	 * @var float Stadionsprecher Heim-Bonus in Prozent (nur Heimmannschaft).
	 */
	public $announcerHomeBonusPct = 0.0;

	/** @var string */
	public $tacticDef;

	/** @var string */
	public $tacticMid;

	/** @var string */
	public $tacticAtt;

	/** @var int 0–2 */
	public $pressDef;

	/** @var int 0–2 */
	public $pressMid;

	/** @var int 0–2 */
	public $pressAtt;

	/** Structural team behaviour. These values never add direct strength/goal bonuses. */
	public $tempo = 'normal';
	public $buildupRisk = 'balanced';
	public $defensiveWidth = 'normal';
	public $attackingWidth = 'normal';
	public $attackFocus = 'balanced';
	public $managementLead = 'planned';
	public $managementTrailing70 = 'planned';
	public $managementTrailing85 = 'planned';
	
	/**
	 * @var SimulationPlayer Please who takes free kicks. Not always be set.
	 */
	public $freeKickPlayer;
	/** @var SimulationPlayer|null */
	public $cornerLeftPlayer;
	/** @var SimulationPlayer|null */
	public $cornerRightPlayer;
	/** @var SimulationPlayer|null */
	public $freeKickLeftPlayer;
	/** @var SimulationPlayer|null */
	public $freeKickRightPlayer;
	/** @var SimulationPlayer|null */
	public $penaltyPlayer;

	/** @var string Eckball-Angriff (corner_attack aus Aufstellung) */
	public $cornerAttack;

	/** @var string Eckball-Defensive (corner_defend aus Aufstellung) */
	public $cornerDefend;

	/** @var int Team-Momentum in range -5..+5 */
	public $momentum = 0;

	/** @var int Ecken für diese Mannschaft (Simulationszähler, wird in spiel persistiert) */
	public $cornersWon = 0;

	/** @var int Freistoß-Situationen mit Schuss für diese Mannschaft (Simulationszähler) */
	public $freeKicksAwarded = 0;

	/** @var string Selected team training type for this match (optional) */
	public $trainingType = '';
	/** @var float Generic training bonus in percent */
	public $trainingBonusPct = 0.0;
	/** @var float Extra injury risk in percent */
	public $trainingInjuryRiskPct = 0.0;
	public $trainingTacticalFamiliarity = 0.0;
	public $trainingMatchConfidence = 0;
	/** @var float Match-temporary attack strength bonus */
	public $trainingAttackStrengthBonus = 0.0;
	/** @var float Match-temporary defense strength bonus */
	public $trainingDefenseStrengthBonus = 0.0;
	/** @var float Match-temporary tactical/mid strength bonus */
	public $trainingMidStrengthBonus = 0.0;
	/** @var float Match-temporary stamina delta applied in simulation */
	public $trainingFitnessDelta = 0.0;
	/** @var float Match-temporary freshness delta applied in simulation */
	public $trainingFreshnessDelta = 0.0;
	/** @var float Set-piece boost in percent */
	public $trainingStandardsBoostPct = 0.0;

	/**
	 * @var array<int,array<int,float>> Relationship map for this match (playerId -> otherId -> pct -1..+1).
	 */
	public $relationMap = array();
	
	/**
	 * Creates new team instance, initializing all positions with an empty aray.
	 * @param int $id team ID
	 * @param int $offensive Tactic for offensiveness in per cent.
	 */
    public function __construct($id, $offensive = null) {
    	$this->id = $id;
    	$this->offensive = $offensive;

    	$this->positionsAndPlayers = array();
    	$this->playersOnBench = array();
    	$this->substitutions = array();
    	$this->removedPlayers = array();
		$this->substitutionsExecuted = 0;
    	
    	$this->positionsAndPlayers[PLAYER_POSITION_GOALY] = array();
    	$this->positionsAndPlayers[PLAYER_POSITION_DEFENCE] = array();
    	$this->positionsAndPlayers[PLAYER_POSITION_MIDFIELD] = array();
    	$this->positionsAndPlayers[PLAYER_POSITION_STRIKER] = array();
    	
    	$this->goals = 0;
    	$this->morale = 0;
    	
    	$this->noFormationSet = FALSE;
    	$this->longPasses = FALSE;
    	$this->counterattacks = FALSE;

    	$this->tacticDef = 'deep_line';
    	$this->tacticMid = 'short_passing';
    	$this->tacticAtt = 'wings';
    	$this->pressDef = 1;
    	$this->pressMid = 1;
    	$this->pressAtt = 1;

    	$this->cornerAttack = 'standard_cross';
    	$this->cornerDefend = 'mixed';
		$this->momentum = 0;
		$this->cornersWon = 0;
		$this->freeKicksAwarded = 0;
    }
    
    /**
     * @return int number of goals.
     */
    public function getGoals() {
    	return $this->goals;
    }
    
    /**
     * Sets number of shot goals.
     * 
     * @param int $goals number of goals to set.
     */
    public function setGoals($goals) {
    	if ($this->goals !== $goals) {
    		$this->goals = $goals;
    		
    	}
    }
    
    /**
     * Removes player from formation and adds him to removedPlayers list.
     * 
     * @param SimulationPlayer $playerToRemove player to remove from pitch.
     */
    public function removePlayer($playerToRemove) {
    	$newPositionsAndAplayers = array();
    	$newPositionsAndAplayers[PLAYER_POSITION_GOALY] = array();
    	$newPositionsAndAplayers[PLAYER_POSITION_DEFENCE] = array();
    	$newPositionsAndAplayers[PLAYER_POSITION_MIDFIELD] = array();
    	$newPositionsAndAplayers[PLAYER_POSITION_STRIKER] = array();
    	
    	foreach ($this->positionsAndPlayers as $position => $players) {
    		foreach ($players as $player) {
    			if ($player->id !== $playerToRemove->id) {
    				$newPositionsAndAplayers[$player->position][] = $player;
    			}
    			
    		}
    	}
    	
    	$this->positionsAndPlayers = $newPositionsAndAplayers;
    	$this->removedPlayers[$playerToRemove->id] = $playerToRemove;
    	
    	if ($this->freeKickPlayer != NULL && $this->freeKickPlayer->id == $playerToRemove->id) {
    		$this->freeKickPlayer = NULL;
    	}
		if ($this->cornerLeftPlayer != NULL && $this->cornerLeftPlayer->id == $playerToRemove->id) {
			$this->cornerLeftPlayer = NULL;
		}
		if ($this->cornerRightPlayer != NULL && $this->cornerRightPlayer->id == $playerToRemove->id) {
			$this->cornerRightPlayer = NULL;
		}
		if ($this->freeKickLeftPlayer != NULL && $this->freeKickLeftPlayer->id == $playerToRemove->id) {
			$this->freeKickLeftPlayer = NULL;
		}
		if ($this->freeKickRightPlayer != NULL && $this->freeKickRightPlayer->id == $playerToRemove->id) {
			$this->freeKickRightPlayer = NULL;
		}
		if ($this->penaltyPlayer != NULL && $this->penaltyPlayer->id == $playerToRemove->id) {
			$this->penaltyPlayer = NULL;
		}
    }
    
    /**
     * Computes the total strength of this team at the point of call.
     * Not cached.
     * 
     * @param WebSoccer $websoccer application context.
     * @param SimulationMatch $match match model.
     * @return float sum of strength of player who are on pitch.
     */
    public function computeTotalStrength(WebSoccer $websoccer, SimulationMatch $match) {
    	$sum = 0;
    	foreach ($this->positionsAndPlayers as $position => $players) {
    		foreach ($players as $player) {
    			$sum += $player->getTotalStrength($websoccer, $match);
    		}
    	}
    	return PlayerRatingService::precise($sum);
    }
    
    /**
     * Unsets all object refrences in order to get destroyed by the garbage collector.
     */
    public function cleanReferences() {
    	unset($this->substitutions);
    	unset($this->positionsAndPlayers);
    	unset($this->playersOnBench);
    	unset($this->removedPlayers);
    }
	
}
?>
