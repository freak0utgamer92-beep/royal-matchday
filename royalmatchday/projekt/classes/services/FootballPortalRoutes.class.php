<?php

final class FootballPortalRoutes {
    public const INDEX='royal-football-index';
    public const DATABASE='royal-football-database';

    public static function legacy(string $page,array $request): ?array {
        if (!in_array($page,['today-in-ftg','public-world'],true)) return null;
        $section=FootballWorldService::param($request,'section');
        $mode=FootballWorldService::param($request,'mode');
        $target=match ($section) {
            'observatory'=>self::INDEX,
            'rankings'=>in_array($mode,['players','talents','market-values'],true)?self::DATABASE:self::INDEX,
            'nations','players','clubs','competitions','markets','transfers','tables','managers','history','records',
            'heritage','live','matches','results','news','compare','my-rfi','rfi-search','community-events'=>self::DATABASE,
            default=>$page==='public-world'?self::DATABASE:self::INDEX,
        };
        $params=[];
        foreach (['cycle','nation','liga','club','manager','player','mode','kind','p','q','layer','sort','position','age','compare','with','fmtv','fmpad-tv'] as $name) {
            if (isset($request[$name]) && is_scalar($request[$name])) $params[$name]=$request[$name];
        }
        if (isset($request['players'])) $params['players']=implode(',',RfiPlayerComparison::ids($request['players']));
        if ($target===self::INDEX) {
            $params['section']=$section==='rankings'?match($mode) {
                'leagues'=>'leagues','nations'=>'nations','managers'=>'managers','clubs'=>'points',default=>'clubs',
            }:'observatory';
            unset($params['mode']);
        } else {
            $params['section']=match($section) {
                'my-rfi'=>'my-rfd','rfi-search'=>'search','rankings'=>match($mode) {
                    'market-values'=>'market-values','talents'=>'talents',default=>'players',
                },default=>$section?:'overview',
            };
        }
        return [$target,$params];
    }
}
