<?php

/** Builds fact-bound modular media articles from game data. */
class MediaArticleBuilder {
	private static function money($value) {
		return number_format(max(0, (int) $value), 0, ',', '.') . ' €';
	}

	private static function pick(array $items, $seed) {
		if (!count($items)) return '';
		$index = abs((int) crc32((string) $seed)) % count($items);
		return $items[$index];
	}

	private static function number($value) {
		return number_format(max(0, (int) $value), 0, ',', '.');
	}

	private static function seasonCount($value) {
		$value = max(0, (int) $value);
		return self::number($value) . ' ' . ($value === 1 ? 'Saison' : 'Saisons');
	}

	private static function libraryValues(array $context) {
		$player = trim((string) ($context['player'] ?? ''));
		$club = trim((string) ($context['target_club'] ?? $context['club'] ?? ''));
		$oldClub = trim((string) ($context['source_club'] ?? ''));
		$position = trim((string) ($context['position'] ?? ''));
		$age = max(0, (int) ($context['age'] ?? 0));
		$strength = max(0, (int) ($context['player_strength'] ?? 0));
		$marketValue = max(0, (int) ($context['marketvalue'] ?? 0));
		$amount = max(0, (int) ($context['amount'] ?? 0));
		$apps = max(0, (int) ($context['season_matches'] ?? $context['games'] ?? 0));
		$goals = max(0, (int) ($context['season_goals'] ?? $context['goals'] ?? 0));
		$assists = max(0, (int) ($context['season_assists'] ?? 0));
		$against = max(0, (int) ($context['against'] ?? 0));
		$contractGames = max(0, (int) ($context['contract_matches'] ?? 0));
		$best = max(0, (int) ($context['target_position_best'] ?? 0));
		$fit = max(0, (int) ($context['fit_score'] ?? 0));
		$rating = isset($context['rating']) ? (float) $context['rating'] : (isset($context['note_schnitt']) ? (float) $context['note_schnitt'] : 0);
		$values = array(
			'PLAYER' => $player, 'CLUB' => $club, 'OLD_CLUB' => $oldClub, 'POS' => $position,
			'AGE' => $age > 0 ? (string) $age : '', 'STRENGTH' => $strength > 0 ? (string) $strength : '',
			'MV' => $marketValue > 0 ? self::money($marketValue) : '', 'FEE' => $amount > 0 ? self::money($amount) : '',
			'APPS' => $apps > 0 ? (string) $apps : '', 'GOALS' => $apps > 0 ? (string) $goals : '', 'ASSISTS' => $apps > 0 ? (string) $assists : '',
			'RATING' => $rating > 0 ? number_format($rating, 2, ',', '.') : '',
			'CONTRACT_GAMES' => $contractGames > 0 ? (string) $contractGames : '',
			'CONTRACT_LENGTH' => $contractGames > 0 ? 'noch ' . self::seasonCount($contractGames) : '',
			'POTENTIAL' => !empty($context['potential']) ? (string) (int) $context['potential'] : '',
			'FIT_SCORE' => $fit > 0 ? (string) $fit : '',
			'RUMOR_PCT' => !empty($context['editorial_probability']) ? (string) (int) $context['editorial_probability'] : '',
			'NEWS_SCORE' => !empty($context['news_score']) ? (string) (int) $context['news_score'] : '',
			'STORY_KEY' => (string) ($context['story_key'] ?? ''), 'STORY_PHASE' => isset($context['information_status']) ? (string) (int) $context['information_status'] : '',
			'POINTS' => !empty($context['points']) ? (string) (int) $context['points'] : '',
			'LAST_MATCHES' => $apps > 0 ? (string) $apps : '', 'MATCHES' => $apps > 0 ? (string) $apps : '',
			'GOALS_FOR' => !empty($context['goals']) ? (string) (int) $context['goals'] : '',
			'GOALS_AGAINST' => $against > 0 ? (string) $against : '',
			'FORMATION' => (string) ($context['formation'] ?? ''),
			'CLUB_EXPECTATION' => $club !== '' ? 'Anspruch und aktuelle Ergebnislage bei ' . $club . ' zusammenpassen muessen' : '',
			'COUNTER_ARGUMENT' => 'eine kurze Ergebnisserie nicht jede sportliche Ursache erklaert',
			'COLUMN_THESIS' => $club !== '' ? $club . ' braucht eine Entscheidung, die sportliche Entwicklung und Kaderbalance zusammenbringt' : '',
			'TACTICAL_PATTERN' => $apps > 0 ? 'die Bilanz nach ' . $apps . ' Spielen mit ' . self::number((int) ($context['wins'] ?? 0)) . ' Siegen und ' . self::number((int) ($context['losses'] ?? 0)) . ' Niederlagen' : '',
			'SQUAD_NEED' => $position !== '' ? 'eine zusaetzliche Option auf ' . $position : '',
			'ROLE' => $position !== '' ? 'eine weitere Option auf ' . $position : '',
			'FIT_REASON' => $position !== '' ? 'die vorhandenen Optionen auf ' . $position . ' zu ergaenzen' : '',
			'STYLE_PROFILE' => $strength > 0 ? 'Die vorhandene Staerke von ' . $strength . ' bildet die sportliche Grundlage fuer diese Einordnung' : '',
			'COMPETITORS' => (string) ($context['target_competitors'] ?? ''),
			'SELLER_OPTIONS' => !empty($context['source_position_count']) ? (string) (int) $context['source_position_count'] : '',
			'SELLER_IMPACT' => $position !== '' ? 'eine neue Bewertung der Kaderoptionen auf ' . $position : '',
			'FEE_CONTEXT' => $amount > 0 && $marketValue > 0 ? ($amount >= $marketValue ? 'ueber dem zuletzt gespeicherten Marktwert' : 'unter dem zuletzt gespeicherten Marktwert') : '',
			'FEE_VS_MV' => $amount > 0 && $marketValue > 0 ? ($amount >= $marketValue ? 'mehr als der gespeicherte Marktwert' : 'weniger als der gespeicherte Marktwert') : '',
			'WINDOW_SPEND' => !empty($context['window_spend']) ? self::money((int) $context['window_spend']) : '',
			'TRANSFER_PATTERN' => $club !== '' ? 'Die bisherige Kaderplanung von ' . $club . ' wird an den vorhandenen sportlichen Bedarfen gemessen' : '',
			'SQUAD_WEAKNESS' => $position !== '' ? 'die Besetzung auf ' . $position : '',
			'TARGET_PLAYER' => $player, 'OLD_ROLE' => $apps > 0 ? 'regelmaessige Einsatzoption' : '',
			'CURRENT_ROLE' => $apps > 0 ? 'Spieler mit vorhandener Saisonpraxis' : '',
			'LOAN_FEE' => !empty($context['loan_fee']) ? self::money((int) $context['loan_fee']) : '',
			'LOAN_DURATION' => !empty($context['loan_seasons']) ? (string) (int) $context['loan_seasons'] . ' Saison(en)' : '',
			'SALARY_SHARE' => !empty($context['loan_salary_share_pct']) ? (string) (int) $context['loan_salary_share_pct'] . ' % des Gehalts' : '',
			'LOAN_OPTION' => !empty($context['loan_buy_option_price']) ? 'eine Kaufoption ueber ' . self::money((int) $context['loan_buy_option_price']) : '',
			'LOAN_TRIGGER' => !empty($context['loan_buy_obligation']) ? 'einer vereinbarten Kaufpflicht' : '',
			'LOAN_REASON' => $apps > 0 ? 'die weitere Einsatzzeit und Entwicklung' : '',
			'DEVELOPMENT_GOAL' => $position !== '' ? 'auf ' . $position . ' regelmaessige Spielpraxis schaffen' : '',
			'PARENT_CLUB_PLAN' => $oldClub !== '' ? $oldClub . ' kann die Entwicklung nach Ende der Leihe neu bewerten' : '',
			'LOAN_FUTURE' => 'die tatsaechliche Vertrags- und Transferlage im Spiel',
			'CREDIBILITY' => !empty($context['credibility']) ? (string) (int) $context['credibility'] : '',
			'OUTLET' => (string) ($context['outlet'] ?? ''), 'JOURNALIST' => (string) ($context['journalist'] ?? ''),
			'WRITING_STYLE' => (string) ($context['writing_style'] ?? '')
		);
		return array_filter($values, function ($value) { return trim((string) $value) !== ''; });
	}

	private static function transferScenarios(array $context) {
		$age = max(0, (int) ($context['age'] ?? 0));
		$amount = max(0, (int) ($context['amount'] ?? 0));
		$scenarios = array();
		if (!empty($context['is_loan'])) $scenarios[] = 'Leihe';
		elseif ($amount < 1) $scenarios[] = 'Ablösefrei';
		if (!empty($context['is_record'])) $scenarios[] = 'Rekordtransfer';
		if ($age > 0 && $age <= 21) { $scenarios[] = 'Toptalent'; $scenarios[] = 'Talenttransfer'; }
		if (!empty($context['same_league'])) $scenarios[] = 'Ligainterner Wechsel';
		if (!empty($context['is_replacement'])) $scenarios[] = 'Ersatztransfer';
		if (!empty($context['is_return'])) $scenarios[] = 'Rueckkehr';
		if (!empty($context['hours_before_deadline']) && (int) $context['hours_before_deadline'] <= 24) $scenarios[] = 'Last Minute';
		if ($age >= 31) $scenarios[] = 'Erfahrener Star';
		$scenarios[] = 'Standardtransfer';
		return array_unique($scenarios);
	}

	private static function rumorScenarios(array $context, $phase) {
		$scenarios = array();
		if ((int) ($context['age'] ?? 0) > 0 && (int) ($context['age'] ?? 0) <= 21) $scenarios[] = 'Talent im Fokus';
		if ((int) ($context['player_strength'] ?? 0) >= 82) $scenarios[] = 'Star im Fokus';
		if ((int) $phase >= MediaEditorialDecisionService::STATUS_MEDIA_INTEREST) $scenarios[] = 'Konkretes Interesse';
		$scenarios[] = 'Erste Beobachtung';
		return array_unique($scenarios);
	}

	private static function libraryCopy($category, array $scenarios, array $context, $identity, array $sources = array()) {
		if (!class_exists('MediaTextLibraryService')) return null;
		return MediaTextLibraryService::render($category, $scenarios, self::libraryValues($context), $identity, $sources);
	}

	private static function libraryHasDepth($copy, $minimumCharacters) {
		return is_array($copy) && !empty($copy['title']) && !empty($copy['body'])
			&& strlen(trim((string) $copy['body'])) >= (int) $minimumCharacters;
	}

	/** Native copy is assembled from verified facts, with subject-specific angles. */
	public static function buildTransferArticle(array $context, $phase, $perspective = 'interested_club') {
		$player = trim((string)($context['player'] ?? ''));
		$source = trim((string)($context['source_club'] ?? ''));
		$target = trim((string)($context['target_club'] ?? ''));
		$age = (int)($context['age'] ?? 0);
		$market = (int)($context['marketvalue'] ?? 0);
		$amount = (int)($context['amount'] ?? 0);
		$loan = !empty($context['is_loan']);
		$seed = ($context['story_key'] ?? $player.$target).'|'.$phase.'|'.$perspective;
		$paragraphs = [];
		if ($phase >= MediaEditorialDecisionService::STATUS_COMPLETED) {
			$title = $loan ? "$player auf Leihbasis zu $target" : self::pick(["$target verpflichtet $player", "$player wechselt zu $target"], $seed);
			$subtitle = $source !== '' ? "Der Wechsel von $source zu $target ist vollzogen." : "Der Zugang bei $target ist offiziell.";
			if ($loan) {
				$paragraphs[] = "$player verstärkt den Kader von $target auf Leihbasis.";
				if (!empty($context['loan_fee'])) $paragraphs[] = 'Die Leihgebühr beträgt '.self::money($context['loan_fee']).'.';
			} else {
				$paragraphs[] = $source !== '' ? "$player verlässt $source und schließt sich $target an." : "$player schließt sich $target an.";
				if ($amount > 0) $paragraphs[] = 'Für den Wechsel wurde eine Ablöse von '.self::money($amount).' vereinbart.';
			}
			$ticker = $title.'.';
			$scenario = $loan ? 'loan confirmed' : 'transfer confirmed';
			$category = 'transfer';
		} elseif ($phase >= MediaEditorialDecisionService::STATUS_CONTACT) {
			$labels = [3=>['Kontakt wegen','Ein Kontakt zum Spieler oder seinem Verein ist öffentlich bestätigt.'],4=>['Angebot für','Ein Angebot wurde öffentlich bestätigt.'],5=>['Verhandlungen um','Die Verhandlungen sind öffentlich bestätigt.'],6=>['Einigung über','Die Einigung ist öffentlich bestätigt. Der Wechsel steht noch aus.']];
			$label = $labels[(int)$phase];
			$title = $target.': '.$label[0].' '.$player;
			$subtitle = $label[1];
			$paragraphs[] = "$player steht im Zusammenhang mit einem möglichen Wechsel zu $target im Mittelpunkt.";
			$ticker = $title.'.';
			$scenario = 'public transfer update';
			$category = 'rumor';
		} else {
			$title = self::pick(["Wäre $player eine Option für $target?", "$player zu $target? Eine sportliche Überlegung", "Wie würde $player in den Kader von $target passen?"], $seed);
			$subtitle = 'Redaktionelle Spekulation. Ein konkretes Interesse ist bislang nicht öffentlich bestätigt.';
			$paragraphs[] = $source !== '' ? "Bei der Suche nach möglichen Verstärkungen lohnt sich ein Blick auf $player von $source." : "Eine mögliche Verstärkung für $target wäre $player.";
			$ticker = "$player zu $target? Eine redaktionelle Spekulation.";
			$scenario = 'rumor speculation';
			$category = 'rumor';
		}
		$profile=[];
		if ($age > 0) $profile[] = "$age Jahre alt";
		if ($market > 0) $profile[] = 'mit einem Marktwert von '.self::money($market).' bewertet';
		if ($profile) $paragraphs[] = $player.' ist '.implode(' und ',$profile).'.';
		if (!empty($context['target_position_count']) && !empty($context['target_position_best']) && !empty($context['player_strength'])) {
			$count=(int)$context['target_position_count'];
			$comparison=(int)$context['player_strength'] >= (int)$context['target_position_best'];
			$paragraphs[] = "Auf seiner Hauptposition gibt es bei $target bereits ".($count===1?'einen weiteren Spieler':$count.' weitere Spieler').'. '.($comparison ? 'Sportlich könnte er dort eine wichtige Rolle übernehmen.' : 'Ein Stammplatz wäre mit Blick auf die vorhandene Konkurrenz keineswegs selbstverständlich.');
		}
		if ($phase < MediaEditorialDecisionService::STATUS_CONTACT && $market > 0) $paragraphs[] = 'Die finanzielle Größenordnung eines möglichen Wechsels bleibt offen. Der Marktwert liefert lediglich einen Anhaltspunkt.';
		$blockEvent=str_replace(' ','_',$scenario);
		$variables=['PLAYER'=>$player,'CLUB'=>$target,'FROM_CLUB'=>$source];
		if (!empty($context['position_need'])) $variables['POSITION']=(string)($context['position']??'');
		if (class_exists('MediaTextLibraryService') && ($phase < MediaEditorialDecisionService::STATUS_CONTACT || $phase >= MediaEditorialDecisionService::STATUS_COMPLETED)) {
			$libraryTitle=MediaTextLibraryService::renderBlock($blockEvent,'headline',$variables,$seed);
			if ($libraryTitle) $title=$libraryTitle;
			$copy=self::libraryCopy($category,[$scenario],$context,$seed);
			if (!$libraryTitle && $copy && !empty($copy['title'])) $title=$copy['title'];
		}
		return ['title'=>$title,'subtitle'=>$subtitle,'body'=>implode("\n\n",$paragraphs),'ticker'=>$ticker,'template_variant'=>'native-transfer-'.$blockEvent];
	}

	public static function buildColumn(array $context) {
		$club=(string)$context['club']; $games=(int)$context['games']; $wins=(int)$context['wins']; $losses=(int)$context['losses'];
		$goals=(int)$context['goals']; $against=(int)$context['against'];
		$scenario=(string)$context['scenario'];
		$title = $scenario==='crisis' ? "$club muss sich unbequeme Fragen stellen" : ($scenario==='momentum' ? "Wie nachhaltig ist der Aufschwung bei $club?" : "$club auf der Suche nach Konstanz");
		$subtitle='Eine persönliche Einordnung der bisherigen sportlichen Bilanz.';
		$lead="$wins Siege und $losses Niederlagen in $games Spielen: Die Bilanz von $club gibt Anlass zur Diskussion.";
		$angle=$scenario==='crisis' ? 'Aus meiner Sicht wäre es zu einfach, allein die Verantwortung bei einzelnen Spielern zu suchen. Zuerst gilt es zu klären, wie die Gegentore zustande kommen.' : ($scenario==='momentum'?'Ein erfolgreicher Lauf schafft Vertrauen. Die eigentliche Bewährungsprobe besteht darin, auch bei Rückschlägen einen klaren sportlichen Kurs zu halten.':'Die entscheidende Frage ist, ob der Verein die guten Ansätze aus seinen erfolgreichen Partien dauerhaft stabilisieren kann.');
		$balance="Mit $goals eigenen Treffern und $against Gegentoren lässt sich die bisherige Ausbeute einordnen. Über die taktischen Ursachen sagt diese Bilanz allein wenig aus.";
		if ($scenario==='crisis' && class_exists('MediaTextLibraryService')) {
			$stored=MediaTextLibraryService::renderBlock('column_defense','headline',['club'=>$club,'games'=>$games,'goals_against'=>$against],$club.'|'.$games);
			if ($stored) $title=$stored;
		}
		return ['title'=>$title,'subtitle'=>$subtitle,'body'=>implode("\n\n",[$lead,$angle,$balance]),'template_variant'=>'native-column-'.$scenario];
	}

	public static function buildAnalysis(array $context) {
		$club=(string)$context['club']; $games=max(1,(int)$context['games']); $goals=(int)$context['goals']; $against=(int)$context['against'];
		$wins=(int)$context['wins']; $draws=(int)$context['draws']; $losses=(int)$context['losses']; $points=(int)$context['points'];
		$rate=number_format($goals/$games,2,',','.'); $conceded=number_format($against/$games,2,',','.');
		$scenario=(string)$context['scenario'];
		$title=$scenario==='attack'?"Die Offensive von $club in Zahlen":($scenario==='defence'?"Wie stabil ist die Defensive von $club?":"Die bisherige Bilanz von $club");
		$lead="$goals Treffer und $against Gegentore in $games Spielen. Das entspricht $rate eigenen Toren und $conceded Gegentoren pro Partie.";
		$pointsText="$club kommt auf $wins Siege, $draws Unentschieden und $losses Niederlagen. Mit $points Punkten ergibt sich ein Schnitt von ".number_format($points/$games,2,',','.').' Punkten pro Spiel.';
		$analysis=$goals>$against?'Die positive Tordifferenz zeigt, dass die Mannschaft über die betrachteten Begegnungen häufiger traf als ihre Gegner.':($goals<$against?'Die negative Tordifferenz weist auf ein Ungleichgewicht zwischen erzielten und kassierten Treffern hin.':'Erzielte und kassierte Treffer halten sich bislang die Waage.');
		return ['title'=>$title,'subtitle'=>$lead,'body'=>implode("\n\n",[$pointsText,$analysis]),'template_variant'=>'native-analysis-'.$scenario];
	}
}
