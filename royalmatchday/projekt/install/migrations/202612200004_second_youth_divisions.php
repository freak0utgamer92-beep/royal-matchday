<?php

return static function (DbConnection $db): void {
    if (!RmdYouthCompetitionPlan::integrityReady($db)) {
        throw new DomainException('Bitte zuerst die Migration 202612120011 für die Jugendzuordnung anwenden.');
    }
    $q=static fn(string $sql,array $args=[])=>RmdSpotlightService::query($db,$sql,$args);
    $profiles=array_column(RmdYouthCompetitionPlan::profiles(),null,'code');
    TrainingCenterService::atomic($db,static function()use($db,$q,$profiles) {
        foreach (['U19-CH1'=>'U19-CH2','U19-SL'=>'U19-T1L'] as $firstCode=>$secondCode) {
            $profile=$profiles[$secondCode];
            $nation=$profile['land'];
            RmdYouthCompetitionPlan::lockNation($db,$nation);
            $first=$q('SELECT * FROM youth_league WHERE rmd_code=?',[$firstCode])[0]??null;
            if (!$first) throw new DomainException($nation.' · Die erste U19-Liga fehlt.');

            $second=$q('SELECT * FROM youth_league WHERE rmd_code=?',[$secondCode])[0]??null;
            if (!$second) {
                $existing=$q('SELECT * FROM youth_league WHERE land=? AND level=2 ORDER BY id',[$nation]);
                if (count($existing)>1 || !empty($existing[0]['rmd_code'])) {
                    throw new DomainException($nation.' · Die vorhandene zweite U19-Liga ist nicht eindeutig.');
                }
                if ($existing) {
                    $second=$existing[0];
                    $q('UPDATE youth_league SET rmd_code=?,rmd_capacity=COALESCE(rmd_capacity,?),
                        promote_up_count=IF(promote_up_count>0,promote_up_count,?) WHERE id=?',
                        [$secondCode,$profile['capacity'],$profile['up'],(int)$second['id']]);
                } else {
                    $q('INSERT INTO youth_league
                        (land,name,level,sort_order,rmd_code,rmd_capacity,promote_up_count,relegate_down_count)
                        VALUES (?,?,2,2,?,?,?,0)',
                        [$nation,$profile['name'],$secondCode,$profile['capacity'],$profile['up']]);
                    $second=['id'=>(int)$db->getLastInsertedId()];
                }
            }

            $firstId=(int)$first['id'];
            $secondId=(int)$second['id'];
            $down=(int)$first['relegate_down_count'] ?: $profiles[$firstCode]['down'];
            $up=(int)($second['promote_up_count']??0) ?: $profile['up'];
            $size=(int)$first['rmd_capacity'] ?: $profiles[$firstCode]['capacity'];
            $q('UPDATE youth_league SET relegate_down_count=? WHERE id=? AND relegate_down_count=0',[$down,$firstId]);
            $q("INSERT INTO youth_tabelle_markierung(youth_league_id,bezeichnung,farbe,platz_von,platz_bis)
                SELECT ?,'Abstieg','#EF4444',?,? WHERE NOT EXISTS (
                    SELECT 1 FROM youth_tabelle_markierung WHERE youth_league_id=? AND bezeichnung='Abstieg')",
                [$firstId,max(1,$size-$down+1),$size,$firstId]);
            $q("INSERT INTO youth_tabelle_markierung(youth_league_id,bezeichnung,farbe,platz_von,platz_bis)
                SELECT ?,'Aufstieg','#22C55E',1,? WHERE NOT EXISTS (
                    SELECT 1 FROM youth_tabelle_markierung WHERE youth_league_id=? AND bezeichnung='Aufstieg')",
                [$secondId,$up,$secondId]);
        }
    });
};
