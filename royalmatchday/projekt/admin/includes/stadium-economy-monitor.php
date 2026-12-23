<?php

$stadiumQuery = [RmdSpotlightService::class, 'query'];
$stadiumCycles = $stadiumQuery($db, "SELECT id,name FROM season_cycle WHERE status<>'cancelled' ORDER BY start_date DESC,id DESC");
$stadiumCycle = (int)($_GET['stadium_cycle'] ?? $stadiumCycles[0]['id'] ?? 0);
$stadiumLeagues = $stadiumQuery($db, 'SELECT id,land,name FROM liga ORDER BY land,league_level,name');
$stadiumNations = array_unique(array_filter(array_column($stadiumLeagues, 'land')));
$stadiumNation = is_string($_GET['stadium_nation'] ?? null) ? $_GET['stadium_nation'] : '';
$stadiumLeague = max(0,(int)($_GET['stadium_league'] ?? 0));
$stadiumClub = max(0,(int)($_GET['stadium_club'] ?? 0));
$stadiumContexts = TicketingService::CONTEXTS + ['reserve'=>'Reserve','youth-league'=>'Jugendliga','youth-international'=>'Youth League','youth-friendly'=>'Jugendfreundschaft'];
$stadiumContext = is_string($_GET['stadium_context'] ?? null) && isset($stadiumContexts[$_GET['stadium_context']]) ? $_GET['stadium_context'] : '';
$stadiumLeagues = array_filter($stadiumLeagues, static fn($l) => !$stadiumNation || $stadiumNation === $l['land']);
if ($stadiumLeague && !in_array($stadiumLeague,array_map('intval',array_column($stadiumLeagues,'id')),true)) $stadiumLeague=0;
$stadiumClubs = $stadiumQuery($db, "SELECT id,name FROM verein WHERE COALESCE(nationalteam,'0')='0' ORDER BY name,id");
$stadiumClubNames = array_column($stadiumClubs,'name','id');
$previous = $stadiumQuery($db, "SELECT P.id FROM season_cycle C JOIN season_cycle P ON P.status='completed'
    AND (P.start_date<C.start_date OR (P.start_date=C.start_date AND P.id<C.id))
    WHERE C.id=? ORDER BY P.start_date DESC,P.id DESC LIMIT 1",[$stadiumCycle])[0]['id']??0;
$number = static fn($value, $decimals=0) => $value === null ? '—' : number_format((float)$value,$decimals,',','.');
$scopes = $stadiumLeague ? [array_column($stadiumLeagues,null,'id')[$stadiumLeague]] : ($stadiumNation ? $stadiumLeagues : [['id'=>0,'name'=>'Alle Ligen']]);
?>
<section class="ac-settings-card" id="stadium-economy">
    <h2>Zuschauer und Stadionwirtschaft</h2>
    <p>Heimspiele und abgerechnete Tagestickets im gewählten Zeitraum. Die Auslastung berücksichtigt Spiele mit gespeicherter Kapazität.</p>
    <form method="get" action="#stadium-economy" class="ac-entity-field-grid">
        <input type="hidden" name="site" value="economy-report">
        <label>Saisonzyklus <select class="form-control" name="stadium_cycle"><option value="0">Alle Saisons</option>
            <?php foreach ($stadiumCycles as $s): ?><option value="<?= (int)$s['id'] ?>" <?= (int)$s['id']===$stadiumCycle?'selected':'' ?>><?= escapeOutput($s['name']) ?></option><?php endforeach ?>
        </select></label>
        <label>Nation <select class="form-control" name="stadium_nation"><option value="">Alle Nationen</option>
            <?php foreach ($stadiumNations as $nation): ?><option <?= $nation===$stadiumNation?'selected':'' ?>><?= escapeOutput($nation) ?></option><?php endforeach ?>
        </select></label>
        <label>Liga <select class="form-control" name="stadium_league"><option value="0">Alle Ligen</option>
            <?php foreach ($stadiumLeagues as $l): ?><option value="<?= (int)$l['id'] ?>" <?= (int)$l['id']===$stadiumLeague?'selected':'' ?>><?= escapeOutput($l['land'].' · '.$l['name']) ?></option><?php endforeach ?>
        </select></label>
        <label>Verein <select class="form-control" name="stadium_club"><option value="0">Alle Vereine</option>
            <?php foreach ($stadiumClubs as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)$c['id']===$stadiumClub?'selected':'' ?>><?= escapeOutput($c['name']) ?></option><?php endforeach ?>
        </select></label>
        <label>Wettbewerbsart <select class="form-control" name="stadium_context"><option value="">Alle Erwachsenenwettbewerbe</option>
            <?php foreach ($stadiumContexts as $key=>$name): ?><option value="<?= $key ?>" <?= $key===$stadiumContext?'selected':'' ?>><?= escapeOutput($name) ?></option><?php endforeach ?>
        </select></label>
        <p><button class="btn" type="submit">Zuschauer auswerten</button></p>
    </form>
    <div class="table-responsive"><table class="table">
        <thead><tr><th>Liga</th><th>Spiele</th><th>Zuschauer gesamt / Schnitt</th><th>Zur Vorsaison</th><th>Auslastung</th><th>Niedrigster / höchster Besuch</th><th>Ausverkauft</th><th>Gäste</th><th>Ticketeinnahmen</th><th>VIP-Erlös</th><th>Ø Preis</th><th>Dauerkarten verkauft</th></tr></thead><tbody>
        <?php foreach ($scopes as $scope):
            $scopeId=(int)$scope['id'];
            $s=StadiumEconomyService::attendance($db,$stadiumCycle,$scopeId,$stadiumClub,$stadiumContext);
            $last=$previous?StadiumEconomyService::attendance($db,(int)$previous,$scopeId,$stadiumClub,$stadiumContext):[];
            $change=isset($last['average'],$s['average'])?$s['average']-$last['average']:null;
            $passes = in_array($stadiumContext,['','league'],true) ? StadiumEconomyService::seasonPasses($db,$stadiumCycle,$scopeId,$stadiumClub) : null;
        ?>
            <tr><th scope="row"><?= escapeOutput($scope['name']) ?></th><td><?= $number($s['matches']) ?></td><td><?= $number($s['audience']) ?> / <?= $number($s['average']) ?></td>
            <td><?= $change>0?'+':'' ?><?= $number($change) ?></td><td><?= $number($s['occupancy'],1) ?><?= $s['occupancy']!==null?' %':'' ?></td>
            <td><?php if ($s['min']): ?><?= $number($s['min']['audience']) ?> (#<?= $s['min']['id'] ?>) / <?= $number($s['max']['audience']) ?> (#<?= $s['max']['id'] ?>)<?php else: ?>—<?php endif ?></td>
            <td><?= $number($s['sold_out']) ?></td><td><?= $number($s['guest']) ?></td><td><?= $number($s['booked'],2) ?> €</td>
            <td><?= $number($s['vip_booked'],2) ?> €</td><td><?= $number($s['average_price'],2) ?><?= $s['average_price']!==null?' €':'' ?></td><td><?= $number($passes) ?></td></tr>
            <?php if ($s['matches']): ?>
            <tr><td colspan="12"><details><summary>Stadionbereiche und Vereinsbestwerte</summary>
                <dl class="ac-entity-field-grid">
                <?php foreach (TicketingService::SECTORS as $key=>[$field,$label]): ?>
                    <div><dt><?= escapeOutput($label) ?></dt><dd><?= $number($s['sectors'][$key]) ?></dd></div>
                <?php endforeach ?>
                    <div><dt>Heimfans nach Sektorerfassung</dt><dd><?= $number(array_sum($s['sectors'])-$s['guest']) ?></dd></div>
                <?php foreach (['average'=>'Höchster Zuschauerschnitt','occupancy'=>'Höchste Auslastung'] as $key=>$label): $leader=$s['leaders'][$key]; if ($leader): ?>
                    <div><dt><?= escapeOutput($label) ?></dt><dd><?= escapeOutput($stadiumClubNames[$leader['club']]??('#'.$leader['club'])) ?> · <?= $number($leader['value'],$key==='average'?0:1) ?><?= $key==='occupancy'?' %':'' ?></dd></div>
                <?php endif; endforeach ?>
                </dl>
            </details></td></tr>
            <?php endif ?>
        <?php endforeach ?>
        </tbody>
    </table></div>
</section>
