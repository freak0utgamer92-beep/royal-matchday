<?php
class BuildYouthCampController implements IActionController {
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
		$teamId = $user->getClubId($this->_websoccer, $this->_db);
		if ($teamId < 1) {
			throw new Exception(getMessage("feature_requires_team"));
		}

		YouthCampDataService::ensureSchema($this->_db);
		YouthCampDataService::processAutomation($this->_websoccer, $this->_db);

		$campId = (int) ($parameters['campid'] ?? 0);
		$resCamp = $this->_db->querySelect('*', 'youthcamp', "id = %d AND active = '1'", $campId, 1);
		$camp = $resCamp->fetch_array();
		$resCamp->free();
		if (!$camp) {
			throw new Exception(getMessage("youthcamp_err_invalidcamp"));
		}
		YouthAcademyDataService::ensureSchema($this->_db);
		$academy = YouthAcademyDataService::getAcademy($this->_db, $teamId);
		if ((int) ($camp['academy_level_required'] ?? 1) > (int) $academy['level']) {
			throw new Exception('Für diesen Scoutingstandort ist eine höhere Akademiestufe erforderlich.');
		}

		$configuredMax = max(1, (int) getConfig('youth_academy_max_locations', 5));
		$levelLimits = array(1 => min(1, $configuredMax), 2 => min(3, $configuredMax), 3 => $configuredMax);
		$maxCamps = $levelLimits[(int) $academy['level']];
		$currentCount = YouthCampDataService::countActiveOrBuildingCamps($this->_db, $teamId);
		if ($currentCount >= $maxCamps) {
			throw new Exception(getMessage("youthcamp_err_max_active", $maxCamps));
		}
		if (YouthCampDataService::hasCampInstance($this->_db, $teamId, $campId)) {
			throw new Exception(getMessage("youthcamp_err_already_built"));
		}

		$buildCost = max(0, (int) ($camp['build_cost'] ?? 0));
		if ($buildCost > 0) {
			BankAccountDataService::debitAmount($this->_websoccer, $this->_db, $teamId, $buildCost, 'youthcamp_build_cost_subject', (string) $camp['name']);
		}

		$now = getNowAsTimestamp();
		$rawBuildDays = getConfig('youth_camp_build_days');
		$buildDays = is_numeric($rawBuildDays) ? (int) $rawBuildDays : 14;
		$buildDays = max(0, $buildDays);
		$buildEnd = $now + $buildDays * 24 * 3600;
		$initialStatus = ($buildDays === 0) ? 'active' : 'building';
		$initialLastCostTs = ($buildDays === 0) ? $now : 0;
		$initialLastGenerationTs = ($buildDays === 0) ? $now : 0;
		$this->_db->queryInsert(array(
			'team_id' => $teamId,
			'camp_id' => $campId,
			'status' => $initialStatus,
			'build_start_ts' => $now,
			'build_end_ts' => $buildEnd,
			'last_cost_ts' => $initialLastCostTs,
			'last_generation_ts' => $initialLastGenerationTs,
			'closed_ts' => 0
		), 'youthcamp_team');

		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage("youthcamp_build_success"), ""));
		return (($parameters['returnpage'] ?? '') === 'youth-academy') ? 'youth-academy' : 'youth-camp';
	}
}

?>
