<?php
/**
 * Migration 202611290001: 348 Authentische TV-Broadcast Liveticker-Szenen (Sky/DAZN/BBC MOTD Edition)
 * Idempotenter Import in spiel_text ohne Dubletten.
 */
final class BroadcastTickerScenesExpansion202611290001 {
    public static function up(DbConnection $db): void {
        $stmt = $db->connection->prepare(
            "INSERT INTO `spiel_text` (`aktion`, `nachricht`, `competition_type`, `competition_phase`, `active`, `selection_weight`, `variant_group`) " .
            "SELECT ?, ?, 'all', 'all', 1, ?, ? FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `spiel_text` WHERE `nachricht` = ?)"
        );
        if (!$stmt) {
            throw new RuntimeException("Prepare statement failed: " . $db->connection->error);
        }
        
        $scenes = self::getScenes();
        $imported = 0;
        
        foreach ($scenes as $scene) {
            $stmt->bind_param('ssiss', $scene['aktion'], $scene['nachricht'], $scene['selection_weight'], $scene['variant_group'], $scene['nachricht']);
            $stmt->execute();
            if ($stmt->affected_rows > 0) {
                $imported++;
            }
        }
        $stmt->close();
    }
    
    public static function getScenes(): array {
        return array (
  0 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>⚽ UNGLAUBLICH! DAS GIBT ES NICHT! Magischer Außenrist-Lupfer lässt das Stadion explodieren!</strong> Ich fasse es nicht, was für ein Tor! Halten Sie sich fest! Die Kugel läuft über drei Stationen wie am Reißbrett: `{sp1}` schlägt den scharfen Diagonalball auf den rechten Flügel, wo `{sp2}` direkt klatschen lässt. `{sp3}` eilt heran, doch mit einer winzigen, fast unscheinbaren Körpertäuschung lässt `{sp3}` seinen Gegenspieler ins Leere rauschen. Und jetzt schauen Sie hin: Torhüter `{sp4}` steht vielleicht einen halben Meter zu weit vor dem Kasten. Jeder rechnet mit der wuchtigen Flanke auf den zweiten Pfosten – doch `{sp3}` streichelt das Leder mit der Außenseite! Der Ball steigt, rotiert wie in Zeitlupe durch die Luft, segelt über die hochgerissenen Fäuste von `{sp4}` und über die vergebens hechtenden `{sp5}` und `{sp6}` hinweg – und klatscht millimetergenau an den rechten Innenpfosten und ins Netz! Das ganze Stadion steht Kopf, die Auswechselbank stürmt aufs Feld, das ist Fußball-Poesie für die Ewigkeit!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_1',
  ),
  1 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>⚽ WELTKLASSE! Erst narrt er zwei Grätschen, dann lupft er mit aufreizender Arroganz!</strong> Was für eine Abzockerei vor dem Kasten! Ein Schnittstellenpass von `{sp1}` hebelt das Mittelfeld aus. `{sp2}` nimmt die Kugel mit dem Rücken zum Tor am Fünfmeterraum an. In seinem Rücken rauschen gleich zwei Verteidiger heran: `{sp3}` grätscht von links, `{sp4}` wirft sich von rechts in die Schussbahn. Doch `{sp2}` schlägt einen Haken im Stand – und beide Verteidiger rutschen synchron auf dem Hosenboden ins Aus! Der Fünfmeterraum brennt! Keeper `{sp5}` wirft sich panisch nach vorne, um den Schusswinkel zu verkürzen. Doch mit einer aufreizenden Ruhe chippt `{sp2}` das Spielgerät mit der Fußspitze über den am Boden liegenden Torhüter hinweg. Die Kugel tropft sanft ins Netz. Fassungslose Blicke bei `{sp3}` und `{sp4}`, die sich auf dem Rasen sitzend ratlos anschauen. Ein Jahrhundert-Moment!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_1',
  ),
  2 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>⚽ DAS IST GENIALITÄT! Der 20-Meter-Traumheber aus vollem Lauf!</strong> Meine Damen und Herren, erheben Sie sich von Ihren Sitzen! Ein Treffer, über den man in zwanzig Jahren noch sprechen wird! Aus der eigenen Hälfte treibt `{sp1}` den Ball unaufhaltsam nach vorne, schüttelt `{sp2}` im Laufduell mit purer Physis ab. `{sp3}` weicht panisch zurück, um die Passwege zuzustellen. Doch `{sp1}` hat ganz andere Pläne. Aus vollem Lauf, 22 Meter vor dem Tor, hebt er nur ganz kurz den Kopf. Er sieht, dass Torwart `{sp4}` drei Schritte vor der Linie klebt. Ohne anzuhalten, ohne auszuholen – ein zarter Schlenzer mit der rechten Schuhspitze! Der Ball schraubt sich hoch, wie eine perfekte Parabel. `{sp4}` rudert wild mit den Armen, stolpert im Rückwärtslaufen über die eigenen Beine. `{sp5}` sprintet hinterher, wirft sich mit dem Kopf auf die Torlinie – vergeblich! Der Ball küsst die Unterkante der Latte und schlägt im Tor ein! Fassungslosigkeit im Gesicht von `{sp4}`, ohrenbetäubender Jubel auf den Rängen!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_2',
  ),
  3 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>⚽ WIE AUF DER PLAYSTATION! Traumkombination zerlegt die gesamte Abwehrkette!</strong> Schauen Sie sich dieses Kunstwerk an! Das ist Fußball vom anderen Stern! Alles beginnt am Mittelkreis: `{sp1}` findet `{sp2}`, Doppelpass im Höchsttempo gegen das aggressive Anlaufen von `{sp3}` und `{sp4}`. Weitergeleitet auf `{sp5}`, der mit dem ersten Kontakt durch die Beine von `{sp6}` in die Gasse sticht! Dort taucht `{sp7}` frei vor dem Sechzehner auf. Innenverteidiger `{sp8}` setzt zur Verzweiflungsgrätsche an, Torhüter `{sp9}` stürmt mit ausgebreiteten Armen heraus. Aber `{sp7}` berührt das Leder nur mit der Schuhspitze – ein federleichter Lupfer, kaum zwei Meter hoch, aber millimetergenau getimt! Der Ball schwebt über die Arme des Keepers hinweg und tänzelt hinter die Torlinie. Fünf gegnerische Spieler stehen regungslos da und können nur noch staunen!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_3',
  ),
  4 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>⚽ UNWIRKLICH! Getanzt, verhöhnt und aus spitzem Winkel über drei Mann hinweg gelupft!</strong> Das darf doch wohl nicht wahr sein! Was für eine Zaubershow im Sechzehner! `{sp1}` nimmt den Ball an der Außenbahn auf, vernascht `{sp2}` mit zwei blitzschnellen Übersteigern und dringt in den Strafraum ein. Torhüter `{sp3}` hechtet aus dem Kasten, doch `{sp1}` verzögert mit der Sohle, dreht sich um die eigene Achse und lässt `{sp3}` und `{sp4}` wie Slalomstangen stehen! Jetzt ist der Winkel unfassbar spitz, fast auf Höhe der Grundlinie. Doch anstatt querzulegen, dreht sich `{sp1}` kurz ein, blickt nicht einmal zum Kasten und streichelt den Ball mit dem linken Außenrist. Eine surreale Flugkurve: Der Ball steigt steil in die Luft, fliegt über den verdutzten `{sp5}` hinweg und senkt sich haargenau in den langen oberen Torwinkel! Die Kommentatorenkabine steht Kopf – so etwas hat diese Liga noch nicht gesehen!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_1',
  ),
  5 => 
  array (
    'aktion' => 'Karte_rot',
    'nachricht' => '<strong>🟥 SCHOCK AUF DEM PLATZ! Glatt Rot nach Kung-Fu-Tritt am Kopf!</strong> Oh mein Gott! Das sieht böse aus, ganz böse! Im Mittelfeld segelt ein langer Ball durch die Luft. `{sp1}` will den Ball mit dem Fuß annehmen, springt ab und reißt das Bein mit offener Sohle auf Brusthöhe hoch. Doch von der Seite kommt `{sp2}` mit dem Kopf heran – und wird mit vollem Karacho im Gesicht getroffen! Ein dumpfer Schlag hallt durch das Stadion! `{sp2}` sackt wie vom Blitz getroffen zusammen, bleibt regungslos liegen. Sofort stürmen `{sp3}` und `{sp4}` mit weit aufgerissenen Augen auf `{sp1}` zu, es kommt zu heftigstem Schubsen und wütenden Rufen. Der Schiedsrichter sprintet heran, greift ohne den Hauch eines Zögerns an die Gesäßtasche und reißt die Rote Karte nach oben! Glatt Rot! Da gibt es keine zwei Meinungen. Betreuer und Sanitäter rennen auf den Platz, um die stark blutende Wunde an der Schläfe von `{sp2}` zu versorgen. Eine beklemmende Stille legt sich über die Arena.',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_rot_1',
  ),
  6 => 
  array (
    'aktion' => 'Karte_rot',
    'nachricht' => '<strong>🟥 SKANDAL AN DER SEITENLINIE! Tätlichkeit! Er wirft dem Gegner den Ball ins Gesicht!</strong> Unfassbare Szenen, hier brennen einem Profi komplett die Sicherungen durch! An der Außenlinie schirmt `{sp1}` den Ball ab, `{sp2}` stößt ihn von hinten noch leicht in den Rücken und murmelt ein paar giftige Worte. Normalerweise ein harmloses Scharmützel – doch `{sp1}` dreht sich um, in seinen Augen steht purer Hass! Er reißt den Ball vom Boden hoch und pfeffert das Spielgerät aus 30 Zentimetern mit voller Wucht frontal in das Gesicht von `{sp2}`! `{sp2}` geht mit schmerzverzerrtem Gesicht zu Boden. Sofort bricht die Hölle los! `{sp3}` und `{sp4}` packen `{sp1}` am Trikot, reißen ihn fast zu Boden, Betreuer beider Teams müssen auf das Feld stürmen, um eine Massenschlägerei zu verhindern. Der Schiedsrichter steht zwei Meter daneben, trennt die Streithähne und zückt sofort die Rote Karte! Glatt Rot wegen einer glasklaren Tätlichkeit! Völlig indiskutabel, wie kann man sich zu so einer Aktion hinreißen lassen?!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_rot_2',
  ),
  7 => 
  array (
    'aktion' => 'Karte_rot',
    'nachricht' => '<strong>💥 DIE NERVEN LIEGEN BLANK! Wilde Rudelbildung nach feigem Tritt gegen den Torwart!</strong> Jetzt eskaliert es hier komplett! Torwart `{sp1}` fängt eine Flanke im Fünfmeterraum sicher ab und liegt schützend auf dem Ball. Doch Stürmer `{sp2}` zieht nicht zurück, sondern rutscht mit beiden Beinen voran voll in die Rippen des Keepers hinein! Ein feiges, gefährliches Einsteigen! Innenverteidiger `{sp3}` sieht rot: Er sprintet herbei, rammt `{sp2}` mit einem Bodycheck zu Boden! Augenblicke später stürmen zehn Spieler von beiden Seiten aufeinander zu: `{sp4}` packt `{sp5}` am Hals, `{sp6}` wird von hinten umgestoßen. Schreie, Handgreiflichkeiten, wüste Beleidigungen vor dem Tor! Das Schiedsrichtergespann braucht fast drei Minuten, um die beiden Lager mühsam zu trennen. Das Urteil: Glatt Rot für `{sp2}` wegen des brutalen Fouls am Torwart und Gelb für `{sp3}` und `{sp4}` für die handgreifliche Rudelbildung. Das Spiel steht kurz vor dem Abbruch!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_rot_3',
  ),
  8 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🟨 GIFT IM SPIEL! Blutende Lippe und Stirn an Stirn im Mittelkreis!</strong> Das ist kein Fußball mehr, das ist Krieg auf dem Rasen! `{sp1}` und `{sp2}` beharken sich seit der ersten Minute. Bei einem harmlosen Zweikampf im Mittelfeld fährt `{sp1}` den Ellbogen knallhart aus und erwischt `{sp2}` voll am Mund! `{sp2}` geht zu Boden, spuckt Blut – rappelt sich dann aber mit glühenden Augen auf, sprintet auf `{sp1}` zu und presst seine Stirn mit voller Wucht gegen die Stirn seines Gegners! Nase an Nase, die Adern an den Hälsen pulsieren, wüste Beschimpfungen fliegen im Sekundentakt! `{sp3}` und `{sp4}` versuchen verzweifelt, die beiden Alphatiere auseinanderzureißen. Das Stadion kocht, gellende Pfiffe von den Rängen! Der Schiedsrichter zitiert beide Streithähne zu sich, redet Tacheles und verteilt Gelb an `{sp1}`. Ein Pulverfass, das jederzeit wieder hochgehen kann!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_4',
  ),
  9 => 
  array (
    'aktion' => 'Torschuss_abgewehrt',
    'nachricht' => '<strong>🛡️ WAS FÜR EIN EINSATZ! Er wirft sich auf allen Vieren mit dem Kopf in den Schuss!</strong> Ich glaube meinen Augen nicht! Das ist der verrückteste, mutigste und heroischste Abwehrmoment der gesamten Saison! `{sp1}` rutscht im Laufduell gegen `{sp2}` unglücklich weg und knallt auf den Bauch. Die Kugel landet frei bei `{sp3}`, der aus elf Metern das leere Eck anvisiert und abziehen will. Normale Spieler würden aufgeben – doch `{sp1}` robbt wie eine Raubkatze auf Händen und Knien über das nasse Gras und hechtet im allerletzten Sekundenbruchteil mit dem Kopf voraus auf den Rasen! `{sp3}` zieht voll ab – und trifft die Stirn des am Boden liegenden `{sp1}`! Der Ball prallt ins Toraus! `{sp3}` schlägt die Hände vors Gesicht, `{sp4}` reißt fassungslos die Arme hoch. Die gesamte Abwehr begräbt `{sp1}` auf dem Hosenboden unter sich. Was für ein unbändiger Wille!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_torschuss_abgewehrt_1',
  ),
  10 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🧤 DER VERRÜCKTESTE KEEPER DER WELT! 30-Meter-Flugkopfball rettet in höchster Not!</strong> Völliger Wahnsinn! Ein Steilpass hebelt die weit aufgerückte Abwehrkette aus, `{sp1}` und `{sp2}` starten im Vollsprint durch und haben freie Bahn auf das verwaiste Tor. Doch was macht der Torwart?! `{sp3}` kennt keine Angst, sprintet wie von der Tarantel gestochen 30 Meter aus seinem Sechzehner heraus! Im letzten Moment merkt er, dass `{sp1}` den Ball an ihm vorbeilupfen will. Was folgt, trotzt jeder Schwerkraft: `{sp3}` springt horizontal mit dem Kopf voran durch die Luft, wie ein Schwimmer vom Startblock, und köpft die Kugel mit einem spektakulären Hechtkopfball direkt vor den Füßen des Angreifers ins Seitenaus! Beide Spieler kollidieren in der Luft und landen krachend auf dem Rasen. Die Zuschauer springen von den Sitzen – eine Rettungstat für die Ewigkeit!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_5',
  ),
  11 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>⛑️ DRAMA AUF DER LINIE! Rettung in letzter Sekunde – und der Pfosteneinschlag!</strong> Mein Gott, das tut schon beim Zuschauen weh! `{sp1}` umkurvt den herausstürzenden Torwart `{sp2}` und schiebt den Ball aus spitzem Winkel in Richtung des leeren Tores. Der Ball rollt, die Fans der Gäste jubeln schon – doch aus dem Nichts schießt `{sp3}` im Tiefflug heran! Auf der Torlinie streckt er das lange Bein aus, kratzt das Spielgerät mit den Stollen von der Linie – kann aber durch das irre Tempo nicht mehr bremsen und kracht mit voller Wucht und ungeschützt mit dem Becken gegen den massiven Torpfosten! Das Torgestänge wackelt bedrohlich, `{sp3}` bleibt regungslos im Tornetz liegen. Sofort winken `{sp4}` und `{sp5}` panisch den Mannschaftsarzt auf den Platz. Eine aufopferungsvolle Heldentat, die mit tosendem Applaus beider Fanlager gewürdigt wird, als `{sp3}` nach bangen Minuten mühsam wieder auf die Beine kommt.',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_6',
  ),
  12 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🤦 DAS DARF DOCH NICHT WAHR SEIN! Er stolpert über die eigenen Beine vor dem leeren Tor!</strong> Schlagen Sie die Hände über dem Kopf zusammen, das ist Slapstick pur! `{sp1}` bekommt den perfekten Steilpass serviert, lässt `{sp2}` und `{sp3}` mit zwei raumgreifenden Schritten wie Statisten stehen und umkurvt elegant den herausstürzenden Torhüter `{sp4}`. Das Tor ist meilenweit offen, kein Gegenspieler mehr in Sicht. Fünf Meter vor der Linie muss er den Ball nur noch hineinschieben. Doch plötzlich – man mag es nicht glauben – verheddert sich `{sp1}` ohne jede gegnerische Berührung in den eigenen Stollen, stolpert wie ein Betrunkener, rudert verzweifelt mit den Armen und klatscht der Länge nach mit dem Gesicht voran in den Rasen! Der Ball kullert gemächlich am Pfosten vorbei ins Toraus. Auf der Trainerbank sinkt der Coach fassungslos in sich zusammen, während die gegnerischen Fans in schallendes Gelächter ausbrechen!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_7',
  ),
  13 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>⚽ EIN ALBTRAUM VON EINEM MISSVERSTÄNDNIS! Eiskalt ins leere Tor bestraft!</strong> Das ist die absolute Höchststrafe für jeden Trainer! Ein völlig harmloser Rückpass von `{sp1}` aus dem Halbfeld. Innenverteidiger `{sp2}` schirmt den Ball ab und verlässt sich darauf, dass Torwart `{sp3}` herauskommt. Doch `{sp3}` bleibt wie angewurzelt auf der Torlinie stehen und winkt ab! Keiner geht zum Ball, die beiden schreien sich gegenseitig an – und die Kugel rollt herrenlos durch den Strafraum! Plötzlich schießt `{sp4}` aus dem toten Winkel heran, spritzt blitzschnell zwischen die beiden verdutzten Akteure, spitzelt das Leder an `{sp2}` vorbei und schiebt seelenruhig in die verwaisten Maschen ein! Totenstille im Stadion! `{sp2}` schlägt fassungslos die Hände vors Gesicht, während `{sp3}` wutentbrannt seine Handschuhe auf den Rasen pfeffert. Ein Slapstick-Treffer für jeden Jahresrückblick!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_8',
  ),
  14 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🎯 EINE UNMENSCHLICHE WILLENSLEISTUNG! Im Stürzen noch die Traumvorlage serviert!</strong> Was für ein Herz, was für ein Kämpfer! `{sp1}` wird am Sechzehner von `{sp2}` rüde von den Beinen geholt. Der Schiedsrichter setzt die Pfeife schon an den Mund, `{sp3}` und `{sp4}` schalten bereits ab und warten auf den Pfiff. Doch `{sp1}` will den Freistoß nicht! Im Fallen, während er mit dem Oberkörper über den nassen Rasen schlittert, streckt er das linke Bein aus und spitzelt den Ball im Liegen millimetergenau durch die Beine von `{sp3}`! Der Pass landet exakt im Lauf von `{sp5}`, der freie Bahn hat und die Kugel aus zehn Metern humorlos an Torhüter `{sp6}` vorbei unter die Latte hämmert! Der Schiedsrichter zeigt sofort Tor an – Vorteil perfekt genutzt! Die gesamte Mannschaft stürmt nicht zum Torschützen, sondern begräbt Vorlagengeber `{sp1}` im Gras unter sich.',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_9',
  ),
  15 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>⚽ DAS IST REINSTE ZAUBEREI! Die Trivela-Bananenflanke hebelt fünf Abwehrspieler aus!</strong> Gänsehaut pur bei dieser Szene! `{sp1}` wird auf dem rechten Flügel von `{sp2}` gestellt, tritt einmal auf den Ball und blickt kurz in den Strafraum. Dort haben sich `{sp3}` und `{sp4}` massiert formiert. Ein normaler Pass ist unmöglich. Doch `{sp1}` zaubert: Mit dem rechten Außenrist zieht er durch den Ball – und verleiht der Kugel eine irre Krümmung! Der Ball rotiert um `{sp2}` herum, fliegt mit unverschämter Kurve über die Köpfe von Innenverteidiger `{sp3}` und `{sp4}` hinweg genau in den freien Raum am zweiten Pfosten. Dort rauscht `{sp5}` heran, setzt zum wuchtigen Flugkopfball an und nagelt das Ding gegen die Laufrichtung von Schlussmann `{sp6}` in die Maschen! Ein Assist für die Geschichtsbücher, die Fans reiben sich ungläubig die Augen!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_10',
  ),
  16 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>⚽ ZUNGENSCHNALZEN! Der No-Look-Hackentrick tunnelt den Verteidiger!</strong> Das ist pure Frechheit, das ist Fußballkunst auf allerhöchstem Niveau! Vor dem Sechzehner wird `{sp1}` von `{sp2}` und `{sp3}` in die Zange genommen. Mit dem Rücken zum Tor deutet er den Rückpass an. Doch im selben Moment sieht er aus dem Augenwinkel, dass `{sp2}` die Beine leicht öffnet. Blind, ohne hinzusehen, stößt `{sp1}` die Hacke nach hinten – und schiebt das Leder eiskalt durch die Hosenträger von `{sp2}`! Der Pass rollt wie an der Schnur gezogen in die Schnittstelle zu `{sp4}`. Innenverteidiger `{sp5}` kommt den berühmten Schritt zu spät, und `{sp4}` schlenzt das Spielgerät aus zwölf Metern mit traumhafter Präzision flach neben den rechten Pfosten! Torwart `{sp6}` streckt sich vergeblich. Das Stadion verneigt sich vor diesem Geniestreich!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_11',
  ),
  17 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>⚽ KONTER-PERFEKTION! Ein 40-Meter-Laserpass demütigt die aufgerückte Abwehr!</strong> Ein Umschaltmoment, wie er in keinem Lehrbuch schöner stehen könnte! Tief in der eigenen Hälfte grätscht `{sp1}` den Ball fair von den Füßen von `{sp2}` ab. Ein kurzer Blick über die Schulter genügt: 40 Meter weiter vorne startet `{sp3}` den Turbo. `{sp1}` zieht voll durch und schlägt einen Diagonalball, der wie an einem Faden gezogen durch die Nachtluft schneidet! Die Kugel segelt über das gesamte gegnerische Mittelfeld hinweg. `{sp4}` versucht verzweifelt per Kopf zu klären, verschätzt sich jedoch um wenige Zentimeter. `{sp3}` nimmt das Spielgerät im Vollsprint mit dem Oberschenkel mit, lässt `{sp5}` mit einem Haken alt aussehen und nagelt die Kugel aus vollem Lauf unhaltbar für Torhüter `{sp6}` ins lange Eck! Was für eine Demonstration von Spielübersicht und Präzision!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_2',
  ),
  18 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>⚽ DÜPIERT UND SERVIERT! Drei Mann genarrt und mustergültig aufgelegt!</strong> Einfach nicht vom Ball zu trennen! `{sp1}` tanzt auf der Außenbahn, lässt `{sp2}` mit einem rasanten Richtungswechsel ins Leere grätschen und marschiert die Grundlinie entlang in den Strafraum. `{sp3}` stellt den Weg zu, doch `{sp1}` schiebt den Ball mit der Sohle vorbei und zieht zur Torauslinie. Keeper `{sp4}` spekuliert auf den frechen Schuss ins kurze Eck und macht die kurze Ecke dicht. Doch `{sp1}` hat das Auge für den völlig freien Mitspieler: Mit überlegener Ruhe legt er scharf am verzweifelt heranstürzenden `{sp5}` vorbei auf den Elfmeterpunkt. Dort steht `{sp6}` mutterseelenallein und schiebt mühelos ins leere Gehäuse ein! Ein Tor, das zu 99 Prozent der genialen Vorarbeit von `{sp1}` gehört.',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_2',
  ),
  19 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>⚽ DER ABSOLUTE DERBY-WAHNSINN IN DER 96. MINUTE! Unfassbarer Slapstick-Treffer reißt das Stadion ab!</strong> Ich drehe durch! Was ist das für ein Sport?! Die 96. Minute läuft, die allerletzte Aktion! Ein völlig verunglückter Verzweiflungsschuss von `{sp1}` wird zur gigantischen Bogenlampe, die Kugel schraubt sich hoch in den Nachthimmel. Alle rechnen mit dem Abpfiff. Der Ball senkt sich tückisch auf die Oberkante der Querlatte. Torhüter `{sp2}` springt hoch, will die Kugel harmlos über die Latte ins Toraus tippen – doch er fummelt, greift daneben und wischt sich das Leder selbst noch einmal an die Unterkante des Torgestänges! Der Ball prallt von der Latte herunter, tickt direkt auf der Torlinie auf! `{sp3}` und `{sp4}` stehen wie erstarrt da, niemand bewegt sich – außer `{sp5}`! Aus fünf Zentimetern drückt er den Kopf an den Ball und nickt die Kugel über die Linie! TOR! Das Spiel ist aus! Das Stadion explodiert, die Trainerbank stürmt geschlossen auf den Platz, während Torwart `{sp2}` fassungslos die Hände vors Gesicht schlägt und auf die Knie sinkt. Das ist pure Tragödie und Ekstase in einem Bild!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_3',
  ),
  20 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>⚽ ER LÄSST SIE ALLE VERZWEIFELN! Erst gelupft, dann die gesamte Abwehr auf den Hosenboden geschickt!</strong> Meine Herren, bitte ziehen Sie den Hut vor diesem Künstler! `{sp1}` wird mit einem millimetergenauen Schnittstellenpass von `{sp2}` auf die Reise geschickt. Torhüter `{sp3}` stürmt aus dem Strafraum – doch `{sp1}` hebt den Ball mit traumwandlerischer Sicherheit über den Keeper hinweg! Aber anstatt den Ball direkt ins leere Tor zu schieben, stoppt er fünf Meter vor der Linie eiskalt ab. Von hinten rauschen `{sp4}` und `{sp5}` in vollem Tempo heran, um sich in den Schuss zu werfen. `{sp1}` täuscht den Abschluss nur kurz an – und lässt beide Verteidiger synchron ins Leere rutschen! `{sp4}` und `{sp5}` schlittern buchstäblich auf dem Hosenboden an ihm vorbei! `{sp1}` wartet, schaut sich die beiden am Boden liegenden Abwehrspieler an und schiebt die Kugel dann mit aufreizender Lässigkeit ins verwaiste Tor. Eine Meisterleistung von unfassbarer Eleganz!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_12',
  ),
  21 => 
  array (
    'aktion' => 'Freistoss_Tor',
    'nachricht' => '<strong>⚽ FREISTOSS-KUNSTWERK! Mauer komplett düpiert – Traumtor per Volley-Dropkick!</strong> Was für ein Schachzug auf dem grünen Rasen! 19 Meter vor dem Kasten, zentrale Position. Drei Spieler beratschlagen sich. `{sp1}` läuft an, macht eine aggressive Schussbewegung – und bricht im letzten Moment ab. Die gegnerische Mauer mit `{sp2}`, `{sp3}` und `{sp4}` springt geschlossen hoch. Genau in diesem Sekundenbruchteil tippt `{sp5}` den Ball sanft an und löffelt die Kugel mit viel Gefühl über die Köpfe der hochspringenden Mauer hinweg! Dahinter schleicht sich `{sp6}` im toten Winkel von `{sp7}` davon, nimmt die herabsinkende Kugel direkt aus der Luft und donnert sie per Dropkick mit 110 km/h unter die Querlatte! Torhüter `{sp8}` hat nicht den Hauch einer Abwehrchance, schaut nur hinterher. Ein perfekt einstudiertes Meisterwerk!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_freistoss_tor_1',
  ),
  22 => 
  array (
    'aktion' => 'Freistoss_Tor',
    'nachricht' => '<strong>🎯 DAS ALUMINIUM WACKELT NOCH! Ein 30-Meter-Strahl lässt den Kasten erbeben!</strong> Du lieber Himmel, was war das für ein Strahl?! Aus gut 30 Metern nimmt `{sp1}` Anlauf zum Freistoß. Ein dumpfer Schlag hallt durch das Rund, der Ball entwickelt eine unfassbare Flatterkurve! Mit unnachahmlichem Effet zischt das Geschoss über die hochsteigenden `{sp2}` und `{sp3}` hinweg. Die Kugel dreht sich im letzten Moment nach außen weg – Torhüter `{sp4}` hebt ab, streckt sich bis in die Haarspitzen, kommt aber niemals heran! Mit einem ohrenbetäubenden Krachen scheppert das Spielgerät an die Unterkante der Querlatte, prallt senkrecht auf die Linie und springt zurück ins Feld! `{sp5}` setzt zum Nachschuss an, doch `{sp6}` wirft sich mit dem Kopf dazwischen und klärt ins Aus. Die Torlatte vibriert noch Sekunden nach dem Aufprall – was für ein gewaltiger Schuss!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_freistoss_tor_2',
  ),
  23 => 
  array (
    'aktion' => 'Zweikampf',
    'nachricht' => '<strong>🛡️ MONSTER-GRÄTSCHE IM SECHZEHNER! Mit vollem Risiko den Einschlag verhindert!</strong> Was für ein Tackling, was für ein Mut! `{sp1}` tankt sich mit purem Willen an `{sp2}` vorbei und stürmt mit Vollgas in den Sechzehner. Nur noch Torwart `{sp3}` steht vor ihm, der Schussfuß ist bereits voll durchgezogen! Doch aus dem Nichts schießt Innenverteidiger `{sp4}` im Tiefflug heran. Mit einer blitzsauberen, aber markerschütternden Grätsche rauscht er über den nassen Rasen, spitzelt mit den Zehenspitzen millimetergenau den Ball vom Fuß des Stürmers und reißt `{sp1}` durch den gewaltigen Schwung förmlich aus den Schuhen! Beide Akteure überschlagen sich auf dem Grün. Das gesamte Stadion schreit auf, die Trainerbank fordert Elfmeter – doch der Unparteiische sprintet heran und signalisiert mit beiden Händen energisch: Ball gespielt! Weltklasse verteidigt von `{sp4}`, der sich aufrappelt und von seinen Mitspielern frenetisch gefeiert wird!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_zweikampf_1',
  ),
  24 => 
  array (
    'aktion' => 'Karte_gelb',
    'nachricht' => '<strong>🟨 DIESER SCHLAG TAT WEH! Spektakulärer Überschlag nach knochenharter Grätsche!</strong> Ein Geräusch, als würde Holz brechen! `{sp1}` nimmt an der Seitenlinie volles Tempo auf und will den Ball an `{sp2}` vorbeilegen. Doch `{sp2}` kommt wie eine heranrasende Dampfwalze angerauscht! Ohne Rücksicht auf Verluste springt er mit beiden Beinen in das Tackling, trifft zwar den Ball, säbelt `{sp1}` aber mit solcher Wucht um, dass dieser in der Luft einen kompletten 360-Grad-Salto dreht und hart auf den Rücken knallt! Das Stadion hält den Atem an. Augenblicklich springt die gegnerische Bank auf, `{sp3}` und `{sp4}` rennen wutentbrannt auf `{sp2}` zu und schubsen ihn fast über die Bande! Der Schiedsrichter eilt herbei, schützt den Übeltäter und zeigt ihm unter gellendem Pfeifkonzert die Gelbe Karte. Da hat nicht viel zu Glatt Rot gefehlt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_gelb_1',
  ),
  25 => 
  array (
    'aktion' => 'Zweikampf',
    'nachricht' => '<strong>💥 REINSTES MENTALITÄTS-MONSTER! Trotz brutaler Sense sofort wieder da!</strong> Das sind Szenen, die eine Mannschaft zu Meisterschaften tragen! Im hitzigen Derby wird `{sp1}` an der Mittellinie von `{sp2}` mit einer rücksichtslosen Sense von hinten voll umgemäht. Der Schiedsrichter lässt auf Vorteil laufen. Und während jeder andere Spieler sich minutenlang am Boden krümmen würde, federt `{sp1}` wie ein Stehaufmännchen sofort wieder auf die Beine! Mit dreckverschmiertem Trikot und feurigem Blick sprintet er dem Ball hinterher, dreht sich im Laufen zur Fankurve um, ballt beide Fäuste und peitscht die Zuschauer mit wütenden Schreien an! Die Tribünen explodieren förmlich vor Begeisterung, die Dezibel-Werte steigen ins Unermessliche! Das ist purer Krieger-Geist!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_zweikampf_2',
  ),
  26 => 
  array (
    'aktion' => 'Karte_rot',
    'nachricht' => '<strong>🟥 TÄTLICHKEIT! DIE SICHERUNGEN BRENNEN VÖLLIG DURCH! Glatt Rot nach Stoß ins Gesicht!</strong> Drama und Skandal an der Seitenlinie! Nach einem harten Zweikampf beharkt `{sp1}` seinen Kontrahenten `{sp2}` mit einem kleinen, nickligen Nachhaken an den Fersen. Doch was dann folgt, lässt allen im Stadion den Atem stocken: `{sp2}` dreht sich blitzschnell um, baut sich mit Schaum vor dem Mund auf und stößt `{sp1}` mit beiden Händen mit voller Wucht frontal gegen Kinn und Hals! `{sp1}` wird nach hinten geschleudert und kracht rücklings auf den Rasen! Das Stadion tobt! Sofort sprinten `{sp3}` und `{sp4}` herbei, packen `{sp2}` an der Gurgel, Ersatzspieler und Co-Trainer stürmen auf den Platz – pure Rudelbildung! Der Schiedsrichter bahnt sich resolut den Weg durch das Getümmel und zeigt `{sp2}` ohne eine Sekunde zu überlegen die Rote Karte! Glatt Rot wegen Tätlichkeit! Völlig unentschuldbar, `{sp2}` verlässt unter einem gellenden Pfeifkonzert mit gesenktem Kopf das Spielfeld.',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_rot_4',
  ),
  27 => 
  array (
    'aktion' => 'Karte_rot',
    'nachricht' => '<strong>🟥 PURE ZERSTÖRUNGSWUT! Revanche-Tritt von hinten ohne jede Chance auf den Ball!</strong> Eine Szene, die einen einfach nur wütend macht! `{sp1}` verliert auf dem Flügel den Ball gegen den cleveren `{sp2}`. Anstatt fair nachzusetzen, brennt bei `{sp1}` alles durch: Mit irrem Blick sprintet er hinterher und tritt `{sp2}` aus vollem Lauf mit offener Sohle von hinten brutal in die Achillessehne! Ein reiner Racheakt! `{sp2}` schreit vor Schmerzen auf und wälzt sich auf dem Grün. `{sp3}` und `{sp4}` fackeln nicht lange: Sie stürmen auf `{sp1}` zu, rempeln ihn wuchtig an und fordern lauthals Konsequenzen. Der Schiedsrichter rennt sofort dazwischen, schirmt `{sp1}` vor den attackierenden Spielern ab und zieht kompromisslos die Rote Karte! Glatt Rot für dieses feige Frustfoul! Ein absolut beschämender Auftritt.',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_rot_5',
  ),
  28 => 
  array (
    'aktion' => 'Karte_gelb',
    'nachricht' => '<strong>🟨 VERGIFTETE ATMOSPHÄRE! Nach dem Tor wirft er dem Gegner den Ball an den Kopf!</strong> Hier brennt die Luft, pure Provokation! In der Nachspielzeit fällt der dramatische Treffer für `{ma1}`. Während die Torschützen zur Eckfahne eilen, um mit den Fans zu feiern, schnappt sich `{sp1}` den Ball aus den Maschen. Doch anstatt anzustoßen, rennt er gezielt an Abwehrchef `{sp2}` vorbei, der enttäuscht auf den Knien am Boden kauert – und schleudert ihm die Kugel aus einem halben Meter Distanz mit voller Absicht an den Hinterkopf! `{sp3}` und `{sp4}` sehen das, rennen mit wutverzerrten Gesichtern auf `{sp1}` zu und schubsen ihn fast über die Werbebande! Eine wilde Rangelei entbrennt vor den Trainerbänken. Der Schiedsrichter greift energisch durch, trennt die Lager und verwarnt `{sp1}` mit Gelb für diese provokante Respektlosigkeit. Giftiger kann ein Duell kaum sein!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_gelb_2',
  ),
  29 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>⚽ HISTORISCH! DER WAHRHAFTIGE WAHNSINN! Ein 55-Meter-Tor von der Mittellinie!</strong> NEIN! DAS KANN ER NICHT MACHEN! DAS GIBT ES NICHT! Reiben Sie sich die Augen, kneifen Sie sich in den Arm! `{sp1}` erobert am eigenen Mittelkreis den Ball, wird von `{sp2}` überhaupt nicht angegriffen. Jeder rechnet mit dem einfachen Querpass zu `{sp3}`. Doch `{sp1}` hebt nur für den Bruchteil einer Sekunde den Kopf – und sieht, dass Torhüter `{sp4}` völlig sorglos an der Sechzehnergrenze steht! Ohne Zögern, aus satten 55 Metern, zieht `{sp1}` mit dem Vollspann ab! Die Kugel schraubt sich in einer majestätischen, schier endlosen Bogenlampe in den Nachthimmel. Im Stadion wird es schlagartig mucksmäuschenstill. Torwart `{sp4}` begreift die Katastrophe, dreht sich panisch um, sprintet rückwärts, rudert mit den Armen, stolpert fast über die eigenen Fersen. Er hebt ab, greift ins Leere – und die Kugel senkt sich wie von Geisterhand gelenkt unter die Latte ins Netz! Das Stadion explodiert in pure Ekstase! Tausende Menschen reißen die Arme hoch, die Mitspieler jagen `{sp1}` über den gesamten Platz, der Trainer schlägt die Hände vors Gesicht und lacht fassungslos! Ein Treffer für alle Geschichtsbücher des Fußballs!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_13',
  ),
  30 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>⚽ WAS FÜR EINE FLUGKURVE! Die Bananenflanke hebelt vier Abwehrriesen aus!</strong> Das spottet jeder physikalischen Beschreibung! Was für ein Zauberfuß! `{sp1}` bekommt den Ball auf der rechten Außenbahn, weit hinter der Mittellinie. `{sp2}` stellt ihn mit zwei Metern Abstand und rechnet mit dem Sicherheitspass. Doch mit einer unnachahmlichen Körperneigung schlägt `{sp1}` die Kugel mit der rechten Innenseite aus 45 Metern scharf ins Zentrum! Der Ball rotiert mit einem mörderischen Effet durch die Luft, macht eine surreale Kurve um die hochgewachsenen Innenverteidiger `{sp3}` und `{sp4}` herum, die mit dem Kopf nur ins Leere wischen! Am langen Pfosten taucht `{sp5}` im Rücken von `{sp6}` auf, nimmt die maßgeschneiderte Hereingabe im Flug volley und drückt das Ding an Keeper `{sp7}` vorbei in die Maschen! Niemand auf der Welt schlägt solche Bälle! `{sp3}` schüttelt nur den Kopf und applaudiert widerwillig für diesen Jahrhundert-Pass!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_14',
  ),
  31 => 
  array (
    'aktion' => 'Freistoss_Tor',
    'nachricht' => '<strong>⚽ DER FREISTOSS-KÖNIG SCHLÄGT ZU! Millimetergenau in den Knick gezirkelt!</strong> 24 Meter vor dem Gehäuse, halbrechte Position. Ein Raunen geht durch die Ränge, alle wissen, wer sich hier den Ball zurechtlegt. `{sp1}` platziert das Spielgerät, atmet tief durch, fixiert den Torwinkel. In der Mauer postieren sich `{sp2}`, `{sp3}`, `{sp4}` und `{sp5}` auf den Zehenspitzen. Pfiff des Schiedsrichters! `{sp1}` läuft im typisch schrägen Winkel an, setzt den Standfuß perfekt auf und schwingt den rechten Fuß durch. Mit unfassbarem Drall hebt sich der Ball über die hochspringende Mauer hinweg, senkt sich im letzten Moment wie ein Fallbeil nach unten und schlägt unhaltbar im rechten Kreuzeck ein! Torhüter `{sp6}` springt zwar ab, hat aber absolut keine Chance – der Ball küsst das Lattenkreuz und zappelt im Netz! Pure Perfektion! Schöner kann man ein Tor nicht erzielen!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_freistoss_tor_3',
  ),
  32 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>💥 DER TITAN DREHT DURCH! Kung-Fu-Karate-Sprung an der Sechzehnergrenze!</strong> Völlige Hektik in der Hintermannschaft! Alles beginnt mit einem leichtsinnigen Ballverlust: `{sp1}` will das Spiel beruhigen, spielt aber einen katastrophalen Fehlpass genau in die Füße von `{sp2}`. Der gegnerische Spielmacher schaltet blitzschnell, gewinnt das Sprintduell gegen `{sp3}` und steckt die Kugel steil durch die Schnittstelle. `{sp4}` entwischt der Abwehrkette, hat nur noch die Box vor sich! Doch was macht Torhüter `{sp5}`?! Mit weit aufgerissenen Augen und fliegenden Haaren stürmt er aus seinem Kasten, verlässt den Sechzehner – und hebt drei Meter vor `{sp4}` mit einem spektakulären Kung-Fu-Sprung horizontal in die Luft ab! Mit gestrecktem Bein und den Stollen voran fliegt `{sp5}` auf Brusthöhe an `{sp4}` vorbei! `{sp4}` zieht im allerletzten Millisekunden-Bruchteil den Kopf ein, um nicht enthauptet zu werden, und stolpert ins Toraus. Die Pfeife des Schiedsrichters ertönt, das Stadion steht unter Schock! `{sp2}` und `{sp6}` rennen fassungslos auf den Schiedsrichter zu und fordern lautstark Rot. Doch `{sp5}` landet auf den Beinen, brüllt seine eigenen Vorderleute mit hochrotem Kopf an, packt `{sp1}` am Kragen und schüttelt ihn durch! Ein Bild für die Ewigkeit, pures Adrenalin!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_15',
  ),
  33 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🟨 PSYCHOKRIEG PUR! Der Torhüter beißt dem Stürmer in den Hals!</strong> Ein Eckball für die Gäste sorgt für maximale Hochspannung! `{sp1}` schlägt die Hereingabe mit viel Schnitt an den Fünfmeterraum. Im dichten Getümmel behauptet sich `{sp2}` im harten Körpereinsatz gegen `{sp3}` und blockiert geschickt den Laufweg von Torhüter `{sp4}`. Der Schiedsrichter pfeift Stürmerfoul. Doch die Szene ist noch lange nicht vorbei! `{sp4}` schnappt sich das Leder, dreht sich mit fletschenden Zähnen zu `{sp2}` um und baut sich Zentimeter vor dessen Gesicht auf. `{sp2}` lächelt nur provokant – und plötzlich dockt `{sp4}` mit den Zähnen an der Halsschlagader des Stürmers an, als wolle er hineinbeißen! Als `{sp2}` verdutzt zurückweicht, greift `{sp4}` mit den Torwarthandschuhen blitzschnell nach dessen Wange und dreht die Nase um! `{sp5}` und `{sp6}` gehen sofort dazwischen und reißen den wütenden Keeper weg. Schiedsrichter und Linienrichter beraten sich kopfschüttelnd. Am Ende sieht der Torwart Gelb – der Psychokrieg auf dem Platz hat seinen Höhepunkt erreicht!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_16',
  ),
  34 => 
  array (
    'aktion' => 'Torschuss_Pfosten',
    'nachricht' => '<strong>🤦 DAS GIBT ES NICHT! DAS IST PHYSICALLY UNMÖGLICH! Aus zwei Metern über das leere Tor!</strong> Was für eine Achterbahnfahrt der Gefühle! Ein Ballgewinn in der eigenen Hälfte leitet den Traumpass ein: `{sp1}` fängt einen Pass von `{sp2}` mit einer perfekt getimten Grätsche ab, steht blitzschnell auf und bedient `{sp3}` im Mittelkreis. `{sp3}` lässt `{sp4}` mit einer Traum-Finte stehen, zieht das Sprintduell an und schickt `{sp5}` steil. `{sp5}` zündet den Turbo, überläuft `{sp6}`, dringt in den Strafraum ein und legt den Ball am herausstürzenden Torwart `{sp7}` vorbei! Der Kasten ist sperrangelweit offen! Kein Gegenspieler mehr da, das gesamte Stadion springt auf, die Fans reißen schon die Arme zum Jubeln hoch. `{sp5}` läuft auf zwei Meter heran, muss den Ball nur noch ins verwaiste Netz schieben – und setzt das Leder mit voller Wucht über den Querbalken auf die Tribüne! Totenstille! FASSUNGSLOSIGKEIT! Der Trainer sinkt auf die Knie und schlägt die Hände vors Gesicht, `{sp3}` starrt mit offenem Mund ins Leere, während `{sp5}` am Boden sitzt, sich das Trikot über den Kopf zieht und ungläubig grinst. Wie kann man den nicht machen?!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_torschuss_pfosten_1',
  ),
  35 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🎯 DIE GEISTER VOM PFOSTEN! Dreifaches Aluminium-Pech im Fünfmeterraum!</strong> Ich drehe durch, dieses Tor ist verflucht! Eine Szene, die in keinem Saisonrückblick fehlen darf! Ein fulminanter Spielzug: `{sp1}` erkämpft sich den Ball an der Eckfahne gegen `{sp2}`, spielt den Doppelpass mit `{sp3}` und flankt butterweich an den zweiten Pfosten. `{sp4}` gewinnt das Kopfballduell gegen `{sp5}` und drückt das Ding gegen die Laufrichtung des Keepers – PFOSTEN! Das Aluminium scheppert! Der Ball springt zurück, `{sp4}` setzt sofort per Direktabnahme nach – LATTE! Die Kugel prallt senkrecht nach unten auf die Linie! Keeper `{sp6}` liegt bereits geschlagen am Boden. Aus einem Meter Entfernung wirft sich `{sp7}` mit dem Kopf in den Abpraller – und köpft den Ball an den anderen Innenpfosten, von wo die Kugel wieder ins Feld springt, ehe `{sp8}` den Ball mit einer Verzweiflungs-Kerze aus dem Sechzehner bolzt! Drei Schüsse, dreimal Aluminium in vier Sekunden! `{sp4}` und `{sp7}` fallen sich ungläubig in die Arme und können nur noch hysterisch lachen. Das ist das größte Chancenpech der Vereinsgeschichte!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_17',
  ),
  36 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>⚽ FASZINIEREND! EIN ANKLE-BREAKER FÜR DIE GESCHICHTSBÜCHER! Er schickt den Abwehrchef in den Spagat!</strong> Was für eine atemberaubende Schlussphase, dieses Spiel reißt einen förmlich vom Hocker! Die Gäste drängen mit aller Macht auf den Ausgleich, doch an der eigenen Sechzehnergrenze kocht Innenverteidiger `{sp1}` den gegnerischen Stoßstürmer `{sp2}` mit einer überragenden Grätsche ab. Kein Foul, absolut sauber – der Schiedsrichter winkt energisch weiter! Mit schnellem Auge verlagert `{sp1}` das Leder per Außenrist-Pass auf die linke Außenbahn. Dort übernimmt `{sp3}` im Vollsprint, narrt `{sp4}` mit einem frechen Tunnel und bedient `{sp5}` am Strafraumeck. Jetzt wird es vogelwild, schauen Sie sich das an! `{sp5}` nimmt Tempo auf, zieht diagonal nach innen. Ihm stellt sich der erfahrenste Abwehrrecke der Liga entgegen: `{sp6}` baut sich mit breiter Brust auf, will den Passweg zum langen Pfosten zustellen. Doch `{sp5}` deutet mit einer explosiven Bewegung den Schuss ins lange Eck an – und schlägt den Haken im Vollsprint mit der Sohle entgegengesetzt nach links! Eine Körpertäuschung von solch brutaler Wucht und Schärfe, dass `{sp6}` komplett die Bodenhaftung verliert, die Beine unfreiwillig spreizt, im Spagat über den nassen Rasen rutscht und der Länge nach auf den Rücken knallt! Die Tribüne stöhnt laut auf – was für ein Ankle-Breaker! Der Weg zum Kasten ist frei! Torhüter `{sp7}` eilt panisch aus seinem Kasten, macht sich breit wie eine Wand, während `{sp8}` von der Seite mit einer heroischen Verzweiflungsgrätsche heranfliegt. Doch `{sp5}` bleibt eiskalt wie eine Hundeschnauze: Mit dem linken Außenrist chippt er den Ball aus acht Metern über die Fäuste des herabstürzenden Keepers hinweg genau ins rechte Toreck! Das Leder zappelt im Netz, das Stadion versinkt im ohrenbetäubenden Jubel! Auf dem Rasen spielen sich unglaubliche Szenen ab: Torschütze `{sp5}` sprintet mit ausgebreiteten Armen zur Eckfahne und wird von der gesamten Mannschaft unter einer Jubeltraube begraben. Währenddessen sitzt der gedemütigte `{sp6}` immer noch benommen im Sechzehner, fasst sich fassungslos an den Kopf und schaut mit leerem Blick zu den jubelnden Auswärtsfans. Der gegnerische Trainer tobt an der Seitenlinie, tritt gegen eine Trinkflasche und wechselt `{sp6}` wenige Augenblicke später entnervt aus. Ein Meisterwerk, das in jeder Highlight-Show als Dribbling des Jahres laufen wird!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_3',
  ),
  37 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>💥 REINSTE PROVOKATION! Der Rainbow-Flick entfacht eine handfeste Schlacht an der Eckfahne!</strong> Das ist Derby-Stimmung in Reinkultur, giftig, rassig und an der Grenze des Erlaubten! Die Hausherren führen knapp mit 2:1, es läuft bereits die 88. Minute. Die Gäste rennen wütend an: `{sp1}` verliert im Aufbauspiel jedoch leichtfertig die Kugel nach einem ungenauen Querpass an `{sp2}`. `{sp2}` schirmt den Ball geschickt mit dem Hintern gegen das wütende Nachsetzen von `{sp3}` ab, wird gefoult – doch der Referee lässt den Vorteil laufen, weil das Leder direkt zu `{sp4}` an die Außenlinie rollt. Was dann folgt, ist pure brasilianische Fußballkunst – gepaart mit maximaler Arroganz! `{sp4}` stoppt den Ball an der gegnerischen Eckfahne mit der Fußsohle ab. Rechtsverteidiger `{sp5}` stürmt mit Schaum vor dem Mund heran, um den Brasilianer kompromisslos abzukochen. `{sp4}` blickt `{sp5}` sekundenlang tief in die Augen, macht keine Anstalten zu passen. Dann zieht er den Ball zwischen die Fersen, springt mit beiden Beinen ab – und löffelt das Leder per Bilderbuch-Rainbow-Flick in hohem Bogen über den verdutzten Kopf von `{sp5}` hinweg! Ein Zaubertrick, wie man ihn sonst nur am Strand von Rio de Janeiro sieht! Doch auf dem Platz brennen augenblicklich alle Sicherungen durch! `{sp5}` empfindet diesen Trick als persönliche Demütigung, dreht sich um und rammt `{sp4}` im Vorbeilaufen mit einem wuchtigen Bodycheck frontal in die Werbebande! Der gefoulte Künstler schlägt hart auf und rollt über den Tartanboden. Sofort rennt `{sp6}` herbei, packt `{sp5}` am Kragen und stößt ihn weg. Innerhalb von Sekunden entsteht eine riesige Traube aus 15 Spielern vor der Eckfahne! `{sp7}` schubst `{sp8}`, Schimpfwörter hallen über den Platz, Ersatzspieler beider Bänke stürmen auf das Feld, während die Fankurve gellende Pfeifkonzerte und Becher in Richtung Spielfeld schleudert! Der Unparteiische braucht fast vier Minuten und die Unterstützung beider Linienrichter, um die Streithähne zu trennen. Das Urteil nach hitzigen Diskussionen: Gelb für `{sp4}` wegen grober Unsportlichkeit durch das provokante Mätzchen, und Dunkelgelb für `{sp5}` für das brutale Revanchefoul an der Bande! Die Trainer liefern sich an der Auslinie ein hitziges Wortgefecht, das vierte Offizielle muss schlichtend dazwischengehen. Dieses Spiel wird noch ein Nachspiel am grünen Tisch haben!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_4',
  ),
  38 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>⚽ KUNSTWERK DER EXTRAKLASSE! Auf dem Bierdeckel drei Gegenspieler narrisch gemacht!</strong> Es läuft ein Angriff für die Ewigkeit, eine Demonstration spielerischer Dominanz! Im Mittelfeld erobert `{sp1}` den Ball durch ein aggressives Pressing gegen `{sp2}`. Sofort schaltet das Team um: Doppelpass zwischen `{sp1}` und `{sp3}`, der mit der Hacke weiterleitet. Am Sechzehnerzentrum landet die Kugel bei `{sp4}`. Normalerweise eine Zone, in der man keinen Millimeter Platz zum Atmen hat – die gegnerische Abwehrkette steht mit zwei Viererketten tief und kompakt gestaffelt. Doch was `{sp4}` jetzt mit der gegnerischen Defensive veranstaltet, grenzt an Magie! Er stoppt das Spielgerät mit der Sohle, wackelt `{sp5}` mit einer winzigen Bewegung der Hüfte nach rechts ab und zieht den Ball mit der linken Innenseite wieder zurück. `{sp5}` rutscht ins Leere! Sofort rücken `{sp6}` und `{sp7}` zur Dopplung heran, stechen energisch nach dem Ball. Doch `{sp4}` tänzelt auf einem imaginären Bierdeckel: Eine 360-Grad-Roulette-Drehung nach Zidane-Art, gefolgt von einem blitzschnellen Elastico durch die Beine von `{sp7}`! Zwei Gegenspieler stolpern ineinander und fallen zu Boden, das gesamte Stadion reibt sich ungläubig die Augen! Jetzt ist der Weg frei! Torwart `{sp8}` verlässt die Linie, stürzt sich dem Angreifer entgegen. Aber anstatt den Ball einfach ins Eck zu schieben, wartet `{sp4}` bis zum allerletzten Wimpernschlag, deutet den Heber an – und legt das Leder mit der Fußspitze millimetergenau quer auf den heraneilenden `{sp9}`! `{sp9}` muss aus vier Metern nur noch den Schlappen hinhalten und drückt den Ball mühelos in das verwaiste Tor! Ein kollektiver Torschrei zerreißt die Nachtluft! Die Auswechselspieler sprinten auf das Feld, der Trainer reckt beide Fäuste triumphierend in den Nachthimmel. Die gegnerischen Verteidiger `{sp5}`, `{sp6}` und `{sp7}` liegen wie geschlagene Boxer auf dem Rasen und blicken ratlos zu ihrem Keeper `{sp8}`, der mit hochrotem Kopf seine Vorderleute zusammenfaltet. Ein Tor, das in keinem Jahresrückblick fehlen darf!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_5',
  ),
  39 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🧤 DER ABSOLUTE KEEPER-IRRSINN! Arrogantes Tänzchen an der Eckfahne bringt die Bank zum Kochen!</strong> Was für eine hochbrisante Phase in diesem Match! Die Hausherren führen hauchdünn mit 1:0, doch der Druck der gegnerischen Mannschaft wird von Minute zu Minute erdrückender. Nach einem wuchtigen Befreiungsschlag aus der Defensive verliert `{sp1}` im Mittelfeld das Kopfballduell gegen den heranstürmenden `{sp2}`. `{sp2}` spitzelt die Kugel gedankenschnell weiter auf den rechten Flügel zu `{sp3}`, der mit großen Schritten an die Sechzehnergrenze marschiert. Die Hereingabe gerät jedoch etwas zu weit und rollt bedrohlich in Richtung der eigenen Eckfahne. Normalerweise ein Ball, den man kompromisslos auf die Ränge drischt. Doch Torhüter `{sp4}` hat offenbar völlig andere Pläne und scheint das Risiko förmlich einzuatmen! Er sprintet weit aus seinem Kasten heraus bis an die Eckfahne, stoppt das rollende Leder lässig mit der Sohle ab und blickt provokant in Richtung des anstürmenden Angreifers `{sp5}`. Der gegnerische Stürmer wittert seine Chance, setzt zur knochenharten Flug-Grätsche an, um den Keeper samt Ball abzuräumen! Doch im allerletzten Zehntelsekunden-Bruchteil zieht `{sp4}` die Kugel mit der Sohle nach hinten, lässt `{sp5}` wie einen nassen Sack ins Toraus rutschen und dreht sich mit einer aufreizend arroganten Pirouette um die eigene Achse! Das Stadion hält kollektiv den Atem an! Doch damit nicht genug: Von der anderen Seite schießt `{sp6}` im Höchsttempo heran, um den leichtsinnigen Keeper zu attackieren. Anstatt den Ball nun endlich nach vorne zu schlagen, schlägt `{sp4}` einen weiteren Haken, täuscht den langen Pass an, tunnelt `{sp6}` frech durch die Beine und chippt das Spielgerät erst dann seelenruhig über 30 Meter genau auf die Brust von Mittelfeldmann `{sp7}`! Der Pass sitzt, die Gefahr ist gebannt – doch auf der Trainerbank spielen sich dramatische Szenen ab! Der Chefcoach sinkt mit hochrotem Kopf auf seine Bank, schlägt die Hände vors Gesicht und ringt nach Luft, während Co-Trainer und Ersatzspieler fassungslos aufspringen und wütend in Richtung des Torhüters gestikulieren. Die gegnerischen Fans toben und überziehen `{sp4}` mit einem gellenden Pfeifkonzert wegen dieser dreisten Zirkusnummer, während die eigenen Anhänger zwischen hysterischem Lachen und tosendem Szenenapplaus schwanken. Eine Aktion, die dem Trainer noch graue Haare bescheren wird!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_18',
  ),
  40 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>⚽ DAS DRAMA DES JAHRZEHNTS! Der fatale Ausrutscher besiegelt den Traum vom Titel!</strong> Es läuft die letzte Minute vor der Halbzeitpause in diesem vorentscheidenden Gipfeltreffen, die Spannung im Stadion ist greifbar wie selten zuvor. Die Hausherren kontrollieren das Geschehen mit ruhiger Ballzirkulation in den eigenen Reihen. Innenverteidiger `{sp1}` behauptet sich an der Mittellinie souverän im Zweikampf gegen `{sp2}`, schirmt das Leder ab und wählt den sicheren, völlig unbedrängten Querpass zu seinem Kapitän und Regisseur `{sp3}`. Ein alltäglicher, tausendfach geübter Standard-Spielzug im Spielaufbau – nichts, aber auch gar nichts deutet auf die herannahende Katastrophe hin. `{sp3}` will den Ball mit der Innenseite annehmen, schaut schon nach vorne, um die nächste Station anzuvisieren. Doch genau in diesem verhängnisvollen Moment geschieht das Unfassbare: `{sp3}` verliert auf dem feuchten Grün den Stand, seine Stollen greifen ins Leere! Wie in Zeitlupe rutscht das Standbein weg, der Kapitän rudert panisch mit beiden Armen und schlägt der Länge nach flach mit dem Gesicht voran auf den Rasen! Die Kugel rollt unberührt an ihm vorbei – und dahinter lauert der Albtraum! Angreifer `{sp4}` schaltet blitzschnell, erfasst die Gunst der Stunde und sprintet mit riesigen Schritten in die riesige Lücke! Plötzlich hat `{sp4}` 40 Meter völlig freie Wiese vor sich! Kein Verteidiger weit und breit, der noch eingreifen könnte. `{sp1}` versucht verzweifelt im Vollsprint hinterherzueilen, doch der Rückstand ist uneinholbar. Schlussmann `{sp5}` bleibt auf der Linie stehen, zögert, stürzt dann im letzten Moment dem heranstürmenden `{sp4}` entgegen. Doch der Angreifer bleibt eiskalt wie eine Maschine: Aus 14 Metern schiebt er den Ball mit traumwandlerischer Ruhe flach unter den ausgestreckten Armen von Torhüter `{sp5}` hindurch ins rechte Toreck! Der Ball küsst das Innennetz! TOR! Totenstille legt sich wie eine schwere Decke über das weite Rund. Niemand kann begreifen, was hier gerade passiert ist. Während die Auswärtsfans im Oberrang völlig ausrasten und Pyrotechnik entzünden, bleibt Unglücksrabe `{sp3}` mit vergrabenem Gesicht im nassen Rasen liegen und hämmert verzweifelt mit den Fäusten auf den Boden. Seine Mitspieler `{sp1}` und `{sp6}` trotten mit hängenden Köpfen herbei, heben ihren am Boden zerstörten Spielführer auf und versuchen vergeblich, tröstende Worte zu finden. Ein historischer Fehler, der das gesamte Stadion in kollektive Schockstarre versetzt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_19',
  ),
  41 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>⚽ EIN ALBTRAUM VON EINEM EIGENTOR! Der Torwart tritt das Jahrhundert-Luftloch!</strong> Das ist eine Szene, die man gesehen haben muss, um sie überhaupt zu glauben! Ein völlig harmloser Moment im zweiten Durchgang: Die gegnerische Mannschaft läuft nach einem langen Abschlag von `{sp1}` nur halbherzig an. Außenverteidiger `{sp2}` wird von `{sp3}` zwar leicht unter Druck gesetzt, löst die Situation aber routiniert mit einem flachen Rückpass über 20 Meter zurück in den eigenen Sechzehner zu seinem Torhüter `{sp4}`. Eine absolute Routineaktion, wie sie in jedem Spiel hundertmal vorkommt. Torwart `{sp4}` nimmt den herannahenden Ball ins Visier, macht zwei Ausfallschritte nach vorne und holt mit dem rechten Fuß voll aus, um das Leder mit einem weiten Befreiungsschlag über die Mittellinie zu dreschen. Doch im Moment des Durchschwingens verspringen ihm die Nerven oder der Ball verspringt auf einem winzigen Rasenhügel: `{sp4}` tritt mit vollem Schwung komplett ins Leere! Ein gigantisches, fast surreales Luftloch! Durch die Wucht des Schlages verliert der Keeper das Gleichgewicht und touchiert das Leder mit der eigenen linken Ferse! Was folgt, ist an grausamer Tragikomik nicht mehr zu überbieten: Die Kugel ändert langsam, fast quälend gemächlich die Richtung und rollt zentimeterweise auf das völlig verwaiste Tor zu! `{sp4}` strampelt panisch auf allen Vieren über den Rasen, hechtet hinterher, streckt die Torwarthandschuhe aus – doch vergeblich! Der Ball rollt mit gefühlten zwei Kilometern pro Stunde am Pfosten vorbei über die Torlinie und bleibt im Netz liegen! EIGENTOR! Fassungslosigkeit, pure Fassungslosigkeit im gesamten Stadion! Torhüter `{sp4}` zieht die Knie an die Brust, stützt den Kopf auf die Hände und starrt mit weit aufgerissenen Augen auf den Rasen, als wolle er im Erdboden versinken. Rückpassgeber `{sp2}` schlägt ungläubig die Hände über dem Kopf zusammen und blickt fragend zum Schiedsrichter, als hoffe er auf ein Wunder. Auf den gegnerischen Rängen brechen die Fans in schallendes Gelächter aus und stimmen hämische Gesänge an. Dieser Fehler wird noch jahrelang in jedem Kuriositäten-Kabinett der Fußballgeschichte laufen!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_20',
  ),
  42 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🤦 DAS GRÖSSTE CHANCENPECH DER GESCHICHTE! Aus zwei Metern vergeben – und die Scheibe zertrümmert!</strong> Was für ein Herzschlag-Finish, die Nerven liegen auf beiden Seiten blank! Es läuft die vierte Minute der Nachspielzeit, ein einziges Tor trennt das Team noch vom rettenden Weiterkommen. Die Schlussoffensive rollt mit Mann und Maus: Nach einem gewonnenen Sprintduell an der Außenlinie flankt `{sp1}` den Ball butterweich mit viel Effet in das Herz des Strafraums. Dort setzt sich `{sp2}` im wuchtigen Kopfballduell gegen Innenverteidiger `{sp3}` durch und köpft die Kugel wuchtig an die Querlatte! Das Aluminium bebt noch ohrenbetäubend! Der Abpraller senkt sich als perfekte Vorlage am Fünfmeterraum genau vor die Füße des eingewechselten Stoßstürmers `{sp4}`. Torhüter `{sp5}` liegt nach einer Rettungstat bereits geschlagen am Boden, das Tor ist auf sechs Metern Breite komplett leer! Kein Verteidiger kann mehr eingreifen, das gesamte Stadion hält den Atem an. `{sp4}` muss den Ball aus zweieinhalb Metern nur noch einschieben – doch er trifft die Kugel mit dem Schienbein statt mit der Innenseite! Der Ball verspringt unglücklich, fliegt kerzengerade nach oben, klatscht noch einmal auf die Latte und segelt über das Gehäuse ins Toraus! UNGLAUBLICH! DAS DARF DOCH WOHL NICHT WAHR SEIN! In genau diesem Moment ertönt der dreimalige Schlusspfiff des Schiedsrichters! Das Spiel ist aus! Das Aus ist besiegelt! Die gegnerischen Spieler `{sp3}` und `{sp5}` sinken erleichtert zu Boden und reißen die Arme hoch, während im Lager der Unterlegenen die pure Verzweiflung regiert. Tausende Fans schlagen fassungslos die Hände vors Gesicht, auf der Trainerbank fließen bei den ersten Betreuern die Tränen. Doch was dann passiert, fesselt alle Kameras: Unglücksrabe `{sp4}` bricht in Tränen aus, verweigert jeden Trost von Mitspieler `{sp2}` und stapft mit hochrotem Kopf und finsterem Blick in Richtung Spielertunnel. Kurz vor dem Ausgang bleibt er vor der Auswechselbank stehen, ballt die rechte Faust und schlägt mit unbändiger Wucht gegen die massive Plexiglasscheibe der Trainerbank! Ein lauter Knall hallt durch den Innenraum, als die Scheibe in tausend Risse zerspringt! Sicherheitskräfte und Betreuer eilen herbei, um den tobenden Riesen zu beruhigen. Ein zutiefst tragisches Ende eines dramatischen Fußballabends!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_21',
  ),
  43 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>⚽ ZIRKUSREIFE VORFÜHRUNG! Doppel-Tunnel an der Eckfahne hebelt die Abwehr aus!</strong> Was für eine Augenweide auf dem rechten Flügel! Nach einem abgefangenen Steilpass von `{sp1}` macht `{sp2}` das Spiel schnell und schickt `{sp3}` per Doppelpass an die Außenlinie. Dort wird `{sp3}` von `{sp4}` und `{sp5}` knallhart gedoppelt und an die Eckfahne gedrängt – eigentlich eine ausweglose Situation. Doch mit einer tänzerischen Sohlen-Bewegung tunnelt `{sp3}` erst `{sp4}`, zieht den Ball mit der Hacke zurück und schiebt das Leder mit einem unverschämten Elastico auch noch durch die Beine des verdutzten `{sp5}`! Die beiden Verteidiger stolpern buchstäblich übereinander, während `{sp3}` freie Bahn hat, scharf an den Fünfmeterraum flankt und `{sp6}` die Kugel volley an Keeper `{sp7}` vorbei in die Maschen drückt! Szenenapplaus im gesamten Stadion für diese fußballerische Zirkusnummer!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_6',
  ),
  44 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🌧️ DIE PFÜTZE DES JAHRES! Der Ball stoppt fünf Zentimeter vor der Torlinie im Schlamm!</strong> Das glaubt einem niemand, der es nicht mit eigenen Augen gesehen hat! Nach einem verheerenden Fehlpass von `{sp1}` im strömenden Regen sprintet `{sp2}` dazwischen, umkurvt den herausrutschenden Torhüter `{sp3}` und schiebt den Ball aus zehn Metern seelenruhig in Richtung des völlig verwaisten Tores. Der Torschrei liegt den Fans bereits auf den Lippen – doch fünf Zentimeter vor der Torlinie bleibt die Kugel in einer gewaltigen Wasserpfütze abrupt wie angewurzelt liegen! `{sp2}` und der verzweifelt grätschende Verteidiger `{sp4}` rutschen auf dem Bauch durch den Schlamm hinterher und krachen gemeinsam ins Tornetz, während `{sp5}` heraneilt und den schwimmenden Ball im allerletzten Moment von der Linie bolzt! Fassungsloses Gelächter und pure Verzweiflung auf dem Platz!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_22',
  ),
  45 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🟨 ZEITSCHINDEN ESKALIERT! Er klemmt den Ball an der Eckfahne ein – Rudelbildung!</strong> Pure Hektik in den Schlusssekunden! In der 93. Minute rettet `{sp1}` den Ball an die gegnerische Eckfahne, dreht seinen Körper rein und klemmt das Leder regelrecht mit den Stollen an der Fahnenstange ein. Die Verteidiger `{sp2}` und `{sp3}` kochen vor Wut, treten nach dem Ball und schubsen `{sp1}` mit vollem Körpereinsatz zu Boden. Als `{sp1}` im Liegen den Ball weiter mit den Beinen umklammert, packt ihn `{sp4}` am Trikot und reißt ihn hoch – sofort stürmen `{sp5}` und `{sp6}` herbei und eine handfeste Schubserei entbrennt an der Seitenlinie! Der Schiedsrichter beendet das Chaos mit Gelben Karten für `{sp1}` wegen Spielverzögerung und `{sp2}` für die Frust-Attacke, ehe die Partie abgepfiffen wird.',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_23',
  ),
  46 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🤦 UNGLAUBLICHES HANDSPIEL! Schockierender Blackout nach dem Abstoß führt zum Strafstoß!</strong> Eine Regelszene, die für absolute Sprachlosigkeit sorgt! Torwart `{sp1}` führt den Abstoß kurz im eigenen Fünfmeterraum aus und tippt den Ball sanft zu Innenverteidiger `{sp2}`. Doch `{sp2}` ist mit den Gedanken ganz woanders, denkt offenbar, der Abstoß müsse wiederholt werden – und nimmt das rollende Leder seelenruhig mit beiden Händen auf, um es neu hinzulegen! Ein gellender Pfiff des Schiedsrichters zerreißt das Stadion: Handelfmeter! Torwart `{sp1}` fasst sich an den Kopf, Trainer und Bank toben vor Entsetzen, während `{sp2}` wie versteinert dasteht und seinen folgenschweren Blackout begreift.',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_24',
  ),
  47 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🤦 DAS GIBT ES DOCH EINFACH NICHT! Was ist da gerade passiert?! Aus einem Meter vergeben!</strong> Das gibt es doch einfach nicht, reiben Sie sich die Augen – was um Himmels willen ist da gerade passiert?! Ein Geniestreich von Vorlagengeber `{sp1}`, der das Leder mit sensationeller Übersicht durch die Nahtstelle der Abwehr zirkelt, hebelt die gesamte Kette aus und lässt Innenverteidiger `{sp2}` wie einen F-Jugend-Verteidiger aussehen. Torhüter `{sp3}` liegt bereits geschlagen im Fünfmeterraum, der Kasten ist meilenweit offen! `{sp4}` muss das Spielgerät aus einem halben Meter nur noch über die Torlinie schieben – doch er verheddert sich im eigenen Standbein, stolpert spektakulär über den Rasen und schlägt der Länge nach hin, während der Ball gemächlich am Pfosten vorbei ins Toraus trudelt! Vorbereiter `{sp1}` sackt fassungslos auf die Knie und starrt ungläubig zu seinem Stürmer, während `{sp4}` sich beschämt das Trikot über das Gesicht zieht. Ein Blackout, der die Fans auf den Rängen schier zur Verzweiflung treibt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_25',
  ),
  48 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>⚽ HUT AB, VERNEIGT EUCH! Was für eine Magie auf einem Fünf-Zentimeter-Streifen!</strong> Halten Sie sich fest, so etwas haben Sie noch nicht gesehen – verneigt euch vor diesem Ausnahmekönner! An der gegnerischen Torauslinie wird `{sp1}` von gleich drei Verteidigern in die Zange genommen: `{sp2}`, `{sp3}` und `{sp4}` stellen den Körper rein und haben die Situation scheinbar vollkommen unter Kontrolle. Doch was `{sp1}` dann auf einem winzigen Fünf-Zentimeter-Grasstreifen veranstaltet, ist pure Zauberei: Mit einer butterweichen Sohlenbewegung und zwei blitzschnellen Finten schlüpft er wie ein Geist zwischen `{sp2}` und `{sp3}` hindurch und lässt alle drei Verteidiger wie Slalomstangen im Regen stehen! Was für eine Blamage für diese sonst so sattelfeste Hintermannschaft um Abwehrchef `{sp3}`! `{sp1}` behält die Übersicht und legt mit traumhafter Präzision scharf zurück auf den Elfmeterpunkt, wo `{sp5}` angerauscht kommt und das Leder humorlos unter die Latte hämmert! Dieses Tor gehört zu 99 Prozent dem genialen Vorbereiter `{sp1}`, der die gegnerische Abwehrreihe im Alleingang demontiert hat!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_4',
  ),
  49 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>⚽ EINFACH NICHT ZU STOPPEN! Er schickt drei Verteidiger synchron auf die Rutschbahn!</strong> Meine Güte, schalten Sie sofort die Zeitlupe ein – wie kann ein Angreifer mit einer gegnerischen Defensive bitteschön SO Schlitten fahren?! 25 Meter vor dem Tor nimmt `{sp1}` Fahrt auf, narrt `{sp2}` mit einem explosiven Antritt und dringt wie ein Blitz in die Box ein. Innenverteidiger `{sp3}` setzt zur Flug-Grätsche an, doch `{sp1}` schlägt einen Haken – `{sp3}` und der heraneilende `{sp4}` kollidieren in voller Fahrt und purzeln wie Kegel übereinander auf den Hosenboden! Es ist ein absolutes Trauerspiel, wie hilflos `{sp2}`, `{sp3}` und `{sp4}` in diesem Zweikampfverhalten wirken. Frei vor Torwart `{sp5}` bleibt `{sp1}` weltklasse, verzögert kurz und schlenzt den Ball mit aufreizender Eleganz am geschlagenen Schlussmann vorbei ins rechte Eck. Szenenapplaus im gesamten Stadion, während die Auswechselbank der Gäste fassungslos mit den Köpfen schüttelt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_7',
  ),
  50 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>🌪️ DREHBURM GARANTIERT! Der Elastico-Tunnel lässt den Verteidiger verzweifeln!</strong> Da wird einem ja schon beim bloßen Zuschauen schwindelig! Auf dem linken Flügel stellt `{sp1}` Außenverteidiger `{sp2}` im Eins-gegen-Eins und tanzt ihn nach allen Regeln der Kunst ab. Mit einem blitzsauberen Elastico zieht `{sp1}` das Leder erst nach außen, schnippt es mit der Innenseite durch die Hosenträger von `{sp2}` und lässt den Abwehrspieler mit verknoteten Beinen im Gras zurück – `{sp2}` sieht in dieser Sequenz wirklich vogelwild aus! Doch damit nicht genug: Die scharfe Hereingabe von `{sp1}` zischt an Innenverteidiger `{sp3}` vorbei an den zweiten Pfosten. Dort bedankt sich `{sp4}`, der nur noch den Fuß hinhalten muss und den Ball trocken über die Linie drückt. Ein Traum-Assist, der zeigt, was purer Spielwitz ausrichten kann!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_8',
  ),
  51 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🎩 WIE AUS DEM LEHRBUCH! Er pflückt einen 50-Meter-Ball wie eine Feder aus der Luft!</strong> Halten Sie sich fest, so etwas muss man mit der Lupe suchen – wie kontrolliert man bitteschön SO ein Geschoss?! Ein 50-Meter-Befreiungsschlag von `{sp1}` segelt kerzengerade aus den Wolken in Richtung Außenlinie. Rechtsverteidiger `{sp2}` spekuliert bereits auf den Einwurf und rückt auf, doch `{sp3}` hebt im Vollsprint horizontal ab, streckt den Fuß in den Himmel und saugt das herabstürzende Leder mit der Schuhspitze förmlich auf! Der Ball stoppt wie festgetackert auf dem Rasen, ohne auch nur einen Zentimeter zu verspringen – absolute Weltklasse von `{sp3}`! `{sp2}` und Innenverteidiger `{sp4}` stehen mit offenem Mund daneben und sehen in dieser Szene aus wie staunende Zuschauer beim Zirkus. Mit dem zweiten Kontakt lässt `{sp3}` seinen Bewacher per Körpertäuschung stehen und flankt butterweich ins Zentrum. Pure Fußball-Poesie!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_26',
  ),
  52 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>🤦 DAS GIBT ES DOCH EINFACH NICHT! Der Torwart trinkt gemütlich Wasser – und hinten schlägt es ein!</strong> Das gibt es doch einfach nicht, reiben Sie sich die Augen – was um Himmels willen macht der Torwart denn da bitte?! Während das Spiel in vollem Gange ist, dreht sich Keeper `{sp1}` seelenruhig um, spaziert tief in sein eigenes Tornetz und greift nach seiner Trinkflasche, um einen gemütlichen Schluck Wasser zu nehmen! Doch die gegnerische Mannschaft schläft nicht: Nach einem missglückten Kopfball von Innenverteidiger `{sp2}` schaltet `{sp3}` blitzschnell, erfasst die absurde Situation und schlägt den Ball aus 40 Metern direkt in Richtung des verwaisten Gehäuses. `{sp1}` hört das Entsetzen auf den Rängen, wirft die Pulle panisch ins Netz, stolpert mit den Stollen über die Torlinie – doch es ist zu spät, die Kugel schlägt unberührt im Netz ein! Ein kolossaler Blackout, der Trainer tobt an der Seitenlinie wie ein Rumpelstilzchen und faltet `{sp1}` namentlich vor versammelter Mannschaft zusammen!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_5',
  ),
  53 => 
  array (
    'aktion' => 'Verletzung',
    'nachricht' => '<strong>🛡️ EINE UNMENSCHLICHE HELDENTAT! Trotz Muskelfaserriss rettet er mit einer Wahnsinns-Grätsche!</strong> Was für eine Gänsehaut-Szene, erheben Sie sich von Ihren Plätzen vor diesem Krieger! Ein brandgefährlicher Konter der Gäste rollt: `{sp1}` entwischt der aufgerückten Abwehrkette und stürmt mit Ball am Fuß frei auf den Sechzehner zu. Innenverteidiger `{sp2}` sprintet hinterher – und fasst sich plötzlich mit schmerzverzerrtem Gesicht an den hinteren Oberschenkel, der Muskel ist durch! Doch anstatt sich fallen zu lassen, beißt `{sp2}` auf die Zähne, humpelt auf einem Bein im Vollsprint hinterher und wirft sich 16 Meter vor dem Kasten mit einer heroischen Monster-Grätsche in die Schussbahn! Er spitzelt `{sp1}` millimetergenau das Leder vom Schlappen und klärt ins Seitenaus, ehe er regungslos und mit Tränen in den Augen im Rasen liegen bleibt! Das gesamte Stadion spendet frenetischen Szenenapplaus für diesen heroischen Einsatz, während die Betreuer panisch aufs Feld winken. Höchster Respekt für `{sp2}`, der seinen Körper für das Team geopfert hat!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_verletzung_1',
  ),
  54 => 
  array (
    'aktion' => 'Zweikampf',
    'nachricht' => '<strong>⚡ 36 KM/H IM VOLLSPRINT! Was für eine unglaubliche Aufholjagd des Außenverteidigers!</strong> Was für ein elektrisierendes Laufduell auf dem linken Flügel! Nach einem abgefangenen Pass schlägt `{sp1}` das Leder steil in den freien Raum, wo Flügelflitzer `{sp2}` den Turbo zündet und Innenverteidiger `{sp3}` mit Leichtigkeit überläuft. Die Flanke scheint sicher – doch aus dem Rückraum schießt `{sp4}` wie von einer Sehne geschnellt heran! Mit atemberaubenden 36 km/h holt `{sp4}` fünf Meter Rückstand im Vollsprint auf, schiebt im perfekten Moment die Schulter dazwischen und spitzelt `{sp2}` den Ball mit einer lehrbuchmäßigen Rutsch-Grätsche sauber vom Fuß ins Seitenaus! Das gesamte Stadion spendet tosenden Szenenapplaus für dieses weltklasse getimte Defensiv-Tackling, während `{sp2}` ungläubig und nach Luft ringend auf den Rasen blickt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_zweikampf_3',
  ),
  55 => 
  array (
    'aktion' => 'Karte_gelb',
    'nachricht' => '<strong>🟨 DIE NOTBREMSE IM KEIM ERSTICKT! Taktisches Foul verhindert die Überzahl!</strong> Hochgefährliche Kontersituation für die Gäste! Am Mittelkreis verliert `{sp1}` nach einem ungenauen Dribbling die Kugel an `{sp2}`, der sofort den Kopf hebt und `{sp3}` mit einem rasanten Steilpass in die Tiefe schickt. `{sp3}` hat das Tempo auf seiner Seite und will an `{sp4}` vorbeiziehen, um allein auf den Sechzehner zuzulaufen. Doch `{sp4}` erkennt die drohende Drei-gegen-Eins-Katastrophe, greift geistesgegenwärtig nach dem Trikot von `{sp3}` und reißt ihn im Laufen taktisch geschickt zu Boden! Ein glasklares, aber extrem wichtiges taktisches Foul. Der Schiedsrichter unterbricht die Partie sofort und zeigt `{sp4}` ohne Diskussion die Gelbe Karte – Szenenapplaus von der eigenen Bank für dieses mannschaftsdienliche Opfer!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_gelb_3',
  ),
  56 => 
  array (
    'aktion' => 'Zweikampf',
    'nachricht' => '<strong>💥 SCHULTER AN SCHULTER! Ein Duell wie zwei aufeinanderprallende Güterzüge!</strong> Meine Güte, da scheppert es im Mittelfeld, das tut schon beim Zuschauen weh! `{sp1}` empfängt ein hohes Zuspiel mit der Brust, behauptet den Ball geschickt mit dem Rücken zum Tor und will sich drehen. Doch Innenverteidiger `{sp2}` rückt mit voller Wucht heraus, rammt im legalen Zweikampf seine Schulter gegen die von `{sp1}` und stellt den bulligen Körper mit brachialer Urgewalt rein! Die Knochen krachen förmlich, beide Hühnen wackeln – doch `{sp2}` behält das bessere Gleichgewicht, schiebt `{sp1}` energisch vom Ball weg und leitet mit einem blitzsauberen Pass auf `{sp3}` sofort den Gegenangriff ein! Kein Foul, absolut hart aber fair – Schiedsrichter lässt weiterlaufen, während `{sp1}` frustriert mit den Armen wedelt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_zweikampf_4',
  ),
  57 => 
  array (
    'aktion' => 'Torschuss_abgewehrt',
    'nachricht' => '<strong>🛡️ MIT VOLLEM EINSATZ IN DIE SCHUSNBAHN! Ein heroischer Block verhindert den Einschlag!</strong> Alarmstufe Rot im Strafraum! Über `{sp1}` und `{sp2}` kombinieren sich die Angreifer mit einem feinen Doppelpass durch das dichte Abwehrzentrum. 14 Meter vor dem Kasten kommt `{sp3}` völlig frei an den Ball, legt sich das Leder auf den starken rechten Fuß und zieht mit 115 km/h voll durch! Der Torschrei liegt den Fans schon auf den Lippen – doch aus dem toten Winkel wirft sich `{sp4}` mit einer selbstmörderischen Flugeinlage horizontal in die Schussbahn! Der Ball knallt mit voller Wucht gegen die Brust von `{sp4}` und prallt ins Toraus ab! Torhüter `{sp5}` eilt sofort herbei, klatscht `{sp4}` begeistert ab und reißt ihn jubelnd vom Boden hoch. Genau solche Monster-Blocks gewinnen am Ende Spiele!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_torschuss_abgewehrt_2',
  ),
  58 => 
  array (
    'aktion' => 'Torschuss_Pfosten',
    'nachricht' => '<strong>🎯 ALUMINIUM BEBT! Ein 25-Meter-Kracher streift den Pfosten!</strong> Was für ein Strahl aus dem Nichts! Im Aufbauspiel erobert `{sp1}` im Mittelfeld per Grätsche den Ball gegen `{sp2}` und legt quer auf `{sp3}`. `{sp3}` marschiert unbedrängt durch das Halbfeld, sieht keine Anspielstation und zieht aus 25 Metern einfach mal humorlos mit Vollspann ab! Ein furchterregender Flatterball zischt durch die Luft, senkt sich im allerletzten Moment – Schlussmann `{sp4}` fliegt mit vollem Körpereinsatz durch den Strafraum, streckt sich vergeblich! Mit einem lauten Scheppern klatscht die Kugel an den linken Außenpfosten und springt ins Toraus! Durch das Stadion geht ein kollektives, tiefes Aufstöhnen – da fehlten nur wenige Millimeter zum Traumtor des Monats!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_torschuss_pfosten_2',
  ),
  59 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>⚡ SCHNALLT EUCH AN, HIER KOMMT DER D-ZUG! Ein 60-Meter-Sololauf demütigt die gesamte Defensive!</strong> Um Himmels willen, schnallt euch an – was für eine Naturgewalt auf zwei Beinen! Tief in der eigenen Hälfte erobert `{sp1}` das Spielgerät gegen `{sp2}`, schlägt einen Haken und legt sich den Ball fünf Meter weit in den freien Raum vor. Außenverteidiger `{sp3}` will den Weg abschneiden, doch `{sp1}` zündet einen Antritt, als hätte er einen Raketenantrieb gezündet – `{sp3}` sieht in diesem Moment aus wie ein versteinertes Standbild und wird einfach im Vollsprint stehengelassen! Innenverteidiger `{sp4}` versucht verzweifelt, den heranstürmenden D-Zug noch vor dem Strafraum abzugrätschen, kommt aber um Längen zu spät. Mit 35 km/h zieht `{sp1}` unwiderstehlich in die Box und hämmert das Leder aus spitzem Winkel mit dem linken Schlappen millimetergenau flach an Keeper `{sp5}` vorbei ins lange Eck! Was für ein unfassbares Solo, das Stadion steht kopf, während der völlig überforderte `{sp3}` fassungslos die Hände in die Hüften stemmt und ins Leere starrt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_6',
  ),
  60 => 
  array (
    'aktion' => 'Elfmeter_Tor',
    'nachricht' => '<strong>🎯 WAS FÜR EINE FRECHHEIT! Nerven aus Stahlseil – Panenka-Heber düpiert den Torwart!</strong> Was für eine nervenzerfetzende Kulisse im Hexenkessel! Nach einem ungestümen Einsteigen von `{sp1}` gegen `{sp2}` im Sechzehner zeigt der Unparteiische sofort auf den Punkt – glasklarer Foulelfmeter! `{sp2}` schnappt sich das Leder selbst, trotzt einem ohrenbetäubenden Pfeifkonzert von den Rängen und blickt Schlussmann `{sp3}` tief in die Augen. Er läuft gemächlich an, Torwart `{sp3}` spekuliert auf die rechte Ecke und fliegt mit vollem Einsatz los – doch `{sp2}` löffelt die Kugel mit einer unfassbaren Arroganz als sanften Panenka-Lupfer genau in die Tormitte! Der Ball schwebt wie in Zeitlupe über die Linie, während `{sp3}` fassungslos mit der Faust auf den Rasen schlägt. Eine Demütigung der feinsten Sorte, die das Stadion zum Kochen bringt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_elfmeter_tor_1',
  ),
  61 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>⚽ STÜRMERBLUT PUR! Erst geblockt, dann im Nachsetzen mit der Fußspitze vollstreckt!</strong> Das ist pure Willenskraft vor dem gegnerischen Gehäuse! Nach einem dynamischen Vorstoß über den Flügel flankt `{sp1}` scharf und flach an den Elfmeterpunkt. `{sp2}` lauert goldrichtig, zieht mit der Innenseite direkt ab – doch Innenverteidiger `{sp3}` wirft sich mit einer Verzweiflungsgrätsche dazwischen und blockt den ersten Versuch heldenhaft ab! Doch während `{sp3}` und Torhüter `{sp4}` für den Bruchteil einer Sekunde abschalten, reagiert `{sp2}` blitzschnell: Im Liegen setzt er mit der Fußspitze nach, spitzelt den Abpraller am verdutzten `{sp4}` vorbei und drückt das Leder mit letzter Kraft über die Torlinie! Ein Tor des reinen Willens, für das `{sp2}` von seinen Mitspielern frenetisch gefeiert wird, während `{sp3}` enttäuscht den Kopf hängen lässt.',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_7',
  ),
  62 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>⚽ MIT DEM FEINEN PINSEL GEZAUBERT! Maßarbeit von der Strafraumgrenze!</strong> Schauen Sie sich diese Passstafette an, so knackt man ein Abwehrbollwerk! Am Sechzehnerzentrum bindet `{sp1}` zwei Gegenspieler, behauptet den Ball geschickt gegen `{sp2}` und legt mit dem Rücken zum Tor uneigennützig quer auf `{sp3}`. `{sp3}` hat an der Strafraumgrenze nur einen winzigen Moment Zeit, blickt kurz hoch und schlenzt die Kugel mit dem rechten Innenrist und traumhaftem Effet ins lange Eck! Der Ball fliegt haargenau an den hochgerissenen Armen des heranstürzenden `{sp4}` vorbei, streift den Innenpfosten und zappelt im Netz – Torwart `{sp5}` streckt sich vergeblich! Eine wunderbare Kombination, eingeleitet durch die uneigennützige Vorarbeit von `{sp1}` und eiskalt vollendet von `{sp3}`!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_27',
  ),
  63 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🧤 HISTORISCH! DAS GIBT ES DOCH EINFACH NICHT! Der Torwart köpft in der 95. Minute den Ausgleich!</strong> Das gibt es doch einfach nicht, reiben Sie sich die Augen – der Torwart schießt hier tatsächlich das Tor seines Lebens! Es läuft die allerletzte Sekunde der Nachspielzeit, Ecke für die Gäste, und Schlussmann `{sp1}` sprintet mit Siebenmeilenstiefeln über das gesamte Feld in den gegnerischen Sechzehner. Die Hereingabe von `{sp2}` segelt mit enormem Schnitt an den Fünfmeterraum. Dort steigt `{sp1}` höher als alle anderen, schraubt sich majestätisch an den verdutzten Innenverteidigern `{sp3}` und `{sp4}` vorbei in den Nachthimmel und wuchtet die Kugel mit einem Bilderbuch-Kopfball haargenau ins lange Toreck! Torhüter `{sp5}` hechtet vergeblich, der Ball schlägt ein – und das gesamte Stadion versinkt im ohrenbetäubenden Wahnsinn! `{sp3}` und `{sp4}` stehen mit offenem Mund da und begreifen die Welt nicht mehr, während `{sp1}` sich das Trikot vom Leib reißt und von der kompletten Ersatzbank im Eckfahnenbereich erdrückt wird!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_28',
  ),
  64 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>🤯 VÖLLIGER AUSNAHMEZUSTAND! Der Torwart zimmert einen Fallrückzieher in den Knick!</strong> Schalten Sie sofort die Zeitlupe ein, erheben Sie sich von Ihren Sitzen – das ist der surrealste Moment in der Geschichte dieser Liga! In der 96. Minute wirft Torwart `{sp1}` alles nach vorne, als die gegnerische Defensive eine Ecke unzureichend per Kopf an die Strafraumgrenze klärt. Mit dem Rücken zum Kasten schaut `{sp1}` dem fallenden Leder hinterher, hebt ansatzlos mit beiden Beinen vom Rasen ab und feuert einen artistischen Fallrückzieher der absoluten Spitzenklasse ab! Die Kugel segelt in einer unverschämten Flugkurve über die heranstürzenden Abwehrrecken `{sp2}` und `{sp3}` hinweg und schlägt genau im rechten oberen Giebel ein – Keeper `{sp4}` kann nur noch wie versteinert hinterherschauen! Das Stadion brennt lichterloh, `{sp2}` schlägt fassungslos die Hände vors Gesicht, während `{sp1}` an der Eckfahne einen Freudentanz zelebriert, den niemand je vergessen wird!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_8',
  ),
  65 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>⚡ MAGISCHER HACKENTRICK DES KEEPERS! Artistisch aus der Luft in den Innenpfosten gelenkt!</strong> Ich fasse es nicht, was für ein Tor, halten Sie sich fest! Ein letzter verzweifelter Freistoß aus dem Halbfeld von `{sp2}` fliegt scharf auf Höhe des ersten Pfostens. Torhüter `{sp1}` kreuzt im Vollsprint die Laufbahn von Manndecker `{sp3}`, dreht den Körper mitten im Flug mit dem Rücken zum Kasten und verlängert das Leder mit der rechten Hacke aus vollem Flug! Der Ball touchiert den Innenpfosten und zappelt im Netz – Keeper `{sp4}` steht wie zur Salzsäule erstarrt auf der Linie! Eine bodenlose Blamage für `{sp3}`, der den heranstürmenden Keeper völlig aus den Augen verloren hat. Auf der Trainerbank springen alle Betreuer aufs Feld, das ist Fußball in seiner reinsten, verrücktesten Form!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_9',
  ),
  66 => 
  array (
    'aktion' => 'Elfmeter_Tor',
    'nachricht' => '<strong>💥 BRUTALE GEWALT! Der Keeper tritt selbst an und nagelt den Elfer in den Winkel!</strong> Da knistert die Luft vor Spannung – jetzt schnappt sich der Torwart selbst das Leder! Im entscheidenden Moment übernimmt Schlussmann `{sp1}` die Verantwortung, schreitet mit eiserner Miene zum Punkt und legt sich den Ball zurecht. Gegenüber auf der Linie tänzelt `{sp2}` und versucht, ihn nervös zu machen. Doch `{sp1}` läuft mit drei wuchtigen Schritten an und zimmert das Ding mit 120 km/h und vollem Spann unhaltbar in den linken Torwinkel! Torwart `{sp2}` springt zwar in die richtige Ecke, doch gegen diesen Strahl hat kein Mensch auf der Welt eine Abwehrchance! Ein cooler Blick zur Bank, ein geballter Jubel – eiskalter kann man einen Strafstoß nicht vollstrecken!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_elfmeter_tor_2',
  ),
  67 => 
  array (
    'aktion' => 'Torschuss_Latte',
    'nachricht' => '<strong>🌪️ EIN 90-METER-DING AUS DER EIGENEN BOX! Der Ball springt über den Torwart hinweg ins Netz!</strong> Man glaubt es nicht, das Stadion erstarrt in kollektiver Sprachlosigkeit! Aus dem eigenen Fünfmeterraum schlägt Torhüter `{sp1}` einen Befreiungsschlag meilenweit nach vorne in die gegnerische Hälfte. Getragen von einer heftigen Windböe fliegt das Spielgerät fast 90 Meter weit und setzt 20 Meter vor dem Tor einmal tückisch auf dem nassen Grün auf. Torwart `{sp2}` kommt voreilig herausgelaufen, verschätzt sich komplett beim Aufsetzer – und die Kugel springt in hohem Bogen über seinen verdutzten Kopf hinweg geradewegs in die Maschen! Was für ein unfassbares Slapstick-Gegentor! `{sp2}` vergräbt sein Gesicht vor Scham tief im Trikot und würde am liebsten im Boden versinken, während Torschütze `{sp1}` kollegial die Hand hebt und sich fast schon entschuldigend bei seinem Gegenüber bedankt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_torschuss_latte_1',
  ),
  68 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>⚡ PHYSIK AUSGEHEBELT! Er wird ins Aus geschubst, überholt ihn über die Trainerzone und trifft!</strong> Schalten Sie sofort die Zeitlupe ein, erheben Sie sich von Ihren Sitzen – was für ein übermenschlicher Gewaltmarsch an der Seitenlinie! An der Mittellinie legt `{sp1}` den Ball weit an Außenverteidiger `{sp2}` vorbei. `{sp2}` versucht alles, rammt `{sp1}` mit einem heftigen Bodycheck sogar komplett von der Außenlinie ins Aus – doch anstatt zu reklamieren, zündet `{sp1}` einen Sprint, der jede Logik sprengt! Wie eine Dampflok rennt `{sp1}` mit 35 km/h drei Meter außerhalb des Spielfelds über die Tartanbahn der Trainerbank, zieht im Bogen wieder aufs Feld und überholt den völlig entkräfteten `{sp2}` mit fünf Metern Vorsprung! Was für eine sportliche Demütigung für `{sp2}`, der hinterherhechelt und sich am Ende nur noch mit einem Krampf auf den Rasen fallen lassen kann. Frei vor dem Kasten bleibt `{sp1}` eiskalt und spitzelt die Kugel durch die Hosenträger von Torwart `{sp3}` ins Netz! Das gesamte Stadion explodiert, die Trainerbank kennt kein Halten mehr – ein Jahrhundert-Tor für jedes Fußball-Museum!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_9',
  ),
  69 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>⚽ PERFEKTER VORTEIL! Trotz rüdem Tritt im Mittelfeld rollt der Express zum Tor!</strong> Schiedsrichtergespann, Chapeau – DAS war Lehrbuch-Schiedsrichterei und Weltklasse-Fußball zugleich! Im Mittelkreis wird `{sp1}` von `{sp2}` mit einer rücksichtslosen Grätsche von hinten abgeräumt, doch der Unparteiische reißt beide Arme nach vorne und lässt den Vorteil laufen! Die Kugel landet bei `{sp3}` im Halbfeld, der mit blitzschneller Übersicht auf den linken Flügel zu `{sp4}` verlagert. Die scharfe Hereingabe findet am Elfmeterpunkt Goalgetter `{sp5}`, der Innenverteidiger `{sp6}` mit einer simplen Körpertäuschung völlig ins Leere rutschen lässt und das Leder eiskalt flach an Keeper `{sp7}` vorbei ins Netz nagelt! `{sp6}` sieht in dieser Aktion aus wie eine leblose Slalomstange, während `{sp2}` für sein vorangegangenes Frust-Foul nachträglich noch die Gelbe Karte unter die Nase gehalten bekommt. Ein Meisterstück an Dynamik und Kaltschnäuzigkeit!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_29',
  ),
  70 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>⚽ WIE SLALOMSTANGEN! Traumkombination durch das Zentrum zerlegt die Abwehr!</strong> Das ist pure Dominanz, so demontiert man eine gegnerische Hintermannschaft nach allen Regeln der Kunst! `{sp1}` kurbelt das Spiel aus der Tiefe an, hebelt mit einem messerscharfen Vertikalpass die erste Kette um `{sp2}` und `{sp3}` aus. Am Sechzehner lässt `{sp4}` den Ball direkt klatschen – ein einziger Kontakt reicht, um die Schnittstelle komplett aufzureißen! `{sp5}` spaziert völlig unbedrängt durch den freien Raum, nimmt kurz Maß und zirkelt das Leder mit dem feinen Pinsel an Torwart `{sp6}` vorbei flach ins rechte Toreck. Völlige Ratlosigkeit bei Abwehrchef `{sp7}`, der seine Mitspieler lautstark zusammenfaltet: Da darf der Schütze 20 Meter vor dem Kasten seelenruhig spazieren gehen, ohne dass auch nur ein Verteidiger die Initiative zum Zweikampf ergreift!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_30',
  ),
  71 => 
  array (
    'aktion' => 'Karte_rot',
    'nachricht' => '<strong>🟥 PLATZVERWEIS & ELFMETER! Die Notbremse reißt den Stürmer im Sechzehner von den Beinen!</strong> Um Himmels willen, das ist der absolute Super-GAU für jede Abwehrreihe! Ein genialer Steilpass schickt `{sp1}` auf die Reise, der Innenverteidiger `{sp2}` im Sprintduell um zwei Längen enteilt und allein auf das Tor zustürmt. Fünf Meter vor dem Kasten setzt `{sp2}` zur Verzweiflungsgrätsche von hinten an – er verfehlt den Ball komplett und säbelt `{sp1}` voll über die Klingen! Der Schiedsrichter pfeift sofort, zeigt auf den Punkt und zieht ohne den Hauch eines Zögerns die Rote Karte! Glatt Rot wegen Notbremse, die Gäste sind ab sofort in Unterzahl! `{sp1}` lässt sich nicht beirren, schnappt sich selbst das Leder und schiebt den Elfmeter eiskalt und zentimetergenau neben den linken Pfosten, während Torwart `{sp3}` in die falsche Ecke fliegt. Höchststrafe für das rücksichtslose Einsteigen von `{sp2}`!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_rot_6',
  ),
  72 => 
  array (
    'aktion' => 'Freistoss_Tor',
    'nachricht' => '<strong>⚽ WAS FÜR EIN SCHLITZOHR! Er schiebt den Freistoß frech unter der hochspringenden Mauer durch!</strong> Halten Sie sich fest, so viel fußballerische Intelligenz muss man erst einmal besitzen! Freistoß aus 18 Metern in zentraler Position. In der Mauer positionieren sich `{sp1}`, `{sp2}` und `{sp3}`, um einen Schlenzer über die Köpfe zu blocken. Doch Schütze `{sp4}` führt alle Anwesenden meisterhaft an der Nase herum: Er läuft an, wartet genau den Moment ab, in dem die gesamte Mauer synchron in die Luft federt – und schiebt die Kugel flach wie auf einer Bowlingbahn unter den springenden Stollen hindurch! Torwart `{sp5}` sieht den Ball erst, als er im Netz einschlägt, und schlägt fassungslos die Hände an den Kopf. Die Mauer um `{sp1}` und `{sp2}` guckt völlig bedröppelt aus der Wäsche – so ein geniales Freistoß-Tor sieht man nur alle paar Jahre!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_freistoss_tor_4',
  ),
  73 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🤦 EIN HAARSTRÄUBENDER BLACKOUT! Der riskante Querpass wird zur tödlichen Falle!</strong> Das darf einem Spieler dieser Klasse auf diesem Niveau doch niemals passieren! Im Spielaufbau will `{sp1}` das Geschehen mit einem lässigen Querpass im Mittelfeld verlagern. Doch `{sp2}` spekuliert exzellent, spritzt mit vollem Tempo dazwischen und fängt die verunglückte Kugel ab! Mit einem blitzsauberen Schnittstellenpass schickt `{sp2}` Angreifer `{sp3}` auf die Reise, der den hilflos hinterhereilenden `{sp4}` einfach stehen lässt. Vor dem herausstürzenden Schlussmann `{sp5}` behält `{sp3}` die Nerven aus Stahl und tunnelt den Keeper eiskalt ins lange Eck! `{sp1}` sinkt im Mittelkreis fassungslos auf die Knie und schlägt die Hände vors Gesicht – was für ein verheerender Aussetzer kurz vor dem Schlusspfiff!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_31',
  ),
  74 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>⚽ DER DRAMATISCHE K.O. IN DER 90. MINUTE! Abwehrchef rutscht weg – Stürmer schnürt den Dreierpack!</strong> Schlagen Sie die Hände über dem Kopf zusammen, was für eine unfassbare Tragödie in der Nachspielzeit! Ein harmloser weiter Schlag segelt an den Sechzehner, Innenverteidiger `{sp1}` hat alle Trümpfe in der Hand und will den Ball abschirmen. Doch plötzlich bleibt `{sp1}` mit den Stollen im Rasen hängen, verliert völlig den Halt und stürzt vornüber auf den Bauch! `{sp2}` fackelt nicht lange, schnappt sich das herrenlose Leder, schüttelt den hechtenden `{sp3}` ab und lupft den Ball mit eiskalter Präzision über den herauseilenden Torwart `{sp4}` in die Maschen! Ekstase pur auf den Rängen, die Arena gleicht einem Tollhaus! Während `{sp2}` vor der Fankurve seinen Hattrick feiert, liegt der untröstliche Unglücksrabe `{sp1}` mit Tränen in den Augen am Boden und wird von den gegnerischen Fans gnadenlos verhöhnt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_10',
  ),
  75 => 
  array (
    'aktion' => 'Elfmeter_Tor',
    'nachricht' => '<strong>🤦 DAS GIBT ES DOCH EINFACH NICHT! Elfmeter an die Latte – und vom Torwart-Rücken ins Tor!</strong> Schlagen Sie die Hände über dem Kopf zusammen, was für eine surreale Achterbahnfahrt der Gefühle! Schütze `{sp1}` tritt zum Strafstoß an, nimmt kurzen Anlauf und jagt die Kugel mit brachialer Wucht an die Unterkante der Querlatte! Ein ohrenbetäubendes Scheppern hallt durch die Arena, der Ball prallt steil nach unten auf die Torlinie. Torwart `{sp2}`, der bereits am Boden liegt und dachte, das Aluminium hätte ihn gerettet, wird im Fallen vom aufspringenden Leder am Hinterkopf getroffen – und bugsiert die Kugel mit dem eigenen Rücken unglücklich über die weiße Linie! Der Schiedsrichterassistent sprintet sofort zur Mitte: TOR! Fassungsloses Gelächter und Jubel bei `{sp1}`, während Pechvogel `{sp2}` entgeistert mit den Fäusten auf den Rasen trommelt und am liebsten im Erdboden versinken würde!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_elfmeter_tor_3',
  ),
  76 => 
  array (
    'aktion' => 'Elfmeter_Tor',
    'nachricht' => '<strong>🌪️ ZU FRÜH GEJUBELT! Der Ball fliegt 20 Meter in den Himmel – und spinnt zurück ins leere Tor!</strong> Reiben Sie sich die Augen, schalten Sie sofort die Zeitlupe ein – diese Slapstick-Einlage wird um die ganze Welt gehen! `{sp1}` läuft zum Elfmeter an, visiert den Winkel an, trifft aber nur die Oberkante der Latte, sodass das Leder wie eine Rakete 20 Meter senkrecht in den Himmel geschossen wird. Torwart `{sp2}` wähnt sich als Held des Tages, dreht ab, reißt die Fäuste jubelnd nach oben und brüllt seine Freude heraus! Doch niemand hat mit den Gesetzen der Physik gerechnet: Der Ball fällt aus den Wolken herab, setzt mit einem irren Backspin auf dem Rasen auf – und rotiert mit unheimlicher Eigendynamik seelenruhig rückwärts über die Torlinie! Der Schiedsrichter pfeift und zeigt auf den Anstoßkreis: Der Treffer zählt regulär! `{sp1}` bricht in schallendes Gelächter aus, während `{sp2}` sich umdreht, den Ball im Netz liegen sieht und vor Scham fast versteinert!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_elfmeter_tor_4',
  ),
  77 => 
  array (
    'aktion' => 'Elfmeter_Tor',
    'nachricht' => '<strong>🧤 DURCH DIE HÄNDE GERUTSCHT! Er hat den Elfer eigentlich sicher – und lässt ihn durchrutschen!</strong> Bitterer kann ein Torhüter-Dasein in einem solchen Moment überhaupt nicht sein! `{sp1}` visiert beim Elfmeter die untere rechte Torecke an. Keeper `{sp2}` ahnt die Ecke perfekt, taucht blitzschnell ab und begräbt den Ball scheinbar sicher unter seinen Handschuhen. Doch der Schuss hat eine unheimliche Schärfe: Das nasse Leder flutscht `{sp2}` wie ein glitschiges Stück Seife durch die Finger, prallt an den Innenpfosten und rollt quälend langsam über die Linie! Innenverteidiger `{sp3}` eilt noch mit einer Verzweiflungsgrätsche heran, kommt aber um den Bruchteil einer Sekunde zu spät. Ein haarsträubender Flutschfinger-Patzer von `{sp2}`, der die Hände vors Gesicht schlägt und seinem Team damit einen herben Dämpfer verpasst!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_elfmeter_tor_5',
  ),
  78 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🤯 ERHEBEN SIE SICH! Ein 2,30-Meter-Fallrückzieher lässt das gesamte Stadion klatschen!</strong> Reiben Sie sich die Augen, das ist Kunst, das ist absolute Weltklasse! Eine maßgenaue Halbfeldflanke von `{sp1}` segelt auf den Elfmeterpunkt. Angreifer `{sp2}` taxiert die Kugel im Rückwärtslaufen, springt mit einer unfassbaren Sprungkraft fast 2,30 Meter hoch in den Himmel und feuert einen lehrbuchmäßigen Fallrückzieher mitten in den Giebel! Der Ball schlägt wie ein Komet ein – Torhüter `{sp3}` bleibt wie zur Salzsäule erstarrt auf der Linie stehen! Die Innenverteidiger `{sp4}` und `{sp5}` schauen sich fassungslos an und schütteln nur noch ungläubig den Kopf. Sogar die gegnerischen Fans springen von ihren Sitzen auf und spenden diesem Jahrhundert-Treffer frenetischen Szenenapplaus!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_32',
  ),
  79 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🦅 DER FLIEGENDE HOLLÄNDER! Ein 16-Meter-Hechtkopfball segelt über den Keeper hinweg!</strong> Halten Sie sich fest, so etwas sieht man vielleicht einmal in einem Jahrzehnt! Aus der eigenen Hälfte schlägt `{sp1}` einen 40-Meter-Diagonalpass perfekt in den Lauf von `{sp2}`. Der Stürmer sieht im Vollsprint, dass Torwart `{sp3}` vier Schritte zu weit vor seinem Kasten steht. Anstatt den Ball mit dem Fuß anzunehmen, hebt `{sp2}` an der Strafraumgrenze horizontal wie ein Raubvogel ab, fliegt drei Meter waagerecht durch die Luft und köpft das Leder im Flug mit der Stirn als majestätische Bogenlampe über den hechtenden `{sp3}` hinweg ins Netz! Innenverteidiger `{sp4}` stolpert hinterher und schlägt fassungslos die Hände vors Gesicht. Pure Poesie auf dem Rasen, die Kommentatorenkabine steht Kopf!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_33',
  ),
  80 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🦂 DER SKORPION SCHLÄGT ZU! Mit der Hacke über den eigenen Kopf unter die Latte gelenkt!</strong> Das gibt es doch einfach nicht – wie um Himmels willen hat er den denn noch gemacht?! Ein schneller Konter über `{sp1}`, die Hereingabe fliegt scharf herein, kommt aber eigentlich einen halben Meter in den Rücken von Angreifer `{sp2}`. Doch was `{sp2}` dann fabriziert, spottet jeder Beschreibung: Er lässt sich vornüber fallen, reißt die rechte Hacke im Fallen akrobatisch nach oben und lenkt die Kugel mit der Sohle per Skorpion-Kick über den eigenen Scheitel an die Unterkante der Querlatte, von wo der Ball ins Netz scheppert! Torwart `{sp3}` greift völlig ins Leere, während Manndecker `{sp4}` wie versteinert neben dem Torschützen stehen bleibt. Ein Kunstschuss, der in allen Jahresrückblicken auf Platz eins landen muss!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_34',
  ),
  81 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>🚀 DIE 25-METER-RAKETE! Mit der Brust serviert, aus der Drehung in den Knick gedonnert!</strong> Meine Damen und Herren, sperren Sie die Augen auf – ein Tor für die Geschichtsbücher! Ein abgewehrter Klärungsversuch von `{sp1}` senkt sich 25 Meter vor dem Tor herab. `{sp2}` nimmt die Kugel mit dem Rücken zum Kasten butterweich mit der Brust an, dreht sich in einer fließenden Bewegung um die eigene Achse und zimmert das Ding mit links per Dropkick volley in Richtung Tor! Ein furchterregender Strahl zischt mit 120 km/h durch die Luft, klatscht krachend an die Unterkante der Latte und schlägt im Netz ein – Schlussmann `{sp3}` streckt sich vergeblich! Ein Raunen geht durch die Ränge, `{sp4}` sinkt auf die Knie und applaudiert fast schon ehrfürchtig vor dieser Demonstration purer Schusstechnik!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_10',
  ),
  82 => 
  array (
    'aktion' => 'Ecke_Tor',
    'nachricht' => '<strong>⚡ BLITZ-ECKE ÜBERRUMPELT ALLE! Er schlägt die Ecke flach – während die Abwehr noch schläft!</strong> Schalten Sie sofort die Zeitlupe ein, was für eine bodenlose Schlafmützigkeit der gesamten Hintermannschaft! Nach einem abgeblockten Ball marschiert `{sp1}` zur Eckfahne, tut so, als würde er sich abwenden und auf die Nachrücker warten. Doch die Verteidiger um Abwehrchef `{sp2}` und `{sp3}` schauen überhaupt nicht hin, sortieren die Stutzen oder quatschen mit dem Keeper! Blitzschnell dreht sich `{sp1}` um, sieht am Fünfmeterraum Stürmer `{sp4}` völlig blank stehen und schlägt die Ecke mit vollem Schnitt flach herein! `{sp4}` dreht sich und schiebt das Leder unbedrängt an Torhüter `{sp5}` vorbei ins leere Tor! Totenstille im Gästeblock, während `{sp2}` fassungslos die Hände über dem Kopf zusammenschlägt. Ein Geniestreich mit 1000 IQ, der die gegnerische Abwehr wie Amateure aussehen lässt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_ecke_tor_1',
  ),
  83 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🤦 BLAMAGE FÜRS REKLAMIEREN! Die Abwehr schaltet ab – Stürmer läuft durch und trifft nach VAR!</strong> Das ist die absolute Höchststrafe für fehlende Professionalität auf dem Rasen! Ein weiter Steilpass fliegt in Richtung Sechzehner, an der Seitenlinie hebt der Schiedsrichterassistent vorschnell die Fahne. Die Innenverteidiger `{sp1}` und `{sp2}` stellen sofort das Spielen ein, heben triumphierend die Arme und warten auf den Pfiff. Doch Schiedsrichter lässt regelkonform weiterspielen! `{sp3}` schaltet gedankenschnell, sprintet am verdutzten `{sp1}` vorbei, umkurvt den zögernden Torwart `{sp4}` und schiebt die Kugel ins verwaiste Gehäuse! Pfiffe, Wutausbrüche, Rudelbildung – doch der VAR überprüft die Szene akribisch: `{sp3}` startete um zwei Zentimeter aus der eigenen Hälfte, KEIN ABSEITS! Das Tor zählt, während `{sp1}` und `{sp2}` für ihren kollektiven Stillstand namentlich von den eigenen Fans ausgepfiffen werden!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_35',
  ),
  84 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🥷 DIEBSTAHL IM FÜNFMETERRAUM! Er schleicht sich von hinten an und klaut dem Keeper den Ball!</strong> Man glaubt es nicht, schlagen Sie die Hände über dem Kopf zusammen – Slapstick in Reinkultur! Schlussmann `{sp1}` fängt eine Flanke sicher ab, wähnt sich in Sicherheit und legt sich den Ball zwei Meter vor die Füße, um einen weiten Abschlag vorzubereiten. Doch was `{sp1}` nicht bemerkt hat: Aus seinem toten Winkel schleicht sich Stürmer `{sp2}` auf Zehenspitzen von hinten heran wie eine Raubkatze! Im Moment, als `{sp1}` ausholen will, spritzt `{sp2}` dazwischen, spitzelt dem verdutzten Torwart die Kugel vom Schlappen und schiebt seelenruhig ins leere Tor ein! `{sp1}` dreht sich im Kreis, greift ins Leere und bricht fassungslos zusammen, während Innenverteidiger `{sp3}` tobt vor Wut. Ein Albtraum-Patzer, der auf ewig im Internet kursieren wird!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_36',
  ),
  85 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>🧠 SCHLITZOHR PUR! Er wirft den Ball an den Rücken des Gegners und vollstreckt selbst!</strong> Da reiben sich selbst die Schiedsrichter die Augen – was für ein unfassbar abgezockter Trick! Einwurf tief in der gegnerischen Hälfte an der Eckfahne, doch weit und breit bietet sich kein einziger Mitspieler für `{sp1}` an. Rechtsverteidiger `{sp2}` dreht sich leicht ab und rechnet mit einem weiten Ball in den Strafraum. Doch `{sp1}` fackelt nicht lange: Er wirft die Kugel gezielt und wuchtig gegen das Schulterblatt des abgewandten `{sp2}`, erläuft den perfekten Abpraller selbst im Sechzehner, umkurvt den heranstürzenden `{sp3}` und schlenzt den Ball flach ins lange Eck! `{sp2}` reklamiert wutentbrannt Handspiel, doch der Schiedsrichter zeigt unbeeindruckt auf den Mittelpunkt – alles absolut regelkonform! Ein absoluter 1000-IQ-Moment, der das Stadion in ehrfürchtiges Staunen versetzt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_11',
  ),
  86 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>💥 DER SKANDAL ZUM SCHLUSSPFIFF! Stürmer fällt über den Torwart – doch der Schiri pfeift ab!</strong> Um Himmels willen, das Stadion steht kurz vor der Kernschmelze, was für ein dramatisches Ende! Es läuft die 94. Minute, allerletzter Angriff: `{sp1}` stürmt mit Ball am Fuß frei in den Strafraum, Keeper `{sp2}` eilt aus dem Kasten und stellt das Bein raus. `{sp1}` will vorbei, sucht den Kontakt, fädelt mit dem rechten Fuß ein und stürzt krachend über den Torwart auf den Rasen! Das gesamte Stadion springt auf, 60.000 Kehlen brüllen nach dem Elfmeterpfiff – doch der Unparteiische reißt die Arme zur Seite, pfeift dreimal in seine Trillerpfeife und beendet die Partie auf der Stelle! Die Hölle bricht los: Trainer `{sp3}` rastet an der Seitenlinie völlig aus, während `{sp1}` mit hochrotem Kopf hinter dem Schiedsrichtergespann hersprintet und wutentbrannt protestiert. Eine hochgradig brisante Szene, über die man noch wochenlang hitzig debattieren wird!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_37',
  ),
  87 => 
  array (
    'aktion' => 'Torschuss_Pfosten',
    'nachricht' => '<strong>🎯 DAS TORGESTÄNGE BEBT! In der 90. Minute rettet das Aluminium in höchster Not!</strong> Ich fasse es nicht, der Torschrei lag allen schon auf den Lippen! Es läuft die 90. Spielminute: Nach einer butterweichen Hereingabe von `{sp1}` kommt Joker `{sp2}` am Fünfmeterraum völlig unbedrängt an den Ball. Mit einer feinen Bewegung spitzelt er das Leder mit der Fußspitze durch die Hosenträger von Torwart `{sp3}` – doch mit einem lauten, markerschütternden Scheppern knallt die Kugel an den kurzen Innenpfosten und prallt zurück ins Feld! Innenverteidiger `{sp4}` schlägt den Ball in höchster Hektik aus der Gefahrenzone. Trainer `{sp5}` schlägt auf der Bank die Hände an den Kopf und sinkt fassungslos auf seinen Sitz – wenige Millimeter haben hier die Entscheidung verhindert!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_torschuss_pfosten_3',
  ),
  88 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>⚽ VERKNOTETE BEINE! Er tanzt zwei Verteidiger im Stand ab und legt traumhaft quer!</strong> Schauen Sie sich diese feine Klinge im Sechzehner an, das ist Fußballkunst auf engstem Raum! Am linken Strafraumeck nimmt `{sp1}` den Ball an, wird von `{sp2}` und `{sp3}` attackiert. Doch mit drei blitzschnellen Wacklern und zwei Sohlendrehern schickt `{sp1}` beide Abwehrrecken synchron in die falsche Richtung und lässt sie wie begossene Pudel im Gras stehen! Was für eine Blamage für Innenverteidiger `{sp2}`, der völlig die Orientierung verliert. Mit überragender Übersicht spitzelt `{sp1}` den Ball quer in den Rückraum, wo `{sp4}` angerauscht kommt und das Leder aus elf Metern mit der Innenseite unhaltbar flach ins lange Eck schiebt – Torwart `{sp5}` streckt sich vergebens! Ein Traumtor, das zu 90 Prozent der Genialität von `{sp1}` gehört!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_12',
  ),
  89 => 
  array (
    'aktion' => 'Verletzung',
    'nachricht' => '<strong>💔 SCHOCKSTARRE IM STADION! Das Knie gibt nach – Tränen und Fassungslosigkeit beim Starspieler!</strong> Oh mein Gott, bitte nicht, das tut schon beim bloßen Hinsehen im Herzen weh! Bei einem schnellen Richtungswechsel im Mittelfeld bleibt `{sp1}` ohne Fremdeinwirkung mit den Stollen im Rasen hängen – und sein Knie knickt völlig unnatürlich zur Seite weg! Ein gellender Schrei zerreißt die Stadionatmosphäre, `{sp1}` schlägt mit beiden Fäusten auf das Grün und bricht in hemmungsloses Weinen aus. Sogar Gegenspieler `{sp2}` schlägt erschrocken die Hände vors Gesicht und winkt sofort panisch die Notärzte auf den Platz! Die Betreuer eilen mit der Trage herbei, während eine bedrückende, gespenstische Stille über der Arena liegt. Unter stehenden Ovationen beider Fanlager wird der sichtlich geschockte `{sp1}` vom Feld getragen – Trainer `{sp3}` muss frühzeitig wechseln und wirkt an der Seitenlinie tief getroffen.',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_verletzung_2',
  ),
  90 => 
  array (
    'aktion' => 'Verletzung',
    'nachricht' => '<strong>🚑 DER MUSKEL MACHT ZU! Mitten im Vollsprint sackt er schmerzverzerrt zu Boden!</strong> Das sieht überhaupt nicht gut aus! Flügelflitzer `{sp1}` zündet auf der Außenbahn den Turbo, will an `{sp2}` vorbeiziehen und den Strafraum anvisieren. Doch mitten im vollen Schritt greift sich `{sp1}` plötzlich mit schmerzverzerrtem Gesicht an die Rückseite des Oberschenkels, bricht den Lauf abrupt ab und sackt ins Seitenaus! Da ist die Sehne durch, das hat man bis auf die Tribüne förmlich gespürt. `{sp1}` signalisiert sofort mit kreisenden Händen zur Bank: Hier geht gar nichts mehr! Trainer `{sp3}` beordert sofort Ersatzmann `{sp4}` zum Warmmachen. Ein extrem bitterer Ausfall für die Offensive, die hier ihren schnellsten Mann verliert!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_verletzung_3',
  ),
  91 => 
  array (
    'aktion' => 'Verletzung',
    'nachricht' => '<strong>⚠️ GEFÄHRLICHER LUFT-CRASH! Rumpel-Einsatz mit dem Knie in den Rücken!</strong> Um Himmels willen, das ist ein brandgefährliches Einsteigen gewesen! Bei einer hohen Bogenlampe springt `{sp1}` zum Kopfball hoch, hat nur die Augen auf den Ball gerichtet. Doch von hinten rauscht `{sp2}` mit übertriebener Härte heran, springt unkontrolliert ab und rammt sein Knie voll in die Lendenwirbelsäule von `{sp1}`! Ein dumpfer Aufprall – `{sp1}` stürzt wie ein gefällter Baum ungebremst auf den Boden und bleibt regungslos auf dem Bauch liegen! Sanitäter rennen aufs Feld, fixieren den Halswirbelbereich, während Schiedsrichter `{sp2}` für diesen rücksichtslosen Einsatz die Gelbe Karte zeigt. Begleitet von gellenden Pfiffen der Heimfans muss `{sp1}` auf der Trage abtransportiert werden. Gute Besserung an dieser Stelle!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_verletzung_4',
  ),
  92 => 
  array (
    'aktion' => 'Karte_gelb',
    'nachricht' => '<strong>🟨 VERHÖHNT UND ABGEKOCHT! Ein frecher Tunnel provoziert die Frustgrätsche!</strong> Meine Güte, das grenzt ja schon an sportliche Demütigung! An der Außenlinie stoppt `{sp1}` den Ball mit der Sohle ab, stemmt die Hände in die Hüfte und fixiert Außenverteidiger `{sp2}` mit einem frechen Grinsen. Als `{sp2}` entnervt zum Ball stürmt, schnippt `{sp1}` das Leder mit einer blitzschnellen Bewegung durch dessen Hosenträger und tanzt an ihm vorbei! `{sp2}` platzt vor Wut der Kragen: Er zieht die Sense durch und räumt `{sp1}` von hinten rücksichtslos ab! Ein glasklares Frustfoul, das Stadion tobt. Schiedsrichter eilt herbei, ermahnt `{sp1}` für die aufreizende Showeinlage und zückt völlig zu Recht die Gelbe Karte für den überforderten `{sp2}`!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_gelb_4',
  ),
  93 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>🌈 DER REGENBOGEN AN DER ECKFAHNE! Er lupft die Kugel mit beiden Fersen über zwei Mann!</strong> Halten Sie sich fest, so etwas sieht man sonst nur auf der PlayStation! Tief an der gegnerischen Eckfahne scheint `{sp1}` von `{sp2}` und `{sp3}` komplett zugestellt und festgenagelt zu sein. Doch `{sp1}` klemmt den Ball mit beiden Hacken ein, springt ab und feuert einen lehrbuchmäßigen Rainbow-Flick in den Himmel! Die Kugel segelt in hohem Bogen über die verdutzten Köpfe von `{sp2}` und `{sp3}` hinweg – die beiden Verteidiger schauen sich entgeistert an und begreifen überhaupt nicht, wie ihnen geschieht! `{sp1}` erläuft das Leder im Strafraum selbst und zieht aus spitzem Winkel voll ab, wo Keeper `{sp4}` die Fäuste im letzten Moment hochreißt. Tosender Szenenapplaus von den Rängen für diese Zirkuseinlage!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_13',
  ),
  94 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>⚽ MIT DEM FEINEN PINSEL! Erst Haken geschlagen, dann den Ball in den Giebel gestreichelt!</strong> Schauen Sie sich diese Leichtigkeit an, das ist pure Straßenfußballer-Magie! Auf dem rechten Flügel empfängt `{sp1}` den Ball, verharrt für den Bruchteil einer Sekunde und zieht mit einem explosiven Tempowechsel an Verteidiger `{sp2}` vorbei nach innen. Innenverteidiger `{sp3}` rückt heraus, um den Schussweg zuzustellen, doch `{sp1}` schlägt einen Haken gegen die Laufrichtung – und `{sp3}` rutscht auf dem nassen Geläuf meilenweit ins Leere! Mit vollendeter Eleganz schlenzt `{sp1}` das Leder mit dem linken Innenrist aus 17 Metern mit feinstem Drall genau in den linken oberen Torwinkel! Schlussmann `{sp4}` fliegt mit vollem Einsatz, hat aber nicht den Hauch einer Abwehrchance. Ein Treffer der Marke „Tor des Monats“, für den `{sp1}` von seinen Mitspielern förmlich erdrückt wird!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_14',
  ),
  95 => 
  array (
    'aktion' => 'Karte_rot',
    'nachricht' => '<strong>🟥 SKANDAL AUF DEM PLATZ! Kopfstoß gegen die Brust – Rote Karte für den Starspieler!</strong> Unfassbare Szenen, hier brennen einem Superstar komplett die Sicherungen durch! Nach einem giftigen verbalen Scharmützel im Rücken des Geschehens dreht sich `{sp1}` plötzlich um, marschiert mit finsterer Miene auf `{sp2}` zu und rammt ihm die Stirn mit brachialer Wucht frontal gegen das Brustbein! `{sp2}` sackt wie vom Blitz getroffen zusammen und krümmt sich auf dem Rasen. Der Assistent an der Linie fuchtelt wie wild mit der Fahne, der Schiedsrichter unterbricht die Partie sofort und zieht ohne eine Sekunde zu zögern die Rote Karte! Glatt Rot für `{sp1}`, der mit gesenktem Kopf in die Kabine schleicht. Ein epochaler Aussetzer, der sein Team in Unterzahl bringt und für hitzigste Diskussionen auf den Rängen sorgt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_rot_7',
  ),
  96 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>🤦 AUFREIZENDE ARROGANZ! Er stoppt den Ball auf der Torlinie und wartet auf den Torwart!</strong> Das ist die absolute Höchststrafe für jeden geschlagenen Abwehrverbund! Nach einem blitzsauberen Konter läuft `{sp1}` allein auf das Gehäuse zu, täuscht den Schuss an und lässt Schlussmann `{sp2}` mit einer butterweichen Körpertäuschung ins Leere grätschen. Doch anstatt einfach einzuschieben, stoppt `{sp1}` das Leder mit der Sohle millimetergenau auf der weißen Torlinie ab! Er dreht sich um, schaut dem herangerutschten `{sp2}` und Verteidiger `{sp3}` provokant dabei zu, wie sie im Tornetz landen, und tippt die Kugel erst dann mit der Hacke über die Linie! Auf der gegnerischen Trainerbank springen alle Betreuer wutentbrannt auf, während die eigenen Fans in tosenden Jubel ausbrechen. Eine Aktion voller Hohn, die für ordentlich Zündstoff auf dem Platz sorgt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_15',
  ),
  97 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🧠 GENIALER DUMMY! Er berührt den Ball nicht einmal – und hebelt die Abwehr aus!</strong> Sperren Sie die Augen auf, so viel Spielintelligenz findet man nur bei den Allergrößten! Ein flacher Pass von `{sp1}` kommt scharf aus dem Halbfeld an die Strafraumgrenze. Die gegnerischen Verteidiger `{sp2}` und `{sp3}` stürzen im Vollsprint auf `{sp4}` zu, um den Schuss abzublocken. Doch `{sp4}` berührt den Ball überhaupt nicht: Mit einer traumhaften Körpertäuschung spreizt er die Beine und lässt das Leder durch die Hosenträger rollen! Dahinter steht `{sp5}` vollkommen ungedeckt, nimmt Maß und hämmert das Spielgerät mit 110 km/h ansatzlos in die untere Torecke – Keeper `{sp6}` streckt sich vergeblich! Ein fantastischer Treffer, eingeleitet durch den uneigennützigen 1000-IQ-Schritt von `{sp4}`, der die gesamte Hintermannschaft düpiert hat!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_38',
  ),
  98 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🥋 KUNG-FU-HACKE AUS DER LUFT! Ein artistisches Traumtor schockt das Stadion!</strong> Schalten Sie sofort die Zeitlupe ein, erheben Sie sich von Ihren Sitzen – was für ein akrobatischer Geniestreich! Eine scharfe Flanke von `{sp1}` segelt halbhoch an den Fünfmeterraum. Angreifer `{sp2}` steht eigentlich mit dem Rücken zum Tor und kann den Ball mit dem Kopf nicht mehr erreichen. Doch was folgt, trotzt jeder Schwerkraft: `{sp2}` hebt horizontal ab, zieht das rechte Bein an und feuert das Leder mit der Hacke aus der Luft mit vollem Tempo ins kurze Toreck! Torwart `{sp3}` reißt die Arme hoch, kann dem Geschoss aber nur noch verblüfft hinterherschauen, während die Kugel im Netz zappelt. Manndecker `{sp4}` schlägt fassungslos die Hände vors Gesicht – ein Treffer für die Ewigkeit!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_39',
  ),
  99 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>🚀 DIE QUERKOPF-RAKETE! Mit einem artistischen Seitfallzieher zimmert er den Abpraller rein!</strong> Reiben Sie sich die Augen, das ist Schusstechnik in vollendeter Perfektion! Nach einer abgewehrten Ecke köpft Innenverteidiger `{sp1}` das Leder im hohen Bogen aus der Gefahrenzone an die Strafraumgrenze. `{sp2}` lauert goldrichtig, nimmt im Rückwärtslaufen Maß, legt den gesamten Körper waagerecht in die Luft und trifft den fallenden Ball mit einem fulminanten Seitfallzieher perfekt mit Vollspann! Ein Strich von einem Schuss schlägt mit unbändiger Wucht im linken Toreck ein – Torhüter `{sp3}` streckt sich vergeblich, das Netz wackelt bedenklich! Die Verteidiger `{sp4}` und `{sp5}` stehen mit offenem Mund daneben und können nur staunen. Das ganze Stadion steht Kopf vor Begeisterung über dieses akrobatische Kunstwerk!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_11',
  ),
  100 => 
  array (
    'aktion' => 'Torschuss_Latte',
    'nachricht' => '<strong>⚡ ANSATZLOS INS KURZE ECK! Aus 25 Metern schlägt die Fackel ein wie ein Blitz!</strong> Da hat er die gesamte Abwehr auf dem falschen Fuß erwischt! Auf der linken Außenbahn nimmt `{sp1}` Fahrt auf, zieht mit zwei kurzen Haken nach innen und narrt Rechtsverteidiger `{sp2}` mit einer blitzschnellen Schussfinte. Aus vollem Lauf und gut 25 Metern Torentfernung zieht `{sp1}` plötzlich ansatzlos mit dem rechten Schlappen ab! Ein tückischer Flatterball zischt knapp über die Grashalme hinweg, schlägt millimetergenau neben dem kurzen Pfosten ein und überrascht Keeper `{sp3}` auf dem falschen Fuß! Innenverteidiger `{sp4}` faltet `{sp2}` wütend zusammen, weil dieser viel zu viel Raum gelassen hat. Ein überragender Distanztreffer, der zeigt, wie unberechenbar dieser Ausnahmekönner ist!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_torschuss_latte_2',
  ),
  101 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>⚽ VOLLEY AUS DEN WOLKEN! Ein 40-Meter-Flugball wird direkt in die Maschen gejagt!</strong> Schalten Sie sofort die Zeitlupe ein, das gehört in jedes fußballerische Lehrbuch! Aus der eigenen Hälfte schlägt `{sp1}` einen millimetergenauen 40-Meter-Diagonalball über das gesamte Mittelfeld. Am linken Sechzehnereck sprintet `{sp2}` heran, wartet nicht einmal auf das Aufsetzen des Balls, sondern nimmt das fallende Spielgerät direkt aus der Luft mit vollem Rist! Die Kugel schlägt wie ein Geschoss im langen Torwinkel ein, dass Torwart `{sp3}` nur noch wie versteinert hinterherschauen kann! Eine fassungslose Abwehrkette um `{sp4}` sinkt auf die Knie – gegen solch eine technische Vollendung aus vollem Lauf gibt es im Weltfußball kein Abwehrmittel!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_12',
  ),
  102 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>🕺 DER SLALOM AUF DEM BIERDECKEL! Er tanzt durch drei Abwehrbeine und schiebt eiskalt ein!</strong> Halten Sie den Atem an, was für ein Tanz auf der Rasierklinge! Auf engstem Raum am linken Sechzehnereck wird `{sp1}` von `{sp2}`, `{sp3}` und `{sp4}` förmlich eingekesselt. Doch `{sp1}` zieht die Kugel mit der Sohle zurück, schlägt einen explosiven Haken nach innen und lässt `{sp2}` sowie `{sp3}` wie zwei Slalomstangen ins Leere taumeln! Als `{sp4}` verzweifelt die Beine breit macht, spitzelt `{sp1}` das Leder mit der Fußspitze hindurch und schiebt die Kugel aus sieben Metern mit unverfrorener Ruhe flach an Keeper `{sp5}` vorbei ins lange Eck! Innenverteidiger `{sp3}` schlägt fassungslos die Hände vors Gesicht, während das Stadion vor Begeisterung tobt – das war Weltklasse auf einem einzigen Quadratmeter!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_16',
  ),
  103 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🎩 MIT DER FRECHHEIT EINES SPITZBUBEN! Angetäuscht, Verteidiger auf den Hosenboden gesetzt und gelupft!</strong> Reiben Sie sich die Augen, das ist pure Abgezocktheit vor dem Gehäuse! Nach einem Traumpass in die Gasse enteilt `{sp1}` der gesamten Abwehrkette und steuert mutterseelenallein auf den Kasten zu. Manndecker `{sp2}` hetzt im Vollsprint hinterher und grätscht mit gestrecktem Bein in die Schussbahn, doch `{sp1}` täuscht den Vollspannstoß nur an, lässt `{sp2}` auf dem Hosenboden ins Aus rutschen und verharrt für einen Wimpernschlag. Als Torwart `{sp3}` die Nerven verliert und ihm entgegengestürzt kommt, hebt `{sp1}` den Ball mit feinstem Gefühl aus dem Fußgelenk butterweich über den fliegenden Schlussmann hinweg ins leere Netz! `{sp3}` liegt geschlagen auf dem Rasen und hadert mit seinen Vorderleuten `{sp2}` und `{sp4}`, die viel zu weit aufgerückt waren – ein Treffer mit der Note Zehn auf der Coolness-Skala!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_40',
  ),
  104 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🥋 IN DER 93. MINUTE! Ein akrobatischer Scherenschlag reißt das Stadion aus den Sitzen!</strong> Das gibt es doch einfach nicht, wir schreiben die 93. Spielminute und hier brennt die Hütte lichterloh! Die letzte Verzweiflungsflanke segelt hoch von Außenbahnspieler `{sp1}` an die Fünfmeterraumkante. `{sp2}` steht mit dem Rücken zum Tor, schraubt sich mit unbändiger Athletik horizontal in die Luft und trifft die herabfallende Kugel mit einem perfekten Scherenschlag per Seitfallzieher! Ein Strahl wie ein Blitz zischt an den verdutzten Innenverteidigern `{sp3}` und `{sp4}` vorbei und schlägt unhaltbar unter der Latte ein – Torwart `{sp5}` kann nicht einmal die Arme heben! Grenzenloser Jubel, `{sp2}` reißt sich das Trikot vom Leib und wird unter einer gigantischen Jubeltraube seiner Mitspieler begraben, während `{sp3}` fassungslos in den Rasen beißt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_41',
  ),
  105 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>🛸 GEGEN JEDE BALLPHYSIK! Ein schwebender 25-Meter-Strahl schlägt millimetergenau ein!</strong> Schalten Sie sofort die Zeitlupe ein, dieser Schuss spottet jeder physikalischen Schwerkraft! Ein abgewehrter Ball tropft im hohen Bogen aus dem Sechzehner rund 25 Meter vor den Kasten. `{sp1}` nimmt im Vorwärtsmarsch Maß und trifft das aufspringende Leder mit einer technischen Reinheit, wie man sie auf diesem Planeten nur selten zu sehen bekommt! Der Ball zischt mit irrsinniger Geschwindigkeit haargenau zehn Zentimeter über der Grasnarbe durch den dichten Strafraum, schneidet an den Abwehrbeinen von `{sp2}` und `{sp3}` vorbei und klatscht millimetergenau an den linken Innenpfosten ins Netz! Schlussmann `{sp4}` streckt sich vergeblich über die volle Länge und schüttelt beim Aufstehen nur noch ungläubig den Kopf. Ein absolutes Jahrhundert-Tor, das in jeden Saisonrückblick gehört!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_13',
  ),
  106 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>🪄 MIT DEN AUGEN WOANDERS! Ein blinder No-Look-Pass hebelt die komplette Abwehr aus!</strong> Schauen Sie ganz genau hin, so sieht die absolute Königsdisziplin der Spielgestaltung aus! Im Mittelfeldzentrum führt `{sp1}` das Leder, blickt demonstrativ nach links außen und fixiert seinen Außenverteidiger, sodass die gegnerischen Ketten um `{sp2}` und `{sp3}` instinktiv dorthin verschieben. Doch ohne auch nur den Bruchteil einer Sekunde hinzuschauen, chippt `{sp1}` den Ball mit dem Außenrist butterweich in die entgegengesetzte Richtung genau durch die Nahtstelle der Innenverteidigung! Stürmer `{sp4}` startet perfekt in den freien Raum, nimmt das Zuspiel mit und schiebt die Kugel am herauseilenden Torwart `{sp5}` eiskalt vorbei in die Maschen! Die beiden Verteidiger `{sp2}` und `{sp3}` schauen sich entgeistert an – sie wurden von der Spielintelligenz von `{sp1}` vollkommen blind ausgespielt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_14',
  ),
  107 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🚲 BRUSTANNAHME UND FALLRÜCKZIEHER! Ein akrobatischer Geniestreich schlägt im Netz ein!</strong> Halten Sie den Atem an, das ist Torschuss-Ästhetik der allerfeinsten Sorte! Eine butterweiche Flanke von `{sp1}` segelt halbhoch an den Elfmeterpunkt. Mit dem Rücken zum Kasten dämpft `{sp2}` das Leder seidenweich mit der Brust ab, lässt den Ball kurz in der Luft tropfen, hebt ansatzlos mit beiden Beinen ab und hämmert das Spielgerät per perfektem Fallrückzieher ins linke Toreck! Torwart `{sp3}` wirft sich vergeblich mit den Fingerspitzen entgegen, die Kugel schlägt unhaltbar neben dem Pfosten ein. Die beiden Manndecker `{sp4}` und `{sp5}` erstarren in ehrfürchtiger Schockstarre – was für ein Kunstschuss, das gesamte Stadion steht Kopf!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_42',
  ),
  108 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🍌 AUS UNMÖGLICHEM WINKEL! Er überlupft den Keeper fast von der Torauslinie!</strong> Schalten Sie sofort die Zeitlupe ein, dieser Treffer trotzt jeder mathematischen Geometrie! Tief auf dem rechten Flügel, nur einen Meter vor der gegnerischen Torauslinie, erläuft `{sp1}` das Leder. Jeder im weiten Rund – inklusive Schlussmann `{sp2}` – rechnet mit der scharfen Hereingabe ins Zentrum. Doch `{sp1}` hebt den Kopf, sieht, dass `{sp2}` zwei Schritte zu weit vor seinem Kasten lauert, und schlenzt den Ball mit maximalem Effet in einem wahnwitzigen Bogen über den Keeper hinweg! Die Kugel senkt sich wie ein Stein, touchiert die Unterkante der Latte und schlägt im langen Eck ein! Innenverteidiger `{sp3}` brüllt Keeper `{sp2}` wütend an, während `{sp1}` mit einem breiten Grinsen abdreht – absolute Frechheit und pure Genialität!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_43',
  ),
  109 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>🚀 DIE 25-METER-FACKEL! Aus dem Nichts schlägt der Ball genau im Kreuzeck ein!</strong> Reiben Sie sich die Augen, was für eine Fackel aus der zweiten Reihe! Nach einem missglückten Klärungsversuch von Abwehrmann `{sp1}` springt der Ball rund 25 Meter vor dem Tor zentral vor die Füße von `{sp2}`. Anstatt zu kombinieren, nimmt `{sp2}` Maß, holt schwungvoll aus und jagt die Kugel mit vollem Spann ansatzlos auf das Gehäuse! Wie ein Geschoss zischt das Leder durch die heranstürzenden Mittelfeldspieler `{sp3}` und `{sp4}` hindurch und schlägt mit 115 km/h haargenau im rechten oberen Knick ein! Keeper `{sp5}` fliegt spektakulär durch die Luft, kann dem Einschlag aber nur noch hinterhertrauern. Ein Sonntagsschuss allererster Güte, der für ohrenbetäubenden Lärm auf den Rängen sorgt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_15',
  ),
  110 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>💥 DER ANKLE-BREAKER! Er schickt den Abwehrchef auf die Bretter und lupft über den Riesen!</strong> Das ist pure Fußball-Götterdämmerung, schalten Sie sofort alle Zeitlupen ein! Am rechten Sechzehnereck nimmt `{sp1}` Tempo auf, verzögert kurz und schlägt einen mörderischen Haken nach rechts. Abwehrchef `{sp2}` will den Schritt mitgehen, verliert komplett den Schwerpunkt und stürzt wie ein gefällter Baum rücklings auf den Rasen – die Höchststrafe für jeden Weltklasse-Verteidiger! Doch `{sp1}` ist noch nicht fertig: Vor dem herausstürzenden Riesen `{sp3}` im Tor hebt er das Leder mit dem schwächeren Fuß mit vollendeter Leichtigkeit aus vollem Lauf über den Keeper hinweg! Manndecker `{sp4}` hechtet noch verzweifelt ins eigene Netz, kann den Ball aber nur noch aus den Maschen klauben. Ein Jahrhundert-Moment voller Genialität, der `{sp2}` noch wochenlang in den Alpträumen verfolgen wird!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_17',
  ),
  111 => 
  array (
    'aktion' => 'Karte_gelb',
    'nachricht' => '<strong>🥊 GIFT, GALLE UND PROVOKATIONEN! Giftige Psycho-Scharmützel vor dem Standard!</strong> Meine Güte, hier herrscht blanker Hass auf dem Rasen – ein Pulverfass kurz vor der Explosion! Vor der Ausführung eines Eckballs kochen im Strafraum die Emotionen komplett über: Angreifer `{sp1}` provoziert Innenverteidiger `{sp2}` mit fiesen Tritten auf die Zehen und einem giftigen Wischer durchs Gesicht. `{sp2}` brennen sofort die Sicherungen durch: Er baut sich Nase an Nase vor `{sp1}` auf und schleudert ihm lautstarke Verwünschungen entgegen, während Abwehrpartner `{sp3}` heranstürmt und `{sp1}` unsanft mit beiden Händen gegen die Brust stößt! Es kommt zur wüsten Rudelbildung, bei der sich fünf, sechs Akteure an die Gurgel gehen wollen. Der Schiedsrichter stürmt energisch dazwischen, pfeift sich die Lunge aus dem Hals und verwarnt die beiden Rädelsführer `{sp1}` und `{sp2}` mit einer unmissverständlichen Gelben Karte!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_gelb_5',
  ),
  112 => 
  array (
    'aktion' => 'Zweikampf',
    'nachricht' => '<strong>🛡️ DIE MONSTER-GRÄTSCHE AUF DER TORLINIE! Mit letztem Einsatz den Einschlag verhindert!</strong> Was für eine übermenschliche Rettungstat, das Stadion hält kollektiv den Atem an! Torhüter `{sp1}` ist bereits ausgespielt und liegt geschlagen am Fünfmeterraum, der gegnerische Angreifer `{sp2}` muss aus vier Metern eigentlich nur noch in das völlig verwaiste Tor einschieben und setzt schon zum Jubel an. Doch aus dem Nichts fliegt Abwehrkolloss `{sp3}` mit einer halsbrecherischen Monster-Grätsche heran, riskiert Kopf und Kragen und kratzt das Spielgerät haargenau auf der weißen Linie mit der Fußspitze um den Pfosten! Stürmer `{sp2}` sackt auf die Knie und schlägt fassungslos die Hände vors Gesicht, während Keeper `{sp1}` aufspringt und `{sp3}` mit einem donnernden Faustschlag auf die Brust feiert als hätte man gerade die Meisterschaft gewonnen!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_zweikampf_5',
  ),
  113 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>⏱️ 92:48! DER KOPFBALL-SCHOCK IN DER NACHSPIELZEIT! Er steigt in den Nachthimmel!</strong> Reiben Sie sich die Augen, das ist Drehbuch-Wahnsinn für die Ewigkeit! Wir sind tief in der 93. Minute, die reguläre Spielzeit ist längst abgelaufen, es läuft die allerletzte Ecke der Partie – alles oder nichts! Der Ball von `{sp1}` kommt mit scharfer Schnittkurve genau an den Elfmeterpunkt. Aus einer Spielertraube schraubt sich Abwehrchef `{sp2}` mit brachialer Sprungkraft empor, überflügelt die Manndecker `{sp3}` und `{sp4}` um eine ganze Etage und köpft die Kugel mit unbändiger Wucht haargenau neben den linken Pfosten ins Netz! Torwart `{sp5}` segelt vergeblich durch die Luft – der Ball zappelt in den Maschen! Grenzenlose Ekstase auf dem Platz, `{sp2}` sprintet brüllend zur Eckfahne und wird von der gesamten Ersatzbank begraben, während `{sp3}` weinend auf dem Rasen zusammenbricht!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_16',
  ),
  114 => 
  array (
    'aktion' => 'Karte_rot',
    'nachricht' => '<strong>🟥 BLANKE NERVEN! Ein brutaler Frusttritt von hinten führt zu Glatt Rot und Handgreiflichkeiten!</strong> Um Himmels willen, hier brennen einem Abwehrstar in der Schlussphase komplett alle Sicherungen durch! Nach einem frustrierenden Spielverlauf zieht Dribbler `{sp2}` mit zwei blitzschnellen Haken an Verteidiger `{sp1}` vorbei. `{sp1}` sieht nur noch rot, holt von hinten mit voller Wucht aus und senst `{sp2}` mit einem brutalen Tritt in die Kniekehlen um, dass dieser meterweit durch die Luft fliegt! Als gegnerischer Kapitän `{sp3}` wutentbrannt herbeieilt, um seinen Mitspieler zu schützen, packt `{sp1}` diesen an der Brust und stößt ihn rücksichtslos zu Boden! Der Schiedsrichter stürmt herbei und zieht ohne eine Sekunde zu zögern Glatt Rot! Eine wochenlange Sperre ist vorprogrammiert – `{sp1}` stapft unter einem gellenden Pfeifkonzert der gegnerischen Fans fluchend in die Katakomben!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_rot_8',
  ),
  115 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🤸 DIE AKROBATISCHE FLUGNUMMER! Befreiungsschlag per Fallrückzieher aus dem Fünfmeterraum!</strong> Halten Sie den Atem an, was für eine spektakuläre und furchtlose Rettungstat im eigenen Sechzehner! Nach einer scharf getretenen Ecke herrscht totales Chaos vor dem Kasten, Keeper `{sp1}` liegt nach einem Zusammenprall am Boden und der Ball tropft tückisch auf die Fünfmeterraumkante herab. Die Angreifer `{sp2}` und `{sp3}` lauern bereits auf den leichten Kopfball-Abstauber, doch Abwehrchef `{sp4}` fackelt nicht lange: Er springt rücklings mit voller Überzeugung ab, wirft beide Beine über den Kopf und jagt das Spielgerät mit einem sensationellen Fallrückzieher-Befreiungsschlag aus der Luft meilenweit aus der Gefahrenzone! `{sp2}` und `{sp3}` können nur erschrocken die Köpfe einziehen. Tosender Szenenapplaus von den Rängen für diesen artistischen Befreiungsschlag der Extraklasse!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_44',
  ),
  116 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>🥋 IM RÜCKWÄRTSFALLEN VON DER LINIE GEKRATZT! Ein artistisches Abwehrwunder verhindert das Gegentor!</strong> Sperren Sie die Augen auf, was für eine unfassbare Szene – das Stadion traut seinen Augen nicht! Angreifer `{sp1}` überlupft den herausstürzenden Torhüter `{sp2}`, die Kugel segelt unaufhaltsam in Richtung Torlinie und die Gästefans jubeln bereits lauthals! Doch Innenverteidiger `{sp3}` sprintet wie von Sinnen zurück, stolpert halb ins eigene Tornetz, verdreht den Oberkörper im Fallen akrobatisch in der Luft und kratzt das Leder mit einer verzweifelten Fußspitze millimetergenau von der weißen Torlinie! Der Ball springt ins Feld zurück, wo Keeper `{sp2}` die Kugel dankend an sich reißt. Stürmer `{sp4}` schlägt fassungslos die Hände vors Gesicht – ein Abwehr-Wunder, das diese Partie auf den Kopf stellt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_17',
  ),
  117 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🎯 DER 60-METER-DIAGONAL-LASER! Ein millimetergenauer Flugball reißt die Viererkette auf!</strong> Reiben Sie sich die Augen, das ist Spieleröffnung in absoluter Weltklasse-Perfektion! Tief in der eigenen Hälfte hebt Abwehrchef `{sp1}` kurz den Kopf und sieht die Lücke auf dem fernen Flügel. Mit einer butterweichen, extrem druckvollen Schusstechnik schlägt `{sp1}` einen 60-Meter-Diagonalball, der wie an einer Schnur gezogen durch das Flutlicht segelt! Die gegnerischen Verteidiger `{sp2}` und `{sp3}` verschätzen sich völlig und können der Flugkurve nur mit offenem Mund hinterherstarren, während Stürmer `{sp4}` das Leder mit der Brust herunternimmt, in den Strafraum stürmt und die Kugel flach an Torwart `{sp5}` vorbei ins lange Eck jagt! Was für ein Geniestreich von `{sp1}`, der diesen Treffer über das gesamte Feld hinweg im Alleingang eingeleitet hat!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_45',
  ),
  118 => 
  array (
    'aktion' => 'Zweikampf',
    'nachricht' => '<strong>🪓 DIE KRIEGER-GRÄTSCHE! Er zieht die Sense durch und trommelt sich auf die Brust!</strong> Meine Güte, hier wird Fußball noch mit der ganz groben Klinge zelebriert! Im Vollsprint zieht Flügelflitzer `{sp1}` an der Sechzehnergrenze auf und will gerade zum tödlichen Schlenzer ansetzen. Doch da rauscht Mittelfeld-Krieger `{sp2}` mit einer brachialen Monster-Grätsche über den Rasen heran, trennt `{sp1}` mit vollem Körpereinsatz millimetergenau vom Ball und befördert die Kugel ins Seitenaus! `{sp1}` überschlägt sich und bleibt bedröppelt am Boden sitzen, während `{sp2}` blitzschnell aufspringt, sich mit beiden Fäusten wie ein Gladiator auf die Brust trommelt und die Fans zu einer Welle der Begeisterung anpeitscht. Pure Leidenschaft, die dem Gegner sofort den Schneid abkauft!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_zweikampf_6',
  ),
  119 => 
  array (
    'aktion' => 'Zweikampf',
    'nachricht' => '<strong>✂️ DAS CHIRURGISCHE TACKLING! Mit Millimeter-Präzision den Star-Stürmer gestoppt!</strong> Höchste Alarmstufe, der gefährlichste Dribbler des Gegners `{sp1}` tanzt mit schnellen Haken auf den Strafraum zu und droht die gesamte Abwehrzentrale zu zerlegen! Ein Foul an dieser heiklen Stelle würde Elfmeter oder einen brandgefährlichen Freistoß bedeuten. Doch Sechser `{sp2}` behält die Nerven, setzt im perfekten Moment zur Risikogrätsche von der Seite an und spitzelt `{sp1}` das Spielgerät mit der Sohle blitzsauber vom Schlappen, ohne den Superstar auch nur zu touchieren! `{sp1}` kommt aus dem Tritt und fordert lauthals einen Pfiff, doch der Schiedsrichter winkt energisch ab: Weiterspielen! Innenverteidiger `{sp3}` klatscht `{sp2}` begeistert ab – eine Weltklasse-Abwehraktion gegen den besten Mann des Gegners!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_zweikampf_7',
  ),
  120 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🧘 DIE ABSOLUTE RUHE IM STURM! Erst den Keeper überlupft, dann zwei Verteidiger ins Rutschen geschickt!</strong> Schalten Sie sofort alle Kameras ein, das ist Fußball-Kunst für die Ewigkeit! Nach einem genialen Schnittstellenpass enteilt `{sp1}` der Abwehr und überlupft den herausstürzenden Torwart `{sp2}` mit einem butterweichen Heber aus vollem Lauf. Doch anstatt hastig abzuschließen, lässt `{sp1}` den Ball kurz auftropfen, täuscht den Schuss an und schickt die herangegrätschten Verteidiger `{sp3}` und `{sp4}` wie zwei Slalomstangen auf dem Bauch ins Leere! Mit einer unfassbaren Seelenruhe wartet `{sp1}`, bis beide am Boden liegen, und schiebt das Leder sanft über die Linie. Die gegnerische Bank sinkt entgeistert in die Sitze – pure Magie und absolute Kaltblütigkeit!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_46',
  ),
  121 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🎪 WIE BEI CAPTAIN TSUBASA! Zwei Stürmer steigen simultan zum Fallrückzieher hoch!</strong> Reiben Sie sich die Augen, so etwas haben Sie in Ihrem ganzen Leben noch nicht gesehen! Eine weite Flanke segelt hoch an den Elfmeterpunkt. Sowohl `{sp1}` als auch sein Sturmpartner `{sp2}` schrauben sich im exakt selben Sekundenbruchteil synchron mit dem Rücken zum Tor in die Luft! Beide ziehen volley durch und treffen die Kugel beinahe gleichzeitig mit brachialer Wucht per Fallrückzieher! Das Geschoss schlägt wie ein Komet unter der Latte ein – Torwart `{sp3}` und Abwehrchef `{sp4}` stehen mit offenem Mund daneben und begreifen überhaupt nicht, wer eigentlich getroffen hat. Eine surreale Zirkusnummer, die um die Welt gehen wird!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_47',
  ),
  122 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>🏖️ AB IN DEN STRANDURLAUB! Mit einer einzigen Schussfinte rutschen Torwart und Verteidiger ins Aus!</strong> Das grenzt ja schon an fußballerische Boshaftigkeit! Mit schnellem Schritt dringt `{sp1}` in den Sechzehner ein und holt mit maximaler Dynamik zum satten Schuss ins lange Eck aus. Innenverteidiger `{sp2}` und Keeper `{sp3}` werfen sich panisch mit einer gemeinsamen Verzweiflungsgrätsche in die Flugbahn – und rutschen beide meilenweit auf dem Bauch über die weiße Torauslinie ins Leere! `{sp1}` stoppt die Kugel seelenruhig ab, schenkt den beiden am Boden liegenden Akteuren ein süffisantes Lächeln und schiebt das Spielgerät mit dem Außenrist lässig über die Linie. Die absolute Höchststrafe für die gegnerische Defensive!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_18',
  ),
  123 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>🥄 DER EISKALTE SCOOP-HEBER! Aus vollem Lauf butterweich über den Riesen gelöffelt!</strong> Halten Sie den Atem an, was für ein Nervenkostüm vor der Hütte! Nach einem Konter überläuft `{sp1}` seinen Manndecker `{sp2}` und steuert allein auf das Gehäuse zu. Torhüter `{sp3}` stürmt heraus, macht sich zwei Meter breit und verkürzt geschickt den Winkel. Doch anstatt mit Vollspann abzuziehen, schaufelt `{sp1}` das Leder aus vollem Schritt mit feinstem Gefühl mit der Fußspitze über den heraneilenden Schlussmann hinweg! Der Ball senkt sich in perfekter Flugkurve über den hilflos nach oben greifenden `{sp3}` ins Netz, während `{sp4}` seinen Abwehrkollegen `{sp2}` wütend anschreit, weil dieser im Sprintduell komplett geschlafen hat!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_18',
  ),
  124 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>🪄 DER ELASTICO! Die Kugel scheint wie an einem Gummiband am Fuß zu kleben!</strong> Halten Sie den Atem an, das ist pure Fußball-Magie auf allerhöchstem Niveau! Auf dem linken Flügel wird `{sp1}` von Außenverteidiger `{sp2}` im direkten Duell gestellt. `{sp1}` tänzelt kurz an, schiebt die Kugel mit dem Außenrist nach rechts außen angetäuscht – und schnippt sie im selben Sekundenbruchteil mit der Innenseite blitzschnell nach links durch! Ein lehrbuchmäßiger Elastico wie an der Schnur gezogen, der `{sp2}` völlig auf dem falschen Fuß erwischt und ins Leere stolpern lässt! `{sp1}` zieht mit explosiver Beschleunigung an die Grundlinie und flankt butterweich ins Zentrum, während `{sp2}` wie versteinert hinterherschaut. Das gesamte Stadion erhebt sich zu tosendem Szenenapplaus für dieses Kunststück!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_19',
  ),
  125 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>📐 DIE UNMÖGLICHE BANANE! Mit vollem Außenrist segelt die Kugel aus 30 Metern in den Knick!</strong> Schalten Sie sofort alle Zeitlupen ein, dieser Schuss spottet jeder bekannten Aerodynamik! Aus extrem spitzem Winkel, fast an der linken Seitenauslinie und gut 30 Meter vor dem Kasten, nimmt `{sp1}` einen halbhohen Ball volley mit dem vollen rechten Außenrist. Die Kugel dreht sich zunächst meilenweit nach links weg, nimmt dann im Flug eine irrsinnige Flugkurve nach rechts an und senkt sich wie ein Stein haargenau in den rechten oberen Torwinkel! Torwart `{sp2}` hechtet vergeblich, greift ins Leere und landet fassungslos im Tornetz. Die Verteidiger `{sp3}` und `{sp4}` schlagen geschockt die Hände an den Kopf – so ein Jahrhundert-Treffer fällt nur einmal im Leben!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_19',
  ),
  126 => 
  array (
    'aktion' => 'Torschuss_Latte',
    'nachricht' => '<strong>💣 DIE 30-METER-URGEWALT! Ein flatterndes Geschoss schlägt unter der Latte ein!</strong> Reiben Sie sich die Augen, was für eine rohe Naturgewalt aus der Distanz! Rund 30 Meter Torentfernung im zentralen Halbfeld – für die meisten eine harmlose Position, doch `{sp1}` fackelt nicht lange! Mit wuchtigem Anlauf trifft `{sp1}` das Leder mit dem Vollspann völlig ohne Eigenrotation. Der Ball flattert wie eine unberechenbare Rakete durch die Luft, ändert kurz vor dem Kasten zweimal tückisch die Richtung und schlägt mit 120 km/h krachend an die Unterkante der Latte ins Netz! Schlussmann `{sp2}` reißt die Arme zu spät hoch, wird vom flatternden Geschoss komplett überrumpelt und hadert lautstark mit seinen Vorderleuten `{sp3}` und `{sp4}`, die `{sp1}` viel zu viel Freiraum gelassen haben!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_torschuss_latte_3',
  ),
  127 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>📐 DER HAKEN NACH INNEN! Jeder weiß, was kommt – und doch kann ihn niemand stoppen!</strong> Halten Sie den Atem an, das ist Torschuss-Kultur mit absolutem Kultstatus! Auf dem rechten Flügel nimmt `{sp1}` Fahrt auf, fixiert Außenverteidiger `{sp2}` und schlägt den weltberühmten Haken nach innen auf seinen starken Fuß! `{sp2}` weiß ganz genau, was droht, stolpert aber mit zwei Schritten Rückstand hinterher, während Innenverteidiger `{sp3}` den Schussweg nicht mehr rechtzeitig blockieren kann. Mit feinstem Gefühl schlenzt `{sp1}` die Kugel mit dem Innenrist aus 18 Metern millimetergenau um die Abwehrbeine herum in den linken oberen Knick! Torwart `{sp4}` hebt ab, kann der perfekten Flugkurve aber nur noch ehrfürchtig hinterherschauen. Ein Treffer wie eine Signatur, die gegnerische Abwehr ist restlos bedient!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_20',
  ),
  128 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>🚀 DIREKTABNAHME AUS DEM NACHTHIMMEL! Ein 20-Meter-Volleykracher schockt das Stadion!</strong> Schalten Sie sofort alle Zeitlupen ein, was für eine einstudierte Meister-Variante! Anstatt den Eckball hoch in den Fünfmeterraum zu schlagen, zirkelt `{sp1}` das Leder in weitem Bogen an die gegenüberliegende Strafraumgrenze. Dort lauert `{sp2}` völlig blank, wartet nicht einmal auf das Aufsetzen des Balls, sondern nimmt die fallende Kugel aus 19 Metern mit perfekter Körperwaage direkt aus der Luft mit vollem Rist! Wie ein Meteorit schlägt das Geschoss flach neben dem linken Pfosten ein – Torwart `{sp3}` sieht den Einschlag erst, als die Tornetze wackeln! Die gegnerischen Verteidiger `{sp4}` und `{sp5}` hadern wutentbrannt miteinander, weil `{sp2}` im Rückraum sträflich ungedeckt gelassen wurde!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_21',
  ),
  129 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🧤 DER FLIEGENDE LIBERO! 35 Meter vor dem Kasten rettet der Keeper per Flugkopfball!</strong> Um Himmels willen, was für ein wahnwitziger Ausflug des Schlussmanns! Ein gegnerischer Konter überrumpelt die hoch aufgerückte Abwehrkette, Stürmer `{sp1}` erläuft den Steilpass und hat scheinbar freie Bahn auf das leere Tor. Doch aus dem Nichts taucht Keeper `{sp2}` gut 35 Meter vor seinem Kasten auf, hechtet dem heranstürmenden `{sp1}` im vollen Flug entgegen und köpft die Kugel mit unerschütterlichem Mut vor dessen Fußspitze ins Seitenaus! `{sp1}` bremst erschrocken ab und hadert mit dem Schicksal, während `{sp2}` blitzschnell aufspringt, seine Abwehrchefs `{sp3}` und `{sp4}` lautstark zusammenfaltet und gelassen zurück in den Sechzehner trabt. Ein Libero der absoluten Extraklasse!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_48',
  ),
  130 => 
  array (
    'aktion' => 'Torschuss_gehalten',
    'nachricht' => '<strong>🧱 DIE MENSCHLICHE WAND! Im Stile eines Handballtorwarts vereitelt er das 100%ige Tor!</strong> Riesen-Alarm im Strafraum, nach einem fatalen Querschläger von Innenverteidiger `{sp2}` taucht Stürmer `{sp1}` aus sechs Metern völlig frei vor dem Tor auf! Jeder im Rund hat den Torschrei schon auf den Lippen, doch Schlussmann `{sp3}` bleibt bemerkenswert lange stehen, reißt Arme und Beine im Stile eines Handballtorwarts weit auf und macht sich zu einer unüberwindbaren Wand! Der knallharte Schuss von `{sp1}` prallt mit Wucht an `{sp3}`s Oberschenkel ab und segelt ins Toraus. Angreifer `{sp1}` sinkt fassungslos auf die Knie und schlägt die Hände vors Gesicht, während `{sp3}` mit grimmigem Blick die Faust ballt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_torschuss_gehalten_1',
  ),
  131 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🤦 DIE MUTTER ALLER FEHLSCHÜSSE! Aus einem Meter schafft er das Unmögliche und schießt vorbei!</strong> Reiben Sie sich die Augen, das gehört auf Platz eins jedes Jahresrückblicks der peinlichsten Pannen! Keeper `{sp1}` ist längst geschlagen, die gesamte Abwehr liegt nach einem Querschläger am Boden. Angreifer `{sp2}` steht völlig mutterseelenallein einen halben Meter vor der verwaisten Torlinie, muss nur den Fuß hinhalten – und schafft es tatsächlich, die Kugel an den Außenpfosten zu stolpern! Der Ball springt ins Toraus, die Mitspieler `{sp3}` und `{sp4}` sinken fassungslos auf die Knie und schlagen beide Hände vors Gesicht. Das gegnerische Stadion lacht sich scheckig, während `{sp2}` am liebsten im Erdboden versinken würde. So eine Szene sieht man nur alle zwanzig Jahre!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_49',
  ),
  132 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>❄️ DER SCHLAMMBREMSER! Der Ball bleibt drei Zentimeter vor der Linie im Dreck liegen!</strong> Das spottet jeder Beschreibung, die Gesetze der Physik und das Wetter spielen hier die Hauptrolle! Stürmer `{sp1}` spitzelt das Leder am herausstürzenden Torhüter `{sp2}` vorbei, der Ball trudelt langsam und unaufhaltsam auf das leere Tor zu. `{sp1}` dreht bereits zum Jubel ab, die Fans springen auf – doch genau drei Zentimeter vor der weißen Torlinie bleibt die durchnässte Kugel plötzlich im tiefen Morast wie angewurzelt liegen! Abwehrmann `{sp3}` hechtet im vollen Rutschen heran und schlägt das Leder buchstäblich von der Linie weit ins Seitenaus! `{sp1}` starrt entgeistert auf den Schlammfleck, während die gegnerische Bank kollektiv die Hände gen Himmel reißt – was für ein unfassbares Wetter-Dusel!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_50',
  ),
  133 => 
  array (
    'aktion' => 'Verletzung',
    'nachricht' => '<strong>🤕 BRUTALER KOPF-ZUSAMMENPRALL! Im Mittelfeld krachen zwei Akteure ungebremst aneinander!</strong> Ein Schreckmoment, der durch Mark und Bein geht! Bei einem hohen Flugball im Mittelfeldkreis schauen sowohl `{sp1}` als auch sein Gegenspieler `{sp2}` nur nach oben auf das Leder und springen mit vollem Anlauf hoch. In der Luft krachen beide Köpfe mit einem dumpfen Schlag brutal aneinander! Beide Spieler sacken wie vom Blitz getroffen regungslos auf den Rasen und krümmen sich vor Schmerzen. Der Schiedsrichter unterbricht die Partie sofort mit hektischen Pfiffen und winkt die Sanitäter und Betreuer beider Teams auf den Platz. Nach minutenlanger Behandlung stehen beide Akteure benommen und mit Turban-Bandagen wieder auf den Beinen – das Stadion spendet respektvollen Genesungsapplaus!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_verletzung_5',
  ),
  134 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>📐 DER MILLIMETER-KRIMI! Die Torlinientechnik entscheidet: Ball nicht im vollen Umfang im Tor!</strong> Reiben Sie sich die Augen, das ist Dramatik im Nanometer-Bereich! Nach einem wilden Strafraum-Gestochere spitzelt `{sp1}` das Leder aus drei Metern an Keeper `{sp2}` vorbei in Richtung Torlinie. Die Kugel rutscht über das Gras, Innenverteidiger `{sp3}` hechtet im allerletzten Bruchteil einer Sekunde heran und schlägt das Ding mit einer halsbrecherischen Monster-Grätsche von der Linie! Das halbe Stadion jubelt bereits, `{sp1}` rennt wild gestikulierend zum Schiedsrichter und fordert das Tor! Doch der Unparteiische blickt auf seine Armbanduhr – kein Signal, die Uhr bleibt stumm! Die 3D-Simulation der Torlinientechnik wird auf den Videowänden eingeblendet: Der Ball war zu 99 Prozent hinter der Linie, doch eine winzige Rundung berührte noch die weiße Kreide! Entscheidung: Kein Tor! Ungläubiges Entsetzen bei `{sp1}` und tosender Jubel bei Abwehrheld `{sp3}`!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_22',
  ),
  135 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>🧊 NERVEN AUS STAHL! Der Torwart tanzt auf der eigenen Torlinie und narrt den Stürmer!</strong> Halten Sie den Atem an, das ist der pure Tanz auf der Rasierklinge! Nach einem viel zu kurzen Rückpass von `{sp3}` trudelt das Leder gefährlich nah an die eigene Torlinie. Stürmer `{sp1}` witzt den fatalen Fehler und sprintet mit Vollgas und gestrecktem Bein heran, um die Kugel ins leere Netz zu blocken. Jeder normale Schlussmann würde den Ball panisch auf die Tribüne dreschen – doch Torwart `{sp2}` bleibt cool wie eine Hundeschnauze! Mit einer federleichten Sohlenbewegung auf der Torlinie lässt er `{sp1}` ins Leere grätschen, dreht sich lässig um die eigene Achse und spielt die Kugel millimetergenau flach auf Mittelfeldspieler `{sp4}` heraus! Der gegnerische Trainer schlägt die Hände über dem Kopf zusammen, während `{sp2}` gelassen abwinkt. Was für ein Zirkusstück vor dem eigenen Kasten!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_20',
  ),
  136 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>🚂 DER 80-METER-COAST-TO-COAST-EXPRESS! Ein Verteidiger überrennt das gesamte Spielfeld!</strong> Reiben Sie sich die Augen, ist das wirklich ein Abwehrspieler oder der leibhaftige Expresszug?! Am eigenen Sechzehner erobert Abwehrmann `{sp1}` den Ball, sieht eine riesige Lücke und marschiert einfach los. Mit unglaublichen 36 km/h schüttelt er im Mittelfeld `{sp2}` und `{sp3}` wie lästige Fliegen ab, zieht unwiderstehlich an der gesamten gegnerischen Formation vorbei und taucht nach 80 Metern Vollsprint frei vor dem Kasten auf! Mit eiskalter Präzision schiebt `{sp1}` die Kugel an Torwart `{sp4}` vorbei flach ins lange Eck! Die gegnerischen Verteidiger `{sp2}` und `{sp5}` hecheln mit heraushängender Zunge hinterher und können nur noch fassungslos den Kopf schütteln – was für ein monumentales Solo eines Abwehrhünen!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_23',
  ),
  137 => 
  array (
    'aktion' => 'Torschuss_Pfosten',
    'nachricht' => '<strong>💣 DER 35-METER-ABWEHRHAMMER! Der Abwehrchef zieht aus dem Nichts die Fackel ab!</strong> Schalten Sie sofort alle Zeitlupen ein, was für eine rohe Naturgewalt! Das Spiel plätschert vor sich hin, der Gegner steht extrem tief gestaffelt und macht die Räume dicht. Abwehrchef `{sp1}` führt 35 Meter vor dem Tor unbedrängt den Ball, niemand greift ihn an – da fasst er sich ein Herz und zieht mit unbändiger Wucht mit dem Vollspann ab! Ein Strich wie ein Donnerschlag zischt durch den Nachthimmel, klatscht mit 125 km/h an den rechten Innenpfosten und schlägt unhaltbar in den Maschen ein! Torhüter `{sp2}` hechtet vergebens, während Mittelfeldmann `{sp3}` fassungslos zusieht, wie `{sp1}` mit herausgestreckter Zunge und wilden Jubelgesten zur Eckfahne stürmt. Ein Wahnsinnstreffer aus dem Lehrbuch für Weitschüsse!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_torschuss_pfosten_4',
  ),
  138 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>🤡 DER STOLPER-FREISTOSS! Erst stolpert er auf die Knie – dann schlägt die Variante ein!</strong> Halten Sie den Atem an, was für ein ausgefuchster Psychotrick aus der Trainings-Trickkiste! Bei einem Freistoß aus 20 Metern Torentfernung läuft `{sp1}` schwungvoll an, stolpert plötzlich scheinbar ungeschickt auf alle viere, rappelt sich aber im selben Sekundenbruchteil wieder auf und sprintet durch die Lücke der hochspringenden Abwehrmauer! Die gesamte Mauer um `{sp2}` und `{sp3}` ist für einen Wimpernschlag völlig irritiert und blickt verdutzt auf den vermeintlichen Tollpatsch. Genau in dieser Sekunde chippt Freistoßschütze `{sp4}` den Ball mit feinstem Schnitt über die verdutzten Köpfe genau in den Lauf des durchgestarteten `{sp1}`! `{sp1}` nimmt das Leder direkt aus der Luft und nagelt das Ding an Torwart `{sp5}` vorbei in die Maschen! Die gegnerische Abwehrkette ist komplett bedient – sie wurden mit Ansage vorgeführt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_21',
  ),
  139 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>🌪️ DURCH DIE MITTE RASIERT! Ein Doppelpass und der Sprint durch die Abwehr-Schlucht!</strong> Schalten Sie sofort die Zeitlupe ein, so bricht man einen hochkarätigen Abwehrriegel in zwei Sekunden auf! 30 Meter vor dem Tor spielt `{sp1}` einen scharfen Pass auf Spielmacher `{sp2}`, der das Leder mit einer einzigen geschmeidigen Körperdrehung direkt klatschen lässt. `{sp1}` zündet aus der Tiefe den Turbo, stößt mit atemberaubender Beschleunigung durch die Lücke zwischen den verdutzten Innenverteidigern `{sp3}` und `{sp4}` hindurch und taucht frei vor dem Kasten auf! Schlussmann `{sp5}` kommt herausgestürzt, doch `{sp1}` schiebt das Spielgerät mit unverfrorener Abgezocktheit mit der Innenseite flach ins lange Eck! Innenverteidiger `{sp3}` und `{sp4}` blicken sich gegenseitig mit großen Augen an – sie wurden im eigenen Zentrum förmlich seziert!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_22',
  ),
  140 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🎅 DER PASS AUF DEN WEIHNACHTSMANN! Eine Werbebanden-Illusion narrt den Spielmacher!</strong> Reiben Sie sich die Augen, das ist Slapstick auf internationalem Top-Niveau! Im Mittelfeld führt `{sp1}` unbedrängt die Kugel, hebt kurz den Kopf und sieht aus dem Augenwinkel im Vollsprint eine auffällige Gestalt an der Seitenlinie vorbeiziehen. Ohne zu zögern schlägt `{sp1}` einen butterweichen Diagonalpass in den vermeintlichen Lauf – doch der Ball rollt meilenweit ins leere Seitenaus! Was war passiert? Auf der digitalen LED-Bande lief genau in diesem Moment eine animierte Werbefigur entlang, die `{sp1}` im peripheren Blickfeld für seinen heranstürmenden Außenverteidiger `{sp2}` gehalten hat! `{sp1}` schlägt peinlich berührt beide Hände vors Gesicht, während sich die gegnerische Bank um Trainer `{sp3}` vor Lachen kaum auf den Sitzen halten kann. Eine herrlich skurrile Szene!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_51',
  ),
  141 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>😱 DER TOR-TRUGSCHLUSS! Das halbe Stadion jubelt – doch der Ball liegt im Aus!</strong> Was für eine irre Achterbahnfahrt der Emotionen auf den Rängen! Nach einer scharfen Hereingabe von `{sp1}` kommt Torjäger `{sp2}` am langen Pfosten an den Ball und jagt das Spielgerät aus spitzem Winkel mit vollem Risiko auf den Kasten. Das Netz zappelt wild, der Ball schlägt an die Maschen, und auf der anderen Seite des Feldes reißt Torhüter `{sp3}` bereits frenetisch die Fäuste zum Torjubel in den Nachthimmel! Auch die eigenen Fans schreien die Erleichterung heraus – doch der Schiedsrichter zeigt unbeeindruckt auf Abstoß! Das Leder ist haarscharf am Pfosten vorbei nur ans Außennetz gerauscht und liegt friedlich im Toraus! Als `{sp3}` und `{sp2}` ihren peinlichen Irrtum bemerken, sinken beide wie ein nasser Sack zusammen, während die gegnerischen Fans in schallendes Gelächter ausbrechen!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_52',
  ),
  142 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🪄 DIE RABONA-TRAUMFLANKE! Mit gekreuzten Beinen zirkelt er die Kugel auf die Stirn!</strong> Reiben Sie sich die Augen, das ist fußballerische Zirkuskunst in Vollendung! An der rechten Sechzehnerkante tanzt `{sp1}` seinen Gegenspieler `{sp2}` aus, stoppt kurz ab – und anstatt mit dem schwachen Fuß zu flanken, schlägt `{sp1}` eine atemberaubende Rabona-Flanke, indem er den rechten Fuß hinter dem linken Standbein herumzieht! Das Leder segelt mit traumhaftem Effet punktgenau an den Fünfmeterraum, wo Mittelstürmer `{sp3}` heranrauscht und die Kugel mit einem wuchtigen Kopfball unhaltbar für Torwart `{sp4}` unter die Latte hämmert! Die Verteidiger `{sp2}` und `{sp5}` stehen mit offenem Mund daneben – ein Vorlagen-Kunstwerk, das man sich einrahmen muss!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_53',
  ),
  143 => 
  array (
    'aktion' => 'Karte_gelb',
    'nachricht' => '<strong>🟨 DIE RASENTRETER-SCHWALBE! Er tritt in den Rasen und fordert empört Elfmeter!</strong> Das grenzt ja schon an Realsatire, der Schiedsrichter lässt sich hier überhaupt nicht für dumm verkaufen! Bei einem Dribbling im Strafraum bleibt `{sp1}` ohne jede gegnerische Berührung mit der Fußspitze im Rasen hängen, stolpert über die eigenen Beine und segelt wie ein sterbender Schwan durch die Luft! Kaum auf dem Boden aufgeschlagen, springt `{sp1}` auf, reißt wild gestikulierend die Arme hoch und fordert lautstark einen Strafstoß. Innenverteidiger `{sp2}` lacht ihm schallend ins Gesicht, während der Unparteiische energisch herbeieilt, den Kopf schüttelt und `{sp1}` für diese dreiste Schauspieleinlage völlig zu Recht die Gelbe Karte unter die Nase hält!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_gelb_6',
  ),
  144 => 
  array (
    'aktion' => 'Karte_gelb',
    'nachricht' => '<strong>🤦 SCHWALBE GEGEN DEN SCHIEDSRICHTER! Er bricht nach einem Klopfer des Referees theatralisch zusammen!</strong> Um Himmels willen, das ist der absolute Gipfel der Theatralik und purer Fremdscham-Alarm! Nach einer hitzigen Spielunterbrechung klopft der Schiedsrichter `{sp1}` beruhigend mit der Hand auf die Schulter, um die Gemüter zu kühlen. Doch `{sp1}`, der den Referee im Rücken gar nicht gesehen hat, wähnt einen gegnerischen Schlag, wirft beide Arme theatralisch in die Luft und bricht mit lautem Aufschrei krümmend auf dem Rasen zusammen! Als er vorsichtig ein Auge öffnet und feststellt, dass nur der Unparteiische über ihm steht, ist das Gelächter auf den Rängen ohrenbetäubend. Der Schiedsrichter schaut den Möchtegern-Schauspieler fassungslos an und zückt kopfschüttelnd die Gelbe Karte wegen grober Unsportlichkeit!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_gelb_7',
  ),
  145 => 
  array (
    'aktion' => 'Karte_gelb',
    'nachricht' => '<strong>🌀 DER MENSCHLICHE KREISEL! Nach leichtem Kontakt rollt er zehn Meter über den Rasen!</strong> Reiben Sie sich die Augen, das ist oscarreife Schauspielkunst für die Geschichtsbücher! An der Außenlinie spitzelt `{sp1}` den Ball an Verteidiger `{sp2}` vorbei, der leicht das Bein stehen lässt. Es kommt zu einer minimalen Berührung am Schienbein – und was dann folgt, spottet jeder Beschreibung: `{sp1}` hebt theatralisch ab, landet auf dem Hosenboden und rollt wie ein menschlicher Kreisel einmal, zweimal, dreimal, viermal über den gesamten Rasen bis fast zur Auswechselbank! Mit schmerzverzerrtem Gesicht hält er sich das Bein, während `{sp2}` und die gegnerische Bank vor Wut kochen. Der Schiedsrichter eilt herbei, fordert `{sp1}` mit einer unmissverständlichen Geste auf, sofort aufzustehen, und zeigt ihm unter tosendem Gelächter der Fans die Gelbe Karte wegen übertriebener Theatralik!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_gelb_8',
  ),
  146 => 
  array (
    'aktion' => 'Karte_gelb',
    'nachricht' => '<strong>⏱️ MIT DREI SEKUNDEN VERSPÄTUNG! Er läuft aufs leere Tor zu – und lässt sich grundlos fallen!</strong> Man fasst es einfach nicht, warum schießt er denn nicht einfach ein?! Nach einem feinen Steilpass umkurvt `{sp1}` den herausstürzenden Torwart `{sp2}` und hat das völlig verwaiste Tor vor sich. Doch anstatt das Spielgerät locker über die Linie zu schieben, wartet `{sp1}` zwei Schritte ab, spürt den Lufthauch des Keepers hinter sich und lässt sich mit grotesker Verzögerung der Schwerkraft folgend auf den Bauch fallen! Der Ball trudelt harmlos ins Toraus. Die gegnerischen Verteidiger `{sp3}` und `{sp4}` stürmen wutentbrannt auf `{sp1}` zu, während der Schiedsrichter sofort auf Schwalbe entscheidet und `{sp1}` mit Gelb verwarnt. So eine kläglich verschenkte Großchance hat Seltenheitswert!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_gelb_9',
  ),
  147 => 
  array (
    'aktion' => 'Zweikampf',
    'nachricht' => '<strong>💥 DREI MANN LIEGEN IM SECHZEHNER! Im Fünf-Sekunden-Takt fliegen die Angreifer – Schiri lässt laufen!</strong> Totales Chaos im Sechzehner, so etwas haben Sie noch nicht erlebt! Zuerst dringt `{sp1}` in die Box ein und wird von Innenverteidiger `{sp2}` mit einer rustikalen Grätsche gelegt. Der Ball prallt zu `{sp3}`, der sofort nachsetzen will, aber von `{sp4}` mit vollem Körpereinsatz zu Boden gerempelt wird! Die Kugel rollt weiter zu `{sp5}`, der ausholt – und von `{sp6}` im letzten Moment abgeräumt wird! Innerhalb von fünf Sekunden liegen drei Angreifer am Fünfmeterraum auf dem Rasen und flehen den Schiedsrichter um einen Elfmeter an! Doch die Pfeife des Unparteiischen bleibt stumm – mit weit ausgebreiteten Armen winkt er energisch weiter: Alles Ball gespielt! Das Stadion kocht vor Wut, während die Verteidiger das Leder panisch aus der Gefahrenzone bolzen!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_zweikampf_8',
  ),
  148 => 
  array (
    'aktion' => 'Karte_rot',
    'nachricht' => '<strong>🥋 KUNG-FU-TRITT AUF DIE BRUST! Mit offener Sohle rammt er dem Gegner die Stollen ins Herz!</strong> Um Himmels willen, das hat mit Fußball überhaupt nichts mehr zu tun – das ist reine Kampfsport-Brutalität! Bei einem hoch herabfallenden Ball im Mittelfeld springt `{sp1}` mit voller Wucht und gestrecktem Bein ab. Doch statt des Leders trifft er mit den offenen Eisenstollen mit brachialer Wucht die blanke Brust von `{sp2}`! `{sp2}` sackt vornüber zusammen, krümmt sich vor unerträglichen Schmerzen und ringt nach Luft, während Spieler beider Mannschaften geschockt die Hände über dem Kopf zusammenschlagen. Schiedsrichter und Sanitäter rennen im Vollsprint herbei! Es gibt keine zwei Meinungen: Der Unparteiische greift ohne zu zögern in die Gesäßtasche und zückt die knallrote Karte! `{sp1}` wird unter ohrenbetäubendem Pfeifkonzert in die Katakomben geschickt, während `{sp2}` minutenlang behandelt werden muss!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_rot_9',
  ),
  149 => 
  array (
    'aktion' => 'Karte_rot',
    'nachricht' => '<strong>🩸 HIGH-KICK AN DEN HINTERKOPF! Stollen-Treffer auf Kopfhöhe – glatt Rot!</strong> Ach du meine Güte, was reitet ihn denn da?! An der Seitenlinie fliegt eine weite Flanke herein, `{sp1}` hat nur Augen für den Ball und will die Kugel mit einem artistischen Karate-Sprung auf Kopfhöhe stoppen. Doch er übersieht völlig den heranstürmenden `{sp2}`, der mit dem Kopf zum Ball will – und `{sp1}` trifft `{sp2}` mit der vollen Breitseite der Stollen am Hinterkopf! `{sp2}` geht wie vom Blitz getroffen zu Boden, am Kopf öffnet sich sofort eine blutende Platzwunde! `{sp1}` realisiert sofort, was er angerichtet hat, schlägt fassungslos die Hände vor das Gesicht und eilt entschuldigend herbei. Doch Schiedsrichter und Linienrichter kennen bei so gefährlichem Spiel kein Pardon: Glatt Rot für `{sp1}`! Die Mannschaft muss die restliche Spielzeit in Unterzahl bestreiten, während `{sp2}` an der Seitenlinie mit einem dicken Turban-Verband verarztet wird!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_rot_10',
  ),
  150 => 
  array (
    'aktion' => 'Elfmeter_Tor',
    'nachricht' => '<strong>💥 BRUTALER ZUSAMMENPRALL! Der Keeper fliegt mit vollem Knie-Einsatz in den Stürmer!</strong> Schrecksekunde im Sechzehner, halten Sie den Atem an! Bei einem weiten Schlag in den Rücken der Abwehr stürmt Torhüter `{sp1}` wie eine Naturgewalt 15 Meter aus seinem Kasten, hebt hoch in die Luft ab und faustet die Kugel resolut aus der Gefahrenzone. Doch im gleichen Moment kracht er mit angezogenem Knie ungebremst in den heransprintenden Stürmer `{sp2}` hinein! Der Einschlag ist brutal: `{sp2}` wird regelrecht wegkatapultiert und bleibt benommen im Gras liegen! Die Ersatzbank fordert lautstark Elfmeter und Rot für den Keeper, doch die Pfeife des Schiedsrichters ertönt mit Stürmerfoul gegen `{sp2}`! Fassungslose Blicke bei den Angreifern, wilde Proteste gegen den Unparteiischen – während die Betreuer aufs Feld eilen, um die Gehirnerschütterung bei `{sp2}` zu überprüfen!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_elfmeter_tor_6',
  ),
  151 => 
  array (
    'aktion' => 'Karte_rot',
    'nachricht' => '<strong>💔 SCHOCKSTARRE IM STADION! Eine unglückliche Bewegung führt zum Knochenbruch – Tränen beim Star!</strong> Schalten Sie die Bilder weg, das hält man kaum aus – pure Bestürzung und Totenstille auf den Rängen! `{sp1}` setzt an der Außenlinie zu einer feinen Körpertäuschung an, zieht den Ball mit der Sohle zurück, verliert für einen Sekundenbruchteil die Balance und tritt beim Absetzen mit vollem Körpergewicht voll auf das durchgestreckte Bein des herangrätschenden `{sp2}`! Es gibt ein dumpfes Knacken, das Bein biegt sich unnatürlich durch – eine schwere Fraktur! Als `{sp1}` nach unten blickt, bricht er sofort weinend zusammen, kniet fassungslos neben seinem Gegenspieler und schlägt beide Hände vors Gesicht. Betreuer und Notärzte sprinten mit der Trage auf den Platz. Der Schiedsrichter hat trotz der offensichtlichen Absichtslosigkeit keine andere Wahl und zeigt unter Tränen des Verursachers die Rote Karte. Ein zutiefst tragischer Schockmoment, bei dem das sportliche Geschehen komplett zur Nebensache wird!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_rot_11',
  ),
  152 => 
  array (
    'aktion' => 'Karte_rot',
    'nachricht' => '<strong>🟥 PURER VORSATZ! Er tritt dem Gegenspieler mit Anlauf das Knie durch – Skandal-Rot!</strong> Das ist ein unfassbarer Skandal, dafür gibt es absolut keine Entschuldigung! Schon das ganze Spiel über liefern sich `{sp1}` und `{sp2}` giftige Wortgefechte und versteckte Tritte. Doch jetzt brennen bei `{sp1}` alle Sicherungen durch: An der Mittellinie spielt `{sp2}` den Ball ab – und zwei Sekunden später springt `{sp1}` mit gestrecktem Bein und beiden Stollen voraus mit voller Absicht auf Kniehöhe in `{sp2}` hinein! Der Getroffene schreit vor Schmerz auf und wälzt sich auf dem Boden, während `{sp1}` noch über ihm steht und ihm wutentbrannt Verwünschungen an den Kopf wirft! Es kommt zur sofortigen Rudelbildung, `{sp3}` und `{sp4}` gehen aufeinander los, Betreuer müssen schlichten. Der Schiedsrichter zückt ohne eine Sekunde zu zögern die Rote Karte! Ein bösartiges Frustfoul, das wochenlange Sperren nach sich ziehen wird!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_rot_12',
  ),
  153 => 
  array (
    'aktion' => 'Zweikampf',
    'nachricht' => '<strong>🛡️ DIE RETTUNGSTAT DES JAHRHUNDERTS! Im Vollsprint kratzt er die Kugel von der Torlinie!</strong> Nein, das gibt es doch einfach nicht! Der Torschrei liegt den Fans bereits auf den Lippen! Nach einem Missverständnis in der Hintermannschaft spitzelt Stürmer `{sp1}` den Ball am herausstürzenden Keeper `{sp2}` vorbei. Die Kugel kullert unaufhaltsam in Richtung des völlig verwaisten Tores, ganz gemächlich, Zentimeter für Zentimeter. Der Treffer scheint unausweichlich – doch da kommt Innenverteidiger `{sp3}` mit 34 km/h aus dem Nichts herbeigesprintet, wirft sich im Vollsprint mit einer halsbrecherischen Fluggrätsche nach vorne und kratzt die Kugel exakt einen Millimeter vor der weißen Linie mit der ausgestreckten Fußspitze an die Latte und ins Toraus! `{sp3}` prallt mit vollem Schwung ins Tornetz, während `{sp1}` die Hände an den Kopf schlägt und fassungslos in den Himmel starrt! Was für ein heroischer Abwehr-Einsatz, das war ein sicheres Gegentor!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_zweikampf_9',
  ),
  154 => 
  array (
    'aktion' => 'Torschuss_gehalten',
    'nachricht' => '<strong>🦸 MIT DEM KOPF VORAN! Er wirft sich fliegend auf die Torlinie und köpft den Ball über die Latte!</strong> Reiben Sie sich die Augen, das ist die reinste Selbstaufgabe für das eigene Team! Nach einem Eckball faustet Torwart `{sp1}` die Kugel unglücklich vor die Füße von `{sp2}`, der aus sieben Metern volley abzieht. Der Ball schlägt flach im langen Eck ein – denken alle! Doch Abwehrhüne `{sp3}` wirft sich wie eine menschliche Wand horizontal durch die Luft, taucht mit dem Kopf voraus auf die Torlinie ab und köpft das Geschoss mit vollem Körpereinsatz über die eigene Querlatte! `{sp3}` schlägt hart auf dem Rasen auf, wird aber sofort von seinen Mitspielern `{sp4}` und `{sp5}` euphorisch umarmt und auf die Beine gezogen. Ein schier unglaublicher Reflex eines Feldspielers, der seiner Mannschaft hier den Spielstand rettet!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_torschuss_gehalten_2',
  ),
  155 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>⏱️ 11 MILLIMETER VOR DER LINIE! Die Uhr vibriert nicht – Torlinientechnik rettet um Haaresbreite!</strong> Halten Sie den Atem an, dramatischer kann ein Fußballspiel nicht sein! Ein Querschläger der Abwehr senkt sich gefährlich über den eigenen Torwart `{sp1}` hinweg in Richtung Gehäuse. `{sp1}` hechtet vergeblich hinterher, der Ball tickt auf den Rasen und rollt über die Torlinie. Im allerletzten Bruchteil einer Sekunde hechtet Verteidiger `{sp2}` heran und schlägt die Kugel mit einer Verzweiflungstat per Scherenschlag weg! Die gegnerischen Stürmer jubeln bereits und fordern Tor, der Schiedsrichter schaut sofort wie gebannt auf seine Smartwatch am Handgelenk. Doch die Uhr bleibt stumm! Die hochauflösende 3D-Animation der Torlinientechnik wird auf den Stadionleinwänden eingeblendet: Exakt 11,2 Millimeter des Leder-Umfangs waren noch über der Torlinie! KEIN TOR! Das gesamte Stadion tobt vor Erleichterung, während der gegnerische Trainer die Hände fassungslos vor das Gesicht schlägt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_24',
  ),
  156 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>⚽ DER KEEPER TRIFFT IN DER 95. MINUTE! Nach Ecke steigt der Torhüter am höchsten und köpft ein!</strong> Völlige Ekstase, das Stadion explodiert, das ist die pure Magie des Fußballs! 95. Minute, letzter Eckball der Partie – und Torwart `{sp1}` stürmt mit nach vorne in den gegnerischen Strafraum, alles oder nichts! Die Flanke von `{sp2}` segelt mit traumhafter Flugkurve an den Fünfmeterraum. `{sp1}` löst sich clever im Rücken der verdutzten Verteidiger `{sp3}` und `{sp4}`, schraubt sich wie ein gelernter Weltklasse-Mittelstürmer zwei Meter in die Luft und wuchtet die Kugel mit der Stirn unhaltbar ins lange Eck! Der Ball zappelt im Netz! Niemand hält es mehr auf den Sitzen, die gesamte Ersatzbank stürmt auf den Rasen, Mitspieler begraben ihren überglücklichen Keeper unter einer riesigen Jubeltraube! Ein Jahrhundert-Moment!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_54',
  ),
  157 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>🪄 MIT DER HACKE AUS DER LUFT! Der Torhüter trifft per Akrobatik-Traumtor zum Ausgleich!</strong> Reiben Sie sich die Augen, kneifen Sie sich, schalten Sie sofort die Wiederholung ein! Das ist das vielleicht spektakulärste Torhüter-Tor aller Zeiten! Tief in der Nachspielzeit bringt `{sp1}` einen letzten Verzweiflungs-Freistoß aus dem Halbfeld in den Sechzehner. Torhüter `{sp2}` ist mit nach vorne geeilt, steht mit dem Rücken zum Kasten, hechtet horizontal in die Luft und trifft den Ball im vollen Flug mit der rechten Hacke! Das Spielgerät zischt im Bogen über den geschockten gegnerischen Keeper `{sp3}` hinweg und schlägt genau im Winkel ein! Absolute Fassungslosigkeit bei den Verteidigern `{sp4}` und `{sp5}`, während `{sp2}` mit ausgebreiteten Armen zur Eckfahne sprintet und den gesamten Auswärtsblock in kollektiven Freudentaumel versetzt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_23',
  ),
  158 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>🚲 FALLRÜCKZIEHER DES TORWARTS IN DER 96.! Die Sensation des Jahrhunderts – der Keeper per Fallrückzieher!</strong> Halten Sie den Atem an, schreien Sie es heraus – das gibt es im Weltfußball nur alle hundert Jahre! 96. Minute, die allerletzte Aktion des Spiels. Die gegnerische Abwehr köpft eine Ecke zunächst aus der Box, die Kugel steigt 15 Meter vor dem Tor hoch in die Luft. Und wer steht da mutterseelenallein? Torwart `{sp1}`! `{sp1}` blickt kurz nach oben, wirft beide Beine in den Himmel und zieht mit perfektem Timing einen Bilderbuch-Fallrückzieher ab! Der Ball schlägt wie ein Strich im oberen Knick ein, Torhüter `{sp2}` kann nur noch hinterherstarren! Tor des Jahres, Tor des Jahrzehnts! `{sp1}` tanzt an der Eckfahne einen unnachahmlichen Freudentanz, während Trainer und Betreuer weinend vor Glück auf den Platz rennen!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_25',
  ),
  159 => 
  array (
    'aktion' => 'Elfmeter_Tor',
    'nachricht' => '<strong>💣 130 KM/H IN DEN GIEBEL! Der Torhüter tritt zum Elfmeter an und zertrümmert das Lattenkreuz!</strong> Das nennt man Nerven aus Stahl und brutales Selbstvertrauen! In einer nervenaufreibenden Drucksituation schnappt sich überraschend Torwart `{sp1}` das Leder, legt es mit stoischer Ruhe auf den Elfmeterpunkt und geht sechs Schritte zurück. Der gegnerische Keeper `{sp2}` versucht ihn auf der Linie mit wildem Hampeln zu verunsichern – doch `{sp1}` läuft an und zimmert das Spielgerät mit brachialen 130 km/h ansatzlos in den linken oberen Winkel! Das Lattenkreuz vibriert noch sekundenlang nach, `{sp2}` zuckt nicht einmal mit der Wimper, so ein Strahl war das! `{sp1}` dreht sich lässig um, klatscht in die Handschuhe und signalisiert seiner Bank mit einem kalten Nicken: So wird ein Elfmeter verwandelt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_elfmeter_tor_7',
  ),
  160 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>🤯 HINTERKOPF-LOB ZUM AUSGLEICH! Der Keeper verlängert im Fallen mit dem Rücken zum Tor!</strong> Was für ein Herzschlag-Finale, was für ein unglaublicher Dusel! In der 94. Minute schlägt `{sp1}` den letzten Freistoß hoch und weit an den Fünfmeterraum. Im allgemeinen Gewühl fliegt auch Torhüter `{sp2}` mit vollem Risiko in den Pulk. Er wird leicht geschubst, dreht sich im Fallen mit dem Rücken zum Kasten weg – und trifft den Ball genau mit dem Hinterkopf! Die Kugel nimmt eine bizarre Flugkurve, segelt über die ausgestreckten Hände des herauseilenden Torwarts `{sp3}` hinweg und plumpst direkt unter die Querlatte ins Netz! Schiedsrichter `{sp4}` pfeift das Spiel gar nicht mehr an, das Tor zählt! Spieler und Trainer liegen sich fassungslos in den Armen, während der gegnerische Anhang wie versteinert auf die Anzeigetafel blickt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_26',
  ),
  161 => 
  array (
    'aktion' => 'Karte_rot',
    'nachricht' => '<strong>🟥 NOTBREMSE IM SECHZEHNER! Glatt Rot für den Abwehrchef und Strafstoß!</strong> Dramatische Szenen im Strafraum, das ist der absolute Albtraum für jede Defensive! Ein brillanter Steilpass hebelt die gesamte Abwehrkette aus, `{sp1}` startet im perfekten Moment durch und steuert mutterseelenallein auf den Kasten zu. Innenverteidiger `{sp2}` setzt im Verzweiflungssprint zur Grätsche von hinten an – und trifft `{sp1}` voll an den Beinen, ohne auch nur den Hauch einer Chance auf den Ball zu haben! `{sp1}` hebt ab und schlägt hart auf dem Rasen auf. Der Schiedsrichter zögert keine Millisekunde: Pfiff, Elfmeter und die Rote Karte für `{sp2}` wegen Notbremse! `{sp2}` vergräbt das Gesicht im Trikot und schleicht vom Platz, während `{sp1}` selbst antritt und die Kugel eiskalt flach im rechten Eck versenkt! Frühe Führung und Überzahl!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_rot_13',
  ),
  162 => 
  array (
    'aktion' => 'Freistoss_Tor',
    'nachricht' => '<strong>🧠 UNTER DER MAUER DURCH! Freistoß-Schläue par excellence narrt Torwart und Abwehr!</strong> Was für eine fußballerische Abgebrühtheit in numerischer Unterzahl, da zieht man den Hut! 20 Meter vor dem Gehäuse legt sich Freistoß-Spezialist `{sp1}` den Ball zurecht. Die gegnerische Sechs-Mann-Mauer um `{sp2}` und `{sp3}` stellt sich kompakt auf und rechnet fest mit einem gefühlvollen Schlenzer über die Köpfe. `{sp1}` läuft an – die gesamte Mauer springt geschlossen zwei Meter hoch in die Luft – doch `{sp1}` schiebt das Leder mit feinstem Schnitt flach unten durch das geöffnete Scheunentor! Der Ball zischt über den Rasen und schlägt haargenau neben dem rechten Pfosten ein! Torwart `{sp4}` steht völlig auf dem falschen Fuß, kann nur noch wie versteinert hinterherschauen und winkt frustriert ab! Ein Geniestreich, der das Spiel komplett auf den Kopf stellt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_freistoss_tor_5',
  ),
  163 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🎯 DIE KOPFBALL-BOGENLAMPE! Mit Wucht und Köpfchen dreht er das Spiel noch vor der Pause!</strong> Das ist pure Weltklasse und körperliche Dominanz im Fünfmeterraum! Eine butterweiche Flanke von `{sp1}` aus dem Halbfeld segelt an den zweiten Pfosten. Stürmerstar `{sp2}` behauptet sich im wuchtigen Luftzweikampf gegen Abwehrmann `{sp3}`, schraubt sich mit unbändigem Willen nach oben und trifft den Ball im Rückwärtsspringen mit einer Mischung aus Stirn und Schulter. Die Kugel steigt als tückische Bogenlampe hoch in den Nachthimmel, überquert Torhüter `{sp4}` zentimetergenau und senkt sich am langen Innenpfosten ins Netz! `{sp4}` streckt sich vergeblich und landet unsanft auf dem Hosenboden. Was für eine Willensleistung von `{sp2}`, der das Spiel in Unterzahl im Alleingang dreht!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_55',
  ),
  164 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>😱 KATASTROPHALER FEHLPASS! Der Spielmacher schenkt den Ball her – Eiskalter Konter zum Ausgleich!</strong> Das darf einem Akteur dieser Güteklasse im Leben nicht passieren, was für ein folgenschwerer Blackout! In der 85. Minute hat `{ma1}` das Geschehen scheinbar sicher im Griff, `{sp1}` will das Spiel aus dem Zentrum heraus mit einem lässigen Querpass verlagern. Doch er übersieht den lauernden `{sp2}`, der gedankenschnell dazwischenspritzt und den Ball abfängt! Mit zwei schnellen Schritten schickt `{sp2}` seinen Goalgetter `{sp3}` auf die Reise. `{sp3}` zieht auf und davon, dringt halblinks in den Strafraum ein und schiebt das Leder mit dem schwächeren linken Fuß maßgenau am herausstürzenden Keeper `{sp4}` vorbei an den fernen Innenpfosten – TOR! 2:2! Die gegnerischen Fans toben, während `{sp1}` fassungslos die Hände an den Kopf presst!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_56',
  ),
  165 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>💥 HATTRICK IN DER 91. MINUTE! Innenverteidiger patzt kapital – Stürmer nutzt den Fehler zum Sieg!</strong> Das Drehbuch für dieses Spiel hätte kein Hollywood-Autor dramatischer schreiben können! Wir schreiben die 91. Minute: Ein harmlos geschlagener Befreiungsschlag segelt an die Strafraumgrenze. Innenverteidiger `{sp1}` will den Ball abschirmen, vertändelt die Kugel aber mit einem unglücklichen Querschläger an den lauernden `{sp2}`! `{sp2}` schnappt sich das Geschenk, ist frei durch gegen Torhüter `{sp3}`, behält vor der tosenden Fankurve die Nerven wie aus flüssigem Stickstoff und schiebt das Leder flach unter dem Körper des Keepers hindurch ins Netz! DREI ZU ZWEI! Der Hattrick ist perfekt! `{sp2}` rutscht auf den Knien zur Eckfahne, reißt sich das Trikot vom Leib, das gesamte Stadion versinkt in einem Tollhaus der Glückseligkeit!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_24',
  ),
  166 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>🪄 MIT EISKALTER ELEGANZ! Aus dem Stand narrt er zwei Verteidiger und schlenzt in den Giebel!</strong> Meine Damen und Herren, erheben Sie sich von Ihren Plätzen – das ist Fußballästhetik in Reinkultur! An der rechten Sechzehnerkante stoppt `{sp1}` den Ball fast bis zum kompletten Stillstand ab. Die Verteidiger `{sp2}` und `{sp3}` trauen sich kaum anzugreifen, während `{sp1}` nur mit einer winzigen Hüftbewegung und einem lockeren Sohlenzieher beide Abwehrspieler ins Leere grätschen lässt! Mit einer ansatzlosen Bewegung legt er sich die Kugel auf seinen starken linken Fuß und zirkelt das Leder mit traumhafter Flugkurve über den hechtenden Torhüter `{sp4}` hinweg genau in den linken oberen Torwinkel! Die Kugel schlägt am Innennetz ein, der Pfosten singt – `{sp1}` zuckt nur lässig mit den Schultern, während die Tribüne vor Begeisterung tobt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_25',
  ),
  167 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🎯 DER DREI-BEINE-STECKPASS! Mit dem Außenrist seziert er die komplette gegnerische Kette!</strong> Schalten Sie die Lupe ein, wo hat er denn diese Lücke gesehen?! Auf dem Flügel wird `{sp1}` von `{sp2}` und `{sp3}` gedoppelt, jeder im Stadion rechnet mit einer Rückgabe. Doch `{sp1}` verzögert um einen halben Schritt, hebt kurz den Kopf und chippt den Ball mit dem linken Außenrist mit unglaublicher Präzision durch die Beine von `{sp2}` hindurch millimetergenau in die Schnittstelle! Die gesamte Abwehrkette von `{ma2}` ist schlagartig paralysiert. `{sp4}` startet perfekt durch, nimmt die Kugel im vollen Lauf mit und schiebt trocken ins kurze Eck ein! Ein Assist der absoluten Extraklasse, vorbereitet mit der Leichtigkeit eines Straßensoldaten!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_57',
  ),
  168 => 
  array (
    'aktion' => 'Karte_rot',
    'nachricht' => '<strong>💥 KOPFSTOSS MIT VOLLER WUCHT! Nach Provokation brennen beim Superstar alle Sicherungen durch!</strong> Ein unfassbarer Eklat auf dem Rasen, der das gesamte Stadion in Schockstarre versetzt! Abseits des Balles liefern sich `{sp1}` und `{sp2}` seit Minuten giftige Wortgefechte. Plötzlich dreht sich `{sp1}` um, murmelt etwas – und `{sp2}` antwortet mit einer offensichtlich tief verletzenden Beleidigung. `{sp1}` bleibt stehen, dreht sich langsam um, fixiert seinen Widersacher mit eiskaltem Blick, nimmt zwei Schritte Anlauf und rammt `{sp2}` seinen Kopf mit voller Wucht frontal gegen das Brustbein! `{sp2}` fällt wie ein gefällter Baum rücklings zu Boden und krümmt sich vor Schmerz! Schiedsrichter und Assistenten beraten sich kurz an der Linie. Dann das unmissverständliche Urteil: Glatt Rot für `{sp1}`! Der Superstar verlässt mit gesenktem Kopf und finsterer Miene das Feld, während die gegnerische Bank vor Wut tobt! Ein Jahrhundert-Skandal!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_rot_14',
  ),
  169 => 
  array (
    'aktion' => 'Karte_gelb',
    'nachricht' => '<strong>🚑 NOTARZT AUFS FELD! Der Stürmer trifft den herausstürzenden Torwart voll am Kopf!</strong> Entsetzte Gesichter auf den Rängen, sofort wird das Spiel unterbrochen! Nach einer scharfen Hereingabe taucht Torwart `{sp1}` mutig am Fünfmeterraum ab, um den Ball vor dem einschussbereiten `{sp2}` unter sich zu begraben. Doch `{sp2}` zieht im vollen Tempo nicht rechtzeitig zurück und trifft den Kopf des Keepers mit den Stollen! Der Aufprall ist verheerend: `{sp1}` bleibt völlig regungslos auf dem Bauch liegen! Schiedsrichter `{sp3}` winkt panisch die Sanitäter und den Mannschaftsarzt auf den Rasen. Minutenlang wird `{sp1}` behandelt, das Stadion hält kollektiv den Atem an. Mit einer Halskrause und unter aufmunterndem Beifall aller Fans wird der Keeper auf der Trage vom Platz getragen. Der Ersatztorwart muss kalt ins Spiel, während `{sp2}` für den überharten Einsatz Gelb sieht.',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_gelb_10',
  ),
  170 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>⚠️ FAIRPLAY-SKANDAL! Der Torwart liegt verletzt am Boden – doch der Stürmer schiebt ins leere Tor ein!</strong> Was für eine hochgradig explosive und unsportliche Szene, die Gemüter kochen komplett über! Weit vor seinem Sechzehner klärt Torwart `{sp1}` den Ball per Grätsche gegen `{sp2}`, verdreht sich dabei unglücklich das Knie und bleibt mit schmerzverzerrtem Schrei 20 Meter vor dem Tor liegen. Der Ball prallt zu Angreifer `{sp3}`. Jeder erwartet, dass `{sp3}` den Ball ins Aus spielt – doch er blickt kurz zum liegenden Keeper, ignoriert alle Rufe und schiebt das Leder seelenruhig aus 25 Metern ins völlig verwaiste Tor! TOOOOR?! Ein gellendes Pfeifkonzert bricht los, Innenverteidiger `{sp4}` und `{sp5}` stürmen wie Furien auf `{sp3}` zu, packen ihn am Kragen – eine massive Rudelbildung eskaliert an der Mittellinie! Der Schiedsrichter hat keine Wahl: Da er vor dem Schuss nicht gepfiffen hatte, MUSS der Treffer nach den Regeln zählen! Die Bank kocht vor Wut über diesen eklatanten Bruch des Fairplay-Gedankens!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_27',
  ),
  171 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🙈 AUS 50 ZENTIMETERN VORBEI! Er muss nur den Fuß hinhalten – und schiebt mit links am leeren Tor vorbei!</strong> Schlagen Sie sofort die Hände vors Gesicht, das wandert direkt in den weltweiten Jahresrückblick der peinlichsten Fehlschüsse aller Zeiten! Nach einem herrlichen Schnittstellenpass umkurvt `{sp1}` mit dem rechten Außenrist geschmeidig den herausstürzenden Torwart `{sp2}`. Das Tor ist gähnend leer, die gesamte Abwehr von `{ma2}` geschlagen, der Ball liegt exakt 50 Zentimeter vor der Torlinie! `{sp1}` will die Kugel mit der linken Innenseite lässig ins verwaiste Netz streicheln – doch er trifft das Leder unsauber mit der Hacke, der Ball rollt parallel zur Linie und kullert haarscharf am rechten Torpfosten vorbei ins Toraus! `{sp1}` sinkt fassungslos auf die Knie und vergräbt sein Gesicht im Rasen, während die Zuschauer auf den Rängen vor Entsetzen aufschreien!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_58',
  ),
  172 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🤦 MIT DEM STANDBEIN HÄNGENGEBLIEBEN! Vor dem leeren Tor macht er den Bauchklatscher!</strong> Nein, nein, nein, wie kann man den denn nicht machen?! Ein butterweicher Querpass von `{sp1}` hebelt Torwart `{sp2}` komplett aus und landet maßgeschneidert auf dem Fünfmeterpunkt bei `{sp3}`. `{sp3}` holt mit dem rechten Vollspann zum sicheren Einschuss aus – doch im entscheidenden Moment bleibt er mit den Stollen seines linken Standbeins im seifigen Rasen hängen! `{sp3}` verliert das Gleichgewicht, segelt wie eine gefällte Eiche der Länge nach auf den Bauch und wischt den Ball im Fallen mit dem rechten Schienbein unglücklich an die Querlatte! Die Kugel springt ins Feld zurück, wo Innenverteidiger `{sp4}` die Situation mit einem Befreiungsschlag bereinigt. Der Trainer an der Seitenlinie tobt vor Wut und schleudert seine Trinkflasche auf den Boden!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_59',
  ),
  173 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>🚀 AUS DREI METERN IN DEN OBERRANG! Völlig frei vor dem leeren Tor jagt er die Kugel in die Wolken!</strong> Man reibt sich verwundert die Augen, so etwas sieht man sonst nur auf dem Bolzplatz! Perfekt freigespielt steht Stürmer `{sp1}` drei Meter mutterseelenallein vor dem leeren Kasten. Kein Gegenspieler weit und breit, Torhüter `{sp2}` liegt geschlagen im Fünfmeterraum. Eigentlich reicht ein lockerer Schieber mit der Innenseite – doch `{sp1}` will es zu schön machen, zimmert mit vollem Risiko und dem rechten Vollspann drauf, gerät dabei aber in extreme Rücklage! Das Leder hebt explosionsartig ab, segelt meterweit über das verwaiste Tor und landet irgendwo in der 20. Reihe des Oberrangs! Die Fans hinter dem Tor halten sich schockiert die Köpfe, während `{sp1}` fassungslos auf seine Schuhe blickt, als hätte er zwei linke Stiefel an!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_28',
  ),
  174 => 
  array (
    'aktion' => 'Torschuss_Pfosten',
    'nachricht' => '<strong>🥱 DIE STRAFE FÜR PURE ARROGANZ! Mit dem Außenrist will er zaubern – und trifft nur Aluminium!</strong> Das ist die gerechte Quittung für absolute Überheblichkeit, dafür gibt es in der Kabine mit Sicherheit gewaltigen Donner! `{sp1}` luchst dem gegnerischen Keeper `{sp2}` das Leder an der Sechzehnerkante ab und spaziert völlig unbedrängt auf die leere Torlinie zu. Anstatt den Ball einfach humorlos mit der rechten Spitze über die Linie zu drücken, will `{sp1}` den Treffer zelebrieren und schnippelt die Kugel mit dem rechten Außenrist ganz lässig in Richtung langes Eck. Doch der Effet ist zu stark! Der Ball streift den Außenpfosten und springt ins Toraus! Die mitgereisten Fans toben vor Wut über diesen leichtfertig verschenkten Treffer, während Innenverteidiger `{sp3}` herbeieilt und `{sp1}` lautstark die Meinung geigt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_torschuss_pfosten_5',
  ),
  175 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>💥 DOPPEL-ALUMINIUM AUS ZWEI METERN! Er scheitert mit der schwachen linken Klebe!</strong> Unfassbare Szenen, der Fußballgott meint es heute überhaupt nicht gut mit ihnen! Zunächst hämmert `{sp1}` das Leder mit einem satten 120-km/h-Schuss aus 16 Metern mit dem rechten Fuß an den rechten Innenpfosten. Der Ball prallt quer durch den Torraum, rollt genau vor die Füße von `{sp2}`, der zwei Meter vor der Linie nur einschieben muss! Doch die Kugel kommt auf seinen schwächeren linken Fuß – `{sp2}` trifft das Spielgerät unkoordiniert mit dem Schienbein! Die Kugel trudelt im Schneckentempo an den linken Pfosten, prallt wieder ab und trudelt genau in die Arme des hechtenden Keepers `{sp3}`! Das gesamte Stadion kocht vor Entsetzen, eine doppelte Großchance kläglich vergeben!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_29',
  ),
  176 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🧠 DER DUMMY DES JAHRHUNDERTS! Ohne den Ball zu berühren, hebelt er die gesamte Abwehr aus!</strong> Halten Sie den Atem an, das ist fußballerischer IQ auf allerhöchstem Weltklasse-Niveau! Nach einem kurz ausgeführten Eckball passt `{sp1}` die Kugel flach und scharf an die Strafraumgrenze. Die gesamte Hintermannschaft von `{ma2}` orientiert sich auf Regisseur `{sp2}`. Der tut so, als wolle er die Kugel mit der rechten Innenseite kontrollieren, öffnet aber im letzten Sekundenbruchteil die Beine und lässt das Leder einfach durch die Hosenträger hindurchrollen! Die Verteidiger `{sp3}` und `{sp4}` fallen kollektiv auf diese geniale Körpertäuschung herein und hechten ins Leere. Im Rücken aller Verteidiger rauscht `{sp5}` unbedrängt heran, nimmt Maß und nagelt das Spielgerät mit dem rechten Vollspann aus 18 Metern wie einen Strich in den linken Torwinkel! Torwart `{sp6}` schaut nur wie angewurzelt hinterher – was für einstudierter Geniestreich!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_60',
  ),
  177 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>⛸️ AUF SCHMIERSEIFE GESCHICKT! Er lässt den Abwehrmann ins Toraus rutschen und schlenzt ein!</strong> Meine Güte, schicken Sie dem Verteidiger bitte eine Ansichtskarte aus dem Strafraum! Mit atemberaubendem Antritt zieht `{sp1}` über die linke Außenbahn in die Box. Innenverteidiger `{sp2}` setzt im Vollsprint zu einer riskanten Monster-Grätsche an, um die Situation zu bereinigen. Doch `{sp1}` verzögert meisterhaft, stoppt aus vollem Lauf auf dem linken Standbein ab und zieht die Kugel mit dem rechten Innenrist blitzschnell nach innen! `{sp2}` rutscht wie auf nasser Schmierseife fünf Meter weit am Geschehen vorbei bis über die Torauslinie! Seelenruhig hebt `{sp1}` den Kopf, fixiert das lange Eck und schlenzt den Ball mit der rechten Innenseite mit perfektem Effet um Keeper `{sp3}` herum halbhoch ins Netz! Ein Treffer für die Galerie!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_26',
  ),
  178 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🥋 DIE TAEKWONDO-HACKE AUS DER LUFT! Mit dem Rücken zum Kasten trifft er per Hacken-Volley!</strong> Reiben Sie sich die Augen, das spottet jeder herkömmlichen Ballphysik! Eine scharfe Hereingabe von `{sp1}` fliegt auf Hüfthöhe in den Fünfmeterraum. Für einen Kopfball ist die Kugel viel zu tief, für eine Direktabnahme mit der Spitze steht `{sp2}` mit dem Rücken zum Kasten. Doch `{sp2}` löst das auf atemberaubende Weise: Er springt mit beiden Beinen ab, dreht die Hüfte in der Luft um 90 Grad und trifft das Geschoss mit der rechten Hacke aus vollem Flug! Die Kugel schlägt wie ein Blitz unter der Querlatte ein! Torhüter `{sp3}` reißt noch reflexartig die Fäuste hoch, hat aber nicht den Hauch einer Abwehrchance gegen diesen 110-km/h-Hackenhammer! Die Mitspieler `{sp4}` und `{sp5}` schlagen ungläubig die Hände über dem Kopf zusammen – das ist das Tor des Monats!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_61',
  ),
  179 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🌪️ DER GEISTER-DRIBBLER! Nur durch eine Bewegung der Hüfte schickt er den Verteidiger zu Boden!</strong> Das grenzt fast schon an Hypnose, so leichtfüßig geht das! `{sp1}` marschiert im Vollsprint halbrechts auf den Sechzehner zu, Abwehrhüne `{sp2}` stellt ihn frontal zum Zweikampf. Ohne das Leder auch nur mit einer Faser seines Schuhs zu berühren, täuscht `{sp1}` mit einer blitzschnellen Verlagerung des Oberkörpers nach links an. `{sp2}` verlagert sein komplettes Körpergewicht auf das falsche Standbein, verliert die Bodenhaftung und stolpert ungelenk auf alle viere! `{sp1}` zieht mit einem einzigen Schritt mit der linken Sohle nach innen, legt sich den Ball auf den starken linken Fuß und zirkelt die Kugel mit dem linken Innenrist maßgenau am langen Pfosten vorbei ins Netz! Torhüter `{sp3}` streckt sich vergeblich – pure fußballerische Eleganz!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_62',
  ),
  180 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🪄 MIT DER RECHTEN SOHLE GEZOGEN! Zuckerpass mit dem Außenrist hebelt die Doppeldeckung aus!</strong> Zauberfußball direkt von der Straße, die Fans auf den Rängen stehen Kopf! An der linken Eckfahne wird `{sp1}` von `{sp2}` und `{sp3}` rabiat gedoppelt. Es scheint kein Durchkommen zu geben. Doch `{sp1}` streichelt das Leder mit der rechten Sohle nach hinten, täuscht einen Übersteiger an und chippt den Ball aus der Drehung mit dem rechten Außenrist mit unfassbarem Gefühl über die Köpfe beider Bewacher hinweg punktgenau an den Fünfmeterraum! Stürmer `{sp4}` läuft perfekt ein, nimmt das Zuspiel mit dem linken Vollspann volley aus der Luft und drescht die Kugel humorlos unter die Latte! Torwart `{sp5}` kann dem Einschlag nur noch hinterherlauschen. Was für eine magische Vorarbeit von `{sp1}` mit Sohle und Außenrist!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_63',
  ),
  181 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>🚀 DIE AUSSENRIST-FACKEL! Brustannahme an der Sechzehnerecke und Dropkick in den Knick!</strong> Meine Damen und Herren, reiben Sie sich die Augen, das ist ein Anwärter auf das Tor des Jahres! An der rechten Strafraumkante pflückt `{sp1}` eine verunglückte Kopfballabwehr butterweich mit der Brust herunter. Der Ball tippt einmal tückisch auf dem Rasen auf – und `{sp1}` zieht im perfekten Moment mit dem rechten Außenrist voll durch! Das Leder nimmt eine aberwitzige Bananenkurve, dreht sich mit unglaublichem Effet vom herauseilenden Torwart `{sp2}` weg und schlägt mit 115 km/h genau im linken oberen Kreuzeck ein! Der Pfosten scheppert noch sekundenlang nach, `{sp2}` kann nur ungläubig hinterherschauen, während `{sp1}` mit weit aufgerissenen Augen zur Eckfahne sprintet und die Menge zum Kochen bringt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_30',
  ),
  182 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>📏 WIE MIT DEM ZIRKEL GEZOGEN! Mit der rechten Innenseite schiebt er das Leder ins Eck!</strong> Das ist pure Fußball-Geometrie und die absolute Vollendung technischer Perfektion! Nach einer geduldigen Passstafette legt `{sp1}` den Ball 22 Meter vor dem Kasten quer in den Rückraum. `{sp2}` kommt angelaufen – kein überhasteter Gewaltschuss, keine brachiale Gewalt, sondern pure Ästhetik: `{sp2}` öffnet die rechte Hüfte und schiebt das Spielgerät mit der rechten Innenseite mit messerscharfer Präzision flach über das Gras! Die Kugel zischt durch drei Abwehrbeine von `{ma2}` hindurch, küsst exakt die Innenseite des linken Pfostens und zappelt im Netz! Torhüter `{sp3}` macht sich vergeblich lang wie eine Schrankwand, kommt aber an diesen millimetergenauen Präzisionsstoß nicht mehr heran!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_64',
  ),
  183 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🍌 DIE PERFEKTE TRIVELA! Aus vollem Lauf mit dem Außenrist in den Giebel geschlenzt!</strong> Das gibt es doch einfach überhaupt nicht, schalten Sie sofort die Zeitlupe ein! Auf dem rechten Flügel überläuft `{sp1}` seinen Bewacher `{sp2}` mit raumgreifenden Schritten. Jeder im Stadion rechnet mit einer scharfen Flanke auf den Elfmeterpunkt. Doch `{sp1}` sieht, dass Keeper `{sp3}` zwei Schritte zu weit vor seinem Kasten spekuliert! Aus vollem Lauf trifft `{sp1}` das Leder mit dem rechten Außenrist – eine sogenannte Trivela in Perfektion! Der Ball dreht sich mit unberechenbarer Flugkurve über die ausgestreckte Pranke von `{sp3}` hinweg und schlägt genau im langen Toreck ein! Eine unfassbare Flugbahn, die jedem physikalischen Gesetz zu trotzen scheint!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_65',
  ),
  184 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>🏃 DER 60-METER-SOLO-JUBEL! Er feiert schon vor dem Schuss und schiebt ins leere Tor ein!</strong> Was für ein irres Schauspiel in der 95. Minute, das ganze Stadion flippt aus! Bei einem letzten Verzweiflungs-Eckball war auch Torwart `{sp1}` mit nach vorne gestürmt. Die Abwehr köpft das Leder heraus, `{sp2}` spitzelt den Ball mit der rechten Fußspitze gedankenschnell in den Lauf von `{sp3}`. `{sp3}` hat ab der Mittellinie freie Bahn, kein gegnerischer Spieler kann ihm mehr folgen! 20 Meter vor dem verwaisten Tor breitet `{sp3}` bereits beide Arme jubelnd aus, dreht sich grinsend zur Fankurve um und schiebt das Spielgerät seelenruhig mit der rechten Innenseite über die weiße Linie ins leere Tor! Schiedsrichter `{sp4}` pfeift die Partie gar nicht mehr an – der finale K.o. nach einem Bilderbuch-Konter!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_31',
  ),
  185 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>⚡ DIE 35-KM/H-RAKETE! Mit einer Finte an der Mittellinie gestartet – eiskalt mit links vollendet!</strong> Halten Sie sich fest, das war ein Tempolauf der absoluten Extraklasse! An der Mittellinie lässt `{sp1}` ein Zuspiel einfach durch die eigenen Beine tropfen, dreht sich mit einer blitzschnellen Bewegung um Rechtsverteidiger `{sp2}` herum und zündet den Turbo! Mit gemessenen 35,4 km/h sprintet `{sp1}` über 40 Meter an der gesamten gegnerischen Defensive vorbei in den Sechzehner. Innenverteidiger `{sp3}` grätscht verzweifelt ins Leere, während `{sp1}` vor Torwart `{sp4}` die Nerven behält und das Leder mit der linken Innenseite trocken und flach am linken Innenpfosten vorbei ins Netz schiebt! Ein atemberaubendes Solo, das die gegnerische Abwehr wie Slalomstangen aussehen lässt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_27',
  ),
  186 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>📺 VAR GREIFT EIN! Von Gelb auf glatt Rot – Brutales Stempeln auf das Sprunggelenk!</strong> Halten Sie den Atem an, da läuft es einem eiskalt den Rücken hinunter! Im Mittelfeldzentrum schirmt `{sp1}` den Ball mit der linken Außenseite ab. Gegenspieler `{sp2}` kommt mit viel zu hohem Tempo herangerauscht, verpasst den Ball komplett und rammt seine offenen Eisenstollen mit vollem Körpergewicht von hinten frontal auf das rechte Sprunggelenk und die Achillessehne von `{sp1}`! Das Gelenk knickt schockierend um 90 Grad zur Seite weg, `{sp1}` schreit vor unerträglichen Schmerzen auf und wälzt sich auf dem Rasen. Schiedsrichter `{sp3}` eilt herbei und zückt zunächst nur Gelb. Doch das Headset surrt – der Video-Assistent meldet sich sofort: „Schau dir das Trefferbild am Monitor an!“ `{sp3}` sprintet in die Review-Area, sieht die Zeitlupe des brutalen Tritts auf Knöchelhöhe, kehrt mit ernster Miene auf den Platz zurück, streicht die Verwarnung und zeigt `{sp2}` die glattrote Karte! Eine absolut zwingende Entscheidung zum Schutz der Gesundheit!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_66',
  ),
  187 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🤦 HANDSPIEL VOM KEEPER GEFORDERT?! Er reklamiert wütend Elfmeter – weil der Torwart den Ball fängt!</strong> Das ist die mit Abstand kurioseste Szene des gesamten Spieltages, Realsatire pur im Strafraum! Nach einem feinen Doppelpass zieht Angreifer `{sp1}` aus spitzem Winkel mit dem rechten Vollspann ab. Torhüter `{sp2}` hechtet reaktionsschnell ab und begräbt die Kugel im Fünfmeterraum sicher mit beiden Handschuhen unter seinem Körper. Doch anstatt sich über die vergebene Chance zu ärgern, brennen bei `{sp1}` im Eifer des Gefechts alle logischen Synapsen durch: Er springt auf, reißt beide Arme hoch, tippt sich mit dem Zeigefinger auf den Unterarm und fordert beim Schiedsrichter wild gestikulierend einen Elfmeter wegen Handspiels – gegen den gegnerischen Torwart im eigenen Strafraum! Der Schiedsrichter schaut `{sp1}` mit einem fassungslosen Schmunzeln an, während die Verteidiger `{sp3}` und `{sp4}` vor Lachen fast auf den Rasen sinken!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_67',
  ),
  188 => 
  array (
    'aktion' => 'Karte_gelb_rot',
    'nachricht' => '<strong>🟨🟥 PLATZVERWEIS WEGEN ABSEITSSCHUSS! Trotz 80.000 lauter Fans fliegt er mit Gelb-Rot vom Platz!</strong> Ein absoluter Schiedsrichter-Skandal, der dieses Spiel für immer überschatten wird! Nach einem weiten Steilpass schnappt sich `{sp1}` die Kugel. Der Schiedsrichterassistent hebt die Fahne, die Pfeife des Unparteiischen ertönt wegen Abseits. Doch im ohrenbetäubenden Hexenkessel von 80.000 tobenden Zuschauern hat `{sp1}` den Pfiff schlichtweg nicht gehört, läuft einen Schritt weiter und zimmert den Ball mit dem linken Vollspann ins Netz! Der Schiedsrichter stürmt wutentbrannt heran, unterstellt `{sp1}` böswilliges Ballwegschlagen und Zeitspiel, zückt die Gelbe Karte – und da `{sp1}` bereits verwarnt war, folgt sofort Gelb-Rot! `{sp1}` steht wie vom Donner gerührt da, deutet verzweifelt auf seine Ohren und schreit: „Ich habe keinen Pfiff gehört!“ Die gesamte Trainerbank tobt vor Empörung über diesen unfassbaren und völlig überzogenen Platzverweis!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_gelb_rot_1',
  ),
  189 => 
  array (
    'aktion' => 'Abseits',
    'nachricht' => '<strong>📏 ZEHENSPITZE IM ABSEITS! Nach drei Minuten VAR-Krimi wird der Treffer aberkannt!</strong> Jubelorkan, der sofort im Keim erstickt wird – die kalte Dusche der modernen Videotechnik schlägt wieder zu! Nach einem perfekten Zuspiel sprintet `{sp1}` in den Sechzehner, täuscht den Schuss mit dem rechten Fuß an, zieht die Kugel auf die linke Innenseite und schiebt das Leder eiskalt flach am geschlagenen Torwart `{sp2}` vorbei ins Netz! Das Stadion bebt, `{sp1}` feiert mit einem spektakulären Knierutscher an der Eckfahne. Doch der Anstoß bleibt aus: Schiedsrichter `{sp3}` hält sich die Hand ans Ohr – der VAR zieht millimetergenaue kalibrierte Linien! Drei zähe Minuten vergehen in eisiger Stille. Dann das Signal des Referees: Der rechte Zeh der Stollen von `{sp1}` stand beim Pass hauchdünne zwei Zentimeter vor der gegnerischen Schulter! KEIN TOR! Abseits! Tausende Fans pfeifen sich die Lunge aus dem Leib, während `{sp1}` fassungslos die Hände vors Gesicht schlägt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_abseits_1',
  ),
  190 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🎼 TIKI-TAKA IN PERFEKTION! 20 Stationen direktes Passspiel vom eigenen Keeper bis ins Tor!</strong> Ist das gut, meine Güte, ist das gut! Stehende Ovationen im gesamten Stadion, das ist Fußballkunst in Reinkultur! Die Aktion beginnt ganz hinten: Torwart `{sp1}` eröffnet mit der rechten Innenseite flach auf Innenverteidiger `{sp2}`. Was dann folgt, ist ein 45-sekündiges Meisterwerk des direkten Kurzpassspiels: Über `{sp3}` und `{sp4}` läuft die Kugel mit jeweils nur einem einzigen Ballkontakt wie an der Schnur gezogen durch das dichte Mittelfeldzentrum. Mit einem butterweichen Außenristpass verlagert `{sp4}` das Spiel auf den rechten Flügel zu Außenläufer `{sp5}`. Der schlägt das Leder mit dem rechten Vollspann mit messerscharfem Effet punktgenau an den zweiten Pfosten! Dort schraubt sich Stoßstürmer `{sp6}` mit unbändiger Wucht zwei Meter in die Luft und rammt die Kugel per Kopfball-Torpedo unhaltbar unter die Latte! Kein einziger gegnerischer Spieler hat den Ball berührt – ein Gesamtkunstwerk!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_68',
  ),
  191 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>🎳 DREI MANN AUF DEM HOSENBODEN! Eine einzige Schussfinte schickt die komplette Abwehr ins Leere!</strong> Schalten Sie sofort die Zeitlupe ein, so etwas haben Sie im Profifußball noch nie gesehen! Halbrechts an der Sechzehnerkante holt `{sp1}` mit dem linken Vollspann schwungvoll zum vermeintlichen Gewaltschuss aus. Gleich drei heranstürmende Verteidiger – `{sp2}`, `{sp3}` und `{sp4}` – werfen sich synchron mit verzweifelten Fluggrätschen auf den Hosenboden, um den Einschlag abzublocken. Doch `{sp1}` bricht die Schussbewegung im allerletzten Millimeter ab, streichelt das Leder mit der linken Sohle lässig zurück und schaut seelenruhig zu, wie alle drei Abwehrspieler wie nasse Säcke an ihm vorbeirutschen! Vor dem verwaisten Tor nimmt `{sp1}` Maß und schiebt die Kugel mit der linken Innenseite ganz trocken ins rechte Eck! Torwart `{sp5}` schlägt fassungslos die Hände vor das Gesicht, während die drei am Boden liegenden Verteidiger sich beschämt anblicken!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_28',
  ),
  192 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🪶 DIE SCHUSSFINTE IN DER LUFT! Er täuscht den Volley an und lupft mit dem Außenrist ein!</strong> Reiben Sie sich die Augen, das ist pure Magie und Körperbeherrschung der absoluten Extraklasse! Eine weite Flanke senkt sich an den Fünfmeterraum. `{sp1}` nimmt den Ball im Flug mit der rechten Oberschenkel-Kappe an und holt in der Luft sofort mit dem rechten Vollspann zum wuchtigen Volleyschuss aus. Innenverteidiger `{sp2}` springt panisch mit beiden Armen hinter dem Rücken in die Schussbahn, um sich als menschliche Mauer aufzubauen. Doch `{sp1}` zieht den Fuß im Flug zurück, lässt den Ball einmal auf dem seifigen Rasen aufdötzen – und streichelt die Kugel im Fallen mit dem rechten Außenrist mit unfassbarem Gefühl über den verdutzten Keeper `{sp3}` hinweg ins Kreuzeck! Der Ball küsst die Unterkante der Latte und schlägt im Netz ein! Was für eine Demonstration von Kaltblütigkeit und Feingefühl!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_69',
  ),
  193 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>💥 DIE VERTEIDIGER CRASHEN INEANANDER! Eine Körpertäuschung lässt zwei Abwehrspieler kollidieren!</strong> Das grenzt ja schon an Slapstick, aber es ist eiskalte Weltklasse! Ein scharfer Flachpass zischt in die Schnittstelle, `{sp1}` sprintet hinein und setzt mit dem linken Vollspann zum direkten Torschuss an. Die herangrätschenden Abwehrhünen `{sp2}` und `{sp3}` werfen sich mit voller Wucht von links und rechts gleichzeitig in die Schusslinie. Doch `{sp1}` verzögert um einen Wimpernschlag, zieht den Ball mit der linken Fußspitze sanft zur Seite – und `{sp2}` und `{sp3}` krachen ungebremst mit den Köpfen und Beinen ineinander und bleiben benommen auf dem Bauch liegen! Völlig unbedrängt spaziert `{sp1}` zwei Meter weiter und schiebt das Leder mit der linken Innenseite seelenruhig am geschlagenen Torhüter `{sp4}` vorbei ins lange Eck! Die Zuschauer auf den Rängen trauen ihren Augen kaum vor Lachen und Begeisterung!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_70',
  ),
  194 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>⚡ DAS 70-METER-SOLO DES JAHRHUNDERTS! Er lässt sieben Verteidiger stehen und schiebt ein!</strong> Halten Sie sich an Ihren Sitzen fest, das ist ein Solo für die Ewigkeit, ein historischer Geniestreich! Am eigenen Sechzehner fängt `{sp1}` den Ball mit der Brust ab, schüttelt mit dem ersten Antritt zwei Angreifer ab und zündet den Nachbrenner. Mit unnachahmlichem Tempo überquert `{sp1}` mit dem Ball am rechten Fuß die Mittellinie. Innenverteidiger `{sp2}` und `{sp3}` stellen ihn an der Strafraumgrenze, doch `{sp1}` tippt das Leder mit der rechten Außenseite blitzschnell an `{sp2}` vorbei, schlüpft durch die engste Lücke hindurch und steht nach einem 70-Meter-Galopp frei vor Keeper `{sp4}`! Völlig unaufgeregt öffnet er die rechte Hüfte und schiebt das Spielgerät mit der rechten Innenseite millimetergenau flach am linken Innenpfosten vorbei ins Netz! Sieben Gegenspieler hat er auf diesem Weg zu Statisten degradiert! Ein Jahrhundert-Tor!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_32',
  ),
  195 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>💥 DER 50-METER-TRAUM-VOLLEY! Mit vollem Risiko nimmt er den Flugball direkt mit links!</strong> Reiben Sie sich die Augen, das ist die vielleicht vollkommenste Direktabnahme der Fußballgeschichte! Tief aus der eigenen Hälfte schlägt Spielmacher `{sp1}` einen 50-Meter-Laserpass hoch und weit in den gegnerischen Sechzehner. Torjäger `{sp2}` schaut im vollen Vorwärtssprint über die rechte Schulter, berechnet die Flugkurve des herabfallenden Balles auf den Millimeter genau – und anstatt den Ball anzunehmen, zieht er an der Strafraumgrenze mit vollem Risiko mit dem linken Vollspann direkt volley aus der Luft ab! PAAFF! Der Schuss schlägt mit brachialen 125 km/h wie ein Kometeneinschlag im rechten Toreck ein! Torhüter `{sp3}` wirft sich noch vergeblich in die Luft, greift aber nur in die leere Abendluft. Das gesamte Stadion springt geschlossen von den Sitzen auf, die Mitspieler fassen sich ungläubig an den Kopf!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_71',
  ),
  196 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>💣 DER 30-METER-VOLLEY-STRAHL! Nach Abwehrkopfball zimmert er das Ding volley in den Giebel!</strong> Um Himmels willen, was für ein Strahl aus 30 Metern Entfernung! Nach einem abgewehrten Eckball köpft Innenverteidiger `{sp1}` das Leder in hohem Bogen weit aus der Gefahrenzone. An der Mittellinienkante nimmt `{sp2}` zwei schnelle Anlaufschritte, fixiert den aufdötschenden Ball und jagt die Kugel im exakten Moment des zweiten Aufpralls mit dem linken Vollspann per Dropkick auf das Gehäuse! Das Spielgerät zischt mit irrsinniger Wucht und fast ohne jede Eigendrehung wie ein Strich durch die Luft und knallt unhaltbar unter die Querlatte ins obere Toreck! Torwart `{sp3}` fliegt vergeblich durch den Strafraum – ein absoluter Gewaltschuss, der die Gesetze der Schwerkraft außer Kraft setzt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_33',
  ),
  197 => 
  array (
    'aktion' => 'Torschuss_gehalten',
    'nachricht' => '<strong>🧤 DIE 1-MILLIMETER-PRANKE! Im Rückwärtsfallen kratzt der Keeper die Kugel von der Linie!</strong> Nein, das gibt es doch einfach nicht – der Torschrei erstickt den Fans in der Kehle! Nach einem tückischen Aufsetzer wird Torhüter `{sp1}` an der Sechzehnergrenze überlupft. Der Ball fliegt im hohen Bogen in Richtung des verwaisten Tores, tickt auf der Torlinie auf und scheint unaufhaltsam ins Netz zu trudeln. Doch `{sp1}` gibt sich nicht geschlagen, hechtet im Verzweiflungssprint im Rückwärtsfallen hinterher, streckt den rechten Arm bis zum Anschlag durch und wischt das Leder mit den Fingerspitzen der rechten Pranke exakt auf der weißen Linie weg! Die gegnerischen Stürmer reklamieren lautstark Tor, doch der Schiedsrichter tippt sofort auf seine Uhr: Die Torlinientechnik vibriert nicht! 99 Prozent des Lederumfangs waren bereits über der Linie, aber die Pranke rettet um Haaresbreite! Eine der gigantischsten Torwart-Paraden aller Zeiten!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_torschuss_gehalten_3',
  ),
  198 => 
  array (
    'aktion' => 'Karte_rot',
    'nachricht' => '<strong>🚨 DER SKANDAL-ABPFIFF IN DIE FLANKE! Er köpft in der 99. Minute ein – doch der Schiri pfiff mitten im Flug ab!</strong> Ein beispielloser Eklat, der in die Geschichtsbücher des Fußballs eingehen wird! Wir schreiben die 99. Minute: Eine allerletzte Druckwelle rollt auf den Strafraum von `{ma2}` zu. Außenstürmer `{sp1}` schnippelt die Kugel mit dem rechten Außenrist mit traumhafter Flugkurve scharf an den Fünfmeterraum. Doch genau in dem Sekundenbruchteil, als der Ball seinen Fuß verlässt, setzt Schiedsrichter `{sp2}` die Pfeife an den Mund und pfeift das Spiel ab! Unbeirrt schraubt sich Superstar `{sp3}` im Strafraumzentrum zwei Meter in die Luft und rammt die Kugel mit der Stirn wuchtig ins linke Eck! Der Ball zappelt im Netz, das gesamte Team stürmt jubelnd auf den Rasen – doch `{sp2}` winkt ab: Abgepfiffen vor dem Abschluss, das Tor zählt nicht! Es kommt zur totalen Eskalation: Spieler und Trainer stürmen wie Furien auf den Schiedsrichter zu, `{sp3}` schreit ihm seine Fassungslosigkeit ins Gesicht und sieht dafür glatt Rot nach Schlusspfiff! Ein Pfeifkonzert, das das Stadiondach erzittern lässt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_rot_15',
  ),
  199 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>⌚ DIE UHR VIBRIERT! Der Keeper schaufelt den Ball heraus – doch Torlinientechnik & VAR geben das Tor!</strong> Dramatische Sekunden an der Torlinie, die Technik greift entscheidend ein! Aus gut 45 Metern Torentfernung zieht Mittelfeldstratege `{sp1}` einfach mal mit dem rechten Vollspann ab. Eine tückische Bogenlampe senkt sich auf den Kasten. Torhüter `{sp2}` verschätzt sich völlig beim Zurücklaufen, hechtet nach hinten, fängt die Kugel – und fällt mit dem gesamten Ball mindestens einen vollen Meter HINTER die weiße Torlinie ins eigene Tornetz! `{sp2}` realisiert die Katastrophe, schaufelt das Leder mit den Handschuhen geistesgegenwärtig blitzschnell wieder nach vorne ins Feld und tut so, als wäre nichts gewesen. Der Schiedsrichterassistent lässt im ersten Moment weiterlaufen – doch plötzlich ertönt der schrille Pfiff von Schiedsrichter `{sp3}`! Er deutet energisch auf sein Handgelenk: Seine Smartwatch hat vibriert und das rote Signal „GOAL“ empfangen! Parallel bestätigt der VAR im Headset: „Klares Tor, der Ball war voll hinter der Linie!“ `{sp3}` zeigt zur Mittellinie: TOOOOR! Auf den Stadionleinwänden wird die hochauflösende 3D-Animation der Torlinientechnik eingeblendet – der Ball war einen vollen Meter im Tor! Ein sensationeller Treffer, vor dem die moderne Technik die Gerechtigkeit rettet!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_34',
  ),
  200 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🛑 DER STÜRMER KLÄRT AUF DER GEGNERISCHEN LINIE! Er stoppt den sicheren Treffer des Mitspielers!</strong> Schalten Sie die Kameras ab, schicken Sie alle nach Hause – das ist der größte Slapstick-Ausrutscher der gesamten Fußballgeschichte! Nach einem herrlichen Steilpass lupft `{sp1}` das Leder mit dem rechten Innenrist gefühlvoll über den herausstürzenden Torwart `{sp2}` hinweg. Die Kugel trudelt butterweich und zentimetergenau in Richtung des völlig leeren Tores. Der Treffer ist zu einhundert Prozent sicher. Doch da sprintet Mittelstürmer `{sp3}` herbei, will den Ball aus fünf Zentimetern für sich selbst über die Linie drücken, tritt aber mit den Stollen der linken Sohle unkoordiniert auf die Kugel – und stoppt das Spielgerät exakt auf der weißen Torlinie ab! Der Ball prallt an den Pfosten, wo der heranstürzende Abwehrmann `{sp4}` die Kugel panisch aus dem Sechzehner drescht! `{sp1}` starrt seinen eigenen Teamkollegen mit offenem Mund an, als hätte dieser den Verstand verloren, während der gegnerische Trainer sich an der Seitenlinie vor Lachen nicht mehr halten kann!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_72',
  ),
  201 => 
  array (
    'aktion' => 'Torschuss_abgewehrt',
    'nachricht' => '<strong>🤦 MIT DER EIGENEN WADE GEBLOCKT! Der Stürmer steht dem Ausgleichstreffer des Mitspielers im Weg!</strong> Ein fußballerisches Drama von antikem Ausmaß, man weiß nicht, ob man lachen oder weinen soll! In den letzten Minuten rennt `{ma1}` verzweifelt an. Eine Flanke landet am zweiten Pfosten, der Kopfball von `{sp1}` knallt an die Querlatte und springt zurück. `{sp1}` hechtet im Tiefflug nach, drückt den Ball mit einem wuchtigen Flugkopfball erneut aufs Tor. Torhüter `{sp2}` liegt geschlagen im Eck, der Ausgleich scheint besiegelt! Doch wie ein Baum steht der eigene Mittelstürmer `{sp3}` mitten im Fünfmeterraum in der Schussbahn – die Kugel knallt voll an seine rechte Wade und prallt von dort ins Toraus! `{sp1}` schlägt die Hände vors Gesicht und sackt vornüber auf den Rasen, während `{sp3}` mit hängendem Kopf dasteht und die gegnerischen Verteidiger `{sp4}` und `{sp5}` ihren unverhofften „Retter“ fast umarmen möchten!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_torschuss_abgewehrt_3',
  ),
  202 => 
  array (
    'aktion' => 'Karte_gelb',
    'nachricht' => '<strong>🧟 DER KEHLKOPF-GRIFF! Das Abwehr-Monster packt den Stürmer an der Gurgel – pure Einschüchterung!</strong> Meine Güte, bei diesem Anblick gefriert einem das Blut in den Adern! Nach einem rüden Zweikampf an der Strafraumgrenze will Angreifer `{sp1}` Innenverteidiger `{sp2}` verbal zur Rede stellen und baut sich provozierend vor ihm auf. Doch `{sp2}` zuckt nicht einmal mit der Wimper, fährt wie eine hydraulische Presse mit der rechten Pranke aus und packt `{sp1}` mit eisernem Griff direkt am Kehlkopf! `{sp2}` beugt sich drohend nach vorne und fixiert `{sp1}` mit einem eiskalten, furchteinflößenden Blick. `{sp1}` wird schlagartig kreidebleich und traut sich kaum zu atmen! Erst als Schiedsrichter `{sp3}` und Mitspieler `{sp4}` herbeieilen, lässt das Abwehr-Ungeheuer von seinem Opfer ab. `{sp3}` zückt die Gelbe Karte – doch die psychologische Botschaft sitzt: In diesen Sechzehner traut sich heute kein Angreifer mehr hinein!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_gelb_11',
  ),
  203 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>🕳️ DURCHS LOCH IM NETZ! Schiri gibt erst Tor – doch der VAR deckt das Phantomtor auf!</strong> Reiben Sie sich die Augen, halten Sie sich fest – so ein bizarres Drama hat die Liga noch nicht erlebt! Nach einer scharfen Ecke von `{sp1}` schraubt sich Torjäger `{sp2}` am Fünfmeterraum hoch und setzt die Kugel mit der Stirn ans rechte Außennetz. `{sp2}` dreht sich bereits enttäuscht ab und schlägt die Hände vors Gesicht. Doch die Kugel schlüpft durch ein unbemerktes Loch im defekten Außennetz von hinten ins Tor hinein und bleibt dort liegen! Schiedsrichter `{sp3}` sieht den Ball im Tornetz, pfeift und zeigt zur Mittellinie: Tor für `{ma1}`! Die gegnerischen Spieler um Torwart `{sp4}` stürmen wie von Sinnen auf `{sp3}` zu, zerren am Netz und zeigen ihm das handtellergroße Loch im Außennetz. Und jetzt meldet sich der VAR im Ohr: „Stopp! Trefferüberprüfung!“ `{sp3}` sprintet an den Monitor, sieht die hochauflösende Zeitlupe, wie der Ball von außen durch das Loch ins Tor rutscht, schüttelt ungläubig den Kopf und annulliert den Treffer: KEIN TOR – Abstoß für `{ma2}`! Der VAR verhindert den größten Phantomtor-Skandal des Jahrzehnts!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_35',
  ),
  204 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>😱 TORSCHREI ERSTICKT! Der Ball zappelt im Netz – doch er traf nur das Außennetz!</strong> Der Torschrei lag bereits auf Hunderttausenden Lippen, die Arme waren oben – und dann die totale Ernüchterung! 25 Meter vor dem Kasten legt sich `{sp1}` die Kugel auf den starken rechten Fuß und zieht mit dem rechten Vollspann voll durch. Ein 120-km/h-Geschoss rast wie ein Strich auf das Gehäuse zu. Das Tornetz bauscht sich gewaltig auf, die Fankurve explodiert im Jubel, die Auswechselbank springt euphorisch auf den Rasen! Doch plötzlich verstummt der Jubel schlagartig: Das Leder ist haarscharf am rechten Außenpfosten vorbeigesaust und hat das Netz nur von außen getroffen! `{sp1}` sackt vornüber auf den Rasen und vergräbt das Gesicht in den Händen. Was für eine grausame optische Täuschung, alle im Stadion dachten, der Ball sei im Knick eingeschlagen!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_36',
  ),
  205 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🧲 DER MAGNET-FUSS! Einen 60-Meter-Flugball saugt er mit der linken Schuhspitze aus der Luft!</strong> Stehende Ovationen für diese Ballbehandlung, das grenzt an Hexerei! Aus der eigenen Abwehr schlägt `{sp1}` einen 60-Meter-Diagonalball hoch in den Abendhimmel. Außenstürmer `{sp2}` sprintet an die Seitenauslinie, blickt steil nach oben, streckt das linke Bein im Vollsprint nach vorne und berührt die herabstürzende Kugel nur ganz zart mit der äußersten linken Schuhspitze. Wie von einem unsichtbaren Magneten angezogen, stoppt der Ball wie auf Watte exakt auf dem Rasen ab – kein Zentimeter Verspringen, keine Unruhe! Gegenspieler `{sp3}` stolpert vor Verblüffung über die eigenen Beine, während `{sp2}` das Spielgerät mit dem linken Außenrist geschmeidig mitnimmt und zur Flanke ansetzt. Ein Erstkontakt, den man sich in einer Kunstgalerie einrahmen müsste!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_73',
  ),
  206 => 
  array (
    'aktion' => 'Karte_gelb',
    'nachricht' => '<strong>🎪 ZIRKUSNUMMER AUF DEM RASEN! Er rennt 20 Meter mit dem Ball auf der Stirn – bis er umgemäht wird!</strong> Das ist pure Showmanship und Straßenfußball-Frechheit, die den Gegner zur Weißglut treibt! Bei einem hohen Querschläger im Mittelfeld stoppt `{sp1}` den Ball artistisch mit der Stirn, wirft den Kopf in den Nacken – und beginnt im vollen Sprint loszulaufen, während die Kugel wie festgeklebt auf seiner Stirn tänzelt! Eins, zwei, drei, vier Kontakte mit dem Kopf im Vorwärtslauf über 20 Meter hinweg! Die Zuschauer toben vor Vergnügen, doch Außenverteidiger `{sp2}` kocht vor Wut über diese Verhöhnung, nimmt drei Schritte Anlauf und räumt `{sp1}` mit einem rücksichtslosen Eishockey-Bodycheck an der Seitenlinie ab! Schiedsrichter `{sp3}` sprintet herbei und zeigt `{sp2}` für dieses Frustfoul die Gelbe Karte, während `{sp1}` sich grinsend den Rasen von der Schulter klopft!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_gelb_12',
  ),
  207 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🚀 DER 2,30-METER-FALLRÜCKZIEHER! Die gegnerischen Fans erheben sich und applaudieren!</strong> Reiben Sie sich die Augen, kneifen Sie sich – Sie sind gerade Zeuge von purer Fußball-Göttlichkeit geworden! Eine scharfe Flanke von `{sp2}` mit dem rechten Außenrist segelt halbhoch an die Strafraumkante. `{sp1}` schraubt sich mit dem Rücken zum Kasten in atemberaubende Höhen empor – Treffpunkt auf unfassbaren 2,30 Metern! Mit der horizontalen Eleganz eines Weltklasse-Turners trifft er das Leder voll mit dem rechten Vollspann per Scherenschlag. Die Kugel schlägt wie ein Meteorit unhaltbar im rechten Kreuzeck ein, Keeper `{sp3}` erstarrt zur Salzsäule! An der Seitenlinie fasst sich Gästetrainer `{tr1}` mit beiden Händen an den kahlen Kopf und taumelt rückwärts vor Fassungslosigkeit. Und dann geschieht das absolut Außergewöhnliche: Die gesamte gegnerische Kurve von `{ma2}` erhebt sich von ihren Sitzen und spendet geschlossen stehende Ovationen für dieses historische Jahrhunderttor!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_74',
  ),
  208 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>😱 DER FLUTSCHFINGER AUF DER LATTE IN DER 96. MINUTE! Trainer sprintet 40 Meter aufs Spielfeld!</strong> Ein absoluter Schock-Moment, der das gesamte Stadion in Ekstase und blankes Entsetzen spaltet! Tief in der 96. Minute schlägt `{sp1}` einen völlig verunglückten Querschläger mit dem linken Vollspann hoch in den Himmel. Die Bogenlampe senkt sich direkt auf den Querbalken. Torhüter `{sp2}` will das Leder lässig über die Latte lenken, rutscht jedoch fahrig mit den Handschuhen ab und drückt den Ball mit den Fingerspitzen unglücklich zurück ins Spielfeld! Am Fünfmeterraum steht Stürmer `{sp3}` völlig blank, hechtet nach vorne und nickt das Leder aus drei Zentimetern über die weiße Linie ins leere Tor! Das Stadion explodiert im orkanartigen Jubel – und Trainer `{tr1}` verliert an der Seitenlinie jegliche Selbstbeherrschung: Im vollen Vollsprint rennt er 40 Meter mitten über den Rasen und herzt seinen heranstürmenden Keeper `{sp4}` an der Mittellinie!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_37',
  ),
  209 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>🤯 ER SCHLÄGT DIE HÄNDE ÜBER DEM KOPF ZUSAMMEN! Trainer fassungslos nach dem fünften Treffer!</strong> Schalten Sie sofort alle Wiederholungen ein, das übersteigt jede menschliche Vorstellungskraft! `{sp1}` bekommt die Kugel von `{sp2}` an der Strafraumlinie butterweich serviert. `{sp1}` nimmt das Leder mit der Brust an, dreht sich blitzschnell um die eigene Achse und hämmert das Spielgerät mit einem akrobatischen Seitfallzieher mit dem rechten Vollspann direkt unter die Latte! Es ist sein unglaublicher Mehrfachpack in Rekordzeit! An der Seitenlinie traut Trainer `{tr1}` seinen eigenen Sinnen nicht: Er presst beide Handflächen an die Schläfen, reißt die Augen kugelrund auf und schüttelt mit offenem Mund den Kopf, während er sich ungläubig im Kreis dreht. Selbst der eigene Coach begreift nicht mehr, was für eine übermenschliche Torgala sich hier gerade vor seinen Augen abspielt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_38',
  ),
  210 => 
  array (
    'aktion' => 'Karte_gelb',
    'nachricht' => '<strong>🤬 DER FRUST-TRITT GEGEN DEN BALL! Superstar drischt nach – Rudelbildung eskaliert!</strong> Die Emotionen kochen komplett über, die Nerven liegen blank wie Starkstromkabel! Nach einem intensiven Zweikampf an der Torauslinie geht Außenverteidiger `{sp2}` zu Boden und begräbt das Spielgerät mit vollem Körpereinsatz unter seinem Oberkörper, um die Sekunden von der Uhr zu nehmen. Aus purem Frust über den verlorenen Ball verliert Angreifer `{sp1}` die Contenance: Zweimal holt er erbarmungslos aus und drischt mit den Eisenstollen der rechten Schuhspitze mit voller Wucht gegen den Ball direkt unter den Rippen des am Boden liegenden `{sp2}`! Sofort stürmen die Abwehrhünen `{sp3}` und `{sp4}` mit zornroten Gesichtern heran, stoßen `{sp1}` an der Brust zurück und es entsteht eine wüste Rudelbildung mit gegenseitigen Beleidigungen! Schiedsrichter `{sp5}` geht energisch dazwischen, zückt nach Rücksprache mit dem VAR die Gelbe Karte für `{sp1}` – da hat der Schütze gewaltiges Glück gehabt, dass das nicht als glatt Rot gewertet wurde!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_gelb_13',
  ),
  211 => 
  array (
    'aktion' => 'Karte_rot',
    'nachricht' => '<strong>🟥 SKANDAL-AUSRASTER IM SECHZEHNER! Verteidiger tritt zweimal nach – sofortiger Platzverweis!</strong> Um Himmels willen, das sind unfassbare, absolut verstörende Szenen, die auf einem Fußballplatz nichts verloren haben! Stürmer `{sp1}` zieht an Verteidiger `{sp2}` vorbei in den Sechzehner, wird von diesem leicht geschubst und fällt auf den Rasen. Schiedsrichter `{sp3}` pfeift sofort Elfmeter! Doch in diesem Moment brennen bei `{sp2}` sämtliche Sicherungen im Gehirn durch: Wie im Rausch holt er mit dem rechten Bein aus und tritt dem auf dem Bauch liegenden `{sp1}` mit den harten Stollen voll in den Rücken und gegen die Wade! Noch während `{sp1}` sich vor Schmerzen krümmt, packt `{sp2}` auch noch den heraneilenden `{sp4}` am Kragen! Schiedsrichter `{sp3}` zückt ohne den Hauch eines Zögerns glatt Rot und schickt `{sp2}` vom Feld. Eine der dunkelsten Entgleisungen der Saison, die dem Abwehrspieler eine monatelange Sperre am grünen Tisch einbringen wird!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_rot_16',
  ),
  212 => 
  array (
    'aktion' => 'Karte_gelb',
    'nachricht' => '<strong>💥 DER MUSKELBERG SCHLÄGT ZURÜCK! Eishockey-Check an der Bande nach Trikot-Klammerer!</strong> Was für eine rohe Demonstration physischer Urgewalt! Kraftpaket `{sp1}` zündet den Turbo auf der Außenbahn und stürmt in Richtung Eckfahne. Gegenspieler `{sp2}` hat im Sprint keine Chance, greift im Fallen verzweifelt nach hinten und reißt `{sp1}` am Trikot zu Boden. Doch `{sp1}` federt sofort wieder auf die Beine, dreht sich wutentbrannt um und schleudert `{sp2}` mit einem brachialen Zwei-Hand-Stoß gegen die Werbebande! Die Ersatzbänke springen auf, `{sp3}` und `{sp4}` mischen sich sofort ein, Schubsereien und laute Wortgefechte entbrennen direkt vor den Zuschauern in der ersten Reihe! Schiedsrichter `{sp5}` trennt die Streithähne mit resoluter Körpersprache und verteilt jeweils Gelb für `{sp2}` wegen des taktischen Trikotziehens und für `{sp1}` wegen der unsportlichen Reaktion.',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_gelb_14',
  ),
  213 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>⚡ DAS 80-METER-SOLO DES JAHRES! Er rennt an der gesamten Mannschaft vorbei und schiebt ein!</strong> Halten Sie den Atem an, stehen Sie auf von Ihren Plätzen – das ist ein Jahrhunderttor für die Ewigkeit! An der Kante des eigenen Sechzehners nimmt Flügelflitzer `{sp1}` den Ball auf, schaut kurz auf und schaltet in den Hyperspeed-Modus. Mit einer gemessenen Spitzengeschwindigkeit von über 33 km/h rast er wie ein Pfeil durch das gegnerische Mittelfeld! `{sp2}` und `{sp3}` versuchen eine Zange zu bilden, doch `{sp1}` fädelt sich mit zwei hauchzarten Kontakten der rechten Schuhspitze einfach mitten hindurch! Keiner kommt mehr hinterher, die Abwehrkette hechelt nur noch dem Schatten hinterher. Frei vor Keeper `{sp4}` bleibt `{sp1}` nach diesem mörderischen 80-Meter-Sprint eiskalt, verlagert das Gewicht auf das linke Standbein und schiebt das Leder mit der rechten Innenseite zentimetergenau flach ins lange Eck! Das gesamte Stadion steht kopf!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_75',
  ),
  214 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🌪️ DIE 70-METER-SLALOM-GALA! Pirouette mit der Sohle und zwei Verteidiger ins Leere geschickt!</strong> Meine Damen und Herren, sperren Sie die Augen auf, das ist die reinste Magie auf grünem Rasen! Tief in der eigenen Hälfte wird Techniker `{sp1}` von `{sp2}` attackiert. Mit einer schwerelosen Pirouette zieht `{sp1}` die Kugel mit der linken Sohle mit dem Rücken zum Gegner um die eigene Achse und lässt `{sp2}` ins Leere rauschen! Jetzt nimmt er Tempo auf, überbrückt 70 Meter Rasen wie im Flug. An der Strafraumkante fliegen gleich zwei Verteidiger mit Grätschen heran, doch `{sp1}` täuscht mit einer schnellen Hüftbewegung den Schuss an, zieht das Spielgerät mit dem linken Innenrist nach innen – und beide Abwehrmänner rutschen auf dem Hintern an ihm vorbei! Frei vor Torwart `{sp3}` hebt er den Kopf und schlenzt den Ball mit dem linken Außenrist lässig ins Netz!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_76',
  ),
  215 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🎩 DER RABONA-ZAUBER AN DER GRUNDLINIE! Erst der Elastico, dann die Flanke hinter dem Standbein!</strong> Das ist kein Fußball mehr, das ist brasilianische Zirkuskunst auf allerhöchstem Weltklasse-Niveau! An der linken Grundlinie wird Edeltechniker `{sp1}` von Außenverteidiger `{sp2}` eng gestellt. Plötzlich packt `{sp1}` den Elastico aus: Ein blitzschneller Stoß mit dem rechten Außenrist nach rechts, gefolgt von einem peitschenden Haken mit dem rechten Innenrist nach links – `{sp2}` verheddert sich völlig in den eigenen Beinen und stolpert ins Toraus! Doch anstatt mit links zu flanken, überkreuzt `{sp1}` im vollen Schwung die Beine, wickelt das rechte Bein hinter das linke Standbein und schlägt eine zuckerweiche Rabona-Flanke mit dem rechten Vollspann hoch an den zweiten Pfosten! Dort schraubt sich Mittelstürmer `{sp3}` in die Luft und nickt das Kunstwerk per Kopf wuchtig in die Maschen!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_77',
  ),
  216 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>👀 WER BRAUCHT SCHON AUGEN?! Er schaut zur Haupttribüne und zaubert einen 30-Meter-Steckpass!</strong> Schauen Sie ganz genau hin, das muss man in Zeitlupe genießen! Mittelfeldregisseur `{sp1}` führt das Leder im Mittelkreis. Gegenspieler `{sp2}` nähert sich im Vollsprint, um den Passweg zuzustellen. Doch was macht `{sp1}`? Er dreht den Kopf demonstrativ um 90 Grad nach links, blickt lässig zu den Zuschauern auf der Haupttribüne – und schnippelt das Spielgerät im selben Augenblick mit dem rechten Außenrist blind und mit millimetergenauer Schnittstellen-Präzision über 30 Meter steil durch zwei gegnerische Abwehrreihen hindurch! Angreifer `{sp3}` startet perfekt in die Gasse, nimmt den Ball im Lauf mit und taucht völlig frei vor Torhüter `{sp4}` auf. Die gegnerische Hintermannschaft starrt sich nur mit offenen Mündern an – wie kann man einen Ball so blind servieren?!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_78',
  ),
  217 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>💫 DREI MANN VERKNOTET! Nach doppeltem Sohlenzieher nagelt er ihn mit dem schwachen Fuß in den Knick!</strong> Was für ein unnachahmliches Genie auf engstem Raum, die Abwehrspieler tun einem fast leid! An der rechten Sechzehnerkante tanzt Flügeldribbler `{sp1}` seinen Bewacher `{sp2}` mit zwei blitzschnellen Sohlenziehern auf einem Bierdeckel aus. Innenverteidiger `{sp3}` stürzt zur Hilfe heran, doch `{sp1}` täuscht den Schritt nach links an, wackelt mit den Schultern und zieht mit einem explosiven Antritt nach rechts vorbei in die Box – `{sp3}` dreht sich um die eigene Achse und fällt auf den Rasen! Nun steht nur noch der herauseilende Keeper `{sp4}` im Weg: Mit seinem eigentlich schwächeren rechten Fuß zieht `{sp1}` mit dem Vollspann ab – und der Ball zischt wie an der Schnur gezogen mit 110 km/h in den linken oberen Torwinkel! Die Stadiontribünen beben, was für eine Weltklasse-Einzelleistung!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_29',
  ),
  218 => 
  array (
    'aktion' => 'Verletzung',
    'nachricht' => '<strong>💥 130-KM/H-GESCHOSS GEGEN DIE SCHLÄFE! Abwehrspieler geht nach Block bewusstlos zu Boden!</strong> Oh Gott, Schiedsrichter `{sp3}` bricht das Spiel sofort mit einem gellenden Pfiff ab, das sah furchtbar aus! Aus 22 Metern Torentfernung nimmt `{sp1}` Maß und zieht mit dem rechten Vollspann mit voller Wucht durch. Ein 130-km/h-Gewaltstrahl fliegt flach über den Rasen. Innenverteidiger `{sp2}` hechtet todesmutig mit dem Kopf voran in die Flugbahn, um den Schuss abzuwehren. Doch die Kugel knallt mit brachialer Wucht frontal gegen seine linke Schläfe! `{sp2}` dreht sich in der Luft um die eigene Achse und klatscht wie ein gefällter Baum völlig regungslos auf den Rasen. `{sp1}` schlägt sofort die Hände vors Gesicht und winkt panisch die Ärzte herbei. Das Stadion verstummt in ehrfürchtiger Stille, während die Sanitäter im Vollsprint mit der Trage auf das Feld eilen. Ein heroischer, aber extrem beängstigender Schussblock!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_verletzung_6',
  ),
  219 => 
  array (
    'aktion' => 'Freistoss_Tor',
    'nachricht' => '<strong>🎯 VOLLE KRAFT IN DIE WEICHTEILE! Der Freistoß-Hammer streckt den Mauerspieler nieder!</strong> Jeder Mann im gesamten Stadion leidet in diesem Augenblick mit, dieser Anblick tut schon beim Zuschauen weh! 24 Meter vor dem Gehäuse legt sich Freistoß-Spezialist `{sp1}` die Kugel zurecht, nimmt seinen typischen breitbeinigen Anlauf und hämmert mit dem rechten Vollspann mit maximaler Wucht drauf. Die Mauer springt geschlossen in die Luft – und Abwehrmann `{sp2}` bekommt den knallharten Schuss aus kürzester Distanz voll und ungebremst in den empfindlichsten Schritt gezimmert! `{sp2}` sackt noch in der Luft zusammen, knallt auf die Knie und wälzt sich mit zusammengekniffenen Beinen und offenem Mund vor Schmerzen auf dem Rasen. Schiedsrichter `{sp3}` unterbricht sofort die Partie, während die Mitspieler bemüht sind, sich das Grinsen zu verkneifen und dem armen `{sp2}` mitleidig auf die Schulter klopfen!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_freistoss_tor_6',
  ),
  220 => 
  array (
    'aktion' => 'Torschuss_gehalten',
    'nachricht' => '<strong>🥜 DIE UNGLAUBLICHSTE SCHMERZ-PARADE! Keeper wehrt den Ball mit dem Schritt ab!</strong> Was für ein Rettungstat, aber zu welchem Preis! Angreifer `{sp1}` tanzt durch die Abwehr und taucht frei am Fünfmeterraum auf. Mit dem linken Vollspann zieht `{sp1}` knallhart aus fünf Metern Entfernung flach auf das Gehäuse ab. Torhüter `{sp2}` reißt im ultimativen Verzweiflungs-Reflex die Beine im Spagat auf – und blockt die Kugel exakt mit dem sensiblen Schrittbereich ab! Das Spielgerät prallt ins Toraus, die Fankurve jubelt frenetisch über diese Weltklasse-Rettungstat. Doch während alle den Keeper feiern wollen, liegt `{sp2}` mit schmerzverzerrter Fratze und beiden Händen zwischen den Oberschenkeln auf der Torlinie und ringt nach Luft! Die Teamärzte sprinten sofort mit Eisspray heran – das war definitiv die schmerzhafteste Parade seiner gesamten Karriere!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_torschuss_gehalten_4',
  ),
  221 => 
  array (
    'aktion' => 'Torschuss_abgewehrt',
    'nachricht' => '<strong>🛡️ DIE VIER-MANN-KÖRPERWAND! Sie werfen sich zu viert auf der Torlinie in drei Schüsse!</strong> Unglaubliche, dramatische Szenen im Fünfmeterraum, so etwas hat man noch nie gesehen! Tief in der 95. Minute ist Keeper `{sp1}` bereits geschlagen, das Tor steht sperrangelweit offen. Stürmer `{sp2}` zieht aus vier Metern mit dem rechten Innenrist ab – Verteidiger `{sp3}` wirft sich im Spagat dazwischen und blockt mit der Wade! Der Abpraller landet vor `{sp4}`, der sofort mit dem linken Vollspann nachschießt – diesmal wirft sich Abwehrmann `{sp5}` mit der Brust in die Flugbahn! Und als der Ball ein drittes Mal vor die Füße von `{sp2}` fällt und dieser das Ding über die Linie spitzeln will, hechtet auch noch der zurückgeeilte `{sp6}` im Tiefflug mit dem Kopf voraus auf die Torlinie und lenkt das Leder um den Pfosten! Vier Verteidiger liegen wie ein Knäuel aus Armen und Beinen im Tornetz – pure Leidenschaft und heldenhafte Aufopferung für den Sieg!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_torschuss_abgewehrt_4',
  ),
  222 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🇧🇷 DIE JOGA-BONITO-VERHÖHNUNG! Er friert auf dem Ball ein und tanzt Samba an der Eckfahne!</strong> Das ist pure brasilianische Fußball-Frechheit und die Höchststrafe für jeden Verteidiger! An der rechten Eckfahne stoppt Ballzauberer `{sp1}` das Leder abrupt mit der rechten Sohle ab, stellt den Fuß lässig auf den Ball und bleibt drei volle Sekunden stocksteif stehen, während er Gegenspieler `{sp2}` grinsend tief in die Augen schaut. Das Stadion raunt vor Vergnügen! Als `{sp2}` die Geduld verliert und heranrauscht, zieht `{sp1}` das Leder mit der Sohle nach hinten, chippt die Kugel per Lupfer über den herangrätschenden Fuß und leitet das 1:0 mit einem Außenrist-Zuckerpass auf `{sp3}` ein! Nach dem Tor eilen `{sp1}` und `{sp3}` zur Eckfahne und führen vor der tobenden Kurve einen perfekt synchronisierten, ausgelassenen Samba-Tanz auf!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_79',
  ),
  223 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>⚡ DER 80-METER-SPRINT-ASSIST! Fünf Gegenspieler wie Fahnenstangen stehen gelassen!</strong> Das ist die absolute Vollendung eines modernen Konterfußballs, pure Dynamik und Schallgeschwindigkeit! Nach einer abgewehrten Ecke schnappt sich Sprinter `{sp1}` den Ball am eigenen Sechzehner und zündet eine Nachbrenner-Beschleunigung von einem anderen Stern! Mit 35,5 km/h rennt er an `{sp2}` vorbei, lässt `{sp3}` mit einem explosiven Haken mit dem rechten Außenrist ins Leere grätschen, überläuft `{sp4}` und `{sp5}` im Mittelkreis und bricht völlig uneinholbar in den gegnerischen Strafraum ein! Als Torhüter `{sp6}` verzweifelt herausstürzt, behält `{sp1}` die Ruhe, legt das Leder mit der rechten Innenseite uneigennützig quer an den Fünfmeterraum – wo Mitspieler `{sp7}` nur noch die linke Schuhspitze hinhalten muss, um den Ball ins verwaiste Gehäuse zu drücken! Ein 80-Meter-Sololauf, der als eine der größten Torvorlagen der Champions-League-Geschichte in die Annalen eingehen wird!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_80',
  ),
  224 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>🌪️ DIE BRUST-DREHUNG MIT VOLLEY-STRAHL! Aus der Luft genommen, bevor er den Boden berührt!</strong> Halten Sie sich fest, das ist Stürmerkunst auf absolutem Weltklasse-Niveau! Ein weiter Diagonalball von `{sp1}` fliegt 40 Meter weit in den Strafraum. Torjäger `{sp2}` löst sich mit dem Rücken zum Tor von seinem Bewacher `{sp3}`, federt die Kugel mit der Brust ab, dreht sich noch in der Flugphase des Balles um 180 Grad um die eigene Achse – und zimmert das Spielgerät per akrobatischem Seitfallzieher mit dem rechten Vollspann direkt unter die Querlatte! Keeper `{sp4}` hebt nicht einmal mehr die Arme, so ein unberechenbarer Strahl schlägt da im Netz ein! Der Ball hat seit dem Abspiel über 40 Meter kein einziges Mal den Rasen berührt – technische Perfektion im Sekundenbruchteil!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_39',
  ),
  225 => 
  array (
    'aktion' => 'Karte_gelb',
    'nachricht' => '<strong>🤸 FLUG ÜBER DIE WERBEBANDE! Nach Monster-Grätsche landet er kopfüber im Kameragraben!</strong> Du meine Güte, schalten Sie die Kameras an den Spielfeldrand – das sah aus wie ein Stunt aus einem Actionfilm! Im rasenden Sprintduell an der Seitenauslinie setzt Außenverteidiger `{sp1}` zur rettenden Fluggrätsche an. Doch der heranstürmende Stürmer `{sp2}` kommt mit solch einer Wucht herangerauscht, dass `{sp1}` wie über ein Katapult ausgehebelt wird: Im hohen Bogen segelt `{sp1}` kopfüber über die elektronische Werbebande und landet mit den Beinen voraus im Graben zwischen Kabeln, Stativen und völlig verdutzten Pressefotografen! Das Stadion hält kollektiv den Atem an. Doch nach ein paar bürstenden Handgriffen klettert `{sp1}` unverletzt aus dem Graben hervor, schüttelt sich die lockige Mähne und grinst ins Publikum, während Schiedsrichter `{sp3}` die Situation an der Seitenlinie beruhigt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_gelb_15',
  ),
  226 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>🤕 DOPPELTES PECH! Er liegt verletzt am Boden – und kriegt einen Querschläger an den Kopf!</strong> Man soll ja im Stadion nicht lachen, aber bei diesem absurden Slapstick-Moment kann sich kaum ein Zuschauer halten! Nach einem Zweikampf liegt Verteidiger `{sp1}` mit schmerzverzerrtem Gesicht zwei Meter neben der Seitenauslinie im Toraus und wartet auf die herbeieilenden Physiotherapeuten. Das Spiel läuft jedoch kurz weiter: An der Sechzehnerkante will Mittelfeldmann `{sp2}` die Kugel mit dem Vollspann nach vorne schlagen, trifft das Leder jedoch völlig unglücklich mit dem Außenrist. Der abgefälschte Querschläger zischt flach über den Boden und knallt dem am Boden liegenden `{sp1}` mit 80 km/h direkt an den Hinterkopf! `{sp1}` reißt die Augen auf, greift sich mit beiden Händen an die Schläfe und kann sein doppeltes Pech kaum fassen, während sein eigener Trainer `{tr1}` an der Linie verzweifelt grinsend den Kopf schüttelt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_40',
  ),
  227 => 
  array (
    'aktion' => 'Freistoss_Tor',
    'nachricht' => '<strong>🎯 DER 22-METER-ZIRKEL ÜBER DIE MAUER! Millimetergenau ins Kreuzeck gezirkelt!</strong> Ruhe im weiten Rund, alle Blicke richten sich auf den ruhenden Ball! Exakt 22 Meter Torentfernung in halblinker Position. Spezialist `{sp1}` atmet tief durch, nimmt vier gemessene Schritte Anlauf und streichelt die Kugel mit der rechten Innenseite mit perfektem Effet über die Köpfe der Sechs-Mann-Mauer hinweg. Die Kugel senkt sich wie ein Stein im allerletzten Moment, knallt an die Unterkante des rechten Lattenkreuzes und zappelt im Netz! Torhüter `{sp2}` macht noch zwei Schritte nach links, streckt sich vergeblich im Flug, segelt aber ins Leere – an dieses Kunstleder wäre heute kein Torwart der Welt herangekommen! Ein Freistoß-Traumtor aus dem Lehrbuch!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_freistoss_tor_7',
  ),
  228 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🚀 37,6 KM/H ÜBERSCHALL-TEMPO! Er rennt der gesamten Abwehrkette auf 60 Metern davon!</strong> Meine Damen und Herren, schnallen Sie sich an – hier bricht gerade ein menschlicher Düsenjet durch die Schallmauer! Am eigenen Sechzehner nimmt Angreifer `{sp1}` den Ball auf und drückt das Gaspedal komplett durch das Bodenblech. Mit einer atemberaubenden Topspeed von gemessenen 37,6 km/h fliegt er über den Rasen! Verteidiger `{sp2}` versucht verzweifelt Schritt zu halten, hechelt aber nach zehn Metern mit schlotternden Knien fünf Meter hinterher! Auch Abwehrhüne `{sp3}` greift im Vollsprint mit beiden Händen ins Trikot, kann `{sp1}` aber nicht halten – der Stürmer zieht ihn einfach mit! Im gegnerischen Sechzehner reißt `{sp3}` ihn schließlich von hinten mit einer Notgrätsche um. Schiedsrichter `{sp4}` zeigt sofort auf den Punkt: Elfmeter! Was für eine Demonstration roher, brutaler Geschwindigkeit!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_81',
  ),
  229 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>⚡ 36,9 KM/H MONSTER-SOLO! Abwehrchef distanziert und den Keeper auf den Rasen gesetzt!</strong> Reiben Sie sich die Augen, das ist eine historische Demontage der gegnerischen Hintermannschaft! Nach einem weiten Steilpass schaltet Flügelstürmer `{sp1}` den Turbo ein und fegt mit unglaublichen 36,9 km/h über den Flügel. Abwehrchef `{sp2}` sprintet um sein Leben, doch `{sp1}` zieht ihm auf 40 Metern locker zehn Meter ab! Frei vor Torhüter `{sp3}` behält `{sp1}` die Ruhe einer Kobra: Er täuscht den schnellen Schuss an, zieht den Ball mit der linken Sohle blitzschnell zur Seite – und Keeper `{sp3}` rutscht völlig hilflos auf dem Hosenboden ins Leere! Mit dem linken Vollspann schiebt `{sp1}` die Kugel seelenruhig an zwei herangerutschten Verteidigern vorbei ins leere Tor! Pure Perfektion im Hochgeschwindigkeitstempo!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_82',
  ),
  230 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>🦁 VOM RASEN WIEDERAUFERSTANDEN! Nach Foul auf allen Vieren gekrabbelt und aus spitzem Winkel getroffen!</strong> Was für ein unbändiger Wille, was für ein Kämpferherz, das Stadion rastet komplett aus! Stürmer `{sp1}` wird am Sechzehnereck vom heraustorpedierenden Torwart `{sp2}` rüde mit beiden Fäusten abgeräumt und knallt der Länge nach auf den Rasen. Jeder andere Spieler würde liegenbleiben und schreiend einen Elfmeter fordern. Doch nicht `{sp1}`! Wie ein besessenes Raubtier rappelt er sich auf allen Vieren hoch, krabbelt zwei Meter über das Gras, springt auf die Beine und erläuft die Kugel noch einen Millimeter vor der Torauslinie! Mit einer explosiven Körpertäuschung lässt er den heranstürzenden Verteidiger `{sp3}` ins Toraus segeln und schlenzt den Ball aus schier unmöglichem, spitzestem Winkel mit der rechten Innenseite vorbei am Pfosten ins verwaiste Netz! Die Fans reißen vor Begeisterung fast die Zäune ein!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_41',
  ),
  231 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🦚 DIE TORLINIEN-DEMÜTIGUNG! Er stoppt den Ball auf der Linie mit der Sohle und wartet auf den Verteidiger!</strong> Das grenzt an fußballerische Majestätsbeleidigung und bringt das Blut der gegnerischen Fans zum Kochen! Nach einem feinen Doppelpass umkurvt `{sp1}` den herauseilenden Torhüter `{sp2}` mit Leichtigkeit und spaziert völlig mutterseelenallein auf das verwaiste Tor zu. Doch anstatt das Ding einfach einzunetzen, stoppt `{sp1}` die Kugel exakt einen Zentimeter vor der Torlinie mit den Stollen der rechten Sohle ab! Er stemmt die Hände in die Hüften, dreht sich grinsend zur gegnerischen Fankurve um und wartet provokant, bis Abwehrmann `{sp3}` im Vollsprint mit einer Verzweiflungsgrätsche heranfliegt. Erst als `{sp3}` heranrauscht, tippt `{sp1}` das Leder mit der rechten Hacke lässig über die weiße Linie ins Netz! Ein Pfeifkonzert der Extraklasse bricht los, während `{sp3}` wie eine Furie auf den Torschützen zustürmt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_83',
  ),
  232 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>🧠 150-IQ-FREISTOSS-TRICK! Während alle auf den Schuss warten, schleicht er sich frei vors Tor!</strong> Man reibt sich verwundert die Augen, was für eine genial einstudierte Freistoß-Variante! 18 Meter vor dem Gehäuse in zentraler Position formiert sich eine dichte Sechs-Mann-Mauer. Alle rechnen mit dem direkten Vollspann-Hammer von Freistoßschütze `{sp1}`. Doch während `{sp1}` konzentriert Anlauf nimmt, löst sich Mittelfeldstratege `{sp2}` mit aufreizender Lässigkeit aus dem Strafraumgewühl, spaziert scheinbar desinteressiert hinter die Mauer – und wird im perfekten Moment von `{sp1}` mit einem zuckerweichen, getarnten Flachpass mit dem rechten Innenrist genau in die Gasse bedient! Die gesamte gegnerische Abwehr starrt wie hypnotisiert auf den Ball und realisiert den Betrug viel zu spät. `{sp2}` taucht völlig blank vor Torwart `{sp3}` auf und schiebt das Leder mit der rechten Innenseite eiskalt ins kurze Eck! Taktischer Geniestreich auf Champions-League-Niveau!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_30',
  ),
  233 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🦏 DER 99-STRENGTH-SCHULTERCHECK! Der Verteidiger prallt am Muskelberg ab und fliegt drei Meter weit!</strong> Meine Güte, das war keine Kollision, das war ein Auffahrunfall mit einer meterhohen Betonwand! An der Mittellinie schirmt Stürmer-Koloß `{sp1}` das Leder mit dem breiten Rücken und dem linken Standbein ab. Verteidiger `{sp2}` kommt mit mörderischem Tempo von hinten angerauscht, will `{sp1}` den Ball wegzuspitzeln und rammt seinen gesamten Oberkörper in die Rippen des Angreifers. Doch `{sp1}` zuckt nicht einmal mit der Wimper – stattdessen prallt `{sp2}` wie ein Flummi an der Muskelmasse ab, hebt förmlich ab und fliegt drei Meter rückwärts durch die Luft auf den Rücken! Das gesamte Stadion stöhnt laut auf, `{sp2}` bleibt benommen im Gras liegen und blickt flehend zum Schiedsrichter. Doch Referee `{sp3}` breitet ungerührt beide Arme aus: Weiterspielen, absolut sauber mit dem Körper gearbeitet!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_84',
  ),
  234 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🤦 STOLLEN-TRITT AN DIE SCHLÄFE DES EIGENEN MANNES! Er knockt den Mitspieler im Fünfmeterraum aus!</strong> Halten Sie sich die Augen zu, dieses Slapstick-Unglück kann man in keinem Drehbuch erfinden! Nach einer Ecke von `{sp1}` springt Innenverteidiger `{sp2}` am Fünfmeterraum zum Kopfball hoch. Doch im Überschwang verliert `{sp2}` völlig die Koordination, reißt das rechte Bein im unkontrollierten Kung-Fu-Stil weit nach oben – und trifft seinen eigenen Teamkollegen `{sp3}` mit den messerscharfen Eisenstollen der Schuhferse voll an der Schläfe! `{sp3}` sackt wie vom Blitz getroffen auf die Knie, hält sich die blutende Stirn und brüllt seinen eigenen Abwehrchef mit hochrotem Kopf vor Wut und Schmerz an! Der Schiedsrichter unterbricht sofort die Partie, während die gegnerischen Stürmer fassungslos den Kopf schütteln – man muss sich heute nicht einmal vor dem Gegner fürchten, die eigene Abwehr ist gefährlicher!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_85',
  ),
  235 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🤡 ER GRÄTSCHT SEINEN EIGENEN MANN UM! Slapstick-Chaos im Fünfmeterraum führt zum Gegentor!</strong> Das ist pure Comedy im Sechzehner, Slapstick in Reinkultur! Bei einer gefährlichen Hereingabe von `{sp1}` bricht in der Abwehr von `{ma1}` die totale Panik aus. Innenverteidiger `{sp2}` will die Kugel hektisch wegschlagen, stolpert aber über die eigenen Beine, greift im Fallen nach hinten – und reißt mit beiden Händen seinen eigenen Linksverteidiger `{sp3}` zu Boden! Beide Abwehrmänner kugeln wie zwei Mehlsäcke über den Rasen und begraben sich gegenseitig im Fünfmeterraum! Der heranstürmende Angreifer `{sp4}` traut seinen Augen kaum, nimmt die freiliegende Kugel dankend mit der rechten Innenseite an und schiebt seelenruhig aus vier Metern ins völlig verwaiste Tor ein! `{sp2}` und `{sp3}` starren sich am Boden liegend entgeistert an – ein Gegentor, das weltweit durch alle Pannen-Shows geistern wird!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_86',
  ),
  236 => 
  array (
    'aktion' => 'Torschuss_Latte',
    'nachricht' => '<strong>💥 130-KM/H-ELFMETER ZERFETZT DIE NETZKAMERA! Ein Raketenstrahl genau ins Lattenkreuz!</strong> Was für eine brachiale Urgewalt, hier flog kein Ball, hier flog eine Cruise Missile! Nach dem Elfmeterpfiff legt sich Abwehrhüne `{sp1}` die Kugel auf den Kreidepunkt. Fünf Schritte Anlauf, kein Verzögern, kein Täuschen: Mit dem rechten Vollspann prügelt er das Leder mit unfassbaren 130 km/h auf das Tor! Torhüter `{sp2}` taucht zwar ins rechte Eck ab, doch der Ball schlägt mit einer solchen Wucht im Lattenkreuz ein, dass die im Netz montierte TV-Spezialkamera in tausend Plastikteile zerspringt! Das Tornetz wird meterweit nach hinten gerissen, die Linse fliegt durch den Strafraum! `{sp1}` dreht sich jubelnd ab und deutet auf seine Ohren – ein Elfmeter wie ein Erdbeben, an dem jeder Torwart der Welt sich die Knochen gebrochen hätte!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_torschuss_latte_4',
  ),
  237 => 
  array (
    'aktion' => 'Verletzung',
    'nachricht' => '<strong>⚠️ HORROR-STURZ ÜBER DIE LED-BANDE! Er überschlägt sich rückwärts und schlägt ungebremst auf Beton auf!</strong> Oh nein, Schiedsrichter `{sp3}` winkt sofort panisch die Betreuer und Notärzte herbei, das sah absolut grauenhaft aus! An der Seitenauslinie will Flügelstürmer `{sp1}` einen hohen Flugball im Rückwärtslauf mit der Brust annehmen. Er blickt nur nach oben zum Ball, verliert völlig die Orientierung und prallt mit den Kniekehlen rückwärts ungebremst gegen die hohe, harte Kante der elektronischen Werbebande! `{sp1}` überschlägt sich wie eine Puppe kopfüber rückwärts und stürzt mit dem gesamten Körpergewicht auf den harten Betonboden hinter der Bande! Seine Mitspieler `{sp2}` und `{sp4}` rennen sofort schreiend hin und schlagen die Hände vors Gesicht – `{sp1}` hat sich den Ellenbogen schwer verdreht und krümmt sich vor Schmerzen! Das gesamte Stadion spendet aufmunternden Applaus, als der Pechvogel schließlich unter Tränen auf einer Trage vom Platz transportiert wird.',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_verletzung_7',
  ),
  238 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🕳️ WO IST DER TORSCHÜTZE HIN?! Er springt über die Bande und verschwindet spurlos im Stadiongraben!</strong> Erst das Traumtor, dann der größte Slapstick-Jubel aller Zeiten! Nach einem herrlichen Schlenzer zum Führungstreffer dreht Stürmer `{sp1}` völlig durch vor Freude, sprintet mit ausgebreiteten Armen auf die Fankurve zu und setzt zu einem artistischen Hürdensprung über die Werbebande an. Doch was er nicht wusste: Direkt hinter der Bande befindet sich ein zwei Meter tiefer Sicherheitsgraben, der von einer grauen Werbeplane verdeckt ist! `{sp1}` springt ab – und verschwindet wie von Zauberhand spurlos im Erdboden! Die nachrückenden Teamkollegen `{sp2}` und `{sp3}` stoppen abrupt an der Bande, blicken völlig entgeistert nach unten in das schwarze Loch und können vor Lachen kaum an sich halten. Zehn Sekunden später taucht ein grinsender Kopf von `{sp1}` mit hochgestrecktem Daumen aus der Plane auf – der Jubel des Jahres, der im gesamten Stadion für schallendes Gelächter sorgt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_87',
  ),
  239 => 
  array (
    'aktion' => 'Verletzung',
    'nachricht' => '<strong>💔 DAS KNIE WEGGEKNICKT! Ohne Fremdeinwirkung bricht der Spielmacher in Tränen aus!</strong> Ein Schockmoment, bei dem jedem Fan im Stadion das Herz blutet, absolute Stille legt sich über die Ränge! Bei einer scheinbar harmlosen Ballannahme mit der Brust federt Mittelfeldjuwel `{sp1}` den Ball ab, will mit dem linken Fuß antreten – doch sein rechtes Standbein bleibt mit den Stollen tückisch im nassen Rasen hängen! Das rechte Knie knickt unnatürlich nach innen weg. Man spürt das dumpfe Geräusch förmlich bis auf die Tribüne! `{sp1}` sackt vornüber auf den Rasen, greift sich mit schmerzverzerrtem Gesicht an das Gelenk und schlägt vor purer Verzweiflung und Wut wieder und wieder mit den Fäusten auf den Boden! Die Tränen schießen ihm in die Augen, während die Physiotherapeuten sofort das Kreuzband-Zeichen zur Trainerbank signalisieren. Das Saisonaus droht, was für eine menschliche und sportliche Tragödie!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_verletzung_8',
  ),
  240 => 
  array (
    'aktion' => 'Verletzung',
    'nachricht' => '<strong>🚑 DER BRUTALE KNIE-RAMMSTOSS! Nach Treffer in den Rücken schreit der Superstar vor Schmerzen!</strong> Entsetzen und blanke Wut kochen auf den Rängen über, das war ein mörderischer Einstieg von hinten! Ein hoher Ball fliegt in Richtung Mittellinie, Angreifer `{sp1}` schirmt das Leder mit der Brust ab. Doch Abwehrspieler `{sp2}` springt mit voller Anlauf-Wucht von hinten heran und rammt sein spitzes Knie mit brachialer Wucht ungebremst mitten in die Lendenwirbelsäule von `{sp1}`! `{sp1}` bricht wie vom Blitz getroffen vornüber zusammen, prallt ungebremst mit dem Gesicht auf den Rasen und stößt einen gellenden Schrei aus! Er kann sich keinen Millimeter mehr rühren, windet sich unter Tränen und hält die Hand an den unteren Rücken. Schiedsrichter `{sp3}` eilt heran, die Sanitäter sprinten mit der Halskrause und der Vakuummatratze auf das Spielfeld. Schockstarre auf der Bank – die bange Frage lautet: Ist da etwas an der Wirbelsäule gebrochen?!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_verletzung_9',
  ),
  241 => 
  array (
    'aktion' => 'Verletzung',
    'nachricht' => '<strong>😭 SCHULTER AUSGEKUGELT! Der Judo-Griff zwingt den Torjäger unter Tränen zur Aufgabe!</strong> Das ist das absolute Albtraumszenario für jeden Sportler auf dieser Welt! Im harten Infight hakt Abwehrchef `{sp2}` blitzschnell den rechten Arm von Torjäger `{sp1}` ein, dreht den Körper mit einem klassischen Judo-Hebel ein und reißt `{sp1}` im Fallen mit vollem Schwung zu Boden! `{sp1}` knallt mit der linken Schulter ungebremst mit dem gesamten Körpergewicht auf das Spielfeld. Die Schulter springt sofort mit einem furchtbaren Ruck aus der Gelenkpfanne! `{sp1}` rollt sich auf die Seite, beißt sich in das Trikot und versucht verzweifelt weiterzuspielen. Doch nach zwei Metern bricht er weinend zusammen – die Schulter hängt schlaff herab, nichts geht mehr! Unter Standing Ovations und mit Trikot über dem tränennassen Gesicht muss der Top-Star das Feld verlassen.',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_verletzung_10',
  ),
  242 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>😢 DIE TRÄNEN DES ANFÜHRERS! Er wirft die Kapitänsbinde auf den Rasen – der Körper streikt!</strong> Ein herzergreifender Moment, der Millionen Fußballfans weltweit zu Tränen rührt! Nach einem heftigen Knie-Zusammenprall an der Mittellinie mit `{sp2}` überdehnt sich das Knie von Superstar `{sp1}` extrem. Zweimal lässt er sich an der Seitenlinie mit dicken Tape-Verbänden behandeln, beißt auf die Zähne und humpelt wie ein verwundeter Krieger zurück auf das Spielfeld. Doch als er nach einem Zuspiel antreten will, knickt das Knie erneut weg! `{sp1}` sackt auf die Knie, schlägt beide Hände vors Gesicht und bricht in hemmungsloses Weinen aus. Voller Wut und Frustration reißt er sich die Kapitänsbinde vom Oberarm und schleudert sie auf den Rasen. Selbst die gegnerischen Fans erheben sich zu aufmunterndem Beifall, als der sichtlich gebrochene Anführer auf der Trage vom Platz getragen wird.',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_88',
  ),
  243 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>😱 DIE SEHNE GERISSEN BEIM ÜBERSTEIGER! Ein markerschütternder Schrei stoppt das gesamte Spiel!</strong> Schrecksekunde, die einem das Blut in den Adern gefrieren lässt – das gesamte Stadion verstummt von einer Hundertstelsekunde auf die andere! Ausnahmedribbler `{sp1}` setzt 25 Meter vor dem Tor zu seinem gefürchteten doppelten Übersteiger an. Doch genau im Moment der Richtungsänderung, als das gesamte Körpergewicht auf das rechte Standbein drückt, reißt die Patellasehne mit einem dumpfen Knall ab! Ein markerschütternder, gellender Schrei hallt über den Platz. `{sp1}` stürzt vornüber auf den Rasen, greift sich mit beiden Händen an die völlig verschobene Kniescheibe und wälzt sich in unerträglichen Schmerzen! Sogar Gegenspieler `{sp2}`, der ihn eigentlich stellen wollte, schlägt geschockt beide Hände an den Kopf und ruft mit aufgerissenen Augen panisch die Sanitäter herbei! Ein tragischer Moment, der die Karriere des Superstars auf der Kippe stehen lässt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_31',
  ),
  244 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🌈 DER RAINBOW-FLICK AN DER ECKFAHNE! Er lupft die Kugel mit beiden Fersen über den Kopf des Verteidigers!</strong> Was für eine unfassbare brasilianische Zaubershow, das ist die absolute Höchststrafe für jeden Abwehrspieler! An der linken Eckfahne stellt Verteidiger `{sp2}` den ballführenden `{sp1}` eng am Körper. Doch anstatt abzuspielen, klemmt `{sp1}` das Leder blitzschnell zwischen den rechten Knöchel und die linke Ferse, rollt die Kugel am Standbein hoch und schnippt das Spielgerät mit beiden Hacken im vollen Sprung im hohen Regenbogen-Bogen über den Kopf des völlig erstarrten `{sp2}` hinweg! Das Publikum schreit vor Begeisterung auf! `{sp2}` dreht sich wie betäubt um, während `{sp1}` den Ball auf der anderen Seite mit der linken Schuhspitze butterweich aus der Luft saugt und unwiderstehlich in den Strafraum zieht!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_89',
  ),
  245 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>🧊 DER EISKALT-TRICK IM STAND! Ein Hüftwackler mit links schickt den Verteidiger ins Leere!</strong> Schauen Sie sich diese aufreizende Eleganz an, das grenzt an fußballerische Hypnose! An der rechten Sechzehnerkante stoppt Ausnahmekönner `{sp1}` den Ball abrupt mit der linken Sohle ab und bleibt völlig regungslos stehen. Kein Schritt vor, kein Schritt zurück – pure Ruhe vor dem Sturm. Verteidiger `{sp2}` lauert abwartend, doch mit einer winzigen, blitzartigen Gewichtsverlagerung nach links täuscht `{sp1}` den Antritt an, schiebt die Kugel mit dem linken Außenrist nach rechts vorbei und lässt `{sp2}` wie eine Salzsäule erstarren! Mit der linken Innenseite zirkelt `{sp1}` das Leder aus 16 Metern butterweich und zentimetergenau um den Pfosten in den langen oberen Knick! Ein Geniestreich der puren Körpertäuschung!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_32',
  ),
  246 => 
  array (
    'aktion' => 'Zweikampf',
    'nachricht' => '<strong>🦘 DER GAZELLE-HÜPFER ÜBER DIE BLUTGRÄTSCHE! Er chippt den Ball und springt über die Stollen!</strong> Mit vollem Anlauf und Schaum vor dem Mund rauscht Außenverteidiger `{sp2}` mit einer Fünf-Meter-Rasenfräse heran, um Flügelflitzer `{sp1}` an der Außenlinie kompromisslos abzuräumen. Doch `{sp1}` hat die Augen überall: Im Bruchteil einer Sekunde tippt er die Kugel mit der rechten Schuhspitze ganz zart nach oben an, zieht beide Beine in die Luft und segelt mit einem schwerelosen Gazellensprung elegant über die herangerauschten Stollen von `{sp2}` hinweg! Während `{sp2}` fluchend auf dem Bauch durch die Coaching-Zone rutscht, landet `{sp1}` federleicht auf beiden Füßen, nimmt den Ball noch im Aufkommen mit der linken Sohle mit und treibt den Konter an! Schiedsrichter `{sp3}` eilt herbei und zeigt dem entnervten Grätscher nachträglich die Gelbe Karte!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_zweikampf_10',
  ),
  247 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🍌 DER TRIVELA-LASER DURCH VIER BEINE! Eine Außenrist-Banane hebelt die gesamte Abwehrkette aus!</strong> Zungenschnalzen auf allen Rängen, für diesen Pass gehört dem Vorlagengeber ein Denkmal gebaut! 25 Meter vor dem Tor scheint für `{sp1}` jede Lücke dicht zu sein, die gegnerische Abwehrkette steht kompakt in zwei Viererreihen. Doch mit einer brillanten Trivela-Technik schneidet `{sp1}` den Ball mit dem linken Außenrist mit mörderischem Drall an! Die Kugel nimmt eine schier physikalisch unmögliche Bananenkurve um zwei Gegenspieler herum, zischt haargenau durch die Hosenträger des herangrätschenden Abwehrchefs und landet millimetergenau auf dem Schlappen des gestarteten `{sp2}`! `{sp2}` muss aus sechs Metern nur noch die rechte Schuhinnenseite hinhalten, um zur Führung einzuschieben! Ein Pass wie ein Kunstwerk, das die gegnerische Abwehr schwindelig zurücklässt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_90',
  ),
  248 => 
  array (
    'aktion' => 'Karte_gelb',
    'nachricht' => '<strong>🚨 STOLLEN TREFFEN DEN HALS DES KEEPERS! Torwart ringt nach Zusammenprall nach Luft!</strong> Ein furchtbarer Schreckmoment, bei dem das Blut in den Adern gefriert! Torhüter `{sp2}` stürmt mutig aus seinem Kasten und hechtet am Elfmeterpunkt nach der freien Kugel. Angreifer `{sp1}` sprintet mit Höchstgeschwindigkeit heran, will im Sprung über den Schlussmann hinwegsetzen, bleibt aber mit den harten Stollen der rechten Schuhspitze am Kehlkopf und an der Wange von `{sp2}` hängen! Der Torhüter klatscht regungslos auf den Rasen, greift sich mit aufgerissenen Augen an den Hals und ringt sichtlich nach Sauerstoff! Schiedsrichter `{sp3}` pfeift die Partie auf der Stelle ab, die Notärzte rennen mit der Halskrause und der Sauerstoffmaske auf das Feld. `{sp1}` steht kreidebleich daneben und beteuert seine Unschuld – Schiedsrichter `{sp3}` zeigt ihm Gelb für dieses fahrlässige Einsteigen, während das gesamte Stadion für den schwer benommenen Keeper applaudiert!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_gelb_16',
  ),
  249 => 
  array (
    'aktion' => 'Torschuss_Pfosten',
    'nachricht' => '<strong>💥 MIT DEM KOPF AN DEN PFOSTEN GEKNALLT! Heroische Glanztat endet mit blutender Platzwunde!</strong> Was für eine übermenschliche Rettungstat, aber mit absolut schmerzhaften Folgen! Aus 18 Metern feuert `{sp1}` einen tückischen Flatterball mit dem rechten Vollspann auf das linke Eck. Torwart `{sp2}` hebt wie eine Feder ab, fliegt waagerecht durch die Luft und lenkt das Leder mit den Fingerspitzen der rechten Hand um den Pfosten! Doch durch den gewaltigen Schwung prallt `{sp2}` ungebremst mit der Schläfe frontal gegen den massiven Aluminium-Pfosten! Ein lautes, metallisches Scheppern hallt durch das Stadion. Der Keeper taumelt ins Netz und sackt benommen zusammen, während Blut aus einem Cut über der Augenbraue fließt. Die gegnerischen Stürmer eilen sofort herbei und stützen den Helden, während die Fankurve seinen Namen skandiert – pure Aufopferung für die Mannschaft!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_torschuss_pfosten_6',
  ),
  250 => 
  array (
    'aktion' => 'Verletzung',
    'nachricht' => '<strong>🚑 DER KEEPER ZERRT SICH BEIM ABSCHLAG! Er bricht zusammen – und der Ball rollt zum Gegner!</strong> Man traut seinen Augen kaum, so viel Pech kann ein einzelner Spieler gar nicht haben! Torhüter `{sp1}` will einen weiten Befreiungsschlag mit dem rechten Vollspann nach vorne dreschen. Doch mitten in der vollen Durchzugsbewegung schießt ihm die Hexe in den Oberschenkel: Mit einem lauten Schrei fasst er sich an die Rückseite des Oberschenkels, lässt das Bein einknicken und schlägt der Länge nach vornüber auf den Rasen! Die Kugel rollt kraftlos nur zwanzig Meter weit genau vor die Füße von Mittelstürmer `{sp2}`! Das Tor ist völlig verwaist, der Keeper liegt zwanzig Meter entfernt mit schmerzverzerrter Fratze am Boden. `{sp2}` schaut kurz auf, behält die Nerven und schiebt das Leder mit der linken Innenseite ins leere Gehäuse – während die Ersatzbank von `{ma1}` tobt und lautstark Fairplay einfordert!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_verletzung_11',
  ),
  251 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>🥋 DER KARATE-KICK AUS DER LUFT! Mit der Hacke auf Kopfhöhe serviert er die Traum-Vorlage!</strong> Meine Damen und Herren, das ist kein gewöhnlicher Fußballer, das ist ein schwarzer Gürtel auf Stollenschuhen! Ein hoher Flugball senkt sich 20 Meter vor dem Tor herab. Der hochgewachsene Ausnahmestürmer `{sp1}` springt mit dem Rücken zum Kasten in die Luft, vollführt einen perfekten Taekwondo-Spagat in Kopfhöhe und leitet das Leder mit der rechten Hacke volley und mit millimetergenauer Präzision über zwei verdutzte Innenverteidiger hinweg weiter! Der Ball fällt Angreifer `{sp2}` maßgeschneidert auf den linken Schlappen. `{sp2}` fackelt nicht lange und jagt das Spielgerät per Direktabnahme mit 115 km/h unter die Latte! Ein artistischer Zirkustrick aus der Luft, den weltweit nur eine Handvoll Spieler überhaupt beherrschen!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_33',
  ),
  252 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🧠 GENIESTREICH OHNE BALLBERÜHRUNG! Er lässt ihn durch die Beine rollen – und hebelt alle aus!</strong> Stehende Ovationen für diesen Fußball-Intellekt, das ist Schachgroßmeister-Niveau auf grünem Rasen! Ein strammer Flachpass von `{sp1}` zischt von der linken Außenbahn quer an die Sechzehnerkante. Spielmacher `{sp2}` läuft der Kugel entgegen, holt mit dem rechten Bein weit aus, als wolle er das Ding mit vollem Spann ins Kreuzeck nageln. Gleich drei Abwehrspieler und der Keeper werfen sich panisch in die Schussbahn! Doch im letzten Sekundenbruchteil zieht `{sp2}` das Bein weg, spreizt die Oberschenkel und lässt den Ball einfach durch die Hosenträger rollen, ohne ihn auch nur mit einer Faser zu berühren! Die gegnerische Defensive rutscht geschlossen ins Leere! Dahinter steht `{sp3}` völlig frei, nimmt Maß und schiebt das Leder mit der rechten Innenseite seelenruhig ins verwaiste Eck! Ein Jahrhundert-Assist, ohne den Ball einmal berührt zu haben!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_91',
  ),
  253 => 
  array (
    'aktion' => 'Zweikampf',
    'nachricht' => '<strong>🛡️ DIE HELDENHAFTESTE RETTUNGSTAT DER SAISON! Trotz gerissenem Muskel klärt er per Flugkopfball am Boden!</strong> Was für eine unfassbare, heroische Aufopferung für das Team, das gesamte Stadion verneigt sich ehrfürchtig! Bei einem gegnerischen Konter sprintet Abwehrkante `{sp1}` im mörderischen 34-km/h-Tempo dem enteilten Stürmer `{sp2}` hinterher. Plötzlich schießt ein grausamer Muskelbündelriss in seinen Oberschenkel – man sieht genau, wie das Bein versagt! Doch anstatt abzustoppen, wirft `{sp1}` im Vorwärtsstürzen seinen gesamten Körper im Tiefflug mit dem Kopf voran in die Beine des Gegners! Mit der Stirn spitzelt er die Kugel in allerletzter Millisekunde vom Schlappen des schussbereiten `{sp2}` ins Toraus! Das Tor ist gerettet, doch `{sp1}` schlägt regungslos mit dem Gesicht auf den Rasen auf und krümmt sich vor unerträglichen Muskelschmerzen. Mit tosenden Standing Ovations und Tränen in den Augen wird der heroische Krieger auf der Trage vom Platz getragen!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_zweikampf_11',
  ),
  254 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🧲 DER KUNG-FU-MAGNETFUSS! Einen 50-Meter-Flugball saugt er mit der Schuhspitze auf Kopfhöhe ab!</strong> Schauen Sie ganz genau hin, das widerspricht allen Gesetzen der Schwerkraft! Aus der eigenen Abwehr schlägt `{sp1}` einen 50-Meter-Befreiungsschlag hoch in den Abendhimmel. Flügelzauberer `{sp2}` blickt nach oben, springt mit dem rechten Bein ab und reißt das linke Bein im akrobatischen Kung-Fu-Stil auf Kopfhöhe kerzengerade nach oben! Genau im Moment des Kontakts federt er den fallenden Ball mit der äußersten linken Schuhspitze hauchzart ab. Die Kugel fällt wie eine Feder senkrecht zu Boden und bleibt exakt auf dem Rasen liegen – kein Zentimeter Verspringen, keine Sekunde Verzögerung! Gegenspieler `{sp3}` stoppt fassungslos ab und schüttelt ungläubig den Kopf, während `{sp2}` das Leder geschmeidig mitnimmt und den Konter einleitet!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_92',
  ),
  255 => 
  array (
    'aktion' => 'Torschuss_abgewehrt',
    'nachricht' => '<strong>🤦 DER ABSTOSS-ALBTRAUM DES KEEPERS! Der Stürmer spitzelt ihm den Ball im Fünfer vom Schlappen!</strong> Oh nein, oh nein, schalten Sie die Kameras ab – das ist der Albtraum eines jeden Schlussmanns! Torhüter `{sp2}` bekommt einen simplen Rückpass, lässt sich aufreizend viel Zeit und will das Spielgerät lässig mit dem rechten Innenrist nach vorne schlagen. Doch Angreifer `{sp1}` hat die Falle gewittert, pirscht sich im toten Winkel im Vollsprint heran und wirft sich im Moment des Abschlags mit der rechten Sohle in die Flugbahn! Der Ball prallt mit voller Wucht von `{sp1}`s Stollenschuh ab, trudelt butterweich an die Fünfmeterkante – und `{sp1}` schiebt das Leder mit dem linken Fuß seelenruhig über die weiße Linie ins verwaiste Tor! Keeper `{sp2}` schlägt beide Hände an den Kopf und sackt auf die Knie – so ein fataler Leichtsinnsfehler im eigenen Sechzehner!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_torschuss_abgewehrt_5',
  ),
  256 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🦈 DER KOPF-TAUCHER IM GRAS! Er hechtet mit dem Kopf voran in die heranfliegenden Stollen!</strong> Bei diesem Anblick stockt jedem Zuschauer der Atem, so viel Todesmut sieht man selten auf einem Sportplatz! Nach einem harten Zweikampf liegt Mittelfeldkämpfer `{sp1}` der Länge nach auf dem Rasen. Gegenspieler `{sp2}` holt an der Auslinie voll aus, um den Ball mit dem Vollspann nach vorne zu schlagen. Anstatt den Kopf einzuziehen, hechtet `{sp1}` im Liegen wie ein Hai mit der Stirn voran flach über das Gras direkt in die Schussbahn! Mit der Stirn spitzelt er die Kugel fünf Zentimeter über der Grasnarbe ins Seitenaus – haarscharf an den herabsausenden Eisenstollen von `{sp2}` vorbei! Das gesamte Stadion springt geschlossen von den Sitzen auf, die Fankurve skandiert ekstatisch seinen Namen für diesen absolut furchtlosen, heldenhaften Einsatz!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_93',
  ),
  257 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>🤸 DAS MILLIMETER-WUNDER PER FALLRÜCKZIEHER! Auf der Torlinie aus dem Winkel gekratzt!</strong> Schalten Sie die Torlinientechnik und die Super-Zeitlupe ein, das grenzt an ein physikalisches Wunder! Stürmer `{sp1}` lupft das Leder gefühlvoll über den herausstürzenden Torwart hinweg. Der Ball senkt sich unaufhaltsam in Richtung der weißen Torlinie, die gegnerische Bank jubelt bereits lautstark! Doch da fliegt Innenverteidiger `{sp2}` im mörderischen Rückwärtssprint herbei: Genau im Moment, als der Ball die Linie überqueren will, wirft `{sp2}` die Beine horizontal in die Luft und jagt die Kugel per artistischem Fallrückzieher mit dem rechten Vollspann mit einem brachialen Scherenschlag aus dem Knick! Der Ball fliegt weit aus der Gefahrenzone, die Torlinientechnik-Smartwatch des Referees bleibt stumm: KEIN TOR – zwei Millimeter vor der Linie gerettet! Ein absolutes Jahrhundert-Abwehrmanöver!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_42',
  ),
  258 => 
  array (
    'aktion' => 'Torschuss_abgewehrt',
    'nachricht' => '<strong>🦁 MIT DEM VEREINSWAPPEN AUF DER TORLINIE GEBLOCKT! Er wirft die bloße Brust in den Schuss!</strong> Reiben Sie sich die Augen, das ist die personifizierte Vereinstreue und pure Hingabe für die Mannschaft! Nach einem Querpass ist Torhüter `{sp1}` bereits am Boden geschlagen, das Gehäuse steht sperrangelweit offen. Stürmer `{sp2}` zieht aus vier Metern mit dem rechten Vollspann voll ab – der Treffer scheint zu tausend Prozent sicher! Doch wie eine unüberwindbare Wand hechtet Abwehrkapitän `{sp3}` im letzten Wimpernschlag auf die weiße Torlinie, reißt die Arme hinter den Rücken, um bloß kein Handspiel zu riskieren, und wirft seine nackte Brust direkt in die Schussbahn! Der 110-km/h-Strahl prallt mit einem dumpfen Schlag exakt vom aufgenähten Vereinswappen auf seiner Brust ab und fliegt ins Toraus! `{sp3}` ballt beide Fäuste, brüllt seine Euphorie heraus und küsst das Wappen auf dem Trikot, während die eigenen Fans vor Ehrfurcht toben!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_torschuss_abgewehrt_6',
  ),
  259 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🎩 DER UNSTERBLICHE BERGKAMP-TURN! Den Ball links vorbei geflickt und rechts herum gedreht!</strong> Halten Sie sich fest, das ist eines der genialsten Tore der gesamten Menschheitsgeschichte! Ein scharfer Flachpass von `{sp1}` kommt auf die Strafraumkante. Angreifer `{sp2}` steht mit dem Rücken zum Tor und spürt den Atem von Abwehrchef `{sp3}` im Nacken. Mit einer einzigen, unnachahmlichen Berührung mit dem linken Innenrist schnippt `{sp2}` das Leder links am verdutzten Verteidiger vorbei, dreht seinen eigenen Körper gleichzeitig in einer eleganten Pirouette rechts um `{sp3}` herum und lässt den Abwehrmann wie eine erstarrte Statue im Raum stehen! Auf der anderen Seite fängt `{sp2}` die Kugel wieder ein, schirmt sie mit dem Oberkörper ab und schiebt das Kunstleder mit der rechten Innenseite zentimetergenau flach ins lange Eck! Kommentatoren weltweit ringen nach Worten für diese pure fußballerische Poesie!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_94',
  ),
  260 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🥐 DIE PERFEKTE CROQUETA DURCHS NADELÖHR! Von rechts auf links im Bruchteil einer Sekunde!</strong> Das grenzt an Zauberei auf einem Zehn-Cent-Stück! Im Mittelfeld wird Regisseur `{sp1}` von zwei heranrauschenden Gegenspielern, `{sp2}` und `{sp3}`, gleichzeitig in die Mangel genommen – es scheint keinen Millimeter Platz zu geben. Doch mit der geschmeidigen Eleganz einer Katze packt `{sp1}` seine weltberühmte „La Croqueta“ aus: Ein blitzschneller Stoß mit dem rechten Innenrist nach links, gefolgt von einer sofortigen Weiterleitung mit dem linken Innenrist nach vorne! Im Bruchteil eines Wimpernschlags gleitet er wie flüssiges Quecksilber haargenau durch das Nadelöhr zwischen beiden herangrätschenden Verteidigern hindurch, die sich gegenseitig über den Haufen rennen! Völlig frei serviert `{sp1}` das Leder per Steilpass in den Sechzehner – Lehrbuch-Technik in Vollendung!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_95',
  ),
  261 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🛸 DER DREIFACH-ÜBERSTEIGER GEGEN DEN KEEPER! Ohne den Ball zu berühren, setzt er ihn auf den Hosenboden!</strong> Stehende Ovationen für dieses historische Phänomen, so etwas hat dieser Sport noch nicht gesehen! Nach einem Zuckerpass bricht Ausnahmestürmer `{sp1}` mutterseelenallein durch und steuert im Höchsttempo auf das gegnerische Tor zu. Keeper `{sp2}` stürmt heraus, um den Winkel zu verkürzen. Doch `{sp1}` berührt die Kugel nicht einmal: Eins, zwei, drei pfeilschnelle Übersteiger über das rollende Leder bei maximalem Antrittstempo! Seine Hüfte wackelt wie ein Uhrwerk, Torwart `{sp2}` verliert völlig das Gleichgewicht, fällt wie in Zeitlupe rückwärts auf den Hosenboden und greift ins Leere! `{sp1}` zieht die Kugel mit der linken Sohle lässig am am Boden liegenden Schlussmann vorbei und schiebt mit links seelenruhig ins leere Gehäuse ein! Pure Ehrfurcht im weiten Rund!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_96',
  ),
  262 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>🎩 DER STAND-SOMBRERO ÜBER DEN KOPF! Aus dem Stand hebt er ihn über den heranstürmenden Abwehrmann!</strong> Das ist pure Straßenfußball-Genialität und bringt die Fankurve zum Kochen! An der Seitenlinie nimmt Hüne `{sp1}` einen halbhohen Ball an, dreht sich mit dem Rücken zum Spielfeld und stoppt komplett ab. Außenverteidiger `{sp2}` kommt im aggressiven Vorwärtssprint heran, um `{sp1}` resolut den Schneid abzukaufen. Doch genau im Moment des Zweikampfs tippt `{sp1}` die Kugel mit der äußersten rechten Schuhspitze aus dem Stand gefühlvoll nach oben an – und lupft das Leder im eleganten Bogen millimetergenau über den Kopf des heranstürzenden `{sp2}`! `{sp2}` segelt mit aufgerissenen Augen unter dem Ball hindurch ins Leere, während `{sp1}` sich lässig um 180 Grad dreht, das Spielgerät auf der anderen Seite mit der linken Brust abfedert und mit einem Lächeln auf den Lippen davoneilt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_43',
  ),
  263 => 
  array (
    'aktion' => 'Zweikampf',
    'nachricht' => '<strong>🚀 DIE 50-METER-MONSTERGRÄTSCHE! Aus dem toten Winkel herangesprintet und sauber abgeräumt!</strong> Was für eine übermenschliche athletische Glanztat, das Stadion reibt sich kollektiv ungläubig die Augen! Angreifer `{sp1}` bricht nach einem fatalen Fehlpass an der Mittellinie völlig blank durch, schaltet den Turbo ein und steuert mutterseelenallein auf den Kasten zu – das muss die sichere Führung für `{ma2}` sein! Doch aus 50 Metern Rückstand zündet Innenverteidiger `{sp2}` den Nachbrenner: Mit unfassbaren 36 km/h schmilzt sein Rückstand wie Eis in der Sommersonne, Schritt für Schritt saugt er sich im Vollsprint an die Fersen von `{sp1}` heran! Exakt an der Sechzehnerkante zündet `{sp2}` die perfekte Fluggrätsche: Er gleitet mit ausgestrecktem rechten Bein horizontal über den Rasen und spitzelt die Kugel mit der äußersten rechten Schuhspitze millimetergenau und ohne die geringste Berührung des Gegners vom Fuß von `{sp1}` ins Seitenaus! Angreifer `{sp1}` stolpert verdutzt ins Leere, während die gesamte Auswechselbank von `{ma1}` aufspringt und diese absolute Weltklasse-Rettungstat wie ein eigenes Tor feiert!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_zweikampf_12',
  ),
  264 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🪄 DER ZENTIMETER-LUPFER ÜBER DEN HERAUSSTÜRZENDEN KEEPER! Aus der Luft ins leere Netz vollstreckt!</strong> Stehende Ovationen, werfen Sie Ihre Mützen auf das Spielfeld – das ist fußballerische Haute Couture in Vollendung! Mittelfeldstratege `{sp1}` serviert einen butterweichen Chippass über die gegnerische Abwehrkette genau in den Lauf von `{sp2}`. Schlussmann `{sp3}` stürmt mit vollem Körpereinsatz aus seinem Kasten, wirft sich breitbeinig auf den Rasen und begräbt eigentlich den gesamten Schusswinkel unter sich. Doch anstatt panisch abzuschließen, streichelt `{sp2}` das Kunstleder mit der linken Schuhspitze kaum zwanzig Zentimeter hoch an – ein winziger, federleichter Lupfer, der exakt über die ausgestreckten Fangarme des herabrutschenden Keepers schwebt! Im selben Bewegungsfluss tänzelt `{sp2}` elegant um den am Boden liegenden `{sp3}` herum und jagt die noch in der Luft herabsinkende Kugel mit dem linken Innenrist per Direktabnahme unter die Latte ins verwaiste Netz! Absolute Perfektion, die Gesetze der Hektik einfach außer Kraft gesetzt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_97',
  ),
  265 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>⚡ DER BRUTALE RONALDO-CHOP! Mit dem Innenrist hinter das linke Standbein gekickt!</strong> Da bricht beim Gegenspieler fast die Hüfte durch, welch eine atemberaubende Körpertäuschung bei vollem Tempo! Flügelflitzer `{sp1}` zieht an der linken Außenbahn mit mörderischer Geschwindigkeit nach vorne, dicht bedrängt von Verteidiger `{sp2}`, der im vollen Galopp versucht, die Hereingabe zur Ecke zu blocken. Genau im Moment der höchsten Dynamik springt `{sp1}` mit beiden Beinen minimal ab und schlägt die Kugel mit der Innenseite des rechten Schuhs mit einem messerscharfen „Chop“ hinter seinem linken Standbein hindurch im 90-Grad-Winkel nach innen! Verteidiger `{sp2}` rutscht mit vollem Schwung auf dem nassen Grün komplett aus dem Bild und landet frustriert hinter der Torauslinie, während `{sp1}` mit freier Schussbahn quer vor den Sechzehner zieht und das Leder mit dem rechten Vollspann humorlos auf das kurze Eck zimmert! Lehrfilmreif für jede Fußballschule!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_98',
  ),
  266 => 
  array (
    'aktion' => 'Zweikampf',
    'nachricht' => '<strong>🛑 DIE LETZTE-INSTANZ-RETTUNG AUF DER KREIDELINIE! Im Zurücklaufen mit dem langen Zeh gekratzt!</strong> Der Torschrei liegt tausenden Zuschauern bereits auf den Lippen, die Kugel rollt unaufhaltsam in Richtung der Torlinie! Nach einem Heber über den geschlagenen Schlussmann `{sp1}` scheint der Einschlag besiegelt. Doch Abwehrhüne `{sp2}` gibt keinen einzigen Millimeter verloren, sprintet mit Blick zum eigenen Gehäuse rückwärts hinterher und wirft seinen gesamten Körper im Fallen parallel zur Linie auf das Geläuf! Mit dem allerletzten Aufbäumen streckt `{sp2}` sein langes rechtes Bein aus und wischt den Ball mit den Schraubstollen der Schuhspitze exakt auf der weißen Begrenzungslinie quer aus dem Kasten, bevor die Torlinientechnik-Smartwatch des Schiedsrichters vibrieren kann: KEIN TOR! Der gegnerische Stürmer `{sp3}` schlägt fassungslos die Hände vors Gesicht – das war kein Glück, das war eiserner Abwehrwille pur!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_zweikampf_13',
  ),
  267 => 
  array (
    'aktion' => 'Zweikampf',
    'nachricht' => '<strong>🛡️ DER STAR-STÜRMER IM EIGENEN FÜNFER! 70 Meter nach hinten gesprintet und auf der Linie gerettet!</strong> Reiben Sie sich die Augen, das ist absolute Weltklasse und pure Leidenschaft eines echten Führungsspielers! Nach einem blitzschnellen gegnerischen Konter hebeln die Gäste mit zwei Doppelpässen die gesamte Hintermannschaft von `{ma1}` aus. Stürmer `{sp1}` taucht mutterseelenallein vor dem verwaisten Tor auf und holt mit dem linken Vollspann zum sicheren Torerfolg aus. Doch wer rauscht da wie eine Urgewalt heran? Es ist Ausnahmestürmer `{sp2}`, der nicht etwa an der Mittellinie auf Bälle wartet, sondern 70 Meter im Vollsprint nach hinten geackert ist! Im letzten Wimpernschlag wirft sich `{sp2}` mit einer perfekt getimten Grätsche mit der ausgestreckten rechten Schuhspitze in die Schussbahn, blockt das Geschoss im eigenen Fünfmeterraum und jagt das Leder im Fallen mit dem linken Innenrist resolut ins Seitenaus! Kapitän `{sp3}` eilt herbei, herzt seinen völlig ausgepumpten Torjäger und brüllt dessen Namen in den Hexenkessel – das gesamte Stadion erhebt sich zu tosenden Standing Ovations für diese aufopferungsvolle Defensiv-Tat!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_zweikampf_14',
  ),
  268 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🎯 VOM ABRÄUMER ZUM ZAUBERER! Ballgewinn am Mittelkreis und ein 60-Meter-Außenrist-Laserpass!</strong> Was für eine Demonstration von Spielübersicht und purer Fußballeleganz! Am Mittelkreis lässt sich Mittelstürmer `{sp1}` tief ins Mittelfeld fallen, behauptet seinen bulligen Körper im harten Zweikampf gegen Gegenspieler `{sp2}` und spitzelt ihm das Kunstleder mit der rechten Sohle blitzsauber vom Fuß. Noch im selben Atemzug dreht sich `{sp1}` mit dem Rücken zum gegnerischen Kasten um die eigene Achse, hebt nur für einen winzigen Bruchteil einer Sekunde den Kopf – und schlägt aus dem Stand einen überirdischen 60-Meter-Diagonalpass mit dem rechten Außenrist quer über das gesamte Spielfeld! Der Ball rotiert mit atemberaubendem Effet millimetergenau in den Lauf des durchgestarteten Flügelstürmers `{sp3}`, der das Spielgerät am rechten Sechzehnereck mit dem Spann perfekt aus der Luft pflückt! Die gegnerische Abwehrkette um `{sp4}` steht völlig entblößt da – dieser Pass war pure Weltklasse und seziert die komplette Defensive!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_99',
  ),
  269 => 
  array (
    'aktion' => 'Torschuss_gehalten',
    'nachricht' => '<strong>🧤 DIE UNGLAUBLICHE DREIFACH-PARADE! Drei Paraden in zwei Sekunden lassen den Sechzehner erstarren!</strong> Schalten Sie die Kameras ein, das ist das größte Torwartwunder des laufenden Jahrzehnts! Zunächst feuert Angreifer `{sp1}` aus sieben Metern einen wuchtigen Flachschuss auf die rechte Ecke – Torhüter `{sp2}` taucht blitzschnell ab und wehrt das Leder mit der rechten Handschuhspitze zur Seite ab! Doch die Kugel prallt genau vor die Füße von `{sp3}`, der aus vier Metern sofort mit dem linken Vollspann nachsetzt. Noch am Boden liegend reißt `{sp2}` reflexartig die linke Pranke hoch und lenkt das Geschoss sensationell an den Querbalken! Doch das Drama ist nicht vorbei: Der Ball tropft senkrecht vor die Linie, `{sp4}` hechtet heran und will die Kugel mit der Stirn ins verwaiste Netz drücken – aber `{sp2}` springt wie vom Katapult geschossen auf, wirft seinen gesamten Brustkorb vor die Torlinie und begräbt das Spielgerät zwei Millimeter vor dem Einschlag unter sich! Fassungslose Stürmer sinken synchron auf die Knie und können nicht glauben, was dieser Teufelskerl da gerade pariert hat!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_torschuss_gehalten_5',
  ),
  270 => 
  array (
    'aktion' => 'Torschuss_Latte',
    'nachricht' => '<strong>🦅 DER FLUG ZUM LATTENKREUZ! Mit dem Zeigefinger den 110-km/h-Strahl aus dem Giebel gekratzt!</strong> Bei diesem Strahl stockt jedem Fan im Stadion der Atem! Aus 28 Metern Torentfernung legt sich Mittelfeldmotor `{sp1}` den Ball auf den rechten Vollspann und zieht trocken ab. Das Leder flattert bösartig durch die Luft, verändert im Flug zweimal die Flugbahn und steuert mit über 110 km/h haargenau auf das linke Lattenkreuz zu! Schlussmann `{sp2}` macht zwei blitzschnelle Seitschritte, drückt sich kraftvoll mit den Stollen vom nassen Rasen ab und fliegt waagerecht wie Superman durch die Luft. Mit der äußersten Spitze des rechten Torwarthandschuhs wischt `{sp2}` im Fallen den Bruchteil eines Millimeters an die Kugel – KLINGGG! Der Ball streift haarscharf die Unterkante des Kreuzecks und segelt über den Querbalken ins Toraus! Trainer `{tr1}` applaudiert begeistert an der Seitenlinie für diesen überragenden Torwart-Flug, der den sicheren Rückstand verhindert!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_torschuss_latte_5',
  ),
  271 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>⏱️ DIE MENSCHLICHE WAND AN DER ECKFAHNE! Zu dritt über dem Ball verbarrikadiert!</strong> Minute 94 auf der Anzeigetafel, und hier erleben wir eine Demonstration der dunklen Künste des Ergebnisverwalters! Statt in den Sechzehner zu flanken, schirmt Angreifer `{sp1}` das Leder an der rechten Eckfahne mit der rechten Sohle ab. Doch er bleibt nicht allein: Blitzschnell eilen die herbeigeeilten Mitspieler `{sp2}` und `{sp3}` heran und bilden zu dritt ein undurchdringliches menschliches Schutzschild über der Kugel! Sie klemmen das Spielgerät mit insgesamt sechs Fußballschuhen und ihren breiten Rücken ein, während die frustrierten Verteidiger `{sp4}` und `{sp5}` wie wild gegen die Beine treten und versuchen, an das Leder heranzukommen! Bei dem Getümmel knickt die Fahnenstange der Eckfahne fast ab, ehe `{sp4}` die Nerven verliert, `{sp1}` wutentbrannt von hinten umstößt und der Unparteiische auf Stürmerfoul für `{ma1}` entscheidet! Die Trainerbank von `{ma2}` tobt vor Wut, während die Fankurve die letzten Sekunden auf der Stadionuhr frenetisch herunterzählt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_100',
  ),
  272 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🟨 DIE KÄLTESTE PROVOKATION DER NACHSPIELZEIT! Er schnappt sich den Ball und dribbelt einfach weg!</strong> Was für eine unfassbar dreiste Aktion in der absoluten Schlussphase, hier brennen auf dem Rasen sämtliche Sicherungen durch! Der Ball rollt zum gegnerischen Einwurf ins Seitenaus. Doch anstatt das Leder freizugeben, bückt sich Stürmer `{sp1}`, nimmt die Kugel mit beiden Händen auf und täuscht vor, sie Gegenspieler `{sp2}` zu überreichen. Doch im selben Wimpernschlag lässt `{sp1}` den Ball auf den Rasen fallen, spitzelt ihn mit dem rechten Außenrist ins Spielfeld zurück und dribbelt mit aufreizender Gemütsruhe einfach quer über den Platz in Richtung der Eckfahne, um die kostbaren Sekunden von der Uhr zu nehmen! Verteidiger `{sp2}` schäumen die Nerven über, er sprintet hinterher und rammt `{sp1}` mit einem wuchtigen Stoß von hinten in den Rücken zu Boden! Schiedsrichter `{sp3}` eilt sofort heran, trennt die wutschnaubenden Spieler und zückt völlig zurecht die Gelbe Karte gegen `{sp1}` wegen grober Unsportlichkeit und Zeitspiels – doch die Uhr tickt unerbittlich weiter!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_101',
  ),
  273 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🦏 DIE PHYSISCHE ECKFAHNEN-WALZE! Mit 90 Kilo Reingewicht nagelt er den Ball an der Fahne fest!</strong> Was für eine unglaubliche Machtdemonstration roher Körperkraft, wie will man diese Naturgewalt überhaupt stoppen?! Tief in der Nachspielzeit flieht Hüne `{sp1}` mit dem Spielgerät an die linke Eckfahne, stellt seinen wuchtigen rechten Stollenschuh auf das Leder und baut seinen Oberkörper wie eine Festung auf. Die heranstürmenden Abwehrrecken `{sp2}` und `{sp3}` werfen sich mit vollem Kampfgewicht gegen seinen Rücken und die Oberschenkel, schieben, zerren am Trikot und treten nach der Kugel – doch `{sp1}` bewegt sich keinen einzigen Millimeter! Mit einem breiten Grinsen im Gesicht schirmt er den Ball mit breitem Gesäß und ausgestreckten Armen ab, lässt die Schläge an sich abprallen und provoziert schließlich einen ungestümen Tritt von `{sp2}` gegen seine linke Wade. Pfiff des Referees – Freistoß für `{ma1}`! `{sp1}` ballt triumphierend die Faust und brüllt seine Freude in die Kurve, während die Gegner verzweifelt die Arme gen Himmel werfen!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_102',
  ),
  274 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🎭 OSCAR-REIFES THEATER AN DER ECKFAHNE! Nach minimaler Berührung windet er sich am Boden!</strong> Vorhang auf für die ganz große Opernbühne im Hexenkessel, Hollywood hätte dieses Drama nicht dramatischer inszenieren können! An der gegnerischen Eckfahne hat Mittelfeldstratege `{sp1}` den Ball mit der linken Sohle an der Außenlinie festgemacht, um die Nachspielzeit verstreichen zu lassen. Der frustrierte Verteidiger `{sp2}` stürmt heran, packt `{sp1}` an der Schulter und versucht, den Ball mit den Händen gewaltsam an sich zu reißen. Bei diesem leichten Ruck fällt `{sp1}` wie vom Blitz getroffen nach hinten um, greift sich mit beiden Händen hysterisch an das linke Schienbein und wälzt sich mit schmerzverzerrtem Gesicht dreimal über den Rasen! Das gesamte Stadion explodiert, `{sp3}` und `{sp4}` stürmen auf den reklamierenden `{sp2}` zu, schubsen ihn an die Brust und es entsteht ein wildes Handgemenge vor den Augen des Schiedsrichters! Als der Unparteiische herbeieilt und beiden Streithähnen die Gelbe Karte unter die Nase hält, steht `{sp1}` plötzlich wie durch ein Wunder kerngesund auf und zwinkert schelmisch zu seiner Trainerbank!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_103',
  ),
  275 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>⚡ DER 10-SEKUNDEN-TRAUMKONTER IN DER 94. MINUTE! Er lässt den Ball genial durch die Hosenträger laufen!</strong> Halten Sie sich fest, das ist der vielleicht vollkommenste Konterzug der gesamten Fußballgeschichte! In der 94. Minute fängt Torhüter `{sp1}` eine gegnerische Ecke ab, rollt den Ball blitzschnell auf Spielmacher `{sp2}` aus. `{sp2}` zündet im Zentrum einen atemberaubenden 60-Meter-Galopp, schüttelt zwei Gegenspieler ab und bedient den mitgelaufenen `{sp3}` am rechten Sechzehnereck. `{sp3}` bringt die Kugel flach und scharf an den Fünfmeterraum. Mittelstürmer `{sp4}` läuft ein, Keeper `{sp5}` wirft sich ihm entgegen – doch `{sp4}` berührt den Ball nicht einmal! Mit einem genialen Geistesblitz öffnet `{sp4}` einfach die Beine, lässt die Kugel durch die Hosenträger passieren und zieht Verteidiger wie Torwart komplett ins Leere! Am langen Pfosten rauscht der heranstürmende `{sp6}` heran, rutscht im Flug über das Gras und drückt das Kunstleder mit der linken Schuhspitze über die Linie ins verwaiste Tor! Die Trainerbank stürmt geschlossen das Spielfeld – grenzenlose Ekstase in der letzten Sekunde!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_104',
  ),
  276 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🗡️ DER 119.-MINUTE-TODESSTOSS! Erst räumt der Abwehrchef alles ab – dann schlägt der Schlenzer im Knick ein!</strong> Stehende Ovationen im weiten Rund, was für ein heroischer Abwehr- und Konterakt in der Verlängerung! Nach einem Eckball für `{ma2}` steigt Abwehrkante `{sp1}` mit gewaltiger Sprungkraft im eigenen Sechzehner hoch, köpft das Leder wuchtig aus der Gefahrenzone, landet auf beiden Beinen und holt sich den zweiten Ball an der Sechzehnerkante sofort mit einer brachialen Monstergrätsche mit dem rechten Vollspann zurück! `{sp2}` schaltet blitzschnell, treibt das Spielgerät über die linke Seite nach vorne, verzögert vor dem Sechzehner geschickt und bedient mit einem zentimetergenauen No-Look-Pass mit der Sohle den heraneilenden `{sp3}`. `{sp3}` fackelt nicht lange: Aus 16 Metern halblinker Position dreht er die Hüfte ein und schlenzt die Kugel mit dem rechten Innenrist mit maßgeschneidertem Bogen in den langen Torwinkel! Der Ball schlägt genau im Lattenkreuz ein, Torwart `{sp4}` streckt sich vergeblich – der finale K.o.-Treffer in der 119. Minute, der das Stadion in ein Tollhaus verwandelt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_105',
  ),
  277 => 
  array (
    'aktion' => 'Torschuss_Latte',
    'nachricht' => '<strong>🍌 DER BANANEN-FREISTOSS IN DER 95. MINUTE! Kurz abgelegt und mit der Innenseite in den Winkel gezaubert!</strong> Reiben Sie sich die Augen, das ist ein fußballerisches Kunstwerk für die Ewigkeit! 95. Minute auf der Anzeigetafel, Freistoß für `{ma1}` aus extrem spitzem Winkel an der linken Sechzehnerkante. Eigentlich eine reine Flankenposition. Doch Standard-Spezialist `{sp1}` flüstert Mitspieler `{sp2}` etwas ins Ohr: `{sp2}` tippt den ruhenden Ball mit der Schuhspitze nur fünf Zentimeter zur Seite an. `{sp1}` stoppt die Kugel kurz mit der rechten Sohle ab, um den perfekten Schusswinkel an der heranrauschenden Zwei-Mann-Mauer vorbei zu öffnen – und zieht dann mit einer unvergleichlichen Geschmeidigkeit mit der rechten Innenseite voll durch! Der Ball zischt mit mörderischem Effet in einer majestätischen Bananen-Flugkurve über die Köpfe hinweg, dreht sich unerbittlich vom Torwart weg und schlägt mit lautem Rascheln haargenau im rechten Lattenkreuz ein! Keeper `{sp3}` fliegt vergeblich, die Kommentatorenkabine steht Kopf und `{sp1}` wird von einer riesigen Spielertraube an der Eckfahne begraben!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_torschuss_latte_6',
  ),
  278 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🧠 DIE 200-IQ-FREISTOSS-VERWIRRUNG! Sie streiten sich scheinbar – und der Dritte knallt ihn rein!</strong> Das ist die raffinierteste Freistoß-Variante der gesamten Saison, die gegnerische Mauer wurde sprichwörtlich vorgeführt! 20 Meter zentral vor dem Tor bekommen die Hausherren einen Freistoß zugesprochen. Die Schützen `{sp1}` und `{sp2}` stehen über dem Ball und beginnen plötzlich eine lautstarke Diskussion: Sie gestikulieren wild, schubsen sich gegenseitig an die Schulter und tun so, als würden sie sich über die Ausführung bis aufs Blut zerstreiten! Die gegnerische Abwehrmauer um `{sp3}` und Torhüter `{sp4}` lockern die Anspannung, schmunzeln über das Chaos und blicken kurz zur Trainerbank. Genau in diesem Moment des kollektiven Schlafens schießt der unbeteiligt wirkende `{sp5}` aus dem Rückraum heran, nimmt drei kurze Schritte Anlauf und hämmert die Kugel mit dem rechten Vollspann mit 115 km/h flach an der noch völlig verdutzten Mauer vorbei unten rechts in die Maschen! Torwart `{sp4}` springt nicht einmal ab – alle blicken völlig schockiert drein, während die Schützen grinsend abklatschen! Ein genial einstudierter Streich!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_106',
  ),
  279 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>⚡ DAS 80-METER-TRAUMDUO! Im Vollsprint per Hacken-Doppelpass die gesamte Abwehr seziert!</strong> Reiben Sie sich die Augen, das ist pure Perfektion und blinde Telepathie auf dem Rasen! Nach einer abgefangenen Ecke schalten die beiden Weltklasse-Stürmer `{sp1}` und `{sp2}` in den sechsten Gang. Über 80 Meter sprinten sie im parallelen Vollsprint über das Spielfeld, während kein einziger Verteidiger von `{ma2}` folgen kann! `{sp1}` treibt die Kugel über rechts an die Strafraumgrenze, zieht die Aufmerksamkeit zweier Verteidiger auf sich und serviert das Leder mit dem rechten Außenrist perfekt in den Lauf von `{sp2}`. Anstatt selbst abzuschließen, legt `{sp2}` den Ball mit der rechten Hacke im vollen Lauf millimetergenau in den Rückraum zurück – genau dorthin, wo `{sp1}` heranstürmt! Aus 15 Metern jagt `{sp1}` das Kunstleder mit dem rechten Vollspann mit brachialen 120 km/h wie einen Strahl unter den Querbalken! Torhüter `{sp3}` bekommt nicht einmal die Arme hoch – ein Kontertor wie aus einem Gemälde, das das gesamte Stadion von den Sitzen reißt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_107',
  ),
  280 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>🪄 DIE ÜBERSTEIGER-GALA AN DER GRUNDLINIE! Getunnelt, geflankt – und per Flugkopfball versenkt!</strong> Was für eine fußballerische Demütigung auf dem linken Flügel, der arme Außenverteidiger wird heute Nacht schwere Alpträume haben! Flügelflitzer `{sp1}` nimmt an der Eckfahne Tempo auf, stoppt abrupt ab und bittet Verteidiger `{sp2}` zum Tanz: Eins, zwei, drei pfeilschnelle Übersteiger bei maximalem Körpertäuschungs-Tempo! Als `{sp2}` verzweifelt das Bein ausstreckt, schiebt `{sp1}` das Leder mit der rechten Schuhspitze frech durch dessen Beine hindurch, zieht zur Grundlinie und flankt mit dem linken Außenrist butterweich an den Fünfmeterraum. Dort hebt Angreifer `{sp3}` waagerecht wie ein Adler ab, fliegt durch die Luft und rammt die Kugel per wuchtigem Flugkopfball unhaltbar ins lange Toreck! Das Netz wackelt, `{sp1}` und `{sp3}` fallen sich jubelnd in die Arme – eine Symphonie aus Technik und Torgefahr!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_44',
  ),
  281 => 
  array (
    'aktion' => 'Karte_gelb',
    'nachricht' => '<strong>🤦 DER UNGLAUBLICHSTE HANDBALL-BLACKOUT! Er fängt den Ball mitten im laufenden Spiel mit beiden Händen!</strong> Halten Sie sich die Augen zu, so eine groteske Szene hat dieser Sport seit Jahrzehnten nicht erlebt! Ein hoher Diagonalball segelt in Richtung der Seitenlinie. Innenverteidiger `{sp1}` läuft der Flugbahn entgegen, verschätzt sich völlig in der räumlichen Orientierung und glaubt fälschlicherweise, das Leder habe die Auslinie bereits in der Luft überquert. Seelenruhig springt `{sp1}` ab und fängt das Kunstleder mit beiden Händen fest an die Brust – zwei volle Meter innerhalb des Spielfeldes! Ein gellender Pfiff des Schiedsrichters zerreißt das Stadion. Alle 21 anderen Akteure und das Schiedsrichtergespann schauen sich völlig entgeistert an. Als der Unparteiische auf absichtliches Handspiel entscheidet und `{sp1}` die Gelbe Karte zeigt, blickt dieser verwirrt auf die weiße Begrenzungslinie und schlägt beschämt beide Hände vors Gesicht! Die Trainerbank von `{ma1}` schüttelt fassungslos den Kopf über diesen absoluten Aussetzer!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_gelb_17',
  ),
  282 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>💦 DER RASENSPRENGER-SCHOCK! Mitten im Großangriff schießt eine riesige Wasserfontäne aus dem Rasen!</strong> Das gibt es doch einfach nicht, reiben Sie sich die Augen – die Technik spielt verrückt! `{ma1}` rollt im schnellen Konter auf das gegnerische Tor zu, Angreifer `{sp1}` zieht mit dem Ball am Fuß mit Höchsttempo auf die Sechzehnerkante zu und will zum tödlichen Pass ansetzen. Doch genau in diesem Wimpernschlag versagt die automatische Stadionsteuerung: Mit einem lauten Zischen schießt ein Hochdruck-Rasensprenger direkt vor `{sp1}` aus der Grasnarbe hervor und feuert eine massive Wasserfontäne mitten in seinen Laufweg! Die eiskalte Dusche trifft `{sp1}` frontal im Gesicht, das Leder bleibt in der entstandenen Wasserlache abrupt kleben und Verteidiger `{sp2}` kann die Situation völlig perplex bereinigen! Schiedsrichter `{sp3}` pfeift die Szene sofort ab und muss unter dem schallenden Gelächter von 50.000 Zuschauern die Partie unterbrechen, während Greenkeeper hektisch am Spielfeldrand die Schläuche abdrehen!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_108',
  ),
  283 => 
  array (
    'aktion' => 'Karte_rot',
    'nachricht' => '<strong>🟥 SKANDAL AN DER SEITENLINIE! Sie greift nach dem Pferdeschwanz und reißt die Gegnerin zu Boden!</strong> Unglaubliche Szenen, die Kommentatoren ringen nach Worten für diese unfassbare Entgleisung! An der Außenlinie zündet Flügelflitzer `{sp1}` den Turbo und zieht mit dem Ball am Fuß an Gegenspieler `{sp2}` vorbei. Die geschlagene Abwehrkraft `{sp2}` hat im Laufduell keine Chance mehr – und greift im vollen Galopp mit der geballten rechten Faust nach dem langen Pferdeschwanz von `{sp1}`! Mit einem brutalen Ruck nach hinten reißt `{sp2}` die enteilte Gegenspielerin an den Haaren zu Boden! `{sp1}` schlägt mit dem Nacken heftig auf dem Rasen auf und schreit vor Schmerz auf, während Mitspielerin `{sp3}` wie eine Furie herbeieilt und `{sp2}` mit beiden Händen gegen die Werbebande schubst! Sofort bildet sich ein riesiges Handgemenge, Betreuer und Ersatzspieler stürmen auf den Rasen! Schiedsrichter `{sp4}` greift energisch durch, zerrt die Streithähne auseinander und zückt ohne jede Sekunde des Zögerns glatt Rot gegen `{sp2}` für diese absolut unsportliche Tätlichkeit!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_rot_17',
  ),
  284 => 
  array (
    'aktion' => 'Karte_rot',
    'nachricht' => '<strong>🩸 DER FEIGE STOLLEN-TRITT IN DEN RÜCKEN! Im Vorbeigehen tritt er dem am Boden Liegenden auf die Wirbelsäule!</strong> Hier kochen die Emotionen im Stadion komplett über, so eine feige und hinterhältige Aktion gehört auf keinen Fußballplatz der Welt! Nach einem harten Pressschlag an der Mittellinie liegt Spielmacher `{sp1}` bäuchlings und wehrlos auf dem Geläuf. Verteidiger `{sp2}` läuft scheinbar unbeteiligt an der Szene vorbei – doch genau im Vorbeischreiten rammt `{sp2}` seinen rechten Stollenschuh mit voller Wucht und voller Absicht von oben auf die Lendenwirbelsäule des am Boden liegenden `{sp1}`! Ein markerschütternder Aufschrei gellt durch das Stadion, `{sp1}` krümmt sich vor unerträglichen Schmerzen zusammen! Die Trainerbank von `{ma1}` explodiert in purer Wut, Kapitän `{sp3}` sprintet 40 Meter über den Platz und packt den Übeltäter am Trikotkragen! Der Schiedsrichterassistent wedelt wie wild mit der Fahne, der VAR schaltet sich sofort ein und schickt den Referee an den Monitor. Nach einer einzigen Zeitlupen-Wiederholung gibt es keine zwei Meinungen: Glatt Rot gegen `{sp2}`! Begleitet von gellenden Pfiffen schleicht der Sünder in die Katakomben!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_rot_18',
  ),
  285 => 
  array (
    'aktion' => 'Verletzung',
    'nachricht' => '<strong>💥 DER EIGEN-CRASH IM MITTELFELD! Zwei Mitspieler prallen mit den Köpfen frontal gegeneinander!</strong> Bei diesem dumpfen Aufprall stockt allen Zuschauern der Atem – was für ein verhängnisvolles Missverständnis unter Mannschaftskollegen! Ein hoher Befreiungsschlag senkt sich im Mittelkreis herab. Sowohl Mittelfeldkämpfer `{sp1}` als auch Innenverteidiger `{sp2}` von `{ma1}` haben nur Augen für das Spielgerät, rufen sich kein Signal zu und springen gleichzeitig mit vollem Körpereinsatz in die Luft. PAAAMMM! In zwei Metern Höhe krachen `{sp1}` und `{sp2}` mit Schläfe und Stirn frontal gegeneinander! Beide Akteure sinken wie gefällte Bäume synchron zu Boden und bleiben regungslos auf dem Rasen liegen. Schiedsrichter `{sp3}` unterbricht das Spiel blitzartig, winkt panisch die Mannschaftsärzte beider Lager herbei und fordert die Tragen an! Die gegnerischen Spieler stoppen sofort respektvoll ab, während die Sanitäter mit Druckverbänden und Eisspray herbeieilen, um die klaffenden Platzwunden an den Köpfen der beiden Unglücksraben zu versorgen!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_verletzung_12',
  ),
  286 => 
  array (
    'aktion' => 'Karte_gelb',
    'nachricht' => '<strong>🤠 DAS HUCKEPACK-FOUL DES JAHRES! Er springt dem Stürmer auf den Rücken und reitet drei Meter mit!</strong> Halten Sie sich die Bäuche vor Lachen, so eine skurrile Szene hat die Fußballwelt noch nicht gesehen! Im Mittelkreis schirmt Sturmtank `{sp1}` einen halbhohen Ball mit seinem gewaltigen Kreuz ab. Gegenspieler `{sp2}` versucht verzweifelt, irgendwie an die Kugel zu kommen, verliert das Gleichgewicht, hechtet nach vorne – und klammert sich mit beiden Beinen und Armen wie ein Reiter auf einem Rodeopferd von hinten um den Hals und Rücken von `{sp1}`! Doch anstatt hinzufallen, marschiert der bärenstarke `{sp1}` mit dem 75-Kilo-Verteidiger auf dem Rücken einfach unbeeindruckt drei Schritte mit dem Ball am Fuß weiter! Schiedsrichter `{sp3}` pfeift die Partie unter dem schallenden Gelächter von 50.000 Zuschauern ab und zeigt `{sp2}` mit breitem Schmunzeln die Gelbe Karte wegen „Reitens ohne Sattel“ – das ist der Clip des Monats für jedes soziale Netzwerk!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_gelb_18',
  ),
  287 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🪤 IM METALLGITTER VERKEILT! Der Stürmer hängt mit dem Stollenschuh im Fangzaun fest!</strong> Was für eine unfassbar peinliche und gleichzeitig saukomische Panne hinter dem gegnerischen Gehäuse! Nach einem missglückten Torschuss kann Angreifer `{sp1}` seinen Vollsprint nicht mehr rechtzeitig abbremsen, segelt im Tiefflug über die LED-Bande und prallt mit den Füßen gegen den festen Metall-Schutzzaun vor dem Fanblock. KLACK! Sein rechter Stollenschuh verkeilt sich mit den Schraubstollen millimetergenau zwischen zwei dicken Stahlstreben des Gitters! Als `{sp1}` aufstehen will, merkt er: Nichts geht mehr – sein rechter Fuß sitzt bombenfest in der Mausefalle! Auf einem Bein stehend wie ein Flamingo fuchtelt `{sp1}` hilflos mit den Armen, während Mitspieler `{sp2}` und zwei herbeieilende Ordner minutenlang an der Schnürung und den Eisenstollen zerren müssen, um ihn aus dem Gitter zu befreien! Die Fankurve grölt vor Vergnügen, während `{sp1}` mit hochrotem Kopf zurück auf den Rasen humpelt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_109',
  ),
  288 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>🛑 DER BONUCCI-RUTSCHER INS NETZ! Auf der Torlinie gekratzt und selbst in den Maschen gelandet!</strong> Der gegnerische Anhang reißt die Arme bereits zum Torjubel nach oben, der Ball scheint unweigerlich die Torlinie zu überqueren! Nach einem feinen Heber über den geschlagenen Keeper rollt das Spielgerät mit letzter Kraft auf die Torlinie zu. Doch Innenverteidiger `{sp1}` wirft sein gesamtes Leben in die Waagschale: Im mörderischen Rückwärtssprint hechtet er heran, wirft sich mit den Beinen voran horizontal auf den Hosenboden und wischt das Kunstleder im Hineinrutschen mit der äußersten rechten Schuhspitze exakt auf der weißen Begrenzungslinie quer aus der Gefahrenzone! Im selben Moment kracht `{sp1}` mit vollem Schwung selbst mit Kopf und Schulter in das Tornetz und verheddert sich in den Maschen! Doch die Torlinientechnik-Smartwatch des Unparteiischen schweigt: KEIN TOR! Zwei Zentimeter vor dem vollständigen Überqueren gerettet – ein heroischer Abwehr-Akt der Extraklasse!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_45',
  ),
  289 => 
  array (
    'aktion' => 'Karte_rot',
    'nachricht' => '<strong>🤝 ERST DER HANDSCHLAG, DANN GLATT ROT! Der höflichste und überraschendste Platzverweis aller Zeiten!</strong> Reiben Sie sich ungläubig die Augen, diese Schiedsrichter-Szene wird in die Geschichtsbücher des Fußballs eingehen! Nach einem rüden Foulspiel im Mittelfeld geht Sünder `{sp1}` mit scheinbar reumütigem Blick auf Schiedsrichter `{sp2}` zu, streckt respektvoll die rechte Hand aus und entschuldigt sich für die Härte. Der Unparteiische `{sp2}` ergreift die ausgestreckte Hand, schüttelt sie mit ernster, professioneller Miene – und zieht im selben Wimpernschlag mit der linken Hand ansatzlos die Rote Karte aus der Brusttasche und hält sie `{sp1}` mitten ins Gesicht! Angreifer `{sp1}` starrt die Karte mit offenem Mund an, als hätte er ein Gespenst gesehen, während seine rechte Hand immer noch im Griff des Referees liegt! Die Mitspieler schauen sich fassungslos an, die Trainerbank bricht in hysterisches Gelächter und Wutausbrüche zugleich aus – der wohl höflichste und eiskalteste Platzverweis der gesamten Fußballhistorie!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_rot_19',
  ),
  290 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🎩 DER TACÓN DE DIOS! Vor dem leeren Tor stoppt er ab und legt mit der Hacke blind zurück!</strong> Halten Sie sich fest, werfen Sie Ihre Notizblöcke weg – das ist eine der unverschämtesten und genialsten Vorlagen der gesamten Fußballgeschichte! Nach einem Traumpass bricht Spielmacher `{sp1}` mutterseelenallein durch, umkurvt den herausstürzenden Torhüter `{sp2}` und hat aus acht Metern das völlig verwaiste Tor vor sich. Jeder Fan im Stadion schreit bereits das Tor heraus! Doch `{sp1}` macht etwas Unfassbares: Anstatt selbst einzuschieben, stoppt er den Ball mit der rechten Sohle ab, dreht dem Kasten den Rücken zu und schnippt die Kugel mit der linken Hacke blind und millimetergenau in den Rückraum! Dort rauscht der völlig freistehende `{sp3}` heran und jagt das Spielgerät mit der rechten Innenseite mühelos in die Maschen! Torwart `{sp2}` sitzt immer noch wie gelähmt am Fünfmeterraum und starrt ins Leere – diese pure fußballerische Arroganz und Ästhetik lässt das gesamte Stadion in kollektive Ehrfurcht versinken!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_110',
  ),
  291 => 
  array (
    'aktion' => 'Karte_rot',
    'nachricht' => '<strong>🟥 DER 25-METER-PANIK-HECHTSPRUNG! Torwart fängt den Ball weit außerhalb des Sechzehners mit beiden Händen!</strong> Was um Himmels willen reitet diesen Schlussmann?! Eine Szene für jedes Kuriositäten-Kabinett der Weltgeschichte! Ein langer Befreiungsschlag von `{ma1}` fliegt über die weit aufgerückte Abwehrkette. Angreifer `{sp1}` sprintet der Kugel mit 34 km/h hinterher. Torwart `{sp2}` stürmt in Panik 25 Meter weit aus seinem Strafraum heraus, will das Leder per Kopf klären, verpasst den Ball aber im Sprung völlig! Im Fallen über den Rasen sieht `{sp2}`, dass `{sp1}` nur noch den Fuß hinhalten muss – und hechtet auf dem Bauch der Kugel hinterher und begräbt das Leder mit beiden Handschuhen zehn Meter vor dem Sechzehner unter seinem Oberkörper! Ein gellender Pfiff des Referees zerreißt das Stadion. Schiedsrichter `{sp3}` sprintet herbei, greift ohne den Hauch eines Zögerns in die Gesäßtasche und zückt glatt Rot für diese absurdeste Notbremse des Jahres! `{sp2}` schleicht mit gesenktem Kopf und beiden Händen vors Gesicht vom Feld!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_rot_20',
  ),
  292 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🪓 DER HACKEN-ROLLER AUS NULL GRAD! Mit dem Rücken zum Tor trickst er den Keeper aus!</strong> Das grenzt an Zauberei auf dem Bierdeckel, wie um alles in der Welt hat er den da noch reingewirkt?! Stürmer `{sp1}` spritzt in einen missglückten Rückpass der Abwehr, sprintet am verdutzten Torwart `{sp2}` vorbei, treibt den Ball aber so weit nach außen, dass er fast auf der Grundlinie steht. Der Schusswinkel ist praktisch gleich null, zwei Abwehrspieler werfen sich verzweifelt auf die Torlinie. Doch `{sp1}` dreht sich blitzschnell mit dem Rücken zum Kasten und schlenzt die Kugel mit der rechten Ferse mit einer frechen, butterweichen Drehung am herausstürzenden Torhüter vorbei flach ins lange Eck! Der Ball trudelt wie an der Schnur gezogen an den herangrätschenden Verteidigern vorbei ins Netz! Ein Jahrhunderttor der feinsten Straßenfußball-Schule, die Trainerbank schlägt die Hände über dem Kopf zusammen!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_111',
  ),
  293 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>🧊 EISKALTE SCHUSSFINTEN IM FÜNFER! Er setzt Verteidiger und Keeper auf den Hosenboden, ehe er einschiebt!</strong> Dieser Mann hat keine Nerven, dieser Mann hat Eiswasser in den Adern! Nach einem Steilpass taucht Angreifer `{sp1}` völlig blank vor dem Tor auf. Innenverteidiger `{sp2}` hechtet mit einer mörderischen Verzweiflungsgrätsche heran – doch `{sp1}` deutet mit dem rechten Fuß nur den Schuss an, zieht das Leder mit der linken Sohle zurück und lässt `{sp2}` wie auf Schlittschuhen über den nassen Rasen ins Toraus gleiten! Torhüter `{sp3}` stürzt aus dem Kasten und wirft sich breitbeinig entgegen. Doch `{sp1}` bleibt eiskalt: Noch eine Schussfinte mit links, ein kurzer Haken mit dem rechten Außenrist – und `{sp3}` fällt rücklings auf den Hosenboden und greift ins Leere! Erst als beide Gegner geschlagen am Boden liegen, schiebt `{sp1}` das Kunstleder mit der rechten Innenseite seelenruhig über die Linie! Pure fußballerische Demütigung!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_34',
  ),
  294 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🧠 DAS PSYCHODUELL VOM PUNKT! Der Keeper bietet die Ecke an – und er hämmert ihn genau dorthin!</strong> Was für ein nervenzerfetzendes Schauspiel auf der Torlinie, hier spielen sich Psychospielchen der höchsten Güteklasse ab! Torhüter `{sp1}` will den Schützen mit einem Psycho-Trick aus dem Konzept bringen, verlässt die Tormitte und stellt sich demonstrativ zwei Meter nach rechts versetzt auf – er lässt die gesamte linke Torecke meilenweit offen und deutet mit den Handschuhen provokant dorthin! Doch Schütze `{sp2}` verzieht keine Miene. Kein Anlaufzögern, keine Panik: `{sp2}` läuft mit energischen Schritten an, pfeift auf die offene Ecke und feuert das Leder mit dem rechten Vollspann mit brachialen 122 km/h genau in die Torwartecke, in der `{sp1}` steht! Der Ball zischt haarscharf an den Ohren des Keepers vorbei und schlägt wie ein Kanonenschlag im Knick ein! `{sp1}` kann nicht einmal die Arme heben, während `{sp2}` mit eiskaltem Blick vor dem gegnerischen Fanblock abdreht und sich mit dem Zeigefinger auf die Schläfe tippt – pure Eiseskälte!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_112',
  ),
  295 => 
  array (
    'aktion' => 'Elfmeter_Tor',
    'nachricht' => '<strong>🧤 DIE UNGLAUBLICHE ELFMETER-DOPPELPARADE! Erst den Strafstoß pariert – dann den Nachschuss von der Linie gekratzt!</strong> Reiben Sie sich die Augen, das ist eine der gigantischsten Torwart-Aktionen, die jemals auf einem Fußballplatz gefilmt wurden! In der hitzigen Schlussphase tritt Stürmer `{sp1}` zum Foulelfmeter an und jagt die Kugel flach und stramm in die linke Torecke. Schlussmann `{sp2}` riecht den Braten, federt blitzschnell ab und lenkt den Schuss mit der ausgestreckten linken Pranke zur Seite ab! Der Ball springt hoch in den Fünfer, `{sp1}` setzt im Vollsprint nach und köpft den Rebound aus drei Metern gegen die Laufrichtung des Keepers auf die freie Torhälfte! Doch `{sp2}` springt wie vom Katapult geschossen vom Rasen auf, wirft seinen Körper horizontal durch die Luft und wischt den Kopfball mit der rechten Faust im Flug exakt von der weißen Torlinie! Das gesamte Stadion springt geschlossen von den Sitzen auf, die Mitspieler begraben ihren übermenschlichen Rückhalt unter einer Jubeltraube!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_elfmeter_tor_8',
  ),
  296 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🤦 DER KLÄGLICHSTE ELFMETER DER SAISON! Er stolpert über das eigene Standbein und schiebt einen 5-km/h-Ball!</strong> Halten Sie sich die Augen zu, so ein grotesker Elfmeter-Aussetzer wird noch in Jahrzehnten bei allen Jahresrückblicken laufen! Schütze `{sp1}` legt sich das Leder auf den Punkt, atmet tief durch und beginnt einen zögerlichen, getrippelten Anlauf, um Torwart `{sp2}` ins falsche Eck zu locken. Doch genau im Moment des Ausholens passiert das Unglück: `{sp1}` bleibt mit den Stollen des linken Standbeins im Rasen hängen, verliert die Balance und touchiert den Ball beim Stolpern nur mit der rechten Schuhspitze! Das Kunstleder kullert mit gefühlten fünf Kilometern pro Stunde im Zeitlupentempo genau in die Arme des verdutzten Keepers `{sp2}`, der nicht einmal abtauchen muss, während `{sp1}` der Länge nach bäuchlings auf die Nase fällt und im Strafraum liegenbleibt! Totale Stille im Stadion, gefolgt von ungläubigem Kopfschütteln auf beiden Trainerbänken – ein Albtraum für jeden Schützen!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_113',
  ),
  297 => 
  array (
    'aktion' => 'Abseits',
    'nachricht' => '<strong>❌ DAS UNGLAUBLICHSTE ABSEITS-DRAMA! Der Ball war schon drin – doch der Kollege fälscht ihn im Abseits ab!</strong> Halten Sie sich den Kopf, schalten Sie die Kameras ab – diese Szene ist der blanke Wahnsinn und die Höchststrafe für jedes Team! Angreifer `{sp1}` tanzt den herausstürzenden Torwart aus und schlenzt die Kugel gefühlvoll in Richtung des verwaisten Gehäuses. Das Leder überquert die Fünfmeterkante, der Treffer ist zu tausend Prozent sicher, die Ersatzbank springt bereits jubelnd auf! Doch der im Vollsprint mitgelaufene Mitspieler `{sp2}` rutscht mit vollem Einsatz in die Torbucht hinein – und berührt das Leder unmittelbar vor der Torlinie unglücklich mit dem linken Knie! Das Netz wackelt, der Jubel brandet auf – doch an der Seitenlinie hebt der Assistent wie versteinert die Fahne! Der VAR zieht die kalibrierten Linien: `{sp2}` stand beim ursprünglichen Schuss von `{sp1}` um fünf Zentimeter im Abseits! Da er den Ball auf der Torlinie berührt hat, zählt der Treffer nicht! KEIN TOR! Torschütze `{sp1}` sinkt fassungslos auf die Knie und schlägt die Hände vors Gesicht, während Trainer `{tr1}` mit offenem Mund an der Seitenlinie erstarrt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_abseits_2',
  ),
  298 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🧠 DIE 101.-MINUTE-FREISTOSS-SENSATION! Anstatt zu schießen, steckt er ihn flach an der Mauer vorbei!</strong> Reiben Sie sich die Augen, das ist das vielleicht genialste und mutigste einstudierte Freistoßtor der modernen Fußballgeschichte! 101. Minute auf der Anzeigetafel, Freistoß zentral 18 Meter vor dem Gehäuse. Alle elf gegnerischen Spieler stehen auf der Linie und in der massiven Mauer, jeder im Stadion rechnet mit dem verzweifelten Vollspannstoß über die Köpfe. Schütze `{sp1}` läuft mit vollem Schwung an – doch anstatt zu schießen, streichelt er das Kunstleder mit der rechten Innenseite als butterweichen 5-Meter-Flachpass haargenau durch die Nahtstelle der hochspringenden Mauer hindurch! Im Strafraum lauert Stoßstürmer `{sp2}`, schirmt seinen Bewacher mit dem massiven Körper ab, dreht sich in einer blitzschnellen Bewegung um die eigene Achse und schiebt die Kugel mit dem linken Innenrist flach ins rechte untere Eck! Der gegnerische Torwart `{sp3}` bleibt regungslos wie eine Salzsäule stehen – der Sechzehner ist schockgefroren, während die gesamte Mannschaft von `{ma1}` zur Eckfahne stürmt und eine gigantische Jubeltraube bildet!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_114',
  ),
  299 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🦘 DER UNNACHAHMLICHE ÖZIL-BOUNCE! Er rammt den Ball in den Boden – und überlupft den Torwart!</strong> Was für eine Demonstration technischer Hochbegabung, diesen Schuss beherrschen weltweit nur die allergrößten Künstler! Nach einem Traumpass taucht Edeltechniker `{sp1}` im vollen Sprint frei vor dem herauseilenden Torhüter `{sp2}` auf. Anstatt flach abzuziehen oder einen klassischen Lupfer anzusetzen, zieht `{sp1}` das linke Bein hoch und tritt mit dem linken Vollspann von oben mit brachialer Kraft senkrecht auf das Kunstleder! Der Ball wird mit vollem Druck in die Grasnarbe gerammt, federt durch den Aufprall auf dem Geläuf wie ein Gummiball senkrecht nach oben ab und segelt in einer unverschämt perfekten Flugparabel hoch über die ausgestreckten Fangarme des bereits am Boden liegenden `{sp2}` hinweg genau unter die Latte ins Netz! Die gegnerischen Verteidiger schauen sich fassungslos an – gegen diese physikalische Zauberei gibt es im Weltfußball einfach kein Abwehrmittel!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_115',
  ),
  300 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🪄 DER HACKENTUNNEL DER EXTRAKLASSE! Blind durch die Hosenträger zur perfekten Torvorlage!</strong> Stehende Ovationen auf den Rängen, das ist pure Fußball-Poesie aus dem Lehrbuch der Zauberer! An der Strafraumkante wird Regisseur `{sp1}` von zwei heranrauschenden Verteidigern in die Zange genommen. Ohne auch nur eine Zehntelsekunde nach hinten zu schauen, schnippt `{sp1}` das Leder mit der rechten Ferse ansatzlos im No-Look-Stil mit peitschendem Schnitt genau durch die Hosenträger des heranstürmenden Abwehrmannes `{sp2}` hindurch! Die Kugel rollt butterweich in die Schnittstelle, wo Goalgetter `{sp3}` im perfekten Timing eingelaufen ist. `{sp3}` nimmt das Spielgerät mit dem ersten Kontakt mit und schlenzt den Ball mit der linken Innenseite aus 14 Metern maßgeschneidert und unhaltbar in das lange Toreck! Das gesamte Stadion springt geschlossen von den Sitzen auf – diese Vorlage mit der Hacke durch die Beine gehört in jedes Sportmuseum!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_116',
  ),
  301 => 
  array (
    'aktion' => 'Torschuss_abgewehrt',
    'nachricht' => '<strong>🏒 DER EISHOCKEY-CHECK IM SECHZEHNER! Er stellt den Block – und der Kollege schlenzt ihn in den Knick!</strong> Was für eine hochintelligente und grenzwertig dreiste Aktion im gegnerischen Sechzehner! Flügelstürmer `{sp1}` zieht mit explosivem Antritt von der rechten Außenbahn quer in den Strafraum. Außenverteidiger `{sp2}` setzt im Vollsprint zur Rettungsgrätsche an, um den Schuss zu verhindern. Doch da schaltet Angreifer `{sp3}` blitzschnell: Er stellt sich mit breiten Schultern genau in den Laufweg von `{sp2}` und setzt einen astreinen Eishockey-Körperblock! WUMMS! Verteidiger `{sp2}` prallt wie gegen eine massive Betonwand ab und segelt über den Rasen! Schiedsrichter `{sp4}` lässt die Pfeife stumm, `{sp1}` hat die freie Schussbahn und zirkelt die Kugel mit dem linken Innenrist zuckersüß in das lange Toreck! Das Netz zappelt, während die gegnerische Bank tobt und lautstark ein Offensivfoul reklamiert – doch der Treffer zählt! Eine Meisterleistung an Raumblockade!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_torschuss_abgewehrt_7',
  ),
  302 => 
  array (
    'aktion' => 'Karte_rot',
    'nachricht' => '<strong>🩸 DER HORROR-CRASH AN DER SECHZEHNERKANTE! Mit den Eisenstollen voll gegen den Kopf des Keepers!</strong> Schrecksekunde im Stadion, allen Zuschauern stockt der Atem bei diesem grausamen Zusammenprall! Ein weiter Flugball segelt an die Strafraumgrenze. Torhüter `{sp1}` stürmt 20 Meter aus seinem Kasten, springt ab und will die Kugel mit dem Kopf klären. Gleichzeitig rauscht Angreifer `{sp2}` im vollen Sprinttempo heran, hebt ab und reißt das rechte Bein mit ausgestreckten Eisenstollen kerzengerade auf Kopfhöhe in die Luft, um den Ball mit der Schuhspitze vor dem Keeper zu erwischen. PAAAMMM! Die messerscharfen Stollen von `{sp2}` treffen Torhüter `{sp1}` mit voller Wucht frontal an Wange und Hals! Der Schlussmann sackt wie vom Blitz getroffen regungslos auf den Rasen, die Kapitänsbinde fliegt meterweit durch die Luft! Sofortiger Pfiff des Referees – ohne jede Sekunde des Zögerns zieht der Unparteiische glatt Rot gegen `{sp2}`! Notärzte und Sanitäter mit Halskrause und Trage eilen in den Sechzehner, während Stürmer `{sp2}` mit schockiertem Blick die Hände vors Gesicht schlägt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_rot_21',
  ),
  303 => 
  array (
    'aktion' => 'Karte_rot',
    'nachricht' => '<strong>🖐️ DIE SCHALLENDE BACKPFEIFE! Mitten im hitzigen Wortgefecht rutscht ihm die Hand aus!</strong> Hier brennen auf dem Spielfeld alle Sicherungen durch, so eine Unbeherrschtheit hat im Spitzenfußball absolut nichts verloren! Nach einem rüden Foulspiel an der Strafraumgrenze entsteht eine giftige Rudelbildung. Flügelstürmer `{sp1}` und Verteidiger `{sp2}` stehen Stirn an Stirn, beschimpfen sich aufs Übelste und tauschen wüste Provokationen aus. Plötzlich verliert `{sp1}` komplett die Nerven: Er holt mit der rechten Hand aus und verpasst `{sp2}` mit der flachen Hand eine schallende Ohrfeige mitten auf die Wange! Das Klatschen hallt über den Platz, `{sp2}` taumelt verdutzt nach hinten und fasst sich an das brennende Gesicht! Der vierte Offizielle an der Seitenlinie funkt sofort hektisch auf das Headset des Schiedsrichters: Glasklare Tätlichkeit! Schiedsrichter `{sp3}` eilt herbei, schiebt die Spielertraube beiseite und zeigt `{sp1}` unter tosenden Pfiffen der gegnerischen Fans glatt Rot!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_rot_22',
  ),
  304 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>⚡ DIE 38-KM/H-RAKETE VOM MITTELKREIS! Er läuft der Abwehr meilenweit davon und verlädt den Keeper!</strong> Reiben Sie sich die Augen, dieser Mann hat keinen Motor, dieser Mann hat eine Turbine im Schuhwerk! Am Mittelkreis spitzelt Angreifer `{sp1}` das Leder an seinem Gegenspieler vorbei, legt sich den Ball zehn Meter vor und zündet den ultimativen Nachbrenner: Mit gemessenen 38,2 km/h explodiert er förmlich über den Rasen! Die gegnerischen Verteidiger `{sp2}` und `{sp3}` versuchen im Verzweiflungs-Vollsprint hinterherzuhecheln, verlieren aber auf 40 Metern Distanz gefühlte 15 Meter Rückstand! Torwart `{sp4}` stürmt aus dem Sechzehner, um zu retten, was zu retten ist. Doch `{sp1}` verzögert nicht einmal: Ein pfeilschneller Schlenker mit der rechten Sohle nach rechts – Torwart `{sp4}` schlittert hilflos auf dem Bauch über den Rasen und greift ins Leere! Mutterseelenallein schiebt `{sp1}` die Kugel mit der linken Innenseite lässig ins verwaiste Tor und feiert mit verschränkten Armen vor der jubelnden Fankurve!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_46',
  ),
  305 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>👑 STANDING OVATIONS DER GEGNERISCHEN FANS! Ein Solo für die Ewigkeit reißt das feindliche Stadion mit!</strong> Erheben Sie sich von Ihren Plätzen, das ist ein historischer Moment für alle Geschichtsbücher dieses Sports! An der linken Mittellinie nimmt Ausnahmekönner `{sp1}` den Ball an, lässt den ersten Gegenspieler mit einem explosiven Antritt wie eine Slalomstange stehen und zieht im Höchsttempo diagonal in den Strafraum. Innenverteidiger `{sp2}` versucht verzweifelt zu grätschen, doch `{sp1}` tanzt ihn mit einem unnachahmlichen Schlenker nach innen aus und jagt die Kugel mit dem rechten Vollspann mit 118 km/h wie einen Strahl ins kurze Eck am geschlagenen Torwart `{sp3}` vorbei in die Maschen! Was sich dann abspielt, grenzt an ein Wunder: Nach dem Tor erheben sich Tausende Fans der gegnerischen Mannschaft im Stadion von ihren Sitzen und spenden dem gegnerischen Zauberer ehrfürchtigen, tosenden Szenenapplaus! Standing Ovations vom Erzrivalen – eine göttliche Ehrung, die nur den allergrößten Legenden zuteilwird!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_47',
  ),
  306 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🪄 DER 40-METER-AUFFLICK AUS DEM GELENK! Mit dem Außenrist über vier Abwehrköpfe hinweg gezaubert!</strong> Schalten Sie sofort die Super-Zeitlupe ein, dieser Pass bricht jedes Gesetz der menschlichen Anatomie! Im Halbfeld empfängt Spielmacher `{sp1}` den Ball, wird von zwei Gegnern bedrängt, blickt nicht einmal auf – und löffelt das Leder mit einer beiläufigen Bewegung aus dem rechten Fußgelenk mit dem Außenrist über 40 Meter diagonal in den Strafraum! Der Ball schwebt mit traumhafter Flugkurve über die Köpfe einer vierköpfigen Abwehrkette hinweg und senkt sich millimetergenau in den Fünfmeterraum. Dort rauscht Angreifer `{sp2}` heran, pflückt das fallende Leder mit dem rechten Spann direkt aus der Luft und schiebt es unhaltbar für Torhüter `{sp3}` flach ins lange Eck! Die gegnerischen Verteidiger stehen da wie versteinert und schütteln ungläubig den Kopf – so einen Pass kann man nicht verteidigen, das war pure Zauberei!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_117',
  ),
  307 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>🕺 DER HÜFT-SCHNICKER AUS DEM STAND! Er tanzt mit der Hüfte – und sticht mit der Schuhspitze ins Eck!</strong> Meine Damen und Herren, reiben Sie sich die Augen – das ist der genialste Überraschungsschuss, den man auf einem Rasenplatz je gesehen hat! 18 Meter vor dem Kasten stoppt Edeltechniker `{sp1}` die Kugel abrupt ab. Umringt von drei Verteidigern macht er keinen Schritt nach vorne, sondern wackelt zweimal rhythmisch mit den Hüften von links nach rechts, wie bei einem Samba-Tanz. Die gesamte gegnerische Abwehr und Torwart `{sp2}` erstarren, erwarten das Dribbling. Doch völlig ohne Ausholbewegung sticht `{sp1}` die Kugel mit der äußersten rechten Schuhspitze aus dem Stand trocken und flach am Pfosten vorbei ins Netz! Schlussmann `{sp2}` reagiert erst gar nicht und blickt verdutzt hinter sich, als der Ball bereits im Netz zappelt! Die Kommentatorenkabine explodiert – pure Straßenfußball-Genialität ohne einen Millimeter Anlauf!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_48',
  ),
  308 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🪄 DIE 40-METER-TRIVELA-TRAUMFLANKE! Mit dem rechten Außenrist gegen jede Physik an den Fünfmeterraum geschlenzt!</strong> Halten Sie sich fest, meine Damen und Herren, reiben Sie sich die Augen – das ist der Pass des Jahrzehnts! Im linken Halbfeld, 40 Meter vor dem Tor, hat Mittelfeldstratege `{sp1}` den Ball. Die gesamte gegnerische Abwehrkette von `{team2}` steht gestaffelt am Sechzehner, alle Passwege ins Zentrum scheinen hermetisch abgeriegelt. Doch `{sp1}` braucht keine offene Gasse: Aus vollem Lauf zieht er das rechte Bein zur Seite und schneidet das Leder mit dem äußersten rechten Außenrist an! Der Ball hebt ab, bekommt einen mörderischen Effet nach außen und segelt wie eine bogenförmige Laser-Rakete im weiten Bogen um drei Verteidiger herum genau in den Rücken der Viererkette! Der heranstürmende Angreifer `{sp2}` muss am langen Pfosten keinen einzigen Schritt verlangsamen: Er nimmt den fallenden Ball mit der rechten Innenseite direkt aus der Luft und zimmert ihn volley ins Tordreieck an Torwart `{sp3}` vorbei! Ein Jahrhundert-Assist mit der Außenrist-Kante, für den es im Weltfußball nur ein einziges Wort gibt: Magie!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_118',
  ),
  309 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🥋 DER KARATE-TRAP AUS ZWEI METERN HÖHE! Er springt waagerecht ab und pflückt den Ball im Flug herunter!</strong> Was für eine unfassbare Athletik, was für ein Ballgefühl auf allerhöchstem Weltklasseniveau! Ein kerzengerader, 50 Meter weiter Befreiungsschlag fällt steil aus dem Flutlicht-Himmel an der linken Außenlinie herab. Zwei robuste Verteidiger von `{team2}`, `{sp2}` und `{sp3}`, stellen den Körper rein und wollen zum Kopfballduell hochsteigen. Doch Flügel-Star `{sp1}` denkt überhaupt nicht an einen Kopfball: Er springt mit beiden Beinen federnd ab, dreht seinen Oberkörper in der Luft um 90 Grad und reißt das rechte Bein wie bei einem Karate-Tritt kerzengerade auf zwei Meter Höhe waagerecht in die Luft! Mit der flachen Sohle seines rechten Schuhs fängt `{sp1}` das Leder in vollem Flug ab, saugt die gesamte Wucht des Balles wie mit einem Magneten auf und landet wieder geschmeidig auf beiden Füßen, während der Ball tot vor seiner linken Schuhspitze liegen bleibt! Die beiden Abwehrrecken `{sp2}` und `{sp3}` stolpern ins Leere und blicken völlig entgeistert – so eine Ballmitnahme sieht man sonst nur in Martial-Arts-Filmen!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_119',
  ),
  310 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🌪️ DIE 180-GRAD-DREHUNG HINTER DEM STANDBEIN! Mit dem ersten Kontakt den Verteidiger ins Karussell geschickt!</strong> Da schnalzt jeder Taktik-Experte und Feinschmecker mit der Zunge! Ein scharfer Flugball kommt diagonal über 35 Meter auf den rechten Flügel geflogen. Verteidiger `{sp2}` rückt im Vollsprint mit Volldampf heraus, um den herabfallenden Ball sofort abzufangen oder den Passempfänger gnadenlos von hinten umzurennen. Doch `{sp1}` hört das Herannahen des Gegners im Rücken: Noch während der Ball im Fallen die Rasenkante berühren will, kreuzt `{sp1}` seinen linken Fuß blitzschnell hinter seinem rechten Standbein hindurch! Mit der linken Innenseite streichelt er das Leder hinter der eigenen rechten Wade entlang, leitet den Flugball mit einer einzigen fließenden 180-Grad-Körperdrehung um die eigene Achse weiter und beschleunigt im selben Bruchteil einer Sekunde in die entgegengesetzte Richtung! Verteidiger `{sp2}` rutscht mit vollem Karacho auf den Knien ins Seitenaus und reißt das Gras heraus, während `{sp1}` mit freier Bahn in den Sechzehner marschiert! Raumgewinn, Eleganz und Effizienz in einer perfekten Millisekunden-Aktion!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_120',
  ),
  311 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>🦂 DER SKORPION-TOUCH AN DER TORAUSLINIE! Mit der Hacke hinter dem Rücken aus der Luft gerettet!</strong> Unfassbar! Absolut un-fass-bar! Diesen Ball hatte die gesamte Arena bereits im Toraus gesehen! Nach einem abgewehrten Schuss fliegt die Kugel im hohen Bogen in Richtung Grundlinie. Verteidiger `{sp2}` schirmt den Ball lässig ab und wartet nur darauf, dass das Leder ins Aus tickt, um den Abstoß zu reklamieren. Doch Flügelstürmer `{sp1}` gibt keinen Millimeter auf: Im heranstürmenden Vollsprint wirft er sich mit vollem Risiko nach vorne, fliegt waagerecht durch die Luft, überholt das herabfallende Leder und klappt das linke Bein im Flug nach oben hinten um – wie der Stachel eines Skorpions! Mit der harten Kante der linken Hacke trifft `{sp1}` den Ball kopfüber hinter seinem eigenen Rücken, wenige Millimeter bevor die Kugel die weiße Toraußenlinie überquert! Das Leder wird mit mörderischem Spin zurück in den Fünfmeterraum geflickt, genau vor die Füße von Mittelstürmer `{sp3}`, der aus kürzester Distanz abzieht! Was für ein athletisches Kunststück, dieser Einsatz brennt sich ins Gedächtnis der Zuschauer ein!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_49',
  ),
  312 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🌱 DAS RASEN-KATAPULT AM ELFMETERPUNKT! Das Standbein reißt den Rasen auf – und katapultiert den Ball in die Wolken!</strong> Das gibt es doch im modernen Profifußball überhaupt nicht, so ein bizarres Elfmeter-Unglück hat die Welt noch nicht gesehen! Elfmeterschütze `{sp1}` schreitet entschlossen zum Punkt, atmet dreimal tief durch und fixiert das untere linke Toreck. Er läuft mit wuchtigen Schritten an, will die Kugel mit dem rechten Vollspann humorlos ins Netz schweißen. Doch genau in dem Augenblick, als er sein linkes Standbein mit vollem Körpergewicht fünf Zentimeter neben dem Ball in den weichen Rasen rammt, passiert das unfassbare Malheur: Die Grasnarbe am Elfmeterpunkt gibt komplett nach! Eine tellergroße Rasenplombe federt wie ein Katapult nach oben und lässt den ruhenden Ball genau zwei Zentimeter in die Luft hüpfen! Im exakt selben Sekundenbruchteil schwingt `{sp1}` mit dem rechten Fuß durch, trifft die hüpfende Kugel mit der Unterkante der Schussstiefel – PFFFFT! Der Ball zielt nicht aufs Tor, sondern schießt wie eine Boden-Luft-Rakete 30 Meter kerzengerade in den sternenklaren Nachthimmel über das Stadiondach hinweg! Schütze `{sp1}` blickt völlig fassungslos auf den aufgewühlten Erdtrichter am Elfmeterpunkt, während Torwart `{sp2}` sich vor Lachen kaum auf den Beinen halten kann!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_121',
  ),
  313 => 
  array (
    'aktion' => 'Elfmeter_Tor',
    'nachricht' => '<strong>🦘 DER BEIDBEINIGE HOPSER-SPRUNG! Er springt kurz vor dem Ball in die Luft und verlädt den Keeper eiskalt!</strong> Reiben Sie sich die Augen, was für eine unfassbare Dreistigkeit und Nervenstärke vom Punkt! Stürmer `{sp1}` nimmt nur drei Schritte Anlauf. Doch beim letzten Schritt schlägt er kein normales Standbein ein: `{sp1}` springt mit beiden Beinen gleichzeitig einen halben Meter senkrecht in die Luft! In diesem Sekundenbruchteil verharrt er gefühlt sekundenlang in der Luft, während Schlussmann `{sp2}` auf der Linie die Nerven verliert und vorzeitig in die rechte Torecke hechtet! `{sp1}` landet butterweich auf seinem linken Fuß, sieht den bereits fliegenden Torwart und schiebt das Spielgerät mit der offenen rechten Innenseite fast in Zeitlupe mit fünf Kilometern pro Stunde genau in die verwaiste linke Torecke! Schlussmann `{sp2}` schlägt wütend mit beiden Fäusten auf den Rasen – gegen diese millimetergenaue Psycho-Körperbeherrschung ist jeder Torhüter der Welt absolut machtlos!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_elfmeter_tor_9',
  ),
  314 => 
  array (
    'aktion' => 'Elfmeter_Tor',
    'nachricht' => '<strong>💥 DER PFOSTEN-SCHOCK & DAS TORWART-BRÜLLEN! Erst scheitert der Star – dann kochen die Emotionen über!</strong> Dramatik auf dem Siedepunkt, hier brennt das Stadion lichterloh! Superstar `{sp1}` steht am Punkt, läuft mit provokanten Verzögerungsschritten an und versucht Torwart `{sp2}` mit einer Wackler-Bewegung auszugucken. Im letzten Moment zieht `{sp1}` mit der rechten Innenseite voll ab, zielt auf den rechten Innenpfosten – DÖÖÖÖNG! Der Ball klatscht mit einem metallischen Scheppern gegen das Aluminium des Außenpfostens und springt weit ins Toraus! Doch was sich in der Sekunde danach abspielt, bringt die Arena zum Explodieren: Torwart `{sp2}` springt vom Rasen auf, rennt wie ein Berserker auf den am Boden knienden Schützen `{sp1}` zu und brüllt ihm seine geballte Freude aus fünf Zentimetern Entfernung mit aufgerissenen Augen direkt ins Gesicht! `{sp1}` springt auf, schubst den Keeper mit beiden Händen an der Brust weg, sofort stürmen zehn Spieler beider Teams an den Fünfmeterraum! Schiedsrichter `{sp3}` muss mit energischen Pfiffen dazwischengehen, um eine handfeste Prügelei vor der Fankurve zu verhindern!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_elfmeter_tor_10',
  ),
  315 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🤸 DER SYNCHRONE DOPPEL-FALLRÜCKZIEHER! Wie aus dem Anime-Märchen: Zwei Stürmer treffen gleichzeitig per Scherenschlag!</strong> Meine Damen und Herren, kneifen Sie sich gegenseitig in den Arm, sonst glauben Sie diese Szene nicht – das ist kein Videospiel, das ist die reale Wirklichkeit auf dem Rasen! Nach einer scharfen Flanke von der rechten Eckfahne segelt das Leder butterweich an die Fünfmeterraumgrenze. Und was dann passiert, gab es in der gesamten Fußballgeschichte vielleicht zwei- oder dreimal zu bestaunen: Die beiden Angreifer `{sp1}` und `{sp2}` steigen mit dem Rücken zum Tor völlig synchron in die Luft! Beide heben zeitgleich ab, beide werfen den Körper waagerecht nach hinten in die Horizontale und beide reißen das rechte Bein zum Scherenschlag nach oben! BAAAMMM! Im Bruchteil derselben Zehntelsekunde treffen `{sp1}` und `{sp2}` mit dem rechten Vollspann das Leder im Flug! Der Ball wird wie eine Kanonenkugel katapultiert und schlägt unhaltbar unter der Latte von Schlussmann `{sp3}` ein! Die beiden Schützen landen nebeneinander auf dem Rücken im Gras, springen auf und umarmen sich ungläubig – wem gehört das Tor?! Ein Treffer für die Ewigkeit, wie aus der legendären Serie der Gebrüder Tachibana!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_122',
  ),
  316 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🚀 DER 2,38-METER-FALLRÜCKZIEHER IN DEN GIEBEL! Ein Kunstwerk der Schwerkraft bringt das ganze Stadion zum Schweigen!</strong> Stehen Sie auf, verneigen Sie sich, nehmen Sie den Hut ab – wir sind Zeugen des vielleicht spektakulärsten Tores in der Geschichte des modernen Fußballs geworden! Eine Halbfeldflanke von `{sp1}` segelt von rechts hoch in den Sechzehner. Am Elfmeterpunkt läuft Ausnahmesportler `{sp2}` rückwärts, stemmt das linke Bein in den Boden und katapultiert seinen gesamten Körper unglaubliche 2,38 Meter hoch waagerecht in die Abendluft! Mit dem Rücken zum Kasten reißt er das rechte Bein pfeilgerade nach oben, spannt den Fußrücken an und trifft das fallende Leder mit brachialer Wucht voll auf den Schnürsenkeln! WUUUUSCH! Der Ball schlägt mit 110 km/h im rechten oberen Torwinkel ein – Torhüter-Ikone `{sp3}` bleibt wie versteinert auf der Torlinie stehen und rührt keinen einzigen Muskel! Totenstille im Stadion für zwei Sekunden – und dann erheben sich 60.000 gegnerische Fans und spenden diesem Jahrhundert-Fallrückzieher ehrfürchtigen, tosenden Applaus! Fußball als pure, unsterbliche Kunst!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_123',
  ),
  317 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>🛡️ DIE RETTUNG PER SEITFALLZIEHER AUF DER LINIE! Er fliegt waagerecht und kratzt die Murmel aus dem Knick!</strong> Was für ein unbändiger Überlebensinstinkt, das grenzt an Hexerei auf der eigenen Torlinie! Nach einem Heber über den herausgestürzten Torhüter `{sp1}` trudelt der Ball in hohem Bogen direkt auf die Torlinie zu. Die gegnerischen Stürmer drehen bereits jubelnd ab. Doch Innenverteidiger `{sp2}` sprintet mit letzter Verzweiflung zurück, springt an der Fünfmeterraumkante waagerecht durch die Luft und wirft seinen gesamten Körper parallel zur Grasnarbe nach hinten! In der Luft streckt er das rechte Bein kerzengerade aus und fischt die Kugel mit der äußersten Schuhspitze zwei Zentimeter vor der Torlinie mit einem artistischen Seitfallzieher aus dem Winkel! Der Ball zischt über die Latte ins Toraus, `{sp2}` landet hart auf der Schulter im Tornetz, springt sofort wieder auf und ballt brüllend beide Fäuste! Torhüter `{sp1}` umarmt seinen Abwehrchef wie einen Lebensretter – diese Monster-Grätsche in der Luft war so wertvoll wie ein Dreierpack!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_50',
  ),
  318 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>👻 DER GEISTERBALL DES TORWARTS! Er verwechselt den Elfmeterpunkt mit dem Ball – und tritt voll ins Leere!</strong> Halten Sie sich fest, so etwas hat es in über 100 Jahren Ligafußball noch nie gegeben – der absolute König aller Torwart-Slapstick-Momente! Keeper `{sp1}` bekommt einen harmlosen Rückpass serviert, stoppt das Leder mit der rechten Sohle am Fünfmeterraum und blickt sofort mit hoch erhobenem Kopf nach vorne ins Mittelfeld, um die Anspielstationen zu scannen. Was er in diesem Moment nicht bemerkt: Die Kugel rollt durch den Drall langsam fünf Meter hinter seinen Rücken weg! `{sp1}` blickt nach unten, sieht aus dem Augenwinkel den schneeweißen Elfmeterpunkt auf dem Rasen, hält den Punkt fälschlicherweise für den Ball, holt mit dem rechten Bein voll aus und zieht durch – WUSCH! Ein monumentaler Tritt ins absolute Nichts, ein Geister-Luftloch der Extraklasse! `{sp1}` dreht sich verdutzt um, sieht den Ball frei im Sechzehner rollen und Stürmer `{sp2}` heransprinten! Mit einem panischen Hechtsprung auf allen Vieren kratzt `{sp1}` das Leder mit der Fingerspitze im allerletzten Millisekunden-Moment vor den Stollen des Stürmers weg! Die Zuschauer auf den Rängen trauen ihren Augen nicht und reiben sich vor Lachen die Tränen aus den Augen!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_124',
  ),
  319 => 
  array (
    'aktion' => 'Torschuss_abgewehrt',
    'nachricht' => '<strong>🤦 DER HORROR-ABWURF INS VERDERBEN! Er will den Ball werfen – und wirft ihn direkt an den Stürmerstiefel!</strong> Ein furchtbarer Schockmoment auf der allergrößten Fußballbühne, diesen Albtraum wird dieser Torhüter sein ganzes Leben lang nicht mehr loswerden! Schlussmann `{sp1}` fängt eine Flanke sicher ab, hat den Ball fest in beiden Handschuhen und will das Spiel schnell machen. Er läuft an den Sechzehnerrand, schaut nach links und holt mit dem rechten Arm zum flachen Bowling-Abwurf aus. Doch er hat die Rechnung ohne den gewieften Torjäger `{sp2}` gemacht, der zwei Meter vor ihm lauert! Genau im Moment des Abwurfs streckt `{sp2}` das rechte Bein mit ausgestrecktem Außenrist in die Abwurf-Schneise: KLACK! Der Ball prallt vom Handschuh direkt gegen den Stiefel von `{sp2}`, ändert die Richtung und rollt wie in Zeitlupe quälend langsam an Torwart `{sp1}` vorbei über die weiße Torlinie ins Netz! Fassungslosigkeit im Stadion, `{sp1}` hebt flehend die Arme und reklamiert ein Foul, doch Schiedsrichter `{sp3}` zeigt sofort zur Mittellinie: Glasklares, reguläres Tor! Ein historischer Blackout, der jedes Lehrbuch für Torhüter auf den Kopf stellt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_torschuss_abgewehrt_8',
  ),
  320 => 
  array (
    'aktion' => 'Torschuss_Latte',
    'nachricht' => '<strong>🎱 DAS BILLARD-EIGENTOR DES JAHRES! An die Latte, an den Torwart-Hinterkopf und ab über die Linie!</strong> Manchmal meint es der Fußballgott einfach unfassbar grausam mit einem Schlussmann! Ein abgefälschter Schuss von Stürmer `{sp1}` aus 22 Metern segelt als unberechenbare Bogenlampe in Richtung Tor. Keeper `{sp2}` hechtet rückwärts, streckt sich nach oben, kann die Kugel aber nur an die Querlatte lenken – PONG! Der Ball knallt gegen das Aluminium, prallt kerzengerade nach unten ab. Keeper `{sp2}` landet währenddessen auf dem Bauch auf der Torlinie. Und dann nimmt das Slapstick-Schicksal seinen gnadenlosen Lauf: Der herabfallende Ball tickt auf den Rasen, springt hoch und trifft den am Boden liegenden Keeper `{sp2}` exakt auf den Hinterkopf! Von dort kullert die Kugel im Schneckentempo über die Torlinie ins Netz! `{sp2}` bleibt mit dem Gesicht im Gras liegen und will am liebsten im Boden versinken – unglücklicher kann ein Torwart ein Gegentor auf diesem Planeten nicht kassieren!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_torschuss_latte_7',
  ),
  321 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🪓 DIE URGEWALT-EINSCHÜCHTERUNG! Der Keeper sieht die Urgewalt heranrauschen – und zittert den Ball ins Tor!</strong> Was für eine Machtdemonstration, dieser Stürmer schüchtert gegnerische Hintermannschaften allein durch seine physische Präsenz ein! Ein scheinbar sicherer Rückpass von Verteidiger `{sp1}` rollt an den Fünfmeterraum von Torhüter `{sp2}`. Der Keeper will das Leder mit dem linken Fuß stoppen und kontrolliert nach vorne schlagen. Doch plötzlich zündet Ausnahmestürmer `{sp3}` den Turbo: Wie eine entfesselte Naturgewalt sprintet der 1,95-Meter-Hüne mit raumgreifenden Schritten und fliegenden Haaren frontal auf den Schlussmann zu! Torhüter `{sp2}` blickt auf, sieht den herannahenden ICE im Augenwinkel und verliert vor lauter Panik komplett das Timing: Seine Knie zittern, er trifft den Ball beim Befreiungsschlag mit der Schienbeinkante statt mit dem Vollspann! Der Querschläger prallt im Vollsprint direkt gegen die breite Brust von `{sp3}`, tropft von dort vor die rechte Schuhspitze des Angreifers, der die Murmel aus zwei Metern nur noch lässig ins leere Gehäuse schiebt! Reines Angriffs-Pressing des puren Schreckens!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_125',
  ),
  322 => 
  array (
    'aktion' => 'Torschuss_abgewehrt',
    'nachricht' => '<strong>🤬 DER EIGENSINN-BLACKOUT DES JAHRES! Er MUSS querlegen – und verdaddelt die 2-gegen-1-Großchance!</strong> Ich fasse es nicht, das darf auf diesem Niveau im Profifußball niemals passieren, da schlägt jeder Trainer an der Seitenlinie die Hände vors Gesicht! Nach einem gegnerischen Ballverlust schaltet `{team1}` blitzschnell um. Flügelstürmer `{sp1}` treibt das Spielgerät über 50 Meter im Vollsprint über das Spielfeld. Neben ihm läuft Goalgetter `{sp2}` seit 40 Metern völlig blank im Zentrum mit, reißt beide Arme in die Luft und brüllt nach dem Ball – Torwart `{sp3}` steht mutterseelenallein gegen zwei Angreifer! Jeder Fan im Stadion sieht das unausweichliche Tor: Ein einfacher Pass mit der Innenseite über drei Meter und `{sp2}` schiebt ins leere Tor ein. Doch `{sp1}` schaltet auf puren Tunnelblick: Er ignoriert seinen völlig freien Nebenmann, versucht mit einem überflüssigen Übersteiger den herangeeilten Abwehrrecken `{sp4}` auszutanzen – und bleibt mit der rechten Schuhspitze an der Grätsche von `{sp4}` hängen! Chance vertan! `{sp2}` dreht wutentbrannt ab, brüllt `{sp1}` aus drei Metern Entfernung die Meinung und gestikuliert fassungslos in Richtung Trainerbank!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_torschuss_abgewehrt_9',
  ),
  323 => 
  array (
    'aktion' => 'Karte_gelb',
    'nachricht' => '<strong>📶 DIE BLUETOOTH-SCHWALBE DES JAHRZEHNTS! Kein Kontakt, zwei Meter Abstand – und er hebt ab wie ein Segelflugzeug!</strong> Meine Damen und Herren, schalten Sie sofort die Zeitlupe ein – diese Szene wird als größte Schwalben-Farce in die Social-Media-Geschichte eingehen! An der Außenlinie schirmt Verteidiger `{sp1}` den Ball ab, während Angreifer `{sp2}` versucht, an ihm vorbeizuziehen. `{sp1}` zieht die Beine rechtzeitig zurück, hält beide Arme demonstrativ hinter dem Rücken und steht gute zwei Meter von seinem Gegenspieler entfernt. Und was macht `{sp2}`? Mit einer halben Sekunde Verzögerung reißt er beide Beine in die Luft, fliegt wie von einer unsichtbaren Kanonenkugel getroffen im Bogen durch die Luft und landet mit einem dreifachen Hechtsprung schreiend auf dem Rasen! Er wälzt sich auf dem Boden, hält sich mit schmerzverzerrtem Gesicht das rechte Schienbein und fordert eine Rote Karte! Schiedsrichter `{sp3}` eilt mit eisernem Blick herbei, bittet `{sp2}` aufzustehen und zückt unter tosendem Gelächter und höhnischen Pfiffen der 50.000 Zuschauer die Gelbe Karte wegen einer unverschämten Schwalbe! Ein Fall für die Kategorie „Kabarett auf dem Fußballplatz“!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_gelb_19',
  ),
  324 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>👃 DAS NASENBEIN-SIEGTOR IN DER 95. MINUTE! Der Keeper blockt den Ball – und schießt die Stürmerin im Gesicht an!</strong> Völlig verrückte Szenen in der allerletzten Sekunde der Nachspielzeit! In der 95. Minute startet Angreifer `{sp1}` auf den gegnerischen Kasten zu. Torhüter `{sp2}` hechtet aus seinem Fünfmeterraum heraus, grätscht mit vollem Körpereinsatz in den flachen Abschluss von `{sp1}` und wehrt die Kugel ab. Doch der Abpraller hat eine unberechenbare Flugkurve: Aus einem Meter Distanz knallt das Leder mit voller Wucht frontal mitten in das Gesicht von `{sp1}`! Die Wucht des Aufpralls bricht dem Stürmer fast das Nasenbein, sein Kopf wird nach hinten gerissen – und von der Stirn-Nasen-Kante fliegt der Ball im hohen Bogen über den am Boden liegenden Keeper `{sp2}` hinweg direkt ins Netz! Tor! 1:0 in der 95. Minute! Während die gesamte Ersatzbank auf das Feld stürmt und den Last-Minute-Sieg feiert, liegt Matchwinner `{sp1}` mit Tränen in den Augen am Fünfmeterraum, hält sich die blutende Nase und weiß gar nicht, ob er lachen oder weinen soll!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_51',
  ),
  325 => 
  array (
    'aktion' => 'Torschuss_vorbei',
    'nachricht' => '<strong>⛳ DER MAULWURFSHÜGEL-ASSISTENT! Ein harmloser Kullerball hüpft über die Handschuhe des Keepers ins Netz!</strong> Es gibt Tage, da ist selbst der Rasen gegen dich! Aus 22 Metern zieht Mittelfeldakteur `{sp1}` mit der linken Innenseite flach ab. Der Schuss ist weder platziert noch scharf – ein harmloser Kullerball, den jeder Kreisliga-Keeper im Schlaf fängt. Torhüter `{sp2}` geht lehrbuchmäßig in die Knie, öffnet beide Handschuhe und wartet darauf, die Kugel sicher an die Brust zu pressen. Doch genau 30 Zentimeter vor seinen Handschuhen nimmt das Unheil seinen Lauf: Der Ball trifft eine winzige Bodenwelle oder ein herausgetretenes Stück Rasensode, bekommt einen explosiven Drall nach oben und hüpft wie ein Frosch einen halben Meter senkrecht in die Höhe! Die Kugel segelt haarscharf über die ausgestreckten Handschuhe von `{sp2}` hinweg und tropft mitten ins Netz! Torhüter `{sp2}` greift ins Leere, blickt auf seine leeren Hände und starrt anschließend ungläubig auf den kleinen Erdtrichter vor seiner Torlinie! Ein Tor, das zu 100 Prozent dem Platzwart gewidmet ist!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_torschuss_vorbei_1',
  ),
  326 => 
  array (
    'aktion' => 'Zweikampf',
    'nachricht' => '<strong>🚀 DAS 60-METER-GRÄTSCHEN-WUNDER! Ein Pressschlag an der Mittellinie fliegt als Bogenlampe ins Tor!</strong> Stehen Sie auf von Ihren Sofas, reiben Sie sich die Augen – DAS ist das spektakulärste Zufallstor des Jahrzehnts! Im Mittelkreis will Spielmacher `{sp1}` einen Pass nach vorne schlagen. Genau in diesem Moment rauscht Verteidiger `{sp2}` mit einer perfekt getimten Monster-Grätsche heran und rammt seine rechten Eisenstollen in den Ball! PAAAAAMMM! Der Aufprall ist so brachial, dass der Ball mit gigantischem Überschall-Drall kerzengerade in den Himmel katapultiert wird! Eine unfassbare 60-Meter-Bogenlampe steigt und steigt, segelt über das gesamte Angriffsdrittel hinweg. Torwart `{sp3}` steht an der Sechzehnerkante, blickt erschrocken in die Luft und beginnt panisch rückwärts zu tippeln. Doch die Kugel senkt sich wie ein Stein aus der Stratosphäre, tickt an die Unterkante der Querlatte und schlägt unhaltbar im Tor ein! Der grätschende Verteidiger `{sp2}` sitzt noch immer auf dem Hosenboden an der Mittellinie und fasst sich fassungslos an den Kopf, während das gesamte Stadion vor Begeisterung tobt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_zweikampf_15',
  ),
  327 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>🪑 DAS TOR VOM HOSENBODEN AUS! Im Fallen weggerutscht – und im Sitzen mit der linken Hacke veredelt!</strong> Was für ein unglaubliches Gewusel vor dem Kasten, dieser Treffer gehört in jedes Puskás-Award-Archiv für kuriose Geniestreiche! Nach einer unübersichtlichen Hereingabe stolpert Angreifer `{sp1}` im Fünfmeterraum über die Beine des herauseilenden Torwarts `{sp2}` und landet unsanft auf dem Hosenboden. Jeder rechnet mit dem Pfiff des Referees. Doch der Ball trudelt frei an der Fünfmeterlinie herum. Während alle Verteidiger für eine Sekunde abschalten, reagiert `{sp1}` mit blitzschnellem Torinstinkt: Noch während er auf dem Gesäß über den feuchten Rasen rutscht, streckt er das linke Bein nach hinten aus und flickt die Kugel mit der Unterseite seiner linken Hacke blind aus der Drehung am verdutzten Keeper vorbei ins lange Eck! Der Ball kullert an den Innenpfosten und zappelt im Netz! Ein Tor im Sitzen – pure Schlitzohrigkeit und Reaktionsschnelligkeit im gegnerischen Fünfmeterraum!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_35',
  ),
  328 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>🪄 DAS GÖTTLICHE HACKEN-WUNDER! Mit dem Rücken zum Kasten schlenzt er den Ball per Ferse in den Winkel!</strong> Halten Sie sich fest, meine Damen und Herren, erheben Sie sich von Ihren Plätzen – das ist das vielleicht genialste, unverschämteste und spektakulärste Hackentor der gesamten Fußballgeschichte! Nach einer blitzschnellen Passstafette über vier Stationen dringt `{team1}` in den Sechzehner ein. Ein scharfer Flachpass rollt an die rechte Fünfmeterraumecke genau in den Rücken von Star-Stürmer `{sp1}`. Mit dem Rücken zum Kasten, bedrängt von Innenverteidiger `{sp2}` und mit schrägem Winkel zum Tor, scheint ein Abschluss völlig unmöglich. Jeder normale Angreifer würde den Ball stoppen oder abtropfen lassen. Doch `{sp1}` blickt nicht einmal über die Schulter: Im vollen Vorwärtslauf zieht er das rechte Bein federnd an und hackt mit der harten Hinterkante seiner rechten Schuhferse von oben auf die Unterkante des Balles! POCK! Die Kugel bekommt einen physikalisch bizarren Unterschnitt mit mörderischem Bogen-Effet, hebt wie eine Bauruine der Gravitation ab, segelt in einer perfekten Parabel über den völlig erstarrten Torhüter `{sp3}` hinweg und schlägt zentimetergenau im langen linken Kreuzeck ein! Der Torwart hebt nicht einmal die Hände, die Verteidiger stehen da mit offenem Mund und fassen sich an die Schläfen – ein Treffer für die Ewigkeit, ein Kunstwerk für jedes Fußball-Museum!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_36',
  ),
  329 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>🦅 DER FLIEGENDE HACKEN-LUPFER AUS DER LUFT! Er fliegt waagerecht und löffelt den Ball blind über den eigenen Scheitel!</strong> Was für eine unfassbare Eingebung, was für ein Ballgefühl auf allerhöchstem Champions-League-Niveau! Ein abgewehrter Ball fliegt als hohe Bogenlampe an die Strafraumgrenze. Die gegnerische Abwehr rückt geschlossen heraus, um auf Abseits zu spielen. Doch Spielmacher `{sp1}` startet durch, fliegt mit beiden Beinen federnd horizontal in die Luft und dreht sich im Flug mit dem Gesicht zum herannahenden Ball. Alle rechnen mit einer Kopfballablage. Doch im Scheitelpunkt seines Sprungs klappt `{sp1}` sein linkes Knie blitzschnell nach hinten oben um und trifft das fallende Leder mit der flachen Kante seiner linken Ferse! Mit unglaublicher Zartheit löffelt er die Kugel im Flug blind über seinen eigenen Hinterkopf hinweg millimetergenau in die Schnittstelle des Fünfmeterraums! Die gesamte Abwehrkette schaut dem Flugball wie hypnotisiert hinterher, während der durchgesprintete Teamkollege `{sp2}` mutterseelenallein anrauscht und die Kugel mit dem rechten Vollspann direkt aus der Luft volley unter den Querbalken hämmert! Der Vorbereiter `{sp1}` landet geschmeidig auf dem Rasen und lächelt verschmitzt – das war fußballerische Poesie in Reinform!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_37',
  ),
  330 => 
  array (
    'aktion' => 'Zweikampf',
    'nachricht' => '<strong>🪂 DIE WAAGERECHTE FLUGGRÄTSCHE AN DER SEITENLINIE! Er fliegt parallel zum Rasen und saugt den 50m-Ball mit der Sohle auf!</strong> Meine Damen und Herren, reiben Sie sich die Augen – das ist Ballgefühl der absoluten Weltklasse, für das selbst die gegnerischen Fans ehrfürchtig von ihren Sitzen aufspringen! Ein diagonaler 50-Meter-Flugball von `{sp1}` segelt mit enormem Tempo auf die linke Außenbahn zu. Jeder Zuschauer und selbst der Linienrichter sieht den Ball bereits unrettbar im Seitenaus verpuffen. Doch Außenverteidiger `{sp2}` sprintet mit Höchstgeschwindigkeit heran, hebt zwei Meter vor der weißen Kreidelinie federnd ab und wirft seinen gesamten Körper völlig waagerecht in die Horizontale! Im Flug streckt er das linke Bein kerzengerade aus und saugt das fallende Spielgerät mit der Unterseite seiner linken Schuhsohle wie ein Staubsauger butterweich aus der Luft auf! Der Ball fällt nicht einen Zentimeter weg, sondern bleibt genau einen Millimeter vor der weißen Auslinie tot auf dem Rasen liegen, während `{sp2}` auf dem Hosenboden über das Gras rutscht, federnd aufspringt und das Leder sofort mit der Außenseite nach vorne treibt! Ein Raunen geht durch das Stadion, gefolgt von tosendem Szenenapplaus der gegnerischen Tribüne für diese artistische Zirkus-Ballannahme!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_zweikampf_16',
  ),
  331 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🦾 DIE SCHULTERBLATT-ANNAHME MIT DEM RÜCKEN! Er stoppt den Flugball blind mit dem oberen Rücken nach vorne!</strong> Pure Arroganz oder schlicht übermenschliche Genialität? Dieser Superstar spielt in einer eigenen Dimension! Aus dem Halbfeld schlägt Spielmacher `{sp1}` einen hohen Flankenwechsel an die gegnerische Strafraumkante. Angreifer `{sp2}` läuft mit dem Rücken zum herabfallenden Ball, blickt nur kurz über die Schulter und verlangsamt nicht einmal seinen Vorwärtslauf. Anstatt sich umzudrehen oder den Kopf hinzuhalten, zieht er beide Schultern blitzschnell nach hinten und empfängt die herabfallende Kugel mit dem oberen Rücken zwischen den Schulterblättern! Mit einem satten, dumpfen Aufprall federt der Ball von seinem Rücken ab, tropft genau drei Meter vor seinen heranstürmenden Laufweg auf den Rasen! Verteidiger `{sp3}` erstarrt vor lauter Verblüffung und blickt verdutzt hinter sich. `{sp2}` nimmt die aufdotzende Kugel mit dem rechten Vollspann im Vollsprint direkt aus dem Halbfeld und nagelt das Spielgerät mit 115 km/h an Keeper `{sp4}` vorbei an den Innenpfosten! Die Kommentatorenkabine steht Kopf – so eine Ballannahme mit dem nackten Trikotrücken hat die Liga noch nie gesehen!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_126',
  ),
  332 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>🥨 DER BREZEL-ÜBERSTEIGER MIT BAUCHLANDUNG! Er will drei Finten schlagen – und stolpert über die eigenen Stollen!</strong> Das ist der absolute Albtraum für jeden Offensivkünstler, diese Szene wird heute Abend in jedem Jahresrückblick für schallendes Gelächter sorgen! Stürmer `{sp1}` marschiert mit breiter Brust an der gegnerischen Sechzehnerkante auf Verteidiger `{sp2}` zu. Die Arena erwartet ein kabinettstückartiges Dribbling. `{sp1}` setzt an: Ein schneller Übersteiger mit links, ein zweiter mit rechts. Doch beim dritten Übersteiger verliert er komplett das Gleichgewicht: Er tritt sich mit den eigenen linken Stollen an die rechte Ferse, verheddert seine Beine wie eine Brezel und fliegt mit vollem Schwung kopfüber nach vorne! Mit einem ungebremsten Bauchklatscher klatscht `{sp1}` auf den nassen Rasen, rutscht drei Meter über den Hosenboden und bleibt verdutzt mit der Nase im Gras liegen! Verteidiger `{sp2}` hat sich während der gesamten Aktion keinen einzigen Zentimeter bewegt, nimmt den herrenlosen Ball locker mit der Innenseite auf und leitet den Gegenangriff ein. Und als ob das nicht peinlich genug wäre: Die Kamera schwenkt zur Trainerbank von `{team1}`, wo sich die eigenen Ersatzspieler um `{sp3}` vor Lachen kaum auf den Sitzen halten können und die Hände vors Gesicht schlagen!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_38',
  ),
  333 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🕳️ DAS LUFTLOCH-TRAUMTOR INS VERDERBEN! Er setzt zum Jahrhundert-Fallrückzieher an – und schlägt voll ins Leere!</strong> Vom gefeierten Helden zum Slapstick-Pechvogel in einer einzigen Sekunde! Eine butterweiche Flanke von der rechten Außenbahn segelt an den Fünfmeterraum. Angreifer `{sp1}` wähnt den Moment seines Lebens gekommen: Er springt mit beiden Beinen federnd ab, wirft seinen Oberkörper mit maximaler Theatralik rücklings in die Luft und holt mit dem rechten Bein zum monumentalen Scherenschlag aus! 60.000 Fans im Stadion halten den Atem an, alle erwarten den Einschlag im Torwinkel. Doch was folgt, ist pure Physik-Tragik: `{sp1}` verschätzt die Flugkurve um einen halben Meter, schwingt mit dem rechten Vollspann mit voller Wucht komplett an der Kugel vorbei – ein monumentales Luftloch in zwei Metern Höhe! Durch den vergeblichen Schwung dreht es seinen Körper in der Luft weg und `{sp1}` knallt mit dem Steißbein und dem Rücken ungebremst mit einem dumpfen Schlag flach auf die Grasnarbe! Der Ball prallt währenddessen harmlos an der Schulter von Verteidiger `{sp2}` ab und rollt ins Toraus, während `{sp1}` mit schmerzverzerrtem Gesicht am Boden liegt, sich den Rücken reibt und die Pfiffe der gegnerischen Fankurve über sich ergehen lassen muss!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_127',
  ),
  334 => 
  array (
    'aktion' => 'Karte_gelb',
    'nachricht' => '<strong>🤹 DER PROVOKANTE BALL-ÜBERWURF! Er bietet ihm die Kugel an – und wirft sie ihm frech über den Kopf!</strong> Hier brennt die Luft im Prestigeduell, pure Giftigkeit und psychologische Kriegsführung vom Feinsten! Nach einem Foulspiel an der Mittellinie will Spielmacher `{sp1}` den fälligen Freistoß blitzschnell ausführen, um den gegnerischen Abwehrverbund zu überrumpeln. `{sp1}` läuft auf den gegnerischen Kapitän `{sp2}` zu, der den Ball in beiden Händen hält, und streckt fordernd beide Arme nach dem Leder aus. `{sp2}` schaut ihm tief in die Augen, tut so, als würde er ihm den Ball brav überreichen – und schleudert die Kugel im allerletzten Sekundenbruchteil mit einer provokanten Handbewegung in hohem Bogen weit über den Kopf von `{sp1}` hinweg ins Niemandsland! `{sp1}` bleibt versteinert stehen, reißt fassungslos beide Arme nach oben und schleudert dem grinsenden `{sp2}` eine wüste Schimpftirade mitten ins Gesicht! Sofort stürmen Spieler beider Teams herbei, schubsen sich gegenseitig an der Brust, während Schiedsrichter `{sp3}` energisch dazwischensprintet und `{sp2}` für diese unsportliche Psycho-Einlage unter ohrenbetäubendem Pfeifkonzert der Fankurve die Gelbe Karte unter die Nase hält!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_karte_gelb_20',
  ),
  335 => 
  array (
    'aktion' => 'Zweikampf',
    'nachricht' => '<strong>🔪 DAS CHIRURGISCHE MEISTER-TACKLING! Im allerletzten Schussmoment trennt er den Superstar vom Ball!</strong> Stehen Sie auf für diesen Abwehrchef, das ist die hohe Schule der Innenverteidigung in absoluter Vollendung! Mit unwiderstehlichem Antritt tanzt sich Superstar `{sp1}` durch drei Abwehrspieler hindurch, dringt zentral in den Sechzehner ein und holt am Elfmeterpunkt mit dem linken Vollspann zum tödlichen Schuss ins lange Eck aus. Der Treffer scheint unausweichlich, Torhüter `{sp2}` spekuliert bereits auf den Einschlag. Doch wie aus dem Nichts schießt Abwehrrecke `{sp3}` mit einer titanischen Verzweiflungsgrätsche heran! Mit millimetergenauem Timing wirft sich `{sp3}` seitlich in die Schussbahn, zieht das Bein keinen Millimeter zu früh an und spitzelt dem ausholenden `{sp1}` das Spielgerät mit der äußersten Kante seiner rechten Schuhspitze vom linken Schussstiefel weg – sauber, knallhart und ohne die geringste Berührung des Gegners! `{sp1}` schwingt mit dem linken Fuß ins Leere, stolpert über den Rasen und schlägt ungläubig die Hände vors Gesicht, während `{sp3}` vom Rasen aufspringt, sich auf die Brust trommelt und wie ein Gladiator vor der tobenden Heimkurve brüllt! Ein Weltklasse-Tackling, das für die Ewigkeit gefeiert wird!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_zweikampf_17',
  ),
  336 => 
  array (
    'aktion' => 'Torschuss_gehalten',
    'nachricht' => '<strong>🦵 DIE UNMÖGLICHE SPAGAT-PARADE! Mit der allerletzten Rille der Stollen kratzt er die Kugel von der Linie!</strong> Unfassbar! Was für ein katzenhafter Überlebensreflex auf der weißen Kreidelinie, diesen Ball hatte das gesamte Stadion bereits im Tornetz gesehen! Nach einer scharfen Hereingabe von der Grundlinie rauscht Angreifer `{sp1}` am kurzen Fünfmetereck heran und hämmert das Leder aus vier Metern Torentfernung mit brachialen 105 km/h flach auf das kurze Eck. Torhüter `{sp2}` ist mit dem Körperschwerpunkt bereits auf dem Weg in die lange Torecke unterwegs. Doch im Bruchteil einer Zehntelsekunde reißt der Schlussmann gegen jede menschliche Anatomie die Beine auseinander, wirft sich in einen bodentiefen Spagat und schiebt das hintere rechte Bein mit ausgestreckten Eisenstollen kerzengerade nach hinten! PAAANNGG! Der Ball prallt exakt von der harten Außenkante der rechten Schuhferse von `{sp2}` wenige Millimeter vor der Torlinie ab und zischt über das Torgehäuse ins Aus! Stürmer `{sp1}` sackt auf die Knie, hält sich den Kopf und kann es schlicht nicht fassen, während `{sp2}` von seinen beiden Innenverteidigern unter tosendem Beifall der gesamten Arena vom Rasen hochgezogen wird!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_torschuss_gehalten_6',
  ),
  337 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🧊 DER EISKALTE TORWART-LUPFER! Er wartet bis auf einen halben Meter – und löffelt den Ball über den Stürmer!</strong> Das grenzt an pure Schlafwandler-Arroganz im eigenen Fünfmeterraum, da stockt jedem Fan auf den Rängen für zwei Sekunden der Atem! Ein Rückpass rollt gemächlich zu Torwart `{sp1}`. Anstatt das Leder mit einem weiten Befreiungsschlag auf die Tribüne zu dreschen, stoppt `{sp1}` den Ball mit der rechten Sohle und bleibt wie angewurzelt stehen. Gegenspieler `{sp2}` wittert das Tor seines Lebens und stürmt im Vollsprint mit ausgestreckter Grätsche auf den Keeper zu, um den Schuss abzufangen. Der Abstand schmilzt auf 40 Zentimeter zusammen! Genau in dem Moment, als `{sp2}` in die Beine des Torwarts rutscht, senkt `{sp1}` die rechte Schuhspitze zentimetergenau unter die Kugel und löffelt das Spielgerät mit beiläufiger Lässigkeit aus dem Stand im sanften Bogen genau über den herangerutschten Stürmer hinweg in den Lauf seines völlig freien Außenverteidigers `{sp3}`! `{sp2}` schlittert hilflos auf dem Bauch über die Torlinie, während ein kollektives, ehrfürchtiges Raunen durch die Ränge geht! Pure Nerven aus reinstem Drahtseil mitten in der Gefahrenzone!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_128',
  ),
  338 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>🪄 DER PUSKÁS-RABONA-TRAUMSCHLENZER! Er kreuzt die Beine und zirkelt den Ball mit Tunnel ins Eck!</strong> Halten Sie sich fest, reiben Sie sich die Augen – das ist pure Fußball-Kunst, die jedes Lehrbuch der Welt auf den Kopf stellt! Im hitzigen Derby wird Angreifer `{sp1}` an der Sechzehnerkante von zwei Verteidigern gestellt. Jeder normale Spieler würde den Ball mit rechts abziehen. Doch `{sp1}` ist reiner Linksfuß – und was er dann aus dem Hut zaubert, ist pure Straßenfußball-Frechheit: Im Vollsprint kreuzt er seinen linken Fuß blitzschnell hinter seiner rechten Wade hindurch! Mit der linken Innenseite schnickt er das Leder im überkreuzten Rabona-Schlag mit mörderischem Bogen-Effet flach auf das Tor. Verteidiger `{sp2}` spekuliert auf eine Körpertäuschung, öffnet die Beine – und der Rabona-Strahl zischt genau durch die Hosenträger von `{sp2}` hindurch! Der Ball rotiert unberechenbar ins lange rechte Toreck, schlägt millimetergenau am verdutzten Keeper `{sp3}` vorbei im Netz ein! Schütze `{sp1}` schlägt beide Hände an den Kopf, die gesamte Auswärtskurve rastet völlig aus – ein Puskás-Gewinner-Tor für die absolute Ewigkeit!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_52',
  ),
  339 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>🧠 DER 200-IQ-SCHACHZUG AN DER MAUER! Er ahnt den Traumfreistoß voraus und köpft ihn von der Torlinie!</strong> Was für eine überragende Spielintelligenz, das ist Defensiv-Taktik auf absolutem Weltklasseniveau! Freistoß für `{team2}` aus 20 Metern in zentraler Position – der gegnerische Scharfschütze `{sp1}` legt sich den Ball zurecht. Torwart `{sp2}` postiert eine Fünf-Mann-Mauer und stellt sich ins Torwarteck. Doch Mittelfeldabräumer `{sp3}` liest die Körpersprache des Schützen wie ein offenes Buch: Nur zwei Sekunden vor dem Anpfiff löst sich `{sp3}` plötzlich klammheimlich aus der Mauer, sprintet mit raumgreifenden Schritten rückwärts auf die Torlinie und positioniert sich exakt am langen Torpfosten! Schütze `{sp1}` läuft an, zirkelt den Ball mit traumhaftem Effet über die springende Mauer zentimetergenau in Richtung Lattenkreuz – Keeper `{sp2}` fliegt vergeblich! Doch genau dort steht `{sp3}`: Mit perfektem Absprung katapultiert er sich an der Kreidelinie in die Luft und köpft die Kugel mit der Stirn über die Querlatte ins Toraus! Die gegnerischen Spieler raufen sich die Haare, während Torwart `{sp2}` heranstürmt und `{sp3}` für diesen 200-IQ-Gedankenblitz wie einen Helden umarmt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_53',
  ),
  340 => 
  array (
    'aktion' => 'Tor',
    'nachricht' => '<strong>☄️ DER 30-METER-METEORIT AUS DER LUFT! Er nimmt die 50m-Bogenlampe volley aus dem Lauf in den Knick!</strong> Erheben Sie sich von Ihren Plätzen, das ist der brachialste und spektakulärste Distanz-Volley des gesamten Jahrzehnts! Ein weiter 50-Meter-Befreiungsschlag von Spielmacher `{sp1}` segelt hoch in die gegnerische Hälfte. Innenverteidiger `{sp2}` läuft rückwärts, verschätzt die Flugbahn leicht. Der Ball tippt genau einmal auf dem nassen Grün auf und springt auf Brusthöhe ab. Aus vollem Lauf, 30 Meter vor dem Tor in halbrechter Position, fackelt Stürmer-Urgewalt `{sp3}` keine Millisekunde: Er stemmt das linke Standbein mit brachialer Wucht in den Rasen, reißt das rechte Schussbein nach hinten und jagt das fallende Leder mit dem vollen Spann ansatzlos aus der Luft ab! KAAAA-BUMMM! Der Ball zischt wie ein brennender Komet mit gemessenen 126 km/h über den verdutzten Keeper `{sp4}` hinweg und schlägt genau im langen Lattenkreuz ein! Das Aluminium scheppert noch sekundenlang nach, während Torwart `{sp4}` nur fassungslos mit offenem Mund hinter sich blickt! 45.000 Kehlen im Stadion schreien sich die Seele aus dem Leib – ein Meister-Tor für jedes Jahrhundert-Archiv!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_54',
  ),
  341 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🦅 DER WAAGERECHTE FLUGKOPFBALL-HECHTSPRUNG! Er fliegt durch die Luft – und friert als Schaufensterpuppe ein!</strong> Pure Energie, gnadenloser Torinstinkt und ein Jubel, der viral um die ganze Welt geht! Nach einer maßgeschneiderten Halbfeldflanke von Außenstürmer `{sp1}` schraubt sich Torjäger `{sp2}` am Fünfmeterraum ab: Er hebt mit beiden Beinen ab und fliegt völlig waagerecht parallel zum Rasen durch die Luft! Mit voller Wucht wuchtet er seine Stirn frontal gegen den Ball, trifft die Kugel genau auf die Naht und rammt das Ding unhaltbar für Schlussmann `{sp3}` unter die Querlatte! Doch was sich nach dem Tor abspielt, bringt die Arena zum Kochen: `{sp2}` landet auf der Brust, schlittert über den Rasen, springt auf, sprintet zur gegnerischen Eckfahne – und erstarrt von einer Millisekunde auf die andere völlig regungslos wie eine Schaufensterpuppe! Seine heranstürmenden Mitspieler `{sp4}` und `{sp5}` frieren ebenfalls in bizarren Posen ein – die legendäre „Mannequin Challenge“ mitten im Torrausch! Das ganze Stadion feiert dieses spektakuläre Schauspiel mit frenetischem Applaus!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_129',
  ),
  342 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🎯 DER 50-METER-LASERPASS AUS DEM FUSSGELENK! Mit dem Außenrist seziert er drei Abwehrreihen auf einmal!</strong> Was für eine göttliche Übersicht, dieser Mann ist nicht nur ein eiskalter Vollstrecker, er ist der genialste Passgeber auf diesem Planeten! Tief in der eigenen Hälfte holt sich Stoßstürmer `{sp1}` den Ball ab, schirmt das Leder mit breiter Brust gegen den anrauschenden Sechser `{sp2}` ab und dreht sich in einer fließenden Bewegung um die eigene Achse. Mit einem einzigen Blick scannt er das 60 Meter entfernte gegnerische Angriffsdrittel. Ohne lange auszuholen zieht `{sp1}` den rechten Fuß zur Seite und schlägt die Kugel mit der messerscharfen Kante seines rechten Außenrists diagonal über das gesamte Spielfeld! PIIISCH! Der Ball bekommt einen mörderischen Rechtsdrall, schneidet wie ein lasergesteuertes Skalpell zentimetergenau zwischen drei gegnerischen Defensivketten hindurch und landet exakt im Lauf von Flügelrakete `{sp3}`! Vier Verteidiger von `{team2}` rennen vergebens hinterher und blicken verdutzt ins Leere, während `{sp3}` die Kugel mit dem ersten Kontakt mitnimmt, Torwart `{sp4}` umkurvt und flach zum Jubel einschiebt! Ein Pass wie ein Gemälde, für den es im Weltfußball nur stehende Ovationen geben kann!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_130',
  ),
  343 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🙈 DAS EIGENTOR DES JAHRHUNDERTS! Erst rutscht der Ball unter der Sohle durch – dann tritt er sich selbst an die Hacke!</strong> Halten Sie sich fest, so etwas Bizarres und Unglaubliches hat die Fußballwelt in ihrer gesamten Geschichte noch nicht gesehen – dieser Ausschnitt wird heute Abend in jedem Pannen-Rückblick rauf und runter laufen! Ein völlig harmloser, druckloser Rückpass von Innenverteidiger `{sp1}` rollt im Schritttempo an den Fünfmeterraum zu Torwart `{sp2}`. Der Schlussmann will die Kugel lässig mit der rechten Sohle stoppen. Doch was dann passiert, ist Slapstick in Reinkultur: Der Ball tippt auf einer winzigen Unebenheit auf, flutscht unter seiner rechten Schuhsohle hindurch und rollt langsam in Richtung Torlinie! `{sp2}` verfällt in absolute Schockstarre, will das Leder mit dem linken Fuß panisch vor der Linie wegschlagen. Doch im vollen Hektik-Schwung tritt er sich mit den linken Eisenstollen selbst an die rechte Hacke, stolpert über die eigenen Füße und spitzelt den Ball mit der linken Schuhspitze unhaltbar am eigenen Pfosten vorbei ins eigene Netz! Der Torwart bleibt fassungslos auf den Knien liegen, vergräbt das Gesicht im Trikot und will am liebsten im Erdboden versinken, während die gegnerischen Fans vor Lachen nicht mehr an sich halten können!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_131',
  ),
  344 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🤷‍♂️ DER JUBEL VOR DEM TORSCHUSS! Er umkurvt den Keeper – und reißt vor dem leeren Tor erst mal die Arme hoch!</strong> Was für eine unfassbare, herrlich unverschämte Show – dieser Mann strotzt vor Selbstvertrauen und reiner Aura! Tief in der Nachspielzeit kontert `{team1}` im eigenen Stadion. Nach einem perfekten Steilpass marschiert Angreifer `{sp1}` mutterseelenallein auf den herauseilenden Torhüter `{sp2}` zu. Mit einem eleganten Schlenker mit der rechten Außenseite lässt er den Keeper ins Leere rutschen. Drei Meter vor der verwaisten Torlinie steht das Tor sperrangelweit offen, kein Verteidiger mehr weit und breit zu sehen. Jeder normale Profi würde den Ball schnell über die Linie schieben. Doch `{sp1}` bleibt zwei Meter vor der Torlinie seelenruhig stehen, dreht sich zur tobenden Fankurve um, reißt BEIDE ARME JUBELND IN DEN HIMMEL und feiert bereits lautstark mit den Zuschauern – während der Ball noch langsam auf der Rasenkante trudelt! Erst als die Menge ohrenbetäubend aufschreit, tippt `{sp1}` die Kugel mit der rechten Fußspitze lässig die letzten 20 Zentimeter über die weiße Linie ins Netz! Arroganz, Coolness und Entertainment in Reinform – das ist die Essenz des modernen Fußballs!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_132',
  ),
  345 => 
  array (
    'aktion' => 'Torschuss_Latte',
    'nachricht' => '<strong>🧊 DER EISKALTE WM-PANENKA AN DIE LATTENUNTERKANTE! Pures Eis in den Venen gegen den besten Keeper der Welt!</strong> Stehen Sie auf, verneigen Sie sich vor dieser übermenschlichen Nervenstärke – so etwas wagt auf diesem Planeten nur ein einziger Fußball-König! Elfmeter im wichtigsten Finale der gesamten Sportwelt! Am Punkt steht Spielmacher-Legende `{sp1}`, im Tor lauert Welttorhüter `{sp2}`, der mit weit ausgebreiteten Armen auf der Linie hin- und hertänzelt. Der Druck ist unmenschlich, Milliarden Zuschauer vor den Bildschirmen halten den Atem an. `{sp1}` läuft an, stemmt das linke Bein ein und deutet den brachialen Vollspannschuss ins rechte Eck an. Doch im Moment des Treffpunkts löffelt er das Leder mit der feinen Spitze seines rechten Schuhs als hauchzarten, federleichten Panenka-Heber genau in die Tormitte! Welttorwart `{sp2}` fliegt mit vollem Karacho in die rechte Ecke und greift ins Leere. Der Ball schwebt in Zeitlupe durch die Luft, klatscht mit einem metallischen Scheppern an die Unterkante der Querlatte, prallt einen halben Meter HINTER der weißen Torlinie auf den Rasen und springt wieder heraus! Schiedsrichter `{sp3}` blickt auf seine vibrierende Torlinien-Uhr und zeigt zur Mittellinie: TOR! Schütze `{sp1}` dreht sich ohne jede Gefühlsregung um, zupft an seinem Trikotkragen und blickt eiskalt ins Publikum – pure, unantastbare Aura in der größten Drucksituation der Sportgeschichte!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_torschuss_latte_8',
  ),
  346 => 
  array (
    'aktion' => 'Dribbling',
    'nachricht' => '<strong>🧊 DER EISKALTE STANDSTILL-SCHULTERWACKLER! Er rührt den Ball nicht an – und schickt den Abwehrmann ins Karussell!</strong> Meine Damen und Herren, das ist die pure Eleganz und Unberechenbarkeit des modernen Straßenfußballs! Im rechten Halbfeld marschiert Flügelkünstler `{sp1}` an die Strafraumgrenze. Anstatt im Vollsprint durchzubrechen, tritt er abrupt auf die Bremse: `{sp1}` stoppt das Leder mit der linken Sohle ab und bleibt sekundenlang völlig regungslos wie eine Statue vor Verteidiger `{sp2}` stehen! Die Arena hält den Atem an. Plötzlich lässt `{sp1}` seine linke Schulter um zehn Zentimeter nach unten fallen und deutet mit dem Kopf die Bewegung nach außen an – ohne den Ball auch nur mit einem Millimeter Leder zu berühren! Diese winzige, blitzartige Körpertäuschung reicht völlig aus: Abwehrrecke `{sp2}` verliert komplett das Gleichgewicht, knickt mit den Knien ein und stolpert ins Leere! Im selben Sekundenbruchteil legt sich `{sp1}` den Ball mit der linken Fußspitze einen Meter nach innen auf den starken linken Schlappen und schlenzt das Spielgerät mit traumhaftem Effet aus 16 Metern zentimetergenau neben den langen Innenpfosten ins Netz! Torhüter `{sp3}` streckt sich vergeblich! Pures Eis in den Adern – ein Treffer, der absolute Weltklasse ausstrahlt!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_dribbling_39',
  ),
  347 => 
  array (
    'aktion' => 'Tor_mit_vorlage',
    'nachricht' => '<strong>🕺 DIE STANDSTILL-PROVOKATION AN DER ECKFAHNE! Er friert den Ball ein, lockt den Gegner – und tunnelt ihn per Elastico!</strong> Das grenzt an pure fußballerische Unverschämtheit, die gegnerische Bank tobt vor Wut! An der gegnerischen Eckfahne stoppt Edeltechniker `{sp1}` die Kugel mit der rechten Sohle komplett ab, stellt beide Füße nebeneinander, stemmt die Hände lässig in die Hüfte und fixiert Außenverteidiger `{sp2}` mit einem frechen Lächeln. Eine provokante Freeze-Pause, die den Gegenspieler zur Weißglut treibt! `{sp2}` stürmt mit Schaum vor dem Mund im Vollsprint heran, um den Ball mit einer wuchtigen Grätsche ins Aus zu dreschen. Doch genau auf diese Bewegung hat `{sp1}` gelauert: In einer einzigen, atemberaubenden Millisekunden-Bewegung schnippt er die Kugel mit dem rechten Außenrist blitzschnell nach rechts außen – und wischt sie im selben Schwung mit der rechten Innenseite ansatzlos durch die weit geöffneten Beine des herangerutschten `{sp2}`! Ein Lehrbuch-Elastico mit Tunnel mitten im Stehen! `{sp2}` schlittert mit dem Hosenboden hilflos über die Tartanbahn der Werbebande, während `{sp1}` mit dem Ball am Fünfmeterraum auftaucht und scharf ins Zentrum ablegt! Die gesamte Fankurve springt auf und bejubelt diese Zirkus-Demütigung der Extraklasse!',
    'competition_type' => 'all',
    'competition_phase' => 'all',
    'active' => 1,
    'selection_weight' => 130,
    'variant_group' => 'broadcast_tor_mit_vorlage_133',
  ),
);
    }
}
