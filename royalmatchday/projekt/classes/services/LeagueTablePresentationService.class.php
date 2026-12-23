<?php

/**
 * Enriches senior league tables with form, zones, badges and header highlights.
 */
class LeagueTablePresentationService {

	/**
	 * Build the fixed FTG table zones from the league level and size.
	 * Presentation only: promotion/relegation simulation still uses its own rules.
	 */
	public static function buildMarkersForLevel($leagueLevel, $teamCount, $relegateCount = 0, $conferenceEnabled = false) {
		$level = max(1, (int) $leagueLevel);
		$teamCount = max(0, (int) $teamCount);
		$relegateCount = (int) $relegateCount > 0 ? (int) $relegateCount : (($level <= 2) ? 3 : 0);
		$bottomStart = $relegateCount > 0 ? max(1, $teamCount - $relegateCount + 1) : $teamCount + 1;
		$markers = array();

		if ($teamCount < 1) {
			return $markers;
		}
		$markers[] = array('name' => $level === 1 ? 'Meister & Champions-League-Teilnahme' : 'Meister & Aufstieg', 'color' => '#D4AF37', 'place_from' => 1, 'place_to' => 1, 'zone' => 'meister', 'tag' => 'M');
		$promoEnd = min(3, $bottomStart - 1, $teamCount);
		if ($level >= 2 && $promoEnd >= 2) {
			$markers[] = array('name' => 'Aufstieg', 'color' => '#22C55E', 'place_from' => 2, 'place_to' => $promoEnd, 'zone' => 'up', 'tag' => 'AUF');
		}
		if ($level === 1) {
			$clEnd = min(3, $bottomStart - 1, $teamCount);
			if ($clEnd >= 2) {
				$markers[] = array('name' => 'Champions League', 'color' => '#2563EB', 'place_from' => 2, 'place_to' => $clEnd, 'zone' => 'cl', 'tag' => 'CL');
			}
			$elEnd = min(6, $bottomStart - 1, $teamCount);
			if ($elEnd >= 4) {
				$markers[] = array('name' => 'Europa League', 'color' => '#F59E0B', 'place_from' => 4, 'place_to' => $elEnd, 'zone' => 'el', 'tag' => 'EL');
			}
			$eclEnd = min(9, $bottomStart - 1, $teamCount);
			if ($conferenceEnabled && $eclEnd >= 7) {
				$markers[] = array('name' => 'Conference League', 'color' => '#10B981', 'place_from' => 7, 'place_to' => $eclEnd, 'zone' => 'ecl', 'tag' => 'ECL');
			}
		}
		if ($relegateCount > 0 && $bottomStart <= $teamCount) {
			$markers[] = array('name' => 'Abstieg', 'color' => '#EF4444', 'place_from' => $bottomStart, 'place_to' => $teamCount, 'zone' => 'down', 'tag' => 'AB');
		}
		return $markers;
	}

	public static function buildSystemMarkers(DbConnection $db, $leagueId, $teamCount) {
		$level = 1;
		$relegateCount = 0;
		if ($db && isset($db->connection)) {
			$r = @$db->querySelect('league_level,relegate_count', 'liga', 'id = %d', (int) $leagueId, 1);
			if ($r && ($row = $r->fetch_array())) {
				$level = (int) ($row['league_level'] ?? 1);
				$relegateCount = (int) ($row['relegate_count'] ?? 0);
			}
			if ($r) {
				$r->free();
			}
		}
		return self::buildMarkersForLevel($level, $teamCount, $relegateCount, SeasonSchedulerService::conferenceLeagueEnabled($db));
	}

	/**
	 * @return array<string,array{results:array<int,string>,points:int}>
	 */
	public static function getFormByTeamId(DbConnection $db, $leagueId, $seasonId, $window = 5) {
		$seasonId = (int) $seasonId;
		$leagueId = (int) $leagueId;
		if ($seasonId < 1 || $leagueId < 1) {
			return array();
		}
		$window = max(3, min(8, (int) $window));
		$teams = array();
		$r = $db->querySelect('id', 'verein', "liga_id = %d AND status = '1' AND nationalteam = '0'", $leagueId);
		while ($row = $r->fetch_array()) {
			$tid = (int) ($row['id'] ?? 0);
			$teams[$tid] = array('results' => array(), 'points' => 0);
		}
		$r->free();
		if (!count($teams)) {
			return array();
		}

		$sql = "SELECT home_verein, gast_verein, home_tore, gast_tore
			FROM spiel
			WHERE saison_id = " . $seasonId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1'
			ORDER BY spieltag DESC, id DESC";
		$res = @$db->connection->query($sql);
		if ($res) {
			while ($m = $res->fetch_assoc()) {
				$hid = (int) ($m['home_verein'] ?? 0);
				$gid = (int) ($m['gast_verein'] ?? 0);
				if (!isset($teams[$hid]) || !isset($teams[$gid])) {
					continue;
				}
				$ht = (int) ($m['home_tore'] ?? 0);
				$gt = (int) ($m['gast_tore'] ?? 0);
				self::pushFormMatch($teams[$hid], $window, $ht, $gt);
				self::pushFormMatch($teams[$gid], $window, $gt, $ht);
			}
			$res->free();
		}
		return $teams;
	}

	private static function pushFormMatch(array &$teamRow, $window, $gf, $ga) {
		if (count($teamRow['results']) >= (int) $window) {
			return;
		}
		$gf = (int) $gf;
		$ga = (int) $ga;
		if ($gf > $ga) {
			$teamRow['points'] += 3;
			$teamRow['results'][] = 'W';
		} elseif ($gf === $ga) {
			$teamRow['points'] += 1;
			$teamRow['results'][] = 'D';
		} else {
			$teamRow['results'][] = 'L';
		}
	}

	public static function getCurrentSeasonRow(DbConnection $db, $leagueId) {
		$leagueId = (int) $leagueId;
		$r = $db->querySelect(
			'S.id,S.name,S.beendet',
			'saison AS S',
			"S.liga_id = %d AND S.beendet = '0' AND EXISTS (SELECT 1 FROM spiel M WHERE M.saison_id = S.id AND M.liga_id = S.liga_id AND M.spieltyp = 'Ligaspiel') ORDER BY S.id DESC",
			$leagueId,
			1
		);
		$row = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		return $row ? $row : array();
	}

	public static function getCurrentMatchday(DbConnection $db, $seasonId) {
		$seasonId = (int) $seasonId;
		if ($seasonId < 1) {
			return 0;
		}
		$sql = "SELECT MAX(spieltag) AS md FROM spiel
			WHERE saison_id = " . $seasonId . " AND spieltyp = 'Ligaspiel' AND berechnet = '1'";
		$res = @$db->connection->query($sql);
		if (!$res) {
			return 0;
		}
		$row = $res->fetch_assoc();
		$res->free();
		return (int) ($row['md'] ?? 0);
	}

	public static function countLiveLeagueMatches(DbConnection $db, $seasonId) {
		$seasonId = (int) $seasonId;
		if ($seasonId < 1) {
			return 0;
		}
		$now = (int) getNowAsTimestamp();
		$intervalMin = max(1, (int) getConfig('simulation_interval', 60));
		$freshKickoffFromTs = $now - (($intervalMin * 60) + 120);
		$sql = "SELECT COUNT(*) AS c FROM spiel
			WHERE saison_id = " . $seasonId . " AND spieltyp = 'Ligaspiel' AND berechnet != '1'
			AND (minutes > 0 OR (minutes = 0 AND datum <= " . $now . " AND datum >= " . $freshKickoffFromTs . "))";
		$res = @$db->connection->query($sql);
		if (!$res) {
			return 0;
		}
		$row = $res->fetch_assoc();
		$res->free();
		return (int) ($row['c'] ?? 0);
	}

	/**
	 * @param array<int,array> $teams
	 * @param array<int,array> $markers
	 * @return array<int,array>
	 */
	public static function enrichTeams(array $teams, array $markers, array $formByTeam, array $highlights = array()) {
		$teamCount = count($teams);
		$maxGoals = 0;
		$minAgainst = PHP_INT_MAX;
		$leaderId = 0;
		foreach ($teams as $idx => $team) {
			$gf = (int) ($team['goals'] ?? 0);
			$ga = (int) ($team['goals_received'] ?? 0);
			if ($gf > $maxGoals) {
				$maxGoals = $gf;
			}
			if ($ga < $minAgainst) {
				$minAgainst = $ga;
			}
			if ($idx === 0) {
				$leaderId = (int) ($team['id'] ?? 0);
			}
		}

		$out = array();
		$place = 0;
		foreach ($teams as $team) {
			$place++;
			$tid = (int) ($team['id'] ?? 0);
			$form = isset($formByTeam[$tid]) ? $formByTeam[$tid] : array('results' => array(), 'points' => 0);
			$letters = array_values($form['results'] ?? array());

			$zone = self::resolveRowZone($place, $teamCount, $markers);
			$marker = self::resolveMarkerForPlace($place, $markers);

			$badges = array();
			if ($tid === $leaderId && $leaderId > 0) {
				$badges[] = 'leader';
			}
			if ($tid === (int) ($highlights['best_offense_team_id'] ?? 0) && $maxGoals > 0) {
				$badges[] = 'offense';
			}
			if ($tid === (int) ($highlights['best_defense_team_id'] ?? 0) && $minAgainst < PHP_INT_MAX) {
				$badges[] = 'defense';
			}
			$streak = self::winStreak($letters);
			if ($streak >= 3) {
				$badges[] = 'streak';
			} elseif (self::formPoints($letters) >= 10 && count($letters) >= 3) {
				$badges[] = 'form';
			}

			$team['place'] = $place;
			$team['form_letters'] = $letters;
			$team['row_zone'] = $zone;
			$team['marker_color'] = (string) ($marker['color'] ?? '');
			$team['marker_label'] = (string) ($marker['label'] ?? '');
			$team['zone_accent'] = self::zoneAccentColor($zone, $team['marker_color']);
			$team['zone_tag'] = (string) ($marker['tag'] ?? self::zoneShortTag($zone));
			$team['badges'] = $badges;
			$team['win_streak'] = $streak;
			$team['form_points'] = self::formPoints($letters);
			$team['goals_display'] = (int) ($team['goals'] ?? 0) . ':' . (int) ($team['goals_received'] ?? 0);
			$team['is_live'] = !empty($team['has_live_match']);

			$prev = (int) ($team['previous_rank'] ?? 0);
			if ($prev > 0 && $prev < $place) {
				$team['trend'] = 'down';
			} elseif ($prev > $place) {
				$team['trend'] = 'up';
			} else {
				$team['trend'] = 'same';
			}

			$out[] = $team;
		}
		return $out;
	}

	/**
	 * @param array<int,array> $teams
	 * @return array<string,mixed>
	 */
	public static function buildHighlights(array $teams) {
		$bestOffenseId = 0;
		$bestDefenseId = 0;
		$maxG = -1;
		$minGa = PHP_INT_MAX;
		$leader = null;
		foreach ($teams as $i => $t) {
			if ($i === 0) {
				$leader = $t;
			}
			$gf = (int) ($t['goals'] ?? 0);
			$ga = (int) ($t['goals_received'] ?? 0);
			if ($gf > $maxG) {
				$maxG = $gf;
				$bestOffenseId = (int) ($t['id'] ?? 0);
			}
			if ($ga < $minGa) {
				$minGa = $ga;
				$bestDefenseId = (int) ($t['id'] ?? 0);
			}
		}
		return array(
			'leader_team_id' => (int) ($leader['id'] ?? 0),
			'leader_name' => (string) ($leader['name'] ?? ''),
			'best_offense_team_id' => $bestOffenseId,
			'best_offense_name' => self::teamNameById($teams, $bestOffenseId),
			'best_offense_goals' => $maxG > 0 ? $maxG : 0,
			'best_defense_team_id' => $bestDefenseId,
			'best_defense_name' => self::teamNameById($teams, $bestDefenseId),
			'best_defense_goals' => $minGa < PHP_INT_MAX ? $minGa : 0,
		);
	}

	private static function teamNameById(array $teams, $teamId) {
		$teamId = (int) $teamId;
		foreach ($teams as $t) {
			if ((int) ($t['id'] ?? 0) === $teamId) {
				return (string) ($t['name'] ?? '');
			}
		}
		return '';
	}

	private static function formPoints(array $letters) {
		$pts = 0;
		foreach ($letters as $l) {
			if ($l === 'W') {
				$pts += 3;
			} elseif ($l === 'D') {
				$pts += 1;
			}
		}
		return $pts;
	}

	private static function winStreak(array $letters) {
		$n = 0;
		foreach ($letters as $l) {
			if ($l !== 'W') {
				break;
			}
			$n++;
		}
		return $n;
	}

	private static function resolveMarkerForPlace($place, array $markers) {
		foreach ($markers as $marker) {
			$from = (int) ($marker['place_from'] ?? 0);
			$to = (int) ($marker['place_to'] ?? 0);
			if ($from <= $place && $to >= $place) {
				$label = (string) ($marker['name'] ?? '');
				if (function_exists('hasMessage') && hasMessage($label)) {
					$label = getMessage($label);
				}
				return array(
					'color' => (string) ($marker['color'] ?? ''),
					'label' => $label,
					'zone' => (string) ($marker['zone'] ?? ''),
					'tag' => (string) ($marker['tag'] ?? ''),
				);
			}
		}
		return array('color' => '', 'label' => '', 'zone' => '', 'tag' => '');
	}

	public static function markerForPlace($place, array $markers) {
		return self::resolveMarkerForPlace((int) $place, $markers);
	}

	public static function zoneForPlace($place, array $markers) {
		return self::resolveRowZone((int) $place, 99, $markers);
	}

	private static function resolveRowZone($place, $teamCount, array $markers) {
		$place = (int) $place;
		$marker = self::resolveMarkerForPlace($place, $markers);
		$label = strtolower((string) ($marker['label'] ?? ''));
		if ((string) ($marker['zone'] ?? '') !== '') {
			return (string) $marker['zone'];
		}

		if (strpos($label, 'abstieg') !== false || strpos($label, 'absteiger') !== false) {
			return 'down';
		}
		if (strpos($label, 'europa') !== false || strpos($label, 'europa league') !== false) {
			return 'el';
		}
		if (strpos($label, 'relegation') !== false || strpos($label, 'abstiegspiel') !== false) {
			return 'down';
		}

		if (strpos($label, 'meister') !== false && $place === 1) {
			return 'meister';
		}
		if (strpos($label, 'champion') !== false || strpos($label, 'cl') !== false
			|| strpos($label, 'meister') !== false || strpos($label, 'champions') !== false) {
			if ($place === 1) {
				return 'meister';
			}
			if ($place === 2) {
				return 'cl';
			}
			if ($place >= 3 && $place <= 4) {
				return 'el';
			}
			return 'mid';
		}

		if ($place >= 1 && $place <= 4 && self::placeInAnyTopEuropeanMarker($place, $markers)) {
			if ($place === 1) {
				return 'meister';
			}
			if ($place === 2) {
				return 'cl';
			}
			if ($place >= 3 && $place <= 4) {
				return 'el';
			}
		}

		return 'mid';
	}

	private static function placeInAnyTopEuropeanMarker($place, array $markers) {
		foreach ($markers as $marker) {
			$from = (int) ($marker['place_from'] ?? 0);
			$to = (int) ($marker['place_to'] ?? 0);
			if ($from <= $place && $to >= $place && $to <= 6) {
				$label = strtolower((string) ($marker['name'] ?? ''));
				if (function_exists('hasMessage') && hasMessage($label)) {
					$label = strtolower(getMessage($label));
				}
				if (strpos($label, 'champion') !== false || strpos($label, 'cl') !== false
					|| strpos($label, 'meister') !== false || strpos($label, 'europa') !== false) {
					return true;
				}
			}
		}
		return false;
	}

	private static function legendColorForZone($zone, $markerColor = '') {
		if (in_array((string) $zone, array('meister', 'cl', 'el', 'ecl', 'up'), true)) {
			return self::zoneAccentColor($zone);
		}
		if ((string) $zone === 'down') {
			return self::zoneAccentColor('down', $markerColor);
		}
		$color = trim((string) $markerColor);
		if ($color !== '' && $color[0] === '#') {
			return $color;
		}
		return self::zoneAccentColor($zone, $markerColor);
	}

	public static function zoneAccentColor($zone, $markerColor = '') {
		switch ((string) $zone) {
			case 'meister': return '#D4AF37';
			case 'cl': return '#2563EB';
			case 'el': return '#F59E0B';
			case 'ecl': return '#10B981';
			case 'up': return '#22C55E';
			case 'down':
				$color = trim((string) $markerColor);
				if ($color !== '' && $color[0] === '#') {
					return $color;
				}
				return '#EF4444';
			default: return 'transparent';
		}
	}

	/**
	 * @return array<int,array{label:string,color:string,zone:string}>
	 */
	public static function buildLegendEntries(array $markers) {
		$out = array();
		foreach ($markers as $marker) {
			$from = (int) ($marker['place_from'] ?? 0);
			$to = (int) ($marker['place_to'] ?? 0);
			if ($from < 1 || $to < $from) {
				continue;
			}
			$label = (string) ($marker['name'] ?? '');
			if (function_exists('hasMessage') && hasMessage($label)) {
				$label = getMessage($label);
			}
			$labelLc = strtolower($label);
			$zone = (string) ($marker['zone'] ?? self::resolveRowZone($from, max($from, $to), array($marker)));
			$color = self::legendColorForZone($zone, (string) ($marker['color'] ?? ''));
			$range = ($from === $to) ? ('Platz ' . $from) : ('Plätze ' . $from . '–' . $to);
			$out[] = array(
				'label' => $label,
				'range' => $range,
				'color' => $color,
				'zone' => $zone,
				'sort' => $from,
			);
		}
		usort($out, function($a, $b) {
			return (int) $a['sort'] - (int) $b['sort'];
		});
		return $out;
	}

	private static function zoneShortTag($zone) {
		switch ((string) $zone) {
			case 'meister': return 'M';
			case 'cl': return 'CL';
			case 'el': return 'EL';
			case 'ecl': return 'ECL';
			case 'up': return 'AUF';
			case 'down': return 'AB';
			default: return '';
		}
	}
}
