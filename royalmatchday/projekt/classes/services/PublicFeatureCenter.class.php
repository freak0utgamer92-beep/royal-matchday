<?php
require_once __DIR__.'/PublicWebsiteRoadmap.class.php';

final class PublicFeatureCenter {
    public const STATES=['internal'=>'Intern','draft'=>'Entwurf','ready'=>'Zur Veröffentlichung bereit',
        'scheduled'=>'Veröffentlichung geplant','public'=>'Öffentlich','archived'=>'Archiviert'];

    public function __construct(private PublicWebsiteService $site) {}

    public static function seed(): array {
        return require BASE_FOLDER.'/content/public-feature-seed.php';
    }

    public static function visible(bool $visible,string $state,int $date,int $now): bool {
        return $visible && (($state==='public' && (!$date || $date<=$now)) || ($state==='scheduled' && $date>0 && $date<=$now));
    }

    public static function keys(string $roadmapId): array {
        $keys=[];
        foreach (self::seed() as $key=>$row) if (in_array($roadmapId,$row[4],true)) $keys[]=$key;
        return $keys;
    }

    public static function image(string $value): string {
        if (preg_match('~^media/fmtv/awards/[a-z0-9-]+\.webp$~D',$value) && is_file(BASE_FOLDER.'/'.$value)) return $value;
        return PublicWebsiteService::image($value);
    }

    public static function date(string $value): int {
        if ($value==='') return 0;
        $date=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$value,new DateTimeZone('Europe/Berlin'));
        if (!$date || $date->format('Y-m-d\TH:i')!==$value) throw new InvalidArgumentException('Bitte einen gültigen Veröffentlichungstermin angeben.');
        return $date->getTimestamp();
    }

    public static function formattedDate(int $time): string {
        return $time ? (new DateTimeImmutable('@'.$time))->setTimezone(new DateTimeZone('Europe/Berlin'))->format('Y-m-d\TH:i') : '';
    }

    public static function media(string $value): array {
        $items=[];
        foreach (preg_split('/\R/u',$value) as $path) {
            $path=trim($path);
            if ($path==='') continue;
            $media=self::image($path);
            if (!$media || count($items)>=12) throw new InvalidArgumentException('Bitte höchstens zwölf gültige Bildpfade angeben.');
            $items[$media]=$media;
        }
        return array_values($items);
    }

    public static function blank(): array {
        return ['slug'=>'','title'=>'','summary'=>'','detail'=>'','image'=>'','screenshots'=>[],'icon'=>'features',
            'state'=>'draft','visible'=>true,'publish_at'=>0,'sort'=>100,'post_ids'=>[]];
    }

    public function categories(): array {
        $options=$this->site->settings()['features'];
        $legacy=array_column($options,null,0);
        $categories=[];
        $seed=self::seed();
        foreach ($seed as $key=>[$title,$summary,$detail,$image]) {
            $previous=$legacy[$key]??null;
            $categories[$key]=array_replace(self::blank(),['slug'=>$key,'title'=>$previous[1]??$title,
                'summary'=>$previous[2]??$summary,'detail'=>$detail,'image'=>$previous[3]??$image,
                'icon'=>$key,'state'=>'public','visible'=>$previous!==null || !in_array($key,['tactics','transfers','stadium','youth','finance','community'],true),
                'sort'=>10*(count($categories)+1)]);
        }
        if ($this->site->ready()) {
            $record=$this->site->rows("SELECT content FROM public_site_settings WHERE section='feature_catalogue'")[0]??null;
            $stored=$record ? json_decode($record['content'],true,512,JSON_THROW_ON_ERROR):[];
            $categories=array_replace($categories,$stored);
        }
        $retiredCovers=[
            'community'=>'img/stadium-bg.webp',
            'media'=>'img/campus-center/analysis.webp',
            'players'=>'img/campus-center/recovery.webp',
        ];
        foreach ($retiredCovers as $key=>$oldCover) {
            if ($categories[$key]['image']===$oldCover) $categories[$key]['image']=$seed[$key][3];
        }
        uasort($categories,static fn($a,$b)=>[$a['sort'],$a['title'],$a['slug']]<=>[$b['sort'],$b['title'],$b['slug']]);
        return $categories;
    }

    public function save(string $id,string $revision,array $input): string {
        $get=static fn($key,$max)=>mb_substr(trim((string)($input[$key]??'')),0,$max);
        $slug=$id ?: $get('slug',72);
        $state=$get('state',16);
        $date=self::date($get('publication',16));
        $image=self::image($get('image',255));
        if ($slug==='neu' || strlen($slug)>72 || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$slug) || !$get('title',100) || !isset(self::STATES[$state])
            || ($state==='scheduled' && !$date) || (!$image && $get('image',255))) {
            throw new InvalidArgumentException('Bitte Titel, eindeutige URL-Kennung, gültigen Status, Termin und Titelbild prüfen.');
        }
        $item=['slug'=>$slug,'title'=>$get('title',100),'summary'=>$get('summary',350),'detail'=>$get('detail',2500),'image'=>$image,
            'screenshots'=>self::media($get('screenshots',4000)),'icon'=>$get('icon',30),'state'=>$state,
            'visible'=>!empty($input['visible']),'publish_at'=>$date ?: ($state==='public'?time():0),
            'sort'=>max(0,min(99999,(int)($input['sort']??100))),'post_ids'=>array_values(array_unique(array_filter(array_map('intval',(array)($input['post_ids']??[])),static fn($id)=>$id>0)))];
        $this->site->updateSetting('feature_catalogue',function(array $stored)use($id,$slug,$item,$revision) {
            $old=$this->categories()[$slug]??null;
            if ((!$id && $old) || ($id && (!$old || !hash_equals(hash('sha256',json_encode($old,JSON_THROW_ON_ERROR)),$revision)))) {
                throw new InvalidArgumentException('Die Kategorie existiert bereits oder wurde inzwischen geändert. Bitte neu öffnen.');
            }
            $stored[$slug]=$item;
            return $stored;
        });
        return $slug;
    }

    public function catalogue(array $roadmap,array $posts=[],bool $preview=false): array {
        $categories=$this->categories();
        if (!$preview) $categories=array_filter($categories,static fn($item)=>self::visible($item['visible'],$item['state'],$item['publish_at'],time()));
        $publishedPosts=array_column($posts,null,'id');
        foreach ($categories as $key=>&$category) {
            $parts=array_values(array_filter($roadmap,static fn($item)=>in_array($key,$item['feature_keys']??[],true)));
            $category['parts']=$parts;
            $postIds=array_unique(array_merge($category['post_ids'],array_column($parts,'post_id')));
            $category['posts']=array_values(array_intersect_key($publishedPosts,array_fill_keys($postIds,true)));
        }
        unset($category);
        return $categories;
    }
}
