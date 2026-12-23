        <?php if (RmdTestWorldService::quickAvailable($db)):
            $quickRun=RmdTestWorldService::bulkRun($db);
            $quickSetupOnly=!RmdTestSeasonCenter::legacyTestWorldAuthorized($db);
            $quickPending=$quickRun && in_array($quickRun['state'],['queued','failed','planning','plan_failed','review'],true);
        ?>
            <p>Füllt die eingerichteten Profiligen auf ihre Sollgröße auf. Ohne eigene Vorgabe gelten 18 Vereine. Neue und ergänzbare Vereine erhalten bis zu 26 Profis und 24 U19-Spieler.<?php if ($quickSetupOnly): ?> Bestehende Kader mit Spielern außerhalb des Generators bleiben unberührt.<?php endif ?></p>
            <form method="post" action="?site=rmd-test-season-center&amp;testworld_batch=1" id="rmd-testworld-quick-form">
                <input type="hidden" name="admincenter_csrf" value="<?= acEsc($acCsrf) ?>">
                <input type="hidden" name="run" value="<?= $quickPending?(int)$quickRun['id']:0 ?>">
                <button class="btn btn-primary" type="submit"><?= $quickPending?'Auftrag '.(int)$quickRun['id'].' fortsetzen':'Vereine und Testkader generieren' ?></button>
            </form>
            <p class="mt-2" role="status" id="rmd-testworld-quick-status"><?= $quickPending?acEsc($quickRun['error_text']??'Auftrag gespeichert.'):'' ?></p>
            <progress hidden id="rmd-testworld-quick-progress" aria-label="Vereinsfortschritt"></progress>
            <p>Bei geschlossenem Tab kann der Job Runner den Auftrag weiterverarbeiten. Über diese Seite lässt er sich jederzeit wieder aufnehmen.</p>
            <script>
            (() => {
                const form=document.getElementById('rmd-testworld-quick-form');
                const status=document.getElementById('rmd-testworld-quick-status');
                const progress=document.getElementById('rmd-testworld-quick-progress');
                const button=form.querySelector('button');
                const shortcut=document.getElementById('rmd-testworld-start');
                form.addEventListener('submit',async event=>{
                    event.preventDefault();
                    if (button.disabled) return;
                    button.disabled=true;
                    if (shortcut) shortcut.disabled=true;
                    if (event.submitter===shortcut) form.scrollIntoView({block:'center'});
                    status.textContent='Testwelt wird vorbereitet …';
                    let resume=true;
                    try {
                        while (true) {
                            const data=new FormData(form);
                            if (resume) data.set('resume','1');
                            const response=await fetch(form.action,{method:'POST',body:data});
                            const run=await response.json();
                            if (!response.ok) throw new Error(run.error || 'Der Auftrag konnte nicht verarbeitet werden.');
                            form.elements.run.value=run.id;
                            progress.hidden=!run.total;
                            progress.max=Math.max(1,run.total);
                            progress.value=run.processed;
                            status.textContent=run.total ? `${run.processed} von ${run.total} Vereinspositionen verarbeitet` : 'Die Kader sind bereits vollständig.';
                            if (run.skipped) status.textContent+=` · ${run.skipped} übersprungen`;
                            if (run.state==='done') {
                                if (run.total) status.textContent+=' · Auftrag abgeschlossen.';
                                if (run.id) {
                                    const link=document.createElement('a');
                                    link.href='?site=teamsgenerator&teamsgenerator_tab=testworld&testworld_run='+run.id;
                                    link.textContent='Auftragsdetails';
                                    status.append(' ',link);
                                }
                                form.elements.run.value=0;
                                button.textContent='Vereine und Testkader generieren';
                                break;
                            }
                            if (run.state==='cancelled') {
                                status.textContent='Auftrag wurde beendet. Bereits gespeicherte Vereins- und Kaderdaten bleiben erhalten.';
                                form.elements.run.value=0;
                                button.textContent='Vereine und Testkader generieren';
                                break;
                            }
                            if (run.error) throw new Error(run.error);
                            if (run.state==='review') {
                                status.textContent+=' · Vorschau bereit zur Bestätigung.';
                                const link=document.createElement('a');
                                link.href='?site=teamsgenerator&teamsgenerator_tab=testworld&tw_league=all&testworld_run='+run.id;
                                link.textContent='Gespeicherte Vorschau öffnen';
                                status.append(' ',link);
                                break;
                            }
                            resume=false;
                        }
                    } catch (error) {
                        status.textContent=error.message;
                    } finally {
                        if (Number(form.elements.run.value)>0) button.textContent='Auftrag fortsetzen';
                        button.disabled=false;
                        if (shortcut) {
                            shortcut.textContent=button.textContent;
                            shortcut.disabled=false;
                        }
                    }
                });
            })();
            </script>
            <?php if (($site??'')==='rmd-test-season-center' && $quickSetupOnly && RmdTestSeasonCenter::canReleaseInstallation($db)): ?>
                <form method="post" action="?site=rmd-test-season-center&amp;section=world#rmd-testworld-quick">
                    <input type="hidden" name="admincenter_csrf" value="<?= acEsc($acCsrf) ?>">
                    <button class="btn btn-secondary" name="run_action" value="release_testworld">Diese Testdatenbank für vollständige Testkader freigeben</button>
                </form>
            <?php endif ?>
        <?php endif ?>
