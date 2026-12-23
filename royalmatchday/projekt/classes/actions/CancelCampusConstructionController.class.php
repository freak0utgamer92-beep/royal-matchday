<?php

/**
 * Bricht einen noch laufenden Campus-Bauauftrag nach den zentralen Regeln ab.
 */
class CancelCampusConstructionController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		$teamId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		if ($teamId < 1) {
			throw new Exception(getMessage('feature_requires_team'));
		}
		if (CampusCenterService::ready($this->_db)) {
            CampusCenterService::requirePost();
            CampusCenterProjects::change($this->_websoccer,$this->_db,$teamId,(int)$this->_websoccer->getUser()->id,'cancel',(int)$parameters['id']);
            return null;
        }
		$result = CampusConstructionService::cancelConstruction(
			$this->_websoccer,
			$this->_db,
			$teamId,
			(int) $parameters['id']
		);
		$this->_websoccer->addFrontMessage(new FrontMessage(
			MESSAGE_TYPE_SUCCESS,
			getMessage(
				'stadiumenvironment_cancel_success',
				array(
					(int) $result['refund_percent'],
					number_format((int) $result['refund'], 0, ',', ' '),
					getConfig('game_currency', '€')
				)
			),
			''
		));
		return null;
	}
}

?>
