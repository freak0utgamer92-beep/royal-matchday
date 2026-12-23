<?php

/**
 * Sends a mailbox hint from "Kaderplaner" when contracts enter their last season.
 */
class SquadPlannerContractNoticeService {

	const SENDER_LABEL = 'Kaderplaner';
	const SUBJECT_KEY = 'formation_contract_notice_subject';

	/**
	 * @param DbConnection $db
	 * @param int $userId
	 * @param int[] $vereinIds club ids (professional + reserve etc.)
	 */
	public static function notifyExpiringContractsAfterFormationSave(DbConnection $db, $userId, array $vereinIds) {
		$userId = (int) $userId;
		if ($userId < 1 || !getConfig('messages_enabled', 1)) {
			return;
		}
		$vereinIds = array_values(array_unique(array_filter(array_map('intval', $vereinIds), function ($id) {
			return $id > 0;
		})));
		if (!count($vereinIds)) {
			return;
		}

		$cooldownHours = max(6, min(168, (int) getConfig('squad_planner_contract_notice_cooldown_hours', 36)));
		$now = (int) getNowAsTimestamp();
		$since = $now - ($cooldownHours * 3600);

		$subject = trim((string) getMessage(self::SUBJECT_KEY));
		if (!strlen($subject)) {
			$subject = 'Kaderplaner: Vertragsende';
		}
		$subject = substr($subject, 0, 50);

		$escSubject = $db->connection->real_escape_string($subject);
		$chk = @$db->connection->query(
			'SELECT id FROM `briefe` WHERE `empfaenger_id`=' . $userId
			. " AND `typ`='eingang' AND `absender_name`='" . $db->connection->real_escape_string(self::SENDER_LABEL) . "'"
			. " AND `betreff`='" . $escSubject . "' AND `datum`>=" . (int) $since . ' LIMIT 1'
		);
		if ($chk && $chk->num_rows > 0) {
			$chk->free();
			return;
		}
		if ($chk) {
			$chk->free();
		}

		$inList = implode(',', $vereinIds);
		$res = @$db->connection->query(
			'SELECT id,vorname,nachname,kunstname,team_type,vertrag_spiele FROM `spieler`'
			. ' WHERE `verein_id` IN (' . $inList . ") AND `status`='1'"
			. ' AND `vertrag_spiele` IS NOT NULL AND `vertrag_spiele`=1'
			. ' ORDER BY `team_type` ASC, `nachname` ASC, `vorname` ASC, `id` ASC'
		);
		if (!$res) {
			return;
		}
		$byType = array('first' => array(), 'reserve' => array(), 'u19' => array());
		while ($row = $res->fetch_array()) {
			$tt = strtolower(trim((string) ($row['team_type'] ?? 'first')));
			if (!isset($byType[$tt])) {
				continue;
			}
			$byType[$tt][] = $row;
		}
		$res->free();

		$total = count($byType['first']) + count($byType['reserve']) + count($byType['u19']);
		if ($total < 1) {
			return;
		}

		$lines = array();
		$lines[] = trim((string) getMessage('formation_contract_notice_intro'));
		$lines[] = '';

		$appendSection = function ($titleMsgId, $rows) use (&$lines) {
			if (!count($rows)) {
				return;
			}
			$lines[] = trim((string) getMessage($titleMsgId));
			foreach ($rows as $r) {
				$nm = trim((string) ($r['kunstname'] ?? ''));
				if (!strlen($nm)) {
					$nm = trim(trim((string) ($r['vorname'] ?? '')) . ' ' . trim((string) ($r['nachname'] ?? '')));
				}
				$lines[] = '- ' . $nm . ' (' . trim((string) getMessage('formation_contract_notice_matches_left')) . ')';
			}
			$lines[] = '';
		};

		$appendSection('formation_contract_notice_section_pro', $byType['first']);
		$appendSection('formation_contract_notice_section_reserve', $byType['reserve']);
		$appendSection('formation_contract_notice_section_u19', $byType['u19']);

		$body = trim(implode("\n", $lines));
		if (!strlen($body)) {
			return;
		}

		try {
			$db->queryInsert(array(
				'empfaenger_id' => (string) $userId,
				'absender_name' => self::SENDER_LABEL,
				'datum' => (string) $now,
				'betreff' => $subject,
				'nachricht' => $body,
				'gelesen' => '0',
				'typ' => 'eingang',
			), 'briefe');
		} catch (Exception $e) {
			// ignore mailbox failures
		}
	}
}
