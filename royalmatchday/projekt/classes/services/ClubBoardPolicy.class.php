<?php

final class ClubBoardPolicy {
    public const PHILOSOPHIES=[
        'sport'=>['Sportlich ambitioniert',[50,15,10,15,10]],
        'finance'=>['Finanzorientiert',[20,50,10,10,10]],
        'youth'=>['Nachwuchsorientiert',[20,15,45,10,10]],
        'tradition'=>['Traditionsbewusst',[20,15,15,40,10]],
        'growth'=>['Wachstumsorientiert',[20,20,10,15,35]],
        'balanced'=>['Ausgeglichen',[30,25,15,15,15]],
    ];
    public const FACTORS=['Sportlicher Erfolg','Finanzen','Nachwuchs','Fans & Tradition','Infrastruktur'];

    public static function forClub(DbConnection $db,int $club,int $season,array $inputs): array {
        if (!ClubManagementService::ready($db) || !$season || !(int)getConfig('club_board_philosophies',1)) return [];
        $row=ClubManagementService::query($db,'SELECT philosophy FROM club_board_policy WHERE club_id=?',[$club])[0]??[];
        $philosophy=$row['philosophy']??'balanced';
        if (!isset(self::PHILOSOPHIES[$philosophy])) $philosophy='balanced';
        $targets=['rank'=>max(1,$inputs['targetRank']?:$inputs['defaultRank']),'budget'=>min(0,$inputs['budget']),
            'youth'=>$philosophy==='youth'?3:2,'binding'=>$inputs['binding']===null?null:min(100,$inputs['binding']+2),
            'training'=>$inputs['training']+1];
        ClubManagementService::query($db,'INSERT IGNORE INTO club_board_season_target (club_id,season_id,philosophy,targets) VALUES (?,?,?,?)',
            [$club,$season,$philosophy,json_encode($targets,JSON_THROW_ON_ERROR)]);
        $stored=ClubManagementService::query($db,'SELECT philosophy,targets FROM club_board_season_target WHERE club_id=? AND season_id=?',[$club,$season])[0];
        $targets=json_decode($stored['targets'],true,32,JSON_THROW_ON_ERROR);
        [$label,$rawWeights]=self::PHILOSOPHIES[$stored['philosophy']]??self::PHILOSOPHIES['balanced'];
        $weights=array_combine(self::FACTORS,$rawWeights);
        $scores=[
            ['Platz '.$targets['rank'].' oder besser', $inputs['rank']?min(100,max(0,85+($targets['rank']-$inputs['rank'])*10)):null],
            ['Vereinsbudget stabilisieren', $inputs['budget']>=$targets['budget']?100:35],
            [$targets['youth'].' Nachwuchsspieler einsetzen',$inputs['youth']===null?null:min(100,round(100*$inputs['youth']/$targets['youth']))],
            ['Fanbindung verbessern',$targets['binding']===null || $inputs['binding']===null?null:min(100,round(100*$inputs['binding']/max(1,$targets['binding'])))],
            ['Trainingsgelände ausbauen',min(100,round(100*$inputs['training']/max(1,$targets['training'])))],
        ];
        if (!$inputs['played']) $scores=array_map(static fn($item)=>[$item[0],null],$scores);
        $sum=$weight=0;
        foreach ($scores as $index=>$row) {
            if ($row[1]===null) continue;
            $sum+=$rawWeights[$index]*$row[1];
            $weight+=$rawWeights[$index];
        }
        $evaluation=$weight?round($sum/$weight):null;
        return compact('label','weights','scores','evaluation');
    }

    public static function member(int $club,string $role,string $philosophy): array {
        $profiles=[
            'president'=>[['Mara Seefeld',4],['Fabian Auen',1],['Alina Branden',4],['Gregor Hohenrain',1]],
            'sport'=>[['Clara Weidenau',2],['Ruben Lindkamp',3],['Milena Finkenrode',2],['Adrian Neuenfels',3]],
            'finance'=>[['Theresa Nordhain',6],['Gregor Sandfeld',5],['Eva Kesselring',6],['Matthias Ufermann',5]],
        ];
        $pool=$profiles[$role];
        return $pool[crc32("$club/$role/$philosophy")%count($pool)];
    }

    public static function takeOver(DbConnection $db,int $club,int $manager): void {
        if (!ClubManagementService::ready($db)) return;
        ClubManagementService::query($db,'INSERT INTO club_board_manager (club_id,user_id,took_over)
            VALUES (?,?,?) ON DUPLICATE KEY UPDATE took_over=IF(user_id<>VALUES(user_id),VALUES(took_over),took_over),user_id=VALUES(user_id)',
            [$club,$manager,getNowAsTimestamp()]);
    }

    public static function protected(DbConnection $db,int $club,int $manager): bool {
        if (!ClubManagementService::ready($db)) return false;
        $row=ClubManagementService::query($db,'SELECT took_over FROM club_board_manager WHERE club_id=? AND user_id=?',[$club,$manager]);
        $days=max(0,min(90,(int)getConfig('club_board_protection_days',14)));
        return $row && getNowAsTimestamp()-(int)$row[0]['took_over']<$days*86400;
    }
}
