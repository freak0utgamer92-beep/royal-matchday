<?php
/** Application safety budgets, not quotas reported by an external API. All days are UTC. */
class ClubGroundGeoBudget {
 public static function limits(){return array('nominatim'=>60,'wikidata'=>40);}
 public static function inspect(array $row,$service,$now){
  $limits=self::limits();if(!isset($limits[$service]))throw new InvalidArgumentException('Unbekanntes Geodatenbudget.');
  $day=gmdate('Y-m-d',$now);$used=($row['day_key']??'')===$day?max(0,(int)($row['used']??0)):0;
  $reset=(new DateTimeImmutable('@'.$now))->setTimezone(new DateTimeZone('UTC'))->modify('tomorrow')->setTime(0,0)->getTimestamp();
  return array('service'=>$service,'origin'=>'application','day_utc'=>$day,'used'=>$used,'limit'=>$limits[$service],
   'remaining'=>max(0,$limits[$service]-$used),'reset_at'=>$reset,'daily_exhausted'=>$used>=$limits[$service],
   'cooldown_until'=>max(0,(int)($row['next_at']??0)));
 }
}
