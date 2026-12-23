<?php
/******************************************************
 * Wie MatchReportSimulatorObserver: Auswechslungen in youth_matchreport (Liveticker wie Profis).
 ******************************************************/

/**
 * Observer für Spielbericht-Texte bei Jugendspielen (Auswechslungen).
 */
class YouthMatchReportSimulatorObserver implements ISimulatorObserver {
	/** @var array<string, array<int, array<string,mixed>>> */
	private $_textRowsByAction;

	private $_websoccer;
	private $_db;

	function __construct(WebSoccer $websoccer, DbConnection $db) {
		$this->_textRowsByAction = array();
		$this->_websoccer = $websoccer;
		$this->_db = $db;

		if (class_exists('CompetitionContextService')) {
			CompetitionContextService::ensureSpielTextContextColumns($db);
		}

		$fromTable = 'spiel_text';
		$columns = 'id, aktion AS actiontype, nachricht, competition_type, competition_phase';
		if (class_exists('LivetickerTextContextService')
				&& LivetickerTextContextService::schemaAvailable($db)) {
			$columns .= ', context_hard, context_soft, variant_group, length_type, intensity, selection_weight, context_version';
		}
		$whereCondition = "`active`=1 AND (aktion = 'Auswechslung' OR aktion = 'Schlusspfiff nach Entscheidungstor')";

		$result = $db->querySelect($columns, $fromTable, $whereCondition);
		while ($text = $result->fetch_array()) {
			$key = isset($text['actiontype']) ? trim((string) $text['actiontype']) : '';
			if (!strlen($key)) {
				continue;
			}
			if (!isset($this->_textRowsByAction[$key])) {
				$this->_textRowsByAction[$key] = array();
			}
			$this->_textRowsByAction[$key][] = $text;
		}
		$result->free();
	}

	/**
	 * @see ISimulatorObserver::onSubstitution()
	 */
	public function onSubstitution(SimulationMatch $match, SimulationSubstitution $substitution) {
		// {sp1} must be player leaving the pitch, {sp2} player coming in.
		$this->_createMessage($match, 'Auswechslung', array($substitution->playerOut->name, $substitution->playerIn->name),
			($substitution->playerIn->team->id == $match->homeTeam->id));
	}

	private function _createMessage($match, $messageType, $playerNames = null, $isHomeActive = TRUE) {

		if (!isset($this->_textRowsByAction[$messageType])) {
			return;
		}

		if (class_exists('CompetitionContextService')) {
			$ctx = CompetitionContextService::contextFromSimulationMatch($match);
			$candidateIds = CompetitionContextService::selectMessageIdsWithFallback(
				$this->_textRowsByAction[$messageType],
				$ctx['competition_type'],
				$ctx['phase']
			);
		} else {
			$candidateIds = array();
			foreach ($this->_textRowsByAction[$messageType] as $row) {
				$candidateIds[] = (int) $row['id'];
			}
		}
		if (!count($candidateIds)) {
			return;
		}
		$candidateWeights = array();
		if (class_exists('LivetickerTextContextService')) {
			$selection = LivetickerTextContextService::selectCandidates(
				$match, $messageType, $this->_textRowsByAction[$messageType], $candidateIds, $isHomeActive,
				is_array($playerNames) ? $playerNames : array()
			);
			if (!empty($selection['ids'])) {
				$candidateIds = $selection['ids'];
				$candidateWeights = isset($selection['weights']) ? $selection['weights'] : array();
			} else {
				return;
			}
		}
		$messageId = count($candidateWeights)
			? (int) SimulationHelper::selectItemFromProbabilities($candidateWeights)
			: (int) $candidateIds[SimulationHelper::getMagicNumber(0, count($candidateIds) - 1)];

		$players = '';
		if ($playerNames != null) {
			$players = implode(';', $playerNames);
		}

		$columns['match_id'] = $match->id;
		$columns['minute'] = $match->minute;
		$columns['message_id'] = $messageId;
		$columns['playernames'] = $players;
		$columns['active_home'] = $isHomeActive;
		$columns['goals'] = $match->homeTeam->getGoals() . ':' . $match->guestTeam->getGoals();

		$this->_db->queryInsert($columns, 'youth_matchreport');
	}

	public function onMatchCompleted(SimulationMatch $match) {
		if (!empty($match->endedByLateDeciderWhistle)) {
			$this->_createMessage($match, 'Schlusspfiff nach Entscheidungstor', null, TRUE);
		}
	}

	public function onBeforeMatchStarts(SimulationMatch $match) {
	}

}
