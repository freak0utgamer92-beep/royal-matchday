<?php

final class RmdNegotiationFinance {
    private static function spread(int $value, int $seasons, int $offset, array &$target): void {
        if ($value <= 0) return;
        $first = AdvancedTransferDataService::firstInstallmentAmount($value, $seasons);
        for ($i = 0; $i < $seasons; $i++) {
            $slot = $offset + $i;
            $target[$slot] = ($target[$slot] ?? 0) + ($i === 0 ? $first : intdiv($value, $seasons));
        }
    }

    private static function amounts(array $offer, ?int $existingSalary): array {
        $terms = TransferNegotiationService::clubTerms($offer);
        $fee = $salary = $option = [];
        $usesContract = !empty($offer['player_contract_terms_json']) || (int) ($offer['contract_salary'] ?? 0) > 0;
        $fullSeasons = min(6, max(0, (int) ($offer['contract_matches'] ?? 0)));
        $contractSalary = (int) ($offer['contract_salary'] ?? 0);
        $loanSalaryUnknown = false;
        if ($terms['loan']) {
            $loanSeasons = max(1, min(2, $terms['loan_seasons']));
            $fee[0] = $terms['loan_fee'];
            $loanSalaryUnknown = $existingSalary === null;
            if ($existingSalary !== null) {
                for ($i = 0; $i < $loanSeasons; $i++) {
                    $salary[$i] = $existingSalary - (int) round($existingSalary * $terms['salary_share'] / 100);
                }
            }
            if ($terms['buy_obligation_enabled'] && $terms['buy_obligation'] > 0) {
                self::spread($terms['buy_obligation'], min(5,$terms['buy_obligation_installments']), $loanSeasons, $fee);
                if ($usesContract) {
                    for ($i = 0; $i < $fullSeasons; $i++) $salary[$loanSeasons + $i] = $contractSalary;
                }
            } elseif ($terms['buy_option'] > 0) {
                self::spread($terms['buy_option'], min(5,$terms['buy_option_installments']), $loanSeasons, $option);
            }
        } else {
            self::spread($terms['amount'], max(1, min(5, $terms['installments'])), 0, $fee);
            if ($usesContract) {
                for ($i = 0; $i < $fullSeasons; $i++) $salary[$i] = $contractSalary;
            }
        }
        return [
            'fee'=>$fee, 'salary'=>$salary, 'option'=>$option, 'loan_salary_unknown'=>$loanSalaryUnknown,
            'bonus'=>$terms['loan'] ? 0 : $terms['bonus_amount'], 'resale'=>$terms['loan'] ? 0 : $terms['resale_pct'],
            'bonuses'=>$usesContract ? array_filter(array_intersect_key($offer,array_flip([
                'contract_goal_bonus','contract_appearance_bonus','contract_assist_bonus','contract_title_bonus','contract_clean_sheet_bonus'
            ])), static fn($value)=>(int) $value > 0) : [],
        ];
    }

    /** Relative league seasons; no dates are invented for uncreated seasons. */
    public static function project(array $offer, ?int $loanSalary, array $plans, array $agreements, array $activeLoans = []): array {
        $amounts = self::amounts($offer, $loanSalary);
        $expenses = $income = $agreed = [];
        foreach ($plans as $plan) {
            $paid = (int) $plan['seasons_paid'];
            $remaining = min(8, (int) $plan['seasons_total'] - $paid);
            $offset = !empty($plan['paid_this_period']) ? 1 : 0;
            for ($n=0; $n<$remaining; $n++) {
                $next = FinanceSeasonSettlementService::nextInstallment(array_replace($plan, ['seasons_paid'=>$paid+$n]));
                $season = $offset+$n;
                if ($plan['flow'] === 'in') $income[$season] = ($income[$season] ?? 0) + $next;
                else $expenses[$season] = ($expenses[$season] ?? 0) + $next;
            }
        }
        foreach ($agreements as $agreement) {
            $terms = self::amounts($agreement, isset($agreement['current_salary']) ? (int) $agreement['current_salary'] : null);
            foreach (['fee','salary'] as $kind) {
                foreach ($terms[$kind] as $i=>$amount) $agreed[$i] = ($agreed[$i] ?? 0) + $amount;
            }
        }
        foreach ($activeLoans as $loan) {
            $offset = (int) ($loan['end_ts'] ?? 0) > 0 ? 0 : max(1, min(2, (int) $loan['loan_seasons_remaining']));
            self::spread((int) $loan['buy_obligation_price'], max(1,min(5,(int) $loan['buy_obligation_installment_seasons'])), $offset, $agreed);
            if (!empty($loan['purchase_contract_json'])) {
                $contract = json_decode($loan['purchase_contract_json'], true);
                for ($i=0; $i<min(6,(int) ($contract['contract_matches'] ?? 0)); $i++) {
                    $year=$offset+$i;
                    $agreed[$year]=($agreed[$year] ?? 0) + (int) ($contract['contract_salary'] ?? 0);
                }
            }
        }
        $count = max(array_merge([0],array_keys($amounts['fee']),array_keys($amounts['salary']),array_keys($amounts['option']),
            array_keys($expenses),array_keys($income),array_keys($agreed)))+1;
        $rows = [];
        for ($i=0; $i<$count; $i++) {
            $fee=$amounts['fee'][$i] ?? 0;
            $salary=$amounts['salary'][$i] ?? 0;
            $open=$expenses[$i] ?? 0;
            $gross=$fee+$salary+$open+($agreed[$i] ?? 0);
            $rows[]=['season'=>$i+1, 'fee'=>$fee, 'salary'=>$salary, 'option'=>$amounts['option'][$i] ?? 0,
                'open'=>$open, 'income'=>$income[$i] ?? 0, 'agreed'=>$agreed[$i] ?? 0, 'net'=>$gross-($income[$i] ?? 0)];
        }
        return $amounts + ['rows'=>$rows, 'new_total'=>array_sum($amounts['fee'])+array_sum($amounts['salary'])];
    }

    public static function forOffer(DbConnection $db, int $clubId, array $offer, array $player): array {
        $plans = FinanceSeasonSettlementService::openPlans($db, [$clubId]);
        $leagues = array_unique(array_map('intval',array_column($plans,'buyer_league')));
        $latest = $receipts = [];
        if ($leagues) {
            $current = $db->querySelect('liga_id,MAX(id) AS season_id','saison',
                "beendet='0' AND liga_id IN (".implode(',',$leagues).') GROUP BY liga_id');
            foreach ($current as $row) $latest[(int) $row['liga_id']]=(int) $row['season_id'];
            $current->free();
        }
        if ($latest) {
            $result=$db->querySelect('kind,season_id,reference_id','finance_season_settlement',
                "kind IN ('installment','youth_installment') AND season_id IN (".implode(',',array_values($latest)).')');
            foreach ($result as $row) $receipts[$row['kind']][(int) $row['season_id']][(int) $row['reference_id']]=true;
            $result->free();
        }
        foreach ($plans as &$plan) {
            $kind=$plan['youth'] ? 'youth_installment' : 'installment';
            $period=$latest[(int) $plan['buyer_league']] ?? 0;
            $plan['paid_this_period']=isset($receipts[$kind][$period][(int) $plan['id']]);
            $plan['flow']=(int) $plan['buyer_club_id'] === $clubId ? 'out' : 'in';
        }
        unset($plan);
        $result=$db->querySelect('O.*, P.vertrag_gehalt AS current_salary','transfer_offer O JOIN spieler P ON P.id=O.player_id',
            "O.sender_club_id=%d AND O.id<>%d AND O.club_status='accepted' AND O.player_status='accepted'
             AND O.rejected_date=0 AND (O.admin_approval_pending=1 OR O.expires_at=0 OR O.expires_at>=%d)",
            [$clubId,(int) $offer['id'],getNowAsTimestamp()]);
        $agreements=$result->fetch_all(MYSQLI_ASSOC);
        $result->free();
        $result=$db->querySelect('*','player_loan_contract',
            "borrower_team_id=%d AND status='active' AND buy_obligation='1' AND buy_obligation_price>0",$clubId);
        $loans=$result->fetch_all(MYSQLI_ASSOC);
        $result->free();
        $loanSalary=($offer['club_status'] ?? '') === 'accepted' && isset($player['player_contract_salary'])
            ? (int) $player['player_contract_salary'] : null;
        return self::project($offer,$loanSalary,$plans,$agreements,$loans);
    }
}
