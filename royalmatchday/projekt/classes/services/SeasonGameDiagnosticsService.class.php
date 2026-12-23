<?php

/**
 * Read-only diagnostics for professional, reserve, youth, cup and international
 * season schedules. No schema or match data is changed by this service.
 */
class SeasonGameDiagnosticsService {

	private static $queryErrors = array();

	public static function run(DbConnection $db) {
		self::$queryErrors = array();
		$sections = array();

		$sections[] = self::checkRequirements($db);
		if (!self::hasCoreSchema($db)) {
			$sections[] = self::section('readiness', 'Gesamtbewertung', 'error', array(
				self::item(
					'error',
					'Saisonprüfung nicht möglich',
					'Mindestens eine erforderliche Kerntabelle oder Kernspalte fehlt. Die genaue Struktur steht im Abschnitt „Scheduler und technische Voraussetzungen“.',
					'Zuerst die Datei- und Kompatibilitätsdiagnose sowie die System-Diagnose ausführen und die fehlenden Datenbankstrukturen wiederherstellen.'
				),
			));
			return self::finish($sections);
		}

		$sections[] = self::checkSeasonRows($db);
		$sections[] = self::checkLeagueSchedules($db);
		$sections[] = self::checkCupAndInternationalSchedules($db);
		$sections[] = self::checkYouthSchedules($db);
		$sections[] = self::checkCalendarConflicts($db);
		$sections[] = self::checkCurrentAndNextSeasonReadiness($db);

		if (count(self::$queryErrors)) {
			$items = array();
			foreach (array_slice(self::$queryErrors, 0, 20) as $error) {
				$items[] = self::item(
					'error',
					'Diagnoseabfrage fehlgeschlagen',
					$error,
					'Die genannte Tabelle bzw. Spalte mit der System-Diagnose prüfen. Danach diese Seite erneut laden.'
				);
			}
			$sections[] = self::section('query-errors', 'Technische Diagnosefehler', 'error', $items);
		}

		return self::finish($sections);
	}

	private static function hasCoreSchema(DbConnection $db) {
		$required = array(
			'saison' => array('id', 'name', 'liga_id', 'beendet'),
			'liga' => array('id', 'name', 'land'),
			'verein' => array('id', 'name', 'liga_id', 'status', 'nationalteam'),
			'spiel' => array('id', 'spieltyp', 'liga_id', 'saison_id', 'spieltag', 'datum', 'home_verein', 'gast_verein', 'berechnet', 'pokalname', 'pokalrunde', 'pokalgruppe'),
		);
		foreach ($required as $table => $columns) {
			if (!self::tableExists($db, $table)) {
				return false;
			}
			foreach ($columns as $column) {
				if (!self::columnExists($db, $table, $column)) {
					return false;
				}
			}
		}
		return true;
	}

	private static function checkRequirements(DbConnection $db) {
		$items = array();
		$files = array(
			'classes/ScheduleGenerator.class.php' => 'Liga-Spielplangenerator',
			'classes/services/SeasonSchedulerService.class.php' => 'Season Scheduler',
			'classes/services/NationalCupService.class.php' => 'Nationale Pokale',
			'classes/services/InternationalCompetitionService.class.php' => 'Internationale Wettbewerbe',
			'classes/services/LeagueCupScheduleConflictService.class.php' => 'Terminabgleich Liga/Pokal',
			'classes/services/YouthLeagueDataService.class.php' => 'Jugendligen',
		);
		$missingFiles = array();
		foreach ($files as $path => $label) {
			if (!self::projectFileExists($path)) {
				$missingFiles[] = $label . ' (' . $path . ')';
			}
		}
		if (count($missingFiles)) {
			$items[] = self::item(
				'error',
				'Scheduler-Dateien fehlen',
				implode("\n", $missingFiles),
				'Die Dateien aus exakt derselben Projektversion hochladen und anschließend den Admin-Cache leeren.'
			);
		} else {
			$items[] = self::item(
				'ok',
				'Scheduler-Dateien vollständig',
				'Liga, Pokal, internationale Wettbewerbe, Jugend und Terminabgleich sind als Dateien vorhanden.',
				''
			);
		}

		$required = array(
			'saison' => array('id', 'name', 'liga_id', 'beendet'),
			'liga' => array('id', 'name', 'land'),
			'verein' => array('id', 'name', 'liga_id', 'status', 'nationalteam'),
			'spiel' => array('id', 'spieltyp', 'liga_id', 'saison_id', 'spieltag', 'datum', 'home_verein', 'gast_verein', 'berechnet', 'pokalname', 'pokalrunde', 'pokalgruppe'),
		);
		$schemaErrors = array();
		foreach ($required as $table => $columns) {
			if (!self::tableExists($db, $table)) {
				$schemaErrors[] = 'Tabelle fehlt: ' . $table;
				continue;
			}
			foreach ($columns as $column) {
				if (!self::columnExists($db, $table, $column)) {
					$schemaErrors[] = 'Spalte fehlt: ' . $table . '.' . $column;
				}
			}
		}
		if (count($schemaErrors)) {
			$items[] = self::item(
				'error',
				'Unvollständiges Saison-Schema',
				implode("\n", $schemaErrors),
				'Die System-Diagnose öffnen und die fehlenden DB-Strukturen ergänzen, bevor eine Saison generiert wird.'
			);
		} else {
			$items[] = self::item('ok', 'Kernschema vollständig', 'Alle für die Saisonprüfung benötigten Kerntabellen und Spalten sind vorhanden.', '');
		}

		return self::section('requirements', 'Scheduler und technische Voraussetzungen', self::severity($items), $items);
	}

	private static function checkSeasonRows(DbConnection $db) {
		$items = array();
		$rows = self::rows($db,
			"SELECT S.liga_id, MAX(L.name) AS league_name, MAX(L.land) AS land,"
			. " COUNT(*) AS season_count, GROUP_CONCAT(S.id ORDER BY S.id) AS season_ids"
			. " FROM saison S LEFT JOIN liga L ON L.id = S.liga_id"
			. " WHERE S.beendet = '0' GROUP BY S.liga_id HAVING COUNT(*) > 1"
		);
		if (count($rows)) {
			foreach (array_slice($rows, 0, 30) as $row) {
				$items[] = self::item(
					'error',
					'Mehrere offene Saisons: ' . self::leagueLabel($row),
					'Offene Saison-IDs: ' . (string) $row['season_ids'] . '. Dadurch können Frontend, Weltrangliste und automatische Wettbewerbe unterschiedliche Saisons verwenden.',
					'Unter „Saison-Sichtbarkeit“ prüfen, welche Saison gültig ist. Die ältere falsche Saison erst nach Kontrolle beenden oder entfernen.'
				);
			}
		} else {
			$items[] = self::item('ok', 'Keine parallelen offenen Liga-Saisons', 'Jede Liga besitzt höchstens eine offene Saison.', '');
		}

		$duplicates = self::rows($db,
			"SELECT S.liga_id, MAX(L.name) AS league_name, MAX(L.land) AS land, S.name,"
			. " COUNT(*) AS duplicate_count, GROUP_CONCAT(S.id ORDER BY S.id) AS season_ids"
			. " FROM saison S LEFT JOIN liga L ON L.id = S.liga_id"
			. " GROUP BY S.liga_id, S.name HAVING COUNT(*) > 1"
		);
		if (count($duplicates)) {
			foreach (array_slice($duplicates, 0, 30) as $row) {
				$items[] = self::item(
					'warn',
					'Doppelter Saisonname: ' . self::leagueLabel($row),
					'Saison „' . (string) $row['name'] . '“ existiert ' . (int) $row['duplicate_count'] . '-mal (IDs ' . (string) $row['season_ids'] . ').',
					'Prüfen, ob tatsächlich verschiedene Saisons denselben Namen tragen sollen. Andernfalls die versehentlich generierte Saison bereinigen.'
				);
			}
		} else {
			$items[] = self::item('ok', 'Keine doppelten Saison-Datensätze', 'Pro Liga und Saisonname wurde nur ein Datensatz gefunden.', '');
		}

		$endedOpenMatches = self::rows($db,
			"SELECT S.id, S.name, L.name AS league_name, COUNT(M.id) AS open_matches"
			. " FROM saison S LEFT JOIN liga L ON L.id = S.liga_id"
			. " INNER JOIN spiel M ON M.saison_id = S.id"
			. " WHERE S.beendet = '1' AND COALESCE(M.berechnet,'0') <> '1'"
			. " GROUP BY S.id, S.name, L.name HAVING COUNT(M.id) > 0"
		);
		foreach (array_slice($endedOpenMatches, 0, 20) as $row) {
			$items[] = self::item(
				'error',
				'Beendete Saison enthält offene Spiele',
				(string) $row['league_name'] . ' / ' . (string) $row['name'] . ' (ID ' . (int) $row['id'] . '): ' . (int) $row['open_matches'] . ' Spiele sind noch nicht berechnet.',
				'Saisonstatus und Spiele kontrollieren. Eine Saison darf erst beendet werden, wenn alle Pflichtspiele abgeschlossen oder bewusst storniert sind.'
			);
		}

		return self::section('season-rows', 'Saison-Datensätze: Profis und Reserve', self::severity($items), $items);
	}

	private static function checkLeagueSchedules(DbConnection $db) {
		$items = array();
		$seasonRows = self::rows($db,
			"SELECT S.id, S.name, S.liga_id, L.name AS league_name, L.land,"
			. (self::columnExists($db, 'liga', 'is_reserve') ? " COALESCE(L.is_reserve,0)" : " 0")
			. " AS is_reserve"
			. " FROM saison S INNER JOIN liga L ON L.id = S.liga_id"
			. " WHERE S.beendet = '0' ORDER BY S.id DESC LIMIT 120"
		);
		if (!count($seasonRows)) {
			$items[] = self::item('warn', 'Keine offene Saison vorhanden', 'Es gibt keine offene Profi- oder Reserve-Saison, deren Spielplan geprüft werden kann.', 'Mit dem Season Scheduler eine neue Saison erzeugen.');
			return self::section('league-schedules', 'Liga-Spielpläne: Profis und Reserve', 'warn', $items);
		}

		$matchRows = self::rows($db,
			"SELECT M.id, M.saison_id, M.liga_id, M.spieltag, M.datum, M.home_verein, M.gast_verein"
			. " FROM spiel M INNER JOIN saison S ON S.id = M.saison_id"
			. " WHERE S.beendet = '0' AND M.spieltyp = 'Ligaspiel'"
			. " ORDER BY M.saison_id, M.spieltag, M.id"
		);
		$matchesBySeason = array();
		foreach ($matchRows as $match) {
			$matchesBySeason[(int) $match['saison_id']][] = $match;
		}

		$activeCounts = array();
		$countRows = self::rows($db,
			"SELECT liga_id, COUNT(*) AS c FROM verein"
			. " WHERE status = '1' AND COALESCE(nationalteam,0) <> 1 GROUP BY liga_id"
		);
		foreach ($countRows as $row) {
			$activeCounts[(int) $row['liga_id']] = (int) $row['c'];
		}

		$healthy = 0;
		foreach ($seasonRows as $season) {
			$sid = (int) $season['id'];
			$lid = (int) $season['liga_id'];
			$label = ((int) $season['is_reserve'] === 1 ? 'Reserve: ' : 'Profis: ') . self::leagueLabel($season) . ' / ' . (string) $season['name'];
			$matches = isset($matchesBySeason[$sid]) ? $matchesBySeason[$sid] : array();
			$active = isset($activeCounts[$lid]) ? $activeCounts[$lid] : 0;
			if ($active >= 2 && !count($matches)) {
				$items[] = self::item('error', 'Spielplan fehlt: ' . $label, $active . ' aktive Vereine, aber kein Ligaspiel in Saison-ID ' . $sid . '.', 'Den Season Scheduler nur für diese Liga erneut ausführen oder den Spielplan gezielt generieren.');
				continue;
			}
			if (!count($matches)) {
				$items[] = self::item('info', 'Keine Prüfung nötig: ' . $label, 'Weniger als zwei aktive Vereine und kein Spielplan.', '');
				continue;
			}

			$teams = array();
			$pairs = array();
			$dayTeams = array();
			$selfMatches = array();
			$wrongLeague = array();
			$duplicateDayTeams = array();
			foreach ($matches as $match) {
				$home = (int) $match['home_verein'];
				$guest = (int) $match['gast_verein'];
				$matchday = (int) $match['spieltag'];
				if ($home < 1 || $guest < 1 || $home === $guest) {
					$selfMatches[] = (int) $match['id'];
				}
				if ((int) $match['liga_id'] !== $lid) {
					$wrongLeague[] = (int) $match['id'];
				}
				$teams[$home] = true;
				$teams[$guest] = true;
				$a = min($home, $guest);
				$b = max($home, $guest);
				$key = $a . ':' . $b;
				$pairs[$key] = isset($pairs[$key]) ? $pairs[$key] + 1 : 1;
				foreach (array($home, $guest) as $teamId) {
					$dayKey = $matchday . ':' . $teamId;
					$dayTeams[$dayKey] = isset($dayTeams[$dayKey]) ? $dayTeams[$dayKey] + 1 : 1;
					if ($dayTeams[$dayKey] > 1) {
						$duplicateDayTeams[$dayKey] = true;
					}
				}
			}
			$teamCount = count($teams);
			$baseMatches = $teamCount > 1 ? (int) (($teamCount * ($teamCount - 1)) / 2) : 0;
			$inferredRounds = $baseMatches > 0 && count($matches) % $baseMatches === 0 ? (int) (count($matches) / $baseMatches) : 0;
			$pairCounts = array_values($pairs);
			$pairMin = count($pairCounts) ? min($pairCounts) : 0;
			$pairMax = count($pairCounts) ? max($pairCounts) : 0;

			$problems = array();
			if (count($selfMatches)) {
				$problems[] = 'ungültige Selbst-/Leerbegegnungen: IDs ' . implode(', ', array_slice($selfMatches, 0, 12));
			}
			if (count($wrongLeague)) {
				$problems[] = 'falsche liga_id: Spiel-IDs ' . implode(', ', array_slice($wrongLeague, 0, 12));
			}
			if (count($duplicateDayTeams)) {
				$problems[] = count($duplicateDayTeams) . ' Doppelansetzung(en) am selben Spieltag';
			}
			if ($baseMatches > 0 && $inferredRounds < 1) {
				$problems[] = count($matches) . ' Spiele sind kein vollständiges Vielfaches der ' . $baseMatches . ' Paarungen einer Runde';
			} elseif ($inferredRounds > 0 && ($pairMin !== $inferredRounds || $pairMax !== $inferredRounds || count($pairs) !== $baseMatches)) {
				$problems[] = 'Paarungen unausgeglichen (erwartet je ' . $inferredRounds . '-mal, tatsächlich ' . $pairMin . ' bis ' . $pairMax . '-mal)';
			}
			if ($active > 0 && $teamCount !== $active) {
				$problems[] = $active . ' aktive Vereine, aber ' . $teamCount . ' Vereine im Spielplan';
			}

			if (count($problems)) {
				$items[] = self::item(
					'error',
					'Fehlerhafter Spielplan: ' . $label,
					implode("\n", $problems),
					'Spielplan nicht manuell ergänzen. Zuerst Vereinszuordnung und Saison-ID prüfen, danach den betroffenen Plan über den Scheduler kontrolliert neu erzeugen.'
				);
			} else {
				$healthy++;
			}
		}
		if ($healthy) {
			$items[] = self::item('ok', 'Vollständige Liga-Spielpläne', $healthy . ' offene Profi-/Reserve-Spielpläne sind paarweise ausgeglichen und ohne Doppelansetzung.', '');
		}

		return self::section('league-schedules', 'Liga-Spielpläne: Profis und Reserve', self::severity($items), $items);
	}

	private static function checkCupAndInternationalSchedules(DbConnection $db) {
		$items = array();
		$internationalNames = array_unique(array_filter(array(
			trim((string) getConfig('intcomp_cl_name', 'Champions League')),
			trim((string) getConfig('intcomp_el_name', 'Europa League')),
			trim((string) getConfig('intcomp_ecl_name', 'Conference League')),
			trim((string) getConfig('intcomp_supercup_name', 'Super Cup')),
		)));
		$matches = self::rows($db,
			"SELECT M.id, M.saison_id, S.name AS season_name, TRIM(COALESCE(M.pokalname,'')) AS cup_name,"
			. " TRIM(COALESCE(M.pokalrunde,'')) AS round_name, COALESCE(M.pokalgruppe,'') AS group_name,"
			. " M.datum, M.home_verein, M.gast_verein, COALESCE(M.berechnet,'0') AS calculated"
			. " FROM spiel M INNER JOIN saison S ON S.id = M.saison_id"
			. " WHERE S.beendet = '0' AND M.spieltyp = 'Pokalspiel' ORDER BY M.saison_id, M.pokalname, M.datum, M.id"
		);
		if (!count($matches)) {
			$items[] = self::item('warn', 'Keine Pokalspiele in offenen Saisons', 'Es wurden weder nationale noch internationale Pokalspiele in offenen Saisons gefunden.', 'Falls Pokale vorgesehen sind, den Season Scheduler mit aktivierter Pokal-/International-Option ausführen.');
			return self::section('cups', 'Pokal und internationale Auslosungen', 'warn', $items);
		}

		$competitions = array();
		$invalid = array();
		foreach ($matches as $match) {
			$name = (string) $match['cup_name'];
			$round = (string) $match['round_name'];
			if ($name === '' || $round === '' || (int) $match['home_verein'] < 1 || (int) $match['gast_verein'] < 1 || (int) $match['home_verein'] === (int) $match['gast_verein']) {
				$invalid[] = (int) $match['id'];
			}
			$key = (string) ($match['season_name'] ?? '') . '|' . $name;
			if (!isset($competitions[$key])) {
				$competitions[$key] = array(
					'season_id' => (int) $match['saison_id'],
					'season_name' => (string) ($match['season_name'] ?? ''),
					'season_ids' => array(),
					'name' => $name,
					'matches' => array(),
				);
			}
			$competitions[$key]['season_ids'][(int) $match['saison_id']] = true;
			$competitions[$key]['matches'][] = $match;
		}
		if (count($invalid)) {
			$items[] = self::item(
				'error',
				'Ungültige Pokalbegegnungen',
				'Betroffene Spiel-IDs: ' . implode(', ', array_slice($invalid, 0, 30)) . (count($invalid) > 30 ? ' …' : ''),
				'In der Pokal-Diagnose die Paarungen prüfen. Leere Teams, Selbstspiele oder Spiele ohne Wettbewerb/Runde müssen vor der Simulation korrigiert werden.'
			);
		}

		$healthy = 0;
		foreach ($competitions as $competition) {
			$seen = array();
			$duplicates = array();
			$finals = 0;
			$rounds = array();
			$teams = array();
			foreach ($competition['matches'] as $match) {
				$rounds[(string) $match['round_name']] = true;
				$teams[(int) $match['home_verein']] = true;
				$teams[(int) $match['gast_verein']] = true;
				if (strcasecmp((string) $match['round_name'], 'Finale') === 0 || strcasecmp((string) $match['round_name'], 'Final') === 0) {
					$finals++;
				}
				$dupKey = (string) $match['round_name'] . '|' . (int) $match['datum'] . '|' . (int) $match['home_verein'] . '|' . (int) $match['gast_verein'];
				if (isset($seen[$dupKey])) {
					$duplicates[] = (int) $match['id'];
				}
				$seen[$dupKey] = (int) $match['id'];
			}
			$problems = array();
			if (count((array) ($competition['season_ids'] ?? array())) > 1) {
				$problems[] = 'Wettbewerb ist auf mehrere Saison-IDs verteilt: '
					. implode(', ', array_keys((array) $competition['season_ids']));
			}
			if (count($duplicates)) {
				$problems[] = 'exakte Doppelbegegnungen: Spiel-IDs ' . implode(', ', array_slice($duplicates, 0, 12));
			}
			if ($finals > 1) {
				$problems[] = $finals . ' Finalspiele in derselben Saison (ohne explizite Hin-/Rückspielkennzeichnung)';
			}
			$isInternational = in_array((string) $competition['name'], $internationalNames, true);
			if (!$isInternational) {
				$cupNameEscaped = self::escape($db, (string) $competition['name']);
				$cupRows = self::rows(
					$db,
					"SELECT C.id,COUNT(R.id) AS round_count"
					. " FROM cup C LEFT JOIN cup_round R ON R.cup_id = C.id"
					. " WHERE TRIM(C.name) = '" . $cupNameEscaped . "' GROUP BY C.id ORDER BY C.id DESC LIMIT 1"
				);
				if (!count($cupRows)) {
					$problems[] = 'keine cup-/cup_round-Struktur zum Wettbewerb vorhanden';
				} else {
					$cupId = (int) ($cupRows[0]['id'] ?? 0);
					$actualRoundCount = (int) ($cupRows[0]['round_count'] ?? 0);
					$seasonConfig = array();
					if (self::tableExists($db, 'competition_season')) {
						$seasonIds = array_values(array_filter(array_map(
							'intval',
							array_keys((array) ($competition['season_ids'] ?? array()))
						)));
						if (!count($seasonIds)) {
							$seasonIds[] = (int) $competition['season_id'];
						}
						$seasonRows = self::rows(
							$db,
							"SELECT participant_count,main_field_size,qualification_count"
							. " FROM competition_season WHERE cup_id = " . $cupId
							. " AND season_id IN (" . implode(',', $seasonIds) . ')'
							. ' ORDER BY id DESC LIMIT 1'
						);
						if (count($seasonRows)) {
							$seasonConfig = $seasonRows[0];
						}
					}
					$participantCount = (int) ($seasonConfig['participant_count'] ?? 0);
					$mainSize = (int) ($seasonConfig['main_field_size'] ?? 0);
					$qualificationCount = (int) ($seasonConfig['qualification_count'] ?? 0);
					if ($mainSize < 2) {
						$participantCount = max($participantCount, count($teams));
						$mainSize = self::highestPowerOfTwo($participantCount);
						$qualificationCount = $participantCount > $mainSize ? ($participantCount - $mainSize) * 2 : 0;
					}
					$expectedRoundCount = $mainSize > 1 ? (int) round(log($mainSize, 2)) : 0;
					if ($qualificationCount > 0) {
						$expectedRoundCount++;
					}
					if ($expectedRoundCount > 0 && $actualRoundCount < $expectedRoundCount) {
						$problems[] = 'Rundenstruktur unvollständig: ' . $actualRoundCount . ' von erwarteten ' . $expectedRoundCount . ' Runden vorhanden';
					}
					if (
						$qualificationCount > 0
						&& self::tableExists($db, 'cup_round_pending')
						&& $actualRoundCount >= 2
					) {
						$roundRows = self::rows(
							$db,
							'SELECT id,name FROM cup_round WHERE cup_id = ' . $cupId . ' ORDER BY firstround_date ASC,id ASC LIMIT 2'
						);
						if (count($roundRows) >= 2) {
							$pendingRows = self::rows(
								$db,
								'SELECT COUNT(*) AS c FROM cup_round_pending WHERE cup_round_id = ' . (int) $roundRows[1]['id']
							);
							$pendingCount = (int) ($pendingRows[0]['c'] ?? 0);
							$expectedByes = max(0, $participantCount - $qualificationCount);
							$qualificationOpen = false;
							foreach ($competition['matches'] as $match) {
								if (
									strcasecmp((string) $match['round_name'], (string) $roundRows[0]['name']) === 0
									&& (string) $match['calculated'] !== '1'
								) {
									$qualificationOpen = true;
									break;
								}
							}
							if ($qualificationOpen && $pendingCount < $expectedByes) {
								$problems[] = 'Freilose für die Hauptrunde fehlen: ' . $pendingCount . ' von erwarteten ' . $expectedByes . ' Teams vorgemerkt';
							}
						}
					}
				}
				if (self::columnExists($db, 'liga', 'is_reserve')) {
					$teamIds = array_values(array_filter(array_map('intval', array_keys($teams))));
					if (count($teamIds)) {
						$reserveRows = self::rows(
							$db,
							'SELECT V.id,V.name FROM verein V INNER JOIN liga L ON L.id = V.liga_id'
							. ' WHERE V.id IN (' . implode(',', $teamIds) . ') AND L.is_reserve = 1'
						);
						if (count($reserveRows)) {
							$names = array();
							foreach ($reserveRows as $reserveRow) {
								$names[] = (string) ($reserveRow['name'] ?? ('#' . (int) $reserveRow['id']));
							}
							$problems[] = 'Reservevereine unzulässig im nationalen Pokal: ' . implode(', ', $names);
						}
					}
				}
			} elseif (
				(string) $competition['name'] !== trim((string) getConfig('intcomp_supercup_name', 'Super Cup'))
			) {
				$leaguePhaseMatches = array();
				foreach ($competition['matches'] as $match) {
					if (stripos((string) $match['round_name'], 'Ligaphase Spieltag ') === 0) {
						$leaguePhaseMatches[] = $match;
					}
				}
				if (count($leaguePhaseMatches)) {
					$teamSchedule = array();
					$matchdays = array();
					foreach ($leaguePhaseMatches as $match) {
						$home = (int) $match['home_verein'];
						$guest = (int) $match['gast_verein'];
						$matchdays[(string) $match['round_name']] = true;
						if (!isset($teamSchedule[$home])) $teamSchedule[$home] = array('home' => 0, 'away' => 0, 'opponents' => array());
						if (!isset($teamSchedule[$guest])) $teamSchedule[$guest] = array('home' => 0, 'away' => 0, 'opponents' => array());
						$teamSchedule[$home]['home']++;
						$teamSchedule[$guest]['away']++;
						$teamSchedule[$home]['opponents'][$guest] = true;
						$teamSchedule[$guest]['opponents'][$home] = true;
					}
					if (count($matchdays) !== 8) {
						$problems[] = 'Ligaphase besitzt ' . count($matchdays) . ' statt 8 Spieltage';
					}
					$badTeams = 0;
					foreach ($teamSchedule as $schedule) {
						if (
							(int) $schedule['home'] !== 4
							|| (int) $schedule['away'] !== 4
							|| count($schedule['opponents']) !== 8
						) {
							$badTeams++;
						}
					}
					if ($badTeams) {
						$problems[] = $badTeams . ' Verein(e) verletzen die Vorgabe 8 Gegner / 4 Heim / 4 Auswärts';
					}
				}
			}
			if (count($problems)) {
				$items[] = self::item(
					'error',
					'Auslosung prüfen: ' . $competition['name'],
					'Saison-ID ' . $competition['season_id'] . "\n" . implode("\n", $problems),
					'Die Pokal-Diagnose öffnen und exakte Duplikate bereinigen. Anschließend Teilnehmer und Runden erneut prüfen.'
				);
			} else {
				$healthy++;
			}
		}
		if ($healthy) {
			$items[] = self::item('ok', 'Pokal-Auslosungen formal schlüssig', $healthy . ' Wettbewerb(e) ohne Selbstspiel, leere Paarung oder exakte Doppelbegegnung. Geprüft wurden ' . count($matches) . ' Spiele.', '');
		}

		foreach ($internationalNames as $name) {
			$escaped = self::escape($db, $name);
			$split = self::rows($db,
				"SELECT COUNT(DISTINCT M.saison_id) AS season_count,"
				. " GROUP_CONCAT(DISTINCT M.saison_id ORDER BY M.saison_id) AS season_ids, COUNT(*) AS match_count"
				. " FROM spiel M INNER JOIN saison S ON S.id = M.saison_id"
				. " WHERE S.beendet = '0' AND M.spieltyp = 'Pokalspiel' AND TRIM(M.pokalname) = '" . $escaped . "'"
				. " HAVING COUNT(*) > 0"
			);
			if (count($split) && (int) $split[0]['season_count'] > 1) {
				$items[] = self::item(
					'error',
					'Internationaler Wettbewerb über mehrere Saisons verteilt: ' . $name,
					'Saison-IDs: ' . (string) $split[0]['season_ids'] . ', Spiele: ' . (int) $split[0]['match_count'] . '. Automatisierung und Finalauswertung verwenden dadurch möglicherweise verschiedene Saison-IDs.',
					'Nur eine kanonische Saison-ID für diesen internationalen Wettbewerb verwenden. Die übrigen Duplikate vor dem ersten Spiel kontrolliert entfernen.'
				);
			}
		}

		return self::section('cups', 'Pokal und internationale Auslosungen', self::severity($items), $items);
	}

	private static function highestPowerOfTwo($value) {
		$value = max(0, (int) $value);
		$power = 1;
		while (($power * 2) <= $value) {
			$power *= 2;
		}
		return $value > 0 ? $power : 0;
	}

	private static function checkYouthSchedules(DbConnection $db) {
		$items = array();
		$requiredTables = array('youth_league', 'youth_league_membership', 'youthmatch');
		$missing = array();
		foreach ($requiredTables as $table) {
			if (!self::tableExists($db, $table)) {
				$missing[] = $table;
			}
		}
		if (count($missing)) {
			$items[] = self::item(
				'warn',
				'Jugendliga-Diagnose nicht vollständig möglich',
				'Fehlende Tabelle(n): ' . implode(', ', $missing) . '.',
				'Wenn Jugendligen aktiv sind, deren Schema über die Jugendverwaltung bereitstellen. Andernfalls ist dieser Hinweis unkritisch.'
			);
			return self::section('youth', 'Jugendsaisons und Jugendspielpläne', 'warn', $items);
		}

		$columns = array('youth_league_match', 'youth_league_id', 'youth_saison_id', 'youth_spieltag', 'home_team_id', 'guest_team_id', 'matchdate');
		$missingColumns = array();
		foreach ($columns as $column) {
			if (!self::columnExists($db, 'youthmatch', $column)) {
				$missingColumns[] = 'youthmatch.' . $column;
			}
		}
		if (count($missingColumns)) {
			$items[] = self::item('error', 'Jugendspielplan-Schema unvollständig', implode("\n", $missingColumns), 'Die fehlenden Jugend-Upgrade-Spalten ergänzen, bevor ein weiterer Jugendspielplan erzeugt wird.');
			return self::section('youth', 'Jugendsaisons und Jugendspielpläne', 'error', $items);
		}

		$multiLeague = self::rows($db,
			"SELECT COALESCE(NULLIF(S.season_cycle_id,0),-M.saison_id) AS saison_id,M.verein_id,COUNT(*) AS league_count,"
			. " GROUP_CONCAT(M.youth_league_id ORDER BY M.youth_league_id) AS league_ids"
			. " FROM youth_league_membership M LEFT JOIN saison S ON S.id=M.saison_id"
			. " GROUP BY COALESCE(NULLIF(S.season_cycle_id,0),-M.saison_id),M.verein_id HAVING COUNT(*)>1"
		);
		foreach (array_slice($multiLeague, 0, 30) as $row) {
			$items[] = self::item(
				'error',
				'Jugendverein mehrfach in einer Saison eingeteilt',
				'Verein-ID ' . (int) $row['verein_id'] . ', Saison-ID ' . (int) $row['saison_id'] . ', Jugendligen ' . (string) $row['league_ids'] . '.',
				'Den Verein in dieser Saison genau einer Jugendliga zuordnen und den betroffenen Jugendspielplan anschließend neu aufbauen.'
			);
		}
		if (!count($multiLeague)) {
			$items[] = self::item('ok', 'Jugendzuordnungen eindeutig', 'Kein Verein ist in derselben Saison mehreren Jugendligen zugeordnet.', '');
		}

		$badMatches = self::rows($db,
			"SELECT GROUP_CONCAT(id ORDER BY id) AS ids, COUNT(*) AS c FROM youthmatch"
			. " WHERE youth_league_match = 1 AND (home_team_id < 1 OR guest_team_id < 1 OR home_team_id = guest_team_id)"
			. " HAVING COUNT(*) > 0"
		);
		if (count($badMatches)) {
			$items[] = self::item('error', 'Ungültige Jugendspiele', 'Spiel-IDs: ' . (string) $badMatches[0]['ids'], 'Die Jugendspiel-Diagnose öffnen und die fehlerhaften Begegnungen bereinigen.');
		}

		$duplicateMatches = self::rows($db,
			"SELECT youth_league_id, youth_saison_id, youth_spieltag, home_team_id, guest_team_id,"
			. " COUNT(*) AS c, GROUP_CONCAT(id ORDER BY id) AS ids FROM youthmatch"
			. " WHERE youth_league_match = 1"
			. " GROUP BY youth_league_id, youth_saison_id, youth_spieltag, home_team_id, guest_team_id"
			. " HAVING COUNT(*) > 1"
		);
		foreach (array_slice($duplicateMatches, 0, 25) as $row) {
			$items[] = self::item(
				'error',
				'Doppeltes Jugendspiel',
				'Jugendliga ' . (int) $row['youth_league_id'] . ', Saison ' . (int) $row['youth_saison_id'] . ', Spieltag ' . (int) $row['youth_spieltag'] . ', IDs ' . (string) $row['ids'] . '.',
				'Über die Jugendspiel-Diagnose das exakte Duplikat entfernen und danach den Spielplan erneut prüfen.'
			);
		}

		$plans = self::rows($db,
			"SELECT M.youth_league_id, M.saison_id, COUNT(DISTINCT M.verein_id) AS teams,"
			. " COUNT(Y.id) AS matches FROM youth_league_membership M"
			. " LEFT JOIN youthmatch Y ON Y.youth_league_match = 1 AND Y.youth_league_id = M.youth_league_id"
			. " AND Y.youth_saison_id = M.saison_id"
			. " GROUP BY M.youth_league_id, M.saison_id"
		);
		$healthy = 0;
		foreach ($plans as $plan) {
			$teams = (int) $plan['teams'];
			// The join multiplies matches by member count. Correct the aggregate before checking.
			$matches = $teams > 0 ? (int) ((int) $plan['matches'] / $teams) : 0;
			$base = $teams > 1 ? (int) (($teams * ($teams - 1)) / 2) : 0;
			if ($base > 0 && ($matches < 1 || $matches % $base !== 0)) {
				$items[] = self::item(
					'error',
					'Unvollständiger Jugendspielplan',
					'Jugendliga ' . (int) $plan['youth_league_id'] . ', Saison ' . (int) $plan['saison_id'] . ': ' . $teams . ' Teams, ' . $matches . ' Spiele; eine vollständige Runde benötigt ' . $base . ' Spiele.',
					'Mit dem Jugendspielplan-Neuaufbau genau diese Liga/Saison kontrolliert neu generieren.'
				);
			} elseif ($base > 0) {
				$healthy++;
			}
		}
		if ($healthy) {
			$items[] = self::item('ok', 'Jugendspielpläne vollständig', $healthy . ' Jugendspielplan/-pläne bestehen aus vollständigen Rundenzahlen.', '');
		}

		return self::section('youth', 'Jugendsaisons und Jugendspielpläne', self::severity($items), $items);
	}

	private static function checkCalendarConflicts(DbConnection $db) {
		$items = array();
		$splitMatchdays = self::rows($db,
			"SELECT S.name AS season_name, M.saison_id, M.liga_id, M.spieltag,"
			. " COUNT(DISTINCT M.datum) AS date_count, MIN(M.datum) AS first_time, MAX(M.datum) AS last_time"
			. " FROM spiel M INNER JOIN saison S ON S.id = M.saison_id"
			. " WHERE S.beendet = '0' AND M.spieltyp = 'Ligaspiel' AND M.spieltag > 0 AND M.datum > 0"
			. " GROUP BY S.name, M.saison_id, M.liga_id, M.spieltag"
			. " HAVING COUNT(DISTINCT M.datum) > 1"
			. " ORDER BY first_time ASC LIMIT 100"
		);
		if (count($splitMatchdays)) {
			foreach (array_slice($splitMatchdays, 0, 30) as $row) {
				$items[] = self::item(
					'error',
					'Ligaspieltag auf mehrere Termine verteilt',
					'Saison ' . (string) $row['season_name'] . ', Liga-ID ' . (int) $row['liga_id']
						. ', Spieltag ' . (int) $row['spieltag'] . ' liegt zwischen '
						. date('d.m.Y H:i', (int) $row['first_time']) . ' und '
						. date('d.m.Y H:i', (int) $row['last_time']) . '.',
					'Den Season Scheduler für die offene Saison erneut ausführen. Der Terminabgleich verschiebt jetzt immer den vollständigen Ligaspieltag.'
				);
			}
		} else {
			$items[] = self::item('ok', 'Ligaspieltage einheitlich terminiert', 'Alle Spiele eines Ligaspieltags besitzen denselben Termin.', '');
		}

		$conflicts = self::rows($db,
			"SELECT S.name AS season_name, X.team_id, DATE(FROM_UNIXTIME(X.datum)) AS match_day,"
			. " MIN(X.datum) AS first_time, COUNT(*) AS match_count,"
			. " GROUP_CONCAT(X.id ORDER BY X.id) AS match_ids,"
			. " GROUP_CONCAT(DISTINCT X.saison_id ORDER BY X.saison_id) AS season_ids"
			. " FROM ("
			. " SELECT id, saison_id, home_verein AS team_id, datum FROM spiel WHERE home_verein > 0"
			. " UNION ALL"
			. " SELECT id, saison_id, gast_verein AS team_id, datum FROM spiel WHERE gast_verein > 0"
			. " ) X INNER JOIN saison S ON S.id = X.saison_id"
			. " WHERE S.beendet = '0' AND X.datum > 0"
			. " GROUP BY S.name, X.team_id, DATE(FROM_UNIXTIME(X.datum)) HAVING COUNT(*) > 1"
			. " ORDER BY first_time ASC LIMIT 100"
		);
		if (count($conflicts)) {
			foreach (array_slice($conflicts, 0, 30) as $row) {
				$items[] = self::item(
					'error',
					'Doppelansetzung am selben Kalendertag',
					'Verein-ID ' . (int) $row['team_id'] . ', Saison ' . (string) $row['season_name']
						. ', ' . date('d.m.Y', (int) $row['first_time']) . ', Saison-IDs ' . (string) $row['season_ids']
						. ', Spiel-IDs ' . (string) $row['match_ids'] . '.',
					'Mit „Liga/Pokal-Termine“ Ligaspiele von Pokaltagen verschieben. Pokal gegen Pokal muss in der jeweiligen Auslosung korrigiert werden.'
				);
			}
		} else {
			$items[] = self::item('ok', 'Keine Terminüberschneidungen', 'Kein Verein ist in einer offenen Saison am selben Kalendertag mehrfach angesetzt.', '');
		}

		$scheduleRows = self::rows($db,
			"SELECT X.id, X.saison_id, S.name AS season_name, X.team_id, X.datum, X.spieltyp"
			. " FROM ("
			. " SELECT id, saison_id, home_verein AS team_id, datum, spieltyp FROM spiel WHERE home_verein > 0"
			. " UNION ALL"
			. " SELECT id, saison_id, gast_verein AS team_id, datum, spieltyp FROM spiel WHERE gast_verein > 0"
			. " ) X INNER JOIN saison S ON S.id = X.saison_id"
			. " WHERE S.beendet = '0' AND X.datum > 0"
			. " ORDER BY S.name ASC, X.team_id ASC, X.datum ASC, X.id ASC LIMIT 50000"
		);
		$minimumRestByTeam = array();
		$previousBySeasonTeam = array();
		$restConflicts = array();
		foreach ($scheduleRows as $row) {
			$teamId = (int) ($row['team_id'] ?? 0);
			$timestamp = (int) ($row['datum'] ?? 0);
			$seasonName = (string) ($row['season_name'] ?? '');
			if ($teamId < 1 || $timestamp < 1 || $seasonName === '') {
				continue;
			}
			if (!isset($minimumRestByTeam[$teamId])) {
				$minimumRest = max(0, (int) getConfig('competition_minimum_rest_days', 2));
				if (class_exists('CompetitionConfigurationService')) {
					$config = CompetitionConfigurationService::getNationalConfigForTeam($db, $teamId);
					$minimumRest = max(0, (int) ($config['minimum_rest_days'] ?? $minimumRest));
				}
				$minimumRestByTeam[$teamId] = $minimumRest;
			}

			$key = $seasonName . '|' . $teamId;
			if (isset($previousBySeasonTeam[$key])) {
				$previous = $previousBySeasonTeam[$key];
				$distance = $timestamp - (int) $previous['datum'];
				$minimumSeconds = (int) $minimumRestByTeam[$teamId] * 86400;
				$sameDay = date('Y-m-d', $timestamp) === date('Y-m-d', (int) $previous['datum']);
				if (!$sameDay && $minimumSeconds > 0 && $distance < $minimumSeconds) {
					$restConflicts[] = array(
						'team_id' => $teamId,
						'season_name' => $seasonName,
						'first_id' => (int) $previous['id'],
						'first_type' => (string) $previous['spieltyp'],
						'first_time' => (int) $previous['datum'],
						'second_id' => (int) $row['id'],
						'second_type' => (string) $row['spieltyp'],
						'second_time' => $timestamp,
						'minimum_rest_days' => (int) $minimumRestByTeam[$teamId],
						'gap_hours' => round($distance / 3600, 1),
					);
				}
			}
			$previousBySeasonTeam[$key] = $row;
		}
		if (count($restConflicts)) {
			foreach (array_slice($restConflicts, 0, 30) as $row) {
				$items[] = self::item(
					'warn',
					'Mindestabstand zwischen Pflichtspielen unterschritten',
					'Verein-ID ' . (int) $row['team_id'] . ', Saison ' . (string) $row['season_name']
						. ': Spiel ' . (int) $row['first_id'] . ' (' . (string) $row['first_type'] . ') am '
						. date('d.m.Y H:i', (int) $row['first_time']) . ' und Spiel ' . (int) $row['second_id']
						. ' (' . (string) $row['second_type'] . ') am ' . date('d.m.Y H:i', (int) $row['second_time'])
						. '. Abstand ' . (string) $row['gap_hours'] . ' Stunden, konfiguriert sind mindestens '
						. (int) $row['minimum_rest_days'] . ' Tag(e).',
					'Den Terminabgleich erneut ausführen oder den Spieltag manuell verschieben. Den Mindestabstand unter „Wettbewerbe > Kalender“ dauerhaft anpassen.'
				);
			}
		} else {
			$items[] = self::item('ok', 'Mindestabstand eingehalten', 'Zwischen den geplanten Pflichtspielen aller Vereine liegt mindestens der jeweils konfigurierte Abstand.', '');
		}

		$stale = self::rows($db,
			"SELECT COUNT(*) AS c, MIN(datum) AS oldest FROM spiel M INNER JOIN saison S ON S.id = M.saison_id"
			. " WHERE S.beendet = '0' AND COALESCE(M.berechnet,'0') <> '1' AND M.datum > 0 AND M.datum < " . (time() - 86400)
			. " HAVING COUNT(*) > 0"
		);
		if (count($stale)) {
			$items[] = self::item(
				'warn',
				'Überfällige, nicht berechnete Spiele',
				(int) $stale[0]['c'] . ' offene Spiele liegen mehr als 24 Stunden in der Vergangenheit; ältestes Datum ' . date('d.m.Y H:i', (int) $stale[0]['oldest']) . '.',
				'Simulation und Jobstatus prüfen. Vor einer neuen Saison klären, warum diese Spiele nicht berechnet wurden.'
			);
		}

		return self::section('calendar', 'Spieltermine und Überschneidungen', self::severity($items), $items);
	}

	private static function checkCurrentAndNextSeasonReadiness(DbConnection $db) {
		$items = array();
		$open = self::rows($db,
			"SELECT S.id, S.name, S.liga_id, L.name AS league_name, L.land,"
			. " SUM(CASE WHEN M.id IS NOT NULL THEN 1 ELSE 0 END) AS total_matches,"
			. " SUM(CASE WHEN M.id IS NOT NULL AND COALESCE(M.berechnet,'0') <> '1' THEN 1 ELSE 0 END) AS open_matches,"
			. " MIN(CASE WHEN M.id IS NOT NULL AND COALESCE(M.berechnet,'0') <> '1' THEN M.datum ELSE NULL END) AS next_match"
			. " FROM saison S INNER JOIN liga L ON L.id = S.liga_id"
			. " LEFT JOIN spiel M ON M.saison_id = S.id"
			. " WHERE S.beendet = '0' GROUP BY S.id, S.name, S.liga_id, L.name, L.land ORDER BY S.id DESC"
		);
		if (!count($open)) {
			$items[] = self::item('warn', 'Keine aktuelle Saison', 'Es existiert keine offene Saison.', 'Über den Season Scheduler eine Saison generieren.');
		} else {
			$ready = 0;
			foreach ($open as $season) {
				$total = (int) $season['total_matches'];
				$remaining = (int) $season['open_matches'];
				if ($total < 1) {
					continue;
				}
				if ($remaining < 1) {
					$items[] = self::item(
						'warn',
						'Offene Saison ohne offene Spiele',
						self::leagueLabel($season) . ' / ' . (string) $season['name'] . ' (ID ' . (int) $season['id'] . ') ist noch offen, obwohl alle ' . $total . ' Spiele berechnet sind.',
						'Saisonabschluss durchführen, bevor für dieselbe Liga eine weitere Saison angelegt wird.'
					);
				} else {
					$ready++;
				}
			}
			if ($ready) {
				$items[] = self::item('ok', 'Aktuelle Saison besitzt offene Spiele', $ready . ' Saison(en) haben einen laufenden oder zukünftigen Spielplan.', '');
			}
		}

		$futureStarts = self::rows($db,
			"SELECT S.id, S.name, L.name AS league_name, MIN(M.datum) AS first_match, COUNT(M.id) AS matches"
			. " FROM saison S INNER JOIN liga L ON L.id = S.liga_id"
			. " INNER JOIN spiel M ON M.saison_id = S.id"
			. " WHERE S.beendet = '0' GROUP BY S.id, S.name, L.name"
			. " HAVING MIN(M.datum) > " . (time() + 86400)
			. " ORDER BY first_match ASC"
		);
		if (count($futureStarts)) {
			$items[] = self::item(
				'info',
				'Vorausgeplante Saison(en) erkannt',
				count($futureStarts) . ' offene Saison(en) beginnen erst in der Zukunft. Das ist zulässig, solange pro Liga nur eine Saison offen ist und Pokale dieselbe kanonische Saison-ID verwenden.',
				''
			);
		} else {
			$items[] = self::item(
				'info',
				'Keine separate nächste Saison vorausgeplant',
				'Das ist kein Fehler. Der aktuelle Scheduler erwartet normalerweise höchstens eine offene Saison pro Liga.',
				'Die nächste Saison erst erzeugen, wenn die aktuelle Saison abgeschlossen ist, oder vorher konsequent als einzige offene Saison führen.'
			);
		}

		$dependencyProblems = array();
		if (!self::projectFileExists('admin/pages/season-scheduler.php')) {
			$dependencyProblems[] = 'Adminseite season-scheduler.php fehlt';
		}
		if (!self::projectFileExists('admin/pages/season-complete.php')) {
			$dependencyProblems[] = 'Adminseite season-complete.php fehlt';
		}
		if (!self::projectFileExists('classes/jobs/SimulateMatchesJob.class.php')) {
			$dependencyProblems[] = 'SimulateMatchesJob fehlt';
		}
		if (count($dependencyProblems)) {
			$items[] = self::item('error', 'Saisonablauf unvollständig', implode("\n", $dependencyProblems), 'Die fehlenden Dateien aus derselben Projektversion hochladen.');
		} else {
			$items[] = self::item('ok', 'Lebenszyklus vollständig', 'Generierung, Simulation und Saisonabschluss sind als Komponenten vorhanden.', '');
		}

		return self::section('readiness', 'Aktuelle und nächste Saison: Startbereitschaft', self::severity($items), $items);
	}

	private static function finish(array $sections) {
		$summary = array('error' => 0, 'warn' => 0, 'ok' => 0, 'info' => 0);
		foreach ($sections as $section) {
			foreach ((array) ($section['items'] ?? array()) as $item) {
				$level = (string) ($item['level'] ?? 'info');
				if (isset($summary[$level])) {
					$summary[$level]++;
				}
			}
		}
		$readiness = $summary['error'] > 0 ? 'error' : ($summary['warn'] > 0 ? 'warn' : 'ok');
		return array('summary' => $summary, 'readiness' => $readiness, 'sections' => $sections);
	}

	private static function section($id, $title, $severity, array $items) {
		return array('id' => $id, 'title' => $title, 'severity' => $severity, 'items' => $items);
	}

	private static function item($level, $title, $detail, $solution) {
		return array(
			'level' => $level,
			'title' => (string) $title,
			'detail' => (string) $detail,
			'solution' => (string) $solution,
		);
	}

	private static function severity(array $items) {
		$severity = 'ok';
		foreach ($items as $item) {
			$level = (string) ($item['level'] ?? 'info');
			if ($level === 'error') {
				return 'error';
			}
			if ($level === 'warn') {
				$severity = 'warn';
			} elseif ($level === 'info' && $severity === 'ok') {
				$severity = 'info';
			}
		}
		return $severity;
	}

	private static function rows(DbConnection $db, $sql) {
		$rows = array();
		try {
			$result = @$db->connection->query($sql);
			if (!$result) {
				self::$queryErrors[] = (string) $db->connection->error . "\nSQL: " . $sql;
				return $rows;
			}
			while ($row = $result->fetch_assoc()) {
				$rows[] = $row;
			}
			$result->free();
		} catch (Throwable $e) {
			self::$queryErrors[] = $e->getMessage() . "\nSQL: " . $sql;
		}
		return $rows;
	}

	private static function tableExists(DbConnection $db, $table) {
		if (!preg_match('/^[A-Za-z0-9_]+$/', (string) $table)) {
			return false;
		}
		$escaped = self::escape($db, $table);
		$rows = self::rows($db, "SELECT COUNT(*) AS c FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $escaped . "'");
		return count($rows) && (int) $rows[0]['c'] > 0;
	}

	private static function columnExists(DbConnection $db, $table, $column) {
		if (!preg_match('/^[A-Za-z0-9_]+$/', (string) $table) || !preg_match('/^[A-Za-z0-9_]+$/', (string) $column)) {
			return false;
		}
		$rows = self::rows(
			$db,
			"SELECT COUNT(*) AS c FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE()"
			. " AND TABLE_NAME = '" . self::escape($db, $table) . "' AND COLUMN_NAME = '" . self::escape($db, $column) . "'"
		);
		return count($rows) && (int) $rows[0]['c'] > 0;
	}

	private static function escape(DbConnection $db, $value) {
		return method_exists($db->connection, 'real_escape_string')
			? $db->connection->real_escape_string((string) $value)
			: addslashes((string) $value);
	}

	private static function projectFileExists($relativePath) {
		$base = defined('BASE_FOLDER') ? BASE_FOLDER : dirname(__FILE__) . '/../..';
		return is_readable(rtrim($base, '/\\') . '/' . ltrim(str_replace('\\', '/', (string) $relativePath), '/'));
	}

	private static function leagueLabel(array $row) {
		$name = trim((string) ($row['league_name'] ?? ''));
		$land = trim((string) ($row['land'] ?? ''));
		if ($name === '') {
			$name = 'Liga-ID ' . (int) ($row['liga_id'] ?? 0);
		}
		return $name . ($land !== '' ? ' (' . $land . ')' : '');
	}
}
