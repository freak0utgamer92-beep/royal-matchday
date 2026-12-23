<?php

/** Full-fidelity, database-independent transfer package for public website posts. */
final class PublicWebsiteTransfer {
    private const VERSION = 1;

    public static function export(PublicWebsiteService $site): string {
        if (!class_exists('ZipArchive')) throw new RuntimeException('Die PHP-Erweiterung ZipArchive ist auf diesem Server nicht aktiviert.');
        $posts = $site->posts(true,'',true,0,0);
        $manifest = ['format'=>'royal-matchday-public-website','version'=>self::VERSION,'created_at'=>time(),
            'source'=>hash('sha256',(string)($_SERVER['HTTP_HOST'] ?? 'unknown')),'posts'=>[],'media'=>[],'videos'=>[]];
        $mediaIds=[]; $videoIds=[];
        foreach ($posts as $post) {
            $manifest['posts'][]=$post;
            foreach ([$post['cover']??'', $post['body']??''] as $content) {
                if (preg_match_all('~(?:\?|&|&amp;)page=public-media(?:&amp;|&)(?:id=([1-9][0-9]*)|video=([1-9][0-9]*))~',$content,$matches,PREG_SET_ORDER)) {
                    foreach ($matches as $match) { if (!empty($match[1])) $mediaIds[(int)$match[1]]=true; if (!empty($match[2])) $videoIds[(int)$match[2]]=true; }
                }
            }
        }
        foreach (array_keys($mediaIds) as $id) {
            $row=$site->rows("SELECT id,title,category,image,public FROM public_site_media WHERE id=".(int)$id)[0]??null;
            if ($row) {
                $details=$site->tableExists('public_site_media_details')
                    ? ($site->rows('SELECT alt_text,description,position_x,position_y FROM public_site_media_details WHERE media_id='.(int)$id)[0]??[]) : [];
                $manifest['media'][]=['id'=>(int)$row['id'],'title'=>$row['title'],'category'=>$row['category'],'public'=>(int)$row['public'],
                    'bytes'=>strlen($row['image']),'sha256'=>hash('sha256',$row['image']),'details'=>$details];
                $manifest['_files']['media/'.$id.'.bin']=$row['image'];
            }
        }
        foreach (array_keys($videoIds) as $id) if ($site->tableExists('public_site_video')) {
            $row=$site->rows("SELECT id,title,mime,bytes FROM public_site_video WHERE id=".(int)$id)[0]??null;
            if ($row) { $manifest['videos'][]=['id'=>(int)$row['id'],'title'=>$row['title'],'mime'=>$row['mime'],'bytes'=>strlen($row['bytes']),'sha256'=>hash('sha256',$row['bytes'])]; $manifest['_files']['videos/'.$id.'.bin']=$row['bytes']; }
        }
        $files=$manifest['_files']??[]; unset($manifest['_files']);
        $path=tempnam(sys_get_temp_dir(),'rmd-export-'); $zip=new ZipArchive();
        if ($zip->open($path,ZipArchive::OVERWRITE)!==true) throw new RuntimeException('Das Exportarchiv konnte nicht erstellt werden.');
        $zip->addFromString('manifest.json',json_encode($manifest,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
        foreach ($files as $name=>$bytes) $zip->addFromString($name,$bytes);
        $zip->close(); return $path;
    }

    public static function import(PublicWebsiteService $site,array $upload): array {
        if (!class_exists('ZipArchive')) throw new RuntimeException('Die PHP-Erweiterung ZipArchive ist auf diesem Server nicht aktiviert.');
        if (($upload['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name']??'')) throw new InvalidArgumentException('Bitte ein gültiges Export-ZIP auswählen.');
        if ((int)($upload['size']??0)>250*1024*1024) throw new InvalidArgumentException('Das ZIP überschreitet das Importlimit von 250 MB.');
        $zipPath=$upload['tmp_name']; $repairPath=null;
        // Some PHP output buffers prepend whitespace to a download. Accept only harmless
        // whitespace/BOM before the ZIP signature so already downloaded exports remain usable.
        $probe=fopen($zipPath,'rb'); $prefix=$probe?fread($probe,64):false; if ($probe) fclose($probe);
        if (is_string($prefix) && !str_starts_with($prefix,"PK\x03\x04") && preg_match('/^(?:\xEF\xBB\xBF)?[\x00-\x20]*PK\x03\x04/s',$prefix)) {
            $offset=strpos($prefix,"PK\x03\x04");
            if ($offset!==false) {
                $repairPath=tempnam(sys_get_temp_dir(),'rmd-import-');
                $source=fopen($zipPath,'rb'); $target=fopen($repairPath,'wb');
                if (!$source||!$target) throw new RuntimeException('Das Exportarchiv konnte nicht gelesen werden.');
                fseek($source,$offset); stream_copy_to_stream($source,$target); fclose($source); fclose($target); $zipPath=$repairPath;
            }
        }
        $zip=new ZipArchive();
        if ($zip->open($zipPath)!==true) { if ($repairPath) unlink($repairPath); throw new InvalidArgumentException('Das ZIP-Archiv ist beschädigt oder nicht lesbar.'); }
        try {
            $raw=$zip->getFromName('manifest.json'); $m=is_string($raw)?json_decode($raw,true):null;
            if (!is_array($m)||($m['format']??'')!=='royal-matchday-public-website'||($m['version']??0)!==self::VERSION||!is_array($m['posts']??null)) throw new InvalidArgumentException('Das Exportpaket hat ein unbekanntes Format.');
            if (count($m['posts'])>2000) throw new InvalidArgumentException('Das Exportpaket enthält zu viele Beiträge.');
            $mediaMap=[]; $videoMap=[]; $counts=['posts'=>0,'skipped'=>0,'media'=>0,'videos'=>0];
            foreach (($m['media']??[]) as $row) {
                $id=(int)($row['id']??0); $blob=$zip->getFromName('media/'.$id.'.bin');
                if ($id<1||!is_string($blob)||strlen($blob)!==(int)$row['bytes']||!hash_equals((string)$row['sha256'],hash('sha256',$blob))) throw new InvalidArgumentException('Ein Bild im Paket fehlt oder ist beschädigt.');
                $site->execute('INSERT INTO public_site_media (title,category,image,public) VALUES (?,?,?,?)',[(string)$row['title'],(string)$row['category'],$blob,(int)$row['public']]);
                $mediaMap[$id]=(int)$site->rows('SELECT LAST_INSERT_ID() AS id')[0]['id']; $counts['media']++;
                if ($site->tableExists('public_site_media_details') && is_array($row['details']??null) && $row['details']) {
                    $d=$row['details'];
                    $site->execute('INSERT INTO public_site_media_details (media_id,alt_text,description,position_x,position_y) VALUES (?,?,?,?,?)',
                        [$mediaMap[$id],(string)($d['alt_text']??''),(string)($d['description']??''),(int)($d['position_x']??50),(int)($d['position_y']??50)]);
                }
            }
            foreach (($m['videos']??[]) as $row) {
                if (!$site->tableExists('public_site_video')) continue;
                $id=(int)($row['id']??0); $blob=$zip->getFromName('videos/'.$id.'.bin');
                if ($id<1||!is_string($blob)||strlen($blob)!==(int)$row['bytes']||!hash_equals((string)$row['sha256'],hash('sha256',$blob))||!in_array($row['mime'],['video/mp4','video/webm'],true)) throw new InvalidArgumentException('Ein Video im Paket fehlt oder ist beschädigt.');
                $site->saveVideo((string)$row['title'],(string)$row['mime'],$blob); $videoMap[$id]=(int)$site->rows('SELECT LAST_INSERT_ID() AS id')[0]['id']; $counts['videos']++;
            }
            foreach ($m['posts'] as $p) {
                if (!is_array($p)||trim((string)($p['slug']??''))===''||trim((string)($p['title']??''))==='') { $counts['skipped']++; continue; }
                $slug=substr((string)$p['slug'],0,150);
                if ($site->rows("SELECT id FROM public_site_posts WHERE slug='".$site->escapeSql($slug)."' LIMIT 1")) { $counts['skipped']++; continue; }
                $cover=(string)($p['cover']??''); $body=(string)($p['body']??'');
                foreach ($mediaMap as $old=>$new) { $cover=str_replace('?page=public-media&id='.$old,'?page=public-media&id='.$new,$cover); $body=str_replace('?page=public-media&amp;id='.$old,'?page=public-media&amp;id='.$new,$body); $body=str_replace('?page=public-media&id='.$old,'?page=public-media&id='.$new,$body); }
                foreach ($videoMap as $old=>$new) { $body=str_replace('?page=public-media&amp;video='.$old,'?page=public-media&amp;video='.$new,$body); $body=str_replace('?page=public-media&video='.$old,'?page=public-media&video='.$new,$body); }
                $site->execute('INSERT INTO public_site_posts (slug,title,category,author,summary,body,cover,status,visibility,publish_at,featured) VALUES (?,?,?,?,?,?,?,?,?,?,?)',[
                    $slug,(string)$p['title'],(string)$p['category'],(string)$p['author'],(string)$p['summary'],$body,$cover,(string)$p['status'],(string)$p['visibility'],(int)$p['publish_at'],(int)$p['featured']]);
                $newId=(int)$site->rows('SELECT LAST_INSERT_ID() AS id')[0]['id'];
                if ($site->tableExists('public_site_post_details')) $site->execute('INSERT INTO public_site_post_details (post_id,forum_url,archived) VALUES (?,?,?)',[$newId,(string)($p['forum_url']??''),(int)($p['archived']??0)]);
                $counts['posts']++;
            }
            return $counts;
        } finally { $zip->close(); if ($repairPath) @unlink($repairPath); }
    }
}
