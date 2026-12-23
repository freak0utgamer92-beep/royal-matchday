<?php
/**
 * Read-only webspace integrity and compatibility checks.
 */
class FileCompatibilityDiagnosticsService {

	public static function runReport() {
		$sections = array(
			self::checkCoreFiles(),
			self::checkModules(),
			self::checkRuntimeFiles(),
			self::checkEnvironment(),
		);
		$summary = array('error' => 0, 'warn' => 0, 'ok' => 0, 'info' => 0);
		foreach ($sections as $section) {
			foreach ($section['items'] as $item) {
				$level = isset($item['level']) ? (string) $item['level'] : 'info';
				if (!isset($summary[$level])) {
					$summary[$level] = 0;
				}
				$summary[$level]++;
			}
		}
		return array('sections' => $sections, 'summary' => $summary);
	}

	private static function checkCoreFiles() {
		$definitions = array(
			array('frontbase.inc.php', 'Frontend-Bootstrap', 'Ohne diese Datei startet die öffentliche Website nicht.', 'Die Datei aus derselben FTG-Version erneut hochladen.'),
			array('admin/adminglobal.inc.php', 'Admin-Bootstrap', 'Das AdminCenter kann weder Anmeldung noch Konfiguration laden.', 'Die Datei aus derselben FTG-Version in den Ordner admin hochladen.'),
			array('admin/config/global.inc.php', 'Zentrale Laufzeitkonfiguration', 'Autoloading, Datenbankverbindung und Cache-Pfade fallen aus.', 'Die Originaldatei dieser Programmversion wiederherstellen; nicht durch eine Datei aus einer älteren Version ersetzen.'),
			array('classes/WebSoccer.class.php', 'WebSoccer-Kernklasse', 'Frontend und AdminCenter können die Anwendung nicht initialisieren.', 'Die Kernklasse aus dem vollständigen Programmpaket hochladen.'),
			array('classes/ConfigFileWriter.class.php', 'Speichern von Systemeinstellungen', 'Änderungen im AdminCenter können nicht gespeichert werden.', 'Die Klasse aus derselben Programmversion hochladen und Schreibrechte für generated prüfen.'),
			array('classes/ModuleConfigHelper.class.php', 'Modul-Konfiguration', 'Module, Seiten, Aktionen und Einstellungen werden nicht vollständig registriert.', 'Die Datei aus derselben FTG-Version wiederherstellen und anschließend den Cache leeren.'),
			array('admin/pages/all_settings.php', 'Systemeinstellungen', 'Die neue Einstellungsverwaltung ist nicht erreichbar.', 'Die Datei admin/pages/all_settings.php aus dem aktuellen Paket hochladen.'),
			array('admin/pages/system-diagnostics.php', 'System-Diagnose', 'Technische Laufzeitfehler können im AdminCenter nicht zentral geprüft werden.', 'Die Diagnoseseite aus dem aktuellen Paket hochladen.'),
			array('webservices/executeJob.php', 'Externe Job-Ausführung', 'Externe Cronjob-URLs und Simulationen funktionieren nicht.', 'Die Webservice-Datei hochladen und danach die Job-Tokens neu prüfen.'),
			array('modules/module.dtd', 'Modul-Schema', 'Die Struktur von module.xml-Dateien kann nicht zuverlässig geprüft werden.', 'modules/module.dtd aus dem vollständigen Paket wiederherstellen.'),
		);

		$items = array();
		foreach ($definitions as $definition) {
			$exists = self::fileExists($definition[0]);
			$items[] = self::item(
				$exists ? 'ok' : 'error',
				$definition[1],
				$exists ? 'Datei vorhanden und lesbar.' : 'Die erforderliche Datei fehlt oder ist für PHP nicht lesbar.',
				$exists ? 'Keine direkte Einschränkung erkannt.' : $definition[2],
				$exists ? 'Keine Aktion erforderlich.' : $definition[3],
				$definition[0]
			);
		}
		return self::section('core', 'Kern- und Startdateien', $items);
	}

	private static function checkModules() {
		$base = self::baseFolder();
		$moduleFiles = glob($base . '/modules/*/module.xml');
		if (!is_array($moduleFiles) || !count($moduleFiles)) {
			return self::section('modules', 'Module und Abhängigkeiten', array(
				self::item(
					'error',
					'Keine Module gefunden',
					'Im Verzeichnis modules wurden keine module.xml-Dateien gefunden.',
					'Frontend, Adminseiten, Jobs und Aktionen fehlen vollständig.',
					'Den vollständigen modules-Ordner derselben FTG-Version hochladen.',
					'modules/'
				),
			));
		}

		$items = array();
		$versions = array();
		$ids = array('adminpage' => array(), 'setting' => array(), 'page' => array(), 'action' => array(), 'block' => array());
		$parsedModules = array();

		foreach ($moduleFiles as $moduleFile) {
			$moduleName = basename(dirname($moduleFile));
			$xml = self::loadXml($moduleFile, $xmlError);
			if (!$xml) {
				$items[] = self::item(
					'error',
					'Modul „' . $moduleName . '“ ist unlesbar',
					'module.xml konnte nicht verarbeitet werden: ' . $xmlError,
					'Das gesamte Modul wird möglicherweise nicht geladen.',
					'module.xml auf vollständigen Upload, UTF-8 und korrekt geschlossene XML-Tags prüfen.',
					self::relativePath($moduleFile)
				);
				continue;
			}
			$versions[$moduleName] = (string) $xml['version'];
			$parsedModules[$moduleName] = $xml;

			$missingPages = array();
			foreach ($xml->xpath('//adminpage') as $node) {
				$id = trim((string) $node['id']);
				self::rememberId($ids['adminpage'], $id, $moduleName);
				$filename = trim((string) $node['filename']);
				$entity = trim((string) $node['entity']);
				if ($filename !== '' && $entity === '' && !self::fileExists('admin/pages/' . $filename . '.php')) {
					$missingPages[] = 'admin/pages/' . $filename . '.php';
				}
			}
			foreach (array('setting', 'page', 'action', 'block') as $type) {
				foreach ($xml->xpath('//' . $type) as $node) {
					self::rememberId($ids[$type], trim((string) $node['id']), $moduleName);
				}
			}

			$missingClasses = array();
			foreach (array(
				array('//page[@model]', 'model'),
				array('//block[@model]', 'model'),
				array('//action[@controller]', 'controller'),
				array('//eventlistener[@class]', 'class'),
			) as $classDefinition) {
				foreach ($xml->xpath($classDefinition[0]) as $node) {
					$className = trim((string) $node[$classDefinition[1]]);
					if ($className !== '' && !self::classFileExists($className)) {
						$missingClasses[] = $className;
					}
				}
			}
			$missingClasses = array_values(array_unique($missingClasses));

			$moduleProblems = array();
			if (count($missingPages)) {
				$moduleProblems[] = 'Fehlende Adminseiten: ' . implode(', ', $missingPages);
			}
			if (count($missingClasses)) {
				$moduleProblems[] = 'Fehlende Klassen: ' . implode(', ', $missingClasses);
			}
			$items[] = self::item(
				count($moduleProblems) ? 'error' : 'ok',
				'Modul „' . $moduleName . '“',
				count($moduleProblems) ? implode("\n", $moduleProblems) : 'Moduldefinition und referenzierte PHP-Komponenten sind vorhanden.',
				count($moduleProblems) ? 'Einzelne Seiten oder Aktionen dieses Moduls können mit „Seite nicht gefunden“ oder einem Klassenfehler abbrechen.' : 'Keine direkte Einschränkung erkannt.',
				count($moduleProblems) ? 'Die genannten Dateien aus exakt derselben Modulversion hochladen und danach den Admin-Cache leeren.' : 'Keine Aktion erforderlich.',
				'modules/' . $moduleName . '/module.xml'
			);

			foreach (array('adminmessages_de.xml', 'adminmessages_en.xml', 'messages_de.xml', 'messages_en.xml', 'entitymessages_de.xml', 'entitymessages_en.xml') as $messageFile) {
				$path = dirname($moduleFile) . '/' . $messageFile;
				if (!is_file($path)) {
					continue;
				}
				if (!self::loadXml($path, $messageError)) {
					$items[] = self::item(
						'error',
						'Sprachdatei im Modul „' . $moduleName . '“',
						$messageFile . ' enthält ungültiges XML: ' . $messageError,
						'Beschriftungen können als ???schlüssel??? erscheinen; der Modul-Cache kann nicht sauber aufgebaut werden.',
						'XML-Syntax korrigieren oder die Sprachdatei aus derselben Modulversion neu hochladen, anschließend Cache leeren.',
						self::relativePath($path)
					);
				}
			}
		}

		foreach ($parsedModules as $moduleName => $xml) {
			foreach ($xml->xpath('//dependency') as $dependency) {
				$requiredModule = trim((string) $dependency['module']);
				$requiredVersion = trim((string) $dependency['version']);
				if (!isset($versions[$requiredModule])) {
					$items[] = self::item(
						'error',
						'Fehlende Modulabhängigkeit',
						$moduleName . ' benötigt das Modul ' . $requiredModule . ($requiredVersion !== '' ? ' ab Version ' . $requiredVersion : '') . '.',
						$moduleName . ' kann unvollständig laden oder bei Benutzung abbrechen.',
						'Das fehlende Modul in der geforderten Version hochladen und danach den Cache leeren.',
						'modules/' . $moduleName . '/module.xml'
					);
				} elseif ($requiredVersion !== '' && version_compare($versions[$requiredModule], $requiredVersion, '<')) {
					$items[] = self::item(
						'error',
						'Nicht kompatible Modulversion',
						$moduleName . ' benötigt ' . $requiredModule . ' ' . $requiredVersion . ', vorhanden ist ' . $versions[$requiredModule] . '.',
						'Funktionen können fehlen oder mit unbekannten Klassen beziehungsweise Methoden abbrechen.',
						'Das abhängige Modul auf mindestens Version ' . $requiredVersion . ' aktualisieren.',
						'modules/' . $requiredModule . '/module.xml'
					);
				}
			}
		}

		foreach ($ids as $type => $typeIds) {
			foreach ($typeIds as $id => $modules) {
				$uniqueModules = array_values(array_unique($modules));
				if ($id !== '' && count($uniqueModules) > 1) {
					$items[] = self::item(
						'warn',
						'Doppelte ' . $type . '-ID „' . $id . '“',
						'Die ID wird von mehreren Modulen registriert: ' . implode(', ', $uniqueModules) . '.',
						'Je nach Cache-Reihenfolge überschreibt eine Definition die andere.',
						'Eine der IDs im betroffenen Modul eindeutig umbenennen und alle zugehörigen Verweise mitändern.',
						'modules/'
					);
				}
			}
		}

		return self::section('modules', 'Module und Abhängigkeiten', $items);
	}

	private static function checkRuntimeFiles() {
		$definitions = array(
			array('generated/config.inc.php', true, 'Datenbank- und Systemeinstellungen können nicht geladen werden.', 'Installation abschließen oder eine gültige config.inc.php wiederherstellen.'),
			array('cache/settingsconfig.inc.php', false, 'Die Einstellungsseite kennt möglicherweise nicht alle Moduloptionen.', 'Im AdminCenter „Cache leeren“ ausführen; die Datei wird neu erzeugt.'),
			array('cache/wsconfigadmin.inc.php', false, 'Adminseiten oder Navigation können veraltet beziehungsweise unvollständig sein.', 'Im AdminCenter „Cache leeren“ ausführen.'),
			array('cache/adminmessages_de.inc.php', false, 'Deutsche Adminbeschriftungen können fehlen.', 'Admin-Cache leeren, damit die Sprachdatei neu aufgebaut wird.'),
			array('admin/config/jobs.xml', true, 'Cronjobs und deren Status können nicht geladen werden.', 'jobs.xml aus dem aktuellen Paket wiederherstellen und Schreibrechte prüfen.'),
		);
		$items = array();
		foreach ($definitions as $definition) {
			$exists = self::fileExists($definition[0]);
			$level = $exists ? 'ok' : ($definition[1] ? 'error' : 'warn');
			$items[] = self::item(
				$level,
				basename($definition[0]),
				$exists ? 'Datei vorhanden und lesbar.' : 'Laufzeitdatei fehlt oder ist nicht lesbar.',
				$exists ? 'Keine direkte Einschränkung erkannt.' : $definition[2],
				$exists ? 'Keine Aktion erforderlich.' : $definition[3],
				$definition[0]
			);
		}

		foreach (array('generated', 'cache', 'admin/config', 'runtime', 'uploads') as $directory) {
			$absolute = self::baseFolder() . '/' . $directory;
			$exists = is_dir($absolute);
			$writable = $exists && is_writable($absolute);
			$items[] = self::item(
				!$exists ? 'error' : ($writable ? 'ok' : 'warn'),
				'Schreibrechte: ' . $directory,
				!$exists ? 'Verzeichnis fehlt.' : ($writable ? 'Verzeichnis ist für PHP beschreibbar.' : 'Verzeichnis ist vorhanden, aber für PHP nicht beschreibbar.'),
				!$exists ? 'Uploads, Cache oder Laufzeitdaten des betroffenen Bereichs fallen aus.' : ($writable ? 'Keine direkte Einschränkung erkannt.' : 'Speichern, Cache-Aufbau, Logs oder Uploads können fehlschlagen.'),
				!$exists ? 'Verzeichnis anlegen und dem PHP-/Webserver-Benutzer Schreibrechte geben.' : ($writable ? 'Keine Aktion erforderlich.' : 'Besitzer und Schreibrechte beim Hoster korrigieren; nicht pauschal 777 verwenden.'),
				$directory . '/'
			);
		}
		return self::section('runtime', 'Konfiguration, Cache und Schreibrechte', $items);
	}

	private static function checkEnvironment() {
		$items = array();
		$minimumPhp = '7.4.0';
		$recommendedPhp = '8.1.0';
		$level = version_compare(PHP_VERSION, $minimumPhp, '<') ? 'error' : (version_compare(PHP_VERSION, $recommendedPhp, '<') ? 'warn' : 'ok');
		$items[] = self::item(
			$level,
			'PHP-Version ' . PHP_VERSION,
			$level === 'ok' ? 'Die PHP-Version erfüllt die aktuelle Empfehlung.' : 'Die laufende PHP-Version liegt unter der empfohlenen Version ' . $recommendedPhp . '.',
			$level === 'error' ? 'Neuere Sprachkonstrukte und Bibliotheken können Parse- oder Laufzeitfehler auslösen.' : ($level === 'warn' ? 'Einzelne neue Funktionen können eingeschränkt sein.' : 'Keine direkte Einschränkung erkannt.'),
			$level === 'ok' ? 'Keine Aktion erforderlich.' : 'Beim Hoster PHP ' . $recommendedPhp . ' oder neuer aktivieren und anschließend die Diagnose erneut ausführen.',
			'Serverumgebung'
		);

		$extensions = array(
			'mysqli' => array(true, 'Datenbankzugriff funktioniert nicht.', 'Die PHP-Erweiterung mysqli beim Hoster aktivieren.'),
			'SimpleXML' => array(true, 'Module, Jobs und Sprachdateien können nicht gelesen werden.', 'Die PHP-Erweiterung SimpleXML aktivieren.'),
			'json' => array(true, 'Konfigurationen und AJAX-Antworten können nicht verarbeitet werden.', 'Die PHP-Erweiterung JSON aktivieren.'),
			'mbstring' => array(false, 'Umlaute und mehrsprachige Texte können falsch gekürzt oder verarbeitet werden.', 'Die PHP-Erweiterung mbstring aktivieren.'),
			'curl' => array(false, 'Externe Importe und Schnittstellen können ausfallen.', 'Die PHP-Erweiterung cURL aktivieren.'),
			'openssl' => array(true, 'Sichere Tokens und HTTPS-bezogene Funktionen sind eingeschränkt.', 'Die PHP-Erweiterung OpenSSL aktivieren.'),
			'fileinfo' => array(false, 'Upload-Dateitypen können nicht zuverlässig geprüft werden.', 'Die PHP-Erweiterung fileinfo aktivieren.'),
		);
		foreach ($extensions as $extension => $definition) {
			$loaded = extension_loaded($extension);
			$items[] = self::item(
				$loaded ? 'ok' : ($definition[0] ? 'error' : 'warn'),
				'PHP-Erweiterung ' . $extension,
				$loaded ? 'Erweiterung geladen.' : 'Erweiterung nicht geladen.',
				$loaded ? 'Keine direkte Einschränkung erkannt.' : $definition[1],
				$loaded ? 'Keine Aktion erforderlich.' : $definition[2],
				'PHP-Konfiguration'
			);
		}
		return self::section('environment', 'PHP- und Serverkompatibilität', $items);
	}

	private static function classFileExists($className) {
		$className = preg_replace('/[^A-Za-z0-9_\\\\]/', '', (string) $className);
		if ($className === '') {
			return false;
		}
		$baseName = basename(str_replace('\\', '/', $className));
		$folders = array('', 'actions', 'converters', 'domain', 'events', 'jobs', 'loginmethods', 'models', 'plugins', 'services', 'skins', 'validators');
		foreach ($folders as $folder) {
			$relative = 'classes/' . ($folder !== '' ? $folder . '/' : '') . $baseName . '.class.php';
			if (self::fileExists($relative)) {
				return true;
			}
		}
		return false;
	}

	private static function rememberId(&$ids, $id, $moduleName) {
		if ($id === '') {
			return;
		}
		if (!isset($ids[$id])) {
			$ids[$id] = array();
		}
		$ids[$id][] = $moduleName;
	}

	private static function loadXml($path, &$error) {
		$error = '';
		$previous = libxml_use_internal_errors(true);
		libxml_clear_errors();
		$xml = simplexml_load_file($path);
		if ($xml === false) {
			$messages = array();
			foreach (libxml_get_errors() as $xmlError) {
				$messages[] = trim($xmlError->message) . ' (Zeile ' . (int) $xmlError->line . ')';
			}
			$error = implode('; ', array_slice($messages, 0, 4));
		}
		libxml_clear_errors();
		libxml_use_internal_errors($previous);
		return $xml;
	}

	private static function fileExists($relativePath) {
		return is_file(self::baseFolder() . '/' . ltrim(str_replace('\\', '/', (string) $relativePath), '/'))
			&& is_readable(self::baseFolder() . '/' . ltrim(str_replace('\\', '/', (string) $relativePath), '/'));
	}

	private static function baseFolder() {
		return defined('BASE_FOLDER') ? rtrim(BASE_FOLDER, '/\\') : dirname(__FILE__) . '/../..';
	}

	private static function relativePath($absolutePath) {
		$base = str_replace('\\', '/', self::baseFolder());
		$path = str_replace('\\', '/', (string) $absolutePath);
		return ltrim(str_replace($base, '', $path), '/');
	}

	private static function item($level, $title, $problem, $impact, $solution, $path) {
		return array(
			'level' => (string) $level,
			'title' => (string) $title,
			'problem' => (string) $problem,
			'impact' => (string) $impact,
			'solution' => (string) $solution,
			'path' => (string) $path,
		);
	}

	private static function section($id, $title, array $items) {
		return array('id' => (string) $id, 'title' => (string) $title, 'items' => $items);
	}
}
