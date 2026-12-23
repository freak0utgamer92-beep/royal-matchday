<?php
require_once __DIR__.'/ClubPublishingPlusService.class.php';
/** Structured club publications stored beside the existing canonical club_news record. */
final class ClubPublishingService {
    public const FORMATS=[
        'blog'=>['Vereinsblog','Persönliche Berichte und Geschichten aus dem Verein.'],
        'homepage'=>['Vereinshomepage','Offizielle Clubnachrichten mit großem Titelbereich.'],
        'press'=>['Pressemitteilung','Briefkopf, Datum, Stellungnahme und Unterschrift.'],
        'magazine'=>['Vereinsmagazin','Mehrseitige Reportagen und Clubgeschichten.'],
        'story'=>['Präsentation / Story','Interaktive Folien für Analysen und Projekte.'],
        'announcement'=>['Announcement','Bildstarke Transfer- und Vereinsankündigungen.'],
        'matchday'=>['Stadionmagazin','Spieltag, Mannschaft und Gegner im Magazinformat.'],
        'interview'=>['Interview','Fragen, Antworten und Zitate.']
    ];
    public static function ready(DbConnection $db): bool {return (bool)$db->queryRows("SHOW TABLES LIKE 'club_news_studio'");}
    private static function statement(DbConnection $db,string $sql,array $values): int {
        $s=$db->connection->prepare($sql);$s->bind_param(str_repeat('s',count($values)),...$values);if(!$s->execute())throw new RuntimeException('Speichern fehlgeschlagen.');$affected=$s->affected_rows;$s->close();return $affected;
    }
    private static function encode(array $value): string {return json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);}
    public static function text($value,int $max): string {return mb_substr(trim(strip_tags((string)$value)),0,$max);}
    public static function csrf(): string {return $_SESSION['club_publishing_csrf']??=bin2hex(random_bytes(32));}
    public static function requireManager(DbConnection $db,WebSoccer $ws,int $club): int {
        $id=(int)($ws->getUser()->id??0);
        if($club<1||$id<1||!SocialFeedDataService::userManagesClub($db,$id,$club))throw new DomainException('Dieses Club Publishing Studio gehört einem anderen Verein.');return $id;
    }
    public static function settings(DbConnection $db): array {
        $defaults=['daily_limit'=>5,'min_interval'=>120,'max_pages'=>24,'media_quota'=>100*1024*1024];
        if(!$db->queryRows("SHOW TABLES LIKE 'club_news_studio_settings'"))return $defaults;
        foreach($db->queryRows('SELECT setting_key,setting_value FROM club_news_studio_settings') as $r)if(isset($defaults[$r['setting_key']]))$defaults[$r['setting_key']]=(int)$r['setting_value'];return $defaults;
    }
    public static function brand(DbConnection $db,int $club): array {
        $row=$db->queryRows('SELECT payload FROM club_news_brand WHERE club_id='.$club)[0]??null;
        return self::normalizeBrand($row?json_decode($row['payload'],true)?:[]:[]);
    }
    public static function normalizeBrand(array $brand): array {
        $out=['primary'=>'#C8102E','secondary'=>'#172B4D','accent'=>'#2869D8','font'=>'Inter','footer'=>''];
        foreach(['primary','secondary','accent'] as $key)if(preg_match('/^#[a-fA-F0-9]{6}$/D',(string)($brand[$key]??'')))$out[$key]=$brand[$key];
        if(in_array($brand['font']??'',['Inter','Georgia','Arial','Verdana','Trebuchet MS'],true))$out['font']=$brand['font'];$out['footer']=self::text($brand['footer']??'',500);
        $out['signature_style']=in_array($brand['signature_style']??'',['drawn','classic','handwritten','modern','official','uploaded'],true)?$brand['signature_style']:'drawn';
        $out['signer']=self::text($brand['signer']??'',120);
        $out['signer_role']=self::text($brand['signer_role']??'',120);
        $out['signature_media']=max(0,(int)($brand['signature_media']??0));
        $out['signature_strokes']=self::signatureStrokes($brand['signature_strokes']??[]);
        $out['signature_logo']=!empty($brand['signature_logo']);
        return $out;
    }
    public static function saveBrand(DbConnection $db,int $club,array $brand): void
    {
        $brand=self::normalizeBrand($brand);
        if ($brand['signature_media'] && !$db->queryRows('SELECT id FROM club_news_studio_media WHERE club_id='.$club.' AND id='.$brand['signature_media'])) {
            throw new DomainException('Bitte ein Unterschriftenbild aus der eigenen Medienbibliothek auswählen.');
        }
        self::statement($db,'INSERT INTO club_news_brand (club_id,payload) VALUES (?,?) ON DUPLICATE KEY UPDATE payload=VALUES(payload)',[$club,self::encode($brand)]);
    }

    public static function signatureStrokes($raw): array
    {
        $result=[];
        foreach (array_slice((array)$raw,0,30) as $stroke) {
            $points=[];
            foreach (array_slice((array)$stroke,0,500) as $point) {
                if (!is_array($point) || !isset($point[0],$point[1]) || !is_numeric($point[0]) || !is_numeric($point[1])) continue;
                $points[]=[round(max(0,min(1,(float)$point[0])),4),round(max(0,min(1,(float)$point[1])),4)];
            }
            if (count($points)>1) $result[]=$points;
        }
        return $result;
    }
    public static function media(DbConnection $db,WebSoccer $ws,int $club): array {
        $rows=$db->queryRows('SELECT id,name,file,bytes,created_at FROM club_news_studio_media WHERE club_id='.$club.' ORDER BY id DESC LIMIT 200');
        foreach($rows as &$row)$row['url']=ClubNewsDataService::uploadPublicPath($ws,$row['file']);unset($row);return $rows;
    }
    public static function upload(DbConnection $db,WebSoccer $ws,int $club,int $user,array $file): int {
        if (($file['error']??1)!==UPLOAD_ERR_OK || !is_uploaded_file((string)($file['tmp_name']??''))) throw new DomainException('Bitte eine Bilddatei innerhalb des Uploadlimits auswählen.');
        $size=(int)filesize($file['tmp_name']);
        $info=$size>0 && $size<=ClubNewsDataService::MAX_UPLOAD_BYTES ? @getimagesize($file['tmp_name']) : false;
        $extension=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$info['mime']??'']??null;
        if (!$extension || $info[0]*$info[1]>20000000) {
            throw new DomainException('Bitte ein JPG-, PNG- oder WebP-Bild innerhalb des Größenlimits verwenden.');
        }

        $basename=null;
        $db->connection->begin_transaction();
        try {
            $owner=$db->queryRows('SELECT user_id,status,nationalteam FROM verein WHERE id='.$club.' FOR UPDATE')[0]??null;
            if (!$owner || (int)$owner['user_id']!==$user || (int)$owner['status']!==1 || (int)$owner['nationalteam']===1) {
                throw new DomainException('Vereinszuordnung hat sich geändert.');
            }
            $used=(int)($db->queryRows('SELECT COALESCE(SUM(bytes),0) total FROM club_news_studio_media WHERE club_id='.$club)[0]['total']??0);
            $limit=self::settings($db)['media_quota'];
            if ($used+$size>$limit) throw new DomainException('Der Vereinsspeicher reicht für dieses Bild nicht aus.');
            $basename=ClubNewsDataService::processUploadedImage($ws,$file['tmp_name'],'bild.'.$extension,true);
            $bytes=(int)filesize(ClubNewsDataService::uploadDirPhysical().'/'.$basename);
            if ($used+$bytes>$limit) throw new DomainException('Der Vereinsspeicher reicht für dieses Bild nicht aus.');
            self::statement($db,'INSERT INTO club_news_studio_media (club_id,user_id,name,file,bytes,created_at) VALUES (?,?,?,?,?,?)',
                [$club,$user,self::text($file['name']??'',180)?:'Bild',$basename,$bytes,time()]);
            $id=(int)$db->connection->insert_id;
            $db->connection->commit();
            return $id;
        } catch (Throwable $error) {
            $db->connection->rollback();
            if ($basename) @unlink(ClubNewsDataService::uploadDirPhysical().'/'.$basename);
            throw $error;
        }
    }
    private static function mediaItem(DbConnection $db,WebSoccer $ws,int $club,int $id): array {
        $r=$db->queryRows('SELECT id,name,file FROM club_news_studio_media WHERE club_id='.$club.' AND id='.$id)[0]??null;
        if(!$r)throw new DomainException('Dieses Medium gehört nicht zu deinem Verein.');$r['url']=ClubNewsDataService::uploadPublicPath($ws,$r['file']);return $r;
    }
    public static function stadiumAsset(WebSoccer $ws, DbConnection $db, int $club): array
    {
        $team=ClubNewsDataService::enrichClubForView($ws,$db,TeamsDataService::getTeamById($ws,$db,$club));
        $url=$team['stadium_image']??'';
        if (!$url) $url=$ws->getConfig('context_root').'/img/assets/stadium/asset_stadium_default_large_night.webp';
        return ['name'=>'Stadionmotiv','url'=>$url];
    }
    public static function defaultDocument(string $format,array $brand): array {
        if(!isset(self::FORMATS[$format]))$format='blog';
        $types=match($format){'press'=>['text','signature'],'interview'=>['heading','quote'],'announcement'=>['image','heading'],'matchday'=>['heading','match','text'],'homepage'=>['image','heading','text'],'magazine'=>['heading','image','text','pagebreak','heading','text'],'story'=>['heading','text','pagebreak','heading','text'],default=>['text']};
        $blocks=[];foreach($types as $t)$blocks[]=['id'=>bin2hex(random_bytes(6)),'type'=>$t,'text'=>''];
        return ['schema'=>1,'format'=>$format,'title'=>'','subtitle'=>'','category'=>'sonder','tags'=>'','cover'=>0,'brand'=>$brand,'blocks'=>$blocks,'channels'=>['club'=>true,'royal'=>true,'social'=>false],'teaser'=>''];
    }
    private static function imageFrame(array $frame): array
    {
        return [
            'ratio'=>in_array($frame['ratio']??'',['original','wide','landscape','square','portrait'],true)?$frame['ratio']:'original',
            'x'=>min(100,max(0,(int)($frame['x']??50))),
            'y'=>min(100,max(0,(int)($frame['y']??50))),
            'width'=>min(100,max(20,(int)($frame['width']??100))),
            'align'=>in_array($frame['align']??'',['left','center','right'],true)?$frame['align']:'center',
            'caption'=>self::text($frame['caption']??'',500),
        ];
    }
    private static function safeHtml(string $html): string {
        if(strlen($html)>30000)throw new DomainException('Textblock zu lang.');
        require_once __DIR__.'/PublicWebsiteService.class.php';
        $html=PublicWebsiteService::cleanHtml($html,null,true);
        // Media is an explicit ownership-checked block, never embedded in rich text.
        $html=preg_replace('~<(?:img|iframe|video)\b[^>]*>.*?</(?:iframe|video)>|<img\b[^>]*>~is','',$html);
        return $html;
    }
    public static function normalize(DbConnection $db,WebSoccer $ws,int $club,array $raw,?array $previous=null,bool $publish=false): array {
        $format=(string)($raw['format']??'');if(!isset(self::FORMATS[$format]))throw new DomainException('Unbekanntes Format.');
        $title=self::text($raw['title']??'',220);if($publish&&mb_strlen($title)<2)throw new DomainException('Bitte einen Titel eingeben.');
        $doc=['schema'=>1,'format'=>$format,'title'=>$title,'subtitle'=>self::text($raw['subtitle']??'',500),'category'=>in_array($raw['category']??'',ClubNewsDataService::getCategoryKeys(),true)?$raw['category']:'sonder','tags'=>self::text($raw['tags']??'',500),'brand'=>self::normalizeBrand((array)($raw['brand']??[])),'cover'=>(int)($raw['cover']??0),'blocks'=>[],'channels'=>[],'teaser'=>self::text($raw['teaser']??'',500)];
        if (is_string($raw['story_event']??null) && isset(ClubPublishingCatalog::QUICK[$raw['story_event']])) $doc['story_event']=$raw['story_event'];
        unset($doc['brand']['signature_strokes'],$doc['brand']['signature_media']);
        $doc['design_layout']=in_array($raw['design_layout']??'',['feature','split','statement','columns','cover','minimal'],true)?$raw['design_layout']:'';
        foreach(['club','royal','social'] as $channel)$doc['channels'][$channel]=!empty($raw['channels'][$channel]);
        if($doc['cover']){
            $doc['cover_media']=self::mediaItem($db,$ws,$club,$doc['cover']);
            $doc['cover_frame']=self::imageFrame((array)($raw['cover_frame']??[]));
        }
        $blocks=$raw['blocks']??[];if(!is_array($blocks)||count($blocks)>120)throw new DomainException('Maximal 120 Blöcke pro Beitrag.');
        $old=[];foreach($previous['blocks']??[] as $b)$old[$b['id']]=$b;
        $seen=[];$pages=1;$hasContent=false;
        foreach($blocks as $block){if(!is_array($block))throw new DomainException('Ungültiger Block.');$id=(string)($block['id']??'');if(!preg_match('/^[a-zA-Z0-9_-]{1,48}$/D',$id)||isset($seen[$id]))throw new DomainException('Ungültige Block-ID.');$seen[$id]=true;$type=(string)($block['type']??'');$b=['id'=>$id,'type'=>$type,'text'=>'','align'=>in_array($block['align']??'',['left','center','right','justify'],true)?$block['align']:'left','size'=>max(12,min(72,(int)($block['size']??18))),'width'=>max(20,min(100,(int)($block['width']??100))),'rotation'=>max(-15,min(15,(int)($block['rotation']??0)))];
            switch($type){
                case 'text':case 'quote':case 'callout':case 'question':$b['html']=self::safeHtml((string)($block['html']??htmlspecialchars((string)($block['text']??''),ENT_QUOTES,'UTF-8')));$hasContent=$hasContent||trim(strip_tags($b['html']))!=='';$b['attribution']=self::text($block['attribution']??'',180);break;
                case 'heading':case 'list':case 'table':$b['text']=self::text($block['text']??'',10000);$hasContent=$hasContent||$b['text']!=='';break;
                case 'image':case 'gallery':$ids=$type==='image'?[(int)($block['media_id']??0)]:(array)($block['media_ids']??[]);$b['media_ids']=[];$b['media']=[];foreach(array_slice(array_unique(array_map('intval',$ids)),0,10) as $mid)if($mid>0){$b['media_ids'][]=$mid;$b['media'][]=self::mediaItem($db,$ws,$club,$mid);}$b['media_id']=$b['media_ids'][0]??0;
                    if (!$b['media'] && ($block['asset']??'')==='stadium') {
                        $b['asset']='stadium';
                        $b['media'][]=self::stadiumAsset($ws,$db,$club);
                    }
                    $b['caption']=self::text($block['caption']??'',500);$b['image_frame']=self::imageFrame((array)($block['image_frame']??[]));$hasContent=$hasContent||count($b['media'])>0;break;
                case 'competition':case 'manager':case 'transfer':case 'match':case 'player':case 'club':$ref=(int)($block['ref']??0);$b['ref']=$ref;if(!$ref&&$type!=='club')break;$b['variant']=in_array($block['variant']??'',['compact','portrait','detail'],true)?$block['variant']:'compact';
                    $b['source']=in_array($block['source']??'',['youth','loan','loan_end','cup','youth_league','archive'],true)?$block['source']:'';
                    $snapshot=self::snapshot($db,$ws,$club,$type,$ref,$b['source'],$publish);
                    $b['snapshot']=isset($old[$id]['snapshot'])&&($old[$id]['type']??'')===$type
                        &&(int)($old[$id]['ref']??0)===$ref&&($old[$id]['source']??'')===$b['source']
                        ?$old[$id]['snapshot']:$snapshot;
                    $hasContent=true;break;
                case 'signature':$b['signature_style']=in_array($block['signature_style']??'',['drawn','classic','handwritten','modern','official','uploaded'],true)?$block['signature_style']:'drawn';$b['signer']=self::text($block['signer']??'',120);$b['signer_role']=self::text($block['signer_role']??'',120);$b['signature_media']=(int)($block['signature_media']??0);if($b['signature_style']==='uploaded'&&$b['signature_media'])$b['signature_image']=self::mediaItem($db,$ws,$club,$b['signature_media']);$hasContent=$hasContent||($b['signature_style']!=='drawn'&&($b['signature_style']!=='uploaded'||isset($b['signature_image'])));$b['strokes']=self::signatureStrokes($block['strokes']??[]);$b['signature_logo']=!empty($block['signature_logo']);$hasContent=$hasContent||!empty($b['strokes']);break;
                case 'button':$b['text']=self::text($block['text']??'',120);$url=(string)($block['url']??'');$b['url']=preg_match('~^https://[^\s]+$~D',$url)&&filter_var($url,FILTER_VALIDATE_URL)?$url:'';$hasContent=$hasContent||$b['url']!=='';break;
                case 'video':$url=(string)($block['url']??'');$b['url']=preg_match('~^https://(?:www\.youtube-nocookie\.com/embed/[A-Za-z0-9_-]{11}|player\.vimeo\.com/video/[0-9]+)$~D',$url)?$url:'';$hasContent=$hasContent||$b['url']!=='';break;
                case 'shape':if(!ClubPublishingPlusService::graphicFormat($format)||empty($raw['graphic']))throw new DomainException('Formen sind nur im Grafikeditor verfügbar.');$hasContent=true;break;case 'pagebreak':$b['text']=self::text($block['text']??'',100);$pages++;break;case 'divider':case 'space':break;
                default:throw new DomainException('Nicht unterstützter Inhaltsblock.');
            }if(ClubPublishingPlusService::graphicFormat($format)&&(!empty($raw['graphic'])||isset($block['layout']))&&$type!=='pagebreak')$b['layout']=ClubPublishingPlusService::layout((array)($block['layout']??[]));$doc['blocks'][]=$b;
        }
        if($pages>self::settings($db)['max_pages'])throw new DomainException('Maximale Seitenanzahl überschritten.');if($publish&&!$hasContent)throw new DomainException('Bitte mindestens einen Inhaltsblock ausfüllen.');
        $doc['graphic']=ClubPublishingPlusService::graphicFormat($format)&&!empty($raw['graphic']);$doc['pages']=$pages;return $doc;
    }
    private static function snapshot(DbConnection $db,WebSoccer $ws,int $club,string $type,int $ref,string $source='',bool $publish=false): array {
        if ($type==='club' && !$ref) $ref=$club;
        if ($ref<1) throw new DomainException('Dieses Spielweltobjekt ist nicht verfügbar.');
        $row=ClubPublishingObjects::find($db,$ws,$club,$type,'',$ref,[
            'scope'=>!$publish&&LeagueVisibilityService::isAdminUser($ws)?'admin':'world',
            'source'=>$source,
        ])[0]??null;
        if (!$row) throw new DomainException($publish
            ?'Ein verknüpftes Spielweltobjekt ist nicht zur Veröffentlichung freigegeben.'
            :'Dieses Spielweltobjekt ist nicht verfügbar.');
        return $row;
    }
    public static function get(DbConnection $db,int $id,bool $forUpdate=false): ?array {
        if(!self::ready($db))return null;$r=$db->queryRows('SELECT N.*,S.status,S.revision,S.scheduled_at,S.document_json,S.created_by,S.last_error,S.social_post_id FROM club_news N JOIN club_news_studio S ON S.news_id=N.id WHERE N.id='.$id.($forUpdate?' FOR UPDATE':''))[0]??null;
        if($r)$r['document']=json_decode($r['document_json'],true,512,JSON_THROW_ON_ERROR);return $r;
    }
    public static function list(DbConnection $db,int $club): array {return $db->queryRows('SELECT N.id,N.title,N.created_at,N.updated_at,N.published,S.status,S.format,S.revision,S.scheduled_at,S.views,S.last_error FROM club_news N LEFT JOIN club_news_studio S ON S.news_id=N.id WHERE N.verein_id='.$club.' ORDER BY N.updated_at DESC,N.id DESC LIMIT 150');}
    public static function save(DbConnection $db,WebSoccer $ws,int $club,int $user,int $id,int $revision,array $raw,string $mode,int $scheduled=0): int {
        self::requireManager($db,$ws,$club);$now=time();$db->connection->begin_transaction();
        try{
            // Lock the club row to serialize publication limits and manager changes.
            $owner=$db->queryRows('SELECT id,user_id,name,bild,status,nationalteam FROM verein WHERE id='.$club.' FOR UPDATE')[0]??null;if(!$owner||(int)$owner['user_id']!==$user||(int)$owner['status']!==1||(int)$owner['nationalteam']===1)throw new DomainException('Vereinszuordnung hat sich geändert.');
            $existing=$id?self::get($db,$id,true):null;if($id&&(!$existing||(int)$existing['verein_id']!==$club))throw new DomainException('Beitrag nicht verfügbar.');
            if($existing&&(int)$existing['revision']!==$revision)throw new DomainException('Der Beitrag wurde in einem anderen Fenster geändert. Bitte neu laden.');
            if($existing&&$existing['status']==='published'&&$mode!=='publish')throw new DomainException('Veröffentlichte Beiträge bitte als neue Version veröffentlichen oder duplizieren.');
            $doc=self::normalize($db,$ws,$club,$raw,$existing&&$existing['status']==='published'?$existing['document']:null,$mode!=='draft');
            $doc['club_snapshot']=['name'=>$owner['name'],'logo'=>LeagueNewsDataService::getClubPictureUrl($ws,$owner['bild'])];
            $author=$db->queryRows('SELECT nick FROM `user` WHERE id='.(int)($existing['author_user_id']??$user))[0]['nick']??'';$doc['author']=$author;
            if($existing&&$existing['status']==='published'){$doc['club_snapshot']=$existing['document']['club_snapshot'];$doc['author']=$existing['document']['author'];}
            $status=$mode==='publish'?'published':($mode==='schedule'?'scheduled':'draft');if($status==='scheduled'&&$scheduled<=$now)throw new DomainException('Bitte einen zukünftigen Veröffentlichungszeitpunkt wählen.');
            if($status==='published'&&(!$existing||$existing['status']!=='published'))self::checkLimit($db,$club,$now);
            $doc['publication_date']=$existing&&$existing['status']==='published'?(int)$existing['created_at']:($status==='scheduled'?$scheduled:$now);
            $title=$doc['title']?:'Unbenannter Entwurf';$pub=(int)($status==='published');$next=$revision+1;$json=self::encode($doc);
            if(!$id){self::statement($db,'INSERT INTO club_news (verein_id,title,author_user_id,category,created_at,updated_at,published) VALUES (?,?,?,?,?,?,?)',[$club,$title,$user,$doc['category'],$doc['publication_date'],$now,$pub]);$id=(int)$db->connection->insert_id;self::statement($db,'INSERT INTO club_news_studio (news_id,created_by,format,status,revision,scheduled_at,document_json,created_at,channel_club,channel_royal,channel_social) VALUES (?,?,?,?,?,?,?,?,?,?,?)',[$id,$user,$doc['format'],$status,1,$status==='scheduled'?$scheduled:0,$json,$now,(int)$doc['channels']['club'],(int)$doc['channels']['royal'],(int)$doc['channels']['social']]);$next=1;}
            else {self::statement($db,'UPDATE club_news SET title=?,category=?,created_at=?,updated_at=?,published=? WHERE id=?',[$title,$doc['category'],$doc['publication_date'],$now,$pub,$id]);self::statement($db,'UPDATE club_news_studio SET format=?,status=?,revision=?,scheduled_at=?,document_json=?,created_by=?,channel_club=?,channel_royal=?,channel_social=?,last_error=\'\' WHERE news_id=?',[$doc['format'],$status,$next,$status==='scheduled'?$scheduled:0,$json,$user,(int)$doc['channels']['club'],(int)$doc['channels']['royal'],(int)$doc['channels']['social'],$id]);}
            self::statement($db,'INSERT INTO club_news_studio_version (news_id,revision,user_id,created_at,document_json) VALUES (?,?,?,?,?)',[$id,$next,$user,$now,$json]);
            $db->connection->commit();
        }catch(Throwable $e){$db->connection->rollback();throw $e;}
        if($status==='published')self::distribute($db,$ws,$id);return $id;
    }
    public static function checkLimit(DbConnection $db,int $club,int $now): void {
        $rules=self::settings($db);$r=$db->queryRows('SELECT COUNT(*) total,COALESCE(MAX(created_at),0) last FROM club_news WHERE verein_id='.$club.' AND published=1 AND created_at>='.($now-86400))[0];
        if((int)$r['total']>=$rules['daily_limit']||$now-(int)$r['last']<$rules['min_interval'])throw new DomainException('Das Veröffentlichungslimit oder der Mindestabstand des Vereins ist erreicht.');
    }
    public static function distribute(DbConnection $db,WebSoccer $ws,int $id): void {
        $db->connection->begin_transaction();try{$lock=$db->queryRows('SELECT news_id FROM club_news_studio WHERE news_id='.$id.' FOR UPDATE');$row=self::get($db,$id,true);if($row&&$row['status']==='published'&&!$row['social_post_id']&&!empty($row['document']['channels']['social'])){
            $url=$ws->getInternalUrl('club-news-details','id='.$id,true);if(!filter_var($url,FILTER_VALIDATE_URL))throw new RuntimeException('Spiel-URL für Social Feed fehlt.');
            $text=$row['document']['teaser']?:$row['title'];$post=SocialFeedDataService::createSystemPost($db,(int)$row['verein_id'],$text,$url,'Vereinsnews lesen','club_news',true);if(!$post)throw new RuntimeException('Social-Teaser konnte nicht veröffentlicht werden.');self::statement($db,'UPDATE club_news_studio SET social_post_id=?,last_error=\'\' WHERE news_id=?',[$post,$id]);}
            $db->connection->commit();}catch(Throwable $e){$db->connection->rollback();self::statement($db,'UPDATE club_news_studio SET last_error=? WHERE news_id=?',[self::text($e->getMessage(),200),$id]);}
    }
    public static function runScheduled(DbConnection $db,WebSoccer $ws): void {
        if(!self::ready($db))return;$now=time();foreach($db->queryRows("SELECT news_id FROM club_news_studio WHERE status='scheduled' AND scheduled_at<=$now ORDER BY scheduled_at,news_id LIMIT 20") as $q){$id=(int)$q['news_id'];$db->connection->begin_transaction();try{
            $row=self::get($db,$id);if(!$row){$db->connection->rollback();continue;}$club=(int)$row['verein_id'];$owner=$db->queryRows('SELECT user_id,status,nationalteam FROM verein WHERE id='.$club.' FOR UPDATE')[0]??null;$db->queryRows('SELECT news_id FROM club_news_studio WHERE news_id='.$id.' FOR UPDATE');$row=self::get($db,$id,true);
            if(!$row||$row['status']!=='scheduled'||(int)$row['scheduled_at']>$now){$db->connection->rollback();continue;}
            if(!$owner||(int)$owner['user_id']!==(int)$row['created_by']||(int)$owner['status']!==1||(int)$owner['nationalteam']===1){self::statement($db,"UPDATE club_news_studio SET status='paused',last_error='Managerwechsel: erneute Freigabe erforderlich' WHERE news_id=?",[$id]);$db->connection->commit();continue;}
            $doc=$row['document'];
            try {
                foreach ($doc['blocks']??[] as $block) {
                    if (in_array($block['type']??'',ClubPublishingObjects::TYPES,true) && (!empty($block['ref']) || $block['type']==='club')) {
                        self::snapshot($db,$ws,$club,$block['type'],(int)($block['ref']??0),$block['source']??'',true);
                    }
                }
            } catch (DomainException $error) {
                self::statement($db,"UPDATE club_news_studio SET status='paused',last_error=? WHERE news_id=?",[$error->getMessage(),$id]);
                $db->connection->commit();
                continue;
            }
            self::checkLimit($db,$club,$now);$doc['publication_date']=$now;self::statement($db,"UPDATE club_news_studio SET status='published',document_json=?,last_error='' WHERE news_id=?",[self::encode($doc),$id]);self::statement($db,'UPDATE club_news SET published=1,created_at=?,updated_at=? WHERE id=?',[$now,$now,$id]);$db->connection->commit();self::distribute($db,$ws,$id);
        }catch(Throwable $e){$db->connection->rollback();self::statement($db,'UPDATE club_news_studio SET last_error=? WHERE news_id=?',[self::text($e->getMessage(),200),$id]);}}
        foreach($db->queryRows("SELECT news_id FROM club_news_studio WHERE status='published' AND channel_social=1 AND social_post_id=0 LIMIT 10") as $q)self::distribute($db,$ws,(int)$q['news_id']);
    }
    public static function archive(DbConnection $db,int $club,int $id): void {$row=self::get($db,$id);if(!$row||(int)$row['verein_id']!==$club)throw new DomainException('Beitrag fehlt.');$db->connection->begin_transaction();try{$db->queryRows('SELECT id FROM verein WHERE id='.$club.' FOR UPDATE');self::statement($db,"UPDATE club_news_studio SET status='archived',scheduled_at=0 WHERE news_id=?",[$id]);self::statement($db,'UPDATE club_news SET published=0 WHERE id=?',[$id]);$db->connection->commit();}catch(Throwable $e){$db->connection->rollback();throw $e;}}
    public static function managePost(DbConnection $db, WebSoccer $ws, int $club, int $user, int $id, string $operation): int
    {
        self::requireManager($db,$ws,$club);
        $db->connection->begin_transaction();
        try {
            $owner=$db->queryRows('SELECT user_id FROM verein WHERE id='.$club.' FOR UPDATE')[0]??null;
            $row=self::get($db,$id,true);
            if (!$owner || (int)$owner['user_id']!==$user || !$row || (int)$row['verein_id']!==$club) {
                throw new DomainException('Beitrag nicht verfügbar.');
            }
            $status=$row['status'];
            if ($operation==='duplicate_post') {
                $db->connection->commit();
                return self::save($db,$ws,$club,$user,0,0,$row['document'],'draft');
            }
            $allowed=[
                'delete_post'=>['draft','scheduled','archived','paused'],
                'cancel_schedule'=>['scheduled','paused'],
                'withdraw'=>['published'],
                'restore'=>['archived'],
                'archive'=>['draft','scheduled','published','paused'],
            ];
            if (!in_array($status,$allowed[$operation]??[],true)) throw new DomainException('Diese Aktion ist für den Beitragsstatus nicht verfügbar.');
            if ($operation==='delete_post') {
                if ((int)$row['social_post_id']) throw new DomainException('Bitte veröffentlichte Beiträge zuerst zurückziehen.');
                foreach (['club_news_studio_view','club_news_studio_version','club_news_studio','club_news_block'] as $table) {
                    self::statement($db,"DELETE FROM $table WHERE news_id=?",[$id]);
                }
                if (ClubPublishingPlusService::ready($db)) self::statement($db,'DELETE FROM club_news_studio_share WHERE news_id=?',[$id]);
                self::statement($db,'DELETE FROM club_news WHERE id=?',[$id]);
            } else {
                if (in_array($operation,['withdraw','archive'],true) && (int)$row['social_post_id']) {
                    if (SocialFeedDataService::getPostById($db,(int)$row['social_post_id'])) SocialFeedDataService::deletePost($db,$ws,(int)$row['social_post_id']);
                }
                self::statement($db,"UPDATE club_news_studio SET status=?,scheduled_at=0,social_post_id=0,revision=revision+1 WHERE news_id=?",[$operation==='archive'?'archived':'draft',$id]);
                self::statement($db,'UPDATE club_news SET published=0,updated_at=? WHERE id=?',[time(),$id]);
            }
            $db->connection->commit();
            return $id;
        } catch(Throwable $e) {
            $db->connection->rollback();
            throw $e;
        }
    }
    public static function view(DbConnection $db,int $id,int $user): void {if($user<=0)return;$day=date('Y-m-d');$inserted=self::statement($db,'INSERT IGNORE INTO club_news_studio_view (news_id,user_id,view_day) VALUES (?,?,?)',[$id,$user,$day]);if($inserted>0)$db->connection->query('UPDATE club_news_studio SET views=views+1 WHERE news_id='.$id);}
}
