<?php

require_once __DIR__.'/RmdSpotlightService.class.php';

final class RmdTransferReviewSignals {
    public static function forTransfers(DbConnection $db,array $transferIds): array {
        $ids=array_values(array_unique(array_filter(array_map('intval',$transferIds))));
        if (!$ids) return [];
        $marks=implode(',',array_fill(0,count($ids),'?'));
        $rows=RmdSpotlightService::query($db,"SELECT T.id,T.directtransfer_amount,T.directtransfer_player1,T.directtransfer_player2,T.datum,
            P.marktwert,P.w_staerke,P.age,P.potenzial,
            COALESCE(X.marktwert,0)+COALESCE(Y.marktwert,0) AS exchange_value,
            COALESCE(NULLIF(S.user_id_actual,0),S.user_id,0) AS seller_now,
            COALESCE(NULLIF(B.user_id_actual,0),B.user_id,0) AS buyer_now,
            T.seller_user_id,T.buyer_user_id,
            (SELECT COUNT(*) FROM transfer H WHERE H.seller_club_id=T.seller_club_id AND H.buyer_club_id=T.buyer_club_id
                AND H.id<>T.id AND H.datum BETWEEN T.datum-2592000 AND T.datum AND H.directtransfer_amount>0 AND COALESCE(H.reversed_at,0)=0) AS repeat_transfers
            FROM transfer T JOIN spieler P ON P.id=T.spieler_id
            JOIN verein S ON S.id=T.seller_club_id JOIN verein B ON B.id=T.buyer_club_id
            LEFT JOIN spieler X ON X.id=T.directtransfer_player1 LEFT JOIN spieler Y ON Y.id=T.directtransfer_player2
            WHERE T.id IN ($marks)",$ids);
        $loans=[];
        if (RmdSpotlightService::query($db,"SHOW TABLES LIKE 'player_loan_contract'")) {
            $loans=array_column(RmdSpotlightService::query($db,"SELECT T.id,L.loan_fee,L.buy_option_price,L.buy_obligation_price
                FROM transfer T JOIN player_loan_contract L ON L.id=(
                    SELECT Z.id FROM player_loan_contract Z
                    WHERE Z.player_id=T.spieler_id AND Z.lender_team_id=T.seller_club_id
                        AND Z.borrower_team_id=T.buyer_club_id AND ABS(Z.start_ts-T.datum)<=86400
                    ORDER BY ABS(Z.start_ts-T.datum),Z.id DESC LIMIT 1)
                WHERE T.id IN ($marks)",$ids),null,'id');
        }
        $result=[];
        foreach ($rows as $row) {
            $value=(int)$row['marktwert'];
            $amount=(int)$row['directtransfer_amount']+(int)$row['exchange_value'];
            $isExchange=$row['directtransfer_player1'] || $row['directtransfer_player2'];
            $loan=$loans[$row['id']]??null;
            $reasons=[];
            $deviation=null;
            if ($value>0 && $loan) {
                if ($loan['loan_fee']>0.5*$value) $reasons[]='Leihgebühr über 50 % des aktuellen Marktwerts';
                $option=max((int)$loan['buy_option_price'],(int)$loan['buy_obligation_price']);
                if ($option && ($option<0.5*$value || $option>2*$value)) $reasons[]='Kaufoption oder Kaufpflicht weicht stark vom aktuellen Marktwert ab';
            }
            if ($value>0 && !$loan) {
                $deviation=round(100*($amount-$value)/$value,1);
                if ($deviation<=-50 || $deviation>=100) $reasons[]=$isExchange
                    ? 'Tauschpaket weicht stark vom aktuellen Marktwert ab'
                    : 'Ablöse weicht stark vom aktuellen Marktwert ab';
            }
            if ($row['repeat_transfers']>=2) $reasons[]='Mindestens drei Transfers in dieselbe Richtung innerhalb von 30 Tagen';
            if (($row['seller_user_id'] && (int)$row['seller_user_id']!==(int)$row['seller_now'])
                || ($row['buyer_user_id'] && (int)$row['buyer_user_id']!==(int)$row['buyer_now'])) {
                $reasons[]='Mindestens einer der damaligen Manager betreut den Verein heute nicht mehr';
            }
            $result[$row['id']]=['value'=>$value,'deviation'=>$deviation,'reasons'=>$reasons,
                'strength'=>(int)$row['w_staerke'],'age'=>(int)$row['age'],'potential'=>(int)$row['potenzial']];
        }
        return $result;
    }
}
