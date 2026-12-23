<?php
$tactics = $data['tactics'];
$previousTactics = $data['previousTactics'] ?? [];
$talents = $data['talentAnalysis'];
$previousTalents = $data['previousTalent'] ?? [];
$previousLabel = $data['previousAnalysisName'] ?? '';
$formatPercent = static fn($numerator,$total): string=>$total ? $n(100*$numerator/$total,1).' %' : '—';
$trendRows = static function (array $current,array $previous) use ($e,$n,$formatPercent,$previousLabel): array {
    $labels = array_slice(array_keys($current+$previous),0,8);
    $total = array_sum($current);
    $previousTotal = array_sum($previous);
    $rows = [];
    foreach ($labels as $label) {
        $row = [$e($label),$n($current[$label] ?? 0),$e($formatPercent($current[$label] ?? 0,$total))];
        if ($previousLabel!=='') {
            $row[] = $e($formatPercent($previous[$label] ?? 0,$previousTotal));
            $row[] = $e($total && $previousTotal
                ? $n(100*(($current[$label] ?? 0)/$total-($previous[$label] ?? 0)/$previousTotal),1).' Pp.'
                : '—');
        }
        $rows[] = $row;
    }
    return $rows;
};
$headers = ['Einstellung','Einsätze','Anteil'];
if ($previousLabel!=='') array_push($headers,$previousLabel,'Entwicklung');
?>
<div class="fw-grid">
    <section class="fw-panel" id="fw-tactics"><h3>Taktische Entwicklungen</h3>
        <h4 class="fw-analysis-label">Formationen</h4>
        <?php $table($headers,$trendRows($tactics['formations'],$previousTactics['formations'] ?? [])); ?>
        <h4 class="fw-analysis-label">Spielstile</h4>
        <?php $table($headers,$trendRows($tactics['styles'],$previousTactics['styles'] ?? [])); ?>
        <h4 class="fw-analysis-label">Hohes Pressing nach Spielzone</h4>
        <?php
        $pressRows = [];
        foreach ($tactics['covered'] as $label=>$sample) {
            $high = $tactics['pressing'][$label] ?? 0;
            $row = [$e($label),$n($sample),$e($formatPercent($high,$sample))];
            if ($previousLabel!=='') $row[] = $e($formatPercent($previousTactics['pressing'][$label] ?? 0,$previousTactics['covered'][$label] ?? 0));
            $pressRows[] = $row;
        }
        $pressHeader = ['Zone','Gespeicherte Einstellungen','Anteil hoch'];
        if ($previousLabel!=='') $pressHeader[] = $previousLabel;
        $table($pressHeader,$pressRows);
        ?>
        <p class="fw-note">Ausgewertet werden gespeicherte Einstellungen beider Teams in abgeschlossenen Ligaspielen. Spielstile zählen je Spielzone.</p>
    </section>
    <section class="fw-panel" id="fw-talent-analysis"><h3>Talententwicklung</h3>
        <?php if (!$talents): $noData('Für diese Saison sind keine auswertbaren Einsatzdaten vorhanden.');
        else:
            $measures = [
                'U21 mit Ligaeinsatz'=>[$talents['players'],$previousTalents['players'] ?? null],
                'Erfasste U21-Ligaminuten'=>[$talents['minutes'],$previousTalents['minutes'] ?? null],
                'U21-Anteil an erfassten Minuten'=>[
                    $formatPercent($talents['minutes'],$talents['totalMinutes']),
                    $formatPercent($previousTalents['minutes'] ?? 0,$previousTalents['totalMinutes'] ?? 0)],
                'Akademieübernahmen in die U19'=>[$talents['promotions'],$previousTalents['promotions'] ?? null],
            ];
            $measureRows = [];
            foreach ($measures as $measure=>[$current,$previous]) {
                $row = [$e($measure),$e(is_string($current) ? $current : $n($current))];
                if ($previousLabel!=='') $row[] = $e(is_string($previous) ? $previous : $n($previous));
                $measureRows[] = $row;
            }
            $measureColumns = ['Kennzahl','Ausgewählte Saison'];
            if ($previousLabel!=='') $measureColumns[] = $previousLabel;
            $table($measureColumns,$measureRows);
            $ageRows = [];
            foreach (['U21','21–24','25–29','30+'] as $age) {
                if (!isset($talents['age'][$age]) && !isset($previousTalents['age'][$age])) continue;
                $row = [$e($age),$n($talents['age'][$age] ?? 0)];
                if ($previousLabel!=='') $row[] = $previousTalents ? $n($previousTalents['age'][$age] ?? 0) : '—';
                $ageRows[] = $row;
            }
            $ageColumns = ['Altersgruppe','Spieler'];
            if ($previousLabel!=='') $ageColumns[] = $previousLabel;
            ?>
            <h4 class="fw-analysis-label">Altersstruktur der Ligaspieler</h4>
            <?php $table($ageColumns,$ageRows); ?>
            <h4 class="fw-analysis-label">U21-Nationen nach Einsatzminuten</h4>
            <?php
            $nationRows = [];
            foreach (array_slice($talents['nations'],0,10,true) as $nation=>$item) {
                $nationRows[] = [$e($nation),$n($item['players']),$n($item['minutes'])];
            }
            $table(['Nation','Spieler','Ligaminuten'],$nationRows);
        endif ?>
        <p class="fw-note">Die Altersgruppen verwenden das Geburtsdatum zum Saisonstart. Die Auswertung erfasst Spieler mit gültigem Geburtsdatum und dokumentierten Ligaminuten.</p>
        <p class="fw-more"><?= $a($url('rankings',['mode'=>'talents']),'Zur Talentrangliste →') ?></p>
    </section>
</div>
<section class="fw-panel" id="fw-power-overview">
    <h3>RMD Club Power Index</h3>
    <?php
    $powerRows=[];
    foreach (array_slice($data['power'],0,5) as $rank=>$item) {
        $powerRows[] = [$rank+1,$clubLink($item),$e($n($item['score'],2)),$n($item['matches'])];
    }
    $table(['Rang','Verein','Index','Ligaspiele'],$powerRows);
    ?>
    <p class="fw-more"><?= $a($url('rankings',['mode'=>'power']),'Zur Rangliste und Gewichtung →') ?></p>
</section>

