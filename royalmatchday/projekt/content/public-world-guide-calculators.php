<?php
if (!defined('BASE_FOLDER')) exit;

$json = static fn(array $data): string => json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
if ($chapter['widget']==='europe'):
    $europe = $guide['europe'];
    ?>
    <div class="pwg-calculator" data-world-calculator="europe" data-scenario="<?= $esc($json($europe['competitions'])) ?>">
        <h3>Internationaler Preisgeldrechner</h3>
        <p>Wähle die Bilanz und Platzierung der Ligaphase sowie die erreichte Runde. Die Rechnung umfasst Wettbewerbsprämien.</p>
        <div class="pwg-inputs">
            <label>Wettbewerb <select data-field="competition">
                <?php foreach ($europe['competitions'] as $code=>$competition): ?>
                    <option value="<?= $esc($code) ?>"><?= $esc($competition['name']) ?></option>
                <?php endforeach ?>
            </select></label>
            <label>Siege <input data-field="wins" type="number" min="0" max="8" step="1" value="6"></label>
            <label>Unentschieden <input data-field="draws" type="number" min="0" max="2" step="1" value="2"></label>
            <label>Platzierung in der Ligaphase <select data-field="placement">
                <?php foreach ($europe['placements'] as $i=>$place): ?><option value="<?= $i ?>"><?= $esc($place) ?></option><?php endforeach ?>
            </select></label>
            <label>Erreichte Runde <select data-field="round">
                <option value="-1">Ligaphase</option>
                <?php foreach ($europe['rounds'] as $i=>$round): ?><option value="<?= $i ?>"<?= $i===5?' selected':'' ?>><?= $esc($i===5?'Titelgewinn':$round) ?></option><?php endforeach ?>
            </select></label>
        </div>
        <dl class="pwg-results">
            <div><dt>Weg aus der Ligaphase</dt><dd data-output="qualification">Direkt ins Achtelfinale</dd></div>
            <div><dt>Niederlagen</dt><dd data-output="losses">0</dd></div>
            <div><dt>Teilnahme</dt><dd data-output="entry">8 Mio. €</dd></div>
            <div><dt>Spielprämien</dt><dd data-output="match">10 Mio. €</dd></div>
            <div><dt>Platzierungsprämie</dt><dd data-output="place">4 Mio. €</dd></div>
            <div><dt>Runden- und Titelprämien</dt><dd data-output="rounds">40 Mio. €</dd></div>
        </dl>
        <p class="pwg-total">Gesamtes Preisgeld <strong data-output="total" aria-live="polite">62.000.000 €</strong></p>
        <p class="pwg-note">Die Platzierung ist eine Eingabe. Tickets und Sponsoring können weitere Einnahmen bringen.</p>
    </div>
<?php else:
    $finance = $guide['finance'];
    $start = $finance['opening'];
    $million = static fn(int $amount): string => number_format($amount/1000,3,',','.').' Mio. €';
    $signed = static fn(int $amount): string => ($amount>=0?'+':'−').$million(abs($amount));
    $scenarios = [];
    foreach ($finance['clubs'] as [$club,$summary,$results,$income,$expenses,$insight]) {
        $revenue = array_sum($income);
        $cost = array_sum($expenses);
        $scenarios[$club] = ['opening'=>$start,'revenue'=>$revenue,'cost'=>$cost,'end'=>$start+$revenue-$cost];
    }
    $ranking = $scenarios;
    uasort($ranking,static fn($a,$b)=>$b['end']<=>$a['end']);
    $axisMax = (int) ceil(max(array_column($ranking,'end'))/10000)*10000;
    ?>
    <div class="pwg-season-examples">
        <h3>Sechs Vereine, sechs fiktive Saisonverläufe</h3>
        <p>Alle Beispiele starten in einer RMD-Spielzeit ab Saison 2 mit je 50 Mio. €. Die Wettbewerbsprämien folgen dem beschriebenen Modell. Individuelle TV-Zahlungen, Platzierungsprämien in Ligen mit abweichender Größe, Solidaritätsbeträge, sonstige Einnahmen und Kosten sind teilweise angenommen.</p>
        <?php foreach ($finance['clubs'] as [$club,$summary,$results,$income,$expenses,$insight]):
            $scenario = $scenarios[$club];
            $net = $scenario['revenue']-$scenario['cost'];
            ?>
            <details class="pwg-details pwg-example">
                <summary><span><?= $esc($club) ?><small><?= $esc($summary) ?></small></span><strong class="<?= $net<0?'pwg-loss':'pwg-gain' ?>"><?= $esc($signed($net)) ?></strong></summary>
                <p><?= $esc($results) ?></p>
                <div class="pwg-table-pair">
                <?php foreach ([['Saisoneinnahmen',$finance['incomeLabels'],$income,$scenario['revenue']],['Saisonausgaben',$finance['expenseLabels'],$expenses,$scenario['cost']]] as [$label,$labels,$amounts,$total]):
                    $rows = [];
                    foreach ($amounts as $index=>$amount) if ($amount) $rows[] = [$labels[$index],$million($amount)];
                    $rows[] = ['Gesamt',$million($total)];
                    $table([$label,['Position','Betrag'],$rows]);
                endforeach ?>
                </div>
                <p>Kontostand zu Saisonbeginn <strong><?= $esc($million($start)) ?></strong> · Saisonende <strong><?= $esc($million($scenario['end'])) ?></strong></p>
                <p><?= $esc($insight) ?></p>
            </details>
        <?php endforeach ?>
        <figure class="pwg-bars" aria-labelledby="pwg-chart-title">
            <figcaption id="pwg-chart-title">Kontostand vor und nach der Saison</figcaption>
            <p class="pwg-key"><span>Saisonbeginn</span><span>Saisonende mit Gewinn</span><span>Saisonende mit Verlust</span></p>
            <?php foreach ($ranking as $club=>$scenario): ?>
                <div class="pwg-bar-row">
                    <strong><?= $esc($club) ?></strong>
                    <?php foreach (['opening','end'] as $moment): $amount=$scenario[$moment]; ?>
                        <div class="pwg-bar-line"><span class="pwg-visually-hidden"><?= $moment==='opening'?'Saisonbeginn':'Saisonende' ?> </span>
                            <meter min="0" max="<?= $axisMax ?>" value="<?= $amount ?>" class="<?= $moment==='opening'?'pwg-start':($amount<$start?'pwg-negative':'pwg-positive') ?>"
                                aria-label="<?= $esc($club.($moment==='opening'?' · Saisonbeginn':' · Saisonende')) ?>"></meter><span><?= $esc($million($amount)) ?></span>
                        </div>
                    <?php endforeach ?>
                </div>
            <?php endforeach ?>
        </figure>
        <?php
        $comparison=[];
        foreach ($ranking as $club=>$scenario) {
            $percentage=($scenario['end']-$start)/$start*100;
            $comparison[]=[$club,$million($start),$million($scenario['end']),($percentage>=0?'+':'−').rtrim(rtrim(number_format(abs($percentage),2,',',''),'0'),',').' %'];
        }
        $table(['Alle Vereine im Vergleich',['Verein','Saisonbeginn','Saisonende','Veränderung'],$comparison]);
        ?>
        <p class="pwg-note">Reserveeinnahmen, weitere nationale Jugendprämien, Kreditverpflichtungen und offene Transferraten sind hier nicht separat erfasst. Bei Bayern sind 70 % der Youth-League-Prämien zweckgebunden. Die Beispiele zeigen mögliche Verläufe einer Saison.</p>
    </div>
    <div class="pwg-calculator" data-world-calculator="finance" data-scenario="<?= $esc($json(array_values($scenarios))) ?>">
        <h3>RMD Saison-Finanzrechner</h3>
        <p>Wähle ein Beispiel und ändere den Kontostand, die Einnahmen oder die Ausgaben.</p>
        <div class="pwg-inputs">
            <label>Beispielverein <select data-field="club"><?php foreach (array_keys($scenarios) as $i=>$club): ?>
                <option value="<?= $i ?>"><?= $esc($club) ?></option><?php endforeach ?></select></label>
            <label>Kontostand zu Saisonbeginn (Mio. €) <input data-field="opening" type="number" step="0.001" min="0" max="1000000" value="50"></label>
            <label>Gesamteinnahmen (Mio. €) <input data-field="revenue" type="number" step="0.001" min="0" max="1000000" value="<?= $scenarios[array_key_first($scenarios)]['revenue']/1000 ?>"></label>
            <label>Gesamtausgaben (Mio. €) <input data-field="cost" type="number" step="0.001" min="0" max="1000000" value="<?= $scenarios[array_key_first($scenarios)]['cost']/1000 ?>"></label>
        </div>
        <div class="pwg-total" aria-live="polite">
            <p>Saisonergebnis <strong data-output="net">+44,835 Mio. €</strong></p>
            <p>Kontostand am Saisonende <strong data-output="end">94,835 Mio. €</strong></p>
        </div>
        <button type="button" class="pw-button pw-light" data-reset>Beispiel zurücksetzen</button>
    </div>
<?php endif ?>
