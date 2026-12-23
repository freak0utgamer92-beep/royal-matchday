<?php

final class CampusCenterService {
    public const MIGRATION = '202611250004';
    public const SITE_TYPES = ['club'=>'Vereinsgelände','training'=>'Trainingsgelände','youth'=>'Nachwuchscampus','stadium'=>'Stadionstandort','other'=>'Weiterer Standort'];
    public const AXES = ['infra'=>'Infrastruktur','prestige'=>'Prestige','business'=>'Business','youth'=>'Nachwuchs','fan'=>'Fanerlebnis','sustainability'=>'Nachhaltigkeit'];
    private const BENEFITS = [
        'training'=>'Bessere Trainingsbedingungen und geringerer Frischeverlust.',
        'fitness'=>'Unterstützt die körperliche Vorbereitung im Training.',
        'medicine'=>'Unterstützt die Genesung verletzter Spieler.',
        'recovery'=>'Verbessert die Erholung in Regenerationseinheiten.',
        'fanshop'=>'Erlöse aus Vereinsartikeln richten sich nach der Fanreichweite.',
        'catering'=>'Erlöse aus Gastronomie hängen von den Zuschauern der Heimspiele ab.',
        'fanpark'=>'Unterstützt Fanwachstum und Ticketnachfrage.',
        'museum'=>'Besuchereinnahmen, Fanbindung und bessere Sponsorenaussichten.',
        'youth'=>'Unterstützt die Talentsuche.',
        'academy'=>'Erhöht die Trainingsqualität in der Jugendakademie.',
        'boarding'=>'Schafft zusätzliche Plätze in der Jugendakademie.',
        'scouting'=>'Unterstützt die Erfolgsquote bei der Talentsuche.',
        'media'=>'Verbessert die Bewertung bei Sponsorenangeboten.',
        'hotel'=>'Erwirtschaftet Einnahmen aus simulierter Zimmerbelegung bei Heimspielen.',
        'office'=>'Verbessert die Infrastruktur des Vereins.',
        'sponsor'=>'Verbessert die Bewertung bei Sponsorenangeboten.',
        'hall'=>'Unterstützt Vereinsreputation und Sponsorenaussichten.',
        'solar'=>'Senkt die saisonalen Betriebskosten der Einrichtungen.',
        'esports'=>'Unterstützt Fanwachstum und Ticketnachfrage.',
    ];
    private const LEVELS = [0,20,50,90,140,205,280,365,460,565,680,805,940,1085,1240,1405,1580,1800,2150,2600];
    public const STADIUM_TYPES = ['stadium','vip','floodlight','security','ambience','transport','parking','videowall'];

    public static function rows(DbConnection $db, string $sql): array {
        $result = $db->connection->query($sql);
        $rows = $result->fetch_all(MYSQLI_ASSOC);
        $result->free();
        return $rows;
    }

    public static function ready(DbConnection $db): bool {
        static $known;
        $known ??= new WeakMap();
        if (isset($known[$db])) return true;
        if (!DatabaseMigrationService::isMigrationApplied($db,self::MIGRATION)) return false;
        $known[$db]=true;
        return true;
    }

    public static function token(): string {
        return $_SESSION['campus_v3_token'] ??= bin2hex(random_bytes(32));
    }

    public static function requirePost(): void {
        $token = $_POST['campus_token'] ?? '';
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_string($token) || !hash_equals(self::token(),$token)) {
            throw new RuntimeException('Bitte öffne das Vereinsgelände erneut, bevor du Änderungen speicherst.');
        }
    }

    public static function lockClub(DbConnection $db,int $club,?int $manager=null): array {
        $row = self::rows($db,"SELECT V.finanz_budget,V.user_id,V.liga_id,V.stadion_id,COALESCE(P.user_id,V.user_id) AS manager_id
            FROM verein V LEFT JOIN verein P ON P.id=V.parent_club_id AND V.is_reserve=1 WHERE V.id=$club AND V.status=1 FOR UPDATE")[0] ?? null;
        if (!$row || ($manager !== null && ($manager < 1 || (int)$row['manager_id'] !== $manager))) {
            throw new RuntimeException('Für diese Änderung wird ein eigener Verein benötigt.');
        }
        return $row;
    }

    public static function code(array $building): string {
        $area = strtolower(trim((string)($building['infra_area'] ?? '')));
        if ($area !== '') return $area;
        if (!empty($building['required_building_id'])) return 'legacy-' . (int)$building['required_building_id'];
        return 'legacy-' . (int)$building['id'];
    }

    public static function typeOf(DbConnection $db,array $row): string {
        $seen=[];
        while (empty($row['infra_area']) && !empty($row['required_building_id']) && !isset($seen[$row['id']])) {
            $seen[$row['id']]=true;
            $id=(int)$row['required_building_id'];
            $next=self::rows($db,"SELECT id,required_building_id,infra_area FROM stadiumbuilding WHERE id=$id")[0] ?? null;
            if (!$next) break;
            $row=$next;
        }
        return self::code($row);
    }

    public static function seasonAt(DbConnection $db,int $club,int $league,int $timestamp): int {
        $rows=self::rows($db,"SELECT M.saison_id FROM spiel M JOIN saison S ON S.id=M.saison_id
            WHERE S.liga_id=$league AND M.spieltyp='Ligaspiel' AND M.datum<=$timestamp AND
            (M.home_verein=$club OR M.gast_verein=$club) ORDER BY M.datum DESC LIMIT 1");
        return (int)($rows[0]['saison_id'] ?? self::seasonId($db,$league));
    }

    public static function categories(DbConnection $db): array {
        return array_column(self::rows($db,'SELECT code,label FROM campus_v3_category ORDER BY sort_order,label'),'label','code');
    }

    public static function typeSettings(DbConnection $db): array {
        return array_column(self::rows($db,'SELECT * FROM campus_v3_type ORDER BY sort_order,label'),null,'code');
    }

    public static function definitions(DbConnection $db,int $club): array {
        $extended=CampusFacilityOperations::ready($db);
        $ruleColumns=$extended ? ',R.title AS rule_title,R.cost AS rule_cost,R.days AS rule_days,R.capacity,R.demand,R.variable_cost,R.price,R.effects' : '';
        $ruleJoin=$extended ? ' LEFT JOIN campus_facility_rule R ON R.building_id=B.id' : '';
        $rows=self::rows($db,"SELECT B.*,T.construction_deadline,T.construction_started,T.completion_notified,O.cost AS order_cost,
            X.points AS stage_points,X.upkeep AS stage_upkeep,X.asset AS stage_asset$ruleColumns
            FROM stadiumbuilding B LEFT JOIN buildings_of_team T ON T.building_id=B.id AND T.team_id=$club
            LEFT JOIN campus_v3_order O ON O.club_id=$club AND O.building_id=B.id LEFT JOIN campus_v3_stage X ON X.building_id=B.id$ruleJoin ORDER BY B.infra_level,B.id");
        return $rows;
    }

    private static function groups(array $definitions): array {
        $known = array_column($definitions,null,'id');
        $groups = [];
        foreach ($definitions as $row) {
            $root = $row;
            $checked = [];
            while (empty($root['infra_area']) && isset($known[$root['required_building_id']]) && !isset($checked[$root['id']])) {
                $checked[$root['id']] = true;
                $root = $known[$root['required_building_id']];
            }
            $groups[self::code($root)][] = $row;
        }
        return $groups;
    }

    public static function level(int $points): array {
        $bounds = self::LEVELS;
        $config = array_map('trim',explode(',',(string)getConfig('campus_v3_thresholds','')));
        if (count($config) === count($bounds) && $config[0] === '0') {
            $valid = true;
            foreach ($config as $i=>$n) if (!ctype_digit($n) || ($i && (int)$n <= (int)$config[$i-1]) || (int)$n > 1000000) $valid = false;
            if ($valid) $bounds = array_map('intval',$config);
        }
        $level = 1;
        foreach ($bounds as $i=>$threshold) if ($points >= $threshold) $level = $i+1;
        $base = $bounds[$level-1];
        $next = $bounds[$level] ?? null;
        return ['level'=>$level,'maximum'=>count($bounds),'base'=>$base,'next'=>$next,
            'percent'=>$next === null ? 100 : (int)floor(100*($points-$base)/($next-$base))];
    }

    public static function slots(int $level): int {
        $base = max(1,min(10,(int)getConfig('campus_v3_project_limit',3)));
        $step = max(0,min(10,(int)getConfig('campus_v3_project_unlock_step',5)));
        return min(10,$base+($step ? intdiv($level,$step) : 0));
    }

    public static function catalog(DbConnection $db,int $club,int $now): array {
        $groups = self::groups(self::definitions($db,$club));
        $maintenance=array_column(self::rows($db,"SELECT type,last_service FROM campus_v3_condition WHERE club_id=$club"),'last_service','type');
        $settings = self::typeSettings($db);
        $extended=CampusFacilityOperations::ready($db);
        $preferences=$extended ? CampusFacilityOperations::preferences($db,$club) : [];
        $venue=$extended ? CampusFacilityOperations::venue($db,$club) : [];
        $cards = $projects = [];
        $points = 0;
        $axis = array_fill_keys(array_keys(self::AXES),0);
        $owned = [];
        foreach ($groups as $type=>$rows) {
            $data = $settings[$type] ?? [
                'label'=>'','category'=>in_array($type,self::STADIUM_TYPES,true)?'stadium':'special',
                'unlock_level'=>1,'active'=>1,'public'=>1,'infrastructure'=>25,'upkeep'=>0,'profile'=>'infra','asset'=>''
            ];
            if (!isset($settings[$type]) && in_array($type,self::STADIUM_TYPES,true)) $data['category']='stadium';
            $built = $planned = [];
            foreach ($rows as $row) {
                if ($row['construction_deadline'] === null) continue;
                if ((int)$row['construction_deadline'] <= $now) {
                    $built = $row;
                    $owned[(int)$row['id']] = true;
                } else {
                    $planned[] = $row;
                }
            }
            $current = $built ? max(1,(int)$built['infra_level']) : 0;
            $infrastructure = $data['category']==='stadium' && !isset($rows[0]['rule_cost']) ? 0 : (int)($built['stage_points'] ?? $current*(int)$data['infrastructure']);
            $points += $infrastructure;
            if (isset($axis[$data['profile']])) $axis[$data['profile']] += $infrastructure;
            $card = [
                'code'=>$type,'label'=>$data['label'] ?: self::label(($built ?: $rows[0])['name']),
                'description'=>self::BENEFITS[$type] ?? self::label(($built ?: $rows[0])['description']),
                'category'=>$data['category'],'managed'=>isset($rows[0]['rule_cost']),'unlock'=>(int)$data['unlock_level'],'active'=>(bool)$data['active'],
                'public'=>(bool)$data['public'],'allow_images'=>(bool)($data['allow_images'] ?? true),
                'allow_upgrades'=>(bool)($data['allow_upgrades'] ?? true),'current'=>$current,'completed'=>$built,'rows'=>$rows,'projects'=>$planned,
                'maximum'=>isset($rows[0]['rule_cost']) ? max(5,$current) : max(1,max(array_map('intval',array_column($rows,'infra_level')))),
                'points'=>$infrastructure,'points_each'=>(int)$data['infrastructure'],
                'upkeep'=>(int)($built['stage_upkeep'] ?? $current*(int)$data['upkeep']),'upkeep_each'=>(int)$data['upkeep'],'asset'=>$data['asset']
            ];
            $serviceAt=max((int)($maintenance[$type] ?? 0),(int)($built['construction_deadline'] ?? 0));
            $card['condition']=$current ? CampusFacilityOperations::condition($serviceAt,$now) : null;
            $card['preferences']=$preferences[$type] ?? [];
            $card['operating']=$current && (!$card['managed'] || ($card['active'] && empty($card['preferences']['closed']) && $card['condition']>=25));
            $card['stage_rules']=[];
            foreach ($rows as $row) if (isset($row['rule_cost']) && (int)$row['infra_level']<=5) {
                $card['stage_rules'][(int)$row['infra_level']] ??= CampusFacilityOperations::stage($row);
            }
            $card['maintenance']=$card['condition'] !== null && $card['condition']<75 && ($card['managed'] || $card['category']!=='stadium')
                ? max(500,(int)ceil($card['upkeep']*(100-$card['condition'])/100)) : 0;
            if ($card['active'] || $built || $planned) $cards[$type] = $card;
        }
        uasort($cards,static fn($a,$b)=>(($settings[$a['code']]['sort_order'] ?? 1000) <=> ($settings[$b['code']]['sort_order'] ?? 1000)) ?: strcmp($a['label'],$b['label']));
        $level = self::level($points);
        $unlocks = [];
        foreach ($cards as $code=>&$card) {
            $card['requirement']=match($code) {
                'battery'=>empty($cards['solar']['current']) ? 'Solaranlage erforderlich' : '',
                'hospitality'=>$extended && empty($venue['vip']) ? 'VIP-Plätze erforderlich' : '',
                default=>'',
            };
            $card['locked'] = !$card['current'] && $card['unlock']>$level['level'];
            $card['choices'] = [];
            if ($card['active'] && !$card['locked'] && !$card['requirement'] && !$card['projects'] && (!$card['current'] || $card['allow_upgrades'])) {
                $cost = $days = $premium = 0;
                $previous = (int)($card['completed']['id'] ?? 0);
                foreach ($card['rows'] as $row) {
                    if ($row['construction_deadline'] !== null) continue;
                    $required = (int)$row['required_building_id'];
                    $chosenLevel=max(1,(int)$row['infra_level']);
                    if ($card['managed']) {
                        if (!isset($row['rule_cost']) || $chosenLevel!==$card['current']+count($card['choices'])+1 || $chosenLevel>5) continue;
                    } elseif ($previous ? $required !== $previous : $required && !isset($owned[$required])) continue;
                    if ($card['managed'] && in_array($code,['parking','garage'],true)
                        && (int)$row['capacity']>max(100,(int)($venue['capacity'] ?? 0)*0.40)) break;
                    $previous = (int)$row['id'];
                    $cost += max(0,(int)($row['rule_cost'] ?? $row['costs']));
                    $days += max(0,(int)($row['rule_days'] ?? $row['construction_time_days']));
                    $premium += $card['managed'] ? 0 : max(0,(int)$row['premiumfee']);
                    $chosenLevel = max(1,(int)$row['infra_level']);
                    $targetPoints=(int)($row['stage_points'] ?? $chosenLevel*$card['points_each']);
                    $targetUpkeep=(int)($row['stage_upkeep'] ?? $chosenLevel*$card['upkeep_each']);
                    $card['choices'][] = ['id'=>$previous,'level'=>$chosenLevel,'cost'=>$cost,'days'=>$days,'premium'=>$premium,
                        'points'=>$card['category']==='stadium' && !$card['managed'] ? 0 : $targetPoints-$card['points'],'upkeep'=>$targetUpkeep-$card['upkeep'],
                        'asset'=>self::asset(array_replace($card,['completed'=>$row]),$chosenLevel)];
                    if (!$card['allow_upgrades']) break;
                }
            }
            if ($card['locked'] && $card['active']) $unlocks[] = ['label'=>$card['label'],'level'=>$card['unlock'],'code'=>$code];
            $card['current_project']=null;
            foreach ($card['projects'] as $row) {
                $start = (int)($row['construction_started'] ?: $row['construction_deadline']-$row['construction_time_days']*86400);
                $end = (int)$row['construction_deadline'];
                $project = ['id'=>(int)$row['id'],'code'=>$code,'label'=>$card['label'],'level'=>max(1,(int)$row['infra_level']),
                    'start'=>$start,'end'=>$end,'waiting'=>$start>$now,'days'=>(int)ceil(($end-$now)/86400),
                    'cost'=>(int)($row['order_cost'] ?? $row['costs']),
                    'progress'=>max(0,min(100,(int)floor(100*($now-$start)/max(1,$end-$start))))];
                $projects[]=$project;
                if (!$project['waiting']) $card['current_project'] ??= $project;
            }
            unset($card['rows'],$card['projects']);
        }
        unset($card);
        usort($projects,static fn($a,$b)=>$a['start'] <=> $b['start']);
        $step = max(0,min(10,(int)getConfig('campus_v3_project_unlock_step',5)));
        if ($step && ($nextSlot = (intdiv($level['level'],$step)+1)*$step) <= $level['maximum'] && self::slots($nextSlot)>self::slots($level['level'])) {
            $unlocks[] = ['label'=>'Zusätzlicher Bauplatz','level'=>$nextSlot,'code'=>''];
        }
        usort($unlocks,static fn($a,$b)=>$a['level']<=>$b['level']);
        $profile = ['infra'=>min(100,(int)round($points/26))];
        foreach ($axis as $key=>$value) if ($key !== 'infra') $profile[$key]=min(100,(int)round($value/5));
        return compact('cards','projects','points','level','unlocks','profile') + ['slots'=>self::slots($level['level'])];
    }

    public static function label(?string $label): string {
        $label = (string)$label;
        return $label !== '' && hasMessage($label) ? (string)getMessage($label) : $label;
    }

    public static function seasonId(DbConnection $db,int $league,int $fallback=0): int {
        $row = self::rows($db,"SELECT id FROM saison WHERE liga_id=$league AND beendet='0' ORDER BY id DESC LIMIT 1")[0] ?? [];
        return (int)($row['id'] ?? $fallback);
    }

    public static function record(DbConnection $db,int $club,int $season,string $code,string $event,int $level,int $cost,int $time,int $points=0): void {
        $db->queryInsert(['club_id'=>$club,'season_id'=>$season,'type'=>$code,'event'=>$event,'level'=>$level,
            'cost'=>$cost,'happened'=>$time,'points'=>$points],'campus_v3_history');
    }

    public static function asset(array $card,int $level): string {
        $code = $card['code'];
        $facilityPhotos = [
            'training'=>'sport','hospitality'=>'hospitality-reception','vip'=>'hospitality',
            'fanshop'=>'fanshop','catering'=>'catering','museum'=>'museum','parking'=>'parking',
            'youth'=>'youth-base','scouting'=>'scouting','media'=>'media','sponsor'=>'sponsor','hotel'=>'hotel',
        ];
        $overrides = [
            [$card['completed']['stage_asset'] ?? '','~^img/[a-zA-Z0-9_/-]+\.(?:png|jpe?g|webp)$~iD'],
            [$card['asset'] ?? '','~^img/[a-zA-Z0-9_./-]+$~D'],
        ];
        foreach ($overrides as [$override,$pattern]) {
            if (isset($facilityPhotos[$code]) && preg_match('~^img/assets/campus/[^/]+/asset_[a-z0-9_]+_lvl[0-9]+\.webp$~iD',$override)) continue;
            if (preg_match($pattern,$override) && is_file(BASE_FOLDER.'/'.$override)) return $override;
        }
        $phase = !empty($card['managed']) ? (int)max(1,min(4,$level-1))
            : ($level >= 9 ? 4 : ($level >= 6 ? 3 : ($level >= 3 ? 2 : 1)));
        if ($level && in_array($code,['training','youth'],true)) {
            $photo = 'img/campus-center/'.$code.'-'.$phase.'.webp';
            if (is_file(BASE_FOLDER.'/'.$photo)) return $photo;
        }
        if (isset($facilityPhotos[$code])) {
            $photo = 'img/campus-center/'.$facilityPhotos[$code].'.webp';
            if (is_file(BASE_FOLDER.'/'.$photo)) return $photo;
            if ($code==='hospitality' && is_file(BASE_FOLDER.'/img/campus-center/hospitality.webp')) return 'img/campus-center/hospitality.webp';
        }
        $picture = basename((string)($card['completed']['picture'] ?? ''));
        if ($picture && is_file(BASE_FOLDER.'/uploads/stadiumbuilding/'.$picture)) return 'uploads/stadiumbuilding/'.$picture;
        if ($level && $code==='academy') return 'img/campus-center/youth-'.$phase.'.webp';
        $cover = $code;
        if (preg_match('/^[a-z][a-z0-9_-]*$/D',$cover) && is_file(BASE_FOLDER.'/img/campus-center/'.$cover.'.webp')) {
            return 'img/campus-center/'.$cover.'.webp';
        }
        return self::placeholder($card['category']);
    }

    public static function placeholder(string $category): string {
        return match($category) {
            'stadium'=>'img/stadium-bg.webp',
            'traffic'=>'img/campus-center/parking.webp',
            'training','sport'=>'img/campus-center/sport.webp',
            'youth'=>'img/campus-center/youth.webp',
            'fans'=>'img/campus-center/fans.webp',
            'club'=>'img/campus-center/club.webp',
            default=>'img/campus-center/special.webp',
        };
    }
}

