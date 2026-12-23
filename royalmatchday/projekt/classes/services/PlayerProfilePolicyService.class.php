<?php
/** Central profile presentation policy. Never returns unfiltered player records to a view/API. */
class PlayerProfilePolicyService {
    public static function sections() {
        return array('header'=>array('Spieler-Header',0,0),'personal'=>array('Persönliche Infos',1,10),'attributes'=>array('Attributübersicht',2,20),'contract'=>array('Vertrag & Finanzen',2,30),'mental'=>array('Mental & Team',3,10),'profile'=>array('Sportliches Profil',3,20),'market'=>array('Marktwertverlauf',0,0),'next'=>array('Nächstes Spiel',4,10),'career'=>array('Karrierestatistik',4,20),'injury'=>array('Verletzungsstatus',4,30),'history'=>array('Karriere & Verlauf',0,0),'awards'=>array('Auszeichnungen',0,0));
    }
    public static function fields() {
        // key => section, label, default audience, source aliases. Unknown source keys are never published.
        return array(
          'name'=>array('header','Name','all','player_firstname,player_lastname,player_pseudonym,player_identity_full_name'),
          'image'=>array('header','Spielerbild','all','player_picture,player_picture_folder,portrait_url'),
          'number'=>array('header','Rückennummer','all',''),
          'main_position'=>array('header','Hauptposition','all','player_position,player_position_main'),
          'overall'=>array('header','Gesamtstärke','all','player_strength,position_ratings'),
          'potential'=>array('header','Potenzial','own','player_potenzial,player_potenzial_band_min,player_potenzial_band_max,player_potenzial_trend,player_potenzial_trait'),
          'club'=>array('personal','Verein','all','team_id,team_name,team_logo,effective_team_id'),
          'secondary_positions'=>array('personal','Nebenpositionen','all','player_position_second,player_position_third'),
          'playstyles'=>array('personal','Spielstile','all','player_playstyles'),
          'birthday'=>array('personal','Geburtstag','all','player_birthday'),
          'nationality'=>array('personal','Nationalität','all','player_nationality,player_nationality_filename,player_nationalities'),
          'age'=>array('personal','Alter','all','player_age'),
          'height'=>array('personal','Größe','all','player_groesse'),
          'foot'=>array('personal','Starker Fuß','all','player_starker_fuss'),
          'character'=>array('personal','Charakter','all','player_character,player_charakter'),
          'languages'=>array('personal','Sprachen','own','profile_language_lines'),
          'attributes'=>array('attributes','Einzelattribute','all','player_global_attribute_categories,player_attribute_rows'),
          'averages'=>array('attributes','Attribut-Durchschnitte','all',''),
          'attribute_changes'=>array('attributes','Gespeicherte Entwicklungsänderung','own','dev_last_match_change'),
          'contract_length'=>array('contract','Vertragslaufzeit','own','player_contract_matches'),
          'salary_season'=>array('contract','Gehalt pro Saison','own','player_contract_salary'),
          'salary_week'=>array('contract','Gehalt pro Woche','own',''),
          'market_value'=>array('market','Marktwert','all','player_marketvalue'),
          'release_clause'=>array('contract','Ausstiegsklausel','own','player_contract_release_clause'),
          'loan_status'=>array('contract','Leihstatus','all','lending_owner_id,lending_owner_name'),
          'agent'=>array('contract','Berater','own','player_agent'),
          'goal_bonus'=>array('contract','Torprämie','own','player_contract_goalbonus'),
          'appearance_bonus'=>array('contract','Einsatzprämie','own','player_contract_appearance_bonus'),
          'assist_bonus'=>array('contract','Vorlagenprämie','own','player_contract_assist_bonus'),
          'title_bonus'=>array('contract','Titelprämie','own','player_contract_title_bonus'),
          'clean_sheet_bonus'=>array('contract','Zu-Null-Prämie','own','player_contract_clean_sheet_bonus'),
          'satisfaction'=>array('mental','Zufriedenheit','own','player_strength_satisfaction'),
          'confidence'=>array('mental','Selbstvertrauen','own','player_confidence_effective,player_self_confidence,player_confidence_effects_rows'),
          'fitness'=>array('mental','Fitness / Frische','own','player_strength_freshness'),
          'role'=>array('mental','Mannschaftsrolle','own','player_squad_role,player_hierarchy_role'),
          'leadership'=>array('mental','Führungsqualität','own','player_leadership'),
          'status'=>array('mental','Einsatzstatus','all',''),
          'strongest'=>array('profile','Größte Stärke','all',''),
          'weakest'=>array('profile','Schwächster Bereich','all',''),
          'form'=>array('profile','Form / Leistungsnoten','all','player_avg_grade'),
          'market_history'=>array('market','Marktwertentwicklung','all',''),
          'next_match'=>array('next','Nächstes Spiel','all',''),
          'statistics'=>array('career','Sportliche Statistiken','all',''),
          'injury_status'=>array('injury','Verletzungsstatus','all','player_matches_injured'),
          'career_history'=>array('history','Transfer- und Leihhistorie','all','player_history'),
          'injury_history'=>array('history','Verletzungshistorie','all',''),
          'awards'=>array('awards','Auszeichnungen / Vereinsstatus','all',''),
          'watch'=>array('header','Spieler beobachten','all',''),
          'transfer'=>array('header','Transferangebot','all','player_unsellable,player_transfermarket'),
          'extend_contract'=>array('contract','Vertrag verhandeln','own',''),
          'language_course'=>array('personal','Sprachkurs starten','own',''),
          'upload_picture'=>array('header','Fehlendes Spielerbild ergänzen','own','')
        );
    }
    public static function defaults() {
        $fields=array();
        foreach(self::sections() as $key=>$s)$fields['section:'.$key]=array('field_key'=>'section:'.$key,'section_key'=>$key,'is_enabled'=>1,'visibility'=>'all','sort_order'=>$s[2],'overview_enabled'=>1,'layout_column'=>$s[1]);
        $order=0;foreach(self::fields() as $key=>$f)$fields[$key]=array('field_key'=>$key,'section_key'=>$f[0],'is_enabled'=>1,'visibility'=>$f[2],'sort_order'=>++$order,'overview_enabled'=>1,'layout_column'=>0);
        // Default field ordering follows the approved overview; administrators may reorder it.
        foreach(array('secondary_positions'=>1,'playstyles'=>2,'club'=>3,'birthday'=>4,'nationality'=>5,'age'=>6,'languages'=>7,'height'=>8,'foot'=>9,'character'=>10,'number'=>11,'contract_length'=>1,'salary_season'=>2,'salary_week'=>3,'market_value'=>4,'release_clause'=>5,'loan_status'=>6,'potential'=>7,'agent'=>8,'goal_bonus'=>9,'appearance_bonus'=>10,'assist_bonus'=>11,'title_bonus'=>12,'clean_sheet_bonus'=>13)as$key=>$position)$fields[$key]['sort_order']=$position;
        return array('ready'=>false,'settings'=>array('theme'=>'stadium_light','attribute_view'=>'all','show_images'=>'1','show_attributes'=>'1','show_averages'=>'1','show_potential'=>'1','foreign_salaries'=>'0','allow_watch'=>'1','allow_transfer'=>'1','allow_contract'=>'1','allow_language_courses'=>'1','show_market_history'=>'1','show_form'=>'1','attribute_colors'=>'1','weak_max'=>'39','average_max'=>'59','solid_max'=>'69','strong_max'=>'84'),'fields'=>$fields);
    }
    public static function load($db) {
        $config=self::defaults();$seenSettings=array();$seenFields=array();
        try {
            $r=$db->connection->query('SELECT setting_key,setting_value FROM player_profile_settings');if(!$r)return $config;
            while($row=$r->fetch_assoc())if(array_key_exists($row['setting_key'],$config['settings'])){$config['settings'][$row['setting_key']]=$row['setting_value'];$seenSettings[$row['setting_key']]=true;}$r->free();
            $r=$db->connection->query('SELECT field_key,section_key,is_enabled,visibility,sort_order,overview_enabled,layout_column FROM player_profile_field_settings');if(!$r)return self::defaults();
            while($row=$r->fetch_assoc())if(isset($config['fields'][$row['field_key']])){$config['fields'][$row['field_key']]=$row;$seenFields[$row['field_key']]=true;}$r->free();if(count($seenSettings)!==count($config['settings'])||count($seenFields)!==count($config['fields']))return self::defaults();$config['ready']=true;
        } catch(Throwable $e) { return self::defaults(); }
        return $config;
    }
    public static function context($env,$db,array $player) {
        $user=$env->getUser();$logged=(int)($user->id??0)>0;$club=$logged?(int)$user->getClubId($env,$db):0;$own=false;
        $ids=$club>0?array($club):array();
        if($club>0&&class_exists('ReserveTeamsDataService')){try{$links=ReserveTeamsDataService::getLinkedClubsByClubId($db,$club);foreach(array('professional_club_id','reserve_club_id')as$key)if(!empty($links[$key]))$ids[]=(int)$links[$key];}catch(Throwable $e){}}
        foreach(array('team_id','effective_team_id')as$key)if((int)($player[$key]??0)>0&&in_array((int)$player[$key],$ids,true))$own=true;
        return array('logged'=>$logged,'club_id'=>$club,'own'=>$own,'admin'=>$logged&&(bool)$user->isAdmin());
    }
    private static function audience($scope,array $context) {
        if($scope==='none'||!$context['logged'])return false;
        if($scope==='all')return true;if($scope==='own')return $context['own']||$context['admin'];if($scope==='admin')return $context['admin'];return false;
    }
    public static function allowed($key,array $config,array $context) {
        if(empty($config['ready'])||empty($config['fields'][$key]))return false;$f=$config['fields'][$key];
        $publicYouth=!empty($context['public_youth']) && $f['visibility']==='all' && in_array($key,
            ['section:header','section:personal','name','image','nationality','age','club','main_position','secondary_positions','overall','potential'],true);
        if(empty($f['is_enabled'])||(!$publicYouth&&!self::audience($f['visibility'],$context)))return false;
        if(strpos($key,'section:')!==0&&!self::allowed('section:'.$f['section_key'],$config,$context))return false;
        $switches=array('image'=>'show_images','attributes'=>'show_attributes','averages'=>'show_averages','potential'=>'show_potential','watch'=>'allow_watch','transfer'=>'allow_transfer','extend_contract'=>'allow_contract','language_course'=>'allow_language_courses','market_history'=>'show_market_history','form'=>'show_form');
        if(isset($switches[$key])&&empty($config['settings'][$switches[$key]]))return false;
        if(in_array($key,array('salary_season','salary_week'),true)&&!$context['own']&&!$context['admin']&&empty($config['settings']['foreign_salaries']))return false;
        return true;
    }
    public static function assertAction($env,$db,array $player,$key) {
        $c=self::context($env,$db,$player);$cfg=self::load($db);
        if(!self::allowed($key,$cfg,$c)||($key==='extend_contract'&&!$c['own'])||($key==='language_course'&&!$c['own']))throw new RuntimeException('Diese Spieleraktion ist für dich nicht freigegeben.');
    }
    /** Validate a complete AdminCenter form before any write. */
    public static function validateConfiguration(array $input) {
        $cfg=self::defaults();$settings=$input['settings']??array();$fields=$input['fields']??array();
        foreach($cfg['settings'] as$key=>$default){$value=(string)($settings[$key]??'0');
            if($key==='theme'){if(!in_array($value,array('stadium_light','stadium_dark'),true))throw new InvalidArgumentException('Ungültiges Design.');}
            elseif($key==='attribute_view'){if(!in_array($value,array('all','compact'),true))throw new InvalidArgumentException('Ungültige Attributansicht.');}
            elseif(substr($key,-4)==='_max'){if(!ctype_digit($value)||(int)$value>100)throw new InvalidArgumentException('Attributgrenzen müssen zwischen 0 und 100 liegen.');}
            elseif(!in_array($value,array('0','1'),true))throw new InvalidArgumentException('Ungültiger Schalterwert.');
            $cfg['settings'][$key]=$value;
        }
        $s=$cfg['settings'];if(!((int)$s['weak_max']<(int)$s['average_max']&&(int)$s['average_max']<(int)$s['solid_max']&&(int)$s['solid_max']<(int)$s['strong_max']))throw new InvalidArgumentException('Attributgrenzen müssen aufsteigend sein.');
        foreach($cfg['fields']as$key=>&$f){if(!isset($fields[$key]))throw new InvalidArgumentException('Unvollständige Einstellungen. Bitte neu laden.');$v=$fields[$key];$scope=(string)($v['visibility']??'none');if(!in_array($scope,array('all','own','admin','none'),true))throw new InvalidArgumentException('Ungültige Sichtbarkeitsgruppe.');
            $f['is_enabled']=isset($v['is_enabled'])?1:0;$f['visibility']=$scope;$f['overview_enabled']=isset($v['overview_enabled'])?1:0;
            $order=filter_var($v['sort_order']??0,FILTER_VALIDATE_INT);if($order===false||$order<0||$order>999)throw new InvalidArgumentException('Reihenfolge: 0 bis 999.');$f['sort_order']=$order;
            if(strpos($key,'section:')===0&&$f['layout_column']>0){$col=(int)($v['layout_column']??$f['layout_column']);if($col<1||$col>4)throw new InvalidArgumentException('Ungültige Spalte.');$f['layout_column']=$col;}
        }unset($f);return $cfg;
    }
    public static function save($db,array $config) {
        $db->connection->begin_transaction();
        try {
            $s=$db->connection->prepare('UPDATE player_profile_settings SET setting_value=?,updated_at=? WHERE setting_key=?');$now=time();
            foreach($config['settings']as$key=>$value){$s->bind_param('sis',$value,$now,$key);if(!$s->execute())throw new RuntimeException('Einstellungen konnten nicht gespeichert werden.');}$s->close();
            $s=$db->connection->prepare('UPDATE player_profile_field_settings SET is_enabled=?,visibility=?,sort_order=?,overview_enabled=?,layout_column=?,updated_at=? WHERE field_key=?');
            foreach($config['fields']as$key=>$f){$enabled=(int)$f['is_enabled'];$scope=$f['visibility'];$order=(int)$f['sort_order'];$overview=(int)$f['overview_enabled'];$col=(int)$f['layout_column'];$s->bind_param('isiiiis',$enabled,$scope,$order,$overview,$col,$now,$key);if(!$s->execute())throw new RuntimeException('Feldeinstellungen konnten nicht gespeichert werden.');}$s->close();$db->connection->commit();
        } catch(Throwable $e){$db->connection->rollback();throw $e;}
    }
    public static function filterPayload(array $payload,array $config,array $context) {
        $known='player,playerClubLegacy,can_direct_transfer_offer,seller_is_ai_club,player_reputation,player_value_context,profileSquadNumber,pp_team_logo,can_upload_missing_player_picture,grades,profileNextMatch,profileAttributeSummary,completedtransfers,loanHistory,activeLoan,transferHistoryProfile,injuryHistory,injuryHistoryProfile,hofAwardProfile,halloffame_enabled,mvChart,profileSeasonStats,profileCareerStats,profileStatsIsGk,playerStatsIconBase,playerStatsLeagueUploadBase,matchDataSeasonId,matchDataSeasonIds,matchDataScope,matchDataComp,matchDataCompetitions,matchDataMatches,matchDataByScope,statsDetailOpen,statsDetailSeasonId,statsDetailTeamId,statsDetailCompetition,statsDetailSeasons,statsDetailTeams,statsDetailCompetitions,statsDetail,statsDetailDefaultSeasonId';
        $payload=array_intersect_key($payload,array_flip(explode(',',$known)));
        $p=$payload['player']??array();$clean=array('player_id'=>(int)($p['player_id']??0));$access=array();
        foreach(self::fields() as$key=>$definition){$access[$key]=self::allowed($key,$config,$context);if(!$access[$key])continue;foreach(explode(',',$definition[3])as$alias)if($alias!==''&&array_key_exists($alias,$p))$clean[$alias]=$p[$alias];}
        foreach($p as$key=>$value){
            if($access['languages']&&strpos($key,'player_language_')===0)$clean[$key]=$value;
            if($access['attributes']&&preg_match('/^(?:ga_|pa_|player_ga_|player_pa_|player_attr_)/',$key))$clean[$key]=$value;
            if($access['statistics']&&preg_match('/^player_(?:season|total)_/',$key))$clean[$key]=$value;
        }
        if(!$access['form']){
            $payload['grades']=array();
            $strip=function($value)use(&$strip){if(!is_array($value))return $value;$out=array();foreach($value as$key=>$entry)if(!preg_match('/grade|rating|note/i',(string)$key))$out[$key]=$strip($entry);return $out;};
            foreach(array('profileCareerStats','profileSeasonStats','matchDataMatches','matchDataByScope','statsDetail')as$key)if(isset($payload[$key]))$payload[$key]=$strip($payload[$key]);
        }
        if(!$access['main_position'])$payload['profileStatsIsGk']=false;
        if(!$access['strongest'])unset($payload['profileAttributeSummary']['strongest']);
        if(!$access['weakest'])unset($payload['profileAttributeSummary']['weakest']);
        if(!$access['attributes'])$payload['profileAttributeSummary']=array();
        if(!$access['potential'])unset($clean['player_potenzial_trait']);
        if(!$access['number'])$payload['profileSquadNumber']=array();
        if(!$access['club'])$payload['pp_team_logo']='';
        if(!$access['market_value']){$payload['player_value_context']=array();$payload['mvChart']=array();}
        if(!$access['market_history'])$payload['mvChart']=array();
        if(!$access['next_match'])$payload['profileNextMatch']=array();
        if(!$access['career_history'])foreach(array('completedtransfers','loanHistory','transferHistoryProfile')as$key)$payload[$key]=array();
        if(!$access['loan_status'])$payload['activeLoan']=array();
        if(!$access['injury_history'])foreach(array('injuryHistory','injuryHistoryProfile')as$key)$payload[$key]=array();
        if(!$access['awards'])foreach(array('hofAwardProfile','playerClubLegacy','player_reputation')as$key)$payload[$key]=array();
        if(!$access['statistics'])foreach(array('profileCareerStats','profileSeasonStats','matchDataMatches','matchDataByScope','statsDetail','statsDetailSeasons','statsDetailTeams','statsDetailCompetitions')as$key)$payload[$key]=array();
        if(!$access['statistics']){
            foreach(array_keys($payload)as$key)if(strpos($key,'matchData')===0||strpos($key,'statsDetail')===0)$payload[$key]=array();
            $payload['statsDetailOpen']=false;$payload['profileStatsIsGk']=false;
        }
        // Only the presentation payloads are needed; raw duplicate/history/value internals are never published.
        foreach(array('completedtransfers','loanHistory','injuryHistory','profileAttributeSummary','player_value_context','seller_is_ai_club')as$key)unset($payload[$key]);
        if($access['awards']&&isset($payload['player_reputation']))$payload['player_reputation']=array_intersect_key($payload['player_reputation'],array_flip(array('has_reputation','tier_label_key')));
        $payload['can_direct_transfer_offer']=!empty($payload['can_direct_transfer_offer'])&&$access['transfer'];
        $payload['can_upload_missing_player_picture']=!empty($payload['can_upload_missing_player_picture'])&&$access['upload_picture']&&$context['own'];
        $payload['player']=$clean;$payload['profileAccess']=$access;
        return $payload;
    }
    public static function prepare($env,$db,array $payload,$config=null,$context=null) {
        $config=$config??self::load($db);$context=$context??self::context($env,$db,$payload['player']??array());
        $isYouth=!empty($payload['profile_is_youth']);
        $context['public_youth']=$isYouth&&!$context['logged'];
        $original=$payload['player']??array();
        if (self::allowed('nationality',$config,$context) && $db instanceof DbConnection) {
            [$original]=PlayerNationalityService::attach($db,[$original],$isYouth?'youthplayer':'player','player_id');
            $payload['player']=$original;
        }
        $weekly=isset($original['player_contract_salary'])?(int)round($original['player_contract_salary']/52):null;
        $status=isset($original['player_matches_injured'],$original['player_matches_blocked'])?((int)$original['player_matches_injured']>0?'Verletzt':((int)$original['player_matches_blocked']>0?'Gesperrt':'Einsatzbereit')):null;
        $payload=self::filterPayload($payload,$config,$context);$p=$payload['player'];$a=$payload['profileAccess'];
        if ($status==='Einsatzbereit' && $a['fitness'] && isset($p['player_strength_freshness'])
            && (int)$p['player_strength_freshness']<TrainingCenterService::LOW_FRESHNESS) {
            $status='Stark erschöpft';
        }
        $v=array();$source=function($key)use($p){return array_key_exists($key,$p)?$p[$key]:null;};
        foreach(self::fields()as$key=>$f)if($a[$key]){$alias=explode(',',$f[3])[0];$v[$key]=$alias!==''?$source($alias):null;}
        if ($a['potential']) {
            $low=(float)($p['player_potenzial_band_min']??0);
            $high=(float)($p['player_potenzial_band_max']??0);
            $potential=(float)($p['player_potenzial']??0);
            $v['potential']=$potential>0?PlayerRatingService::format($potential):null;
            $v['potential_range']=$low>0 && $high>$low
                ?PlayerRatingService::format($low).'–'.PlayerRatingService::format($high).' %':null;
        }
        if($a['salary_week'])$v['salary_week']=$weekly;
        // The weekly field may be independently enabled without publishing the seasonal source.
        if($a['number'])$v['number']=$payload['profileSquadNumber']['number']??null;
        if($a['character'])$v['character']=$p['player_character']??$p['player_charakter']??null;
        if($a['role'])$v['role']=$p['player_squad_role']??$p['player_hierarchy_role']??null;
        if($a['status'])$v['status']=$status;
        if($a['injury_status'])$v['injury_status']=$source('player_matches_injured');
        $categories=array();$attrs=array();
        if($a['attributes'])foreach($p['player_global_attribute_categories']??array() as$category){
            $items=array();foreach($category['items']??array()as$item){if(!isset($item['value'])||!is_numeric($item['value']))continue;$item['value']=max(0,min(100,(int)$item['value']));$value=$item['value'];$s=$config['settings'];$item['band']=$value<=$s['weak_max']?'weak':($value<=$s['average_max']?'average':($value<=$s['solid_max']?'solid':($value<=$s['strong_max']?'strong':'excellent')));$items[]=$item;$attrs[]=$item;}
            $category['key']=$category['id']??$category['key']??'';$category['items']=$items;$first=array_slice($items,0,5);$category['average_all']=$items?(int)round(array_sum(array_column($items,'value'))/count($items)):null;$category['average_compact']=$first?(int)round(array_sum(array_column($first,'value'))/count($first)):null;$categories[]=$category;
        }
        usort($attrs,function($x,$y){return $y['value']<=>$x['value'];});
        $top=array_column(array_slice($attrs,0,3),'key');$low=array_column(array_slice($attrs,-3),'key');
        foreach($categories as&$category)foreach($category['items']as&$item)$item['extreme']=in_array($item['key']??'', $top,true)?'top':(in_array($item['key']??'',$low,true)?'low':'');unset($category,$item);
        if($a['strongest']&&$a['attributes'])$v['strongest']=$attrs[0]['label']??null;
        if($a['weakest']&&$a['attributes'])$v['weakest']=$attrs?end($attrs)['label']:null;
        $columns=array(1=>array(),2=>array(),3=>array(),4=>array());
        foreach(self::sections()as$key=>$s){$f=$config['fields']['section:'.$key];if($s[1]>0&&self::allowed('section:'.$key,$config,$context)&&!empty($f['overview_enabled']))$columns[max(1,min(4,(int)$f['layout_column']))][]=array('key'=>$key,'label'=>$s[0],'order'=>(int)$f['sort_order']);}
        foreach($columns as&$column)usort($column,function($x,$y){return $x['order']<=>$y['order'];});unset($column);
        $tabs=array('overview'=>'Übersicht');foreach(array('attributes'=>array('attributes','Attribute'),'contract'=>array('contract_length','Vertrag & Finanzen'),'history'=>array('career_history','Karriere'),'statistics'=>array('statistics','Statistiken'),'injuries'=>array('injury_history','Verletzungen'),'season'=>array('statistics','Saisonverlauf'),'awards'=>array('awards','Auszeichnungen'))as$key=>$tab)if($a[$tab[0]]||($key==='contract'&&self::allowed('section:contract',$config,$context)))$tabs[$key]=$tab[1];
        $requested=(string)$env->getRequestParameter('tab');if($requested==='matchdata')$requested='season';$active=isset($tabs[$requested])?$requested:'overview';
        $can=array('watch'=>$a['watch']&&$context['club_id']>0,'transfer'=>$a['transfer']&&$context['club_id']>0&&!$context['own']&&(bool)$env->getConfig('transferoffers_enabled',false)&&empty($p['player_unsellable']),'contract'=>$a['extend_contract']&&$context['own'],'language'=>$a['language_course']&&$a['languages']&&$context['own']&&(bool)$env->getConfig('language_courses_enabled',1));
        if ($isYouth) $can=array_fill_keys(array_keys($can),false);
        $courseOptions=array();if($can['language'])for($slot=1;$slot<=5;$slot++){ $code=$p['player_language_foreign'.$slot]??'';$level=(int)($p['player_language_foreign'.$slot.'_level']??0);if($code!==''&&$level<3)$courseOptions[]=array('slot'=>$slot,'code'=>$code,'level'=>$level);}
        $visible=$a;
        foreach($visible as$key=>&$flag)if($active==='overview'&&(empty($config['fields'][$key]['overview_enabled'])||empty($config['fields']['section:'.$config['fields'][$key]['section_key']]['overview_enabled'])))$flag=false;unset($flag);
        foreach(array('watch'=>'watch','transfer'=>'transfer','contract'=>'extend_contract','language'=>'language_course')as$action=>$field)$can[$action]=$can[$action]&&$visible[$field];
        if(!$visible['languages'])$can['language']=false;
        $groups=array();
        foreach(array('personal'=>array('secondary_positions','playstyles','club','birthday','nationality','age','languages','height','foot','character','number'),'contract'=>array('contract_length','salary_season','salary_week','market_value','release_clause','loan_status','potential','agent','goal_bonus','appearance_bonus','assist_bonus','title_bonus','clean_sheet_bonus'),'mental'=>array('role','leadership','status'),'profile'=>array('strongest','weakest'))as$group=>$keys){
            usort($keys,function($x,$y)use($config){return $config['fields'][$x]['sort_order']<=>$config['fields'][$y]['sort_order'];});
            foreach($keys as$key)$groups[$group][$key]=self::fields()[$key][1];
        }
        if ($active==='season' && $a['statistics'] && $a['overall']) {
            $payload['evolutionHistory']=PlayerDevelopmentPipelineService::profileDevelopment($db,(int)$p['player_id'],$isYouth,$a['attributes'],$a['injury_status'],$a['potential']);
        }
        $payload['grades']=array_values(array_filter($payload['grades']??array(),function($g){return is_numeric($g)&&$g>0&&$g<=6;}));
        $payload['profile']=array('visible'=>$visible,'fact_groups'=>$groups,'ready'=>$config['ready'],'logged'=>$context['logged'],'public_youth'=>$context['public_youth'],'own'=>$context['own'],'theme'=>$config['settings']['theme'],'attribute_view'=>$config['settings']['attribute_view'],'attribute_colors'=>(bool)$config['settings']['attribute_colors'],'values'=>$v,'categories'=>$categories,'columns'=>$columns,'tabs'=>$tabs,'tab'=>$active,'actions'=>$can,'course_options'=>$courseOptions,'course_active'=>(int)($p['player_language_course_weeks_remaining']??0)>0,'course_remaining'=>(int)($p['player_language_course_weeks_remaining']??0),'course_total'=>(int)($p['player_language_course_weeks_total']??0));
        return $payload;
    }
}
