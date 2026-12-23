<?php
/**
 * Creates or updates a user's fanclub for his club.
 */
class CreateFanclubController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		throw new BusinessRuleException('Fanclubs entstehen eigenständig in der Spielwelt.');
	}
}

?>
