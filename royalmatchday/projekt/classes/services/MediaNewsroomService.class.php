<?php
/** Persistent fictional editorial personas and selection for the existing Royal Media tables. */
final class MediaNewsroomService {
    private const TYPES = [
        'Top-Transferinsider'=>['transfer','serious',85,98,85,99,10,35,80,98,15,45],
        'Transferreporter'=>['transfer','short',55,85,55,85,40,75,55,85,40,80],
        'Boulevardjournalist'=>['transfer','emotional',35,70,35,75,70,95,40,75,75,99],
        'Vereinsreporter'=>['matches','neutral',65,90,75,98,15,50,70,95,20,55],
        'Ligareporter'=>['matches','neutral',65,90,45,80,20,55,70,95,20,60],
        'Taktikexperte'=>['analysis','analysis',75,98,20,65,5,30,85,99,5,30],
        'Kolumnist'=>['column','critical',60,90,30,75,30,65,70,95,30,80],
        'Nachwuchsexperte'=>['youth','analysis',70,95,55,90,15,50,80,98,15,45],
        'Datenanalyst'=>['analysis','statistics',85,99,15,50,5,25,85,99,5,25],
        'Wirtschaftsjournalist'=>['finance','serious',75,98,50,85,10,40,80,98,10,40],
        'Investigativjournalist'=>['general','serious',85,99,65,95,25,65,75,95,20,60],
        'Interviewer'=>['interview','neutral',60,90,65,95,15,45,60,90,20,60],
        'Auslandskorrespondent'=>['matches','neutral',65,90,60,95,20,55,70,95,20,55],
        'Nachrichtenreporter'=>['general','short',65,90,35,75,10,40,65,90,10,35]
    ];
    private const ROOM_TYPES=['Qualitätsmedium','Boulevardmedium','Transfermedium','Lokalmedium','Ligamedium','Analysemedium','Nachwuchsmedium','Wirtschaftsmedium','Internationales Medium','Fußballmagazin','Nachrichtenagentur'];
    private static function roll(string $seed,string $field,int $min,int $max): int {
        return $min+(int)(hexdec(substr(hash('sha256',$seed.'|'.$field),0,7))%($max-$min+1));
    }
    public static function ready(DbConnection $db): bool {
        return (bool)$db->queryRows("SHOW COLUMNS FROM media_journalist LIKE 'persona_seed'");
    }
    public static function persona(string $seed,string $country,int $index): array {
        $types=array_keys(self::TYPES); $type=$types[$index%count($types)]; $v=self::TYPES[$type];
        $p=['type'=>$type,'topic'=>$v[0],'style'=>$v[1],'country'=>$country,'seed'=>$seed];
        foreach (['research','contacts','risk','expertise','sensation'] as $i=>$field) $p[$field]=self::roll($seed,$field,$v[2+2*$i],$v[3+2*$i]);
        foreach (['network','tactics','data','writing','criticism','emotion','patience','activity','exclusive','objectivity','reach'] as $field) $p[$field]=self::roll($seed,$field,30,95);
        $tier=self::roll($seed,'career',1,100); $p['experience']=$tier<=3?95:($tier<=15?80:($tier<=50?65:($tier<=85?45:20)));
        $p['credibility']=(int)round(.35*$p['research']+.25*$p['objectivity']+.20*$p['expertise']+.10*$p['experience']+.10*70);
        $p['weekly_articles']=$type==='Kolumnist'||$type==='Investigativjournalist'?1:($v[0]==='transfer'||$type==='Ligareporter'?3:2);
        $p['weekly_social']=$v[0]==='transfer'?5:3;
        $p['birth_date']=sprintf('%04d-%02d-%02d',2026-self::roll($seed,'age',24,60),self::roll($seed,'month',1,12),self::roll($seed,'day',1,28));
        $p['career_start']=(int)substr($p['birth_date'],0,4)+self::roll($seed,'career-start',20,24);
        return $p;
    }
    public static function roomPersona(string $seed,string $type): array {
        $traits=[];foreach(['research','exclusive','sensation','risk','speed','analysis','criticism','regional','international'] as $name)$traits[$name]=self::roll($seed,$name,35,90);
        if($type==='Qualitätsmedium'){$traits['research']=self::roll($seed,'research',85,98);$traits['risk']=self::roll($seed,'risk',10,35);}
        if($type==='Boulevardmedium'){$traits['sensation']=self::roll($seed,'sensation',75,99);$traits['risk']=self::roll($seed,'risk',70,95);}
        if($type==='Transfermedium')$traits['exclusive']=self::roll($seed,'exclusive',80,98);
        if($type==='Analysemedium')$traits['analysis']=self::roll($seed,'analysis',85,98);
        return $traits;
    }
    private static function pools(): array {
        $file=dirname(__DIR__,2).'/modules/media_center/data/newsroom_nations.json';
        $regions=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
        // Each entry contains an indigenous fictional name pool and regional media brands.
        $extra=[
            ['Kroatien','Luka Ivančić|Ana Kovačević|Marko Perić|Ivan Babić','Jadran Nogomet',4],
            ['Serbien','Miloš Jovanović|Ana Petrović|Nikola Marković|Stefan Ilić','Fudbal Danas',4],
            ['Dänemark','Mads Jensen|Sofie Nielsen|Emil Larsen|Freja Holm','Nordisk Bold',4],
            ['Schweden','Erik Lindberg|Elin Andersson|Johan Berg|Sara Lund','Svensk Fotbollspuls',4],
            ['Norwegen','Sander Olsen|Ingrid Hansen|Jon Berg|Maja Solberg','Fjordfotball',3],
            ['Polen','Piotr Zieliński|Anna Kowalska|Marek Nowak|Jan Wójcik','Pilka Dzisiaj',3],
            ['Tschechien','Tomáš Novák|Eva Dvořáková|Jan Veselý|Pavel Horák','Fotbalový Den',3],
            ['Griechenland','Nikos Pappas|Eleni Georgiou|Giorgos Nikolaidis|Maria Ioannou','Hellas Football',3],
            ['Irland','Conor Doyle|Aoife Byrne|Sean Walsh|Niall Kelly','Island Touchline',3],
            ['Rumänien','Andrei Stan|Ioana Popescu|Mihai Radu|Vlad Ionescu','Fotbal Carpați',3],
            ['Brasilien','Lucas Almeida|Beatriz Costa|Rafael Santos|Mariana Ribeiro','Bola Brasileira|Mercado do Brasil',8],
            ['Argentinien','Mateo Álvarez|Lucía Romero|Julián Sosa|Martín Aguirre','Fútbol del Sur|Mercado Platense',8],
            ['Uruguay','Diego Pereira|Valentina Silva|Federico Cabrera|Santiago Méndez','Cancha Oriental|Uruguay Deportivo',6],
            ['Kolumbien','Camilo Rojas|Laura Vargas|Andrés Moreno|Daniela Castro','Fútbol Andino|Mercado Cafetero',6],
            ['Chile','Tomás Vidal|Camila Fuentes|Felipe Soto|Javiera Ríos','Balón Austral|Chile Deportivo',6],
            ['Mexiko','Luis Mendoza|Ana Torres|Javier Ruiz|María Castillo','Cancha México|Mercado Azteca',7],
            ['USA','Evan Mitchell|Grace Carter|Noah Brooks|Emma Reed','Stateside Soccer',4],
            ['Kanada','Owen Clarke|Chloe Martin|Liam Fraser|Amélie Dubois','Northern Football',3],
            ['Marokko','Youssef Amrani|Salma Idrissi|Omar Bennani|Nadia El Fassi','Atlas Football',4],
            ['Ägypten','Karim Mansour|Mariam Hassan|Omar Saad|Nour Adel','Nile Touchline',4],
            ['Senegal','Moussa Diop|Awa Ndiaye|Ibrahima Fall|Fatou Sow','Teranga Football',3],
            ['Nigeria','Chidi Okafor|Amaka Eze|Tunde Adeyemi|Ada Nwosu','Naija Football Journal',3],
            ['Ghana','Kwame Mensah|Abena Owusu|Kofi Boateng|Ama Asare','Gold Coast Football',3],
            ['Japan','Haruto Sato|Yui Tanaka|Ren Nakamura|Aoi Yamamoto','Sakura Football',4],
            ['Südkorea','Min-jun Kim|Seo-yeon Lee|Ji-ho Park|Ha-eun Choi','Peninsula Football',4],
            ['China','Wei Chen|Lin Wang|Hao Zhang|Mei Liu','Eastern Touchline',3],
            ['Indien','Arjun Mehta|Ananya Rao|Rohan Shah|Priya Nair','Football Subcontinent',3],
            ['Vietnam','Minh Nguyen|Linh Tran|Huy Pham|Mai Le','Mekong Football',3],
            ['Saudi-Arabien','Faisal Al Harbi|Noura Al Saud|Omar Al Rashid|Sara Al Qahtani','Gulf Football Desk',3],
            ['Indonesien','Rizky Pratama|Ayu Lestari|Dimas Putra|Sari Dewi','Nusantara Football',3],
            ['Australien','Lachlan Harris|Olivia Wilson|Jack Bennett|Mia Cooper','Southern Cross Football',3],
            ['Neuseeland','Tama Wilson|Isla Brown|Finn Taylor|Ruby Scott','Pacific Touchline',3],
        ];
        foreach($extra as [$country,$names,$brands,$people]) $regions[]=['country'=>$country,'names'=>explode('|',$names),'brands'=>explode('|',$brands),'people'=>$people];
        $regions[]=['country'=>'International','names'=>array_merge(...array_map(static fn($r)=>$r['names'],$regions)),
            'brands'=>['Global Football Network','Transfer Radar','World Football Report','Deadline Central','Football Intelligence','Football Heritage'],'people'=>41];
        return $regions;
    }
    public static function catalogue(): array {
        $rooms=[];$people=[];$nationalPools=[];$used=array_fill_keys(['Max Berger','Ben Hoffmann','Sophie Adler','Lukas Weber','Mara König','Tobias Klein','Thomas Ernst','Nina Hartmann','Ben Hofmann','Jan Weiß'],true);
        foreach(self::pools() as $region){
            $country=$region['country'];$brands=$region['brands'];$names=$region['names'];$pool=$names;
            foreach($names as $first) foreach($names as $last){$a=explode(' ',$first,2);$b=explode(' ',$last,2);if(isset($a[1],$b[1]))$pool[]=$a[0].' '.$b[1];}
            $pool=array_values(array_unique($pool));$roomKeys=[];
            if($country!=='International')$nationalPools[$country]=$pool;
            foreach($brands as $brand){$key=substr(hash('sha256','room|'.$country.'|'.$brand),0,32);$roomKeys[]=$key;$rooms[$key]=['name'=>$brand,'country'=>$country,'type'=>self::ROOM_TYPES[count($rooms)%count(self::ROOM_TYPES)]];}
            $cursor=0;
            for($i=0;$i<$region['people'];$i++){
                $nationality=$country;
                if($country==='International') {
                    $nationality=array_keys($nationalPools)[$i%count($nationalPools)];
                    $available=array_values(array_filter($nationalPools[$nationality],static fn($name)=>!isset($used[$name])));
                    if(!$available)throw new RuntimeException('Internationaler Namenspool erschöpft: '.$nationality);
                    $name=$available[0];
                }else{
                    while(isset($pool[$cursor])&&isset($used[$pool[$cursor]]))$cursor++;
                    if(!isset($pool[$cursor]))throw new RuntimeException('Namenspool erschöpft: '.$country);
                    $name=$pool[$cursor++];
                }
                $used[$name]=true;$key=substr(hash('sha256','person|'.$country.'|'.$name),0,32);
                $people[$key]=['name'=>$name,'room'=>$roomKeys[$i%count($roomKeys)],'persona'=>self::persona($key,$nationality,count($people))];
            }
        }
        return ['rooms'=>$rooms,'people'=>$people];
    }
    private static function insert(DbConnection $db,string $sql,array $values): void {
        $s=$db->connection->prepare($sql);$s->bind_param(str_repeat('s',count($values)),...$values);$s->execute();$s->close();
    }
    public static function seed(DbConnection $db): void {
        $catalogue=self::catalogue();$db->connection->begin_transaction();
        try{
            foreach($catalogue['rooms'] as $key=>$r){
                self::insert($db,'INSERT IGNORE INTO media_newsroom (name,short_code,description,founded_year,credibility,awareness,style,specialization,color,enabled,persona_seed,country,room_type) VALUES (?,?,?,?,?,?,?,?,?,1,?,?,?)',[$r['name'],strtoupper(substr($key,0,4)),$r['type'].' · '.$r['country'],2000,self::roll($key,'cred',48,92),self::roll($key,'reach',25,85),'neutral',$r['type'],'#193957',$key,$r['country'],$r['type']]);
                $row=$db->queryRows("SELECT id FROM media_newsroom WHERE persona_seed='".$key."' OR name='".$db->connection->real_escape_string($r['name'])."' LIMIT 1");
                $ids[$key]=(int)($row[0]['id']??0);
                if($ids[$key])self::insert($db,'UPDATE media_newsroom SET persona_json=? WHERE id=? AND persona_json IS NULL',[json_encode(self::roomPersona($key,$r['type'])),$ids[$key]]);
            }
            foreach($catalogue['people'] as $key=>$r){$p=$r['persona'];if(empty($ids[$r['room']]))continue;
                $existing=$db->queryRows("SELECT id FROM media_journalist WHERE persona_seed='".$key."' OR name='".$db->connection->real_escape_string($r['name'])."' LIMIT 1");if($existing)continue;
                self::insert($db,'INSERT IGNORE INTO media_journalist (newsroom_id,name,age,experience,credibility,awareness,specialization,writing_style,is_columnist,data_focus,speculation_tendency,enabled,persona_seed,nationality,journalist_type,persona_json) VALUES (?,?,?,?,?,?,?,?,?,?,?,1,?,?,?,?)',[$ids[$r['room']],$r['name'],self::roll($key,'age',24,60),$p['experience'],$p['credibility'],$p['reach'],$p['type'],$p['style'],(int)($p['topic']==='column'),$p['data'],$p['risk'],$key,$p['country'],$p['type'],json_encode($p,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
            }
            foreach($db->queryRows('SELECT id,name,nationality FROM media_journalist WHERE persona_seed IS NULL') as $j){$key=substr(hash('sha256','existing|'.$j['id']),0,32);$p=self::persona($key,$j['nationality']?:'Deutschland',(int)$j['id']);self::insert($db,'UPDATE media_journalist SET persona_seed=?,nationality=?,journalist_type=?,persona_json=? WHERE id=? AND persona_seed IS NULL',[$key,$p['country'],$p['type'],json_encode($p,JSON_UNESCAPED_UNICODE),$j['id']]);}
            foreach($db->queryRows('SELECT id,room_type FROM media_newsroom WHERE persona_json IS NULL') as $r)self::insert($db,'UPDATE media_newsroom SET persona_json=? WHERE id=? AND persona_json IS NULL',[json_encode(self::roomPersona('legacy-room-'.$r['id'],$r['room_type'])),$r['id']]);
            $db->connection->commit();
        }catch(Throwable $e){$db->connection->rollback();throw $e;}
    }
    public static function choose(DbConnection $db,array $event,int $now): ?array {
        $topic=$event['type']==='column'?'column':($event['category']==='transfer'?'transfer':($event['category']==='analysis'?'analysis':$event['category']));
        $club=(int)($event['club_id']??0);$country='';if($club>0){$rows=$db->queryRows('SELECT L.land FROM verein V JOIN liga L ON L.id=V.liga_id WHERE V.id='.$club);$country=$rows[0]['land']??'';}
        $week=$now-7*86400;$rows=$db->queryRows("SELECT J.id,J.newsroom_id,J.persona_json,J.nationality,J.writing_style,J.credibility,J.experience,N.room_type,N.country,N.persona_json room_persona,C.strength contact_override,(SELECT COUNT(*) FROM media_article A WHERE A.journalist_id=J.id AND A.status='published' AND A.published_at>=$week) AS recent FROM media_journalist J JOIN media_newsroom N ON N.id=J.newsroom_id LEFT JOIN media_journalist_contact C ON C.journalist_id=J.id AND C.club_id=$club WHERE J.enabled=1 AND N.enabled=1");
        $best=null;$bestScore=-1;
        foreach($rows as $j){$p=json_decode($j['persona_json']??'',true);if(!$p||$j['recent']>=($p['weekly_articles']??2))continue;
            $match=$p['topic']===$topic?100:($p['topic']==='general'?65:25);if($match<60)continue;
            $region=$country!==''&&$country===$j['nationality']?100:($j['country']==='International'?80:35);
            $contact=$j['contact_override']!==null?(int)$j['contact_override']:($club?self::roll($p['seed'],'club-'.$club,max(0,$p['contacts']-22),min(100,$p['contacts']+22)):$p['contacts']);
            $r=json_decode($j['room_persona']??'',true)?:[];
            $roomFit=$topic==='transfer'?($r['exclusive']??60):($topic==='analysis'?($r['analysis']??60):($r['research']??60));
            $score=.25*$match+.20*$region+.20*$contact+.15*$p['expertise']+.10*$roomFit+.10*max(0,100-35*(int)$j['recent']);
            $score+=self::roll($p['seed'],($event['story_key']??'').'|rotation',0,8);
            if($score>$bestScore){$bestScore=$score;$best=$j+['selection_score'=>round($score,1),'selected_contact'=>$contact,'selected_topic'=>$topic];}
        }
        return $best;
    }
    public static function isNight(int $timestamp,int $start=1,int $end=9): bool {
        $hour=(int)(new DateTimeImmutable('@'.$timestamp))->setTimezone(new DateTimeZone('Europe/Berlin'))->format('G');
        return $start<$end?($hour>=$start&&$hour<$end):($start>$end&&($hour>=$start||$hour<$end));
    }
    public static function rules(DbConnection $db): array {
        $defaults=['editorial_daily_budget'=>24,'editorial_social_budget'=>36,'editorial_night_start'=>1,'editorial_night_end'=>9,'editorial_paused'=>0];
        foreach($db->queryRows("SELECT meta_key,meta_value FROM media_meta WHERE meta_key IN ('editorial_daily_budget','editorial_social_budget','editorial_night_start','editorial_night_end','editorial_paused')") as $row){$defaults[$row['meta_key']]=(int)$row['meta_value'];}
        return $defaults;
    }
    public static function articleAllowed(DbConnection $db,int $now): bool {
        $r=self::rules($db);if($r['editorial_paused']||self::isNight($now,$r['editorial_night_start'],$r['editorial_night_end']))return false;
        $day=(new DateTimeImmutable('@'.$now))->setTimezone(new DateTimeZone('Europe/Berlin'))->setTime(0,0)->getTimestamp();
        $rows=$db->queryRows("SELECT COUNT(*) total,COALESCE(MAX(published_at),0) last FROM media_article WHERE status='published' AND published_at BETWEEN $day AND $now");$row=$rows[0];
        $limit=self::dailyLimits($db,$now);
        return (int)$row['total']<$limit['articles']&&$now-(int)$row['last']>=1200;
    }
    public static function dailyLimits(DbConnection $db,int $now): array {
        $rules=self::rules($db);
        $date=(new DateTimeImmutable('@'.$now))->setTimezone(new DateTimeZone('Europe/Berlin'))->setTime(0,0);
        $start=$date->getTimestamp();$end=$date->modify('+1 day')->getTimestamp();
        $matches=0;$cups=0;
        if($db->queryRows("SHOW TABLES LIKE 'spiel'")) {
            $row=$db->queryRows("SELECT COUNT(*) total,SUM(spieltyp='Pokalspiel') cups FROM spiel WHERE datum >= $start AND datum < $end AND spieltyp IN ('Ligaspiel','Pokalspiel')")[0];
            $matches=(int)$row['total'];$cups=(int)$row['cups'];
        }
        if($matches>=80||$cups>=12){$articles=16;$social=22;$label='Großer Spieltag';}
        elseif($matches>=12){$articles=12;$social=18;$label='Spieltag';}
        elseif($matches>0){$articles=8;$social=10;$label='Normaler Tag';}
        else{$articles=3;$social=5;$label='Ruhiger Tag';}
        return ['articles'=>max(0,min($articles,$rules['editorial_daily_budget'])),'social'=>max(0,min($social,$rules['editorial_social_budget'])),'label'=>$label];
    }
    public static function queue(DbConnection $db,array $event,int $now): void {
        $key=hash('sha256',($event['story_key']??$event['title']).'|'.($event['phase']??1));
        self::insert($db,'INSERT IGNORE INTO media_editorial_queue (event_key,payload,created_at,news_score) VALUES (?,?,?,?)',[$key,json_encode($event,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$now,(int)($event['news_score']??50)]);
    }
    public static function style(array $event,array $author): array {
        $style=$author['writing_style']??'neutral';$data=$event['data']??[];
        if($event['category']==='transfer'&&$event['type']==='rumor'&&!empty($data['player'])&&!empty($data['target_club'])&&($event['phase']??0)<3){
            $player=$data['player'];$club=$data['target_club'];
            if($style==='serious')$event['title']="$player und $club: Eine unbestätigte Personalie";
            elseif($style==='emotional')$event['title']="$player im Trikot von $club? Eine reizvolle Vorstellung";
            elseif(in_array($style,['analysis','statistics'],true))$event['title']="Wie würde $player sportlich zu $club passen?";
            elseif($style==='short')$event['title']="$player zu $club?";
        }
        return $event;
    }

    public static function socialText(array $context,string $style): string {
        $player=trim((string)($context['player']??''));$club=trim((string)($context['target_club']??''));
        if($player===''||$club==='')return '';
        return match($style){
            'serious'=>"Zu $player und $club: Ein Wechsel ist bislang öffentlich nicht bestätigt. Die Personalie ist eine redaktionelle Überlegung.",
            'emotional'=>"$player im Trikot von $club? Eine spannende Vorstellung. Ob daraus jemals ein Wechsel wird, ist offen.",
            'analysis','statistics'=>"Wie würde $player sportlich zu $club passen? Mich interessiert vor allem seine mögliche Rolle im Kader. Eine bestätigte Verpflichtung gibt es nicht.",
            'short'=>"$player zu $club? Ein Gedankenspiel, kein bestätigter Transfer.",
            'critical'=>"Bei $player und $club wäre zunächst der sportliche Bedarf zu klären. Ein Wechsel ist nicht bestätigt.",
            default=>"Könnte $player eine Option für $club sein? Eine redaktionelle Einschätzung, konkrete Gespräche sind nicht öffentlich bestätigt."
        };
    }

    public static function assess(DbConnection $db,int $articleId,string $assessment,int $now): bool {
        $changes=['confirmed_exclusive'=>1.5,'confirmed_information'=>0.8,'correct_analysis'=>0.2,'transparent_correction'=>0.2,'false_information'=>-1.5,'false_transfer'=>-4.0,'misleading'=>-2.0,'unresolved'=>0.0];
        if(!array_key_exists($assessment,$changes)) throw new InvalidArgumentException('Ungültige Bewertung.');
        $db->connection->begin_transaction();
        try {
            $article=$db->queryRows('SELECT journalist_id,newsroom_id FROM media_article WHERE status=\'published\' AND id='.$articleId.' FOR UPDATE')[0]??null;
            if(!$article) throw new InvalidArgumentException('Veröffentlichter Artikel fehlt.');
            $existing=$db->queryRows('SELECT assessment FROM media_journalist_quality WHERE article_id='.$articleId.' LIMIT 1');
            if($existing){$db->connection->rollback();return false;}
            $journalist=(int)$article['journalist_id'];$room=(int)$article['newsroom_id'];
            $j=$db->queryRows('SELECT credibility FROM media_journalist WHERE id='.$journalist.' FOR UPDATE')[0];
            $last=$db->queryRows('SELECT new_score FROM media_journalist_quality WHERE journalist_id='.$journalist.' ORDER BY reviewed_at DESC,article_id DESC LIMIT 1');
            $old=(float)($last[0]['new_score']??$j['credibility']);$new=max(0,min(100,$old+$changes[$assessment]));
            self::insert($db,'INSERT INTO media_journalist_quality (article_id,assessment,journalist_id,old_score,new_score,reviewed_at) VALUES (?,?,?,?,?,?)',[$articleId,$assessment,$journalist,$old,$new,$now]);
            self::insert($db,'UPDATE media_journalist SET credibility=? WHERE id=?',[(int)round($new),$journalist]);
            $db->connection->query('UPDATE media_newsroom SET credibility=ROUND(0.9*credibility+0.1*(SELECT AVG(J.credibility) FROM media_journalist J WHERE J.newsroom_id='.$room.' AND J.enabled=1)) WHERE id='.$room);
            $db->connection->commit();return true;
        } catch(Throwable $e){$db->connection->rollback();throw $e;}
    }

    public static function directory(DbConnection $db,bool $people,array $filter,int $room=0): array {
        $alias=$people?'J':'N';$country=$people?'nationality':'country';$type=$people?'journalist_type':'room_type';
        $from=$people?'media_journalist J JOIN media_newsroom N ON N.id=J.newsroom_id':'media_newsroom N';
        $where=$alias.'.enabled=1';if($people)$where.=' AND N.enabled=1';
        if($people&&$room>0)$where.=' AND J.newsroom_id='.$room;
        foreach(['country'=>$country,'type'=>$type] as $key=>$column) if(!empty($filter[$key])) $where.=" AND $alias.$column='".$db->connection->real_escape_string($filter[$key])."'";
        if(!empty($filter['search']))$where.=" AND $alias.name LIKE '%".$db->connection->real_escape_string($filter['search'])."%'";
        $count=(int)$db->queryRows("SELECT COUNT(*) total FROM $from WHERE $where")[0]['total'];$pages=max(1,(int)ceil($count/24));$page=min($pages,max(1,(int)($filter['page']??1)));$offset=($page-1)*24;
        $order=($filter['sort']??'')==='reach'?"$alias.awareness DESC":"$alias.credibility DESC";
        $select=$people?'J.id,J.name,J.picture,J.nationality,J.journalist_type,J.specialization,J.credibility,J.awareness,J.articles_total,N.name newsroom_name,N.color':'N.*,(SELECT COUNT(*) FROM media_journalist J WHERE J.newsroom_id=N.id AND J.enabled=1) journalist_count,(SELECT COUNT(*) FROM media_article A WHERE A.newsroom_id=N.id AND A.status=\'published\') article_count';
        return ['rows'=>$db->queryRows("SELECT $select FROM $from WHERE $where ORDER BY $order,$alias.id LIMIT 24 OFFSET $offset"),'total'=>$count,'page'=>$page,'pages'=>$pages,
            'countries'=>array_column($db->queryRows("SELECT DISTINCT $alias.$country country FROM $from WHERE $alias.enabled=1 AND $alias.$country<>'' ORDER BY country"),'country'),
            'types'=>array_column($db->queryRows("SELECT DISTINCT $alias.$type type FROM $from WHERE $alias.enabled=1 AND $alias.$type<>'' ORDER BY type"),'type')];
    }

    public static function recordReader(DbConnection $db,int $journalist,int $user,int $now): void {
        if($journalist<1||$user<1)return;
        $day=(new DateTimeImmutable('@'.$now))->setTimezone(new DateTimeZone('Europe/Berlin'))->format('Y-m-d');
        $db->connection->begin_transaction();
        try {
            self::insert($db,'INSERT IGNORE INTO media_journalist_read (journalist_id,user_id,day_key) VALUES (?,?,?)',[$journalist,$user,$day]);
            $count=(int)$db->queryRows("SELECT COUNT(*) total FROM media_journalist_read WHERE journalist_id=$journalist AND day_key='$day'")[0]['total'];
            if($count>=10){self::insert($db,'INSERT IGNORE INTO media_journalist_reach (journalist_id,day_key) VALUES (?,?)',[$journalist,$day]);if($db->connection->affected_rows>0)$db->connection->query("UPDATE media_journalist SET awareness=LEAST(100,awareness+1) WHERE id=$journalist");}
            $db->connection->commit();
        }catch(Throwable $e){$db->connection->rollback();throw $e;}
    }

    public static function recordSelection(DbConnection $db,int $article,array $author,array $event,int $now): void {
        $journalist=(int)$author['id'];$club=(int)($event['club_id']??0);
        self::insert($db,'INSERT IGNORE INTO media_editorial_selection (article_id,journalist_id,selection_score,topic,club_id,created_at) VALUES (?,?,?,?,?,?)',[$article,$journalist,$author['selection_score']??0,$author['selected_topic']??'general',$club,$now]);
        if($club>0)self::insert($db,'INSERT IGNORE INTO media_journalist_contact (journalist_id,club_id,strength,updated_at) VALUES (?,?,?,?)',[$journalist,$club,$author['selected_contact']??50,$now]);
    }

    public static function editJournalist(DbConnection $db,int $id,int $room,array $values,bool $enabled,int $now): void {
        $db->connection->begin_transaction();
        try {
            $row=$db->queryRows('SELECT newsroom_id,persona_json FROM media_journalist WHERE id='.$id.' FOR UPDATE')[0]??null;
            if(!$row||!$db->queryRows('SELECT id FROM media_newsroom WHERE id='.$room))throw new InvalidArgumentException('Journalist oder Redaktion fehlt.');
            $p=json_decode($row['persona_json']??'',true)?:[];
            foreach(['research','contacts','risk','expertise','sensation','network','tactics','data','writing','criticism','emotion','patience','activity','exclusive','objectivity','reach','experience','weekly_articles','weekly_social'] as $field){
                if(!array_key_exists($field,$values))continue;$max=str_starts_with($field,'weekly_')?20:100;
                $value=filter_var($values[$field],FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>$max]]);
                if($value===false)throw new InvalidArgumentException('Ungültiger Wert: '.$field);$p[$field]=$value;
            }
            if((int)$row['newsroom_id']!==$room)self::insert($db,'INSERT INTO media_journalist_career (journalist_id,old_newsroom,new_newsroom,changed_at) VALUES (?,?,?,?)',[$id,$row['newsroom_id'],$room,$now]);
            self::insert($db,'UPDATE media_journalist SET newsroom_id=?,enabled=?,persona_json=? WHERE id=?',[$room,(int)$enabled,json_encode($p,JSON_UNESCAPED_UNICODE),$id]);
            self::insert($db,'UPDATE social_feed_journalist SET enabled=? WHERE media_journalist_id=?',[(int)$enabled,$id]);
            $db->connection->commit();
        }catch(Throwable $e){$db->connection->rollback();throw $e;}
    }
    public static function editContact(DbConnection $db,int $journalist,int $club,int $strength,int $now): void {
        if($journalist<1||$club<1||$strength<0||$strength>100||!$db->queryRows('SELECT id FROM media_journalist WHERE id='.$journalist)||!$db->queryRows('SELECT id FROM verein WHERE id='.$club))throw new InvalidArgumentException('Ungültiger Kontakt.');
        self::insert($db,'INSERT INTO media_journalist_contact (journalist_id,club_id,strength,updated_at) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE strength=VALUES(strength),updated_at=VALUES(updated_at)',[$journalist,$club,$strength,$now]);
    }
}
