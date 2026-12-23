<?php

final class FanshopModel implements IModel {
    public function __construct(private $db, $i18n, private $env) {}
    public function renderView() { return true; }

    public function getTemplateParameters() {
        $club=(int)$this->env->getUser()->getClubId($this->env,$this->db);
        if ($club<1) throw new BusinessRuleException(getMessage('feature_requires_team'));
        if (!MerchandisingService::ready($this->db) || !FanshopDataService::cfg('fanshop_enabled','1')) return ['shop_ready'=>false];

        $team=TeamsDataService::getTeamSummaryById($this->env,$this->db,$club);
        $season=MerchandisingService::activeSeason($this->db,$club);
        $seasons=MerchandisingService::rows($this->db,"SELECT DISTINCT S.id,S.name FROM saison S
            LEFT JOIN fanshop_sale_event E ON E.season_id=S.id AND E.club_id=$club WHERE S.id=$season OR E.club_id=$club ORDER BY S.id DESC");
        $selection=(int)$this->env->getRequestParameter('season');
        $seasonNames=array_column($seasons,'name','id');
        $activeSeason=array_key_exists($selection,$seasonNames)?$selection:$season;
        $tabs=['overview'=>'Übersicht','production'=>'Produktion','products'=>'Sortiment','collections'=>'Kollektionen',
            'players'=>'Spielervermarktung','statistics'=>'Statistiken','history'=>'Historie','settings'=>'Verwaltung'];
        $extensions=ClubManagementService::ready($this->db);
        if ($extensions) $tabs=['overview'=>$tabs['overview'],'production'=>$tabs['production'],'products'=>$tabs['products'],
            'collections'=>$tabs['collections'],'distribution'=>'Vertrieb']+$tabs;
        $tab=(string)$this->env->getRequestParameter('tab');
        if (!isset($tabs[$tab])) $tab='overview';
        $mediaReady=FanshopMediaService::ready($this->db);
        $media=$mediaReady ? FanshopMediaService::revisions($this->db,$club,!in_array($tab,['overview','products'],true)) : [];
        $clubProfile=MerchandisingService::rows($this->db,"SELECT V.*,S.picture AS stadium_picture
            FROM verein V LEFT JOIN stadion S ON S.id=V.stadion_id WHERE V.id=$club")[0]??[];
        $theme=TeamsDataService::resolveClubTheme([
            'team_color_primary'=>$clubProfile['color_primary']??'',
            'team_color_secondary'=>$clubProfile['color_secondary']??'',
            'team_colors_raw'=>$clubProfile['colors_raw']??'',
        ]);
        $stadium=(string)($clubProfile['stadium_picture']??'');
        $stadiumImage=$stadium!=='' && $stadium===basename($stadium) && is_file(BASE_FOLDER.'/uploads/stadium/'.$stadium)
            ? 'uploads/stadium/'.rawurlencode($stadium) : '';
        $level=FanshopDataService::getClubFanshopLevel($this->db,$club);
        $stage=$level>=20?'Weltmarke':($level>=15?'Flagship Store':($level>=10?'Megastore':($level>=5?'Vereinsshop':'Fanstand')));
        $bonus=$level>=20?75:($level>=15?50:($level>=10?30:($level>=5?15:0)));
        $products=FanshopDataService::getActiveProducts($this->db,null,$club,true);
        $eligible=FanshopDataService::getActiveProducts($this->db,$level,$club);
        $productionIds=array_map('intval',array_column($eligible,'id'));
        FanshopDataService::ensureClubRows($this->env,$this->db,$club,$eligible);
        $products=FanshopDataService::applyClubProductState($this->db,$club,$products);
        $inventory=FanshopDataService::getClubInventory($this->db,$club,$products);
        $prices=FanshopDataService::getClubPrices($this->db,$club,$products);
        $pending=FanshopDataService::getPendingProductions($this->db,$club);
        $outfitter=ClubShopSales::outfitter($this->db,$club);
        $factor=FanshopDataService::productionFactor($this->env,$this->db,$club);
        $filters=[];
        foreach (['category','product','player','channel'] as $key) {
            $filters[$key]=(string)$this->env->getRequestParameter($key);
        }
        $metrics=MerchandisingService::metrics($this->db,$club,$activeSeason);
        $filtered=$tab==='statistics' ? MerchandisingService::metrics($this->db,$club,$activeSeason,$filters) : $metrics;
        $context=FanshopDataService::getCommercialDemandContext($this->env,$this->db,$club);
        $capacity=FanshopDataService::getStorageCapacity($this->db,$club);
        $free=max(0,$capacity-FanshopDataService::getReservedStorage($this->db,$club));
        $categories=[];
        $demand=max(.45,min(1.55,$context['total_factor']));
        $demandFactors=[
            'Fanstimmung'=>($context['mood_factor']-1)*100,'Fanbasis'=>($context['fanbase_factor']-1)*100,
            'Saisonphase'=>($context['season_factor']-1)*100,'Fangruppen'=>($context['segment_factor']-1)*100,
            'Neue Spieler'=>$context['new_signing_bonus_pct'],'Aktive Kollektion (betroffene Produkte)'=>$context['collection_bonus_pct'],
        ];
        $prior=$tab==='products'?ClubShopSales::priorStockForView($this->db,$club,$season):[];
        foreach ($products as &$p) {
            $id=(int)$p['id'];
            $p['price']=$prices[$id];
            $p['stock']=$inventory[$id];
            $p['prior_quantity']=min($p['stock'],(int)($prior[$id]['quantity']??0));
            $p['prior_discount']=(int)($prior[$id]['discount']??0);
            $p['available']=(int)($p['unlock_fanshop_level']??1)<=$level;
            $p['edition_remaining']=ClubShopSales::editionRemaining($this->db,$club,$p);
            $p['can_produce']=in_array($id,$productionIds,true) && $p['edition_remaining']!==0;
            $p['unit_cost']=ClubShopSales::unitCost($this->env,$this->db,$club,$p,$outfitter,$factor);
            $p['ref']=(float)($p['default_price']??$p['price']);
            $p['forecast']=max(0,(int)round(($context['fans_total']?:800)*.015*$demand*$p['popularity']/100));
            $p['visual']=$this->visual($p);
            $p['custom_image']=$media[$id]??null;
            if ($p['available']) $categories[(int)($p['category_id']??0)]=$p['category_name']??'Fanartikel';
        }
        unset($p);
        $pricesRelative=[];
        foreach ($products as $item) if ($item['available'] && $item['ref']>0 && ($item['listed']??true)) {
            $pricesRelative[]=MerchandisingService::elasticity($item['price'],$item['ref']);
        }
        $priceFactor=$pricesRelative?array_sum($pricesRelative)/count($pricesRelative):1;
        $demandFactors['Preisniveau']=100*($priceFactor-1);
        $history=$tab==='history'?MerchandisingService::records($this->db,$club):[];
        $players=in_array($tab,['players','statistics','production'],true)?MerchandisingService::players($this->db,$club):[];
        $profile=FanshopDataService::getAutomationProfile($this->env,$this->db,$club);
        $presentation=$tab==='players'?MerchandisingService::presentationTemplate($this->db,$club,$level):null;
        $qualified=$presentation?$this->presentationCandidates($club):[];
        $ratings=[];
        if ($tab==='settings' && $profile['manager']) {
            $staff=$profile['manager'];
            $person=StaffCenterProfiles::profile($staff);
            $ratings=[
                'Organisation'=>$staff['organization'],'Marketing'=>$staff['marketing'],'Verkauf'=>$staff['sales'],
                'Trendgespür'=>$staff['trend'],'Effizienz'=>$staff['efficiency'],
                'Lagerverwaltung'=>(int)round(($staff['organization']+$staff['efficiency'])/2),
                'Kalkulation'=>$person['stats']['cost_management']??$staff['efficiency'],
                'Verhandlung'=>(int)round(($staff['sales']+($person['stats']['network']??$staff['marketing']))/2),
            ];
        }
        return [
            'shop_proposals'=>$tab==='production'?ClubShopApprovals::pending($this->db,$club,(int)$this->env->getUser()->id):[],
            'shop_approval_limits'=>ClubManagementService::ready($this->db)?ClubShopApprovals::limits($this->db,$club):[],
            'shop_ready'=>true,'shop_token'=>MerchandisingService::token(),'shop_team'=>$team,
            'shop_theme'=>$theme,'shop_tabs'=>$tabs,'shop_tab'=>$tab,
            'shop_club_id'=>$club,'shop_media_ready'=>$mediaReady,'shop_header_image'=>$media[0]??null,'shop_stadium_image'=>$stadiumImage,
            'shop_seasons'=>$seasons,'shop_season'=>$activeSeason,'shop_current'=>$season,'shop_season_label'=>$seasonNames[$activeSeason]??'Keine laufende Saison',
            'shop_stage'=>['level'=>$level,'label'=>$stage,'bonus'=>$bonus,'capacity'=>$capacity,'free'=>$free],
            'shop_products'=>$products,'shop_product_map'=>array_column($products,null,'id'),'shop_categories'=>$categories,
            'shop_queue'=>$pending,'shop_player_stock'=>$tab==='players'?ClubShopSales::playerStocks($this->db,$club):[],'shop_extensions'=>$extensions,'shop_preorders'=>ClubShopSales::preorders($this->db,$club),
            'shop_outfitter'=>$outfitter,'shop_international'=>ClubShopSales::international($this->db,$club),'shop_international_level'=>ClubShopSales::INTERNATIONAL_LEVEL,
            'shop_international_setup'=>ClubShopSales::SETUP_COST,'shop_international_season'=>ClubShopSales::SEASON_COST,'shop_shop_level'=>$level,
            'shop_metrics'=>$metrics,'shop_stats'=>$filtered,'shop_filters'=>$filters,
            'shop_speed'=>$tab==='production'?FanshopDataService::productionSpeed($this->env,$this->db,$club):1,
            'shop_now'=>getNowAsTimestamp(),'shop_ratings'=>$ratings,
            'shop_cash_profit'=>(float)$metrics['totals']['revenue']-(float)$metrics['cash']['expenses']-(float)$metrics['cash']['staff'],
            'shop_contribution'=>(float)$metrics['totals']['revenue']-(float)$metrics['totals']['cost'],
            'shop_operating'=>(float)$metrics['totals']['revenue']-(float)$metrics['totals']['cost']
                -(float)$metrics['cash']['marketing']-(float)$metrics['cash']['logistics']-(float)$metrics['cash']['staff'],
            'shop_last_match'=>$tab==='overview'?MerchandisingService::lastMatch($this->db,$club,$activeSeason):[],
            'shop_demand'=>round(100*max(.45,min(1.55,$demand*$priceFactor))),'shop_factors'=>$demandFactors,'shop_records'=>$history,
            'shop_attractiveness'=>min(100,(int)round(.58*$context['fan_mood']+$level*2.1)),
            'shop_players'=>$players,'shop_channels'=>MerchandisingService::CHANNELS,
            'shop_campaigns'=>$tab==='collections'?MerchandisingService::campaigns($this->db,$club):[],
            'shop_manager'=>$profile,'shop_policy'=>MerchandisingService::policy($this->db,$club),'shop_tasks'=>MerchandisingService::TASKS,
            'shop_available_players'=>$qualified,'shop_presentation'=>$presentation,
        ];
    }

    private function presentationCandidates(int $club): array {
        $now=getNowAsTimestamp();
        return array_column(MerchandisingService::rows($this->db,"SELECT id FROM spieler P WHERE P.verein_id=$club AND P.status='1'
            AND P.last_team_change_date BETWEEN ".($now-45*86400)." AND $now
            AND NOT EXISTS(SELECT 1 FROM fanshop_player_presentations F WHERE F.club_id=$club AND F.player_id=P.id AND F.starts_at>=P.last_team_change_date)"),'id');
    }

    private function visual(array $p): array {
        $name=mb_strtolower($p['name']);
        return match(true) {
            str_contains($name,'trikot') || str_contains($name,'shirt')=>[0,0],
            str_contains($name,'schal')=>[50,0],
            str_contains($name,'cap')=>[100,0],
            str_contains($name,'tasse')=>[0,50],
            $p['category_name']==='Kleidung'=>[50,50],
            str_contains($name,'box') || $p['category_name']==='Premium'=>[100,50],
            str_contains($name,'schlüssel')=>[0,100],
            str_contains($name,'maskottchen')=>[50,100],
            default=>[100,100],
        };
    }
}

