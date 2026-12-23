<?php

final class PublicWebsiteWixImport {
    public static function import(PublicWebsiteService $portal, array $file, int $editor): int {
        if (($file['error'] ?? 0)!==UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])
            || $file['size']>3*1024*1024) throw new InvalidArgumentException('Bitte eine RSS-XML-Datei bis 3 MB auswählen.');
        $data = file_get_contents($file['tmp_name']);
        if (stripos($data,'<!DOCTYPE')!==false || stripos($data,'<!ENTITY')!==false) throw new InvalidArgumentException('XML-Deklarationen für externe Inhalte sind nicht erlaubt.');
        $xml = simplexml_load_string($data,SimpleXMLElement::class,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING|LIBXML_NOCDATA);
        if (!$xml || $xml->getName()!=='rss' || !isset($xml->channel->item)) throw new InvalidArgumentException('Die Datei ist kein RSS-Feed mit Beiträgen.');
        $seen = [];
        foreach ($portal->posts(true) as $post) $seen[$post['slug']] = $post['body'];
        $count = 0;
        foreach (array_slice(iterator_to_array($xml->channel->item,false),0,100) as $item) {
            $link = PublicWebsiteService::url((string) $item->link);
            if (!$link || !preg_match('~^https://konzeptfussballman\\.wixsite\\.com/konzept-fussball-man/beitrag/~i',$link)) continue;
            $title = html_entity_decode(trim((string) $item->title),ENT_QUOTES|ENT_HTML5,'UTF-8');
            if ($title==='') continue;
            $slug = 'wix-'.substr(hash('sha256',$link),0,20);
            if (isset($seen[$slug]) || array_filter($seen,static fn($body)=>str_contains($body,PublicWebsiteService::escape($link)))) continue;
            $content = (string) $item->children('http://purl.org/rss/1.0/modules/content/')->encoded;
            $summary = html_entity_decode(strip_tags((string) $item->description),ENT_QUOTES|ENT_HTML5,'UTF-8');
            $category = (string) $item->category;
            if (!in_array($category,PublicWebsiteService::categories(),true)) $category = 'Entwicklertagebuch';
            $author = (string) $item->children('http://purl.org/dc/elements/1.1/')->creator ?: (string) $item->author;
            $body = $content!=='' ? substr($content,0,135000) : '<p>'.PublicWebsiteService::escape($summary).'</p>';
            $body .= '<p><a href="'.PublicWebsiteService::escape($link).'">Originalbeitrag</a></p>';
            $date = strtotime((string) $item->pubDate);
            $id = $portal->savePost(['slug'=>$slug,'title'=>mb_substr($title,0,200),'category'=>$category,'author'=>$author,
                'summary'=>$summary,'body'=>$body,'visibility'=>'private'],'draft',$editor);
            if ($date && $date>0 && $date<=time()) $portal->execute("UPDATE public_site_posts SET publish_at=? WHERE id=? AND status='draft'",[$date,$id]);
            $seen[$slug] = $body;
            $count++;
        }
        return $count;
    }
}

