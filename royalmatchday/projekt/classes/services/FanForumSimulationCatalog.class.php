<?php
/**
 * Static starter catalog for the event-based Fanforum simulation.
 *
 * The catalog is intentionally code-based for the first rollout: it gives the
 * match pipeline a large, structured pool without requiring a data import.
 * Admin tooling can later move these arrays into editable DB rows.
 */
class FanForumSimulationCatalog {
	public static function personas() {
		return array(
			array('name' => 'AnalysePro', 'type' => 'tactics', 'fan_group' => 'core', 'aggression' => 28, 'optimism' => 55, 'tactic' => 98, 'transfer' => 45, 'tradition' => 35, 'success' => 62, 'patience' => 68, 'humor' => 18, 'activity' => 82),
			array('name' => 'CoachCritic', 'type' => 'tactics', 'fan_group' => 'core', 'aggression' => 55, 'optimism' => 38, 'tactic' => 92, 'transfer' => 35, 'tradition' => 40, 'success' => 70, 'patience' => 32, 'humor' => 14, 'activity' => 78),
			array('name' => 'BallbesitzBob', 'type' => 'tactics', 'fan_group' => 'regular', 'aggression' => 22, 'optimism' => 60, 'tactic' => 88, 'transfer' => 30, 'tradition' => 38, 'success' => 50, 'patience' => 72, 'humor' => 30, 'activity' => 54),
			array('name' => 'KonterKalle', 'type' => 'tactics', 'fan_group' => 'regular', 'aggression' => 34, 'optimism' => 52, 'tactic' => 80, 'transfer' => 25, 'tradition' => 42, 'success' => 48, 'patience' => 58, 'humor' => 44, 'activity' => 49),
			array('name' => 'OldSchoolFan', 'type' => 'traditionalist', 'fan_group' => 'hardcore', 'aggression' => 46, 'optimism' => 48, 'tactic' => 38, 'transfer' => 25, 'tradition' => 96, 'success' => 54, 'patience' => 50, 'humor' => 35, 'activity' => 72),
			array('name' => 'StadionOpa', 'type' => 'traditionalist', 'fan_group' => 'hardcore', 'aggression' => 40, 'optimism' => 58, 'tactic' => 30, 'transfer' => 15, 'tradition' => 98, 'success' => 42, 'patience' => 70, 'humor' => 42, 'activity' => 44),
			array('name' => 'UltraSued', 'type' => 'ultra', 'fan_group' => 'hardcore', 'aggression' => 78, 'optimism' => 45, 'tactic' => 40, 'transfer' => 25, 'tradition' => 90, 'success' => 66, 'patience' => 28, 'humor' => 20, 'activity' => 88),
			array('name' => 'KurvenKing', 'type' => 'ultra', 'fan_group' => 'hardcore', 'aggression' => 70, 'optimism' => 50, 'tactic' => 35, 'transfer' => 28, 'tradition' => 84, 'success' => 60, 'patience' => 35, 'humor' => 34, 'activity' => 76),
			array('name' => 'RealTalker', 'type' => 'direct', 'fan_group' => 'fairweather', 'aggression' => 72, 'optimism' => 35, 'tactic' => 42, 'transfer' => 48, 'tradition' => 38, 'success' => 82, 'patience' => 24, 'humor' => 24, 'activity' => 80),
			array('name' => 'Erfolgsjaeger', 'type' => 'success', 'fan_group' => 'fairweather', 'aggression' => 56, 'optimism' => 42, 'tactic' => 38, 'transfer' => 62, 'tradition' => 24, 'success' => 96, 'patience' => 22, 'humor' => 15, 'activity' => 66),
			array('name' => 'TitelOderNix', 'type' => 'success', 'fan_group' => 'fairweather', 'aggression' => 62, 'optimism' => 40, 'tactic' => 35, 'transfer' => 68, 'tradition' => 20, 'success' => 99, 'patience' => 18, 'humor' => 18, 'activity' => 58),
			array('name' => 'TransferInsider', 'type' => 'transfer', 'fan_group' => 'casual', 'aggression' => 35, 'optimism' => 55, 'tactic' => 35, 'transfer' => 98, 'tradition' => 30, 'success' => 65, 'patience' => 46, 'humor' => 32, 'activity' => 84),
			array('name' => 'ScoutMaster', 'type' => 'transfer', 'fan_group' => 'regular', 'aggression' => 26, 'optimism' => 62, 'tactic' => 55, 'transfer' => 88, 'tradition' => 35, 'success' => 58, 'patience' => 64, 'humor' => 28, 'activity' => 58),
			array('name' => 'YouthFan', 'type' => 'youth', 'fan_group' => 'regular', 'aggression' => 24, 'optimism' => 72, 'tactic' => 50, 'transfer' => 42, 'tradition' => 68, 'success' => 40, 'patience' => 86, 'humor' => 30, 'activity' => 55),
			array('name' => 'Jungspund', 'type' => 'youth', 'fan_group' => 'casual', 'aggression' => 28, 'optimism' => 75, 'tactic' => 45, 'transfer' => 52, 'tradition' => 48, 'success' => 55, 'patience' => 72, 'humor' => 54, 'activity' => 52),
			array('name' => 'Familienblock', 'type' => 'family', 'fan_group' => 'family', 'aggression' => 18, 'optimism' => 64, 'tactic' => 25, 'transfer' => 22, 'tradition' => 54, 'success' => 38, 'patience' => 78, 'humor' => 42, 'activity' => 46),
			array('name' => 'StadionKind', 'type' => 'family', 'fan_group' => 'family', 'aggression' => 20, 'optimism' => 68, 'tactic' => 28, 'transfer' => 18, 'tradition' => 62, 'success' => 35, 'patience' => 82, 'humor' => 48, 'activity' => 40),
			array('name' => 'VIPLoge', 'type' => 'corporate', 'fan_group' => 'corporate', 'aggression' => 22, 'optimism' => 56, 'tactic' => 42, 'transfer' => 70, 'tradition' => 18, 'success' => 90, 'patience' => 46, 'humor' => 14, 'activity' => 34),
			array('name' => 'InternationalSeat', 'type' => 'corporate', 'fan_group' => 'corporate', 'aggression' => 18, 'optimism' => 58, 'tactic' => 40, 'transfer' => 75, 'tradition' => 16, 'success' => 94, 'patience' => 42, 'humor' => 12, 'activity' => 28),
			array('name' => 'Optimist07', 'type' => 'optimist', 'fan_group' => 'casual', 'aggression' => 18, 'optimism' => 94, 'tactic' => 36, 'transfer' => 36, 'tradition' => 42, 'success' => 52, 'patience' => 88, 'humor' => 46, 'activity' => 50),
			array('name' => 'Geduld', 'type' => 'optimist', 'fan_group' => 'regular', 'aggression' => 12, 'optimism' => 82, 'tactic' => 50, 'transfer' => 32, 'tradition' => 58, 'success' => 42, 'patience' => 95, 'humor' => 28, 'activity' => 38),
			array('name' => 'Nervensaege', 'type' => 'provocateur', 'fan_group' => 'casual', 'aggression' => 84, 'optimism' => 25, 'tactic' => 28, 'transfer' => 40, 'tradition' => 35, 'success' => 70, 'patience' => 16, 'humor' => 62, 'activity' => 68),
			array('name' => 'IronieModus', 'type' => 'humor', 'fan_group' => 'casual', 'aggression' => 38, 'optimism' => 52, 'tactic' => 35, 'transfer' => 42, 'tradition' => 40, 'success' => 55, 'patience' => 46, 'humor' => 94, 'activity' => 62),
			array('name' => 'Gegengerade', 'type' => 'balanced', 'fan_group' => 'core', 'aggression' => 42, 'optimism' => 56, 'tactic' => 55, 'transfer' => 38, 'tradition' => 65, 'success' => 50, 'patience' => 58, 'humor' => 34, 'activity' => 60),
			array('name' => 'RasenReporter', 'type' => 'balanced', 'fan_group' => 'regular', 'aggression' => 30, 'optimism' => 58, 'tactic' => 62, 'transfer' => 48, 'tradition' => 46, 'success' => 55, 'patience' => 60, 'humor' => 35, 'activity' => 56),
		);
	}

	public static function triggerConfigs() {
		return array(
			'MATCH_WIN' => array('cat' => 'matchday', 'chance' => 35, 'relevance' => 35, 'mood' => 28),
			'MATCH_DRAW' => array('cat' => 'matchday', 'chance' => 30, 'relevance' => 30, 'mood' => 0),
			'MATCH_LOSS' => array('cat' => 'mood', 'chance' => 45, 'relevance' => 44, 'mood' => -35),
			'MATCH_BIG_WIN' => array('cat' => 'matchday', 'chance' => 72, 'relevance' => 72, 'mood' => 55),
			'MATCH_HEAVY_LOSS' => array('cat' => 'mood', 'chance' => 85, 'relevance' => 86, 'mood' => -68),
			'MATCH_CLOSE_DEFEAT' => array('cat' => 'matchday', 'chance' => 48, 'relevance' => 48, 'mood' => -28),
			'MATCH_HOME_LOSS' => array('cat' => 'mood', 'chance' => 55, 'relevance' => 55, 'mood' => -42),
			'MATCH_AWAY_WIN' => array('cat' => 'matchday', 'chance' => 52, 'relevance' => 54, 'mood' => 42),
			'MATCH_HIGH_SCORING' => array('cat' => 'matchday', 'chance' => 50, 'relevance' => 55, 'mood' => 12),
			'MATCH_CLEAN_SHEET' => array('cat' => 'matchday', 'chance' => 42, 'relevance' => 42, 'mood' => 30),
			'MATCH_DOMINANT' => array('cat' => 'matchday', 'chance' => 58, 'relevance' => 62, 'mood' => 46),
			'MATCH_UPSET_WIN' => array('cat' => 'matchday', 'chance' => 82, 'relevance' => 82, 'mood' => 64),
			'MATCH_UPSET_LOSS' => array('cat' => 'mood', 'chance' => 78, 'relevance' => 78, 'mood' => -60),
			'DERBY_WIN' => array('cat' => 'matchday', 'chance' => 95, 'relevance' => 94, 'mood' => 72),
			'DERBY_LOSS' => array('cat' => 'mood', 'chance' => 95, 'relevance' => 95, 'mood' => -76),
			'DERBY_DRAW' => array('cat' => 'matchday', 'chance' => 80, 'relevance' => 78, 'mood' => -8),
			'TOP_MATCH_WIN' => array('cat' => 'matchday', 'chance' => 74, 'relevance' => 76, 'mood' => 58),
			'TOP_MATCH_LOSS' => array('cat' => 'mood', 'chance' => 76, 'relevance' => 78, 'mood' => -58),
			'TACTIC_CRITICISM' => array('cat' => 'tactics', 'chance' => 62, 'relevance' => 62, 'mood' => -45),
			'TACTIC_PRAISE' => array('cat' => 'tactics', 'chance' => 52, 'relevance' => 56, 'mood' => 42),
			'FORMATION_CRITICISM' => array('cat' => 'tactics', 'chance' => 56, 'relevance' => 58, 'mood' => -40),
			'SUBSTITUTION_CRITICISM' => array('cat' => 'tactics', 'chance' => 48, 'relevance' => 50, 'mood' => -35),
			'PLAYER_GREAT_MATCH' => array('cat' => 'matchday', 'chance' => 58, 'relevance' => 56, 'mood' => 45),
			'PLAYER_BAD_MATCH' => array('cat' => 'mood', 'chance' => 54, 'relevance' => 55, 'mood' => -42),
			'PLAYER_HATTRICK' => array('cat' => 'matchday', 'chance' => 85, 'relevance' => 84, 'mood' => 72),
			'PLAYER_KEEPER_ERROR' => array('cat' => 'mood', 'chance' => 60, 'relevance' => 62, 'mood' => -48),
			'PLAYER_YOUTH_DEBUT' => array('cat' => 'youth', 'chance' => 45, 'relevance' => 46, 'mood' => 22),
			'VAR_CONTROVERSY' => array('cat' => 'matchday', 'chance' => 55, 'relevance' => 58, 'mood' => -20),
			'RED_CARD' => array('cat' => 'matchday', 'chance' => 65, 'relevance' => 66, 'mood' => -35),
			'LATE_GOAL_CONCEDED' => array('cat' => 'mood', 'chance' => 68, 'relevance' => 70, 'mood' => -55),
			'LATE_WINNER' => array('cat' => 'matchday', 'chance' => 76, 'relevance' => 78, 'mood' => 62),
			'MATCH_COMEBACK_WIN' => array('cat' => 'matchday', 'chance' => 90, 'relevance' => 92, 'mood' => 74),
			'MATCH_LEAD_BLOWN' => array('cat' => 'mood', 'chance' => 88, 'relevance' => 88, 'mood' => -66),
			'TRANSFER_SIGNING' => array('cat' => 'transfers', 'chance' => 72, 'relevance' => 65, 'mood' => 35),
			'TRANSFER_BIG_SIGNING' => array('cat' => 'transfers', 'chance' => 90, 'relevance' => 88, 'mood' => 62),
			'TRANSFER_RUMOUR' => array('cat' => 'transfers', 'chance' => 52, 'relevance' => 45, 'mood' => 4),
			'TRANSFER_STAR_SOLD' => array('cat' => 'transfers', 'chance' => 95, 'relevance' => 90, 'mood' => -62),
			'TICKET_PRICE_UP' => array('cat' => 'general', 'chance' => 70, 'relevance' => 68, 'mood' => -42),
			'STADIUM_EXPANSION' => array('cat' => 'general', 'chance' => 55, 'relevance' => 58, 'mood' => 24),
			'BOARD_PRESSURE' => array('cat' => 'mood', 'chance' => 70, 'relevance' => 72, 'mood' => -55),
		);
	}

	public static function titles($trigger) {
		$map = array(
			'MATCH_WIN' => array('Genau so musst du gegen {opp} auftreten', '{score} gegen {opp}: erwachsen oder nur effizient?', 'Das war heute ein wichtiger Schritt', 'Nicht glänzend, aber genau richtig', 'Drei Punkte, viel Gesprächsstoff'),
			'MATCH_DRAW' => array('{score} gegen {opp}: zwei Punkte verloren?', 'Remis, aber was sagt uns das wirklich?', 'War das heute zu wenig?', 'Mit dem Punkt leben oder ärgern?', 'Dieses Unentschieden fühlt sich komisch an'),
			'MATCH_LOSS' => array('{score} gegen {opp}: was war da los?', 'Verdient verloren oder Pech gehabt?', 'So darfst du ein Spiel nicht hergeben', 'Heute stimmt mich einiges nachdenklich', 'Das war mehr als nur ein schlechter Tag'),
			'MATCH_BIG_WIN' => array('Das war ein Statement gegen {opp}', '{score}: bitte genau daran anknüpfen', 'Heute hat fast alles gepasst', 'War das unser bestes Saisonspiel?', 'So spielt man sich in einen Lauf'),
			'MATCH_HEAVY_LOSS' => array('{score}: Das muss intern Konsequenzen haben', 'So darf man sich nicht abschießen lassen', 'Das war ein Klassenunterschied', 'Nach so einem Spiel muss alles auf den Tisch', 'Defensive, Mentalität, Plan: heute ist alles Thema'),
			'MATCH_CLOSE_DEFEAT' => array('Knapp verloren, aber woran lag es wirklich?', '{score}: Kleinigkeiten oder grundsätzliches Problem?', 'Fand uns heute ehrlich gesagt gar nicht so schlecht', 'Diese Niederlage tut unnötig weh', 'Da war gegen {opp} mehr drin'),
			'MATCH_HOME_LOSS' => array('Zu Hause darf das so nicht passieren', 'Heimspiel gegen {opp} und dann so?', 'Im eigenen Stadion fehlt mir die Wucht', 'Warum kippt uns das Heimspiel aus der Hand?', 'Die Fans liefern, die Mannschaft nicht'),
			'MATCH_AWAY_WIN' => array('Auswärts bei {opp}: richtig stark', 'So gewinnt man dreckige Auswärtsspiele', 'Genau diese Reife brauchen wir', 'Auswärtssieg mit Ansage?', 'Das war mental richtig gut'),
			'MATCH_HIGH_SCORING' => array('{score}: Spektakel oder Warnsignal?', 'Offensiv top, defensiv wacklig?', 'Wer nach diesem Spiel ruhig bleibt, hat Nerven', 'So viel Chaos in einem Spiel', 'Dieses Ergebnis muss man erstmal sortieren'),
			'MATCH_CLEAN_SHEET' => array('Endlich mal wieder zu Null', 'Die Defensive verdient heute Lob', 'Warum stand die Abwehr heute so stabil?', 'Zu Null gegen {opp}: unterschätzt nicht, wie wichtig das ist', 'Das Fundament war heute die Defensive'),
			'MATCH_DOMINANT' => array('Das war heute komplette Kontrolle', '{opp} kam kaum zur Entfaltung', 'Dominant, aber bitte weiter gierig bleiben', 'So sieht ein klarer Plan aus', 'Heute hatte {ma1} das Spiel im Griff'),
			'MATCH_UPSET_WIN' => array('Damit hat wirklich niemand gerechnet', 'Sensation gegen {opp}', '{score}: Genau für solche Abende liebe ich den Verein', 'Der Außenseiter hat gebissen', 'Das kann eine Saison drehen'),
			'MATCH_UPSET_LOSS' => array('Gegen {opp} darfst du so nicht verlieren', 'Unterschätzt? Arrogant? Oder einfach schlecht?', 'Diese Niederlage ist schwer zu erklären', 'Das war ein Rückschlag zur falschen Zeit', 'Warum waren wir heute nicht bereit?'),
			'DERBY_WIN' => array('Derbysieger! Mehr muss man heute nicht sagen', 'So schlägt man {opp}', 'Dieses Derby gehört uns', 'Genau dafür gehst du ins Stadion', 'Heute hat die Kurve gewonnen und die Mannschaft geliefert'),
			'DERBY_LOSS' => array('Du kannst verlieren. Aber nicht so gegen {opp}', 'So darfst du ein Derby nicht herschenken', 'Das tut heute doppelt weh', 'Derby verloren: Wo war der letzte Wille?', 'Gegen {opp} fehlt mir jede Entschuldigung'),
			'DERBY_DRAW' => array('Derbypunkt oder verpasste Chance?', 'Gegen {opp} fühlt sich ein Remis nie neutral an', 'War das mutig genug fürs Derby?', 'Dieses Derby wird noch diskutiert', 'Mit dem Remis kann ich nicht einfach schlafen gehen'),
			'TOP_MATCH_WIN' => array('Topspiel gewonnen: Das ist ein Signal', 'Heute haben wir gezeigt, wo wir hinwollen', 'Gegen {opp} so aufzutreten ist stark', 'Das war ein Statement für die Tabelle', 'So gewinnst du Vertrauen zurück'),
			'TOP_MATCH_LOSS' => array('Topspiel verloren: Anspruch und Wirklichkeit', 'So gewinnst du keine Meisterschaft', 'Gegen {opp} sah man die Grenzen', 'Heute wurde der Unterschied sichtbar', 'In großen Spielen fehlt uns noch etwas'),
			'TACTIC_CRITICISM' => array('Das Zentrum war heute komplett offen', 'Warum reagiert {ma1} so spät?', 'Mit diesem System laufen wir ins Messer', 'Die Formation passt nicht zu diesen Spielern', 'Taktisch war das heute schwer zu verteidigen'),
			'TACTIC_PRAISE' => array('Taktisch war das heute richtig sauber', '{ma1} hat {opp} gut gelesen', 'Die Rollen passten heute endlich', 'Dieses Pressing sah nach Plan aus', 'Genau so muss unser System aussehen'),
			'FORMATION_CRITICISM' => array('Diese Aufstellung verstehe ich überhaupt nicht', 'Warum spielt {sp1} in dieser Rolle?', 'Die Balance der Formation stimmt nicht', 'Zu viele Spieler wirken falsch eingesetzt', 'Das war heute strukturell schief'),
			'SUBSTITUTION_CRITICISM' => array('Die Wechsel in der 72. Minute verstehe ich nicht', 'Warum wechseln wir erst so spät?', 'Heute kamen die Impulse von der Bank zu spät', 'Die Bank hätte das Spiel früher verändern können', 'Diese Wechsel haben keinen Rhythmus gebracht'),
			'PLAYER_GREAT_MATCH' => array('{sp1} war heute der Unterschied', 'Bitte mehr Vertrauen für {sp1}', '{sp1}: Genau so tritt man voran', 'Was für ein Auftritt von {sp1}', 'Heute muss man {sp1} einfach loben'),
			'PLAYER_BAD_MATCH' => array('{sp1} braucht mal eine Pause', 'Warum spielt {sp1} eigentlich immer?', 'Heute lief bei {sp1} fast nichts zusammen', '{sp1} ist gerade komplett außer Form', 'Schwieriger Abend für {sp1}'),
			'PLAYER_HATTRICK' => array('{sp1} mit Hattrick: Wahnsinn', 'Heute war {sp1} nicht zu stoppen', 'Drei Tore, ein Statement', '{sp1} schießt {opp} fast allein ab', 'Das war ein Abend für die Geschichtsbücher'),
			'PLAYER_KEEPER_ERROR' => array('Das Gegentor geht auf den Keeper', 'Torwartfehler oder Abwehrfehler?', 'So ein Patzer verändert ein ganzes Spiel', 'Beim Gegentor sahen wir richtig schlecht aus', 'Kann man den Ball nicht festhalten?'),
			'VAR_CONTROVERSY' => array('VAR: Ich verstehe diese Linie nicht mehr', 'War das wirklich eine klare Entscheidung?', 'Schiedsrichter hin oder her: diskutieren muss man es', 'Diese Szene kippt das ganze Spiel', 'VAR-Frust nach {score} gegen {opp}'),
			'RED_CARD' => array('Die rote Karte hat alles verändert', 'War Rot zu hart oder absolut richtig?', 'Mit zehn Mann war der Plan dahin', 'Disziplin wird langsam zum Thema', 'So eine Karte darfst du dir nicht erlauben'),
			'LATE_GOAL_CONCEDED' => array('Das Gegentor kurz vor Schluss war komplett vermeidbar', 'Warum stellen wir uns hinten rein?', 'Späte Gegentore tun am meisten weh', 'Schon wieder nicht bis zum Ende konzentriert', 'In der Schlussphase fehlt uns die Ruhe'),
			'LATE_WINNER' => array('Später Siegtreffer: Genau diese Mentalität', 'Bis zum Ende geglaubt', 'So fühlt sich ein dreckiger Sieg gut an', 'Der Lucky Punch war verdient', 'Diese Schlussphase kann was auslösen'),
			'MATCH_COMEBACK_WIN' => array('Dieses Comeback war pure Energie', 'Nach Rückstand so zurückzukommen ist stark', 'Das Spiel kann eine Mannschaft zusammenschweißen', '{score}: Comeback mit Ansage', 'Heute hat niemand aufgegeben'),
			'MATCH_LEAD_BLOWN' => array('Wie kann man diese Führung verspielen?', 'Nach Führung so einzubrechen ist bitter', 'Das war ein mentaler Aussetzer', 'Wir hatten {opp} schon am Haken', 'Diese verspielte Führung wird noch weh tun'),
			'TRANSFER_SIGNING' => array('{sp1} kommt: passt das wirklich?', 'Neuzugang {sp1}: guter Deal oder Risiko?', 'Endlich Bewegung im Kader', '{sp1} soll unsere Baustelle schließen', 'Wie seht ihr den Transfer von {sp1}?'),
			'TRANSFER_BIG_SIGNING' => array('{sp1}: Das ist ein echtes Statement', 'Großer Transfer, große Erwartungen', 'Wenn {sp1} liefert, verändert das alles', 'So ein Deal muss sofort einschlagen', 'Ist {sp1} genau der Star, der gefehlt hat?'),
			'TRANSFER_RUMOUR' => array('Gerücht um {sp1}: was ist dran?', 'Schon wieder {sp1} in der Gerüchteküche', 'Quelle zu {sp1} seriös oder Clickbait?', 'Wenn das mit {sp1} stimmt...', 'Transfergerücht: bitte einmal einordnen'),
			'TRANSFER_STAR_SOLD' => array('Warum verkauft man {sp1}?', '{sp1} weg: sportlich kaum zu erklären', 'Der Abgang tut richtig weh', 'Guter Preis oder sportlicher Fehler?', 'Wer ersetzt jetzt bitte {sp1}?'),
			'TICKET_PRICE_UP' => array('Ticketpreise: Irgendwann reicht es', 'Familien können sich das bald nicht mehr leisten', 'Der Verein entfernt sich von den Fans', 'Mehr zahlen, aber wofür genau?', 'Stimmung kostet auch Vertrauen'),
			'STADIUM_EXPANSION' => array('Stadionausbau: Chance oder Risiko?', 'Mehr Plätze, mehr Atmosphäre?', 'Was bedeutet der Ausbau für die Kurve?', 'Endlich ein Schritt nach vorne beim Stadion', 'Bitte beim Ausbau die Fans nicht vergessen'),
			'BOARD_PRESSURE' => array('Der Vorstand muss langsam Antworten liefern', 'Sportliche Krise ist auch Führungsthema', 'Wie lange bleibt es oben ruhig?', 'Jetzt braucht es klare Kommunikation', 'Die Verantwortung endet nicht beim Trainer'),
		);
		return isset($map[$trigger]) ? $map[$trigger] : array('Was sagt ihr zu {score} gegen {opp}?', 'Diskussion nach dem Spiel gegen {opp}', 'Wie bewertet ihr das heute?');
	}

	public static function replyTemplates($personaType, $responseType, $mood) {
		$common = array(
			'agree' => array('Sehe ich ähnlich. Gerade in so einem Spiel zählen Details.', 'Da ist was dran. Man merkt, dass dieses Thema viele beschäftigt.', 'Für mich ist das genau der Punkt. Das darf man nicht kleinreden.'),
			'disagree' => array('Ich sehe das etwas anders. Ganz so eindeutig war es für mich nicht.', 'Da wird mir zu viel in eine Szene gelegt. Das Gesamtbild war komplizierter.', 'Kann man so sehen, aber ich würde nicht alles daran festmachen.'),
			'question' => array('Mich würde interessieren, ob {ma1} das intern genauso bewertet.', 'War das wirklich der Hauptgrund oder nur das auffälligste Symptom?', 'Wie seht ihr die Rolle von {sp1} dabei?'),
			'emotional' => array('Sorry, aber das hat mich heute richtig mitgenommen.', 'Man kann viel erklären, aber fühlen tut sich das trotzdem bitter an.', 'Nach so einem Spiel ist Sachlichkeit schwer.'),
			'optimistic' => array('Ich bleibe dabei: Daraus kann man lernen.', 'Wenn die richtigen Schlüsse gezogen werden, ist das kein Beinbruch.', 'Nicht alles war schlecht. Ein paar Ansätze waren klar zu erkennen.'),
			'pessimistic' => array('Mir fehlt der Glaube, dass das schnell besser wird.', 'Das ist leider nicht neu, sondern ein Muster.', 'Genau solche Spiele holen dich am Saisonende ein.'),
			'sarcastic' => array('Na klar, war bestimmt alles genau so geplant.', 'Immerhin hatten wir Gesprächsstoff. Sportlich nehme ich da weniger mit.', 'Wenn das der Plan war, war er sehr kreativ.'),
			'fact_check' => array('Man sollte aber fair bleiben: {score} gegen {opp} erzählt nicht jede Phase des Spiels.', 'Die Bewertung hängt stark daran, wie man die letzten 20 Minuten liest.', 'Ohne die eine Schlüsselszene würden hier einige anders schreiben.'),
		);
		$typed = array(
			'tactics' => array('Das Problem lag für mich im Raum zwischen Zentrum und letzter Linie.', 'Die Staffelung war entscheidend. {opp} konnte zu oft in gute Zonen kommen.', 'Man muss über Rollen sprechen, nicht nur über Namen.'),
			'traditionalist' => array('Taktik hin oder her: In solchen Spielen will ich Einsatz sehen.', 'Mir fehlt manchmal dieses alte Selbstverständnis, jeden Meter zu verteidigen.', 'Der Verein lebt nicht nur von Systemen, sondern von Haltung.'),
			'ultra' => array('Gegen {opp} zählt nicht nur das Ergebnis, sondern wie du auftrittst.', 'Die Kurve war da. Auf dem Platz muss dann auch Feuer sein.', 'Du kannst Punkte lassen, aber nicht ohne Reaktion.'),
			'direct' => array('Ganz ehrlich: Das war heute einfach zu wenig.', 'Man muss nicht alles komplizierter machen als es ist.', 'Wenn der Anspruch hoch ist, muss die Kritik auch klar sein.'),
			'success' => array('Mit diesem Kader muss mehr kommen.', 'Für die Tabellenziele reicht so ein Auftritt nicht.', 'Wer oben mitspielen will, darf sich solche Phasen nicht leisten.'),
			'transfer' => array('Das zeigt auch, welche Baustellen im Kader noch offen sind.', 'Im Sommer muss man genau für solche Spiele planen.', 'Wenn ein Angebot für die richtige Position kommt, sollte man handeln.'),
			'youth' => array('Vielleicht wäre jetzt genau der Moment, einem jungen Spieler Minuten zu geben.', 'Ich würde gern sehen, dass die Bank mehr frischen Hunger bringt.', 'Jugendspieler machen Fehler, aber sie bringen manchmal genau diese Energie.'),
			'family' => array('Im Stadion merkt man, wie schnell die Stimmung kippt.', 'Für Familien ist es wichtig, dass der Verein trotz Druck nahbar bleibt.', 'Ich hoffe, die Atmosphäre bleibt kritisch, aber fair.'),
			'corporate' => array('International wirkt so ein Auftritt natürlich auch auf das Image.', 'Für die Außendarstellung ist Konstanz enorm wichtig.', 'Stars helfen wenig, wenn die Bühne sportlich nicht genutzt wird.'),
			'optimist' => array('Ich nehme lieber die positiven Minuten mit und hoffe auf Entwicklung.', 'Die Saison ist lang. Heute muss nicht das letzte Wort sein.', 'Ein Forum darf kritisch sein, aber komplett abschreiben bringt nichts.'),
			'provocateur' => array('Manche suchen hier wirklich für alles eine Ausrede.', 'Bei anderen Vereinen würde man längst lauter werden.', 'Komisch, dass immer dieselben Probleme angeblich Zufall sind.'),
			'humor' => array('Mein Puls hat jedenfalls mehr Sprints gemacht als manche auf dem Platz.', 'Ich brauche nach dem Spiel erstmal eine taktische Wärmflasche.', 'Wenn Forumsbeiträge Punkte bringen würden, wären wir Tabellenführer.'),
			'balanced' => array('Ich würde es nicht nur schwarz oder weiß sehen.', 'Die Wahrheit liegt wahrscheinlich zwischen Ärger und Geduld.', 'Für mich entscheidet jetzt die Reaktion im nächsten Spiel.'),
		);
		$out = isset($common[$responseType]) ? $common[$responseType] : $common['agree'];
		if (isset($typed[$personaType])) {
			$out = array_merge($out, $typed[$personaType]);
		}
		if ($mood === 'positive') {
			$out[] = 'Heute darf man auch einfach mal zufrieden sein.';
		} else if ($mood === 'negative') {
			$out[] = 'Die Kritik kommt nicht aus dem Nichts.';
		}
		return $out;
	}
}

?>
