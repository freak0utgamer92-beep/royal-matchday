<?php

final class MailboxTemplates {
    public const OPTIONAL = ['match'=>'Spielberichte','training'=>'Training','fans'=>'Fanbasis','fanshop'=>'Fanshop','finance'=>'Finanzberichte','fmtv'=>'fmTV-Ankündigungen'];

    public static function routine(DbConnection $db,int $uid): string {
        return (string)($db->queryRows("SELECT cadence FROM mail_routine WHERE user_id=$uid")[0]['cadence'] ?? 'daily');
    }

    public static function setRoutine(DbConnection $db,int $uid,string $cadence): void {
        if (!in_array($cadence,['daily','weekly','individual','none'],true)) throw new InvalidArgumentException('Ungültiger Zustellrhythmus.');
        MailboxOperations::statement($db,'INSERT INTO mail_routine (user_id,cadence) VALUES (?,?)
            ON DUPLICATE KEY UPDATE cadence=?',[$uid,$cadence,$cadence]);
    }

    public static function all(DbConnection $db): array {
        return array_column($db->queryRows('SELECT category,enabled,subject_format,body_format FROM mail_event_template'),null,'category');
    }

    public static function save(DbConnection $db,array $input): void {
        $category = is_string($input['category'] ?? null) ? $input['category'] : '';
        if (!isset(self::OPTIONAL[$category])) throw new InvalidArgumentException('Die Vorlage ist nicht änderbar.');
        $subject = trim(is_string($input['subject_format'] ?? null)?$input['subject_format']:'');
        $body = trim(is_string($input['body_format'] ?? null)?$input['body_format']:'');
        if (mb_strlen($subject)>160 || mb_strlen($body)>3000 || ($body!=='' && !str_contains($body,'{text}'))) {
            throw new InvalidArgumentException('Der Nachrichtentext muss den Platzhalter {text} enthalten.');
        }
        $enabled=(int)!empty($input['template_enabled']);
        MailboxOperations::statement($db,'INSERT INTO mail_event_template (category,enabled,subject_format,body_format) VALUES (?,?,?,?)
            ON DUPLICATE KEY UPDATE enabled=?,subject_format=?,body_format=?',
            [$category,$enabled,$subject,$body,$enabled,$subject,$body]);
    }
}
