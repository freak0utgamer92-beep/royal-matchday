<?php
require_once __DIR__.'/CommunityChatV2.trait.php';
class CommunityChatService {
    use CommunityChatV2;
    private $db, $ws, $uid, $admin;
    private $lastAffected=0;
    public function __construct($db, $ws) {
        $this->db=$db; $this->ws=$ws; $this->uid=(int)$ws->getUser()->id; $this->admin=(bool)$ws->getUser()->isAdmin();
        if (!$this->uid) throw new InvalidArgumentException('Bitte zuerst einloggen.');
        $db->connection->set_charset('utf8mb4');
    }
    private function query($sql, $values=array()) {
        $s=$this->db->connection->prepare($sql);
        if (!$s) throw new RuntimeException('Chat schema unavailable');
        if ($values) $s->bind_param(str_repeat('s',count($values)), ...$values);
        if (!$s->execute()) throw new RuntimeException('Chat query failed');
        $r=$s->get_result(); $rows=$r ? $r->fetch_all(MYSQLI_ASSOC) : array(); $this->lastAffected=(int)$s->affected_rows; $s->close(); return $rows;
    }
    private function log($action,$target,$detail) { $this->query('INSERT INTO community_chat_log(actor_id,target_id,action,detail,created_at) VALUES(?,?,?,?,?)',array($this->uid,$target,$action,$detail,time())); }
    private function live() {
        $club=(int)$this->ws->getUser()->getClubId($this->ws,$this->db);
        $since=time()-86400;
        $rows=MatchesDataService::getMatchesByCondition($this->ws,$this->db,"M.berechnet='1' AND M.datum>%d ORDER BY M.datum DESC",array($since),25);
        $out=array();
        foreach($rows as $m) { $hg=(int)($m['home_goals']??0); $gg=(int)($m['guest_goals']??0); $out[]=array('id'=>'match-'.$m['id'],'type'=>'games','time'=>(int)$m['date'],'title'=>$m['home_team'].' '.$hg.' : '.$gg.' '.$m['guest_team'],'detail'=>$m['cup_name']?:'Endergebnis','home'=>$m['home_team'],'guest'=>$m['guest_team'],'home_picture'=>$m['home_team_picture'],'guest_picture'=>$m['guest_team_picture'],'home_goals'=>$hg,'guest_goals'=>$gg,'own'=>(int)$m['home_id']===$club||(int)$m['guest_id']===$club,'url'=>$this->ws->getInternalUrl('match','id='.(int)$m['id'])); }
        $transfers=$this->query('SELECT T.id,T.datum,T.spieler_id,T.buyer_club_id,T.seller_club_id,T.directtransfer_amount,T.directtransfer_is_loan,P.vorname,P.nachname,P.kunstname,B.name buyer,S.name seller FROM transfer T JOIN spieler P ON P.id=T.spieler_id JOIN verein B ON B.id=T.buyer_club_id LEFT JOIN verein S ON S.id=T.seller_club_id WHERE T.datum>? ORDER BY T.datum DESC LIMIT 25',array($since));
        foreach($transfers as $t) {
            $name=$t['kunstname']?:trim($t['vorname'].' '.$t['nachname']);
            $out[]=array('id'=>'transfer-'.$t['id'],'type'=>'transfers','time'=>(int)$t['datum'],'title'=>$t['buyer'].' verpflichtet '.$name,'detail'=>($t['directtransfer_is_loan']?'Leihe':'Transfer').' von '.($t['seller']?:'vereinslos').' · '.number_format((float)$t['directtransfer_amount'],0,',','.').' '.$this->ws->getConfig('game_currency'),'own'=>$club>0&&($club===(int)$t['buyer_club_id']||$club===(int)$t['seller_club_id']),'url'=>$this->ws->getInternalUrl('player','id='.(int)$t['spieler_id']));
        }
        // Older installations may not yet have the domain outbox. Never expose raw payloads.
        if($this->query("SHOW TABLES LIKE 'core_domain_event'")) {
            $events=$this->query("SELECT id,event_type,payload_json,created_at FROM core_domain_event WHERE event_type IN ('manager.changed_club.v1','award.assigned.v1') AND created_at>? ORDER BY id DESC LIMIT 30",array($since));
            foreach($events as $event) {
                $p=json_decode($event['payload_json'],true); if(!is_array($p))continue;
                $manager=$event['event_type']==='manager.changed_club.v1';
                $team=(int)($manager?($p['new_club_id']??0):($p['team_id']??0));
                if(!$team)continue;
                $names=$this->query('SELECT V.name,U.nick FROM verein V LEFT JOIN user U ON U.id=? WHERE V.id=?',array((int)($p['user_id']??0),$team));
                if(!$names)continue;
                $out[]=array('id'=>'event-'.$event['id'],'type'=>$manager?'managers':'achievements','time'=>(int)$event['created_at'],'title'=>$manager?($names[0]['nick'].' übernimmt '.$names[0]['name']):($p['award_name']??'Auszeichnung'),'detail'=>$manager?'Managerwechsel':($names[0]['name'].' · '.($p['season_name']??'')),'own'=>$club===$team,'url'=>$this->ws->getInternalUrl('team','id='.$team));
            }
        }
        usort($out,function($a,$b){return ($b['own']<=>$a['own'])?:($b['time']<=>$a['time']);});
        return $out;
    }
}
