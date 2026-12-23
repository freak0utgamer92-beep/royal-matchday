<?php

/**
 * MatchCommentaryBulkImportService - Imports text files into V2 system
 * 
 * Reads .txt files from folders and converts them to commentary templates
 */
class MatchCommentaryBulkImportService {
    const TABLE = 'match_commentary_templates';
    
    /**
     * Import all text files from folders
     */
    public static function importFromFolders(DbConnection $db) {
        self::_ensureTable($db);

        $folders = array(
            BASE_FOLDER . '/import_texts/fertig',
            BASE_FOLDER . '/import_texts/liveticker_texte'
        );
        
        $totalImported = 0;
        
        foreach ($folders as $folder) {
            if (!is_dir($folder)) {
                continue;
            }
            
            $files = glob($folder . '/*.txt');
            foreach ($files as $file) {
                $imported = self::importFile($db, $file);
                $totalImported += $imported;
            }
        }
        
        return $totalImported;
    }

    private static function _ensureTable(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
        if (class_exists('MatchCommentaryTemplateService')) {
            MatchCommentaryTemplateService::ensureAdminSchema($db);
            return;
        }
        @$db->connection->query("CREATE TABLE IF NOT EXISTS `" . self::TABLE . "` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `action_type` VARCHAR(120) NOT NULL,
            `module_type` VARCHAR(50) NOT NULL DEFAULT 'action',
            `text` TEXT NOT NULL,
            `length_type` VARCHAR(20) DEFAULT 'medium',
            `intensity` VARCHAR(30) DEFAULT 'normal',
            `phase` VARCHAR(30) DEFAULT 'any',
            `zone` VARCHAR(20) DEFAULT 'any',
            `side` VARCHAR(20) DEFAULT 'any',
            `weather` VARCHAR(30) DEFAULT 'any',
            `playstyle` VARCHAR(80) DEFAULT 'any',
            `tactic_tag` VARCHAR(80) DEFAULT 'any',
            `attribute_tag` VARCHAR(80) DEFAULT 'any',
            `match_context` VARCHAR(80) DEFAULT 'any',
            `result_type` VARCHAR(50) DEFAULT 'any',
            `min_danger_score` INT DEFAULT 0,
            `min_importance` INT DEFAULT 0,
            `min_importance_score` INT DEFAULT 0,
            `rarity` VARCHAR(30) DEFAULT 'common',
            `weight` INT DEFAULT 100,
            `cooldown_group` VARCHAR(100) NULL,
            `cooldown_matches` INT DEFAULT 0,
            `sort_order` INT DEFAULT 0,
            `is_active` TINYINT(1) DEFAULT 1,
            `created_at` INT DEFAULT 0,
            `updated_at` INT DEFAULT 0,
            KEY `idx_commentary_action` (`action_type`),
            KEY `idx_commentary_module` (`module_type`),
            KEY `idx_commentary_active` (`is_active`)
        ) DEFAULT CHARSET=utf8mb4");
    }
    
    /**
     * Import a single text file
     */
    private static function importFile(DbConnection $db, $filePath) {
        $content = file_get_contents($filePath);
        if ($content === false) {
            return 0;
        }
        
        $lines = explode("\n", $content);
        $fileName = basename($filePath, '.txt');
        
        // Map filename to action type
        $actionType = self::_mapFilenameToActionType($fileName);
        $moduleType = self::_mapFilenameToModuleType($fileName);
        $intensity = self::_mapFilenameToIntensity($fileName);
        $rarity = self::_mapFilenameToRarity($fileName);
        
        $imported = 0;
        
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line)) {
                continue;
            }
            
            // Check if template already exists
            $existing = $db->querySelect('id', self::TABLE, 
                "action_type = '%s' AND text = '%s'", 
                array($actionType, $line), 1);
            $row = $existing->fetch_array();
            $existing->free();
            
            if (!$row) {
                $template = array(
                    'action_type' => $actionType,
                    'module_type' => $moduleType,
                    'text' => $line,
                    'length_type' => self::_estimateLength($line),
                    'intensity' => $intensity,
                    'phase' => 'any',
                    'zone' => 'any',
                    'side' => 'any',
                    'weather' => 'any',
                    'playstyle' => 'any',
                    'tactic_tag' => 'any',
                    'attribute_tag' => 'any',
                    'match_context' => 'any',
                    'result_type' => self::_mapResultType($actionType),
                    'min_danger_score' => 0,
                    'min_importance' => self::_mapImportanceScore($actionType),
                    'min_importance_score' => self::_mapImportanceScore($actionType),
                    'rarity' => $rarity,
                    'weight' => 100,
                    'cooldown_group' => self::_mapCooldownGroup($actionType),
                    'cooldown_matches' => 0,
                    'is_active' => 1,
                    'created_at' => time(),
                    'updated_at' => time()
                );
                
                $db->queryInsert($template, self::TABLE);
                $imported++;
            }
        }
        
        return $imported;
    }
    
    /**
     * Map filename to action type
     */
    private static function _mapFilenameToActionType($fileName) {
        // Alle Importwege müssen dieselben Aktionsschlüssel verwenden. Die
        // historische Tabelle darunter enthält mehrere alte Bezeichnungen
        // (z. B. Elfmeter_getroffen und Tor_nach_Einwurf), die der Simulator
        // niemals auslöst. Der zentrale Resolver kennt die redaktionellen
        // Dateinamen und liefert die tatsächlich verwendeten Schlüssel.
        if (class_exists('LivetickerImportService')) {
            $canonical = LivetickerImportService::filenameToAktion($fileName);
            if ($canonical !== '') {
                return $canonical;
            }
        }
        $mapping = array(
            'Zweikampf verloren 50 Texte' => 'Zweikampf_verloren',
            'Zweikampf gewonnen 50 Texte' => 'Zweikampf_gewonnen',
            'Tor 100 Texte' => 'Tor',
            'Tor  Konter 50 Texte' => 'Tor_konter',
            'Tor  Abwehrfehler 75 Texte' => 'Tor_abwehrfehler',
            'Tor  Torwartfehler 75 Texte' => 'Tor_torwartfehler',
            'Tor aus der eigenen Hälfte 5 Texte' => 'Tor_eigene_hälfte',
            'Tor aus Distanz haltbar 50 Texte' => 'Tor_distanz_haltbar',
            'Tor aus Distanz unhaltbar 50 Texte' => 'Tor_distanz_unhaltbar',
            'Tor mit No Look, Vollspann etc nach Vorlage 75 Texte' => 'Tor_mit_vorlage_spezial',
            'Tor Elfmeter nach VAR 50 Tore' => 'Tor_elfmeter_var',
            'Tor Elfmeter nach Vorteil abpfiff 50 Texte' => 'Tor_elfmeter_vorteil',
            'Tor Freistoß nach Vorteil abpfiff 50 Texte' => 'Tor_freistoss_vorteil',
            'Gelbe Karte 50 Texte' => 'Karte_gelb',
            'Gelb Rot 50 Texte' => 'Karte_gelb_rot',
            'Gelb Rot nach Meckern 50 Texte' => 'Karte_gelb_rot_meckern',
            'Gelb Rot nach Rudelbildung 50 Texte' => 'Karte_gelb_rot_rudel',
            'Gelb nach Ballwegschießen 50 Texte' => 'Karte_gelb_ballweg',
            'Gelb nach Meckern 50 Texte' => 'Karte_gelb_meckern',
            'Gelb nach Rudelbildung 50 Texte' => 'Karte_gelb_rudel',
            'Gelb nach taktischem Foul oder falscher Abstand 50 Texte' => 'Karte_gelb_taktik',
            'Rote Karte 50 Texte' => 'Karte_rot',
            'Rote Karte Tätlichkeit 50 Texte' => 'Karte_rot_taetlichkeit',
            'Rote Karte nach VAR 50 Texte' => 'Karte_rot_var',
            'Rot nach Beleidigung 50 Texte' => 'Karte_rot_beleidigung',
            'Rot nach Tätlichkeit extrem 50 Texte' => 'Karte_rot_taetlichkeit_extrem',
            'Torschuss auf das Tor 50 Texte' => 'Torschuss_auf_Tor',
            'Torschuss auf das Tor aber auf der Linie geklärt 60 Texte' => 'Torschuss_auf_Tor_geklärt',
            'Torschuss aufs Tor Torlinientechnik kein Tor 25 Texte' => 'Torschuss_torlinie_kein_Tor',
            'Torschuss aufs Tor aber geblockt oder Aluminium 50 Texte' => 'Torschuss_geblockt_Aluminium',
            'Torschuss daneben nach Abpraller 50 Texte' => 'Torschuss_daneben_Abpraller',
            'Torschuss daneben nach Elfmeter spezieller Anlauf 50 Texte' => 'Torschuss_daneben_Elfmeter',
            'Torschuss daneben nach Trick 50 Texte' => 'Torschuss_daneben_Trick',
            'Torschuss daneben nach no Look, Anges 50 Texte' => 'Torschuss_daneben_nolook',
            'Torschuss neben das Tor 50 Texte' => 'Torschuss_daneben',
            'Torschuss neben das Tor nach Fehler TW oder AW 50 Texte' => 'Torschuss_daneben_Fehler',
            'Pass daneben 75 Texte' => 'Pass_daneben',
            'Pass daneben nach Dribbling, langer Ball oder Kombi 75 Texte' => 'Pass_daneben_kombi',
            'Pass daneben nach Trick 50 Texte' => 'Pass_daneben_trick',
            'Ecke kein Tor 75 Texte' => 'Ecke_kein_Tor',
            'Elfmeter getroffen 50 Texte' => 'Elfmeter_erfolg',
            'Elfmeter verschossen 50 Texte' => 'Elfmeter_verschossen',
            'Freistoß daneben 75 Texte' => 'Freistoss_daneben',
            'Freistoß daneben Torwart hält 50 Texte' => 'Freistoss_daneben_TW_haelt',
            'Freistoß daneben in die Mauer 50 Texte' => 'Freistoss_daneben_Mauer',
            'Freistoß treffer 75 Texte' => 'Freistoss_treffer',
            'Verletzung 75 Texte' => 'Verletzung',
            'Auswechslung 50 Texte' => 'Auswechslung',
            'Kein Tor Elfmeter nach Vorteil abpfiff 50 Texte' => 'Kein_Tor_Elfmeter_Vorteil',
            'Kein Tor Freistoß nach Vorteil abpfiff 50 Texte' => 'Kein_Tor_Freistoss_Vorteil',
            'Kein Tor nach Ballverlagerung 50 Texte' => 'Kein_Tor_Ballverlagerung',
            'Kein Tor nach Elfmeter VAR Handspiel 50 Texte' => 'Kein_Tor_Elfeter_VAR_Handspiel',
            'Kein Tor nach Elfmeter nach VAR 75 Texte' => 'Kein_Tor_Elfmeter_VAR',
            'Kein Tor nach Spielsituation Kombinationsfussball 50 Texte' => 'Kein_Tor_Kombination',
            'Zwischenbericht Manager Taktikänderung' => 'Taktikaenderung',
            'Tor nach Abpraller 50 Texte' => 'Tor_nach_Abpraller',
            'Tor nach Einwurf 50 Texte' => 'Tor_Einwurf',
            'Tor nach Elfmeter VAR Handspiel 50 Texte' => 'Tor_Elfeter_VAR_Handspiel',
            'Tor nach Elfmeter spezieller Anlauf 50 Texte' => 'Tor_Elfeter_spezial',
            'Tor nach Freistoß Idee 5 Texte' => 'Tor_Freistoss_Idee',
            'Tor nach Lupfer 25 Texte' => 'Tor_nach_Lupfer',
            'Tor nach Spielsituation 50 Texte' => 'Tor_nach_Spielsituation',
            'Tor nach Stellungsfehler TW 25 Texte' => 'Tor_TW_Fehler',
            'Tor nach Torlinientechnik 50 Tore' => 'Tor_Torlinie',
            'Tor nach Trick 50 Texte' => 'Tor_nach_Trick',
            'Tor nach VAR 50 Texte' => 'Tor_nach_VAR',
            'Tor nach Vorlage 50 Texte' => 'Tor_mit_vorlage',
            'Tor nach Vorlage Ecke 50 Texte' => 'Tor_mit_vorlage_Ecke',
            'Tor nach Vorlage Fallrückzieher 50 Texte' => 'Tor_mit_vorlage_Fallrueckzieher',
            'Tor nach Vorlage Flanke 50 Texte' => 'Tor_mit_vorlage_Flanke',
            'Tor nach Vorlage Hackentrick 50 Texte' => 'Tor_mit_vorlage_Hackentrick',
            'Tor nach Vorlage Konter 50 Texte' => 'Tor_mit_vorlage_Konter',
            'Tor nach Vorlage Körperteil 50 Texte' => 'Tor_mit_vorlage_Koerperteil',
            'Tor nach Vorlage Seitfallzieher 50 Texte' => 'Tor_mit_vorlage_Seitfallzieher',
            'Tor nach Vorlage VAR 50 Texte' => 'Tor_mit_vorlage_VAR',
            'Tor nach Vorlage Volley 50 Texte' => 'Tor_mit_vorlage_Volley',
            'Tor nach Vorlage indirekter Freistoß 50 Texte' => 'Tor_mit_vorlage_indirekt_Freistoss',
            'Tor nach Vorteil 50 Texte' => 'Tor_nach_Vorteil',
            'Tor mit Vorlage Lupfer 25 Texte' => 'Tor_mit_vorlage_Lupfer',
            'Tor mit Vorlage nach Ballverlagerung 50 Texte' => 'Tor_mit_vorlage_Ballverlagerung',
            'Tor mit Vorlage nach Spielsituation 50 Texte' => 'Tor_mit_vorlage_Spielsituation',
            'Tor mit Vorlage nach Trick 50 Texte' => 'Tor_mit_vorlage_Trick',
        );
        
        return isset($mapping[$fileName]) ? $mapping[$fileName] : str_replace(' ', '_', $fileName);
    }
    
    /**
     * Map filename to module type
     */
    private static function _mapFilenameToModuleType($fileName) {
        if (strpos($fileName, 'Tor') !== false) {
            return 'action';
        }
        if (strpos($fileName, 'Karte') !== false) {
            return 'action';
        }
        if (strpos($fileName, 'Verletzung') !== false) {
            return 'action';
        }
        if (strpos($fileName, 'Auswechslung') !== false) {
            return 'action';
        }
        if (strpos($fileName, 'Taktik') !== false) {
            return 'action';
        }
        if (strpos($fileName, 'Zweikampf') !== false) {
            return 'action';
        }
        if (strpos($fileName, 'Pass') !== false) {
            return 'action';
        }
        if (strpos($fileName, 'Ecke') !== false) {
            return 'action';
        }
        if (strpos($fileName, 'Elfmeter') !== false) {
            return 'action';
        }
        if (strpos($fileName, 'Freistoss') !== false) {
            return 'action';
        }
        if (strpos($fileName, 'Torschuss') !== false) {
            return 'action';
        }
        
        return 'action';
    }
    
    /**
     * Map filename to intensity
     */
    private static function _mapFilenameToIntensity($fileName) {
        if (strpos($fileName, 'Tor') !== false) {
            return 'dramatic';
        }
        if (strpos($fileName, 'Karte') !== false) {
            return 'danger';
        }
        if (strpos($fileName, 'Verletzung') !== false) {
            return 'danger';
        }
        if (strpos($fileName, 'Torschuss') !== false) {
            return 'danger';
        }
        
        return 'normal';
    }
    
    /**
     * Map filename to rarity
     */
    private static function _mapFilenameToRarity($fileName) {
        if (strpos($fileName, 'VAR') !== false) {
            return 'rare';
        }
        if (strpos($fileName, 'Lupfer') !== false) {
            return 'uncommon';
        }
        if (strpos($fileName, 'Trick') !== false) {
            return 'uncommon';
        }
        if (strpos($fileName, 'No Look') !== false) {
            return 'rare';
        }
        if (strpos($fileName, 'Vollspann') !== false) {
            return 'rare';
        }
        
        return 'common';
    }
    
    /**
     * Estimate text length
     */
    private static function _estimateLength($text) {
        $length = strlen($text);
        if ($length < 100) {
            return 'short';
        } elseif ($length < 200) {
            return 'medium';
        } else {
            return 'long';
        }
    }
    
    /**
     * Map action type to result type
     */
    private static function _mapResultType($actionType) {
        if (strpos($actionType, 'Tor') !== false) {
            return 'goal';
        }
        if (strpos($actionType, 'Karte') !== false) {
            return 'card';
        }
        if (strpos($actionType, 'Verletzung') !== false) {
            return 'injury';
        }
        if (strpos($actionType, 'Torschuss') !== false) {
            return 'neutral';
        }
        if (strpos($actionType, 'daneben') !== false) {
            return 'fail';
        }
        
        return 'neutral';
    }
    
    /**
     * Map action type to importance score
     */
    private static function _mapImportanceScore($actionType) {
        if (strpos($actionType, 'Tor') !== false) {
            return 90;
        }
        if (strpos($actionType, 'Karte_rot') !== false) {
            return 85;
        }
        if (strpos($actionType, 'Karte_gelb_rot') !== false) {
            return 80;
        }
        if (strpos($actionType, 'Verletzung') !== false) {
            return 75;
        }
        if (strpos($actionType, 'Torschuss') !== false) {
            return 60;
        }
        if (strpos($actionType, 'Elfmeter') !== false) {
            return 70;
        }
        
        return 40;
    }
    
    /**
     * Map action type to cooldown group
     */
    private static function _mapCooldownGroup($actionType) {
        if (strpos($actionType, 'Tor') !== false) {
            return 'goal_celebration';
        }
        if (strpos($actionType, 'Karte') !== false) {
            return 'card_moment';
        }
        if (strpos($actionType, 'Verletzung') !== false) {
            return 'injury_moment';
        }
        
        return '';
    }
}
