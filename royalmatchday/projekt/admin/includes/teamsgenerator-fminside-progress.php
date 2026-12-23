<?php
$queue=$fmInput['profile_queue'];
?>
<section class="ac-settings-card tg-source-card">
    <h3>Kadervorschau fortsetzen</h3>
    <p><?= (int)$queue['cursor'] ?> von <?=count($queue['ids'])?> fehlenden Spielerprofilen verarbeitet.</p>
    <?php if ($queue['pause']!==''): ?><p class="alert alert-warning"><?=acEsc($queue['pause'])?></p><?php endif; ?>
    <form method="post" data-fm-profile-progress action="<?=acEsc($progressAction)?>">
        <?php foreach ($progressFields as $name=>$value): ?>
            <input type="hidden" name="<?=acEsc($name)?>" value="<?=acEsc($value)?>">
        <?php endforeach; ?>
        <button type="submit" class="btn btn-primary">Nächste Spielerprofile prüfen</button>
    </form>
</section>

<script defer src="js/teamsgenerator-fminside-progress.js?v=1"></script>
