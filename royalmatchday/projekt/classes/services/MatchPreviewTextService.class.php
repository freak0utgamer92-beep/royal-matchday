<?php
/******************************************************
 * Datenbank-gestützte Textbausteine für die Spielvorschau
 * (separat von spiel_text / Spielberichtmeldung).
 * Platzhalter: {ma1}{ma2} Heim/Gast; Story-Vergleich oft stärker vorerst in ma1;
 * {form1}{form2} Form (Heim/Gast); {serie1}{serie2} Serien; {club}{opp} Managersituation (Verein + Gegner).
 ******************************************************/

class MatchPreviewTextService {

	const TBL = 'match_preview_text';
	/** Zwischenspeicher: gleicher Spielstand → gleiche Story beim Reload */
	const TBL_STORY_CACHE = 'match_preview_story_cache';
	const TBL_TEXT_USAGE = 'match_preview_text_usage';

	const CAT_GENERAL_LONG = 'general_long';
	const CAT_FAVORITE = 'favorite';
	const CAT_FORM_POS = 'form_positive';
	const CAT_FORM_NEG = 'form_negative';
	const CAT_MANAGER_PRESSURE = 'manager_pressure';
	const CAT_COACH_CHANGE = 'coach_change';
	const CAT_TONE_FRIENDLY = 'tone_friendly';
	const CAT_TONE_CUP = 'tone_cup';
	const CAT_TONE_CL = 'tone_cl';
	const CAT_TONE_EL = 'tone_el';
	const CAT_TONE_WM_EM_GROUP = 'tone_wm_em_group';
	const CAT_TONE_WM_EM_KO = 'tone_wm_em_ko';
	const CAT_TONE_FINAL = 'tone_final';

	const CAT_STORY_COMPETITION = 'story_competition';
	const CAT_STORY_LONG_MAIN = 'story_long_main';
	const CAT_STORY_SERIES_STATS = 'story_series_stats';
	const CAT_PLAYTYPE_FAVORITE = 'playtype_favorite';
	const CAT_PLAYTYPE_EVEN = 'playtype_even';
	const CAT_PLAYTYPE_UPSET = 'playtype_upset';
	const CAT_FRIENDLY_GENERAL_LONG = 'friendly_general_long';
	const CAT_FRIENDLY_ROTATION = 'friendly_rotation';
	const CAT_FRIENDLY_STRENGTH_GAP = 'friendly_strength_gap';
	const CAT_FRIENDLY_MOTIVATION = 'friendly_motivation';
	const CAT_FRIENDLY_FORM_RHYTHM = 'friendly_form_rhythm';
	const CAT_FRIENDLY_COMBO = 'friendly_combo';

	/** Managersituation (Vorstand) – UI-Block + ergänzende Story */
	const CAT_MSIT_PRESSURE = 'msit_pressure';
	const CAT_MSIT_DISMISSAL = 'msit_dismissal';
	const CAT_MSIT_NEW_COACH = 'msit_new_coach';
	const CAT_MSIT_POSITIVE = 'msit_positive';
	const CAT_MSIT_CROSS_FAV_PRESSURE = 'msit_cross_fav_pressure';
	const CAT_MSIT_STORY_COMBO = 'msit_story_combo_pressure';

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (!$db || !$db->connection) {
			return;
		}
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::TBL . "` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`snippet_category` varchar(32) NOT NULL,
			`competition_type` varchar(16) NOT NULL DEFAULT 'all',
			`competition_phase` varchar(16) NOT NULL DEFAULT 'all',
			`message_text` varchar(2000) NOT NULL,
			`enabled` tinyint(1) NOT NULL DEFAULT 1,
			`sort_order` smallint(5) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `idx_mpt_cat` (`snippet_category`,`enabled`),
			KEY `idx_mpt_comp` (`competition_type`,`competition_phase`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");
		self::ensureStoryCacheSchema($db);
		self::ensureUsageSchema($db);
	}

	public static function ensureUsageSchema(DbConnection $db) {
		if (!$db || !$db->connection) {
			return;
		}
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::TBL_TEXT_USAGE . "` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`context_key` varchar(128) NOT NULL,
			`snippet_category` varchar(32) NOT NULL,
			`text_id` int(10) NOT NULL,
			`used_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `idx_mptu_ctx_cat_time` (`context_key`,`snippet_category`,`used_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
	}

	public static function ensureStoryCacheSchema(DbConnection $db) {
        if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) return;
		if (!$db || !$db->connection) {
			return;
		}
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::TBL_STORY_CACHE . "` (
			`match_id` int(10) NOT NULL,
			`fingerprint` char(32) NOT NULL,
			`paragraphs` mediumtext NOT NULL,
			`updated_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`match_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
	}

	/**
	 * @return string[]|null
	 */
	public static function getCachedStoryParagraphs(DbConnection $db, $matchId, $fingerprint) {
		self::ensureStoryCacheSchema($db);
		$matchId = (int) $matchId;
		$fingerprint = (string) $fingerprint;
		if ($matchId < 1 || strlen($fingerprint) !== 32 || !$db->connection) {
			return NULL;
		}
		$r = @$db->connection->query(
			"SELECT `fingerprint`, `paragraphs` FROM `" . self::TBL_STORY_CACHE . "` WHERE `match_id` = " . $matchId . " LIMIT 1"
		);
		if (!$r || $r->num_rows < 1) {
			if ($r) {
				$r->free();
			}
			return NULL;
		}
		$row = $r->fetch_array();
		$r->free();
		if (!$row || !isset($row['fingerprint']) || $row['fingerprint'] !== $fingerprint || empty($row['paragraphs'])) {
			return NULL;
		}
		$decoded = @json_decode((string) $row['paragraphs'], TRUE);
		return (is_array($decoded) && count($decoded)) ? $decoded : NULL;
	}

	public static function deleteStoryCacheForMatch(DbConnection $db, $matchId) {
		self::ensureStoryCacheSchema($db);
		$matchId = (int) $matchId;
		if ($matchId < 1 || !$db->connection) {
			return;
		}
		@$db->connection->query("DELETE FROM `" . self::TBL_STORY_CACHE . "` WHERE `match_id` = " . $matchId);
	}

	public static function setCachedStoryParagraphs(DbConnection $db, $matchId, $fingerprint, array $paragraphs) {
		self::ensureStoryCacheSchema($db);
		$matchId = (int) $matchId;
		$fingerprint = (string) $fingerprint;
		if ($matchId < 1 || strlen($fingerprint) !== 32 || !count($paragraphs) || !$db->connection) {
			return;
		}
		$json = json_encode($paragraphs, JSON_UNESCAPED_UNICODE);
		if (!strlen((string) $json)) {
			return;
		}
		$fpEsc = mysqli_real_escape_string($db->connection, $fingerprint);
		$jsEsc = mysqli_real_escape_string($db->connection, (string) $json);
		$t = (int) time();
		@$db->connection->query(
			"REPLACE INTO `" . self::TBL_STORY_CACHE . "` (`match_id`, `fingerprint`, `paragraphs`, `updated_at`) VALUES ("
			. $matchId . ", '" . $fpEsc . "', '" . $jsEsc . "', " . $t . ")"
		);
	}

	public static function hasAnyRows(DbConnection $db) {
		self::ensureSchema($db);
		$r = @$db->connection->query('SELECT id FROM `' . self::TBL . '` LIMIT 1');
		if (!$r) {
			return FALSE;
		}
		$ok = ($r->num_rows > 0);
		$r->free();
		return $ok;
	}

	public static function seedDefaultsIfEmpty(DbConnection $db) {
		self::ensureSchema($db);
		if (self::hasAnyRows($db)) {
			return;
		}
		$rows = self::_seedDataset();
		$sort = 0;
		foreach ($rows as $row) {
			$sort++;
			$ins = array(
				'snippet_category' => $row['snippet_category'],
				'competition_type' => $row['competition_type'],
				'competition_phase' => $row['competition_phase'],
				'message_text' => $row['message_text'],
				'enabled' => '1',
				'sort_order' => (string) $sort,
			);
			try {
				$db->queryInsert($ins, self::TBL);
			} catch (Exception $e) {
			}
		}
	}

	/**
	 * Ergänzende Kategorien nachziehen, wenn die Tabelle bereits ältere Daten hat.
	 */
	public static function ensureExtendedPreviewSnippets(DbConnection $db) {
		self::ensureSchema($db);
		if (!$db->connection) {
			return;
		}
		$all = CompetitionContextService::TYPE_ALL;
		$phAll = CompetitionContextService::PHASE_ALL;

		self::_insertStoryCompetitionIfEmpty($db);

		self::_insertCategoryIfEmpty($db, self::CAT_STORY_LONG_MAIN, $all, $phAll, array(
			'{ma1} geht mit viel Selbstvertrauen in dieses Spiel und zählt auf die zuletzt gezeigten Leistungen. {ma2} hingegen steht vor einer schwierigen Aufgabe und muss sich deutlich steigern, um hier bestehen zu können. Besonders auffällig ist die aktuelle Entwicklung beider Teams, die unterschiedlicher kaum sein könnte.',
			'{ma1} präsentiert sich derzeit in starker Verfassung und konnte in den letzten Spielen überzeugen. {ma2} dagegen hat aktuell mit Problemen zu kämpfen, insbesondere in der Defensive. Die Rollen sind vor diesem Duell klar verteilt, doch Überraschungen sind im Fußball jederzeit möglich.',
			'Die Ausgangslage vor dem Spiel zwischen {ma1} und {ma2} ist eindeutig: Während {ma1} mit stabilen Leistungen überzeugt, sucht {ma2} noch nach seiner Form. Dennoch könnte gerade diese Situation für zusätzliche Spannung sorgen.',
			'{ma1} konnte zuletzt wichtige Punkte sammeln und geht mit Rückenwind in diese Partie. {ma2} hingegen steht unter Druck, da die Ergebnisse zuletzt nicht den Erwartungen entsprachen. Dieses Spiel könnte für beide Teams richtungsweisend sein.',
			'Ein Blick auf die aktuellen Leistungen zeigt klare Vorteile für {ma1}. Dennoch sollte {ma2} keinesfalls unterschätzt werden, denn gerade in schwierigen Situationen sind Überraschungen möglich.',
			'{ma1} geht als Favorit in dieses Spiel, nicht zuletzt aufgrund der konstanten Leistungen in den vergangenen Wochen. {ma2} hingegen muss eine deutliche Leistungssteigerung zeigen, um hier etwas mitzunehmen.',
			'Die Formkurven beider Teams könnten kaum unterschiedlicher sein. {ma1} überzeugt aktuell auf ganzer Linie, während {ma2} weiterhin nach Stabilität sucht. Das macht dieses Duell besonders interessant.',
		));
		self::_insertCategoryIfEmpty($db, self::CAT_STORY_SERIES_STATS, $all, $phAll, array(
			'{ma1} konnte in den letzten Spielen regelmäßig treffen und zeigt sich offensiv sehr effizient. {ma2} hingegen hat Schwierigkeiten, konstante Leistungen abzurufen, insbesondere im Defensivverhalten.',
			'Ein spannender Faktor in diesem Spiel ist die aktuelle Serie: {ma1} ist seit mehreren Spielen ungeschlagen, während {ma2} zuletzt häufiger ohne Punkte blieb.',
			'Die Statistik spricht aktuell für {ma1}, das besonders offensiv überzeugt. {ma2} hingegen muss vor allem defensiv stabiler werden.',
			'{ma1} zeigt aktuell eine beeindruckende Konstanz und konnte sich in den letzten Spielen deutlich steigern. {ma2} dagegen hat Probleme, über 90 Minuten hinweg zu überzeugen.',
		));
		self::_insertCategoryIfEmpty($db, self::CAT_PLAYTYPE_FAVORITE, $all, $phAll, array(
			'{ma1} geht als klarer Favorit in diese Partie und hat auf dem Papier deutliche Vorteile gegenüber {ma2}.',
			'Die Rollen sind klar verteilt: {ma1} wird als Favorit gesehen, während {ma2} auf eine Überraschung hofft.',
			'Alles spricht für {ma1}, doch {ma2} könnte mit einer starken Leistung dagegenhalten.',
			'{ma1} bringt mehr Qualität und Stabilität mit in dieses Spiel, was die Favoritenrolle unterstreicht.',
		));
		self::_insertCategoryIfEmpty($db, self::CAT_PLAYTYPE_EVEN, $all, $phAll, array(
			'Beide Teams begegnen sich auf Augenhöhe, weshalb ein ausgeglichenes Spiel erwartet wird.',
			'Die Kräfteverhältnisse zwischen {ma1} und {ma2} sind sehr ähnlich – Kleinigkeiten könnten entscheiden.',
			'Ein enges Spiel ist zu erwarten, da beide Teams ähnliche Voraussetzungen mitbringen.',
			'Dieses Duell verspricht Spannung bis zur letzten Minute, da beide Teams nahezu gleich stark sind.',
		));
		self::_insertCategoryIfEmpty($db, self::CAT_PLAYTYPE_UPSET, $all, $phAll, array(
			'{ma2} geht als Außenseiter in die Partie, könnte aber durchaus für eine Überraschung sorgen.',
			'Trotz klarer Rollenverteilung ist Vorsicht geboten – {ma2} hat das Potenzial, dieses Spiel zu drehen.',
			'{ma1} darf dieses Spiel nicht unterschätzen, denn {ma2} kann jederzeit gefährlich werden.',
			'Ein klassisches Spiel mit Überraschungspotenzial – {ma2} könnte den Favoriten ärgern.',
		));
		self::_insertCategoryIfEmpty($db, self::CAT_FRIENDLY_GENERAL_LONG, CompetitionContextService::TYPE_FRIENDLY, CompetitionContextService::PHASE_NONE, array(
			'Das Freundschaftsspiel zwischen {ma1} und {ma2} steht heute ganz im Zeichen der Vorbereitung. Beide Teams nutzen die Partie, um Abläufe zu verbessern und neue taktische Varianten zu testen.',
			'Für {ma1} und {ma2} ist dieses Spiel eine gute Gelegenheit, Spielpraxis zu sammeln. Das Ergebnis steht dabei nicht im Vordergrund.',
			'Im Testspiel zwischen {ma1} und {ma2} geht es vor allem darum, Rhythmus zu finden und verschiedene Optionen auszuprobieren.',
			'{ma1} und {ma2} nutzen dieses Freundschaftsspiel, um sich auf kommende Pflichtspiele vorzubereiten. Besonders die Abstimmung innerhalb der Mannschaft steht im Fokus.',
			'Auch wenn es nur ein Freundschaftsspiel ist, wollen sowohl {ma1} als auch {ma2} eine ordentliche Leistung zeigen.',
		));
		self::_insertCategoryIfEmpty($db, self::CAT_FRIENDLY_ROTATION, CompetitionContextService::TYPE_FRIENDLY, CompetitionContextService::PHASE_NONE, array(
			'Im heutigen Spiel wird bei {ma1} viel rotiert. Trainer und Team wollen verschiedene Spieler und Systeme testen.',
			'{ma2} nutzt die Partie, um neue taktische Varianten auszuprobieren und Spielern Einsatzzeit zu geben.',
			'Viele Wechsel und Experimente sind in diesem Spiel zu erwarten, da beide Teams verschiedene Optionen durchspielen wollen.',
			'Das Trainerteam von {ma1} setzt bewusst auf Rotation, um möglichst vielen Spielern Einsatzminuten zu ermöglichen.',
		));
		self::_insertCategoryIfEmpty($db, self::CAT_FRIENDLY_STRENGTH_GAP, CompetitionContextService::TYPE_FRIENDLY, CompetitionContextService::PHASE_NONE, array(
			'Auf dem Papier ist {ma1} klar überlegen, doch {ma2} kann in einem Freundschaftsspiel frei aufspielen.',
			'Die Rollen scheinen klar verteilt, aber gerade in Testspielen sind Überraschungen keine Seltenheit.',
			'{ma2} geht als Außenseiter ins Spiel, kann aber ohne großen Druck auftreten.',
			'{ma1} wird versuchen, seine Qualität auszuspielen, während {ma2} auf defensive Stabilität setzt.',
		));
		self::_insertCategoryIfEmpty($db, self::CAT_FRIENDLY_MOTIVATION, CompetitionContextService::TYPE_FRIENDLY, CompetitionContextService::PHASE_NONE, array(
			'Auch wenn es sich um ein Freundschaftsspiel handelt, wollen beide Teams ein positives Ergebnis erzielen.',
			'Für {ma1} geht es darum, Selbstvertrauen zu sammeln und mit einem guten Gefühl aus der Partie zu gehen.',
			'{ma2} möchte die Chance nutzen, sich gegen einen starken Gegner zu beweisen.',
			'Ein gutes Ergebnis kann für beide Teams wichtig für die Moral sein.',
		));
		self::_insertCategoryIfEmpty($db, self::CAT_FRIENDLY_FORM_RHYTHM, CompetitionContextService::TYPE_FRIENDLY, CompetitionContextService::PHASE_NONE, array(
			'{ma1} will den aktuellen Rhythmus beibehalten und weiter an Stabilität gewinnen.',
			'{ma2} nutzt dieses Spiel, um nach einer schwächeren Phase wieder in Form zu kommen.',
			'Beide Teams befinden sich noch in der Findungsphase und wollen sich weiter verbessern.',
			'Das Spiel dient beiden Mannschaften dazu, sich spielerisch weiterzuentwickeln.',
		));
		self::_insertCategoryIfEmpty($db, self::CAT_FRIENDLY_COMBO, CompetitionContextService::TYPE_FRIENDLY, CompetitionContextService::PHASE_NONE, array(
			'Das Freundschaftsspiel zwischen {ma1} und {ma2} dient vor allem der Vorbereitung auf kommende Aufgaben. Während {ma1} verschiedene taktische Varianten testet, möchte {ma2} vor allem Spielpraxis sammeln und sich weiterentwickeln.',
			'Auch wenn das Ergebnis im Testspiel zwischen {ma1} und {ma2} zweitrangig ist, wollen beide Teams eine solide Leistung zeigen. Besonders die Abstimmung innerhalb der Mannschaft steht im Fokus.',
			'{ma1} geht mit leichten Vorteilen in dieses Freundschaftsspiel, doch {ma2} kann ohne Druck auftreten und die Partie nutzen, um sich zu beweisen.',
			'Im Duell zwischen {ma1} und {ma2} werden beide Teams voraussichtlich viel rotieren und unterschiedliche Systeme testen. Der Fokus liegt klar auf Entwicklung und Vorbereitung.',
		));

		self::_insertCategoryIfEmpty($db, self::CAT_MSIT_PRESSURE, $all, $phAll, array(
			'Beim {club} steht der Manager aktuell stark unter Druck. Die Ergebnisse der letzten Wochen haben die Erwartungen nicht erfüllt, und eine weitere Niederlage könnte ernsthafte Konsequenzen nach sich ziehen.',
			'Die Situation bei {club} ist angespannt. Der Vorstand beobachtet die Entwicklung genau, und die Geduld scheint langsam zu schwinden.',
			'Für den Trainer von {club} könnte dieses Spiel entscheidend sein. Die sportliche Entwicklung ist zuletzt kritisch bewertet worden.',
			'{club} steht unter Zugzwang – sowohl sportlich als auch intern wächst der Druck auf die Verantwortlichen.',
		));
		self::_insertCategoryIfEmpty($db, self::CAT_MSIT_DISMISSAL, $all, $phAll, array(
			'Die Lage bei {club} ist kritisch. Der Manager steht kurz vor der Entlassung, und dieses Spiel könnte über seine Zukunft entscheiden.',
			'Beim {club} spitzt sich die Situation weiter zu. Eine weitere Niederlage könnte das Aus für den Trainer bedeuten.',
			'Der Vorstand von {club} hat bereits intern reagiert – der Trainer steht massiv unter Druck.',
			'Dieses Spiel könnte das letzte für den Trainer von {club} sein.',
		));
		self::_insertCategoryIfEmpty($db, self::CAT_MSIT_NEW_COACH, $all, $phAll, array(
			'Nach dem Trainerwechsel will {club} heute ein neues Kapitel starten und hofft auf einen positiven Effekt.',
			'{club} tritt erstmals unter neuer Leitung an – die Erwartungen sind entsprechend hoch.',
			'Ein neuer Trainer soll bei {club} für frischen Wind sorgen und die Mannschaft stabilisieren.',
			'{club} steht nach den Veränderungen an der Seitenlinie vor einem Neustart.',
		));
		self::_insertCategoryIfEmpty($db, self::CAT_MSIT_POSITIVE, $all, $phAll, array(
			'Der Vorstand von {club} ist äußerst zufrieden mit der aktuellen Entwicklung des Teams.',
		));
		self::_insertCategoryIfEmpty($db, self::CAT_MSIT_CROSS_FAV_PRESSURE, $all, $phAll, array(
			'{ma1} geht als Favorit ins Spiel, während {ma2} unter enormem Druck steht. Eine weitere Niederlage könnte Konsequenzen für den Manager haben.',
		));
		self::_insertCategoryIfEmpty($db, self::CAT_MSIT_STORY_COMBO, $all, $phAll, array(
			'{ma1} geht als Favorit in dieses Spiel, während bei {ma2} die Situation zunehmend angespannt ist. Die sportlichen Probleme könnten den Druck auf den Trainer weiter erhöhen.',
			'Während {ma1} aktuell überzeugt, kämpft {ma2} mit Schwierigkeiten. Besonders im Fokus steht dabei die Trainersituation, die sich weiter zuspitzen könnte.',
			'Die Rollen sind klar verteilt: {ma1} geht als Favorit ins Spiel, während {ma2} nicht nur sportlich, sondern auch intern unter Druck steht.',
			'{ma1} bringt aktuell die besseren Voraussetzungen mit, doch bei {ma2} könnte die angespannte Situation zusätzliche Motivation freisetzen.',
		));
	}

	/**
	 * Wettbewerbs- und phasenspezifische Match-Story (Filter über competition_type / competition_phase).
	 */
	private static function _insertStoryCompetitionIfEmpty(DbConnection $db) {
		if (!$db->connection) {
			return;
		}
		$esc = mysqli_real_escape_string($db->connection, self::CAT_STORY_COMPETITION);
		$r = @$db->connection->query('SELECT id FROM `' . self::TBL . '` WHERE snippet_category = \'' . $esc . '\' LIMIT 1');
		if ($r && $r->num_rows > 0) {
			$r->free();
			return;
		}
		if ($r) {
			$r->free();
		}
		$sort = 0;
		foreach (self::_storyCompetitionSeedRows() as $row) {
			$sort++;
			$ins = array(
				'snippet_category' => self::CAT_STORY_COMPETITION,
				'competition_type' => $row['competition_type'],
				'competition_phase' => $row['competition_phase'],
				'message_text' => $row['message_text'],
				'enabled' => '1',
				'sort_order' => (string) $sort,
			);
			try {
				$db->queryInsert($ins, self::TBL);
			} catch (Exception $e) {
			}
		}
	}

	/**
	 * @return array<int,array{competition_type:string,competition_phase:string,message_text:string}>
	 */
	private static function _storyCompetitionSeedRows() {
		$L = CompetitionContextService::TYPE_LEAGUE;
		$N = CompetitionContextService::PHASE_NONE;
		$C = CompetitionContextService::TYPE_CUP;
		$K = CompetitionContextService::PHASE_KO;
		$Q = CompetitionContextService::PHASE_QUARTER;
		$S = CompetitionContextService::PHASE_SEMI;
		$F = CompetitionContextService::PHASE_FINAL;
		$FR = CompetitionContextService::TYPE_FRIENDLY;
		$CL = CompetitionContextService::TYPE_CL;
		$EL = CompetitionContextService::TYPE_EL;
		$NA = CompetitionContextService::TYPE_NATIONAL;
		$WM = CompetitionContextService::TYPE_WM;
		$EM = CompetitionContextService::TYPE_EM;
		$out = array();
		$add = function (array $texts, $type, array $phases) use (&$out) {
			foreach ($texts as $t) {
				foreach ($phases as $ph) {
					$out[] = array('competition_type' => $type, 'competition_phase' => $ph, 'message_text' => $t);
				}
			}
		};
		$add(array(
			'{ma1} und {ma2} stehen sich heute in einem wichtigen Ligaspiel gegenüber. Beide Teams kämpfen um wertvolle Punkte im Saisonverlauf, was diesem Spiel zusätzliche Bedeutung verleiht.',
			'Im Ligaalltag zählt jede Partie, und sowohl {ma1} als auch {ma2} wollen heute ein positives Ergebnis erzielen. Die Ausgangslage verspricht ein intensives Duell.',
			'Für {ma1} und {ma2} geht es heute um wichtige Punkte im Kampf um die Tabellenplätze. Ein Sieg könnte einen entscheidenden Unterschied machen.',
		), $L, array($N));
		$add(array(
			'Im Freundschaftsspiel stehen {ma1} und {ma2} auf dem Platz – oft geht es um Rhythmus und Experimente.',
			'Diese Partie hat Vorbereitungscharakter: {ma1} und {ma2} können taktische Varianten ausprobieren.',
			'Ohne Ligadruck treffen {ma1} und {ma2} aufeinander – dennoch wollen beide eine gute Vorstellung zeigen.',
		), $FR, array($N));
		$cupKo = array(
			'Im Pokalspiel zwischen {ma1} und {ma2} geht es um alles oder nichts. Eine Niederlage bedeutet das sofortige Aus – entsprechend hoch ist der Druck auf beide Teams.',
			'Der Pokal hat seine eigenen Gesetze, und genau das macht dieses Duell zwischen {ma1} und {ma2} so besonders. Jeder Fehler kann entscheidend sein.',
			'Ein einziges Spiel entscheidet über Weiterkommen oder Ausscheiden. {ma1} und {ma2} stehen unter enormem Druck.',
		);
		$add($cupKo, $C, array($K, $Q));
		$add(array(
			'Nur noch ein Schritt bis zum Finale: {ma1} trifft auf {ma2} im Halbfinale. Beide Teams stehen kurz vor einem möglichen Titelspiel.',
			'Die Bedeutung dieses Spiels ist enorm – der Sieger zieht ins Finale ein, während für den Verlierer der Traum endet.',
			'{ma1} und {ma2} kämpfen um den Einzug ins Finale. Spannung ist garantiert.',
		), $C, array($S));
		$add(array(
			'Finale! {ma1} trifft auf {ma2} im wichtigsten Spiel des Wettbewerbs. Beide Teams haben nur ein Ziel: den Titel.',
			'Die Bühne ist bereitet für ein großes Endspiel. {ma1} und {ma2} wollen Geschichte schreiben.',
			'Jetzt geht es um alles – wer holt den Pokal?',
		), $C, array($F));
		$add(array(
			'In der Gruppenphase der Champions League treffen {ma1} und {ma2} aufeinander. Beide Teams kämpfen um wichtige Punkte im Rennen um das Weiterkommen.',
			'Jeder Punkt zählt in der Gruppenphase, und sowohl {ma1} als auch {ma2} wissen um die Bedeutung dieses Spiels.',
			'Die Champions League bietet die große Bühne – {ma1} und {ma2} wollen sich hier beweisen.',
		), $CL, array(CompetitionContextService::PHASE_GROUP));
		$clKo = array(
			'Jetzt beginnt die entscheidende Phase: {ma1} trifft auf {ma2} in der K.-o.-Runde der Champions League.',
			'Eine Niederlage kann das Aus bedeuten – entsprechend vorsichtig, aber auch konzentriert werden beide Teams agieren.',
			'Die Spannung steigt: {ma1} und {ma2} kämpfen um den Einzug in die nächste Runde.',
		);
		$add($clKo, $CL, array($K, $Q));
		$add(array(
			'Nur noch ein Schritt bis zum Finale: {ma1} und {ma2} treffen im Halbfinale der Champions League aufeinander.',
			'Die Bedeutung dieses Spiels ist enorm – beide Teams stehen kurz vor dem größten Spiel der Saison.',
			'Ein Duell auf höchstem Niveau mit maximalem Druck.',
		), $CL, array($S));
		$add(array(
			'Finale der Champions League! {ma1} trifft auf {ma2} im größten Spiel des Vereinsfußballs.',
			'Die ganze Fußballwelt blickt auf dieses Duell. Nur ein Team wird am Ende triumphieren.',
			'Ein historisches Spiel steht bevor – wer krönt sich zum Champion?',
		), $CL, array($F));
		$add(array(
			'Auch in der Europa League geht es in der Gruppenphase um wichtige Punkte. {ma1} trifft auf {ma2} in einem richtungsweisenden Spiel.',
			'Beide Teams wollen sich eine gute Ausgangslage für die nächsten Spiele sichern.',
			'Die Gruppenphase der Europa League verlangt Konstanz – {ma1} und {ma2} wollen Boden gutmachen.',
		), $EL, array(CompetitionContextService::PHASE_GROUP));
		$elKo = array(
			'In der K.-o.-Phase der Europa League zählt nur der Sieg. {ma1} und {ma2} kämpfen um das Weiterkommen.',
			'Ein Fehler kann das Aus bedeuten – die Spannung ist entsprechend hoch.',
			'Jetzt geht es in der Europa League um alles – {ma1} und {ma2} müssen die Nerven behalten.',
		);
		$add($elKo, $EL, array($K, $Q));
		$add(array(
			'Finale in der Europa League! {ma1} und {ma2} stehen sich im Endspiel gegenüber.',
			'Beide Teams wollen den internationalen Titel gewinnen.',
			'Ein europäisches Endspiel mit besonderer Strahlkraft – {ma1} gegen {ma2}.',
		), $EL, array($F));
		$add(array(
			'Dieses Spiel dient vor allem der Vorbereitung. {ma1} und {ma2} nutzen die Partie, um Abläufe zu testen und Spieler zu integrieren.',
			'Das Ergebnis steht nicht im Vordergrund, sondern die Entwicklung der Mannschaft.',
			'Im Länderspiel-Modus geht es um Feintuning – {ma1} und {ma2} sammeln Eindrücke für die kommenden Aufgaben.',
		), $NA, array($N));
		$turnGroup = array(
			'In der Gruppenphase eines großen Turniers treffen {ma1} und {ma2} aufeinander. Jeder Punkt kann entscheidend sein.',
			'Die Ausgangslage ist eng – ein Sieg könnte einen großen Schritt Richtung K.-o.-Phase bedeuten.',
		);
		$add($turnGroup, $WM, array(CompetitionContextService::PHASE_GROUP));
		$add($turnGroup, $EM, array(CompetitionContextService::PHASE_GROUP));
		$turnKo = array(
			'Jetzt gibt es kein Zurück mehr: {ma1} trifft auf {ma2} im K.-o.-Spiel.',
			'Der Verlierer scheidet aus – entsprechend hoch ist der Druck.',
			'In der K.-o.-Phase zählt jede Minute – {ma1} und {ma2} sind gewarnt.',
		);
		$add($turnKo, $WM, array($K, $Q));
		$add($turnKo, $EM, array($K, $Q));
		$turnSemi = array(
			'Nur noch ein Schritt bis zum Finale: {ma1} und {ma2} kämpfen um den Einzug ins Endspiel.',
			'Die Spannung ist enorm – beide Teams stehen vor einem historischen Moment.',
			'Im Halbfinale des Turniers trifft Spitzenniveau auf maximale Konzentration.',
		);
		$add($turnSemi, $WM, array($S));
		$add($turnSemi, $EM, array($S));
		$turnFin = array(
			'Finale! {ma1} trifft auf {ma2} im wichtigsten Spiel des Turniers.',
			'Die ganze Nation steht hinter den Teams – jetzt geht es um alles.',
			'Wer schreibt Geschichte und holt den Titel?',
		);
		$add($turnFin, $WM, array($F));
		$add($turnFin, $EM, array($F));
		return $out;
	}

	private static function _insertCategoryIfEmpty(DbConnection $db, $category, $ctype, $cphase, array $texts) {
		if (!$db->connection) {
			return;
		}
		$esc = mysqli_real_escape_string($db->connection, (string) $category);
		$r = @$db->connection->query('SELECT id FROM `' . self::TBL . '` WHERE snippet_category = \'' . $esc . '\' LIMIT 1');
		if ($r && $r->num_rows > 0) {
			$r->free();
			return;
		}
		if ($r) {
			$r->free();
		}
		$sort = 0;
		foreach ($texts as $t) {
			$sort++;
			$ins = array(
				'snippet_category' => $category,
				'competition_type' => $ctype,
				'competition_phase' => $cphase,
				'message_text' => $t,
				'enabled' => '1',
				'sort_order' => (string) $sort,
			);
			try {
				$db->queryInsert($ins, self::TBL);
			} catch (Exception $e) {
			}
		}
	}

	public static function applyPreviewPlaceholders($text, array $vars) {
		$search = array();
		$repl = array();
		foreach ($vars as $k => $v) {
			if ($v === NULL) {
				continue;
			}
			$search[] = '{' . $k . '}';
			$repl[] = (string) $v;
		}
		if (!count($search)) {
			return (string) $text;
		}
		return str_replace($search, $repl, (string) $text);
	}

	public static function applyPlaceholders($text, $ma1, $ma2) {
		return self::applyPreviewPlaceholders($text, array(
			'ma1' => $ma1,
			'ma2' => $ma2,
		));
	}

	/**
	 * @param array $ctx competition_type, phase
	 * @return array<string,mixed>|null
	 */
	public static function pickRow(DbConnection $db, $snippetCategory, array $ctx) {
		self::ensureSchema($db);
		$cat = (string) $snippetCategory;
		if (!$db->connection) {
			return NULL;
		}
		$esc = mysqli_real_escape_string($db->connection, $cat);
		$where = "snippet_category = '" . $esc . "' AND enabled = 1";
		$result = $db->querySelect('*', self::TBL, $where);
		$rows = array();
		while ($row = $result->fetch_array()) {
			$rows[] = $row;
		}
		$result->free();
		if (!count($rows)) {
			return NULL;
		}
		if (!class_exists('CompetitionContextService')) {
			return $rows[SimulationHelper::getMagicNumber(0, count($rows) - 1)];
		}
		return CompetitionContextService::pickRandomRowWithFallback($rows, $ctx['competition_type'], $ctx['phase']);
	}

	/**
	 * Deterministic variant for stable preview text per match.
	 * Uses a hash seed instead of mt_rand(), so reloads won't change the story.
	 */
	public static function pickRowDeterministic(DbConnection $db, $snippetCategory, array $ctx, int $seed) {
		self::ensureSchema($db);
		if (!$db || !$db->connection) {
			return NULL;
		}

		$cat = (string) $snippetCategory;
		$esc = mysqli_real_escape_string($db->connection, $cat);
		$result = @$db->connection->query(
			"SELECT * FROM `" . self::TBL . "` WHERE snippet_category = '" . $esc . "' AND enabled = 1 ORDER BY id ASC"
		);
		if (!$result) {
			return NULL;
		}
		$rows = array();
		while ($row = $result->fetch_array()) {
			$rows[] = $row;
		}
		$result->free();

		if (!count($rows)) {
			return NULL;
		}

		$ids = CompetitionContextService::selectMessageIdsWithFallback(
			$rows,
			isset($ctx['competition_type']) ? $ctx['competition_type'] : '',
			isset($ctx['phase']) ? $ctx['phase'] : ''
		);
		if (!count($ids)) {
			return NULL;
		}

		sort($ids, SORT_NUMERIC);
		$catSeed = (int) (abs(crc32($seed . '|' . $cat . '|' . (string) ($ctx['competition_type'] ?? '') . '|' . (string) ($ctx['phase'] ?? ''))) % 2147483647);
		$pickIdx = (int) ($catSeed % count($ids));
		$pickId = (int) $ids[$pickIdx];

		foreach ($rows as $row) {
			if ((int) $row['id'] === $pickId) {
				return $row;
			}
		}
		return NULL;
	}

	private static function makeUsageContextKey(array $match, array $ctx) {
		$league = isset($match['match_league_id']) ? (int) $match['match_league_id'] : 0;
		$season = isset($match['match_season_id']) ? (int) $match['match_season_id'] : 0;
		$ct = isset($ctx['competition_type']) ? (string) $ctx['competition_type'] : 'all';
		$ph = isset($ctx['phase']) ? (string) $ctx['phase'] : 'all';
		return 'l' . $league . '|s' . $season . '|ct:' . $ct . '|ph:' . $ph;
	}

	private static function getRecentUsedTextIds(DbConnection $db, $contextKey, $snippetCategory, $limit = 3) {
		self::ensureUsageSchema($db);
		if (!$db || !$db->connection) {
			return array();
		}
		$ctxEsc = mysqli_real_escape_string($db->connection, (string) $contextKey);
		$catEsc = mysqli_real_escape_string($db->connection, (string) $snippetCategory);
		$lim = max(1, (int) $limit);
		$r = @$db->connection->query(
			"SELECT `text_id` FROM `" . self::TBL_TEXT_USAGE . "` WHERE `context_key` = '" . $ctxEsc
				. "' AND `snippet_category` = '" . $catEsc . "' ORDER BY `used_at` DESC, `id` DESC LIMIT " . $lim
		);
		if (!$r) {
			return array();
		}
		$out = array();
		while ($row = $r->fetch_array()) {
			$out[] = (int) $row['text_id'];
		}
		$r->free();
		return array_values(array_unique($out));
	}

	private static function recordTextUsage(DbConnection $db, $contextKey, $snippetCategory, $textId) {
		$textId = (int) $textId;
		if ($textId < 1 || !$db || !$db->connection) {
			return;
		}
		self::ensureUsageSchema($db);
		$ctxEsc = mysqli_real_escape_string($db->connection, (string) $contextKey);
		$catEsc = mysqli_real_escape_string($db->connection, (string) $snippetCategory);
		$t = (int) time();
		@$db->connection->query(
			"INSERT INTO `" . self::TBL_TEXT_USAGE . "` (`context_key`,`snippet_category`,`text_id`,`used_at`) VALUES ('"
				. $ctxEsc . "','" . $catEsc . "'," . $textId . "," . $t . ")"
		);
	}

	private static function rowWeight(array $row, $snippetCategory) {
		$text = isset($row['message_text']) ? mb_strtolower((string) $row['message_text']) : '';
		$w = 10.0; // Standard
		if (in_array($snippetCategory, array(self::CAT_STORY_SERIES_STATS, self::CAT_PLAYTYPE_UPSET, self::CAT_MSIT_DISMISSAL), TRUE)) {
			$w = 5.0; // Spezielle/extreme Texte
		}
		if (mb_strpos($text, 'historisch') !== FALSE || mb_strpos($text, 'alles oder nichts') !== FALSE || mb_strpos($text, 'finale') !== FALSE) {
			$w = min($w, 2.0); // Selten
		}
		return $w;
	}

	private static function pickWeightedRowDeterministic(DbConnection $db, $snippetCategory, array $ctx, int $seed, $salt, array $excludeIds = array()) {
		self::ensureSchema($db);
		if (!$db || !$db->connection) {
			return NULL;
		}
		$cat = (string) $snippetCategory;
		$esc = mysqli_real_escape_string($db->connection, $cat);
		$result = @$db->connection->query(
			"SELECT * FROM `" . self::TBL . "` WHERE snippet_category = '" . $esc . "' AND enabled = 1 ORDER BY id ASC"
		);
		if (!$result) {
			return NULL;
		}
		$rows = array();
		while ($row = $result->fetch_array()) {
			$rows[] = $row;
		}
		$result->free();
		if (!count($rows)) {
			return NULL;
		}
		$ids = CompetitionContextService::selectMessageIdsWithFallback(
			$rows,
			isset($ctx['competition_type']) ? $ctx['competition_type'] : '',
			isset($ctx['phase']) ? $ctx['phase'] : ''
		);
		if (!count($ids)) {
			return NULL;
		}
		$allowed = array();
		foreach ($rows as $row) {
			$id = (int) $row['id'];
			if (!in_array($id, $ids, TRUE)) {
				continue;
			}
			if (count($excludeIds) && in_array($id, $excludeIds, TRUE)) {
				continue;
			}
			$allowed[] = $row;
		}
		if (!count($allowed)) {
			foreach ($rows as $row) {
				$id = (int) $row['id'];
				if (in_array($id, $ids, TRUE)) {
					$allowed[] = $row;
				}
			}
		}
		if (!count($allowed)) {
			return NULL;
		}
		$best = NULL;
		$bestScore = -1.0;
		foreach ($allowed as $row) {
			$id = (int) $row['id'];
			$w = self::rowWeight($row, $cat);
			$h = (int) (abs(crc32($seed . '|' . $salt . '|id:' . $id)) % 1000000);
			$rand01 = ((float) $h) / 1000000.0;
			$score = $rand01 * $w;
			if ($score > $bestScore) {
				$bestScore = $score;
				$best = $row;
			}
		}
		return $best;
	}

	private static function determinePlaytypeByStrength(DbConnection $db, array $match, array $histHome, array $histGuest) {
		$homeId = isset($match['match_home_id']) ? (int) $match['match_home_id'] : 0;
		$guestId = isset($match['match_guest_id']) ? (int) $match['match_guest_id'] : 0;
		if ($homeId < 1 || $guestId < 1) {
			return 'open';
		}
		$r = $db->querySelect('id,strength', 'verein', 'id = %d OR id = %d', array($homeId, $guestId));
		$s = array($homeId => 50.0, $guestId => 50.0);
		while ($row = $r->fetch_array()) {
			$s[(int) $row['id']] = (float) $row['strength'];
		}
		$r->free();
		$avg = max(1.0, (($s[$homeId] + $s[$guestId]) / 2.0));
		$deltaPct = (abs($s[$homeId] - $s[$guestId]) / $avg) * 100.0;
		$homeFav = ($s[$homeId] >= $s[$guestId]);
		$type = 'very_open';
		if ($deltaPct > 15.0) {
			$type = 'favorite';
		} elseif ($deltaPct >= 5.0) {
			$type = 'open';
		}
		$fh = MatchPreviewDataService::countResultsInLastN($histHome, $homeId, 5);
		$fg = MatchPreviewDataService::countResultsInLastN($histGuest, $guestId, 5);
		$homePts = ($fh['w'] * 3) + $fh['d'];
		$guestPts = ($fg['w'] * 3) + $fg['d'];
		$underdogFormLead = (($homeFav && ($guestPts - $homePts) >= 4) || (!$homeFav && ($homePts - $guestPts) >= 4));
		if ($underdogFormLead) {
			$type = 'upset';
		}
		return $type;
	}

	private static function deterministicInt(int $seed, string $salt, int $min, int $max): int {
		if ($min > $max) {
			$tmp = $min;
			$min = $max;
			$max = $tmp;
		}
		if ($min === $max) {
			return $min;
		}
		$span = $max - $min + 1;
		$h = (int) (abs(crc32($seed . '|' . $salt)) % 2147483647);
		return $min + (int) ($h % $span);
	}

	/**
	 * @return string[]|null Vollständige Story inkl. Disclaimer, oder NULL → Legacy
	 */
	public static function composeStoryParagraphs(DbConnection $db, I18n $i18n, array $match, array $ranks,
			array $histHome, array $histGuest, array $h2hSummary, $leagueTeamCount = 0) {
		self::ensureSchema($db);
		self::seedDefaultsIfEmpty($db);
		self::ensureExtendedPreviewSnippets($db);
		if (!self::hasAnyRows($db)) {
			return NULL;
		}

		$ctx = CompetitionContextService::contextFromMatchRecord($match);
		$usageContextKey = self::makeUsageContextKey($match, $ctx);
		$mid = (int) ($match['match_id'] ?? 0);
		if ($mid > 0) {
			$storySeed = (int) (abs(crc32('mpv|' . (string) $mid)) % 2147483647);
			if ($storySeed < 1) {
				$storySeed = $mid;
			}
		} else {
			$storySeed = (int) (abs(crc32(
				'mpv|0|' . (string) ($match['match_home_id'] ?? '0') . '|' . (string) ($match['match_guest_id'] ?? '0')
					. '|' . (string) ($match['match_season_id'] ?? '0')
			)) % 2147483647);
			if ($storySeed < 1) {
				$storySeed = 1;
			}
		}
		$hn = $match['match_home_name'];
		$gn = $match['match_guest_name'];
		$homeId = (int) $match['match_home_id'];
		$guestId = (int) $match['match_guest_id'];
		$hr = (int) $ranks['homeRank'];
		$gr = (int) $ranks['guestRank'];

		$interimH = self::_interimForTeam($db, $homeId);
		$interimG = self::_interimForTeam($db, $guestId);

		$kindH = NULL;
		$kindG = NULL;
		if (class_exists('MatchPreviewManagerSituationService')) {
			$ctxClubH = MatchPreviewDataService::getClubManagerPreviewContext($db, $homeId);
			$ctxClubG = MatchPreviewDataService::getClubManagerPreviewContext($db, $guestId);
			if ($ctxClubH) {
				$kindH = MatchPreviewManagerSituationService::classify($match, $histHome, $homeId, $hr, $leagueTeamCount, $ctxClubH);
			}
			if ($ctxClubG) {
				$kindG = MatchPreviewManagerSituationService::classify($match, $histGuest, $guestId, $gr, $leagueTeamCount, $ctxClubG);
			}
		}

		$fh = MatchPreviewDataService::countResultsInLastN($histHome, $homeId, MatchPreviewDataService::FORM_MATCHES);
		$fg = MatchPreviewDataService::countResultsInLastN($histGuest, $guestId, MatchPreviewDataService::FORM_MATCHES);
		$formH = MatchPreviewDataService::formatFormSdn($i18n, $histHome, $homeId);
		$formG = MatchPreviewDataService::formatFormSdn($i18n, $histGuest, $guestId);
		$serH = MatchPreviewDataService::getPrimaryStreakPhrase($i18n, $histHome, $homeId);
		$serG = MatchPreviewDataService::getPrimaryStreakPhrase($i18n, $histGuest, $guestId);
		$baseVars = array('ma1' => $hn, 'ma2' => $gn, 'form1' => $formH, 'form2' => $formG, 'serie1' => $serH, 'serie2' => $serG);

		$lines = array();
		$addLine = function ($row, array $vars, $category = '') use (&$lines, $db, $usageContextKey) {
			if (!$row || !isset($row['message_text'])) {
				return;
			}
			$t = trim(self::applyPreviewPlaceholders($row['message_text'], $vars));
			if (strlen($t)) {
				$lines[] = $t;
				if ($category && isset($row['id'])) {
					self::recordTextUsage($db, $usageContextKey, $category, (int) $row['id']);
				}
			}
		};
		$genRecent = self::getRecentUsedTextIds($db, $usageContextKey, self::CAT_STORY_COMPETITION, 3);
		$gen = self::pickWeightedRowDeterministic($db, self::CAT_STORY_COMPETITION, $ctx, $storySeed, 'competition_required', $genRecent);
		if (!$gen) {
			return NULL;
		}
		$addLine($gen, $baseVars, self::CAT_STORY_COMPETITION);

		$narr = self::_narrativeStrongWeak($homeId, $guestId, $hn, $gn, $histHome, $histGuest, $hr, $gr);
		$strongId = $narr['homeIsStrong'] ? $homeId : $guestId;
		$weakId = $narr['homeIsStrong'] ? $guestId : $homeId;
		$formStrong = MatchPreviewDataService::formatFormSdn($i18n, $narr['strongHist'], $strongId);
		$formWeak = MatchPreviewDataService::formatFormSdn($i18n, $narr['weakHist'], $weakId);
		$serStrong = MatchPreviewDataService::getPrimaryStreakPhrase($i18n, $narr['strongHist'], $strongId);
		$serWeak = MatchPreviewDataService::getPrimaryStreakPhrase($i18n, $narr['weakHist'], $weakId);

		$storyReady = ($fh['played'] >= 2 || $fg['played'] >= 2 || ($hr > 0 && $gr > 0));
		if ($storyReady) {
			$storyRecent = self::getRecentUsedTextIds($db, $usageContextKey, self::CAT_STORY_LONG_MAIN, 3);
			$rowStory = self::pickWeightedRowDeterministic($db, self::CAT_STORY_LONG_MAIN, $ctx, $storySeed, 'main_story', $storyRecent);
			if ($rowStory) {
				$addLine($rowStory, array(
					'ma1' => $narr['strongName'],
					'ma2' => $narr['weakName'],
					'form1' => $formStrong,
					'form2' => $formWeak,
					'serie1' => $serStrong,
					'serie2' => $serWeak,
				), self::CAT_STORY_LONG_MAIN);
			}
			$addStats = (self::deterministicInt($storySeed, 'optional_stats', 0, 99) < 50);
			if ($addStats) {
				$serRecent = self::getRecentUsedTextIds($db, $usageContextKey, self::CAT_STORY_SERIES_STATS, 3);
				$rowSer = self::pickWeightedRowDeterministic($db, self::CAT_STORY_SERIES_STATS, $ctx, $storySeed, 'optional_stats', $serRecent);
			} else {
				$rowSer = NULL;
			}
			if ($rowSer && self::deterministicInt($storySeed, 'optional_stats_gate', 0, 99) < 30) {
				$addLine($rowSer, array(
					'ma1' => $narr['strongName'],
					'ma2' => $narr['weakName'],
					'form1' => $formStrong,
					'form2' => $formWeak,
					'serie1' => $serStrong,
					'serie2' => $serWeak,
				), self::CAT_STORY_SERIES_STATS);
			}
		}

		if ($ct === CompetitionContextService::TYPE_FRIENDLY) {
			$friendlyPools = array(
				self::CAT_FRIENDLY_GENERAL_LONG,
				self::CAT_FRIENDLY_ROTATION,
				self::CAT_FRIENDLY_MOTIVATION,
				self::CAT_FRIENDLY_FORM_RHYTHM,
				self::CAT_FRIENDLY_COMBO,
			);
			if ($hr > 0 && $gr > 0 && abs($hr - $gr) >= 3) {
				$friendlyPools[] = self::CAT_FRIENDLY_STRENGTH_GAP;
			}
			$pick = $friendlyPools[self::deterministicInt($storySeed, 'friendly_pool_pick', 0, count($friendlyPools) - 1)];
			$addLine(self::pickRowDeterministic($db, $pick, $ctx, $storySeed), $baseVars);

			// Friendly-Feintuning: zusätzlicher Kontext aus Form + Serien.
			$formPtsH = ($fh['w'] * 3) + $fh['d'];
			$formPtsG = ($fg['w'] * 3) + $fg['d'];
			if ($fh['played'] >= 2 && $fg['played'] >= 2) {
				if (abs($formPtsH - $formPtsG) >= 4) {
					$lines[] = $i18n->getMessage('matchpreview_friendly_trend_gap', array($hn, $formH, $gn, $formG));
				} else {
					$lines[] = $i18n->getMessage('matchpreview_friendly_trend_balanced', array($hn, $gn, $formH, $formG));
				}
			}
			$serieNone = $i18n->getMessage('matchpreview_placeholder_serie_none');
			if ($serH !== $serieNone || $serG !== $serieNone) {
				$lines[] = $i18n->getMessage('matchpreview_friendly_series_focus', array($hn, $serH, $gn, $serG));
			}
		}

		if ((int) $leagueTeamCount > 0 && isset($match['match_type']) && $match['match_type'] === 'league'
				&& $hr > 0 && $gr > 0 && abs($hr - $gr) >= 2) {
			$favIsHome = ($hr < $gr);
			$weakKind = $favIsHome ? $kindG : $kindH;
			if ($weakKind === 'pressure' || $weakKind === 'dismissal') {
				$favName = $favIsHome ? $hn : $gn;
				$weakName = $favIsHome ? $gn : $hn;
				$combo = self::pickRowDeterministic($db, self::CAT_MSIT_STORY_COMBO, $ctx, $storySeed);
				if (!$combo) {
					$combo = self::pickRowDeterministic($db, self::CAT_MSIT_CROSS_FAV_PRESSURE, $ctx, $storySeed);
				}
				if ($combo) {
					$addLine($combo, array(
						'ma1' => $favName,
						'ma2' => $weakName,
						'form1' => $favIsHome ? $formH : $formG,
						'form2' => $favIsHome ? $formG : $formH,
						'serie1' => $favIsHome ? $serH : $serG,
						'serie2' => $favIsHome ? $serG : $serH,
					));
				}
			}
		}

		$ct = $ctx['competition_type'];
		$ph = $ctx['phase'];

		if ($ph === CompetitionContextService::PHASE_FINAL) {
			$addLine(self::pickRowDeterministic($db, self::CAT_TONE_FINAL, $ctx, $storySeed), array('ma1' => $hn, 'ma2' => $gn));
		}

		if ($ct === CompetitionContextService::TYPE_FRIENDLY) {
			$addLine(self::pickRowDeterministic($db, self::CAT_TONE_FRIENDLY, $ctx, $storySeed), array('ma1' => $hn, 'ma2' => $gn));
		} elseif ($ct === CompetitionContextService::TYPE_CUP) {
			$addLine(self::pickRowDeterministic($db, self::CAT_TONE_CUP, $ctx, $storySeed), array('ma1' => $hn, 'ma2' => $gn));
		} elseif ($ct === CompetitionContextService::TYPE_CL) {
			$addLine(self::pickRowDeterministic($db, self::CAT_TONE_CL, $ctx, $storySeed), array('ma1' => $hn, 'ma2' => $gn));
		} elseif ($ct === CompetitionContextService::TYPE_EL) {
			$addLine(self::pickRowDeterministic($db, self::CAT_TONE_EL, $ctx, $storySeed), array('ma1' => $hn, 'ma2' => $gn));
		} elseif ($ct === CompetitionContextService::TYPE_WM || $ct === CompetitionContextService::TYPE_EM) {
			if ($ph === CompetitionContextService::PHASE_GROUP) {
				$addLine(self::pickRowDeterministic($db, self::CAT_TONE_WM_EM_GROUP, $ctx, $storySeed), array('ma1' => $hn, 'ma2' => $gn));
			} elseif ($ph === CompetitionContextService::PHASE_KO || $ph === CompetitionContextService::PHASE_QUARTER
					|| $ph === CompetitionContextService::PHASE_SEMI) {
				$addLine(self::pickRowDeterministic($db, self::CAT_TONE_WM_EM_KO, $ctx, $storySeed), array('ma1' => $hn, 'ma2' => $gn));
			}
		}

		$leaguePlaytypeDone = FALSE;
		if (self::deterministicInt($storySeed, 'playtype_include', 0, 99) < 80) {
			$ptype = self::determinePlaytypeByStrength($db, $match, $histHome, $histGuest);
			$cat = self::CAT_PLAYTYPE_EVEN;
			if ($ptype === 'favorite') {
				$cat = self::CAT_PLAYTYPE_FAVORITE;
			} elseif ($ptype === 'upset') {
				$cat = self::CAT_PLAYTYPE_UPSET;
			}
			$ptRecent = self::getRecentUsedTextIds($db, $usageContextKey, $cat, 3);
			$pt = self::pickWeightedRowDeterministic($db, $cat, $ctx, $storySeed, 'playtype', $ptRecent);
			if ($pt) {
				$addLine($pt, $baseVars, $cat);
				$leaguePlaytypeDone = TRUE;
			}
		}

		if (!$leaguePlaytypeDone && isset($match['match_type']) && $match['match_type'] === 'league' && $hr > 0 && $gr > 0 && abs($hr - $gr) >= 2) {
			if ($hr < $gr) {
				$addLine(self::pickRowDeterministic($db, self::CAT_FAVORITE, $ctx, $storySeed), array('ma1' => $hn, 'ma2' => $gn), self::CAT_FAVORITE);
			} else {
				$addLine(self::pickRowDeterministic($db, self::CAT_FAVORITE, $ctx, $storySeed), array('ma1' => $gn, 'ma2' => $hn), self::CAT_FAVORITE);
			}
		}
		$bothStrong = ($fh['played'] >= 3 && $fg['played'] >= 3 && $fh['w'] >= 2 && $fg['w'] >= 2 && $fh['l'] <= 1 && $fg['l'] <= 1);
		$strongH = ($fh['played'] >= 3 && $fh['w'] >= 3 && $fh['l'] === 0);
		$strongG = ($fg['played'] >= 3 && $fg['w'] >= 3 && $fg['l'] === 0);
		$weakH = ($fh['played'] >= 3 && $fh['l'] >= 3);
		$weakG = ($fg['played'] >= 3 && $fg['l'] >= 3);

		if ($bothStrong) {
			$addLine(self::pickRowDeterministic($db, self::CAT_FORM_POS, $ctx, $storySeed), $baseVars);
		} elseif ($strongH && !$strongG) {
			$addLine(self::pickRowDeterministic($db, self::CAT_FORM_POS, $ctx, $storySeed), $baseVars);
		} elseif ($strongG && !$strongH) {
			$addLine(self::pickRowDeterministic($db, self::CAT_FORM_POS, $ctx, $storySeed), array('ma1' => $gn, 'ma2' => $hn, 'form1' => $formG, 'form2' => $formH, 'serie1' => $serG, 'serie2' => $serH));
		}

		if ($weakH && $weakG && $fh['played'] >= 3 && $fg['played'] >= 3) {
			$addLine(self::pickRowDeterministic($db, self::CAT_FORM_NEG, $ctx, $storySeed), $baseVars);
		} elseif ($weakH && !$weakG) {
			$addLine(self::pickRowDeterministic($db, self::CAT_FORM_NEG, $ctx, $storySeed), $baseVars);
		} elseif ($weakG && !$weakH) {
			$addLine(self::pickRowDeterministic($db, self::CAT_FORM_NEG, $ctx, $storySeed), array('ma1' => $gn, 'ma2' => $hn, 'form1' => $formG, 'form2' => $formH, 'serie1' => $serG, 'serie2' => $serH));
		}

		if ($interimH && $kindH !== 'new_coach') {
			$addLine(self::pickRowDeterministic($db, self::CAT_COACH_CHANGE, $ctx, $storySeed), $baseVars);
		}
		if ($interimG && $kindG !== 'new_coach') {
			$addLine(self::pickRowDeterministic($db, self::CAT_COACH_CHANGE, $ctx, $storySeed), array('ma1' => $gn, 'ma2' => $hn, 'form1' => $formG, 'form2' => $formH, 'serie1' => $serG, 'serie2' => $serH));
		}

		$wlH = MatchPreviewDataService::countWinlessStreak($histHome, $homeId);
		$wlG = MatchPreviewDataService::countWinlessStreak($histGuest, $guestId);
		if (!$interimH && $wlH >= MatchPreviewDataService::STREAK_MIN_GAMES && !in_array($kindH, array('pressure', 'dismissal'), TRUE)) {
			$addLine(self::pickRowDeterministic($db, self::CAT_MANAGER_PRESSURE, $ctx, $storySeed), $baseVars);
		}
		if (!$interimG && $wlG >= MatchPreviewDataService::STREAK_MIN_GAMES && !in_array($kindG, array('pressure', 'dismissal'), TRUE)) {
			$addLine(self::pickRowDeterministic($db, self::CAT_MANAGER_PRESSURE, $ctx, $storySeed), array('ma1' => $gn, 'ma2' => $hn, 'form1' => $formG, 'form2' => $formH, 'serie1' => $serG, 'serie2' => $serH));
		}

		$managerCatByKind = array(
			'dismissal' => self::CAT_MSIT_DISMISSAL,
			'pressure' => self::CAT_MSIT_PRESSURE,
			'new_coach' => self::CAT_MSIT_NEW_COACH,
			'positive' => self::CAT_MSIT_POSITIVE,
		);
		$severity = array('dismissal' => 4, 'pressure' => 3, 'new_coach' => 2, 'positive' => 1);
		$focus = NULL;
		if ($kindH && isset($severity[$kindH])) {
			$focus = array('kind' => $kindH, 'club' => $hn, 'opp' => $gn, 'score' => $severity[$kindH]);
		}
		if ($kindG && isset($severity[$kindG])) {
			$cand = array('kind' => $kindG, 'club' => $gn, 'opp' => $hn, 'score' => $severity[$kindG]);
			if (!$focus || $cand['score'] > $focus['score']) {
				$focus = $cand;
			}
		}
		if ($focus && isset($managerCatByKind[$focus['kind']])) {
			$mCat = $managerCatByKind[$focus['kind']];
			$mr = self::getRecentUsedTextIds($db, $usageContextKey, $mCat, 3);
			$addLine(
				self::pickWeightedRowDeterministic($db, $mCat, $ctx, $storySeed, 'manager_kind', $mr),
				array(
					'club' => $focus['club'],
					'opp' => $focus['opp'],
					'ma1' => $focus['club'],
					'ma2' => $focus['opp'],
					'form1' => $formH,
					'form2' => $formG,
					'serie1' => $serH,
					'serie2' => $serG,
				),
				$mCat
			);
		}

		if ($h2hSummary['total'] >= 2) {
			$lines[] = $i18n->getMessage('matchpreview_story_h2h', array(
				(string) $h2hSummary['total'],
				$h2hSummary['home_name'],
				(string) $h2hSummary['wins_home'],
				(string) $h2hSummary['draws'],
				$h2hSummary['guest_name'],
				(string) $h2hSummary['wins_guest'],
			));
		}

		$defH = MatchPreviewDataService::countDefensiveLeaksLastN($histHome, $homeId, MatchPreviewDataService::FORM_MATCHES);
		$defG = MatchPreviewDataService::countDefensiveLeaksLastN($histGuest, $guestId, MatchPreviewDataService::FORM_MATCHES);
		if ($defG >= 3 && $defH < 3) {
			$lines[] = $i18n->getMessage('matchpreview_story_def_weak', $gn);
		} elseif ($defH >= 3 && $defG < 3) {
			$lines[] = $i18n->getMessage('matchpreview_story_def_weak', $hn);
		}

		$scrH = MatchPreviewDataService::countConsecutiveScoringGames($histHome, $homeId);
		if ($scrH >= 6) {
			$lines[] = $i18n->getMessage('matchpreview_story_scoring_run', array($hn, (string) $scrH));
		}
		$scrG = MatchPreviewDataService::countConsecutiveScoringGames($histGuest, $guestId);
		if ($scrG >= 6) {
			$lines[] = $i18n->getMessage('matchpreview_story_scoring_run', array($gn, (string) $scrG));
		}

		$lines = array_values(array_unique($lines));
		$lines[] = $i18n->getMessage('matchpreview_story_disclaimer');
		return $lines;
	}

	/**
	 * ma1 = stärkere Ausgangslage (Tabellenplatz, sonst Form-Punkte), ma2 = schwächere.
	 *
	 * @return array strongName, weakName, strongHist, weakHist, homeIsStrong
	 */
	private static function _narrativeStrongWeak($homeId, $guestId, $hn, $gn, array $histHome, array $histGuest, $hr, $gr) {
		$fh = MatchPreviewDataService::countResultsInLastN($histHome, $homeId, MatchPreviewDataService::FORM_MATCHES);
		$fg = MatchPreviewDataService::countResultsInLastN($histGuest, $guestId, MatchPreviewDataService::FORM_MATCHES);
		$homeBetter = TRUE;
		if ($hr > 0 && $gr > 0) {
			if ($hr < $gr) {
				$homeBetter = TRUE;
			} elseif ($gr < $hr) {
				$homeBetter = FALSE;
			} else {
				$ph = $fh['w'] * 3 + $fh['d'];
				$pg = $fg['w'] * 3 + $fg['d'];
				$homeBetter = ($ph >= $pg);
			}
		} elseif ($gr > 0 && $hr === 0) {
			$homeBetter = FALSE;
		} elseif ($hr > 0 && $gr === 0) {
			$homeBetter = TRUE;
		} else {
			$ph = $fh['w'] * 3 + $fh['d'];
			$pg = $fg['w'] * 3 + $fg['d'];
			$homeBetter = ($ph >= $pg);
		}
		if ($homeBetter) {
			return array(
				'strongName' => $hn,
				'weakName' => $gn,
				'strongHist' => $histHome,
				'weakHist' => $histGuest,
				'homeIsStrong' => TRUE,
			);
		}
		return array(
			'strongName' => $gn,
			'weakName' => $hn,
			'strongHist' => $histGuest,
			'weakHist' => $histHome,
			'homeIsStrong' => FALSE,
		);
	}

	private static function _interimForTeam(DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return FALSE;
		}
		$r = $db->querySelect('interimmanager', 'verein', 'id = %d', $teamId, 1);
		$row = $r->fetch_array();
		$r->free();
		return $row && isset($row['interimmanager']) && ($row['interimmanager'] === '1' || $row['interimmanager'] === 1);
	}

	private static function _r($cat, $ctype, $cphase, $text) {
		return array(
			'snippet_category' => $cat,
			'competition_type' => $ctype,
			'competition_phase' => $cphase,
			'message_text' => $text,
		);
	}

	private static function _seedDataset() {
		$all = CompetitionContextService::TYPE_ALL;
		$phAll = CompetitionContextService::PHASE_ALL;
		$f = CompetitionContextService::TYPE_FRIENDLY;
		$cup = CompetitionContextService::TYPE_CUP;
		$cl = CompetitionContextService::TYPE_CL;
		$el = CompetitionContextService::TYPE_EL;
		$wm = CompetitionContextService::TYPE_WM;
		$em = CompetitionContextService::TYPE_EM;
		$gr = CompetitionContextService::PHASE_GROUP;
		$ko = CompetitionContextService::PHASE_KO;
		$fin = CompetitionContextService::PHASE_FINAL;
		$rows = array();

		$gl = array(
			'{ma1} empfängt heute {ma2} zu einem spannenden Duell. Beide Teams gehen mit klaren Zielen in die Partie und wollen wichtige Punkte sichern.',
			'Ein interessantes Aufeinandertreffen steht bevor: {ma1} trifft auf {ma2}. Die Ausgangslage verspricht ein intensives und umkämpftes Spiel.',
			'Die Fans dürfen sich auf ein packendes Spiel freuen, wenn {ma1} auf {ma2} trifft. Beide Teams haben in dieser Saison bereits ihre Qualität gezeigt.',
			'{ma1} steht heute vor einer wichtigen Aufgabe gegen {ma2}. Die Partie könnte richtungsweisend für den weiteren Saisonverlauf sein.',
			'Wenn {ma1} auf {ma2} trifft, ist Spannung garantiert. Beide Teams wollen heute ihre Stärken unter Beweis stellen.',
			'{ma1} und {ma2} stehen sich heute in einem Duell gegenüber, das viel Intensität verspricht. Kleinigkeiten könnten den Unterschied machen.',
			'Ein Spiel mit viel Potenzial erwartet uns heute. {ma1} trifft auf {ma2} und beide Teams brauchen Punkte.',
			'Heute kommt es zum Duell zwischen {ma1} und {ma2}. Die Voraussetzungen für ein spannendes Spiel sind gegeben.',
			'Die Partie zwischen {ma1} und {ma2} verspricht Fußball auf gutem Niveau. Beide Teams haben ihre Qualitäten.',
			'{ma1} geht heute gegen {ma2} an den Start. Beide Mannschaften wollen ihre Fans mit einer starken Leistung überzeugen.',
		);
		foreach ($gl as $t) {
			$rows[] = self::_r(self::CAT_GENERAL_LONG, $all, $phAll, $t);
		}

		$fav = array(
			'{ma1} geht als Favorit in dieses Spiel, doch {ma2} wird alles daransetzen, dagegenzuhalten.',
			'Die Rollen sind vor diesem Spiel klar verteilt: {ma1} gilt als Favorit, während {ma2} auf eine Überraschung hofft.',
			'Auf dem Papier hat {ma1} die besseren Voraussetzungen, doch {ma2} ist nicht zu unterschätzen.',
			'{ma1} bringt mehr Qualität mit in dieses Duell, aber {ma2} könnte für Probleme sorgen.',
			'Die Ausgangslage spricht für {ma1}, doch {ma2} wird alles investieren, um dagegenzuhalten.',
		);
		foreach ($fav as $t) {
			$rows[] = self::_r(self::CAT_FAVORITE, $all, $phAll, $t);
		}

		$fp = array(
			'{ma1} befindet sich aktuell in starker Form und will diese Serie fortsetzen.',
			'{ma2} konnte zuletzt mehrere Spiele gewinnen und geht mit Selbstvertrauen in die Partie.',
			'Beide Teams präsentieren sich aktuell in guter Verfassung.',
			'{ma1} zeigt sich zuletzt sehr stabil und tritt entsprechend selbstbewusst auf.',
			'{ma2} hat aktuell einen guten Lauf und möchte diesen weiter ausbauen.',
		);
		foreach ($fp as $t) {
			$rows[] = self::_r(self::CAT_FORM_POS, $all, $phAll, $t);
		}

		$fn = array(
			'{ma1} hatte zuletzt Probleme und steht unter Druck, wieder bessere Leistungen zu zeigen.',
			'{ma2} sucht aktuell nach Stabilität und muss sich steigern.',
			'Die letzten Ergebnisse von {ma1} waren nicht zufriedenstellend.',
			'{ma2} steckt aktuell in einer schwierigen Phase.',
			'Beide Teams hatten zuletzt Schwierigkeiten, konstante Leistungen zu zeigen.',
		);
		foreach ($fn as $t) {
			$rows[] = self::_r(self::CAT_FORM_NEG, $all, $phAll, $t);
		}

		$mp = array(
			'Beim {ma1} steht der Manager aktuell unter Druck. Die Ergebnisse müssen sich verbessern.',
			'Die Situation bei {ma2} ist angespannt. Der Vorstand erwartet eine Reaktion.',
			'Eine weitere Niederlage könnte für {ma1} ernsthafte Konsequenzen haben.',
			'Der Druck auf den Trainer von {ma2} wächst zunehmend.',
			'Dieses Spiel könnte entscheidend für die Zukunft des Trainers von {ma1} sein.',
		);
		foreach ($mp as $t) {
			$rows[] = self::_r(self::CAT_MANAGER_PRESSURE, $all, $phAll, $t);
		}

		$cc = array(
			'{ma1} tritt heute erstmals unter neuer Leitung an und hofft auf einen positiven Effekt.',
			'Nach dem Trainerwechsel will {ma2} ein neues Kapitel starten.',
			'Ein neuer Trainer soll bei {ma1} frischen Wind bringen.',
			'{ma2} steht vor einem Neustart nach Veränderungen auf der Trainerposition.',
		);
		foreach ($cc as $t) {
			$rows[] = self::_r(self::CAT_COACH_CHANGE, $all, $phAll, $t);
		}

		$tf = array(
			'Dieses Spiel hat Testspielcharakter. {ma1} und {ma2} nutzen die Partie zur Vorbereitung.',
			'Im Freundschaftsspiel zwischen {ma1} und {ma2} steht vor allem die Abstimmung im Fokus.',
			'Ergebnisse sind hier zweitrangig – beide Teams wollen Abläufe testen.',
			'{ma1} und {ma2} probieren heute verschiedene taktische Varianten aus.',
		);
		foreach ($tf as $t) {
			$rows[] = self::_r(self::CAT_TONE_FRIENDLY, $f, $phAll, $t);
		}

		$tc = array(
			'Im Pokalspiel zwischen {ma1} und {ma2} geht es um alles oder nichts.',
			'Ein Spiel entscheidet über Weiterkommen oder Ausscheiden – Spannung ist garantiert.',
			'Der Pokal hat seine eigenen Gesetze, und {ma2} hofft auf eine Überraschung gegen {ma1}.',
			'Beide Teams wissen, dass ein Fehler das Aus bedeuten kann.',
		);
		foreach ($tc as $t) {
			$rows[] = self::_r(self::CAT_TONE_CUP, $cup, $phAll, $t);
		}

		$tcl = array(
			'Königsklassen-Atmosphäre liegt in der Luft, wenn {ma1} auf {ma2} trifft.',
			'Die Champions League bietet die Bühne für dieses Topduell zwischen {ma1} und {ma2}.',
			'Beide Teams wollen sich auf internationaler Bühne beweisen.',
			'{ma1} und {ma2} kämpfen um wichtige Punkte in der Champions League.',
		);
		foreach ($tcl as $t) {
			$rows[] = self::_r(self::CAT_TONE_CL, $cl, $phAll, $t);
		}

		$tel = array(
			'In der Europa League treffen heute {ma1} und {ma2} aufeinander.',
			'Beide Teams wollen international überzeugen und wichtige Punkte sammeln.',
			'Das Duell zwischen {ma1} und {ma2} verspricht Spannung auf europäischer Bühne.',
		);
		foreach ($tel as $t) {
			$rows[] = self::_r(self::CAT_TONE_EL, $el, $phAll, $t);
		}

		$wmg = array(
			'In der Gruppenphase treffen {ma1} und {ma2} aufeinander und kämpfen um wichtige Punkte.',
			'Ein Sieg könnte für beide Teams entscheidend für das Weiterkommen sein.',
			'Die Ausgangslage ist eng – jeder Punkt zählt.',
		);
		foreach ($wmg as $t) {
			$rows[] = self::_r(self::CAT_TONE_WM_EM_GROUP, $wm, $gr, $t);
			$rows[] = self::_r(self::CAT_TONE_WM_EM_GROUP, $em, $gr, $t);
		}

		$wmk = array(
			'Jetzt zählt nur noch der Sieg: {ma1} trifft auf {ma2} im K.-o.-Duell.',
			'Eine Niederlage bedeutet das Aus – beide Teams stehen unter Druck.',
			'Die Spannung ist enorm, wenn {ma1} und {ma2} um das Weiterkommen kämpfen.',
		);
		foreach ($wmk as $t) {
			$rows[] = self::_r(self::CAT_TONE_WM_EM_KO, $wm, $ko, $t);
			$rows[] = self::_r(self::CAT_TONE_WM_EM_KO, $em, $ko, $t);
		}

		$tfin = array(
			'Finale! {ma1} trifft auf {ma2} im wichtigsten Spiel der Saison.',
			'Jetzt geht es um alles – beide Teams kämpfen um den Titel.',
			'Die Bühne ist bereitet für ein großes Finale zwischen {ma1} und {ma2}.',
			'Nur ein Team wird am Ende triumphieren.',
		);
		foreach ($tfin as $t) {
			$rows[] = self::_r(self::CAT_TONE_FINAL, $all, $fin, $t);
		}

		return $rows;
	}
}
