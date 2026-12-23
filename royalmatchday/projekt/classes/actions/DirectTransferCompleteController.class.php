<?php
class DirectTransferCompleteController implements IActionController {
	private $_websoccer; private $_db;
	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) { $this->_websoccer=$websoccer; $this->_db=$db; }
	public function executeAction($parameters) {
		TransferNegotiationService::assertRoomPost();
		if ($this->_websoccer->getRequestParameter('fmpad_reviewed') !== '1') {
			throw new BusinessRuleException('Bitte bestätige, dass du die vereinbarten Konditionen geprüft hast.');
		}
		$user = $this->_websoccer->getUser();
		$clubId = (int) $user->getClubId($this->_websoccer, $this->_db);
		$room = TransferNegotiationService::roomAccess($this->_db, (int) $parameters['id'], $clubId, (int) $user->id);
		if (!$room || $clubId !== (int) $room['sender_club_id']) {
			throw new BusinessRuleException('Dieses Angebot gehört nicht zu deinem aktuell verwalteten Verein.');
		}
		$status = TransferNegotiationService::complete($this->_websoccer, $this->_db, (int) $parameters['id'], (int) $this->_websoccer->getUser()->id,
			(string) $this->_websoccer->getRequestParameter('club_revision'),
			(string) $this->_websoccer->getRequestParameter('player_revision'));
		if (!$status) { throw new Exception('Der Transfer konnte nicht abgeschlossen werden.'); }
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, 'Einigung erzielt', $status === 'admin_pending' ? 'Der Transfer wartet auf die Adminfreigabe.' : 'Der Transfer wurde abgeschlossen.'));
		// Keep rendering through the already registered negotiation page. Newly
		// added page IDs are unknown to installations whose module cache has not
		// been rebuilt yet. TransferNegotiationModel detects the persisted hype
		// result and renders the presentation on this stable route.
		if ($status === 'completed') {
			if (class_exists('PageDiagnosticsHelper') && method_exists('PageDiagnosticsHelper', 'stashFrontMessagesForRedirect')) {
				PageDiagnosticsHelper::stashFrontMessagesForRedirect($this->_websoccer);
			}
			$url = $this->_websoccer->getInternalUrl('transfer-negotiation', 'offer_id=' . (int)$parameters['id'] . '&completed=1'
				. ($this->_websoccer->getRequestParameter('fmpad_room') === '1' ? '&fmpad_room=1' : ''));
			while (ob_get_level() > 0) { ob_end_clean(); }
			if (!headers_sent()) {
				header('Location: ' . $url, true, 303);
				exit;
			}
			return 'transfer-negotiation';
		}
		return null;
	}
}
