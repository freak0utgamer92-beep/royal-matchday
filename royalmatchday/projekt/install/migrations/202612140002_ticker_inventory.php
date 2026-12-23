<?php
/** Audited against Simulation Lab 543281bad019c8e3. Never match a template by ID alone. */
return static function (DbConnection $db): void {
    $plan = [
        8586 => ['Behandlungspause', '005dc762f38d778aecaa9433726e57e51031d67a59c16995e988b98b234e503e', 'Behandlung_Feldspieler', 'Die Partie ist unterbrochen. Die Betreuer kümmern sich um {sp1}.', 1],
        11303 => ['Ecke_Tor', 'd3dcac7c8421488acfea3a2dd69829c433c3f5e8eda1ab17e458fe73986a0e42', 'Ecke_Tor', 'Eckball für {ma1}. {sp1} bringt den Ball über die Linie!', 0],
        11304 => ['Ecke_Tor', '09e8d425f522353daba91e79ddb7ffda54f88a773dcd655e3e9bd0101c5da58d', 'Ecke_Tor', 'Nach dem Eckball landet der Ball bei {sp1}. Der Abschluss sitzt!', 0],
        11305 => ['Ecke_Tor', 'e83d111732befcbc208e0b80ca1ff77125ab943a385746eec0b4e6fd66ab99ce', 'Ecke_Tor', '{sp1} nutzt die Ecke und trifft für {ma1}!', 0],
        11306 => ['Ecke_Tor', '926d68a9980b33834b41f156c62ec3c08e2860e3c51820b556693d9c21dff367', 'Ecke_Tor', 'Nach der Ecke ist {sp1} zur Stelle und drückt den Ball über die Linie.', 0],
        11307 => ['Ecke_Tor', 'f87f3680db674479fb2449c4500355d665a4fd711d7ef80bcf2e56236786ab6d', 'Ecke_Tor', 'Tor nach Eckball! {sp1} bringt den Ball im Netz unter.', 0],
        11308 => ['Ecke_Tor', '196817c63b0e5cb7acf66e8e6eeb5c78a7719a51eaa4a17c94ba1a44e5bfda87', 'Ecke_Tor', 'Im Anschluss an die Ecke kommt {sp1} zum Abschluss und trifft.', 0],
        11309 => ['Ecke_Tor', '01b931808a52c2132b20834d4e3c8b46ffe4af86eb3c8e6c003f8bd0c5b7e492', 'Ecke_Tor', '{sp1} verwertet den Eckball. Tor für {ma1}!', 0],
        11310 => ['Ecke_Tor', '99e06ca80704ec2ff379e4448d05de0ae763059b7a7dac2c3422a85b0f070373', 'Ecke_Tor', 'Nach dem Eckstoß behält {sp1} die Übersicht und setzt den Ball ins Netz.', 0],
        11311 => ['Ecke_Tor', '721d700fca6d47eb3115c9f6232e4551610116fda35426028fdf37ebd7f69737', 'Ecke_Tor', 'Die Ecke bringt den Treffer! {sp1} vollendet.', 0],
        11312 => ['Ecke_Tor', '59892488a9216228bfff9b9eac3f8b86a99d8c1988311fa1eb54d6493b4f6921', 'Ecke_Tor', 'Aus dem Eckball entsteht die Chance für {sp1}. Der Ball ist drin!', 0],
        11313 => ['Ecke_Tor', '1f98b222f74acd324b552ca363ee4c4015ca4eae541b0ad5fe3af85d1ccb3b54', 'Ecke_Tor', '{sp1} trifft im Anschluss an die Ecke!', 0],
        11314 => ['Ecke_Tor', 'b0eac9408f829ce847905c34ecab09ffaf70b5e4449487fbe9e9fefb2c7526df', 'Ecke_Tor', 'Die Ecke ist im Tor! {sp1} hat den Ball über die Linie gebracht.', 0],
        11315 => ['Elfmeter_Entscheidung', '4f289337284dce5f1faccc594272e408f21935643ec98126fced7f7acc06c1b0', 'Elfmeter_Entscheidung', 'Der Schiedsrichter zeigt auf den Punkt. Elfmeter für {ma1}!', 0],
        11316 => ['Elfmeter_Entscheidung', '82ae23eecf9529a108814259a0b1d0e84601ff0c5c900106d10ffa45d787b1a0', 'Elfmeter_Entscheidung', 'Strafstoß! {ma1} bekommt die Chance vom Punkt.', 0],
        11317 => ['Elfmeter_Entscheidung', '6efbd8157c18b612e8326b0fd31cf1e81b19c715fdbef1a0061d7865b98e1501', 'Elfmeter_Entscheidung', 'Der Pfiff ertönt. Es gibt Elfmeter für {ma1}.', 0],
        11318 => ['Elfmeter_Entscheidung', '7db868022fbd40ab561ea22591acb339e3cb291a976670b2f22e8d7cc9154a67', 'Elfmeter_Entscheidung', '{ma1} bekommt einen Strafstoß zugesprochen.', 0],
        11319 => ['Elfmeter_Entscheidung', 'b00967464ba06457ede1b162d07cbe34a077f348983d45f136dcc3ce6ce30946', 'Elfmeter_Entscheidung', 'Der Schiedsrichter entscheidet auf Elfmeter für {ma1}.', 0],
        11320 => ['Elfmeter_Entscheidung', '86a8e0a080944ce13382d2d3a92147c012dc7d5b52e249289c93ef50d323dc3d', 'Elfmeter_Entscheidung', 'Elfmeter! {ma1} darf vom Punkt antreten.', 0],
        6247 => ['Torschuss_daneben', '19af147d521b6b5fa2f06e42bfb41a25fe227f6fa5fbc294bbb60e5290c4e147', 'Torschuss_daneben_ueber_Tor', '{sp1} schließt den Spielzug ab, setzt den Ball aber über die Latte.', 1],
        3333 => ['Torschuss_kein_Tor_Block', '3f91c363b1edf8de2a67a2e0e0522dfbfa876c92101af7d20a6e4137c2c1becc', 'Torschuss_geblockt', null, 1],
        3386 => ['Torschuss_kein_Tor_Block', '149eace6a83a94cb6f968442512b62bf36fc6fa54c088bdff8806411ea43cc71', 'Torschuss_Latte', '{sp1} zieht ab. Der Ball kracht an die Latte!', 0],
        11261 => ['Torwart_Auslaufen', 'a032d37090ed64eba0e86bafd511e2e9a877317a96685fbb1bdc7ef2398d55b2', 'Torwart_Auslaufen', null, 0],
        11262 => ['Torwart_Auslaufen', '23f36a9a138c98b080d788f1b384be5fe470fc08cf9462da80401b107410cbc7', 'Torwart_Auslaufen', null, 0],
        11263 => ['Torwart_Auslaufen', 'cdd50ec75477dcb190d6e2d2e06f9e91a050b2c5862d6b1553387f961e20907e', 'Torwart_Auslaufen', null, 0],
        11264 => ['Torwart_Auslaufen', 'd03d7847a91d479d7a75087499a4a4a38c4199ef138e1f8657e022cc02d00be1', 'Torwart_Auslaufen', null, 0],
        11297 => ['Tor_Einwurf', 'a7c8e231a424df2ef00129fc2b716d3620a999c04fcf1362dbf7b3c59f2ede10', 'Tor_Einwurf', 'Nach dem Einwurf bereitet {sp2} den Treffer von {sp1} vor.', 0],
        11298 => ['Tor_Einwurf', '3948f0136835f2330ecc8bfc6cafe3295a003049b39017d541c473c2f68d47b9', 'Tor_Einwurf', null, 0],
        11299 => ['Tor_Einwurf', '76f28f09ef0e2f061f3c03a3fa6bc7d3491bed7fe7bb0bc174839b3613cc72e2', 'Tor_Einwurf', 'Tor nach Einwurf! {sp1} trifft nach Vorarbeit von {sp2}.', 0],
        11300 => ['Tor_Einwurf', '5e1bd700a9e9622120996fb0cfc81ad9502c01c72f68d167fe599628ea3442bf', 'Tor_Einwurf', 'Nach dem Einwurf legt {sp2} auf. {sp1} lässt Torwart {sp3} keine Chance.', 0],
        11301 => ['Tor_Einwurf', '85935b0bf08b4ab121da65e971891264ead1d3d3dfe1ea73bdd700628cb4c5a3', 'Tor_Einwurf', 'Aus dem Einwurf entsteht ein Tor! {sp1} erhält die Vorlage von {sp2} und vollendet präzise.', 0],
        11302 => ['Tor_Einwurf', 'a51708f7b30ee81307a3553c86f28378fe5419011f005b45e862b6480c6f3168', 'Tor_Einwurf', 'Nach dem Einwurf gelangt der Ball über {sp2} zu {sp1}. Der Abschluss sitzt!', 0],
        4476 => ['Tor_mit_vorlage_Ecke', '108c3c64ff4cbf54eb03514ea443692005490adc48bae452fe2b4fb463372815', 'Tor_mit_vorlage_Kopfball', '{sp2} legt vor, {sp1} köpft den Ball ins Netz!', 1],
        5283 => ['Tor_mit_vorlage_Volley', 'c923e88c14ea15b20fde28829a5eef4061951ea4530e74ca88d499810eb95103', 'Tor_Volley', '{sp1} nimmt den Ball direkt aus der Luft und trifft volley!', 1],
        5608 => ['Tor_Spielsituation', 'c44f8d78457b83b645972b7a1440fe77cf689e328af266ef96b8581cda887b15', 'Tor_Spielsituation', '{sp1} kommt zum Abschluss und trifft für {ma1}!', 0],
        1 => ['Wetter', 'df0dd16bbb8e6aa38d20fa23bdc20fb14eeeb7f5065c0509bd35118b0535355f', 'Wetter', null, 0],
        2 => ['Wetter', '8b924321af8c714049fe3cc2a05de1e0b09a1379d1a031c278e4d21cec9040a8', 'Wetter', null, 0],
        3 => ['Wetter', '5fbedc261ee679a858e576b14485000f619f14e4727f50970232c7efea371e58', 'Wetter', null, 0],
        4 => ['Wetter', 'baaace12d96d5e9ee478797306898670fa7eb5305c71c21aa2c3609779b3fe00', 'Wetter', null, 0],
        5 => ['Wetter', '2cf7fcd3c0b1610bd0f599c38219e14d0d0c9f19c8b7b33b6b939b655aac9031', 'Wetter', null, 0],
        6 => ['Wetter', '10ec3e61462068ebeb3f068d10ddec6989eb153659862967c5efd11d21333b33', 'Wetter', null, 0],
        7 => ['Wetter', '6db4b0149c06433281ac48936b7f5d07b39f58af98d7b873173b4fc9e73172b5', 'Wetter', null, 0],
        8 => ['Wetter', 'bffcf5db6faa31abb17d7dc046f362379f0858a32912f696bc7a5ceb3ccdb3d1', 'Wetter', null, 0],
        9 => ['Wetter', 'c0bb6f0c8601e2b733d5e94c28b6a98715175faa3b10f355a20ff485c3e202d1', 'Wetter', null, 0],
    ];
    $conn=$db->connection;
    if (!$conn->begin_transaction()) throw new RuntimeException('Ticker-Transaktion konnte nicht gestartet werden.');
    try {
        $rows=$conn->query('SELECT id,aktion,nachricht,active FROM spiel_text WHERE id IN ('.implode(',',array_keys($plan)).') FOR UPDATE');
        if (!$rows) throw new RuntimeException($conn->error);
        $updates=[];
        while ($row=$rows->fetch_assoc()) {
            $id=(int)$row['id'];
            [$source,$hash,$target,$replacement,$active]=$plan[$id];
            $same=hash_equals($hash,hash('sha256',$row['nachricht']));
            if ($row['aktion']===$target && (int)$row['active']===1
                && ($replacement===null?$same:$replacement===$row['nachricht'])) continue;
            // Preserve administrator edits: only update rows that still match the audited source snapshot.
            if ($row['aktion']!==$source || !$same || (int)$row['active']!==$active) continue;
            $updates[$id]=[$target,$replacement??$row['nachricht']];
        }
        $rows->free();
        $stmt=$conn->prepare('UPDATE spiel_text SET aktion=?,nachricht=?,active=1 WHERE id=?');
        if (!$stmt) throw new RuntimeException($conn->error);
        foreach ($updates as $id=>[$target,$text]) {
            if (!$stmt->bind_param('ssi',$target,$text,$id) || !$stmt->execute() || $stmt->affected_rows!==1)
                throw new RuntimeException("Fehler bei Tickertext #$id.");
        }
        $stmt->close();
        if (!$conn->commit()) throw new RuntimeException('Ticker-Änderungen konnten nicht bestätigt werden.');
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
};
