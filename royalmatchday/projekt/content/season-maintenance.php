<?php
$phase=PlayerEvolutionCycleService::PHASES[$state['phase']??'']??'Saisonupdate';
$stage=$state['stage']??'draining';
$label=$stage==='failed'?'Das Update ist unterbrochen. Der Status wird geprüft.':(SeasonDevelopmentSchedule::STAGES[$stage]??'Spielerentwicklung');
$total=(int)($state['total']??0);
$processed=min($total,(int)($state['processed']??0));
$root=rtrim((string)getConfig('context_root','/'),'/');
$esc=static fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$testProgress=$testProgress??null;
$formatTime=static fn($timestamp)=>(new DateTimeImmutable('@'.(int)$timestamp))
    ->setTimezone(new DateTimeZone(getConfig('time_zone')?:'Europe/Berlin'))->format('d.m.Y H:i');
$testLabels=['running'=>'Der Saisonprobelauf läuft.','paused'=>'Der Saisonprobelauf ist pausiert.',
    'interrupted'=>'Der Saisonprobelauf wurde unterbrochen.','completed'=>'Alle geplanten Testsaisons wurden abgeschlossen.',
    'cancelled'=>'Der Saisonprobelauf wurde beendet.'];
$title=$testProgress?(!empty($testProgress['realtime'])?'Echtzeit-Probebetrieb':'Saisonprobelauf'):'Spielerentwicklungsupdate';
?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $esc($title) ?> · Royal Matchday</title>
<?php if (!$testProgress): ?><meta http-equiv="refresh" content="30"><?php endif ?>
<style>
:root { color-scheme:light; color:#15213b; background:#edf2f8; font:16px/1.5 system-ui,sans-serif }
body { margin:0; min-height:100vh; display:grid; place-items:center; padding:1rem; box-sizing:border-box }
main { width:min(100%,44rem); background:#fff; border:1px solid #d5deed; border-radius:1rem; overflow:hidden; box-shadow:0 12px 40px #13254b15 }
header { background:#101a31; color:#fff; padding:1.75rem; text-align:center }
header img { width:min(16rem,100%); height:auto; vertical-align:middle }
section { padding:clamp(1.25rem,5vw,2.5rem) }
h1 { font-size:clamp(1.5rem,4vw,2rem); margin:.1rem 0 1rem }
small, .muted { color:#526680 }
progress { display:block; width:100%; height:.9rem; margin:.6rem 0; overflow:hidden; border:0; border-radius:1rem; background:#e9f1fb; accent-color:#b52330 }
progress::-webkit-progress-bar { background:#e9f1fb }
progress::-webkit-progress-value { background:#b52330 }
progress::-moz-progress-bar { background:#b52330 }
</style>
</head>
<body><main>
<header><img src="<?= $esc($root.'/img/royal-matchday-logo.png') ?>" alt="Royal Matchday"></header>
<section>
    <p class="muted"><?= $esc($testProgress?'Test Season Center':$phase) ?></p>
    <h1><?= $esc($title) ?></h1>
    <?php if ($testProgress): ?>
    <p id="rmd-status-label"><?= $esc(!$testProgress['realtime']?'Der gespeicherte Probelauf wartet auf die Übernahme in Echtzeit.':
        ($testProgress['state']==='running'?'Der Probebetrieb folgt den regulären Anstoßzeiten.':($testLabels[$testProgress['state']]??'Der Saisonprobelauf wird geprüft.'))) ?></p>
    <progress id="rmd-status-progress" max="100" value="<?= $esc($testProgress['percent']) ?>" aria-label="Fortschritt des Saisonkalenders"></progress>
    <p id="rmd-status-percent"><strong><?= number_format($testProgress['percent'],1,',','.') ?> %</strong> des Saisonkalenders · <?= $testProgress['completed'] ?> von <?= $testProgress['planned'] ?> Testsaisons abgeschlossen</p>
    <p id="rmd-status-season">Aktuelle Testsaison: <?= number_format($testProgress['season_percent'],1,',','.') ?> % des Kalenders</p>
    <p id="rmd-status-clock"><?= $testProgress['realtime']?'Echtzeit':'Spielweltzeit' ?>: <?= $esc($formatTime($testProgress['virtual_at'])) ?> Uhr</p>
    <div id="rmd-status-preparation"><?php if ($testProgress['state']==='running' && $testProgress['phase']==='preparing'): ?>
    <p>Die Saison wird vorbereitet. <?= $testProgress['prepared'] ?> von <?= $testProgress['expected'] ?> Ligaspielplänen erstellt. Jugend- und Pokalspielpläne folgen.</p>
    <?php endif ?>
    <?php if ($testProgress['stale']): ?><p>Seit mehr als fünf Minuten wurde kein neuer Fortschritt gespeichert. Der Status wird geprüft.</p><?php endif ?></div>
    <p id="rmd-status-access"><?= $testProgress['realtime']?'Der Zugang zur Spielwelt erfolgt über das AdminCenter.':'Den gespeicherten Teststand können Administratoren im Test Season Center einsehen.' ?></p>
    <p id="rmd-status-updated"><small>Letzter gespeicherter Stand: <?= $esc($formatTime($testProgress['updated_at'])) ?> Uhr</small></p>
    <p id="rmd-status-error" role="status" hidden></p>
    <script>
    (()=>{
        const labels=<?= json_encode($testLabels,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
        const byId=id=>document.getElementById('rmd-status-'+id);
        const fmt=new Intl.DateTimeFormat('de-DE',{dateStyle:'short',timeStyle:'short',timeZone:<?= json_encode(getConfig('time_zone')?:'Europe/Berlin',JSON_HEX_TAG) ?>});
        const date=value=>fmt.format(new Date(value*1000))+' Uhr';
        const tick=async()=>{
            try {
                const response=await fetch(<?= json_encode($root.'/?rmd_test_status=1',JSON_HEX_TAG) ?>,{cache:'no-store'});
                if (!response.ok) throw new Error('Statusabfrage fehlgeschlagen');
                const status=await response.json();
                byId('label').textContent=!status.realtime?'Der gespeicherte Probelauf wartet auf die Übernahme in Echtzeit.':(status.state==='running'?'Der Probebetrieb folgt den regulären Anstoßzeiten.':(labels[status.state]||'Status wird geprüft.'));
                byId('progress').value=status.percent;
                byId('percent').textContent=status.percent.toLocaleString('de-DE',{minimumFractionDigits:1,maximumFractionDigits:1})+' % des Saisonkalenders · '+status.completed+' von '+status.planned+' Testsaisons abgeschlossen';
                byId('season').textContent='Aktuelle Testsaison: '+status.season_percent.toLocaleString('de-DE',{minimumFractionDigits:1,maximumFractionDigits:1})+' % des Kalenders';
                byId('clock').textContent=(status.realtime?'Echtzeit: ':'Spielweltzeit: ')+date(status.virtual_at);
                if (status.realtime) byId('access').textContent='Der Zugang zur Spielwelt erfolgt über das AdminCenter.';
                byId('preparation').textContent=(status.state==='running'&&status.phase==='preparing'?'Saisonvorbereitung: '+status.prepared+' von '+status.expected+' Ligaspielplänen erstellt. ':'')+(status.stale?'Seit mehr als fünf Minuten kein neuer gespeicherter Fortschritt.':'');
                byId('updated').textContent='Letzter gespeicherter Stand: '+date(status.updated_at);
                byId('error').hidden=true;
            } catch (_) {
                byId('error').textContent='Live-Aktualisierung derzeit nicht verfügbar. Letzter gespeicherter Stand bleibt sichtbar.';
                byId('error').hidden=false;
            } finally {setTimeout(tick,15000);}
        };
        setTimeout(tick,15000);
    })();
    </script>
    <noscript><meta http-equiv="refresh" content="30"></noscript>
    <?php else: ?>
    <p><?= $esc($label) ?></p>
    <?php if ($total>0 && $stage!=='restoring'): ?>
    <progress max="<?= $total ?>" value="<?= $processed ?>" aria-label="Verarbeitete Spieler"></progress>
    <p><strong><?= number_format(100*$processed/$total,1,',','.') ?> %</strong> · <?= number_format($processed,0,',','.') ?> von <?= number_format($total,0,',','.') ?> Spielern verarbeitet</p>
    <?php elseif ($stage==='restoring'): ?>
    <p><?= number_format($processed,0,',','.') ?> Spielerbuchungen noch zurückzusetzen</p>
    <?php else: ?>
    <progress aria-label="Update wird vorbereitet"></progress>
    <p>Fortschritt wird ermittelt.</p>
    <?php endif ?>
    <?php if (!empty($state['updated_at'])): ?>
    <p><small>Aktualisiert am <?= $esc((new DateTimeImmutable('@'.(int)$state['updated_at']))
        ->setTimezone(new DateTimeZone(getConfig('time_zone')?:'Europe/Berlin'))->format('d.m.Y H:i')) ?></small></p>
    <?php endif ?>
    <?php if (!empty($maintenanceEnd)): ?>
    <p>Voraussichtlich wieder verfügbar: <strong><?= $esc($formatTime($maintenanceEnd)) ?> Uhr</strong> (Schätzung)</p>
    <?php else: ?>
    <p>Voraussichtliche Freigabezeit: derzeit nicht verfügbar.</p>
    <?php endif ?>
    <p>Royal Matchday öffnet nach erfolgreicher Datenprüfung automatisch.</p>
    <?php endif ?>
    <?php if (!empty($adminRequest)): ?>
    <p><a href="<?= $esc($root.'/admin/index.php') ?>">Zur Leitstelle</a><?php if ($testProgress): ?> · <a href="<?= $esc($root.'/admin/index.php?site=rmd-test-season-center&section=run') ?>">Saisonprobelauf öffnen</a><?php endif ?></p>
    <?php endif ?>
</section>
</main></body></html>
