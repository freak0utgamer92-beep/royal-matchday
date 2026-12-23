<?php
/**
 * Transfermarkt-backed reputation enrichment (Phase 2).
 */
class TmReputationSyncService {

	const TM_HOST = 'https://www.transfermarkt.de';

	/**
	 * @return array{ok:bool,tm_player_id:string,signals:array<string,mixed>,error:string}
	 */
	public static function syncPlayer(DbConnection $db, $playerId, $tmPlayerId = null) {
		$playerId = (int) $playerId;
		if ($playerId < 1) {
			return array('ok' => false, 'tm_player_id' => '', 'signals' => array(), 'error' => 'invalid player');
		}
		if (!class_exists('TransfermarktImportService')) {
			return array('ok' => false, 'tm_player_id' => '', 'signals' => array(), 'error' => 'TM import missing');
		}

		$tmId = trim((string) $tmPlayerId);
		if ($tmId === '') {
			$tmId = self::resolveTmPlayerIdFromDb($db, $playerId);
		}
		$hints = self::_playerHintsFromDb($db, $playerId);
		if ($tmId === '' && strlen(trim((string) ($hints['kunstname'] ?? '')) . trim((string) ($hints['vorname'] ?? '')) . trim((string) ($hints['nachname'] ?? ''))) < 3) {
			return array('ok' => false, 'tm_player_id' => '', 'signals' => array(), 'error' => 'no tm id');
		}

		$fetch = TransfermarktImportService::fetchPlayerProfileHtml($tmId, array_merge($hints, array('timeout' => 16)));
		$html = (string) ($fetch['html'] ?? '');
		$resolvedTmId = preg_replace('/\D+/', '', (string) ($fetch['tm_player_id'] ?? $tmId));
		if ($resolvedTmId !== '') {
			$tmId = $resolvedTmId;
		}
		if ($html === '') {
			foreach (self::_alternativeTmIdsFromHints($hints, $tmId) as $altTmId) {
				if ($altTmId === '' || $altTmId === $tmId) {
					continue;
				}
				$fetchAlt = TransfermarktImportService::fetchPlayerProfileHtml($altTmId, array_merge($hints, array(
					'timeout' => 14,
					'no_search' => true,
				)));
				$htmlAlt = (string) ($fetchAlt['html'] ?? '');
				if ($htmlAlt !== '') {
					$fetch = $fetchAlt;
					$html = $htmlAlt;
					$tmId = preg_replace('/\D+/', '', (string) ($fetchAlt['tm_player_id'] ?? $altTmId));
					break;
				}
			}
		}
		if ($html === '') {
			$err = (string) ($fetch['error'] ?? 'empty profile');
			return array('ok' => false, 'tm_player_id' => $tmId, 'signals' => array(), 'error' => $err);
		}
		$profileUrl = strlen((string) ($fetch['effective_url'] ?? ''))
			? (string) $fetch['effective_url']
			: (self::TM_HOST . '/profil/spieler/' . rawurlencode($tmId));

		try {
			$bundle = TransfermarktImportService::parsePlayerProfileBundleFromHtml($html);
		} catch (Throwable $e) {
			return array('ok' => false, 'tm_player_id' => $tmId, 'signals' => array(), 'error' => 'parse: ' . $e->getMessage());
		}
		$clubsCount = self::_countClubsFromProfileHtml($html);
		if ($clubsCount < 2 && (int) getConfig('veteran_tm_fetch_transfer_page', 0) === 1) {
			$clubsCount = self::_countClubsFromTransferPage($tmId, $html);
		}
		$nationalCaps = self::_parseNationalCapsFromProfileHtml($html);
		$mv = max(0, (int) ($bundle['marktwert'] ?? 0));
		$age = 0;
		if (!empty($bundle['geburtstag'])) {
			$ts = strtotime((string) $bundle['geburtstag']);
			if ($ts) {
				$age = max(16, (int) date('Y') - (int) date('Y', $ts));
			}
		}

		$honours = self::parseHonoursFromProfileHtml($html);
		$signals = array(
			'tm_player_id' => $tmId,
			'tm_career_mv_eur' => $mv,
			'tm_clubs_count' => $clubsCount,
			'tm_national_caps' => $nationalCaps,
			'leadership_score' => self::computeLeadershipScore($age, $clubsCount, $nationalCaps, $mv, (int) ($honours['major'] ?? 0)),
			'tm_titles_major' => (int) ($honours['major'] ?? 0),
			'tm_titles_total' => (int) ($honours['total'] ?? 0),
			'tm_profile_url' => $profileUrl,
		);

		return array('ok' => true, 'tm_player_id' => $tmId, 'signals' => $signals, 'error' => '');
	}

	/**
	 * Merge TM signals with in-game computed reputation.
	 *
	 * @param array<string,mixed> $computed
	 * @param array<string,mixed> $signals
	 * @return array<string,mixed>
	 */
	public static function mergeWithComputed(array $computed, array $signals) {
		$career = (int) ($computed['career_reputation'] ?? 0);
		$mv = max(0, (int) ($signals['tm_career_mv_eur'] ?? 0));
		$tmMvScore = 0;
		if ($mv > 0) {
			$log = log10(max(1, $mv));
			$tmMvScore = max(0, min(100, (int) round(($log - 4) * 22)));
		}
		$clubs = max(0, min(20, (int) ($signals['tm_clubs_count'] ?? 0)));
		$caps = max(0, min(200, (int) ($signals['tm_national_caps'] ?? 0)));
		$clubScore = min(100, $clubs * 8);
		$capScore = min(100, (int) round(min(50, $caps * 2.5)));
		$leadership = max(0, min(100, (int) ($signals['leadership_score'] ?? 0)));

		$titlesMajor = max(0, min(20, (int) ($signals['tm_titles_major'] ?? 0)));
		$titlesTotal = max($titlesMajor, min(40, (int) ($signals['tm_titles_total'] ?? 0)));
		$titleScore = min(100, $titlesMajor * 6 + max(0, $titlesTotal - $titlesMajor) * 3);

		$tmBoost = (int) round(0.40 * $tmMvScore + 0.22 * $clubScore + 0.18 * $capScore + 0.10 * $leadership + 0.10 * $titleScore);
		$mergedCareer = (int) round(0.55 * $career + 0.45 * min(100, $tmBoost));
		$mergedCareer = max(0, min(100, $mergedCareer));

		$mentor = (int) ($computed['mentor_value'] ?? 0);
		$mentor = (int) round(0.7 * $mentor + 0.3 * $leadership);
		$mentor = max(0, min(100, $mentor));

		$fanPull = (int) round(0.6 * $mergedCareer + 0.4 * max($tmMvScore, (int) ($computed['fan_pull'] ?? 0)));
		$fanPull = max(0, min(100, $fanPull));
		$mediaPull = (int) round(0.5 * $fanPull + 0.5 * $mergedCareer);
		$mediaPull = max(0, min(100, $mediaPull));

		return array(
			'career_reputation' => $mergedCareer,
			'mentor_value' => $mentor,
			'fan_pull' => $fanPull,
			'media_pull' => $mediaPull,
			'reputation_tier' => PlayerReputationService::tierFromReputation($mergedCareer),
			'tm_national_caps' => $caps,
			'tm_clubs_count' => $clubs,
			'tm_career_mv_eur' => $mv,
			'leadership_score' => $leadership,
			'tm_titles_major' => $titlesMajor,
			'tm_titles_total' => $titlesTotal,
		);
	}

	/**
	 * @return array<string,string>
	 */
	/**
	 * Namensvarianten → alternative TM-IDs (wenn tm_p_* veraltet ist).
	 *
	 * @param array<string,string> $hints
	 * @return array<int,string>
	 */
	private static function _alternativeTmIdsFromHints(array $hints, $excludeTmId = '') {
		$excludeTmId = preg_replace('/\D+/', '', (string) $excludeTmId);
		$vorname = trim((string) ($hints['vorname'] ?? ''));
		$nachname = trim((string) ($hints['nachname'] ?? ''));
		$kunstname = trim((string) ($hints['kunstname'] ?? ''));
		$queries = array();
		if (strlen($kunstname) >= 3) {
			$queries[] = $kunstname;
		}
		if (strlen($vorname) >= 2 && strlen($nachname) >= 2) {
			$queries[] = trim($vorname . ' ' . $nachname);
			$queries[] = trim($nachname . ' ' . $vorname);
			$queries[] = $nachname;
		} elseif (strlen($nachname) >= 3) {
			$queries[] = $nachname;
		}
		$ids = array();
		foreach ($queries as $q) {
			$found = TransfermarktImportService::resolveTmPlayerIdByName($q, 14);
			$found = preg_replace('/\D+/', '', (string) $found);
			if ($found !== '' && $found !== $excludeTmId) {
				$ids[$found] = true;
			}
		}
		return array_keys($ids);
	}

	private static function _playerHintsFromDb(DbConnection $db, $playerId) {
		$r = $db->querySelect('vorname,nachname,kunstname', 'spieler', 'id = %d', (int) $playerId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		if (!$row) {
			return array();
		}
		return array(
			'vorname' => trim((string) ($row['vorname'] ?? '')),
			'nachname' => trim((string) ($row['nachname'] ?? '')),
			'kunstname' => trim((string) ($row['kunstname'] ?? '')),
		);
	}

	public static function resolveTmPlayerIdFromDb(DbConnection $db, $playerId) {
		$r = $db->querySelect('picture', 'spieler', 'id = %d', (int) $playerId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		$pic = $row ? trim((string) ($row['picture'] ?? '')) : '';
		if (preg_match('/^tm_p_(\d+)/', $pic, $m)) {
			return (string) $m[1];
		}
		$rep = PlayerReputationService::getByPlayerId($db, (int) $playerId);
		if ($rep && strlen(trim((string) ($rep['tm_player_id'] ?? '')))) {
			return trim((string) $rep['tm_player_id']);
		}
		return '';
	}

	private static function _countClubsFromProfileHtml($html) {
		$html = (string) $html;
		if ($html === '') {
			return 1;
		}
		$clubs = array();
		if (preg_match_all('#/verein/(\d+)#', $html, $m)) {
			foreach ($m[1] as $cid) {
				$clubs[(string) $cid] = true;
			}
		}
		return max(1, min(15, count($clubs)));
	}

	private static function _countClubsFromTransferPage($tmPlayerId, $profileHtml) {
		$tmPlayerId = trim((string) $tmPlayerId);
		if ($tmPlayerId === '') {
			return 0;
		}
		$url = self::TM_HOST . '/transfers/spieler/' . rawurlencode($tmPlayerId);
		try {
			$fetch = TransfermarktImportService::fetchUrl($url, 12);
			$html = (string) ($fetch['html'] ?? '');
		} catch (Throwable $e) {
			$html = '';
		}
		if ($html === '') {
			return 1;
		}
		$clubs = array();
		if (preg_match_all('#/verein/(\d+)#', $html, $m)) {
			foreach ($m[1] as $cid) {
				$clubs[(string) $cid] = true;
			}
		}
		return max(1, count($clubs));
	}

	private static function _parseNationalCapsFromProfileHtml($html) {
		$html = (string) $html;
		if (preg_match('/Länderspiele?\s*:\s*(\d+)/iu', $html, $m)) {
			return max(0, min(200, (int) $m[1]));
		}
		if (preg_match('/International\s+caps?\s*:\s*(\d+)/iu', $html, $m)) {
			return max(0, min(200, (int) $m[1]));
		}
		if (preg_match('/(\d+)\s+Länderspiel/iu', $html, $m)) {
			return max(0, min(200, (int) $m[1]));
		}
		return 0;
	}

	/**
	 * Führungsqualität aus TM-Signalen (Alter, Vereinswechsel, Länderspiele, Marktwert, Titel).
	 */
	public static function computeLeadershipScore($age, $clubsCount, $nationalCaps, $mvEur, $titlesMajor = 0) {
		$age = (int) $age;
		$clubsCount = (int) $clubsCount;
		$nationalCaps = (int) $nationalCaps;
		$mvEur = (int) $mvEur;
		$titlesMajor = (int) $titlesMajor;
		$agePart = ($age >= 32) ? 38 : (($age >= 28) ? 28 : (($age >= 24) ? 18 : 8));
		$clubPart = min(28, $clubsCount * 4);
		$capPart = min(28, (int) round($nationalCaps * 1.4));
		$mvPart = 0;
		if ($mvEur >= 25000000) {
			$mvPart = 22;
		} elseif ($mvEur >= 10000000) {
			$mvPart = 18;
		} elseif ($mvEur >= 1000000) {
			$mvPart = 12;
		} elseif ($mvEur >= 100000) {
			$mvPart = 6;
		}
		$titlePart = min(18, $titlesMajor * 4);
		return max(0, min(100, $agePart + $clubPart + $capPart + $mvPart + $titlePart));
	}

	/**
	 * @return array{major:int,total:int}
	 */
	public static function parseHonoursFromProfileHtml($html) {
		$html = (string) $html;
		$major = 0;
		$total = 0;
		if ($html === '' || strlen($html) > 2500000) {
			return array('major' => 0, 'total' => 0);
		}
		if (preg_match_all(
			'/(?:Deutsche\s+Meisterschaft|Champions\s*League|Europa\s*League|Conference\s*League|DFB-Pokal|DFB-Supercup|Copa\s+del\s+Rey|Coupe\s+de\s+France|Premier\s+League|Weltmeister)/iu',
			$html,
			$m
		)) {
			$major = min(20, count($m[0]));
		}
		$total = $major;
		if (preg_match('/erfolg|data-header__success|title-won/iu', $html)) {
			$total = max($total, min(30, $major + 3));
		}
		return array('major' => $major, 'total' => $total);
	}
}
