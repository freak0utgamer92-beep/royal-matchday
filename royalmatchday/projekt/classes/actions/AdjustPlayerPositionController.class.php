<?php
/******************************************************
 * Adjusts player side positions in my squad.
 ******************************************************/

class AdjustPlayerPositionController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		$user = $this->_websoccer->getUser();
		$userClubId = (int) $user->getClubId($this->_websoccer, $this->_db);
		if ($userClubId < 1) {
			throw new Exception(getMessage('feature_requires_team'));
		}

		$playerId = isset($parameters['id']) ? (int) $parameters['id'] : 0;
		$dir = strtolower(trim((string) ($parameters['dir'] ?? '')));
		if ($playerId < 1 || $dir === '') {
			throw new Exception(getMessage('myteam_position_adjust_invalid_direction'));
		}

		$map = $this->_mapDirection($dir);
		if (!$map) {
			throw new Exception(getMessage('myteam_position_adjust_invalid_direction'));
		}
		$source = $map['source'];
		$target = $map['target'];

		$player = PlayersDataService::getPlayerById($this->_websoccer, $this->_db, $playerId);
		$teamId = (int) ($player['team_id'] ?? 0);
		if (!class_exists('ReserveTeamsDataService') || !ReserveTeamsDataService::isClubInUserStructure($this->_db, $userClubId, $teamId)) {
			throw new Exception(getMessage('myteam_position_adjust_err_not_own_player'));
		}
		if ((int) ($player['player_transfermarket'] ?? 0) === 1) {
			throw new Exception(getMessage('myteam_position_adjust_player_on_market'));
		}
		if ((int) ($player['lending_owner_id'] ?? 0) > 0) {
			throw new Exception(getMessage('myteam_position_adjust_player_on_loan'));
		}

		$slots = array(
			trim((string) ($player['player_position_main'] ?? '')),
			trim((string) ($player['player_position_second'] ?? '')),
			trim((string) ($player['player_position_third'] ?? ''))
		);
		$foundSource = false;
		foreach ($slots as $idx => $pos) {
			if (SimulationHelper::arePositionsEquivalent($pos, $source)) {
				$slots[$idx] = $target;
				$foundSource = true;
			}
		}
		if (!$foundSource) {
			throw new ApplicationValidationException(getMessage('myteam_position_adjust_source_missing'));
		}

		$slots = $this->_deduplicateSlots($slots);
		if (!isset($slots[0]) || $slots[0] === '') {
			throw new Exception(getMessage('myteam_position_adjust_invalid_result'));
		}
		$newMain = $slots[0];
		$newSecond = $slots[1] ?? '';
		$newThird = $slots[2] ?? '';
		$newPositionGroup = $this->_positionGroupByMain($newMain);

		$this->_db->queryUpdate(
			array(
				'position' => $newPositionGroup,
				'position_main' => $newMain,
				'position_second' => $newSecond,
				'position_third' => $newThird
			),
			'spieler',
			'id = %d AND verein_id = %d',
			array($playerId, $teamId)
		);

		$this->_websoccer->addFrontMessage(new FrontMessage(
			MESSAGE_TYPE_SUCCESS,
			getMessage('myteam_position_adjust_success_title'),
			getMessage('myteam_position_adjust_success_body')
		));

		$returnPage = trim((string) ($parameters['return'] ?? ''));
		if ($returnPage === '' && class_exists('ReserveTeamsDataService')) {
			$returnPage = ReserveTeamsDataService::getReturnPageForPlayerClub($this->_db, $userClubId, $teamId);
		}
		if ($returnPage === '') {
			$returnPage = 'myteam';
		}
		return $returnPage;
	}

	private function _mapDirection($dir) {
		$map = array(
			'lv_to_lm' => array('source' => 'LV', 'target' => 'LM'),
			'lm_to_lv' => array('source' => 'LM', 'target' => 'LV'),
			'la_to_lm' => array('source' => 'LA', 'target' => 'LM'),
			'lm_to_la' => array('source' => 'LM', 'target' => 'LA'),
			'rv_to_rm' => array('source' => 'RV', 'target' => 'RM'),
			'rm_to_rv' => array('source' => 'RM', 'target' => 'RV'),
			'ra_to_rm' => array('source' => 'RA', 'target' => 'RM'),
			'rm_to_ra' => array('source' => 'RM', 'target' => 'RA'),
		);
		return $map[$dir] ?? null;
	}

	private function _normalizePositionCode($pos) {
		$p = strtoupper(trim((string) $pos));
		if ($p === 'LA') {
			return 'LS';
		}
		if ($p === 'RA') {
			return 'RS';
		}
		return $p;
	}

	private function _deduplicateSlots(array $slots) {
		$out = array();
		foreach ($slots as $pos) {
			$pos = $this->_normalizePositionCode($pos);
			if ($pos === '') {
				continue;
			}
			if (!in_array($pos, $out, true)) {
				$out[] = $pos;
			}
			if (count($out) >= 3) {
				break;
			}
		}
		while (count($out) < 3) {
			$out[] = '';
		}
		return $out;
	}

	private function _positionGroupByMain($mainPos) {
		$map = SimulationHelper::getPositionsMapping();
		return $map[$mainPos] ?? 'Mittelfeld';
	}

}

?>
