<?php
/**
 * FTG Eckball-Folgekategorien.
 *
 * Diese Texte beschreiben nur, warum es zur Ecke kommt. Die eigentliche Ecke
 * wird danach weiterhin durch die zentrale Standardlogik simuliert.
 */

$prefixes = array(
	'Die Situation entwickelt sich schnell',
	'Das wird gefaehrlich',
	'Jetzt muss die Defensive reagieren',
	'Die Aktion laeuft weiter',
	'Hier entsteht Druck',
	'Die Offensive bleibt am Ball',
	'Der Angriff nimmt Tempo auf',
	'Im entscheidenden Moment',
	'Kurz vor dem Strafraum',
	'Die naechste gefaehrliche Aktion',
	'Unter hohem Druck',
	'Die Defensive wird gefordert',
	'Der Ball kommt in die Gefahrenzone',
	'Jetzt wird es eng',
	'Die Aktion ist noch nicht vorbei',
	'Im letzten Moment',
	'Die angreifende Mannschaft sucht den Abschluss',
	'Hier zaehlt die letzte Beruehrung',
	'Die Defensive kommt gerade noch dazwischen',
	'Eine enge Szene',
);

$tails = array(
	'Der letzte Kontakt kommt von der Defensive - folgerichtig gibt es Eckball.',
	'Der Schiedsrichter zeigt auf die Eckfahne. Ecke fuer die angreifende Mannschaft.',
	'Die unmittelbare Gefahr ist abgewehrt, doch es geht mit einer Ecke weiter.',
	'Der Ball ist aus dem Spiel und nach dem letzten defensiven Kontakt folgt ein Eckstoss.',
	'Die Abwehr verhindert Schlimmeres, muss nun aber den anschliessenden Eckball verteidigen.',
);

$base = array(
	'Parade_zur_Ecke' => array(
		'{sp1} pariert den Abschluss und lenkt den Ball ueber die eigene Torauslinie.',
		'parade_to_corner',
		array('sp1' => 'Torwart'),
	),
	'Schussblock_zur_Ecke' => array(
		'{sp2} kommt zum Abschluss, doch {sp1} blockt den Schuss und faelscht ihn ins eigene Toraus ab.',
		'shot_block_to_corner',
		array('sp1' => 'blockender Verteidiger', 'sp2' => 'Schuetze'),
	),
	'Flankenblock_zur_Ecke' => array(
		'{sp1} bringt den Ball von aussen in die Mitte, doch {sp2} blockt die Hereingabe ins eigene Toraus.',
		'cross_block_to_corner',
		array('sp1' => 'Flankengeber', 'sp2' => 'blockender Verteidiger'),
	),
	'Sprintduell_Notklaerung_Ecke' => array(
		'{sp1} setzt {sp2} im Laufduell unter Druck; {sp2} erreicht den Ball noch und klaert ueber die eigene Torauslinie.',
		'sprint_clearance_to_corner',
		array('sp1' => 'druckmachender Angreifer', 'sp2' => 'klaerender Verteidiger'),
	),
	'Freistoss_Mauer_Ecke' => array(
		'{sp1} bringt den Freistoss direkt auf das Tor, doch die Mauer blockt und faelscht den Ball ueber die Torauslinie ab.',
		'free_kick_wall_to_corner',
		array('sp1' => 'Freistossschuetze'),
	),
	'Abfaelschung_zur_Ecke' => array(
		'{sp1} bringt den Ball in eine gefaehrliche Zone, ein Verteidiger ist noch dran und faelscht ihn ins eigene Toraus ab.',
		'deflection_to_corner',
		array('sp1' => 'angreifender Spieler'),
	),
);

$cornerFollowupRows = array();
foreach ($base as $category => $info) {
	for ($i = 0; $i < 20; $i++) {
		$cornerFollowupRows[] = array(
			'aktion' => $category,
			'nachricht' => $prefixes[$i] . ': ' . $info[0] . ' ' . $tails[$i % count($tails)],
			'context_hard' => json_encode(array('scene_category' => $category), JSON_UNESCAPED_SLASHES),
			'context_soft' => json_encode(array('restart_type' => 'corner', 'exit_line' => 'goal_line', 'last_touch_team' => 'defending'), JSON_UNESCAPED_SLASHES),
			'variant_group' => $info[1],
			'length_type' => 'medium',
			'intensity' => 'important',
			'selection_weight' => 100,
			'context_version' => 1,
			'roles' => $info[2],
		);
	}
}

return $cornerFollowupRows;
