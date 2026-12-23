<?php
/** A rendering scope may not consume gameplay randomness, including future code. */
final class EditorialExecution {
    private static $depth = 0;
    public static function active() { return self::$depth > 0; }
    public static function run(callable $render) {
        self::$depth++;
        try { return $render(); } finally { self::$depth--; }
    }
}
