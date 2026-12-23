<?php
/** Validates the existing formation contract before the controller writes any data. */
class FormationWorkspaceValidationService {
    private static function fail($message) {
        throw new ApplicationValidationException($message);
    }

    public static function validate(array $parameters) {
        $preset = TacticalSystemService::canonicalPresetId((string) ($parameters['formation_preset'] ?? ''));
        $setup = trim((string) ($parameters['setup'] ?? ''));
        if (!preg_match('/^\d+(?:-\d+){4,5}$/', $setup) || array_sum(array_map('intval', explode('-', $setup))) !== 10) self::fail('Die Formation muss genau zehn Feldspieler enthalten.');
        if ($preset !== '') {
            if (!TacticalSystemService::isValidPreset($preset)) self::fail('Die gewählte Formation ist ungültig.');
            if ($setup !== TacticalSystemService::setupForPreset($preset)) self::fail('Formation und Positionsstruktur stimmen nicht überein. Bitte neu laden.');
            $expected = TacticalSystemService::getSlotPositionCodesForPreset($preset);
            $actual = array();
            for ($n = 1; $n <= 11; $n++) {
                $code = explode('.', (string) ($parameters['player'.$n.'_pos'] ?? ''))[0];
                $actual[] = strtr($code, array('LA'=>'LS','RA'=>'RS'));
            }
            $expected = array_map(function($code){return strtr($code, array('LA'=>'LS','RA'=>'RS'));}, $expected);
            sort($actual); sort($expected);
            if ($actual !== $expected) self::fail('Die besetzten Positionen passen nicht zur gewählten Formation.');
        }
        $starters = array(); $bench = array();
        for ($n = 1; $n <= 11; $n++) if ((int) ($parameters['player'.$n] ?? 0) > 0) $starters[(int) $parameters['player'.$n]] = true;
        for ($n = 1; $n <= 9; $n++) if ((int) ($parameters['bench'.$n] ?? 0) > 0) $bench[(int) $parameters['bench'.$n]] = true;
        for ($n = 1; $n <= 5; $n++) {
            $out = (int) ($parameters['sub'.$n.'_out'] ?? 0);
            $in = (int) ($parameters['sub'.$n.'_in'] ?? 0);
            $minute = (int) ($parameters['sub'.$n.'_minute'] ?? 0);
            if (($out || $in || $minute) && (!$out || !$in || $minute < 2 || $minute > 90)) self::fail('Wechsel '.$n.' ist unvollständig oder hat eine ungültige Minute (2–90).');
            if ($in && !isset($bench[$in]) && !isset($starters[$in])) self::fail('Wechsel '.$n.': Der Einwechselspieler gehört nicht zur Ersatzbank.');
            $condition = (string) ($parameters['sub'.$n.'_condition'] ?? '');
            if (!in_array($condition, array('', 'Tie', 'Leading', 'Deficit'), true)) self::fail('Wechsel '.$n.' hat eine ungültige Bedingung.');
            $position = explode('.', (string) ($parameters['sub'.$n.'_position'] ?? ''))[0];
            if (!in_array($position, array('', 'T','LV','IV','RV','DM','LM','ZM','OM','RM','LS','MS','RS','LA','RA'), true)) self::fail('Wechsel '.$n.' hat eine ungültige Positionsanweisung.');
            if (($condition !== '' || $position !== '') && (!$out || !$in || !$minute)) self::fail('Wechsel '.$n.' ist noch nicht vollständig ausgefüllt.');
        }
    }
}
