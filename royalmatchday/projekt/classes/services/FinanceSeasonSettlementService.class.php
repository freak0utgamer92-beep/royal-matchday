<?php

/** Applies a recurring finance obligation once per league season and reference. */
final class FinanceSeasonSettlementService {
	public static function once(DbConnection $db, string $kind, int $seasonId, int $referenceId, callable $settle): void {
		if ($seasonId < 1 || $referenceId < 1) throw new InvalidArgumentException('Saison und Buchungsreferenz sind erforderlich.');
		$connection = $db->connection;
		$connection->begin_transaction();
		try {
			$claim = $connection->prepare('INSERT IGNORE INTO finance_season_settlement (kind,season_id,reference_id) VALUES (?,?,?)');
			$claim->bind_param('sii', $kind, $seasonId, $referenceId);
			$claim->execute();
			$acquired = $claim->affected_rows === 1;
			$claim->close();
			if ($acquired) $settle();
			$connection->commit();
		} catch (Throwable $error) {
			$connection->rollback();
			throw $error;
		}
	}

	public static function nextInstallment(array $plan): int {
		$left = (int) $plan['seasons_total'] - (int) $plan['seasons_paid'];
		return $left > 0 ? max(0, (int) $plan['amount_per_season'] + ($left === 1 && empty($plan['residual_paid_upfront']) ? (int) $plan['residual_amount'] : 0)) : 0;
	}

	private static function planTable(bool $youth): string {
		return $youth ? 'youth_transfer_installment_plan' : 'transfer_installment_plan';
	}

	public static function openPlans(DbConnection $db, array $clubs): array {
		$ids = implode(',', array_map('intval', $clubs));
		$plans = [];
		foreach ([false,true] as $youth) {
			if ($youth && !getConfig('youth_enabled', 1)) continue;
			$table = self::planTable($youth);
			$exists = $db->connection->query("SHOW TABLES LIKE '$table'");
			$available = $exists->num_rows > 0;
			$exists->free();
			if (!$available && $youth) continue;
			$result = $db->querySelect('P.*,B.name AS buyer_name,S.name AS seller_name,B.liga_id AS buyer_league',
				"$table P INNER JOIN verein B ON B.id=P.buyer_club_id INNER JOIN verein S ON S.id=P.seller_club_id",
				"P.status='active' AND (P.buyer_club_id IN ($ids) OR P.seller_club_id IN ($ids)) ORDER BY P.id DESC");
			foreach ($result as $row) {
				$row['youth'] = $youth;
				$plans[] = $row;
			}
			$result->free();
		}
		return $plans;
	}

	public static function installments(WebSoccer $env, DbConnection $db, int $leagueId, int $seasonId, bool $youth): void {
		$table = self::planTable($youth);
		$rows = $db->querySelect('P.id', "$table P INNER JOIN verein B ON B.id=P.buyer_club_id",
			"P.status='active' AND B.liga_id=%d ORDER BY P.id", [$leagueId]);
		foreach ($rows as $row) {
			$id = (int) $row['id'];
			self::once($db, $youth ? 'youth_installment' : 'installment', $seasonId, $id,
				static function () use ($env, $db, $table, $id, $seasonId, $youth) {
					self::payInstallment($env, $db, $table, $id, $seasonId, $youth);
				});
		}
		$rows->free();
	}

	private static function payInstallment(WebSoccer $env, DbConnection $db, string $table, int $id, int $seasonId, bool $youth): void {
		$result = $db->querySelect('P.*,B.name AS buyer_name,S.name AS seller_name',
			"$table P LEFT JOIN verein B ON B.id=P.buyer_club_id LEFT JOIN verein S ON S.id=P.seller_club_id",
			"P.id=%d AND P.status='active' FOR UPDATE", [$id]);
		$row = $result->fetch_assoc();
		$result->free();
		if (!$row) return;
		$buyer = (int) $row['buyer_club_id'];
		$seller = (int) $row['seller_club_id'];
		if ($buyer < 1 || $seller < 1 || $buyer === $seller || !$row['buyer_name'] || !$row['seller_name']) {
			$db->queryUpdate(['status'=>'cancelled'], $table, 'id=%d', [$id]);
			return;
		}
		$amount = self::nextInstallment($row);
		$paid = min((int) $row['seasons_total'], (int) $row['seasons_paid'] + 1);
		$metadata = ['source_system'=>'transfer', 'reference_type'=>$table, 'reference_id'=>$id, 'season_id'=>$seasonId];
		$metadata[$youth ? 'reference_youthplayer_id' : 'reference_player_id'] = (int) ($youth ? $row['youthplayer_id'] : $row['player_id']);
		if ($amount > 0) {
			if (!BankAccountDataService::bookDebit($env, $db, $buyer, $amount, 'transfer_installment_subject', $row['seller_name'], $metadata, true)) return;
			BankAccountDataService::bookCredit($env, $db, $seller, $amount, 'transfer_installment_subject', $row['buyer_name'], $metadata, true);
		}
		$db->queryUpdate(['seasons_paid'=>$paid, 'last_paid_ts'=>$env->getNowAsTimestamp(),
			'status'=>$paid >= (int) $row['seasons_total'] ? 'completed' : 'active'], $table, 'id=%d', [$id]);
	}

	public static function settlePerformanceClause(WebSoccer $env, DbConnection $db, int $clauseId): void {
		$db->connection->begin_transaction();
		try {
			$result = $db->querySelect('C.*,P.verein_id,P.st_tore,P.st_assists,P.st_spiele',
				'transfer_player_clause C INNER JOIN spieler P ON P.id=C.player_id',
				"C.id=%d AND C.status='active' AND C.triggered='0' AND C.clause_type='performance' FOR UPDATE", [$clauseId]);
			$row = $result->fetch_assoc();
			$result->free();
			$columns = ['goals'=>'st_tore','assists'=>'st_assists','matches'=>'st_spiele'];
			$column = $columns[$row['metric'] ?? ''] ?? null;
			if ($row && $column && (int) $row[$column] >= (int) $row['target_value']) {
				$team = (int) $row['verein_id'];
				$amount = (int) $row['value_amount'];
				if ($team > 0 && $amount > 0) {
					$booked=BankAccountDataService::bookDebit($env, $db, $team, $amount, 'match_bonuspayment_subject', 'match_salarypayment_sender',
						['source_system'=>'transfer', 'reference_type'=>'transfer_player_clause', 'reference_id'=>$clauseId,
							'reference_player_id'=>(int) $row['player_id'], 'idempotency_key'=>'transfer-clause:'.$clauseId], true);
                    if (!$booked && LeagueVisibilityService::clubUnderProtection($db,$team)) {
                        $db->connection->commit();
                        return;
                    }
				}
				$db->queryUpdate(['triggered'=>'1','status'=>'triggered','triggered_ts'=>$env->getNowAsTimestamp()], 'transfer_player_clause', 'id=%d', [$clauseId]);
			}
			$db->connection->commit();
		} catch (Throwable $error) {
			$db->connection->rollback();
			throw $error;
		}
	}

}

