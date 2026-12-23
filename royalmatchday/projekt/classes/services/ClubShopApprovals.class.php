<?php

final class ClubShopApprovals {
    public static function limits(DbConnection $db,int $club): array {
        $defaults=['order_limit'=>50000,'utilization'=>85,'margin'=>20];
        if (!ClubManagementService::ready($db)) return $defaults;
        return array_replace($defaults,ClubManagementService::query($db,'SELECT order_limit,utilization,margin
            FROM club_shop_automation_limits WHERE club_id=?',[$club])[0]??[]);
    }

    public static function saveLimits(DbConnection $db,int $club,array $input): void {
        if (!ClubManagementService::ready($db)) return;
        $limits=self::limits($db,$club);
        $order=max(0,min(100000000,(int)($input['order_limit']??$limits['order_limit'])));
        $used=max(10,min(100,(int)($input['utilization']??$limits['utilization'])));
        $margin=max(0,min(90,(int)($input['margin']??$limits['margin'])));
        ClubManagementService::query($db,'INSERT INTO club_shop_automation_limits VALUES (?,?,?,?)
            ON DUPLICATE KEY UPDATE order_limit=?,utilization=?,margin=?',[$club,$order,$used,$margin,$order,$used,$margin]);
    }

    public static function check(WebSoccer $env,DbConnection $db,int $club,array $item,int $quantity,int $cost): void {
        $limits=self::limits($db,$club);
        $capacity=FanshopDataService::getStorageCapacity($db,$club);
        $reserved=FanshopDataService::getReservedStorage($db,$club);
        $prices=FanshopDataService::getClubPrices($db,$club,[$item]);
        $price=(float)$prices[$item['id']];
        $share=ClubShopSales::isKit($item)?(int)(ClubShopSales::outfitter($db,$club)['sales_pct']??0):0;
        $margin=$price>0 ? 100*(1-$cost/max(1,$quantity*$price))-$share : -1;
        if ($cost>$limits['order_limit'] || $reserved+$quantity>floor($capacity*$limits['utilization']/100)
            || $margin<$limits['margin']) {
            throw new BusinessRuleException('Der Auftrag überschreitet Kosten- oder Lagergrenzen oder unterschreitet die Mindestmarge.');
        }
    }

    public static function propose(WebSoccer $env,DbConnection $db,int $club,int $staff,array $products): void {
        if (!ClubManagementService::ready($db)) return;
        foreach ($products as $item) {
            if (!empty($item['is_player_product']) || !($item['listed']??true) || FanshopDataService::getInventory($db,$club,(int)$item['id'])>5) continue;
            $product=(int)$item['id'];
            if (FanshopDataService::getPendingQuantity($db,$club,$product)>0) continue;
            $quantity=max(50,min(500,(int)floor(FanshopDataService::getStorageCapacity($db,$club)*.03)));
            $cost=max(1,(int)round($quantity*ClubShopSales::unitCost($env,$db,$club,$item)));
            try { self::check($env,$db,$club,$item,$quantity,$cost); }
            catch (BusinessRuleException $outOfLimits) { continue; }
            $now=getNowAsTimestamp();
            ClubManagementService::query($db,"UPDATE club_management_proposal SET status='expired' WHERE club_id=? AND status='pending' AND expires_at<=?",[$club,$now]);
            $statement=$db->connection->prepare("INSERT IGNORE INTO club_management_proposal
                (club_id,manager_id,staff_id,kind,subject_id,quantity,cost,created_at,expires_at)
                SELECT V.id,V.user_id,?,'shop_production',?,?,?,?,? FROM verein V
                WHERE V.id=? AND V.user_id>0 AND V.status=1
                AND NOT EXISTS (SELECT 1 FROM club_management_proposal P WHERE P.club_id=V.id AND P.subject_id=?
                    AND P.kind='shop_production' AND P.created_at>?)");
            try {
                $statement->execute([$staff,$product,$quantity,$cost,$now,$now+3*86400,$club,$product,$now-7*86400]);
                if ($statement->affected_rows>0) break;
            } finally {
                $statement->close();
            }
        }
    }

    public static function pending(DbConnection $db,int $club,int $manager): array {
        if (!ClubManagementService::ready($db) || !MerchandisingService::ready($db)) return [];
        return ClubManagementService::query($db,"SELECT P.*,I.name product,M.name employee,
            ROUND(COALESCE(C.price,I.default_price)*P.quantity) AS possible_revenue FROM club_management_proposal P
            JOIN fanshop_products I ON I.id=P.subject_id JOIN staff_member M ON M.id=P.staff_id
            LEFT JOIN fanshop_price C ON C.verein_id=P.club_id AND C.product_id=P.subject_id
            WHERE P.club_id=? AND P.manager_id=? AND P.kind='shop_production' AND P.status='pending' AND P.expires_at>? ORDER BY P.created_at DESC LIMIT 12",
            [$club,$manager,getNowAsTimestamp()]);
    }

    public static function decide(WebSoccer $env,DbConnection $db,int $club,int $manager,int $id,bool $approve): void {
        if (!ClubManagementService::ready($db)) throw new BusinessRuleException('Die Genehmigungszentrale ist derzeit nicht verfügbar.');
        FanCenterService::atomic($db,static function () use ($env,$db,$club,$manager,$id,$approve) {
            CampusCenterService::lockClub($db,$club,$manager);
            $row=ClubManagementService::query($db,"SELECT * FROM club_management_proposal WHERE id=? AND club_id=?
                AND manager_id=? AND kind='shop_production' AND status='pending' AND expires_at>? FOR UPDATE",[$id,$club,$manager,getNowAsTimestamp()])[0]??[];
            if (!$row) throw new BusinessRuleException('Der Vorschlag ist nicht mehr offen.');
            if ($approve) {
                $staff=StaffsDataService::getActiveFanshopManager($env,$db,$club);
                $modes=MerchandisingService::policy($db,$club)['modes'];
                if ((int)($staff['id']??0)!==(int)$row['staff_id'] || !in_array('review',[$modes['planning'],$modes['restock']],true)) {
                    throw new BusinessRuleException('Der zuständige Mitarbeiter oder die Delegation hat sich geändert.');
                }
                FanshopDataService::placeProduction($env,$db,$club,(int)$row['subject_id'],(int)$row['quantity'],0,(int)$row['cost']);
            }
            ClubManagementService::query($db,'UPDATE club_management_proposal SET status=? WHERE id=?',[$approve?'approved':'declined',$id]);
        });
    }
}
