<?php

require_once __DIR__.'/RmdSpotlightService.class.php';

final class RmdAdminNotes {
    public const TARGETS = [
        'general'=>['Allgemein',null,null], 'user'=>['Benutzer','user','nick'],
        'club'=>['Verein','verein','name'], 'player'=>['Spieler','spieler',"CONCAT_WS(' ',vorname,nachname)"],
        'league'=>['Wettbewerb','liga','name'], 'season'=>['Liga-Saison','saison','name'],
        'transfer'=>['Transfer','transfer',"CONCAT('#',id)"], 'import'=>['Importzentrale',null,null],
        'task'=>['TeamCenter-Aufgabe','rmd_team_task','title'], 'award'=>['Community-Award','rmd_award_ballot','title'],
        'match_engine'=>['Match-Engine',null,null],
    ];

    public static function ready(DbConnection $db): bool {
        return (bool)RmdSpotlightService::query($db,"SHOW TABLES LIKE 'rmd_admin_note'");
    }

    public static function target(DbConnection $db,string $type,int $id): ?string {
        if (!isset(self::TARGETS[$type])) return null;
        [$label,$table,$field] = self::TARGETS[$type];
        if (!$table) return $id === 0 ? $label : null;
        if ($id < 1 || !RmdSpotlightService::query($db,'SELECT TABLE_NAME FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$table])) return null;
        $row = RmdSpotlightService::query($db,"SELECT $field AS label FROM $table WHERE id=?",[$id])[0] ?? null;
        return $row ? $label.' '.($row['label'] ?: '#'.$id) : null;
    }

    public static function link(string $type,int $id = 0): string {
        return 'index.php?site=rmd-admin-notes&target='.rawurlencode($type).'&target_id='.$id;
    }
}
