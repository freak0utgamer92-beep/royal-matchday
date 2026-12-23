<?php
/** Presents the match engine's canonical slots, without duplicating formation rules in Twig. */
class FormationWorkspaceService {
    public static function getSlots($preset) {
        if (!$preset || !TacticalSystemService::isValidPreset($preset)) return array();
        $codes = TacticalSystemService::getSlotPositionCodesForPreset($preset);
        $counts = array_count_values($codes);
        $seen = array(); $slots = array();
        foreach ($codes as $base) {
            $index = $seen[$base] ?? 0; $seen[$base] = $index + 1;
            $suffixes = $counts[$base] === 2 ? array('leftPos','rightPos') : ($counts[$base] === 3 ? array('leftWing','centre','rightWing') : array('leftOuterPos','leftPos','rightPos','rightOuterPos','innerPos','extraPos'));
            $code = $base . ($counts[$base] > 1 ? '.' . $suffixes[$index] : '');
            $group = $base === 'T' ? 'goaly' : (in_array($base, array('LV','IV','RV'), true) ? 'defense' : (in_array($base, array('LS','MS','RS'), true) ? 'striker' : 'midfield'));
            $slots[] = array('base'=>$base, 'code'=>$code, 'group'=>$group);
        }
        return $slots;
    }
}
