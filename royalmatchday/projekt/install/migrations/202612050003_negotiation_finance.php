<?php
return static function (DbConnection $db): void {
    $hasColumn = static function (string $table, string $column) use ($db): bool {
        $result = $db->connection->query("SHOW COLUMNS FROM $table LIKE '$column'");
        $exists = $result->num_rows > 0;
        $result->free();
        return $exists;
    };
    if (!$hasColumn('transfer_installment_plan', 'residual_paid_upfront')) {
        $db->connection->query('ALTER TABLE transfer_installment_plan ADD residual_paid_upfront TINYINT UNSIGNED NOT NULL DEFAULT 0');
    }
    if (!$hasColumn('player_loan_contract', 'purchase_contract_json')) {
        $db->connection->query('ALTER TABLE player_loan_contract ADD purchase_contract_json JSON NULL');
    }
    $status = $db->connection->query("SHOW COLUMNS FROM player_loan_contract LIKE 'status'");
    $definition = $status->fetch_assoc();
    $status->free();
    if (preg_match('/^varchar\(([0-9]+)\)$/i', (string) ($definition['Type'] ?? ''), $matches)
            && (int) $matches[1] < 32) {
        $db->connection->query("ALTER TABLE player_loan_contract MODIFY status VARCHAR(32) NOT NULL DEFAULT 'active'");
    }
    // Register the historical payment only when both sides have a matching player-linked booking.
    if ($hasColumn('konto', 'reference_player_id')) {
        $db->connection->query("UPDATE transfer_installment_plan P SET P.residual_paid_upfront=1
            WHERE P.status='active' AND P.seasons_paid>0 AND P.residual_amount>0 AND P.residual_paid_upfront=0
              AND EXISTS(SELECT 1 FROM konto K WHERE K.verein_id=P.buyer_club_id
                  AND K.reference_player_id=P.player_id AND K.verwendung='directtransfer_subject'
                  AND K.betrag=-(P.amount_per_season+P.residual_amount) AND K.datum BETWEEN P.created_ts-10 AND P.created_ts+10)
              AND EXISTS(SELECT 1 FROM konto K WHERE K.verein_id=P.seller_club_id
                  AND K.reference_player_id=P.player_id AND K.verwendung='directtransfer_subject'
                  AND K.betrag=P.amount_per_season+P.residual_amount AND K.datum BETWEEN P.created_ts-10 AND P.created_ts+10)");
    }
};
