<?php
/** Native thread view options, shared by API validation and forum administration. */
class CommunityForumThreadConfig {
    public static function labels() {
        return array('banner'=>'Themenbanner','author'=>'Autorenspalte','crest'=>'Vereinswappen',
            'role'=>'Benutzergruppe','online'=>'Online-Status','since'=>'Mitglied seit',
            'post_count'=>'Beitragsanzahl','numbers'=>'Beitragsnummer / Direktlink',
            'reactions'=>'Reaktionen','quote'=>'Zitieren','report'=>'Melden','quick_reply'=>'Schnellantwort',
            'pagination'=>'Seitennavigation','stadium'=>'Stadionhintergrund','uploads'=>'Bildanhänge',
            'links'=>'Links','mentions'=>'Erwähnungen als Text','drafts'=>'Lokale Entwürfe',
            'own_edit'=>'Eigene Beiträge bearbeiten','own_delete'=>'Eigene Beiträge ausblenden',
            'solved'=>'Status Gelöst in diesem Unterforum');
    }
    public static function defaults() {
        return array_fill_keys(array_keys(self::labels()),true)+array('per_page'=>15,'max_length'=>20000,
            'edit_minutes'=>30,'min_interval'=>10,'new_user_days'=>7,'new_user_interval'=>30,
            'max_upload_bytes'=>5242880,'image_types'=>'jpg,jpeg,png,gif,webp',
            'enabled_reactions'=>array('like','heart','laugh','fire','helpful'));
    }
    public static function resolve($input,$base=null) {
        if(!$base){$base=self::defaults();$base['own_delete']=false;$base['solved']=false;}
        if(!is_array($input))return $base;
        foreach(array_keys(self::labels()) as $key)if(array_key_exists($key,$input))$base[$key]=!empty($input[$key]);
        if(isset($input['per_page'])&&in_array((int)$input['per_page'],array(10,15,20,30,50),true))$base['per_page']=(int)$input['per_page'];
        foreach(array('max_length'=>array(100,20000),'edit_minutes'=>array(0,10080),'min_interval'=>array(0,600),
            'new_user_days'=>array(0,365),'new_user_interval'=>array(0,3600),'max_upload_bytes'=>array(102400,15728640)) as $key=>$range)
            if(isset($input[$key]))$base[$key]=max($range[0],min($range[1],(int)$input[$key]));
        if(array_key_exists('enabled_reactions',$input))$base['enabled_reactions']=array_values(array_intersect(array('like','heart','laugh','fire','helpful'),(array)$input['enabled_reactions']));
        if(isset($input['image_types']))$base['image_types']=implode(',',array_intersect(array('jpg','jpeg','png','gif','webp'),array_map('trim',explode(',',strtolower((string)$input['image_types'])))));
        return $base;
    }
}
