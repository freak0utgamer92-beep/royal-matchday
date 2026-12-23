<?php

final class PublicWebsiteVideo {
    private const TYPES = ['video/mp4','video/webm'];
    private const MAX_BYTES = 25 * 1024 * 1024;

    public static function reference(int $id): string {
        return '?page=public-media&video='.$id;
    }

    public static function previewPath(string $path): string {
        return preg_match('~^\?page=public-media&video=([1-9][0-9]{0,9})$~D',$path,$match)
            ? '?site=public-website&preview_video='.$match[1] : '';
    }

    public static function upload(PublicWebsiteService $site,array $file): int {
        if (!$site->tableExists('public_site_video')) throw new InvalidArgumentException('Bitte Migration 202611280004 ausführen.');
        $packet = (int)($site->rows('SELECT @@max_allowed_packet AS bytes')[0]['bytes'] ?? 0);
        $limit = max(0,min(self::MAX_BYTES,$packet-65536));
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])
            || $file['size'] <= 0 || $file['size'] > $limit) {
            throw new InvalidArgumentException('Video zu groß oder Upload fehlgeschlagen. Das PHP- oder Datenbanklimit kann unter 25 MB liegen.');
        }
        $mime=(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!in_array($mime,self::TYPES,true)) throw new InvalidArgumentException('Bitte eine gültige MP4- oder WebM-Datei auswählen.');
        $bytes=file_get_contents($file['tmp_name']);
        if ($bytes===false || strlen($bytes)!==(int)$file['size']) throw new InvalidArgumentException('Das Video konnte nicht gelesen werden.');
        return $site->saveVideo(mb_substr(basename((string)$file['name']),0,150),$mime,$bytes);
    }

    public static function serve(PublicWebsiteService $site,int $id,bool $admin): void {
        $row = $id>0 && $site->tableExists('public_site_video')
            ? ($site->rows("SELECT mime,OCTET_LENGTH(bytes) AS total FROM public_site_video WHERE id=$id")[0] ?? []) : [];
        if (!$row || !in_array($row['mime'],self::TYPES,true) || (!$admin && !$site->videoUsages($id))) {
            http_response_code(404);
            return;
        }
        $size = (int)$row['total'];
        $from = 0;
        $to = $size-1;
        $range = $_SERVER['HTTP_RANGE'] ?? '';
        if ($range !== '') {
            if (preg_match('/^bytes=([0-9]{1,12})-([0-9]{0,12})$/D',$range,$parts)) {
                $from = (int)$parts[1];
                if ($parts[2]!=='') $to = min($to,(int)$parts[2]);
            } elseif (preg_match('/^bytes=-([1-9][0-9]{0,11})$/D',$range,$parts)) {
                $from = max(0,$size-(int)$parts[1]);
            } else {
                $from = $size;
            }
            if ($from>$to || $from>=$size) {
                http_response_code(416);
                header('Content-Range: bytes */'.$size);
                return;
            }
            http_response_code(206);
            header("Content-Range: bytes $from-$to/$size");
        }
        $length = $to-$from+1;
        header('Content-Type: '.$row['mime']);
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: '.($admin?'private, no-store':'no-cache'));
        header('Accept-Ranges: bytes');
        header('Content-Length: '.$length);
        if (($_SERVER['REQUEST_METHOD'] ?? '')==='HEAD') return;
        for ($offset=$from;$offset<=$to && !connection_aborted();$offset+=$count) {
            $count=min(1024*1024,$to-$offset+1);
            $start=$offset+1;
            echo $site->rows("SELECT SUBSTRING(bytes,$start,$count) AS chunk FROM public_site_video WHERE id=$id")[0]['chunk'] ?? '';
        }
    }
}
