<?php
class GameGuideModel implements IModel {
	private $_websoccer;
	private $_db;
	public function __construct($db,$i18n,$websoccer){$this->_db=$db;$this->_websoccer=$websoccer;}
	public function renderView(){return true;}
	public function getTemplateParameters(){
		$data=GameGuideContentService::all($this->_db);$id=(string)($this->_websoccer->getRequestParameter('topic')?:'');
		$selected=isset($data['topics'][$id])?$data['topics'][$id]:null;$chapter=$selected?$data['chapters'][$selected['chapter']]:null;
		$related=array();if($selected)foreach($selected['related'] as $rid)if(isset($data['topics'][$rid]))$related[]=$data['topics'][$rid];
		$popular=array('individual-training','lineup','academy-development','transfer-offers','tactics');$popularTopics=array();foreach($popular as $pid)if(isset($data['topics'][$pid]))$popularTopics[]=$data['topics'][$pid];
		$new=array('account-profile','messages-notifications','support-help','manager-world','free-clubs','club-identity','club-relations','reserve-team','injuries-suspensions','player-search','player-talks-language','friendly-matches','live-match','league-center','national-cup','international-competitions','rankings-records','federations','sport-court','stock-market','premium-account','community','activity-check','newsmagazine','competition-auto-news','super-cup','referees','transferroom','squad-offer');$newTopics=array();foreach($new as $nid)if(isset($data['topics'][$nid]))$newTopics[]=$data['topics'][$nid];
		$updatedAt=$selected?(int)($selected['documentation_updated_at']??0):0;
		$updatedLabel=$updatedAt>0?date('d.m.Y',$updatedAt):date('d.m.Y');
		return array('guide_chapters'=>$data['chapters'],'guide_topics'=>$data['topics'],'guide_topic'=>$selected,'guide_chapter'=>$chapter,'guide_related'=>$related,'guide_popular'=>$popularTopics,'guide_new'=>$newTopics,'guide_updated_label'=>$updatedLabel);
	}
}
?>
