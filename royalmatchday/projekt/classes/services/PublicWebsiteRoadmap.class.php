<?php
require_once __DIR__.'/PublicFeatureCenter.class.php';

final class PublicWebsiteRoadmap {
    public const STATUSES = [
        'planned'=>'Geplant', 'development'=>'In Entwicklung', 'integrated'=>'Integriert',
        'revision'=>'In Überarbeitung', 'partial'=>'Teilweise umgesetzt', 'testing'=>'In Prüfung', 'complete'=>'Fertiggestellt und geprüft', 'deferred'=>'Zurückgestellt', 'cancelled'=>'Eingestellt',
    ];
    public const PRIORITIES = ['low'=>'Niedrig','normal'=>'Normal','high'=>'Hoch','critical'=>'Kritisch'];
    public const PRIVATE_FIELDS = ['issues'=>'Offene Fehler','next'=>'Nächste Arbeiten','tests'=>'Tests und Abnahme'];
    private const PUBLIC_FIELDS = ['id','title','category','description','status','version','updated','post_id','position','feature_keys','public_detail','image','screenshots','icon','published_at'];

    public function __construct(private DbConnection $db, private PublicWebsiteService $site) {}

    public static function blank(): array {
        return [
            'id'=>'','title'=>'','category'=>'','description'=>'','status'=>'planned','priority'=>'normal',
            'version'=>'','updated'=>'','public'=>false,'post_id'=>0,'position'=>1000,
            'issues'=>'','next'=>'','tests'=>'','history'=>[],
            'release'=>'legacy','publish_at'=>0,'planned_for'=>'','pin'=>false,'public_title'=>'','public_summary'=>'',
            'public_detail'=>'','image'=>'','screenshots'=>[],'icon'=>'','feature_keys'=>null,
        ];
    }

    private static function seed(): array {
        static $seed;
        return $seed ??= json_decode(require BASE_FOLDER.'/content/development-roadmap-data.php',true,512,JSON_THROW_ON_ERROR);
    }

    private static function fold(string $value): string {
        return mb_strtolower(trim(preg_replace('/\s+/u',' ',$value)));
    }

    private function stored(bool $lock = false): array {
        $row = $this->site->rows("SELECT content FROM public_site_settings WHERE section='roadmap'".($lock?' FOR UPDATE':''))[0] ?? null;
        return $row ? json_decode($row['content'],true,512,JSON_THROW_ON_ERROR) : [];
    }

    private function state(array $stored, array $seed): array {
        if (($stored['format'] ?? null) === 1) return $stored['entries'];
        $entries = [];
        $seedTitles = [
            'dauerkarten'=>'dauerkarten',
            'langfristige finanzplanung'=>'finanzvorschau',
            'stadionverwaltung'=>'stadion',
            'vereinsgelände 2.0'=>'vereinsgelaende',
            'vereinsmuseum'=>'vereinsmuseum',
            'presse & vereinsnachrichten'=>'medien',
            'langzeitsimulationen'=>'langzeitsimulation',
        ];
        foreach ($seed as $id=>$item) $seedTitles[self::fold($item['title'])] = $id;
        foreach ($stored as $index=>$row) {
            if (!is_array($row) || trim((string) ($row[0] ?? '')) === '') continue;
            [$title,$label,$description] = array_pad($row,3,'');
            $label = trim((string) $label);
            $existingId = $seedTitles[self::fold(PublicWebsiteService::projectBrand($title))] ?? null;
            $id = $existingId && !isset($entries[$existingId]) ? $existingId : 'legacy-'.substr(hash('sha256',$index.'|'.$title),0,20);
            $status = ['fertiggestellt'=>'complete','in testphase'=>'testing'][self::fold($label)]
                ?? array_search(self::fold($label),array_map([self::class,'fold'],self::STATUSES),true);
            $fields = [
                'title'=>PublicWebsiteService::projectBrand($title), 'description'=>PublicWebsiteService::projectBrand((string) $description), 'public'=>true,
                'position'=>(int) $index, 'status'=>$status ?: 'planned',
            ];
            if (!isset($seed[$id])) $fields['category'] = 'Meilensteine';
            if ($id==='finanzvorschau' && $fields['status']==='planned') unset($fields['status'],$fields['description']);
            if (!$status && $label!=='') $fields['next'] = 'Früherer Status: '.PublicWebsiteService::projectBrand($label);
            $entries[$id] = ['fields'=>$fields,'history'=>[]];
        }
        return $entries;
    }

    private function combine(string $id, array $seed, array $state): array {
        $entry = $state[$id] ?? [];
        $data = array_replace(self::blank(),$seed[$id] ?? [],$entry['fields'] ?? []);
        $data['id'] = $id;
        $data['feature_keys']??=PublicFeatureCenter::keys($id);
        if ($id==='finanzvorschau' && $data['status']==='planned' && ($data['updated']??'')<=($seed[$id]['updated']??'')) {
            $data['status']=$seed[$id]['status'];
            $data['description']=$seed[$id]['description'];
        }
        $data['history'] = array_merge($seed[$id]['history'] ?? [],$entry['history'] ?? []);
        if (!empty($entry['fields']['updated'])) $data['updated'] = max($data['updated'],$seed[$id]['updated'] ?? '');
        return $data;
    }

    public function entries(): array {
        $seed = self::seed();
        $state = $this->site->ready() ? $this->state($this->stored(),$seed) : [];
        $entries = [];
        foreach (array_keys($seed+$state) as $id) $entries[$id] = $this->combine($id,$seed,$state);
        uasort($entries,static fn($a,$b)=>[$a['position'],$a['category'],$a['title'],$a['id']] <=> [$b['position'],$b['category'],$b['title'],$b['id']]);
        return $entries;
    }

    public function published(): array {
        return self::publicEntries($this->entries());
    }

    public static function publicEntries(array $entries): array {
        $published=[];
        foreach ($entries as $item) {
            $public=self::presentation($item);
            if ($public) $published[]=$public;
        }
        return $published;
    }

    public static function presentation(array $item,bool $preview=false): ?array {
        $state=$item['release']??'legacy';
        $legacy=$state==='legacy';
        if (!$preview && (!PublicFeatureCenter::visible((bool)$item['public'],$legacy?'public':$state,(int)($item['publish_at']??0),time())
            || $item['status']==='cancelled')) return null;
        if ((!$legacy && empty($item['public_title'])) || !isset(self::STATUSES[$item['status']])) return null;
        $item['title']=($item['public_title']??'') ?: $item['title'];
        $item['description']=$legacy?$item['description']:$item['public_summary'];
        $item['published_at']=(int)($item['publish_at']??0) ?: (strtotime((($item['updated']??'')?:'1970-01-01').' 00:00:00 Europe/Berlin')?:0);
        return array_intersect_key($item,array_fill_keys(self::PUBLIC_FIELDS,true));
    }

    public static function highlights(array $released): array {
        $groups=['complete'=>[],'development'=>[],'planned'=>[]];
        $seed=self::seed();
        $visible=array_column($released,null,'id');
        foreach ($seed as $id=>$entry) {
            $home=$entry['homepage']??[];
            if (!isset($visible[$id]) && !empty($home['public_highlight'])) {
                $visible[$id]=['id'=>$id,'title'=>$home['title'],'status'=>$entry['status'],
                    'updated'=>$home['date']??$entry['updated'],'position'=>$entry['position']];
            }
        }
        foreach ($visible as $item) {
            $id=$item['id'];
            if (in_array($id,['beta','spielerdaten','liveticker'],true)) continue;
            $home=$seed[$id]['homepage']??[];
            $group=match($item['status']) {
                'complete'=>'complete',
                'integrated'=>$home['integrated_group']??'complete',
                'planned'=>'planned',
                'development','revision','testing','partial'=>'development',
                default=>null,
            };
            $group=$home['group']??$group;
            if (!$group) continue;
            if ($id==='testsaison') $group='planned';
            $item['title']=$home['title']??$item['title'];
            $item['highlight_summary']=$home['summary']??'';
            $updated=strtotime((($home['date']??$item['updated']??'')?:'1970-01-01').' 00:00:00 Europe/Berlin')?:0;
            $published=isset($home['date'])?$updated:max($updated,(int)($item['published_at']??0));
            $groups[$group][]=['item'=>$item,'order'=>[$id!=='testsaison',-$published,
                $home['position']??$item['position'],$id]];
        }
        foreach ($groups as &$items) {
            usort($items,static fn($a,$b)=>$a['order']<=>$b['order']);
            $items=array_slice(array_column($items,'item'),0,5);
        }
        unset($items);
        return $groups;
    }

    public static function groups(array $published): array {
        $groups = [];
        foreach ($published as $item) {
            $group = match ($item['status']) {
                'complete'=>'Im Spiel',
                'integrated','partial','development','revision','testing'=>'Aktuell in Arbeit',
                'deferred'=>'Zurückgestellt',
                default=>'Geplant',
            };
            $groups[$group][$item['category']][] = $item;
        }
        return array_replace(array_fill_keys(['Im Spiel','Aktuell in Arbeit','Geplant','Zurückgestellt'],[]),$groups);
    }

    public static function revision(array $entry): string {
        return hash('sha256',json_encode($entry,JSON_THROW_ON_ERROR));
    }

    public static function formValues(array $input): array {
        $fields = self::blank();
        foreach (['title'=>150,'category'=>70,'description'=>800,'version'=>60,'issues'=>2500,'next'=>2500,'tests'=>2500,'updated'=>10] as $key=>$limit) {
            $fields[$key] = mb_substr(trim((string) ($input[$key] ?? '')),0,$limit);
        }
        foreach (['status','priority'] as $key) $fields[$key] = (string) ($input[$key] ?? $fields[$key]);
        foreach (['title','category','description'] as $key) $fields[$key] = PublicWebsiteService::projectBrand($fields[$key]);
        $fields['post_id'] = max(0,(int) ($input['post_id'] ?? 0));
        $fields['position'] = max(0,min(99999,(int) ($input['position'] ?? 1000)));
        $fields['public'] = !empty($input['public']);
        if (array_key_exists('release',$input)) {
            $fields['release']=(string)$input['release'];
            $fields['publish_at']=PublicFeatureCenter::date((string)($input['publication']??''));
            $fields['pin']=!empty($input['pin']);
            foreach (['public_title'=>150,'public_summary'=>700,'public_detail'=>2200,'planned_for'=>7,'icon'=>30] as $key=>$limit) {
                $fields[$key]=mb_substr(trim((string)($input[$key]??'')),0,$limit);
            }
            $fields['feature_keys']=array_values(array_unique(array_filter((array)($input['feature_keys']??[]),'is_string')));
            $raw=trim((string)($input['image']??''));
            $fields['image']=PublicFeatureCenter::image($raw);
            if ($raw && !$fields['image']) throw new InvalidArgumentException('Das Bild ist in der Medienbibliothek nicht verfügbar oder hat einen ungültigen Pfad.');
            $fields['screenshots']=PublicFeatureCenter::media((string)($input['screenshots']??''));
        } else {
            foreach (['release','publish_at','pin','public_title','public_summary','public_detail','planned_for','feature_keys','image','screenshots','icon'] as $key) unset($fields[$key]);
        }
        unset($fields['id'],$fields['history']);
        return $fields;
    }

    public function save(string $id, string $revision, array $input, string $actor): string {
        $fields = self::formValues($input);
        if ($fields['title']==='' || $fields['category']==='' || !isset(self::STATUSES[$fields['status']],self::PRIORITIES[$fields['priority']])) {
            throw new InvalidArgumentException('Bitte Titel, Kategorie, Status und Priorität angeben.');
        }
        if (isset($fields['release'])) {
            $state=$fields['release'];
            if (($state!=='legacy' && !isset(PublicFeatureCenter::STATES[$state]))
                || ($state==='scheduled' && !$fields['publish_at'])
                || ($fields['public'] && in_array($state,['scheduled','public'],true) && ($fields['public_title']==='' || $fields['public_summary']===''))
                || ($fields['planned_for'] && !preg_match('/^[0-9]{4}-(0[1-9]|1[0-2])$/D',$fields['planned_for']))) {
                throw new InvalidArgumentException('Bitte Freigabestatus, öffentliche Texte und Termin prüfen.');
            }
            $categories=(new PublicFeatureCenter($this->site))->categories();
            if (array_diff($fields['feature_keys'],array_keys($categories))) throw new InvalidArgumentException('Eine Feature-Kategorie ist nicht verfügbar.');
        } elseif ($id==='') {
            $fields['release']='internal';
            $fields['public']=false;
        }
        $zone = new DateTimeZone('Europe/Berlin');
        $now = new DateTimeImmutable('now',$zone);
        if ($fields['updated']!=='') {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d',$fields['updated'],$zone);
            if (!$date || $date->format('Y-m-d')!==$fields['updated'] || $date>$now) {
                throw new InvalidArgumentException('Bitte ein gültiges Aktualisierungsdatum bis heute angeben.');
            }
        }
        $seed = self::seed();
        $conn = $this->db->connection;
        $conn->begin_transaction();
        try {
            $this->site->execute("INSERT INTO public_site_settings (section,content) VALUES (?,?) ON DUPLICATE KEY UPDATE section=section",['roadmap','[]']);
            $state = $this->state($this->stored(true),$seed);
            $isNew = $id==='';
            if ($isNew) $id = 'entry-'.bin2hex(random_bytes(12));
            elseif (!isset($seed[$id]) && !isset($state[$id])) throw new InvalidArgumentException('Der Eintrag ist nicht verfügbar.');
            $old = $this->combine($id,$seed,$state);
            if (!$isNew && !hash_equals(self::revision($old),$revision)) {
                throw new RuntimeException('Der Eintrag wurde zwischenzeitlich geändert. Bitte neu öffnen und die Änderungen abgleichen.');
            }
            if ($isNew || self::fold($old['title'])!==self::fold($fields['title']) || self::fold($old['category'])!==self::fold($fields['category'])) {
                foreach (array_keys($seed+$state) as $otherId) {
                    if ($otherId===$id) continue;
                    $other = $this->combine($otherId,$seed,$state);
                    if (self::fold($other['title'])===self::fold($fields['title']) && self::fold($other['category'])===self::fold($fields['category'])) {
                        throw new InvalidArgumentException('In dieser Kategorie gibt es bereits einen Eintrag mit diesem Titel.');
                    }
                }
            }
            if ($fields['post_id'] && $fields['post_id']!==$old['post_id']
                && !$this->site->rows('SELECT id FROM public_site_posts WHERE id='.$fields['post_id'])) {
                throw new InvalidArgumentException('Der ausgewählte Beitrag ist nicht verfügbar.');
            }
            if (($fields['release']??null)==='public' && empty($fields['publish_at'])) $fields['publish_at']=$old['release']==='public' && $old['publish_at'] ? $old['publish_at'] : $now->getTimestamp();
            if ($isNew && ($fields['release']??null)==='legacy') throw new InvalidArgumentException('Bitte einen Freigabestatus für den neuen Eintrag wählen.');
            $changes = [];
            foreach ($fields as $key=>$value) {
                if ($value!==$old[$key]) $changes[$key] = ['from'=>$old[$key],'to'=>$value];
            }
            if ($changes || $isNew) {
                if ($fields['updated']==='' || $fields['updated']===$old['updated']) $fields['updated'] = $now->format('Y-m-d');
                if ($fields['updated']!==$old['updated']) $changes['updated'] = ['from'=>$old['updated'],'to'=>$fields['updated']];
                $baseline = array_replace(self::blank(),$seed[$id] ?? []);
                $overrides = [];
                foreach ($fields as $key=>$value) {
                    if ($value!==$baseline[$key]) $overrides[$key] = $value;
                }
                $history = $state[$id]['history'] ?? [];
                $history[] = ['at'=>$now->format(DATE_ATOM),'actor'=>$actor,'changes'=>$changes];
                $state[$id] = ['fields'=>$overrides,'history'=>$history];
                $this->site->saveSettings('roadmap',['format'=>1,'entries'=>$state]);
            }
            $conn->commit();
            return $id;
        } catch (Throwable $error) {
            $conn->rollback();
            throw $error;
        }
    }
}
