<?php

/** Allocates the existing ticket capacity pools to stadium blocks. */
final class StadiumCenterLayout {
    public const FIELDS = [
        'seats'=>'Heim · Sitzplätze', 'stands'=>'Heim · Stehplätze',
        'seats_grand'=>'Haupttribüne · Sitzplätze', 'stands_grand'=>'Haupttribüne · Stehplätze',
        'guest_seats'=>'Gäste · Sitzplätze', 'guest_stands'=>'Gäste · Stehplätze', 'vip'=>'VIP-Plätze',
    ];

    public static function load(DbConnection $db, int $stadium): array {
        $default = ['image'=>null,'opened_year'=>null,'blocks'=>[],'markers'=>[],'show_labels'=>1,'revision'=>0];
        if ($stadium < 1) return $default;
        try {
            $result = $db->connection->query('SELECT * FROM stadium_center_layout WHERE stadium_id=' . $stadium);
        } catch (mysqli_sql_exception $error) {
            if ((int) $error->getCode() === 1146) return $default;
            throw $error;
        }
        $row = $result->fetch_assoc();
        $result->free();
        $row = $row ?: $default;
        foreach (['blocks','markers'] as $key) $row[$key] = $row[$key] ? json_decode($row[$key],true,32,JSON_THROW_ON_ERROR) : [];
        $physical = $db->querySelect('sort_order,seats_capacity,standing_capacity','stadium_sector',
            'stadium_id=%d AND sort_order IN (20,30,35) ORDER BY sort_order',[$stadium]);
        $row['physical'] = [];
        foreach ($physical as $sector) {
            $key = [20=>'opposite',30=>'north',35=>'south'][(int)$sector['sort_order']];
            $row['physical'][$key] = ['seats'=>(int)$sector['seats_capacity'],'stands'=>(int)$sector['standing_capacity']];
        }
        $physical->free();
        return $row + $default;
    }

    public static function pools(array $ticketCapacity, array $home): array {
        $guest = $ticketCapacity['guest'];
        $standing = min($guest,max(0,(int) ($home['places_stands'] ?? 0) - $ticketCapacity['stands']));
        unset($ticketCapacity['guest']);
        return $ticketCapacity + ['guest_stands'=>$standing,'guest_seats'=>$guest-$standing];
    }

    public static function baseline(array $row,array $layout=[]): array {
        $home = ['places_stands'=>$row['p_steh'],'places_seats'=>$row['p_sitz'],
            'places_stands_grand'=>$row['p_haupt_steh'],'places_seats_grand'=>$row['p_haupt_sitz'],'places_vip'=>$row['p_vip']];
        return self::pools(self::ticketCapacity($home,$layout),$home);
    }

    public static function ticketCapacity(array $home,array $layout): array {
        $capacity = TicketingService::capacities($home);
        if (!isset($layout['guest_stands'])) return $capacity;
        $standing = (int)($home['places_stands'] ?? 0);
        $seats = (int)($home['places_seats'] ?? 0);
        $standingGuests = max($capacity['guest']-$seats,min((int)$layout['guest_stands'],$capacity['guest'],$standing));
        $capacity['stands'] = $standing - $standingGuests;
        $capacity['seats'] = $seats - ($capacity['guest']-$standingGuests);
        return $capacity;
    }

    public static function allocate(array $pools, array $layout): array {
        $blocks = [];
        foreach ($layout['blocks'] as $block) {
            $counts = [];
            foreach (self::FIELDS as $key => $label) {
                $counts[$key] = min($pools[$key],(int) ($block['counts'][$key] ?? 0));
                $pools[$key] -= $counts[$key];
            }
            $blocks[$block['id']] = ['id'=>$block['id'],'name'=>$block['name'],'counts'=>$counts,
                'total'=>array_sum($counts),'prices'=>$block['prices'] ?? []];
        }
        $side = self::sideCapacity($pools,$layout['physical'] ?? []);
        $defaults = [
            'grand'=>['Haupttribüne',['seats_grand'=>$pools['seats_grand'],'stands_grand'=>$pools['stands_grand']]],
            'opposite'=>['Gegentribüne',$side['opposite']],
            'north'=>['Nordkurve',$side['north']],
            'south'=>['Südkurve',$side['south']],
            'guest'=>['Gästesektor',['guest_stands'=>$pools['guest_stands'],'guest_seats'=>$pools['guest_seats']]],
            'vip'=>['VIP-Logen',['vip'=>$pools['vip']]],
        ];
        foreach ($defaults as $id => [$name,$counts]) {
            $blocks[$id] = ['id'=>$id,'name'=>$layout['names'][$id] ?? $name,'counts'=>$counts,
                'total'=>array_sum($counts),'prices'=>$layout['base_prices'][$id] ?? []];
        }
        return $blocks;
    }

    private static function sideCapacity(array $pools,array $physical): array {
        $defaults = ['opposite'=>['seats'=>0,'stands'=>1],'north'=>['seats'=>1,'stands'=>0],'south'=>['seats'=>1,'stands'=>0]];
        $result = [];
        foreach (['seats','stands'] as $type) {
            $weights = [];
            foreach ($defaults as $key=>$mix) $weights[$key] = $physical[$key][$type] ?? 0;
            if (!array_sum($weights)) $weights = array_map(static fn($mix)=>$mix[$type],$defaults);
            $sum = array_sum($weights);
            $cumulative = $allocated = 0;
            foreach ($weights as $key=>$weight) {
                $cumulative += $weight;
                $next = (int)round($pools[$type]*$cumulative/$sum);
                $result[$key][$type] = $next-$allocated;
                $allocated = $next;
            }
        }
        return $result;
    }

    public static function baseKeys(): array {
        return ['grand','opposite','north','south','guest','vip'];
    }

    public static function category(string $type): string {
        return str_starts_with($type,'guest_') ? 'guest' : $type;
    }

    /** Apply block prices through the same demand function and keep sector totals additive. */
    public static function ticketQuote(array $input, array $prices, callable $rate): array {
        $sold = $revenue = $booked = $expected = [];
        foreach ($input['capacities'] as $sector => $cap) $sold[$sector] = $revenue[$sector] = 0;
        foreach ($input['blocks'] as $id => $block) {
            $details = [];
            foreach ($block['counts'] as $type => $cap) {
                if (!$cap) continue;
                $sector = self::category($type);
                $override = $block['prices'][$input['factors']['context']][$type] ?? null;
                $price = $prices[$sector];
                if (!$input['free'] && empty($input['ignore_block_prices']) && $override !== null) {
                    [$min,$max] = TicketingService::bounds();
                    $price = min($max,max($min,(int) $override + $price - $input['prices'][$sector]));
                }
                $expected[$sector] = ($expected[$sector] ?? 0.0) + $cap*$rate($sector,$price);
                $tickets = min($cap,max(0,(int)round($expected[$sector])-$sold[$sector]));
                $sold[$sector] += $tickets;
                $revenue[$sector] += $price*$tickets;
                $details[$type] = ['capacity'=>$cap,'sold'=>$tickets,'price'=>$price,'revenue'=>$price*$tickets];
            }
            if (!$details) continue;
            $booked[$id] = ['name'=>$block['name'],'capacity'=>$block['total'],'sold'=>array_sum(array_column($details,'sold')),
                'revenue'=>array_sum(array_column($details,'revenue')),'types'=>$details];
        }
        $quote = TicketingService::result($input['capacities'],$sold,$prices);
        foreach ($quote['sectors'] as $key => &$sector) {
            $sector['revenue'] = $revenue[$key];
            if ($sector['sold']) $sector['price'] = round($sector['revenue']/$sector['sold'],2);
        }
        unset($sector);
        $quote['revenue'] = array_sum($revenue);
        return $quote + ['blocks'=>$booked];
    }

    public static function decodeForView(array $row): array {
        $stored = $row['blocks'];
        if (isset($stored['custom'])) {
            $row['blocks'] = $stored['custom'];
            $row['names'] = $stored['names'] ?? [];
            $row['base_prices'] = $stored['base_prices'] ?? [];
            $row['guest_stands'] = $stored['guest_stands'] ?? null;
        }
        return $row + ['names'=>[],'base_prices'=>[],'guest_stands'=>null];
    }

    public static function reserveNewBlock(DbConnection $db,int $stadium,string $name): string {
        $db->connection->query("INSERT IGNORE INTO stadium_center_layout(stadium_id) VALUES ($stadium)");
        $layout = self::decodeForView(self::load($db,$stadium));
        if (mb_strlen($name)>65 || count($layout['blocks'])>=24) throw new RuntimeException('Für den neuen Stadionblock sind bis zu 65 Zeichen und ein freier Block erforderlich.');
        $id = 'block-' . bin2hex(random_bytes(5));
        $layout['blocks'][] = ['id'=>$id,'name'=>$name,'counts'=>[],'prices'=>[]];
        self::writeBlocks($db,$stadium,$layout);
        return $id;
    }

    public static function validateReduction(DbConnection $db,array $stadium,string $tribune,array $deltas): void {
        $stadiumId = (int)$stadium['stadium_id'];
        $future = $stadium;
        foreach ($deltas as $pool=>$delta) {
            $future[$pool] = (int)$stadium[$pool]+$delta;
            if ($future[$pool] < 0) throw new RuntimeException('Dieser Stadionbereich hat zu wenige Plätze für den geplanten Rückbau.');
        }
        if (array_sum(array_intersect_key($future,$deltas)) < 1) throw new RuntimeException('Im Stadion muss mindestens ein Platz erhalten bleiben.');
        $side = ['opposite'=>20,'north'=>30,'south'=>35];
        if (isset($side[$tribune])) {
            $r = $db->querySelect('seats_capacity,standing_capacity','stadium_sector','stadium_id=%d AND sort_order=%d',[$stadiumId,$side[$tribune]],1);
            $sector = $r->fetch_assoc();
            $r->free();
            if (!$sector || (int)$sector['seats_capacity']+$deltas['places_seats'] < 0 ||
                (int)$sector['standing_capacity']+$deltas['places_stands'] < 0) {
                throw new RuntimeException('Die gewählte Tribüne hat zu wenige Plätze dieser Platzart.');
            }
        }
        $layout = self::decodeForView(self::load($db,$stadiumId));
        $pools = self::pools(self::ticketCapacity($future,$layout),$future);
        foreach ($layout['blocks'] as $block) foreach ($block['counts'] as $pool=>$count) {
            $pools[$pool] -= $count;
            if ($pools[$pool] < 0) throw new RuntimeException('Löse vor dem Rückbau betroffene Platzzuordnungen in deinen Blöcken.');
        }
    }

    public static function finishBlock(DbConnection $db,int $stadium,array $construction): void {
        $target = (string)($construction['center_block_id'] ?? '');
        if ($target === '') return;
        $layout = self::decodeForView(self::load($db,$stadium));
        $blocks = array_column($layout['blocks'],null,'id');
        if (!isset($blocks[$target])) return;
        $r = $db->querySelect('p_steh,p_sitz,p_haupt_steh,p_haupt_sitz,p_vip','stadion','id=%d FOR UPDATE',[$stadium]);
        $venue = $r->fetch_assoc();
        $r->free();
        $deltas = [];
        $map = ['stands'=>'p_steh','seats'=>'p_sitz','stands_grand'=>'p_haupt_steh','seats_grand'=>'p_haupt_sitz','vip'=>'p_vip'];
        $previous = $venue;
        foreach ($map as $pool=>$key) $previous[$key] = max(0,(int)$venue[$key]-(int)$construction[$key]);
        $before = self::baseline($previous,$layout);
        $after = self::baseline($venue,$layout);
        foreach ($after as $pool=>$count) {
            $reserved = 0;
            foreach ($blocks as $block) $reserved += $block['counts'][$pool] ?? 0;
            $deltas[$pool] = max(0,min($count-$before[$pool],$count-$reserved));
        }
        foreach ($deltas as $key=>$delta) $blocks[$target]['counts'][$key] = ($blocks[$target]['counts'][$key] ?? 0)+$delta;
        $layout['blocks'] = array_values($blocks);
        self::writeBlocks($db,$stadium,$layout);
    }

    private static function writeBlocks(DbConnection $db,int $stadium,array $layout): void {
        $storage = ['custom'=>$layout['blocks'],'names'=>$layout['names'],'base_prices'=>$layout['base_prices'],'guest_stands'=>$layout['guest_stands']];
        $db->queryUpdate(['blocks'=>json_encode($storage,JSON_THROW_ON_ERROR),'revision'=>(int)$layout['revision']+1],
            'stadium_center_layout','stadium_id=%d',[$stadium]);
    }
}
