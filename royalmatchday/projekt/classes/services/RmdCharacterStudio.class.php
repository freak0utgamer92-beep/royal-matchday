<?php

class RmdCharacterStudio {
    public static function options(): array {
        return [
            'face'=>['Gesichtsform',['oval'=>'Oval','round'=>'Rund','angular'=>'Markant']],
            'skin'=>['Hautton',['fair'=>'Hell','warm'=>'Warm','olive'=>'Oliv','brown'=>'Braun','deep'=>'Dunkel']],
            'hair'=>['Frisur',['short'=>'Kurz','parted'=>'Seitenscheitel','curly'=>'Lockig','shaved'=>'Rasiert','long'=>'Lang']],
            'hairColor'=>['Haarfarbe',['dark'=>'Schwarz','brown'=>'Braun','blond'=>'Blond','auburn'=>'Rotbraun','silver'=>'Silber']],
            'beard'=>['Bart',['none'=>'Glatt rasiert','stubble'=>'Dreitagebart','beard'=>'Vollbart','moustache'=>'Schnurrbart']],
            'glasses'=>['Brille',['none'=>'Ohne Brille','round'=>'Runder Rahmen','square'=>'Eckiger Rahmen']],
            'build'=>['Statur',['medium'=>'Mittel','slim'=>'Schmal','broad'=>'Breit']],
            'age'=>['Alterseindruck',['adult'=>'Erwachsen','young'=>'Jung','mature'=>'Reif']],
            'outfit'=>['Kleidung',['suit'=>'Dunkler Anzug','light'=>'Helles Sakko','coach'=>'Trainingsjacke','casual'=>'Pullover']],
        ];
    }

    public static function defaults(): array {
        return array_map(static fn(array $field): string => array_key_first($field[1]), self::options());
    }

    public static function validate(array $input): array {
        $appearance = [];
        foreach (self::options() as $key => [, $choices]) {
            $value = $input[$key] ?? null;
            if (!is_string($value) || !isset($choices[$value])) {
                throw new InvalidArgumentException('Bitte wähle für jedes Merkmal eine verfügbare Einstellung.');
            }
            $appearance[$key] = $value;
        }
        return $appearance;
    }

    private static function assertSubject(string $kind, int $id): void {
        if (!in_array($kind, ['manager','player'], true) || $id < 1) {
            throw new InvalidArgumentException('Unbekannter Charakter.');
        }
    }

    public static function ready(DbConnection $db): bool {
        return DatabaseMigrationService::isMigrationApplied($db, '202612050002');
    }

    public static function get(DbConnection $db, string $kind, int $id): ?array {
        if ($id < 1) {
            return null;
        }
        self::assertSubject($kind, $id);
        $result = $db->querySelect('appearance', 'rmd_character_profile',
            "subject_kind = '%s' AND subject_id = %d", [$kind, $id], 1);
        $row = $result->fetch_assoc();
        $result->free();
        return $row ? self::validate(json_decode($row['appearance'], true, 16, JSON_THROW_ON_ERROR)) : null;
    }

    public static function save(DbConnection $db, string $kind, int $id, array $input): array {
        self::assertSubject($kind, $id);
        $appearance = self::validate($input);
        $payload = json_encode($appearance, JSON_THROW_ON_ERROR);
        $now = getNowAsTimestamp();
        $statement = $db->connection->prepare('INSERT INTO rmd_character_profile (subject_kind,subject_id,appearance,updated_at)
            VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE appearance=VALUES(appearance), updated_at=VALUES(updated_at)');
        $statement->bind_param('sisi', $kind, $id, $payload, $now);
        $statement->execute();
        $statement->close();
        return $appearance;
    }

    public static function delete(DbConnection $db, string $kind, int $id): void {
        self::assertSubject($kind, $id);
        $db->queryDelete('rmd_character_profile', "subject_kind = '%s' AND subject_id = %d", [$kind, $id]);
    }

    public static function token(): string {
        if (empty($_SESSION['rmd_character_csrf'])) {
            $_SESSION['rmd_character_csrf'] = bin2hex(random_bytes(24));
        }
        return $_SESSION['rmd_character_csrf'];
    }
}
