<?php

final class FanclubLogoService {
    private const MAX_BYTES = 1048576;
    private const MAX_DIMENSION = 2048;

    public static function save(DbConnection $db,int $club,int $manager,int $fanclub,?array $upload): void {
        if (!ClubCultureService::ready($db)) throw new BusinessRuleException('Die Fanclubverwaltung ist noch nicht verfügbar.');
        $new='';
        try {
            $old=FanCenterService::atomic($db,static function () use ($db,$club,$manager,$fanclub,$upload,&$new) {
                CampusCenterService::lockClub($db,$club,$manager);
                $row=FanCenterService::query($db,"SELECT logo FROM fanclub
                    WHERE id=? AND club_id=? AND culture_status<>'dissolved' FOR UPDATE",[$fanclub,$club])[0]??null;
                if (!$row) throw new BusinessRuleException('Dieser Fanclub kann von deinem Verein nicht bearbeitet werden.');
                if ($upload!==null) $new=self::store($upload);
                if ($new!==$row['logo']) {
                    FanCenterService::query($db,'UPDATE fanclub SET logo=? WHERE id=? AND club_id=?',[$new,$fanclub,$club]);
                }
                return (string)$row['logo'];
            });
        } catch (Throwable $error) {
            self::removeOwnedFile($new);
            throw $error;
        }
        if ($old!==$new) self::removeOwnedFile($old);
    }

    private static function store(array $file): string {
        $tmp=$file['tmp_name']??null;
        if (($file['error']??null)!==UPLOAD_ERR_OK || !is_string($tmp) || !is_uploaded_file($tmp)
            || ($file['size']??0)<1 || $file['size']>self::MAX_BYTES) {
            throw new BusinessRuleException('Wähle ein Logo mit höchstens 1 MB aus.');
        }
        $info=@getimagesize($tmp);
        if (!$info || !in_array($info['mime']??'',['image/jpeg','image/png','image/webp'],true)) {
            throw new BusinessRuleException('Erlaubt sind PNG-, JPG- und WebP-Bilder.');
        }
        if ($info[0]>self::MAX_DIMENSION || $info[1]>self::MAX_DIMENSION) {
            throw new BusinessRuleException('Das Logo darf höchstens 2.048 × 2.048 Pixel groß sein.');
        }
        try {
            [, $bytes]=CampusCenterMedia::data($file);
        } catch (RuntimeException $error) {
            throw new BusinessRuleException($error->getMessage());
        }
        $folder=BASE_FOLDER.'/uploads/fanclubs';
        if (!is_dir($folder) && !@mkdir($folder,0755,true) && !is_dir($folder)) {
            throw new BusinessRuleException('Der Ordner für Fanclublogos ist nicht beschreibbar.');
        }
        $fileName='manager-'.bin2hex(random_bytes(16)).'.webp';
        if (@file_put_contents($folder.'/'.$fileName,$bytes,LOCK_EX)!==strlen($bytes)) {
            self::removeOwnedFile($fileName);
            throw new BusinessRuleException('Das Logo konnte nicht gespeichert werden.');
        }
        return $fileName;
    }

    private static function removeOwnedFile(string $name): void {
        if (!preg_match('/^manager-[a-f0-9]{32}\.webp$/D',$name)) return;
        $path=BASE_FOLDER.'/uploads/fanclubs/'.$name;
        if (is_file($path) && !is_link($path) && !@unlink($path)) {
            error_log('Fanclub logo cleanup failed: '.$name);
        }
    }
}
