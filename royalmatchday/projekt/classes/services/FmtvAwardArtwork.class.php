<?php

require_once __DIR__.'/TeamTitlesService.class.php';

final class FmtvAwardArtwork {
    public static function leagueBrand(DbConnection $db,int $league): array {
        if (!$league) return [];
        $row=RmdCommunityAwards::query($db,'SELECT name,logo FROM liga WHERE id=?',[$league])[0]??null;
        if (!$row) return [];
        $key=TeamTitlesService::leagueAssetKey($row['name']);
        $logos=[];
        $logo=(string)$row['logo'];
        if ($logo!=='' && $logo===basename($logo) && !str_contains($logo,'\\')) {
            $logos[]='uploads/league/'.rawurlencode($logo);
        }
        foreach (['png','webp'] as $extension) {
            $asset='img/league-awards-logos/'.$key.'.'.$extension;
            if ($key!=='' && is_file(BASE_FOLDER.'/'.$asset)) $logos[]=$asset;
        }
        $override=self::forScope($db,'league',$league)['liga_meister']??'';
        if (!str_starts_with($override,'uploads/')) $override='';
        $trophy=$override ?: ($key!=='' ? TeamTitlesService::resolveVereinTitelAssetWebPath('league_'.$key,false) : '');
        if ($trophy==='') $trophy=TeamTitlesService::resolveVereinTitelAssetWebPath('meister_default',false);
        $accent=match($key) {
            'premier_league'=>'#ad63ef','la_liga','liga_portugal'=>'#ff6653','serie_a'=>'#4a8afa',
            'ligue_1'=>'#54c9ff','super_lig'=>'#ec4765',default=>'#ea3545',
        };
        return ['name'=>$row['name'],'logos'=>$logos,'trophy'=>$trophy,'accent'=>$accent];
    }

    public static function forScope(DbConnection $db,string $scope,int $league,bool $portal=false,string $leagueName=''): array {
        if ($portal && $scope==='league' && $league && $leagueName==='') {
            $leagueName=RmdCommunityAwards::query($db,'SELECT name FROM liga WHERE id=?',[$league])[0]['name']??'';
        }
        $context=$league || ($portal && $scope==='league') ? 'league' : ($scope==='global' ? 'global' : 'intl');
        $reference=$context==='league' ? (string)$league : ($context==='intl' ? $scope : '');
        $uploads=[];
        if (RmdCommunityAwards::query($db,"SHOW TABLES LIKE 'hall_of_fame_award_icon'")) {
            foreach (RmdCommunityAwards::query($db,'SELECT award_code,image_file FROM hall_of_fame_award_icon
                WHERE context_type=? AND context_ref=?',[$context,$reference]) as $row) {
                $file=(string)$row['image_file'];
                if (preg_match('/^[A-Za-z0-9._-]+$/D',$file) && is_file(BASE_FOLDER.'/uploads/hof_awards/'.$file)) {
                    $uploads[$row['award_code']]='uploads/hof_awards/'.$file;
                }
            }
        }
        require_once __DIR__.'/RmdAwardCatalogue.class.php';
        $native=[];
        foreach (glob(BASE_FOLDER.'/media/fmtv/awards/trophies/*.webp') as $path) {
            $code=pathinfo($path,PATHINFO_FILENAME);
            $native[$code]=$code;
        }
        $directories=['media/fmtv/awards/trophies/','img/hof_awards/'];
        $aliases=RmdAwardCatalogue::TROPHIES;
        if ($portal) {
            $directories=array_reverse($directories);
            foreach (glob(BASE_FOLDER.'/img/hof_awards/*.webp') as $path) {
                $code=pathinfo($path,PATHINFO_FILENAME);
                $native[$code]=$code;
            }
            $aliases+=['coach_month'=>'coach_season','transfer_month'=>'transfer_season'];
            $key=TeamTitlesService::leagueAssetKey($leagueName);
            if ($scope==='league' && $key!=='') {
                $champion=TeamTitlesService::resolveVereinTitelAssetWebPath('league_'.$key,false);
                if ($champion!=='') $uploads['liga_meister']??=$champion;
            }
        }
        foreach ($aliases+$native as $code=>$baseCode) {
            if (isset($uploads[$code])) continue;
            foreach ($directories as $directory) {
                $image=$directory.$baseCode.'.webp';
                if (!is_file(BASE_FOLDER.'/'.$image)) continue;
                $uploads[$code]=$image;
                break;
            }
        }
        return $uploads;
    }
}

