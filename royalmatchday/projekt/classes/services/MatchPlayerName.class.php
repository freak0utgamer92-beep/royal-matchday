<?php
final class MatchPlayerName {
    public static function clean($name) {
        $name=preg_replace('/\s+[-–—]\s*$/u','',trim((string)$name));
        return $name!==''?$name:'Spielername nicht hinterlegt';
    }
}
