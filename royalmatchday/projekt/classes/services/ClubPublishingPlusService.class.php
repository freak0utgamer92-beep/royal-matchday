<?php
/** Community layouts contain design properties only. All editorial and personal content is discarded. */
final class ClubPublishingPlusService {
    public static function ready(DbConnection $db): bool {
        return (bool)$db->queryRows("SHOW TABLES LIKE 'club_news_community_template'");
    }
    public static function write(DbConnection $db,string $sql,array $values): int {
        $stmt=$db->connection->prepare($sql);
        $stmt->bind_param(str_repeat('s',count($values)),...$values);
        $stmt->execute();$id=(int)$db->connection->insert_id;$stmt->close();return $id;
    }
    public static function graphicFormat(string $format): bool {return in_array($format,['magazine','story','announcement','matchday'],true);}
    public static function layout(array $raw): array {
        $number=static fn($key,$default,$min,$max)=>max($min,min($max,(float)($raw[$key]??$default)));
        $color=static fn($key,$default)=>preg_match('/^#[a-fA-F0-9]{6}$/D',(string)($raw[$key]??''))?$raw[$key]:$default;
        $w=$number('w',45,5,100);$h=$number('h',25,5,100);
        return ['x'=>$number('x',5,0,100-$w),'y'=>$number('y',5,0,100-$h),'w'=>$w,'h'=>$h,'angle'=>$number('angle',0,-180,180),'z'=>(int)$number('z',1,0,500),'opacity'=>$number('opacity',100,10,100),'bg'=>$color('bg','#ffffff'),'bg2'=>$color('bg2','#ffffff'),'fill'=>in_array($raw['fill']??'',['none','solid','gradient'],true)?$raw['fill']:'none','border'=>$number('border',0,0,12),'borderColor'=>$color('borderColor','#172B4D'),'radius'=>$number('radius',0,0,50),'fit'=>($raw['fit']??'')==='contain'?'contain':'cover','cropX'=>$number('cropX',50,0,100),'cropY'=>$number('cropY',50,0,100),'shadow'=>!empty($raw['shadow']),'locked'=>!empty($raw['locked']),'group'=>preg_match('/^[a-zA-Z0-9_-]{1,48}$/D',(string)($raw['group']??''))?$raw['group']:''];
    }
    public static function cleanTemplate(array $source): array {
        $format=(string)($source['format']??'blog');$doc=ClubPublishingService::defaultDocument($format,ClubPublishingService::normalizeBrand([]));
        $doc['blocks']=[];$doc['graphic']=self::graphicFormat($format)&&!empty($source['graphic']);
        $doc['design_layout']=in_array($source['design_layout']??'',['feature','split','statement','columns','cover','minimal'],true)?$source['design_layout']:'';
        foreach($source['blocks']??[] as $block){$type=$block['type']??'';if(!in_array($type,['heading','text','image','gallery','quote','question','callout','list','table','divider','space','button','video','signature','pagebreak','match','player','club','competition','manager','transfer','shape'],true))continue;
            $clean=['id'=>bin2hex(random_bytes(6)),'type'=>$type,'text'=>''];
            foreach(['align','size','width','rotation'] as $key)if(isset($block[$key]))$clean[$key]=$block[$key];
            if($doc['graphic']&&$type!=='pagebreak')$clean['layout']=self::layout((array)($block['layout']??[]));
            $doc['blocks'][]=$clean;
        }
        return $doc;
    }
    public static function community(DbConnection $db,int $user): array {
        if(!self::ready($db))return [];
        return $db->queryRows("SELECT T.id,T.creator_user_id,T.name,T.description,T.format,T.document_json,T.created_at,U.nick,COALESCE(A.rating,0) rating,COALESCE(A.adoptions,0) adoptions,COALESCE(M.favorite,0) favorite,COALESCE(M.rating,0) my_rating FROM club_news_community_template T LEFT JOIN user U ON U.id=T.creator_user_id LEFT JOIN (SELECT template_id,AVG(NULLIF(rating,0)) rating,SUM(adopted) adoptions FROM club_news_community_interaction GROUP BY template_id) A ON A.template_id=T.id LEFT JOIN club_news_community_interaction M ON M.template_id=T.id AND M.user_id=$user WHERE T.status='published' ORDER BY T.created_at DESC LIMIT 200");
    }
    public static function publish(DbConnection $db,int $club,int $user,int $id,string $name,string $description): int {
        $row=$db->queryRows("SELECT document_json FROM club_news_studio_template WHERE id=$id AND club_id=$club AND user_id=$user")[0]??null;
        if(!$row)throw new DomainException('Eigene Vorlage erforderlich.');$name=ClubPublishingService::text($name,180);if($name==='')throw new DomainException('Bitte einen Vorlagennamen eingeben.');
        $doc=self::cleanTemplate(json_decode($row['document_json'],true,512,JSON_THROW_ON_ERROR));
        return self::write($db,'INSERT INTO club_news_community_template (creator_user_id,club_id,name,description,format,document_json,created_at) VALUES (?,?,?,?,?,?,?)',[$user,$club,$name,ClubPublishingService::text($description,500),$doc['format'],json_encode($doc,JSON_THROW_ON_ERROR),time()]);
    }
    public static function interact(DbConnection $db,int $club,int $user,int $id,string $op,array $raw): int {
        $db->connection->begin_transaction();try{
            $row=$db->queryRows("SELECT * FROM club_news_community_template WHERE id=$id AND status='published' FOR UPDATE")[0]??null;if(!$row)throw new DomainException('Vorlage nicht verfügbar.');
            self::write($db,'INSERT IGNORE INTO club_news_community_interaction(template_id,user_id) VALUES (?,?)',[$id,$user]);$copy=0;
            switch($op){
                case 'community_adopt':$doc=json_decode($row['document_json'],true,512,JSON_THROW_ON_ERROR);$doc['brand']=ClubPublishingService::brand($db,$club);$copy=self::write($db,'INSERT INTO club_news_studio_template (club_id,user_id,name,document_json,created_at) VALUES (?,?,?,?,?)',[$club,$user,$row['name'],json_encode($doc,JSON_THROW_ON_ERROR),time()]);self::write($db,'UPDATE club_news_community_interaction SET adopted=adopted+1 WHERE template_id=? AND user_id=?',[$id,$user]);break;
                case 'community_rate':$rating=(int)($raw['rating']??0);if($rating<1||$rating>5)throw new DomainException('Bewertung zwischen 1 und 5 erforderlich.');self::write($db,'UPDATE club_news_community_interaction SET rating=? WHERE template_id=? AND user_id=?',[$rating,$id,$user]);break;
                case 'community_favorite':self::write($db,'UPDATE club_news_community_interaction SET favorite=1-favorite WHERE template_id=? AND user_id=?',[$id,$user]);break;
                case 'community_report':$reason=ClubPublishingService::text($raw['reason']??'',500);if(!$reason)throw new DomainException('Bitte einen Meldegrund angeben.');self::write($db,'UPDATE club_news_community_interaction SET report_reason=? WHERE template_id=? AND user_id=?',[$reason,$id,$user]);break;
                default:throw new DomainException('Unbekannte Aktion.');
            }$db->connection->commit();return $copy;
        }catch(Throwable $e){$db->connection->rollback();throw $e;}
    }
    public static function share(DbConnection $db,int $id,int $user): void {
        if($user<1||!self::ready($db)||!$db->queryRows("SELECT N.id FROM club_news N JOIN club_news_studio S ON S.news_id=N.id WHERE N.id=$id AND N.published=1 AND S.status='published'"))throw new DomainException('Beitrag nicht verfügbar.');
        self::write($db,'INSERT IGNORE INTO club_news_studio_share (news_id,user_id,share_day) VALUES (?,?,?)',[$id,$user,date('Y-m-d')]);
    }
    public static function statistics(DbConnection $db,int $club,string $range,string $from,string $to): array {
        $today=date('Y-m-d');$valid=static function($d){$v=DateTimeImmutable::createFromFormat('!Y-m-d',$d);return $v&&$v->format('Y-m-d')===$d;};
        if($range==='current'||$range==='last'){$season=$db->queryRows("SELECT MIN(M.datum) first_match,MAX(M.datum) last_match FROM spiel M JOIN saison S ON S.id=M.saison_id JOIN verein V ON V.liga_id=S.liga_id WHERE V.id=$club AND S.id=(SELECT MAX(S2.id) FROM saison S2 WHERE S2.liga_id=V.liga_id AND S2.beendet=".($range==='last'?1:0).")")[0]??[];$from=!empty($season['first_match'])?date('Y-m-d',(int)$season['first_match']):$today;$to=$range==='current'?$today:(!empty($season['last_match'])?date('Y-m-d',(int)$season['last_match']):$today);}
        elseif($range==='all'){$from='1970-01-01';$to=$today;}elseif($range!=='custom'||!$valid($from)||!$valid($to)||$from>$to){$range='month';$from=date('Y-m-d',strtotime('-29 days'));$to=$today;}
        $start=strtotime($from);$end=strtotime($to.' +1 day');$base=" JOIN club_news N ON N.id=S.news_id WHERE N.verein_id=$club";
        $reads=" FROM club_news_studio_view V JOIN club_news_studio S ON S.news_id=V.news_id $base AND V.view_day BETWEEN '$from' AND '$to'";
        $tot=$db->queryRows('SELECT COUNT(*) views,COUNT(DISTINCT V.user_id) readers'.$reads)[0];
        $series=$db->queryRows('SELECT V.view_day day,COUNT(*) views'.$reads.' GROUP BY V.view_day ORDER BY V.view_day');
        $week=$db->queryRows('SELECT WEEKDAY(V.view_day) day,COUNT(*) views'.$reads.' GROUP BY WEEKDAY(V.view_day) ORDER BY day');
        $articles=$db->queryRows("SELECT N.id,N.title,S.format,COUNT(V.user_id) views FROM club_news_studio S JOIN club_news N ON N.id=S.news_id LEFT JOIN club_news_studio_view V ON V.news_id=N.id AND V.view_day BETWEEN '$from' AND '$to' WHERE N.verein_id=$club AND ((N.created_at>=$start AND N.created_at<$end AND N.published=1) OR V.user_id IS NOT NULL) GROUP BY N.id,N.title,S.format ORDER BY views DESC LIMIT 150");
        $formats=$db->queryRows('SELECT S.format,COUNT(*) views'.$reads.' GROUP BY S.format ORDER BY views DESC');
        $metrics=['views'=>(int)$tot['views'],'readers'=>(int)$tot['readers'],'likes'=>0,'comments'=>0,'shares'=>0,'followers'=>0];
        foreach(['likes'=>'social_feed_like','comments'=>'social_feed_comment'] as $key=>$table)if($db->queryRows("SHOW TABLES LIKE '$table'"))$metrics[$key]=(int)$db->queryRows("SELECT COUNT(*) total FROM $table E JOIN club_news_studio S ON S.social_post_id=E.post_id $base AND E.created_at >= $start AND E.created_at < $end")[0]['total'];
        if($db->queryRows("SHOW TABLES LIKE 'social_feed_follow'"))$metrics['followers']=(int)$db->queryRows("SELECT COUNT(*) total FROM social_feed_follow WHERE verein_id=$club AND created_at >= $start AND created_at < $end")[0]['total'];
        if(self::ready($db))$metrics['shares']=(int)$db->queryRows("SELECT COUNT(*) total FROM club_news_studio_share E JOIN club_news_studio S ON S.news_id=E.news_id $base AND E.share_day BETWEEN '$from' AND '$to'")[0]['total'];
        $metrics['rate']=$metrics['views']?round(100*($metrics['likes']+$metrics['comments']+$metrics['shares'])/$metrics['views'],1):0;
        return compact('range','from','to','metrics','series','week','articles','formats');
    }
}
