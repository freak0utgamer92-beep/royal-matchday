<?php
class CreditDataService {

	const T_BANK = 'credit_bank';
	const T_OFFER = 'credit_bank_offer';
	const T_CONTRACT = 'credit_contract';
	const T_HISTORY = 'credit_history';

	/** @var bool */
	private static $_schemaEnsured = false;

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (class_exists('DatabaseMigrationService')
				&& DatabaseMigrationService::shouldSkipLegacyRuntimeSchema($db)) return;
		if (self::$_schemaEnsured) return;
		self::$_schemaEnsured = true;

		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_BANK . "` (
				`id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
				`name` VARCHAR(128) NOT NULL,
				`logo` VARCHAR(128) DEFAULT NULL,
				`max_amount` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`interest_pct` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
				`min_duration_seasons` TINYINT(2) UNSIGNED NOT NULL DEFAULT 1,
				`max_duration_seasons` TINYINT(2) UNSIGNED NOT NULL DEFAULT 5,
				`active` TINYINT(1) NOT NULL DEFAULT 1,
				PRIMARY KEY (`id`),
				KEY `idx_active` (`active`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);

		// Cached bank offers per club (cooldown 7 days)
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_OFFER . "` (
				`id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
				`team_id` INT(10) UNSIGNED NOT NULL,
				`bank_id` INT(10) UNSIGNED NOT NULL,
				`sort_order` TINYINT(2) UNSIGNED NOT NULL DEFAULT 0,
				`created_at` INT(10) UNSIGNED NOT NULL,
				`expires_at` INT(10) UNSIGNED NOT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uniq_team_bank` (`team_id`,`bank_id`),
				KEY `idx_team` (`team_id`),
				KEY `idx_expires` (`expires_at`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);

		// only one active contract per club
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_CONTRACT . "` (
				`id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
				`team_id` INT(10) UNSIGNED NOT NULL,
				`bank_id` INT(10) UNSIGNED NOT NULL,
				`principal` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`interest_pct` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
				`duration_seasons` TINYINT(2) UNSIGNED NOT NULL DEFAULT 1,
				`total_to_repay` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`installment_per_matchday` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`remaining_to_repay` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`matchdays_per_season` SMALLINT(5) UNSIGNED NOT NULL DEFAULT 34,
				`remaining_matchdays` SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0,
				`last_paid_season_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`last_paid_matchday` SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0,
				`cooldown_until_season_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`started_at` INT(10) UNSIGNED NOT NULL,
				`ended_at` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`active` TINYINT(1) NOT NULL DEFAULT 1,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uniq_team_active` (`team_id`,`active`),
				KEY `idx_team` (`team_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);

		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_HISTORY . "` (
				`id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
				`team_id` INT(10) UNSIGNED NOT NULL,
				`contract_id` INT(10) UNSIGNED NOT NULL,
				`event_type` ENUM('take','installment','repay_full','finished') NOT NULL,
				`amount` INT(11) NOT NULL DEFAULT 0,
				`season_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`matchday` SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0,
				`created_at` INT(10) UNSIGNED NOT NULL,
				PRIMARY KEY (`id`),
				KEY `idx_team` (`team_id`),
				KEY `idx_contract` (`contract_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
	}

	/** @return array<int,array<string,mixed>> */
	public static function getAvailableBanks(DbConnection $db) {
		self::ensureSchema($db);
		$res = $db->querySelect('*', self::T_BANK, 'active = 1 ORDER BY name ASC', null, 500);
		$rows = array();
		while ($row = $res->fetch_array()) {
			$rows[] = $row;
		}
		$res->free();
		return $rows;
	}

	/** @return array<int,array<string,mixed>> */
	public static function getRandomBanks(DbConnection $db, $limit = 5) {
		self::ensureSchema($db);
		$limit = max(1, min(10, (int) $limit));
		$rows = self::getAvailableBanks($db);
		if (count($rows) > 1) {
			shuffle($rows);
		}
		if (count($rows) > $limit) {
			$rows = array_slice($rows, 0, $limit);
		}
		return $rows;
	}

	/** @return array<int,array<string,mixed>> */
	public static function getOrCreateBankOffers(WebSoccer $websoccer, DbConnection $db, $teamId, $limit = 5) {
		self::ensureSchema($db);
		$teamId = (int) $teamId;
		$limit = max(1, min(5, (int) $limit));
		$now = $websoccer->getNowAsTimestamp();
		$cooldownSec = 7 * 86400;

		// purge expired
		try {
			$db->queryDelete(self::T_OFFER, 'expires_at <= %d', (int) $now);
		} catch (\Throwable $e) {
		}

		$from = self::T_OFFER . ' AS O INNER JOIN ' . self::T_BANK . ' AS B ON B.id = O.bank_id';
		$res = $db->querySelect('B.*', $from, 'O.team_id = %d AND B.active=1 AND O.expires_at > %d ORDER BY O.sort_order ASC', array($teamId, (int) $now), 20);
		$rows = array();
		while ($row = $res->fetch_array()) {
			$rows[] = $row;
		}
		$res->free();
		if (count($rows) > 0) {
			if (count($rows) > $limit) $rows = array_slice($rows, 0, $limit);
			return $rows;
		}

		// create new offer set (cooldown 7 days)
		$banks = self::getRandomBanks($db, $limit);
		if (!count($banks)) return array();
		$expiresAt = $now + $cooldownSec;
		$sort = 0;
		foreach ($banks as $b) {
			$bid = (int) ($b['id'] ?? 0);
			if ($bid < 1) continue;
			// ensure no duplicates due to shuffle edge cases
			$db->queryInsert(array(
				'team_id' => (string) $teamId,
				'bank_id' => (string) $bid,
				'sort_order' => (string) $sort,
				'created_at' => (string) $now,
				'expires_at' => (string) $expiresAt,
			), self::T_OFFER);
			$sort++;
		}

		$res = $db->querySelect('B.*', $from, 'O.team_id = %d AND B.active=1 AND O.expires_at > %d ORDER BY O.sort_order ASC', array($teamId, (int) $now), 20);
		$rows = array();
		while ($row = $res->fetch_array()) {
			$rows[] = $row;
		}
		$res->free();
		if (count($rows) > $limit) $rows = array_slice($rows, 0, $limit);
		return $rows;
	}

	/** @return array<string,mixed>|null */
	public static function getActiveContract(DbConnection $db, $teamId) {
		self::ensureSchema($db);
		return self::findActiveContract($db, $teamId);
	}

	private static function findActiveContract(DbConnection $db, $teamId) {
		$r = $db->querySelect('*', self::T_CONTRACT, 'team_id = %d AND active = 1', (int) $teamId, 1);
		$row = $r->fetch_array();
		$r->free();
		return $row ? $row : null;
	}

	/** @return array<string,mixed> */
	public static function getContractWithBank(DbConnection $db, $teamId) {
		self::ensureSchema($db);
		$from = self::T_CONTRACT . ' AS C INNER JOIN ' . self::T_BANK . ' AS B ON B.id = C.bank_id';
		$r = $db->querySelect('C.*,B.name AS bank_name,B.logo AS bank_logo', $from, 'C.team_id = %d AND C.active = 1', (int) $teamId, 1);
		$row = $r->fetch_array();
		$r->free();
		return $row ? $row : array();
	}

	private static function changeContract(DbConnection $db, int $teamId, callable $change, bool $withinTransaction = false): void {
		if (!$withinTransaction) {
			self::ensureSchema($db);
			$db->connection->begin_transaction();
		}
		try {
			$lock = $db->querySelect('id', 'verein', 'id=%d FOR UPDATE', [$teamId]);
			$team = $lock->fetch_assoc();
			$lock->free();
			if (!$team) throw new RuntimeException('Verein nicht verfügbar.');
			$change();
			if (!$withinTransaction) $db->connection->commit();
		} catch (Throwable $e) {
			if (!$withinTransaction) $db->connection->rollback();
			throw $e;
		}
	}

	public static function takeCredit(WebSoccer $websoccer, DbConnection $db, $teamId, $bankId, $amount, $durationSeasons, ?string $confirmedRate = null) {
		self::changeContract($db, (int) $teamId, static function () use ($websoccer, $db, $teamId, $bankId, $amount, $durationSeasons, $confirmedRate) {
			self::openContract($websoccer, $db, $teamId, $bankId, $amount, $durationSeasons, $confirmedRate);
		});
	}

	private static function openContract(WebSoccer $websoccer, DbConnection $db, $teamId, $bankId, $amount, $durationSeasons, $confirmedRate) {
		$teamId = (int) $teamId;
		$bankId = (int) $bankId;
		$amount = max(0, (int) $amount);
		$durationSeasons = max(1, min(5, (int) $durationSeasons));

		// no active contract
		$active = self::findActiveContract($db, $teamId);
		if ($active) {
			throw new Exception(getMessage('credit_err_active_exists'));
		}

		// cooldown check (stored in last inactive row)
		$cdRes = $db->querySelect('cooldown_until_season_id', self::T_CONTRACT, 'team_id = %d AND active = 0 ORDER BY ended_at DESC,id DESC', $teamId, 1);
		$cd = $cdRes->fetch_array();
		$cdRes->free();
		$currentSeasonId = self::getCurrentSeasonIdOfTeam($db, $teamId);
		$cooldownUntil = (int) ($cd['cooldown_until_season_id'] ?? 0);
		if ($cooldownUntil > 0 && $currentSeasonId > 0 && $currentSeasonId < $cooldownUntil) {
			throw new Exception(getMessage('credit_err_cooldown'));
		}

		$br = $db->querySelect('B.*', self::T_BANK . ' B INNER JOIN ' . self::T_OFFER . ' O ON O.bank_id=B.id',
			'B.id=%d AND B.active=1 AND O.team_id=%d AND O.expires_at>%d', [$bankId, $teamId, $websoccer->getNowAsTimestamp()], 1);
		$bank = $br->fetch_array();
		$br->free();
		if (!$bank) {
			throw new Exception(getMessage('credit_err_bank_not_found'));
		}
		$maxAmount = max(0, (int) ($bank['max_amount'] ?? 0));
		$minDur = max(1, (int) ($bank['min_duration_seasons'] ?? 1));
		$maxDur = max($minDur, min(5, (int) ($bank['max_duration_seasons'] ?? 5)));
		if ($amount < 1 || ($maxAmount > 0 && $amount > $maxAmount)) {
			throw new Exception(getMessage('credit_err_amount_invalid'));
		}
		if ($durationSeasons < $minDur || $durationSeasons > $maxDur) {
			throw new Exception(getMessage('credit_err_duration_invalid'));
		}

		$interestPct = (float) ($bank['interest_pct'] ?? 0.0);
		if ($currentSeasonId < 1 || ($confirmedRate !== null && (float) $confirmedRate !== $interestPct)) {
			throw new RuntimeException('Das Angebot oder die laufende Saison hat sich geändert. Bitte lade die Finanzzentrale neu.');
		}
		// Zinssatz gilt für den gesamten Kredit (einmalig), nicht pro Saison.
		$totalToRepay = (int) round($amount + ($amount * ($interestPct / 100.0)));
		$totalToRepay = max($amount, $totalToRepay);

		$mpSeason = max(1, self::inferLeagueMatchdaysPerSeasonForTeam($db, $teamId));
		$remainingMatchdays = $mpSeason * $durationSeasons;
		$installment = 0; // Rückzahlung am Laufzeitende (Ballon), keine Rate pro Spieltag.

		$now = $websoccer->getNowAsTimestamp();
		$db->queryInsert(array(
			'team_id' => (string) $teamId,
			'bank_id' => (string) $bankId,
			'principal' => (string) $amount,
			'interest_pct' => (string) number_format($interestPct, 2, '.', ''),
			'duration_seasons' => (string) $durationSeasons,
			'total_to_repay' => (string) $totalToRepay,
			'installment_per_matchday' => (string) $installment,
			'remaining_to_repay' => (string) $totalToRepay,
			'matchdays_per_season' => (string) $mpSeason,
			'remaining_matchdays' => (string) $remainingMatchdays,
			'last_paid_season_id' => '0',
			'last_paid_matchday' => '0',
			'cooldown_until_season_id' => '0',
			'started_at' => (string) $now,
			'ended_at' => '0',
			'active' => '1',
		), self::T_CONTRACT);
		$cid = (int) $db->getLastInsertedId();

		BankAccountDataService::bookCredit($websoccer, $db, $teamId, $amount, 'credit_take_subject', (string) ($bank['name'] ?? 'Bank'),
			['source_system'=>'credit', 'reference_type'=>'credit_contract', 'reference_id'=>$cid, 'season_id'=>$currentSeasonId], true);
		$db->queryInsert(array(
			'team_id' => (string) $teamId,
			'contract_id' => (string) $cid,
			'event_type' => 'take',
			'amount' => (string) $amount,
			'season_id' => (string) $currentSeasonId,
			'matchday' => '0',
			'created_at' => (string) $now,
		), self::T_HISTORY);
	}

	public static function repayFull(WebSoccer $websoccer, DbConnection $db, $teamId) {
		self::changeContract($db, (int) $teamId, static function () use ($websoccer, $db, $teamId) {
			self::repayActiveContract($websoccer, $db, $teamId);
		});
	}

	private static function repayActiveContract(WebSoccer $websoccer, DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		$c = self::findActiveContract($db, $teamId);
		if (!$c) {
			throw new Exception(getMessage('credit_err_no_active'));
		}
		$remaining = max(0, (int) ($c['remaining_to_repay'] ?? 0));
		if ($remaining < 1) {
			self::finishContract($db, (int) ($c['id'] ?? 0), $teamId);
			return;
		}
		$bankName = self::bankNameById($db, (int) ($c['bank_id'] ?? 0));
		$seasonId = self::getCurrentSeasonIdOfTeam($db, $teamId);
		BankAccountDataService::bookDebit($websoccer, $db, $teamId, $remaining, 'credit_repay_subject', $bankName,
			['source_system'=>'credit', 'reference_type'=>'credit_contract', 'reference_id'=>(int) $c['id'], 'season_id'=>$seasonId], true);
		$now = $websoccer->getNowAsTimestamp();
		$db->queryInsert(array(
			'team_id' => (string) $teamId,
			'contract_id' => (string) (int) ($c['id'] ?? 0),
			'event_type' => 'repay_full',
			'amount' => (string) (0 - $remaining),
			'season_id' => (string) self::getCurrentSeasonIdOfTeam($db, $teamId),
			'matchday' => '0',
			'created_at' => (string) $now,
		), self::T_HISTORY);
		self::finishContract($db, (int) ($c['id'] ?? 0), $teamId);
	}

	/**
	 * Reduziert Rest-Spieltage; bei Ablauf wird die Gesamtsumme fällig abgebucht.
	 */
	public static function processInstallmentForMatchday(WebSoccer $websoccer, DbConnection $db, $teamId, $seasonId, $matchday, bool $withinTransaction = false) {
		if ((int) $teamId < 1 || (int) $seasonId < 1 || (int) $matchday < 1) return;
		if (!self::findActiveContract($db, (int) $teamId)) return;
		self::changeContract($db, (int) $teamId, static function () use ($websoccer, $db, $teamId, $seasonId, $matchday) {
			self::advanceContract($websoccer, $db, $teamId, $seasonId, $matchday);
		}, $withinTransaction);
	}

	private static function advanceContract(WebSoccer $websoccer, DbConnection $db, $teamId, $seasonId, $matchday) {
		$teamId = (int) $teamId;
		$seasonId = (int) $seasonId;
		$matchday = (int) $matchday;
		if ($teamId < 1 || $seasonId < 1 || $matchday < 1) return;

		$c = self::findActiveContract($db, $teamId);
		if (!$c) return;
		if ((int) ($c['last_paid_season_id'] ?? 0) === $seasonId && (int) ($c['last_paid_matchday'] ?? 0) === $matchday) {
			return;
		}

		$remainingToRepay = max(0, (int) ($c['remaining_to_repay'] ?? 0));
		$remainingMatchdays = max(0, (int) ($c['remaining_matchdays'] ?? 0));
		if ($remainingToRepay < 1 || $remainingMatchdays < 1) {
			self::finishContract($db, (int) ($c['id'] ?? 0), $teamId);
			return;
		}

		$contractId = (int) $c['id'];
		$db->connection->query("INSERT IGNORE INTO credit_matchday_processed (contract_id,season_id,matchday) VALUES ($contractId,$seasonId,$matchday)");
		if ($db->connection->affected_rows !== 1) return;
		$newRemainingMatchdays = max(0, $remainingMatchdays - 1);
		$newRemainingToRepay = $remainingToRepay;

		$db->queryUpdate(array(
			'remaining_to_repay' => (string) $newRemainingToRepay,
			'remaining_matchdays' => (string) $newRemainingMatchdays,
			'last_paid_season_id' => (string) $seasonId,
			'last_paid_matchday' => (string) $matchday,
		), self::T_CONTRACT, 'id = %d', (int) ($c['id'] ?? 0));

		$now = $websoccer->getNowAsTimestamp();
		// Bei Ablauf: gesamte Restschuld abbuchen (auch wenn Budget ins Minus geht).
		if ($newRemainingMatchdays <= 0) {
			$bankName = self::bankNameById($db, (int) ($c['bank_id'] ?? 0));
			BankAccountDataService::bookDebit($websoccer, $db, $teamId, $remainingToRepay, 'credit_installment_subject', $bankName,
				['source_system'=>'credit', 'reference_type'=>'credit_contract', 'reference_id'=>$contractId, 'season_id'=>$seasonId], true);
			$db->queryInsert(array(
				'team_id' => (string) $teamId,
				'contract_id' => (string) (int) ($c['id'] ?? 0),
				'event_type' => 'installment',
				'amount' => (string) (0 - $remainingToRepay),
				'season_id' => (string) $seasonId,
				'matchday' => (string) $matchday,
				'created_at' => (string) $now,
			), self::T_HISTORY);
			self::finishContract($db, (int) ($c['id'] ?? 0), $teamId);
		}
	}

	private static function finishContract(DbConnection $db, $contractId, $teamId) {
		$contractId = (int) $contractId;
		$teamId = (int) $teamId;
		if ($contractId < 1 || $teamId < 1) return;

		$endedAt = getNowAsTimestamp();
		$currentSeasonId = self::getCurrentSeasonIdOfTeam($db, $teamId);
		$cooldownUntil = ($currentSeasonId > 0) ? ($currentSeasonId + 1) : 0;
		$db->queryUpdate(array(
			'active' => '0',
			'ended_at' => (string) $endedAt,
			'cooldown_until_season_id' => (string) $cooldownUntil,
			'remaining_to_repay' => '0',
			'remaining_matchdays' => '0',
		), self::T_CONTRACT, 'id = %d', $contractId);

		$db->queryInsert(array(
			'team_id' => (string) $teamId,
			'contract_id' => (string) $contractId,
			'event_type' => 'finished',
			'amount' => '0',
			'season_id' => (string) $currentSeasonId,
			'matchday' => '0',
			'created_at' => (string) $endedAt,
		), self::T_HISTORY);
	}

	private static function bankNameById(DbConnection $db, $bankId) {
		$bankId = (int) $bankId;
		$r = $db->querySelect('name', self::T_BANK, 'id = %d', $bankId, 1);
		$row = $r->fetch_array();
		$r->free();
		return $row ? (string) ($row['name'] ?? 'Bank') : 'Bank';
	}

	private static function getCurrentSeasonIdOfTeam(DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		$res = $db->querySelect('liga_id', 'verein', 'id = %d', $teamId, 1);
		$t = $res->fetch_array();
		$res->free();
		$leagueId = (int) ($t['liga_id'] ?? 0);
		if ($leagueId < 1) return 0;
		$sr = $db->querySelect('id', 'saison', 'liga_id = %d AND beendet = \'0\' ORDER BY id DESC', $leagueId, 1);
		$s = $sr->fetch_array();
		$sr->free();
		return (int) ($s['id'] ?? 0);
	}

	private static function inferLeagueMatchdaysPerSeasonForTeam(DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		$seasonId = self::getCurrentSeasonIdOfTeam($db, $teamId);
		if ($seasonId < 1) return 34;
		try {
			$res = $db->querySelect('MAX(spieltag) AS md', 'spiel', '(home_verein = %d OR gast_verein = %d) AND saison_id = %d AND spieltyp = \'Ligaspiel\'', array($teamId, $teamId, $seasonId), 1);
			$row = $res->fetch_array();
			$res->free();
			$md = (int) ($row['md'] ?? 34);
			return max(1, min(60, $md));
		} catch (\Throwable $e) {
			return 34;
		}
	}
}

