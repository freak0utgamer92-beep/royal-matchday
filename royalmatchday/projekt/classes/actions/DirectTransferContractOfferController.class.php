<?php
class DirectTransferContractOfferController implements IActionController {
	private $_i18n; private $_websoccer; private $_db;
	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) { $this->_i18n=$i18n; $this->_websoccer=$websoccer; $this->_db=$db; }
	public function executeAction($parameters) {
		TransferNegotiationService::assertRoomPost();
		$user = $this->_websoccer->getUser();
		$clubId = (int) $user->getClubId($this->_websoccer, $this->_db);
		$room = TransferNegotiationService::roomAccess($this->_db, (int) $parameters['id'], $clubId, (int) $user->id);
		if (!$room || $clubId !== (int) $room['sender_club_id']) {
			throw new BusinessRuleException('Dieses Angebot gehört nicht zu deinem aktuell verwalteten Verein.');
		}
		$terms = array();
		foreach (array('matches','salary','goal_bonus','appearance_bonus','assist_bonus','title_bonus','clean_sheet_bonus','release_clause') as $key) {
			$value = (string) $this->_websoccer->getRequestParameter('contract_' . $key);
			if (!preg_match('/^(?:[0-9]+|[0-9]{1,3}(?:[. ][0-9]{3})+)?$/D',$value)) {
				throw new BusinessRuleException('Bitte verwende ganze, nicht negative Beträge.');
			}
			$terms[$key] = StringUtil::digitsOnlyInt($value);
			if ($terms[$key] > 2147483647) throw new BusinessRuleException('Der Betrag überschreitet den zulässigen Höchstwert.');
		}
		if ($terms['matches'] < 1 || $terms['matches'] > 6 || $terms['salary'] < 1) { throw new Exception(getMessage('validationerror_number_between', array('1','6'))); }
		TeamsDataService::validateWhetherTeamHasEnoughBudgetForSalaryBid($this->_websoccer, $this->_db, $this->_i18n, $clubId, $terms['salary']);
		$result = TransferNegotiationService::submitPlayerContract($this->_websoccer, $this->_db, (int) $parameters['id'], (int) $user->id, $terms,
			(string) $this->_websoccer->getRequestParameter('player_revision'),
			(string) $this->_websoccer->getRequestParameter('club_revision'));
		$this->_websoccer->addFrontMessage(new FrontMessage($result['accepted'] ? MESSAGE_TYPE_SUCCESS : MESSAGE_TYPE_INFO, $result['accepted'] ? 'Vertrag angenommen' : 'Nachbesserung gewünscht', $result['text']));
		return null;
	}
}

