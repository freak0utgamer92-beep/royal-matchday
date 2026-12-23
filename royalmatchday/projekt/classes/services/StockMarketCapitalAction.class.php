<?php

final class StockMarketCapitalAction {
    public static function submit(WebSoccer $website, DbConnection $db, string $kind, string $field): string {
        FinanceSeasonViewService::requireFinancePost();
        $teamId=(int)$website->getUser()->getClubId($website,$db);
        if ($teamId<1) throw new BusinessRuleException('Du verwaltest aktuell keinen Verein.');
        $mode=$_POST['stock_mode']??'';
        $raw=$_POST[$field]??'';
        $_SESSION['stockmarket_open_capital']=true;
        if ($mode==='preview') {
            unset($_SESSION['stockmarket_quotes'][$kind]);
            if (!is_string($raw) || !preg_match('/^\d{1,2}(?:[.,]\d{1,2})?$/D',$raw)) {
                throw new BusinessRuleException('Bitte gib einen Anteil mit höchstens zwei Nachkommastellen ein.');
            }
            $team=TeamsDataService::getTeamSummaryById($website,$db,$teamId);
            $_SESSION['stockmarket_quotes'][$kind]=[
                'key'=>bin2hex(random_bytes(32)),'expires'=>time()+600,
                'quote'=>StockMarketService::capitalQuote($db,$team,$kind,(float)str_replace(',','.',$raw)),
            ];
            return 'stockmarket';
        }

        $pending=$_SESSION['stockmarket_quotes'][$kind]??null;
        $key=$_POST['stock_quote']??'';
        if ($mode!=='confirm' || !is_string($key) || !$pending || $pending['expires']<time()
            || !hash_equals($pending['key'],$key) || $pending['quote']['team']!==$teamId) {
            throw new BusinessRuleException('Bitte berechne eine aktuelle Vorschau der Kapitalmaßnahme.');
        }
        unset($_SESSION['stockmarket_quotes'][$kind]);
        $quote=StockMarketService::confirmCapital($website,$db,$pending['quote'],$pending['key']);
        $title=$kind==='placement'?'Aktien platziert':'Aktien zurückgekauft';
        $amount=number_format(abs($quote['cash']),0,',','.').' '.getConfig('game_currency','€');
        $message=$quote['quantity'].' Aktien · '.($quote['cash']>0?'Nettozufluss ':'Liquiditätsabfluss ').$amount;
        $website->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,$title,$message));
        try {
            MessagesDataService::createManagerInboxMessage($db,(int)$website->getUser()->id,$teamId,
                'Vereinsbörse',$title,$message,['category'=>'finance',
                'actions'=>[['label'=>'Vereinsbörse öffnen','page'=>'stockmarket','primary'=>true]]],'stockmarket');
        } catch (Throwable $failure) {
            error_log('Vereinsbörse: Mitteilung zur abgeschlossenen Buchung fehlgeschlagen: '.$failure->getMessage());
        }
        return 'stockmarket';
    }
}
