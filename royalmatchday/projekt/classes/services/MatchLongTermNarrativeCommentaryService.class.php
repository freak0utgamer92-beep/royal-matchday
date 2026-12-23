<?php

/**
 * Long-term narrative layer for Match Commentary Engine V2.
 *
 * This service connects the current match to career, season, club, stadium and
 * rivalry memories. It uses exact facts when supplied by future data fields and
 * falls back to soft, non-claiming story hints when only match-local data exists.
 */
class MatchLongTermNarrativeCommentaryService {

	public static function track(SimulationMatch $match, SimulationTeam $activeTeam, $actionType, $focusPlayer = null) {
		self::_ensure($match);
		$opponent = self::_opponentFor($match, $activeTeam);
		if (!$opponent) {
			return;
		}
		self::_trackTeam($match, $activeTeam, $opponent, $actionType);
		self::_trackTeam($match, $opponent, $activeTeam, $actionType);
		self::_trackPlayer($match, $focusPlayer, $activeTeam, $opponent, $actionType);
	}

	public static function wantsStory(SimulationMatch $match, $actionType, SimulationTeam $team, SimulationTeam $opponent, $importance, $focusPlayer = null) {
		self::_ensure($match);
		$type = (string) $actionType;
		$minute = (int) $match->minute;
		$group = self::_storyGroup($match, $type, $team, $opponent, $focusPlayer);
		if ($group === '') {
			return false;
		}
		if (self::_isGoalAction($type)) {
			return true;
		}
		if ($minute <= 18 && in_array($group, array('club_series', 'head_to_head', 'club_identity', 'season_context'))) {
			return SimulationHelper::getMagicNumber(1, 100) <= 32;
		}
		if ($minute >= 70 && (int) $importance >= 35) {
			return SimulationHelper::getMagicNumber(1, 100) <= 38;
		}
		if ($focusPlayer && self::_playerHasExactNarrative($focusPlayer)) {
			return SimulationHelper::getMagicNumber(1, 100) <= 34;
		}
		return SimulationHelper::getMagicNumber(1, 100) <= 14;
	}

	public static function buildStoryText(SimulationMatch $match, $actionType, SimulationTeam $team, SimulationTeam $opponent, $focusPlayer = null) {
		self::_ensure($match);
		$group = self::_storyGroup($match, (string) $actionType, $team, $opponent, $focusPlayer);
		if ($group === '' || !self::_canSpeak($match, 'story_' . $group, self::_cooldown($group))) {
			return '';
		}
		$text = self::_textForGroup($match, (string) $actionType, $team, $opponent, $focusPlayer, $group, true);
		if (trim($text) === '') {
			return '';
		}
		self::_remember($match, 'story_' . $group);
		return trim($text);
	}

	public static function buildActionText(SimulationMatch $match, $actionType, SimulationTeam $team, SimulationTeam $opponent, $focusPlayer = null) {
		self::_ensure($match);
		$type = (string) $actionType;
		$group = self::_actionGroup($match, $type, $team, $opponent, $focusPlayer);
		if ($group === '' || !self::_canSpeak($match, 'action_' . $group, self::_cooldown($group) + 4)) {
			return '';
		}
		if (!self::_isGoalAction($type) && SimulationHelper::getMagicNumber(1, 100) > self::_actionChance($match, $type, $group, $focusPlayer)) {
			return '';
		}
		$text = self::_textForGroup($match, $type, $team, $opponent, $focusPlayer, $group, false);
		if (trim($text) === '') {
			return '';
		}
		self::_remember($match, 'action_' . $group);
		return trim($text);
	}

	private static function _ensure(SimulationMatch $match) {
		if (!isset($match->storyLongTermNarrativeMemory) || !is_array($match->storyLongTermNarrativeMemory)) {
			$match->storyLongTermNarrativeMemory = array();
		}
		if (!isset($match->storyLongTermNarrativeMemory['players']) || !is_array($match->storyLongTermNarrativeMemory['players'])) {
			$match->storyLongTermNarrativeMemory['players'] = array();
		}
		if (!isset($match->storyLongTermNarrativeMemory['teams']) || !is_array($match->storyLongTermNarrativeMemory['teams'])) {
			$match->storyLongTermNarrativeMemory['teams'] = array();
		}
		if (!isset($match->storyLongTermNarrativeMemory['match']) || !is_array($match->storyLongTermNarrativeMemory['match'])) {
			$match->storyLongTermNarrativeMemory['match'] = array('started' => 0, 'tags' => array());
		}
		if (!isset($match->storyLongTermNarrativeLastMinuteByGroup) || !is_array($match->storyLongTermNarrativeLastMinuteByGroup)) {
			$match->storyLongTermNarrativeLastMinuteByGroup = array();
		}
	}

	private static function _trackTeam(SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent, $actionType) {
		$key = self::_teamKey($team);
		if (!isset($match->storyLongTermNarrativeMemory['teams'][$key])) {
			$match->storyLongTermNarrativeMemory['teams'][$key] = array(
				'name' => (string) $team->name,
				'goals_for' => (int) $team->getGoals(),
				'goals_against' => (int) $opponent->getGoals(),
				'actions' => 0,
				'shots' => 0,
				'goals_this_match' => 0,
				'tags' => self::_teamNarrativeTags($team, $match),
				'first_lead_minute' => 0,
				'home_fortress_hint' => 0
			);
		}
		$m = $match->storyLongTermNarrativeMemory['teams'][$key];
		$type = (string) $actionType;
		$m['actions'] = (int) $m['actions'] + 1;
		if (strpos($type, 'Torschuss') !== false || self::_isGoalAction($type)) {
			$m['shots'] = (int) $m['shots'] + 1;
		}
		if ((int) $team->getGoals() > (int) $m['goals_for']) {
			$m['goals_this_match'] = (int) $m['goals_this_match'] + 1;
			if ((int) $team->getGoals() > (int) $opponent->getGoals() && (int) $m['first_lead_minute'] < 1) {
				$m['first_lead_minute'] = (int) $match->minute;
			}
		}
		if ((int) $match->minute >= 70 && (int) $opponent->getGoals() === 0 && (int) $team->id === (int) $match->homeTeam->id) {
			$m['home_fortress_hint'] = 1;
		}
		$m['goals_for'] = (int) $team->getGoals();
		$m['goals_against'] = (int) $opponent->getGoals();
		$match->storyLongTermNarrativeMemory['teams'][$key] = $m;
	}

	private static function _trackPlayer(SimulationMatch $match, $player, SimulationTeam $team, SimulationTeam $opponent, $actionType) {
		if (!$player || !isset($player->id)) {
			return;
		}
		$key = (int) $player->id;
		if (!isset($match->storyLongTermNarrativeMemory['players'][$key])) {
			$match->storyLongTermNarrativeMemory['players'][$key] = array(
				'name' => isset($player->name) ? (string) $player->name : '',
				'team' => (string) $team->name,
				'actions' => 0,
				'shots' => 0,
				'goals' => 0,
				'failed' => 0,
				'first_seen_minute' => (int) $match->minute,
				'first_goal_minute' => 0,
				'tags' => self::_playerNarrativeTags($player, $team, $opponent)
			);
		}
		$m = $match->storyLongTermNarrativeMemory['players'][$key];
		$type = (string) $actionType;
		$m['actions'] = (int) $m['actions'] + 1;
		if (strpos($type, 'Torschuss') !== false || self::_isGoalAction($type)) {
			$m['shots'] = (int) $m['shots'] + 1;
		}
		if (strpos($type, 'Pass_daneben') !== false || strpos($type, 'verloren') !== false || strpos($type, 'Fehler') !== false) {
			$m['failed'] = (int) $m['failed'] + 1;
		}
		if (self::_isGoalAction($type)) {
			$m['goals'] = (int) $m['goals'] + 1;
			if ((int) $m['first_goal_minute'] < 1) {
				$m['first_goal_minute'] = (int) $match->minute;
			}
		}
		$match->storyLongTermNarrativeMemory['players'][$key] = $m;
	}

	private static function _storyGroup(SimulationMatch $match, $actionType, SimulationTeam $team, SimulationTeam $opponent, $focusPlayer = null) {
		if ($focusPlayer) {
			$playerGroup = self::_playerGroup($match, $actionType, $team, $opponent, $focusPlayer);
			if ($playerGroup !== '') {
				return $playerGroup;
			}
		}
		if (self::_hasTeamTag($team, array('title_defender', 'promoted_club', 'tradition_club', 'youth_club', 'offensive_club'))) {
			return 'club_identity';
		}
		if (self::_teamMemoryValue($match, $team, 'home_fortress_hint') > 0 || self::_teamField($team, array('homeUnbeatenStreak', 'home_unbeaten_streak'), 0) >= 8) {
			return 'club_series';
		}
		if (self::_teamField($team, array('headToHeadWinlessStreak', 'h2h_winless_streak'), 0) >= 5) {
			return 'head_to_head';
		}
		if (self::_hasStakes($match) || self::_contextImportance($match) >= 65) {
			return 'season_context';
		}
		return '';
	}

	private static function _actionGroup(SimulationMatch $match, $actionType, SimulationTeam $team, SimulationTeam $opponent, $focusPlayer = null) {
		if (!$focusPlayer) {
			if ((int) $match->minute >= 78 && self::_teamMemoryValue($match, $team, 'home_fortress_hint') > 0) {
				return 'club_series';
			}
			return '';
		}
		return self::_playerGroup($match, $actionType, $team, $opponent, $focusPlayer);
	}

	private static function _playerGroup(SimulationMatch $match, $actionType, SimulationTeam $team, SimulationTeam $opponent, $player) {
		$type = (string) $actionType;
		$tags = self::_playerNarrativeTags($player, $team, $opponent);
		if (isset($tags['debut']) && self::_isGoalAction($type)) return 'player_debut';
		if (isset($tags['goal_drought']) && self::_isGoalAction($type)) return 'player_goal_drought';
		if (isset($tags['scoring_streak']) && self::_isGoalAction($type)) return 'player_scoring_streak';
		if (isset($tags['record_hunter']) && self::_isGoalAction($type)) return 'player_record';
		if (isset($tags['ex_club']) && (self::_isGoalAction($type) || (int) $match->minute <= 20)) return 'player_ex_club';
		if (isset($tags['legend']) && ((int) $match->minute <= 25 || self::_isGoalAction($type))) return 'player_legend';
		if (isset($tags['fan_favorite']) && (self::_isGoalAction($type) || (int) $match->minute >= 65)) return 'fan_favorite';
		if (isset($tags['problem_player']) && (strpos($type, 'Karte') !== false || strpos($type, 'Foul') !== false)) return 'problem_player';
		$mem = self::_playerMemory($match, $player);
		if ((int) $mem['actions'] >= 6 && (int) $match->minute >= 55) return 'player_presence';
		if ((int) $mem['failed'] >= 4 && (int) $match->minute >= 55) return 'player_crisis';
		if (isset($player->age) && (int) $player->age <= 18 && (int) $match->minute <= 35) return 'player_young_story';
		if (isset($player->age) && (int) $player->age >= 34 && (int) $match->minute >= 65) return 'player_veteran_story';
		return '';
	}

	private static function _textForGroup(SimulationMatch $match, $actionType, SimulationTeam $team, SimulationTeam $opponent, $player, $group, $isStory) {
		$name = ($player && isset($player->name)) ? (string) $player->name : '';
		switch ($group) {
			case 'player_debut':
				return self::_isGoalAction($actionType)
					? 'Ein Traumdebüt! ' . $name . ' trifft bei einem seiner ersten großen Auftritte und macht diesen Abend sofort unvergesslich.'
					: 'Für ' . $name . ' ist das ein besonderer Abend. Jeder Ballkontakt fühlt sich wie der Beginn eines neuen Kapitels an.';
			case 'player_goal_drought':
				$streak = self::_playerField($player, array('goallessStreak', 'goal_drought_matches', 'matchesWithoutGoal'), 0);
				return 'Endlich! ' . $name . ' wartete' . ($streak >= 3 ? ' seit ' . $streak . ' Spielen' : '') . ' auf diesen Moment. Der Bann ist gebrochen.';
			case 'player_scoring_streak':
				$streak = self::_playerField($player, array('scoringStreak', 'goal_streak_matches'), 0);
				return $name . ' trifft' . ($streak >= 2 ? ' inzwischen im ' . ($streak + 1) . '. Pflichtspiel in Folge' : ' erneut') . '. Diese Serie wird langsam zu einer eigenen Geschichte.';
			case 'player_record':
				$left = self::_playerField($player, array('recordGoalsRemaining', 'goalsToClubRecord'), -1);
				if ($left === 0 || $left === '0') {
					return 'Geschafft! ' . $name . ' schreibt Vereinsgeschichte und erreicht eine Marke, über die man noch lange sprechen wird.';
				}
				return 'Die Rekordjagd von ' . $name . ' begleitet inzwischen jede Offensivaktion. Jeder Abschluss kann historisch werden.';
			case 'player_ex_club':
				return self::_isGoalAction($actionType)
					? 'Ausgerechnet gegen den ehemaligen Verein trifft ' . $name . '. Solche Geschichten schreibt nur der Fußball.'
					: 'Für ' . $name . ' ist dieses Spiel mehr als ein gewöhnlicher Einsatz. Gegen den ehemaligen Verein ist jeder Ballkontakt besonders.';
			case 'player_legend':
				return 'Kaum ein Spieler hat diesen Verein so geprägt wie ' . $name . '. Auch heute übernimmt der Routinier wieder Verantwortung.';
			case 'fan_favorite':
				return self::_isGoalAction($actionType)
					? 'Das Stadion feiert seinen Publikumsliebling. Bei ' . $name . ' wird jeder Treffer noch einmal lauter bejubelt.'
					: 'Die Fans reagieren auf jede Aktion von ' . $name . ' besonders laut. Man spürt, welche Verbindung hier gewachsen ist.';
			case 'problem_player':
				return 'Der Schiedsrichter hat ' . $name . ' heute besonders im Blick. Seine Vorgeschichte macht jeden harten Zweikampf etwas brisanter.';
			case 'player_presence':
				return $name . ' ist heute immer wieder im Zentrum der Szenen. Dieses Spiel bekommt zunehmend seine Handschrift.';
			case 'player_crisis':
				return $name . ' wirkt heute nicht frei im Kopf. Schon mehrere kleine Fehler ziehen sich wie ein roter Faden durch seine Partie.';
			case 'player_young_story':
				return 'Für den jungen ' . $name . ' ist jede Szene wertvoll. Man merkt, wie groß diese Bühne für ihn noch ist.';
			case 'player_veteran_story':
				return 'Die Erfahrung von ' . $name . ' wird in dieser Phase wichtig. Genau solche Minuten gehören den Spielern, die schon alles erlebt haben.';
			case 'club_identity':
				return self::_clubIdentityText($team, $match);
			case 'club_series':
				return 'In diesem Stadion wächst gerade wieder dieses Gefühl, dass es für jeden Gegner schwer wird, hier etwas mitzunehmen.';
			case 'head_to_head':
				$streak = self::_teamField($team, array('headToHeadWinlessStreak', 'h2h_winless_streak'), 0);
				return 'Seit ' . $streak . ' direkten Duellen wartet ' . $team->name . ' auf einen Sieg gegen ' . $opponent->name . '. Heute könnte diese Serie endlich enden.';
			case 'season_context':
				return self::_seasonContextText($match, $team, $opponent);
		}
		return '';
	}

	private static function _clubIdentityText(SimulationTeam $team, SimulationMatch $match) {
		$tags = self::_teamNarrativeTags($team, $match);
		if (isset($tags['title_defender'])) return 'Als Titelverteidiger steht ' . $team->name . ' heute besonders im Fokus. Jede Phase wird an diesem Anspruch gemessen.';
		if (isset($tags['promoted_club'])) return 'Der Aufsteiger schreibt weiter an seiner Geschichte. ' . $team->name . ' will auch heute zeigen, dass dieser Platz verdient ist.';
		if (isset($tags['youth_club'])) return $team->name . ' bleibt seiner Linie treu. Wieder tragen junge Spieler Verantwortung in einem wichtigen Spiel.';
		if (isset($tags['offensive_club'])) return $team->name . ' steht für mutigen Fußball. Auch heute sucht die Mannschaft früh den Weg nach vorne.';
		return $team->name . ' bringt viel Vereinsgeschichte in diese Partie. Man spürt, dass hier mehr zählt als nur die nächsten 90 Minuten.';
	}

	private static function _seasonContextText(SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent) {
		if (!empty($match->stakesTitleRace)) {
			return 'Diese Partie ist Teil eines größeren Rennens. Für ' . $team->name . ' kann heute jeder gelungene Angriff im Titelkampf Gewicht bekommen.';
		}
		if (!empty($match->stakesRelegationRace)) {
			return 'Im Abstiegskampf wird jede Szene größer. ' . $team->name . ' weiß, dass ein einzelner Moment die Stimmung der ganzen Saison drehen kann.';
		}
		if (!empty($match->stakesPromotionRace)) {
			return 'Der Aufstiegstraum hängt an solchen Spielen. ' . $team->name . ' braucht genau diese Entschlossenheit.';
		}
		if (!empty($match->cupName)) {
			return 'Pokalabende leben von solchen Geschichten. Für ' . $team->name . ' kann heute ein neues Kapitel entstehen.';
		}
		return 'Dieses Spiel wirkt wie ein weiterer Baustein einer langen Saison. Jede Aktion zahlt auf die Geschichte beider Vereine ein.';
	}

	private static function _playerNarrativeTags($player, SimulationTeam $team, SimulationTeam $opponent) {
		$tags = array();
		$raw = self::_field($player, array('careerNarrative', 'narrativeTags', 'narrative_tags'), array());
		if (is_string($raw)) {
			foreach (preg_split('/[,|; ]+/', $raw) as $tag) {
				$tag = trim($tag);
				if ($tag !== '') $tags[$tag] = true;
			}
		} elseif (is_array($raw)) {
			foreach ($raw as $tag => $value) {
				if (is_int($tag)) $tags[(string) $value] = true;
				elseif (!empty($value)) $tags[(string) $tag] = true;
			}
		}
		if (self::_playerField($player, array('isDebut', 'debut'), 0)) $tags['debut'] = true;
		if (self::_playerField($player, array('isCaptain', 'captain'), 0)) $tags['captain'] = true;
		if (self::_playerField($player, array('isFanFavorite', 'fan_favorite'), 0)) $tags['fan_favorite'] = true;
		if (self::_playerField($player, array('isExClubOpponent', 'ex_club_opponent'), 0)) $tags['ex_club'] = true;
		if (self::_playerField($player, array('goallessStreak', 'goal_drought_matches', 'matchesWithoutGoal'), 0) >= 5) $tags['goal_drought'] = true;
		if (self::_playerField($player, array('scoringStreak', 'goal_streak_matches'), 0) >= 3) $tags['scoring_streak'] = true;
		if (self::_playerField($player, array('matchesForClub', 'clubAppearances'), 0) >= 350) $tags['legend'] = true;
		if (self::_playerField($player, array('recordGoalsRemaining', 'goalsToClubRecord'), 999) <= 2) $tags['record_hunter'] = true;
		if (self::_playerField($player, array('cardsSeason', 'seasonCards'), 0) >= 8) $tags['problem_player'] = true;
		if (isset($player->confidenceEffective) && (int) $player->confidenceEffective >= 88) $tags['fan_favorite'] = true;
		return $tags;
	}

	private static function _teamNarrativeTags(SimulationTeam $team, $match = null) {
		$tags = array();
		$raw = self::_field($team, array('clubNarrative', 'narrativeTags', 'narrative_tags'), array());
		if (is_string($raw)) {
			foreach (preg_split('/[,|; ]+/', $raw) as $tag) {
				$tag = trim($tag);
				if ($tag !== '') $tags[$tag] = true;
			}
		} elseif (is_array($raw)) {
			foreach ($raw as $tag => $value) {
				if (is_int($tag)) $tags[(string) $value] = true;
				elseif (!empty($value)) $tags[(string) $tag] = true;
			}
		}
		if (self::_teamField($team, array('isTitleDefender', 'title_defender'), 0)) $tags['title_defender'] = true;
		if (self::_teamField($team, array('isPromotedClub', 'promoted_club'), 0)) $tags['promoted_club'] = true;
		if (self::_teamField($team, array('isRelegationCandidate', 'relegation_candidate'), 0)) $tags['relegation_candidate'] = true;
		$philosophy = strtolower((string) self::_field($team, array('clubPhilosophy', 'club_philosophy'), ''));
		if ($philosophy === 'jugendverein' || $philosophy === 'youth') $tags['youth_club'] = true;
		if ($philosophy === 'offensivverein' || $philosophy === 'offensive') $tags['offensive_club'] = true;
		if ($philosophy === 'traditionsverein' || $philosophy === 'tradition') $tags['tradition_club'] = true;
		return $tags;
	}

	private static function _playerHasExactNarrative($player) {
		return self::_playerField($player, array('isDebut', 'debut', 'isExClubOpponent', 'ex_club_opponent', 'goallessStreak', 'scoringStreak', 'matchesForClub', 'recordGoalsRemaining'), null) !== null
			|| self::_field($player, array('careerNarrative', 'narrativeTags', 'narrative_tags'), null) !== null;
	}

	private static function _hasTeamTag(SimulationTeam $team, array $tags) {
		$teamTags = self::_teamNarrativeTags($team, null);
		foreach ($tags as $tag) {
			if (isset($teamTags[$tag])) return true;
		}
		return false;
	}

	private static function _teamMemoryValue(SimulationMatch $match, SimulationTeam $team, $field) {
		$key = self::_teamKey($team);
		return isset($match->storyLongTermNarrativeMemory['teams'][$key][$field]) ? $match->storyLongTermNarrativeMemory['teams'][$key][$field] : 0;
	}

	private static function _playerMemory(SimulationMatch $match, $player) {
		$key = ($player && isset($player->id)) ? (int) $player->id : 0;
		if ($key && isset($match->storyLongTermNarrativeMemory['players'][$key])) {
			return $match->storyLongTermNarrativeMemory['players'][$key];
		}
		return array('actions' => 0, 'failed' => 0, 'shots' => 0, 'goals' => 0);
	}

	private static function _actionChance(SimulationMatch $match, $actionType, $group, $player) {
		if (self::_isGoalAction($actionType)) return 100;
		if (in_array($group, array('player_goal_drought', 'player_scoring_streak', 'player_record', 'player_ex_club'))) return 48;
		if ((int) $match->minute >= 75) return 26;
		return 16;
	}

	private static function _cooldown($group) {
		if (in_array($group, array('player_debut', 'player_goal_drought', 'player_record', 'head_to_head'))) return 30;
		if (in_array($group, array('club_identity', 'club_series', 'season_context'))) return 18;
		return 12;
	}

	private static function _canSpeak(SimulationMatch $match, $group, $cooldown) {
		$last = isset($match->storyLongTermNarrativeLastMinuteByGroup[$group]) ? (int) $match->storyLongTermNarrativeLastMinuteByGroup[$group] : -99;
		return ((int) $match->minute - $last) >= (int) $cooldown;
	}

	private static function _remember(SimulationMatch $match, $group) {
		$match->storyLongTermNarrativeLastMinuteByGroup[$group] = (int) $match->minute;
	}

	private static function _playerField($player, array $names, $default = null) {
		return self::_field($player, $names, $default);
	}

	private static function _teamField($team, array $names, $default = null) {
		return self::_field($team, $names, $default);
	}

	private static function _field($object, array $names, $default = null) {
		if (!$object) return $default;
		foreach ($names as $name) {
			if (is_object($object) && isset($object->$name)) {
				return $object->$name;
			}
			if (is_array($object) && isset($object[$name])) {
				return $object[$name];
			}
		}
		return $default;
	}

	private static function _teamKey(SimulationTeam $team) {
		return 'team_' . (int) $team->id;
	}

	private static function _opponentFor(SimulationMatch $match, SimulationTeam $team) {
		if ((int) $team->id === (int) $match->homeTeam->id) {
			return $match->guestTeam;
		}
		if ((int) $team->id === (int) $match->guestTeam->id) {
			return $match->homeTeam;
		}
		return null;
	}

	private static function _contextImportance(SimulationMatch $match) {
		$score = 35;
		if (!empty($match->cupName)) $score += 18;
		if (!empty($match->penaltyShootingEnabled)) $score += 12;
		if (!empty($match->stakesTitleRace)) $score += 26;
		if (!empty($match->stakesPromotionRace)) $score += 22;
		if (!empty($match->stakesRelegationRace)) $score += 24;
		return max(0, min(100, $score));
	}

	private static function _hasStakes(SimulationMatch $match) {
		return !empty($match->stakesTitleRace) || !empty($match->stakesPromotionRace) || !empty($match->stakesRelegationRace) || !empty($match->cupName);
	}

	private static function _isGoalAction($actionType) {
		$type = (string) $actionType;
		return $type === 'Tor'
			|| strpos($type, 'Tor_') === 0
			|| strpos($type, 'Eigentor') !== false
			|| $type === 'Elfmeter_erfolg'
			|| $type === 'Freistoss_treffer';
	}
}
