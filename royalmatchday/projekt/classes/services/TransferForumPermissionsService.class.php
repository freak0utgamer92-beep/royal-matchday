<?php
/******************************************************
 *
 *  This file is part of OpenWebSoccer-Sim.
 *
 *  OpenWebSoccer-Sim is free software: you can redistribute it
 *  and/or modify it under the terms of the
 *  GNU Lesser General Public License as published by the Free Software Foundation.
 *
 ******************************************************/

class TransferForumPermissionsService {
	private static $defaultVisibleBoardIds = array(11, 12, 14, 15, 17, 18, 19, 20, 21);
	private static $defaultInteractiveBoardIds = array(12, 14, 15, 17, 18, 19);

	public static function isVisible($boardId) {
		$boardId = (int) $boardId;
		if ($boardId <= 0) {
			return false;
		}

		if (self::containsId('woltlab_forum_transfer_hidden_board_ids', $boardId)) {
			return false;
		}

		$visibleRaw = trim((string) getConfig('woltlab_forum_transfer_visible_board_ids', ''));
		if ($visibleRaw === '') {
			return in_array($boardId, self::$defaultVisibleBoardIds, true);
		}

		return self::containsId('woltlab_forum_transfer_visible_board_ids', $boardId);
	}

	public static function canCreateThread($boardId) {
		return self::isVisible($boardId) && self::isAllowed($boardId, 'woltlab_forum_transfer_create_board_ids', self::$defaultInteractiveBoardIds);
	}

	public static function canReply($boardId) {
		return self::isVisible($boardId) && self::isAllowed($boardId, 'woltlab_forum_transfer_reply_board_ids', self::$defaultInteractiveBoardIds);
	}

	private static function isAllowed($boardId, $settingId, array $defaults) {
		$boardId = (int) $boardId;
		if ($boardId <= 0) {
			return false;
		}

		$raw = trim((string) getConfig($settingId, ''));
		if ($raw === '') {
			return in_array($boardId, $defaults, true);
		}

		return self::containsId($settingId, $boardId);
	}

	private static function containsId($settingId, $boardId) {
		$raw = trim((string) getConfig($settingId, ''));
		if ($raw === '') {
			return false;
		}

		$ids = preg_split('/[,\s;|]+/', $raw);
		foreach ($ids as $id) {
			if ((int) $id === $boardId) {
				return true;
			}
		}

		return false;
	}
}

?>
