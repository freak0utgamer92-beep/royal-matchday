<?php

/**
 * Renders the curated Media Center text library without inventing missing
 * game facts. A template paragraph is used only when every placeholder in it
 * can be resolved from the current event context.
 */
class MediaTextLibraryService {
	private static $items = null;
	private static $sourceFile = '';
	private static $loadError = '';
	private static $database = null;

	public static function useDatabase(DbConnection $db): void {
		if (self::$database !== $db) { self::$database = $db; self::$items = null; }
	}

	public static function id(array $item): string {
		return (string)($item['id'] ?? substr(hash('sha256', implode('|', [$item['category']??'', $item['scenario']??'', $item['source']??'', $item['variant']??0, $item['template']??''])),0,32));
	}

	public static function all(): array { return self::loadItems(); }

	public static function validate(array $item): array {
		if (isset($item['text'],$item['event'],$item['kind'])) {
			$item['template']=(string)($item['template']??$item['text']); $item['scenario']=(string)$item['event'];
			$item['text']=$item['template'];
		}
		foreach (['category','scenario','template'] as $field) if (!is_string($item[$field]??null) || trim($item[$field])==='') throw new InvalidArgumentException('Pflichtfeld fehlt: '.$field);
		if (!in_array($item['category'],['transfer','rumor','column','analysis','match','social','player','official','magazine'],true)) throw new InvalidArgumentException('Unbekannte Textkategorie.');
		if (mb_strlen($item['scenario'])>80 || mb_strlen($item['template'])>15000 || preg_match('/<\?|<[^>]+>|\{\{|\}\}|\$\{/u',$item['template'])) throw new InvalidArgumentException('Ungültiger Text oder Template-Code.');
		$remaining = preg_replace('/\{[A-Za-z][A-Za-z0-9_]*\}/','',$item['template']);
		if (preg_match('/[{}]/',$remaining)) throw new InvalidArgumentException('Ungültiger Platzhalter.');
		$known=['AWARD','AWAY','CLUB','COMPETITION','COUNT','DATE','FROM_CLUB','GAMES','GOALS_AGAINST','GOALS_FOR','HOME','LOSER','MINUTE','OLD_CLUB','OPPONENT','PLAYER','POINTS','POS','POSITION','RANK','SCORE','TIME','WINNER','AGE','MV','FEE','APPS','GOALS','ASSISTS','RATING','MATCHES','LOAN_FEE','LOAN_DURATION'];
		foreach (self::tokens($item['template']) as $token) if (!in_array(strtoupper($token),$known,true)) throw new InvalidArgumentException('Unbekannte oder nicht freigegebene Variable: '.$token);
		if (preg_match('/Was jetzt zählt|Die Zahlen erklären einen Teil der Geschichte|Ingame-Lage|Als Torschützen wurden erfasst|\b(?:Stärke|Potenzial)\s+\d+/iu',$item['template'])) throw new InvalidArgumentException('Der Text enthält eine ausgeschlossene Formulierung.');
		$id=self::id($item);
		if (!preg_match('/^[a-zA-Z0-9_.-]{1,64}$/D',$id)) throw new InvalidArgumentException('Ungültige Baustein-ID.');
		$item['id']=$id; $item['language']='de-DE'; $item['version']=max(1,(int)($item['version']??1));
		$item['enabled']=!array_key_exists('enabled',$item)||!empty($item['enabled']);
		$item['weight']=max(1,min(100,(int)($item['weight']??1)));
		$item['style']=(string)($item['style']??'neutral');
		$item['required_variables']=array_values(self::tokens($item['template']));
		return $item;
	}

	public static function save(DbConnection $db, array $items): int {
		if (!count($items)||count($items)>3000) throw new InvalidArgumentException('Bitte 1 bis 3.000 Bausteine auswählen.');
		$items=array_map([self::class,'validate'],$items);
		$db->connection->begin_transaction();
		try {
			$stmt=$db->connection->prepare('INSERT INTO media_text_override (item_id,payload) VALUES (?,?) ON DUPLICATE KEY UPDATE payload=VALUES(payload)');
			foreach ($items as $item) {
				$id=$item['id']; $payload=json_encode($item,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
				$stmt->bind_param('ss',$id,$payload); if (!$stmt->execute()) throw new RuntimeException('Textbaustein konnte nicht gespeichert werden.');
			}
			$stmt->close(); $db->connection->commit();
		} catch (Throwable $e) { $db->connection->rollback(); throw $e; }
		self::$items=null;
		return count($items);
	}

	private static function libraryFiles() {
		$base = dirname(__DIR__, 2);
		return array(
			$base . '/modules/media_center/data/media_center_text_library.json',
			$base . '/install/data/media_center_text_library.json'
		);
	}

	private static function loadItems() {
		if (self::$items !== null) return self::$items;
		self::$items = array();
		$errors = array();
		foreach (self::libraryFiles() as $file) {
			if (!is_readable($file)) {
				$errors[] = $file . ' ist nicht lesbar';
				continue;
			}
			$json = @file_get_contents($file);
			$data = is_string($json) ? json_decode($json, true) : null;
			if (!is_array($data) || !isset($data['items']) || !is_array($data['items'])) {
				$errors[] = $file . ' enthält kein gültiges Textpaket (' . json_last_error_msg() . ')';
				continue;
			}
			foreach ($data['items'] as $item) {
				if (!is_array($item) || empty($item['category']) || empty($item['template'])) continue;
				self::$items[] = $item;
			}
			if (count(self::$items)) {
				self::$sourceFile = $file;
				break;
			}
		}
				$indexed=[];
		foreach (self::$items as $item) { $item['id']=self::id($item); $item['enabled']=true; $indexed[$item['id']]=$item; }
		if (self::$database && self::$database->queryRows("SHOW TABLES LIKE 'media_text_override'")) {
			foreach (self::$database->queryRows('SELECT item_id,payload FROM media_text_override') as $row) {
				$item=json_decode($row['payload'],true);
				if (is_array($item)) $indexed[$row['item_id']]=$item;
			}
		}
		self::$items=array_values($indexed);
		self::$loadError = implode('; ', $errors);
		return self::$items;
	}

	public static function getStatistics() {
		$statistics = array('total' => 0, 'transfer' => 0, 'rumor' => 0, 'column' => 0, 'analysis' => 0);
		foreach (self::loadItems() as $item) {
			$statistics['total']++;
			$category = (string) ($item['category'] ?? '');
			if (isset($statistics[$category])) $statistics[$category]++;
		}
		return $statistics;
	}

	public static function getDiagnostic() {
		self::loadItems();
		return array('source_file' => self::$sourceFile, 'load_error' => self::$loadError, 'statistics' => self::getStatistics());
	}

	private static function normalize($value) {
		$value = strtolower(trim((string) $value));
		$value = strtr($value, array('ae' => 'ae', 'oe' => 'oe', 'ue' => 'ue', 'ss' => 'ss', 'a' => 'a', 'o' => 'o', 'u' => 'u'));
		$value = preg_replace('/[^a-z0-9]+/', '', $value);
		return preg_replace('/^\d+/', '', $value);
	}

	private static function cleanTemplate($template) {
		$template = str_replace(array("\r\n", "\r"), "\n", (string) $template);
		$template = preg_split('/\nENGINE-REGEL\b/u', $template, 2)[0];
		$template = preg_split('/\nREDAKTIONELLE DATENBOX\b/u', $template, 2)[0];
		$template = preg_replace('/^[^\n]*\b(?:VARIANTE|LANGARTIKEL)\b[^\n]*\n+/u', '', $template, 1);
		return trim($template);
	}

	private static function tokens($text) {
		$tokens = array();
		if (preg_match_all('/\{([A-Za-z][A-Za-z0-9_]*)\}/', (string) $text, $matches)) $tokens = array_unique($matches[1]);
		return $tokens;
	}

	private static function isAvailable(array $values, $token) {
		return array_key_exists(strtoupper($token), $values) && trim((string) $values[strtoupper($token)]) !== '';
	}

	private static function replaceTokens($text, array $values) {
		return preg_replace_callback('/\{([A-Za-z][A-Za-z0-9_]*)\}/', function ($match) use ($values) {
			return self::isAvailable($values, $match[1]) ? (string) $values[strtoupper($match[1])] : $match[0];
		}, (string) $text);
	}

	private static function isHeading($text) {
		$text = trim((string) $text);
		$upper = function_exists('mb_strtoupper') ? mb_strtoupper($text, 'UTF-8') : strtoupper($text);
		$length = function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
		return $text !== '' && $upper === $text && $length <= 72;
	}

	private static function renderTemplate($template, array $values) {
		$template = self::cleanTemplate($template);
		if ($template === '') return null;
		$blocks = preg_split('/\n\s*\n/', $template);
		$rendered = array();
		foreach ($blocks as $block) {
			$block = trim((string) $block);
			if ($block === '') continue;
			$valid = true;
			foreach (self::tokens($block) as $token) if (!self::isAvailable($values, $token)) { $valid = false; break; }
			$rendered[] = array('text' => $valid ? trim(self::replaceTokens($block, $values)) : '', 'heading' => self::isHeading($block));
		}
		if (!count($rendered) || $rendered[0]['text'] === '') return null;
		$out = array();
		for ($i = 0; $i < count($rendered); $i++) {
			if ($rendered[$i]['text'] === '') continue;
			if ($rendered[$i]['heading']) {
				$next = $i + 1;
				if ($next >= count($rendered) || $rendered[$next]['text'] === '' || $rendered[$next]['heading']) continue;
			}
			$out[] = $rendered[$i]['text'];
		}
		if (!count($out)) return null;
		$title = array_shift($out);
		$titleLength = function_exists('mb_strlen') ? mb_strlen($title, 'UTF-8') : strlen($title);
		if ($titleLength > 220) return null;
		$subtitle = '';
		$subtitleLength = count($out) && function_exists('mb_strlen') ? mb_strlen($out[0], 'UTF-8') : (count($out) ? strlen($out[0]) : 0);
		if (count($out) >= 2 && !self::isHeading($out[0]) && $subtitleLength <= 500) $subtitle = array_shift($out);
		$body = trim(implode("\n\n", $out));
		if ($body === '') return null;
		return array('title' => $title, 'subtitle' => $subtitle, 'body' => $body);
	}

	/**
	 * @return array|null title, subtitle, body and a stable template id
	 */
	public static function renderBlock(string $event,string $kind,array $values,string $identity): ?string {
		$values=array_change_key_case($values,CASE_UPPER);
		$candidates=[];
		foreach (self::loadItems() as $item) {
			if (empty($item['enabled']) || ($item['event']??'')!==$event || ($item['kind']??'')!==$kind) continue;
			foreach (self::tokens($item['template']) as $token) if (!self::isAvailable($values,$token)) continue 2;
			$text=self::replaceTokens($item['template'],$values);
			if ($text==='') continue;
			$candidates[$item['id']]=['text'=>$text,'weight'=>max(1,min(100,(int)($item['weight']??1)))];
		}
		if (!$candidates) return null;
		ksort($candidates);
		$slot=abs((int)crc32($identity.'|'.$kind))%array_sum(array_column($candidates,'weight'));
		foreach ($candidates as $candidate) {
			$slot-=$candidate['weight'];
			if ($slot<0) return $candidate['text'];
		}
		return null;
	}

	public static function render($category, array $scenarios, array $values, $identity = '', array $preferredSources = array()) {
		$category = (string) $category;
		$wanted = array();
		foreach ($scenarios as $scenario) $wanted[] = self::normalize($scenario);
		$candidates = array();
		foreach (self::loadItems() as $item) {
			if (empty($item['enabled']) || isset($item['kind']) || (string) $item['category'] !== $category) continue;
			$scenario = self::normalize($item['scenario'] ?? '');
			if (count($wanted) && !in_array($scenario, $wanted, true)) continue;
			if (count($preferredSources) && !in_array((string) ($item['source'] ?? ''), $preferredSources, true)) continue;
			$rendered = self::renderTemplate((string) $item['template'], $values);
			if (!$rendered) continue;
			$item['rendered'] = $rendered;
			$item['word_count'] = str_word_count(strip_tags($rendered['title'] . ' ' . $rendered['subtitle'] . ' ' . $rendered['body']));
			$candidates[] = $item;
		}
		if (!count($candidates) && count($preferredSources)) return self::render($category, $scenarios, $values, $identity);
		
		if (!count($candidates)) return null;
		usort($candidates, function ($a, $b) use ($identity) {
			
			$aKey = abs((int) crc32($identity . '|' . self::id($a)));
			$bKey = abs((int) crc32($identity . '|' . self::id($b)));
			return $aKey <=> $bKey;
		});
		$chosen = $candidates[0];
		$chosen['rendered']['template_variant'] = 'library-' . substr(self::id($chosen),0,55);
		return $chosen['rendered'];
	}
}

?>
