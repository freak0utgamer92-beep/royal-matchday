<?php

final class ClubImportMetadataService {
    public const LABELS=[
        'name'=>'Vereinsname','short'=>'Kurzname','logo'=>'Vereinslogo','stadium'=>'Stadion',
        'capacity'=>'Stadionkapazität','primary'=>'Erste Vereinsfarbe','secondary'=>'Zweite Vereinsfarbe',
        'country'=>'Land','league'=>'Liga','tm_id'=>'Transfermarkt-Vereins-ID',
    ];

    public static function crest(string $url,int $id): string {
        if (str_starts_with($url,'//')) $url='https:'.$url;
        $parts=parse_url($url);
        if (($parts['scheme']??'')!=='https' || isset($parts['port']) || isset($parts['user']) || isset($parts['pass'])
            || !in_array(strtolower($parts['host']??''),['img.a.transfermarkt.technology','tmssl.akamaized.net'],true)
            || !preg_match('~^/(?:images/)?wappen/[a-z]+/'.$id.'\\.(?:png|jpe?g|webp)$~i',$parts['path']??'')) return '';
        return $url;
    }

    public static function preview(DbConnection $db,array $context,?int $clubId,int $leagueId): array {
        $header=$context['header'];
        $colors=$context['colors'];
        $tm=(int)$context['parsed']['club_id'];
        $club=$clubId ? self::current($db,$clubId) : [];
        $league=TrainingCenterService::rows($db,"SELECT name,land FROM liga WHERE id=$leagueId")[0]??[];
        $fields=[
            'name'=>$header['name']??'','short'=>$header['short_name']??'',
            'logo'=>self::crest((string)($header['logo_url']??''),$tm),
            'stadium'=>$header['stadium_name']??'','capacity'=>$header['stadium_capacity']??0,
            'primary'=>$colors['primary']??'','secondary'=>$colors['secondary']??'',
            'country'=>($header['country']??'')?:($league['land']??''),'league'=>$header['league']??'','tm_id'=>$tm,
        ];
        $current=[
            'name'=>$club['name']??'','short'=>$club['kurz']??'','logo'=>$club['bild']??'',
            'stadium'=>$club['stadium_name']??'','capacity'=>self::capacity($club),
            'primary'=>$club['color_primary']??'','secondary'=>$club['color_secondary']??'',
            'country'=>$club['stadium_country']??'','league'=>$club['league_name']??'','tm_id'=>$club['transfermarkt_verein_id']??0,
        ];
        $placeholder=self::placeholder($club);
        $result=[];
        foreach ($fields as $key=>$value) {
            $source=$context['metadata_sources'][$key]??(($context['source']??'')==='transfermarkt-data-api'
                ?'Transfermarkt · Datenquelle':'Transfermarkt · Kaderseite');
            if ($key==='country' && empty($header['country'])) $source='Blueprint · Zielliga';
            if (in_array($key,['primary','secondary'],true)) $source=$context['metadata_sources'][$key]
                ??$context['metadata_sources']['colors']??'Transfermarkt · Daten und Fakten';
            if ($key==='tm_id') $source='Transfermarkt · Vereinslink';
            $editable=!in_array($key,['league','country','tm_id'],true)
                && (!$current[$key] || ($placeholder && in_array($key,['stadium','capacity'],true)));
            $result[$key]=['value'=>$value,'current'=>$current[$key], 'source'=>$value?$source:'','editable'=>$editable,
                'status'=>!$editable && $current[$key]?'Bestand bleibt erhalten':($value?'Erkannt':
                    (in_array($key,['primary','secondary'],true) && !empty($colors['raw'])?'Prüfen':'Fehlt'))];
        }
        return $result;
    }

    public static function confirm(array $metadata,array $input,int $tm): array {
        $values=[];
        foreach ($metadata as $key=>$field) {
            if (!$field['editable'] && ($key!=='country' || !empty($field['current']))) continue;
            $raw=$key==='country'?$field['value']:($input[$key]??$field['value']);
            if (!is_scalar($raw)) throw new InvalidArgumentException('Ungültige Vereinsstammdaten.');
            $value=trim((string)$raw);
            if ($value==='' || ($key==='capacity' && $value==='0')) continue;
            $limit=match ($key){'short'=>5,'stadium'=>30,'logo'=>500,default=>50};
            if (mb_strlen($value)>$limit || preg_match('/[\\x00-\\x1f\\x7f]/',$value)) {
                throw new InvalidArgumentException(self::LABELS[$key].' ist zu lang oder enthält ungültige Zeichen.');
            }
            if ($key==='logo' && self::crest($value,$tm)==='') throw new InvalidArgumentException('Das Wappen muss von Transfermarkt stammen und zur Vereins-ID gehören.');
            if (in_array($key,['primary','secondary'],true) && !preg_match('/^#[0-9a-f]{6}$/i',$value)) {
                throw new InvalidArgumentException('Vereinsfarben müssen als Hex-Farbwert angegeben werden.');
            }
            if ($key==='capacity' && (!ctype_digit($value) || (int)$value<1 || (int)$value>300000)) {
                throw new InvalidArgumentException('Die Stadionkapazität muss zwischen 1 und 300.000 liegen.');
            }
            $values[$key]=$value;
        }
        return $values;
    }

    public static function current(DbConnection $db,int $club): array {
        return TrainingCenterService::rows($db,"SELECT V.*, S.name AS stadium_name, S.land AS stadium_country, S.p_steh,S.p_sitz,S.p_haupt_steh,
            S.p_haupt_sitz,S.p_vip,L.name AS league_name,L.land AS league_country FROM verein V
            LEFT JOIN stadion S ON S.id=V.stadion_id LEFT JOIN liga L ON L.id=V.liga_id WHERE V.id=$club")[0]??[];
    }

    private static function capacity(array $club): int {
        return array_sum(array_map('intval',array_intersect_key($club,array_flip(['p_steh','p_sitz','p_haupt_steh','p_haupt_sitz','p_vip']))));
    }

    private static function placeholder(array $club): bool {
        $name=trim((string)($club['name']??''));
        $city=preg_replace('/^(?:FC|CF|SC|SV|AC|AS)\\s+/iu','',$name);
        $stadium=trim((string)($club['stadium_name']??''));
        return $stadium==='' || (in_array($stadium,['Stadion '.$name,'Stadion '.$city],true)
            && in_array(self::capacity($club),[0,20000],true));
    }

    public static function apply(DbConnection $db,int $clubId,int $tmId,array $values): array {
        $club=self::current($db,$clubId);
        if (!$club || (int)$club['transfermarkt_verein_id']!==$tmId) throw new RuntimeException('Der Verein wurde inzwischen geändert.');
        $lines=[];
        $available=array_intersect_key($values,array_flip(['name','short','primary','secondary']));
        foreach (['name'=>'name','short'=>'kurz','primary'=>'color_primary','secondary'=>'color_secondary'] as $key=>$column) {
            if (empty($available[$key]) || !array_key_exists($column,$club) || !empty($club[$column])) continue;
            $db->queryUpdate([$column=>$available[$key]],'verein',"id = %d AND ($column IS NULL OR $column = '')",$clubId);
            $lines[]=self::LABELS[$key].' ergänzt';
        }
        $palette=[];
        foreach (['primary'=>'color_primary','secondary'=>'color_secondary'] as $key=>$column) {
            $value=($club[$column]??null)?:($values[$key]??null);
            if ($value) $palette[]=$value;
        }
        if ($palette && array_key_exists('colors_raw',$club) && empty($club['colors_raw']) &&
            (!empty($values['primary']) || !empty($values['secondary']))) {
            $db->queryUpdate(['colors_raw'=>implode(', ',$palette)],'verein', "id = %d AND (colors_raw IS NULL OR colors_raw = '')",$clubId);
        }
        if (!empty($values['logo']) && empty($club['bild'])) {
            $dir=BASE_FOLDER.'/uploads/club';
            if (!is_dir($dir)) @mkdir($dir,0755,true);
            $file=TransfermarktImportService::downloadBinaryFile($values['logo'],$dir,'tm_club_'.$tmId.'_v25');
            if ($file!=='') {
                $db->queryUpdate(['bild'=>$file],'verein',"id = %d AND (bild IS NULL OR bild = '')",$clubId);
                $lines[]='Vereinswappen gespeichert';
            } else {
                $lines[]='Vereinswappen erkannt, Download oder Speicherung fehlgeschlagen';
            }
        }
        $stadiumId=(int)($club['stadion_id']??0);
        $placeholder=self::placeholder($club);
        $changes=[];
        if ($placeholder && !empty($values['stadium'])) $changes['name']=$values['stadium'];
        if (empty($club['stadium_country']) && !empty($values['country'])) $changes['land']=$values['country'];
        if (!empty($values['capacity']) && (self::capacity($club)===0 || ($placeholder && isset($changes['name'])))) {
            $cap=(int)$values['capacity'];
            // Preserve the existing simulation split for newly supplied total capacity.
            $sit=(int)round($cap*.45);
            $main=(int)round($cap*.39);
            $vip=(int)round($cap*.02);
            $changes+=['p_sitz'=>$sit,'p_haupt_sitz'=>$main,'p_vip'=>$vip,'p_haupt_steh'=>0,'p_steh'=>$cap-$sit-$main-$vip];
        }
        if ($changes) {
            $shared=$stadiumId && TrainingCenterService::rows($db,"SELECT id FROM verein WHERE stadion_id=$stadiumId AND id<>$clubId LIMIT 1");
            if ($stadiumId && !$shared) {
                $db->queryUpdate($changes,'stadion','id = %d',$stadiumId);
            } elseif (isset($changes['name'])) {
                $db->queryInsert($changes+['land'=>(string)($club['league_country']??'')],'stadion');
                $newId=(int)$db->getLastInsertedId();
                $db->queryUpdate(['stadion_id'=>$newId],'verein','id = %d',$clubId);
            } else {
                $changes=[];
            }
            if (isset($changes['name'])) $lines[]='Stadionname übernommen';
            if (isset($changes['p_sitz'])) $lines[]='Belegte Stadionkapazität übernommen';
        }
        return $lines;
    }
}
