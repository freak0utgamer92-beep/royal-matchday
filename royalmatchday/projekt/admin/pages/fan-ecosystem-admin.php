<?php
if (!$admin['r_admin'] && !$admin['r_demo']) {
	echo '<p>' . escapeOutput(getMessage('error_access_denied')) . '</p>';
	return;
}
if (!class_exists('FanEcosystemService')) {
	echo '<p>FanEcosystemService nicht gefunden.</p>';
	return;
}
FanEcosystemService::ensureSchema($db);
$flash = '';
$centerReady = FanCenterService::ready($db);
$centerFields = FanCenterService::settingDefinitions();
$partnerTerms=ClubManagementService::ready($db) && FanCenterDashboard::hasTable($db,'club_sponsor_contract');
if ($partnerTerms && !empty($_POST['sponsor_market_save']) && !empty($admin['r_admin']) && empty($admin['r_demo'])) {
    try {
        $token=$_POST['fan_center_token']??null;
        if (!is_string($token) || !hash_equals(FanCenterService::token(),$token)) throw new RuntimeException('Bitte lade das AdminCenter neu.');
        $sponsor=(int)($_POST['market_sponsor']??0);
        $scope=(string)($_POST['market_scope']??'');
        if (!ClubManagementService::query($db,'SELECT id FROM sponsor WHERE id=?',[$sponsor])
            || ($scope!=='legacy' && !isset(SponsorCenterService::SCOPES[$scope]))) {
            throw new RuntimeException('Wähle einen Sponsor und einen gültigen Tätigkeitsbereich.');
        }
        $targets=preg_split('/[\s,]+/',strtoupper(trim((string)($_POST['market_targets']??''))),-1,PREG_SPLIT_NO_EMPTY);
        $targets=array_values(array_unique($targets));
        if (in_array($scope,['local','regional'],true)) {
            $table=$scope==='local'?'verein':'liga';
            if (!$targets || count($targets)>100 || array_filter($targets,static fn($id)=>!ctype_digit($id) || (int)$id<1)) {
                throw new RuntimeException('Gib gültige Vereins- oder Liga-IDs ein.');
            }
            $targets=array_values(array_unique(array_map('intval',$targets)));
            $existing=ClubManagementService::query($db,"SELECT id FROM $table WHERE id IN (".implode(',',array_fill(0,count($targets),'?')).')',$targets);
            if (count($existing)!==count($targets)) throw new RuntimeException('Mindestens eine der angegebenen IDs ist unbekannt.');
        }
        if (in_array($scope,['national','international'],true)) {
            if (count($targets)>100 || array_filter($targets,static fn($code)=>!preg_match('/^[A-Z]{2}$/D',$code))
                || ($scope==='national'?count($targets)!==1:count($targets)<2)) {
                throw new RuntimeException('National ist ein Ländercode nötig, international sind mindestens zwei nötig.');
            }
        }
        if ($scope==='legacy') {
            ClubManagementService::query($db,'DELETE FROM sponsor_market_scope WHERE sponsor_id=?',[$sponsor]);
        } else {
            $targets=json_encode($scope==='global'?[]:$targets,JSON_THROW_ON_ERROR);
            ClubManagementService::query($db,'INSERT INTO sponsor_market_scope VALUES (?,?,?) ON DUPLICATE KEY UPDATE scope=?,targets=?',
                [$sponsor,$scope,$targets,$scope,$targets]);
        }
        $flash='<p class="alert alert-success">Tätigkeitsbereich gespeichert.</p>';
    } catch (Throwable $error) {
        $flash='<p class="alert alert-error">'.escapeOutput($error->getMessage()).'</p>';
    }
}
if ($partnerTerms && !empty($_POST['partner_terms_save']) && !empty($admin['r_admin']) && empty($admin['r_demo'])) {
    try {
        $token=$_POST['fan_center_token']??null;
        if (!is_string($token) || !hash_equals(FanCenterService::token(),$token)) throw new RuntimeException('Bitte lade die Fan-Konfiguration erneut.');
        $amount=filter_var($_POST['partner_amount']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>1000000]]);
        $contract=(int)($_POST['partner_contract']??0);
        $signed=ClubManagementService::query($db,'SELECT club_id,slot_type FROM club_sponsor_contract WHERE id=? AND active=1',[$contract])[0]??[];
        if ($amount===false || !$signed) {
            throw new RuntimeException('Wähle einen aktiven Vertrag und einen gültigen Höchstbetrag.');
        }
        $up = filter_var($_POST['promotion_pct']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>100]]);
        $down = filter_var($_POST['relegation_pct']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>90]]);
        if ($up===false || $down===false) throw new RuntimeException('Ungültige Anpassung für Aufstieg oder Abstieg.');
        $outfitter=[];
        foreach (['discount'=>60,'sales'=>40,'grant'=>1000000,'units'=>1000000] as $key=>$max) {
            $value=filter_var($_POST['outfitter_'.$key]??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>$max]]);
            if ($value===false) throw new RuntimeException('Ungültige Ausrüsterklausel.');
            $outfitter[]=$value;
        }
        $outfitter[]=(int)isset($_POST['outfitter_exclusive']);
        if ($signed['slot_type']!=='outfitter' && array_sum($outfitter)>0) throw new RuntimeException('Ausrüsterklauseln setzen einen Ausrüstervertrag voraus.');
        FanCenterService::atomic($db,static function () use ($db,$contract,$amount,$up,$down,$signed,$outfitter) {
            CampusCenterService::lockClub($db,(int)$signed['club_id']);
            ClubManagementService::query($db,'INSERT INTO club_sponsor_event_terms VALUES (?,?) ON DUPLICATE KEY UPDATE max_amount=?',[$contract,$amount,$amount]);
            ClubManagementService::query($db,'INSERT INTO club_sponsor_league_terms VALUES (?,?,?) ON DUPLICATE KEY UPDATE promotion_pct=?,relegation_pct=?',[$contract,$up,$down,$up,$down]);
            if ($signed['slot_type']==='outfitter') {
                ClubManagementService::query($db,'INSERT INTO club_sponsor_outfitter_terms VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE
                    discount_pct=?,sales_pct=?,marketing_grant=?,min_units=?,exclusive_edition=?',[$contract,...$outfitter,...$outfitter]);
            }
        });
        $flash='<p class="alert alert-success">Vertragsklauseln gespeichert.</p>';
    } catch (Throwable $error) {
        $flash='<p class="alert alert-error">'.escapeOutput($error->getMessage()).'</p>';
    }
}
if ($centerReady && !empty($_POST['fan_center_save']) && !empty($admin['r_admin']) && empty($admin['r_demo'])) {
    $token = $_POST['fan_center_token'] ?? null;
    try {
        if (!is_string($token) || !hash_equals(FanCenterService::token(), $token)) {
            throw new RuntimeException('Bitte öffne die Fan-Konfiguration erneut.');
        }
        $posted = $_POST['settings'] ?? [];
        FanCenterService::atomic($db, static function () use ($db,$posted,$centerFields) {
            foreach ($centerFields as $key => [$label,$min,$max]) {
                $value = $posted[$key] ?? null;
                if (!is_numeric($value) || !is_finite((float)$value) || $value<$min || $value>$max
                    || (str_starts_with($key,'enabled_') && !in_array((float)$value,[0.0,1.0],true))) {
                    throw new RuntimeException('Ungültiger Wert für '.$label.'.');
                }
                FanCenterService::query($db,'INSERT INTO fan_center_settings VALUES (?,?) ON DUPLICATE KEY UPDATE value=?',
                    [$key,$value,$value]);
            }
        });
        $flash = '<p class="alert alert-success">Fan-Zentrale gespeichert.</p>';
    } catch (RuntimeException $error) {
        $flash = '<p class="alert alert-error">'.escapeOutput($error->getMessage()).'</p>';
    }
}

if (isset($_POST['faneco_save_rules']) && empty($admin['r_demo'])) {
	$keys = isset($_POST['rule_key']) && is_array($_POST['rule_key']) ? $_POST['rule_key'] : array();
	$thr = isset($_POST['rule_threshold']) && is_array($_POST['rule_threshold']) ? $_POST['rule_threshold'] : array();
	$cool = isset($_POST['rule_cooldown']) && is_array($_POST['rule_cooldown']) ? $_POST['rule_cooldown'] : array();
	$en = isset($_POST['rule_enabled']) && is_array($_POST['rule_enabled']) ? $_POST['rule_enabled'] : array();
	foreach ($keys as $i => $key) {
		FanEcosystemService::upsertRule(
			$db,
			(string) $key,
			isset($thr[$i]) ? (float) $thr[$i] : 0.0,
			isset($cool[$i]) ? (int) $cool[$i] : 24,
			isset($en[$i]) ? (int) $en[$i] : 0
		);
	}
	$flash = '<p class="alert alert-success">' . escapeOutput(getMessage('faneco_admin_saved')) . '</p>';
}

$rules = FanEcosystemService::getRules($db);
$eventLabels = array(
	'derby_event' => getMessage('faneco_admin_event_derby_event'),
	'growth_down' => getMessage('faneco_admin_event_growth_down'),
	'growth_up' => getMessage('faneco_admin_event_growth_up'),
	'low_mood' => getMessage('faneco_admin_event_low_mood'),
	'title_race_win' => getMessage('faneco_admin_event_title_race_win'),
);
?>
<h1><?php echo escapeOutput(getMessage('faneco_admin_title')); ?></h1>
<?php echo $flash; ?>
<?php if ($partnerTerms && !empty($admin['r_admin']) && empty($admin['r_demo'])) { ?>
<form method="post">
    <h2>Sponsorenzuschüsse und Vertragsklauseln</h2>
    <p>Ein Zuschuss kann je Vertrag einmal pro Saison genutzt werden und deckt höchstens 65 % der Veranstaltungskosten.</p>
    <input type="hidden" name="fan_center_token" value="<?php echo escapeOutput(FanCenterService::token()); ?>">
    <label>Aktiver Sponsorvertrag
        <select name="partner_contract" required><option value="">Auswählen</option>
        <?php foreach (ClubManagementService::query($db,"SELECT C.id,V.name club,S.name sponsor,T.max_amount
            FROM club_sponsor_contract C JOIN verein V ON V.id=C.club_id JOIN sponsor S ON S.id=C.sponsor_id
            LEFT JOIN club_sponsor_event_terms T ON T.contract_id=C.id WHERE C.active=1 ORDER BY V.name,S.name,C.id") as $contract) { ?>
        <option value="<?php echo (int)$contract['id']; ?>"><?php echo escapeOutput($contract['club'].' · '.$contract['sponsor'].' · '.number_format((int)$contract['max_amount'],0,',','.').' €'); ?></option>
        <?php } ?>
        </select>
    </label>
    <label>Maximaler Zuschuss (€) <input name="partner_amount" type="text" data-number-format="integer" inputmode="numeric" required></label>
    <label>Erhöhung bei höherer Liga (%) <input name="promotion_pct" type="number" min="0" max="100" value="0" required></label>
    <label>Abschlag bei niedrigerer Liga (%) <input name="relegation_pct" type="number" min="0" max="90" value="0" required></label>
    <fieldset><legend>Ausrüstervertrag</legend>
    <label>Produktionsrabatt Trikots (%) <input name="outfitter_discount" type="number" min="0" max="60" value="0"></label>
    <label>Beteiligung am Trikotumsatz (%) <input name="outfitter_sales" type="number" min="0" max="40" value="0"></label>
    <label>Marketingzuschuss (€) <input name="outfitter_grant" type="number" min="0" max="1000000" value="0"></label>
    <label>Mindestmenge für den Zuschuss <input name="outfitter_units" type="number" min="0" max="1000000" value="0"></label>
    <label><input name="outfitter_exclusive" type="checkbox" value="1"> Ausrüster-Sonderedition erlauben</label>
    </fieldset>
    <button type="submit" name="partner_terms_save" value="1" class="btn">Vertragsklauseln speichern</button>
</form>
<form method="post">
    <h2>Geografischer Tätigkeitsbereich eines Sponsors</h2>
    <input type="hidden" name="fan_center_token" value="<?php echo escapeOutput(FanCenterService::token()); ?>">
    <label>Sponsor <select name="market_sponsor" required><option value="">Auswählen</option>
    <?php foreach (ClubManagementService::query($db,"SELECT S.id,S.name,G.scope,G.targets FROM sponsor S
        LEFT JOIN sponsor_market_scope G ON G.sponsor_id=S.id ORDER BY S.name,S.id") as $entry) { ?>
    <option value="<?php echo (int)$entry['id']; ?>"><?php echo escapeOutput($entry['name'].' · '.(SponsorCenterService::SCOPES[$entry['scope']??'']??'Stammdaten')
        .($entry['targets'] && $entry['targets']!=='[]'?' · '.implode(', ',json_decode($entry['targets'],true)):'')); ?></option>
    <?php } ?>
    </select></label>
    <label>Tätigkeitsbereich <select name="market_scope"><option value="legacy">Aus Stammdaten</option>
    <?php foreach (SponsorCenterService::SCOPES as $key=>$scope) { ?>
    <option value="<?php echo escapeOutput($key); ?>"><?php echo escapeOutput($scope); ?></option>
    <?php } ?>
    </select></label>
    <label>Zielgebiete <input name="market_targets" type="text" autocomplete="off" maxlength="600"></label>
    <p>Lokal gelten Vereins-IDs, regional Liga-IDs. National und international werden Ländercodes wie DE oder AT verwendet. Mehrere Werte durch Leerzeichen oder Komma trennen.</p>
    <button type="submit" name="sponsor_market_save" value="1" class="btn">Tätigkeitsbereich speichern</button>
</form>
<?php } ?>
<?php if ($centerReady) {
    $values=array_replace(FanCenterService::settingDefaults(),FanCenterService::settings($db));
    $watch=FanCenterService::query($db,"SELECT V.id,V.name,F.fans_total,COALESCE(S.p_steh,0)+COALESCE(S.p_sitz,0)
        +COALESCE(S.p_haupt_steh,0)+COALESCE(S.p_haupt_sitz,0)+COALESCE(S.p_vip,0) capacity,
        P.fans_open,P.fans_latest,COALESCE(A.costs,0) event_costs
        FROM verein V JOIN club_fan_profile F ON F.club_id=V.id LEFT JOIN stadion S ON S.id=V.stadion_id
        LEFT JOIN fan_center_seasons P ON P.club_id=V.id AND P.season_id=(SELECT MAX(X.id) FROM saison X WHERE X.liga_id=V.liga_id AND X.beendet='0')
        LEFT JOIN (SELECT club_id,season_id,SUM(cost) costs FROM fan_center_actions WHERE status IN ('planned','done') GROUP BY club_id,season_id) A
            ON A.club_id=V.id AND A.season_id=P.season_id
        WHERE V.status=1 AND (COALESCE(S.p_steh,0)+COALESCE(S.p_sitz,0)+COALESCE(S.p_haupt_steh,0)+COALESCE(S.p_haupt_sitz,0)+COALESCE(S.p_vip,0)=0
            OR P.fans_open>0 AND ABS(P.fans_latest-P.fans_open)>P.fans_open*.25 OR COALESCE(A.costs,0)>500000)
        ORDER BY event_costs DESC,V.name LIMIT 50");
?>
<h2>Balancing der Fan-Zentrale</h2>
<form method="post">
    <input type="hidden" name="fan_center_token" value="<?php echo escapeOutput(FanCenterService::token()); ?>">
    <table class="table table-striped"><thead><tr><th>Einstellung</th><th>Wert</th></tr></thead><tbody>
    <?php foreach ($centerFields as $key=>[$label,$min,$max]) { ?>
    <tr><th scope="row"><label for="fan-setting-<?php echo escapeOutput($key); ?>"><?php echo escapeOutput($label); ?></label></th>
    <td><input id="fan-setting-<?php echo escapeOutput($key); ?>" type="number"
        step="<?php echo str_starts_with($key,'enabled_') ? '1' : '0.001'; ?>" class="input-small"
        name="settings[<?php echo escapeOutput($key); ?>]" min="<?php echo $min; ?>" max="<?php echo $max; ?>"
        value="<?php echo escapeOutput($values[$key]); ?>" required></td></tr>
    <?php } ?></tbody></table>
    <?php if (empty($admin['r_demo'])) { ?><button class="btn btn-primary" type="submit" name="fan_center_save" value="1">Fan-Zentrale speichern</button><?php } ?>
</form>
<h2>Auffällige Vereine</h2>
<p>Fehlende Stadionkapazität, mehr als 25 % Änderung der Fanbasis oder über 500.000 € Veranstaltungskosten in der laufenden Saison.</p>
<?php if ($watch) { ?>
<table class="table table-striped"><thead><tr><th>Verein</th><th>Kapazität</th><th>Fanwachstum</th><th>Veranstaltungskosten</th></tr></thead><tbody>
<?php foreach ($watch as $row) { ?><tr><th scope="row"><?php echo escapeOutput($row['name']); ?></th>
<td><?php echo number_format((int)$row['capacity'],0,',','.'); ?></td>
<td><?php echo $row['fans_open']>0 ? number_format(100*($row['fans_latest']-$row['fans_open'])/$row['fans_open'],1,',','.').' %' : '–'; ?></td>
<td><?php echo number_format((int)$row['event_costs'],0,',','.'); ?> €</td></tr><?php } ?>
</tbody></table>
<?php } else { ?><p>Keine auffälligen Vereine gefunden.</p><?php } ?>
<?php } else { ?><p>Für die Fan-Zentrale fehlt Migration 202611260011.</p><?php } ?>
<h2>Benachrichtigungen</h2>
<form method="post">
	<table class="table table-striped table-bordered">
		<thead>
			<tr>
				<th><?php echo escapeOutput(getMessage('faneco_admin_col_event')); ?></th>
				<th><?php echo escapeOutput(getMessage('faneco_admin_col_threshold')); ?></th>
				<th><?php echo escapeOutput(getMessage('faneco_admin_col_cooldown')); ?></th>
				<th><?php echo escapeOutput(getMessage('faneco_admin_col_enabled')); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php foreach ($rules as $idx => $r) { ?>
			<tr>
				<td>
					<?php
						$ek = (string) $r['event_key'];
						echo escapeOutput(isset($eventLabels[$ek]) ? (string) $eventLabels[$ek] : $ek);
					?>
					<input type="hidden" name="rule_key[<?php echo (int) $idx; ?>]" value="<?php echo escapeOutput($r['event_key']); ?>">
				</td>
				<td><input type="number" step="0.01" min="0" max="9999" class="input-small" name="rule_threshold[<?php echo (int) $idx; ?>]" value="<?php echo escapeOutput($r['threshold_value']); ?>"></td>
				<td><input type="number" min="1" max="2160" class="input-small" name="rule_cooldown[<?php echo (int) $idx; ?>]" value="<?php echo (int) $r['cooldown_hours']; ?>"></td>
				<td><input type="checkbox" name="rule_enabled[<?php echo (int) $idx; ?>]" value="1" <?php echo ((int) $r['enabled'] === 1 ? 'checked' : ''); ?>></td>
			</tr>
		<?php } ?>
		</tbody>
	</table>
	<button class="btn btn-primary" type="submit" name="faneco_save_rules" value="1"><?php echo escapeOutput(getMessage('faneco_admin_save_btn')); ?></button>
</form>
