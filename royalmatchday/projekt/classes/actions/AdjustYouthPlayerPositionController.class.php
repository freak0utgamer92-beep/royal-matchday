<?php
/******************************************************
 * Adjusts youth player side positions (same rules as professional squad).
 ******************************************************/

class AdjustYouthPlayerPositionController implements IActionController {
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

		if (!class_exists('YouthPlayersDataService')) {
			throw new Exception(getMessage('error_page_not_found'));
		}
		YouthPlayersDataService::ensureSchema($this->_db);
		$player = YouthPlayersDataService::getYouthPlayerById($this->_websoccer, $this->_db, $this->_i18n, $playerId);
		$teamId = (int) ($player['team_id'] ?? 0);
		if ($teamId !== $userClubId) {
			throw new Exception(getMessage('myteam_position_adjust_err_not_own_player'));
		}

		$onMarket = ((int) ($player['transfer_fee'] ?? 0) > 0)
			|| ((string) ($player['loan_market_enabled'] ?? '0') === '1');
		if ($onMarket) {
			throw new Exception(getMessage('myteam_position_adjust_player_on_market'));
		}

		$slots = array(
			trim((string) ($player['position_main'] ?? '')),
			trim((string) ($player['position_second'] ?? '')),
			trim((string) ($player['position_third'] ?? '')),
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
		$playerRow = array(
			'id' => $playerId,
			'position_main' => $newMain,
			'position_second' => $newSecond,
			'position_third' => $newThird,
		);
		$newGroup = YouthPlayersDataService::youthCoarsePositionGroupFromMain($newMain);

		$this->_db->queryUpdate(
			array(
				'position' => (string) $newGroup,
				'position_main' => $newMain,
				'position_second' => $newSecond,
				'position_third' => $newThird,
			),
			'youthplayer',
			'id = %d AND team_id = %d',
			array($playerId, $teamId)
		);

		YouthPlayersDataService::syncYouthCoarsePositionFromFine($this->_db, $playerRow, true);

		$this->_websoccer->addFrontMessage(new FrontMessage(
			MESSAGE_TYPE_SUCCESS,
			getMessage('myteam_position_adjust_success_title'),
			getMessage('myteam_position_adjust_success_body')
		));

		$returnPage = trim((string) ($parameters['return'] ?? ''));
		if ($returnPage === '') {
			$returnPage = 'youth-team';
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
}

?>
