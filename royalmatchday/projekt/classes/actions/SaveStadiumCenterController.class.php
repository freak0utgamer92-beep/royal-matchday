<?php

final class SaveStadiumCenterController implements IActionController {
    public function __construct(private I18n $i18n, private WebSoccer $websoccer, private DbConnection $db) {}

    public static function token(): string {
        return $_SESSION['stadium_center_token'] ??= bin2hex(random_bytes(32));
    }

    public static function requirePost(): void {
        $token = $_POST['stadium_token'] ?? null;
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_string($token)
            || !isset($_SESSION['stadium_center_token']) || !hash_equals($_SESSION['stadium_center_token'],$token)) {
            throw new RuntimeException('Bitte lade die Stadionzentrale neu und sende das Formular erneut.');
        }
    }

    public function executeAction($parameters) {
        self::requirePost();
        $club = (int) $this->websoccer->getUser()->getClubId($this->websoccer,$this->db);
        if ($club < 1) throw new RuntimeException('Du verwaltest aktuell keinen Verein.');
        $db = $this->db;
        $db->connection->begin_transaction();
        try {
            $result = $db->querySelect('S.*','stadion S JOIN verein V ON V.stadion_id=S.id','V.id=%d FOR UPDATE',[$club]);
            $stadium = $result->fetch_assoc();
            $result->free();
            if (!$stadium) throw new RuntimeException('Für deinen Verein fehlt ein Stadion.');
            $id = (int) $stadium['id'];
            $db->connection->query("INSERT IGNORE INTO stadium_center_layout(stadium_id) VALUES ($id)");
            $layout = StadiumCenterLayout::decodeForView(StadiumCenterLayout::load($db,$id));
            if ((string) $layout['revision'] !== ($_POST['revision'] ?? null)) {
                throw new RuntimeException('Das Stadion wurde inzwischen geändert. Bitte öffne das Formular erneut.');
            }
            $blocks = array_column($layout['blocks'],null,'id');
            $names = $layout['names'];
            $prices = $layout['base_prices'];
            $op = $_POST['operation'] ?? '';
            if (in_array($op,['block','guest-mix'],true)) {
                $r = $db->querySelect('id','stadium_construction','team_id=%d AND LEAST(p_steh,p_sitz,p_haupt_steh,p_haupt_sitz,p_vip)<0',[$club],1);
                $reduction = (bool)$r->fetch_assoc();
                $r->free();
                if ($reduction) throw new RuntimeException('Solange der Umbau oder Rückbau läuft, sind Platzzuordnungen gesperrt.');
            }
            if ($op === 'labels') {
                $this->saveMarkers($id,$layout['revision'],$blocks);
            } elseif ($op === 'clear-image') {
                $db->queryUpdate(['image'=>null,'revision'=>(int)$layout['revision']+1],'stadium_center_layout','stadium_id=%d',[$id]);
            } elseif ($op === 'guest-mix') {
                $raw = $_POST['guest_stands'] ?? '';
                $layout['guest_stands'] = $raw === '' ? null : filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>(int)$stadium['p_steh']]]);
                if ($layout['guest_stands'] === false) throw new InvalidArgumentException('Ungültige Anzahl für die Gästestehplätze.');
                $pool = StadiumCenterLayout::baseline($stadium,$layout);
                if ($layout['guest_stands'] !== null && $pool['guest_stands'] !== $layout['guest_stands']) {
                    throw new RuntimeException('Die gewünschte Aufteilung überschreitet vorhandene Sitzplätze, Stehplätze oder das Gästekontingent.');
                }
                foreach ($blocks as $area) foreach ($area['counts'] as $type=>$count) {
                    $pool[$type] -= $count;
                    if ($pool[$type] < 0) throw new RuntimeException('Ändere zuerst die Platzzuordnung in den betroffenen Blöcken.');
                }
                $this->writeBlocks($id,$layout,$blocks,$names,$prices);
            } elseif ($op === 'block' || $op === 'remove' || $op === 'price') {
                $block = $_POST['block'] ?? '';
                if (!is_string($block) || ($block !== '' && !isset($blocks[$block]) && !in_array($block,StadiumCenterLayout::baseKeys(),true))) {
                    throw new InvalidArgumentException('Der Stadionblock ist nicht verfügbar.');
                }
                if ($op === 'remove') {
                    if (!isset($blocks[$block])) throw new RuntimeException('Nur eigene Blöcke können aufgelöst werden.');
                    $pending = $db->querySelect('id','stadium_construction','team_id=%d AND center_block_id=\'%s\'',[$club,$block],1);
                    $running = $pending->num_rows > 0;
                    $pending->free();
                    if ($running) throw new RuntimeException('Dieser Block gehört zu einem laufenden Bauprojekt.');
                    unset($blocks[$block]);
                    $markers = array_values(array_filter($layout['markers'],static fn($marker)=>$marker['block'] !== $block));
                    $db->queryUpdate(['markers'=>json_encode($markers,JSON_THROW_ON_ERROR)],'stadium_center_layout','stadium_id=%d',[$id]);
                } elseif ($op === 'block') {
                    $name = self::label($_POST['name'] ?? null);
                    if ($block === '' || isset($blocks[$block])) {
                        if ($block === '' && count($blocks) >= 24) throw new RuntimeException('Es sind bis zu 24 zusätzliche Blöcke möglich.');
                        $counts = [];
                        $pool = StadiumCenterLayout::baseline($stadium,$layout);
                        foreach ($blocks as $key => $old) {
                            if ($key === $block) continue;
                            foreach ($old['counts'] as $type => $count) $pool[$type] -= $count;
                        }
                        foreach (StadiumCenterLayout::FIELDS as $type => $label) {
                            $raw = $_POST['counts'][$type] ?? '0';
                            $value = filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>max(0,$pool[$type])]]);
                            if ($value === false) throw new RuntimeException('Zu wenige freie Bestandsplätze für ' . $label . '.');
                            $counts[$type] = $value;
                        }
                        if (!array_sum($counts)) throw new RuntimeException('Weise dem Block mindestens einen Bestandsplatz zu.');
                        if ($block === '') $block = 'block-' . bin2hex(random_bytes(5));
                        $blocks[$block] = ['id'=>$block,'name'=>$name,'counts'=>$counts,'prices'=>$blocks[$block]['prices'] ?? []];
                    } else {
                        $names[$block] = $name;
                    }
                } else {
                    $context = $_POST['ticket_context'] ?? null;
                    if (!is_string($context) || !isset(TicketingService::CONTEXTS[$context])) throw new InvalidArgumentException('Ungültiger Wettbewerb.');
                    $area = StadiumCenterLayout::allocate(StadiumCenterLayout::baseline($stadium,$layout),$layout)[$block] ?? null;
                    if (!$area) throw new InvalidArgumentException('Ungültiger Stadionblock.');
                    [$min,$max] = TicketingService::bounds();
                    $values = [];
                    foreach ($area['counts'] as $type => $capacity) {
                        $raw = $_POST['prices'][$type] ?? '';
                        if (!$capacity || $raw === '') continue;
                        $price = filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]);
                        if ($price === false) throw new InvalidArgumentException('Der Preis für ' . StadiumCenterLayout::FIELDS[$type] . ' liegt außerhalb der Spielweltgrenzen.');
                        $values[$type] = $price;
                    }
                    if (isset($blocks[$block])) $blocks[$block]['prices'][$context] = $values;
                    else $prices[$block][$context] = $values;
                }
                $this->writeBlocks($id,$layout,$blocks,$names,$prices);
            } elseif ($op === 'maintain') {
                $this->maintain($club,$stadium);
            } else {
                throw new InvalidArgumentException('Unbekannte Stadionaktion.');
            }
            $db->connection->commit();
        } catch (Throwable $error) {
            $db->connection->rollback();
            throw $error;
        }
        $this->websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,'Stadion gespeichert',''));
        return 'stadium';
    }

    private function saveMarkers(int $stadium, int $revision, array $blocks): void {
        $input = $_POST['markers'] ?? null;
        if (!is_string($input) || strlen($input) > 14000) throw new InvalidArgumentException('Ungültige Stadionbeschriftungen.');
        $raw = json_decode($input,true,16,JSON_THROW_ON_ERROR);
        if (!is_array($raw) || !array_is_list($raw) || count($raw) > 30) throw new InvalidArgumentException('Es sind bis zu 30 Markierungen möglich.');
        $markers = [];
        foreach ($raw as $mark) {
            $block = $mark['block'] ?? '';
            if (!is_string($block) || ($block && !isset($blocks[$block]) && !in_array($block,StadiumCenterLayout::baseKeys(),true))) {
                throw new InvalidArgumentException('Bitte verknüpfe die Beschriftung mit einem verfügbaren Block.');
            }
            $x = filter_var($mark['x'] ?? null,FILTER_VALIDATE_FLOAT);
            $y = filter_var($mark['y'] ?? null,FILTER_VALIDATE_FLOAT);
            if ($x === false || $y === false || !is_finite($x) || !is_finite($y) || $x < 0 || $x > 100 || $y < 0 || $y > 100) {
                throw new InvalidArgumentException('Markierungen müssen auf dem Stadionbild liegen.');
            }
            $markers[] = ['text'=>self::label($mark['text'] ?? null),'block'=>$block,'x'=>round($x,2),'y'=>round($y,2)];
        }
        $this->db->queryUpdate(['markers'=>json_encode($markers,JSON_THROW_ON_ERROR),'show_labels'=>isset($_POST['show_labels'])?1:0,
            'revision'=>$revision+1],'stadium_center_layout','stadium_id=%d',[$stadium]);
    }

    private function writeBlocks(int $stadium,array $layout,array $blocks,array $names,array $prices): void {
        $payload = ['custom'=>array_values($blocks),'names'=>$names,'base_prices'=>$prices,'guest_stands'=>$layout['guest_stands']];
        $this->db->queryUpdate(['blocks'=>json_encode($payload,JSON_THROW_ON_ERROR),'revision'=>(int)$layout['revision']+1],
            'stadium_center_layout','stadium_id=%d',[$stadium]);
    }

    private function maintain(int $club, array $stadium): void {
        $type = $_POST['facility'] ?? null;
        if (!is_string($type) || !isset(StadiumCenterDataService::FACILITIES[$type])) throw new InvalidArgumentException('Unbekannte Ausstattung.');
        if ($type==='videowall' && CampusFacilityOperations::ready($this->db)) {
            throw new RuntimeException('Die Videowand wird im Vereinsgelände unter Stadion gewartet.');
        }
        $interval = max(1,(int) getConfig('stadium_maintenanceinterval_' . $type,1));
        if ((int) $stadium['maintenance_' . $type] >= $interval) throw new RuntimeException('Diese Anlage braucht derzeit keine Wartung.');
        $cost = StadiumCenterDataService::maintenanceCost($this->websoccer,$stadium,$type);
        if ($cost <= 0) throw new RuntimeException('Diese Anlage steht noch nicht zur Verfügung.');
        $result = $this->db->querySelect('finanz_budget','verein','id=%d FOR UPDATE',[$club]);
        $row = $result->fetch_assoc();
        $result->free();
        if ((int) $row['finanz_budget'] < $cost) throw new RuntimeException('Das Vereinsbudget reicht für diese Wartung nicht aus.');
        BankAccountDataService::bookDebit($this->websoccer,$this->db,$club,$cost,'stadium_center_maintenance_subject',$stadium['name'],
            ['source_system'=>'stadium','reference_type'=>'stadium','reference_id'=>(int)$stadium['id']],true);
        $this->db->queryUpdate(['maintenance_'.$type=>$interval],'stadion','id=%d',[(int)$stadium['id']]);
    }

    private static function label($raw): string {
        if (!is_string($raw)) throw new InvalidArgumentException('Bitte gib eine Bezeichnung ein.');
        $name = trim($raw);
        if ($name === '' || mb_strlen($name) > 65) throw new InvalidArgumentException('Bitte verwende 1 bis 65 Zeichen für die Bezeichnung.');
        return $name;
    }
}
