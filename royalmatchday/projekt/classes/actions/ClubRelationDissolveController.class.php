<?php
/**
 * Requests dissolution of an accepted relation (requires other club approval).
 */
class ClubRelationDissolveController implements IActionController {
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
		ClubRelationsService::requestDissolution($this->_db, $relationId, $clubId);
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage('clubrelations_dissolve_request_success'), ''));
		return 'club-relations';
	}
}

?>
