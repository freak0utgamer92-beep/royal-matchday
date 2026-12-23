<?php
/**
 * Admin-Seite: KI-Liveticker-Textgenerator (Option A + B)
 *
 * Batch-Vorgenerierung von Tickertexten für alle Aktionstypen via OpenAI/Anthropic.
 * Die generierten Texte werden in spiel_text gespeichert und stehen sofort im Spiel zur Verfügung.
 * Zusätzlich kann hier der API-Schlüssel und das Modell konfiguriert werden.
 */

if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin['r_daten']) {
    echo createErrorMessage('Zugriff verweigert', 'Du hast keine Berechtigung für diese Seite.', true);
    return;
}

if (!class_exists('TickerAiTextService')) {
    echo createErrorMessage('Fehler', 'TickerAiTextService nicht gefunden. Bitte Datei classes/services/TickerAiTextService.class.php prüfen.', true);
    return;
}
if (!class_exists('MatchTickerVariantService')) {
    echo createErrorMessage('Fehler', 'MatchTickerVariantService nicht gefunden.', true);
    return;
}

// Die Konfigurationstabelle wird ausschließlich durch die nummerierten
// Datenbankmigrationen angelegt. Diese Adminseite verändert kein Schema.

if (!AdminCenterWorkspace::query($db,"SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='_ticker_ai_config'")) {
 echo '<h1>KI-Liveticker-Generator</h1>';
 echo createInfoMessage('Konfiguration fehlt','Die vorhandene Datenbankmigration für das Laufzeitschema muss in der Migrationsverwaltung geprüft werden.',true);
 if (isset($acVisible['database-migrations|'])) echo '<p><a href="index.php?site=database-migrations">Datenbank-Migrationen öffnen</a></p>';
 return;
}

if ($_SERVER['REQUEST_METHOD']==='POST' && !AdminCenterWorkspace::actionConfirmed($acCsrf)) {
 http_response_code(403);
 echo createErrorMessage('Aktion nicht bestätigt','Öffne das Generatorformular erneut.',true);
 return;
}

function _tickerai_getDbConfig(DbConnection $db, $name, $default = '') {
    $stmt = @$db->connection->prepare(
        "SELECT `wert` FROM `_ticker_ai_config` WHERE `name` = ? LIMIT 1"
    );
    if (!$stmt) { return $default; }
    $stmt->bind_param('s', $name);
    $stmt->execute();
    $stmt->bind_result($wert);
    $found = $stmt->fetch();
    $stmt->close();
    return ($found && $wert !== null) ? (string) $wert : $default;
}

function _tickerai_setDbConfig(DbConnection $db, $name, $value) {
    $stmt = @$db->connection->prepare(
        "INSERT INTO `_ticker_ai_config` (`name`, `wert`) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE `wert` = VALUES(`wert`)"
    );
    if (!$stmt) { return; }
    $stmt->bind_param('ss', $name, $value);
    $stmt->execute();
    $stmt->close();
}

// -------------------------------------------------------------------------
// Aktuelle Textzahlen aus der DB laden
// -------------------------------------------------------------------------
function _tickerai_getTextCounts(DbConnection $db) {
    $counts = array();
    $res = @$db->connection->query('SELECT `aktion`, COUNT(*) AS c FROM `spiel_text` WHERE `active`=1 GROUP BY `aktion`');
    if ($res) {
        while ($row = $res->fetch_array()) {
            $k = isset($row['aktion']) ? trim((string) $row['aktion']) : '';
            if ($k !== '') {
                $counts[$k] = (int) $row['c'];
            }
        }
        $res->free();
    }
    return $counts;
}

// Alle bekannten Aktionscodes (aus MatchTickerVariantService + TickerAiTextService)
function _tickerai_getAllCodes() {
    $codes = array();
    foreach (MatchTickerVariantService::getAllActionCodesForAdmin() as $c) {
        $c = trim((string) $c);
        if ($c !== '') {
            $codes[$c] = true;
        }
    }
    foreach (array_keys(TickerAiTextService::getActionDescriptions()) as $c) {
        $codes[$c] = true;
    }
    ksort($codes, SORT_STRING);
    return array_keys($codes);
}

// -------------------------------------------------------------------------
// POST-Handler: Einstellungen speichern
// -------------------------------------------------------------------------
$savedSettings = false;
$settingsError  = '';
if (!empty($_POST['do_save_settings'])) {
    if ($admin['r_demo']) {
        $settingsError = 'Im Demo-Modus können keine Einstellungen gespeichert werden.';
    } else {
        $apiKey   = trim((string) (isset($_POST['ticker_ai_api_key'])   ? $_POST['ticker_ai_api_key']   : ''));
        $provider = trim((string) (isset($_POST['ticker_ai_provider'])  ? $_POST['ticker_ai_provider']  : 'openai'));
        $model    = trim((string) (isset($_POST['ticker_ai_model'])     ? $_POST['ticker_ai_model']     : ''));
        if (!in_array($provider, array('openai', 'anthropic', 'gemini', 'groq'), true)) {
            $provider = 'openai';
        }
        _tickerai_setDbConfig($db, 'ticker_ai_api_key',  $apiKey);
        _tickerai_setDbConfig($db, 'ticker_ai_provider', $provider);
        _tickerai_setDbConfig($db, 'ticker_ai_model',    $model);
        $savedSettings = true;
    }
}


// -------------------------------------------------------------------------
// POST-Handler: Texte generieren
// -------------------------------------------------------------------------
$generatedResults = array(); // aktion => array(texts)
$generateError    = '';
$savedCount       = 0;
$doGenerate       = !empty($_POST['do_generate']);
$doSave           = !empty($_POST['do_save_generated']);

if ($doGenerate && !$admin['r_demo']) {
    $selectedCodes = isset($_POST['gen_codes']) && is_array($_POST['gen_codes']) ? $_POST['gen_codes'] : array();
    $perCode       = max(3, min(30, (int) (isset($_POST['gen_count']) ? $_POST['gen_count'] : 10)));
    $apiKey        = TickerAiTextService::getApiKey();
    $provider      = _tickerai_getDbConfig($db, 'ticker_ai_provider', 'openai');
    $model         = _tickerai_getDbConfig($db, 'ticker_ai_model',    '');

    if (empty($apiKey)) {
        $generateError = 'Kein API-Schlüssel konfiguriert. Bitte zuerst in den Einstellungen oben speichern.';
    } elseif (empty($selectedCodes)) {
        $generateError = 'Bitte mindestens einen Aktionstyp auswählen.';
    } else {
        foreach ($selectedCodes as $code) {
            $code = trim((string) $code);
            if ($code === '') {
                continue;
            }
            $texts = TickerAiTextService::generateTexts($code, $perCode, $apiKey, $provider, $model, false);
            if (!empty($texts)) {
                $generatedResults[$code] = $texts;
            }
        }
        if (empty($generatedResults)) {
            $rawResp  = TickerAiTextService::$_lastRawResponse;
            $decoded  = json_decode($rawResp, true);
            if (isset($decoded['error']['message'])) {
                $generateError = '❌ API-Fehler: ' . $decoded['error']['message'];
                if (isset($decoded['error']['code'])) {
                    $generateError .= ' (Code: ' . $decoded['error']['code'] . ')';
                }
            } elseif ($rawResp === '') {
                $generateError = '❌ Keine Antwort erhalten. Prüfe ob der Server api.openai.com erreichen kann.';
            } else {
                $generateError = 'KI hat keine Texte zurückgegeben. API-Schlüssel und Netzwerkverbindung prüfen.';
            }
        }
    }
}

// POST-Handler: API-Test
$apiTestResult = '';
$apiTestError  = '';
if (!empty($_POST['do_api_test']) && !$admin['r_demo']) {
    $testKey      = TickerAiTextService::getApiKey();
    $testProvider = _tickerai_getDbConfig($db, 'ticker_ai_provider', 'openai');
    $testModel    = _tickerai_getDbConfig($db, 'ticker_ai_model', '');
    if (empty($testKey)) {
        $apiTestError = 'Kein API-Schlüssel gespeichert.';
    } else {
        $apiTestError = '<strong>Debug:</strong> Provider aus DB = <code>' . escapeOutput($testProvider) . '</code> | '
            . 'Modell = <code>' . escapeOutput($testModel ?: '(Standard)') . '</code><br>';
        $texts = TickerAiTextService::generateTexts('Tor', 1, $testKey, $testProvider, $testModel, true);
        $rawResp = TickerAiTextService::$_lastRawResponse;
        if (!empty($texts)) {
            $apiTestError  = '';
            $apiTestResult = $texts[0];
        } else {
            // Rohantwort auswerten
            $decoded = json_decode($rawResp, true);
            if (isset($decoded['error']['message'])) {
                $apiTestError .= '❌ API-Fehler: ' . $decoded['error']['message'];
                if (isset($decoded['error']['code'])) {
                    $apiTestError .= ' (Code: ' . $decoded['error']['code'] . ')';
                }
            } elseif ($rawResp === '') {
                $apiTestError .= '❌ Keine Antwort erhalten (cURL-Fehler oder Timeout).';
            } else {
                $apiTestError .= '❌ Antwort kam, aber konnte nicht geparst werden. Rohantwort: <pre style="font-size:11px;overflow:auto;max-height:120px;">'
                    . htmlspecialchars(substr($rawResp, 0, 800)) . '</pre>';
            }
        }
    }
}

// POST-Handler: Generierte Texte in DB speichern
if ($doSave && !$admin['r_demo'] && !empty($_POST['save_texts']) && is_array($_POST['save_texts'])) {
    $compType  = 'all';
    $compPhase = 'all';
    foreach ($_POST['save_texts'] as $aktion => $texts) {
        if (!is_array($texts)) {
            continue;
        }
        foreach ($texts as $text) {
            $text = trim((string) $text);
            if ($text === '') {
                continue;
            }
            $savedCount += TickerAiTextService::saveTextsToDb($db, $aktion, array($text), $compType, $compPhase);
        }
    }
}

// -------------------------------------------------------------------------
// Daten für Anzeige laden
// -------------------------------------------------------------------------
$allCodes   = _tickerai_getAllCodes();
$textCounts = _tickerai_getTextCounts($db);
$apiKey     = TickerAiTextService::getApiKey();
$provider   = _tickerai_getDbConfig($db, 'ticker_ai_provider', 'openai');
$modelCfg   = _tickerai_getDbConfig($db, 'ticker_ai_model',    '');

// Aktionsbeschreibungen
$descriptions = TickerAiTextService::getActionDescriptions();

// -------------------------------------------------------------------------
// Ausgabe
// -------------------------------------------------------------------------
?>
<style>
.tickerai-wrap { font-family: inherit; }
.tickerai-section { background:var(--ac-card); border:1px solid var(--ac-border); border-radius: 4px; padding: 16px 20px; margin-bottom: 20px; }
.tickerai-section h3 { margin: 0 0 12px; font-size: 15px; color:var(--ac-text); border-bottom:1px solid var(--ac-border); padding-bottom: 8px; }
.tickerai-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.tickerai-table th { background:var(--ac-card); text-align: left; padding: 7px 10px; border:1px solid var(--ac-border); font-weight: 600; }
.tickerai-table td { padding: 6px 10px; border:1px solid var(--ac-border); vertical-align: top; }
.tickerai-table tr:hover td { background:var(--ac-card); }
.badge-count { display:inline-block; background:var(--ac-raised); color:var(--ac-muted); border-radius:10px; padding:1px 7px; font-size:11px; min-width:22px; text-align:center; }
.badge-count.zero { background:var(--ac-raised); }
.badge-count.few  { background:var(--ac-raised); color:var(--ac-text); }
.desc-cell { color:var(--ac-text); font-size:12px; }
.placeholder-hint { font-family:monospace; background:var(--ac-card); padding:1px 4px; border-radius:3px; font-size:11px; }
.gen-preview-box { background:var(--ac-card); border:1px solid var(--ac-border); border-radius:3px; padding:8px 10px; margin:4px 0; font-size:13px; }
.gen-preview-box label { display:flex; gap:8px; align-items:flex-start; cursor:pointer; }
.gen-preview-box input[type=checkbox] { margin-top:3px; flex-shrink:0; }
.btn-primary { background:var(--ac-red); color:#fff; border:none; padding:8px 18px; border-radius:3px; cursor:pointer; font-size:13px; }
.btn-primary:hover { background:var(--ac-red); }
.btn-success { background:var(--ac-raised); color:var(--ac-muted); border:none; padding:8px 18px; border-radius:3px; cursor:pointer; font-size:13px; }
.btn-success:hover { background:var(--ac-card); }
.btn-secondary { background:var(--ac-card); color:var(--ac-muted); border:none; padding:6px 14px; border-radius:3px; cursor:pointer; font-size:12px; }
.alert-success { background:var(--ac-raised); border:1px solid var(--ac-border); color:var(--ac-text); padding:10px 14px; border-radius:3px; margin-bottom:14px; }
.alert-error   { background:var(--ac-raised); border:1px solid var(--ac-border); color:var(--ac-text); padding:10px 14px; border-radius:3px; margin-bottom:14px; }
.alert-info    { background:var(--ac-raised); border:1px solid var(--ac-border); color:var(--ac-text); padding:10px 14px; border-radius:3px; margin-bottom:14px; }
.sel-controls  { margin-bottom:8px; font-size:12px; }
.sel-controls a { color:var(--ac-link); cursor:pointer; text-decoration:underline; margin-right:10px; }
.count-summary { display:flex; gap:20px; margin-bottom:12px; font-size:13px; }
.count-summary span { padding:4px 10px; border-radius:3px; }
</style>

<div class="tickerai-wrap">
<h1>🤖 KI-Liveticker-Textgenerator</h1>
<p style="color:#666;font-size:13px;">Generiert automatisch deutsche Kommentartexte für alle Aktionstypen per KI-API (Option A+B).
Gespeicherte Texte werden im Spiel als Fallback genutzt und durch den Laufzeit-Generator (Option A) ergänzt.</p>

<?php if ($savedSettings): ?>
<div class="alert-success">✅ Einstellungen gespeichert.</div>
<?php endif; ?>
<?php if ($settingsError): ?>
<div class="alert-error">❌ <?php echo escapeOutput($settingsError); ?></div>
<?php endif; ?>
<?php if ($savedCount > 0): ?>
<div class="alert-success">✅ <?php echo (int)$savedCount; ?> neue Texte in die Datenbank gespeichert.</div>
<?php endif; ?>
<?php if ($generateError): ?>
<div class="alert-error">❌ <?php echo escapeOutput($generateError); ?></div>
<?php endif; ?>

<!-- ============================= EINSTELLUNGEN ============================= -->
<div class="tickerai-section">
    <h3>⚙️ API-Einstellungen</h3>
    <form method="post">
    <?=acActionField($acCsrf)?>
    <input type="hidden" name="do_save_settings" value="1" />
    <table style="font-size:13px;width:100%;max-width:700px;">
        <tr>
            <td style="width:180px;padding:6px 0;"><strong>API-Schlüssel</strong></td>
            <td>
                <input type="password" name="ticker_ai_api_key" value="<?php echo escapeOutput($apiKey); ?>"
                    style="width:100%;max-width:420px;padding:5px 8px;border:1px solid #ccc;border-radius:3px;font-family:monospace;" />
                <div style="font-size:11px;color:#888;margin-top:3px;">
                    <strong>Groq (kostenlos, empfohlen für EU):</strong> <a href="https://console.groq.com/keys" target="_blank">console.groq.com/keys</a> → „Create API Key"<br>
                    Gemini (kostenlos, nicht EU): <a href="https://aistudio.google.com/apikey" target="_blank">aistudio.google.com/apikey</a><br>
                    OpenAI: <a href="https://platform.openai.com/api-keys" target="_blank">platform.openai.com/api-keys</a> (Guthaben nötig)
                </div>
            </td>
        </tr>
        <tr>
            <td style="padding:6px 0;"><strong>Anbieter</strong></td>
            <td>
                <select name="ticker_ai_provider" style="padding:5px 8px;border:1px solid #ccc;border-radius:3px;">
                    <option value="openai"    <?php echo ($provider === 'openai'    ? 'selected' : ''); ?>>OpenAI (gpt-4o-mini)</option>
                    <option value="groq"      <?php echo ($provider === 'groq'      ? 'selected' : ''); ?>>Groq / Llama ✅ kostenlos (EU)</option>
                    <option value="gemini"    <?php echo ($provider === 'gemini'    ? 'selected' : ''); ?>>Google Gemini (nicht EU)</option>
                    <option value="anthropic" <?php echo ($provider === 'anthropic' ? 'selected' : ''); ?>>Anthropic (Claude)</option>
                </select>
            </td>
        </tr>
        <tr>
            <td style="padding:6px 0;"><strong>Modell</strong></td>
            <td>
                <input type="text" name="ticker_ai_model" value="<?php echo escapeOutput($modelCfg); ?>"
                    placeholder="leer = llama-3.3-70b (Groq) / gpt-4o-mini (OpenAI) / gemini-2.0-flash-lite (Gemini) / claude-3-haiku (Anthropic)"
                    style="width:100%;max-width:420px;padding:5px 8px;border:1px solid #ccc;border-radius:3px;" />
                <div style="font-size:11px;color:#888;margin-top:3px;">
                    OpenAI: <code>gpt-4o-mini</code>, <code>gpt-4o</code> |
                    Groq: <code>llama-3.3-70b-versatile</code> (kostenlos, Standard), <code>llama-3.1-8b-instant</code> |<br>
                    Gemini: <code>gemini-2.0-flash-lite</code> |
                    Anthropic: <code>claude-3-haiku-20240307</code>
                </div>
            </td>
        </tr>
        <tr>
            <td></td>
            <td style="padding-top:8px;">
                <button type="submit" class="btn-primary">💾 Einstellungen speichern</button>
                <?php if (empty($apiKey)): ?>
                <span style="color:#dc3545;font-size:12px;margin-left:10px;">⚠️ Kein API-Schlüssel gesetzt — Generation nicht möglich.</span>
                <?php else: ?>
                <span style="color:#28a745;font-size:12px;margin-left:10px;">✅ API-Schlüssel gesetzt.</span>
                <?php endif; ?>
            </td>
        </tr>
    </table>
    </form>

    <!-- API-Test -->
    <?php if (!empty($apiKey)): ?>
    <form method="post" style="margin-top:14px;padding-top:12px;border-top:1px solid #eee;">
    <?=acActionField($acCsrf)?>
    <input type="hidden" name="do_api_test" value="1" />
    <button type="submit" class="btn-secondary" style="font-size:13px;">🔌 API-Verbindung testen (1 Testtext generieren)</button>
    </form>
    <?php if ($apiTestResult !== ''): ?>
    <div class="alert-success" style="margin-top:10px;">✅ API funktioniert! Beispieltext: <em><?php echo escapeOutput($apiTestResult); ?></em></div>
    <?php endif; ?>
    <?php if ($apiTestError !== ''): ?>
    <div class="alert-error" style="margin-top:10px;"><?php echo $apiTestError; ?></div>
    <?php endif; ?>
    <?php endif; ?>
</div>

<!-- ============================= STANDARD-TICKER-HINWEIS ============================= -->
<div class="tickerai-section">
    <h3>Standard-Liveticker: KI nur zur redaktionellen Vorbereitung</h3>
    <div class="alert-info">
        <strong>Keine KI während einer laufenden Simulation.</strong><br>
        Diese Seite kann Textvarianten auf ausdrücklichen Admin-Befehl vorbereiten. Erst gespeicherte
        <code>spiel_text</code>-Einträge werden vom produktiven Standard-Liveticker verwendet.
        Fehlt eine Kategorie, greift der Ticker auf eine vorhandene Standardkategorie zurück; er ruft
        weder automatisch eine externe API auf noch erfindet er nachträglich einen Spielverlauf.
    </div>
    <p style="font-size:13px;">
        📊 <strong>Statusprüfung:</strong>
        TickerAiTextService <?php echo class_exists('TickerAiTextService') ? '<span style="color:green">✅ geladen</span>' : '<span style="color:red">❌ nicht geladen</span>'; ?> |
        API-Schlüssel: <?php echo !empty($apiKey) ? '<span style="color:green">✅ gesetzt</span>' : '<span style="color:red">❌ fehlt</span>'; ?> |
        cURL: <?php echo function_exists('curl_init') ? '<span style="color:green">✅ verfügbar</span>' : '<span style="color:red">❌ fehlt</span>'; ?>
    </p>
</div>

<!-- ============================= ÜBERSICHT AKTIONSTYPEN ============================= -->
<div class="tickerai-section">
    <h3>📊 Aktionstypen-Übersicht</h3>
    <?php
    $totalCodes  = count($allCodes);
    $codesWithTexts  = 0;
    $codesEmpty      = 0;
    $codesToFew      = 0;
    foreach ($allCodes as $c) {
        $n = isset($textCounts[$c]) ? $textCounts[$c] : 0;
        if ($n === 0)     $codesEmpty++;
        elseif ($n < 5)   $codesToFew++;
        else              $codesWithTexts++;
    }
    ?>
    <div class="count-summary">
        <span style="background:#d4edda;color:#155724;">✅ Ausreichend (≥5): <?php echo $codesWithTexts; ?></span>
        <span style="background:#fff3cd;color:#856404;">⚠️ Wenig (1-4): <?php echo $codesToFew; ?></span>
        <span style="background:#f8d7da;color:#721c24;">❌ Keine Texte: <?php echo $codesEmpty; ?></span>
        <span style="background:#e2e3e5;color:#383d41;">Gesamt: <?php echo $totalCodes; ?> Typen</span>
    </div>

    <table class="tickerai-table">
        <tr>
            <th style="width:30px;"><input type="checkbox" id="select-all-overview" /></th>
            <th>Aktionstyp</th>
            <th style="width:90px;text-align:center;">Texte in DB</th>
            <th>Beschreibung</th>
        </tr>
        <?php foreach ($allCodes as $code):
            $n    = isset($textCounts[$code]) ? $textCounts[$code] : 0;
            $desc = isset($descriptions[$code]) ? $descriptions[$code] : '';
            $cls  = $n === 0 ? 'zero' : ($n < 5 ? 'few' : '');
        ?>
        <tr>
            <td><input type="checkbox" class="row-check" value="<?php echo escapeOutput($code); ?>" /></td>
            <td><code style="font-size:12px;"><?php echo escapeOutput($code); ?></code></td>
            <td style="text-align:center;"><span class="badge-count <?php echo $cls; ?>"><?php echo $n; ?></span></td>
            <td class="desc-cell"><?php echo escapeOutput($desc); ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
</div>

<!-- ============================= GENERATOR (Option B) ============================= -->
<div class="tickerai-section">
    <h3>🚀 Option B — Batch-Generierung</h3>
    <p style="font-size:13px;color:#555;">
        Wähle Aktionstypen aus der Tabelle oben (Checkboxen) oder direkt unten.
        Die KI generiert die gewünschte Anzahl Varianten pro Typ und speichert sie
        <strong>direkt in die Datenbank</strong> — ohne Timeout-Risiko.
    </p>

    <?php if (empty($apiKey)): ?>
    <div class="alert-error">⚠️ Bitte zuerst den API-Schlüssel in den Einstellungen oben hinterlegen.</div>
    <?php else: ?>

    <div style="display:flex;gap:16px;align-items:flex-end;flex-wrap:wrap;margin-bottom:16px;">
        <div>
            <label style="font-size:13px;font-weight:600;display:block;margin-bottom:4px;">Texte pro Aktionstyp</label>
            <input type="number" id="ajax-count" value="10" min="3" max="30"
                   style="width:80px;padding:5px 8px;border:1px solid #ccc;border-radius:3px;" />
        </div>
        <div>
            <button type="button" class="btn-secondary" onclick="selectAllEmpty()">❌ Alle ohne Texte wählen</button>
            <button type="button" class="btn-secondary" style="margin-left:6px;" onclick="selectFew()">⚠️ Alle mit wenig Texten</button>
            <button type="button" class="btn-secondary" style="margin-left:6px;" onclick="selectNone()">Auswahl aufheben</button>
        </div>
        <div>
            <button type="button" id="ajax-start-btn" class="btn-primary" onclick="startAjaxBatch()">
                🤖 Texte generieren &amp; speichern
            </button>
            <button type="button" id="ajax-stop-btn" class="btn-secondary" onclick="stopAjaxBatch()"
                    style="display:none;margin-left:6px;">⏹ Stopp</button>
        </div>
    </div>

    <!-- Fortschrittsbalken -->
    <div id="ajax-progress-wrap" style="display:none;margin-bottom:16px;">
        <div style="display:flex;justify-content:space-between;font-size:12px;margin-bottom:4px;">
            <span id="ajax-progress-label">Vorbereitung…</span>
            <span id="ajax-progress-pct">0 %</span>
        </div>
        <div style="background:#e9ecef;border-radius:4px;height:14px;overflow:hidden;">
            <div id="ajax-progress-bar"
                 style="height:100%;width:0%;background:#28a745;transition:width .3s;border-radius:4px;"></div>
        </div>
        <div id="ajax-log"
             style="margin-top:10px;max-height:180px;overflow-y:auto;font-size:12px;
                    border:1px solid #dee2e6;border-radius:3px;padding:8px;background:#f8f9fa;"></div>
    </div>

    <!-- Checkboxen für Generator -->
    <div class="sel-controls">
        <strong>Ausgewählte Aktionstypen:</strong>
        <span id="sel-count">0</span> ausgewählt
    </div>
    <div style="display:flex;flex-wrap:wrap;gap:6px;margin-bottom:16px;max-height:200px;overflow-y:auto;
                border:1px solid #eee;padding:10px;border-radius:3px;">
        <?php foreach ($allCodes as $code):
            $n = isset($textCounts[$code]) ? $textCounts[$code] : 0;
            $cls = $n === 0 ? 'zero' : ($n < 5 ? 'few' : '');
        ?>
        <label id="lbl-<?php echo escapeOutput($code); ?>"
               style="font-size:12px;display:flex;align-items:center;gap:4px;padding:2px 6px;
                      background:#f8f8f8;border-radius:3px;border:1px solid #ddd;cursor:pointer;"
               title="<?php echo escapeOutput(isset($descriptions[$code]) ? $descriptions[$code] : ''); ?>">
            <input type="checkbox" class="gen-check"
                   data-count="<?php echo $n; ?>"
                   data-code="<?php echo escapeOutput($code); ?>" />
            <span class="badge-count <?php echo $cls; ?>"
                  id="badge-<?php echo escapeOutput($code); ?>"
                  style="font-size:10px;"><?php echo $n; ?></span>
            <code style="font-size:11px;"><?php echo escapeOutput($code); ?></code>
        </label>
        <?php endforeach; ?>
    </div>

    <?php endif; /* apiKey */ ?>
</div>

<script>
(function(){
    var _stop = false;
    var csrf = <?=json_encode($acCsrf,JSON_HEX_TAG)?>;

    window.stopAjaxBatch = function() { _stop = true; };

    window.startAjaxBatch = function() {
        var boxes = document.querySelectorAll('.gen-check:checked');
        var codes = [];
        boxes.forEach(function(b){ codes.push(b.dataset.code); });
        if (!codes.length) { alert('Bitte mindestens einen Aktionstyp auswählen.'); return; }

        var count  = parseInt(document.getElementById('ajax-count').value, 10) || 10;
        var total  = codes.length;
        var done   = 0;
        var errors = 0;
        _stop      = false;

        document.getElementById('ajax-progress-wrap').style.display = 'block';
        document.getElementById('ajax-start-btn').disabled = true;
        document.getElementById('ajax-stop-btn').style.display = '';
        document.getElementById('ajax-log').innerHTML = '';

        function setProgress(n, lbl) {
            var pct = Math.round(n / total * 100);
            document.getElementById('ajax-progress-bar').style.width = pct + '%';
            document.getElementById('ajax-progress-pct').textContent = pct + ' %';
            document.getElementById('ajax-progress-label').textContent = lbl;
        }

        function log(msg, color) {
            var el = document.getElementById('ajax-log');
            var line = document.createElement('div');
            line.style.color = color || '#333';
            line.textContent = msg;
            el.appendChild(line);
            el.scrollTop = el.scrollHeight;
        }

        function finish() {
            document.getElementById('ajax-start-btn').disabled = false;
            document.getElementById('ajax-stop-btn').style.display = 'none';
            setProgress(total, '✅ Fertig: ' + done + ' Typen (' + errors + ' Fehler)');
            log('✅ Abgeschlossen — ' + done + ' von ' + total + ' Aktionstypen verarbeitet, ' + errors + ' Fehler.', '#155724');
        }

        function processNext(i) {
            if (_stop || i >= codes.length) { finish(); return; }
            var code = codes[i];
            setProgress(i, '⏳ ' + code + ' … (' + (i+1) + '/' + total + ')');

            var form = new FormData();
            form.append('ajax_generate_one', '1');
            form.append('admincenter_csrf', csrf);
            form.append('ajax_code',  code);
            form.append('ajax_count', count);

            fetch('ticker-ai-ajax.php', { method: 'POST', body: form })
                .then(function(r){ return r.json(); })
                .then(function(data) {
                    if (data.ok) {
                        done++;
                        // Update badge in the checkbox list
                        var badge = document.getElementById('badge-' + code);
                        if (badge) {
                            badge.textContent = data.total;
                            badge.className = 'badge-count' + (data.total >= 5 ? '' : (data.total === 0 ? ' zero' : ' few'));
                        }
                        var lbl = document.getElementById('lbl-' + code);
                        if (lbl && data.total >= 5) lbl.style.background = '#d4edda';
                        log('✅ ' + code + ' — ' + data.saved + ' Texte gespeichert (gesamt: ' + data.total + ')', '#155724');
                    } else {
                        errors++;
                        log('❌ ' + code + ' — ' + (data.error || 'Unbekannter Fehler'), '#721c24');
                    }
                    processNext(i + 1);
                })
                .catch(function(err) {
                    errors++;
                    log('❌ ' + code + ' — Netzwerkfehler: ' + err, '#721c24');
                    processNext(i + 1);
                });
        }

        processNext(0);
    };
})();
</script>

<!-- ============================= PLATZHALTER-REFERENZ ============================= -->
<div class="tickerai-section">
    <h3>📋 Platzhalter-Referenz</h3>
    <table style="font-size:13px;border-collapse:collapse;">
        <?php foreach (array(
            '{sp1} bis {sp4}' => 'Die genaue Rolle hängt vom Aktionstyp ab. Die Tabelle darunter ist verbindlich.',
            '{passer} / {receiver}' => 'Tatsächlicher Passgeber / tatsächlich beabsichtigter Empfänger',
            '{interceptor}' => 'Gegenspieler, der den Pass wirklich abgefangen hat',
            '{originator} / {creator}' => 'Auslöser des Angriffs / direkter Chancenvorbereiter',
            '{shooter} / {goalkeeper}' => 'Schütze / beteiligter Torwart',
            '{ma1}' => 'Team des handelnden Spielers / Heimteam',
            '{ma2}' => 'Gegnerisches Team / Gastteam',
        ) as $ph => $desc): ?>
        <tr>
            <td style="padding:5px 14px 5px 0;"><span class="placeholder-hint"><?php echo $ph; ?></span></td>
            <td style="padding:5px 0;color:#555;"><?php echo $desc; ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
    <p style="font-size:12px;color:#777;margin-top:10px;">
        Die Namen stammen aus der berechneten Ereigniskette des Standard-Livetickers.
        Texte dürfen deshalb nur die Rollen der jeweiligen Kategorie behaupten.
    </p>
    <?php
    if (!class_exists('StandardMatchEventService', false)) {
        require_once BASE_FOLDER . '/classes/services/StandardMatchEventService.class.php';
    }
    ?>
    <table style="font-size:12px;border-collapse:collapse;width:100%;margin-top:14px;">
        <thead><tr><th style="text-align:left">Kategorie</th><th>sp1</th><th>sp2</th><th>sp3</th><th>sp4</th></tr></thead>
        <tbody>
        <?php foreach (StandardMatchEventService::roleHelp() as $category => $roles): ?>
            <tr>
                <td style="padding:5px"><code><?php echo escapeOutput($category); ?></code></td>
                <?php foreach (array('sp1','sp2','sp3','sp4') as $slot): ?>
                    <td style="padding:5px"><?php echo escapeOutput(isset($roles[$slot]) ? $roles[$slot] : '–'); ?></td>
                <?php endforeach; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

</div><!-- /tickerai-wrap -->

<script>
// Checkbox-Zähler
function updateSelCount() {
    var n = document.querySelectorAll('.gen-check:checked').length;
    var el = document.getElementById('sel-count');
    if (el) el.textContent = n;
}
document.querySelectorAll('.gen-check').forEach(function(cb) {
    cb.addEventListener('change', updateSelCount);
});
updateSelCount();

// Sync Übersichtstabelle → Generator-Checkboxen
document.querySelectorAll('.row-check').forEach(function(cb) {
    cb.addEventListener('change', function() {
        var val = this.value;
        var genCb = document.querySelector('.gen-check[value="' + val.replace(/"/g,'') + '"]');
        if (genCb) {
            genCb.checked = this.checked;
            genCb.dispatchEvent(new Event('change'));
        }
    });
});

// Übersichts-Alle-Wählen
document.getElementById('select-all-overview').addEventListener('change', function() {
    var checked = this.checked;
    document.querySelectorAll('.row-check').forEach(function(cb) {
        cb.checked = checked;
        var val = cb.value;
        var genCb = document.querySelector('.gen-check[value="' + val.replace(/"/g,'') + '"]');
        if (genCb) { genCb.checked = checked; }
    });
    updateSelCount();
});

function selectAllEmpty() {
    document.querySelectorAll('.gen-check').forEach(function(cb) {
        cb.checked = parseInt(cb.dataset.count || 0) === 0;
    });
    updateSelCount();
}
function selectFew() {
    document.querySelectorAll('.gen-check').forEach(function(cb) {
        var n = parseInt(cb.dataset.count || 0);
        cb.checked = n < 5;
    });
    updateSelCount();
}
function selectNone() {
    document.querySelectorAll('.gen-check').forEach(function(cb) { cb.checked = false; });
    updateSelCount();
}
function toggleGroup(masterCb, cls) {
    document.querySelectorAll('.' + cls).forEach(function(cb) {
        cb.checked = masterCb.checked;
    });
}
</script>
