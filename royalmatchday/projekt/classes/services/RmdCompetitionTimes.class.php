<?php

final class RmdCompetitionTimes {
    public const MIGRATION='202612120008';
    public const LEAGUE=[
        'DE/1'=>'21:00','DE/2'=>'18:00','DE/3'=>'01:00','DE/4'=>'09:00',
        'EN/1'=>'20:30','EN/2'=>'22:00','ES/1'=>'20:00','ES/2'=>'23:00',
        'IT/1'=>'19:30','IT/2'=>'00:00','FR/1'=>'19:00','FR/2'=>'02:00',
        'NL/1'=>'03:00','BE/1'=>'04:00','PT/1'=>'05:00','TR/1'=>'18:30',
        'AT/1'=>'06:00','CH/1'=>'07:00','GB-SCT/1'=>'08:00',
    ];
    public const YOUTH=['DE'=>'10:00','EN'=>'10:15','ES'=>'10:30','IT'=>'10:45','FR'=>'11:00',
        'NL'=>'11:15','BE'=>'11:30','PT'=>'11:45','TR'=>'12:00','AT'=>'12:15','CH'=>'12:30','GB-SCT'=>'12:45'];
    public const CUP=['DE'=>['21:00','21:00'],'EN'=>['20:30','20:30'],'ES'=>['20:00','20:00'],
        'IT'=>['19:30','19:30'],'FR'=>['19:00','19:00'],'TR'=>['18:30','18:30'],'NL'=>['03:00','18:00'],
        'BE'=>['04:00','18:30'],'PT'=>['05:00','19:00'],'AT'=>['06:00','19:30'],'CH'=>['07:00','20:00'],'GB-SCT'=>['08:00','20:30']];
    public const INTERNATIONAL=['yl'=>['Youth League','13:00'],'ecl'=>['Conference League','18:00'],
        'el'=>['Europa League','19:00'],'cl'=>['Champions League','20:00'],'sc'=>['UEFA Super Cup','20:00']];
    private static ?WeakMap $cache=null;
    private static ?WeakMap $installed=null;

    public static function ready(DbConnection $db): bool {
        self::$installed??=new WeakMap();
        if (isset(self::$installed[$db->connection])) return true;
        if (!DatabaseMigrationService::isMigrationApplied($db,self::MIGRATION)) return false;
        return self::$installed[$db->connection]=true;
    }

    public static function country(string $country): string {
        $code=LeagueReputationService::countryCode($country)??strtoupper($country);
        return $code==='GB-ENG'?'EN':$code;
    }

    public static function seeds(): array {
        $rows=[];
        foreach (self::YOUTH as $country=>$time) $rows['youth'][$country]=[$time,null,1];
        foreach (self::CUP as $country=>[$time,$final]) $rows['cup'][$country]=[$time,$final,1];
        foreach (self::INTERNATIONAL as $key=>[$name,$time]) $rows['international'][$key]=[$time,null,$key==='sc'?null:2];
        return $rows;
    }

    public static function settings(DbConnection $db): array {
        self::$cache??=new WeakMap();
        if (isset(self::$cache[$db->connection])) return self::$cache[$db->connection];
        $rows=self::seeds();
        if (self::ready($db)) {
            foreach (RmdSpotlightService::query($db,'SELECT kind,competition_key,kickoff,final_kickoff,from_season FROM rmd_competition_kickoff') as $row) {
                $rows[$row['kind']][$row['competition_key']]=[$row['kickoff'],$row['final_kickoff'],
                    $row['from_season']===null?null:(int)$row['from_season']];
            }
        }
        return self::$cache[$db->connection]=$rows;
    }

    public static function leagues(DbConnection $db,int $season): array {
        if (!self::ready($db)) return [];
        return RmdSpotlightService::query($db,"SELECT * FROM liga WHERE is_reserve=0 AND visibility_mode IN ('active','background')
            AND rmd_schedule_from BETWEEN 1 AND ?
            ORDER BY visibility_mode,rmd_kickoff_time,land,name",[$season]);
    }

    public static function reserveLeagues(DbConnection $db,int $season=PHP_INT_MAX): array {
        if (!self::ready($db)) return [];
        return RmdSpotlightService::query($db,"SELECT L.* FROM liga L WHERE L.is_reserve=1 AND (L.rmd_schedule_from IS NULL OR L.rmd_schedule_from<=?) AND
            EXISTS (SELECT 1 FROM verein V WHERE V.liga_id=L.id AND V.is_reserve=1 AND V.status='1')
            ORDER BY L.land,L.name,L.id",[$season]);
    }

    public static function leagueTime(DbConnection $db,int $id): ?string {
        if (!self::ready($db)) return null;
        return RmdSpotlightService::query($db,'SELECT rmd_kickoff_time FROM liga WHERE id=?',[$id])[0]['rmd_kickoff_time']??null;
    }

    public static function save(DbConnection $db,array $leagues,array $settings): void {
        if (!self::ready($db)) throw new DomainException('Bitte die Migration für die Standard-Spielzeiten ausführen.');
        $valid=self::seeds();
        TrainingCenterService::atomic($db,static function()use($db,$leagues,$settings,$valid) {
            foreach ($leagues as $id=>$row) {
                $time=trim((string)($row['time']??''));
                $from=self::seasonValue($row['from']??'');
                if ($time!=='') self::validateTime($time);
                if ($from && $time==='') throw new DomainException('Für eine eingeplante Liga fehlt die Anstoßzeit.');
                RmdSpotlightService::query($db,"UPDATE liga SET rmd_kickoff_time=?,rmd_schedule_from=?
                    WHERE id=?",[$time?:null,$from,(int)$id]);
            }
            foreach ($settings as $kind=>$rows) foreach ($rows as $key=>$row) {
                if (!isset($valid[$kind][$key])) continue;
                $time=self::validateTime((string)($row['time']??''));
                $final=$kind==='cup'?self::validateTime((string)($row['final']??'')):null;
                $from=$valid[$kind][$key][2];
                if ($kind==='international' && $key==='sc') $from=self::seasonValue($row['from']??'');
                RmdSpotlightService::query($db,'UPDATE rmd_competition_kickoff SET kickoff=?,final_kickoff=?,from_season=?
                    WHERE kind=? AND competition_key=?',[$time,$final,$from,$kind,$key]);
            }
        });
        if (self::$cache!==null) unset(self::$cache[$db->connection]);
    }

    public static function validTime(?string $value): bool {
        return $value!==null && (bool)preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$value);
    }

    public static function inheritedFields(array $input): array {
        $raw=$input['scheduler_inherited']??null;
        $decoded=is_string($raw)?json_decode($raw,true):null;
        return is_array($decoded)?$decoded:[];
    }

    public static function individualPart(array $input,string $field,string $part,string $value): string {
        $parts=self::inheritedFields($input)[$field]??[];
        return is_array($parts) && in_array($part,$parts,true)?'':$value;
    }

    public static function formField(array $input,string $name,string $mode,string $raw,string $commonDate,?string $standard): array {
        $parts=$mode==='datetime'?explode('T',$raw,2):[$mode==='date'?$raw:'',$mode==='time'?$raw:''];
        $date=self::individualPart($input,$name,'date',$parts[0]??'');
        $time=self::individualPart($input,$name,'time',$parts[1]??'');
        $inherited=[];
        if ($mode!=='time' && $date==='') $inherited[]='date';
        if ($mode!=='date' && $time==='') $inherited[]='time';
        $date=$date?:$commonDate;
        $time=$time?:(self::validTime($standard)?$standard:'');
        return ['value'=>match($mode) {'date'=>$date,'time'=>$time,default=>$date && $time?$date.'T'.$time:''},
            'inherited'=>implode(',',$inherited),'date'=>$date,'time'=>$time];
    }

    public static function resolveStart(string $commonDate,?string $standard,string $date='',string $time='',
        string $label='Wettbewerb',?string $systemTime=null): array {
        $source='Individuell';
        if ($time==='') {
            if (self::validTime($standard)) {
                $time=$standard;
                $source='Standard';
            } elseif (self::validTime($systemTime)) {
                $time=$systemTime;
                $source='Systemstandard';
            } else {
                throw new DomainException($label.' · Standard-Spielzeit fehlt oder ist ungültig. Bitte eine Uhrzeit eintragen.');
            }
        }
        $date=$date?:$commonDate;
        try {
            $start=self::at($date,$time);
        } catch (DomainException $error) {
            throw new DomainException($label.' · '.$error->getMessage(),0,$error);
        }
        return ['date'=>$date,'time'=>$time,'start'=>$start,'time_source'=>$source];
    }

    public static function splitStart(string $raw,string $label): array {
        if ($raw==='') return ['',''];
        if (!preg_match('/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2})$/D',$raw,$parts)) {
            throw new DomainException($label.' · Bitte Datum und Uhrzeit prüfen.');
        }
        return [$parts[1],$parts[2]];
    }

    private static function seasonValue(mixed $value): ?int {
        if ($value==='' || $value===null) return null;
        $number=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>10000]]);
        if (!$number) throw new DomainException('Die Saisonnummer muss zwischen 1 und 10000 liegen.');
        return $number;
    }

    public static function validateTime(string $value): string {
        if (!self::validTime($value)) {
            throw new DomainException('Bitte eine gültige Uhrzeit im Format HH:MM angeben.');
        }
        return $value;
    }

    public static function day(int $timestamp): DateTimeImmutable {
        return (new DateTimeImmutable('@'.$timestamp))->setTimezone(new DateTimeZone('Europe/Berlin'));
    }

    // PHP normalizes a skipped spring hour forward. An autumn hour selects the earlier occurrence.
    public static function at(string $date,string $time): int {
        self::validateTime($time);
        $local=DateTimeImmutable::createFromFormat('!Y-m-d H:i',$date.' '.$time,new DateTimeZone('Europe/Berlin'));
        if (!$local || $local->format('Y-m-d')!==$date) throw new DomainException('Bitte ein gültiges Kalenderdatum eingeben.');
        $ts=$local->getTimestamp();
        if (self::day($ts-3600)->format('Y-m-d H:i')===$date.' '.$time) return $ts-3600;
        return $ts;
    }

    public static function shift(int $timestamp,int $days,?string $time=null): int {
        $local=self::day($timestamp);
        return self::at($local->modify(sprintf('%+d days',$days))->format('Y-m-d'),$time??$local->format('H:i'));
    }

    public static function rhythm(DbConnection $db,int $cycle): array {
        if (!self::ready($db)) return [];
        return RmdSpotlightService::query($db,'SELECT cup_gap,international_gap FROM rmd_scheduler_rhythm WHERE cycle_id=?',[$cycle])[0]??[];
    }

    public static function storeRhythm(DbConnection $db,int $cycle,int $cup,int $international): void {
        RmdSpotlightService::query($db,'INSERT INTO rmd_scheduler_rhythm (cycle_id,cup_gap,international_gap) VALUES (?,?,?)
            ON DUPLICATE KEY UPDATE cup_gap=?,international_gap=?',[$cycle,$cup,$international,$cup,$international]);
    }

    public static function draft(DbConnection $db,int $admin): array {
        $row=RmdSpotlightService::query($db,'SELECT draft,previous_plan FROM rmd_scheduler_draft WHERE admin_id=?',[$admin])[0]??[];
        return ['draft'=>json_decode($row['draft']??'null',true)??[],'previous'=>json_decode($row['previous_plan']??'null',true)??[]];
    }

    public static function storeDraft(DbConnection $db,int $admin,array $values,bool $complete): void {
        $safe=array_filter($values,static fn($key)=>is_string($key) && (preg_match(
            '/^(?:scheduler_(?!save$)[a-z_]+|league_ids|reserve_league_ids|league_start_[0-9]+|youth_start_[0-9]+|reserve_(?:league_)?start_[0-9]+|auto_scheduler_enabled(?:_present)?|rounds|timebreak(?:_rounds)?)$/D',$key)),ARRAY_FILTER_USE_KEY);
        $json=json_encode($safe,JSON_THROW_ON_ERROR);
        if ($complete) {
            RmdSpotlightService::query($db,'INSERT INTO rmd_scheduler_draft (admin_id,previous_plan) VALUES (?,?)
                ON DUPLICATE KEY UPDATE draft=NULL,previous_plan=?',[$admin,$json,$json]);
        } else {
            RmdSpotlightService::query($db,'INSERT INTO rmd_scheduler_draft (admin_id,draft) VALUES (?,?)
                ON DUPLICATE KEY UPDATE draft=?',[$admin,$json,$json]);
        }
    }

    public static function updateCycleEnd(DbConnection $db,int $cycle): void {
        if ($cycle<1) return;
        RmdSpotlightService::query($db,"UPDATE season_cycle SET planned_end_date=GREATEST(
            planned_end_date,
            COALESCE((SELECT MAX(M.datum) FROM spiel M JOIN saison S ON S.id=M.saison_id WHERE S.season_cycle_id=?),0),
            COALESCE((SELECT MAX(M.matchdate) FROM youthmatch M JOIN saison S ON S.id=M.youth_saison_id WHERE S.season_cycle_id=?),0)
        ) WHERE id=?",[$cycle,$cycle,$cycle]);
    }

    public static function sequence(string $name,int $fallback=1): int {
        return preg_match('/(?:^|\s)([0-9]{1,3})$/D',trim($name),$match)?max(1,(int)$match[1]):$fallback;
    }

    public static function roundTimes(DbConnection $db,string $country): ?array {
        $row=self::settings($db)['cup'][self::country($country)]??null;
        if (!$row) return null;
        if (!self::validTime($row[0]) || !self::validTime($row[1])) {
            throw new DomainException($country.' · Standard-Spielzeiten des nationalen Pokals sind ungültig.');
        }
        return $row;
    }

    public static function international(DbConnection $db): array {
        $times=[];
        foreach (self::settings($db)['international'] as $key=>$row) {
            if (!self::validTime($row[0])) {
                throw new DomainException((self::INTERNATIONAL[$key][0]??$key).' · Standard-Spielzeit ist ungültig.');
            }
            $times[$key]=array_map('intval',explode(':',$row[0]));
        }
        return $times;
    }
}
