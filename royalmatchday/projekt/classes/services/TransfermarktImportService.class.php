<?php

/******************************************************
 * Import von Vereins- und Kaderdaten von transfermarkt.de (HTML-Seiten).
 * Hinweis: Nur mit entsprechender rechtlicher Situation / Lizenz nutzen;
 * automatisiertes Auslesen kann gegen die Nutzungsbedingungen verstoßen.
 ******************************************************/

class TransfermarktImportService {

	const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

	/** @var array<string,array{main:string,group:string}> */
	private static $POSITION_MAP = array(
		'torwart' => array('main' => 'T', 'group' => 'Torwart'),
		'goalkeeper' => array('main' => 'T', 'group' => 'Torwart'),
		'innenverteidiger' => array('main' => 'IV', 'group' => 'Abwehr'),
		'centre-back' => array('main' => 'IV', 'group' => 'Abwehr'),
		'center-back' => array('main' => 'IV', 'group' => 'Abwehr'),
		'linker verteidiger' => array('main' => 'LV', 'group' => 'Abwehr'),
		'left-back' => array('main' => 'LV', 'group' => 'Abwehr'),
		'rechter verteidiger' => array('main' => 'RV', 'group' => 'Abwehr'),
		'right-back' => array('main' => 'RV', 'group' => 'Abwehr'),
		'defensives mittelfeld' => array('main' => 'DM', 'group' => 'Mittelfeld'),
		'defensive midfield' => array('main' => 'DM', 'group' => 'Mittelfeld'),
		'holding midfield' => array('main' => 'DM', 'group' => 'Mittelfeld'),
		'zentrales mittelfeld' => array('main' => 'ZM', 'group' => 'Mittelfeld'),
		'central midfield' => array('main' => 'ZM', 'group' => 'Mittelfeld'),
		'offensives mittelfeld' => array('main' => 'OM', 'group' => 'Mittelfeld'),
		'attacking midfield' => array('main' => 'OM', 'group' => 'Mittelfeld'),
		'linkes mittelfeld' => array('main' => 'LM', 'group' => 'Mittelfeld'),
		'left midfield' => array('main' => 'LM', 'group' => 'Mittelfeld'),
		'rechtes mittelfeld' => array('main' => 'RM', 'group' => 'Mittelfeld'),
		'right midfield' => array('main' => 'RM', 'group' => 'Mittelfeld'),
		'linksaußen' => array('main' => 'LS', 'group' => 'Sturm'),
		'left winger' => array('main' => 'LS', 'group' => 'Sturm'),
		'rechtsaußen' => array('main' => 'RS', 'group' => 'Sturm'),
		'right winger' => array('main' => 'RS', 'group' => 'Sturm'),
		'mittelstürmer' => array('main' => 'MS', 'group' => 'Sturm'),
		'centre-forward' => array('main' => 'MS', 'group' => 'Sturm'),
		'center-forward' => array('main' => 'MS', 'group' => 'Sturm'),
		'hängende spitze' => array('main' => 'OM', 'group' => 'Mittelfeld'),
		'zweiter stürmer' => array('main' => 'MS', 'group' => 'Sturm'),
		'second striker' => array('main' => 'MS', 'group' => 'Sturm'),
	);

	/**
	 * @return array{club_id:string,slug:string,start_url:string,squad_url:string,base_host:string,season_id:string}
	 */
	public static function parseClubUrl($url) {
		$url = trim($url);
		if (!strlen($url)) {
			throw new Exception(getMessage('transfermarkt_import_err_invalid_url'));
		}
        $parts = parse_url($url);
        $hostname = self::httpsHost($url);
        if (!self::isTransfermarktHost($hostname)) {
            throw new Exception(getMessage('transfermarkt_import_err_invalid_url'));
        }
        if (!preg_match('~^/([a-z0-9_-]+)/(?:startseite|kader)/verein/([1-9][0-9]{0,9})(?:/|$)~i', $parts['path'] ?? '', $match)) {
            throw new Exception(getMessage('transfermarkt_import_err_no_club_id'));
        }
        $slug = $match[1];
        $clubId = $match[2];
        $host = 'https://' . $hostname;
		$seasonId = '';
		if (preg_match('#/saison_id/(\d{4})#', $url, $sm)) {
			$seasonId = $sm[1];
		} elseif (preg_match('#[?&]saison_id=(\d{4})#', $url, $sm)) {
			$seasonId = $sm[1];
		}
		$seasonPath = strlen($seasonId) ? ('/saison_id/' . $seasonId) : '';
		$startUrl = $host . '/' . $slug . '/startseite/verein/' . $clubId . $seasonPath;
		// Erweiterte Kader-Ansicht (plus/1) mit Geburtstag, Größe, Starker Fuß, Marktwert
		$squadPath = '/' . $slug . '/kader/verein/' . $clubId;
		$squadUrl = $host . $squadPath . $seasonPath . '/plus/1';
        if (preg_match('~^'.preg_quote($squadPath,'~').'/plus/1(?:/galerie/0)?/?$~iD',$parts['path']??'')) {
            $squadUrl=$host.$squadPath.'/plus/1/galerie/0'.($seasonId!==''?'?saison_id='.$seasonId:'');
        }
		return array('club_id' => $clubId, 'slug' => $slug, 'start_url' => $startUrl, 'squad_url' => $squadUrl, 'base_host' => $host, 'season_id' => $seasonId);
	}

	public static function ensureSchema(DbConnection $db) {

		// These columns are critical for the TM importer. Keep them outside the
		// broad runtime-DDL guard so imports can still persist detailed positions
		// on installations where old schemas are still in use.
		self::ensureFinePositionColumns($db, 'spieler');
		self::ensureFinePositionColumns($db, 'youthplayer');

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		ReserveTeamsDataService::ensureSchema($db);
		$res = @$db->connection->query("SHOW COLUMNS FROM `spieler` LIKE 'transfermarkt_player_id'");
		if ($res && $res->num_rows === 0) {
			@$db->connection->query("ALTER TABLE `spieler` ADD COLUMN `transfermarkt_player_id` INT(11) NOT NULL DEFAULT 0 AFTER `picture`");
		}
		if ($res) {
			$res->free();
		}
		$res = @$db->connection->query("SHOW COLUMNS FROM `verein` LIKE 'transfermarkt_verein_id'");
		if ($res && $res->num_rows === 0) {
			@$db->connection->query("ALTER TABLE `verein` ADD COLUMN `transfermarkt_verein_id` VARCHAR(20) NULL DEFAULT NULL");
			@$db->connection->query("ALTER TABLE `verein` ADD INDEX `idx_transfermarkt_verein` (`transfermarkt_verein_id`)");
		}
		if ($res) {
			$res->free();
		}
		// Check every color column independently. Older installations may already
		// have color_primary/color_secondary while colors_raw is still missing.
		$res = @$db->connection->query("SHOW COLUMNS FROM `verein` LIKE 'color_primary'");
		$hasColorPrimary = $res && $res->num_rows > 0;
		if ($res) $res->free();
		$res = @$db->connection->query("SHOW COLUMNS FROM `verein` LIKE 'color_secondary'");
		$hasColorSecondary = $res && $res->num_rows > 0;
		if ($res) $res->free();
		$res = @$db->connection->query("SHOW COLUMNS FROM `verein` LIKE 'colors_raw'");
		$hasColorsRaw = $res && $res->num_rows > 0;
		if ($res) $res->free();
		if (!$hasColorPrimary) @$db->connection->query("ALTER TABLE `verein` ADD COLUMN `color_primary` VARCHAR(16) NULL DEFAULT NULL");
		if (!$hasColorSecondary) @$db->connection->query("ALTER TABLE `verein` ADD COLUMN `color_secondary` VARCHAR(16) NULL DEFAULT NULL");
		if (!$hasColorsRaw) @$db->connection->query("ALTER TABLE `verein` ADD COLUMN `colors_raw` VARCHAR(128) NULL DEFAULT NULL");
		if (!$hasColorPrimary) @$db->connection->query("ALTER TABLE `verein` ADD INDEX `idx_verein_color_primary` (`color_primary`)");
		$res = @$db->connection->query("SHOW COLUMNS FROM `verein` LIKE 'team_type'");
		if ($res && $res->num_rows === 0) {
			@$db->connection->query("ALTER TABLE `verein` ADD COLUMN `team_type` ENUM('first','u23','u19','reserve') NOT NULL DEFAULT 'first' AFTER `is_reserve`");
			@$db->connection->query("ALTER TABLE `verein` ADD INDEX `idx_verein_team_type` (`team_type`)");
		}
		if ($res) {
			$res->free();
		}
		$res = @$db->connection->query("SHOW COLUMNS FROM `spieler` LIKE 'team_type'");
		if ($res && $res->num_rows === 0) {
			@$db->connection->query("ALTER TABLE `spieler` ADD COLUMN `team_type` ENUM('first','u23','u19','reserve') NOT NULL DEFAULT 'first' AFTER `verein_id`");
			@$db->connection->query("ALTER TABLE `spieler` ADD INDEX `idx_spieler_team_type` (`team_type`)");
		}
		if ($res) {
			$res->free();
		}
		self::ensureFinePositionColumns($db, 'spieler');
		self::ensureFinePositionColumns($db, 'youthplayer');
	}

	private static function ensureFinePositionColumns(DbConnection $db, $table) {
		$table = (string) $table;
		if (!in_array($table, array('spieler', 'youthplayer'), true)) {
			return;
		}
		$enum = "ENUM('T','LV','IV','RV','LM','DM','ZM','OM','RM','LS','MS','RS') DEFAULT NULL";
		$res = @$db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE 'position_second'");
		if ($res && $res->num_rows === 0) {
			@$db->connection->query("ALTER TABLE `" . $table . "` ADD COLUMN `position_second` " . $enum . " AFTER `position_main`");
		}
		if ($res) {
			$res->free();
		}
		$res = @$db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE 'position_third'");
		if ($res && $res->num_rows === 0) {
			@$db->connection->query("ALTER TABLE `" . $table . "` ADD COLUMN `position_third` " . $enum . " AFTER `position_second`");
		}
		if ($res) {
			$res->free();
		}
	}

	private static function hasColumn(DbConnection $db, $table, $column) {
		$table = (string) $table;
		$column = (string) $column;
		if (!in_array($table, array('spieler', 'youthplayer', 'verein'), true)) {
			return false;
		}
		if (!preg_match('/^[A-Za-z0-9_]+$/', $column)) {
			return false;
		}
		$res = @$db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $db->connection->real_escape_string($column) . "'");
		$exists = ($res && $res->num_rows > 0);
		if ($res) {
			$res->free();
		}
		return $exists;
	}

	private static function hasFinePositionColumns(DbConnection $db, $table) {
		return self::hasColumn($db, $table, 'position_second') && self::hasColumn($db, $table, 'position_third');
	}

	private static function isProgressEnabled(array $options) {
		return !empty($options['progress_output']);
	}

	private static function emitProgress(array $options, $message) {
		if (!self::isProgressEnabled($options)) {
			return;
		}
		$msg = htmlspecialchars((string) $message, ENT_QUOTES, 'UTF-8');
		echo '<div class="alert alert-info" style="margin:6px 0;padding:8px 10px;"><small>' . $msg . '</small></div>';
		@ob_flush();
		@flush();
	}

	public static function fetchUrl($url, $timeoutSeconds = 45) {
        if (self::$clubNetworkDeadline !== null && microtime(true) >= self::$clubNetworkDeadline) {
            throw new RuntimeException('Das Zeitlimit für Transfermarkt-Abfragen wurde erreicht.');
        }
		if (!function_exists('curl_init')) {
			throw new Exception(getMessage('transfermarkt_import_err_no_curl'));
		}
		$timeoutSeconds = max(5, min(60, (int) $timeoutSeconds));
		$quickMode = ($timeoutSeconds <= 18);
		$r1 = self::fetchUrlAttempt($url, self::USER_AGENT, array(
			'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
			'Accept-Language: de-DE,de;q=0.9,en;q=0.8',
			'Referer: https://www.google.com/'
		), $timeoutSeconds);
		$ok1 = ($r1['html'] !== false && (int) $r1['code'] > 0 && (int) $r1['code'] < 400);
		if ($ok1) {
			return array('html' => (string) $r1['html'], 'effective_url' => (string) $r1['effective_url']);
		}
		if ($quickMode) {
			$code1 = (int) $r1['code'];
			if (self::shouldTryTransfermarktFallback($code1)) {
				foreach (self::buildAlternateTransfermarktUrls($url) as $altUrl) {
					$rAlt = self::fetchUrlAttempt($altUrl, self::USER_AGENT, array(
						'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
						'Accept-Language: en-US,en;q=0.9,de;q=0.8',
						'Referer: https://www.transfermarkt.com/',
					), $timeoutSeconds);
					$okAlt = ($rAlt['html'] !== false && (int) $rAlt['code'] > 0 && (int) $rAlt['code'] < 400);
					if ($okAlt) {
						return array('html' => (string) $rAlt['html'], 'effective_url' => (string) $rAlt['effective_url']);
					}
					$r1 = $rAlt;
				}
				$jina = self::fetchViaJinaMirror($url);
				if ($jina !== null && strlen(trim($jina))) {
					return array('html' => $jina, 'effective_url' => (string) $url);
				}
			}
			$detail = 'HTTP ' . (((int) $r1['code']) ? (string) ((int) $r1['code']) : '—');
			if (strlen((string) $r1['error'])) {
				$detail .= ': ' . (string) $r1['error'];
			}
			throw new Exception(getMessage('transfermarkt_import_err_http') . ' ' . $detail);
		}

		// Fallback bei Host-Blockaden (u.a. 405/403): zweiter Versuch mit anderen Headern.
		$code1 = (int) $r1['code'];
		if (self::shouldTryTransfermarktFallback($code1)) {
			$r2 = self::fetchUrlAttempt($url, 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36', array(
				'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
				'Accept-Language: en-US,en;q=0.9,de;q=0.8',
				'Referer: https://www.transfermarkt.de/',
				'Upgrade-Insecure-Requests: 1',
				'Cache-Control: no-cache',
				'Pragma: no-cache'
			), $timeoutSeconds);
			$ok2 = ($r2['html'] !== false && (int) $r2['code'] > 0 && (int) $r2['code'] < 400);
			if ($ok2) {
				return array('html' => (string) $r2['html'], 'effective_url' => (string) $r2['effective_url']);
			}
			$r1 = $r2;

			// Letzter Fallback: gleiche URL-Pfade auf alternativen TM-Domains versuchen.
			$code2 = (int) $r2['code'];
			if (self::shouldTryTransfermarktFallback($code2)) {
				$alts = self::buildAlternateTransfermarktUrls($url);
				foreach ($alts as $altUrl) {
					$r3 = self::fetchUrlAttempt($altUrl, self::USER_AGENT, array(
						'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
						'Accept-Language: en-US,en;q=0.9,de;q=0.8',
						'Referer: https://www.transfermarkt.com/',
						'Upgrade-Insecure-Requests: 1'
					), $timeoutSeconds);
					$ok3 = ($r3['html'] !== false && (int) $r3['code'] > 0 && (int) $r3['code'] < 400);
					if ($ok3) {
						return array('html' => (string) $r3['html'], 'effective_url' => (string) $r3['effective_url']);
					}
					$r1 = $r3;
				}
			}
		}

		$detail = 'HTTP ' . (((int) $r1['code']) ? (string) ((int) $r1['code']) : '—');
		if (strlen((string) $r1['error'])) {
			$detail .= ': ' . (string) $r1['error'];
		}
		// Finaler Fallback: Readable mirror (liefert meist Markdown statt HTML, wird unten geparst).
		$jina = self::fetchViaJinaMirror($url);
		if ($jina !== null && strlen(trim($jina))) {
			return array('html' => $jina, 'effective_url' => (string) $url);
		}

		throw new Exception(getMessage('transfermarkt_import_err_http') . ' ' . $detail);
	}

	/**
	 * @return array{html:mixed,code:int,effective_url:string,error:string}
	 */
    private static function httpsHost(string $url): string {
        $parts = parse_url($url);
        if (strlen($url) > 2048 || preg_match('/[\\x00-\\x20\\x7f]/', $url) || str_contains($url, chr(92))
            || ($parts['scheme'] ?? '') !== 'https'
            || isset($parts['port']) || isset($parts['user']) || isset($parts['pass'])) {
            return '';
        }
        return strtolower($parts['host'] ?? '');
    }

    private static function isTransfermarktHost(string $host): bool {
        return preg_match('/^(?:www\\.)?transfermarkt\\.(?:de|com|co\\.uk|ch|at|fr|es|it|pt|nl|be|pl|com\\.tr|com\\.br|mx|us)$/D', $host) === 1;
    }

    private static function pinnedEndpoint(string $url): ?array {
        $host = self::httpsHost($url);
        if ($host === 'r.jina.ai') {
            $path = substr((string) parse_url($url, PHP_URL_PATH), 1);
            // The existing text mirror is only allowed to request Transfermarkt pages.
            if (!self::isTransfermarktHost(self::httpsHost(preg_replace('~^http://~', 'https://', $path)))) return null;
        } elseif (!self::isTransfermarktHost($host) && !in_array($host, [
            'tmapi-alpha.transfermarkt.technology', 'img.a.transfermarkt.technology', 'tmssl.akamaized.net'
        ], true)) {
            return null;
        }
        static $resolved = [];
        if (!array_key_exists($host, $resolved)) {
            $addresses = gethostbynamel($host) ?: [];
            $resolved[$host] = null;
            foreach ($addresses as $address) {
                if (!filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE)
                    || str_starts_with($address, '192.0.0.')) return null;
            }
            if ($addresses) $resolved[$host] = $addresses[0];
        }
        return $resolved[$host] ? [$host, $resolved[$host]] : null;
    }

    private static ?float $clubNetworkDeadline = null;

    private static function fetchUrlAttempt($url, $userAgent, array $headers, $timeoutSeconds = 45) {
        $deadline = min(self::$clubNetworkDeadline ?? INF, microtime(true) + max(5, min(60, (int) $timeoutSeconds)));
        $code = 0;
        for ($redirects = 0; $redirects <= 4; $redirects++) {
            $remaining = (int) (($deadline - microtime(true)) * 1000);
            $endpoint = $remaining > 0 ? self::pinnedEndpoint((string) $url) : null;
            if (!$endpoint || !function_exists('curl_init')) {
                return ['html'=>false, 'code'=>0, 'effective_url'=>$url, 'error'=>'HTTPS-Quelle abgelehnt oder nicht erreichbar.'];
            }
            [$host, $ip] = $endpoint;
            $body = '';
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_RESOLVE => [$host . ':443:' . $ip],
                CURLOPT_PROXY => '',
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_USERAGENT => $userAgent,
                CURLOPT_TIMEOUT_MS => $remaining,
                CURLOPT_CONNECTTIMEOUT_MS => min(5000, $remaining),
                CURLOPT_ENCODING => '',
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
                    if (strlen($body) + strlen($chunk) > 5_000_000) return 0;
                    $body .= $chunk;
                    return strlen($chunk);
                },
            ]);
            $ok = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $next = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
            $err = curl_error($ch);
            curl_close($ch);
            if (!$ok || $code < 300 || $code >= 400 || $next === '') {
                return ['html'=>$ok && $code >= 200 && $code < 300 ? $body : false,
                    'code'=>$code, 'effective_url'=>$url, 'error'=>$err];
            }
            $nextHost = self::httpsHost($next);
            if ($host === 'r.jina.ai' || ($nextHost !== $host
                && !(self::isTransfermarktHost($host) && self::isTransfermarktHost($nextHost)))) {
                break;
            }
            $url = $next;
        }
        return ['html'=>false, 'code'=>$code, 'effective_url'=>$url, 'error'=>'Weiterleitung abgelehnt.'];
    }

	/**
	 * @return array<int,string>
	 */
	private static function buildAlternateTransfermarktUrls($url) {
		$p = @parse_url((string) $url);
		if (!is_array($p) || empty($p['path'])) {
			return array();
		}
		$path = (string) $p['path'];
		$q = isset($p['query']) && strlen((string) $p['query']) ? ('?' . (string) $p['query']) : '';
		$host = isset($p['host']) ? strtolower((string) $p['host']) : '';
		$candidates = array(
			'https://www.transfermarkt.de',
			'https://www.transfermarkt.com',
			'https://www.transfermarkt.co.uk',
			'https://www.transfermarkt.ch'
		);
		$out = array();
		foreach ($candidates as $base) {
			if (strlen($host) && stripos($base, $host) !== false) {
				continue;
			}
			$out[] = rtrim($base, '/') . $path . $q;
		}
		return $out;
	}

	/**
	 * Transfermarkt's website can return a JavaScript bot page to hosting IPs.
	 * The data API used by Transfermarkt itself remains machine-readable and is
	 * therefore the automatic fallback for club and player data.
	 *
	 * @return mixed
	 */
	private static function fetchTransfermarktDataApi($endpoint) {
		$url = 'https://tmapi-alpha.transfermarkt.technology/' . ltrim((string) $endpoint, '/');
		static $cache = array();
		if (array_key_exists($url, $cache)) {
			return $cache[$url];
		}

		// Do one fast cURL request plus an independent PHP stream fallback.  This
		// keeps large club imports responsive even when individual profile calls
		// are blocked by Transfermarkt.
		$lastDetail = '';
		$body = '';
		$code = 0;
		if (function_exists('curl_init')) {
			$fetch = self::fetchUrlAttempt($url, self::USER_AGENT, array(
				'Accept: application/json',
				'Accept-Language: de-DE,de;q=0.9,en;q=0.8',
				'Cache-Control: no-cache',
			), 12);
			$code = (int) $fetch['code'];
			if ($fetch['html'] !== false && $code > 0 && $code < 400) {
				$body = (string) $fetch['html'];
			}
			$lastDetail = $code ? ('HTTP ' . $code) : trim((string) $fetch['error']);
		}

		$decoded = json_decode($body, true);
		if (is_array($decoded) && !empty($decoded['success']) && array_key_exists('data', $decoded)) {
			$cache[$url] = $decoded['data'];
			return $cache[$url];
		}
		if ($lastDetail === '' && strlen(trim($body))) {
			$lastDetail = 'ungültige JSON-Antwort';
		}
		throw new Exception('Transfermarkt-Daten-API lieferte keine verwertbaren Daten' . (strlen($lastDetail) ? ' (' . $lastDetail . ').' : '.'));
	}

	/** @return array<int,string> */
	private static function fetchTransfermarktApiCountryNames() {
		static $countryNames = null;
		if (is_array($countryNames)) {
			return $countryNames;
		}
		$countryNames = array();
		try {
			$attributes = self::fetchTransfermarktDataApi('attributes');
			$countries = isset($attributes['countries']) && is_array($attributes['countries']) ? $attributes['countries'] : array();
			foreach ($countries as $country) {
				$id = isset($country['id']) ? (int) $country['id'] : 0;
				$name = isset($country['name']) ? trim((string) $country['name']) : '';
				if ($id > 0 && strlen($name)) {
					$countryNames[$id] = $name;
				}
			}
		} catch (\Throwable $e) {
			$countryNames = array();
		}
		return $countryNames;
	}

	/** @return array{main:string,group:string} */
	private static function mapTransfermarktApiPosition($positionId) {
		$map = array(
			1 => array('main' => 'T', 'group' => 'Torwart'),
			2 => array('main' => 'IV', 'group' => 'Abwehr'),
			3 => array('main' => 'IV', 'group' => 'Abwehr'),
			4 => array('main' => 'LV', 'group' => 'Abwehr'),
			5 => array('main' => 'RV', 'group' => 'Abwehr'),
			6 => array('main' => 'DM', 'group' => 'Mittelfeld'),
			7 => array('main' => 'ZM', 'group' => 'Mittelfeld'),
			8 => array('main' => 'RM', 'group' => 'Mittelfeld'),
			9 => array('main' => 'LM', 'group' => 'Mittelfeld'),
			10 => array('main' => 'OM', 'group' => 'Mittelfeld'),
			11 => array('main' => 'LS', 'group' => 'Sturm'),
			12 => array('main' => 'RS', 'group' => 'Sturm'),
			13 => array('main' => 'MS', 'group' => 'Sturm'),
			14 => array('main' => 'MS', 'group' => 'Sturm'),
		);
		return isset($map[(int) $positionId]) ? $map[(int) $positionId] : array('main' => 'ZM', 'group' => 'Mittelfeld');
	}

	/** @return array<int,array<string,mixed>> */
	private static function fetchSquadFromTransfermarktDataApi($clubId, $seasonId = '') {
		$clubId = (int) $clubId;
		if ($clubId < 1) {
			return array();
		}
		$seasonId = preg_match('/^\d{4}$/', (string) $seasonId) ? (string) $seasonId : date('Y');
		// The season query also avoids an erroneous 406 response which the API
		// currently returns for some youth squad URLs without a query string.
		$squadData = self::fetchTransfermarktDataApi('club/' . $clubId . '/squad?season=' . rawurlencode($seasonId));
		$assignments = isset($squadData['squad']) && is_array($squadData['squad']) ? $squadData['squad'] : array();
		$numbers = array();
		$playerIds = array();
		foreach ($assignments as $assignment) {
			$playerId = isset($assignment['playerId']) ? (int) $assignment['playerId'] : 0;
			if ($playerId < 1) continue;
			$playerIds[] = $playerId;
			$number = isset($assignment['shirtNumber']) ? (int) $assignment['shirtNumber'] : 0;
			$numbers[(string) $playerId] = ($number >= 1 && $number <= 99) ? $number : 0;
		}
		$playerIds = array_values(array_unique($playerIds));
		if (!count($playerIds)) {
			return array();
		}

		$players = array();
		foreach (array_chunk($playerIds, 45) as $chunk) {
			$query = array();
			foreach ($chunk as $playerId) {
				$query[] = 'ids%5B%5D=' . rawurlencode((string) $playerId);
			}
			$batch = self::fetchTransfermarktDataApi('players?' . implode('&', $query));
			if (is_array($batch)) {
				foreach ($batch as $profile) {
					if (is_array($profile)) $players[] = $profile;
				}
			}
		}

		$countryNames = self::fetchTransfermarktApiCountryNames();
		$out = array();
		foreach ($players as $profile) {
			$playerId = isset($profile['id']) ? (int) $profile['id'] : 0;
			$name = isset($profile['name']) ? trim((string) $profile['name']) : '';
			if ($playerId < 1 || !strlen($name)) continue;
			$attributes = isset($profile['attributes']) && is_array($profile['attributes']) ? $profile['attributes'] : array();
			$lifeDates = isset($profile['lifeDates']) && is_array($profile['lifeDates']) ? $profile['lifeDates'] : array();
			$nationalityDetails = isset($profile['nationalityDetails']['nationalities']) && is_array($profile['nationalityDetails']['nationalities'])
				? $profile['nationalityDetails']['nationalities'] : array();
			$position = self::mapTransfermarktApiPosition(isset($attributes['positionId']) ? (int) $attributes['positionId'] : 0);
			$firstSidePositionId = isset($attributes['firstSidePositionId']) ? (int) $attributes['firstSidePositionId'] : 0;
			$secondSidePositionId = isset($attributes['secondSidePositionId']) ? (int) $attributes['secondSidePositionId'] : 0;
			$firstSidePosition = $firstSidePositionId >= 1 && $firstSidePositionId <= 14 ? self::mapTransfermarktApiPosition($firstSidePositionId) : null;
			$secondSidePosition = $secondSidePositionId >= 1 && $secondSidePositionId <= 14 ? self::mapTransfermarktApiPosition($secondSidePositionId) : null;
			$positionSecond = ($firstSidePosition && $firstSidePosition['main'] !== $position['main']) ? $firstSidePosition['main'] : null;
			$positionThird = ($secondSidePosition && $secondSidePosition['main'] !== $position['main'] && $secondSidePosition['main'] !== $positionSecond) ? $secondSidePosition['main'] : null;
			$height = isset($attributes['height']) ? (int) round(((float) $attributes['height']) * 100) : 0;
			if ($height < 140 || $height > 220) $height = null;
			$footName = isset($attributes['preferredFoot']['name']) ? strtolower(trim((string) $attributes['preferredFoot']['name'])) : '';
			$foot = null;
			if ($footName === 'right' || $footName === 'rechts') $foot = 'rechts';
			elseif ($footName === 'left' || $footName === 'links') $foot = 'links';
			elseif (strpos($footName, 'both') !== false || strpos($footName, 'beid') !== false) $foot = 'beidfuessig';
			$nations = array();
			foreach (array('nationalityId', 'secondNationalityId') as $nationalityKey) {
				$countryId = isset($nationalityDetails[$nationalityKey]) ? (int) $nationalityDetails[$nationalityKey] : 0;
				if ($countryId > 0 && isset($countryNames[$countryId]) && !in_array($countryNames[$countryId], $nations, true)) {
					$nations[] = $countryNames[$countryId];
				}
			}
			$marketValue = isset($profile['marketValueDetails']['current']['value']) ? (int) $profile['marketValueDetails']['current']['value'] : 0;
			$relativeUrl = isset($profile['relativeUrl']) ? trim((string) $profile['relativeUrl']) : '';
			$ribbon = isset($profile['ribbon']) && is_array($profile['ribbon']) ? $profile['ribbon'] : array();
			$out[] = array(
				'tm_player_id' => (string) $playerId,
				'full_name' => $name,
				// The data API gives birthday/height/foot and, when available,
				// firstSidePositionId/secondSidePositionId for secondary positions.
				// Keep the profile href so the shared profile enrichment can still
				// improve older/incomplete API responses.
				'profile_href' => $relativeUrl,
				'position_main_code' => $position['main'],
				'position_second_code' => $positionSecond,
				'position_third_code' => $positionThird,
				'position_group' => $position['group'],
				'birthday' => isset($lifeDates['dateOfBirth']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $lifeDates['dateOfBirth']) ? (string) $lifeDates['dateOfBirth'] : null,
				'age' => isset($lifeDates['age']) ? (int) $lifeDates['age'] : null,
				'nation' => isset($nations[0]) ? self::_truncate($nations[0], 30) : null,
				'nations' => $nations,
				'marktwert_eur' => max(0, $marketValue),
				'portrait_url' => self::portraitUrl($profile['portraitUrl']??'', $playerId),
				'groesse' => $height,
				'starker_fuss' => $foot,
				'number' => isset($numbers[(string) $playerId]) ? (int) $numbers[(string) $playerId] : 0,
				'api_profile_href' => $relativeUrl,
				'loan_ribbon_type' => isset($ribbon['ribbonType']) ? trim((string) $ribbon['ribbonType']) : '',
				'loan_transfer_id' => isset($ribbon['transferId']) ? (int) $ribbon['transferId'] : 0,
			);
		}
		return $out;
	}

	/**
	 * Public read-only squad access for the admin roster synchronizer.
	 * The stable Transfermarkt player ID is included in every returned row.
	 */
	public static function fetchCurrentSquadForClub($clubId, $seasonId = '') {
		return self::fetchSquadFromTransfermarktDataApi((int) $clubId, (string) $seasonId);
	}

	/**
	 * Reads a club's complete incoming-transfer page once and returns only loan arrivals.
	 * This is deliberately club-based: one request per club replaces a profile request per player.
	 * @return array<int,array{tm_player_id:int,lender_tm_id:int,lender_name:string,url:string}>
	 */
	public static function fetchClubLoanArrivals($clubId, $seasonId = '') {
		$clubId = (int) $clubId;
		$seasonId = preg_match('/^\\d{4}$/', (string) $seasonId) ? (string) $seasonId : date('Y');
		if ($clubId < 1) return array();

		// The same JSON API used for the squad marks current loans with ON_LOAN.
		// Its linked transfer is normally the pending return at the end of the loan:
		// source = current borrower, destination = parent club.  Reading this data is
		// independent of Transfermarkt's changing HTML/Markdown transfer tables.
		$apiLoans = array();
		try {
			foreach (self::fetchSquadFromTransfermarktDataApi($clubId, $seasonId) as $player) {
				if ((string) ($player['loan_ribbon_type'] ?? '') !== 'ON_LOAN') continue;
				$transferId = (int) ($player['loan_transfer_id'] ?? 0);
				if ($transferId < 1) continue;
				$transfer = self::fetchTransfermarktDataApi('transfer/' . $transferId);
				$type = (string) ($transfer['typeDetails']['type'] ?? '');
				$sourceId = (int) ($transfer['transferSource']['clubId'] ?? 0);
				$destinationId = (int) ($transfer['transferDestination']['clubId'] ?? 0);
				$lenderId = 0;
				if ($type === 'RETURNED_FROM_PREVIOUS_LOAN' && $sourceId === $clubId) {
					$lenderId = $destinationId;
				} elseif ($type === 'ACTIVE_LOAN_TRANSFER' && $destinationId === $clubId) {
					$lenderId = $sourceId;
				}
				$playerId = (int) ($transfer['details']['playerId'] ?? ($player['tm_player_id'] ?? 0));
				if ($playerId < 1 || $lenderId < 1 || $lenderId === $clubId) continue;
				$apiLoans[$playerId] = array(
					'tm_player_id' => $playerId,
					'lender_tm_id' => $lenderId,
					'lender_name' => '',
					'url' => 'https://www.transfermarkt.de' . (string) ($transfer['relativeUrl'] ?? ''),
				);
			}
		} catch (\Throwable $e) {
			$apiLoans = array();
		}
		if (count($apiLoans)) return array_values($apiLoans);

		$url = 'https://www.transfermarkt.de/-/transfers/verein/' . $clubId . '/saison_id/' . rawurlencode($seasonId);
		$fetch = self::fetchUrl($url, 18);
		$html = (string) ($fetch['html'] ?? '');
		if ($html === '') return array();
		// Hosting providers are frequently served the readable Jina mirror instead
		// of Transfermarkt HTML.  Its transfer rows are Markdown table lines.  Only
		// the exact transfer type "Leihe" is active; "Leih-Ende" and "Leihgebühr"
		// must not create a current loan relationship.
		if (stripos($html, 'Source URL:') !== false || stripos($html, 'URL Source:') !== false || preg_match('/^\s*#\s+/m', $html)) {
			$markdownLoans = self::parseClubLoanArrivalsFromMarkdown($html, (string) ($fetch['effective_url'] ?? $url));
			if (count($markdownLoans)) return $markdownLoans;
		}
		$doc = new DOMDocument();
		@$doc->loadHTML('<?xml encoding="UTF-8">' . $html);
		$xpath = new DOMXPath($doc);
		$rows = $xpath->query("//table[contains(concat(' ',normalize-space(@class),' '),' items ')]//tr");
		$out = array();
		if ($rows) foreach ($rows as $row) {
			$activeLoan = false;
			$transferLinks = $xpath->query(".//a[contains(@href,'/jumplist/transfers/spieler/') or contains(@href,'/transfer_id/')]", $row);
			if ($transferLinks) foreach ($transferLinks as $transferLink) {
				$label = self::_normText($transferLink->textContent);
				if (preg_match('/^(leihe|loan)$/ui', $label)) { $activeLoan = true; break; }
			}
			if (!$activeLoan) continue;
			$playerLink = $xpath->query(".//a[contains(@href,'/profil/spieler/')]", $row)->item(0);
			if (!($playerLink instanceof DOMElement) || !preg_match('#/spieler/(\\d+)#', (string) $playerLink->getAttribute('href'), $pm)) continue;
			$clubLinks = $xpath->query(".//a[contains(@href,'/verein/') or contains(@href,'/startseite/verein/') or contains(@href,'/profil/verein/') ]", $row);
			$lenderId = 0; $lenderName = '';
			if ($clubLinks) foreach ($clubLinks as $clubLink) {
				if (!($clubLink instanceof DOMElement)) continue;
				$href = (string) $clubLink->getAttribute('href');
				if (preg_match('#/verein/(\\d+)#', $href, $cm) && (int) $cm[1] !== $clubId) {
					$lenderId = (int) $cm[1];
					$lenderName = self::_normText($clubLink->getAttribute('title')) ?: self::_normText($clubLink->textContent);
					break;
				}
			}
			if ($lenderId > 0) $out[(int) $pm[1]] = array('tm_player_id' => (int) $pm[1], 'lender_tm_id' => $lenderId, 'lender_name' => $lenderName, 'url' => (string) ($fetch['effective_url'] ?? $url));
		}
		// Bot protection sometimes responds with HTTP 200 and no transfer table.
		// In that case fetchUrl() considers the request successful, so force the
		// readable mirror here when the HTML parser found no active loan rows.
		if (!count($out)) {
			$mirror = self::fetchViaJinaMirror($url, 30);
			if ($mirror !== null && strlen(trim((string) $mirror))) {
				foreach (self::parseClubLoanArrivalsFromMarkdown((string) $mirror, $url) as $loan) {
					$out[(int) $loan['tm_player_id']] = $loan;
				}
			}
		}
		return array_values($out);
	}

	/** @return array<int,array{tm_player_id:int,lender_tm_id:int,lender_name:string,url:string}> */
	private static function parseClubLoanArrivalsFromMarkdown($markdown, $sourceUrl) {
		$out = array();
		foreach (preg_split('/\R/u', (string) $markdown) as $line) {
			if (stripos($line, '/profil/spieler/') === false) continue;
			if (!preg_match('/\[\s*Leihe\s*\]\([^)]*\/jumplist\/transfers\/spieler\/\d+\/transfer_id\/\d+[^)]*\)/iu', $line)) continue;
			if (!preg_match('#/profil/spieler/(\d+)#', $line, $pm)) continue;
			$lenderId = 0; $lenderName = '';
			if (preg_match('#\]\(https?://[^)]*/(?:startseite|transfers|profil)/verein/(\d+)\s+"([^"]+)"\)#iu', $line, $cm)) {
				$lenderId = (int) $cm[1];
				$lenderName = self::_normText($cm[2]);
			} elseif (preg_match('#/(?:startseite|transfers|profil)/verein/(\d+)#i', $line, $cm)) {
				$lenderId = (int) $cm[1];
			}
			if ($lenderId < 1) continue;
			$out[(int) $pm[1]] = array(
				'tm_player_id' => (int) $pm[1], 'lender_tm_id' => $lenderId,
				'lender_name' => $lenderName, 'url' => (string) $sourceUrl,
			);
		}
		return array_values($out);
	}

	/**
	 * Reads Transfermarkt's central loan-transfer list for one competition.
	 * A competition page contains every incoming and outgoing loan, so it is both
	 * faster and more complete than visiting individual club pages.
	 * @return array<int,array{tm_player_id:int,lender_tm_id:int,borrower_tm_id:int,url:string}>
	 */
	public static function fetchCompetitionLoanTransfers($competitionCode, $seasonId = '') {
		$competitionCode = strtoupper(trim((string) $competitionCode));
		$seasonId = preg_match('/^\\d{4}$/', (string) $seasonId) ? (string) $seasonId : date('Y');
		$slugs = array(
			'L1' => 'bundesliga', 'L2' => '2-bundesliga', 'L3' => '3-liga',
			'GB1' => 'premier-league', 'GB2' => 'championship', 'ES1' => 'laliga', 'ES2' => 'laliga2',
			'IT1' => 'serie-a', 'IT2' => 'serie-b', 'FR1' => 'ligue-1', 'FR2' => 'ligue-2',
			'NL1' => 'eredivisie', 'BE1' => 'jupiler-pro-league', 'PO1' => 'liga-portugal',
			'A1' => 'bundesliga', 'C1' => 'super-league', 'TR1' => 'super-lig', 'SC1' => 'scottish-premiership'
		);
		if ($competitionCode === '' || !isset($slugs[$competitionCode])) return array();
		// "intern/1" is TM's incoming-transfer view.  It groups every row below its
		// destination club, therefore a loan row has one club link: the lending club.
		$url = 'https://www.transfermarkt.de/' . $slugs[$competitionCode] . '/transfers/wettbewerb/' . rawurlencode($competitionCode) . '/saison_id/' . rawurlencode($seasonId) . '/s_w/s/leihe/2/intern/1/plus/';
		$fetch = self::fetchUrl($url, 20);
		$html = (string) ($fetch['html'] ?? '');
		if ($html === '') return array();
		$doc = new DOMDocument();
		@$doc->loadHTML('<?xml encoding="UTF-8">' . $html);
		$xpath = new DOMXPath($doc);
		// The competition page uses plain tables (without the old `items` class).
		$rows = $xpath->query("//table//tr");
		$out = array();
		if (!$rows) return $out;
		foreach ($rows as $row) {
			$text = self::_normText($row->textContent);
			if (!preg_match('/\\b(leihe|loan)\\b/ui', $text)) continue;
			$playerLink = $xpath->query(".//a[contains(@href,'/profil/spieler/')]", $row)->item(0);
			if (!($playerLink instanceof DOMElement) || !preg_match('#/spieler/(\\d+)#', (string) $playerLink->getAttribute('href'), $pm)) continue;
			$clubIds = array();
			$clubLinks = $xpath->query(".//a[contains(@href,'/verein/') or contains(@href,'/startseite/verein/') or contains(@href,'/profil/verein/') ]", $row);
			if ($clubLinks) foreach ($clubLinks as $clubLink) {
				if ($clubLink instanceof DOMElement && preg_match('#/verein/(\\d+)#', (string) $clubLink->getAttribute('href'), $cm)) $clubIds[] = (int) $cm[1];
			}
			$clubIds = array_values(array_unique($clubIds));
			if (!count($clubIds)) continue;
			// The borrower is the enclosing club section.  It is intentionally 0 here;
			// the squad-sync caller supplies that already-known current club.
			$out[(int) $pm[1]] = array('tm_player_id' => (int) $pm[1], 'lender_tm_id' => (int) $clubIds[0], 'borrower_tm_id' => isset($clubIds[1]) ? (int) $clubIds[1] : 0, 'url' => (string) ($fetch['effective_url'] ?? $url));
		}
		return array_values($out);
	}

	/** @return array{parsed:array,header:array,colors:array,squad:array,source:string} */
	private static function fetchClubContextFromTransfermarktDataApi(array $parsed,bool $allowEmpty=false) {
		$clubId = isset($parsed['club_id']) ? (int) $parsed['club_id'] : 0;
		$metadata=self::fetchClubMetadataFromDataApi($clubId);
		$squad=self::fetchSquadFromTransfermarktDataApi($clubId,$parsed['season_id']??'');
		if (!$squad && !$allowEmpty) throw new InvalidArgumentException('Transfermarkt-Daten-API enthält keinen auswertbaren Kader.');
		return $metadata+['parsed'=>$parsed,'squad'=>$squad,'source'=>'transfermarkt-data-api'];
	}

    private static function fetchClubMetadataFromDataApi(int $clubId): array {
		$club = self::fetchTransfermarktDataApi('club/' . $clubId);
        if ((int)($club['id']??0)!==$clubId || empty($club['name'])) {
            throw new InvalidArgumentException('Transfermarkt-Datenquelle lieferte keinen eindeutigen Verein.');
        }
		$stadiumName = null;
		$stadiumCapacity = 0;
		try {
			$stadium = self::fetchTransfermarktDataApi('club/' . $clubId . '/stadium');
			$stadiumName = isset($stadium['name']) ? trim((string) $stadium['name']) : null;
			$stadiumCapacity = isset($stadium['capacity']) ? (int) $stadium['capacity'] : 0;
		} catch (\Throwable $e) {}
		$header = array(
			'name' => isset($club['name']) ? (string) $club['name'] : ('Verein ' . $clubId),
			'short_name'=>(string)($club['baseDetails']['abbreviation']??''),
			'league' => isset($club['baseDetails']['primaryCompetitionId']) ? (string) $club['baseDetails']['primaryCompetitionId'] : '',
            'league_code'=>(string)($club['baseDetails']['primaryCompetitionId']??''),
            'country'=>self::fetchTransfermarktApiCountryNames()[(int)($club['baseDetails']['countryId']??0)]??'',
			'logo_url' => isset($club['crestUrl']) ? (string) $club['crestUrl'] : null,
			'stadium_name' => $stadiumName,
			'stadium_capacity' => $stadiumCapacity,
		);
		return array(
			'header' => $header,
            'colors'=>['raw'=>null,'exact'=>true,'primary'=>$club['baseDetails']['superiorClub']['colors']['firstColor']??null,
                'secondary'=>$club['baseDetails']['superiorClub']['colors']['secondColor']??null],
            'metadata_sources'=>['colors'=>'Transfermarkt · Vereinsdaten'],
		);
	}

	private static function shouldTryTransfermarktFallback($statusCode) {
		$statusCode = (int) $statusCode;
		return $statusCode === 0
			|| in_array($statusCode, array(401, 403, 404, 405, 406, 408, 409, 418, 425, 429, 451), true)
			|| $statusCode >= 500;
	}

	/**
	 * Loads the real transfer path shown on a Transfermarkt player profile.
	 * This is read-only and does not create a WebSoccer transfer.
	 *
	 * @return array<int,array{season:string,date:string,ts:int,from_name:string,from_tm_id:int,to_name:string,to_tm_id:int,is_loan:bool,url:string}>
	 */
	public static function fetchPlayerTransferHistory($tmPlayerId, array $hints = array()) {
		$tmPlayerId = preg_replace('/\D+/', '', trim((string) $tmPlayerId));
		if ($tmPlayerId === '') return array();

		$profile = self::fetchPlayerProfileHtml($tmPlayerId, array_merge($hints, array('no_search' => true)));
		$profileUrl = trim((string) ($profile['effective_url'] ?? ''));
		if ($profileUrl === '') $profileUrl = 'https://www.transfermarkt.de/profil/spieler/' . $tmPlayerId;
		$transferUrl = preg_replace('#/profil/spieler/#', '/transfers/spieler/', $profileUrl);
		if ($transferUrl === $profileUrl) {
			$parts = @parse_url($profileUrl);
			$base = !empty($parts['scheme']) && !empty($parts['host']) ? $parts['scheme'] . '://' . $parts['host'] : 'https://www.transfermarkt.de';
			$transferUrl = rtrim($base, '/') . '/transfers/spieler/' . $tmPlayerId;
		}

		$fetch = self::fetchUrl($transferUrl, max(8, min(25, (int) ($hints['timeout'] ?? 16))));
		return self::parseDetailedTransferHistory((string) ($fetch['html'] ?? ''), (string) ($fetch['effective_url'] ?? $transferUrl));
	}

	/** @return array<int,array<string,mixed>> */
	private static function parseDetailedTransferHistory($html, $sourceUrl) {
		$html = (string) $html;
		if ($html === '') return array();
		$doc = new DOMDocument();
		@$doc->loadHTML('<?xml encoding="UTF-8">' . $html);
		$xpath = new DOMXPath($doc);
		$rows = $xpath->query("//table[contains(concat(' ',normalize-space(@class),' '),' items ')]//tbody/tr");
		if (!$rows || $rows->length < 1) $rows = $xpath->query("//table[contains(concat(' ',normalize-space(@class),' '),' items ')]//tr");
		$out = array();
		if (!$rows) return $out;

		foreach ($rows as $row) {
			$text = self::_normText($row->textContent);
			$cellTexts = array();
			$cells = $xpath->query('./td', $row);
			if ($cells) foreach ($cells as $cell) $cellTexts[] = self::_normText($cell->textContent);
			$dateText = implode(' ', $cellTexts);
			if (!preg_match('/(\d{2})\.(\d{2})\.(\d{4}|\d{2})/', $dateText, $dm)) continue;
			$year = (int) $dm[3];
			if ($year < 100) $year += $year >= 50 ? 1900 : 2000;
			$ts = (int) @mktime(0, 0, 0, (int) $dm[2], (int) $dm[1], $year);
			$clubs = array();
			$links = $xpath->query(".//a[contains(@href,'/verein/') or contains(@href,'/startseite/verein/') or contains(@href,'/profil/verein/') ]", $row);
			if ($links) foreach ($links as $link) {
				if (!($link instanceof DOMElement)) continue;
				$href = (string) $link->getAttribute('href');
				$name = self::_normText($link->getAttribute('title'));
				if ($name === '') $name = self::_normText($link->textContent);
				$id = 0;
				if (preg_match('#/verein/(\d+)#', $href, $im)) $id = (int) $im[1];
				if ($id < 1 && $name === '') continue;
				$key = $id > 0 ? 'id:' . $id : 'name:' . mb_strtolower($name, 'UTF-8');
				if (isset($clubs[$key])) continue;
				$clubs[$key] = array('id' => $id, 'name' => $name);
			}
			$clubs = array_values($clubs);
			if (count($clubs) < 2) continue;
			$season = '';
			if (preg_match('/(?:^|\D)(\d{2}\/\d{2}|\d{4}\/\d{2})(?:\D|$)/', $dateText, $sm)) $season = (string) $sm[1];
			$out[] = array(
				'season' => $season,
				'date' => sprintf('%02d.%02d.%04d', (int) $dm[1], (int) $dm[2], $year),
				'ts' => $ts,
				'from_name' => (string) $clubs[0]['name'],
				'from_tm_id' => (int) $clubs[0]['id'],
				'to_name' => (string) $clubs[1]['name'],
				'to_tm_id' => (int) $clubs[1]['id'],
				// TM labels temporary moves as "Leihe" (German) or "Loan" (international mirrors).
				'is_loan' => (bool) preg_match('/\\b(leihe|loan)\\b/ui', $text),
				'url' => (string) $sourceUrl,
			);
		}
		usort($out, function($a, $b) { return ((int) ($b['ts'] ?? 0)) <=> ((int) ($a['ts'] ?? 0)); });
		return $out;
	}

	/**
	 * Spielerprofil laden (mehrere TM-Domains, Mirror, optional Namenssuche).
	 *
	 * @param array<string,mixed> $hints vorname, nachname, kunstname
	 * @return array{html:string,effective_url:string,tm_player_id:string,error:string}
	 */
	public static function fetchPlayerProfileHtml($tmPlayerId, array $hints = array()) {
		$tmPlayerId = preg_replace('/\D+/', '', trim((string) $tmPlayerId));
		$timeout = max(8, min(22, (int) ($hints['timeout'] ?? 16)));
		$vorname = trim((string) ($hints['vorname'] ?? ''));
		$nachname = trim((string) ($hints['nachname'] ?? ''));
		$kunstname = trim((string) ($hints['kunstname'] ?? ''));
		$allowSearch = empty($hints['no_search']);
		$lastErr = '';

		if ($tmPlayerId !== '') {
			$bases = array('https://www.transfermarkt.de', 'https://www.transfermarkt.com', 'https://www.transfermarkt.co.uk');
			foreach ($bases as $base) {
				$url = rtrim($base, '/') . '/profil/spieler/' . $tmPlayerId;
				try {
					$fetch = self::fetchUrl($url, $timeout);
					$html = (string) ($fetch['html'] ?? '');
					if (self::isTmPlayerProfileHtml($html, $tmPlayerId)) {
						return array(
							'html' => $html,
							'effective_url' => (string) ($fetch['effective_url'] ?? $url),
							'tm_player_id' => $tmPlayerId,
							'error' => '',
						);
					}
				} catch (Throwable $e) {
					$lastErr = $e->getMessage();
				}
			}
		}

		if ($allowSearch) {
			$searchQueries = array();
			if (strlen($kunstname) >= 3) {
				$searchQueries[] = $kunstname;
			}
			if (strlen($vorname) >= 2 && strlen($nachname) >= 2) {
				$searchQueries[] = trim($vorname . ' ' . $nachname);
				$searchQueries[] = trim($nachname . ' ' . $vorname);
				$searchQueries[] = $nachname;
			} elseif (strlen($nachname) >= 3) {
				$searchQueries[] = $nachname;
			}
			foreach ($searchQueries as $searchName) {
				$resolved = self::resolveTmPlayerIdByName($searchName, $timeout);
				if ($resolved === '' || $resolved === $tmPlayerId) {
					continue;
				}
				$retry = self::fetchPlayerProfileHtml($resolved, array_merge($hints, array('no_search' => true)));
				if ((string) ($retry['html'] ?? '') !== '') {
					return $retry;
				}
			}
		}

		if ($lastErr === '') {
			$lastErr = 'TM profile not found';
		}
		return array('html' => '', 'effective_url' => '', 'tm_player_id' => $tmPlayerId, 'error' => $lastErr);
	}

	/**
	 * TM-Spieler-ID per Schnellsuche (erstes Profil-Treffer).
	 */
	public static function resolveTmPlayerIdByName($playerName, $timeoutSeconds = 16) {
		$playerName = trim((string) $playerName);
		if (strlen($playerName) < 3) {
			return '';
		}
		$bases = array('https://www.transfermarkt.de', 'https://www.transfermarkt.com', 'https://www.transfermarkt.co.uk');
		$candidateIds = array();
		foreach ($bases as $base) {
			$searchUrl = rtrim($base, '/') . '/schnellsuche/ergebnis/schnellsuche?query=' . rawurlencode($playerName);
			try {
				$fetch = self::fetchUrl($searchUrl, $timeoutSeconds);
				$html = (string) ($fetch['html'] ?? '');
				if (preg_match_all('#/profil/spieler/(\d+)#i', $html, $m)) {
					foreach ($m[1] as $pid) {
						$pid = preg_replace('/\D+/', '', (string) $pid);
						if ($pid !== '') {
							$candidateIds[$pid] = true;
						}
					}
				}
			} catch (Throwable $e) {
				// next host
			}
		}
		if (!count($candidateIds)) {
			return '';
		}
		$nameNeedle = mb_strtolower(preg_replace('/\s+/', ' ', $playerName), 'UTF-8');
		foreach (array_keys($candidateIds) as $pid) {
			try {
				$url = 'https://www.transfermarkt.de/profil/spieler/' . $pid;
				$profile = self::fetchUrl($url, max(8, min(14, (int) $timeoutSeconds)));
				$html = (string) ($profile['html'] ?? '');
				if (!self::isTmPlayerProfileHtml($html, $pid)) {
					continue;
				}
				if (preg_match('/<h1[^>]*>(.*?)<\/h1>/is', $html, $hm)) {
					$title = mb_strtolower(trim(strip_tags($hm[1])), 'UTF-8');
					$parts = preg_split('/\s+/', $nameNeedle);
					$hits = 0;
					foreach ($parts as $part) {
						if (strlen($part) >= 3 && strpos($title, $part) !== false) {
							$hits++;
						}
					}
					if ($hits >= 1) {
						return (string) $pid;
					}
				}
			} catch (Throwable $e) {
				// try next candidate
			}
		}
		return (string) array_key_first($candidateIds);
	}

	public static function isTmPlayerProfileHtml($html, $tmPlayerId = '') {
		$html = (string) $html;
		$tmPlayerId = preg_replace('/\D+/', '', (string) $tmPlayerId);
		if (strlen($html) < 600) {
			return false;
		}
		if (preg_match('/\b(404|Seite nicht gefunden|page not found|nicht gefunden)\b/i', $html)
			&& stripos($html, 'data-header') === false
			&& stripos($html, 'marktwert') === false) {
			return false;
		}
		if ($tmPlayerId !== '' && preg_match('#/profil/spieler/' . preg_quote($tmPlayerId, '#') . '(?![0-9])#i', $html)) {
			return true;
		}
		return (stripos($html, 'data-header') !== false)
			|| (stripos($html, 'marktwert') !== false)
			|| (stripos($html, 'spielerdaten') !== false);
	}

	private static function fetchViaJinaMirror($url, $timeoutSeconds = 20) {
		$mirrorUrls = self::buildJinaMirrorUrls($url);
		foreach ($mirrorUrls as $mirrorUrl) {
			$body = '';
			if (function_exists('curl_init')) {
				$r = self::fetchUrlAttempt($mirrorUrl, self::USER_AGENT, array(
					'Accept: text/plain,text/markdown;q=0.9,text/html;q=0.8,*/*;q=0.5',
					'Accept-Language: de-DE,de;q=0.9,en;q=0.8'
				), max(5, min(30, (int) $timeoutSeconds)));
				$ok = ($r['html'] !== false && (int) $r['code'] > 0 && (int) $r['code'] < 400);
				if ($ok) {
					$body = (string) $r['html'];
				}
			}
			if (!strlen(trim($body))) continue;
			if (stripos($body, 'Source URL:') !== false
				|| stripos($body, 'URL Source:') !== false
				|| stripos($body, 'Title:') !== false
				|| stripos($body, '## Kader') !== false
				|| preg_match('/^\s*#\s+/m', $body)) {
				return $body;
			}
		}
		return null;
	}

	/**
	 * @return array{html:string,effective_url:string}|null
	 */
    private static function fetchViaStreamContext($url, $timeoutSeconds = 18) {
        $result = self::fetchUrlAttempt($url, self::USER_AGENT, ['Accept: text/html,text/plain,*/*;q=0.5'], $timeoutSeconds);
        return $result['html'] === false ? null : $result;
    }

	/**
	 * @return array{name:string,league:string,logo_url:?string,stadium_name:?string,stadium_capacity:int}
	 */
	public static function parseClubHeader($html,int $clubId=0) {
		$html = (string) $html;

		$doc = new DOMDocument();
		@$doc->loadHTML('<?xml encoding="UTF-8">' . $html,LIBXML_NONET);
		$xpath = new DOMXPath($doc);

		$name = '';
		$nodes = $xpath->query("//h1[contains(@class,'data-header__headline') or contains(@class,'data-header__headline-wrapper')]");
		if ($nodes->length) {
			$name = self::_normText($nodes->item(0)->textContent);
		}
		if (!strlen($name)) {
			$nodes = $xpath->query("//strong[contains(@class,'data-header__headline') or contains(@class,'data-header__headline-wrapper')]");
			if ($nodes->length) {
				$name = self::_normText($nodes->item(0)->textContent);
			}
		}
		if (!strlen($name)) {
			$name = self::parseClubNameFromText($html);
		}
		if (!strlen($name) && preg_match('/<meta[^>]+property=["\']og:title["\'][^>]+content=["\']([^"\']+)/i', $html, $m)) {
			$name = self::cleanTmOgTitleName($m[1]);
		}
		if (!strlen($name) && preg_match('/<title[^>]*>([^<]+)<\/title>/i', $html, $m)) {
			$name = self::cleanTmOgTitleName($m[1]);
		}
		if (!strlen($name)) {
			throw new Exception(getMessage('transfermarkt_import_err_parse_club'));
		}
		$name = self::cleanTmOgTitleName($name);

		$league = '';
		$ln = $xpath->query("//span[contains(@class,'data-header__club')]//a");
		if ($ln->length) {
			$league = self::_normText($ln->item(0)->textContent);
		}
		if (!strlen($league)) {
			$ln = $xpath->query("//a[contains(@class,'data-header__box__club-link') or contains(@href,'/startseite/wettbewerb/')]");
			if ($ln->length) {
				$league = self::_normText($ln->item(0)->textContent);
			}
		}
		if (!strlen($league)) {
			$league = self::parseLeagueFromText((string) $html);
		}

        $country='';
        $leagueCode='';
        $leagueLink=$xpath->query("//span[contains(@class,'data-header__club')]//a[contains(@href,'/wettbewerb/')]")->item(0)
            ??$xpath->query("//header//a[contains(@href,'/startseite/wettbewerb/')] | //div[contains(@class,'data-header')]//a[contains(@href,'/startseite/wettbewerb/')]")->item(0);
        if ($leagueLink instanceof DOMElement && preg_match('~/wettbewerb/([A-Z0-9]+)(?:/|$)~i',$leagueLink->getAttribute('href'),$competition)) {
            $leagueCode=strtoupper($competition[1]);
            $flag=$xpath->query("//div[contains(@class,'data-header__club-info')]//a[contains(@href,'/wettbewerb/$leagueCode')]/img[contains(@data-src,'/flagge/') or contains(@src,'/flagge/')]")->item(0);
            if ($flag instanceof DOMElement) $country=self::_normText($flag->getAttribute('title')?:$flag->getAttribute('alt'));
        }

		$logoUrl = null;
		$prof = $xpath->query("//div[contains(@class,'data-header__profile-container')]//img");
		if ($prof->length) {
			$img = $prof->item(0);
			if ($img instanceof DOMElement) {
				$logoUrl = $img->getAttribute('src');
				if (!strlen($logoUrl) || strpos($logoUrl, 'data:') === 0) {
					$logoUrl = $img->getAttribute('data-src');
				}
			}
		}
		if (!$logoUrl) {
			$prof = $xpath->query("//img[contains(@src,'/images/wappen/head/') or contains(@data-src,'/images/wappen/head/')]");
			if ($prof->length) {
				$img = $prof->item(0);
				if ($img instanceof DOMElement) {
					$logoUrl = $img->getAttribute('src');
					if (!strlen($logoUrl) || strpos($logoUrl, 'data:') === 0) {
						$logoUrl = $img->getAttribute('data-src');
					}
				}
			}
		}
		if (!$logoUrl && preg_match('/!\[[^\]]*\]\((https?:\/\/[^)\s]+\/images\/wappen\/head\/[^)\s]+)\)/iu', $html, $lm)) {
			$logoUrl = $lm[1];
		}
		if ($logoUrl && strpos($logoUrl, '//') === 0) {
			$logoUrl = 'https:' . $logoUrl;
		}
        if ($clubId && !ClubImportMetadataService::crest((string)$logoUrl,$clubId)) {
            $logoUrl=null;
            foreach ($xpath->query("//meta[@property='og:image'] | //img[contains(@src,'/wappen/') or contains(@data-src,'/wappen/') or contains(@srcset,'/wappen/')]") as $asset) {
                $srcset=preg_split('/[\s,]+/',trim($asset->getAttribute('srcset')),-1,PREG_SPLIT_NO_EMPTY);
                foreach (array_merge([$asset->getAttribute('content'),$asset->getAttribute('src'),$asset->getAttribute('data-src')],$srcset) as $candidate) {
                    if ($valid=ClubImportMetadataService::crest($candidate,$clubId)) { $logoUrl=$valid; break 2; }
                }
            }
        }

		$stadiumName = null;
		$capacity = 0;
		$stLinks = $xpath->query("//a[contains(@href,'/stadion/verein/') or contains(@href,'/stadium/verein/')]");
		if ($stLinks->length) {
			$stadiumName = self::_normText($stLinks->item(0)->textContent);
			$parent = $stLinks->item(0)->parentNode;
			if ($parent) {
				$t = self::_normText($parent->textContent);
				if (preg_match('/([\d\.]+)\s*Plätze/u', $t, $mm)) {
					$capacity = (int) str_replace('.', '', $mm[1]);
				}
			}
		}
        $short='';
        $metadataLabels=[
            'kurzname'=>'short','abkürzung'=>'short','club abbreviation'=>'short','short name'=>'short',
            'stadion'=>'stadium','stadium'=>'stadium','stadionname'=>'stadium',
            'stadionkapazität'=>'capacity','kapazität'=>'capacity','capacity'=>'capacity','fassungsvermögen'=>'capacity',
            'land'=>'country','country'=>'country',
        ];
        foreach ($xpath->query("//tr/*[self::th or self::td][following-sibling::*[1]] | //dt[following-sibling::dd[1]]") as $cell) {
            $label=$metadataLabels[mb_strtolower(rtrim(self::_normText($cell->textContent),': '))]??'';
            if (!$label) continue;
            $value=$xpath->query('following-sibling::*[1]',$cell)->item(0);
            $text=self::_normText($value->textContent);
            if ($label==='short' && $short==='' && preg_match('/^[\p{L}\p{N} .-]{2,5}$/uD',$text)) $short=$text;
            if ($label==='stadium' && !$stadiumName && $text!=='' && mb_strlen($text)<=100) $stadiumName=$text;
            if ($label==='capacity' && !$capacity && preg_match('/^([\d.,\s]+)\s*(?:Plätze|seats)?$/iuD',$text,$cap)) {
                $capacity=(int)preg_replace('/\D/','',$cap[1]);
            }
            if ($label==='country' && $country==='') {
                $flag=$xpath->query('.//img[@alt or @title]',$value)->item(0);
                $country=$flag?self::_normText($flag->getAttribute('title')?:$flag->getAttribute('alt')):$text;
            }
        }
		if (!$stadiumName || $capacity < 1) {
			$st = self::parseStadiumFromText((string) $html);
			if (!$stadiumName && strlen($st['name'])) {
				$stadiumName = $st['name'];
			}
			if ($capacity < 1 && (int) $st['capacity'] > 0) {
				$capacity = (int) $st['capacity'];
			}
		}

		return array(
			'name' => $name,
            'short_name'=>$short,
			'league' => $league,
            'league_code'=>$leagueCode,
            'country'=>$country,
			'logo_url' => $logoUrl,
			'stadium_name' => $stadiumName,
			'stadium_capacity' => $capacity,
		);
	}

	/**
	 * @return array<int,array{
	 *   tm_player_id:string,
	 *   full_name:string,
	 *   position_main_code:string,
	 *   position_second_code:?string,
	 *   position_third_code:?string,
	 *   position_group:string,
	 *   birthday:?string,
	 *   age:?int,
	 *   nation:?string,
	 *   marktwert_eur:int,
	 *   portrait_url:?string,
	 *   groesse:?int,
	 *   starker_fuss:?string
	 * }>
	 */
	public static function parseSquadFromStartseite($html) {
		$doc = new DOMDocument();
		@$doc->loadHTML('<?xml encoding="UTF-8">' . $html);
		$xpath = new DOMXPath($doc);
		$rows = $xpath->query("//table[contains(concat(' ',normalize-space(@class),' '),' items ')][not(ancestor::table)]/*[self::tbody]/tr | //table[contains(concat(' ',normalize-space(@class),' '),' items ')][not(ancestor::table)]/tr");
		$out = array();
        $columnMaps=[];
		for ($i = 0; $i < $rows->length; $i++) {
			$row = $rows->item($i);
			$link = $xpath->query(".//td[contains(@class,'posrela')]//a[contains(@href,'profil/spieler')]", $row)->item(0);
			if (!$link) {
				continue;
			}
			$href = $link->getAttribute('href');
			if (!preg_match('#/spieler/(\d+)#', $href, $pm)) {
				continue;
			}
			$tmPlayerId = $pm[1];
			$profileHref = $href;
			$nameHtml = $doc->saveHTML($link);
			$fullName = self::_normText(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($nameHtml), ENT_QUOTES, 'UTF-8')));

			$posMainCode = 'ZM';
			$posSecondCode = null;
			$posThirdCode = null;
			$posGroup = 'Mittelfeld';

			// Robust: Positionen werden direkt aus dem gesamten Positionsfeld extrahiert.
			// So bekommen wir z.B. "Linker Verteidiger" + "Defensives Mittelfeld" als 2 Nebenpositionen.
			$posCell = $xpath->query(".//td[contains(@class,'posrela')]", $row)->item(0);
			$posText = $posCell instanceof DOMElement ? self::_normText($posCell->textContent) : '';
			$posMains = self::extractMainPositionsFromTransfermarktText($posText, 3);
			if (isset($posMains[0])) {
				$posMainCode = $posMains[0];
			}
			if (isset($posMains[1])) {
				$posSecondCode = $posMains[1];
			}
			if (isset($posMains[2])) {
				$posThirdCode = $posMains[2];
			}

			// Map main-code to group label
			if ($posMainCode === 'T') {
				$posGroup = 'Torwart';
			} elseif (in_array($posMainCode, array('LV', 'IV', 'RV'), true)) {
				$posGroup = 'Abwehr';
			} elseif (in_array($posMainCode, array('LM', 'DM', 'ZM', 'OM', 'RM'), true)) {
				$posGroup = 'Mittelfeld';
			} else {
				$posGroup = 'Sturm';
			}

			$birthday = null;
			$age = null;
			$nation = null;
			$nations = array();
			$mwText = '';
			$groesse = null;
			$starkerFuss = null;
			$shirtNumber = 0;

			$tds = $xpath->query("./td", $row);
            $table=$row->parentNode->nodeName==='tbody'?$row->parentNode->parentNode:$row->parentNode;
            $tablePath=$table->getNodePath();
            if (!isset($columnMaps[$tablePath])) {
                $columnMaps[$tablePath]=[];
                foreach ($xpath->query('./thead/tr[1]/th',$table) as $index=>$header) {
                    $label=mb_strtolower(self::_normText($header->textContent),'UTF-8');
                    $sort=$xpath->evaluate('string(./a/@href)',$header);
                    if (stripos($sort,'dateOfBirth')!==false || preg_match('/^(?:geb(?:\.|urtsdatum)|date of birth|birth date|fecha de nacimiento|date de naissance|data di nascita|data de nascimento|geboortedatum|data urodzenia|doğum tarihi)/u',$label)) {
                        $columnMaps[$tablePath]['birthday']=$index;
                    } elseif (str_contains($sort,'contractEnd') || preg_match('/^(?:vertrag|contract|contrat|contratto|contrato)/u',$label)) {
                        $columnMaps[$tablePath]['contract']=$index;
                    }
                }
            }
            $columns=$columnMaps[$tablePath];
            $dateCell=isset($columns['birthday'])?$tds->item($columns['birthday']):null;
            $candidate=$dateCell?self::_normText($dateCell->textContent):'';
            if ($dateCell) {
                $structured=$xpath->evaluate('string((.//time[@datetime]|.//*[@itemprop="birthDate"][@content])[1]/@datetime | (.//*[@itemprop="birthDate"][@content])[1]/@content)',$dateCell);
                if (self::normalizeImportedBirthday($structured)) $candidate=$structured;
            }
            if (!$dateCell && !$xpath->query('./thead/tr/th',$table)->length && $tds->item(2)) {
                $legacyText=self::_normText($tds->item(2)->textContent);
                if (preg_match('/\(\d{1,2}\)$/D',$legacyText)) $candidate=$legacyText;
            }
            $birthday=self::normalizeImportedBirthday($candidate);
            $age=$birthday?self::ageFromBirthday($birthday):null;
            $contractCell=isset($columns['contract'])?$tds->item($columns['contract']):null;
            $contractEnd=$contractCell?self::normalizeImportedBirthday(self::_normText($contractCell->textContent),true):null;
            $loanNote=$xpath->evaluate('string(./td[contains(@class,"posrela")]//a[starts-with(@title,"Leihspieler von:") or starts-with(@title,"On loan from:")]/@title)',$row);
			$numberCell = $xpath->query(".//td[contains(@class,'rueckennummer') or contains(@class,'rn_nummer') or contains(@class,'nummer')]", $row)->item(0);
			if ($numberCell instanceof DOMElement && preg_match('/\b(\d{1,2})\b/', self::_normText($numberCell->textContent), $snm)) {
				$shirtNumber = max(1, min(99, (int) $snm[1]));
			} elseif ($tds->length && preg_match('/^(\d{1,2})$/', self::_normText($tds->item(0)->textContent), $snm)) {
				$shirtNumber = max(1, min(99, (int) $snm[1]));
			}
			for ($ti = 0; $ti < $tds->length; $ti++) {
				$td = $tds->item($ti);
				$txt = self::_normText($td->textContent);

				// Nation: Flaggen-Imgs (can be multiple).
				// Be robust: sometimes TM uses different class names; rely on src patterns too.
				$natImgs = $xpath->query(".//img[contains(@class,'flaggenrahmen') or contains(@src,'flaggen') or contains(@src,'flags')]", $td);
				if ($natImgs && $natImgs->length) {
					for ($ni = 0; $ni < $natImgs->length; $ni++) {
						$natImg = $natImgs->item($ni);
						if (!($natImg instanceof DOMElement)) continue;
						$nat = $natImg->getAttribute('title');
						if (!strlen($nat)) {
							$nat = $natImg->getAttribute('alt');
						}
						$nat = self::_normText($nat);
						if (strlen($nat) && !in_array($nat, $nations, true)) {
							$nations[] = $nat;
						}
					}
					if (!$nation && isset($nations[0])) {
						$nation = $nations[0];
					}
				}

				// Marktwert: Link mit marktwertverlauf
				$mwA = $xpath->query(".//a[contains(@href,'marktwertverlauf')]", $td)->item(0);
				if ($mwA && !strlen($mwText)) {
					$mwText = self::_normText($mwA->textContent);
				}

				// Größe: "1,89m" oder "189 cm"
				if (preg_match('/^(\d{1,2})[,\.](\d{2})\s*m$/u', $txt, $gm)) {
					$g = (int) round(((int) $gm[1] + (int) $gm[2] / 100) * 100);
					if ($g >= 140 && $g <= 220) {
						$groesse = $g;
					}
				} elseif (preg_match('/^(\d{2,3})\s*cm$/u', $txt, $gm)) {
					$g = (int) $gm[1];
					if ($g >= 140 && $g <= 220) {
						$groesse = $g;
					}
				}

				// Starker Fuß: "rechts", "links", "beidfüßig"
				$txtLower = function_exists('mb_strtolower') ? mb_strtolower($txt, 'UTF-8') : strtolower($txt);
				if (stripos($txt, 'Beidfüßig') !== false || stripos($txt, 'Both') !== false || stripos($txt, 'beidfüßig') !== false || stripos($txt, 'beide') !== false) {
					$starkerFuss = 'beidfuessig';
				} elseif ($txtLower === 'rechts' || stripos($txt, 'Right') !== false) {
					$starkerFuss = 'rechts';
				} elseif ($txtLower === 'links' || stripos($txt, 'Left') !== false) {
					$starkerFuss = 'links';
				}
			}

			$marktwert = self::parseMarketValueDe($mwText);

			// Kompakt-Ansicht: Alter in Spalte 2 (U19: 14–20+). Früher nur >=16 → Jugendliche oft ohne Alter.
			if ($age === null && $tds->length >= 3) {
				$ageTxt = self::_normText($tds->item(2)->textContent);
				if (preg_match('/^(\d{1,2})$/', $ageTxt, $am) && (int) $am[1] >= 14 && (int) $am[1] <= 50) {
					$age = (int) $am[1];
				}
			}
			if ($age === null && $birthday) {
				$computedAge = self::ageFromBirthday($birthday);
				if ($computedAge !== null && $computedAge > 0) {
					$age = $computedAge;
				}
			}
			if (!strlen($mwText) && $tds->length >= 5) {
				for ($mi = 4; $mi < $tds->length; $mi++) {
					$mwA = $xpath->query(".//a[contains(@href,'marktwertverlauf')]", $tds->item($mi))->item(0);
					if ($mwA) {
						$mwText = self::_normText($mwA->textContent);
						break;
					}
				}
				$marktwert = self::parseMarketValueDe($mwText);
			}

			$portraitUrl = self::portraitFromElements($xpath->query(".//img | .//picture/source", $row), (int)$tmPlayerId);

			$out[] = array(
				'tm_player_id' => $tmPlayerId,
				'full_name' => $fullName,
				'profile_href' => $profileHref,
				'position_main_code' => $posMainCode,
				'position_second_code' => $posSecondCode,
				'position_third_code' => $posThirdCode,
				'position_group' => $posGroup,
				'birthday' => $birthday,
                'transfermarkt_contract_end'=>$contractEnd,
                'transfermarkt_loan_note'=>$loanNote,
				'age' => $age,
				'nation' => $nation ? self::_truncate($nation, 30) : null,
				'nations' => $nations,
				'marktwert_eur' => $marktwert,
				'portrait_url' => $portraitUrl,
				'groesse' => $groesse,
				'starker_fuss' => $starkerFuss,
				'number' => $shirtNumber,
			);
		}
		if (!count($out)) {
			$out = self::parseSquadFromText((string) $html);
		}
		if (!count($out)) {
			$out = self::parseSquadFromCompactLayout((string) $html);
		}
		return $out;
	}

	private static function parseClubNameFromText($text) {
		$t = (string) $text;
		if (preg_match('/^\s*Title:\s*(.+?)\s*$/mi', $t, $m)) {
			return self::cleanTmOgTitleName($m[1]);
		}
		if (preg_match('/^\s*#\s+(.+?)\s*$/m', $t, $m)) {
			return self::cleanTmOgTitleName($m[1]);
		}
		if (preg_match('/^(.+?)\s*-\s*(?:Vereinsprofil|Kader\b)/mi', $t, $m)) {
			return self::_normText($m[1]);
		}
		if (preg_match('/##\s*Kader\s+(.+?)\s*$/m', $t, $m)) {
			return self::_normText($m[1]);
		}
		return '';
	}

	private static function parseLeagueFromText($text) {
		$t = (string) $text;
		if (preg_match('/Tabellenausschnitt\s+([^\d|]+?)\s+\d{2}\/\d{2}/u', $t, $m)) {
			return self::_normText($m[1]);
		}
		if (preg_match('/^\s*([^\n]+?)\s+\*\*Ligahöhe:/m', $t, $m)) {
			return self::_normText($m[1]);
		}
		return '';
	}

	/**
	 * @return array{name:string,capacity:int}
	 */
	private static function parseStadiumFromText($text) {
		$t = (string) $text;
		$name = '';
		$cap = 0;
		if (preg_match('/Stadion:\s*\[([^\]]+)\]\([^)]+\)\s*([\d\.\,]+)\s*Plätze/iu', $t, $m)) {
			$name = self::_normText($m[1]);
			$cap = (int) str_replace(array('.', ','), '', $m[2]);
		} elseif (preg_match('/Stadion:\s*([^\n]+?)\s+([\d\.\,]+)\s*Plätze/iu', $t, $m)) {
			$rawName = preg_replace('/!\[[^\]]*\]\([^)]+\)/u', '', (string) $m[1]);
			$rawName = preg_replace('/\[([^\]]+)\]\([^)]+\)/u', '$1', (string) $rawName);
			$name = self::_normText($rawName);
			$cap = (int) str_replace(array('.', ','), '', $m[2]);
		}
		return array('name' => $name, 'capacity' => $cap);
	}

	private static function cleanTmMarkdownAltText($text) {
		$text = self::_normText($text);
		$text = preg_replace('/^Image\s+\d+\s*:\s*/iu', '', $text);
		$text = preg_replace('/^Image\s+\d+\s*$/iu', '', $text);
		return self::_normText($text);
	}

	private static function cleanTmMarkdownLinkLabel($text) {
		$text = preg_replace_callback('/!\[([^\]]*)\]\([^)]+\)/u', function($m) {
			return ' ' . self::cleanTmMarkdownAltText($m[1]) . ' ';
		}, (string) $text);
		$text = preg_replace('/\[([^\]]+)\]\([^)]+\)/u', '$1', (string) $text);
		return self::_normText($text);
	}

	private static function extractTransfermarktMainSquadTextSegment($text) {
		$t = (string) $text;
		if (!strlen($t)) {
			return '';
		}
		if (!preg_match('/^##\s*Kader\b.*$/miu', $t, $sm, PREG_OFFSET_CAPTURE)) {
			return $t;
		}
		$start = (int) $sm[0][1];
		$tail = substr($t, $start);
		$end = strlen($tail);
		$endPatterns = array(
			'/^\[Der Kader im Detail\]/miu',
			'/^Transfermarkt Videos\b/miu',
			'/^##\s*Top-Zugänge\b/miu',
			'/^##\s*Top-Abgänge\b/miu',
			'/^Trainer\s*:/miu',
			'/^Aktuelle Gerüchte\b/miu',
			'/^\|\s*Spieler\/Position\s*\|\s*Verein\s*\|\s*Ablöse\s*\|/miu',
		);
		foreach ($endPatterns as $re) {
			if (preg_match($re, $tail, $em, PREG_OFFSET_CAPTURE)) {
				$pos = (int) $em[0][1];
				if ($pos > 0 && $pos < $end) {
					$end = $pos;
				}
			}
		}
		return substr($tail, 0, $end);
	}

	private static function parseSquadFromText($text) {
		$text = self::extractTransfermarktMainSquadTextSegment($text);
		$lines = preg_split('/\r\n|\n|\r/', (string) $text);
		if (!is_array($lines)) {
			return array();
		}
		$out = array();
		$seenIds = array();
		foreach ($lines as $line) {
			$line = trim((string) $line);
			if (!strlen($line) || strpos($line, '/profil/spieler/') === false) {
				continue;
			}
			if (!preg_match('#\[\s*([^\]]+?)\s*\]\(([^)]*/profil/spieler/(\d+))\)#u', $line, $nm)) {
				continue;
			}
			$fullName = self::cleanTmMarkdownLinkLabel($nm[1]);
			$profileHref = $nm[2];
			$tmPlayerId = $nm[3];
			if (isset($seenIds[$tmPlayerId])) {
				continue;
			}
			$portraitUrl = null;
			$shirtNumber = 0;
			if (preg_match('/^\s*\|\s*(\d{1,2})\s*\|/u', $line, $shirtMatch)) {
				$shirtNumber = max(1, min(99, (int) $shirtMatch[1]));
			}
			if (preg_match('/!\[[^\]]*\]\((https?:\/\/[^)\s]+\/portrait\/[^)\s]+)\)/iu', $line, $pic)) {
				$portraitUrl = $pic[1];
			}
			$posText = '';
			if (preg_match('#/profil/spieler/\d+\)\s*([^|]+?)\s*\|#u', $line, $pm)) {
				$posText = self::_normText($pm[1]);
			}
			$posMains = self::extractMainPositionsFromTransfermarktText($posText, 3);
			$posMainCode = isset($posMains[0]) ? $posMains[0] : 'ZM';
			$posSecondCode = isset($posMains[1]) ? $posMains[1] : null;
			$posThirdCode = isset($posMains[2]) ? $posMains[2] : null;
			$posGroup = 'Mittelfeld';
			if ($posMainCode === 'T') {
				$posGroup = 'Torwart';
			} elseif (in_array($posMainCode, array('LV', 'IV', 'RV'), true)) {
				$posGroup = 'Abwehr';
			} elseif (in_array($posMainCode, array('LS', 'MS', 'RS'), true)) {
				$posGroup = 'Sturm';
			}

			$birthday = null;
			$age = null;
			// In the text rendition the birth date follows the player-name cell.
			if (preg_match('~/profil/spieler/\d+\)[^|]*\|([^|]+)\|~u',$line,$birthCell)) {
				$birthday=self::normalizeImportedBirthday(self::_normText($birthCell[1]));
				$age=$birthday?self::ageFromBirthday($birthday):null;
			}
			$groesse = null;
			if (preg_match('/\|\s*(\d{1,2})[,\.](\d{2})\s*m\s*\|/u', $line, $heightMatch)) {
				$heightCm = ((int) $heightMatch[1] * 100) + (int) $heightMatch[2];
				if ($heightCm >= 140 && $heightCm <= 220) {
					$groesse = $heightCm;
				}
			} elseif (preg_match('/\|\s*(\d{2,3})\s*cm\s*\|/iu', $line, $heightMatch)) {
				$heightCm = (int) $heightMatch[1];
				if ($heightCm >= 140 && $heightCm <= 220) {
					$groesse = $heightCm;
				}
			}
			$starkerFuss = null;
			if (preg_match('/\|\s*(beidfüßig|beidfuessig|both|rechts|right|links|left)\s*\|/iu', $line, $footMatch)) {
				$footLower = function_exists('mb_strtolower') ? mb_strtolower($footMatch[1], 'UTF-8') : strtolower($footMatch[1]);
				if (strpos($footLower, 'beid') !== false || strpos($footLower, 'both') !== false) {
					$starkerFuss = 'beidfuessig';
				} elseif (strpos($footLower, 'links') !== false || strpos($footLower, 'left') !== false) {
					$starkerFuss = 'links';
				} elseif (strpos($footLower, 'rechts') !== false || strpos($footLower, 'right') !== false) {
					$starkerFuss = 'rechts';
				}
			}
			$nations = array();
			if (preg_match_all('/!\[([^\]]*)\]\((https?:\/\/[^)]*(?:\/images\/flagge\/|\/flagge\/)[^)]*)\)/iu', $line, $flagMatches, PREG_SET_ORDER)) {
				foreach ($flagMatches as $flagMatch) {
					$nationCandidate = self::cleanTmMarkdownAltText($flagMatch[1]);
					if (strlen($nationCandidate) && !in_array($nationCandidate, $nations, true)) {
						$nations[] = $nationCandidate;
					}
				}
			}
			$nation = count($nations) ? $nations[0] : null;
			$mwText = '';
			if (preg_match('#\[\s*([^\]]*€)\s*\]\([^)]*marktwertverlauf#u', $line, $mw)) {
				$mwText = self::_normText($mw[1]);
			}
			if ($birthday === null && !strlen($mwText) && !$portraitUrl) {
				continue;
			}
			$marktwert = self::parseMarketValueDe($mwText);
			$seenIds[$tmPlayerId] = true;

			$out[] = array(
				'tm_player_id' => $tmPlayerId,
				'full_name' => $fullName,
				'profile_href' => $profileHref,
				'position_main_code' => $posMainCode,
				'position_second_code' => $posSecondCode,
				'position_third_code' => $posThirdCode,
				'position_group' => $posGroup,
				'birthday' => $birthday,
				'age' => $age,
				'nation' => $nation,
				'nations' => $nations,
				'marktwert_eur' => $marktwert,
				'portrait_url' => $portraitUrl,
				'groesse' => $groesse,
				'starker_fuss' => $starkerFuss,
				'number' => $shirtNumber
			);
		}
		return $out;
	}

	private static function hasExtendedSquadBiographicalColumns($html) {
		$html = (string) $html;
		if ($html === '') {
			return false;
		}
		// A normal club start page also contains links with "/kader/" and
		// "/plus/1". Only the actual extended squad table has both sort columns.
		$hasHeight = stripos($html, 'sort/size') !== false
			|| preg_match('/<th[^>]*>[\s\S]{0,300}?(?:Größe|Height)[\s\S]{0,100}?<\/th>/iu', $html);
		$hasFoot = stripos($html, 'sort/foot') !== false
			|| preg_match('/<th[^>]*>[\s\S]{0,300}?(?:Fuß|Foot)[\s\S]{0,100}?<\/th>/iu', $html);
		return (bool) ($hasHeight && $hasFoot);
	}

	public static function parseMarketValueDe($text) {
		$text = trim($text);
		if (!strlen($text)) {
			return 0;
		}
		if (preg_match('/([\d.,]+)\s*Mio/u', $text, $m)) {
			$num = str_replace('.', '', $m[1]);
			$num = str_replace(',', '.', $num);
			return (int) round((float) $num * 1000000);
		}
		if (preg_match('/([\d.,]+)\s*Tsd/u', $text, $m)) {
			$num = str_replace('.', '', $m[1]);
			$num = str_replace(',', '.', $num);
			return (int) round((float) $num * 1000);
		}
		$clean = preg_replace('/[^\d]/', '', $text);
		if (strlen($clean) > 0) {
			return (int) $clean;
		}
		return 0;
	}

	/**
	 * @return array{main:string,group:string}
	 */
	public static function mapPosition($positionDe) {
		$t = trim($positionDe);
		$key = function_exists('mb_strtolower') ? mb_strtolower($t, 'UTF-8') : strtolower($t);
		if (isset(self::$POSITION_MAP[$key])) {
			return self::$POSITION_MAP[$key];
		}
		return array('main' => 'ZM', 'group' => 'Mittelfeld');
	}

	/**
	 * Mappt nur, wenn die Position bekannt ist.
	 *
	 * @return array{main:string,group:string}|NULL
	 */
	private static function mapPositionOrNull($positionDe) {
		$t = trim((string) $positionDe);
		if (!strlen($t)) {
			return null;
		}
		$key = function_exists('mb_strtolower') ? mb_strtolower($t, 'UTF-8') : strtolower($t);
		if (isset(self::$POSITION_MAP[$key])) {
			return self::$POSITION_MAP[$key];
		}
		return null;
	}

	/**
	 * Extracts up to $limit position main-codes (T,LV,...) from a free-text
	 * Transfermarkt "Nebenposition" cell.
	 *
	 * Example: "Linker Verteidiger Defensives Mittelfeld" => ["LV", "DM"].
	 *
	 * @return array<int,string>
	 */
	public static function extractMainPositionsFromTransfermarktText($text, $limit) {
		$t = trim((string) $text);
		if (!strlen($t) || $limit < 1) {
			return array();
		}

		$lower = function_exists('mb_strtolower') ? mb_strtolower($t, 'UTF-8') : strtolower($t);

		$found = array();
		foreach (self::$POSITION_MAP as $deKey => $map) {
			$pos = stripos($lower, $deKey);
			if ($pos !== false) {
				$found[] = array('pos' => $pos, 'main' => $map['main']);
			}
		}

		if (!count($found)) {
			return array();
		}

		usort($found, function($a, $b) {
			if ($a['pos'] == $b['pos']) return 0;
			return ($a['pos'] < $b['pos']) ? -1 : 1;
		});

		$out = array();
		foreach ($found as $f) {
			if (!in_array($f['main'], $out, true)) {
				$out[] = $f['main'];
				if (count($out) >= $limit) {
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * Parses Transfermarkt player profile HTML and extracts up to 2 secondary positions
	 * from the "Nebenposition" section.
	 *
	 * @return array<int,string> array of main position codes (LV, DM, ...)
	 */
	private static function extractSecondaryPositionsFromProfileHtml($html, $limit = 2) {
        $html=preg_replace('~<(script|style)\b[^>]*>.*?</\1>~is',' ',$html);
        $text=self::_normText(preg_replace('~<[^>]+>~',' ',$html));
        if ($limit<1 || !preg_match('~(?:Nebenposition(?:en)?|Other positions?|Secondary positions?)\s*:\s*(.*?)(?=\s*(?:Marktwert|Market value|Fuß|Foot|Größe|Height|Im Team seit|Joined|Vertrag bis|Contract|Spielerdaten|Player data|Social Media|$))~iu',$text,$match)) return [];
        return self::extractMainPositionsFromTransfermarktText($match[1],(int)$limit);
	}

	/**
	 * Öffentliche Variante: Nebenpositionen (Hauptpositions-Codes) aus Spielerprofil-HTML.
	 *
	 * @param string $html
	 * @param int $limit max. Anzahl Codes
	 * @return array<int,string>
	 */
	public static function extractSecondaryMainPositionsFromPlayerProfileHtml($html, $limit = 2) {
		return self::extractSecondaryPositionsFromProfileHtml((string) $html, (int) $limit);
	}

	/**
	 * Jugend-TM-Profil: Haupt-/Nebenposition (Codes), Gruppe, Staatsangehörigkeit, starker Fuß.
	 * Ergänzt die grobe Header-Zeile „Position: Mittelfeld“ um die Detailposition-Zeile im Fließtext.
	 *
	 * @param string $html Rohes Profil-HTML
	 * @return array{position:string,position_main:string,position_second:string,position_third:string,nation:string,starker_fuss:string}
	 */
	public static function parseYouthTmProfileBundleFromHtml($html) {
		$out = array(
			'position' => '',
			'position_main' => '',
			'position_second' => '',
			'position_third' => '',
			'nation' => '',
			'starker_fuss' => '',
		);
		$html = (string) $html;
		if ($html === '') {
			return $out;
		}
		$txt = self::_normText(preg_replace('~<[^>]+>~',' ',$html));
		if (!strlen($txt)) {
			return $out;
		}
		$hauptSeg = '';
		if (preg_match('/(?:Hauptposition|Main\s+position)\s*:\s*(.+?)(?=\s*(?:(?:Nebenposition|Secondary\s+position)\s*:|Marktwert|Current\s+market\s+value|Daten\s+und\s+Fakten|Facts\s+and\s+data|$))/isu', $txt, $m)) {
			$hauptSeg = trim((string) $m[1]);
		} elseif (preg_match('/Detailposition\s*(?:Hauptposition\s*:\s*)?(.+?)(?=\s*(?:Nebenposition|Secondary\s+position)\s*:|Fuß|Foot|Größe|Height|$)/isu', $txt, $m)) {
			$hauptSeg = trim((string) $m[1]);
		}
		if (strlen($hauptSeg)) {
			$codes = self::extractMainPositionsFromTransfermarktText($hauptSeg, 1);
			if (isset($codes[0]) && strlen($codes[0])) {
				$out['position_main'] = $codes[0];
				$pm = $codes[0];
				if ($pm === 'T') {
					$out['position'] = 'Torwart';
				} elseif (in_array($pm, array('LV', 'IV', 'RV'), true)) {
					$out['position'] = 'Abwehr';
				} elseif (in_array($pm, array('LS', 'RS', 'MS'), true)) {
					$out['position'] = 'Sturm';
				} else {
					$out['position'] = 'Mittelfeld';
				}
			}
		}
		$sec = self::extractSecondaryPositionsFromProfileHtml($html, 2);
		if (isset($sec[0]) && $sec[0] !== $out['position_main']) {
			$out['position_second'] = $sec[0];
		}
		if (isset($sec[1]) && $sec[1] !== $out['position_main'] && $sec[1] !== $out['position_second']) {
			$out['position_third'] = $sec[1];
		}
		$nationRes = array(
			'/(?:Staatsbürgerschaft|Staatsangehörigkeit|Citizenship|Nationality)\s*:\s*([^\n]+?)(?=\s{2,}|$)/u',
			'/(?:Staatsbürgerschaft|Staatsangehörigkeit|Citizenship|Nationality)\s*:\s*([^\n]+)/u',
		);
		foreach ($nationRes as $re) {
			if (preg_match($re, $txt, $nm)) {
				$cand = self::normalizeTmNationCitizenshipLine((string) $nm[1]);
				if (strlen($cand) && strlen($cand) < 80) {
					$out['nation'] = $cand;
					break;
				}
			}
		}
		// _normText() removes line breaks. Keep this match bounded to the value;
		// otherwise later navigation/fixture text can be mistaken for the foot.
		if (preg_match('/(?:Fuß|Foot|Preferred\s+foot)\s*:\s*(beidfüßig|beidfuessig|both|rechts|right|links|left)\b/iu', $txt, $fm)) {
			$ft = trim((string) $fm[1]);
			$fl = function_exists('mb_strtolower') ? mb_strtolower($ft, 'UTF-8') : strtolower($ft);
			if (strpos($fl, 'beid') !== false || strpos($fl, 'both') !== false) {
				$out['starker_fuss'] = 'beidfuessig';
			} elseif (strpos($fl, 'rechts') !== false || strpos($fl, 'right') !== false) {
				$out['starker_fuss'] = 'rechts';
			} elseif (strpos($fl, 'links') !== false || strpos($fl, 'left') !== false) {
				$out['starker_fuss'] = 'links';
			}
		}
		return $out;
	}

	/**
	 * Spielername aus TM-Profil (Vorname/Nachname getrennt, falls möglich).
	 *
	 * @param string $html
	 * @return array{0:string,1:string,2:string} vorname, nachname, full_name
	 */
	public static function extractPlayerNamePartsFromProfileHtml($html) {
		$html = (string) $html;
		$vorname = '';
		$nachname = '';
		$full = '';

		if (preg_match('/<meta[^>]+property="og:title"[^>]+content="([^"]+)"/i', $html, $m)) {
			$full = self::cleanTmOgTitleName((string) $m[1]);
		}

		$doc = new DOMDocument();
		@$doc->loadHTML('<?xml encoding="UTF-8">' . $html);
		$xpath = new DOMXPath($doc);

		$sub = $xpath->query("//span[contains(@class,'data-header__sub-headline')]");
		$mainHead = $xpath->query("//strong[contains(@class,'data-header__headline')]");
		if (!$mainHead || !$mainHead->length) {
			$mainHead = $xpath->query("//*[contains(@class,'data-header__headline-wrapper')]//strong");
		}
		if ($sub && $sub->length && $mainHead && $mainHead->length) {
			$vorname = self::sanitizePlayerNamePart($sub->item(0)->textContent);
			$nachname = self::sanitizePlayerNamePart($mainHead->item(0)->textContent);
			if (strlen($vorname) && strlen($nachname) && stripos($nachname, 'spielerprofil') === false) {
				return array($vorname, $nachname, trim($vorname . ' ' . $nachname));
			}
		}

		if (!strlen($full)) {
			$wrappers = $xpath->query("//*[contains(@class,'data-header__headline-wrapper')]");
			if ($wrappers && $wrappers->length) {
				$full = self::_normText($wrappers->item(0)->textContent);
			}
		}
		if (!strlen($full)) {
			$nodes = $xpath->query("//h1[contains(@class,'data-header__headline')]");
			if ($nodes && $nodes->length) {
				$full = self::_normText($nodes->item(0)->textContent);
			}
		}
		if (!strlen($full)) {
			$nodes = $xpath->query("//*[contains(@class,'data-header__headline') and not(contains(@class,'data-header__headline-wrapper'))]");
			if ($nodes && $nodes->length) {
				$chunks = array();
				for ($i = 0; $i < $nodes->length; $i++) {
					$t = self::_normText($nodes->item($i)->textContent);
					if (strlen($t)) {
						$chunks[] = $t;
					}
				}
				if (count($chunks) >= 2) {
					$vorname = $chunks[0];
					$nachname = implode(' ', array_slice($chunks, 1));
					return array($vorname, $nachname, trim($vorname . ' ' . $nachname));
				}
				if (count($chunks) === 1) {
					$full = $chunks[0];
				}
			}
		}

		if (!strlen($full)) {
			return array('Spieler', 'Unbekannt', 'Spieler Unbekannt');
		}

		$nameParts = self::splitName($full);
		$vorname = self::sanitizePlayerNamePart($nameParts[0]);
		$nachname = self::sanitizePlayerNamePart($nameParts[1]);
		return array($vorname, $nachname, trim($vorname . ' ' . $nachname));
	}

	/**
	 * TM-Spielerprofil für Auktion/Import: Name, Position, Nation, Fuß, Geburtstag, Größe, Marktwert, Portrait.
	 *
	 * @param string $html
	 * @return array{
	 *   vorname:string,
	 *   nachname:string,
	 *   full_name:string,
	 *   position:string,
	 *   position_main:string,
	 *   position_second:string,
	 *   position_third:string,
	 *   nation:string,
	 *   nations:array<int,string>,
	 *   starker_fuss:string,
	 *   geburtstag:string,
	 *   groesse:int,
	 *   marktwert:int,
	 *   tm_picture_url:string
	 * }
	 */
	public static function parsePlayerProfileBundleFromHtml($html, int $portraitPlayerId=0) {
		$html = (string) $html;
		$out = array(
			'vorname' => '',
			'nachname' => '',
			'full_name' => '',
			// Empty means "not detected". A ZM default used to overwrite the
			// correct squad position when only height or foot was detected.
			'position' => '',
			'position_main' => '',
			'position_second' => '',
			'position_third' => '',
			'nation' => '',
			'nations' => array(),
			'starker_fuss' => '',
			'geburtstag' => '',
			'groesse' => 0,
			'marktwert' => 0,
			'tm_picture_url' => '',
		);
		if ($html === '') {
			return $out;
		}

		$nameParts = self::extractPlayerNamePartsFromProfileHtml($html);
		$out['vorname'] = (string) $nameParts[0];
		$out['nachname'] = (string) $nameParts[1];
		$out['full_name'] = (string) $nameParts[2];

		$doc = new DOMDocument();
		@$doc->loadHTML('<?xml encoding="UTF-8">' . $html);
		$xpath = new DOMXPath($doc);
		$getText = function($query) use ($xpath) {
			$n = $xpath->query($query);
			if (!$n || !$n->length) {
				return '';
			}
			return self::_normText($n->item(0)->textContent);
		};
		$getLabelContent = function($labelNeedle) use ($xpath) {
			$labels = $xpath->query("//li[contains(@class,'data-header__label')]");
			if ($labels) {
				for ($i = 0; $i < $labels->length; $i++) {
					$li = $labels->item($i);
					if (!($li instanceof DOMElement)) {
						continue;
					}
					$labelTxt = self::_normText($li->textContent);
					if (stripos($labelTxt, $labelNeedle) === false) {
						continue;
					}
					$spans = (new DOMXPath($li->ownerDocument))->query(".//span[contains(@class,'data-header__content')]", $li);
					if ($spans && $spans->length) {
						return self::_normText($spans->item(0)->textContent);
					}
				}
			}
			$infoLabels = $xpath->query("//*[contains(@class,'info-table__content--regular')]");
			if (!$infoLabels) {
				return '';
			}
			for ($i = 0; $i < $infoLabels->length; $i++) {
				$label = $infoLabels->item($i);
				if (!($label instanceof DOMElement)) {
					continue;
				}
				$labelTxt = self::_normText($label->textContent);
				if (stripos($labelTxt, $labelNeedle) === false) {
					continue;
				}
				$parts = array();
				for ($sib = $label->nextSibling; $sib; $sib = $sib->nextSibling) {
					if ($sib instanceof DOMElement && strpos(' ' . $sib->getAttribute('class') . ' ', ' info-table__content--regular ') !== false) {
						break;
					}
					if (!($sib instanceof DOMElement) || strpos(' ' . $sib->getAttribute('class') . ' ', ' info-table__content--bold ') === false) {
						continue;
					}
					$parts[] = self::_normText($sib->textContent);
				}
				if (count($parts)) {
					return self::_normText(implode(' ', $parts));
				}
			}
			return '';
		};

		$positionText = $getLabelContent('Position');
		if ($positionText === '') {
			$positionText = $getText("//li[contains(@class,'data-header__label') and contains(normalize-space(.),'Position:')]//span[contains(@class,'data-header__content')]");
		}
		if ($positionText === '' && preg_match('/(?:Hauptposition|Main\s+position|Position)\s*:\s*(Torwart|Goalkeeper|Innenverteidiger|Centre-back|Center-back|Linker\s+Verteidiger|Left-back|Rechter\s+Verteidiger|Right-back|Defensives\s+Mittelfeld|Defensive\s+Midfield|Zentrales\s+Mittelfeld|Central\s+Midfield|Offensives\s+Mittelfeld|Attacking\s+Midfield|Linkes\s+Mittelfeld|Left\s+Midfield|Rechtes\s+Mittelfeld|Right\s+Midfield|Linksaußen|Left\s+Winger|Rechtsaußen|Right\s+Winger|Mittelstürmer|Centre-forward|Center-forward|Hängende\s+Spitze|Zweiter\s+Stürmer|Second\s+Striker)\b/iu', self::_normText(strip_tags($html)), $positionMatch)) {
			$positionText = trim((string) $positionMatch[1]);
		}
		$explicitPosition = self::mapPositionOrNull($positionText);
		$posLower = function_exists('mb_strtolower') ? mb_strtolower($positionText, 'UTF-8') : strtolower($positionText);
		if ($explicitPosition !== null) {
			$out['position_main'] = $explicitPosition['main'];
			$out['position'] = $explicitPosition['group'];
		} elseif (strpos($posLower, 'tor') !== false || strpos($posLower, 'goalkeeper') !== false) {
			$out['position'] = 'Torwart';
			$out['position_main'] = 'T';
		} elseif (strpos($posLower, 'verteid') !== false || strpos($posLower, 'defender') !== false || strpos($posLower, 'abwehr') !== false || strpos($posLower, 'libero') !== false) {
			$out['position'] = 'Abwehr';
			if (strpos($posLower, 'links') !== false || strpos($posLower, 'left') !== false) {
				$out['position_main'] = 'LV';
			} elseif (strpos($posLower, 'rechts') !== false || strpos($posLower, 'right') !== false) {
				$out['position_main'] = 'RV';
			} else {
				$out['position_main'] = 'IV';
			}
		} elseif (strpos($posLower, 'sturm') !== false || strpos($posLower, 'angriff') !== false || strpos($posLower, 'forward') !== false || strpos($posLower, 'striker') !== false) {
			$out['position'] = 'Sturm';
			$out['position_main'] = 'MS';
		} elseif ($positionText !== '') {
			$out['position'] = 'Mittelfeld';
			if (strpos($posLower, 'offensiv') !== false || strpos($posLower, 'zentral offensiv') !== false) {
				$out['position_main'] = 'OM';
			} elseif (strpos($posLower, 'defensiv') !== false) {
				$out['position_main'] = 'DM';
			} elseif (strpos($posLower, 'links') !== false || strpos($posLower, 'left') !== false) {
				$out['position_main'] = 'LM';
			} elseif (strpos($posLower, 'rechts') !== false || strpos($posLower, 'right') !== false) {
				$out['position_main'] = 'RM';
			} else {
				$out['position_main'] = 'ZM';
			}
		}

		$bundle = self::parseYouthTmProfileBundleFromHtml($html);
		if (strlen(trim((string) ($bundle['position_main'] ?? '')))) {
			$out['position_main'] = trim((string) $bundle['position_main']);
		}
		if (strlen(trim((string) ($bundle['position'] ?? '')))) {
			$out['position'] = trim((string) $bundle['position']);
		}
		if (strlen(trim((string) ($bundle['position_second'] ?? '')))) {
			$out['position_second'] = trim((string) $bundle['position_second']);
		}
		if (strlen(trim((string) ($bundle['position_third'] ?? '')))) {
			$out['position_third'] = trim((string) $bundle['position_third']);
		}
		if (strlen(trim((string) ($bundle['starker_fuss'] ?? '')))) {
			$out['starker_fuss'] = trim((string) $bundle['starker_fuss']);
		}

		$nations = self::extractTmNationsFromProfileHtml($html, $xpath);
		$nation = trim((string) ($bundle['nation'] ?? ''));
		if ($nation !== '') {
			$nation = self::normalizeTmNationCitizenshipLine($nation);
		}
		if ($nation === '') {
			$nation = self::normalizeTmNationCitizenshipLine($getLabelContent('Staatsbürgerschaft'));
		}
		if ($nation === '') {
			$nation = self::normalizeTmNationCitizenshipLine($getLabelContent('Staatsangehörigkeit'));
		}
		if ($nation === '') {
			$nation = self::normalizeTmNationCitizenshipLine($getLabelContent('Nationality'));
		}
		if ($nation === '') {
			$nation = self::normalizeTmNationCitizenshipLine($getLabelContent('Citizenship'));
		}
		if ($nation === '' && isset($nations[0])) {
			$nation = (string) $nations[0];
		}
		if (strlen($nation) && !in_array($nation, $nations, true)) {
			array_unshift($nations, $nation);
		}
		$out['nation'] = self::_truncate($nation, 30);
		$out['nations'] = $nations;

		if ($out['starker_fuss'] === '') {
			$footText = $getLabelContent('Fuß');
			if ($footText === '') {
				$footText = $getLabelContent('Foot');
			}
			if ($footText === '' && preg_match('/(?:Fuß|Foot|Preferred\s+foot)\s*:\s*(beidfüßig|beidfuessig|both|rechts|right|links|left)\b/iu', self::_normText(strip_tags($html)), $fm)) {
				$footText = trim((string) $fm[1]);
			}
			$footLower = function_exists('mb_strtolower') ? mb_strtolower($footText, 'UTF-8') : strtolower($footText);
			if (strpos($footLower, 'beid') !== false || strpos($footLower, 'both') !== false) {
				$out['starker_fuss'] = 'beidfuessig';
			} elseif (strpos($footLower, 'rechts') !== false || strpos($footLower, 'right') !== false) {
				$out['starker_fuss'] = 'rechts';
			} elseif (strpos($footLower, 'links') !== false || strpos($footLower, 'left') !== false) {
				$out['starker_fuss'] = 'links';
			}
		}

		$mwText = $getText("//a[contains(@href,'marktwertverlauf')]");
		$out['marktwert'] = max(0, (int) self::parseMarketValueDe($mwText));

		$birthdayText = $getLabelContent('Geburtsdatum');
		if ($birthdayText === '') {
			$birthdayText = $getLabelContent('Date of birth');
		}
        if ($birthdayText==='') $birthdayText=$getLabelContent('Geb./Alter');
        if ($birthdayText==='') $birthdayText=$getLabelContent('Date of birth/Age');
        $birthday=self::normalizeImportedBirthday((string)preg_replace('/\s*\(\d{1,3}\)\s*$/u','',$birthdayText))
            ?? self::normalizeImportedBirthday($getText('//*[@itemprop="birthDate"]/@datetime'))
            ?? self::normalizeImportedBirthday($getText('//*[@itemprop="birthDate"]/@content'));
        if ($birthday) $out['geburtstag']=(new DateTimeImmutable($birthday))->format('d.m.Y');

		$heightText = $getLabelContent('Größe');
		if ($heightText === '') {
			$heightText = $getLabelContent('Height');
		}
		if (preg_match('/(\d{1,2})[,\.](\d{2})\s*m/u', $heightText, $hm)) {
			$out['groesse'] = (int) round((((int) $hm[1]) * 100) + (int) $hm[2]);
		} elseif (preg_match('/(\d{2,3})\s*cm/u', $heightText, $hm)) {
			$out['groesse'] = (int) $hm[1];
		} elseif (preg_match('/(?:Größe|Height)\s*:?\s*(\d{1,2})[,\.](\d{2})\s*m/iu', $html, $hm)) {
			$out['groesse'] = (int) round((((int) $hm[1]) * 100) + (int) $hm[2]);
		} elseif (preg_match('/(?:Größe|Height)\s*:?\s*(\d{2,3})\s*cm/iu', $html, $hm)) {
			$out['groesse'] = (int) $hm[1];
		}

		$out['tm_picture_url'] = self::portraitFromElements($xpath->query("//meta[@property='og:image']"),$portraitPlayerId) ??
            self::portraitFromElements($xpath->query($portraitPlayerId?"//img | //picture/source":"//img[contains(@class,'data-header__profile-image')]"),$portraitPlayerId) ?? '';
		if ($out['tm_picture_url'] === ''
			&& preg_match('/!\[[^\]]*\]\((https?:\/\/(?:img\.a\.transfermarkt\.technology|tmssl\.akamaized\.net)[^)\s]*\/portrait\/(?:big|header|medium)?\/?[^)\s]+)\)/iu', $html, $pm)) {
			$out['tm_picture_url'] = self::portraitUrl($pm[1],$portraitPlayerId) ?? '';
		}
		if ($out['tm_picture_url'] !== '' && strpos($out['tm_picture_url'], '//') === 0) {
			$out['tm_picture_url'] = 'https:' . $out['tm_picture_url'];
		}

		return $out;
	}

	/**
	 * Stärken aus Marktwert (grobe Skala 1–100).
	 */
	public static function strengthsFromMarktwert($eur) {
		$eur = max(0, (int) $eur);
		if ($eur <= 0) {
			return array('w_staerke' => 55, 'w_technik' => 55, 'w_kondition' => 60, 'w_frische' => 90, 'w_zufriedenheit' => 75);
		}
		$base = (int) round(38 + 22 * log10(1 + $eur / 250000.0) / log10(1 + 200000000 / 250000.0));
		$base = max(35, min(97, $base));
		return array(
			'w_staerke' => $base,
			'w_technik' => max(35, min(97, $base + mt_rand(-3, 3))),
			'w_kondition' => max(40, min(97, $base + mt_rand(-2, 4))),
			'w_frische' => 90,
			'w_zufriedenheit' => 78,
		);
	}




    public static function previewClubFamily(DbConnection $db, string $url, string $sourceDump, array $options = []): array {
        $previous = self::$clubNetworkDeadline;
        self::$clubNetworkDeadline = microtime(true) + 45;
        try {
            return self::loadClubFamily($db, $url, $sourceDump, $options);
        } finally {
            self::$clubNetworkDeadline = $previous;
        }
    }

    private static function loadClubFamily(DbConnection $db, string $url, string $sourceDump, array $options): array {
        $main = self::validateClubContext(self::loadClubContext($url, $sourceDump, false, true,
            (string)($options['club_source_dump']??''),(string)($options['club_facts_dump']??'')));
        $mainId = (int) $main['parsed']['club_id'];
        $families = self::findImportedClubs($db, $mainId, 'first');
        if (count($families)>1) throw new InvalidArgumentException('Die Transfermarkt-Vereins-ID ist mehreren Hauptvereinen zugeordnet.');
        $context = ['name'=>$main['header']['name'], 'type'=>'first', 'context'=>$main, 'url'=>$main['parsed']['start_url']];
        $groups = [$mainId=>$context];
        $warnings = [];
        $teams = $main['teams'] ?? [];
        $parent = $families[0] ?? null;
        if ($parent) {
            $mappings = TrainingCenterService::rows($db, "SELECT external_id,payload_json FROM external_import_mapping
                WHERE source='transfermarkt' AND entity_type='club_squad' AND match_key='$mainId'");
            foreach ($mappings as $mapping) {
                $teamId = (int) $mapping['external_id'];
                $saved = json_decode($mapping['payload_json'] ?? '', true);
                if ($teamId !== $mainId && is_array($saved) && !isset($teams[$teamId])) $teams[$teamId] = $saved;
            }
            $parentId = (int) $parent['id'];
            $children = TrainingCenterService::rows($db, "SELECT id,name,team_type,transfermarkt_verein_id FROM verein WHERE parent_club_id=$parentId");
            foreach ($children as $child) {
                $teamId = (int) $child['transfermarkt_verein_id'];
                if ($teamId<1 || isset($teams[$teamId])) continue;
                $teams[$teamId] = ['name'=>$child['name'], 'url'=>$main['parsed']['base_host'].'/-/startseite/verein/'.$teamId,
                    'type'=>$child['team_type']==='u19'?'youth':'reserve'];
            }
        }
        foreach ($options['manual']['youth']??[] as $override) {
            $ref=self::parseClubUrl($override['url']);
            $id=(int)$ref['club_id'];
            if ($id===$mainId || (isset($teams[$id]) && self::familyTeamType($teams[$id]['name'])==='reserve')) {
                throw new InvalidArgumentException('Ein Jugendlink verweist auf den Hauptverein oder eine Reservemannschaft.');
            }
            $teams[$id]=['name'=>$teams[$id]['name']??$ref['slug'],'type'=>'youth','url'=>$ref['squad_url'],
                'dump'=>$override['dump']??'','manual'=>true];
        }
        foreach ($teams as &$team) {
            $team['type']=self::familyTeamType($team['name'])??($team['type']??'');
        }
        unset($team);
        $teams=array_filter($teams,static fn(array $team):bool=>$team['type']==='youth');
        if (!empty($options['profiles'])) self::prepareFamilyProfiles($groups);
        $seniorIds=array_fill_keys(array_column($groups[$mainId]['context']['squad'],'tm_player_id'),true);
        $day=RmdTestSeasonCenter::seasonTimestamp($db);
        $diagnostics=[];
        foreach (self::youthCandidates($main,$teams) as $teamId=>$team) {
            if (microtime(true)>=self::$clubNetworkDeadline) break;
            try {
                $reference=self::parseClubUrl($team['url']);
                $season=(int)($main['parsed']['season_id']??0);
                if ($season && !$reference['season_id'] && empty($team['dump'])) {
                    $reference=self::parseClubUrl($reference['squad_url'].'/galerie/0?saison_id='.$season);
                }
                if (!empty($team['manual'])) {
                    try {
                        $source=self::fetchTransfermarktDataApi('club/'.(int)$reference['club_id']);
                    } catch (Throwable $error) {
                        $source=[];
                    }
                    $owner=(int)($source['baseDetails']['mainClubId']??0);
                    if ($owner && $owner!==$mainId) throw new DomainException('Der Mannschaftslink gehört zu einem anderen Hauptverein.');
                }
                $dump=$team['dump']??'';
                if ($dump!=='') {
                    $sub=self::previewClub($team['url'],$dump);
                } else {
                    try {
                        $sub=self::validateClubContext(self::fetchClubContextFromTransfermarktDataApi($reference,true));
                    } catch (Throwable $error) {
                        $sub=self::previewClub($reference['squad_url'],'');
                    }
                }
                $team['name']=$sub['header']['name'];
                $kind=self::familyTeamType($team['name']);
                if ($kind==='reserve' || ($kind!=='youth' && empty($team['manual']))) {
                    throw new DomainException('Diese Quelle ist kein Nachwuchskader.');
                }
                $sub['squad']=array_values(array_filter($sub['squad'],static fn(array $row):bool=>
                    !isset($seniorIds[(int)($row['tm_player_id']??0)])));
                $candidate=[$teamId=>['name'=>$team['name'],'type'=>'youth','url'=>$team['url'],'context'=>$sub,'youth_source'=>true]];
                if (!empty($options['profiles'])) self::prepareFamilyProfiles($candidate);
                $eligible=self::eligibleYouthSourcePlayers($candidate[$teamId]['context']['squad'],$day);
                $eligible=array_filter($eligible,static fn(array $row):bool=>ExternalPlayerIdentityService::identifyTransfermarkt(
                    $db,(int)$row['tm_player_id'],$row['full_name'],$row['birthday']
                )['status']!=='conflict');
                if (!$eligible) {
                    $diagnostics[]=$team['name'].' · keine bestätigten altersberechtigten Spieler';
                    continue;
                }
                $groups+=$candidate;
                break;
            } catch (Throwable $error) {
                $diagnostics[]=$team['name'].' · '.($error instanceof DomainException?$error->getMessage():'Kader nicht verfügbar');
                error_log('Transfermarkt-Jugendquelle '.(int)$teamId.': '.$error->getMessage());
            }
        }
        if (count($groups)===1) $warnings[]='Keine geeignete Nachwuchsquelle mit bestätigtem Geburtsdatum gefunden.';
        self::attachVerifiedSquadReferences($db,$groups);
        return ['teams'=>$groups,'warnings'=>$warnings,'diagnostics'=>$diagnostics,'existing'=>$parent?(int)$parent['id']:null];
    }

    private static function youthSourcePriority(array $team): int {
        if (preg_match('/\bU[\s-]*(\d{1,2})\b/iu',$team['name'],$age)) {
            return [19=>0,18=>1,20=>2,17=>3][(int)$age[1]]??4;
        }
        return preg_match('/\bprimavera\b/iu',$team['name'])?2:4;
    }

    private static function youthCandidates(array $main,array $known): Generator {
        $labels=[['U19'],['U18'],['U20','Primavera'],['U17'],['U21','U23','U16','Jugend']];
        $yielded=[];
        foreach ($labels as $rank=>$names) {
            foreach ($known as $id=>$team) {
                if (self::youthSourcePriority($team)!==$rank) continue;
                $yielded[$id]=true;
                yield $id=>$team;
            }
            foreach (self::findConfirmedYouthTeams($main,$known,$names) as $id=>$team) {
                if (isset($yielded[$id])) continue;
                $yielded[$id]=true;
                yield $id=>$team;
            }
        }
    }

    private static function eligibleYouthSourcePlayers(array $squad,int $day): array {
        return array_filter($squad,static fn(array $row):bool=>(int)($row['tm_player_id']??0)>0
            && YouthPlayersDataService::eligibleYouthAge(self::normalizeImportedBirthday((string)($row['birthday']??'')),$day)!==null);
    }

    private static function attachVerifiedSquadReferences(DbConnection $db,array &$teams): void {
        foreach ($teams as &$team) {
            if ($team['type']!=='youth' || empty($team['context']['squad'])) continue;
            $roster=&$team['context']['squad'];
            $ratings=[];
            foreach ($roster as $player) {
                $birth=self::normalizeImportedBirthday((string)($player['birthday']??''));
                if (!$birth) continue;
                $profile=PlayerDataEngineService::candidateForTransfermarkt($db,(int)($player['tm_player_id']??0),
                    (string)$player['full_name'],$birth);
                $strength=(float)($profile['strength']??0);
                if ($strength>=1 && $strength<=100) $ratings[(int)$player['tm_player_id']]=$strength;
            }
            if (count($ratings)>=3) {
                sort($ratings,SORT_NUMERIC);
                $middle=intdiv(count($ratings),2);
                $median=count($ratings)%2?$ratings[$middle]:($ratings[$middle-1]+$ratings[$middle])/2;
                foreach ($roster as &$player) $player['generation_squad_reference']=$median;
                unset($player);
            }
            unset($roster);
        }
        unset($team);
    }

    private static function findConfirmedYouthTeams(array $main,array $known,array $labels): Generator {
        $id=(int)$main['parsed']['club_id'];
        $base=$main['parsed']['base_host'];
        $club=self::cleanTmOgTitleName($main['header']['name']);
        foreach ($labels as $suffix) {
            $pattern='~(?:^|[ -])'.preg_quote($suffix,'~').'$~iu';
            if (array_filter(array_column($known,'name'),static fn($name)=>preg_match($pattern,$name))) continue;
            $deadline=self::$clubNetworkDeadline;
            self::$clubNetworkDeadline=min($deadline??INF,microtime(true)+5);
            try {
                $url=self::findFirstDifferentClubByDataApiQuery($base,$club.' '.$suffix,$id,$suffix);
                if ($url==='') continue;
                $ref=self::parseClubUrl($url);
                $source=self::fetchTransfermarktDataApi('club/'.(int)$ref['club_id']);
                $name=trim((string)($source['name']??''));
                if ((int)($source['baseDetails']['mainClubId']??0)!==$id || !preg_match($pattern,$name)) continue;
            } catch (Throwable $error) {
                error_log('Transfermarkt-Mannschaftssuche: '.$error->getMessage());
                continue;
            } finally {
                self::$clubNetworkDeadline=$deadline;
            }
            yield (int)$ref['club_id']=>['name'=>$name,'url'=>$ref['start_url'],'type'=>'youth'];
        }
    }

    public static function importPositions(?string $main,?string $second,?string $third): array {
        $positions=[];
        foreach ([$main?:'ZM',$second,$third] as $code) {
            if ($code===null || trim($code)==='') continue;
            $raw=strtoupper(trim($code));
            $normalized=PlayerAttributeDefinitionService::normalizeMainPosition($raw);
            if ($normalized!=='ZM' || $raw==='ZM' || !$positions) $positions[]=$normalized;
        }
        return array_values(array_unique($positions));
    }

    public static function mergeImportPositions(array $positions,?array $source): array {
        if (($positions[0]??null)==='T') return ['T'];
        $map=['DL'=>'LV','DR'=>'RV','DC'=>'IV','WBL'=>'LV','WBR'=>'RV','DM'=>'DM','DMC'=>'DM',
            'MC'=>'ZM','ML'=>'LM','MR'=>'RM','AMC'=>'OM','AML'=>'LS','AMR'=>'RS','ST'=>'MS','STC'=>'MS','CF'=>'MS'];
        $hint=strtoupper((string)($source['position_hint']??''));
        // FMInside uses both compact role codes and groups such as M/AM (C).
        $hint=preg_replace_callback('/\b((?:AM|WB|D|M)(?:[\s\/]+(?:AM|WB|D|M))*)\s*\(([LCR ,\/]+)\)/',
            static function($group):string {
                $roles=preg_split('/[^A-Z]+/',$group[1],-1,PREG_SPLIT_NO_EMPTY);
                $sides=preg_replace('/[^LCR]/','',$group[2]);
                return implode(' ',array_map(static fn($role)=>$role.$sides,$roles));
            },$hint);
        $roles=preg_split('/[^A-Z]+/',$hint,-1,PREG_SPLIT_NO_EMPTY);
        foreach ($roles as $role) {
            if (isset($map[$role])) {
                $positions[]=$map[$role];
            } elseif (preg_match('/^(AM|WB|D|M)([LCR]{2,3})$/D',$role,$group)) {
                foreach (str_split($group[2]) as $side) {
                    if (isset($map[$group[1].$side])) $positions[]=$map[$group[1].$side];
                }
            }
        }
        return array_slice(array_values(array_unique(array_filter($positions,static fn($p)=>$p!=='T'))),0,3);
    }

    private static function importedPlayerPositions(DbConnection $db,array $player,array $positions,string $scope,array $options): array {
        $tm=(int)$player['tm_player_id'];
        $initialization=$options['fm_initialization']??[];
        if (isset($initialization['plans'][$scope][$tm]['positions'])) return $initialization['plans'][$scope][$tm]['positions'];
        $source=in_array($tm,$initialization['skip']??[],true)?null:PlayerDataEngineService::candidateForTransfermarkt(
            $db,$tm,(string)$player['full_name'],(string)$player['birthday']
        );
        return self::mergeImportPositions($positions,$source);
    }

    private static function apiPositionBundles(array $ids): array {
        $out=[];
        $ids=array_values(array_unique(array_filter(array_map('intval',$ids),static fn($id)=>$id>0)));
        foreach (array_chunk($ids,45) as $chunk) {
            $url='players?'.implode('&',array_map(static fn($id)=>'ids%5B%5D='.$id,$chunk));
            try {$batch=self::fetchTransfermarktDataApi($url);} catch (Throwable $error) {continue;}
            foreach ((array)$batch as $profile) {
                $id=(int)($profile['id']??0);
                if (!in_array($id,$chunk,true)) continue;
                $attributes=$profile['attributes']??[];
                $codes=[];
                foreach (['positionId','firstSidePositionId','secondSidePositionId'] as $key) {
                    $code=(int)($attributes[$key]??0);
                    $codes[]=$code>=1&&$code<=14?self::mapTransfermarktApiPosition($code)['main']:null;
                }
                $out[$id]=['position_main'=>$codes[0],'position_second'=>$codes[1],'position_third'=>$codes[2],
                    'geburtstag'=>$profile['lifeDates']['dateOfBirth']??''];
            }
        }
        return $out;
    }

    private static function combinePositionEvidence(array $row,array $api,array $profile): array {
        if (!empty($api['geburtstag']) && empty($row['birthday'])) $row['birthday']=$api['geburtstag'];
        $main=$row['position_main_code']??$profile['position_main']??$api['position_main']??null;
        if (!$main) return $row;
        $main=strtoupper($main);
        $secondary=[];
        foreach ([$profile['position_second']??null,$profile['position_third']??null,$api['position_second']??null,$api['position_third']??null,$row['position_second_code']??null,$row['position_third_code']??null] as $position) {
            $position=strtoupper((string)$position);
            if ($position!=='' && $position!==$main && !in_array($position,$secondary,true)) $secondary[]=$position;
        }
        $row['position_second_code']=$secondary[0]??null;
        $row['position_third_code']=$secondary[1]??null;
        return $row;
    }

    private static function prepareFamilyProfiles(array &$teams): void {
        $bundles=[];
        $diagnostics=[];
        $ids=[];
        foreach ($teams as $team) foreach ($team['context']['squad']??[] as $player) $ids[]=$player['tm_player_id']??0;
        $deadline=self::$clubNetworkDeadline;
        self::$clubNetworkDeadline=min($deadline??INF,microtime(true)+6);
        try {$api=self::apiPositionBundles($ids);} catch (Throwable $error) {$api=[];}
        finally {self::$clubNetworkDeadline=$deadline;}
        foreach ($teams as &$team) {
            if (!$team['context']) continue;
            $context=&$team['context'];
            $needs=array_filter($context['squad'],static fn($player)=>!isset($bundles[(int)($player['tm_player_id']??0)]));
            $deadline=self::$clubNetworkDeadline;
            $fallback=[];
            self::$clubNetworkDeadline=min($deadline??INF,microtime(true)+5);
            try {
                $bundles+=self::prefetchPlayerProfileBundlesForSquad($needs,$context['parsed']['base_host'],['direct_profiles'=>true],$diagnostics);
                $missing=array_filter($needs,static function($row)use($bundles,$api) {
                    $bundle=$bundles[(int)($row['tm_player_id']??0)]??[];
                    return !self::normalizeImportedBirthday((string)($row['birthday']??''))
                        && !self::normalizeImportedBirthday((string)($bundle['geburtstag']??$api[(int)($row['tm_player_id']??0)]['geburtstag']??''));
                });
                if ($missing) {
                    self::$clubNetworkDeadline=min($deadline??INF,microtime(true)+2);
                    try {
                        $fallback=array_column(self::fetchSquadFromTransfermarktDataApi((int)$context['parsed']['club_id'],
                            $context['parsed']['season_id']??''),null,'tm_player_id');
                    } catch (Throwable $error) {
                        error_log('Transfermarkt-Kaderprofile '.$context['parsed']['club_id'].': '.$error->getMessage());
                    }
                }
            } finally {
                self::$clubNetworkDeadline=$deadline;
            }
            foreach ($context['squad'] as &$row) {
                $id=(int)($row['tm_player_id']??0);
                if (isset($bundles[$id])) self::mergeReliableProfileDetailsIntoSquadRow($row,$bundles[$id]);
                if (isset($fallback[$id])) {
                    if (!self::normalizeImportedBirthday((string)($row['birthday']??''))) {
                        $row['birthday']=self::normalizeImportedBirthday((string)($fallback[$id]['birthday']??''));
                    }
                    foreach (['birthday','groesse','starker_fuss','position_second_code','position_third_code'] as $field) {
                        if (empty($row[$field]) && !empty($fallback[$id][$field])) $row[$field]=$fallback[$id][$field];
                    }
                    $row['api_profile_href']=$fallback[$id]['api_profile_href']??'';
                }
                $row=self::combinePositionEvidence($row,$api[$id]??[],$bundles[$id]??[]);
                $row['profile_state']=(!empty($row['api_profile_href']) || !empty($api[$id]['position_second']) || !empty($api[$id]['position_third']))?'Kaderdaten mit Profilfeldern'
                    :(isset($bundles[$id])?'Spielerprofil geladen':'Nur Kaderdaten · '.($diagnostics[$id]??'Profil nicht verfügbar / Zeitlimit'));
                $row['profile_prepared']=true;
            }
            unset($row,$context);
        }
        unset($team);
    }

    private static function relatedTeamLinks(string $html, array $main): array {
        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET);
        $xpath = new DOMXPath($document);
        $links = $xpath->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' data-header__list-clubs ')]//a[contains(@href,'/verein/')]");
        $teams = [];
        foreach ($links as $link) {
            $href = trim($link->getAttribute('href'));
            $url = str_starts_with($href,'/') && !str_starts_with($href,'//') ? $main['base_host'].$href : $href;
            try { $target = self::parseClubUrl($url); } catch (Throwable $error) { continue; }
            $id = (int) $target['club_id'];
            $name = self::_normText($link->textContent) ?: self::_normText($link->getAttribute('title'));
            if ($name==='') $name=self::_normText((string)$xpath->evaluate('string(.//img/@alt)',$link));
            if ($id===(int)$main['club_id'] || $name==='' || self::isExcludedSubTeamCandidate($name,$href)
                || preg_match('/\\b(?:frauen|women|femenino|ladies)\\b/iu',$name)) continue;
            $type=self::familyTeamType($name);
            if ($type===null) continue;
            $teams[$id] = ['name'=>$name,'type'=>$type,'url'=>$target['start_url']];
        }
        return $teams;
    }

    private static function familyTeamType(string $name): ?string {
        if (preg_match('/\bU[\s-]*(1[5-9]|2[0-3])\b|\b(?:jugend|junior(?:en|s)?|academy|youth|primavera)\b/iu',$name)) return 'youth';
        if (preg_match('/^Jong\b|\b(?:II|III|B|C|Reserve|Reserves|Reserva|Amateure|Futures|Next[\s-]+Gen|Castilla|Espoirs?|Filial|Atlètic|Zweitvertretung|Zweite\s+Mannschaft|2\.?\s+Mannschaft)\s*$/iu',$name)) return 'reserve';
        return null;
    }

    private static function findImportedClubs(DbConnection $db, int $tmId, string $type, int $parentId = 0): array {
        $where = $type==='first' ? "team_type='first' AND COALESCE(is_reserve,0)=0 AND COALESCE(parent_club_id,0)=0" : "parent_club_id=$parentId";
        return TrainingCenterService::rows($db, "SELECT * FROM verein WHERE transfermarkt_verein_id='$tmId' AND $where ORDER BY id LIMIT 2");
    }

    private static function newFamilyPlayers(DbConnection $db, array $squad, array $options): array {
        $new = [];
        foreach ($squad as $player) {
            $id = (int)($player['tm_player_id'] ?? 0);
            $name = (string)($player['full_name'] ?? '');
            $identity=ExternalPlayerIdentityService::identifyTransfermarkt($db,$id,$name,(string)($player['birthday']??''));
            if ($identity['status']==='conflict') {
                self::emitProgress($options,'Spielerzuordnung prüfen: '.$name.' · '.($identity['reason']??'Mehrdeutige vorhandene Spieleridentität (Transfermarkt-ID, Name oder Geburtsdatum).'));
            } elseif ($identity['status']==='unmapped') {
                $new[]=$player;
            } else {
                $existing=$identity['player'];
                $birth=self::normalizeImportedBirthday((string)($player['birthday']??''));
                if ($birth && $existing['scope']==='youthplayer' && (int)($existing['tm']??0)===$id) {
                    self::saveMissingYouthBirthday($db,(int)$existing['id'],$id,$birth);
                }
                $linked=ExternalPlayerIdentityService::transfermarktImport($db,$id,$name,(string)($player['birthday']??''),
                    $identity['player']['scope'],static fn() => 0);
                if ($linked['status']==='conflict') {
                    self::emitProgress($options,'Spielerzuordnung prüfen: '.$name.' · '.($linked['reason']??'Abweichende vorhandene Zuordnung.'));
                    continue;
                }
                if ($linked['status']!=='conflict' && ($linked['scope']??null)==='player') {
                    PlayerInitialRatingService::refreshTransfermarktEvidence($db,(int)$linked['id'],$player,
                        (int)($options['initial_rating_tm_club']??0));
                }
                if (!empty($options['fill_positions']) && !empty($options['family_parent_id'])) {
                    self::fillMissingFamilyPositions($db,$player,$identity['player'],(int)$options['family_parent_id']);
                }
            }
        }
        return $new;
    }

    private static function fillMissingFamilyPositions(DbConnection $db,array $source,array $identity,int $club): void {
        $row=$identity['row'];
        $isYouth=$identity['scope']==='youthplayer';
        $table=$isYouth?'youthplayer':'spieler';
        $team=(int)($row[$isYouth?'team_id':'verein_id']??0);
        if (!$team || empty($source['position_main_code']) || empty($row['position_main'])
            || PlayerRatingService::position($source['position_main_code'])!==PlayerRatingService::position($row['position_main'])) return;
        if ($team!==$club && ($isYouth || !TrainingCenterService::rows($db,"SELECT id FROM verein WHERE id=$team AND parent_club_id=$club"))) return;
        $id=(int)$identity['id'];
        $main=$row['position_main'];
        $used=[$main,$row['position_second']??null,$row['position_third']??null];
        foreach (['second','third'] as $slot) {
            $field='position_'.$slot;
            $candidate=$source[$field.'_code']??null;
            if (!$candidate || !array_key_exists($field,$row) || !empty($row[$field]) || in_array($candidate,$used,true)) continue;
            $db->queryUpdate([$field=>$candidate],$table,
                'id = %d AND '.($isYouth?'team_id':'verein_id')." = %d AND ($field IS NULL OR $field = '')",[$id,$team]);
            $used[]=$candidate;
        }
    }

    public static function importClubFamily(WebSoccer $website, DbConnection $db, array $teams, int $league,
        int $budget, array $options): array {
        $previous = self::$clubNetworkDeadline;
        self::$clubNetworkDeadline = microtime(true) + 30;
        try {
            return self::saveClubFamily($website,$db,$teams,$league,$budget,$options);
        } finally {
            self::$clubNetworkDeadline = $previous;
        }
    }

    private static function saveClubFamily(WebSoccer $website, DbConnection $db, array $teams, int $league,
        int $budget, array $options): array {
        self::ensureSchema($db);
        $mainId = (int) array_key_first($teams);
        $main = $teams[$mainId];
        $youthId=null;
        foreach ($teams as $sourceId=>$team) {
            if ($team['type']!=='youth' || empty($team['youth_source']) || empty($team['context'])) continue;
            $youthId=(int)$sourceId;
            break;
        }
        $existing = self::findImportedClubs($db,$mainId,'first');
        if (count($existing)>1) throw new InvalidArgumentException('Die Transfermarkt-Vereins-ID ist mehreren Hauptvereinen zugeordnet.');
        $options['defer_reserve_creation'] = true;
        $options['skip_existing_profile_reads'] = true;
        $options['initial_import'] = true;
        if ($existing && array_key_exists('check_duplicate_tm',$options) && !$options['check_duplicate_tm']) {
            throw new InvalidArgumentException('Der Verein ist bereits vorhanden. Aktiviere den Transfermarkt-ID-Abgleich für einen Nachimport.');
        }
        $options['source_competition']=(string)(($main['context']['header']['league']??'')?:($main['context']['header']['league_code']??''));
        $options['source_country']=(string)($main['context']['header']['country']??'');
        $metadataResult=[];
        if (!$existing) {
            $first = self::importSingleTeam($website,$db,$main['url'],$league,$budget,$options,'first',null,$main['context']);
            $parentId = (int)$first['team_id'];
            $added = (int)$first['players_imported'];
            $metadataResult=$first['metadata_result']??[];
        } else {
            $parentId = (int)$existing[0]['id'];
            $league = (int)$existing[0]['liga_id'] ?: $league;
            $budget = (int)$existing[0]['finanz_budget'];
            $options['family_parent_id']=$parentId;
            if (isset($options['club_metadata'])) {
                $metadataResult=ClubImportMetadataService::apply($db,$parentId,$mainId,$options['club_metadata']);
            }
            $added = self::importPlayersIntoExistingTeam($db,self::selectedClubPlayers($main['context']['squad'],$mainId,$options),$main['context']['parsed'],
                self::resolveLeagueCountry($db,$league),$parentId,'first',(string)max(1000,(int)($budget/500)),'3',$options,true,[$parentId]);
        }
        $options['family_parent_id']=$parentId;
        $warnings = [];
        $teamResults=[];
        foreach ($teams as $tmId=>$team) {
            $tmId=(int)$tmId;
            if ($tmId!==$youthId) continue;
            $ctx=$team['context'];
            $squad=self::selectedClubPlayers($ctx['squad'],$tmId,$options);
            try {
                $reserve=ReserveTeamsDataService::getLinkedClubsByClubId($db,$parentId);
                $youthAdded=self::importYouthPlayersFromSquad($db,$squad,$parentId,(int)($reserve['reserve_club_id']??0),$ctx['header'],$options);
                $added+=$youthAdded;
                $teamResults[]=$team['name'].' · '.$youthAdded.' neue Spieler für RMD U19.';
                self::saveImportedSquad($db,$mainId,$tmId,$parentId,$team);
                RmdYouthCompetitionPlan::noticeSquad($db,$parentId,RmdTestSeasonCenter::seasonTimestamp($db));
            } catch (Throwable $error) {
                $warnings[]=$team['name'].' · Kader konnte nicht vollständig gespeichert werden.';
                error_log('Transfermarkt-Nebenmannschaft '.$tmId.': '.$error->getMessage());
            }
        }
        return ['team_id'=>$parentId,'players_imported'=>$added,'warnings'=>$warnings,'team_results'=>$teamResults,'metadata_result'=>$metadataResult];
    }

    private static function selectedClubPlayers(array $squad,int $sourceClub,array $options): array {
        if (!isset($options['roster_selection'])) return $squad;
        $selected=$options['roster_selection'][$sourceClub]??[];
        return array_values(array_filter($squad,static fn(array $player):bool=>
            isset($selected[(int)($player['tm_player_id']??0)])));
    }

    private static function saveImportedSquad(DbConnection $db, int $root, int $id, int $target, array $team): void {
        $metadata = array_intersect_key($team,array_flip(['name','type','url','youth_source']));
        $metadata['members'] = array_values(array_unique(array_filter(array_map('intval',
            array_column($team['context']['squad'],'tm_player_id')))));
        $payload = TrainingCenterService::quote($db, json_encode($metadata,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
        $now = (int)getNowAsTimestamp();
        TrainingCenterService::query($db,"INSERT INTO external_import_mapping
            (source,entity_type,external_id,internal_type,internal_id,match_key,payload_json,confidence,created_at,updated_at)
            VALUES('transfermarkt','club_squad','$id','verein',$target,'$root',$payload,100,$now,$now)
            ON DUPLICATE KEY UPDATE internal_id=IF(match_key=VALUES(match_key),VALUES(internal_id),internal_id),
                payload_json=IF(match_key=VALUES(match_key),VALUES(payload_json),payload_json),
                updated_at=IF(match_key=VALUES(match_key),VALUES(updated_at),updated_at)");
    }

    public static function previewClub(string $url, string $sourceDump): array {
        return self::validateClubContext(self::loadClubContext($url, $sourceDump, false));
    }

    private static function validateClubContext(array $context): array {
        $name = self::cleanTmOgTitleName($context['header']['name'] ?? '');
        if (!self::isPlausibleTransfermarktClubName($name) || empty($context['squad'])) {
            throw new InvalidArgumentException('Die Transfermarkt-Quelle enthält keinen auswertbaren Verein mit Kader.');
        }
        if (count($context['squad']) > 250) {
            throw new InvalidArgumentException('Der Transfermarkt-Kader überschreitet 250 Einträge.');
        }
        return $context;
    }

	/**
	 * @param array{download_portraits:bool,remove_white_bg?:bool,check_duplicate_tm:bool,check_duplicate_name:bool,source_dump?:string,source_dump_u23?:string,source_dump_u19?:string} $options
	 * @return array{team_id:int,players_imported:int,info:array}
	 */
	public static function importClub(WebSoccer $websoccer, DbConnection $db, $url, $leagueId, $budget, array $options, ?array $context = null) {
		self::ensureSchema($db);
		$options['import_u23']=false;
		self::emitProgress($options, 'TM-Import gestartet');
		$firstTeam = self::importSingleTeam($websoccer, $db, $url, $leagueId, $budget, $options, 'first', null, $context);
		self::emitProgress($options, 'Hauptteam angelegt (ID ' . (int) $firstTeam['team_id'] . ')');
		$subTeams = array(
			'u23' => array('imported' => false, 'team_id' => 0, 'players_imported' => 0, 'message' => !empty($options['import_u23']) ? 'nicht importiert' : 'not selected'),
			'u19' => array('imported' => false, 'team_id' => 0, 'players_imported' => 0, 'message' => !empty($options['import_u19']) ? 'nicht importiert' : 'not selected'),
		);
		try {
			$subTeams = self::importSubTeams($websoccer, $db, $firstTeam, $leagueId, $budget, $options);
		} catch (\Throwable $subTeamException) {
			// U19/U23 are explicitly optional. A blocked TM search must never turn
			// an already saved senior squad into a failed club import.
			$reason = 'optional subteam search unavailable: ' . trim((string) $subTeamException->getMessage());
			if (!empty($options['import_u23'])) $subTeams['u23']['message'] = $reason;
			if (!empty($options['import_u19'])) $subTeams['u19']['message'] = $reason;
			self::emitProgress($options, 'Optionaler Subteam-Import übersprungen: ' . trim((string) $subTeamException->getMessage()));
		}
		$firstTeam['subteams'] = $subTeams;
		self::emitProgress($options, 'TM-Import abgeschlossen');
		return $firstTeam;
	}

	public static function importSubTeamsForExistingClub(WebSoccer $websoccer, DbConnection $db, $parentClubId, $mainUrl, $leagueId, $budget, array $options) {
		self::ensureSchema($db);
		$parentClubId = (int) $parentClubId;
		$leagueId = (int) $leagueId;
		$mainUrl = trim((string) $mainUrl);
		if ($parentClubId < 1) {
			throw new Exception('Ungültige Vereins-ID.');
		}
		if ($leagueId < 1) {
			throw new Exception('Ungültige Liga-ID.');
		}
		if (!strlen($mainUrl)) {
			throw new Exception('Ungültige Transfermarkt-URL.');
		}
		$r = $db->querySelect('id,name', 'verein', 'id = %d', $parentClubId, 1);
		$club = $r ? $r->fetch_array() : null;
		if ($r) { $r->free(); }
		if (!$club) {
			throw new Exception('Verein nicht gefunden.');
		}
        if (!empty($options['import_u23']) && empty(ReserveTeamsDataService::getLinkedClubsByClubId($db,$parentClubId)['reserve_club_id'])) {
            throw new DomainException('Für den Reserveimport muss bereits eine genehmigte Reservemannschaft vorhanden sein.');
        }
		$firstTeam = array(
			'team_id' => $parentClubId,
			'info' => array(
				'club_name' => (string) ($club['name'] ?? ''),
				'url' => $mainUrl
			)
		);
		$sub = self::importSubTeams($websoccer, $db, $firstTeam, $leagueId, $budget, $options);
		return array('team_id' => $parentClubId, 'subteams' => $sub, 'info' => $firstTeam['info']);
	}

	private static function importSingleTeam(WebSoccer $websoccer, DbConnection $db, $url, $leagueId, $budget, array $options, $teamType, $parentClubId = null, ?array $context = null) {
		$sourceDump = '';
		if ($teamType === 'first' && isset($options['source_dump']) && is_string($options['source_dump'])) {
			$sourceDump = trim($options['source_dump']);
		}
		// Prefer the extended squad page, but keep the former automatic fallback
		// for every squad when Transfermarkt blocks server-side requests.
		$ctx = self::validateClubContext($context ?? self::loadClubContext($url, $sourceDump, false));
		$parsed = $ctx['parsed'];
		$header = $ctx['header'];
		$colors = isset($ctx['colors']) && is_array($ctx['colors']) ? $ctx['colors'] : array('raw' => null, 'primary' => null, 'secondary' => null);
		$squad = $ctx['squad'];
		$rawClubName = self::cleanTmOgTitleName(isset($header['name']) ? $header['name'] : '');
		$result = $db->querySelect('*', 'liga', 'id = %d', $leagueId);
		$league = $result->fetch_array();
		$result->free();
		if (!$league) {
			throw new Exception(getMessage('transfermarkt_import_err_league'));
		}

        $managedMetadata=$teamType==='first' && isset($options['club_metadata']);
		$clubName = self::_truncate($managedMetadata?($options['club_metadata']['name']??$rawClubName):$rawClubName, 50);
		self::emitProgress($options, 'Lese Teamdaten: ' . $clubName . ' (' . $teamType . ')');
		$tmId = $parsed['club_id'];

		if (!empty($options['check_duplicate_tm'])) {
			$r = $db->querySelect('id,name', 'verein', "transfermarkt_verein_id = '%s'", $tmId);
			if ($r->num_rows) {
				$ex = $r->fetch_array();
				$r->free();
				throw new Exception(sprintf(getMessage('transfermarkt_import_err_duplicate_tm'), $ex['name'], $ex['id']));
			}
			$r->free();
		}
		if (!empty($options['check_duplicate_name'])) {
			$nameCondition = "name = '%s' AND liga_id = %d";
			$nameParams = array($clubName, $leagueId);
			if ($parentClubId) {
				$nameCondition .= ' AND (parent_club_id = %d OR id = %d)';
				$nameParams[] = (int) $parentClubId;
				$nameParams[] = (int) $parentClubId;
			}
			$r = $db->querySelect('id', 'verein', $nameCondition, $nameParams);
			if ($r->num_rows) {
				$ex = $r->fetch_array();
				$r->free();
				throw new Exception(sprintf(getMessage('transfermarkt_import_err_duplicate_name'), $clubName, $ex['id']));
			}
			$r->free();
		}

		$stadiumId = 0;
		$cap = 20000;
		$pSitz = (int) round($cap * 0.45);
		$pHaupt = (int) round($cap * 0.48);
		$pSteh = max(1000, $cap - $pSitz - $pHaupt - 500);
		$pVip = max(100, (int) round($cap * 0.02));

        $land=$league['land'];
        $stadName='';
        $bildFile='';
        if (!$managedMetadata) {
			$stadName = $header['stadium_name'] ? self::_truncate($header['stadium_name'], 30) : self::_truncate('Stadion ' . $clubName, 30);
			$stadt = self::_truncate(preg_replace('/^FC\s+/u', '', $clubName), 30);

			$stadiumColumns = array(
				'name' => $stadName,
				'stadt' => $stadt,
				'land' => $land,
				'p_steh' => (string) $pSteh,
				'p_sitz' => (string) $pSitz,
				'p_haupt_steh' => '0',
				'p_haupt_sitz' => (string) $pHaupt,
				'p_vip' => (string) $pVip,
			);
			$db->queryInsert($stadiumColumns, 'stadion');
			$stadiumId = $db->getLastInsertedId();

			$bildFile = '';
			if (!empty($header['logo_url'])) {
				$bildFile = self::downloadBinaryFile($header['logo_url'], BASE_FOLDER . '/uploads/club', 'tm_club_' . $tmId);
			}
			if ((!isset($colors['primary']) || !strlen((string) $colors['primary'])) && strlen((string) $bildFile)) {
				$logoColors = self::extractDominantColorsFromImage(BASE_FOLDER . '/uploads/club/' . $bildFile);
				if (isset($logoColors['primary']) && strlen((string) $logoColors['primary'])) {
					$colors['primary'] = (string) $logoColors['primary'];
				}
				if (isset($logoColors['secondary']) && strlen((string) $logoColors['secondary'])) {
					$colors['secondary'] = (string) $logoColors['secondary'];
				}
				if (!isset($colors['raw']) || !strlen((string) $colors['raw'])) {
					$rawParts = array();
					if (isset($colors['primary']) && strlen((string) $colors['primary'])) { $rawParts[] = $colors['primary']; }
					if (isset($colors['secondary']) && strlen((string) $colors['secondary'])) { $rawParts[] = $colors['secondary']; }
					$colors['raw'] = count($rawParts) ? implode(', ', $rawParts) : null;
				}
			}

        } else {
            $colors=[];
        }

		$teamColumns = array(
			'name' => $clubName,
			'kurz' => $managedMetadata?null:self::_shortCode($clubName),
			'bild' => $bildFile,
			'liga_id' => (string) $leagueId,
			'stadion_id' => $stadiumId>0?(string)$stadiumId:null,
			'finanz_budget' => (string) $budget,
			'preis_stehen' => (string) (int) ($league['preis_steh'] ?? 0),
			'preis_sitz' => (string) (int) ($league['preis_sitz'] ?? 0),
			'preis_haupt_stehen' => (string) (int) ($league['preis_steh'] ?? 0),
			'preis_haupt_sitze' => (string) (int) ($league['preis_sitz'] ?? 0),
			'preis_vip' => (string) (int) ($league['preis_vip'] ?? 0),
			'status' => '1',
			'transfermarkt_verein_id' => $tmId,
			'team_type' => $teamType,
			'meisterschaften' => '0',
			'st_tore' => '0',
			'st_gegentore' => '0',
			'st_spiele' => '0',
			'st_siege' => '0',
			'st_niederlagen' => '0',
			'st_unentschieden' => '0',
			'st_punkte' => '0',
			'sa_tore' => '0',
			'sa_gegentore' => '0',
			'sa_spiele' => '0',
			'sa_siege' => '0',
			'sa_niederlagen' => '0',
			'sa_unentschieden' => '0',
			'sa_punkte' => '0',
			'last_steh' => '0',
			'last_sitz' => '0',
			'last_haupt_steh' => '0',
			'last_haupt_sitz' => '0',
			'last_vip' => '0',
		);
        foreach (['colors_raw'=>'raw', 'color_primary'=>'primary', 'color_secondary'=>'secondary'] as $column=>$color) {
            if (self::hasColumn($db, 'verein', $column)) $teamColumns[$column] = $colors[$color] ?? null;
        }
		if ($parentClubId) {
			$teamColumns['parent_club_id'] = (int) $parentClubId;
		}
		$db->queryInsert(RmdClubInitialization::newClub(TicketingService::defaultClubColumns() + $teamColumns), 'verein');
		$teamId = (int) $db->getLastInsertedId();
        $metadataResult=$managedMetadata?ClubImportMetadataService::apply($db,$teamId,(int)$tmId,$options['club_metadata']):[];

		self::emitProgress($options, 'Team gespeichert: ' . $clubName . ' (ID ' . $teamId . ')');
 

		$defaultSpiele = '3';
		$salary = (string) max(1000, (int) ($budget / 500));

		self::emitProgress($options, 'Importiere Spieler (' . count($squad) . ' gefunden) ...');
        $options['source_competition']=(string)(($header['league']??'')?:($header['league_code']??''));
        $options['source_country']=(string)($header['country']??'');
		$playersImported = self::importPlayersIntoExistingTeam($db, self::selectedClubPlayers($squad,(int)$tmId,$options), $parsed, $land, $teamId, $teamType, $salary, $defaultSpiele, $options, false, array());
		self::emitProgress($options, 'Spielerimport fertig: ' . (int) $playersImported . ' Spieler angelegt');

		$info = array(
			'tm_league' => $header['league'],
			'stadium' => $stadName,
			'stadium_capacity' => $header['stadium_capacity'],
			'club_name' => $clubName,
			'url' => $parsed['start_url'],
		);

		return array('team_id' => $teamId, 'players_imported' => $playersImported, 'info' => $info,'metadata_result'=>$metadataResult);
	}

	private static function importSubTeams(WebSoccer $websoccer, DbConnection $db, array $firstTeam, $leagueId, $budget, array $options) {
		$result = array(
			'u23' => array('imported' => false, 'team_id' => 0, 'players_imported' => 0, 'message' => 'not selected'),
			'u19' => array('imported' => false, 'team_id' => 0, 'players_imported' => 0, 'message' => 'not selected'),
		);
		$mainName = isset($firstTeam['info']['club_name']) ? (string) $firstTeam['info']['club_name'] : '';
		$mainUrl = isset($firstTeam['info']['url']) ? (string) $firstTeam['info']['url'] : '';
		$mainSourceDump = isset($options['source_dump']) ? trim((string) $options['source_dump']) : '';
		$baseHost = 'https://www.transfermarkt.de';
		$host = @parse_url($mainUrl, PHP_URL_HOST);
		if (is_string($host) && strlen($host) && stripos($host, 'transfermarkt.') !== false) {
			$baseHost = 'https://' . $host;
		} elseif (stripos($mainUrl, 'transfermarkt.co.uk') !== false) {
			$baseHost = 'https://www.transfermarkt.co.uk';
		} elseif (stripos($mainUrl, 'transfermarkt.ch') !== false) {
			$baseHost = 'https://www.transfermarkt.ch';
		}
		$parentClubId = (int) $firstTeam['team_id'];

		$targets = array(
			'u23' => array(
				'enabled' => !empty($options['import_u23']),
				'manual_url' => isset($options['u23_url']) ? trim((string) $options['u23_url']) : '',
				'source_dump' => isset($options['source_dump_u23']) ? trim((string) $options['source_dump_u23']) : '',
				'team_type' => 'u23',
				'labels' => array('ii', 'next gen', 'futures', 'castilla', 'reserva', 'reserve', 'amateur', 'amateure', 'filial', 'espoir', 'espoirs', 'b', 'c', 'atlético b', 'atletico b', 'atlético c', 'atletico c', 'atlètic', 'atletic', 'barcelona b', 'filial b')
			),
			'u19' => array(
				'enabled' => !empty($options['import_u19']),
				'manual_url' => isset($options['u19_url']) ? trim((string) $options['u19_url']) : '',
				'source_dump' => isset($options['source_dump_u19']) ? trim((string) $options['source_dump_u19']) : '',
				'team_type' => 'u19',
				'labels' => array('u19', 'u18', 'u17', 'u16')
			)
		);
		$u23UsedU19LikeSource = false;
		$u23UsedUrl = '';

		foreach ($targets as $key => $cfg) {
			if (!$cfg['enabled']) {
				continue;
			}
			self::emitProgress($options, 'Suche Subteam: ' . strtoupper($key));
			$result[$key]['message'] = 'not found';
			$subUrl = $cfg['manual_url'];
			$subDump = isset($cfg['source_dump']) ? trim((string) $cfg['source_dump']) : '';
			$detectedSource = '';
			if (strlen($subDump)) {
				$dumpUrl = self::extractSourceUrlFromDump($subDump);
				if (strlen($dumpUrl)) {
					$subUrl = $dumpUrl;
				} elseif (!strlen($subUrl)) {
					$subUrl = $mainUrl . '#manual-' . $key;
				}
				$detectedSource = 'manual-dump';
			}
			if (!strlen($subUrl) && !strlen($subDump)) {
				// The main club source already contains the team switcher on TM. Reuse
				// it so Reserve/U19 can be discovered without another request.
				$subUrl = self::findSubTeamUrlFromClubPage($mainUrl, $mainName, $cfg['labels'], $mainSourceDump);
				if (strlen($subUrl)) {
					$detectedSource = 'clubpage';
				}
			}
			if (!strlen($subUrl) && !strlen($subDump)) {
				$subUrl = self::findSubTeamUrl($baseHost, $mainName, $cfg['labels']);
				if (strlen($subUrl)) {
					$detectedSource = 'search';
				}
			}
			if (!strlen($subUrl) && !strlen($subDump) && $key === 'u23') {
				$mainClubId = self::extractClubIdFromUrl($mainUrl);
				$queries = array(
					array('suffix' => ' II', 'source' => 'search-ii'),
					array('suffix' => ' Next Gen', 'source' => 'search-next-gen'),
					array('suffix' => ' Futures', 'source' => 'search-futures'),
					array('suffix' => ' Castilla', 'source' => 'search-castilla'),
					array('suffix' => ' Espoir', 'source' => 'search-espoir'),
					array('suffix' => ' Espoirs', 'source' => 'search-espoirs'),
					array('suffix' => ' B', 'source' => 'search-b'),
					array('suffix' => ' C', 'source' => 'search-c'),
					array('suffix' => ' Reserva', 'source' => 'search-reserva'),
					array('suffix' => ' Reserve', 'source' => 'search-reserve'),
					array('suffix' => ' Atlètic', 'source' => 'search-atletic'),
					array('suffix' => ' Atletic', 'source' => 'search-atletic-ascii'),
				);
				foreach ($queries as $q) {
					$subUrl = self::findFirstDifferentClubByQuery($baseHost, trim($mainName . $q['suffix']), $mainClubId);
					if (strlen($subUrl)) {
						$detectedSource = $q['source'];
						break;
					}
				}
			}
			if (!strlen($subUrl) && !strlen($subDump) && $key === 'u19') {
				$mainClubId = self::extractClubIdFromUrl($mainUrl);
				$queries = $u23UsedU19LikeSource
					? array(
						array('suffix' => ' U18', 'source' => 'search-u18-after-u19-reserve'),
						array('suffix' => ' U17', 'source' => 'search-u17-after-u19-reserve'),
						array('suffix' => ' U16', 'source' => 'search-u16-after-u19-reserve'),
					)
					: array(
						array('suffix' => ' U19', 'source' => 'search-u19'),
						array('suffix' => ' U18', 'source' => 'search-u18'),
						array('suffix' => ' U17', 'source' => 'search-u17'),
						array('suffix' => ' U16', 'source' => 'search-u16'),
					);
				foreach ($queries as $q) {
					$subUrl = self::findFirstDifferentClubByQuery($baseHost, trim($mainName . $q['suffix']), $mainClubId);
					if (strlen($subUrl)) {
						$detectedSource = $q['source'];
						break;
					}
				}
			}
			if (strlen($subUrl) && !strlen($subDump)) {
				$mainClubId = self::extractClubIdFromUrl($mainUrl);
				$candidateClubId = self::extractClubIdFromUrl($subUrl);
				if ($candidateClubId > 0 && $mainClubId > 0 && $candidateClubId === $mainClubId) {
					if ($key === 'u23') {
						$subUrl = self::findFirstDifferentClubByQuery($baseHost, trim($mainName . ' II'), $mainClubId);
						if (strlen($subUrl)) {
							$detectedSource = 'search-ii-forced';
						}
					} else {
						$forcedSuffixes = $u23UsedU19LikeSource ? array(' U18', ' U17', ' U16') : array(' U19', ' U18', ' U17', ' U16');
						foreach ($forcedSuffixes as $suffix) {
							$subUrl = self::findFirstDifferentClubByQuery($baseHost, trim($mainName . $suffix), $mainClubId);
							if (strlen($subUrl)) {
								$detectedSource = 'search-' . strtolower(trim($suffix)) . '-forced';
								break;
							}
						}
					}
				}
			}
			if (!strlen($subUrl)) {
				$result[$key]['message'] = ($key === 'u23')
					? 'not found (clubpage/search; tried II/U23/U22/U21/U20/U19/B/C/Reserve/Castilla/Espoir)'
					: 'not found (clubpage/search; tried U19/U18/U17/U16)';
				self::emitProgress($options, strtoupper($key) . ': nicht gefunden');
				continue;
			}
			try {
				if (!strlen($subDump)) {
					try {
						$ctx = self::fetchClubContextFromTransfermarktDataApi(self::parseClubUrl($subUrl));
					} catch (\Throwable $apiLoadException) {
						$ctx = self::loadClubContext($subUrl, '', false);
					}
				} else {
					$ctx = self::loadClubContext($subUrl, $subDump, false);
				}
				if (isset($ctx['source']) && $ctx['source'] === 'transfermarkt-data-api') {
					$detectedSource = strlen($detectedSource) ? ($detectedSource . '+data-api') : 'data-api';
					self::emitProgress($options, strtoupper($key) . ': Kader automatisch über Transfermarkt-Daten-API geladen');
				}
				if ($key === 'u23') {
                    if (self::familyTeamType((string)($ctx['header']['name']??''))!=='reserve'
                        || (int)$ctx['parsed']['club_id']===self::extractClubIdFromUrl($mainUrl)) {
                        $result[$key]['message']='Die gewählte Quelle ist keine eigenständige Reservemannschaft.';
                        continue;
                    }
					$u23UsedUrl = $subUrl;
					$detectedLower = function_exists('mb_strtolower') ? mb_strtolower((string) $detectedSource, 'UTF-8') : strtolower((string) $detectedSource);
					$urlLower = function_exists('mb_strtolower') ? mb_strtolower((string) $subUrl, 'UTF-8') : strtolower((string) $subUrl);
					$u23UsedU19LikeSource = (strpos($detectedLower, 'u19') !== false || strpos($urlLower, 'u19') !== false);
					$linked=ReserveTeamsDataService::getLinkedClubsByClubId($db,$parentClubId);
                    $reserveTeamId=(int)($linked['reserve_club_id']??0);
                    if (!$reserveTeamId) {
                        self::emitProgress($options,'Reserveimport übersprungen. Eine genehmigte Reservemannschaft fehlt.');
                        continue;
                    }
                    $reserveOptions=array_replace($options,['source_competition'=>(string)(($ctx['header']['league']??'')?:($ctx['header']['league_code']??'')),
                        'source_country'=>(string)($ctx['header']['country']??'')]);
					$land = self::resolveLeagueCountry($db, $leagueId);
					$salary = (string) max(1000, (int) ($budget / 500));
					$importedPlayers = self::importPlayersIntoExistingTeam(
						$db,
						$ctx['squad'],
						$ctx['parsed'],
						$land,
						$reserveTeamId,
						'u23',
						$salary,
						'3',
						$reserveOptions,
						true,
						array($parentClubId, $reserveTeamId)
					);
					$result[$key]['imported'] = ($importedPlayers > 0);
					$result[$key]['team_id'] = (int) $reserveTeamId;
					$result[$key]['players_imported'] = (int) $importedPlayers;
					$result[$key]['message'] = ($importedPlayers > 0)
						? ('ok via ' . $detectedSource . ' [' . $subUrl . ']' )
						: ('0 players imported via ' . $detectedSource . ' [' . $subUrl . '] (all duplicates or wrong subteam match)');
					self::emitProgress($options, 'U23 importiert: ' . (int) $importedPlayers . ' Spieler');
				} else {
					if (strlen($u23UsedUrl) && $subUrl === $u23UsedUrl && !strlen($subDump)) {
						$mainClubId = self::extractClubIdFromUrl($mainUrl);
						$retryQueries = array(
							array('suffix' => ' U18', 'source' => 'search-u18-after-u23-url-collision'),
							array('suffix' => ' U17', 'source' => 'search-u17-after-u23-url-collision'),
							array('suffix' => ' U16', 'source' => 'search-u16-after-u23-url-collision'),
						);
						foreach ($retryQueries as $rq) {
							$retryUrl = self::findFirstDifferentClubByQuery($baseHost, trim($mainName . $rq['suffix']), $mainClubId);
							if (!strlen($retryUrl) || $retryUrl === $subUrl) { continue; }
							$subUrl = $retryUrl;
							$detectedSource = $rq['source'];
							$ctx = self::loadClubContext($subUrl, $subDump, false);
							break;
						}
					}
					$links = ReserveTeamsDataService::getLinkedClubsByClubId($db, $parentClubId);
					$reserveTeamId = isset($links['reserve_club_id']) ? (int) $links['reserve_club_id'] : 0;
					$importedPlayers = self::importYouthPlayersFromSquad($db, $ctx['squad'], $parentClubId, $reserveTeamId, $ctx['header'], $options);
					$fallbackUsed = '';
					if ($importedPlayers <= 0 && !strlen($subDump)) {
						$mainClubId = self::extractClubIdFromUrl($mainUrl);
						$fallbackQueries = array(
							array('suffix' => ' U18', 'source' => 'search-u18-after-empty'),
							array('suffix' => ' U17', 'source' => 'search-u17-after-empty'),
							array('suffix' => ' U16', 'source' => 'search-u16-after-empty'),
						);
						foreach ($fallbackQueries as $fq) {
							$fallbackUrl = self::findFirstDifferentClubByQuery($baseHost, trim($mainName . $fq['suffix']), $mainClubId);
							if (!strlen($fallbackUrl) || $fallbackUrl === $subUrl) {
								continue;
							}
							try {
								$fctx = self::loadClubContext($fallbackUrl, '', false);
								$fImported = self::importYouthPlayersFromSquad($db, $fctx['squad'], $parentClubId, $reserveTeamId, $fctx['header'], $options);
								if ($fImported > 0) {
									$importedPlayers = (int) $fImported;
									$fallbackUsed = $fq['source'] . ' [' . $fallbackUrl . ']';
									break;
								}
							} catch (\Throwable $ignore) {
								// try next fallback
							}
						}
					}
					$result[$key]['imported'] = ($importedPlayers > 0);
					$result[$key]['team_id'] = (int) $parentClubId;
					$result[$key]['players_imported'] = (int) $importedPlayers;
					$result[$key]['message'] = ($importedPlayers > 0)
						? ('ok via ' . $detectedSource . ' [' . $subUrl . ']' )
						: ('0 players imported via ' . $detectedSource . ' [' . $subUrl . '] (all duplicates or wrong subteam match)');
					self::emitProgress($options, 'U19 importiert: ' . (int) $importedPlayers . ' Spieler');
				}
			} catch (\Throwable $e) {
				$result[$key]['message'] = 'error via ' . $detectedSource . ': ' . $e->getMessage();
				self::emitProgress($options, strtoupper($key) . '-Importfehler: ' . $e->getMessage());
			}
			// No artificial pause between sub-team imports: keeps admin import responsive.
		}

		return $result;
	}

	private static function findSubTeamUrl($baseHost, $clubName, array $labels) {
		$query = trim($clubName);
		if (!strlen($query)) {
			return '';
		}
		$isYouthTarget = in_array('u19', $labels, true) && !in_array('ii', $labels, true);
		$apiSuffixes = $isYouthTarget
			? array(' U19', ' U18', ' U17', ' U16')
			: array(' II', ' U23', ' U21', ' U20', ' U19', ' B', ' Reserve', ' Castilla');
		// Austrian academies often omit the first-team prefix: "SK Sturm Graz"
		// is listed as "AKA Steiermark - Sturm Graz U16".  Query both forms.
		$searchNames = array($query);
		$withoutPrefix = preg_replace('/^(?:SK|FC|SV|SC|VfB|TSV|FK|KRC|RKC|AS|US|SS|AC|NK)\s+/iu', '', $query);
		if (is_string($withoutPrefix) && strlen(trim($withoutPrefix)) && trim($withoutPrefix) !== $query) {
			$searchNames[] = trim($withoutPrefix);
		}
		$searchNames = array_values(array_unique($searchNames));
		foreach ($searchNames as $searchName) {
			foreach ($apiSuffixes as $apiSuffix) {
				$apiUrl = self::findFirstDifferentClubByDataApiQuery($baseHost, trim($searchName . $apiSuffix), 0);
				if (strlen($apiUrl)) {
					// TM often exposes a UEFA U19 page with no current squad next to
					// the academy team. Select only a candidate that can actually be
					// imported for the active season.
					$candidateClubId = self::extractClubIdFromUrl($apiUrl);
					try {
						$candidateSquad = self::fetchTransfermarktDataApi('club/' . $candidateClubId . '/squad?season=' . rawurlencode(date('Y')));
						$assignments = isset($candidateSquad['squad']) && is_array($candidateSquad['squad']) ? $candidateSquad['squad'] : array();
						if (count($assignments)) {
							return $apiUrl;
						}
					} catch (\Throwable $ignore) {
						// Keep checking the next academy age group/candidate.
					}
				}
			}
		}
		$labelsLower = array();
		foreach ($labels as $l) {
			$labelsLower[] = function_exists('mb_strtolower') ? mb_strtolower($l, 'UTF-8') : strtolower($l);
		}
		// Never rank a reserve side (e.g. "Sturm Graz II") as a youth team.
		$extraMarkers = $isYouthTarget
			? array('u19', 'u 19', 'u18', 'u 18', 'u17', 'u 17', 'u16', 'u 16', 'aka', 'akademie', 'academy', 'jugend')
			: array('ii', 'u23', 'u 23', 'u21', 'u 21', 'u20', 'u 20', 'u19', 'amateure', 'castilla', 'filial', 'reserve', 'espoir', 'espoirs', 'b', 'c', 'atlètic', 'atletic', 'barcelona b');
		foreach ($extraMarkers as $m) {
			if (!in_array($m, $labelsLower, true)) {
				$labelsLower[] = $m;
			}
		}
		$queries = array($query);
		$suffixes = array(' II', ' U23', ' U 23', ' U21', ' U 21', ' U20', ' U 20', ' Amateure', ' Castilla', ' Espoir', ' Espoirs', ' B', ' C', ' Atlètic', ' Atletic');
		foreach ($suffixes as $suffix) {
			$queries[] = trim($query . $suffix);
		}

		$bestHref = '';
		$bestScore = -1;
		foreach ($queries as $q) {
			$searchUrl = rtrim($baseHost, '/') . '/schnellsuche/ergebnis/schnellsuche?query=' . urlencode($q);
			$f = self::fetchUrl($searchUrl);
			$html = $f['html'];
			$doc = new DOMDocument();
			@$doc->loadHTML('<?xml encoding="UTF-8">' . $html);
			$xpath = new DOMXPath($doc);
			$nodes = $xpath->query("//a[contains(@href,'/startseite/verein/')]");
			for ($i = 0; $i < $nodes->length; $i++) {
				$a = $nodes->item($i);
				if (!$a instanceof DOMElement) {
					continue;
				}
				$href = $a->getAttribute('href');
				$text = self::_normText($a->textContent);
				$textLower = function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
				if (self::isExcludedSubTeamCandidate($textLower, $href)) {
					continue;
				}
				$score = 0;
				foreach ($labelsLower as $marker) {
					if (self::containsMarker($textLower, $marker) || self::containsMarker((function_exists('mb_strtolower') ? mb_strtolower((string) $href, 'UTF-8') : strtolower((string) $href)), $marker)) {
						$score += 3;
					}
				}
				// Favor results that contain the base club name in the text.
				$mainLower = function_exists('mb_strtolower') ? mb_strtolower(self::_normText($clubName), 'UTF-8') : strtolower(self::_normText($clubName));
				if (strlen($mainLower) && ((function_exists('mb_strpos') ? mb_strpos($textLower, $mainLower, 0, 'UTF-8') : strpos($textLower, $mainLower)) !== false)) {
					$score += 2;
				}
				if ($score <= 0) {
					continue;
				}
				if ($score > $bestScore) {
					if (stripos($href, 'http') !== 0) {
						$href = rtrim($baseHost, '/') . '/' . ltrim($href, '/');
					}
					$bestHref = $href;
					$bestScore = $score;
				}
			}
			if ($bestScore >= 5) {
				break; // strong match found
			}
		}
		return $bestHref;
	}

	private static function findSubTeamUrlFromClubPage($mainClubUrl, $mainClubName, array $labels, $sourceHtml = '') {
		$url = trim((string) $mainClubUrl);
		if (!strlen($url)) {
			return '';
		}
		$html = is_string($sourceHtml) ? trim($sourceHtml) : '';
		if (!strlen($html)) {
			try {
				$f = self::fetchUrl($url);
				$html = $f['html'];
			} catch (\Throwable $e) {
				return '';
			}
		}
		$baseHost = 'https://www.transfermarkt.de';
		$host = @parse_url($url, PHP_URL_HOST);
		if (is_string($host) && strlen($host) && stripos($host, 'transfermarkt.') !== false) {
			$baseHost = 'https://' . $host;
		} elseif (stripos($url, 'transfermarkt.co.uk') !== false) {
			$baseHost = 'https://www.transfermarkt.co.uk';
		} elseif (stripos($url, 'transfermarkt.ch') !== false) {
			$baseHost = 'https://www.transfermarkt.ch';
		}
		$doc = new DOMDocument();
		@$doc->loadHTML('<?xml encoding="UTF-8">' . $html);
		$xpath = new DOMXPath($doc);

		$markers = array();
		foreach ($labels as $l) {
			$markers[] = function_exists('mb_strtolower') ? mb_strtolower($l, 'UTF-8') : strtolower($l);
		}
		// Typical aliases on TM for second teams.
		foreach ($labels as $m) {
			$m = function_exists('mb_strtolower') ? mb_strtolower($m, 'UTF-8') : strtolower($m);
			if (!in_array($m, $markers, true)) {
				$markers[] = $m;
			}
		}
		// Add aliases per target type only.
		if (in_array('u19', $markers, true)) {
			foreach (array('u19', 'u 19') as $m) {
				if (!in_array($m, $markers, true)) {
					$markers[] = $m;
				}
			}
		}
		if (in_array('ii', $markers, true) || in_array('u23', $markers, true) || in_array('u21', $markers, true) || in_array('u20', $markers, true) || in_array('castilla', $markers, true) || in_array('b', $markers, true) || in_array('c', $markers, true)) {
			foreach (array('ii', 'u23', 'u 23', 'u21', 'u 21', 'u20', 'u 20', 'amateure', 'castilla', 'filial', 'reserve', 'b', 'c') as $m) {
				if (!in_array($m, $markers, true)) {
					$markers[] = $m;
				}
			}
		}
		$mainNameLower = function_exists('mb_strtolower') ? mb_strtolower(self::_normText((string) $mainClubName), 'UTF-8') : strtolower(self::_normText((string) $mainClubName));

		$candidates = array();
		$nodes = $xpath->query("//a[contains(@href,'/verein/')]");
		for ($i = 0; $i < $nodes->length; $i++) {
			$a = $nodes->item($i);
			if (!$a instanceof DOMElement) {
				continue;
			}
			$href = trim((string) $a->getAttribute('href'));
			if (!strlen($href) || strpos($href, '/verein/') === false) {
				continue;
			}
			$text = self::_normText($a->textContent . ' ' . $a->getAttribute('title'));
			$candidates[] = array('href' => $href, 'text' => $text);
		}

		// Some TM pages have dropdown options for team switch.
		$optNodes = $xpath->query("//option[contains(@value,'/verein/')]");
		for ($i = 0; $i < $optNodes->length; $i++) {
			$o = $optNodes->item($i);
			if (!$o instanceof DOMElement) {
				continue;
			}
			$href = trim((string) $o->getAttribute('value'));
			if (!strlen($href) || strpos($href, '/verein/') === false) {
				continue;
			}
			$text = self::_normText($o->textContent);
			$candidates[] = array('href' => $href, 'text' => $text);
		}

		$bestHref = '';
		$bestScore = -1;
		foreach ($candidates as $c) {
			$textLower = function_exists('mb_strtolower') ? mb_strtolower($c['text'], 'UTF-8') : strtolower($c['text']);
			$hrefLower = function_exists('mb_strtolower') ? mb_strtolower($c['href'], 'UTF-8') : strtolower($c['href']);
			if (strlen($mainNameLower) && ((function_exists('mb_strpos') ? mb_strpos($textLower, $mainNameLower, 0, 'UTF-8') : strpos($textLower, $mainNameLower)) === false)) {
				continue;
			}
			if (self::isExcludedSubTeamCandidate($textLower, $c['href'])) {
				continue;
			}
			$score = 0;
			foreach ($markers as $marker) {
				if (self::containsMarker($textLower, $marker)) {
					$score += 3;
				}
				if (self::containsMarker($hrefLower, $marker)) {
					$score += 2;
				}
			}
			if ($score <= 0) {
				continue;
			}
			$href = $c['href'];
			if (stripos($href, 'http') !== 0) {
				$href = rtrim($baseHost, '/') . '/' . ltrim($href, '/');
			}
			if ($score > $bestScore) {
				$bestScore = $score;
				$bestHref = $href;
			}
		}
		return $bestHref;
	}

	private static function isExcludedSubTeamCandidate($textLower, $href) {
		$t = (string) $textLower;
		$h = function_exists('mb_strtolower') ? mb_strtolower((string) $href, 'UTF-8') : strtolower((string) $href);
		return (strpos($t, 'uefa') !== false) || (strpos($h, 'uefa') !== false);
	}

	private static function containsMarker($haystackLower, $markerLower) {
		$h = (string) $haystackLower;
		$m = trim((string) $markerLower);
		if ($m === '') return false;
		if ($m === 'b' || $m === 'c') {
			// Avoid broad false positives; match standalone letter tokens only.
			return (bool) preg_match('/(?:^|[^a-z0-9])' . preg_quote($m, '/') . '(?:$|[^a-z0-9])/u', $h);
		}
		return (strpos($h, $m) !== false);
	}

	private static function extractClubIdFromUrl($url) {
		$url = (string) $url;
		if (preg_match('#/verein/(\d+)#', $url, $m)) {
			return (int) $m[1];
		}
		return 0;
	}

	private static function findFirstDifferentClubByQuery($baseHost, $query, $excludeClubId) {
		$query = trim((string) $query);
		if (!strlen($query)) {
			return '';
		}
		$apiUrl = self::findFirstDifferentClubByDataApiQuery($baseHost, $query, $excludeClubId);
		if (strlen($apiUrl)) {
			return $apiUrl;
		}
		try {
			$searchUrl = rtrim($baseHost, '/') . '/schnellsuche/ergebnis/schnellsuche?query=' . urlencode($query);
			$f = self::fetchUrl($searchUrl);
		} catch (\Throwable $e) {
			return '';
		}
		$doc = new DOMDocument();
		@$doc->loadHTML('<?xml encoding="UTF-8">' . $f['html']);
		$xpath = new DOMXPath($doc);
		$nodes = $xpath->query("//a[contains(@href,'/startseite/verein/')]");
		for ($i = 0; $i < $nodes->length; $i++) {
			$a = $nodes->item($i);
			if (!$a instanceof DOMElement) {
				continue;
			}
			$href = (string) $a->getAttribute('href');
			if (!preg_match('#/verein/(\d+)#', $href, $m)) {
				continue;
			}
			$clubId = (int) $m[1];
			if ($excludeClubId > 0 && $clubId === (int) $excludeClubId) {
				continue;
			}
			if (stripos($href, 'http') !== 0) {
				$href = rtrim($baseHost, '/') . '/' . ltrim($href, '/');
			}
			return $href;
		}
		return '';
	}

	private static function findFirstDifferentClubByDataApiQuery($baseHost, $query, $excludeClubId,string $confirmedSuffix='') {
		$query = trim((string) $query);
		if (!strlen($query)) return '';
		try {
			$search = self::fetchTransfermarktDataApi('quick-search?term=' . rawurlencode($query));
			$clubIds = isset($search['result']['clubIds']) && is_array($search['result']['clubIds']) ? $search['result']['clubIds'] : array();
			foreach ($clubIds as $candidateIdRaw) {
				$candidateId = (int) $candidateIdRaw;
				if ($candidateId < 1 || ((int) $excludeClubId > 0 && $candidateId === (int) $excludeClubId)) continue;
				$club = self::fetchTransfermarktDataApi('club/' . $candidateId);
				$mainClubId = isset($club['baseDetails']['mainClubId']) ? (int) $club['baseDetails']['mainClubId'] : 0;
				if ((int) $excludeClubId > 0 && $mainClubId > 0 && $mainClubId !== (int) $excludeClubId) continue;
                if ($confirmedSuffix!=='' && ($mainClubId!==(int)$excludeClubId
                    || !preg_match('~(?:^|[ -])'.preg_quote($confirmedSuffix,'~').'$~iu',trim((string)($club['name']??''))))) continue;
				$relativeUrl = isset($club['relativeUrl']) ? trim((string) $club['relativeUrl']) : '';
				if (!strlen($relativeUrl)) continue;
				if (stripos($relativeUrl, 'http') === 0) return $relativeUrl;
				return rtrim((string) $baseHost, '/') . '/' . ltrim($relativeUrl, '/');
			}
		} catch (\Throwable $e) {}
		return '';
	}

    private static function validateClubFactsSource(string $html,int $clubId): void {
        $url=self::extractSourceUrlFromDump($html);
        if (strlen($html)>5_000_000 || !self::isTransfermarktHost(self::httpsHost($url))
            || self::extractClubIdFromUrl($url)!==$clubId
            || !str_contains((string)parse_url($url,PHP_URL_PATH),'/datenfakten/verein/')) {
            throw new InvalidArgumentException('Der Quelltext „Daten und Fakten“ gehört nicht zum ausgewählten Transfermarkt-Verein.');
        }
    }

    private static function mergeClubFacts(array $context,string $html): array {
        $parsed=$context['parsed'];
        $id=(int)$parsed['club_id'];
        if ($html==='') {
            $deadline=self::$clubNetworkDeadline;
            self::$clubNetworkDeadline=min($deadline??INF,microtime(true)+5);
            try {
                $url=rtrim($parsed['base_host'],'/').'/'.$parsed['slug'].'/datenfakten/verein/'.$id;
                $html=self::fetchClubHtmlWithFallbacks($url);
                self::validateClubFactsSource($html,$id);
            } catch (Throwable $error) {
                return $context;
            } finally {
                self::$clubNetworkDeadline=$deadline;
            }
        }
        $facts=self::parseClubHeader($html,$id);
        foreach (['short'=>'short_name','logo'=>'logo_url','stadium'=>'stadium_name','capacity'=>'stadium_capacity','country'=>'country'] as $key=>$field) {
            if (!empty($facts[$field]) && (empty($context['header'][$field]) || ($key==='logo'
                    && ClubImportMetadataService::crest($context['header'][$field],$id)===''))) {
                $context['header'][$field]=$facts[$field];
                $context['metadata_sources'][$key]='Transfermarkt · Daten und Fakten';
            }
        }
        $colors=self::parseClubColorsFromDatenfakten($html);
        if (!empty($colors['raw'])) {
            $context['colors']['raw']=$colors['raw'];
            foreach (['primary','secondary'] as $color) {
                if (!$colors[$color] || (!empty($context['colors'][$color]) && !empty($context['colors']['exact'])
                        && empty($colors['exact']))) continue;
                $context['colors'][$color]=$colors[$color];
                $context['metadata_sources'][$color]=!empty($colors['exact'])
                    ?'Transfermarkt · Farbmuster':'Transfermarkt · Farbnamen (Blueprint-Palette)';
            }
            if (!empty($colors['exact'])) $context['colors']['exact']=true;
        }
        return $context;
    }

	private static function loadClubContext($url, $sourceDump = '', $requireBiographicalData = false, bool $includeTeams = false, string $clubSourceDump = '', string $factsDump='') {
		$parsed = self::parseClubUrl($url);
		$requestedClubId = (int) $parsed['club_id'];
        if ($factsDump!=='') self::validateClubFactsSource($factsDump,$requestedClubId);
        if ($includeTeams && $clubSourceDump!=='') {
            $canonical=self::extractSourceUrlFromDump($clubSourceDump);
            if (strlen($clubSourceDump)>5_000_000 || !self::isTransfermarktHost(self::httpsHost($canonical))
                || self::extractClubIdFromUrl($canonical)!==$requestedClubId
                || !str_contains((string)parse_url($canonical,PHP_URL_PATH),'/startseite/verein/')) {
                throw new InvalidArgumentException('Der Quelltext der Vereinsstartseite gehört nicht zum ausgewählten Transfermarkt-Verein.');
            }
        }
		$html = '';
		$effectiveUrl = (string) $parsed['start_url'];
		$sourceDump = is_string($sourceDump) ? trim($sourceDump) : '';

		if (strlen($sourceDump)) {
            if (strlen($sourceDump) > 5_000_000) throw new InvalidArgumentException('Der Transfermarkt-Quelltext überschreitet 5 MB.');
			if (!self::isTmClubPageHtml($sourceDump)) {
				throw new Exception('Der hinterlegte Transfermarkt-Quelltext enthält keine gültigen Vereins- oder Kaderdaten. Der Import wurde vor dem Speichern abgebrochen.');
			}
			$html = $sourceDump;
			$dumpUrl = self::extractSourceUrlFromDump($sourceDump);
			if (strlen($dumpUrl)) {
				if (!self::isTransfermarktHost(self::httpsHost($dumpUrl))) {
                    throw new InvalidArgumentException('Der Quelltext verweist auf eine andere Datenquelle.');
                }
                $dumpClubId = self::extractClubIdFromUrl($dumpUrl);
				if ($dumpClubId > 0 && $requestedClubId > 0 && $dumpClubId !== $requestedClubId) {
					throw new Exception(
						'Der Transfermarkt-Link gehört zu Vereins-ID ' . $requestedClubId
						. ', der eingefügte Quelltext jedoch zu Vereins-ID ' . $dumpClubId
						. '. Der falsche Verein wird nicht als Hauptteam gespeichert.'
					);
				}
				$effectiveUrl = $dumpUrl;
			}
		} elseif ($clubSourceDump!=='') {
            $html=$clubSourceDump;
		} else {
			try {
				$html = self::fetchClubHtmlWithFallbacks($parsed['start_url']);
				$effectiveUrl = $parsed['start_url'];
			} catch (\Throwable $webException) {
				// Hosting IPs frequently receive only TM's 2414-byte bot page. The
				// data API supplies the same club/squad data without manual sources.
				try {
					$context=self::fetchClubContextFromTransfermarktDataApi($parsed);
                    return $includeTeams?self::mergeClubFacts($context,$factsDump):$context;
				} catch (\Throwable $apiException) {
					throw $webException;
				}
			}
		}

        $sourceId=self::extractClubIdFromUrl(self::extractSourceUrlFromDump($html));
        if ($sourceId && $sourceId!==$requestedClubId) {
            throw new DomainException('Die Transfermarkt-Seite lieferte einen anderen Verein als den angeforderten.');
        }
		if (self::isTransfermarktHost(self::httpsHost($effectiveUrl))
            && preg_match('#https://[^/]+/([a-z0-9_-]+)/#i', $effectiveUrl, $em)) {
			$parsed['slug'] = $em[1];
		}
		$header = self::parseClubHeader($html,$requestedClubId);
        $metadataSources=[];
        $clubPage='';
        if ($includeTeams) {
            if ($clubSourceDump!=='') {
                $clubPage=$clubSourceDump;
            } elseif ($sourceDump!=='' && !str_contains($effectiveUrl,'/startseite/verein/')) {
                try {
                    $candidate=self::fetchClubHtmlWithFallbacks($parsed['start_url']);
                    if (self::extractClubIdFromUrl(self::extractSourceUrlFromDump($candidate))===$requestedClubId) $clubPage=$candidate;
                } catch (Throwable $error) {
                    error_log('Transfermarkt-Vereinsstartseite '.$requestedClubId.': '.$error->getMessage());
                }
            } else {
                $clubPage=$html;
            }
            if ($clubPage!=='') {
                $clubHeader=self::parseClubHeader($clubPage,$requestedClubId);
                foreach (['name'=>'name','short'=>'short_name','logo'=>'logo_url','stadium'=>'stadium_name',
                    'capacity'=>'stadium_capacity','country'=>'country','league'=>'league','league_code'=>'league_code'] as $key=>$field) {
                    if (empty($clubHeader[$field])) continue;
                    if ($field==='logo_url' && ClubImportMetadataService::crest($clubHeader[$field],$requestedClubId)==='') continue;
                    $header[$field]=$clubHeader[$field];
                    $metadataSources[$key]='Transfermarkt · Vereinsstartseite';
                }
            }
            $header['logo_url']=ClubImportMetadataService::crest((string)($header['logo_url']??''),$requestedClubId);
        }
		$colors = array('raw' => null, 'primary' => null, 'secondary' => null);
        if ($includeTeams) {
            $metadata=self::mergeClubFacts(['parsed'=>$parsed,'header'=>$header,'colors'=>$colors,'metadata_sources'=>$metadataSources],$factsDump);
            $deadline=self::$clubNetworkDeadline;
            self::$clubNetworkDeadline=min($deadline??INF,microtime(true)+6);
            try {
                if (!$metadata['header']['short_name'] || !$metadata['header']['logo_url'] || !$metadata['header']['country']
                    || !$metadata['header']['stadium_name'] || !$metadata['header']['stadium_capacity']
                    || empty($metadata['colors']['exact']) || empty($metadata['colors']['primary']) || empty($metadata['colors']['secondary'])) {
                    $fallback=self::fetchClubMetadataFromDataApi($requestedClubId);
                    foreach (['short'=>'short_name','logo'=>'logo_url','stadium'=>'stadium_name','capacity'=>'stadium_capacity','country'=>'country'] as $key=>$field) {
                        if (empty($metadata['header'][$field]) && !empty($fallback['header'][$field])) {
                            $metadata['header'][$field]=$fallback['header'][$field];
                            $metadata['metadata_sources'][$key]='Transfermarkt · Vereinsdaten';
                        }
                    }
                    foreach (['primary','secondary'] as $color) {
                        if ((!empty($metadata['colors']['exact']) && !empty($metadata['colors'][$color])) ||
                            !preg_match('/^#[a-f0-9]{6}$/iD',(string)($fallback['colors'][$color]??''))) continue;
                        $metadata['colors'][$color]=$fallback['colors'][$color];
                        $metadata['metadata_sources'][$color]='Transfermarkt · Vereinsdaten';
                    }
                }
            } catch (Throwable $error) {
                // Keep the verified HTML values when the complementary data is unavailable.
            } finally {
                self::$clubNetworkDeadline=$deadline;
            }
            $header=$metadata['header'];
            $colors=$metadata['colors'];
            $metadataSources=$metadata['metadata_sources'];
        } else {
		try {
			$dfUrl = rtrim((string) $parsed['base_host'], '/') . '/' . $parsed['slug'] . '/datenfakten/verein/' . $parsed['club_id'];
			$dfFetch = self::fetchClubHtmlWithFallbacks($dfUrl);
            if (self::extractClubIdFromUrl(self::extractSourceUrlFromDump($dfFetch))===$requestedClubId) {
                $colors = self::parseClubColorsFromDatenfakten($dfFetch);
                $metadataSources['colors']='Transfermarkt · Daten und Fakten';
                if ($includeTeams && empty($colors['exact'])) {
                    $colors['primary']=$colors['secondary']=null;
                }
            }
		} catch (\Throwable $e) {
			$colors = array('raw' => null, 'primary' => null, 'secondary' => null);
		}
        }

		$squadHtml = $html;
		if (!strlen($sourceDump)) {
			try {
				$squadHtml = self::fetchExtendedSquadHtmlWithFallbacks($parsed['squad_url']);
			} catch (\Throwable $e) {
				if ($requireBiographicalData) {
					throw $e;
				}
				// Reserve/youth discovery must keep working on hosts that block the
				// extended page. Their existing compact/profile fallback remains active.
				$squadHtml = $html;
			}
		} elseif (!self::hasExtendedSquadBiographicalColumns($sourceDump)) {
			try {
				$squadHtml = self::fetchExtendedSquadHtmlWithFallbacks($parsed['squad_url']);
			} catch (\Throwable $e) {
				if ($requireBiographicalData) {
					throw new Exception(
						'Der eingefügte Transfermarkt-Quelltext stammt nur aus der Kompakt-/Startseite und enthält keine Spalten für Größe und Fuß. '
						. 'Die erweiterte Kaderseite konnte vom Server nicht geladen werden. Bitte den Quelltext von ' . $parsed['squad_url'] . ' einfügen.'
					);
				}
				$squadHtml = $html;
			}
		}

        $squadSourceId=self::extractClubIdFromUrl(self::extractSourceUrlFromDump($squadHtml));
        if ($squadSourceId && $squadSourceId!==$requestedClubId) {
            throw new DomainException('Der Kader gehört zu einem anderen Transfermarkt-Verein.');
        }

		$squad = self::parseSquadFromStartseite($squadHtml);
		if (!count($squad) && $squadHtml !== $html) {
			$squad = self::parseSquadFromStartseite($html);
		}
		// A compact/manual source can identify the club even when its extended
		// table is unavailable. Enrich the complete squad automatically via the
		// Transfermarkt data API before falling back to random individual values.
		if (!self::hasExtendedSquadBiographicalColumns($squadHtml)) {
			try {
				$apiSquad = self::fetchSquadFromTransfermarktDataApi($parsed['club_id'], isset($parsed['season_id']) ? $parsed['season_id'] : '');
				if (count($apiSquad)) {
					$squad = $apiSquad;
				}
			} catch (\Throwable $e) {}
		}
		$heightRows = 0;
		$footRows = 0;
		foreach ($squad as $squadPlayer) {
			if (isset($squadPlayer['groesse']) && (int) $squadPlayer['groesse'] >= 140 && (int) $squadPlayer['groesse'] <= 220) {
				$heightRows++;
			}
			if (isset($squadPlayer['starker_fuss']) && in_array((string) $squadPlayer['starker_fuss'], array('links', 'rechts', 'beidfuessig'), true)) {
				$footRows++;
			}
		}
		if ($requireBiographicalData && count($squad) && ($heightRows === 0 || $footRows === 0)) {
			throw new Exception(
				'Der Transfermarkt-Import wurde vor dem Speichern abgebrochen: Die ausgelesene Kaderseite enthält keine verwertbaren Werte für Größe und/oder Fuß. '
				. 'Bitte den vollständigen Quelltext der erweiterten Kaderseite ' . $parsed['squad_url'] . ' verwenden.'
			);
		}
		return array('parsed' => $parsed, 'header' => $header, 'colors' => $colors, 'squad' => $squad, 'source' => 'web',
            'teams' => $includeTeams ? self::relatedTeamLinks($clubPage ?: $html, $parsed) : [], 'metadata_sources'=>$metadataSources);
	}

	private static function fetchExtendedSquadHtmlWithFallbacks($url) {
		$url = trim((string) $url);
		$errors = array();
		try {
			$html = self::fetchClubHtmlWithFallbacks($url);
			if (self::hasExtendedSquadBiographicalColumns($html)) {
				return $html;
			}
			$errors[] = 'Standardabruf lieferte keine Spalten Größe/Fuß';
		} catch (\Throwable $e) {
			$errors[] = trim((string) $e->getMessage());
		}

		// A formally valid TM response may still be a compact page or bot/consent
		// page. Force the readable mirror and validate the required columns.
		$candidates = array_merge(array($url), self::buildAlternateTransfermarktUrls($url));
		$candidates = array_values(array_unique(array_filter($candidates, 'strlen')));
		foreach ($candidates as $candidateUrl) {
			$mirror = self::fetchViaJinaMirror($candidateUrl, 30);
			if ($mirror !== null && self::hasExtendedSquadBiographicalColumns($mirror)) {
				return $mirror;
			}
		}

		throw new Exception('Erweiterte Transfermarkt-Kaderseite nicht verfügbar. ' . implode(' | ', array_filter($errors, 'strlen')));
	}

	/**
	 * Lädt TM-HTML mit Jina-Mirror-Fallback (TM blockiert Server-Requests zunehmend).
	 */
	private static function fetchClubHtmlWithFallbacks($url) {
		$candidates = array_merge(array((string) $url), self::buildAlternateTransfermarktUrls($url));
		$candidates = array_values(array_unique(array_filter($candidates, 'strlen')));
		$attempts = array();

		// Ein HTTP-200 kann bei TM lediglich eine Consent-/Sperrseite sein. Deshalb
		// werden auch dann alle Domains geprüft, wenn der Transport formal erfolgreich war.
		foreach ($candidates as $candidateUrl) {
			$host = (string) (@parse_url($candidateUrl, PHP_URL_HOST) ?: $candidateUrl);
			try {
				$fetch = self::fetchUrl($candidateUrl);
				$html = (string) ($fetch['html'] ?? '');
				if (strlen($html) && !self::isTmBlockedOrConsentPage($html) && self::isTmClubPageHtml($html)) {
					return $html;
				}
				$attempts[] = $host . ': Antwort ohne Vereinsdaten (' . strlen($html) . ' Bytes)';
			} catch (\Throwable $e) {
				$attempts[] = $host . ': ' . trim((string) $e->getMessage());
			}
		}

		foreach ($candidates as $candidateUrl) {
			$host = (string) (@parse_url($candidateUrl, PHP_URL_HOST) ?: $candidateUrl);
			$mirror = self::fetchViaJinaMirror($candidateUrl);
			if ($mirror !== null && strlen(trim($mirror)) && self::isTmClubPageHtml($mirror)) {
				return $mirror;
			}
			$attempts[] = 'Mirror für ' . $host . ': keine Vereinsdaten';
		}

		foreach ($candidates as $candidateUrl) {
			$stream = self::fetchViaStreamContext($candidateUrl);
			$html = ($stream && isset($stream['html'])) ? (string) $stream['html'] : '';
			if (strlen($html) && !self::isTmBlockedOrConsentPage($html) && self::isTmClubPageHtml($html)) {
				return $html;
			}
		}

		$detail = count($attempts) ? (' Abrufwege: ' . implode(' | ', array_slice($attempts, 0, 8))) : '';
		throw new Exception(getMessage('transfermarkt_import_err_http') . $detail);
	}

	private static function extractSourceUrlFromDump($text) {
		$t = (string) $text;
		if (preg_match('/^\s*(?:Source\s+URL|URL\s+Source):\s*(\S+)/mi', $t, $m)) {
			return trim($m[1]);
		}
		if (preg_match('/<meta\s+[^>]*property=["\']og:url["\'][^>]*content=["\']([^"\']+)["\']/iu', $t, $m)
			|| preg_match('/<meta\s+[^>]*content=["\']([^"\']+)["\'][^>]*property=["\']og:url["\']/iu', $t, $m)
			|| preg_match('/<link\s+[^>]*rel=["\']canonical["\'][^>]*href=["\']([^"\']+)["\']/iu', $t, $m)
			|| preg_match('/<link\s+[^>]*href=["\']([^"\']+)["\'][^>]*rel=["\']canonical["\']/iu', $t, $m)) {
			$url = html_entity_decode(trim((string) $m[1]), ENT_QUOTES, 'UTF-8');
			if (stripos($url, 'transfermarkt.') !== false && preg_match('#^https?://#i', $url)) {
				return $url;
			}
		}
		return '';
	}

	private static function isTmBlockedOrConsentPage($html) {
		$h = (string) $html;
		if (strlen($h) < 400) {
			return true;
		}
		if (stripos($h, 'cf-browser-verification') !== false
			|| stripos($h, 'challenge-platform') !== false
			|| stripos($h, 'Just a moment') !== false) {
			return true;
		}
		if (stripos($h, 'Enable JavaScript and cookies') !== false
			&& stripos($h, 'Kader') === false
			&& stripos($h, 'data-header') === false) {
			return true;
		}
		if (stripos($h, 'Widerruf Tracking') !== false
			&& stripos($h, 'Kader') === false
			&& stripos($h, 'data-header') === false
			&& stripos($h, 'profil/spieler') === false) {
			return true;
		}
		return false;
	}

	private static function isTmClubPageHtml($html) {
		$h = (string) $html;
		if (self::isTmBlockedOrConsentPage($h)) {
			return false;
		}
		return (stripos($h, 'data-header') !== false)
			|| (stripos($h, 'Kader') !== false && stripos($h, 'Transfermarkt') !== false)
			|| (stripos($h, '/verein/') !== false && stripos($h, 'profil/spieler') !== false)
			|| (preg_match('/##\s*Kader\s+/u', $h) === 1);
	}

	private static function isPlausibleTransfermarktClubName($name) {
		$name = self::_normText((string) $name);
		if ($name === '' || mb_strlen($name, 'UTF-8') > 100) {
			return false;
		}
		return preg_match('/(?:\((?:first|reserve)\)\s*$)/iu', $name) !== 1;
	}

	/**
	 * TM-Kompaktansicht (2025+): Namen/Positionen in Mini-Tabellen, Stats in separater Tabelle ohne Links.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function parseSquadFromCompactLayout($text) {
		$text = (string) $text;
		$names = array();
		if (preg_match_all('/\|\s*([^|\n]+?)\s*\|\s*\R\|\s*---\s*\|\s*\R\|\s*([^|\n]+?)\s*\|/u', $text, $blocks, PREG_SET_ORDER)) {
			foreach ($blocks as $b) {
				$name = self::_normText($b[1]);
				$posLabel = self::_normText($b[2]);
				if (!strlen($name) || !strlen($posLabel)) {
					continue;
				}
				if (preg_match('/^(#|Spieler|Geb|Nat|Marktwert|Saison)/iu', $name)) {
					continue;
				}
				if (!preg_match('/torwart|verteidiger|mittelfeld|stürmer|außen|spitze|winger|back|midfield|forward|keeper/iu', $posLabel)) {
					continue;
				}
				$names[] = array('name' => $name, 'pos_label' => $posLabel);
			}
		}

		$stats = array();
		if (preg_match_all('/\|\s*(\d+|-)\s*\|\s*\|?\s*(\d{2})\.(\d{2})\.(\d{4})\s*\((\d+)\)/u', $text, $rows, PREG_SET_ORDER)) {
			foreach ($rows as $r) {
				$mw = 0;
				if (preg_match('/\|\s*([^|\n]*€[^|\n]*)\s*\|/u', $r[0], $mwM)) {
					$mw = self::parseMarketValueDe($mwM[1]);
				}
				$stats[] = array(
					'number' => $r[1],
					'birthday' => $r[4] . '-' . $r[3] . '-' . $r[2],
					'age' => (int) $r[5],
					'marktwert_eur' => $mw,
				);
			}
		}

		// Once the split tables lose a row, their positions no longer identify the same players.
		if (!count($names) || count($names)!==count($stats)) {
			return array();
		}

		$linkIndex = self::extractPlayerLinkIndexFromText($text);
		$out = array();
		$limit = min(count($names), count($stats));
		for ($i = 0; $i < $limit; $i++) {
			$n = $names[$i];
			$s = $stats[$i];
			$posMains = self::extractMainPositionsFromTransfermarktText($n['pos_label'], 3);
			$posMainCode = isset($posMains[0]) ? $posMains[0] : 'ZM';
			$posSecondCode = isset($posMains[1]) ? $posMains[1] : null;
			$posThirdCode = isset($posMains[2]) ? $posMains[2] : null;
			$posGroup = 'Mittelfeld';
			if ($posMainCode === 'T') {
				$posGroup = 'Torwart';
			} elseif (in_array($posMainCode, array('LV', 'IV', 'RV'), true)) {
				$posGroup = 'Abwehr';
			} elseif (in_array($posMainCode, array('LS', 'MS', 'RS'), true)) {
				$posGroup = 'Sturm';
			}

			$tmPlayerId = '';
			$profileHref = '';
			$key = self::normalizePlayerNameKey($n['name']);
			if (isset($linkIndex[$key])) {
				$tmPlayerId = (string) $linkIndex[$key]['id'];
				$profileHref = (string) $linkIndex[$key]['href'];
			}

			$out[] = array(
				'tm_player_id' => $tmPlayerId,
				'full_name' => $n['name'],
				'profile_href' => $profileHref,
				'position_main_code' => $posMainCode,
				'position_second_code' => $posSecondCode,
				'position_third_code' => $posThirdCode,
				'position_group' => $posGroup,
				'birthday' => $s['birthday'],
				'age' => $s['age'],
				'nation' => null,
				'marktwert_eur' => (int) $s['marktwert_eur'],
				'portrait_url' => null,
				'groesse' => null,
				'starker_fuss' => null,
				'number' => ($s['number'] !== '-' ? (int) $s['number'] : 0),
			);
		}
		return $out;
	}

	/**
	 * @return array<string,array{id:string,href:string}>
	 */
	private static function extractPlayerLinkIndexFromText($text) {
		$index = array();
		$t = (string) $text;
		if (preg_match_all('#\[\s*([^\]]+?)\s*\]\(([^)]*/profil/spieler/(\d+))\)#u', $t, $md, PREG_SET_ORDER)) {
			foreach ($md as $row) {
				$key = self::normalizePlayerNameKey($row[1]);
				if ($key !== '') {
					$index[$key] = array('id' => $row[3], 'href' => $row[2]);
				}
			}
		}
		if (preg_match_all('#https?://[^/\s]+/[^/\s]+/profil/spieler/(\d+)#u', $t, $urls, PREG_SET_ORDER)) {
			foreach ($urls as $row) {
				$id = $row[1];
				if (!in_array($id, array_column($index, 'id'), true)) {
					$index['__url_' . $id] = array('id' => $id, 'href' => $row[0]);
				}
			}
		}
		return $index;
	}

	private static function normalizePlayerNameKey($name) {
		$n = self::_normText($name);
		if (function_exists('mb_strtolower')) {
			$n = mb_strtolower($n, 'UTF-8');
		} else {
			$n = strtolower($n);
		}
		$n = preg_replace('/[^a-z0-9äöüß]+/u', '', $n);
		return (string) $n;
	}

	/**
	 * Extracts "Vereinsfarben" from Transfermarkt "Daten & Fakten" page.
	 *
	 * @return array{raw:?string,primary:?string,secondary:?string} hex colors (e.g. "#d00000")
	 */
	public static function parseClubColorsFromDatenfakten($html) {
		$doc = new DOMDocument();
		@$doc->loadHTML('<?xml encoding="UTF-8">' . (string) $html);
		$xpath = new DOMXPath($doc);

		$raw = '';
		$hexesFromSwatches = array();

		// Prefer table row where th contains "Vereinsfarben"
		$nodes = $xpath->query("//table//*[self::th or self::td][contains(normalize-space(.),'Vereinsfarben')]/parent::tr");
		if ($nodes && $nodes->length) {
			$tr = $nodes->item(0);
			if ($tr) {
				$labelCell = $xpath->query("./*[self::th or self::td][contains(normalize-space(.),'Vereinsfarben')]", $tr)->item(0);
				$valueCell = $labelCell ? $xpath->query("following-sibling::*[self::th or self::td][1]", $labelCell)->item(0) : null;
				if (!$valueCell) {
					$valueCell = $xpath->query("./td[last()]", $tr)->item(0);
				}
				if ($valueCell && $valueCell !== $labelCell) {
					$raw = self::_normText($valueCell->textContent);

					// Many TM pages show colors as swatches (no text). Extract from inline styles.
					$swatches = $xpath->query(".//*[contains(@style,'background') or contains(@style,'background-color')]", $valueCell);
					if ($swatches && $swatches->length) {
						for ($i = 0; $i < $swatches->length; $i++) {
							$el = $swatches->item($i);
							if (!($el instanceof DOMElement)) continue;
							$style = (string) $el->getAttribute('style');
							$hx = self::extractHexColorFromStyle($style);
							if ($hx && !in_array($hx, $hexesFromSwatches, true)) {
								$hexesFromSwatches[] = $hx;
							}
							if (count($hexesFromSwatches) >= 2) break;
						}
					}
				}
			}
		}

		// Fallback: regex on full text if DOM fails
		if (!$hexesFromSwatches && !strlen($raw)) {
			$txt = self::_normText(strip_tags((string) $html));
			if (preg_match('/Vereinsfarben\s*:\s*([^\n\r]+?)(?:Offizieller|Rechtsform|Anschrift|Tel|Fax|Homepage|Gründung|Mitglieder|Weitere|$)/u', $txt, $m)) {
				$raw = self::_normText($m[1]);
			}
		}

		$raw = self::_truncate(trim(str_replace(['&nbsp;',"\u{00A0}"],' ',$raw)), 128);
        if ($raw==='' && $hexesFromSwatches) $raw=implode(', ',$hexesFromSwatches);
		$mapped = count($hexesFromSwatches) ? $hexesFromSwatches : self::mapColorsToHexList($raw);
		$primary = isset($mapped[0]) ? $mapped[0] : null;
		$secondary = isset($mapped[1]) ? $mapped[1] : null;

		return array(
			'raw' => strlen($raw) ? $raw : null,
			'primary' => $primary,
			'secondary' => $secondary,
            'exact'=>(bool)$hexesFromSwatches || preg_match('/#[a-f0-9]{6}\b/i',$raw)===1
		);
	}

	private static function extractHexColorFromStyle($style) {
		$style = (string) $style;
		if (!strlen($style)) return null;
		if (preg_match('/#([0-9a-f]{3}|[0-9a-f]{6})\b/i', $style, $m)) {
			$h = strtolower('#' . $m[1]);
			if (strlen($h) === 4) {
				$h = '#' . $h[1] . $h[1] . $h[2] . $h[2] . $h[3] . $h[3];
			}
			return $h;
		}
		// rgb(...) or rgba(...)
		if (preg_match('/rgba?\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})/i', $style, $m)) {
			$r = max(0, min(255, (int) $m[1]));
			$g = max(0, min(255, (int) $m[2]));
			$b = max(0, min(255, (int) $m[3]));
			return sprintf('#%02x%02x%02x', $r, $g, $b);
		}
		return null;
	}

	/**
	 * @return array<int,string> list of hex colors like ["#d00000","#ffffff"]
	 */
	private static function mapColorsToHexList($raw) {
		$raw = self::_normText((string) $raw);
		if (!strlen($raw)) {
			return array();
		}
		$lower = function_exists('mb_strtolower') ? mb_strtolower($raw, 'UTF-8') : strtolower($raw);

		// 0) If raw already contains hex colors, prefer them (in order of appearance).
		if (preg_match_all('/#([0-9a-f]{3}|[0-9a-f]{6})\b/i', $raw, $hm)) {
			$hexes = array();
			foreach ($hm[0] as $h) {
				$h = strtolower((string) $h);
				// normalize short hex to 6-digit for consistency
				if (strlen($h) === 4) {
					$h = '#' . $h[1] . $h[1] . $h[2] . $h[2] . $h[3] . $h[3];
				}
				if (!in_array($h, $hexes, true)) {
					$hexes[] = $h;
				}
				if (count($hexes) >= 2) break;
			}
			if (count($hexes)) {
				return $hexes;
			}
		}

		// Normalize separators
		$lower = str_replace(array('/', ',', ';', '|', '•', '·'), '-', $lower);
		$lower = preg_replace('/\s+und\s+/u', '-', $lower);
		$lower = preg_replace('/\s*&\s*/u', '-', $lower);
		$lower = preg_replace('/\s*-\s*/u', '-', $lower);
		$lower = trim($lower, "- \t\n\r\0\x0B");

		// Map common German color names to hex.
		$map = array(
			'rot' => '#d00000',
			'weinrot' => '#7a0019',
			'bordeaux' => '#6d0019',
			'burgunder' => '#6d0019',
			'blau' => '#0e4aa8',
			'hellblau' => '#4aa3ff',
			'dunkelblau' => '#0a2f6b',
			'nachtblau' => '#0a2f6b',
			'grün' => '#0f8a3b',
			'gruen' => '#0f8a3b',
			'dunkelgrün' => '#0b5f2a',
			'dunkelgruen' => '#0b5f2a',
			'gelb' => '#ffd400',
			'senf' => '#caa200',
			'neongelb' => '#e6ff00',
			'gold' => '#d4af37',
			'orange' => '#ff7a00',
			'kupfer' => '#b87333',
			'schwarz' => '#111111',
			'weiß' => '#ffffff',
			'weiss' => '#ffffff',
			'offwhite' => '#f4f4f4',
			'grau' => '#8b8b8b',
			'silber' => '#c0c0c0',
			'lila' => '#6a1b9a',
			'violett' => '#6a1b9a',
			'purpur' => '#6a1b9a',
			'pink' => '#ff4fa3',
			'magenta' => '#ff00aa',
			'braun' => '#6f4e37',
			'beige' => '#d7c6a5',
		);

		// 1) First try: order by appearance in the string (handles compound words like "rotweißschwarz").
		$found = array();
		foreach ($map as $name => $hex) {
			$pos = function_exists('mb_strpos') ? mb_strpos($lower, $name, 0, 'UTF-8') : strpos($lower, $name);
			if ($pos !== false) {
				$found[] = array('pos' => (int) $pos, 'hex' => $hex);
			}
		}
		if (count($found)) {
			usort($found, function($a, $b) {
				return ((int) $a['pos']) <=> ((int) $b['pos']);
			});
			$out = array();
			foreach ($found as $f) {
				$hex = (string) $f['hex'];
				if (!in_array($hex, $out, true)) {
					$out[] = $hex;
				}
				if (count($out) >= 2) break;
			}
			if (count($out)) return $out;
		}

		// 2) Tokenize by dashes/spaces as fallback
		$parts = preg_split('/[-\s]+/u', $lower);
		if (!is_array($parts)) return array();
		$out = array();
		foreach ($parts as $p) {
			$p = trim((string) $p);
			if (!strlen($p)) continue;
			if (isset($map[$p])) {
				if (!in_array($map[$p], $out, true)) {
					$out[] = $map[$p];
				}
			}
			if (count($out) >= 2) break;
		}
		return $out;
	}

	private static function resolveLeagueCountry(DbConnection $db, $leagueId) {
		$result = $db->querySelect('land', 'liga', 'id = %d', $leagueId, 1);
		$league = $result->fetch_array();
		$result->free();
		return $league ? $league['land'] : '';
	}

	private static function buildPlayerProfileUrlForSquadRow(array $p, $baseHost) {
		$href = isset($p['profile_href']) ? trim((string) $p['profile_href']) : '';
		$host = trim((string) $baseHost);
		if ($host === '') {
			$host = 'https://www.transfermarkt.de';
		}
		$tmPlayerId = isset($p['tm_player_id']) ? preg_replace('/\D+/', '', (string) $p['tm_player_id']) : '';
		if ($tmPlayerId !== '') {
			$slug = self::slugifyTransfermarktProfileName(isset($p['full_name']) ? (string) $p['full_name'] : 'spieler');
			$slugHref = '/' . $slug . '/profil/spieler/' . $tmPlayerId;
			// Transfermarkt's generic profile URL (/profil/spieler/ID) can be readable but
			// misses the detail-position block. The slugged URL contains the secondary
			// positions reliably, so normalise generic hrefs before fetching.
			if ($href === ''
				|| preg_match('#^/?profil/spieler/' . preg_quote($tmPlayerId, '#') . '/?$#i', $href)
				|| preg_match('#transfermarkt\.[^/]+/profil/spieler/' . preg_quote($tmPlayerId, '#') . '/?$#i', $href)) {
				$href = $slugHref;
			}
		}
		if ($href === '') {
			return '';
		}
		$profileUrl = (stripos($href, 'http') === 0) ? $href : (rtrim($host, '/') . '/' . ltrim($href, '/'));
		if (stripos($profileUrl, 'http://www.transfermarkt.') === 0) {
			$profileUrl = 'https://' . substr($profileUrl, strlen('http://'));
		}
		return $profileUrl;
	}

	private static function slugifyTransfermarktProfileName($name) {
		$name = self::_normText((string) $name);
		if ($name === '') {
			return 'spieler';
		}
		if (function_exists('iconv')) {
			$ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name);
			if (is_string($ascii) && strlen($ascii)) {
				$name = $ascii;
			}
		}
		$name = strtolower($name);
		$name = preg_replace('/[^a-z0-9]+/i', '-', $name);
		$name = trim((string) $name, '-');
		return strlen($name) ? $name : 'spieler';
	}

	private static function buildSluggedPlayerProfileUrlForSquadRow(array $p, $baseHost) {
		$tmPlayerId = isset($p['tm_player_id']) ? preg_replace('/\D+/', '', (string) $p['tm_player_id']) : '';
		if ($tmPlayerId === '') {
			return '';
		}
		$host = trim((string) $baseHost);
		if ($host === '') {
			$host = 'https://www.transfermarkt.de';
		}
		$slug = self::slugifyTransfermarktProfileName(isset($p['full_name']) ? (string) $p['full_name'] : 'spieler');
		return rtrim($host, '/') . '/' . $slug . '/profil/spieler/' . $tmPlayerId;
	}

	private static function buildJinaMirrorUrls($url) {
		$url = trim((string) $url);
		if ($url === '') {
			return array();
		}
		$target = preg_replace('#^https?://#i', '', $url);
		return array_values(array_unique(array(
			'https://r.jina.ai/http://' . $target,
			'https://r.jina.ai/https://' . $target,
			'http://r.jina.ai/http://' . $target,
			'http://r.jina.ai/https://' . $target,
			'https://r.jina.ai/http://' . $url,
			'https://r.jina.ai/' . $url,
		)));
	}

	private static function buildJinaMirrorUrl($url) {
		$urls = self::buildJinaMirrorUrls($url);
		return isset($urls[0]) ? $urls[0] : '';
	}

	private static function hasProfileSecondaryPositions(array $bundle) {
		return !empty($bundle['position_second']) || !empty($bundle['position_third']);
	}

    private static function portraitUrl($candidate, int $playerId=0): ?string {
        $url=trim(html_entity_decode((string)$candidate,ENT_QUOTES|ENT_HTML5,'UTF-8'));
        if (str_starts_with($url,'//')) $url='https:'.$url;
        if (!in_array(self::httpsHost($url),['img.a.transfermarkt.technology','tmssl.akamaized.net'],true)) return null;
        $path=(string)parse_url($url,PHP_URL_PATH);
        if (!preg_match('~/(?:images/)?portrait/[^/]+/(\d+)(?:[-_.][^/]*)?\.(?:jpe?g|png|webp|gif)$~i',$path,$match)
            || ($playerId && (int)$match[1]!==$playerId)) return null;
        return $url;
    }

    private static function portraitFromElements(iterable $nodes, int $playerId=0): ?string {
        foreach ($nodes as $node) {
            foreach (['content','data-src','data-lazy-src','src','data-srcset','srcset'] as $attribute) {
                foreach (preg_split('/\s*,\s*/',$node->getAttribute($attribute)) as $candidate) {
                    $url=self::portraitUrl(preg_split('/\s+/',trim($candidate))[0],$playerId);
                    if ($url) return $url;
                }
            }
        }
        return null;
    }

    private static function portraitFileExists($filename): bool {
        $filename=trim((string)$filename);
        $path=BASE_FOLDER.'/uploads/player/'.$filename;
        return $filename!=='' && basename($filename)===$filename && !str_contains($filename,'\\')
            && is_file($path) && @getimagesize($path)!==false;
    }

    private static function localPortrait(int $tmId): string {
        if ($tmId<1) return '';
        foreach (['png','jpg','webp','gif'] as $ext) {
            $filename='tm_p_'.$tmId.'.'.$ext;
            if (self::portraitFileExists($filename)) return $filename;
        }
        return '';
    }

    private static function resolvePortrait(int $tmId, $candidate, bool $profileFallback=true): ?string {
        if ($url=self::portraitUrl($candidate,$tmId)) return $url;
        if (!$profileFallback || $tmId<1) return null;
        if (self::$clubNetworkDeadline!==null && microtime(true)>=self::$clubNetworkDeadline) return null;
        try {
            $bundle=self::fetchPlayerProfileBundleFromTransfermarktDataApi($tmId);
        } catch (Throwable $error) {
            $bundle=[];
        }
        if ($url=self::portraitUrl($bundle['tm_picture_url']??'', $tmId)) return $url;
        try {
            $profile=self::fetchPlayerProfileHtml($tmId,['no_search'=>true,'timeout'=>8]);
        } catch (Throwable $error) {
            return null;
        }
        $bundle=self::parsePlayerProfileBundleFromHtml($profile['html']??'', $tmId);
        return self::portraitUrl($bundle['tm_picture_url']??'', $tmId);
    }

	private static function fetchPlayerProfileBundleFromTransfermarktDataApi($tmPlayerId) {
		$tmPlayerId = preg_replace('/\D+/', '', (string) $tmPlayerId);
		if ($tmPlayerId === '') {
			return array();
		}
		$data = self::fetchTransfermarktDataApi('players?ids%5B%5D=' . rawurlencode($tmPlayerId));
		if (!is_array($data) || !isset($data[0]) || !is_array($data[0])) {
			return array();
		}
		$profile = $data[0];
        if (isset($profile['id']) && (int)$profile['id']!==(int)$tmPlayerId) return array();
		$attributes = isset($profile['attributes']) && is_array($profile['attributes']) ? $profile['attributes'] : array();
		$lifeDates = isset($profile['lifeDates']) && is_array($profile['lifeDates']) ? $profile['lifeDates'] : array();
		$nationalityDetails = isset($profile['nationalityDetails']['nationalities']) && is_array($profile['nationalityDetails']['nationalities'])
			? $profile['nationalityDetails']['nationalities'] : array();
		$countryNames = self::fetchTransfermarktApiCountryNames();
		$position = self::mapTransfermarktApiPosition(isset($attributes['positionId']) ? (int) $attributes['positionId'] : 0);
		$firstSidePositionId = isset($attributes['firstSidePositionId']) ? (int) $attributes['firstSidePositionId'] : 0;
		$secondSidePositionId = isset($attributes['secondSidePositionId']) ? (int) $attributes['secondSidePositionId'] : 0;
		$firstSidePosition = $firstSidePositionId >= 1 && $firstSidePositionId <= 14 ? self::mapTransfermarktApiPosition($firstSidePositionId) : null;
		$secondSidePosition = $secondSidePositionId >= 1 && $secondSidePositionId <= 14 ? self::mapTransfermarktApiPosition($secondSidePositionId) : null;
		$positionSecond = ($firstSidePosition && $firstSidePosition['main'] !== $position['main']) ? $firstSidePosition['main'] : '';
		$positionThird = ($secondSidePosition && $secondSidePosition['main'] !== $position['main'] && $secondSidePosition['main'] !== $positionSecond) ? $secondSidePosition['main'] : '';
		$height = isset($attributes['height']) ? (int) round(((float) $attributes['height']) * 100) : 0;
		if ($height < 140 || $height > 220) $height = 0;
		$footName = isset($attributes['preferredFoot']['name']) ? strtolower(trim((string) $attributes['preferredFoot']['name'])) : '';
		$foot = '';
		if ($footName === 'right' || $footName === 'rechts') $foot = 'rechts';
		elseif ($footName === 'left' || $footName === 'links') $foot = 'links';
		elseif (strpos($footName, 'both') !== false || strpos($footName, 'beid') !== false) $foot = 'beidfuessig';
		$nations = array();
		foreach (array('nationalityId', 'secondNationalityId') as $nationalityKey) {
			$countryId = isset($nationalityDetails[$nationalityKey]) ? (int) $nationalityDetails[$nationalityKey] : 0;
			if ($countryId > 0 && isset($countryNames[$countryId]) && !in_array($countryNames[$countryId], $nations, true)) {
				$nations[] = $countryNames[$countryId];
			}
		}
		return array(
			'position' => $position['group'],
			'position_main' => $position['main'],
			'position_second' => $positionSecond,
			'position_third' => $positionThird,
			'nation' => isset($nations[0]) ? $nations[0] : '',
			'nations' => $nations,
			'starker_fuss' => $foot,
			'geburtstag' => isset($lifeDates['dateOfBirth']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $lifeDates['dateOfBirth'])
				? date('d.m.Y', strtotime((string) $lifeDates['dateOfBirth'])) : '',
			'groesse' => $height,
			'marktwert' => isset($profile['marketValueDetails']['current']['value']) ? (int) $profile['marketValueDetails']['current']['value'] : 0,
			'tm_picture_url' => self::portraitUrl($profile['portraitUrl']??'', (int)$tmPlayerId) ?? '',
		);
	}

	private static function fetchPlayerProfileBundleForSquadRow(array $p, $baseHost, &$diagnostics = null) {
		$profileUrls = array_values(array_unique(array_filter(array(
			self::buildPlayerProfileUrlForSquadRow($p, $baseHost),
			self::buildSluggedPlayerProfileUrlForSquadRow($p, $baseHost),
		))));
		if (!count($profileUrls)) {
			if (is_array($diagnostics)) {
				self::incrementProfileFetchDiagnostic($diagnostics, 'no_profile_url', $p, '');
			}
			return array();
		}
		$bestBundle = array();
		foreach ($profileUrls as $profileUrl) {
			$mirror = self::fetchViaJinaMirror($profileUrl, 12);
			if ($mirror !== null && strlen(trim($mirror))) {
				$mirrorBundle = self::parsePlayerProfileBundleFromHtml($mirror);
				if (self::hasProfileSecondaryPositions($mirrorBundle)) {
					if (is_array($diagnostics)) {
						self::incrementProfileFetchDiagnostic($diagnostics, 'mirror_secondary_found', $p, $profileUrl);
					}
					return $mirrorBundle;
				}
				if (self::isPlayerProfileBundleUseful($mirrorBundle) && !self::isPlayerProfileBundleUseful($bestBundle)) {
					$bestBundle = $mirrorBundle;
				}
				if (is_array($diagnostics)) {
					self::incrementProfileFetchDiagnostic($diagnostics, 'mirror_without_secondary', $p, $profileUrl);
				}
			} elseif (is_array($diagnostics)) {
				self::incrementProfileFetchDiagnostic($diagnostics, 'mirror_empty_or_blocked', $p, $profileUrl);
			}
			try {
				$profileFetch = self::fetchUrl($profileUrl, 8);
				$bundle = self::parsePlayerProfileBundleFromHtml((string) ($profileFetch['html'] ?? ''));
			} catch (\Throwable $e) {
				$bundle = array();
				if (is_array($diagnostics)) {
					self::incrementProfileFetchDiagnostic($diagnostics, 'direct_error', $p, $profileUrl, $e->getMessage());
				}
			}
			if (self::hasProfileSecondaryPositions($bundle)) {
				if (is_array($diagnostics)) {
					self::incrementProfileFetchDiagnostic($diagnostics, 'direct_secondary_found', $p, $profileUrl);
				}
				return $bundle;
			}
			if (self::isPlayerProfileBundleUseful($bundle) && !self::isPlayerProfileBundleUseful($bestBundle)) {
				$bestBundle = $bundle;
			}
			if (is_array($diagnostics) && count($bundle) && !self::hasProfileSecondaryPositions($bundle)) {
				self::incrementProfileFetchDiagnostic($diagnostics, 'direct_without_secondary', $p, $profileUrl);
			}
		}
		if (!empty($p['tm_player_id'])) {
			try {
				$apiBundle = self::fetchPlayerProfileBundleFromTransfermarktDataApi($p['tm_player_id']);
				if (self::hasProfileSecondaryPositions($apiBundle)) {
					if (is_array($diagnostics)) {
						self::incrementProfileFetchDiagnostic($diagnostics, 'api_secondary_found', $p, '');
					}
					return $apiBundle;
				}
				if (self::isPlayerProfileBundleUseful($apiBundle) && !self::isPlayerProfileBundleUseful($bestBundle)) {
					$bestBundle = $apiBundle;
				}
				if (is_array($diagnostics)) {
					self::incrementProfileFetchDiagnostic($diagnostics, 'api_without_secondary', $p, '');
				}
			} catch (\Throwable $e) {
				if (is_array($diagnostics)) {
					self::incrementProfileFetchDiagnostic($diagnostics, 'api_error', $p, '', $e->getMessage());
				}
			}
		}
		return $bestBundle;
	}

	private static function incrementProfileFetchDiagnostic(array &$diagnostics, $key, array $player, $url, $detail = '') {
		$key = (string) $key;
		if (!isset($diagnostics[$key])) {
			$diagnostics[$key] = 0;
		}
		$diagnostics[$key]++;
		if (!isset($diagnostics['_examples']) || !is_array($diagnostics['_examples'])) {
			$diagnostics['_examples'] = array();
		}
		if (count($diagnostics['_examples']) >= 3) {
			return;
		}
		$name = isset($player['full_name']) ? self::_truncate((string) $player['full_name'], 80) : 'Spieler';
		$example = $key . ': ' . $name;
		if (strlen((string) $url)) {
			$example .= ' · ' . (string) $url;
		}
		if (strlen((string) $detail)) {
			$example .= ' · ' . self::_truncate((string) $detail, 120);
		}
		$diagnostics['_examples'][] = $example;
	}

	private static function formatProfileFetchDiagnostics(array $diagnostics) {
		$labels = array(
			'no_profile_url' => 'ohne Profil-URL',
			'mirror_empty_or_blocked' => 'Mirror leer/blockiert',
			'mirror_without_secondary' => 'Mirror ohne Nebenposition',
			'direct_error' => 'Direktabruf Fehler',
			'direct_without_secondary' => 'Direktabruf ohne Nebenposition',
			'api_error' => 'API Fehler',
			'api_without_secondary' => 'API ohne Nebenposition',
			'api_secondary_found' => 'API mit Nebenposition',
			'mirror_secondary_found' => 'Mirror mit Nebenposition',
			'direct_secondary_found' => 'Direktabruf mit Nebenposition',
		);
		$parts = array();
		foreach ($labels as $key => $label) {
			if (!empty($diagnostics[$key])) {
				$parts[] = $label . ': ' . (int) $diagnostics[$key];
			}
		}
		if (!count($parts)) {
			return '';
		}
		$out = implode(', ', $parts);
		if (!empty($diagnostics['_examples']) && is_array($diagnostics['_examples'])) {
			$out .= ' · Beispiel: ' . implode(' | ', array_slice($diagnostics['_examples'], 0, 3));
		}
		return $out;
	}

	private static function prefetchPlayerProfileBundlesForSquad(array $squad, $baseHost, array $options = array(), ?array &$diagnostics = null) {
		$out = array();
		if (!function_exists('curl_multi_init') || !function_exists('curl_multi_exec')) {
			return $out;
		}
		$queue = array();
		foreach ($squad as $p) {
			if (empty($p['tm_player_id'])) {
				continue;
			}
			// API squad rows already contain birthday, height, preferred foot and
			// secondary positions. Do not spend one blocked mirror/HTML request per
			// player merely to fetch values which are already present.
			if (!empty($p['profile_prepared']) || (!empty($p['api_profile_href']) && !empty($p['position_second_code']) && !empty($p['position_third_code'])
                && self::normalizeImportedBirthday((string)($p['birthday']??'')))) {
				continue;
			}
			$tmPlayerId = (string) $p['tm_player_id'];
			if (isset($queue[$tmPlayerId])) {
				continue;
			}
			$profileUrl = self::buildPlayerProfileUrlForSquadRow($p, $baseHost);
			if ($profileUrl === '') {
				continue;
			}
			$queue[$tmPlayerId] = $profileUrl;
		}
		if (!count($queue)) {
			return $out;
		}

		self::emitProgress($options, 'Lade TM-Spielerprofile gebündelt (' . count($queue) . ') ...');
		$items = array();
		foreach ($queue as $tmPlayerId => $profileUrl) {
			$items[] = array('id' => $tmPlayerId, 'profile_url' => $profileUrl, 'url' => (!empty($options['direct_profiles'])?$profileUrl:self::buildJinaMirrorUrl($profileUrl)));
		}

		$mh = curl_multi_init();
		$active = null;
		$next = 0;
		$running = array();
		// Profile pages are enrichment, not the squad source. More parallelism and
		// short timeouts prevent one slow mirror request from holding the complete
		// club import for minutes.
		$limit = 12;
		$timeout = 8;

		$addNext = function() use (&$next, &$items, &$running, $mh, $limit, $timeout) {
			while (count($running) < $limit && $next < count($items)) {
				$item = $items[$next++];
                $available = (int)(1000 * ((self::$clubNetworkDeadline ?? (microtime(true)+$timeout))-microtime(true)));
                if ($available <= 0) { $next=count($items); break; }
                $endpoint = self::pinnedEndpoint($item['url']);
                if (!$endpoint) continue;
                [$host, $ip] = $endpoint;
				$ch = curl_init($item['url']);
                curl_setopt($ch, CURLOPT_RESOLVE, [$host . ':443:' . $ip]);
                curl_setopt($ch, CURLOPT_PROXY, '');
                curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
                $buffer = (object) ['body' => ''];
                curl_setopt($ch, CURLOPT_WRITEFUNCTION, static function ($handle, string $chunk) use ($buffer): int {
                    if (strlen($buffer->body) + strlen($chunk) > 4_000_000) return 0;
                    $buffer->body .= $chunk;
                    return strlen($chunk);
                });
                curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
				curl_setopt($ch, CURLOPT_CONNECTTIMEOUT_MS, min(3000,$available));
				curl_setopt($ch, CURLOPT_TIMEOUT_MS, min($timeout*1000,$available));
				curl_setopt($ch, CURLOPT_USERAGENT, self::USER_AGENT);
				curl_setopt($ch, CURLOPT_HTTPHEADER, array(
					'Accept: text/plain,text/markdown;q=0.9,text/html;q=0.8,*/*;q=0.5',
					'Accept-Language: de-DE,de;q=0.9,en;q=0.8'
				));
				curl_multi_add_handle($mh, $ch);
				$key = is_object($ch) ? spl_object_id($ch) : (int) $ch;
				$running[$key] = array('handle' => $ch, 'item' => $item, 'buffer' => $buffer);
			}
		};

		$addNext();
		do {
			do {
				$status = curl_multi_exec($mh, $active);
			} while ($status === CURLM_CALL_MULTI_PERFORM);

			while ($info = curl_multi_info_read($mh)) {
				$ch = $info['handle'];
				$key = is_object($ch) ? spl_object_id($ch) : (int) $ch;
				$item = isset($running[$key]) ? $running[$key]['item'] : array();
				$body = $running[$key]['buffer']->body ?? '';
				$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
				if ($info['result'] === CURLE_OK && $code >= 200 && $code < 300 && strlen(trim($body)) && !empty($item['id'])
                    && (empty($options['direct_profiles']) || self::isTmPlayerProfileHtml($body,(string)$item['id']))) {
					$bundle = self::parsePlayerProfileBundleFromHtml($body);
					if (self::isPlayerProfileBundleUseful($bundle)) {
						$out[(string) $item['id']] = $bundle;
					}
				}
                if ($diagnostics!==null && !empty($item['id']) && !isset($out[(string)$item['id']])) {
                    $diagnostics[(int)$item['id']]=$code>=300?'Profilabruf HTTP '.$code:
                        ($info['result']===CURLE_OK?'Profil ohne verwertbare Angaben':'Profilabruf fehlgeschlagen oder Zeitlimit');
                }
				curl_multi_remove_handle($mh, $ch);
				curl_close($ch);
				unset($running[$key]);
				$addNext();
			}

			if ($active || count($running)) {
				curl_multi_select($mh, 0.25);
			}
		} while ($active || count($running));
		curl_multi_close($mh);

		$loaded = count($out);
		$secondaryLoaded = 0;
		foreach ($out as $profileBundle) {
			if (self::hasProfileSecondaryPositions($profileBundle)) {
				$secondaryLoaded++;
			}
		}
		// Failed parallel requests intentionally remain absent. The import loop
		// then retries those profiles via the regular direct/mirror fallbacks.
		self::emitProgress($options, 'TM-Spielerprofile geladen: ' . $loaded . '/' . count($queue) . ' · Nebenpositionen: ' . $secondaryLoaded);
		return $out;
	}

	private static function isPlayerProfileBundleUseful(array $bundle) {
		if (!count($bundle)) {
			return false;
		}
		if (!empty($bundle['groesse']) && (int) $bundle['groesse'] >= 140 && (int) $bundle['groesse'] <= 220) {
			return true;
		}
		if (!empty($bundle['starker_fuss']) || !empty($bundle['position_second']) || !empty($bundle['position_third'])) {
			return true;
		}
		// A portrait alone is useful as well. Previously such a profile bundle was
		// discarded, which explains players with a TM portrait but an empty WS image.
		if (!empty($bundle['tm_picture_url'])) {
			return true;
		}
		return !empty($bundle['nations']) && is_array($bundle['nations']) && count($bundle['nations']) > 1;
	}

	private static function mergeReliableProfileDetailsIntoSquadRow(array &$p, array $bundle) {
		if (!count($bundle)) {
			return;
		}
        $p=self::combinePositionEvidence($p,[],$bundle);
		// The squad table already supplies a reliable main position. Profile
		// enrichment may add secondary positions, but must not replace it.
		if (empty($p['position_main_code']) && !empty($bundle['position_main'])) {
			$p['position_main_code'] = (string) $bundle['position_main'];
		}
		if (empty($p['position_group']) && !empty($bundle['position'])) {
			$p['position_group'] = (string) $bundle['position'];
		}
		if (!empty($bundle['groesse']) && (int) $bundle['groesse'] >= 140 && (int) $bundle['groesse'] <= 220) {
			$p['groesse'] = (int) $bundle['groesse'];
		}
		if (!empty($bundle['starker_fuss'])) {
			$p['starker_fuss'] = (string) $bundle['starker_fuss'];
		}
		if ($url=self::portraitUrl($bundle['tm_picture_url']??'',(int)($p['tm_player_id']??0))) {
			$p['portrait_url'] = $url;
		}
        $birthday=self::normalizeImportedBirthday((string)($p['birthday']??''))
            ?? self::normalizeImportedBirthday((string)($bundle['geburtstag']??''));
        if ($birthday) {
            $p['birthday']=$birthday;
            $p['age']=self::ageFromBirthday($birthday);
        }
		if (!empty($bundle['nations']) && is_array($bundle['nations'])) {
			$p['nations'] = array_values($bundle['nations']);
			if (isset($p['nations'][0]) && strlen((string) $p['nations'][0])) {
				$p['nation'] = self::_truncate((string) $p['nations'][0], 30);
			}
		} elseif (!empty($bundle['nation'])) {
			$p['nation'] = self::_truncate((string) $bundle['nation'], 30);
			$p['nations'] = array($p['nation']);
		}
	}

	private static function importPlayersIntoExistingTeam(DbConnection $db, array $squad, array $parsed, $defaultNation, $teamId, $teamType, $salary, $defaultSpiele, array $options, $skipDuplicatesByIdentity, array $duplicateCheckTeamIds = array()) {
        $sourceSeason=(int)($parsed['season_id']??0);
        $realTmClub=$teamType==='first' && CompetitionStrengthService::ratingReferencesReady($db)
            && (!$sourceSeason || $sourceSeason===CompetitionStrengthService::RATING_SEASON)
            ?(int)self::extractClubIdFromUrl($parsed['start_url']??''):0;
        $options['initial_rating_tm_club']=$realTmClub;
        if (!empty($options['skip_existing_profile_reads'])) {
            $squad=self::newFamilyPlayers($db,$squad,$options);
            if (!$squad) return 0;
        }
		$playersImported = 0;
		$processed = 0;
		$secondaryPositionsRecognized = 0;
		$secondaryPositionsStored = 0;
		$finePositionColumnsAvailable = self::hasFinePositionColumns($db, 'spieler');
        $generationSchema=array_flip(array_column(RmdSpotlightService::query($db,'SHOW COLUMNS FROM spieler'),'Field'));
        $scope=$teamType==='first'?'first':'reserve';
        $competitionRatingReady=CompetitionStrengthService::ratingReferencesReady($db);
        $decimalBasis=PlayerRatingService::decimalStorageReady($db);
        $source=(string)($options['source_competition']??(($parsed['league']??'')?:($parsed['league_code']??'')));
        $leagueId=(int)(RmdSpotlightService::query($db,'SELECT liga_id FROM verein WHERE id=?',[(int)$teamId])[0]['liga_id']??0);
        $sourceCountry=(string)($options['source_country']??'');
        CompetitionStrengthService::rememberReference($db,(int)$teamId,$scope,0,$source,$sourceCountry);
        $competition=$scope==='first' && $competitionRatingReady?CompetitionStrengthService::starter():
            CompetitionStrengthService::forTeam($db,$leagueId,(int)$teamId,$scope,$source,$sourceCountry);
		$profileFetchDiagnostics = array();
		if (!$finePositionColumnsAvailable) {
			self::emitProgress($options, 'WARNUNG: DB-Spalten fuer Nebenpositionen fehlen in spieler; position_second/position_third konnten nicht bestaetigt werden.');
		}
		$profileBundleCache = array();
		$languageCache = array();
		$baseHost = isset($parsed['base_host']) ? (string) $parsed['base_host'] : '';
		if (!strlen($baseHost)) {
			$baseHost = (stripos($parsed['start_url'], 'transfermarkt.co.uk') !== false) ? 'https://www.transfermarkt.co.uk' : 'https://www.transfermarkt.de';
		}
		$profileBundleCache = self::prefetchPlayerProfileBundlesForSquad($squad, $baseHost, $options);
		$teamLangCode = '';
        $languageColumns = [];
		if (class_exists('LanguagesDataService')) {
			try {
				LanguagesDataService::ensureSchema($db);
                $columns = $db->connection->query("SHOW COLUMNS FROM spieler LIKE 'language_%'");
                foreach ($columns->fetch_all(MYSQLI_ASSOC) as $column) $languageColumns[$column['Field']] = true;
                $columns->free();
				$teamLangCode = LanguagesDataService::getTeamLanguageCode($db, (int) $teamId);
			} catch (\Throwable $e) {
				$teamLangCode = '';
			}
		}
		foreach ($squad as $p) {
            if ((int)($p['tm_player_id']??0)<1) {
                self::emitProgress($options, 'Spielerzuordnung prüfen: ' . (string) ($p['full_name'] ?? '') . ' · Transfermarkt-ID fehlt.');
                continue;
            }
			$processed++;
			$posMain = !empty($p['position_main_code']) ? $p['position_main_code'] : 'ZM';
			$posGroup = !empty($p['position_group']) ? $p['position_group'] : 'Mittelfeld';
			$posSecond = !empty($p['position_second_code']) ? $p['position_second_code'] : null;
			$posThird = !empty($p['position_third_code']) ? $p['position_third_code'] : null;
			$needsProfileDetails = !empty($p['tm_player_id']) && empty($p['profile_prepared'])
                && (empty($p['api_profile_href']) || !self::normalizeImportedBirthday((string)($p['birthday']??'')));
			if ($needsProfileDetails && !empty($p['tm_player_id'])) {
				$tmPlayerId = (string) $p['tm_player_id'];
				if (!isset($profileBundleCache[$tmPlayerId])) {
					try {
						$profileBundleCache[$tmPlayerId] = self::fetchPlayerProfileBundleForSquadRow($p, $baseHost, $profileFetchDiagnostics);
					} catch (\Throwable $e) {
						$profileBundleCache[$tmPlayerId] = array();
						self::incrementProfileFetchDiagnostic($profileFetchDiagnostics, 'direct_error', $p, '', $e->getMessage());
					}
				} elseif (empty($options['fast_profile_import']) && !self::hasProfileSecondaryPositions($profileBundleCache[$tmPlayerId])) {
					try {
						$secondaryProfileBundle = self::fetchPlayerProfileBundleForSquadRow($p, $baseHost, $profileFetchDiagnostics);
						if (self::hasProfileSecondaryPositions($secondaryProfileBundle)) {
							$profileBundleCache[$tmPlayerId] = array_merge($profileBundleCache[$tmPlayerId], $secondaryProfileBundle);
						}
					} catch (\Throwable $e) {
						// Keep the already cached profile details for height/foot if the retry fails.
						self::incrementProfileFetchDiagnostic($profileFetchDiagnostics, 'direct_error', $p, '', $e->getMessage());
					}
				}
				self::mergeReliableProfileDetailsIntoSquadRow($p, $profileBundleCache[$tmPlayerId]);
				$posMain = !empty($p['position_main_code']) ? $p['position_main_code'] : $posMain;
				$posGroup = !empty($p['position_group']) ? $p['position_group'] : $posGroup;
				$posSecond = !empty($p['position_second_code']) ? $p['position_second_code'] : null;
				$posThird = !empty($p['position_third_code']) ? $p['position_third_code'] : null;
				if ($posSecond === $posMain) $posSecond = null;
				if ($posThird === $posMain || ($posSecond !== null && $posThird === $posSecond)) $posThird = null;
			}
			[$posMain,$posSecond,$posThird]=array_pad(self::importPositions($posMain,$posSecond,$posThird),3,null);
			$hasSecondaryPositions = ($posSecond !== null || $posThird !== null);
			if ($hasSecondaryPositions) {
				$secondaryPositionsRecognized++;
			}

			$pos = array('main' => $posMain, 'group' => $posGroup);
			$str = array('w_frische' => 90, 'w_zufriedenheit' => 78);
			$identityBirth = self::normalizeImportedBirthday((string)($p['birthday'] ?? ''));
			if ($identityBirth === null) {
				self::emitProgress($options, 'Übersprungen · Geburtsdatum ungeklärt: '.(string)$p['full_name']);
				continue;
			}
			$p['birthday'] = $identityBirth;
			$p['age'] = $age = self::ageFromBirthday($identityBirth);
			if ($age === null) continue;
			if ($teamType === 'u19' && YouthPlayersDataService::eligibleYouthAge($identityBirth, (int)getNowAsTimestamp()) === null) continue;
			$mvEur = max(0, (int)($p['marktwert_eur'] ?? 0));
            $p['generation_observations']=AttributeGenerationService::storedObservations($db,(int)($p['tm_player_id']??0));
            $initial=$options['fm_initialization']['plans']['player'][(int)$p['tm_player_id']]['columns']
                ??HistoricalPlayerAssessmentService::provisionalImportProfile($p,$source,$scope,
                    array_filter([$posMain,$posSecond,$posThird]),$generationSchema,$competition,$decimalBasis);
            [$posMain,$posSecond,$posThird]=array_pad(self::importedPlayerPositions(
                $db,$p,array_filter([$posMain,$posSecond,$posThird]),'player',$options
            ),3,null);
            $hasSecondaryPositions=$posSecond!==null || $posThird!==null;
			$pa = array_intersect_key($initial,array_flip(array_map(static fn($n)=>'pa_'.$n,range(1,8))));
			$drow = array_merge($pa, array('position_main' => $pos['main']));
			$leg = PlayerAttributeDefinitionService::deriveLegacyStrengthsFromPaRow($drow);
            $leg['w_staerke']=$initial['w_staerke'];
			$names = self::splitName($p['full_name']);

			$existingPlayer = self::findSeniorPlayerByExternalIdInTeams($db, $teamId, $duplicateCheckTeamIds, isset($p['tm_player_id']) ? (int) $p['tm_player_id'] : 0);
			if (!$existingPlayer) {
				$existingPlayer = self::findSeniorPlayerIdentityInTeams($db, $teamId, $duplicateCheckTeamIds, $names[0], $names[1], $p['birthday']);
			}
			if ($skipDuplicatesByIdentity && $existingPlayer) {
				if (!empty($p['tm_player_id']) && ExternalPlayerIdentityService::ready($db)) {
					$identity=ExternalPlayerIdentityService::transfermarktImport($db,(int)$p['tm_player_id'],
						(string)$p['full_name'],$identityBirth,'player',static fn()=>(int)$existingPlayer['id']);
					if ($identity['status']==='conflict' || ($identity['scope']??'player')!=='player'
						|| $identity['id']!==(int)$existingPlayer['id']) {
						self::emitProgress($options,'Spielerzuordnung prüfen: '.(string)$p['full_name'].' · '.($identity['reason']??'Abweichende vorhandene Zuordnung.'));
						continue;
					}
                    PlayerInitialRatingService::refreshTransfermarktEvidence($db,(int)$identity['id'],$p,$realTmClub);
				}
				$updateExistingCols = array();
				if (!empty($p['tm_player_id']) && self::hasColumn($db, 'spieler', 'transfermarkt_player_id')) {
					$updateExistingCols['transfermarkt_player_id'] = (string) ((int) $p['tm_player_id']);
				}
				if (!self::portraitFileExists($existingPlayer['picture']??'') && !empty($options['download_portraits'])) {
					$existingPic=self::localPortrait((int)$p['tm_player_id']);
                    if ($existingPic==='') {
                        $portrait=self::resolvePortrait((int)$p['tm_player_id'],$p['portrait_url']??'');
                        $existingPic=$portrait?self::downloadBinaryFileFast($portrait, BASE_FOLDER . '/uploads/player', 'tm_p_' . (int)$p['tm_player_id']):'';
                    }
					if ($existingPic !== '' && !empty($options['remove_white_bg'])) {
						$transparentPic = self::removeBackgroundToPng(BASE_FOLDER . '/uploads/player', $existingPic);
						if ($transparentPic !== '') $existingPic = $transparentPic;
					}
					if ($existingPic !== '') $updateExistingCols['picture'] = $existingPic;
				}
				if (count($updateExistingCols)) {
					try {
						$db->queryUpdate($updateExistingCols, 'spieler', 'id = %d', (int) $existingPlayer['id']);
						if ($finePositionColumnsAvailable && $hasSecondaryPositions) {
							$secondaryPositionsStored++;
						}
					} catch (\Throwable $e) {
						// Keep duplicate handling non-fatal; the import must not abort
						// just because an older installation lacks an optional column.
					}
				}
				continue;
			}

			$pic = '';
			if (!empty($options['download_portraits'])) {
				$pic=self::localPortrait((int)$p['tm_player_id']);
                if ($pic==='') {
                    $portrait=self::resolvePortrait((int)$p['tm_player_id'],$p['portrait_url']??'');
                    $pic=$portrait?self::downloadBinaryFileFast($portrait, BASE_FOLDER . '/uploads/player', 'tm_p_' . $p['tm_player_id']):'';
                }
				if ($pic==='') self::emitProgress($options,'Spielerbild fehlt · '.$p['full_name'].' (TM-ID '.$p['tm_player_id'].')');
				if (strlen($pic) && !empty($options['remove_white_bg'])) {
					$pic2 = self::removeBackgroundToPng(BASE_FOLDER . '/uploads/player', $pic);
					if (strlen($pic2)) {
						$pic = $pic2;
					}
				}
			}
			// Prefer exact values from the extended page or data API. Random values
			// remain only for an individual player whose TM data genuinely omits the
			// corresponding field.
			$groesse = isset($p['groesse']) && (int) $p['groesse'] >= 140 && (int) $p['groesse'] <= 220
				? (int) $p['groesse']
				: ($initial?175:mt_rand(165, 198));
			$starkerFuss = isset($p['starker_fuss']) && in_array((string) $p['starker_fuss'], array('links', 'rechts', 'beidfuessig'), true)
				? (string) $p['starker_fuss']
				: ($initial?'rechts':(mt_rand(1, 100) <= 5 ? 'beidfuessig' : (mt_rand(1, 100) <= 35 ? 'links' : 'rechts')));
			$contractSalary = self::computeImportedPlayerSalary($teamType, (int) $leg['w_staerke'], (int) $mvEur, (int) $salary);
			$cols = array(
				'vorname' => self::_truncate($names[0], 30),
				'nachname' => self::_truncate($names[1], 30),
				'geburtstag' => $p['birthday'],
				'age' => (string) $age,
				'position' => $pos['group'],
				'position_main' => $pos['main'],
				'nation' => $p['nation'] ? $p['nation'] : $defaultNation,
				'groesse' => (string) $groesse,
				'starker_fuss' => $starkerFuss,
				'picture' => $pic,
				'verein_id' => (string) $teamId,
				'team_type' => $teamType,
				'w_staerke' => (string) $leg['w_staerke'],
				'w_technik' => (string) $leg['w_technik'],
				'w_kondition' => (string) $leg['w_kondition'],
				'w_frische' => (string) $str['w_frische'],
				'w_zufriedenheit' => (string) $str['w_zufriedenheit'],
				'vertrag_gehalt' => (string) $contractSalary,
				'vertrag_spiele' => $defaultSpiele,
				'vertrag_torpraemie' => '0',
				'marktwert' => (string) max(0, $mvEur),
				'st_tore' => '0','st_assists' => '0','st_spiele' => '0',
				'st_karten_gelb' => '0','st_karten_gelb_rot' => '0','st_karten_rot' => '0',
				'sa_tore' => '0','sa_assists' => '0','sa_spiele' => '0',
				'sa_karten_gelb' => '0','sa_karten_gelb_rot' => '0','sa_karten_rot' => '0',
				'note_last' => '0.00','note_schnitt' => '0.00','transfermarkt' => '0','status' => '1',
			);
			if (self::hasColumn($db, 'spieler', 'transfermarkt_player_id')) {
				$cols['transfermarkt_player_id'] = !empty($p['tm_player_id']) ? (string) ((int) $p['tm_player_id']) : '0';
			}
			// Language skills from Transfermarkt transfer history (Option 2).
			// IMPORTANT: This does NOT touch WebSoccer's internal transfer history (`history`); it only sets language_* columns.
			if (isset($languageColumns['language_mother']) && !empty($p['tm_player_id'])) {
				$tmPlayerId = (string) $p['tm_player_id'];
				$nation = (string) ($p['nation'] ? $p['nation'] : $defaultNation);
				$motherLang = LanguagesDataService::normalizeNationToLanguageCode($nation);

				if (!isset($languageCache[$tmPlayerId])) {
					$profileHref = !empty($p['profile_href']) ? (string) $p['profile_href'] : '';
					try {
						$languageCache[$tmPlayerId] = self::computeLanguagesFromTransferHistory(
							$baseHost,
							$profileHref,
							$tmPlayerId,
							$motherLang,
							$teamLangCode,
							(int) $age,
							(int) ($leg['w_staerke'] ?? 0)
						);
					} catch (\Throwable $e) {
						$languageCache[$tmPlayerId] = array();
					}
				}
				if (!empty($languageCache[$tmPlayerId])) {
					$cols = array_merge($cols, $languageCache[$tmPlayerId]);
				} else {
					// Fallback: at least set mother language deterministically from nationality.
					$cols['language_mother'] = (string) $motherLang;
				}

				// If the squad page provides multiple nationalities (multiple flags),
				// treat additional nationalities as strong foreign languages.
				// Example: Olise has France + England; mother is French, English should appear as foreign.
				$nations = isset($p['nations']) && is_array($p['nations']) ? $p['nations'] : array();
				if (count($nations) > 1) {
					// keep at least one slot free for in-game transfers if possible
					$maxFill = 4;
					$used = array();
					$used[] = (string) ($cols['language_mother'] ?? $motherLang);
					for ($fi = 1; $fi <= 5; $fi++) {
						$code = isset($cols['language_foreign' . $fi]) ? (string) $cols['language_foreign' . $fi] : '';
						$lvl = isset($cols['language_foreign' . $fi . '_level']) ? (int) $cols['language_foreign' . $fi . '_level'] : 0;
						if (strlen($code) && $lvl > 0) {
							$used[] = $code;
						}
					}
					$filled = max(0, count(array_unique($used)) - 1);

					for ($ni = 1; $ni < count($nations); $ni++) {
						if ($filled >= $maxFill) {
							break;
						}
						$nat2 = (string) $nations[$ni];
						if (!strlen($nat2)) continue;
						$lang2 = LanguagesDataService::normalizeNationToLanguageCode($nat2);
						if (!strlen($lang2) || in_array($lang2, $used, true)) continue;
						$level2 = 3;
						for ($targetSlot = 1; $targetSlot <= 5; $targetSlot++) {
							$code = isset($cols['language_foreign' . $targetSlot]) ? (string) $cols['language_foreign' . $targetSlot] : '';
							$lvl = isset($cols['language_foreign' . $targetSlot . '_level']) ? (int) $cols['language_foreign' . $targetSlot . '_level'] : 0;
							if (!strlen($code) || $lvl <= 0) {
								$cols['language_foreign' . $targetSlot] = $lang2;
								$cols['language_foreign' . $targetSlot . '_level'] = (string) $level2;
								$used[] = $lang2;
								$filled++;
								break;
							}
						}
					}
				}
			}

			if ($posSecond !== null && $posSecond !== $posMain) $cols['position_second'] = $posSecond;
			if ($posThird !== null && $posThird !== $posMain && ($posSecond === null || $posThird !== $posSecond)) $cols['position_third'] = $posThird;
            foreach (array_keys($cols) as $column) {
                if (str_starts_with($column, 'language_') && !isset($languageColumns[$column])) unset($cols[$column]);
            }
			$cols = array_merge($cols, $pa);
            $cols=array_replace($cols,$initial);
            $stateKey=GamePlayerDevelopmentService::STATE;
            if (isset($cols[$stateKey])) {
                $state=json_decode((string)$cols[$stateKey],true,64,JSON_THROW_ON_ERROR);
                $state['initial_rating_birth_verified']=true;
                $state['import_market_value_source']=$mvEur>0?'transfermarkt':'unpublished';
                if ($scope==='first' && $competitionRatingReady) {
                    $state=PlayerInitialRatingService::transfermarktEvidence($state,$p,$realTmClub,gmdate('Y-m-d'));
                }
                $cols[$stateKey]=json_encode($state,JSON_THROW_ON_ERROR);
            }
			$identity=ExternalPlayerIdentityService::transfermarktImport($db,(int)($p['tm_player_id']??0),
				(string)$p['full_name'],$identityBirth,'player',static function() use($db,$cols) {
					$db->queryInsert($cols,'spieler');
					return (int)$db->getLastInsertedId();
				},$options['fm_initialization']??null,$p);
			if ($identity['status']!=='created') {
				if ($identity['status']==='conflict') self::emitProgress($options,'Spielerzuordnung prüfen: '.(string)$p['full_name'].' · '.($identity['reason']??'Abweichende vorhandene Zuordnung.'));
				continue;
			}
			$newPid=$identity['id'];
            if ($issue=$identity['attribute_issue']??null) {
                self::emitProgress($options,'Attributkonflikt für '.$p['full_name'].' · Zielstärke '.$issue['target'].' · berechnet '.$issue['score']);
            }
			if ($newPid > 0 && $finePositionColumnsAvailable && $hasSecondaryPositions) {
				$secondaryPositionsStored++;
			}
			if ($newPid > 0 && class_exists('SquadNumberService')) {
				$scope = in_array((string) $teamType, array('u23','reserve'), true) ? 'reserve' : 'pro';
				try { SquadNumberService::registerImportedNumber($db, (int) $teamId, $scope, $newPid, isset($p['number']) ? (int) $p['number'] : 0, !empty($p['profile_href']) ? (string) $p['profile_href'] : ''); } catch (\Throwable $e) {}
			}
			if (class_exists('PlayerMarketValueHistoryService') && $newPid > 0) {
				PlayerMarketValueHistoryService::recordSeniorChange($db, $newPid, (int) $cols['marktwert'],
					isset($cols['verein_id']) ? (int) $cols['verein_id'] : 0);
			}
			$playersImported++;
			if (self::isProgressEnabled($options) && ($processed % 25) === 0) {
				self::emitProgress($options, 'Spielerfortschritt: ' . $processed . '/' . count($squad) . ' verarbeitet, ' . $playersImported . ' importiert');
			}
		}
		$profileDiagnosticText = self::formatProfileFetchDiagnostics($profileFetchDiagnostics);
		if ($profileDiagnosticText !== '') {
			self::emitProgress($options, 'TM-Profilabruf-Diagnose: ' . $profileDiagnosticText);
		}
		self::emitProgress($options, 'TM-Nebenpositionen: ' . (int) $secondaryPositionsRecognized . ' aus Transfermarkt erkannt, ' . (int) $secondaryPositionsStored . ' aus allen Quellen gespeichert' . ($finePositionColumnsAvailable ? '' : ' (DB-Spalten nicht verfuegbar)'));
		self::emitProgress($options, 'Spielerphase abgeschlossen: ' . $processed . ' verarbeitet, ' . $playersImported . ' importiert');
		return $playersImported;
	}

	/**
	 * Adds only missing players to an already imported club. Existing rows are
	 * enriched with the external ID and a missing portrait. This makes a timed-out
	 * import safely resumable without creating a second club or duplicate players.
	 */
	public static function completeExistingClubSquad(DbConnection $db, $clubId, $seasonId = '', array $options = array()) {
		self::ensureSchema($db);
		$clubId = (int) $clubId;
		$res = $db->querySelect('V.id,V.name,V.team_type,V.transfermarkt_verein_id,L.land,V.finanz_budget', 'verein V LEFT JOIN liga L ON L.id=V.liga_id', 'V.id = %d', $clubId, 1);
		$club = $res ? $res->fetch_array() : null;
		if ($res) $res->free();
		if (!$club || (int) ($club['transfermarkt_verein_id'] ?? 0) < 1) throw new Exception('Verein oder Transfermarkt-Vereins-ID fehlt.');
		$squad = self::fetchSquadFromTransfermarktDataApi((int) $club['transfermarkt_verein_id'], (string) $seasonId);
		$options['download_portraits'] = array_key_exists('download_portraits', $options) ? !empty($options['download_portraits']) : true;
		$options['fast_profile_import'] = array_key_exists('fast_profile_import', $options) ? !empty($options['fast_profile_import']) : true;
		$before = self::countActivePlayersForTeam($db, $clubId);
		$added = self::importPlayersIntoExistingTeam(
			$db, $squad,
			array('base_host' => 'https://www.transfermarkt.de', 'start_url' => 'https://www.transfermarkt.de/-/startseite/verein/' . (int) $club['transfermarkt_verein_id'], 'season_id' => $seasonId),
			(string) ($club['land'] ?? ''), $clubId, (string) ($club['team_type'] ?? 'first'),
			(string) max(1000, (int) (($club['finanz_budget'] ?? 30000000) / 500)), '3', $options, true, array($clubId)
		);
		$after = self::countActivePlayersForTeam($db, $clubId);
		return array('club_id' => $clubId, 'club' => (string) $club['name'], 'tm_players' => count($squad), 'before' => $before, 'added' => $added, 'after' => $after);
	}

	/** Read-only current-squad comparison used by the AdminCenter diagnostics. */
	public static function diagnoseExistingClubSquad(DbConnection $db, $clubId, $seasonId = '') {
		self::ensureSchema($db);
		$clubId = (int) $clubId;
		$res = $db->querySelect('id,name,transfermarkt_verein_id', 'verein', 'id = %d', $clubId, 1);
		$club = $res ? $res->fetch_array() : null;
		if ($res) $res->free();
		if (!$club || (int) ($club['transfermarkt_verein_id'] ?? 0) < 1) throw new Exception('Verein oder Transfermarkt-Vereins-ID fehlt.');
		$sourceError='';
        try {
            $squad = self::fetchSquadFromTransfermarktDataApi((int) $club['transfermarkt_verein_id'], (string) $seasonId);
        } catch (Throwable $error) {
            $squad=[];
            $sourceError=$error->getMessage();
        }
		$cols = 'id,vorname,nachname,kunstname,picture,geburtstag';
		if (self::hasColumn($db, 'spieler', 'transfermarkt_player_id')) $cols .= ',transfermarkt_player_id';
		$playersRes = $db->querySelect($cols, 'spieler', "verein_id = %d AND status = '1'", $clubId, 500);
		$byTm = array(); $byName = array();
		while ($row = $playersRes->fetch_array()) {
			$tmId = (int) ($row['transfermarkt_player_id'] ?? 0);
			if ($tmId > 0) $byTm[$tmId] = $row;
			$name = trim((string) ($row['kunstname'] ?? ''));
			if ($name === '') $name = trim((string) ($row['vorname'] ?? '') . ' ' . (string) ($row['nachname'] ?? ''));
			$key = self::normalizePlayerNameKey($name);
			if ($key !== '') $byName[$key][] = $row;
		}
		$playersRes->free();
		$missingPlayers = array(); $missingPictures = array(); $matched = 0; $matchedIds=[];
		foreach ($squad as $tmRow) {
			$tmId = (int) ($tmRow['tm_player_id'] ?? 0);
			$key = self::normalizePlayerNameKey((string) ($tmRow['full_name'] ?? ''));
			$matches=$byName[$key]??[];
			$birth=self::normalizeImportedBirthday((string)($tmRow['birthday']??''));
			$legacy=count($matches)===1 && empty($matches[0]['transfermarkt_player_id']) && $birth
                && $birth===self::normalizeImportedBirthday((string)$matches[0]['geburtstag']) ? $matches[0] : null;
			$existing = $byTm[$tmId]??$legacy;
			if (!$existing) {
				$missingPlayers[] = array('name' => (string) ($tmRow['full_name'] ?? ''), 'tm_player_id' => $tmId);
				continue;
			}
			$matched++;
			$matchedIds[(int)$existing['id']]=true;
			if (!self::portraitFileExists($existing['picture']??'')) {
				$missingPictures[] = array('id' => (int) $existing['id'], 'name' => (string) ($tmRow['full_name'] ?? ''), 'tm_player_id' => $tmId, 'source_available' => (bool)self::portraitUrl($tmRow['portrait_url']??'',$tmId), 'portrait_url'=>$tmRow['portrait_url']??'', 'picture'=>$existing['picture']??'');
			}
		}
		foreach ($byTm as $tmId=>$existing) {
            if (isset($matchedIds[(int)$existing['id']]) || self::portraitFileExists($existing['picture']??'')) continue;
            $name=trim((string)($existing['kunstname']??''))?:trim($existing['vorname'].' '.$existing['nachname']);
            $missingPictures[]=['id'=>(int)$existing['id'],'name'=>$name,'tm_player_id'=>$tmId,
                'source_available'=>false,'portrait_url'=>'','picture'=>$existing['picture']??''];
        }
		return array('club_id' => $clubId, 'club' => (string) $club['name'], 'tm_players' => count($squad), 'matched' => $matched, 'missing_players' => $missingPlayers, 'missing_pictures' => $missingPictures,'source_error'=>$sourceError);
	}

	/** Diagnose one or every TM-linked club without changing data. */
	public static function diagnoseClubPortraits(DbConnection $db, $clubId = 0, $seasonId = '') {
		$clubId = (int) $clubId;
		$ids = array();
		if ($clubId > 0) $ids[] = $clubId;
		else {
			$res = $db->querySelect('id', 'verein', "transfermarkt_verein_id IS NOT NULL AND transfermarkt_verein_id <> '' ORDER BY name", null, 5000);
			while ($row = $res->fetch_array()) $ids[] = (int) $row['id'];
			$res->free();
		}
		$out = array('clubs_checked' => 0, 'tm_players' => 0, 'missing_players' => 0, 'missing_pictures' => 0, 'clubs' => array(), 'errors' => array());
		foreach ($ids as $id) {
			try {
				$d = self::diagnoseExistingClubSquad($db, $id, $seasonId);
				if ($d['source_error']!=='') $out['errors'][]='Verein-ID '.$id.': '.$d['source_error'];
				$out['clubs_checked']++; $out['tm_players'] += (int) $d['tm_players'];
				$out['missing_players'] += count($d['missing_players']); $out['missing_pictures'] += count($d['missing_pictures']);
				if (count($d['missing_players']) || count($d['missing_pictures'])) $out['clubs'][] = $d;
			} catch (\Throwable $e) { $out['errors'][] = 'Verein-ID ' . $id . ': ' . $e->getMessage(); }
		}
		return $out;
	}

	/** Downloads only missing portraits. No profile/attribute/squad import work. */
	public static function downloadMissingClubPortraits(DbConnection $db, $clubId = 0, $seasonId = '') {
		$diag = self::diagnoseClubPortraits($db, $clubId, $seasonId);
		$stats = array('clubs_checked' => $diag['clubs_checked'], 'missing' => $diag['missing_pictures'], 'downloaded' => 0, 'failed' => 0, 'errors' => $diag['errors']);
		foreach ($diag['clubs'] as $club) {
			foreach ($club['missing_pictures'] as $missing) {
				$tmId = (int) $missing['tm_player_id'];
				$file=self::localPortrait($tmId);
                if ($file==='') {
                    $url = self::resolvePortrait($tmId,$missing['portrait_url']??'');
                    if (!$url) { $stats['failed']++; $stats['errors'][]=$missing['name'].' · TM-ID '.$tmId.': keine verifizierte Bildquelle'; continue; }
                    $file = self::downloadBinaryFileFast($url, BASE_FOLDER . '/uploads/player', 'tm_p_' . $tmId);
                }
				if ($file === '') { $stats['failed']++; $stats['errors'][]=$missing['name'].' · TM-ID '.$tmId.': Bildabruf fehlgeschlagen'; continue; }
				$db->queryUpdate(array('picture' => $file, 'transfermarkt_player_id' => $tmId), 'spieler',
                    "id = %d AND COALESCE(picture,'') = '%s' AND COALESCE(transfermarkt_player_id,0) IN (0,%d)",
                    array((int)$missing['id'],(string)$missing['picture'],$tmId));
				if ($db->connection->affected_rows===1) $stats['downloaded']++;
                else { $stats['failed']++; $stats['errors'][]=$missing['name'].': Zuordnung oder Bild wurde inzwischen geändert'; }
			}
		}
		return $stats;
	}

	private static function clubTransfermarktId(DbConnection $db, $clubId) {
		$res = $db->querySelect('transfermarkt_verein_id', 'verein', 'id = %d', (int) $clubId, 1); $r = $res->fetch_array(); $res->free();
		return (int) ($r['transfermarkt_verein_id'] ?? 0);
	}

	private static function downloadBinaryFileFast($url, $dir, $baseName) {
		if (!function_exists('curl_init') || !is_dir($dir) || !is_writable($dir)) return '';
		$candidates = array((string) $url);
		if (preg_match('~https?://img\.a\.transfermarkt\.technology/portrait/(?:big|header|medium|small)/([^/?#]+)~i', (string) $url, $m)) {
			$candidates[] = 'https://tmssl.akamaized.net/images/portrait/originals/' . $m[1];
		}
		foreach (array_unique($candidates) as $candidate) {
            $result = self::fetchUrlAttempt($candidate, self::USER_AGENT, ['Accept: image/*','Referer: https://www.transfermarkt.de/'], 8);
            $data = $result['html'];
            $code = $result['code'];
			if ($data === false || $code < 200 || $code >= 300 || strlen((string) $data) < 50 || @getimagesizefromstring((string) $data) === false) continue;
			$ext = image_type_to_extension((int)(@getimagesizefromstring((string)$data)[2]??0),false);
			if (!in_array($ext,['jpeg','png','gif','webp'],true)) continue;
			$fn = $baseName . '.' . ($ext==='jpeg'?'jpg':$ext);
			if (@file_put_contents(rtrim($dir, '/\\') . '/' . $fn, $data) !== false) return $fn;
		}
		return '';
	}

	/** Import selected TM squad rows into an existing club (used after sync preview). */
	public static function importSquadRowsIntoExistingClub(DbConnection $db, $clubId, array $rows, array $options = array()) {
		$clubId = (int) $clubId;
		$res = $db->querySelect('V.id,V.team_type,V.transfermarkt_verein_id,V.finanz_budget,L.land', 'verein V LEFT JOIN liga L ON L.id=V.liga_id', 'V.id = %d', $clubId, 1);
		$club = $res ? $res->fetch_array() : null;
		if ($res) $res->free();
		if (!$club) throw new Exception('Zielverein nicht gefunden.');
		$options['download_portraits'] = array_key_exists('download_portraits', $options) ? !empty($options['download_portraits']) : true;
		$options['fast_profile_import'] = array_key_exists('fast_profile_import', $options) ? !empty($options['fast_profile_import']) : true;
		return self::importPlayersIntoExistingTeam(
			$db, $rows,
			array('base_host' => 'https://www.transfermarkt.de', 'start_url' => 'https://www.transfermarkt.de/-/startseite/verein/' . (int) ($club['transfermarkt_verein_id'] ?? 0)),
			(string) ($club['land'] ?? ''), $clubId, (string) ($club['team_type'] ?? 'first'),
			(string) max(1000, (int) (($club['finanz_budget'] ?? 30000000) / 500)), '3', $options, true, array($clubId)
		);
	}

	/**
	 * Salary for imported senior/reserve players.
	 * Fixes "all players same salary" by deriving contract from strength and market value.
	 */
	public static function computeImportedPlayerSalary($teamType, $strength, $marketValueEur, $fallbackSalary) {
		$strength = max(1, (int) $strength);
		$marketValueEur = max(0, (int) $marketValueEur);
		$fallbackSalary = max(1000, (int) $fallbackSalary);

		// Strength curve keeps salaries clearly separated by quality.
		$salaryByStrength = (int) round($strength * $strength * 12);
		// Market-value anchor prevents strong underpayment for expensive players.
		$salaryByMarketValue = (int) round($marketValueEur * 0.0035);
		$salary = max($salaryByStrength, $salaryByMarketValue);

		// Reserve/U23 salaries are usually a bit lower than first-team contracts.
		if ((string) $teamType === 'u23') {
			$salary = (int) round($salary * 0.8);
		}

		if ($salary < 1000) {
			$salary = $fallbackSalary;
		}

		return max(1000, $salary);
	}

	/**
	 * Computes language skills (mother + foreign1..5) from Transfermarkt transfer history.
	 *
	 * NOTE:
	 * - Does not write any game transfer history. Only returns language_* DB columns for `spieler`.
	 * - If parsing fails, caller will fall back to mother language only.
	 *
	 * @return array<string,string>
	 */
	private static function computeLanguagesFromTransferHistory($baseHost, $profileHref, $tmPlayerId, $motherLang, $teamLangCode, $age = 0, $strength = 0) {
		$baseHost = (string) $baseHost;
		$tmPlayerId = (string) $tmPlayerId;
		$motherLang = (string) $motherLang;
		$teamLangCode = (string) $teamLangCode;
		$age = (int) $age;
		$strength = (int) $strength;

		// Construct transfers page URL from profile href if possible:
		// /hiroki-ito/profil/spieler/353892 -> /hiroki-ito/transfers/spieler/353892
		$url = '';
		$href = (string) $profileHref;
		if (strlen($href)) {
			$url = preg_replace('#/profil/spieler/#', '/transfers/spieler/', $href);
		}
		if (!strlen($url)) {
			$url = '/transfers/spieler/' . $tmPlayerId;
		}
		if (stripos($url, 'http') !== 0) {
			$url = rtrim($baseHost, '/') . '/' . ltrim($url, '/');
		}

		$fetch = self::fetchUrl($url);
		$events = self::parseTransferHistoryEvents($fetch['html']);
		// If TM blocks transfers page (cookie wall / reduced HTML), we may get no events.
		// In that case: still return mother + deterministic additional languages (no randomness for mother).
		if (!count($events)) {
			// Fallback: try to derive at least current-club "time in league country" from profile page header ("Im Team seit").
			$profileUrl = '';
			if (strlen((string) $profileHref)) {
				$profileUrl = (stripos((string) $profileHref, 'http') === 0) ? (string) $profileHref : (rtrim($baseHost, '/') . '/' . ltrim((string) $profileHref, '/'));
			}
			if (!strlen($profileUrl)) {
				$profileUrl = rtrim($baseHost, '/') . '/profil/spieler/' . $tmPlayerId;
			}
			try {
				$pf = self::fetchUrl($profileUrl);
				$ts = self::parseImTeamSeitTimestamp($pf['html']);
				$country = self::parseProfileLeagueCountry($pf['html']);
				$profileTeamLang = '';
				if (strlen($country) && class_exists('LanguagesDataService')) {
					$profileTeamLang = LanguagesDataService::normalizeNationToLanguageCode($country);
				}
				// Prefer profile-derived league country language; fallback to the imported club's team language.
				$targetLang = strlen($profileTeamLang) ? $profileTeamLang : $teamLangCode;
				
				// Prepare deterministic output structure.
				$out = array(
					'language_mother' => $motherLang,
					'language_foreign1' => '',
					'language_foreign1_level' => '0',
					'language_foreign2' => '',
					'language_foreign2_level' => '0',
					'language_foreign3' => '',
					'language_foreign3_level' => '0',
					'language_foreign4' => '',
					'language_foreign4_level' => '0',
					'language_foreign5' => '',
					'language_foreign5_level' => '0',
				);

				// Add current league country language from "Im Team seit".
				if ($ts > 0 && strlen($targetLang) && $targetLang !== $motherLang) {
					$years = max(0.0, ((float) getNowAsTimestamp() - (float) $ts) / (365.0 * 24 * 3600));
					$level = 0;
					if ($years >= 6.0) $level = 3;
					elseif ($years >= 3.0) $level = 2;
					elseif ($years >= 1.0) $level = 1;
					if ($level > 0) {
						$out['language_foreign1'] = (string) $targetLang;
						$out['language_foreign1_level'] = (string) $level;
					}
				}

				// Add birthplace language deterministically (fix for Olise: England -> English).
				if (class_exists('LanguagesDataService')) {
					$birthCountry = self::parseBirthplaceCountry($pf['html']);
					if (strlen($birthCountry)) {
						$bLang = LanguagesDataService::normalizeNationToLanguageCode($birthCountry);
						if (strlen($bLang) && $bLang !== $motherLang) {
							$usedCodes = array($motherLang);
							$filled = 0;
							for ($i = 1; $i <= 5; $i++) {
								$code = (string) ($out['language_foreign' . $i] ?? '');
								$lvl = (int) ($out['language_foreign' . $i . '_level'] ?? 0);
								if (strlen($code) && $lvl > 0) {
									$filled++;
									$usedCodes[] = $code;
								}
							}
							$maxFill = ($filled >= 5) ? 5 : 4;
							if ($filled < $maxFill && !in_array($bLang, $usedCodes, true)) {
								$bLevel = ((int) $strength >= (int) LanguagesDataService::getConfigOrDefaultInt('language_elite_strength_threshold', 85)) ? 3 : 2;
								for ($targetSlot = 1; $targetSlot <= 5; $targetSlot++) {
									$tcode = (string) ($out['language_foreign' . $targetSlot] ?? '');
									$tlvl = (int) ($out['language_foreign' . $targetSlot . '_level'] ?? 0);
									if (!strlen($tcode) || $tlvl <= 0) {
										$out['language_foreign' . $targetSlot] = $bLang;
										$out['language_foreign' . $targetSlot . '_level'] = (string) max(1, min(3, $bLevel));
										break;
									}
								}
							}
						}
					}
				}

				return $out;
			} catch (\Throwable $e) {
				// ignore
			}
			return array('language_mother' => $motherLang);
		}

		// Sort ascending by date.
		usort($events, function ($a, $b) {
			$ta = isset($a['ts']) ? (int) $a['ts'] : 0;
			$tb = isset($b['ts']) ? (int) $b['ts'] : 0;
			return $ta <=> $tb;
		});

		// Accumulate years per language code based on "destination country" in each transfer event.
		$langYears = array();
		for ($i = 0; $i < count($events); $i++) {
			$ts = (int) ($events[$i]['ts'] ?? 0);
			$country = (string) ($events[$i]['country'] ?? '');
			if ($ts <= 0 || !strlen($country)) {
				continue;
			}
			$nextTs = 0;
			for ($j = $i + 1; $j < count($events); $j++) {
				$nts = (int) ($events[$j]['ts'] ?? 0);
				if ($nts > 0) {
					$nextTs = $nts;
					break;
				}
			}
			if ($nextTs <= 0) {
				$nextTs = getNowAsTimestamp();
			}
			if ($nextTs <= $ts) {
				continue;
			}
			$years = ((float) $nextTs - (float) $ts) / (365.0 * 24 * 3600);
			if ($years <= 0.0) {
				continue;
			}

			$lang = class_exists('LanguagesDataService') ? LanguagesDataService::normalizeNationToLanguageCode($country) : '';
			if (!strlen($lang) || $lang === $motherLang) {
				continue;
			}
			if (!isset($langYears[$lang])) {
				$langYears[$lang] = 0.0;
			}
			$langYears[$lang] += $years;
		}

		// If no foreign languages could be derived, keep mother only.
		if (!count($langYears)) {
			return array('language_mother' => $motherLang);
		}

		// Convert years to levels using the agreed thresholds:
		// 0–1y -> 0, 1–3y -> 1, 3–6y -> 2, 6+y -> 3
		$langLevels = array();
		foreach ($langYears as $lang => $years) {
			$years = (float) $years;
			$level = 0;
			if ($years >= 6.0) {
				$level = 3;
			} elseif ($years >= 3.0) {
				$level = 2;
			} elseif ($years >= 1.0) {
				$level = 1;
			}
			if ($level > 0) {
				$langLevels[$lang] = $level;
			}
		}

		if (!count($langLevels)) {
			return array('language_mother' => $motherLang);
		}

		// Prefer team language if present (importing a club should usually produce that language).
		if (strlen($teamLangCode) && isset($langLevels[$teamLangCode])) {
			$langLevels[$teamLangCode] = max($langLevels[$teamLangCode], 1);
		}

		// Pick top-5 by years; tie-break by language code to keep deterministic.
		$entries = array();
		foreach ($langLevels as $lang => $lvl) {
			$entries[] = array('lang' => $lang, 'level' => (int) $lvl, 'years' => (float) ($langYears[$lang] ?? 0.0));
		}
		usort($entries, function ($a, $b) {
			$ya = (float) ($a['years'] ?? 0.0);
			$yb = (float) ($b['years'] ?? 0.0);
			if ($ya === $yb) {
				return strcmp((string) ($a['lang'] ?? ''), (string) ($b['lang'] ?? ''));
			}
			return ($yb <=> $ya);
		});

		$out = array(
			'language_mother' => $motherLang,
			'language_foreign1' => '',
			'language_foreign1_level' => '0',
			'language_foreign2' => '',
			'language_foreign2_level' => '0',
			'language_foreign3' => '',
			'language_foreign3_level' => '0',
			'language_foreign4' => '',
			'language_foreign4_level' => '0',
			'language_foreign5' => '',
			'language_foreign5_level' => '0',
		);

		$slot = 1;
		foreach ($entries as $e) {
			if ($slot > 5) break;
			$lang = (string) ($e['lang'] ?? '');
			$lvl = (int) ($e['level'] ?? 0);
			if (!strlen($lang) || $lvl < 1) continue;
			$out['language_foreign' . $slot] = $lang;
			$out['language_foreign' . $slot . '_level'] = (string) max(0, min(3, $lvl));
			$slot++;
		}

		// Add probabilistic extra languages, but keep room for in-game transfers.
		// Rule: if there is free capacity (<5), we keep at least one slot free (max fill = 4).
		$filled = 0;
		$usedCodes = array($motherLang);
		for ($i = 1; $i <= 5; $i++) {
			$code = (string) ($out['language_foreign' . $i] ?? '');
			$lvl = (int) ($out['language_foreign' . $i . '_level'] ?? 0);
			if (strlen($code) && $lvl > 0) {
				$filled++;
				$usedCodes[] = $code;
			}
		}
		$maxFill = ($filled >= 5) ? 5 : 4;

		// Add birthplace language (very reliable for cases like Olise: born in England, nationality France).
		// Only if it doesn't override existing TM-derived languages and still respects free-slot rule.
		if ($filled < $maxFill && strlen((string) $profileHref)) {
			try {
				$profileUrl = (stripos((string) $profileHref, 'http') === 0) ? (string) $profileHref : (rtrim($baseHost, '/') . '/' . ltrim((string) $profileHref, '/'));
				$pf = self::fetchUrl($profileUrl);
				$birthCountry = self::parseBirthplaceCountry($pf['html']);
				if (strlen($birthCountry) && class_exists('LanguagesDataService')) {
					$bLang = LanguagesDataService::normalizeNationToLanguageCode($birthCountry);
					if (strlen($bLang) && $bLang !== $motherLang && !in_array($bLang, $usedCodes, true)) {
						// pick a reasonable level: usually at least 2, fluent for elite.
						$bLevel = ((int) $strength >= (int) LanguagesDataService::getConfigOrDefaultInt('language_elite_strength_threshold', 85)) ? 3 : 2;
						for ($targetSlot = 1; $targetSlot <= 5; $targetSlot++) {
							if ($filled >= $maxFill) break;
							$tcode = (string) ($out['language_foreign' . $targetSlot] ?? '');
							$tlvl = (int) ($out['language_foreign' . $targetSlot . '_level'] ?? 0);
							if (!strlen($tcode) || $tlvl <= 0) {
								$out['language_foreign' . $targetSlot] = $bLang;
								$out['language_foreign' . $targetSlot . '_level'] = (string) $bLevel;
								$filled++;
								$usedCodes[] = $bLang;
								break;
							}
						}
					}
				}
			} catch (\Throwable $e) {
				// ignore
			}
		}

		if ($filled < $maxFill && class_exists('LanguagesDataService')) {
			// Use TM player id as deterministic seed via playerId argument.
			$suggestion = LanguagesDataService::computeInitialLanguagesForPlayerFromInputs(
				(int) $tmPlayerId,
				$motherLang,
				$teamLangCode,
				$age,
				$strength,
				FALSE
			);
			// Suggestions contain foreign1..5; we only use them to fill remaining slots without overriding TM-derived ones.
			for ($si = 1; $si <= 5; $si++) {
				if ($filled >= $maxFill) break;
				$scode = (string) ($suggestion['foreign' . $si] ?? '');
				$slvl = (int) ($suggestion['foreign' . $si . '_level'] ?? 0);
				if (!strlen($scode) || $slvl < 1) continue;
				if (in_array($scode, $usedCodes, true)) continue;

				// find next empty slot
				for ($targetSlot = 1; $targetSlot <= 5; $targetSlot++) {
					$tcode = (string) ($out['language_foreign' . $targetSlot] ?? '');
					$tlvl = (int) ($out['language_foreign' . $targetSlot . '_level'] ?? 0);
					if (!strlen($tcode) || $tlvl <= 0) {
						$out['language_foreign' . $targetSlot] = $scode;
						$out['language_foreign' . $targetSlot . '_level'] = (string) max(1, min(3, $slvl));
						$filled++;
						$usedCodes[] = $scode;
						break;
					}
				}
			}
		}

		return $out;
	}

	/**
	 * Parses "Im Team seit: dd.mm.yyyy" from a Transfermarkt player profile header.
	 *
	 * @return int unix timestamp or 0
	 */
	private static function parseImTeamSeitTimestamp($html) {
		$html = (string) $html;
		if (!strlen($html)) {
			return 0;
		}
		if (preg_match('/Im\s+Team\s+seit:\s*(\d{2})\.(\d{2})\.(\d{4})/ui', $html, $m)) {
			$day = (int) $m[1];
			$mon = (int) $m[2];
			$year = (int) $m[3];
			$ts = @mktime(0, 0, 0, $mon, $day, $year);
			return $ts ? (int) $ts : 0;
		}
		return 0;
	}

	/**
	 * Parses the league/country label from profile header (e.g. "Ligahöhe: Deutschland1.Liga").
	 *
	 * @return string country label or empty
	 */
	private static function parseProfileLeagueCountry($html) {
		$html = (string) $html;
		if (!strlen($html)) {
			return '';
		}
		// Keep it robust: just grab the word after "Ligahöhe:" up to whitespace/line break.
		if (preg_match('/Ligahöhe:\s*([A-Za-zÄÖÜäöüß \'\-]+)\s*\d/u', $html, $m)) {
			return self::_normText($m[1]);
		}
		// Alternative: sometimes "Ligahöhe:" may be followed by a country name without number immediately.
		if (preg_match('/Ligahöhe:\s*([A-Za-zÄÖÜäöüß \'\-]{3,})/u', $html, $m)) {
			$c = self::_normText($m[1]);
			// avoid swallowing too much text
			if (strlen($c) > 2 && strlen($c) <= 30) {
				return $c;
			}
		}
		return '';
	}

	/**
	 * Parses birthplace country from profile header text (e.g. "Geburtsort:England London").
	 *
	 * @return string country label or empty
	 */
	private static function parseBirthplaceCountry($html) {
		$html = (string) $html;
		if (!strlen($html)) {
			return '';
		}

		// 1) DOM-based extraction: find profile facts block and read birthplace line/flag title.
		$doc = new DOMDocument();
		@$doc->loadHTML('<?xml encoding="UTF-8">' . $html);
		$xpath = new DOMXPath($doc);

		$factNodes = $xpath->query("//*[contains(text(),'Geburtsort:') or contains(text(),'Place of birth:')]");
		if ($factNodes && $factNodes->length) {
			for ($i = 0; $i < $factNodes->length; $i++) {
				$node = $factNodes->item($i);
				if (!$node) continue;
				// Try flag title/alt near this node first.
				$img = $xpath->query(".//img[contains(@class,'flaggenrahmen') or contains(@src,'flaggen') or contains(@src,'flags')]", $node)->item(0);
				if ($img instanceof DOMElement) {
					$t = self::_normText($img->getAttribute('title'));
					if (strlen($t)) return $t;
					$a = self::_normText($img->getAttribute('alt'));
					if (strlen($a)) return $a;
				}

				$txt = self::_normText($node->textContent);
				if (preg_match('/(?:Geburtsort|Place of birth)\s*:\s*(.+?)(?:Staatsb|Citizenship|Größe|Grosse|Position|Akt\.|Ländersp|Nationalspieler|$)/u', $txt, $m)) {
					$c = self::_normText($m[1]);
					if (strlen($c) >= 2) {
						// usually "England London" -> keep first token as country hint
						$parts = preg_split('/\s+/u', $c);
						if (is_array($parts) && isset($parts[0]) && strlen($parts[0])) {
							return $parts[0];
						}
						return $c;
					}
				}
			}
		}

		// 2) Regex fallback on raw html text.
		if (preg_match('/(?:Geburtsort|Place of birth)\s*:\s*(.+?)(?:Staatsb|Citizenship|Größe|Grosse|Position|Akt\.|Ländersp|Nationalspieler|$)/u', $html, $m)) {
			$c = self::_normText(strip_tags($m[1]));
			if (strlen($c) >= 2) {
				$parts = preg_split('/\s+/u', $c);
				if (is_array($parts) && isset($parts[0]) && strlen($parts[0])) {
					return $parts[0];
				}
				return $c;
			}
		}
		return '';
	}

	/**
	 * Parses transfer events from a Transfermarkt transfers page.
	 * Returns a list of events with:
	 * - ts: unix timestamp of the transfer date
	 * - country: destination country label (taken from the last flag/title in the row)
	 *
	 * @return array<int,array{ts:int,country:string}>
	 */
	private static function parseTransferHistoryEvents($html) {
		$html = (string) $html;
		if (!strlen($html)) {
			return array();
		}

		$doc = new DOMDocument();
		@$doc->loadHTML('<?xml encoding="UTF-8">' . $html);
		$xpath = new DOMXPath($doc);

		$events = array();

		// Heuristic: Transfermarkt tables usually use class "items".
		// Prefer tbody rows (skip headers).
		$rows = $xpath->query("//table[contains(@class,'items')]//tbody/tr");
		if (!$rows || $rows->length < 1) {
			// fallback: try any rows
			$rows = $xpath->query("//table[contains(@class,'items')]//tr");
		}
		if (!$rows || $rows->length < 1) {
			return array();
		}

		for ($i = 0; $i < $rows->length; $i++) {
			$row = $rows->item($i);
			if (!$row) continue;

			// Find a transfer date like dd.mm.yyyy (or dd.mm.yy) in the row.
			$text = self::_normText($row->textContent);
			$ts = 0;
			if (preg_match('/(\d{2})\.(\d{2})\.(\d{4}|\d{2})/', $text, $m)) {
				$day = (int) $m[1];
				$mon = (int) $m[2];
				$year = (int) $m[3];
				if ($year < 100) {
					$year = ($year >= 50) ? (1900 + $year) : (2000 + $year);
				}
				$ts = @mktime(0, 0, 0, $mon, $day, $year);
				if (!$ts) $ts = 0;
			}
			if ($ts <= 0) {
				continue;
			}

			// Country: prefer the flag near the destination club ("Aufnehmender Verein").
			// IMPORTANT: Do NOT just take the last flag in the row (can be nationality/competition/etc.).
			$country = '';

			$tds = $xpath->query("./td", $row);
			if ($tds && $tds->length) {
				// Heuristic: the destination club column usually sits after "Abgebender Verein".
				// Try to find a td that contains a club link (verein/profil) AND a flag image.
				for ($ti = 0; $ti < $tds->length; $ti++) {
					$td = $tds->item($ti);
					if (!$td) continue;
					$clubLink = $xpath->query(".//a[contains(@href,'/startseite/verein/') or contains(@href,'/profil/verein/') or contains(@href,'/verein/')]", $td)->item(0);
					if (!$clubLink) continue;

					// Flag in the same cell (best case).
					$img = $xpath->query(".//img[contains(@class,'flaggenrahmen') or contains(@src,'flaggen') or contains(@src,'flags')]", $td)->item(0);
					if ($img instanceof DOMElement) {
						$t = self::_normText($img->getAttribute('title'));
						if (strlen($t)) { $country = $t; break; }
						$a = self::_normText($img->getAttribute('alt'));
						if (strlen($a)) { $country = $a; break; }
					}

					// If no flag in the cell, some layouts place it next to the club cell. Check the next td.
					if ($ti + 1 < $tds->length) {
						$td2 = $tds->item($ti + 1);
						if ($td2) {
							$img2 = $xpath->query(".//img[contains(@class,'flaggenrahmen') or contains(@src,'flaggen') or contains(@src,'flags')]", $td2)->item(0);
							if ($img2 instanceof DOMElement) {
								$t = self::_normText($img2->getAttribute('title'));
								if (strlen($t)) { $country = $t; break; }
								$a = self::_normText($img2->getAttribute('alt'));
								if (strlen($a)) { $country = $a; break; }
							}
						}
					}
				}
			}

			// Fallback: take the last plausible flag title in the row (older behavior, but only as fallback).
			if (!strlen($country)) {
				$imgs = $xpath->query(".//*[contains(@class,'flaggenrahmen') or self::img[contains(@src,'flaggen')] or self::img[contains(@src,'flags')]]", $row);
				if ($imgs && $imgs->length) {
					for ($k = $imgs->length - 1; $k >= 0; $k--) {
						$img = $imgs->item($k);
						if ($img instanceof DOMElement) {
							$t = self::_normText($img->getAttribute('title'));
							if (strlen($t)) { $country = $t; break; }
							$alt = self::_normText($img->getAttribute('alt'));
							if (strlen($alt)) { $country = $alt; break; }
						}
					}
				}
			}

			// Fallback: if no country was found, try to infer from any title-bearing elements.
			if (!strlen($country)) {
				$nodeTitles = $xpath->query(".//*[@title]", $row);
				if ($nodeTitles && $nodeTitles->length) {
					for ($k = $nodeTitles->length - 1; $k >= 0; $k--) {
						$el = $nodeTitles->item($k);
						if ($el instanceof DOMElement) {
							$t = self::_normText($el->getAttribute('title'));
							// Keep it conservative: only accept plausible country labels (length and no prices).
							if (strlen($t) >= 3 && !preg_match('/€|mio|Mill|loan|Leihe/i', $t)) {
								$country = $t;
								break;
							}
						}
					}
				}
			}

			// If still no country was found, skip this event.
			if (!strlen($country)) {
				continue;
			}

			$events[] = array('ts' => (int) $ts, 'country' => (string) $country);
		}

		return $events;
	}

	private static function importYouthPlayersFromSquad(DbConnection $db, array $squad, $proClubId, $reserveClubId, array $header, array $options = array()) {
        if (!empty($options['skip_existing_profile_reads'])) {
            $squad=self::newFamilyPlayers($db,$squad,$options);
            if (!$squad) return 0;
        }
		$imported = 0;
        $birthdaysUpdated = 0;
		$secondaryPositionsRecognized = 0;
		$secondaryPositionsStored = 0;
		$finePositionColumnsAvailable = self::hasFinePositionColumns($db, 'youthplayer');
        $generationSchema=array_flip(array_column(RmdSpotlightService::query($db,'SHOW COLUMNS FROM youthplayer'),'Field'));
        $source=(string)(($header['league']??'')?:($header['league_code']??''));
        $country=(string)($header['country']??'');
        CompetitionStrengthService::rememberReference($db,(int)$proClubId,'youth',0,$source,$country);
        $competition=CompetitionStrengthService::forTeam($db,0,(int)$proClubId,'youth',$source,$country);
        $decimalBasis=PlayerRatingService::decimalStorageReady($db);
		$profileFetchDiagnostics = array();
		if (!$finePositionColumnsAvailable) {
			self::emitProgress($options, 'WARNUNG: DB-Spalten fuer Nebenpositionen fehlen in youthplayer; position_second/position_third konnten nicht bestaetigt werden.');
		}
		$profileBundleCache = self::prefetchPlayerProfileBundlesForSquad($squad, 'https://www.transfermarkt.de', $options);
		foreach ($squad as $p) {
            if ((int)($p['tm_player_id']??0)<1) {
                self::emitProgress($options, 'Spielerzuordnung prüfen: ' . (string) ($p['full_name'] ?? '') . ' · Transfermarkt-ID fehlt.');
                continue;
            }
			$names = self::splitName($p['full_name']);
			$first = self::_truncate($names[0], 30);
			$last = self::_truncate($names[1], 30);

			$posMainCode = !empty($p['position_main_code']) ? trim((string) $p['position_main_code']) : '';
			$posSecondCode = isset($p['position_second_code']) && $p['position_second_code'] !== null ? trim((string) $p['position_second_code']) : '';
			$posThirdCode = isset($p['position_third_code']) && $p['position_third_code'] !== null ? trim((string) $p['position_third_code']) : '';
			$needsProfileDetails = !empty($p['tm_player_id']) && empty($p['profile_prepared'])
                && (empty($p['api_profile_href']) || !self::normalizeImportedBirthday((string)($p['birthday']??'')));
			if ($needsProfileDetails && !empty($p['tm_player_id'])) {
				$tmPlayerId = (string) $p['tm_player_id'];
				if (!isset($profileBundleCache[$tmPlayerId])) {
					try {
						$profileBundleCache[$tmPlayerId] = self::fetchPlayerProfileBundleForSquadRow($p, 'https://www.transfermarkt.de', $profileFetchDiagnostics);
					} catch (\Throwable $e) {
						$profileBundleCache[$tmPlayerId] = array();
						self::incrementProfileFetchDiagnostic($profileFetchDiagnostics, 'direct_error', $p, '', $e->getMessage());
					}
				} elseif (!self::hasProfileSecondaryPositions($profileBundleCache[$tmPlayerId])) {
					try {
						$secondaryProfileBundle = self::fetchPlayerProfileBundleForSquadRow($p, 'https://www.transfermarkt.de', $profileFetchDiagnostics);
						if (self::hasProfileSecondaryPositions($secondaryProfileBundle)) {
							$profileBundleCache[$tmPlayerId] = array_merge($profileBundleCache[$tmPlayerId], $secondaryProfileBundle);
						}
					} catch (\Throwable $e) {
						// Keep the already cached profile details for height/foot if the retry fails.
						self::incrementProfileFetchDiagnostic($profileFetchDiagnostics, 'direct_error', $p, '', $e->getMessage());
					}
				}
				self::mergeReliableProfileDetailsIntoSquadRow($p, $profileBundleCache[$tmPlayerId]);
				$posMainCode = !empty($p['position_main_code']) ? trim((string) $p['position_main_code']) : $posMainCode;
				$posSecondCode = isset($p['position_second_code']) && $p['position_second_code'] !== null ? trim((string) $p['position_second_code']) : '';
				$posThirdCode = isset($p['position_third_code']) && $p['position_third_code'] !== null ? trim((string) $p['position_third_code']) : '';
			}
			$hasSecondaryPositions = ($posSecondCode !== '' || $posThirdCode !== '');
			if ($hasSecondaryPositions) {
				$secondaryPositionsRecognized++;
			}
			$position = !empty($p['position_group']) ? $p['position_group'] : 'Mittelfeld';
			if ($posMainCode !== '') {
				if ($posMainCode === 'T') {
					$position = 'Torwart';
				} elseif (in_array($posMainCode, array('LV', 'IV', 'RV'), true)) {
					$position = 'Abwehr';
				} elseif (in_array($posMainCode, array('LS', 'RS', 'MS'), true)) {
					$position = 'Sturm';
				} else {
					$position = 'Mittelfeld';
				}
			}
            $birthday=self::normalizeImportedBirthday((string)($p['birthday']??''));
            if (!$birthday) {
                self::emitProgress($options,'Übersprungen · Geburtsdatum ungeklärt: '.(string)$p['full_name']);
                continue;
            }
            $sourceAge=YouthPlayersDataService::eligibleYouthAge($birthday,(int)getNowAsTimestamp());
            $mvImport=max(0,(int)($p['marktwert_eur']??0));
            $tmId=(int)($p['tm_player_id']??0);
            $identityReady=$tmId>0 && ExternalPlayerIdentityService::ready($db);
            $existingYouthPlayer=null;
            if ($identityReady) {
                $known=ExternalPlayerIdentityService::byTransfermarkt($db,$tmId);
                if ($known && (count($known)!==1 || $known[0]['scope']!=='youthplayer'
                    || (int)$known[0]['row']['team_id']!==(int)$proClubId)) {
                    self::emitProgress($options,'Jugendspielerzuordnung prüfen: '.(string)$p['full_name'].' · Spieler bereits einem anderen Kader zugeordnet oder mehrdeutig.');
                    continue;
                }
                $existingYouthPlayer=$known[0]['row']??null;
            }
            if (!$existingYouthPlayer) {
                $matches=self::youthImportNameMatches($db,(int)$proClubId,$first,$last,$birthday);
                if (count($matches)>1) {
                    self::emitProgress($options,'Mehrere Jugendspieler mit gleichem Namen: '.(string)$p['full_name']);
                    continue;
                }
                $existingYouthPlayer=$matches[0]??null;
            }
            if ($existingYouthPlayer) {
                if ($identityReady) {
                    $local=ExternalPlayerIdentityService::byInternal($db,'youthplayer',(int)$existingYouthPlayer['id']);
                    if (($local['tm']??0)===$tmId && $birthday && isset($generationSchema['geburtstag'])) {
                        $birthdaysUpdated+=(int)self::saveMissingYouthBirthday($db,(int)$existingYouthPlayer['id'],$tmId,$birthday);
                    }
                }
                continue;
            }
            if ($sourceAge === null) {
                self::emitProgress($options,'Übersprungen · nicht jugendspielberechtigt: '.(string)$p['full_name']);
                continue;
            }
            $age=$p['age']=$sourceAge;
            $p['birthday']=$birthday;
			$positions=self::importPositions($posMainCode?:PlayerAttributeDefinitionService::defaultMainPositionFromGroup($position),$posSecondCode,$posThirdCode);
            $p['generation_observations']=AttributeGenerationService::storedObservations($db,(int)($p['tm_player_id']??0));
            $initial=$options['fm_initialization']['plans']['youthplayer'][(int)$p['tm_player_id']]['columns']
                ??HistoricalPlayerAssessmentService::provisionalImportProfile($p,$source,'youth',$positions,$generationSchema,$competition,$decimalBasis);
            [$posMainCode,$posSecondCode,$posThirdCode]=array_pad(self::importedPlayerPositions(
                $db,$p,$positions,'youthplayer',$options
            ),3,'');
            $hasSecondaryPositions=$posSecondCode!=='' || $posThirdCode!=='';
            $youthStrength = $initial['strength'];
			$youthPotential = $initial['potenzial'] ?? max(45, min(100, $youthStrength + mt_rand(8, 26)));
			$youthTalent = max(35, min(100, (int) round($youthPotential * 0.82 + max(0, 19 - $age) * 2)));
			$nation = !empty($p['nation']) ? self::_truncate($p['nation'], 30) : self::guessCountryFromLeagueLabel(isset($header['league']) ? $header['league'] : '');
			$groesse = isset($p['groesse']) && $p['groesse'] >= 140 && $p['groesse'] <= 220 ? (int) $p['groesse'] : ($initial?175:mt_rand(165, 198));
			$starkerFuss = isset($p['starker_fuss']) && strlen($p['starker_fuss']) ? $p['starker_fuss'] : ($initial?'rechts':(mt_rand(1, 100) <= 5 ? 'beidfuessig' : (mt_rand(1, 100) <= 35 ? 'links' : 'rechts')));

			$insertCols = array(
				'team_id' => $proClubId,
				'firstname' => $first,
				'lastname' => $last,
				'age' => $sourceAge,
				'position' => $position,
				'nation' => $nation,
				'groesse' => $groesse,
				'starker_fuss' => $starkerFuss,
				'strength' => (int) $youthStrength,
				'marktwert' => $mvImport,
				'potenzial' => (string) $youthPotential,
				'talent' => (string) $youthTalent,
				'development_rate' => (string) max(70, min(180, (int) round(75 + ($youthTalent * 0.75)))),
				'pro_readiness' => (string) max(1, min(100, (int) round($youthStrength + max(0, $age - 16) * 6))),
			);
            if (isset($generationSchema['w_frische'])) $insertCols['w_frische']=90;
            if ($birthday && isset($generationSchema['geburtstag']) && GamePlayerDevelopmentService::birthday((string)$birthday)) {
                $insertCols['geburtstag']=$birthday;
            }
			if ($posMainCode !== '') {
				$insertCols['position_main'] = $posMainCode;
				if ($posSecondCode !== '' && $posSecondCode !== $posMainCode) {
					$insertCols['position_second'] = $posSecondCode;
				}
				if ($posThirdCode !== '' && $posThirdCode !== $posMainCode && $posThirdCode !== $posSecondCode) {
					$insertCols['position_third'] = $posThirdCode;
				}
			}
			// Set mother language for youth players (they usually have no meaningful TM history).
			if (class_exists('LanguagesDataService')) {
				try {
					LanguagesDataService::ensureSchema($db);
                    if (self::hasColumn($db, 'youthplayer', 'language_mother')) {
                        $insertCols['language_mother'] = LanguagesDataService::normalizeNationToLanguageCode($nation);
                    }
				} catch (\Throwable $e) {
					// ignore
				}
			}
			if (class_exists('PlayerPotentialService')) {
				PlayerPotentialService::ensureSchema($db);
				if (empty($insertCols['potenzial'])) {
					$insertCols['potenzial'] = (string) PlayerPotentialService::generateInitialYouthPotenzial($age, (int) $youthStrength);
				}
			}
            if ($initial) $insertCols=array_replace($insertCols,$initial);
            $stateKey=GamePlayerDevelopmentService::STATE;
            if (isset($insertCols[$stateKey])) {
                $state=json_decode((string)$insertCols[$stateKey],true,64,JSON_THROW_ON_ERROR);
                $state['initial_rating_birth_verified']=true;
                $state['import_market_value_source']=$mvImport>0?'transfermarkt':'unpublished';
                $insertCols[$stateKey]=json_encode($state,JSON_THROW_ON_ERROR);
            }
			$identity=ExternalPlayerIdentityService::transfermarktImport($db,(int)($p['tm_player_id']??0),
				(string)$p['full_name'],(string)$birthday,'youthplayer',static function() use($db,$insertCols) {
					$db->queryInsert($insertCols,'youthplayer');
					return (int)$db->getLastInsertedId();
				},$options['fm_initialization']??null,$p);
			if ($identity['status']!=='created') {
				if ($identity['status']==='conflict') self::emitProgress($options,'Jugendspielerzuordnung prüfen: '.(string)$p['full_name'].' · '.($identity['reason']??'Abweichende vorhandene Zuordnung.'));
				continue;
			}
			$youthNewId=$identity['id'];
            if ($issue=$identity['attribute_issue']??null) {
                self::emitProgress($options,'Attributkonflikt für '.$p['full_name'].' · Zielstärke '.$issue['target'].' · berechnet '.$issue['score']);
            }
			if ($youthNewId > 0 && $finePositionColumnsAvailable && $hasSecondaryPositions) {
				$secondaryPositionsStored++;
			}
			if ($youthNewId > 0 && class_exists('SquadNumberService')) {
				try { SquadNumberService::registerImportedNumber($db, (int) $proClubId, 'youth', $youthNewId, isset($p['number']) ? (int) $p['number'] : 0, !empty($p['profile_href']) ? (string) $p['profile_href'] : ''); } catch (\Throwable $e) {}
			}
			if (class_exists('PlayerPotentialService') && $youthNewId > 0
                && empty($options['fm_initialization']['plans']['youthplayer'][(int)$p['tm_player_id']])) {
				try {
					$resY = $db->querySelect('*', 'youthplayer', 'id = %d', $youthNewId, 1);
					$yrow = $resY ? $resY->fetch_array() : null;
					if ($resY) {
						$resY->free();
					}
					if ($yrow) {
						PlayerPotentialService::ensureYouthPotenzialInDb($db, $yrow);
					}
				} catch (\Throwable $e) {
					// ignore
				}
			}
			$imported++;
		}
		if ($imported || $birthdaysUpdated) RmdYouthCompetitionPlan::noticeSquad($db,(int)$proClubId,RmdTestSeasonCenter::seasonTimestamp($db));
		$profileDiagnosticText = self::formatProfileFetchDiagnostics($profileFetchDiagnostics);
		if ($profileDiagnosticText !== '') {
			self::emitProgress($options, 'TM-Profilabruf-Diagnose U19: ' . $profileDiagnosticText);
		}
		self::emitProgress($options, 'TM-Nebenpositionen U19: ' . (int) $secondaryPositionsRecognized . ' erkannt, ' . (int) $secondaryPositionsStored . ' gespeichert' . ($finePositionColumnsAvailable ? '' : ' (DB-Spalten nicht verfuegbar)'));
		return $imported;
	}

	private static function hasSeniorPlayerIdentity(DbConnection $db, $teamId, $first, $last, $birthday) {
		if ($birthday) {
			$res = $db->querySelect(
				'id',
				'spieler',
				'verein_id = %d AND vorname = \'%s\' AND nachname = \'%s\' AND geburtstag = \'%s\' AND status = \'1\'',
				array($teamId, $first, $last, $birthday),
				1
			);
		} else {
			$res = $db->querySelect(
				'id',
				'spieler',
				'verein_id = %d AND vorname = \'%s\' AND nachname = \'%s\' AND status = \'1\'',
				array($teamId, $first, $last),
				1
			);
		}
		$row = $res->fetch_array();
		$res->free();
		return !!$row;
	}

	private static function hasSeniorPlayerIdentityInTeams(DbConnection $db, $primaryTeamId, array $additionalTeamIds, $first, $last, $birthday) {
		return !!self::findSeniorPlayerIdentityInTeams($db, $primaryTeamId, $additionalTeamIds, $first, $last, $birthday);
	}

	private static function findSeniorPlayerIdentityInTeams(DbConnection $db, $primaryTeamId, array $additionalTeamIds, $first, $last, $birthday) {
		$teamIds = array((int) $primaryTeamId);
		foreach ($additionalTeamIds as $id) {
			$id = (int) $id;
			if ($id > 0 && !in_array($id, $teamIds, true)) {
				$teamIds[] = $id;
			}
		}

		foreach ($teamIds as $teamId) {
			$where = 'verein_id = %d AND vorname = \'%s\' AND nachname = \'%s\' AND status = \'1\'';
			$params = array($teamId, $first, $last);
			if ($birthday) { $where .= ' AND geburtstag = \'%s\''; $params[] = $birthday; }
			$identityColumns = 'id, verein_id, team_type, picture, marktwert';
			if (self::hasColumn($db, 'spieler', 'transfermarkt_player_id')) $identityColumns .= ', transfermarkt_player_id';
			$res = $db->querySelect($identityColumns, 'spieler', $where, $params, 1);
			$row = $res->fetch_array(); $res->free();
			if ($row) return $row;
		}
		return null;
	}

	private static function findSeniorPlayerByExternalIdInTeams(DbConnection $db, $primaryTeamId, array $additionalTeamIds, $tmPlayerId) {
		$tmPlayerId = (int) $tmPlayerId;
		if ($tmPlayerId < 1 || !self::hasColumn($db, 'spieler', 'transfermarkt_player_id')) return null;
		$teamIds = array((int) $primaryTeamId);
		foreach ($additionalTeamIds as $id) {
			$id = (int) $id;
			if ($id > 0 && !in_array($id, $teamIds, true)) $teamIds[] = $id;
		}
		$idList = implode(',', array_map('intval', $teamIds));
		$res = $db->querySelect(
			'id, verein_id, team_type, picture, marktwert, transfermarkt_player_id',
			'spieler',
			'transfermarkt_player_id = %d AND verein_id IN (' . $idList . ') AND status = \'1\'',
			$tmPlayerId,
			1
		);
		$row = $res->fetch_array();
		$res->free();
		return $row ?: null;
	}

	private static function countActivePlayersForTeam(DbConnection $db, $teamId) {
		$res = $db->querySelect('COUNT(*) AS amount', 'spieler', 'verein_id = %d AND status = \'1\'', (int) $teamId, 1);
		$row = $res->fetch_array();
		$res->free();
		return (int) ($row['amount'] ?? 0);
	}

	/**
	 * Nur gleicher Eintrag im Jugendkader zählt — nicht die Profi-/Reservemannschaft.
	 * (U19-Kader und Profikader überlappen oft bei 18/19-Jährigen mit hohem Marktwert.)
	 */
    private static function youthImportNameMatches(DbConnection $db,int $team,string $first,string $last,?string $birthday): array {
        $rows=RmdSpotlightService::query($db,'SELECT * FROM youthplayer WHERE team_id=? AND firstname=? AND lastname=?',[$team,$first,$last]);
        return array_values(array_filter($rows,static fn($row)=>!$birthday
            || !self::normalizeImportedBirthday((string)($row['geburtstag']??'')) || $row['geburtstag']===$birthday));
    }

    public static function normalizeImportedBirthday(string $value,bool $allowFuture=false): ?string {
        $value=trim((string)preg_replace('/\s*\(\d{1,3}\)\s*$/u','',self::_normText($value)));
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$value,$parts)) {
            [, $year,$month,$day]=$parts;
        } elseif (preg_match('/^(\d{1,2})([.\/])(\d{1,2})\2(\d{4})$/D',$value,$parts)) {
            [, $day,,$month,$year]=$parts;
        } else {
            if (!preg_match('/^(?:(\d{1,2})\.?\s+([\p{L}.]+)\s+(\d{4})|([\p{L}.]+)\s+(\d{1,2}),?\s+(\d{4}))$/uD',$value,$parts)) return null;
            $day=$parts[1]?:$parts[5];
            $year=$parts[3]?:$parts[6];
            $label=mb_strtolower(rtrim($parts[2]?:$parts[4],'.'),'UTF-8');
            $months=[
                1=>'jan january januar janvier enero gennaio',2=>'feb february februar février febrero febbraio',
                3=>'mar march mär märz mars marzo',4=>'apr april avril abril aprile',
                5=>'may mai mayo maggio',6=>'jun june juni juin junio giugno',
                7=>'jul july juli juillet julio luglio',8=>'aug august août agosto',
                9=>'sep sept september septembre septiembre settembre',10=>'oct okt october oktober octobre octubre ottobre',
                11=>'nov november novembre noviembre',12=>'dec dez december dezember décembre diciembre dicembre',
            ];
            $month=0;
            foreach ($months as $number=>$names) {
                if (in_array($label,explode(' ',$names),true)) {
                    $month=$number;
                    break;
                }
            }
        }
        if ((int)$year<1900 || !checkdate((int)$month,(int)$day,(int)$year)) return null;
        $birthday=sprintf('%04d-%02d-%02d',$year,$month,$day);
        return ($allowFuture || $birthday<=date('Y-m-d'))?$birthday:null;
    }

    public static function fetchVerifiedYouthBirthday(int $tm): ?string {
        if ($tm<1) return null;
        $bundle=self::fetchPlayerProfileBundleFromTransfermarktDataApi($tm);
        $birthday=self::normalizeImportedBirthday((string)($bundle['geburtstag']??''));
        if ($birthday) return $birthday;
        $profile=self::fetchPlayerProfileHtml($tm,['no_search'=>true,'timeout'=>8]);
        $path=(string)parse_url((string)($profile['effective_url']??''),PHP_URL_PATH);
        if (!preg_match('~/spieler/'.$tm.'(?:/|$)~D',$path) || (int)($profile['tm_player_id']??0)!==$tm
            || !self::isTmPlayerProfileHtml($profile['html']??'',(string)$tm)) return null;
        $bundle=self::parsePlayerProfileBundleFromHtml($profile['html']);
        return self::normalizeImportedBirthday((string)($bundle['geburtstag']??''));
    }

    public static function saveMissingYouthBirthday(DbConnection $db,int $id,int $tm,string $birthday): bool {
        return self::saveMissingVerifiedBirthday($db,'youthplayer',$id,$tm,$birthday);
    }

    public static function saveMissingVerifiedBirthday(DbConnection $db,string $scope,int $id,int $tm,string $birthday): bool {
        $table=match ($scope) {'player'=>'spieler','youthplayer'=>'youthplayer',default=>null};
        $birthday=self::normalizeImportedBirthday($birthday);
        $age=$birthday?self::ageFromBirthday($birthday):null;
        if (!$table || $age===null || $tm<1 || !self::hasColumn($db,$table,'geburtstag')) return false;
        return ExternalPlayerIdentityService::lock($db,static function()use($db,$scope,$table,$id,$tm,$birthday,$age) {
            $known=ExternalPlayerIdentityService::byTransfermarkt($db,$tm);
            if (count($known)!==1 || $known[0]['scope']!==$scope || (int)$known[0]['id']!==$id) return false;
            if (self::normalizeImportedBirthday((string)($known[0]['row']['geburtstag']??''))) return false;
            RmdSpotlightService::query($db,"UPDATE $table SET geburtstag=?,age=? WHERE id=?
                AND (geburtstag IS NULL OR CAST(geburtstag AS CHAR) IN ('','0000-00-00'))",
                [$birthday,$age,$id],$updated);
            return $updated===1;
        });
    }

	private static function guessCountryFromLeagueLabel($label) {
		$label = self::_normText((string) $label);
		if (!strlen($label)) return '';
		$parts = explode(':', $label);
		if (count($parts) > 1) $label = trim($parts[0]);
		$parts = explode('-', $label);
		return trim($parts[0]);
	}

	private static function _normText($s) {
		return trim(preg_replace('/\s+/u', ' ', $s));
	}

	private static function _truncate($s, $max) {
		$s = (string) $s;
		if (function_exists('mb_substr')) {
			return mb_strlen($s, 'UTF-8') > $max ? mb_substr($s, 0, $max, 'UTF-8') : $s;
		}
		return strlen($s) > $max ? substr($s, 0, $max) : $s;
	}

	private static function _shortCode($name) {
		$t = preg_replace('/[^a-zA-ZÄÖÜäöüß]/u', '', $name);
		$t = strtoupper($t);
		return self::_truncate($t, 5);
	}

	/**
	 * @return array{0:string,1:string}
	 */
	private static function cleanTmOgTitleName($title) {
		$title = html_entity_decode(trim((string) $title), ENT_QUOTES, 'UTF-8');
		$title = preg_replace('/\s*\|\s*Transfermarkt.*$/iu', '', $title);
		$title = preg_replace('/\s*-\s*(?:Vereinsprofil|Club\s+profile|Kader|Squad)\b.*$/iu', '', $title);
		$title = preg_replace('/\s*-\s*Spielerprofil\b.*$/iu', '', $title);
		$title = preg_replace('/\s*-\s*Player\s+profile\b.*$/iu', '', $title);
		$title = preg_replace('/\s*-\s*Profil\b.*$/iu', '', $title);
		return self::_normText($title);
	}

	private static function sanitizePlayerNamePart($part) {
		$part = self::_normText($part);
		$part = preg_replace('/^\s*#\s*\d+\s*/u', '', $part);
		$part = preg_replace('/\s*-\s*Spielerprofil\b.*$/iu', '', $part);
		$part = preg_replace('/\s*-\s*Player\s+profile\b.*$/iu', '', $part);
		$part = preg_replace('/\s*\|\s*Transfermarkt.*$/iu', '', $part);
		return trim($part);
	}

	/**
	 * @param string $line Rohtext aus TM „Staatsbürgerschaft:“
	 */
	private static function normalizeTmNationCitizenshipLine($line) {
		$line = (string) $line;
		$line = preg_replace('/!\[\s*Image\s+\d+\s*:\s*([^\]]+)\]\([^)]+\)/iu', ' $1 ', $line);
		$line = preg_replace('/!\[([^\]]+)\]\([^)]+\)/u', ' $1 ', $line);
		$line = preg_replace('/\[([^\]]+)\]\([^)]+\)/u', ' $1 ', $line);
		$line = self::_normText(strip_tags($line));
		if (!strlen($line)) {
			return '';
		}
		if (preg_match('/^(?:Image(?:\s+\d+)?|Flag|flag icon|Verifiziert|Verified|Social Media Links?)$/iu', $line)) {
			return '';
		}
		$line = preg_replace('/\s+(?:Second|Dual|Without|Without\s+national\s+team|Ohne|Aktuell).*$/iu', '', $line);
		$line = preg_replace('/\b([A-Za-zÄÖÜäöüß\.\-]+(?:\s+[a-zäöüß\.\-]+)*)\s+\1\b/u', '$1', $line);
		$line = trim(preg_replace('/\s+/', ' ', $line));
		if (preg_match('/^([A-Za-zÄÖÜäöüß\.\-]+(?:\s+(?:und|and|of|de|da|do|e)\s+)?[A-Za-zÄÖÜäöüß\.\-]+)\b/u', $line, $m)) {
			return trim((string) $m[1]);
		}
		$parts = preg_split('/\s{2,}/u', $line);
		if (is_array($parts) && isset($parts[0]) && strlen(trim($parts[0]))) {
			return trim((string) $parts[0]);
		}
		return self::_truncate($line, 30);
	}

	/**
	 * @param string $html
	 * @param DOMXPath|null $xpath
	 * @return array<int,string>
	 */
	private static function extractTmNationsFromProfileHtml($html, $xpath = null) {
		$html = (string) $html;
		$nations = array();
		$add = function($n) use (&$nations) {
			$n = self::normalizeTmNationCitizenshipLine($n);
			if (strlen($n) && !in_array($n, $nations, true)) {
				$nations[] = $n;
			}
		};

		if (preg_match('/(?:Staatsbürgerschaft|Staatsangehörigkeit|Citizenship|Nationality)[\s\S]{0,1000}/iu', $html, $block)) {
			if (preg_match_all('/(?:title|alt)="([^"]+)"/iu', (string) $block[0], $fm)) {
				foreach ($fm[1] as $flagTitle) {
					$add($flagTitle);
				}
			}
		}
		if (preg_match('/Staatsangehörigkeit[\s\S]{0,1000}/iu', $html, $block)) {
			if (preg_match_all('/(?:title|alt)="([^"]+)"/iu', (string) $block[0], $fm)) {
				foreach ($fm[1] as $flagTitle) {
					$add($flagTitle);
				}
			}
		}
		if (preg_match('/(?:Staatsbürgerschaft|Staatsangehörigkeit|Citizenship|Nationality)\s*:\s*([^<\n]+)/iu', $html, $nm)) {
			$line = self::_normText(strip_tags((string) $nm[1]));
			if (preg_match_all('/\b([A-ZÄÖÜ][\p{L}\.\-]+(?:\s+(?:und|and)\s+[\p{L}\.\-]+(?:\s+[\p{L}\.\-]+)?)?)\b/u', $line, $cm)) {
				foreach ($cm[1] as $cand) {
					$add($cand);
				}
			}
			if (!count($nations)) {
				$add($line);
			}
		}

		if ($xpath instanceof DOMXPath) {
			$natNodes = $xpath->query("//li[contains(@class,'data-header__label')][contains(.,'Staatsbürgerschaft') or contains(.,'Staatsangehörigkeit') or contains(.,'Nationality') or contains(.,'Citizenship')]//img[contains(@class,'flaggenrahmen') or contains(@src,'flaggen') or contains(@src,'flags')]");
			if ($natNodes) {
				for ($ni = 0; $ni < $natNodes->length; $ni++) {
					$natImg = $natNodes->item($ni);
					if (!($natImg instanceof DOMElement)) {
						continue;
					}
					$nv = self::_normText($natImg->getAttribute('title'));
					if (!strlen($nv)) {
						$nv = self::_normText($natImg->getAttribute('alt'));
					}
					$add($nv);
				}
			}
			$infoLabels = $xpath->query("//*[contains(@class,'info-table__content--regular')][contains(.,'Staatsbürgerschaft') or contains(.,'Staatsangehörigkeit') or contains(.,'Nationality') or contains(.,'Citizenship')]");
			if ($infoLabels) {
				for ($li = 0; $li < $infoLabels->length; $li++) {
					$label = $infoLabels->item($li);
					if (!($label instanceof DOMElement)) {
						continue;
					}
					for ($sib = $label->nextSibling; $sib; $sib = $sib->nextSibling) {
						if ($sib instanceof DOMElement && strpos(' ' . $sib->getAttribute('class') . ' ', ' info-table__content--regular ') !== false) {
							break;
						}
						if (!($sib instanceof DOMElement)) {
							continue;
						}
						$imgs = $xpath->query(".//img[contains(@class,'flaggenrahmen') or contains(@src,'flaggen') or contains(@src,'flags')]", $sib);
						if ($imgs) {
							for ($ii = 0; $ii < $imgs->length; $ii++) {
								$img = $imgs->item($ii);
								if (!($img instanceof DOMElement)) {
									continue;
								}
								$nv = self::_normText($img->getAttribute('title'));
								if (!strlen($nv)) {
									$nv = self::_normText($img->getAttribute('alt'));
								}
								$add($nv);
							}
						}
						$textOnly = self::_normText($sib->textContent);
						if (preg_match_all('/\b([A-ZÄÖÜ][\p{L}\.\-]+(?:\s+(?:und|and|of|de|da|do|e)\s+[\p{L}\.\-]+)?)\b/u', $textOnly, $tm)) {
							foreach ($tm[1] as $cand) {
								$add($cand);
							}
						}
					}
				}
			}
		}

		return $nations;
	}

	private static function splitName($full) {
		$full = self::_normText($full);
		if (!strlen($full)) {
			return array('Spieler', 'Unbekannt');
		}
		$parts = preg_split('/\s+/u', $full, 2, PREG_SPLIT_NO_EMPTY);
		if (count($parts) === 1) {
			return array($parts[0], '-');
		}
		return array($parts[0], trim((string) $parts[1]));
	}

	private static function ageFromBirthday($ymd) {
		$birth=GamePlayerDevelopmentService::birthday((string)$ymd);
		$today=RmdCompetitionTimes::day((int)getNowAsTimestamp())->setTime(0,0);
		if (!$birth || $birth->format('Y-m-d')>$today->format('Y-m-d')) return null;
		return (new DateTimeImmutable($birth->format('Y-m-d'),$today->getTimezone()))->diff($today)->y;
	}

	/**
	 * @return string filename (without path) or ''
	 */
	public static function downloadBinaryFile($url, $dir, $baseName, $retryDepth = 0) {
		if (!is_dir($dir) || !is_writable($dir)) {
			return '';
		}
		$headers = array(
			'Accept: image/jpeg,image/png,image/gif,image/*;q=0.8,*/*;q=0.5',
			'Accept-Language: de-DE,de;q=0.9,en;q=0.8',
			'Referer: https://www.transfermarkt.de/'
		);
        $result = self::fetchUrlAttempt($url, self::USER_AGENT, $headers, 12);
        $data = $result['html'];
        $code = $result['code'];
        $validImage = $data !== false && $code >= 200 && $code < 300 && strlen($data) >= 50;
		if ($validImage && function_exists('getimagesizefromstring')) {
			$validImage = @getimagesizefromstring((string) $data) !== false;
		}
		if (!$validImage) {
			if ((int) $retryDepth < 2) {
				$candidates = array((string) $url);
				$candidates[] = preg_replace('#/portrait/(?:small|medium)/#i', '/portrait/header/', (string) $url);
				$candidates[] = preg_replace('#/portrait/(?:small|medium|header)/#i', '/portrait/big/', (string) $url);
				// Transfermarkt's new image host occasionally answers 502/504 while
				// the legacy CDN still serves the exact same portrait immediately.
			if (preg_match('~https?://img\.a\.transfermarkt\.technology/portrait/(?:big|header|medium|small)/([^/?#]+)~i', (string) $url, $legacyMatch)) {
					$candidates[] = 'https://tmssl.akamaized.net/images/portrait/originals/' . $legacyMatch[1];
				}
				foreach (array_values(array_unique($candidates)) as $candidateUrl) {
					if ($candidateUrl === '' || ($candidateUrl === (string) $url && (int) $retryDepth > 0)) continue;
					$retried = self::downloadBinaryFile($candidateUrl, $dir, $baseName, (int) $retryDepth + 1);
					if ($retried !== '') return $retried;
				}
			}
			return '';
		}
		$ext = 'jpg';
		if (strncmp($data, "\x89PNG", 4) === 0) {
			$ext = 'png';
		} elseif (strncmp($data, 'GIF8', 4) === 0) {
			$ext = 'gif';
		} elseif (strncmp($data, 'RIFF', 4) === 0 && substr($data, 8, 4) === 'WEBP') {
			$ext = 'webp';

		}
		if ($ext === 'webp' && function_exists('imagecreatefromstring') && function_exists('imagepng')) {
			$im = @imagecreatefromstring($data);
			if ($im) {
				$fn = $baseName . '.png';
				$path = $dir . '/' . $fn;
				$ok = @imagepng($im, $path, 6);
				imagedestroy($im);
				return $ok ? $fn : '';
			}
		}
		$fn = $baseName . '.' . $ext;
		$path = $dir . '/' . $fn;
		if (@file_put_contents($path, $data) === false) {
			return '';
		}
		return $fn;
	}

	/**
	 * Pulls detailed TM positions for an already imported club and updates only
	 * existing senior players. This is intentionally a narrow repair tool: no new
	 * players, no team creation, no financial data changes.
	 *
	 * @return array{club:string,checked:int,api_secondary:int,matched:int,updated:int,unchanged:int,without_secondary:int,not_matched:int,examples:array<int,string>}
	 */
	public static function backfillExistingPlayerFinePositions(DbConnection $db, $clubId, $seasonId = '', array $options = array()) {
		self::ensureSchema($db);
		$clubId = (int) $clubId;
		if ($clubId < 1) {
			throw new Exception('Ungültige Vereins-ID.');
		}
		if (!self::hasFinePositionColumns($db, 'spieler')) {
			throw new Exception('Die DB-Spalten spieler.position_second und spieler.position_third fehlen.');
		}

		$res = $db->querySelect('id,name,transfermarkt_verein_id', 'verein', 'id = %d', array($clubId), 1);
		$club = $res ? $res->fetch_array() : null;
		if ($res) { $res->free(); }
		if (!$club) {
			throw new Exception('Verein nicht gefunden.');
		}
		$tmClubId = preg_replace('/\D+/', '', (string) ($club['transfermarkt_verein_id'] ?? ''));
		if ($tmClubId === '') {
			throw new Exception('Für diesen Verein ist keine Transfermarkt-Vereins-ID gespeichert.');
		}
		$seasonId = preg_match('/^\d{4}$/', (string) $seasonId) ? (string) $seasonId : date('Y');

		self::emitProgress($options, 'TM-Nebenpositionen nachziehen: ' . (string) $club['name'] . ' · TM-Verein ' . $tmClubId . ' · Saison ' . $seasonId);
        $players=[];$legacy=[];
        foreach (['player'=>['spieler','verein_id'],'youthplayer'=>['youthplayer','team_id']] as $scope=>[$table,$teamField]) {
            if (!self::hasFinePositionColumns($db,$table)) continue;
            $seen=TrainingCenterService::rows($db,"SELECT id FROM $table WHERE $teamField=$clubId".($scope==='player'?" AND status='1'":''));
            foreach($seen as $entry) {
                $identity=ExternalPlayerIdentityService::byInternal($db,$scope,(int)$entry['id']);
                if (!$identity) continue;
                if (!$identity['tm']) {$legacy[]=$identity;continue;}
                $players[(int)$identity['tm']][]=$identity;
            }
        }
        if ($legacy && empty($options['profile_source'])) {
            try {$squad=self::fetchSquadFromTransfermarktDataApi((int)$tmClubId,$seasonId);}catch(Throwable $error){$squad=[];}
            foreach($squad as $source) {
                $tm=(int)$source['tm_player_id'];$birth=self::normalizeImportedBirthday((string)($source['birthday']??''));
                if (!$birth || isset($players[$tm]) || ExternalPlayerIdentityService::byTransfermarkt($db,$tm)) continue;
                $candidates=array_values(array_filter($legacy,static fn($candidate)=>
                    self::normalizeImportedBirthday((string)($candidate['row']['geburtstag']??''))===$birth
                    && ExternalPlayerIdentityService::nameMatch($source['full_name'],$candidate['name'])>=3));
                if (count($candidates)===1) {
                    $players[$tm]=$candidates;
                    $legacy=array_values(array_filter($legacy,static fn($candidate)=>$candidate['scope']!==$candidates[0]['scope'] || $candidate['id']!==$candidates[0]['id']));
                }
            }
        }
        $stats=['club'=>$club['name'],'checked'=>count($players)+count($legacy),'api_secondary'=>0,'matched'=>0,
            'updated'=>0,'unchanged'=>0,'without_secondary'=>0,'not_matched'=>count($legacy),'examples'=>[]];
        $candidates=[];
        foreach($players as $tm=>$matches) {
            if (count($matches)!==1 || count(ExternalPlayerIdentityService::byTransfermarkt($db,$tm))>1) {$stats['not_matched']++;continue;}
            $candidates[$tm]=['tm_player_id'=>$tm,'full_name'=>$matches[0]['name']];
        }
        $manualProfile=trim((string)($options['profile_source']??''));
        $profiles=[];$api=[];
        if ($manualProfile!=='') {
            if (strlen($manualProfile)>4_000_000) throw new DomainException('Der Profilquelltext ist zu groß.');
            $doc=new DOMDocument();
            @$doc->loadHTML($manualProfile,LIBXML_NONET);
            $xpath=new DOMXPath($doc);
            $url=$xpath->evaluate('string(//link[@rel="canonical"]/@href)');
            $tm=ExternalPlayerIdentityService::transfermarktIdFromUrl($url);
            if (!isset($candidates[$tm])) throw new DomainException('Das Transfermarkt-Profil gehört zu keinem eindeutig zugeordneten Spieler des ausgewählten Vereins.');
            $bundle=self::parsePlayerProfileBundleFromHtml($manualProfile,$tm);
            if (!self::hasProfileSecondaryPositions($bundle)) throw new DomainException('Der Profilquelltext enthält keine belegten Nebenpositionen.');
            $profiles[$tm]=$bundle;
            $candidates=[$tm=>$candidates[$tm]];
        } else {
            $oldDeadline=self::$clubNetworkDeadline;
            self::$clubNetworkDeadline=microtime(true)+22;
            try {
                $api=self::apiPositionBundles(array_keys($candidates));
                $profiles=self::prefetchPlayerProfileBundlesForSquad($candidates,'https://www.transfermarkt.de',$options+['direct_profiles'=>true]);
            } finally {self::$clubNetworkDeadline=$oldDeadline;}
        }
        if ($manualProfile!=='') {$stats['checked']=1;$stats['not_matched']=0;}
        foreach($candidates as $tm=>$source) {
            $identity=$players[$tm][0];$row=$identity['row'];
            $profile=$profiles[$tm]??[];
            $positions=self::combinePositionEvidence(['position_main_code'=>$row['position_main']],$api[$tm]??[],$profile);
            $second=$positions['position_second_code']??null;$third=$positions['position_third_code']??null;
            $stats['matched']++;
            if (!$second && !$third) {$stats['without_secondary']++;continue;}
            $stats['api_secondary']++;
            $columns=['position_second'=>$second];
            if ($third || empty($row['position_third']) || $row['position_third']===$second) $columns['position_third']=$third;
            elseif (!empty($row['position_second']) && $row['position_second']!==$second && empty($profile['position_second'])) continue;
            if (!array_diff_assoc($columns,array_intersect_key($row,$columns))) {$stats['unchanged']++;continue;}
            $isYouth=$identity['scope']==='youthplayer';
            $db->queryUpdate($columns,$isYouth?'youthplayer':'spieler',
                'id=%d AND '.($isYouth?'team_id':'verein_id')."=%d AND COALESCE(position_main,'')='%s' AND COALESCE(position_second,'')='%s' AND COALESCE(position_third,'')='%s'",
                [$identity['id'],$clubId,$row['position_main']??'',$row['position_second']??'',$row['position_third']??'']);
            $stats['updated']+=$db->connection->affected_rows>0?1:0;
        }
        self::emitProgress($options,'TM-Nebenpositionen nachgezogen: '.$stats['updated'].' aktualisiert, '.$stats['without_secondary'].' ohne belegte Nebenposition.');
        return $stats;
    }

	/**
	 * Reprocesses existing Transfermarkt portraits in uploads/player (tm_p_*),
	 * converting to PNG with transparent background where possible and updating DB filenames.
	 *
	 * @return array{scanned:int,converted:int,updated:int,skipped:int}
	 */
	public static function reprocessExistingPortraits(DbConnection $db, $dir) {
		$dir = (string) $dir;
		$out = array('scanned' => 0, 'converted' => 0, 'updated' => 0, 'skipped' => 0);
		if (!strlen($dir) || !is_dir($dir) || !is_readable($dir)) {
			return $out;
		}
		// Only consider DB-referenced files to avoid touching unrelated images.
		// NOTE: DbConnection uses vsprintf for whereCondition, so '%' must be escaped as '%%'.
		$res = $db->querySelect('id,picture', 'spieler', "picture LIKE 'tm_p_%%' AND picture <> ''", null, 0);
		$pictures = array();
		while ($row = $res->fetch_array()) {
			if (!isset($row['picture'])) continue;
			$fn = (string) $row['picture'];
			if (!strlen($fn)) continue;
			$pictures[$fn] = true;
		}
		$res->free();

		foreach (array_keys($pictures) as $fn) {
			$out['scanned']++;
			$newFn = self::removeBackgroundToPng($dir, $fn);
			if (!strlen($newFn)) {
				$out['skipped']++;
				continue;
			}
			$out['converted']++;
			// Update DB reference only if it changed.
			if ($newFn !== $fn) {
				// DbConnection has no queryUpdate helper here; use raw query safely.
				$safeOld = $db->connection->real_escape_string($fn);
				$safeNew = $db->connection->real_escape_string($newFn);
				$db->connection->query("UPDATE spieler SET picture = '" . $safeNew . "' WHERE picture = '" . $safeOld . "'");
				$out['updated']++;
			}
		}
		return $out;
	}

	/**
	 * Converts near-white background pixels to transparency and saves as PNG.
	 * Returns new filename (png) or '' if not converted.
	 */
	private static function removeBackgroundToPng($dir, $filename) {
		$dir = (string) $dir;
		$filename = (string) $filename;
		if (!strlen($dir) || !strlen($filename)) return '';
		$srcPath = rtrim($dir, '/\\') . '/' . $filename;
		if (!is_file($srcPath) || !is_readable($srcPath)) return '';
		if (!function_exists('imagecreatetruecolor')) return '';

		$ext = strtolower(pathinfo($srcPath, PATHINFO_EXTENSION));
		$im = null;
		if ($ext === 'jpg' || $ext === 'jpeg') {
			if (!function_exists('imagecreatefromjpeg')) return '';
			$im = @imagecreatefromjpeg($srcPath);
		} elseif ($ext === 'png') {
			if (!function_exists('imagecreatefrompng')) return '';
			$im = @imagecreatefrompng($srcPath);
		} elseif ($ext === 'gif') {
			if (!function_exists('imagecreatefromgif')) return '';
			$im = @imagecreatefromgif($srcPath);
		} elseif ($ext === 'webp') {
			if (!function_exists('imagecreatefromwebp')) return '';
			$im = @imagecreatefromwebp($srcPath);
		} else {
			return '';
		}
		if (!$im) return '';

		$w = imagesx($im);
		$h = imagesy($im);
		if ($w < 10 || $h < 10) {
			imagedestroy($im);
			return '';
		}

		// Robust: remove (nearly) uniform background by flood-fill from image borders.
		// Only proceed if the border looks sufficiently uniform (Transfermarkt portrait backgrounds usually are).
		// Sample more border points to be robust against JPEG artifacts / gradients.
		$borderSamples = array();
		$xs = array(0, (int) ($w * 0.25), (int) ($w * 0.5), (int) ($w * 0.75), $w - 1);
		$ys = array(0, (int) ($h * 0.25), (int) ($h * 0.5), (int) ($h * 0.75), $h - 1);
		for ($i = 0; $i < count($xs); $i++) {
			$borderSamples[] = array($xs[$i], 0);
			$borderSamples[] = array($xs[$i], $h - 1);
		}
		for ($i = 0; $i < count($ys); $i++) {
			$borderSamples[] = array(0, $ys[$i]);
			$borderSamples[] = array($w - 1, $ys[$i]);
		}

		$seeds = array();
		foreach ($borderSamples as $s) {
			$rgb = imagecolorat($im, $s[0], $s[1]);
			$seeds[] = array(
				($rgb >> 16) & 0xFF,
				($rgb >> 8) & 0xFF,
				$rgb & 0xFF
			);
		}

		$maxDist = 0;
		for ($i = 0; $i < count($seeds); $i++) {
			for ($j = $i + 1; $j < count($seeds); $j++) {
				$dr = $seeds[$i][0] - $seeds[$j][0];
				$dg = $seeds[$i][1] - $seeds[$j][1];
				$db = $seeds[$i][2] - $seeds[$j][2];
				$d = abs($dr) + abs($dg) + abs($db);
				if ($d > $maxDist) $maxDist = $d;
			}
		}
		// If the border colors vary a lot, do NOT try to remove background (too risky).
		// Allow more variance to handle light gradients + compression noise.
		if ($maxDist > 200) {
			imagedestroy($im);
			return '';
		}

		$out = imagecreatetruecolor($w, $h);
		imagealphablending($out, false);
		imagesavealpha($out, true);
		$transparent = imagecolorallocatealpha($out, 0, 0, 0, 127);
		imagefill($out, 0, 0, $transparent);

		// Pick a representative background color = average of border samples.
		$bg = array(0, 0, 0);
		for ($i = 0; $i < count($seeds); $i++) {
			$bg[0] += (int) $seeds[$i][0];
			$bg[1] += (int) $seeds[$i][1];
			$bg[2] += (int) $seeds[$i][2];
		}
		$nSeeds = max(1, count($seeds));
		$bg[0] = (int) round($bg[0] / $nSeeds);
		$bg[1] = (int) round($bg[1] / $nSeeds);
		$bg[2] = (int) round($bg[2] / $nSeeds);

		// Flood-fill from borders: mark background pixels connected to border with color close to bg.
		// Tolerance tuned for TM portrait backgrounds (white/gray gradients).
		$tol = 72; // max manhattan distance in RGB (handles light gradients)
		$visited = array_fill(0, $w * $h, false);
		$isBg = array_fill(0, $w * $h, false);

		$qx = new SplQueue();
		$qy = new SplQueue();
		$push = function($x, $y) use ($w, $h, &$visited, &$qx, &$qy) {
			if ($x < 0 || $y < 0 || $x >= $w || $y >= $h) return;
			$idx = $y * $w + $x;
			if ($visited[$idx]) return;
			$visited[$idx] = true;
			$qx->enqueue($x);
			$qy->enqueue($y);
		};
		// enqueue border pixels
		for ($x = 0; $x < $w; $x++) { $push($x, 0); $push($x, $h - 1); }
		for ($y = 0; $y < $h; $y++) { $push(0, $y); $push($w - 1, $y); }

		$bgCount = 0;
		while (!$qx->isEmpty()) {
			$x = (int) $qx->dequeue();
			$y = (int) $qy->dequeue();
			$idx = $y * $w + $x;

			$rgb = imagecolorat($im, $x, $y);
			$r = ($rgb >> 16) & 0xFF;
			$g = ($rgb >> 8) & 0xFF;
			$b = $rgb & 0xFF;
			$d = abs($r - $bg[0]) + abs($g - $bg[1]) + abs($b - $bg[2]);
			if ($d <= $tol) {
				$isBg[$idx] = true;
				$bgCount++;
				$push($x + 1, $y);
				$push($x - 1, $y);
				$push($x, $y + 1);
				$push($x, $y - 1);
			}
		}

		// If we didn't classify enough background, skip (probably not a uniform bg).
		// Some portraits have the head close to the border; still require a minimum BG area.
		$minBg = (int) round(($w * $h) * 0.06);
		if ($bgCount < $minBg) {
			imagedestroy($im);
			imagedestroy($out);
			return '';
		}

		// Write output:
		// - background pixels => fully transparent
		// - edge pixels near background => slightly feathered alpha to avoid harsh boxes
		$tolFeather = 96; // allow a soft transition band
		for ($y = 0; $y < $h; $y++) {
			for ($x = 0; $x < $w; $x++) {
				$idx = $y * $w + $x;
				if ($isBg[$idx]) {
					continue;
				}
				$rgb = imagecolorat($im, $x, $y);
				$r = ($rgb >> 16) & 0xFF;
				$g = ($rgb >> 8) & 0xFF;
				$b = $rgb & 0xFF;
				$alpha = 0;
				// If pixel is very close to background AND sits next to background region, fade it a bit.
				$nearBg = abs($r - $bg[0]) + abs($g - $bg[1]) + abs($b - $bg[2]);
				if ($nearBg > $tol && $nearBg <= $tolFeather) {
					$adjBg = false;
					if ($x > 0 && $isBg[$idx - 1]) $adjBg = true;
					elseif ($x + 1 < $w && $isBg[$idx + 1]) $adjBg = true;
					elseif ($y > 0 && $isBg[$idx - $w]) $adjBg = true;
					elseif ($y + 1 < $h && $isBg[$idx + $w]) $adjBg = true;
					if ($adjBg) {
						$t = ($nearBg - $tol) / max(1.0, (float) ($tolFeather - $tol));
						$alpha = (int) max(0, min(127, round($t * 70))); // cap feather strength
					}
				}
				$col = imagecolorallocatealpha($out, $r, $g, $b, $alpha);
				imagesetpixel($out, $x, $y, $col);
			}
		}

		$base = pathinfo($filename, PATHINFO_FILENAME);
		$newFn = $base . '.png';
		$newPath = rtrim($dir, '/\\') . '/' . $newFn;
		$ok = false;
		if (function_exists('imagepng')) {
			$ok = @imagepng($out, $newPath, 6);
		}
		imagedestroy($im);
		imagedestroy($out);
		if (!$ok) return '';

		// Keep original file to avoid breaking anything, but prefer new png.
		return $newFn;
	}

	/**
	 * Extracts 1-2 dominant non-white colors from club logo image.
	 * @return array{primary:?string,secondary:?string}
	 */
	private static function extractDominantColorsFromImage($absolutePath) {
		$path = (string) $absolutePath;
		if (!is_file($path) || !is_readable($path)) {
			return array('primary' => null, 'secondary' => null);
		}
		if (!function_exists('imagecreatefrompng') || !function_exists('imagecreatetruecolor')) {
			return array('primary' => null, 'secondary' => null);
		}
		$ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
		$im = null;
		if ($ext === 'png' && function_exists('imagecreatefrompng')) {
			$im = @imagecreatefrompng($path);
		} elseif (($ext === 'jpg' || $ext === 'jpeg') && function_exists('imagecreatefromjpeg')) {
			$im = @imagecreatefromjpeg($path);
		} elseif ($ext === 'gif' && function_exists('imagecreatefromgif')) {
			$im = @imagecreatefromgif($path);
		}
		if (!$im) {
			return array('primary' => null, 'secondary' => null);
		}
		$w = imagesx($im);
		$h = imagesy($im);
		if ($w < 2 || $h < 2) {
			imagedestroy($im);
			return array('primary' => null, 'secondary' => null);
		}

		$maxSide = 120;
		$scale = min(1.0, $maxSide / max($w, $h));
		$sw = max(1, (int) round($w * $scale));
		$sh = max(1, (int) round($h * $scale));
		$sample = imagecreatetruecolor($sw, $sh);
		imagealphablending($sample, false);
		imagesavealpha($sample, true);
		imagecopyresampled($sample, $im, 0, 0, 0, 0, $sw, $sh, $w, $h);
		imagedestroy($im);

		$bins = array();
		for ($y = 0; $y < $sh; $y++) {
			for ($x = 0; $x < $sw; $x++) {
				$rgba = imagecolorat($sample, $x, $y);
				$a = ($rgba & 0x7F000000) >> 24;
				if ($a >= 100) {
					continue; // mostly transparent
				}
				$r = ($rgba >> 16) & 0xFF;
				$g = ($rgba >> 8) & 0xFF;
				$b = $rgba & 0xFF;
				// skip very light gray/white background-ish pixels
				if ($r > 240 && $g > 240 && $b > 240) {
					continue;
				}
				if (abs($r - $g) < 7 && abs($g - $b) < 7 && $r > 220) {
					continue;
				}
				$br = (int) floor($r / 16);
				$bg = (int) floor($g / 16);
				$bb = (int) floor($b / 16);
				$key = $br . '-' . $bg . '-' . $bb;
				if (!isset($bins[$key])) {
					$bins[$key] = array('count' => 0, 'r' => 0, 'g' => 0, 'b' => 0);
				}
				$bins[$key]['count']++;
				$bins[$key]['r'] += $r;
				$bins[$key]['g'] += $g;
				$bins[$key]['b'] += $b;
			}
		}
		imagedestroy($sample);
		if (!count($bins)) {
			return array('primary' => null, 'secondary' => null);
		}

		uasort($bins, function($a, $b) {
			if ($a['count'] === $b['count']) return 0;
			return ($a['count'] > $b['count']) ? -1 : 1;
		});
		$colors = array();
		foreach ($bins as $bin) {
			if ($bin['count'] < 3) {
				continue;
			}
			$r = (int) round($bin['r'] / max(1, $bin['count']));
			$g = (int) round($bin['g'] / max(1, $bin['count']));
			$b = (int) round($bin['b'] / max(1, $bin['count']));
			$hex = sprintf('#%02x%02x%02x', max(0, min(255, $r)), max(0, min(255, $g)), max(0, min(255, $b)));
			$colors[] = $hex;
			if (count($colors) >= 6) {
				break;
			}
		}
		if (!count($colors)) {
			return array('primary' => null, 'secondary' => null);
		}
		$primary = $colors[0];
		$secondary = null;
		for ($i = 1; $i < count($colors); $i++) {
			$c = $colors[$i];
			$dr = abs(hexdec(substr($primary, 1, 2)) - hexdec(substr($c, 1, 2)));
			$dg = abs(hexdec(substr($primary, 3, 2)) - hexdec(substr($c, 3, 2)));
			$db = abs(hexdec(substr($primary, 5, 2)) - hexdec(substr($c, 5, 2)));
			if (($dr + $dg + $db) >= 90) {
				$secondary = $c;
				break;
			}
		}
		return array('primary' => $primary, 'secondary' => $secondary);
	}
}
