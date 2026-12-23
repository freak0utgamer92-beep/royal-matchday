<?php

final class InitialRatingProtection {
    public static function reason(array $row,array $state): ?string {
        if (!empty($state['career_baseline'])) return 'Reguläre RMD-Karriere begonnen';
        $metadata=AttributeGenerationService::metadata($row);
        if (in_array('Entwickelt',$metadata['origins']??[],true) || !empty($state['fm_performance']['change'])) {
            return 'Nachgewiesene Attribut- oder Potenzialentwicklung';
        }
        foreach ($state['official_history']??[] as $entry) {
            if (self::hasCredits($entry['deltas']??[])) return 'Nachgewiesene Änderungen im Entwicklungsprotokoll';
        }
        foreach ($state['evolution_seasons']??[] as $season) {
            $start=$season['start']??null;
            if (is_numeric($start)) {
                foreach ([$season['current']??null,...array_values($season['months']??[])] as $strength) {
                    if (is_numeric($strength) && (float)$start!==(float)$strength) return 'Nachgewiesene Stärkeentwicklung im Saisonverlauf';
                }
            }
            foreach ($season['attributes']??[] as $pair) {
                if (isset($pair[0],$pair[1]) && (int)$pair[0]!==(int)$pair[1]) return 'Nachgewiesene Attributentwicklung im Saisonverlauf';
            }
        }
        foreach ($state['pending_potential']['values']??[] as $column=>$value) {
            if (is_numeric($value) && (float)$value!==(float)($row[$column]??0)) return 'Ausstehende Änderung des Entwicklungspotenzials';
        }
        if (self::hasCredits($state['remainders']??[])
            || self::hasCredits($state['match_credits_by_time']??[])
            || self::hasCredits($state['pending_match_credits']??[])
            || self::hasCredits(array_column($state['pending_age_credits']??[],'credits'))
            || !empty($state['fm_performance']['minutes'])) {
            return 'Offene Entwicklungsfortschritte · einmalige Neufestlegung erforderlich';
        }
        return null;
    }

    public static function resetProfile(array $row,array $state): array {
        $metadata=$state['attribute_generation']??[];
        foreach (array_keys($metadata['values']??[]) as $column) {
            if (($metadata['origins'][$column]??'')==='Manuell' || in_array($column,$metadata['locks']??[],true)) continue;
            unset($metadata['values'][$column]);
        }
        foreach ($metadata['origins']??[] as $column=>$origin) {
            if ($origin==='Entwickelt') $metadata['origins'][$column]='Bestand';
        }
        if ($metadata) $state['attribute_generation']=$metadata;
        $row[GamePlayerDevelopmentService::STATE]=json_encode($state,JSON_THROW_ON_ERROR);
        return $row;
    }

    public static function updateBaseline(array $state,float $strength): array {
        unset($state['pending_potential']);
        if (empty($state['evolution_seasons'])) return $state;
        // Keep completed seasons and event statistics.
        foreach ($state['evolution_seasons'] as &$season) {
            if (!empty($season['archived_at'])) continue;
            $season['start']=$season['current']=$strength;
            if (isset($season['months'])) $season['months']=array_fill_keys(array_keys($season['months']),$strength);
        }
        unset($season);
        return $state;
    }

    private static function hasCredits(array $values): bool {
        foreach ($values as $value) {
            if (is_array($value)?self::hasCredits($value):(is_numeric($value) && (float)$value!=0.0)) return true;
        }
        return false;
    }
}
