<?php

/**
 * Kabinen-Interviews fürs Newsmagazin: Hierarchie-Stufe, Szenarien, Platzhalter, strukturierte Effekte.
 *
 * Effekte werden auf spieler.w_zufriedenheit (ggf. w_frische) abgebildet; „Trainervertrauen“ als Kader-Nudge.
 */
class TeamHierarchyMagazineService {

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private static function quoteDefinitions() {
		return array(
			// —— Führung / Star / Kapitän (prefer_captain) ——
			array(
				'type' => 'krise_unzufriedenheit',
				'speaker' => 'leadership',
				'prefer_captain' => true,
				'scenarios' => array('crisis'),
				'weight' => 10,
				'label' => 'Krise',
				'quote_tpl' => '„Wir sind nicht glücklich mit der aktuellen Situation. So wie wir aktuell auftreten, wird es schwer, unsere Ziele zu erreichen.“',
				'effects' => array('morale_squad_pct' => -5.0, 'media_pressure' => true),
				'effect_text' => 'Moral Kader ca. -5 %; Druck auf Trainer und Team; Medien: „Krise im Verein“.',
			),
			array(
				'type' => 'kritik_team',
				'speaker' => 'leadership',
				'prefer_captain' => true,
				'scenarios' => array('tension', 'crisis'),
				'weight' => 8,
				'label' => 'Selbstkritik',
				'quote_tpl' => '„Einige Dinge laufen intern nicht so, wie sie sollten. Bei {team} müssen wir uns als Mannschaft hinterfragen.“',
				'effects' => array('chem_squad_pts' => -3),
				'effect_text' => 'Teamchemie ca. -3; Konfliktchance steigt; Hierarchie-Spannung.',
			),
			array(
				'type' => 'rueckhalt_trainer',
				'speaker' => 'leadership',
				'prefer_captain' => true,
				'scenarios' => array('positive', 'glow', 'balanced'),
				'weight' => 7,
				'label' => 'Rückhalt',
				'quote_tpl' => '„{trainer} macht einen guten Job. Wir Spieler stehen in der Verantwortung, nicht er.“',
				'effects' => array('trainer_trust_squad_pts' => 3, 'morale_squad_pct' => 3.0),
				'effect_text' => 'Trainer-Vertrauen (Kader) +; Moral Kader ca. +3 %; Medien beruhigen sich.',
			),
			array(
				'type' => 'titelkampf',
				'speaker' => 'leadership',
				'prefer_captain' => true,
				'scenarios' => array('title_chase'),
				'weight' => 9,
				'label' => 'Titelambition',
				'quote_tpl' => '„Wir haben die Qualität, ganz oben zu stehen. Jetzt müssen wir es nur konstant zeigen – für {team}.“',
				'effects' => array('morale_speaker_pct' => 5.0, 'morale_squad_pct' => 2.0),
				'effect_text' => 'Motivation +; Erwartungsdruck steigt.',
			),
			// —— Sehr einflussreich (Kerngruppe) ——
			array(
				'type' => 'unzufrieden_rolle',
				'speaker' => 'core',
				'scenarios' => array('tension', 'balanced'),
				'weight' => 8,
				'label' => 'Rolle',
				'quote_tpl' => '„Natürlich will ich mehr spielen. Jeder hier möchte auf dem Platz stehen – auch ich, {sp1}.“',
				'effects' => array('morale_speaker_pct' => -10.0),
				'effect_text' => 'Eigene Moral stark -; Wechsel-Gerüchte; Konkurrenzdruck im Team.',
			),
			array(
				'type' => 'team_zusammenhalt',
				'speaker' => 'core',
				'scenarios' => array('positive', 'glow'),
				'weight' => 8,
				'label' => 'Zusammenhalt',
				'quote_tpl' => '„Wir stehen als Team zusammen – egal was von außen an {team} herangetragen wird.“',
				'effects' => array('chem_squad_pts' => 5),
				'effect_text' => 'Teamchemie +; negative Effekte werden abgeschwächt.',
			),
			array(
				'type' => 'neutral_analytisch',
				'speaker' => 'core',
				'scenarios' => array('balanced', 'positive'),
				'weight' => 5,
				'label' => 'Analyse',
				'quote_tpl' => '„Wir haben gute Ansätze, aber es fehlt noch an Konstanz. Das sieht man bei {team} jede Woche.“',
				'effects' => array(),
				'effect_text' => 'Kein großer Spiel-Effekt; Medienbericht eher sachlich.',
			),
			// —— Einflussreich ——
			array(
				'type' => 'frust_niederlage',
				'speaker' => 'influential',
				'scenarios' => array('last_loss'),
				'weight' => 10,
				'label' => 'Nach dem Spiel',
				'quote_tpl' => '„So dürfen wir uns nicht präsentieren. Das reicht einfach nicht – weder für {team} noch für unsere Fans.“',
				'effects' => array('morale_squad_pct' => -3.0, 'chem_squad_pts' => -2),
				'effect_text' => 'Moral Kader -; Druck steigt leicht.',
			),
			array(
				'type' => 'kampfansage',
				'speaker' => 'influential',
				'scenarios' => array('last_loss', 'tension'),
				'weight' => 7,
				'label' => 'Kampfansage',
				'quote_tpl' => '„Wir werden zurückkommen – darauf kann sich jeder bei {team} verlassen.“',
				'effects' => array('morale_speaker_pct' => 4.0, 'chem_squad_pts' => 2),
				'effect_text' => 'Motivation +; Fanvertrauen (Stimmung) steigt leicht.',
			),
			array(
				'type' => 'wechsel_geruecht',
				'speaker' => 'influential',
				'scenarios' => array('tension', 'balanced'),
				'weight' => 6,
				'label' => 'Zukunft offen',
				'quote_tpl' => '„Ich konzentriere mich auf meine Leistung. Was danach passiert, wird man sehen – auch bei {team}.“',
				'effects' => array('chem_squad_pts' => -1),
				'effect_text' => 'Transfer-Gerüchte +++; leichte Unruhe im Verein.',
			),
			// —— Rotation / Kern (Bank) ——
			array(
				'type' => 'zufrieden_rotation',
				'speaker' => 'rotation',
				'scenarios' => array('balanced', 'positive'),
				'weight' => 7,
				'label' => 'Teamgeist',
				'quote_tpl' => '„Ich gebe im Training alles und versuche, {team} zu helfen, wenn ich gebraucht werde.“',
				'effects' => array(),
				'effect_text' => 'Kein messbarer Negativ-Effekt; Stabilität im Kader.',
			),
			array(
				'type' => 'ueberraschungsspieler',
				'speaker' => 'rotation',
				'scenarios' => array('last_win', 'positive'),
				'weight' => 7,
				'label' => 'Chance genutzt',
				'quote_tpl' => '„Ich freue mich über meine Chance und will sie für {team} nutzen.“',
				'effects' => array('fresh_speaker_pts' => 2, 'morale_speaker_pct' => 2.0),
				'effect_text' => 'Eigene Form leicht +; kleine Fan-Sympathie.',
			),
			// —— Konflikte ——
			array(
				'type' => 'konflikt_spieler_spieler',
				'speaker' => 'influential',
				'scenarios' => array('power', 'crisis'),
				'weight' => 6,
				'label' => 'Klartext',
				'quote_tpl' => '„Nicht jeder zieht hier zu 100 % mit. Das muss sich ändern – sonst wird es für {team} eng.“',
				'effects' => array('chem_squad_pts' => -8),
				'effect_text' => 'Teamchemie stark -; Konflikt-Event möglich.',
			),
			array(
				'type' => 'konflikt_trainer',
				'speaker' => 'core',
				'scenarios' => array('crisis', 'tension'),
				'weight' => 5,
				'label' => 'Kritik an Entscheidungen',
				'quote_tpl' => '„Manche Entscheidungen sind schwer nachzuvollziehen. Wir müssen mit {trainer} darüber ins Gespräch kommen.“',
				'effects' => array('trainer_trust_squad_pts' => -4, 'morale_squad_pct' => -2.0),
				'effect_text' => 'Trainervertrauen (Kader) -; Eskalationsrisiko in den Medien.',
			),
			array(
				'type' => 'fuehrung_eskalation',
				'speaker' => 'leadership',
				'prefer_captain' => true,
				'scenarios' => array('crisis'),
				'weight' => 6,
				'label' => 'Eskalation',
				'quote_tpl' => '„So kann es nicht weitergehen. Wir brauchen Veränderungen – und zwar schnell, bei {team}.“',
				'effects' => array('morale_squad_pct' => -10.0, 'chem_squad_pts' => -4),
				'effect_text' => 'Große Krise: Moral Kader stark -; Vorstand/Medien können reagieren.',
			),
			// —— Positive Highlights ——
			array(
				'type' => 'siegesserie_stimmung',
				'speaker' => 'core',
				'scenarios' => array('last_win', 'positive'),
				'weight' => 8,
				'label' => 'Flow',
				'quote_tpl' => '„Wir sind aktuell in einem Flow. Jeder bei {team} weiß, was er zu tun hat.“',
				'effects' => array('chem_squad_pts' => 6, 'morale_squad_pct' => 3.0),
				'effect_text' => 'Teamchemie +; möglicher Formboost.',
			),
			array(
				'type' => 'derbysieg',
				'speaker' => 'leadership',
				'prefer_captain' => true,
				'scenarios' => array('derby_win'),
				'weight' => 12,
				'label' => 'Derbysieg',
				'quote_tpl' => '„Für die Fans – das war heute für euch! {team} hat alles gegeben.“',
				'effects' => array('morale_squad_pct' => 5.0, 'chem_squad_pts' => 4),
				'effect_text' => 'Fanbindung +; Stimmung im Verein sehr gut.',
			),
			array(
				'type' => 'aufstieg_erfolg',
				'speaker' => 'leadership',
				'prefer_captain' => true,
				'scenarios' => array('success_highlight'),
				'weight' => 5,
				'label' => 'Erfolg',
				'quote_tpl' => '„Das ist das Ergebnis harter Arbeit. {team} hat sich das verdient.“',
				'effects' => array('morale_squad_pct' => 6.0, 'chem_squad_pts' => 5),
				'effect_text' => 'Vereinsimage +; Sponsoren-/Medien-Story möglich.',
			),
			// —— Macht / Derby (ergänzend) ——
			array(
				'type' => 'derby_emotion',
				'speaker' => 'leadership',
				'prefer_captain' => true,
				'scenarios' => array('derby'),
				'weight' => 6,
				'label' => 'Topspiel',
				'quote_tpl' => '„In solchen Spielen zeigt sich, wer wirklich Verantwortung für {team} übernimmt.“',
				'effects' => array('morale_speaker_pct' => 3.0),
				'effect_text' => 'Fokus auf Führung; Team kann gepusht werden.',
			),
			array(
				'type' => 'machtkampf',
				'speaker' => 'leadership',
				'scenarios' => array('power'),
				'weight' => 5,
				'label' => 'Machtlinien',
				'quote_tpl' => '„Natürlich gibt es unterschiedliche Meinungen. Aber am Ende muss klar sein, wer bei {team} vorangeht.“',
				'effects' => array('chem_squad_pts' => -3),
				'effect_text' => 'Hierarchie-Konflikt; Team kann auseinanderdriften.',
			),
			array(
				'type' => 'fuehrung_responsibility_classic',
				'speaker' => 'leadership',
				'scenarios' => array('crisis', 'tension', 'balanced'),
				'weight' => 4,
				'label' => 'Einheit',
				'quote_tpl' => '„{sp1} oder nicht – wir müssen als Mannschaft auftreten. Das gilt für {team} in jeder Woche.“',
				'effects' => array('chem_squad_pts' => 2, 'morale_squad_pct' => 1.0),
				'effect_text' => 'Teamchemie leicht +; Stabilisierung.',
			),
		);
	}

	private static function getClubTrainerLabel(DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return 'Der Trainer';
		}
		$sql = 'SELECT U.nick, U.name FROM verein V LEFT JOIN user U ON V.user_id = U.id WHERE V.id = ' . $teamId . ' LIMIT 1';
		$res = @$db->connection->query($sql);
		$row = $res ? $res->fetch_assoc() : null;
		if ($res) {
			$res->free();
		}
		if (!$row) {
			return 'Der Trainer';
		}
		$name = trim((string) (isset($row['name']) ? $row['name'] : ''));
		$nick = trim((string) (isset($row['nick']) ? $row['nick'] : ''));
		if ($name !== '') {
			return $name;
		}
		if ($nick !== '') {
			return $nick;
		}
		return 'Der Trainer';
	}

	/**
	 * @param array<int,array<string,mixed>> $matches Spieltags-Ergebnisse (Liga)
	 * @return array{last_win:bool,last_loss:bool,derby_win:bool}
	 */
	public static function analyzeTeamMatchdayForm(array $matches, $clubName) {
		$clubName = trim((string) $clubName);
		$out = array('last_win' => false, 'last_loss' => false, 'derby_win' => false);
		if ($clubName === '') {
			return $out;
		}
		foreach ($matches as $m) {
			$h = isset($m['home_name']) ? trim((string) $m['home_name']) : '';
			$g = isset($m['guest_name']) ? trim((string) $m['guest_name']) : '';
			if ($h !== $clubName && $g !== $clubName) {
				continue;
			}
			$hg = (int) (isset($m['home_goals']) ? $m['home_goals'] : 0);
			$gg = (int) (isset($m['guest_goals']) ? $m['guest_goals'] : 0);
			$isDerby = self::isLikelyLocalDerby($h, $g);
			if ($h === $clubName) {
				if ($hg > $gg) {
					$out['last_win'] = true;
					if ($isDerby) {
						$out['derby_win'] = true;
					}
				} elseif ($hg < $gg) {
					$out['last_loss'] = true;
				}
			} else {
				if ($gg > $hg) {
					$out['last_win'] = true;
					if ($isDerby) {
						$out['derby_win'] = true;
					}
				} elseif ($gg < $hg) {
					$out['last_loss'] = true;
				}
			}
			break;
		}
		return $out;
	}

	public static function isLikelyLocalDerby($homeName, $guestName) {
		$t1 = self::extractPlaceToken($homeName);
		$t2 = self::extractPlaceToken($guestName);
		return strlen($t1) > 3 && $t1 === $t2;
	}

	private static function extractPlaceToken($name) {
		$name = trim(preg_replace('/\s+/', ' ', (string) $name));
		if ($name === '') {
			return '';
		}
		$parts = preg_split('/\s+/', $name);
		$best = '';
		foreach ($parts as $p) {
			$p = trim($p, ".,\"'„“");
			if (strlen($p) > strlen($best) && strlen($p) > 3 && !preg_match('/^\d+$/', $p)) {
				$best = $p;
			}
		}
		return strtolower($best);
	}

	public static function teamHasLikelyDerbyNext(WebSoccer $websoccer, DbConnection $db, $teamId, array $nextMatches) {
		$teamId = (int) $teamId;
		if ($teamId < 1 || !count($nextMatches)) {
			return false;
		}
		$team = TeamsDataService::getTeamSummaryById($websoccer, $db, $teamId);
		$myName = isset($team['team_name']) ? (string) $team['team_name'] : '';
		if ($myName === '') {
			return false;
		}
		foreach ($nextMatches as $m) {
			$h = isset($m['home_name']) ? (string) $m['home_name'] : '';
			$g = isset($m['guest_name']) ? (string) $m['guest_name'] : '';
			if ($h === '' || $g === '') {
				continue;
			}
			if (self::isLikelyLocalDerby($h, $g) && ($h === $myName || $g === $myName)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param array<string,bool> $form analyzeTeamMatchdayForm
	 * @return array<string,bool>
	 */
	public static function resolveScenarios(array $h, $hasDerbyNext, $powerRoll, $titleRoll, array $form) {
		$avg = (float) (isset($h['hierarchy_avg_morale']) ? $h['hierarchy_avg_morale'] : 50.0);
		$bad = 0;
		$warn = 0;
		foreach (isset($h['hierarchy_alerts']) ? $h['hierarchy_alerts'] : array() as $a) {
			if (!isset($a['severity'])) {
				continue;
			}
			if ($a['severity'] === 'bad') {
				$bad++;
			} elseif ($a['severity'] === 'warn') {
				$warn++;
			}
		}
		$crisis = ($avg < 54.0 || $bad > 0);
		$tension = ($avg < 62.0 || $bad > 0 || $warn > 0);
		$positive = ($avg >= 68.0 && $bad < 1);
		$glow = ($avg >= 74.0 && $bad < 1);
		$balanced = !$crisis && !$glow;
		$hidden = isset($h['hierarchy_hidden_boss']) ? $h['hierarchy_hidden_boss'] : null;
		$power = ($hidden !== null && ($tension || $powerRoll < 0.22));
		$title_chase = ($glow || ($positive && $avg >= 70.0)) && ($titleRoll < 0.38);
		$success_highlight = ($form['last_win'] && $glow && $titleRoll > 0.6);

		return array(
			'crisis' => $crisis,
			'tension' => $tension,
			'balanced' => $balanced,
			'positive' => $positive,
			'glow' => $glow,
			'derby' => (bool) $hasDerbyNext,
			'power' => $power,
			'title_chase' => $title_chase,
			'last_win' => !empty($form['last_win']),
			'last_loss' => !empty($form['last_loss']),
			'derby_win' => !empty($form['derby_win']),
			'success_highlight' => $success_highlight,
		);
	}

	private static function tierListForSpeaker($speaker, array $h) {
		$key = 'hierarchy_tier_leadership';
		if ($speaker === 'core') {
			$key = 'hierarchy_tier_very';
		} elseif ($speaker === 'influential') {
			$key = 'hierarchy_tier_influential';
		} elseif ($speaker === 'rotation') {
			$key = 'hierarchy_tier_other';
		}
		return isset($h[$key]) && is_array($h[$key]) ? $h[$key] : array();
	}

	private static function pickSpeakerPlayer(array $tierPlayers, $preferCaptain) {
		if (!count($tierPlayers)) {
			return null;
		}
		if ($preferCaptain) {
			$caps = array();
			foreach ($tierPlayers as $p) {
				if (!empty($p['h_is_captain'])) {
					$caps[] = $p;
				}
			}
			if (count($caps)) {
				return $caps[array_rand($caps)];
			}
		}
		return $tierPlayers[array_rand($tierPlayers)];
	}

	private static function pickPlayerName(array $row) {
		$pseudo = trim((string) (isset($row['pseudonym']) ? $row['pseudonym'] : ''));
		$first = (string) (isset($row['firstname']) ? $row['firstname'] : '');
		$last = (string) (isset($row['lastname']) ? $row['lastname'] : '');
		$full = trim($first . ' ' . $last);
		if ($pseudo !== '') {
			return $pseudo;
		}
		return $full !== '' ? $full : 'Ein Spieler';
	}

	private static function renderQuoteTemplate($tpl, array $vars) {
		$out = (string) $tpl;
		foreach ($vars as $k => $v) {
			$out = str_replace('{' . $k . '}', $v, $out);
		}
		return $out;
	}

	/**
	 * Wendet Effekte auf den Kader / Sprecher an (Zufriedenheit, optional Frische).
	 *
	 * @param array<string,mixed> $effects
	 */
	public static function applyInterviewEffects(DbConnection $db, $teamId, $speakerId, array $effects) {
		$teamId = (int) $teamId;
		$speakerId = (int) $speakerId;
		if ($teamId < 1) {
			return;
		}
		$whereTeam = 'verein_id = ' . $teamId . " AND status = '1'";

		if (isset($effects['morale_squad_pct']) && (float) $effects['morale_squad_pct'] != 0.0) {
			$p = (float) $effects['morale_squad_pct'];
			$f = 1.0 + ($p / 100.0);
			$sql = 'UPDATE spieler SET w_zufriedenheit = GREATEST(1, LEAST(99, ROUND(w_zufriedenheit * (' . $f . ')))) WHERE ' . $whereTeam;
			@$db->connection->query($sql);
		}
		if (isset($effects['chem_squad_pts']) && (int) $effects['chem_squad_pts'] !== 0) {
			$d = (int) $effects['chem_squad_pts'];
			$sql = 'UPDATE spieler SET w_zufriedenheit = GREATEST(1, LEAST(99, w_zufriedenheit + (' . $d . '))) WHERE ' . $whereTeam;
			@$db->connection->query($sql);
		}
		if (isset($effects['trainer_trust_squad_pts']) && (int) $effects['trainer_trust_squad_pts'] !== 0) {
			$d = (int) $effects['trainer_trust_squad_pts'];
			$sql = 'UPDATE spieler SET w_zufriedenheit = GREATEST(1, LEAST(99, w_zufriedenheit + (' . $d . '))) WHERE ' . $whereTeam;
			@$db->connection->query($sql);
		}
		if ($speakerId > 0) {
			if (isset($effects['morale_speaker_pct']) && (float) $effects['morale_speaker_pct'] != 0.0) {
				$p = (float) $effects['morale_speaker_pct'];
				$f = 1.0 + ($p / 100.0);
				$sql = 'UPDATE spieler SET w_zufriedenheit = GREATEST(1, LEAST(99, ROUND(w_zufriedenheit * (' . $f . ')))) WHERE id = ' . $speakerId . " AND status = '1'";
				@$db->connection->query($sql);
			}
			if (isset($effects['fresh_speaker_pts']) && (int) $effects['fresh_speaker_pts'] !== 0) {
				$d = (int) $effects['fresh_speaker_pts'];
				$sql = 'UPDATE spieler SET w_frische = GREATEST(1, LEAST(99, w_frische + (' . $d . '))) WHERE id = ' . $speakerId . " AND status = '1'";
				@$db->connection->query($sql);
			}
		}
	}

	private static function pickWeightedQuote(array $candidates) {
		$w = 0;
		foreach ($candidates as $c) {
			$w += (int) (isset($c['weight']) ? $c['weight'] : 1);
		}
		if ($w < 1) {
			return null;
		}
		$r = mt_rand(1, $w);
		$acc = 0;
		foreach ($candidates as $c) {
			$acc += (int) (isset($c['weight']) ? $c['weight'] : 1);
			if ($r <= $acc) {
				return $c;
			}
		}
		return $candidates[count($candidates) - 1];
	}

	private static function hierarchyLabelDe($speakerTier) {
		$map = array(
			'leadership' => 'führungsspieler',
			'core' => 'kerngruppe',
			'influential' => 'einflussreich',
			'rotation' => 'rotation',
		);
		return isset($map[$speakerTier]) ? $map[$speakerTier] : 'profis';
	}

	/**
	 * @param array<int,array<string,mixed>> $nextMatches
	 * @param array<int,array<string,mixed>> $lastMatchdayMatches
	 * @return array{}|array{category:string,title:string,body:string}
	 */
	public static function buildVoiceArticle(WebSoccer $websoccer, DbConnection $db, $ligaId, array $nextMatches, array $lastMatchdayMatches = array()) {
		if (!class_exists('TeamHierarchyService') || !class_exists('PlayersDataService') || !class_exists('TeamsDataService')) {
			return array();
		}
		$ligaId = (int) $ligaId;
		if ($ligaId < 1) {
			return array();
		}
		$ids = array();
		$sql = "SELECT id FROM verein WHERE liga_id = " . $ligaId . " AND status = 1
			AND COALESCE(team_type, 'first') = 'first' AND COALESCE(is_reserve, 0) = 0";
		$res = @$db->connection->query($sql);
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$ids[] = (int) $row['id'];
			}
			$res->free();
		}
		shuffle($ids);
		$quotes = self::quoteDefinitions();
		foreach (array_slice($ids, 0, 12) as $tid) {
			$players = PlayersDataService::getPlayersOfTeamById($websoccer, $db, $tid);
			if (count($players) < 8) {
				continue;
			}
			$captainId = TeamsDataService::getTeamCaptainIdOfTeam($websoccer, $db, $tid);
			$h = TeamHierarchyService::buildHierarchy($websoccer, $db, $players, $captainId, '', '');
			$sum = TeamsDataService::getTeamSummaryById($websoccer, $db, $tid);
			$club = isset($sum['team_name']) ? (string) $sum['team_name'] : ('Verein #' . $tid);
			$form = self::analyzeTeamMatchdayForm($lastMatchdayMatches, $club);
			$hasDerby = self::teamHasLikelyDerbyNext($websoccer, $db, $tid, $nextMatches);
			$scenarios = self::resolveScenarios($h, $hasDerby, mt_rand() / mt_getrandmax(), mt_rand() / mt_getrandmax(), $form);

			$candidates = array();
			foreach ($quotes as $q) {
				$sp = isset($q['speaker']) ? (string) $q['speaker'] : 'influential';
				$tierPlayers = self::tierListForSpeaker($sp, $h);
				if (count($tierPlayers) < 1) {
					continue;
				}
				$prefCap = !empty($q['prefer_captain']);
				if ($prefCap) {
					$hasCap = false;
					foreach ($tierPlayers as $tp) {
						if (!empty($tp['h_is_captain'])) {
							$hasCap = true;
							break;
						}
					}
					if (!$hasCap) {
						continue;
					}
				}
				$ok = false;
				foreach (isset($q['scenarios']) ? $q['scenarios'] : array() as $tag) {
					if (!empty($scenarios[$tag])) {
						$ok = true;
						break;
					}
				}
				if (!$ok) {
					continue;
				}
				$candidates[] = $q;
			}
			$pick = self::pickWeightedQuote($candidates);
			if ($pick === null) {
				continue;
			}
			$speakerTier = isset($pick['speaker']) ? (string) $pick['speaker'] : 'influential';
			$tierPlayers = self::tierListForSpeaker($speakerTier, $h);
			$speaker = self::pickSpeakerPlayer($tierPlayers, !empty($pick['prefer_captain']));
			if ($speaker === null) {
				continue;
			}
			$speakerName = self::pickPlayerName($speaker);
			$trainer = self::getClubTrainerLabel($db, $tid);
			$tpl = isset($pick['quote_tpl']) ? (string) $pick['quote_tpl'] : '';
			$quoteRendered = self::renderQuoteTemplate($tpl, array(
				'sp1' => $speakerName,
				'team' => $club,
				'trainer' => $trainer,
			));

			$headline = isset($pick['label']) ? (string) $pick['label'] : 'Kabine';
			$type = isset($pick['type']) ? (string) $pick['type'] : 'kabine';

			$effects = isset($pick['effects']) && is_array($pick['effects']) ? $pick['effects'] : array();
			$metaArr = array(
				'type' => $type,
				'hierarchie' => self::hierarchyLabelDe($speakerTier),
				'effects' => $effects,
			);
			$body = $speakerName . ' (' . $club . ")\n\n" . $quoteRendered;

			$title = '🎤 Kabine: ' . $headline . ' – ' . $club;

			$pid = (int) (isset($speaker['id']) ? $speaker['id'] : 0);
			self::applyInterviewEffects($db, $tid, $pid, $effects);

			return array(
				'category' => 'interview',
				'title' => $title,
				'body' => $body,
			);
		}
		return array();
	}

	/**
	 * Alle Spieler aus den Hierarchie-Stufen (ohne Duplikate nach id).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function allHierarchyPlayers(array $h) {
		$byId = array();
		foreach (array('hierarchy_tier_leadership', 'hierarchy_tier_very', 'hierarchy_tier_influential', 'hierarchy_tier_other') as $key) {
			if (empty($h[$key]) || !is_array($h[$key])) {
				continue;
			}
			foreach ($h[$key] as $row) {
				$id = (int) (isset($row['id']) ? $row['id'] : 0);
				if ($id > 0) {
					$byId[$id] = $row;
				}
			}
		}
		return array_values($byId);
	}

	private static function findCaptainRow(array $h, $captainId) {
		$captainId = (int) $captainId;
		if ($captainId < 1) {
			return null;
		}
		foreach (self::allHierarchyPlayers($h) as $p) {
			if ((int) (isset($p['id']) ? $p['id'] : 0) === $captainId) {
				return $p;
			}
		}
		return null;
	}

	/**
	 * @return array<string,bool>
	 */
	private static function resolvePressFlags(array $h, $captainId) {
		$avg = (float) (isset($h['hierarchy_avg_morale']) ? $h['hierarchy_avg_morale'] : 50.0);
		$bad = 0;
		$warn = 0;
		$leaderUnrest = false;
		foreach (isset($h['hierarchy_alerts']) ? $h['hierarchy_alerts'] : array() as $a) {
			$key = isset($a['key']) ? (string) $a['key'] : '';
			if ($key === 'leader_unhappy' || $key === 'captain_unhappy') {
				$leaderUnrest = true;
			}
			if (isset($a['severity']) && $a['severity'] === 'bad') {
				$bad++;
			}
			if (isset($a['severity']) && $a['severity'] === 'warn') {
				$warn++;
			}
		}
		$lead = isset($h['hierarchy_tier_leadership']) && is_array($h['hierarchy_tier_leadership']) ? $h['hierarchy_tier_leadership'] : array();
		$minLeadSat = 100;
		$minLeadInf = 1000;
		foreach ($lead as $p) {
			$minLeadSat = min($minLeadSat, (int) (isset($p['strength_satisfaction']) ? $p['strength_satisfaction'] : 50));
			$minLeadInf = min($minLeadInf, (int) (isset($p['h_influence']) ? $p['h_influence'] : 0));
		}
		if ($minLeadSat > 99) {
			$minLeadSat = 50;
		}
		if (!$leaderUnrest && ($minLeadSat < 48 || ($avg < 53 && $bad > 0))) {
			$leaderUnrest = true;
		}

		$tensionPress = ($avg < 62.0 || $bad > 0 || $warn > 0);
		$captainRow = self::findCaptainRow($h, $captainId);
		$captSat = $captainRow ? (int) (isset($captainRow['strength_satisfaction']) ? $captainRow['strength_satisfaction'] : 0) : 0;
		$captain_can_rally = ($captainRow !== null && $captSat >= 52 && ($tensionPress || $avg < 56.0));

		$hidden = isset($h['hierarchy_hidden_boss']) ? $h['hierarchy_hidden_boss'] : null;
		$clique_risk = ($hidden !== null) || ($avg < 60.0 && ($bad > 0 || $warn > 0 || $avg < 56.0));
		$star_rising = ($hidden !== null && $avg >= 62.0);
		$leader_decline = (count($lead) > 0 && $minLeadSat < 52 && $avg < 66.0);
		$player_conflict = ($bad >= 1 && $avg < 61.0) || ($hidden !== null && $avg < 63.0);
		$strong_chemistry = ($avg >= 72.0 && $bad < 1);
		$isolated_player = false;
		$rest = isset($h['hierarchy_tier_other']) && is_array($h['hierarchy_tier_other']) ? $h['hierarchy_tier_other'] : array();
		foreach ($rest as $p) {
			if ((int) (isset($p['strength_satisfaction']) ? $p['strength_satisfaction'] : 50) < 44) {
				$isolated_player = true;
				break;
			}
		}
		$transfer_impact = false;
		foreach (self::allHierarchyPlayers($h) as $p) {
			$sm = (int) (isset($p['st_matches']) ? $p['st_matches'] : 0);
			$st = (int) (isset($p['strength']) ? $p['strength'] : 0);
			if ($sm <= 4 && $st >= 70) {
				$transfer_impact = true;
				break;
			}
		}
		$escalation = ($bad >= 2) || ($avg < 48.0) || ($leaderUnrest && $clique_risk && $avg < 54.0);

		return array(
			'leader_unrest' => $leaderUnrest,
			'captain_can_rally' => $captain_can_rally,
			'clique_risk' => $clique_risk,
			'star_rising' => $star_rising,
			'leader_decline' => $leader_decline,
			'player_conflict' => $player_conflict,
			'strong_chemistry' => $strong_chemistry,
			'isolated_player' => $isolated_player,
			'transfer_impact' => $transfer_impact,
			'escalation' => $escalation,
		);
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private static function pickPlayerForPressStory($sp1Mode, array $h, $captainId) {
		$lead = isset($h['hierarchy_tier_leadership']) && is_array($h['hierarchy_tier_leadership']) ? $h['hierarchy_tier_leadership'] : array();
		$core = isset($h['hierarchy_tier_very']) && is_array($h['hierarchy_tier_very']) ? $h['hierarchy_tier_very'] : array();
		$inf = isset($h['hierarchy_tier_influential']) && is_array($h['hierarchy_tier_influential']) ? $h['hierarchy_tier_influential'] : array();
		$rest = isset($h['hierarchy_tier_other']) && is_array($h['hierarchy_tier_other']) ? $h['hierarchy_tier_other'] : array();

		switch ($sp1Mode) {
			case 'leadership_unhappy':
				$best = null;
				$bestSat = 999;
				foreach ($lead as $p) {
					$s = (int) (isset($p['strength_satisfaction']) ? $p['strength_satisfaction'] : 50);
					if ($s < $bestSat) {
						$bestSat = $s;
						$best = $p;
					}
				}
				return $best ?: (count($lead) ? $lead[array_rand($lead)] : null);

			case 'captain':
				return self::findCaptainRow($h, $captainId) ?: (count($lead) ? $lead[array_rand($lead)] : null);

			case 'core_influential':
				$pool = array_merge($core, $inf);
				return count($pool) ? $pool[array_rand($pool)] : null;

			case 'hidden_boss':
				$hb = isset($h['hierarchy_hidden_boss']) ? $h['hierarchy_hidden_boss'] : null;
				return is_array($hb) ? $hb : null;

			case 'leadership_weakest_influence':
				$best = null;
				$bestInf = 9999;
				foreach ($lead as $p) {
					$infv = (int) (isset($p['h_influence']) ? $p['h_influence'] : 0);
					if ($infv < $bestInf) {
						$bestInf = $infv;
						$best = $p;
					}
				}
				return $best ?: (count($lead) ? $lead[array_rand($lead)] : null);

			case 'conflict_pool':
				$pool = array_merge($lead, $core, $inf);
				return count($pool) ? $pool[array_rand($pool)] : null;

			case 'core_best_mood':
				$best = null;
				$bestSat = -1;
				foreach ($core as $p) {
					$s = (int) (isset($p['strength_satisfaction']) ? $p['strength_satisfaction'] : 0);
					if ($s > $bestSat) {
						$bestSat = $s;
						$best = $p;
					}
				}
				return $best ?: (count($core) ? $core[array_rand($core)] : null);

			case 'rotation_lowest_mood':
				$best = null;
				$bestSat = 999;
				foreach ($rest as $p) {
					$s = (int) (isset($p['strength_satisfaction']) ? $p['strength_satisfaction'] : 50);
					if ($s < $bestSat) {
						$bestSat = $s;
						$best = $p;
					}
				}
				return $best ?: (count($rest) ? $rest[array_rand($rest)] : null);

			case 'transfer_newcomer':
				$cand = null;
				$bestStr = -1;
				foreach (self::allHierarchyPlayers($h) as $p) {
					$sm = (int) (isset($p['st_matches']) ? $p['st_matches'] : 0);
					$st = (int) (isset($p['strength']) ? $p['strength'] : 0);
					if ($sm <= 4 && $st > $bestStr) {
						$bestStr = $st;
						$cand = $p;
					}
				}
				return $cand;

			case 'escalation_voice':
				$c = self::findCaptainRow($h, $captainId);
				if ($c) {
					return $c;
				}
				return count($lead) ? $lead[array_rand($lead)] : null;

			case 'core_strong':
				$best = null;
				$bestStr = -1;
				foreach ($core as $p) {
					$st = (int) (isset($p['strength']) ? $p['strength'] : 0);
					if ($st > $bestStr) {
						$bestStr = $st;
						$best = $p;
					}
				}
				return $best ?: (count($core) ? $core[array_rand($core)] : null);

			default:
				return count($lead) ? $lead[array_rand($lead)] : null;
		}
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private static function pressStoryDefinitions() {
		return array(
			array(
				'id' => 'kabine_unruhe',
				'requires_all' => array('leader_unrest'),
				'weight' => 9,
				'sp1_mode' => 'leadership_unhappy',
				'title_tpl' => 'Unruhe bei {ma1}: Führungsspieler stellen sich gegen aktuelle Entwicklung',
				'body_tpl' => "Bei {ma1} scheint es aktuell hinter den Kulissen zu brodeln. Nach den jüngsten Ergebnissen wächst offenbar die Unzufriedenheit innerhalb der Mannschaft – insbesondere unter den Führungsspielern.\n\nWie aus vereinsnahen Kreisen zu hören ist, soll auch {sp1} intern Kritik an der aktuellen sportlichen Situation geäußert haben. Die Stimmung in der Kabine gilt als angespannt, kleinere Grüppchen sollen sich zunehmend voneinander abgrenzen.\n\nOb das Team diese Phase gemeinsam übersteht, dürfte maßgeblich davon abhängen, ob es gelingt, die internen Spannungen schnell zu lösen.",
				'effects' => array('chem_squad_pts' => -2),
			),
			array(
				'id' => 'kapitaen_rally',
				'requires_all' => array('captain_can_rally'),
				'weight' => 8,
				'sp1_mode' => 'captain',
				'title_tpl' => 'Kapitän von {ma1} fordert Zusammenhalt in schwieriger Phase',
				'body_tpl' => "Nach den zuletzt schwankenden Leistungen hat sich ein Führungsspieler von {ma1} klar positioniert. In einer internen Ansprache soll {sp1} die Mannschaft zu mehr Geschlossenheit aufgerufen haben.\n\nGerade in schwierigen Phasen sei es entscheidend, als Einheit aufzutreten und sich gegenseitig zu unterstützen. Die Worte des Leaders könnten eine wichtige Rolle spielen, um die aktuelle Situation zu stabilisieren.\n\nOb die Mannschaft darauf reagiert, wird sich bereits in den kommenden Spielen zeigen.",
				'effects' => array('chem_squad_pts' => 3, 'morale_squad_pct' => 2.0),
			),
			array(
				'id' => 'gruppenbildung',
				'requires_all' => array('clique_risk'),
				'weight' => 7,
				'sp1_mode' => 'core_influential',
				'title_tpl' => 'Grüppchenbildung bei {ma1}: Team droht auseinanderzubrechen',
				'body_tpl' => "Die Situation bei {ma1} wird zunehmend komplizierter. Intern soll sich die Mannschaft aktuell in mehrere Gruppen aufteilen, was sich auch auf das Zusammenspiel auf dem Platz auswirkt.\n\nEinige Spieler um {sp1} gelten als besonders einflussreich innerhalb ihrer Gruppe, während andere Akteure zunehmend isoliert wirken. Beobachter sprechen von fehlender Einheit und mangelnder Kommunikation innerhalb des Teams.\n\nSollte es dem Trainer nicht gelingen, die Mannschaft wieder zusammenzuführen, könnte dies langfristige Auswirkungen auf die sportliche Entwicklung haben.",
				'effects' => array('chem_squad_pts' => -3),
			),
			array(
				'id' => 'star_leader',
				'requires_all' => array('star_rising'),
				'weight' => 8,
				'sp1_mode' => 'hidden_boss',
				'title_tpl' => '{sp1} übernimmt Verantwortung: Aufstieg zum Führungsspieler bei {ma1}',
				'body_tpl' => "Innerhalb der Mannschaft von {ma1} zeichnet sich eine interessante Entwicklung ab. {sp1} scheint zunehmend Verantwortung zu übernehmen und sich als neue Führungspersönlichkeit zu etablieren.\n\nMit konstant starken Leistungen und klarer Körpersprache setzt er wichtige Impulse – sowohl auf als auch neben dem Platz. In der Kabine genießt er offenbar wachsendes Vertrauen.\n\nEs deutet vieles darauf hin, dass {sp1} künftig eine noch zentralere Rolle im Teamgefüge einnehmen wird.",
				'effects' => array('morale_speaker_pct' => 3.0),
			),
			array(
				'id' => 'leader_decline',
				'requires_all' => array('leader_decline'),
				'weight' => 7,
				'sp1_mode' => 'leadership_weakest_influence',
				'title_tpl' => 'Führungswechsel bei {ma1}? Einfluss von {sp1} nimmt sichtbar ab',
				'body_tpl' => "Die Hierarchie bei {ma1} scheint sich aktuell zu verschieben. Spieler, die lange als zentrale Figuren galten, verlieren offenbar an Einfluss innerhalb der Mannschaft.\n\nAuch {sp1}, bislang eine feste Größe im Teamgefüge, wirkt weniger präsent als noch vor einigen Wochen. Intern wird bereits darüber spekuliert, ob sich neue Führungsspieler herausbilden.\n\nSolche Veränderungen können sowohl Chancen als auch Risiken mit sich bringen – entscheidend wird sein, wie das Team darauf reagiert.",
				'effects' => array('morale_speaker_pct' => -3.0),
			),
			array(
				'id' => 'spieler_konflikt',
				'requires_all' => array('player_conflict'),
				'weight' => 8,
				'sp1_mode' => 'conflict_pool',
				'title_tpl' => 'Spannungen bei {ma1}: Konflikt zwischen Spielern sorgt für Unruhe',
				'body_tpl' => "Bei {ma1} sorgt ein interner Konflikt aktuell für Gesprächsstoff. Zwischen mehreren Spielern soll es zuletzt zu Spannungen gekommen sein, die sich auch auf dem Platz bemerkbar machen.\n\nBesonders {sp1} wird dabei eine zentrale Rolle zugeschrieben. Die Situation gilt als sensibel, da sich verschiedene Gruppen innerhalb der Mannschaft unterschiedlich positionieren.\n\nDer Trainer ist nun gefordert, schnell zu reagieren, um eine Eskalation zu verhindern.",
				'effects' => array('chem_squad_pts' => -4),
			),
			array(
				'id' => 'starke_chemie',
				'requires_all' => array('strong_chemistry'),
				'weight' => 8,
				'sp1_mode' => 'core_best_mood',
				'title_tpl' => 'Geschlossen wie nie: {ma1} überzeugt mit starkem Teamgeist',
				'body_tpl' => "Während andere Teams mit internen Problemen kämpfen, präsentiert sich {ma1} aktuell als geschlossene Einheit. Die Mannschaft wirkt eingespielt, unterstützt sich gegenseitig und tritt mit klarer Struktur auf.\n\nSpieler wie {sp1} übernehmen Verantwortung und tragen aktiv dazu bei, die positive Stimmung aufrechtzuerhalten. Auch abseits des Platzes scheint die Harmonie zu stimmen.\n\nDiese Stabilität könnte sich als entscheidender Vorteil im weiteren Saisonverlauf erweisen.",
				'effects' => array('chem_squad_pts' => 4, 'morale_squad_pct' => 2.0),
			),
			array(
				'id' => 'isolierter_spieler',
				'requires_all' => array('isolated_player'),
				'weight' => 7,
				'sp1_mode' => 'rotation_lowest_mood',
				'title_tpl' => 'Außenseiterrolle bei {ma1}: {sp1} wirkt isoliert im Team',
				'body_tpl' => "Nicht alle Spieler bei {ma1} scheinen aktuell vollständig integriert zu sein. Besonders {sp1} wirkt innerhalb der Mannschaft zunehmend isoliert.\n\nAuf dem Platz fehlt die Abstimmung mit den Mitspielern, während auch abseits des Spielfelds eine gewisse Distanz spürbar ist. Beobachter sehen hier Handlungsbedarf, um die Integration zu verbessern.\n\nDenn langfristig könnte sich diese Situation negativ auf die Leistung auswirken.",
				'effects' => array('morale_speaker_pct' => -2.0),
			),
			array(
				'id' => 'transfer_hierarchie',
				'requires_all' => array('transfer_impact'),
				'weight' => 7,
				'sp1_mode' => 'transfer_newcomer',
				'title_tpl' => 'Neuzugang bringt Bewegung: Hierarchie bei {ma1} im Wandel',
				'body_tpl' => "Mit dem jüngsten Transfer hat sich bei {ma1} nicht nur sportlich, sondern auch intern einiges verändert. Der neue Spieler sorgt für Verschiebungen innerhalb der Teamstruktur.\n\nSpieler wie {sp1} müssen sich neu positionieren, während sich gleichzeitig neue Konstellationen innerhalb der Mannschaft bilden. Solche Veränderungen können kurzfristig Unruhe bringen, langfristig jedoch auch neue Impulse setzen.\n\nEntscheidend wird sein, wie schnell sich das Team auf die neue Situation einstellt.",
				'effects' => array('chem_squad_pts' => -1, 'morale_squad_pct' => 1.0),
			),
			array(
				'id' => 'eskalation',
				'requires_all' => array('escalation'),
				'weight' => 9,
				'sp1_mode' => 'escalation_voice',
				'title_tpl' => 'Kabine vor dem Bruch: Situation bei {ma1} droht zu eskalieren',
				'body_tpl' => "Die Lage bei {ma1} spitzt sich dramatisch zu. Mehrere Vorfälle innerhalb der Mannschaft haben dazu geführt, dass die Stimmung auf einem Tiefpunkt angekommen ist.\n\nFührungsspieler wie {sp1} sollen sich klar positioniert haben, während andere Gruppen innerhalb des Teams gegensätzliche Interessen verfolgen. Beobachter sprechen von einer der schwierigsten Phasen der Saison.\n\nOhne schnelle Maßnahmen droht die Situation komplett außer Kontrolle zu geraten – mit direkten Auswirkungen auf die sportlichen Leistungen.",
				'effects' => array('morale_squad_pct' => -4.0, 'chem_squad_pts' => -3),
			),
			array(
				'id' => 'trainer_unter_druck',
				'requires_all' => array('leader_unrest', 'clique_risk'),
				'weight' => 5,
				'sp1_mode' => 'leadership_unhappy',
				'title_tpl' => 'Druck auf den Trainerstab wächst: {ma1} in der Krise',
				'body_tpl' => "Im Umfeld von {ma1} mehren sich die Stimmen, die eine klarere sportliche Linie fordern. Nach den zuletzt enttäuschenden Auftritten soll auch {sp1} den Zusammenhalt zwischen Team und Trainerteam hinterfragt haben.\n\nIntern wird diskutiert, ob die bisherigen Maßnahmen noch greifen – ohne öffentliche Brüche bleibt die Lage dennoch angespannt.\n\nDie nächsten Partien gelten vielerorts als Richtungsentscheidung.",
				'effects' => array('trainer_trust_squad_pts' => -3, 'chem_squad_pts' => -2),
			),
			array(
				'id' => 'junge_dringen_nach_vorne',
				'requires_all' => array('strong_chemistry', 'transfer_impact'),
				'weight' => 4,
				'sp1_mode' => 'core_strong',
				'title_tpl' => 'Junge Kräfte mischen {ma1} auf: Konkurrenz im Kader',
				'body_tpl' => "Bei {ma1} sorgt der Zusammenspiel aus Erfahrung und Nachwuchs für frischen Wind. Während etablierte Spieler wie {sp1} die Struktur geben, drängen Neuzugänge und junge Profis auf mehr Einsatzzeit.\n\nDie interne Konkurrenz soll laut Umfeld konstruktiv bleiben – sie birgt aber auch das Potenzial für kleinere Spannungen um Rollen und Minuten.\n\nWie der Trainer die Balance hält, könnte über die Formkurve entscheiden.",
				'effects' => array('morale_squad_pct' => 1.5),
			),
		);
	}

	/**
	 * Längere Hierarchie-Pressestory (Gerüchte/Kolumnen-Format).
	 *
	 * @param array<int,array<string,mixed>> $lastMatchdayMatches
	 * @return array{}|array{category:string,title:string,body:string}
	 */
	public static function buildHierarchyPressArticle(WebSoccer $websoccer, DbConnection $db, $ligaId, array $nextMatches, array $lastMatchdayMatches = array()) {
		if (!class_exists('TeamHierarchyService') || !class_exists('PlayersDataService') || !class_exists('TeamsDataService')) {
			return array();
		}
		$ligaId = (int) $ligaId;
		if ($ligaId < 1) {
			return array();
		}
		$ids = array();
		$sql = "SELECT id FROM verein WHERE liga_id = " . $ligaId . " AND status = 1
			AND COALESCE(team_type, 'first') = 'first' AND COALESCE(is_reserve, 0) = 0";
		$res = @$db->connection->query($sql);
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$ids[] = (int) $row['id'];
			}
			$res->free();
		}
		shuffle($ids);
		$stories = self::pressStoryDefinitions();
		foreach (array_slice($ids, 0, 14) as $tid) {
			$players = PlayersDataService::getPlayersOfTeamById($websoccer, $db, $tid);
			if (count($players) < 8) {
				continue;
			}
			$captainId = TeamsDataService::getTeamCaptainIdOfTeam($websoccer, $db, $tid);
			$h = TeamHierarchyService::buildHierarchy($websoccer, $db, $players, $captainId, '', '');
			$flags = self::resolvePressFlags($h, $captainId);
			$candidates = array();
			foreach ($stories as $st) {
				$req = isset($st['requires_all']) && is_array($st['requires_all']) ? $st['requires_all'] : array();
				$ok = true;
				foreach ($req as $fk) {
					if (empty($flags[$fk])) {
						$ok = false;
						break;
					}
				}
				if (!$ok) {
					continue;
				}
				$mode = isset($st['sp1_mode']) ? (string) $st['sp1_mode'] : 'captain';
				if ($mode === 'hidden_boss' && empty($h['hierarchy_hidden_boss'])) {
					continue;
				}
				if ($mode === 'transfer_newcomer') {
					if (!self::pickPlayerForPressStory('transfer_newcomer', $h, $captainId)) {
						continue;
					}
				}
				$candidates[] = $st;
			}
			$pick = self::pickWeightedQuote($candidates);
			if ($pick === null) {
				continue;
			}
			$sum = TeamsDataService::getTeamSummaryById($websoccer, $db, $tid);
			$club = isset($sum['team_name']) ? (string) $sum['team_name'] : ('Verein #' . $tid);
			$sp1Mode = isset($pick['sp1_mode']) ? (string) $pick['sp1_mode'] : 'captain';
			$row = self::pickPlayerForPressStory($sp1Mode, $h, $captainId);
			if ($row === null) {
				continue;
			}
			$sp1 = self::pickPlayerName($row);
			$pid = (int) (isset($row['id']) ? $row['id'] : 0);
			$title = self::renderQuoteTemplate(isset($pick['title_tpl']) ? (string) $pick['title_tpl'] : '', array('ma1' => $club, 'sp1' => $sp1));
			$body = self::renderQuoteTemplate(isset($pick['body_tpl']) ? (string) $pick['body_tpl'] : '', array('ma1' => $club, 'sp1' => $sp1));
			$meta = array(
				'press' => array(
					'type' => isset($pick['id']) ? (string) $pick['id'] : 'story',
					'flags' => array_keys(array_filter($flags)),
				),
			);
			// Do not append internal simulation/debug metadata to public magazine text.

			$effects = isset($pick['effects']) && is_array($pick['effects']) ? $pick['effects'] : array();
			self::applyInterviewEffects($db, $tid, $pid, $effects);

			return array(
				'category' => 'rumor',
				'title' => '📰 ' . $title,
				'body' => $body,
			);
		}
		return array();
	}
}
