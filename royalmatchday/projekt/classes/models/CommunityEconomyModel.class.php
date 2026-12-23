<?php
class CommunityEconomyModel implements IModel {
	private $_db; private $_websoccer;
	public function __construct($db,$i18n,$websoccer){$this->_db=$db;$this->_websoccer=$websoccer;}
	public function renderView(){return true;}
	public function getTemplateParameters(){
		$user=$this->_websoccer->getUser();$uid=$user&&$user->id?(int)$user->id:0;if($uid<1)throw new Exception(getMessage('error_access_denied'));
		$page=trim((string)$this->_websoccer->getRequestParameter('page'));$map=array('community'=>'overview','community-predictions'=>'predictions','community-exchange'=>'exchange','community-wealth'=>'wealth','community-rankings'=>'rankings');$tab=isset($map[$page])?$map[$page]:'overview';
		$view=trim((string)$this->_websoccer->getRequestParameter('view'));$allowed=$tab==='predictions'?array('current','mine','results','season','rules'):($tab==='exchange'?array('overview','portfolio','transactions','news'):array('overview','tips','wealth','exchange','overall','history'));if(!in_array($view,$allowed,true))$view=$allowed[0];
		$data=ManagerEconomyService::getDashboard($this->_db,$uid);$selected=(int)$this->_websoccer->getRequestParameter('stock');$history=array();$selectedListing=array();
		if($selected<1&&!empty($data['listings']))$selected=(int)$data['listings'][0]['team_id'];
		foreach($data['listings'] as $listing)if((int)$listing['team_id']===$selected){$selectedListing=$listing;break;}
		if($selected>0){$r=$this->_db->querySelect('*',ManagerEconomyService::STOCK_HISTORY,'team_id = %d ORDER BY created_at DESC',$selected,40);while($x=$r->fetch_array())$history[]=$x;$r->free();}
		$chartRows=array_reverse($history);
		if(!$chartRows&&!empty($selectedListing)){
			$price=(float)($selectedListing['current_price']??0);$listedAt=(int)($selectedListing['listed_at']??getNowAsTimestamp());
			$chartRows=array(array('price_new'=>$price,'created_at'=>$listedAt),array('price_new'=>$price,'created_at'=>(int)getNowAsTimestamp()));
		}
		$chartPoints='';$chartMin=0.0;$chartMax=0.0;
		if($chartRows){
			$prices=array_map(function($row){return(float)($row['price_new']??0);},$chartRows);$chartMin=min($prices);$chartMax=max($prices);$range=max(.01,$chartMax-$chartMin);$count=count($chartRows);
			$points=array();foreach($prices as $index=>$price){$x=$count>1?($index/($count-1))*1000:500;$y=225-(($price-$chartMin)/$range)*175;if(abs($chartMax-$chartMin)<.0001)$y=132;$points[]=number_format($x,1,'.','').','.number_format($y,1,'.','');}$chartPoints=implode(' ',$points);
		}
		$r=$this->_db->querySelect('H.*,V.name AS team_name,V.bild AS team_logo',ManagerEconomyService::STOCK_HISTORY.' H INNER JOIN verein V ON V.id=H.team_id','1=1 ORDER BY H.created_at DESC',array(),30);$marketNews=array();while($x=$r->fetch_array())$marketNews[]=$x;$r->free();
		$data['tab']=$tab;$data['view']=$view;$data['active_page']=$page;$data['selected_stock']=$selected;$data['selected_listing']=$selectedListing;$data['stock_history']=$chartRows;$data['stock_chart_points']=$chartPoints;$data['stock_chart_min']=$chartMin;$data['stock_chart_max']=$chartMax;$data['market_news']=$marketNews;$data['suppress_global_sidebar']=true;$data['community_user_id']=$uid;
		return $data;
	}
}
?>
