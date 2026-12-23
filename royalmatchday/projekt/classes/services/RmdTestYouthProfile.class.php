<?php

final class RmdTestYouthProfile {
    private const PROFILES=[
        'limited'=>['Begrenztes Entwicklungspotenzial',90],
        'average'=>['Durchschnittlicher Jugendspieler',99],
        'good'=>['Guter Nachwuchsspieler',105],
        'early'=>['Frühentwickler',95],
        'late'=>['Spätentwickler',113],
        'major'=>['Großes Talent',114],
        'exceptional'=>['Ausnahmetalent',121],
    ];

    public static function label(string $profile): string {
        return self::PROFILES[$profile][0]??'–';
    }

    public static function club(DbConnection $db,int $club,string $seed): array {
        $inputs=[];
        if ($club) {
            $academy=RmdSpotlightService::query($db,"SHOW TABLES LIKE 'youth\\_academy'")
                ?RmdSpotlightService::query($db,'SELECT level,training_quality FROM youth_academy WHERE team_id=?',[$club])[0]??[]:[];
            if ($academy) {
                $inputs[]=['value'=>30+(float)$academy['training_quality']*.38+((int)$academy['level']-1)*11,'weight'=>3];
            }
            $facilities=PlayerDataEngineService::clubFacilities($db,$club);
            foreach (['youth','recruitment','coaching'] as $name) {
                if (isset($facilities[$name]['value']) && (float)$facilities[$name]['value']>0) {
                    $inputs[]=['value'=>(float)$facilities[$name]['value'],'weight'=>1];
                }
            }
            if (CampusFacilityOperations::ready($db)) {
                $cards=CampusCenterEffects::operatingCards($db,$club);
                foreach (['youth','boarding'] as $name) {
                    if ($cards[$name]??null) {
                        $capacity=CampusFacilityOperations::facilityCapacity($cards[$name]);
                        $inputs[]=['value'=>min(95,50+$capacity*1.5),'weight'=>1];
                    }
                }
            }
        }
        return self::clubProfile($seed,$inputs);
    }

    public static function clubProfile(string $seed,array $inputs=[]): array {
        $random=[self::roll($seed,'academy-a',0,100),self::roll($seed,'academy-b',0,100),self::roll($seed,'academy-c',0,100)];
        $quality=24+(array_sum($random)/3)*.65+self::roll($seed,'academy-edge',-13,13);
        if ($inputs) {
            $sum=array_sum(array_map(static fn($input)=>$input['value']*$input['weight'],$inputs));
            $quality=.9*$sum/array_sum(array_column($inputs,'weight'))+.1*$quality;
        }
        $quality=max(7,min(97,$quality));
        $label=match(true) {
            $quality<38=>'Schwache Nachwuchsabteilung',
            $quality<56=>'Durchschnittliche Nachwuchsabteilung',
            $quality<69=>'Gehobene Nachwuchsabteilung',
            $quality<83=>'Starker Ausbildungsverein',
            default=>'Außergewöhnliche Jugendakademie',
        };
        return ['quality'=>round($quality,1),'label'=>$label];
    }

    public static function age(string $seed,int $at,string $cutoff): int {
        $roll=self::roll($seed,'age',1,100);
        $age=match(true) {$roll<=18=>15,$roll<=45=>16,$roll<=75=>17,$roll<=95=>18,default=>19};
        $today=new DateTimeImmutable(date('Y-m-d',$at));
        $earliest=(new DateTimeImmutable($cutoff))->modify('-20 years +1 day');
        while ($age>=15 && $today->modify("-$age years")<$earliest) $age--;
        if ($age<15) throw new DomainException('Der Saisonbeginn liegt außerhalb des Jugendalters für diese Vorschau.');
        return $age;
    }

    public static function birthday(string $seed,int $at,int $age,string $cutoff): string {
        $today=new DateTimeImmutable(date('Y-m-d',$at));
        $upper=$today->modify("-$age years");
        $lower=max($today->modify('-'.($age+1).' years +1 day'),(new DateTimeImmutable($cutoff))->modify('-20 years +1 day'));
        $days=(int)$lower->diff($upper)->format('%r%a');
        if ($days<0) throw new DomainException('Das gewählte Jugendalter ist zum Saisonbeginn nicht spielberechtigt.');
        return $upper->modify('-'.self::roll($seed,'birthday',0,$days).' days')->format('Y-m-d');
    }

    public static function nationalReference(string $country): float {
        static $seeds;
        $seeds??=require BASE_FOLDER.'/content/rmd-league-reputation-seeds.php';
        $factor=array_search('Spielerentwicklung',LeagueReputationService::FACTORS,true);
        return (float)($seeds[$country][1][0][1][$factor]??CompetitionStrengthService::initialLqi()[$country][0]??78);
    }

    public static function player(string $seed,int $age,float $quality,float $national,float $league,array $competition=[],string $position='ZM',string $birthday=''): array {
        $competition=$competition?:CompetitionStrengthService::youthReference('','');
        $competition['mean_value']+=($quality-50)*.08+($national-78)*.025+($league-72)*.015;
        $target=CompetitionStrengthService::estimate(['id'=>$seed,'geburtstag'=>$birthday,'generation_team'=>'youth','position_main'=>$position],$age,$competition);
        $potential=PlayerPotentialService::initialRating($target,['identity_key'=>$seed,'birthday'=>$birthday,'position_main'=>$position,'squad'=>'youth'],['age'=>$age]);
        $room=$potential['room'];
        $category=match(true) {$room>=40=>'exceptional',$room>=27=>'major',$room>=18=>'good',$room>=10=>'average',default=>'limited'};
        $profile=$category;
        if ($target>$competition['mean_value']+5 && $room<18) $profile='early';
        if ($target<$competition['mean_value']-3 && $room>=18 && $category!=='exceptional') $profile='late';
        $rate=self::PROFILES[$profile][1];
        return ['category'=>$category,'profile'=>$profile,'target'=>$target,
            'potential'=>$potential['potential'],'rate'=>max(70,min(138,$rate+self::roll($seed,'growth',-12,12)))];
    }

    private static function roll(string $seed,string $field,int $min,int $max): int {
        return RmdTestSquadService::random($seed,'youth-'.$field,$min,$max);
    }
}
