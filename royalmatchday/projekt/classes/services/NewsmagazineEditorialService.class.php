<?php

class NewsmagazineEditorialService {

	public static function depthForScore($score) {
		$score = max(0, min(100, (int) $score));
		if ($score >= 85) return 'feature';
		if ($score >= 70) return 'top';
		if ($score >= 50) return 'standard';
		return 'flash';
	}

	public static function buildRumorStory(array $context, array $targets, array $continuity = array(), $seed = '') {
		if (!count($targets) || trim((string) ($context['name'] ?? '')) === '') return array();
		$target = $targets[0];
		$score = self::rumorScore($context, $target, $continuity);
		$depth = self::depthForScore($score);
		$phase = self::resolveRumorPhase($context, $continuity);
		$perspectives = array('buyer', 'seller', 'player');
		if ((int) ($target['competitor_count'] ?? 0) > 0) $perspectives[] = 'competition';
		if ((int) ($context['market_value'] ?? 0) > 0) $perspectives[] = 'finance';
		if (trim((string) ($context['position'] ?? '')) !== '') $perspectives[] = 'tactics';
		$perspective = $perspectives[self::index($seed . '|perspective|' . (string) ($context['id'] ?? 0), count($perspectives))];
		$vars = self::rumorVars($context, $target);
		$titles = NewsmagazineEditorialTextPack::rumorTitles();
		$title = self::render(self::pick($titles[$perspective], $seed . '|title|' . $phase), $vars);
		$modules = NewsmagazineEditorialTextPack::rumorModules();
		$parts = array(self::render(self::pick(NewsmagazineEditorialTextPack::rumorLeads(), $seed . '|lead'), $vars));
		$phaseModules = NewsmagazineEditorialTextPack::rumorPhaseModules();
		if (isset($phaseModules[$phase])) {
			$parts[] = self::render(self::pick($phaseModules[$phase], $seed . '|phase|' . $phase), $vars);
		}

		if ((int) ($continuity['count'] ?? 0) > 0) {
			$parts[] = self::render(self::pick($modules['continuity'], $seed . '|continuity'), $vars);
		}
		if ($depth !== 'flash') {
			$parts[] = self::render(self::pick($modules['profile'], $seed . '|profile'), $vars);
		}
		if ((int) ($context['season_games'] ?? 0) > 0 && in_array($depth, array('top', 'feature'), true)) {
			$seasonModules = $modules['season'];
			if ((float) ($context['rating'] ?? 0) <= 0) array_pop($seasonModules);
			$parts[] = self::render(self::pick($seasonModules, $seed . '|season'), $vars);
		}
		if ((int) ($context['contract_matches'] ?? 0) > 0 && $depth !== 'flash') {
			$parts[] = self::render(self::pick($modules['contract'], $seed . '|contract'), $vars);
		}
		if ((int) ($context['market_value'] ?? 0) > 0 && in_array($perspective, array('finance', 'seller', 'buyer'), true)) {
			$parts[] = self::render(self::pick($modules['finance'], $seed . '|finance'), $vars);
		}
		if ((int) ($target['competitor_count'] ?? 0) > 0 && in_array($depth, array('top', 'feature'), true)) {
			$parts[] = self::render(self::pick($modules['competition'], $seed . '|competition'), $vars);
		}
		if (in_array($perspective, array('tactics', 'competition'), true) && $depth !== 'flash') {
			$parts[] = self::render(self::pick($modules['tactics'], $seed . '|tactics'), $vars);
		}
		$parts[] = self::render(self::pick($modules['outlook'], $seed . '|outlook'), $vars);
		$body = self::limitByDepth(array_values(array_filter($parts)), $depth);

		return array(
			'category' => 'rumor',
			'title' => $title,
			'body' => $body,
			'news_score' => $score,
			'story_depth' => $depth,
			'story_id' => 'transfer_' . (int) ($context['id'] ?? 0) . '_' . (int) ($target['id'] ?? 0),
			'story_phase' => $phase,
			'perspective' => $perspective,
			'subject_player_id' => (int) ($context['id'] ?? 0)
		);
	}

	public static function buildInternationalStory(array $story, $phaseLabel, $seed = '') {
		$score = max(0, min(100, (int) ($story['score'] ?? 0)));
		$depth = self::depthForScore($score);
		$scenario = self::matchScenario($story);
		$winner = (int) ($story['home_goals'] ?? 0) > (int) ($story['guest_goals'] ?? 0) ? (string) ($story['home_name'] ?? '') : (string) ($story['guest_name'] ?? '');
		$loser = $winner === (string) ($story['home_name'] ?? '') ? (string) ($story['guest_name'] ?? '') : (string) ($story['home_name'] ?? '');
		if ((int) ($story['home_goals'] ?? 0) === (int) ($story['guest_goals'] ?? 0)) { $winner = (string) ($story['home_name'] ?? ''); $loser = (string) ($story['guest_name'] ?? ''); }
		$vars = array(
			'HOME' => (string) ($story['home_name'] ?? ''), 'AWAY' => (string) ($story['guest_name'] ?? ''),
			'WINNER' => $winner, 'LOSER' => $loser, 'SCORE' => (int) ($story['home_goals'] ?? 0) . ':' . (int) ($story['guest_goals'] ?? 0),
			'TOTAL_GOALS' => (int) ($story['goals'] ?? 0), 'DIFF' => (int) ($story['diff'] ?? 0), 'PHASE' => (string) $phaseLabel
		);
		$titles = NewsmagazineEditorialTextPack::matchTitles();
		$title = self::render(self::pick($titles[$scenario], $seed . '|match-title|' . $scenario), $vars);
		$modules = NewsmagazineEditorialTextPack::matchModules();
		$parts = array(self::render(self::pick($modules['lead'], $seed . '|match-lead'), $vars));
		$moduleKey = isset($modules[$scenario]) ? $scenario : (($scenario === 'standard' || $scenario === 'final') ? 'drama' : 'draw');
		$parts[] = self::render(self::pick($modules[$moduleKey], $seed . '|match-main'), $vars);
		if (in_array($depth, array('top', 'feature'), true)) $parts[] = self::render(self::pick($modules['context'], $seed . '|match-context'), $vars);
		if ($depth !== 'flash') $parts[] = self::render(self::pick($modules['outlook'], $seed . '|match-outlook'), $vars);
		$story['category'] = self::scenarioLabel($scenario);
		$story['title'] = $title;
		$story['text'] = self::limitByDepth($parts, $depth);
		$story['news_score'] = $score;
		$story['story_depth'] = $depth;
		$story['story_type'] = $scenario;
		return $story;
	}

	public static function buildCompletedTransferStory(array $player, array $buyer, array $seller, $amount, $isLoan, $score, $seed = '') {
		$name = trim((string) ($player['name'] ?? '')); $buyerName = trim((string) ($buyer['team_name'] ?? ''));
		if ($name === '' || $buyerName === '') return array();
		$sellerName = trim((string) ($seller['team_name'] ?? '')); $score = max(0, min(100, (int) $score));
		$depth = self::depthForScore($score); $currency = (string) getConfig('game_currency');
		$fee = (int) $amount > 0 ? number_format((int) $amount, 0, ',', '.') . ' ' . $currency : 'ablösefrei';
		$titlePool = $isLoan
			? array('{BUYER} leiht {PLAYER} aus', '{PLAYER} verstärkt {BUYER} auf Leihbasis', 'Leihe bestätigt: {PLAYER} wechselt zu {BUYER}', '{BUYER} sichert sich {PLAYER} vorübergehend')
			: array('{BUYER} verpflichtet {PLAYER}', 'Transfer bestätigt: {PLAYER} wechselt zu {BUYER}', '{PLAYER} ist der neue Mann bei {BUYER}', '{BUYER} macht den Wechsel von {PLAYER} perfekt', 'Bestätigt: {PLAYER} verlässt {SELLER}');
		$vars = array('{PLAYER}' => $name, '{BUYER}' => $buyerName, '{SELLER}' => $sellerName !== '' ? $sellerName : 'seinen bisherigen Verein');
		$title = strtr(self::pick($titlePool, $seed . '|confirmed-title'), $vars);
		$parts = array();
		if ($isLoan) {
			$parts[] = $name . ' wechselt auf Leihbasis' . ($sellerName !== '' ? (' von ' . $sellerName) : '') . ' zu ' . $buyerName . '. Die Leihgebühr beträgt ' . $fee . '.';
		} else {
			$parts[] = $buyerName . ' hat die Verpflichtung von ' . $name . ' bestätigt.' . ($sellerName !== '' ? (' Der Spieler kommt von ' . $sellerName . '.') : '') . ' Die veröffentlichte Ablöse liegt bei ' . $fee . '.';
		}
		$age = (int) ($player['age'] ?? 0); $strength = (int) ($player['w_staerke'] ?? 0); $position = (string) ($player['position_main'] ?? '');
		if ($depth !== 'flash' && ($age > 0 || $strength > 0 || $position !== '')) {
			$profile = array(); if ($age > 0) $profile[] = $age . ' Jahre'; if ($position !== '') $profile[] = self::positionLabel($position); if ($strength > 0) $profile[] = 'Stärke ' . $strength;
			$parts[] = 'Das sportliche Profil\n\n' . $name . ' bringt ' . implode(', ', $profile) . ' mit. Damit erhält ' . $buyerName . ' eine weitere konkrete Option für die Kaderplanung.';
		}
		$games = (int) ($player['sa_spiele'] ?? 0); $goals = (int) ($player['sa_tore'] ?? 0); $assists = (int) ($player['sa_assists'] ?? 0);
		if ($games > 0 && in_array($depth, array('top', 'feature'), true)) {
			$parts[] = 'Die bisherige Saison\n\nIn der laufenden Spielzeit kam ' . $name . ' auf ' . $games . ' Einsätze, ' . $goals . ' Tore und ' . $assists . ' Vorlagen. Diese Werte liefern die belastbare Grundlage für die sportliche Einordnung.';
		}
		if ((int) ($player['marktwert'] ?? 0) > 0 && $depth !== 'flash') {
			$parts[] = 'Finanzielle Einordnung\n\nDer Marktwert liegt bei ' . self::money((int) $player['marktwert']) . '. Ablöse und Marktwert müssen nicht identisch sein, zeigen aber die Größenordnung des Geschäfts.';
		}
		if ($depth !== 'flash') {
			$outlooks = array(
				'Für ' . $buyerName . ' beginnt nun die sportliche Integration. Erst die kommenden Spiele zeigen, wie schnell sich der Neuzugang eine feste Rolle erarbeitet.',
				'Der Transfer ist abgeschlossen, die Bewertung folgt auf dem Platz. Entscheidend wird sein, wie der Spieler in die bestehende Hierarchie passt.',
				'Mit der Bestätigung endet der Transferpoker. Nun rücken Einsatzzeit, Position und die Entwicklung im neuen Umfeld in den Mittelpunkt.'
			);
			$parts[] = self::pick($outlooks, $seed . '|confirmed-outlook');
		}
		return array('title' => $title, 'body' => self::limitByDepth($parts, $depth), 'news_score' => $score, 'story_depth' => $depth, 'story_id' => 'transfer_done_' . (int) ($player['id'] ?? 0) . '_' . (int) ($buyer['team_id'] ?? 0), 'story_phase' => 'confirmed', 'perspective' => 'confirmed', 'subject_player_id' => (int) ($player['id'] ?? 0));
	}

	public static function layoutForStories(array $stories) {
		$maxScore = 0; $maxDepth = 'flash';
		foreach ($stories as $story) {
			$score = (int) ($story['news_score'] ?? ($story['score'] ?? 0));
			if ($score > $maxScore) { $maxScore = $score; $maxDepth = (string) ($story['story_depth'] ?? self::depthForScore($score)); }
		}
		return array('mode' => in_array($maxDepth, array('top', 'feature'), true) ? 'feature' : 'grid', 'lead_depth' => $maxDepth, 'max_score' => $maxScore);
	}

	public static function estimateCombinations() {
		$titles = NewsmagazineEditorialTextPack::rumorTitles();
		$modules = NewsmagazineEditorialTextPack::rumorModules();
		$count = count(NewsmagazineEditorialTextPack::rumorLeads());
		foreach (NewsmagazineEditorialTextPack::rumorPhaseModules() as $pool) $count += count($pool) * 100;
		foreach ($titles as $pool) $count *= max(1, count($pool));
		foreach ($modules as $pool) $count += count($pool) * 100;
		return $count;
	}

	private static function rumorScore(array $context, array $target, array $continuity) {
		$score = 28;
		$strength = (int) ($context['strength'] ?? 0); $market = (int) ($context['market_value'] ?? 0); $age = (int) ($context['age'] ?? 0);
		if ($strength >= 84) $score += 24; elseif ($strength >= 78) $score += 18; elseif ($strength >= 72) $score += 11; else $score += 5;
		if ($market >= 60000000) $score += 18; elseif ($market >= 25000000) $score += 13; elseif ($market >= 8000000) $score += 7;
		if ($age > 0 && $age <= 21) $score += 8; elseif ($age > 0 && $age <= 24) $score += 4;
		if ((int) ($context['contract_matches'] ?? 99) <= 18) $score += 7;
		if ((int) ($target['strength'] ?? 0) >= 78) $score += 5;
		if ((int) ($continuity['count'] ?? 0) > 0) $score += min(8, (int) $continuity['count'] * 3);
		return max(0, min(100, $score));
	}

	private static function resolveRumorPhase(array $context, array $continuity) {
		$explicit = strtolower(trim((string) ($context['rumor_phase'] ?? '')));
		$allowed = array('observation', 'interest', 'contact', 'offer', 'negotiation', 'agreement', 'failed', 'rejected', 'blocked');
		if (in_array($explicit, $allowed, true)) return $explicit;
		return (int) ($continuity['count'] ?? 0) > 0 ? 'interest' : 'observation';
	}

	private static function rumorVars(array $context, array $target) {
		$age = (int) ($context['age'] ?? 0); $market = (int) ($context['market_value'] ?? 0); $contract = (int) ($context['contract_matches'] ?? 0);
		$games = (int) ($context['season_games'] ?? 0); $goals = (int) ($context['season_goals'] ?? 0); $assists = (int) ($context['season_assists'] ?? 0);
		return array(
			'PLAYER' => (string) ($context['name'] ?? 'der Spieler'), 'CURRENT' => (string) ($context['club_name'] ?? 'dem aktuellen Verein'),
			'TARGET' => (string) ($target['name'] ?? 'der Interessent'), 'POSITION' => (string) ($context['position'] ?? 'einer offenen Position'),
			'POSITION_LABEL' => self::positionLabel((string) ($context['position'] ?? '')), 'AGE_TEXT' => $age > 0 ? ($age . ' Jahre alten Spieler') : 'Spieler',
			'STRENGTH' => (string) max(0, (int) ($context['strength'] ?? 0)), 'MARKET_VALUE' => self::money($market),
			'CONTRACT_TEXT' => $contract > 0 ? ($contract . ($contract === 1 ? ' Saison' : ' Saisons')) : 'für eine nicht näher bekannte Laufzeit',
			'GAMES' => (string) $games, 'GOALS' => (string) $goals, 'ASSISTS' => (string) $assists, 'SCORER' => (string) ($goals + $assists),
			'RATING' => number_format((float) ($context['rating'] ?? 0), 2, ',', '.'), 'COMPETITOR_COUNT' => (string) max(1, (int) ($target['competitor_count'] ?? 0))
		);
	}

	private static function matchScenario(array $story) {
		if (stripos((string) ($story['category'] ?? ''), 'final') !== false) return 'final';
		if ((int) ($story['home_goals'] ?? 0) === 0 && (int) ($story['guest_goals'] ?? 0) === 0) return 'goalless';
		if ((int) ($story['home_goals'] ?? 0) === (int) ($story['guest_goals'] ?? 0)) return 'draw';
		if (!empty($story['is_upset'])) return 'upset';
		if ((int) ($story['diff'] ?? 0) >= 4) return 'demolition';
		if ((int) ($story['goals'] ?? 0) >= 6) return 'spectacle';
		if ((int) ($story['diff'] ?? 0) <= 1) return 'drama';
		return 'standard';
	}

	private static function scenarioLabel($scenario) {
		$labels = array('upset' => 'Überraschung', 'demolition' => 'Machtdemonstration', 'spectacle' => 'Torfestival', 'drama' => 'Schlüsselspiel', 'draw' => 'Punkteteilung', 'goalless' => 'Defensivduell', 'final' => 'Finale', 'standard' => 'Spielbericht');
		return (string) ($labels[$scenario] ?? 'Story');
	}

	private static function positionLabel($position) {
		$map = array('T' => 'Torwartposition', 'LV' => 'linke Abwehrseite', 'IV' => 'Innenverteidigung', 'RV' => 'rechte Abwehrseite', 'LM' => 'linke Mittelfeldseite', 'DM' => 'defensive Mittelfeldrolle', 'ZM' => 'Zentrale', 'OM' => 'offensive Mittelfeldrolle', 'RM' => 'rechte Mittelfeldseite', 'LS' => 'linke Angriffsseite', 'MS' => 'Sturmmitte', 'RS' => 'rechte Angriffsseite');
		return (string) ($map[strtoupper(trim((string) $position))] ?? 'offene Position');
	}

	private static function money($amount) {
		$amount = max(0, (int) $amount);
		if ($amount >= 1000000) return number_format($amount / 1000000, $amount % 1000000 === 0 ? 0 : 1, ',', '.') . ' Mio. ' . (string) getConfig('game_currency');
		if ($amount > 0) return number_format($amount, 0, ',', '.') . ' ' . (string) getConfig('game_currency');
		return 'nicht veröffentlicht';
	}

	private static function limitByDepth(array $parts, $depth) {
		$limits = array('flash' => 55, 'standard' => 145, 'top' => 300, 'feature' => 500);
		$limit = (int) ($limits[$depth] ?? 145); $out = array(); $words = 0;
		foreach ($parts as $part) {
			$part = trim((string) $part); if ($part === '') continue;
			$count = str_word_count(strip_tags(str_replace(array('ä','ö','ü','Ä','Ö','Ü','ß'), array('a','o','u','A','O','U','ss'), $part)));
			if ($words > 0 && $words + $count > $limit) break;
			$out[] = $part; $words += $count;
		}
		return implode("\n\n", $out);
	}

	private static function render($text, array $vars) {
		$replace = array(); foreach ($vars as $key => $value) $replace['{' . $key . '}'] = (string) $value;
		return trim(str_replace('\\n', "\n", strtr((string) $text, $replace)));
	}

	private static function pick(array $pool, $seed) {
		return count($pool) ? (string) $pool[self::index($seed, count($pool))] : '';
	}

	private static function index($seed, $count) {
		if ($count < 1) return 0;
		$hash = (int) sprintf('%u', crc32((string) $seed));
		return $hash % $count;
	}
}

?>
