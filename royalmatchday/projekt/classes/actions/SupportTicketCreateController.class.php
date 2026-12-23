<?php

class SupportTicketCreateController implements IActionController {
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
		SupportHelpService::consumeFormNonce('create');
		$user = $this->_websoccer->getUser();
		$userId = (int) $user->id;
		if ($userId < 1) {
			throw new Exception($this->_i18n->getMessage('error_access_denied'));
		}

		$teamId = (int) $user->getClubId($this->_websoccer, $this->_db);
		$ligaId = 0;
		if ($teamId > 0) {
			$r = $this->_db->querySelect('liga_id', 'verein', 'id = %d', array($teamId), 1);
			$row = $r->fetch_array();
			$r->free();
			if ($row) {
				$ligaId = (int) ($row['liga_id'] ?? 0);
			}
		}

		$origin = ($_POST['include_context'] ?? '') === '1'
			? SupportHelpService::origin($_POST['source'] ?? '',$_POST['object'] ?? 0) : null;
		$area = strtolower(trim((string)($parameters['support_area'] ?? '')));
		if (!isset(SupportTicketDataService::supportAreas()[$area])) {
			throw new ApplicationValidationException('Bitte wähle den Bereich deiner Anfrage.');
		}
		$subcategory = trim((string)($parameters['support_subcategory'] ?? ''));
		if ($subcategory !== '' && !in_array($subcategory,SupportTicketDataService::supportAreas()[$area]['subcategories'],true)) {
			throw new ApplicationValidationException('Bitte wähle eine passende Unterkategorie.');
		}
		$upload = SupportHelpService::upload('support_screenshot');
		$impact = SupportHelpService::IMPACT[(string)($_POST['urgency'] ?? 'normal')] ?? SupportHelpService::IMPACT['normal'];

		$data = array(
			'user_id' => $userId,
			'team_id' => $teamId,
			'liga_id' => $ligaId,
			'category' => $parameters['category'] ?? '',
			'support_area' => $area,
			'support_subcategory' => $subcategory,
			'subcategory_optional' => true,
			'title' => $parameters['title'] ?? '',
			'urgency_hint' => $impact,
			'impacted_now' => !empty($parameters['impacted_now']) ? 1 : 0,
			'description' => $parameters['description'] ?? '',
			'area' => $parameters['bug_area'] ?? '',
			'bug_what' => $parameters['bug_what'] ?? '',
			'bug_expected' => $parameters['bug_expected'] ?? '',
			'context_player_name' => $parameters['context_player_name'] ?? '',
			'context_position' => $parameters['context_position'] ?? '',
			'context_birthdate' => $parameters['context_birthdate'] ?? '',
			'context_source' => $parameters['context_source'] ?? '',
			'context_match_minute' => $parameters['context_match_minute'] ?? '',
			'context_event' => $parameters['context_event'] ?? '',
			'context_entity' => $parameters['context_entity'] ?? '',
			'context_amount' => $parameters['context_amount'] ?? '',
			'match_id' => ($origin['page'] ?? '') === 'match' ? $origin['object'] : (int)($parameters['match_id'] ?? 0),
			'player_id' => ($origin['page'] ?? '') === 'player' ? $origin['object'] : (int)($parameters['player_id'] ?? 0),
			'page_identifier' => $origin['page'] ?? '',
			'origin_id' => $origin['object'] ?? 0,
			'private_upload' => $upload,
		);

		$ticketId = SupportTicketDataService::createTicket($this->_websoccer, $this->_db, $data);

		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
			$this->_i18n->getMessage('support_ticket_created_ok', array((string) $ticketId)), ''));

		$this->_websoccer->addContextParameter('support_ticket_detail_id', (int) $ticketId);
		$_REQUEST['id'] = (string) $ticketId;
		$_GET['id'] = (string) $ticketId;
		$_POST['id'] = (string) $ticketId;
		$_REQUEST['page'] = 'support-ticket-detail';
		return 'support-ticket-detail';
	}

}
