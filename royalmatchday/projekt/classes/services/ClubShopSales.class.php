<?php

final class ClubShopSales {
    public const INTERNATIONAL_LEVEL=15;
    public const SETUP_COST=10000;
    public const SEASON_COST=5000;

    public static function manage(WebSoccer $env,DbConnection $db,int $club,int $manager,string $action,int $order=0): void {
        if (!ClubManagementService::ready($db)) throw new BusinessRuleException('Das Vereinsmanagement ist noch nicht eingerichtet.');
        $db->connection->begin_transaction();
        try {
            CampusCenterService::lockClub($db,$club);
            $owner=ClubManagementService::query($db,"SELECT user_id FROM verein WHERE id=? AND status=1 AND nationalteam='0' AND is_reserve=0",[$club])[0]['user_id']??0;
            if ($manager<1 || (int)$owner!==$manager || !MerchandisingService::activeSeason($db,$club)) {
                throw new BusinessRuleException('Diese Vertriebsentscheidung ist für deinen Verein nicht verfügbar.');
            }
            if ($action==='preorder') self::openPreorder($env,$db,$club,$order);
            elseif (in_array($action,['open','pause'],true)) self::setInternational($env,$db,$club,$action==='open');
            else throw new BusinessRuleException('Ungültige Vertriebsentscheidung.');
            $db->connection->commit();
        } catch (Throwable $error) {
            $db->connection->rollback();
            throw $error;
        }
    }

    private static function openPreorder(WebSoccer $env,DbConnection $db,int $club,int $order): void {
        $now=getNowAsTimestamp();
        $job=ClubManagementService::query($db,'SELECT * FROM fanshop_production WHERE id=? AND verein_id=? AND completes_at>? FOR UPDATE',[$order,$club,$now])[0]??null;
        if (!$job || ClubManagementService::query($db,'SELECT production_id FROM club_shop_preorder WHERE production_id=?',[$order])) {
            throw new BusinessRuleException('Dieser Produktionsauftrag kann nicht für Vorbestellungen geöffnet werden.');
        }
        $products=FanshopDataService::getActiveProducts($db,FanshopDataService::getClubFanshopLevel($db,$club),$club);
        $product=array_column($products,null,'id')[$job['product_id']]??null;
        if (!$product) throw new BusinessRuleException('Dieses Produkt ist momentan nicht im regulären Sortiment verfügbar.');
        $price=max(1,(int)round(FanshopDataService::getPrice($db,$club,$job['product_id'],$product)));
        $context=FanshopDataService::getCommercialDemandContext($env,$db,$club);
        $interest=max(.05,min(.8,.65*$context['total_factor']*$product['popularity']/100
            *MerchandisingService::elasticity($price,(float)$product['default_price'])));
        $quantity=(int)floor($job['quantity']*$interest);
        if (!$quantity) throw new BusinessRuleException('Für diese Auflage und diesen Preis werden keine Vorbestellungen erwartet.');
        ClubManagementService::query($db,'INSERT INTO club_shop_preorder (production_id,club_id,quantity,price,opened_at) VALUES (?,?,?,?,?)',
            [$order,$club,$quantity,$price,$now]);
    }

    public static function fulfill(WebSoccer $env,DbConnection $db,int $club,int $order,int $product,int $quantity,int $cost,int $now): int {
        if (!ClubManagementService::ready($db)) return 0;
        $booking=ClubManagementService::query($db,'SELECT * FROM club_shop_preorder WHERE production_id=? AND club_id=? AND fulfilled_at IS NULL FOR UPDATE',[$order,$club])[0]??null;
        if (!$booking || !$quantity) return 0;
        $sold=min($quantity,(int)$booking['quantity']);
        $revenue=$sold*(int)$booking['price'];
        $season=MerchandisingService::activeSeason($db,$club);
        if ($sold && MerchandisingService::registerSale($db,$club,'online',-$order,$season,$now)) {
            $player=(int)(self::playerOrder($db,$order)['player_id']??0);
            ClubManagementService::query($db,"INSERT INTO fanshop_sale_line VALUES (?,'online',?,?,?,?,?,?)",
                [$club,-$order,$product,$player,$sold,$revenue,(int)round($cost*100*$sold/$quantity)]);
            $booked=BankAccountDataService::bookCredit($env,$db,$club,$revenue,'fanshop_revenue_subject','Fanshop',[
                'source_system'=>'fanshop','season_id'=>$season,'reference_type'=>'preorder','reference_id'=>$order,
                'idempotency_key'=>"fanshop/preorder/$club/$order",
            ],true);
            if (!$booked) throw new RuntimeException('Vorbestellungen konnten nicht verbucht werden.');
            if (self::isKit(self::kitProduct($db,$product))) {
                self::bookOutfitterShare($env,$db,$club,$season,self::outfitter($db,$club),$revenue,'preorder',$order);
            }
            ClubManagementService::query($db,'UPDATE club_fanshop_products SET sold_total=sold_total+?,revenue_total=revenue_total+? WHERE club_id=? AND product_id=?',
                [$sold,$revenue,$club,$product]);
        } else {
            $sold=0;
        }
        ClubManagementService::query($db,'UPDATE club_shop_preorder SET fulfilled_at=?,sold=? WHERE production_id=?',[$now,$sold,$order]);
        return $sold;
    }

    public static function preorders(DbConnection $db,int $club): array {
        if (!ClubManagementService::ready($db)) return [];
        return array_column(ClubManagementService::query($db,'SELECT * FROM club_shop_preorder WHERE club_id=? AND fulfilled_at IS NULL',[$club]),null,'production_id');
    }

    private static function setInternational(WebSoccer $env,DbConnection $db,int $club,bool $active): void {
        $existing=self::international($db,$club);
        if ($active && FanshopDataService::getClubFanshopLevel($db,$club)<self::INTERNATIONAL_LEVEL) {
            throw new BusinessRuleException('Der internationale Fanshop setzt Stufe '.self::INTERNATIONAL_LEVEL.' voraus.');
        }
        if (!$existing && !$active) return;
        if (!$existing) MerchandisingService::charge($env,$db,$club,self::SETUP_COST,'fanshop_logistics_subject','international_setup',$club);
        ClubManagementService::query($db,'INSERT INTO club_shop_international (club_id,active) VALUES (?,?) ON DUPLICATE KEY UPDATE active=VALUES(active)',[$club,(int)$active]);
        if ($active && !self::paySeason($env,$db,$club,MerchandisingService::activeSeason($db,$club))) {
            throw new BusinessRuleException('Das Vereinsbudget reicht für den internationalen Saisonbetrieb nicht aus.');
        }
    }

    public static function playerOrder(DbConnection $db,int $order): array {
        return ClubManagementService::query($db,'SELECT * FROM club_shop_player_order WHERE production_id=?',[$order])[0]??[];
    }

    public static function receivePlayerStock(DbConnection $db,int $order,int $club,int $product,int $quantity,int $value): void {
        $player=self::playerOrder($db,$order);
        if (!$player) return;
        if ($quantity>0) {
            ClubManagementService::query($db,'INSERT INTO club_shop_player_stock VALUES (?,?,?,?,?,?,?)
                ON DUPLICATE KEY UPDATE quantity=quantity+VALUES(quantity),value_cents=value_cents+VALUES(value_cents),
                player_name=VALUES(player_name),popularity=VALUES(popularity)',
                [$club,$product,(int)$player['player_id'],$player['player_name'],(int)$player['popularity'],$quantity,$value]);
        }
        ClubManagementService::query($db,'DELETE FROM club_shop_player_order WHERE production_id=?',[$order]);
    }

    public static function playerStocks(DbConnection $db,int $club): array {
        if (!ClubManagementService::ready($db)) return [];
        return ClubManagementService::query($db,'SELECT L.*,P.name product_name FROM club_shop_player_stock L
            JOIN fanshop_products P ON P.id=L.product_id WHERE L.club_id=? AND L.quantity>0 ORDER BY P.name,L.player_name',[$club]);
    }

    public static function outfitter(DbConnection $db,int $club): array {
        if (!ClubManagementService::ready($db)) return [];
        return ClubManagementService::query($db,"SELECT C.id,S.name,T.discount_pct,T.sales_pct,T.marketing_grant,T.min_units,T.exclusive_edition
            FROM club_sponsor_outfitter_terms T JOIN club_sponsor_contract C ON C.id=T.contract_id JOIN sponsor S ON S.id=C.sponsor_id
            WHERE C.club_id=? AND C.slot_type='outfitter' AND C.active=1 AND C.remaining_seasons>0 ORDER BY C.slot_index,C.id LIMIT 1",[$club])[0]??[];
    }

    public static function isKit(array $product): bool {
        return ($product['category_name']??'')==='Trikots' || stripos((string)($product['name']??''),'Trikot')!==false;
    }

    public static function unitCost(WebSoccer $env,DbConnection $db,int $club,array $product,?array $terms=null,?float $factor=null): float {
        $discount=self::isKit($product)?(int)(($terms??self::outfitter($db,$club))['discount_pct']??0):0;
        return (float)$product['production_cost']*($factor??FanshopDataService::productionFactor($env,$db,$club))*(1-$discount/100);
    }

    public static function bookOutfitterShare(WebSoccer $env,DbConnection $db,int $club,int $season,array $terms,int $revenue,string $channel,int $event): void {
        $amount=(int)round($revenue*(int)($terms['sales_pct']??0)/100);
        if ($amount<1) return;
        if (!BankAccountDataService::bookDebit($env,$db,$club,$amount,'Ausrüsterbeteiligung',$terms['name'],[
            'source_system'=>'fanshop','season_id'=>$season,'reference_type'=>'outfitter_share','reference_id'=>abs($event),
            'idempotency_key'=>"fanshop/outfitter/$club/$channel/$event",
        ],true)) throw new RuntimeException('Die Ausrüsterbeteiligung konnte nicht verbucht werden.');
    }

    public static function outfitterDelivery(WebSoccer $env,DbConnection $db,int $club,int $product,int $quantity): void {
        $terms=self::outfitter($db,$club);
        if (!$terms) return;
        $item=self::kitProduct($db,$product);
        $season=MerchandisingService::activeSeason($db,$club);
        if (!$season || !self::isKit($item)) return;
        $contract=(int)$terms['id'];
        ClubManagementService::query($db,'INSERT INTO club_shop_outfitter_season (contract_id,season_id,units) VALUES (?,?,?)
            ON DUPLICATE KEY UPDATE units=units+VALUES(units)',[$contract,$season,$quantity]);
        $progress=ClubManagementService::query($db,'SELECT units,grant_paid FROM club_shop_outfitter_season WHERE contract_id=? AND season_id=?',[$contract,$season])[0];
        $grant=(int)$terms['marketing_grant'];
        if ($progress['grant_paid'] || (int)$progress['units']<(int)$terms['min_units'] || $grant<1) return;
        if (!BankAccountDataService::bookCredit($env,$db,$club,$grant,'Marketingzuschuss Ausrüster',$terms['name'],[
            'source_system'=>'sponsoring','season_id'=>$season,'reference_type'=>'outfitter_grant','reference_id'=>$contract,
            'idempotency_key'=>"sponsors/outfitter/$club/$contract/$season",
        ],true)) throw new RuntimeException('Der Marketingzuschuss konnte nicht verbucht werden.');
        ClubManagementService::query($db,'UPDATE club_shop_outfitter_season SET grant_paid=1 WHERE contract_id=? AND season_id=?',[$contract,$season]);
    }

    private static function kitProduct(DbConnection $db,int $product): array {
        return ClubManagementService::query($db,'SELECT P.name,C.name category_name FROM fanshop_products P
            JOIN fanshop_product_categories C ON C.id=P.category_id WHERE P.id=?',[$product])[0]??[];
    }

    public static function editionRemaining(DbConnection $db,int $club,array $product): ?int {
        if (!ClubManagementService::ready($db)) return null;
        $maximum=match($product['name']??'') {
            'Jubiläumsbox'=>1000,
            'Ausrüstertrikot'=>750,
            'Vereinslegende','Legenden-Shirt'=>500,
            default=>null,
        };
        if ($maximum===null) return null;
        $id=(int)$product['id'];
        $total=(int)(ClubManagementService::query($db,'SELECT produced_total FROM club_fanshop_products WHERE club_id=? AND product_id=?',[$club,$id])[0]['produced_total']??0);
        return max(0,$maximum-$total-FanshopDataService::getPendingQuantity($db,$club,$id));
    }

    public static function snapshotPriorStock(DbConnection $db,int $club,int $season): void {
        if (!$season || !ClubManagementService::ready($db)) return;
        $previous=(int)(ClubManagementService::query($db,'SELECT season_id FROM club_shop_inventory_season WHERE club_id=?',[$club])[0]['season_id']??0);
        if ($previous===$season) return;
        if ($previous) {
            ClubManagementService::query($db,"INSERT INTO club_shop_prior_stock (club_id,product_id,quantity,value_cents)
                SELECT I.verein_id,I.product_id,I.quantity,COALESCE(I.value_cents,0) FROM fanshop_inventory I
                JOIN fanshop_products P ON P.id=I.product_id
                WHERE I.verein_id=? AND I.quantity>0 AND P.name IN ('Heimtrikot','Auswärtstrikot','Ausweichtrikot','Drittes Trikot')
                ON DUPLICATE KEY UPDATE quantity=VALUES(quantity),value_cents=VALUES(value_cents)",[$club]);
        }
        ClubManagementService::query($db,'INSERT INTO club_shop_inventory_season VALUES (?,?) ON DUPLICATE KEY UPDATE season_id=?',[$club,$season,$season]);
    }

    public static function priorStockForView(DbConnection $db,int $club,int $season): array {
        if (!ClubManagementService::ready($db)) return [];
        $current=(int)(ClubManagementService::query($db,'SELECT season_id FROM club_shop_inventory_season WHERE club_id=?',[$club])[0]['season_id']??0);
        if ($season && $season!==$current) {
            FanCenterService::atomic($db,static function () use ($db,$club,$season) {
                CampusCenterService::lockClub($db,$club);
                self::snapshotPriorStock($db,$club,$season);
            });
        }
        return self::priorStock($db,$club);
    }

    public static function priorStock(DbConnection $db,int $club): array {
        if (!ClubManagementService::ready($db)) return [];
        return array_column(ClubManagementService::query($db,'SELECT * FROM club_shop_prior_stock WHERE club_id=? AND quantity>0',[$club]),null,'product_id');
    }

    public static function international(DbConnection $db,int $club): array {
        if (!ClubManagementService::ready($db)) return [];
        return ClubManagementService::query($db,'SELECT * FROM club_shop_international WHERE club_id=?',[$club])[0]??[];
    }

    public static function paySeason(WebSoccer $env,DbConnection $db,int $club,int $season): bool {
        $channel=self::international($db,$club);
        if (empty($channel['active']) || !$season) return false;
        if ((int)$channel['paid_season']===$season) return true;
        try {
            MerchandisingService::charge($env,$db,$club,self::SEASON_COST,'fanshop_logistics_subject','international_season',$season);
        } catch (BusinessRuleException $error) {
            return false;
        }
        ClubManagementService::query($db,'UPDATE club_shop_international SET paid_season=? WHERE club_id=?',[$season,$club]);
        return true;
    }
}