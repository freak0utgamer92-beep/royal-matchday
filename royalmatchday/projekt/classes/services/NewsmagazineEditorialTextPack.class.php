<?php

/**
 * Curated, combinable editorial copy for both Newsmagazin variants.
 *
 * The supplied concept packs are intentionally represented as modules instead
 * of complete articles. That keeps facts optional and creates substantially
 * more combinations without printing unresolved placeholders.
 */
class NewsmagazineEditorialTextPack {

	public static function rumorTitles() {
		return array(
			'buyer' => array(
				'{TARGET} nimmt {PLAYER} ins Visier',
				'{TARGET} beschäftigt sich mit {PLAYER}',
				'{PLAYER} rückt bei {TARGET} in den Fokus',
				'Verstärkung gesucht: {TARGET} prüft {PLAYER}',
				'{TARGET} beobachtet die Entwicklung um {PLAYER}'
			),
			'seller' => array(
				'{CURRENT} muss bei {PLAYER} genau hinsehen',
				'Interesse an {PLAYER}: Wie reagiert {CURRENT}?',
				'{CURRENT} droht ein Poker um {PLAYER}',
				'Die Zukunft von {PLAYER} beschäftigt {CURRENT}',
				'{PLAYER} sorgt bei {CURRENT} für Gesprächsstoff'
			),
			'player' => array(
				'{PLAYER} vor dem nächsten Karriereschritt?',
				'Wie geht es für {PLAYER} weiter?',
				'{PLAYER} rückt auf dem Transfermarkt in den Mittelpunkt',
				'Die nächsten Wochen könnten für {PLAYER} entscheidend werden',
				'Neue Perspektive für {PLAYER}?'
			),
			'competition' => array(
				'Was ein {PLAYER}-Transfer für den Konkurrenzkampf bedeuten würde',
				'{PLAYER} und die offene Rolle bei {TARGET}',
				'Konkurrenz für die {POSITION_LABEL}: {TARGET} prüft {PLAYER}',
				'Kaderduell bei {TARGET}: Passt {PLAYER} ins Profil?',
				'{PLAYER} könnte den Wettbewerb bei {TARGET} verschärfen'
			),
			'finance' => array(
				'{MARKET_VALUE} für {PLAYER}? Die finanzielle Seite des Gerüchts',
				'Wie teuer könnte {PLAYER} für {TARGET} werden?',
				'{PLAYER}-Poker wäre für {TARGET} kein kleines Geschäft',
				'Marktwert, Vertrag, Spielraum: Die Akte {PLAYER}',
				'Kann sich {TARGET} einen Transfer von {PLAYER} leisten?'
			),
			'tactics' => array(
				'Darum könnte {PLAYER} zu {TARGET} passen',
				'Welche Rolle {PLAYER} bei {TARGET} übernehmen könnte',
				'{PLAYER} als neue Option für die {POSITION_LABEL}',
				'Das sportliche Profil hinter dem Interesse an {PLAYER}',
				'Wie {PLAYER} das Spiel von {TARGET} verändern könnte'
			)
		);
	}

	public static function rumorLeads() {
		return array(
			'{TARGET} könnte auf der Position {POSITION} nachlegen. {PLAYER} von {CURRENT} ist in den Fokus gerückt.',
			'Rund um {PLAYER} gibt es neue Bewegung. {TARGET} beobachtet nach Informationen aus dem Vereinsumfeld die weitere Entwicklung.',
			'{PLAYER} zählt zu den auffälligen Namen auf dem Transfermarkt. Nun wird auch {TARGET} mit dem {AGE_TEXT} in Verbindung gebracht.',
			'Die Kaderplanung von {TARGET} nimmt Konturen an. Eine Spur führt zu {PLAYER}, der aktuell für {CURRENT} spielt.',
			'Noch ist nichts entschieden, doch das Interesse ist nachvollziehbar: {TARGET} beschäftigt sich mit dem Profil von {PLAYER}.',
			'Der Transfermarkt ist in Bewegung, und {PLAYER} könnte Teil davon werden. {TARGET} prüft offenbar die Möglichkeiten.',
			'Bei {TARGET} wird nach einer passenden Verstärkung gesucht. {PLAYER} erfüllt mehrere Punkte des sportlichen Anforderungsprofils.',
			'Das Gerücht um {PLAYER} gewinnt an Substanz, ohne bereits ein fertiger Transfer zu sein. {TARGET} bleibt ein möglicher Interessent.'
		);
	}

	public static function rumorPhaseModules() {
		return array(
			'observation' => array(
				'Der Vorgang befindet sich in einer frühen Beobachtungsphase. Ein Angebot oder direkte Gespräche sind bislang nicht hinterlegt.',
				'Bislang prüft der mögliche Interessent vor allem das sportliche Profil. Von konkreten Verhandlungen kann noch keine Rede sein.',
				'Die Personalie steht unter Beobachtung. Ob daraus ein tatsächlicher Vorstoß wird, ist innerhalb der Spielwelt noch offen.'
			),
			'interest' => array(
				'Aus der ersten Beobachtung ist nachvollziehbares Interesse geworden. Ein offizielles Angebot liegt dennoch nicht vor.',
				'Das Interesse hat sich konkretisiert, ohne dass beide Vereine bereits über einen Abschluss verhandeln.',
				'Die Personalie gehört inzwischen zur aktiven Kaderplanung. Der nächste Schritt wäre eine direkte Kontaktaufnahme.'
			),
			'contact' => array(
				'Erste Kontakte sind hergestellt. Damit beginnt die Phase, in der sportliche Rolle und grundsätzliche Bedingungen geklärt werden.',
				'Die Beteiligten stehen erstmals im Austausch. Noch sind das keine fertigen Verhandlungen, aber mehr als bloße Beobachtung.',
				'Der Kontakt ist da. Nun muss sich zeigen, ob die Vorstellungen von Spieler und Vereinen zusammenpassen.'
			),
			'offer' => array(
				'Inzwischen wurde ein Angebot hinterlegt. Damit wird aus dem Gerücht ein konkreter Transferanlauf.',
				'Der Interessent hat den nächsten Schritt gemacht und ein Angebot abgegeben. Die Entscheidung liegt nun bei der Gegenseite.',
				'Ein offizieller Vorstoß ist erfolgt. Ob daraus Verhandlungen entstehen, hängt von der Reaktion des abgebenden Vereins ab.'
			),
			'negotiation' => array(
				'Die Personalie ist in der Verhandlungsphase angekommen. Ablöse, Rolle und Vertragsrahmen bestimmen nun den weiteren Verlauf.',
				'Beide Seiten sprechen über die Bedingungen. Eine Einigung ist möglich, aber im aktuellen Status noch nicht erreicht.',
				'Der Transferpoker läuft. Jetzt entscheidet sich, ob sportlicher Wunsch und wirtschaftliche Vorstellungen zusammenfinden.'
			),
			'agreement' => array(
				'Die Verhandlungen stehen vor dem Abschluss. Die wesentlichen Eckpunkte gelten innerhalb der Spielwelt als geklärt.',
				'Ein Durchbruch ist erreicht. Bis zur endgültigen Bestätigung fehlen nur noch die letzten formalen Schritte.',
				'Die Beteiligten haben eine Grundlage für den Wechsel gefunden. Nun rückt die offizielle Bestätigung näher.'
			),
			'failed' => array(
				'Die Gespräche sind ohne Einigung beendet worden. Damit ist die Spur vorerst kalt.',
				'Der Transferanlauf ist gescheitert. Unterschiedliche Vorstellungen ließen sich im aktuellen Fenster nicht zusammenbringen.',
				'Aus dem Interesse wird kein Wechsel. Der Vorgang endet, solange kein neuer Impuls entsteht.'
			),
			'rejected' => array(
				'Der Spieler hat sich gegen den möglichen Wechsel entschieden. Die Kaderplanung des Interessenten muss sich neu orientieren.',
				'Die Personalie ist vom Tisch, nachdem der Spieler den Vorstoß abgelehnt hat.',
				'Ein Abschluss kommt nicht zustande: Der Spieler sieht seine nächste Aufgabe nicht beim Interessenten.'
			),
			'blocked' => array(
				'Der aktuelle Verein blockiert einen Wechsel. Ohne veränderte Haltung gibt es für den Interessenten keinen direkten Weg zum Abschluss.',
				'Die Freigabe bleibt aus. Der abgebende Verein plant weiterhin mit dem Spieler und stoppt den Transferanlauf.',
				'Das Interesse besteht, doch der aktuelle Verein erklärt die Personalie vorerst für nicht verhandelbar.'
			)
		);
	}

	public static function rumorModules() {
		return array(
			'continuity' => array(
				'Bereits in einer vorherigen Ausgabe berichteten wir über das Interesse. Seitdem ist die Personalie nicht aus dem Blickfeld verschwunden.',
				'Die Spur ist nicht neu: Das Thema wurde schon zuletzt im Umfeld beider Vereine diskutiert und bleibt aktuell.',
				'Das Gerücht begleitet den Transfermarkt bereits seit einiger Zeit. Eine offizielle Entscheidung gibt es weiterhin nicht.',
				'Aus einer ersten Beobachtung ist inzwischen ein Thema geworden, das die Kaderplanung weiter beschäftigt.'
			),
			'profile' => array(
				'{PLAYER} ist {AGE_TEXT} und wird überwiegend als {POSITION_LABEL} eingesetzt. Mit einer Stärke von {STRENGTH} gehört er im aktuellen Kader zu den interessanten Optionen.',
				'Der {POSITION_LABEL} bringt ein klares Profil mit: Stärke {STRENGTH}, Marktwert {MARKET_VALUE} und noch {CONTRACT_TEXT}.',
				'Mit {AGE_TEXT}, Stärke {STRENGTH} und einem Marktwert von {MARKET_VALUE} besitzt {PLAYER} ein Profil, das auf dem Markt Aufmerksamkeit erzeugt.',
				'Sportlich ist die Personalie leicht zu erklären. {PLAYER} kann auf {POSITION} eingesetzt werden und kommt aktuell auf Stärke {STRENGTH}.',
				'{PLAYER} verbindet aktuelle Qualität mit Entwicklungsspielraum. Das macht den Spieler gerade für längerfristige Kaderplanung interessant.',
				'Die Eckdaten fallen auf: {POSITION}, Stärke {STRENGTH}, Marktwert {MARKET_VALUE}. Damit ist {PLAYER} mehr als eine reine Ergänzungsoption.'
			),
			'season' => array(
				'In dieser Saison absolvierte {PLAYER} bislang {GAMES} Spiele. Dabei gelangen {GOALS} Tore und {ASSISTS} Vorlagen.',
				'Die aktuelle Bilanz liefert einen sportlichen Anhaltspunkt: {GAMES} Einsätze, {GOALS} Treffer und {ASSISTS} Assists.',
				'Mit {GAMES} Saisonspielen gehört {PLAYER} regelmäßig zum Aufgebot. {GOALS} Tore und {ASSISTS} Vorlagen stehen dabei zu Buche.',
				'Die Einsatzdaten zeigen, welche Rolle {PLAYER} aktuell einnimmt: {GAMES} Partien in der laufenden Saison.',
				'Auch die Zahlen sprechen für eine genauere Beobachtung. {PLAYER} sammelte bereits {GAMES} Einsätze und war an {SCORER} Treffern direkt beteiligt.',
				'Die bisherige Saison ist belastbar genug für eine erste Einordnung: {GAMES} Spiele und eine Durchschnittsnote von {RATING}.'
			),
			'contract' => array(
				'Die Vertragslage eröffnet Verhandlungsspielraum: Das aktuelle Arbeitspapier läuft noch {CONTRACT_TEXT}.',
				'Auch die Restlaufzeit dürfte in möglichen Gesprächen eine Rolle spielen. Gebunden ist {PLAYER} noch {CONTRACT_TEXT}.',
				'Ein schneller Abschluss wäre trotzdem nicht selbstverständlich. {CURRENT} kann wegen der verbleibenden Vertragsdauer selbstbewusst verhandeln.',
				'Der Vertrag läuft noch {CONTRACT_TEXT}; entsprechend liegt die Kontrolle zunächst bei {CURRENT}.',
				'Für die Preisfindung ist die Vertragsdauer wichtig. Sie verschafft {CURRENT} je nach Verhandlungsstand eine solide Position.'
			),
			'finance' => array(
				'Mit einem Marktwert von {MARKET_VALUE} wäre eine Verpflichtung kein Nebengeschäft. {TARGET} müsste sportlichen Bedarf und finanzielle Vernunft zusammenbringen.',
				'Die wirtschaftliche Seite bleibt entscheidend. Der aktuelle Marktwert liegt bei {MARKET_VALUE}; eine konkrete Forderung ist nicht bekannt.',
				'Billig dürfte das Paket nicht werden. Neben einer möglichen Ablöse wären auch Vertragsdauer und Kaderrolle Teil der Gesamtbewertung.',
				'{CURRENT} hat keinen Grund, den Spieler unter Wert abzugeben. Der Marktwert von {MARKET_VALUE} setzt zumindest einen nachvollziehbaren Rahmen.',
				'Ob aus dem Interesse ein Transfer wird, hängt auch vom verfügbaren Budget ab. Öffentliche Zahlen zu einem möglichen Angebot liegen bislang nicht vor.',
				'Einordnung statt Spekulation: Bekannt sind Marktwert und Vertragsrest, nicht aber eine konkrete Ablöseforderung.'
			),
			'competition' => array(
				'Konkurrenz für die {POSITION_LABEL}\n\nIm Kader von {TARGET} stehen bereits {COMPETITOR_COUNT} Spieler für den entsprechenden Bereich. Ein Transfer würde den Wettbewerb um Einsatzzeit unmittelbar verschärfen.',
				'Neue Dynamik im Kader\n\n{TARGET} verfügt auf dieser Position bereits über Alternativen. {PLAYER} wäre deshalb nicht nur Verstärkung, sondern auch ein deutliches Signal an die bestehende Besetzung.',
				'Die Rollenfrage\n\nEntscheidend wäre, welche Perspektive {TARGET} anbieten kann. Die vorhandene Konkurrenz macht einen automatischen Stammplatz unwahrscheinlich.',
				'Wettbewerb statt Garantie\n\nEin Wechsel würde keinen sicheren Platz in der Startelf bedeuten. {PLAYER} müsste sich gegen die bestehenden Optionen durchsetzen.',
				'Kaderplanung mit Folgen\n\nKommt {PLAYER}, verändert sich die Hierarchie auf {POSITION}. Gerade für ähnlich profilierte Spieler könnte das Folgen haben.'
			),
			'tactics' => array(
				'Sportlich könnte {PLAYER} vor allem als {POSITION_LABEL} eingeplant werden. Das Profil erweitert die Möglichkeiten von {TARGET}, ohne automatisch eine Systemänderung zu erzwingen.',
				'Die Position erklärt das Interesse: {TARGET} erhielte eine weitere Option für {POSITION}, während {PLAYER} in einem neuen Umfeld um eine klare Rolle kämpfen müsste.',
				'Taktisch wäre Flexibilität der größte Gewinn. Das bekannte Positionsprofil lässt mehrere Einsatzmöglichkeiten zu, weitergehende Aussagen wären ohne konkrete Trainerplanung Spekulation.',
				'Für {TARGET} geht es nicht allein um Namen, sondern um Kaderbalance. {PLAYER} könnte auf {POSITION} Tiefe und Konkurrenz erhöhen.',
				'Die sportliche Passung ist plausibel, aber nicht abschließend bewiesen. Entscheidend wären Aufgabenverteilung, Spielidee und die Rolle im bestehenden Kader.'
			),
			'outlook' => array(
				'Ein offizielles Angebot ist bislang nicht bekannt. Ob {TARGET} den nächsten Schritt macht, dürfte von Preis, Kaderplanung und der Haltung von {CURRENT} abhängen.',
				'Noch befindet sich die Personalie in einer frühen Phase. Erst konkrete Gespräche würden aus dem nachvollziehbaren Interesse einen echten Transferpoker machen.',
				'{CURRENT} und {TARGET} haben sich öffentlich nicht zu einem Abschluss geäußert. Bis dahin bleibt die Geschichte ein Gerücht mit sportlicher Logik.',
				'Die nächsten Transfertage werden zeigen, ob aus der Beobachtung mehr entsteht. Fest steht bislang nur, dass das Profil von {PLAYER} zum Bedarf passen könnte.',
				'Weitere Bewegung ist möglich, aber nicht garantiert. Die Redaktion trennt deshalb klar zwischen bekannten Spieldaten und offener Transferentwicklung.',
				'Sollte {TARGET} tatsächlich handeln, wären Ablöse und vorgesehene Rolle die entscheidenden Punkte. Aktuell ist beides offen.',
				'Eine Entscheidung dürfte nicht allein am Spieler hängen. Auch {CURRENT} muss bereit sein, über die Personalie zu sprechen.',
				'Damit bleibt eine spannende, aber offene Akte. Neue Fakten würden die Bewertung in der nächsten Ausgabe verändern.'
			)
		);
	}

	public static function matchTitles() {
		return array(
			'upset' => array('{WINNER} schockt {LOSER}', 'Favoritensturz: {WINNER} bezwingt {LOSER}', '{LOSER} erlebt eine bittere Überraschung', '{WINNER} sprengt die Erwartungen', 'Internationales Ausrufezeichen von {WINNER}'),
			'demolition' => array('{WINNER} lässt {LOSER} keine Chance', 'Machtdemonstration von {WINNER}', '{LOSER} gerät deutlich unter die Räder', '{WINNER} setzt ein unübersehbares Zeichen', 'Einseitiger Abend: {WINNER} dominiert'),
			'spectacle' => array('Tore satt zwischen {HOME} und {AWAY}', 'Spektakel mit {TOTAL_GOALS} Treffern', '{WINNER} gewinnt einen wilden Fußballabend', 'Offener Schlagabtausch endet {SCORE}', 'Ein Spiel ohne Atempause'),
			'drama' => array('{WINNER} entscheidet den engen europäischen Abend', 'Kleinigkeiten geben den Ausschlag für {WINNER}', '{LOSER} fehlt nur ein Schritt', 'Spannung bis zum Schluss: {WINNER} jubelt', '{WINNER} behält im Schlüsselduell die Nerven'),
			'draw' => array('{HOME} und {AWAY} teilen die Punkte', 'Keine Entscheidung im Duell {HOME} gegen {AWAY}', 'Remis nach intensivem Vergleich', '{HOME} und {AWAY} neutralisieren sich', 'Punkteteilung mit Folgen'),
			'goalless' => array('Keine Tore zwischen {HOME} und {AWAY}', 'Defensivreihen bestimmen den Abend', 'Torlos, aber nicht bedeutungslos', '{HOME} und {AWAY} finden keine Lücke', 'Nullnummer im internationalen Vergleich'),
			'final' => array('{WINNER} krönt sich international', '{WINNER} holt den Titel', 'Finale entschieden: {WINNER} triumphiert', '{WINNER} schreibt die Siegergeschichte', 'Der Pokal geht an {WINNER}'),
			'standard' => array('{WINNER} bezwingt {LOSER}', '{WINNER} nutzt die entscheidenden Momente', 'Erfolg mit Wirkung: {WINNER} schlägt {LOSER}', '{WINNER} bleibt im Rennen auf Kurs', '{SCORE}: {WINNER} setzt sich durch')
		);
	}

	public static function matchModules() {
		return array(
			'lead' => array(
				'{HOME} und {AWAY} liefern beim {SCORE} eine der prägenden Geschichten dieser Runde.',
				'Das {SCORE} zwischen {HOME} und {AWAY} verändert die Tonlage in dieser Wettbewerbsphase.',
				'In einem Spiel mit hoher Bedeutung setzt sich {WINNER} gegen {LOSER} durch.',
				'Der internationale Abend endet mit einem {SCORE}, das für beide Mannschaften unterschiedliche Folgen hat.',
				'{WINNER} nimmt aus dem Duell mit {LOSER} nicht nur das Ergebnis, sondern auch neues Selbstvertrauen mit.',
				'Nach {TOTAL_GOALS} Treffern steht {WINNER} als Gewinner eines intensiven Vergleichs fest.'
			),
			'upset' => array(
				'Vor dem Anpfiff sprach die größere individuelle Stärke für {LOSER}. Auf dem Platz löste {WINNER} die Aufgabe jedoch geschlossen und effizient.',
				'Die Rollen waren vermeintlich klar verteilt. {WINNER} widerlegte diese Erwartung mit einem konzentrierten Auftritt und konsequenter Chancenverwertung.',
				'Der Außenseiter hielt das Spiel offen und nutzte die entscheidenden Situationen. Für {LOSER} wird vor allem die fehlende Kontrolle zum Thema.',
				'Das Ergebnis ist mehr als eine Randnotiz: {WINNER} beweist, dass Namen und Ausgangsstärke in diesem Wettbewerb keine Punkte garantieren.'
			),
			'demolition' => array(
				'Der Abstand von {DIFF} Toren beschreibt die Kräfteverhältnisse an diesem Abend deutlich. {WINNER} kontrollierte Ergebnis und Rhythmus.',
				'{LOSER} fand über weite Strecken keinen Zugriff. {WINNER} bestrafte Fehler und hielt den Druck bis zum Ende hoch.',
				'Das Resultat lässt wenig Raum für Beschönigung. Während {WINNER} konsequent blieb, verlor {LOSER} zunehmend die Ordnung.',
				'Ein Sieg dieser Höhe wirkt über den Spieltag hinaus. {WINNER} schärft das eigene Profil, {LOSER} muss Antworten finden.'
			),
			'spectacle' => array(
				'{TOTAL_GOALS} Tore, wechselnde Spielphasen und kaum Ruhe: Beide Mannschaften suchten ihre Chancen, defensiv blieb vieles offen.',
				'Für neutrale Zuschauer war es ein Spektakel, für beide Trainer ein Abend mit reichlich Analysebedarf. Am Ende war {WINNER} effizienter.',
				'Das Spiel kippte mehrfach. Gerade deshalb wiegt jeder vergebene und jeder genutzte Abschluss in der Nachbetrachtung besonders schwer.',
				'Offensiv bot die Partie fast alles, defensiv allerdings ebenfalls. {WINNER} entschied den Schlagabtausch mit dem letzten klaren Vorteil.'
			),
			'drama' => array(
				'Bei nur {DIFF} Tor Unterschied entschieden Details. {WINNER} war in den Schlüsselmomenten einen Tick konsequenter.',
				'Über weite Strecken blieb die Begegnung offen. {LOSER} hatte Möglichkeiten, doch {WINNER} verteidigte den entscheidenden Vorsprung.',
				'Das Resultat erzählt von einem engen Vergleich, in dem weder Seite dauerhaft dominierte. Die bessere Ausbeute gab den Ausschlag.',
				'Für {LOSER} ist die Niederlage besonders bitter, weil das Spiel lange erreichbar blieb. {WINNER} nimmt genau daraus zusätzlichen Rückenwind mit.'
			),
			'draw' => array(
				'Keine Mannschaft konnte sich dauerhaft absetzen. Das Remis spiegelt einen Abend wider, an dem Kontrolle und Risiko im Gleichgewicht blieben.',
				'Beide Teams hatten ihre Phasen, doch für den entscheidenden Schritt fehlte Präzision. So bleibt die Ausgangslage offen.',
				'Die Punkteteilung hilft beiden nur bedingt. Gleichzeitig verhindert sie, dass ein direkter Konkurrent entscheidend davonzieht.',
				'Taktische Disziplin prägte viele Minuten. Wo sich Räume öffneten, fehlte häufig der letzte saubere Kontakt.'
			),
			'context' => array(
				'In der {PHASE} zählt das Ergebnis unmittelbar für den weiteren Weg. Entsprechend wird die Partie nicht nur nach Unterhaltung, sondern vor allem nach Wirkung bewertet.',
				'Die Runde ist noch nicht die ganze Geschichte, aber sie verschiebt die Ausgangslage. {WINNER} kann den nächsten Aufgaben mit mehr Ruhe begegnen.',
				'International werden Fehler schneller sichtbar. Genau deshalb besitzt dieses Ergebnis für Analyse und Selbstvertrauen besonderes Gewicht.',
				'Die nächste Aufgabe wird zeigen, ob der Auftritt ein einzelner Höhepunkt war oder der Beginn einer belastbaren Entwicklung.'
			),
			'outlook' => array(
				'Für {WINNER} geht es nun darum, den Eindruck zu bestätigen. {LOSER} braucht dagegen eine schnelle Reaktion.',
				'Das Ergebnis ist verbucht, die Fragen bleiben: Kann {WINNER} dieses Niveau halten, und wie verarbeitet {LOSER} den Rückschlag?',
				'Beide Trainer erhalten aus dieser Partie klare Hinweise. Die nächsten Begegnungen werden zeigen, wer die richtigen Schlüsse zieht.',
				'In der kommenden Runde wächst der Druck nicht automatisch, aber die Erwartungen haben sich durch diesen Abend verändert.',
				'Damit ist die Geschichte dieser Phase noch nicht beendet. Das Resultat liefert vielmehr den Ausgangspunkt für die nächste Ausgabe.'
			)
		);
	}
}

?>
