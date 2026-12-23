<?php

final class ClubPublishingCatalog
{
    private const DESIGNS = [
        'homepage' => ['Topmeldung|image,heading,text,button','Spieltag|match,heading,text,quote','Transfermeldung|heading,player,text,image','Vereinsleben|gallery,heading,text','Nachwuchs|heading,text,callout,quote','Vereinsprofil|club,heading,text,pagebreak,heading,table'],
        'blog' => ['Manager-Tagebuch|heading,text,quote,signature','Hinter den Kulissen|gallery,text,heading','Saisonrückblick|heading,text,list,quote','Taktikgedanken|heading,table,text','Persönlicher Ausblick|quote,heading,text,signature'],
        'press' => ['Trainerpräsentation|heading,text,quote,signature','Vertragsmeldung|heading,player,text,signature','Offizielle Stellungnahme|heading,text,divider,signature','Personalentscheidung|heading,text,callout,signature','Einladung|heading,text,list,signature'],
        'magazine' => ['Titelstory|heading,image,pagebreak,heading,text,quote','Sonderausgabe|image,heading,pagebreak,gallery,text','Saisonbilanz|heading,table,pagebreak,heading,list','Talente|heading,player,pagebreak,heading,quote','Vereinschronik|heading,text,pagebreak,gallery,text'],
        'announcement' => ['Neuzugang|heading,player,text','Willkommen|image,heading,quote','Verlängerung|player,heading,callout','Abschied|heading,image,text','Erfolg|heading,club,quote','Termin|heading,match,callout'],
        'story' => ['Saisonanalyse|heading,table,pagebreak,heading,list','Kaderplanung|heading,player,pagebreak,heading,text','Projektvorstellung|heading,image,pagebreak,heading,callout','Spielanalyse|match,table,pagebreak,heading,quote','Ziele|heading,list,pagebreak,heading,text'],
        'matchday' => ['Heimspiel|heading,match,pagebreak,heading,text','Derby|match,heading,quote,pagebreak,list','Auswärtsspiel|heading,match,pagebreak,table,text','Gegneranalyse|heading,match,pagebreak,heading,table','Stadionheft|image,heading,pagebreak,match,signature'],
        'interview' => ['Trainerinterview|heading,question,quote,question,quote','Spielergespräch|player,heading,question,quote','Vereinsgesicht|image,heading,question,quote','Doppelinterview|heading,question,quote,question,quote,signature'],
    ];


    public const QUICK = [
        'signing'=>['Neuzugang','announcement','transfer','incoming','transfer'],
        'departure'=>['Abgang','announcement','transfer','outgoing','transfer'],
        'loan'=>['Leihgeschäft','announcement','transfer','loan_in','transfer'],
        'renewal'=>['Vertragsverlängerung','press','player','renewed','sonder'],
        'report'=>['Spielbericht','homepage','match','finished','spielbericht'],
        'preview'=>['Spielvorschau','homepage','match','upcoming','spiel_vorschau'],
        'coach'=>['Trainerpräsentation','press','','','pressemitteilung'],
        'review'=>['Saisonrückblick','blog','competition','','sonder'],
        'interview'=>['Interview','interview','player','','sonder'],
        'club'=>['Vereinsmeldung','homepage','','','sonder'],
    ];

    public static function quickDocument(string $key, array $brand): array
    {
        [$name,$format,$type,,$category]=self::QUICK[$key];
        $doc=ClubPublishingService::defaultDocument($format,$brand);
        $doc['story_event']=$key;
        $doc['category']=$category;
        $doc['design_layout']=in_array($key,['coach','renewal'],true)?'statement':'feature';
        $doc['title']=$type?'':$name;
        $doc['blocks']=[];
        if ($type) $doc['blocks'][]=['id'=>'event-object','type'=>$type,'variant'=>'detail'];
        $doc['blocks'][]=['id'=>'event-intro','type'=>$key==='interview'?'question':'text','text'=>''];
        if ($key==='coach' || $key==='renewal') {
            $doc['blocks'][]=['id'=>'event-signature','type'=>'signature','signature_style'=>'classic'];
        }
        if ($key==='interview') {
            $doc['blocks'][1]['attribution']='Wie blickst du auf die aktuelle Saison?';
            $doc['blocks'][]=['id'=>'event-answer','type'=>'quote','text'=>''];
        }
        return $doc;
    }

    public static function all(): array
    {
        $result = [];
        foreach (self::DESIGNS as $format => $items) {
            foreach ($items as $index => $item) {
                [$name, $types] = explode('|', $item);
                $key = $format.'-'.($index+1);
                $result[$key] = ['id'=>$key,'name'=>$name,'format'=>$format,'types'=>explode(',', $types),
                    'layout'=>['feature','split','statement','columns','cover','minimal'][$index]];
            }
        }
        return $result;
    }

    public static function document(array $entry, array $brand, string $club, string $manager, string $mode): array
    {
        $doc = ClubPublishingService::defaultDocument($entry['format'], $brand);
        $doc['blocks'] = [];
        $doc['design_layout'] = $entry['layout'];
        $doc['graphic'] = ClubPublishingPlusService::graphicFormat($entry['format']);
        if ($mode === 'empty') return $doc;
        $sample = $mode !== 'design';
        $doc['title'] = $sample ? $entry['name'].' – '.$club : '';
        $doc['subtitle'] = $sample ? 'Musterbeitrag · Informationen vor Veröffentlichung ergänzen.' : '';
        $body = match ($entry['name']) {
            'Trainerpräsentation' => "Mit der Vorstellung des neuen Trainers beginnt ein neues Kapitel für $club. Die Vereinsführung möchte die sportliche Entwicklung gemeinsam mit der Mannschaft vorantreiben. Name, Termin und bestätigte Vertragsdetails können hier ergänzt werden.",
            'Neuzugang', 'Transfermeldung', 'Willkommen' => "$club stellt einen Neuzugang vor. Der Verein erläutert die sportlichen Gründe für die Verpflichtung und begrüßt den Spieler im Team. Ergänze die offiziellen Transferdetails und ein freigegebenes Porträt.",
            'Vertragsmeldung', 'Verlängerung' => "$club informiert über die weitere Zusammenarbeit mit einem Mitglied der Mannschaft. Mit Blick auf die kommenden Spielzeiten stehen Kontinuität und sportliche Entwicklung im Vordergrund. Ergänze die bestätigte Vertragslaufzeit.",
            'Heimspiel', 'Spieltag', 'Derby', 'Auswärtsspiel' => "Die Vorbereitung auf die nächste Begegnung läuft. In diesem Spieltagsbeitrag blickt $club auf den Gegner, die sportliche Ausgangslage und den Ablauf des Spieltages. Füge das anstehende Spiel aus der Spielwelt ein.",
            'Manager-Tagebuch', 'Persönlicher Ausblick' => "In meinem Vereinsalltag bei $club stehen die nächsten sportlichen Entscheidungen an. Ich möchte regelmäßig Einblicke in unsere Arbeit, die Entwicklung des Kaders und die Ziele der Mannschaft geben.",
            'Saisonanalyse', 'Saisonrückblick', 'Saisonbilanz' => "Zeit für eine Zwischenbilanz bei $club. Welche Ziele wurden erreicht, wo besteht Entwicklungspotenzial und welche Schwerpunkte ergeben sich für die nächste Phase? Ergänze die bestätigten Ergebnisse aus der Spielwelt.",
            'Trainerinterview', 'Spielergespräch', 'Doppelinterview' => "Im Gespräch mit der Vereinsredaktion geht es um die sportliche Entwicklung, persönliche Ziele und die Zusammenarbeit im Team von $club. Die Antworten werden vor Veröffentlichung von der Redaktion ergänzt.",
            default => match ($entry['format']) {
                'press' => "$club informiert über eine aktuelle Vereinsangelegenheit. Die Verantwortlichen erläutern den Hintergrund und geben einen Ausblick auf die nächsten Schritte. Ergänze die bestätigten Einzelheiten der Mitteilung.",
                'magazine' => "Diese Ausgabe des Vereinsmagazins nimmt die Leser mit in den Alltag von $club. Im Mittelpunkt stehen die Mannschaft, die Menschen hinter den Kulissen und die Entwicklung des Vereins.",
                'story' => "Die Präsentation von $club gibt einen Überblick über den aktuellen Projektstand. Die folgenden Seiten zeigen die wichtigsten Themen, den Zeitplan und die nächsten Entscheidungen.",
                'announcement' => "$club richtet sich mit einer besonderen Ankündigung an die Fans. Ergänze den Anlass, das offizielle Datum und ein geeignetes Titelmotiv.",
                'interview' => "Die Redaktion von $club spricht mit einer Person aus dem Vereinsumfeld über ihre Erfahrungen und die nächsten Ziele. Ergänze Fragen und freigegebene Antworten.",
                default => "$club gibt Einblicke in das Vereinsleben. Die Redaktion begleitet die aktuellen Themen und informiert über die nächsten Schritte in der sportlichen Entwicklung.",
            },
        };
        foreach ($entry['types'] as $type) {
            $block = ['id'=>bin2hex(random_bytes(6)), 'type'=>$type,'text'=>'','size'=>$type==='heading'?34:18,'align'=>'left','width'=>100];
            if ($sample) {
                $block['text'] = match ($type) {
                    'heading' => $entry['name'],
                    'text' => $body,
                    'callout' => 'Weitere Informationen und bestätigte Einzelheiten folgen im offiziellen Vereinskanal.',
                    'quote' => 'Hier kann ein bestätigtes Zitat eingefügt werden.',
                    'question' => 'Welche Ziele stehen als Nächstes im Mittelpunkt?',
                    'list' => "Aktueller Stand\nNächste Schritte\nAusblick",
                    'table' => "Thema | Stand\nPlanung | Ergänzen\nTermin | Ergänzen",
                    'button' => 'Weitere Informationen',
                    default => '',
                };
                if ($type === 'quote') $block['attribution'] = '';
                if ($type === 'image' || $type === 'gallery') $block['asset'] = 'stadium';
                if ($type === 'signature') {
                    $block['signer'] = ($brand['signer'] ?? '') ?: $manager;
                    $block['signer_role'] = ($brand['signer_role'] ?? '') ?: 'Manager';
                    $block['signature_style'] = 'classic';
                    $block['signature_logo'] = !empty($brand['signature_logo']);
                }
            }
            $doc['blocks'][] = $block;
        }
        if ($doc['graphic']) {
            $page = [];
            foreach ($doc['blocks'] as $index => $block) {
                if ($block['type'] === 'pagebreak') {
                    self::positionPage($doc, $page);
                    $page = [];
                } else {
                    $page[] = $index;
                }
            }
            self::positionPage($doc, $page);
        }
        return $doc;
    }

    private static function positionPage(array &$doc, array $page): void
    {
        $count = count($page);
        if (!$count) return;
        $imageCount = count(array_filter($page, static fn($index) => $doc['blocks'][$index]['type']==='image'));
        $step = 86 / $count;
        foreach ($page as $position => $index) {
            $block = &$doc['blocks'][$index];
            $geometry = [
                'x'=>7,'y'=>7+$step*$position,'w'=>86,'h'=>$step-3,'z'=>$position+1,
                'fill'=>'none',
            ];
            if ($doc['format']==='announcement' && $count===3) {
                $geometry = array_merge($geometry, [
                    ['x'=>5,'y'=>7,'w'=>90,'h'=>23],
                    ['x'=>5,'y'=>35,'w'=>52,'h'=>58],
                    ['x'=>60,'y'=>35,'w'=>35,'h'=>58],
                ][$position]);
            } elseif ($doc['format']==='magazine' && $count===2 && $imageCount===1) {
                $geometry = array_merge($geometry, $block['type']==='image'
                    ? ['x'=>5,'y'=>27,'w'=>90,'h'=>68]
                    : ['x'=>5,'y'=>5,'w'=>90,'h'=>20]);
            } elseif ($doc['format']==='story' && $count===2) {
                $geometry = array_merge($geometry, [
                    ['x'=>7,'y'=>8,'w'=>86,'h'=>21],
                    ['x'=>7,'y'=>35,'w'=>86,'h'=>58],
                ][$position]);
            } elseif ($doc['format']==='matchday' && $count===3) {
                $geometry = array_merge($geometry, [
                    ['x'=>5,'y'=>5,'w'=>90,'h'=>20],
                    ['x'=>5,'y'=>29,'w'=>90,'h'=>38],
                    ['x'=>5,'y'=>71,'w'=>90,'h'=>24],
                ][$position]);
            }
            $block['layout'] = ClubPublishingPlusService::layout($geometry);
            if ($block['type']==='heading') {
                $block['layout']['fill']='none';
                $block['size']=42;
            }
            unset($block);
        }
    }
}
