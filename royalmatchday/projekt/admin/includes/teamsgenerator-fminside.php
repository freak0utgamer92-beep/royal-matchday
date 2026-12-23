<?php
$fmBase='index.php?site=teamsgenerator#tg-tab-fminside';
?>
<section class="teamsgenerator-tab-panel ac-settings-card" id="fm-club-refresh" data-teamsgenerator-panel="fminside" hidden>
    <h2>FMInside-Nachimporte</h2>
    <?php if (empty($admin['r_admin']) || !empty($admin['r_demo'])): ?>
        <p>Der Nachimport benötigt Administratorrechte.</p></section>
        <?php return; ?>
    <?php endif; ?>
    <?php if (!PlayerDataEngineService::ready($db) || !ExternalPlayerIdentityService::ready($db)): ?>
        <p><a href="?site=database-migrations#rmd-migrations">Datenbankmigrationen für die Player Data Engine einrichten</a></p></section>
        <?php return; ?>
    <?php endif;
    if (!ClubImportDraft::ready($db)): ?>
        <p><a href="?site=database-migrations#rmd-migrations">Migration für die Importvorschau einrichten (202612110007)</a></p></section>
        <?php return; ?>
    <?php endif;
    unset($_SESSION['teamsgenerator_fm_draft']);
    $fmAdmin=(int)$admin['id'];
    $previous=null;
    $fmClub=(int)($_POST['fm_club']??$_GET['fm_club']??0);
    $fmRun=0;$fmPlan=null;
    $fmAction=is_string($_POST['fm_action']??null)?$_POST['fm_action']:'';
    if ($fmAction!=='') {
        $csrf=$_POST['admincenter_csrf']??null;
        $sessionCsrf=$_SESSION['admincenter_csrf']??'';
        try {
            if ($_SERVER['REQUEST_METHOD']!=='POST' || $sessionCsrf==='' || !is_string($csrf) || !hash_equals($sessionCsrf,$csrf)) {
                throw new DomainException('Ungültige Formularbestätigung.');
            }
            if ($fmAction==='archive-delete') {
                FMInsideClubWorkflow::existingTargets($db,$fmClub);
                FMInsideClubArchive::delete($db,$fmClub,(string)($_POST['fm_archive_squad']??''),(string)($_POST['fm_archive_digest']??''));
                echo '<p class="alert alert-success" role="status">Archivierter Kaderquelltext gelöscht.</p>';
            } elseif (in_array($fmAction,['preview','archive-save'],true)) {
                FMInsideClubWorkflow::existingTargets($db,$fmClub);
                $fmSettings=FMInsideClubWorkflow::settings($_POST,false);
                $fmInput=FMInsideClubWorkflow::input($_POST,$_FILES,$db,$fmClub,$fmAction==='archive-save');
                if ($fmAction==='archive-save') {
                    if (empty($fmInput['htmlArchive'])) throw new DomainException('Es liegt kein validierter Kaderquelltext vor.');
                    TrainingCenterService::atomic($db,static function()use($db,$fmClub,$fmInput) {
                        FMInsideClubArchive::save($db,$fmClub,$fmInput['htmlArchive']);
                        PlayerDataEngineService::saveClubLinks($db,$fmClub,array_intersect_key($fmInput['sources'],$fmInput['htmlArchive']));
                    });
                    echo '<p class="alert alert-success" role="status">Validierte Kaderquelltexte gespeichert.</p>';
                } else {
                    if (!$fmInput['players'] && !$fmInput['sources'] && $fmSettings['mode']!=='rating') {
                        throw new DomainException('Bitte mindestens eine FMInside-Quelle eingeben.');
                    }
                    $fmPlan=compact('fmInput','fmSettings')+['club'=>$fmClub];
                }
            } elseif (in_array($fmAction,['profiles','confirm'],true)) {
                $token=$_POST['fm_token']??null;
                $saved=ClubImportDraft::load($db,$fmAdmin,ClubImportDraft::NACHIMPORT,$token);
                if ($saved['club']!==$fmClub) throw new DomainException('Die Vorschau gehört zu einem anderen Verein.');
                if ($fmAction==='profiles') {
                    FMInsideClubWorkflow::continueProfiles($saved['fmInput']);
                    $previous=$token;
                    $fmPlan=$saved;
                } else {
                    $fmPlan=$saved+['token'=>$token];
                    if (FMInsideClubWorkflow::profilesPending($saved['fmInput']) || !isset($saved['fmMatches'])) {
                        throw new DomainException('Bitte zuerst die Spielerprofile prüfen und die aktualisierte Vorschau öffnen.');
                    }
                    if (($saved['fmSettings']['mode']!=='reference') && ($_POST['fm_apply_confirm']??'')!=='1') {
                        throw new DomainException('Bitte die Übernahme der ausgewählten Spielwerte bestätigen.');
                    }
                    $selected=is_array($_POST['fm_take']??null)?$_POST['fm_take']:[];
                    $confirmed=is_array($_POST['fm_confirm_match']??null)?$_POST['fm_confirm_match']:[];
                    $settings=$saved['fmSettings']+['approve_large'=>($_POST['rating_approve_large']??null)==='1',
                        'approve_reset'=>($_POST['rating_approve_reset']??null)==='1'];
                    $result=PlayerDataEngineService::commitClubSources($db,$saved['fmInput'],$saved['fmMatches'],$settings,
                        $selected,$confirmed,$fmClub,$fmAdmin,$token);
                    $fmPlan=null;
                    $fmRun=$result['batch'];
                    $summary=$saved['fmSettings']['mode']==='reference'
                        ?'Nur Referenzdaten gespeichert. RMD-Spielwerte bleiben unverändert.'
                        :(int)$result['updated'].' Spielerwerte übernommen · '.(int)$result['strength_changed'].' Spielerstärken geändert.';
                    echo '<p class="alert alert-success" role="status">'.$summary.' '
                        .(int)$result['saved'].' Quellen gespeichert · <a href="?site=player-data-engine&amp;view=runs&amp;batch='.$fmRun.'">Importlauf ansehen</a></p>';
                }
            } else {
                throw new DomainException('Unbekannte Importaktion.');
            }
            if ($fmPlan && !FMInsideClubWorkflow::profilesPending($fmPlan['fmInput'])) {
                $fmTargets=FMInsideClubWorkflow::existingTargets($db,$fmClub);
                $fmPlan['fmMatches']=FMInsideClubWorkflow::matches($db,$fmPlan['fmInput']['players'],$fmTargets,$fmPlan['fmSettings']);
                if ($fmPlan['fmSettings']['mode']==='rating') {
                    $fmPlan['withoutSource']=FMInsideClubWorkflow::ratingMatches($db,$fmClub,$fmPlan['fmMatches'],!empty($fmPlan['fmSettings']['allow_book_value']),
                        $fmPlan['fmSettings']['rating_squad']??'first',!empty($fmPlan['fmSettings']['reset_initial']));
                    if (!$fmPlan['fmMatches']) throw new DomainException('Für diesen Kaderbereich liegen keine eindeutig zugeordneten FMInside-Werte vor.');
                }
            }
            if ($fmPlan) $fmPlan['token']=ClubImportDraft::save($db,$fmAdmin,ClubImportDraft::NACHIMPORT,$fmPlan,$previous);
        } catch (DomainException $error) {
            echo '<p class="alert alert-warning" role="alert">'.acEsc($error->getMessage()).'</p>';
            if (!isset($fmPlan['token'])) $fmPlan=null;
        } catch (Throwable $error) {
            error_log('FMInside-Nachimport: '.$error->getMessage());
            echo '<p class="alert alert-danger" role="alert">Der Nachimport konnte nicht gespeichert werden. Details stehen im Serverprotokoll.</p>';
            if (!isset($fmPlan['token'])) $fmPlan=null;
        }
    }

    $fmClubs=RmdSpotlightService::query($db,"SELECT id,name FROM verein WHERE COALESCE(parent_club_id,0)=0
        AND COALESCE(is_reserve,0)=0 AND COALESCE(nationalteam,0)=0 ORDER BY name,id");
    $fmStored=$fmClub?array_column(RmdSpotlightService::query($db,
        'SELECT squad,source_url FROM rmd_fm_club WHERE club_id=?',[$fmClub]),'source_url','squad'):[];
    $fmArchived=FMInsideClubArchive::metadata($db,$fmClub);
    $fmStored=array_replace($fmStored,array_column($fmArchived,'source_url','squad'));
    ?>
    <?php if ($fmPlan && FMInsideClubWorkflow::profilesPending($fmPlan['fmInput'])):
        $fmInput=$fmPlan['fmInput'];
        $progressAction=$fmBase;
        $progressFields=['fm_action'=>'profiles','fm_club'=>$fmClub,'fm_token'=>$fmPlan['token'],
            'admincenter_csrf'=>$_SESSION['admincenter_csrf']];
        include __DIR__.'/teamsgenerator-fminside-progress.php';
    elseif ($fmPlan):
        $fmInput=$fmPlan['fmInput'];$fmMatches=$fmPlan['fmMatches'];$fmSettings=$fmPlan['fmSettings']; ?>
        <form method="post" action="<?=$fmBase?>">
            <?=acActionField($_SESSION['admincenter_csrf'])?>
            <input type="hidden" name="fm_club" value="<?=$fmClub?>">
            <input type="hidden" name="fm_action" value="confirm">
            <input type="hidden" name="fm_token" value="<?=acEsc($fmPlan['token'])?>">
            <?php include __DIR__.'/teamsgenerator-fminside-preview.php'; ?>
            <?php if ($fmSettings['mode']!=='reference'): ?>
                <label class="tg-check"><input type="checkbox" name="fm_apply_confirm" value="1" required checked> Ich bestätige die Änderungen an den ausgewählten Spielern.</label>
                <?php if (!empty($fmSettings['reset_initial'])): ?>
                <label class="tg-check"><input type="checkbox" name="rating_approve_reset" value="1" required> Einmalige Neufestlegung der gezeigten Ausgangsbewertungen freigeben</label>
                <?php endif; ?>
                <?php if (PlayerDataEngineService::requiresRatingReview(array_filter(array_column($fmMatches,'rating_item')))): ?>
                <label class="tg-check"><input type="checkbox" name="rating_approve_large" value="1"> Abweichungen über sechs Punkte geprüft und freigegeben</label>
                <?php endif; ?>
            <?php endif; ?>
            <button type="submit" class="btn btn-primary"><?=$fmSettings['mode']==='reference'?'Referenzdaten speichern':'Nachimport übernehmen'?></button>
            <a href="?site=teamsgenerator&amp;fm_club=<?=$fmClub?>#tg-tab-fminside">Vorschau verlassen</a>
        </form>
    <?php else: ?>
        <p><a href="?site=player-data-engine&amp;view=rating&amp;club=<?=$fmClub?>">Bestandskader mit gespeicherten Bewertungsgrundlagen prüfen</a></p>
        <form method="get" action="<?=$fmBase?>" class="tg-source-card">
                <input type="hidden" name="site" value="teamsgenerator">
                <label>Bestehenden RMD-Verein auswählen
                    <select class="form-select" name="fm_club" required onchange="if(this.value) this.form.requestSubmit()">
                        <option value="">Verein auswählen …</option>
                        <?php foreach ($fmClubs as $fmItem): ?>
                        <option value="<?=(int)$fmItem['id']?>" <?=(int)$fmItem['id']===$fmClub?'selected':''?>><?=acEsc($fmItem['name'])?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button class="btn btn-default" type="submit">Verein auswählen und Quellen laden</button>
        </form>
        <?php if ($fmClub): ?>
        <?php if (!FMInsideClubArchive::ready($db)): ?>
            <p><a href="?site=database-migrations#rmd-migrations">Migration für das FMInside-Quellarchiv einrichten</a></p>
        <?php endif; ?>
        <?php foreach ($fmArchived as $squad=>$savedSource): ?>
            <section class="tg-source-card">
                <h3><?=acEsc(PlayerDataEngineService::SQUADS[$squad])?> · Gespeicherte Quelle</h3>
                <p><?=acEsc($savedSource['edition'])?> · <?=(int)$savedSource['players']?> Spieler · Valide
                    · Gespeichert <?=acEsc(getFormattedDate((int)$savedSource['stored_at']))?>
                    · Zuletzt verarbeitet <?=acEsc(getFormattedDate((int)$savedSource['processed_at']))?></p>
                <?php if (($_GET['fm_view_source']??null)===$squad): ?>
                    <?php try { $savedHtml=FMInsideClubArchive::load($db,$fmClub,$squad); ?>
                    <p>SHA-256 <code><?=acEsc($savedSource['digest'])?></code></p>
                    <label>Validierter Seitenquelltext<textarea class="form-control" rows="12" readonly><?=acEsc($savedHtml['html']??'')?></textarea></label>
                    <?php } catch (DomainException $error) { echo '<p role="alert">'.acEsc($error->getMessage()).'</p>'; } ?>
                <?php else: ?>
                    <a href="?site=teamsgenerator&amp;fm_club=<?=$fmClub?>&amp;fm_view_source=<?=acEsc($squad)?>#tg-tab-fminside">Quelldaten anzeigen</a>
                <?php endif; ?>
                <form method="post" action="<?=$fmBase?>">
                    <?=acActionField($_SESSION['admincenter_csrf'])?>
                    <input type="hidden" name="fm_club" value="<?=$fmClub?>">
                    <input type="hidden" name="fm_archive_squad" value="<?=acEsc($squad)?>">
                    <input type="hidden" name="fm_archive_digest" value="<?=acEsc($savedSource['digest'])?>">
                    <button class="btn btn-default" name="fm_action" value="archive-delete">Archivierten Quelltext löschen</button>
                </form>
            </section>
        <?php endforeach; ?>
        <form method="post" enctype="multipart/form-data" action="<?=$fmBase?>">
            <?=acActionField($_SESSION['admincenter_csrf'])?>
            <input type="hidden" name="fm_club" value="<?=$fmClub?>">
            <?php $fmLayout='existing'; include __DIR__.'/teamsgenerator-fminside-fields.php'; ?>
            <button class="btn btn-primary" name="fm_action" value="preview">Nachimport-Vorschau erstellen</button>
            <?php if (FMInsideClubArchive::ready($db)): ?>
            <button class="btn btn-default" name="fm_action" value="archive-save">Validierte Kaderquelltexte speichern</button>
            <?php endif; ?>
        </form>
        <?php endif; ?>
    <?php endif; ?>
</section>
