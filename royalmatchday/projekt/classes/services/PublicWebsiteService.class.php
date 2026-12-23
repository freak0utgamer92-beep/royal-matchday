<?php

final class PublicWebsiteService {
    public const MAX_POST_BODY_BYTES = 400000;
    private const POST_CATEGORIES = ['Allgemein','Entwicklertagebuch','Features','Updates'];
    private $db;
    private $website;

    public function __construct(DbConnection $db, $website) {
        $this->db = $db;
        $this->website = $website;
    }

    public static function escape($value): string {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function url(string $value): string {
        $value = trim($value);
        if (preg_match('~[\x00-\x20\x7f\\\\]~', $value)) return '';
        if (preg_match('~^https?://~i', $value)) {
            return filter_var($value, FILTER_VALIDATE_URL) ? $value : '';
        }
        return preg_match('~^(?:[a-zA-Z0-9_/-]|[?])[^:]*$~D', $value)
            && !str_starts_with($value, '//') && !preg_match('~(?:^|/)\.\.(?:/|$)~', $value) ? $value : '';
    }

    public static function image(string $value): string {
        return preg_match('~^(?:img/[a-zA-Z0-9_/-]+\.(?:webp|png|jpe?g)|[?]page=public-media&id=[1-9][0-9]*)$~iD', $value)
            && (!str_starts_with($value, 'img/') || is_file(BASE_FOLDER.'/'.$value)) ? $value : '';
    }

    public static function postSlug(string $title): string {
        $title = strtr(mb_strtolower(trim($title)),['ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss']);
        $ascii = iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$title);
        $slug = preg_replace('/[^a-z0-9]+/','-',$ascii !== false ? $ascii : $title);
        return trim(substr(trim($slug,'-'),0,150),'-') ?: 'beitrag';
    }

    public static function categories(): array {
        return self::POST_CATEGORIES;
    }

    public function rows(string $sql): array {
        $result = $this->db->connection->query($sql);
        if (!$result) throw new RuntimeException($this->db->connection->error);
        try {
            return $result->fetch_all(MYSQLI_ASSOC);
        } finally {
            $result->free();
        }
    }

    public function execute(string $sql, array $values): int {
        $statement = $this->db->connection->prepare($sql);
        if (!$statement) throw new RuntimeException('Die Daten konnten nicht gespeichert werden.');
        try {
            if (!$statement->bind_param(str_repeat('s',count($values)), ...$values) || !$statement->execute()) {
                throw new RuntimeException('Die Daten konnten nicht gespeichert werden.');
            }
            return $statement->affected_rows;
        } finally {
            $statement->close();
        }
    }
    public function escapeSql(string $value): string {
        return $this->db->connection->real_escape_string($value);
    }

    public function tableExists(string $table): bool {
        $name = strtr($table, ['_'=>'\\_', '%'=>'\\%']);
        return (bool) $this->rows("SHOW TABLES LIKE '".$this->escapeSql($name)."'");
    }

    public static function clubSize(int $marketValue): string {
        return $marketValue >= 200000000 ? 'Groß' : ($marketValue >= 50000000 ? 'Mittel' : 'Klein');
    }

    public function ready(): bool {
        return (bool) $this->rows("SHOW TABLES LIKE 'public\\_site\\_settings'");
    }

    public static function projectBrand(string $text): string {
        return preg_replace('/\b(?:Blueprint\s+FM|Konzept\s+FM|Football\s+To\s+Glory)\b/iu',getConfig('projectname'),$text) ?? $text;
    }

    private static function normalizeEditorialBrand(array $content): array {
        array_walk_recursive($content,static function (&$value): void {
            if (is_string($value)) $value = self::projectBrand($value);
        });
        return $content;
    }

    public function settings(): array {
        $defaults = require BASE_FOLDER.'/content/public-website-defaults.php';
        if (!$this->ready()) return $defaults;
        foreach ($this->rows("SELECT section,content FROM public_site_settings WHERE section<>'roadmap'") as $row) {
            $content = json_decode($row['content'], true);
            if (isset($defaults[$row['section']]) && is_array($content)) {
                if ($row['section']==='home' && !isset($content['module_options'])) {
                    $content['modules'] = array_values(array_unique(array_merge(['hero','project'],$content['modules'] ?? [],['world','roadmap','faq','community'])));
                    $content['module_options'] = [];
                }
                if ($row['section']==='features') {
                    foreach ($content as &$feature) {
                        if (($feature[0] ?? '')==='transfers' && ($feature[3] ?? '')==='img/campus-center/office.webp') {
                            $feature[3] = 'img/public-website-transfers.webp';
                        }
                    }
                    unset($feature);
                }
                $defaults[$row['section']] = in_array($row['section'],['faq','home','features','project','links'],true)
                    ? self::normalizeEditorialBrand($content) : $content;
            }
        }
        return $defaults;
    }

    public function saveSettings(string $section, array $value): void {
        if (in_array($section,['faq','home','features','project','links'],true)) $value = self::normalizeEditorialBrand($value);
        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $this->execute(
            "INSERT INTO public_site_settings (section,content) VALUES (?,?) ON DUPLICATE KEY UPDATE content=?",
            [$section,$json,$json]
        );
    }

    public function updateSetting(string $section,callable $change): void {
        $connection=$this->db->connection;
        $connection->begin_transaction();
        try {
            $this->execute("INSERT INTO public_site_settings (section,content) VALUES (?,?) ON DUPLICATE KEY UPDATE section=section",[$section,'{}']);
            $value=$this->rows("SELECT content FROM public_site_settings WHERE section='".$this->escapeSql($section)."' FOR UPDATE")[0]['content'];
            $this->saveSettings($section,$change(json_decode($value,true,512,JSON_THROW_ON_ERROR)));
            $connection->commit();
        } catch (Throwable $error) {
            $connection->rollback();
            throw $error;
        }
    }

    public function posts(bool $admin = false, string $slug = '', bool $withBody = true, int $limit = 0, int $id = 0): array {
        if (!$this->ready()) return [];
        $details = $this->tableExists('public_site_post_details');
        $where = $admin ? '1=1' : "visibility='public' AND status IN ('published','scheduled') AND publish_at>0 AND publish_at<=".time();
        if ($details) $where .= $admin ? ' AND COALESCE(D.archived,0)<2' : ' AND COALESCE(D.archived,0)=0';
        if ($slug !== '') $where .= " AND slug='".$this->escapeSql($slug)."'";
        if ($id > 0) $where .= " AND P.id=".$id;
        $body = $withBody ? ",body" : "";
        $order = $limit ? "featured DESC,publish_at DESC,P.id DESC LIMIT ".(int) $limit : "publish_at DESC,P.id DESC";
        $join = $details ? ' LEFT JOIN public_site_post_details D ON D.post_id=P.id' : '';
        $extra = $details ? ",COALESCE(D.forum_url,'') AS forum_url,COALESCE(D.archived,0) AS archived" : ",'' AS forum_url,0 AS archived";
        return $this->rows("SELECT P.id,slug,title,category,author,summary,cover,status,visibility,publish_at,featured$body$extra
            FROM public_site_posts P$join WHERE $where ORDER BY $order");
    }

    private static function richTextStyle(string $style): array {
        $rules = [
            'text-align' => '/^(?:left|center|right|justify|start|end)$/D',
            'font-weight' => '/^(?:[1-9]00|normal|bold|bolder|lighter)$/D',
            'font-style' => '/^(?:italic|oblique|normal)$/D',
            'font-size' => '/^(?:[89]|[1-6][0-9]|7[0-2])(?:\.[0-9]{1,2})?(?:px|pt)$/D',
            'text-decoration' => '/^(?:underline|line-through|none)(?: (?:underline|line-through))?$/D',
            'text-decoration-line' => '/^(?:underline|line-through|none)(?: (?:underline|line-through))?$/D',
            'color' => '/^(?:#[0-9a-f]{3}|#[0-9a-f]{6}|rgb\([0-9 ,]{5,20}\))$/D',
            'white-space' => '/^(?:pre|pre-wrap|pre-line|break-spaces|normal)$/D',
        ];
        $accepted = [];
        foreach (explode(';',$style) as $declaration) {
            [$name,$value] = array_pad(explode(':',$declaration,2),2,'');
            $name = strtolower(trim($name));
            $value = strtolower(trim($value));
            if (isset($rules[$name]) && preg_match($rules[$name],$value)) $accepted[] = $name.':'.$value;
        }
        return $accepted;
    }

    private static function inlineImage(string $src): string {
        $src = trim($src);
        if (str_starts_with($src,'//')) $src = 'https:'.$src;
        return self::image($src) ?: (strlen($src)<=2000 && preg_match(
            '~^https://(?:static|images)\.wixstatic\.com/media/[a-zA-Z0-9_.\~%=-]+\.(?:jpe?g|png|webp|gif|avif)(?:/v1/[a-zA-Z0-9_.\~%/,=-]+)?(?:\?[a-zA-Z0-9_.\~%&,=+-]*)?$~iD',$src
        ) ? $src : '');
    }

    private static function isCopiedParagraphBlock(DOMElement $node, array $styles, bool $paste): bool {
        if ($node->getAttribute('class')==='pw-copied-paragraph-block') return true;
        // Earlier pastes kept Chromium's white-space style but stripped Wix's block attribute.
        if (!in_array('white-space:break-spaces',$styles,true) && !($paste && $node->hasAttribute('data-breakout'))) return false;
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement && in_array(strtolower($child->tagName),['p','h1','h2','h3','h4','h5','h6'],true)) return true;
        }
        return false;
    }

    public static function cleanHtml(string $html, ?callable $previewImage = null, bool $paste = false): string {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->loadHTML('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $body = $doc->getElementsByTagName('body')->item(0);
        if (!$body) return '';
        $allowed = ['p','div','span','br','h1','h2','h3','h4','h5','h6','ul','ol','li','strong','b','em','i','u','s','strike','del','sup','sub','blockquote','a','img','figure','figcaption','table','caption','tbody','thead','tfoot','tr','th','td','pre','code','hr','aside','iframe','video','progress'];
        $walk = static function (DOMNode $root) use (&$walk,$allowed,$previewImage,$paste): string {
            $result = '';
            foreach ($root->childNodes as $node) {
                if ($node instanceof DOMText) {
                    $result .= self::escape($node->nodeValue);
                    continue;
                }
                if (!$node instanceof DOMElement) continue;
                $tag = strtolower($node->tagName);
                if (in_array($tag, ['script','style','svg','math','object','template','noscript'], true)) continue;
                if ($paste && $node->getAttribute('role')==='heading' && preg_match('/^[1-6]$/D',$node->getAttribute('aria-level'))) {
                    $tag = 'h'.$node->getAttribute('aria-level');
                }
                $text = $walk($node);
                if (!in_array($tag, $allowed, true)) {
                    $result .= $text;
                    continue;
                }
                $styles = self::richTextStyle($node->getAttribute('style'));
                $style = $styles ? ' style="'.self::escape(implode(';',$styles)).'"' : '';
                if ($tag === 'img') {
                    $src = self::inlineImage($node->getAttribute('src'));
                    if ($src === '') {
                        foreach (['data-public-src','data-src','data-lazy-src','data-original'] as $attribute) {
                            if ($src = self::inlineImage($node->getAttribute($attribute))) break;
                        }
                    }
                    if ($src === '') {
                        foreach (['srcset','data-srcset'] as $attribute) {
                            // Wix URLs can contain commas inside their transformation parameters.
                            foreach (preg_split('/,\s+(?=(?:https?:)?\/\/)/i',trim($node->getAttribute($attribute))) as $candidate) {
                                if ($src = self::inlineImage(preg_split('/\s+/',$candidate)[0])) break 2;
                            }
                        }
                    }
                    if ($src !== '') {
                        $localPreview = $previewImage && !str_starts_with($src,'https://');
                        $shown = $localPreview ? $previewImage($src) : $src;
                        $reference = $localPreview ? ' data-public-src="'.self::escape($src).'"' : '';
                        $width = $node->getAttribute('data-pw-width');
                        $size = '';
                        if (preg_match('/^(?:[1-9][0-9]?|100)$/D',$width)) {
                            $size = ' data-pw-width="'.$width.'" style="width:'.$width.'%;height:auto"';
                        } elseif (preg_match('/(?:^|;)\s*width:\s*([0-9]{1,4}(?:\.[0-9]{1,2})?)(px|%)\s*(?:;|$)/i',$node->getAttribute('style'),$match)) {
                            $size = ' style="width:'.min($match[2]==='%' ? 100 : 4096,(float) $match[1]).strtolower($match[2]).';height:auto"';
                        } elseif (preg_match('/^[1-9][0-9]{0,3}$/D',$node->getAttribute('width'))) {
                            $size = ' width="'.min(4096,(int) $node->getAttribute('width')).'"';
                        }
                        $result .= '<img src="'.self::escape($shown).'"'.$reference.$size.' alt="'.self::escape($node->getAttribute('alt')).'" loading="lazy" referrerpolicy="no-referrer">';
                    }
                } elseif ($tag === 'a') {
                    $href = self::url($node->getAttribute('href'));
                    $result .= $href ? '<a href="'.self::escape($href).'"'.$style.'>'.$text.'</a>' : $text;
                } elseif ($tag === 'video') {
                    foreach (['src','data-public-src'] as $attribute) {
                        $src = $node->getAttribute($attribute);
                        if (PublicWebsiteVideo::previewPath($src) !== '') {
                            $reference = $previewImage ? ' data-public-src="'.self::escape($src).'"' : '';
                            $shown = $previewImage ? $previewImage($src) : $src;
                            $result .= '<video class="pw-article-video" controls playsinline preload="metadata" src="'.self::escape($shown).'"'.$reference.'></video>';
                            break;
                        }
                    }
                } elseif ($tag === 'iframe') {
                    $src = $node->getAttribute('src');
                    if (!$paste && preg_match('~^https://(?:www\\.youtube-nocookie\\.com/embed/[a-zA-Z0-9_-]{11}|player\\.vimeo\\.com/video/[0-9]{1,14})$~D',$src)) {
                        $result .= '<iframe class="pw-article-video" src="'.self::escape($src).'" title="Video zum Beitrag" loading="lazy" referrerpolicy="no-referrer" allowfullscreen></iframe>';
                    }
                } elseif ($tag==='progress') {
                    $value = max(0,min(100,(int)$node->getAttribute('value')));
                    $result .= '<progress max="100" value="'.$value.'" aria-label="Anteil in Prozent">'.$value.' %</progress>';
                } elseif (in_array($tag, ['br','hr'], true)) {
                    $result .= '<'.$tag.'>';
                } else {
                    $attrs = '';
                    if (in_array($node->getAttribute('class'),['pw-article-gallery','pw-infobox','pw-databars'],true)) {
                        $attrs .= ' class="'.self::escape($node->getAttribute('class')).'"';
                    } elseif ($tag==='div' && self::isCopiedParagraphBlock($node,$styles,$paste)) {
                        $attrs .= ' class="pw-copied-paragraph-block"';
                    }
                    if ($tag==='ol' && preg_match('/^-?[0-9]{1,6}$/D',$node->getAttribute('start'))) {
                        $attrs .= ' start="'.(int) $node->getAttribute('start').'"';
                    }
                    if ($tag==='td' || $tag==='th') {
                        foreach (['colspan','rowspan'] as $attribute) {
                            $count = (int) $node->getAttribute($attribute);
                            if ($count>1 && $count<=100) $attrs .= ' '.$attribute.'="'.$count.'"';
                        }
                    }
                    if ($tag==='span' && $attrs==='' && $style==='') $result .= $text;
                    else $result .= '<'.$tag.$attrs.$style.'>'.$text.'</'.$tag.'>';
                }
            }
            return $result;
        };
        return $walk($body);
    }

    private function snapshot(int $id, int $editor): ?array {
        $row = $this->rows("SELECT P.*,COALESCE(D.forum_url,'') AS forum_url,COALESCE(D.archived,0) AS archived
            FROM public_site_posts P LEFT JOIN public_site_post_details D ON D.post_id=P.id WHERE P.id=".$id." FOR UPDATE")[0] ?? null;
        if ($row) {
            $values = json_encode($row,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
            $this->execute('INSERT INTO public_site_revisions (post_id,editor_id,saved_at,snapshot) VALUES (?,?,?,?)',[$id,$editor,time(),$values]);
        }
        return $row;
    }

    public function savePost(array $input, string $status, int $editor = 0): int {
        if (!$this->tableExists('public_site_post_details')) return $this->writePost($input,$status);
        $forum = self::url((string) ($input['forum_url'] ?? ''));
        $id = max(0,(int) ($input['id'] ?? 0));
        $conn = $this->db->connection;
        $conn->begin_transaction();
        try {
            $previous = $id ? $this->snapshot($id,$editor) : null;
            if ($id && (!$previous || (int)$previous['archived']===2)) throw new RuntimeException('Der Beitrag ist nicht mehr verfügbar.');
            if ($previous && (int) $previous['publish_at']>0 && $previous['slug']!==($input['slug'] ?? '')) {
                throw new RuntimeException('Die URL-Kennung eines veröffentlichten oder geplanten Beitrags bleibt erhalten.');
            }
            if ($previous && (int) $previous['publish_at']>0) unset($input['slug_auto']);
            $id = $this->writePost($input,$status);
            if ($status==='published' && !empty($input['featured']) && ($input['visibility'] ?? '')==='public') {
                $this->execute("UPDATE public_site_posts SET featured=0 WHERE id<>? AND status='published' AND visibility='public'",[$id]);
            }
            $this->execute("INSERT INTO public_site_post_details (post_id,forum_url,archived) VALUES (?,?,0)
                ON DUPLICATE KEY UPDATE forum_url=?,archived=0",[$id,$forum,$forum]);
            MailboxNewsDeliveryService::saveOptions($this->db,$id,$input);
            $conn->commit();
            return $id;
        } catch (Throwable $e) {
            $conn->rollback();
            throw $e;
        }
    }

    public function transitionPost(int $id, int $editor, string $operation, int $revision = 0): void {
        if (!$this->tableExists('public_site_post_details') || !$id) throw new RuntimeException('Der Beitrag ist nicht verfügbar.');
        if (!in_array($operation,['archive','delete','restore'],true)) throw new InvalidArgumentException('Unbekannte Beitragsaktion.');
        $conn = $this->db->connection;
        $conn->begin_transaction();
        try {
            $previous = $this->snapshot($id,$editor);
            if (!$previous || (int)$previous['archived']===2) throw new RuntimeException('Der Beitrag ist nicht verfügbar.');
            if ($operation==='restore') {
                $row = $this->rows("SELECT snapshot FROM public_site_revisions WHERE post_id=".$id." AND id=".$revision)[0] ?? [];
                $values = json_decode($row['snapshot'] ?? '',true);
                if (!$values) throw new RuntimeException('Diese Version ist nicht vorhanden.');
                $this->execute("UPDATE public_site_posts SET title=?,category=?,author=?,summary=?,body=?,cover=?,
                    status='draft',visibility=?,featured=? WHERE id=?",
                    [$values['title'],$values['category'],$values['author'],$values['summary'],self::cleanHtml($values['body']),
                    self::image($values['cover']),$values['visibility'],$values['featured'],$id]);
                $archived = 0;
                $forum = self::url($values['forum_url']);
            } else {
                $archived = $operation==='delete' ? 2 : 1;
                $forum = $previous['forum_url'];
            }
            $this->execute("INSERT INTO public_site_post_details (post_id,forum_url,archived) VALUES (?,?,?)
                ON DUPLICATE KEY UPDATE forum_url=?,archived=?",[$id,$forum,$archived,$forum,$archived]);
            if ($operation==='delete') {
                $this->execute("UPDATE public_site_posts SET status='draft',visibility='private',featured=0 WHERE id=?",[$id]);
                if ($this->tableExists('public_site_autosaves')) {
                    $this->execute('DELETE FROM public_site_autosaves WHERE post_id=?',[$id]);
                }
            }
            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            throw $e;
        }
    }

    public function revisions(int $id): array {
        if (!$id || !$this->tableExists('public_site_revisions')) return [];
        return $this->rows("SELECT R.id,R.saved_at,A.name AS editor FROM public_site_revisions R LEFT JOIN admin A ON A.id=R.editor_id
            WHERE R.post_id=".$id." ORDER BY R.id DESC LIMIT 40");
    }

    private function writePost(array $input, string $status): int {
        $id = max(0, (int) ($input['id'] ?? 0));
        $slug = trim((string) ($input['slug'] ?? ''));
        $title = trim((string) ($input['title'] ?? ''));
        $category = (string) ($input['category'] ?? '');
        if (($slug==='' || !empty($input['slug_auto'])) && $title!=='') {
            $base = self::postSlug($title);
            $slug = $base;
            for ($suffix=2; $this->rows("SELECT id FROM public_site_posts WHERE slug='".$slug."' AND id<>".$id); $suffix++) {
                $ending = '-'.$suffix;
                $slug = rtrim(substr($base,0,150-strlen($ending)),'-').$ending;
            }
        }
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug) || strlen($slug)>150
            || $title==='' || mb_strlen($title)>200 || !in_array($category, self::categories(), true)) {
            throw new InvalidArgumentException('Bitte Titel, Kategorie und eine eindeutige URL-Kennung aus Kleinbuchstaben und Zahlen angeben.');
        }
        if (!in_array($status, ['draft','scheduled','published'], true)) throw new InvalidArgumentException('Unbekannter Beitragsstatus.');
        $rawBody = (string) ($input['body'] ?? '');
        if (strlen($rawBody)>self::MAX_POST_BODY_BYTES) throw new InvalidArgumentException('Der Beitrag ist zu lang.');
        $body = self::cleanHtml($rawBody);
        if ($status !== 'draft' && trim(strip_tags($body)) === '') throw new InvalidArgumentException('Bitte zuerst einen Beitragstext eingeben.');
        $publishAt = 0;
        if ($status==='draft' && $id) {
            $old = $this->rows("SELECT publish_at FROM public_site_posts WHERE id=".$id)[0] ?? [];
            $publishAt = (int) ($old['publish_at'] ?? 0);
        }
        if ($status === 'scheduled') {
            $zone = new DateTimeZone('Europe/Berlin');
            $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', (string) ($input['publish_at'] ?? ''), $zone);
            if (!$date || $date->format('Y-m-d\TH:i') !== ($input['publish_at'] ?? '') || $date->getTimestamp()<=time()) {
                throw new InvalidArgumentException('Bitte einen zukünftigen Veröffentlichungstermin (Europe/Berlin) angeben.');
            }
            $publishAt = $date->getTimestamp();
        } elseif ($status === 'published') {
            $publishAt = time();
            if ($id) {
                $old = $this->rows("SELECT publish_at,status FROM public_site_posts WHERE id=".$id)[0] ?? [];
                if ((int) ($old['publish_at'] ?? 0)>0 && (int) $old['publish_at']<=time()) $publishAt = (int) $old['publish_at'];
            }
        }
        $cover = self::image(trim((string) ($input['cover'] ?? '')));
        if ($cover === '' && !empty($input['cover'])) throw new InvalidArgumentException('Bitte ein Bild aus der Medienbibliothek wählen.');
        $values = [$slug,$title,$category,mb_substr(trim((string) ($input['author'] ?? '')),0,100),
            mb_substr(trim((string) ($input['summary'] ?? '')),0,500),$body,$cover,$status,
            ($input['visibility'] ?? '') === 'private' ? 'private' : 'public',$publishAt,empty($input['featured']) ? 0 : 1];
        $conn = $this->db->connection;
        if ($id) {
            $this->execute("UPDATE public_site_posts SET slug=?,title=?,category=?,author=?,summary=?,body=?,cover=?,status=?,visibility=?,publish_at=?,featured=? WHERE id=?", [...$values,$id]);
            return $id;
        }
        $this->execute("INSERT INTO public_site_posts (slug,title,category,author,summary,body,cover,status,visibility,publish_at,featured) VALUES (?,?,?,?,?,?,?,?,?,?,?)", $values);
        return (int) $conn->insert_id;
    }

    public function upload(array $file, string $category, bool $public): int {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])
            || $file['size']>5*1024*1024 || !in_array($category, ['Titelbilder','Screenshots','Projektgrafiken'],true)) {
            throw new InvalidArgumentException('Bitte ein Bild bis 5 MB und eine Medienkategorie wählen.');
        }
        if (!function_exists('imagewebp')) throw new RuntimeException('Der Server benötigt PHP-GD mit WebP-Unterstützung.');
        $info = @getimagesize($file['tmp_name']);
        if (!$info || $info[0]*$info[1]>16000000 || !in_array($info[2], [IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP],true)) {
            throw new InvalidArgumentException('Zulässig sind JPG, PNG und WebP mit maximal 16 Megapixeln.');
        }
        $image = @imagecreatefromstring(file_get_contents($file['tmp_name']));
        if (!$image) throw new InvalidArgumentException('Die Bilddatei ist beschädigt.');
        if (imagesx($image)>1920) $image = imagescale($image,1920);
        ob_start();
        $encoded = $image && imagewebp($image,null,86);
        $bytes = ob_get_clean();
        if (!$encoded || !$bytes) throw new RuntimeException('Das Bild konnte nicht verarbeitet werden.');
        $title = mb_substr(basename((string) $file['name']),0,150);
        $this->execute("INSERT INTO public_site_media (title,category,image,public) VALUES (?,?,?,?)", [$title,$category,$bytes,(int) $public]);
        return (int) $this->db->connection->insert_id;
    }

    public function saveVideo(string $title,string $mime,string $bytes): int {
        $this->execute('INSERT INTO public_site_video (title,mime,bytes) VALUES (?,?,?)',[$title,$mime,$bytes]);
        return (int)$this->db->connection->insert_id;
    }

    public function videoUsages(int $id): bool {
        if (!$this->ready()) return false;
        $ref = $this->escapeSql('src="'.self::escape(PublicWebsiteVideo::reference($id)).'"');
        return (bool)$this->rows("SELECT P.id FROM public_site_posts P
            LEFT JOIN public_site_post_details D ON D.post_id=P.id
            WHERE P.body LIKE '%$ref%' AND P.visibility='public' AND P.status IN ('published','scheduled')
            AND P.publish_at>0 AND P.publish_at<=".time()." AND COALESCE(D.archived,0)=0 LIMIT 1");
    }

    public function mediaDetails(int $id): array {
        if (!$this->tableExists('public_site_media_details')) return [];
        return $this->rows("SELECT * FROM public_site_media_details WHERE media_id=".$id)[0] ?? [];
    }

    public function mediaUsages(int $id, bool $publicOnly): array {
        if (!$this->ready() || $id<1) return [];
        $ref = '?page=public-media&id='.$id;
        $where = "WHERE (P.cover='".$this->escapeSql($ref)."' OR P.body LIKE '%".
            $this->escapeSql('src="'.self::escape($ref).'"')."%')";
        if ($publicOnly) $where .= " AND P.visibility='public' AND P.status IN ('published','scheduled') AND P.publish_at>0 AND P.publish_at<=".time();
        $join = '';
        if ($this->tableExists('public_site_post_details')) {
            $join = ' LEFT JOIN public_site_post_details D ON D.post_id=P.id';
            $where .= $publicOnly ? ' AND COALESCE(D.archived,0)=0' : ' AND COALESCE(D.archived,0)<2';
        }
        $matches = array_column($this->rows("SELECT P.title FROM public_site_posts P".$join.' '.$where),'title');
        $settings = $this->settings();
        if ($settings['home']['image']===$ref && (!$publicOnly || in_array('hero',$settings['home']['modules'],true))) $matches[] = 'Startseiten-Hero';
        require_once __DIR__.'/PublicFeatureCenter.class.php';
        $roadmap=new PublicWebsiteRoadmap($this->db,$this);
        $features=new PublicFeatureCenter($this);
        foreach ($features->categories() as $item) {
            if ($publicOnly && !PublicFeatureCenter::visible($item['visible'],$item['state'],$item['publish_at'],time())) continue;
            if ($item['image']===$ref || in_array($ref,$item['screenshots'],true)) $matches[]=$item['title'];
        }
        foreach ($publicOnly?$roadmap->published():$roadmap->entries() as $item) {
            if (($item['image']??'')===$ref || in_array($ref,$item['screenshots']??[],true)) $matches[]=$item['title'];
        }
        return $matches;
    }

    public function leagues(bool $ensureSchema = true): array {
        if ($ensureSchema) LeagueVisibilityService::ensureSchema($this->db);
        $countryCode = $ensureSchema || $this->rows("SHOW COLUMNS FROM liga LIKE 'country_code'") ? 'L.country_code' : "''";
        return $this->rows("SELECT L.id,L.name,L.land,$countryCode AS country_code,L.logo,L.league_level,COUNT(V.id) AS clubs
            FROM liga L LEFT JOIN verein V ON V.liga_id=L.id AND V.status=1 AND V.nationalteam<>'1' AND COALESCE(V.is_reserve,0)=0
            WHERE ".LeagueVisibilityService::publicLeagueWhere('L')." AND COALESCE(L.is_reserve,0)=0
            GROUP BY L.id,L.name,L.land,L.logo,L.league_level".($countryCode==='L.country_code'?',L.country_code':'')." ORDER BY L.land,L.name");
    }

    public function clubs(array $leagues): array {
        $public = array_column($leagues, null, 'id');
        $groups = TeamsDataService::getTeamsWithoutUser($this->website, $this->db, null, true);
        if (!$groups) return [];
        $clubs = [];
        $reservations = $this->settings()['project']['reservations'] ?? [];
        foreach (array_merge(...array_values($groups)) as $club) {
            if (!isset($public[$club['league_id']])) continue;
            $availability = ClubTakeoverApplicationService::getAvailability($this->db, $club, $club['squad_marketvalue']);
            $applicationClosed = $availability['mode']==='application' && !empty($availability['deadline_at'])
                && (int) $availability['deadline_at'] < getNowAsTimestamp();
            $reservation = (int) ($reservations[$club['team_id']] ?? 0);
            $club['availability'] = $reservation>time() ? 'reserved' : ($applicationClosed ? 'locked' : $availability['mode']);
            $club['deadline'] = $reservation>time() ? 'Reserviert bis '.date('d.m.Y',$reservation)
                : ($availability['mode']==='application' ? ($availability['deadline_label'] ?? '') : '');
            $value = (int) $club['squad_marketvalue'];
            $club['size'] = self::clubSize($value);
            $clubs[] = $club;
        }
        return $clubs;
    }

    public function competitions(): array {
        return $this->rows("SELECT F.id,F.name,C.logo FROM federation_competition F
            LEFT JOIN cup C ON C.name=F.name WHERE F.competition_type='international' ORDER BY F.name");
    }

    public function publicManagerWhere(): string {
        $managerWhere = "status=1 AND COALESCE(nick,'')<>'' AND COALESCE(email,'')<>'' AND LOWER(email) NOT LIKE '%.invalid'";
        $excluded = array_values(array_filter(array_map('intval',$this->settings()['project']['excluded_users'] ?? []),static fn($id)=>$id>0));
        if ($excluded) $managerWhere .= ' AND id NOT IN ('.implode(',',$excluded).')';
        foreach (['is_test','is_test_account','is_system','is_system_account','deleted_at','exclude_from_public_stats'] as $column) {
            $exists = $this->rows("SHOW COLUMNS FROM user LIKE '".$column."'");
            if ($exists) $managerWhere .= " AND COALESCE(`".$column."`,0)=0";
        }
        return $managerWhere;
    }

    public function managerCount(): int {
        return (int)($this->rows('SELECT COUNT(*) AS n FROM user WHERE '.$this->publicManagerWhere())[0]['n'] ?? 0);
    }

    public function stats(array $leagues, array $competitions, array $season = []): array {
        $visible = LeagueVisibilityService::publicLeagueWhere('L');
        $clubIds = "SELECT V.id FROM verein V INNER JOIN liga L ON L.id=V.liga_id WHERE ".$visible;
        $dateWhere = empty($season['start_date']) ? '' : ' AND T.datum >= '.(int) $season['start_date']
            .(empty($season['end_date']) ? '' : ' AND T.datum <= '.(int) $season['end_date']);
        $managerWhere = $this->publicManagerWhere();
        return [
            'managers' => (int) ($this->rows("SELECT COUNT(*) AS n FROM user WHERE ".$managerWhere)[0]['n'] ?? 0),
            'active' => (int) ($this->rows("SELECT COUNT(*) AS n FROM user WHERE ".$managerWhere." AND lastonline>=".(time()-30*86400))[0]['n'] ?? 0),
            'clubs' => array_sum(array_column($leagues,'clubs')),
            'competitions' => count($leagues)+count($competitions),
            'countries' => count(array_unique(array_filter(array_column($leagues,'land')))),
            'matches' => (int) ($this->rows("SELECT COUNT(*) AS n FROM spiel S WHERE S.berechnet='1'
                AND S.home_verein IN ($clubIds) AND S.gast_verein IN ($clubIds)")[0]['n'] ?? 0),
            'transfers' => (int) ($this->rows("SELECT COUNT(*) AS n FROM transfer T WHERE T.seller_club_id IN ($clubIds) AND T.buyer_club_id IN ($clubIds)".$dateWhere)[0]['n'] ?? 0),
            'online' => (int) ($this->rows("SELECT COUNT(*) AS n FROM user WHERE ".$managerWhere." AND lastonline>=".(UsersDataService::getOnlineTimeBoundary()))[0]['n'] ?? 0),
        ];
    }
}

