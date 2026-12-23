<?php
/** Versioned editorial overlay. Originals/IDs remain byte-identical on disk.
 * Repairs are clause-level and record their exact original hash.
 */
final class R31LibrarySceneContract {
    /** Exact source hashes keep custom templates and unrelated message IDs untouched. */
    public static function roleTemplate(string $category,string $text): string {
        if (str_contains($text,'<strong>')) {
            static $imports=null;
            $imports??=require __DIR__.'/liveticker_roles_20261214.php';
            $entry=$imports[hash('sha256',trim($text))]??null;
            if ($entry && $entry[0]===$category) return $entry[1];
        }
        if ($category!=='Tor_mit_vorlage_Koerperteil') return $text;
        // sp1 = scorer, sp2 = assisting teammate. Do not infer the specific body part.
        static $templates=[
            'c2f33acbbd9007d565789cc4641bff613e8122027a408cfff6683c3a7209264a'=>'{sp2} spielt den Ball vor das Tor. {sp1} lenkt ihn über die Linie!',
            '6726a0efefdf509e024ffb44a8c1a620d76b8da4eb150f01b05b93e23f2603b7'=>'Tor für {ma1}! {sp1} gibt dem Zuspiel von {sp2} die entscheidende Richtung.',
            '3fd5bf103e950cf0a9bcfb44ca9e9a27332b541b87532f5d255949b2b72cf453'=>'Die Vorlage kommt von {sp2}, der letzte Kontakt von {sp1}. Der Ball ist drin!',
            '60147299e82214a97dcd81152415b780833b948f2b00be93950ce6d96264755a'=>'{sp1} ist zur Stelle und drückt den Ball nach Zuspiel von {sp2} ins Netz.',
            '4dfcb9b67916e4602582092b5ed4f0c65e0b1ca49563c5f06e4ac94cbd8697a0'=>'{sp2} findet {sp1} vor dem Tor. Eine Berührung reicht!',
            'c9092d18545bc2ac42ed87dacd7b619fefb27398b996cb2531c84a43f122388a'=>'{sp1} lenkt den Ball ins Tor. Das Zuspiel kam von {sp2}.',
            'b84522b85353fd7c36fae52c9a0bc7f3714ee2a7bed1b0a35054d419b84205a6'=>'Treffer für {ma1}! {sp2} spielt auf {sp1}, der den Ball über die Linie bugsiert.',
            '27cf831f54b8bbc38dddff2766cff8c6bc31fa83b9680d5d1dedffce723e352c'=>'{sp1} hält den Körper in die Hereingabe von {sp2}. Der Ball landet im Netz!',
            '75f62348098d32a79c15304019630a01777b546cfdcc5d3511a8b5ba3ffbaf28'=>'Da ist {sp1}! Der Ball von {sp2} bekommt noch eine entscheidende Richtungsänderung und ist drin.',
            'bd6d032dbc46f7d2ee51785a118f6a23f86fe3fb88f6edc119561e6b6a1e42c2'=>'{sp2} bringt den Ball zu {sp1}. Von dort springt er über die Linie!',
            '4da577de67fe37029fbac1c44263bb5a48d641ba8d03d29c53f1fc1bfdd4c66b'=>'Tor! {sp1} kommt an das Zuspiel von {sp2} und lenkt den Ball ins Netz.',
            'f9564c241313f0296e0382288fc072c45e000fecf0b702fec953547bf13bf24b'=>'{sp1} ist als Letzter am Ball. Nach Vorarbeit von {sp2} geht die Kugel ins Tor!',
            'ed315b16d0e59bc02d4f1d26ea00eda2060845bcb42ef8c28e57e8121efe13b0'=>'{sp2} legt vor, {sp1} lenkt ein. Tor für {ma1}!',
            '4ff480a1b96fb308229ba82dab3f737b1f371eae11c75fd3ee57e2afb065317c'=>'Der Ball von {sp2} prallt von {sp1} ins Tor!',
            'c8b6c8d0a55f18c6d002d610bf9c80bc86a3e2e75543a4b5baad244525212cdf'=>'{sp1} steht genau richtig. Vom Körper des Torschützen springt das Zuspiel von {sp2} ins Netz.',
            '29ab8f989741eb95945bed008a8817d1683a39e672c9a60ed7b46988481f046d'=>'{sp2} spielt den Ball zu {sp1}. Der hält den Körper hin und trifft!',
            '7def1b1ab5536a13a5f936e618834aa06a38ccfb8d30754f0425972d31131a68'=>'{sp1} macht das Tor! Entscheidend war die Berührung nach dem Zuspiel von {sp2}.',
            'd33883d8db916c1fd96577206f6520a6b89ef6f69400311394011fbcb455ad24'=>'Nach der Vorlage von {sp2} bringt {sp1} den Ball mit dem Körper über die Linie.',
            '75591b7848036bed11c3080fb8a00bdc19c2fa7324f7772b5ae2ae2ee74277cd'=>'Das Zuspiel von {sp2} landet bei {sp1} und von dort im Tor!',
            '91711eb1ae32e584094277d88dc0b3396ab9ad9996a62262a84650a33102a6e0'=>'{sp1} fälscht den Ball von {sp2} ins Netz ab. Der Treffer zählt für {ma1}!',
            '2b3f05fdad18473f9752e63b76f991964dadf113d27d1165d08a9fa9d8a723a9'=>'{sp2} bedient {sp1}. Der Ball springt vom Körper ins Tor!',
            'a920c0b55aa190542392d7b8aa9d52a6ca6eaf35388054ce17d7c1c761c5e919'=>'Da ist der Treffer! {sp1} gibt dem Ball von {sp2} den letzten Impuls.',
            '17ca10835543b7f26832c5d42060db44fdfe902521235790713a8e96e6a190d8'=>'{sp1} kommt vor dem Tor ans Zuspiel von {sp2}. Der Ball ist über der Linie!',
            '2b2438a4facd37e58099ae11b9676b1992c752d4458405c46c40c9b93888742c'=>'{sp2} spielt an, {sp1} lenkt ab – und der Ball ist drin!',
            '450ddab4ad661c5d053ca260ca1e2d8476b9c9d4ffb25a45bd4ad99a6c950091'=>'Tor für {sp1}! Die Vorlage von {sp2} springt vom Körper ins Netz.',
            'ef24304f1f28191d18a4e3459526b9d3f1ac42876f51249c2e41a5bf9d4a95e8'=>'{sp1} trifft nach einem Zuspiel von {sp2}. Der Ball prallt über die Linie!',
            '4a909eddb8937a3ced237b62e1b122c714fc0769576da13237b50861e91d6a66'=>'{sp2} bringt den Ball vors Tor und {sp1} befördert ihn mit dem Körper ins Netz.',
            '669d38db5d446c8eacbed5175ce84d9e06592370bf943733782c6ab482f2ae71'=>'{sp1} erwischt die Vorlage von {sp2} und lenkt sie am Torwart vorbei!',
            'a12d768e20c4f1948dd442a31c689c737910ffe2bbfdef392cb8ac35586ff7bc'=>'Das ist das Tor für {ma1}! {sp2} findet {sp1}, der den Ball ins Netz drückt.',
            'c65b45105c52b0991498bdf382b97efc40dbf3c9a0bc8fa6869582adb7c1169c'=>'{sp2} bereitet vor. Über den Körper von {sp1} geht der Ball ins Tor!',
            '5d4156baad2d98df4d566dd9f9c54a7f1450b265b457546fbcec02467591d8df'=>'{sp1} erzielt den Treffer, {sp2} hat ihn vorbereitet. Der Ball springt vom Körper ins Netz.',
            '88bc97a47b8a9d304f1018ff41aa743304deb5866386bd05f1831248ad62b3d2'=>'Der Ball ist drin! {sp1} hat das Zuspiel von {sp2} noch abgelenkt.',
            'a7e96137b0ed0f8c641d2a4eb7b734ffc0726ce3ee2ded41d7b7cc0cc1cefe25'=>'{sp2} spielt auf {sp1}. Der Ball ändert die Richtung und landet im Tor!',
            'daa112c503e66244a7db70b30ceafbc2b37a28292b963d0ad08f7bcadd025d57'=>'{sp1} steht in der Flugbahn des Balls von {sp2} und lenkt ihn über die Linie.',
            '3e6f5629b84986e39ce19e39701f13739096373df3ccecffe62b69dfde0b5c62'=>'Treffer! {sp1} drückt die Vorlage von {sp2} mit dem Körper ins Tor.',
            'ec3cb88a67fc4468c8bb6f3de01639e6e1d4ebd1904017396f5f25d388856eaa'=>'{sp2} hat das Auge für {sp1}. Der bringt den Körper an den Ball und trifft!',
            'ebdf364e48ecbb946b7c0a13781fd783800b41fe5591296c64d244ba2782313d'=>'{sp1} macht ihn rein! Der Ball kam von {sp2} und sprang vom Körper ins Netz.',
            '7a33b239b6e294af975a065d70df52398193ed00f3fbcd84a13f78367324a7ee'=>'{sp2} legt den Treffer auf. {sp1} hält den Körper hin und der Ball ist im Tor!',
            'ced909ae803c8a9ae04d8384402af44ba890969f79a5beccb545ed6243c2aba6'=>'Aus dem Zuspiel von {sp2} macht {sp1} das Tor. Der Ball prallt vom Körper über die Linie.',
            'e45605fe43ec7f7df2bebed5560b1b4d2d327a44017e547260f696865e3212b5'=>'Die letzte Berührung gehört {sp1}! Der Ball von {sp2} landet im Netz.',
            '3a7634190622312b18ce7320f93d5d69709aad81772209975b9daa51f4438cc3'=>'{sp2} sucht {sp1} und findet ihn. Vom Körper geht der Ball ins Tor!',
            '7918cefe35c743631ab767726667ba1e2c56e6076ec522f9438b9f8ecdcf930d'=>'{sp1} bringt die Kugel über die Linie! {sp2} hat den Ball vor das Tor gespielt.',
            '70d75cd5d1923fe9c9f6d026787872c3bd065dba0b93fc85caa532cbfad970c1'=>'Tor für {ma1} durch {sp1}! Die Vorlage von {sp2} wird entscheidend abgefälscht.',
            '95547904755b90a946015527c30b041b6b83f3e6aab5dada97d9959043d529f4'=>'{sp2} spielt den Ball in Richtung Tor. {sp1} kommt noch dran und trifft!',
            'c567a3ee3c7ce5960c7699c9f1a4ef9f254f8fa8854e88b3cbfad1e3b8d8f227'=>'Das Tor geht auf das Konto von {sp1}. Der Ball von {sp2} ist vom Körper ins Netz gesprungen.',
            'f391eb08919c2525728752f53713abd0790eecb918caae99cb6897dc9b7634b6'=>'{sp1} hält sich vor dem Tor bereit und lenkt die Vorlage von {sp2} ins Netz.',
            '238199204bb610216a09a8add7e4fb4cb049f2ec76b876d80fa00d0e43f3071e'=>'Mit dem Körper zum Torerfolg! {sp1} verwertet das Zuspiel von {sp2}.',
            '1d2fee63562b896195e159faa339fa793583c159bd4cfd8507a1bb326d8d5df1'=>'{sp2} hat den Treffer vorbereitet. {sp1} lenkt den Ball mit dem Körper über die Linie.',
            'b012b3d3b88ef1465f2dfd03cc2bf7a217a9585dc0150cae78191fa51ca7d503'=>'{sp1} trifft! Vom Körper springt der Ball nach Zuspiel von {sp2} ins Tor.',
            '762910c1e639c2555932aff349a3ba3111bce3b63766ab11c765d842946b69a5'=>'Der Ball zappelt im Netz! {sp2} spielt auf {sp1}, der ihn über die Linie lenkt.',
        ];
        return $templates[hash('sha256',trim($text))]??$text;
    }

    public static function specificity(array $scene,$category) {
        if(!empty($scene['flags']['direct_free_kick']) && strpos($category,'Freistoss')===0)return 5;
        if($scene['event_type']==='goal' && ($scene['flags']['origin_event_type']??'')==='corner'
            && in_array($category,array('Ecke_Tor','Tor_mit_vorlage_Ecke'),true))return 5;
        if($scene['event_type']==='sprint_duel' && ($scene['flags']['race_resolution']['kind']??'')==='through_pass'
            && $category==='Sprintduell_nach_Steilpass')return 5;
        if($scene['event_type']==='dribble_completed' && $category==='Dribbling_1gegen1_gewonnen')return 4;
        return 0;
    }
    public static function prepare(array $row,array $scene) {
        $original=$row['nachricht']??'';$text=$original;$category=$row['actiontype']??$row['aktion']??'';
        $text=self::roleTemplate($category,$text);
        $f=$scene['flags']??array();$trick=$f['dribble_resolution']??array();
        if ($category==='Wetter' && isset($f['weather_notice'])) {
            // The archive included templates that inferred slips, shot drift or a tactical reaction.
            // These phrases describe only the observed weather.
            $weatherText=match (true) {
                preg_match('/^(?:Jetzt geht es schnell: )?Der nasse Rasen sorgt für schwierige Bedingungen\./u',$text)===1=>'Der Rasen ist nass.',
                preg_match('/^(?:Jetzt geht es schnell: )?Die Temperaturen sind unangenehm niedrig/u',$text)===1
                    && (int)($f['weather_temperature']??20)<=4=>'Es ist kalt am Platz.',
                preg_match('/^(?:Jetzt geht es schnell: )?Der Regen wird stärker und der Rasen zunehmend schneller\./u',$text)===1=>'Der Regen wird stärker.',
                preg_match('/^(?:Jetzt geht es schnell: )?Kräftiger Wind zieht durch das Stadion und/u',$text)===1=>'Kräftiger Wind zieht durch das Stadion.',
                preg_match('/^(?:Jetzt geht es schnell: )?Die Hitze ist inzwischen deutlich zu spüren\./u',$text)===1=>'Die Hitze ist inzwischen deutlich zu spüren.',
                default=>null,
            };
            $text=$weatherText??$text;
        }
        if (!empty($f['throw_in_resolution']) && str_starts_with($category,'Einwurf_')) {
            // The seeded variants used to assume unrecorded runs, support passes and reactions.
            // Keep each variant's identity and leave other library wording outside this overlay.
            $verifiedThrowIns=[
                '{sp1} führt den Einwurf ruhig auf {sp2} aus. Der Empfänger löst sich kurz von {sp3}, kontrolliert den Ball und hält den Angriff an der Seitenlinie am Leben.'=>
                    '{sp1} wirft sicher ein. {sp2} nimmt den Ball an.',
                '{sp2} bietet sich mit einer kurzen Gegenbewegung an. {sp1} findet ihn per Einwurf, anschließend wird der Ball unter dem Druck von {sp3} sauber behauptet.'=>
                    'Kurzer Einwurf von {sp1}. {sp2} kontrolliert den Ball.',
                'Keine unnötige Hektik beim Einwurf: {sp1} wartet auf den Laufweg von {sp2}. Der Ball kommt sicher an und die Mannschaft kann neu aufbauen.'=>
                    'Der Einwurf von {sp1} erreicht {sp2}. Der Ball bleibt in den eigenen Reihen.',
                '{sp1} wirft präzise in den Fuß von {sp2}. Mit {sp4} als nächster Anspielstation bleibt die Mannschaft trotz des anlaufenden {sp3} in Ballbesitz.'=>
                    '{sp2} übernimmt den Ball nach dem kurzen Einwurf von {sp1}.',
                '{sp1} reagiert sofort und führt den Einwurf aus, bevor sich der Gegner sortieren kann. {sp2} nimmt Tempo auf und trägt den Ball in den freien Raum.'=>
                    '{sp1} führt den Einwurf schnell aus. {sp2} nimmt den Ball an.',
                'Schnell geschaltet von {sp1}: Der Einwurf erreicht {sp2} in der Bewegung. {sp3} kommt zu spät in den Zweikampf und muss hinterherlaufen.'=>
                    'Schnell geschaltet von {sp1}. Der Einwurf erreicht {sp2}.',
                '{sp1} erkennt die offene Seite und wirft ohne Verzögerung auf {sp2} ein. Über {sp4} kann die Szene direkt in einen Angriff übergehen.'=>
                    '{sp1} nutzt die kurze Unterbrechung und wirft direkt zu {sp2}.',
                'Während die Abwehr noch diskutiert, hat {sp1} den Ball bereits zu {sp2} gebracht. Der schnelle Einwurf verschafft der Mannschaft mehrere Meter Raumgewinn.'=>
                    'Der Ball ist schon wieder im Spiel. {sp2} übernimmt den schnellen Einwurf von {sp1}.',
                '{sp1} nimmt mehrere Schritte Anlauf und schleudert den Ball weit in die Gefahrenzone. {sp2} steigt gegen {sp3} hoch, während {sp4} auf den zweiten Ball lauert.'=>
                    '{sp1} bringt einen weiten Einwurf auf {sp2}.',
                'Der lange Einwurf von {sp1} wirkt beinahe wie eine Flanke. {sp2} verlängert unter Bedrängnis von {sp3}, im Zentrum entsteht eine unübersichtliche Situation.'=>
                    'Langer Einwurf von {sp1}. {sp2} kontrolliert die Hereingabe.',
                '{sp1} bringt den Einwurf mit viel Wucht bis in den Strafraum. {sp2} versucht sich von {sp3} zu lösen und die Hereingabe für {sp4} abzulegen.'=>
                    '{sp1} wirft weit ein und findet {sp2}.',
                'Weit in den gegnerischen Sechzehner: {sp1} sucht mit dem Einwurf gezielt {sp2}. {sp3} hält körperlich dagegen, der zweite Ball bleibt gefährlich.'=>
                    'Der Ball überbrückt mehrere Meter. {sp2} nimmt den weiten Einwurf von {sp1} an.',
                'Der Einwurf von {sp1} gerät zu ungenau. {sp2} erreicht den Ball nicht, weil {sp3} aufmerksam dazwischengeht und sofort den Gegenangriff einleitet.'=>
                    '{sp1} sucht {sp2} per Einwurf, doch {sp3} fängt den Ball ab.',
                '{sp1} findet keine sichere Lösung und wirft unter Druck auf {sp2}. {sp3} antizipiert das Zuspiel, gewinnt den Ball und dreht die Spielrichtung um.'=>
                    'Der Einwurf von {sp1} kommt bei {sp2} nicht an. {sp3} übernimmt.',
                '{sp2} wird beim Einwurf von {sp1} eng zugestellt. {sp3} kommt vor den Zielspieler, übernimmt den Ball und beendet den kurzen Ballbesitz.'=>
                    '{sp3} geht beim Einwurf von {sp1} dazwischen. {sp2} kommt nicht an den Ball.',
                'Missverständnis an der Seitenlinie: {sp1} wirft in den Lauf, {sp2} bleibt stehen. {sp3} nutzt die offene Situation und erobert den Ball.'=>
                    'Ballverlust beim Einwurf. Statt {sp2} erreicht {sp3} den Ball von {sp1}.',
                '{sp1} wirft auf {sp2} ein. Der Zielspieler schirmt den Ball gegen {sp3} ab, gewinnt das körperliche Duell und legt kontrolliert auf {sp4} ab.'=>
                    '{sp1} wirft auf {sp2} ein. Der setzt sich gegen {sp3} durch und kontrolliert den Ball.',
                'Unmittelbar nach dem Einwurf von {sp1} setzt {sp3} den Empfänger unter Druck. {sp2} bleibt stabil, behauptet den Ball und hält die Aktion am Leben.'=>
                    'Nach dem Einwurf von {sp1} behauptet {sp2} den Ball gegen {sp3}.',
                '{sp2} verarbeitet den Einwurf von {sp1} mit dem Rücken zum Tor. Gegen {sp3} setzt er sich durch und öffnet anschließend den Weg für {sp4}.'=>
                    '{sp2} gewinnt die umkämpfte Annahme gegen {sp3}. Der Einwurf kam von {sp1}.',
                'Der Einwurf wird zur direkten Duellsituation. {sp2} gewinnt sie gegen {sp3}, nimmt den zweiten Ball mit und verschafft seiner Mannschaft neuen Raum.'=>
                    'Umkämpfter Einwurf von {sp1}. {sp2} kommt gegen {sp3} an den Ball und behält ihn.',
                '{sp1} sucht {sp2} per Einwurf. {sp3} bleibt eng am Zielspieler, entscheidet den folgenden Zweikampf für sich und bringt den Ball unter Kontrolle.'=>
                    '{sp1} sucht {sp2} per Einwurf. Im Duell um den Ball setzt sich {sp3} durch.',
                '{sp2} kann den Einwurf von {sp1} nicht sauber festmachen. {sp3} setzt robust nach, gewinnt das Duell und leitet den Ballbesitzwechsel ein.'=>
                    '{sp2} und {sp3} gehen zum Einwurf von {sp1}. {sp3} gewinnt den Ball.',
                'Nach dem Einwurf entsteht an der Linie ein intensiver Zweikampf. {sp3} drängt {sp2} vom Ball und verhindert die geplante Ablage auf {sp4}.'=>
                    'Nach dem Einwurf von {sp1} geht das Duell gegen {sp2} an {sp3}.',
                '{sp1} bringt den Ball auf {sp2}, doch {sp3} hat den Laufweg gelesen. Der Verteidiger geht entschlossen ins Duell und gewinnt den Ball.'=>
                    '{sp3} behauptet sich bei der Annahme gegen {sp2} und gewinnt den Einwurf von {sp1} für seine Mannschaft.',
            ];
            $text=$verifiedThrowIns[$text]??$text;
        }
        $slide=$f['decision_incident']['physical_contact']['sliding_tackle_resolution']??array();
        if($category==='Foul_ohne_Karte' && ($slide['outcome']??'')==='foul' && ($slide['model']??'')===SpatialSlidingTackle::MODEL) {
            $text=str_replace('{sp1} kommt gegen {sp2} einen Schritt zu spät.','{sp1} kommt mit seiner Grätsche gegen {sp2} zu spät.',$text);
            $text=str_replace('{sp1} kommt im Zweikampf einen Moment zu spät und trifft {sp2}.','{sp1} kommt mit seiner Grätsche zu spät und trifft {sp2}.',$text);
        }
        if($category==='Auswechslung' && ($scene['event_type']??'')==='substitution') {
            // These originals combine a real substitution with unrecorded
            // applause, intentions, fatigue or a promised tactical effect.
            // Preserve their factual grammatical core; never infer the motive.
            if(preg_match('/\{sp1\} macht Platz für \{sp2\}/u',$text))$text='{sp1} macht Platz für {sp2}.';
            elseif(preg_match('/tauscht \{sp1\} gegen \{sp2\}/u',$text))$text='Der Trainer tauscht {sp1} gegen {sp2}.';
            elseif(preg_match('/bringt \{sp2\} für \{sp1\}/u',$text))$text='Der Trainer bringt {sp2} für {sp1}.';
            elseif(preg_match('/durch \{sp2\} ersetzt/u',$text))$text='{sp1} wird durch {sp2} ersetzt.';
            elseif(preg_match('/\{sp2\} betritt (?:den Rasen|das Spielfeld)/u',$text))$text='{sp1} verlässt das Feld, {sp2} betritt den Rasen.';
            elseif(preg_match('/\{sp1\} geht/u',$text))$text='{sp1} geht, {sp2} kommt.';
            else $text='{sp1} wird ausgewechselt. {sp2} kommt ins Spiel.';
        }
        $text=preg_replace('/\b1 Minuten werden nachgespielt\b/u','1 Minute wird nachgespielt',$text);
        if(strpos($category,'Karte_')===0)$text=preg_replace('/\bJetzt auch Gelb\b/u','Jetzt Gelb',$text);
        if(($scene['event_type']??'')==='shot' && !empty($f['shot_flight'])) {
            $target=FootballSpatialLanguage::target(array('flags'=>$f));
            if($target!=='' && in_array($scene['event_subtype'],array('wide','over'),true)) {
                $text=preg_replace('/(?:Der Ball geht am Gehäuse vorbei\.|Der Abschluss findet nicht den Weg aufs Tor\.|Die Richtung stimmt diesmal nicht\.|Daraus entsteht keine Gefahr für das Tor\.|Der Versuch verfehlt das Tor\.|Der Abschluss verfehlt das Ziel\.)/u','Der Ball geht '.$target.'.',$text);
            }
        }
        if($category==='Dribbling_1gegen1_gewonnen' && !empty($trick['succeeded'])
            && in_array($trick['action']??'',array('body_feint','stepover','direction_change'),true)) {
            $text=str_replace('nimmt Tempo auf und sucht bewusst das direkte Duell','geht ins direkte Duell',$text);
            $text=str_replace('Mit einer schnellen Finte','Mit '.array('body_feint'=>'einer Körpertäuschung','stepover'=>'einem Übersteiger','direction_change'=>'einem Richtungswechsel')[$trick['action']],$text);
        }
        if($category==='Sprintduell_nach_Steilpass' && ($f['race_resolution']['kind']??'')==='through_pass') {
            $text=str_replace('Ein Steilpass öffnet den Raum hinter der Abwehr.','Nach dem Steilpass geht es um den Ball.',$text);
            $text=str_replace('{sp2} dreht um und nimmt das direkte Laufduell auf.','{sp1} und {sp2} nehmen das Laufduell auf.',$text);
            $text=str_replace(array('Der Ball wird hinter die letzte Linie gespielt.','Das Zuspiel durch die Kette zwingt beide Spieler ins volle Tempo.'),
                array('Ein Steilpass leitet das Laufduell ein.','Nach dem Steilpass gehen beide Spieler zum Ball.'),$text);
        }
        if(strpos($category,'Sprintduell')===0) {
            $text=preg_replace('/(?:Jetzt muss der erste Kontakt[^.!?]*[.!?]|Die Aktion bleibt dadurch am Leben\.|Nun entscheidet die technische Anschlussaktion[^.!?]*[.!?])/u','',$text);
            $text=str_replace('Der Sprint wird belohnt: ','',$text);
        }
        if($category==='Ecke_Tor') {
            $text=str_replace(array('präzise in die Gefahrenzone','entschlossen zum Tor','konsequent'),array('in den Strafraum','zum Tor',''),$text);
            $text=preg_replace('/; \{sp3\} kann den Treffer nicht verhindern\./u','.',$text);
        }
        if (in_array($category,['Flanke_Gefangen','Flanke_Herausgefaustet'],true)
            && !str_contains($text,'{sp4}')) {
            // Migrate only the identified keeper subject. sp2 still denotes the target everywhere else.
            $text=preg_replace('/\{sp2\}(?= (?:kommt aus seinem Tor|fängt die (?:Flanke|Hereingabe)|faustet den Ball))/u','{sp4}',$text);
        }
        // Strip generated padding before hashing so identical endings share a repeat window.
        $text=preg_replace('/^(?:(?:Die Situation entwickelt sich schnell|Die Szene entwickelt sich|Jetzt geht es schnell|Dann öffnet sich der Raum|Der Angriff nimmt Tempo auf|Im entscheidenden Moment):\s*)+/u','',$text);
        if (in_array($category,['Parade_zur_Ecke','Flankenblock_zur_Ecke','Schussblock_zur_Ecke'],true)) {
            $text=preg_replace('/^[^{}.!?]{1,110}:\s*(?=\{sp[12]\})/u','',$text);
            $text=strtr($text,[
                'Der Ball ist aus dem Spiel und nach dem letzten defensiven Kontakt folgt ein Eckstoss.'=>'Ecke für {ma1}.',
                'Die Abwehr verhindert Schlimmeres, muss nun aber den anschliessenden Eckball verteidigen.'=>'Eckball für {ma1}.',
                'von aussen'=>'von außen','ueber die eigene Torauslinie'=>'zur Ecke','faelscht'=>'fälscht',
                'Ecke fuer die angreifende Mannschaft.'=>'','Eckball fuer'=>'Eckball für',
                'Der letzte Kontakt kommt von der Defensive - folgerichtig gibt es Eckball.'=>'Eckball.',
                'Die unmittelbare Gefahr ist abgewehrt, doch es geht mit einer Ecke weiter.'=>'Es gibt Ecke.',
            ]);
            $text=str_replace(['zur Ecke. Eckball.','zur Ecke. Es gibt Ecke.','zur Ecke. Ecke für {ma1}.','zur Ecke. Eckball für {ma1}.'],'zur Ecke.',$text);
            $text=str_replace('Es gibt Ecke.','Eckball für {ma1}.',$text);
        }
        if (($scene['event_type']??'')==='tactical_observation' && !str_contains($text,'{sp')) {
            $text=preg_replace('/^Die Mannschaft\b/u','{ma1}',$text);
            $text=preg_replace('/^(?:Die letzten Aktionen zeigen ein klares Muster: |Der taktische Plan wird auf dem Platz sichtbar\. )/u','',$text);
            $sentences=preg_split('/(?<=[.!?])\s+/u',trim($text));
            $text=implode(' ',array_slice($sentences,0,2));
            if ($text!=='') $text=mb_strtoupper(mb_substr($text,0,1)).mb_substr($text,1);
        }
        if ($category==='Box_Defending') {
            $text=preg_replace('/^(?:Jetzt|In dieser Phase|Im nächsten Angriff): /u','',$text);
            $text=preg_replace('/ (?:Das schafft eine neue Spielsituation|Die Aktion verändert die Staffelung|Der Gegner muss darauf reagieren)\.$/u','',$text);
        }
        $text=str_replace(['trifft zum Treffer!','Kanter-Tor!'],['trifft!','Kontertor!'],$text);
        // Repair known legacy seeded typos/artifacts so DB texts remain usable instead of being discarded.
        $text=str_ireplace(
            array(
                'das Kühlhaus der Enttäuschung ist spürbar',
                'Kühlhaus der Enttäuschung',
                'Der Bart fliesst und der Ball saust',
                'Bart fliesst',
                'das Radius des Tores',
                'Und es steht Tor!',
                ', es steht Tor!',
                'Es steht Tor!',
                'köpfelt',
                'doch der Ball das Tor nicht findet',
                'Am Ende der Ball das Tor nicht findet',
                '; der Ball das Tor nicht findet',
                'aber der Ball das Tor nicht findet',
                'Diesmal der Ball das Tor nicht findet',
                'Am Ende die spektakuläre Idee am Ziel vorbeigeht',
                'doch die Flugkurve am Tor vorbeiführt',
            ),
            array(
                'die Enttäuschung ist deutlich spürbar',
                'Gefühl der Enttäuschung',
                'Der Ball zischt und saust',
                'Schuss misslingt',
                'das Gehäuse',
                'Und da ist das Tor!',
                ' – Tor!',
                'Tor!',
                'köpft',
                'doch der Ball findet das Tor nicht',
                'Am Ende findet der Ball das Tor nicht',
                '; der Ball findet das Tor nicht',
                'aber der Ball findet das Tor nicht',
                'Diesmal findet der Ball das Tor nicht',
                'Am Ende geht die spektakuläre Idee am Ziel vorbei',
                'doch die Flugkurve führt am Tor vorbei',
            ),
            $text
        );
        // Clean corrupted leading '?' emoji placeholders, stray markdown backticks, and contradictory La-Croqueta/Flanke tail.
        $text=preg_replace('/^\?\s+/u','',$text);
        $text=str_replace('`','',$text);
        $text=str_replace('La Croqueta von {sp2}. Wie immer die perfekte Flanke!','La Croqueta von {sp2}.',$text);
        // Known generated filler is neither physical evidence nor useful journalism.
        $text=preg_replace('/(?:Der Abschluss beendet den Spielzug konsequent\.|Der Treffer ist die direkte Folge dieses Angriffs\.|So ein Treffer entsteht nur, wenn Timing, Technik und Entschlossenheit perfekt zusammenpassen\.)/u','',$text);
        $text=trim(preg_replace('/[ \t]+/u',' ',$text));
        // Add readable paragraph breaks for very long dramatic texts (>350 chars).
        if(mb_strlen($text,'UTF-8')>350 && strpos($text,"\n")===false) {
            $sents=preg_split('/(?<=[.!?])\s+/u',$text);
            if(is_array($sents) && count($sents)>=4) {
                $chunks=array_chunk($sents,max(2,(int)ceil(count($sents)/3)));
                $text=implode("\n\n",array_map(fn($c)=>implode(' ',$c),$chunks));
            }
        }
        if($text!==$original){$row['original_text_hash']=hash('sha256',$original);$row['nachricht']=$text;$row['semantic_repair']='R31_scene_clause_overlay_v1';}
        return $row;
    }
}
