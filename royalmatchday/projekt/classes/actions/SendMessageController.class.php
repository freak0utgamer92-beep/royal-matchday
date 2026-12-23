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
 * Send a private message to specified user.
 */
class SendMessageController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	/**
	 * (non-PHPdoc)
	 * @see IActionController::executeAction()
	 */
	public function executeAction($parameters) {

		$senderId = (int) $this->_websoccer->getUser()->id;
		if ($senderId < 1) throw new InvalidArgumentException('Bitte melde dich erneut an.');
		if ($this->_websoccer->getRequestParameter('action') === 'send-message') MessagesDataService::requireMailboxPost();

		// check if messages is enabled
		if (!getConfig("messages_enabled")) {
			throw new Exception(getMessage("messages_err_messagesdisabled"));
		}

		// find user
		$recipientId = UsersDataService::getUserIdByNick($this->_websoccer, $this->_db, $parameters["nick"]);
		if ($recipientId < 1) {
			throw new Exception(getMessage("messages_send_err_invalidrecipient"));
		}

		// cannot send to yourself
		if ($senderId == $recipientId) {
			throw new Exception(getMessage("messages_send_err_sendtoyourself"));
		}

		if (MailboxOperations::blocked($this->_db,$senderId,(int)$recipientId)) {
			throw new InvalidArgumentException('Eine persönliche Nachricht an diesen Empfänger ist derzeit nicht möglich.');
		}

		$reference = is_string($parameters['reference'] ?? null) ? $parameters['reference'] : '';
		if ($reference !== '' && (!MailboxOperations::ready($this->_db) || !MailboxReference::resolve($this->_db,$reference,$senderId,(int)$recipientId))) {
			throw new InvalidArgumentException('Die Verknüpfung ist für diese Nachricht nicht verfügbar.');
		}
		$now = getNowAsTimestamp();

		// check when sent last message (needs x minutes break in order to prevent spam)
		$lastMessage = MessagesDataService::getLastMessageOfUserId($this->_websoccer, $this->_db, $senderId);
		$timebreakBoundary = $now - getConfig("messages_break_minutes") * 60;
		if ($lastMessage != null && $lastMessage["date"] >= $timebreakBoundary) {
			throw new Exception(getMessage("messages_send_err_timebreak", getConfig("messages_break_minutes")));
		}

		// create message
		$columns["empfaenger_id"] = $recipientId;
		$columns["absender_id"] = $senderId;
		$columns["datum"] = $now;
		$columns["betreff"] = $parameters["subject"];
		$columns["nachricht"] = $parameters["msgcontent"];

		$fromTable = "briefe";

		$connection = $this->_db->connection;
		$connection->begin_transaction();
		try {
			if (MessagesDataService::foldersReady($this->_db)) {
				$thread = '';
				$previousId = (int) ($parameters['reply_to'] ?? 0);
				if ($previousId > 0) {
					$rows = $this->_db->querySelect('id','briefe','id=%d FOR UPDATE',$previousId);
					$rows->free();
					$original = MessagesDataService::getMessageById($this->_websoccer,$this->_db,$previousId);
					$peer = (int) (($original['brief_typ'] ?? '') === 'ausgang'
						? ($original['recipient_id'] ?? 0) : ($original['sender_id'] ?? 0));
					if ($peer !== (int)$recipientId) throw new InvalidArgumentException('Die Antwort gehört zu einem anderen Empfänger.');
					$thread = (string) ($original['mail_thread'] ?? '');
					if ($thread === '') {
						$thread = bin2hex(random_bytes(16));
						$this->_db->queryUpdate(['mail_thread'=>$thread],'briefe','id=%d',$previousId);
					}
				}
				$columns['mail_thread'] = $thread ?: bin2hex(random_bytes(16));
			}
			$columns['typ'] = 'eingang';
			$this->_db->queryInsert($columns, $fromTable);
			if ($reference !== '') MailboxOperations::statement($this->_db,'INSERT INTO mail_link (message_id,target) VALUES (?,?)',[$this->_db->getLastInsertedId(),$reference]);
			$columns['typ'] = 'ausgang';
			$columns['gelesen'] = '1';
			$this->_db->queryInsert($columns, $fromTable);
			if ($reference !== '') MailboxOperations::statement($this->_db,'INSERT INTO mail_link (message_id,target) VALUES (?,?)',[$this->_db->getLastInsertedId(),$reference]);
			$connection->commit();
		} catch (Throwable $error) {
			$connection->rollback();
			throw $error;
		}

		// success message
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
				getMessage("messages_send_success"),""));

		if (class_exists('ManagerActivityService')) {
			ManagerActivityService::record($this->_websoccer, $this->_db, (int) $senderId, 'message_send', array(
				'recipient_id' => (int) $recipientId,
				'text_length' => strlen((string) $parameters['msgcontent']),
			));
		}

		// clear fields
		$_REQUEST["subject"] = "";
		$_REQUEST["msgcontent"] = "";
		$_REQUEST["nick"] = "";

		return null;
	}

}

?>