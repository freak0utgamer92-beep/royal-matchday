<?php
/** Read module defaults from the files that register the application modules. */
final class RmdInstallationDefaults {
    public static function settings(): array {
        $defaults = [];
        foreach (glob(BASE_FOLDER.'/modules/*/module.xml') ?: [] as $file) {
            $module = simplexml_load_file($file, SimpleXMLElement::class, LIBXML_NONET);
            if ($module === false) throw new RuntimeException('Ungültige Moduldefinition: '.basename(dirname($file)));
            foreach ($module->xpath('/module/settings/setting[@default]') ?: [] as $setting) {
                $key = (string)$setting['id'];
                if (preg_match('/^[a-zA-Z0-9_]+$/D',$key)) $defaults[$key] ??= (string)$setting['default'];
            }
        }
        return $defaults;
    }
}
