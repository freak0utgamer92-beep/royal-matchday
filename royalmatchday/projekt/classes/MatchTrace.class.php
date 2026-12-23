<?php
/** Append-only, explainable trace for a simulated match decision. */
class MatchTrace {
    private $entries = array();

    public function add(array $entry) {
        $entry += array('minute' => 0, 'second' => 0, 'action' => '', 'team_id' => 0, 'player_id' => 0, 'zone' => '', 'options' => array(), 'selected' => '', 'reason' => array(), 'result' => '');
        $this->entries[] = $entry;
        return $entry;
    }

    public function all() { return $this->entries; }

    public function latest($limit = 20) { return array_slice($this->entries, -max(0, (int) $limit)); }

    public function toArray() { return $this->entries; }
}
