<?php

return static function (DbConnection $db): void {
    $newQuestions = [
        ['Kann ich meine eigenen Jugendspieler zu Weltstars entwickeln?', <<<'ANSWER'
Ja, genau das ist eines unserer wichtigsten Ziele!

Unsere Spielerentwicklung berücksichtigt unter anderem Einsatzzeiten, individuelle Leistungen, Wettbewerbsniveau, Alter und Potenzial.

Besonders herausragende Nachwuchsspieler können außergewöhnliche Entwicklungssprünge erreichen.

Allerdings wird nicht jedes Talent automatisch zum Weltstar. Auch stagnierende Karrieren, Verletzungsrückschläge und Spätentwickler gehören dazu.
ANSWER
        ],
        ['Werden Spieler automatisch stärker, wenn ich viel trainiere?', <<<'ANSWER'
Nein. Training beeinflusst vor allem die kurzfristige Spielvorbereitung, Kondition, Frische und taktische Eingespieltheit.

Die dauerhafte Entwicklung der Spielerattribute und Grundstärke erfolgt über unser separates, leistungsabhängiges Entwicklungssystem.

Damit möchten wir verhindern, dass Spieler durch möglichst häufiges Training künstlich stärker werden.
ANSWER
        ],
        ['Kann ich auch mit einem kleinen Verein erfolgreich werden?', <<<'ANSWER'
Das soll ausdrücklich möglich sein!

Nicht jeder Verein besitzt dieselben finanziellen Möglichkeiten oder die gleiche Ausgangsqualität.

Mit einer durchdachten Transferpolitik, guter Nachwuchsförderung, sinnvoller Taktik und langfristiger Vereinsentwicklung sollen aber auch kleinere Vereine ihre eigenen Erfolgsgeschichten schreiben können.

Der Weg an die Spitze darf unterschiedlich schwer sein – aber er soll nicht grundsätzlich versperrt bleiben.
ANSWER
        ],
        ['Wie wichtig ist die Taktik?', <<<'ANSWER'
Sehr wichtig!

Unsere Taktikzentrale bietet unterschiedliche Mannschaftseinstellungen, Positionsrollen, individuelle Anweisungen und Matchpläne.

Dabei möchten wir kein System, in dem eine einzige Aufstellung oder Taktik dauerhaft allen anderen überlegen ist.

Entscheidend soll sein, wie gut eure taktischen Entscheidungen zu euren Spielern, dem Gegner und der jeweiligen Spielsituation passen.
ANSWER
        ],
        ['Muss ich während eines Spiels online sein?', <<<'ANSWER'
Nein, das ist nicht unser Ziel.

Ihr könnt eure Mannschaft bereits vor dem Anpfiff vorbereiten und taktische Vorgaben beziehungsweise Matchpläne hinterlegen.

Wer während einer Begegnung online ist, soll zusätzliche Möglichkeiten haben, auf das Spielgeschehen zu reagieren.

Die Live-Anwesenheit soll aber keine grundsätzliche Voraussetzung für die Teilnahme sein.
ANSWER
        ],
        ['Was passiert, wenn ich einmal einen Tag nicht online bin?', <<<'ANSWER'
Ein einzelner Tag ohne Login soll nicht bedeuten, dass euer Verein plötzlich nicht mehr vernünftig funktioniert.

Gerade durch vorbereitete Einstellungen, Delegation und Automatisierung möchten wir den Alltag deutlich entspannter gestalten.

Natürlich bleiben wichtige Managerentscheidungen weiterhin eure Aufgabe.
ANSWER
        ],
        ['Werden echte Vereine und Spieler enthalten sein?', <<<'ANSWER'
Unser Konzept basiert auf einer Fußballwelt mit realen Vereinen, Spielern und Wettbewerben.

Wir arbeiten daran, die zugrunde liegenden Daten möglichst aktuell und nachvollziehbar aufzubereiten.

Dabei spielen auch historische Leistungsdaten und zusätzliche Statistikquellen eine wichtige Rolle.
ANSWER
        ],
        ['Was unterscheidet Blueprint FM von anderen Online-Fußballmanagern?', <<<'ANSWER'
Wir möchten mehrere Dinge miteinander verbinden: eine tiefgehende Match-Engine, umfangreiche taktische Möglichkeiten, realistische Spielerkarrieren und eine langfristige Vereinsentwicklung.

Gleichzeitig soll das Spiel übersichtlich bleiben und sich auch mit begrenzter täglicher Spielzeit gut spielen lassen.

Unser Anspruch ist nicht, möglichst viele Funktionen einzubauen, sondern Systeme zu schaffen, die sinnvoll ineinandergreifen.
ANSWER
        ],
        ['Wird Blueprint FM kostenlos spielbar sein?', <<<'ANSWER'
Unser Ziel ist ein zugänglicher, fairer Fußballmanager, bei dem sportlicher Erfolg nicht davon abhängt, wer am meisten Geld ausgibt.

Die konkreten Rahmenbedingungen werden wir rechtzeitig vor dem Start bekannt geben.
ANSWER
        ],
        ['Kann die Community Einfluss auf die Entwicklung nehmen?', <<<'ANSWER'
Unbedingt!

Blueprint FM entsteht nach dem Motto:

Von der Community, für die Community.

Wir möchten unsere Entwicklung transparent gestalten, regelmäßig Einblicke geben und Ideen sowie konstruktives Feedback aus der Community berücksichtigen.

Nicht jeder Wunsch kann umgesetzt werden, aber eure Rückmeldungen sind ein wichtiger Bestandteil unserer Entwicklung.
ANSWER
        ],
        ['Wo erfahre ich Neuigkeiten zum Entwicklungsstand?', <<<'ANSWER'
In unseren Entwickler-Tagebüchern und auf unserem Discord halten wir euch über neue Funktionen, Verbesserungen, Tests und wichtige Meilensteine auf dem Laufenden.

Dort könnt ihr außerdem Fragen stellen, Vorschläge einbringen und euch mit anderen zukünftigen Managern austauschen.
ANSWER
        ],
    ];

    require_once BASE_FOLDER.'/classes/services/PublicWebsiteService.class.php';
    $website = new PublicWebsiteService($db, null);
    $defaults = require BASE_FOLDER.'/content/public-website-defaults.php';
    $questionKey = static fn(string $question): string =>
        mb_strtolower(trim(preg_replace('/[\s\p{Z}]+/u', ' ', $question)), 'UTF-8');

    $connection = $db->connection;
    $connection->begin_transaction();
    try {
        // Seed the built-in FAQ only when an administrator has never saved a FAQ.
        $website->execute(
            "INSERT INTO public_site_settings (section,content) VALUES ('faq',?)
             ON DUPLICATE KEY UPDATE section=section",
            [json_encode($defaults['faq'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]
        );
        $row = $website->rows("SELECT content FROM public_site_settings WHERE section='faq' FOR UPDATE")[0];
        $faq = json_decode($row['content'], true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($faq) || !array_is_list($faq)) {
            throw new RuntimeException('Das gespeicherte FAQ-Format konnte nicht sicher ergänzt werden.');
        }

        $existing = [];
        foreach ($faq as $item) {
            if (is_string($item[0] ?? null)) $existing[$questionKey($item[0])] = true;
        }
        $initialCount = count($faq);
        foreach ($newQuestions as [$question, $answer]) {
            $key = $questionKey($question);
            if (isset($existing[$key])) continue;
            $faq[] = [$question, $answer, '', 1];
            $existing[$key] = true;
        }
        if (count($faq) > $initialCount) {
            $website->execute("UPDATE public_site_settings SET content=? WHERE section='faq'", [
                json_encode($faq, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ]);
        }
        $connection->commit();
    } catch (Throwable $error) {
        $connection->rollback();
        throw $error;
    }
};

