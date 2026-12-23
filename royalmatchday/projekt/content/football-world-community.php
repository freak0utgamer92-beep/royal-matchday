<?php
$now = time();
$eventMode = $param('mode');
$communityTabs = [''=>'Übersicht','current'=>'Laufende Events','upcoming'=>'Kommende Events','mine'=>'Meine Teilnahme','archive'=>'Archiv'];
if (!isset($communityTabs[$eventMode])) $eventMode = '';
$visibleCups = array_filter($data['communityCups'] ?? [],static fn($cup)=>match ($eventMode) {
    'current'=>$cup['state']==='published' && (int)$cup['starts_at']<=$now && !$cup['results_published_at'],
    'upcoming'=>$cup['state']==='published' && (int)$cup['starts_at']>$now,
    'mine'=>(int)$cup['entered_club']>0,
    'archive'=>$cup['state']==='cancelled' || !empty($cup['results_published_at']),
    default=>true,
});
?>
<nav class="fw-switch fw-section-nav" aria-label="Community Events">
    <?php foreach ($communityTabs as $key=>$label): ?>
        <a <?= $eventMode===$key?'aria-current="page"':'' ?> href="<?= $e($url('community-events',['mode'=>$key])) ?>"><?= $e($label) ?></a>
    <?php endforeach ?>
    <?= $a($internal('awards-center'),'Abstimmungen und Awards') ?>
</nav>
<?php if (in_array($eventMode,['','upcoming'],true) && !empty($data['communityAgenda'])): ?>
<section class="fw-panel"><h3>Angekündigte Veranstaltungen</h3><?php
    $agenda=[];
    foreach ($data['communityAgenda'] as $entry) {
        $target = !empty($entry['show'])?$internal('home',['fmtv'=>$entry['show']]):($entry['url'] ?? '');
        $agenda[] = [$e(date('d.m.Y · H:i',$entry['at'])),$target?$a($target,$entry['title']):$e($entry['title'])];
    }
    $table(['Termin','Veranstaltung'],$agenda);
?></section>
<?php endif ?>
<section class="fw-panel" id="fw-community-cups">
    <h3>RMD Community Cups</h3>
    <?php if (!$data['cupsAvailable']): $noData('Der Turnierbereich ist derzeit nicht verfügbar.');
    elseif (!$visibleCups): $noData('Für diese Auswahl sind keine Turniere veröffentlicht.');
    else: ?>
        <div class="fw-cup-grid">
        <?php foreach ($visibleCups as $cup):
            $open = FootballWorldCommunityCups::open($cup,$now);
            $entered = (int)$cup['entered_club']>0;
            $full = (int)$cup['entrants']>=(int)$cup['capacity'];
            $date = [FootballWorldCommunityCups::class,'displayDate'];
            $state = match (true) {
                $cup['state']==='cancelled' => 'Abgesagt',
                $now<(int)$cup['registration_opens'] => 'Anmeldung ab '.$date((int)$cup['registration_opens']),
                $open && $full => 'Ausgebucht',
                $open => 'Anmeldung offen',
                default => 'Anmeldung beendet',
            };
        ?>
            <article id="fw-cup-<?= (int)$cup['id'] ?>" class="fw-cup">
                <header><h4><?= $e($cup['title']) ?></h4><span class="fw-cup-state"><?= $e($state) ?></span></header>
                <dl>
                    <div><dt>Turnierbeginn</dt><dd><?= $e($date((int)$cup['starts_at'])) ?></dd></div>
                    <div><dt>Anmeldeschluss</dt><dd><?= $e($date((int)$cup['registration_closes'])) ?></dd></div>
                    <div><dt>Plätze belegt</dt><dd><?= (int)$cup['entrants'] ?> / <?= (int)$cup['capacity'] ?></dd></div>
                </dl>
                <?php if ($entered): ?><p><strong><?= $cup['state']==='cancelled' ? 'Deine Anmeldung vor der Absage.' : 'Dein Verein ist angemeldet.' ?></strong> <?= $e($cup['entered_club_name'] ?? '') ?></p><?php endif ?>
                <details><summary>Turnierregeln und Ablauf</summary><p class="fw-cup-copy"><?= $e($cup['rules']) ?></p></details>
                <?php if ($cup['results_published_at']): ?>
                    <details open><summary>Veröffentlichte Ergebnisse</summary><p class="fw-cup-copy"><?= $e($cup['results']) ?></p></details>
                <?php endif ?>
                <?php if ($open && ($entered || (!$full && $data['cupClub']))): ?>
                    <form method="post" action="<?= $e($internal(FootballPortalRoutes::DATABASE,['section'=>'community-events','action'=>'rmd-cup-entry'])) ?>">
                        <input type="hidden" name="csrf" value="<?= $e($data['cupToken']) ?>">
                        <input type="hidden" name="cup_id" value="<?= (int)$cup['id'] ?>">
                        <input type="hidden" name="entry" value="<?= $entered?'leave':'join' ?>">
                        <button class="fw-action" type="submit"><?= $entered?'Anmeldung zurückziehen':'Verein anmelden' ?></button>
                    </form>
                <?php elseif ($open && !$full): ?><p class="fw-note">Für die Anmeldung brauchst du einen betreuten Profiverein.</p><?php endif ?>
            </article>
        <?php endforeach ?>
        </div>
    <?php endif ?>
</section>

