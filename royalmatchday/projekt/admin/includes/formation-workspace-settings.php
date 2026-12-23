<?php
/** Uses the settings hub's existing multiple-selection serializer (comma separated values). */
function formationWorkspaceSettingsField($label, $value) {
    $selected = array_filter(array_map('trim', explode(',', (string) $value)));
    $esc = function($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); };
    $html = '<label for="formation_ui_formations">'.$esc($label).'</label>';
    $html .= '<select class="form-select" id="formation_ui_formations" name="formation_ui_formations" multiple size="9" aria-describedby="formation-ui-formations-help">';
    foreach (TacticalSystemService::getPresetIds() as $id) {
        $html .= '<option value="'.$esc($id).'"'.(in_array($id, $selected, true) ? ' selected' : '').'>'.$esc(TacticalSystemService::getPresetLabel($id)).'</option>';
    }
    return $html.'</select><p id="formation-ui-formations-help" class="form-text">Keine Auswahl: alle Formationen anbieten. Mehrere Systeme können gemeinsam ausgewählt werden. Gespeicherte Aufstellungen bleiben weiterhin ladbar.</p>';
}
