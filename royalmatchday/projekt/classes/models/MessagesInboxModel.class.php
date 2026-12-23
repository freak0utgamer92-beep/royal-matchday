<?php
/******************************************************

  This file is part of OpenWebSoccer-Sim.

  OpenWebSoccer-Sim is free software: you can redistribute it
  and/or modify it under the terms of the
  GNU Lesser General Public License
  as published by the Free Software Foundation, either version 3 of
  the License, or any later version.

  OpenWebSoccer-Sim is distributed in the hope that it will be
  useful, but WITHOUT ANY WARRANTY; without even the implied
  warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
  See the GNU Lesser General Public License for more details.

  You should have received a copy of the GNU Lesser General Public
  License along with OpenWebSoccer-Sim.
  If not, see <http://www.gnu.org/licenses/>.

******************************************************/

/**
 * @author Ingo Hofmann
 */
class MessagesInboxModel implements IModel {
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
		if (!headers_sent()) header('Cache-Control: private, no-store');
		$tab = (string) $this->_websoccer->getRequestParameter('tab');
		if ($tab === 'outbox') {
			return $this->_getOutboxParameters();
		}

		// One idempotent catch-up mail keeps existing worlds informed after the
		// new communication hub is installed. It is created only when the inbox
		// is opened and never while looking at sent messages.
		try {
			MessagesDataService::backfillCurrentSeasonMessages($this->_websoccer, $this->_db);
		} catch (Throwable $e) {
		}

		$filter = (string) $this->_websoccer->getRequestParameter('filter');
		$allowed = array('all', 'unread', 'read', 'important', 'action', 'federation', 'competitions', 'league', 'cup', 'sportcourt', 'transfers', 'loans', 'sponsors', 'finance', 'scouts', 'medical', 'board', 'players', 'awards', 'events', 'managers', 'fanshop', 'youth', 'interviews', 'system', 'rmdnews', 'match', 'training', 'fans', 'stadium', 'campus', 'staff', 'contracts', 'archive', 'starred', 'trash', 'misc');
		if (!in_array($filter, $allowed, true)) {
			$filter = 'all';
		}
		$sort = (string)$this->_websoccer->getRequestParameter('sort');
		if (!in_array($sort,['asc','desc','important','deadline'],true)) $sort='desc';
		$sortNewest = $sort !== 'asc';
		$facets = ['sort'=>$sort];
		$state = (string)$this->_websoccer->getRequestParameter('state');
		if (in_array($state,['unread','read','important','action'],true)) $facets['state']=$state;
		foreach (['after','before'] as $boundary) {
			$date = (string)$this->_websoccer->getRequestParameter($boundary);
			if (preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',$date)) $facets[$boundary]=$date;
		}
		$seasons = array_column(MessagesDataService::seasonWindows($this->_db),null,'id');
		$season = (int)$this->_websoccer->getRequestParameter('season');
		if (isset($seasons[$season])) $facets['season'] = $season;
		$linkFacets = array_diff_key($facets,['sort'=>true]);

		$search = mb_substr(trim((string) $this->_websoccer->getRequestParameter('q')), 0, 100);
		$count = MessagesDataService::countInboxMessagesWithFilter($this->_websoccer, $this->_db, $filter, $search, $facets);
		$eps = getConfig('entries_per_page');
		$paginator = new Paginator($count, $eps, $this->_websoccer);
		$paginator->addParameter('filter', $filter);
		if ($search !== '') $paginator->addParameter('q', rawurlencode($search));
		$paginator->addParameter('sort', $sort);
		foreach ($linkFacets as $key=>$value) $paginator->addParameter($key,$value);

		$messages = array();
		if ($count > 0) {
			$messages = MessagesDataService::getInboxMessagesWithFilter($this->_websoccer, $this->_db, $paginator->getFirstIndex(), $eps, $filter, $sortNewest, $search, $facets);
			foreach ($messages as &$m) {
				MessagesDataService::enrichInboxMessageForUi($m);
			}
			unset($m);
		}

		$hubStats = MessagesDataService::getInboxHubStats($this->_websoccer, $this->_db);

		$clubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		$inboxClubName = '';
		$inboxClubCrest = '';
		if ($clubId > 0) {
			$team = TeamsDataService::getTeamSummaryById($this->_websoccer, $this->_db, $clubId);
			if (is_array($team) && isset($team['team_name'])) {
				$inboxClubName = (string) $team['team_name'];
				$inboxClubCrest = basename((string)($team['team_picture'] ?? ''));
			}
		}

		$userteams = array();
		$rTeams = $this->_db->querySelect('id,name', 'verein',
			"user_id = %d AND status = '1' AND nationalteam != '1' ORDER BY name ASC",
			$this->_websoccer->getUser()->id);
		while ($t = $rTeams->fetch_array()) {
			$userteams[] = $t;
		}
		$rTeams->free();

		$mid = (int) $this->_websoccer->getRequestParameter('mid');
		$explicitSelection = $mid > 0;
		$reader = (string)($_SERVER['HTTP_X_MAILBOX_READ'] ?? '');
		$markRead = $explicitSelection && $reader !== '' && hash_equals(MessagesDataService::mailboxToken(),$reader);
		if (!$explicitSelection && $messages) $mid = (int) $messages[0]['message_id'];
		if ($explicitSelection && $mid > 0) {
			$paginator->addParameter('mid', (string) $mid);
		}

		$messagesHubDetail = array();
		if ($mid > 0) {
			// The selected message is already visible in the detail pane. Treat an
			// automatic first selection exactly like an explicit click so it cannot
			// remain permanently unread while the manager is reading it.
			$messagesHubDetail = MessageDetailsModel::buildParametersForMessageId($this->_websoccer, $this->_db, $mid, $markRead);
			if ($markRead && !empty($messagesHubDetail['message']) && empty($messagesHubDetail['message']['seen'])) {
				foreach ($messages as &$selectedMessage) {
					if ((int) ($selectedMessage['message_id'] ?? 0) === $mid) {
						$selectedMessage['seen'] = '1';
						break;
					}
				}
				unset($selectedMessage);
				$hubStats = MessagesDataService::getInboxHubStats($this->_websoccer, $this->_db);
			}
		}

		$now = getNowAsTimestamp();
		$weekdays = array('Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag');

		return array(
			'messages_tab' => 'inbox',
			'inbox_search' => $search,
			'inbox_sort' => $sort,
			'inbox_facets' => $linkFacets,
			'inbox_seasons' => $seasons,
			'inbox_facets_query' => http_build_query($linkFacets),
			'inbox_explicit_selection' => $explicitSelection,
			'mailbox_ready' => MessagesDataService::foldersReady($this->_db),
			'mailbox_token' => MessagesDataService::mailboxToken(),
			'mailbox_operations' => MailboxOperations::ready($this->_db),
			'mailbox_draft' => MailboxOperations::ready($this->_db) ? MailboxOperations::draft($this->_db,(int)$this->_websoccer->getUser()->id) : [],
			'mailbox_routine' => MailboxOperations::ready($this->_db) ? MailboxTemplates::routine($this->_db,(int)$this->_websoccer->getUser()->id) : '',
			'mailbox_blocks' => MailboxOperations::blockList($this->_db,(int)$this->_websoccer->getUser()->id),
			'mail_preferences' => MessagesDataService::preferences($this->_db,(int)$this->_websoccer->getUser()->id),
			'messages' => $messages,
			'paginator' => $paginator,
			'inbox_filter' => $filter,
			'inbox_sort_newest' => $sortNewest,
			'inbox_hub_stats' => $hubStats,
			'inbox_club_id' => $clubId,
			'inbox_club_name' => $inboxClubName,
			'inbox_club_crest' => $inboxClubCrest,
			'inbox_userteams' => $userteams,
			'messages_hub_selected_id' => $mid,
			'messages_hub_detail' => $messagesHubDetail,
			'messages_outbox_count' => MessagesDataService::countOutboxMessages($this->_websoccer, $this->_db),
			'messages_hub_now' => $now,
			'messages_hub_weekday' => $weekdays[(int) date('w', $now)],
		);
	}

	/**
	 * Postausgang mit Inline-Detail (analog Posteingang, ohne AJAX-Modal).
	 *
	 * @return array<string,mixed>
	 */
	private function _getOutboxParameters() {
		$count = MessagesDataService::countOutboxMessages($this->_websoccer, $this->_db);
		$eps = getConfig('entries_per_page');
		$paginator = new Paginator($count, $eps, $this->_websoccer);
		$paginator->addParameter('tab', 'outbox');

		$messages = array();
		if ($count > 0) {
			$messages = MessagesDataService::getOutboxMessages($this->_websoccer, $this->_db, $paginator->getFirstIndex(), $eps);
			foreach ($messages as &$m) {
				MessagesDataService::enrichInboxMessageForUi($m);
			}
			unset($m);
		}

		$omid = (int) $this->_websoccer->getRequestParameter('omid');
		$explicitSelection = $omid > 0;
		if ($omid < 1 && count($messages)) {
			$omid = (int) $messages[0]['message_id'];
		}
		if ($omid > 0) {
			$paginator->addParameter('omid', (string) $omid);
		}

		$messagesHubDetail = array();
		if ($omid > 0) {
			$messagesHubDetail = MessageDetailsModel::buildParametersForMessageId($this->_websoccer, $this->_db, $omid);
		}

		$now = getNowAsTimestamp();
		$weekdays = array('Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag');
		return array(
			'messages_tab' => 'outbox',
			'inbox_explicit_selection' => $explicitSelection,
			'mailbox_ready' => MessagesDataService::foldersReady($this->_db),
			'mailbox_token' => MessagesDataService::mailboxToken(),
			'mailbox_operations' => MailboxOperations::ready($this->_db),
			'mailbox_draft' => MailboxOperations::ready($this->_db) ? MailboxOperations::draft($this->_db,(int)$this->_websoccer->getUser()->id) : [],
			'mailbox_routine' => MailboxOperations::ready($this->_db) ? MailboxTemplates::routine($this->_db,(int)$this->_websoccer->getUser()->id) : '',
			'mailbox_blocks' => MailboxOperations::blockList($this->_db,(int)$this->_websoccer->getUser()->id),
			'mail_preferences' => MessagesDataService::preferences($this->_db,(int)$this->_websoccer->getUser()->id),
			'messages' => $messages,
			'paginator' => $paginator,
			'inbox_filter' => 'all',
			'inbox_sort_newest' => true,
			'inbox_hub_stats' => MessagesDataService::getInboxHubStats($this->_websoccer, $this->_db),
			'inbox_club_id' => 0,
			'inbox_club_name' => '',
			'inbox_userteams' => array(),
			'messages_hub_selected_id' => $omid,
			'messages_hub_detail' => $messagesHubDetail,
			'messages_outbox_count' => $count,
			'messages_hub_now' => $now,
			'messages_hub_weekday' => $weekdays[(int) date('w', $now)],
		);
	}

}

?>
