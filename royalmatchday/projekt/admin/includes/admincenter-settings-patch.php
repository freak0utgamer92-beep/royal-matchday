<?php
/** Validates an explicit settings patch. Unmentioned settings never become empty. */
class AdminCenterSettingsPatch {
 public static function decode($raw,array $definitions){
  $patch=json_decode((string)$raw,true);if(!is_array($patch)||strlen((string)$raw)>2000000)throw new InvalidArgumentException('Die Änderungen wurden nicht vollständig übertragen. Bitte die Seite neu laden.');
  $out=array();foreach($patch as $id=>$value){if(!is_string($id)||!array_key_exists($id,$definitions)||!is_scalar($value))throw new InvalidArgumentException('Unbekannte oder ungültige Einstellung.');$info=is_array($definitions[$id])?$definitions[$id]:json_decode($definitions[$id],true);$value=trim((string)$value);$type=$info['type']??'text';
   if($type==='boolean'&&!in_array($value,array('0','1'),true))throw new InvalidArgumentException('Ungültiger Schalterwert: '.$id);
   if($value!==''&&in_array($type,array('number','percent','int'),true)&&!is_numeric($value))throw new InvalidArgumentException('Zahlenwert erforderlich: '.$id);
   foreach(array('min'=>'min','max'=>'max') as $field=>$op)if($value!==''&&isset($info[$field])&&is_numeric($info[$field])&&is_numeric($value)&&($op==='min'?(float)$value<(float)$info[$field]:(float)$value>(float)$info[$field]))throw new InvalidArgumentException('Zulässigen Wertebereich beachten: '.$id);
   if($value!==''&&$type==='email'&&!filter_var($value,FILTER_VALIDATE_EMAIL))throw new InvalidArgumentException('Ungültige E-Mail-Adresse: '.$id);
   if($value!==''&&$type==='url'&&!filter_var($value,FILTER_VALIDATE_URL))throw new InvalidArgumentException('Ungültige URL: '.$id);
   if(!empty($info['required'])&&$info['required']!=='false'&&$type!=='boolean'&&$value==='')throw new InvalidArgumentException('Pflichtfeld fehlt: '.$id);
   if($value!==''&&$type==='int'&&filter_var($value,FILTER_VALIDATE_INT)===false)throw new InvalidArgumentException('Ganzzahl erforderlich: '.$id);
   if($value!==''&&$type==='select'&&isset($info['selection'])&&!in_array($value,array_map('trim',explode(',',$info['selection'])),true))throw new InvalidArgumentException('Ungültige Auswahl: '.$id);
   if(!empty($info['readonly'])&&$info['readonly']!=='false')throw new InvalidArgumentException('Schreibgeschützte Einstellung: '.$id);
   $out[$id]=$value;
  }return $out;
 }
}
