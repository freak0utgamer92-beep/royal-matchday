<?php
$detailStrength=static fn($value):string=>is_numeric($value)?number_format((float)$value,4,',',''):'—';
?>
<dl>
    <dt>Reale Ligareferenz 2026/27</dt><dd><?=acEsc($ratingDetails['competition']??$ratingDetails['league']??'—')?>
        <?php if (isset($ratingDetails['lqi'])): ?> · LQI <?=acEsc(PlayerRatingService::format((float)$ratingDetails['lqi']))?><?php endif; ?></dd>
    <?php if (isset($ratingDetails['previous'])): ?>
    <dt>Bisherige Stärke</dt><dd><?=acEsc(PlayerRatingService::format($ratingDetails['previous']))?></dd>
    <?php endif; ?>
    <?php if (isset($ratingDetails['fm']) || isset($ratingDetails['fm_original'])): ?>
    <dt>FMInside-Rohstärke</dt><dd><?=acEsc(PlayerRatingService::format($ratingDetails['fm']??$ratingDetails['fm_original']))?></dd>
    <?php endif; ?>
    <dt>Ligakalibrierung</dt><dd><?=acEsc($detailStrength($ratingDetails['league_adjustment']??null))?>
        <?php if (isset($ratingDetails['sample_used'])): ?>
            · <?=(int)$ratingDetails['sample_used']?> von <?=(int)$ratingDetails['sample_size']?> FMInside-Beobachtungen verwendet
        <?php else: ?> · <?=(int)($ratingDetails['sample_size']??0)?> FMInside-Beobachtungen<?php endif; ?>
        <?php if (!empty($ratingDetails['sample_reason'])): ?><br><?=acEsc($ratingDetails['sample_reason'])?><?php endif; ?></dd>
    <dt>Marktwertkorrektur</dt><dd><?=acEsc($detailStrength($ratingDetails['market_adjustment']??null))?>
        <?php if (!empty($ratingDetails['market_value'])): ?>
            · <?=acEsc(number_format((float)$ratingDetails['market_value'],0,',','.'))?> € · <?=acEsc($ratingDetails['market_source']??'Transfermarkt')?>
            · <?=acEsc(($ratingDetails['market_date']??'')?:'Bestandswert ohne historisches Datum')?>
        <?php endif; ?></dd>
    <dt>Marktwertbasierte Bewertung</dt><dd><?=acEsc($detailStrength($ratingDetails['market']??null))?>
        <?php if (isset($ratingDetails['market_signal'])): ?> · Bereinigtes Marktsignal <?=acEsc($detailStrength($ratingDetails['market_signal']))?><?php endif; ?>
        <?php if (!empty($ratingDetails['market_peer_count'])): ?>
            · <?=(int)$ratingDetails['market_peer_count']?> Liga-Vergleichswerte nach Alter und Position
            · Korrektur <?=acEsc($detailStrength($ratingDetails['market_peer_offset']))?>
        <?php endif; ?></dd>
    <?php if (!empty($ratingDetails['market_trace'])): $trace=$ratingDetails['market_trace']; ?>
    <dt>Berechnung des Marktsignals</dt><dd>
        Ursprünglich <?=acEsc($detailStrength($trace['raw_signal']))?> · Altersfaktor <?=acEsc($detailStrength($trace['age_factor']))?>
        · Positionsfaktor <?=acEsc($detailStrength($trace['position_factor']))?>
        · Alters- und Positionsbereinigt <?=acEsc($detailStrength($trace['age_position_signal']))?>
        <?php if (isset($trace['league_effect'])): ?> · Direkter Ligaeffekt <?=acEsc($detailStrength($trace['league_effect']))?><?php endif; ?>
        · Faktor für Datenstand <?=acEsc($detailStrength($trace['date_support']))?>
        <?php if ($trace['approved_undated']): ?> · Bestandswert ohne historischen Marktwertstichtag<?php endif; ?>
        <?php if (isset($trace['league_effect'],$ratingDetails['fm_calibrated'])): ?><br>Historisches Modell mit 45 % Marktsignal und 55 % FMInside-Anker.<?php endif; ?>
    </dd>
    <?php endif; ?>
    <dt>Leistungskorrektur</dt><dd><?=acEsc($detailStrength($ratingDetails['performance_adjustment']??null))?>
        <?php if (!empty($ratingDetails['minutes'])): ?> · <?= (int)$ratingDetails['minutes'] ?> erfasste Spielminuten<?php endif; ?></dd>
    <dt>RMD-Zielstärke</dt><dd><?=acEsc($detailStrength($ratingDetails['target']??null))?></dd>
    <dt>Attributbasierte RMD-Basisstärke</dt><dd><?=acEsc($detailStrength($ratingDetails['basis']??null))?></dd>
    <?php if (isset($ratingDetails['weights'])): $weights=$ratingDetails['weights']; ?>
    <dt>Angewendete Gewichtung</dt><dd>FMInside <?=acEsc(number_format($weights['fm'],1,',',''))?> % · Marktwert <?=acEsc(number_format($weights['market'],1,',',''))?> %
        · Leistung <?=acEsc(number_format($weights['performance'],1,',',''))?> % · RMD-Referenz <?=acEsc(number_format($weights['reference'],1,',',''))?> %</dd>
    <?php endif; ?>
</dl>
<?php if (!empty($ratingDetails['market_trial'])): $trial=$ratingDetails['market_trial']; ?>
<p><strong>Vergleichskurve · nur Vorschau</strong>
    · Marktsignal <?=acEsc($detailStrength($trial['market']))?>
    · Zielstärke <?=acEsc($detailStrength($trial['target']))?>
    · Attributbasis <?=acEsc($detailStrength($trial['basis']??null))?>
    · Potenzial <?=acEsc(PlayerRatingService::format($trial['potential']??null))?>
</p>
<?php endif; ?>
<?php if (isset($ratingDetails['potential']) && is_array($ratingDetails['potential'])):
    $potential=$ratingDetails['potential'];
    $previous=$potential['previous']??0;
?>
<dl>
    <dt>Bisheriges RMD-Potenzial</dt><dd><?=acEsc(PlayerRatingService::format($previous>0?(float)$previous:null))?></dd>
    <dt>FMInside-Karrierepotenzial</dt><dd><?=acEsc(PlayerRatingService::format($potential['fm_potential']))?></dd>
    <dt>FMInside-Entwicklungsspielraum</dt><dd><?=acEsc(PlayerRatingService::format($potential['fm_room']))?></dd>
    <dt>Entwicklungsfaktoren</dt><dd>Alter <?=acEsc($potential['age']?:'—')?> · Alterskurve <?=acEsc($detailStrength($potential['age_scale']))?>
        · Positionsfaktor <?=acEsc($detailStrength($potential['position_factor']))?>
        <?php if ($potential['consumed_room']!==null): ?> · Angerechnete Stärkekorrektur <?=acEsc($detailStrength($potential['consumed_room']))?><?php endif; ?></dd>
    <dt>Neues RMD-Potenzial</dt><dd><?=acEsc(PlayerRatingService::format($potential['potential']))?> · Spielraum <?=acEsc(PlayerRatingService::formatChange($potential['room']))?>
        <?php if ($previous>0): ?> · Änderung <?=acEsc(PlayerRatingService::formatChange($potential['potential']-$previous))?><?php endif; ?></dd>
    <dt>Bewertungsgrundlage</dt><dd><?=acEsc($potential['quality'])?> · PotentialRating <?=acEsc($potential['version'])?></dd>
</dl>
<?php endif; ?>
<?php if (!empty($ratingDetails['flags'])): ?><p><?=acEsc(implode(' · ',$ratingDetails['flags']))?></p><?php endif; ?>
