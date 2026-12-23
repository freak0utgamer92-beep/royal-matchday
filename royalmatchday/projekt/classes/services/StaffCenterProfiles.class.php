<?php

final class StaffCenterProfiles {
    public const ROLE_LABELS = [
        'co_trainer'=>['strength'=>'Training','tactics'=>'Taktik','marketing'=>'Motivation','leadership'=>'Führung'],
        'goalkeeper_trainer'=>['strength'=>'Torwarttraining','tactics'=>'Methodik'],
        'scout'=>['strength'=>'Talentbeurteilung','judgement'=>'Potenzialerkennung','network'=>'Netzwerk'],
        'team_doctor'=>['strength'=>'Diagnostik','judgement'=>'Behandlung','efficiency'=>'Prävention'],
        'sport_director'=>['sales'=>'Verhandlungsgeschick','organization'=>'Kaderplanung','judgement'=>'Spielerbeurteilung'],
        'ticket_manager'=>['sales'=>'Preisgestaltung','judgement'=>'Nachfrageanalyse'],
        'stadium_manager'=>['strength'=>'Wartung','cost_management'=>'Kostenmanagement'],
        'sponsorship_manager'=>['sales'=>'Verhandlungsgeschick','marketing'=>'Vermarktung','network'=>'Netzwerk'],
        'loan_coordinator'=>['strength'=>'Spielerbeurteilung','judgement'=>'Entwicklungsbeurteilung','sales'=>'Verhandlungsgeschick'],
        'contract_manager'=>['sales'=>'Verhandlungsgeschick','strength'=>'Vertragsmanagement','cost_management'=>'Finanzverständnis'],
        'contract_analyst'=>['strength'=>'Vertragsanalyse','cost_management'=>'Finanzverständnis','organization'=>'Gehaltsstruktur'],
        'travel_coordinator'=>['strength'=>'Logistik','cost_management'=>'Kostenmanagement'],
    ];

    public const ROLE_WEIGHTS = [
        'co_trainer'=>['strength'=>25,'tactics'=>20,'marketing'=>15,'leadership'=>15,'experience'=>15,'organization'=>10],
        'goalkeeper_trainer'=>['strength'=>42,'tactics'=>33,'experience'=>25],
        'team_doctor'=>['strength'=>40,'judgement'=>35,'efficiency'=>25],
        'scout'=>['strength'=>38,'judgement'=>36,'network'=>26],
        'sport_director'=>['sales'=>40,'organization'=>30,'judgement'=>30],
        'ticket_manager'=>['sales'=>35,'judgement'=>35,'organization'=>30],
        'stadium_manager'=>['strength'=>38,'cost_management'=>32,'organization'=>30],
        'sponsorship_manager'=>['sales'=>35,'marketing'=>35,'network'=>30],
        'fan_officer'=>['marketing'=>24,'organization'=>20,'judgement'=>18,'experience'=>17,'network'=>13,'cost_management'=>8],
        'loan_coordinator'=>['strength'=>28,'judgement'=>27,'sales'=>20,'organization'=>25],
        'contract_manager'=>['sales'=>29,'cost_management'=>24,'strength'=>29,'efficiency'=>18],
        'contract_analyst'=>['strength'=>30,'cost_management'=>32,'organization'=>23,'efficiency'=>15],
        'travel_coordinator'=>['organization'=>30,'strength'=>29,'cost_management'=>23,'efficiency'=>18],
    ];

    private const SPECIALTIES = [
        'strength'=>['Fachspezialist','Praxis und Methodik'],
        'tactics'=>['Stratege','Planung und Analyse'],
        'marketing'=>['Motivator','Kommunikation und Motivation'],
        'organization'=>['Organisator','Prozesse und Abstimmung'],
        'sales'=>['Verhandler','Angebote und Verhandlungen'],
        'efficiency'=>['Pragmatiker','Verlässliche Abläufe'],
        'leadership'=>['Teamführer','Führung und Zusammenarbeit'],
        'network'=>['Netzwerker','Kontakte und regionale Suche'],
        'cost_management'=>['Analytiker','Wirtschaftlichkeit und Kosten'],
    ];

    private const REGIONS = [
        'Deutschland'=>['Deutsch','Mitteleuropa'],'England'=>['Englisch','Britische Inseln'],
        'Italien'=>['Italienisch','Südeuropa'],'Spanien'=>['Spanisch','Südeuropa'],
        'Frankreich'=>['Französisch','Westeuropa'],'Niederlande'=>['Niederländisch','Westeuropa'],
        'Portugal'=>['Portugiesisch','Südeuropa'],'Belgien'=>['Niederländisch','Westeuropa'],
    ];

    public static function installed(DbConnection $db): bool {
        static $ready;
        $ready ??= new WeakMap();
        if (isset($ready[$db->connection])) return $ready[$db->connection];
        $result=$db->connection->query("SHOW TABLES LIKE 'staff\\_center\\_career'");
        return $ready[$db->connection]=(bool)$result->fetch_row();
    }

    public static function profile(array $staff): array {
        return json_decode($staff['staff_profile']??'null',true) ?: self::create($staff);
    }

    public static function create(array $staff,?int $portrait=null): array {
        $personalitySeed=crc32(($staff['id']??0).'/'.($staff['name']??''));
        $potential=max(25,min(96,111-(int)($staff['age']??40)+$personalitySeed%15));
        $stats=[
            'leadership'=>self::bounds((int)round(((int)($staff['organization']??50)+(int)($staff['marketing']??50))/2)+$personalitySeed%17-8),
            'network'=>self::bounds((int)round(((int)($staff['experience']??50)+(int)($staff['marketing']??50))/2)+intdiv($personalitySeed,17)%19-9),
            'cost_management'=>self::bounds((int)round(((int)($staff['efficiency']??50)+(int)($staff['sales']??50))/2)+intdiv($personalitySeed,37)%17-8),
        ];
        $preferences=self::ROLE_WEIGHTS[$staff['position']??''] ?? array_fill_keys(array_keys(self::SPECIALTIES),1);
        $strengths=array_intersect_key($stats+$staff,$preferences,self::SPECIALTIES);
        arsort($strengths);
        $specialty=array_key_first($strengths)??'strength';
        [$personality,$focus]=self::SPECIALTIES[$specialty];
        $focus=self::ROLE_LABELS[$staff['position']??''][$specialty]??$focus;
        [$language,$region]=self::REGIONS[$staff['nationality']??'']??['',''];
        $languages=$language ? [$language] : [];
        if ($language && $language!=='Englisch' && $personalitySeed%5>=2) $languages[]='Englisch';
        $portrait ??= ($personalitySeed%4)+(StaffsDataService::isFemaleStaffName($staff['name']??'')?5:1);
        return compact('stats','potential','personality','focus','languages','region','portrait');
    }

    public static function askingSalary(array $profile,array $role,int $score): int {
        $amount=$profile['asking']??(int)round(($role['min']+($role['max']-$role['min'])*($score/100)**3)/100)*100;
        return max($role['min'],min($role['max'],$amount));
    }

    public static function candidateValues(string $role,int $age): array {
        $level=random_int(43,83);
        $fields=['strength','tactics','experience','organization','marketing','sales','trend','efficiency'];
        $specialists=array_values(array_intersect($fields,array_keys(self::ROLE_WEIGHTS[$role]??[])));
        $focus=$specialists ? $specialists[array_rand($specialists)] : $fields[array_rand($fields)];
        $stats=[];
        foreach ($fields as $key) {
            $base=$key==='experience' ? (int)round(0.3*$level+0.7*(31+1.5*($age-26))) : $level;
            $stats[$key]=self::bounds($base+random_int(-13,13)+($key===$focus?11:0));
        }
        return $stats;
    }

    public static function progress(array $person,array $weights,int $season,int $tasks,bool $course): array {
        $profile=self::profile($person);
        $seed=crc32($person['id'].'/development/'.$season);
        $gain=min(38,5+min(14,$tasks)*2+($course?13:0)+(int)floor($profile['potential']/9));
        if ((int)$person['age']>=60) $gain=intdiv($gain,3);
        // Experience can stagnate even after a good season.
        $experience=self::bounds((int)$person['experience']+($seed%100 < min(80,$gain+22)?1:0));
        $expertise=array_values(array_intersect(array_keys($weights),['strength','tactics','organization','marketing','sales','trend','efficiency','leadership','network','cost_management']));
        if (!$expertise) return [$experience,[], $profile];
        $key=$expertise[intdiv($seed,100)%count($expertise)];
        $change=$seed%100<$gain ? ($course && $seed%3===0 ? 2:1) : ((int)$person['age']>=62 && $seed%7===0 ? -1:0);
        if (array_key_exists($key,$profile['stats'])) {
            $profile['stats'][$key]=self::bounds($profile['stats'][$key]+$change);
            return [$experience,[], $profile];
        }
        return [$experience,[$key=>self::bounds((int)$person[$key]+$change)],$profile];
    }

    private static function bounds(int $value): int {
        return max(1,min(100,$value));
    }
}

