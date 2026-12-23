<?php
return static function (DbConnection $db): void {
    global $conf;
    $missing = array_diff_key(RmdInstallationDefaults::settings(), $conf);
    if ($missing) {
        ConfigFileWriter::getInstance($conf)->saveSettings($missing);
        $conf += $missing;
    }
    $settings = RmdSpotlightService::query($db,"SELECT content FROM public_site_settings WHERE section='home'")[0] ?? null;
    if (!$settings) return; // A missing override already uses the defaults from disk.
    $home = json_decode($settings['content'], true, 512, JSON_THROW_ON_ERROR);
    $oldOrder = ['hero','project','stats','clubs','news','features','world','roadmap','faq','community'];
    if (($home['modules'] ?? []) !== $oldOrder) return;
    $defaults = require BASE_FOLDER.'/content/public-website-defaults.php';
    $home['modules'] = $defaults['home']['modules'];
    RmdSpotlightService::query($db,"UPDATE public_site_settings SET content=? WHERE section='home' AND BINARY content=BINARY ?",
        [json_encode($home, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $settings['content']]);
};
