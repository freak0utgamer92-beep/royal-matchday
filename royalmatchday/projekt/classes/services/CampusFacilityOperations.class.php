<?php

final class CampusFacilityOperations {
    public const MIGRATION = '202611260001';
    public const EFFECTS = [
        'ticket'=>'Allgemeine Ticketnachfrage','vip'=>'VIP-Nachfrage','ads'=>'Stadionwerbung',
        'fan'=>'Fanwachstum','sponsor'=>'Neue Sponsorenangebote','youth'=>'Talentsuche',
        'training'=>'Trainingsbedingungen','fitness'=>'Kondition','risk'=>'Verletzungsprävention','rehab'=>'Ausfallzeit',
        'recovery'=>'Erholung','analysis'=>'Analysegenauigkeit','weather'=>'Wettereinfluss im Training','frost'=>'Frostbedingte Platzbelastung',
        'power'=>'Stromkostenanteil','water'=>'Wasserkostenanteil','electricity'=>'Stromeinsparung',
        'water_savings'=>'Wassereinsparung','admin'=>'Verwaltungskosten','logistics'=>'Logistikkosten',
    ];
    public const PRICES = [
        'parking'=>[0,20,'Parkgebühr'], 'garage'=>[0,20,'Parkgebühr'], 'hotel'=>[20,300,'Zimmerpreis'],
        'museum'=>[0,35,'Museumseintritt'], 'tours'=>[0,50,'Führungspreis'], 'shuttle'=>[0,12,'Shuttlepreis'],
    ];
    public const STRATEGIES = ['friendly'=>'Fanfreundlich','balanced'=>'Ausgewogen','premium'=>'Premium'];
    public const SORTIMENTS = ['general'=>'Gemischt','local'=>'Vereinsartikel','visitors'=>'Spieltag & Gäste'];

    public static function ready(DbConnection $db): bool {
        static $ready;
        $ready ??= new WeakMap();
        if (isset($ready[$db])) return true;
        if (!DatabaseMigrationService::isMigrationApplied($db,self::MIGRATION)) return false;
        return $ready[$db]=true;
    }

    public static function preferences(DbConnection $db,int $club): array {
        $prefs=[];
        foreach (CampusCenterService::rows($db,"SELECT type,settings FROM campus_facility_preferences WHERE club_id=$club") as $row) {
            $prefs[$row['type']]=json_decode($row['settings'],true,512,JSON_THROW_ON_ERROR);
        }
        return $prefs;
    }

    public static function savePreferences(DbConnection $db,int $club,array $input,int $now): void {
        $type=CampusCenterMedia::line($input['building_type'] ?? '',32,true);
        $settings=[];
        if ($type==='_club') {
            $settings['auto_maintenance']=isset($input['auto_maintenance']);
        } else {
            $card=CampusCenterService::catalog($db,$club,$now)['cards'][$type] ?? [];
            if (empty($card['current']) || empty($card['managed'])) throw new RuntimeException('Diese Einrichtung steht nicht zur Verwaltung bereit.');
            $settings['closed']=isset($input['closed']);
            if (isset(self::PRICES[$type])) {
                [$min,$max,$label]=self::PRICES[$type];
                $settings['price']=CampusCenterMedia::integer($input['price'] ?? '',$min,$max,$label);
            }
            if (in_array($type,['fanshop','catering'],true)) {
                $strategy=$input['strategy'] ?? '';
                if (!is_string($strategy) || !isset(self::STRATEGIES[$strategy])) throw new RuntimeException('Bitte wähle eine gültige Preisstrategie.');
                $settings['strategy']=$strategy;
            }
            if ($type==='fanshop') {
                $sortiment=$input['sortiment'] ?? '';
                if (!is_string($sortiment) || !isset(self::SORTIMENTS[$sortiment])) throw new RuntimeException('Bitte wähle ein gültiges Sortiment.');
                $settings['sortiment']=$sortiment;
            }
            if (in_array($type,['tours','boarding'],true)) {
                $capacity=(int)$card['completed']['capacity'];
                $settings['capacity']=CampusCenterMedia::integer($input['capacity'] ?? '',0,$capacity,'Kapazität');
                if ($type==='boarding') {
                    $submitted=$input['residents'] ?? [];
                    if (!is_array($submitted) || count($submitted)>$settings['capacity']) throw new RuntimeException('Für diese Auswahl sind zu wenige Internatsplätze freigegeben.');
                    $eligible=array_column(self::boardingCandidates($db,$club),null,'id');
                    $ids=[];
                    foreach ($submitted as $value) {
                        $id=CampusCenterMedia::integer($value,1,PHP_INT_MAX,'Nachwuchsspieler');
                        if (!isset($eligible[$id])) throw new RuntimeException('Die Auswahl enthält einen nicht verfügbaren Nachwuchsspieler.');
                        $ids[$id]=$id;
                    }
                    $settings['residents']=array_values($ids);
                }
            }
        }
        $json=json_encode($settings,JSON_THROW_ON_ERROR);
        $stmt=$db->connection->prepare('INSERT INTO campus_facility_preferences (club_id,type,settings) VALUES(?,?,?)
            ON DUPLICATE KEY UPDATE settings=VALUES(settings)');
        $stmt->bind_param('iss',$club,$type,$json);
        $stmt->execute();
    }

    public static function ticketPressure(?array $sale): float {
        $comparable=$actual=0.0;
        foreach ($sale['sectors'] ?? [] as $key=>$sector) {
            if ($key==='vip' || $key==='guest') continue;
            $sold=(int)$sector['sold'];
            $comparable+=$sold*(float)($sale['standard_prices'][$key] ?? $sector['price']);
            $actual+=$sold*(float)$sector['price'];
        }
        return $comparable>0 ? $actual/$comparable : 1.0;
    }

    public static function venue(DbConnection $db,int $club): array {
        $stadium=CampusCenterService::rows($db,"SELECT S.id,S.p_vip,S.level_vipquality,
            COALESCE(S.p_steh,0)+COALESCE(S.p_sitz,0)+COALESCE(S.p_haupt_steh,0)+COALESCE(S.p_haupt_sitz,0)+COALESCE(S.p_vip,0) AS total
            FROM verein V JOIN stadion S ON S.id=V.stadion_id WHERE V.id=$club")[0] ?? [];
        return ['id'=>(int)($stadium['id'] ?? 0),'capacity'=>(int)($stadium['total'] ?? 0),
            'vip'=>(int)($stadium['p_vip'] ?? 0),'vip_level'=>(int)($stadium['level_vipquality'] ?? 0)];
    }

    public static function correctLevel(DbConnection $db,int $club,string $type,int $level,int $now): void {
        $c=$db->connection;
        $c->begin_transaction();
        try {
            $team=CampusCenterService::lockClub($db,$club);
            $definitions=array_filter(CampusCenterService::definitions($db,$club),static fn($row)=>$row['infra_area']===$type && isset($row['rule_cost']));
            if (!$definitions) throw new RuntimeException('Dieses Gebäude wird im neuen Katalog nicht verwaltet.');
            $hasProjects=array_filter($definitions,static fn($row)=>(int)$row['construction_deadline']>$now
                || ((int)$row['construction_started']>0 && !(int)$row['completion_notified']));
            if ($hasProjects) throw new RuntimeException('Bitte schließe offene Bauarbeiten vor der Korrektur ab.');
            $previous=0;
            $owned=$stages=[];
            foreach ($definitions as $row) {
                $n=(int)$row['infra_level'];
                $stages[$n] ??= (int)$row['id'];
                if ($row['construction_deadline']===null) continue;
                $previous=max($previous,$n);
                $owned[$n]=true;
                if ($n>$level) {
                    $id=(int)$row['id'];
                    $db->queryDelete('buildings_of_team','team_id=%d AND building_id=%d',[$club,$id]);
                    $db->queryDelete('campus_v3_order','club_id=%d AND building_id=%d',[$club,$id]);
                }
            }
            for ($n=1;$n<=$level;$n++) if (!isset($owned[$n])) {
                $db->queryInsert(['team_id'=>$club,'building_id'=>$stages[$n],'construction_deadline'=>$now,
                    'construction_started'=>0,'completion_notified'=>1],'buildings_of_team');
            }
            if ($previous!==$level) {
                $season=CampusCenterService::seasonId($db,(int)$team['liga_id']);
                $catalog=CampusCenterService::catalog($db,$club,$now);
                CampusCenterService::record($db,$club,$season,$type,'corrected',$level,0,$now,$catalog['points']);
            }
            $c->commit();
        } catch (Throwable $error) {
            $c->rollback();
            throw $error;
        }
    }

    public static function condition(int $lastService,int $now): int {
        return $lastService>946684800 ? max(0,100-intdiv(max(0,$now-$lastService),7*86400)) : 100;
    }

    public static function availability(int $condition): float {
        return match(true) {
            $condition>=90=>1.0, $condition>=75=>0.95, $condition>=50=>0.8, $condition>=25=>0.55, default=>0.0,
        };
    }

    public static function stage(array $row): array {
        return [
            'title'=>$row['rule_title'],'cost'=>(int)$row['rule_cost'],'days'=>(int)$row['rule_days'],
            'capacity'=>(int)$row['capacity'],'demand'=>(int)$row['demand'],'variable'=>(int)$row['variable_cost'],
            'price'=>(int)$row['price'],'points'=>(int)$row['stage_points'],'upkeep'=>(int)$row['stage_upkeep'],
            'effects'=>json_decode($row['effects'],true,512,JSON_THROW_ON_ERROR),
        ];
    }

    public static function synergies(DbConnection $db): array {
        return CampusCenterService::rows($db,'SELECT source,target,effect,value,enabled FROM campus_facility_synergy ORDER BY source,target,effect');
    }

    public static function effect(array $cards,string $key,array $links,?string $target=null): float {
        $total=0.0;
        foreach ($cards as $type=>$card) {
            if (($target!==null && $type!==$target) || !$card['operating'] || !$card['managed']) continue;
            $effect=self::stage($card['completed'])['effects'][$key] ?? 0;
            $total+=$effect*self::availability($card['condition'])/10000;
        }
        foreach ($links as $link) {
            if (!$link['enabled'] || $link['effect']!==$key || ($target!==null && $link['target']!==$target)) continue;
            $a=$cards[$link['source']] ?? [];
            $b=$cards[$link['target']] ?? [];
            if (empty($a['operating']) || empty($b['operating'])) continue;
            $scale=min(5,(int)$a['current'],(int)$b['current'])/5;
            $total+=$link['value']*$scale*min(self::availability($a['condition']),self::availability($b['condition']))/10000;
        }
        return $total;
    }

    public static function facilityCapacity(array $card): int {
        $capacity=(int)($card['completed']['capacity'] ?? 0);
        $capacity=min($capacity,(int)($card['preferences']['capacity'] ?? $capacity));
        return $card['operating'] ? (int)floor($capacity*self::availability($card['condition'])) : 0;
    }

    public static function matchEconomy(array $cards,array $links,array $context): array {
        $audience=max(0,(int)$context['attendance']);
        $guest=max(0,min($audience,(int)$context['guest']));
        $fans=max(0,(int)$context['fans']);
        $pricePressure=(float)$context['price_pressure'];
        $result=[];
        $transit=min(0.30,(int)(!empty($cards['transit']['operating']) ? $cards['transit']['current'] : 0)*0.035
            +(int)(!empty($cards['shuttle']['operating']) ? $cards['shuttle']['current'] : 0)*0.025);
        $parkingPasses=$context['parking_pools'] ?? [];
        $cars=$audience*(1-$transit);
        $transportDemand=[];
        foreach (['parking','garage'] as $type) {
            $card=$cards[$type] ?? [];
            if (empty($card['operating'])) continue;
            $stage=self::stage($card['completed']);
            $price=(int)($card['preferences']['price'] ?? $stage['price']);
            $transportDemand[$type]=min(max(0,self::facilityCapacity($card)-(int)($parkingPasses[$type]['reserved'] ?? 0)),$cars*($stage['demand']/10000)*max(0,1-0.028*$price));
        }
        $totalCars=array_sum($transportDemand);
        $presentCars=array_sum(array_column($parkingPasses,'present'));
        $carShare=$totalCars>0 ? min(1,max(0,$cars*0.175-$presentCars)/$totalCars) : 0;
        foreach ($cards as $type=>$card) {
            if (!$card['operating'] || !$card['managed']) continue;
            $stage=self::stage($card['completed']);
            $capacity=self::facilityCapacity($card);
            if (!$capacity) continue;
            $price=(int)($card['preferences']['price'] ?? $stage['price']);
            $rate=$stage['demand']/10000;
            $strategy=$card['preferences']['strategy'] ?? 'balanced';
            if ($strategy!=='balanced') {
                $rate*=$strategy==='friendly' ? 1.14 : 0.79/max(1,$pricePressure);
                $price=(int)round($price*($strategy==='friendly' ? 0.83 : 1.25));
            }
            $demand=match($type) {
                'catering'=>$audience*$rate,
                'fanshop'=>match($card['preferences']['sortiment'] ?? 'general') {
                    'local'=>($audience-$guest+0.08*$guest)*$rate*1.08,
                    'visitors'=>($audience-$guest+0.8*$guest)*$rate*0.93,
                    default=>($audience-$guest+0.35*$guest)*$rate,
                },
                'parking','garage'=>($transportDemand[$type] ?? 0)*$carShare,
                'shuttle'=>$audience*$rate*max(0,1-$price*0.05),
                'fanpark','restaurant','museum','tours'=>$audience*$rate*max(0.20,min(1.2,($stage['price']+12)/($price+12))),
                'hotel'=>($guest+min($fans,$audience*5)*0.30)*$rate*max(0.20,min(1.25,85/max(1,$price)))
                    *(!empty($context['event']) ? 20 : (!empty($context['international']) ? 1.35 : 1)),
                'sanitary'=>$audience,
                'bicycle'=>$audience*0.045,
                'bus'=>$guest/42,
                default=>0,
            };
            if (in_array($type,['boarding','youth','conference','events'],true)) continue;
            $demand*=1+min(0.12,self::effect($cards,'demand',$links,$type));
            $used=(int)floor(max(0,min($capacity,$demand)));
            $nights=$type==='hotel' && !empty($context['international']) ? 2 : 1;
            $revenue=$used*$price*$nights;
            $cost=(int)round($revenue*$stage['variable']/10000);
            if ($type==='fanshop') $cost=(int)round($cost*(1-min(0.10,self::effect($cards,'logistics',$links))));
            $used+=(int)($parkingPasses[$type]['present'] ?? 0);
            $result[$type]=compact('used','capacity','revenue','cost');
        }
        return $result;
    }

    public static function operatingCost(array $cards,array $links,string $type,int $occupants=0): int {
        $card=$cards[$type];
        $upkeep=(int)$card['upkeep'];
        if (!$card['operating']) return (int)round($upkeep*0.45);
        if (!$card['managed']) return $upkeep;
        $stage=self::stage($card['completed']);
        $electricity=min(0.35,self::effect($cards,'electricity',$links));
        $water=min(0.25,self::effect($cards,'water_savings',$links));
        $powerShare=min(0.60,($stage['effects']['power'] ?? 0)/2000);
        $waterShare=min(0.35,($stage['effects']['water'] ?? 0)/4000);
        $saving=$electricity*$powerShare+$water*$waterShare;
        if ($type==='office') $saving+=min(0.03,self::effect($cards,'admin',$links));
        return (int)round($upkeep*(1-$saving))+
            ($type==='boarding' ? min(self::facilityCapacity($card),$occupants)*$stage['price'] : 0);
    }

    public static function boardingCount(DbConnection $db,int $club,array $card): int {
        if (!$card['operating']) return 0;
        $eligible=array_column(self::boardingCandidates($db,$club),'id');
        return count(array_intersect($eligible,$card['preferences']['residents'] ?? []));
    }

    public static function boardingCandidates(DbConnection $db,int $club): array {
        try {
            return CampusCenterService::rows($db,"SELECT id,CONCAT_WS(' ',firstname,lastname) AS name FROM youth_academy_player
                WHERE team_id=$club AND status NOT IN ('released','promoted') ORDER BY lastname,firstname,id");
        } catch (mysqli_sql_exception $error) {
            if ($error->getCode()!==1146) throw $error;
            return [];
        }
    }
}

