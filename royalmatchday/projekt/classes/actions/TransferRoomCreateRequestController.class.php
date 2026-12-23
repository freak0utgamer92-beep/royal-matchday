<?php
class TransferRoomCreateRequestController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		if (!getConfig('transferroom_enabled')) {
			return null;
		}
		if (!class_exists('AiTransferRoomService')) {
			require_once dirname(__FILE__) . '/../services/AiTransferRoomService.class.php';
		}

		$user = $this->_websoccer->getUser();
		$clubId = (int) $user->getClubId($this->_websoccer, $this->_db);
		if ($clubId < 1) {
			throw new DomainException(getMessage('feature_requires_team'));
		}

		$positionKey = trim((string) ($parameters['position'] ?? ''));
		$positions = array(
			'goalkeeper' => array('T', 'Torwart', 'T'),
			'center_back' => array('ABW', 'Innenverteidiger', 'IV'),
			'full_back' => array('ABW', 'Außenverteidiger', 'LV,RV'),
			'midfield' => array('MID', 'Mittelfeldspieler', 'DM,ZM,OM'),
			'wing' => array('MID', 'Flügelspieler', 'LM,RM,LS,RS'),
			'striker' => array('STU', 'Stürmer', 'MS'),
		);
		if (!isset($positions[$positionKey])) {
			throw new InvalidArgumentException('Bitte eine gesuchte Position auswählen.');
		}

		$transferType = trim((string) ($parameters['transfer_type'] ?? ''));
		if (!in_array($transferType, array('buy', 'loan', 'loan_or_buy', 'loan_with_option'), true)) {
			throw new InvalidArgumentException('Bitte eine Transferart auswählen.');
		}

		$strengthMin = max(0, min(99, (int) ($parameters['strength_min'] ?? 0)));
		$strengthMax = max(0, min(99, (int) ($parameters['strength_max'] ?? 0)));
		$ageMin = max(0, min(50, (int) ($parameters['age_min'] ?? 0)));
		$ageMax = max(0, min(50, (int) ($parameters['age_max'] ?? 0)));
		if ($strengthMin > 0 && $strengthMax > 0 && $strengthMin > $strengthMax) {
			throw new InvalidArgumentException('Die minimale Stärke darf nicht über der maximalen Stärke liegen.');
		}
		if ($ageMin > 0 && $ageMax > 0 && $ageMin > $ageMax) {
			throw new InvalidArgumentException('Das Mindestalter darf nicht über dem Höchstalter liegen.');
		}

		$durationDays = max(1, min(30, (int) ($parameters['deadline_days'] ?? 3)));
		$budget = (int) preg_replace('/[^0-9]/', '', (string) ($parameters['budget_max'] ?? '0'));
		$userId = isset($user->id) ? (int) $user->id : 0;
		AiTransferRoomService::createManagerRequest($this->_db, $clubId, $userId, array(
			'position_group' => $positions[$positionKey][0],
			'position_label' => $positions[$positionKey][1],
			'position_codes' => $positions[$positionKey][2],
			'transfer_type' => $transferType,
			'budget_max' => $budget,
			'strength_min' => $strengthMin,
			'strength_max' => $strengthMax,
			'age_min' => $ageMin,
			'age_max' => $ageMax,
			'nationality' => (string) ($parameters['nationality'] ?? ''),
			'play_style' => (string) ($parameters['play_style'] ?? ''),
			'duration_hours' => $durationDays * 24,
		));

		$this->_websoccer->addFrontMessage(new FrontMessage(
			MESSAGE_TYPE_SUCCESS,
			'TransferRoom',
			'Das Transfergesuch wurde veröffentlicht.'
		));
		return 'transferroom';
	}
}
?>
