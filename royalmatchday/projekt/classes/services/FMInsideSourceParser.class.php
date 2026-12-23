<?php

final class FMInsideSourceParser {
    public static function source(string $url, string $kind): array {
        if (!in_array($kind,['players','clubs'],true) || !preg_match(
            '#^https://(?:www\.)?fminside\.net/('.$kind.')/([0-9]{1,4}-fm-[0-9]{2})/([1-9][0-9]{0,11})(?:-[a-zA-Z0-9-]+)?/?$#D',
            trim($url),$match
        )) throw new DomainException('Der FMInside-Quellenlink ist ungültig.');
        return ['url'=>str_replace('://www.','://',rtrim(trim($url),'/')), 'edition'=>$match[2], 'id'=>$match[3]];
    }

    private static function document(string $html): DOMXPath {
        if (trim($html)==='' || strlen($html)>6*1024*1024) throw new DomainException('Die HTML-Datei fehlt oder überschreitet 6 MB.');
        $dom=new DOMDocument();
        if (!$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING)) {
            throw new DomainException('Die HTML-Datei konnte nicht gelesen werden.');
        }
        return new DOMXPath($dom);
    }

    private static function canonical(DOMXPath $x,string $kind): array {
        return self::source($x->evaluate('string(//head/link[@rel="canonical"]/@href)'),$kind);
    }

    private static function number(string $value): ?int {
        return preg_match('/^(?:100|[1-9][0-9]?)$/D',trim($value))?(int)$value:null;
    }

    private static function rating(DOMXPath $x,DOMNode $node): array {
        $cards=$x->query('./span[contains(concat(" ",normalize-space(@class)," ")," card ")]',$node);
        $strength=self::number($cards->item(0)->textContent??'');
        $card=$cards->item(1);
        $min=$max=self::number($card->textContent??'');
        if ($card instanceof DOMElement && preg_match('/^Potential between (\d+) and (\d+)(?:\s|$)/i',
            trim($card->getAttribute('title').' '.$card->getAttribute('aria-label')),$m)) {
            $min=self::number($m[1]); $max=self::number($m[2]);
            if ($min>$max) $min=$max=null;
        }
        return ['strength'=>$strength,'potential_min'=>$min,'potential_max'=>$max];
    }

    public static function birthday(string $value): ?string {
        $value=mb_strtolower(trim(preg_replace('/\s+/u',' ',$value)));
        $value=preg_replace('/\s*\(\d{1,2}(?:\s+(?:years?|jahre))?\)\s*$/u','',$value);
        $value=preg_replace('/^(\d{4}-\d{2}-\d{2})(?:T\d{2}:\d{2}.*)$/iD','$1',$value);
        $months=['januar'=>'january','februar'=>'february','märz'=>'march','mai'=>'may',
            'juni'=>'june','juli'=>'july','oktober'=>'october','dezember'=>'december'];
        $value=preg_replace_callback('/\p{L}+/u',static fn($match)=>$months[$match[0]]??$match[0],$value);
        $value=preg_replace('/^(\d{1,2})\.\s+(?=[a-z])/', '$1 ', $value);
        foreach (['Y-m-d','j.n.Y','j/m/Y','j F Y','j M Y','M j, Y','F j, Y'] as $format) {
            $date=DateTimeImmutable::createFromFormat('!'.$format,$value);
            $errors=DateTimeImmutable::getLastErrors();
            if ($date && empty($errors['warning_count']) && empty($errors['error_count'])) {
                $iso=$date->format('Y-m-d');
                if ($iso>='1900-01-02' && $iso<date('Y-m-d')) return $iso;
            }
        }
        return null;
    }

    private static function squad(string $label): string {
        $label=mb_strtolower(trim($label));
        return match (true) {
            preg_match('/best players|top u23|best xi|u23 xi|selection advice/u',$label)===1=>'other',
            preg_match('/\b(loaned|out on loan|verliehen)\b/u',$label)===1=>'loan',
            preg_match('/\b(reserve|reserves|zweite mannschaft|b team)\b/u',$label)===1=>'reserve',
            preg_match('/\b(youth|jugend|u1[789]|u2[013]|under[- ]?\d+)\b/u',$label)===1=>'youth',
            preg_match('/^(?:\d+\s+)?(available(?: players)?|first team|senior squad|profikader)(?:\s*[·:(]?\s*\d+\)?)?$/u',$label)===1=>'pro',
            default=>'unknown',
        };
    }

    public static function club(string $html): array {
        $x=self::document($html);
        $source=self::canonical($x,'clubs');
        $players=[];$duplicates=0;$excluded=0;
        foreach ($x->query('//tr[@data-club-squad-row]') as $row) {
            $link=$x->query('.//a[contains(@class,"club-squad-player")]',$row)->item(0);
            $cards=$x->query('.//*[contains(@class,"club-rating-pair")]',$row)->item(0);
            if (!$link || !$cards) throw new DomainException('Unbekannte Struktur in der FMInside-Kaderliste.');
            $href=$link->getAttribute('href');
            $player=self::source(str_starts_with($href,'/')?'https://fminside.net'.$href:$href,'players');
            if ($player['edition']!==$source['edition']) throw new DomainException('Die Kaderliste enthält verschiedene FM-Datenbanken.');
            $name=trim($x->evaluate('string(.//strong)',$link));
            $team=explode(' · ',trim($x->evaluate('string(.//small)',$link)),2);
            $category=self::squad($row->getAttribute('data-squad-status'));
            if ($category==='unknown') {
                $context=$x->evaluate('string((preceding::*[self::h2 or self::h3 or self::h4])[last()])',$row);
                $category=self::squad($context);
            }
            if ($category==='unknown') $category=self::squad($team[1]??'');
            if ($category==='other') { $excluded++; continue; }
            $birthValue=$row->getAttribute('data-birthday') ?: ($row->getAttribute('data-date-of-birth') ?: $row->getAttribute('data-dob'));
            if ($birthValue==='') $birthValue=$x->evaluate('string(.//time[@itemprop="birthDate"]/@datetime)',$row);
            $birthday=self::birthday($birthValue);
            $age=filter_var($row->getAttribute('data-age'),FILTER_VALIDATE_INT,['options'=>['min_range'=>12,'max_range'=>60]])?:null;
            $stats=self::rating($x,$cards);
            if (isset($players[$player['id']])) {
                if (array_intersect_key($players[$player['id']],$stats)!==$stats) throw new DomainException('Widersprüchliche Spielerwerte in der Kaderliste.');
                $prior=&$players[$player['id']];
                if ($birthday && $prior['birthday'] && $birthday!==$prior['birthday']) {
                    throw new DomainException('Widersprüchliche Geburtsdaten in der Kaderliste.');
                }
                $prior['birthday']??=$birthday;
                $prior['age']??=$age;
                if ($name && !in_array($name,$prior['aliases'],true)) $prior['aliases'][]=$name;
                if ($category==='pro' || $prior['source_squad']==='unknown') {
                    $prior['source_squad']=$category;
                    $prior['source_team']=$team[1]??$prior['source_team'];
                }
                unset($prior);
                $duplicates++;
                continue;
            }
            $players[$player['id']]=$player+$stats+[
                'name'=>$name,'aliases'=>[$name],'birthday'=>$birthday,'age'=>$age,'nation'=>$team[0],
                'source_team'=>$team[1]??null,'source_squad'=>$category,'position_hint'=>trim($x->evaluate('string(.//*[contains(@class,"club-position-list")])',$row)),
                'raw_strength'=>is_numeric($row->getAttribute('data-ability'))?$row->getAttribute('data-ability'):null,
                'raw_potential'=>is_numeric($row->getAttribute('data-potential'))?$row->getAttribute('data-potential'):null
            ];
        }
        if (!$players) throw new DomainException('Im HTML wurde keine öffentliche FMInside-Kaderliste gefunden.');
        $facilities=[];
        foreach ($x->query('//section[contains(@class,"club-facilities")]//div[contains(concat(" ",normalize-space(@class)," ")," club-facility ")]') as $node) {
            $name=strtolower(trim($x->evaluate('string(./div/span)',$node)));
            $key=['training facilities'=>'training','youth facilities'=>'youth','youth recruitment'=>'recruitment','junior coaching'=>'coaching'][$name]??null;
            $description=trim($x->evaluate('string(./div/strong)',$node));
            if ($key && preg_match('/^(.+?)\s*·\s*(\d+)$/u',$description,$m) && self::number($m[2])!==null) {
                $facilities[$key]=['value'=>(int)$m[2],'label'=>$m[1]];
            }
        }
        return ['source'=>$source,'players'=>array_values($players),'facilities'=>$facilities,'duplicates'=>$duplicates,'excluded'=>$excluded];
    }

    public static function profile(string $html): array {
        $x=self::document($html);
        $source=self::canonical($x,'players');
        $cards=$x->query('//*[contains(@class,"player-hero-ratings")]')->item(0);
        if (!$cards) throw new DomainException('Die öffentlichen Profilwerte wurden im HTML nicht gefunden.');
        $info=[];
        foreach ($x->query('//*[starts-with(@id,"player-") or contains(@class,"player-info")]//li[span and span]') as $node) {
            $label=mb_strtolower(rtrim(trim($x->evaluate('string(./span[1])',$node)),':'));
            $value=trim($x->evaluate('string(./span[2])',$node));
            if ($value!=='' && $label!=='') $info[$label]??=$value;
        }
        foreach ($x->query('//*[starts-with(@id,"player-") or contains(@class,"player-info")]//dt') as $node) {
            $label=mb_strtolower(rtrim(trim($node->textContent),':'));
            $value=trim($x->evaluate('string(following-sibling::*[1][self::dd])',$node));
            if ($label!=='' && $value!=='') $info[$label]??=$value;
        }
        $birthday=self::birthday($info['date of birth']??$info['birth date']??$info['geburtsdatum']??'');
        if (!$birthday) $birthday=self::birthday($x->evaluate('string(//*[@itemprop="birthDate"]/@content)'));
        if (!$birthday) $birthday=self::birthday($x->evaluate('string(//*[@itemprop="birthDate"]/@datetime)'));
        $attributes=[];
        foreach ($x->query('//*[@id="player_stats"]//tr[@data-profile-stat and not(ancestor::*[@hidden or @data-nosnippet])]') as $node) {
            $label=strtolower(trim($x->evaluate('string(.//*[@data-player-stat-name]/@data-player-stat-name)',$node)));
            $value=$x->query('./td[@data-profile-value]',$node)->item(0);
            if (!$value || !in_array($label,FMInsideImportService::publicAttributeLabels(),true)) continue;
            $display=self::number($value->textContent);
            $raw=filter_var($value->getAttribute('data-profile-value'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>20]]);
            if ($display!==null) $attributes[$label]=['display'=>$display,'raw'=>$raw===false?null:$raw];
        }
        $name=trim($x->evaluate('string(//*[contains(@class,"player-hero-heading")]/h1)')) ?: ($info['name']??'');
        $fullName=$info['full name']??$info['full player name']??$info['name in home country']??$info['vollständiger name']??null;
        if ($name==='') throw new DomainException('Der Spielername fehlt im FMInside-Profil.');
        return $source+self::rating($x,$cards)+[
            'name'=>$name,'full_name'=>$fullName,'aliases'=>array_values(array_unique(array_filter([$name,$info['name']??null,$fullName]))),
            'birthday'=>$birthday,
            'nation'=>trim($x->evaluate('string(//*[contains(@class,"player-hero")]//a[img[contains(@class,"player-hero-nation-flag")]]/span)'))
                ?: ($info['nationality']??$info['nationalität']??''),
            'source_team'=>$info['club']??$info['team']??null,
            'position_hint'=>$info['positions']??null,'database_version'=>$info['database version']??$source['edition'],
            'patch'=>$info['data patch']??null,'attributes'=>$attributes
        ];
    }
}

