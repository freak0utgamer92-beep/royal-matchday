<?php

class TransferRoomSuggestionInterestController implements IActionController {
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		if (!(int) getConfig('transferoffers_enabled')) throw new Exception('Direkte Transferangebote sind deaktiviert.');
		$user = $this->_websoccer->getUser();
		$clubId = (int) $user->getClubId($this->_websoccer, $this->_db);
		if ($clubId < 1) throw new Exception(getMessage('feature_requires_team'));
		if (class_exists('FederationFinanceOrderService') && FederationFinanceOrderService::isInsolvencyAdminActive($this->_db, $clubId)) {
			throw new Exception(getMessage('transfermarket_err_finanzordnung_insolvency_active'));
		}
		if (class_exists('FederationFFPService') && FederationFFPService::isTransferBlocked($this->_db, $clubId)) {
			throw new Exception(getMessage('transfermarket_err_ffp_transfer_blocked'));
		}
		if (class_exists('SportCourtDataService') && SportCourtDataService::isTransferBlocked($this->_db, $clubId)) {
			throw new Exception(getMessage('transfermarket_err_sportcourt_transfer_blocked'));
		}
		$offerId = AiTransferRoomService::acceptSuggestionAsOffer(
			$this->_websoccer, $this->_db, (int) $parameters['id'], $clubId, (int) $user->id
		);
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, 'TransferRoom',
			'Schön, dass Sie den TransferRoom-Vorschlag angenommen haben. Die Konditionen wurden 1:1 als offizielles Transferangebot übernommen.'));
		$url = $this->_websoccer->getInternalUrl('transfer-negotiation', 'offer_id=' . (int) $offerId);
		if (!headers_sent()) {
			header('Location: ' . $url, true, 303);
			exit;
		}
		return 'transfer-negotiation';
	}
}

?>
