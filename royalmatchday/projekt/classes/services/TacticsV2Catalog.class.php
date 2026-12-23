<?php
/** Canonical vocabulary for validation, UI and physical decisions. */
final class TacticsV2Catalog {
    public static function get(): array {
        static $catalog;
        return $catalog ??= json_decode(file_get_contents(dirname(__DIR__, 2).'/config/tactics-v2.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    public static function roles(string $position): array {
        return array_filter(self::get()['roles'], static fn($role) => in_array($position, $role['positions'], true));
    }

    public static function instructions(string $position): array {
        return array_filter(self::get()['instructions'], static fn($item) =>
            (!isset($item['positions']) || in_array($position, $item['positions'], true))
            && !in_array($position, $item['exclude'] ?? array(), true));
    }

    public static function normalize($input): ?array {
        if ($input === null || $input === '') return null;
        if (is_string($input)) {
            if (strlen($input) > 65535) throw new ApplicationValidationException('Der Taktikplan ist zu groß.');
            try { $input = json_decode($input, true, 32, JSON_THROW_ON_ERROR); }
            catch (JsonException $e) { throw new ApplicationValidationException('Der Taktikplan ist ungültig.'); }
        }
        if (!is_array($input) || ($input['version'] ?? null) !== 1) throw new ApplicationValidationException('Unbekannte Taktikversion.');
        if(isset($input['enabled']) && !is_bool($input['enabled']))throw new ApplicationValidationException('Ungültiger Aktivierungsstatus.');
        $catalog = self::get();
        foreach(array('slots','plans','team') as $part) {
            if(isset($input[$part]) && !is_array($input[$part])) throw new ApplicationValidationException('Ungültiger Taktikbereich.');
        }
        if(isset($input['plans']) && !array_is_list($input['plans']))throw new ApplicationValidationException('Matchpläne müssen als Liste gespeichert werden.');
        if(isset($input['name']) && !is_string($input['name']))throw new ApplicationValidationException('Ungültiger Taktikname.');
        $team = self::team($input['team'] ?? array(), true);
        $slots = array();
        foreach ($input['slots'] ?? array() as $key => $slot) {
            if (!is_array($slot) || !ctype_digit((string)$key) || (int)$key < 1 || (int)$key > 11) throw new ApplicationValidationException('Ungültiger Aufstellungsplatz.');
            foreach(array('position','role','duty') as $field)if(!is_string($slot[$field]??null))throw new ApplicationValidationException('Ungültige Positionsrolle.');
            if(isset($slot['player_id']) && (filter_var($slot['player_id'],FILTER_VALIDATE_INT)===false || (int)$slot['player_id']<0))throw new ApplicationValidationException('Ungültige Spielerkennung.');
            $position = explode('.', (string)($slot['position'] ?? ''))[0];
            $roles = self::roles($position);
            $role = (string)($slot['role'] ?? '');
            $duty = (string)($slot['duty'] ?? '');
            if (!isset($roles[$role]) || !in_array($duty, $roles[$role]['duties'], true)) throw new ApplicationValidationException('Rolle und Aufgabe passen nicht zur Position.');
            $instructions = array();
            if(isset($slot['instructions']) && !is_array($slot['instructions']))throw new ApplicationValidationException('Ungültige Spieleranweisungen.');
            $allowed = self::instructions($position);
            foreach ($slot['instructions'] ?? array() as $type => $value) {
                if (!is_string($value) || !isset($allowed[$type]['values'][$value])) throw new ApplicationValidationException('Diese Spieleranweisung ist für die Position ungültig.');
                $instructions[$type] = $value;
            }
            $slots[(int)$key] = array('player_id'=>max(0,(int)($slot['player_id'] ?? 0)), 'position'=>$position, 'role'=>$role, 'duty'=>$duty, 'instructions'=>$instructions);
        }
        $plans = array();
        if (count($input['plans'] ?? array()) > 8) throw new ApplicationValidationException('Es sind höchstens acht Matchpläne möglich.');
        foreach ($input['plans'] ?? array() as $index => $plan) {
            if(!is_array($plan) || !is_array($plan['changes']??array()) || !is_array($plan['duties']??array()))throw new ApplicationValidationException('Ungültiger Matchplan.');
            $minute = filter_var($plan['minute'] ?? 0, FILTER_VALIDATE_INT);
            $condition = $plan['condition'] ?? 'any';
            $priority = filter_var($plan['priority'] ?? 0, FILTER_VALIDATE_INT);
            if ($minute === false || $minute < 0 || $minute > 120 || $priority === false || $priority < 0 || $priority > 99
                || !in_array($condition, array('any','leading','trailing','draw','own_red','opponent_red'), true)) throw new ApplicationValidationException('Ungültige Matchplan-Bedingung.');
            $changes = self::team($plan['changes'] ?? array(), false);
            $duties = $plan['duties'] ?? array();
            foreach ($duties as $slot => $duty) {
                if (!isset($slots[$slot]) || !in_array($duty, $catalog['roles'][$slots[$slot]['role']]['duties'], true)) throw new ApplicationValidationException('Ungültige Matchplan-Aufgabe.');
            }
            if (!$changes && !$duties) throw new ApplicationValidationException('Ein Matchplan benötigt eine Änderung.');
            $plans[] = array('id'=>$index+1,'minute'=>$minute,'condition'=>$condition,'priority'=>$priority,'changes'=>$changes,'duties'=>$duties);
        }
        return array('version'=>1,'enabled'=>!empty($input['enabled']),'name'=>mb_substr(trim((string)($input['name'] ?? '')),0,80),'team'=>$team,'slots'=>$slots,'plans'=>$plans);
    }

    private static function team(array $input, bool $defaults): array {
        $output = array();
        foreach (self::get()['team'] as $key => $item) {
            if (!$defaults && !array_key_exists($key,$input)) continue;
            $value = $input[$key] ?? $item['default'];
            if (!is_string($value) || !isset($item['values'][$value])) throw new ApplicationValidationException('Ungültige Einstellung für '.$item['label'].'.');
            $output[$key] = $value;
        }
        if (array_diff_key($input,self::get()['team'])) throw new ApplicationValidationException('Unbekannte Mannschaftsanweisung.');
        return $output;
    }

    public static function behaviorChanged($old, $new): bool {
        $old=self::normalize($old);$new=self::normalize($new);
        if(empty($old['enabled']) && empty($new['enabled']))return false;
        unset($old['name'],$new['name']);
        return $old!=$new;
    }

    public static function encode($value): ?string {
        $value = self::normalize($value);
        return $value === null ? null : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
