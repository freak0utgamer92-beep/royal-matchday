<?php
/**
 * Accepts or rejects incoming partner/derby requests.
 */
class ClubRelationRespondController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		ClubCultureService::requirePost();
		$user = $this->_websoccer->getUser();
		$clubId = (int) $user->getClubId($this->_websoccer, $this->_db);
		if ($clubId < 1) {
			throw new Exception(getMessage('error_action_required_team'));
		}
		$relationId = (int) ($parameters['relation_id'] ?? 0);
		$decision = (string) ($parameters['decision'] ?? 'reject');
		$requestKind = (string) ($parameters['request_kind'] ?? 'create');
		if (!in_array($decision,['accept','reject'],true)) throw new RuntimeException('Ungültige Entscheidung.');
		FanCenterService::atomic($this->_db, fn()=>ClubRelationsService::respondRelation($this->_db, $relationId, $clubId, $decision));
		if ($requestKind === 'dissolve') {
			$msg = ($decision === 'accept') ? 'clubrelations_dissolve_accept_success' : 'clubrelations_dissolve_reject_success';
		} else {
			$msg = ($decision === 'accept') ? 'clubrelations_accept_success' : 'clubrelations_reject_success';
		}
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage($msg), ''));
		$_REQUEST['tab'] = 'requests';
		$_GET['tab'] = 'requests';
		return 'club-relations';
	}
}

?>
