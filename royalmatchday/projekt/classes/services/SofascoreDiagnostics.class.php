<?php

final class SofascoreDiagnostics {
    private const HOST='www.sofascore.com';
    private const LIMIT=2_000_000;
    public const SOURCES=[
        'club'=>['Barcelona · Vereinsseite','/de/football/team/barcelona/2817'],
        'raphinha'=>['Raphinha · Profilseite','/de/football/player/raphinha/831005'],
        'adeyemi'=>['Adeyemi · Profilseite','/de/football/player/karim-adeyemi/940054'],
        'squad'=>['Barcelona · Kaderressource','/api/v1/team/2817/players'],
        'seasons'=>['Raphinha · Wettbewerbe und Saisons','/api/v1/player/831005/statistics/seasons'],
        'calendar'=>['LaLiga · Saisonverzeichnis','/api/v1/unique-tournament/8/seasons'],
        'statistics'=>['Raphinha · LaLiga 2025/26 · Statistik','/api/v1/player/831005/unique-tournament/8/season/77559/statistics/overall'],
        'ratings'=>['Raphinha · LaLiga 2025/26 · Einzelnoten','/api/v1/player/831005/unique-tournament/8/season/77559/ratings/overall'],
    ];

    public static function probe(string $target): array {
        if (!isset(self::SOURCES[$target])) throw new InvalidArgumentException('Unbekannte Diagnosequelle.');
        $start=microtime(true);
        $result=['status'=>0,'type'=>'','size'=>0,'ms'=>0,'structure'=>[],'error'=>''];
        if (!function_exists('curl_init')) return array_replace($result,['error'=>'PHP-cURL fehlt.']);
        $addresses=gethostbynamel(self::HOST)?:[];
        if (!$addresses || array_filter($addresses,static fn($ip)=>!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_GLOBAL_RANGE))) {
            return array_replace($result,['error'=>'DNS lieferte keine ausschließlich öffentlichen IPv4-Adressen.']);
        }
        $handle=curl_init('https://'.self::HOST.self::SOURCES[$target][1]);
        $body='';$bytes=0;
        curl_setopt_array($handle,[
            CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_PROXY=>'',
            CURLOPT_RESOLVE=>[self::HOST.':443:'.$addresses[0]],CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
            CURLOPT_CONNECTTIMEOUT_MS=>3000,CURLOPT_TIMEOUT_MS=>7000,CURLOPT_ENCODING=>'',
            CURLOPT_WRITEFUNCTION=>static function ($handle,string $chunk) use (&$body,&$bytes): int {
                $bytes+=strlen($chunk);
                if ($bytes>self::LIMIT) return 0;
                $body.=$chunk;
                return strlen($chunk);
            },
        ]);
        curl_exec($handle);
        $errno=curl_errno($handle);
        $status=(int)curl_getinfo($handle,CURLINFO_RESPONSE_CODE);
        $type=strtolower(trim(explode(';',(string)curl_getinfo($handle,CURLINFO_CONTENT_TYPE),2)[0]));
        curl_close($handle);
        $error=match(true) {
            $bytes>self::LIMIT=>'Antwort überschreitet 2 MB.',
            $errno!==0=>'cURL '.$errno.' · '.curl_strerror($errno),
            $status>=300 && $status<400=>'Weiterleitung erhalten. Für die Diagnose wurde nur die angegebene Quelle geprüft.',
            $status===403=>'Server hat den Zugriff abgelehnt.',
            $status===429=>'Server hat die Anfragen begrenzt.',
            $status<200 || $status>=300=>'HTTP-Fehler '.$status.'.',
            default=>'',
        };
        $structure=$error===''?self::structure($body):[];
        return ['status'=>$status,'type'=>preg_match('~^[a-z0-9.+-]+/[a-z0-9.+-]+$~D',$type)?$type:'',
            'size'=>$bytes,'ms'=>(int)round((microtime(true)-$start)*1000),'structure'=>$structure,
            'error'=>$error?:($structure?'':'Keine erwartete Kader-, Profil- oder Statistikstruktur erkannt.')];
    }

    private static function structure(string $body): array {
        $data=json_decode($body,true,64);
        if (!is_array($data) && preg_match('~<script\b[^>]*\bid=["\x27]__NEXT_DATA__["\x27][^>]*>(.*?)</script>~is',$body,$match)) {
            $root=json_decode($match[1],true,64);
            $data=$root['props']['pageProps']??[];
        }
        if (!is_array($data)) return [];
        $result=[];
        foreach (['players','player','lastYearSummary','seasons','uniqueTournamentSeasons','statistics',
            'seasonStatistics','seasonRatings','seasonRatingBreakdown','team','careerStatistics'] as $key) {
            if (is_array($data[$key]??null)) {
                $value=$key==='players'&&is_array($data[$key]['players']??null)?$data[$key]['players']:$data[$key];
                $result[]=$key.' ('.count($value).')';
            }
        }
        return $result;
    }
}
