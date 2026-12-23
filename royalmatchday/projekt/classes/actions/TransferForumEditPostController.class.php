<?php
/******************************************************
 *
 *  This file is part of OpenWebSoccer-Sim.
 *
 ******************************************************/

class TransferForumEditPostController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		$postId = isset($parameters['post_id']) ? (int) $parameters['post_id'] : 0;
		$threadId = isset($parameters['thread_id']) ? (int) $parameters['thread_id'] : 0;
		$boardId = isset($parameters['board_id']) ? (int) $parameters['board_id'] : 0;
		$message = isset($parameters['message']) ? trim((string) $parameters['message']) : '';
		$target = 'transferforum';
		$this->preserveTargetParameters($threadId, $boardId);

		if ($postId <= 0 || $threadId <= 0 || $message === '') {
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_WARNING, getMessage('transferforum_post_edit_empty'), ''));
			return $target;
		}

		$result = WoltLabForumBridgeService::editPost($postId, $message, $this->getIdentity());
		if (!empty($result['ok'])) {
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage('transferforum_post_edit_success'), ''));
		} else {
			$err = isset($result['error']) ? (string) $result['error'] : '';
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_ERROR, getMessage('transferforum_post_edit_error'), $err));
		}

		return $target;
	}

	private function getIdentity() {
		$identity = array();
		$user = $this->_websoccer->getUser();
		if ($user) {
			if (isset($user->username)) {
				$identity['username'] = (string) $user->username;
			}
			if (isset($user->id)) {
				$identity['userId'] = (int) $user->id;
			}
			try {
				$clubId = (int) $user->getClubId($this->_websoccer, $this->_db);
				if ($clubId > 0) {
					$identity['clubId'] = $clubId;
				}
			} catch (Exception $e) {
				// Club context is optional for forum post edits.
			}
		}
		return $identity;
	}

	private function preserveTargetParameters($threadId, $boardId) {
		if ($boardId > 0) {
			$_GET['boardid'] = (string) $boardId;
			$_REQUEST['boardid'] = (string) $boardId;
		}
		if ($threadId > 0) {
			$_GET['threadid'] = (string) $threadId;
			$_REQUEST['threadid'] = (string) $threadId;
		}
	}
}

?>
