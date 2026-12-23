<?php
require_once __DIR__.'/TacticsV2Service.class.php';
final class TacticsV2View {
    public static function enrichPlayers(DbConnection $db,array $players): array {
        if(!($db->connection instanceof mysqli))return $players;
        $ids=array();foreach($players as $group)foreach($group as $row)if(is_array($row) && (int)($row['id']??0)>0)$ids[(int)$row['id']]=true;
        if(!$ids)return $players;
        $columns=array();$result=$db->connection->query("SHOW COLUMNS FROM `spieler`");while($row=$result->fetch_assoc())$columns[$row['Field']]=true;$result->free();
        $wanted=array();for($i=1;$i<=8;$i++)if(isset($columns['pa_'.$i]))$wanted[]='pa_'.$i;
        foreach(PlayerGlobalAttributeService::getAllAttributeKeys() as $key){$column=PlayerGlobalAttributeService::getDbColumnForKey($key);if(isset($columns[$column]))$wanted[]=$column;}
        if(!$wanted)return $players;
        $result=$db->connection->query('SELECT id,`'.implode('`,`',$wanted).'` FROM spieler WHERE id IN ('.implode(',',array_keys($ids)).')');$attributes=array();
        while($row=$result->fetch_assoc())$attributes[(int)$row['id']]=$row;$result->free();
        foreach($players as &$group)foreach($group as &$row)if(is_array($row))$row=array_replace($row,$attributes[(int)($row['id']??0)]??array());unset($row,$group);
        return $players;
    }

    public static function formationPresentation(DbConnection $db,int $clubId,bool $national=false,bool $reserve=false): array {
        $result=array('name'=>'','logo'=>'','color'=>'','numbers'=>array());
        if($national || $clubId<1 || !($db->connection instanceof mysqli))return $result;
        try {
            $columns=TeamsDataService::hasClubColorColumns($db)?'name,bild,color_primary,color_secondary,colors_raw':'name,bild';
            $rows=$db->querySelect($columns,'verein','id = %d',array($clubId),1);$club=$rows->fetch_array();$rows->free();
            if($club){$result['name']=(string)$club['name'];$result['logo']=(string)($club['bild']??'');$theme=TeamsDataService::resolveClubTheme(array('team_color_primary'=>$club['color_primary']??'','team_color_secondary'=>$club['color_secondary']??'','team_colors_raw'=>$club['colors_raw']??''));$result['color']=$theme['primary'];}
            if(SquadNumberService::isInstalled($db)){
                $rows=$db->querySelect('player_id,shirt_number','squad_number_assignment','team_id = %d AND squad_scope = "%s"',array($clubId,$reserve?'reserve':'pro'));
                while($row=$rows->fetch_array())if((int)$row['shirt_number']>0)$result['numbers'][(int)$row['player_id']]=(int)$row['shirt_number'];$rows->free();
            }
        } catch(Throwable $e){ /* Optional presentation: absent numbers/colors stay unknown. */ }
        return $result;
    }

    public static function payload(array $formation, array $players, $input=null, ?array $liveFitness=null): string {
        $catalog=TacticsV2Catalog::get();
        try {$document=TacticsV2Catalog::normalize(($input!==null && $input!=='')?$input:($formation['tactics_v2']??null));}
        catch(ApplicationValidationException|TypeError $e) { $document=TacticsV2Catalog::normalize($formation['tactics_v2']??null); }
        if(!$document) {
            $team=array_map(static fn($item)=>$item['default'],$catalog['team']);
            foreach(array('tempo','buildup_risk','defensive_width','attacking_width','attack_focus') as $key) {
                if(isset($catalog['team'][$key]['values'][$formation[$key]??'']))$team[$key]=$formation[$key];
            }
            $document=array('version'=>1,'enabled'=>false,'name'=>'','team'=>$team,'slots'=>array(),'plans'=>array());
        }
        $people=array();$labels=array();
        foreach($players as $group)foreach($group as $row) {
            if(!is_array($row) || empty($row['id']))continue;
            $position=$row['position_main']??'';
            $abilities=array();
            foreach(TacticsV2Catalog::instructions($position) as $key=>$unused){
                $abilities[$key]=TacticsV2Service::aptitude($row,$position,$key);
                foreach($abilities[$key]['attributes'] as $attribute=>$value)$labels[$attribute]=PlayerGlobalAttributeService::getAttributeLabelDe($attribute);
            }
            $people[(int)$row['id']]=array('name'=>trim((string)($row['pseudonym']??''))?:trim(($row['firstname']??'').' '.($row['lastname']??'')),
                'position'=>$position,'picture'=>(string)($row['picture']??''),'fitness'=>$liveFitness===null?($row['strength_freshness']??null):($liveFitness[(int)$row['id']]??null),'abilities'=>$abilities);
        }
        return json_encode(array('catalog'=>$catalog,'document'=>$document,'players'=>(object)$people,'attribute_labels'=>(object)$labels,'supported'=>true),
            JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
    }
}
