<?php

class SupportTicketDetailModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return TRUE;
	}

	public function getTemplateParameters() {
		SupportTicketDataService::ensureSchema($this->_db);
		$user = $this->_websoccer->getUser();
		$userId = (int) $user->id;
		if ($userId < 1) {
			throw new Exception($this->_i18n->getMessage('error_access_denied'));
		}

		$ctx = $this->_websoccer->getContextParameters();
		$ticketId = isset($ctx['support_ticket_detail_id']) ? (int) $ctx['support_ticket_detail_id'] : 0;
		if ($ticketId < 1) {
			$p = $this->_websoccer->getRequestParameter('id');
			if ($p !== null && is_numeric($p)) {
				$ticketId = (int) $p;
			}
		}
		if ($ticketId < 1) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}

		$ticket = SupportTicketDataService::getTicketRow($this->_db, $ticketId);
		if (!$ticket || (int) $ticket['user_id'] !== $userId) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}

		$rawMsgs = SupportTicketDataService::getMessagesForTicket($this->_db, $ticketId, false);
		$messages = array();
		foreach ($rawMsgs as $m) {
			$m['author_label'] = !empty($m['is_staff'])
				? $this->_i18n->getMessage('support_ticket_author_staff')
				: $this->_i18n->getMessage('support_ticket_author_you');
			$messages[] = $m;
		}

		$lastStaff = 0;
		foreach ($messages as $m) {
			if (!empty($m['is_staff'])) $lastStaff = max($lastStaff,(int)$m['id']);
		}
		if ($lastStaff) SupportHelpService::db($this->_db,'INSERT INTO rmd_support_read (ticket_id,staff_message) VALUES (?,?)
			ON DUPLICATE KEY UPDATE staff_message=GREATEST(staff_message,VALUES(staff_message))',[$ticketId,$lastStaff]);
		$read = SupportHelpService::db($this->_db,'SELECT archived FROM rmd_support_read WHERE ticket_id=?',[$ticketId])[0] ?? [];
		$case = SupportHelpService::db($this->_db,'SELECT assigned_at FROM rmd_support_case WHERE ticket_id=?',[$ticketId])[0] ?? [];
		$closed = in_array($ticket['status'], array(
			SupportTicketDataService::STATUS_GESCHLOSSEN,
			SupportTicketDataService::STATUS_ABGELEHNT,
		), true);

		$ticket['category_label'] = SupportTicketDataService::resolveCategoryLabel($this->_db, $ticket['category']);
		$ticket['status_label'] = $this->_i18n->getMessage('support_ticket_status_' . $ticket['status']);
		$ticket['priority_label'] = $this->_i18n->getMessage('support_ticket_priority_' . $ticket['priority']);
		$ticket['status_class'] = $this->statusCssClass($ticket['status']);
		$areaId = trim((string) ($ticket['support_area'] ?? ''));
		$ticket['support_area_label'] = $areaId !== '' ? SupportTicketDataService::supportAreaLabel($areaId) : $ticket['category_label'];
		$ticket['support_subcategory'] = trim((string) ($ticket['support_subcategory'] ?? '')) !== '' ? (string) $ticket['support_subcategory'] : $ticket['title'];
		$ticket['context'] = SupportTicketDataService::decodeTicketContext($ticket);
		$ticket['team_name'] = $this->resolveTeamName((int) ($ticket['team_id'] ?? 0));

		return array(
			'st_ticket' => $ticket,
			'st_messages' => $messages,
			'st_files' => SupportHelpService::attachments($this->_db,$ticketId),
			'hc_csrf' => SupportHelpService::csrf(),
			'hc_form' => SupportHelpService::formNonce('reply'),
			'st_archived' => !empty($read['archived']),
			'st_assigned_at' => $case['assigned_at'] ?? null,
			'st_can_reply' => !$closed,
			'st_ctx_root' => rtrim((string) $this->_websoccer->getConfig('context_root'), '/'),
			'showGlobalSidebar' => false,
			'showDefaultPageHeading' => false,
		);
	}

	private function statusCssClass($status) {
		switch ($status) {
			case SupportTicketDataService::STATUS_OFFEN:
				return 'st-st-offen';
			case SupportTicketDataService::STATUS_IN_BEARBEITUNG:
				return 'st-st-inbearbeitung';
			case SupportTicketDataService::STATUS_RUECKFRAGE:
				return 'st-st-rueckfrage';
			case SupportTicketDataService::STATUS_BEANTWORTET:
				return 'st-st-beantwortet';
			case SupportTicketDataService::STATUS_GESCHLOSSEN:
				return 'st-st-geschlossen';
			case SupportTicketDataService::STATUS_ABGELEHNT:
				return 'st-st-abgelehnt';
			default:
				return 'st-st-offen';
		}
	}

	private function resolveTeamName($teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return '';
		}
		$r = $this->_db->querySelect('name', 'verein', 'id = %d', $teamId, 1);
		$row = $r->fetch_array();
		$r->free();
		return (string) ($row['name'] ?? '');
	}
}
