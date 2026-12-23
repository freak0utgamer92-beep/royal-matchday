<?php
/**
 * TickerAiTextService — KI-gestützte Liveticker-Textgenerierung (Option A + B).
 *
 * Option A: Laufzeit-Fallback — wenn kein passender Eintrag in spiel_text gefunden wird,
 *           wird per OpenAI-API ein individueller Text erzeugt und gecacht.
 * Option B: Batch-Vorgenerierung — Administratoren können im Admin-Panel für jeden
 *           Aktionstyp N Varianten generieren und direkt in spiel_text einspeichern.
 *
 * Platzhalter im Spielsystem:
 *   {sp1} = handelnder Spieler (Torschütze, Kartenempfänger, Auswechselspieler, ...)
 *   {sp2} = zweiter Spieler  (Vorlagengeber, Gegenspieler, Torwart, eingewechselter Spieler)
 *   {sp3} = dritter Spieler  (Nachschuss-Schütze, weiterer Beteiligter)
 *   {sp4} = vierter Spieler
 *   {ma1} = Team des handelnden Spielers
 *   {ma2} = gegnerisches Team
 *
 * Konfiguration: Admin-Einstellung "ticker_ai_api_key" (OpenAI-API-Schlüssel).
 * Optional: "ticker_ai_model" (Standard: gpt-4o-mini) und "ticker_ai_provider" (openai/anthropic).
 */
class TickerAiTextService {

    const PROVIDER_OPENAI    = 'openai';
    const PROVIDER_ANTHROPIC = 'anthropic';
    const PROVIDER_GEMINI    = 'gemini';
    const PROVIDER_GROQ      = 'groq';

    const OPENAI_URL    = 'https://api.openai.com/v1/chat/completions';
    const ANTHROPIC_URL = 'https://api.anthropic.com/v1/messages';
    const GEMINI_URL    = 'https://generativelanguage.googleapis.com/v1beta/models/';
    const GROQ_URL      = 'https://api.groq.com/openai/v1/chat/completions';

    const DEFAULT_MODEL_OPENAI    = 'gpt-4o-mini';
    const DEFAULT_MODEL_ANTHROPIC = 'claude-3-haiku-20240307';
    const DEFAULT_MODEL_GEMINI    = 'gemini-2.0-flash-lite';
    const DEFAULT_MODEL_GROQ      = 'llama-3.3-70b-versatile';

    const RUNTIME_CACHE_SIZE = 500;

    private static $_runtimeCache = array();
    public  static $_lastRawResponse = '';

    // -------------------------------------------------------------------------
    // Öffentliche API
    // -------------------------------------------------------------------------

    /**
     * Option A — Laufzeit-Generierung eines einzelnen Tickertextes.
     * Wird als Fallback aufgerufen, wenn kein spiel_text-Eintrag gefunden wurde.
     *
     * @param string $aktion    Aktionscode, z. B. "Zweikampf_gewonnen"
     * @param array  $namen     Spielernamen/Teams: [sp1, sp2, sp3, sp4, ma1, ma2]
     * @param DbConnection|null $db  Optionale DB für Caching
     * @return string  Fertiger Text mit eingesetzten Namen (oder Leer-String bei Fehler)
     */
    public static function generateRuntimeText($aktion, array $namen, $db = null) {
        $apiKey = self::getApiKey();
        if (empty($apiKey)) {
            return '';
        }

        $cacheKey = $aktion . '|' . implode('|', array_slice($namen, 0, 2));
        if (isset(self::$_runtimeCache[$cacheKey])) {
            $template = self::$_runtimeCache[$cacheKey];
            return self::_fillPlaceholders($template, $namen);
        }

        $texts = self::generateTexts($aktion, 1, $apiKey, self::_getProvider(), self::_getModel(), true);
        if (empty($texts)) {
            return '';
        }

        $template = $texts[0];

        // Einfaches LRU-artiges Limit
        if (count(self::$_runtimeCache) >= self::RUNTIME_CACHE_SIZE) {
            reset(self::$_runtimeCache);
            $first = key(self::$_runtimeCache);
            unset(self::$_runtimeCache[$first]);
        }
        self::$_runtimeCache[$cacheKey] = $template;

        return self::_fillPlaceholders($template, $namen);
    }

    /**
     * Option B — Batch-Generierung von N Textvarianten für einen Aktionstyp.
     * Gibt rohe Template-Strings zurück (Platzhalter noch drin).
     *
     * @param string $aktion      Aktionscode
     * @param int    $count       Anzahl zu generierender Varianten
     * @param string $apiKey      OpenAI- oder Anthropic-API-Schlüssel
     * @param string $provider    self::PROVIDER_OPENAI oder self::PROVIDER_ANTHROPIC
     * @param string $model       Modell-ID
     * @param bool   $short       Nur kurze Texte (Laufzeit-Modus)
     * @return string[]  Array mit Textvarianten
     */
    public static function generateTexts($aktion, $count, $apiKey, $provider = self::PROVIDER_OPENAI, $model = '', $short = false) {
        if (empty($apiKey) || empty($aktion)) {
            return array();
        }

        $count   = max(1, min(50, (int) $count));
        if (!$model) {
            if ($provider === self::PROVIDER_ANTHROPIC) $model = self::DEFAULT_MODEL_ANTHROPIC;
            elseif ($provider === self::PROVIDER_GEMINI) $model = self::DEFAULT_MODEL_GEMINI;
            elseif ($provider === self::PROVIDER_GROQ)    $model = self::DEFAULT_MODEL_GROQ;
            else                                          $model = self::DEFAULT_MODEL_OPENAI;
        }
        $prompt  = self::_buildPrompt($aktion, $count, $short);

        if ($provider === self::PROVIDER_ANTHROPIC) {
            $raw = self::_callAnthropic($apiKey, $model, $prompt);
        } elseif ($provider === self::PROVIDER_GEMINI) {
            $raw = self::_callGemini($apiKey, $model, $prompt);
        } elseif ($provider === self::PROVIDER_GROQ) {
            $raw = self::_callGroq($apiKey, $model, $prompt);
        } else {
            $raw = self::_callOpenAi($apiKey, $model, $prompt);
        }

        if (empty($raw)) {
            return array();
        }

        return self::_parseResponse($raw, $count);
    }

    /**
     * Speichert generierte Texte direkt in spiel_text (doppelte werden übersprungen).
     *
     * @param DbConnection $db
     * @param string       $aktion
     * @param string[]     $texts
     * @param string       $competitionType
     * @param string       $competitionPhase
     * @return int  Anzahl neu eingefügter Zeilen
     */
    public static function saveTextsToDb(DbConnection $db, $aktion, array $texts, $competitionType = 'all', $competitionPhase = 'all') {
        $inserted = 0;
        foreach ($texts as $text) {
            $text = trim((string) $text);
            if ($text === '') {
                continue;
            }
            $existing = $db->querySelect('id', 'spiel_text', "aktion = '%s' AND nachricht = '%s'", array($aktion, $text), 1);
            $hit      = $existing->fetch_array();
            $existing->free();
            if (!empty($hit['id'])) {
                continue;
            }
            $db->queryInsert(array(
                'aktion'            => substr($aktion, 0, 191),
                'nachricht'         => $text,
                'competition_type'  => $competitionType,
                'competition_phase' => $competitionPhase,
            ), 'spiel_text');
            $inserted++;
        }
        return $inserted;
    }

    /**
     * Gibt den konfigurierten API-Schlüssel zurück.
     */
    public static function getApiKey() {
        // Zuerst eigene Tabelle _ticker_ai_config prüfen
        $key = trim((string) self::_getDbConfig('ticker_ai_api_key', ''));
        if ($key !== '') {
            return $key;
        }
        // Fallback: Umgebungsvariable
        if (isset($_ENV['OPENAI_API_KEY']) && $_ENV['OPENAI_API_KEY'] !== '') {
            return trim($_ENV['OPENAI_API_KEY']);
        }
        if (function_exists('getenv') && getenv('OPENAI_API_KEY')) {
            return trim(getenv('OPENAI_API_KEY'));
        }
        return '';
    }

    /**
     * Liest einen Konfigurationswert aus der Tabelle _ticker_ai_config.
     * Nutzt DbConnection::getInstance() (Singleton des Systems).
     */
    private static function _getDbConfig($name, $default = '') {
        try {
            if (!class_exists('DbConnection')) {
                return $default;
            }
            $db = DbConnection::getInstance();
            if (!$db || !$db->connection) {
                return $default;
            }
            $stmt = $db->connection->prepare(
                "SELECT `wert` FROM `_ticker_ai_config` WHERE `name` = ? LIMIT 1"
            );
            if (!$stmt) {
                return $default;
            }
            $stmt->bind_param('s', $name);
            $stmt->execute();
            $stmt->bind_result($wert);
            $found = $stmt->fetch();
            $stmt->close();
            if ($found && $wert !== null) {
                return (string) $wert;
            }
        } catch (Exception $e) {
            // Tabelle noch nicht angelegt oder DB-Fehler — Standardwert zurückgeben
        }
        return $default;
    }

    /**
     * Alle bekannten Aktionscodes mit deutschen Beschreibungen.
     * Wird für Admin-Übersicht und KI-Prompt genutzt.
     *
     * @return array<string,string>  aktion => Beschreibung
     */
    public static function getActionDescriptions() {
        return array(
            // --- TORE ---
            'Tor'                                   => 'Ein Tor wurde erzielt. {sp1} trifft, evtl. {sp2} als Vorbereiter. {ma1} hat getroffen.',
            'Tor_mit_vorlage'                       => 'Tor mit Vorlage: {sp2} bereitet vor, {sp1} schließt ab.',
            'Tor_mit_vorlage_Kopfball'              => 'Kopfballtor: {sp2} schlägt die Flanke, {sp1} köpft ein.',
            'Tor_mit_vorlage_Flanke'                => 'Flanke von {sp2}, Tor durch {sp1}.',
            'Tor_mit_vorlage_Konter'                => 'Kontertor: schnelles Umschalten, {sp2} bedient {sp1}, Tor.',
            'Tor_mit_vorlage_Ecke'                  => 'Ecktorsituation: {sp2} tritt die Ecke, {sp1} trifft.',
            'Tor_mit_vorlage_Freistoss'             => 'Freistoßvorlage: {sp2} schlägt den Standard, {sp1} vollendet.',
            'Tor_mit_vorlage_Koerperteil'           => 'Tor mit Körperteil (Brust, Schulter, Knie): {sp1} lenkt den Ball von {sp2} ins Netz.',
            'Tor_mit_vorlage_Torlinientechnik'      => 'Tor knapp über der Linie, Torlinientechnik bestätigt: Vorlage {sp2}, Abschluss {sp1}.',
            'Tor_Distanz_unhaltbar'                 => 'Distanzschuss von {sp1} — unhaltbar für den Torwart, Tor.',
            'Tor_Distanz_halbar'                    => 'Distanzschuss von {sp1} — Torwart hat keine Chance trotz Versuch.',
            'Tor_Konter'                            => 'Kontertor von {sp1} nach schnellem Umschalten, ohne Vorlagengeber.',
            'Tor_Fehlpass_Abwehr'                   => 'Tor durch {sp1} nach einem katastrophalen Abwehrfehler.',
            'Tor_Torlinientechnik'                  => 'Tor durch {sp1} — Torlinientechnik bestätigt den Einschlag.',
            'Tor_Kopfball_Eckball'                  => 'Kopfballtor nach Eckball: {sp1} trifft nach Standardsituation.',
            'Tor_nach_VAR'                          => 'Tor durch {sp1} nach VAR-Überprüfung als gültig anerkannt.',
            'Gegentor bei Torwartstandard vorne'    => 'Gegentor ins leere Tor, weil der Torwart bei einem Standard mit aufgerückt war.',
            'Spätes Entscheidungstor'               => 'Spätes, spielentscheidendes Tor in der Schlussphase.',
            'Schlusspfiff nach Entscheidungstor'    => 'Schlusspfiff nach dem Entscheidungstor — Dramatik pur.',
            // --- TORSCHÜSSE (kein Tor) ---
            'Torschuss_auf_Tor'                     => '{sp1} schießt aufs Tor, {sp2} (Torwart) hält — kein Tor.',
            'Torschuss_kein_Tor_Block'              => 'Schuss von {sp1} geblockt, kein Tor.',
            'Torschuss_kein_Tor_Aluminium'          => 'Schuss von {sp1} ans Aluminium (Pfosten oder Latte).',
            'Torschuss_kein_Tor_TW_haelt'           => 'Torwart {sp2} hält den Schuss von {sp1} — Parade.',
            'Torschuss_kein_Tor_Torlinientechnik'   => 'Schuss von {sp1} — Torlinientechnik zeigt: Ball war nicht vollständig drin.',
            'Torschuss_auf_Tor_VAR_kein_Tor'        => '{sp1} trifft scheinbar — VAR erkennt Regelverstoß, Treffer aberkannt.',
            'Torschuss_daneben_Abpraller'           => 'Schuss von {sp1} als Abpraller, geht daneben.',
            'Torschuss_daneben_nach_TW_Abwehr_Fehler' => 'Fehler des Torwarts ermöglicht Schuss von {sp1}, geht aber dennoch daneben.',
            'Torschuss_daneben'                     => 'Schuss von {sp1} geht daneben oder über das Tor.',
            'Torschuss_daneben_neben_Tor'           => 'Schuss von {sp1} geht knapp am Pfosten vorbei.',
            'Torschuss_daneben_NoLook'              => 'No-Look-Schuss von {sp1} — leider daneben.',
            'Torschuss_daneben_Aussenriss'          => 'Schuss von {sp1} mit Außenrist, geht daneben.',
            'Torschuss_daneben_Trick'               => 'Trickreicher Abschluss von {sp1} — aber am Tor vorbei.',
            'Torschuss_daneben_nach_Trick'          => 'Nach einem Trick zieht {sp1} ab — Schuss geht daneben.',
            'Torschuss_daneben_Aluminium'           => 'Schuss von {sp1} trifft Pfosten oder Latte — kein Tor.',
            'Torschuss_daneben_nach_Abpraller'      => '{sp1} schießt nach einem Abpraller, trifft das Tor nicht.',
            'Torschuss_daneben_nach_Fehler_TW_Abwehr' => 'Abwehrfehler — {sp1} kommt zum Schuss, trifft aber nicht.',
            'Torschuss_daneben_Elfmeter_Anlauf'     => 'Schuss von {sp1} mit speziellem Anlauf, geht daneben.',
            'Torschuss_geblockt_Konter'             => 'Schuss von {sp1} geblockt — sofortiger Konter des Gegners.',
            'Duell_vor_Abschluss_gewonnen'          => '{sp1} setzt sich im Duell gegen {sp2} durch und kommt zum Abschluss.',
            'Duell_vor_Abschluss_verloren'          => '{sp1} verliert das Duell gegen {sp2} — Chance weg.',
            // --- PÄSSE / BALLVERLUST ---
            'Pass_daneben'                          => '{sp1} spielt einen Fehlpass — Ballverlust.',
            'Pass_daneben_Dribbling'                => '{sp1} versucht ein Dribbling, verliert aber den Ball.',
            'Pass_daneben_Langball'                 => 'Langer Ball von {sp1} kommt nicht an — Ballverlust.',
            'Pass_daneben_Kombination'              => 'Kombinationsspiel geht schief — {sp1} spielt ungenau.',
            'Pass_daneben_Trick'                    => 'Trickreich aber erfolglos — {sp1} verliert den Ball.',
            'Seitenwechsel'                         => '{sp1} verlagert das Spiel auf die andere Seite.',
            // --- ZWEIKÄMPFE ---
            'Zweikampf_gewonnen'                    => '{sp1} gewinnt den Zweikampf und behauptet den Ball.',
            'Zweikampf_verloren'                    => '{sp1} verliert den Zweikampf — Ballverlust.',
            // --- FREISTÖSSE ---
            'Freistoss_treffer'                     => '{sp1} trifft mit einem Freistoß direkt, {sp2} ist der Torwart.',
            'Freistoss_Tor_per_Direkt'              => 'Direkt verwandelter Freistoß von {sp1}.',
            'Freistoss_Tor_nach_Vorteil'            => 'Tor nach Freistoß, nachdem zuvor Vorteil gegeben wurde. {sp1} trifft.',
            'Freistoss_Tor_Mauer_um'                => 'Freistoß von {sp1} — Ball geht um die Mauer herum ins Tor.',
            'Freistoss_daneben'                     => 'Freistoß von {sp1} geht am Tor vorbei.',
            'Freistoss_daneben_Mauer'               => 'Freistoß von {sp1} — Mauer lenkt den Ball ab, kein Tor.',
            'Freistoss_daneben_TW_haelt'            => 'Freistoß von {sp1} — Torwart {sp2} hält.',
            'Freistoss_daneben_neben_Tor'           => 'Freistoß von {sp1} geht knapp neben das Tor.',
            'Freistoss_kein_Tor_nach_Vorteil'       => 'Freistoß nach Vorteil — {sp1} scheitert, kein Tor.',
            'Freistoss_daneben_ueber_Tor'           => 'Freistoß von {sp1} geht weit über das Tor.',
            'Freistoss_daneben_Aluminium'           => 'Freistoß von {sp1} trifft Pfosten oder Latte.',
            'Tor nach Vorlage Freistoß'             => 'Tor nach Freistoß-Vorlage: {sp2} schlägt Standard, {sp1} trifft.',
            'Kein_Tor_Freistoß_nach_Vorteil_abpfiff' => 'Freistoß nach Vorteil — kein Tor für {sp1}.',
            'Tor_Freistoß_nach_Vorteil_abpfiff'    => 'Tor für {sp1} nach Freistoß (Vorteil war zuvor gewährt).',
            // --- ELFMETER ---
            'Elfmeter_erfolg'                       => '{sp1} verwandelt den Elfmeter. Torwart: {sp2}.',
            'Elfmeter_erfolg_VAR'                   => 'Elfmeter nach VAR-Entscheid — {sp1} verwandelt.',
            'Elfmeter_erfolg_spezielles_Anlauf'     => '{sp1} mit besonderem Anlauf beim Elfmeter — trifft.',
            'Elfmeter_erfolg_nach_Vorteil'          => 'Elfmeter nach Vorteil — {sp1} verwandelt.',
            'Elfmeter_erfolg_VAR_Hand'              => 'Elfmeter wegen Handspiel (VAR) — {sp1} verwandelt.',
            'Elfmeter_verschossen'                  => '{sp1} verschießt den Elfmeter. Torwart: {sp2}.',
            'Elfmeter_VAR_kein_Tor'                 => 'Elfmeter aberkannt nach VAR — kein Tor.',
            'Elfmeter_daneben'                      => '{sp1} schießt den Elfmeter neben das Tor.',
            'Elfmeter_Aluminium'                    => '{sp1} trifft mit dem Elfmeter Pfosten oder Latte.',
            'Elfmeter_TW_haelt'                     => 'Torwart {sp2} hält den Elfmeter von {sp1}.',
            'Elfmeter_verschossen_Anlauf'           => '{sp1} mit speziellem Anlauf — Elfmeter verschossen.',
            'Elfmeter_kein_Tor_nach_Vorteil'        => 'Elfmeter nach Vorteil — {sp1} scheitert.',
            'Elfmeter_kein_Tor_VAR_Hand'            => 'Elfmeter wegen Handspiel (VAR) — {sp1} verschießt.',
            'Elfmeter_getroffen'                    => '{sp1} trifft beim Elfmeter. {sp2} ist der Torwart.',
            // --- ECKEN ---
            'Ecke'                                  => '{sp1} führt eine Ecke aus. {ma1} hat die Standardsituation.',
            'Ecke_kein_Tor'                         => '{sp1} schlägt die Ecke — kein Tor, {sp2} ist involviert.',
            // --- KARTEN ---
            'Karte_gelb'                            => '{sp1} sieht die gelbe Karte.',
            'Karte_gelb_Meckern'                    => '{sp1} erhält Gelb wegen Meckerns beim Schiedsrichter.',
            'Karte_gelb_Ballwegschieben'            => '{sp1} bekommt Gelb fürs Wegschießen des Balls.',
            'Karte_gelb_Taktikfoul'                 => '{sp1} begeht ein Taktikfoul — Gelbe Karte.',
            'Karte_gelb_Abstand'                    => '{sp1} hält den Abstand bei Freistoß nicht ein — Gelb.',
            'Karte_gelb_Rudelbildung'               => '{sp1} erhält Gelb wegen Beteiligung an Rudelbildung.',
            'Karte_gelb_rot'                        => '{sp1} sieht Gelb-Rot (zweite Gelbe Karte) — Platzverweis.',
            'Karte_gelb_rot_Meckern'                => '{sp1} fliegt wegen Meckerns mit Gelb-Rot vom Platz.',
            'Karte_gelb_rot_Rudelbildung'           => '{sp1} sieht Gelb-Rot nach Rudelbildung.',
            'Karte_rot'                             => '{sp1} sieht direkt Rot nach schwerem Vergehen.',
            'Karte_rot_Taetlichkeit'                => '{sp1} sieht Rot wegen Tätlichkeit.',
            'Karte_rot_schwere_Taetlichkeit'        => '{sp1} fliegt nach äußerst roher Tätlichkeit vom Platz.',
            'Karte_rot_Beleidigung'                 => '{sp1} wird wegen Beleidigung des Schiedsrichters ausgeschlossen.',
            'Karte_rot_VAR'                         => 'VAR überprüft Szene — Schiri zeigt {sp1} nachträglich Rot.',
            'Gelb_nach_Ballwegschießen'             => '{sp1} kickt den Ball frustriert weg — Gelbe Karte.',
            'Gelb_nach_Meckern'                     => '{sp1} diskutiert lautstark — Gelbe Karte wegen Meckerns.',
            'Gelb_Rot_nach_Meckern'                 => '{sp1} bekommt seine zweite Gelbe Karte wegen Meckerns — Gelb-Rot.',
            'Gelb_Rot_nach_Rudelbildung'            => '{sp1} sieht Gelb-Rot nach Rudelbildung auf dem Platz.',
            'Rote_Karte'                            => '{sp1} sieht die Rote Karte — Platzverweis.',
            'Rot_nach_Tätlichkeit_extrem'           => '{sp1} fliegt nach extremer Tätlichkeit (Treten, Schlagen, Spucken) sofort vom Platz.',
            // --- VERLETZUNGEN ---
            'Verletzung'                            => '{sp1} verletzt sich und braucht Behandlung.',
            'Verletzung_hart'                       => '{sp1} verletzt sich nach hartem Einsteigen schwer.',
            // --- AUSWECHSLUNG / TAKTIK ---
            'Auswechslung'                          => '{sp1} wird ausgewechselt, {sp2} kommt rein.',
            'Taktikaenderung'                       => 'Der Trainer von {ma1} reagiert mit einer Taktikänderung.',
            // --- WETTER ---
            'Wetter'                                => 'Wetterbericht während des Spiels (Regen, Wind, Sonne, Schnee, Temperatur).',
            // --- SONSTIGES ---
            'Torwart bei Standard vorne'            => 'Torwart {sp1} rückt bei einer Standardsituation weit mit nach vorne.',
            'Seitenwechsel'                         => '{sp1} verlagert das Spiel mit einem Seitenwechsel auf die andere Seite.',
        );
    }

    /**
     * Füllt Platzhalter in einem Template-Text mit echten Namen.
     *
     * @param string $template  Text mit {sp1} etc.
     * @param array  $namen     [ sp1, sp2, sp3, sp4, ma1, ma2 ] (fehlende = leer)
     * @return string
     */
    public static function fillPlaceholders($template, array $namen) {
        return self::_fillPlaceholders($template, $namen);
    }

    // -------------------------------------------------------------------------
    // API-Aufrufe
    // -------------------------------------------------------------------------

    private static function _callOpenAi($apiKey, $model, $prompt) {
        if (!function_exists('curl_init')) {
            return '';
        }
        $body = json_encode(array(
            'model'      => $model,
            'messages'   => array(
                array('role' => 'system',  'content' => self::_systemPrompt()),
                array('role' => 'user',    'content' => $prompt),
            ),
            'temperature' => 0.9,
            'max_tokens'  => 2000,
        ));
        $ch = curl_init(self::OPENAI_URL);
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_HTTPHEADER     => array(
                'Content-Type: application/json',
                'Authorization: Bearer ' . $apiKey,
            ),
        ));
        $resp = curl_exec($ch);
        curl_close($ch);
        if (!$resp) {
            return '';
        }
        self::$_lastRawResponse = (string) $resp;
        $data = json_decode($resp, true);
        if (isset($data['error']['message'])) {
            return '';  // OpenAI-Fehler — $_lastRawResponse enthält Details
        }
        return isset($data['choices'][0]['message']['content']) ? (string) $data['choices'][0]['message']['content'] : '';
    }

    private static function _callGroq($apiKey, $model, $prompt) {
        if (!function_exists('curl_init')) {
            return '';
        }
        $body = json_encode(array(
            'model'       => $model ?: self::DEFAULT_MODEL_GROQ,
            'messages'    => array(
                array('role' => 'system', 'content' => self::_systemPrompt()),
                array('role' => 'user',   'content' => $prompt),
            ),
            'temperature' => 0.9,
            'max_tokens'  => 2000,
        ));
        $ch = curl_init(self::GROQ_URL);
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_HTTPHEADER     => array(
                'Content-Type: application/json',
                'Authorization: Bearer ' . $apiKey,
            ),
        ));
        $resp = curl_exec($ch);
        curl_close($ch);
        if (!$resp) {
            return '';
        }
        self::$_lastRawResponse = (string) $resp;
        $data = json_decode($resp, true);
        if (isset($data['error']['message'])) {
            return '';
        }
        return isset($data['choices'][0]['message']['content'])
            ? (string) $data['choices'][0]['message']['content']
            : '';
    }

    private static function _callGemini($apiKey, $model, $prompt) {
        if (!function_exists('curl_init')) {
            return '';
        }
        $model = $model ?: self::DEFAULT_MODEL_GEMINI;
        $url   = self::GEMINI_URL . urlencode($model) . ':generateContent?key=' . urlencode($apiKey);
        $body  = json_encode(array(
            'contents' => array(
                array('parts' => array(
                    array('text' => self::_systemPrompt() . "

" . $prompt)
                ))
            ),
            'generationConfig' => array(
                'temperature'     => 0.9,
                'maxOutputTokens' => 2000,
            ),
        ));
        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_HTTPHEADER     => array('Content-Type: application/json'),
        ));
        $resp = curl_exec($ch);
        curl_close($ch);
        if (!$resp) {
            return '';
        }
        self::$_lastRawResponse = (string) $resp;
        $data = json_decode($resp, true);
        if (isset($data['error']['message'])) {
            return '';
        }
        return isset($data['candidates'][0]['content']['parts'][0]['text'])
            ? (string) $data['candidates'][0]['content']['parts'][0]['text']
            : '';
    }

    private static function _callAnthropic($apiKey, $model, $prompt) {
        if (!function_exists('curl_init')) {
            return '';
        }
        $body = json_encode(array(
            'model'      => $model,
            'max_tokens' => 2000,
            'messages'   => array(
                array('role' => 'user', 'content' => self::_systemPrompt() . "\n\n" . $prompt),
            ),
        ));
        $ch = curl_init(self::ANTHROPIC_URL);
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_HTTPHEADER     => array(
                'Content-Type: application/json',
                'x-api-key: ' . $apiKey,
                'anthropic-version: 2023-06-01',
            ),
        ));
        $resp = curl_exec($ch);
        curl_close($ch);
        if (!$resp) {
            return '';
        }
        self::$_lastRawResponse = (string) $resp;
        $data = json_decode($resp, true);
        if (isset($data['error']['message'])) {
            return '';
        }
        return isset($data['content'][0]['text']) ? (string) $data['content'][0]['text'] : '';
    }

    // -------------------------------------------------------------------------
    // Prompt-Aufbau
    // -------------------------------------------------------------------------

    private static function _systemPrompt() {
        return 'Du bist ein professioneller Fußball-Liveticker-Kommentator für ein deutsches Browser-Fußballmanagerspiel. '
             . 'Deine Aufgabe ist es, lebendige, authentische und abwechslungsreiche Spielberichtstexte auf Deutsch zu schreiben. '
             . 'Verwende Fußballjargon, sei emotional und packend. Vermeide Wiederholungen. '
             . 'Schreibe manche Texte kurz (1 Satz), andere ausführlich und dramatisch (2-4 Sätze). '
             . 'Verwende immer die exakten Platzhalter im Text: {sp1}, {sp2}, {sp3}, {sp4}, {ma1}, {ma2} — niemals echte Namen einsetzen. '
             . 'Antworte NUR mit den nummerierten Texten, ohne Erklärungen.';
    }

    private static function _buildPrompt($aktion, $count, $short = false) {
        $descriptions = self::getActionDescriptions();
        $desc = isset($descriptions[$aktion]) ? $descriptions[$aktion] : $aktion;
        $placeholderInfo = self::_getPlaceholderInfoForAction($aktion);
        $lengthHint = $short
            ? 'Schreibe alle Texte kurz (1 Satz, max. 25 Wörter).'
            : 'Variiere die Länge: ca. 1/3 kurz (1 Satz), 1/3 mittel (2 Sätze), 1/3 ausführlich und dramatisch (3-5 Sätze).';

        $prompt  = "Erstelle genau {$count} verschiedene Liveticker-Kommentartexte auf Deutsch für folgende Situation:\n\n";
        $prompt .= "**Aktionstyp:** {$aktion}\n";
        $prompt .= "**Beschreibung:** {$desc}\n\n";
        $prompt .= "**Verwendete Platzhalter:**\n{$placeholderInfo}\n\n";
        $prompt .= "{$lengthHint}\n\n";
        $prompt .= "Nummeriere jeden Text mit einer Zahl gefolgt von einem Punkt (1. Text... 2. Text... usw.).\n";
        $prompt .= "Jeder Text muss in einer neuen Zeile beginnen. Platzhalter müssen in geschwungenen Klammern stehen: {sp1}, {sp2}, {ma1}, {ma2} usw.";

        return $prompt;
    }

    private static function _getPlaceholderInfoForAction($aktion) {
        $map = array(
            'sp1' => '{sp1} = handelnder Spieler (Torschütze, Kartenempfänger, Zweikämpfer etc.)',
            'sp2' => '{sp2} = zweiter Spieler (Vorlagengeber, Torwart, Gegenspieler, eingewechselter Spieler)',
            'sp3' => '{sp3} = dritter Spieler (Nachschuss-Schütze oder weiterer Beteiligter)',
            'sp4' => '{sp4} = vierter Spieler',
            'ma1' => '{ma1} = Team des handelnden Spielers',
            'ma2' => '{ma2} = gegnerisches Team',
        );

        $needed = array('sp1', 'ma1');

        // Aktionen mit zweitem Spieler
        if (preg_match('/vorlage|Ecke|Elfmeter|Freistoss|Zweikampf|Duell|Auswechslung|TW_haelt|Block|Flanke|Konter|Karte|Verletzung/i', $aktion)) {
            $needed[] = 'sp2';
        }
        if (strpos($aktion, 'Tor') !== false) {
            $needed[] = 'sp2';
            $needed[] = 'ma2';
        }
        if (strpos($aktion, 'Wetter') !== false) {
            $needed = array('ma1', 'ma2');
        }
        if (strpos($aktion, 'Taktikaenderung') !== false) {
            $needed = array('ma1');
        }

        $lines = array();
        foreach (array_unique($needed) as $k) {
            if (isset($map[$k])) {
                $lines[] = '- ' . $map[$k];
            }
        }
        return implode("\n", $lines);
    }

    // -------------------------------------------------------------------------
    // Antwort-Parsing
    // -------------------------------------------------------------------------

    private static function _parseResponse($raw, $expectedCount) {
        $lines  = preg_split('/\r?\n/', trim($raw));
        $texts  = array();
        $buffer = '';

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            // Erkenne neue Nummer (1. 2. 10. usw.)
            if (preg_match('/^\d+\.\s+(.+)/', $line, $m)) {
                if ($buffer !== '') {
                    $texts[] = self::_cleanText($buffer);
                }
                $buffer = $m[1];
            } elseif ($buffer !== '') {
                $buffer .= ' ' . $line;
            }
        }
        if ($buffer !== '') {
            $texts[] = self::_cleanText($buffer);
        }

        // Nur nicht-leere, sinnvolle Texte (mind. 10 Zeichen)
        $valid = array();
        foreach ($texts as $t) {
            if (mb_strlen($t, 'UTF-8') >= 10) {
                $valid[] = $t;
            }
        }

        return array_slice($valid, 0, $expectedCount);
    }

    private static function _cleanText($text) {
        // Markdown-Fettdruck etc. entfernen
        $text = preg_replace('/\*\*([^*]+)\*\*/', '$1', $text);
        $text = preg_replace('/\*([^*]+)\*/', '$1', $text);
        // Mehrfache Leerzeichen
        $text = preg_replace('/\s+/', ' ', $text);
        // Geschwungene Klammern normalisieren: \{sp1\} → {sp1}
        $text = preg_replace('/\\\\\{(sp[1-4]|ma[12])\\\\\}/', '{$1}', $text);
        return trim($text);
    }

    // -------------------------------------------------------------------------
    // Hilfsfunktionen
    // -------------------------------------------------------------------------

    private static function _fillPlaceholders($template, array $namen) {
        $keys = array('{sp1}', '{sp2}', '{sp3}', '{sp4}', '{ma1}', '{ma2}');
        $vals = array(
            isset($namen[0]) ? $namen[0] : '',
            isset($namen[1]) ? $namen[1] : '',
            isset($namen[2]) ? $namen[2] : '',
            isset($namen[3]) ? $namen[3] : '',
            isset($namen[4]) ? $namen[4] : '',
            isset($namen[5]) ? $namen[5] : '',
        );
        return str_replace($keys, $vals, (string) $template);
    }

    private static function _getProvider() {
        $p = trim((string) self::_getDbConfig('ticker_ai_provider', 'openai'));
        if (in_array($p, array(self::PROVIDER_OPENAI, self::PROVIDER_ANTHROPIC, self::PROVIDER_GEMINI, self::PROVIDER_GROQ), true)) {
            return $p;
        }
        return self::PROVIDER_OPENAI;
    }

    private static function _getModel() {
        $m = trim((string) self::_getDbConfig('ticker_ai_model', ''));
        if ($m !== '') {
            return $m;
        }
        $provider = self::_getProvider();
        if ($provider === self::PROVIDER_ANTHROPIC) return self::DEFAULT_MODEL_ANTHROPIC;
        if ($provider === self::PROVIDER_GEMINI)    return self::DEFAULT_MODEL_GEMINI;
        if ($provider === self::PROVIDER_GROQ)      return self::DEFAULT_MODEL_GROQ;
        return self::DEFAULT_MODEL_OPENAI;
    }
}
