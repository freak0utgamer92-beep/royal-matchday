<?php
$mainTitle = getMessage('season_scheduler_title');
echo '<h1>' . $mainTitle . '</h1>';

if (!$admin['r_admin'] && !$admin['r_demo'] && !$admin['r_spiele']) {
	throw new Exception(getMessage('error_access_denied'));
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    require_once BASE_FOLDER.'/classes/services/RmdCommunityAwards.class.php';
    require_once BASE_FOLDER.'/classes/services/SeasonCycleService.class.php';
    require_once BASE_FOLDER.'/classes/services/RmdSeasonCloseChecks.class.php';
    $hasCycles = SeasonCycleService::tableAvailable($db);
    if ($hasCycles) {
        $cycles = AdminCenterWorkspace::query($db, "SELECT C.id,C.name,C.start_date,C.planned_end_date,C.status,
            COUNT(S.id) AS leagues, SUM(CASE WHEN S.beendet='1' THEN 1 ELSE 0 END) AS closed_leagues
            FROM season_cycle C LEFT JOIN saison S ON S.season_cycle_id=C.id
            GROUP BY C.id,C.name,C.start_date,C.planned_end_date,C.status
            ORDER BY FIELD(C.status,'active','setup','completed')=0, FIELD(C.status,'active','setup','completed'), C.id DESC LIMIT 10");
        $cycleStates = ['active'=>'Aktiv','setup'=>'In Planung','completed'=>'Abgeschlossen'];
        ?>
        <section class="ac-settings-card">
            <h2>Saisonübersicht</h2>
            <div class="ac-module-grid">
                <?php foreach ($cycles as $cycle): ?>
                    <article class="ac-module-card">
                        <h3><?=acEsc($cycle['name'])?></h3>
                        <p><?=acEsc($cycleStates[$cycle['status']] ?? $cycle['status'])?></p>
                        <p><?= (int)$cycle['closed_leagues']?> / <?= (int)$cycle['leagues']?> Liga-Saisons abgeschlossen</p>
                        <p>Start <?= $cycle['start_date'] ? date('d.m.Y',(int)$cycle['start_date']) : 'offen'?> · Ende geplant <?= $cycle['planned_end_date'] ? date('d.m.Y',(int)$cycle['planned_end_date']) : 'offen'?></p>
                        <?php if (!empty($admin['r_admin']) && $cycle['status']==='active'): ?>
                            <a href="?site=season-scheduler&amp;check_cycle=<?=(int)$cycle['id']?>#season-close-check">Saisonabschluss prüfen</a>
                            · <a href="?site=rmd-season-execution&amp;cycle=<?=(int)$cycle['id']?>">Saisonwechsel konfigurieren</a>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
                <?php if (!$cycles): ?><p>Es sind noch keine Spielwelt-Saisons eingerichtet.</p><?php endif; ?>
            </div>
        </section>
        <?php
    }
    $checkCycle = !empty($admin['r_admin']) && $hasCycles ? (int)($_GET['check_cycle'] ?? 0) : 0;
    if ($checkCycle && in_array($checkCycle,array_map('intval',array_column($cycles,'id')),true)):
        $checks = RmdSeasonCloseChecks::forCycle($db,$checkCycle);
        ?>
        <section class="ac-settings-card" id="season-close-check">
            <h2>Vorprüfung für den Saisonabschluss</h2>
            <?php
            $lastCheck = RmdSpotlightService::query($db,"SHOW TABLES LIKE 'rmd_season_preparation'") ?
                (RmdSpotlightService::query($db,'SELECT checked_at FROM rmd_season_preparation WHERE cycle_id=?',[$checkCycle])[0]['checked_at']??0) : 0;
            ?>
            <?php if ($lastCheck): ?><p>Letzter automatischer Prüflauf <?=date('d.m.Y H:i',$lastCheck)?></p><?php endif; ?>
            <p>Stand der Pflichtspiele, veröffentlichungsreifen Saison-Awards und offenen Sportgerichtsverfahren mit Ligabezug.</p>
            <?php if (!$checks['leagues']): ?><p>Für diese Saison sind keine Liga-Saisons zugeordnet.</p><?php endif; ?>
            <?php if ($checks['leagues']): ?><ul><?php foreach ($checks['leagues'] as $row): ?>
                <li><?=acEsc($row['name'])?> · <?= (int)$row['pending']?> offene Pflichtspiele · <?= (int)$row['fixtures']?> geplante Ligaspiele
                    <?= $row['beendet']==='1' ? ' · Abgeschlossen' : '' ?></li>
            <?php endforeach; ?></ul><?php endif; ?>
            <?php if ($checks['cases']): ?><h3>Verfahren prüfen</h3><ul><?php foreach ($checks['cases'] as $row): ?>
                <li>#<?=(int)$row['id']?> · <?=acEsc($row['name'].' · '.$row['subject'])?></li>
            <?php endforeach; ?></ul><?php endif; ?>
            <?php if ($checks['awards']): ?><h3>Ausstehende Award-Ergebnisse</h3><ul><?php foreach ($checks['awards'] as $row): ?>
                <li><a href="?site=rmd-community-awards&amp;id=<?=(int)$row['id']?>"><?=acEsc($row['title'])?></a> · <?=$row['released'] ? date('d.m.Y H:i',$row['publish_at']) : 'In organisatorischer Prüfung'?></li>
            <?php endforeach; ?></ul><?php endif; ?>
            <p><a href="?site=season-game-diagnostics">Weitere Spieldaten prüfen</a> · <a href="?site=complete-season">Zum manuellen Saisonabschluss</a></p>
        </section>
        <?php
    endif;
    if (!empty($admin['r_admin']) && $hasCycles && RmdCommunityAwards::ready($db)) {
        $awardSchedule = RmdCommunityAwards::query($db, 'SELECT A.id,A.title,A.starts_at,A.ends_at,A.publish_at,A.released,S.name AS season
            FROM rmd_award_ballot A JOIN season_cycle S ON S.id=A.season_id
            WHERE A.publish_at >= ? ORDER BY A.starts_at,A.id LIMIT 30', [time()]);
        ?>
        <details class="ac-settings-card">
            <summary><strong>Award-Termine in der Saisonplanung</strong></summary>
            <p><a href="index.php?site=rmd-community-awards">Award Center öffnen</a> · Conference League <?= SeasonSchedulerService::conferenceLeagueEnabled($db) ? 'aktiv' : 'deaktiviert' ?></p>
            <?php
            require_once BASE_FOLDER.'/classes/services/RmdAwardCeremony.class.php';
            if (RmdAwardCeremony::ready($db)):
                $galas = RmdCommunityAwards::query($db,"SELECT C.title,C.scheduled_at,S.name AS season FROM rmd_ceremony C
                    JOIN season_cycle S ON S.id=C.cycle_id WHERE (C.scheduled_at=0 OR C.scheduled_at>=?) AND (?=1 OR C.scope<>'ecl')
                    ORDER BY C.cycle_id,C.scheduled_at,C.id LIMIT 40",[time(),(int)SeasonSchedulerService::conferenceLeagueEnabled($db)]);
                foreach ($galas as $gala): ?>
                    <p><?=acEsc($gala['title'].' · '.$gala['season'])?> · <?= $gala['scheduled_at']
                        ? date('d.m.Y H:i',(int)$gala['scheduled_at']) : 'Wartet auf vorherige Veranstaltungen' ?></p>
                <?php endforeach;
            endif;
            ?>
            <?php if (!$awardSchedule): ?><p>Keine anstehenden Community-Abstimmungen.</p><?php endif; ?>
            <?php foreach ($awardSchedule as $awardEvent): ?>
                <p><a href="index.php?site=rmd-community-awards&amp;id=<?=(int)$awardEvent['id']?>"><?=acEsc($awardEvent['title'])?></a>
                    · <?=acEsc($awardEvent['season'])?> · <?=$awardEvent['released']?'Freigegeben':'Entwurf'?><br>
                    Abstimmung <?=date('d.m.Y H:i',(int)$awardEvent['starts_at'])?> bis <?=date('d.m.Y H:i',(int)$awardEvent['ends_at'])?>,
                    Ergebnis <?=date('d.m.Y H:i',(int)$awardEvent['publish_at'])?>
                </p>
            <?php endforeach; ?>
        </details>
        <?php
    }
}

if (!isset($show)) $show = '';
$cfgKeyCountryTemplates = 'season_scheduler_country_kickoff_templates';

if (!function_exists('seasonSchedulerLimitSeasonName')) {
	function seasonSchedulerLimitSeasonName($name, $suffix = '') {
		$maxLen = 20;
		$base = trim((string) $name);
		$suffix = trim((string) $suffix);
		$combined = $base . ($suffix !== '' ? ' ' . $suffix : '');
		if (function_exists('mb_strlen') && function_exists('mb_substr')) {
			if (mb_strlen($combined, 'UTF-8') > $maxLen) {
				$combined = mb_substr($combined, 0, $maxLen, 'UTF-8');
			}
		} else {
			if (strlen($combined) > $maxLen) {
				$combined = substr($combined, 0, $maxLen);
			}
		}
		return trim($combined);
	}
}

if (!function_exists('seasonSchedulerAutomaticSeasonName')) {
	/**
	 * Liefert den Namen des aktuell offenen bzw. des naechsten Welt-Saisonzyklus.
	 * Alte Installationen mit Jahresnamen werden dabei automatisch auf
	 * "Saison 1", "Saison 2" usw. weitergefuehrt.
	 */
	function seasonSchedulerAutomaticSeasonName(DbConnection $db) {
		$activeNumber = 0;
		$highestNumber = 0;
		$completedCycles = 0;
		$tableRes = @$db->connection->query("SHOW TABLES LIKE 'season_cycle'");
		$hasCycleTable = $tableRes && (int) $tableRes->num_rows > 0;
		if ($tableRes) $tableRes->free();
		if ($hasCycleTable) {
			$res = @$db->connection->query("SELECT name,status FROM season_cycle ORDER BY id ASC");
			if ($res) {
				while ($row = $res->fetch_assoc()) {
					$name = trim((string) ($row['name'] ?? ''));
					$status = trim((string) ($row['status'] ?? ''));
					if ($status === 'completed') $completedCycles++;
					if (preg_match('/^Saison\s+(\d+)$/iu', $name, $m)) {
						$n = max(1, (int) $m[1]);
						$highestNumber = max($highestNumber, $n);
						if ($status !== 'completed') $activeNumber = max($activeNumber, $n);
					}
				}
				$res->free();
			}
		}
		if ($activeNumber > 0) return 'Saison ' . $activeNumber;
		$next = max(1, $highestNumber + 1, $completedCycles + 1);
		return 'Saison ' . $next;
	}
}

if (!function_exists('seasonSchedulerReserveTeamCountry')) {
	function seasonSchedulerReserveTeamCountry(DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		$res = $db->querySelect('COALESCE(PL.land, L.land) AS land', 'verein V LEFT JOIN verein P ON P.id = V.parent_club_id LEFT JOIN liga L ON L.id = V.liga_id LEFT JOIN liga PL ON PL.id = P.liga_id', 'V.id = %d', $teamId, 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) $res->free();
		return trim((string) ($row['land'] ?? ''));
	}
}

if (!function_exists('seasonSchedulerGenerateReserveLeague')) {
	function seasonSchedulerGenerateReserveLeague(DbConnection $db, $reserveLeagueId, $seasonName, $reserveStartTs, $rounds, $timeBreak, $timeBreakRounds, int $cycleId=0,?string $kickoffTime=null) {
		$out = array('created_seasons' => 0, 'created_matches' => 0, 'skipped' => 0);
		$reserveLeagueId = (int) $reserveLeagueId;
		$leagueRes = $db->querySelect('id,name,is_reserve', 'liga', 'id = %d', $reserveLeagueId, 1);
		$league = $leagueRes ? $leagueRes->fetch_array() : null;
		if ($leagueRes) $leagueRes->free();
		if (!$league || (int) ($league['is_reserve'] ?? 0) !== 1) return $out;
		$resLeagueId = (int) $league['id'];

			$resSeasonId = 0;
            $cycleColumn=$cycleId?'id,name,season_cycle_id':'id,name';
			$openRes = $db->querySelect($cycleColumn, 'saison', "liga_id = %d AND beendet = '0'", $resLeagueId, 1);
			$open = $openRes ? $openRes->fetch_array() : null;
			if ($openRes) { $openRes->free(); }
			if ($open) {
				$resSeasonId = (int) ($open['id'] ?? 0);
                if ($cycleId && (int)($open['season_cycle_id']??0)!==$cycleId) {
                    if (!empty($open['season_cycle_id']) || $open['name']!==seasonSchedulerLimitSeasonName($seasonName,'Reserve')) {
                        $out['skipped']++;
                        return $out;
                    }
                    SeasonCycleService::assignSeason($db,$resSeasonId,$cycleId);
                }
				$cntRes = $db->querySelect(
					'COUNT(*) AS hits',
					'spiel',
					"saison_id = %d AND liga_id = %d AND spieltyp = 'Ligaspiel'",
					array($resSeasonId, $resLeagueId),
					1
				);
				$cntRow = $cntRes ? $cntRes->fetch_array() : null;
				if ($cntRes) { $cntRes->free(); }
				$existingMatches = (int) ($cntRow['hits'] ?? 0);
				if ($existingMatches > 0) {
					$out['skipped']++;
					return $out;
				}
			}

			$teamsRes = $db->querySelect('id', 'verein', 'liga_id = %d AND (status = 1 OR status IS NULL)', $resLeagueId);
			$teams = array();
			while ($t = $teamsRes->fetch_array()) $teams[] = (int) $t['id'];
			$teamsRes->free();
			if (!count($teams)) { $out['skipped']++; return $out; }

			$schedule = ScheduleGenerator::createRoundRobinSchedule($teams);
			$matchdaysPerRound = count($schedule);
			for ($r = 2; $r <= $rounds; $r++) {
				$startMd = count($schedule) + 1;
				$endMd = $startMd + $matchdaysPerRound - 1;
				for ($md = $startMd; $md <= $endMd; $md++) {
					$orig = $md - $matchdaysPerRound;
					foreach ($schedule[$orig] as $m) $schedule[$md][] = array($m[1], $m[0]);
				}
			}

			if ($resSeasonId < 1) {
				$db->queryInsert(array('name' => seasonSchedulerLimitSeasonName($seasonName, 'Reserve'), 'liga_id' => $resLeagueId), 'saison');
				$resSeasonId = (int) $db->getLastInsertedId();
                if ($cycleId) SeasonCycleService::assignSeason($db,$resSeasonId,$cycleId);
                else RmdCompetitionRewards::freezeLeague($db,$resSeasonId);
				$out['created_seasons']++;
			}

            $slots=RmdSeasonCalendar::forCycle($db,$cycleId)['leagues']['l'.$resLeagueId]??[];
            if ($slots && array_keys($slots)!==array_keys($schedule)) {
                throw new DomainException($league['name'].' · Die Teilnehmerzahl hat sich seit der Terminplanung geändert.');
            }
			foreach ($schedule as $md => $matches) {
                $days=($md-1)*(int)$timeBreak+intdiv($md-1,$matchdaysPerRound)*(int)$timeBreakRounds;
                $ts=$slots[$md]??RmdCompetitionTimes::shift((int)$reserveStartTs,$days,$kickoffTime);
				foreach ($matches as $m) {
					$db->queryInsert(array(
						'spieltyp' => 'Ligaspiel',
						'liga_id' => $resLeagueId,
						'saison_id' => $resSeasonId,
						'spieltag' => $md,
						'home_verein' => (int) $m[0],
						'gast_verein' => (int) $m[1],
						'datum' => $ts
					), 'spiel');
					$mid = (int) $db->getLastInsertedId();
					if ($mid > 0 && class_exists('RefereeDataService')) {
						try {
							$mi = array(
								'match_id' => $mid,
								'referee_id' => 0,
								'minutes' => 0,
								'type' => 'Ligaspiel',
								'home_id' => (int) $m[0],
								'guest_id' => (int) $m[1],
								'home_match_country' => seasonSchedulerReserveTeamCountry($db, (int) $m[0]),
								'match_league_id' => (int) $resLeagueId,
								'cup_name' => '',
								'cup_roundname' => '',
							);
							$rid = RefereeDataService::pickRefereeForMatch($db, $mi);
							if ($rid > 0) {
								$db->queryUpdate(array('referee_id' => (int) $rid), 'spiel', 'id = %d', $mid);
							}
						} catch (Exception $e) {
						}
					}
					$out['created_matches']++;
				}

			}
		return $out;
	}
}

if (!function_exists('seasonSchedulerGenerateYouthForLeague')) {
	function seasonSchedulerGenerateYouthForLeague($website, DbConnection $db, $proLeagueId, $seasonId, $youthStartTs, $rounds, $timeBreak, $timeBreakRounds, $overwrite, ?string $kickoffTime=null,array $seniorLeagues=[],bool $allowPartial=false) {
		$out = array('created_leagues' => 0, 'created_matches' => 0, 'skipped' => 0);
		if (!class_exists('YouthLeagueDataService')) return $out;
		YouthLeagueDataService::ensureSchema($db);
		$proLeagueId = (int) $proLeagueId;
		$seasonId = (int) $seasonId;
		if ($seasonId < 1) return $out;

		$proRes = $db->querySelect('land', 'liga', 'id = %d', $proLeagueId, 1);
		$proRow = $proRes ? $proRes->fetch_array() : null;
		if ($proRes) { $proRes->free(); }
		$land = trim((string) ($proRow['land'] ?? ''));
		if ($land === '') return $out;

		$escapedLand = method_exists($db->connection, 'real_escape_string') ? $db->connection->real_escape_string($land) : addslashes($land);
		$sql = "SELECT id FROM `" . YouthLeagueDataService::T_LEAGUE . "` WHERE land = '" . $escapedLand . "' ORDER BY sort_order ASC, name ASC";
		$res = @$db->connection->query($sql);
		if (!$res) return $out;
		$leagueIds = array();
		while ($row = $res->fetch_assoc()) $leagueIds[] = (int) ($row['id'] ?? 0);
		$res->free();

        $managed=RmdYouthCompetitionPlan::leagues($db,$land);
        if ($managed) {
            $placement=RmdYouthCompetitionPlan::assign($db,$land,$seasonId,$youthStartTs,$seniorLeagues,$website,$allowPartial);
            $leagueIds=array_column($managed,'id');
            $overwrite=false;
        }
		$youthRounds=$managed?2:max(1,min(4,(int)$rounds));
		foreach ($leagueIds as $ylId) {
			if ($ylId < 1) continue;
			try {
				$r = YouthLeagueDataService::generateLeagueSchedule(
					$db, $ylId, (int)($placement['leagueSeasons'][$ylId]??$seasonId), (int) $youthStartTs, (int) $timeBreak, (int) $timeBreakRounds, $youthRounds, $overwrite ? true : false,$kickoffTime
				);
                $created=(int)($r['created_matches']??0);
                if ($created) $out['created_leagues']++;
                $out['created_matches']+=$created;
			} catch (Exception $e) {
				$out['skipped']++;
			}
		}
		return $out;
	}
}

function seasonSchedulerErrorHandler($errno, $errstr, $errfile, $errline) {
	if (!(error_reporting() & $errno)) {
		return false;
	}
	throw new ErrorException($errstr, 0, $errno, $errfile, $errline);
}

function seasonSchedulerProgress($msg) {
	echo '<p class="muted" style="margin-bottom:4px;">' . escapeOutput($msg) . '</p>';
	if (function_exists('ob_flush')) {
		@ob_flush();
	}
	if (function_exists('flush')) {
		@flush();
	}
}

if (!function_exists('seasonSchedulerScalarValue')) {
	function seasonSchedulerScalarValue($value, $default = '') {
		if (is_array($value)) {
			foreach ($value as $entry) {
				if (!is_array($entry)) {
					return $entry;
				}
			}
			return $default;
		}
		if ($value === null) {
			return $default;
		}
		return $value;
	}
}

if (!function_exists('seasonSchedulerScalarString')) {
	function seasonSchedulerScalarString($value, $default = '') {
		return trim((string) seasonSchedulerScalarValue($value, $default));
	}
}

function seasonSchedulerShutdownHandler() {
	$err = error_get_last();
	if ($err !== null && isset($err['type']) && ($err['type'] & (E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR))) {
		echo '<pre style="color:red;">Shutdown error: ' . escapeOutput($err['message']) . ' in ' . escapeOutput($err['file']) . ':' . (int) $err['line'] . '</pre>';
	}
}

if (isset($_POST['save_scheduler_templates']) && empty($admin['r_demo'])) {
	$new = array();
	$new[$cfgKeyCountryTemplates] = seasonSchedulerScalarString($_POST['country_kickoff_templates'] ?? '');
	try {
		global $conf;
		ConfigFileWriter::getInstance($conf)->saveSettings($new);
		foreach ($new as $k => $v) $conf[$k] = $v;
		echo '<p class="alert alert-success">Länder-Zeitvorlagen gespeichert.</p>';
	} catch (Exception $e) {
		echo '<p class="alert alert-danger">' . escapeOutput($e->getMessage()) . '</p>';
	}
}

$internationalQualificationProfile = array();
if (empty($admin['r_demo'])) {
	try {
		$internationalQualificationProfile = InternationalCompetitionService::getQualificationProfile($db);
	} catch (Exception $e) {
		$internationalQualificationProfile = array('sync_error' => $e->getMessage());
	}
}

$standardPlanning=RmdCompetitionTimes::ready($db);
$seasonSequence=RmdCompetitionTimes::sequence(seasonSchedulerAutomaticSeasonName($db));
$standardLeagues=$standardPlanning?array_column(RmdCompetitionTimes::leagues($db,$seasonSequence),null,'id'):[];
$competitionTimes=RmdCompetitionTimes::settings($db);
$standardReserve=$standardPlanning?array_column(RmdCompetitionTimes::reserveLeagues($db,$seasonSequence),null,'id'):[];
$commonPostedDate=seasonSchedulerScalarString($_POST['scheduler_common_date']??'');
$resolvePostedStart=static function(string $key,?string $time,string $label,string $defaultDate='') use ($commonPostedDate):array {
    [$date,$override]=RmdCompetitionTimes::splitStart(seasonSchedulerScalarString($_POST[$key]??''),$label);
    return RmdCompetitionTimes::resolveStart($commonPostedDate?:$defaultDate,$time,
        RmdCompetitionTimes::individualPart($_POST,$key,'date',$date),
        RmdCompetitionTimes::individualPart($_POST,$key,'time',$override),$label);
};
if ($show==='generate' && $standardPlanning) {
    if (!AdminCenterWorkspace::actionConfirmed($acCsrf)) throw new DomainException('Bitte die Saisonplanung erneut öffnen.');
    if (isset($_POST['scheduler_save']) && empty($admin['r_demo'])) {
        RmdCompetitionTimes::storeDraft($db,(int)$admin['id'],$_POST,false);
        $_SESSION['season_scheduler_form_values']=$_POST;
        $show='';
        echo '<p class="alert alert-success">Saisonplanung gespeichert.</p>';
    }
}
if ($show === 'generate') {
	if (function_exists('set_time_limit')) {
		@set_time_limit(0);
	}
	@ini_set('display_errors', '1');
	@ini_set('display_startup_errors', '1');
	@ini_set('log_errors', '1');
	@error_reporting(E_ALL);
	if (function_exists('register_shutdown_function')) {
		register_shutdown_function('seasonSchedulerShutdownHandler');
	}
	$_SESSION['season_scheduler_form_values'] = $_POST;
	$hadSchedulerErrorHandler = false;
	if (function_exists('set_error_handler')) {
		set_error_handler('seasonSchedulerErrorHandler');
		$hadSchedulerErrorHandler = true;
	}

    if ($admin['r_demo']) {
            $err[] = getMessage('validationerror_no_changes_as_demo');
    }
	$rounds = isset($_POST['rounds']) ? (int) seasonSchedulerScalarValue($_POST['rounds']) : 2;
	$timeBreak = isset($_POST['timebreak']) ? (int) seasonSchedulerScalarValue($_POST['timebreak']) : 3;
	$timeBreakRounds = isset($_POST['timebreak_rounds']) ? (int) seasonSchedulerScalarValue($_POST['timebreak_rounds']) : 0;
	if ($standardPlanning) $timeBreakRounds=max(0,min(60,$timeBreakRounds));
	// Saisonzyklen werden absichtlich zentral und fortlaufend benannt. Ein alter
	// Formularwert wie "2026" darf keinen zweiten, falsch benannten Zyklus erzeugen.
	$seasonName = seasonSchedulerAutomaticSeasonName($db);
	$_POST['seasonname'] = $seasonName;
	$_SESSION['season_scheduler_form_values']['seasonname'] = $seasonName;
	$cupHm = class_exists('SeasonSchedulerService') ? SeasonSchedulerService::parseHmOrDefault(seasonSchedulerScalarValue($_POST['scheduler_cup_time'] ?? '20:00', '20:00'), '20:00') : array(20, 0);
	$clHm = class_exists('SeasonSchedulerService') ? SeasonSchedulerService::parseHmOrDefault(seasonSchedulerScalarValue($_POST['scheduler_cl_time'] ?? '21:00', '21:00'), '21:00') : array(21, 0);
	$elHm = class_exists('SeasonSchedulerService') ? SeasonSchedulerService::parseHmOrDefault(seasonSchedulerScalarValue($_POST['scheduler_el_time'] ?? '18:45', '18:45'), '18:45') : array(18, 45);
	$finalHm = class_exists('SeasonSchedulerService') ? SeasonSchedulerService::parseHmOrDefault(seasonSchedulerScalarValue($_POST['scheduler_finals_time'] ?? '20:45', '20:45'), '20:45') : array(20, 45);
	$cupRoundKickoffTimes = seasonSchedulerScalarString($_POST['scheduler_cup_round_times'] ?? ($standardPlanning?'':getConfig('national_cup_round_kickoff_times', '')));
	try {
		$internationalKickoffs=$standardPlanning?RmdCompetitionTimes::international($db):['cl'=>$clHm,'el'=>$elHm];
	} catch (DomainException $error) { $err[]=$error->getMessage(); }
	$cupIntervalDays = isset($_POST['scheduler_cup_interval_days']) ? max(1, min(90, (int) seasonSchedulerScalarValue($_POST['scheduler_cup_interval_days']))) : $timeBreak;
	$internationalIntervalDays = isset($_POST['scheduler_international_interval_days']) ? max(1, min(30, (int) seasonSchedulerScalarValue($_POST['scheduler_international_interval_days']))) : $timeBreak;
	// Alte Formulare enthielten noch keinen Marker. In diesem Fall muss die
	// komplette Saisonplanung der sichere Standard sein. Mit Marker bleibt ein
	// bewusst entferntes Häkchen weiterhin möglich.
	$autoSchedulerEnabled = !isset($_POST['auto_scheduler_enabled_present'])
		? true
		: (isset($_POST['auto_scheduler_enabled']) && seasonSchedulerScalarValue($_POST['auto_scheduler_enabled']) == '1');
	$nationalEnabled=$autoSchedulerEnabled && (!$standardPlanning || isset($_POST['scheduler_national']));
	$internationalEnabled=$autoSchedulerEnabled && (!$standardPlanning || isset($_POST['scheduler_international']));
	$generateReserve = isset($_POST['scheduler_generate_reserve']) && seasonSchedulerScalarValue($_POST['scheduler_generate_reserve']) == '1';
	$generateYouth = isset($_POST['scheduler_generate_youth']) && seasonSchedulerScalarValue($_POST['scheduler_generate_youth']) == '1';
	$youthOverwrite = isset($_POST['scheduler_youth_overwrite']) && seasonSchedulerScalarValue($_POST['scheduler_youth_overwrite']) == '1';

	if ($rounds < 1 || $rounds > 10) $err[] = getMessage('schedulegenerator_err_invalidrounds');
	if ($timeBreak < 1 || $timeBreak > 50) $err[] = getMessage('schedulegenerator_err_invalidtimebreak');
	if ($seasonName === '') $err[] = getMessage('generator_validationerror_no_name');
	if (!isset($err) && !$standardPlanning) {
		try {
			global $conf;
			$schedulerSettings = array(
				'intcomp_matchday_interval_days' => (int) $internationalIntervalDays,
				'season_scheduler_final_gap_days' => (int) $timeBreak,
				'intcomp_cl_kickoff_time' => sprintf('%02d:%02d', (int) $clHm[0], (int) $clHm[1]),
				'intcomp_el_kickoff_time' => sprintf('%02d:%02d', (int) $elHm[0], (int) $elHm[1]),
				'national_cup_round_kickoff_times' => (string) $cupRoundKickoffTimes
			);
			ConfigFileWriter::getInstance($conf)->saveSettings($schedulerSettings);
			foreach ($schedulerSettings as $settingKey => $settingValue) $conf[$settingKey] = $settingValue;
		} catch (Exception $e) {
			$err[] = 'Scheduler-Abstände konnten nicht gespeichert werden: ' . $e->getMessage();
		}
	}

	$leagueIds = isset($_POST['league_ids']) && is_array($_POST['league_ids']) ? $_POST['league_ids'] : array();
	$reserveLeagueIds = isset($_POST['reserve_league_ids']) && is_array($_POST['reserve_league_ids']) ? $_POST['reserve_league_ids'] : array();
	$reserveLeaguePlans = array();
	$autoLeagueIds = array();
	$hasAnyReserveStartInput = false;
	$hasAnyYouthStartInput = false;
	foreach ($_POST as $postKey => $postVal) {
		if (is_array($postVal)) {
			continue;
		}
		$postVal = trim((string) $postVal);
		if ($postVal === '') {
			continue;
		}
		if (preg_match('/^league_start_(\d+)$/', (string) $postKey, $m)) {
			$autoLeagueIds[] = (int) $m[1];
			continue;
		}
		if (preg_match('/^reserve_start_(\d+)$/', (string) $postKey, $m)) {
			$autoLeagueIds[] = (int) $m[1];
			$hasAnyReserveStartInput = true;
			continue;
		}
		if (preg_match('/^reserve_league_start_(\d+)$/', (string) $postKey, $m)) {
			if (!in_array((int) $m[1], $reserveLeagueIds, true) && !in_array((string) $m[1], $reserveLeagueIds, true)) $reserveLeagueIds[] = (int) $m[1];
			$hasAnyReserveStartInput = true;
			continue;
		}
		if (preg_match('/^youth_start_(\d+)$/', (string) $postKey, $m)) {
			$autoLeagueIds[] = (int) $m[1];
			$hasAnyYouthStartInput = true;
			continue;
		}
	}
	foreach ($autoLeagueIds as $autoId) {
		if (!$standardPlanning && $autoId > 0 && !in_array((string) $autoId, $leagueIds, true) && !in_array($autoId, $leagueIds, true)) {
			$leagueIds[] = $autoId;
		}
	}
	if ($hasAnyReserveStartInput) {
		$generateReserve = true;
	}
	if (!$standardPlanning && $hasAnyYouthStartInput) {
		$generateYouth = true;
	}
	if (!count($leagueIds) && !count($reserveLeagueIds)) {
		$err[] = getMessage('generator_validationerror_noleague');
	}

	$leaguePlans = array();
	$leagueIds=array_values(array_unique(array_map('intval',$leagueIds)));
	$countryTplRaw = trim((string) getConfig($cfgKeyCountryTemplates, ''));
	$countryTpl = array();
	if ($countryTplRaw !== '') {
		foreach (preg_split('/\s*;\s*/', $countryTplRaw) as $part) {
			if (strpos($part, '=') === false) continue;
			list($k, $v) = explode('=', $part, 2);
			$k = strtoupper(trim((string) $k));
			$v = trim((string) $v);
			if ($k !== '' && preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $v)) $countryTpl[$k] = $v;
		}
	}
	foreach ($leagueIds as $lidRaw) {
		$lid = (int) $lidRaw;
		if ($lid < 1) continue;
		if ($standardPlanning && !isset($standardLeagues[$lid])) {
			$err[]='Eine ausgewählte Liga ist für diese Saison nicht zur Planung freigegeben.';
			continue;
		}
		$key = 'league_start_' . $lid;
		$startRaw = seasonSchedulerScalarString($_POST[$key] ?? '');
		if ($standardPlanning) {
			try {
				$resolved=$resolvePostedStart($key,$standardLeagues[$lid]['rmd_kickoff_time'],$standardLeagues[$lid]['name']);
				$startRaw=$resolved['date'].'T'.$resolved['time'];
			} catch (DomainException $error) { $err[]=$error->getMessage(); continue; }
		}
		if ($startRaw === '') {
			$lr0 = $db->querySelect('land,country_code', 'liga', 'id = %d', $lid, 1);
			$l0 = $lr0->fetch_array(); $lr0->free();
			$cc0 = strtoupper(trim((string) ($l0['country_code'] ?? '')));
			if ($cc0 !== '' && isset($countryTpl[$cc0])) {
				$today = new DateTime('today');
				$startRaw = $today->format('Y-m-d') . 'T' . $countryTpl[$cc0];
			} else {
				$err[] = 'Liga #' . $lid . ': Startdatum/-uhrzeit fehlt.';
				continue;
			}
		}
		$dt = DateTime::createFromFormat('!Y-m-d\TH:i', $startRaw,new DateTimeZone('Europe/Berlin'));
		if ($standardPlanning) {
			$dt=false;
			if (preg_match('/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2})$/D',$startRaw,$dateParts)) {
				try { $dt=RmdCompetitionTimes::day(RmdCompetitionTimes::at($dateParts[1],$dateParts[2])); }
				catch (DomainException $error) { $dt=false; }
			}
		}
		if (!$dt) {
			$err[] = 'Liga #' . $lid . ': Ungültiges Startdatum/-uhrzeit.';
			continue;
		}
		$reserveTs = 0;
		$youthTs = 0;
		if ($generateReserve) {
			$reserveRaw = seasonSchedulerScalarString($_POST['reserve_start_' . $lid] ?? '');
			if ($reserveRaw !== '') {
				$rdt = DateTime::createFromFormat('Y-m-d\TH:i', $reserveRaw);
				if (!$rdt) {
					$err[] = 'Liga #' . $lid . ': Ungültiges Reserve-Startdatum/-uhrzeit.';
				} else {
					$reserveTs = (int) $rdt->getTimestamp();
				}
			}
		}
		if ($generateYouth && !$standardPlanning) {
			$youthRaw = seasonSchedulerScalarString($_POST['youth_start_' . $lid] ?? '');
			if ($youthRaw !== '') {
				$ydt = DateTime::createFromFormat('!Y-m-d\TH:i', $youthRaw,new DateTimeZone('Europe/Berlin'));
				if (!$ydt) {
					$err[] = 'Liga #' . $lid . ': Ungültiges Jugend-Startdatum/-uhrzeit.';
				} else {
					$youthTs = (int) $ydt->getTimestamp();
				}
			}
		}

		$youthTime=null;
		if ($standardPlanning) {
			$country=RmdCompetitionTimes::country($standardLeagues[$lid]['land']);
			$youthStandard=$competitionTimes['youth'][$country][0]??null;
			$youthKey='youth_start_'.$lid;
			if ($generateYouth && ($youthStandard!==null || !empty($_POST[$youthKey]))) {
				try {
					$youthStart=$resolvePostedStart($youthKey,$youthStandard,$standardLeagues[$lid]['name'].' · Jugend',$dt->format('Y-m-d'));
					$youthTs=$youthStart['start'];
					$youthTime=$youthStart['time'];
				} catch (DomainException $error) { $err[]=$error->getMessage(); }
			}
		}
		$leaguePlans[] = array(
			'kickoff_time'=>$standardPlanning?substr($startRaw,-5):null,
			'youth_time'=>$youthTime,
			'league_id' => $lid,
			'start_ts' => (int) $dt->getTimestamp(),
			'reserve_start_ts' => $reserveTs,
			'youth_start_ts' => $youthTs
		);
	}
	foreach ($reserveLeagueIds as $ridRaw) {
		$rid = (int) $ridRaw;
		if ($rid < 1) continue;
		$raw = seasonSchedulerScalarString($_POST['reserve_league_start_' . $rid] ?? '');
        try {
            if ($standardPlanning) {
                if (!isset($standardReserve[$rid])) throw new DomainException('Die Liga ist für diese Saison nicht zur Planung freigegeben.');
                $reserveStart=$resolvePostedStart('reserve_league_start_'.$rid,$standardReserve[$rid]['rmd_kickoff_time'],$standardReserve[$rid]['name']);
                $raw=$reserveStart['date'].'T'.$reserveStart['time'];
            }
            if (!preg_match('/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2})$/D',$raw,$parts)) throw new DomainException('Bitte Datum und Uhrzeit prüfen.');
            $dt=RmdCompetitionTimes::day(RmdCompetitionTimes::at($parts[1],$parts[2]));
        } catch (DomainException $error) {
            $err[]='Reserveliga #'.$rid.' · '.$error->getMessage();
            continue;
        }
		$reserveLeaguePlans[] = array('league_id'=>$rid,'start_ts'=>(int)$dt->getTimestamp(),'kickoff_time'=>$standardPlanning?$reserveStart['time']:null);
	}

	$blockedLeagueDays=[];
	if ($standardPlanning && !isset($err)) {
		foreach ($leaguePlans as $entry) {
			$teams=(int)RmdSpotlightService::query($db,"SELECT COUNT(*) AS n FROM verein
				WHERE liga_id=? AND status='1' AND COALESCE(nationalteam,'0')='0' AND COALESCE(is_reserve,0)=0",
				[$entry['league_id']])[0]['n'];
			if ($teams<2) { $err[]=$standardLeagues[$entry['league_id']]['name'].' benötigt mindestens zwei aktive Vereine.'; continue; }
			$perRound=SeasonSchedulerService::leagueMatchdayCount($teams,1);
			for ($i=0;$i<$perRound*$rounds;$i++) {
				$days=$i*$timeBreak+intdiv($i,$perRound)*$timeBreakRounds;
				$day=RmdCompetitionTimes::day($entry['start_ts'])->modify('+'.$days.' days')->format('Y-m-d');
				$blockedLeagueDays[$day]=true;
			}
		}
	}
    $allowPartialYouth=isset($_POST['scheduler_youth_allow_partial']) && $_POST['scheduler_youth_allow_partial']==='1';
    if ($standardPlanning && $generateYouth && !isset($err) && RmdYouthCompetitionPlan::ready($db)) {
        $selected=array_column($leaguePlans,'league_id');
        $checked=[];
        foreach ($leaguePlans as $entry) {
            $nation=(string)($standardLeagues[$entry['league_id']]['land']??'');
            if (!$nation || isset($checked[$nation])) continue;
            $checked[$nation]=true;
            try {
                $existing=RmdSpotlightService::query($db,"SELECT S.id FROM saison S JOIN liga L ON L.id=S.liga_id
                    WHERE S.name=? AND L.land=? AND EXISTS (SELECT 1 FROM youthmatch M WHERE M.youth_saison_id=S.id AND M.youth_league_match='1')
                    LIMIT 1",[$seasonName,$nation]);
                if (!$existing) {
                    $draft=RmdSpotlightService::query($db,'SELECT S.id FROM saison S JOIN liga L ON L.id=S.liga_id
                        WHERE S.name=? AND L.land=? AND S.beendet=0 ORDER BY S.id LIMIT 1',[$seasonName,$nation]);
                    RmdYouthCompetitionPlan::validate(RmdYouthCompetitionPlan::plan($db,$nation,(int)($draft[0]['id']??0),
                        $entry['youth_start_ts']?:$entry['start_ts'],$selected),$allowPartialYouth);
                }
            } catch (DomainException $error) { $err[]=escapeOutput($error->getMessage()); }
        }
    }
    $shared=[];
    $previewOnly=isset($_POST['scheduler_preview_only']);
    if ($standardPlanning && !isset($err) && $leaguePlans) {
        try {
            if (!RmdSeasonCalendar::ready($db)) throw new DomainException('Bitte die Migration für den gemeinsamen Saisonkalender anwenden.');
            $allPlans=[...$leaguePlans,...$reserveLeaguePlans];
            $planning=['start'=>min(array_column($allPlans,'start_ts')),'sequence'=>$seasonSequence,
                'interval'=>$timeBreak,'rounds'=>$rounds,'winter_days'=>$timeBreakRounds,
                'cup_gap'=>$cupIntervalDays,'international_gap'=>$internationalIntervalDays,
                'national_cup'=>$nationalEnabled,'international'=>$internationalEnabled,'leagues'=>[],'youth'=>[]];
            foreach ($allPlans as $entry) {
                $id=(int)$entry['league_id'];
                $league=$standardLeagues[$id]??$standardReserve[$id];
                $planning['leagues'][$id]=['name'=>$league['name'],'nation'=>$league['land'],'reserve'=>isset($standardReserve[$id]),
                    'start'=>(int)$entry['start_ts'],'time'=>$entry['kickoff_time']];
                if (!$generateYouth || empty($entry['youth_start_ts'])) continue;
                foreach (RmdYouthCompetitionPlan::leagues($db,$league['land']) as $youth) {
                    $planning['youth'][(int)$youth['id']]??=['start'=>(int)$entry['youth_start_ts'],'time'=>$entry['youth_time']];
                }
            }
            $shared=RmdSeasonCalendar::plan($db,$planning,RmdSeasonCalendar::leagueRows($db,$planning,$generateYouth));
        } catch (DomainException $error) { $err[]=escapeOutput($error->getMessage()); }
    }
    if ($previewOnly) {
        echo '<script type="application/json" id="rmd-shared-calendar-preview">'.json_encode(
            ['calendar'=>$shared['calendar']??[],'errors'=>$err??[]],
            JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR).'</script>';
        return;
    }
	if (isset($err)) {
		include('validationerror.inc.php');
	} else {
		$generated = array();
		$skipped = array();
		$extra = array();
		$cupDiag = array();
		$collisionWarn = array();
		try {
			seasonSchedulerProgress('Beginn der Generierung... ' . count($leaguePlans) . ' Liga-Pläne werden verarbeitet.');
			$seasonCycleId = 0;
			$cycleFile = dirname(dirname(__DIR__)) . '/classes/services/SeasonCycleService.class.php';
			if (!class_exists('SeasonCycleService') && is_file($cycleFile)) require_once $cycleFile;
			if (class_exists('SeasonCycleService')) {
				$starts = array_map(function($p){ return (int)($p['start_ts'] ?? 0); }, array_merge($leaguePlans, $reserveLeaguePlans));
				$seasonCycleId = SeasonCycleService::getOrCreate($db, $seasonName, count($starts) ? min($starts) : 0, 0);
			}
            if ($shared && $seasonCycleId && !RmdSeasonCalendar::forCycle($db,$seasonCycleId)
                && !RmdSpotlightService::query($db,"SELECT M.id FROM spiel M JOIN saison S ON S.id=M.saison_id
                    WHERE S.season_cycle_id=? LIMIT 1",[$seasonCycleId])) {
                RmdSeasonCalendar::store($db,$seasonCycleId,array_diff_key($shared,['calendar'=>true]));
            }
            $shared=RmdSeasonCalendar::forCycle($db,$seasonCycleId);
            if ($shared) RmdSpotlightService::query($db,
                'UPDATE season_cycle SET planned_end_date=GREATEST(planned_end_date,?) WHERE id=?',[$shared['end'],$seasonCycleId]);
			$internationalSchedulerOptions = class_exists('InternationalCompetitionService') && method_exists('InternationalCompetitionService','getSchedulerOptions')
				? InternationalCompetitionService::getSchedulerOptions() : array('avoid_same_league_phase'=>1,'ko_two_legs'=>1);
		$calcCollisionCount = function($seasonId) use ($db) {
			$sql = "SELECT COUNT(*) AS hits
				FROM spiel A
				INNER JOIN spiel B
					ON A.saison_id = B.saison_id
					AND A.id < B.id
					AND A.datum = B.datum
					AND (
						A.home_verein = B.home_verein OR A.home_verein = B.gast_verein
						OR A.gast_verein = B.home_verein OR A.gast_verein = B.gast_verein
					)
				WHERE A.saison_id = " . (int) $seasonId;
			$r = @$db->connection->query($sql);
			$row = $r ? $r->fetch_assoc() : null;
			if ($r) $r->free();
			return (int) ($row['hits'] ?? 0);
		};
		$plannedYouthNations=[];
		foreach ($leaguePlans as $plan) {
			$leagueId = (int) $plan['league_id'];
			$leagueStartTs = (int) $plan['start_ts'];

			$lres = $db->querySelect('id,name,land,is_reserve', 'liga', 'id = %d', $leagueId, 1);
			$league = $lres->fetch_array();
			$lres->free();
			if (!$league || (int) ($league['is_reserve'] ?? 0) === 1) {
				$skipped[] = 'Liga #' . $leagueId . ': übersprungen (nicht vorhanden oder Reserveliga).';
				continue;
			}
			$youthNation=RmdCompetitionTimes::country($league['land']);
			$generateYouthForLeague=$generateYouth && (!$standardPlanning || !isset($plannedYouthNations[$youthNation]));
			if ($generateYouthForLeague) $plannedYouthNations[$youthNation]=true;
			seasonSchedulerProgress('Starte Generierung für ' . $leagueId . ': ' . $league['land'] . ' - ' . $league['name']);

			$ores = $db->querySelect('id,name', 'saison', 'liga_id = %d AND beendet = \'0\'', $leagueId, 1);
			$openSeason = $ores->fetch_array();
			$ores->free();
			if ($openSeason) {
				$existingSeasonId = (int) ($openSeason['id'] ?? 0);
				if ($seasonCycleId > 0) SeasonCycleService::assignSeason($db, $existingSeasonId, $seasonCycleId);
				$existingSeasonName = $seasonName;
				// Auch ein bereits versehentlich als Jahreszahl angelegter offener Lauf
				// wird beim erneuten Scheduler-Aufruf in den richtigen Zyklus uebernommen.
				$db->queryUpdate(array('name' => seasonSchedulerLimitSeasonName($seasonName)), 'saison', 'id = %d', $existingSeasonId);
				StadiumFinalHostingService::processSeasonStart($website, $db, $existingSeasonId, $leagueId);
				$existingLeagueStartTs = $leagueStartTs;
				$firstLeagueMatchRes = $db->querySelect(
					'MIN(datum) AS first_ts',
					'spiel',
					"saison_id = %d AND liga_id = %d AND spieltyp = 'Ligaspiel'",
					array($existingSeasonId, $leagueId),
					1
				);
				$firstLeagueMatchRow = $firstLeagueMatchRes ? $firstLeagueMatchRes->fetch_array() : null;
				if ($firstLeagueMatchRes) { $firstLeagueMatchRes->free(); }
				$firstLeagueMatchTs = (int) ($firstLeagueMatchRow['first_ts'] ?? 0);
				if ($firstLeagueMatchTs > 0) {
					$existingLeagueStartTs = $firstLeagueMatchTs;
				}

				$didBackfill = false;
				if ($generateYouthForLeague) {
					$youthStartTs = (int) ($plan['youth_start_ts'] ?? 0);
					if ($youthStartTs < 1) {
						$youthStartTs = $existingLeagueStartTs;
					}
					$yOut = seasonSchedulerGenerateYouthForLeague($website, $db, $leagueId, $existingSeasonId, $youthStartTs, $shared?2:$rounds, $timeBreak, $timeBreakRounds, $youthOverwrite,$plan['youth_time']??null,array_column($leaguePlans,'league_id'),$allowPartialYouth);
					$extra[] = escapeOutput($league['land'] . ' - ' . $league['name']) . ' | Jugend (Backfill): '
						. (int) $yOut['created_leagues'] . ' Ligen, '
						. (int) $yOut['created_matches'] . ' Spiele, '
						. (int) $yOut['skipped'] . ' übersprungen';
					if ((int) $yOut['created_leagues'] > 0 || (int) $yOut['created_matches'] > 0) {
						$didBackfill = true;
					}
				}
				if ($autoSchedulerEnabled && isset($website)) {
					$cadence = SeasonSchedulerService::buildCompetitionCadence(
						$existingLeagueStartTs,
						$timeBreak,
						$cupHm,
						$clHm,
						$finalHm,
						$cupIntervalDays,
						$internationalIntervalDays
					);
					$cupStartTs = (int) $cadence['cup_start_ts'];
					$intStartTs = (int) $cadence['international_start_ts'];
					if (class_exists('CompetitionConfigurationService')) {
						CompetitionConfigurationService::applySchedulerCadenceForLeague($db, $leagueId, $timeBreak, $cupIntervalDays);
					}
					if ($nationalEnabled && class_exists('NationalCupService')) {
						$diagCupName = (string) NationalCupService::getCupNameForLeagueSeason($db, $leagueId, $existingSeasonName);
						$diagEligibleTeams = 0;
						$diagBeforeMatches = 0;
						$diagAfterMatches = 0;
						$diagBeforePending = 0;
						$diagAfterPending = 0;
						$diagCupId = 0;
						if ($diagCupName !== '') {
							$eligRes = $db->querySelect(
								'COUNT(*) AS hits',
								'verein AS T INNER JOIN liga AS L ON L.id = T.liga_id',
								"T.status = '1' AND (T.nationalteam IS NULL OR T.nationalteam = '0') AND (T.is_reserve IS NULL OR T.is_reserve = 0) AND (L.is_reserve IS NULL OR L.is_reserve = 0) AND L.land = '%s'",
								array((string) ($league['land'] ?? '')),
								1
							);
							$eligRow = $eligRes ? $eligRes->fetch_array() : null;
							if ($eligRes) { $eligRes->free(); }
							$diagEligibleTeams = (int) ($eligRow['hits'] ?? 0);

							$bmRes = $db->querySelect(
								'COUNT(*) AS hits',
								'spiel',
								"saison_id = %d AND spieltyp = 'Pokalspiel' AND pokalname = '%s'",
								array((int) $existingSeasonId, $diagCupName),
								1
							);
							$bmRow = $bmRes ? $bmRes->fetch_array() : null;
							if ($bmRes) { $bmRes->free(); }
							$diagBeforeMatches = (int) ($bmRow['hits'] ?? 0);

							$cupRes = $db->querySelect('id', 'cup', "name = '%s'", $diagCupName, 1);
							$cupRow = $cupRes ? $cupRes->fetch_array() : null;
							if ($cupRes) { $cupRes->free(); }
							$diagCupId = (int) ($cupRow['id'] ?? 0);
							if ($diagCupId > 0) {
								$bpRes = $db->querySelect(
									'COUNT(*) AS hits',
									'cup_round_pending AS P INNER JOIN cup_round AS R ON R.id = P.cup_round_id',
									'R.cup_id = %d',
									(int) $diagCupId,
									1
								);
								$bpRow = $bpRes ? $bpRes->fetch_array() : null;
								if ($bpRes) { $bpRes->free(); }
								$diagBeforePending = (int) ($bpRow['hits'] ?? 0);
							}
						}
						$cupBuildResult = NationalCupService::applySeasonStartByLeague(
							$website, $db, $existingSeasonId, $existingSeasonName, $leagueId, $existingLeagueStartTs,
							array(
								'first_cup_ts' => $cupStartTs,
								'round_gap_days' => (int) $cadence['cup_round_gap_days'],
								'round_kickoff_times' => $cupRoundKickoffTimes,
								'league_days'=>$blockedLeagueDays,'league_scope'=>$standardPlanning?$leagueIds:null
							)
						);
						if ((int) ($cupBuildResult['cup_id'] ?? 0) > 0) {
							$diagCupId = (int) $cupBuildResult['cup_id'];
						}
						if (trim((string) ($cupBuildResult['cup_name'] ?? '')) !== '') {
							$diagCupName = trim((string) $cupBuildResult['cup_name']);
						}
						$diagSeasonId = (int) ($cupBuildResult['season_id'] ?? $existingSeasonId);
						if ($diagSeasonId < 1) {
							$diagSeasonId = $existingSeasonId;
						}
						if ($diagCupName !== '') {
							$amRes = $db->querySelect(
								'COUNT(*) AS hits',
								'spiel',
								"saison_id = %d AND spieltyp = 'Pokalspiel' AND pokalname = '%s'",
								array($diagSeasonId, $diagCupName),
								1
							);
							$amRow = $amRes ? $amRes->fetch_array() : null;
							if ($amRes) { $amRes->free(); }
							$diagAfterMatches = (int) ($amRow['hits'] ?? 0);

							if ($diagCupId > 0) {
								$apRes = $db->querySelect(
									'COUNT(*) AS hits',
									'cup_round_pending AS P INNER JOIN cup_round AS R ON R.id = P.cup_round_id',
									'R.cup_id = %d',
									(int) $diagCupId,
									1
								);
								$apRow = $apRes ? $apRes->fetch_array() : null;
								if ($apRes) { $apRes->free(); }
								$diagAfterPending = (int) ($apRow['hits'] ?? 0);
							}
						}
						$cupDiag[] = escapeOutput((string) ($league['land'] ?? '') . ' - ' . (string) ($league['name'] ?? ''))
							. ' | Cup: ' . escapeOutput($diagCupName !== '' ? $diagCupName : '-')
							. ' | Teams: ' . (int) $diagEligibleTeams
							. ' | Spiele: ' . (int) $diagBeforeMatches . ' -> ' . (int) $diagAfterMatches
							. ' | Freilose/Hauptfeld: ' . (int) $diagBeforePending . ' -> ' . (int) $diagAfterPending
							. ' | Runden: ' . (int) ($cupBuildResult['round_count'] ?? 0)
							. ' | Ergebnis: '
							. (((string) ($cupBuildResult['status'] ?? '') === 'created') ? 'erzeugt/vervollständigt' : (($diagEligibleTeams < 2) ? 'zu wenige Teams' : 'vollständig (idempotent)'));
					}
					if (!$shared && $internationalEnabled && (!$standardPlanning || RmdCompetitionTimes::sequence($seasonName,$seasonSequence)>=max(2,(int)getConfig('intcomp_start_season_seq',2))) && class_exists('InternationalCompetitionService')) {
						InternationalCompetitionService::generateForSeason($website, $db, $existingSeasonId, array_merge($internationalSchedulerOptions, array(
							'start_ts' => $intStartTs,
							'competition_kickoff_times' => $internationalKickoffs,
							'matchday_interval_days' => (int) $cadence['international_interval_days'],
							'supercup_start_ts' => (int) $cadence['supercup_start_ts']
						)));
					}
					$lr = $db->querySelect('MAX(datum) AS mx', 'spiel', "saison_id = %d AND spieltyp = 'Ligaspiel' AND liga_id = %d", array($existingSeasonId, $leagueId), 1);
					$lrow = $lr ? $lr->fetch_array() : null;
					if ($lr) { $lr->free(); }
					$leagueEndTs = (int) ($lrow['mx'] ?? 0);
					$nationalCupName = class_exists('NationalCupService')
						? NationalCupService::getCupNameForLeagueSeason($db, $leagueId, $existingSeasonName)
						: '';
					SeasonSchedulerService::alignFinalSequence(
						$db,
						$leagueEndTs,
						$existingSeasonId,
						$nationalCupName,
						(int) $finalHm[0],
						(int) $finalHm[1],
						$timeBreak,
						$internationalKickoffs
					);
					if (class_exists('SeasonSchedulerService')) {
						SeasonSchedulerService::shiftInternationalMatchesForLeagueBusyDays($db, (int) $existingSeasonId);
					}
				}
				if (class_exists('NewsmagazineService') && isset($website)) {
					try {
						NewsmagazineService::ensureSpecialIssuesForLeague($website, $db, $leagueId);
					} catch (Exception $e) {
					}
				}
				if ($didBackfill && class_exists('SeasonSchedulerService')) {
					SeasonSchedulerService::emitLeagueScheduleInboxMessages($db, (int) $existingSeasonId, (int) $leagueId);
				}

				if ($didBackfill) {
					$generated[] = escapeOutput($league['land'] . ' - ' . $league['name']) . ' (Backfill offene Saison #' . $existingSeasonId . ')';
				} else {
					$skipped[] = escapeOutput($league['land'] . ' - ' . $league['name']) . ': übersprungen (offene Saison vorhanden, kein Reserve/Jugend-Backfill nötig).';
				}
				continue;
			}

			$tres = $db->querySelect('id', 'verein', $standardPlanning
                ?"liga_id = %d AND status='1' AND COALESCE(nationalteam,'0')='0'":'liga_id = %d', $leagueId);
			$teams = array();
			while ($t = $tres->fetch_array()) $teams[] = (int) $t['id'];
			$tres->free();
			if (!count($teams)) {
				$skipped[] = escapeOutput($league['land'] . ' - ' . $league['name']) . ': übersprungen (keine Teams).';
				continue;
			}

			$schedule = ScheduleGenerator::createRoundRobinSchedule($teams);
			seasonSchedulerProgress('Liga ' . $leagueId . ': Spielplan erstellt (' . count($teams) . ' Teams, ' . count($schedule) . ' Spieltage).');
			$numberOfMatchDaysPerRound = count($schedule);
			for ($round = 2; $round <= $rounds; $round++) {
				$startMatchday = count($schedule) + 1;
				$endMatchday = $startMatchday + $numberOfMatchDaysPerRound - 1;
				for ($matchday = $startMatchday; $matchday <= $endMatchday; $matchday++) {
					$orig = $matchday - $numberOfMatchDaysPerRound;
					foreach ($schedule[$orig] as $match) {
						$schedule[$matchday][] = array($match[1], $match[0]);
					}
				}
			}

            $slots=$shared['leagues']['l'.$leagueId]??[];
            if ($slots && array_keys($slots)!==array_keys($schedule)) {
                throw new DomainException($league['name'].' · Die Teilnehmerzahl hat sich seit der Terminplanung geändert.');
            }
			$db->queryInsert(array('name' => seasonSchedulerLimitSeasonName($seasonName), 'liga_id' => $leagueId), 'saison');
			$seasonId = (int) $db->getLastInsertedId();
			if ($seasonCycleId > 0) SeasonCycleService::assignSeason($db, $seasonId, $seasonCycleId);

			$matchTimestamp = $leagueStartTs;
			$elapsedDays=0;
			$leagueKickoff=$plan['kickoff_time']??RmdCompetitionTimes::day($leagueStartTs)->format('H:i');
			foreach ($schedule as $matchDay => $matches) {
                $matchTimestamp=$slots[$matchDay]??$matchTimestamp;
				foreach ($matches as $match) {
					$db->queryInsert(array(
						'spieltyp' => 'Ligaspiel',
						'liga_id' => $leagueId,
						'saison_id' => $seasonId,
						'spieltag' => $matchDay,
						'home_verein' => $match[0],
						'gast_verein' => $match[1],
						'datum' => $matchTimestamp
					), 'spiel');
					$mid = (int) $db->getLastInsertedId();
					if ($mid > 0 && class_exists('RefereeDataService')) {
						try {
							$mi = array(
								'match_id' => $mid,
								'referee_id' => 0,
								'minutes' => 0,
								'type' => 'Ligaspiel',
								'home_id' => (int) $match[0],
								'guest_id' => (int) $match[1],
								'home_match_country' => trim((string) ($league['land'] ?? '')),
								'match_league_id' => (int) $leagueId,
								'cup_name' => '',
								'cup_roundname' => '',
							);
							$rid = RefereeDataService::pickRefereeForMatch($db, $mi);
							if ($rid > 0) {
								$db->queryUpdate(array('referee_id' => (int) $rid), 'spiel', 'id = %d', $mid);
							}
						} catch (Exception $e) {
						}
					}
				}
				$elapsedDays+=$timeBreak;
				if (($matchDay % $numberOfMatchDaysPerRound)===0) $elapsedDays+=$timeBreakRounds;
				$matchTimestamp=RmdCompetitionTimes::shift($leagueStartTs,$elapsedDays,$leagueKickoff);
			}

			StadiumFinalHostingService::processSeasonStart($website, $db, $seasonId, $leagueId);
			if (class_exists('FederationFinanceOrderService') && isset($website)) {
				FederationFinanceOrderService::applyForSeasonStart($website, $db, $seasonId, $leagueId);
			}
			if (class_exists('TvRightsService') && isset($website)) {
				TvRightsService::applySeasonStartByLeague($website, $db, $seasonName, $leagueId);
			}
			if (class_exists('SponsorsDataService') && isset($website)) {
				SponsorsDataService::creditSeasonBaseForLeagueSeason($website, $db, $seasonId, $leagueId);
			}
			if (class_exists('FederationFFPService') && isset($website)) {
				FederationFFPService::runSeasonStartChecks($website, $db, $seasonId, $leagueId);
			}
			if (class_exists('NewsmagazineService') && isset($website)) {
				try {
					NewsmagazineService::ensureSpecialIssuesForLeague($website, $db, $leagueId);
				} catch (Exception $e) {
				}
			}

			if ($autoSchedulerEnabled && isset($website)) {
				$cadence = SeasonSchedulerService::buildCompetitionCadence(
					$leagueStartTs,
					$timeBreak,
					$cupHm,
					$clHm,
					$finalHm,
					$cupIntervalDays,
					$internationalIntervalDays
				);
				$cupStartTs = (int) $cadence['cup_start_ts'];
				$intStartTs = (int) $cadence['international_start_ts'];
				if (class_exists('CompetitionConfigurationService')) {
					CompetitionConfigurationService::applySchedulerCadenceForLeague($db, $leagueId, $timeBreak, $cupIntervalDays);
				}

				if ($nationalEnabled && class_exists('NationalCupService')) {
					$diagCupName = (string) NationalCupService::getCupNameForLeagueSeason($db, $leagueId, $seasonName);
					$diagEligibleTeams = 0;
					$diagBeforeMatches = 0;
					$diagAfterMatches = 0;
					$diagBeforePending = 0;
					$diagAfterPending = 0;
					$diagCupId = 0;
					if ($diagCupName !== '') {
						$eligRes = $db->querySelect(
							'COUNT(*) AS hits',
							'verein AS T INNER JOIN liga AS L ON L.id = T.liga_id',
							"T.status = '1' AND (T.nationalteam IS NULL OR T.nationalteam = '0') AND (T.is_reserve IS NULL OR T.is_reserve = 0) AND (L.is_reserve IS NULL OR L.is_reserve = 0) AND L.land = '%s'",
							array((string) ($league['land'] ?? '')),
							1
						);
						$eligRow = $eligRes ? $eligRes->fetch_array() : null;
						if ($eligRes) { $eligRes->free(); }
						$diagEligibleTeams = (int) ($eligRow['hits'] ?? 0);

						$bmRes = $db->querySelect(
							'COUNT(*) AS hits',
							'spiel',
							"saison_id = %d AND spieltyp = 'Pokalspiel' AND pokalname = '%s'",
							array((int) $seasonId, $diagCupName),
							1
						);
						$bmRow = $bmRes ? $bmRes->fetch_array() : null;
						if ($bmRes) { $bmRes->free(); }
						$diagBeforeMatches = (int) ($bmRow['hits'] ?? 0);

						$cupRes = $db->querySelect('id', 'cup', "name = '%s'", $diagCupName, 1);
						$cupRow = $cupRes ? $cupRes->fetch_array() : null;
						if ($cupRes) { $cupRes->free(); }
						$diagCupId = (int) ($cupRow['id'] ?? 0);
						if ($diagCupId > 0) {
							$bpRes = $db->querySelect(
								'COUNT(*) AS hits',
								'cup_round_pending AS P INNER JOIN cup_round AS R ON R.id = P.cup_round_id',
								'R.cup_id = %d',
								(int) $diagCupId,
								1
							);
							$bpRow = $bpRes ? $bpRes->fetch_array() : null;
							if ($bpRes) { $bpRes->free(); }
							$diagBeforePending = (int) ($bpRow['hits'] ?? 0);
						}
					}
					$cupBuildResult = NationalCupService::applySeasonStartByLeague(
						$website, $db, $seasonId, $seasonName, $leagueId, $leagueStartTs,
						array(
							'first_cup_ts' => $cupStartTs,
							'round_gap_days' => (int) $cadence['cup_round_gap_days'],
							'round_kickoff_times' => $cupRoundKickoffTimes,
								'league_days'=>$blockedLeagueDays,'league_scope'=>$standardPlanning?$leagueIds:null
						)
					);
					if ((int) ($cupBuildResult['cup_id'] ?? 0) > 0) {
						$diagCupId = (int) $cupBuildResult['cup_id'];
					}
					if (trim((string) ($cupBuildResult['cup_name'] ?? '')) !== '') {
						$diagCupName = trim((string) $cupBuildResult['cup_name']);
					}
					$diagSeasonId = (int) ($cupBuildResult['season_id'] ?? $seasonId);
					if ($diagSeasonId < 1) {
						$diagSeasonId = $seasonId;
					}
					if ($diagCupName !== '') {
						$amRes = $db->querySelect(
							'COUNT(*) AS hits',
							'spiel',
							"saison_id = %d AND spieltyp = 'Pokalspiel' AND pokalname = '%s'",
							array($diagSeasonId, $diagCupName),
							1
						);
						$amRow = $amRes ? $amRes->fetch_array() : null;
						if ($amRes) { $amRes->free(); }
						$diagAfterMatches = (int) ($amRow['hits'] ?? 0);

						if ($diagCupId > 0) {
							$apRes = $db->querySelect(
								'COUNT(*) AS hits',
								'cup_round_pending AS P INNER JOIN cup_round AS R ON R.id = P.cup_round_id',
								'R.cup_id = %d',
								(int) $diagCupId,
								1
							);
							$apRow = $apRes ? $apRes->fetch_array() : null;
							if ($apRes) { $apRes->free(); }
							$diagAfterPending = (int) ($apRow['hits'] ?? 0);
						}
					}
					$cupDiag[] = escapeOutput((string) ($league['land'] ?? '') . ' - ' . (string) ($league['name'] ?? ''))
						. ' | Cup: ' . escapeOutput($diagCupName !== '' ? $diagCupName : '-')
						. ' | Teams: ' . (int) $diagEligibleTeams
						. ' | Spiele: ' . (int) $diagBeforeMatches . ' -> ' . (int) $diagAfterMatches
						. ' | Freilose/Hauptfeld: ' . (int) $diagBeforePending . ' -> ' . (int) $diagAfterPending
						. ' | Runden: ' . (int) ($cupBuildResult['round_count'] ?? 0)
						. ' | Ergebnis: '
						. (((string) ($cupBuildResult['status'] ?? '') === 'created') ? 'erzeugt/vervollständigt' : (($diagEligibleTeams < 2) ? 'zu wenige Teams' : 'vollständig (idempotent)'));
				}
				if (!$shared && $internationalEnabled && (!$standardPlanning || RmdCompetitionTimes::sequence($seasonName,$seasonSequence)>=max(2,(int)getConfig('intcomp_start_season_seq',2))) && class_exists('InternationalCompetitionService')) {
					InternationalCompetitionService::generateForSeason($website, $db, $seasonId, array_merge($internationalSchedulerOptions, array(
						'start_ts' => $intStartTs,
						'competition_kickoff_times' => $internationalKickoffs,
						'matchday_interval_days' => (int) $cadence['international_interval_days'],
						'supercup_start_ts' => (int) $cadence['supercup_start_ts']
					)));
				}
				$lr = $db->querySelect('MAX(datum) AS mx', 'spiel', "saison_id = %d AND spieltyp = 'Ligaspiel' AND liga_id = %d", array($seasonId, $leagueId), 1);
				$lrow = $lr->fetch_array();
				$lr->free();
				$leagueEndTs = (int) ($lrow['mx'] ?? 0);
				$nationalCupName = class_exists('NationalCupService')
					? NationalCupService::getCupNameForLeagueSeason($db, $leagueId, $seasonName)
					: '';
				if (class_exists('SeasonSchedulerService')) {
					SeasonSchedulerService::alignFinalSequence($db, $leagueEndTs, $seasonId, $nationalCupName, (int) $finalHm[0], (int) $finalHm[1], $timeBreak, $internationalKickoffs);
				}
			}
			seasonSchedulerProgress('Liga ' . $leagueId . ': Grundsaison erzeugt. Reserve=' . ($generateReserve ? 'ja' : 'nein') . ', Jugend=' . ($generateYouth ? 'ja' : 'nein') . ', Cup/International=' . ($autoSchedulerEnabled ? 'ja' : 'nein') . '.');
			if ($generateYouthForLeague) {
				$youthStartTs = (int) ($plan['youth_start_ts'] ?? 0);
				if ($youthStartTs < 1) $youthStartTs = $leagueStartTs;
				$yOut = seasonSchedulerGenerateYouthForLeague($website, $db, $leagueId, $seasonId, $youthStartTs, $shared?2:$rounds, $timeBreak, $timeBreakRounds, $youthOverwrite,$plan['youth_time']??null,array_column($leaguePlans,'league_id'),$allowPartialYouth);
				$extra[] = escapeOutput($league['land'] . ' - ' . $league['name']) . ' | Jugend: '
					. (int) $yOut['created_leagues'] . ' Ligen, '
					. (int) $yOut['created_matches'] . ' Spiele, '
					. (int) $yOut['skipped'] . ' übersprungen';
			}

			if ($autoSchedulerEnabled && class_exists('SeasonSchedulerService')) {
				SeasonSchedulerService::shiftInternationalMatchesForLeagueBusyDays($db, (int) $seasonId);
			}
			if ($autoSchedulerEnabled && class_exists('SeasonSchedulerService')) {
				$endRes = $db->querySelect('MAX(datum) AS mx', 'spiel', "saison_id = %d AND spieltyp = 'Ligaspiel' AND liga_id = %d", array($seasonId, $leagueId), 1);
				$endRow = $endRes ? $endRes->fetch_array() : null;
				if ($endRes) { $endRes->free(); }
				$resolvedLeagueEndTs = (int) ($endRow['mx'] ?? 0);
				$resolvedCupName = class_exists('NationalCupService') ? NationalCupService::getCupNameForLeagueSeason($db, $leagueId, $seasonName) : '';
				SeasonSchedulerService::alignFinalSequence($db, $resolvedLeagueEndTs, $seasonId, $resolvedCupName, (int) $finalHm[0], (int) $finalHm[1], $timeBreak, $internationalKickoffs);
				SeasonSchedulerService::shiftInternationalMatchesForLeagueBusyDays($db, (int) $seasonId);
			}
			if (class_exists('SeasonSchedulerService')) {
				SeasonSchedulerService::emitLeagueScheduleInboxMessages($db, (int) $seasonId, (int) $leagueId);
			}

			$generated[] = escapeOutput($league['land'] . ' - ' . $league['name']);
			$colHits = $calcCollisionCount((int) $seasonId);
			if ($colHits > 0) $collisionWarn[] = escapeOutput($league['land'] . ' - ' . $league['name']) . ': ' . $colHits . ' Termin-Kollision(en)';
		}
		foreach ($reserveLeaguePlans as $rplan) {
			$rid = (int) $rplan['league_id'];
			$rres = $db->querySelect('id,name,is_reserve', 'liga', 'id = %d', $rid, 1);
			$rl = $rres ? $rres->fetch_array() : null;
			if ($rres) $rres->free();
			if (!$rl || (int) ($rl['is_reserve'] ?? 0) !== 1) { $skipped[] = 'Reserveliga #' . $rid . ': nicht vorhanden oder keine Reserveliga.'; continue; }
			seasonSchedulerProgress('Starte internationale ' . $rl['name']);
			$rOut = seasonSchedulerGenerateReserveLeague($db, $rid, $seasonName, (int) $rplan['start_ts'], $rounds, $timeBreak, $timeBreakRounds,(int)($seasonCycleId??0),$rplan['kickoff_time']);
			$extra[] = escapeOutput('International · ' . $rl['name']) . ': ' . (int) $rOut['created_seasons'] . ' Saison(en), ' . (int) $rOut['created_matches'] . ' Spiele, ' . (int) $rOut['skipped'] . ' übersprungen';
		}

		if ($standardPlanning && $seasonCycleId) {
            if (!empty($shared['international']) && $internationalEnabled) {
                $anchor=RmdSpotlightService::query($db,"SELECT S.id FROM saison S JOIN liga L ON L.id=S.liga_id
                    WHERE S.season_cycle_id=? AND L.is_reserve=0 ORDER BY S.id LIMIT 1",[$seasonCycleId])[0]['id']??0;
                if ($anchor) {
                    $cadence=SeasonSchedulerService::buildCompetitionCadence($planning['start'],$timeBreak,$cupHm,$clHm,$finalHm,
                        $cupIntervalDays,$internationalIntervalDays);
                    RmdSuccessorCompetitions::prepareInternational($website,$db,$seasonCycleId,$seasonCycleId,(int)$anchor,
                        $planning['start'],$cadence,$internationalKickoffs);
                }
            }
			RmdCompetitionTimes::storeRhythm($db,$seasonCycleId,$cupIntervalDays,$internationalIntervalDays);
			if (RmdSeasonExecution::canConfigureCompetitions($db) && !RmdSeasonExecution::options($db,$seasonCycleId)) {
				RmdSeasonExecution::saveOptions($db,$seasonCycleId,[
					'winter_break_days'=>$timeBreakRounds,'national_cup'=>$nationalEnabled,
					'international'=>$internationalEnabled,'youth'=>$generateYouth,
				]);
			}
			RmdCompetitionTimes::updateCycleEnd($db,$seasonCycleId);
			RmdCompetitionTimes::storeDraft($db,(int)$admin['id'],$_POST,true);
		}
		$msg = 'Erzeugt: ' . count($generated) . ' Liga-Saisons.';
		if (count($skipped)) $msg .= ' Übersprungen: ' . count($skipped) . '.';
		$title = hasMessage('generator_success') ? getMessage('generator_success') : 'Generierung erfolgreich';
		echo createSuccessMessage($title, $msg, true);
		if (count($generated)) {
			echo '<p><strong>Generiert:</strong> ' . implode(', ', $generated) . '</p>';
		}
		if (count($skipped)) {
			echo '<p><strong>Übersprungen:</strong><br>' . implode('<br>', $skipped) . '</p>';
		}
		if (count($collisionWarn)) {
			echo '<p><strong>Kollisionen erkannt:</strong><br>' . implode('<br>', $collisionWarn) . '</p>';
		}
		if (count($extra)) {
			echo '<p><strong>Reserve/Jugend:</strong><br>' . implode('<br>', $extra) . '</p>';
		}
		if (count($cupDiag)) {
			echo '<p><strong>National-Cup Diagnose:</strong><br>' . implode('<br>', $cupDiag) . '</p>';
		}
                $backLabel = hasMessage('back_label') ? getMessage('back_label') : 'Zurück';
                echo "<p>&raquo; <a href=\"?site=" . $site . "\">" . $backLabel . "</a></p>\n";
                if ($hadSchedulerErrorHandler && function_exists('restore_error_handler')) {
                        restore_error_handler();
                }
                if ($standardPlanning) $_SESSION['season_scheduler_previous_plan']=$_SESSION['season_scheduler_form_values'];
                unset($_SESSION['season_scheduler_form_values']);
                return;
                } catch (Exception $e) {
                        $err[] = 'Fehler bei der Generierung: ' . escapeOutput($e->getMessage()) . ' in ' . escapeOutput($e->getFile()) . ':' . (int) $e->getLine();
                        if ($hadSchedulerErrorHandler && function_exists('restore_error_handler')) {
                                restore_error_handler();
                        }
                        include('validationerror.inc.php');
                        return;
                }
        }
        if ($hadSchedulerErrorHandler && function_exists('restore_error_handler')) {
                restore_error_handler();
        }
}
echo '<p>' . getMessage('season_scheduler_intro') . '</p>';
if (!class_exists('InternationalQualificationOverviewService')) {
	$qualificationOverviewFile = dirname(dirname(__DIR__)) . '/classes/services/InternationalQualificationOverviewService.class.php';
	if (is_file($qualificationOverviewFile)) require_once $qualificationOverviewFile;
}
if (class_exists('InternationalQualificationOverviewService')) {
	if ((int) ($internationalQualificationProfile['season_id'] ?? 0) > 0) {
		$counts = (array) ($internationalQualificationProfile['counts'] ?? array());
		$parts = array('CL: ' . (int) ($counts['cl'] ?? 0), 'EL: ' . (int) ($counts['el'] ?? 0));
		if (SeasonSchedulerService::conferenceLeagueEnabled($db)) $parts[] = 'ECL: ' . (int) ($counts['ecl'] ?? 0);
		echo '<div class="alert alert-success"><strong>Gespeicherte internationale Startliste.</strong> <a href="index.php?site=international-competition-settings">Einstellungen öffnen</a><br>'
			. 'Quali-Regeln: <code>' . '1–3 CL · 4–6 EL · 7–9 ECL' . '</code> · '
			. 'Teilnehmer aus der gespeicherten Qualifikation: ' . escapeOutput(implode(' · ', $parts)) . '.</div>';
	} elseif (!empty($internationalQualificationProfile['sync_error'])) {
		echo '<div class="alert alert-warning">Die gespeicherte internationale Startliste konnte nicht geladen werden: '
			. escapeOutput((string) $internationalQualificationProfile['sync_error']) . '</div>';
	}
	InternationalQualificationOverviewService::render($db, true);
}
$reserveLeagues=[];
if ($standardPlanning) {
    $leagues=array_values($standardLeagues);
    $reserveLeagues=array_values($standardReserve);
} else {
    $lres=$db->querySelect('id,name,land,country_code','liga','is_reserve != 1 ORDER BY land,name');
    while ($l=$lres->fetch_array()) $leagues[]=$l;
    $lres->free();
    $rr=$db->querySelect('id,name','liga','is_reserve = 1 ORDER BY name');
    while ($r=$rr->fetch_array()) $reserveLeagues[]=$r;
    $rr->free();
}
$leagueTeamCounts = array();
foreach ($leagues as $leagueCountRow) {
	$leagueCountId = (int) ($leagueCountRow['id'] ?? 0);
	if ($leagueCountId < 1) continue;
	$cntRes = $db->querySelect('COUNT(*) AS cnt', 'verein', 'liga_id = %d', $leagueCountId, 1);
	$cntRow = $cntRes ? $cntRes->fetch_array() : null;
	if ($cntRes) $cntRes->free();
	$leagueTeamCounts[$leagueCountId] = (int) ($cntRow['cnt'] ?? 0);
}
$countryTemplateCfg = (string) getConfig($cfgKeyCountryTemplates, '');
$savedSchedulerFormValues = isset($_SESSION['season_scheduler_form_values']) && is_array($_SESSION['season_scheduler_form_values']) ? $_SESSION['season_scheduler_form_values'] : array();
$storedPlan=$standardPlanning?RmdCompetitionTimes::draft($db,(int)$admin['id']):['draft'=>[],'previous'=>[]];
$postValues = !empty($_POST) ? $_POST : ($savedSchedulerFormValues?:$storedPlan['draft']);
if ($standardPlanning && !$postValues && $storedPlan['previous']) {
    $previous=$storedPlan['previous'];
    $postValues=array_intersect_key($previous,array_flip(['timebreak','timebreak_rounds','rounds','scheduler_cup_interval_days',
        'scheduler_international_interval_days']));
}
$selectedLeagueIds = isset($postValues['league_ids']) && is_array($postValues['league_ids']) ? array_map('intval', $postValues['league_ids']) : array();
if ($standardPlanning && !array_key_exists('scheduler_common_date',$postValues)) $selectedLeagueIds=array_keys($standardLeagues);
$selectedReserveLeagueIds = isset($postValues['reserve_league_ids']) && is_array($postValues['reserve_league_ids']) ? array_map('intval', $postValues['reserve_league_ids']) : array();
if ($standardPlanning && !array_key_exists('scheduler_common_date',$postValues)) {
    $selectedReserveLeagueIds=array_keys($standardReserve);
}
$commonScheduleDate=seasonSchedulerScalarString($postValues['scheduler_common_date']??RmdCompetitionTimes::day(time())->modify('+7 days')->format('Y-m-d'));
$scheduleForm=$postValues;
$reserveTeamCounts = array();
foreach ($reserveLeagues as $reserveRow) {
	$rid = (int) $reserveRow['id'];
	$c = $db->querySelect('COUNT(*) AS cnt', 'verein', 'liga_id = %d', $rid, 1);
	$cr = $c ? $c->fetch_array() : null; if ($c) $c->free();
	$reserveTeamCounts[$rid] = (int) ($cr['cnt'] ?? 0);
}

?>
<style type="text/css">
#season_scheduler_tabs {
	display:flex; gap:8px; flex-wrap:wrap; margin:18px 0 22px !important;
	padding:8px; border:1px solid var(--ac-border); border-radius:8px;
	background:var(--ac-card);
}
#season_scheduler_tabs:before, #season_scheduler_tabs:after { display:none; }
#season_scheduler_tabs > li { float:none; margin:0; }
#season_scheduler_tabs > li > a {
	display:block; margin:0; padding:11px 20px; border:1px solid var(--ac-border);
	border-radius:6px; background:var(--ac-card); color:var(--ac-muted); font-weight:700;
	text-decoration:none; line-height:1.2;
}
#season_scheduler_tabs > li > a:hover { background:var(--ac-card); color:var(--ac-muted); border-color:var(--ac-border); }
#season_scheduler_tabs > li.active > a,
#season_scheduler_tabs > li.active > a:hover {
	background:var(--ac-red); color:#fff;
	border-color:var(--ac-red); box-shadow:none;
}
.scheduler-tab-pane { padding-top:2px; }
.scheduler-preview-section {
	margin:0 0 18px; border:1px solid var(--ac-border); border-radius:7px;
	background:var(--ac-card); overflow:hidden;
}
.scheduler-preview-section h4 {
	margin:0; padding:12px 15px; color:var(--ac-muted); background:var(--ac-card);
	border-bottom:1px solid var(--ac-border);
}
.scheduler-preview-section .table { margin:0; }
.scheduler-preview-empty { padding:18px; }
#scheduler_preview_league_tabs { display:flex; flex-wrap:wrap; gap:7px; padding:10px 12px; border-bottom:1px solid var(--ac-border); background:var(--ac-card); }
#scheduler_preview_league_tabs button { border:1px solid var(--ac-border); border-radius:5px; padding:7px 10px; background:var(--ac-card); color:var(--ac-muted); font-weight:700; cursor:pointer; }
#scheduler_preview_league_tabs button.is-active { border-color:var(--ac-red); background:var(--ac-red); color:#fff; box-shadow:none; }
</style>
<p><a class="btn" href="?site=rmd-test-season-center">Test Season Center öffnen</a></p>
<form id="season_scheduler_form" <?= $standardPlanning?'data-schedule-form':'' ?> data-ac-confirmation-form action="<?php echo $_SERVER['PHP_SELF']; ?>" method="post" class="form-horizontal">
	<input type="hidden" name="show" value="generate">
	<?php if ($standardPlanning): ?><input type="hidden" name="admincenter_csrf" value="<?= acEsc($acCsrf) ?>"><?php endif ?>
	<input type="hidden" name="site" value="<?php echo $site; ?>">
	<input type="hidden" name="auto_scheduler_enabled_present" value="1">
	<fieldset>
		<legend><?php echo getMessage('season_scheduler_form_title'); ?></legend>
		<ul class="nav nav-tabs" id="season_scheduler_tabs" style="margin-top:18px;">
			<li class="active"><a href="#scheduler_tab_settings" data-scheduler-tab="settings">Einstellungen</a></li>
			<li><a href="#scheduler_tab_leagues" data-scheduler-tab="leagues">Liga-Starts</a></li>
			<li><a href="#scheduler_tab_preview" data-scheduler-tab="preview">Termin-Vorschau</a></li>
		</ul>
		<div id="scheduler_tab_settings" class="scheduler-tab-pane">
		<?php
		$seasonNameValue = seasonSchedulerAutomaticSeasonName($db);
		$roundsValue = isset($postValues['rounds']) ? (int) seasonSchedulerScalarValue($postValues['rounds']) : 2;
		$timeBreakValue = isset($postValues['timebreak']) ? (int) seasonSchedulerScalarValue($postValues['timebreak']) : 3;
		$timeBreakRoundsValue = isset($postValues['timebreak_rounds']) ? (int) seasonSchedulerScalarValue($postValues['timebreak_rounds']) : 0;
		$recommendationTeamCount = 0;
		if (count($selectedLeagueIds)) {
			foreach ($selectedLeagueIds as $recommendationLeagueId) {
				$recommendationTeamCount = max($recommendationTeamCount, (int) ($leagueTeamCounts[(int) $recommendationLeagueId] ?? 0));
			}
		} elseif (count($leagueTeamCounts)) {
			$recommendationTeamCount = max(array_map('intval', $leagueTeamCounts));
		}
		if ($recommendationTeamCount < 2) $recommendationTeamCount = 24;
		$recommendedCadence = class_exists('SeasonSchedulerService')
			? SeasonSchedulerService::recommendedCadenceForLeague($recommendationTeamCount, $roundsValue, $timeBreakValue)
			: array('cup_round_gap_days' => 33, 'international_interval_days' => 8);
		$cupTimeValue = seasonSchedulerScalarString($postValues['scheduler_cup_time'] ?? '20:00', '20:00') ?: '20:00';
		$clTimeValue = seasonSchedulerScalarString($postValues['scheduler_cl_time'] ?? getConfig('intcomp_cl_kickoff_time', '21:00'), '21:00') ?: '21:00';
		$elTimeValue = seasonSchedulerScalarString($postValues['scheduler_el_time'] ?? getConfig('intcomp_el_kickoff_time', '18:45'), '18:45') ?: '18:45';
		$finalTimeValue = seasonSchedulerScalarString($postValues['scheduler_finals_time'] ?? '20:45', '20:45') ?: '20:45';
		$cupRoundTimesValue = seasonSchedulerScalarString($postValues['scheduler_cup_round_times'] ?? ($standardPlanning?'':getConfig('national_cup_round_kickoff_times', '')));
		if ($standardPlanning) {
			$clTimeValue=$competitionTimes['international']['cl'][0];
			$elTimeValue=$competitionTimes['international']['el'][0];
		}
		$cupIntervalValue = isset($postValues['scheduler_cup_interval_days']) ? max(1, (int) seasonSchedulerScalarValue($postValues['scheduler_cup_interval_days'])) : (int) ($recommendedCadence['cup_round_gap_days'] ?? 33);
		$internationalIntervalValue = isset($postValues['scheduler_international_interval_days']) ? max(1, (int) seasonSchedulerScalarValue($postValues['scheduler_international_interval_days'])) : (int) ($recommendedCadence['international_interval_days'] ?? 8);
		$autoSchedulerEnabledChecked = !array_key_exists('auto_scheduler_enabled_present', $postValues)
			? true
			: (isset($postValues['auto_scheduler_enabled']) && seasonSchedulerScalarValue($postValues['auto_scheduler_enabled']) == '1');
		$generateReserveChecked = isset($postValues['scheduler_generate_reserve']) && seasonSchedulerScalarValue($postValues['scheduler_generate_reserve']) == '1';
		$generateYouthChecked = ($standardPlanning && !array_key_exists('scheduler_common_date',$postValues)) || isset($postValues['scheduler_generate_youth']) && seasonSchedulerScalarValue($postValues['scheduler_generate_youth']) == '1';
		$youthOverwriteChecked = isset($postValues['scheduler_youth_overwrite']) && seasonSchedulerScalarValue($postValues['scheduler_youth_overwrite']) == '1';

		$formFields = array();
		$formFields['seasonname'] = array('type' => 'text', 'value' => $seasonNameValue, 'required' => 'true', 'readonly' => 'readonly');
		$formFields['rounds'] = array('type' => 'number', 'value' => $roundsValue, 'required' => 'true');
		$formFields['timebreak'] = array('type' => 'number', 'value' => $timeBreakValue, 'required' => 'true');
		$formFields['timebreak_rounds'] = array('type' => 'number', 'value' => $timeBreakRoundsValue);
		foreach ($formFields as $fieldId => $fieldInfo) {
			echo FormBuilder::createFormGroup($i18n, $fieldId, $fieldInfo, $fieldInfo['value'], 'schedulegenerator_label_');
		}
		?>
		<?php if ($standardPlanning): ?>
			<p><label for="scheduler_common_date">Gemeinsames Startdatum</label>
				<input type="date" id="scheduler_common_date" name="scheduler_common_date" data-schedule-date
					value="<?= acEsc($commonScheduleDate) ?>"></p>
			<p>Europe/Berlin · <a href="?site=rmd-standard-times">Standard-Spielzeiten verwalten</a></p>
		<?php endif ?>
		<div class="alert alert-info"><strong>Automatischer Saisonzyklus:</strong> Dieser Lauf wird als <strong><?php echo escapeOutput($seasonNameValue); ?></strong> angelegt. Der Name wird aus den vorhandenen abgeschlossenen Saisonzyklen ermittelt.</div>
		<div class="alert alert-info"><strong>Abstandslogik:</strong> Liga-Abstand 3 bedeutet Spieltage am 14., 17., 20. usw. – der Wert ist der Kalenderabstand zwischen zwei Ligaspieltagen.</div>
		<div class="control-group">
			<label class="control-label" for="auto_scheduler_enabled">Wettbewerbe</label>
			<div class="controls">
				<label class="checkbox inline"><input type="checkbox" id="auto_scheduler_enabled" name="auto_scheduler_enabled" value="1" <?php echo $autoSchedulerEnabledChecked ? 'checked="checked"' : ''; ?>> <?= $standardPlanning?'Pokal und internationale Wettbewerbe mitplanen':'Gesamte Saison: Liga + Pokal + CL/EL/ECL + Final-Sequenz automatisch erzeugen' ?></label>
				<?php if ($standardPlanning): $newPlan=!array_key_exists('scheduler_common_date',$postValues); ?>
					<label class="checkbox"><input type="checkbox" name="scheduler_national" value="1" <?= $newPlan || isset($postValues['scheduler_national'])?'checked':'' ?>> Nationale Pokale</label>
					<label class="checkbox"><input type="checkbox" name="scheduler_international" value="1" <?= $newPlan || isset($postValues['scheduler_international'])?'checked':'' ?>> Internationale Wettbewerbe ab Saison 2</label>
				<?php endif ?>
			</div>
		</div>
		<div class="control-group">
			<label class="control-label" for="scheduler_generate_youth">Jugend einplanen</label>
			<div class="controls">
				<label class="checkbox inline"><input type="checkbox" id="scheduler_generate_youth" name="scheduler_generate_youth" value="1" <?php echo $generateYouthChecked ? 'checked="checked"' : ''; ?>> Jugend-Ligen im selben Land mit gleichem Rhythmus erzeugen</label>
                <label class="checkbox"><input type="checkbox" name="scheduler_youth_allow_partial" value="1" <?= !empty($postValues['scheduler_youth_allow_partial'])?'checked':'' ?>> Erstbesetzung unter Sollgröße bestätigen (mindestens zwei zugeordnete Mannschaften je Staffel)</label>
				<label class="checkbox inline" style="margin-left:12px;"><input type="checkbox" id="scheduler_youth_overwrite" name="scheduler_youth_overwrite" value="1" <?php echo $youthOverwriteChecked ? 'checked="checked"' : ''; ?>> vorhandenen Jugend-Spielplan überschreiben</label>
			</div>
		</div>
		<div class="control-group" <?= $standardPlanning?'hidden':'' ?>>
			<label class="control-label" for="scheduler_cup_time">Uhrzeit Pokal</label>
			<div class="controls"><input type="text" id="scheduler_cup_time" name="scheduler_cup_time" value="<?php echo escapeOutput($cupTimeValue); ?>" class="input-small" /></div>
		</div>
		<div class="control-group" <?= $standardPlanning?'hidden':'' ?>>
			<label class="control-label" for="scheduler_cl_time">Uhrzeit Champions League</label>
			<div class="controls"><input type="text" id="scheduler_cl_time" name="scheduler_cl_time" value="<?php echo escapeOutput($clTimeValue); ?>" class="input-small" /></div>
		</div>
		<div class="control-group" <?= $standardPlanning?'hidden':'' ?>>
			<label class="control-label" for="scheduler_el_time">Uhrzeit Europa League</label>
			<div class="controls"><input type="text" id="scheduler_el_time" name="scheduler_el_time" value="<?php echo escapeOutput($elTimeValue); ?>" class="input-small" /></div>
		</div>
		<div class="control-group" <?= $standardPlanning?'hidden':'' ?>>
			<label class="control-label" for="scheduler_finals_time">Uhrzeit nationales Pokalfinale</label>
			<div class="controls"><input type="text" id="scheduler_finals_time" name="scheduler_finals_time" value="<?php echo escapeOutput($finalTimeValue); ?>" class="input-small" /></div>
		</div>
		<div class="control-group">
			<label class="control-label" for="scheduler_cup_interval_days">Abstand Pokalrunden</label>
			<div class="controls"><input type="number" min="1" max="90" id="scheduler_cup_interval_days" name="scheduler_cup_interval_days" value="<?php echo (int) $cupIntervalValue; ?>" class="input-small" /> Tage</div>
		</div>
		<div class="control-group">
			<label class="control-label" for="scheduler_international_interval_days">Abstand international</label>
			<div class="controls"><input type="number" min="1" max="30" id="scheduler_international_interval_days" name="scheduler_international_interval_days" value="<?php echo (int) $internationalIntervalValue; ?>" class="input-small" /> Tage je Spieltag bzw. K.-o.-Termin</div>
		</div>
		<div class="control-group">
			<label class="control-label">Empfohlener Saisonrhythmus</label>
			<div class="controls">
				<div id="season_scheduler_cadence_recommendation" class="alert alert-info" style="max-width:760px;margin-bottom:8px;"></div>
				<button type="button" id="season_scheduler_apply_recommendation" class="btn btn-info">Empfohlene Abstände übernehmen</button>
				<p class="help-block">Die Empfehlung wird aus Teamzahl, Hin-/Rückrunde und Liga-Abstand berechnet. Sie verteilt Achtel-, Viertel- und Halbfinale über die Saison; die Finals bleiben nach dem letzten Ligaspieltag.</p>
				<div id="season_scheduler_cadence_matrix" style="max-width:760px;margin-top:12px;"></div>
			</div>
		</div>
		<div class="control-group">
			<label class="control-label" for="scheduler_cup_round_times">Anstoßzeiten je Pokalwettbewerb</label>
			<div class="controls"><textarea id="scheduler_cup_round_times" name="scheduler_cup_round_times" rows="3" style="width:min(100%,520px)"><?php echo escapeOutput($cupRoundTimesValue); ?></textarea>
			<p class="help-block">Je Wettbewerb und Runde: DFB-Pokal|Achtelfinale=20:45; FA Cup|Finale=18:30. Mit *=20:00 gilt die Zeit für alle Runden des jeweiligen Wettbewerbs.</p></div>
		</div>

		</div>
		<div id="scheduler_tab_preview" class="scheduler-tab-pane" style="display:none;">
		<div id="season_scheduler_plan_preview" class="well" style="display:none;margin-top:14px;">
			<h3 style="margin-top:0;">Termin-Vorschau</h3>
			<p class="muted" id="season_scheduler_plan_hint"></p>
			<div id="season_scheduler_plan_conflicts"></div>
			<div class="row-fluid">
				<div class="span12 scheduler-preview-section" id="scheduler_preview_league_wrap">
					<h4>Spielplan je ausgewählter Profiliga</h4>
					<div id="scheduler_preview_league_tabs" aria-label="Liga auswählen"></div>
					<table class="table table-condensed table-bordered" id="season_scheduler_preview_league"></table>
				</div>
				<div class="span12 scheduler-preview-section" id="scheduler_preview_cup_wrap">
					<h4>Nationaler Pokal</h4>
					<table class="table table-condensed table-bordered" id="season_scheduler_preview_cup"></table>
				</div>
				<div class="span12 scheduler-preview-section" id="scheduler_preview_int_wrap">
					<h4>International</h4>
					<div class="alert alert-info" style="margin-bottom:8px;">
						<strong>Format:</strong> <?php echo max(1, (int) getConfig('intcomp_league_phase_matchdays', 8)); ?> Spieltage in der Ligaphase.
						Der Wert „Abstand international“ bezeichnet Kalendertage zwischen den Terminen, nicht die Anzahl der Spieltage.<br>
						<strong>Dynamisches Format:</strong> Die Teilnehmerzahl kommt aus der abgeschlossenen Qualifikation. Bei 36 Teams erreichen Platz 1–16 das Achtelfinale; die übrigen 20 Teams scheiden nach der Ligaphase aus. Viertelfinale (8), Halbfinale (4), Finale (2) und Sieger bleiben unverändert.
						<?php if ((int) ($internationalQualificationProfile['season_id'] ?? 0) > 0) {
							$previewCounts = (array) ($internationalQualificationProfile['counts'] ?? array());
							echo '<br><strong>Aktuell qualifiziert:</strong> CL ' . (int) ($previewCounts['cl'] ?? 0) . ' · EL ' . (int) ($previewCounts['el'] ?? 0);
							if (SeasonSchedulerService::conferenceLeagueEnabled($db)) echo ' · ECL ' . (int) ($previewCounts['ecl'] ?? 0);
						} ?>
					</div>
					<table class="table table-condensed table-bordered" id="season_scheduler_preview_int"></table>
				</div>
				<div class="span12 scheduler-preview-section" id="scheduler_preview_overall_wrap">
					<h4>Chronologische Gesamtübersicht</h4>
					<p class="muted">Vorgesehene Wettbewerbstermine in chronologischer Reihenfolge.</p>
					<label>Zeitraum <select id="scheduler_preview_range">
						<option value="season">Saison</option><option value="day">Tag</option><option value="week">Woche ab Datum</option>
					</select></label>
					<label>Datum <input type="date" id="scheduler_preview_date"></label>
					<table class="table table-condensed table-bordered table-striped" id="season_scheduler_preview_overall"></table>
				</div>
			</div>
			<p class="help-block">Die Vorschau zeigt die geplanten Slots vor dem Speichern. Echte KO-Paarungen entstehen erst, wenn die vorherige Runde entschieden ist; deshalb wird hier die Struktur angezeigt.</p>
		</div>
		</div>

		<div id="scheduler_tab_leagues" class="scheduler-tab-pane" style="display:none;">
		<hr>
		<h3><?php echo getMessage('season_scheduler_league_times_title'); ?></h3>
		<p><?php echo getMessage('season_scheduler_league_times_help'); ?></p>
		<div class="control-group">
			<label class="control-label" for="prefill_base_start">Vorbelegung</label>
			<div class="controls">
				<?php if ($standardPlanning): ?><button type="button" class="btn" data-schedule-apply>Standard-Spielzeiten übernehmen</button> <button type="button" class="btn" data-schedule-reset>Standard-Spielzeiten wiederherstellen</button><?php endif ?>
				<span <?= $standardPlanning?'hidden':'' ?>><input type="datetime-local" id="prefill_base_start" value="" />
				<label class="inline" for="prefill_offset_minutes" style="margin-left:8px;">Offset (Min)</label>
				<input type="number" id="prefill_offset_minutes" value="30" min="0" step="5" class="input-small" />
				<button type="button" id="prefill_leagues_btn" class="btn btn-mini">Aus erster aktiver Liga fortsetzen</button>
				</span><button type="button" id="activate_all_leagues_btn" class="btn btn-mini">Alle Länder/Ligen aktivieren</button>
				<?php if ($standardPlanning && $storedPlan['previous']): ?>
					<button type="button" id="restore_previous_plan_btn" class="btn btn-mini">Letzte Saisonplanung übernehmen</button>
				<?php endif ?>
				<button type="button" id="restore_saved_values_btn" class="btn btn-mini">Letzte Eingaben laden</button>
				<span class="help-inline">Einzelne Startdaten und Uhrzeiten können hier angepasst werden.</span>
			</div>
		</div>
		<table class="table table-striped table-bordered">
			<thead>
				<tr>
					<th>Aktiv</th>
					<th>Liga</th>
					<th>Start (Datum + Uhrzeit)</th>
					<th>Jugend Start (optional)</th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ($leagues as $l) { ?>
				<tr>
					<td><input type="checkbox" name="league_ids[]" data-schedule-active value="<?php echo (int) $l['id']; ?>" data-team-count="<?php echo (int) ($leagueTeamCounts[(int) $l['id']] ?? 0); ?>" data-country="<?= acEsc(RmdCompetitionTimes::country($l['land'])) ?>" data-league-label="<?php echo escapeOutput((string) ($l['land'] ?? '') . ' · ' . (string) ($l['name'] ?? 'Liga')); ?>" <?php echo in_array((int) $l['id'], $selectedLeagueIds, true) ? 'checked="checked"' : ''; ?> /></td>
					<td><?php echo escapeOutput($l['land'] . ' - ' . $l['name']); ?></td>
					<td><?php if ($standardPlanning) { $field='league_start_'.(int) $l['id']; $fieldValue=seasonSchedulerScalarString($postValues[$field]??''); $fieldTime=$l['rmd_kickoff_time']??null; $fieldLabel=$l['name'].' · Start'; $fieldMode='datetime'; require __DIR__.'/../includes/rmd-schedule-field.php'; } else { ?><input type="datetime-local" name="league_start_<?php echo (int) $l['id']; ?>" value="<?php echo escapeOutput(seasonSchedulerScalarString($postValues['league_start_' . (int) $l['id']] ?? '')); ?>" /><?php } ?></td>
					<td><?php if ($standardPlanning) { $field='youth_start_'.(int) $l['id']; $fieldValue=seasonSchedulerScalarString($postValues[$field]??''); $fieldTime=$competitionTimes['youth'][RmdCompetitionTimes::country($l['land'])][0]??null; $fieldLabel=$l['name'].' · Jugendstart'; $fieldMode='datetime'; require __DIR__.'/../includes/rmd-schedule-field.php'; } else { ?><input type="datetime-local" name="youth_start_<?php echo (int) $l['id']; ?>" value="<?php echo escapeOutput(seasonSchedulerScalarString($postValues['youth_start_' . (int) $l['id']] ?? '')); ?>" /><?php } ?></td>
				</tr>
			<?php } ?>
			</tbody>
		</table>
		<hr>
		<h3>Reserveligen · international</h3>
		<p>Reserveligen sind unabhängig von Ländern und Profiligen. Teilnehmer werden ausschließlich über ihre Reserveliga-Zuordnung eingeplant.</p>
		<p><a class="btn btn-info" href="index.php?site=federations">Reserveligen verwalten / neue Reserveliga anlegen</a></p>
		<div class="control-group">
			<label class="control-label" for="prefill_reserve_start">Reserve-Vorbelegung</label>
			<div class="controls"><input type="datetime-local" id="prefill_reserve_start" value="" /> <label class="inline" for="prefill_reserve_offset" style="margin-left:8px;">Offset (Min)</label> <input type="number" id="prefill_reserve_offset" value="30" min="0" step="5" class="input-small" /> <button type="button" id="prefill_reserve_btn" class="btn btn-mini">Reserveligen takten</button></div>
		</div>
		<table class="table table-striped table-bordered"><thead><tr><th>Aktiv</th><th>Reserveliga</th><th>Teams</th><th>Start (Datum + Uhrzeit)</th></tr></thead><tbody>
		<?php foreach ($reserveLeagues as $rl) { $rid = (int) $rl['id']; ?>
		<tr><td><input type="checkbox" name="reserve_league_ids[]" data-schedule-active value="<?php echo $rid; ?>" <?php echo in_array($rid, $selectedReserveLeagueIds, true) ? 'checked="checked"' : ''; ?> /></td><td>International · <?php echo escapeOutput($rl['name']); ?></td><td><?php echo (int) ($reserveTeamCounts[$rid] ?? 0); ?></td><td><?php if ($standardPlanning) { $field='reserve_league_start_'.$rid; $fieldValue=seasonSchedulerScalarString($postValues[$field]??''); $fieldTime=$rl['rmd_kickoff_time']??RmdCompetitionTimes::leagueTime($db,$rid); $fieldLabel=$rl['name'].' · Start'; $fieldMode='datetime'; require __DIR__.'/../includes/rmd-schedule-field.php'; } else { ?><input type="datetime-local" name="reserve_league_start_<?php echo $rid; ?>" value="<?php echo escapeOutput(seasonSchedulerScalarString($postValues['reserve_league_start_' . $rid] ?? '')); ?>" /><?php } ?></td></tr>
		<?php } ?></tbody></table>
		</div>
	</fieldset>
	<div class="form-actions">
		<?php if ($standardPlanning): ?>
			<button class="btn btn-secondary" name="scheduler_save" value="1" type="submit">Saisonplanung speichern</button>
			<button class="btn btn-primary" type="submit">Saison erstellen</button>
		<?php else: ?><input type="submit" class="btn btn-primary" value="<?php echo getMessage('season_scheduler_submit'); ?>"><?php endif ?>
	</div>
</form>

<hr>
<?php if (!$standardPlanning): ?><h3>Default-Anstoßzeiten pro Land (optional)</h3>
<form action="<?php echo $_SERVER['PHP_SELF']; ?>" method="post" class="form-inline">
	<input type="hidden" name="site" value="<?php echo $site; ?>">
	<input type="text" name="country_kickoff_templates" style="width:min(100%,500px)" value="<?php echo escapeOutput($countryTemplateCfg); ?>" />
	<button type="submit" name="save_scheduler_templates" value="1" class="btn btn-default">Speichern</button>
	<p class="help-block">Format: DE=18:00;EN=20:00;ES=21:00 (wird genutzt, wenn Liga-Start leer bleibt)</p>
</form><?php endif ?>

<hr>
<h3>Scheduler-Status (letzte 15 Saisons)</h3>
<table class="table table-striped table-bordered">
	<thead><tr><th>Saison</th><th>Liga</th><th>Ligaspiele</th><th>Pokalspiele</th><th>Kollisionen</th></tr></thead>
	<tbody>
	<?php
	$sres = $db->querySelect('S.id,S.name,L.land,L.name AS league_name', 'saison AS S INNER JOIN liga AS L ON L.id = S.liga_id', '1=1 ORDER BY S.id DESC', array(), 15);
	while ($s = $sres->fetch_array()) {
		$sid = (int) ($s['id'] ?? 0);
		$rl = $db->querySelect('COUNT(*) AS hits', 'spiel', "saison_id = %d AND spieltyp = 'Ligaspiel'", array($sid), 1);
		$lrow = $rl->fetch_array(); $rl->free();
		$rc = $db->querySelect('COUNT(*) AS hits', 'spiel', "saison_id = %d AND spieltyp = 'Pokalspiel'", array($sid), 1);
		$crow = $rc->fetch_array(); $rc->free();
		$sqlc = "SELECT COUNT(*) AS hits
			FROM spiel A INNER JOIN spiel B
			ON A.saison_id = B.saison_id AND A.id < B.id AND A.datum = B.datum
			AND (A.home_verein = B.home_verein OR A.home_verein = B.gast_verein OR A.gast_verein = B.home_verein OR A.gast_verein = B.gast_verein)
			WHERE A.saison_id = " . $sid;
		$rcol = @$db->connection->query($sqlc);
		$col = $rcol ? $rcol->fetch_assoc() : null;
		if ($rcol) $rcol->free();
		echo '<tr>';
		echo '<td>' . escapeOutput((string) ($s['name'] ?? '')) . '</td>';
		echo '<td>' . escapeOutput((string) ($s['land'] ?? '') . ' - ' . (string) ($s['league_name'] ?? '')) . '</td>';
		echo '<td>' . (int) ($lrow['hits'] ?? 0) . '</td>';
		echo '<td>' . (int) ($crow['hits'] ?? 0) . '</td>';
		echo '<td>' . (int) ($col['hits'] ?? 0) . '</td>';
		echo '</tr>';
	}
	$sres->free();
	?>
	</tbody>
</table>

<?php if ($standardPlanning): ?><script src="js/rmd-schedule-times.js?v=20261214" defer></script><?php endif ?>
<script type="text/javascript">
(function() {
	const previous=<?= json_encode($storedPlan['previous'],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
	document.getElementById('restore_previous_plan_btn')?.addEventListener('click',()=>{
		const form=document.getElementById('season_scheduler_form');
		for (const input of form.elements) {
			if (['league_ids[]','reserve_league_ids[]'].includes(input.name)) {
				input.checked=(previous[input.name.slice(0,-2)]||[]).some(id=>String(id)===input.value);
			} else if (input.type==='checkbox' && (input.name.startsWith('scheduler_') || input.name==='auto_scheduler_enabled')) {
				input.checked=Object.hasOwn(previous,input.name);
			} else if (input.type!=='hidden' && Object.hasOwn(previous,input.name)) {
				input.value=previous[input.name];
			} else if (input.matches('[data-schedule-field]')) {
				input.value='';
			}
		}
		form.dispatchEvent(new CustomEvent('rmd-schedule-restore',{detail:JSON.parse(previous.scheduler_inherited||'{}')}));
	});
	var btn = document.getElementById('prefill_leagues_btn');
	var activateBtn = document.getElementById('activate_all_leagues_btn');
	if (!btn) return;
	var forceBlur = function(input) {
		if (!input || typeof input.blur !== 'function') return;
		window.setTimeout(function() {
			try { input.blur(); } catch (e) {}
		}, 0);
	};

	var toLocalInputValue = function(date) {
		var pad = function(n) { return (n < 10 ? '0' : '') + n; };
		return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate())
			+ 'T' + pad(date.getHours()) + ':' + pad(date.getMinutes());
	};

	btn.addEventListener('click', function() {
		var baseInput = document.getElementById('prefill_base_start');
		var offsetInput = document.getElementById('prefill_offset_minutes');
		var baseValue = baseInput ? String(baseInput.value || '').trim() : '';
		var offsetMin = parseInt(offsetInput ? offsetInput.value : '0', 10);
		if (isNaN(offsetMin) || offsetMin < 0) offsetMin = 0;

		var tableRows = document.querySelectorAll('input[type="checkbox"][name="league_ids[]"]');
		var selectedRows = [];
		for (var r = 0; r < tableRows.length; r++) {
			if (!tableRows[r].checked) continue;
			var tr = tableRows[r].closest ? tableRows[r].closest('tr') : null;
			var startInput = tr ? tr.querySelector('input[type="datetime-local"][name^="league_start_"]') : null;
			if (startInput) selectedRows.push(startInput);
		}
		if (!selectedRows.length) {
			alert('Bitte zuerst mindestens eine Liga aktivieren.');
			return;
		}
		if (!baseValue) {
			for (var b = 0; b < selectedRows.length; b++) {
				baseValue = String(selectedRows[b].value || '').trim();
				if (baseValue) break;
			}
		}
		if (!baseValue) {
			alert('Bitte bei der ersten aktiven Liga eine Startzeit setzen oder oben eine Basiszeit waehlen.');
			return;
		}

		var baseDate = new Date(baseValue);
		if (isNaN(baseDate.getTime())) {
			alert('Bitte gueltiges Basis-Datum/Uhrzeit waehlen.');
			return;
		}

		for (var i = 0; i < selectedRows.length; i++) {
			var input = selectedRows[i];
			var dt = new Date(baseDate.getTime() + (offsetMin * i * 60000));
			input.value = toLocalInputValue(dt);
			forceBlur(input);
		}
		if (baseInput) {
			baseInput.value = toLocalInputValue(baseDate);
			forceBlur(baseInput);
		}
		saveFormState();
	});

	if (activateBtn) {
		activateBtn.addEventListener('click', function() {
			var checks = document.querySelectorAll('input[type="checkbox"][name="league_ids[]"]');
			for (var i = 0; i < checks.length; i++) {
				checks[i].checked = true;
				checks[i].dispatchEvent(new Event('change',{bubbles:true}));
			}
			saveFormState();
			updateSchedulePreview();
		});
	}

	var form = document.getElementById('season_scheduler_form');
	var storageKey = 'season_scheduler_form_values';

	var saveFormState = function() {
		if (!form || !window.localStorage) return;
		var values = {};
		var inputs = form.querySelectorAll('input[name],textarea[name],select[name]');
		for (var i = 0; i < inputs.length; i++) {
			var input = inputs[i];
			if (!input.name || input.name==='admincenter_csrf') continue;
			if (input.type === 'checkbox') {
				if (!values[input.name]) {
					values[input.name] = [];
				}
				if (input.checked) {
					values[input.name].push(input.value);
				}
			} else {
				values[input.name] = input.value;
			}
		}
		try {
			window.localStorage.setItem(storageKey, JSON.stringify(values));
		} catch (e) {
			console.error('localStorage.setItem failed:', e);
		}
	};

	var restoreFormState = function(force) {
		if (!form || !window.localStorage) return;
		var raw = window.localStorage.getItem(storageKey);
		if (!raw) return;
		var values;
		try {
			values = JSON.parse(raw);
		} catch (e) {
			console.error('JSON.parse failed:', e);
			return;
		}
		var inputs = form.querySelectorAll('input[name],textarea[name],select[name]');
		for (var i = 0; i < inputs.length; i++) {
			var input = inputs[i];
			var name = input.name;
			if (!name || name==='admincenter_csrf' || !(name in values)) continue;
			
			if (input.type === 'checkbox') {
				var savedValue = values[name];
				if (Array.isArray(savedValue)) {
					input.checked = savedValue.indexOf(input.value) !== -1;
				} else {
					input.checked = !!savedValue;
				}
			} else {
				input.value = String(values[name] || '');
			}
		}
	};

	var restoreBtn = document.getElementById('restore_saved_values_btn');
	if (restoreBtn) {
		restoreBtn.addEventListener('click', function() {
			restoreFormState(true);
			const provenance=form.querySelector('[name=scheduler_inherited]');
			form.dispatchEvent(new CustomEvent('rmd-schedule-restore',{detail:JSON.parse(provenance?.value||'{}')}));
			updateSchedulePreview();
		});
	}

	var inputs = form ? form.querySelectorAll('input[name],textarea[name],select[name]') : [];
	for (var i = 0; i < inputs.length; i++) {
		inputs[i].addEventListener('change', saveFormState);
		inputs[i].addEventListener('input', saveFormState);
	}

	var pad2 = function(n) {
		n = parseInt(n, 10);
		return (n < 10 ? '0' : '') + n;
	};

	var parseHm = function(value, fallback) {
		value = String(value || '').trim();
		var m = value.match(/^([01]?\d|2[0-3]):([0-5]\d)$/);
		if (!m) {
			m = String(fallback || '20:00').match(/^([01]?\d|2[0-3]):([0-5]\d)$/);
		}
		return { h: parseInt(m[1], 10), m: parseInt(m[2], 10) };
	};

	var withTime = function(date, hm) {
		var copy = new Date(date.getTime());
		copy.setHours(hm.h, hm.m, 0, 0);
		return copy;
	};

	var formatHm = function(hm) {
		return pad2(hm.h) + ':' + pad2(hm.m);
	};

	var addDays = function(date, days) {
		var copy = new Date(date.getTime());
		copy.setDate(copy.getDate() + parseInt(days, 10));
		return copy;
	};

	var dayKey = function(date) {
		return date.getFullYear() + '-' + pad2(date.getMonth() + 1) + '-' + pad2(date.getDate());
	};

	var formatDateTime = function(date) {
		return pad2(date.getDate()) + '.' + pad2(date.getMonth() + 1) + '.' + date.getFullYear() + ', ' + pad2(date.getHours()) + ':' + pad2(date.getMinutes());
	};

	var leagueMatchdayCount = function(teamCount, rounds) {
		teamCount = Math.max(2, parseInt(teamCount || 2, 10));
		rounds = Math.max(1, Math.min(10, parseInt(rounds || 2, 10)));
		return ((teamCount % 2 === 0) ? (teamCount - 1) : teamCount) * rounds;
	};

	var recommendedCadence = function(teamCount, rounds, leagueGap) {
		teamCount = Math.max(2, parseInt(teamCount || 24, 10));
		rounds = Math.max(1, Math.min(10, parseInt(rounds || 2, 10)));
		leagueGap = Math.max(1, Math.min(50, parseInt(leagueGap || 3, 10)));
		var leagueMatchdays = leagueMatchdayCount(teamCount, rounds);
		var leagueSpanDays = Math.max(0, (leagueMatchdays - 1) * leagueGap);
		var cupGap = Math.floor(Math.max(1, leagueSpanDays - leagueGap) / 4);
		cupGap = Math.max(leagueGap * 2, Math.min(90, cupGap));
		var internationalGap = Math.floor(Math.max(1, leagueSpanDays - (2 * leagueGap)) / 15);
		internationalGap = Math.max(leagueGap + 1, Math.min(30, internationalGap));
		return {
			teamCount: teamCount,
			leagueMatchdays: leagueMatchdays,
			leagueSpanDays: leagueSpanDays,
			leagueGap: leagueGap,
			cupGap: cupGap,
			internationalGap: internationalGap
		};
	};

	var getLargestActiveLeagueTeamCount = function() {
		var checks = form ? form.querySelectorAll('input[type="checkbox"][name="league_ids[]"]') : [];
		var largest = 0;
		for (var i = 0; i < checks.length; i++) {
			if (!checks[i].checked) continue;
			largest = Math.max(largest, parseInt(checks[i].getAttribute('data-team-count') || '0', 10));
		}
		return largest >= 2 ? largest : 24;
	};

	var updateCadenceRecommendation = function() {
		if (!form) return null;
		var rounds = Math.max(1, Math.min(10, parseInt((form.querySelector('input[name="rounds"]') || {}).value || '2', 10)));
		var leagueGap = Math.max(1, parseInt((form.querySelector('input[name="timebreak"]') || {}).value || '3', 10));
		var rec = recommendedCadence(getLargestActiveLeagueTeamCount(), rounds, leagueGap);
		var target = document.getElementById('season_scheduler_cadence_recommendation');
		if (target) {
			target.innerHTML = '<strong>Empfehlung für ' + rec.teamCount + ' Teams und ' + rec.leagueMatchdays + ' Ligaspieltage:</strong> '
				+ 'Liga alle <strong>' + rec.leagueGap + '</strong> Tage · Pokalrunden alle <strong>' + rec.cupGap + '</strong> Tage · international alle <strong>' + rec.internationalGap + '</strong> Tage.';
		}
		var matrix = document.getElementById('season_scheduler_cadence_matrix');
		if (matrix) {
			var sizes = [6, 10, 12, 16, 18, 20, 24];
			if (sizes.indexOf(rec.teamCount) < 0) sizes.push(rec.teamCount);
			sizes.sort(function(a,b){ return a-b; });
			var html = '<table class="table table-condensed table-bordered"><thead><tr><th>Teams</th><th>Ligaspieltage</th><th>Liga</th><th>Pokal</th><th>International</th></tr></thead><tbody>';
			for (var s = 0; s < sizes.length; s++) {
				var row = recommendedCadence(sizes[s], rounds, leagueGap);
				html += '<tr' + (sizes[s] === rec.teamCount ? ' class="info"' : '') + '><td>' + sizes[s] + '</td><td>' + row.leagueMatchdays + '</td><td>' + row.leagueGap + ' Tage</td><td>' + row.cupGap + ' Tage</td><td>' + row.internationalGap + ' Tage</td></tr>';
			}
			html += '</tbody></table>';
			matrix.innerHTML = html;
		}
		return rec;
	};

	var setPreviewTable = function(table, rows) {
		if (!table) return;
		var html = '<thead><tr><th>Termin</th><th>Slot</th></tr></thead><tbody>';
		for (var i = 0; i < rows.length; i++) {
            const label=document.createElement('span');
            label.textContent=rows[i].label;
			html += '<tr><td>' + (rows[i].displayDate || formatDateTime(rows[i].date)) + '</td><td>' + label.innerHTML + (rows[i].shifted ? ' <span class="label label-info">automatisch verschoben</span>' : '') + '</td></tr>';
		}
		html += '</tbody>';
		table.innerHTML = html;
	};

	var getFirstActiveLeagueStart = function() {
		if (!form) return null;
		var checks = form.querySelectorAll('input[type="checkbox"][name="league_ids[]"]');
		for (var i = 0; i < checks.length; i++) {
			if (!checks[i].checked) continue;
			var input = form.querySelector('input[name="league_start_' + checks[i].value + '"]');
			if (!input || !input.value) continue;
			var dt = new Date(input.value);
			if (!isNaN(dt.getTime())) {
				return { date: dt, teamCount: Math.max(2, parseInt(checks[i].getAttribute('data-team-count') || '6', 10)) };
			}
		}
		var prefill = document.getElementById('prefill_base_start');
		if (prefill && prefill.value) {
			var prefillDate = new Date(prefill.value);
			if (!isNaN(prefillDate.getTime())) {
				var firstChecked = form.querySelector('input[type="checkbox"][name="league_ids[]"]:checked');
				return { date: prefillDate, teamCount: Math.max(2, parseInt(firstChecked ? (firstChecked.getAttribute('data-team-count') || '6') : '6', 10)) };
			}
		}
		return null;
	};

	var activeLeaguePreviewId = null;
	var getActiveLeaguePreviews = function() {
		if (!form) return [];
		var checks = form.querySelectorAll('input[type="checkbox"][name="league_ids[]"]:checked');
		var prefill = document.getElementById('prefill_base_start');
		var fallbackDate = prefill && prefill.value ? new Date(prefill.value) : null;
		var entries = [];
		for (var i = 0; i < checks.length; i++) {
			var check = checks[i], input = form.querySelector('input[name="league_start_' + check.value + '"]');
			var date = input && input.value ? new Date(input.value) : fallbackDate;
			if (!date || isNaN(date.getTime())) continue;
			entries.push({
				id: String(check.value),
				label: check.getAttribute('data-league-label') || ('Liga ' + check.value),
				country: check.dataset.country || '',
				teamCount: Math.max(2, parseInt(check.getAttribute('data-team-count') || '2', 10)),
				date: date
			});
		}
		return entries;
	};

	var renderLeaguePreviewTabs = function(entries, rowsByLeague) {
		var tabs = document.getElementById('scheduler_preview_league_tabs');
		var table = document.getElementById('season_scheduler_preview_league');
		if (!tabs || !table) return;
		tabs.innerHTML = '';
		if (!entries.length) { setPreviewTable(table, []); return; }
		if (!activeLeaguePreviewId || !rowsByLeague[activeLeaguePreviewId]) activeLeaguePreviewId = entries[0].id;
		var show = function(id) {
			activeLeaguePreviewId = id;
			setPreviewTable(table, rowsByLeague[id] || []);
			var buttons = tabs.querySelectorAll('button');
			for (var b = 0; b < buttons.length; b++) buttons[b].className = buttons[b].getAttribute('data-league-id') === id ? 'is-active' : '';
		};
		for (var i = 0; i < entries.length; i++) {
			(function(entry) {
				var button = document.createElement('button');
				button.type = 'button'; button.setAttribute('data-league-id', entry.id);
				button.textContent = entry.label + ' · ' + entry.teamCount + ' Teams';
				button.addEventListener('click', function() { show(entry.id); });
				tabs.appendChild(button);
			})(entries[i]);
		}
		show(activeLeaguePreviewId);
	};

	let sharedPreviewDelay, sharedPreviewRequest=0;
	var updateSchedulePreview = function() {
		var box = document.getElementById('season_scheduler_plan_preview');
		if (!box || !form) return;
		var activeLeagues = getActiveLeaguePreviews();
		var base = activeLeagues.length ? activeLeagues[0] : null;
		if (!base) {
			box.style.display = '';
			var hintMissing = document.getElementById('season_scheduler_plan_hint');
			if (hintMissing) hintMissing.innerHTML = 'Bitte im Tab <strong>Liga-Starts</strong> mindestens eine Liga aktivieren und eine Startzeit eintragen oder das Feld <strong>Vorbelegung</strong> setzen.';
			var conflictsMissing = document.getElementById('season_scheduler_plan_conflicts');
			if (conflictsMissing) conflictsMissing.innerHTML = '<div class="alert alert-info">Sobald eine Startzeit gesetzt ist, werden hier sämtliche Spieltage und Runden mit Datum angezeigt.</div>';
			setPreviewTable(document.getElementById('season_scheduler_preview_league'), []);
			var emptyLeagueTabs = document.getElementById('scheduler_preview_league_tabs');
			if (emptyLeagueTabs) emptyLeagueTabs.innerHTML = '';
			setPreviewTable(document.getElementById('season_scheduler_preview_cup'), []);
			setPreviewTable(document.getElementById('season_scheduler_preview_int'), []);
			var emptyIntWrap = document.getElementById('scheduler_preview_int_wrap');
			if (emptyIntWrap) emptyIntWrap.style.display = '';
			setPreviewTable(document.getElementById('season_scheduler_preview_overall'), []);
			return;
		}
        if (<?= $standardPlanning?'true':'false' ?>) {
            clearTimeout(sharedPreviewDelay);
            const request=++sharedPreviewRequest;
            box.style.display='';
            sharedPreviewDelay=setTimeout(async()=>{
                const result=document.getElementById('season_scheduler_plan_conflicts');
                const hint=document.getElementById('season_scheduler_plan_hint');
                const body=new FormData(form);
                body.set('scheduler_preview_only','1');
                try {
                    const response=await fetch(form.action,{method:'POST',body});
                    const doc=new DOMParser().parseFromString(await response.text(),'text/html');
                    if (request!==sharedPreviewRequest) return;
                    const data=JSON.parse(doc.getElementById('rmd-shared-calendar-preview')?.textContent||'{}');
                    if (!data.calendar?.length) throw new Error(data.errors?.join(' ')||'Terminplanung konnte nicht berechnet werden.');
                    const berlin=new Intl.DateTimeFormat('de-DE',{timeZone:'Europe/Berlin',dateStyle:'short',timeStyle:'short'});
                    const rows=data.calendar.filter(entry=>entry.at>0).map(entry=>({
                        date:new Date(entry.at*1000),shifted:!!entry.original_at,
                        displayDate:berlin.format(new Date(entry.at*1000)),
                        label:entry.competition+' · '+entry.round+(entry.event?' · '+entry.event:'')
                            +(entry.original_at?' · ursprünglich '+berlin.format(new Date(entry.original_at*1000)):'')
                            +(entry.reason?' · '+entry.reason:''),
                        entry
                    })).sort((a,b)=>a.date-b.date);
                    const byLeague={};
                    for (const row of rows.filter(row=>row.entry.calendar_key?.startsWith('l'))) {
                        (byLeague[row.entry.calendar_key.slice(1)]??=[]).push(row);
                    }
                    renderLeaguePreviewTabs(activeLeagues,byLeague);
                    setPreviewTable(document.getElementById('season_scheduler_preview_cup'),rows.filter(row=>row.entry.type==='cups'));
                    const intl=rows.filter(row=>row.entry.type==='international');
                    document.getElementById('scheduler_preview_int_wrap').style.display=intl.length?'':'none';
                    setPreviewTable(document.getElementById('season_scheduler_preview_int'),intl);
                    const range=document.getElementById('scheduler_preview_range').value;
                    const dateInput=document.getElementById('scheduler_preview_date').value;
                    const dateKey=date=>new Intl.DateTimeFormat('sv-SE',{timeZone:'Europe/Berlin'}).format(date);
                    const selectedDate=dateInput?new Date(dateInput+'T12:00:00'):rows[0].date;
                    const endDate=addDays(selectedDate,range==='week'?7:1);
                    const visible=range==='season'?rows:rows.filter(row=>dateKey(row.date)>=dateKey(selectedDate)&&dateKey(row.date)<dateKey(endDate));
                    setPreviewTable(document.getElementById('season_scheduler_preview_overall'),visible);
                    hint.textContent='Gemeinsame Termin-Slots für die ausgewählten Wettbewerbe.';
                    result.textContent=rows.filter(row=>row.shifted).length+' verlegte Ligaspieltage.';
                } catch (error) {
                    if (request===sharedPreviewRequest) {
                        result.textContent=error.message;
                        renderLeaguePreviewTabs([], {});
                        for (const id of ['cup','int','overall']) setPreviewTable(document.getElementById('season_scheduler_preview_'+id),[]);
                    }
                }
            },250);
            return;
        }
		var start = base.date;
		var teamCount = Math.max(2, parseInt(base.teamCount || 6, 10));
		box.style.display = '';
		var rounds = Math.max(1, Math.min(10, parseInt((form.querySelector('input[name="rounds"]') || {}).value || '2', 10)));
		var leagueGap = Math.max(1, parseInt((form.querySelector('input[name="timebreak"]') || {}).value || '3', 10));
		var roundPause = Math.max(0, parseInt((form.querySelector('input[name="timebreak_rounds"]') || {}).value || '0', 10));
		var cupGap = Math.max(1, parseInt((form.querySelector('input[name="scheduler_cup_interval_days"]') || {}).value || String(leagueGap), 10));
		var intGap = Math.max(1, parseInt((form.querySelector('input[name="scheduler_international_interval_days"]') || {}).value || String(leagueGap), 10));
		var cupHm = parseHm((document.getElementById('scheduler_cup_time') || {}).value, '20:00');
		var clHm = parseHm((document.getElementById('scheduler_cl_time') || {}).value, '21:00');
		var elHm = parseHm((document.getElementById('scheduler_el_time') || {}).value, '18:45');
		var finalHm = parseHm((document.getElementById('scheduler_finals_time') || {}).value, '20:45');
		var leagueRowsByLeague = {}, leagueDays = {}, leagueMatchdays = 0, leagueEnd = new Date(start.getTime());
		for (var al = 0; al < activeLeagues.length; al++) {
			var activeLeague = activeLeagues[al];
			var perRound = Math.max(1, leagueMatchdayCount(activeLeague.teamCount, 1));
			var count = Math.max(1, leagueMatchdayCount(activeLeague.teamCount, rounds));
			var rows = [];
			for (var i = 0; i < count; i++) {
				var pauseBlocks = Math.floor(i / perRound);
				rows.push({ label: 'Spieltag ' + (i + 1), date: addDays(activeLeague.date, (i * leagueGap) + (pauseBlocks * roundPause)) });
				leagueDays[dayKey(rows[rows.length - 1].date)] = true;
			}
			leagueRowsByLeague[activeLeague.id] = rows;
			leagueMatchdays = Math.max(leagueMatchdays, count);
			if (rows.length && rows[rows.length - 1].date > leagueEnd) leagueEnd = rows[rows.length - 1].date;
		}
		var leagueRows = leagueRowsByLeague[base.id] || [];
		var occupiedCompetitionDays = {};
		var reserveFreeDay = function(nominal) {
			var resolved = new Date(nominal.getTime()), shifted = false, guard = 0;
			while ((leagueDays[dayKey(resolved)] || occupiedCompetitionDays[dayKey(resolved)]) && guard++ < 3650) {
				resolved = addDays(resolved, 1); shifted = true;
			}
			if (guard >= 3650) return { date: null, shifted: shifted };
			occupiedCompetitionDays[dayKey(resolved)] = true;
			return { date: resolved, shifted: shifted };
		};
		var cupRows = [], intRows = [], planned = [];
		var cupLabels = ['1. Runde', 'Achtelfinale', 'Viertelfinale', 'Halbfinale'];
		for (var c = 0; c < cupLabels.length; c++) planned.push({ kind:'cup', label:cupLabels[c], nominal:addDays(start, leagueGap + c * cupGap) });
		var seasonNumberMatch = <?php echo json_encode($seasonNameValue); ?>.match(/(\d+)$/);
		var internationalAvailable = !!seasonNumberMatch && parseInt(seasonNumberMatch[1], 10) >= <?= max(2,(int)getConfig('intcomp_start_season_seq',2)) ?>;
		if (internationalAvailable) {
			var intLabels = [];
			var internationalLeaguePhaseMatchdays = <?php echo max(1, (int) getConfig('intcomp_league_phase_matchdays', 8)); ?>;
			for (var md = 1; md <= internationalLeaguePhaseMatchdays; md++) intLabels.push('Ligaphase Spieltag ' + md);
			intLabels = intLabels.concat(['Achtelfinale (Hin)','Achtelfinale (Rueck)','Viertelfinale (Hin)','Viertelfinale (Rueck)','Halbfinale (Hin)','Halbfinale (Rueck)']);
			for (var ii = 0; ii < intLabels.length; ii++) planned.push({ kind:'int', label:intLabels[ii], nominal:addDays(start, (2 * leagueGap) + ii * intGap) });
		}
		planned.sort(function(a,b){ var d=a.nominal-b.nominal; return d || (a.kind === 'cup' ? -1 : 1); });
		var unresolved = 0, shiftedCount = 0, outsideLeagueCount = 0;
		var lastActual = { cup: null, int: null };
		for (var p = 0; p < planned.length; p++) {
			var earliest = new Date(planned[p].nominal.getTime());
			var ownGap = planned[p].kind === 'cup' ? cupGap : intGap;
			if (lastActual[planned[p].kind]) {
				var nextAllowed = addDays(lastActual[planned[p].kind], ownGap);
				if (nextAllowed > earliest) earliest = nextAllowed;
			}
			var reserved = reserveFreeDay(earliest);
			if (!reserved.date) { unresolved++; continue; }
			lastActual[planned[p].kind] = new Date(reserved.date.getTime());
			var wasShifted = dayKey(reserved.date) !== dayKey(planned[p].nominal);
			if (wasShifted) shiftedCount++;
			if (reserved.date > leagueEnd) outsideLeagueCount++;
			if (planned[p].kind === 'cup') {
				cupRows.push({label:planned[p].label, date:withTime(reserved.date,cupHm), shifted:wasShifted});
			} else {
				intRows.push({label:planned[p].label + ' · EL ' + formatHm(elHm) + ' / CL ' + formatHm(clHm), date:withTime(reserved.date,elHm), shifted:wasShifted});
			}
		}
		cupRows.sort(function(a,b){return a.date-b.date;}); intRows.sort(function(a,b){return a.date-b.date;});
		var finalBase = new Date(leagueEnd.getTime());
		if (lastActual.cup && lastActual.cup > finalBase) finalBase = new Date(lastActual.cup.getTime());
		if (lastActual.int && lastActual.int > finalBase) finalBase = new Date(lastActual.int.getTime());
		cupRows.push({label:'Finale', date:withTime(addDays(finalBase, leagueGap), finalHm)});
		if (internationalAvailable) {
			intRows.push({label:'Europa-League-Finale', date:withTime(addDays(finalBase, 2 * leagueGap), elHm)});
			intRows.push({label:'Champions-League-Finale', date:withTime(addDays(finalBase, 3 * leagueGap), clHm)});
		}

		renderLeaguePreviewTabs(activeLeagues, leagueRowsByLeague);
		setPreviewTable(document.getElementById('season_scheduler_preview_cup'), cupRows);
		setPreviewTable(document.getElementById('season_scheduler_preview_int'), intRows);
		var intWrap = document.getElementById('scheduler_preview_int_wrap');
		if (intWrap) intWrap.style.display = internationalAvailable ? '' : 'none';
		var overallRows = [];
		for (var ol = 0; ol < activeLeagues.length; ol++) {
			var overallLeague = activeLeagues[ol], overallLeagueRows = leagueRowsByLeague[overallLeague.id] || [];
			for (var om = 0; om < overallLeagueRows.length; om++) overallRows.push({date:overallLeagueRows[om].date,label:overallLeague.label + ' · ' + overallLeagueRows[om].label,shifted:false});
		}
		for (var oc = 0; oc < cupRows.length; oc++) overallRows.push({date:cupRows[oc].date,label:'Nationaler Pokal · ' + cupRows[oc].label,shifted:cupRows[oc].shifted});
		if (internationalAvailable) for (var oi = 0; oi < intRows.length; oi++) overallRows.push({date:intRows[oi].date,label:'International · ' + intRows[oi].label,shifted:intRows[oi].shifted});
		overallRows.sort(function(a,b){ return a.date - b.date; });

		overallRows.sort((a,b)=>a.date-b.date);
		const range=document.getElementById('scheduler_preview_range');
		const from=document.getElementById('scheduler_preview_date');
		let visibleRows=overallRows;
		if (range && from?.value && range.value!=='season') {
			const first=new Date(from.value+'T00:00');
			const last=addDays(first,range.value==='week'?7:1);
			visibleRows=overallRows.filter(row=>row.date>=first && row.date<last);
		}
		setPreviewTable(document.getElementById('season_scheduler_preview_overall'), visibleRows);

		var previewRec = recommendedCadence(teamCount, rounds, leagueGap);
		var hint = document.getElementById('season_scheduler_plan_hint');
		if (hint) {

			hint.innerHTML = activeLeagues.length + ' aktive Liga(en): Jede Liga wird mit ihrer eigenen Teamzahl und Startzeit berechnet. Zwischen Hin- und Rückrunde liegen zusätzlich <strong>' + roundPause + '</strong> Tage. ' + (internationalAvailable ? 'Pokal- und internationale Runden erscheinen als geplante Zeitfenster.' : 'Internationale Wettbewerbe beginnen erst ab <strong>Saison 2</strong> und sind für diesen Lauf ausgeblendet.') + ' Empfehlung für die größte aktive Liga: Pokal <strong>' + previewRec.cupGap + '</strong> Tage, international <strong>' + previewRec.internationalGap + '</strong> Tage.';
		}
		var conflicts = document.getElementById('season_scheduler_plan_conflicts');
		if (conflicts) {
			var cadenceTooDense = cupGap < previewRec.cupGap || intGap < previewRec.internationalGap;
			if (unresolved) {
				conflicts.innerHTML = '<div class="alert alert-error"><strong>Terminplanung unvollständig.</strong> ' + unresolved + ' Termin(e) konnten innerhalb des Sicherheitszeitraums nicht eingeplant werden.</div>';
			} else if (cadenceTooDense) {
				conflicts.innerHTML = '<div class="alert alert-warning"><strong>Der Saisonrhythmus ist dichter als empfohlen.</strong> Aktuell: Pokal ' + cupGap + ' Tage, international ' + intGap + ' Tage. Für ' + teamCount + ' Teams und ' + leagueMatchdays + ' Ligaspieltage empfohlen: Pokal ' + previewRec.cupGap + ' Tage, international ' + previewRec.internationalGap + ' Tage. Dadurch werden K.-o.-Runden gleichmäßiger über die Saison verteilt.</div>';
			} else if (outsideLeagueCount) {
				conflicts.innerHTML = '<div class="alert alert-warning"><strong>Der Test-Ligazeitraum ist zu kurz.</strong> ' + outsideLeagueCount + ' Pokal-/International-Termin(e) liegen nach dem letzten Ligaspieltag, weil die eingestellten Abstände strikt eingehalten werden. Im produktiven Betrieb richtet sich der Zeitraum nach der Teamzahl jeder Liga. Automatisch verschoben: ' + shiftedCount + ' Termin(e).</div>';
			} else {
				conflicts.innerHTML = '<div class="alert alert-success"><strong>Keine Kollisionen in den vorgeschlagenen Zeitfenstern erkannt.</strong> Konkrete K.-o.-Paarungen folgen nach Abschluss der vorherigen Runde. Automatisch verschoben: ' + shiftedCount + ' Termin(e).</div>';
			}
		}
	};

	window.addEventListener('beforeunload', saveFormState);
	// Server-/Formularwerte sind beim Laden maßgeblich. Gespeicherte Browserwerte
	// werden ausschließlich über "Letzte Werte laden" wiederhergestellt.
	setTimeout(function() {
		updateCadenceRecommendation();
		updateSchedulePreview();
	}, 100);

	var watchInputs = function() {
		var inputs = form.querySelectorAll('input[name],textarea[name],select[name]');
		for (var i = 0; i < inputs.length; i++) {
			var input = inputs[i];
			input.addEventListener('change', saveFormState);
			input.addEventListener('input', saveFormState);
			input.addEventListener('change', updateSchedulePreview);
			input.addEventListener('input', updateSchedulePreview);
			input.addEventListener('change', updateCadenceRecommendation);
			input.addEventListener('input', updateCadenceRecommendation);
		}
	};

	var applyRecommendationButton = document.getElementById('season_scheduler_apply_recommendation');
	if (applyRecommendationButton) {
		applyRecommendationButton.addEventListener('click', function() {
			var rec = updateCadenceRecommendation();
			if (!rec) return;
			var cupInput = form.querySelector('input[name="scheduler_cup_interval_days"]');
			var intInput = form.querySelector('input[name="scheduler_international_interval_days"]');
			if (cupInput) cupInput.value = rec.cupGap;
			if (intInput) intInput.value = rec.internationalGap;
			saveFormState();
			updateSchedulePreview();
		});
	}

	var dtInputs = document.querySelectorAll('input[type="datetime-local"]');
	for (var j = 0; j < dtInputs.length; j++) {
		dtInputs[j].addEventListener('change', function() {
			forceBlur(this);
		});
	}
	for (const selector of ['scheduler_preview_range','scheduler_preview_date']) {
		document.getElementById(selector)?.addEventListener('change',updateSchedulePreview);
	}
	var prefillPreviewInput = document.getElementById('prefill_base_start');
	if (prefillPreviewInput) {
		prefillPreviewInput.addEventListener('change', updateSchedulePreview);
		prefillPreviewInput.addEventListener('input', updateSchedulePreview);
	}
	var reservePrefillButton = document.getElementById('prefill_reserve_btn');
	if (reservePrefillButton) reservePrefillButton.addEventListener('click', function() {
		var base = document.getElementById('prefill_reserve_start');
		if (!base || !base.value) return;
		var d = new Date(base.value);
		var offset = parseInt((document.getElementById('prefill_reserve_offset') || {}).value || '30', 10);
		var checks = document.querySelectorAll('input[name="reserve_league_ids[]"]');
		for (var i = 0; i < checks.length; i++) if (checks[i].checked) {
			var input = form.querySelector('input[name="reserve_league_start_' + checks[i].value + '"]');
			if (input) { var x = new Date(d.getTime() + (i * offset * 60000)); var p = function(n){return (n<10?'0':'')+n;}; input.value = x.getFullYear()+'-'+p(x.getMonth()+1)+'-'+p(x.getDate())+'T'+p(x.getHours())+':'+p(x.getMinutes()); }
		}
		saveFormState(); updateSchedulePreview();
	});

	var bindTabs = function(selector, paneSelector, attrName) {
		var links = document.querySelectorAll(selector);
		for (var i = 0; i < links.length; i++) links[i].addEventListener('click', function(e) {
			e.preventDefault();
			var parentList = this.parentNode && this.parentNode.parentNode;
			if (parentList) {
				var items = parentList.querySelectorAll('li');
				for (var j = 0; j < items.length; j++) items[j].className = '';
			}
			this.parentNode.className = 'active';
			var panes = document.querySelectorAll(paneSelector);
			for (var k = 0; k < panes.length; k++) panes[k].style.display = 'none';
			var target = document.querySelector(this.getAttribute('href'));
			if (target) target.style.display = '';
			if (attrName === 'data-scheduler-tab') updateSchedulePreview();
		});
	};
	bindTabs('#season_scheduler_tabs a[data-scheduler-tab]', '.scheduler-tab-pane', 'data-scheduler-tab');
	watchInputs();
	updateCadenceRecommendation();
	updateSchedulePreview();
})();
</script>
<?php
