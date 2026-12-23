<?php
/** Allowlisted editor capabilities. HTML is deliberately never an accepted input format. */
class CommunityForumEditorConfig {
    public static function labels() {
        return array('visual'=>'Visueller Editor','bbcode'=>'BBCode-Modus','images'=>'Bild-Uploads',
            'clipboard'=>'Bilder aus Zwischenablage / Drag-and-drop','attachments'=>'Dateianhänge',
            'emoji'=>'Emoji-Bibliothek','custom_smileys'=>'Community-Smileys','animated'=>'Animierte GIF-Smileys',
            'mentions'=>'Manager-Erwähnungen','mention_notify'=>'Benachrichtigungen bei Erwähnungen',
            'quotes'=>'Zitate','spoilers'=>'Spoiler','tables'=>'Tabellen','code'=>'Codeblöcke',
            'polls'=>'Umfragen in neuen Themen','reply_polls'=>'Umfragen in Antworten',
            'drafts'=>'Serverseitige Entwürfe','preview'=>'Vorschau','external_images'=>'Externe HTTPS-Bilder',
            'signature'=>'Forensignatur');
    }
    public static function tags() {return array('b','i','u','s','p','h2','h3','color','size','align','list','*','quote','code','spoiler','url','img','attach','table','tr','th','td','mention','smiley');}
    public static function resolve($input=array(),$base=null) {
        if($base===null){$base=array_fill_keys(array_keys(self::labels()),true);$base['animated']=false;
            $base+=array('max_bytes'=>10485760,'max_attachments'=>10,'max_length'=>20000,'mention_limit'=>10,
                'draft_days'=>30,'orphan_hours'=>48,'quote_depth'=>4,'file_types'=>'jpg,jpeg,png,gif,webp,pdf,txt',
                'allowed_tags'=>self::tags(),'aliases'=>array());}
        if(!is_array($input))return $base;
        foreach(self::labels() as $key=>$label)if(array_key_exists($key,$input))$base[$key]=!empty($input[$key]);
        foreach(array('max_bytes'=>array(102400,15728640),'max_attachments'=>array(1,10),'max_length'=>array(100,20000),
            'mention_limit'=>array(1,20),'draft_days'=>array(1,90),'orphan_hours'=>array(24,720),'quote_depth'=>array(1,6)) as $key=>$range)
            if(isset($input[$key]))$base[$key]=max($range[0],min($range[1],(int)$input[$key]));
        if(isset($input['file_types']))$base['file_types']=implode(',',array_intersect(array('jpg','jpeg','png','gif','webp','pdf','txt'),array_map('trim',explode(',',strtolower((string)$input['file_types'])))));
        if(isset($input['allowed_tags']))$base['allowed_tags']=array_values(array_intersect(self::tags(),(array)$input['allowed_tags']));
        if(isset($input['aliases'])){$aliases=is_array($input['aliases'])?$input['aliases']:json_decode((string)$input['aliases'],true);$base['aliases']=array();foreach((array)$aliases as $key=>$target)if(preg_match('/^[a-z][a-z0-9_]{1,24}$/',(string)$key)&&!in_array($key,self::tags(),true)&&in_array($target,array('b','i','u','s','quote','spoiler'),true)&&count($base['aliases'])<20)$base['aliases'][$key]=$target;}
        if(!$base['visual']&&!$base['bbcode'])$base['bbcode']=true;
        return $base;
    }
}
