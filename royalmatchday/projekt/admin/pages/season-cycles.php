<?php
if (empty($admin['r_admin']) && empty($admin['r_spiele'])) throw new Exception($i18n->getMessage('error_access_denied'));
if (!class_exists('SeasonCycleService')) require_once dirname(dirname(__DIR__)).'/classes/services/SeasonCycleService.class.php';
echo '<h1>Saisonzyklen</h1><p>Eine Saison der Spielwelt mit den darunterliegenden Liga-Saisons.</p>';
if(!SeasonCycleService::tableAvailable($db)){echo '<div class="alert alert-warning">Bitte zuerst Migration 202608130010 ausführen.</div>';return;}
if (method_exists('SeasonCycleService', 'pruneEmptyRuntimeCycles')) {
	$removed = SeasonCycleService::pruneEmptyRuntimeCycles($db);
	if ($removed > 0) echo '<div class="alert alert-info">' . (int) $removed . ' leerer Saisonzyklus ohne Liga-Saisons wurde bereinigt.</div>';
}
$q=@$db->connection->query("SELECT C.id,C.name,C.status,C.start_date,C.completed_at,COUNT(S.id) season_count,SUM(CASE WHEN S.beendet='1' THEN 1 ELSE 0 END) ended_count,SUM(CASE WHEN COALESCE(L.visibility_mode,'active')='background' THEN 1 ELSE 0 END) background_count FROM season_cycle C LEFT JOIN saison S ON S.season_cycle_id=C.id LEFT JOIN liga L ON L.id=S.liga_id GROUP BY C.id ORDER BY C.id DESC");
echo '<table class="table table-striped"><thead><tr><th>Saison</th><th>Status</th><th>Liga-Saisons</th><th>Hintergrundligen</th><th>Fortschritt</th></tr></thead><tbody>';
$cycleCount=0;
if($q){while($row=$q->fetch_assoc()){$cycleCount++;echo '<tr><td><strong>'.escapeOutput($row['name']).'</strong></td><td>'.escapeOutput($row['status']).'</td><td>'.(int)$row['season_count'].'</td><td>'.(int)$row['background_count'].'</td><td>'.(int)$row['ended_count'].' / '.(int)$row['season_count'].' beendet</td></tr>'; }$q->free();}
if($cycleCount===0) echo '<tr><td colspan="5"><div class="alert alert-info">Noch keine Saisonzyklen vorhanden. Der erste Zyklus wird beim nächsten Start über den Season Scheduler angelegt.</div></td></tr>';
echo '</tbody></table><h2>Enthaltene Liga-Saisons</h2>';
$d=@$db->connection->query("SELECT C.name cycle_name,S.id,S.name,L.land,L.name league_name,L.visibility_mode,S.beendet FROM saison S INNER JOIN season_cycle C ON C.id=S.season_cycle_id INNER JOIN liga L ON L.id=S.liga_id ORDER BY C.id DESC,L.land,L.name");
echo '<table class="table table-striped"><thead><tr><th>Saisonzyklus</th><th>Liga</th><th>Modus</th><th>Status</th></tr></thead><tbody>';
if($d){while($row=$d->fetch_assoc()){echo '<tr><td>'.escapeOutput($row['cycle_name']).'</td><td>'.escapeOutput($row['land'].' · '.$row['league_name']).'</td><td>'.escapeOutput($row['visibility_mode']?:'active').'</td><td>'.((int)$row['beendet']===1?'Beendet':'Aktiv').'</td></tr>';}$d->free();}
echo '</tbody></table>';
