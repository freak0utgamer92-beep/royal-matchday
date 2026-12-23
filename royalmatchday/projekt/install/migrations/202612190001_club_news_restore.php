<?php
return static function (DbConnection $db): void {
    if (!$db->queryRows("SHOW TABLES LIKE 'club_news_studio'")) return;
    if (!$db->queryRows("SHOW COLUMNS FROM club_news_studio LIKE 'legacy_imported'")) {
        $db->connection->query("ALTER TABLE club_news_studio ADD legacy_imported TINYINT NOT NULL DEFAULT 0");
    }
    $insert=$db->connection->prepare('INSERT INTO club_news_block (news_id,sort_order,block_type,content_json) VALUES (?,?,?,?)');
    $last=0;
    while ($batch=$db->queryRows("SELECT news_id FROM club_news_studio WHERE news_id>$last AND legacy_imported=0 ORDER BY news_id LIMIT 100")) {
        foreach ($batch as $entry) {
            $id=$last=(int)$entry['news_id'];
            $db->connection->begin_transaction();
            try {
                $row=$db->queryRows("SELECT S.document_json,N.id FROM club_news_studio S JOIN club_news N ON N.id=S.news_id
                    WHERE S.news_id=$id AND S.legacy_imported=0 FOR UPDATE")[0]??null;
                if (!$row) {
                    $db->connection->commit();
                    continue;
                }
                $doc=json_decode($row['document_json'],true,512,JSON_THROW_ON_ERROR);
                if (!is_array($doc) || !is_array($doc['blocks']??null)) {
                    throw new RuntimeException('Vereinsnews '.$id.' enthält ein unbekanntes Studio-Dokument.');
                }

                // Preserve both sources if an older legacy version already has blocks.
                $existing=$db->queryRows("SELECT COALESCE(MAX(sort_order),-1) last_position,
                    SUM(block_type='hero_image') covers FROM club_news_block WHERE news_id=$id")[0];
                $sort=(int)$existing['last_position']+1;
                $add=static function(string $type,array $content) use ($insert,$id,&$sort): void {
                    $json=json_encode($content,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
                    $insert->bind_param('iiss',$id,$sort,$type,$json);
                    $insert->execute();
                    $sort++;
                };
                $cover=$doc['cover_media']['file']??'';
                if (!$existing['covers'] && preg_match('/^[a-zA-Z0-9_.-]+$/D',$cover)) $add('hero_image',['file'=>$cover]);
                if ($sort<=1 && !empty($doc['tags'])) $add('article_meta',['tags'=>$doc['tags']]);
                if (!empty($doc['subtitle'])) $add('text',['body'=>$doc['subtitle']]);
                foreach ($doc['blocks'] as $index=>$block) {
                    $type=$block['type']??'';
                    if (in_array($type,['heading','pagebreak'],true) && !empty($block['text'])) {
                        $add('heading',['text'=>$block['text'],'level'=>2]);
                    } elseif ($type==='text' && !empty($block['html']??$block['text']??'')) {
                        $html=$block['html']??'';
                        $body=$block['text']??html_entity_decode(strip_tags(preg_replace('~<br\s*/?>|</(?:p|div)>~i',"\n",$html)),ENT_QUOTES,'UTF-8');
                        $add('text',['body'=>trim($body),'studio_html'=>$html]);
                    } elseif ($type==='list' && !empty($block['text'])) {
                        $add('list',['items'=>explode("\n",$block['text'])]);
                    } elseif ($type==='divider') {
                        $add('divider',[]);
                    } elseif (!in_array($type,['shape','space','pagebreak'],true)) {
                        $add('studio_legacy',['index'=>(int)$index]);
                    }
                }
                $db->connection->query("UPDATE club_news_studio SET legacy_imported=1 WHERE news_id=$id");
                $db->connection->commit();
            } catch (Throwable $e) {
                $db->connection->rollback();
                throw new RuntimeException('Studio-Übernahme bei Vereinsnews '.$id.' nicht abgeschlossen.',0,$e);
            }
        }
    }
    $insert->close();
};
