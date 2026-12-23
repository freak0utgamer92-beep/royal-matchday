<?php
/** Runtime state shared by simulation, statistics and commentary layers. */
class MatchState {
    public $minute = 0;
    public $second = 0;
    public $scoreHome = 0;
    public $scoreGuest = 0;
    public $possessionTeamId = 0;
    public $zone = 'MID_CENTRE';
    public $phase = 'opening';
    public $momentumHome = 0;
    public $tempo = 'medium';
    public $pressingHome = 'medium';
    public $pressingGuest = 'medium';
    public $possessionStartedAt = 0;
    public $possessionPasses = 0;
    public $lastAction = null;
    public $nextOptions = array();
    public $storylines = array();
    public $duels = array();

    public function snapshot() {
        return array(
            'minute' => (int) $this->minute, 'second' => (int) $this->second,
            'score' => array('home' => (int) $this->scoreHome, 'guest' => (int) $this->scoreGuest),
            'possession_team_id' => (int) $this->possessionTeamId, 'zone' => (string) $this->zone,
            'phase' => (string) $this->phase, 'momentum_home' => (int) $this->momentumHome,
            'tempo' => (string) $this->tempo, 'pressing' => array('home' => $this->pressingHome, 'guest' => $this->pressingGuest),
            'possession' => array('started_at' => (int) $this->possessionStartedAt, 'passes' => (int) $this->possessionPasses),
            'last_action' => $this->lastAction, 'next_options' => array_values($this->nextOptions),
        );
    }

    public function recordAction(array $action) {
        $this->lastAction = $action;
        if (isset($action['zone'])) $this->zone = (string) $action['zone'];
        if (isset($action['team_id']) && (int) $action['team_id'] !== $this->possessionTeamId) {
            $this->possessionTeamId = (int) $action['team_id'];
            $this->possessionStartedAt = $this->minute * 60 + $this->second;
            $this->possessionPasses = 0;
        }
        if (isset($action['action']) && in_array($action['action'], array('short_pass','progressive_pass','vertical_pass','switch_play'), true)) $this->possessionPasses++;
        if (isset($action['next_options']) && is_array($action['next_options'])) $this->nextOptions = $action['next_options'];
    }
}
