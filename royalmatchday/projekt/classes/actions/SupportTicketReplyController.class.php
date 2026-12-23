<?php

class SupportTicketReplyController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		SupportHelpService::checkCsrf();
		SupportHelpService::consumeFormNonce('reply');
		$user = $this->_websoccer->getUser();
		$userId = (int) $user->id;
		if ($userId < 1) {
			throw new Exception($this->_i18n->getMessage('error_access_denied'));
		}

		$ticketId = (int) ($parameters['ticket_id'] ?? 0);
		if ($ticketId < 1) {
			throw new Exception($this->_i18n->getMessage('error_invalid_page'));
		}

		$upload = SupportHelpService::upload('support_attachment');

		SupportTicketDataService::userReply(
			$this->_db,
			$this->_websoccer,
			$this->_i18n,
			$ticketId,
			$userId,
			(string) ($parameters['body'] ?? ''),
			'',
			$upload
		);

		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
			$this->_i18n->getMessage('support_ticket_reply_sent'), ''));

		$this->_websoccer->addContextParameter('support_ticket_detail_id', $ticketId);
		$_REQUEST['id'] = (string) $ticketId;
		$_GET['id'] = (string) $ticketId;
		$_POST['id'] = (string) $ticketId;
		$_REQUEST['page'] = 'support-ticket-detail';
		return 'support-ticket-detail';
	}
}
