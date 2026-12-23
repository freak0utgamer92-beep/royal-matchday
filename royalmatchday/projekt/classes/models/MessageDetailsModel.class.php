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
class MessageDetailsModel implements IModel {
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
		$id = $this->_websoccer->getRequestParameter("id");
		return self::buildParametersForMessageId($this->_websoccer, $this->_db, $id);
	}

	/**
	 * Shared by AJAX block and messages hub (mobile: full page with &amp;mid=).
	 *
	 * @param int|string $id message id (briefe.id)
	 * @return array<string,mixed>
	 */
	public static function buildParametersForMessageId(WebSoccer $websoccer, DbConnection $db, $id, $markRead = false) {
		$message = MessagesDataService::getMessageById($websoccer, $db, $id);
		if ($message) {
			MessagesDataService::enrichMailboxDetail($websoccer,$db,$message);
			$news = $message['inbox_structured']['news'] ?? [];
			if (!empty($news['slug'])) {
				$site = new PublicWebsiteService($db, $websoccer);
				$message['inbox_news_available'] = (bool) $site->posts(false, $news['slug'], false, 1);
			}
		}
		$talk = array();
		if ($message && class_exists('PlayerTalksDataService')) {
			try {
				$talk = PlayerTalksDataService::getTalkByMessageId($db, (int) ($message['message_id'] ?? 0));
			} catch (\Throwable $e) {
				$talk = array();
			}
		}

		if ($markRead && $message && $message['brief_typ'] === 'eingang' && empty($message['seen'])) {
			$columns = array('gelesen' => '1');
			$fromTable = 'briefe';
			$whereCondition = "id = %d AND empfaenger_id = %d AND typ = 'eingang'";
			$db->queryUpdate($columns, $fromTable, $whereCondition, [(int)$id, (int)$websoccer->getUser()->id]);
		}

		$replyAllowed = false;
		$replyComposeQuery = '';
		$forwardComposeQuery = '';
		if ($message) {
			$forwardBody = "\n\n--- Weitergeleitete Nachricht ---\nVon: " . (string) ($message['sender_name'] ?? '')
				. "\nDatum: " . date('d.m.Y H:i', (int) ($message['date'] ?? getNowAsTimestamp()))
				. "\nBetreff: " . (string) ($message['subject'] ?? '')
				. "\n\n" . trim(strip_tags((string) ($message['inbox_content_visible'] ?? ($message['content'] ?? ''))));
			$forwardComposeQuery = http_build_query(array(
				'subject' => 'WG: ' . (string) ($message['subject'] ?? ''),
				'msgcontent' => $forwardBody,
			), '', '&', PHP_QUERY_RFC3986);
			$sid = isset($message['sender_id']) ? (int) $message['sender_id'] : 0;
			$senderNick = isset($message['sender_nick']) ? trim((string) $message['sender_nick']) : '';
			$replyAllowed = ($sid > 0 && $senderNick !== '');
			if ($replyAllowed) {
				$isOutgoingPerspective = ($sid === (int) $websoccer->getUser()->id);
				$replyNick = $isOutgoingPerspective
					? trim((string) ($message['recipient_name'] ?? ''))
					: $senderNick;
				if ($replyNick !== '') {
					$subject = preg_replace('/^(?:Re:\s*)+/i','',(string)($message['subject'] ?? ''));
					$subj = mb_substr('Re: '.$subject,0,50);
					$replyComposeQuery = http_build_query(array(
						'subject' => $subj,
						'nick' => $replyNick,
						'reply_to' => (int)$message['message_id'],
					), '', '&', PHP_QUERY_RFC3986);
				} else {
					$replyAllowed = false;
				}
			}
		}

		return array(
			'message' => $message,
			'mailbox_token' => MessagesDataService::mailboxToken(),
			'mailbox_operations' => MailboxOperations::ready($db),
			'mailbox_reference' => $message ? MailboxReference::get($db,$message) : null,
			'mailbox_receipt' => $message && !empty($message['inbox_structured']['confirm_read']) && MailboxOperations::ready($db) ? MailboxCampaignService::receipt($db,(int)$message['message_id'],(int)$websoccer->getUser()->id) : null,
			'playerTalk' => $talk,
			'reply_allowed' => $replyAllowed,
			'conversation' => $message ? MessagesDataService::getConversation($websoccer,$db,$message) : [],
			'reply_compose_query' => $replyComposeQuery,
			'forward_compose_query' => $forwardComposeQuery,
		);
	}

}

?>
