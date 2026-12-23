<?php

final class ClubManagementService {
    public const MIGRATION = '202611270001';

    public static function ready(DbConnection $db): bool {
        static $cache;
        $cache ??= new WeakMap();
        return $cache[$db->connection] ??= DatabaseMigrationService::isMigrationApplied($db,self::MIGRATION);
    }

    public static function query(DbConnection $db,string $sql,array $parameters=[]): array {
        return FanCenterService::query($db,$sql,$parameters);
    }

    public static function title(DbConnection $db,int $club,string $reason,string $key,int $fansBefore,int $fansAfter,int $moodChange): void {
        if (!self::ready($db)) return;
        $effect=match($reason) {
            'national_cup'=>[5,13,7,14],
            'champions_league','club_world_cup'=>[8,17,9,21],
            'europa_league','championship'=>[5,12,6,14],
            'promotion','super_cup'=>[3,8,4,10],
            default=>[0,0,0,0],
        };
        [$sponsor,$shop,$board,$days]=$effect;
        if (!$days) return;
        $growth=max(0,($fansAfter-$fansBefore)/max(1,$fansBefore));
        $scale=min(1.15,max(.60,.72+7*$growth));
        $impact=json_encode(['fans'=>$fansAfter-$fansBefore,'mood'=>$moodChange,'sponsor'=>(int)round($sponsor*$scale),
            'shop'=>(int)round($shop*$scale),'board'=>(int)round($board*$scale)],JSON_THROW_ON_ERROR);
        $now=getNowAsTimestamp();
        self::query($db,'INSERT IGNORE INTO club_management_event VALUES (?,?,?,?,?,?)',
            [$club,$key,$reason,$now,$now+$days*86400,$impact]);
    }

    public static function peak(DbConnection $db,int $club,string $kind): int {
        if (!self::ready($db) || !in_array($kind,['sponsor','shop','board'],true)) return 0;
        $rows=self::query($db,'SELECT impact FROM club_management_event WHERE club_id=? AND expires_at>?',[$club,getNowAsTimestamp()]);
        $peak=0;
        foreach ($rows as $row) $peak=max($peak,(int)(json_decode($row['impact'],true)[$kind]??0));
        return $peak;
    }

    public static function managerChanged(DbConnection $db,array $payload): void {
        if (!self::ready($db) || !empty($payload['is_national_team'])) return;
        $club=(int)($payload['new_club_id']??0);
        $manager=(int)($payload['user_id']??0);
        if (!$manager) return;
        $old=(int)($payload['old_club_id']??0);
        if ($old && $old!==$club) {
            $oldOwner=self::query($db,'SELECT user_id FROM verein WHERE id=? FOR UPDATE',[$old])[0]['user_id']??0;
            if (!$oldOwner) {
                self::suspend($db,$old);
                self::query($db,'DELETE FROM club_board_manager WHERE club_id=? AND user_id=?',[$old,$manager]);
            }
        }
        if (!$club) return;
        $owner=self::query($db,'SELECT user_id FROM verein WHERE id=? FOR UPDATE',[$club])[0]['user_id']??0;
        if ((int)$owner!==$manager) return;
        $previous=self::query($db,'SELECT user_id FROM club_board_manager WHERE club_id=?',[$club])[0]['user_id']??0;
        if ((int)$previous===$manager) return;
        ClubBoardPolicy::takeOver($db,$club,$manager);
        self::suspend($db,$club);
    }

    private static function suspend(DbConnection $db,int $club): void {
        foreach (['staff_center_task','fanshop_club_policy','fanshop_automation_settings','fan_center_actions'] as $table) {
            if (!FanCenterDashboard::hasTable($db,$table)) continue;
            if ($table==='staff_center_task') self::query($db,"UPDATE staff_center_task SET mode='self',staff_id=0 WHERE team_id=?",[$club]);
            if ($table==='fanshop_club_policy') self::query($db,'DELETE FROM fanshop_club_policy WHERE club_id=?',[$club]);
            if ($table==='fanshop_automation_settings') self::query($db,'UPDATE fanshop_automation_settings SET is_active=0 WHERE club_id=?',[$club]);
            if ($table==='fan_center_actions') self::query($db,"UPDATE fan_center_actions SET status='expired' WHERE club_id=? AND status='proposed'",[$club]);
        }
        self::query($db,"UPDATE club_management_proposal SET status='expired' WHERE club_id=? AND status='pending'",[$club]);
    }
}
