<?php

if (!empty($admin['r_demo']) || $_SERVER['REQUEST_METHOD']!=='POST') {
    throw new RuntimeException(getMessage('error_access_denied'));
}
$csrf=$_POST['admincenter_csrf']??null;
if (!is_string($csrf) || empty($_SESSION['admincenter_csrf']) || !hash_equals($_SESSION['admincenter_csrf'],$csrf)) {
    http_response_code(403);
    throw new RuntimeException('Ungültige Formularbestätigung.');
}

unset($_SESSION['teamsgenerator_club_draft']);
$draftAdmin=(int)$admin['id'];
$draftKind=ClubImportDraft::CLUB_IMPORT;
try {
    if (!ClubImportDraft::ready($db)) {
        throw new RuntimeException('Bitte die Datenbankmigration für die Importvorschau (202612110007) anwenden.');
    }
    if (!ExternalPlayerIdentityService::ready($db)) {
        throw new RuntimeException('Die Datenbankmigration für externe Spielerzuordnungen fehlt.');
    }
    $token=$_POST['tm_draft']??null;
    $profileStep=($_POST['fm_profile_step']??'')==='1';
    if ($token===null || $profileStep) {
        if (!$profileStep) {
            $text=static fn(string $key): string => is_string($_POST[$key]??null)?trim($_POST[$key]):'';
            $league=(int)($_POST['tm_league']??0);
            if ($league<1) throw new InvalidArgumentException(getMessage('generator_validationerror_noleague'));
            $preferences=[];
            foreach (['tm_check_duplicate_tm','tm_check_duplicate_name',
                      'tm_download_portraits','tm_remove_white_bg','tm_fill_positions'] as $key) {
                $preferences[$key]=!empty($_POST[$key]);
            }
            $_SESSION['teamsgenerator_import_preferences']=$preferences;
            $manual=['youth'=>[]];
            $youthUrl=$text('tm_u19_url');
            $youthDump=$text('tm_source_dump_u19');
            if ($youthDump!=='' && $youthUrl==='') throw new InvalidArgumentException('Zum Jugendquelltext gehört der entsprechende Mannschaftslink.');
            if ($youthUrl!=='') $manual['youth'][]=['url'=>$youthUrl,'dump'=>$youthDump];
            $extra=preg_split('/\\R/u',$text('tm_additional_youth_urls'),-1,PREG_SPLIT_NO_EMPTY);
            if (count($extra)>6) throw new InvalidArgumentException('Bis zu sechs weitere Jugendlinks können je Import ergänzt werden.');
            foreach ($extra as $url) $manual['youth'][]=['url'=>trim($url),'dump'=>''];
            $options=[
                'progress_output'=>true,'download_portraits'=>$preferences['tm_download_portraits'],
                'remove_white_bg'=>$preferences['tm_remove_white_bg'],'check_duplicate_name'=>$preferences['tm_check_duplicate_name'],
                'check_duplicate_tm'=>$preferences['tm_check_duplicate_tm'],'fill_positions'=>$preferences['tm_fill_positions'],
                'import_u23'=>false,'import_u19'=>true,
                'fast_profile_import'=>true,'require_verified_identity'=>true,
            ];
            @set_time_limit(90);
            $fmInput=['players'=>[],'sources'=>[],'facilities'=>[],'warnings'=>[]];
            $fmMatches=[];$fmSettings=[];$sofa=[];$sofaUrl='';
            $family=TransfermarktImportService::previewClubFamily($db,$text('tm_url'),$text('tm_source_dump'),
                $options+['manual'=>$manual,'profiles'=>true,'club_source_dump'=>$text('tm_club_source_dump'),'club_facts_dump'=>$text('tm_club_facts_dump')]);
            if ($family['existing'] && !$options['check_duplicate_tm']) {
                throw new InvalidArgumentException('Der Verein ist bereits vorhanden. Aktiviere den Transfermarkt-ID-Abgleich für einen Nachimport.');
            }
            if (!empty($admin['r_admin'])) {
                $fmPost=$_POST;
                unset($fmPost['fm']['reserve'],$fmPost['fm_squad']['reserve'],$fmPost['fm_fetch_missing']);
                $fmInput=FMInsideClubWorkflow::input($fmPost,$_FILES,$db,(int)$family['existing']);
                if (($fmInput['players'] || $fmInput['sources']) && !PlayerDataEngineService::ready($db)) {
                    throw new DomainException('Bitte zuerst die Datenbankmigration für die Player Data Engine anwenden.');
                }
                $sofaUrl=$text('sofa_reference_url');
                $sofaHtml=$text('sofa_reference_html');
                if ($sofaHtml!=='' && $sofaUrl==='') throw new DomainException('Bitte zum Sofascore-Quelltext den zugehörigen Vereinslink angeben.');
                if ($sofaUrl!=='') {
                    $sofaId=SofascoreHtmlParser::sourceLink($sofaUrl,'team');
                    if ($sofaHtml!=='') {
                        if (!ImportGovernanceService::tableExists($db,'sofascore_player')) throw new DomainException('Die Migration für ergänzende Leistungsdaten fehlt.');
                        $parsed=SofascoreImportService::parseSources($sofaHtml,[]);
                        if ($parsed['errors']) throw new DomainException(implode(' ',$parsed['errors']));
                        foreach ($parsed['documents'] as $document) {
                            SofascoreHtmlParser::checkSource($document,$sofaId,0);
                            foreach ($document['players'] as $player) $sofa[(int)$player['profile']['id']]=$player;
                        }
                        if (!$sofa || count($sofa)>150) throw new DomainException('Bitte einen Sofascore-Kader mit bis zu 150 erkannten Spielern bereitstellen.');
                    }
                }
            }
            $mainContext=reset($family['teams'])['context'];
            $metadata=ClubImportMetadataService::preview($db,$mainContext,$family['existing'],$league);
            if ($fmInput['players'] || $fmInput['sources']) {
                $fmSettings=FMInsideClubWorkflow::settings($_POST,true);
            }
            $warnings=$family['warnings'];
            $saved=[
                'teams'=>$family['teams'],'existing'=>$family['existing'],'league'=>$league,'budget'=>RmdClubInitialization::budget(),
                'options'=>$options,'metadata'=>$metadata,'warnings'=>$warnings,'diagnostics'=>$family['diagnostics'],
                'fmInput'=>$fmInput,'fmMatches'=>$fmMatches,'fmSettings'=>$fmSettings,'sofa'=>$sofa,'sofaUrl'=>$sofaUrl,
            ];
        } else {
            if (empty($admin['r_admin'])) {
                throw new DomainException('Die Vorschau ist abgelaufen. Bitte eine neue Vorschau erstellen.');
            }
            $saved=ClubImportDraft::load($db,$draftAdmin,$draftKind,$token);
            FMInsideClubWorkflow::continueProfiles($saved['fmInput']);
            $fmInput=$saved['fmInput'];
            $fmSettings=$saved['fmSettings'];
            $family=['teams'=>$saved['teams'],'existing'=>$saved['existing'],'warnings'=>$saved['warnings']];
            $metadata=$saved['metadata'];
            $warnings=$saved['warnings'];
            $sofa=$saved['sofa'];
            $sofaUrl=$saved['sofaUrl'];
        }
        if (FMInsideClubWorkflow::profilesPending($fmInput)) {
            $token=ClubImportDraft::save($db,$draftAdmin,$draftKind,$saved,$token);
            $progressAction='index.php?site=teamsgenerator';
            $progressFields=['show'=>'tmimport','tm_draft'=>$token,'fm_profile_step'=>'1','admincenter_csrf'=>$csrf];
            include __DIR__.'/teamsgenerator-fminside-progress.php';
            return;
        }
        $targets=FMInsideClubWorkflow::transfermarktTargets($db,$family);
        if (!empty($admin['r_admin']) && PlayerDataEngineService::ready($db)) {
            foreach ($targets as $target) {
                $stored=PlayerDataEngineService::linkedSource($db,$target['tm']);
                if ($stored) $fmInput['players'][$stored['id']]??=$stored;
            }
        }
        if ($fmInput['players'] && !$fmSettings) $fmSettings=FMInsideClubWorkflow::settings([],true);
        if ($fmSettings) $fmSettings+=['confirm_identity'=>true,'club_preview'=>true];
        $fmMatches=$fmSettings?FMInsideClubWorkflow::matches($db,$fmInput['players'],$targets,$fmSettings):[];
        $saved['fmInput']=$fmInput;
        $saved['fmSettings']=$fmSettings;
        $saved['fmMatches']=$fmMatches;
        $preview=ClubImportService::preview($db,$family,$fmMatches);
        $saved['rating_plans']=$preview['plans'];
        $saved['rating_version']=CompetitionStrengthService::RATING_MODEL;
        $saved['position_updates']=$preview['position_updates'];
        $saved['tm_eligible']=[];
        foreach ($preview['rosters'] as $teamId=>$roster) {
            $saved['tm_eligible'][$teamId]=[];
            foreach ($roster as $row) {
                if ($row['selectable']) $saved['tm_eligible'][$teamId][$row['tm']]=true;
            }
        }
        $mainRoster=$family['teams'][(int)array_key_first($family['teams'])]['context']['squad'];
        $mainProfileCount=count(array_filter($mainRoster,static fn($player)=>in_array($player['profile_state']??'',
            ['Spielerprofil geladen','Kaderdaten mit Profilfeldern'],true)));
        $saved['transfermarkt_log']=[
            'recognized'=>count($mainRoster),
            'profile_complete'=>$mainProfileCount,
            'profile_partial'=>count($mainRoster)-$mainProfileCount,
            'secondary'=>count(array_filter($mainRoster,static fn($player)=>!empty($player['position_second_code'])||!empty($player['position_third_code']))),
        ];
        $token=ClubImportDraft::save($db,$draftAdmin,$draftKind,$saved,$token);
        require __DIR__.'/teamsgenerator-club-preview.php';
        return;
    }

    $draft=ClubImportDraft::load($db,$draftAdmin,$draftKind,$token);
    if (FMInsideClubWorkflow::profilesPending($draft['fmInput']??[])) {
        throw new DomainException('Bitte zuerst die Spielerprofile prüfen und die aktualisierte Vorschau öffnen.');
    }
    if (!isset($draft['rating_plans']) || ($draft['rating_version']??null)!==CompetitionStrengthService::RATING_MODEL) throw new DomainException('Bitte die Importvorschau mit der neuen Bewertung erneut erstellen.');
    if (isset($draft['tm_eligible'])) {
        if (($_POST['tm_selection_complete']??null)!=='1') {
            throw new DomainException('Die Spielerauswahl wurde nicht vollständig übertragen. Bitte die Vorschau erneut öffnen.');
        }
        foreach ($draft['tm_eligible'] as $teamId=>$eligible) {
            $posted=$_POST['tm_take'][$teamId]??[];
            $draft['options']['roster_selection'][$teamId]=is_array($posted)
                ?array_intersect_key(array_filter($posted,static fn($value):bool=>$value==='1'),$eligible):[];
        }
    }
    $mainId=(int)array_key_first($draft['teams']);
    $postedMetadata=$_POST['club_metadata']??[];
    $positionsOnly=($_POST['tm_positions_only']??null)==='1';
    if (!$positionsOnly && (!is_array($postedMetadata) || !isset($draft['metadata']))) {
        throw new InvalidArgumentException('Bitte die Vereinsstammdaten erneut prüfen.');
    }
    if ($positionsOnly && (empty($admin['r_admin']) || empty($draft['existing']) || !isset($draft['position_updates'],$draft['options']['roster_selection']))) {
        throw new DomainException('Bitte eine aktuelle Vorschau für einen vorhandenen Verein öffnen.');
    }
    if (!$positionsOnly) $draft['options']['club_metadata']=ClubImportMetadataService::confirm($draft['metadata'],$postedMetadata,$mainId);
    $databaseResult=$db->connection->query('SELECT DATABASE() AS name');
    $database=(string)$databaseResult->fetch_assoc()['name'];
    $databaseResult->free();
    $lock='blueprint_tm_club_'.substr(hash('sha256',$database),0,16).'_'.(int)array_key_first($draft['teams']);
    $lockResult=$db->connection->query("SELECT GET_LOCK('$lock',0) AS acquired");
    $locked=(int)$lockResult->fetch_assoc()['acquired'];
    $lockResult->free();
    if (!$locked) throw new RuntimeException('Dieser Verein wird bereits importiert.');
    @set_time_limit(0);
    @ignore_user_abort(true);
    try {
        $currentClubs=RmdSpotlightService::query($db,"SELECT id FROM verein WHERE transfermarkt_verein_id=? AND team_type='first' AND COALESCE(is_reserve,0)=0 AND COALESCE(parent_club_id,0)=0 LIMIT 2",[$mainId]);
        if (count($currentClubs)>1 || (int)($currentClubs[0]['id']??0)!==(int)$draft['existing']) {
            throw new DomainException('Die Vereinszuordnung hat sich seit der Vorschau geändert. Bitte eine neue Vorschau erstellen.');
        }
        if (!$positionsOnly && !empty($draft['existing'])) {
            FMInsideClubArchive::validateCurrent($db,(int)$draft['existing'],$draft['fmInput']['htmlArchive']??[]);
        }
        ClubImportDraft::consume($db,$draftAdmin,$draftKind,$token);
        if ($positionsOnly) {
            $confirmed=is_array($_POST['fm_confirm_match']??null)?array_filter($_POST['fm_confirm_match'],static fn($value)=>$value==='1'):[];
            $updated=ClubImportService::applyPositionUpdates($db,(int)$draft['existing'],$draft['position_updates'],
                $draft['options']['roster_selection'],$confirmed);
            echo '<p>'.(int)$updated.' vorhandene Spieler mit aktualisierten Nebenpositionen.</p>';
            return;
        }
        $fmResult=null;
        $fmSelected=[];
        if (!empty($draft['fmSettings']) && !empty($admin['r_admin'])) {
            $fmSelected=is_array($_POST['fm_confirm_match']??null)?array_filter($_POST['fm_confirm_match'],static fn($value)=>$value==='1'):[];
            if (isset($draft['options']['roster_selection'])) {
                foreach ($draft['fmMatches'] as $fmId=>$match) {
                    $target=$match['target'];
                    if ($target && !isset($draft['options']['roster_selection'][$target['tm_source_club']][$target['tm']])) {
                        unset($fmSelected[$fmId]);
                    }
                }
            }
            $fmResult=PlayerDataEngineService::commitClubSources($db,$draft['fmInput'],$draft['fmMatches'],$draft['fmSettings'],
                $fmSelected,
                $fmSelected,0,(int)$admin['id']);
            $draft['options']['fm_initialization']=['settings'=>$draft['fmSettings'],'skip'=>$fmResult['skip']];
        }
        $init=$draft['options']['fm_initialization']??['skip'=>[]];
        foreach ($draft['rating_plans'] as $scope=>$players) {
            foreach ($players as $tm=>$variants) {
                $fm=$variants['fm'];
                $accept=$fm && isset($fmSelected[$fm['source_id']]) && !in_array($tm,$init['skip'],true);
                $init['plans'][$scope][$tm]=$accept?$fm:$variants['fallback'];
                if (!$accept && isset($fmSelected[$variants['position_fm_id']??'']) && !in_array($tm,$init['skip'],true)) {
                    $init['plans'][$scope][$tm]['positions']=$variants['position_fm'];
                }
                if (!$accept) $init['skip'][]=$tm;
            }
        }
        $draft['options']['fm_initialization']=$init;
        $result=TransfermarktImportService::importClubFamily($website,$db,$draft['teams'],$draft['league'],$draft['budget'],$draft['options']);
        $warnings=array_merge($draft['warnings'],$result['warnings']);
        if ($fmResult) {
            try {
                PlayerDataEngineService::finalizeClubSources($db,(int)$fmResult['batch'],
                    (int)$result['team_id'],$draft['fmInput']['sources'],$draft['fmSettings']['links'],$draft['fmInput']['htmlArchive']??[]);
            } catch (Throwable $error) {
                error_log('FMInside-Abschluss Verein '.(int)$result['team_id'].': '.$error->getMessage());
                $warnings[]='Verein und Kader wurden gespeichert. FMInside-Abschluss unvollständig. '
                    .($error instanceof DomainException?$error->getMessage().' ':'').'Bitte eine neue Vorschau für die Archivübernahme öffnen.';
            }
        }
        if ($fmResult) echo '<p>FMInside · '.(int)$fmResult['saved'].' Quellen gespeichert · <a href="?site=player-data-engine&amp;view=runs&amp;batch='.(int)$fmResult['batch'].'">Importlauf ansehen</a></p>';
        if (!empty($draft['sofaUrl']) && !empty($admin['r_admin'])) {
            try {
                if (PlayerDataEngineService::ready($db)) PlayerDataEngineService::saveClubLinks(
                    $db,(int)$result['team_id'],['sofascore'=>['url'=>$draft['sofaUrl']]]);
                if ($draft['sofa']) {
                    $notes=SofascoreImportService::saveBatch($db,$draft['sofa'],[],[],(int)$admin['id'],array_fill_keys(array_keys($draft['sofa']),true));
                    echo '<p>'.(int)$notes['saved'].' ergänzende Sofascore-Datensätze gespeichert.</p>';
                    $warnings=array_merge($warnings,$notes['errors']);
                }
            } catch (Throwable $error) {
                error_log('Sofascore-Ergänzung: '.$error->getMessage());
                $warnings[]='Der optionale Sofascore-Verweis konnte nicht vollständig gespeichert werden.';
            }
        }
        echo '<h2>Importprotokoll</h2><h3>Vereinsdaten</h3><ul>';
        foreach ($draft['metadata'] as $key=>$field) {
            echo '<li>'.escapeOutput(ClubImportMetadataService::LABELS[$key].' · '.$field['status']).'</li>';
        }
        foreach ($result['metadata_result'] as $line) echo '<li>'.escapeOutput($line).'</li>';
        echo '</ul>';

        $tmLog=$draft['transfermarkt_log'];
        echo '<h3>Transfermarkt</h3><p>Profikader '.(int)$tmLog['recognized'].' erkannt · '
            .(int)$tmLog['profile_complete'].' mit Profilfeldern · '.(int)$tmLog['profile_partial'].' nur teilweise erfasst · '
            .(int)$tmLog['secondary'].' mit belegten Nebenpositionen</p>';
        echo createSuccessMessage('Vereinsimport abgeschlossen',(int)$result['players_imported'].' neue Spieler importiert.',true);
        if (!empty($result['team_results'])) {
            echo '<ul>';
            foreach ($result['team_results'] as $line) echo '<li>'.escapeOutput($line).'</li>';
            echo '</ul>';
        }
        if ($warnings) {
            echo '<ul class="alert alert-warning">';
            foreach (array_slice($warnings,0,30) as $warning) echo '<li>'.escapeOutput($warning).'</li>';
            echo '</ul>';
        }
        echo '<p><a href="index.php?site=teamsgenerator">Zum Vereinsimport</a></p>';
    } finally {
        $db->connection->query("DO RELEASE_LOCK('$lock')");
    }
} catch (Throwable $error) {
    echo createErrorMessage(getMessage('transfermarkt_import_error_title'),escapeOutput($error->getMessage()),true);
    echo '<p><a href="index.php?site=teamsgenerator">Zurück zum Vereinsimport</a></p>';
}
