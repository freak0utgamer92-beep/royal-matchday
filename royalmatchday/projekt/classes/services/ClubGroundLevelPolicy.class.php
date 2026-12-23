<?php
/** Blueprint FM: gameplay progression is independent from original building artwork. */
final class ClubGroundLevelPolicy {
    public const DEFAULT_THRESHOLDS = array(
        5000000 => 1, 25000000 => 2, 75000000 => 3,
        200000000 => 4, 500000000 => 5, 750000000 => 6
    );

    /** Values are euros, not cents. All thresholds are editable by administrators. */
    public static function suggest($marketValue, array $thresholds = array()): ?int {
        if ($marketValue === null || !is_numeric($marketValue) || (float)$marketValue < 0) return null;
        if (!$thresholds) $thresholds = self::DEFAULT_THRESHOLDS;
        $validated = array();
        foreach ($thresholds as $minimum => $level) {
            if (!is_numeric($minimum) || (float)$minimum < 0 || !is_numeric($level) || (int)$level < 0 || (int)$level > 6) {
                throw new InvalidArgumentException('Ungültige Marktwert-Stufengrenze.');
            }
            $validated[(int)$minimum] = (int)$level;
        }
        ksort($validated, SORT_NUMERIC);
        $result = 0;
        foreach ($validated as $minimum => $level) {
            if ((float)$marketValue < $minimum) break;
            $result = $level;
        }
        return $result;
    }

    /** Explicit admin settings take priority over the market-value suggestion. */
    public static function effective($marketValue, $adminOverride = null, array $thresholds = array()): ?int {
        if ($adminOverride !== null && $adminOverride !== '') {
            if (!is_numeric($adminOverride) || (int)$adminOverride < 0 || (int)$adminOverride > 6) {
                throw new InvalidArgumentException('Gebäudestufe muss zwischen 0 und 6 liegen.');
            }
            return (int)$adminOverride;
        }
        return self::suggest($marketValue, $thresholds);
    }

    /** Never derive an asset ID, facade, dimensions or position from a level. */
    public static function visualIdentity(array $building): array {
        return array_intersect_key($building, array_flip(array('asset_id','original_asset_id','architecture_style','x','y','width','height','rotation')));
    }
}
