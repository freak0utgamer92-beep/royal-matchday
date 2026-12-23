<?php

final class RmdTestSquadService {
    public const AGE_GROUPS=[[17,19,3],[20,22,5],[23,26,8],[27,30,6],[31,34,3],[35,38,1]];
    public const POSITIONS=['T','IV','LV','RV','DM','ZM','OM','LS','RS','MS','IV','LV','RV','ZM','MS','T','DM','OM','LM','RM','IV','LV','RV','ZM','IV','T'];
    public const LEVELS=['Titelkandidat'=>8,'Spitzenverein'=>5,'Oberes Mittelfeld'=>2.5,'Mittelfeld'=>0,
        'Unteres Mittelfeld'=>-2,'Abstiegskandidat'=>-5,'Aufsteiger'=>-7];
    private const AGE_PROFILES=[
        'Junge Mannschaft'=>[4,7,8,5,2,0],
        'Ausgewogene Mannschaft'=>[3,5,8,6,3,1],
        'Erfahrene Mannschaft'=>[1,3,7,8,5,2],
        'Ausbildungsverein'=>[6,8,7,3,2,0],
        'Ambitionierter Spitzenverein'=>[2,4,10,7,3,0],
    ];
    private const LINKS=['T'=>[],'IV'=>['DM','RV','LV'],'LV'=>['LM','IV'],'RV'=>['RM','IV'],
        'DM'=>['ZM','IV'],'ZM'=>['DM','OM'],'OM'=>['ZM','MS'],'LM'=>['LS','LV'],'RM'=>['RS','RV'],
        'LS'=>['LM','MS'],'RS'=>['RM','MS'],'MS'=>['OM','LS','RS']];
    private const NEIGHBOURS=[
        'DE'=>['Österreich','Schweiz','Niederlande','Belgien','Frankreich','Polen','Tschechien','Dänemark'],
        'GB-ENG'=>['Schottland','Irland','Frankreich','Niederlande','Belgien'],
        'GB-SCT'=>['England','Irland','Norwegen','Dänemark'],
        'ES'=>['Portugal','Frankreich','Marokko','Argentinien','Uruguay'],
        'PT'=>['Spanien','Brasilien','Frankreich'],
        'FR'=>['Belgien','Schweiz','Deutschland','Italien','Spanien','Marokko'],
        'IT'=>['Frankreich','Schweiz','Österreich','Kroatien','Serbien'],
        'BE'=>['Niederlande','Frankreich','Deutschland'],
        'NL'=>['Belgien','Deutschland','Dänemark'],
        'TR'=>['Bulgarien','Griechenland','Deutschland','Serbien','Kroatien'],
        'AT'=>['Deutschland','Schweiz','Tschechien','Italien','Ungarn','Kroatien'],
        'CH'=>['Deutschland','Frankreich','Italien','Österreich','Serbien'],
    ];

    private static function countries(): array {
        static $countries;
        if ($countries!==null) return $countries;
        class_exists(DataGeneratorService::class);
        $countries=[];
        if (!is_dir(BASE_FOLDER.'/admin/config/names')) return $countries;
        foreach (new DirectoryIterator(BASE_FOLDER.'/admin/config/names') as $directory) {
            if ($directory->isDot() || !$directory->isDir()) continue;
            $country=$directory->getFilename();
            $fits=static fn($name)=>mb_strlen($name,'UTF-8')<=30 && preg_match('/\p{L}/u',$name);
            $first=array_values(array_filter(DataGeneratorService::nameList(FILE_FIRSTNAMES,$country),$fits));
            $last=array_values(array_filter(DataGeneratorService::nameList(FILE_LASTNAMES,$country),$fits));
            if ($first && $last) $countries[$country]=[$first,$last];
        }
        ksort($countries);
        return $countries;
    }

    private static function country(string $value,bool $club=false): ?string {
        $value=trim($value);
        static $matches=[];
        static $clubCountries;
        $key=(int)$club.':'.mb_strtolower($value);
        if (array_key_exists($key,$matches)) return $matches[$key];
        $code=LeagueReputationService::countryCode($value);
        $root=BASE_FOLDER.'/admin/config/names';
        $clubCountries??=is_dir($root)?array_diff(scandir($root),['.','..']):[];
        $countries=$club?$clubCountries:array_keys(self::countries());
        foreach ($countries as $country) {
            if (mb_strtolower($country)===mb_strtolower($value)) return $matches[$key]=$country;
        }
        foreach ($countries as $country) {
            if ($code && LeagueReputationService::countryCode($country)===$code) return $matches[$key]=$country;
        }
        return $matches[$key]=null;
    }

    private static function nationality(array $league,array $settings,string $seed,bool $youth,array $curve): string {
        if (!empty($settings['nationality'])) {
            return self::country($settings['nationality'])
                ?? throw new DomainException('Zur gewählten Nationalität fehlen Vor- oder Nachnamen unter Admin → Config → Names.');
        }
        $nation=self::leagueNation($league);
        $home=self::country($nation);
        $countries=array_keys(self::countries());
        if (!$countries) throw new DomainException('Unter Admin → Config → Names fehlen vollständige Spielernamenslisten.');
        $tier=max(1,(int)$league['league_level']);
        $foreign=($youth?16:42)-($tier-1)*($youth?3:9)
            + (int)(($settings['bias']??0)*($youth?.5:1))
            + self::random($settings['club_seed']??$seed,'international',-7,7);
        $foreign+=match($settings['philosophy']??'') {
            'Ausbildungsverein'=>$youth?-3:-5, 'Ambitionierter Spitzenverein'=>$youth?2:6, default=>0,
        };
        if (!$youth) $foreign+=(int)(((float)($curve['index_value']??65)-65)/4);
        if ($home && self::random($seed,'nationality',1,100)>max(4,min($youth?25:68,$foreign))) return $home;
        $weighted=[];
        $neighbours=self::NEIGHBOURS[LeagueReputationService::countryCode($nation)]??[];
        foreach ($countries as $country) {
            if ($country===$home) continue;
            $weight=in_array($country,$neighbours,true)?($youth?18:($tier===1?10:15)):1;
            array_push($weighted,...array_fill(0,$weight,$country));
        }
        if (!$weighted) return $home ?? $countries[0];
        return $weighted[self::random($seed,'foreign-country',0,count($weighted)-1)];
    }

    public static function hasDomesticPlayerNames(string $nation): bool {
        return self::country($nation)!==null;
    }

    public static function leagueNation(array $league): string {
        $land=trim((string)($league['land']??''));
        if ($land!=='' && self::country($land,true)!==null) return $land;
        return self::country((string)($league['country_code']??''),true)??$land;
    }

    public static function usedClubNames(DbConnection $db): array {
        $used=[];
        foreach (RmdSpotlightService::query($db,'SELECT name FROM verein') as $club) {
            $used[self::nameKey($club['name'])]=true;
        }
        return $used;
    }

    public static function acquireClubNameLock(DbConnection $db): bool {
        return (int)RmdSpotlightService::query($db,"SELECT GET_LOCK(CONCAT('rmd-testworld:',LEFT(SHA2(DATABASE(),256),32)),0) acquired")[0]['acquired']===1;
    }

    public static function releaseClubNameLock(DbConnection $db): void {
        RmdSpotlightService::query($db,"SELECT RELEASE_LOCK(CONCAT('rmd-testworld:',LEFT(SHA2(DATABASE(),256),32)))");
    }

    public static function applyAgeProfile(array $options,string $seed): array {
        if (empty($options['vary_ages'])) return $options;
        $profiles=self::AGE_PROFILES;
        if (($options['bias']??0)<4) unset($profiles['Ambitionierter Spitzenverein']);
        $choices=array_keys($profiles);
        $type=$choices[self::random($seed,'age-philosophy',0,count($choices)-1)];
        $options['philosophy']=$type;
        foreach ($profiles[$type] as $i=>$weight) $options['ages'][$i][2]=$weight;
        return $options;
    }

    public static function clubName(string $nation,string $seed,array &$used): array {
        class_exists(DataGeneratorService::class);
        $country=self::country($nation,true);
        if (!$country) throw new DomainException('Für '.$nation.' fehlen Namenslisten unter Admin → Config → Names.');
        $cities=DataGeneratorService::nameList(FILE_CITYNAMES,$country);
        $prefix=DataGeneratorService::nameList(FILE_PREFIXNAMES,$country);
        $suffix=DataGeneratorService::nameList(FILE_SUFFIXNAMES,$country);
        $forms=array_merge(array_map(static fn($v)=>[$v,''],$prefix),array_map(static fn($v)=>['',$v],$suffix));
        if (!$cities || !$forms) throw new DomainException('Für '.$country.' fehlen Ortsnamen oder Vereinszusätze.');
        $length=count($cities)*count($forms);
        $start=self::random($seed,'club-name',0,$length-1);
        for ($i=0;$i<$length;$i++) {
            $index=($start+$i)%$length;
            $city=$cities[$index%count($cities)];
            [$before,$after]=$forms[intdiv($index,count($cities))];
            $name=trim($before.' '.$city.' '.$after);
            $key=self::nameKey($name);
            if (mb_strlen($name)>50 || isset($used[$key])) continue;
            $used[$key]=true;
            return [$name,$city];
        }
        throw new DomainException('Die möglichen eindeutigen Vereinsnamen für '.$country.' sind ausgeschöpft.');
    }

    public static function nameKey(string $name): string {
        return mb_strtolower(trim(preg_replace('/\s+/u',' ',$name)));
    }

    public static function random(string $seed,string $field,int $min,int $max): int {
        return $min+(int)(hexdec(substr(hash('sha256',$seed.':'.$field),0,7))%($max-$min+1));
    }

    private static function names(string $country,string $seed,array &$used): array {
        [$first,$last]=self::countries()[$country];
        $total=count($first)*count($last);
        $start=self::random($seed,'full-name',0,$total-1);
        for ($i=0;$i<$total;$i++) {
            $index=($start+$i)%$total;
            $pair=[$first[$index%count($first)],$last[intdiv($index,count($first))]];
            $key=self::nameKey(implode(' ',$pair));
            if (isset($used[$key])) continue;
            $used[$key]=true;
            return $pair;
        }
        return [$first[$start%count($first)],$last[intdiv($start,count($first))]];
    }

    public static function profile(array $league,array $settings,string $seed,string $position,int $age,bool $youth,array $reference=[],array &$used=[]): array {
        $at=$settings['as_of'];
        $dob=$youth?RmdTestYouthProfile::birthday($seed,$at,$age,$settings['youth_cutoff']??date('Y-m-d',$at))
            :(new DateTimeImmutable('@'.$at))->setTimezone(new DateTimeZone(date_default_timezone_get()))
                ->modify("-$age years")->modify('-'.self::random($seed,'birthday',0,355).' days')->format('Y-m-d');
        $nationality=self::nationality($league,$settings,$seed,$youth,$reference);
        [$first,$last]=self::names($nationality,$seed,$used);
        $base=$reference?:CompetitionStrengthService::starter($league['name'],self::leagueNation($league),(int)$league['league_level']);
        $base['club_bias']=($base['club_bias']??0)+($settings['bias']??0);
        $type=YouthInternationalCompetition::position(['position_main'=>$position]);
        $row=[
            $youth?'firstname':'vorname'=>$first,$youth?'lastname':'nachname'=>$last,'geburtstag'=>$dob,
            'age'=>(int)GamePlayerDevelopmentService::age(['geburtstag'=>$dob],$at),
            'position'=>$type,'position_main'=>$position,'nation'=>$nationality,
            'groesse'=>self::random($seed,'height',$position==='T'||$position==='IV'?181:164,$position==='T'||$position==='IV'?200:193),
            'starker_fuss'=>self::random($seed,'foot',1,100)<=(in_array($position,['LV','LM','LS'],true)?72:23)?'links':'rechts',
            'w_frische'=>self::random($seed,'freshness',83,100),'w_kondition'=>self::random($seed,'fitness',70,93),
            'w_zufriedenheit'=>self::random($seed,'satisfaction',68,89),
        ];
        $sides=self::LINKS[$position]??[];
        if ($sides) {
            $secondary=self::random($seed,'position',0,count($sides)-1);
            $row['position_second']=$sides[$secondary];
            if (count($sides)>1 && self::random($seed,'versatility',0,3)===0) $row['position_third']=$sides[($secondary+1)%count($sides)];
        }
        if ($youth) {
            $country=LeagueReputationService::countryCode(self::leagueNation($league));
            $national=RmdTestYouthProfile::nationalReference($country??'');
            $quality=$settings['youth_profile']['quality']??RmdTestYouthProfile::clubProfile($settings['club_seed']??$seed)['quality'];
            $senior=['rating_low'=>$base['mean_value'],'rating_high'=>$base['mean_value']];
            $youthReference=CompetitionStrengthService::youthReference('',self::leagueNation($league),$senior);
            $development=RmdTestYouthProfile::player($seed,$row['age'],$quality,$national,(float)($base['index_value']??70),$youthReference,$position,$dob);
            $target=$development['target'];
            $row['generation_competition']=$youthReference;
        } else {
            $estimate=CompetitionStrengthService::estimate(['id'=>$seed,'geburtstag'=>$dob,'generation_team'=>'first'],$row['age'],$base);
            $target=PlayerRatingService::clamp(($settings['target']??$estimate)+self::random($seed,'variation',-8,8)/10,12,99);
        }
        $strengthField=$youth?'strength':'w_staerke';
        $row[$strengthField]=$target;
        $row+=PlayerPlayingStyleService::toDbColumns([])+AttributeGenerationService::blankAttributes();
        $result=AttributeGenerationService::generate($row,$youth,'full',[],$target,$at,true);
        $row=array_replace($row,$result['values'],$result['changes']);
        $row[$strengthField]=PlayerRatingService::score($row,$position);
        $rate=$youth?$development['rate']:self::random($seed,'learning',82,123);
        $character=['Ausgeglichen','Ehrgeizig','Diszipliniert','Teamorientiert'][self::random($seed,'character',0,3)];
        $row['player_character']=$character;
        $row['player_charakter']=$character;
        $row['development_rate']=$rate;
        $potentialFactor=match($settings['philosophy']??'') {
            'Ausbildungsverein'=>.31, 'Junge Mannschaft'=>.29, 'Erfahrene Mannschaft'=>.23, default=>.26,
        };
        $row['potenzial']=$youth
            ?PlayerPotentialService::initialRating((float)$row[$strengthField],['identity_key'=>$seed,'birthday'=>$dob,'position_main'=>$position,'squad'=>'youth'],['age'=>$row['age']])['potential']
            :PlayerRatingService::projectedPotential($row[$strengthField],$row['age'],$position,0,$potentialFactor,$rate/100);
        $row['w_technik']=(int)($row['ga_technik']??$row['w_kondition']);
        if (!$youth) {
            $max=min($settings['max_years'],max($settings['min_years'],$row['age']>=32?2:($row['age']>=29?4:5)));
            $years=self::random($seed,'contract',$settings['min_years'],$max);
            $row['rmd_contract_until']=(new DateTimeImmutable(date('Y-m-d',$at)))->modify("+$years years")->format('Y-m-d');
            $row['vertrag_spiele']=RmdCalendarContractService::remaining($row['rmd_contract_until'],$settings['calendar_ends']??[],date('Y-m-d',$at));
            $row['status']='1';
            $row['team_type']='first';
        }
        $level=max(.4,min(1.2,(float)($base['index_value']??65)/92));
        $row['marktwert']=MarketValueStrengthSystemService::projectValue($row,$at,['level'=>$level],false);
        if (!$youth) {
            // Salaries are stored per RMD season by the existing wage settlement.
            $row['vertrag_gehalt']=$settings['salary']?:max(1000,(int)round(sqrt($row['marktwert'])*sqrt($row[$strengthField])*2.4,-2));
        }
        $state=json_decode(AttributeGenerationService::state($row,$result,$at),true,64,JSON_THROW_ON_ERROR);
        $state['initial_rating']=['source'=>'rmd-synthetic','league_id'=>(int)$league['id'],'target'=>$target,
            'profile'=>$settings['level'],'character'=>$character,'reference'=>$settings['reference']??null];
        if ($youth) {
            $state['initial_rating']['youth_category']=$development['category'];
            $state['initial_rating']['youth_profile']=$development['profile'];
            $state['initial_rating']['academy_quality']=$quality;
            $state['initial_rating']['youth_model']=CompetitionStrengthService::RATING_MODEL;
        }
        $state['version']=GamePlayerDevelopmentService::MODEL_VERSION;
        $row[GamePlayerDevelopmentService::STATE]=json_encode($state,JSON_THROW_ON_ERROR);
        unset($row['generation_competition']);
        return $row;
    }

    public static function roster(array $league,array $options,string $seed,int $count,bool $youth,array $reference): array {
        if (!$count) return [];
        $slots=$options['positions']??[];
        if ($youth && !empty($options['replacement_positions'])) {
            $slots=$options['replacement_positions'];
        } elseif ($youth || !$slots) {
            $slots=[];
            $existing=$youth?($options['youth_positions']??[]):($options['pro_positions']??[]);
            for ($n=0;count($slots)<$count;$n++) {
                $position=self::POSITIONS[$n%count(self::POSITIONS)];
                if (!empty($existing[$position])) {
                    $existing[$position]--;
                } else {
                    $slots[]=$position;
                }
            }
        }
        $ages=[];
        foreach ($options['ages'] as [$min,$max,$weight]) {
            for ($index=0;$index<$weight;$index++) $ages[]=[$min,$max];
        }
        $shift=$youth?0:self::random($seed,'age-rotation',0,count($ages)-1);
        $ageOrder=array_keys($slots);
        usort($ageOrder,static fn($a,$b)=>strcmp(hash('sha256',$seed.':age-slot:'.$a),hash('sha256',$seed.':age-slot:'.$b)));
        $ageOrder=array_flip($ageOrder);
        $profile=[];
        $used=$youth?($options['youth_names']??[]):($options['pro_names']??[]);
        $options['club_seed']=$seed;
        foreach ($slots as $i=>$position) {
            $serial=$seed.':'.($youth?'youth':'pro').':'.$i;
            if ($youth) {
                $age=RmdTestYouthProfile::age($serial,$options['as_of'],$options['youth_cutoff']??date('Y-m-d',$options['as_of']));
            } else {
                $band=(intdiv($ageOrder[$i]*count($ages),count($slots))+$shift)%count($ages);
                [$from,$to]=$ages[$band];
                $age=self::random($serial,'age',$from,$to);
            }
            $profile[]=self::profile($league,$options,$serial,$position,$age,$youth,$reference,$used);
        }
        return $profile;
    }
}
