<?php

final class FmtvAwardCriteria {
    public static function forScene(string $code,string $mode,?array $rule,bool $demo=false): array {
        $summary=match($mode) {
            'jury'=>'Die Jury bildet eine Rangfolge. Je Stimmzettel erhält Platz eins 15, Platz zwei 12 und Platz drei 10 Punkte.',
            'community'=>$rule && isset(RmdRatedLeagueVoting::CATEGORIES[$code])
                ? 'Stimmberechtigte wählen bis zu drei Nominierte. Die Plätze zählen 5, 3 und 1 Punkt.'
                : 'Stimmberechtigte stimmen über die nominierten Kandidaten ab.',
            'eleven'=>'Die Elf wird nach Leistung und passenden Positionen für die gewählte Formation besetzt.',
            default=>'Die Auszeichnung wird anhand der Saisonleistung vergeben.',
        };
        $description=match($code) {
            'liga_meister'=>'Die gespeicherte Abschlusstabelle entscheidet.',
            'liga_fairplay'=>'Die wenigsten Disziplinarpunkte pro Spiel entscheiden. Rot zählt dreifach, Gelb einfach.',
            'weltelf_v2','liga_elf_v2'=>'',
            default=> (string)($rule['status']??''),
        };
        // A previous season can use the legacy method even when today's rules are configured differently.
        if (!$rule && $mode==='auto' && $description==='') {
            $description=HallOfFameService::getAwardDefinitions()[$code]['description']??'';
        }
        $weights=$rule['weights']??[];
        arsort($weights);
        $criteria=[];
        foreach ($weights as $key=>$weight) {
            if ($weight>0 && isset(RmdAwardCatalogue::CRITERIA[$key])) {
                $criteria[]=['label'=>RmdAwardCatalogue::CRITERIA[$key],'weight'=>(int)$weight];
            }
        }
        if ($mode==='jury' && !$rule) {
            $description=match($code) {
                'puskas'=>'Bewertet werden belegte Torszenen. Die Torbewertung fließt stärker ein als die Jurywertung.',
                'cruyff_trainer_v2'=>'Die sportliche Wertung berücksichtigt die Punktequote und Erfolge in Pokalspielen und Finals.',
                default=>'Die Jury berücksichtigt unter anderem Leistung, Durchschnittsnote und Saisonverlauf.',
            };
        }
        if ($demo) $summary='Reguläre Vergabe: '.$summary;
        if ($criteria && $description==='Positionsindex') $description='';
        return ['summary'=>$summary,'description'=>$description,'weights'=>$criteria,'demo'=>$demo,
            'min_minutes'=>(int)($rule['minutes']??0),'max_age'=>(int)($rule['max_age']??0)];
    }
}
