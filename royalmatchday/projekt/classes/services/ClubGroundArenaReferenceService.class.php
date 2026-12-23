<?php
/** One deliberately bounded reference test, reusing the existing editor/queue. */
class ClubGroundArenaReferenceService {
 private $db;
 public function __construct($db){$this->db=$db;}
 public function inspect(int $siteId): array {
  $editor=new ClubGroundEditorService($this->db);$site=$editor->site($siteId);$object=null;
  foreach($site['scene']['objects']as$o)if(($o['geo']['osm_type']??'')==='relation'&&(int)($o['geo']['osm_id']??0)===18413487&&($o['geo']['tags']['building']??'')==='stadium')$object=$o;
  if(!$object)throw new RuntimeException('Dieser Referenztest benötigt das georeferenzierte Stadionobjekt relation/18413487; Parkhäuser und Namensähnlichkeiten reichen nicht.');
  $assets=$editor->assetMap($site['team_id']);$refs=array();$missing=array();
  foreach($object['architecture']['reference_ids']??array()as$id)if(isset($assets[$id])&&$assets[$id]['kind']==='reference')$refs[]=(int)$id;
  if(!$refs)$missing[]='Dem Stadion fehlen individuell zugeordnete Originalreferenzen; Namenssuche ist kein Motivnachweis.';
  $aerial=false;foreach($site['scene']['references']as$r)if(in_array((int)$r['asset_id'],$refs,true)&&in_array($r['category'],array('aerial','surroundings'),true))$aerial=true;
  if(!$aerial)$missing[]='Eigene Luftbild-/Umgebungsreferenz für Plattform, Rampen und Verkehr fehlt.';
  if(!ClubGroundGeneratorService::status()['configured']||(string)getenv('FTG_GROUND_GENERATOR_CLASS')!=='ClubGroundReferenceHttpProvider')$missing[]='Referenz-HTTP-Dienst mit serverseitigen Kostenlimits nicht eingerichtet.';
  return array('site_id'=>$siteId,'base_version'=>(int)$site['edit_version'],'target_id'=>$object['id'],'source_url'=>$object['geo']['source_url'],
   'reference_ids'=>$refs,'context_objects'=>count(array_filter($site['scene']['objects'],fn($o)=>isset($o['geo'])))-1,
   'ready_to_request'=>!$missing,'missing'=>$missing,'original_architecture_proven'=>false,
   'note'=>'Anfragebereitschaft ist kein Nachweis für maschinelle Bildanalyse oder authentische Grafikqualität.');
 }
 public function start(int $siteId,int $version,int $budget,int $admin): array {
  $key='ground_arena_reference_'.$siteId;$c=$this->db->connection;
  $s=$c->prepare('SELECT GET_LOCK(?,0) acquired');$s->bind_param('s',$key);$s->execute();$locked=$s->get_result()->fetch_assoc()['acquired'];$s->close();
  if(!$locked)throw new RuntimeException('Referenztest wird bereits vorbereitet.');
  try{
   $report=$this->inspect($siteId);if($version!==$report['base_version'])throw new RuntimeException('Entwurf wurde geändert.');
   if(!$report['ready_to_request'])throw new RuntimeException(implode(' ',$report['missing']));
   $editor=new ClubGroundEditorService($this->db);$id=0;
   $s=$c->prepare("SELECT id,status FROM club_ground_generation_jobs WHERE site_id=? AND base_version=? AND kind='object' AND target_id=? AND prompt LIKE 'Referenztest Allianz Arena:%' AND status IN ('prepared','queued','running','review','failed') ORDER BY id DESC LIMIT 1");
   $s->bind_param('iis',$siteId,$version,$report['target_id']);$s->execute();$prior=$s->get_result()->fetch_assoc();$s->close();
   if($prior){$id=(int)$prior['id'];if(in_array($prior['status'],array('prepared','failed'),true))ClubGroundGeneratorService::queue($this->db,$id,$admin);return array('job_id'=>$id,'reused'=>true,'report'=>$report);}
   $id=$editor->prepareGeneration($siteId,$version,'object',$report['target_id'],
    'Referenztest Allianz Arena: jedes Architekturmerkmal einzeln aus eigenen Referenzen analysieren. Rautenfassade, Dachöffnung und erhöhte Plattform prüfen. Rampen und angrenzende Verkehrsflächen anhand Umgebungsreferenzen prüfen. Fehlende Informationen nicht erfinden. Nur transparentes 2D-Einzelasset; keine Geländetapete, keine Standortverschiebung.',
    $report['reference_ids'],$budget,$admin);
   ClubGroundGeneratorService::queue($this->db,$id,$admin);
   return array('job_id'=>$id,'reused'=>false,'report'=>$report);
  }finally{$s=$c->prepare('SELECT RELEASE_LOCK(?)');$s->bind_param('s',$key);$s->execute();$s->close();}
 }
}
