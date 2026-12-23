<?php
/** Presentation adapter only. No construction rules, prices or club investments are changed here. */
class ClubGroundViewService {
    public static function prepare(array $team,array $campus,array $existing,array $available,$requestedTab,$requestedSite,$now) {
        $name=(string)($team['team_name']??'Verein');$identityName=$name;if(strcasecmp(trim($name),'Milan')===0||stripos($name,'AC Mailand')!==false)$identityName='AC Milan';$profile=array('asset'=>'neutral','city'=>'Standort nicht hinterlegt','timezone'=>date_default_timezone_get(),'training'=>'Trainingsgelände','specific'=>false);
        $profiles=array(
            'bayern'=>array('bayern','München','Europe/Berlin','Trainingszentrum · Säbener Straße'),
            'manchester united'=>array('manchester','Manchester','Europe/London','Trainingszentrum'),
            'real madrid'=>array('madrid','Madrid','Europe/Madrid','Ciudad Real Madrid'),
            'ac milan'=>array('milan','Mailand','Europe/Rome','Milanello'),
            'everton'=>array('everton','Liverpool','Europe/London','Finch Farm')
        );
        foreach($profiles as$match=>$p)if(empty($team['is_reserve'])&&stripos($identityName,$match)!==false){$profile=array('asset'=>$p[0],'city'=>$p[1],'timezone'=>$p[2],'training'=>$p[3],'specific'=>true);break;}
        $tabs=array('overview'=>'Übersicht','construction'=>'Bau & Ausbau','facilities'=>'Einrichtungen','sites'=>'Standorte','effects'=>'Effekte','history'=>'Historie');
        $tab=isset($tabs[$requestedTab])?$requestedTab:'overview';$site=$requestedSite==='training'?'training':'stadium';
        $slots=array();$stadiumName='Stadiongelände';
        $training=array('TRAINING_CENTER','YOUTH_CENTER','SCOUTING_CENTER');
        $positions=array('STADIUM'=>array(50,48),'FANSHOP'=>array(24,65),'CATERING'=>array(71,83),'MUSEUM'=>array(42,84),'VIP_LOUNGE'=>array(69,50),'MEDIA_CENTER'=>array(81,33),'HOTEL'=>array(83,66),'PARKING'=>array(88,84),'SPONSOR_CENTER'=>array(20,28),'TRAINING_CENTER'=>array(48,50),'YOUTH_CENTER'=>array(76,36),'SCOUTING_CENTER'=>array(24,35));
        foreach($campus['slots']??array()as$slot){$key=$slot['slot'];$slot['site']=in_array($key,$training,true)?'training':'stadium';$xy=$positions[$key]??array(50,50);$slot['map_x']=$xy[0];$slot['map_y']=$xy[1];
            if($key==='STADIUM'&&!empty($slot['building']['display_name']))$stadiumName=$slot['building']['display_name'];
            $slot['map_name']=$slot['building']['display_name']??$slot['label'];
            $slot['map_level']=isset($slot['building'])?($slot['building']['campus_level']??null):null;
            $slots[]=$slot;
        }
        $sites=array('stadium'=>array('label'=>$stadiumName,'asset'=>'img/club-grounds/'.$profile['asset'].'.png','illustration'=>$profile['specific']?'Vereinsbezogene Illustration':'Schematische Standortgrafik'), 'training'=>array('label'=>$profile['training'],'asset'=>'img/club-grounds/training.png','illustration'=>'Schematische Standortgrafik'));
        $history=array_values(array_filter($existing,function($b)use($now){return empty($b['under_construction'])&&(int)($b['construction_deadline']??0)>0&&(int)$b['construction_deadline']<=$now;}));
        usort($history,function($a,$b){return (int)$b['construction_deadline']<=>(int)$a['construction_deadline'];});
        return array('team'=>array('id'=>(int)($team['team_id']??0),'name'=>$name,'logo'=>$team['team_logo']??'','budget'=>$team['team_budget']??null),'profile'=>$profile,'tabs'=>$tabs,'tab'=>$tab,'site'=>$site,'sites'=>$sites,'slots'=>$slots,'history'=>$history,'now'=>(int)$now);
    }
}
