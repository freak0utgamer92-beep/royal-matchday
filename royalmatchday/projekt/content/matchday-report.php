<article class="rmd-matchday-report" lang="de" style="box-sizing:border-box;width:100%;color:#1c2b45;background:#eaf3fc;padding:clamp(8px,2vw,18px);border-radius:14px;line-height:1.55;overflow-wrap:anywhere">
    <header style="<?= $card ?>;background-image:linear-gradient(90deg,#fff 52%,rgba(255,255,255,.82) 75%,rgba(255,255,255,.45)),url('<?= $e($cover) ?>');background-size:cover;background-position:center">
        <p style="margin:0;color:#526486">News aus der Spielwelt · <?= $review?'Nachbericht':'Vorbericht' ?><?php if (!empty($news['fictional'])): ?> · Fiktiver Testbericht<?php elseif (!empty($news['test'])): ?> · Interner Testbericht<?php elseif (!empty($news['draft'])): ?> · Entwurf<?php endif ?></p>
        <div style="display:flex;align-items:flex-start;gap:14px;margin-top:8px">
            <?php if ($logo): ?><?= $photo($root.$logo,$name,56) ?><?php endif ?>
            <div style="min-width:0"><strong style="color:#a90e29"><?= $e($name.' · '.$round) ?></strong>
                <h1 style="color:#0b1730;font-size:clamp(22px,3vw,34px);line-height:1.14;margin:.2em 0 .5em"><?= $e($news['title']) ?></h1>
                <?php $meta=array_filter([$news['season']??'',!empty($news['created_at'])?date('d.m.Y',(int)$news['created_at']):'', $news['author']??'']); ?>
                <?php if ($meta): ?><p style="margin:0 0 .8em;color:#526486"><small><?= $e(implode(' · ',$meta)) ?></small></p><?php endif ?>
                <?php foreach ($intro as $body): ?><?= $paragraphs($body) ?><?php endforeach ?>
            </div>
        </div>
    </header>
    <h2 style="margin:0 0 10px 0;color:#0b1730;font-size:1.3em">Alle Begegnungen · <?= count($matches) ?> von <?= count($fixtures) ?></h2>
    <?php foreach ($matches as $i=>$match): ?>
        <section class="rmd-matchday-fixture" style="<?= $card ?>;border-left:4px solid #c8102e">
            <p style="margin:0;color:#526486;font-size:.9em"><?= $e($name.' · '.$round.' · Spiel '.($i+1).'/'.count($fixtures)) ?><?php if (!empty($match['match_datetime'])): ?> · <?= $e($match['match_datetime']) ?> Uhr<?php endif ?><?php if (!empty($match['stadium_name'])): ?> · <?= $e($match['stadium_name']) ?><?php endif ?></p>
            <div style="display:grid;grid-template-columns:minmax(0,1fr) minmax(50px,.55fr) minmax(0,1fr);align-items:center;text-align:center;gap:6px;margin:18px 0">
                <?php foreach (['home','away'] as $side): ?>
                    <?php if ($side==='away'): ?><div><strong style="font-size:clamp(21px,4vw,37px);line-height:1.12;color:#0b1730"><?= $review && !empty($match['score'])?$e($match['score']):'VS' ?></strong><br><small><?= $review?(!empty($match['score'])?'Endstand':'Ergebnis offen'):'Ansetzung' ?></small><?php if ($review && !empty($match['halftime'])): ?><br><small>Halbzeit <?= $e($match['halftime']) ?></small><?php endif ?></div><?php endif ?>
                    <div><?= $photo($match[$side.'_logo_url']??null,$match[$side.'_name']??'',56) ?><br><strong><?= $e($match[$side.'_name']??'') ?></strong>
                        <?php if (!$review && ($rank=$match[$side.'_standing'])): ?><br><small><?= (int)$rank['rank'] ?>. Platz · <?= (int)$rank['pts'] ?> Punkte</small><?php endif ?>
                        <?php if (!$review && !empty($match[$side.'_form'])): ?><br><small>Form <?= $e(implode(' · ',$match[$side.'_form'])) ?></small><?php endif ?></div>
                <?php endforeach ?>
            </div>
            <div style="border-top:1px solid #d3deec;padding-top:15px">
                <h3 style="color:#0b1730;font-size:1.17em;line-height:1.35;margin:0 0 .6em"><?= $e($match['heading']) ?></h3>
                <?= $paragraphs($match['text']) ?>
                <?php if ($review && !empty($match['postgame_detail_lines'])): ?><div style="background:#eff5fb;border-radius:8px;padding:10px 12px;margin:.45em 0"><strong>Spielereignisse</strong><ul style="margin:.3em 0;padding-left:1.3em"><?php foreach ($match['postgame_detail_lines'] as $line): if (trim($line)==='Tore:') continue; ?><li><?= $e(trim($line)) ?></li><?php endforeach ?></ul></div><?php endif ?>
                <?php if ($review && !empty($match['discipline'])): ?><p style="font-size:.85em;color:#526486"><?php foreach (['yellow_cards'=>'Gelbe Karten','red_cards'=>'Rote Karten','penalties'=>'Elfmeter','var_decisions'=>'VAR-Entscheidungen'] as $key=>$label): ?><?= $e($label) ?> <strong><?= (int)$match['discipline'][$key] ?></strong> &nbsp;<?php endforeach ?></p><?php endif ?>
                <?php if (!empty($match['match_id'])): ?><a style="color:#173e70" href="<?= $e($url('match',(int)$match['match_id'])) ?>"><?= $review?'Zum Spielbericht':'Zur Spielvorschau' ?> →</a><?php endif ?>
            </div>
        </section>
    <?php endforeach ?>
    <?php if (!empty($metrics['matches']) || $highlights): ?>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,360px),1fr));gap:12px;align-items:stretch">
        <?php if (!empty($metrics['matches'])): ?>
        <section class="rmd-matchday-metrics" style="<?= $card ?>;padding:14px">
            <h2 style="margin:0 0 12px;color:#0b1730;font-size:1.15em;border-left:4px solid #c8102e;padding-left:9px"><?= $e($round) ?> in Zahlen</h2>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,76px),1fr));gap:6px">
            <?php foreach (['matches'=>['Spiele','icon-calendar','#526486'],'goals'=>['Tore','icon-trophy','#526486'],'audience'=>['Zuschauer','icon-group','#526486'],'yellow_cards'=>['Gelbe Karten','icon-stop','#e5a900'],'red_cards'=>['Rote Karten','icon-stop','#c8102e'],'penalties'=>['Elfmeter','icon-circle','#526486'],'var_decisions'=>['VAR-Entscheidungen','icon-facetime-video','#c8102e']] as $key=>[$label,$icon,$color]): ?>
                <div style="text-align:center;background:#f8fbff;border:1px solid #d3deec;border-radius:8px;padding:8px 3px;min-width:0">
                    <i class="<?= $icon ?>" aria-hidden="true" style="color:<?= $color ?>;font-size:1.5em;display:block;margin:4px 0"></i>
                    <strong style="display:block;font-size:1.12em;color:#0b1730"><?= !isset($metrics[$key])?'—':number_format((int)$metrics[$key],0,',','.') ?></strong>
                    <small style="font-size:.77em"><?= $label ?></small>
                </div>
            <?php endforeach ?>
            </div>
        </section>
        <?php endif ?>
        <?php if ($highlights): ?>
        <section class="rmd-matchday-highlights" style="<?= $card ?>;padding:14px">
            <h2 style="margin:0 0 12px;color:#0b1730;font-size:1.15em;border-left:4px solid #c8102e;padding-left:9px">Highlights des Spieltags</h2>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,130px),1fr));gap:8px">
                <?php foreach ($highlights as $highlight): ?>
                    <div style="padding:10px;text-align:center;border:1px solid #d3deec;border-radius:8px;background:#fff">
                        <i class="icon-star" style="color:#c8102e;font-size:1.6em" aria-hidden="true"></i><br>
                        <small style="color:#526486;font-weight:700"><?= $e($highlight['label']) ?></small><br>
                        <strong style="color:#0b1730"><?= $e($highlight['title']) ?></strong>
                        <?php if (!empty($highlight['club'])): ?><div><?= $e($highlight['club']) ?></div><?php endif ?>
                        <small><?= $e($highlight['detail']) ?></small>
                    </div>
                <?php endforeach ?>
            </div>
        </section>
        <?php endif ?>
    </div>
    <?php endif ?>
    <?php if ($standings): ?><section style="<?= $card ?>"><h2 style="margin:0 0 .5em;color:#0b1730;font-size:1.3em"><?= $review?'Tabelle nach dem ':'Tabelle vor dem ' ?><?= $e($round) ?></h2><div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse;text-align:right;font-size:.91em;white-space:nowrap">
        <thead style="background:#eaf3fc"><tr><?php foreach (['#','Verein','Sp','S','U','N','Tore','+/−','Pkt','Form','Trend'] as $column): ?><th scope="col" style="padding:7px;<?= $column==='Verein'?'text-align:left':'' ?>"><?= $e($column) ?></th><?php endforeach ?></tr></thead>
        <tbody>
        <?php foreach ($standings as $row):
            $marker=LeagueTablePresentationService::markerForPlace($row['rank'],$markers);
            $trend=($previousRanks[$row['team_id']??$row['rank_key']??0]??$row['rank'])-$row['rank'];
            $zoneColors=['meister'=>'#168248','cl'=>'#168248','el'=>'#82b638','ecl'=>'#3294dc','up'=>'#168248','down'=>'#c8102e'];
            $zoneColor=$zoneColors[$marker['zone']??'']??($marker['color']??'transparent');
        ?>
            <tr style="border-bottom:1px solid #dbe5f1">
                <td style="padding:6px;border-left:4px solid <?= $e($zoneColor) ?>;font-weight:700" title="<?= $e($marker['name']??'') ?>"><?= $row['rank'] ?></td>
                <td style="text-align:left;padding:6px"><?= $photo($row['logo_url'],$row['name'],18) ?> <?php if (!empty($row['team_id'])): ?><a style="color:#173e70" href="<?= $e($url('team',(int)$row['team_id'])) ?>"><?= $e($row['name']) ?></a><?php else: ?><?= $e($row['name']) ?><?php endif ?></td>
                <?php foreach ([$row['played'],$row['wins'],$row['draws'],$row['losses'],$row['gf'].':'.$row['ga'],$row['gd']] as $value): ?><td style="padding:6px"><?= $e($value) ?></td><?php endforeach ?>
                <td style="padding:6px;font-weight:700"><?= $e($row['pts']) ?></td>
                <td style="padding:6px"><?php foreach ($row['form'] as $result): ?><span style="display:inline-block;text-align:center;min-width:1.2em;margin:1px;padding:0 3px;border-radius:3px;color:#fff;background:<?= ['S'=>'#168248','U'=>'#737d89','N'=>'#c8102e'][$result]??'#737d89' ?>;font-weight:700"><?= $e($result) ?></span><?php endforeach ?><?= !$row['form']?'—':'' ?></td>
                <td style="padding:6px;font-weight:700;color:<?= $trend>0?'#168248':($trend<0?'#c8102e':'#526486') ?>"><?= $trend?($trend>0?'↑ ':'↓ ').sprintf('%+d',$trend):'—' ?></td>
            </tr>
        <?php endforeach ?>
        </tbody>
    </table></div>
    <?php if ($markers): ?><ul style="display:flex;flex-wrap:wrap;gap:6px 16px;list-style:none;padding:0;margin:12px 0 0"><?php foreach ($markers as $marker): ?><li style="border-left:4px solid <?= $e($zoneColors[$marker['zone']??'']??$marker['color']) ?>;padding-left:6px"><?= $e($marker['name']) ?></li><?php endforeach ?></ul><?php endif ?>
    </section><?php endif ?>
    <?php if ($next): ?><section style="<?= $card ?>"><h2 style="margin:0 0 .5em;color:#0b1730;font-size:1.3em"><?= $e($nextTitle) ?></h2>
        <?php foreach ($next as $match): ?>
            <div style="border-bottom:1px solid #dbe5f1;padding:9px 0">
                <small style="display:block;text-align:center"><?= $e($match['date_label']) ?></small>
                <div style="display:grid;grid-template-columns:minmax(0,1fr) 40px minmax(0,1fr);align-items:center;text-align:center">
                    <strong><?= $photo($match['home_logo_url'],$match['home_name'],30) ?> <?= $e($match['home_name']) ?></strong>
                    <?php if (!empty($match['id'])): ?><a href="<?= $e($url('match',(int)$match['id'])) ?>" aria-label="<?= $e($match['home_name'].' gegen '.$match['away_name']) ?>">VS</a><?php else: ?><span>VS</span><?php endif ?>
                    <strong><?= $photo($match['away_logo_url'],$match['away_name'],30) ?> <?= $e($match['away_name']) ?></strong>
                </div>
            </div>
        <?php endforeach ?>
    </section><?php endif ?>
    <?php if ($after): ?><section style="<?= $card ?>"><h2 style="margin:0 0 .5em;color:#0b1730;font-size:1.3em">Ausblick</h2><?php foreach ($after as $body) echo $paragraphs($body); ?></section><?php endif ?>
</article>
