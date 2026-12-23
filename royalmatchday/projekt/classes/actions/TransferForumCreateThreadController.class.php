<?php
/******************************************************
 *
 *  This file is part of OpenWebSoccer-Sim.
 *
 *  OpenWebSoccer-Sim is free software: you can redistribute it
 *  and/or modify it under the terms of the
 *  GNU Lesser General Public License
 *  as published by the Free Software Foundation, either version 3 of
 *  the License, or any later version.
 *
 ******************************************************/

class TransferForumCreateThreadController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		$this->ensurePermissionsService();

		$boardId = isset($parameters['board_id']) ? (int) $parameters['board_id'] : 0;
		$title = isset($parameters['title']) ? trim((string) $parameters['title']) : '';
		$message = isset($parameters['message']) ? trim((string) $parameters['message']) : '';
		$target = 'transferforum';
		$this->preserveTargetParameters(0, $boardId);

		if ($boardId <= 0 || $title === '' || $message === '') {
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_WARNING, getMessage('transferforum_thread_create_empty'), ''));
			return $target;
		}

		if (class_exists('TransferForumPermissionsService') && !TransferForumPermissionsService::canCreateThread($boardId)) {
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_WARNING, getMessage('transferforum_create_forbidden'), ''));
			return $target;
		}

		$result = WoltLabForumBridgeService::publishSquadThread(array(
			'action' => 'publishThread',
			'boardId' => $boardId,
			'title' => $title,
			'message' => nl2br($message, false),
			'overwrite' => false,
			'identity' => $this->getIdentity()
		));

		if (!empty($result['ok'])) {
			$threadId = isset($result['threadId']) ? (int) $result['threadId'] : 0;
			$this->preserveTargetParameters($threadId, $boardId);
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage('transferforum_thread_create_success'), ''));
		} else {
			$err = isset($result['error']) ? (string) $result['error'] : '';
			$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_ERROR, getMessage('transferforum_thread_create_error'), $err));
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
				// Club context is optional for forum threads.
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

	private function ensurePermissionsService() {
		if (!class_exists('TransferForumPermissionsService')) {
			$path = dirname(__FILE__) . '/../services/TransferForumPermissionsService.class.php';
			if (file_exists($path)) {
				require_once $path;
			}
		}
	}
}

?>
