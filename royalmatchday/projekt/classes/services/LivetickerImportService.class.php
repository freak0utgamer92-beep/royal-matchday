<?php

/**
 * Liveticker-Texte aus .rtf / .txt importieren (spiel_text und/oder PHP-Overrides).
 * Wird vom CLI-Tool tools/liveticker_import.php und der Admin-Seite liveticker-import genutzt.
 */
class LivetickerImportService {

	/**
	 * @param array $options Keys: aktion_forced (string, optional), format (auto|rtf|txt), competition_type,
	 *   competition_phase, replace_names_raw, unique_global (bool), mysqli (mysqli|null),
	 *   dry_run (bool), out_php (string), base_folder (string)
	 * @return array{stats: array, php_rows: array, errors: string[]}
	 */
	public static function importFromFiles(array $absolutePaths, array $options) {
		$formatOpt = isset($options['format']) ? strtolower((string) $options['format']) : 'auto';
		$aktionForced = isset($options['aktion_forced']) ? trim((string) $options['aktion_forced']) : '';
		$compType = isset($options['competition_type']) ? (string) $options['competition_type'] : 'all';
		$compPhase = isset($options['competition_phase']) ? (string) $options['competition_phase'] : 'all';
		$uniqueGlobal = !empty($options['unique_global']);
		$mysqli = isset($options['mysqli']) ? $options['mysqli'] : null;
		$dry = !empty($options['dry_run']);
		$outPhp = isset($options['out_php']) ? (string) $options['out_php'] : '';
		$baseFolder = isset($options['base_folder']) ? (string) $options['base_folder'] : '';
		$originalBasenames = isset($options['original_basenames']) && is_array($options['original_basenames'])
			? array_values($options['original_basenames'])
			: array();

		$replaceNamesRaw = isset($options['replace_names_raw']) ? (string) $options['replace_names_raw'] : '';
		$nameReplacements = self::parseReplaceNames($replaceNamesRaw);

		$seenRun = array();
		$seenGlobalNachricht = array();
		$stats = array(
			'read' => 0,
			'inserted' => 0,
			'skipped_dup' => 0,
			'skipped_db' => 0,
			'skipped_empty' => 0,
			'skipped_editorial' => 0,
			'skipped_role' => 0,
		);
		$phpRows = array();
		$errors = array();

		foreach ($absolutePaths as $fileIndex => $path) {
			$raw = @file_get_contents($path);
			if ($raw === false) {
				$errors[] = 'unreadable: ' . $path;
				continue;
			}
			$basename = isset($originalBasenames[$fileIndex]) && trim((string) $originalBasenames[$fileIndex]) !== ''
				? basename((string) $originalBasenames[$fileIndex])
				: basename($path);
			$format = $formatOpt;
			if ($format === 'auto') {
				$format = (stripos($basename, '.rtf') !== false) ? 'rtf' : 'txt';
			}
			// Viele Exporte heißen .txt, sind aber RTF ({\rtf…}) — sonst bleiben \par, \'fc, \{sp1\} stehen.
			if (($formatOpt === 'auto' || $formatOpt === 'txt') && self::looksLikeRtfRaw($raw)) {
				$format = 'rtf';
			}

			$aktion = $aktionForced !== '' ? $aktionForced : self::filenameToAktion($basename);
			if ($aktion === '') {
				$errors[] = 'Keine gültige Aktion für Datei „' . $basename . '“ — bitte --aktion=… angeben (Dateiname wirkt wie Upload-Temp, z. B. php…).';
				continue;
			}
			if (strlen($aktion) > 191) {
				$aktion = substr($aktion, 0, 191);
				$errors[] = 'aktion truncated: ' . $basename;
			}

			$lines = ($format === 'rtf') ? self::splitMessagesFromRtf($raw) : self::splitMessagesFromTxt($raw);
			foreach ($lines as $line) {
				$stats['read']++;
				$line = trim(preg_replace('/\s+/u', ' ', $line));
				if (self::lineStillHasRtfArtifacts($line)) {
					$line = trim(preg_replace('/\s+/u', ' ', self::rtfToPlain($line)));
				}
				// Kurze RTF-Splitter ignorieren (nach Bereinigung oft &lt; 8 Zeichen)
				$lineLen = function_exists('mb_strlen') ? mb_strlen($line, 'UTF-8') : strlen($line);
				if ($line === '' || $lineLen < 4) {
					$stats['skipped_empty']++;
					continue;
				}
				$line = preg_replace('/^\d+\.\s*\*+\s*/u', '', $line);
				$line = trim($line, "* \t\n\r");
				$line = self::sanitizeImportedMessage($line);
				if (self::isEditorialImportLine($line)) {
					$stats['skipped_editorial']++;
					continue;
				}

				if (count($nameReplacements)) {
					$line = self::applyNameReplacements($line, $nameReplacements);
				}
				if (!self::hasLogicalRolePlaceholders($aktion, $line)) {
					$stats['skipped_role']++;
					continue;
				}

				$key = hash('sha256', $compType . "\0" . $compPhase . "\0" . $aktion . "\0" . self::dedupMessageKey($line));
				if (isset($seenRun[$key])) {
					$stats['skipped_dup']++;
					continue;
				}
				$seenRun[$key] = true;

				if ($uniqueGlobal) {
					$gk = hash('sha256', self::dedupMessageKey($line));
					if (isset($seenGlobalNachricht[$gk])) {
						$stats['skipped_dup']++;
						continue;
					}
					$seenGlobalNachricht[$gk] = true;
				}

				if ($mysqli instanceof mysqli) {
					$st = $mysqli->prepare('SELECT id FROM spiel_text WHERE aktion = ? AND nachricht = ? LIMIT 1');
					if (!$st) {
						$errors[] = $mysqli->error;
						break 2;
					}
					$st->bind_param('ss', $aktion, $line);
					$st->execute();
					$st->store_result();
					if ($st->num_rows > 0) {
						$stats['skipped_db']++;
						$st->close();
						continue;
					}
					$st->close();
				}

				if ($outPhp !== '') {
					$phpRows[] = array('aktion' => $aktion, 'nachricht' => $line);
				}

				if ($dry) {
					$stats['inserted']++;
					continue;
				}

				if ($mysqli instanceof mysqli) {
					$st = $mysqli->prepare('INSERT INTO spiel_text SET aktion = ?, nachricht = ?, competition_type = ?, competition_phase = ?');
					if (!$st) {
						$errors[] = $mysqli->error;
						break 2;
					}
					$st->bind_param('ssss', $aktion, $line, $compType, $compPhase);
					$st->execute();
					if ($st->errno) {
						$errors[] = $st->error . ' | ' . $aktion;
					} else {
						$stats['inserted']++;
					}
					$st->close();
				}
			}
		}

		if ($outPhp !== '' && !$dry && $baseFolder !== '') {
			self::mergeWritePhpOverrides($outPhp, $phpRows, $baseFolder);
		}

		return array('stats' => $stats, 'php_rows' => $phpRows, 'errors' => $errors);
	}

	public static function parseReplaceNames($raw) {
		$out = array();
		if ($raw === '') {
			return $out;
		}
		foreach (explode(',', $raw) as $chunk) {
			$chunk = trim($chunk);
			if ($chunk === '') {
				continue;
			}
			$p = strpos($chunk, '=');
			if ($p === false) {
				continue;
			}
			$name = trim(substr($chunk, 0, $p));
			$ph = trim(substr($chunk, $p + 1));
			if ($name !== '' && $ph !== '') {
				$out[] = array('name' => $name, 'placeholder' => $ph);
			}
		}
		usort($out, function ($a, $b) {
			return strlen($b['name']) - strlen($a['name']);
		});
		return $out;
	}

	public static function applyNameReplacements($line, array $pairs) {
		foreach ($pairs as $p) {
			$line = str_ireplace($p['name'], $p['placeholder'], $line);
		}
		return $line;
	}

	public static function filenameToAktion($basename) {
		$base = preg_replace('/\.(rtf|txt)$/iu', '', $basename);
		$base = preg_replace('/\s*\d+\s*Texte.*$/iu', '', $base);
		$base = preg_replace('/\s*\d+\s*Tore.*$/iu', '', $base);
		$base = preg_replace('/\s+Tore\s*$/iu', '', $base);
		$base = trim($base);
		$alias = self::filenameAliasToAktion($base);
		if ($alias !== '') {
			return $alias;
		}
		$base = preg_replace('/\s+/u', '_', $base);
		$base = preg_replace('/_+/u', '_', $base);
		$base = trim($base, '_');
		if (self::isMislabeledImportAktionKey($base)) {
			return '';
		}
		return $base;
	}

	/**
	 * Eindeutige Zuordnung der redaktionell benannten Textdateien zu den
	 * Aktionsschlüsseln, die Simulator und MatchReportObserver wirklich auslösen.
	 */
	private static function filenameAliasToAktion($filename) {
		$key = self::normalizeFilenameAlias($filename);
		$aliases = array(
			'auswechslung' => 'Auswechslung',
			'ecke kein tor' => 'Ecke_kein_Tor',
			'elfmeter getroffen' => 'Elfmeter_erfolg',
			'elfmeter verschossen' => 'Elfmeter_verschossen',
			'freistoss daneben' => 'Freistoss_daneben',
			'freistoss daneben in die mauer' => 'Freistoss_daneben_Mauer',
			'freistoss daneben torwart haelt' => 'Freistoss_daneben_TW_haelt',
			'freistoss treffer' => 'Freistoss_treffer',
			'gelbe karte' => 'Karte_gelb',
			'gelb rot' => 'Karte_gelb_rot',
			'gelb rot nach meckern' => 'Karte_gelb_rot_Meckern',
			'gelb rot nach rudelbildung' => 'Karte_gelb_rot_Rudelbildung',
			'gelb nach ballwegschiessen' => 'Karte_gelb_Ballwegschieben',
			'gelb nach meckern' => 'Karte_gelb_Meckern',
			'gelb nach rudelbildung' => 'Karte_gelb_Rudelbildung',
			'gelb nach taktischem foul oder falscher abstand' => 'Karte_gelb_Taktikfoul',
			'rote karte' => 'Karte_rot',
			'rote karte nach var' => 'Karte_rot_VAR',
			'rote karte taetlichkeit' => 'Karte_rot_Taetlichkeit',
			'rote karte taetilichkeit' => 'Karte_rot_Taetlichkeit',
			'rot nach beleidigung' => 'Karte_rot_Beleidigung',
			'rot nach taetlichkeit extrem' => 'Rot_nach_Tätlichkeit_extrem',
			'pass daneben' => 'Pass_daneben',
			'pass daneben nach dribbling langer ball oder kombi' => 'Pass_daneben_Kombination',
			'pass daneben nach trick' => 'Pass_daneben_Trick',
			'verletzung' => 'Verletzung',
			'zweikampf gewonnen' => 'Zweikampf_gewonnen',
			'zweikampf verloren' => 'Zweikampf_verloren',
			'zwischenbericht manager taktikaenderung' => 'Taktikaenderung',
			'kein tor elfmeter nach vorteil abpfiff' => 'Elfmeter_kein_Tor_nach_Vorteil',
			'kein tor freistoss nach vorteil abpfiff' => 'Freistoss_kein_Tor_nach_Vorteil',
			'kein tor nach ballverlagerung' => 'Torschuss_daneben_nach_Ballverlagerung',
			'kein tor nach elfmeter nach var' => 'Elfmeter_VAR_kein_Tor',
			'kein tor nach elfmeter var handspiel' => 'Elfmeter_kein_Tor_VAR_Hand',
			'kein tor nach spielsituation kombinationsfussball' => 'Torschuss_daneben_Kombinationsfussball',
			'tor' => 'Tor',
			'tor abwehrfehler' => 'Tor_Fehlpass_Abwehr',
			'tor konter' => 'Tor_Konter',
			'tor torwartfehler' => 'Tor_TW_Fehler',
			'tor aus der eigenen haelfte' => 'Tor_eigene_Haelfte',
			'tor aus distanz haltbar' => 'Tor_Distanz_haltbar',
			'tor aus distanz unhaltbar' => 'Tor_Distanz_unhaltbar',
			'tor elfmeter nach var' => 'Elfmeter_erfolg_VAR',
			'tor elfmeter nach vorteil abpfiff' => 'Elfmeter_erfolg_nach_Vorteil',
			'tor freistoss nach vorteil abpfiff' => 'Tor_FK_nach_Vorteil',
			'tor mit no look vollspann etc nach vorlage' => 'Tor_mit_vorlage_Spezialabschluss',
			'tor mit vorlage lupfer' => 'Tor_mit_vorlage_Lupfer',
			'tor mit vorlage nach ballverlagerung' => 'Tor_mit_vorlage_Ballverlagerung',
			'tor mit vorlage nach spielsituation' => 'Tor_mit_vorlage_Spielsituation',
			'tor mit vorlage nach trick' => 'Tor_mit_vorlage_Trick',
			'tor nach abpraller' => 'Tor_Abpraller',
			'tor nach einwurf' => 'Tor_Einwurf',
			'tor nach elfmeter spezieller anlauf' => 'Elfmeter_erfolg_spezielles_Anlauf',
			'tor nach elfmeter var handspiel' => 'Elfmeter_erfolg_VAR_Hand',
			'tor nach freistoss idee' => 'Tor_Freistoss_Idee',
			'tor nach lupfer' => 'Tor_Lupfer',
			'tor nach spielsituation' => 'Tor_Spielsituation',
			'tor nach stellungsfehler tw' => 'Tor_TW_Stellungsfehler',
			'tor nach torlinientechnik' => 'Tor_Torlinientechnik',
			'tor nach trick' => 'Tor_Trick',
			'tor nach var' => 'Tor_VAR',
			'tor nach vorteil' => 'Tor_nach_Vorteil',
			'tor nach vorlage' => 'Tor_mit_vorlage',
			'tor nach vorlage ecke' => 'Tor_mit_vorlage_Ecke',
			'tor nach vorlage fallrueckzieher' => 'Tor_mit_vorlage_Fallrueckzieher',
			'tor nach vorlage flanke' => 'Tor_mit_vorlage_Flanke',
			'tor nach vorlage hackentrick' => 'Tor_mit_vorlage_Hackentrick',
			'tor nach vorlage indirekter freistoss' => 'Tor_mit_vorlage_Indirekter_FK',
			'tor nach vorlage konter' => 'Tor_mit_vorlage_Konter',
			'tor nach vorlage koerperteil' => 'Tor_mit_vorlage_Koerperteil',
			'tor nach vorlage seitfallzieher' => 'Tor_mit_vorlage_Seitfallzieher',
			'tor nach vorlage var' => 'Tor_mit_vorlage_VAR',
			'tor nach vorlage volley' => 'Tor_mit_vorlage_Volley',
			'torschuss auf das tor' => 'Torschuss_auf_Tor',
			'torschuss auf das tor aber auf der linie geklaert' => 'Torschuss_auf_Tor_Linie_geklaert',
			'torschuss aufs tor aber geblockt oder aluminium' => 'Torschuss_kein_Tor_Block',
			'torschuss aufs tor torlinientechnik kein tor' => 'Torschuss_kein_Tor_Torlinientechnik',
			'torschuss daneben nach abpraller' => 'Torschuss_daneben_Abpraller',
			'torschuss daneben nach elfmeter spezieller anlauf' => 'Elfmeter_verschossen_Anlauf',
			'torschuss daneben nach no look anges' => 'Torschuss_daneben_Spezialabschluss',
			'torschuss daneben nach trick' => 'Torschuss_daneben_Trick',
			'torschuss neben das tor' => 'Torschuss_daneben',
			'torschuss neben das tor nach fehler tw oder aw' => 'Torschuss_daneben_nach_Fehler_TW_Abwehr',
		);
		return isset($aliases[$key]) ? $aliases[$key] : '';
	}

	private static function normalizeFilenameAlias($value) {
		$value = preg_replace_callback('/#U([0-9a-f]{4})/i', function($match) {
			return html_entity_decode('&#x' . $match[1] . ';', ENT_QUOTES, 'UTF-8');
		}, (string) $value);
		$value = strtr((string) $value, array(
			'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ä' => 'ae',
			'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', '#' => ' ',
		));
		$value = strtolower($value);
		$value = preg_replace('/[^a-z0-9]+/', ' ', $value);
		return trim(preg_replace('/\s+/', ' ', $value));
	}

	/**
	 * Upload-Temp (phpXXXX…) oder andere Zufalls-IDs — kein gültiger Liveticker-Aktionsschlüssel.
	 *
	 * @param string $aktion
	 * @return bool
	 */
	public static function isMislabeledImportAktionKey($aktion) {
		$a = trim((string) $aktion);
		if ($a === '') {
			return true;
		}
		if (preg_match('/^php[a-z0-9]{6,}$/i', $a)) {
			return true;
		}
		if (preg_match('/^[a-f0-9]{24,}$/i', $a)) {
			return true;
		}
		if (preg_match('/^[a-z0-9]{22,}$/i', $a) && strpos($a, '_') === false && !preg_match('/[A-Z]/', $a)) {
			return true;
		}
		return false;
	}

	public static function splitMessagesFromTxt($raw) {
		if (self::looksLikeRtfRaw($raw)) {
			return self::splitMessagesFromRtf($raw);
		}
		$raw = self::normalizeUtf8((string) $raw);
		$lines = preg_split('/\R/u', $raw);
		if (!is_array($lines)) {
			$lines = preg_split('/\r\n|\n|\r/', $raw);
		}
		if (!is_array($lines)) {
			$lines = array();
		}
		$out = array();
		$current = '';
		foreach ($lines as $ln) {
			$ln = trim($ln);
			if ($ln === '') {
				if ($current !== '') {
					$out[] = $current;
					$current = '';
				}
				continue;
			}
			if ($current === '') {
				$current = $ln;
				continue;
			}
			// Harte Zeilenumbrüche aus RTF-/Editor-Exporten nur dann
			// zusammenziehen, wenn der vorherige Teil noch keinen Satzabschluss
			// besitzt. Vollständige Meldungen bleiben einzelne Einträge.
			if (!preg_match('/[.!?]["”]?\s*$/u', $current)) {
				$current .= ' ' . $ln;
			} else {
				$out[] = $current;
				$current = $ln;
			}
		}
		if ($current !== '') {
			$out[] = $current;
		}
		return $out;
	}

	/**
	 * Datei beginnt mit RTF-Kopf (Word „Als Text speichern“ ist oft trotzdem RTF).
	 */
	public static function looksLikeRtfRaw($raw) {
		$head = substr((string) $raw, 0, 800);
		return (bool) preg_match('/\{\s*\\\\rtf[0-9]*/i', $head);
	}

	/**
	 * Noch sichtbare RTF-Reste (z. B. wenn nur ein Teilstring verarbeitet wurde).
	 */
	public static function lineStillHasRtfArtifacts($line) {
		$s = (string) $line;
		return (strpos($s, '\par') !== false || strpos($s, "\\'") !== false || strpos($s, '\\{') !== false
			|| strpos($s, '\\f') !== false || strpos($s, '\\endash') !== false || strpos($s, '\\lquote') !== false
			|| preg_match('/\\\\[a-z]{2,}/i', $s));
	}

	public static function splitMessagesFromRtf($raw) {
		$t = self::rtfToPlain($raw);
		$t = self::normalizeUtf8((string) $t);
		$parts = self::splitMessagesFromTxt($t);
		$out = array();
		foreach ($parts as $block) {
			$block = trim($block);
			if ($block === '') {
				continue;
			}
			if (preg_match_all('/\d+\.\s*.*?(?=(?:\d+\.\s)|$)/us', $block, $m)) {
				foreach ($m[0] as $item) {
					$item = trim($item);
					if (strlen($item) > 5) {
						$out[] = $item;
					}
				}
			} else {
				$out[] = $block;
			}
		}
		return $out;
	}

	private static function sanitizeImportedMessage($line) {
		$line = preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f]/u', ' ', (string) $line);
		$line = preg_replace('/#U([0-9a-f]{4})/iu', '&#x$1;', $line);
		$line = html_entity_decode($line, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$line = preg_replace('/\{sp\s*([1-4])\}/iu', '{sp$1}', $line);
		$line = str_ireplace(array('{sp}', '{/sp1}', '{club}'), array('{sp1}', '{sp1}', '{ma1}'), $line);
		$line = preg_replace('/^(?:Text|Meldung|Variante)\s*\d+\s*:\s*/iu', '', $line);
		$line = trim(preg_replace('/\s+/u', ' ', $line), " \t\n\r\0\x0B\"“”„");
		return $line;
	}

	private static function isEditorialImportLine($line) {
		$line = trim((string) $line);
		if ($line === '') {
			return true;
		}
		return (bool) (
			preg_match('/^(?:###|glückliches Tor$|Natürlich[!,:]|Hier sind\b|für einen Online-Fußballmanager)/iu', $line)
			|| preg_match('/(?:Calibri;|Riched20|\\\\fonttbl)/iu', $line)
			|| preg_match('/^(?:Tor|Torschuss).*?\b(?:beschreiben|Platzhalter\w*|wobei .*darstellt|bezieht sich konkret)\b/iu', $line)
			|| preg_match('/\b(?:Ich werde die Texte|wurden entsprechend eingesetzt|nach Belieben ersetzen)\b/iu', $line)
		);
	}

	private static function hasLogicalRolePlaceholders($aktion, $line) {
		$aktion = (string) $aktion;
		$required = array();
		if ($aktion === 'Zweikampf_gewonnen' || $aktion === 'Zweikampf_verloren') {
			$required = array('sp1', 'sp2');
		} elseif (strpos($aktion, 'Tor_mit_vorlage') === 0 || strpos($aktion, 'Tor nach Vorlage Freisto') === 0) {
			$required = array('sp1', 'sp2');
		} elseif ($aktion === 'Angriff_Ballgewinn_Eingeleitet') {
			$required = array('sp1', 'sp2');
		} elseif ($aktion === 'Angriff_Pass_Abgefangen') {
			$required = array('sp1', 'sp2', 'sp3');
		} elseif ($aktion === 'Angriff_Abschluss_Gehalten'
				|| $aktion === 'Angriff_Abschluss_Geblockt'
				|| $aktion === 'Angriff_Tor_Kombination') {
			$required = array('sp1', 'sp2', 'sp3', 'sp4');
		} elseif ($aktion === 'Angriff_Abschluss_Daneben') {
			$required = array('sp1', 'sp2', 'sp3');
		}
		foreach ($required as $role) {
			if (strpos($line, '{' . $role . '}') === false) {
				return false;
			}
		}
		return true;
	}

	private static function dedupMessageKey($line) {
		$key = trim(preg_replace('/\s+/u', ' ', (string) $line));
		return function_exists('mb_strtolower') ? mb_strtolower($key, 'UTF-8') : strtolower($key);
	}

	public static function rtfToPlain($rtf) {
		$s = (string) $rtf;
		// Unicode-Zeichen \uN? (optional, vor restlichen Steuerwörtern)
		if (strpos($s, '\\u') !== false) {
			$s = preg_replace_callback('/\\\\u(-?[0-9]+)\??/', function ($m) {
				$cp = (int) $m[1];
				if ($cp < 0) {
					$cp += 65536;
				}
				if (function_exists('mb_chr')) {
					return (string) mb_chr($cp, 'UTF-8');
				}
				return '';
			}, $s);
		}
		// \'HH = ein Byte (Windows-1252) — vor \{ und Steuerwörtern
		$s = preg_replace_callback("/\\\\'([0-9a-fA-F]{2})/", function ($m) {
			$byte = chr(hexdec($m[1]));
			if (function_exists('mb_convert_encoding')) {
				return (string) mb_convert_encoding($byte, 'UTF-8', 'Windows-1252');
			}
			return $byte;
		}, $s);
		// RTF: \{ \} → echte Platzhalter-Klammern
		$s = str_replace(array('\\{', '\\}'), array('{', '}'), $s);
		$s = str_replace(array('\\par', '\\line'), array("\n", "\n"), $s);
		$s = str_replace('\\tab', ' ', $s);
		// Steuerwörter: \f1, \endash, \ansicpg1252, … (alte Regex ließ Ziffern von \f1 stehen)
		for ($i = 0; $i < 6; $i++) {
			$prev = $s;
			$s = preg_replace('/\\\\([a-z]{1,32})(-?[0-9]+)?[ ]?/i', '', $s);
			if ($s === $prev) {
				break;
			}
		}
		// Einzelne Ziffern nach entferntem \f
		$s = preg_replace('/\\\\([0-9]+)/', '', $s);
		// Fallback-Zeichen (falls \' doppelt oder Reihenfolge)
		$enc = array(
			"\\'e4" => 'ä', "\\'f6" => 'ö', "\\'fc" => 'ü', "\\'df" => 'ß',
			"\\'c4" => 'Ä', "\\'d6" => 'Ö', "\\'dc" => 'Ü', "\\'e9" => 'é',
			"\\'e1" => 'á', "\\'ed" => 'í', "\\'f3" => 'ó', "\\'fa" => 'ú',
		);
		$s = str_replace(array_keys($enc), array_values($enc), $s);
		$s = str_replace('**', '', $s);
		$s = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		// Horizontale Leerzeichen zusammenfahren; Zeilenumbrüche (\par) behalten — sonst bricht splitMessagesFromRtf.
		$s = preg_replace('/[ \t\x0b\f]+/u', ' ', $s);
		$s = preg_replace('/\r\n?|\r/u', "\n", $s);
		$s = preg_replace('/\n{4,}/u', "\n\n\n", $s);
		return trim(self::normalizeUtf8($s));
	}

	private static function normalizeUtf8($s) {
		$s = (string) $s;
		if ($s === '') {
			return $s;
		}
		$isUtf8 = true;
		if (function_exists('mb_check_encoding')) {
			$isUtf8 = mb_check_encoding($s, 'UTF-8');
		} else {
			$isUtf8 = (preg_match('//u', $s) === 1);
		}
		if ($isUtf8) {
			return $s;
		}
		if (function_exists('mb_convert_encoding')) {
			$conv = @mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
			if (is_string($conv) && $conv !== '') {
				return $conv;
			}
		}
		if (function_exists('iconv')) {
			$conv = @iconv('Windows-1252', 'UTF-8//IGNORE', $s);
			if (is_string($conv) && $conv !== '') {
				return $conv;
			}
		}
		return $s;
	}

	public static function mergeWritePhpOverrides($target, array $newRows, $baseFolder) {
		if (!preg_match('/^[\/\\\\]|^[a-z]:/i', $target)) {
			$target = $baseFolder . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $target);
		}
		$existing = array();
		if (is_file($target)) {
			$data = include $target;
			if (is_array($data)) {
				$existing = $data;
			}
		}
		$seen = array();
		foreach ($existing as $row) {
			if (empty($row['aktion']) || !isset($row['nachricht'])) {
				continue;
			}
			$seen[hash('sha256', $row['aktion'] . "\0" . $row['nachricht'])] = true;
		}
		foreach ($newRows as $row) {
			$k = hash('sha256', $row['aktion'] . "\0" . $row['nachricht']);
			if (isset($seen[$k])) {
				continue;
			}
			$seen[$k] = true;
			$existing[] = $row;
		}
		$dir = dirname($target);
		if (!is_dir($dir)) {
			mkdir($dir, 0755, true);
		}
		$header = "<?php\n/**\n * Auto-merged by LivetickerImportService / tools/liveticker_import.php\n * Format: return array( array('aktion'=>'...','nachricht'=>'...'), ...);\n */\nreturn ";
		$export = var_export($existing, true);
		file_put_contents($target, $header . $export . ";\n");
	}
}

?>
