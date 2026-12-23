            <section class="fw-panel">
                <h3>Nationen entdecken</h3>
                <?php $atlas = json_decode(file_get_contents(BASE_FOLDER.'/content/rmd-football-atlas.json'),true);
                $layer = in_array($param('layer'),['clubs','value'],true) ? $param('layer') : 'clubs';
                $peak = max(1,max(array_column($nations,$layer) ?: [0]));
                ?>
                <nav class="fw-switch" aria-label="Kartenebene">
                    <?php foreach (['clubs'=>'Vereine','value'=>'Kaderwert'] as $key=>$label): ?>
                    <a <?= $layer===$key?'aria-current="true"':'' ?> href="<?= $e($url('nations',['layer'=>$key])).'#football-world-atlas' ?>"><?= $e($label) ?></a>
                    <?php endforeach ?>
                </nav>
                <svg id="football-world-atlas" class="fw-map rfd-nation-map" viewBox="324 42 150 88" role="group" aria-label="Europakarte mit den RMD-Wettbewerbsnationen">
                <?php foreach ($atlas['countries'] as [$code,$path]):
                    if ($code==='GB' && !isset($nations['GB']) && isset($nations['GB-ENG'])) $code='GB-ENG';
                    $item = $nations[$code] ?? null;
                    if (!$item): ?><path class="fw-map-inactive" d="<?= $e($path) ?>" aria-hidden="true"/><?php else:
                        $value = $item[$layer] ?? null;
                        $class = $value===null?'fw-level-0':'fw-level-'.max(1,min(5,(int)ceil(5*$value/($layer==='score'?100:$peak))));
                    ?><a class="<?= $e($class) ?>" role="link" tabindex="0" href="<?= $e($url('nations',['nation'=>$code])) ?>" aria-label="<?= $e($item['name']) ?>">
                        <title><?= $e($item['name'].' · '.($layer==='value'?$money($value):$n($value,$layer==='score'?2:0))) ?></title>
                        <path d="<?= $e($path) ?>"/></a><?php endif;
                endforeach ?>
                <?php $markers=['GB-SCT'=>[350,51],'GB-ENG'=>[351,62],'DE'=>[381,73],'NL'=>[368,67],'BE'=>[366,75],'FR'=>[360,86],'ES'=>[350,101],'PT'=>[340,105],'CH'=>[379,87],'AT'=>[394,87],'IT'=>[391,98],'TR'=>[433,106]];
                foreach ($data['configuredNations']??[] as $code=>$label):
                    if (!isset($markers[$code])) continue; [$x,$y]=$markers[$code]; $flag='img/fmpad-flags/'.strtolower($code).'.svg';
                    ?><a href="<?= $e($url('nations',['nation'=>$code])) ?>" aria-label="<?= $e($label) ?>"><title><?= $e($label) ?></title>
                    <rect x="<?= $x-4 ?>" y="<?= $y-3 ?>" width="8" height="6" rx="1" fill="white" stroke="#7191af" stroke-width=".3"/>
                    <?php if (is_file(BASE_FOLDER.'/'.$flag)): ?><image href="<?= $e($root.$flag) ?>" x="<?= $x-3 ?>" y="<?= $y-2 ?>" width="6" height="4"/><?php else: ?><text x="<?= $x ?>" y="<?= $y+1 ?>" text-anchor="middle" font-size="2.4"><?= $e($code) ?></text><?php endif ?>
                    </a><?php endforeach ?>
                </svg>
                <p class="fw-note"><?= count($data['configuredNations']??[]) ?> konfigurierte RMD-Wettbewerbsnationen · Karte: <a href="https://www.naturalearthdata.com/about/terms-of-use/">Natural Earth</a></p>
                <div class="fw-switch"><?php foreach ($data['configuredNations']??[] as $code=>$label): ?><a href="<?= $e($url('nations',['nation'=>$code])) ?>"><?= $e($label) ?></a><?php endforeach ?></div>
            </section>
