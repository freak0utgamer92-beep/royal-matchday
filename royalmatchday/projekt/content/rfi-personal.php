<?php
$personal=$data['personal']??[];
if (empty($data['rfiToken'])) $noData('Persönliche RFI-Listen sind bis zur Installation der Erweiterung nicht verfügbar.');
?>
<div class="fw-grid">
<section class="fw-panel"><h3>Benachrichtigungen</h3>
<p class="fw-note">Ligatitel beobachteter Vereine oder Wettbewerbe erscheinen auf Wunsch im RMD-Postfach.</p>
<?php if ($notice=$personal['notice'][0]??null) {
    $rfiSave('notice',['entry_key'=>$notice['entry_key']],'Ligatitel abbestellen','remove');
} else {
    $rfiSave('notice',['notice'=>'title'],'Ligatitel abonnieren');
} ?>
</section>
<section class="fw-panel"><h3>Beobachtete Spieler im Vereinsscouting</h3><?php
    $rows=[];
    foreach ($data['scoutedPlayers']??[] as $player) $rows[]=[
        $nameCell($url('players',['player'=>$player['id']]),$player['name'],'player',$player['picture']),
        $e($player['club_name']),$n($player['w_staerke'],1),$money($player['marktwert'])];
    $table(['Spieler','Verein','Stärke','Marktwert'],$rows);
    ?><p class="fw-more"><?= $a($internal('scouting-watchlist'),'Spielerbeobachtungen verwalten →') ?></p></section>
<?php foreach (['club'=>'Beobachtete Vereine','league'=>'Beobachtete Wettbewerbe','search'=>'Gespeicherte Spielersuchen','comparison'=>'Gespeicherte Vergleiche','recent'=>'Zuletzt angesehen'] as $kind=>$label): ?>
<section class="fw-panel"><h3><?= $e($label) ?></h3>
    <?php if (empty($personal[$kind])): $noData('Hier sind noch keine Einträge vorhanden.'); endif ?>
    <?php foreach ($personal[$kind]??[] as $entry):
        $entity=$entry['entity']??null;
        $targetKind=$entry['type']??$kind;
        $href=$entity?match($targetKind){
            'club'=>$url('clubs',['club'=>$entity['id'],'cycle'=>0]),
            'league'=>$url('competitions',['liga'=>$entity['id'],'cycle'=>0]),
            'player'=>$url('players',['player'=>$entity['id']]),
            default=>null,
        }:null;
        $name=$entity['name']??'Eintrag derzeit nicht verfügbar';
        if ($kind==='search') {
            $href=$url('players',array_diff_key($entry,['entry_key'=>true])+['cycle'=>0]);
            $name=implode(' · ',array_filter([$entry['q']?:'Alle Spieler',$entry['mode']==='talents'?'U21':'',
                $entry['nation'],$entry['position'],$entry['sort']==='market'?'Marktwert':'Stärke']));
        }
        if ($kind==='comparison' && count($entry['names']??[])>=2) {
            $href=$url('compare',['players'=>implode(',',$entry['players']),'cycle'=>$entry['cycle']]);
            $name=implode(' · ',$entry['names']);
        }
    ?><div class="rfi-personal-row">
        <div><?= $href?$a($href,$name):$e($name) ?>
            <?php if (!empty($entity['detail'])): ?><small><?= $e($entity['detail']) ?></small><?php endif ?>
        </div>
        <?php $rfiSave($kind,['entry_key'=>$entry['entry_key']],'Entfernen','remove'); ?>
    </div><?php endforeach ?>
</section>
<?php endforeach ?>
</div>
