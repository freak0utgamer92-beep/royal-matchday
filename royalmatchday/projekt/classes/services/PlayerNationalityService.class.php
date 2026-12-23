<?php

final class PlayerNationalityService {
    private static function code(string $label): string {
        $key=ExternalPlayerIdentityService::nationKey($label);
        return match($key) {
            'ba','bih','bosnien','bosnien herzegowina','bosnien und herzegowina','bosnia and herzegovina','bosnia herzegovina'=>'ba',
            'ci','elfenbeinkueste','cote divoire'=>'ci',
            'al','alb','albanien','albania'=>'al',
            'ca','can','kanada','canada'=>'ca',
            'eng','gb eng'=>'gb-eng',
            'sco','gb sct'=>'gb-sct',
            'gb','uk','united kingdom','grossbritannien'=>'gb',
            'dk','danemark','daenemark','denmark'=>'dk',
            'se','schweden','sweden'=>'se',
            'gr','greece','griechenland'=>'gr',
            'us','usa','united states','vereinigte staaten'=>'us',
            default=>strtolower(LeagueReputationService::countryCode($label)??$key),
        };
    }

    public static function flags(array $nationalities): array {
        $flags=[];
        foreach ($nationalities as $name) {
            if (!is_string($name) || ($label=trim($name))==='') continue;
            $code=self::code($label);
            if (isset($flags[$code])) continue;
            $svg='fmpad-flags/'.$code.'.svg';
            $legacy='flags/players/'.PlayersDataService::getFlagFilename($label).'.png';
            $path=null;
            if (preg_match('/^[a-z]{2}(?:-[a-z]{3})?$/D',$code) && is_file(BASE_FOLDER.'/img/'.$svg)) {
                $path=$svg;
            } elseif (!str_contains($label,'/') && !str_contains($label,chr(92)) && !str_contains($label,chr(0))
                && is_file(BASE_FOLDER.'/img/'.$legacy)) {
                $path=$legacy;
            }
            $flags[$code]=['label'=>$label,'path'=>$path];
        }
        return array_values($flags);
    }

    public static function attach(DbConnection $db,array $players,string $scope,string $idColumn='id'): array {
        if (!in_array($scope,['player','youthplayer'],true) || !$players || !ExternalPlayerIdentityService::ready($db)) return $players;
        $ids=array_unique(array_filter(array_map('intval',array_column($players,$idColumn)),static fn($id)=>$id>0));
        if (!$ids) return $players;
        $list=implode(',',$ids);
        $nationalities=[];
        try {
            $mappings=TrainingCenterService::rows($db,"SELECT internal_id,payload_json FROM external_import_mapping
                WHERE source='transfermarkt' AND entity_type='player' AND internal_type='$scope' AND internal_id IN ($list)
                AND payload_json IS NOT NULL");
        } catch (mysqli_sql_exception $e) {
            if ($e->getCode()!==1054) throw $e;
            return $players;
        }
        foreach ($mappings as $mapping) {
            $payload=json_decode((string)$mapping['payload_json'],true);
            if (!empty($payload['nations']) && is_array($payload['nations'])) $nationalities[(int)$mapping['internal_id']]=$payload['nations'];
        }
        foreach ($players as &$player) {
            $player['player_nationalities']=$nationalities[(int)($player[$idColumn]??0)]??[];
        }
        unset($player);
        return $players;
    }
}
