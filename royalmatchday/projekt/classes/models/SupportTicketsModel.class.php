<?php

class SupportTicketsModel implements IModel {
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

		$cat = $this->_websoccer->getRequestParameter('st_cat');
		$filterCat = ($cat !== null && strlen($cat) && $cat !== 'alle') ? $cat : null;
		$filterStatus = strtolower(trim((string) $this->_websoccer->getRequestParameter('st_status')));
		if (!in_array($filterStatus, array('alle', 'offen', 'in_bearbeitung', 'beantwortet', 'geschlossen'), true)) {
			$filterStatus = 'alle';
		}
		$filterArea = SupportTicketDataService::normalizeSupportArea($this->_websoccer->getRequestParameter('st_area'));
		$areaParam = trim((string) $this->_websoccer->getRequestParameter('st_area'));
		if ($areaParam === '' || $areaParam === 'alle') {
			$filterArea = 'alle';
		}

		$rows = SupportTicketDataService::listTicketsForUser($this->_db, $userId);
		$allRows = $rows;
		$read = array_column(SupportHelpService::db($this->_db,"SELECT T.id,COALESCE(R.archived,0) AS archived,
			COALESCE(R.staff_message,0) < COALESCE(MAX(M.id),0) AS unread
			FROM support_ticket T LEFT JOIN rmd_support_read R ON R.ticket_id=T.id
			LEFT JOIN support_ticket_message M ON M.ticket_id=T.id AND M.is_staff=1 AND M.is_internal=0
			WHERE T.user_id=? GROUP BY T.id,R.archived,R.staff_message",[$userId]),null,'id');
		$search = mb_substr(trim((string)$this->_websoccer->getRequestParameter('q')),0,100);
		$priority = (string)$this->_websoccer->getRequestParameter('st_priority');
		$from = (string)$this->_websoccer->getRequestParameter('st_from');
		$after = preg_match('/^\d{4}-\d{2}-\d{2}$/D',$from) ? strtotime($from.' 00:00:00') : false;
		$archive = $this->_websoccer->getRequestParameter('archive') === '1';
		$tickets = array();
		foreach ($rows as $row) {
			$rowStatus = (string) ($row['status'] ?? '');
			$row['archived'] = !empty($read[$row['id']]['archived']);
			$row['unread'] = !empty($read[$row['id']]['unread']);
			if ($row['archived'] !== $archive || ($filterCat !== null && $row['category'] !== $filterCat)
				|| (in_array($priority,SupportTicketDataService::priorities(),true) && $row['priority'] !== $priority)
				|| ($after && $row['created_at'] < $after)
				|| ($search !== '' && !str_contains(mb_strtolower('RMD-'.$row['id'].' '.$row['title']),mb_strtolower($search)))) continue;
			if (!$this->matchesStatusFilter($rowStatus, $filterStatus)) {
				continue;
			}
			$rowArea = trim((string) ($row['support_area'] ?? ''));
			if ($filterArea !== 'alle' && $rowArea !== $filterArea) {
				continue;
			}
			$row['status_class'] = $this->statusCssClass($row['status']);
			$row['category_label'] = SupportTicketDataService::resolveCategoryLabel($this->_db, $row['category']);
			$row['support_area_label'] = $rowArea !== '' ? SupportTicketDataService::supportAreaLabel($rowArea) : $row['category_label'];
			$row['support_subcategory'] = trim((string) ($row['support_subcategory'] ?? '')) !== '' ? (string) $row['support_subcategory'] : $row['title'];
			$row['status_label'] = $this->_i18n->getMessage('support_ticket_status_' . $row['status']);
			$row['context'] = SupportTicketDataService::decodeTicketContext($row);
			$row['team_name'] = $this->resolveTeamName((int) ($row['team_id'] ?? 0));
			$tickets[] = $row;
		}

		usort($tickets,static fn($first,$second)=>$second['unread'] <=> $first['unread']);
		$pages = max(1,(int)ceil(count($tickets)/20));
		$page = max(1,min($pages,(int)$this->_websoccer->getRequestParameter('pg')));
		$tickets = array_slice($tickets,($page-1)*20,20);
		$query = http_build_query(['q'=>$search,'st_cat'=>$filterCat,'st_area'=>$filterArea,
			'st_status'=>$filterStatus,'st_priority'=>$priority,'st_from'=>$from,'archive'=>$archive?'1':'0']);
		$cats = array('alle' => $this->_i18n->getMessage('support_ticket_filter_all'));
		foreach (SupportTicketDataService::categoryOptions($this->_db) as $c => $label) {
			$cats[$c] = $label;
		}

		return array(
			'st_tickets' => $tickets,
			'st_search' => $search,
			'st_pages' => $pages,
			'st_page' => $page,
			'st_query' => $query,
			'st_priority' => $priority,
			'st_priorities' => SupportTicketDataService::priorities(),
			'st_from' => $from,
			'st_archive' => $archive,
			'st_unread' => count(array_filter($read,static fn($row)=>!empty($row['unread']))),
			'st_ticket_summary' => $this->buildSummary($allRows),
			'st_filter_cat' => ($filterCat === null) ? 'alle' : $filterCat,
			'st_filter_status' => $filterStatus,
			'st_filter_area' => $filterArea,
			'st_categories_tabs' => $cats,
			'st_support_areas' => SupportTicketDataService::supportAreas(),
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

	private function matchesStatusFilter($status, $filterStatus) {
		if ($filterStatus === 'alle') {
			return true;
		}
		if ($filterStatus === 'in_bearbeitung') {
			return $status === SupportTicketDataService::STATUS_IN_BEARBEITUNG || $status === SupportTicketDataService::STATUS_RUECKFRAGE;
		}
		if ($filterStatus === 'geschlossen') {
			return $status === SupportTicketDataService::STATUS_GESCHLOSSEN || $status === SupportTicketDataService::STATUS_ABGELEHNT;
		}
		return $status === $filterStatus;
	}

	private function buildSummary(array $rows) {
		$out = array('offen' => 0, 'in_bearbeitung' => 0, 'beantwortet' => 0, 'geschlossen' => 0);
		foreach ($rows as $row) {
			$status = (string) ($row['status'] ?? '');
			if ($status === SupportTicketDataService::STATUS_OFFEN) {
				$out['offen']++;
			} elseif ($status === SupportTicketDataService::STATUS_IN_BEARBEITUNG || $status === SupportTicketDataService::STATUS_RUECKFRAGE) {
				$out['in_bearbeitung']++;
			} elseif ($status === SupportTicketDataService::STATUS_BEANTWORTET) {
				$out['beantwortet']++;
			} elseif ($status === SupportTicketDataService::STATUS_GESCHLOSSEN || $status === SupportTicketDataService::STATUS_ABGELEHNT) {
				$out['geschlossen']++;
			}
		}
		$out['gesamt'] = count($rows);
		return $out;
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
