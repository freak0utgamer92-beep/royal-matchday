<?php

class StockMarketModel implements IModel {
    private DbConnection $db;
    private I18n $i18n;
    private WebSoccer $website;

    public function __construct($db, $i18n, $websoccer) {
        $this->db = $db;
        $this->i18n = $i18n;
        $this->website = $websoccer;
    }

    public function renderView() { return true; }

    public function getTemplateParameters() {
        $tabs=['overview'=>'Übersicht','course'=>'Kurs & Markt','shareholders'=>'Aktionäre','capital'=>'Kapitalmaßnahmen',
            'market'=>'Börsenmarkt','history'=>'Historie'];
        $request=$this->website->getRequestParameter('stock_tab');
        $tab=is_string($request)&&isset($tabs[$request]) ? $request : 'overview';
        if (!empty($_SESSION['stockmarket_open_capital'])) {
            unset($_SESSION['stockmarket_open_capital']);
            $tab='capital';
        }
        $layout=['suppress_global_sidebar'=>true,'stockTabs'=>$tabs,'stockTab'=>$tab,
            'stockFeatureEnabled'=>StockMarketService::isFeatureEnabled()];
        if (!$layout['stockFeatureEnabled']) return $layout;

        $club=(int)$this->website->getUser()->getClubId($this->website,$this->db);
        $requested=max(0,(int)$this->website->getRequestParameter('stock_club'));
        $public=$requested>0 && $requested!==$club;
        $id=$public?$requested:$club;
        if (!$id && $tab!=='market') $tab='market';
        if ($public && !in_array($tab,['overview','course','history'],true)) $tab='overview';

        $clubs=$tab==='market' ? StockMarketService::getListedClubsOverview($this->db) : [];
        if ($tab==='market') return $layout+['market'=>$this->market($clubs),'publicClub'=>false,'stockView'=>'market'];
        $team=TeamsDataService::getTeamSummaryById($this->website,$this->db,$id);
        $stock=StockMarketService::getTeamStockData($this->db,$id);
        if (!$team || ($public && empty($stock['is_listed']))) throw new BusinessRuleException('Für diesen Verein ist kein Börsenprofil freigegeben.');
        $price=!empty($stock['is_listed']) && (int)$stock['last_price']>0 ? (int)$stock['last_price'] : null;
        $fundamental=StockMarketService::getFundamentalValueForTeam($this->db,$id);
        $history=StockMarketService::clubHistory($this->db,$id);
        if ($public) foreach ($history as &$row) {
            // Historical prices are public. Transfer prices, internal notes and free-text admin reasons are private.
            $row['reason_detail']='';
            $row['effects']=[];
            if (!in_array($row['reason_key'],['auto_match','ipo','ipo_step','relisting','buyback','season_rebase','recompute'],true)) {
                $row['reason_label']='Kursanpassung';
                $row['reason_key']='recompute';
            }
        }
        unset($row);
        $seasons=(new FinanceSeasonViewService($this->db,$this->website,$this->i18n))->seasons($id,(int)$team['team_league_id']);
        $current=array_values(array_filter($seasons,static fn($s)=>$s['current']))[0]??null;
        $selected=$this->selection($seasons,$current);
        $now=(int)getNowAsTimestamp();
        $analytics=StockMarketService::getTeamMarketAnalytics($this->db,$id,$stock,$fundamental,$price??0,$history,(int)($current['start']??0));
        $holdings=$public || $analytics['shares_total']<1 ? [] : StockMarketService::holdings($this->db,$id,$analytics['shares_total']);
        $operations=$public?[]:StockMarketService::operations($this->db,$id);
        $timeline=$this->timeline($history,$operations,$public?[]:StockMarketService::getRecentEvents($this->db,$id,100));
        $ranges=['week'=>['label'=>'1W','from'=>$now-7*86400],'month'=>['label'=>'1M','from'=>$now-30*86400],
            'quarter'=>['label'=>'3M','from'=>$now-90*86400]];
        if (!empty($current['start'])) $ranges['season']=['label'=>'Saison','from'=>$current['start']];
        $knownSeasons=array_values(array_filter($seasons,static fn($s)=>$s['start']>0 && $s['start']<=$now));
        if (count($knownSeasons)>=3) $ranges['three']=['label'=>'3 Saisons','from'=>$knownSeasons[2]['start']];
        $ranges['all']=['label'=>'Gesamt','from'=>0];
        $displayHistory=array_map(static fn($h)=>['ts'=>(int)$h['created_ts'],'price'=>(int)$h['price_new'],
            'change'=>$h['change_pct'],'event'=>$h['reason_label'],'type'=>$h['reason_key']],$history);
        $pending=[];
        foreach ($_SESSION['stockmarket_quotes']??[] as $kind=>$item) {
            if (!$public && $item['quote']['team']===$id && $item['expires']>=time()) $pending[$kind]=$item;
        }
        $compare=[];
        foreach (array_slice($knownSeasons,0,6) as $season) {
            $end=$season['current']?$now+1:($season['end']?:$now+1);
            $summary=StockMarketHistory::statistics($history,$season['start'],$end);
            $compare[]=$season+['statistics'=>$summary,'as_of'=>$end-1];
        }
        $stadium=$this->db->querySelect('S.picture,S.name','verein V LEFT JOIN stadion S ON S.id=V.stadion_id','V.id=%d',$id,1);
        $stadiumData=$stadium->fetch_assoc()??[];
        $stadium->free();
        $thirdPartyHoldings=array_sum(array_column($holdings,'shares'));
        $external=(int)($stock['shares_sold']??0);
        $supply=$analytics['shares_total'];
        $summary=$selected && $selected['start'] ? StockMarketHistory::statistics($history,$selected['start'],$selected['end']?:$now+1)
            : StockMarketHistory::statistics($history);
        $budget=$public?null:(int)$team['team_budget'];
        $relevantOperations=$selected ? array_values(array_filter($operations,static fn($r)=>(int)$r['season_id']===$selected['id']
            || ($selected['cycle'] && $r['created_ts'] >= $selected['start'] && $r['created_ts'] < $selected['end']))) : $operations;
        return $layout+[
            'stockView'=>$tab,'publicClub'=>$public,'clubId'=>$id,'clubName'=>$team['team_name'],
            'clubLogo'=>$this->assetName((string)$team['team_picture']),
            'stadium'=>$this->assetName((string)($stadiumData['picture']??'')),'stadiumName'=>$stadiumData['name']??'',
            'clubLeague'=>$team['team_league_name'],'stock'=>$public?null:$stock,
            'price'=>$price,'analytics'=>$analytics,'budget'=>$budget,'clock'=>$now,'lastQuote'=>$history?end($history)['created_ts']:null,
            'demand'=>$public?null:StockMarketService::demandForTeam($this->db,$id),
            'ownership'=>['internal'=>$supply>0?($supply-$external)*100/$supply:null,'external'=>$supply>0?$external*100/$supply:null,
                'float'=>$supply>0?max(0,$external-$thirdPartyHoldings)*100/$supply:null,'named'=>$supply>0?$thirdPartyHoldings*100/$supply:null],
            'holdings'=>$holdings,'operations'=>$operations,'timeline'=>$timeline,'recent'=>array_slice($timeline,0,6),
            'seasonOperations'=>$relevantOperations,'seasonSummary'=>$summary,'comparison'=>$compare,
            'seasons'=>$seasons,'selectedSeason'=>$selected,
            'effects'=>array_values(array_filter(array_reverse($history),static fn($r)=>$r['effects']))[0]['effects']??[],
            'dayStats'=>StockMarketHistory::statistics($history,$now-86400),'yearStats'=>StockMarketHistory::statistics($history,$now-52*7*86400),
            'allStats'=>StockMarketHistory::statistics($history),
            'chartData'=>json_encode(['points'=>$displayHistory,'ranges'=>$ranges,'currency'=>(string)getConfig('game_currency','€')],
                JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR),'ranges'=>$ranges,
            'pending'=>$pending,'financeToken'=>$public?'':FinanceSeasonViewService::actionToken(),
            'allowBuyback'=>!$public && (int)getConfig('stockmarket_allow_buyback')===1 && $external>0,
            'dividendRate'=>StockMarketService::dividendRate(),
            'dividendEstimate'=>$public?null:StockMarketService::dividendAmount($price??0,$external,StockMarketService::dividendRate(),$budget),
            'nextMatch'=>$public||$tab!=='overview'?null:$this->nextFixture($id),
        ];
    }

    private function nextFixture(int $id): ?array {
        $now=(int)getNowAsTimestamp();
        $result=$this->db->querySelect('M.id AS match_id,M.datum AS timestamp','spiel M JOIN saison S ON S.id=M.saison_id',
            "S.beendet=0 AND M.berechnet<>1 AND M.datum>=%d AND (M.home_verein=%d OR M.gast_verein=%d)
            AND M.spieltyp='Ligaspiel' ORDER BY M.datum,M.id",[$now,$id,$id],1);
        $match=$result->fetch_assoc();
        $result->free();
        return $match;
    }

    private function assetName(string $file): string {
        return $file!=='' && basename($file)===$file && !str_contains($file,'\\') ? rawurlencode($file) : '';
    }

    private function selection(array $seasons,?array $current): ?array {
        $value=$this->website->getRequestParameter('stock_season');
        if ($value==='all') return null;
        if ((int)$value>0) foreach ($seasons as $season) if ($season['id']===(int)$value) return $season;
        return $current;
    }

    private function timeline(array $history,array $operations,array $events): array {
        $out=[];
        foreach ($history as $h) {
            $type=match($h['reason_key']) {
                'auto_match'=>'match','ipo','ipo_step','relisting','buyback'=>'capital',
                'transfer_buy','transfer_sell','event:transfer_buy','event:transfer_sell'=>'transfer',
                'season_rebase','recompute'=>'market',default=>'admin',
            };
            $out[]=['time'=>(int)$h['created_ts'],'type'=>$type,'label'=>$h['reason_label'],
                'detail'=>$h['reason_detail'],'price'=>(int)$h['price_new'],'change'=>$h['change_pct'],'cash'=>null];
        }
        foreach ($operations as $row) {
            $label=match($row['kind']) {'buyback'=>'Rückkauf gebucht','dividend'=>'Dividende gebucht',default=>'Platzierung gebucht'};
            $out[]=['time'=>(int)$row['created_ts'],'type'=>$row['kind']==='dividend'?'dividend':'capital',
                'label'=>$label,'detail'=>($row['values']['quantity']??0).' Aktien',
                'price'=>$row['values']['price']??null,'change'=>null,'cash'=>$row['values']['cash']??null];
        }
        foreach ($events as $row) {
            if ($row['event_key']!=='shareholder_pressure') continue;
            $out[]=['time'=>(int)$row['created_ts'],'type'=>'investor','label'=>'Vorstand und Aktionäre','detail'=>$row['note'],
                'price'=>null,'change'=>null,'cash'=>null];
        }
        usort($out,static fn($a,$b)=>$b['time']<=>$a['time']);
        return $out;
    }

    private function market(array $clubs): array {
        $countries=[];
        $leagues=[];
        $winner=null;
        $loser=null;
        foreach ($clubs as &$club) {
            $club['team_logo']=$this->assetName((string)$club['team_logo']);
            $club['league_logo']=$this->assetName((string)$club['league_logo']);
            $club['flag']=RmdAwardPortal::flag((string)$club['country_name']);
            if ($club['country_name']) $countries[$club['country_name']]=$club['country_name'];
            $leagues[$club['liga_id']]=$club['league_name'];
            $change=$club['analytics']['change_24h'];
            if ($change>0 && (!$winner || $change>$winner['analytics']['change_24h'])) $winner=$club;
            if ($change<0 && (!$loser || $change<$loser['analytics']['change_24h'])) $loser=$club;
        }
        unset($club);
        natcasesort($countries);
        natcasesort($leagues);
        return ['clubs'=>$clubs,'cap'=>array_sum(array_column($clubs,'market_cap')),'winner'=>$winner,'loser'=>$loser,
            'countries'=>$countries,'leagues'=>$leagues,'best'=>$clubs[0]??null,'rankings'=>StockMarketService::getMarketRankings($clubs,count($clubs))];
    }
}
