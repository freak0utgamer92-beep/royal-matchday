<?php
class ClubMuseumModel implements IModel {
 private $db; private $env;
 public function __construct($db,$i18n,$websoccer){$this->db=$db;$this->env=$websoccer;}
 public function renderView(){return true;}
 public function getTemplateParameters(){
  $id=(int)$this->env->getRequestParameter('id');
  $own=(int)$this->env->getUser()->getClubId($this->env,$this->db);
  if($id<1)$id=$own;
  if($id<1 || (class_exists('LeagueVisibilityService') && !LeagueVisibilityService::canUserSeeClub($this->db,$id,$this->env))) throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
  $category=(string)$this->env->getRequestParameter('category');
  $tab=$category==='record'?'records':'museum';
  $params=['id'=>$id,'clubtab'=>$tab,'category'=>$category,'q'=>(string)$this->env->getRequestParameter('q'),
   'p'=>(int)$this->env->getRequestParameter('p'),'exhibit'=>(int)$this->env->getRequestParameter('exhibit')];
  if(!headers_sent()){
   header('Location: '.$this->env->getInternalUrl('team',http_build_query(array_filter($params),'','&',PHP_QUERY_RFC3986)),true,302);
   exit;
  }
  $team=TeamsDataService::getTeamById($this->env,$this->db,$id);
  if(empty($team['team_id']))throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
  $stadium=StadiumsDataService::getStadiumByTeamId($this->env,$this->db,$id);
  return array('team'=>$team,'stadium'=>$stadium,'museum_owner'=>$own===$id && $own>0,
   'museum'=>ClubMuseumService::view($this->db,$id,(string)$this->env->getRequestParameter('category'),max(1,(int)$this->env->getRequestParameter('p')),(int)$this->env->getRequestParameter('exhibit'),array(
    'q'=>(string)$this->env->getRequestParameter('q'),
    'season'=>(int)$this->env->getRequestParameter('season'),
    'trophy_category'=>(string)$this->env->getRequestParameter('trophy_category')
   )));
 }
}
