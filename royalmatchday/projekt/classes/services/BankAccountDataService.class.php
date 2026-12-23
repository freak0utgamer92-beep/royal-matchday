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
 * Data service for team's bank account
 */
class BankAccountDataService {

	/**
	 * Provides number of statements linked to specified team.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @param int $teamId ID of team
	 * @return int number of statements which belong to the specified team.
	 */
	public static function countAccountStatementsOfTeam(WebSoccer $websoccer, DbConnection $db, $teamId) {
		$columns = "COUNT(*) AS hits";

		$fromTable = "konto";

		$whereCondition = "verein_id = %d";
		$parameters = $teamId;

		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters);
		$statements = $result->fetch_array();
		$result->free();

		if (isset($statements["hits"])) {
			return $statements["hits"];
		}

		return 0;
	}

	/**
	 * Provides account statements of team.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @param int $teamId ID of team
	 * @param int $startIndex fetch start index.
	 * @param int $entries_per_page number of items to fetch.
	 * @return array list of account statements.
	 */
	public static function getAccountStatementsOfTeam(WebSoccer $websoccer, DbConnection $db, $teamId, $startIndex, $entries_per_page) {

		$limit = $startIndex .",". $entries_per_page;
		$parameters = $teamId;

		$useParticipantJoin = class_exists('FinanceCategoriesDataService')
			&& (FinanceCategoriesDataService::kontoHasReferencePlayerColumn($db)
				|| FinanceCategoriesDataService::kontoHasReferenceYouthplayerColumn($db));
		if ($useParticipantJoin) {
			$nameExpr = 'COALESCE('
				. 'CASE WHEN P.id IS NOT NULL AND P.id > 0 THEN CASE WHEN P.kunstname IS NOT NULL AND LENGTH(TRIM(P.kunstname)) > 0 THEN P.kunstname ELSE TRIM(CONCAT(IFNULL(P.vorname,\'\'), \' \', IFNULL(P.nachname,\'\'))) END END,'
				. 'CASE WHEN Y.id IS NOT NULL AND Y.id > 0 THEN TRIM(CONCAT(IFNULL(Y.firstname,\'\'), \' \', IFNULL(Y.lastname,\'\'))) END'
				. ')';
			$columns = array(
				'K.absender' => 'sender',
				'K.betrag' => 'amount',
				'K.datum' => 'date',
				'K.verwendung' => 'subject',
				'K.reference_player_id' => 'reference_player_id',
				'K.reference_youthplayer_id' => 'reference_youthplayer_id',
				$nameExpr => 'reference_player_name',
			);
			$fromTable = 'konto AS K LEFT JOIN spieler AS P ON P.id = K.reference_player_id'
				. ' LEFT JOIN youthplayer AS Y ON Y.id = K.reference_youthplayer_id';
			$whereCondition = 'K.verein_id = %d ORDER BY K.datum DESC';
		} else {
			$columns = array(
				'absender' => 'sender',
				'betrag' => 'amount',
				'datum' => 'date',
				'verwendung' => 'subject',
			);
			if (class_exists('FinanceCategoriesDataService')) {
				try {
					FinanceCategoriesDataService::ensureSchema($db);
					if (FinanceCategoriesDataService::kontoHasReferencePlayerColumn($db)) {
						$columns['reference_player_id'] = 'reference_player_id';
					}
					if (FinanceCategoriesDataService::kontoHasReferenceYouthplayerColumn($db)) {
						$columns['reference_youthplayer_id'] = 'reference_youthplayer_id';
					}
				} catch (\Throwable $e) {
					// ignore
				}
			}
			$fromTable = 'konto';
			$whereCondition = 'verein_id = %d ORDER BY datum DESC';
		}

		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters, $limit);

		$statements = array();
		while ($statement = $result->fetch_array()) {
			$statements[] = $statement;
		}
		$result->free();

		$statements = self::enrichStatementParticipantNames($db, $statements, (int) $teamId);
		foreach ($statements as &$statement) {
			$statement['subject'] = self::resolveStatementSubject((string) ($statement['subject'] ?? ''));
		}
		unset($statement);
		return $statements;
	}

	/** Resolves ledger keys even when their module language bundle is not loaded. */
	public static function resolveStatementSubject($subject) {
		$subject = trim((string) $subject);
		if ($subject === '') {
			return '';
		}
		// A few jobs can run before optional module language files are loaded.
		// In that case getMessage() returns ???key??? and that literal used to end
		// up in the ledger. Treat it as the original key so old bookings are fixed
		// in the UI as well.
		if (preg_match('/^\?\?\?([a-z][a-z0-9_]*)\?\?\?$/i', $subject, $matches)) {
			$subject = $matches[1];
		}
		if (hasMessage($subject)) {
			$translated = trim(strip_tags((string) getMessage($subject)));
			if ($translated !== '' && $translated !== $subject && strpos($translated, '???') !== 0) {
				return $translated;
			}
		}
		$fallbacks = array(
			'match_sponsorpayment_subject' => 'Sponsorenprämie',
			'sponsor_base_season_subject' => 'Sponsoren-Grundzahlung',
			'sponsor_bonus_subject' => 'Sponsorenbonus',
			'sponsor_payment_subject' => 'Sponsorenzahlung',
			'cup_cuproundaward_perround_subject' => 'Prämie für Pokalrunde',
			'cup_cuproundaward_winner_subject' => 'Prämie für Pokalsieg',
			'cup_cuproundaward_runnerup_subject' => 'Prämie für Pokalfinale',
			'fanshop_revenue_subject' => 'Fanshop: Verkaufserlöse',
			'fanshop_production_subject' => 'Fanshop: Produktion',
			'fanshop_player_presentation_subject' => 'Fanshop: Spielerpräsentation',
			'fanshop_collection_renew_subject' => 'Fanshop: Kollektion',
			'fanshop_special_edition_subject' => 'Fanshop: Sonderedition',
		);
		if (isset($fallbacks[$subject])) {
			return $fallbacks[$subject];
		}
		return self::humanizeUnknownStatementSubject($subject);
	}

	/** Prevents internal message keys from leaking into finance mails and lists. */
	private static function humanizeUnknownStatementSubject($subject) {
		if (!preg_match('/^[a-z][a-z0-9_]*_subject$/i', (string) $subject)) {
			return (string) $subject;
		}
		$label = preg_replace('/_subject$/i', '', (string) $subject);
		$label = preg_replace('/^(cup|finance|payment|transaction)_/i', '', $label);
		$label = str_replace('_', ' ', $label);
		$label = trim(preg_replace('/\s+/', ' ', $label));
		return $label !== '' ? ucfirst($label) : 'Buchung';
	}

	/**
	 * Fills reference_player_name from IDs or transfer log (never uses absender — that is the club, not the player).
	 *
	 * @param array $statements
	 * @param int $teamId account owner (verein_id of konto row)
	 * @return array
	 */
	private static function enrichStatementParticipantNames(DbConnection $db, array $statements, $teamId) {
		$teamId = (int) $teamId;
		foreach ($statements as &$st) {
			$nm = trim((string) ($st['reference_player_name'] ?? ''));
			$pid = (int) ($st['reference_player_id'] ?? 0);
			$yid = (int) ($st['reference_youthplayer_id'] ?? 0);
			if ($nm === '' && $pid > 0) {
				$resolved = self::_resolveProPlayerDisplayName($db, $pid);
				if ($resolved !== '') {
					$st['reference_player_name'] = $resolved;
					$nm = $resolved;
				}
			}
			if (trim((string) ($st['reference_player_name'] ?? '')) === '' && $yid > 0) {
				$resolved = self::_resolveYouthPlayerDisplayName($db, $yid);
				if ($resolved !== '') {
					$st['reference_player_name'] = $resolved;
				}
			}
			if (trim((string) ($st['reference_player_name'] ?? '')) === '' && $teamId > 0) {
				$guessedPid = self::_guessPlayerIdFromTransferLog($db, $teamId, $st);
				if ($guessedPid > 0) {
					$resolved = self::_resolveProPlayerDisplayName($db, $guessedPid);
					if ($resolved !== '') {
						$st['reference_player_name'] = $resolved;
					}
				}
			}
		}
		unset($st);
		return $statements;
	}

	private static function _resolveProPlayerDisplayName(DbConnection $db, $playerId) {
		$playerId = (int) $playerId;
		if ($playerId < 1) {
			return '';
		}
		try {
			$res = $db->querySelect(
				array(
					'CASE WHEN kunstname IS NOT NULL AND LENGTH(TRIM(kunstname)) > 0 THEN kunstname ELSE TRIM(CONCAT(IFNULL(vorname,\'\'), \' \', IFNULL(nachname,\'\'))) END' => 'nm',
				),
				'spieler',
				'id = %d',
				array($playerId),
				1
			);
			$row = $res->fetch_array();
			$res->free();
			return trim((string) ($row['nm'] ?? ''));
		} catch (\Throwable $e) {
			return '';
		}
	}

	private static function _resolveYouthPlayerDisplayName(DbConnection $db, $youthId) {
		$youthId = (int) $youthId;
		if ($youthId < 1) {
			return '';
		}
		try {
			$res = $db->querySelect(
				array(
					'TRIM(CONCAT(IFNULL(firstname,\'\'), \' \', IFNULL(lastname,\'\')))' => 'nm',
				),
				'youthplayer',
				'id = %d',
				array($youthId),
				1
			);
			$row = $res->fetch_array();
			$res->free();
			return trim((string) ($row['nm'] ?? ''));
		} catch (\Throwable $e) {
			return '';
		}
	}

	/**
	 * Best-effort: match transfer log when konto.reference_player_id was not stored (older bookings).
	 */
	private static function _guessPlayerIdFromTransferLog(DbConnection $db, $teamId, array $st) {
		$subj = strtolower((string) ($st['subject'] ?? ''));
		$needles = array(
			'directtransfer_subject',
			'transfer_transaction_subject_fee',
			'transfer_loan_fee_subject',
			'lending_fee_subject',
			'transfer_installment_subject',
			'transfer_resale_bonus_subject',
		);
		$match = false;
		foreach ($needles as $n) {
			if (strpos($subj, $n) !== false) {
				$match = true;
				break;
			}
		}
		if (!$match) {
			return 0;
		}
		$amt = abs((int) ($st['amount'] ?? 0));
		$ts = (int) ($st['date'] ?? 0);
		if ($amt < 1 || $ts < 1) {
			return 0;
		}
		$teamId = (int) $teamId;
		$window = 72 * 3600;
		$from = $ts - $window;
		$to = $ts + $window;
		$sid = 0;
		try {
			$where = '(seller_club_id = %d OR buyer_club_id = %d) AND datum >= %d AND datum <= %d AND (directtransfer_amount = %d OR directtransfer_loan_fee = %d) ORDER BY ABS(datum - %d) ASC, id DESC';
			$res = $db->querySelect(
				array('spieler_id' => 'spieler_id'),
				'transfer',
				$where,
				array($teamId, $teamId, $from, $to, $amt, $amt, $ts),
				1
			);
			$row = $res->fetch_array();
			$res->free();
			$sid = (int) ($row['spieler_id'] ?? 0);
		} catch (\Throwable $e) {
			$sid = 0;
		}
		if ($sid > 0) {
			return $sid;
		}
		try {
			$where = '(seller_club_id = %d OR buyer_club_id = %d) AND datum >= %d AND datum <= %d AND directtransfer_amount = %d ORDER BY ABS(datum - %d) ASC, id DESC';
			$res = $db->querySelect(
				array('spieler_id' => 'spieler_id'),
				'transfer',
				$where,
				array($teamId, $teamId, $from, $to, $amt, $ts),
				1
			);
			$row = $res->fetch_array();
			$res->free();
			return (int) ($row['spieler_id'] ?? 0);
		} catch (\Throwable $e) {
			return 0;
		}
	}

	/**
	 * Credits specified amount to team's account (GIVING money).
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @param int $teamId ID of team
	 * @param int $amount Amount to credit. If 0, no statement will be created.
	 * @param string $subject message key or untranslated message to display to user.
	 * @param string $sender Name of sender.
	 * @throws Exception if amount is negative or team could not be found.
	 */
	public static function creditAmount(WebSoccer $websoccer, DbConnection $db, $teamId, $amount, $subject, $sender, $referencePlayerId = 0, $referenceYouthplayerId = 0, bool $insideTransaction = false) {
		if ($amount == 0) {
			return;
		}

		$team = TeamsDataService::getTeamSummaryById($websoccer, $db, $teamId);
		if (!isset($team["team_id"])) {
			throw new Exception("team not found: " . $teamId);
		}

		if ($amount < 0) {
			throw new Exception("amount illegal: " . $amount);
		} else {
			return self::createTransaction($websoccer, $db, $team, $teamId, $amount, $subject, $sender, $referencePlayerId, $referenceYouthplayerId, [], $insideTransaction);
		}

	}

	/**
	 * Debits specified amount from team's account (TAKING money).
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @param int $teamId ID of team
	 * @param int $amount Positive amount to debit. If 0, no statement will be created.
	 * @param string $subject message key or untranslated message to display to user.
	 * @param string $sender Name of sender.
	 * @throws Exception if amount is negative or team could not be found.
	 */
	public static function debitAmount(WebSoccer $websoccer, DbConnection $db, $teamId, $amount, $subject, $sender, $referencePlayerId = 0, $referenceYouthplayerId = 0, bool $insideTransaction = false) {
		if ($amount == 0) {
			return;
		}

		$team = TeamsDataService::getTeamSummaryById($websoccer, $db, $teamId);
		if (!isset($team["team_id"])) {
			throw new Exception("team not found: " . $teamId);
		}

		if ($amount < 0) {
			throw new Exception("amount illegal: " . $amount);
		}

		$amount = 0 - $amount;

		return self::createTransaction($websoccer, $db, $team, $teamId, $amount, $subject, $sender, $referencePlayerId, $referenceYouthplayerId, [], $insideTransaction);
	}

	/**
	 * Central, traceable booking entry point for new systems.
	 *
	 * @return bool true when a booking was created, false when the same
	 *              idempotency key had already been processed.
	 */
	public static function bookCredit(WebSoccer $websoccer, DbConnection $db, $teamId, $amount, $subject, $sender, array $metadata = array(), bool $withinTransaction = false) {
		return self::book($websoccer, $db, $teamId, abs((int) $amount), $subject, $sender, $metadata, $withinTransaction);
	}

	public static function bookDebit(WebSoccer $websoccer, DbConnection $db, $teamId, $amount, $subject, $sender, array $metadata = array(), bool $withinTransaction = false) {
		return self::book($websoccer, $db, $teamId, 0 - abs((int) $amount), $subject, $sender, $metadata, $withinTransaction);
	}

	private static function book(WebSoccer $websoccer, DbConnection $db, $teamId, $signedAmount, $subject, $sender, array $metadata, bool $withinTransaction) {
		if ((int) $signedAmount === 0) {
			return false;
		}
		$team = TeamsDataService::getTeamSummaryById($websoccer, $db, (int) $teamId);
		if (!isset($team['team_id'])) {
			throw new Exception('team not found: ' . (int) $teamId);
		}
		return self::createTransaction(
			$websoccer,
			$db,
			$team,
			(int) $teamId,
			(int) $signedAmount,
			$subject,
			$sender,
			(int) ($metadata['reference_player_id'] ?? 0),
			(int) ($metadata['reference_youthplayer_id'] ?? 0),
			$metadata,
			$withinTransaction
		);
	}

	public static function bookRandomEvent(WebSoccer $ws, DbConnection $db, int $club, int $amount, string $subject): array {
		if (!$amount) return [];
		$db->connection->begin_transaction();
		try {
			$result = $db->querySelect('user_id,finanz_budget','verein','id=%d FOR UPDATE',$club);
			$team = $result->fetch_assoc();
			$result->free();
			$receipt = [];
			if ($team) self::createTransaction($ws,$db,$team,$club,$amount,$subject,'Royal Matchday',0,0,['source_system'=>'club_event'],true,$receipt);
			$db->connection->commit();
			return $receipt;
		} catch (Throwable $error) {
			$db->connection->rollback();
			throw $error;
		}
	}

	private static function createTransaction(WebSoccer $websoccer, DbConnection $db, $team, $teamId, $amount, $subject, $sender, $referencePlayerId = 0, $referenceYouthplayerId = 0, array $metadata = array(), bool $insideTransaction = false, ?array &$receipt = null) {

        $earnedPayroll=($metadata['source_system']??'')==='payroll' && !empty($metadata['managed_obligation']);
        if ($amount<0 && !$earnedPayroll && LeagueVisibilityService::clubUnderProtection($db,(int)$teamId)) {
            ClubProtectionService::suspend($db,(int)$teamId,abs((int)$amount),(string)$subject,$metadata);
            return false;
        }

		// Ensure extended finance schema exists (MVP categories/cashflow).
		// Schema changes would implicitly commit a caller's transaction.
		if (!$insideTransaction && class_exists('FinanceCategoriesDataService')) {
			try {
				FinanceCategoriesDataService::ensureSchema($db);
			} catch (\Throwable $e) {
				// fail open
			}
		}

		// create transaction
		$fromTable = "konto";
		$columns["verein_id"] = $teamId;
		$columns["absender"] = $sender;
		$columns["betrag"] = $amount;
		$columns["datum"] = getNowAsTimestamp();
		$columns["verwendung"] = $subject;
		$idempotencyKey = trim((string) ($metadata['idempotency_key'] ?? ''));
		if ($idempotencyKey !== '' && self::hasColumn($db, 'konto', 'finance_idempotency_key')) {
			$existing = $db->querySelect('id', 'konto', 'finance_idempotency_key = \'%s\'', $idempotencyKey, 1);
			$row = $existing->fetch_array();
			$existing->free();
			if ($row) {
				return false;
			}
			$columns['finance_idempotency_key'] = $idempotencyKey;
		}
		$metadataColumns = array(
			'finance_source_system' => (string) ($metadata['source_system'] ?? ''),
			'finance_reference_type' => (string) ($metadata['reference_type'] ?? ''),
			'finance_reference_id' => (int) ($metadata['reference_id'] ?? 0),
			'finance_season_id' => (int) ($metadata['season_id'] ?? 0),
		);
		foreach ($metadataColumns as $column => $value) {
			if (($value !== '' && $value !== 0) && self::hasColumn($db, 'konto', $column)) {
				$columns[$column] = $value;
			}
		}
		if ($insideTransaction && (int) $referencePlayerId > 0 && self::hasColumn($db, 'konto', 'reference_player_id')) {
			$columns['reference_player_id'] = (int) $referencePlayerId;
		} elseif (!$insideTransaction && (int) $referencePlayerId > 0 && class_exists('FinanceCategoriesDataService')) {
			try {
				FinanceCategoriesDataService::assignKontoPlayerReferenceIfSupported($db, $columns, $referencePlayerId);
			} catch (\Throwable $e) {
				// ignore
			}
		}
		if ($insideTransaction && (int) $referenceYouthplayerId > 0 && self::hasColumn($db, 'konto', 'reference_youthplayer_id')) {
			$columns['reference_youthplayer_id'] = (int) $referenceYouthplayerId;
		} elseif (!$insideTransaction && (int) $referenceYouthplayerId > 0 && class_exists('FinanceCategoriesDataService')) {
			try {
				FinanceCategoriesDataService::assignKontoYouthReferenceIfSupported($db, $columns, $referenceYouthplayerId);
			} catch (\Throwable $e) {
				// ignore
			}
		}

		// Optional categorization for reports.
		if (class_exists('FinanceCategoriesDataService')) {
			try {
				$period = FinanceCategoriesDataService::getYearMonthFromTimestamp($columns["datum"]);
				$category = FinanceCategoriesDataService::mapSubjectToCategory($subject, (int) $amount);
				$type = ((int) $amount >= 0) ? 'income' : 'expense';
				foreach (['finance_category' => $category, 'finance_type' => $type,
					'finance_period_year' => (int) $period[0], 'finance_period_month' => (int) $period[1]] as $column => $value) {
					if (!$insideTransaction || self::hasColumn($db, 'konto', $column)) {
						$columns[$column] = $value;
					}
				}
			} catch (\Throwable $e) {
				// ignore
			}
		}
		$db->queryInsert($columns, $fromTable);
		$bookingId = $receipt !== null ? $db->getLastInsertedId() : 0;

		// Atomic update avoids lost updates when multiple finance systems book
		// in the same request or job run.
		$updated = $db->connection->query(
			'UPDATE `verein` SET `finanz_budget` = `finanz_budget` + (' . (int) $amount . ') WHERE `id` = ' . (int) $teamId
		);
		if ($insideTransaction && (!$updated || $db->connection->affected_rows !== 1)) {
			throw new RuntimeException('Vereinsbudget konnte nicht aktualisiert werden.');
		}
		if ($receipt !== null) {
			$receipt = ['id'=>$bookingId,'at'=>(int)$columns['datum'],'amount'=>(int)$amount,
				'before'=>(int)$team['finanz_budget'],'after'=>(int)$team['finanz_budget']+(int)$amount];
		}

		// Important competition and commercial payouts belong in the persistent
		// mailbox. Routine ticket/shop micro-bookings stay in the finance ledger.
		$financeNeedle = strtolower((string) $subject);
		$importantFinance = array('tv', 'prize', 'award', 'preisgeld', 'seasonend', 'reward', 'federation_fund_distribution', 'sponsor');
		$sendFinanceMail = (strtolower(trim((string) ($metadata['source_system'] ?? ''))) === 'competition');
		foreach ($importantFinance as $needle) {
			if (strpos($financeNeedle, $needle) !== false) { $sendFinanceMail = true; break; }
		}
		if ($sendFinanceMail && class_exists('MessagesDataService')) {
			$userId = (int) ($team['team_user_id'] ?? ($team['user_id'] ?? 0));
			if ($userId > 0) {
				$label = self::resolveStatementSubject((string) $subject);
				$amountLabel = number_format(abs((int) $amount), 0, ',', '.') . ' €';
				$direction = ((int) $amount >= 0) ? 'Gutschrift' : 'Belastung';
				MessagesDataService::createManagerInboxMessage($db, $userId, (int) $teamId, 'Finanzabteilung', 'Finanzen – Tagesübersicht', $direction . ': ' . $label . ' – ' . $amountLabel . ' (' . (string) $sender . ')', array(
					'category'=>'finance','priority'=>'important','action_required'=>false,
					'facts'=>array(array('label'=>$direction,'value'=>$amountLabel,'note'=>(string) $sender)),
					'actions'=>array(array('label'=>'Finanzübersicht öffnen','page'=>'finances','primary'=>true))
				), 'finance-important');
			}
		}
		return true;
	}

	private static function hasColumn(DbConnection $db, $table, $column) {
		static $cache = array();
		$key = $table . '.' . $column;
		if (array_key_exists($key, $cache)) {
			return $cache[$key];
		}
		$tableEsc = $db->connection->real_escape_string((string) $table);
		$columnEsc = $db->connection->real_escape_string((string) $column);
		$result = @$db->connection->query("SHOW COLUMNS FROM `" . $tableEsc . "` LIKE '" . $columnEsc . "'");
		$cache[$key] = $result && (int) $result->num_rows > 0;
		if ($result) {
			$result->free();
		}
		return $cache[$key];
	}
}
?>
