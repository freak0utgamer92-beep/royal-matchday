<?php

return static function (DbConnection $db): void {
    if (!ClubCultureService::ready($db)) throw new RuntimeException('Bitte zuerst die Migration 202611280005 für Fankultur anwenden.');
    $after=0;
    do {
        $rows=FanCenterService::query($db,"SELECT F.id,F.club_id,F.name,F.location,F.culture_focus,V.name team_name
            FROM fanclub F JOIN verein V ON V.id=F.club_id
            WHERE F.culture_origin='generated' AND F.id>? ORDER BY F.id LIMIT 250",[$after]);
        foreach ($rows as $row) {
            $after=(int)$row['id'];
            $old=mb_substr($row['team_name'],0,42).' Fans '.mb_substr($row['location'],0,24);
            if (!preg_match('/^'.preg_quote($old,'/').'(?: [0-9]{6})?$/uD',$row['name'])) continue;
            $name=ClubCultureService::fanclubName($db,(int)$row['club_id'],$row['team_name'],$row['location'],$row['culture_focus'],$after);
            FanCenterService::query($db,"UPDATE fanclub SET name=? WHERE id=? AND culture_origin='generated' AND BINARY name=?",
                [$name,$after,$row['name']]);
        }
    } while (count($rows)===250);
};
