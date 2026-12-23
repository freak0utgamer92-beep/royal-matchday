<?php
/** Shared validation for the native forum category view and AdminCenter. */
class CommunityForumViewConfig {
    public static function labels() {
        return array('banner'=>'Kategorie-Banner','breadcrumbs'=>'Breadcrumbs','subscribe'=>'Forum abonnieren',
            'filters'=>'Themenfilter','sorting'=>'Sortierung','view_switch'=>'Liste / Kacheln',
            'description'=>'Themenbeschreibung','author'=>'Autor und Gruppe','replies'=>'Antwortenzahl',
            'views'=>'Aufrufzahl','last_post'=>'Letzter Beitrag','pagination'=>'Seitennavigation');
    }
    public static function defaults() {
        return array_fill_keys(array_keys(self::labels()), true) + array('per_page'=>20,'layout'=>'list',
            'sort'=>'activity','keep_pinned'=>true,'accent'=>'#C8102E','banner_image'=>'','icon'=>'');
    }
    public static function sanitize($input, $base = null) {
        $out = $base ?: self::defaults();
        if (!is_array($input)) return $out;
        foreach (array_keys(self::labels()) as $key) if (array_key_exists($key,$input)) $out[$key]=!empty($input[$key]);
        if (isset($input['keep_pinned'])) $out['keep_pinned']=!empty($input['keep_pinned']);
        if (isset($input['per_page']) && in_array((int)$input['per_page'],array(10,20,30,50),true)) $out['per_page']=(int)$input['per_page'];
        if (isset($input['layout']) && in_array($input['layout'],array('list','tiles'),true)) $out['layout']=$input['layout'];
        if (isset($input['sort']) && in_array($input['sort'],array('activity','newest','oldest','replies','views','title'),true)) $out['sort']=$input['sort'];
        if (isset($input['accent']) && preg_match('/^#[0-9a-f]{6}$/i',$input['accent'])) $out['accent']=$input['accent'];
        if (isset($input['icon'])) $out['icon']=mb_substr(trim((string)$input['icon']),0,40);
        if (isset($input['banner_image'])) {
            $path=trim((string)$input['banner_image']);
            if ($path==='' || (preg_match('#^(img|uploads)/[a-zA-Z0-9_./-]+\.(png|jpe?g|webp)$#i',$path) && strpos($path,'..')===false)) $out['banner_image']=$path;
        }
        return $out;
    }
}
