<?php

require_once __DIR__.'/RmdSpotlightService.class.php';
require_once __DIR__.'/RmdOfficialNotice.class.php';

/** Kontrolliertes Admin-Storno abgeschlossener Direkttransfers. */
class TransferReversalService {
	public static function recent(DbConnection $db, $limit = 50) {
		$limit = max(1, min(200, (int) $limit));
        $loanColumn=RmdSpotlightService::query($db,"SHOW COLUMNS FROM transfer LIKE 'directtransfer_is_loan'");
        $loan=$loanColumn?" OR T.directtransfer_is_loan='1'":'';
		$sql = "SELECT T.*,P.vorname,P.nachname,P.kunstname,S.name AS seller_name,B.name AS buyer_name"
			. " FROM transfer T LEFT JOIN spieler P ON P.id=T.spieler_id LEFT JOIN verein S ON S.id=T.seller_club_id LEFT JOIN verein B ON B.id=T.buyer_club_id"
			. " WHERE COALESCE(T.reversed_at,0)=0 AND (T.directtransfer_amount>0 OR T.directtransfer_player1>0 OR T.directtransfer_player2>0$loan)"
			. " ORDER BY T.datum DESC,T.id DESC LIMIT " . $limit;
		$q = @$db->connection->query($sql); $out = array();
		while ($q && ($row = $q->fetch_array())) { $out[] = $row; }
		if ($q) $q->free(); return $out;
	}

	public static function reverse(WebSoccer $websoccer, DbConnection $db, $transferId, $adminId, $reason) {
		$reason = trim((string) $reason);
		if ($reason === '' || mb_strlen($reason)>255) throw new DomainException('Bitte einen Stornogrund mit höchstens 255 Zeichen angeben.');
		$now = getNowAsTimestamp(); $group = 'TR-' . (int) $transferId . '-' . $now;
		$query = static fn($sql,$args) => RmdSpotlightService::query($db,$sql,$args);
		if (!$db->connection->begin_transaction()) throw new RuntimeException('Storno konnte nicht gestartet werden.');
		try {
			$t = $query('SELECT * FROM transfer WHERE id=? AND COALESCE(reversed_at,0)=0 FOR UPDATE',[(int)$transferId])[0] ?? null;
			if (!$t) throw new DomainException('Der Transfer wurde nicht gefunden oder bereits storniert.');
			if ((int) ($t['directtransfer_is_loan'] ?? 0) === 1) throw new DomainException('Leihen werden über die Leihverwaltung beendet.');
			if ((int) ($t['installment_seasons'] ?? 1) > 1) throw new DomainException('Raten-Transfers müssen zuerst in der Ratenverwaltung geprüft werden.');
			if (!empty($t['directtransfer_player1']) || !empty($t['directtransfer_player2'])) {
				throw new DomainException('Tauschgeschäfte benötigen eine administrative Prüfung der zusammengehörigen Transfers.');
			}
			$playerId = (int)$t['spieler_id'];
			$expected = (int)$t['buyer_club_id'];
			$target = (int)$t['seller_club_id'];
			if ($playerId<1 || $expected<1 || $target<1 || $expected===$target) {
				throw new DomainException('Der Transferdatensatz ist unvollständig.');
			}
			$p = $query('SELECT verein_id,lending_owner_id FROM spieler WHERE id=? FOR UPDATE',[$playerId])[0] ?? null;
			if (!$p || (int)$p['verein_id']!==$expected || !empty($p['lending_owner_id']))
				throw new DomainException('Spieler #'.$playerId.' ist verliehen oder nicht mehr beim erwarteten Verein.');
			$later = $query('SELECT id FROM transfer WHERE spieler_id=? AND COALESCE(reversed_at,0)=0
				AND (datum>? OR (datum=? AND id>?)) LIMIT 1',[$playerId,(int)$t['datum'],(int)$t['datum'],(int)$t['id']]);
			if ($later) throw new DomainException('Für Spieler #'.$playerId.' existiert ein späterer Transfer.');
			$db->queryUpdate(array('verein_id'=>(string)$target,'lending_owner_id'=>'0','transfermarkt'=>'0','last_team_change_date'=>(string)$now), 'spieler', 'id=%d', $playerId);
			$db->queryUpdate(array('status'=>'inactive'), 'transfer_player_clause', "player_id=%d AND source_team_id=%d AND status='active'", array($playerId,$expected));
			$amount = max(0, (int) ($t['directtransfer_amount'] ?? 0));
			if ($amount > 0) {
				$meta = ['source_system'=>'transfer','reference_type'=>'transfer','reference_id'=>(int)$transferId,
					'reference_player_id'=>(int)$t['spieler_id'],'force'=>true];
				if (!BankAccountDataService::bookCredit($websoccer,$db,(int)$t['buyer_club_id'],$amount,'transfer_reversal_subject','Admin-Storno',$meta,true)
					|| !BankAccountDataService::bookDebit($websoccer,$db,(int)$t['seller_club_id'],$amount,'transfer_reversal_subject','Admin-Storno',$meta,true)) {
					throw new RuntimeException('Die Gegenbuchungen konnten nicht ausgeführt werden.');
				}
			}
			require_once __DIR__.'/TransferHypeService.class.php';
			TransferHypeService::reverseEffects($websoccer,$db,$t);
			$query('UPDATE transfer SET reversed_at=?,reversed_by=?,reversal_reason=?,reversal_group=? WHERE id=?',
				[$now,(int)$adminId,$reason,$group,(int)$transferId]);
			$db->queryInsert(array('transfer_id'=>(string)(int)$transferId,'reversal_group'=>$group,'admin_id'=>(string)(int)$adminId,'reason'=>$reason,'snapshot_json'=>json_encode($t,JSON_UNESCAPED_UNICODE),'created_at'=>(string)$now),'transfer_reversal_audit',array('snapshot_json'));
			foreach (array_unique([(int)$t['seller_user_id'],(int)$t['buyer_user_id']]) as $userId) {
				if (!$userId || !$query("SELECT id FROM user WHERE id=? AND status='1'",[$userId])) continue;
				RmdOfficialNotice::send($db,$userId,'both','Transferentscheidung','Transfer #'.(int)$transferId.' wurde rückabgewickelt. '.$reason,'messages');
			}
			if (!$db->connection->commit()) throw new RuntimeException('Storno konnte nicht gespeichert werden.');
		} catch (Throwable $e) { @$db->connection->rollback(); throw $e; }
		return true;
	}
}

?>
