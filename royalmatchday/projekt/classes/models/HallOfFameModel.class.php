<?php
/**
 * Hall of Fame Frontend.
 */
require_once __DIR__.'/../services/RmdAwardPortal.class.php';
require_once __DIR__.'/../services/RmdAwardNominees.class.php';

class HallOfFameModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return TRUE;
	}

	public function getTemplateParameters() {
		if (!class_exists('HallOfFameService') || !HallOfFameService::isEnabled()) {
			return array(
				'featureDisabled' => TRUE,
				'seasons' => array(),
				'leagues' => array(),
			);
		}
		HallOfFameService::ensureSchema($this->_db);

		$seasonId = (int) $this->_websoccer->getRequestParameter('season_id');
		$leagueId = (int) $this->_websoccer->getRequestParameter('league_id');
		$competitionFilter = strtolower(trim((string) $this->_websoccer->getRequestParameter('competition')));
		$tab = $this->_websoccer->getRequestParameter('tab');
		if ($tab === null || $tab === '') {
			$tab = 'overview';
		}
		if ($tab === 'categories') {
			$tab = 'international';
		}
		$tab = in_array($tab, array('overview', 'league', 'global', 'international', 'legends', 'clubs', 'records', 'history'), TRUE) ? $tab : 'overview';

		$seasons = HallOfFameService::getSeasonOptions($this->_db, $tab !== 'league');
		if ($seasonId < 1 && count($seasons)) {
			$seasonId = (int) $seasons[0]['id'];
		}

		$leagues = LeagueDataService::getLeaguesSortedByCountry($this->_websoccer, $this->_db);
		$filteredLeagues = array();
		foreach ($leagues as $li) {
			$visibilityMode = strtolower(trim((string) ($li['league_visibility_mode'] ?? 'active')));
			if ($visibilityMode !== 'active' || (int) ($li['league_is_reserve'] ?? 0) === 1) {
				continue;
			}
			$n = strtolower(trim((string) ($li['league_name'] ?? '')));
			if (strpos($n, 'weltmeisterschaft') !== false || strpos($n, 'europameisterschaft') !== false) {
				continue;
			}
			$filteredLeagues[] = $li;
		}
		$validLeagueIds = array_map(function ($league) {
			return (int) ($league['league_id'] ?? 0);
		}, $filteredLeagues);
		if ($leagueId > 0 && !in_array($leagueId, $validLeagueIds, TRUE)) {
			$leagueId = 0;
		}
		if ($leagueId < 1 && count($filteredLeagues)) {
			$clubId = $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
			if ($clubId > 0) {
				$r = $this->_db->querySelect('liga_id', 'verein', 'id = %d', $clubId, 1);
				$rw = $r ? $r->fetch_array() : null;
				if ($r) {
					$r->free();
				}
				$clubLeagueId = $rw ? (int) $rw['liga_id'] : 0;
				if ($clubLeagueId > 0 && in_array($clubLeagueId, $validLeagueIds, TRUE)) {
					$leagueId = $clubLeagueId;
				}
			}
			if ($leagueId < 1) {
				$leagueId = (int) $filteredLeagues[0]['league_id'];
			}
		}

		$entriesLeagueRaw = ($seasonId > 0 && $leagueId > 0)
			? HallOfFameService::getEntriesForView($this->_db, $seasonId, $leagueId) : array();
		$globalSeasonId = $seasonId > 0
			? HallOfFameService::getCanonicalCycleSeasonId($this->_db, $seasonId) : 0;
		$entriesGlobalRaw = ($globalSeasonId > 0)
			? HallOfFameService::getEntriesForView($this->_db, $globalSeasonId, HallOfFameService::GLOBAL_LEAGUE_ID) : array();

		$codesLeague = HallOfFameService::getAwardCodesForScope('league_only');
		$codesGlobal = HallOfFameService::getAwardCodesForScope('global_only');
		$codesIntl = HallOfFameService::getAwardCodesForScope('international');

		$entriesLeague = self::_filterEntriesByCodes($entriesLeagueRaw, $codesLeague);
		$entriesGlobal = self::_filterEntriesByCodes($entriesGlobalRaw, $codesGlobal);
		$entriesInternational = self::_filterEntriesByCodes($entriesGlobalRaw, $codesIntl);
		$entriesLeague = self::_decorateAwardEntries($this->_db, $entriesLeague, 'league', (string) $leagueId);
		$entriesGlobal = self::_decorateAwardEntries($this->_db, $entriesGlobal, 'global', '');
		$entriesLeagueCards = array();
		$entryLeagueChampion = null;
		foreach ($entriesLeague as $leagueEntry) {
			if ((string) ($leagueEntry['award_code'] ?? '') === 'liga_meister') {
				$entryLeagueChampion = $leagueEntry;
			} else {
				$entriesLeagueCards[] = $leagueEntry;
			}
		}
		$entriesGlobalCards = array();
		$entryGlobalClub = null;
		foreach ($entriesGlobal as $globalEntry) {
			if ((string) ($globalEntry['award_code'] ?? '') === 'klub_des_jahres') {
				$entryGlobalClub = $globalEntry;
			} else {
				$entriesGlobalCards[] = $globalEntry;
			}
		}

		$defs = HallOfFameService::getAwardDefinitions();
		$allInternationalGroups = self::_buildInternationalGroups($defs, $entriesInternational);
		$internationalCompetitions = array();
		foreach ($allInternationalGroups as $group) {
			$internationalCompetitions[] = array('id'=>(string)$group['id'],'label'=>(string)$group['label']);
		}
		$validCompetitionIds = array_map(function($row){ return (string)$row['id']; }, $internationalCompetitions);
		if (!in_array($competitionFilter, $validCompetitionIds, true)) {
			$competitionFilter = count($validCompetitionIds) ? $validCompetitionIds[0] : '';
		}
		$internationalGroups = array_values(array_filter($allInternationalGroups, function($group) use ($competitionFilter) {
			return $competitionFilter === '' || (string)$group['id'] === $competitionFilter;
		}));
		$internationalAwardCards = array();
		$entryInternationalWinner = null;
		$selectedCompetitionLabel = '';
		if (count($internationalGroups)) {
			$selectedCompetitionLabel = (string) $internationalGroups[0]['label'];
			foreach ($internationalGroups[0]['awards'] as $internationalItem) {
				if (empty($internationalItem['entry'])) continue;
				$entry = self::_decorateAwardEntry(
					$this->_db,
					$internationalItem['entry'],
					'intl',
					(string) $internationalGroups[0]['id'],
					$internationalItem['def']
				);
				if ((string) ($internationalItem['def']['intl_kind'] ?? '') === 'sieger') {
					$entryInternationalWinner = $entry;
				} else {
					$internationalAwardCards[] = $entry;
				}
			}
		}

		$selectedLeagueName = '';
		foreach ($filteredLeagues as $leagueOption) {
			if ((int) ($leagueOption['league_id'] ?? 0) === $leagueId) {
				$selectedLeagueName = (string) ($leagueOption['league_name'] ?? '');
				break;
			}
		}

		$categories = array();
		$categoryWinners = array();
		foreach ($defs as $code => $d) {
			if ((isset($d['scope']) ? $d['scope'] : '') === 'international') {
				continue;
			}
			$categories[] = array_merge($d, array('code' => $code));
			$categoryWinners[$code] = null;
			$scope = isset($d['scope']) ? $d['scope'] : 'global_only';
			if ($scope === 'global_only') {
				$sources = array($entriesGlobal);
			} elseif ($scope === 'league_only') {
				$sources = array($entriesLeague);
			} else {
				$sources = array($entriesLeague, $entriesGlobal);
			}
			foreach ($sources as $entriesSource) {
				foreach ($entriesSource as $ex) {
					if (isset($ex['award_code']) && (string) $ex['award_code'] === (string) $code) {
						$categoryWinners[$code] = $ex;
						break 2;
					}
				}
			}
		}
		usort($categories, function ($a, $b) {
			return (int) $a['sort'] - (int) $b['sort'];
		});

		$recordCategories = array();
		foreach ($defs as $code => $d) {
			if ((isset($d['mode']) ? $d['mode'] : '') === 'manual') {
				continue;
			}
			$recordCategories[] = array_merge($d, array('code' => $code));
		}
		usort($recordCategories, function ($a, $b) {
			return (int) $a['sort'] - (int) $b['sort'];
		});

		$historySeasons = self::_distinctSeasonsFromEntries($this->_db);
		$recordMap = HallOfFameService::getRecordCounts($this->_db);

		require_once __DIR__.'/../services/RmdAwardResults.class.php';
		require_once __DIR__.'/../services/RmdCeremonyViews.class.php';
		$ceremonyCode = is_string($_GET['award'] ?? null) ? $_GET['award'] : '';
		$ceremonyId=(int)($_GET['ceremony']??0);
        $context=[];
        if (in_array($_GET['scope']??null,['global','league','ucl','uel','ecl'],true)) $context['scope']=$_GET['scope'];
        $section=RmdAwardPortal::section($_GET);
        if (!empty($_GET['league_id']) && (in_array($section,['results','jury','detail'],true) || isset($context['scope']) || $ceremonyId)) $context['league_id']=(int)$_GET['league_id'];
        if (!empty($_GET['cycle'])) $context['season_id']=(int)$_GET['cycle'];
        elseif (!empty($_GET['season_id']) && in_array($section,['results','jury','detail'],true)) $context['season_id']=(int)$_GET['season_id'];
        if (!$ceremonyId && is_string($_GET['category']??null) && in_array($section,['results','jury'],true) && $ceremonyCode==='') $ceremonyCode=$_GET['category'];
        if (!$ceremonyId && is_string($_GET['category']??null) && !in_array($section,['results','jury'],true) && RmdAwardCeremony::ready($this->_db)) {
            $ceremonyCode=$_GET['category'];
            $conditions=[];
            $args=[$ceremonyCode,time()];
            foreach (['scope'=>'C.scope','league_id'=>'C.league_id','season_id'=>'C.cycle_id'] as $key=>$column) {
                if (!isset($context[$key])) continue;
                $conditions[]=$column.'=?';
                $args[]=$context[$key];
            }
            $ceremonyId=(int)(RmdCommunityAwards::query($this->_db,
                'SELECT A.ceremony_id FROM rmd_ceremony_award A JOIN rmd_ceremony C ON C.id=A.ceremony_id
                WHERE A.code=? AND A.released_at BETWEEN 1 AND ?'.
                ($conditions ? ' AND '.implode(' AND ',$conditions) : '').
                ' ORDER BY A.released_at DESC,A.ceremony_id DESC LIMIT 1',$args)[0]['ceremony_id']?? -PHP_INT_MAX);
        }
        $ceremony = RmdCeremonyViews::payload($this->_db,$ceremonyId,$ceremonyCode,$context,$section);
        $global=null;
        $globalAwards=[];
        $nominationData=[];
        if ($section==='nominees') {
            $nominationData=RmdAwardNominees::selection(RmdAwardNominees::editions($this->_db,time()),$_GET);
            $nominationData['candidates']=$nominationData['selected']
                ? RmdAwardNominees::candidates($this->_db,$nominationData['selected'],time()) : [];
        }
        $lineupOptions=[];
        if ($section==='golden') {
            $globals=array_values(array_filter($ceremony['events']??[],static fn($event)=>$event['scope']==='global'));
            $nextGlobal=RmdAwardPortal::overview([],$globals,[],[])['next']['global']??null;
            $global=$ceremonyId ? (array_column($globals,null,'id')[$ceremonyId]??null) : ($nextGlobal??$globals[0]??null);
            $globalAwards=RmdAwardPortal::globalNominees($this->_db,(int)($global['id']??0));
        } elseif ($section==='lineups') {
            $lineupOptions=RmdAwardPortal::lineups($this->_db);
            if (!$ceremonyId && $lineupOptions) {
                $selected=$lineupOptions[0];
                $ceremony=RmdCeremonyViews::payload($this->_db,(int)$selected['ceremony'],$selected['code']);
            }
        }
        $links=RmdAwardPortal::historicalCards($this->_db,$seasonId,$leagueId);
        $decorate=static function(?array $entry)use($links): ?array {
            if (!$entry) return null;
            $match=$links[(int)$entry['league_id']][$entry['award_code']]??null;
            return $match ? RmdAwardPortal::historicalCard($entry,$match) : $entry;
        };
        $entriesLeague=array_map($decorate,$entriesLeague);
        $entriesLeagueCards=array_map($decorate,$entriesLeagueCards);
        $entriesGlobal=array_map($decorate,$entriesGlobal);
        $internationalAwardCards=array_map($decorate,$internationalAwardCards);
        $entryLeagueChampion=$decorate($entryLeagueChampion);
        $entryInternationalWinner=$decorate($entryInternationalWinner);
        $leagueAwards=$tab==='league' ? RmdAwardPortal::leagueAwards($this->_db,$leagueId,$seasonId) : [];
        $leagueProgramme=$tab==='league' ? RmdAwardPortal::eventMatches($this->_db,$seasonId,$leagueId) : [];
        $leagueArt=$tab==='league' ? FmtvAwardArtwork::forScope($this->_db,'league',$leagueId,true) : [];
        foreach ($leagueAwards as &$item) {
            $item['can_vote']=time()>=(int)$item['starts_at'] && time()<(int)$item['ends_at']
                && RmdCommunityAwards::eligible($this->_db,$item,(int)$this->_websoccer->getUser()->id);
            if ($item['can_vote'] && ($snapshot=RmdHybridAwards::snapshot($this->_db,(int)$item['id']))) {
                $item['can_vote']=$snapshot['manager_weight']>0 && RmdHybridAwards::listsUser($this->_db,$snapshot,(int)$this->_websoccer->getUser()->id);
            }
            if (time()<(int)$item['starts_at']) $item['nominee_count']=null;
        }
        unset($item);
        foreach ($leagueProgramme as &$item) {
            $item['winner']=empty($item['winner']) ? null : RmdAwardPortal::person(RmdAwardCeremony::decode($item['winner']));
        }
        unset($item);
        if ($leagueProgramme && $leagueAwards) {
            $releasedLeague=RmdCeremonyViews::payload($this->_db,(int)$leagueProgramme[0]['ceremony'],'',[],'results');
            $published=array_column(array_filter($releasedLeague['awards']??[],static fn($item)=>!empty($item['ballot_id'])),null,'code');
            foreach ($leagueAwards as &$item) $item['published']=$published[$item['category']]??null;
            unset($item);
        }
        $leagueLineup=null;
        foreach ($leagueProgramme as $award) {
            if ($award['lineup']) $leagueLineup=RmdAwardPortal::lineupPeople(RmdAwardCeremony::decode($award['lineup']),$this->_db);
        }
		return array(
			 'awardCeremony' => $ceremony,
            'portalSection'=>$section ?: ($ceremonyCode!==''?'detail':($ceremonyId>0?'results':(in_array($tab,['league','records'],true)?$tab:'hall'))),
            'goldenEvent'=>$global,'goldenAwards'=>$globalAwards,
            'goldenPodium'=>$global && !empty($global['revealed_count'])
                ? (RmdCeremonyViews::payload($this->_db,(int)$global['id'],'ballon_dor')['details']['summary']['ranking']??[]) : [],
            'goldenCatalogue'=>$section==='golden' && !$globalAwards ? RmdAwardPortal::categories($this->_db,'global') : [],
            'leagueCatalogue'=>$tab==='league' ? RmdAwardPortal::categories($this->_db,'league',$leagueId) : [],
            'goldenForecast'=>$section==='golden' ? RmdCeremonyViews::forecast($this->_db,true) : null,'lineupOptions'=>$lineupOptions,
            'nominationData'=>$nominationData,
            'seasonArchive'=>!$section && $tab==='history' ? RmdAwardPortal::seasonArchive($this->_db,$seasonId) : [],
            'portalCatalogue'=>!$section && in_array($tab,['overview','records'],true) ? RmdAwardPortal::catalogue($this->_db,$defs,$leagueId) : [],
            'recordTab'=>in_array($_GET['records']??null,['overview','players','managers','clubs','countries','awards'],true)?$_GET['records']:'overview',
            'portalRecords'=>$tab==='records' ? RmdAwardPortal::records($this->_db) : [],
            'portalSections'=>RmdAwardPortal::sections(),
            'portalArchive'=>!$section && in_array($tab,['overview','legends','clubs','records','history'],true) ? RmdAwardPortal::archive($this->_db) : [],
            'leagueHistory'=>$tab==='league' ? RmdAwardPortal::leagueHistory($this->_db,$leagueId) : [],
            'leagueProgramme'=>$leagueProgramme,'leagueArt'=>$leagueArt,'leagueVoting'=>$leagueAwards,'leagueLineup'=>$leagueLineup,
            'leagueBrand'=>$tab==='league' ? FmtvAwardArtwork::leagueBrand($this->_db,$leagueId) : [],
			'communityWinners' => RmdAwardResults::winners($this->_db,time()),
			'featureDisabled' => FALSE,
			'tab' => $tab,
			'season_id' => $seasonId,
			'global_season_id' => $globalSeasonId,
			'league_id' => $leagueId,
			'seasons' => $seasons,
			'leagues' => $filteredLeagues,
			'entriesLeague' => $entriesLeague,
			'entriesLeagueCards' => $entriesLeagueCards,
			'entryLeagueChampion' => $entryLeagueChampion,
			'leagueAwardCount' => count($entriesLeague),
			'selectedLeagueName' => $selectedLeagueName,
			'entriesGlobal' => $entriesGlobal,
			'entriesGlobalCards' => $entriesGlobalCards,
			'entryGlobalClub' => $entryGlobalClub,
			'globalAwardCount' => count($entriesGlobal),
			'entriesInternational' => $entriesInternational,
			'internationalGroups' => $internationalGroups,
			'internationalCompetitions' => $internationalCompetitions,
			'competition' => $competitionFilter,
			'internationalAwardCards' => $internationalAwardCards,
			'entryInternationalWinner' => $entryInternationalWinner,
			'internationalAwardCount' => count($internationalAwardCards) + ($entryInternationalWinner ? 1 : 0),
			'selectedCompetitionLabel' => $selectedCompetitionLabel,
			'categories' => $categories,
			'categoryWinners' => $categoryWinners,
			'historySeasons' => $historySeasons,
			'recordMap' => $recordMap,
			'recordCategories' => $recordCategories,
		);
	}

	private static function _decorateAwardEntries(DbConnection $db, array $entries, $contextType, $contextRef) {
		foreach ($entries as $index => $entry) {
			$entries[$index] = self::_decorateAwardEntry($db, $entry, $contextType, $contextRef);
		}
		return $entries;
	}

	private static function _decorateAwardEntry(DbConnection $db, array $entry, $contextType, $contextRef, array $definition = array()) {
		$descriptions = array(
			'liga_meister' => 'Meister dieser Liga nach allen gewerteten Saisonspielen.',
			'liga_spieler_der_saison' => 'Bester Spieler dieser Liga nach Saisonleistung.',
			'liga_beste_offensive' => 'Mannschaft mit den meisten Ligatoren der Saison.',
			'liga_beste_defensive' => 'Mannschaft mit den wenigsten Gegentoren der Saison.',
			'liga_torschuetzenkoenig' => 'Die meisten Tore in dieser Liga.',
			'liga_bester_vorlagengeber' => 'Die meisten Vorlagen in dieser Liga.',
			'liga_bester_torwart' => 'Bester Torwart dieser Liga nach Saisonleistung.',
			'liga_bester_vertreidiger' => 'Bester Verteidiger dieser Liga nach Saisonleistung.',
			'liga_bester_mittelfeldspieler' => 'Bester Mittelfeldspieler dieser Liga nach Saisonleistung.',
			'liga_fairplay' => 'Auszeichnung für besonders faires Auftreten.',
			'liga_neuzugang' => 'Herausragender Neuzugang dieser Liga.',
			'ballon_dor' => 'Bester Spieler der Saison nach Durchschnittsnote.',
			'the_best' => 'Bester Spieler nach PPI aus Note, Toren, Vorlagen und Einsatzzeit.',
			'goldener_schuh' => 'Die meisten Tore in allen gewerteten Pflichtspielen.',
			'puskas' => 'Die meisten Tore von außerhalb des Strafraums.',
			'kopa' => 'Bester U21-Spieler nach Note und Mindesteinsatzzeit.',
			'yashin' => 'Bester Torwart nach Durchschnittsnote in Pflichtspielen.',
			'globe_soccer' => 'Mix aus Toren, Vorlagen und Mannschaftserfolg.',
			'europa_spieler' => 'Bester Spieler mit europäischer Staatsangehörigkeit.',
			'gerd_mueller' => 'Bester Torschütze auf offensiven Positionen.',
			'cruyff' => 'Bester offensiver Mittelfeldspieler der Saison.',
			'manager_des_jahres' => 'Erfolgreichster Manager der Saison.',
			'klub_des_jahres' => 'Stärkster Verein aus allen gewerteten Pflichtspielen.',
		);
		$types = array(
			'kopa'=>'u21', 'yashin'=>'goalkeeper', 'goldener_schuh'=>'scorer', 'puskas'=>'scorer',
			'gerd_mueller'=>'scorer', 'klub_des_jahres'=>'club', 'manager_des_jahres'=>'manager',
			'liga_bester_torwart'=>'goalkeeper', 'liga_torschuetzenkoenig'=>'scorer',
			'liga_meister'=>'club', 'liga_beste_offensive'=>'club', 'liga_beste_defensive'=>'club'
		);
		$code = (string) ($entry['award_code'] ?? '');
		$kind = (string) ($definition['intl_kind'] ?? '');
		if ($kind === 'torwart') $types[$code] = 'goalkeeper';
		if ($kind === 'torschuetze') $types[$code] = 'scorer';
		if (in_array($kind, array('sieger','offensive','defensive'), true)) $types[$code] = 'club';
		$description = (string) ($definition['description'] ?? ($entry['award_description'] ?? ''));
		$entry['award_short_description'] = isset($descriptions[$code]) ? $descriptions[$code] : $description;
		$entry['award_type'] = isset($types[$code]) ? $types[$code] : 'player';
		$entry['award_icon_url'] = HallOfFameService::resolveAwardIconWebPathWithContext($db, $code, $contextType, $contextRef);
		$displayName = (string) ($definition['name'] ?? ($entry['award_name'] ?? $code));
		if ($contextType === 'intl') {
			$displayName = preg_replace('/^.*?\s[–-]\s/u', '', $displayName);
		}
		$entry['award_display_name'] = $displayName;
		return $entry;
	}

	private static function _filterEntriesByCodes(array $entries, array $codes) {
		if (!count($codes)) {
			return array();
		}
		$set = array_flip($codes);
		$out = array();
		foreach ($entries as $e) {
			$c = isset($e['award_code']) ? (string) $e['award_code'] : '';
			if ($c !== '' && isset($set[$c])) {
				$out[] = $e;
			}
		}
		return $out;
	}

	/**
	 * @param array<string,array<string,mixed>> $defs
	 * @param array<int,array<string,mixed>> $entriesInternational
	 * @return array<int,array{label:string,sort:int,awards:array<int,array<string,mixed>>}>
	 */
	private static function _buildInternationalGroups(array $defs, array $entriesInternational) {
		$byCode = array();
		foreach ($entriesInternational as $ex) {
			$c = isset($ex['award_code']) ? (string) $ex['award_code'] : '';
			if ($c !== '') {
				$byCode[$c] = $ex;
			}
		}
		$groups = array();
		foreach ($defs as $code => $d) {
			if ((isset($d['scope']) ? $d['scope'] : '') !== 'international') {
				continue;
			}
			$comp = isset($d['intl_comp']) ? (string) $d['intl_comp'] : '';
			if ($comp === '') {
				continue;
			}
			if (!isset($groups[$comp])) {
				$title = isset($d['name']) ? (string) $d['name'] : $comp;
				$label = preg_replace('/\s[–-]\s.*$/u', '', $title);
				$groups[$comp] = array(
					'id' => $comp,
					'label' => $label,
					'sort' => (int) (isset($d['sort']) ? $d['sort'] : 0),
					'awards' => array(),
				);
			}
			$groups[$comp]['awards'][] = array(
				'def' => array_merge($d, array('code' => $code)),
				'entry' => isset($byCode[$code]) ? $byCode[$code] : null,
			);
		}
		foreach ($groups as $cid => $g) {
			usort($groups[$cid]['awards'], function ($a, $b) {
				$sa = isset($a['def']['sort']) ? (int) $a['def']['sort'] : 0;
				$sb = isset($b['def']['sort']) ? (int) $b['def']['sort'] : 0;
				return $sa - $sb;
			});
		}
		uasort($groups, function ($a, $b) {
			return (int) $a['sort'] - (int) $b['sort'];
		});
		return array_values($groups);
	}

	private static function _distinctSeasonsFromEntries(DbConnection $db) {
		if (class_exists('SeasonCycleService') && SeasonCycleService::tableAvailable($db)) {
			$sql = 'SELECT MIN(E.season_id) AS season_id, C.name FROM hall_of_fame_award_entry E '
				. 'INNER JOIN season_cycle C ON C.id=E.season_cycle_id WHERE E.season_cycle_id>0 GROUP BY C.id,C.name ORDER BY C.id DESC';
		} else {
			$sql = 'SELECT MIN(E.season_id) AS season_id, S.name FROM hall_of_fame_award_entry E '
				. 'INNER JOIN saison S ON S.id = E.season_id GROUP BY S.name ORDER BY MAX(E.season_id) DESC';
		}
		$r = @$db->connection->query($sql);
		$out = array();
		if ($r) {
			while ($row = $r->fetch_assoc()) {
				$out[] = $row;
			}
			$r->free();
		}
		return $out;
	}
}
