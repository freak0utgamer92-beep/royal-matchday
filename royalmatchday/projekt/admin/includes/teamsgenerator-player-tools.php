<?php
$toolNotice=$_SESSION['rmd_player_tools_notice']??null;
unset($_SESSION['rmd_player_tools_notice']);
$toolClubs=RmdSpotlightService::query($db,"SELECT id,name FROM verein WHERE COALESCE(parent_club_id,0)=0
    AND COALESCE(is_reserve,0)=0 AND COALESCE(nationalteam,0)=0 ORDER BY name,id");
?>
<?php if ($toolNotice): ?>
    <p role="status" class="alert alert-<?=acEsc($toolNotice[0])?>"><?=acEsc($toolNotice[1])?></p>
<?php endif; ?>
<div class="tg-source-grid">
    <section class="tg-source-card">
        <h3>Kaderexport</h3>
        <p>Spielerdaten und Attribute für Profis, Reserve und Jugend als CSV.</p>
        <form method="get" action="index.php" data-ac-ignore-dirty="1">
            <input type="hidden" name="site" value="teamsgenerator">
            <label>Verein
                <select class="form-control" name="club_player_csv" required>
                    <option value="">Verein auswählen …</option>
                    <?php foreach ($toolClubs as $toolClub): ?>
                        <option value="<?=(int)$toolClub['id']?>"><?=acEsc($toolClub['name'])?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button type="submit" class="btn btn-primary">Kader als CSV herunterladen</button>
        </form>
    </section>
    <section class="tg-source-card">
        <h3>Spielerzustand der gesamten Spielwelt</h3>
        <p>Die Aktionen gelten für alle Spieler im Herrenbereich und in der Jugend.</p>
        <?php foreach (PlayerAdminToolsService::RESET_LABELS as $toolAction=>$toolLabel): ?>
            <form method="post" action="index.php?site=teamsgenerator" data-ac-ignore-dirty="1">
                <?=acActionField($_SESSION['admincenter_csrf'])?>
                <input type="hidden" name="player_world_reset" value="<?=acEsc($toolAction)?>">
                <label class="tg-check"><input type="checkbox" name="player_world_confirm" value="1" required> Änderung für alle Spieler bestätigen</label>
                <button type="submit" class="btn btn-secondary"><?=acEsc($toolLabel)?></button>
            </form>
        <?php endforeach; ?>
    </section>
</div>
